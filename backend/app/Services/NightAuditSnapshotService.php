<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingRoom;
use App\Models\BookingRoomGuest;
use App\Models\BookingRoomService;
use App\Models\Company;
use App\Models\Guest;
use App\Models\HotelConfig;
use App\Models\HotelSetting;
use App\Models\Nationality;
use App\Models\NightAuditAgencyProductivityKpiSnapshot;
use App\Models\NightAuditAgencyProductivitySnapshot;
use App\Models\NightAuditInhouseSnapshot;
use App\Models\NightAuditRoomSalesForecastDetailSnapshot;
use App\Models\NightAuditRoomSalesForecastSnapshot;
use App\Models\NightAuditRoomTypeSnapshot;
use App\Models\NightAuditRun;
use App\Models\NightAuditRunStep;
use App\Models\Room;
use App\Models\RoomClass;
use App\Models\RoomLock;
use App\Models\RoomNightBill;
use App\Models\ServiceBill;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class NightAuditSnapshotService
{
    /** @var array<string, bool> */
    private array $legacyDayUseColumnCache = [];

    /**
     * Khởi tạo hoặc lấy step log theo thứ tự.
     */
    public function createStep(NightAuditRun $run, string $stepCode, string $stepName, int $order): NightAuditRunStep
    {
        return NightAuditRunStep::firstOrCreate(
            [
                'run_id'    => $run->id,
                'step_code' => $stepCode,
            ],
            [
                'step_name'  => $stepName,
                'step_order' => $order,
                'status'     => 'pending',
            ]
        );
    }

    public function markStepRunning(NightAuditRunStep $step): void
    {
        $step->update([
            'status'     => 'running',
            'started_at' => now(),
        ]);
    }

    public function markStepSucceeded(NightAuditRunStep $step, int $affectedRows = 0, ?array $summary = null): void
    {
        $step->update([
            'status'        => 'succeeded',
            'finished_at'   => now(),
            'affected_rows' => $affectedRows,
            'summary'       => $summary,
        ]);
    }

    public function markStepFailed(NightAuditRunStep $step, string $errorMessage): void
    {
        $step->update([
            'status'        => 'failed',
            'finished_at'   => now(),
            'error_message' => $errorMessage,
        ]);
    }

    public function markStepSkipped(NightAuditRunStep $step, string $reason): void
    {
        $step->update([
            'status'        => 'skipped_unconfigured',
            'started_at'    => now(),
            'finished_at'   => now(),
            'affected_rows' => 0,
            'summary'       => ['reason' => $reason],
        ]);
    }

    /**
     * Truy vấn ServiceBill hợp lệ cho Night Audit snapshots:
     * loại bill đã xóa/sửa (Edit<>0), bill hủy (Status=3), booking đã xóa/hủy/folio ảo (is_service_only),
     * phòng nội bộ (is_internal=1) và phòng ảo (0%).
     * Với $excludeUnavailableBooking=false (SP7003/SP7005): giữ bill RM No-Show đã post theo RC-5 (sp_023).
     */
    private function filteredAuditBillsQuery(string $dateStr, bool $excludeUnavailableBooking = false)
    {
        $query = DB::table('service_bills as sb')
            ->leftJoin('booking_rooms as br', 'br.id', '=', DB::raw("COALESCE(NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0'), NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0'))"))
            ->leftJoin('bookings as b', 'b.id', '=', DB::raw('COALESCE(br.booking_id, NULLIF(sb.RegisterId1, 0), NULLIF(sb.RegisterID2, 0))'))
            ->leftJoin('rooms as r', 'r.room_number', '=', 'br.room_number')
            ->whereDate('sb.Date', $dateStr)
            ->where('sb.DepartmentId', 'FO')
            ->whereRaw('COALESCE(sb.Edit, 0) = 0')
            ->whereRaw('COALESCE(sb.Status, 0) <> 3')
            ->where(static function ($q): void {
                $q->whereNull('b.id')->orWhere(static function ($valid): void {
                    $valid->whereNull('b.deleted_at')
                        ->whereRaw('COALESCE(b.status, 0) <> 3')
                        ->whereRaw('COALESCE(b.is_service_only, 0) = 0');
                });
            })
            ->where(static function ($q): void {
                $q->whereNull('r.is_internal')->orWhere('r.is_internal', 0);
            })
            ->where(static function ($q): void {
                $q->whereNull('br.room_number')
                    ->orWhere('br.room_number', '')
                    ->orWhere('br.room_number', 'not like', '0%');
            });

        if ($excludeUnavailableBooking) {
            $query->leftJoin('registration_statuses as rs', 'rs.booking_status_id', '=', 'b.registration_status_id')
                ->leftJoin('registration_statuses as rs_legacy', static function ($join): void {
                    $join->on('rs_legacy.id', '=', 'b.registration_status_id')->whereNull('rs.id');
                })
                ->where(static function ($q): void {
                    $q->whereNull('b.id')->orWhereRaw('COALESCE(b.status, 0) <> 4');
                })
                ->whereRaw('COALESCE(rs.is_availability, rs_legacy.is_availability, 1) = 1');
        }

        return $query;
    }

    /**
     * Truy vấn BookingRoom lưu trú thật có tính khả dụng (loại phòng nội bộ, phòng 0%, booking xóa/hủy/no-show/chưa chắc chắn).
     * Tương thích cả DB thật và SQLite test khi bảng registration_statuses trống (mặc định khả dụng = 1).
     */
    private function stayAvailableRoomsQuery()
    {
        return BookingRoom::query()
            ->stayOnly()
            ->whereHas('booking', static function ($b): void {
                $b->whereNull('deleted_at')
                    ->whereNotIn('status', [Booking::STATUS_DELETED, Booking::STATUS_NO_SHOW])
                    ->where(static function ($svc): void {
                        $svc->whereNull('is_service_only')->orWhere('is_service_only', 0);
                    })
                    ->whereRaw(
                        'COALESCE('
                        . '(SELECT rs1.is_availability FROM registration_statuses rs1 WHERE rs1.booking_status_id = bookings.registration_status_id LIMIT 1), '
                        . '(SELECT rs2.is_availability FROM registration_statuses rs2 WHERE rs2.id = bookings.registration_status_id LIMIT 1), '
                        . '1) = 1'
                    );
            });
    }

    private function hasLegacyDayUseRoomClassColumn(): bool
    {
        $connName = (string) (DB::getDefaultConnection() ?: 'default');
        if (! array_key_exists($connName, $this->legacyDayUseColumnCache)) {
            $this->legacyDayUseColumnCache[$connName] = Schema::hasColumn('room_classes', 'legacy_is_day_use');
        }

        return $this->legacyDayUseColumnCache[$connName];
    }

    /**
     * Danh sách phòng vật lý có thể bán (đồng nhất với rpt_room_forecast / rpt_weekly_room_report):
     * loại phòng nội bộ (is_internal = 1), phòng ảo (0%), và hạng phòng legacy_is_day_use = 0 (vd NOTUSE trên Navy).
     */
    private function sellableRoomsQuery(?int $roomClassId = null)
    {
        $query = DB::table('rooms')
            ->where(static function ($q): void {
                $q->whereNull('rooms.is_internal')->orWhere('rooms.is_internal', 0);
            })
            ->where(static function ($q): void {
                $q->whereNull('rooms.room_number')
                    ->orWhere('rooms.room_number', 'not like', '0%');
            });

        if ($roomClassId !== null) {
            $query->where('rooms.room_class_id', $roomClassId);
        }

        if ($this->hasLegacyDayUseRoomClassColumn()) {
            $query->leftJoin('room_classes', 'room_classes.id', '=', 'rooms.room_class_id')
                ->whereRaw('COALESCE(room_classes.legacy_is_day_use, 1) = 1');
        }

        return $query;
    }

    /**
     * SP7000: Năng suất công ty/đại lý theo ngày (Agency Productivity)
     */
    public function captureAgencyProductivity(Carbon $closingDate, NightAuditRun $run): int
    {
        $dateStr = $closingDate->toDateString();

        // Xóa snapshot cũ cùng ngày nếu rerun được cho phép trong cùng transaction
        NightAuditAgencyProductivitySnapshot::whereDate('snapshot_date', $dateStr)->delete();

        // 1. Tính tổng phòng khả dụng (RAV) của khách sạn tại ngày đóng
        $totalPhysicalRooms = (int) $this->sellableRoomsQuery()->count();

        $totalOOO = $this->countOooRoomsForDate($dateStr);

        $hotelRAV = max(1, $totalPhysicalRooms - $totalOOO);

        // 2. Lấy bills tiền phòng và dịch vụ hợp lệ cho ngày đóng
        $bills = $this->filteredAuditBillsQuery($dateStr, true)
            ->get([
                'sb.Ma', 'sb.ServiceId', 'sb.Amount', 'sb.RegisterId1', 'sb.RegisterID2',
                'sb.CompanyId1', 'sb.CompanyId2', 'sb.RentalRoomId1', 'sb.RentalRoomId2', 'sb.Username',
                'b.id as resolved_booking_id', 'b.company_id as booking_company_id',
                'b.market_id as booking_market_id', 'b.customer_source_id as booking_source_id',
                'b.sales_person as booking_sales_person',
                'br.id as resolved_room_id', 'r.area as room_area',
            ]);

        $billIds = $bills->pluck('Ma');
        $roomNightBills = RoomNightBill::whereIn('bill_id', $billIds)->get()->keyBy('bill_id');
        $supplementalBillIds = ServiceBill::whereIn('Ma', $billIds)
            ->onlySupplementalRoomCharge()
            ->pluck('Ma')
            ->flip();
        $companyNames = Company::whereIn(
            'id',
            $bills->map(fn ($b) => $b->CompanyId1 ?: ($b->booking_company_id ?: $b->CompanyId2))->filter()->unique()->values()
        )->pluck('name', 'id');

        $groups = [];
        $totalHotelRevenue = 0.0;

        foreach ($bills as $bill) {
            $rnb = $roomNightBills->get($bill->Ma);
            $serviceId = strtoupper((string) $bill->ServiceId);
            $amount = (float) $bill->Amount;

            $companyId = (int) ($bill->CompanyId1 ?: ($bill->booking_company_id ?: ($bill->CompanyId2 ?: 0)));
            $companyName = ($companyId > 0 && isset($companyNames[$companyId]))
                ? (string) $companyNames[$companyId]
                : 'Khách lẻ';

            $marketSegment = (string) ($bill->booking_market_id ?: '1');
            $sourceCode = (string) ($bill->booking_source_id ?: '');
            $userSale = (string) ($bill->booking_sales_person ?: ($bill->Username ?: ''));
            $areaId = (string) ($bill->room_area ?: '1');

            $groupKey = "{$companyId}_{$marketSegment}_{$sourceCode}_{$userSale}_{$areaId}";

            if (!isset($groups[$groupKey])) {
                $groups[$groupKey] = [
                    'company_id'             => $companyId ?: null,
                    'company_name'           => $companyName,
                    'market_segment_id'      => $marketSegment,
                    'source_code'            => $sourceCode,
                    'user_sale'              => $userSale,
                    'area_id'                => $areaId,
                    'room_ids'               => [],
                    'num_of_rooms'           => 0,
                    'room_nights'            => 0,
                    'foc'                    => 0,
                    'house_use'              => 0,
                    'guest_nights'           => 0,
                    'num_of_guests'          => 0,
                    'room_revenue'           => 0.0,
                    'extra_bed_revenue'      => 0.0,
                    'extra_rollaway_revenue' => 0.0,
                    'total_revenue'          => 0.0,
                ];
            }

            if ($serviceId === 'RM') {
                $groups[$groupKey]['room_revenue'] += $amount;
                $groups[$groupKey]['total_revenue'] += $amount;
                $totalHotelRevenue += $amount;

                // Bill bổ sung tiền phòng hoặc không phải đêm phòng (is_room_night=0) chỉ cộng doanh thu, không tính đêm/khách/FOC/HU.
                if ($rnb && $rnb->is_room_night && !$supplementalBillIds->has($bill->Ma)) {
                    $groups[$groupKey]['room_nights']++;
                    $groups[$groupKey]['guest_nights'] += (int) $rnb->adult;
                    $groups[$groupKey]['num_of_guests'] += (int) $rnb->adult;

                    $rateCode = strtoupper((string) ($rnb->rate_code ?: ''));
                    if ($rateCode === 'HU' || str_starts_with($rateCode, 'HU')) {
                        $groups[$groupKey]['house_use']++;
                    } elseif (str_starts_with($rateCode, 'FOC') || (float) $rnb->rate === 0.0) {
                        $groups[$groupKey]['foc']++;
                    }
                }

                $roomRef = $bill->resolved_room_id ?: $bill->RentalRoomId1;
                if ($roomRef && !in_array($roomRef, $groups[$groupKey]['room_ids'], true)) {
                    $groups[$groupKey]['room_ids'][] = $roomRef;
                    $groups[$groupKey]['num_of_rooms']++;
                }
            } elseif ($serviceId === 'EB') {
                $groups[$groupKey]['extra_bed_revenue'] += $amount;
                $groups[$groupKey]['total_revenue'] += $amount;
                $totalHotelRevenue += $amount;
            } elseif ($serviceId === 'ER') {
                $groups[$groupKey]['extra_rollaway_revenue'] += $amount;
                $groups[$groupKey]['total_revenue'] += $amount;
                $totalHotelRevenue += $amount;
            }
        }

        $records = [];
        foreach ($groups as $g) {
            unset($g['room_ids']);
            $g['night_audit_run_id'] = $run->id;
            $g['snapshot_date'] = $dateStr;

            $rev = $g['total_revenue'];
            $rn = $g['room_nights'];
            $hu = $g['house_use'];

            $g['revenue_per_room_night'] = $rn > 0 ? round($rev / $rn, 4) : 0;
            $g['revenue_percent'] = $totalHotelRevenue > 0 ? round(($rev / $totalHotelRevenue) * 100, 4) : 0;
            $g['average_revenue'] = ($rn - $hu) > 0 ? round($rev / ($rn - $hu), 4) : 0;
            $g['rav'] = $hotelRAV;
            $g['rav3'] = $hotelRAV;
            $g['created_at'] = now();
            $g['updated_at'] = now();

            $records[] = $g;
        }

        if (!empty($records)) {
            NightAuditAgencyProductivitySnapshot::insert($records);
        }

        return count($records);
    }

    /**
     * Snapshot bất biến cho Báo cáo công suất công ty (legacy sp_055/sp_078).
     *
     * SP7000 cũ không có BF, F&B, doanh thu khác, TotalByDate hoặc OriginalTotal,
     * vì vậy không được dùng nó làm nguồn lịch sử của hai báo cáo này.
     */
    public function captureCompanyOccupancyReport(Carbon $closingDate, NightAuditRun $run): int
    {
        $snapshotDate = $closingDate->toDateString();
        $now = now();

        DB::table('night_audit_company_occupancy_snapshots')->whereDate('snapshot_date', $snapshotDate)->delete();
        DB::table('night_audit_company_occupancy_daily_snapshots')->whereDate('snapshot_date', $snapshotDate)->delete();

        $config = HotelConfig::query()
            ->get(['name', 'value'])
            ->mapWithKeys(static fn (HotelConfig $item): array => [strtolower((string) $item->name) => (string) $item->value]);
        $revenueCodes = $this->reportServiceCodes($config->get('revenue'), ['RM']);
        $extraRollawayCodes = $this->reportServiceCodes($config->get('revenueer'), ['CN']);
        $averageIncludesOther = $this->reportBooleanConfig($config->get('averageroomrateincludedothersroomrevenue'), true);
        $focIncludesCompliment = $this->reportBooleanConfig($config->get('focbaogomcompliment'), false);

        $totalRooms = (int) $this->sellableRoomsQuery()->count();
        $oooRooms = $this->countOooRoomsForDate($snapshotDate);
        $roomAvailable = max(0, $totalRooms - $oooRooms);

        DB::table('night_audit_company_occupancy_daily_snapshots')->insert([
            'night_audit_run_id' => $run->id,
            'snapshot_date' => $snapshotDate,
            'total_rooms' => $totalRooms,
            'ooo_rooms' => $oooRooms,
            'room_available' => $roomAvailable,
            'revenue_service_codes' => implode(',', $revenueCodes),
            'revenue_er_service_codes' => implode(',', $extraRollawayCodes),
            'average_room_rate_include_other_revenue' => $averageIncludesOther,
            'foc_include_compliment' => $focIncludesCompliment,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $bills = DB::table('service_bills as sb')
            ->leftJoin('room_night_bills as rnb', 'rnb.bill_id', '=', 'sb.Ma')
            ->leftJoin('booking_rooms as br', 'br.id', '=', DB::raw("COALESCE(NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0'), NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0'))"))
            ->leftJoin('bookings as b', 'b.id', '=', DB::raw('COALESCE(br.booking_id, NULLIF(sb.RegisterID2, 0), sb.RegisterId1)'))
            ->leftJoin('companies as c', 'c.id', '=', DB::raw('COALESCE(b.company_id, sb.CompanyId2, sb.CompanyId1)'))
            ->leftJoin('markets as m', 'm.id', '=', 'b.market_id')
            ->leftJoin('customer_sources as cs', 'cs.id', '=', 'b.customer_source_id')
            // bookings.registration_status_id lưu theo registration_statuses.booking_status_id; fallback id cho dữ liệu cũ.
            ->leftJoin('registration_statuses as rs', 'rs.booking_status_id', '=', 'b.registration_status_id')
            ->leftJoin('registration_statuses as rs_legacy', static function ($join): void {
                $join->on('rs_legacy.id', '=', 'b.registration_status_id')->whereNull('rs.id');
            })
            ->leftJoin('rooms as r', 'r.room_number', '=', 'br.room_number')
            ->leftJoin('room_classes as rc', 'rc.id', '=', 'br.room_class_id')
            ->whereDate('sb.Date', $snapshotDate)
            ->where('sb.Edit', 0)
            ->where('sb.Status', '<>', 3)
            ->whereNotNull('b.id')
            ->whereNull('b.deleted_at')
            ->where('b.status', '<>', 3)
            ->whereRaw('(COALESCE(rs.is_availability, rs_legacy.is_availability, 1) = 1 OR COALESCE(b.status, 0) = 4 OR COALESCE(br.status, 0) = 4 OR COALESCE(b.registration_status_id, 0) = 25)')
            ->where(static function ($query): void {
                $query->whereNull('r.is_internal')->orWhere('r.is_internal', 0);
            })
            ->where(static function ($query): void {
                $query->whereNull('r.room_number')->orWhere('r.room_number', 'not like', '0%');
            })
            ->get([
                'sb.Ma as bill_id', 'sb.DepartmentId as department_id', 'sb.ServiceId as service_id', 'sb.Amount as amount',
                'rnb.is_room_night', 'rnb.adult as rnb_adult', 'rnb.child as rnb_child', 'rnb.breakfast_amount', 'rnb.rate_code as rnb_rate_code', 'rnb.rate as rnb_rate',
                'b.id as booking_id', 'b.status as booking_status', 'b.booking_name', 'b.booking_date', 'b.arrival_date', 'b.departure_date', 'b.sales_person', 'b.created_by', 'b.external_booking_code',
                'br.id as booking_room_id', 'br.status as room_status', 'br.adults as booking_room_adults', 'br.children_qty as booking_room_children', 'br.babies as booking_room_babies',
                'c.id as company_id', 'c.code as company_code', 'c.name as company_name',
                'm.id as market_id', 'm.code as market_code', 'm.name as market_name',
                'cs.id as source_id', 'cs.code as source_code', 'cs.name as source_name',
                'r.area as area_code', 'rc.code as room_type',
            ]);

        if ($bills->isEmpty()) {
            return 0;
        }

        $billIds = $bills->pluck('bill_id')->unique()->values()->all();
        $supplementalBillIds = ServiceBill::whereIn('Ma', $billIds)
            ->onlySupplementalRoomCharge()
            ->pluck('Ma')
            ->flip();
        $detailByBill = [];
        foreach (DB::table('service_bill_details')->whereIn('BillServiceId', $billIds)->get() as $detail) {
            $billId = (int) $detail->BillServiceId;
            $code = strtoupper(trim((string) $detail->ServiceId));
            $detailByBill[$billId] ??= ['breakfast' => 0.0, 'original' => 0.0];
            if ($code === 'BF') {
                $detailByBill[$billId]['breakfast'] += (float) $detail->Amount;
            }
            if ($code === 'EB' || in_array($code, $revenueCodes, true) || in_array($code, $extraRollawayCodes, true)) {
                $detailByBill[$billId]['original'] += (float) ($detail->OriginalAmount ?? $detail->DetailBillOriginalAmount ?? $detail->Amount);
            }
        }

        $prefix = (string) (HotelSetting::query()->value('prefix_booking_id') ?? '');
        $bookingIds = $bills->pluck('booking_id')->filter()->unique()->values()->all();
        $nationalitiesByBooking = [];
        if ($bookingIds !== []) {
            foreach (DB::table('booking_room_guests as brg')
                ->join('booking_rooms as br', 'br.id', '=', 'brg.booking_room_id')
                ->join('guests as g', 'g.id', '=', 'brg.guest_id')
                ->whereIn('br.booking_id', $bookingIds)
                ->where('brg.status', '<>', 3)
                ->get(['br.booking_id', 'g.nationality_code']) as $guest) {
                if (! empty($guest->nationality_code)) {
                    $nationalitiesByBooking[$guest->booking_id][(string) $guest->nationality_code] = true;
                }
            }
        }

        $groups = [];
        foreach ($bills as $bill) {
            $bookingId = (int) $bill->booking_id;
            if ($bookingId <= 0) {
                continue;
            }

            $groups[$bookingId] ??= [
                'night_audit_run_id' => $run->id,
                'snapshot_date' => $snapshotDate,
                'booking_id' => $bookingId,
                'booking_code' => $prefix.$bookingId,
                'booking_name' => $bill->booking_name,
                'booking_date' => $bill->booking_date,
                'arrival_date' => $bill->arrival_date,
                'departure_date' => $bill->departure_date,
                'company_id' => $bill->company_id,
                'company_code' => $bill->company_code,
                'company_name' => $bill->company_name ?: 'KHÁCH LẺ',
                'market_id' => $bill->market_id,
                'market_code' => $bill->market_code,
                'market_name' => $bill->market_name,
                'source_id' => $bill->source_id,
                'source_code' => $bill->source_code,
                'source_name' => $bill->source_name,
                'user_sale' => $bill->sales_person ?: $bill->created_by,
                'area_codes' => [],
                'room_types' => [],
                'nationalities' => $nationalitiesByBooking[$bookingId] ?? [],
                'room_ids' => [],
                'room_qty' => 0,
                'guest_qty' => 0,
                'room_night' => 0,
                'guest_night' => 0,
                // Số khách báo cáo chỉ tính người lớn; trẻ em (gồm em bé) để riêng.
                'adult_qty' => 0,
                'child_qty' => 0,
                'adult_night' => 0,
                'child_night' => 0,
                'foc_room_nights' => 0,
                'hu_room_nights' => 0,
                'room_revenue' => 0.0,
                'breakfast_revenue' => 0.0,
                'extra_bed_revenue' => 0.0,
                'extra_rollaway_revenue' => 0.0,
                'fb_revenue' => 0.0,
                'other_revenue' => 0.0,
                'total_by_date' => 0.0,
                'original_total' => 0.0,
            ];

            $group = &$groups[$bookingId];
            $serviceCode = strtoupper(trim((string) $bill->service_id));
            $department = strtoupper(trim((string) $bill->department_id));
            $amount = (float) $bill->amount;
            $detail = $detailByBill[(int) $bill->bill_id] ?? ['breakfast' => 0.0, 'original' => 0.0];
            $isExtraBed = $serviceCode === 'EB';
            $isExtraRollaway = in_array($serviceCode, $extraRollawayCodes, true);
            // Revenue may be configured with EB/ER in legacy SP1600. These
            // codes must still remain separate for the 14-column report.
            $isRoomRevenue = in_array($serviceCode, $revenueCodes, true)
                && ! $isExtraBed
                && ! $isExtraRollaway;

            if (! empty($bill->area_code)) {
                $group['area_codes'][(string) $bill->area_code] = true;
            }
            if (! empty($bill->room_type)) {
                $group['room_types'][(string) $bill->room_type] = true;
            }

            if ($department === 'FB') {
                $group['fb_revenue'] += $amount;
            } elseif ($isRoomRevenue) {
                $group['room_revenue'] += $amount;
                $group['total_by_date'] += $amount;
                $group['breakfast_revenue'] += (float) ($bill->breakfast_amount ?: $detail['breakfast']);
                $group['original_total'] += $detail['original'] ?: $amount;
            } elseif ($isExtraBed) {
                $group['extra_bed_revenue'] += $amount;
            } elseif ($isExtraRollaway) {
                $group['extra_rollaway_revenue'] += $amount;
            } else {
                // BF post riêng (không nằm trong mã doanh thu phòng) vào Doanh thu khác như hệ thống cũ
                // func_store148 và Dự đoán bán phòng.
                $group['other_revenue'] += $amount;
            }

            $isRoomNight = $isRoomRevenue
                && $serviceCode === 'RM'
                && $bill->is_room_night !== null
                && (int) $bill->is_room_night === 1
                && (int) ($bill->booking_status ?? 0) !== 4
                && (int) ($bill->room_status ?? 0) !== 4
                && ! $supplementalBillIds->has((int) $bill->bill_id);
            if ($isRoomNight) {
                $group['room_night']++;
                $guests = (int) ($bill->rnb_adult ?? $bill->booking_room_adults ?? 0)
                    + (int) ($bill->rnb_child ?? $bill->booking_room_children ?? 0)
                    + (int) ($bill->booking_room_babies ?? 0);
                $group['guest_night'] += $guests;
                $group['adult_night'] += (int) ($bill->rnb_adult ?? $bill->booking_room_adults ?? 0);
                $group['child_night'] += (int) ($bill->rnb_child ?? $bill->booking_room_children ?? 0) + (int) ($bill->booking_room_babies ?? 0);
                $rateCode = strtoupper((string) ($bill->rnb_rate_code ?? ''));
                if ($rateCode === 'HU') {
                    $group['hu_room_nights']++;
                } elseif (str_starts_with($rateCode, 'FOC')
                    || ($focIncludesCompliment && $rateCode === 'CP')
                    || (float) ($bill->rnb_rate ?? $amount) === 0.0) {
                    $group['foc_room_nights']++;
                }
                if (! empty($bill->booking_room_id) && ! isset($group['room_ids'][$bill->booking_room_id])) {
                    $group['room_ids'][$bill->booking_room_id] = true;
                    $group['room_qty']++;
                    $group['guest_qty'] += (int) ($bill->booking_room_adults ?? 0) + (int) ($bill->booking_room_children ?? 0) + (int) ($bill->booking_room_babies ?? 0);
                    $group['adult_qty'] += (int) ($bill->booking_room_adults ?? 0);
                    $group['child_qty'] += (int) ($bill->booking_room_children ?? 0) + (int) ($bill->booking_room_babies ?? 0);
                }
            }
            unset($group);
        }

        $records = [];
        foreach ($groups as $group) {
            unset($group['room_ids']);
            $group['area_codes'] = implode(',', array_keys($group['area_codes']));
            $group['room_types'] = implode(', ', array_keys($group['room_types']));
            $group['nationalities'] = implode(', ', array_keys($group['nationalities']));
            $group['created_at'] = $now;
            $group['updated_at'] = $now;
            $records[] = $group;
        }

        foreach (array_chunk($records, 100) as $chunk) {
            DB::table('night_audit_company_occupancy_snapshots')->insert($chunk);
        }

        return count($records);
    }

    private function reportServiceCodes(?string $value, array $fallback): array
    {
        $codes = preg_split('/[\s,;|]+/', strtoupper((string) $value), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return $codes === [] ? $fallback : array_values(array_unique($codes));
    }

    private function reportBooleanConfig(?string $value, bool $fallback): bool
    {
        if ($value === null || trim($value) === '') {
            return $fallback;
        }

        return ! in_array(strtolower(trim($value)), ['0', 'false', 'no', 'off'], true);
    }

            /**
     * SP7001: Chi tiết khách & phòng in-house theo ngày (Inhouse Backup)
     */
    public function captureInhouse(Carbon $closingDate, NightAuditRun $run): int
    {
        $dateStr = $closingDate->toDateString();

        // Xóa snapshot cũ cùng ngày nếu rerun trong transaction
        NightAuditInhouseSnapshot::whereDate('snapshot_date', $dateStr)->delete();

        // Khách & phòng đang ở tại ngày đóng (loại phòng nội bộ, phòng 0%, booking xóa/hủy/no-show/chưa chắc chắn)
        $inhouseRooms = $this->stayAvailableRoomsQuery()
            ->with(['booking.company', 'roomClass', 'room.roomForm', 'guests.guest'])
            ->where('status', BookingRoom::STATUS_CHECKED_IN)
            ->whereDate('arrival_date', '<=', $dateStr)
            ->whereDate('departure_date', '>=', $dateStr)
            ->get();

        $nationalities = Nationality::all();
        $natMap = [];
        foreach ($nationalities as $n) {
            if ($n->nationality_id) $natMap[$n->nationality_id] = $n->nationality_name;
            if ($n->nationality_code) $natMap[$n->nationality_code] = $n->nationality_name;
            if ($n->asm_code) $natMap[$n->asm_code] = $n->nationality_name;
        }

        $records = [];
        $excludedGuestStatuses = [
            BookingRoomGuest::STATUS_CANCELLED,
            BookingRoomGuest::STATUS_NOSHOW,
            BookingRoomGuest::STATUS_MOVED,
        ];

        foreach ($inhouseRooms as $br) {
            $booking = $br->booking;
            $company = $booking?->company;
            $roomClass = $br->roomClass;
            $roomForm = $br->room?->roomForm;

            // Chỉ chụp khách đang lưu trú tại ngày đóng (loại khách hủy/no-show/chuyển và khách đã checkout <= ngày đóng).
            $guestEntries = $br->guests->filter(static function (BookingRoomGuest $brg) use ($excludedGuestStatuses, $dateStr): bool {
                $st = (int) $brg->status;
                if (in_array($st, $excludedGuestStatuses, true)) {
                    return false;
                }
                if ($st === BookingRoomGuest::STATUS_CHECKED_OUT) {
                    $coDate = $brg->actual_checkout_date?->toDateString();
                    return $coDate !== null && $coDate > $dateStr;
                }
                return true;
            });
            if ($guestEntries->isEmpty()) {
                // Nếu phòng chưa có guest entry cụ thể, lưu 1 bản ghi đại diện
                $records[] = [
                    'night_audit_run_id' => $run->id,
                    'snapshot_date'      => $dateStr,
                    'rental_room_id'     => $br->id,
                    'customer_id'        => null,
                    'status'             => $br->status,
                    'checkout_date'      => $br->departure_date,
                    'checkout_time'      => null,
                    'position_id'        => null,
                    'user_checkin'       => $br->check_in_user ?? 'system',
                    'user_checkout'      => null,
                    'breakfast'          => $br->breakfast ? 1 : 0,
                    'position'           => null,
                    'guest'              => $booking?->booking_name ?: 'Khách lẻ',
                    'note'               => $br->note,
                    'country'            => null,
                    'nationality'        => null,
                    'nationality_name'   => null,
                    'passport'           => null,
                    'birthday'           => null,
                    'guest_name'         => $booking?->booking_name ?: 'Khách lẻ',
                    'address'            => null,
                    'phone'              => $booking?->phone,
                    'fax'                => null,
                    'email'              => $booking?->email,
                    'issue_date'         => null,
                    'visa'               => null,
                    'visa_date'          => null,
                    'booking_id'         => $booking?->id,
                    'arrival_date'       => $br->arrival_date,
                    'arrival_time'       => null,
                    'num_of_days'        => $br->NumOfDays ?? ($br->ActutalNumOfDays ?? 1),
                    'room'               => $br->room_number,
                    'adult'              => $br->adults ?? 1,
                    'child'              => $br->children_qty ?? 0,
                    'extra_bed'          => $br->extra_bed_qty ?? 0,
                    'rate'               => $br->rate ?? 0,
                    'room_rate_code'     => $br->rate_code,
                    'breakfast_room'     => $br->breakfast ? 1 : 0,
                    'breakfast_child'    => 0,
                    'room_kind'          => $roomForm?->name,
                    'room_type'          => $roomClass?->code,
                    'departure_date'     => $br->departure_date,
                    'booking_name'       => $booking?->booking_name,
                    'contact'            => $booking?->contact_name,
                    'company'            => $company?->name ?: 'Khách lẻ',
                    'company_id'         => $booking?->company_id,
                    'group_status'       => 0,
                    'orders'             => 0,
                    'house_use'          => str_starts_with(strtoupper((string)$br->rate_code), 'HU') ? 1 : 0,
                    'pack3'              => null,
                    'guest_type'         => 6,
                    'day_use'            => (int) ($br->is_day_use ?? 0),
                    'baby_cot'           => (int) ($br->baby_cot_qty ?? 0),
                    'gender'             => 1,
                    'created_at'         => now(),
                    'updated_at'         => now(),
                ];
            } else {
                foreach ($guestEntries as $brg) {
                    $g = $brg->guest;
                    $natCode = $g?->nationality_code;
                    $natName = $natCode ? ($natMap[$natCode] ?? $natCode) : null;
                    $resolvedGuestType = ($g !== null && is_numeric($g->guest_type) && (int) $g->guest_type > 0)
                        ? (int) $g->guest_type
                        : 6;
                    $resolvedGender = ($g !== null && $g->gender !== null && $g->gender !== '')
                        ? (int) $g->gender
                        : 1;
                    $records[] = [
                        'night_audit_run_id' => $run->id,
                        'snapshot_date'      => $dateStr,
                        'rental_room_id'     => $br->id,
                        'customer_id'        => $g?->id,
                        'status'             => $br->status,
                        'checkout_date'      => $br->departure_date,
                        'checkout_time'      => null,
                        'position_id'        => null,
                        'user_checkin'       => $br->check_in_user ?? 'system',
                        'user_checkout'      => null,
                        'breakfast'          => $br->breakfast ? 1 : 0,
                        'position'           => null,
                        'guest'              => $g?->full_name ?: $booking?->booking_name,
                        'note'               => $br->note ?: $g?->note,
                        'country'            => $natCode,
                        'nationality'        => $natCode,
                        'nationality_name'   => $natName,
                        'passport'           => $g?->passport_number ?: $g?->id_number,
                        'birthday'           => $g?->dob?->toDateString(),
                        'guest_name'         => $g?->full_name ?: $booking?->booking_name,
                        'address'            => $g?->address,
                        'phone'              => $g?->phone ?: $booking?->phone,
                        'fax'                => null,
                        'email'              => $g?->email ?: $booking?->email,
                        'issue_date'         => $g?->id_issue_date?->toDateString(),
                        'visa'               => $g?->visa_no,
                        'visa_date'          => $g?->visa_expiry_date?->toDateString(),
                        'booking_id'         => $booking?->id,
                        'arrival_date'       => $brg->actual_arrival_date ?: $br->arrival_date,
                        'arrival_time'       => null,
                        'num_of_days'        => $br->NumOfDays ?? ($br->ActutalNumOfDays ?? 1),
                        'room'               => $br->room_number,
                        'adult'              => $br->adults ?? 1,
                        'child'              => $br->children_qty ?? 0,
                        'extra_bed'          => $br->extra_bed_qty ?? 0,
                        'rate'               => $br->rate ?? 0,
                        'room_rate_code'     => $br->rate_code,
                        'breakfast_room'     => $br->breakfast ? 1 : 0,
                        'breakfast_child'    => 0,
                        'room_kind'          => $roomForm?->name,
                        'room_type'          => $roomClass?->code,
                        'departure_date'     => $br->departure_date,
                        'booking_name'       => $booking?->booking_name,
                        'contact'            => $booking?->contact_name,
                        'company'            => $company?->name ?: 'Khách lẻ',
                        'company_id'         => $booking?->company_id,
                        'group_status'       => 0,
                        'orders'             => 0,
                        'house_use'          => str_starts_with(strtoupper((string)$br->rate_code), 'HU') ? 1 : 0,
                        'pack3'              => null,
                        'guest_type'         => $resolvedGuestType,
                        'day_use'            => (int) ($br->is_day_use ?? 0),
                        'baby_cot'           => (int) ($br->baby_cot_qty ?? 0),
                        'gender'             => $resolvedGender,
                        'created_at'         => now(),
                        'updated_at'         => now(),
                    ];
                }
            }
        }

        if (!empty($records)) {
            // Bulk insert in chunks to keep memory usage low
            foreach (array_chunk($records, 100) as $chunk) {
                NightAuditInhouseSnapshot::insert($chunk);
            }
        }

        return count($records);
    }


/**
     * SP7003: Dự báo & tổng hợp bán phòng theo ngày (Room Sales Forecast)
     */
    public function captureRoomSalesForecast(Carbon $closingDate, NightAuditRun $run): int
    {
        $dateStr = $closingDate->toDateString();

        // Xóa snapshot cũ cùng ngày nếu rerun trong transaction
        NightAuditRoomSalesForecastSnapshot::whereDate('snapshot_date', $dateStr)->delete();

        // 1. Departures on closingDate (loại phòng nội bộ, phòng 0%, booking xóa/hủy/no-show/chưa chắc chắn)
        $depRooms = $this->stayAvailableRoomsQuery()
            ->whereDate('departure_date', $dateStr)
            ->whereIn('status', [BookingRoom::STATUS_CHECKED_IN, BookingRoom::STATUS_CHECKED_OUT])
            ->get();
        $depRoomsCount = $depRooms->count();
        $depAdult = (int) $depRooms->sum('adults');
        $depChild = (int) $depRooms->sum('children_qty');

        // 2. Arrivals on closingDate (gồm cả phòng đến và trả trong ngày STATUS_CHECKED_OUT)
        $arrRooms = $this->stayAvailableRoomsQuery()
            ->whereDate('arrival_date', $dateStr)
            ->whereIn('status', [BookingRoom::STATUS_BOOKED, BookingRoom::STATUS_CHECKED_IN, BookingRoom::STATUS_CHECKED_OUT])
            ->get();
        $arrRoomsCount = $arrRooms->count();
        $arrAdult = (int) $arrRooms->sum('adults');
        $arrChild = (int) $arrRooms->sum('children_qty');

        // 3. In-house on closingDate
        $inhouseRooms = $this->stayAvailableRoomsQuery()
            ->where('status', BookingRoom::STATUS_CHECKED_IN)
            ->whereDate('arrival_date', '<=', $dateStr)
            ->whereDate('departure_date', '>=', $dateStr)
            ->get();
        $occRooms = $inhouseRooms->count();
        $occAdult = (int) $inhouseRooms->sum('adults');
        $occChild = (int) $inhouseRooms->sum('children_qty');

        // Tách rạch ròi HU khỏi FOC để không cộng trùng (house_use + foc_all <= occ_rooms).
        $isHu = static fn ($r): bool => str_starts_with(strtoupper((string) $r->rate_code), 'HU');
        $houseUse = $inhouseRooms->filter($isHu)->count();
        $nonHuRooms = $inhouseRooms->reject($isHu);
        $focAll = $nonHuRooms->filter(fn ($r) => str_starts_with(strtoupper((string) $r->rate_code), 'FOC') || (float) $r->rate === 0.0)->count();
        $foc = $nonHuRooms->filter(fn ($r) => strtoupper((string) $r->rate_code) === 'FOC')->count();
        $focOwner = $nonHuRooms->filter(fn ($r) => strtoupper((string) $r->rate_code) === 'FOC_OWNER' || strtoupper((string) $r->rate_code) === 'FOCOWNER')->count();

        $roomSales = max(0, $occRooms - $houseUse);
        $extraBed = (int) $inhouseRooms->sum('extra_bed_qty');
        $babyCot = (int) $inhouseRooms->sum('baby_cot_qty');

        // 4. Doanh thu theo cấu hình hotel_configs (mặc định SP1600: Revenue=RM, RevenueER=CN)
        // Loại Status=3, nội bộ, 0%, booking xóa/hủy; giữ RM No-Show đã post theo legacy sp_023/RC-5.
        $config = HotelConfig::query()
            ->get(['name', 'value'])
            ->mapWithKeys(static fn (HotelConfig $item): array => [strtolower((string) $item->name) => (string) $item->value]);
        $revenueCodes = $this->reportServiceCodes($config->get('revenue'), ['RM']);
        $extraRollawayCodes = array_values(array_diff(
            $this->reportServiceCodes($config->get('revenueer'), ['CN']),
            ['RM', 'EB']
        ));
        $avgIncludesOther = $this->reportBooleanConfig($config->get('averageroomrateincludedothersroomrevenue'), true);
        $includeDayUseInRoomRev = $this->reportBooleanConfig($config->get('includedayuseinroomrevenue'), true);

        $rmBillsQuery = $this->filteredAuditBillsQuery($dateStr, false)
            ->where('sb.ServiceId', 'RM');
        if (! $includeDayUseInRoomRev) {
            $rmBillsQuery->whereRaw('COALESCE(br.is_day_use, 0) = 0');
        }
        $rmBills = (float) $rmBillsQuery->sum('sb.Amount');

        $ebBills = (float) $this->filteredAuditBillsQuery($dateStr, false)
            ->where('sb.ServiceId', 'EB')
            ->sum('sb.Amount');

        $erBills = $extraRollawayCodes !== []
            ? (float) $this->filteredAuditBillsQuery($dateStr, false)
                ->whereIn(DB::raw('UPPER(TRIM(sb.ServiceId))'), $extraRollawayCodes)
                ->sum('sb.Amount')
            : 0.0;

        $otherRevenueCodes = array_values(array_diff($revenueCodes, ['RM', 'EB']));
        $otherRevBills = $otherRevenueCodes !== []
            ? (float) $this->filteredAuditBillsQuery($dateStr, false)
                ->whereIn(DB::raw('UPPER(TRIM(sb.ServiceId))'), $otherRevenueCodes)
                ->sum('sb.Amount')
            : 0.0;

        $totalRevenue = (in_array('RM', $revenueCodes, true) ? $rmBills : 0.0)
            + (in_array('EB', $revenueCodes, true) ? $ebBills : 0.0)
            + $otherRevBills;

        $avgBaseRevenue = $avgIncludesOther ? $totalRevenue : $rmBills;
        $avgRate = $roomSales > 0 ? round($avgBaseRevenue / $roomSales, 2) : 0;
        $avgRate2 = ($roomSales - $focAll) > 0 ? round($avgBaseRevenue / ($roomSales - $focAll), 2) : 0;

        // 5. Total Rooms & OOO
        $totalPhysicalRooms = (int) $this->sellableRoomsQuery()->count();

        $oooRoom = $this->countOooRoomsForDate($dateStr);

        $roomAvailable = max(0, $totalPhysicalRooms - $oooRoom);
        $percentOccupancy = $roomAvailable > 0 ? round(($occRooms / $roomAvailable) * 100, 4) : 0;
        $percentOccupancy2 = $roomAvailable > 0 ? round((max(0, $occRooms - $houseUse - $focAll) / $roomAvailable) * 100, 4) : 0;

        NightAuditRoomSalesForecastSnapshot::create([
            'night_audit_run_id'  => $run->id,
            'snapshot_date'       => $dateStr,
            'dep_adult'           => $depAdult,
            'dep_child'           => $depChild,
            'dep_rooms'           => $depRoomsCount,
            'arr_adult'           => $arrAdult,
            'arr_child'           => $arrChild,
            'arr_rooms'           => $arrRoomsCount,
            'occ_adult'           => $occAdult,
            'occ_child'           => $occChild,
            'occ_rooms'           => $occRooms,
            'house_use'           => $houseUse,
            'foc_all'             => $focAll,
            'foc'                 => $foc,
            'foc_owner'           => $focOwner,
            'room_sales'          => $roomSales,
            'extra_bed'           => $extraBed,
            'revenue'             => $totalRevenue,
            'avg_rate'            => $avgRate,
            'avg_rate_2'          => $avgRate2,
            'room_available'      => $roomAvailable,
            'percent_occupancy'   => $percentOccupancy,
            'percent_occupancy_2' => $percentOccupancy2,
            'baby_cot'            => $babyCot,
            'rm'                  => (float) $rmBills,
            'eb'                  => (float) $ebBills,
            'er'                  => (float) $erBills,
            'ooo_room'            => $oooRoom,
        ]);

        return 1;
    }

    /**
     * SP7005: Thống kê số lượng phòng và loại phòng (Room Type Statistics)
     */
    public function captureRoomType(Carbon $closingDate, NightAuditRun $run): int
    {
        $dateStr = $closingDate->toDateString();

        // Xóa snapshot cũ cùng ngày nếu rerun trong transaction
        NightAuditRoomTypeSnapshot::whereDate('snapshot_date', $dateStr)->delete();

        // Lấy tất cả room classes
        $roomClasses = RoomClass::all();

        // Lấy toàn bộ bills RM hợp lệ (cùng bộ lọc SP7003) và RNB cho ngày đóng
        $bills = $this->filteredAuditBillsQuery($dateStr, false)
            ->where('sb.ServiceId', 'RM')
            ->get([
                'sb.Ma', 'sb.Amount', 'br.room_class_id as booking_room_class_id',
            ]);
        $billIds = $bills->pluck('Ma');
        $rnbs = RoomNightBill::whereIn('bill_id', $billIds)->get()->keyBy('bill_id');
        $supplementalBillIds = ServiceBill::whereIn('Ma', $billIds)
            ->onlySupplementalRoomCharge()
            ->pluck('Ma')
            ->flip();

        $totalHotelRevenue = (float) $bills->sum('Amount');
        $records = [];

        foreach ($roomClasses as $rc) {
            $classRooms = $this->sellableRoomsQuery((int) $rc->id)
                ->pluck('rooms.room_number');

            $inventory = $classRooms->count();

            // OOO locks cho loại phòng này
            $ooo = $this->countOooRoomsForDate($dateStr, $classRooms);

            $available = max(0, $inventory - $ooo);

            // Số đêm (room-nights) chỉ đếm is_room_night=1 (không tính bill phụ thu/bổ sung);
            // Doanh thu theo loại phòng cộng cả Day-Use/phụ thu RM thuộc hạng phòng đó (khớp legacy sp_245.sql).
            $classBills = $bills->filter(static function ($bill) use ($rnbs, $rc): bool {
                $rnb = $rnbs->get($bill->Ma);
                $resolvedClassId = $rnb?->room_type_id ?: $bill->booking_room_class_id;
                return $resolvedClassId !== null && (string) $resolvedClassId === (string) $rc->id;
            });
            $noOfNight = $classBills->filter(static function ($bill) use ($rnbs, $supplementalBillIds): bool {
                $rnb = $rnbs->get($bill->Ma);
                return $rnb !== null && (int) $rnb->is_room_night === 1 && !$supplementalBillIds->has($bill->Ma);
            })->count();
            $rev = (float) $classBills->sum('Amount');

            $adr = $noOfNight > 0 ? round($rev / $noOfNight, 2) : 0;
            $revPercent = $totalHotelRevenue > 0 ? round(($rev / $totalHotelRevenue) * 100, 4) : 0;
            $occPercent = $available > 0 ? round(($noOfNight / $available) * 100, 4) : 0;

            $records[] = [
                'night_audit_run_id' => $run->id,
                'snapshot_date'      => $dateStr,
                'room_type_id'       => $rc->id,
                'room_type'          => $rc->name,
                'room_type_code'     => $rc->code ?: (string)$rc->id,
                'inventory'          => $inventory,
                'ooo'                => $ooo,
                'room_available'     => $available,
                'no_of_night'        => $noOfNight,
                'adr'                => $adr,
                'revenue'            => $rev,
                'revenue_percent'    => $revPercent,
                'occupancy_percent'  => $occPercent,
                'created_at'         => now(),
                'updated_at'         => now(),
            ];
        }

        if (!empty($records)) {
            NightAuditRoomTypeSnapshot::insert($records);
        }

        return count($records);
    }

    /**
     * Đếm số phòng vật lý bị khóa OOO (distinct room_number) cho một ngày đóng sổ,
     * đối chiếu legacy func_058. Giữ các bản ghi vừa được Night Audit tự động mở khóa
     * (is_active = 2, status = 'Done', unlock_username = 'system') vì phòng vẫn bị khóa
     * trong đêm đang chốt; loại các phòng mở khóa thủ công sớm trước FrmOOO_DefineLockByTime.
     */
    private function countOooRoomsForDate(string $dateStr, ?iterable $roomNumbers = null): int
    {
        $roomNumberList = null;
        if ($roomNumbers !== null) {
            $roomNumberList = [];
            foreach ($roomNumbers as $roomNumber) {
                if ($roomNumber !== null && $roomNumber !== '') {
                    $roomNumberList[] = (string) $roomNumber;
                }
            }
            if ($roomNumberList === []) {
                return 0;
            }
        }

        $rawCutoff = trim((string) (DB::table('hotel_configs')
            ->whereRaw('LOWER(name) = ?', ['frmooo_definelockbytime'])
            ->value('value') ?? ''));
        $cutoffTime = '23:59:00';
        if (preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', $rawCutoff, $matches)) {
            $hour = (int) $matches[1];
            $minute = (int) $matches[2];
            $second = isset($matches[3]) ? (int) $matches[3] : 0;
            if ($hour >= 0 && $hour <= 23 && $minute >= 0 && $minute <= 59 && $second >= 0 && $second <= 59) {
                $cutoffTime = sprintf('%02d:%02d:%02d', $hour, $minute, $second);
            }
        }

        $query = DB::table('room_locks')
            ->join('rooms', 'rooms.room_number', '=', 'room_locks.room_number')
            ->whereRaw('COALESCE(rooms.is_internal, 0) = 0')
            ->whereNotNull('rooms.room_number')
            ->where('rooms.room_number', 'not like', '0%')
            ->whereRaw("UPPER(COALESCE(room_locks.lock_type, 'OOO')) = 'OOO'")
            ->whereRaw("LOWER(COALESCE(room_locks.status, 'active')) NOT IN ('cancelled', 'canceled', '0', '3')")
            ->where(static function ($startQ) use ($dateStr): void {
                $startQ->whereNull('room_locks.start_date')
                    ->orWhereRaw('DATE(room_locks.start_date) <= ?', [$dateStr]);
            })
            ->where(static function ($endQ) use ($dateStr): void {
                $endQ->whereNull('room_locks.end_date')
                    ->orWhereRaw('DATE(room_locks.end_date) >= ?', [$dateStr]);
            })
            ->where(static function ($q) use ($dateStr, $cutoffTime): void {
                $q->whereRaw('COALESCE(room_locks.is_active, 1) = ?', [RoomLock::STATUS_ACTIVE])
                    ->orWhere(static function ($closed) use ($dateStr, $cutoffTime): void {
                        $closed->where(static function ($statusQuery): void {
                            $statusQuery->whereIn('room_locks.is_active', [0, RoomLock::STATUS_UNLOCKED])
                                ->orWhereRaw("LOWER(COALESCE(room_locks.status, '')) IN ('done', '2', 'unlocked')");
                        })->where(static function ($keepQuery) use ($dateStr, $cutoffTime): void {
                            // Auto-unlocked by Night Audit during closing run (matches rpt_room_forecast / rpt_weekly_room_report)
                            $keepQuery->whereRaw("LOWER(COALESCE(room_locks.unlock_username, '')) = 'system'")
                                ->orWhere(static function ($otherClosed) use ($dateStr, $cutoffTime): void {
                                    // Manually unlocked (RoomLockController cuts end_date to business date + time while
                                    // unlocked_at = now() wall-clock) or legacy imported SP4001 Status=2 (unlocked_at IS NULL).
                                    // Require BOTH end_date and unlocked_at (ignoring unlocked_at < start_date wall-clock
                                    // skew when system_date leads wall-clock) to pass cutoff on $dateStr.
                                    $otherClosed->where(static function ($endCheck) use ($dateStr, $cutoffTime): void {
                                        $endCheck->whereNull('room_locks.end_date')
                                            ->orWhereRaw('DATE(room_locks.end_date) > ?', [$dateStr])
                                            ->orWhereRaw("TIME(room_locks.end_date) = '00:00:00'")
                                            ->orWhereRaw('TIME(room_locks.end_date) >= ?', [$cutoffTime]);
                                    })->where(static function ($unlockCheck) use ($dateStr, $cutoffTime): void {
                                        $unlockCheck->whereNull('room_locks.unlocked_at')
                                            ->orWhereRaw('(room_locks.start_date IS NOT NULL AND DATE(room_locks.unlocked_at) < DATE(room_locks.start_date))')
                                            ->orWhereRaw('DATE(room_locks.unlocked_at) > ?', [$dateStr])
                                            ->orWhere(static function ($sameDay) use ($dateStr, $cutoffTime): void {
                                                $sameDay->whereRaw('DATE(room_locks.unlocked_at) = ?', [$dateStr])
                                                    ->whereRaw('TIME(room_locks.unlocked_at) >= ?', [$cutoffTime]);
                                            });
                                    });
                                });
                        });
                    });
            });

        if ($this->hasLegacyDayUseRoomClassColumn()) {
            $query->leftJoin('room_classes', 'room_classes.id', '=', 'rooms.room_class_id')
                ->whereRaw('COALESCE(room_classes.legacy_is_day_use, 1) = 1');
        }

        if ($roomNumberList !== null) {
            $query->whereIn('room_locks.room_number', $roomNumberList);
        }

        return (int) $query->distinct('room_locks.room_number')->count('room_locks.room_number');
    }

    /**
     * Xác minh tính toàn vẹn (Invariants & Totals Verification) trước khi commit.
     * Q5: Hard-throw chỉ cho bất biến toán học/tồn kho; Soft-warn (lưu warnings + Log::warning)
     * cho chênh lệch kế toán hợp lệ giữa các bảng snapshot (No-Show/Late-CI/Day-Use/Master RM).
     */
    public function verifyInvariants(Carbon $closingDate, NightAuditRun $run): array
    {
        $dateStr = $closingDate->toDateString();
        $warnings = [];

        // 1. Kiểm tra forecast snapshot đã được ghi
        $forecast = NightAuditRoomSalesForecastSnapshot::whereDate('snapshot_date', $dateStr)
            ->where('night_audit_run_id', $run->id)
            ->first();

        if (!$forecast) {
            throw new RuntimeException("Lỗi toàn vẹn: Không tìm thấy snapshot dự báo bán phòng cho ngày {$dateStr}.");
        }

        // 2. Kiểm tra bất biến toán học tồn kho (Hard-throw)
        if ($forecast->room_available < 0) {
            throw new RuntimeException("Lỗi toàn vẹn: Số lượng phòng khả dụng bị âm ({$forecast->room_available}).");
        }
        if (((int) $forecast->house_use + (int) $forecast->foc_all) > (int) $forecast->occ_rooms) {
            throw new RuntimeException(
                "Lỗi toàn vẹn: Tổng HU ({$forecast->house_use}) + FOC ({$forecast->foc_all}) vượt quá tổng phòng có khách ({$forecast->occ_rooms})."
            );
        }

        $roomTypeSnapshots = NightAuditRoomTypeSnapshot::whereDate('snapshot_date', $dateStr)
            ->where('night_audit_run_id', $run->id)
            ->get();

        if ($roomTypeSnapshots->isNotEmpty()) {
            $sumOoo = (int) $roomTypeSnapshots->sum('ooo');
            $sumAvailable = (int) $roomTypeSnapshots->sum('room_available');
            if ($sumOoo !== (int) $forecast->ooo_room || $sumAvailable !== (int) $forecast->room_available) {
                throw new RuntimeException(
                    "Lỗi toàn vẹn: Tổng tồn kho theo loại phòng (OOO={$sumOoo}, Avail={$sumAvailable}) lệch với dự báo (OOO={$forecast->ooo_room}, Avail={$forecast->room_available})."
                );
            }

            // Soft-warn cho chênh lệch kế toán giữa SP7005 và SP7003 (vd Master RM không gắn phòng hoặc Day-Use/No-Show)
            $sumRoomTypeRev = (float) $roomTypeSnapshots->sum('revenue');
            if (abs($sumRoomTypeRev - (float) $forecast->rm) > 0.01) {
                $warnings[] = "Chênh lệch doanh thu RM giữa SP7005 ({$sumRoomTypeRev}) và SP7003 ({$forecast->rm}) — thường do bill RM ở Master không gắn loại phòng.";
            }
            $sumRoomTypeNights = (int) $roomTypeSnapshots->sum('no_of_night');
            if ($sumRoomTypeNights !== (int) $forecast->occ_rooms) {
                $warnings[] = "Chênh lệch số đêm giữa SP7005 ({$sumRoomTypeNights}) và SP7003 occ_rooms ({$forecast->occ_rooms}) — có thể do Day-Use, No-Show, hoặc phòng chưa post đêm.";
            }
        }

        // 3. Kiểm tra tổng doanh thu RM giữa bills hợp lệ và forecast snapshot (Hard-throw)
        $postedRoomRevenue = (float) $this->filteredAuditBillsQuery($dateStr, false)
            ->where('sb.ServiceId', 'RM')
            ->sum('sb.Amount');

        if (abs($postedRoomRevenue - (float) $forecast->rm) > 0.01) {
            throw new RuntimeException(
                "Lỗi toàn vẹn: Doanh thu tiền phòng lệch giữa bills ({$postedRoomRevenue}) và snapshot ({$forecast->rm})."
            );
        }

        // Soft-warn đối chiếu Company Occupancy snapshot nếu có
        $companyOccRm = (float) DB::table('night_audit_company_occupancy_snapshots')
            ->whereDate('snapshot_date', $dateStr)
            ->where('night_audit_run_id', $run->id)
            ->sum('room_revenue');
        if ($companyOccRm > 0.0 && abs($companyOccRm - (float) $forecast->rm) > 0.01) {
            $warnings[] = "Chênh lệch doanh thu phòng giữa CompanyOccupancy ({$companyOccRm}) và SP7003 ({$forecast->rm}) — có thể do cấu hình mã doanh thu hoặc No-Show.";
        }

        if ($warnings !== []) {
            Log::warning("NightAudit verifyInvariants warnings ({$dateStr})", ['run_id' => $run->id, 'warnings' => $warnings]);
        }

        return [
            'forecast_verified'   => true,
            'room_available'      => $forecast->room_available,
            'posted_room_revenue' => $postedRoomRevenue,
            'snapshot_rm_revenue' => (float) $forecast->rm,
            'warnings'            => $warnings,
        ];
    }
}
