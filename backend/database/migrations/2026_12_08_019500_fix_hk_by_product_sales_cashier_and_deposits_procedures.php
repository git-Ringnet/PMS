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
        $oldSalesInvoiceMatch = <<<'SQL'
(p.invoice_id = COALESCE(bh.legacy_id, bh.id) OR (
                      p.invoice_id IS NULL AND (
                          p.payment_id = bh.legacy_payment_id
                          OR CAST(p.payment_id AS CHAR) = NULLIF(TRIM(bh.payment_code), '')
                          OR p.id = bh.payment_id
                      )
                  ))
SQL;
        $newSalesInvoiceMatch = <<<'SQL'
(
                      p.invoice_id = bh.id
                      OR (bh.legacy_id IS NOT NULL AND p.invoice_id = bh.legacy_id)
                      OR (
                          p.invoice_id IS NULL AND (
                              (bh.legacy_payment_id IS NOT NULL AND p.payment_id = bh.legacy_payment_id)
                              OR (NULLIF(TRIM(bh.payment_code), '') IS NOT NULL AND CAST(p.payment_id AS CHAR) = TRIM(bh.payment_code))
                              OR (bh.payment_id IS NOT NULL AND p.id = bh.payment_id)
                          )
                      )
                  )
SQL;
        $oldSplitAndVatBlock = <<<SQL
            (
                SELECT COALESCE(SUM(p.amount), 0)
                FROM payments p
                LEFT JOIN payment_methods pm ON pm.code = p.payment_method_id
                WHERE {$oldSalesInvoiceMatch}
                  AND COALESCE(p.edit_flag, 0) = 0 AND p.deleted_at IS NULL AND COALESCE(p.status, 0) <> 3 AND p.payment_id IS NOT NULL
                  AND pm.payment_group = 1
                  AND COALESCE(p.pack2, '') <> 'DPR'
            ) AS Cash,
            (
                SELECT COALESCE(SUM(p.amount), 0)
                FROM payments p
                LEFT JOIN payment_methods pm ON pm.code = p.payment_method_id
                WHERE {$oldSalesInvoiceMatch}
                  AND COALESCE(p.edit_flag, 0) = 0 AND p.deleted_at IS NULL AND COALESCE(p.status, 0) <> 3 AND p.payment_id IS NOT NULL
                  AND pm.payment_group = 2
                  AND COALESCE(p.pack2, '') <> 'DPR'
            ) AS Card,
            (
                SELECT COALESCE(SUM(p.amount), 0)
                FROM payments p
                LEFT JOIN payment_methods pm ON pm.code = p.payment_method_id
                WHERE {$oldSalesInvoiceMatch}
                  AND COALESCE(p.edit_flag, 0) = 0 AND p.deleted_at IS NULL AND COALESCE(p.status, 0) <> 3 AND p.payment_id IS NOT NULL
                  AND pm.payment_group = 3
            ) AS Voucher,
            (
                SELECT COALESCE(SUM(p.amount), 0)
                FROM payments p
                LEFT JOIN payment_methods pm ON pm.code = p.payment_method_id
                WHERE {$oldSalesInvoiceMatch}
                  AND COALESCE(p.edit_flag, 0) = 0 AND p.deleted_at IS NULL AND COALESCE(p.status, 0) <> 3 AND p.payment_id IS NOT NULL
                  AND pm.payment_group = 4
            ) AS City,
            (
                SELECT COALESCE(SUM(p.amount), 0)
                FROM payments p
                LEFT JOIN payment_methods pm ON pm.code = p.payment_method_id
                WHERE {$oldSalesInvoiceMatch}
                  AND COALESCE(p.edit_flag, 0) = 0 AND p.deleted_at IS NULL AND COALESCE(p.status, 0) <> 3 AND p.payment_id IS NOT NULL
                  AND pm.payment_group = 1
                  AND COALESCE(p.pack2, '') = 'DPR'
            ) AS DPCash,
            (
                SELECT COALESCE(SUM(p.amount), 0)
                FROM payments p
                LEFT JOIN payment_methods pm ON pm.code = p.payment_method_id
                WHERE {$oldSalesInvoiceMatch}
                  AND COALESCE(p.edit_flag, 0) = 0 AND p.deleted_at IS NULL AND COALESCE(p.status, 0) <> 3 AND p.payment_id IS NOT NULL
                  AND pm.payment_group = 2
                  AND COALESCE(p.pack2, '') = 'DPR'
            ) AS DPCard,
            (
                SELECT COALESCE(p.vat_number, '')
                FROM payments p
                WHERE {$oldSalesInvoiceMatch}
                  AND COALESCE(p.edit_flag, 0) = 0 AND p.deleted_at IS NULL AND COALESCE(p.status, 0) <> 3 AND p.payment_id IS NOT NULL
                  AND p.vat_number IS NOT NULL AND p.vat_number <> ''
                LIMIT 1
            ) AS VATNo
