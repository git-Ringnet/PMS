<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    private const PROCEDURES = [
        'rpt_laundry_free_invoices' => 'LA',
        'rpt_breakage_free_invoices' => 'BR',
        'rpt_minibar_free_invoices' => 'MB',
    ];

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
        $patches = [];
        foreach (self::PROCEDURES as $procedure => $outlet) {
            $patches[$procedure] = [
                ['d.Deleted = 0', 'd.Deleted IN (0, 2)'],
                [
                    'JOIN payment_rollup pay ON pay.payment_id = sb.PaymentId',
                    "LEFT JOIN payment_rollup pay\n            ON pay.payment_id = sb.PaymentId",
                ],
                [
                    "AND h.Outlet = '$outlet' AND pay.PaymentMethod = 'CL'",
                    <<<SQL
AND h.Outlet = '$outlet'
          AND (
              pay.PaymentMethod = 'CL'
              OR (
                  sb.Ma IS NOT NULL AND sb.PaymentId IS NULL
                  AND h.Status = 1 AND sb.Status = 1
                  AND COALESCE(h.BillEdit, 0) = 0 AND COALESCE(sb.Edit, 0) = 0
                  AND h.BillOriginalAmount > 0
                  AND h.BillDiscountAmount >= h.BillOriginalAmount
                  AND COALESCE(h.BillTotalAmount, h.BillAmount) = 0
              )
          )
SQL,
                ],
            ];
        }

        return $patches;
    }
};
