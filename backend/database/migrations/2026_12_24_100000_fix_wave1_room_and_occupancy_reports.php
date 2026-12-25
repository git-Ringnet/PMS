<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Wave 1 fixes for Room & Occupancy reports (tasks 641, 643, 627, 630, 631):
 *  - rpt_daily_frontdesk (641):
 *      * Breakfast guest count falls back to booking_rooms.adults when a room has no
 *        booking_room_guests records yet.
 *      * CheckinRoom excludes moved-in segments whenever the prior segment is an active
 *        non-same-day stay (immune to stale actual_arrival_date).
 *  - rpt_weekly_room_report (643):
 *      * daily_arrivals uses first rental date COALESCE(ra.root_arrival_date, DATE(br.arrival_date))
 *        instead of LEAST(..., br.actual_arrival_date), preventing stale planned dates on moved rooms.
 *  - rpt_starlet_room_forecast (627):
 *      * Posted RM bills with is_room_night = 0 enter tmp_st_posted (with is_avail = 0) so they
 *        replace future estimates without double-counting OccRooms or RoomRev.
 *      * Breakfast is deducted once across all posted & estimated RM revenue, and
 *        RoomRevWithoutBreakfast is returned consistently regardless of p_include_breakfast.
 *      * Historical OOO fallback aligns with Night Audit cutoff & manual-unlock semantics.
 *  - rpt_company_occupancy (630) & rpt_company_occupancy_detail (631):
 *      * Any posted RM bill for (booking_room_id, activity_date) sets has_rm = 1 so early/non-night
 *        posted RM bills (including Day Use) never double-count with future estimates.
 *      * Uncharged late_checkins are excluded from future estimates (counted only if posted).
 *      * Historical OOO fallback in rpt_company_occupancy aligns with Night Audit cutoff semantics.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        $this->recreateProcedure('rpt_daily_frontdesk', $this->dailyFrontdeskSql(false));
        $this->recreateProcedure('rpt_weekly_room_report', $this->weeklyRoomReportSql(false));
        $this->recreateProcedure('rpt_starlet_room_forecast', $this->starletRoomForecastSql(false));
        $this->recreateProcedure('rpt_company_occupancy', $this->companyOccupancySql(false));
        $this->recreateProcedure('rpt_company_occupancy_detail', $this->companyOccupancyDetailSql(false));
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        $this->recreateProcedure('rpt_daily_frontdesk', $this->dailyFrontdeskSql(true));
        $this->recreateProcedure('rpt_weekly_room_report', $this->weeklyRoomReportSql(true));
        $this->recreateProcedure('rpt_starlet_room_forecast', $this->starletRoomForecastSql(true));
        $this->recreateProcedure('rpt_company_occupancy', $this->companyOccupancySql(true));
        $this->recreateProcedure('rpt_company_occupancy_detail', $this->companyOccupancyDetailSql(true));
    }

    private function recreateProcedure(string $name, string $sql): void
    {
        DB::unprepared("DROP PROCEDURE IF EXISTS `{$name}`");
        DB::unprepared($sql);
    }

    private function dailyFrontdeskSql(bool $legacy = false): string
    {
        $originalArrivalExpr = $legacy
            ? <<<'SQL'
        NOT EXISTS (
            SELECT 1 FROM booking_rooms AS previous_room
            WHERE previous_room.move_room = br.id
              AND previous_room.deleted_at IS NULL
              AND NOT (COALESCE(previous_room.actual_arrival_date, previous_room.arrival_date) <=> br.arrival_date)
        ),
SQL
            : <<<'SQL'
        NOT EXISTS (
            SELECT 1 FROM booking_rooms AS previous_room
            WHERE previous_room.move_room = br.id
              AND previous_room.deleted_at IS NULL
              AND previous_room.status IN (0, 1, 2, 100)
              AND NOT (previous_room.status = 100 AND previous_room.arrival_date = previous_room.CheckoutDate)
        ),
SQL;

        $breakfastInsert = $legacy
            ? <<<'SQL'
    INSERT INTO tmp_frontdesk_breakfast (report_date, segment_order, breakfast_count, no_breakfast_count)
    SELECT
        d.report_date,
        fr.segment_order,
        SUM(fr.breakfast = 1),
        SUM(fr.breakfast = 0)
    FROM tmp_frontdesk_dates AS d
    INNER JOIN tmp_frontdesk_rooms AS fr
        ON fr.arrival_date <= d.report_date
       AND fr.breakfast_checkout_date >= DATE_ADD(d.report_date, INTERVAL 1 DAY)
       AND fr.room_status IN (0, 1, 2, 100)
    INNER JOIN booking_room_guests AS g
        ON g.booking_room_id = fr.room_id
       AND COALESCE(g.status, fr.room_status) IN (0, 1, 2, 100)
       AND COALESCE(g.actual_checkout_date, fr.breakfast_checkout_date) >= DATE_ADD(d.report_date, INTERVAL 1 DAY)
    GROUP BY d.report_date, fr.segment_order;
SQL
            : <<<'SQL'
    INSERT INTO tmp_frontdesk_breakfast (report_date, segment_order, breakfast_count, no_breakfast_count)
    SELECT
        x.report_date,
        x.segment_order,
        SUM(CASE WHEN x.breakfast = 1 THEN x.adult_cnt ELSE 0 END),
        SUM(CASE WHEN x.breakfast = 0 THEN x.adult_cnt ELSE 0 END)
    FROM (
        SELECT
            d.report_date,
            fr.segment_order,
            fr.room_id,
            fr.breakfast,
            CASE
                WHEN EXISTS (
                    SELECT 1
                    FROM booking_room_guests AS g0
                    WHERE g0.booking_room_id = fr.room_id
                      AND COALESCE(g0.status, fr.room_status) IN (0, 1, 2, 100)
                ) THEN COUNT(g.id)
                ELSE fr.adults
            END AS adult_cnt
        FROM tmp_frontdesk_dates AS d
        INNER JOIN tmp_frontdesk_rooms AS fr
            ON fr.arrival_date <= d.report_date
           AND fr.breakfast_checkout_date >= DATE_ADD(d.report_date, INTERVAL 1 DAY)
           AND fr.room_status IN (0, 1, 2, 100)
        LEFT JOIN booking_room_guests AS g
            ON g.booking_room_id = fr.room_id
           AND COALESCE(g.status, fr.room_status) IN (0, 1, 2, 100)
           AND COALESCE(g.actual_checkout_date, fr.breakfast_checkout_date) >= DATE_ADD(d.report_date, INTERVAL 1 DAY)
        GROUP BY d.report_date, fr.segment_order, fr.room_id, fr.breakfast, fr.adults, fr.room_status
    ) AS x
    GROUP BY x.report_date, x.segment_order;
SQL;

        return <<<SQL
CREATE PROCEDURE `rpt_daily_frontdesk`(
    IN p_from_date VARCHAR(20),
    IN p_to_date VARCHAR(20)
)
    READS SQL DATA
BEGIN
    DECLARE v_from DATE;
    DECLARE v_to DATE;
    DECLARE v_cur_date DATE;
    DECLARE v_house_use TINYINT DEFAULT 0;
    DECLARE v_system_date DATE DEFAULT CURRENT_DATE();

    SET v_house_use = COALESCE((SELECT UPPER(TRIM(division)) = 'NAVY' FROM hotel_settings ORDER BY id LIMIT 1), 0);
    SELECT COALESCE(
        MAX(CASE
            WHEN LOWER(name) IN ('systemdate', 'system_date') AND TRIM(COALESCE(value, '')) REGEXP '^[0-9]{4}-[0-9]{2}-[0-9]{2}'
                THEN STR_TO_DATE(LEFT(TRIM(value), 10), '%Y-%m-%d')
            ELSE NULL
        END),
        (SELECT DATE(sdr.system_date) FROM system_date_rolls AS sdr ORDER BY sdr.id DESC LIMIT 1),
        CURRENT_DATE()
    ) INTO v_system_date
    FROM hotel_configs;

    IF p_from_date IS NULL OR p_from_date = '' THEN
        SET v_from = CURDATE() - INTERVAL 1 DAY;
    ELSEIF INSTR(p_from_date, '/') > 0 THEN
        SET v_from = STR_TO_DATE(LEFT(p_from_date, 10), '%d/%m/%Y');
    ELSE
        SET v_from = STR_TO_DATE(LEFT(p_from_date, 10), '%Y-%m-%d');
    END IF;

    IF p_to_date IS NULL OR p_to_date = '' THEN
        SET v_to = v_from;
    ELSEIF INSTR(p_to_date, '/') > 0 THEN
        SET v_to = STR_TO_DATE(LEFT(p_to_date, 10), '%d/%m/%Y');
    ELSE
        SET v_to = STR_TO_DATE(LEFT(p_to_date, 10), '%Y-%m-%d');
    END IF;

    DROP TEMPORARY TABLE IF EXISTS tmp_frontdesk_rooms;
    CREATE TEMPORARY TABLE tmp_frontdesk_rooms (
        room_id VARCHAR(50) NOT NULL,
        arrival_date DATE NOT NULL,
        checkout_date DATE NOT NULL,
        breakfast_checkout_date DATE NOT NULL,
        is_original_arrival TINYINT NOT NULL,
        actual_days INT NOT NULL,
        is_day_use TINYINT NOT NULL DEFAULT 0,
        breakfast TINYINT NOT NULL DEFAULT 0,
        adults INT NOT NULL DEFAULT 0,
        room_status INT NOT NULL DEFAULT 0,
        segment_order INT NOT NULL,
        segment VARCHAR(100) NOT NULL,
        PRIMARY KEY (room_id),
        INDEX idx_frontdesk_arrival (arrival_date),
        INDEX idx_frontdesk_checkout (checkout_date),
        INDEX idx_frontdesk_segment (segment_order)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    INSERT INTO tmp_frontdesk_rooms (
        room_id, arrival_date, checkout_date, breakfast_checkout_date, is_original_arrival, actual_days, is_day_use,
        breakfast, adults, room_status, segment_order, segment
    )
    SELECT
        br.id,
        br.arrival_date,
        COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL br.ActutalNumOfDays DAY)),
        COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL br.ActutalNumOfDays DAY)),
{$originalArrivalExpr}
        br.ActutalNumOfDays,
        CASE WHEN br.is_day_use = 1 OR br.ActutalNumOfDays = 0 THEN 1 ELSE 0 END,
        COALESCE(br.breakfast, 0),
        COALESCE(br.adults, 0),
        br.status,
        CASE
            WHEN UPPER(COALESCE(m.code, '')) IN ('TA', 'FOC', 'VOUCHER')
              OR LOWER(COALESCE(m.name, '')) IN ('travel agent', 'foc', 'voucher') THEN 1
            WHEN UPPER(COALESCE(m.code, '')) IN ('OTA', 'ONLINE TRAVEL AGENT')
              OR LOWER(COALESCE(m.name, '')) = 'online travel agent' THEN 2
            WHEN UPPER(COALESCE(m.code, '')) IN ('CORP', 'CORPORATE')
              OR LOWER(COALESCE(m.name, '')) = 'corporate' THEN 3
            WHEN v_house_use = 1 AND (UPPER(TRIM(m.code)) IN ('HU', 'HOUSE USE') OR LOWER(TRIM(m.name)) = 'house use') THEN 5
            ELSE 4
        END,
        CASE
            WHEN UPPER(COALESCE(m.code, '')) IN ('TA', 'FOC', 'VOUCHER')
              OR LOWER(COALESCE(m.name, '')) IN ('travel agent', 'foc', 'voucher') THEN 'Khách TA'
            WHEN UPPER(COALESCE(m.code, '')) IN ('OTA', 'ONLINE TRAVEL AGENT')
              OR LOWER(COALESCE(m.name, '')) = 'online travel agent' THEN 'Khách OTA'
            WHEN UPPER(COALESCE(m.code, '')) IN ('CORP', 'CORPORATE')
              OR LOWER(COALESCE(m.name, '')) = 'corporate' THEN 'Khách Corp'
            WHEN v_house_use = 1 AND (UPPER(TRIM(m.code)) IN ('HU', 'HOUSE USE') OR LOWER(TRIM(m.name)) = 'house use') THEN 'Khách TCT Tân Cảng (Free)'
            ELSE 'Khách Walk-in, FIT, Fanpage'
        END
    FROM booking_rooms AS br
    INNER JOIN bookings AS b ON b.id = br.booking_id AND b.deleted_at IS NULL
    LEFT JOIN companies AS c ON c.id = b.company_id
    LEFT JOIN markets AS m ON m.id = COALESCE(b.market_id, c.market_id)
    LEFT JOIN registration_statuses AS rs ON (rs.id = b.registration_status_id OR rs.booking_status_id = b.registration_status_id)
    LEFT JOIN rooms AS r ON r.room_number = br.room_number
    WHERE br.deleted_at IS NULL
      AND br.status IN (0, 1, 2, 100)
      AND NOT (br.status = 100 AND br.arrival_date = br.CheckoutDate)
      AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
      AND COALESCE(r.is_internal, 0) = 0
      AND COALESCE(rs.is_availability, 1) = 1;

    DROP TEMPORARY TABLE IF EXISTS tmp_daily_frontdesk;
    CREATE TEMPORARY TABLE tmp_daily_frontdesk (
        `Date` DATE NOT NULL,
        `DateFormatted` VARCHAR(20) NOT NULL,
        `SegmentOrder` INT NOT NULL,
        `Segment` VARCHAR(100) NOT NULL,
        `CheckinRoom` INT NOT NULL DEFAULT 0,
        `CheckoutRoom` INT NOT NULL DEFAULT 0,
        `InhouseRoom` INT NOT NULL DEFAULT 0,
        `DayUseRoom` INT NOT NULL DEFAULT 0,
        `RawDayUseRoom` INT NOT NULL DEFAULT 0,
        `BreakfastGuestNum` INT NOT NULL DEFAULT 0,
        `NoBreakfastGuestNum` INT NOT NULL DEFAULT 0,
        `Notes` VARCHAR(255) NOT NULL DEFAULT '',
        `CustomerFeedback` VARCHAR(255) NOT NULL DEFAULT '',
        PRIMARY KEY (`Date`, `SegmentOrder`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    SET v_cur_date = v_from;
    WHILE v_cur_date <= v_to DO
        INSERT INTO tmp_daily_frontdesk (`Date`, `DateFormatted`, `SegmentOrder`, `Segment`)
        VALUES
            (v_cur_date, DATE_FORMAT(v_cur_date, '%d/%m/%Y'), 1, 'Khách TA'),
            (v_cur_date, DATE_FORMAT(v_cur_date, '%d/%m/%Y'), 2, 'Khách OTA'),
            (v_cur_date, DATE_FORMAT(v_cur_date, '%d/%m/%Y'), 3, 'Khách Corp'),
            (v_cur_date, DATE_FORMAT(v_cur_date, '%d/%m/%Y'), 4, 'Khách Walk-in, FIT, Fanpage');
        INSERT INTO tmp_daily_frontdesk (`Date`, `DateFormatted`, `SegmentOrder`, `Segment`)
        SELECT v_cur_date, DATE_FORMAT(v_cur_date, '%d/%m/%Y'), 5, 'Khách TCT Tân Cảng (Free)'
        WHERE v_house_use = 1;
        SET v_cur_date = DATE_ADD(v_cur_date, INTERVAL 1 DAY);
    END WHILE;

    UPDATE tmp_daily_frontdesk AS t
    INNER JOIN (
        SELECT arrival_date AS report_date, segment_order, COUNT(DISTINCT room_id) AS room_count
        FROM tmp_frontdesk_rooms
        WHERE arrival_date BETWEEN v_from AND v_to AND is_original_arrival = 1
        GROUP BY arrival_date, segment_order
    ) AS x ON x.report_date = t.`Date` AND x.segment_order = t.`SegmentOrder`
    SET t.CheckinRoom = x.room_count;

    UPDATE tmp_daily_frontdesk AS t
    INNER JOIN (
        SELECT checkout_date AS report_date, segment_order, COUNT(DISTINCT room_id) AS room_count
        FROM tmp_frontdesk_rooms
        WHERE checkout_date BETWEEN v_from AND v_to
          AND room_status IN (0, 1, 2)
        GROUP BY checkout_date, segment_order
    ) AS x ON x.report_date = t.`Date` AND x.segment_order = t.`SegmentOrder`
    SET t.CheckoutRoom = x.room_count;

    UPDATE tmp_daily_frontdesk AS t
    INNER JOIN (
        SELECT arrival_date AS report_date, segment_order, COUNT(DISTINCT room_id) AS room_count
        FROM tmp_frontdesk_rooms
        WHERE arrival_date BETWEEN v_from AND v_to
          AND (is_day_use = 1 OR actual_days = 0)
        GROUP BY arrival_date, segment_order
    ) AS x ON x.report_date = t.`Date` AND x.segment_order = t.`SegmentOrder`
    SET t.RawDayUseRoom = x.room_count,
        t.DayUseRoom = x.room_count;

    DROP TEMPORARY TABLE IF EXISTS tmp_frontdesk_occ_dates;
    CREATE TEMPORARY TABLE tmp_frontdesk_occ_dates (
        dt DATE NOT NULL PRIMARY KEY
    );
    SET v_cur_date = GREATEST(DATE_SUB(v_from, INTERVAL 1 DAY), v_system_date);
    WHILE v_cur_date <= v_to DO
        INSERT IGNORE INTO tmp_frontdesk_occ_dates (dt) VALUES (v_cur_date);
        SET v_cur_date = DATE_ADD(v_cur_date, INTERVAL 1 DAY);
    END WHILE;

    DROP TEMPORARY TABLE IF EXISTS tmp_frontdesk_occ_rooms;
    CREATE TEMPORARY TABLE tmp_frontdesk_occ_rooms (
        stay_date DATE NOT NULL,
        segment_order INT NOT NULL,
        room_id VARCHAR(50) NOT NULL,
        PRIMARY KEY (stay_date, segment_order, room_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    INSERT IGNORE INTO tmp_frontdesk_occ_rooms (stay_date, segment_order, room_id)
    SELECT
        rnb.date,
        fr.segment_order,
        fr.room_id
    FROM room_night_bills AS rnb
    INNER JOIN service_bills AS sb ON sb.Ma = rnb.bill_id AND sb.ServiceId = 'RM' AND COALESCE(sb.Edit, 0) = 0 AND COALESCE(sb.Status, 1) <> 3
    INNER JOIN tmp_frontdesk_rooms AS fr ON fr.room_id = COALESCE(NULLIF(TRIM(sb.RentalRoomId1), ''), NULLIF(TRIM(sb.RentalRoomId2), ''))
    WHERE rnb.is_room_night = 1
      AND rnb.date BETWEEN DATE_SUB(v_from, INTERVAL 1 DAY) AND v_to
      AND rnb.date >= fr.arrival_date
      AND rnb.date < fr.checkout_date
      AND NOT EXISTS (
          SELECT 1
          FROM late_checkins AS lc
          WHERE lc.booking_room_id = fr.room_id
            AND COALESCE(DATE(lc.late_checkin_date), DATE(lc.actual_arrival_date)) = rnb.date
            AND COALESCE(lc.status, 0) <> 3
      );

    INSERT IGNORE INTO tmp_frontdesk_occ_rooms (stay_date, segment_order, room_id)
    SELECT
        d.dt,
        fr.segment_order,
        fr.room_id
    FROM tmp_frontdesk_occ_dates AS d
    INNER JOIN tmp_frontdesk_rooms AS fr
        ON fr.room_status IN (0, 1)
       AND d.dt >= fr.arrival_date
       AND d.dt < fr.checkout_date
    WHERE NOT EXISTS (
        SELECT 1
        FROM late_checkins AS lc
        WHERE lc.booking_room_id = fr.room_id
          AND COALESCE(DATE(lc.late_checkin_date), DATE(lc.actual_arrival_date)) = d.dt
          AND COALESCE(lc.status, 0) <> 3
    );

    DROP TEMPORARY TABLE IF EXISTS tmp_frontdesk_occupancy;
    CREATE TEMPORARY TABLE tmp_frontdesk_occupancy (
        stay_date DATE NOT NULL,
        segment_order INT NOT NULL,
        room_count INT NOT NULL,
        PRIMARY KEY (stay_date, segment_order)
    );

    INSERT INTO tmp_frontdesk_occupancy (stay_date, segment_order, room_count)
    SELECT stay_date, segment_order, COUNT(*)
    FROM tmp_frontdesk_occ_rooms
    GROUP BY stay_date, segment_order;

    UPDATE tmp_daily_frontdesk AS t
    LEFT JOIN tmp_frontdesk_occupancy AS o
      ON o.stay_date = DATE_SUB(t.`Date`, INTERVAL 1 DAY)
     AND o.segment_order = t.`SegmentOrder`
    SET t.InhouseRoom = COALESCE(o.room_count, 0) - t.CheckoutRoom + t.RawDayUseRoom;

    UPDATE tmp_daily_frontdesk
    SET DayUseRoom = CheckinRoom + InhouseRoom - RawDayUseRoom;

    DROP TEMPORARY TABLE IF EXISTS tmp_frontdesk_dates;
    CREATE TEMPORARY TABLE tmp_frontdesk_dates (
        report_date DATE PRIMARY KEY
    );
    INSERT INTO tmp_frontdesk_dates (report_date)
    SELECT DISTINCT `Date` FROM tmp_daily_frontdesk;

    DROP TEMPORARY TABLE IF EXISTS tmp_frontdesk_breakfast;
    CREATE TEMPORARY TABLE tmp_frontdesk_breakfast (
        report_date DATE NOT NULL,
        segment_order INT NOT NULL,
        breakfast_count INT NOT NULL DEFAULT 0,
        no_breakfast_count INT NOT NULL DEFAULT 0,
        PRIMARY KEY (report_date, segment_order)
    );

{$breakfastInsert}

    /* Breakfast uses the child assignment for the occupied room. */
    INSERT INTO tmp_frontdesk_breakfast (report_date, segment_order, breakfast_count, no_breakfast_count)
    SELECT
        d.report_date,
        fr.segment_order,
        SUM(CASE WHEN COALESCE(bfd.breakfast, fr.breakfast, 0) = 1 THEN 1 ELSE 0 END),
        SUM(CASE WHEN COALESCE(bfd.breakfast, fr.breakfast, 0) = 1 THEN 0 ELSE 1 END)
    FROM tmp_frontdesk_dates AS d
    INNER JOIN tmp_frontdesk_rooms AS fr
        ON fr.arrival_date <= d.report_date
       AND fr.breakfast_checkout_date >= DATE_ADD(d.report_date, INTERVAL 1 DAY)
       AND fr.room_status IN (0, 1, 2, 100)
    INNER JOIN booking_room_children AS brc ON brc.booking_room_id = fr.room_id
       AND COALESCE(brc.status, fr.room_status) IN (0, 1, 2, 100)
       AND COALESCE(brc.actual_checkout_date, fr.breakfast_checkout_date) >= DATE_ADD(d.report_date, INTERVAL 1 DAY)
    LEFT JOIN booking_child_breakfast_details AS bfd
        ON bfd.booking_child_id = brc.booking_child_id
       AND bfd.service_date = d.report_date
    GROUP BY d.report_date, fr.segment_order
    ON DUPLICATE KEY UPDATE
        breakfast_count = breakfast_count + VALUES(breakfast_count),
        no_breakfast_count = no_breakfast_count + VALUES(no_breakfast_count);

    UPDATE tmp_daily_frontdesk AS t
    LEFT JOIN tmp_frontdesk_breakfast AS b
      ON b.report_date = t.`Date` AND b.segment_order = t.`SegmentOrder`
    SET t.BreakfastGuestNum = COALESCE(b.breakfast_count, 0),
        t.NoBreakfastGuestNum = COALESCE(b.no_breakfast_count, 0);

    SELECT
        `Date`, `DateFormatted`, `SegmentOrder`, `Segment`,
        CheckinRoom, CheckoutRoom,
        IF(InhouseRoom < 0, NULL, InhouseRoom) AS InhouseRoom,
        IF(InhouseRoom < 0, NULL, DayUseRoom) AS DayUseRoom,
        BreakfastGuestNum, NoBreakfastGuestNum,
        IF(InhouseRoom < 0, 'Thiếu hoặc lệch dữ liệu đêm trước', Notes) AS Notes,
        CustomerFeedback
    FROM tmp_daily_frontdesk
    ORDER BY `Date`, `SegmentOrder`;

    /* Cleanup the breakfast totals. */
    DROP TEMPORARY TABLE IF EXISTS tmp_frontdesk_breakfast;
    DROP TEMPORARY TABLE IF EXISTS tmp_frontdesk_dates;
    DROP TEMPORARY TABLE IF EXISTS tmp_frontdesk_occupancy;
    DROP TEMPORARY TABLE IF EXISTS tmp_frontdesk_occ_rooms;
    DROP TEMPORARY TABLE IF EXISTS tmp_frontdesk_occ_dates;
    DROP TEMPORARY TABLE IF EXISTS tmp_daily_frontdesk;
    DROP TEMPORARY TABLE IF EXISTS tmp_frontdesk_rooms;
END
SQL;
    }

    private function weeklyRoomReportSql(bool $legacy = false): string
    {
        $arrivalDateExpr = $legacy
            ? <<<'SQL'
LEAST(
                DATE(br.arrival_date),
                DATE(COALESCE(br.actual_arrival_date, br.arrival_date)),
                COALESCE(ra.root_arrival_date, DATE(br.arrival_date))
            )
SQL
            : 'COALESCE(ra.root_arrival_date, DATE(br.arrival_date))';

        return <<<SQL
CREATE PROCEDURE `rpt_weekly_room_report`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_division VARCHAR(20)
)
    READS SQL DATA
BEGIN
    DECLARE v_start_date DATE;
    DECLARE v_end_date DATE;
    DECLARE v_op_date DATE DEFAULT NULL;
    DECLARE v_system_date DATE DEFAULT NULL;
    DECLARE v_is_room_night_day_use TINYINT DEFAULT 0;
    DECLARE v_ooo_cutoff TIME DEFAULT '23:59:00';
    DECLARE v_total_rooms INT DEFAULT 0;

    IF p_from_date IS NOT NULL AND p_to_date IS NOT NULL THEN
        IF p_from_date > p_to_date THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Ngày bắt đầu phải trước hoặc bằng ngày kết thúc';
        END IF;
        SET v_start_date = p_from_date;
        SET v_end_date = p_to_date;
    ELSE
        SET v_start_date = DATE_SUB(
            COALESCE(p_from_date, CURRENT_DATE()),
            INTERVAL WEEKDAY(COALESCE(p_from_date, CURRENT_DATE())) DAY
        );
        SET v_end_date = DATE_ADD(v_start_date, INTERVAL 6 DAY);
    END IF;

    SELECT COALESCE(
        MAX(CASE
            WHEN LOWER(name) = 'operationdate' AND TRIM(COALESCE(value, '')) REGEXP '^[0-9]{4}-[0-9]{2}-[0-9]{2}'
                THEN STR_TO_DATE(LEFT(TRIM(value), 10), '%Y-%m-%d')
            WHEN LOWER(name) = 'operationdate' AND TRIM(COALESCE(value, '')) REGEXP '^[0-9]{4}/[0-9]{2}/[0-9]{2}'
                THEN STR_TO_DATE(LEFT(TRIM(value), 10), '%Y/%m/%d')
            WHEN LOWER(name) = 'operationdate' AND TRIM(COALESCE(value, '')) REGEXP '^[0-9]{2}/[0-9]{2}/[0-9]{4}'
                THEN STR_TO_DATE(LEFT(TRIM(value), 10), '%d/%m/%Y')
            ELSE NULL
        END),
        (SELECT MIN(DATE(system_date)) FROM system_date_rolls)
    ) INTO v_op_date
    FROM hotel_configs;

    IF v_op_date IS NOT NULL AND v_start_date < v_op_date THEN
        SET v_start_date = v_op_date;
        IF v_end_date < v_start_date THEN
            SET v_end_date = v_start_date;
        END IF;
    END IF;

    SELECT COALESCE(
        MAX(CASE
            WHEN LOWER(name) IN ('systemdate', 'system_date') AND TRIM(COALESCE(value, '')) REGEXP '^[0-9]{4}-[0-9]{2}-[0-9]{2}'
                THEN STR_TO_DATE(LEFT(TRIM(value), 10), '%Y-%m-%d')
            WHEN LOWER(name) IN ('systemdate', 'system_date') AND TRIM(COALESCE(value, '')) REGEXP '^[0-9]{4}/[0-9]{2}/[0-9]{2}'
                THEN STR_TO_DATE(LEFT(TRIM(value), 10), '%Y/%m/%d')
            WHEN LOWER(name) IN ('systemdate', 'system_date') AND TRIM(COALESCE(value, '')) REGEXP '^[0-9]{2}/[0-9]{2}/[0-9]{4}'
                THEN STR_TO_DATE(LEFT(TRIM(value), 10), '%d/%m/%Y')
            ELSE NULL
        END),
        (SELECT MAX(DATE(system_date)) FROM system_date_rolls),
        CURRENT_DATE()
    ) INTO v_system_date
    FROM hotel_configs;

    SELECT
        COALESCE(MAX(CASE
            WHEN LOWER(name) = 'isroomnightroomdayuse'
             AND LOWER(TRIM(COALESCE(value, ''))) IN ('1', 'true', 'yes')
            THEN 1 ELSE 0
        END), 0),
        COALESCE(MAX(CASE
            WHEN LOWER(name) = 'frmooo_definelockbytime'
             AND TRIM(COALESCE(value, '')) REGEXP '^([0-1]?[0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9]$'
                THEN CAST(TRIM(value) AS TIME)
            WHEN LOWER(name) = 'frmooo_definelockbytime'
             AND TRIM(COALESCE(value, '')) REGEXP '^([0-1]?[0-9]|2[0-3]):[0-5][0-9]$'
                THEN CAST(CONCAT(TRIM(value), ':00') AS TIME)
            WHEN LOWER(name) = 'frmooo_definelockbytime'
             AND TRIM(COALESCE(value, '')) IN ('24:00', '24:00:00')
                THEN CAST('23:59:59' AS TIME)
            ELSE NULL
        END), CAST('23:59:00' AS TIME))
      INTO v_is_room_night_day_use, v_ooo_cutoff
      FROM hotel_configs;

    SELECT COUNT(*)
      INTO v_total_rooms
    FROM rooms AS r0
    LEFT JOIN room_classes AS rc0 ON rc0.id = r0.room_class_id
    WHERE COALESCE(r0.is_internal, 0) = 0
      AND COALESCE(r0.room_number, '') NOT LIKE '0%'
      AND COALESCE(rc0.legacy_is_day_use, 1) = 1;

    DROP TEMPORARY TABLE IF EXISTS tmp_wr_rnb;
    CREATE TEMPORARY TABLE tmp_wr_rnb (
        bill_id BIGINT UNSIGNED NOT NULL,
        rnb_date DATE NULL,
        is_room_night TINYINT NOT NULL DEFAULT 0,
        PRIMARY KEY (bill_id)
    ) ENGINE=InnoDB;

    INSERT INTO tmp_wr_rnb (bill_id, rnb_date, is_room_night)
    SELECT
        rnb0.bill_id,
        MAX(rnb0.date) AS rnb_date,
        MAX(COALESCE(rnb0.is_room_night, 0)) AS is_room_night
    FROM room_night_bills rnb0
    WHERE rnb0.date IS NULL
       OR rnb0.date BETWEEN DATE_SUB(v_start_date, INTERVAL 7 DAY) AND DATE_ADD(v_end_date, INTERVAL 7 DAY)
    GROUP BY rnb0.bill_id;

    DROP TEMPORARY TABLE IF EXISTS tmp_wr_rm_night;
    CREATE TEMPORARY TABLE tmp_wr_rm_night (
        room_id VARCHAR(50) NOT NULL,
        svc_date DATE NOT NULL,
        PRIMARY KEY (room_id, svc_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    INSERT IGNORE INTO tmp_wr_rm_night (room_id, svc_date)
    SELECT
        COALESCE(NULLIF(TRIM(sb0.RentalRoomId1), ''), NULLIF(TRIM(sb0.RentalRoomId2), '')) AS room_id,
        DATE(COALESCE(rnb0.rnb_date, sb0.Date)) AS svc_date
    FROM service_bills sb0
    INNER JOIN tmp_wr_rnb rnb0
        ON rnb0.bill_id = sb0.Ma
       AND rnb0.is_room_night = 1
    WHERE COALESCE(sb0.Edit, 0) = 0
      AND COALESCE(sb0.Status, 1) <> 3
      AND UPPER(TRIM(sb0.ServiceId)) = 'RM'
      AND DATE(COALESCE(rnb0.rnb_date, sb0.Date)) BETWEEN v_start_date AND v_end_date
      AND COALESCE(NULLIF(TRIM(sb0.RentalRoomId1), ''), NULLIF(TRIM(sb0.RentalRoomId2), '')) IS NOT NULL;

    DROP TEMPORARY TABLE IF EXISTS tmp_wr_rm_night_span;
    CREATE TEMPORARY TABLE tmp_wr_rm_night_span (
        room_id VARCHAR(50) NOT NULL,
        min_svc_date DATE NOT NULL,
        max_svc_date DATE NOT NULL,
        PRIMARY KEY (room_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    INSERT INTO tmp_wr_rm_night_span (room_id, min_svc_date, max_svc_date)
    SELECT room_id, MIN(svc_date), MAX(svc_date)
    FROM tmp_wr_rm_night
    GROUP BY room_id;

    DROP TEMPORARY TABLE IF EXISTS tmp_wr_occ_adults;
    CREATE TEMPORARY TABLE tmp_wr_occ_adults (
        booking_room_id VARCHAR(50) NOT NULL,
        svc_date DATE NOT NULL,
        guest_cnt INT NOT NULL DEFAULT 0,
        PRIMARY KEY (booking_room_id, svc_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    INSERT INTO tmp_wr_occ_adults (booking_room_id, svc_date, guest_cnt)
    WITH RECURSIVE occ_cal AS (
        SELECT v_start_date AS dt
        UNION ALL
        SELECT DATE_ADD(dt, INTERVAL 1 DAY) FROM occ_cal WHERE dt < v_end_date
    )
    SELECT brg0.booking_room_id, oc.dt, COUNT(brg0.id)
    FROM occ_cal oc
    INNER JOIN booking_rooms br0
        ON br0.deleted_at IS NULL
       AND COALESCE(br0.status, 0) IN (0, 1, 2, 100)
       AND (
           oc.dt >= DATE(br0.arrival_date)
           OR EXISTS (
               SELECT 1 FROM late_checkins lc_br
               WHERE lc_br.booking_room_id = br0.id
                 AND DATE(lc_br.late_checkin_date) <= oc.dt
           )
       )
       AND oc.dt <= GREATEST(
           DATE(COALESCE(br0.CheckoutDate, DATE_ADD(br0.arrival_date, INTERVAL COALESCE(br0.ActutalNumOfDays, 0) DAY), br0.departure_date)),
           DATE(br0.arrival_date)
       )
    INNER JOIN booking_room_guests brg0
        ON brg0.booking_room_id = br0.id
       AND COALESCE(brg0.status, 1) IN (0, 1, 2, 4, 100)
       AND (
           brg0.actual_arrival_date IS NULL
           OR DATE(brg0.actual_arrival_date) <= oc.dt
           OR EXISTS (
               SELECT 1 FROM late_checkins lc0
               WHERE lc0.booking_room_id = br0.id
                 AND DATE(lc0.late_checkin_date) <= oc.dt
                 AND DATE(lc0.actual_arrival_date) >= DATE(brg0.actual_arrival_date)
           )
       )
       AND (
           (DATE(br0.arrival_date) = DATE(COALESCE(br0.CheckoutDate, DATE_ADD(br0.arrival_date, INTERVAL COALESCE(br0.ActutalNumOfDays, 0) DAY), br0.departure_date)) AND oc.dt = DATE(br0.arrival_date))
           OR brg0.actual_checkout_date IS NULL
           OR DATE(brg0.actual_checkout_date) > oc.dt
       )
    GROUP BY brg0.booking_room_id, oc.dt;

    DROP TEMPORARY TABLE IF EXISTS tmp_wr_root_arrival;
    CREATE TEMPORARY TABLE tmp_wr_root_arrival (
        booking_room_id VARCHAR(50) NOT NULL,
        booking_id BIGINT UNSIGNED NOT NULL,
        root_arrival_date DATE NOT NULL,
        PRIMARY KEY (booking_room_id, booking_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    INSERT INTO tmp_wr_root_arrival (booking_room_id, booking_id, root_arrival_date)
    WITH RECURSIVE move_chain AS (
        SELECT
            src.booking_id,
            CAST(src.move_room AS CHAR(50)) COLLATE utf8mb4_unicode_ci AS target_id,
            DATE(src.arrival_date) AS root_dt,
            CAST(CONCAT(',', src.id, ',', src.move_room, ',') AS CHAR(1000)) COLLATE utf8mb4_unicode_ci AS visited_ids,
            1 AS hop_depth
        FROM booking_rooms src
        WHERE src.deleted_at IS NULL
          AND src.booking_id IS NOT NULL
          AND src.move_room IS NOT NULL
          AND src.move_room <> ''
          AND src.move_room <> src.id
        UNION ALL
        SELECT
            mc.booking_id,
            CAST(nxt.move_room AS CHAR(50)) COLLATE utf8mb4_unicode_ci AS target_id,
            LEAST(mc.root_dt, DATE(nxt.arrival_date)) AS root_dt,
            CONCAT(mc.visited_ids, nxt.move_room, ',') AS visited_ids,
            mc.hop_depth + 1 AS hop_depth
        FROM move_chain mc
        INNER JOIN booking_rooms nxt
            ON nxt.id = mc.target_id
           AND nxt.booking_id = mc.booking_id
           AND nxt.deleted_at IS NULL
           AND nxt.move_room IS NOT NULL
           AND nxt.move_room <> ''
           AND nxt.move_room <> nxt.id
        WHERE mc.hop_depth < 20
          AND LOCATE(CONCAT(',', nxt.move_room, ','), mc.visited_ids) = 0
    )
    SELECT target_id, booking_id, MIN(root_dt) AS root_arrival_date
    FROM move_chain
    GROUP BY target_id, booking_id;

    WITH RECURSIVE week_days AS (
        SELECT v_start_date AS report_date
        UNION ALL
        SELECT DATE_ADD(report_date, INTERVAL 1 DAY)
        FROM week_days
        WHERE report_date < v_end_date
    ),
    daily_arrivals AS (
        SELECT
            {$arrivalDateExpr} AS report_date,
            COUNT(*) AS arr_rooms,
            SUM(COALESCE(br.adults, 0) + COALESCE(br.children_qty, 0)) AS arr_guests
        FROM booking_rooms AS br
        INNER JOIN bookings AS b ON b.id = br.booking_id
        LEFT JOIN tmp_wr_root_arrival AS ra
            ON ra.booking_room_id = br.id
           AND ra.booking_id = br.booking_id
        LEFT JOIN registration_statuses AS rs ON rs.booking_status_id = b.registration_status_id
        LEFT JOIN rooms AS r ON r.room_number = br.room_number
        WHERE br.deleted_at IS NULL
          AND COALESCE(br.status, 0) IN (0, 1, 2)
          AND b.deleted_at IS NULL
          AND b.status NOT IN (3, 4)
          AND COALESCE(rs.is_availability, 1) = 1
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
          AND COALESCE(r.is_internal, 0) = 0
          AND (
              br.move_room IS NULL
              OR br.move_room = ''
              OR br.move_room = br.id
              OR NOT EXISTS (
                  SELECT 1
                  FROM booking_rooms AS nxt
                  WHERE nxt.id = br.move_room
                    AND nxt.booking_id = br.booking_id
                    AND nxt.deleted_at IS NULL
                    AND COALESCE(nxt.status, 0) IN (0, 1, 2)
              )
          )
          AND {$arrivalDateExpr} BETWEEN v_start_date AND v_end_date
        GROUP BY report_date
    ),
    daily_departures AS (
        SELECT
            DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)) AS report_date,
            COUNT(*) AS dep_rooms,
            SUM(COALESCE(br.adults, 0) + COALESCE(br.children_qty, 0)) AS dep_guests
        FROM booking_rooms AS br
        INNER JOIN bookings AS b ON b.id = br.booking_id
        LEFT JOIN registration_statuses AS rs ON rs.booking_status_id = b.registration_status_id
        LEFT JOIN rooms AS r ON r.room_number = br.room_number
        WHERE br.deleted_at IS NULL
          AND COALESCE(br.status, 0) IN (0, 1, 2)
          AND b.deleted_at IS NULL
          AND b.status NOT IN (3, 4)
          AND COALESCE(rs.is_availability, 1) = 1
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
          AND COALESCE(r.is_internal, 0) = 0
          AND DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)) BETWEEN v_start_date AND v_end_date
        GROUP BY DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date))
    ),
    daily_occupied AS (
        SELECT
            wd.report_date,
            COUNT(DISTINCT br.id) AS occ_rooms,
            SUM(COALESCE(NULLIF(occ_a.guest_cnt, 0), COALESCE(br.adults, 0)) + COALESCE(br.children_qty, 0)) AS occ_guests
        FROM week_days AS wd
        INNER JOIN (
            SELECT
                br0.*,
                LEAST(DATE(br0.arrival_date), COALESCE(rns0.min_svc_date, DATE(br0.arrival_date))) AS eff_start_date,
                GREATEST(
                    DATE(COALESCE(br0.CheckoutDate, DATE_ADD(br0.arrival_date, INTERVAL COALESCE(br0.ActutalNumOfDays, 0) DAY), br0.departure_date)),
                    DATE(br0.arrival_date),
                    COALESCE(rns0.max_svc_date, DATE(br0.arrival_date))
                ) AS eff_end_date
            FROM booking_rooms AS br0
            LEFT JOIN tmp_wr_rm_night_span AS rns0 ON rns0.room_id = br0.id
            WHERE br0.deleted_at IS NULL
              AND (
                  (
                      GREATEST(
                          DATE(COALESCE(br0.CheckoutDate, DATE_ADD(br0.arrival_date, INTERVAL COALESCE(br0.ActutalNumOfDays, 0) DAY), br0.departure_date)),
                          DATE(br0.arrival_date)
                      ) >= v_start_date
                      AND DATE(br0.arrival_date) <= v_end_date
                  )
                  OR rns0.room_id IS NOT NULL
              )
        ) AS br
            ON wd.report_date BETWEEN br.eff_start_date AND br.eff_end_date
        INNER JOIN bookings AS b ON b.id = br.booking_id
        LEFT JOIN tmp_wr_rm_night AS rn
            ON rn.room_id = br.id
           AND rn.svc_date = wd.report_date
        LEFT JOIN tmp_wr_occ_adults AS occ_a
            ON occ_a.booking_room_id = br.id
           AND occ_a.svc_date = wd.report_date
        LEFT JOIN registration_statuses AS rs ON rs.booking_status_id = b.registration_status_id
        LEFT JOIN rooms AS r ON r.room_number = br.room_number
        WHERE br.deleted_at IS NULL
          AND COALESCE(br.status, 0) IN (0, 1, 2, 100)
          AND b.deleted_at IS NULL
          AND b.status NOT IN (3, 4)
          AND COALESCE(rs.is_availability, 1) = 1
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
          AND COALESCE(r.is_internal, 0) = 0
          AND (
              COALESCE(br.status, 0) <> 100
              OR (COALESCE(br.ActutalNumOfDays, 0) > 0
                  AND wd.report_date < DATE_ADD(DATE(br.arrival_date), INTERVAL br.ActutalNumOfDays DAY))
          )
          AND (
              rn.room_id IS NOT NULL
              OR (
                  wd.report_date >= v_system_date
                  AND (
                      (wd.report_date >= DATE(br.arrival_date)
                          AND wd.report_date < DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)))
                      OR (
                          COALESCE(br.status, 0) IN (0, 1, 2)
                          AND DATE(br.arrival_date) = wd.report_date
                          AND DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)) = wd.report_date
                          AND COALESCE(br.is_day_use, 0) = 1
                          AND v_is_room_night_day_use = 1
                      )
                  )
              )
          )
        GROUP BY wd.report_date
    ),
    daily_ooo AS (
        SELECT
            wd.report_date,
            (
                SELECT COUNT(DISTINCT rl.room_number)
                FROM room_locks AS rl
                INNER JOIN rooms AS locked_room ON locked_room.room_number = rl.room_number
                LEFT JOIN room_classes AS rco ON rco.id = locked_room.room_class_id
                WHERE COALESCE(locked_room.is_internal, 0) = 0
                  AND COALESCE(locked_room.room_number, '') NOT LIKE '0%'
                  AND COALESCE(rco.legacy_is_day_use, 1) = 1
                  AND UPPER(COALESCE(rl.lock_type, 'OOO')) = 'OOO'
                  AND LOWER(COALESCE(rl.status, 'active')) NOT IN ('cancelled', 'canceled', '0', '3')
                  AND (rl.start_date IS NULL OR DATE(rl.start_date) <= wd.report_date)
                  AND (rl.end_date IS NULL OR DATE(rl.end_date) >= wd.report_date)
                  AND (
                      (
                          wd.report_date <= v_system_date
                          AND (
                              COALESCE(rl.is_active, 1) = 1
                              OR (
                                  (rl.is_active IN (0, 2) OR LOWER(COALESCE(rl.status, '')) IN ('done', '2', 'unlocked'))
                                  AND (
                                      LOWER(COALESCE(rl.unlock_username, '')) = 'system'
                                      OR (
                                          (
                                              rl.end_date IS NULL
                                              OR DATE(rl.end_date) > wd.report_date
                                              OR TIME(rl.end_date) = '00:00:00'
                                              OR TIME(rl.end_date) >= v_ooo_cutoff
                                          )
                                          AND (
                                              rl.unlocked_at IS NULL
                                              OR (rl.start_date IS NOT NULL AND DATE(rl.unlocked_at) < DATE(rl.start_date))
                                              OR DATE(rl.unlocked_at) > wd.report_date
                                              OR (DATE(rl.unlocked_at) = wd.report_date AND TIME(rl.unlocked_at) >= v_ooo_cutoff)
                                          )
                                      )
                                  )
                              )
                          )
                      )
                      OR (
                          wd.report_date > v_system_date
                          AND COALESCE(rl.is_active, 1) = 1
                      )
                  )
            ) AS ooo_rooms
        FROM week_days AS wd
    ),
    daily_capacity AS (
        SELECT
            dooo.report_date,
            CASE
                WHEN dooo.report_date < v_system_date THEN COALESCE(
                    (
                        SELECT s7003.room_available
                        FROM night_audit_room_sales_forecast_snapshots s7003
                        WHERE s7003.snapshot_date = dooo.report_date
                          AND s7003.room_available > 0
                        ORDER BY s7003.id DESC
                        LIMIT 1
                    ),
                    GREATEST(v_total_rooms - dooo.ooo_rooms, 0)
                )
                ELSE GREATEST(v_total_rooms - dooo.ooo_rooms, 0)
            END AS available_rooms
        FROM daily_ooo AS dooo
    )
    SELECT
        wd.report_date AS report_date,
        DATE_FORMAT(wd.report_date, '%d/%m/%Y') AS report_date_display,
        CASE WEEKDAY(wd.report_date)
            WHEN 0 THEN 'Thứ Hai'
            WHEN 1 THEN 'Thứ Ba'
            WHEN 2 THEN 'Thứ Tư'
            WHEN 3 THEN 'Thứ Năm'
            WHEN 4 THEN 'Thứ Sáu'
            WHEN 5 THEN 'Thứ Bảy'
            WHEN 6 THEN 'Chủ Nhật'
        END AS day_name,
        COALESCE(da.arr_rooms, 0) AS arr_rooms,
        COALESCE(da.arr_guests, 0) AS arr_guests,
        COALESCE(dd.dep_rooms, 0) AS dep_rooms,
        COALESCE(dd.dep_guests, 0) AS dep_guests,
        COALESCE(occ.occ_rooms, 0) AS occ_rooms,
        COALESCE(occ.occ_guests, 0) AS occ_guests,
        dc.available_rooms AS available_rooms,
        CASE
            WHEN dc.available_rooms > 0
                THEN ROUND(COALESCE(occ.occ_rooms, 0) * 100.0 / dc.available_rooms, 2)
            ELSE 0.00
        END AS occupancy_rate,
        COALESCE(NULLIF(hs.division, ''), '') AS Division
    FROM week_days AS wd
    LEFT JOIN daily_arrivals AS da ON da.report_date = wd.report_date
    LEFT JOIN daily_departures AS dd ON dd.report_date = wd.report_date
    LEFT JOIN daily_occupied AS occ ON occ.report_date = wd.report_date
    INNER JOIN daily_capacity AS dc ON dc.report_date = wd.report_date
    LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(id) FROM hotel_settings)
    ORDER BY wd.report_date ASC;

    DROP TEMPORARY TABLE IF EXISTS tmp_wr_occ_adults;
    DROP TEMPORARY TABLE IF EXISTS tmp_wr_root_arrival;
    DROP TEMPORARY TABLE IF EXISTS tmp_wr_rm_night_span;
    DROP TEMPORARY TABLE IF EXISTS tmp_wr_rm_night;
    DROP TEMPORARY TABLE IF EXISTS tmp_wr_rnb;
