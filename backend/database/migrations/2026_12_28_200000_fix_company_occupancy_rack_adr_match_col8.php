<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;

/**
 * Align OriginalTotal (numerator of column 7: RackADR / AverageRateOriginal - "Giá Phòng TB (Không FOC/HU)")
 * in both rpt_company_occupancy and rpt_company_occupancy_detail with column 8 (Doanh Thu Phòng = RM + EB + ER):
 *  - Posted branch: include RM, ER (is_er = 1), and EB (service_code = 'EB') when department <> 'FB',
 *    excluding FOC / HU% nights, respecting p_include_breakfast.
 *  - Forecast/unposted branch: include rm_price (minus bf_amt when p_include_breakfast = 0), eb_part * eb_price,
 *    and er_amt, excluding FOC / HU% (NOT LIKE 'HU%') nights.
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
        $oldPosted = <<<'SQL'
                   CASE WHEN y.department <> 'FB' AND y.is_room = 1
                             AND NOT (y.is_night = 1 AND y.rnb_rate_code LIKE 'HU%')
                             AND NOT (y.is_night = 1 AND (y.rnb_rate_code LIKE 'FOC%' OR (v_live_foc_cp = 1 AND y.rnb_rate_code = 'CP') OR COALESCE(y.rnb_rate, y.amount) = 0))
                        THEN y.amount - CASE WHEN COALESCE(p_include_breakfast, 1) = 0 THEN y.breakfast ELSE 0 END
                        ELSE 0 END
SQL;

        $newPosted = <<<'SQL'
                   CASE WHEN y.department <> 'FB' AND (y.is_room = 1 OR y.is_er = 1 OR y.service_code = 'EB')
                             AND NOT (y.is_night = 1 AND y.rnb_rate_code LIKE 'HU%')
                             AND NOT (y.is_night = 1 AND (y.rnb_rate_code LIKE 'FOC%' OR (v_live_foc_cp = 1 AND y.rnb_rate_code = 'CP') OR COALESCE(y.rnb_rate, y.amount) = 0))
                        THEN y.amount - CASE WHEN COALESCE(p_include_breakfast, 1) = 0 AND y.is_room = 1 THEN y.breakfast ELSE 0 END
                        ELSE 0 END
SQL;

        $oldForecast = <<<'SQL'
                   CASE WHEN e.rm_part = 1
                             AND e.rate_code <> 'HU'
                             AND NOT (e.rate_code LIKE 'FOC%' OR (v_live_foc_cp = 1 AND e.rate_code = 'CP') OR e.rm_price = 0)
                        THEN e.rm_price - CASE WHEN COALESCE(p_include_breakfast, 1) = 0 THEN e.bf_amt ELSE 0 END
                        ELSE 0 END
SQL;

        $newForecast = <<<'SQL'
                   CASE WHEN e.rate_code NOT LIKE 'HU%'
                             AND NOT (e.rate_code LIKE 'FOC%' OR (v_live_foc_cp = 1 AND e.rate_code = 'CP') OR (e.rm_part = 1 AND e.rm_price = 0))
                        THEN (e.rm_part * e.rm_price - CASE WHEN COALESCE(p_include_breakfast, 1) = 0 THEN e.rm_part * e.bf_amt ELSE 0 END)
                             + (e.eb_part * e.eb_price)
                             + e.er_amt
                        ELSE 0 END
SQL;

        return [
            'rpt_company_occupancy_detail' => [
                [$oldPosted, $newPosted],
                [$oldForecast, $newForecast],
                [
                    'SUM(x.original + CASE WHEN COALESCE(v_avg_include_other, 0) = 1 AND x.room_night > x.foc + x.hu THEN x.extra_bed + x.extra_rollaway ELSE 0 END)',
                    'SUM(x.original)',
                ],
                [
                    'SUM(s.original_total + CASE WHEN COALESCE(d.average_room_rate_include_other_revenue, 0) = 1 AND s.room_night > s.foc_room_nights + s.hu_room_nights THEN s.extra_bed_revenue + s.extra_rollaway_revenue ELSE 0 END)',
                    'SUM(s.original_total)',
                ],
            ],
            'rpt_company_occupancy' => [
                [$oldPosted, $newPosted],
                [$oldForecast, $newForecast],
                [
                    'x.original + CASE WHEN COALESCE(cal.avg_include_other, 0) = 1 AND x.room_night > x.foc + x.hu THEN x.extra_bed + x.extra_rollaway ELSE 0 END, cal.room_available,',
                    'x.original, cal.room_available,',
                ],
                [
                    "           s.original_total + CASE WHEN COALESCE(d.average_room_rate_include_other_revenue, 0) = 1 AND s.room_night > s.foc_room_nights + s.hu_room_nights THEN s.extra_bed_revenue + s.extra_rollaway_revenue ELSE 0 END,\n           d.room_available,",
                    "           s.original_total,\n           d.room_available,",
                ],
            ],
        ];
    }
};
