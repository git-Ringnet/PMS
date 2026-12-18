<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        $now = now();

        $this->updateRevenueArmy($now);
        $this->updateRevenueByDepartureDate($now);
        $this->updateDailySummary($now);
        $this->updateSalespersonRevenueReports($now);
    }

    private function updateRevenueArmy($now): void
    {
        DB::unprepared('DROP PROCEDURE IF EXISTS `rpt_revenue_army`');
        DB::unprepared(<<<'SQL'
CREATE PROCEDURE rpt_revenue_army(
    IN p_date VARCHAR(20),
    IN p_company_id VARCHAR(50),
    IN p_booking_id VARCHAR(50)
)
READS SQL DATA
BEGIN
    DECLARE v_report_date DATE;
    DECLARE v_system_date DATE;
    DECLARE v_prefix VARCHAR(30) DEFAULT '';

    SET v_report_date = CASE
        WHEN p_date LIKE '%/%' THEN STR_TO_DATE(LEFT(p_date, 10), '%d/%m/%Y')
        ELSE CAST(LEFT(p_date, 10) AS DATE)
    END;
    SELECT COALESCE(prefix_booking_id, '') INTO v_prefix FROM hotel_settings ORDER BY id LIMIT 1;
    SELECT COALESCE(MAX(DATE(system_date)), CURRENT_DATE()) INTO v_system_date FROM system_date_rolls;

    DROP TEMPORARY TABLE IF EXISTS tmp_ra_day_billed;
    CREATE TEMPORARY TABLE tmp_ra_day_billed (
        booking_id BIGINT NOT NULL PRIMARY KEY
    ) AS
    SELECT DISTINCT COALESCE(br2.booking_id, br1.booking_id, NULLIF(sb.RegisterID2, 0), NULLIF(sb.RegisterId1, 0)) AS booking_id
    FROM service_bills sb
    LEFT JOIN booking_rooms br2 ON br2.id = sb.RentalRoomId2
    LEFT JOIN booking_rooms br1 ON br1.id = sb.RentalRoomId1
    WHERE COALESCE(sb.Edit, 0) = 0
      AND sb.Date >= CAST(v_report_date AS DATETIME)
      AND sb.Date < DATE_ADD(CAST(v_report_date AS DATETIME), INTERVAL 1 DAY)
      AND COALESCE(br2.booking_id, br1.booking_id, NULLIF(sb.RegisterID2, 0), NULLIF(sb.RegisterId1, 0)) IS NOT NULL;

    DROP TEMPORARY TABLE IF EXISTS tmp_ra_bookings;
    CREATE TEMPORARY TABLE tmp_ra_bookings (
        booking_id BIGINT NOT NULL PRIMARY KEY,
        booking_name TEXT NULL,
        arrival_date DATE NULL,
        departure_date DATE NULL,
        room_count INT NOT NULL DEFAULT 0,
        company_name TEXT NULL
    ) AS
    WITH cand_bookings AS (
        SELECT b.id, b.booking_name, b.arrival_date, b.departure_date, b.num_of_days, b.company_id
        FROM bookings b
        LEFT JOIN tmp_ra_day_billed billed ON billed.booking_id = b.id
        WHERE b.deleted_at IS NULL
          AND (
              (v_report_date BETWEEN b.arrival_date AND COALESCE(b.departure_date, DATE_ADD(b.arrival_date, INTERVAL COALESCE(b.num_of_days, 0) DAY)) AND COALESCE(b.status, 0) <> 3)
              OR billed.booking_id IS NOT NULL
          )
          AND (COALESCE(TRIM(p_company_id), '') IN ('', '0') OR CAST(b.company_id AS CHAR) = TRIM(p_company_id))
          AND (
              COALESCE(TRIM(p_booking_id), '') IN ('', '0')
              OR CAST(b.id AS CHAR) = TRIM(p_booking_id)
              OR CONCAT(v_prefix, CAST(b.id AS CHAR)) = TRIM(p_booking_id)
          )
    ), room_agg AS (
        SELECT
            br.booking_id,
            COUNT(br.room_number) AS room_count,
            GROUP_CONCAT(br.room_number ORDER BY br.room_number SEPARATOR ', ') AS room_string
        FROM booking_rooms br
        INNER JOIN cand_bookings cb ON cb.id = br.booking_id
        WHERE br.deleted_at IS NULL AND COALESCE(br.status, 0) IN (0, 1, 2, 4, 100)
        GROUP BY br.booking_id
    )
    SELECT
        cb.id AS booking_id,
        CONCAT(
            COALESCE(cb.booking_name, ''),
            CASE WHEN COALESCE(ra.room_count, 0) = 0 OR COALESCE(ra.room_string, '') = '' THEN '' ELSE CONCAT(' - ', ra.room_string) END
        ) AS booking_name,
        cb.arrival_date,
        COALESCE(cb.departure_date, DATE_ADD(cb.arrival_date, INTERVAL COALESCE(cb.num_of_days, 0) DAY)) AS departure_date,
        COALESCE(ra.room_count, 0) AS room_count,
        COALESCE(c.name, c.trading_name, c.code, 'KHÁCH LẺ') AS company_name
    FROM cand_bookings cb
    LEFT JOIN room_agg ra ON ra.booking_id = cb.id
    LEFT JOIN companies c ON c.id = cb.company_id;

    DROP TEMPORARY TABLE IF EXISTS tmp_ra_rooms;
    CREATE TEMPORARY TABLE tmp_ra_rooms (
        room_id VARCHAR(50) COLLATE utf8mb4_unicode_ci NOT NULL PRIMARY KEY,
        booking_id BIGINT NOT NULL,
        arrival_date DATE NULL,
        end_date DATE NULL,
        rate DECIMAL(18,2) NOT NULL DEFAULT 0,
        status INT NOT NULL DEFAULT 0,
        KEY idx_ra_rooms_bk (booking_id)
    ) AS
    SELECT
        br.id AS room_id,
        br.booking_id,
        br.arrival_date,
        COALESCE(br.CheckoutDate, br.departure_date, eb.departure_date) AS end_date,
        COALESCE(br.rate, 0) AS rate,
        COALESCE(br.status, 0) AS status
    FROM booking_rooms br
    INNER JOIN tmp_ra_bookings eb ON eb.booking_id = br.booking_id
    WHERE br.deleted_at IS NULL;

    DROP TEMPORARY TABLE IF EXISTS tmp_ra_bills;
    CREATE TEMPORARY TABLE tmp_ra_bills (
        Ma BIGINT UNSIGNED NOT NULL PRIMARY KEY,
        ServiceId VARCHAR(32) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
        rev_date DATE NULL,
        raw_total_amt0 DECIMAL(18,2) NULL,
        raw_amount DECIMAL(18,2) NULL,
        RegisterId1 BIGINT NULL,
        RegisterID2 BIGINT NULL,
        RentalRoomId1 VARCHAR(50) COLLATE utf8mb4_unicode_ci NULL,
        RentalRoomId2 VARCHAR(50) COLLATE utf8mb4_unicode_ci NULL,
        room1_booking_id BIGINT NULL,
        room2_booking_id BIGINT NULL
    );

    INSERT IGNORE INTO tmp_ra_bills
    SELECT sb.Ma, UPPER(COALESCE(sb.ServiceId, '')), DATE(sb.Date), sb.TotalAmount0, sb.Amount,
           sb.RegisterId1, sb.RegisterID2,
           NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0'),
           NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0'),
           NULL, NULL
    FROM service_bills sb
    INNER JOIN tmp_ra_bookings eb ON eb.booking_id = sb.RegisterID2
    WHERE COALESCE(sb.Edit, 0) = 0 AND sb.Date < DATE_ADD(CAST(v_report_date AS DATETIME), INTERVAL 1 DAY);

    INSERT IGNORE INTO tmp_ra_bills
    SELECT sb.Ma, UPPER(COALESCE(sb.ServiceId, '')), DATE(sb.Date), sb.TotalAmount0, sb.Amount,
           sb.RegisterId1, sb.RegisterID2,
           NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0'),
           NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0'),
           NULL, NULL
    FROM service_bills sb
    INNER JOIN tmp_ra_bookings eb ON eb.booking_id = sb.RegisterId1
    WHERE COALESCE(sb.Edit, 0) = 0 AND sb.Date < DATE_ADD(CAST(v_report_date AS DATETIME), INTERVAL 1 DAY);

    INSERT IGNORE INTO tmp_ra_bills
    SELECT sb.Ma, UPPER(COALESCE(sb.ServiceId, '')), DATE(sb.Date), sb.TotalAmount0, sb.Amount,
           sb.RegisterId1, sb.RegisterID2,
           NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0'),
           NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0'),
           r.booking_id, NULL
    FROM service_bills sb
    INNER JOIN tmp_ra_rooms r ON r.room_id = sb.RentalRoomId1
    WHERE COALESCE(sb.Edit, 0) = 0 AND sb.Date < DATE_ADD(CAST(v_report_date AS DATETIME), INTERVAL 1 DAY);

    INSERT IGNORE INTO tmp_ra_bills
    SELECT sb.Ma, UPPER(COALESCE(sb.ServiceId, '')), DATE(sb.Date), sb.TotalAmount0, sb.Amount,
           sb.RegisterId1, sb.RegisterID2,
           NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0'),
           NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0'),
           NULL, r.booking_id
    FROM service_bills sb
    INNER JOIN tmp_ra_rooms r ON r.room_id = sb.RentalRoomId2
    WHERE COALESCE(sb.Edit, 0) = 0 AND sb.Date < DATE_ADD(CAST(v_report_date AS DATETIME), INTERVAL 1 DAY);

    UPDATE tmp_ra_bills b
    INNER JOIN tmp_ra_rooms r ON r.room_id = b.RentalRoomId1
    SET b.room1_booking_id = r.booking_id
    WHERE b.room1_booking_id IS NULL;

    UPDATE tmp_ra_bills b
    INNER JOIN tmp_ra_rooms r ON r.room_id = b.RentalRoomId2
    SET b.room2_booking_id = r.booking_id
    WHERE b.room2_booking_id IS NULL;

    DROP TEMPORARY TABLE IF EXISTS tmp_ra_billed_rm_dates;
    CREATE TEMPORARY TABLE tmp_ra_billed_rm_dates (
        room_id VARCHAR(50) COLLATE utf8mb4_unicode_ci NOT NULL,
        rev_date DATE NOT NULL,
        PRIMARY KEY (room_id, rev_date)
    ) AS
    SELECT DISTINCT COALESCE(sb.RentalRoomId1, sb.RentalRoomId2) AS room_id, COALESCE(sb.rev_date, DATE(rnb.date)) AS rev_date
    FROM room_night_bills rnb
    INNER JOIN tmp_ra_bills sb ON sb.Ma = rnb.bill_id
    WHERE COALESCE(sb.RentalRoomId1, sb.RentalRoomId2) IS NOT NULL
      AND COALESCE(sb.rev_date, DATE(rnb.date)) IS NOT NULL;

    DROP TEMPORARY TABLE IF EXISTS tmp_ra_billed_svc_dates;
    CREATE TEMPORARY TABLE tmp_ra_billed_svc_dates (
        room_id VARCHAR(50) COLLATE utf8mb4_unicode_ci NOT NULL,
        service_code VARCHAR(32) COLLATE utf8mb4_unicode_ci NOT NULL,
        rev_date DATE NOT NULL,
        PRIMARY KEY (room_id, service_code, rev_date)
    ) AS
    SELECT DISTINCT COALESCE(sb.RentalRoomId1, sb.RentalRoomId2) AS room_id, sb.ServiceId AS service_code, sb.rev_date
    FROM tmp_ra_bills sb
    WHERE COALESCE(sb.RentalRoomId1, sb.RentalRoomId2) IS NOT NULL
      AND sb.rev_date IS NOT NULL
      AND sb.ServiceId <> '';

    DROP TEMPORARY TABLE IF EXISTS tmp_ra_brs_rm;
    CREATE TEMPORARY TABLE tmp_ra_brs_rm (
        room_id VARCHAR(50) COLLATE utf8mb4_unicode_ci NOT NULL,
        service_date DATE NOT NULL,
        rm_amt DECIMAL(18,2) NOT NULL DEFAULT 0,
        PRIMARY KEY (room_id, service_date)
    ) AS
    SELECT brs.booking_room_id AS room_id, DATE(brs.service_date) AS service_date,
           SUM(COALESCE(brs.total_amount, brs.rate * COALESCE(brs.quantity, 1), 0)) AS rm_amt
    FROM booking_room_services brs
    INNER JOIN tmp_ra_rooms r ON r.room_id = brs.booking_room_id
    WHERE brs.deleted_at IS NULL
      AND UPPER(brs.service_code) = 'RM'
      AND brs.service_date <= v_report_date
    GROUP BY brs.booking_room_id, DATE(brs.service_date);

    DROP TEMPORARY TABLE IF EXISTS tmp_ra_rev_lines;
    CREATE TEMPORARY TABLE tmp_ra_rev_lines (
        booking_id BIGINT NOT NULL,
        ServiceId VARCHAR(32) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
        rev_date DATE NULL,
        total_amt DECIMAL(18,2) NOT NULL DEFAULT 0,
        KEY idx_ra_rl_bk (booking_id)
    );

    /* 1. Billed room nights (SP3004 + SP3000) */
    INSERT INTO tmp_ra_rev_lines (booking_id, ServiceId, rev_date, total_amt)
    SELECT
        eb.booking_id,
        'RM',
        sb.rev_date,
        COALESCE(sb.raw_total_amt0, rnb.rate, sb.raw_amount, 0)
    FROM tmp_ra_bills sb
    INNER JOIN room_night_bills rnb ON rnb.bill_id = sb.Ma
    INNER JOIN tmp_ra_bookings eb ON eb.booking_id = COALESCE(NULLIF(sb.RegisterID2, 0), sb.room1_booking_id, sb.room2_booking_id, NULLIF(sb.RegisterId1, 0));

    /* 2. Projected unbilled RM nights on or after v_system_date (and on v_report_date if unbilled) */
    INSERT INTO tmp_ra_rev_lines (booking_id, ServiceId, rev_date, total_amt)
    WITH RECURSIVE date_span AS (
        SELECT LEAST(v_report_date, COALESCE(v_system_date, v_report_date)) AS dt
        UNION ALL
        SELECT DATE_ADD(dt, INTERVAL 1 DAY)
        FROM date_span
        WHERE dt < v_report_date
          AND dt < DATE_ADD(LEAST(v_report_date, COALESCE(v_system_date, v_report_date)), INTERVAL 365 DAY)
    )
    SELECT
        r.booking_id,
        'RM',
        ds.dt,
        COALESCE(brs_rm.rm_amt, NULLIF(r.rate, 0), 0)
    FROM tmp_ra_rooms r
    INNER JOIN date_span ds
        ON ds.dt >= r.arrival_date
       AND ds.dt < r.end_date
       AND (ds.dt >= v_system_date OR ds.dt = v_report_date)
    LEFT JOIN tmp_ra_billed_rm_dates brm ON brm.room_id = r.room_id AND brm.rev_date = ds.dt
    LEFT JOIN tmp_ra_brs_rm brs_rm ON brs_rm.room_id = r.room_id AND brs_rm.service_date = ds.dt
    WHERE r.status IN (0, 1)
      AND brm.room_id IS NULL;

    /* 3. Billed non-RM services (room-owned & transferred via RentalRoomId2 -> RegisterID2) */
    INSERT INTO tmp_ra_rev_lines (booking_id, ServiceId, rev_date, total_amt)
    SELECT
        eb.booking_id,
        sb.ServiceId,
        sb.rev_date,
        COALESCE(sb.raw_total_amt0, sb.raw_amount, 0)
    FROM tmp_ra_bills sb
    INNER JOIN tmp_ra_bookings eb ON eb.booking_id = COALESCE(NULLIF(sb.RegisterID2, 0), sb.room2_booking_id, sb.room1_booking_id, NULLIF(sb.RegisterId1, 0))
    WHERE sb.ServiceId <> 'RM';

    /* 4. Unbilled supplementary services from booking_room_services (SP2102 / Task 588) */
    INSERT INTO tmp_ra_rev_lines (booking_id, ServiceId, rev_date, total_amt)
    SELECT
        r.booking_id,
        UPPER(COALESCE(brs.service_code, '')),
        DATE(brs.service_date),
        COALESCE(brs.total_amount, brs.quantity * brs.rate, 0)
    FROM booking_room_services brs
    INNER JOIN tmp_ra_rooms r ON r.room_id = brs.booking_room_id
    LEFT JOIN tmp_ra_billed_svc_dates bsd
        ON bsd.room_id = r.room_id
       AND bsd.service_code = UPPER(brs.service_code)
       AND bsd.rev_date = DATE(brs.service_date)
    WHERE brs.deleted_at IS NULL
      AND r.status IN (0, 1, 2)
      AND brs.service_bill_id IS NULL
      AND COALESCE(brs.is_posted, 0) = 0
      AND UPPER(COALESCE(brs.service_code, '')) <> 'RM'
      AND DATE(brs.service_date) <= v_report_date
      AND bsd.room_id IS NULL;

    DROP TEMPORARY TABLE IF EXISTS tmp_ra_rev_details;
    CREATE TEMPORARY TABLE tmp_ra_rev_details (
        booking_id BIGINT NOT NULL PRIMARY KEY,
        room_today DECIMAL(18,2) NOT NULL DEFAULT 0,
        extra_room_today DECIMAL(18,2) NOT NULL DEFAULT 0,
        breakfast_surcharge_today DECIMAL(18,2) NOT NULL DEFAULT 0,
        minibar_today DECIMAL(18,2) NOT NULL DEFAULT 0,
        laundry_today DECIMAL(18,2) NOT NULL DEFAULT 0,
        broken_today DECIMAL(18,2) NOT NULL DEFAULT 0,
        restaurant_today DECIMAL(18,2) NOT NULL DEFAULT 0,
        other_today DECIMAL(18,2) NOT NULL DEFAULT 0,
        prev_day DECIMAL(18,2) NOT NULL DEFAULT 0
    ) AS
    SELECT
        booking_id,
        SUM(CASE WHEN ServiceId = 'RM' AND rev_date = v_report_date THEN total_amt ELSE 0 END) AS room_today,
        SUM(CASE WHEN ServiceId IN ('EB','EP','ER','KC','UP','EI','LO') AND rev_date = v_report_date THEN total_amt ELSE 0 END) AS extra_room_today,
        SUM(CASE WHEN ServiceId IN ('BD','BF') AND rev_date = v_report_date THEN total_amt ELSE 0 END) AS breakfast_surcharge_today,
        SUM(CASE WHEN ServiceId IN ('MB','MN') AND rev_date = v_report_date THEN total_amt ELSE 0 END) AS minibar_today,
        SUM(CASE WHEN ServiceId = 'LA' AND rev_date = v_report_date THEN total_amt ELSE 0 END) AS laundry_today,
        SUM(CASE WHEN ServiceId IN ('BR','BK') AND rev_date = v_report_date THEN total_amt ELSE 0 END) AS broken_today,
        SUM(CASE WHEN ServiceId = 'FB' AND rev_date = v_report_date THEN total_amt ELSE 0 END) AS restaurant_today,
        SUM(CASE WHEN ServiceId NOT IN ('RM','EB','EP','ER','KC','UP','EI','LO','BD','BF','MB','MN','LA','BR','BK','FB') AND rev_date = v_report_date THEN total_amt ELSE 0 END) AS other_today,
        SUM(CASE WHEN rev_date <> v_report_date THEN total_amt ELSE 0 END) AS prev_day
    FROM tmp_ra_rev_lines
    GROUP BY booking_id;

    DROP TEMPORARY TABLE IF EXISTS tmp_ra_payments;
    CREATE TEMPORARY TABLE tmp_ra_payments (
        pay_pk BIGINT UNSIGNED NOT NULL PRIMARY KEY,
        booking_id BIGINT NOT NULL,
        payment_method_id VARCHAR(50) COLLATE utf8mb4_unicode_ci NULL,
        amount DECIMAL(18,2) NOT NULL DEFAULT 0
    );

    INSERT IGNORE INTO tmp_ra_payments
    SELECT p.id, p.booking_id, p.payment_method_id, COALESCE(p.amount, 0)
    FROM payments p
    INNER JOIN tmp_ra_bookings eb ON eb.booking_id = p.booking_id
    WHERE COALESCE(p.edit_flag, 0) = 0
      AND p.deleted_at IS NULL
      AND p.date < DATE_ADD(CAST(v_report_date AS DATETIME), INTERVAL 1 DAY);

    INSERT IGNORE INTO tmp_ra_payments
    SELECT p.id, r.booking_id, p.payment_method_id, COALESCE(p.amount, 0)
    FROM payments p
    INNER JOIN tmp_ra_rooms r ON r.room_id = p.booking_room_id
    WHERE COALESCE(p.edit_flag, 0) = 0
      AND p.deleted_at IS NULL
      AND COALESCE(p.booking_id, 0) = 0
      AND p.date < DATE_ADD(CAST(v_report_date AS DATETIME), INTERVAL 1 DAY);

    DROP TEMPORARY TABLE IF EXISTS tmp_ra_pay_details;
    CREATE TEMPORARY TABLE tmp_ra_pay_details (
        booking_id BIGINT NOT NULL PRIMARY KEY,
        cash_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
        bank_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
        commission_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
        city_ledger_amount DECIMAL(18,2) NOT NULL DEFAULT 0
    ) AS
    SELECT
        p.booking_id,
        SUM(CASE WHEN COALESCE(pm.code, p.payment_method_id) IN ('CA','TM') OR COALESCE(pm.payment_group, 0) = 1 THEN p.amount ELSE 0 END) AS cash_amount,
        SUM(CASE WHEN COALESCE(pm.code, p.payment_method_id) IN ('BT','CD','CK') OR COALESCE(pm.payment_group, 0) = 2 THEN p.amount ELSE 0 END) AS bank_amount,
        SUM(CASE WHEN COALESCE(pm.code, p.payment_method_id) = 'HH' THEN p.amount ELSE 0 END) AS commission_amount,
        SUM(CASE WHEN COALESCE(pm.code, p.payment_method_id) = 'AC' OR COALESCE(pm.payment_group, 0) = 4 THEN p.amount ELSE 0 END) AS city_ledger_amount
    FROM tmp_ra_payments p
    LEFT JOIN payment_methods pm ON pm.code = p.payment_method_id OR CAST(pm.id AS CHAR) = p.payment_method_id
    GROUP BY p.booking_id;

    WITH calculated AS (
        SELECT
            eb.booking_id,
            eb.booking_name,
            eb.company_name,
            eb.arrival_date,
            eb.departure_date,
            eb.room_count,
            ROUND(COALESCE(rd.room_today, 0), 0) AS room_today,
            ROUND(COALESCE(rd.extra_room_today, 0), 0) AS extra_room_today,
            ROUND(COALESCE(rd.breakfast_surcharge_today, 0), 0) AS breakfast_surcharge_today,
            ROUND(COALESCE(rd.minibar_today, 0), 0) AS minibar_today,
            ROUND(COALESCE(rd.laundry_today, 0), 0) AS laundry_today,
            ROUND(COALESCE(rd.broken_today, 0), 0) AS broken_today,
            ROUND(COALESCE(rd.restaurant_today, 0), 0) AS restaurant_today,
            ROUND(COALESCE(rd.other_today, 0), 0) AS other_today,
            ROUND(COALESCE(rd.prev_day, 0), 0) AS prev_day,
            ROUND(COALESCE(pd.cash_amount, 0), 0) AS cash_amount,
            ROUND(COALESCE(pd.bank_amount, 0), 0) AS bank_amount,
            ROUND(COALESCE(pd.commission_amount, 0), 0) AS commission_amount,
            ROUND(COALESCE(pd.city_ledger_amount, 0), 0) AS city_ledger_amount
        FROM tmp_ra_bookings eb
        LEFT JOIN tmp_ra_rev_details rd ON rd.booking_id = eb.booking_id
        LEFT JOIN tmp_ra_pay_details pd ON pd.booking_id = eb.booking_id
    )
    SELECT
        ROW_NUMBER() OVER (ORDER BY arrival_date, booking_id) AS `Index`,
        CONCAT(v_prefix, CAST(booking_id AS CHAR)) AS BookingId,
        CONCAT(v_prefix, CAST(booking_id AS CHAR)) AS Ma,
        booking_name AS GuestName,
        booking_name AS BookingName,
        company_name AS BusinessName,
        company_name AS Company,
        DATE_FORMAT(arrival_date, '%d/%m/%Y') AS ArrivalDate,
        DATE_FORMAT(departure_date, '%d/%m/%Y') AS DepartureDate,
        room_count AS RoomCount,
        room_count AS RoomNo,
        room_today AS RoomToday,
        extra_room_today AS ExtraRoomToday,
        minibar_today AS MinibarToday,
        laundry_today AS LaundryToday,
        broken_today AS BrokenToday,
        restaurant_today AS RestaurantToday,
        breakfast_surcharge_today AS BreakfastSurchargeToday,
        other_today AS OtherToday,
        ROUND(room_today + extra_room_today + breakfast_surcharge_today + minibar_today + laundry_today + broken_today + restaurant_today + other_today, 0) AS TotalToday,
        prev_day AS PrevDay,
        ROUND(room_today + extra_room_today + breakfast_surcharge_today + minibar_today + laundry_today + broken_today + restaurant_today + other_today + prev_day, 0) AS TotalRevenue,
        cash_amount AS Cash,
        bank_amount AS BankTransfer,
        commission_amount AS Commission,
        city_ledger_amount AS CityLedger,
        GREATEST(0, ROUND((room_today + extra_room_today + breakfast_surcharge_today + minibar_today + laundry_today + broken_today + restaurant_today + other_today + prev_day) - (cash_amount + bank_amount + commission_amount + city_ledger_amount), 0)) AS InhouseRoom
    FROM calculated
    WHERE room_count > 0
      AND (room_today + extra_room_today + breakfast_surcharge_today + minibar_today + laundry_today + broken_today + restaurant_today + other_today + prev_day) <> 0
    ORDER BY arrival_date, booking_id;

    DROP TEMPORARY TABLE IF EXISTS tmp_ra_day_billed;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_bookings;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_rooms;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_bills;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_billed_rm_dates;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_billed_svc_dates;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_brs_rm;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_rev_lines;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_rev_details;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_payments;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_pay_details;
END
SQL);

        $this->syncTemplates('REVENUE_ARMY', 'REVENUE_ARMY_REFERENCE', database_path('report_templates/revenue_army_reference.php'), $now);
    }

    private function updateRevenueByDepartureDate($now): void
    {
        DB::unprepared('DROP PROCEDURE IF EXISTS `rpt_revenue_by_departure_date`');
        DB::unprepared(<<<'SQL'
CREATE PROCEDURE rpt_revenue_by_departure_date(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_from_time VARCHAR(10),
    IN p_to_time VARCHAR(10),
    IN p_company_id VARCHAR(50),
    IN p_group_by_booking TINYINT
)
READS SQL DATA
BEGIN
    DECLARE v_division VARCHAR(20) DEFAULT '';
    DECLARE v_from_t VARCHAR(8) DEFAULT '00:00:00';
    DECLARE v_to_t VARCHAR(8) DEFAULT '23:59:59';
    DECLARE v_from_dt DATETIME;
    DECLARE v_to_dt DATETIME;

    SELECT COALESCE(prefix_booking_id, '') INTO v_division FROM hotel_settings ORDER BY id LIMIT 1;
    SET v_from_t = CASE
        WHEN TRIM(COALESCE(p_from_time, '')) REGEXP '^[0-2][0-9]:[0-5][0-9]:[0-5][0-9]$' THEN TRIM(p_from_time)
        WHEN TRIM(COALESCE(p_from_time, '')) REGEXP '^[0-2][0-9]:[0-5][0-9]$' THEN CONCAT(TRIM(p_from_time), ':00')
        ELSE '00:00:00'
    END;
    SET v_to_t = CASE
        WHEN TRIM(COALESCE(p_to_time, '')) REGEXP '^[0-2][0-9]:[0-5][0-9]:[0-5][0-9]$' THEN TRIM(p_to_time)
        WHEN TRIM(COALESCE(p_to_time, '')) REGEXP '^[0-2][0-9]:[0-5][0-9]$' THEN CONCAT(TRIM(p_to_time), ':59')
        ELSE '23:59:59'
    END;
    SET v_from_dt = CAST(CONCAT(p_from_date, ' ', v_from_t) AS DATETIME);
    SET v_to_dt = CAST(CONCAT(p_to_date, ' ', v_to_t) AS DATETIME);

    DROP TEMPORARY TABLE IF EXISTS tmp_rbd_pay;
    CREATE TEMPORARY TABLE tmp_rbd_pay (
        payment_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
        pay_date DATE NULL,
        pay_time VARCHAR(5) NULL,
        is_free TINYINT NOT NULL DEFAULT 0,
        methods TEXT NULL
    ) AS
    SELECT
        p.payment_id,
        MAX(DATE(p.date)) AS pay_date,
        MAX(CASE WHEN TRIM(COALESCE(p.open_time, '')) REGEXP '^[0-2][0-9]:[0-5][0-9]' THEN LEFT(TRIM(p.open_time), 5) ELSE NULL END) AS pay_time,
        MAX(CASE WHEN COALESCE(pm.is_free, 0) = 1 THEN 1 ELSE 0 END) AS is_free,
        GROUP_CONCAT(DISTINCT NULLIF(TRIM(COALESCE(pm.code, p.payment_method_id)), '') ORDER BY COALESCE(pm.code, p.payment_method_id) SEPARATOR ',') AS methods
    FROM payments p
    LEFT JOIN payment_methods pm ON pm.code = p.payment_method_id OR CAST(pm.id AS CHAR) = p.payment_method_id
    WHERE COALESCE(p.edit_flag, 0) = 0
      AND p.deleted_at IS NULL
      AND p.payment_id IS NOT NULL
    GROUP BY p.payment_id;

    DROP TEMPORARY TABLE IF EXISTS tmp_rbd_bills;
    CREATE TEMPORARY TABLE tmp_rbd_bills (
        bill_ma BIGINT UNSIGNED NOT NULL PRIMARY KEY,
        booking_id BIGINT NULL,
        CodeBooking VARCHAR(100) NOT NULL DEFAULT '',
        RoomCode VARCHAR(64) NOT NULL DEFAULT '',
        RoomNumber VARCHAR(64) NOT NULL DEFAULT '',
        Company VARCHAR(255) NOT NULL DEFAULT '',
        booking_name VARCHAR(255) NULL,
        customer_id VARCHAR(50) COLLATE utf8mb4_unicode_ci NULL,
        sb_guest VARCHAR(255) NULL,
        arrival_date DATE NULL,
        departure_date DATE NULL,
        bill_service_code VARCHAR(32) NOT NULL DEFAULT '',
        sb_department VARCHAR(32) NOT NULL DEFAULT '',
        outlet VARCHAR(32) NOT NULL DEFAULT '',
        sb_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
        bill_payment_method TEXT NULL
    ) AS
    SELECT
        sb.Ma AS bill_ma,
        COALESCE(NULLIF(sb.RegisterId1, 0), pt1.booking_id, pt2.booking_id, NULLIF(sb.RegisterID2, 0)) AS booking_id,
        CASE
            WHEN COALESCE(NULLIF(sb.RegisterId1, 0), pt1.booking_id, pt2.booking_id, NULLIF(sb.RegisterID2, 0)) IS NOT NULL
                THEN CONCAT(v_division, CAST(COALESCE(NULLIF(sb.RegisterId1, 0), pt1.booking_id, pt2.booking_id, NULLIF(sb.RegisterID2, 0)) AS CHAR))
            ELSE COALESCE(NULLIF(COALESCE(pt1.room_number, pt2.room_number), ''), NULLIF(sb.CustomerId2, ''), '')
        END AS CodeBooking,
        COALESCE(pt1.id, pt2.id, '') AS RoomCode,
        COALESCE(pt1.room_number, pt2.room_number, '') AS RoomNumber,
        COALESCE(c.name, c.trading_name, c.code, '') AS Company,
        dk.booking_name,
        NULLIF(NULLIF(TRIM(COALESCE(sb.CustomerId2, '')), ''), '0') AS customer_id,
        sb.Guest AS sb_guest,
        CASE
            WHEN COALESCE(p_group_by_booking, 1) = 1 THEN dk.arrival_date
            ELSE COALESCE(pt1.arrival_date, pt2.arrival_date, dk.arrival_date)
        END AS arrival_date,
        CASE
            WHEN COALESCE(pt1.room_number, pt2.room_number, '') LIKE '0%' THEN pay.pay_date
            WHEN COALESCE(p_group_by_booking, 1) = 1 THEN COALESCE(dk.departure_date, DATE_ADD(dk.arrival_date, INTERVAL COALESCE(dk.num_of_days, 0) DAY))
            ELSE COALESCE(pt1.CheckoutDate, pt2.CheckoutDate, pt1.departure_date, pt2.departure_date, dk.departure_date, DATE_ADD(dk.arrival_date, INTERVAL COALESCE(dk.num_of_days, 0) DAY))
        END AS departure_date,
        UPPER(COALESCE(sb.ServiceId, '')) AS bill_service_code,
        UPPER(COALESCE(sb.DepartmentId, '')) AS sb_department,
        UPPER(COALESCE(sb.Outlet, '')) AS outlet,
        COALESCE(sb.TotalAmount0, sb.Amount, 0) AS sb_amount,
        COALESCE(pay.methods, '') AS bill_payment_method
    FROM service_bills sb
    LEFT JOIN tmp_rbd_pay pay ON pay.payment_id = sb.PaymentId
    LEFT JOIN booking_rooms pt1 ON pt1.id = sb.RentalRoomId1
    LEFT JOIN booking_rooms pt2 ON pt2.id = sb.RentalRoomId2
    LEFT JOIN bookings dk ON dk.id = COALESCE(NULLIF(sb.RegisterId1, 0), pt1.booking_id, pt2.booking_id, NULLIF(sb.RegisterID2, 0))
    LEFT JOIN companies c ON c.id = dk.company_id
    WHERE COALESCE(sb.Edit, 0) = 0
      AND (pay.payment_id IS NULL OR pay.is_free = 0)
      AND (COALESCE(TRIM(p_company_id), '') IN ('', '0') OR CAST(dk.company_id AS CHAR) = TRIM(p_company_id))
      AND (
          CASE
              WHEN COALESCE(pt1.room_number, pt2.room_number, '') LIKE '0%' THEN pay.pay_date
              WHEN COALESCE(p_group_by_booking, 1) = 1 THEN COALESCE(dk.departure_date, DATE_ADD(dk.arrival_date, INTERVAL COALESCE(dk.num_of_days, 0) DAY))
              ELSE COALESCE(pt1.CheckoutDate, pt2.CheckoutDate, pt1.departure_date, pt2.departure_date, dk.departure_date, DATE_ADD(dk.arrival_date, INTERVAL COALESCE(dk.num_of_days, 0) DAY))
          END
      ) IS NOT NULL
      AND CAST(
          CONCAT(
              CASE
                  WHEN COALESCE(pt1.room_number, pt2.room_number, '') LIKE '0%' THEN pay.pay_date
                  WHEN COALESCE(p_group_by_booking, 1) = 1 THEN COALESCE(dk.departure_date, DATE_ADD(dk.arrival_date, INTERVAL COALESCE(dk.num_of_days, 0) DAY))
                  ELSE COALESCE(pt1.CheckoutDate, pt2.CheckoutDate, pt1.departure_date, pt2.departure_date, dk.departure_date, DATE_ADD(dk.arrival_date, INTERVAL COALESCE(dk.num_of_days, 0) DAY))
              END,
              ' ',
              CASE
                  WHEN COALESCE(pt1.room_number, pt2.room_number, '') LIKE '0%' AND pay.pay_time IS NOT NULL AND pay.pay_time REGEXP '^[0-2][0-9]:[0-5][0-9]$' THEN CONCAT(pay.pay_time, ':00')
                  ELSE v_from_t
              END
          ) AS DATETIME
      ) BETWEEN v_from_dt AND v_to_dt;

    DROP TEMPORARY TABLE IF EXISTS tmp_rbd_guest;
    CREATE TEMPORARY TABLE tmp_rbd_guest (
        booking_room_id VARCHAR(64) NOT NULL PRIMARY KEY,
        guest_name VARCHAR(255) NULL
    ) AS
    SELECT brg.booking_room_id,
           SUBSTRING_INDEX(
               GROUP_CONCAT(g.full_name ORDER BY COALESCE(brg.is_primary, 0) DESC, brg.id ASC SEPARATOR '||'),
               '||', 1
           ) AS guest_name
    FROM booking_room_guests brg
    INNER JOIN guests g ON g.id = brg.guest_id
    WHERE COALESCE(TRIM(g.full_name), '') <> ''
      AND brg.booking_room_id IN (SELECT DISTINCT RoomCode FROM tmp_rbd_bills WHERE RoomCode <> '')
    GROUP BY brg.booking_room_id;

    WITH filtered_items AS (
        SELECT
            b.CodeBooking,
            CASE WHEN COALESCE(p_group_by_booking, 1) = 1 THEN '' ELSE b.RoomCode END AS GroupRoomCode,
            CASE WHEN COALESCE(p_group_by_booking, 1) = 1 THEN '' ELSE b.RoomNumber END AS GroupRoomNumber,
            b.Company,
            CASE
                WHEN COALESCE(p_group_by_booking, 1) = 1
                    THEN COALESCE(NULLIF(TRIM(b.booking_name), ''), NULLIF(TRIM(k.full_name), ''), NULLIF(TRIM(b.sb_guest), ''), '')
                ELSE COALESCE(NULLIF(TRIM(k.full_name), ''), NULLIF(TRIM(rpg.guest_name), ''), NULLIF(TRIM(b.booking_name), ''), NULLIF(TRIM(b.sb_guest), ''), '')
            END AS GuestName,
            CASE WHEN b.CodeBooking LIKE '0%' THEN '' ELSE DATE_FORMAT(b.arrival_date, '%d/%m/%Y') END AS ArrivalStr,
            CASE WHEN b.CodeBooking LIKE '0%' THEN '' ELSE DATE_FORMAT(b.departure_date, '%d/%m/%Y') END AS DepartureStr,
            b.departure_date,
            UPPER(COALESCE(sbd.ServiceId, b.bill_service_code, '')) AS service_code,
            b.bill_service_code,
            UPPER(COALESCE(sbd.DepartmentId, b.sb_department, '')) AS department,
            b.outlet,
            COALESCE(sbd.Amount, b.sb_amount, 0) AS amount,
            b.bill_payment_method
        FROM tmp_rbd_bills b
        LEFT JOIN service_bill_details sbd ON sbd.BillServiceId = b.bill_ma
        LEFT JOIN guests k ON k.id = b.customer_id
        LEFT JOIN tmp_rbd_guest rpg ON rpg.booking_room_id = b.RoomCode
    ), aggregated AS (
        SELECT
            fi.CodeBooking,
            fi.GroupRoomCode,
            fi.GroupRoomNumber AS RoomNumber,
            fi.Company,
            fi.GuestName,
            fi.ArrivalStr AS Arrival,
            fi.DepartureStr AS Departure,
            fi.departure_date AS SortDepartureDate,
            ROUND(SUM(CASE WHEN fi.service_code = 'RM' THEN fi.amount ELSE 0 END), 0) AS RoomCharge,
            ROUND(SUM(CASE WHEN fi.service_code = 'EB' THEN fi.amount ELSE 0 END), 0) AS ExtraBed,
            ROUND(SUM(CASE WHEN fi.service_code = 'EP' THEN fi.amount ELSE 0 END), 0) AS ExtraPerson,
            ROUND(SUM(CASE WHEN fi.service_code IN ('EI', 'LO', 'ER') THEN fi.amount ELSE 0 END), 0) AS ExtraRoomCharge,
            ROUND(SUM(CASE WHEN fi.service_code = 'TO' THEN fi.amount ELSE 0 END), 0) AS Tour,
            ROUND(SUM(CASE WHEN fi.service_code IN ('PU', 'DO') THEN fi.amount ELSE 0 END), 0) AS Transportation,
            ROUND(SUM(CASE WHEN fi.service_code NOT IN ('RM','EP','EB','EI','LO','ER','TO','PU','DO','MB','LA','BR','BK','RB','PC','RF','BC','BD','BF','OT','FB') THEN fi.amount ELSE 0 END), 0) AS Miscel,
            ROUND(SUM(CASE WHEN fi.service_code = 'MB' THEN fi.amount ELSE 0 END), 0) AS Minibar,
            ROUND(SUM(CASE WHEN fi.service_code = 'LA' THEN fi.amount ELSE 0 END), 0) AS Laundry,
            ROUND(SUM(CASE WHEN fi.service_code IN ('BR', 'BK') THEN fi.amount ELSE 0 END), 0) AS Broken,
            ROUND(SUM(CASE WHEN fi.service_code = 'BF' AND fi.bill_service_code = 'RM' THEN fi.amount ELSE 0 END), 0) AS BreakfastSplitdown,
            ROUND(SUM(CASE WHEN fi.service_code IN ('BC', 'BD', 'BF', 'FB') AND fi.bill_service_code <> 'RM' AND fi.outlet = 'RC' THEN fi.amount ELSE 0 END), 0) AS BreakfastCharge,
            ROUND(SUM(CASE WHEN fi.service_code = 'RF' AND fi.outlet = 'RE' THEN fi.amount ELSE 0 END), 0) AS Food_Res,
            ROUND(SUM(CASE WHEN fi.service_code IN ('RB', 'PC') AND fi.outlet = 'RE' THEN fi.amount ELSE 0 END), 0) AS Beverage_Res,
            ROUND(SUM(CASE WHEN fi.department = 'FB' AND fi.outlet = 'RE' AND fi.service_code NOT IN ('RF','RB','PC','BC','BD','BF') THEN fi.amount ELSE 0 END), 0) AS Other_Res,
            ROUND(SUM(fi.amount), 0) AS TotalRevenue,
            COALESCE(GROUP_CONCAT(DISTINCT NULLIF(fi.bill_payment_method, '') ORDER BY fi.bill_payment_method SEPARATOR ', '), '') AS PaymentMethod
        FROM filtered_items fi
        GROUP BY
            fi.CodeBooking,
            fi.GroupRoomCode,
            fi.GroupRoomNumber,
            fi.Company,
            fi.GuestName,
            fi.ArrivalStr,
            fi.DepartureStr,
            fi.departure_date
    )
    SELECT
        CodeBooking,
        RoomNumber,
        Company,
        GuestName,
        Arrival,
        Departure,
        RoomCharge,
        ExtraBed,
        ExtraPerson,
        ExtraRoomCharge,
        Tour,
        Transportation,
        Miscel,
        Minibar,
        Laundry,
        Broken,
        BreakfastSplitdown,
        BreakfastCharge,
        Food_Res,
        Beverage_Res,
        Other_Res,
        ROUND(
            TotalRevenue - (
                RoomCharge + ExtraBed + ExtraPerson + ExtraRoomCharge + Tour + Transportation
                + Miscel + Minibar + Laundry + Broken + BreakfastSplitdown + BreakfastCharge
                + Food_Res + Beverage_Res + Other_Res
            ),
            0
        ) AS OtherRevenue,
        TotalRevenue,
        PaymentMethod
    FROM aggregated
    ORDER BY
        CASE WHEN CodeBooking LIKE '0%' THEN 0 ELSE CAST(NULLIF(REPLACE(CodeBooking, v_division, ''), '') AS UNSIGNED) END ASC,
        CodeBooking ASC,
        SortDepartureDate ASC,
        RoomNumber ASC;

    DROP TEMPORARY TABLE IF EXISTS tmp_rbd_pay;
    DROP TEMPORARY TABLE IF EXISTS tmp_rbd_bills;
    DROP TEMPORARY TABLE IF EXISTS tmp_rbd_guest;
END
SQL);

        $uiSchema = DB::table('report_definitions')->where('code', 'REVENUE_BY_DEPARTURE_DATE')->value('parameter_ui_schema');
        if ($uiSchema) {
            $parsed = json_decode((string) $uiSchema, true) ?: [];
            foreach ($parsed as &$item) {
                if (in_array($item['name'] ?? '', ['p_from_time', 'p_to_time'], true)) {
                    $item['required'] = false;
                }
            }
            unset($item);
            DB::table('report_definitions')->where('code', 'REVENUE_BY_DEPARTURE_DATE')->update([
                'parameter_ui_schema' => json_encode($parsed, JSON_UNESCAPED_UNICODE),
                'updated_at' => $now,
            ]);
        }
    }

    private function updateDailySummary($now): void
    {
        DB::unprepared('DROP PROCEDURE IF EXISTS `rpt_daily_summary`');
        DB::unprepared(<<<'SQL'
CREATE PROCEDURE rpt_daily_summary(IN p_date DATE)
READS SQL DATA
BEGIN
    DECLARE v_date DATE DEFAULT COALESCE(p_date, CURRENT_DATE());
    DECLARE v_month_start DATE;
    DECLARE v_system_date DATE;
    DECLARE v_total_day DECIMAL(15,2) DEFAULT 0;
    DECLARE v_total_month DECIMAL(15,2) DEFAULT 0;
    DECLARE v_room_day DECIMAL(15,2) DEFAULT 0;
    DECLARE v_room_month DECIMAL(15,2) DEFAULT 0;
    DECLARE v_fb_day DECIMAL(15,2) DEFAULT 0;
    DECLARE v_fb_month DECIMAL(15,2) DEFAULT 0;
    DECLARE v_mb_day DECIMAL(15,2) DEFAULT 0;
    DECLARE v_mb_month DECIMAL(15,2) DEFAULT 0;
    DECLARE v_la_day DECIMAL(15,2) DEFAULT 0;
    DECLARE v_la_month DECIMAL(15,2) DEFAULT 0;
    DECLARE v_transport_day DECIMAL(15,2) DEFAULT 0;
    DECLARE v_transport_month DECIMAL(15,2) DEFAULT 0;
    DECLARE v_conference_day DECIMAL(15,2) DEFAULT 0;
    DECLARE v_conference_month DECIMAL(15,2) DEFAULT 0;
    DECLARE v_vpth_day DECIMAL(15,2) DEFAULT 0;
    DECLARE v_vpth_month DECIMAL(15,2) DEFAULT 0;
    DECLARE v_shop_day DECIMAL(15,2) DEFAULT 0;
    DECLARE v_shop_month DECIMAL(15,2) DEFAULT 0;
    DECLARE v_other_day DECIMAL(15,2) DEFAULT 0;
    DECLARE v_other_month DECIMAL(15,2) DEFAULT 0;
    DECLARE v_inhouse INT DEFAULT 0;
    DECLARE v_inhouse_daily INT DEFAULT 0;
    DECLARE v_checkin INT DEFAULT 0;
    DECLARE v_checkout INT DEFAULT 0;
    DECLARE v_foc_day INT DEFAULT 0;
    DECLARE v_foc_month INT DEFAULT 0;
    DECLARE v_room_available INT DEFAULT 0;
    DECLARE v_snapshot_avail INT DEFAULT NULL;
    DECLARE v_adr_room_rev DECIMAL(15,2) DEFAULT 0;
    DECLARE v_occ DECIMAL(15,2) DEFAULT 0;
    DECLARE v_adr DECIMAL(15,2) DEFAULT 0;
    DECLARE v_room_rev_list TEXT DEFAULT 'EB,EI,EP,ER,UP,KI,LO,RM,TB,NB,NS';
    DECLARE v_adr_rev_list TEXT DEFAULT 'RM,EB,EI,EP,ER,LO,UP,KI,TB,NB,NS';
    DECLARE v_fb_list TEXT DEFAULT 'FB,OT,RB,RF,BC,BD,BF,LH,DN';
    DECLARE v_conference_list TEXT DEFAULT 'HN';
    DECLARE v_minibar_list TEXT DEFAULT 'MB,MN';
    DECLARE v_laundry_list TEXT DEFAULT 'LA';
    DECLARE v_transport_list TEXT DEFAULT 'PU,DO';
    DECLARE v_vpth_list TEXT DEFAULT '';
    DECLARE v_shop_list TEXT DEFAULT '';
    DECLARE v_include_others TINYINT DEFAULT 0;

    SET v_month_start = DATE_FORMAT(v_date, '%Y-%m-01');
    SELECT COALESCE(MAX(DATE(system_date)), CURRENT_DATE()) INTO v_system_date FROM system_date_rolls;

    SELECT COALESCE(
               NULLIF(MAX(CASE WHEN LOWER(name) IN ('nightauditreport_roomrevenue', 'roomrevenue') THEN value END), ''),
               NULLIF(MAX(CASE WHEN LOWER(name) = 'revenue' THEN value END), ''),
               v_room_rev_list
           ),
           COALESCE(NULLIF(MAX(CASE WHEN LOWER(name) = 'revenue' THEN value END), ''), v_adr_rev_list),
           COALESCE(NULLIF(MAX(CASE WHEN LOWER(name) IN ('nightauditreport_fbrevenue', 'fbrevenue') THEN value END), ''), v_fb_list),
           COALESCE(NULLIF(MAX(CASE WHEN LOWER(name) IN ('nightauditreport_conferencerevenue', 'conferencerevenue') THEN value END), ''), v_conference_list),
           COALESCE(NULLIF(MAX(CASE WHEN LOWER(name) IN ('nightauditreport_minibarrevenue', 'minibarrevenue') THEN value END), ''), v_minibar_list),
           COALESCE(NULLIF(MAX(CASE WHEN LOWER(name) IN ('nightauditreport_laundryrevenue', 'laundryrevenue') THEN value END), ''), v_laundry_list),
           COALESCE(NULLIF(MAX(CASE WHEN LOWER(name) IN ('nightauditreport_transportationrevenue', 'transportationrevenue') THEN value END), ''), v_transport_list),
           COALESCE(NULLIF(MAX(CASE WHEN LOWER(name) IN ('vpthrevenue', 'officerevenue') THEN value END), ''), v_vpth_list),
           COALESCE(NULLIF(MAX(CASE WHEN LOWER(name) = 'shoprevenue' THEN value END), ''), v_shop_list),
           COALESCE(MAX(CASE WHEN LOWER(name) = 'averageroomrateincludedothersroomrevenue' THEN CAST(value AS UNSIGNED) END), 0)
      INTO v_room_rev_list, v_adr_rev_list, v_fb_list, v_conference_list, v_minibar_list,
           v_laundry_list, v_transport_list, v_vpth_list, v_shop_list, v_include_others
      FROM hotel_configs;

    SELECT COALESCE(ROUND(SUM(CASE WHEN DATE(Date) = v_date THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0), 0),
           COALESCE(SUM(COALESCE(TotalAmount0, Amount, 0)), 0),
           COALESCE(ROUND(SUM(CASE WHEN DATE(Date) = v_date AND FIND_IN_SET(ServiceId, REPLACE(v_room_rev_list, ' ', '')) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0), 0),
           COALESCE(SUM(CASE WHEN FIND_IN_SET(ServiceId, REPLACE(v_room_rev_list, ' ', '')) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0),
           COALESCE(ROUND(SUM(CASE WHEN DATE(Date) = v_date AND FIND_IN_SET(ServiceId, REPLACE(v_fb_list, ' ', '')) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0), 0),
           COALESCE(SUM(CASE WHEN FIND_IN_SET(ServiceId, REPLACE(v_fb_list, ' ', '')) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0),
           COALESCE(ROUND(SUM(CASE WHEN DATE(Date) = v_date AND FIND_IN_SET(ServiceId, REPLACE(v_minibar_list, ' ', '')) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0), 0),
           COALESCE(SUM(CASE WHEN FIND_IN_SET(ServiceId, REPLACE(v_minibar_list, ' ', '')) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0),
           COALESCE(ROUND(SUM(CASE WHEN DATE(Date) = v_date AND FIND_IN_SET(ServiceId, REPLACE(v_laundry_list, ' ', '')) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0), 0),
           COALESCE(SUM(CASE WHEN FIND_IN_SET(ServiceId, REPLACE(v_laundry_list, ' ', '')) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0),
           COALESCE(ROUND(SUM(CASE WHEN DATE(Date) = v_date AND FIND_IN_SET(ServiceId, REPLACE(v_transport_list, ' ', '')) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0), 0),
           COALESCE(SUM(CASE WHEN FIND_IN_SET(ServiceId, REPLACE(v_transport_list, ' ', '')) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0),
           COALESCE(ROUND(SUM(CASE WHEN DATE(Date) = v_date AND FIND_IN_SET(ServiceId, REPLACE(v_conference_list, ' ', '')) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0), 0),
           COALESCE(SUM(CASE WHEN FIND_IN_SET(ServiceId, REPLACE(v_conference_list, ' ', '')) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0),
           COALESCE(ROUND(SUM(CASE WHEN DATE(Date) = v_date AND FIND_IN_SET(ServiceId, REPLACE(v_vpth_list, ' ', '')) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0), 0),
           COALESCE(SUM(CASE WHEN FIND_IN_SET(ServiceId, REPLACE(v_vpth_list, ' ', '')) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0),
           COALESCE(ROUND(SUM(CASE WHEN DATE(Date) = v_date AND FIND_IN_SET(ServiceId, REPLACE(v_shop_list, ' ', '')) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0), 0),
           COALESCE(SUM(CASE WHEN FIND_IN_SET(ServiceId, REPLACE(v_shop_list, ' ', '')) > 0 THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0),
           COALESCE(ROUND(SUM(CASE WHEN DATE(Date) = v_date
                AND FIND_IN_SET(ServiceId, REPLACE(v_room_rev_list, ' ', '')) = 0
                AND FIND_IN_SET(ServiceId, REPLACE(v_fb_list, ' ', '')) = 0
                AND FIND_IN_SET(ServiceId, REPLACE(v_conference_list, ' ', '')) = 0
                AND FIND_IN_SET(ServiceId, REPLACE(v_minibar_list, ' ', '')) = 0
                AND FIND_IN_SET(ServiceId, REPLACE(v_laundry_list, ' ', '')) = 0
                AND FIND_IN_SET(ServiceId, REPLACE(v_transport_list, ' ', '')) = 0
                AND FIND_IN_SET(ServiceId, REPLACE(v_vpth_list, ' ', '')) = 0
                AND FIND_IN_SET(ServiceId, REPLACE(v_shop_list, ' ', '')) = 0
                THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0), 0),
           COALESCE(SUM(CASE WHEN
                FIND_IN_SET(ServiceId, REPLACE(v_room_rev_list, ' ', '')) = 0
                AND FIND_IN_SET(ServiceId, REPLACE(v_fb_list, ' ', '')) = 0
                AND FIND_IN_SET(ServiceId, REPLACE(v_conference_list, ' ', '')) = 0
                AND FIND_IN_SET(ServiceId, REPLACE(v_minibar_list, ' ', '')) = 0
                AND FIND_IN_SET(ServiceId, REPLACE(v_laundry_list, ' ', '')) = 0
                AND FIND_IN_SET(ServiceId, REPLACE(v_transport_list, ' ', '')) = 0
                AND FIND_IN_SET(ServiceId, REPLACE(v_vpth_list, ' ', '')) = 0
                AND FIND_IN_SET(ServiceId, REPLACE(v_shop_list, ' ', '')) = 0
                THEN COALESCE(TotalAmount0, Amount, 0) ELSE 0 END), 0)
      INTO v_total_day, v_total_month, v_room_day, v_room_month, v_fb_day, v_fb_month,
           v_mb_day, v_mb_month, v_la_day, v_la_month, v_transport_day, v_transport_month,
           v_conference_day, v_conference_month, v_vpth_day, v_vpth_month,
           v_shop_day, v_shop_month, v_other_day, v_other_month
      FROM service_bills
     WHERE COALESCE(Edit, 0) = 0
       AND DATE(Date) BETWEEN v_month_start AND v_date;

    /* Check-in (sp_279:45-49) */
    SELECT COUNT(*) INTO v_checkin
      FROM booking_rooms br
      LEFT JOIN bookings b ON b.id = br.booking_id
      LEFT JOIN registration_statuses rs ON rs.id = b.registration_status_id
     WHERE COALESCE(br.actual_arrival_date, br.arrival_date) = v_date
       AND br.status IN (0, 1, 2)
       AND COALESCE(rs.is_availability, 1) = 1
       AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%');

    /* Check-out (sp_279:51-57: pt.CheckoutDate = @date) */
    SELECT COUNT(*) INTO v_checkout
      FROM booking_rooms br
      LEFT JOIN bookings b ON b.id = br.booking_id
      LEFT JOIN registration_statuses rs ON rs.id = b.registration_status_id
     WHERE COALESCE(br.CheckoutDate, br.departure_date) = v_date
       AND br.status IN (0, 1, 2)
       AND COALESCE(rs.is_availability, 1) = 1
       AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%');

    /* End-of-day occupied rooms (sp_279:59-66, excluding Cancelled/No-Show status 3,4) */
    DROP TEMPORARY TABLE IF EXISTS tmp_ds_occ;
    CREATE TEMPORARY TABLE tmp_ds_occ (
        room_id VARCHAR(64) NOT NULL PRIMARY KEY,
        actual_arrival DATE NULL
    ) AS
    SELECT room_id, MIN(actual_arrival) AS actual_arrival
      FROM (
          SELECT br.id AS room_id, COALESCE(br.actual_arrival_date, br.arrival_date) AS actual_arrival
          FROM room_night_bills rnb
          INNER JOIN service_bills sb ON sb.Ma = rnb.bill_id AND COALESCE(sb.Edit, 0) = 0
          INNER JOIN booking_rooms br ON br.id = COALESCE(NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0'), NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0'))
          LEFT JOIN bookings b ON b.id = br.booking_id
          LEFT JOIN registration_statuses rs ON rs.id = b.registration_status_id
          WHERE sb.ServiceId = 'RM'
            AND rnb.is_room_night = 1
            AND DATE(sb.Date) = v_date
            AND br.status NOT IN (3, 4)
            AND COALESCE(rs.is_availability, 1) = 1
            AND COALESCE(br.is_day_use, 0) = 0
          UNION ALL
          SELECT br.id AS room_id, COALESCE(br.actual_arrival_date, br.arrival_date) AS actual_arrival
          FROM booking_rooms br
          LEFT JOIN bookings b ON b.id = br.booking_id
          LEFT JOIN registration_statuses rs ON rs.id = b.registration_status_id
          WHERE v_date >= v_system_date
            AND br.deleted_at IS NULL
            AND br.status IN (0, 1)
            AND v_date >= br.arrival_date
            AND v_date < COALESCE(br.CheckoutDate, br.departure_date)
            AND COALESCE(rs.is_availability, 1) = 1
            AND COALESCE(br.is_day_use, 0) = 0
            AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
      ) occ_rooms
      GROUP BY room_id;

    SELECT COUNT(*),
           SUM(CASE WHEN actual_arrival < v_date THEN 1 ELSE 0 END)
      INTO v_inhouse, v_inhouse_daily
      FROM tmp_ds_occ;
    SET v_inhouse_daily = COALESCE(v_inhouse_daily, 0);
    DROP TEMPORARY TABLE IF EXISTS tmp_ds_occ;

    /* FOC day & month (sp_279:37-41, 100-108) */
    SELECT COUNT(*) INTO v_foc_day
      FROM room_night_bills rnb
      INNER JOIN service_bills sb ON sb.Ma = rnb.bill_id AND COALESCE(sb.Edit, 0) = 0
      LEFT JOIN booking_rooms br ON br.id = COALESCE(NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0'), NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0'))
      LEFT JOIN bookings b ON b.id = br.booking_id
      LEFT JOIN registration_statuses rs ON rs.id = b.registration_status_id
     WHERE sb.ServiceId = 'RM' AND rnb.is_room_night = 1 AND DATE(sb.Date) = v_date
       AND COALESCE(rs.is_availability, 1) = 1
       AND (rnb.rate_code = 'FOC' OR (COALESCE(sb.TotalAmount0, rnb.rate, 0) = 0 AND COALESCE(rnb.rate_code, '') <> 'HU'));

    SELECT COUNT(*) INTO v_foc_month
      FROM room_night_bills rnb
      INNER JOIN service_bills sb ON sb.Ma = rnb.bill_id AND COALESCE(sb.Edit, 0) = 0
      LEFT JOIN booking_rooms br ON br.id = COALESCE(NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0'), NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0'))
      LEFT JOIN bookings b ON b.id = br.booking_id
      LEFT JOIN registration_statuses rs ON rs.id = b.registration_status_id
     WHERE sb.ServiceId = 'RM' AND rnb.is_room_night = 1 AND DATE(sb.Date) BETWEEN v_month_start AND v_date
       AND COALESCE(rs.is_availability, 1) = 1
       AND (rnb.rate_code = 'FOC' OR (COALESCE(sb.TotalAmount0, rnb.rate, 0) = 0 AND COALESCE(rnb.rate_code, '') <> 'HU'));

    /* RoomAvailable: snapshot if present, else total non-internal rooms MINUS OOO only (historical + active, NOT OOS!) */
    SELECT MAX(room_available) INTO v_snapshot_avail
      FROM night_audit_room_sales_forecast_snapshots
     WHERE snapshot_date = v_date;

    IF v_snapshot_avail IS NOT NULL AND v_snapshot_avail > 0 THEN
        SET v_room_available = v_snapshot_avail;
    ELSE
        SELECT COUNT(*) INTO v_room_available FROM rooms WHERE COALESCE(is_internal, 0) = 0;
        SET v_room_available = GREATEST(v_room_available - (
            SELECT COUNT(DISTINCT room_number) FROM room_locks
             WHERE lock_type IN ('OOO', 'OOS')
               AND DATE(start_date) <= v_date
               AND DATE(end_date) >= v_date
        ), 0);
    END IF;

    /* ADR room revenue excluding DayUse & No-Show/Cancelled (sp_279:77-98) */
    SELECT COALESCE(SUM(COALESCE(sb.TotalAmount0, sb.Amount, 0)), 0) INTO v_adr_room_rev
      FROM service_bills sb
      LEFT JOIN booking_rooms br1 ON br1.id = sb.RentalRoomId1
      LEFT JOIN booking_rooms br2 ON br2.id = sb.RentalRoomId2
     WHERE COALESCE(sb.Edit, 0) = 0
       AND DATE(sb.Date) = v_date
       AND COALESCE(br1.is_day_use, br2.is_day_use, 0) = 0
       AND COALESCE(br1.status, br2.status, 0) NOT IN (3, 4)
       AND (
           (v_include_others = 1 AND FIND_IN_SET(sb.ServiceId, REPLACE(v_adr_rev_list, ' ', '')) > 0)
           OR (v_include_others <> 1 AND sb.ServiceId = 'RM')
       );

    SET v_occ = CASE WHEN v_room_available > 0 THEN ROUND(v_inhouse * 100.0 / v_room_available, 2) ELSE 0 END;
    SET v_adr = CASE WHEN v_inhouse > 0 THEN ROUND(v_adr_room_rev / v_inhouse, 0) ELSE 0 END;

    SELECT * FROM (
        SELECT '1-1' AS SortOrder, 1 AS GroupIndex, 'Tổng doanh thu' AS Content, v_total_day AS DateAmount, v_total_month AS MonthAmount, NULL AS PlanAmount, NULL AS Rate, 1 AS IsBold, '' AS CustomText
        UNION ALL SELECT '1-2',1,'Doanh thu phòng',v_room_day,v_room_month,NULL,NULL,0,''
        UNION ALL SELECT '1-3',1,'Doanh thu nhà hàng',v_fb_day,v_fb_month,NULL,NULL,0,''
        UNION ALL SELECT '1-4',1,'Doanh thu hội nghị',v_conference_day,v_conference_month,NULL,NULL,0,''
        UNION ALL SELECT '1-5',1,'Doanh thu Minibar',v_mb_day,v_mb_month,NULL,NULL,0,''
        UNION ALL SELECT '1-6',1,'Doanh thu VPTH',v_vpth_day,v_vpth_month,NULL,NULL,0,''
        UNION ALL SELECT '1-7',1,'Doanh thu giặt ủi',v_la_day,v_la_month,NULL,NULL,0,''
        UNION ALL SELECT '1-8',1,'Doanh thu shop',v_shop_day,v_shop_month,NULL,NULL,0,''
        UNION ALL SELECT '1-9',1,'Doanh thu vận chuyển',v_transport_day,v_transport_month,NULL,NULL,0,''
        UNION ALL SELECT '1-10',1,'Doanh thu dịch vụ khác',v_other_day,v_other_month,NULL,NULL,0,''
        UNION ALL SELECT '1-11',1,'FOC',v_foc_day,v_foc_month,NULL,NULL,0,''
        UNION ALL SELECT '2-1',2,'Hoạt động khách sạn',NULL,NULL,NULL,NULL,1,''
        UNION ALL SELECT '2-2',2,'Số phòng In house',v_inhouse_daily,NULL,NULL,NULL,0,''
        UNION ALL SELECT '2-3',2,'Check in',v_checkin,NULL,NULL,NULL,0,''
        UNION ALL SELECT '2-4',2,'Check out',v_checkout,NULL,NULL,NULL,0,''
        UNION ALL SELECT '2-5',2,'Số phòng ở cuối ngày',v_inhouse,NULL,NULL,NULL,0,''
        UNION ALL SELECT '3-1',3,'Công suất phòng (OCC)/%',v_occ,NULL,NULL,NULL,1,CONCAT(FORMAT(v_occ, 2), '%')
        UNION ALL SELECT '4-1',4,'Giá phòng bình quân (ADR)',v_adr,NULL,NULL,NULL,1,''
        UNION ALL SELECT '5-1',5,'Ý kiến khách hàng',NULL,NULL,NULL,NULL,1,''
        UNION ALL SELECT '6-1',6,'Tình trạng cơ sở vật chất',NULL,NULL,NULL,NULL,1,''
        UNION ALL SELECT '6-2',6,'Tình trạng cơ sở vật chất',1,NULL,NULL,NULL,1,'Đã hoàn tất'
        UNION ALL SELECT '7-1',7,'Đề xuất',NULL,NULL,NULL,NULL,1,''
    ) AS result_rows ORDER BY GroupIndex, CAST(SUBSTRING_INDEX(SortOrder, '-', -1) AS UNSIGNED);
END
SQL);

        $this->syncTemplates('DAILY_SUMMARY', 'DAILY_SUMMARY_REFERENCE', database_path('report_templates/daily_summary_reference.php'), $now);
    }

    private function updateSalespersonRevenueReports($now): void
    {
        DB::unprepared('DROP PROCEDURE IF EXISTS `rpt_salesperson_revenue_summary`');
        DB::unprepared(<<<'SQL'
CREATE PROCEDURE rpt_salesperson_revenue_summary(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_filter_mode INT,
    IN p_sales_person VARCHAR(200),
    IN p_market_segment VARCHAR(50),
    IN p_company_id VARCHAR(50),
    IN p_group_by VARCHAR(20),
    IN p_view_by_time TINYINT,
    IN p_from_time VARCHAR(10),
    IN p_to_time VARCHAR(10)
)
READS SQL DATA
BEGIN
    DECLARE v_from DATE DEFAULT COALESCE(p_from_date, CURRENT_DATE());
    DECLARE v_to DATE DEFAULT COALESCE(p_to_date, CURRENT_DATE());
    DECLARE v_system_date DATE;
    DECLARE v_room_count INT DEFAULT 0;
    DECLARE v_ooo_nights INT DEFAULT 0;
    DECLARE v_capacity DECIMAL(15,2) DEFAULT 1;
    DECLARE v_revenue_list TEXT DEFAULT 'RM,EB,EI,EP,ER,LO,UP,KI,TB,NB,NS';

    SELECT COALESCE(MAX(DATE(system_date)), CURRENT_DATE()) INTO v_system_date FROM system_date_rolls;
    SELECT COALESCE(NULLIF(MAX(CASE WHEN LOWER(name) = 'revenue' THEN value END), ''), v_revenue_list)
      INTO v_revenue_list FROM hotel_configs;

    SELECT COUNT(*) INTO v_room_count FROM rooms WHERE COALESCE(is_internal, 0) = 0;

    WITH RECURSIVE cap_days AS (
        SELECT v_from AS dt
        UNION ALL
        SELECT DATE_ADD(dt, INTERVAL 1 DAY) FROM cap_days WHERE dt < v_to
    )
    SELECT COALESCE(SUM(ooo_cnt), 0) INTO v_ooo_nights
    FROM (
        SELECT cd.dt, COUNT(DISTINCT rl.room_number) AS ooo_cnt
        FROM cap_days cd
        LEFT JOIN room_locks rl
            ON rl.lock_type = 'OOO'
           AND DATE(rl.start_date) <= cd.dt
           AND DATE(rl.end_date) >= cd.dt
        GROUP BY cd.dt
    ) d_ooo;

    SET v_capacity = GREATEST((v_room_count * (DATEDIFF(v_to, v_from) + 1)) - v_ooo_nights, 1);

    DROP TEMPORARY TABLE IF EXISTS tmp_sp_bookings;
    CREATE TEMPORARY TABLE tmp_sp_bookings (
        booking_id BIGINT NOT NULL PRIMARY KEY,
        arrival_date DATE NULL,
        departure_date DATE NULL,
        sales_person VARCHAR(100) NOT NULL DEFAULT '',
        company_id BIGINT NULL,
        market_id BIGINT NULL,
        is_availability TINYINT NOT NULL DEFAULT 1
    ) AS
    SELECT
        b.id AS booking_id,
        b.arrival_date,
        COALESCE(b.departure_date, DATE_ADD(b.arrival_date, INTERVAL COALESCE(b.num_of_days, 0) DAY)) AS departure_date,
        COALESCE(NULLIF(TRIM(b.sales_person), ''), '') AS sales_person,
        b.company_id,
        b.market_id,
        COALESCE(rs.is_availability, 1) AS is_availability
    FROM bookings b
    LEFT JOIN registration_statuses rs ON rs.id = b.registration_status_id
    LEFT JOIN markets m ON m.id = b.market_id
    WHERE b.deleted_at IS NULL
      AND (
          (COALESCE(p_filter_mode, 1) = 1 AND b.arrival_date BETWEEN v_from AND v_to)
          OR (COALESCE(p_filter_mode, 1) = 2)
      )
      AND (COALESCE(TRIM(p_sales_person), '') = '' OR FIND_IN_SET(COALESCE(b.sales_person, ''), REPLACE(TRIM(p_sales_person), ' ', '')) > 0)
      AND (COALESCE(TRIM(p_market_segment), '') = '' OR CAST(b.market_id AS CHAR) = TRIM(p_market_segment) OR m.code = TRIM(p_market_segment))
      AND (COALESCE(TRIM(p_company_id), '') IN ('', '0') OR CAST(b.company_id AS CHAR) = TRIM(p_company_id));

    DROP TEMPORARY TABLE IF EXISTS tmp_sp_bill_tax;
    CREATE TEMPORARY TABLE tmp_sp_bill_tax (
        BillServiceId BIGINT NOT NULL PRIMARY KEY,
        TaxAmount DECIMAL(15,2) NOT NULL DEFAULT 0
    ) AS
    SELECT d.BillServiceId, SUM(COALESCE(d.TaxAmount, 0)) AS TaxAmount
    FROM service_bill_details d
    GROUP BY d.BillServiceId;

    DROP TEMPORARY TABLE IF EXISTS tmp_sp_rev_lines;
    CREATE TEMPORARY TABLE tmp_sp_rev_lines AS
    WITH RECURSIVE proj_days AS (
        SELECT GREATEST(v_system_date, COALESCE((SELECT MIN(arrival_date) FROM tmp_sp_bookings), v_from)) AS dt
        UNION ALL
        SELECT DATE_ADD(dt, INTERVAL 1 DAY)
        FROM proj_days
        WHERE dt < GREATEST(v_to, COALESCE((SELECT MAX(departure_date) FROM tmp_sp_bookings), v_to))
          AND dt < DATE_ADD(v_to, INTERVAL 180 DAY)
    )
    /* 1. Billed room nights (SP3004 + SP3000) */
    SELECT
        tb.booking_id,
        tb.sales_person,
        tb.is_availability,
        'RM' AS ServiceId,
        COALESCE(sb.DepartmentId, 'FO') AS DepartmentId,
        DATE(sb.Date) AS rev_date,
        COALESCE(sb.TotalAmount0, rnb.rate, sb.Amount, 0) AS Amount,
        COALESCE(bt.TaxAmount, ROUND(COALESCE(sb.TotalAmount0, sb.Amount, 0) * COALESCE(sb.Tax, 0) / NULLIF(100.0 + COALESCE(sb.Tax, 0), 0), 2), 0) AS TaxAmount,
        CASE WHEN COALESCE(rnb.is_room_night, 0) = 1 AND COALESCE(br1.status, br2.status, 0) NOT IN (3, 4) THEN 1 ELSE 0 END AS is_room_night,
        COALESCE(rnb.rate_code, '') AS RateCode,
        COALESCE(NULLIF(COALESCE(br1.base_price, br2.base_price), 0), sb.TotalAmount0, rnb.rate, sb.Amount, 0) AS OriginalAmount
    FROM room_night_bills rnb
    INNER JOIN service_bills sb ON sb.Ma = rnb.bill_id AND COALESCE(sb.Edit, 0) = 0
    LEFT JOIN booking_rooms br1 ON br1.id = sb.RentalRoomId1
    LEFT JOIN booking_rooms br2 ON br2.id = sb.RentalRoomId2
    INNER JOIN tmp_sp_bookings tb ON tb.booking_id = COALESCE(br1.booking_id, br2.booking_id, NULLIF(sb.RegisterID2, 0), NULLIF(sb.RegisterId1, 0))
    LEFT JOIN tmp_sp_bill_tax bt ON bt.BillServiceId = sb.Ma
    WHERE (
        (COALESCE(p_filter_mode, 1) = 1 AND DATE(sb.Date) < v_system_date)
        OR (COALESCE(p_filter_mode, 1) = 2 AND DATE(sb.Date) BETWEEN v_from AND LEAST(v_to, DATE_SUB(v_system_date, INTERVAL 1 DAY)))
    )

    UNION ALL

    /* 2. Billed non-RM services */
    SELECT
        tb.booking_id,
        tb.sales_person,
        tb.is_availability,
        UPPER(COALESCE(sb.ServiceId, '')) AS ServiceId,
        COALESCE(sb.DepartmentId, 'FO') AS DepartmentId,
        DATE(sb.Date) AS rev_date,
        COALESCE(sb.TotalAmount0, sb.Amount, 0) AS Amount,
        COALESCE(bt.TaxAmount, ROUND(COALESCE(sb.TotalAmount0, sb.Amount, 0) * COALESCE(sb.Tax, 0) / NULLIF(100.0 + COALESCE(sb.Tax, 0), 0), 2), 0) AS TaxAmount,
        0 AS is_room_night,
        '' AS RateCode,
        COALESCE(sb.TotalAmount0, sb.Amount, 0) AS OriginalAmount
    FROM service_bills sb
    LEFT JOIN booking_rooms br1 ON br1.id = sb.RentalRoomId1
    LEFT JOIN booking_rooms br2 ON br2.id = sb.RentalRoomId2
    INNER JOIN tmp_sp_bookings tb ON tb.booking_id = COALESCE(br1.booking_id, br2.booking_id, NULLIF(sb.RegisterID2, 0), NULLIF(sb.RegisterId1, 0))
    LEFT JOIN tmp_sp_bill_tax bt ON bt.BillServiceId = sb.Ma
    WHERE COALESCE(sb.Edit, 0) = 0
      AND UPPER(COALESCE(sb.ServiceId, '')) <> 'RM'
      AND (
          (COALESCE(p_filter_mode, 1) = 1 AND DATE(sb.Date) < v_system_date)
          OR (COALESCE(p_filter_mode, 1) = 2 AND DATE(sb.Date) BETWEEN v_from AND LEAST(v_to, DATE_SUB(v_system_date, INTERVAL 1 DAY)))
      )

    UNION ALL

    /* 3. Projected unbilled RM nights >= v_system_date (func_054 future branch) */
    SELECT
        tb.booking_id,
        tb.sales_person,
        tb.is_availability,
        'RM' AS ServiceId,
        'FO' AS DepartmentId,
        pd.dt AS rev_date,
        COALESCE(br.rate, 0) AS Amount,
        0 AS TaxAmount,
        1 AS is_room_night,
        COALESCE(br.rate_code, '') AS RateCode,
        COALESCE(NULLIF(br.base_price, 0), br.rate, 0) AS OriginalAmount
    FROM booking_rooms br
    INNER JOIN tmp_sp_bookings tb ON tb.booking_id = br.booking_id
    INNER JOIN proj_days pd
        ON pd.dt >= br.arrival_date
       AND pd.dt < COALESCE(br.CheckoutDate, br.departure_date, tb.departure_date)
       AND (COALESCE(p_filter_mode, 1) = 1 OR pd.dt BETWEEN v_from AND v_to)
    WHERE br.deleted_at IS NULL
      AND br.status IN (0, 1)
      AND COALESCE(br.is_day_use, 0) = 0

    UNION ALL

    /* 4. Projected unbilled supplementary services >= v_system_date (SP2102) */
    SELECT
        tb.booking_id,
        tb.sales_person,
        tb.is_availability,
        UPPER(COALESCE(brs.service_code, '')) AS ServiceId,
        COALESCE(brs.department, 'FO') AS DepartmentId,
        DATE(brs.service_date) AS rev_date,
        COALESCE(brs.total_amount, brs.quantity * brs.rate, 0) AS Amount,
        0 AS TaxAmount,
        0 AS is_room_night,
        '' AS RateCode,
        COALESCE(brs.total_amount, brs.quantity * brs.rate, 0) AS OriginalAmount
    FROM booking_room_services brs
    INNER JOIN booking_rooms br ON br.id = brs.booking_room_id AND br.deleted_at IS NULL
    INNER JOIN tmp_sp_bookings tb ON tb.booking_id = br.booking_id
    WHERE brs.deleted_at IS NULL
      AND br.status IN (0, 1)
      AND brs.service_bill_id IS NULL
      AND COALESCE(brs.is_posted, 0) = 0
      AND UPPER(COALESCE(brs.service_code, '')) <> 'RM'
      AND DATE(brs.service_date) >= v_system_date
      AND (COALESCE(p_filter_mode, 1) = 1 OR DATE(brs.service_date) BETWEEN v_from AND v_to);

    WITH guest_agg AS (
        SELECT
            tb.sales_person,
            SUM(COALESCE(br.adults, 0) + COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0)) AS GuestQty
        FROM tmp_sp_bookings tb
        INNER JOIN booking_rooms br ON br.booking_id = tb.booking_id AND br.deleted_at IS NULL AND br.status NOT IN (3, 4)
        WHERE tb.is_availability = 1
          AND tb.booking_id IN (SELECT DISTINCT booking_id FROM tmp_sp_rev_lines)
        GROUP BY tb.sales_person
    ), sp_agg AS (
        SELECT
            sales_person AS SalesPersonCode,
            sales_person AS SalesPersonName,
            SUM(CASE WHEN is_availability = 1 AND FIND_IN_SET(ServiceId, REPLACE(v_revenue_list, ' ', '')) > 0 AND is_room_night = 1 THEN 1 ELSE 0 END) AS RoomNights,
            SUM(CASE WHEN is_availability = 1 AND FIND_IN_SET(ServiceId, REPLACE(v_revenue_list, ' ', '')) > 0 AND is_room_night = 1 AND (RateCode LIKE '%FOC%' OR (Amount = 0 AND RateCode NOT LIKE '%HU%')) THEN 1 ELSE 0 END) AS FocRoomNights,
            SUM(CASE WHEN is_availability = 1 AND FIND_IN_SET(ServiceId, REPLACE(v_revenue_list, ' ', '')) > 0 AND is_room_night = 1 AND RateCode LIKE '%HU%' THEN 1 ELSE 0 END) AS HuRoomNights,
            ROUND(SUM(CASE WHEN FIND_IN_SET(ServiceId, REPLACE(v_revenue_list, ' ', '')) > 0 THEN Amount ELSE 0 END), 0) AS RoomRevenue,
            ROUND(SUM(CASE WHEN DepartmentId = 'FB' OR ServiceId IN ('FB','RF','RB','OT') THEN Amount ELSE 0 END), 0) AS FbRevenue,
            ROUND(SUM(CASE WHEN FIND_IN_SET(ServiceId, REPLACE(v_revenue_list, ' ', '')) = 0 AND COALESCE(DepartmentId, '') <> 'FB' AND ServiceId NOT IN ('FB','RF','RB','OT') THEN Amount ELSE 0 END), 0) AS OtherRevenue,
            ROUND(SUM(Amount), 0) AS TotalRevenue,
            ROUND(SUM(Amount) - SUM(TaxAmount), 0) AS RevWithoutTax,
            ROUND(SUM(OriginalAmount), 0) AS OriginalAmount
        FROM tmp_sp_rev_lines
        GROUP BY sales_person
    )
    SELECT
        a.SalesPersonCode,
        a.SalesPersonName,
        ROUND(a.RoomNights * 100.0 / v_capacity, 2) AS OccupancyRate,
        a.RoomNights,
        a.FocRoomNights,
        a.HuRoomNights,
        COALESCE(g.GuestQty, 0) AS GuestQty,
        CASE WHEN a.RoomNights > 0 THEN ROUND(a.TotalRevenue / a.RoomNights, 0) ELSE 0 END AS ActualADR,
        CASE WHEN (a.RoomNights - a.FocRoomNights - a.HuRoomNights) > 0 THEN ROUND(a.OriginalAmount / (a.RoomNights - a.FocRoomNights - a.HuRoomNights), 0) ELSE 0 END AS RackADR,
        a.RoomRevenue,
        a.FbRevenue,
        a.OtherRevenue,
        a.RevWithoutTax,
        a.TotalRevenue,
        a.OriginalAmount,
        v_capacity AS RoomAvailable
    FROM sp_agg a
    LEFT JOIN guest_agg g ON g.sales_person = a.SalesPersonCode
    ORDER BY
        CASE WHEN UPPER(COALESCE(p_group_by, '')) = 'NAME' THEN a.SalesPersonName END ASC,
        a.TotalRevenue DESC,
        a.SalesPersonName ASC;

    DROP TEMPORARY TABLE IF EXISTS tmp_sp_bookings;
    DROP TEMPORARY TABLE IF EXISTS tmp_sp_bill_tax;
    DROP TEMPORARY TABLE IF EXISTS tmp_sp_rev_lines;
END
SQL);

        DB::unprepared('DROP PROCEDURE IF EXISTS `rpt_salesperson_revenue_detail`');
        DB::unprepared(<<<'SQL'
CREATE PROCEDURE rpt_salesperson_revenue_detail(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_filter_mode INT,
    IN p_sales_person VARCHAR(200),
    IN p_market_segment VARCHAR(50),
    IN p_company_id VARCHAR(50),
    IN p_group_by VARCHAR(20),
    IN p_view_by_time TINYINT,
    IN p_from_time VARCHAR(10),
    IN p_to_time VARCHAR(10)
)
READS SQL DATA
BEGIN
    DECLARE v_from DATE DEFAULT COALESCE(p_from_date, CURRENT_DATE());
    DECLARE v_to DATE DEFAULT COALESCE(p_to_date, CURRENT_DATE());
    DECLARE v_system_date DATE;
    DECLARE v_prefix VARCHAR(50) DEFAULT '';
    DECLARE v_revenue_list TEXT DEFAULT 'RM,EB,EI,EP,ER,LO,UP,KI,TB,NB,NS';

    SELECT COALESCE(prefix_booking_id, '') INTO v_prefix FROM hotel_settings ORDER BY id LIMIT 1;
    SELECT COALESCE(MAX(DATE(system_date)), CURRENT_DATE()) INTO v_system_date FROM system_date_rolls;
    SELECT COALESCE(NULLIF(MAX(CASE WHEN LOWER(name) = 'revenue' THEN value END), ''), v_revenue_list)
      INTO v_revenue_list FROM hotel_configs;

    DROP TEMPORARY TABLE IF EXISTS tmp_spd_bookings;
    CREATE TEMPORARY TABLE tmp_spd_bookings (
        booking_id BIGINT NOT NULL PRIMARY KEY,
        booking_name VARCHAR(255) NOT NULL DEFAULT '',
        arrival_date DATE NULL,
        departure_date DATE NULL,
        sales_person VARCHAR(100) NOT NULL DEFAULT '',
        user_created VARCHAR(100) NOT NULL DEFAULT '',
        company_name VARCHAR(255) NOT NULL DEFAULT 'KHÁCH LẺ',
        market_segment VARCHAR(255) NOT NULL DEFAULT '',
        is_availability TINYINT NOT NULL DEFAULT 1
    ) AS
    SELECT
        b.id AS booking_id,
        COALESCE(NULLIF(b.booking_name, ''), '') AS booking_name,
        b.arrival_date,
        COALESCE(b.departure_date, DATE_ADD(b.arrival_date, INTERVAL COALESCE(b.num_of_days, 0) DAY)) AS departure_date,
        COALESCE(NULLIF(TRIM(b.sales_person), ''), '') AS sales_person,
        COALESCE(NULLIF(TRIM(b.created_by), ''), '') AS user_created,
        COALESCE(NULLIF(c.name, ''), 'KHÁCH LẺ') AS company_name,
        COALESCE(NULLIF(m.name, ''), NULLIF(m.code, ''), '') AS market_segment,
        COALESCE(rs.is_availability, 1) AS is_availability
    FROM bookings b
    LEFT JOIN registration_statuses rs ON rs.id = b.registration_status_id
    LEFT JOIN companies c ON c.id = b.company_id
    LEFT JOIN markets m ON m.id = b.market_id
    WHERE b.deleted_at IS NULL
      AND (
          (COALESCE(p_filter_mode, 1) = 1 AND b.arrival_date BETWEEN v_from AND v_to)
          OR (COALESCE(p_filter_mode, 1) = 2)
      )
      AND (COALESCE(TRIM(p_sales_person), '') = '' OR FIND_IN_SET(COALESCE(b.sales_person, ''), REPLACE(TRIM(p_sales_person), ' ', '')) > 0)
      AND (COALESCE(TRIM(p_market_segment), '') = '' OR CAST(b.market_id AS CHAR) = TRIM(p_market_segment) OR m.code = TRIM(p_market_segment))
      AND (COALESCE(TRIM(p_company_id), '') IN ('', '0') OR CAST(b.company_id AS CHAR) = TRIM(p_company_id));

    DROP TEMPORARY TABLE IF EXISTS tmp_spd_rev;
    CREATE TEMPORARY TABLE tmp_spd_rev AS
    WITH RECURSIVE proj_days AS (
        SELECT GREATEST(v_system_date, COALESCE((SELECT MIN(arrival_date) FROM tmp_spd_bookings), v_from)) AS dt
        UNION ALL
        SELECT DATE_ADD(dt, INTERVAL 1 DAY)
        FROM proj_days
        WHERE dt < GREATEST(v_to, COALESCE((SELECT MAX(departure_date) FROM tmp_spd_bookings), v_to))
          AND dt < DATE_ADD(v_to, INTERVAL 180 DAY)
    ), spd_lines AS (
        SELECT
            tb.booking_id,
            'RM' AS ServiceId,
            COALESCE(sb.DepartmentId, 'FO') AS DepartmentId,
            COALESCE(sb.TotalAmount0, rnb.rate, sb.Amount, 0) AS Amount,
            CASE WHEN COALESCE(rnb.is_room_night, 0) = 1 AND tb.is_availability = 1 AND COALESCE(br1.status, br2.status, 0) NOT IN (3, 4) THEN 1 ELSE 0 END AS is_room_night,
            COALESCE(rnb.rate_code, '') AS RateCode,
            COALESCE(NULLIF(COALESCE(br1.base_price, br2.base_price), 0), sb.TotalAmount0, rnb.rate, sb.Amount, 0) AS OriginalAmount
        FROM room_night_bills rnb
        INNER JOIN service_bills sb ON sb.Ma = rnb.bill_id AND COALESCE(sb.Edit, 0) = 0
        LEFT JOIN booking_rooms br1 ON br1.id = sb.RentalRoomId1
        LEFT JOIN booking_rooms br2 ON br2.id = sb.RentalRoomId2
        INNER JOIN tmp_spd_bookings tb ON tb.booking_id = COALESCE(br1.booking_id, br2.booking_id, NULLIF(sb.RegisterID2, 0), NULLIF(sb.RegisterId1, 0))
        WHERE (
            (COALESCE(p_filter_mode, 1) = 1 AND DATE(sb.Date) < v_system_date)
            OR (COALESCE(p_filter_mode, 1) = 2 AND DATE(sb.Date) BETWEEN v_from AND LEAST(v_to, DATE_SUB(v_system_date, INTERVAL 1 DAY)))
        )

        UNION ALL

        SELECT
            tb.booking_id,
            UPPER(COALESCE(sb.ServiceId, '')) AS ServiceId,
            COALESCE(sb.DepartmentId, 'FO') AS DepartmentId,
            COALESCE(sb.TotalAmount0, sb.Amount, 0) AS Amount,
            0 AS is_room_night,
            '' AS RateCode,
            COALESCE(sb.TotalAmount0, sb.Amount, 0) AS OriginalAmount
        FROM service_bills sb
        LEFT JOIN booking_rooms br1 ON br1.id = sb.RentalRoomId1
        LEFT JOIN booking_rooms br2 ON br2.id = sb.RentalRoomId2
        INNER JOIN tmp_spd_bookings tb ON tb.booking_id = COALESCE(br1.booking_id, br2.booking_id, NULLIF(sb.RegisterID2, 0), NULLIF(sb.RegisterId1, 0))
        WHERE COALESCE(sb.Edit, 0) = 0
          AND UPPER(COALESCE(sb.ServiceId, '')) <> 'RM'
          AND (
              (COALESCE(p_filter_mode, 1) = 1 AND DATE(sb.Date) < v_system_date)
              OR (COALESCE(p_filter_mode, 1) = 2 AND DATE(sb.Date) BETWEEN v_from AND LEAST(v_to, DATE_SUB(v_system_date, INTERVAL 1 DAY)))
          )

        UNION ALL

        SELECT
            tb.booking_id,
            'RM' AS ServiceId,
            'FO' AS DepartmentId,
            COALESCE(br.rate, 0) AS Amount,
            CASE WHEN tb.is_availability = 1 THEN 1 ELSE 0 END AS is_room_night,
            COALESCE(br.rate_code, '') AS RateCode,
            COALESCE(NULLIF(br.base_price, 0), br.rate, 0) AS OriginalAmount
        FROM booking_rooms br
        INNER JOIN tmp_spd_bookings tb ON tb.booking_id = br.booking_id
        INNER JOIN proj_days pd
            ON pd.dt >= br.arrival_date
           AND pd.dt < COALESCE(br.CheckoutDate, br.departure_date, tb.departure_date)
           AND (COALESCE(p_filter_mode, 1) = 1 OR pd.dt BETWEEN v_from AND v_to)
        WHERE br.deleted_at IS NULL
          AND br.status IN (0, 1)
          AND COALESCE(br.is_day_use, 0) = 0

        UNION ALL

        SELECT
            tb.booking_id,
            UPPER(COALESCE(brs.service_code, '')) AS ServiceId,
            COALESCE(brs.department, 'FO') AS DepartmentId,
            COALESCE(brs.total_amount, brs.quantity * brs.rate, 0) AS Amount,
            0 AS is_room_night,
            '' AS RateCode,
            COALESCE(brs.total_amount, brs.quantity * brs.rate, 0) AS OriginalAmount
        FROM booking_room_services brs
        INNER JOIN booking_rooms br ON br.id = brs.booking_room_id AND br.deleted_at IS NULL
        INNER JOIN tmp_spd_bookings tb ON tb.booking_id = br.booking_id
        WHERE brs.deleted_at IS NULL
          AND br.status IN (0, 1)
          AND brs.service_bill_id IS NULL
          AND COALESCE(brs.is_posted, 0) = 0
          AND UPPER(COALESCE(brs.service_code, '')) <> 'RM'
          AND DATE(brs.service_date) >= v_system_date
          AND (COALESCE(p_filter_mode, 1) = 1 OR DATE(brs.service_date) BETWEEN v_from AND v_to)
    )
    SELECT
        booking_id,
        SUM(CASE WHEN ServiceId = 'RM' AND is_room_night = 1 THEN 1 ELSE 0 END) AS RoomNights,
        SUM(CASE WHEN ServiceId = 'RM' AND is_room_night = 1 AND (RateCode LIKE '%FOC%' OR (Amount = 0 AND RateCode NOT LIKE '%HU%')) THEN 1 ELSE 0 END) AS FocRoomNights,
        SUM(CASE WHEN ServiceId = 'RM' AND is_room_night = 1 AND RateCode LIKE '%HU%' THEN 1 ELSE 0 END) AS HuRoomNights,
        ROUND(SUM(CASE WHEN FIND_IN_SET(ServiceId, REPLACE(v_revenue_list, ' ', '')) > 0 THEN Amount ELSE 0 END), 0) AS RoomRevenue,
        ROUND(SUM(CASE WHEN DepartmentId = 'FB' OR ServiceId IN ('FB','RF','RB','OT') THEN Amount ELSE 0 END), 0) AS FbRevenue,
        ROUND(SUM(CASE WHEN FIND_IN_SET(ServiceId, REPLACE(v_revenue_list, ' ', '')) = 0 AND COALESCE(DepartmentId, '') <> 'FB' AND ServiceId NOT IN ('FB','RF','RB','OT') THEN Amount ELSE 0 END), 0) AS OtherRevenue,
        ROUND(SUM(Amount), 0) AS TotalRevenue,
        ROUND(SUM(OriginalAmount), 0) AS OriginalAmount
    FROM spd_lines
    GROUP BY booking_id;

    WITH pax AS (
        SELECT
            booking_id,
            SUM(COALESCE(adults, 0)) AS Adults,
            SUM(COALESCE(children_qty, 0) + COALESCE(babies, 0)) AS Children
        FROM booking_rooms
        WHERE deleted_at IS NULL AND status NOT IN (3, 4)
        GROUP BY booking_id
    )
    SELECT
        CONCAT(v_prefix, tb.booking_id) AS BookingCode,
        tb.booking_name AS BookingName,
        DATE_FORMAT(tb.arrival_date, '%d/%m/%Y') AS ArrivalDate,
        DATE_FORMAT(tb.departure_date, '%d/%m/%Y') AS DepartureDate,
        COALESCE(r.RoomNights, 0) AS RoomNights,
        COALESCE(r.FocRoomNights, 0) AS FocRoomNights,
        COALESCE(p.Adults, 0) AS Adults,
        COALESCE(p.Children, 0) AS Children,
        COALESCE(p.Adults, 0) + COALESCE(p.Children, 0) AS GuestQty,
        tb.company_name AS CompanyName,
        tb.market_segment AS MarketSegment,
        CASE WHEN (COALESCE(r.RoomNights, 0) - COALESCE(r.FocRoomNights, 0) - COALESCE(r.HuRoomNights, 0)) > 0
             THEN ROUND(COALESCE(r.OriginalAmount, 0) / (COALESCE(r.RoomNights, 0) - COALESCE(r.FocRoomNights, 0) - COALESCE(r.HuRoomNights, 0)), 0)
             ELSE 0 END AS ArrOriginal,
        CASE WHEN COALESCE(r.RoomNights, 0) > 0 THEN ROUND(COALESCE(r.RoomRevenue, 0) / COALESCE(r.RoomNights, 0), 0) ELSE 0 END AS Arr,
        COALESCE(r.RoomRevenue, 0) AS RoomRevenue,
        COALESCE(r.FbRevenue, 0) AS FbRevenue,
        COALESCE(r.OtherRevenue, 0) AS OtherRevenue,
        COALESCE(r.TotalRevenue, 0) AS TotalRevenue,
        tb.user_created AS UserCreated,
        tb.sales_person AS SalesPersonCode,
        tb.sales_person AS SalesPersonName
    FROM tmp_spd_bookings tb
    INNER JOIN tmp_spd_rev r ON r.booking_id = tb.booking_id
    LEFT JOIN pax p ON p.booking_id = tb.booking_id
    ORDER BY
        CASE WHEN UPPER(COALESCE(p_group_by, '')) = 'COMPANY' THEN tb.company_name
             WHEN UPPER(COALESCE(p_group_by, '')) = 'MARKET' THEN tb.market_segment
             ELSE tb.sales_person END ASC,
        tb.arrival_date ASC,
        tb.booking_id ASC;

    DROP TEMPORARY TABLE IF EXISTS tmp_spd_bookings;
    DROP TEMPORARY TABLE IF EXISTS tmp_spd_rev;
END
SQL);

        // Hide the 3 red-crossed time filters (p_view_by_time, p_from_time, p_to_time) from UI while keeping defaults
        foreach (['SALESPERSON_REVENUE_SUMMARY', 'SALESPERSON_REVENUE_DETAIL'] as $code) {
            $raw = DB::table('report_definitions')->where('code', $code)->value('parameter_ui_schema');
            if ($raw) {
                $schema = json_decode((string) $raw, true) ?: [];
                foreach ($schema as &$field) {
                    if (in_array($field['name'] ?? '', ['p_view_by_time', 'p_from_time', 'p_to_time'], true)) {
                        $field['control'] = 'hidden';
                        $field['required'] = false;
                    }
                }
                unset($field);
                DB::table('report_definitions')->where('code', $code)->update([
                    'parameter_ui_schema' => json_encode($schema, JSON_UNESCAPED_UNICODE),
                    'updated_at' => $now,
                ]);
            }
        }

        $this->syncTemplates('SALESPERSON_REVENUE_SUMMARY', 'SALESPERSON_REVENUE_SUMMARY_REFERENCE', database_path('report_templates/salesperson_revenue_summary_reference.php'), $now);
        $this->syncTemplates('SALESPERSON_REVENUE_DETAIL', 'SALESPERSON_REVENUE_DETAIL_REFERENCE', database_path('report_templates/salesperson_revenue_detail_reference.php'), $now);
    }

    private function syncTemplates(string $reportCode, string $templateReportKey, string $providerPath, $now): void
    {
        if (! Schema::hasTable('templates')) {
            return;
        }
        $provider = require $providerPath;
        $def = $provider->definition();
        $ids = DB::table('templates')->where('report', $templateReportKey)->pluck('id')->all();
        if (Schema::hasTable('report_definition_template')) {
            $linked = DB::table('report_definition_template AS rdt')
                ->join('report_definitions AS rd', 'rd.id', '=', 'rdt.report_definition_id')
                ->where('rd.code', $reportCode)
                ->pluck('rdt.template_id')
                ->all();
            $ids = array_values(array_unique(array_merge($ids, $linked)));
        }
        foreach (DB::table('templates')->whereIn('id', $ids)->get(['id', 'css']) as $tpl) {
            $css = $def['css'];
            if (str_contains((string) $tpl->css, 'pms-number-format:legacy-comma') && ! str_contains($css, 'pms-number-format:legacy-comma')) {
                $css = "/* pms-number-format:legacy-comma */\n" . $css;
            }
            $payload = [
                'content_html' => $def['content_html'],
                'content_json' => json_encode($def['content_json'], JSON_UNESCAPED_UNICODE),
                'css' => $css,
                'updated_at' => $now,
            ];
            foreach (['page_size', 'page_orientation', 'margin_top', 'margin_right', 'margin_bottom', 'margin_left'] as $k) {
                if (isset($def[$k])) {
                    $payload[$k] = $def[$k];
                }
            }
            DB::table('templates')->where('id', $tpl->id)->update($payload);
        }
    }

    public function down(): void
    {
        // Forward-only report parity fix.
    }
};
