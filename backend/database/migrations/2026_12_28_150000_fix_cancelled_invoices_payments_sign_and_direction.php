<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Task 611 (CANCELLED_INVOICES_PAYMENTS — rpt_cancelled_invoices_payments_with_date):
 *  - BILL branch:
 *      + Pair original (am) and cancellation/reversal (duong) rows by opposite amounts
 *        and creation order (AdjustmentBillId -> CreatedDate -> Ma) instead of hardcoding
 *        duong.Amount < 0 AND am.Amount > 0 (which swapped Thông Tin Tạo / Thông Tin Hủy
 *        when cancelling a negative bill).
 *      + Remove ABS() from AmountAm so negative original bills keep their real sign.
 *  - PAYMENT branch:
 *      + Remove the erroneous leading minus in -COALESCE(duong.amount, 0) AS AmountDuong
 *        so cancelled payment amounts match the actual payments table rows (e.g. -1,300,000
 *        for cancelled normal payments, +1,300,000 for cancelled refunds; Tạo + Hủy = 0).
 */
return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection();
        if (! in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        (new ReportProcedurePatch)->apply($this->patches(), false);
    }

    public function down(): void
    {
        $db = DB::connection();
        if (! in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        (new ReportProcedurePatch)->apply($this->patches(), true);
    }

    private function patches(): array
    {
        $oldBillAmountAm = '            ABS(COALESCE(am.TotalAmount0, am.Amount, 0)) AS AmountAm,';
        $newBillAmountAm = '            COALESCE(am.TotalAmount0, am.Amount, 0) AS AmountAm,';

        $oldBillWhere = <<<'SQL'
          AND (
              (COALESCE(duong.Amount, 0) < 0 AND COALESCE(am.Amount, 0) > 0)
              OR (
                  COALESCE(duong.Amount, 0) = 0 AND COALESCE(am.Amount, 0) = 0
                  AND duong.Ma > am.Ma
                  AND (
                      (NULLIF(duong.Pack1, '') IS NULL AND am.Pack1 = CAST(duong.Ma AS CHAR))
                      OR (NULLIF(am.Pack1, '') IS NULL AND duong.Pack1 = CAST(am.Ma AS CHAR))
                      OR (duong.Pack1 = CAST(am.Ma AS CHAR) AND am.Pack1 = CAST(duong.Ma AS CHAR))
                      OR (NULLIF(duong.Pack1, '') IS NULL AND NULLIF(am.Pack1, '') IS NULL AND duong.AdjustmentBillId = am.Ma)
                  )
              )
          )
SQL;
        $newBillWhere = <<<'SQL'
          AND COALESCE(duong.Amount, 0) = -COALESCE(am.Amount, 0)
          AND (
              COALESCE(duong.Amount, 0) <> 0
              OR (
                  (NULLIF(duong.Pack1, '') IS NULL AND am.Pack1 = CAST(duong.Ma AS CHAR))
                  OR (NULLIF(am.Pack1, '') IS NULL AND duong.Pack1 = CAST(am.Ma AS CHAR))
                  OR (duong.Pack1 = CAST(am.Ma AS CHAR) AND am.Pack1 = CAST(duong.Ma AS CHAR))
                  OR (NULLIF(duong.Pack1, '') IS NULL AND NULLIF(am.Pack1, '') IS NULL AND duong.AdjustmentBillId = am.Ma)
              )
          )
          AND CASE
              WHEN duong.AdjustmentBillId = am.Ma AND (am.AdjustmentBillId IS NULL OR am.AdjustmentBillId <> duong.Ma) THEN 1
              WHEN am.AdjustmentBillId = duong.Ma AND (duong.AdjustmentBillId IS NULL OR duong.AdjustmentBillId <> am.Ma) THEN 0
              WHEN duong.CreatedDate IS NOT NULL AND am.CreatedDate IS NOT NULL AND duong.CreatedDate <> am.CreatedDate THEN duong.CreatedDate > am.CreatedDate
              ELSE duong.Ma > am.Ma
          END = 1
SQL;

        $oldPaymentAmountDuong = '            -COALESCE(duong.amount, 0) AS AmountDuong,';
        $newPaymentAmountDuong = '            COALESCE(duong.amount, 0) AS AmountDuong,';

        return [
            'rpt_cancelled_invoices_payments_with_date' => [
                [$oldBillAmountAm, $newBillAmountAm],
                [$oldBillWhere, $newBillWhere],
                [$oldPaymentAmountDuong, $newPaymentAmountDuong],
            ],
        ];
    }
};
