<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql') {
            return;
        }

        $this->updateDepositsSummary($db);
        $this->updateSalespersonReports($db);
    }

    public function down(): void
    {
        // Idempotent forward-fix migration.
    }

    private function updateDepositsSummary($db): void
    {
        $db->unprepared('DROP PROCEDURE IF EXISTS rpt_deposits_summary');
        $db->unprepared(<<<'SQL'
CREATE PROCEDURE `rpt_deposits_summary`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_option INT,
    IN p_shift VARCHAR(20),
    IN p_department VARCHAR(20),
    IN p_outlet VARCHAR(20),
    IN p_company VARCHAR(50),
    IN p_user VARCHAR(50),
    IN p_sort_by VARCHAR(20),
    IN p_order_by VARCHAR(10)
)
    READS SQL DATA
BEGIN
    DECLARE v_prefix VARCHAR(50) DEFAULT '';
    SELECT COALESCE(NULLIF(prefix_booking_id, ''), '') INTO v_prefix FROM hotel_settings ORDER BY id LIMIT 1;
    IF v_prefix = '' THEN
        SELECT COALESCE(MAX(CASE WHEN LOWER(name) IN ('prefix_booking_id', 'prefixbookingid') THEN value END), '')
          INTO v_prefix FROM hotel_configs;
    END IF;

    SELECT
        CAST(p.id AS CHAR) AS MaDatCoc,
        COALESCE(NULLIF(p.payment_id, ''), NULLIF(si.payment_code, ''), CAST(si.id AS CHAR), '') AS MTT,
        DATE_FORMAT(COALESCE(s.payment_date, si.payment_date, si.invoice_date, p.date), '%d/%m/%Y') AS PaymentDate,
        COALESCE(s.payment_time, p.open_time, DATE_FORMAT(p.created_at, '%H:%i')) AS TimePayment,
        CASE
            WHEN b.id IS NULL THEN ''
            ELSE CONCAT(v_prefix, b.id, CASE WHEN br.room_number IS NULL OR br.room_number = '' THEN '' ELSE CONCAT('/', br.room_number) END)
        END AS BookingRoomCode,
        COALESCE(NULLIF(b.booking_name, ''), '') AS BookingName,
        COALESCE(NULLIF(c.name, ''), 'Khách lẻ') AS BusinessName,
        DATE_FORMAT(COALESCE(br.arrival_date, b.arrival_date), '%d/%m/%Y') AS ArrivalDate,
        DATE_FORMAT(COALESCE(br.departure_date, b.departure_date), '%d/%m/%Y') AS DepartureDate,
        CAST(CASE WHEN COALESCE(p_option, 1) = 5 THEN COALESCE(s.amount, 0) ELSE COALESCE(p.amount, 0) END AS DECIMAL(15,2)) AS Amount,
        COALESCE(NULLIF(pm.name, ''), NULLIF(pm.code, ''), COALESCE(s.payment_method_id, p.payment_method_id, '')) AS PaymentMethodName,
        COALESCE(NULLIF(s.description, ''), NULLIF(p.description, ''), '') AS Description,
        COALESCE(NULLIF(s.created_by, ''), NULLIF(p.created_by, ''), NULLIF(p.username, ''), '') AS Username,
        COALESCE(s.payment_method_id, p.payment_method_id, '') AS PaymentMethod,
        CASE WHEN COALESCE(p_option, 1) = 5 THEN 'Đã sử dụng' WHEN p.payment_id IS NULL OR p.payment_id = '' THEN 'Chưa sử dụng' ELSE 'Đã sử dụng' END AS DepositGroup,
        COALESCE(NULLIF(b.booking_name, ''), '') AS Guest,
        CASE WHEN br.booking_id IS NULL THEN '' ELSE CONCAT(v_prefix, br.booking_id) END AS MaBookingRoomTax
    FROM payments AS p
    LEFT JOIN payment_debt_settlements AS s
      ON s.payment_id = p.id
     AND COALESCE(s.edit_flag, 0) = 0
     AND s.deleted_at IS NULL
     AND COALESCE(p_option, 1) = 5
    LEFT JOIN sales_invoices AS si ON si.id = p.invoice_id
    LEFT JOIN bookings AS b ON b.id = p.booking_id
    LEFT JOIN booking_rooms AS br ON br.id = p.booking_room_id
    LEFT JOIN companies AS c ON c.id = COALESCE(p.company_id, b.company_id)
    LEFT JOIN payment_methods AS pm ON pm.code = COALESCE(s.payment_method_id, p.payment_method_id)
    WHERE COALESCE(p.status, 1) <> 3
      AND COALESCE(p.edit_flag, 0) = 0
      AND p.deleted_at IS NULL
      AND COALESCE(br.room_number, '') NOT LIKE '0%'
      AND (p.pack2 = 'DPR' OR p.pack4 = 'AP')
      AND (COALESCE(p_shift, '') = '' OR p.shift = p_shift)
      AND (COALESCE(p_department, '') = '' OR p.department_id = p_department)
      AND (COALESCE(p_outlet, '') = '' OR p.outlet = p_outlet)
      AND (COALESCE(p_company, '') = '' OR CAST(COALESCE(p.company_id, b.company_id) AS CHAR) = p_company OR c.code = p_company)
      AND (COALESCE(p_user, '') = '' OR COALESCE(NULLIF(p.created_by, ''), NULLIF(p.username, '')) = p_user)
      AND (
          (COALESCE(p_option, 1) = 1
              AND p.date BETWEEN COALESCE(p_from_date, CURRENT_DATE()) AND COALESCE(p_to_date, CURRENT_DATE())
              AND (DATE_FORMAT(p.date, '%Y-%m') <> DATE_FORMAT(b.departure_date, '%Y-%m')
                   OR (br.departure_date IS NOT NULL AND DATE_FORMAT(p.date, '%Y-%m') <> DATE_FORMAT(br.departure_date, '%Y-%m'))))
       OR (COALESCE(p_option, 1) = 2 AND COALESCE(br.departure_date, b.departure_date) BETWEEN COALESCE(p_from_date, CURRENT_DATE()) AND COALESCE(p_to_date, CURRENT_DATE()))
       OR (COALESCE(p_option, 1) = 3 AND p.date BETWEEN COALESCE(p_from_date, CURRENT_DATE()) AND COALESCE(p_to_date, CURRENT_DATE()))
       OR (COALESCE(p_option, 1) = 4 AND p.date BETWEEN COALESCE(p_from_date, CURRENT_DATE()) AND COALESCE(p_to_date, CURRENT_DATE()) AND (p.payment_id IS NULL OR p.payment_id = '' OR p.invoice_id IS NULL))
       OR (COALESCE(p_option, 1) = 5 AND COALESCE(br.arrival_date, b.arrival_date) BETWEEN COALESCE(p_from_date, CURRENT_DATE()) AND COALESCE(p_to_date, CURRENT_DATE()))
      )
    ORDER BY
        CASE WHEN p_order_by = 'DESC' AND p_sort_by = 'Amount' THEN (CASE WHEN COALESCE(p_option, 1) = 5 THEN COALESCE(s.amount, 0) ELSE COALESCE(p.amount, 0) END) END DESC,
        CASE WHEN p_order_by <> 'DESC' AND p_sort_by = 'Amount' THEN (CASE WHEN COALESCE(p_option, 1) = 5 THEN COALESCE(s.amount, 0) ELSE COALESCE(p.amount, 0) END) END ASC,
        CASE WHEN p_order_by = 'DESC' AND p_sort_by = 'Room' THEN BookingRoomCode END DESC,
        CASE WHEN p_order_by <> 'DESC' AND p_sort_by = 'Room' THEN BookingRoomCode END ASC,
        CASE WHEN p_order_by = 'DESC' OR p_order_by IS NULL OR p_order_by = '' THEN COALESCE(s.payment_date, si.payment_date, si.invoice_date, p.date) END DESC,
        COALESCE(s.payment_date, si.payment_date, si.invoice_date, p.date) ASC,
        p.id ASC;
END
SQL);

        $def = $db->table('report_definitions')->where('code', 'DEPOSITS_SUMMARY')->first();
        if ($def) {
            $ui = json_decode((string) $def->parameter_ui_schema, true) ?: [];
            foreach ($ui as &$param) {
                if (($param['name'] ?? '') === 'p_option') {
                    $param['options'] = [
                        ['label' => 'Đặt cọc nhận trước', 'value' => 1, 'tooltip' => 'Đặt cọc có tháng thanh toán khác tháng dự kiến trả phòng'],
                        ['label' => 'Đặt cọc theo ngày đi', 'value' => 2, 'tooltip' => 'Đặt cọc của đăng ký/phòng có ngày đi trong kỳ'],
                        ['label' => 'Tất cả đặt cọc trong kỳ', 'value' => 3, 'tooltip' => 'Toàn bộ giao dịch đặt cọc phát sinh trong kỳ'],
                        ['label' => 'Đặt cọc chưa sử dụng', 'value' => 4, 'tooltip' => 'Đặt cọc chưa gắn hóa đơn thanh toán cuối kỳ'],
                        ['label' => 'Đặt cọc theo ngày đến', 'value' => 5, 'tooltip' => 'Đặt cọc của đăng ký/phòng có ngày đến trong kỳ'],
                    ];
                }
            }
            unset($param);
            $db->table('report_definitions')->where('id', $def->id)->update([
                'parameter_ui_schema' => json_encode($ui, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);
        }
    }

    private function updateSalespersonReports($db): void
    {
        $db->unprepared('DROP PROCEDURE IF EXISTS rpt_salesperson_revenue_summary');
        $db->unprepared(<<<'SQL'
CREATE PROCEDURE `rpt_salesperson_revenue_summary`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_filter_mode INT,
    IN p_sales_person VARCHAR(50),
    IN p_market_segment VARCHAR(50),
    IN p_company_id VARCHAR(50),
    IN p_group_by VARCHAR(20),
    IN p_view_by_time TINYINT,
    IN p_from_time VARCHAR(10),
    IN p_to_time VARCHAR(10)
)
    READS SQL DATA
BEGIN
    DECLARE v_prefix VARCHAR(50) DEFAULT '';
    DECLARE v_capacity DECIMAL(15,2) DEFAULT 0;
    DECLARE v_from_dt DATETIME;
    DECLARE v_to_dt DATETIME;

    SELECT COALESCE(prefix_booking_id, '') INTO v_prefix FROM hotel_settings ORDER BY id LIMIT 1;
    SELECT COUNT(*) * (DATEDIFF(COALESCE(p_to_date, CURRENT_DATE()), COALESCE(p_from_date, CURRENT_DATE())) + 1)
      INTO v_capacity FROM rooms WHERE COALESCE(is_internal, 0) = 0;
    SET v_capacity = GREATEST(v_capacity, 1);

    SET v_from_dt = CAST(CONCAT(CASE WHEN COALESCE(p_view_by_time, 0) = 1 THEN DATE_SUB(COALESCE(p_from_date, CURRENT_DATE()), INTERVAL 1 DAY) ELSE COALESCE(p_from_date, CURRENT_DATE()) END, ' ', COALESCE(NULLIF(p_from_time, ''), '00:00'), ':00') AS DATETIME);
    SET v_to_dt = CAST(CONCAT(COALESCE(p_to_date, CURRENT_DATE()), ' ', COALESCE(NULLIF(p_to_time, ''), '23:59'), ':59') AS DATETIME);

    DROP TEMPORARY TABLE IF EXISTS tmp_salesperson_revenue_base;
    CREATE TEMPORARY TABLE tmp_salesperson_revenue_base AS
    SELECT
        CONCAT(v_prefix, b.id) AS BookingCode,
        COALESCE(NULLIF(b.booking_name, ''), '') AS BookingName,
        DATE_FORMAT(b.arrival_date, '%d/%m/%Y') AS ArrivalDate,
        DATE_FORMAT(b.departure_date, '%d/%m/%Y') AS DepartureDate,
        CASE WHEN COALESCE(p_filter_mode, 1) = 1 THEN GREATEST(DATEDIFF(b.departure_date, b.arrival_date), 0) * (SELECT COUNT(*) FROM booking_rooms br0 WHERE br0.booking_id = b.id AND br0.status NOT IN (3,100)) ELSE COALESCE(rev.RoomNight, 0) END AS RoomNights,
        COALESCE(rev.FocRoomNights, 0) AS FocRoomNights,
        COALESCE((SELECT SUM(br1.adults + br1.children_qty + br1.babies) FROM booking_rooms br1 WHERE br1.booking_id = b.id AND br1.status NOT IN (3,100)), 0) AS GuestQty,
        COALESCE(NULLIF(c.name, ''), 'KHÁCH LẺ') AS CompanyName,
        COALESCE(NULLIF(m.name, ''), NULLIF(m.code, ''), '') AS MarketSegment,
        COALESCE(rev.RoomRevenue, 0) AS RoomRevenue,
        COALESCE(rev.FbRevenue, 0) AS FbRevenue,
        COALESCE(rev.OtherRevenue, 0) AS OtherRevenue,
        COALESCE(rev.RoomRevenue, 0) + COALESCE(rev.FbRevenue, 0) + COALESCE(rev.OtherRevenue, 0) AS TotalRevenue,
        COALESCE(NULLIF(b.sales_person, ''), '') AS SalesPersonCode,
        COALESCE(NULLIF(b.sales_person, ''), '') AS SalesPersonName,
        COALESCE(rev.HuRoomNights, 0) AS HuRoomNights,
        COALESCE(rev.OriginalAmount, 0) AS OriginalAmount
    FROM bookings b
    INNER JOIN registration_statuses rs ON (rs.id = b.registration_status_id OR rs.booking_status_id = b.registration_status_id) AND rs.is_availability = 1
    LEFT JOIN companies c ON c.id = b.company_id
    LEFT JOIN markets m ON m.id = b.market_id
    LEFT JOIN (
        SELECT x.booking_id,
               SUM(CASE WHEN x.ServiceId IN ('RM','EB','ER','LO','TB','DN','GN','HN','HT','LH','MR','MS','NB','TO','WS','BF') THEN x.Amount ELSE 0 END) AS RoomRevenue,
               SUM(CASE WHEN x.DepartmentId = 'FB' OR x.ServiceId = 'FB' THEN x.Amount ELSE 0 END) AS FbRevenue,
               SUM(CASE WHEN x.ServiceId NOT IN ('RM','EB','ER','LO','TB','DN','GN','HN','HT','LH','MR','MS','NB','TO','WS','BF','FB') AND COALESCE(x.DepartmentId, '') <> 'FB' THEN x.Amount ELSE 0 END) AS OtherRevenue,
               SUM(CASE WHEN x.ServiceId = 'RM' AND x.is_room_night = 1 THEN 1 ELSE 0 END) AS RoomNight,
               SUM(CASE WHEN x.ServiceId = 'RM' AND x.is_room_night = 1 AND (x.RateCode LIKE '%FOC%' OR (x.Amount = 0 AND x.RateCode NOT LIKE '%HU%')) THEN 1 ELSE 0 END) AS FocRoomNights,
               SUM(CASE WHEN x.ServiceId = 'RM' AND x.is_room_night = 1 AND x.RateCode LIKE '%HU%' THEN 1 ELSE 0 END) AS HuRoomNights,
               SUM(CASE WHEN x.ServiceId IN ('RM','EB','ER','LO','TB','DN','GN','HN','HT','LH','MR','MS','NB','TO','WS','BF') THEN x.OriginalAmount ELSE 0 END) AS OriginalAmount
        FROM (
            SELECT COALESCE(br.booking_id, NULLIF(sb.RegisterID2, 0)) AS booking_id, sb.ServiceId, sb.DepartmentId, COALESCE(sb.Amount, 0) AS Amount,
                   CASE WHEN rnb.is_room_night = 1 AND sb.ServiceId = 'RM' THEN 1 ELSE 0 END AS is_room_night,
                   COALESCE(rnb.rate_code, '') AS RateCode,
                   CASE WHEN sb.ServiceId IN ('RM','EB','ER','LO','TB','DN','GN','HN','HT','LH','MR','MS','NB','TO','WS','BF') THEN COALESCE(NULLIF(rnb.rate, 0), sb.Amount) ELSE 0 END AS OriginalAmount
            FROM service_bills sb
            LEFT JOIN booking_rooms br ON br.id = COALESCE(sb.RentalRoomId2, sb.RentalRoomId1)
            LEFT JOIN bookings bx ON bx.id = COALESCE(br.booking_id, NULLIF(sb.RegisterID2, 0))
            LEFT JOIN room_night_bills rnb ON rnb.bill_id = sb.Ma
            WHERE COALESCE(sb.Edit, 0) = 0 AND COALESCE(sb.Status, 1) <> 3
              AND (
                  (COALESCE(p_filter_mode, 1) = 1 AND DATE(COALESCE(rnb.date, sb.Date)) BETWEEN COALESCE(bx.arrival_date, DATE(COALESCE(rnb.date, sb.Date))) AND COALESCE(bx.departure_date, DATE(COALESCE(rnb.date, sb.Date))))
                  OR (COALESCE(p_filter_mode, 1) = 2 AND (
                      (COALESCE(p_view_by_time, 0) = 0 AND DATE(COALESCE(rnb.date, sb.Date)) BETWEEN COALESCE(p_from_date, CURRENT_DATE()) AND COALESCE(p_to_date, CURRENT_DATE()))
                      OR (COALESCE(p_view_by_time, 0) = 1 AND CAST(CONCAT(DATE(COALESCE(rnb.date, sb.Date)), ' ', COALESCE(NULLIF(sb.OpenTime, ''), '00:00'), ':00') AS DATETIME) BETWEEN v_from_dt AND v_to_dt)
                  ))
              )
        ) x
        WHERE x.booking_id IS NOT NULL
        GROUP BY x.booking_id
    ) rev ON rev.booking_id = b.id
    WHERE b.deleted_at IS NULL AND b.status NOT IN (3,4)
      AND ((COALESCE(p_filter_mode, 1) = 1 AND b.arrival_date BETWEEN COALESCE(p_from_date, CURRENT_DATE()) AND COALESCE(p_to_date, CURRENT_DATE())) OR (COALESCE(p_filter_mode, 1) = 2 AND rev.booking_id IS NOT NULL))
      AND (COALESCE(p_sales_person, '') = '' OR FIND_IN_SET(COALESCE(b.sales_person, ''), REPLACE(p_sales_person, ' ', '')) > 0)
      AND (COALESCE(p_market_segment, '') = '' OR CAST(b.market_id AS CHAR) = p_market_segment OR m.code = p_market_segment)
      AND (COALESCE(p_company_id, '') = '' OR p_company_id = '0' OR CAST(b.company_id AS CHAR) = p_company_id);

    SELECT SalesPersonCode, SalesPersonName, ROUND(SUM(RoomNights) * 100 / v_capacity, 2) AS OccupancyRate, SUM(RoomNights) AS RoomNights, SUM(GuestQty) AS GuestQty, CASE WHEN SUM(RoomNights) > 0 THEN ROUND(SUM(RoomRevenue) / SUM(RoomNights), 0) ELSE 0 END AS ActualADR, CASE WHEN SUM(RoomNights - FocRoomNights - HuRoomNights) > 0 THEN ROUND(SUM(OriginalAmount) / SUM(RoomNights - FocRoomNights - HuRoomNights), 0) ELSE 0 END AS RackADR, SUM(RoomRevenue) AS RoomRevenue, SUM(FbRevenue) AS FbRevenue, SUM(OtherRevenue) AS OtherRevenue, SUM(RoomRevenue + FbRevenue + OtherRevenue) AS TotalRevenue FROM tmp_salesperson_revenue_base GROUP BY SalesPersonCode, SalesPersonName ORDER BY TotalRevenue DESC, SalesPersonName;
    DROP TEMPORARY TABLE IF EXISTS tmp_salesperson_revenue_base;
END
SQL);

        $db->unprepared('DROP PROCEDURE IF EXISTS rpt_salesperson_revenue_detail');
        $db->unprepared(<<<'SQL'
CREATE PROCEDURE `rpt_salesperson_revenue_detail`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_filter_mode INT,
    IN p_sales_person VARCHAR(50),
    IN p_market_segment VARCHAR(50),
    IN p_company_id VARCHAR(50),
    IN p_group_by VARCHAR(20),
    IN p_view_by_time TINYINT,
    IN p_from_time VARCHAR(10),
    IN p_to_time VARCHAR(10)
)
    READS SQL DATA
BEGIN
    DECLARE v_prefix VARCHAR(50) DEFAULT '';
    DECLARE v_from_dt DATETIME;
    DECLARE v_to_dt DATETIME;

    SELECT COALESCE(prefix_booking_id, '') INTO v_prefix FROM hotel_settings ORDER BY id LIMIT 1;
    SET v_from_dt = CAST(CONCAT(CASE WHEN COALESCE(p_view_by_time, 0) = 1 THEN DATE_SUB(COALESCE(p_from_date, CURRENT_DATE()), INTERVAL 1 DAY) ELSE COALESCE(p_from_date, CURRENT_DATE()) END, ' ', COALESCE(NULLIF(p_from_time, ''), '00:00'), ':00') AS DATETIME);
    SET v_to_dt = CAST(CONCAT(COALESCE(p_to_date, CURRENT_DATE()), ' ', COALESCE(NULLIF(p_to_time, ''), '23:59'), ':59') AS DATETIME);

    SELECT
        CONCAT(v_prefix, b.id) AS BookingCode,
        COALESCE(NULLIF(b.booking_name, ''), '') AS BookingName,
        DATE_FORMAT(b.arrival_date, '%d/%m/%Y') AS ArrivalDate,
        DATE_FORMAT(b.departure_date, '%d/%m/%Y') AS DepartureDate,
        CASE WHEN COALESCE(p_filter_mode, 1) = 1 THEN GREATEST(DATEDIFF(b.departure_date, b.arrival_date), 0) * (SELECT COUNT(*) FROM booking_rooms br0 WHERE br0.booking_id = b.id AND br0.status NOT IN (3,100)) ELSE COALESCE(rev.RoomNight, 0) END AS RoomNights,
        COALESCE(rev.FocRoomNights, 0) AS FocRoomNights,
        COALESCE((SELECT SUM(br1.adults + br1.children_qty + br1.babies) FROM booking_rooms br1 WHERE br1.booking_id = b.id AND br1.status NOT IN (3,100)), 0) AS GuestQty,
        COALESCE(NULLIF(c.name, ''), 'KHÁCH LẺ') AS CompanyName,
        COALESCE(NULLIF(m.name, ''), NULLIF(m.code, ''), '') AS MarketSegment,
        COALESCE(rev.RoomRevenue, 0) AS RoomRevenue,
        COALESCE(rev.FbRevenue, 0) AS FbRevenue,
        COALESCE(rev.OtherRevenue, 0) AS OtherRevenue,
        COALESCE(rev.RoomRevenue, 0) + COALESCE(rev.FbRevenue, 0) + COALESCE(rev.OtherRevenue, 0) AS TotalRevenue,
        COALESCE(NULLIF(b.sales_person, ''), '') AS SalesPersonName
    FROM bookings b
    INNER JOIN registration_statuses rs ON (rs.id = b.registration_status_id OR rs.booking_status_id = b.registration_status_id) AND rs.is_availability = 1
    LEFT JOIN companies c ON c.id = b.company_id
    LEFT JOIN markets m ON m.id = b.market_id
    LEFT JOIN (
        SELECT x.booking_id,
               SUM(CASE WHEN x.ServiceId IN ('RM','EB','ER','LO','TB','DN','GN','HN','HT','LH','MR','MS','NB','TO','WS','BF') THEN x.Amount ELSE 0 END) AS RoomRevenue,
               SUM(CASE WHEN x.DepartmentId = 'FB' OR x.ServiceId = 'FB' THEN x.Amount ELSE 0 END) AS FbRevenue,
               SUM(CASE WHEN x.ServiceId NOT IN ('RM','EB','ER','LO','TB','DN','GN','HN','HT','LH','MR','MS','NB','TO','WS','BF','FB') AND COALESCE(x.DepartmentId, '') <> 'FB' THEN x.Amount ELSE 0 END) AS OtherRevenue,
               SUM(CASE WHEN x.ServiceId = 'RM' AND x.is_room_night = 1 THEN 1 ELSE 0 END) AS RoomNight,
               SUM(CASE WHEN x.ServiceId = 'RM' AND x.is_room_night = 1 AND (x.RateCode LIKE '%FOC%' OR (x.Amount = 0 AND x.RateCode NOT LIKE '%HU%')) THEN 1 ELSE 0 END) AS FocRoomNights
        FROM (
            SELECT COALESCE(br.booking_id, NULLIF(sb.RegisterID2, 0)) AS booking_id, sb.ServiceId, sb.DepartmentId, COALESCE(sb.Amount, 0) AS Amount,
                   CASE WHEN rnb.is_room_night = 1 AND sb.ServiceId = 'RM' THEN 1 ELSE 0 END AS is_room_night,
                   COALESCE(rnb.rate_code, '') AS RateCode
            FROM service_bills sb
            LEFT JOIN booking_rooms br ON br.id = COALESCE(sb.RentalRoomId2, sb.RentalRoomId1)
            LEFT JOIN bookings bx ON bx.id = COALESCE(br.booking_id, NULLIF(sb.RegisterID2, 0))
            LEFT JOIN room_night_bills rnb ON rnb.bill_id = sb.Ma
            WHERE COALESCE(sb.Edit, 0) = 0 AND COALESCE(sb.Status, 1) <> 3
              AND (
                  (COALESCE(p_filter_mode, 1) = 1 AND DATE(COALESCE(rnb.date, sb.Date)) BETWEEN COALESCE(bx.arrival_date, DATE(COALESCE(rnb.date, sb.Date))) AND COALESCE(bx.departure_date, DATE(COALESCE(rnb.date, sb.Date))))
                  OR (COALESCE(p_filter_mode, 1) = 2 AND (
                      (COALESCE(p_view_by_time, 0) = 0 AND DATE(COALESCE(rnb.date, sb.Date)) BETWEEN COALESCE(p_from_date, CURRENT_DATE()) AND COALESCE(p_to_date, CURRENT_DATE()))
                      OR (COALESCE(p_view_by_time, 0) = 1 AND CAST(CONCAT(DATE(COALESCE(rnb.date, sb.Date)), ' ', COALESCE(NULLIF(sb.OpenTime, ''), '00:00'), ':00') AS DATETIME) BETWEEN v_from_dt AND v_to_dt)
                  ))
              )
        ) x
        WHERE x.booking_id IS NOT NULL
        GROUP BY x.booking_id
    ) rev ON rev.booking_id = b.id
    WHERE b.deleted_at IS NULL AND b.status NOT IN (3,4)
      AND ((COALESCE(p_filter_mode, 1) = 1 AND b.arrival_date BETWEEN COALESCE(p_from_date, CURRENT_DATE()) AND COALESCE(p_to_date, CURRENT_DATE())) OR (COALESCE(p_filter_mode, 1) = 2 AND rev.booking_id IS NOT NULL))
      AND (COALESCE(p_sales_person, '') = '' OR FIND_IN_SET(COALESCE(b.sales_person, ''), REPLACE(p_sales_person, ' ', '')) > 0)
      AND (COALESCE(p_market_segment, '') = '' OR CAST(b.market_id AS CHAR) = p_market_segment OR m.code = p_market_segment)
      AND (COALESCE(p_company_id, '') = '' OR p_company_id = '0' OR CAST(b.company_id AS CHAR) = p_company_id)
    ORDER BY SalesPersonName, ArrivalDate, BookingCode;
END
SQL);

        foreach (['rpt_salesperson_revenue_summary', 'rpt_salesperson_revenue_detail'] as $proc) {
            $ds = $db->table('report_data_sources')->where('object_name', $proc)->first();
            if ($ds) {
                $params = json_decode((string) $ds->parameter_schema, true) ?: [];
                $names = array_column($params, 'name');
                if (! in_array('p_view_by_time', $names, true)) {
                    $params[] = ['name' => 'p_view_by_time', 'mode' => 'IN', 'data_type' => 'tinyint'];
                }
                if (! in_array('p_from_time', $names, true)) {
                    $params[] = ['name' => 'p_from_time', 'mode' => 'IN', 'data_type' => 'varchar'];
                }
                if (! in_array('p_to_time', $names, true)) {
                    $params[] = ['name' => 'p_to_time', 'mode' => 'IN', 'data_type' => 'varchar'];
                }
                $db->table('report_data_sources')->where('id', $ds->id)->update([
                    'parameter_schema' => json_encode($params, JSON_UNESCAPED_UNICODE),
                    'updated_at' => now(),
                ]);
            }
        }

        foreach (['SALESPERSON_REVENUE_SUMMARY', 'SALESPERSON_REVENUE_DETAIL'] as $code) {
            $def = $db->table('report_definitions')->where('code', $code)->first();
            if ($def) {
                $ui = json_decode((string) $def->parameter_ui_schema, true) ?: [];
                $uiNames = array_column($ui, 'name');
                if (! in_array('p_view_by_time', $uiNames, true)) {
                    $ui[] = [
                        'name' => 'p_view_by_time',
                        'label' => 'Xem theo khung giờ',
                        'control' => 'checkbox',
                        'default' => 0,
                        'cascade_default_times' => [
                            'from' => 'p_from_time',
                            'to' => 'p_to_time',
                            'default_from' => '14:00',
                            'default_to' => '13:59',
                            'always' => false,
                            'always' => true,
                        ],
                    ];
                }
                if (! in_array('p_from_time', $uiNames, true)) {
                    $ui[] = ['name' => 'p_from_time', 'label' => 'Từ giờ', 'control' => 'text', 'default' => '00:00'];
                }
                if (! in_array('p_to_time', $uiNames, true)) {
                    $ui[] = ['name' => 'p_to_time', 'label' => 'Đến giờ', 'control' => 'text', 'default' => '23:59'];
                }
                $db->table('report_definitions')->where('id', $def->id)->update([
                    'parameter_ui_schema' => json_encode($ui, JSON_UNESCAPED_UNICODE),
                    'updated_at' => now(),
                ]);
            }
        }
    }
};
