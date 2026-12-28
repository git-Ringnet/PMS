<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;

/**
 * Apply hotel_configs.AverageRoomRateIncludedOthersRoomRevenue to TotalByDate
 * (column 6: Giá Phòng Trung Bình / ADR) and OriginalTotal (column 7: Giá Phòng
 * TB Không FOC/HU) in both rpt_company_occupancy and rpt_company_occupancy_detail:
 *  - When flag = 1: include extra_bed_revenue (EB) + extra_rollaway_revenue (ER)
 *    in TotalByDate (and in OriginalTotal for non-FOC/HU nights).
 *  - When flag = 0: keep RM-only basis (legacy behavior).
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
        return [
            'rpt_company_occupancy' => [
                [
                    "           s.total_by_date - CASE WHEN COALESCE(p_include_breakfast, 1) = 0 THEN s.breakfast_revenue ELSE 0 END,\n           s.original_total,",
                    "           s.total_by_date - CASE WHEN COALESCE(p_include_breakfast, 1) = 0 THEN s.breakfast_revenue ELSE 0 END + CASE WHEN COALESCE(d.average_room_rate_include_other_revenue, 0) = 1 THEN s.extra_bed_revenue + s.extra_rollaway_revenue ELSE 0 END,\n           s.original_total + CASE WHEN COALESCE(d.average_room_rate_include_other_revenue, 0) = 1 AND s.room_night > s.foc_room_nights + s.hu_room_nights THEN s.extra_bed_revenue + s.extra_rollaway_revenue ELSE 0 END,",
                ],
                [
                    "                   x.room_revenue - CASE WHEN COALESCE(p_include_breakfast, 1) = 0 THEN x.breakfast ELSE 0 END,\n                   x.original, cal.room_available, cal.avg_include_other,",
                    "                   x.room_revenue - CASE WHEN COALESCE(p_include_breakfast, 1) = 0 THEN x.breakfast ELSE 0 END + CASE WHEN COALESCE(cal.avg_include_other, 0) = 1 THEN x.extra_bed + x.extra_rollaway ELSE 0 END,\n                   x.original + CASE WHEN COALESCE(cal.avg_include_other, 0) = 1 AND x.room_night > x.foc + x.hu THEN x.extra_bed + x.extra_rollaway ELSE 0 END, cal.room_available, cal.avg_include_other,",
                ],
            ],
            'rpt_company_occupancy_detail' => [
                [
                    "    DECLARE v_prefix VARCHAR(50) DEFAULT '';\n\n    IF v_to < v_from THEN",
                    "    DECLARE v_prefix VARCHAR(50) DEFAULT '';\n    DECLARE v_avg_include_other TINYINT DEFAULT 1;\n\n    IF v_to < v_from THEN",
                ],
                [
                    "    SELECT COALESCE(prefix_booking_id, '') INTO v_prefix FROM hotel_settings ORDER BY id LIMIT 1;\n\n    DROP TEMPORARY TABLE IF EXISTS tmp_co_detail_cal;",
                    "    SELECT COALESCE(prefix_booking_id, '') INTO v_prefix FROM hotel_settings ORDER BY id LIMIT 1;\n    SELECT CASE WHEN LOWER(COALESCE(value, '1')) IN ('0', 'false', 'no') THEN 0 ELSE 1 END INTO v_avg_include_other FROM hotel_configs WHERE LOWER(name) = 'averageroomrateincludedothersroomrevenue' LIMIT 1;\n\n    DROP TEMPORARY TABLE IF EXISTS tmp_co_detail_cal;",
                ],
                [
                    "           SUM(s.total_by_date - CASE WHEN COALESCE(p_include_breakfast, 1) = 0 THEN s.breakfast_revenue ELSE 0 END), SUM(s.original_total),",
                    "           SUM(s.total_by_date - CASE WHEN COALESCE(p_include_breakfast, 1) = 0 THEN s.breakfast_revenue ELSE 0 END + CASE WHEN COALESCE(d.average_room_rate_include_other_revenue, 0) = 1 THEN s.extra_bed_revenue + s.extra_rollaway_revenue ELSE 0 END), SUM(s.original_total + CASE WHEN COALESCE(d.average_room_rate_include_other_revenue, 0) = 1 AND s.room_night > s.foc_room_nights + s.hu_room_nights THEN s.extra_bed_revenue + s.extra_rollaway_revenue ELSE 0 END),",
                ],
                [
                    "                   SUM(x.room_revenue - CASE WHEN COALESCE(p_include_breakfast, 1) = 0 THEN x.breakfast ELSE 0 END), SUM(x.original),",
                    "                   SUM(x.room_revenue - CASE WHEN COALESCE(p_include_breakfast, 1) = 0 THEN x.breakfast ELSE 0 END + CASE WHEN COALESCE(v_avg_include_other, 0) = 1 THEN x.extra_bed + x.extra_rollaway ELSE 0 END), SUM(x.original + CASE WHEN COALESCE(v_avg_include_other, 0) = 1 AND x.room_night > x.foc + x.hu THEN x.extra_bed + x.extra_rollaway ELSE 0 END),",
                ],
            ],
        ];
    }
};
