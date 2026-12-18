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

        $this->createExtraBedProcedure();
        $this->createDayUseRoomsProcedure();
        $this->createInhouseRoomsProcedure();
        $this->createCheckedInGuestsProcedure();
        $this->createCheckedOutGuestsProcedure();

        $this->updateInhouseRoomsMetadata($now);
        $this->ensureShowBookingUiParam('CHECKED_IN_GUESTS', $now);
        $this->ensureShowBookingUiParam('CHECKED_OUT_GUESTS', $now);

        $this->syncTemplate(
            'EXTRA_BED_STANDARD',
            database_path('report_templates/extra_bed_reference.php'),
            $now
        );
        $this->syncTemplate(
            'DAY_USE_ROOMS_STANDARD',
            database_path('report_templates/day_use_rooms_reference.php'),
            $now
        );
        $this->syncTemplate(
            'INHOUSE_ROOMS_STANDARD',
            database_path('report_templates/inhouse_rooms_reference.php'),
            $now,
            ['p_actual' => 0, 'p_show_room_rate' => 0, 'p_show_detail' => 0]
        );
        $this->syncTemplate(
            'CHECKED_IN_GUESTS_STANDARD',
            database_path('report_templates/checked_in_guests_reference.php'),
            $now,
            ['p_show_booking' => 1]
        );
        $this->syncTemplate(
            'CHECKED_OUT_GUESTS_STANDARD',
            database_path('report_templates/checked_out_guests_reference.php'),
            $now,
            ['p_show_booking' => 1]
        );
    }

    public function down(): void
    {
        // Forward-only Wave 2 TC_BC_LT_07 report parity migration.
    }

    private function createExtraBedProcedure(): void
    {
        DB::unprepared('DROP PROCEDURE IF EXISTS `rpt_extra_bed`');
        DB::unprepared(<<<'SQL'
CREATE PROCEDURE `rpt_extra_bed`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_booking_id VARCHAR(50)
)
    READS SQL DATA
BEGIN
    DECLARE v_system_date DATE;
    SELECT DATE(system_date) INTO v_system_date FROM system_date_rolls ORDER BY id DESC LIMIT 1;
    SET v_system_date = COALESCE(v_system_date, CURRENT_DATE());

    DROP TEMPORARY TABLE IF EXISTS tmp_eb_rows;
    CREATE TEMPORARY TABLE tmp_eb_rows (
        BillId VARCHAR(64) NULL,
        ServiceDate DATE NOT NULL,
        BookingRoomId VARCHAR(50) NOT NULL,
        ExtraBedQuantity DECIMAL(15,2) NOT NULL DEFAULT 0,
        ExtraBedRate DECIMAL(15,2) NOT NULL DEFAULT 0,
        ExtraBedTotal DECIMAL(15,2) NOT NULL DEFAULT 0,
        GuestSnapshot VARCHAR(255) NULL,
        IsPosted TINYINT NOT NULL DEFAULT 0,
        Source VARCHAR(32) NOT NULL,
        KEY idx_eb_room_date (BookingRoomId, ServiceDate)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    INSERT INTO tmp_eb_rows (BillId, ServiceDate, BookingRoomId, ExtraBedQuantity, ExtraBedRate, ExtraBedTotal, GuestSnapshot, IsPosted, Source)
    WITH eb_bills AS (
        SELECT sb.Ma
        FROM service_bills AS sb
        WHERE sb.ServiceId = 'EB'
          AND COALESCE(sb.Edit, 0) = 0
          AND sb.Date >= p_from_date
          AND sb.Date < DATE_ADD(p_to_date, INTERVAL 1 DAY)
    ), linked_eb AS (
        SELECT
            brs.service_bill_id AS BillId,
            MAX(brs.booking_room_id) AS BookingRoomId,
            SUM(brs.quantity) AS Quantity,
            MAX(brs.rate) AS Rate,
            SUM(brs.total_amount) AS Total
        FROM booking_room_services AS brs
        INNER JOIN eb_bills AS eb0 ON eb0.Ma = brs.service_bill_id
        WHERE brs.deleted_at IS NULL
          AND brs.service_code = 'EB'
        GROUP BY brs.service_bill_id
    ), posted_detail AS (
        SELECT
            sbd.BillServiceId,
            SUM(sbd.Quantity) AS Quantity,
            SUM(sbd.Amount) AS Total,
            MAX(sbd.OriginalRate) AS Rate
        FROM service_bill_details AS sbd
        INNER JOIN eb_bills AS eb1 ON eb1.Ma = sbd.BillServiceId
        WHERE sbd.ServiceId = 'EB'
        GROUP BY sbd.BillServiceId
    ), posted AS (
        SELECT
            sb.Ma AS BillId,
            DATE(sb.Date) AS ServiceDate,
            COALESCE(NULLIF(le.BookingRoomId, ''), br2.id, br1.id) AS BookingRoomId,
            COALESCE(
                NULLIF(le.Quantity, 0),
                NULLIF(sb.Quantity, 0),
                NULLIF(pd.Quantity, 0),
                IF(COALESCE(sb.Amount, 0) > 0, 1, 0)
            ) AS ExtraBedQuantity,
            CASE
                WHEN COALESCE(
                    NULLIF(le.Quantity, 0),
                    NULLIF(sb.Quantity, 0),
                    NULLIF(pd.Quantity, 0),
                    IF(COALESCE(sb.Amount, 0) > 0, 1, 0)
                ) > 0
                    THEN COALESCE(sb.Amount, le.Total, pd.Total, 0) / COALESCE(
                        NULLIF(le.Quantity, 0),
                        NULLIF(sb.Quantity, 0),
                        NULLIF(pd.Quantity, 0),
                        IF(COALESCE(sb.Amount, 0) > 0, 1, 0)
                    )
                ELSE COALESCE(le.Rate, pd.Rate, 0)
            END AS ExtraBedRate,
            COALESCE(sb.Amount, le.Total, pd.Total, 0) AS ExtraBedTotal,
            sb.Guest AS GuestSnapshot,
            1 AS IsPosted,
            'service_bill' AS Source
        FROM service_bills AS sb
        LEFT JOIN linked_eb AS le ON le.BillId = sb.Ma
        LEFT JOIN posted_detail AS pd ON pd.BillServiceId = sb.Ma
        LEFT JOIN booking_rooms AS br2 ON br2.id = sb.RentalRoomId2
        LEFT JOIN booking_rooms AS br1 ON br1.id = sb.RentalRoomId1
        WHERE sb.ServiceId = 'EB'
          AND COALESCE(sb.Edit, 0) = 0
          AND sb.Date >= p_from_date
          AND sb.Date < DATE_ADD(p_to_date, INTERVAL 1 DAY)
          AND COALESCE(NULLIF(le.BookingRoomId, ''), br2.id, br1.id) IS NOT NULL
          AND COALESCE(
              NULLIF(le.Quantity, 0),
              NULLIF(sb.Quantity, 0),
              NULLIF(pd.Quantity, 0),
              IF(COALESCE(sb.Amount, 0) > 0, 1, 0)
          ) > 0
    ), setup AS (
        SELECT
            brs.id AS BillId,
            brs.service_date AS ServiceDate,
            brs.booking_room_id AS BookingRoomId,
            brs.quantity AS ExtraBedQuantity,
            brs.rate AS ExtraBedRate,
            brs.total_amount AS ExtraBedTotal,
            NULL AS GuestSnapshot,
            0 AS IsPosted,
            'booking_room_service' AS Source
        FROM booking_room_services AS brs
        INNER JOIN booking_rooms AS active_br ON active_br.id = brs.booking_room_id
            AND active_br.deleted_at IS NULL
            AND active_br.status IN (0, 1, 2)
        WHERE brs.deleted_at IS NULL
          AND brs.service_code = 'EB'
          AND brs.service_date >= GREATEST(p_from_date, v_system_date)
          AND brs.service_date < DATE_ADD(p_to_date, INTERVAL 1 DAY)
          AND DATE(brs.service_date) >= active_br.arrival_date
          AND (
              (COALESCE(active_br.CheckoutDate, active_br.departure_date) > active_br.arrival_date
                  AND DATE(brs.service_date) < COALESCE(active_br.CheckoutDate, active_br.departure_date))
              OR (COALESCE(active_br.CheckoutDate, active_br.departure_date) = active_br.arrival_date
                  AND DATE(brs.service_date) = active_br.arrival_date)
          )
          AND COALESCE(brs.is_posted, 0) = 0
          AND brs.service_bill_id IS NULL
          AND brs.quantity > 0
          AND (active_br.room_number IS NULL OR active_br.room_number NOT LIKE '0%')
          AND NOT EXISTS (
              SELECT 1
              FROM service_bills AS existing_bill
              WHERE existing_bill.ServiceId = 'EB'
                AND COALESCE(existing_bill.Edit, 0) = 0
                AND existing_bill.Date >= DATE(brs.service_date)
                AND existing_bill.Date < DATE_ADD(DATE(brs.service_date), INTERVAL 1 DAY)
                AND (existing_bill.RentalRoomId2 = brs.booking_room_id OR (COALESCE(existing_bill.RentalRoomId2, '') = '' AND existing_bill.RentalRoomId1 = brs.booking_room_id))
          )
    )
    SELECT BillId, ServiceDate, BookingRoomId, ExtraBedQuantity, ExtraBedRate, ExtraBedTotal, GuestSnapshot, IsPosted, Source FROM posted
    UNION ALL
    SELECT BillId, ServiceDate, BookingRoomId, ExtraBedQuantity, ExtraBedRate, ExtraBedTotal, GuestSnapshot, IsPosted, Source FROM setup;

    DROP TEMPORARY TABLE IF EXISTS tmp_eb_rooms;
    CREATE TEMPORARY TABLE tmp_eb_rooms (
        BookingRoomId VARCHAR(50) NOT NULL PRIMARY KEY
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    INSERT INTO tmp_eb_rooms (BookingRoomId)
    SELECT DISTINCT BookingRoomId FROM tmp_eb_rows;

    DROP TEMPORARY TABLE IF EXISTS tmp_eb_rooms_rate;
    CREATE TEMPORARY TABLE tmp_eb_rooms_rate (
        BookingRoomId VARCHAR(50) NOT NULL PRIMARY KEY
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    INSERT INTO tmp_eb_rooms_rate (BookingRoomId)
    SELECT BookingRoomId FROM tmp_eb_rooms;

    DROP TEMPORARY TABLE IF EXISTS tmp_eb_rooms_setup;
    CREATE TEMPORARY TABLE tmp_eb_rooms_setup (
        BookingRoomId VARCHAR(50) NOT NULL PRIMARY KEY
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    INSERT INTO tmp_eb_rooms_setup (BookingRoomId)
    SELECT BookingRoomId FROM tmp_eb_rooms;

    WITH posted_room_rate AS (
        SELECT
            sb.RentalRoomId1 AS BookingRoomId,
            DATE(rnb.date) AS ServiceDate,
            rnb.rate,
            ROW_NUMBER() OVER (
                PARTITION BY sb.RentalRoomId1, DATE(rnb.date)
                ORDER BY sb.Ma DESC
            ) AS row_no
        FROM service_bills AS sb
        INNER JOIN room_night_bills AS rnb ON rnb.bill_id = sb.Ma AND rnb.is_room_night = 1
        INNER JOIN tmp_eb_rooms_rate AS tr ON tr.BookingRoomId = sb.RentalRoomId1
        WHERE sb.ServiceId = 'RM'
          AND COALESCE(sb.Edit, 0) = 0
          AND rnb.date >= p_from_date
          AND rnb.date < DATE_ADD(p_to_date, INTERVAL 1 DAY)
    ), setup_room_rate AS (
        SELECT brs.booking_room_id AS BookingRoomId, DATE(brs.service_date) AS ServiceDate, MAX(brs.rate) AS Rate
        FROM booking_room_services AS brs
        INNER JOIN tmp_eb_rooms_setup AS ts ON ts.BookingRoomId = brs.booking_room_id
        WHERE brs.service_code = 'RM'
          AND brs.deleted_at IS NULL
          AND brs.service_date >= p_from_date
          AND brs.service_date < DATE_ADD(p_to_date, INTERVAL 1 DAY)
        GROUP BY brs.booking_room_id, DATE(brs.service_date)
    ), primary_guest AS (
        SELECT
            brg.booking_room_id,
            brg.guest_id,
            ROW_NUMBER() OVER (
                PARTITION BY brg.booking_room_id
                ORDER BY brg.is_primary DESC,
                    CASE brg.status WHEN 1 THEN 0 WHEN 0 THEN 1 WHEN 2 THEN 2 ELSE 3 END,
                    brg.id
            ) AS row_no
        FROM booking_room_guests AS brg
        INNER JOIN tmp_eb_rooms AS tg ON tg.BookingRoomId = brg.booking_room_id
        WHERE brg.status <> 3
    )
    SELECT
        ROW_NUMBER() OVER (ORDER BY eb.ServiceDate, br.room_number, b.id, eb.BillId) AS STT,
        CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), b.id) AS BookingCode,
        b.booking_name AS BookingName,
        br.room_number AS Room,
        COALESCE(NULLIF(eb.GuestSnapshot, ''), NULLIF(TRIM(CONCAT_WS(' ', NULLIF(g.title, ''), g.full_name)), ''), b.booking_name) AS Guest,
        rc.name AS RoomType,
        DATE_FORMAT(br.arrival_date, '%d/%m/%Y') AS ArrivalDate,
        DATE_FORMAT(COALESCE(br.CheckoutDate, br.departure_date), '%d/%m/%Y') AS DepartureDate,
        COALESCE(br.adults, 0) AS Adults,
        COALESCE(br.babies, 0) AS Babies,
        COALESCE(br.children_qty, 0) AS Children,
        COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0) AS ChildrenTotal,
        CONCAT(COALESCE(br.adults, 0), '/', COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0)) AS AdultChild,
        COALESCE(prr.rate, srr.Rate, br.rate, 0) AS RoomRate,
        DATE_FORMAT(eb.ServiceDate, '%d/%m/%Y') AS ServiceDate,
        DATE_FORMAT(eb.ServiceDate, '%Y-%m-%d') AS ServiceDateSort,
        eb.ExtraBedQuantity,
        eb.ExtraBedRate,
        eb.ExtraBedTotal,
        eb.IsPosted,
        eb.Source,
        eb.BillId
    FROM tmp_eb_rows AS eb
    INNER JOIN booking_rooms AS br ON br.id = eb.BookingRoomId
    INNER JOIN bookings AS b ON b.id = br.booking_id
    LEFT JOIN room_classes AS rc ON rc.id = br.room_class_id
    LEFT JOIN primary_guest AS pg ON pg.booking_room_id = br.id AND pg.row_no = 1
    LEFT JOIN guests AS g ON g.id = pg.guest_id
    LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings AS hs0)
    LEFT JOIN posted_room_rate AS prr ON prr.BookingRoomId = br.id AND prr.ServiceDate = DATE(eb.ServiceDate) AND prr.row_no = 1
    LEFT JOIN setup_room_rate AS srr ON srr.BookingRoomId = br.id AND srr.ServiceDate = DATE(eb.ServiceDate)
    WHERE (p_booking_id IS NULL OR TRIM(p_booking_id) IN ('', '0') OR CAST(b.id AS CHAR) = TRIM(p_booking_id))
    ORDER BY eb.ServiceDate, br.room_number, b.id, eb.BillId;

    DROP TEMPORARY TABLE IF EXISTS tmp_eb_rooms_setup;
    DROP TEMPORARY TABLE IF EXISTS tmp_eb_rooms_rate;
    DROP TEMPORARY TABLE IF EXISTS tmp_eb_rooms;
    DROP TEMPORARY TABLE IF EXISTS tmp_eb_rows;
