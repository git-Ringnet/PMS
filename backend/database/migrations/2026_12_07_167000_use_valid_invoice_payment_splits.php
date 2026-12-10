<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    private const PROCEDURE = 'rpt_sales_invoices';

    public function up(): void
    {
        (new ReportProcedurePatch)->apply([self::PROCEDURE => $this->patches()], false);
    }

    public function down(): void
    {
        (new ReportProcedurePatch)->apply([self::PROCEDURE => $this->patches()], true);
    }

    private function patches(): array
    {
        $old = 'WHERE (p.id = bh.payment_id OR p.legacy_id = bh.legacy_payment_id OR p.invoice_number = bh.bill_id)';
        $invoice = <<<'SQL'
(p.invoice_id = COALESCE(bh.legacy_id, bh.id) OR (
                      p.invoice_id IS NULL AND (
                          p.payment_id = bh.legacy_payment_id
                          OR CAST(p.payment_id AS CHAR) = NULLIF(TRIM(bh.payment_code), '')
                          OR p.id = bh.payment_id
                      )
                  ))
SQL;
        $active = "COALESCE(p.edit_flag, 0) = 0 AND p.deleted_at IS NULL AND COALESCE(p.status, 0) <> 3 AND p.payment_id IS NOT NULL";
        $eligible = 'WHERE '.$invoice."\n                  AND ".$active;
        $clauses = [
            "AND COALESCE(pm.payment_group, 1) = 1\n                  AND COALESCE(p.pack2, '') <> 'DPR'",
            "AND COALESCE(pm.payment_group, 1) = 2\n                  AND COALESCE(p.pack2, '') <> 'DPR'",
            "AND COALESCE(pm.payment_group, 1) = 3\n            ) AS Voucher",
            "AND COALESCE(pm.payment_group, 1) = 4\n            ) AS City",
            "AND COALESCE(pm.payment_group, 1) = 1\n                  AND COALESCE(p.pack2, '') = 'DPR'",
            "AND COALESCE(pm.payment_group, 1) = 2\n                  AND COALESCE(p.pack2, '') = 'DPR'",
            "AND p.vat_number IS NOT NULL AND p.vat_number <> ''",
        ];
        $patches = [];
        foreach ($clauses as $clause) {
            $tail = "\n                  ".$clause;
            $patches[] = [$old.$tail, $eligible.str_replace('COALESCE(pm.payment_group, 1)', 'pm.payment_group', $tail)];
        }
        $patches[] = [
            <<<'SQL'
        AND bh.amount <> 0
        AND CAST(bh.invoice_date AS DATE) BETWEEN v_from AND v_to
SQL,
            <<<SQL
        AND bh.amount <> 0
        AND COALESCE(bh.status, 0) <> 3
        AND (
            NOT EXISTS (SELECT 1 FROM payments p WHERE $invoice)
            OR EXISTS (SELECT 1 FROM payments p $eligible)
        )
        AND CAST(bh.invoice_date AS DATE) BETWEEN v_from AND v_to
SQL,
        ];

        return $patches;
    }
};
