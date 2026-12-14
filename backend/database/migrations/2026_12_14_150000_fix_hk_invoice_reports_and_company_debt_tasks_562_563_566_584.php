<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $conn = Schema::getConnection();

        if ($conn->getDriverName() === 'mysql') {
            $this->rebuildHousekeepingInvoiceProcedures($conn);
            $this->rebuildCompanyDebtProcedure($conn);
        }

        if (Schema::hasTable('report_definitions') && Schema::hasTable('templates')) {
            $this->updateHousekeepingUiSchemas($conn);
            $this->updateProductReportTemplates($conn);
            $this->updateCompanyDebtTemplates($conn);
        }
    }

    public function down(): void
    {
        // Forward-only alignment migration; prior state is preserved in git history.
    }

    private function rebuildHousekeepingInvoiceProcedures($conn): void
    {
        $outlets = [
            ['MB', 'rpt_minibar_invoices', 'rpt_minibar_invoices_by_product', 'rpt_minibar_free_invoices'],
            ['LA', 'rpt_laundry_invoices', 'rpt_laundry_invoices_by_product', 'rpt_laundry_free_invoices'],
            ['BR', 'rpt_breakage_invoices', 'rpt_breakage_invoices_by_product', 'rpt_breakage_free_invoices'],
        ];

        foreach ($outlets as [$outlet, $detailProc, $productProc, $freeProc]) {
            $conn->unprepared("DROP PROCEDURE IF EXISTS `{$detailProc}`");
            $conn->unprepared($this->buildDetailProcedureSql($outlet, $detailProc));

            $conn->unprepared("DROP PROCEDURE IF EXISTS `{$productProc}`");
            $conn->unprepared($this->buildProductProcedureSql($outlet, $productProc));

            $conn->unprepared("DROP PROCEDURE IF EXISTS `{$freeProc}`");
            $conn->unprepared($this->buildFreeProcedureSql($outlet, $freeProc));
        }
    }

    private function transferChainCte(string $outlet): string
    {
        return <<<SQL
    WITH RECURSIVE sb_chain AS (
        SELECT
            h.Ma AS BillMa,
            sb0.Ma AS OriginMa,
            sb0.Ma AS CurrentMa,
            sb0.Status AS CurrentStatus,
            sb0.Edit AS CurrentEdit,
            sb0.ServiceId AS CurrentServiceId,
            sb0.RentalRoomId2 AS CurrentRentalRoomId2,
            sb0.Amount AS CurrentAmount,
            0 AS Depth
        FROM housekeeping_service_bills h
        JOIN service_bills sb0 ON sb0.Ma = h.BillServiceId
        WHERE h.Outlet = '{$outlet}' OR sb0.Outlet LIKE CONCAT('%', '{$outlet}', '%')

        UNION ALL

        SELECT
            c.BillMa,
            c.OriginMa,
            sb_next.Ma AS CurrentMa,
            sb_next.Status AS CurrentStatus,
            sb_next.Edit AS CurrentEdit,
            sb_next.ServiceId AS CurrentServiceId,
            sb_next.RentalRoomId2 AS CurrentRentalRoomId2,
            sb_next.Amount AS CurrentAmount,
            c.Depth + 1 AS Depth
        FROM sb_chain c
        JOIN service_bills sb_neg
            ON c.CurrentStatus = 4
           AND c.Depth < 10
           AND sb_neg.Status = 4
           AND sb_neg.Edit = 1
           AND sb_neg.ServiceId = c.CurrentServiceId
           AND COALESCE(sb_neg.RentalRoomId2, 0) = COALESCE(c.CurrentRentalRoomId2, 0)
           AND sb_neg.Amount = -ABS(c.CurrentAmount)
           AND sb_neg.Pack1 REGEXP '^[0-9]+$'
           AND sb_neg.Ma > c.CurrentMa
           AND CAST(sb_neg.Pack1 AS UNSIGNED) <> c.CurrentMa
        JOIN service_bills sb_next
            ON sb_next.Ma = CAST(sb_neg.Pack1 AS UNSIGNED)
           AND sb_next.Amount >= 0
    ),
    sb_resolved AS (
        SELECT BillMa, OriginMa, CurrentMa AS ActiveMa
        FROM (
            SELECT *, ROW_NUMBER() OVER (PARTITION BY BillMa ORDER BY Depth DESC) AS rn
            FROM sb_chain
        ) ranked_chain
        WHERE rn = 1
    )
SQL;
    }

    private function isFreeConditionSql(string $sbAlias): string
    {
        return <<<SQL
(
    COALESCE(h.FOCType, 0) <> 0
    OR pay.PaymentMethod = 'CL'
    OR COALESCE(pay.IsFreeMethod, 0) = 1
    OR (
        COALESCE(h.BillEdit, 0) = 0
        AND COALESCE({$sbAlias}.Edit, 0) = 0
        AND COALESCE({$sbAlias}.Status, 1) <> 4
        AND h.Status <> 4
        AND h.BillOriginalAmount > 0
        AND (COALESCE(h.BillDiscount, 0) >= 100 OR COALESCE(h.BillDiscountAmount, 0) >= h.BillOriginalAmount)
        AND COALESCE(h.BillTotalAmount, h.BillAmount, 0) <= 0
    )
)
SQL;
    }

    private function paymentRollupCte(): string
    {
        return <<<SQL
    payment_ranked AS (
        SELECT
            p.payment_id,
            p.payment_method_id AS PaymentMethod,
            COALESCE(pm.is_free, 0) AS IsFreeMethod,
            ROW_NUMBER() OVER (PARTITION BY p.payment_id ORDER BY COALESCE(p.legacy_id, p.id), p.id) AS PaymentRank
        FROM payments p
        LEFT JOIN payment_methods pm ON pm.code = p.payment_method_id
        WHERE p.payment_id IS NOT NULL
    ),
    payment_rollup AS (
        SELECT payment_id, PaymentMethod, IsFreeMethod
        FROM payment_ranked
        WHERE PaymentRank = 1
    )
SQL;
    }

    private function buildDetailProcedureSql(string $outlet, string $procName): string
    {
        $chainCte = $this->transferChainCte($outlet);
        $paymentCte = $this->paymentRollupCte();
        $isFreeSql = $this->isFreeConditionSql('sb_active');

        return <<<SQL
CREATE PROCEDURE `{$procName}`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_shift VARCHAR(20),
    IN p_department VARCHAR(50),
    IN p_user VARCHAR(50),
    IN p_view_type VARCHAR(20),
    IN p_order_by VARCHAR(30),
    IN p_order_type VARCHAR(4),
    IN p_show_details TINYINT
)
READS SQL DATA
BEGIN
{$chainCte},
    product_lines AS (
        SELECT
            d.BillId,
            TRIM(d.Product) AS Product,
            SUM(d.Quantity) AS Quantity,
            SUM(d.TotalAmount) AS TotalAmount
        FROM housekeeping_service_bill_details d
        JOIN housekeeping_service_bills h2 ON h2.Ma = d.BillId
        WHERE d.Deleted IN (0, 2)
           OR (h2.BillEdit = 1 AND d.Deleted = 1)
        GROUP BY d.BillId, TRIM(d.Product)
    ),
    product_rollup AS (
        SELECT
            BillId,
            GROUP_CONCAT(CONCAT('* ', Product, ' - ', CAST(Quantity AS CHAR)) ORDER BY Product SEPARATOR '') AS Product,
            CONCAT('[', GROUP_CONCAT(JSON_OBJECT('Product', Product, 'Quantity', Quantity, 'TotalAmount', TotalAmount) ORDER BY Product SEPARATOR ','), ']') AS ProductItems
        FROM product_lines
        WHERE NULLIF(Product, '') IS NOT NULL
        GROUP BY BillId
    ),
{$paymentCte},
    bill_rows AS (
        SELECT
            sb_origin.Ma AS SortBillId,
            sb_origin.Date AS SortDate,
            CASE
                WHEN COALESCE(NULLIF(h.BookingId, 0), NULLIF(sb_origin.RegisterId1, 0), sb_origin.RegisterID2) IS NOT NULL
                THEN CONCAT(COALESCE(hs.prefix_booking_id, ''), COALESCE(NULLIF(h.BookingId, 0), NULLIF(sb_origin.RegisterId1, 0), sb_origin.RegisterID2))
                ELSE ''
            END AS BookingId,
            COALESCE(NULLIF(h.RoomNo, ''), NULLIF(h.NumOfRoom, ''), br_origin.room_number, '') AS Room,
            COALESCE(NULLIF(sb_origin.Guest, ''), NULLIF(TRIM(CONCAT_WS(' ', NULLIF(g.title, ''), g.full_name)), ''), NULLIF(h.GuestId, '')) AS Guest,
            COALESCE(sb_active.DescriptionServive, sb_origin.DescriptionServive) AS DescriptionServive,
            COALESCE(pr.Product, '') AS Product,
            h.BillOriginalAmount AS TotalAmount,
            h.BillDiscountAmount AS DiscountAmount,
            COALESCE(h.BillTotalAmount, h.BillAmount) AS NetAmount,
            sb_active.PaymentId AS PaymentID,
            h.BillNote,
            COALESCE(sb_active.Username, sb_origin.Username, h.BillUsername) AS Username,
            COALESCE(sb_active.Ca, sb_origin.Ca, CAST(h.BillShift AS CHAR)) AS Ca,
            COALESCE(pay.PaymentMethod, '') AS HTTT,
            DATE_FORMAT(CASE WHEN UPPER(COALESCE(NULLIF(p_view_type, ''), 'ALL')) = 'FREE' THEN h.Date ELSE sb_origin.Date END, '%d/%m/%Y') AS DateGroup,
            CASE
                WHEN sb_active.Edit = 1 AND h.BillEdit = 1 THEN 'Correct'
                WHEN COALESCE(sb_active.Edit, 0) <> 0 OR COALESCE(h.BillEdit, 0) <> 0 OR h.Status = 4 OR sb_active.Status = 4 THEN NULL
                WHEN {$isFreeSql} THEN 'Free'
                ELSE 'Post'
            END AS Status,
            COALESCE(pr.ProductItems, JSON_ARRAY()) AS ProductItems
        FROM housekeeping_service_bills h
        JOIN sb_resolved sr ON sr.BillMa = h.Ma
        JOIN service_bills sb_origin ON sb_origin.Ma = sr.OriginMa
        JOIN service_bills sb_active ON sb_active.Ma = sr.ActiveMa
        LEFT JOIN booking_rooms br_origin ON br_origin.id = COALESCE(NULLIF(sb_origin.RentalRoomId2, 0), sb_origin.RentalRoomId1)
        LEFT JOIN hotel_settings hs ON hs.id = (SELECT MIN(id) FROM hotel_settings)
        LEFT JOIN product_rollup pr ON pr.BillId = h.Ma
        LEFT JOIN payment_rollup pay ON pay.payment_id = sb_active.PaymentId
        LEFT JOIN guests g ON g.id = h.GuestId
        WHERE sb_origin.Date >= p_from_date
          AND sb_origin.Date < DATE_ADD(p_to_date, INTERVAL 1 DAY)
          AND (h.Outlet = '{$outlet}' OR sb_origin.Outlet LIKE CONCAT('%', '{$outlet}', '%'))
          AND sb_active.Status <> 4
          AND (p_shift IS NULL OR p_shift = '' OR COALESCE(sb_active.Ca, sb_origin.Ca, CAST(h.BillShift AS CHAR), '') LIKE CONCAT('%', p_shift, '%'))
          AND (p_department IS NULL OR p_department = '' OR COALESCE(sb_active.DepartmentId, sb_origin.DepartmentId, h.Department, '') LIKE CONCAT('%', p_department, '%'))
          AND (p_user IS NULL OR p_user = '' OR COALESCE(sb_active.Username, sb_origin.Username, h.BillUsername, '') LIKE CONCAT('%', p_user, '%'))
    ),
    report_rows AS (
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
    SELECT
        STT, BookingId, Room, Guest, DescriptionServive, Product,
        TotalAmount, DiscountAmount, NetAmount, PaymentID, BillNote,
        Username, Ca, HTTT, DateGroup, Status, ProductItems,
        ReportTotalAmount, ReportDiscountAmount, ReportNetAmount
    FROM report_rows
    ORDER BY STT;
END
SQL;
    }

    private function buildProductProcedureSql(string $outlet, string $procName): string
    {
        $chainCte = $this->transferChainCte($outlet);
        $paymentCte = $this->paymentRollupCte();
        $isFreeSql = $this->isFreeConditionSql('sb_active');

        return <<<SQL
CREATE PROCEDURE `{$procName}`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_shift VARCHAR(20),
    IN p_department VARCHAR(50),
    IN p_user VARCHAR(50),
    IN p_freeitem TINYINT,
    IN p_group_by_date TINYINT
)
READS SQL DATA
BEGIN
{$chainCte},
{$paymentCte}
    SELECT
        ROW_NUMBER() OVER (ORDER BY sub.DateGroup, sub.ProductType, sub.Product) AS ID,
        sub.DateGroup,
        sub.ProductType,
        sub.MaProduct,
        sub.Product,
        sub.Currency,
        sub.Quantity,
        sub.Rate,
        sub.Amount,
        sub.StandardRate,
        sub.DiscountAmount,
        sub.Total,
        sub.ProductTypeId
    FROM (
        SELECT
            CASE WHEN COALESCE(p_group_by_date, 0) = 1 THEN DATE_FORMAT(MIN(h.Date), '%d/%m/%Y') ELSE NULL END AS DateGroup,
            COALESCE(MIN(c.name), 'Minibar') AS ProductType,
            MIN(d.MaProduct) AS MaProduct,
            MIN(d.ProductGroupId) AS ProductTypeId,
            MIN(d.Product) AS Product,
            MIN(h.Currency) AS Currency,
            SUM(d.Quantity) AS Quantity,
            AVG(d.TotalAmount / NULLIF(d.Quantity, 0)) AS Rate,
            SUM(d.Quantity * d.Rate) AS Amount,
            AVG(d.Rate) AS StandardRate,
            SUM(d.DiscountAmount) AS DiscountAmount,
            SUM(d.TotalAmount) AS Total
        FROM housekeeping_service_bill_details d
        JOIN housekeeping_service_bills h ON h.Ma = d.BillId
        LEFT JOIN sb_resolved sr ON sr.BillMa = h.Ma
        LEFT JOIN service_bills sb_origin ON sb_origin.Ma = sr.OriginMa
        LEFT JOIN service_bills sb_active ON sb_active.Ma = sr.ActiveMa
        LEFT JOIN payment_rollup pay ON pay.payment_id = sb_active.PaymentId
        LEFT JOIN product_categories c ON c.id = d.ProductGroupId
        WHERE h.Outlet = '{$outlet}'
          AND h.Date >= p_from_date
          AND h.Date < DATE_ADD(p_to_date, INTERVAL 1 DAY)
          AND h.Status <> 4
          AND (sb_active.Ma IS NULL OR sb_active.Status <> 4)
          AND COALESCE(h.BillEdit, 0) = 0
          AND (sb_active.Ma IS NULL OR COALESCE(sb_active.Edit, 0) = 0)
          AND d.Deleted IN (0, 2)
          AND (p_user IS NULL OR p_user = '' OR h.BillUsername COLLATE utf8mb4_unicode_ci LIKE CONCAT('%', p_user, '%'))
          AND (p_shift IS NULL OR p_shift = '' OR CAST(h.BillShift AS CHAR) COLLATE utf8mb4_unicode_ci LIKE CONCAT('%', p_shift, '%'))
          AND (p_department IS NULL OR p_department = '' OR h.Department COLLATE utf8mb4_unicode_ci LIKE CONCAT('%', p_department, '%'))
          AND COALESCE(p_freeitem, 0) = CASE WHEN {$isFreeSql} THEN 1 ELSE 0 END
        GROUP BY
            CASE WHEN COALESCE(p_group_by_date, 0) = 1 THEN DATE(h.Date) ELSE NULL END,
            COALESCE(c.name, 'Minibar'),
            d.MaProduct,
            d.Product,
            d.ProductGroupId
        HAVING SUM(d.Quantity) > 0
    ) sub
    ORDER BY sub.DateGroup, sub.ProductType, sub.Product;