END
SQL);
    }

    private function createDayUseRoomsProcedure(): void
    {
        DB::unprepared('DROP PROCEDURE IF EXISTS `rpt_day_use_rooms`');
        DB::unprepared(<<<'SQL'
CREATE PROCEDURE `rpt_day_use_rooms`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_user VARCHAR(100),
    IN p_sort_by VARCHAR(30),
    IN p_sort_order VARCHAR(4)
)
    READS SQL DATA
BEGIN
    SELECT
        ROW_NUMBER() OVER (
            ORDER BY
                CASE WHEN UPPER(COALESCE(p_sort_order, 'ASC')) = 'DESC'
                     AND COALESCE(p_sort_by, 'Room') = 'ArrivalDate'
                     THEN br.arrival_date END DESC,
                CASE WHEN UPPER(COALESCE(p_sort_order, 'ASC')) <> 'DESC'
                     AND COALESCE(p_sort_by, 'Room') = 'ArrivalDate'
                     THEN br.arrival_date END ASC,
                CASE WHEN UPPER(COALESCE(p_sort_order, 'ASC')) = 'DESC'
                     AND COALESCE(p_sort_by, 'Room') = 'Room'
                     THEN br.room_number END DESC,
                CASE WHEN UPPER(COALESCE(p_sort_order, 'ASC')) <> 'DESC'
                     AND COALESCE(p_sort_by, 'Room') = 'Room'
                     THEN br.room_number END ASC,
                br.id
        ) AS STT,
        CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), b.id) AS BookingId,
        COALESCE(c.name, '') AS Company,
        COALESCE(br.room_number, '') AS Room,
        COALESCE(rc.code, '') AS RoomType,
        CONCAT(
            DATE_FORMAT(br.arrival_date, '%d/%m/%Y'),
            IF(br.arrival_time IS NULL, '', CONCAT(' - ', TIME_FORMAT(br.arrival_time, '%H:%i')))
        ) AS ArrivalDate,
        DATE_FORMAT(br.arrival_date, '%d/%m/%Y') AS ArrivalDateOnly,
        CONCAT(
            DATE_FORMAT(COALESCE(br.CheckoutDate, br.departure_date), '%d/%m/%Y'),
            IF(
                COALESCE(CASE WHEN br.status = 2 THEN br.CheckoutTime END, br.departure_time) IS NULL,
                '',
                CONCAT(' - ', TIME_FORMAT(COALESCE(CASE WHEN br.status = 2 THEN br.CheckoutTime END, br.departure_time), '%H:%i'))
            )
        ) AS DepartureDate,
        COALESCE(br.adults, 0) AS Adult,
        COALESCE(br.babies, 0) AS Baby,
        COALESCE(br.children_qty, 0) AS Child,
        COALESCE(br.rate, 0) AS Rate,
        COALESCE(NULLIF(br.note, ''), b.note, '') AS Note,
        br.id AS RentalRoomId,
        b.id AS BookingNumericId,
        br.arrival_date AS ArrivalDateSort,
        r.orders AS RoomOrder
    FROM booking_rooms AS br
    INNER JOIN bookings AS b ON b.id = br.booking_id AND b.deleted_at IS NULL
    LEFT JOIN registration_statuses AS rs ON rs.booking_status_id = b.registration_status_id
    LEFT JOIN room_classes AS rc ON rc.id = br.room_class_id
    LEFT JOIN rooms AS r ON r.room_number = br.room_number
    LEFT JOIN companies AS c ON c.id = b.company_id
    LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings AS hs0)
    WHERE br.deleted_at IS NULL
      AND br.status IN (0, 1, 2)
      AND br.arrival_date = COALESCE(br.CheckoutDate, br.departure_date)
      AND COALESCE(br.ActutalNumOfDays, 0) = 0
      AND COALESCE(rs.is_availability, 1) = 1
      AND br.arrival_date BETWEEN p_from_date AND p_to_date
      AND (COALESCE(p_user, '') = '' OR br.created_by = p_user)
      AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
      AND COALESCE(r.is_internal, 0) = 0
      AND NOT EXISTS (
          SELECT 1 FROM late_checkins AS lc WHERE lc.booking_room_id = br.id
      )
      AND NOT EXISTS (
          SELECT 1 FROM booking_rooms AS prev WHERE prev.move_room = br.id AND prev.deleted_at IS NULL
      )
    ORDER BY
        CASE WHEN UPPER(COALESCE(p_sort_order, 'ASC')) = 'DESC'
             AND COALESCE(p_sort_by, 'Room') = 'ArrivalDate' THEN br.arrival_date END DESC,
        CASE WHEN UPPER(COALESCE(p_sort_order, 'ASC')) <> 'DESC'
             AND COALESCE(p_sort_by, 'Room') = 'ArrivalDate' THEN br.arrival_date END ASC,
        CASE WHEN UPPER(COALESCE(p_sort_order, 'ASC')) = 'DESC'
             AND COALESCE(p_sort_by, 'Room') = 'Room' THEN br.room_number END DESC,
        CASE WHEN UPPER(COALESCE(p_sort_order, 'ASC')) <> 'DESC'
             AND COALESCE(p_sort_by, 'Room') = 'Room' THEN br.room_number END ASC,
        br.id;