SQL;
        $newSplitAndVatBlock = <<<SQL
            (
                SELECT COALESCE(SUM(p.amount), 0)
                FROM payments p
                LEFT JOIN payment_methods pm ON (pm.code = p.payment_method_id OR CAST(pm.id AS CHAR) = p.payment_method_id)
                WHERE {$newSalesInvoiceMatch}
                  AND COALESCE(p.edit_flag, 0) = 0 AND p.deleted_at IS NULL AND COALESCE(p.status, 0) <> 3
                  AND pm.payment_group = 1
                  AND COALESCE(p.pack2, '') <> 'DPR'
            ) AS Cash,
            (
                SELECT COALESCE(SUM(p.amount), 0)
                FROM payments p
                LEFT JOIN payment_methods pm ON (pm.code = p.payment_method_id OR CAST(pm.id AS CHAR) = p.payment_method_id)
                WHERE {$newSalesInvoiceMatch}
                  AND COALESCE(p.edit_flag, 0) = 0 AND p.deleted_at IS NULL AND COALESCE(p.status, 0) <> 3
                  AND pm.payment_group = 2
                  AND COALESCE(p.pack2, '') <> 'DPR'
            ) AS Card,
            (
                SELECT COALESCE(SUM(p.amount), 0)
                FROM payments p
                LEFT JOIN payment_methods pm ON (pm.code = p.payment_method_id OR CAST(pm.id AS CHAR) = p.payment_method_id)
                WHERE {$newSalesInvoiceMatch}
                  AND COALESCE(p.edit_flag, 0) = 0 AND p.deleted_at IS NULL AND COALESCE(p.status, 0) <> 3
                  AND pm.payment_group = 3
            ) AS Voucher,
            (
                SELECT COALESCE(SUM(p.amount), 0)
                FROM payments p
                LEFT JOIN payment_methods pm ON (pm.code = p.payment_method_id OR CAST(pm.id AS CHAR) = p.payment_method_id)
                WHERE {$newSalesInvoiceMatch}
                  AND COALESCE(p.edit_flag, 0) = 0 AND p.deleted_at IS NULL AND COALESCE(p.status, 0) <> 3
                  AND pm.payment_group = 4
            ) AS City,
            (
                SELECT COALESCE(SUM(p.amount), 0)
                FROM payments p
                LEFT JOIN payment_methods pm ON (pm.code = p.payment_method_id OR CAST(pm.id AS CHAR) = p.payment_method_id)
                WHERE {$newSalesInvoiceMatch}
                  AND COALESCE(p.edit_flag, 0) = 0 AND p.deleted_at IS NULL AND COALESCE(p.status, 0) <> 3
                  AND pm.payment_group = 1
                  AND COALESCE(p.pack2, '') = 'DPR'
            ) AS DPCash,
            (
                SELECT COALESCE(SUM(p.amount), 0)
                FROM payments p
                LEFT JOIN payment_methods pm ON (pm.code = p.payment_method_id OR CAST(pm.id AS CHAR) = p.payment_method_id)
                WHERE {$newSalesInvoiceMatch}
                  AND COALESCE(p.edit_flag, 0) = 0 AND p.deleted_at IS NULL AND COALESCE(p.status, 0) <> 3
                  AND pm.payment_group = 2
                  AND COALESCE(p.pack2, '') = 'DPR'
            ) AS DPCard,
            (
                SELECT COALESCE(p.vat_number, '')
                FROM payments p
                WHERE {$newSalesInvoiceMatch}
                  AND COALESCE(p.edit_flag, 0) = 0 AND p.deleted_at IS NULL AND COALESCE(p.status, 0) <> 3
                  AND p.vat_number IS NOT NULL AND p.vat_number <> ''
                LIMIT 1
            ) AS VATNo
SQL;

        $oldInvoicePaymentBlock = <<<SQL
        AND (
            NOT EXISTS (SELECT 1 FROM payments p WHERE {$oldSalesInvoiceMatch})
            OR EXISTS (SELECT 1 FROM payments p WHERE {$oldSalesInvoiceMatch}
                  AND COALESCE(p.edit_flag, 0) = 0 AND p.deleted_at IS NULL AND COALESCE(p.status, 0) <> 3 AND p.payment_id IS NOT NULL)
        )