END
SQL;
    }

    private function starletRoomForecastSql(bool $legacy = false): string
    {
        $lockWhere = $legacy
            ? <<<'SQL'
    WHERE (
        COALESCE(rl.is_active, 0) = 1
        OR (COALESCE(rl.is_active, 0) = 2 AND LOWER(COALESCE(rl.status, '')) = 'done' AND LOWER(COALESCE(rl.unlock_username, '')) = 'system')
        OR COALESCE(rl.status, '1') IN ('1', '2')
    )
      AND LOWER(COALESCE(rl.status, '')) NOT IN ('cancelled', 'canceled', '3')
      AND NOT (
          (COALESCE(rl.status, '1') = '2' OR LOWER(COALESCE(rl.status, '')) = 'done')
          AND LOWER(COALESCE(rl.unlock_username, '')) <> 'system'
          AND TIME(rl.end_date) <> '00:00:00'
          AND d.dt <= v_system_date
          AND d.dt = DATE(rl.end_date)
          AND TIME(rl.end_date) < v_ooo_cutoff
      )
SQL
            : <<<'SQL'
    WHERE LOWER(COALESCE(rl.status, 'active')) NOT IN ('cancelled', 'canceled', '0', '3')
      AND (
          (
              d.dt <= v_system_date
              AND (
                  COALESCE(rl.is_active, 1) = 1
                  OR (
                      (rl.is_active IN (0, 2) OR LOWER(COALESCE(rl.status, '')) IN ('done', '2', 'unlocked'))
                      AND (
                          LOWER(COALESCE(rl.unlock_username, '')) = 'system'
                          OR (
                              (
                                  rl.end_date IS NULL
                                  OR DATE(rl.end_date) > d.dt
                                  OR TIME(rl.end_date) = '00:00:00'
                                  OR TIME(rl.end_date) >= v_ooo_cutoff
                              )
                              AND (
                                  rl.unlocked_at IS NULL
                                  OR (rl.start_date IS NOT NULL AND DATE(rl.unlocked_at) < DATE(rl.start_date))
                                  OR DATE(rl.unlocked_at) > d.dt
                                  OR (DATE(rl.unlocked_at) = d.dt AND TIME(rl.unlocked_at) >= v_ooo_cutoff)
                              )
                          )
                      )
                  )
              )
          )
          OR (
              d.dt > v_system_date
              AND COALESCE(rl.is_active, 1) = 1
          )
      )
SQL;

        $postedIsAvailExpr = $legacy
            ? "MAX(CASE WHEN br.is_day_use = 1 AND COALESCE(rnb.is_room_night, 0) = 0 THEN 0 ELSE COALESCE(rs.is_availability, 1) END) AS is_avail,"
            : "MAX(CASE WHEN COALESCE(rnb.is_room_night, 1) = 0 THEN 0 ELSE COALESCE(rs.is_availability, 1) END) AS is_avail,";

        $postedDateGuard = $legacy
            ? <<<'SQL'
      AND (
          (DATE(COALESCE(rnb.date, sb.Date)) < v_system_date AND rnb.is_room_night = 1)
          OR (DATE(COALESCE(rnb.date, sb.Date)) >= v_system_date AND (COALESCE(rnb.is_room_night, 1) = 1 OR COALESCE(br.is_day_use, 0) = 1) AND COALESCE(rs.is_availability, 1) = 1)
      )
SQL
            : <<<'SQL'
      AND (
          DATE(COALESCE(rnb.date, sb.Date)) < v_system_date
          OR COALESCE(rs.is_availability, 1) = 1
      )
SQL;

        $bfTotalExpr = $legacy
            ? <<<'SQL'
            SUM(CASE WHEN is_avail = 1 THEN bf_amt ELSE 0 END) AS bf_total,
            SUM(CASE WHEN is_avail = 1 AND is_day_use = 0 THEN bf_amt ELSE 0 END) AS rm_only_bf_total
SQL
            : <<<'SQL'
            SUM(bf_amt) AS bf_total,
            SUM(CASE WHEN is_day_use = 0 THEN bf_amt ELSE 0 END) AS rm_only_bf_total
SQL;

        $rmRevExpr = $legacy
            ? 'GREATEST(COALESCE(o.rm_only_rev, 0) + COALESCE(pr.rm_non_night, 0) - IF(v_inc_bf = 0, COALESCE(o.rm_only_bf_total, 0), 0), 0) AS RMRev'
            : 'GREATEST(COALESCE(o.rm_only_rev, 0) - IF(v_inc_bf = 0, COALESCE(o.rm_only_bf_total, 0), 0), 0) AS RMRev';

        $roomRevWithoutBfDaily = $legacy
            ? ''
            : <<<'SQL'
,
            GREATEST(
                CASE
                    WHEN d.dt < v_system_date THEN COALESCE(pr.rev_all, o.rm_rev, 0)
                    ELSE COALESCE(pr.rev_all, 0) + COALESCE(o.future_rm_rev, 0)
                END
                - COALESCE(o.bf_total, 0),
                0
            ) AS RoomRevWithoutBreakfast
SQL;

        $roomRevWithoutBfSelect = $legacy
            ? ''
            : ",\n        ROUND(RoomRevWithoutBreakfast, 0) AS RoomRevWithoutBreakfast";

        return <<<SQL
CREATE PROCEDURE `rpt_starlet_room_forecast`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_area VARCHAR(50),
    IN p_include_breakfast TINYINT
)
    READS SQL DATA
