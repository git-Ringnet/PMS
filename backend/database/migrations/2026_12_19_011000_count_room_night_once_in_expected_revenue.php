<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;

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
        // The nightly rate belongs to the bill, not to each RM detail. Keep the
        // detail-level fallback intact for bills without an authoritative rate.
        return [
            'rpt_expected_room_revenue_night_audit' => [
                [
                    <<<'SQL'
            COALESCE(rnb.rate, sbd.Amount, sb.Amount, 0) AS RateTotal,
SQL,
                    <<<'SQL'
            CASE
                WHEN rnb.rate IS NULL THEN COALESCE(sbd.Amount, sb.Amount, 0)
                WHEN sbd.Ma IS NULL OR sbd.Ma = (
                    SELECT MIN(rm.Ma)
                    FROM service_bill_details rm
                    WHERE rm.BillServiceId = sb.Ma
                      AND COALESCE(rm.ServiceId, sb.ServiceId) = 'RM'
                ) THEN rnb.rate
                ELSE 0
            END AS RateTotal,
SQL,
                ],
            ],
        ];
    }
};
