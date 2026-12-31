<?php

namespace App\Services;

use App\Models\BookingRoom;
use App\Models\Room;
use App\Models\RoomLock;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RoomOccupancyStatisticsService
{
    /**
     * Tính công suất và các chỉ số dịch chuyển phòng theo ngày nghiệp vụ.
     * Chỉ booking có tình trạng đăng ký được tính availability mới tham gia thống kê.
     */
    public function calculate(Carbon $date, bool $forRoomMapPopup = false): array
    {
        $date = $date->copy()->startOfDay();
        $dateString = $date->toDateString();
        $operationDate = app(RoomAvailabilityService::class)->getSystemDate()->copy()->startOfDay();
        $isFutureView = $date->gt($operationDate);
        $hasLegacyRoomClass = $forRoomMapPopup && Schema::hasColumn('room_classes', 'legacy_is_day_use');
        $hasLegacyWalkIn = $forRoomMapPopup && Schema::hasColumn('bookings', 'legacy_walk_in');
        // Phòng ngưng sử dụng trong PMS và loại phòng legacy bị loại khỏi công suất.
        $physicalRooms = Room::physical()
            ->whereHas('roomClass', function ($query) use ($hasLegacyRoomClass) {
                $query->where('is_active', true);
                if ($hasLegacyRoomClass) {
                    $query->where(fn ($legacy) => $legacy->whereNull('legacy_is_day_use')->orWhere('legacy_is_day_use', true));
                }
            })
            ->get(['room_number', 'room_status_code']);
        $physicalRoomNumbers = $physicalRooms->pluck('room_number')->values();

        // room_status_code chỉ phản ánh hiện tại; khi xem ngày khác phải dựa vào lịch sử khóa phòng.
        $isSystemDate = $date->isSameDay($operationDate);
        // Dòng 288: phòng đang có khách check-in thì không thể là phòng khóa, dù room_status_code còn lưu OOO/OOS
        // (dữ liệu cũ bị ghi sai khi sửa lịch khóa) -> không loại khách của phòng đó khỏi số đang ở / dự kiến cuối ngày.
        $inhouseRoomNumbers = $isSystemDate
            ? BookingRoom::query()->stayOnly()->where('status', BookingRoom::STATUS_CHECKED_IN)
                ->whereIn('room_number', $physicalRoomNumbers)->pluck('room_number')->unique()
            : collect();
        $currentOooRooms = $isSystemDate
            ? $physicalRooms->whereIn('room_status_code', ['ooo', 'occupied_ooo'])->pluck('room_number')->diff($inhouseRoomNumbers)
            : collect();
        $currentOosRooms = $isSystemDate
            ? $physicalRooms->where('room_status_code', 'oos')->pluck('room_number')->diff($inhouseRoomNumbers)
            : collect();

        // Lịch khóa cũng vậy: khóa đã mở nhưng end_date còn kéo dài (dữ liệu mở khóa cũ
        // không cắt ngày kết thúc) không được loại phòng đang có khách.
        $oooRoomNumbers = $this->lockedRoomNumbers($physicalRoomNumbers, $date, 'OOO')
            ->merge($currentOooRooms)
            ->diff($inhouseRoomNumbers)
            ->unique()
            ->values();
        $oosRoomNumbers = $this->lockedRoomNumbers($physicalRoomNumbers, $date, 'OOS')
            ->merge($currentOosRooms)
            ->diff($inhouseRoomNumbers)
            ->unique()
            ->values();
        $unavailableRoomNumbers = $oooRoomNumbers->merge($oosRoomNumbers)->unique()->values();

        $totalRooms = $physicalRoomNumbers->count();
        $ooo = $oooRoomNumbers->count();
        $oos = $oosRoomNumbers->count();

        // Phòng có thể bán = tổng phòng - OOO (không trừ OOS), như legacy sp_136 "Room available for sale"
        // và popup Thống kê hệ thống cũ (131 - OOO 2 = 129). Cũng là mẫu số công suất.
        $saleableRooms = max(0, $totalRooms - $ooo);
        $occupancyBaseRooms = $saleableRooms;
        // sp_195 trừ cả OOO và OOS khi tính Phòng trống của popup.
        $vacantBaseRooms = $forRoomMapPopup ? $totalRooms - $unavailableRoomNumbers->count() : $saleableRooms;

        $availabilityQuery = fn () => BookingRoom::query()
            ->stayOnly()
            ->whereHas('booking.registrationStatus', fn ($query) => $query->where('is_availability', 1));

        $assignedPhysicalQuery = fn () => $availabilityQuery()
            ->whereIn('room_number', $physicalRoomNumbers)
            ->whereNotIn('room_number', $unavailableRoomNumbers);

        // Reservation chưa gán số phòng vẫn giữ một phòng trong dự báo cuối ngày.
        // Dòng đã gán chỉ được tính nếu là phòng thật và không bị khóa OOO/OOS.
        $stayQuery = fn ($excludedRoomNumbers) => $availabilityQuery()
            ->where(function ($query) use ($physicalRoomNumbers, $excludedRoomNumbers, $hasLegacyRoomClass) {
                $query->where(function ($unassigned) use ($hasLegacyRoomClass) {
                    $unassigned->where(fn ($number) => $number->whereNull('room_number')->orWhere('room_number', ''));
                    $unassigned->whereDoesntHave('roomClass', function ($class) use ($hasLegacyRoomClass) {
                        $class->where('is_active', false);
                        if ($hasLegacyRoomClass) {
                            $class->orWhere('legacy_is_day_use', false);
                        }
                    });
                })
                    ->orWhere(function ($assigned) use ($physicalRoomNumbers, $excludedRoomNumbers) {
                        $assigned->whereIn('room_number', $physicalRoomNumbers)
                            ->whereNotIn('room_number', $excludedRoomNumbers);
                    });
            });
        $forecastQuery = fn () => $stayQuery($unavailableRoomNumbers);
        // Note 22/12: lượt đi không loại phòng khóa OOO/OOS (khách vẫn phải trả phòng), khớp danh sách Phòng chưa trả.
        $departureQuery = fn () => $stayQuery(collect());

        $projectedQuery = fn () => $forecastQuery()
                ->whereDate('arrival_date', '<=', $dateString)
                ->where(function ($query) use ($dateString, $isFutureView) {
                    $query->where(function ($active) use ($dateString, $isFutureView) {
                        $active->where(function ($stays) use ($dateString, $isFutureView) {
                            $stays->where('status', BookingRoom::STATUS_CHECKED_IN)
                                ->orWhere(function ($booked) use ($dateString, $isFutureView) {
                                    $booked->where('status', BookingRoom::STATUS_BOOKED);
                                    if (!$isFutureView) {
                                        // Ngày hệ thống/quá khứ: phòng đặt quá hạn chưa check-in từ hôm trước không nằm trong Đang ở/Dự kiến đến.
                                        $booked->whereDate('arrival_date', $dateString);
                                    }
                                });
                        })->whereDate('departure_date', '>', $dateString);
                    })->orWhere(function ($historical) use ($dateString) {
                        $historical->whereIn('status', [BookingRoom::STATUS_CHECKED_OUT, BookingRoom::STATUS_MOVED])
                            ->whereDate('CheckoutDate', '>', $dateString);
                    });
                });
        // Tiền từ rpt_room_forecast (nếu có) ghi đè số tạm tính từ giá phòng.
        $forecastBreakdown = array_merge(
            $this->forecastBreakdown($projectedQuery(), $occupancyBaseRooms, $forRoomMapPopup, $dateString),
            $this->forecastMoney($date, $saleableRooms)
        );
        if ($forRoomMapPopup) {
            // sp_195 tính theo lượt đang ở hoặc có lịch đến trong ngày, kể cả lượt sẽ trả hôm nay.
            $bookingColumns = $hasLegacyWalkIn ? 'id,is_master_room_rate,legacy_walk_in' : 'id,is_master_room_rate';
            $guestStays = $forecastQuery()
                ->when(
                    $isFutureView,
                    fn ($query) => $query
                        ->whereIn('status', [BookingRoom::STATUS_BOOKED, BookingRoom::STATUS_CHECKED_IN])
                        ->whereDate('arrival_date', '<=', $dateString)
                        ->whereDate('departure_date', '>=', $dateString),
                    fn ($query) => $query->where(fn ($current) => $current
                        ->where('status', BookingRoom::STATUS_CHECKED_IN)
                        ->orWhere(fn ($booked) => $booked
                            ->where('status', BookingRoom::STATUS_BOOKED)
                            ->whereDate('arrival_date', $dateString)))
                )
                ->with('booking:'.$bookingColumns)
                ->get(['booking_id', 'adults']);
            $forecastBreakdown += $this->guestTypeBreakdown($guestStays, fn ($room) => (int) $room->adults, $hasLegacyWalkIn);
        }

        // Xem tương lai (note 30/10): chưa có check-in thực tế ở ngày đó, nên "đang ở" là phòng đã ở từ trước
        // và còn ở qua ngày xem (đặt trước hoặc đang ở hiện tại); phòng đến trong ngày xem thuộc "Đến",
        // khớp ô phòng (occupied) và danh sách Đang ở. Phòng đến trong ngày vẫn nằm trong dự kiến cuối ngày.
        $occupiedCurrent = $isFutureView
            ? $this->summarize(
                $assignedPhysicalQuery()
                    ->whereIn('status', [BookingRoom::STATUS_BOOKED, BookingRoom::STATUS_CHECKED_IN])
                    ->whereDate('arrival_date', '<', $dateString)
                    // Dòng 151 (note 01/12): phòng có ngày đi = ngày xem vẫn đếm là đang ở (như ngày hiện tại).
                    ->whereDate('departure_date', '>=', $dateString)
            )
            : $this->summarize(
                $assignedPhysicalQuery()->where('status', BookingRoom::STATUS_CHECKED_IN)
            );

        // Phòng đến gồm cả reservation chưa gán; phòng đến đã gán chỉ gồm số phòng vật lý.
        $expectedArrivals = $this->summarize(
            $forecastQuery()
                ->where('status', BookingRoom::STATUS_BOOKED)
                ->whereDate('arrival_date', $dateString),
            true,
            true
        );
        $assignedArrivals = $this->summarize(
            $assignedPhysicalQuery()
                ->where('status', BookingRoom::STATUS_BOOKED)
                ->whereDate('arrival_date', $dateString),
            false,
            true
        );
        $arrivalsCheckedIn = $this->summarize(
            $assignedPhysicalQuery()
                ->whereIn('status', [BookingRoom::STATUS_CHECKED_IN, BookingRoom::STATUS_CHECKED_OUT])
                ->whereDate('actual_arrival_date', $dateString),
            false,
            true
        );

        // Note khách (ô Đã đi 2/9, đúng 2/10): phòng đặt trong ngày chưa gán số phòng vẫn là phòng chưa trả,
        // như danh sách Phòng chưa trả -> dùng cùng tập phòng với ô Đến (gồm phòng chưa gán).
        $pendingDepartureFilter = fn ($rooms) => $rooms
                ->where(function ($query) use ($dateString, $isFutureView) {
                    $query->where(function ($checkedIn) use ($dateString, $isFutureView) {
                        // Ngày hệ thống: phòng đang ở đến/quá hạn ngày đi là phòng chưa trả.
                        // Xem tương lai: chỉ phòng đang ở có ngày đi đúng ngày xem (phòng đi ngày trước đã tính ở ngày đó).
                        $checkedIn->where('status', BookingRoom::STATUS_CHECKED_IN)
                            ->whereDate('departure_date', $isFutureView ? '=' : '<=', $dateString);
                    })->orWhere(function ($sameDayReservation) use ($dateString) {
                        // Dòng 392: phòng chưa check-in có ngày đến = ngày đi là phòng đi trong ngày
                        // (không phải phòng đang ở), dù có tick Day Use hay không.
                        $sameDayReservation->where('status', BookingRoom::STATUS_BOOKED)
                            ->whereDate('arrival_date', $dateString)
                            ->whereDate('departure_date', $dateString);
                    });
                    if ($isFutureView) {
                        // Chưa có check-in ở tương lai; ngày đi đã lên lịch vẫn là phòng dự kiến đi.
                        $query->orWhere(function ($scheduledDeparture) use ($dateString) {
                            $scheduledDeparture->where('status', BookingRoom::STATUS_BOOKED)
                                ->whereDate('departure_date', $dateString);
                        });
                    }
                });
        $pendingDepartures = $this->summarize($pendingDepartureFilter($departureQuery()), false, true);
        // Dự kiến cuối ngày chỉ trừ lượt đi của phòng đang được tính trong "Đang ở" (không gồm phòng khóa).
        $pendingDeparturesInOccupancy = $this->summarize($pendingDepartureFilter($forecastQuery()), false, true);
        $departuresCheckedOut = $this->summarize(
            $availabilityQuery()
                ->whereIn('room_number', $physicalRoomNumbers)
                ->where('status', BookingRoom::STATUS_CHECKED_OUT)
                ->whereDate('CheckoutDate', $dateString),
            false,
            true
        );

        // sp_195 đếm từng lượt trả sớm và tổng số người lớn của các lượt đó.
        $earlyDepartures = $this->summarize(
            $assignedPhysicalQuery()
                ->where('status', BookingRoom::STATUS_CHECKED_OUT)
                ->whereDate('CheckoutDate', $dateString)
                ->whereColumn('ActutalNumOfDays', '<', 'NumOfDays'),
            perStay: $forRoomMapPopup,
            adultsOnly: $forRoomMapPopup
        );
        $extendedStays = $this->summarize(
            $assignedPhysicalQuery()
                ->where('status', BookingRoom::STATUS_CHECKED_IN)
                ->whereDate('planned_departure_date', $dateString)
                ->whereColumn('departure_date', '>', 'planned_departure_date')
        );

        $dayRooms = $this->summarize(
            $forecastQuery()
                ->whereIn('status', [
                    BookingRoom::STATUS_BOOKED,
                    BookingRoom::STATUS_CHECKED_IN,
                    BookingRoom::STATUS_CHECKED_OUT,
                ])
                ->when(
                    $forRoomMapPopup,
                    fn ($query) => $query
                        ->whereDate('departure_date', $dateString)
                        ->where(fn ($dayUse) => $dayUse
                            ->where('is_day_use', true)
                            ->orWhereHas('booking', fn ($booking) => $booking->where('is_day_use', true))),
                    fn ($query) => $query->where('is_day_use', true)
                )
                ->whereDate('arrival_date', $dateString),
            includeUnassigned: true,
            perStay: $forRoomMapPopup
        );
        $sameDayReservations = $this->summarize(
            $forecastQuery()
                ->whereIn('status', [
                    BookingRoom::STATUS_BOOKED,
                    BookingRoom::STATUS_CHECKED_IN,
                    BookingRoom::STATUS_CHECKED_OUT,
                ])
                ->whereDate('arrival_date', $dateString)
                ->whereHas('booking', fn ($query) => $query->whereDate('booking_date', $dateString)),
            includeUnassigned: true,
            perStay: $forRoomMapPopup
        );
        $walkIns = $this->summarize(
            $forecastQuery()
                ->whereIn('status', [
                    BookingRoom::STATUS_BOOKED,
                    BookingRoom::STATUS_CHECKED_IN,
                    BookingRoom::STATUS_CHECKED_OUT,
                ])
                ->whereDate('arrival_date', $dateString)
                ->whereHas('booking.customerSource', fn ($query) => $query->whereIn('code', ['WI', 'WALKIN'])),
            true,
            true
        );

        // Dòng 150 (note 27/11): Phòng ở (dự kiến cuối ngày) = phòng đang ở - phòng còn lại chưa out + phòng còn lại chưa in.
        $occupiedProjected = min($saleableRooms, max(0,
            $occupiedCurrent['rooms'] - $pendingDeparturesInOccupancy['rooms'] + $expectedArrivals['rooms']));
        $occupiedProjectedPax = max(0,
            $occupiedCurrent['pax'] - $pendingDeparturesInOccupancy['pax'] + $expectedArrivals['pax']);
        // Phòng ở (ko b/g COMP,HU) = Phòng ở - COMP - HU; Phòng ở (ko b/g HU) = Phòng ở - HU.
        $rate = fn (int $rooms) => $occupancyBaseRooms > 0 ? round($rooms / $occupancyBaseRooms * 100, 2) : 0;
        $compRooms = min((int) $forecastBreakdown['forecast_comp_rooms'], $occupiedProjected);
        $huRooms = min((int) $forecastBreakdown['forecast_hu_rooms'], max(0, $occupiedProjected - $compRooms));
        $compPax = (int) $forecastBreakdown['forecast_comp_pax'];
        $huPax = (int) $forecastBreakdown['forecast_hu_pax'];
        $forecastBreakdown['forecast_comp_rooms'] = $compRooms;
        $forecastBreakdown['forecast_hu_rooms'] = $huRooms;
        $forecastBreakdown['forecast_internal_rooms'] = $huRooms;
        $forecastBreakdown['forecast_chargeable_rooms'] = max(0, $occupiedProjected - $compRooms - $huRooms);
        $forecastBreakdown['forecast_chargeable_pax'] = max(0, $occupiedProjectedPax - $compPax - $huPax);
        $forecastBreakdown['forecast_chargeable_rate'] = $rate($forecastBreakdown['forecast_chargeable_rooms']);
        $forecastBreakdown['forecast_without_hu_rooms'] = max(0, $occupiedProjected - $huRooms);
        $forecastBreakdown['forecast_without_hu_pax'] = max(0, $occupiedProjectedPax - $huPax);
        $forecastBreakdown['forecast_without_hu_rate'] = $rate($forecastBreakdown['forecast_without_hu_rooms']);

        return [
            'total_rooms' => $totalRooms,
            'ooo' => $ooo,
            'oos' => $oos,
            'saleable_rooms' => $saleableRooms,
            'occupancy_base_rooms' => $occupancyBaseRooms,
            'occupied_current' => $occupiedCurrent['rooms'],
            'occupied_current_pax' => $occupiedCurrent['pax'],
            'occupied_projected' => $occupiedProjected,
            'occupied_projected_pax' => $occupiedProjectedPax,
            'vacant_projected' => max(0, $vacantBaseRooms - $occupiedProjected),
            'occupancy_rate' => $occupancyBaseRooms > 0
                ? round(($occupiedProjected / $occupancyBaseRooms) * 100, 2)
                : 0,
            'arrivals_checked_in' => $arrivalsCheckedIn['rooms'],
            'arrivals_checked_in_pax' => $arrivalsCheckedIn['pax'],
            'arrivals_pending' => $expectedArrivals['rooms'],
            'arrivals_pending_pax' => $expectedArrivals['pax'],
            'arrivals_assigned' => $arrivalsCheckedIn['rooms'] + $assignedArrivals['rooms'],
            'arrivals_assigned_pax' => $arrivalsCheckedIn['pax'] + $assignedArrivals['pax'],
            'arrivals_total' => $arrivalsCheckedIn['rooms'] + $expectedArrivals['rooms'],
            'arrivals_total_pax' => $arrivalsCheckedIn['pax'] + $expectedArrivals['pax'],
            'departures_checked_out' => $departuresCheckedOut['rooms'],
            'departures_checked_out_pax' => $departuresCheckedOut['pax'],
            'departures_pending' => $pendingDepartures['rooms'],
            'departures_pending_pax' => $pendingDepartures['pax'],
            'departures_total' => $departuresCheckedOut['rooms'] + $pendingDepartures['rooms'],
            'departures_total_pax' => $departuresCheckedOut['pax'] + $pendingDepartures['pax'],
            'early_departures' => $earlyDepartures['rooms'],
            'early_departures_pax' => $earlyDepartures['pax'],
            'extended_stays' => $extendedStays['rooms'],
            'extended_stays_pax' => $extendedStays['pax'],
            'day_rooms' => $dayRooms['rooms'],
            'day_rooms_pax' => $dayRooms['pax'],
            'same_day_reservations' => $sameDayReservations['rooms'],
            'same_day_reservations_pax' => $sameDayReservations['pax'],
            'walk_in_rooms' => $walkIns['rooms'],
            'walk_in_pax' => $walkIns['pax'],
        ] + $forecastBreakdown + ($forRoomMapPopup ? ['physical_room_numbers' => $physicalRoomNumbers->all()] : []);
    }

    /**
     * Đếm một số phòng đúng một lần. Với reservation chưa gán phòng, mỗi booking_room là một phòng dự kiến.
     * $perStay: đếm theo từng lượt ở (booking_room) như legacy sp_178 (count(*) SP2100) — dùng cho Đến/Đi,
     * vì một phòng có thể trả khách rồi bán tiếp lượt trong ngày (ngày đến = ngày đi) trong cùng một ngày.
     */
    private function summarize($query, bool $includeUnassigned = false, bool $perStay = false, bool $adultsOnly = false): array
    {
        $rows = $query
            ->get(['id', 'room_number', 'adults', 'children_qty', 'babies'])
            ->when(
                $perStay,
                fn ($rows) => $rows->unique('id'),
                fn ($rows) => $includeUnassigned
                    ? $rows->unique(fn ($room) => $room->room_number
                        ? 'room:'.$room->room_number
                        : 'booking-room:'.$room->id)
                    : $rows->unique('room_number')
            );

        return [
            'rooms' => $rows->count(),
            'pax' => $adultsOnly ? (int) $rows->sum('adults') : (int) $rows->sum($this->guestCount(...)),
        ];
    }

    /**
     * Dự báo cuối ngày tách theo mã giá, tính trên cùng tập phòng dự kiến cuối ngày với "Phòng ở".
     * Ưu tiên bill RM đã post (service_bills + room_night_bills), sau đó tới giá dự kiến theo ngày
     * (booking_room_services), cuối cùng mới tới booking_rooms.rate.
     * Xét thanh toán miễn phí (CL / is_free=1) và cấu hình hotel_configs.TachFOC (mặc định 0).
     * Riêng popup sơ đồ phòng ($forRoomMapPopup, task 655): mã FOC chưa post bill/giá 0 cũng tính COMP.
     */
    private function forecastBreakdown($query, int $occupancyBaseRooms, bool $forRoomMapPopup, ?string $dateString = null): array
    {
        $rows = $query
            ->when(!$forRoomMapPopup, fn ($query) => $query->with('booking:id,is_master_room_rate'))
            ->get(['id', 'booking_id', 'room_number', 'adults', 'children_qty', 'babies', 'rate', 'rate_code'])
            ->unique(fn ($room) => $room->room_number ? 'room:'.$room->room_number : 'booking-room:'.$room->id)
            ->values();

        $rowIds = $rows->pluck('id')->all();
        $tachFoc = $this->isTachFocEnabled();
        $dailyRoomRates = $this->plannedDailyRoomRates($rowIds, $dateString);
        $postedRoomNights = $this->postedRoomNightInfo($rowIds, $dateString);

        $effectiveCode = function ($room) use ($postedRoomNights): string {
            $postedCode = $postedRoomNights[$room->id]['rate_code'] ?? '';

            return strtoupper(trim($postedCode !== '' ? $postedCode : (string) $room->rate_code));
        };
        $effectiveRate = function ($room) use ($postedRoomNights, $dailyRoomRates): float {
            if (array_key_exists($room->id, $postedRoomNights)) {
                return (float) $postedRoomNights[$room->id]['room_rate'];
            }
            if ($dailyRoomRates->has($room->id)) {
                return (float) $dailyRoomRates[$room->id];
            }

            return (float) $room->rate;
        };
        $hasRoomNight = fn ($room): bool => array_key_exists($room->id, $postedRoomNights);
        $hasFreePayment = fn ($room): bool => (bool) ($postedRoomNights[$room->id]['has_free_payment'] ?? false);

        $isHu = function ($room) use ($effectiveCode): bool {
            $code = $effectiveCode($room);

            return str_starts_with($code, 'HU') || (bool) preg_match('/HOUSE\s*USE/', $code);
        };
        $isComp = function ($room) use ($isHu, $tachFoc, $forRoomMapPopup, $effectiveCode, $effectiveRate, $hasRoomNight, $hasFreePayment): bool {
            if ($isHu($room)) {
                return false;
            }
            $rate = $effectiveRate($room);
            $free = $hasFreePayment($room);
            if ($tachFoc) {
                return $rate == 0.0 || $free;
            }

            return ($forRoomMapPopup && str_starts_with($effectiveCode($room), 'FOC') && (! $hasRoomNight($room) || $rate == 0.0))
                || $rate == 0.0
                || $free;
        };

        $pax = fn ($list) => (int) $list->sum($this->guestCount(...));
        $rate = fn (int $rooms) => $occupancyBaseRooms > 0 ? round($rooms / $occupancyBaseRooms * 100, 2) : 0;

        $comp = $rows->filter($isComp);
        $hu = $rows->filter(fn ($room) => ! $isComp($room) && $isHu($room));
        $internal = $hu; // Dòng 150: dòng "Phòng nội bộ" = phòng mã giá HU.
        $chargeable = $rows->reject(fn ($room) => $isComp($room) || $isHu($room));
        $revenue = (float) $chargeable->sum($effectiveRate);
        $guestTypes = $forRoomMapPopup ? [] : $this->guestTypeBreakdown($chargeable, $this->guestCount(...));

        return $guestTypes + [
            'forecast_chargeable_rooms' => $chargeable->count(),
            'forecast_chargeable_pax' => $pax($chargeable),
            'forecast_chargeable_rate' => $rate($chargeable->count()),
            'forecast_comp_rooms' => $comp->count(),
            'forecast_comp_pax' => $pax($comp),
            'forecast_without_hu_rooms' => $chargeable->count() + $comp->count(),
            'forecast_without_hu_pax' => $pax($chargeable) + $pax($comp),
            'forecast_without_hu_rate' => $rate($chargeable->count() + $comp->count()),
            'forecast_hu_rooms' => $hu->count(),
            'forecast_hu_pax' => $pax($hu),
            'forecast_internal_rooms' => $internal->count(),
            'forecast_internal_pax' => $pax($internal),
            'forecast_revenue' => round($revenue),
            'forecast_average_rate' => $chargeable->count() > 0 ? round($revenue / $chargeable->count()) : 0,
        ];
    }

    private function isTachFocEnabled(): bool
    {
        if (! Schema::hasTable('hotel_configs')
            || ! Schema::hasColumn('hotel_configs', 'name')
            || ! Schema::hasColumn('hotel_configs', 'value')) {
            return false;
        }

        $raw = DB::table('hotel_configs')
            ->whereRaw("LOWER(name) = 'tachfoc'")
            ->value('value');

        return in_array(strtolower(trim((string) $raw)), ['1', 'true', 'yes'], true);
    }

    private function plannedDailyRoomRates(array $rowIds, ?string $dateString): Collection
    {
        if ($dateString === null || $rowIds === [] || ! Schema::hasTable('booking_room_services')) {
            return collect();
        }

        return DB::table('booking_room_services')
            ->whereIn('booking_room_id', $rowIds)
            ->whereNull('deleted_at')
            ->where('service_code', 'RM')
            ->whereDate('service_date', $dateString)
            ->groupBy('booking_room_id')
            ->selectRaw('booking_room_id, SUM(COALESCE(total_amount, quantity * rate, 0)) AS room_rate')
            ->pluck('room_rate', 'booking_room_id');
    }

    /**
     * Đọc tiền phòng, mã giá và cờ thanh toán miễn phí (CL / is_free=1) từ bill RM đêm đã post.
     * Guard Schema để giữ tương thích test SQLite tối giản.
     *
     * @return array<string, array{rate_code: string, room_rate: float, has_free_payment: bool}>
     */
    private function postedRoomNightInfo(array $rowIds, ?string $dateString): array
    {
        if ($dateString === null || $rowIds === []
            || ! Schema::hasTable('service_bills')
            || ! Schema::hasTable('room_night_bills')) {
            return [];
        }

        $hasRentalRoom2 = Schema::hasColumn('service_bills', 'RentalRoomId2');
        $hasStatus = Schema::hasColumn('service_bills', 'Status');
        $hasEdit = Schema::hasColumn('service_bills', 'Edit');
        $hasPaymentId = Schema::hasColumn('service_bills', 'PaymentId');
        $hasRnbRate = Schema::hasColumn('room_night_bills', 'rate');
        $hasRnbRateCode = Schema::hasColumn('room_night_bills', 'rate_code');
        $hasRnbDate = Schema::hasColumn('room_night_bills', 'date');
        $hasRnbIsNight = Schema::hasColumn('room_night_bills', 'is_room_night');

        $roomIdExpr = $hasRentalRoom2
            ? "COALESCE(NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0'), NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0'))"
            : "NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0')";
        $rateExpr = $hasRnbRate ? 'COALESCE(rnb.rate, sb.Amount, 0)' : 'COALESCE(sb.Amount, 0)';
        $rateCodeExpr = $hasRnbRateCode ? "COALESCE(rnb.rate_code, '')" : "''";

        $nextDateString = Carbon::parse($dateString)->addDay()->toDateString();

        $query = DB::table('service_bills as sb')
            ->join('room_night_bills as rnb', 'rnb.bill_id', '=', 'sb.Ma')
            ->whereRaw("UPPER(TRIM(COALESCE(sb.ServiceId, ''))) = 'RM'")
            ->whereIn(DB::raw($roomIdExpr), $rowIds);

        if ($hasEdit) {
            $query->whereRaw('COALESCE(sb.Edit, 0) = 0');
        }
        if ($hasStatus) {
            $query->whereRaw('COALESCE(sb.Status, 1) <> 3');
        }
        if ($hasRnbIsNight) {
            $query->whereRaw('COALESCE(rnb.is_room_night, 0) = 1');
        }

        if ($hasRnbDate) {
            $query->where(function ($w) use ($dateString, $nextDateString) {
                $w->where(function ($r) use ($dateString, $nextDateString) {
                    $r->whereNotNull('rnb.date')
                        ->where('rnb.date', '>=', $dateString)
                        ->where('rnb.date', '<', $nextDateString);
                })->orWhere(function ($s) use ($dateString, $nextDateString) {
                    $s->whereNull('rnb.date')
                        ->where('sb.Date', '>=', $dateString)
                        ->where('sb.Date', '<', $nextDateString);
                });
            });
        } else {
            $query->where('sb.Date', '>=', $dateString)->where('sb.Date', '<', $nextDateString);
        }

        $selectPayment = $hasPaymentId ? 'sb.PaymentId as payment_id' : 'NULL as payment_id';
        $bills = $query->selectRaw("{$roomIdExpr} as room_id, {$rateExpr} as room_rate, {$rateCodeExpr} as rate_code, {$selectPayment}")->get();

        if ($bills->isEmpty()) {
            return [];
        }

        $freePaymentIds = $this->freePaymentIds(
            $bills->pluck('payment_id')->filter(fn ($id) => $id !== null && $id !== '')->unique()->values()->all()
        );

        $info = [];
        foreach ($bills as $bill) {
            $roomId = (string) $bill->room_id;
            if ($roomId === '') {
                continue;
            }
            if (! isset($info[$roomId])) {
                $info[$roomId] = [
                    'rate_code' => '',
                    'room_rate' => 0.0,
                    'has_free_payment' => false,
                ];
            }
            $info[$roomId]['room_rate'] += (float) $bill->room_rate;
            $code = strtoupper(trim((string) ($bill->rate_code ?? '')));
            if ($code !== '' && $info[$roomId]['rate_code'] === '') {
                $info[$roomId]['rate_code'] = $code;
            }
            $pid = (string) ($bill->payment_id ?? '');
            if ($pid !== '' && isset($freePaymentIds[$pid])) {
                $info[$roomId]['has_free_payment'] = true;
            }
        }

        return $info;
    }

    /**
     * @return array<string, true>
     */
    private function freePaymentIds(array $paymentIds): array
    {
        if ($paymentIds === []
            || ! Schema::hasTable('payments')
            || ! Schema::hasTable('payment_methods')
            || ! Schema::hasColumn('payments', 'payment_id')
            || ! Schema::hasColumn('payments', 'payment_method_id')
            || ! Schema::hasColumn('payment_methods', 'code')) {
            return [];
        }

        $hasLegacyId = Schema::hasColumn('payment_methods', 'legacy_id');
        $hasIsFree = Schema::hasColumn('payment_methods', 'is_free');
        $hasDeletedAt = Schema::hasColumn('payments', 'deleted_at');
        $hasEditFlag = Schema::hasColumn('payments', 'edit_flag');
        $hasStatus = Schema::hasColumn('payments', 'status');

        $query = DB::table('payments as p')
            ->leftJoin('payment_methods as pm', function ($join) use ($hasLegacyId) {
                $join->on('pm.code', '=', 'p.payment_method_id');
                if ($hasLegacyId) {
                    $join->orOn(DB::raw('CAST(pm.legacy_id AS CHAR)'), '=', DB::raw('CAST(p.payment_method_id AS CHAR)'));
                }
            })
            ->whereIn('p.payment_id', $paymentIds);

        if ($hasDeletedAt) {
            $query->whereNull('p.deleted_at');
        }
        if ($hasEditFlag) {
            $query->whereRaw('COALESCE(p.edit_flag, 0) = 0');
        }
        if ($hasStatus) {
            $query->whereRaw('COALESCE(p.status, 1) NOT IN (3, 4)');
        }

        $query->where(function ($w) use ($hasIsFree) {
            $w->whereRaw("UPPER(TRIM(COALESCE(p.payment_method_id, ''))) = 'CL'")
                ->orWhereRaw("UPPER(TRIM(COALESCE(pm.code, ''))) = 'CL'");
            if ($hasIsFree) {
                $w->orWhereRaw('COALESCE(pm.is_free, 0) = 1');
            }
        });

        $ids = [];
        foreach ($query->pluck('p.payment_id') as $pid) {
            $ids[(string) $pid] = true;
        }

        return $ids;
    }

    private function guestTypeBreakdown(Collection $stays, callable $guestCount, bool $hasLegacyWalkIn = false): array
    {
        [$group, $retail] = $stays->partition(function (BookingRoom $room) use ($hasLegacyWalkIn) {
            $walkIn = $hasLegacyWalkIn ? $room->booking?->legacy_walk_in : null;

            return $walkIn === null ? (bool) $room->booking?->is_master_room_rate : !(bool) $walkIn;
        });

        return [
            'forecast_group_rooms' => $group->count(),
            'forecast_group_pax' => (int) $group->sum($guestCount),
            'forecast_retail_rooms' => $retail->count(),
            'forecast_retail_pax' => (int) $retail->sum($guestCount),
        ];
    }

    private function guestCount(BookingRoom $room): int
    {
        return (int) $room->adults + (int) $room->children_qty + (int) $room->babies;
    }

    /**
     * Tiền dự báo của ngày (popup Thống kê): dùng chung thủ tục rpt_room_forecast (port legacy sp_023/sp_136,
     * cùng nguồn Báo cáo dự đoán bán phòng và Dashboard) để lấy tiền phòng thực tế từng đêm (bill đã post,
     * giá theo đêm, RMDay, ER) thay vì cộng giá gốc booking_rooms.rate. Không chạy được (SQLite test) thì giữ
     * số tính từ giá phòng trong forecastBreakdown.
     */
    private function forecastMoney(Carbon $date, int $saleableRooms): array
    {
        try {
            if (\Illuminate\Support\Facades\DB::connection()->getDriverName() !== 'mysql') {
                return [];
            }
            $day = $date->toDateString();
            $row = collect(\Illuminate\Support\Facades\DB::select('CALL rpt_room_forecast(?, ?, ?, ?, ?, ?, ?, ?)', [$day, $day, '', '', '', 0, 1, '']))->first();
            if (!$row) {
                return [];
            }
            $row = (array) $row;
            $revenue = (float) ($row['Revenue'] ?? 0);

            return [
                'forecast_revenue' => round($revenue),
                'forecast_average_rate' => round((float) ($row['AvgRate'] ?? 0)),
                'forecast_revpar' => $saleableRooms > 0 ? round($revenue / $saleableRooms) : 0,
                'forecast_money_source' => 'rpt_room_forecast',
            ];
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Room map forecast money: '.$e->getMessage());

            return [];
        }
    }

    private function lockedRoomNumbers($physicalRoomNumbers, Carbon $date, string $lockType)
    {
        $dateStr = $date->toDateString();
        $defineLockTime = \App\Models\HotelConfig::where('name', 'FrmOOO_DefineLockByTime')->value('value') ?? '12:00';

        $locks = RoomLock::query()
            ->whereIn('room_number', $physicalRoomNumbers)
            ->where('lock_type', $lockType)
            ->where('start_date', '<=', $date->copy()->endOfDay())
            ->where('end_date', '>=', $date->copy()->startOfDay())
            ->whereIn('is_active', [RoomLock::STATUS_ACTIVE, RoomLock::STATUS_UNLOCKED])
            ->get(['room_number', 'start_date', 'end_date', 'is_active']);

        return $locks->filter(function ($lock) use ($dateStr, $defineLockTime) {
            $lockStart = Carbon::parse($lock->start_date)->toDateString();
            $lockEnd = Carbon::parse($lock->end_date)->toDateString();

            // Nếu phòng đã mở khóa (is_active = 2) và ngày xét là ngày kết thúc của khóa phòng
            if ($lock->is_active == RoomLock::STATUS_UNLOCKED && $dateStr === $lockEnd && $lockStart !== $lockEnd) {
                $endTime = Carbon::parse($lock->end_date)->format('H:i');
                if ($endTime < $defineLockTime) {
                    return false;
                }
            }
            return true;
        })->pluck('room_number')->unique();
    }
}
