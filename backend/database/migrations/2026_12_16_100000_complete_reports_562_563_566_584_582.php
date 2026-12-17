<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require_once database_path('report_templates/HousekeepingInvoiceTemplateBuilder.php');

use Database\ReportTemplates\HousekeepingInvoiceTemplateBuilder;

return new class extends Migration
{
    private const OUTLETS = [
        ['outlet' => 'MB', 'slug' => 'minibar', 'prefix' => 'MINIBAR', 'default_type' => 'Minibar'],
        ['outlet' => 'LA', 'slug' => 'laundry', 'prefix' => 'LAUNDRY', 'default_type' => 'Giặt ủi'],
        ['outlet' => 'BR', 'slug' => 'breakage', 'prefix' => 'BREAKAGE', 'default_type' => 'Hàng bể vỡ'],
    ];

    public function up(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            foreach (self::OUTLETS as $cfg) {
                DB::unprepared("DROP PROCEDURE IF EXISTS `rpt_{$cfg['slug']}_invoices`");
                DB::unprepared($this->buildInvoiceProcedureSql($cfg['outlet'], $cfg['slug']));

                DB::unprepared("DROP PROCEDURE IF EXISTS `rpt_{$cfg['slug']}_free_invoices`");
                DB::unprepared($this->buildFreeInvoiceProcedureSql($cfg['outlet'], $cfg['slug']));

                DB::unprepared("DROP PROCEDURE IF EXISTS `rpt_{$cfg['slug']}_invoices_by_product`");
                DB::unprepared($this->buildProductProcedureSql($cfg['outlet'], $cfg['slug'], $cfg['default_type']));
            }
        }

        $this->syncDataSourceSchemas();
        $this->syncHousekeepingTemplates();
        $this->syncCompanyDebtTemplates();
        $this->syncArrivingRoomsTemplates();
    }

    public function down(): void
    {
        // Forward consolidation migration; no destructive rollback of runtime report templates.
    }

    private function sbChainCteSql(string $outlet): string
    {
        $escapedOutlet = str_replace("'", "''", $outlet);

        return <<<SQL
    sb_chain AS (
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
        WHERE h.Outlet = '{$escapedOutlet}' OR sb0.Outlet LIKE CONCAT('%', '{$escapedOutlet}', '%')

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
           AND COALESCE(NULLIF(TRIM(sb_neg.RentalRoomId2), ''), '') = COALESCE(NULLIF(TRIM(c.CurrentRentalRoomId2), ''), '')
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

    private function paymentRollupCteSql(): string
    {
        return <<<'SQL'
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

    private function isFreeConditionSql(): string
    {
        return <<<'SQL'
(
    COALESCE(h.FOCType, 0) <> 0
    OR pay.PaymentMethod = 'CL'
    OR COALESCE(pay.IsFreeMethod, 0) = 1
    OR (
        COALESCE(h.BillEdit, 0) = 0
        AND COALESCE(sb_active.Edit, 0) = 0
        AND COALESCE(sb_active.Status, 1) <> 4
        AND h.Status <> 4
        AND h.BillOriginalAmount > 0
        AND (COALESCE(h.BillDiscount, 0) >= 100 OR COALESCE(h.BillDiscountAmount, 0) >= h.BillOriginalAmount)
        AND COALESCE(h.BillTotalAmount, h.BillAmount, 0) <= 0
    )
)
SQL;
    }

    private function productRollupCteSql(bool $includeEditedDetails): string
    {
        $detailFilter = $includeEditedDetails
            ? 'WHERE d.Deleted IN (0, 2) OR (h2.BillEdit = 1 AND d.Deleted = 1)'
            : 'WHERE d.Deleted IN (0, 2)';

        return <<<SQL
    product_lines AS (
        SELECT
            d.BillId,
            TRIM(d.Product) AS Product,
            SUM(d.Quantity) AS Quantity,
            SUM(d.TotalAmount) AS TotalAmount
        FROM housekeeping_service_bill_details d
        JOIN housekeeping_service_bills h2 ON h2.Ma = d.BillId
        {$detailFilter}
        GROUP BY d.BillId, TRIM(d.Product)
    ),
    product_rollup AS (
        SELECT
            BillId,
            GROUP_CONCAT(
                CONCAT(
                    Product,
                    ' - ',
                    CASE
                        WHEN Quantity = FLOOR(Quantity) THEN CAST(CAST(Quantity AS SIGNED) AS CHAR)
                        ELSE TRIM(TRAILING '.' FROM TRIM(TRAILING '0' FROM CAST(Quantity AS CHAR)))
                    END
                )
                ORDER BY Product SEPARATOR '\\n'
            ) AS Product,
            CONCAT('[', GROUP_CONCAT(JSON_OBJECT('Product', Product, 'Quantity', Quantity, 'TotalAmount', TotalAmount) ORDER BY Product SEPARATOR ','), ']') AS ProductItems
        FROM product_lines
        WHERE NULLIF(Product, '') IS NOT NULL
        GROUP BY BillId
    )
SQL;
    }

    private function detailUnionSelectSql(bool $includeEditedDetails): string
    {
        $detailCondition = $includeEditedDetails
            ? '(d.Deleted IN (0, 2) OR (fb.BillEdit = 1 AND d.Deleted = 1))'
            : 'd.Deleted IN (0, 2)';

        return <<<SQL
    ,
    summary_output AS (
        SELECT
            fb.STT,
            fb.BillMa,
            CAST(fb.BillMa AS CHAR(50)) AS BillGroupKey,
            CAST(NULL AS UNSIGNED) AS DetailSTT,
            fb.BookingId,
            fb.Room,
            fb.Guest,
            fb.DescriptionServive,
            fb.CorrectReason,
            fb.Product,
            fb.TotalAmount,
            fb.DiscountAmount,
            fb.NetAmount,
            fb.PaymentID,
            fb.BillNote,
            fb.Username,
            fb.Ca,
            fb.HTTT,
            fb.OpenTime,
            fb.DateGroup,
            fb.Status,
            CAST('' AS CHAR(150)) AS ItemName,
            CAST(0 AS DECIMAL(10, 2)) AS ItemQuantity,
            CAST(0 AS DECIMAL(15, 2)) AS ItemRate,
            CAST(0 AS DECIMAL(15, 2)) AS ItemAmount,
            CAST(0 AS DECIMAL(15, 2)) AS ItemDiscount,
            CAST(0 AS DECIMAL(15, 2)) AS ItemTotal,
            fb.ProductItems,
            SUM(fb.TotalAmount) OVER () AS ReportTotalAmount,
            SUM(fb.DiscountAmount) OVER () AS ReportDiscountAmount,
            SUM(fb.NetAmount) OVER () AS ReportNetAmount
        FROM filtered_bills fb
        WHERE COALESCE(p_show_details, 0) = 0
    ),
    detail_lines AS (
        SELECT
            fb.STT,
            fb.BillMa,
            CAST(fb.BillMa AS CHAR(50)) AS BillGroupKey,
            ROW_NUMBER() OVER (ORDER BY fb.Status ASC, fb.STT ASC, d.DetailId ASC, d.MaProduct ASC, d.Product ASC) AS DetailSTT,
            fb.BookingId,
            fb.Room,
            fb.Guest,
            fb.DescriptionServive,
            fb.CorrectReason,
            fb.Product,
            fb.TotalAmount,
            fb.DiscountAmount,
            fb.NetAmount,
            fb.PaymentID,
            fb.BillNote,
            fb.Username,
            fb.Ca,
            fb.HTTT,
            fb.OpenTime,
            fb.DateGroup,
            fb.Status,
            TRIM(d.Product) AS ItemName,
            COALESCE(d.Quantity, 0) AS ItemQuantity,
            COALESCE(d.Rate, 0) AS ItemRate,
            CAST(COALESCE(d.TotalAmount, 0) + COALESCE(d.DiscountAmount, 0) - COALESCE(d.IncreaseAmount, 0) AS DECIMAL(15, 2)) AS ItemAmount,
            CAST(-COALESCE(d.DiscountAmount, 0) + COALESCE(d.IncreaseAmount, 0) AS DECIMAL(15, 2)) AS ItemDiscount,
            CAST(COALESCE(d.TotalAmount, 0) AS DECIMAL(15, 2)) AS ItemTotal,
            fb.ProductItems
        FROM filtered_bills fb
        JOIN housekeeping_service_bill_details d
            ON d.BillId = fb.BillMa
           AND {$detailCondition}
        WHERE COALESCE(p_show_details, 0) = 1
    ),
    detail_output AS (
        SELECT
            dl.*,
            SUM(dl.ItemAmount) OVER () AS ReportTotalAmount,
            SUM(dl.ItemDiscount) OVER () AS ReportDiscountAmount,
            SUM(dl.ItemTotal) OVER () AS ReportNetAmount
        FROM detail_lines dl
    )
    SELECT * FROM summary_output
    UNION ALL
    SELECT * FROM detail_output
    ORDER BY Status ASC, STT ASC, DetailSTT ASC;
SQL;
    }

    private function buildInvoiceProcedureSql(string $outlet, string $slug): string
    {
        $escapedOutlet = str_replace("'", "''", $outlet);
        $sbCte = $this->sbChainCteSql($outlet);
        $prodCte = $this->productRollupCteSql(true);
        $payCte = $this->paymentRollupCteSql();
        $isFree = $this->isFreeConditionSql();
        $unionTail = $this->detailUnionSelectSql(true);

        return <<<SQL
CREATE PROCEDURE `rpt_{$slug}_invoices`(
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
    WITH RECURSIVE
{$sbCte},
{$prodCte},
{$payCte},
    bill_rows AS (
        SELECT
            h.Ma AS BillMa,
            COALESCE(h.BillEdit, 0) AS BillEdit,
            sb_origin.Ma AS SortBillId,
            sb_origin.Date AS SortDate,
            COALESCE(sb_active.ServiceId, sb_origin.ServiceId, '') AS SortServiceId,
            COALESCE(sb_origin.RefId, 0) AS SortRefId,
            CASE
                WHEN COALESCE(NULLIF(h.BookingId, 0), NULLIF(sb_origin.RegisterId1, 0), sb_origin.RegisterID2) IS NOT NULL
                THEN CONCAT(COALESCE(hs.prefix_booking_id, ''), COALESCE(NULLIF(h.BookingId, 0), NULLIF(sb_origin.RegisterId1, 0), sb_origin.RegisterID2))
                ELSE ''
            END AS BookingId,
            COALESCE(NULLIF(h.RoomNo, ''), NULLIF(h.NumOfRoom, ''), br_origin.room_number, '') AS Room,
            COALESCE(NULLIF(sb_origin.Guest, ''), NULLIF(TRIM(CONCAT_WS(' ', NULLIF(g.title, ''), g.full_name)), ''), NULLIF(h.GuestId, ''), '') AS Guest,
            COALESCE(sb_active.DescriptionServive, sb_origin.DescriptionServive, '') AS DescriptionServive,
            CASE
                WHEN sb_active.Edit = 1 AND h.BillEdit = 1 THEN
                    CASE
                        WHEN LOCATE('(Correct', COALESCE(sb_active.DescriptionServive, sb_origin.DescriptionServive, '')) > 0
                            THEN TRIM(SUBSTRING(COALESCE(sb_active.DescriptionServive, sb_origin.DescriptionServive, ''), LOCATE('(Correct', COALESCE(sb_active.DescriptionServive, sb_origin.DescriptionServive, ''))))
                        WHEN LOCATE('(Correct', COALESCE(h.BillNote, '')) > 0
                            THEN TRIM(SUBSTRING(h.BillNote, LOCATE('(Correct', h.BillNote)))
                        ELSE ''
                    END
                ELSE ''
            END AS CorrectReason,
            COALESCE(pr.Product, '') AS Product,
            COALESCE(h.BillOriginalAmount, 0) AS TotalAmount,
            COALESCE(h.BillDiscountAmount, 0) AS DiscountAmount,
            COALESCE(h.BillTotalAmount, h.BillAmount, 0) AS NetAmount,
            sb_active.PaymentId AS PaymentID,
            h.BillNote,
            COALESCE(sb_active.Username, sb_origin.Username, h.BillUsername, '') AS Username,
            COALESCE(sb_active.Ca, sb_origin.Ca, CAST(h.BillShift AS CHAR), '') AS Ca,
            COALESCE(pay.PaymentMethod, '') AS HTTT,
            COALESCE(NULLIF(TRIM(sb_origin.OpenTime), ''), NULLIF(TRIM(sb_origin.CreatedHour), ''), NULLIF(TRIM(h.BillTime), ''), DATE_FORMAT(COALESCE(sb_origin.Date, h.Date), '%H:%i'), '') AS OpenTime,
            DATE_FORMAT(CASE WHEN UPPER(COALESCE(NULLIF(p_view_type, ''), 'ALL')) = 'FREE' THEN h.Date ELSE sb_origin.Date END, '%d/%m/%Y') AS DateGroup,
            CASE
                WHEN sb_active.Edit = 1 AND h.BillEdit = 1 THEN 'Correct'
                WHEN COALESCE(sb_active.Edit, 0) <> 0 OR COALESCE(h.BillEdit, 0) <> 0 OR h.Status = 4 OR sb_active.Status = 4 THEN NULL
                WHEN {$isFree} THEN 'Free'
                ELSE 'Post'
            END AS Status,
            COALESCE(pr.ProductItems, JSON_ARRAY()) AS ProductItems
        FROM housekeeping_service_bills h
        JOIN sb_resolved sr ON sr.BillMa = h.Ma
        JOIN service_bills sb_origin ON sb_origin.Ma = sr.OriginMa
        JOIN service_bills sb_active ON sb_active.Ma = sr.ActiveMa
        LEFT JOIN booking_rooms br_origin ON br_origin.id = COALESCE(NULLIF(NULLIF(TRIM(sb_origin.RentalRoomId2), ''), '0'), NULLIF(NULLIF(TRIM(sb_origin.RentalRoomId1), ''), '0'))
        LEFT JOIN hotel_settings hs ON hs.id = (SELECT MIN(id) FROM hotel_settings)
        LEFT JOIN product_rollup pr ON pr.BillId = h.Ma
        LEFT JOIN payment_rollup pay ON pay.payment_id = sb_active.PaymentId
        LEFT JOIN guests g ON g.id = h.GuestId
        WHERE sb_origin.Date >= p_from_date
          AND sb_origin.Date < DATE_ADD(p_to_date, INTERVAL 1 DAY)
          AND (h.Outlet = '{$escapedOutlet}' OR sb_origin.Outlet LIKE CONCAT('%', '{$escapedOutlet}', '%'))
          AND sb_active.Status <> 4
          AND (p_shift IS NULL OR p_shift = '' OR COALESCE(sb_active.Ca, sb_origin.Ca, CAST(h.BillShift AS CHAR), '') LIKE CONCAT('%', p_shift, '%'))
          AND (p_department IS NULL OR p_department = '' OR COALESCE(sb_active.DepartmentId, sb_origin.DepartmentId, h.Department, '') LIKE CONCAT('%', p_department, '%'))
          AND (p_user IS NULL OR p_user = '' OR COALESCE(sb_active.Username, sb_origin.Username, h.BillUsername, '') LIKE CONCAT('%', p_user, '%'))
    ),
    filtered_bills AS (
        SELECT
            ROW_NUMBER() OVER (ORDER BY
                CASE WHEN UPPER(COALESCE(p_order_by, 'MA')) = 'ROOM' AND UPPER(COALESCE(p_order_type, 'ASC')) = 'ASC' THEN Room END DESC,
                CASE WHEN UPPER(COALESCE(p_order_by, 'MA')) = 'ROOM' AND UPPER(COALESCE(p_order_type, 'ASC')) = 'DESC' THEN Room END ASC,
                CASE WHEN UPPER(COALESCE(p_order_by, 'MA')) = 'DATE' AND UPPER(COALESCE(p_order_type, 'ASC')) = 'ASC' THEN SortDate END DESC,
                CASE WHEN UPPER(COALESCE(p_order_by, 'MA')) = 'DATE' AND UPPER(COALESCE(p_order_type, 'ASC')) = 'DESC' THEN SortDate END ASC,
                CASE WHEN UPPER(COALESCE(p_order_by, 'MA')) = 'SERVICEID' AND UPPER(COALESCE(p_order_type, 'ASC')) = 'ASC' THEN SortServiceId END DESC,
                CASE WHEN UPPER(COALESCE(p_order_by, 'MA')) = 'SERVICEID' AND UPPER(COALESCE(p_order_type, 'ASC')) = 'DESC' THEN SortServiceId END ASC,
                CASE WHEN UPPER(COALESCE(p_order_by, 'MA')) = 'REFID' AND UPPER(COALESCE(p_order_type, 'ASC')) = 'ASC' THEN SortRefId END DESC,
                CASE WHEN UPPER(COALESCE(p_order_by, 'MA')) = 'REFID' AND UPPER(COALESCE(p_order_type, 'ASC')) = 'DESC' THEN SortRefId END ASC,
                CASE WHEN UPPER(COALESCE(p_order_type, 'ASC')) = 'ASC' THEN SortBillId END DESC,
                CASE WHEN UPPER(COALESCE(p_order_type, 'ASC')) = 'DESC' THEN SortBillId END ASC
            ) AS STT,
            bill_rows.*
        FROM bill_rows
        WHERE (UPPER(COALESCE(NULLIF(p_view_type, ''), 'ALL')) = 'ALL' AND Status IN ('Post', 'Free'))
           OR UPPER(p_view_type) = UPPER(Status)
    )
{$unionTail}
END
SQL;
    }

    private function buildFreeInvoiceProcedureSql(string $outlet, string $slug): string
    {
        $escapedOutlet = str_replace("'", "''", $outlet);
        $sbCte = $this->sbChainCteSql($outlet);
        $prodCte = $this->productRollupCteSql(false);
        $payCte = $this->paymentRollupCteSql();
        $isFree = $this->isFreeConditionSql();
        $unionTail = $this->detailUnionSelectSql(false);

        return <<<SQL
CREATE PROCEDURE `rpt_{$slug}_free_invoices`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_user VARCHAR(50),
    IN p_order_by VARCHAR(30),
    IN p_order_type VARCHAR(4),
    IN p_show_details TINYINT
)
READS SQL DATA
BEGIN
    WITH RECURSIVE
{$sbCte},
{$prodCte},
{$payCte},
    filtered_bills AS (
        SELECT
            ROW_NUMBER() OVER (ORDER BY
                CASE WHEN UPPER(COALESCE(p_order_type, 'ASC')) = 'ASC' THEN h.Ma END ASC,
                CASE WHEN UPPER(COALESCE(p_order_type, 'ASC')) = 'DESC' THEN h.Ma END DESC
            ) AS STT,
            h.Ma AS BillMa,
            COALESCE(h.BillEdit, 0) AS BillEdit,
            CASE
                WHEN COALESCE(NULLIF(h.BookingId, 0), NULLIF(sb_origin.RegisterId1, 0), sb_origin.RegisterID2) IS NOT NULL
                THEN CONCAT(COALESCE(hs.prefix_booking_id, ''), COALESCE(NULLIF(h.BookingId, 0), NULLIF(sb_origin.RegisterId1, 0), sb_origin.RegisterID2))
                ELSE ''
            END AS BookingId,
            COALESCE(NULLIF(h.RoomNo, ''), NULLIF(h.NumOfRoom, ''), br_origin.room_number, '') AS Room,
            COALESCE(NULLIF(sb_origin.Guest, ''), NULLIF(TRIM(CONCAT_WS(' ', NULLIF(g.title, ''), g.full_name)), ''), NULLIF(h.GuestId, ''), '') AS Guest,
            COALESCE(sb_active.DescriptionServive, sb_origin.DescriptionServive, '') AS DescriptionServive,
            '' AS CorrectReason,
            COALESCE(pr.Product, '') AS Product,
            COALESCE(h.BillOriginalAmount, 0) AS TotalAmount,
            COALESCE(h.BillDiscountAmount, 0) AS DiscountAmount,
            COALESCE(h.BillTotalAmount, h.BillAmount, 0) AS NetAmount,
            sb_active.PaymentId AS PaymentID,
            h.BillNote,
            COALESCE(sb_active.Username, sb_origin.Username, h.BillUsername, '') AS Username,
            COALESCE(sb_active.Ca, sb_origin.Ca, CAST(h.BillShift AS CHAR), '') AS Ca,
            COALESCE(pay.PaymentMethod, '') AS HTTT,
            COALESCE(NULLIF(TRIM(sb_origin.OpenTime), ''), NULLIF(TRIM(sb_origin.CreatedHour), ''), NULLIF(TRIM(h.BillTime), ''), DATE_FORMAT(COALESCE(sb_origin.Date, h.Date), '%H:%i'), '') AS OpenTime,
            DATE_FORMAT(h.Date, '%d/%m/%Y') AS DateGroup,
            'Free' AS Status,
            COALESCE(pr.ProductItems, JSON_ARRAY()) AS ProductItems
        FROM housekeeping_service_bills h
        LEFT JOIN sb_resolved sr ON sr.BillMa = h.Ma
        LEFT JOIN service_bills sb_origin ON sb_origin.Ma = sr.OriginMa
        LEFT JOIN service_bills sb_active ON sb_active.Ma = sr.ActiveMa
        LEFT JOIN booking_rooms br_origin ON br_origin.id = COALESCE(NULLIF(NULLIF(TRIM(sb_origin.RentalRoomId2), ''), '0'), NULLIF(NULLIF(TRIM(sb_origin.RentalRoomId1), ''), '0'))
        LEFT JOIN hotel_settings hs ON hs.id = (SELECT MIN(id) FROM hotel_settings)
        LEFT JOIN product_rollup pr ON pr.BillId = h.Ma
        LEFT JOIN payment_rollup pay ON pay.payment_id = sb_active.PaymentId
        LEFT JOIN guests g ON g.id = h.GuestId
        WHERE h.Date >= p_from_date
          AND h.Date < DATE_ADD(p_to_date, INTERVAL 1 DAY)
          AND h.Outlet = '{$escapedOutlet}'
          AND COALESCE(h.BillEdit, 0) = 0
          AND h.Status <> 4
          AND (sb_active.Ma IS NULL OR (COALESCE(sb_active.Edit, 0) = 0 AND COALESCE(sb_active.Status, 1) <> 4))
          AND {$isFree}
          AND (p_user IS NULL OR p_user = '' OR COALESCE(sb_active.Username, sb_origin.Username, h.BillUsername, '') LIKE CONCAT('%', p_user, '%'))
    )
{$unionTail}
END
SQL;
    }

    private function buildProductProcedureSql(string $outlet, string $slug, string $defaultType): string
    {
        $escapedOutlet = str_replace("'", "''", $outlet);
        $escapedType = str_replace("'", "''", $defaultType);
        $sbCte = $this->sbChainCteSql($outlet);
        $payCte = $this->paymentRollupCteSql();
        $isFree = $this->isFreeConditionSql();

        return <<<SQL
CREATE PROCEDURE `rpt_{$slug}_invoices_by_product`(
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
    WITH RECURSIVE
{$sbCte},
{$payCte}
    SELECT
        ROW_NUMBER() OVER (ORDER BY sub.SortDate, sub.ProductType, sub.Product) AS ID,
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
            MIN(DATE(h.Date)) AS SortDate,
            CASE WHEN COALESCE(p_group_by_date, 0) = 1 THEN DATE_FORMAT(MIN(h.Date), '%d/%m/%Y') ELSE NULL END AS DateGroup,
            COALESCE(MIN(c.name), '{$escapedType}') AS ProductType,
            MIN(d.MaProduct) AS MaProduct,
            MIN(d.ProductGroupId) AS ProductTypeId,
            MIN(d.Product) AS Product,
            MIN(h.Currency) AS Currency,
            SUM(d.Quantity) AS Quantity,
            AVG(d.TotalAmount / NULLIF(d.Quantity, 0)) AS Rate,
            SUM(COALESCE(d.TotalAmount, 0) + COALESCE(d.DiscountAmount, 0) - COALESCE(d.IncreaseAmount, 0)) AS Amount,
            COALESCE(AVG(NULLIF(d.Rate, 0)), AVG(d.Rate), 0) AS StandardRate,
            SUM(COALESCE(d.DiscountAmount, 0) - COALESCE(d.IncreaseAmount, 0)) AS DiscountAmount,
            SUM(d.TotalAmount) AS Total
        FROM housekeeping_service_bill_details d
        JOIN housekeeping_service_bills h ON h.Ma = d.BillId
        LEFT JOIN sb_resolved sr ON sr.BillMa = h.Ma
        LEFT JOIN service_bills sb_origin ON sb_origin.Ma = sr.OriginMa
        LEFT JOIN service_bills sb_active ON sb_active.Ma = sr.ActiveMa
        LEFT JOIN payment_rollup pay ON pay.payment_id = sb_active.PaymentId
        LEFT JOIN product_categories c ON c.id = d.ProductGroupId
        WHERE h.Outlet = '{$escapedOutlet}'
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
          AND COALESCE(p_freeitem, 0) = CASE WHEN {$isFree} THEN 1 ELSE 0 END
        GROUP BY
            CASE WHEN COALESCE(p_group_by_date, 0) = 1 THEN DATE(h.Date) ELSE NULL END,
            COALESCE(c.name, '{$escapedType}'),
            d.MaProduct,
            d.Product,
            d.ProductGroupId
        HAVING SUM(d.Quantity) > 0
    ) sub
    ORDER BY sub.SortDate, sub.ProductType, sub.Product;
END
SQL;
    }

    private function syncDataSourceSchemas(): void
    {
        if (! Schema::hasTable('report_data_sources')) {
            return;
        }

        $invoiceFieldSchema = [
            ['name' => 'STT', 'type' => 'integer', 'nullable' => false],
            ['name' => 'BillMa', 'type' => 'integer', 'nullable' => false],
            ['name' => 'BillGroupKey', 'type' => 'string', 'nullable' => true],
            ['name' => 'DetailSTT', 'type' => 'integer', 'nullable' => true],
            ['name' => 'BookingId', 'type' => 'string', 'nullable' => true],
            ['name' => 'Room', 'type' => 'string', 'nullable' => true],
            ['name' => 'Guest', 'type' => 'string', 'nullable' => true],
            ['name' => 'DescriptionServive', 'type' => 'string', 'nullable' => true],
            ['name' => 'CorrectReason', 'type' => 'string', 'nullable' => true],
            ['name' => 'Product', 'type' => 'string', 'nullable' => true],
            ['name' => 'TotalAmount', 'type' => 'number', 'nullable' => true],
            ['name' => 'DiscountAmount', 'type' => 'number', 'nullable' => true],
            ['name' => 'NetAmount', 'type' => 'number', 'nullable' => true],
            ['name' => 'PaymentID', 'type' => 'string', 'nullable' => true],
            ['name' => 'BillNote', 'type' => 'string', 'nullable' => true],
            ['name' => 'Username', 'type' => 'string', 'nullable' => true],
            ['name' => 'Ca', 'type' => 'string', 'nullable' => true],
            ['name' => 'HTTT', 'type' => 'string', 'nullable' => true],
            ['name' => 'OpenTime', 'type' => 'string', 'nullable' => true],
            ['name' => 'DateGroup', 'type' => 'string', 'nullable' => true],
            ['name' => 'Status', 'type' => 'string', 'nullable' => true],
            ['name' => 'ItemName', 'type' => 'string', 'nullable' => true],
            ['name' => 'ItemQuantity', 'type' => 'number', 'nullable' => true],
            ['name' => 'ItemRate', 'type' => 'number', 'nullable' => true],
            ['name' => 'ItemAmount', 'type' => 'number', 'nullable' => true],
            ['name' => 'ItemDiscount', 'type' => 'number', 'nullable' => true],
            ['name' => 'ItemTotal', 'type' => 'number', 'nullable' => true],
            ['name' => 'ProductItems', 'type' => 'string', 'nullable' => true],
            ['name' => 'ReportTotalAmount', 'type' => 'number', 'nullable' => true],
            ['name' => 'ReportDiscountAmount', 'type' => 'number', 'nullable' => true],
            ['name' => 'ReportNetAmount', 'type' => 'number', 'nullable' => true],
        ];

        $productFieldSchema = [
            ['name' => 'ID', 'type' => 'integer', 'nullable' => false],
            ['name' => 'DateGroup', 'type' => 'string', 'nullable' => true],
            ['name' => 'ProductType', 'type' => 'string', 'nullable' => true],
            ['name' => 'MaProduct', 'type' => 'number', 'nullable' => true],
            ['name' => 'Product', 'type' => 'string', 'nullable' => true],
            ['name' => 'Currency', 'type' => 'string', 'nullable' => true],
            ['name' => 'Quantity', 'type' => 'number', 'nullable' => true],
            ['name' => 'Rate', 'type' => 'number', 'nullable' => true],
            ['name' => 'Amount', 'type' => 'number', 'nullable' => true],
            ['name' => 'StandardRate', 'type' => 'number', 'nullable' => true],
            ['name' => 'DiscountAmount', 'type' => 'number', 'nullable' => true],
            ['name' => 'Total', 'type' => 'number', 'nullable' => true],
            ['name' => 'ProductTypeId', 'type' => 'number', 'nullable' => true],
        ];

        $invoiceObjects = [];
        $productObjects = [];
        foreach (self::OUTLETS as $cfg) {
            $invoiceObjects[] = "rpt_{$cfg['slug']}_invoices";
            $invoiceObjects[] = "rpt_{$cfg['slug']}_free_invoices";
            $productObjects[] = "rpt_{$cfg['slug']}_invoices_by_product";
        }

        DB::table('report_data_sources')
            ->whereIn('object_name', $invoiceObjects)
            ->update([
                'field_schema' => json_encode($invoiceFieldSchema, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);

        DB::table('report_data_sources')
            ->whereIn('object_name', $productObjects)
            ->update([
                'field_schema' => json_encode($productFieldSchema, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);
    }

    private function syncHousekeepingTemplates(): void
    {
        if (! Schema::hasTable('templates')) {
            return;
        }

        foreach (self::OUTLETS as $cfg) {
            $this->updateTemplatePayload(
                "{$cfg['prefix']}_INVOICES_STANDARD",
                HousekeepingInvoiceTemplateBuilder::invoiceDefinition($cfg['outlet'], false)
            );
            $this->updateTemplatePayload(
                "{$cfg['prefix']}_FREE_INVOICES_STANDARD",
                HousekeepingInvoiceTemplateBuilder::invoiceDefinition($cfg['outlet'], true)
            );
            $this->updateTemplatePayload(
                "{$cfg['prefix']}_INVOICES_BY_PRODUCT_STANDARD",
                HousekeepingInvoiceTemplateBuilder::productDefinition($cfg['outlet'])
            );
        }
    }

    private function updateTemplatePayload(string $reportCode, array $def): void
    {
        DB::table('templates')
            ->where('report', $reportCode)
            ->update([
                'page_size' => $def['page_size'] ?? 'A4',
                'page_orientation' => $def['page_orientation'] ?? 'portrait',
                'margin_top' => $def['margin_top'] ?? 6,
                'margin_bottom' => $def['margin_bottom'] ?? 6,
                'margin_left' => $def['margin_left'] ?? 5,
                'margin_right' => $def['margin_right'] ?? 5,
                'content_json' => json_encode($def['content_json'], JSON_UNESCAPED_UNICODE),
                'content_html' => $def['content_html'],
                'css' => $def['css'],
                'version' => $def['version'] ?? '2.0',
                'updated_at' => now(),
            ]);
    }

    private function syncCompanyDebtTemplates(): void
    {
        if (! Schema::hasTable('templates')) {
            return;
        }

        $ref = require database_path('report_templates/company_debt_reference.php');
        $refBlocks = $ref->blocks();
        $refCustomRows = $refBlocks['detail'][0]['customRows'] ?? [];
        $refGroups = $refBlocks['detail'][0]['groups'] ?? [];
        $refSummaryCustomRows = $refBlocks['footer'][1]['customRows'] ?? [];

        $templates = DB::table('templates')
            ->whereIn('report', [
                'COMPANY_DEBT_REFERENCE',
                'COMPANY_DEBT_LEGACY_DTX_V2',
                'COMPANY_DEBT_LEGACY_DTX_V3',
            ])
            ->get(['id', 'content_json', 'content_html', 'css']);

        $styleAddon = <<<'CSS'
.date-group, tr.date-group td { color: #334155; background: #f1f5f9 !important; font-weight: 700 !important; text-align: left !important; }
.company-group, tr.company-group td { background: #f8fafc !important; font-weight: 700 !important; text-align: left !important; }
.max-debt { background: #f8fafc !important; font-weight: 700 !important; text-align: right !important; }
.company-total-row td, .company-debt-table tfoot td, #company_debt_detail_table tfoot td { background: #e2e8f0 !important; font-weight: 700 !important; border-top: 1.5px solid #94a3b8; }
.settlement-header-row td { background: #e2e8f0 !important; font-weight: 700 !important; text-align: center !important; }
.company-debt-summary tfoot td, #company_debt_summary_table tfoot td { background: #e2e8f0 !important; font-weight: 700 !important; }
CSS;

        foreach ($templates as $tpl) {
            $json = json_decode((string) $tpl->content_json, true);
            if (is_array($json)) {
                if (isset($json['detail'][0]) && is_array($json['detail'][0])) {
                    $json['detail'][0]['groups'] = $refGroups;
                    $json['detail'][0]['customRows'] = $refCustomRows;
                }
                if (isset($json['footer'][1]) && is_array($json['footer'][1])) {
                    $json['footer'][1]['customRows'] = $refSummaryCustomRows;
                }
            }

            $html = $ref->html();
            $hadXlMig = str_contains((string) $tpl->content_html, 'data-pms-xl-mig="015500"');
            if ($hadXlMig) {
                $html = str_replace('<td', '<td data-pms-xl-mig="015500"', $html);
                $html = preg_replace('~<td data-pms-xl-mig="015500"\b([^>]*\bclass="[^"]*\bsettlement-header-row\b)~', '<td$1', $html) ?? $html;
            }

            $css = (string) $tpl->css;
            $hasLegacyComma = str_contains($css, 'pms-number-format:legacy-comma');
            $css = $ref->css();
            if ($hasLegacyComma && ! str_contains($css, 'pms-number-format:legacy-comma')) {
                $css = "/* pms-number-format:legacy-comma */\n".$css;
            }

            DB::table('templates')
                ->where('id', $tpl->id)
                ->update([
                    'content_json' => $json ? json_encode($json, JSON_UNESCAPED_UNICODE) : $tpl->content_json,
                    'content_html' => $html,
                    'css' => $css,
                    'updated_at' => now(),
                ]);
        }
    }

    private function syncArrivingRoomsTemplates(): void
    {
        if (! Schema::hasTable('templates')) {
            return;
        }

        $templates = DB::table('templates')
            ->where('report', 'ARRIVING_ROOMS_STANDARD')
            ->get(['id', 'content_json', 'content_html']);

        foreach ($templates as $tpl) {
            $json = json_decode((string) $tpl->content_json, true);
            if (is_array($json) && isset($json['footer']) && is_array($json['footer'])) {
                $json['footer'] = array_values(array_filter(
                    $json['footer'],
                    static fn ($block): bool => is_array($block) && ($block['id'] ?? '') !== 'arrival_grand_total'
                ));
            }

            $html = (string) $tpl->content_html;
            $cleanedHtml = preg_replace(
                '~\s*<div class="report-footer-band">\s*<div class="grand-total">.*?Tổng số dòng:.*?</div>\s*</div>\s*~si',
                "\n",
                $html
            );
            if (! is_string($cleanedHtml) || $cleanedHtml === '') {
                $cleanedHtml = $html;
            }
            $cleanedHtml = preg_replace(
                '~<div class="grand-total">\s*(?:<b>)?Tổng số dòng:(?:</b>)?\s*\{\{summary\.row_count\}\}\s*</div>~si',
                '',
                $cleanedHtml
            ) ?: $cleanedHtml;

            DB::table('templates')
                ->where('id', $tpl->id)
                ->update([
                    'content_json' => $json ? json_encode($json, JSON_UNESCAPED_UNICODE) : $tpl->content_json,
                    'content_html' => $cleanedHtml,
                    'updated_at' => now(),
                ]);
        }
    }
};
