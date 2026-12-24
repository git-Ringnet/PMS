<?php

namespace App\Services;

use App\Models\BookingRoom;
use App\Models\BookingRoomService;
use App\Models\RoomNightBill;
use App\Models\Payment;
use App\Models\SalesInvoice;
use App\Models\ServiceBill;
use Carbon\Carbon;

/**
 * Shared rules for keeping billing provenance intact across room moves.
 */
class BookingRoomMoveService
{
    /**
     * Return this stay segment and its full-move ancestors, newest first.
     * The move_room link is only written when every guest leaves the source;
     * partial moves intentionally do not join this dedupe chain.
     *
     * @return list<string>
     */
    public function previousRoomIds(BookingRoom $room): array
    {
        $ids = [];
        $visited = [];
        $cursor = $room;

        while ($cursor && !isset($visited[(string) $cursor->id])) {
            $visited[(string) $cursor->id] = true;
            $ids[] = (string) $cursor->id;
            $previousRoom = $cursor->movedFromRoom()->first();
            $cursor = $previousRoom && (string) $previousRoom->booking_id === (string) $room->booking_id
                ? $previousRoom
                : null;
        }

        return $ids;
    }

    /**
     * Whether this booking already has a live RM bill for a moved stay segment.
     * RentalRoomId1 is the original owner, including when the bill is on Master.
     */
    public function hasPostedRoomNight(BookingRoom $room, Carbon|string $date, ?bool $expectedRoomNight = null): bool
    {
        $dateString = $date instanceof Carbon ? $date->toDateString() : Carbon::parse($date)->toDateString();
        $billIds = ServiceBill::query()
            ->where('RegisterId1', $room->booking_id)
            ->whereIn('RentalRoomId1', $this->previousRoomIds($room))
            ->where('ServiceId', BookingRoomService::CODE_ROOM)
            ->whereDate('Date', $dateString)
            ->whereIn('Status', [1, 2])
            ->where('Edit', 0)
            ->pluck('Ma');

        if ($billIds->isEmpty()) {
            return false;
        }

        $roomNightBills = RoomNightBill::query()->whereIn('bill_id', $billIds);
        if ($expectedRoomNight !== null) {
            $roomNightBills->where('is_room_night', $expectedRoomNight);
        }

        return $roomNightBills->exists();
    }

    /**
     * Check for a posted setup-service bill on an earlier full-move segment.
     * This prevents lifecycle synchronization from recreating a charge that
     * was already posted before the guest moved.
     *
     * @param list<string> $serviceCodes
     */
    public function hasPostedService(BookingRoom $room, Carbon|string $date, array $serviceCodes): bool
    {
        $sourceRoomIds = array_values(array_filter(
            $this->previousRoomIds($room),
            fn (string $id): bool => $id !== (string) $room->id,
        ));
        if (!$sourceRoomIds || !$serviceCodes) {
            return false;
        }

        $dateString = $date instanceof Carbon ? $date->toDateString() : Carbon::parse($date)->toDateString();

        return ServiceBill::query()
            ->where('RegisterId1', $room->booking_id)
            ->whereIn('RentalRoomId1', $sourceRoomIds)
            ->whereIn('ServiceId', $serviceCodes)
            ->whereDate('Date', $dateString)
            ->whereIn('Status', [1, 2])
            ->where('Edit', 0)
            ->exists();
    }

    /**
     * Read-only bill references from prior full-move segments. These remain
     * owned by the source room/Master and are never converted into new service
     * rows or revenue on the target.
     *
     * @return list<array<string, mixed>>
     */
    public function postedHistoryBills(BookingRoom $room): array
    {
        $sourceRoomIds = array_values(array_filter(
            $this->previousRoomIds($room),
            fn (string $id): bool => $id !== (string) $room->id,
        ));
        if (!$sourceRoomIds) {
            return [];
        }

        return ServiceBill::query()
            ->where('RegisterId1', $room->booking_id)
            ->whereIn('RentalRoomId1', $sourceRoomIds)
            ->whereDate('Date', '>=', $room->arrival_date->toDateString())
            ->whereDate('Date', '<', $room->departure_date->toDateString())
            ->whereIn('Status', [1, 2])
            ->where('Edit', 0)
            ->orderBy('Date')
            ->orderBy('Ma')
            ->get(['Ma', 'Date', 'ServiceId', 'DescriptionServive', 'Quantity', 'Amount', 'RentalRoomId1', 'RentalRoomId2', 'Folio'])
            ->map(fn (ServiceBill $bill): array => [
                'bill_id' => $bill->Ma,
                'date' => $bill->Date,
                'service_code' => $bill->ServiceId,
                'description' => $bill->DescriptionServive,
                'quantity' => $bill->Quantity,
                'amount' => $bill->Amount,
                'source_room_id' => $bill->RentalRoomId1,
                'folio_room_id' => $bill->RentalRoomId2,
                'folio' => $bill->Folio,
                'is_posted_reference' => true,
            ])
            ->unique('bill_id')
            ->values()
            ->all();
    }

