<?php

use Database\ReportPatches\HkInvoiceProcedures;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../report_patches/HkInvoiceProcedures.php';

return new class extends Migration
{
    public function up(): void
    {
        $this->classifyDiscounts(false);
    }

    public function down(): void
    {
        $this->classifyDiscounts(true);
    }

    private function classifyDiscounts(bool $rollback): void
    {
        $db = DB::connection($this->getConnection());

        // Some imported bills store the gross amount in BillTotalAmount and the net
        // in BillAmount. Confirm a full discount from both the posted service and
        // its active details, never from a zero payment alone.
        $lines = <<<'SQL'
    hk_zero_discount AS (
        SELECT dh.Ma AS BillMa
        FROM housekeeping_service_bills dh
        JOIN housekeeping_service_bill_details dd ON dd.BillId = dh.Ma AND dd.Deleted IN (0, 2)
        WHERE dh.Date >= p_from_date AND dh.Date < DATE_ADD(p_to_date, INTERVAL 1 DAY)
          AND dh.BillOriginalAmount = 0 AND dh.BillAmount = 0
          AND dh.BillDiscountAmount > 0 AND dh.BillTotalAmount = dh.BillDiscountAmount
          AND dh.BillEdit = 0 AND dh.Status <> 4
        GROUP BY dh.Ma, dh.BillDiscountAmount
        HAVING SUM(ABS(dd.TotalAmount)) = 0
           AND SUM(dd.DiscountAmount) = dh.BillDiscountAmount
           AND SUM(dd.Quantity * dd.Rate) = dh.BillDiscountAmount
    ),
    payment_ranked AS /* HK full discount */ (
SQL;

        HkInvoiceProcedures::apply($db, true, $rollback, [
            ['    payment_ranked AS (', $lines],
            ['LEFT JOIN payment_rollup pay ON pay.payment_id = sb_active.PaymentId',
                'LEFT JOIN payment_rollup AS pay ON pay.payment_id = sb_active.PaymentId'."\n"
                .'        LEFT JOIN hk_zero_discount gift ON gift.BillMa = h.Ma AND sb_active.Amount = 0'],
            ['COALESCE(h.FOCType, 0) <> 0', 'gift.BillMa IS NOT NULL OR IFNULL(h.FOCType, 0) <> 0'],
            ['COALESCE(h.BillOriginalAmount, 0) AS TotalAmount,', 'IF(gift.BillMa IS NULL, COALESCE(h.BillOriginalAmount, 0), h.BillDiscountAmount) AS TotalAmount,', 'invoice'],
            ['COALESCE(h.BillTotalAmount, h.BillAmount, 0) AS NetAmount,', 'IF(gift.BillMa IS NULL, COALESCE(h.BillTotalAmount, h.BillAmount, 0), 0) AS NetAmount,', 'invoice'],
        ]);
    }
};