END
SQL);
    }

    private function createInhouseRoomsProcedure(): void
    {
        DB::unprepared('DROP PROCEDURE IF EXISTS `rpt_inhouse_rooms`');
        DB::unprepared(<<<'SQL'
CREATE PROCEDURE `rpt_inhouse_rooms`(
    IN p_from_date DATE, IN p_to_date DATE, IN p_actual TINYINT,
    IN p_room_class_id BIGINT, IN p_registration_status_id BIGINT,
    IN p_area VARCHAR(100), IN p_company_id BIGINT, IN p_booking_id BIGINT,
    IN p_show_main_guest TINYINT, IN p_show_detail TINYINT,
    IN p_show_room_rate TINYINT, IN p_vat TINYINT, IN p_no_vat TINYINT
)
    READS SQL DATA
BEGIN
    DECLARE v_system_date DATE;
    SELECT DATE(system_date) INTO v_system_date FROM system_date_rolls ORDER BY id DESC LIMIT 1;
    SET v_system_date = COALESCE(v_system_date, CURRENT_DATE());

    WITH RECURSIVE report_dates AS (
        SELECT p_from_date AS stay_date
        FROM DUAL
        WHERE p_from_date IS NOT NULL AND p_to_date IS NOT NULL AND p_from_date <= p_to_date
        UNION ALL
        SELECT DATE_ADD(stay_date, INTERVAL 1 DAY)
        FROM report_dates
        WHERE stay_date < p_to_date
    ),
    room_days AS (
        SELECT br.id, d.stay_date,
               COALESCE((
                   SELECT rnb.rate
                   FROM service_bills AS sb
                   INNER JOIN room_night_bills AS rnb ON rnb.bill_id = sb.Ma AND rnb.is_room_night = 1
                   WHERE sb.RentalRoomId1 = br.id
                     AND DATE(sb.Date) = d.stay_date
                     AND sb.ServiceId = 'RM'
                     AND COALESCE(sb.Edit, 0) = 0
                   ORDER BY sb.Ma DESC
                   LIMIT 1
               ), br.rate) AS night_rate,
               EXISTS (
                   SELECT 1
                   FROM service_bills AS sb
                   INNER JOIN room_night_bills AS rnb ON rnb.bill_id = sb.Ma AND rnb.is_room_night = 1
                   WHERE sb.RentalRoomId1 = br.id
                     AND DATE(sb.Date) = d.stay_date
                     AND sb.ServiceId = 'RM'
                     AND COALESCE(sb.Edit, 0) = 0
               ) AS has_room_night
        FROM booking_rooms AS br
        CROSS JOIN report_dates AS d
        WHERE br.deleted_at IS NULL
          AND br.status IN (0, 1, 2, 4, 100)
    ),
    base_eligible AS (
        SELECT br.id, rd.stay_date, rd.night_rate, rd.has_room_night,
               br.booking_id, br.room_number, br.room_class_id,
               br.original_room_class_id, br.arrival_date, br.departure_date, br.CheckoutDate,
               br.arrival_time, br.departure_time, br.ActutalNumOfDays, br.status AS room_status,
               br.rate, br.adults, br.babies, br.children_qty, br.extra_bed_qty, br.breakfast,
               br.note AS room_note, b.booking_name, b.note AS booking_note, b.special_requests,
               b.company_id, b.registration_status_id, b.has_vat, b.is_day_use,
               c.name AS company_name, rs.name AS registration_status_name,
               rc.code AS room_type_code, rc.name AS room_type_name, orc.name AS original_room_type_name,
               r.area, r.orders AS room_order, r.is_internal,
               CASE
                   WHEN br.status = 4 AND rd.has_room_night = 1 THEN 'X'
                   WHEN br.status = 1 AND rd.stay_date > br.arrival_date + INTERVAL GREATEST(CAST(COALESCE(br.ActutalNumOfDays, 0) AS SIGNED) - 1, 0) DAY THEN 'X'
                   ELSE NULL
               END AS no_show_late,
               CASE
                   WHEN rd.stay_date = v_system_date AND br.status = 1 AND br.arrival_date < br.departure_date
                        AND COALESCE(br.CheckoutDate, br.departure_date) = v_system_date THEN 2
                   WHEN br.status = 1 AND (
                        (br.arrival_date < br.departure_date AND rd.stay_date >= br.arrival_date AND rd.stay_date < br.departure_date)
                        OR (br.arrival_date = br.departure_date AND rd.stay_date = br.arrival_date AND rd.has_room_night = 1)
                        OR rd.has_room_night = 1
                   ) THEN 1
                   WHEN rd.stay_date < v_system_date AND br.status IN (1, 2, 100) AND rd.has_room_night = 1 THEN 1
                   WHEN rd.stay_date = v_system_date AND br.status IN (1, 2, 100) AND rd.has_room_night = 1 THEN 1
                   ELSE 0
               END AS inhouse_actual
        FROM booking_rooms AS br
        INNER JOIN room_days AS rd ON rd.id = br.id
        INNER JOIN bookings AS b ON b.id = br.booking_id AND b.deleted_at IS NULL
        INNER JOIN room_classes AS rc ON rc.id = br.room_class_id
        LEFT JOIN room_classes AS orc ON orc.id = CAST(SUBSTRING_INDEX(br.original_room_class_id, '-', 1) AS UNSIGNED)
        LEFT JOIN rooms AS r ON r.room_number = br.room_number
        LEFT JOIN companies AS c ON c.id = b.company_id
        LEFT JOIN registration_statuses AS rs ON rs.booking_status_id = b.registration_status_id
        WHERE br.deleted_at IS NULL
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
          AND COALESCE(rs.is_availability, 1) = 1
          AND NOT (br.status = 100 AND COALESCE(br.ActutalNumOfDays, 0) = 0)
          AND (br.status <> 4 OR rd.has_room_night = 1)
          AND (
              br.arrival_date <> br.departure_date
              OR (rd.stay_date = br.arrival_date AND rd.has_room_night = 1)
          )
          AND (p_area IS NULL OR p_area = '' OR r.area = p_area)
          AND (p_company_id IS NULL OR p_company_id = 0 OR b.company_id = p_company_id)
          AND (p_booking_id IS NULL OR p_booking_id = 0 OR b.id = p_booking_id)
          AND (p_room_class_id IS NULL OR p_room_class_id = 0 OR br.room_class_id = p_room_class_id)
          AND (p_registration_status_id IS NULL OR p_registration_status_id = 0 OR b.registration_status_id = p_registration_status_id)
          AND (
              (COALESCE(p_vat, 0) = 1 AND COALESCE(p_no_vat, 0) = 0 AND COALESCE(b.has_vat, 0) = 1)
              OR (COALESCE(p_vat, 0) = 0 AND COALESCE(p_no_vat, 0) = 1 AND COALESCE(b.has_vat, 0) = 0)
              OR (COALESCE(p_vat, 0) = COALESCE(p_no_vat, 0))
          )
          AND (
              (rd.stay_date < v_system_date AND rd.has_room_night = 1 AND br.status IN (1, 2, 4, 100))
              OR (rd.stay_date = v_system_date AND (
                  (br.arrival_date = br.departure_date AND rd.stay_date = br.arrival_date AND rd.has_room_night = 1 AND br.status IN (0, 1, 2, 4, 100))
                  OR (br.arrival_date < br.departure_date AND (
                      (br.status = 1 AND rd.stay_date >= br.arrival_date AND (rd.stay_date <= COALESCE(br.CheckoutDate, br.departure_date) OR rd.has_room_night = 1))
                      OR (br.status = 0 AND rd.stay_date >= br.arrival_date AND rd.stay_date < br.departure_date)
                      OR (br.status IN (2, 4, 100) AND rd.has_room_night = 1)
                  ))
              ))
              OR (rd.stay_date > v_system_date AND (
                  (br.arrival_date = br.departure_date AND rd.stay_date = br.arrival_date AND rd.has_room_night = 1 AND br.status IN (0, 1, 2, 4, 100))
                  OR (br.arrival_date < br.departure_date AND (
                      (br.status IN (0, 1) AND rd.stay_date >= br.arrival_date AND rd.stay_date < br.departure_date)
                      OR (br.status = 4 AND rd.has_room_night = 1)
                  ))
              ))
          )
    ),
    eligible AS (
        SELECT *
        FROM base_eligible
        WHERE COALESCE(p_actual, 0) = 0 OR inhouse_actual IN (1, 2)
    ),
    child_links AS (
        SELECT
            brc.booking_child_id,
            brc.booking_room_id,
            MAX(brc.status) AS link_status
        FROM booking_room_children AS brc
        GROUP BY brc.booking_child_id, brc.booking_room_id
    ),
    child_room_map AS (
        SELECT
            cl.booking_child_id,
            cl.booking_room_id,
            cl.link_status AS eff_status
        FROM child_links AS cl
        UNION ALL
        SELECT
            bc0.id AS booking_child_id,
            bc0.booking_room_id,
            bc0.child_status AS eff_status
        FROM booking_children AS bc0
        WHERE bc0.booking_room_id IS NOT NULL
          AND NOT EXISTS (
              SELECT 1 FROM booking_room_children AS brc0 WHERE brc0.booking_child_id = bc0.id
          )
    ),
    stay_rows AS (
        SELECT DATE_FORMAT(e.stay_date, '%d/%m/%Y') AS StayDateGroup,
               CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), e.booking_id, ' - ', e.booking_name) AS Booking,
               CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), e.booking_id) AS BookingCode,
               e.booking_id AS BookingId,
               e.booking_id AS RegisterId,
               e.id AS RentalRoomId,
               CASE WHEN g.is_primary = 1 THEN COALESCE(e.room_number, '') ELSE NULL END AS Room,
               CASE WHEN g.is_primary = 1 THEN e.room_type_code ELSE NULL END AS RoomTypeCode,
               CASE WHEN g.is_primary = 1 THEN e.room_type_name ELSE NULL END AS RoomType,
               CASE WHEN g.is_primary = 1 THEN e.original_room_type_name ELSE NULL END AS RoomTypeOriginal,
               TRIM(CONCAT_WS(' ', NULLIF(gu.title, ''), gu.full_name)) AS GuestName,
               CONCAT(DATE_FORMAT(e.arrival_date, '%d/%m/%Y'), IF(e.arrival_time IS NULL, '', CONCAT(' - ', TIME_FORMAT(e.arrival_time, '%H:%i')))) AS ArrivalDate,
               CONCAT(DATE_FORMAT(e.departure_date, '%d/%m/%Y'), IF(e.departure_time IS NULL, '', CONCAT(' - ', TIME_FORMAT(e.departure_time, '%H:%i')))) AS DepartureDate,
               DATE_FORMAT(e.CheckoutDate, '%d/%m/%Y') AS ActualDepartureDate,
               CASE WHEN g.is_primary = 1 THEN e.extra_bed_qty ELSE NULL END AS ExtraBed,
               CASE WHEN g.is_primary = 1 THEN e.ActutalNumOfDays ELSE NULL END AS RoomNight,
               CASE WHEN g.is_primary = 1 THEN COALESCE(e.adults, 0) ELSE NULL END AS Adult,
               CASE WHEN g.is_primary = 1 THEN COALESCE(e.babies, 0) ELSE NULL END AS Infant,
               CASE WHEN g.is_primary = 1 THEN COALESCE(e.children_qty, 0) ELSE NULL END AS Child,
               CASE WHEN g.is_primary = 1 THEN COALESCE(e.children_qty, 0) + COALESCE(e.babies, 0) ELSE 0 END AS ChildTotal,
               CASE WHEN g.is_primary = 1 THEN COALESCE(e.children_qty, 0) + COALESCE(e.babies, 0) ELSE NULL END AS ChildTotalDisplay,
               CASE WHEN g.is_primary = 1 THEN CONCAT(COALESCE(e.adults, 0), ' / ', COALESCE(e.children_qty, 0) + COALESCE(e.babies, 0)) ELSE NULL END AS AdultChild,
               CASE WHEN g.is_primary = 1 AND COALESCE(p_show_room_rate, 0) = 1 THEN e.night_rate ELSE NULL END AS Rate,
               CASE WHEN COALESCE(p_show_detail, 0) = 1 THEN e.no_show_late ELSE NULL END AS NoShowLate,
               CASE WHEN g.is_primary = 1 THEN NULLIF(CONCAT_WS(', ',
                   NULLIF((
                       SELECT GROUP_CONCAT(sr.code ORDER BY sr.sort_order, sr.code SEPARATOR ', ')
                       FROM booking_room_special_requests AS brsr
                       INNER JOIN special_requests AS sr ON sr.id = brsr.special_request_id
                       WHERE brsr.booking_room_id = e.id
                         AND sr.code <> 'BF'
                   ), ''),
                   IF(COALESCE(g.breakfast, e.breakfast, 0) = 1, 'BF', NULL)
               ), '') ELSE NULL END AS Special,
               COALESCE(NULLIF(e.room_note, ''), e.booking_note) AS Note,
               TRIM(COALESCE(e.booking_note, '')) AS BookingNote,
               COALESCE(e.company_id, 0) AS CompanyId,
               e.company_name AS Company,
               e.registration_status_name AS BookingStatusName,
               g.is_primary AS IsMainGuest,
               e.inhouse_actual AS InhouseActual,
               e.room_type_code AS SummaryRoomTypeCode,
               e.room_order AS RoomOrder,
               e.stay_date AS StayDateSort
        FROM eligible AS e
        INNER JOIN booking_room_guests AS g ON g.booking_room_id = e.id AND g.status IN (0, 1, 2, 4, 100)
        INNER JOIN guests AS gu ON gu.id = g.guest_id
        LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings AS hs0)
        WHERE (COALESCE(p_show_main_guest, 1) = 0 OR g.is_primary = 1)

        UNION ALL

        SELECT DATE_FORMAT(e.stay_date, '%d/%m/%Y'),
               CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), e.booking_id, ' - ', e.booking_name),
               CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), e.booking_id),
               e.booking_id,
               e.booking_id,
               e.id,
               NULL,
               NULL,
               NULL,
               NULL,
               TRIM(CONCAT_WS(' ', NULLIF(ch.title, ''), ch.full_name)),
               CONCAT(DATE_FORMAT(e.arrival_date, '%d/%m/%Y'), IF(e.arrival_time IS NULL, '', CONCAT(' - ', TIME_FORMAT(e.arrival_time, '%H:%i')))),
               CONCAT(DATE_FORMAT(e.departure_date, '%d/%m/%Y'), IF(e.departure_time IS NULL, '', CONCAT(' - ', TIME_FORMAT(e.departure_time, '%H:%i')))),
               NULL,
               NULL,
               NULL,
               NULL,
               NULL,
               NULL,
               0,
               NULL,
               NULL,
               NULL,
               NULL,
               NULL,
               NULL,
               TRIM(COALESCE(e.booking_note, '')),
               COALESCE(e.company_id, 0),
               e.company_name,
               NULL,
               -1,
               e.inhouse_actual,
               e.room_type_code,
               e.room_order,
               e.stay_date
        FROM eligible AS e
        INNER JOIN child_room_map AS crm ON crm.booking_room_id = e.id AND crm.eff_status IN (0, 1, 2, 4, 100)
        INNER JOIN booking_children AS ch ON ch.id = crm.booking_child_id
        LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings AS hs0)
        WHERE COALESCE(p_show_main_guest, 1) = 0
    ),
    room_type_totals AS (
        SELECT SummaryRoomTypeCode, COUNT(DISTINCT RentalRoomId) AS room_count
        FROM stay_rows
        WHERE IsMainGuest = 1
        GROUP BY SummaryRoomTypeCode
    ),
    room_total AS (
        SELECT COUNT(DISTINCT RentalRoomId) AS room_count
        FROM stay_rows
        WHERE IsMainGuest = 1
    )
    SELECT stay_rows.*,
           ROUND(COALESCE(room_type_totals.room_count * 100 / NULLIF(room_total.room_count, 0), 0), 2) AS RoomTypePercent
    FROM stay_rows
    LEFT JOIN room_type_totals ON room_type_totals.SummaryRoomTypeCode = stay_rows.SummaryRoomTypeCode
    CROSS JOIN room_total
    ORDER BY stay_rows.StayDateSort, stay_rows.CompanyId, stay_rows.BookingId, stay_rows.RoomOrder, stay_rows.RentalRoomId, stay_rows.IsMainGuest DESC, stay_rows.GuestName;