END
SQL;
    }

    private function buildFreeProcedureSql(string $outlet, string $procName): string
    {
        $chainCte = $this->transferChainCte($outlet);
        $paymentCte = $this->paymentRollupCte();
        $isFreeSql = $this->isFreeConditionSql('sb_active');

        return <<<SQL
CREATE PROCEDURE `{$procName}`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_user VARCHAR(50),
    IN p_order_by VARCHAR(30),
    IN p_order_type VARCHAR(4),
    IN p_show_details TINYINT
)
READS SQL DATA
BEGIN
{$chainCte},
    product_lines AS (
        SELECT
            d.BillId,
            TRIM(d.Product) AS Product,
            SUM(d.Quantity) AS Quantity,
            SUM(d.TotalAmount) AS TotalAmount
        FROM housekeeping_service_bill_details d
        WHERE d.Deleted IN (0, 2)
        GROUP BY d.BillId, TRIM(d.Product)
    ),
    product_rollup AS (
        SELECT
            BillId,
            GROUP_CONCAT(CONCAT('* ', Product, ' - ', CAST(Quantity AS CHAR)) ORDER BY Product SEPARATOR '') AS Product,
            CONCAT('[', GROUP_CONCAT(JSON_OBJECT('Product', Product, 'Quantity', Quantity, 'TotalAmount', TotalAmount) ORDER BY Product SEPARATOR ','), ']') AS ProductItems
        FROM product_lines
        WHERE NULLIF(Product, '') IS NOT NULL
        GROUP BY BillId
    ),
{$paymentCte},
    report_rows AS (
        SELECT
            ROW_NUMBER() OVER (ORDER BY
                CASE WHEN UPPER(COALESCE(p_order_type, 'ASC')) = 'ASC' THEN h.Ma END ASC,
                CASE WHEN UPPER(COALESCE(p_order_type, 'ASC')) = 'DESC' THEN h.Ma END DESC
            ) AS STT,
            CASE
                WHEN COALESCE(NULLIF(h.BookingId, 0), NULLIF(sb_origin.RegisterId1, 0), sb_origin.RegisterID2) IS NOT NULL
                THEN CONCAT(COALESCE(hs.prefix_booking_id, ''), COALESCE(NULLIF(h.BookingId, 0), NULLIF(sb_origin.RegisterId1, 0), sb_origin.RegisterID2))
                ELSE ''
            END AS BookingId,
            COALESCE(NULLIF(h.RoomNo, ''), NULLIF(h.NumOfRoom, ''), br_origin.room_number, '') AS Room,
            COALESCE(NULLIF(sb_origin.Guest, ''), NULLIF(TRIM(CONCAT_WS(' ', NULLIF(g.title, ''), g.full_name)), ''), NULLIF(h.GuestId, '')) AS Guest,
            COALESCE(sb_active.DescriptionServive, sb_origin.DescriptionServive) AS DescriptionServive,
            COALESCE(pr.Product, '') AS Product,
            h.BillOriginalAmount AS TotalAmount,
            h.BillDiscountAmount AS DiscountAmount,
            COALESCE(h.BillTotalAmount, h.BillAmount) AS NetAmount,
            sb_active.PaymentId AS PaymentID,
            h.BillNote,
            COALESCE(sb_active.Username, sb_origin.Username, h.BillUsername) AS Username,
            COALESCE(sb_active.Ca, sb_origin.Ca, CAST(h.BillShift AS CHAR)) AS Ca,
            COALESCE(pay.PaymentMethod, '') AS HTTT,
            DATE_FORMAT(h.Date, '%d/%m/%Y') AS DateGroup,
            'Free' AS Status,
            COALESCE(pr.ProductItems, JSON_ARRAY()) AS ProductItems,
            SUM(h.BillOriginalAmount) OVER () AS ReportTotalAmount,
            SUM(h.BillDiscountAmount) OVER () AS ReportDiscountAmount,
            SUM(COALESCE(h.BillTotalAmount, h.BillAmount)) OVER () AS ReportNetAmount
        FROM housekeeping_service_bills h
        LEFT JOIN sb_resolved sr ON sr.BillMa = h.Ma
        LEFT JOIN service_bills sb_origin ON sb_origin.Ma = sr.OriginMa
        LEFT JOIN service_bills sb_active ON sb_active.Ma = sr.ActiveMa
        LEFT JOIN booking_rooms br_origin ON br_origin.id = COALESCE(NULLIF(sb_origin.RentalRoomId2, 0), sb_origin.RentalRoomId1)
        LEFT JOIN hotel_settings hs ON hs.id = (SELECT MIN(id) FROM hotel_settings)
        LEFT JOIN product_rollup pr ON pr.BillId = h.Ma
        LEFT JOIN payment_rollup pay ON pay.payment_id = sb_active.PaymentId
        LEFT JOIN guests g ON g.id = h.GuestId
        WHERE h.Date >= p_from_date
          AND h.Date < DATE_ADD(p_to_date, INTERVAL 1 DAY)
          AND h.Outlet = '{$outlet}'
          AND COALESCE(h.BillEdit, 0) = 0
          AND h.Status <> 4
          AND (sb_active.Ma IS NULL OR (COALESCE(sb_active.Edit, 0) = 0 AND COALESCE(sb_active.Status, 1) <> 4))
          AND {$isFreeSql}
          AND (p_user IS NULL OR p_user = '' OR COALESCE(sb_active.Username, sb_origin.Username, h.BillUsername, '') LIKE CONCAT('%', p_user, '%'))
    )
    SELECT
        STT, BookingId, Room, Guest, DescriptionServive, Product,
        TotalAmount, DiscountAmount, NetAmount, PaymentID, BillNote,
        Username, Ca, HTTT, DateGroup, Status, ProductItems,
        ReportTotalAmount, ReportDiscountAmount, ReportNetAmount
    FROM report_rows
    ORDER BY STT;