SQL;
        $newInvoicePaymentBlock = <<<SQL
        AND (
            NOT EXISTS (SELECT 1 FROM payments p WHERE {$newSalesInvoiceMatch})
            OR EXISTS (SELECT 1 FROM payments p WHERE {$newSalesInvoiceMatch}
                  AND COALESCE(p.edit_flag, 0) = 0 AND p.deleted_at IS NULL AND COALESCE(p.status, 0) <> 3)
        )
SQL;

        return [
            'rpt_laundry_invoices_by_product' => $this->hkByProductPatches(),
            'rpt_breakage_invoices_by_product' => $this->hkByProductPatches(),
            'rpt_reception_cashier_shift' => [
                [
                    "        COALESCE(NULLIF(p.open_time, ''), DATE_FORMAT(p.created_at, '%H:%i')) AS OpenTime,",
                    "        LEFT(COALESCE(NULLIF(p.open_time, ''), DATE_FORMAT(p.created_at, '%H:%i')), 5) AS OpenTime,",
                ],
                [
                    "        CONCAT(v_prefix, COALESCE(CAST(p.booking_id AS CHAR), '')) AS MaBooking,",
                    "        CASE WHEN p.booking_id IS NULL OR COALESCE(br.room_number, '') LIKE '0%' THEN COALESCE(br.room_number, '') ELSE CONCAT(COALESCE(NULLIF(v_prefix, ''), 'BK'), p.booking_id) END AS MaBooking,",
                ],
                [
                    <<<'SQL'
        CASE
            WHEN COALESCE(pm.code, p.payment_method_id, '') = 'CD'
                 AND COALESCE(b.card_no, '') <> ''
                 AND CHAR_LENGTH(b.card_no) >= 4
            THEN CONCAT(REPEAT('*', CHAR_LENGTH(b.card_no) - 4), RIGHT(b.card_no, 4))
            ELSE ''
        END AS CardId
SQL,
                    "        '' AS CardId",
                ],
            ],
            'rpt_deposits_sale' => [
                [
                    "            LEFT(p.open_time, 5) AS OpenTime,",
                    "            LEFT(COALESCE(NULLIF(p.open_time, ''), DATE_FORMAT(p.created_at, '%H:%i')), 5) AS OpenTime,",
                ],
                [
                    "            CONCAT(COALESCE(hs.prefix_booking_id, ''), COALESCE(b.id, p.booking_id, '')) AS BookingCode,",
                    "            CASE WHEN COALESCE(b.id, p.booking_id) IS NULL OR COALESCE(br.room_number, '') LIKE '0%' THEN COALESCE(br.room_number, '') ELSE CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), COALESCE(b.id, p.booking_id)) END AS BookingCode,",
                ],
            ],
            'rpt_deposits_summary' => [
                [
                    '        CAST(CASE WHEN COALESCE(p_option, 1) = 5 THEN COALESCE(s.amount, 0) ELSE COALESCE(p.amount, 0) END AS DECIMAL(15,2)) AS Amount,',
                    '        CAST(COALESCE(p.amount, 0) AS DECIMAL(15,2)) AS Amount,',
                ],
                [
                    <<<'SQL'
    LEFT JOIN payment_debt_settlements AS s
      ON s.payment_id = p.id
     AND COALESCE(s.edit_flag, 0) = 0
     AND s.deleted_at IS NULL
     AND COALESCE(p_option, 1) = 5
SQL,
                    <<<'SQL'
    LEFT JOIN payment_debt_settlements AS s
      ON 1 = 0
SQL,
                ],
                [
                    <<<'SQL'
          (COALESCE(p_option, 1) = 1
              AND p.date BETWEEN COALESCE(p_from_date, CURRENT_DATE()) AND COALESCE(p_to_date, CURRENT_DATE())
              AND (DATE_FORMAT(p.date, '%Y-%m') <> DATE_FORMAT(b.departure_date, '%Y-%m')
                   OR (br.departure_date IS NOT NULL AND DATE_FORMAT(p.date, '%Y-%m') <> DATE_FORMAT(br.departure_date, '%Y-%m'))))
       OR (COALESCE(p_option, 1) = 2 AND COALESCE(br.departure_date, b.departure_date) BETWEEN COALESCE(p_from_date, CURRENT_DATE()) AND COALESCE(p_to_date, CURRENT_DATE()))
SQL,
                    <<<'SQL'
          (COALESCE(p_option, 1) = 1
              AND p.date BETWEEN COALESCE(p_from_date, CURRENT_DATE()) AND COALESCE(p_to_date, CURRENT_DATE())
              AND (DATE_FORMAT(p.date, '%Y-%m') <> DATE_FORMAT(b.departure_date, '%Y-%m')
                   OR (br.id IS NOT NULL AND DATE_FORMAT(p.date, '%Y-%m') <> DATE_FORMAT(COALESCE(DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, br.NumOfDays) DAY), br.departure_date), '%Y-%m'))))
       OR (COALESCE(p_option, 1) = 2 AND (
            b.departure_date BETWEEN COALESCE(p_from_date, CURRENT_DATE()) AND COALESCE(p_to_date, CURRENT_DATE())
            OR (br.id IS NOT NULL AND COALESCE(DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, br.NumOfDays) DAY), br.departure_date) BETWEEN COALESCE(p_from_date, CURRENT_DATE()) AND COALESCE(p_to_date, CURRENT_DATE()))
       ))
