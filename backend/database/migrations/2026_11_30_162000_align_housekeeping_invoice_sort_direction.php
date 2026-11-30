<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const PROCEDURES = [
        'rpt_laundry_invoices' => 'LA',
        'rpt_breakage_invoices' => 'BR',
        'rpt_minibar_invoices' => 'MB',
    ];

    public function up(): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql') {
            return;
        }
        foreach (self::PROCEDURES as $name => $outlet) {
            $db->unprepared('DROP PROCEDURE IF EXISTS `'.$name.'`');
            $db->unprepared($this->procedureSql($name));
        }
    }

    public function procedureSql(string $name): string
    {
        if (! isset(self::PROCEDURES[$name])) {
            throw new InvalidArgumentException('Only the three normal Housekeeping invoice procedures are supported.');
        }
        // sp_125 (Army/Navy/DTX): the ASC UI value intentionally sorts descending.
        // Preserve the existing read contract; change only the six sort directions.
        $sql = <<<'SQL'
CREATE PROCEDURE `__PROCEDURE__`(
    IN p_from_date DATE, IN p_to_date DATE, IN p_shift VARCHAR(20),
    IN p_department VARCHAR(50), IN p_user VARCHAR(50), IN p_view_type VARCHAR(20),
    IN p_order_by VARCHAR(30), IN p_order_type VARCHAR(4), IN p_show_details TINYINT
)
READS SQL DATA
BEGIN
    WITH product_lines AS (
        SELECT d.BillId, TRIM(d.Product) AS Product, SUM(d.Quantity) AS Quantity, SUM(d.TotalAmount) AS TotalAmount
        FROM housekeeping_service_bill_details d
        WHERE d.Deleted = 0
        GROUP BY d.BillId, TRIM(d.Product)
    ), product_rollup AS (
        SELECT BillId,
            GROUP_CONCAT(CONCAT('* ', Product, ' - ', CAST(Quantity AS CHAR)) ORDER BY Product SEPARATOR '') AS Product,
            CONCAT('[', GROUP_CONCAT(JSON_OBJECT('Product', Product, 'Quantity', Quantity, 'TotalAmount', TotalAmount) ORDER BY Product SEPARATOR ','), ']') AS ProductItems
        FROM product_lines
        WHERE NULLIF(Product, '') IS NOT NULL
        GROUP BY BillId
    ), payment_ranked AS (
        SELECT p.payment_id, p.payment_method_id AS PaymentMethod,
            ROW_NUMBER() OVER (PARTITION BY p.payment_id ORDER BY COALESCE(p.legacy_id, p.id), p.id) AS PaymentRank
        FROM payments p
        WHERE p.payment_id IS NOT NULL
    ), payment_rollup AS (
        SELECT payment_id, PaymentMethod FROM payment_ranked WHERE PaymentRank = 1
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
            COALESCE(NULLIF(sb.Guest, ''), NULLIF(TRIM(CONCAT_WS(' ', NULLIF(g.title, ''), g.full_name)), ''), NULLIF(h.GuestId, '')) AS Guest,
            sb.DescriptionServive, COALESCE(pr.Product, '') AS Product,
            h.BillOriginalAmount AS TotalAmount, h.BillDiscountAmount AS DiscountAmount,
            COALESCE(h.BillTotalAmount, h.BillAmount) AS NetAmount, sb.PaymentId AS PaymentID,
            h.BillNote, COALESCE(sb.Username, h.BillUsername) AS Username, COALESCE(sb.Ca, CAST(h.BillShift AS CHAR)) AS Ca,
            COALESCE(pay.PaymentMethod, '') AS HTTT,
            DATE_FORMAT(CASE WHEN UPPER(COALESCE(NULLIF(p_view_type, ''), 'ALL')) = 'FREE' THEN h.Date ELSE sb.Date END, '%d/%m/%Y') AS DateGroup,
            CASE WHEN pay.PaymentMethod = 'CL' THEN 'Free' WHEN sb.Edit = 1 THEN 'Correct' ELSE 'Post' END AS Status,
            COALESCE(pr.ProductItems, JSON_ARRAY()) AS ProductItems,
            SUM(h.BillOriginalAmount) OVER () AS ReportTotalAmount,
            SUM(h.BillDiscountAmount) OVER () AS ReportDiscountAmount,
            SUM(COALESCE(h.BillTotalAmount, h.BillAmount)) OVER () AS ReportNetAmount
        FROM housekeeping_service_bills h
        JOIN service_bills sb ON sb.Ma = h.BillServiceId
        LEFT JOIN product_rollup pr ON pr.BillId = h.Ma
        LEFT JOIN payment_rollup pay ON pay.payment_id = sb.PaymentId
        LEFT JOIN guests g ON g.id = h.GuestId
        WHERE sb.Date >= p_from_date
          AND sb.Date < DATE_ADD(p_to_date, INTERVAL 1 DAY)
          AND sb.Outlet LIKE CONCAT('%', '__OUTLET__', '%')
          AND sb.Status <> 4
          AND (p_shift IS NULL OR p_shift = '' OR sb.Ca LIKE CONCAT('%', p_shift, '%'))
          AND (p_department IS NULL OR p_department = '' OR sb.DepartmentId LIKE CONCAT('%', p_department, '%'))
          AND (p_user IS NULL OR p_user = '' OR sb.Username LIKE CONCAT('%', p_user, '%'))
          AND (
              UPPER(COALESCE(NULLIF(p_view_type, ''), 'ALL')) = 'ALL'
              OR (UPPER(p_view_type) = 'POST' AND sb.Edit = 0 AND COALESCE(pay.PaymentMethod, '') <> 'CL')
              OR (UPPER(p_view_type) = 'CORRECT' AND sb.Edit = 1 AND h.BillEdit = 1)
              OR (UPPER(p_view_type) = 'FREE' AND pay.PaymentMethod = 'CL')
          )
    )
    SELECT STT, BookingId, Room, Guest, DescriptionServive, Product, TotalAmount, DiscountAmount, NetAmount,
           PaymentID, BillNote, Username, Ca, HTTT, DateGroup, Status, ProductItems,
           ReportTotalAmount, ReportDiscountAmount, ReportNetAmount
    FROM report_rows
    ORDER BY STT;
END
SQL;
        return str_replace(['__PROCEDURE__', '__OUTLET__'], [$name, self::PROCEDURES[$name]], $sql);
    }

    public function down(): void
    {
        // Restore reviewed pre-deployment procedure definitions for a targeted rollback.
    }
};