    /**
     * Move future, unposted setup to the next full-move segment.
     * Posted rows and their source ownership are immutable history.
     */
    public function transferUnpostedServices(BookingRoom $source, BookingRoom $target, string $fromDate, string $untilDate): void
    {
        BookingRoomService::query()
            ->where('booking_room_id', $source->id)
            ->where('is_posted', 0)
            ->whereDate('service_date', '>=', $fromDate)
            ->whereDate('service_date', '<', $untilDate)
            ->update(['booking_room_id' => $target->id]);
    }

    /**
     * Copy future, unposted setup for a partial move while leaving the source
     * rows and their independent setup intact.
     *
     * Dòng 308: EB của đêm đã post (ở phòng này hoặc phòng trước đó nếu đã chuyển cả phòng)
     * vẫn là thiết lập của phòng mới, nên tạo dòng EB chưa post. Bill đã post giữ nguyên.
     */
    public function copyUnpostedServices(
        BookingRoom $source,
        BookingRoom $target,
        string $fromDate,
        string $untilDate,
        array $movedGuestIds = [],
    ): void
    {
        $extraBedCodes = array_values(array_filter([
            BookingRoomService::CODE_EXTRA_BED,
            BookingRoomService::catalogCode(BookingRoomService::CODE_EXTRA_BED),
        ]));
        $services = BookingRoomService::query()
            ->where(function ($query) use ($source, $extraBedCodes): void {
                $query->where(fn ($own) => $own->where('booking_room_id', $source->id)->where('is_posted', 0))
                    ->orWhere(fn ($posted) => $posted->whereIn('booking_room_id', $this->previousRoomIds($source))
                        ->where('is_posted', 1)
                        ->whereIn('service_code', $extraBedCodes));
            })
            ->whereDate('service_date', '>=', $fromDate)
            ->whereDate('service_date', '<', $untilDate)
            ->where(function ($query) use ($movedGuestIds): void {
                $query->whereNull('guest_id');
                if ($movedGuestIds) {
                    $query->orWhereIn('guest_id', $movedGuestIds);
                }
            })
            ->get();
        $slot = fn (BookingRoomService $row): string => implode('|', [
            $row->service_code,
            Carbon::parse($row->service_date)->toDateString(),
            $row->guest_id,
        ]);
        $unpostedSlots = $services->where('is_posted', 0)->map($slot)->flip();
        $services = $services
            ->reject(fn (BookingRoomService $row): bool => (int) $row->is_posted === 1 && $unpostedSlots->has($slot($row)))
            ->unique(fn (BookingRoomService $row): string => (int) $row->is_posted === 1 ? $slot($row) : 'plan:' . $row->id);

        foreach ($services as $service) {
            $copy = $service->replicate();
            $copy->booking_room_id = $target->id;
            $copy->service_bill_id = null;
            $copy->service_bill_detail_no = null;
            $copy->is_posted = 0;
            $copy->posted_at = null;
            $copy->save();
        }
    }

    /**
     * Query active (Edit=0) ServiceBill rows currently owned by a room folio.
     * Excludes bills currently on Master (blank RentalRoomId2 with non-blank RegisterID2)
     * and bills already transferred to another room.
     * Note: RegisterID2 is BIGINT UNSIGNED, so never compare it to '' under MariaDB/MySQL strict mode.
     */
    public function activeRoomBillsQuery(BookingRoom $source)
    {
        $isBlankString = fn ($query, string $column) => $query->where(
            fn ($blank) => $blank->whereNull($column)->orWhere($column, '')->orWhere($column, '0')
        );
        $isBlankInt = fn ($query, string $column) => $query->where(
            fn ($blank) => $blank->whereNull($column)->orWhere($column, 0)
        );

        return ServiceBill::query()
            ->where('Edit', 0)
            ->where(function ($query) use ($source, $isBlankString, $isBlankInt) {
                $query->where('RentalRoomId2', (string) $source->id)
                    ->orWhere(function ($legacy) use ($source, $isBlankString, $isBlankInt) {
                        $legacy->where('RentalRoomId1', (string) $source->id);
                        $isBlankString($legacy, 'RentalRoomId2');
                        $isBlankInt($legacy, 'RegisterID2');
                    });
            });
    }