BEGIN
    DECLARE v_from DATE DEFAULT COALESCE(p_from_date, CURRENT_DATE());
    DECLARE v_to DATE DEFAULT COALESCE(p_to_date, v_from);
    DECLARE v_area VARCHAR(50) DEFAULT TRIM(COALESCE(p_area, ''));
    DECLARE v_inc_bf TINYINT DEFAULT COALESCE(p_include_breakfast, 1);
    DECLARE v_system_date DATE DEFAULT CURRENT_DATE();
    DECLARE v_rev_services VARCHAR(200) DEFAULT 'RM';
    DECLARE v_arr_inc_other CHAR(1) DEFAULT '0';
    DECLARE v_ooo_cutoff TIME DEFAULT '23:59:00';
    DECLARE v_total_rooms INT DEFAULT 0;
    DECLARE v_cur DATE;

    IF v_to < v_from THEN
        SET v_to = v_from;
    END IF;
    IF DATEDIFF(v_to, v_from) > 366 THEN
        SET v_to = DATE_ADD(v_from, INTERVAL 366 DAY);
    END IF;

    SELECT
        COALESCE(
            MAX(CASE
                WHEN LOWER(name) IN ('systemdate', 'system_date') AND TRIM(COALESCE(value, '')) REGEXP '^[0-9]{4}-[0-9]{2}-[0-9]{2}'
                    THEN STR_TO_DATE(LEFT(TRIM(value), 10), '%Y-%m-%d')
                ELSE NULL
            END),
            (SELECT DATE(sdr.system_date) FROM system_date_rolls AS sdr ORDER BY sdr.id DESC LIMIT 1),
            CURRENT_DATE()
        ),
        COALESCE(NULLIF(MAX(CASE WHEN name = 'Revenue' THEN TRIM(value) END), ''), 'RM'),
        COALESCE(NULLIF(LEFT(MAX(CASE WHEN name = 'AverageRoomRateIncludedOthersRoomRevenue' THEN TRIM(value) END), 1), ''), '0'),
        COALESCE(MAX(CASE
            WHEN LOWER(name) = 'frmooo_definelockbytime'
             AND TRIM(COALESCE(value, '')) REGEXP '^([0-1]?[0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9]$'
                THEN CAST(TRIM(value) AS TIME)
            WHEN LOWER(name) = 'frmooo_definelockbytime'
             AND TRIM(COALESCE(value, '')) REGEXP '^([0-1]?[0-9]|2[0-3]):[0-5][0-9]$'
                THEN CAST(CONCAT(TRIM(value), ':00') AS TIME)
            WHEN LOWER(name) = 'frmooo_definelockbytime'
             AND TRIM(COALESCE(value, '')) IN ('24:00', '24:00:00')
                THEN CAST('23:59:59' AS TIME)
            ELSE NULL
        END), CAST('23:59:00' AS TIME))
    INTO v_system_date, v_rev_services, v_arr_inc_other, v_ooo_cutoff
    FROM hotel_configs;

    DROP TEMPORARY TABLE IF EXISTS tmp_st_dates;
    DROP TEMPORARY TABLE IF EXISTS tmp_st_rooms;
    DROP TEMPORARY TABLE IF EXISTS tmp_st_locks;
    DROP TEMPORARY TABLE IF EXISTS tmp_st_posted;
    DROP TEMPORARY TABLE IF EXISTS tmp_st_posted_rev;
    DROP TEMPORARY TABLE IF EXISTS tmp_st_future;
    DROP TEMPORARY TABLE IF EXISTS tmp_st_dayuse;
    DROP TEMPORARY TABLE IF EXISTS tmp_st_arr;
    DROP TEMPORARY TABLE IF EXISTS tmp_st_dep;
    DROP TEMPORARY TABLE IF EXISTS tmp_st_ns;
    DROP TEMPORARY TABLE IF EXISTS tmp_st_cancel;

    CREATE TEMPORARY TABLE tmp_st_dates (
        dt DATE NOT NULL PRIMARY KEY
    );
    SET v_cur = v_from;
    WHILE v_cur <= v_to DO
        INSERT INTO tmp_st_dates (dt) VALUES (v_cur);
        SET v_cur = DATE_ADD(v_cur, INTERVAL 1 DAY);
    END WHILE;

    CREATE TEMPORARY TABLE tmp_st_rooms (
        room_number VARCHAR(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL PRIMARY KEY
    );
    INSERT INTO tmp_st_rooms (room_number)
    SELECT r.room_number
    FROM rooms r
    LEFT JOIN room_classes rc ON rc.id = r.room_class_id
    WHERE COALESCE(r.is_internal, 0) = 0
      AND r.room_number NOT LIKE '0%'
      AND COALESCE(rc.legacy_is_day_use, 1) = 1
      AND (v_area = '' OR COALESCE(r.area, '') = v_area);

    SELECT COUNT(*) INTO v_total_rooms FROM tmp_st_rooms;

    CREATE TEMPORARY TABLE tmp_st_locks (
        dt DATE NOT NULL PRIMARY KEY,
        ooo_cnt INT NOT NULL DEFAULT 0,
        oos_cnt INT NOT NULL DEFAULT 0
    );
    INSERT INTO tmp_st_locks (dt, ooo_cnt, oos_cnt)
    SELECT
        d.dt,
        COUNT(DISTINCT CASE WHEN UPPER(COALESCE(rl.lock_type, '')) = 'OOO' THEN rl.room_number END) AS ooo_cnt,
        COUNT(DISTINCT CASE WHEN UPPER(COALESCE(rl.lock_type, '')) = 'OOS' THEN rl.room_number END) AS oos_cnt
    FROM tmp_st_dates d
    INNER JOIN room_locks rl ON d.dt BETWEEN DATE(rl.start_date) AND DATE(rl.end_date)
    INNER JOIN tmp_st_rooms rm ON rm.room_number = rl.room_number
{$lockWhere}
    GROUP BY d.dt;

    CREATE TEMPORARY TABLE tmp_st_posted (
        dt DATE NOT NULL,
        rental_room_id VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
        booking_status_id INT NOT NULL,
        rate_code VARCHAR(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
        is_day_use TINYINT NOT NULL DEFAULT 0,
        is_avail TINYINT NOT NULL DEFAULT 1,
        source_kind VARCHAR(10) NOT NULL DEFAULT 'POSTED',
        rm_amt DECIMAL(18, 2) NOT NULL DEFAULT 0.00,
        rm_only_amt DECIMAL(18, 2) NOT NULL DEFAULT 0.00,
        bf_amt DECIMAL(18, 2) NOT NULL DEFAULT 0.00,
        adults INT NOT NULL DEFAULT 0,
        children INT NOT NULL DEFAULT 0,
        extra_bed INT NOT NULL DEFAULT 0,
        PRIMARY KEY (dt, rental_room_id)
    );
    INSERT INTO tmp_st_posted
    SELECT
        DATE(COALESCE(rnb.date, sb.Date)) AS dt,
        br.id AS rental_room_id,
        COALESCE(b.registration_status_id, 0) AS booking_status_id,
        UPPER(COALESCE(MAX(NULLIF(TRIM(rnb.rate_code), '')), MAX(br.rate_code), '')) AS rate_code,
        MAX(COALESCE(br.is_day_use, 0)) AS is_day_use,
        {$postedIsAvailExpr}
        'POSTED' AS source_kind,
        SUM(COALESCE(sb.Amount, 0)) AS rm_amt,
        SUM(CASE WHEN COALESCE(br.is_day_use, 0) = 0 THEN COALESCE(sb.Amount, 0) ELSE 0 END) AS rm_only_amt,
        CASE
            WHEN COALESCE(MAX(rs.is_availability), 1) = 0 THEN 0
            WHEN MAX(rnb.bill_id) IS NOT NULL THEN SUM(COALESCE(rnb.breakfast_amount, 0))
            WHEN SUM(COALESCE(bf_d.bf_sbd_amt, 0)) > 0 THEN SUM(COALESCE(bf_d.bf_sbd_amt, 0))
            WHEN MAX(COALESCE(br.breakfast, 0)) = 1 OR MAX(COALESCE(b.breakfast_included, 0)) = 1
                THEN MAX(COALESCE(br.adults, 0)) * MAX(COALESCE(hs.breakfast_adult_rate, 0))
                    + MAX(COALESCE(br.children_qty, 0)) * MAX(COALESCE(hs.breakfast_child_rate, 0))
            ELSE 0
        END AS bf_amt,
        COALESCE(MAX(rnb.adult), MAX(br.adults), 0) AS adults,
        COALESCE(MAX(rnb.child), MAX(br.children_qty), 0) AS children,
        COALESCE(MAX(rnb.extra_bed), MAX(br.extra_bed_qty), 0) AS extra_bed
    FROM service_bills sb
    LEFT JOIN room_night_bills rnb ON rnb.bill_id = sb.Ma
    LEFT JOIN (
        SELECT BillServiceId, SUM(COALESCE(Amount, 0)) AS bf_sbd_amt
        FROM service_bill_details
        WHERE ServiceId = 'BF'
        GROUP BY BillServiceId
    ) bf_d ON bf_d.BillServiceId = sb.Ma
    INNER JOIN booking_rooms br ON br.id = COALESCE(NULLIF(TRIM(sb.RentalRoomId1), ''), NULLIF(TRIM(sb.RentalRoomId2), ''))
      AND br.deleted_at IS NULL
    INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL
    LEFT JOIN registration_statuses rs ON (rs.booking_status_id = b.registration_status_id OR rs.id = b.registration_status_id)
    LEFT JOIN rooms r ON r.room_number = br.room_number
    LEFT JOIN hotel_settings hs ON hs.id = (SELECT MIN(id) FROM hotel_settings)
    WHERE COALESCE(sb.Edit, 0) = 0
      AND COALESCE(sb.Status, 1) <> 3
      AND sb.ServiceId = 'RM'
      AND DATE(COALESCE(rnb.date, sb.Date)) BETWEEN v_from AND v_to
{$postedDateGuard}
      AND COALESCE(r.is_internal, 0) = 0
      AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
      AND (v_area = '' OR COALESCE(r.area, '') = v_area)
    GROUP BY DATE(COALESCE(rnb.date, sb.Date)), br.id, COALESCE(b.registration_status_id, 0);

    CREATE TEMPORARY TABLE tmp_st_posted_rev (
        dt DATE NOT NULL PRIMARY KEY,
        rev_all DECIMAL(18, 2) NOT NULL DEFAULT 0.00,
        rm_non_night DECIMAL(18, 2) NOT NULL DEFAULT 0.00
    );
    INSERT INTO tmp_st_posted_rev (dt, rev_all, rm_non_night)
    SELECT
        DATE(COALESCE(rnb.date, sb.Date)) AS dt,
        SUM(COALESCE(sb.Amount, 0)) AS rev_all,
        SUM(CASE
            WHEN sb.ServiceId = 'RM' AND rnb.is_room_night = 0
              AND COALESCE(br.is_day_use, 0) = 0
              AND DATE(COALESCE(rnb.date, sb.Date)) < v_system_date
            THEN COALESCE(sb.Amount, 0) ELSE 0
        END) AS rm_non_night
    FROM service_bills sb
    LEFT JOIN room_night_bills rnb ON rnb.bill_id = sb.Ma
    LEFT JOIN booking_rooms br ON br.id = COALESCE(NULLIF(TRIM(sb.RentalRoomId1), ''), NULLIF(TRIM(sb.RentalRoomId2), ''))
    LEFT JOIN bookings b ON b.id = COALESCE(br.booking_id, sb.RegisterID2) AND b.deleted_at IS NULL
    LEFT JOIN registration_statuses rs ON (rs.booking_status_id = b.registration_status_id OR rs.id = b.registration_status_id)
    LEFT JOIN rooms r ON r.room_number = br.room_number
    WHERE COALESCE(sb.Edit, 0) = 0
      AND COALESCE(sb.Status, 1) <> 3
      AND FIND_IN_SET(sb.ServiceId, REPLACE(v_rev_services, ' ', '')) > 0
      AND DATE(COALESCE(rnb.date, sb.Date)) BETWEEN v_from AND v_to
      AND (DATE(COALESCE(rnb.date, sb.Date)) < v_system_date OR COALESCE(rs.is_availability, 1) = 1)
      AND (v_area = '' OR br.id IS NULL OR COALESCE(r.area, '') = v_area)
    GROUP BY DATE(COALESCE(rnb.date, sb.Date));

    CREATE TEMPORARY TABLE tmp_st_future (
        dt DATE NOT NULL,
        rental_room_id VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
        booking_status_id INT NOT NULL,
        rate_code VARCHAR(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
        is_day_use TINYINT NOT NULL DEFAULT 0,
        is_avail TINYINT NOT NULL DEFAULT 1,
        source_kind VARCHAR(10) NOT NULL DEFAULT 'FUTURE',
        rm_amt DECIMAL(18, 2) NOT NULL DEFAULT 0.00,
        rm_only_amt DECIMAL(18, 2) NOT NULL DEFAULT 0.00,
        bf_amt DECIMAL(18, 2) NOT NULL DEFAULT 0.00,
        adults INT NOT NULL DEFAULT 0,
        children INT NOT NULL DEFAULT 0,
        extra_bed INT NOT NULL DEFAULT 0,
        PRIMARY KEY (dt, rental_room_id)
    );
    INSERT INTO tmp_st_future
    SELECT
        d.dt,
        br.id AS rental_room_id,
        COALESCE(b.registration_status_id, 0) AS booking_status_id,
        UPPER(COALESCE(br.rate_code, '')) AS rate_code,
        COALESCE(br.is_day_use, 0) AS is_day_use,
        1 AS is_avail,
        'FUTURE' AS source_kind,
        COALESCE(brs_d.day_amt, br.rate, 0) AS rm_amt,
        CASE WHEN COALESCE(br.is_day_use, 0) = 0 THEN COALESCE(brs_d.day_amt, br.rate, 0) ELSE 0 END AS rm_only_amt,
        CASE
            WHEN COALESCE(br.breakfast, 0) = 1 OR COALESCE(b.breakfast_included, 0) = 1
            THEN COALESCE(br.adults, 0) * COALESCE(hs.breakfast_adult_rate, 0)
                + COALESCE(br.children_qty, 0) * COALESCE(hs.breakfast_child_rate, 0)
            ELSE 0
        END AS bf_amt,
        COALESCE(br.adults, 0) AS adults,
        COALESCE(br.children_qty, 0) AS children,
        COALESCE(br.extra_bed_qty, 0) AS extra_bed
    FROM tmp_st_dates d
    INNER JOIN booking_rooms br ON br.deleted_at IS NULL
      AND br.status IN (0, 1, 2)
      AND (
          (d.dt >= DATE(br.arrival_date) AND d.dt < DATE(COALESCE(br.CheckoutDate, br.departure_date)))
          OR (DATE(br.arrival_date) = DATE(COALESCE(br.CheckoutDate, br.departure_date)) AND d.dt = DATE(br.arrival_date) AND COALESCE(br.is_day_use, 0) = 1)
      )
    INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL AND b.status NOT IN (3, 4)
    LEFT JOIN registration_statuses rs ON (rs.booking_status_id = b.registration_status_id OR rs.id = b.registration_status_id)
    LEFT JOIN rooms r ON r.room_number = br.room_number
    LEFT JOIN hotel_settings hs ON hs.id = (SELECT MIN(id) FROM hotel_settings)
    LEFT JOIN (
        SELECT
            brs.booking_room_id,
            DATE(brs.service_date) AS svc_dt,
            SUM(COALESCE(brs.total_amount, 0)) AS day_amt
        FROM booking_room_services brs
        WHERE brs.service_code = 'RM'
          AND brs.deleted_at IS NULL
        GROUP BY brs.booking_room_id, DATE(brs.service_date)
    ) brs_d ON brs_d.booking_room_id = br.id AND brs_d.svc_dt = d.dt
    WHERE d.dt >= v_system_date AND NOT (br.status = 2 AND COALESCE(br.is_day_use, 0) = 1)
      AND COALESCE(rs.is_availability, 1) = 1
      AND COALESCE(r.is_internal, 0) = 0
      AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
      AND (v_area = '' OR COALESCE(r.area, '') = v_area)
      AND NOT EXISTS (
          SELECT 1 FROM tmp_st_posted mp
          WHERE mp.dt = d.dt AND mp.rental_room_id = br.id
      );

    CREATE TEMPORARY TABLE tmp_st_arr (dt DATE NOT NULL PRIMARY KEY, cnt INT NOT NULL);
    INSERT INTO tmp_st_arr
    SELECT DATE(br.arrival_date) AS dt, COUNT(*) AS cnt
    FROM booking_rooms br
    INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL
    LEFT JOIN registration_statuses rs ON (rs.booking_status_id = b.registration_status_id OR rs.id = b.registration_status_id)
    LEFT JOIN rooms r ON r.room_number = br.room_number
    WHERE br.deleted_at IS NULL AND br.status IN (0, 1, 2, 100)
      AND NOT EXISTS (
          SELECT 1 FROM booking_rooms prior_room
          WHERE prior_room.booking_id = br.booking_id AND prior_room.status = 100
            AND prior_room.deleted_at IS NULL AND prior_room.move_room = br.id
      )
      AND DATE(br.arrival_date) BETWEEN v_from AND v_to
      AND COALESCE(rs.is_availability, 1) = 1
      AND COALESCE(r.is_internal, 0) = 0
      AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
      AND (v_area = '' OR COALESCE(r.area, '') = v_area)
    GROUP BY DATE(br.arrival_date);

    CREATE TEMPORARY TABLE tmp_st_dep (dt DATE NOT NULL PRIMARY KEY, cnt INT NOT NULL);
    INSERT INTO tmp_st_dep
    SELECT DATE(COALESCE(br.CheckoutDate, br.departure_date)) AS dt, COUNT(*) AS cnt
    FROM booking_rooms br
    INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL
    LEFT JOIN registration_statuses rs ON (rs.booking_status_id = b.registration_status_id OR rs.id = b.registration_status_id)
    LEFT JOIN rooms r ON r.room_number = br.room_number
    WHERE br.deleted_at IS NULL AND br.status IN (0, 1, 2)
      AND DATE(COALESCE(br.CheckoutDate, br.departure_date)) BETWEEN v_from AND v_to
      AND COALESCE(rs.is_availability, 1) = 1
      AND COALESCE(r.is_internal, 0) = 0
      AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
      AND (v_area = '' OR COALESCE(r.area, '') = v_area)
    GROUP BY DATE(COALESCE(br.CheckoutDate, br.departure_date));

    CREATE TEMPORARY TABLE tmp_st_dayuse (dt DATE NOT NULL PRIMARY KEY, cnt INT NOT NULL);
    INSERT INTO tmp_st_dayuse
    SELECT DATE(br.arrival_date) AS dt, COUNT(*) AS cnt
    FROM booking_rooms br
    INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL
    LEFT JOIN registration_statuses rs ON (rs.booking_status_id = b.registration_status_id OR rs.id = b.registration_status_id)
    LEFT JOIN rooms r ON r.room_number = br.room_number
    WHERE br.deleted_at IS NULL AND br.status IN (0, 1, 2)
      AND COALESCE(br.is_day_use, 0) = 1
      AND DATE(br.arrival_date) BETWEEN v_from AND v_to
      AND COALESCE(rs.is_availability, 1) = 1
      AND COALESCE(r.is_internal, 0) = 0
      AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
      AND (v_area = '' OR COALESCE(r.area, '') = v_area)
    GROUP BY DATE(br.arrival_date);

    CREATE TEMPORARY TABLE tmp_st_ns (dt DATE NOT NULL PRIMARY KEY, cnt INT NOT NULL);
    INSERT INTO tmp_st_ns
    SELECT DATE(br.arrival_date) AS dt, COUNT(*) AS cnt
    FROM booking_rooms br
    LEFT JOIN rooms r ON r.room_number = br.room_number
    WHERE br.deleted_at IS NULL AND br.status = 4
      AND DATE(br.arrival_date) BETWEEN v_from AND v_to
      AND COALESCE(r.is_internal, 0) = 0
      AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
      AND (v_area = '' OR COALESCE(r.area, '') = v_area)
    GROUP BY DATE(br.arrival_date);

    CREATE TEMPORARY TABLE tmp_st_cancel (dt DATE NOT NULL PRIMARY KEY, cnt INT NOT NULL);
    INSERT INTO tmp_st_cancel
    SELECT DATE(br.arrival_date) AS dt, COUNT(*) AS cnt
    FROM booking_rooms br
    LEFT JOIN rooms r ON r.room_number = br.room_number
    WHERE br.deleted_at IS NULL AND br.status = 3
      AND DATE(br.arrival_date) BETWEEN v_from AND v_to
      AND COALESCE(r.is_internal, 0) = 0
      AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
      AND (v_area = '' OR COALESCE(r.area, '') = v_area)
    GROUP BY DATE(br.arrival_date);

    WITH occ_combined AS (
        SELECT * FROM tmp_st_posted
        UNION ALL
        SELECT * FROM tmp_st_future
    ),
    occ_agg AS (
        SELECT
            dt,
            SUM(CASE WHEN is_avail = 1 THEN 1 ELSE 0 END) AS occ_rooms,
            SUM(CASE WHEN is_avail = 1 AND rate_code = 'HU' THEN 1 ELSE 0 END) AS hu_rooms,
            SUM(CASE WHEN is_avail = 1 AND (rate_code = 'FOC' OR (rate_code <> 'HU' AND rm_amt = 0)) THEN 1 ELSE 0 END) AS comp_rooms,
            SUM(CASE WHEN is_avail = 1 AND booking_status_id = 1 AND rate_code <> 'HU' AND rate_code <> 'FOC' AND rm_amt > 0 THEN 1 ELSE 0 END) AS def_rooms,
            SUM(CASE WHEN is_avail = 1 AND booking_status_id = 20 AND rate_code <> 'HU' AND rate_code <> 'FOC' AND rm_amt > 0 THEN 1 ELSE 0 END) AS ten_rooms,
            SUM(CASE WHEN is_avail = 1 AND booking_status_id = 27 AND rate_code <> 'HU' AND rate_code <> 'FOC' AND rm_amt > 0 THEN 1 ELSE 0 END) AS alm_rooms,
            SUM(CASE WHEN is_avail = 1 THEN adults ELSE 0 END) AS adults,
            SUM(CASE WHEN is_avail = 1 THEN children ELSE 0 END) AS children,
            SUM(CASE WHEN is_avail = 1 THEN extra_bed ELSE 0 END) AS extra_bed,
            SUM(rm_amt) AS rm_rev,
            SUM(CASE WHEN source_kind = 'FUTURE' THEN rm_amt ELSE 0 END) AS future_rm_rev,
            SUM(rm_only_amt) AS rm_only_rev,
{$bfTotalExpr}
        FROM occ_combined
        GROUP BY dt
    ),
    pax_agg AS (
        SELECT
            occ.dt,
            COUNT(*) AS guest_cnt
        FROM occ_combined occ
        INNER JOIN booking_rooms br ON br.id = occ.rental_room_id AND br.deleted_at IS NULL
        INNER JOIN booking_room_guests brg ON brg.booking_room_id = br.id
          AND occ.is_avail = 1
          AND COALESCE(brg.status, 1) IN (0, 1, 2, 4, 100)
          AND (
              COALESCE(br.ActutalNumOfDays, 0) = 0
              OR (
                  occ.dt > DATE_ADD(DATE(br.arrival_date), INTERVAL CASE WHEN COALESCE(br.ActutalNumOfDays, 0) = 0 THEN 0 ELSE br.ActutalNumOfDays - 1 END DAY)
                  AND DATE(COALESCE(brg.actual_checkout_date, br.CheckoutDate, br.departure_date)) > DATE_ADD(DATE(br.arrival_date), INTERVAL CASE WHEN COALESCE(br.ActutalNumOfDays, 0) = 0 THEN 0 ELSE br.ActutalNumOfDays - 1 END DAY)
              )
              OR DATE(COALESCE(brg.actual_checkout_date, br.CheckoutDate, br.departure_date)) > occ.dt
          )
        GROUP BY occ.dt
    ),
    daily AS (
        SELECT
            d.dt AS DateRaw,
            DATE_FORMAT(d.dt, '%d/%m/%Y') AS DateDisplay,
            COALESCE(snap.room_available + snap.ooo_room, v_total_rooms) AS TotalRooms,
            COALESCE(snap.ooo_room, l.ooo_cnt, 0) AS OutOfOrder,
            COALESCE(l.oos_cnt, 0) AS OutOfService,
            COALESCE(snap.room_available, GREATEST(v_total_rooms - COALESCE(l.ooo_cnt, 0), 0)) AS InventoryAvailable,
            COALESCE(o.occ_rooms, 0) AS OccRooms,
            COALESCE(o.hu_rooms, 0) AS HouseUse,
            COALESCE(o.comp_rooms, 0) AS Complimentary,
            GREATEST(COALESCE(o.occ_rooms, 0) - COALESCE(o.hu_rooms, 0) - COALESCE(o.comp_rooms, 0), 0) AS PaidOcc,
            COALESCE(o.def_rooms, 0) AS DefRooms,
            COALESCE(o.ten_rooms, 0) AS TenRooms,
            COALESCE(o.alm_rooms, 0) AS AlmRooms,
            COALESCE(ar.cnt, 0) AS ArrRooms,
            COALESCE(dp.cnt, 0) AS DepRooms,
            COALESCE(du.cnt, 0) AS DayUseRooms,
            COALESCE(ns.cnt, 0) AS NoShowRooms,
            COALESCE(cn.cnt, 0) AS CancelledRooms,
            COALESCE(o.extra_bed, 0) AS ExtraBed,
            COALESCE(o.adults, 0) AS Adults,
            COALESCE(o.children, 0) AS Children,
            COALESCE(NULLIF(px.guest_cnt, 0), COALESCE(o.adults, 0) + COALESCE(o.children, 0)) AS TotalPax,
            GREATEST(
                CASE
                    WHEN d.dt < v_system_date THEN COALESCE(pr.rev_all, o.rm_rev, 0)
                    ELSE COALESCE(pr.rev_all, 0) + COALESCE(o.future_rm_rev, 0)
                END
                - IF(v_inc_bf = 0, COALESCE(o.bf_total, 0), 0),
                0
            ) AS RoomRev,
            {$rmRevExpr}{$roomRevWithoutBfDaily}
        FROM tmp_st_dates d
        LEFT JOIN night_audit_room_sales_forecast_snapshots snap
            ON v_area = '' AND d.dt < v_system_date
            AND snap.id = (
                SELECT s.id FROM night_audit_room_sales_forecast_snapshots s
                WHERE s.snapshot_date = d.dt
                ORDER BY s.id DESC
                LIMIT 1
            )
        LEFT JOIN tmp_st_locks l ON d.dt = l.dt
        LEFT JOIN occ_agg o ON o.dt = d.dt
        LEFT JOIN pax_agg px ON px.dt = d.dt
        LEFT JOIN tmp_st_posted_rev pr ON pr.dt = d.dt
        LEFT JOIN tmp_st_arr ar ON ar.dt = d.dt
        LEFT JOIN tmp_st_dep dp ON dp.dt = d.dt
        LEFT JOIN tmp_st_dayuse du ON du.dt = d.dt
        LEFT JOIN tmp_st_ns ns ON ns.dt = d.dt
        LEFT JOIN tmp_st_cancel cn ON cn.dt = d.dt
    )
    SELECT
        DateRaw,
        DateDisplay,
        TotalRooms,
        OutOfOrder,
        OutOfService,
        InventoryAvailable,
        OccRooms,
        HouseUse,
        Complimentary,
        PaidOcc,
        ROUND(CASE WHEN InventoryAvailable = 0 THEN 0 ELSE OccRooms * 100.0 / InventoryAvailable END, 2) AS PercentOcc,
        ROUND(CASE WHEN InventoryAvailable = 0 THEN 0 ELSE PaidOcc * 100.0 / InventoryAvailable END, 2) AS PercentOccPaid,
        DefRooms,
        TenRooms,
        0 AS SeriRooms,
        AlmRooms,
        ArrRooms,
        DepRooms,
        DayUseRooms,
        NoShowRooms,
        CancelledRooms,
        ExtraBed,
        Adults,
        Children,
        TotalPax,
        ROUND(RMRev, 0) AS RMRev,
        ROUND(RoomRev, 0) AS RoomRev{$roomRevWithoutBfSelect},
        ROUND(CASE WHEN (OccRooms - HouseUse) <= 0 THEN 0 ELSE (CASE WHEN v_arr_inc_other = '1' THEN RoomRev ELSE RMRev END) / (OccRooms - HouseUse) END, 0) AS AvgRate,
        ROUND(CASE WHEN InventoryAvailable = 0 THEN 0 ELSE RoomRev / InventoryAvailable END, 0) AS RevPAR,
        ROUND(CASE WHEN TotalPax = 0 THEN 0 ELSE OccRooms * 1.0 / TotalPax END, 2) AS ALOS
    FROM daily
    ORDER BY DateRaw;

    DROP TEMPORARY TABLE IF EXISTS tmp_st_dates;
    DROP TEMPORARY TABLE IF EXISTS tmp_st_rooms;
    DROP TEMPORARY TABLE IF EXISTS tmp_st_locks;
    DROP TEMPORARY TABLE IF EXISTS tmp_st_posted;
    DROP TEMPORARY TABLE IF EXISTS tmp_st_posted_rev;
    DROP TEMPORARY TABLE IF EXISTS tmp_st_future;
    DROP TEMPORARY TABLE IF EXISTS tmp_st_dayuse;
    DROP TEMPORARY TABLE IF EXISTS tmp_st_arr;
    DROP TEMPORARY TABLE IF EXISTS tmp_st_dep;
    DROP TEMPORARY TABLE IF EXISTS tmp_st_ns;
    DROP TEMPORARY TABLE IF EXISTS tmp_st_cancel;
END
SQL;
    }

    private function companyOccupancyHasRmExpr(bool $legacy): string
    {
        if ($legacy) {
            return <<<'SQL'
                   MAX(CASE WHEN service_code = 'RM' AND (
                        (has_rnb = 1 AND COALESCE(is_room_night, 1) = 1)
                        OR (has_rnb = 0 AND NOT EXISTS (
                            SELECT 1 FROM service_bills sb2
                            INNER JOIN room_night_bills rnb2 ON rnb2.bill_id = sb2.Ma
                             WHERE COALESCE(NULLIF(NULLIF(TRIM(COALESCE(sb2.RentalRoomId2, '')), ''), '0'), NULLIF(NULLIF(TRIM(COALESCE(sb2.RentalRoomId1, '')), ''), '0')) = tmp_co_live_bills.booking_room_id
                               AND DATE(rnb2.date) = tmp_co_live_bills.activity_date
                               AND COALESCE(sb2.Edit, 0) = 0 AND COALESCE(sb2.Status, 1) <> 3
                               AND COALESCE(rnb2.is_room_night, 0) = 1
                        ))
                        OR EXISTS (SELECT 1 FROM booking_rooms brd WHERE brd.id = tmp_co_live_bills.booking_room_id AND COALESCE(brd.is_day_use, 0) = 1)
                   ) THEN 1 ELSE 0 END) AS has_rm,
SQL;
        }

        return "                   MAX(CASE WHEN service_code = 'RM' THEN 1 ELSE 0 END) AS has_rm,";
    }

    private function companyOccupancyLateCheckinGuard(bool $legacy): string
    {
        if ($legacy) {
            return '';
        }

        return <<<'SQL'

                   AND NOT EXISTS (
                       SELECT 1
                       FROM late_checkins lc
                       WHERE lc.booking_room_id = br.id
                         AND COALESCE(DATE(lc.late_checkin_date), DATE(lc.actual_arrival_date)) = cal.activity_date
                         AND COALESCE(lc.status, 0) <> 3
                   )
SQL;
    }

    private function companyOccupancySql(bool $legacy = false): string
    {
        $hasRmExpr = $this->companyOccupancyHasRmExpr($legacy);
        $lateCheckinGuard = $this->companyOccupancyLateCheckinGuard($legacy);

        $oooFallbackPredicate = $legacy
            ? <<<'SQL'
               AND (
                   COALESCE(rl.is_active, 1) = 1
                   OR (
                       COALESCE(rl.is_active, 0) = 2
                       AND LOWER(COALESCE(rl.status, '')) = 'done'
                       AND LOWER(COALESCE(rl.unlock_username, '')) = 'system'
                   )
               )
SQL
            : <<<'SQL'
               AND LOWER(COALESCE(rl.status, 'active')) NOT IN ('cancelled', 'canceled', '0', '3')
               AND (
                   (
                       v_date <= v_system_date
                       AND (
                           COALESCE(rl.is_active, 1) = 1
                           OR (
                               (rl.is_active IN (0, 2) OR LOWER(COALESCE(rl.status, '')) IN ('done', '2', 'unlocked'))
                               AND (
                                   LOWER(COALESCE(rl.unlock_username, '')) = 'system'
                                   OR (
                                       (
                                           rl.end_date IS NULL
                                           OR DATE(rl.end_date) > v_date
                                           OR TIME(rl.end_date) = '00:00:00'
                                           OR TIME(rl.end_date) >= v_ooo_cutoff
                                       )
                                       AND (
                                           rl.unlocked_at IS NULL
                                           OR (rl.start_date IS NOT NULL AND DATE(rl.unlocked_at) < DATE(rl.start_date))
                                           OR DATE(rl.unlocked_at) > v_date
                                           OR (DATE(rl.unlocked_at) = v_date AND TIME(rl.unlocked_at) >= v_ooo_cutoff)
                                       )
                                   )
                               )
                           )
                       )
                   )
                   OR (
                       v_date > v_system_date
                       AND COALESCE(rl.is_active, 1) = 1
                   )
               )
SQL;

        return <<<SQL
CREATE PROCEDURE `rpt_company_occupancy`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_area VARCHAR(50),
    IN p_company VARCHAR(50),
    IN p_segment VARCHAR(50),
    IN p_user_sale VARCHAR(50),
    IN p_group_by VARCHAR(30),
    IN p_include_breakfast TINYINT
)
    READS SQL DATA
BEGIN
    DECLARE v_from DATE DEFAULT COALESCE(p_from_date, CURRENT_DATE());
    DECLARE v_to DATE DEFAULT COALESCE(p_to_date, COALESCE(p_from_date, CURRENT_DATE()));
    DECLARE v_system_date DATE DEFAULT NULL;
    DECLARE v_operation_date DATE DEFAULT NULL;
    DECLARE v_date DATE DEFAULT NULL;
    DECLARE v_total_rooms INT DEFAULT 1;
    DECLARE v_capacity INT DEFAULT 1;
    DECLARE v_group_by VARCHAR(30) DEFAULT 'none';
    DECLARE v_avg_include_other TINYINT DEFAULT 1;
    DECLARE v_er_codes TEXT DEFAULT 'ER';
    DECLARE v_ooo_cutoff TIME DEFAULT '23:59:00';
    DECLARE v_has_snap INT DEFAULT 0;
    DECLARE v_ooo_count INT DEFAULT 0;

    IF v_to < v_from THEN SET v_to = v_from; END IF;
    SELECT CAST(value AS DATE) INTO v_operation_date FROM hotel_configs WHERE LOWER(name) = 'operationdate' AND value <> '' LIMIT 1;
    IF v_operation_date IS NOT NULL AND v_from < v_operation_date THEN SET v_from = v_operation_date; END IF;
    SELECT CAST(value AS DATE) INTO v_system_date FROM hotel_configs WHERE LOWER(name) = 'systemdate' AND value <> '' LIMIT 1;
    IF v_system_date IS NULL THEN SELECT DATE(system_date) INTO v_system_date FROM system_date_rolls ORDER BY id DESC LIMIT 1; END IF;
    IF v_system_date IS NULL THEN SET v_system_date = CURRENT_DATE(); END IF;
    SET v_group_by = LOWER(COALESCE(NULLIF(p_group_by, ''), 'none'));
    IF v_group_by = 'company' THEN SET v_group_by = 'none'; END IF;
    IF v_group_by = 'market' THEN SET v_group_by = 'marketsegment'; END IF;
    IF v_group_by = 'source' THEN SET v_group_by = 'sourcecode'; END IF;
    IF v_group_by = 'day_market' THEN SET v_group_by = 'daysegment'; END IF;
    IF v_group_by = 'day_source' THEN SET v_group_by = 'daysourcecode'; END IF;
    SELECT COALESCE(NULLIF(value, ''), 'ER') INTO v_er_codes FROM hotel_configs WHERE LOWER(name) = 'revenueer' LIMIT 1;
    SELECT CASE WHEN LOWER(COALESCE(value, '1')) IN ('0', 'false', 'no') THEN 0 ELSE 1 END INTO v_avg_include_other FROM hotel_configs WHERE LOWER(name) = 'averageroomrateincludedothersroomrevenue' LIMIT 1;
    SELECT COALESCE(MAX(CASE
        WHEN LOWER(name) = 'frmooo_definelockbytime'
         AND TRIM(COALESCE(value, '')) REGEXP '^([0-1]?[0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9]$'
            THEN CAST(TRIM(value) AS TIME)
        WHEN LOWER(name) = 'frmooo_definelockbytime'
         AND TRIM(COALESCE(value, '')) REGEXP '^([0-1]?[0-9]|2[0-3]):[0-5][0-9]$'
            THEN CAST(CONCAT(TRIM(value), ':00') AS TIME)
        WHEN LOWER(name) = 'frmooo_definelockbytime'
         AND TRIM(COALESCE(value, '')) IN ('24:00', '24:00:00')
            THEN CAST('23:59:59' AS TIME)
        ELSE NULL
    END), CAST('23:59:00' AS TIME)) INTO v_ooo_cutoff FROM hotel_configs;

    SELECT COUNT(*) INTO v_total_rooms FROM rooms WHERE COALESCE(is_internal, 0) = 0 AND room_number NOT LIKE '0%';
    IF v_total_rooms < 1 THEN SET v_total_rooms = 1; END IF;

    DROP TEMPORARY TABLE IF EXISTS tmp_company_occ_calendar;
    CREATE TEMPORARY TABLE tmp_company_occ_calendar (
        activity_date DATE PRIMARY KEY,
        room_available INT NOT NULL,
        avg_include_other TINYINT NOT NULL,
        has_snapshot TINYINT NOT NULL DEFAULT 0
    );
    SET v_date = v_from;
    WHILE v_date <= v_to DO
        SET v_has_snap = 0;
        IF v_date < v_system_date THEN
            SELECT COUNT(*) INTO v_has_snap
              FROM night_audit_company_occupancy_daily_snapshots d
             WHERE d.snapshot_date = v_date;
        END IF;

        IF v_has_snap > 0 THEN
            INSERT INTO tmp_company_occ_calendar (activity_date, room_available, avg_include_other, has_snapshot)
            SELECT v_date, d.room_available, d.average_room_rate_include_other_revenue, 1
              FROM night_audit_company_occupancy_daily_snapshots d
             WHERE d.snapshot_date = v_date
             LIMIT 1;
        ELSE
            SELECT COUNT(DISTINCT rl.room_number) INTO v_ooo_count
              FROM room_locks rl
              INNER JOIN rooms rm ON rm.room_number = rl.room_number
             WHERE COALESCE(rm.is_internal, 0) = 0
               AND rm.room_number NOT LIKE '0%'
               AND UPPER(COALESCE(rl.lock_type, 'OOO')) = 'OOO'
               AND v_date BETWEEN DATE(rl.start_date) AND DATE(rl.end_date)
{$oooFallbackPredicate};
            INSERT INTO tmp_company_occ_calendar (activity_date, room_available, avg_include_other, has_snapshot)
            VALUES (v_date, GREATEST(v_total_rooms - COALESCE(v_ooo_count, 0), 0), v_avg_include_other, 0);
        END IF;
        SET v_date = DATE_ADD(v_date, INTERVAL 1 DAY);
    END WHILE;
    SELECT COALESCE(SUM(room_available), 1) INTO v_capacity FROM tmp_company_occ_calendar;
    IF v_capacity < 1 THEN SET v_capacity = 1; END IF;

    DROP TEMPORARY TABLE IF EXISTS tmp_company_occ_items;
    CREATE TEMPORARY TABLE tmp_company_occ_items (
        BookingId BIGINT, CompanyCode VARCHAR(80), CompanyName VARCHAR(255), MarketCode VARCHAR(80), MarketName VARCHAR(255),
        SourceCode VARCHAR(80), SourceName VARCHAR(255), UserSale VARCHAR(100), AreaCodes VARCHAR(500), ActivityDate DATE,
        RoomQty INT, GuestQty INT, RoomNight INT, GuestNight INT, FocRoomNights INT, HuRoomNights INT,
        RoomRevenue DECIMAL(18,4), ExtraBedRevenue DECIMAL(18,4), ExtraRollawayRevenue DECIMAL(18,4), FbRevenue DECIMAL(18,4), OtherRevenue DECIMAL(18,4),
        TotalByDate DECIMAL(18,4), OriginalTotal DECIMAL(18,4), RoomAvailable INT, AvgIncludeOther TINYINT, ChildQty INT, ChildNight INT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    INSERT INTO tmp_company_occ_items
    SELECT s.booking_id, COALESCE(s.company_code, 'WALKIN'), COALESCE(NULLIF(s.company_name, ''), 'KHÁCH LẺ'),
           COALESCE(s.market_code, ''), COALESCE(s.market_name, ''), COALESCE(s.source_code, ''), COALESCE(s.source_name, ''), COALESCE(s.user_sale, ''), COALESCE(s.area_codes, ''),
           s.snapshot_date, s.room_qty, s.guest_qty, s.room_night, s.guest_night, s.foc_room_nights, s.hu_room_nights,
           s.room_revenue - CASE WHEN COALESCE(p_include_breakfast, 1) = 0 THEN s.breakfast_revenue ELSE 0 END,
           s.extra_bed_revenue, s.extra_rollaway_revenue, s.fb_revenue, s.other_revenue,
           s.total_by_date - CASE WHEN COALESCE(p_include_breakfast, 1) = 0 THEN s.breakfast_revenue ELSE 0 END,
           s.original_total,
           d.room_available, d.average_room_rate_include_other_revenue, s.child_qty, s.child_night
      FROM (
        SELECT s0.snapshot_date, s0.booking_id, s0.booking_code,
               CASE WHEN b.id IS NULL THEN s0.booking_name ELSE b.booking_name END AS booking_name,
               CASE WHEN b.id IS NULL THEN s0.booking_date ELSE b.booking_date END AS booking_date,
               CASE WHEN b.id IS NULL THEN s0.arrival_date ELSE b.arrival_date END AS arrival_date,
               CASE WHEN b.id IS NULL THEN s0.departure_date ELSE b.departure_date END AS departure_date,
               CASE WHEN b.company_id IS NULL THEN s0.company_id ELSE b.company_id END AS company_id,
               CASE WHEN b.company_id IS NULL THEN s0.company_code ELSE c.code END AS company_code,
               CASE WHEN b.company_id IS NULL THEN s0.company_name ELSE c.name END AS company_name,
               CASE WHEN b.id IS NULL THEN s0.market_id ELSE b.market_id END AS market_id,
               CASE WHEN b.id IS NULL THEN s0.market_code ELSE m.code END AS market_code,
               CASE WHEN b.id IS NULL THEN s0.market_name ELSE m.name END AS market_name,
               CASE WHEN b.id IS NULL THEN s0.source_id ELSE b.customer_source_id END AS source_id,
               CASE WHEN b.id IS NULL THEN s0.source_code ELSE cs.code END AS source_code,
               CASE WHEN b.id IS NULL THEN s0.source_name ELSE cs.name END AS source_name,
               CASE WHEN b.id IS NULL THEN s0.user_sale ELSE COALESCE(NULLIF(b.sales_person, ''), b.created_by) END AS user_sale,
               s0.area_codes, s0.room_types, s0.nationalities,
               s0.room_qty, s0.adult_qty AS guest_qty, s0.room_night, s0.adult_night AS guest_night, s0.child_qty, s0.child_night,
               s0.foc_room_nights, s0.hu_room_nights,
               s0.room_revenue, s0.breakfast_revenue, s0.extra_bed_revenue, s0.extra_rollaway_revenue, s0.fb_revenue, s0.other_revenue,
               s0.total_by_date, s0.original_total
          FROM night_audit_company_occupancy_snapshots s0
          LEFT JOIN bookings b ON b.id = s0.booking_id
          LEFT JOIN companies c ON c.id = b.company_id
          LEFT JOIN markets m ON m.id = b.market_id
          LEFT JOIN customer_sources cs ON cs.id = b.customer_source_id
         WHERE s0.snapshot_date BETWEEN v_from AND LEAST(v_to, DATE_SUB(v_system_date, INTERVAL 1 DAY))
      ) s
      INNER JOIN night_audit_company_occupancy_daily_snapshots d ON d.snapshot_date = s.snapshot_date
     WHERE s.snapshot_date BETWEEN v_from AND LEAST(v_to, DATE_SUB(v_system_date, INTERVAL 1 DAY))
       AND (COALESCE(p_company, '') IN ('', '0') OR CAST(s.company_id AS CHAR) = p_company OR s.company_code COLLATE utf8mb4_unicode_ci = p_company)
       AND (COALESCE(p_segment, '') IN ('', '0') OR CAST(s.market_id AS CHAR) = p_segment OR s.market_code COLLATE utf8mb4_unicode_ci = p_segment)
       AND (COALESCE(p_user_sale, '') = '' OR s.user_sale COLLATE utf8mb4_unicode_ci = p_user_sale)
       AND (COALESCE(p_area, '') IN ('', '0') OR FIND_IN_SET(p_area COLLATE utf8mb4_unicode_ci, s.area_codes COLLATE utf8mb4_unicode_ci));

    BEGIN
        DECLARE v_live_rev_codes TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'RM';
        DECLARE v_live_er_codes TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'ER';
        DECLARE v_live_foc_cp TINYINT DEFAULT 0;
        DECLARE v_live_cnt INT DEFAULT 0;

        SELECT COALESCE(NULLIF(REPLACE(UPPER(TRIM(COALESCE(value, ''))), ' ', ''), ''), 'RM') INTO v_live_rev_codes FROM hotel_configs WHERE LOWER(name) = 'revenue' LIMIT 1;
        SELECT COALESCE(NULLIF(REPLACE(UPPER(TRIM(COALESCE(value, ''))), ' ', ''), ''), 'ER') INTO v_live_er_codes FROM hotel_configs WHERE LOWER(name) = 'revenueer' LIMIT 1;
        SELECT CASE WHEN LOWER(TRIM(COALESCE(value, ''))) IN ('1', 'true', 'yes', 'on') THEN 1 ELSE 0 END INTO v_live_foc_cp FROM hotel_configs WHERE LOWER(name) = 'focbaogomcompliment' LIMIT 1;

        DROP TEMPORARY TABLE IF EXISTS tmp_co_live_cal;
        CREATE TEMPORARY TABLE tmp_co_live_cal (activity_date DATE PRIMARY KEY);
        INSERT INTO tmp_co_live_cal
        SELECT activity_date FROM tmp_company_occ_calendar WHERE has_snapshot = 0;

        SELECT COUNT(*) INTO v_live_cnt FROM tmp_co_live_cal;

        IF v_live_cnt > 0 THEN
            DROP TEMPORARY TABLE IF EXISTS tmp_co_live_bills;
            CREATE TEMPORARY TABLE tmp_co_live_bills AS
            SELECT x.*,
                   CASE WHEN x.service_code <> 'EB' AND FIND_IN_SET(x.service_code, v_live_er_codes) = 0 AND FIND_IN_SET(x.service_code, v_live_rev_codes) > 0 THEN 1 ELSE 0 END AS is_room,
                   CASE WHEN x.service_code <> 'EB' AND FIND_IN_SET(x.service_code, v_live_er_codes) > 0 THEN 1 ELSE 0 END AS is_er
              FROM (
                SELECT sb.Ma AS bill_id, DATE(COALESCE(rnb.date, sb.Date)) AS activity_date,
                       b.id AS booking_id, br.id AS booking_room_id, br.room_class_id, r.area,
                       CONVERT(UPPER(TRIM(COALESCE(sb.ServiceId, ''))) USING utf8mb4) COLLATE utf8mb4_unicode_ci AS service_code,
                       UPPER(TRIM(COALESCE(sb.DepartmentId, ''))) AS department,
                       COALESCE(sb.Amount, 0) AS amount,
                       CASE WHEN rnb.bill_id IS NOT NULL THEN 1 ELSE 0 END AS has_rnb,
                       rnb.is_room_night, UPPER(COALESCE(rnb.rate_code, '')) AS rnb_rate_code, rnb.rate AS rnb_rate,
                       COALESCE(rnb.adult, br.adults, 0) AS guests,
                       COALESCE(rnb.child, br.children_qty, 0) + COALESCE(br.babies, 0) AS child_guests,
                       COALESCE(br.adults, 0) AS room_guests,
                       COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0) AS room_child_guests,
                       COALESCE(NULLIF(rnb.breakfast_amount, 0), (SELECT SUM(d.Amount) FROM service_bill_details d WHERE d.BillServiceId = sb.Ma AND UPPER(TRIM(d.ServiceId)) = 'BF'), 0) AS breakfast,
                       (SELECT SUM(COALESCE(d.OriginalAmount, d.DetailBillOriginalAmount, d.Amount)) FROM service_bill_details d
                         WHERE d.BillServiceId = sb.Ma
                           AND (UPPER(TRIM(d.ServiceId)) = 'EB'
                                OR FIND_IN_SET(CONVERT(UPPER(TRIM(d.ServiceId)) USING utf8mb4) COLLATE utf8mb4_unicode_ci, v_live_rev_codes) > 0
                                OR FIND_IN_SET(CONVERT(UPPER(TRIM(d.ServiceId)) USING utf8mb4) COLLATE utf8mb4_unicode_ci, v_live_er_codes) > 0)) AS original
                  FROM service_bills sb
                  LEFT JOIN room_night_bills rnb ON rnb.bill_id = sb.Ma
                  INNER JOIN tmp_co_live_cal cal_b ON cal_b.activity_date = DATE(COALESCE(rnb.date, sb.Date))
                  LEFT JOIN booking_rooms br ON br.id = COALESCE(
                      NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0'),
                      NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0')
                  )
                  LEFT JOIN bookings b ON b.id = COALESCE(br.booking_id, NULLIF(sb.RegisterID2, 0), sb.RegisterId1)
                  LEFT JOIN registration_statuses rs ON rs.booking_status_id = b.registration_status_id
                  LEFT JOIN registration_statuses rs_legacy ON rs.id IS NULL AND rs_legacy.id = b.registration_status_id
                  LEFT JOIN rooms r ON r.room_number = br.room_number
                 WHERE COALESCE(sb.Edit, 0) = 0 AND COALESCE(sb.Status, 1) <> 3
                   AND b.id IS NOT NULL AND b.deleted_at IS NULL AND b.status NOT IN (3, 4)
                   AND COALESCE(rs.is_availability, rs_legacy.is_availability, 1) = 1
                   AND COALESCE(r.is_internal, 0) = 0 AND (r.room_number IS NULL OR r.room_number NOT LIKE '0%')
              ) x;

            DROP TEMPORARY TABLE IF EXISTS tmp_co_live_posted;
            CREATE TEMPORARY TABLE tmp_co_live_posted AS
            SELECT booking_room_id, activity_date,
{$hasRmExpr}
                   MAX(CASE WHEN service_code = 'EB' THEN 1 ELSE 0 END) AS has_eb
              FROM tmp_co_live_bills
             WHERE booking_room_id IS NOT NULL
             GROUP BY booking_room_id, activity_date;

            DROP TEMPORARY TABLE IF EXISTS tmp_co_live;
            CREATE TEMPORARY TABLE tmp_co_live (
                booking_id BIGINT, booking_room_id VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci, activity_date DATE,
                area VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci, room_class_id BIGINT,
                room_night INT, guest_night INT, room_guests INT, child_night INT, room_child_guests INT, foc INT, hu INT,
                room_revenue DECIMAL(18,4), breakfast DECIMAL(18,4), extra_bed DECIMAL(18,4), extra_rollaway DECIMAL(18,4),
                fb DECIMAL(18,4), other DECIMAL(18,4), original DECIMAL(18,4)
            );

            INSERT INTO tmp_co_live
            SELECT y.booking_id, y.booking_room_id, y.activity_date, y.area, y.room_class_id,
                   y.is_night, y.is_night * y.guests, y.room_guests, y.is_night * y.child_guests, y.room_child_guests,
                   CASE WHEN y.is_night = 1 AND y.rnb_rate_code <> 'HU'
                             AND (y.rnb_rate_code LIKE 'FOC%' OR (v_live_foc_cp = 1 AND y.rnb_rate_code = 'CP') OR COALESCE(y.rnb_rate, y.amount) = 0) THEN 1 ELSE 0 END,
                   CASE WHEN y.is_night = 1 AND y.rnb_rate_code = 'HU' THEN 1 ELSE 0 END,
                   CASE WHEN y.department <> 'FB' AND y.is_room = 1 THEN y.amount ELSE 0 END,
                   CASE WHEN y.department <> 'FB' AND y.is_room = 1 THEN y.breakfast ELSE 0 END,
                   CASE WHEN y.department <> 'FB' AND y.is_room = 0 AND y.service_code = 'EB' THEN y.amount ELSE 0 END,
                   CASE WHEN y.department <> 'FB' AND y.is_room = 0 AND y.is_er = 1 THEN y.amount ELSE 0 END,
                   CASE WHEN y.department = 'FB' THEN y.amount ELSE 0 END,
                   CASE WHEN y.department <> 'FB' AND y.is_room = 0 AND y.service_code <> 'EB' AND y.is_er = 0 THEN y.amount ELSE 0 END,
                   CASE WHEN y.department <> 'FB' AND y.is_room = 1 THEN COALESCE(NULLIF(y.original, 0), y.amount) ELSE 0 END
              FROM (
                SELECT t.*,
                       CASE WHEN t.is_room = 1 AND (
                           (t.has_rnb = 1 AND COALESCE(t.is_room_night, 1) = 1)
                           OR (t.has_rnb = 0 AND t.service_code = 'RM' AND NOT EXISTS (
                               SELECT 1 FROM service_bills sb2
                               INNER JOIN room_night_bills rnb2 ON rnb2.bill_id = sb2.Ma
                                WHERE COALESCE(NULLIF(NULLIF(TRIM(COALESCE(sb2.RentalRoomId2, '')), ''), '0'), NULLIF(NULLIF(TRIM(COALESCE(sb2.RentalRoomId1, '')), ''), '0')) = t.booking_room_id
                                  AND DATE(rnb2.date) = t.activity_date
                                  AND COALESCE(sb2.Edit, 0) = 0 AND COALESCE(sb2.Status, 1) <> 3
                                  AND COALESCE(rnb2.is_room_night, 0) = 1
                           ))
                       ) THEN 1 ELSE 0 END AS is_night
                  FROM tmp_co_live_bills t
              ) y;

            INSERT INTO tmp_co_live
            SELECT e.booking_id, e.booking_room_id, e.activity_date, e.area, e.room_class_id,
                   e.rm_part, e.rm_part * e.guests, e.room_guests, e.rm_part * e.child_guests, e.room_child_guests,
                   CASE WHEN e.rm_part = 1 AND e.rate_code <> 'HU' AND (e.rate_code LIKE 'FOC%' OR (v_live_foc_cp = 1 AND e.rate_code = 'CP') OR e.rm_price = 0) THEN 1 ELSE 0 END,
                   CASE WHEN e.rm_part = 1 AND e.rate_code = 'HU' THEN 1 ELSE 0 END,
                   e.rm_part * e.rm_price, e.rm_part * e.bf_amt,
                   e.eb_part * e.eb_price, e.er_amt, e.fb_amt, e.oth_amt,
                   e.rm_part * e.rm_price
              FROM (
                SELECT br.booking_id, br.id AS booking_room_id, cal.activity_date, r.area, br.room_class_id,
                       CASE WHEN COALESCE(f.has_rm, 0) = 0 THEN 1 ELSE 0 END AS rm_part,
                       CASE WHEN COALESCE(f.has_eb, 0) = 0 THEN 1 ELSE 0 END AS eb_part,
                       UPPER(COALESCE(br.rate_code, '')) AS rate_code,
                       COALESCE(br.adults, 0) AS guests,
                       COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0) AS child_guests,
                       COALESCE(br.adults, 0) AS room_guests,
                       COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0) AS room_child_guests,
                       COALESCE(ps.rm_amt, CASE WHEN UPPER(COALESCE(br.rate_code, '')) IN ('FOC', 'HU') THEN 0 ELSE COALESCE(br.rate, 0) END) AS rm_price,
                       COALESCE(ps.bf_amt, 0) AS bf_amt,
                       COALESCE(ps.eb_amt, COALESCE(br.extra_bed_rate, 0) * COALESCE(br.extra_bed_qty, 0)) AS eb_price,
                       COALESCE(ps.er_amt, 0) AS er_amt, COALESCE(ps.fb_amt, 0) AS fb_amt, COALESCE(ps.oth_amt, 0) AS oth_amt
                  FROM booking_rooms br
                  INNER JOIN bookings b ON b.id = br.booking_id
                  LEFT JOIN rooms r ON r.room_number = br.room_number
                  INNER JOIN tmp_co_live_cal cal ON cal.activity_date >= v_system_date
                        AND br.arrival_date <= cal.activity_date
                        AND (
                            COALESCE(br.CheckoutDate, br.departure_date) > cal.activity_date
                            OR (
                                br.arrival_date = COALESCE(br.CheckoutDate, br.departure_date)
                                AND COALESCE(br.is_day_use, 0) = 1
                                AND cal.activity_date = br.arrival_date
                            )
                        )
                  LEFT JOIN tmp_co_live_posted f ON f.booking_room_id = br.id AND f.activity_date = cal.activity_date
                  LEFT JOIN (
                    SELECT s.booking_room_id, s.svc_date,
                           SUM(CASE WHEN s.code = 'RM' THEN s.amount END) AS rm_amt,
                           SUM(CASE WHEN s.code = 'BF' THEN s.amount ELSE 0 END) AS bf_amt,
                           SUM(CASE WHEN s.code = 'EB' THEN s.amount END) AS eb_amt,
                           SUM(CASE WHEN s.is_posted = 0 AND s.code <> 'EB' AND FIND_IN_SET(s.code, v_live_er_codes) > 0 THEN s.amount ELSE 0 END) AS er_amt,
                           SUM(CASE WHEN s.is_posted = 0 AND s.department = 'FB' THEN s.amount ELSE 0 END) AS fb_amt,
                           SUM(CASE WHEN s.is_posted = 0 AND s.department <> 'FB' AND s.code NOT IN ('RM', 'BF', 'EB') AND FIND_IN_SET(s.code, v_live_er_codes) = 0 THEN s.amount ELSE 0 END) AS oth_amt
                      FROM (
                        SELECT brs.booking_room_id, DATE(brs.service_date) AS svc_date,
                               COALESCE(brs.is_posted, 0) AS is_posted,
                               CONVERT(UPPER(TRIM(COALESCE(brs.service_code, ''))) USING utf8mb4) COLLATE utf8mb4_unicode_ci AS code,
                               UPPER(COALESCE(brs.department, '')) AS department,
                               COALESCE(brs.total_amount, brs.quantity * brs.rate, 0) AS amount
                          FROM booking_room_services brs
                         WHERE brs.deleted_at IS NULL
                           AND (COALESCE(brs.is_posted, 0) = 0 OR UPPER(TRIM(COALESCE(brs.service_code, ''))) IN ('RM', 'BF', 'EB'))
                           AND DATE(brs.service_date) BETWEEN GREATEST(v_from, v_system_date) AND v_to
                      ) s
                     GROUP BY s.booking_room_id, s.svc_date
                  ) ps ON ps.booking_room_id = br.id AND ps.svc_date = cal.activity_date
                 WHERE b.deleted_at IS NULL AND br.deleted_at IS NULL AND b.status NOT IN (3, 4) AND br.status NOT IN (3, 100)
                   AND COALESCE((SELECT COALESCE(rs.is_availability, 1) FROM registration_statuses rs WHERE rs.booking_status_id = b.registration_status_id LIMIT 1),
                                (SELECT COALESCE(rs2.is_availability, 1) FROM registration_statuses rs2 WHERE rs2.id = b.registration_status_id LIMIT 1), 1) = 1
                   AND COALESCE(r.is_internal, 0) = 0 AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%'){$lateCheckinGuard}
              ) e;

            INSERT INTO tmp_company_occ_items
            SELECT b.id, COALESCE(c.code, 'WALKIN'), COALESCE(NULLIF(c.name, ''), 'KHÁCH LẺ'), COALESCE(m.code, ''), COALESCE(m.name, ''),
                   COALESCE(cs.code, ''), COALESCE(cs.name, ''), COALESCE(NULLIF(b.sales_person, ''), b.created_by, ''), COALESCE(x.area, ''), x.activity_date,
                   CASE WHEN x.room_night > 0 THEN 1 ELSE 0 END, CASE WHEN x.room_night > 0 THEN x.room_guests ELSE 0 END,
                   x.room_night, x.guest_night, x.foc, x.hu,
                   x.room_revenue - CASE WHEN COALESCE(p_include_breakfast, 1) = 0 THEN x.breakfast ELSE 0 END,
                   x.extra_bed, x.extra_rollaway, x.fb, x.other,
                   x.room_revenue - CASE WHEN COALESCE(p_include_breakfast, 1) = 0 THEN x.breakfast ELSE 0 END,
                   x.original, cal.room_available, cal.avg_include_other, CASE WHEN x.room_night > 0 THEN x.room_child_guests ELSE 0 END, x.child_night
              FROM (
                SELECT booking_id, booking_room_id, activity_date, MAX(area) AS area, MAX(room_guests) AS room_guests, MAX(room_child_guests) AS room_child_guests, SUM(child_night) AS child_night,
                       SUM(room_night) AS room_night, SUM(guest_night) AS guest_night, SUM(foc) AS foc, SUM(hu) AS hu,
                       SUM(room_revenue) AS room_revenue, SUM(breakfast) AS breakfast, SUM(extra_bed) AS extra_bed, SUM(extra_rollaway) AS extra_rollaway,
                       SUM(fb) AS fb, SUM(other) AS other, SUM(original) AS original
                  FROM tmp_co_live
                 GROUP BY booking_id, booking_room_id, activity_date
              ) x
              INNER JOIN bookings b ON b.id = x.booking_id
              INNER JOIN tmp_company_occ_calendar cal ON cal.activity_date = x.activity_date
              LEFT JOIN companies c ON c.id = b.company_id
              LEFT JOIN markets m ON m.id = b.market_id
              LEFT JOIN customer_sources cs ON cs.id = b.customer_source_id
             WHERE (COALESCE(p_company, '') IN ('', '0') OR CAST(b.company_id AS CHAR) = p_company OR c.code COLLATE utf8mb4_unicode_ci = p_company)
               AND (COALESCE(p_segment, '') IN ('', '0') OR CAST(b.market_id AS CHAR) = p_segment OR m.code COLLATE utf8mb4_unicode_ci = p_segment)
               AND (COALESCE(p_user_sale, '') = '' OR COALESCE(NULLIF(b.sales_person, ''), b.created_by) COLLATE utf8mb4_unicode_ci = p_user_sale)
               AND (COALESCE(p_area, '') IN ('', '0') OR x.area COLLATE utf8mb4_unicode_ci = p_area);

            DROP TEMPORARY TABLE IF EXISTS tmp_co_live;
            DROP TEMPORARY TABLE IF EXISTS tmp_co_live_posted;
            DROP TEMPORARY TABLE IF EXISTS tmp_co_live_bills;
        END IF;

        DROP TEMPORARY TABLE IF EXISTS tmp_co_live_cal;
    END;

    DROP TEMPORARY TABLE IF EXISTS tmp_company_occ_days;
    CREATE TEMPORARY TABLE tmp_company_occ_days AS
    SELECT BookingId, CompanyCode, CompanyName, MarketCode, MarketName, SourceCode, SourceName, UserSale, AreaCodes, ActivityDate,
           SUM(RoomQty) RoomQty, SUM(GuestQty) GuestQty, SUM(RoomNight) RoomNight, SUM(GuestNight) GuestNight, SUM(ChildQty) ChildQty, SUM(ChildNight) ChildNight,
           SUM(FocRoomNights) FocRoomNights, SUM(HuRoomNights) HuRoomNights, SUM(RoomRevenue) RoomRevenue,
           SUM(ExtraBedRevenue) ExtraBedRevenue, SUM(ExtraRollawayRevenue) ExtraRollawayRevenue, SUM(FbRevenue) FbRevenue, SUM(OtherRevenue) OtherRevenue,
           SUM(TotalByDate) TotalByDate, SUM(OriginalTotal) OriginalTotal, MAX(RoomAvailable) RoomAvailable, MAX(AvgIncludeOther) AvgIncludeOther
      FROM tmp_company_occ_items
     GROUP BY BookingId, CompanyCode, CompanyName, MarketCode, MarketName, SourceCode, SourceName, UserSale, AreaCodes, ActivityDate;

    DROP TEMPORARY TABLE IF EXISTS tmp_company_occ_rows;
    CREATE TEMPORARY TABLE tmp_company_occ_rows AS
    SELECT d.*,
           CASE v_group_by
             WHEN 'date' THEN DATE_FORMAT(d.ActivityDate, '%Y-%m-%d')
             WHEN 'marketsegment' THEN CONCAT('M:', COALESCE(NULLIF(d.MarketCode, ''), 'UNKNOWN'))
             WHEN 'sourcecode' THEN CONCAT('S:', COALESCE(NULLIF(d.SourceCode, ''), 'UNKNOWN'))
             WHEN 'daysegment' THEN CONCAT(DATE_FORMAT(d.ActivityDate, '%Y-%m-%d'), '|M:', COALESCE(NULLIF(d.MarketCode, ''), 'UNKNOWN'))
             WHEN 'daysourcecode' THEN CONCAT(DATE_FORMAT(d.ActivityDate, '%Y-%m-%d'), '|S:', COALESCE(NULLIF(d.SourceCode, ''), 'UNKNOWN'))
             ELSE '__none__'
           END GroupHeaderId,
           CASE v_group_by
             WHEN 'date' THEN CONCAT('Ngày: ', DATE_FORMAT(d.ActivityDate, '%d-%m-%Y'))
             WHEN 'marketsegment' THEN CONCAT('Thị trường: ', COALESCE(NULLIF(d.MarketName, ''), d.MarketCode, 'Không xác định'))
             WHEN 'sourcecode' THEN CONCAT('Nguồn khách: ', COALESCE(NULLIF(d.SourceName, ''), d.SourceCode, 'Không xác định'))
             WHEN 'daysegment' THEN CONCAT('Ngày: ', DATE_FORMAT(d.ActivityDate, '%d-%m-%Y'), ' - Thị trường: ', COALESCE(NULLIF(d.MarketName, ''), d.MarketCode, 'Không xác định'))
             WHEN 'daysourcecode' THEN CONCAT('Ngày: ', DATE_FORMAT(d.ActivityDate, '%d-%m-%Y'), ' - Nguồn khách: ', COALESCE(NULLIF(d.SourceName, ''), d.SourceCode, 'Không xác định'))
             ELSE ''
           END GroupHeader
      FROM tmp_company_occ_days d;

    DROP TEMPORARY TABLE IF EXISTS tmp_company_occ_summary;
    CREATE TEMPORARY TABLE tmp_company_occ_summary AS
    SELECT CompanyCode, CompanyName, GroupHeaderId, GroupHeader,
           SUM(RoomQty) RoomQty, SUM(GuestQty) GuestQty, SUM(RoomNight) RoomNight, SUM(GuestNight) GuestNight, SUM(ChildQty) ChildQty, SUM(ChildNight) ChildNight,
           SUM(FocRoomNights) FocRoomNights, SUM(HuRoomNights) HuRoomNights, SUM(RoomRevenue) RoomRevenue,
           SUM(ExtraBedRevenue) ExtraBedRevenue, SUM(ExtraRollawayRevenue) ExtraRollawayRevenue, SUM(FbRevenue) FbRevenue, SUM(OtherRevenue) OtherRevenue,
           SUM(TotalByDate) TotalByDate, SUM(OriginalTotal) OriginalTotal, COUNT(DISTINCT BookingId) BookingCount,
           MIN(ActivityDate) ActivityDate, CASE WHEN v_group_by IN ('date', 'daysegment', 'daysourcecode') THEN MAX(RoomAvailable) ELSE v_capacity END RoomAvailable,
           MAX(AvgIncludeOther) AvgIncludeOther
      FROM tmp_company_occ_rows
     GROUP BY CompanyCode, CompanyName, GroupHeaderId, GroupHeader;

    SELECT COALESCE(SUM(RoomRevenue + ExtraBedRevenue + ExtraRollawayRevenue + FbRevenue + OtherRevenue), 0) INTO @total_revenue FROM tmp_company_occ_summary;
    SELECT CompanyCode, CompanyName,
           ROUND(RoomRevenue + ExtraBedRevenue + ExtraRollawayRevenue + FbRevenue + OtherRevenue, 0) TotalRevenue,
           ROUND(CASE WHEN @total_revenue = 0 THEN 0 ELSE (RoomRevenue + ExtraBedRevenue + ExtraRollawayRevenue + FbRevenue + OtherRevenue) * 100 / @total_revenue END, 2) RevenuePercentage,
           ROUND(CASE WHEN RoomNight - HuRoomNights = 0 THEN 0 ELSE (RoomRevenue + ExtraBedRevenue + ExtraRollawayRevenue + CASE WHEN AvgIncludeOther = 1 THEN OtherRevenue ELSE 0 END) / (RoomNight - HuRoomNights) END, 0) AverageRevenue,
           RoomQty, RoomNight, FocRoomNights, HuRoomNights, ROUND(CASE WHEN RoomAvailable = 0 THEN 0 ELSE RoomNight * 100 / RoomAvailable END, 2) OccupancyRate,
           GuestQty, GuestNight, ChildQty, ChildNight,
           ROUND(RoomRevenue + ExtraBedRevenue + ExtraRollawayRevenue, 0) RoomRevenue,
           ROUND(RoomRevenue, 0) RmRevenue,
           ROUND(RoomRevenue + ExtraBedRevenue + ExtraRollawayRevenue, 0) Revenue,
           ROUND(ExtraBedRevenue, 0) ExtraBedRevenue, ROUND(ExtraRollawayRevenue, 0) ExtraRollawayRevenue, ROUND(FbRevenue, 0) FbRevenue, ROUND(OtherRevenue, 0) OtherRevenue,
           ROUND(TotalByDate, 0) TotalByDate, ROUND(OriginalTotal, 0) OriginalTotal,
           ROUND(CASE WHEN RoomNight = 0 THEN 0 ELSE TotalByDate / RoomNight END, 0) ActualADR,
           ROUND(CASE WHEN RoomNight - FocRoomNights - HuRoomNights <= 0 THEN 0 ELSE OriginalTotal / (RoomNight - FocRoomNights - HuRoomNights) END, 0) RackADR,
           v_capacity TotalRoomAvailable, RoomAvailable, BookingCount, DATE_FORMAT(ActivityDate, '%d/%m/%Y') ActivityDate,
           GroupHeader, GroupHeaderId, FocRoomNights Foc, HuRoomNights Hu
      FROM tmp_company_occ_summary
     ORDER BY GroupHeaderId, TotalRevenue DESC, CompanyName ASC;

    DROP TEMPORARY TABLE IF EXISTS tmp_company_occ_summary;
    DROP TEMPORARY TABLE IF EXISTS tmp_company_occ_rows;
    DROP TEMPORARY TABLE IF EXISTS tmp_company_occ_days;
    DROP TEMPORARY TABLE IF EXISTS tmp_company_occ_items;
    DROP TEMPORARY TABLE IF EXISTS tmp_company_occ_calendar;