SQL,
                ],
                [
                    <<<'SQL'
        CASE WHEN p_order_by = 'DESC' AND p_sort_by = 'Amount' THEN (CASE WHEN COALESCE(p_option, 1) = 5 THEN COALESCE(s.amount, 0) ELSE COALESCE(p.amount, 0) END) END DESC,
        CASE WHEN p_order_by <> 'DESC' AND p_sort_by = 'Amount' THEN (CASE WHEN COALESCE(p_option, 1) = 5 THEN COALESCE(s.amount, 0) ELSE COALESCE(p.amount, 0) END) END ASC,
SQL,
                    <<<'SQL'
        CASE WHEN p_order_by = 'DESC' AND p_sort_by = 'Amount' THEN COALESCE(p.amount, 0) END DESC,
        CASE WHEN p_order_by <> 'DESC' AND p_sort_by = 'Amount' THEN COALESCE(p.amount, 0) END ASC,
SQL,
                ],
            ],
            'rpt_sales_invoices' => [
                [
                    "            COALESCE(bh.payment_id, bh.legacy_payment_id, '') AS PaymentID,",
                    "            COALESCE(NULLIF(TRIM(bh.payment_code), ''), CAST(bh.payment_id AS CHAR), CAST(bh.legacy_payment_id AS CHAR), '') AS PaymentID,",
                ],
                [$oldSplitAndVatBlock, $newSplitAndVatBlock],
                [$oldInvoicePaymentBlock, $newInvoicePaymentBlock],
            ],
        ];
    }

    private function hkByProductPatches(): array
    {
        return [
            [
                "        MIN(d.Product) AS Product, MIN(d.MaProduct) AS MaProduct, MIN(d.ProductGroupId) AS ProductTypeId, COALESCE(MIN(c.name), CAST(MIN(d.ProductGroupId) AS CHAR), '') AS ProductType,\n        MIN(h.Currency) AS Currency, SUM(d.Quantity) AS Quantity, AVG(d.TotalAmount / NULLIF(d.Quantity, 0)) AS Rate,\n        SUM(d.Quantity * d.Rate) AS Amount,\n        AVG(d.Rate) AS StandardRate,\n        SUM(d.TotalAmount) AS Total, SUM(d.DiscountAmount) AS DiscountAmount",
                "        MIN(d.Product) AS Product, MIN(d.MaProduct) AS MaProduct, COALESCE(MIN(d.ProductGroupId), 0) AS ProductTypeId, COALESCE(MIN(c.name), NULLIF(CAST(MIN(d.ProductGroupId) AS CHAR), ''), 'Khác') AS ProductType,\n        MIN(h.Currency) AS Currency, SUM(d.Quantity) AS Quantity, COALESCE(AVG(COALESCE(d.TotalAmount, d.Quantity * d.Rate) / NULLIF(d.Quantity, 0)), 0) AS Rate,\n        SUM(d.Quantity * d.Rate) AS Amount,\n        AVG(d.Rate) AS StandardRate,\n        SUM(COALESCE(d.TotalAmount, d.Quantity * d.Rate - COALESCE(d.DiscountAmount, 0), 0)) AS Total, SUM(COALESCE(d.DiscountAmount, 0)) AS DiscountAmount",
            ],
        ];
    }
};
