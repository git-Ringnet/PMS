<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;

/**
 * Fix missing Day Use revenue (e.g. BK61 room 201 / G0000131 = 800,000 VND on 2026-09-09)
 * in both rpt_company_occupancy (#57) and rpt_company_occupancy_detail (#56) when
 * hotel_configs.IsRoomNightRoomDayUse = 0:
 *  - Keep room_night / guest_night / foc / hu = 0 for same-day Day Use stays when
 *    v_live_day_use_rn = 0 (matching ROOM_FORECAST OccRooms).
 *  - Still include Day Use room revenue (rm_part * rm_price) in RoomRevenue, OriginalTotal,
 *    and TotalRevenue (matching ROOM_FORECAST RMDay + Revenue).
 */
return new class extends Migration
{
    public function up(): void
    {
        (new ReportProcedurePatch)->apply($this->patches(), false);
    }

    public function down(): void
    {
        (new ReportProcedurePatch)->apply($this->patches(), true);
    }

    private function patches(): array
    {
        $oldSelect = <<<'SQL'
            SELECT e.booking_id, e.booking_room_id, e.activity_date, e.area, e.room_class_id,
                   e.rm_part, e.rm_part * e.guests, e.room_guests, e.rm_part * e.child_guests, e.room_child_guests,
                   CASE WHEN e.rm_part = 1 AND e.rate_code <> 'HU' AND (e.rate_code LIKE 'FOC%' OR (v_live_foc_cp = 1 AND e.rate_code = 'CP') OR e.rm_price = 0) THEN 1 ELSE 0 END,
                   CASE WHEN e.rm_part = 1 AND e.rate_code = 'HU' THEN 1 ELSE 0 END,
SQL;

        $newSelect = <<<'SQL'
            SELECT e.booking_id, e.booking_room_id, e.activity_date, e.area, e.room_class_id,
                   e.rn_part, e.rn_part * e.guests, e.room_guests, e.rn_part * e.child_guests, e.room_child_guests,
                   CASE WHEN e.rn_part = 1 AND e.rate_code <> 'HU' AND (e.rate_code LIKE 'FOC%' OR (v_live_foc_cp = 1 AND e.rate_code = 'CP') OR e.rm_price = 0) THEN 1 ELSE 0 END,
                   CASE WHEN e.rn_part = 1 AND e.rate_code = 'HU' THEN 1 ELSE 0 END,
SQL;

        $oldPart = "                       CASE WHEN COALESCE(f.has_rm, 0) = 0 THEN 1 ELSE 0 END AS rm_part,";
        $newPart = "                       CASE WHEN COALESCE(f.has_rm, 0) = 0 THEN 1 ELSE 0 END AS rm_part,\n                       CASE WHEN COALESCE(f.has_rm, 0) = 0 AND NOT (br.arrival_date = COALESCE(br.CheckoutDate, br.departure_date) AND COALESCE(br.is_day_use, 0) = 1 AND v_live_day_use_rn = 0) THEN 1 ELSE 0 END AS rn_part,";

        $oldJoin = <<<'SQL'
                            OR (
                                br.arrival_date = COALESCE(br.CheckoutDate, br.departure_date)
                                AND COALESCE(br.is_day_use, 0) = 1
                                AND v_live_day_use_rn = 1
                                AND cal.activity_date = br.arrival_date
                            )
SQL;

        $newJoin = <<<'SQL'
                            OR (
                                br.arrival_date = COALESCE(br.CheckoutDate, br.departure_date)
                                AND COALESCE(br.is_day_use, 0) = 1
                                AND cal.activity_date = br.arrival_date
                            )
SQL;

        return [
            'rpt_company_occupancy' => [
                [$oldSelect, $newSelect],
                [$oldPart, $newPart],
                [$oldJoin, $newJoin],
            ],
            'rpt_company_occupancy_detail' => [
                [$oldSelect, $newSelect],
                [$oldPart, $newPart],
                [$oldJoin, $newJoin],
            ],
        ];
    }
};