END
SQL;
    }

    private function companyOccupancyDetailSql(bool $legacy = false): string
    {
        $hasRmExpr = $this->companyOccupancyHasRmExpr($legacy);
        $lateCheckinGuard = $this->companyOccupancyLateCheckinGuard($legacy);

        return <<<SQL
CREATE PROCEDURE `rpt_company_occupancy_detail`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_area VARCHAR(50),
    IN p_company VARCHAR(50),
    IN p_segment VARCHAR(50),
    IN p_user_sale VARCHAR(50),
    IN p_source_code VARCHAR(50)
)
    READS SQL DATA
BEGIN
    DECLARE v_from DATE DEFAULT COALESCE(p_from_date, CURRENT_DATE());
    DECLARE v_to DATE DEFAULT COALESCE(p_to_date, COALESCE(p_from_date, CURRENT_DATE()));
    DECLARE v_system_date DATE DEFAULT NULL;
    DECLARE v_operation_date DATE DEFAULT NULL;
    DECLARE v_date DATE DEFAULT NULL;
    DECLARE v_has_snap INT DEFAULT 0;
    DECLARE v_prefix VARCHAR(50) DEFAULT '';

    IF v_to < v_from THEN SET v_to = v_from; END IF;
    SELECT CAST(value AS DATE) INTO v_operation_date FROM hotel_configs WHERE LOWER(name) = 'operationdate' AND value <> '' LIMIT 1;
    IF v_operation_date IS NOT NULL AND v_from < v_operation_date THEN SET v_from = v_operation_date; END IF;
    SELECT CAST(value AS DATE) INTO v_system_date FROM hotel_configs WHERE LOWER(name) = 'systemdate' AND value <> '' LIMIT 1;
    IF v_system_date IS NULL THEN SELECT DATE(system_date) INTO v_system_date FROM system_date_rolls ORDER BY id DESC LIMIT 1; END IF;
    IF v_system_date IS NULL THEN SET v_system_date = CURRENT_DATE(); END IF;
    SELECT COALESCE(prefix_booking_id, '') INTO v_prefix FROM hotel_settings ORDER BY id LIMIT 1;

    DROP TEMPORARY TABLE IF EXISTS tmp_co_detail_cal;
    CREATE TEMPORARY TABLE tmp_co_detail_cal (activity_date DATE PRIMARY KEY, has_snapshot TINYINT NOT NULL DEFAULT 0);
    SET v_date = v_from;
    WHILE v_date <= v_to DO
        SET v_has_snap = 0;
        IF v_date < v_system_date THEN
            SELECT COUNT(*) INTO v_has_snap
              FROM night_audit_company_occupancy_daily_snapshots d
             WHERE d.snapshot_date = v_date;
        END IF;
        INSERT INTO tmp_co_detail_cal (activity_date, has_snapshot) VALUES (v_date, IF(v_has_snap > 0, 1, 0));
        SET v_date = DATE_ADD(v_date, INTERVAL 1 DAY);
    END WHILE;

    DROP TEMPORARY TABLE IF EXISTS tmp_company_occ_detail;
    CREATE TEMPORARY TABLE tmp_company_occ_detail (
        BookingId BIGINT, BookingCode VARCHAR(80), ReferenceCode VARCHAR(255), CompanyCode VARCHAR(80), CompanyName VARCHAR(255), GuestName VARCHAR(255),
        MarketSegment VARCHAR(255), SourceCode VARCHAR(255), BookingDate DATE, ArrivalDate DATE, DepartureDate DATE, NoOfNight INT, NoOfRoom INT,
        RoomNight INT, GuestNight INT, FocRoomNights INT, HuRoomNights INT,
        RoomRevenue DECIMAL(18,4), ExtraBedRevenue DECIMAL(18,4), ChildSurchargeRevenue DECIMAL(18,4),
        FbRevenue DECIMAL(18,4), OtherRevenue DECIMAL(18,4), TotalByDate DECIMAL(18,4), OriginalTotal DECIMAL(18,4),
        RoomType VARCHAR(500), Nationality VARCHAR(500), ChildNight INT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    INSERT INTO tmp_company_occ_detail
    SELECT s.booking_id, MAX(s.booking_code), MAX(s.reference_code), COALESCE(MAX(s.company_code), 'WALKIN'), COALESCE(NULLIF(MAX(s.company_name), ''), 'KHÁCH LẺ'), MAX(s.booking_name),
           COALESCE(MAX(s.market_name), MAX(s.market_code), ''), COALESCE(MAX(s.source_name), MAX(s.source_code), ''), MAX(s.booking_date), MAX(s.arrival_date), MAX(s.departure_date),
           MAX(GREATEST(0, DATEDIFF(LEAST(s.departure_date, DATE_ADD(v_to, INTERVAL 1 DAY)), GREATEST(s.arrival_date, v_from)))), MAX(s.room_qty),
           SUM(s.room_night), SUM(s.guest_night), SUM(s.foc_room_nights), SUM(s.hu_room_nights),
           SUM(s.room_revenue), SUM(s.extra_bed_revenue), SUM(s.extra_rollaway_revenue), SUM(s.fb_revenue), SUM(s.other_revenue),
           SUM(s.total_by_date), SUM(s.original_total),
           COALESCE(NULLIF(MAX(s.room_types), ''), 'STD'), COALESCE(NULLIF(MAX(s.nationalities), ''), ''), SUM(s.child_night)
      FROM (
        SELECT s0.snapshot_date, s0.booking_id, s0.booking_code,
               COALESCE(NULLIF(b.external_booking_code, ''), CASE WHEN b.id IS NULL THEN s0.booking_name ELSE b.booking_name END) AS reference_code,
               CASE WHEN b.id IS NULL THEN s0.booking_name ELSE b.booking_name END AS booking_name,
               CASE WHEN b.id IS NULL THEN s0.booking_date ELSE b.booking_date END AS booking_date,
               CASE WHEN b.id IS NULL THEN s0.arrival_date ELSE b.arrival_date END AS arrival_date,
               CASE WHEN b.id IS NULL THEN s0.departure_date ELSE b.departure_date END AS departure_date,
               CASE WHEN b.company_id IS NULL THEN s0.company_id ELSE b.company_id END AS company_id,
               CASE WHEN b.company_id IS NULL THEN s0.company_code ELSE c.code END AS company_code,
               CASE WHEN b.company_id IS NULL THEN s0.company_name ELSE c.name END AS company_name,
               CASE WHEN b.id IS NULL THEN s0.market_id ELSE b.market_id END AS market_id,
               CASE WHEN b.id IS NULL THEN s0.market_code ELSE m.code END AS market_code,
               CASE WHEN b.id IS NULL THEN s0.market_name ELSE m.name END AS market_name,
               CASE WHEN b.id IS NULL THEN s0.source_id ELSE b.customer_source_id END AS source_id,
               CASE WHEN b.id IS NULL THEN s0.source_code ELSE cs.code END AS source_code,
               CASE WHEN b.id IS NULL THEN s0.source_name ELSE cs.name END AS source_name,
               CASE WHEN b.id IS NULL THEN s0.user_sale ELSE COALESCE(NULLIF(b.sales_person, ''), b.created_by) END AS user_sale,
               s0.area_codes, s0.room_types, s0.nationalities,
               s0.room_qty, s0.adult_qty AS guest_qty, s0.room_night, s0.adult_night AS guest_night, s0.child_qty, s0.child_night,
               s0.foc_room_nights, s0.hu_room_nights,
               s0.room_revenue, s0.breakfast_revenue, s0.extra_bed_revenue, s0.extra_rollaway_revenue, s0.fb_revenue, s0.other_revenue,
               s0.total_by_date, s0.original_total
          FROM night_audit_company_occupancy_snapshots s0
          LEFT JOIN bookings b ON b.id = s0.booking_id
          LEFT JOIN companies c ON c.id = b.company_id
          LEFT JOIN markets m ON m.id = b.market_id
          LEFT JOIN customer_sources cs ON cs.id = b.customer_source_id
         WHERE s0.snapshot_date BETWEEN v_from AND LEAST(v_to, DATE_SUB(v_system_date, INTERVAL 1 DAY))
      ) s
      INNER JOIN night_audit_company_occupancy_daily_snapshots d ON d.snapshot_date = s.snapshot_date
     WHERE (COALESCE(p_company, '') IN ('', '0') OR CAST(s.company_id AS CHAR) = p_company OR s.company_code COLLATE utf8mb4_unicode_ci = p_company)
       AND (COALESCE(p_segment, '') IN ('', '0') OR CAST(s.market_id AS CHAR) = p_segment OR s.market_code COLLATE utf8mb4_unicode_ci = p_segment)
       AND (COALESCE(p_user_sale, '') = '' OR s.user_sale COLLATE utf8mb4_unicode_ci = p_user_sale)
       AND (COALESCE(p_source_code, '') IN ('', '0') OR CAST(s.source_id AS CHAR) = p_source_code OR s.source_code COLLATE utf8mb4_unicode_ci = p_source_code)
       AND (COALESCE(p_area, '') IN ('', '0') OR FIND_IN_SET(p_area COLLATE utf8mb4_unicode_ci, s.area_codes COLLATE utf8mb4_unicode_ci))
     GROUP BY s.booking_id;

    BEGIN
        DECLARE v_live_rev_codes TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'RM';
        DECLARE v_live_er_codes TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'ER';
        DECLARE v_live_foc_cp TINYINT DEFAULT 0;
        DECLARE v_live_cnt INT DEFAULT 0;

        SELECT COALESCE(NULLIF(REPLACE(UPPER(TRIM(COALESCE(value, ''))), ' ', ''), ''), 'RM') INTO v_live_rev_codes FROM hotel_configs WHERE LOWER(name) = 'revenue' LIMIT 1;
        SELECT COALESCE(NULLIF(REPLACE(UPPER(TRIM(COALESCE(value, ''))), ' ', ''), ''), 'ER') INTO v_live_er_codes FROM hotel_configs WHERE LOWER(name) = 'revenueer' LIMIT 1;
        SELECT CASE WHEN LOWER(TRIM(COALESCE(value, ''))) IN ('1', 'true', 'yes', 'on') THEN 1 ELSE 0 END INTO v_live_foc_cp FROM hotel_configs WHERE LOWER(name) = 'focbaogomcompliment' LIMIT 1;

        DROP TEMPORARY TABLE IF EXISTS tmp_co_live_cal;
        CREATE TEMPORARY TABLE tmp_co_live_cal (activity_date DATE PRIMARY KEY);
        INSERT INTO tmp_co_live_cal
        SELECT activity_date FROM tmp_co_detail_cal WHERE has_snapshot = 0;

        SELECT COUNT(*) INTO v_live_cnt FROM tmp_co_live_cal;

        IF v_live_cnt > 0 THEN
            DROP TEMPORARY TABLE IF EXISTS tmp_co_live_bills;
            CREATE TEMPORARY TABLE tmp_co_live_bills AS
            SELECT x.*,
                   CASE WHEN x.service_code <> 'EB' AND FIND_IN_SET(x.service_code, v_live_er_codes) = 0 AND FIND_IN_SET(x.service_code, v_live_rev_codes) > 0 THEN 1 ELSE 0 END AS is_room,
                   CASE WHEN x.service_code <> 'EB' AND FIND_IN_SET(x.service_code, v_live_er_codes) > 0 THEN 1 ELSE 0 END AS is_er
              FROM (
                SELECT sb.Ma AS bill_id, DATE(COALESCE(rnb.date, sb.Date)) AS activity_date,
                       b.id AS booking_id, br.id AS booking_room_id, br.room_class_id, r.area,
                       CONVERT(UPPER(TRIM(COALESCE(sb.ServiceId, ''))) USING utf8mb4) COLLATE utf8mb4_unicode_ci AS service_code,
                       UPPER(TRIM(COALESCE(sb.DepartmentId, ''))) AS department,
                       COALESCE(sb.Amount, 0) AS amount,
                       CASE WHEN rnb.bill_id IS NOT NULL THEN 1 ELSE 0 END AS has_rnb,
                       rnb.is_room_night, UPPER(COALESCE(rnb.rate_code, '')) AS rnb_rate_code, rnb.rate AS rnb_rate,
                       COALESCE(rnb.adult, br.adults, 0) AS guests,
                       COALESCE(rnb.child, br.children_qty, 0) + COALESCE(br.babies, 0) AS child_guests,
                       COALESCE(br.adults, 0) AS room_guests,
                       COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0) AS room_child_guests,
                       COALESCE(NULLIF(rnb.breakfast_amount, 0), (SELECT SUM(d.Amount) FROM service_bill_details d WHERE d.BillServiceId = sb.Ma AND UPPER(TRIM(d.ServiceId)) = 'BF'), 0) AS breakfast,
                       (SELECT SUM(COALESCE(d.OriginalAmount, d.DetailBillOriginalAmount, d.Amount)) FROM service_bill_details d
                         WHERE d.BillServiceId = sb.Ma
                           AND (UPPER(TRIM(d.ServiceId)) = 'EB'
                                OR FIND_IN_SET(CONVERT(UPPER(TRIM(d.ServiceId)) USING utf8mb4) COLLATE utf8mb4_unicode_ci, v_live_rev_codes) > 0
                                OR FIND_IN_SET(CONVERT(UPPER(TRIM(d.ServiceId)) USING utf8mb4) COLLATE utf8mb4_unicode_ci, v_live_er_codes) > 0)) AS original
                  FROM service_bills sb
                  LEFT JOIN room_night_bills rnb ON rnb.bill_id = sb.Ma
                  INNER JOIN tmp_co_live_cal cal_b ON cal_b.activity_date = DATE(COALESCE(rnb.date, sb.Date))
                  LEFT JOIN booking_rooms br ON br.id = COALESCE(
                      NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0'),
                      NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0')
                  )
                  LEFT JOIN bookings b ON b.id = COALESCE(br.booking_id, NULLIF(sb.RegisterID2, 0), sb.RegisterId1)
                  LEFT JOIN registration_statuses rs ON rs.booking_status_id = b.registration_status_id
                  LEFT JOIN registration_statuses rs_legacy ON rs.id IS NULL AND rs_legacy.id = b.registration_status_id
                  LEFT JOIN rooms r ON r.room_number = br.room_number
                 WHERE COALESCE(sb.Edit, 0) = 0 AND COALESCE(sb.Status, 1) <> 3
                   AND b.id IS NOT NULL AND b.deleted_at IS NULL AND b.status NOT IN (3, 4)
                   AND COALESCE(rs.is_availability, rs_legacy.is_availability, 1) = 1
                   AND COALESCE(r.is_internal, 0) = 0 AND (r.room_number IS NULL OR r.room_number NOT LIKE '0%')
              ) x;

            DROP TEMPORARY TABLE IF EXISTS tmp_co_live_posted;
            CREATE TEMPORARY TABLE tmp_co_live_posted AS
            SELECT booking_room_id, activity_date,
{$hasRmExpr}
                   MAX(CASE WHEN service_code = 'EB' THEN 1 ELSE 0 END) AS has_eb
              FROM tmp_co_live_bills
             WHERE booking_room_id IS NOT NULL
             GROUP BY booking_room_id, activity_date;

            DROP TEMPORARY TABLE IF EXISTS tmp_co_live;
            CREATE TEMPORARY TABLE tmp_co_live (
                booking_id BIGINT, booking_room_id VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci, activity_date DATE,
                area VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci, room_class_id BIGINT,
                room_night INT, guest_night INT, room_guests INT, child_night INT, room_child_guests INT, foc INT, hu INT,
                room_revenue DECIMAL(18,4), breakfast DECIMAL(18,4), extra_bed DECIMAL(18,4), extra_rollaway DECIMAL(18,4),
                fb DECIMAL(18,4), other DECIMAL(18,4), original DECIMAL(18,4)
            );

            INSERT INTO tmp_co_live
            SELECT y.booking_id, y.booking_room_id, y.activity_date, y.area, y.room_class_id,
                   y.is_night, y.is_night * y.guests, y.room_guests, y.is_night * y.child_guests, y.room_child_guests,
                   CASE WHEN y.is_night = 1 AND y.rnb_rate_code <> 'HU'
                             AND (y.rnb_rate_code LIKE 'FOC%' OR (v_live_foc_cp = 1 AND y.rnb_rate_code = 'CP') OR COALESCE(y.rnb_rate, y.amount) = 0) THEN 1 ELSE 0 END,
                   CASE WHEN y.is_night = 1 AND y.rnb_rate_code = 'HU' THEN 1 ELSE 0 END,
                   CASE WHEN y.department <> 'FB' AND y.is_room = 1 THEN y.amount ELSE 0 END,
                   CASE WHEN y.department <> 'FB' AND y.is_room = 1 THEN y.breakfast ELSE 0 END,
                   CASE WHEN y.department <> 'FB' AND y.is_room = 0 AND y.service_code = 'EB' THEN y.amount ELSE 0 END,
                   CASE WHEN y.department <> 'FB' AND y.is_room = 0 AND y.is_er = 1 THEN y.amount ELSE 0 END,
                   CASE WHEN y.department = 'FB' THEN y.amount ELSE 0 END,
                   CASE WHEN y.department <> 'FB' AND y.is_room = 0 AND y.service_code <> 'EB' AND y.is_er = 0 THEN y.amount ELSE 0 END,
                   CASE WHEN y.department <> 'FB' AND y.is_room = 1 THEN COALESCE(NULLIF(y.original, 0), y.amount) ELSE 0 END
              FROM (
                SELECT t.*,
                       CASE WHEN t.is_room = 1 AND (
                           (t.has_rnb = 1 AND COALESCE(t.is_room_night, 1) = 1)
                           OR (t.has_rnb = 0 AND t.service_code = 'RM' AND NOT EXISTS (
                               SELECT 1 FROM service_bills sb2
                               INNER JOIN room_night_bills rnb2 ON rnb2.bill_id = sb2.Ma
                                WHERE COALESCE(NULLIF(NULLIF(TRIM(COALESCE(sb2.RentalRoomId2, '')), ''), '0'), NULLIF(NULLIF(TRIM(COALESCE(sb2.RentalRoomId1, '')), ''), '0')) = t.booking_room_id
                                  AND DATE(rnb2.date) = t.activity_date
                                  AND COALESCE(sb2.Edit, 0) = 0 AND COALESCE(sb2.Status, 1) <> 3
                                  AND COALESCE(rnb2.is_room_night, 0) = 1
                           ))
                       ) THEN 1 ELSE 0 END AS is_night
                  FROM tmp_co_live_bills t
              ) y;

            INSERT INTO tmp_co_live
            SELECT e.booking_id, e.booking_room_id, e.activity_date, e.area, e.room_class_id,
                   e.rm_part, e.rm_part * e.guests, e.room_guests, e.rm_part * e.child_guests, e.room_child_guests,
                   CASE WHEN e.rm_part = 1 AND e.rate_code <> 'HU' AND (e.rate_code LIKE 'FOC%' OR (v_live_foc_cp = 1 AND e.rate_code = 'CP') OR e.rm_price = 0) THEN 1 ELSE 0 END,
                   CASE WHEN e.rm_part = 1 AND e.rate_code = 'HU' THEN 1 ELSE 0 END,
                   e.rm_part * e.rm_price, e.rm_part * e.bf_amt,
                   e.eb_part * e.eb_price, e.er_amt, e.fb_amt, e.oth_amt,
                   e.rm_part * e.rm_price
              FROM (
                SELECT br.booking_id, br.id AS booking_room_id, cal.activity_date, r.area, br.room_class_id,
                       CASE WHEN COALESCE(f.has_rm, 0) = 0 THEN 1 ELSE 0 END AS rm_part,
                       CASE WHEN COALESCE(f.has_eb, 0) = 0 THEN 1 ELSE 0 END AS eb_part,
                       UPPER(COALESCE(br.rate_code, '')) AS rate_code,
                       COALESCE(br.adults, 0) AS guests,
                       COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0) AS child_guests,
                       COALESCE(br.adults, 0) AS room_guests,
                       COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0) AS room_child_guests,
                       COALESCE(ps.rm_amt, CASE WHEN UPPER(COALESCE(br.rate_code, '')) IN ('FOC', 'HU') THEN 0 ELSE COALESCE(br.rate, 0) END) AS rm_price,
                       COALESCE(ps.bf_amt, 0) AS bf_amt,
                       COALESCE(ps.eb_amt, COALESCE(br.extra_bed_rate, 0) * COALESCE(br.extra_bed_qty, 0)) AS eb_price,
                       COALESCE(ps.er_amt, 0) AS er_amt, COALESCE(ps.fb_amt, 0) AS fb_amt, COALESCE(ps.oth_amt, 0) AS oth_amt
                  FROM booking_rooms br
                  INNER JOIN bookings b ON b.id = br.booking_id
                  LEFT JOIN rooms r ON r.room_number = br.room_number
                  INNER JOIN tmp_co_live_cal cal ON cal.activity_date >= v_system_date
                        AND br.arrival_date <= cal.activity_date
                        AND (
                            COALESCE(br.CheckoutDate, br.departure_date) > cal.activity_date
                            OR (
                                br.arrival_date = COALESCE(br.CheckoutDate, br.departure_date)
                                AND COALESCE(br.is_day_use, 0) = 1
                                AND cal.activity_date = br.arrival_date
                            )
                        )
                  LEFT JOIN tmp_co_live_posted f ON f.booking_room_id = br.id AND f.activity_date = cal.activity_date
                  LEFT JOIN (
                    SELECT s.booking_room_id, s.svc_date,
                           SUM(CASE WHEN s.code = 'RM' THEN s.amount END) AS rm_amt,
                           SUM(CASE WHEN s.code = 'BF' THEN s.amount ELSE 0 END) AS bf_amt,
                           SUM(CASE WHEN s.code = 'EB' THEN s.amount END) AS eb_amt,
                           SUM(CASE WHEN s.is_posted = 0 AND s.code <> 'EB' AND FIND_IN_SET(s.code, v_live_er_codes) > 0 THEN s.amount ELSE 0 END) AS er_amt,
                           SUM(CASE WHEN s.is_posted = 0 AND s.department = 'FB' THEN s.amount ELSE 0 END) AS fb_amt,
                           SUM(CASE WHEN s.is_posted = 0 AND s.department <> 'FB' AND s.code NOT IN ('RM', 'BF', 'EB') AND FIND_IN_SET(s.code, v_live_er_codes) = 0 THEN s.amount ELSE 0 END) AS oth_amt
                      FROM (
                        SELECT brs.booking_room_id, DATE(brs.service_date) AS svc_date,
                               COALESCE(brs.is_posted, 0) AS is_posted,
                               CONVERT(UPPER(TRIM(COALESCE(brs.service_code, ''))) USING utf8mb4) COLLATE utf8mb4_unicode_ci AS code,
                               UPPER(COALESCE(brs.department, '')) AS department,
                               COALESCE(brs.total_amount, brs.quantity * brs.rate, 0) AS amount
                          FROM booking_room_services brs
                         WHERE brs.deleted_at IS NULL
                           AND (COALESCE(brs.is_posted, 0) = 0 OR UPPER(TRIM(COALESCE(brs.service_code, ''))) IN ('RM', 'BF', 'EB'))
                           AND DATE(brs.service_date) BETWEEN GREATEST(v_from, v_system_date) AND v_to
                      ) s
                     GROUP BY s.booking_room_id, s.svc_date
                  ) ps ON ps.booking_room_id = br.id AND ps.svc_date = cal.activity_date
                 WHERE b.deleted_at IS NULL AND br.deleted_at IS NULL AND b.status NOT IN (3, 4) AND br.status NOT IN (3, 100)
                   AND COALESCE((SELECT COALESCE(rs.is_availability, 1) FROM registration_statuses rs WHERE rs.booking_status_id = b.registration_status_id LIMIT 1),
                                (SELECT COALESCE(rs2.is_availability, 1) FROM registration_statuses rs2 WHERE rs2.id = b.registration_status_id LIMIT 1), 1) = 1
                   AND COALESCE(r.is_internal, 0) = 0 AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%'){$lateCheckinGuard}
              ) e;

            INSERT INTO tmp_company_occ_detail
            SELECT b.id, CONCAT(v_prefix, b.id), COALESCE(NULLIF(b.external_booking_code, ''), b.booking_name),
                   COALESCE(c.code, 'WALKIN'), COALESCE(NULLIF(c.name, ''), 'KHÁCH LẺ'), b.booking_name,
                   COALESCE(m.name, m.code, ''), COALESCE(cs.name, cs.code, ''), b.booking_date, b.arrival_date, b.departure_date,
                   MAX(x.room_night), COUNT(DISTINCT CASE WHEN x.room_night > 0 THEN x.booking_room_id END),
                   SUM(x.room_night), SUM(x.guest_night), SUM(x.foc), SUM(x.hu),
                   SUM(x.room_revenue), SUM(x.extra_bed), SUM(x.extra_rollaway), SUM(x.fb), SUM(x.other),
                   SUM(x.room_revenue), SUM(x.original),
                   COALESCE(NULLIF(GROUP_CONCAT(DISTINCT rc.code), ''), 'STD'),
                   '',
                   SUM(x.child_night)
              FROM (
                SELECT booking_id, booking_room_id, MAX(area) AS area, MAX(room_class_id) AS room_class_id,
                       SUM(room_night) AS room_night, SUM(guest_night) AS guest_night, SUM(child_night) AS child_night, SUM(foc) AS foc, SUM(hu) AS hu,
                       SUM(room_revenue) AS room_revenue, SUM(extra_bed) AS extra_bed, SUM(extra_rollaway) AS extra_rollaway,
                       SUM(fb) AS fb, SUM(other) AS other, SUM(original) AS original
                  FROM tmp_co_live
                 GROUP BY booking_id, booking_room_id
              ) x
              INNER JOIN bookings b ON b.id = x.booking_id
              LEFT JOIN room_classes rc ON rc.id = x.room_class_id
              LEFT JOIN companies c ON c.id = b.company_id
              LEFT JOIN markets m ON m.id = b.market_id
              LEFT JOIN customer_sources cs ON cs.id = b.customer_source_id
             WHERE (COALESCE(p_company, '') IN ('', '0') OR CAST(b.company_id AS CHAR) = p_company OR c.code COLLATE utf8mb4_unicode_ci = p_company)
               AND (COALESCE(p_segment, '') IN ('', '0') OR CAST(b.market_id AS CHAR) = p_segment OR m.code COLLATE utf8mb4_unicode_ci = p_segment)
               AND (COALESCE(p_user_sale, '') = '' OR COALESCE(NULLIF(b.sales_person, ''), b.created_by) COLLATE utf8mb4_unicode_ci = p_user_sale)
               AND (COALESCE(p_source_code, '') IN ('', '0') OR CAST(b.customer_source_id AS CHAR) = p_source_code OR cs.code COLLATE utf8mb4_unicode_ci = p_source_code)
               AND (COALESCE(p_area, '') IN ('', '0') OR x.area COLLATE utf8mb4_unicode_ci = p_area)
             GROUP BY b.id, b.external_booking_code, b.booking_name, c.code, c.name, m.name, m.code, cs.name, cs.code, b.booking_date, b.arrival_date, b.departure_date;

            DROP TEMPORARY TABLE IF EXISTS tmp_co_live;
            DROP TEMPORARY TABLE IF EXISTS tmp_co_live_posted;
            DROP TEMPORARY TABLE IF EXISTS tmp_co_live_bills;
        END IF;

        DROP TEMPORARY TABLE IF EXISTS tmp_co_live_cal;
    END;

    SELECT ROW_NUMBER() OVER (ORDER BY CompanyName, ArrivalDate, BookingCode) RowNumber,
           BookingCode, ReferenceCode, CompanyName, GuestName, MarketSegment, SourceCode,
           DATE_FORMAT(BookingDate, '%d/%m/%Y') BookingDate,
           DATE_FORMAT(ArrivalDate, '%d/%m/%Y') ArrivalDate,
           DATE_FORMAT(DepartureDate, '%d/%m/%Y') DepartureDate,
           NoOfNight, NoOfRoom, RoomNight, GuestNight,
           ROUND(CASE WHEN RoomNight = 0 THEN 0 ELSE TotalByDate / RoomNight END, 0) AverageRate,
           ROUND(CASE WHEN RoomNight - FocRoomNights - HuRoomNights <= 0 THEN 0 ELSE OriginalTotal / (RoomNight - FocRoomNights - HuRoomNights) END, 0) AverageRateOriginal,
           ROUND(RoomRevenue + ExtraBedRevenue + ChildSurchargeRevenue, 0) RoomRevenue,
           ROUND(FbRevenue, 0) FbRevenue,
           ROUND(OtherRevenue, 0) OtherRevenue,
           ROUND(RoomRevenue + ExtraBedRevenue + ChildSurchargeRevenue + FbRevenue + OtherRevenue, 0) TotalRevenue,
           COALESCE(NULLIF(RoomType, ''), 'STD') RoomType,
           COALESCE(NULLIF(GuestNationality, ''), NULLIF(SnapshotNationality, ''), '') Nationality,
           CompanyCode,
           ROUND(ExtraBedRevenue, 0) ExtraBedRevenue,
           ROUND(ChildSurchargeRevenue, 0) ChildSurchargeRevenue,
           ChildNight
      FROM (
        SELECT d.BookingId, MAX(d.BookingCode) BookingCode, MAX(d.ReferenceCode) ReferenceCode, d.CompanyCode, MAX(d.CompanyName) CompanyName,
               MAX(d.GuestName) GuestName, MAX(d.MarketSegment) MarketSegment, MAX(d.SourceCode) SourceCode,
               MAX(d.BookingDate) BookingDate, MAX(d.ArrivalDate) ArrivalDate,
               COALESCE(MAX(n.MaxCheckoutDate), MAX(d.DepartureDate)) DepartureDate,
               COALESCE(MAX(n.NoOfNight), 0) NoOfNight, COALESCE(MAX(n.NoOfRoom), 0) NoOfRoom,
               SUM(d.RoomNight) RoomNight, SUM(d.GuestNight) GuestNight,
               SUM(d.FocRoomNights) FocRoomNights, SUM(d.HuRoomNights) HuRoomNights,
               SUM(d.RoomRevenue) RoomRevenue, SUM(d.ExtraBedRevenue) ExtraBedRevenue,
               SUM(d.ChildSurchargeRevenue) ChildSurchargeRevenue, SUM(d.FbRevenue) FbRevenue, SUM(d.OtherRevenue) OtherRevenue,
               SUM(d.TotalByDate) TotalByDate, SUM(d.OriginalTotal) OriginalTotal,
               MAX(d.RoomType) RoomType,
               MAX(d.Nationality) SnapshotNationality,
               MAX(nat.Nationalities) GuestNationality,
               SUM(d.ChildNight) ChildNight
          FROM tmp_company_occ_detail d
          LEFT JOIN (
            SELECT br.booking_id,
                   MAX(GREATEST(0, DATEDIFF(LEAST(COALESCE(br.CheckoutDate, br.departure_date), DATE_ADD(v_to, INTERVAL 1 DAY)), GREATEST(br.arrival_date, v_from)))) NoOfNight,
                   COUNT(DISTINCT br.id) NoOfRoom,
                   MAX(COALESCE(br.CheckoutDate, br.departure_date)) MaxCheckoutDate
              FROM booking_rooms br
              INNER JOIN bookings b2 ON b2.id = br.booking_id AND b2.deleted_at IS NULL AND b2.status NOT IN (3, 4)
              LEFT JOIN registration_statuses rs ON rs.booking_status_id = b2.registration_status_id
              LEFT JOIN registration_statuses rs_legacy ON rs.id IS NULL AND rs_legacy.id = b2.registration_status_id
              LEFT JOIN rooms r ON r.room_number = br.room_number
             WHERE br.deleted_at IS NULL AND br.status NOT IN (3, 100)
               AND COALESCE(rs.is_availability, rs_legacy.is_availability, 1) = 1
               AND COALESCE(r.is_internal, 0) = 0 AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
               AND br.arrival_date <= v_to
               AND (COALESCE(br.CheckoutDate, br.departure_date) > v_from
                    OR (br.arrival_date = COALESCE(br.CheckoutDate, br.departure_date) AND COALESCE(br.is_day_use, 0) = 1 AND br.arrival_date >= v_from))
             GROUP BY br.booking_id
          ) n ON n.booking_id = d.BookingId
          LEFT JOIN (
            SELECT br_n.booking_id,
                   GROUP_CONCAT(DISTINCT NULLIF(TRIM(g_n.nationality_code), '') ORDER BY COALESCE(brg_n.is_primary, 0) DESC, brg_n.id ASC SEPARATOR ', ') AS Nationalities
              FROM booking_rooms br_n
              INNER JOIN booking_room_guests brg_n ON brg_n.booking_room_id = br_n.id
              INNER JOIN guests g_n ON g_n.id = brg_n.guest_id
             WHERE br_n.deleted_at IS NULL
               AND NULLIF(TRIM(g_n.nationality_code), '') IS NOT NULL
             GROUP BY br_n.booking_id
          ) nat ON nat.booking_id = d.BookingId
         GROUP BY d.BookingId, d.CompanyCode
      ) t
     WHERE RoomNight <> 0 OR RoomRevenue + ExtraBedRevenue + ChildSurchargeRevenue + FbRevenue + OtherRevenue <> 0
     ORDER BY CompanyName, ArrivalDate, BookingCode;

    DROP TEMPORARY TABLE IF EXISTS tmp_company_occ_detail;
    DROP TEMPORARY TABLE IF EXISTS tmp_co_detail_cal;
END
SQL;
    }
};
