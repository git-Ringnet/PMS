<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;

/**
 * Group 3 remaining independent SP fixes — zero impact on 2026-12-28 patches,
 * Group 1, Group 2, or shared frontend files:
 *  - rpt_summary_service_invoices (#53): negate positive service_bill_details totals
 *    on negative reversal bills (fixes +8,540,000.00 Orig/SC/Tax mismatch when p_show_deleted=1).
 *  - rpt_room_rate_statistics (#46): exclude moved rooms (status = 100) to avoid double counting.
 *  - rpt_inhouse_rooms_by_rate (#71): allow p_max_rate = 0 to filter free rooms (use < 0 instead of <= 0).
 *  - rpt_minibar_invoices (#27), rpt_laundry_invoices (#25), rpt_breakage_invoices (#26):
 *    align ItemDiscount sign in p_show_details=1 with summary DiscountAmount (positive discount).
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
        $oldHkItemDiscount = 'CAST(-COALESCE(d.DiscountAmount, 0) + COALESCE(d.IncreaseAmount, 0) AS DECIMAL(15, 2)) AS ItemDiscount,';
        $newHkItemDiscount = 'CAST(COALESCE(d.DiscountAmount, 0) - COALESCE(d.IncreaseAmount, 0) AS DECIMAL(15, 2)) AS ItemDiscount,';

        return [
            'rpt_summary_service_invoices' => [
                [
                    "                WHEN COALESCE(da.DetailTaxAmount, 0) > 0 OR COALESCE(da.DetailServiceChargeAmount, 0) > 0\n                    THEN ROUND(da.DetailOriginalRate, 2)",
                    "                WHEN COALESCE(da.DetailTaxAmount, 0) <> 0 OR COALESCE(da.DetailServiceChargeAmount, 0) <> 0\n                    THEN ROUND(CASE WHEN COALESCE(sb.TotalAmount0, sb.Amount, 0) < 0 AND da.DetailOriginalRate > 0 THEN -da.DetailOriginalRate ELSE da.DetailOriginalRate END, 2)",
                ],
                [
                    "                WHEN COALESCE(da.DetailTaxAmount, 0) > 0 OR COALESCE(da.DetailServiceChargeAmount, 0) > 0\n                    THEN ROUND(da.DetailServiceChargeAmount, 2)",
                    "                WHEN COALESCE(da.DetailTaxAmount, 0) <> 0 OR COALESCE(da.DetailServiceChargeAmount, 0) <> 0\n                    THEN ROUND(CASE WHEN COALESCE(sb.TotalAmount0, sb.Amount, 0) < 0 AND da.DetailServiceChargeAmount > 0 THEN -da.DetailServiceChargeAmount ELSE da.DetailServiceChargeAmount END, 2)",
                ],
                [
                    "                WHEN COALESCE(da.DetailTaxAmount, 0) > 0 OR COALESCE(da.DetailServiceChargeAmount, 0) > 0\n                    THEN ROUND(da.DetailTaxAmount, 2)",
                    "                WHEN COALESCE(da.DetailTaxAmount, 0) <> 0 OR COALESCE(da.DetailServiceChargeAmount, 0) <> 0\n                    THEN ROUND(CASE WHEN COALESCE(sb.TotalAmount0, sb.Amount, 0) < 0 AND da.DetailTaxAmount > 0 THEN -da.DetailTaxAmount ELSE da.DetailTaxAmount END, 2)",
                ],
            ],
            'rpt_room_rate_statistics' => [
                [
                    'AND pt.status NOT IN (3, 4)',
                    'AND pt.status NOT IN (3, 4, 100)',
                ],
            ],
            'rpt_inhouse_rooms_by_rate' => [
                [
                    'AND (v_max_rate IS NULL OR v_max_rate <= 0 OR COALESCE(br.rate, 0) <= v_max_rate)',
                    'AND (v_max_rate IS NULL OR v_max_rate < 0 OR COALESCE(br.rate, 0) <= v_max_rate)',
                ],
            ],
            'rpt_minibar_invoices' => [
                [$oldHkItemDiscount, $newHkItemDiscount],
            ],
            'rpt_laundry_invoices' => [
                [$oldHkItemDiscount, $newHkItemDiscount],
            ],
            'rpt_breakage_invoices' => [
                [$oldHkItemDiscount, $newHkItemDiscount],
            ],
            'rpt_minibar_free_invoices' => [
                [$oldHkItemDiscount, $newHkItemDiscount],
            ],
            'rpt_laundry_free_invoices' => [
                [$oldHkItemDiscount, $newHkItemDiscount],
            ],
            'rpt_breakage_free_invoices' => [
                [$oldHkItemDiscount, $newHkItemDiscount],
            ],
        ];
    }
};
