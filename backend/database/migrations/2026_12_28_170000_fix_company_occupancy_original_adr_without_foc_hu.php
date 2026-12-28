<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;

/**
 * Fix ADR Không FOC/HU (AverageRateOriginal / RackADR) in both
 * rpt_company_occupancy_detail and rpt_company_occupancy:
 *  - Posted bills previously summed service_bill_details.OriginalAmount
 *    for ('RM', 'EB', 'ER'), which omitted the '+BF' row while still summing
 *    the negative '-RM' breakfast split row (producing halved or negative ADR,
 *    e.g. GAL25 = 434,303, GAL26 = -8,083).
 *  - OriginalTotal also did not exclude FOC/HU nights even though the
 *    denominator is (RoomNight - FocRoomNights - HuRoomNights).
 *  - Now both posted and unposted branches compute OriginalTotal using the
 *    same room revenue basis as TotalByDate (respecting p_include_breakfast),
 *    excluding FOC/HU nights.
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
                   CASE WHEN y.department <> 'FB' AND y.is_room = 1 THEN COALESCE(NULLIF(y.original, 0), y.amount) ELSE 0 END
SQL;

        $newPosted = <<<'SQL'
                   CASE WHEN y.department <> 'FB' AND y.is_room = 1
                             AND NOT (y.is_night = 1 AND y.rnb_rate_code LIKE 'HU%')
                             AND NOT (y.is_night = 1 AND (y.rnb_rate_code LIKE 'FOC%' OR (v_live_foc_cp = 1 AND y.rnb_rate_code = 'CP') OR COALESCE(y.rnb_rate, y.amount) = 0))
                        THEN y.amount - CASE WHEN COALESCE(p_include_breakfast, 1) = 0 THEN y.breakfast ELSE 0 END
                        ELSE 0 END
SQL;

        $oldForecast = <<<'SQL'
                   e.eb_part * e.eb_price, e.er_amt, e.fb_amt, e.oth_amt,
                   e.rm_part * e.rm_price
SQL;

        $newForecast = <<<'SQL'
                   e.eb_part * e.eb_price, e.er_amt, e.fb_amt, e.oth_amt,
                   CASE WHEN e.rm_part = 1
                             AND e.rate_code <> 'HU'
                             AND NOT (e.rate_code LIKE 'FOC%' OR (v_live_foc_cp = 1 AND e.rate_code = 'CP') OR e.rm_price = 0)
                        THEN e.rm_price - CASE WHEN COALESCE(p_include_breakfast, 1) = 0 THEN e.bf_amt ELSE 0 END
                        ELSE 0 END
SQL;

        return [
            'rpt_company_occupancy_detail' => [
                [$oldPosted, $newPosted],
                [$oldForecast, $newForecast],
            ],
            'rpt_company_occupancy' => [
                [$oldPosted, $newPosted],
                [$oldForecast, $newForecast],
            ],
        ];
    }
};
