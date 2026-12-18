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

        $this->recreateProcedure('rpt_expected_breakfast_1', $this->expectedBreakfast1Sql());
        $this->recreateProcedure('rpt_expected_breakfast_2', $this->expectedBreakfast2Sql());
        $this->recreateProcedure('rpt_expected_breakfast', $this->expectedBreakfastWrapperSql());
        $this->recreateProcedure('rpt_room_forecast', $this->roomForecastSql());
        $this->recreateProcedure('rpt_weekly_room_report', $this->weeklyRoomReportSql());

        if (Schema::hasTable('report_data_sources')) {
            $this->ensureWeeklySampleParametersPreset();
        }
    }

    public function down(): void
    {
        // Non-destructive parity migration; prior procedure/source definitions are restored via earlier migrations if needed.
    }

    private function recreateProcedure(string $name, string $createSql): void
    {
        DB::unprepared("DROP PROCEDURE IF EXISTS `{$name}`");
        DB::unprepared($createSql);
    }

    private function ensureWeeklySampleParametersPreset(): void
    {
        $rows = DB::table('report_data_sources')
            ->where('object_name', 'rpt_weekly_room_report')
            ->orWhere('code', 'RPT_WEEKLY_ROOM_REPORT')
            ->get(['id', 'sample_parameters']);

        foreach ($rows as $row) {
            $raw = $row->sample_parameters;
            if (is_string($raw) && trim($raw) !== '') {
                $decoded = json_decode($raw, true);
            } elseif (is_array($raw)) {
                $decoded = $raw;
            } else {
                $decoded = [];
            }

            if (! is_array($decoded) || array_key_exists('p_week_preset', $decoded)) {
                continue;
            }

            $decoded = array_merge(['p_week_preset' => 'custom'], $decoded);

            DB::table('report_data_sources')
                ->where('id', $row->id)
                ->update([
                    'sample_parameters' => json_encode($decoded, JSON_UNESCAPED_UNICODE),
                    'updated_at' => now(),
                ]);
        }
    }

    private function expectedBreakfastWrapperSql(): string
    {
        return <<<'SQL'
CREATE PROCEDURE `rpt_expected_breakfast`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_show_type TINYINT,
    IN p_user VARCHAR(100),
    IN p_sort_by VARCHAR(30),
    IN p_sort_type VARCHAR(4),
    IN p_late_checkin TINYINT,
    IN p_show_room_details TINYINT,
    IN p_group_by_booking TINYINT
)
    READS SQL DATA
BEGIN
    IF COALESCE(p_show_room_details, 0) = 1 THEN
        CALL `rpt_expected_breakfast_2`(p_from_date, p_to_date, p_show_type, p_user, p_sort_by, p_sort_type, p_late_checkin, p_group_by_booking);
    ELSE
        CALL `rpt_expected_breakfast_1`(p_from_date, p_to_date, p_show_type, p_user, p_sort_by, p_sort_type, p_late_checkin, p_group_by_booking);
    END IF;
END
SQL;
    }

    private function expectedBreakfast1Sql(): string
    {
        return <<<'SQL'
CREATE PROCEDURE `rpt_expected_breakfast_1`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_show_type TINYINT,
    IN p_user VARCHAR(100),
    IN p_sort_by VARCHAR(30),
    IN p_sort_type VARCHAR(4),
    IN p_late_checkin TINYINT,
    IN p_group_by_booking TINYINT
)
    READS SQL DATA