END
SQL);
    }

    private function createCheckedInGuestsProcedure(): void
    {
        DB::unprepared('DROP PROCEDURE IF EXISTS `rpt_checked_in_guests`');
        DB::unprepared(<<<'SQL'
CREATE PROCEDURE `rpt_checked_in_guests`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_order_by VARCHAR(20),
    IN p_company_id BIGINT,
    IN p_booking_id BIGINT,
    IN p_show_note TINYINT
)
    READS SQL DATA
BEGIN
    /* MySQL mapping of ProVista sp_144 with children/babies, timestamps, and Wave 2 display fields. */
    WITH child_links AS (
        SELECT
            brc.booking_child_id,
            brc.booking_room_id,
            MAX(brc.status) AS link_status,
            MIN(brc.actual_arrival_date) AS actual_arrival_date,
            MIN(brc.actual_arrival_time) AS actual_arrival_time,
            MAX(brc.actual_checkout_date) AS actual_checkout_date,
            MAX(brc.actual_checkout_time) AS actual_checkout_time
        FROM booking_room_children AS brc
        GROUP BY brc.booking_child_id, brc.booking_room_id
    ),
    child_room_map AS (
        SELECT
            cl.booking_child_id,
            cl.booking_room_id,
            cl.link_status AS eff_status,
            cl.actual_arrival_date,
            cl.actual_arrival_time,
            cl.actual_checkout_date,
            cl.actual_checkout_time
        FROM child_links AS cl
        UNION ALL
        SELECT
            bc0.id AS booking_child_id,
            bc0.booking_room_id,
            bc0.child_status AS eff_status,
            NULL AS actual_arrival_date,
            NULL AS actual_arrival_time,
            NULL AS actual_checkout_date,
            NULL AS actual_checkout_time
        FROM booking_children AS bc0
        WHERE bc0.booking_room_id IS NOT NULL
          AND NOT EXISTS (
              SELECT 1 FROM booking_room_children AS brc0 WHERE brc0.booking_child_id = bc0.id
          )
    ),
    combined_src AS (
        SELECT
            CONCAT('G:', brg.guest_id) AS PersonKey,
            CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), b.id) AS BookingCode,
            b.id AS BookingId,
            CAST(b.id AS CHAR) AS BookingGroupKey,
            b.company_id AS CompanyId,
            br.id AS RentalRoomId,
            brg.guest_id AS CustomerId,
            COALESCE(b.booking_name, '') AS BookingName,
            COALESCE(br.room_number, '') AS Room,
            COALESCE(rc.code, '') AS RoomTypeCode,
            TRIM(CONCAT_WS(' ', NULLIF(g.title, ''), g.full_name)) AS GuestName,
            COALESCE(g.title, '') AS Title,
            COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date) AS ArrivalDateRaw,
            COALESCE(brg.actual_arrival_time, br.arrival_time) AS ArrivalTimeRaw,
            CASE
                WHEN br.status = 2 THEN COALESCE(brg.actual_checkout_date, br.CheckoutDate, br.departure_date)
                ELSE COALESCE(br.departure_date, br.CheckoutDate)
            END AS DepartureDateRaw,
            CASE
                WHEN br.status = 2 THEN COALESCE(brg.actual_checkout_time, br.CheckoutTime, br.departure_time)
                ELSE COALESCE(br.departure_time, br.CheckoutTime)
            END AS DepartureTimeRaw,
            COALESCE(br.actual_arrival_date, br.arrival_date) AS RoomArrivalDateSort,
            CASE
                WHEN br.status = 2 THEN COALESCE(br.CheckoutDate, br.departure_date)
                ELSE COALESCE(br.departure_date, br.CheckoutDate)
            END AS RoomDepartureDateSort,
            COALESCE(CASE WHEN br.status = 2 THEN br.CheckoutTime END, br.departure_time, '00:00:00') AS RoomCheckoutTimeSort,
            COALESCE(br.ActutalNumOfDays, 0) AS NumOfDays,
            COALESCE(NULLIF(g.nationality_code, ''), '') AS Nationality,
            COALESCE(NULLIF(nat.nationality_name_en, ''), NULLIF(nat.nationality_name, ''), NULLIF(g.nationality_code, ''), '') AS NationalityName,
            TRIM(COALESCE(b.note, '')) AS BookingNote,
            TRIM(COALESCE(br.note, '')) AS RoomNote,
            br.status AS Status,
            br.CheckoutDate,
            brg.is_primary AS IsMainGuest,
            COALESCE(r.orders, 999999) AS RoomOrder
        FROM booking_rooms AS br
        INNER JOIN bookings AS b ON b.id = br.booking_id AND b.deleted_at IS NULL
        INNER JOIN booking_room_guests AS brg ON brg.booking_room_id = br.id AND brg.status IN (0, 1, 2, 5, 100, 101, 102)
        INNER JOIN guests AS g ON g.id = brg.guest_id
        LEFT JOIN room_classes AS rc ON rc.id = br.room_class_id
        LEFT JOIN rooms AS r ON r.room_number = br.room_number
        LEFT JOIN nationalities AS nat ON nat.id = (
            SELECT n2.id FROM nationalities AS n2
            WHERE n2.nationality_id = g.nationality_code OR n2.nationality_code = g.nationality_code
            ORDER BY (n2.nationality_id = g.nationality_code) DESC, n2.id
            LIMIT 1
        )
        LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings AS hs0)
        WHERE br.deleted_at IS NULL
          AND br.status IN (1, 2, 5, 100, 101, 102)
          AND ((br.status = 100 AND COALESCE(br.ActutalNumOfDays, 0) <> 0) OR br.status <> 100)
          AND br.id IN (
              SELECT DISTINCT eligible_room.id
              FROM booking_rooms AS eligible_room
              INNER JOIN booking_room_guests AS eligible_guest ON eligible_guest.booking_room_id = eligible_room.id
              WHERE eligible_room.deleted_at IS NULL
                AND eligible_guest.guest_id IN (
                    SELECT qualifying_guest.guest_id
                    FROM booking_rooms AS qualifying_room
                    INNER JOIN bookings AS qualifying_booking ON qualifying_booking.id = qualifying_room.booking_id AND qualifying_booking.deleted_at IS NULL
                    INNER JOIN booking_room_guests AS qualifying_guest ON qualifying_guest.booking_room_id = qualifying_room.id
                    WHERE qualifying_room.deleted_at IS NULL
                      AND qualifying_room.status IN (1, 2, 5, 100, 101, 102)
                      AND COALESCE(qualifying_guest.actual_arrival_date, qualifying_room.actual_arrival_date, qualifying_room.arrival_date) BETWEEN p_from_date AND p_to_date
                      AND (p_company_id IS NULL OR p_company_id = 0 OR qualifying_booking.company_id = p_company_id)
                      AND (p_booking_id IS NULL OR p_booking_id = 0 OR qualifying_booking.id = p_booking_id)
                )
          )

        UNION ALL

        SELECT
            CONCAT('C:', bc.id) AS PersonKey,
            CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), b.id) AS BookingCode,
            b.id AS BookingId,
            CAST(b.id AS CHAR) AS BookingGroupKey,
            b.company_id AS CompanyId,
            br.id AS RentalRoomId,
            bc.id AS CustomerId,
            COALESCE(b.booking_name, '') AS BookingName,
            COALESCE(br.room_number, '') AS Room,
            COALESCE(rc.code, '') AS RoomTypeCode,
            TRIM(CONCAT_WS(' ', NULLIF(bc.title, ''), bc.full_name)) AS GuestName,
            COALESCE(bc.title, '') AS Title,
            COALESCE(crm.actual_arrival_date, br.actual_arrival_date, br.arrival_date) AS ArrivalDateRaw,
            COALESCE(crm.actual_arrival_time, br.arrival_time) AS ArrivalTimeRaw,
            CASE
                WHEN br.status = 2 THEN COALESCE(crm.actual_checkout_date, br.CheckoutDate, br.departure_date)
                ELSE COALESCE(br.departure_date, br.CheckoutDate)
            END AS DepartureDateRaw,
            CASE
                WHEN br.status = 2 THEN COALESCE(crm.actual_checkout_time, br.CheckoutTime, br.departure_time)
                ELSE COALESCE(br.departure_time, br.CheckoutTime)
            END AS DepartureTimeRaw,
            COALESCE(br.actual_arrival_date, br.arrival_date) AS RoomArrivalDateSort,
            CASE
                WHEN br.status = 2 THEN COALESCE(br.CheckoutDate, br.departure_date)
                ELSE COALESCE(br.departure_date, br.CheckoutDate)
            END AS RoomDepartureDateSort,
            COALESCE(CASE WHEN br.status = 2 THEN br.CheckoutTime END, br.departure_time, '00:00:00') AS RoomCheckoutTimeSort,
            COALESCE(br.ActutalNumOfDays, 0) AS NumOfDays,
            COALESCE(NULLIF(bc.nationality_code, ''), '') AS Nationality,
            COALESCE(NULLIF(nat.nationality_name_en, ''), NULLIF(nat.nationality_name, ''), NULLIF(bc.nationality_code, ''), '') AS NationalityName,
            TRIM(COALESCE(b.note, '')) AS BookingNote,
            TRIM(COALESCE(br.note, '')) AS RoomNote,
            br.status AS Status,
            br.CheckoutDate,
            -1 AS IsMainGuest,
            COALESCE(r.orders, 999999) AS RoomOrder
        FROM booking_rooms AS br
        INNER JOIN bookings AS b ON b.id = br.booking_id AND b.deleted_at IS NULL
        INNER JOIN child_room_map AS crm ON crm.booking_room_id = br.id AND crm.eff_status IN (0, 1, 2, 5, 100, 101, 102)
        INNER JOIN booking_children AS bc ON bc.id = crm.booking_child_id
        LEFT JOIN room_classes AS rc ON rc.id = br.room_class_id
        LEFT JOIN rooms AS r ON r.room_number = br.room_number
        LEFT JOIN nationalities AS nat ON nat.id = (
            SELECT n2.id FROM nationalities AS n2
            WHERE n2.nationality_id = bc.nationality_code OR n2.nationality_code = bc.nationality_code
            ORDER BY (n2.nationality_id = bc.nationality_code) DESC, n2.id
            LIMIT 1
        )
        LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings AS hs0)
        WHERE br.deleted_at IS NULL
          AND br.status IN (1, 2, 5, 100, 101, 102)
          AND ((br.status = 100 AND COALESCE(br.ActutalNumOfDays, 0) <> 0) OR br.status <> 100)
          AND (p_company_id IS NULL OR p_company_id = 0 OR b.company_id = p_company_id)
          AND (p_booking_id IS NULL OR p_booking_id = 0 OR b.id = p_booking_id)
          AND COALESCE(crm.actual_arrival_date, br.actual_arrival_date, br.arrival_date) BETWEEN p_from_date AND p_to_date
    ),
    deduped AS (
        SELECT
            ROW_NUMBER() OVER (PARTITION BY cs.BookingId, cs.PersonKey ORDER BY cs.ArrivalDateRaw, cs.RentalRoomId) AS row_num,
            cs.*
        FROM combined_src AS cs
    ),
    filtered AS (
        SELECT
            d.*,
            CASE WHEN p_from_date <> p_to_date THEN DATE_FORMAT(d.ArrivalDateRaw, '%Y-%m-%d') ELSE '' END AS ArrivalDateGroup,
            DATE_FORMAT(d.ArrivalDateRaw, '%d/%m/%Y') AS ArrivalDateLabel
        FROM deduped AS d
        WHERE d.row_num = 1
          AND (p_company_id IS NULL OR p_company_id = 0 OR d.CompanyId = p_company_id)
          AND (p_booking_id IS NULL OR p_booking_id = 0 OR d.BookingId = p_booking_id)
          AND d.ArrivalDateRaw BETWEEN p_from_date AND p_to_date
          AND NOT EXISTS (
              SELECT 1 FROM booking_rooms AS moved_from
              WHERE moved_from.move_room = d.RentalRoomId
                AND moved_from.status = 100
                AND moved_from.CheckoutDate BETWEEN p_from_date AND p_to_date
                AND COALESCE(moved_from.ActutalNumOfDays, 0) <> 0
                AND moved_from.deleted_at IS NULL
          )
    ),
    sequenced AS (
        SELECT
            ROW_NUMBER() OVER (
                PARTITION BY f.RentalRoomId, f.ArrivalDateGroup
                ORDER BY f.IsMainGuest DESC, f.GuestName ASC, f.PersonKey ASC
            ) AS room_guest_seq,
            f.*
        FROM filtered AS f
    )
    SELECT
        'Y' AS UsedTo,
        CASE
            WHEN s.Title IN ('Mr.', 'Dr.') THEN 'M'
            ELSE 'F'
        END AS Gender,
        s.BookingCode,
        CASE WHEN s.room_guest_seq = 1 THEN s.BookingCode ELSE '' END AS BookingCodeDisplay,
        s.BookingId,
        s.BookingGroupKey,
        s.CompanyId,
        s.RentalRoomId,
        s.CustomerId,
        s.BookingName,
        CASE WHEN s.room_guest_seq = 1 THEN s.BookingName ELSE '' END AS BookingNameDisplay,
        s.Room,
        CASE WHEN s.room_guest_seq = 1 THEN s.Room ELSE '' END AS RoomDisplay,
        s.RoomTypeCode,
        s.RoomTypeCode AS RoomType,
        CASE WHEN s.room_guest_seq = 1 THEN s.RoomTypeCode ELSE '' END AS RoomTypeDisplay,
        s.GuestName,
        s.GuestName AS Guest,
        s.Title,
        s.ArrivalDateRaw,
        s.ArrivalDateGroup,
        s.ArrivalDateLabel,
        TRIM(CONCAT(
            DATE_FORMAT(s.ArrivalDateRaw, '%d/%m/%Y'),
            IF(s.ArrivalTimeRaw IS NULL, '', CONCAT(' ', TIME_FORMAT(s.ArrivalTimeRaw, '%H:%i')))
        )) AS ActualArrivalDate,
        TRIM(CONCAT(
            DATE_FORMAT(s.ArrivalDateRaw, '%d/%m/%Y'),
            IF(s.ArrivalTimeRaw IS NULL, '', CONCAT(' ', TIME_FORMAT(s.ArrivalTimeRaw, '%H:%i')))
        )) AS ArrivalDate,
        TRIM(CONCAT(
            DATE_FORMAT(s.DepartureDateRaw, '%d/%m/%Y'),
            IF(s.DepartureTimeRaw IS NULL, '', CONCAT(' ', TIME_FORMAT(s.DepartureTimeRaw, '%H:%i')))
        )) AS DepartureDate,
        s.NumOfDays,
        s.NumOfDays AS RoomNight,
        CASE WHEN s.room_guest_seq = 1 THEN CAST(s.NumOfDays AS CHAR) ELSE '' END AS NumOfDaysDisplay,
        s.Nationality,
        s.NationalityName,
        s.BookingNote,
        s.RoomNote,
        s.RoomNote AS Note,
        s.Status,
        s.CheckoutDate,
        s.IsMainGuest,
        s.RoomOrder
    FROM sequenced AS s
    ORDER BY
        s.ArrivalDateGroup ASC,
        CASE WHEN p_order_by = 'ArrivalDate' THEN s.RoomArrivalDateSort END DESC,
        CASE WHEN p_order_by = 'Room' THEN CAST(NULLIF(s.Room, '') AS UNSIGNED) END ASC,
        CASE WHEN p_order_by = 'Room' THEN s.Room END ASC,
        CASE WHEN p_order_by = 'DepartureDate' THEN s.RoomDepartureDateSort END DESC,
        CASE WHEN p_order_by = 'OpenTimeDi' THEN s.RoomCheckoutTimeSort END ASC,
        s.BookingId ASC,
        s.RoomOrder ASC,
        s.RentalRoomId ASC,
        s.IsMainGuest DESC,
        s.GuestName ASC,
        s.PersonKey ASC;
