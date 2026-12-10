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
        $selector = <<<'SQL'
COALESCE(p_freeitem, 0) = CASE
          WHEN COALESCE(h.FOCType, 0) <> 0 OR pay.PaymentMethod = 'CL' OR (
              sb.PaymentId IS NULL AND h.Status = 1 AND sb.Status = 1
              AND COALESCE(sb.Edit, 0) = 0
              AND h.BillOriginalAmount > 0
              AND h.BillDiscountAmount >= h.BillOriginalAmount
              AND COALESCE(h.BillTotalAmount, h.BillAmount) = 0
          ) THEN 1 ELSE 0 END
SQL;

        $legacySelector = <<<'SQL'
(
          (COALESCE(p_freeitem, 0) = 0 AND COALESCE(h.FOCType, 0) = 0 AND (pay.PaymentMethod IS NULL OR pay.PaymentMethod <> 'CL'))
          OR (COALESCE(p_freeitem, 0) = 1 AND (COALESCE(h.FOCType, 0) <> 0 OR pay.PaymentMethod = 'CL'))
      )
SQL;

        return [
            'rpt_laundry_invoices_by_product' => [[$legacySelector, $selector]],
            'rpt_breakage_invoices_by_product' => [[$legacySelector, $selector]],
            'rpt_minibar_invoices_by_product' => [
                [
                    <<<'SQL'
((COALESCE(p_freeitem, 0) = 0 AND COALESCE(h.FOCType, 0) = 0 AND (pay.PaymentMethod IS NULL OR pay.PaymentMethod <> 'CL'))
               OR (COALESCE(p_freeitem, 0) = 1 AND (COALESCE(h.FOCType, 0) <> 0 OR pay.PaymentMethod = 'CL')))
SQL,
                    $selector,
                ],
                [
                    "sub.Quantity, sub.Rate, sub.Amount, sub.DiscountAmount, sub.Total\n    FROM (",
                    "sub.Quantity, sub.Rate, sub.Amount, sub.DiscountAmount, sub.Total, sub.ProductTypeId\n    FROM (",
                ],
                [
                    "COALESCE(MIN(c.name), 'Minibar') AS ProductType, MIN(d.MaProduct) AS MaProduct,\n               MIN(d.Product)",
                    "COALESCE(MIN(c.name), 'Minibar') AS ProductType, MIN(d.MaProduct) AS MaProduct, MIN(d.ProductGroupId) AS ProductTypeId,\n               MIN(d.Product)",
                ],
                [
                    "COALESCE(c.name, 'Minibar'), d.MaProduct, d.Product\n        HAVING",
                    "COALESCE(c.name, 'Minibar'), d.MaProduct, d.Product, d.ProductGroupId\n        HAVING",
                ],
            ],
        ];
    }
};