    /**
     * Dòng 512: khoản thanh toán/cọc và hóa đơn thanh toán đi theo folio sang phòng mới,
     * giống bill dịch vụ. Chuyển cả phòng (hoặc khách chính ở chế độ gộp) thì mang hết khoản của phòng;
     * chuyển khách lẻ thì chỉ mang khoản của khách đó (kèm khoản chưa gán khách nếu chuyển khách chính ở chế độ phòng trống).
     * Khoản ở master (không gắn phòng) giữ nguyên. Khi gộp khác booking, đồng bộ booking_id và bookings.payment_value ở cả hai booking.
     */
    public function transferPayments(
        BookingRoom $source,
        BookingRoom $target,
        array $movedGuestIds,
        bool $moveAll,
        bool $includeUnassignedGuest = false,
        ?string $fallbackGuestId = null,
    ): void {
        $movedGuestIdStrings = array_map('strval', $movedGuestIds);
        $scope = fn ($query) => $query->where('booking_room_id', $source->id)
            ->when(! $moveAll, function ($q) use ($movedGuestIdStrings, $includeUnassignedGuest) {
                if ($includeUnassignedGuest) {
                    $q->where(function ($inner) use ($movedGuestIdStrings) {
                        if ($movedGuestIdStrings) {
                            $inner->whereIn('guest_id', $movedGuestIdStrings)
                                ->orWhereNull('guest_id')
                                ->orWhere('guest_id', '');
                        } else {
                            $inner->whereNull('guest_id')->orWhere('guest_id', '');
                        }
                    });
                } else {
                    $q->whereIn('guest_id', $movedGuestIdStrings);
                }
            });

        $isCrossBooking = (string) $source->booking_id !== (string) $target->booking_id;
        $shouldRemapGuest = $moveAll && $fallbackGuestId !== null && $fallbackGuestId !== '';

        $paymentsToMove = Payment::query()
            ->where($scope)
            ->where(fn ($q) => $q->whereNull('edit_flag')->orWhere('edit_flag', 0))
            ->get();

        foreach ($paymentsToMove as $payment) {
            $attrs = ['booking_room_id' => $target->id];
            if ($isCrossBooking) {
                $attrs['booking_id'] = $target->booking_id;
            }
            if ($shouldRemapGuest && !empty($payment->guest_id) && !in_array((string) $payment->guest_id, $movedGuestIdStrings, true)) {
                $attrs['guest_id'] = $fallbackGuestId;
            }
            $payment->forceFill($attrs)->save();
        }

        // Chỉ chuyển hóa đơn thanh toán đang hoạt động (không chuyển hóa đơn đã hủy status=0/3).
        SalesInvoice::query()
            ->where($scope)
            ->where(fn ($q) => $q->whereNull('status')->orWhereNotIn('status', [0, 3]))
            ->get()
            ->each(function (SalesInvoice $invoice) use ($target, $isCrossBooking, $shouldRemapGuest, $fallbackGuestId, $movedGuestIdStrings): void {
                $nextGuestId = $invoice->guest_id;
                if ($shouldRemapGuest && !empty($nextGuestId) && !in_array((string) $nextGuestId, $movedGuestIdStrings, true)) {
                    $nextGuestId = $fallbackGuestId;
                }
                $attrs = [
                    'booking_room_id' => $target->id,
                    'guest_id' => $nextGuestId,
                    'guest_room_id' => $nextGuestId ? $target->id . $nextGuestId : $target->id,
                    'room' => 'R:' . $target->room_number,
                ];
                if ($isCrossBooking) {
                    $attrs['booking_id'] = $target->booking_id;
                }
                $invoice->forceFill($attrs)->save();
            });

        if ($isCrossBooking && $paymentsToMove->isNotEmpty()) {
            $this->syncBookingPaymentValue($source->booking_id);
            $this->syncBookingPaymentValue($target->booking_id);
        }
    }

    private function syncBookingPaymentValue($bookingId): void
    {
        if (!$bookingId) {
            return;
        }

        $total = (float) Payment::where('booking_id', $bookingId)
            ->where(function ($query) {
                $query->where(function ($deposit) {
                    $deposit->where('pack2', Payment::PACK2_DEPOSIT)
                        ->where(function ($pack4) {
                            $pack4->whereNull('pack4')->orWhere('pack4', '!=', 'PY');
                        });
                })->orWhere('pack4', Payment::PACK4_ADVANCE);
            })
            ->where(fn ($q) => $q->whereNull('edit_flag')->orWhere('edit_flag', 0))
            ->whereNull('deleted_at')
            ->sum('amount');

        \App\Models\Booking::where('id', $bookingId)->update(['payment_value' => max(0.0, $total)]);
    }
}