END
SQL);
    }

    private function createCheckedOutGuestsProcedure(): void
    {
        DB::unprepared('DROP PROCEDURE IF EXISTS `rpt_checked_out_guests`');
        DB::unprepared(<<<'SQL'
CREATE PROCEDURE `rpt_checked_out_guests`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_order_by VARCHAR(20),
    IN p_company_id BIGINT,
    IN p_booking_id BIGINT,
    IN p_show_note TINYINT
)
    READS SQL DATA
BEGIN
    /* MySQL mapping of ProVista sp_149 mirroring Wave 2 checked-in layout with children/babies and nationality counters. */
    WITH child_links AS (
        SELECT
            brc.booking_child_id,
            brc.booking_room_id,
            MAX(brc.status) AS link_status,
            MIN(brc.actual_arrival_date) AS actual_arrival_date,
            MIN(brc.actual_arrival_time) AS actual_arrival_time,
            MAX(brc.actual_checkout_date) AS actual_checkout_date,
            MAX(brc.actual_checkout_time) AS actual_checkout_time,
            MAX(brc.checkin_by) AS checkin_by,
            MAX(brc.checkout_by) AS checkout_by
        FROM booking_room_children AS brc
        GROUP BY brc.booking_child_id, brc.booking_room_id
    ),
    child_room_map AS (
        SELECT
            cl.booking_child_id,
            cl.booking_room_id,
            cl.link_status AS eff_status,
            cl.actual_arrival_date,
            cl.actual_arrival_time,
            cl.actual_checkout_date,
            cl.actual_checkout_time,
            cl.checkin_by,
            cl.checkout_by
        FROM child_links AS cl
        UNION ALL
        SELECT
            bc0.id AS booking_child_id,
            bc0.booking_room_id,
            bc0.child_status AS eff_status,
            NULL AS actual_arrival_date,
            NULL AS actual_arrival_time,
            NULL AS actual_checkout_date,
            NULL AS actual_checkout_time,
            NULL AS checkin_by,
            NULL AS checkout_by
        FROM booking_children AS bc0
        WHERE bc0.booking_room_id IS NOT NULL
          AND NOT EXISTS (
              SELECT 1 FROM booking_room_children AS brc0 WHERE brc0.booking_child_id = bc0.id
          )
    ),
    combined_src AS (
        SELECT
            CONCAT('G:', brg.guest_id) AS PersonKey,
            CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), b.id) AS BookingCode,
            b.id AS BookingId,
            CAST(b.id AS CHAR) AS BookingGroupKey,
            br.id AS RentalRoomId,
            brg.guest_id AS CustomerId,
            brg.status AS Status,
            COALESCE(brg.actual_checkout_date, br.CheckoutDate, br.departure_date) AS CheckoutDateRaw,
            COALESCE(brg.actual_checkout_date, br.CheckoutDate, br.departure_date) AS DepartureDateRaw,
            COALESCE(brg.actual_checkout_time, br.CheckoutTime, br.departure_time) AS DepartureTimeRaw,
            COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date) AS ArrivalDateRaw,
            COALESCE(brg.actual_arrival_time, br.arrival_time) AS ArrivalTimeRaw,
            COALESCE(br.actual_arrival_date, br.arrival_date) AS RoomArrivalDateSort,
            COALESCE(br.CheckoutDate, br.departure_date) AS RoomDepartureDateSort,
            COALESCE(br.CheckoutTime, br.departure_time, '00:00:00') AS RoomCheckoutTimeSort,
            brg.checkin_by AS UserCheckin,
            brg.checkout_by AS UserCheckout,
            COALESCE(g.title, '') AS Title,
            TRIM(CONCAT_WS(' ', NULLIF(g.title, ''), g.full_name)) AS GuestName,
            COALESCE(NULLIF(g.nationality_code, ''), '') AS Nationality,
            COALESCE(NULLIF(nat.nationality_name_en, ''), NULLIF(nat.nationality_name, ''), NULLIF(g.nationality_code, ''), '') AS NationalityName,
            g.passport_number AS Passport,
            g.dob AS Birthday,
            g.address AS Address,
            g.phone AS Phone,
            g.email AS Email,
            g.id_issue_date AS IssueDate,
            g.visa_no AS Visa,
            g.visa_expiry_date AS VisaDate,
            COALESCE(br.ActutalNumOfDays, 0) AS NumOfDays,
            COALESCE(br.room_number, '') AS Room,
            COALESCE(br.adults, 0) AS Adult,
            COALESCE(br.children_qty, 0) AS Child,
            COALESCE(br.extra_bed_qty, 0) AS ExtraBed,
            COALESCE(br.rate, 0) AS Rate,
            br.rate_code AS RoomRateCode,
            br.breakfast AS BreakfastRoom,
            br.RoomKind AS RoomKind,
            COALESCE(rc.code, '') AS RoomTypeCode,
            COALESCE(b.booking_name, '') AS BookingName,
            b.contact_name AS Contact,
            c.name AS Company,
            b.company_id AS CompanyId,
            br.status AS GroupStatus,
            COALESCE(r.orders, 999999) AS RoomOrder,
            TRIM(COALESCE(b.note, '')) AS BookingNote,
            TRIM(COALESCE(br.note, '')) AS RoomNote,
            br.move_room AS MoveRoom,
            br.reason AS Description,
            br.created_at AS CreatedDate,
            TIME(br.created_at) AS CreatedHour,
            brg.is_primary AS IsMainGuest
        FROM booking_room_guests AS brg
        INNER JOIN booking_rooms AS br ON br.id = brg.booking_room_id AND br.deleted_at IS NULL
        INNER JOIN bookings AS b ON b.id = br.booking_id AND b.deleted_at IS NULL
        INNER JOIN guests AS g ON g.id = brg.guest_id
        LEFT JOIN room_classes AS rc ON rc.id = br.room_class_id
        LEFT JOIN rooms AS r ON r.room_number = br.room_number
        LEFT JOIN companies AS c ON c.id = b.company_id
        LEFT JOIN nationalities AS nat ON nat.id = (
            SELECT n2.id FROM nationalities AS n2
            WHERE n2.nationality_id = g.nationality_code OR n2.nationality_code = g.nationality_code
            ORDER BY (n2.nationality_id = g.nationality_code) DESC, n2.id
            LIMIT 1
        )
        LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings AS hs0)
        WHERE brg.status = 2
          AND br.status NOT IN (3, 4)
          AND DATE(COALESCE(brg.actual_checkout_date, br.CheckoutDate, br.departure_date)) BETWEEN p_from_date AND p_to_date
          AND (p_company_id IS NULL OR p_company_id = 0 OR b.company_id = p_company_id)
          AND (p_booking_id IS NULL OR p_booking_id = 0 OR b.id = p_booking_id)
          AND COALESCE(r.is_internal, 0) = 0

        UNION ALL

        SELECT
            CONCAT('C:', bc.id) AS PersonKey,
            CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), b.id) AS BookingCode,
            b.id AS BookingId,
            CAST(b.id AS CHAR) AS BookingGroupKey,
            br.id AS RentalRoomId,
            bc.id AS CustomerId,
            COALESCE(crm.eff_status, 2) AS Status,
            COALESCE(crm.actual_checkout_date, br.CheckoutDate, br.departure_date) AS CheckoutDateRaw,
            COALESCE(crm.actual_checkout_date, br.CheckoutDate, br.departure_date) AS DepartureDateRaw,
            COALESCE(crm.actual_checkout_time, br.CheckoutTime, br.departure_time) AS DepartureTimeRaw,
            COALESCE(crm.actual_arrival_date, br.actual_arrival_date, br.arrival_date) AS ArrivalDateRaw,
            COALESCE(crm.actual_arrival_time, br.arrival_time) AS ArrivalTimeRaw,
            COALESCE(br.actual_arrival_date, br.arrival_date) AS RoomArrivalDateSort,
            COALESCE(br.CheckoutDate, br.departure_date) AS RoomDepartureDateSort,
            COALESCE(br.CheckoutTime, br.departure_time, '00:00:00') AS RoomCheckoutTimeSort,
            crm.checkin_by AS UserCheckin,
            crm.checkout_by AS UserCheckout,
            COALESCE(bc.title, '') AS Title,
            TRIM(CONCAT_WS(' ', NULLIF(bc.title, ''), bc.full_name)) AS GuestName,
            COALESCE(NULLIF(bc.nationality_code, ''), '') AS Nationality,
            COALESCE(NULLIF(nat.nationality_name_en, ''), NULLIF(nat.nationality_name, ''), NULLIF(bc.nationality_code, ''), '') AS NationalityName,
            bc.passport_number AS Passport,
            bc.dob AS Birthday,
            bc.address AS Address,
            bc.phone AS Phone,
            bc.email AS Email,
            bc.id_issue_date AS IssueDate,
            bc.visa_no AS Visa,
            bc.visa_expiry_date AS VisaDate,
            COALESCE(br.ActutalNumOfDays, 0) AS NumOfDays,
            COALESCE(br.room_number, '') AS Room,
            COALESCE(br.adults, 0) AS Adult,
            COALESCE(br.children_qty, 0) AS Child,
            COALESCE(br.extra_bed_qty, 0) AS ExtraBed,
            COALESCE(br.rate, 0) AS Rate,
            br.rate_code AS RoomRateCode,
            br.breakfast AS BreakfastRoom,
            br.RoomKind AS RoomKind,
            COALESCE(rc.code, '') AS RoomTypeCode,
            COALESCE(b.booking_name, '') AS BookingName,
            b.contact_name AS Contact,
            c.name AS Company,
            b.company_id AS CompanyId,
            br.status AS GroupStatus,
            COALESCE(r.orders, 999999) AS RoomOrder,
            TRIM(COALESCE(b.note, '')) AS BookingNote,
            TRIM(COALESCE(br.note, '')) AS RoomNote,
            br.move_room AS MoveRoom,
            br.reason AS Description,
            br.created_at AS CreatedDate,
            TIME(br.created_at) AS CreatedHour,
            -1 AS IsMainGuest
        FROM booking_rooms AS br
        INNER JOIN bookings AS b ON b.id = br.booking_id AND b.deleted_at IS NULL
        INNER JOIN child_room_map AS crm ON crm.booking_room_id = br.id AND crm.eff_status IN (1, 2)
        INNER JOIN booking_children AS bc ON bc.id = crm.booking_child_id
        LEFT JOIN room_classes AS rc ON rc.id = br.room_class_id
        LEFT JOIN rooms AS r ON r.room_number = br.room_number
        LEFT JOIN companies AS c ON c.id = b.company_id
        LEFT JOIN nationalities AS nat ON nat.id = (
            SELECT n2.id FROM nationalities AS n2
            WHERE n2.nationality_id = bc.nationality_code OR n2.nationality_code = bc.nationality_code
            ORDER BY (n2.nationality_id = bc.nationality_code) DESC, n2.id
            LIMIT 1
        )
        LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings AS hs0)
        WHERE br.deleted_at IS NULL
          AND br.status NOT IN (3, 4)
          AND (crm.eff_status = 2 OR br.status = 2)
          AND DATE(COALESCE(crm.actual_checkout_date, br.CheckoutDate, br.departure_date)) BETWEEN p_from_date AND p_to_date
          AND (p_company_id IS NULL OR p_company_id = 0 OR b.company_id = p_company_id)
          AND (p_booking_id IS NULL OR p_booking_id = 0 OR b.id = p_booking_id)
          AND COALESCE(r.is_internal, 0) = 0
    ),
    prepared AS (
        SELECT
            cs.*,
            CASE WHEN p_from_date <> p_to_date THEN DATE_FORMAT(cs.CheckoutDateRaw, '%Y-%m-%d') ELSE '' END AS CheckoutDateGroup,
            DATE_FORMAT(cs.CheckoutDateRaw, '%d/%m/%Y') AS CheckoutDateDisplay,
            UPPER(TRIM(COALESCE(cs.Nationality, ''))) AS nat_norm
        FROM combined_src AS cs
    ),
    sequenced AS (
        SELECT
            ROW_NUMBER() OVER (
                PARTITION BY p.RentalRoomId, p.CheckoutDateGroup
                ORDER BY p.IsMainGuest DESC, p.GuestName ASC, p.PersonKey ASC
            ) AS room_guest_seq,
            p.*
        FROM prepared AS p
    )
    SELECT
        s.BookingCode,
        CASE WHEN s.room_guest_seq = 1 THEN s.BookingCode ELSE '' END AS BookingCodeDisplay,
        s.BookingId,
        s.BookingGroupKey,
        s.RentalRoomId,
        s.CustomerId,
        s.Status,
        s.CheckoutDateRaw AS CheckoutDate,
        s.CheckoutDateGroup,
        s.CheckoutDateDisplay,
        TIME_FORMAT(s.DepartureTimeRaw, '%H:%i') AS CheckoutTime,
        NULL AS PositionId,
        s.UserCheckin,
        s.UserCheckout,
        s.Title,
        NULL AS Position,
        s.GuestName AS Guest,
        s.GuestName,
        s.RoomNote,
        s.RoomNote AS NoteMoi,
        s.RoomNote AS Note,
        s.BookingNote,
        s.BookingNote AS NoteDangKy,
        NULL AS Country,
        s.Nationality,
        s.NationalityName,
        CASE WHEN s.nat_norm IN ('VN', 'VNM', 'VIETNAM', 'VIỆT NAM') THEN 1 ELSE 0 END AS IsVietnamese,
        CASE
            WHEN s.nat_norm = '' OR s.nat_norm IN ('---', 'N/A', 'UNKNOWN') THEN 0
            WHEN s.nat_norm IN ('VN', 'VNM', 'VIETNAM', 'VIỆT NAM') THEN 0
            ELSE 1
        END AS IsForeign,
        CASE WHEN s.nat_norm = '' OR s.nat_norm IN ('---', 'N/A', 'UNKNOWN') THEN 1 ELSE 0 END AS IsOther,
        s.Passport,
        s.Birthday,
        s.Address,
        s.Phone,
        NULL AS Fax,
        s.Email,
        s.IssueDate,
        s.Visa,
        s.VisaDate,
        TRIM(CONCAT(
            DATE_FORMAT(s.ArrivalDateRaw, '%d/%m/%Y'),
            IF(s.ArrivalTimeRaw IS NULL, '', CONCAT(' ', TIME_FORMAT(s.ArrivalTimeRaw, '%H:%i')))
        )) AS ArrivalDate,
        TRIM(CONCAT(
            DATE_FORMAT(s.ArrivalDateRaw, '%d/%m/%Y'),
            IF(s.ArrivalTimeRaw IS NULL, '', CONCAT(' ', TIME_FORMAT(s.ArrivalTimeRaw, '%H:%i')))
        )) AS ActualArrivalDate,
        s.ArrivalTimeRaw AS ArrivalTime,
        TRIM(CONCAT(
            DATE_FORMAT(s.DepartureDateRaw, '%d/%m/%Y'),
            IF(s.DepartureTimeRaw IS NULL, '', CONCAT(' ', TIME_FORMAT(s.DepartureTimeRaw, '%H:%i')))
        )) AS DepartureDate,
        s.NumOfDays,
        s.NumOfDays AS RoomNight,
        CASE WHEN s.room_guest_seq = 1 THEN CAST(s.NumOfDays AS CHAR) ELSE '' END AS NumOfDaysDisplay,
        s.Room,
        CASE WHEN s.room_guest_seq = 1 THEN s.Room ELSE '' END AS RoomDisplay,
        s.Adult,
        s.Child,
        s.ExtraBed,
        s.Rate,
        s.RoomRateCode,
        s.BreakfastRoom,
        NULL AS BreakfastChild,
        s.RoomKind,
        s.RoomTypeCode AS RoomType,
        s.RoomTypeCode,
        CASE WHEN s.room_guest_seq = 1 THEN s.RoomTypeCode ELSE '' END AS RoomTypeDisplay,
        s.BookingName,
        CASE WHEN s.room_guest_seq = 1 THEN s.BookingName ELSE '' END AS BookingNameDisplay,
        s.Contact,
        s.Company,
        s.CompanyId,
        s.GroupStatus,
        s.RoomOrder AS Orders,
        NULL AS HouseUse,
        s.MoveRoom,
        s.Description,
        s.CreatedDate,
        s.CreatedHour,
        s.IsMainGuest,
        NULL AS BabyCotInRoom
    FROM sequenced AS s
    ORDER BY
        s.CheckoutDateGroup ASC,
        CASE WHEN p_order_by = 'ArrivalDate' THEN s.RoomArrivalDateSort END DESC,
        CASE WHEN p_order_by = 'Room' THEN CAST(NULLIF(s.Room, '') AS UNSIGNED) END ASC,
        CASE WHEN p_order_by = 'Room' THEN s.Room END ASC,
        CASE WHEN p_order_by = 'DepartureDate' THEN s.RoomDepartureDateSort END DESC,
        CASE WHEN p_order_by = 'OpenTimeDi' THEN s.RoomCheckoutTimeSort END ASC,
        s.BookingId ASC,
        s.RoomOrder ASC,
        s.RentalRoomId ASC,
        s.IsMainGuest DESC,
        s.GuestName ASC,
        s.PersonKey ASC;
