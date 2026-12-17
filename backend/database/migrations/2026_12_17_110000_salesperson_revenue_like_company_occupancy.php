<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Báo cáo tổng hợp / chi tiết doanh thu theo người bán (dòng 168) lấy số giống Báo cáo công suất công ty
 * (hệ thống cũ sp_155 / sp_158 / sp_055 cùng dùng func_054): số chụp Sang ngày cho ngày đã qua, bill đã post
 * + tiền dự kiến cho hôm nay / tương lai, rồi gom theo người bán của đăng ký.
 * - Theo đêm phòng ở: các ngày trong kỳ báo cáo (= Công suất công ty, gom theo người bán).
 * - Theo ngày đến (Army): đăng ký có ngày đến trong kỳ, lấy cả kỳ lưu trú của đăng ký đó.
 *
 * rpt_company_occupancy_items = phần tính số theo ngày của rpt_company_occupancy, sinh ra từ chính store đó
 * lúc chạy migration để 2 báo cáo luôn cùng một cách tính. Sửa phần này của Công suất công ty thì chạy lại
 * migration (hoặc sinh lại) để cập nhật theo.
 */
return new class extends Migration
{
    /** Bản trước migration này (để rollback). */
    private const OLD_SUMMARY = <<<'SQL'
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
    LEFT JOIN registration_statuses rs ON (rs.id = b.registration_status_id OR rs.booking_status_id = b.registration_status_id)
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
            SELECT COALESCE(br.booking_id, NULLIF(sb.RegisterID2, 0), NULLIF(sb.RegisterID1, 0)) AS booking_id, sb.ServiceId, sb.DepartmentId,
                   CASE WHEN rnb.bill_id IS NOT NULL AND sb.ServiceId = 'RM' THEN COALESCE(rnb.rate, 0) ELSE COALESCE(sb.Amount, 0) END AS Amount,
                   CASE WHEN rnb.is_room_night = 1 AND sb.ServiceId = 'RM' THEN 1 ELSE 0 END AS is_room_night,
                   COALESCE(rnb.rate_code, '') AS RateCode,
                   CASE WHEN sb.ServiceId IN ('RM','EB','ER','LO','TB','DN','GN','HN','HT','LH','MR','MS','NB','TO','WS','BF') THEN COALESCE(NULLIF(rnb.rate, 0), sb.Amount) ELSE 0 END AS OriginalAmount
            FROM service_bills sb
            LEFT JOIN booking_rooms br ON br.id = COALESCE(NULLIF(TRIM(sb.RentalRoomId1), ''), NULLIF(TRIM(sb.RentalRoomId2), ''))
            LEFT JOIN bookings bx ON bx.id = COALESCE(br.booking_id, NULLIF(sb.RegisterID2, 0), NULLIF(sb.RegisterID1, 0))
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
      AND COALESCE(rs.is_availability, 1) = 1
      AND ((COALESCE(p_filter_mode, 1) = 1 AND b.arrival_date BETWEEN COALESCE(p_from_date, CURRENT_DATE()) AND COALESCE(p_to_date, CURRENT_DATE())) OR (COALESCE(p_filter_mode, 1) = 2 AND rev.booking_id IS NOT NULL))
      AND (COALESCE(p_sales_person, '') = '' OR FIND_IN_SET(COALESCE(b.sales_person, ''), REPLACE(p_sales_person, ' ', '')) > 0)
      AND (COALESCE(p_market_segment, '') = '' OR CAST(b.market_id AS CHAR) = p_market_segment OR m.code = p_market_segment)
      AND (COALESCE(p_company_id, '') = '' OR p_company_id = '0' OR CAST(b.company_id AS CHAR) = p_company_id);

    SELECT SalesPersonCode, SalesPersonName, ROUND(SUM(RoomNights) * 100 / v_capacity, 2) AS OccupancyRate, SUM(RoomNights) AS RoomNights, SUM(GuestQty) AS GuestQty, CASE WHEN SUM(RoomNights) > 0 THEN ROUND(SUM(RoomRevenue) / SUM(RoomNights), 0) ELSE 0 END AS ActualADR, CASE WHEN SUM(RoomNights - FocRoomNights - HuRoomNights) > 0 THEN ROUND(SUM(OriginalAmount) / SUM(RoomNights - FocRoomNights - HuRoomNights), 0) ELSE 0 END AS RackADR, SUM(RoomRevenue) AS RoomRevenue, SUM(FbRevenue) AS FbRevenue, SUM(OtherRevenue) AS OtherRevenue, SUM(RoomRevenue + FbRevenue + OtherRevenue) AS TotalRevenue FROM tmp_salesperson_revenue_base GROUP BY SalesPersonCode, SalesPersonName ORDER BY TotalRevenue DESC, SalesPersonName;
    DROP TEMPORARY TABLE IF EXISTS tmp_salesperson_revenue_base;
END
SQL;

    private const OLD_DETAIL = <<<'SQL'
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
    LEFT JOIN registration_statuses rs ON (rs.id = b.registration_status_id OR rs.booking_status_id = b.registration_status_id)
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
            SELECT COALESCE(br.booking_id, NULLIF(sb.RegisterID2, 0), NULLIF(sb.RegisterID1, 0)) AS booking_id, sb.ServiceId, sb.DepartmentId,
                   CASE WHEN rnb.bill_id IS NOT NULL AND sb.ServiceId = 'RM' THEN COALESCE(rnb.rate, 0) ELSE COALESCE(sb.Amount, 0) END AS Amount,
                   CASE WHEN rnb.is_room_night = 1 AND sb.ServiceId = 'RM' THEN 1 ELSE 0 END AS is_room_night,
                   COALESCE(rnb.rate_code, '') AS RateCode
            FROM service_bills sb
            LEFT JOIN booking_rooms br ON br.id = COALESCE(NULLIF(TRIM(sb.RentalRoomId1), ''), NULLIF(TRIM(sb.RentalRoomId2), ''))
            LEFT JOIN bookings bx ON bx.id = COALESCE(br.booking_id, NULLIF(sb.RegisterID2, 0), NULLIF(sb.RegisterID1, 0))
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
      AND COALESCE(rs.is_availability, 1) = 1
      AND ((COALESCE(p_filter_mode, 1) = 1 AND b.arrival_date BETWEEN COALESCE(p_from_date, CURRENT_DATE()) AND COALESCE(p_to_date, CURRENT_DATE())) OR (COALESCE(p_filter_mode, 1) = 2 AND rev.booking_id IS NOT NULL))
      AND (COALESCE(p_sales_person, '') = '' OR FIND_IN_SET(COALESCE(b.sales_person, ''), REPLACE(p_sales_person, ' ', '')) > 0)
      AND (COALESCE(p_market_segment, '') = '' OR CAST(b.market_id AS CHAR) = p_market_segment OR m.code = p_market_segment)
      AND (COALESCE(p_company_id, '') = '' OR p_company_id = '0' OR CAST(b.company_id AS CHAR) = p_company_id)
    ORDER BY SalesPersonName, ArrivalDate, BookingCode;
END
SQL;

    public function up(): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql') {
            return;
        }

        $source = $db->selectOne('SHOW CREATE PROCEDURE `rpt_company_occupancy`', [], false);
        $sqlMode = (string) $source->sql_mode;
        $items = self::itemsProcedure((string) ($source->{'Create Procedure'} ?? ''));

        $session = $db->selectOne('SELECT @@SESSION.sql_mode AS sql_mode', [], false)->sql_mode;
        try {
            $db->statement('SET SESSION sql_mode = ?', [$sqlMode]);
            $db->unprepared('DROP PROCEDURE IF EXISTS `rpt_company_occupancy_items`');
            $db->unprepared($items);
            $db->unprepared('DROP PROCEDURE IF EXISTS `rpt_salesperson_revenue_summary`');
            $db->unprepared(self::salespersonProcedure('rpt_salesperson_revenue_summary', true));
            $db->unprepared('DROP PROCEDURE IF EXISTS `rpt_salesperson_revenue_detail`');
            $db->unprepared(self::salespersonProcedure('rpt_salesperson_revenue_detail', false));
        } finally {
            $db->statement('SET SESSION sql_mode = ?', [$session]);
        }
    }

    public function down(): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql') {
            return;
        }

        $db->unprepared('DROP PROCEDURE IF EXISTS `rpt_company_occupancy_items`');
        foreach (['rpt_salesperson_revenue_summary', 'rpt_salesperson_revenue_detail'] as $name) {
            $db->unprepared('DROP PROCEDURE IF EXISTS `'.$name.'`');
            $db->unprepared($name === 'rpt_salesperson_revenue_summary' ? self::OLD_SUMMARY : self::OLD_DETAIL);
        }
    }

    /** Phần đầu rpt_company_occupancy (lịch + tmp_company_occ_items), giữ nguyên tham số. */
    public static function itemsProcedure(string $definition): string
    {
        $definition = str_replace("\r\n", "\n", $definition);
        $definition = (string) preg_replace('/^CREATE\s+DEFINER=\S+\s+PROCEDURE/', 'CREATE PROCEDURE', $definition);
        $definition = str_replace('PROCEDURE `rpt_company_occupancy`(', 'PROCEDURE `rpt_company_occupancy_items`(', $definition);
        $end = "\n    DROP TEMPORARY TABLE IF EXISTS tmp_company_occ_days;\n    CREATE TEMPORARY TABLE tmp_company_occ_days AS";
        if (substr_count($definition, 'PROCEDURE `rpt_company_occupancy_items`(') !== 1 || substr_count($definition, $end) !== 1
            || ! str_contains($definition, 'INSERT INTO tmp_company_occ_items')) {
            throw new RuntimeException('Unexpected SQL in rpt_company_occupancy. No report procedures have been changed.');
        }

        return substr($definition, 0, strpos($definition, $end))."\nEND";
    }

    public static function salespersonProcedure(string $name, bool $summary): string
    {
        $output = $summary ? <<<'SQL'
    SELECT SalesPersonCode, SalesPersonName,
           ROUND(SUM(RoomNight) * 100 / v_capacity, 2) AS OccupancyRate,
           SUM(RoomNight) AS RoomNights, SUM(GuestQty) AS GuestQty,
           ROUND(CASE WHEN SUM(RoomNight) = 0 THEN 0 ELSE SUM(TotalByDate) / SUM(RoomNight) END, 0) AS ActualADR,
           ROUND(CASE WHEN SUM(RoomNight - FocRoomNights - HuRoomNights) = 0 THEN 0 ELSE SUM(OriginalTotal) / SUM(RoomNight - FocRoomNights - HuRoomNights) END, 0) AS RackADR,
           ROUND(SUM(RoomRevenue), 0) AS RoomRevenue, ROUND(SUM(FbRevenue), 0) AS FbRevenue, ROUND(SUM(OtherRevenue), 0) AS OtherRevenue,
           ROUND(SUM(RoomRevenue + FbRevenue + OtherRevenue), 0) AS TotalRevenue
      FROM tmp_salesperson_revenue_base
     GROUP BY SalesPersonCode, SalesPersonName
     ORDER BY TotalRevenue DESC, SalesPersonName;
SQL : <<<'SQL'
    SELECT BookingCode, BookingName, DATE_FORMAT(ArrivalDate, '%d/%m/%Y') AS ArrivalDate, DATE_FORMAT(DepartureDate, '%d/%m/%Y') AS DepartureDate,
           RoomNight AS RoomNights, FocRoomNights, GuestQty, CompanyName, MarketSegment,
           ROUND(RoomRevenue, 0) AS RoomRevenue, ROUND(FbRevenue, 0) AS FbRevenue, ROUND(OtherRevenue, 0) AS OtherRevenue,
           ROUND(RoomRevenue + FbRevenue + OtherRevenue, 0) AS TotalRevenue, SalesPersonName
      FROM tmp_salesperson_revenue_base
     ORDER BY SalesPersonName, tmp_salesperson_revenue_base.ArrivalDate, BookingId;
SQL;

        return <<<SQL
CREATE PROCEDURE `{$name}`(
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
    -- Số liệu lấy giống Báo cáo công suất công ty (rpt_company_occupancy_items), gom theo người bán của đăng ký.
    -- Theo đêm phòng ở: các ngày trong kỳ. Theo ngày đến: đăng ký có ngày đến trong kỳ, lấy cả kỳ lưu trú.
    DECLARE v_from DATE DEFAULT COALESCE(p_from_date, CURRENT_DATE());
    DECLARE v_to DATE DEFAULT COALESCE(p_to_date, p_from_date, CURRENT_DATE());
    DECLARE v_mode INT DEFAULT COALESCE(p_filter_mode, 1);
    DECLARE v_prefix VARCHAR(50) DEFAULT '';
    DECLARE v_capacity DECIMAL(18,2) DEFAULT 1;
    DECLARE v_stay_from DATE DEFAULT NULL;
    DECLARE v_stay_to DATE DEFAULT NULL;

    IF v_to < v_from THEN SET v_to = v_from; END IF;
    SELECT COALESCE(prefix_booking_id, '') INTO v_prefix FROM hotel_settings ORDER BY id LIMIT 1;

    -- Phòng sẵn sàng bán của kỳ báo cáo (như Công suất công ty)
    CALL rpt_company_occupancy_items(v_from, v_to, '', p_company_id, p_market_segment, '', 'none', 1);
    SELECT GREATEST(COALESCE(SUM(room_available), 0), 1) INTO v_capacity FROM tmp_company_occ_calendar;

    DROP TEMPORARY TABLE IF EXISTS tmp_salesperson_bookings;
    CREATE TEMPORARY TABLE tmp_salesperson_bookings (booking_id BIGINT PRIMARY KEY);
    IF v_mode = 1 THEN
        INSERT INTO tmp_salesperson_bookings
        SELECT b.id FROM bookings b
         WHERE b.deleted_at IS NULL AND b.status NOT IN (3, 4) AND b.arrival_date BETWEEN v_from AND v_to;
        SELECT MIN(b.arrival_date), MAX(GREATEST(b.arrival_date, b.departure_date)) INTO v_stay_from, v_stay_to
          FROM bookings b
         WHERE b.deleted_at IS NULL AND b.status NOT IN (3, 4) AND b.arrival_date BETWEEN v_from AND v_to;
        IF v_stay_from IS NOT NULL THEN
            CALL rpt_company_occupancy_items(v_stay_from, v_stay_to, '', p_company_id, p_market_segment, '', 'none', 1);
        ELSE
            DELETE FROM tmp_company_occ_items;
        END IF;
    END IF;

    DROP TEMPORARY TABLE IF EXISTS tmp_salesperson_revenue_base;
    CREATE TEMPORARY TABLE tmp_salesperson_revenue_base AS
    SELECT i.BookingId, CONCAT(v_prefix, i.BookingId) AS BookingCode, COALESCE(NULLIF(b.booking_name, ''), '') AS BookingName,
           b.arrival_date AS ArrivalDate, b.departure_date AS DepartureDate,
           COALESCE(NULLIF(b.sales_person, ''), '') AS SalesPersonCode, COALESCE(NULLIF(b.sales_person, ''), '') AS SalesPersonName,
           MAX(i.CompanyName) AS CompanyName, MAX(i.MarketName) AS MarketSegment,
           SUM(i.RoomNight) AS RoomNight, SUM(i.GuestQty) AS GuestQty, SUM(i.FocRoomNights) AS FocRoomNights, SUM(i.HuRoomNights) AS HuRoomNights,
           SUM(i.RoomRevenue + i.ExtraBedRevenue + i.ExtraRollawayRevenue) AS RoomRevenue, SUM(i.FbRevenue) AS FbRevenue, SUM(i.OtherRevenue) AS OtherRevenue,
           SUM(i.TotalByDate) AS TotalByDate, SUM(i.OriginalTotal) AS OriginalTotal
      FROM tmp_company_occ_items i
      INNER JOIN bookings b ON b.id = i.BookingId
      LEFT JOIN tmp_salesperson_bookings f ON f.booking_id = i.BookingId
     WHERE (v_mode <> 1 OR f.booking_id IS NOT NULL)
       AND (COALESCE(p_sales_person, '') = '' OR FIND_IN_SET(COALESCE(b.sales_person, ''), REPLACE(p_sales_person, ' ', '')) > 0)
     GROUP BY i.BookingId, b.booking_name, b.arrival_date, b.departure_date, b.sales_person
    HAVING SUM(i.RoomNight) <> 0 OR SUM(i.RoomRevenue + i.ExtraBedRevenue + i.ExtraRollawayRevenue + i.FbRevenue + i.OtherRevenue) <> 0;

{$output}

    DROP TEMPORARY TABLE IF EXISTS tmp_salesperson_revenue_base;
    DROP TEMPORARY TABLE IF EXISTS tmp_salesperson_bookings;
    DROP TEMPORARY TABLE IF EXISTS tmp_company_occ_items;
    DROP TEMPORARY TABLE IF EXISTS tmp_company_occ_calendar;
END
SQL;
    }
};
