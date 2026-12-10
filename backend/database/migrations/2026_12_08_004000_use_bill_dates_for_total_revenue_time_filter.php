<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    private const BILL_AT = "TIMESTAMP(DATE(sb.Date), COALESCE(TIME(NULLIF(TRIM(sb.OpenTime), '')), '00:00:00'))";

    public function up(): void
    {
        $this->patch(false);
    }

    public function down(): void
    {
        $this->patch(true);
    }

    private function patch(bool $rollback): void
    {
        // sp_018 filters and groups the service bill's Date. Its OpenTime shift is for payments.
        $billAt = 'CASE WHEN v_by_time = 1 THEN sb.Date ELSE '.self::BILL_AT.' END';

        (new ReportProcedurePatch)->apply([
            'rpt_total_revenue' => [
                [
                    self::BILL_AT.<<<'SQL'
 AS bill_at,
            CASE
                WHEN v_by_time = 1 AND COALESCE(TIME(NULLIF(TRIM(sb.OpenTime), '')), '00:00:00') >= v_from_time
                    THEN DATE_ADD(DATE(sb.Date), INTERVAL 1 DAY)
                ELSE DATE(sb.Date)
            END AS business_date,
SQL,
                    $billAt." AS bill_at,\n            DATE(sb.Date) AS bill_business_date,",
                ],
                [
                    "CASE WHEN w.period_code = 'DAY' THEN DATE_FORMAT(bl.business_date, '%Y-%m-%d') ELSE '' END AS business_date,",
                    "CASE WHEN w.period_code = 'DAY' THEN DATE_FORMAT(bl.bill_business_date, '%Y-%m-%d') ELSE '' END AS business_date,",
                ],
                [
                    "w.period_code, w.period_order,\n        CASE WHEN w.period_code = 'DAY' THEN DATE_FORMAT(bl.business_date, '%Y-%m-%d') ELSE '' END,",
                    "w.period_code, w.period_order,\n        business_date,",
                ],
            ],
            'rpt_service_revenue_detail' => [[
                'AND '.self::BILL_AT."\n              BETWEEN TIMESTAMP(DATE_SUB(v_from_date, INTERVAL v_by_time DAY), v_from_time)",
                'AND '.$billAt."\n              BETWEEN TIMESTAMP(DATE_SUB(v_from_date, INTERVAL v_by_time DAY), v_from_time)",
            ]],
        ], $rollback);
    }
};
