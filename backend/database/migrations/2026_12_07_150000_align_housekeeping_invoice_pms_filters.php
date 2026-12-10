<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    private const PROCEDURES = [
        'rpt_laundry_invoices',
        'rpt_breakage_invoices',
        'rpt_minibar_invoices',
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
        return array_fill_keys(self::PROCEDURES, [
            [
                <<<'SQL'
    ), report_rows AS (
        SELECT
            ROW_NUMBER() OVER (ORDER BY
                CASE WHEN UPPER(COALESCE(p_order_by, 'MA')) = 'ROOM' AND UPPER(COALESCE(p_order_type, 'ASC')) = 'ASC' THEN h.RoomNo END DESC,
                CASE WHEN UPPER(COALESCE(p_order_by, 'MA')) = 'ROOM' AND UPPER(COALESCE(p_order_type, 'ASC')) = 'DESC' THEN h.RoomNo END ASC,
                CASE WHEN UPPER(COALESCE(p_order_by, 'MA')) = 'DATE' AND UPPER(COALESCE(p_order_type, 'ASC')) = 'ASC' THEN sb.Date END DESC,
                CASE WHEN UPPER(COALESCE(p_order_by, 'MA')) = 'DATE' AND UPPER(COALESCE(p_order_type, 'ASC')) = 'DESC' THEN sb.Date END ASC,
                CASE WHEN UPPER(COALESCE(p_order_type, 'ASC')) = 'ASC' THEN sb.Ma END DESC,
                CASE WHEN UPPER(COALESCE(p_order_type, 'ASC')) = 'DESC' THEN sb.Ma END ASC
            ) AS STT,
            COALESCE(h.BookingId, sb.RegisterID2, sb.RegisterId1) AS BookingId,
            CASE
                WHEN UPPER(COALESCE(NULLIF(p_view_type, ''), 'ALL')) = 'FREE' THEN COALESCE(h.NumOfRoom, h.RoomNo)
                WHEN sb.RegisterID2 IS NULL AND sb.RentalRoomId2 IS NOT NULL THEN h.RoomNo
                ELSE ''
            END AS Room,
SQL,
                <<<'SQL'
    ), bill_rows AS (
        SELECT
            sb.Ma AS SortBillId, sb.Date AS SortDate,
            COALESCE(NULLIF(h.BookingId, 0), NULLIF(sb.RegisterId1, 0), sb.RegisterID2) AS BookingId,
            COALESCE(NULLIF(h.RoomNo, ''), NULLIF(h.NumOfRoom, ''), '') AS Room,
SQL,
            ],
            [
                <<<'SQL'
            CASE WHEN pay.PaymentMethod = 'CL' THEN 'Free' WHEN sb.Edit = 1 THEN 'Correct' ELSE 'Post' END AS Status,
            COALESCE(pr.ProductItems, JSON_ARRAY()) AS ProductItems,
            SUM(h.BillOriginalAmount) OVER () AS ReportTotalAmount,
            SUM(h.BillDiscountAmount) OVER () AS ReportDiscountAmount,
            SUM(COALESCE(h.BillTotalAmount, h.BillAmount)) OVER () AS ReportNetAmount
SQL,
                <<<'SQL'
            CASE
                WHEN sb.Edit = 1 AND h.BillEdit = 1 THEN 'Correct'
                WHEN COALESCE(sb.Edit, 0) <> 0 OR COALESCE(h.BillEdit, 0) <> 0 THEN NULL
                WHEN pay.PaymentMethod = 'CL' OR (
                    sb.PaymentId IS NULL AND h.Status = 1 AND sb.Status = 1
                    AND h.BillOriginalAmount > 0
                    AND h.BillDiscountAmount >= h.BillOriginalAmount
                    AND COALESCE(h.BillTotalAmount, h.BillAmount) = 0
                ) THEN 'Free'
                ELSE 'Post'
            END AS Status,
            COALESCE(pr.ProductItems, JSON_ARRAY()) AS ProductItems
SQL,
            ],
            [
                <<<'SQL'
          AND (
              UPPER(COALESCE(NULLIF(p_view_type, ''), 'ALL')) = 'ALL'
              OR (UPPER(p_view_type) = 'POST' AND sb.Edit = 0 AND COALESCE(pay.PaymentMethod, '') <> 'CL')
              OR (UPPER(p_view_type) = 'CORRECT' AND sb.Edit = 1 AND h.BillEdit = 1)
              OR (UPPER(p_view_type) = 'FREE' AND pay.PaymentMethod = 'CL')
          )
    )
SQL,
                <<<'SQL'
    ), report_rows AS (
        SELECT
            ROW_NUMBER() OVER (ORDER BY
                CASE WHEN UPPER(COALESCE(p_order_by, 'MA')) = 'ROOM' AND UPPER(COALESCE(p_order_type, 'ASC')) = 'ASC' THEN Room END DESC,
                CASE WHEN UPPER(COALESCE(p_order_by, 'MA')) = 'ROOM' AND UPPER(COALESCE(p_order_type, 'ASC')) = 'DESC' THEN Room END ASC,
                CASE WHEN UPPER(COALESCE(p_order_by, 'MA')) = 'DATE' AND UPPER(COALESCE(p_order_type, 'ASC')) = 'ASC' THEN SortDate END DESC,
                CASE WHEN UPPER(COALESCE(p_order_by, 'MA')) = 'DATE' AND UPPER(COALESCE(p_order_type, 'ASC')) = 'DESC' THEN SortDate END ASC,
                CASE WHEN UPPER(COALESCE(p_order_type, 'ASC')) = 'ASC' THEN SortBillId END DESC,
                CASE WHEN UPPER(COALESCE(p_order_type, 'ASC')) = 'DESC' THEN SortBillId END ASC
            ) AS STT,
            bill_rows.*,
            SUM(TotalAmount) OVER () AS ReportTotalAmount,
            SUM(DiscountAmount) OVER () AS ReportDiscountAmount,
            SUM(NetAmount) OVER () AS ReportNetAmount
        FROM bill_rows
        WHERE (UPPER(COALESCE(NULLIF(p_view_type, ''), 'ALL')) = 'ALL' AND Status IN ('Post', 'Free'))
           OR UPPER(p_view_type) = UPPER(Status)
    )
SQL,
            ],
        ]);
    }
};
