<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;

/**
 * Fix ER/EB double-count in rpt_room_forecast:
 *  - tmp_rf_posted_room.has_er, tmp_rf_brs.er_amt, and posted_bills.posted_er
 *    checked FIND_IN_SET(..., v_er_codes) without excluding 'RM' and 'EB'.
 *  - daily_calc.ER then added EB a second time when v_eb_in_revenue = 1, while
 *    Revenue (via oth_amt/posted_oth) already excluded ('RM', 'EB').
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
            'rpt_room_forecast' => [
                [
                    <<<'SQL'
        MAX(CASE WHEN FIND_IN_SET(UPPER(TRIM(sb0.ServiceId)), v_er_codes) > 0 THEN 1 ELSE 0 END) AS has_er,
SQL,
                    <<<'SQL'
        MAX(CASE WHEN UPPER(TRIM(sb0.ServiceId)) NOT IN ('RM', 'EB') AND FIND_IN_SET(UPPER(TRIM(sb0.ServiceId)), v_er_codes) > 0 THEN 1 ELSE 0 END) AS has_er,
SQL,
                ],
                [
                    <<<'SQL'
        COALESCE(SUM(CASE WHEN FIND_IN_SET(UPPER(TRIM(brs.service_code)), v_er_codes) > 0 AND brs.service_bill_id IS NULL AND brs.posted_at IS NULL THEN brs.total_amount ELSE 0 END), 0) AS er_amt,
SQL,
                    <<<'SQL'
        COALESCE(SUM(CASE WHEN UPPER(TRIM(brs.service_code)) NOT IN ('RM', 'EB') AND FIND_IN_SET(UPPER(TRIM(brs.service_code)), v_er_codes) > 0 AND brs.service_bill_id IS NULL AND brs.posted_at IS NULL THEN brs.total_amount ELSE 0 END), 0) AS er_amt,
SQL,
                ],
                [
                    <<<'SQL'
                WHEN FIND_IN_SET(UPPER(TRIM(sb.ServiceId)), v_er_codes) > 0
                THEN COALESCE(sb.Amount, 0)
                ELSE 0
            END), 0) AS posted_er,
SQL,
                    <<<'SQL'
                WHEN UPPER(TRIM(sb.ServiceId)) NOT IN ('RM', 'EB')
                 AND FIND_IN_SET(UPPER(TRIM(sb.ServiceId)), v_er_codes) > 0
                THEN COALESCE(sb.Amount, 0)
                ELSE 0
            END), 0) AS posted_er,
SQL,
                ],
            ],
        ];
    }
};