END
SQL);
    }

    private function updateInhouseRoomsMetadata($now): void
    {
        if (Schema::hasTable('report_definitions')) {
            $raw = DB::table('report_definitions')->where('code', 'INHOUSE_ROOMS')->value('parameter_ui_schema');
            if ($raw) {
                $schema = json_decode((string) $raw, true);
                if (is_array($schema)) {
                    foreach ($schema as &$field) {
                        if (in_array($field['name'] ?? '', ['p_actual', 'p_show_room_rate', 'p_show_detail'], true)) {
                            $field['default'] = false;
                        }
                    }
                    unset($field);
                    DB::table('report_definitions')->where('code', 'INHOUSE_ROOMS')->update([
                        'parameter_ui_schema' => json_encode($schema, JSON_UNESCAPED_UNICODE),
                        'updated_at' => $now,
                    ]);
                }
            }
        }

        if (Schema::hasTable('report_data_sources')) {
            $rawSample = DB::table('report_data_sources')->where('code', 'INHOUSE_ROOMS')->value('sample_parameters');
            if ($rawSample !== null) {
                $sample = json_decode((string) $rawSample, true);
                if (is_array($sample)) {
                    $sample['p_actual'] = 0;
                    $sample['p_show_room_rate'] = 0;
                    $sample['p_show_detail'] = 0;
                    DB::table('report_data_sources')->where('code', 'INHOUSE_ROOMS')->update([
                        'sample_parameters' => json_encode($sample, JSON_UNESCAPED_UNICODE),
                        'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    private function ensureShowBookingUiParam(string $reportCode, $now): void
    {
        if (! Schema::hasTable('report_definitions')) {
            return;
        }

        $raw = DB::table('report_definitions')->where('code', $reportCode)->value('parameter_ui_schema');
        if (! $raw) {
            return;
        }

        $schema = json_decode((string) $raw, true);
        if (! is_array($schema)) {
            return;
        }

        $param = [
            'name' => 'p_show_booking',
            'label' => 'Hiển thị đăng ký',
            'control' => 'checkbox',
            'default' => true,
            'required' => false,
            // Explicit false so ReportDefinitionController::serialize() does not coerce a
            // non-SP param to ui_only=true (which ReportsPage.vue excludes from payloads).
            // ReportDataExecutorService::prepareBindings() ignores params outside parameter_schema
            // and preserves the full $parameters map for TemplateRendererService.
            'ui_only' => false,
            'options' => [],
        ];

        $updated = false;
        foreach ($schema as &$field) {
            if (($field['name'] ?? '') === 'p_show_booking') {
                $field = array_merge($field, $param);
                $updated = true;
                break;
            }
        }
        unset($field);

        if (! $updated) {
            $insertAt = count($schema);
            foreach ($schema as $index => $field) {
                if (($field['name'] ?? '') === 'p_show_note') {
                    $insertAt = $index;
                    break;
                }
            }
            array_splice($schema, $insertAt, 0, [$param]);
        }

        DB::table('report_definitions')->where('code', $reportCode)->update([
            'parameter_ui_schema' => json_encode(array_values($schema), JSON_UNESCAPED_UNICODE),
            'updated_at' => $now,
        ]);
    }

    private function syncTemplate(string $templateReportKey, string $referencePath, $now, array $parameterDefaultsMerge = []): void
    {
        if (! Schema::hasTable('templates')) {
            return;
        }

        $provider = require $referencePath;
        $def = $provider->definition();

        $templates = DB::table('templates')
            ->where('report', $templateReportKey)
            ->get(['id', 'css', 'parameter_defaults']);

        foreach ($templates as $template) {
            $css = (string) ($def['css'] ?? '');
            $existingCss = (string) ($template->css ?? '');
            if (str_contains($existingCss, 'pms-xl-css:015500') && ! str_contains($css, 'pms-xl-css:015500')) {
                $css = "/* pms-xl-css:015500 */\n" . $css;
            }
            if (str_contains($existingCss, 'pms-number-format:legacy-comma') && ! str_contains($css, 'pms-number-format:legacy-comma')) {
                $css = "/* pms-number-format:legacy-comma */\n" . $css;
            }

            $payload = [
                'content_json' => json_encode($def['content_json'] ?? [], JSON_UNESCAPED_UNICODE),
                'content_html' => (string) ($def['content_html'] ?? ''),
                'css' => $css,
                'updated_at' => $now,
            ];

            if ($parameterDefaultsMerge !== []) {
                $currentDefaults = json_decode((string) ($template->parameter_defaults ?? ''), true);
                $currentDefaults = is_array($currentDefaults) ? $currentDefaults : [];
                $payload['parameter_defaults'] = json_encode(
                    array_merge($currentDefaults, $parameterDefaultsMerge),
                    JSON_UNESCAPED_UNICODE
                );
            }

            DB::table('templates')->where('id', $template->id)->update($payload);
        }
    }
};