BEGIN
    DECLARE v_cur_d DATE;
    DECLARE v_cutoff_time TIME DEFAULT '00:01:00';
    DECLARE v_bf_child_svc VARCHAR(100) DEFAULT '';
    DECLARE v_bf_report_svcs TEXT DEFAULT '';

    SET p_from_date = COALESCE(p_from_date, CURDATE());
    SET p_to_date = GREATEST(p_from_date, COALESCE(p_to_date, p_from_date));
    SET p_show_type = COALESCE(p_show_type, 1);
    SET p_sort_by = COALESCE(NULLIF(p_sort_by, ''), 'Room');
    SET p_sort_type = UPPER(COALESCE(NULLIF(p_sort_type, ''), 'ASC'));
    SET p_late_checkin = COALESCE(p_late_checkin, 1);
    SET p_group_by_booking = COALESCE(p_group_by_booking, 0);

    -- D4: configurable cutoff time, falling back to ARMY = 09:30:00 / others = 00:01:00 (sp_035:75)
    SELECT
        COALESCE(
            MAX(CASE
                WHEN LOWER(name) = 'expectedbreakfastdayusecutofftime'
                 AND TRIM(COALESCE(value, '')) REGEXP '^([0-1]?[0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9]$'
                    THEN CAST(TRIM(value) AS TIME)
                WHEN LOWER(name) = 'expectedbreakfastdayusecutofftime'
                 AND TRIM(COALESCE(value, '')) REGEXP '^([0-1]?[0-9]|2[0-3]):[0-5][0-9]$'
                    THEN CAST(CONCAT(TRIM(value), ':00') AS TIME)
                ELSE NULL
            END),
            IF(
                (SELECT UPPER(COALESCE(MAX(division), '')) FROM hotel_settings) = 'ARMY',
                CAST('09:30:00' AS TIME),
                CAST('00:01:00' AS TIME)
            )
        ),
        COALESCE(MAX(CASE WHEN LOWER(name) = 'booking_bfchildsetserviceid' THEN UPPER(TRIM(COALESCE(value, ''))) END), ''),
        COALESCE(MAX(CASE WHEN LOWER(name) = 'servicebreakfastreport' THEN REPLACE(UPPER(TRIM(COALESCE(value, ''))), ' ', '') END), '')
      INTO v_cutoff_time, v_bf_child_svc, v_bf_report_svcs
      FROM hotel_configs;

    -- 1. Date calendar series
    DROP TEMPORARY TABLE IF EXISTS tmp_dates;
    CREATE TEMPORARY TABLE tmp_dates (
        report_date DATE PRIMARY KEY
    ) ENGINE=InnoDB;

    SET v_cur_d = p_from_date;
    WHILE v_cur_d <= p_to_date DO
        INSERT INTO tmp_dates (report_date) VALUES (v_cur_d);
        SET v_cur_d = DATE_ADD(v_cur_d, INTERVAL 1 DAY);
    END WHILE;

    -- 2. Rooms active on each date
    DROP TEMPORARY TABLE IF EXISTS tmp_active_rooms;
    CREATE TEMPORARY TABLE tmp_active_rooms (
        report_date DATE,
        booking_room_id VARCHAR(50),
        booking_id BIGINT,
        room_number VARCHAR(20),
        room_type_name VARCHAR(50),
        is_late_checkin TINYINT,
        is_day_use TINYINT,
        arrival_date DATE,
        departure_date DATE,
        arrival_time TIME,
        breakfast TINYINT,
        adults INT,
        children_qty INT,
        babies INT,
        note TEXT,
        booking_note TEXT,
        booking_name VARCHAR(255),
        company_name VARCHAR(255),
        created_by VARCHAR(100),
        INDEX idx_eb1_ar_room_date (booking_room_id, report_date),
        INDEX idx_eb1_ar_date (report_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    -- 2a. In-house regular rooms (PHÒNG Ở THẬT)
    INSERT INTO tmp_active_rooms (
        report_date, booking_room_id, booking_id, room_number, room_type_name,
        is_late_checkin, is_day_use, arrival_date, departure_date, arrival_time,
        breakfast, adults, children_qty, babies, note, booking_note,
        booking_name, company_name, created_by
    )
    SELECT DISTINCT
        d.report_date,
        br.id AS booking_room_id,
        b.id AS booking_id,
        br.room_number,
        'PHÒNG Ở THẬT' AS room_type_name,
        0 AS is_late_checkin,
        COALESCE(br.is_day_use, 0) AS is_day_use,
        br.arrival_date,
        DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)) AS departure_date,
        br.arrival_time,
        br.breakfast,
        br.adults,
        br.children_qty,
        br.babies,
        br.note,
        b.note AS booking_note,
        b.booking_name,
        c.name AS company_name,
        br.created_by
    FROM tmp_dates d
    CROSS JOIN booking_rooms br
    INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL
    LEFT JOIN registration_statuses rs ON rs.booking_status_id = b.registration_status_id
    LEFT JOIN rooms r ON r.room_number = br.room_number
    LEFT JOIN companies c ON c.id = b.company_id
    LEFT JOIN booking_room_guests brg ON brg.booking_room_id = br.id AND brg.status <> 3
    WHERE br.deleted_at IS NULL
      AND br.status IN (0, 1, 2, 100)
      AND rs.is_availability = 1
      AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
      AND COALESCE(r.is_internal, 0) = 0
      AND (
          (brg.id IS NOT NULL
              AND (brg.status <> 2 OR brg.actual_checkout_date IS NULL OR DATE(brg.actual_checkout_date) >= d.report_date)
              AND (
                  (d.report_date BETWEEN DATE_ADD(COALESCE(DATE(brg.actual_arrival_date), br.arrival_date), INTERVAL 1 DAY)
                      AND COALESCE(
                          DATE(brg.actual_checkout_date),
                          DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date))
                      ))
                  OR (d.report_date = COALESCE(DATE(brg.actual_arrival_date), br.arrival_date)
                      AND br.arrival_time IS NOT NULL
                      AND br.arrival_time <= v_cutoff_time)
              )
          )
          OR (brg.id IS NULL AND (
              (d.report_date BETWEEN DATE_ADD(br.arrival_date, INTERVAL 1 DAY)
                  AND DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)))
              OR (d.report_date = br.arrival_date
                  AND br.arrival_time IS NOT NULL
                  AND br.arrival_time <= v_cutoff_time)
          ))
      )
      AND NOT EXISTS (
          SELECT 1
          FROM late_checkins lc
          WHERE lc.booking_room_id = br.id
            AND DATE(lc.actual_arrival_date) = d.report_date
      );

    -- 2b. Late check-in rooms (PHÒNG LATE CHECK IN); disjoint from 2a via late_checkins date predicate
    IF p_late_checkin = 1 THEN
        INSERT INTO tmp_active_rooms (
            report_date, booking_room_id, booking_id, room_number, room_type_name,
            is_late_checkin, is_day_use, arrival_date, departure_date, arrival_time,
            breakfast, adults, children_qty, babies, note, booking_note,
            booking_name, company_name, created_by
        )
        SELECT DISTINCT
            d.report_date,
            br.id AS booking_room_id,
            b.id AS booking_id,
            br.room_number,
            'PHÒNG LATE CHECK IN' AS room_type_name,
            1 AS is_late_checkin,
            COALESCE(br.is_day_use, 0) AS is_day_use,
            br.arrival_date,
            DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)) AS departure_date,
            br.arrival_time,
            br.breakfast,
            br.adults,
            br.children_qty,
            br.babies,
            br.note,
            b.note AS booking_note,
            b.booking_name,
            c.name AS company_name,
            br.created_by
        FROM tmp_dates d
        CROSS JOIN booking_rooms br
        INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL
        LEFT JOIN registration_statuses rs ON rs.booking_status_id = b.registration_status_id
        LEFT JOIN rooms r ON r.room_number = br.room_number
        LEFT JOIN companies c ON c.id = b.company_id
        WHERE br.deleted_at IS NULL
          AND br.status IN (0, 1, 2, 100)
          AND rs.is_availability = 1
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.arrival_date < d.report_date OR (br.arrival_time IS NOT NULL AND br.arrival_time <= '09:30:00'))
          AND EXISTS (
              SELECT 1
              FROM late_checkins lc
              INNER JOIN service_bills sb
                  ON sb.RentalRoomId1 = lc.booking_room_id
                 AND COALESCE(sb.Edit, 0) = 0
              INNER JOIN room_night_bills rnb ON rnb.bill_id = sb.Ma AND rnb.is_room_night = 1
              WHERE lc.booking_room_id = br.id
                AND DATE(lc.actual_arrival_date) = d.report_date
          );
    END IF;

    -- 3. Room-level summary table
    DROP TEMPORARY TABLE IF EXISTS tmp_room_summary;
    CREATE TEMPORARY TABLE tmp_room_summary (
        report_date DATE,
        booking_room_id VARCHAR(50),
        booking_id BIGINT,
        booking_code VARCHAR(50),
        booking_name VARCHAR(255),
        company_name VARCHAR(255),
        room_number VARCHAR(20),
        room_type_name VARCHAR(50),
        is_late_checkin TINYINT,
        guest_name VARCHAR(255),
        nationality VARCHAR(100),
        arrival_date DATE,
        departure_date DATE,
        adults INT,
        children INT,
        children_nk INT,
        children_no_bf INT,
        total_pax INT,
        extra_bf_desc TEXT,
        note TEXT,
        is_breakfast TINYINT,
        breakfast_adult_amount DECIMAL(20,6) DEFAULT 0,
        breakfast_child_amount DECIMAL(20,6) DEFAULT 0,
        breakfast_child_extra_amount DECIMAL(20,6) DEFAULT 0,
        breakfast_total_amount DECIMAL(20,6) DEFAULT 0,
        detail_room TEXT,
        INDEX idx_eb1_rs_room_date (booking_room_id, report_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    INSERT INTO tmp_room_summary
    SELECT
        ar.report_date,
        ar.booking_room_id,
        ar.booking_id,
        CONCAT(COALESCE(hs.prefix_booking_id, ''), ar.booking_id) AS booking_code,
        COALESCE(ar.booking_name, '') AS booking_name,
        COALESCE(ar.company_name, '') AS company_name,
        COALESCE(ar.room_number, '') AS room_number,
        ar.room_type_name,
        ar.is_late_checkin,
        COALESCE(
            (SELECT TRIM(CONCAT_WS(' ', NULLIF(g.title, ''), g.full_name))
             FROM booking_room_guests brg
             INNER JOIN guests g ON g.id = brg.guest_id
             WHERE brg.booking_room_id = ar.booking_room_id
               AND brg.status <> 3
               AND (brg.status <> 2 OR brg.actual_checkout_date IS NULL OR DATE(brg.actual_checkout_date) >= ar.report_date)
               AND (
                   DATE(COALESCE(brg.actual_arrival_date, ar.arrival_date)) < ar.report_date
                   OR (
                       DATE(COALESCE(brg.actual_arrival_date, ar.arrival_date)) = ar.report_date
                       AND ar.arrival_time IS NOT NULL
                       AND ar.arrival_time <= v_cutoff_time
                   )
               )
             ORDER BY brg.is_primary DESC, brg.id ASC LIMIT 1),
            ''
        ) AS guest_name,
        COALESCE(
            (SELECT UPPER(COALESCE(NULLIF(n.asm_name, ''), NULLIF(n.nationality_name_en, ''), NULLIF(n.nationality_name, ''), g.nationality_code))
             FROM booking_room_guests brg
             INNER JOIN guests g ON g.id = brg.guest_id
             LEFT JOIN nationalities n ON (
                n.asm_code = g.nationality_code
                OR n.nationality_id = g.nationality_code
                OR n.nationality_id2 = g.nationality_code
                OR n.nationality_code = g.nationality_code
            )
             WHERE brg.booking_room_id = ar.booking_room_id
               AND brg.status <> 3
               AND (brg.status <> 2 OR brg.actual_checkout_date IS NULL OR DATE(brg.actual_checkout_date) >= ar.report_date)
               AND (
                   DATE(COALESCE(brg.actual_arrival_date, ar.arrival_date)) < ar.report_date
                   OR (
                       DATE(COALESCE(brg.actual_arrival_date, ar.arrival_date)) = ar.report_date
                       AND ar.arrival_time IS NOT NULL
                       AND ar.arrival_time <= v_cutoff_time
                   )
               )
             ORDER BY brg.is_primary DESC, brg.id ASC LIMIT 1),
            ''
        ) AS nationality,
        ar.arrival_date,
        ar.departure_date,
        COALESCE(
            NULLIF((SELECT COUNT(brg.id)
                    FROM booking_room_guests brg
                    WHERE brg.booking_room_id = ar.booking_room_id
                      AND brg.status <> 3
                      AND (brg.status <> 2 OR brg.actual_checkout_date IS NULL OR DATE(brg.actual_checkout_date) >= ar.report_date)
                      AND (
                          DATE(COALESCE(brg.actual_arrival_date, ar.arrival_date)) < ar.report_date
                          OR (
                              DATE(COALESCE(brg.actual_arrival_date, ar.arrival_date)) = ar.report_date
                              AND ar.arrival_time IS NOT NULL
                              AND ar.arrival_time <= v_cutoff_time
                          )
                      )), 0),
            ar.adults,
            1
        ) AS adults,
        (
            SELECT COUNT(DISTINCT bc.id)
            FROM booking_children bc
            INNER JOIN booking_child_breakfast_details bcbd ON bcbd.booking_child_id = bc.id
            WHERE bc.booking_room_id = ar.booking_room_id
              AND bc.child_status <> 3
              AND bcbd.service_date = CASE
                  WHEN ar.is_day_use = 1 THEN ar.report_date
                  ELSE DATE_SUB(ar.report_date, INTERVAL 1 DAY)
              END
              AND COALESCE(bcbd.breakfast, 0) = 1
              AND (COALESCE(bcbd.amount, 0) > 0 OR COALESCE(bcbd.is_extra_charge, 0) = 1)
        ) AS children,
        (
            SELECT COUNT(DISTINCT bc.id)
            FROM booking_children bc
            INNER JOIN booking_child_breakfast_details bcbd ON bcbd.booking_child_id = bc.id
            WHERE bc.booking_room_id = ar.booking_room_id
              AND bc.child_status <> 3
              AND bcbd.service_date = CASE
                  WHEN ar.is_day_use = 1 THEN ar.report_date
                  ELSE DATE_SUB(ar.report_date, INTERVAL 1 DAY)
              END
              AND COALESCE(bcbd.breakfast, 0) = 1
              AND COALESCE(bcbd.amount, 0) = 0
              AND COALESCE(bcbd.is_extra_charge, 0) = 0
        ) AS children_nk,
        (
            SELECT COUNT(DISTINCT bc.id)
            FROM booking_children bc
            INNER JOIN booking_child_breakfast_details bcbd ON bcbd.booking_child_id = bc.id
            WHERE bc.booking_room_id = ar.booking_room_id
              AND bc.child_status <> 3
              AND bcbd.service_date = CASE
                  WHEN ar.is_day_use = 1 THEN ar.report_date
                  ELSE DATE_SUB(ar.report_date, INTERVAL 1 DAY)
              END
              AND COALESCE(bcbd.breakfast, 0) = 0
        ) AS children_no_bf,
        0 AS total_pax,
        COALESCE(
            (SELECT GROUP_CONCAT(CONCAT('* ', COALESCE(sb.DescriptionServive, ''), ' - ', COALESCE(sb.Quantity, 1)) SEPARATOR '\n')
             FROM service_bills sb
             WHERE sb.RentalRoomId1 = ar.booking_room_id
               AND DATE(sb.Date) = ar.report_date
               AND COALESCE(sb.Edit, 0) = 0
               AND sb.status = 1
               AND (
                   UPPER(TRIM(COALESCE(sb.ServiceId, ''))) = 'BF'
                   OR (v_bf_child_svc <> '' AND UPPER(TRIM(COALESCE(sb.ServiceId, ''))) = v_bf_child_svc)
                   OR (v_bf_report_svcs <> '' AND FIND_IN_SET(UPPER(TRIM(COALESCE(sb.ServiceId, ''))), v_bf_report_svcs) > 0)
               )),
            ''
        ) AS extra_bf_desc,
        COALESCE(ar.note, ar.booking_note, '') AS note,
        CASE
            WHEN ar.breakfast = 1 THEN 1
            WHEN (SELECT COUNT(*) FROM booking_room_services brs
                  WHERE brs.booking_room_id = ar.booking_room_id
                    AND brs.deleted_at IS NULL
                    AND DATE(brs.service_date) = DATE_SUB(ar.report_date, INTERVAL 1 DAY)
                    AND (
                        UPPER(TRIM(COALESCE(brs.service_code, ''))) = 'BF'
                        OR (v_bf_child_svc <> '' AND UPPER(TRIM(COALESCE(brs.service_code, ''))) = v_bf_child_svc)
                        OR (v_bf_report_svcs <> '' AND FIND_IN_SET(UPPER(TRIM(COALESCE(brs.service_code, ''))), v_bf_report_svcs) > 0)
                    )) > 0 THEN 1
            WHEN (SELECT COUNT(*) FROM booking_children bc
                  INNER JOIN booking_child_breakfast_details bcbd ON bcbd.booking_child_id = bc.id
                  WHERE bc.booking_room_id = ar.booking_room_id
                    AND bc.child_status <> 3
                    AND bcbd.service_date = CASE
                        WHEN ar.is_day_use = 1 THEN ar.report_date
                        ELSE DATE_SUB(ar.report_date, INTERVAL 1 DAY)
                    END
                    AND COALESCE(bcbd.breakfast, 0) = 1) > 0 THEN 1
            ELSE 0
        END AS is_breakfast,
        0 AS breakfast_adult_amount,
        0 AS breakfast_child_amount,
        0 AS breakfast_child_extra_amount,
        0 AS breakfast_total_amount,
        '' AS detail_room
    FROM tmp_active_rooms ar
    LEFT JOIN hotel_settings hs ON hs.id = (SELECT MIN(id) FROM hotel_settings)
    WHERE (p_user IS NULL OR p_user = '' OR ar.created_by = p_user);

    -- Calculate total_pax and detail_room
    UPDATE tmp_room_summary
    SET total_pax = adults + children + children_nk,
        detail_room = CONCAT(
            IF(room_number != '' AND room_number IS NOT NULL, CONCAT('Phòng ', room_number, ' - '), 'Phòng - '),
            'BK ', booking_id,
            IF(company_name != '' AND booking_name != '', CONCAT(' - ', company_name, '/ ', booking_name),
               IF(company_name != '', CONCAT(' - ', company_name),
                  IF(booking_name != '', CONCAT(' - ', booking_name), ''))),
            ' - Người lớn: ', adults,
            ' - Trẻ em: ', children,
            ' - Trẻ em MP: ', children_nk,
            ' - Trẻ em KAS: ', children_no_bf
        );

    -- sp_035:143 reads SP1322.BreakfastAdultRate (hotel_settings.breakfast_adult_rate)
    UPDATE tmp_room_summary AS s
    LEFT JOIN booking_rooms AS brx ON brx.id = s.booking_room_id
    SET s.breakfast_adult_amount = CASE
            WHEN COALESCE(brx.breakfast, 0) = 1 THEN COALESCE((SELECT breakfast_adult_rate FROM hotel_settings ORDER BY id LIMIT 1), 0) * COALESCE(s.adults, 0)
            ELSE 0
        END,
        s.breakfast_child_amount = COALESCE((
            SELECT SUM(CASE
                WHEN COALESCE(bcbd.breakfast, 0) = 1
                    AND COALESCE(bcbd.is_extra_charge, 0) = 0
                    THEN COALESCE(bcbd.amount, 0)
                ELSE 0
            END)
            FROM booking_children bc
            INNER JOIN booking_child_breakfast_details bcbd ON bcbd.booking_child_id = bc.id
            WHERE bc.booking_room_id = s.booking_room_id
              AND bc.child_status <> 3
              AND bcbd.service_date = CASE
                  WHEN COALESCE(brx.is_day_use, 0) = 1 THEN s.report_date
                  ELSE DATE_SUB(s.report_date, INTERVAL 1 DAY)
              END
        ), 0),
        s.breakfast_child_extra_amount = COALESCE((
            SELECT SUM(CASE
                WHEN COALESCE(bcbd.breakfast, 0) = 1
                    AND COALESCE(bcbd.is_extra_charge, 0) = 1
                    THEN COALESCE(bcbd.amount, 0)
                ELSE 0
            END)
            FROM booking_children bc
            INNER JOIN booking_child_breakfast_details bcbd ON bcbd.booking_child_id = bc.id
            WHERE bc.booking_room_id = s.booking_room_id
              AND bc.child_status <> 3
              AND bcbd.service_date = CASE
                  WHEN COALESCE(brx.is_day_use, 0) = 1 THEN s.report_date
                  ELSE DATE_SUB(s.report_date, INTERVAL 1 DAY)
              END
        ), 0);

    UPDATE tmp_room_summary
    SET breakfast_total_amount = COALESCE(breakfast_adult_amount, 0)
        + COALESCE(breakfast_child_amount, 0)
        + COALESCE(breakfast_child_extra_amount, 0);

    -- Filter by p_show_type (1: Có ăn sáng, 2: Không ăn sáng, 0: Tất cả)
    IF p_show_type = 1 THEN
        DELETE FROM tmp_room_summary WHERE is_breakfast <> 1;
    ELSEIF p_show_type = 2 THEN
        DELETE FROM tmp_room_summary WHERE is_breakfast <> 0;
    END IF;

    SELECT
        ROW_NUMBER() OVER (
            ORDER BY
                s.report_date ASC,
                s.room_type_name ASC,
                CASE WHEN p_group_by_booking = 1 THEN s.booking_id END ASC,
                CASE WHEN p_sort_type = 'DESC' AND p_sort_by = 'Room' THEN CAST(s.room_number AS UNSIGNED) END DESC,
                CASE WHEN p_sort_type = 'DESC' AND p_sort_by = 'Room' THEN s.room_number END DESC,
                CASE WHEN p_sort_type <> 'DESC' AND p_sort_by = 'Room' THEN CAST(s.room_number AS UNSIGNED) END ASC,
                CASE WHEN p_sort_type <> 'DESC' AND p_sort_by = 'Room' THEN s.room_number END ASC,
                CASE WHEN p_sort_type = 'DESC' AND p_sort_by = 'BookingId' THEN s.booking_id END DESC,
                CASE WHEN p_sort_type <> 'DESC' AND p_sort_by = 'BookingId' THEN s.booking_id END ASC,
                CASE WHEN p_sort_type = 'DESC' AND p_sort_by = 'GuestName' THEN s.guest_name END DESC,
                CASE WHEN p_sort_type <> 'DESC' AND p_sort_by = 'GuestName' THEN s.guest_name END ASC,
                CASE WHEN p_sort_type = 'DESC' AND p_sort_by = 'ArrivalDate' THEN s.arrival_date END DESC,
                CASE WHEN p_sort_type <> 'DESC' AND p_sort_by = 'ArrivalDate' THEN s.arrival_date END ASC,
                CASE WHEN p_sort_type = 'DESC' AND p_sort_by = 'DepartureDate' THEN s.departure_date END DESC,
                CASE WHEN p_sort_type <> 'DESC' AND p_sort_by = 'DepartureDate' THEN s.departure_date END ASC,
                CASE WHEN p_sort_type = 'DESC' AND p_sort_by = 'Nationality' THEN s.nationality END DESC,
                CASE WHEN p_sort_type <> 'DESC' AND p_sort_by = 'Nationality' THEN s.nationality END ASC,
                s.booking_room_id ASC
        ) AS STT,
        DATE_FORMAT(s.report_date, '%d/%m/%Y') AS DateGroup,
        s.report_date AS Date,
        s.booking_code AS BookingCode,
        s.booking_code AS Booking,
        s.booking_id AS BookingId,
        s.booking_name AS BookingName,
        s.room_number AS Room,
        s.guest_name AS GuestName,
        s.company_name AS CompanyName,
        s.nationality AS Nationality,
        s.adults AS Adults,
        s.adults AS Adult,
        s.children AS Children,
        s.children AS Child,
        s.children_nk AS ChildrenNK,
        s.children_nk AS ChildMP,
        s.children_no_bf AS ChildrenNoBreakfast,
        s.children_no_bf AS ChildKAS,
        s.total_pax AS TotalPax,
        s.extra_bf_desc AS Description,
        s.note AS Note,
        s.room_type_name AS RoomType,
        s.is_breakfast AS IsBreakfast,
        s.breakfast_adult_amount AS BreakfastAdultAmount,
        s.breakfast_child_amount AS BreakfastChildAmount,
        s.breakfast_child_extra_amount AS BreakfastChildExtraAmount,
        s.breakfast_total_amount AS BreakfastTotalAmount,
        DATE_FORMAT(s.arrival_date, '%d/%m/%Y') AS ArrivalDate,
        DATE_FORMAT(s.departure_date, '%d/%m/%Y') AS DepartureDate,
        s.detail_room AS DetailRoom,
        SUM(s.adults) OVER (PARTITION BY s.report_date) AS DateTotalAdults,
        SUM(s.children) OVER (PARTITION BY s.report_date) AS DateTotalChildren,
        SUM(s.children_nk) OVER (PARTITION BY s.report_date) AS DateTotalChildrenNK,
        SUM(s.total_pax) OVER (PARTITION BY s.report_date) AS DateTotalPax,
        SUM(s.breakfast_adult_amount) OVER (PARTITION BY s.report_date) AS DateTotalBreakfastAdultAmount,
        SUM(s.breakfast_child_amount) OVER (PARTITION BY s.report_date) AS DateTotalBreakfastChildAmount,
        SUM(s.breakfast_child_extra_amount) OVER (PARTITION BY s.report_date) AS DateTotalBreakfastChildExtraAmount,
        SUM(s.breakfast_total_amount) OVER (PARTITION BY s.report_date) AS DateTotalBreakfastTotalAmount,
        SUM(s.adults) OVER () AS ReportTotalAdults,
        SUM(s.children) OVER () AS ReportTotalChildren,
        SUM(s.children_nk) OVER () AS ReportTotalChildrenNK,
        SUM(s.total_pax) OVER () AS ReportTotalPax,
        SUM(s.breakfast_adult_amount) OVER () AS ReportTotalBreakfastAdultAmount,
        SUM(s.breakfast_child_amount) OVER () AS ReportTotalBreakfastChildAmount,
        SUM(s.breakfast_child_extra_amount) OVER () AS ReportTotalBreakfastChildExtraAmount,
        SUM(s.breakfast_total_amount) OVER () AS ReportTotalBreakfastTotalAmount
    FROM tmp_room_summary s
    ORDER BY
        s.report_date ASC,
        s.room_type_name ASC,
        CASE WHEN p_group_by_booking = 1 THEN s.booking_id END ASC,
        CASE WHEN p_sort_type = 'DESC' AND p_sort_by = 'Room' THEN CAST(s.room_number AS UNSIGNED) END DESC,
        CASE WHEN p_sort_type = 'DESC' AND p_sort_by = 'Room' THEN s.room_number END DESC,
        CASE WHEN p_sort_type <> 'DESC' AND p_sort_by = 'Room' THEN CAST(s.room_number AS UNSIGNED) END ASC,
        CASE WHEN p_sort_type <> 'DESC' AND p_sort_by = 'Room' THEN s.room_number END ASC,
        CASE WHEN p_sort_type = 'DESC' AND p_sort_by = 'BookingId' THEN s.booking_id END DESC,
        CASE WHEN p_sort_type <> 'DESC' AND p_sort_by = 'BookingId' THEN s.booking_id END ASC,
        CASE WHEN p_sort_type = 'DESC' AND p_sort_by = 'GuestName' THEN s.guest_name END DESC,
        CASE WHEN p_sort_type <> 'DESC' AND p_sort_by = 'GuestName' THEN s.guest_name END ASC,
        CASE WHEN p_sort_type = 'DESC' AND p_sort_by = 'ArrivalDate' THEN s.arrival_date END DESC,
        CASE WHEN p_sort_type <> 'DESC' AND p_sort_by = 'ArrivalDate' THEN s.arrival_date END ASC,
        CASE WHEN p_sort_type = 'DESC' AND p_sort_by = 'DepartureDate' THEN s.departure_date END DESC,
        CASE WHEN p_sort_type <> 'DESC' AND p_sort_by = 'DepartureDate' THEN s.departure_date END ASC,
        CASE WHEN p_sort_type = 'DESC' AND p_sort_by = 'Nationality' THEN s.nationality END DESC,
        CASE WHEN p_sort_type <> 'DESC' AND p_sort_by = 'Nationality' THEN s.nationality END ASC,
        s.booking_room_id ASC;

    DROP TEMPORARY TABLE IF EXISTS tmp_dates;
    DROP TEMPORARY TABLE IF EXISTS tmp_active_rooms;
    DROP TEMPORARY TABLE IF EXISTS tmp_room_summary;
END
SQL;
    }

    private function expectedBreakfast2Sql(): string
    {
        return <<<'SQL'
CREATE PROCEDURE `rpt_expected_breakfast_2`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_show_type TINYINT,
    IN p_user VARCHAR(100),
    IN p_sort_by VARCHAR(30),
    IN p_sort_type VARCHAR(4),
    IN p_late_checkin TINYINT,
    IN p_group_by_booking TINYINT
)
    READS SQL DATA
BEGIN
    DECLARE v_cur_d DATE;
    DECLARE v_cutoff_time TIME DEFAULT '00:01:00';
    DECLARE v_bf_child_svc VARCHAR(100) DEFAULT '';
    DECLARE v_bf_report_svcs TEXT DEFAULT '';

    SET p_from_date = COALESCE(p_from_date, CURDATE());
    SET p_to_date = GREATEST(p_from_date, COALESCE(p_to_date, p_from_date));
    SET p_show_type = COALESCE(p_show_type, 1);
    SET p_sort_by = COALESCE(NULLIF(p_sort_by, ''), 'Room');
    SET p_sort_type = UPPER(COALESCE(NULLIF(p_sort_type, ''), 'ASC'));
    SET p_late_checkin = COALESCE(p_late_checkin, 1);
    SET p_group_by_booking = COALESCE(p_group_by_booking, 0);

    -- D4: configurable cutoff time, falling back to ARMY = 09:30:00 / others = 00:01:00 (sp_035:75)
    SELECT
        COALESCE(
            MAX(CASE
                WHEN LOWER(name) = 'expectedbreakfastdayusecutofftime'
                 AND TRIM(COALESCE(value, '')) REGEXP '^([0-1]?[0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9]$'
                    THEN CAST(TRIM(value) AS TIME)
                WHEN LOWER(name) = 'expectedbreakfastdayusecutofftime'
                 AND TRIM(COALESCE(value, '')) REGEXP '^([0-1]?[0-9]|2[0-3]):[0-5][0-9]$'
                    THEN CAST(CONCAT(TRIM(value), ':00') AS TIME)
                ELSE NULL
            END),
            IF(
                (SELECT UPPER(COALESCE(MAX(division), '')) FROM hotel_settings) = 'ARMY',
                CAST('09:30:00' AS TIME),
                CAST('00:01:00' AS TIME)
            )
        ),
        COALESCE(MAX(CASE WHEN LOWER(name) = 'booking_bfchildsetserviceid' THEN UPPER(TRIM(COALESCE(value, ''))) END), ''),
        COALESCE(MAX(CASE WHEN LOWER(name) = 'servicebreakfastreport' THEN REPLACE(UPPER(TRIM(COALESCE(value, ''))), ' ', '') END), '')
      INTO v_cutoff_time, v_bf_child_svc, v_bf_report_svcs
      FROM hotel_configs;

    -- 1. Date calendar series
    DROP TEMPORARY TABLE IF EXISTS tmp_dates;
    CREATE TEMPORARY TABLE tmp_dates (
        report_date DATE PRIMARY KEY
    ) ENGINE=InnoDB;

    SET v_cur_d = p_from_date;
    WHILE v_cur_d <= p_to_date DO
        INSERT INTO tmp_dates (report_date) VALUES (v_cur_d);
        SET v_cur_d = DATE_ADD(v_cur_d, INTERVAL 1 DAY);
    END WHILE;

    -- 2. Rooms active on each date
    DROP TEMPORARY TABLE IF EXISTS tmp_active_rooms;
    CREATE TEMPORARY TABLE tmp_active_rooms (
        report_date DATE,
        booking_room_id VARCHAR(50),
        booking_id BIGINT,
        room_number VARCHAR(20),
        room_type_name VARCHAR(50),
        is_late_checkin TINYINT,
        is_day_use TINYINT,
        arrival_date DATE,
        departure_date DATE,
        arrival_time TIME,
        breakfast TINYINT,
        adults INT,
        children_qty INT,
        babies INT,
        note TEXT,
        booking_note TEXT,
        booking_name VARCHAR(255),
        company_name VARCHAR(255),
        created_by VARCHAR(100),
        INDEX idx_eb2_ar_room_date (booking_room_id, report_date),
        INDEX idx_eb2_ar_date (report_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    -- 2a. In-house regular rooms (PHÒNG Ở THẬT)
    INSERT INTO tmp_active_rooms (
        report_date, booking_room_id, booking_id, room_number, room_type_name,
        is_late_checkin, is_day_use, arrival_date, departure_date, arrival_time,
        breakfast, adults, children_qty, babies, note, booking_note,
        booking_name, company_name, created_by
    )
    SELECT DISTINCT
        d.report_date,
        br.id AS booking_room_id,
        b.id AS booking_id,
        br.room_number,
        'PHÒNG Ở THẬT' AS room_type_name,
        0 AS is_late_checkin,
        COALESCE(br.is_day_use, 0) AS is_day_use,
        br.arrival_date,
        DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)) AS departure_date,
        br.arrival_time,
        br.breakfast,
        br.adults,
        br.children_qty,
        br.babies,
        br.note,
        b.note AS booking_note,
        b.booking_name,
        c.name AS company_name,
        br.created_by
    FROM tmp_dates d
    CROSS JOIN booking_rooms br
    INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL
    LEFT JOIN registration_statuses rs ON rs.booking_status_id = b.registration_status_id
    LEFT JOIN rooms r ON r.room_number = br.room_number
    LEFT JOIN companies c ON c.id = b.company_id
    LEFT JOIN booking_room_guests brg ON brg.booking_room_id = br.id AND brg.status <> 3
    WHERE br.deleted_at IS NULL
      AND br.status IN (0, 1, 2, 100)
      AND rs.is_availability = 1
      AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
      AND COALESCE(r.is_internal, 0) = 0
      AND (
          (brg.id IS NOT NULL
              AND (brg.status <> 2 OR brg.actual_checkout_date IS NULL OR DATE(brg.actual_checkout_date) >= d.report_date)
              AND (
                  (d.report_date BETWEEN DATE_ADD(COALESCE(DATE(brg.actual_arrival_date), br.arrival_date), INTERVAL 1 DAY)
                      AND COALESCE(
                          DATE(brg.actual_checkout_date),
                          DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date))
                      ))
                  OR (d.report_date = COALESCE(DATE(brg.actual_arrival_date), br.arrival_date)
                      AND br.arrival_time IS NOT NULL
                      AND br.arrival_time <= v_cutoff_time)
              )
          )
          OR (brg.id IS NULL AND (
              (d.report_date BETWEEN DATE_ADD(br.arrival_date, INTERVAL 1 DAY)
                  AND DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)))
              OR (d.report_date = br.arrival_date
                  AND br.arrival_time IS NOT NULL
                  AND br.arrival_time <= v_cutoff_time)
          ))
      )
      AND NOT EXISTS (
          SELECT 1
          FROM late_checkins lc
          WHERE lc.booking_room_id = br.id
            AND DATE(lc.actual_arrival_date) = d.report_date
      );

    -- 2b. Late check-in rooms (PHÒNG LATE CHECK IN); disjoint from 2a via late_checkins date predicate
    IF p_late_checkin = 1 THEN
        INSERT INTO tmp_active_rooms (
            report_date, booking_room_id, booking_id, room_number, room_type_name,
            is_late_checkin, is_day_use, arrival_date, departure_date, arrival_time,
            breakfast, adults, children_qty, babies, note, booking_note,
            booking_name, company_name, created_by
        )
        SELECT DISTINCT
            d.report_date,
            br.id AS booking_room_id,
            b.id AS booking_id,
            br.room_number,
            'PHÒNG LATE CHECK IN' AS room_type_name,
            1 AS is_late_checkin,
            COALESCE(br.is_day_use, 0) AS is_day_use,
            br.arrival_date,
            DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)) AS departure_date,
            br.arrival_time,
            br.breakfast,
            br.adults,
            br.children_qty,
            br.babies,
            br.note,
            b.note AS booking_note,
            b.booking_name,
            c.name AS company_name,
            br.created_by
        FROM tmp_dates d
        CROSS JOIN booking_rooms br
        INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL
        LEFT JOIN registration_statuses rs ON rs.booking_status_id = b.registration_status_id
        LEFT JOIN rooms r ON r.room_number = br.room_number
        LEFT JOIN companies c ON c.id = b.company_id
        WHERE br.deleted_at IS NULL
          AND br.status IN (0, 1, 2, 100)
          AND rs.is_availability = 1
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.arrival_date < d.report_date OR (br.arrival_time IS NOT NULL AND br.arrival_time <= '09:30:00'))
          AND EXISTS (
              SELECT 1
              FROM late_checkins lc
              INNER JOIN service_bills sb
                  ON sb.RentalRoomId1 = lc.booking_room_id
                 AND COALESCE(sb.Edit, 0) = 0
              INNER JOIN room_night_bills rnb ON rnb.bill_id = sb.Ma AND rnb.is_room_night = 1
              WHERE lc.booking_room_id = br.id
                AND DATE(lc.actual_arrival_date) = d.report_date
          );
    END IF;

    -- 3. Room-level summary table (carries arrival_time for per-guest filter in step 4 without reopening tmp_active_rooms)
    DROP TEMPORARY TABLE IF EXISTS tmp_room_summary;
    CREATE TEMPORARY TABLE tmp_room_summary (
        report_date DATE,
        booking_room_id VARCHAR(50),
        booking_id BIGINT,
        booking_code VARCHAR(50),
        booking_name VARCHAR(255),
        company_name VARCHAR(255),
        room_number VARCHAR(20),
        room_type_name VARCHAR(50),
        is_late_checkin TINYINT,
        guest_name VARCHAR(255),
        nationality VARCHAR(100),
        arrival_date DATE,
        departure_date DATE,
        arrival_time TIME NULL,
        adults INT,
        children INT,
        children_nk INT,
        children_no_bf INT,
        total_pax INT,
        extra_bf_desc TEXT,
        note TEXT,
        is_breakfast TINYINT,
        detail_room TEXT,
        INDEX idx_eb2_rs_room_date (booking_room_id, report_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    INSERT INTO tmp_room_summary
    SELECT
        ar.report_date,
        ar.booking_room_id,
        ar.booking_id,
        CONCAT(COALESCE(hs.prefix_booking_id, ''), ar.booking_id) AS booking_code,
        COALESCE(ar.booking_name, '') AS booking_name,
        COALESCE(ar.company_name, '') AS company_name,
        COALESCE(ar.room_number, '') AS room_number,
        ar.room_type_name,
        ar.is_late_checkin,
        COALESCE(
            (SELECT TRIM(CONCAT_WS(' ', NULLIF(g.title, ''), g.full_name))
             FROM booking_room_guests brg
             INNER JOIN guests g ON g.id = brg.guest_id
             WHERE brg.booking_room_id = ar.booking_room_id
               AND brg.status <> 3
               AND (brg.status <> 2 OR brg.actual_checkout_date IS NULL OR DATE(brg.actual_checkout_date) >= ar.report_date)
               AND (
                   DATE(COALESCE(brg.actual_arrival_date, ar.arrival_date)) < ar.report_date
                   OR (
                       DATE(COALESCE(brg.actual_arrival_date, ar.arrival_date)) = ar.report_date
                       AND ar.arrival_time IS NOT NULL
                       AND ar.arrival_time <= v_cutoff_time
                   )
               )
             ORDER BY brg.is_primary DESC, brg.id ASC LIMIT 1),
            ''
        ) AS guest_name,
        COALESCE(
            (SELECT UPPER(COALESCE(NULLIF(n.asm_name, ''), NULLIF(n.nationality_name_en, ''), NULLIF(n.nationality_name, ''), g.nationality_code))
             FROM booking_room_guests brg
             INNER JOIN guests g ON g.id = brg.guest_id
             LEFT JOIN nationalities n ON (
                n.asm_code = g.nationality_code
                OR n.nationality_id = g.nationality_code
                OR n.nationality_id2 = g.nationality_code
                OR n.nationality_code = g.nationality_code
            )
             WHERE brg.booking_room_id = ar.booking_room_id
               AND brg.status <> 3
               AND (brg.status <> 2 OR brg.actual_checkout_date IS NULL OR DATE(brg.actual_checkout_date) >= ar.report_date)
               AND (
                   DATE(COALESCE(brg.actual_arrival_date, ar.arrival_date)) < ar.report_date
                   OR (
                       DATE(COALESCE(brg.actual_arrival_date, ar.arrival_date)) = ar.report_date
                       AND ar.arrival_time IS NOT NULL
                       AND ar.arrival_time <= v_cutoff_time
                   )
               )
             ORDER BY brg.is_primary DESC, brg.id ASC LIMIT 1),
            ''
        ) AS nationality,
        ar.arrival_date,
        ar.departure_date,
        ar.arrival_time,
        COALESCE(
            NULLIF((SELECT COUNT(brg.id)
                    FROM booking_room_guests brg
                    WHERE brg.booking_room_id = ar.booking_room_id
                      AND brg.status <> 3
                      AND (brg.status <> 2 OR brg.actual_checkout_date IS NULL OR DATE(brg.actual_checkout_date) >= ar.report_date)
                      AND (
                          DATE(COALESCE(brg.actual_arrival_date, ar.arrival_date)) < ar.report_date
                          OR (
                              DATE(COALESCE(brg.actual_arrival_date, ar.arrival_date)) = ar.report_date
                              AND ar.arrival_time IS NOT NULL
                              AND ar.arrival_time <= v_cutoff_time
                          )
                      )), 0),
            ar.adults,
            1
        ) AS adults,
        (
            SELECT COUNT(DISTINCT bc.id)
            FROM booking_children bc
            INNER JOIN booking_child_breakfast_details bcbd ON bcbd.booking_child_id = bc.id
            WHERE bc.booking_room_id = ar.booking_room_id
              AND bc.child_status <> 3
              AND bcbd.service_date = CASE
                  WHEN ar.is_day_use = 1 THEN ar.report_date
                  ELSE DATE_SUB(ar.report_date, INTERVAL 1 DAY)
              END
              AND COALESCE(bcbd.breakfast, 0) = 1
              AND (COALESCE(bcbd.amount, 0) > 0 OR COALESCE(bcbd.is_extra_charge, 0) = 1)
        ) AS children,
        (
            SELECT COUNT(DISTINCT bc.id)
            FROM booking_children bc
            INNER JOIN booking_child_breakfast_details bcbd ON bcbd.booking_child_id = bc.id
            WHERE bc.booking_room_id = ar.booking_room_id
              AND bc.child_status <> 3
              AND bcbd.service_date = CASE
                  WHEN ar.is_day_use = 1 THEN ar.report_date
                  ELSE DATE_SUB(ar.report_date, INTERVAL 1 DAY)
              END
              AND COALESCE(bcbd.breakfast, 0) = 1
              AND COALESCE(bcbd.amount, 0) = 0
              AND COALESCE(bcbd.is_extra_charge, 0) = 0
        ) AS children_nk,
        (
            SELECT COUNT(DISTINCT bc.id)
            FROM booking_children bc
            INNER JOIN booking_child_breakfast_details bcbd ON bcbd.booking_child_id = bc.id
            WHERE bc.booking_room_id = ar.booking_room_id
              AND bc.child_status <> 3
              AND bcbd.service_date = CASE
                  WHEN ar.is_day_use = 1 THEN ar.report_date
                  ELSE DATE_SUB(ar.report_date, INTERVAL 1 DAY)
              END
              AND COALESCE(bcbd.breakfast, 0) = 0
        ) AS children_no_bf,
        0 AS total_pax,
        COALESCE(
            (SELECT GROUP_CONCAT(CONCAT('* ', COALESCE(sb.DescriptionServive, ''), ' - ', COALESCE(sb.Quantity, 1)) SEPARATOR '\n')
             FROM service_bills sb
             WHERE sb.RentalRoomId1 = ar.booking_room_id
               AND DATE(sb.Date) = ar.report_date
               AND COALESCE(sb.Edit, 0) = 0
               AND sb.status = 1
               AND (
                   UPPER(TRIM(COALESCE(sb.ServiceId, ''))) = 'BF'
                   OR (v_bf_child_svc <> '' AND UPPER(TRIM(COALESCE(sb.ServiceId, ''))) = v_bf_child_svc)
                   OR (v_bf_report_svcs <> '' AND FIND_IN_SET(UPPER(TRIM(COALESCE(sb.ServiceId, ''))), v_bf_report_svcs) > 0)
               )),
            ''
        ) AS extra_bf_desc,
        COALESCE(ar.note, ar.booking_note, '') AS note,
        CASE
            WHEN ar.breakfast = 1 THEN 1
            WHEN (SELECT COUNT(*) FROM booking_room_services brs
                  WHERE brs.booking_room_id = ar.booking_room_id
                    AND brs.deleted_at IS NULL
                    AND DATE(brs.service_date) = DATE_SUB(ar.report_date, INTERVAL 1 DAY)
                    AND (
                        UPPER(TRIM(COALESCE(brs.service_code, ''))) = 'BF'
                        OR (v_bf_child_svc <> '' AND UPPER(TRIM(COALESCE(brs.service_code, ''))) = v_bf_child_svc)
                        OR (v_bf_report_svcs <> '' AND FIND_IN_SET(UPPER(TRIM(COALESCE(brs.service_code, ''))), v_bf_report_svcs) > 0)
                    )) > 0 THEN 1
            WHEN (SELECT COUNT(*) FROM booking_children bc
                  INNER JOIN booking_child_breakfast_details bcbd ON bcbd.booking_child_id = bc.id
                  WHERE bc.booking_room_id = ar.booking_room_id
                    AND bc.child_status <> 3
                    AND bcbd.service_date = CASE
                        WHEN ar.is_day_use = 1 THEN ar.report_date
                        ELSE DATE_SUB(ar.report_date, INTERVAL 1 DAY)
                    END
                    AND COALESCE(bcbd.breakfast, 0) = 1) > 0 THEN 1
            ELSE 0
        END AS is_breakfast,
        '' AS detail_room
    FROM tmp_active_rooms ar
    LEFT JOIN hotel_settings hs ON hs.id = (SELECT MIN(id) FROM hotel_settings)
    WHERE (p_user IS NULL OR p_user = '' OR ar.created_by = p_user);

    -- Calculate total_pax and detail_room
    UPDATE tmp_room_summary
    SET total_pax = adults + children + children_nk,
        detail_room = CONCAT(
            IF(room_number != '' AND room_number IS NOT NULL, CONCAT('Phòng ', room_number, ' - '), 'Phòng - '),
            'BK ', booking_id,
            IF(company_name != '' AND booking_name != '', CONCAT(' - ', company_name, '/ ', booking_name),
               IF(company_name != '', CONCAT(' - ', company_name),
                  IF(booking_name != '', CONCAT(' - ', booking_name), ''))),
            ' - Người lớn: ', adults,
            ' - Trẻ em: ', children,
            ' - Trẻ em MP: ', children_nk,
            ' - Trẻ em KAS: ', children_no_bf
        );

    -- Filter by p_show_type (1: Có ăn sáng, 2: Không ăn sáng, 0: Tất cả)
    IF p_show_type = 1 THEN
        DELETE FROM tmp_room_summary WHERE is_breakfast <> 1;
    ELSEIF p_show_type = 2 THEN
        DELETE FROM tmp_room_summary WHERE is_breakfast <> 0;
    END IF;

    DROP TEMPORARY TABLE IF EXISTS tmp_guest_details;
    CREATE TEMPORARY TABLE tmp_guest_details (
        report_date DATE,
        booking_room_id VARCHAR(50),
        booking_id BIGINT,
        booking_name VARCHAR(255),
        room_number VARCHAR(20),
        guest_name VARCHAR(255),
        nationality VARCHAR(100),
        arrival_date DATE,
        departure_date DATE,
        room_guest_name VARCHAR(255),
        room_nationality VARCHAR(100),
        room_arrival_date DATE,
        room_departure_date DATE,
        note TEXT,
        room_type_name VARCHAR(50),
        detail_room TEXT,
        adults INT,
        children INT,
        children_nk INT,
        children_no_bf INT,
        total_pax INT,
        is_child TINYINT,
        sort_order_in_room INT,
        INDEX idx_eb2_gd_room_date (report_date, booking_room_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    -- Adult guests (excluding cancelled, already checked out before report_date, and guests arriving after cutoff on report_date)
    INSERT INTO tmp_guest_details
    SELECT
        s.report_date,
        s.booking_room_id,
        s.booking_id,
        s.booking_name,
        s.room_number,
        TRIM(CONCAT_WS(' ', NULLIF(g.title, ''), g.full_name)) AS guest_name,
        UPPER(COALESCE(NULLIF(n.asm_name, ''), NULLIF(n.nationality_name_en, ''), NULLIF(n.nationality_name, ''), NULLIF(g.nationality_code, ''), 'VIỆT NAM')) AS nationality,
        COALESCE(brg.actual_arrival_date, s.arrival_date) AS arrival_date,
        COALESCE(brg.actual_checkout_date, s.departure_date) AS departure_date,
        COALESCE(NULLIF(s.guest_name, ''), s.booking_name, 'Khách chính') AS room_guest_name,
        COALESCE(NULLIF(s.nationality, ''), 'VIỆT NAM') AS room_nationality,
        s.arrival_date AS room_arrival_date,
        s.departure_date AS room_departure_date,
        COALESCE(NULLIF(g.note, ''), s.note) AS note,
        s.room_type_name,
        s.detail_room,
        s.adults,
        s.children,
        s.children_nk,
        s.children_no_bf,
        s.total_pax,
        0 AS is_child,
        IF(brg.is_primary = 1, 0, 1) AS sort_order_in_room
    FROM tmp_room_summary s
    INNER JOIN booking_room_guests brg
        ON brg.booking_room_id = s.booking_room_id
       AND brg.status <> 3
       AND (brg.status <> 2 OR brg.actual_checkout_date IS NULL OR DATE(brg.actual_checkout_date) >= s.report_date)
       AND (
           DATE(COALESCE(brg.actual_arrival_date, s.arrival_date)) < s.report_date
           OR (
               DATE(COALESCE(brg.actual_arrival_date, s.arrival_date)) = s.report_date
               AND s.arrival_time IS NOT NULL
               AND s.arrival_time <= v_cutoff_time
           )
       )
    INNER JOIN guests g ON g.id = brg.guest_id
    LEFT JOIN nationalities n ON n.id = (
        SELECT candidate.id
        FROM nationalities candidate
        WHERE candidate.asm_code = g.nationality_code
           OR candidate.nationality_id = g.nationality_code
           OR candidate.nationality_id2 = g.nationality_code
           OR candidate.nationality_code = g.nationality_code
        ORDER BY (candidate.nationality_code = g.nationality_code) DESC, candidate.id
        LIMIT 1
    );

    -- Separate key table avoids MySQL 8 Error 1137 (reopening tmp_guest_details in INSERT ... SELECT)
    DROP TEMPORARY TABLE IF EXISTS tmp_guest_detail_keys;
    CREATE TEMPORARY TABLE tmp_guest_detail_keys (
        report_date DATE NOT NULL,
        booking_room_id VARCHAR(50) NOT NULL,
        PRIMARY KEY (report_date, booking_room_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    INSERT IGNORE INTO tmp_guest_detail_keys (report_date, booking_room_id)
    SELECT report_date, booking_room_id
    FROM tmp_guest_details;

    -- If room has no active guests in booking_room_guests, add fallback main guest
    INSERT INTO tmp_guest_details
    SELECT
        s.report_date,
        s.booking_room_id,
        s.booking_id,
        s.booking_name,
        s.room_number,
        COALESCE(NULLIF(s.guest_name, ''), s.booking_name, 'Khách chính') AS guest_name,
        COALESCE(NULLIF(s.nationality, ''), 'VIỆT NAM') AS nationality,
        s.arrival_date,
        s.departure_date,
        COALESCE(NULLIF(s.guest_name, ''), s.booking_name, 'Khách chính') AS room_guest_name,
        COALESCE(NULLIF(s.nationality, ''), 'VIỆT NAM') AS room_nationality,
        s.arrival_date AS room_arrival_date,
        s.departure_date AS room_departure_date,
        s.note,
        s.room_type_name,
        s.detail_room,
        s.adults,
        s.children,
        s.children_nk,
        s.children_no_bf,
        s.total_pax,
        0 AS is_child,
        0 AS sort_order_in_room
    FROM tmp_room_summary s
    LEFT JOIN tmp_guest_detail_keys k
        ON k.report_date = s.report_date
       AND k.booking_room_id = s.booking_room_id
    WHERE k.booking_room_id IS NULL;

    -- Children rows
    INSERT INTO tmp_guest_details
    SELECT
        s.report_date,
        s.booking_room_id,
        s.booking_id,
        s.booking_name,
        s.room_number,
        CONCAT('Chd. ', COALESCE(NULLIF(bc.full_name, ''), CONCAT('Child ', bc.id))) AS guest_name,
        COALESCE(NULLIF(s.nationality, ''), 'VIỆT NAM') AS nationality,
        s.arrival_date,
        s.departure_date,
        COALESCE(NULLIF(s.guest_name, ''), s.booking_name, 'Khách chính') AS room_guest_name,
        COALESCE(NULLIF(s.nationality, ''), 'VIỆT NAM') AS room_nationality,
        s.arrival_date AS room_arrival_date,
        s.departure_date AS room_departure_date,
        COALESCE(bc.note, '') AS note,
        s.room_type_name,
        s.detail_room,
        s.adults,
        s.children,
        s.children_nk,
        s.children_no_bf,
        s.total_pax,
        1 AS is_child,
        100 AS sort_order_in_room
    FROM tmp_room_summary s
    INNER JOIN booking_children bc ON bc.booking_room_id = s.booking_room_id AND bc.child_status <> 3;

    -- Return detail result; count room-level totals only once per (report_date, booking_room_id)
    WITH ranked_details AS (
        SELECT
            d.*,
            ROW_NUMBER() OVER (
                PARTITION BY d.report_date, d.booking_room_id
                ORDER BY d.sort_order_in_room ASC, d.is_child ASC, d.guest_name ASC
            ) AS room_row_num
        FROM tmp_guest_details d
    )
    SELECT
        ROW_NUMBER() OVER (
            ORDER BY
                r.report_date ASC,
                r.room_type_name ASC,
                CASE WHEN p_group_by_booking = 1 THEN r.booking_id END ASC,
                CASE WHEN p_sort_type = 'DESC' AND p_sort_by = 'Room' THEN CAST(r.room_number AS UNSIGNED) END DESC,
                CASE WHEN p_sort_type = 'DESC' AND p_sort_by = 'Room' THEN r.room_number END DESC,
                CASE WHEN p_sort_type <> 'DESC' AND p_sort_by = 'Room' THEN CAST(r.room_number AS UNSIGNED) END ASC,
                CASE WHEN p_sort_type <> 'DESC' AND p_sort_by = 'Room' THEN r.room_number END ASC,
                CASE WHEN p_sort_type = 'DESC' AND p_sort_by = 'BookingId' THEN r.booking_id END DESC,
                CASE WHEN p_sort_type <> 'DESC' AND p_sort_by = 'BookingId' THEN r.booking_id END ASC,
                CASE WHEN p_sort_type = 'DESC' AND p_sort_by = 'GuestName' THEN r.room_guest_name END DESC,
                CASE WHEN p_sort_type <> 'DESC' AND p_sort_by = 'GuestName' THEN r.room_guest_name END ASC,
                CASE WHEN p_sort_type = 'DESC' AND p_sort_by = 'ArrivalDate' THEN r.room_arrival_date END DESC,
                CASE WHEN p_sort_type <> 'DESC' AND p_sort_by = 'ArrivalDate' THEN r.room_arrival_date END ASC,
                CASE WHEN p_sort_type = 'DESC' AND p_sort_by = 'DepartureDate' THEN r.room_departure_date END DESC,
                CASE WHEN p_sort_type <> 'DESC' AND p_sort_by = 'DepartureDate' THEN r.room_departure_date END ASC,
                CASE WHEN p_sort_type = 'DESC' AND p_sort_by = 'Nationality' THEN r.room_nationality END DESC,
                CASE WHEN p_sort_type <> 'DESC' AND p_sort_by = 'Nationality' THEN r.room_nationality END ASC,
                r.booking_room_id ASC,
                r.sort_order_in_room ASC,
                r.is_child ASC,
                r.guest_name ASC
        ) AS STT,
        DATE_FORMAT(r.report_date, '%d/%m/%Y') AS DateGroup,
        r.report_date AS Date,
        r.room_number AS Room,
        r.guest_name AS GuestName,
        r.nationality AS Nationality,
        DATE_FORMAT(r.arrival_date, '%d/%m/%Y') AS ArrivalDate,
        DATE_FORMAT(r.departure_date, '%d/%m/%Y') AS DepartureDate,
        r.note AS Note,
        r.room_type_name AS RoomType,
        r.detail_room AS DetailRoom,
        r.booking_id AS BookingId,
        r.booking_name AS BookingName,
        r.adults AS Adults,
        r.children AS Children,
        r.children_nk AS ChildrenNK,
        r.children_no_bf AS ChildrenNoBreakfast,
        r.total_pax AS TotalPax,
        SUM(CASE WHEN r.room_row_num = 1 THEN r.adults ELSE 0 END) OVER () AS ReportTotalAdults,
        SUM(CASE WHEN r.room_row_num = 1 THEN r.children ELSE 0 END) OVER () AS ReportTotalChildren,
        SUM(CASE WHEN r.room_row_num = 1 THEN r.children_nk ELSE 0 END) OVER () AS ReportTotalChildrenNK,
        SUM(CASE WHEN r.room_row_num = 1 THEN r.total_pax ELSE 0 END) OVER () AS ReportTotalPax
    FROM ranked_details r
    ORDER BY
        r.report_date ASC,
        r.room_type_name ASC,
        CASE WHEN p_group_by_booking = 1 THEN r.booking_id END ASC,
        CASE WHEN p_sort_type = 'DESC' AND p_sort_by = 'Room' THEN CAST(r.room_number AS UNSIGNED) END DESC,
        CASE WHEN p_sort_type = 'DESC' AND p_sort_by = 'Room' THEN r.room_number END DESC,
        CASE WHEN p_sort_type <> 'DESC' AND p_sort_by = 'Room' THEN CAST(r.room_number AS UNSIGNED) END ASC,
        CASE WHEN p_sort_type <> 'DESC' AND p_sort_by = 'Room' THEN r.room_number END ASC,
        CASE WHEN p_sort_type = 'DESC' AND p_sort_by = 'BookingId' THEN r.booking_id END DESC,
        CASE WHEN p_sort_type <> 'DESC' AND p_sort_by = 'BookingId' THEN r.booking_id END ASC,
        CASE WHEN p_sort_type = 'DESC' AND p_sort_by = 'GuestName' THEN r.room_guest_name END DESC,
        CASE WHEN p_sort_type <> 'DESC' AND p_sort_by = 'GuestName' THEN r.room_guest_name END ASC,
        CASE WHEN p_sort_type = 'DESC' AND p_sort_by = 'ArrivalDate' THEN r.room_arrival_date END DESC,
        CASE WHEN p_sort_type <> 'DESC' AND p_sort_by = 'ArrivalDate' THEN r.room_arrival_date END ASC,
        CASE WHEN p_sort_type = 'DESC' AND p_sort_by = 'DepartureDate' THEN r.room_departure_date END DESC,
        CASE WHEN p_sort_type <> 'DESC' AND p_sort_by = 'DepartureDate' THEN r.room_departure_date END ASC,
        CASE WHEN p_sort_type = 'DESC' AND p_sort_by = 'Nationality' THEN r.room_nationality END DESC,
        CASE WHEN p_sort_type <> 'DESC' AND p_sort_by = 'Nationality' THEN r.room_nationality END ASC,
        r.booking_room_id ASC,
        r.sort_order_in_room ASC,
        r.is_child ASC,
        r.guest_name ASC;

    DROP TEMPORARY TABLE IF EXISTS tmp_guest_detail_keys;
    DROP TEMPORARY TABLE IF EXISTS tmp_guest_details;
    DROP TEMPORARY TABLE IF EXISTS tmp_room_summary;
    DROP TEMPORARY TABLE IF EXISTS tmp_active_rooms;
    DROP TEMPORARY TABLE IF EXISTS tmp_dates;
END
SQL;
    }

    private function roomForecastSql(): string
    {
        return <<<'SQL'
CREATE PROCEDURE `rpt_room_forecast`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_user VARCHAR(50),
    IN p_branch VARCHAR(20),
    IN p_room_type VARCHAR(20),
    IN p_revenue_detail TINYINT,
    IN p_include_breakfast TINYINT,
    IN p_area VARCHAR(100)
)
    READS SQL DATA
BEGIN
    DECLARE v_from DATE;
    DECLARE v_to DATE;
    DECLARE v_swap DATE;
    DECLARE v_op_date DATE DEFAULT NULL;
    DECLARE v_system_date DATE DEFAULT NULL;
    DECLARE v_total_rooms INT DEFAULT 0;
    DECLARE v_cfg_bf_adult DECIMAL(15,2) DEFAULT NULL;
    DECLARE v_cfg_bf_child DECIMAL(15,2) DEFAULT NULL;
    DECLARE v_breakfast_adult_rate DECIMAL(15,2) DEFAULT 0;
    DECLARE v_breakfast_child_rate DECIMAL(15,2) DEFAULT 0;
    DECLARE v_avg_rate_inc_other TINYINT DEFAULT 0;
    DECLARE v_is_room_night_day_use TINYINT DEFAULT 0;
    DECLARE v_include_day_use_in_rev TINYINT DEFAULT 1;
    DECLARE v_ooo_cutoff TIME DEFAULT '23:59:00';
    DECLARE v_revenue_codes TEXT DEFAULT 'RM,EB,ER,LO,TB,DN,GN,HN,HT,LH,MR,MS,NB,TO,WS,EI';
    DECLARE v_er_codes TEXT DEFAULT 'ER,LO,TB,DN,GN,HN,HT,LH,MR,MS,NB,TO,WS,EI';
    DECLARE v_rm_in_revenue TINYINT DEFAULT 1;
    DECLARE v_eb_in_revenue TINYINT DEFAULT 1;

    SET v_from = COALESCE(p_from_date, CURRENT_DATE());
    SET v_to = COALESCE(p_to_date, v_from);
    IF v_to < v_from THEN
        SET v_swap = v_from;
        SET v_from = v_to;
        SET v_to = v_swap;
    END IF;
    SET p_include_breakfast = COALESCE(p_include_breakfast, 1);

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

    IF v_op_date IS NOT NULL AND v_from < v_op_date THEN
        SET v_from = v_op_date;
        IF v_to < v_from THEN
            SET v_to = v_from;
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
        (SELECT DATE(sdr.system_date) FROM system_date_rolls AS sdr ORDER BY sdr.id DESC LIMIT 1),
        CURRENT_DATE()
    ) INTO v_system_date
    FROM hotel_configs;

    SELECT
        COALESCE(MAX(CASE
            WHEN LOWER(name) = 'averageroomrateincludedothersroomrevenue'
             AND LOWER(TRIM(COALESCE(value, ''))) IN ('1', 'true', 'yes')
            THEN 1 ELSE 0
        END), 0),
        COALESCE(MAX(CASE
            WHEN LOWER(name) = 'isroomnightroomdayuse'
             AND LOWER(TRIM(COALESCE(value, ''))) IN ('1', 'true', 'yes')
            THEN 1 ELSE 0
        END), 0),
        COALESCE(MAX(CASE
            WHEN LOWER(name) = 'includedayuseinroomrevenue'
             AND NULLIF(TRIM(COALESCE(value, '')), '') IS NOT NULL
            THEN CASE WHEN LOWER(TRIM(value)) IN ('1', 'true', 'yes') THEN 1 ELSE 0 END
            ELSE NULL
        END), 1),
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
        END), CAST('23:59:00' AS TIME)),
        -- Thông số Revenue: các mã dịch vụ tính vào doanh thu phòng; RevenueER: các mã là doanh thu phòng khác (không phải RM).
        COALESCE(NULLIF(MAX(CASE WHEN LOWER(name) = 'revenue' THEN REPLACE(UPPER(TRIM(value)), ' ', '') END), ''), v_revenue_codes),
        COALESCE(NULLIF(MAX(CASE WHEN LOWER(name) = 'revenueer' THEN REPLACE(UPPER(TRIM(value)), ' ', '') END), ''), v_er_codes),
        -- D6 (func_075:67): '0' is a valid configured rate (e.g. Army BreakfastRateLon = '0'); only fall back when absent/empty.
        MAX(CASE
            WHEN LOWER(name) = 'breakfastratelon'
             AND REPLACE(TRIM(COALESCE(value, '')), ',', '') REGEXP '^[0-9]+(\\.[0-9]+)?$'
                THEN CAST(REPLACE(TRIM(value), ',', '') AS DECIMAL(15,2))
            ELSE NULL
        END),
        MAX(CASE
            WHEN LOWER(name) = 'breakfastratechild'
             AND REPLACE(TRIM(COALESCE(value, '')), ',', '') REGEXP '^[0-9]+(\\.[0-9]+)?$'
                THEN CAST(REPLACE(TRIM(value), ',', '') AS DECIMAL(15,2))
            ELSE NULL
        END)
      INTO v_avg_rate_inc_other,
           v_is_room_night_day_use,
           v_include_day_use_in_rev,
           v_ooo_cutoff,
           v_revenue_codes,
           v_er_codes,
           v_cfg_bf_adult,
           v_cfg_bf_child
      FROM hotel_configs;

    SET v_rm_in_revenue = IF(FIND_IN_SET('RM', v_revenue_codes) > 0, 1, 0);
    SET v_eb_in_revenue = IF(FIND_IN_SET('EB', v_revenue_codes) > 0, 1, 0);

    SET v_breakfast_adult_rate = COALESCE(
        v_cfg_bf_adult,
        (SELECT hs.breakfast_adult_rate FROM hotel_settings hs ORDER BY hs.id LIMIT 1),
        0
    );
    SET v_breakfast_child_rate = COALESCE(
        v_cfg_bf_child,
        (SELECT hs.breakfast_child_rate FROM hotel_settings hs ORDER BY hs.id LIMIT 1),
        0
    );

    -- room_classes.legacy_is_day_use = 0 marks non-sellable legacy room types (e.g. Navy NOTUSE/NB1: 88 -> 87, matching SP1322.RoomNumber & func_058); NULL stays sellable (hkt1..4).
    SELECT COUNT(*)
      INTO v_total_rooms
    FROM rooms r
    LEFT JOIN room_classes rc0 ON rc0.id = r.room_class_id
    WHERE COALESCE(r.is_internal, 0) = 0
      AND COALESCE(r.room_number, '') NOT LIKE '0%'
      AND COALESCE(rc0.legacy_is_day_use, 1) = 1
      AND (COALESCE(p_area, '') = '' OR r.area = p_area)
      AND (
          COALESCE(p_room_type, '') = ''
          OR CAST(r.room_class_id AS CHAR) = p_room_type
          OR rc0.code = p_room_type
      );

    -- Pre-aggregate room_night_bills per bill_id so a bill with >1 row never multiplies sb.Amount
    DROP TEMPORARY TABLE IF EXISTS tmp_rf_rnb;
    CREATE TEMPORARY TABLE tmp_rf_rnb (
        bill_id BIGINT UNSIGNED NOT NULL,
        rnb_date DATE NULL,
        is_room_night TINYINT NOT NULL DEFAULT 0,
        breakfast_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
        rm_rate DECIMAL(15,2) NULL,
        rate_code VARCHAR(50) NULL,
        PRIMARY KEY (bill_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    INSERT INTO tmp_rf_rnb (bill_id, rnb_date, is_room_night, breakfast_amount, rm_rate, rate_code)
    SELECT
        rnb0.bill_id,
        MAX(rnb0.date) AS rnb_date,
        MAX(COALESCE(rnb0.is_room_night, 0)) AS is_room_night,
        SUM(COALESCE(rnb0.breakfast_amount, 0)) AS breakfast_amount,
        SUM(rnb0.rate) AS rm_rate,
        MAX(NULLIF(TRIM(rnb0.rate_code), '')) AS rate_code
    FROM room_night_bills rnb0
    WHERE rnb0.date IS NULL
       OR rnb0.date BETWEEN DATE_SUB(v_from, INTERVAL 7 DAY) AND DATE_ADD(v_to, INTERVAL 7 DAY)
    GROUP BY rnb0.bill_id;

    DROP TEMPORARY TABLE IF EXISTS tmp_rf_posted_room;
    CREATE TEMPORARY TABLE tmp_rf_posted_room (
        room_id VARCHAR(50) NOT NULL,
        svc_date DATE NOT NULL,
        has_rm TINYINT NOT NULL DEFAULT 0,
        has_rm_night TINYINT NOT NULL DEFAULT 0,
        rm_night_rate DECIMAL(15,2) NULL,
        rm_rate_code VARCHAR(50) NULL,
        has_free_payment TINYINT NOT NULL DEFAULT 0,
        has_eb TINYINT NOT NULL DEFAULT 0,
        has_er TINYINT NOT NULL DEFAULT 0,
        has_oth TINYINT NOT NULL DEFAULT 0,
        PRIMARY KEY (room_id, svc_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    -- RC-3: origin room RentalRoomId1 FIRST (matches func_054:84 isnull(pt.Ma, pt2.Ma))
    -- has_rm matches any valid RM bill (incl. day-use with is_room_night = 0) to prevent double-counting
    -- has_rm_night strictly requires room_night_bills.is_room_night = 1 for OccRooms
    -- has_er / has_oth prevent double-counting ER / OthRev already posted today with tmp_rf_brs
    INSERT INTO tmp_rf_posted_room (room_id, svc_date, has_rm, has_rm_night, rm_night_rate, rm_rate_code, has_free_payment, has_eb, has_er, has_oth)
    SELECT
        COALESCE(NULLIF(TRIM(sb0.RentalRoomId1), ''), NULLIF(TRIM(sb0.RentalRoomId2), '')) AS room_id,
        DATE(COALESCE(rnb0.rnb_date, sb0.Date)) AS svc_date,
        MAX(CASE WHEN UPPER(TRIM(sb0.ServiceId)) = 'RM' THEN 1 ELSE 0 END) AS has_rm,
        MAX(CASE WHEN UPPER(TRIM(sb0.ServiceId)) = 'RM' AND COALESCE(rnb0.is_room_night, 0) = 1 THEN 1 ELSE 0 END) AS has_rm_night,
        SUM(CASE WHEN UPPER(TRIM(sb0.ServiceId)) = 'RM' AND COALESCE(rnb0.is_room_night, 0) = 1 THEN COALESCE(rnb0.rm_rate, sb0.Amount, 0) ELSE 0 END) AS rm_night_rate,
        MAX(CASE WHEN UPPER(TRIM(sb0.ServiceId)) = 'RM' AND COALESCE(rnb0.is_room_night, 0) = 1 THEN NULLIF(TRIM(rnb0.rate_code), '') ELSE NULL END) AS rm_rate_code,
        MAX(CASE WHEN UPPER(TRIM(sb0.ServiceId)) = 'RM' AND COALESCE(rnb0.is_room_night, 0) = 1
                  AND (UPPER(COALESCE(p0.payment_method_id, '')) = 'CL' OR COALESCE(pm0.is_free, 0) = 1)
                 THEN 1 ELSE 0 END) AS has_free_payment,
        MAX(CASE WHEN UPPER(TRIM(sb0.ServiceId)) = 'EB' THEN 1 ELSE 0 END) AS has_eb,
        MAX(CASE WHEN FIND_IN_SET(UPPER(TRIM(sb0.ServiceId)), v_er_codes) > 0 THEN 1 ELSE 0 END) AS has_er,
        MAX(CASE WHEN UPPER(TRIM(sb0.ServiceId)) NOT IN ('RM', 'EB')
                  AND FIND_IN_SET(UPPER(TRIM(sb0.ServiceId)), v_revenue_codes) > 0
                 THEN 1 ELSE 0 END) AS has_oth
    FROM service_bills sb0
    LEFT JOIN tmp_rf_rnb rnb0 ON rnb0.bill_id = sb0.Ma
    LEFT JOIN payments p0 ON p0.id = sb0.PaymentId
    LEFT JOIN payment_methods pm0 ON pm0.code = p0.payment_method_id
    WHERE COALESCE(sb0.Edit, 0) = 0
      AND COALESCE(sb0.Status, 1) <> 3
      AND (
          UPPER(TRIM(sb0.ServiceId)) IN ('RM', 'EB')
          OR FIND_IN_SET(UPPER(TRIM(sb0.ServiceId)), v_er_codes) > 0
          OR FIND_IN_SET(UPPER(TRIM(sb0.ServiceId)), v_revenue_codes) > 0
      )
      AND sb0.Date >= DATE_SUB(v_from, INTERVAL 7 DAY)
      AND sb0.Date < DATE_ADD(v_to, INTERVAL 8 DAY)
      AND DATE(COALESCE(rnb0.rnb_date, sb0.Date)) BETWEEN v_from AND v_to
      AND COALESCE(NULLIF(TRIM(sb0.RentalRoomId1), ''), NULLIF(TRIM(sb0.RentalRoomId2), '')) IS NOT NULL
    GROUP BY room_id, svc_date;

    DROP TEMPORARY TABLE IF EXISTS tmp_rf_posted_room_rm;
    CREATE TEMPORARY TABLE tmp_rf_posted_room_rm (
        room_id VARCHAR(50) NOT NULL,
        svc_date DATE NOT NULL,
        PRIMARY KEY (room_id, svc_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    INSERT INTO tmp_rf_posted_room_rm (room_id, svc_date)
    SELECT room_id, svc_date FROM tmp_rf_posted_room WHERE has_rm_night = 1;

    DROP TEMPORARY TABLE IF EXISTS tmp_rf_brs;
    CREATE TEMPORARY TABLE tmp_rf_brs (
        booking_room_id VARCHAR(50) NOT NULL,
        svc_date DATE NOT NULL,
        rm_amt DECIMAL(15,2) NULL,
        eb_amt DECIMAL(15,2) NULL,
        er_amt DECIMAL(15,2) NOT NULL DEFAULT 0,
        oth_amt DECIMAL(15,2) NOT NULL DEFAULT 0,
        PRIMARY KEY (booking_room_id, svc_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    INSERT INTO tmp_rf_brs (booking_room_id, svc_date, rm_amt, eb_amt, er_amt, oth_amt)
    SELECT
        brs.booking_room_id,
        DATE(brs.service_date) AS svc_date,
        SUM(CASE WHEN UPPER(TRIM(brs.service_code)) = 'RM' AND brs.service_bill_id IS NULL AND brs.posted_at IS NULL THEN brs.total_amount ELSE NULL END) AS rm_amt,
        SUM(CASE WHEN UPPER(TRIM(brs.service_code)) = 'EB' AND brs.service_bill_id IS NULL AND brs.posted_at IS NULL THEN brs.total_amount ELSE NULL END) AS eb_amt,
        COALESCE(SUM(CASE WHEN FIND_IN_SET(UPPER(TRIM(brs.service_code)), v_er_codes) > 0 AND brs.service_bill_id IS NULL AND brs.posted_at IS NULL THEN brs.total_amount ELSE 0 END), 0) AS er_amt,
        COALESCE(SUM(CASE WHEN UPPER(TRIM(brs.service_code)) NOT IN ('RM', 'EB') AND FIND_IN_SET(UPPER(TRIM(brs.service_code)), v_revenue_codes) > 0 AND brs.service_bill_id IS NULL AND brs.posted_at IS NULL THEN brs.total_amount ELSE 0 END), 0) AS oth_amt
    FROM booking_room_services brs
    WHERE brs.deleted_at IS NULL
      AND brs.service_date >= v_from
      AND brs.service_date < DATE_ADD(v_to, INTERVAL 1 DAY)
    GROUP BY brs.booking_room_id, DATE(brs.service_date);

    -- Unposted child breakfast lookup (func_075:157): populated only when BF=0 and range includes >= v_system_date
    DROP TEMPORARY TABLE IF EXISTS tmp_rf_child_rooms;
    CREATE TEMPORARY TABLE tmp_rf_child_rooms (
        booking_room_id VARCHAR(50) NOT NULL,
        PRIMARY KEY (booking_room_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    DROP TEMPORARY TABLE IF EXISTS tmp_rf_child_bf;
    CREATE TEMPORARY TABLE tmp_rf_child_bf (
        booking_room_id VARCHAR(50) NOT NULL,
        svc_date DATE NOT NULL,
        bf_amt DECIMAL(15,2) NOT NULL DEFAULT 0,
        PRIMARY KEY (booking_room_id, svc_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    DROP TEMPORARY TABLE IF EXISTS tmp_rf_late_next;
    CREATE TEMPORARY TABLE tmp_rf_late_next (
        booking_room_id VARCHAR(50) NOT NULL,
        svc_date DATE NOT NULL,
        PRIMARY KEY (booking_room_id, svc_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    DROP TEMPORARY TABLE IF EXISTS tmp_rf_bf_adults;
    CREATE TEMPORARY TABLE tmp_rf_bf_adults (
        booking_room_id VARCHAR(50) NOT NULL,
        svc_date DATE NOT NULL,
        guest_cnt INT NOT NULL DEFAULT 0,
        PRIMARY KEY (booking_room_id, svc_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    IF p_include_breakfast = 0 AND v_to >= v_system_date THEN
        INSERT IGNORE INTO tmp_rf_late_next (booking_room_id, svc_date)
        SELECT lc_bf.booking_room_id, DATE_SUB(DATE(lc_bf.actual_arrival_date), INTERVAL 1 DAY)
        FROM late_checkins lc_bf
        WHERE lc_bf.booking_room_id IS NOT NULL
          AND DATE(lc_bf.actual_arrival_date) BETWEEN DATE_ADD(GREATEST(v_from, v_system_date), INTERVAL 1 DAY) AND DATE_ADD(v_to, INTERVAL 1 DAY);

        INSERT INTO tmp_rf_bf_adults (booking_room_id, svc_date, guest_cnt)
        WITH RECURSIVE bf_cal AS (
            SELECT GREATEST(v_from, v_system_date) AS dt
            UNION ALL
            SELECT dt + INTERVAL 1 DAY FROM bf_cal WHERE dt < v_to
        )
        SELECT brg_bf.booking_room_id, bc0.dt, COUNT(brg_bf.id)
        FROM bf_cal bc0
        INNER JOIN booking_rooms br0
            ON br0.deleted_at IS NULL
           AND br0.status IN (0, 1, 2, 100)
           AND bc0.dt >= DATE(br0.arrival_date)
           AND bc0.dt < DATE(COALESCE(br0.CheckoutDate, DATE_ADD(br0.arrival_date, INTERVAL COALESCE(br0.ActutalNumOfDays, 0) DAY), br0.departure_date))
        INNER JOIN booking_room_guests brg_bf
            ON brg_bf.booking_room_id = br0.id
           AND brg_bf.status <> 3
           AND bc0.dt >= DATE(COALESCE(brg_bf.actual_arrival_date, br0.arrival_date))
           AND bc0.dt < DATE(COALESCE(brg_bf.actual_checkout_date, COALESCE(br0.CheckoutDate, DATE_ADD(br0.arrival_date, INTERVAL COALESCE(br0.ActutalNumOfDays, 0) DAY), br0.departure_date)))
        GROUP BY brg_bf.booking_room_id, bc0.dt;

        INSERT IGNORE INTO tmp_rf_child_rooms (booking_room_id)
        SELECT bc.booking_room_id
        FROM booking_children bc
        WHERE bc.child_status <> 3
          AND bc.booking_room_id IS NOT NULL;

        INSERT INTO tmp_rf_child_bf (booking_room_id, svc_date, bf_amt)
        SELECT
            bc.booking_room_id,
            bcbd.service_date AS svc_date,
            COALESCE(SUM(COALESCE(bcbd.amount, 0)), 0) AS bf_amt
        FROM booking_children bc
        INNER JOIN booking_child_breakfast_details bcbd ON bcbd.booking_child_id = bc.id
        WHERE bc.child_status <> 3
          AND COALESCE(bcbd.breakfast, 0) = 1
          AND COALESCE(bcbd.is_extra_charge, 0) = 0
          AND bcbd.service_date BETWEEN GREATEST(v_from, v_system_date) AND v_to
        GROUP BY bc.booking_room_id, bcbd.service_date;
    END IF;

    -- Multi-hop root arrival resolution with cycle protection (guards self-loops and multi-hop cycles)
    DROP TEMPORARY TABLE IF EXISTS tmp_rf_root_arrival;
    CREATE TEMPORARY TABLE tmp_rf_root_arrival (
        booking_room_id VARCHAR(50) NOT NULL,
        booking_id BIGINT UNSIGNED NOT NULL,
        root_arrival_date DATE NOT NULL,
        PRIMARY KEY (booking_room_id, booking_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    INSERT INTO tmp_rf_root_arrival (booking_room_id, booking_id, root_arrival_date)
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

    WITH RECURSIVE calendar AS (
        SELECT v_from AS dt
        UNION ALL
        SELECT dt + INTERVAL 1 DAY
        FROM calendar
        WHERE dt < v_to
    ), eligible_rooms AS (
        SELECT
            br.id,
            br.booking_id,
            COALESCE(br.status, 0) AS status,
            COALESCE(br.ActutalNumOfDays, 0) AS actual_num_of_days,
            DATE(br.arrival_date) AS arrival_date,
            DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)) AS departure_date,
            LEAST(
                DATE(br.arrival_date),
                COALESCE(ra.root_arrival_date, DATE(br.arrival_date))
            ) AS true_arrival_date,
            CASE
                WHEN br.move_room IS NOT NULL
                 AND br.move_room <> ''
                 AND br.move_room <> br.id
                 AND EXISTS (
                     SELECT 1
                     FROM booking_rooms nxt
                     WHERE nxt.id = br.move_room
                       AND nxt.booking_id = br.booking_id
                       AND nxt.deleted_at IS NULL
                       AND COALESCE(nxt.status, 0) IN (0, 1, 2)
                 )
                THEN 1
                ELSE 0
            END AS is_moved_away,
            COALESCE(br.is_day_use, 0) AS is_day_use,
            CASE
                WHEN DATE(br.arrival_date) = DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date))
                 AND COALESCE(br.status, 0) IN (0, 1, 2)
                 AND EXISTS (
                     SELECT 1
                     FROM tmp_rf_posted_room_rm pr0
                     WHERE pr0.room_id = br.id
                       AND pr0.svc_date = DATE(br.arrival_date)
                 )
                THEN 1
                ELSE 0
            END AS has_same_day_rm_night,
            br.rate,
            br.rate_code,
            br.breakfast,
            br.extra_bed_qty,
            br.extra_bed_rate,
            br.adults,
            br.children_qty,
            COALESCE(r.is_internal, 0) AS room_internal,
            COALESCE(r.room_number, '') AS room_number,
            b.breakfast_included AS booking_breakfast_included
        FROM booking_rooms br
        INNER JOIN bookings b ON b.id = br.booking_id
        LEFT JOIN tmp_rf_root_arrival ra
            ON ra.booking_room_id = br.id
           AND ra.booking_id = br.booking_id
        LEFT JOIN registration_statuses rs
            ON rs.booking_status_id = b.registration_status_id
        LEFT JOIN rooms r ON r.room_number = br.room_number
        WHERE br.deleted_at IS NULL
          AND b.deleted_at IS NULL
          AND b.status NOT IN (3, 4)
          AND COALESCE(rs.is_availability, 1) = 1
          AND COALESCE(br.status, 0) IN (0, 1, 2, 100)
          AND (COALESCE(p_user, '') = '' OR b.sales_person = p_user OR b.created_by = p_user)
          AND (
              COALESCE(p_room_type, '') = ''
              OR CAST(COALESCE(r.room_class_id, br.room_class_id) AS CHAR) = p_room_type
              OR EXISTS (
                  SELECT 1
                  FROM room_classes rc
                  WHERE rc.id = COALESCE(r.room_class_id, br.room_class_id)
                    AND rc.code = p_room_type
              )
          )
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
          AND (COALESCE(p_area, '') = '' OR r.area = p_area)
          AND GREATEST(
              DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)),
              DATE(br.arrival_date)
          ) >= v_from
          AND LEAST(
              DATE(br.arrival_date),
              COALESCE(ra.root_arrival_date, DATE(br.arrival_date))
          ) <= v_to
    ), posted_bills AS (
        SELECT
            DATE(COALESCE(rnb.rnb_date, sb.Date)) AS bill_date,
            -- sp_023:548, 576, 600 + func_075:197-235: posted BF is deducted from RM (and Revenue), not DayUse
            COALESCE(SUM(CASE
                WHEN UPPER(TRIM(sb.ServiceId)) = 'RM' AND COALESCE(br.is_day_use, 0) = 0
                THEN COALESCE(sb.Amount, 0)
                ELSE 0
            END), 0) - CASE
                WHEN p_include_breakfast = 0
                THEN COALESCE(SUM(CASE
                    WHEN UPPER(TRIM(sb.ServiceId)) = 'RM'
                    THEN COALESCE(NULLIF(rnb.breakfast_amount, 0), bfd.bf_amount, 0)
                    ELSE 0
                END), 0)
                ELSE 0
            END AS posted_rm,
            COALESCE(SUM(CASE
                WHEN UPPER(TRIM(sb.ServiceId)) = 'RM' AND COALESCE(br.is_day_use, 0) = 1
                THEN COALESCE(sb.Amount, 0)
                ELSE 0
            END), 0) AS posted_rmday,
            COALESCE(SUM(CASE
                WHEN UPPER(TRIM(sb.ServiceId)) = 'EB' THEN COALESCE(sb.Amount, 0)
                ELSE 0
            END), 0) AS posted_eb,
            COALESCE(SUM(CASE
                WHEN FIND_IN_SET(UPPER(TRIM(sb.ServiceId)), v_er_codes) > 0
                THEN COALESCE(sb.Amount, 0)
                ELSE 0
            END), 0) AS posted_er,
            COALESCE(SUM(CASE
                WHEN UPPER(TRIM(sb.ServiceId)) NOT IN ('RM', 'EB')
                 AND FIND_IN_SET(UPPER(TRIM(sb.ServiceId)), v_revenue_codes) > 0
                THEN COALESCE(sb.Amount, 0)
                ELSE 0
            END), 0) AS posted_oth
        FROM service_bills sb
        LEFT JOIN tmp_rf_rnb rnb ON rnb.bill_id = sb.Ma
        LEFT JOIN (
            SELECT d.BillServiceId, SUM(d.Amount) AS bf_amount
            FROM service_bill_details d
            WHERE UPPER(TRIM(d.ServiceId)) = 'BF'
            GROUP BY d.BillServiceId
        ) AS bfd ON bfd.BillServiceId = sb.Ma
        LEFT JOIN booking_rooms br ON br.id = COALESCE(NULLIF(TRIM(sb.RentalRoomId1), ''), NULLIF(TRIM(sb.RentalRoomId2), ''))
        LEFT JOIN bookings b ON b.id = COALESCE(br.booking_id, NULLIF(sb.RegisterID2, 0), NULLIF(sb.RegisterId1, 0))
        LEFT JOIN registration_statuses rs
            ON rs.booking_status_id = b.registration_status_id
        LEFT JOIN rooms r ON r.room_number = br.room_number
        WHERE COALESCE(sb.Edit, 0) = 0
          AND COALESCE(sb.Status, 1) <> 3
          AND DATE(COALESCE(rnb.rnb_date, sb.Date)) BETWEEN v_from AND v_to
          -- RC-5 (sp_023:563-597, 643-649): past posted bills (e.g. no-show charges) are NOT filtered by IsAvailability or b.status IN (3,4)
          AND (
              (DATE(COALESCE(rnb.rnb_date, sb.Date)) < v_system_date
                  AND (b.id IS NULL OR b.deleted_at IS NULL))
              OR (DATE(COALESCE(rnb.rnb_date, sb.Date)) >= v_system_date
                  AND (b.id IS NULL OR (b.deleted_at IS NULL AND b.status NOT IN (3, 4) AND COALESCE(rs.is_availability, 1) = 1)))
          )
          AND (
              COALESCE(p_user, '') = ''
              OR b.sales_person = p_user
              OR b.created_by = p_user
              OR COALESCE(NULLIF(sb.Username, ''), NULLIF(sb.CreatedUser, '')) = p_user
          )
          AND (
              COALESCE(p_room_type, '') = ''
              OR CAST(COALESCE(r.room_class_id, br.room_class_id) AS CHAR) = p_room_type
              OR EXISTS (
                  SELECT 1
                  FROM room_classes rc
                  WHERE rc.id = COALESCE(r.room_class_id, br.room_class_id)
                    AND rc.code = p_room_type
              )
          )
          AND (COALESCE(p_area, '') = '' OR r.area = p_area)
        GROUP BY DATE(COALESCE(rnb.rnb_date, sb.Date))
    ), daily_base AS (
        SELECT
            c.dt AS report_date,
            COUNT(DISTINCT CASE
                WHEN er.status IN (0, 1, 2) AND er.departure_date = c.dt THEN er.id
            END) AS DepRooms,
            COALESCE(SUM(CASE
                WHEN er.status IN (0, 1, 2) AND er.departure_date = c.dt
                THEN COALESCE(er.adults, 0) + COALESCE(er.children_qty, 0)
                ELSE 0
            END), 0) AS DepAdult,
            COUNT(DISTINCT CASE
                WHEN er.status IN (0, 1, 2) AND er.is_moved_away = 0 AND er.true_arrival_date = c.dt THEN er.id
            END) AS ArrRooms,
            COALESCE(SUM(CASE
                WHEN er.status IN (0, 1, 2) AND er.is_moved_away = 0 AND er.true_arrival_date = c.dt
                THEN COALESCE(er.adults, 0) + COALESCE(er.children_qty, 0)
                ELSE 0
            END), 0) AS ArrAdult,
            COUNT(DISTINCT CASE
                WHEN (er.status <> 100 OR (er.actual_num_of_days > 0 AND c.dt < DATE_ADD(er.arrival_date, INTERVAL er.actual_num_of_days DAY)))
                 AND (
                     (c.dt < v_system_date AND COALESCE(prs.has_rm_night, 0) = 1)
                     OR (
                         c.dt >= v_system_date
                         AND (
                             (c.dt >= er.arrival_date AND c.dt < er.departure_date)
                             OR (
                                 er.status IN (0, 1, 2)
                                 AND er.arrival_date = c.dt
                                 AND er.departure_date = c.dt
                                 AND (er.has_same_day_rm_night = 1 OR (er.is_day_use = 1 AND v_is_room_night_day_use = 1))
                             )
                         )
                     )
                 )
                THEN er.id
            END) AS OccRooms,
            -- Uses er.adults + er.children_qty (without babies) to match rpt_weekly_room_report; legacy sp_023 #temp5 counts SP2200 rows.
            COALESCE(SUM(CASE
                WHEN (er.status <> 100 OR (er.actual_num_of_days > 0 AND c.dt < DATE_ADD(er.arrival_date, INTERVAL er.actual_num_of_days DAY)))
                 AND (
                     (c.dt < v_system_date AND COALESCE(prs.has_rm_night, 0) = 1)
                     OR (
                         c.dt >= v_system_date
                         AND (
                             (c.dt >= er.arrival_date AND c.dt < er.departure_date)
                             OR (
                                 er.status IN (0, 1, 2)
                                 AND er.arrival_date = c.dt
                                 AND er.departure_date = c.dt
                                 AND (er.has_same_day_rm_night = 1 OR (er.is_day_use = 1 AND v_is_room_night_day_use = 1))
                             )
                         )
                     )
                 )
                THEN COALESCE(er.adults, 0) + COALESCE(er.children_qty, 0)
                ELSE 0
            END), 0) AS OccAdult,
            COUNT(DISTINCT CASE
                WHEN (er.status <> 100 OR (er.actual_num_of_days > 0 AND c.dt < DATE_ADD(er.arrival_date, INTERVAL er.actual_num_of_days DAY)))
                 AND (
                     (c.dt < v_system_date AND COALESCE(prs.has_rm_night, 0) = 1)
                     OR (
                         c.dt >= v_system_date
                         AND (
                             (c.dt >= er.arrival_date AND c.dt < er.departure_date)
                             OR (
                                 er.status IN (0, 1, 2)
                                 AND er.arrival_date = c.dt
                                 AND er.departure_date = c.dt
                                 AND (er.has_same_day_rm_night = 1 OR (er.is_day_use = 1 AND v_is_room_night_day_use = 1))
                             )
                         )
                     )
                 )
                 AND (er.room_internal = 1 OR UPPER(COALESCE(NULLIF(prs.rm_rate_code, ''), NULLIF(TRIM(er.rate_code), ''), '')) LIKE 'HU%')
                THEN er.id
            END) AS HouseUse,
            COUNT(DISTINCT CASE
                WHEN (er.status <> 100 OR (er.actual_num_of_days > 0 AND c.dt < DATE_ADD(er.arrival_date, INTERVAL er.actual_num_of_days DAY)))
                 AND (
                     (c.dt < v_system_date AND COALESCE(prs.has_rm_night, 0) = 1)
                     OR (
                         c.dt >= v_system_date
                         AND (
                             (c.dt >= er.arrival_date AND c.dt < er.departure_date)
                             OR (
                                 er.status IN (0, 1, 2)
                                 AND er.arrival_date = c.dt
                                 AND er.departure_date = c.dt
                                 AND (er.has_same_day_rm_night = 1 OR (er.is_day_use = 1 AND v_is_room_night_day_use = 1))
                             )
                         )
                     )
                 )
                 AND COALESCE(er.room_internal, 0) = 0
                 AND UPPER(COALESCE(NULLIF(prs.rm_rate_code, ''), NULLIF(TRIM(er.rate_code), ''), '')) NOT LIKE 'HU%'
                 AND (
                     UPPER(COALESCE(NULLIF(prs.rm_rate_code, ''), NULLIF(TRIM(er.rate_code), ''), '')) LIKE 'FOC%'
                     OR COALESCE(prs.has_free_payment, 0) = 1
                     OR (
                         CASE
                             WHEN COALESCE(prs.has_rm_night, 0) = 1 THEN COALESCE(prs.rm_night_rate, 0)
                             WHEN rbs.rm_amt IS NOT NULL THEN rbs.rm_amt
                             ELSE COALESCE(er.rate, 0)
                         END
                     ) = 0
                 )
                THEN er.id
            END) AS FOCAll,
            -- Only add unposted forecast revenue on c.dt >= v_system_date (never leak unposted revenue into empty past dates)
            COALESCE(pb.posted_rm, 0) + COALESCE(SUM(CASE
                WHEN c.dt >= v_system_date
                 AND (er.status <> 100 OR (er.actual_num_of_days > 0 AND c.dt < DATE_ADD(er.arrival_date, INTERVAL er.actual_num_of_days DAY)))
                 AND c.dt >= er.arrival_date
                 AND c.dt < er.departure_date
                 AND er.is_day_use = 0
                 AND COALESCE(prs.has_rm, 0) = 0
                THEN COALESCE(
                    rbs.rm_amt,
                    CASE
                        WHEN UPPER(COALESCE(er.rate_code, '')) IN ('FOC', 'HU') THEN 0
                        ELSE COALESCE(er.rate, 0)
                    END
                )
                ELSE 0
            END), 0) AS RM_gross,
            -- func_075 block 1 + sp_023:548, 576: deduct unposted breakfast at day level (not floored per room at 0, not deducted from DayUse)
            COALESCE(SUM(CASE
                WHEN p_include_breakfast = 0
                 AND c.dt >= v_system_date
                 AND (er.status <> 100 OR (er.actual_num_of_days > 0 AND c.dt < DATE_ADD(er.arrival_date, INTERVAL er.actual_num_of_days DAY)))
                 AND c.dt >= er.arrival_date
                 AND c.dt < er.departure_date
                 AND COALESCE(er.breakfast, er.booking_breakfast_included, 0) = 1
                 AND COALESCE(prs.has_rm, 0) = 0
                 AND lc_bf.booking_room_id IS NULL
                THEN (
                    COALESCE(NULLIF(bfa.guest_cnt, 0), COALESCE(er.adults, 0)) * v_breakfast_adult_rate
                    + CASE
                        WHEN cr_bf.booking_room_id IS NOT NULL THEN COALESCE(cbf.bf_amt, 0)
                        ELSE COALESCE(er.children_qty, 0) * v_breakfast_child_rate
                    END
                )
                ELSE 0
            END), 0) AS unposted_bf,
            COALESCE(pb.posted_rmday, 0) + COALESCE(SUM(CASE
                WHEN c.dt >= v_system_date
                 AND (er.status <> 100 OR (er.actual_num_of_days > 0 AND c.dt < DATE_ADD(er.arrival_date, INTERVAL er.actual_num_of_days DAY)))
                 AND ((c.dt >= er.arrival_date AND c.dt < er.departure_date)
                   OR (er.status IN (0, 1, 2) AND er.arrival_date = c.dt AND er.departure_date = c.dt))
                 AND er.is_day_use = 1
                 AND COALESCE(prs.has_rm, 0) = 0
                THEN COALESCE(
                    rbs.rm_amt,
                    CASE
                        WHEN UPPER(COALESCE(er.rate_code, '')) IN ('FOC', 'HU') THEN 0
                        ELSE COALESCE(er.rate, 0)
                    END
                )
                ELSE 0
            END), 0) AS RMDay,
            COALESCE(pb.posted_eb, 0) + COALESCE(SUM(CASE
                WHEN c.dt >= v_system_date
                 AND (er.status <> 100 OR (er.actual_num_of_days > 0 AND c.dt < DATE_ADD(er.arrival_date, INTERVAL er.actual_num_of_days DAY)))
                 AND ((c.dt >= er.arrival_date AND c.dt < er.departure_date)
                   OR (er.status IN (0, 1, 2) AND er.arrival_date = c.dt AND er.departure_date = c.dt AND er.is_day_use = 1))
                 AND COALESCE(prs.has_eb, 0) = 0
                THEN COALESCE(
                    rbs.eb_amt,
                    COALESCE(er.extra_bed_rate, 0) * COALESCE(er.extra_bed_qty, 0)
                )
                ELSE 0
            END), 0) AS EB,
            COALESCE(pb.posted_er, 0) + COALESCE(SUM(CASE
                WHEN c.dt >= v_system_date
                 AND (er.status <> 100 OR (er.actual_num_of_days > 0 AND c.dt < DATE_ADD(er.arrival_date, INTERVAL er.actual_num_of_days DAY)))
                 AND ((c.dt >= er.arrival_date AND c.dt < er.departure_date)
                   OR (er.status IN (0, 1, 2) AND er.arrival_date = c.dt AND er.departure_date = c.dt AND er.is_day_use = 1))
                 AND COALESCE(prs.has_er, 0) = 0
                THEN COALESCE(rbs.er_amt, 0)
                ELSE 0
            END), 0) AS ER_raw,
            COALESCE(pb.posted_oth, 0) + COALESCE(SUM(CASE
                WHEN c.dt >= v_system_date
                 AND (er.status <> 100 OR (er.actual_num_of_days > 0 AND c.dt < DATE_ADD(er.arrival_date, INTERVAL er.actual_num_of_days DAY)))
                 AND ((c.dt >= er.arrival_date AND c.dt < er.departure_date)
                   OR (er.status IN (0, 1, 2) AND er.arrival_date = c.dt AND er.departure_date = c.dt AND er.is_day_use = 1))
                 AND COALESCE(prs.has_oth, 0) = 0
                THEN COALESCE(rbs.oth_amt, 0)
                ELSE 0
            END), 0) AS OthRev,
            -- Matches func_058 + SP4001 -> room_locks mapping (EndTime stored in end_date; unlocked_at is NULL on imported rows)
            (
                SELECT COUNT(DISTINCT rl.room_number)
                FROM room_locks rl
                INNER JOIN rooms available_room ON available_room.room_number = rl.room_number
                LEFT JOIN room_classes rco ON rco.id = available_room.room_class_id
                WHERE COALESCE(available_room.is_internal, 0) = 0
                  AND COALESCE(available_room.room_number, '') NOT LIKE '0%'
                  AND COALESCE(rco.legacy_is_day_use, 1) = 1
                  AND (COALESCE(p_area, '') = '' OR available_room.area = p_area)
                  AND (
                      COALESCE(p_room_type, '') = ''
                      OR CAST(available_room.room_class_id AS CHAR) = p_room_type
                      OR rco.code = p_room_type
                  )
                  AND UPPER(COALESCE(rl.lock_type, 'OOO')) = 'OOO'
                  AND LOWER(COALESCE(rl.status, 'active')) NOT IN ('cancelled', 'canceled', '0', '3')
                  AND (rl.start_date IS NULL OR DATE(rl.start_date) <= c.dt)
                  AND (rl.end_date IS NULL OR DATE(rl.end_date) >= c.dt)
                  AND (
                      (
                          c.dt < v_system_date
                          AND (
                              COALESCE(rl.is_active, 1) = 1
                              OR (
                                  (rl.is_active IN (0, 2) OR LOWER(COALESCE(rl.status, '')) IN ('done', '2', 'unlocked'))
                                  AND (
                                      LOWER(COALESCE(rl.unlock_username, '')) = 'system'
                                      OR (
                                          rl.unlocked_at IS NULL
                                          AND (
                                              rl.end_date IS NULL
                                              OR DATE(rl.end_date) > c.dt
                                              OR TIME(rl.end_date) = '00:00:00'
                                              OR TIME(rl.end_date) >= v_ooo_cutoff
                                          )
                                      )
                                      OR DATE(rl.unlocked_at) > c.dt
                                      OR (DATE(rl.unlocked_at) = c.dt AND TIME(rl.unlocked_at) >= v_ooo_cutoff)
                                  )
                              )
                          )
                      )
                      OR (
                          c.dt = v_system_date
                          AND (
                              COALESCE(rl.is_active, 1) = 1
                              OR (
                                  (rl.is_active IN (0, 2) OR LOWER(COALESCE(rl.status, '')) IN ('done', '2', 'unlocked'))
                                  AND (
                                      (rl.end_date IS NOT NULL AND DATE(rl.end_date) > c.dt)
                                      OR (COALESCE(rl.unlocked_at, rl.end_date) IS NOT NULL AND TIME(COALESCE(rl.unlocked_at, rl.end_date)) > v_ooo_cutoff)
                                  )
                              )
                          )
                      )
                      OR (
                          c.dt > v_system_date
                          AND COALESCE(rl.is_active, 1) = 1
                      )
                  )
            ) AS OOO
        FROM calendar c
        LEFT JOIN eligible_rooms er
          ON (
              er.departure_date = c.dt
              OR er.true_arrival_date = c.dt
              OR (c.dt >= er.arrival_date AND c.dt < er.departure_date)
              OR (er.arrival_date = c.dt AND er.departure_date = c.dt)
          )
        LEFT JOIN posted_bills pb ON pb.bill_date = c.dt
        LEFT JOIN tmp_rf_posted_room prs ON prs.room_id = er.id AND prs.svc_date = c.dt
        LEFT JOIN tmp_rf_brs rbs ON rbs.booking_room_id = er.id AND rbs.svc_date = c.dt
        LEFT JOIN tmp_rf_child_rooms cr_bf ON cr_bf.booking_room_id = er.id
        LEFT JOIN tmp_rf_child_bf cbf ON cbf.booking_room_id = er.id AND cbf.svc_date = c.dt
        LEFT JOIN tmp_rf_late_next lc_bf ON lc_bf.booking_room_id = er.id AND lc_bf.svc_date = c.dt
        LEFT JOIN tmp_rf_bf_adults bfa ON bfa.booking_room_id = er.id AND bfa.svc_date = c.dt
        GROUP BY c.dt, pb.posted_rm, pb.posted_rmday, pb.posted_eb, pb.posted_er, pb.posted_oth
    ), daily_calc AS (
        SELECT
            report_date,
            DepRooms,
            DepAdult,
            ArrRooms,
            ArrAdult,
            OccRooms,
            OccAdult,
            HouseUse,
            FOCAll,
            GREATEST(OccRooms - HouseUse, 0) AS RoomSales,
            GREATEST(RM_gross - unposted_bf, 0) AS RM,
            RMDay,
            EB,
            ER_raw + CASE WHEN v_eb_in_revenue = 1 THEN EB ELSE 0 END AS ER,
            /*
             * Legacy sp_023 divergence note:
             *  - Army/Navy sp_023:651 comment out `Revenue = Revenue - DayUse` (DayUse stays inside Revenue, default 1).
             *  - DTX sp_023:649-651 unconditionally subtracts DayUse even though DTX SP1600 has IncludeDayUseInRoomRevenue = '1'.
             *  - Unified PMS respects hotel_configs.IncludeDayUseInRoomRevenue (default 1) so branches remain configurable.
             *  - DTX func_054:471 `@fDate1` EB double-count bug is intentionally NOT replicated.
             */
            (CASE WHEN v_rm_in_revenue = 1 THEN GREATEST(RM_gross - unposted_bf, 0) ELSE 0 END
             + CASE WHEN v_rm_in_revenue = 1 AND v_include_day_use_in_rev = 1 THEN RMDay ELSE 0 END
             + CASE WHEN v_eb_in_revenue = 1 THEN EB ELSE 0 END
             + OthRev) AS Revenue,
            CASE
                WHEN report_date < v_system_date AND COALESCE(p_area, '') = '' THEN COALESCE(
                    CASE
                        WHEN COALESCE(p_room_type, '') = '' THEN (
                            SELECT s7003.room_available
                            FROM night_audit_room_sales_forecast_snapshots s7003
                            WHERE s7003.snapshot_date = report_date
                              AND s7003.room_available > 0
                            ORDER BY s7003.id DESC
                            LIMIT 1
                        )
                        ELSE (
                            SELECT SUM(s7005.room_available)
                            FROM night_audit_room_type_snapshots s7005
                            WHERE s7005.snapshot_date = report_date
                              AND (
                                  CAST(s7005.room_type_id AS CHAR) = p_room_type
                                  OR s7005.room_type_code = p_room_type
                              )
                            HAVING SUM(s7005.room_available) > 0
                        )
                    END,
                    GREATEST(v_total_rooms - OOO, 0)
                )
                ELSE GREATEST(v_total_rooms - OOO, 0)
            END AS RoomAvible,
            OOO
        FROM daily_base
    )
    SELECT
        DATE_FORMAT(report_date, '%d/%m/%Y') AS `Date`,
        DepRooms,
        DepAdult,
        ArrRooms,
        ArrAdult,
        OccRooms,
        OccAdult,
        HouseUse,
        FOCAll,
        RoomSales,
        CAST(RM AS DECIMAL(15,2)) AS RM,
        CAST(RMDay AS DECIMAL(15,2)) AS RMDay,
        CAST(EB AS DECIMAL(15,2)) AS EB,
        CAST(ER AS DECIMAL(15,2)) AS ER,
        CAST(Revenue AS DECIMAL(15,2)) AS Revenue,
        -- sp_023:671, 673 (Navy/Army) / 669, 671 (DTX): numerator is Revenue when toggle=1, else RM (without RMDay)
        CAST(COALESCE(ROUND((CASE WHEN v_avg_rate_inc_other = 1 THEN Revenue ELSE RM END) / NULLIF(RoomSales, 0), 0), 0) AS DECIMAL(15,2)) AS AvgRate,
        CAST(COALESCE(ROUND((CASE WHEN v_avg_rate_inc_other = 1 THEN Revenue ELSE RM END) / NULLIF(GREATEST(RoomSales - FOCAll, 0), 0), 0), 0) AS DECIMAL(15,2)) AS AvgRate2,
        RoomAvible,
        CAST(COALESCE(ROUND((OccRooms / NULLIF(RoomAvible, 0)) * 100, 2), 0) AS DECIMAL(8,2)) AS PercentOccupancy,
        CAST(COALESCE(ROUND((GREATEST(OccRooms - HouseUse - FOCAll, 0) / NULLIF(RoomAvible, 0)) * 100, 2), 0) AS DECIMAL(8,2)) AS PercentOccupancy1,
        CAST(COALESCE(ROUND(Revenue / NULLIF(RoomAvible, 0), 0), 0) AS DECIMAL(15,2)) AS RevPAR,
        OOO
    FROM daily_calc
    ORDER BY report_date ASC;

    DROP TEMPORARY TABLE IF EXISTS tmp_rf_bf_adults;
    DROP TEMPORARY TABLE IF EXISTS tmp_rf_late_next;
    DROP TEMPORARY TABLE IF EXISTS tmp_rf_root_arrival;
    DROP TEMPORARY TABLE IF EXISTS tmp_rf_child_bf;
    DROP TEMPORARY TABLE IF EXISTS tmp_rf_child_rooms;
    DROP TEMPORARY TABLE IF EXISTS tmp_rf_brs;
    DROP TEMPORARY TABLE IF EXISTS tmp_rf_posted_room_rm;
    DROP TEMPORARY TABLE IF EXISTS tmp_rf_posted_room;
    DROP TEMPORARY TABLE IF EXISTS tmp_rf_rnb;
END
SQL;
    }

    private function weeklyRoomReportSql(): string
    {
        return <<<'SQL'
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

    /*
      The active branch is selected by the request connection. p_division is
      retained as the canonical report contract; cross-branch aggregation is
      orchestrated by the report controller and calls this procedure with
      p_division = '__current__' on each authorized branch.
    */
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
        /* pms: weekly-room-system-date uses system_date_rolls below */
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

    -- Pre-aggregate room_night_bills per bill_id to match rpt_room_forecast OccRooms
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

    -- RC-3: origin room RentalRoomId1 FIRST (matches func_054:84 and rpt_room_forecast)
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

    -- Multi-hop root arrival resolution with cycle protection (guards self-loops and multi-hop cycles)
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
            LEAST(
                DATE(br.arrival_date),
                DATE(COALESCE(br.actual_arrival_date, br.arrival_date)),
                COALESCE(ra.root_arrival_date, DATE(br.arrival_date))
            ) AS report_date,
            COUNT(*) AS arr_rooms,
            -- D6: adults + children_qty (excluding babies) to match ROOM_FORECAST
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
          AND LEAST(
              DATE(br.arrival_date),
              DATE(COALESCE(br.actual_arrival_date, br.arrival_date)),
              COALESCE(ra.root_arrival_date, DATE(br.arrival_date))
          ) BETWEEN v_start_date AND v_end_date
        GROUP BY report_date
    ),
    daily_departures AS (
        SELECT
            DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)) AS report_date,
            COUNT(*) AS dep_rooms,
            -- D6: adults + children_qty (excluding babies) to match ROOM_FORECAST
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
            -- D6: adults + children_qty (excluding babies) to match ROOM_FORECAST
            SUM(COALESCE(br.adults, 0) + COALESCE(br.children_qty, 0)) AS occ_guests
        FROM week_days AS wd
        INNER JOIN booking_rooms AS br
            ON wd.report_date >= DATE(br.arrival_date)
           AND wd.report_date <= GREATEST(
               DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)),
               DATE(br.arrival_date)
           )
        INNER JOIN bookings AS b ON b.id = br.booking_id
        LEFT JOIN tmp_wr_rm_night AS rn
            ON rn.room_id = br.id
           AND rn.svc_date = wd.report_date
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
              (wd.report_date < v_system_date AND rn.room_id IS NOT NULL)
              OR (
                  wd.report_date >= v_system_date
                  AND (
                      (wd.report_date >= DATE(br.arrival_date)
                          AND wd.report_date < DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)))
                      OR (
                          COALESCE(br.status, 0) IN (0, 1, 2)
                          AND DATE(br.arrival_date) = wd.report_date
                          AND DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)) = wd.report_date
                          AND (rn.room_id IS NOT NULL OR (COALESCE(br.is_day_use, 0) = 1 AND v_is_room_night_day_use = 1))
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
                          wd.report_date < v_system_date
                          AND (
                              COALESCE(rl.is_active, 1) = 1
                              OR (
                                  (rl.is_active IN (0, 2) OR LOWER(COALESCE(rl.status, '')) IN ('done', '2', 'unlocked'))
                                  AND (
                                      LOWER(COALESCE(rl.unlock_username, '')) = 'system'
                                      OR (
                                          rl.unlocked_at IS NULL
                                          AND (
                                              rl.end_date IS NULL
                                              OR DATE(rl.end_date) > wd.report_date
                                              OR TIME(rl.end_date) = '00:00:00'
                                              OR TIME(rl.end_date) >= v_ooo_cutoff
                                          )
                                      )
                                      OR DATE(rl.unlocked_at) > wd.report_date
                                      OR (DATE(rl.unlocked_at) = wd.report_date AND TIME(rl.unlocked_at) >= v_ooo_cutoff)
                                  )
                              )
                          )
                      )
                      OR (
                          wd.report_date = v_system_date
                          AND (
                              COALESCE(rl.is_active, 1) = 1
                              OR (
                                  (rl.is_active IN (0, 2) OR LOWER(COALESCE(rl.status, '')) IN ('done', '2', 'unlocked'))
                                  AND (
                                      (rl.end_date IS NOT NULL AND DATE(rl.end_date) > wd.report_date)
                                      OR (COALESCE(rl.unlocked_at, rl.end_date) IS NOT NULL AND TIME(COALESCE(rl.unlocked_at, rl.end_date)) > v_ooo_cutoff)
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

    DROP TEMPORARY TABLE IF EXISTS tmp_wr_root_arrival;
    DROP TEMPORARY TABLE IF EXISTS tmp_wr_rm_night;
    DROP TEMPORARY TABLE IF EXISTS tmp_wr_rnb;
END
SQL;
    }
};