END
SQL;
    }

    private function rebuildCompanyDebtProcedure($conn): void
    {
        $conn->unprepared('DROP PROCEDURE IF EXISTS `rpt_company_debt_legacy_dtx_v2`');
        $conn->unprepared(<<<'SQL'
CREATE PROCEDURE `rpt_company_debt_legacy_dtx_v2`(
    IN p_from_date DATETIME,
    IN p_to_date DATETIME,
    IN p_company_id BIGINT,
    IN p_debt_status VARCHAR(20),
    IN p_all TINYINT,
    IN p_group_by_date TINYINT,
    IN p_show_settlements TINYINT
)
READS SQL DATA
BEGIN
    WITH payment_settlements AS (
        SELECT p2.id AS payment_id, SUM(s2.amount) AS PaidAmount
        FROM payments AS p2
        INNER JOIN payment_debt_settlements AS s2
            ON (s2.payment_id = p2.id OR (s2.payment_id IS NULL AND s2.legacy_payment_table_id = p2.legacy_id))
           AND s2.edit_flag = 0
        GROUP BY p2.id
    ), source_rows AS (
        SELECT DISTINCT
            CONCAT(COALESCE(hs.prefix_booking_id, ''), COALESCE(si.legacy_booking_id, si.booking_id, p.booking_id, '')) AS BookingId,
            COALESCE(NULLIF(si.room, ''), br.room_number, '') AS Room,
            p.company_id AS CompanyId,
            c.name AS CompanyName,
            DATE_FORMAT(COALESCE(br.arrival_date, b.arrival_date), '%d/%m/%Y') AS ArrivalDate,
            DATE_FORMAT(COALESCE(br.departure_date, DATE_ADD(b.arrival_date, INTERVAL b.num_of_days DAY)), '%d/%m/%Y') AS DepartureDate,
            COALESCE(p.description, '') AS Description,
            COALESCE(NULLIF(p.amount, 0), NULLIF(p.legacy_payment_total_amount0, 0), si.amount) AS TotalAmount,
            DATE_FORMAT(si.invoice_date, '%d/%m/%Y') AS `Date`,
            CASE WHEN COALESCE(p_group_by_date, 1) = 1 THEN DATE_FORMAT(si.invoice_date, '%d/%m/%Y') ELSE '' END AS DateGroup,
            COALESCE(si.username, '') AS Username,
            CASE WHEN COALESCE(NULLIF(p.amount, 0), NULLIF(p.legacy_payment_total_amount0, 0), si.amount) - COALESCE(settlements.PaidAmount, 0) <= 0 THEN '☑' ELSE '' END AS PaidMarker,
            c.legacy_re_credit_limit AS MaxDebt,
            c.legacy_re_credit_limit AS ReCreditLimit,
            si.outlet AS Outlet,
            p.legacy_payment_total_amount0 AS AC,
            COALESCE(settlements.PaidAmount, 0) AS PaidAmount,
            COALESCE(NULLIF(p.amount, 0), NULLIF(p.legacy_payment_total_amount0, 0), si.amount) - COALESCE(settlements.PaidAmount, 0) AS RemainingAmount,
            COALESCE(si.legacy_rental_room_id, CAST(si.booking_room_id AS CHAR), CAST(si.legacy_booking_id AS CHAR), CAST(si.booking_id AS CHAR)) AS RoomId,
            CASE
                WHEN NULLIF(CAST(si.booking_room_id AS CHAR), '') IS NOT NULL
                  OR NULLIF(si.legacy_rental_room_id, '') IS NOT NULL
                THEN COALESCE(NULLIF(CAST(si.booking_room_id AS CHAR), ''), NULLIF(si.legacy_rental_room_id, ''), '')
                ELSE ''
            END AS CheckoutRoomId,
            COALESCE(p.guest_display, '') AS Guest,
            p.legacy_pack5 AS Pack5,
            COALESCE(p.legacy_id, p.id) AS PaymentId,
            b.status AS StatusBooking,
            b.id AS Ma,
            CASE WHEN br.status = 2 THEN 2 ELSE NULL END AS StatusRoom,
            CASE WHEN COALESCE(p_show_settlements, 0) = 1 THEN (
                SELECT CONCAT('[', GROUP_CONCAT(JSON_OBJECT(
                    'BookingId', CONCAT(COALESCE(hs.prefix_booking_id, ''), COALESCE(si.legacy_booking_id, si.booking_id, p.booking_id, '')),
                    'CompanyName', c.name,
                    'PaymentId', COALESCE(p.legacy_id, p.id),
                    'SettlementId', COALESCE(s.legacy_id, s.id),
                    'Date', DATE_FORMAT(s.payment_date, '%d/%m/%Y'),
                    'PaymentMethod', COALESCE(NULLIF(settlement_methods.name, ''), s.payment_method_id, ''),
                    'Reference', s.description,
                    'Amount', s.amount,
                    'Username', COALESCE(s.created_by, ''),
                    'Status', 'valid'
                ) ORDER BY s.payment_date, COALESCE(s.legacy_id, s.id) SEPARATOR ','), ']')
                FROM payment_debt_settlements AS s
                LEFT JOIN payment_methods AS settlement_methods ON settlement_methods.code = s.payment_method_id
                WHERE (s.payment_id = p.id OR (s.payment_id IS NULL AND s.legacy_payment_table_id = p.legacy_id))
                  AND s.edit_flag = 0
            ) ELSE NULL END AS SettlementItems,
            si.invoice_date AS SortDate,
            COALESCE(si.legacy_booking_id, si.booking_id, p.booking_id, 0) AS SortBooking,
            COALESCE(p.legacy_id, p.id) AS SortPayment
        FROM sales_invoices AS si
        INNER JOIN payments AS p
            ON (p.invoice_id IS NOT NULL AND p.invoice_id = si.id)
            OR (p.invoice_id IS NULL AND p.payment_id = COALESCE(NULLIF(si.payment_code, ''), CAST(si.legacy_payment_id AS CHAR)))
        INNER JOIN companies AS c ON c.id = p.company_id
        LEFT JOIN booking_rooms AS br ON br.id = COALESCE(si.booking_room_id, p.booking_room_id) AND br.deleted_at IS NULL
        LEFT JOIN bookings AS b ON b.id = COALESCE(si.booking_id, p.booking_id, si.legacy_booking_id, br.booking_id) AND b.deleted_at IS NULL
        LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(id) FROM hotel_settings)
        LEFT JOIN payment_settlements AS settlements ON settlements.payment_id = p.id
        WHERE p.payment_method_id = 'AC'
          AND COALESCE(p.pack2, '') = ''
          AND (UPPER(COALESCE(hs.division, '')) <> 'ARMY' OR COALESCE(p.department_id, '') <> 'FB')
          AND p.edit_flag = 0
          AND (COALESCE(p_all, 0) = 1 OR (si.invoice_date >= p_from_date AND si.invoice_date < CASE WHEN TIME(p_to_date) = '00:00:00' THEN DATE_ADD(p_to_date, INTERVAL 1 DAY) ELSE DATE_ADD(p_to_date, INTERVAL 1 SECOND) END))
          AND (p_company_id IS NULL OR p_company_id = 0 OR p.company_id = p_company_id)
          AND (p_debt_status IS NULL OR p_debt_status = '' OR p_debt_status = 'all'
              OR (p_debt_status = 'unpaid' AND COALESCE(NULLIF(p.amount, 0), NULLIF(p.legacy_payment_total_amount0, 0), si.amount) - COALESCE(settlements.PaidAmount, 0) > 0)
              OR (p_debt_status = 'paid' AND COALESCE(NULLIF(p.amount, 0), NULLIF(p.legacy_payment_total_amount0, 0), si.amount) - COALESCE(settlements.PaidAmount, 0) <= 0))
          AND EXISTS (
              SELECT 1 FROM service_bills AS sb
              WHERE (si.legacy_id IS NOT NULL AND sb.InvoiceId = si.legacy_id)
                 OR (si.legacy_id IS NULL AND sb.InvoiceId = si.id)
          )
    )
    SELECT BookingId, Room, CompanyId, CompanyName, ArrivalDate, DepartureDate, Description,
        TotalAmount, `Date`, DateGroup, Username, PaidMarker, MaxDebt, ReCreditLimit,
        Outlet, AC, PaidAmount, RemainingAmount, RoomId, CheckoutRoomId, Guest, Pack5, PaymentId,
        StatusBooking, Ma, StatusRoom, SettlementItems
    FROM source_rows
    ORDER BY SortDate, CompanyId, SortBooking, Room, SortPayment;
END
SQL);
    }

    private function updateHousekeepingUiSchemas($conn): void
    {
        foreach (['MINIBAR_FREE_INVOICES', 'LAUNDRY_FREE_INVOICES', 'BREAKAGE_FREE_INVOICES'] as $code) {
            $row = $conn->table('report_definitions')->where('code', $code)->first();
            if (! $row) {
                continue;
            }
            $schema = json_decode((string) $row->parameter_ui_schema, true);
            if (! is_array($schema)) {
                continue;
            }
            foreach ($schema as &$item) {
                if (($item['name'] ?? '') === 'p_show_details' && ($item['label'] ?? '') === 'Detail') {
                    $item['label'] = 'Xem chi tiết';
                }
            }
            unset($item);
            $conn->table('report_definitions')->where('id', $row->id)->update([
                'parameter_ui_schema' => json_encode($schema, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);
        }

        foreach (['MINIBAR_INVOICES', 'LAUNDRY_INVOICES', 'BREAKAGE_INVOICES'] as $code) {
            $row = $conn->table('report_definitions')->where('code', $code)->first();
            if (! $row) {
                continue;
            }
            $schema = json_decode((string) $row->parameter_ui_schema, true);
            if (! is_array($schema)) {
                continue;
            }
            foreach ($schema as &$item) {
                if (($item['name'] ?? '') === 'p_view_type') {
                    $item['options'] = [
                        ['value' => 'all', 'label' => 'All'],
                        ['value' => 'post', 'label' => 'Post'],
                        ['value' => 'free', 'label' => 'Free'],
                        ['value' => 'correct', 'label' => 'Correct'],
                    ];
                }
            }
            unset($item);
            $conn->table('report_definitions')->where('id', $row->id)->update([
                'parameter_ui_schema' => json_encode($schema, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);
        }
    }

    private function updateProductReportTemplates($conn): void
    {
        // Fix MINIBAR_INVOICES_BY_PRODUCT CSS/subtotal styling while preserving report-level table classes.
        $minibarTplIds = $conn->table('report_definitions as rd')
            ->join('report_definition_template as rdt', 'rdt.report_definition_id', '=', 'rd.id')
            ->where('rd.code', 'MINIBAR_INVOICES_BY_PRODUCT')
            ->pluck('rdt.template_id');

        foreach ($minibarTplIds as $tplId) {
            $tpl = $conn->table('templates')->where('id', $tplId)->first();
            if (! $tpl) {
                continue;
            }
            $html = (string) ($tpl->content_html ?? '');
            $css = (string) ($tpl->css ?? '');
            $json = json_decode((string) ($tpl->content_json ?? ''), true);

            $html = str_replace(
                [
                    '<tr class="pms-group-custom-row" data-group-level="1">' . "\n" . '        <td colspan="7" style="padding: 6px 8px; border-bottom: 1px solid #e2e8f0; border-right: 1px solid #e2e8f0; ">Tổng tiền</td>' . "\n" . '        <td colspan="1" style="padding: 6px 8px; border-bottom: 1px solid #e2e8f0; border-right: 1px solid #e2e8f0; " data-pms-value-type="number" data-pms-xl-mig="015500">{{group.sum.Total|number}}</td>',
                    '{{row.MaProduct}}',
                ],
                [
                    '<tr class="pms-group-custom-row product-subtotal-row" data-group-level="1">' . "\n" . '        <td colspan="7" class="subtotal-label" style="padding: 6px 8px; border-bottom: 1px solid #e2e8f0; border-right: 1px solid #e2e8f0; font-weight: bold; text-align: right; background-color: #f8fafc">Tổng tiền</td>' . "\n" . '        <td colspan="1" class="subtotal-value" style="padding: 6px 8px; border-bottom: 1px solid #e2e8f0; border-right: 1px solid #e2e8f0; font-weight: bold; text-align: right; background-color: #f8fafc; white-space: nowrap" data-pms-value-type="number" data-pms-xl-mig="015500">{{group.sum.Total|number}}</td>',
                    '{{row.ID}}',
                ],
                $html
            );

            $css = str_replace(
                '.type-group td, .type-group-cell, .pms-group-header td { font-weight: bold; text-align: left; color: #dc2626 !important; background: #fff !important; }',
                ".type-group td, .type-group-cell { font-weight: bold; text-align: left; color: #dc2626 !important; background: #fff !important; }\n.date-group td, .date-group-cell { font-weight: bold; text-align: left; color: #1e293b !important; background: #f1f5f9 !important; }",
                $css
            );

            if (is_array($json)) {
                foreach ($json['detail'][0]['customRows'] ?? [] as &$cr) {
                    if (($cr['id'] ?? '') === 'minibar_product_date_subtotal') {
                        $cr['className'] = 'product-subtotal-row';
                        $cr['cells'] = [
                            ['id' => 'date_subtotal_label', 'type' => 'text', 'content' => 'Tổng tiền', 'colspan' => 7, 'align' => 'right', 'className' => 'subtotal-label', 'style' => ['fontWeight' => 'bold', 'textAlign' => 'right', 'backgroundColor' => '#f8fafc']],
                            ['id' => 'date_subtotal_value', 'type' => 'binding', 'binding' => 'group.sum.Total', 'colspan' => 1, 'format' => 'number', 'align' => 'right', 'className' => 'subtotal-value', 'style' => ['fontWeight' => 'bold', 'textAlign' => 'right', 'backgroundColor' => '#f8fafc', 'whiteSpace' => 'nowrap']],
                        ];
                    }
                }
                unset($cr);
                foreach ($json['detail'][0]['columns'] ?? [] as &$col) {
                    if (($col['value'] ?? '') === 'row.MaProduct') {
                        $col['value'] = 'row.ID';
                    }
                }
                unset($col);
            }

            $conn->table('templates')->where('id', $tplId)->update([
                'content_html' => $html,
                'css' => $css,
                'content_json' => is_array($json) ? json_encode($json, JSON_UNESCAPED_UNICODE) : $tpl->content_json,
                'updated_at' => now(),
            ]);
        }

        // Align Laundry and Breakage by-product ID column with sequential {{row.ID}}.
        $otherProductTplIds = $conn->table('report_definitions as rd')
            ->join('report_definition_template as rdt', 'rdt.report_definition_id', '=', 'rd.id')
            ->whereIn('rd.code', ['LAUNDRY_INVOICES_BY_PRODUCT', 'BREAKAGE_INVOICES_BY_PRODUCT'])
            ->pluck('rdt.template_id');

        foreach ($otherProductTplIds as $tplId) {
            $tpl = $conn->table('templates')->where('id', $tplId)->first();
            if (! $tpl) {
                continue;
            }
            $html = str_replace('{{row.MaProduct}}', '{{row.ID}}', (string) ($tpl->content_html ?? ''));
            $jsonStr = str_replace(
                ['"value":"row.MaProduct"', '"value": "row.MaProduct"', '{{row.MaProduct}}'],
                ['"value":"row.ID"', '"value":"row.ID"', '{{row.ID}}'],
                (string) ($tpl->content_json ?? '')
            );
            $conn->table('templates')->where('id', $tplId)->update([
                'content_html' => $html,
                'content_json' => $jsonStr,
                'updated_at' => now(),
            ]);
        }
    }

    private function updateCompanyDebtTemplates($conn): void
    {
        $tplIds = $conn->table('report_definitions as rd')
            ->join('report_definition_template as rdt', 'rdt.report_definition_id', '=', 'rd.id')
            ->where('rd.code', 'COMPANY_DEBT')
            ->pluck('rdt.template_id');

        $headerHtmlOld = '<tr class="pms-detail-list-row settlement-header-row" data-list-field="SettlementDetails" data-list-mode="header"><td colspan="2">Ngày</td><td colspan="3">Hình thức thanh toán</td><td colspan="2">Ghi chú</td><td colspan="2">Tổng tiền</td><td>NV thanh toán</td></tr>';
        $headerHtmlNew = '<tr class="pms-detail-list-row settlement-header-row" data-list-field="SettlementDetails" data-list-mode="header"><td colspan="2" style="background:#e2e8f0;font-weight:bold;text-align:center;">Ngày</td><td colspan="2" style="background:#e2e8f0;font-weight:bold;text-align:center;">Hình thức thanh toán</td><td colspan="2" style="background:#e2e8f0;font-weight:bold;text-align:center;">Ghi chú</td><td style="background:#e2e8f0;font-weight:bold;text-align:center;">Tổng tiền</td><td colspan="3" style="background:#e2e8f0;font-weight:bold;text-align:center;">NV thanh toán</td></tr>';

        $itemHtmlOldList = [
            '<tr class="pms-detail-list-row settlement-item-row" data-list-field="SettlementDetails"><td colspan="2" data-pms-value-type="string" data-pms-xl-mig="015500">{{item.Date}}</td><td colspan="3" data-pms-value-type="string" data-pms-xl-mig="015500">{{item.PaymentMethod}}</td><td colspan="2" data-pms-value-type="string" data-pms-xl-mig="015500">{{item.Reference}}</td><td colspan="2" class="money" data-pms-value-type="number" data-pms-xl-mig="015500">{{item.Amount|number}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{item.Username}}</td></tr>',
            '<tr class="pms-detail-list-row settlement-item-row" data-list-field="SettlementDetails"><td colspan="2">{{item.Date}}</td><td colspan="3">{{item.PaymentMethod}}</td><td colspan="2">{{item.Reference}}</td><td colspan="2" class="money">{{item.Amount|number}}</td><td>{{item.Username}}</td></tr>',
        ];
        $itemHtmlNew = '<tr class="pms-detail-list-row settlement-item-row" data-list-field="SettlementDetails"><td colspan="2" data-pms-value-type="string" data-pms-xl-mig="015500">{{item.Date}}</td><td colspan="2" data-pms-value-type="string" data-pms-xl-mig="015500">{{item.PaymentMethod}}</td><td colspan="2" data-pms-value-type="string" data-pms-xl-mig="015500">{{item.Reference}}</td><td class="money" data-pms-value-type="number" data-pms-xl-mig="015500">{{item.Amount|number}}</td><td colspan="3" data-pms-value-type="string" data-pms-xl-mig="015500">{{item.Username}}</td></tr>';

        $balanceHtmlOldList = [
            '<tr class="pms-detail-list-row settlement-balance-row" data-list-field="SettlementDetails" data-list-mode="footer"><td colspan="7">Số tiền còn nợ</td><td colspan="3" class="money" data-pms-value-type="number" data-pms-xl-mig="015500">{{row.RemainingAmount|number}}</td></tr>',
            '<tr class="pms-detail-list-row settlement-balance-row" data-list-field="SettlementDetails" data-list-mode="footer"><td colspan="7">Số tiền còn nợ</td><td colspan="3" class="money">{{row.RemainingAmount|number}}</td></tr>',
        ];
        $balanceHtmlNew = '<tr class="pms-detail-list-row settlement-balance-row" data-list-field="SettlementDetails" data-list-mode="footer"><td colspan="6">Số tiền còn nợ</td><td class="money" data-pms-value-type="number" data-pms-xl-mig="015500">{{row.RemainingAmount|number}}</td><td colspan="3"></td></tr>';

        $refProvider = require database_path('report_templates/company_debt_reference.php');
        $refBlocks = $refProvider->blocks();
        $refSettlementCustomRows = array_values(array_filter(
            $refBlocks['detail'][0]['customRows'] ?? [],
            static fn ($r) => ($r['scope'] ?? '') === 'detail-list'
        ));

        foreach ($tplIds as $tplId) {
            $tpl = $conn->table('templates')->where('id', $tplId)->first();
            if (! $tpl) {
                continue;
            }
            $html = str_replace($headerHtmlOld, $headerHtmlNew, (string) ($tpl->content_html ?? ''));
            $html = str_replace($itemHtmlOldList, $itemHtmlNew, $html);
            $html = str_replace($balanceHtmlOldList, $balanceHtmlNew, $html);

            $css = (string) ($tpl->css ?? '');
            $css = str_replace(
                [
                    '.settlement-header-row td { background: #e2e8f0; font-weight: 700; text-align: center !important; }',
                    '.settlement-item-row td { background: #fff; font-size: 8px; }',
                    '.settlement-balance-row td { background: #fff; border-top: 0 !important; font-weight: 700; text-align: right !important; }',
                ],
                [
                    '.settlement-header-row td { background: #e2e8f0 !important; font-weight: 700 !important; text-align: center !important; padding: 2px 3px; line-height: 1.05; }',
                    '.settlement-item-row td { background: #fff; font-size: 8px; padding: 2px 3px; line-height: 1.05; }',
                    '.settlement-balance-row td { background: #fff; border-top: 0 !important; font-weight: 700; text-align: right !important; padding: 2px 3px; line-height: 1.05; }',
                ],
                $css
            );

            $json = json_decode((string) ($tpl->content_json ?? ''), true);
            if (is_array($json) && isset($json['detail'][0]['customRows']) && is_array($json['detail'][0]['customRows'])) {
                $updatedCustomRows = array_values(array_filter(
                    $json['detail'][0]['customRows'],
                    static fn ($r) => ($r['scope'] ?? '') !== 'detail-list'
                ));
                foreach ($refSettlementCustomRows as $sr) {
                    $updatedCustomRows[] = $sr;
                }
                $json['detail'][0]['customRows'] = $updatedCustomRows;
            }

            $conn->table('templates')->where('id', $tplId)->update([
                'content_html' => $html,
                'css' => $css,
                'content_json' => is_array($json) ? json_encode($json, JSON_UNESCAPED_UNICODE) : $tpl->content_json,
                'updated_at' => now(),
            ]);
        }
    }
};
