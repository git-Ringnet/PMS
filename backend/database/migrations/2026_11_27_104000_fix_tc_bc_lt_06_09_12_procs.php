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

        $this->updateInhouseGuests($db);
        $this->updateReturningGuests($db);
        $this->updateExpectedRoomRevenue($db);
    }

    public function down(): void
    {
        // Idempotent forward-fix migration.
    }

    private function updateInhouseGuests($db): void
    {
        $db->unprepared('DROP PROCEDURE IF EXISTS rpt_inhouse_guests');
        $db->unprepared(<<<'SQL'
CREATE PROCEDURE `rpt_inhouse_guests`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_company_id BIGINT,
    IN p_booking_id BIGINT,
    IN p_view_agency TINYINT,
    IN p_show_booking TINYINT,
    IN p_show_note TINYINT
)
    READS SQL DATA
BEGIN
    DECLARE v_system_date DATE;

    SELECT DATE(system_date)
    INTO v_system_date
    FROM system_date_rolls
    ORDER BY id DESC
    LIMIT 1;

    SET v_system_date = COALESCE(v_system_date, CURRENT_DATE());

    WITH RECURSIVE report_dates AS (
        SELECT p_from_date AS stay_date
        WHERE p_from_date IS NOT NULL
          AND p_to_date IS NOT NULL
          AND p_from_date <= p_to_date

        UNION ALL

        SELECT DATE_ADD(stay_date, INTERVAL 1 DAY)
        FROM report_dates
        WHERE stay_date < p_to_date
    ),
    posted_room_nights AS (
        SELECT DISTINCT
            sb.RentalRoomId1 AS rental_room_id,
            DATE(rnb.date) AS stay_date
        FROM service_bills AS sb
        INNER JOIN room_night_bills AS rnb
            ON rnb.bill_id = sb.Ma
           AND rnb.is_room_night = 1
        WHERE sb.ServiceId = 'RM'
          AND sb.Edit = 0
          AND sb.RentalRoomId1 IS NOT NULL
    ),
    eligible_room_days AS (
        SELECT
            br.id AS rental_room_id,
            prn.stay_date
        FROM posted_room_nights AS prn
        INNER JOIN booking_rooms AS br ON br.id = prn.rental_room_id
        INNER JOIN report_dates AS rd ON rd.stay_date = prn.stay_date
        WHERE prn.stay_date < v_system_date
          AND br.status IN (1, 2, 100)
          AND (br.status <> 100 OR COALESCE(br.ActutalNumOfDays, 0) <> 0)
          AND prn.stay_date BETWEEN DATE(br.arrival_date) AND DATE(COALESCE(br.CheckoutDate, br.departure_date))

        UNION

        SELECT
            br.id AS rental_room_id,
            rd.stay_date
        FROM booking_rooms AS br
        INNER JOIN report_dates AS rd
            ON rd.stay_date >= v_system_date
           AND rd.stay_date >= DATE(br.arrival_date)
           AND rd.stay_date <= DATE_ADD(
                DATE(br.arrival_date),
                INTERVAL GREATEST(
                    COALESCE(br.ActutalNumOfDays, 0) - IF(COALESCE(br.is_day_use, 0) = 1, 0, 1),
                    0
                ) DAY
           )
        WHERE br.status = 1
          AND (COALESCE(br.ActutalNumOfDays, 0) <> 0 OR COALESCE(br.is_day_use, 0) = 1)
          AND br.room_number IS NOT NULL
          AND br.room_number NOT LIKE '0%'
          AND rd.stay_date <= DATE(COALESCE(br.CheckoutDate, br.departure_date))

        UNION

        SELECT
            br.id AS rental_room_id,
            prn.stay_date
        FROM posted_room_nights AS prn
        INNER JOIN booking_rooms AS br ON br.id = prn.rental_room_id
        INNER JOIN report_dates AS rd ON rd.stay_date = prn.stay_date
        WHERE prn.stay_date >= v_system_date
          AND br.status = 1
          AND prn.stay_date BETWEEN DATE(br.arrival_date) AND DATE(COALESCE(br.CheckoutDate, br.departure_date))

        UNION

        SELECT
            br.id AS rental_room_id,
            v_system_date AS stay_date
        FROM booking_rooms AS br
        INNER JOIN report_dates AS rd ON rd.stay_date = v_system_date
        WHERE br.status = 1
          AND DATE(COALESCE(br.CheckoutDate, br.departure_date)) = v_system_date
          AND v_system_date BETWEEN DATE(br.arrival_date) AND DATE(COALESCE(br.CheckoutDate, br.departure_date))
          AND EXISTS (
              SELECT 1
              FROM posted_room_nights AS previous_night
              WHERE previous_night.rental_room_id = br.id
                AND previous_night.stay_date = DATE_SUB(v_system_date, INTERVAL 1 DAY)
          )
    ),
    report_rows AS (
        SELECT
            erd.stay_date AS StayDate,
            DATE_FORMAT(erd.stay_date, '%d-%m-%Y') AS StayDateGroup,
            CONCAT(COALESCE(hs.prefix_booking_id, ''), b.id) AS BookingId,
            br.id AS RentalRoomId,
            brg.guest_id AS CustomerId,
            br.room_number AS Room,
            COALESCE(NULLIF(rf.name, ''), '---') AS RoomKind,
            COALESCE(NULLIF(rc.code, ''), '---') AS RoomType,
            b.booking_name AS BookingName,
            TRIM(CONCAT_WS(' ', NULLIF(g.title, ''), g.full_name)) AS Guest,
            DATE_FORMAT(COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date), '%d-%m-%Y') AS ArrivalDate,
            DATE_FORMAT(br.departure_date, '%d-%m-%Y') AS DepartureDate,
            br.ActutalNumOfDays AS NumOfDays,
            COALESCE(
                NULLIF(n.nationality_name_en, ''),
                NULLIF(n.nationality_name, ''),
                NULLIF(g.nationality_code, ''),
                'Unidentified'
            ) AS NationalityName,
            COALESCE(NULLIF(g.nationality_code, ''), '---') AS Nationality,
            CASE
                WHEN g.title IN ('Mr.', 'Dr.') THEN 'M'
                ELSE 'F'
            END AS Gender,
            CASE
                WHEN COALESCE(p_show_note, 0) = 1
                    THEN COALESCE(NULLIF(br.note, ''), NULLIF(b.note, ''), '')
                ELSE ''
            END AS Note,
            COALESCE(NULLIF(b.note, ''), NULLIF(br.note, ''), '') AS BookingNote,
            b.company_id AS CompanyId,
            COALESCE(NULLIF(c.name, ''), 'Khách lẻ') AS Company,
            CASE
                WHEN COALESCE(p_view_agency, 0) = 1
                    THEN CONCAT(COALESCE(b.company_id, 0), ':', COALESCE(NULLIF(c.name, ''), 'Khách lẻ'))
                ELSE 'ALL'
            END AS AgencyGroupKey,
            CASE
                WHEN COALESCE(p_view_agency, 0) = 1 THEN COALESCE(NULLIF(c.name, ''), 'Khách lẻ')
                ELSE ''
            END AS AgencyLabel,
            CONCAT(b.id, ':', COALESCE(b.booking_name, '')) AS BookingGroupKey,
            COALESCE(r.orders, 999999) AS RoomOrder,
            brg.is_primary AS IsMainGuest
        FROM eligible_room_days AS erd
        INNER JOIN booking_rooms AS br ON br.id = erd.rental_room_id
        INNER JOIN bookings AS b ON b.id = br.booking_id
        LEFT JOIN registration_statuses AS rs
            ON (rs.id = b.registration_status_id OR rs.booking_status_id = b.registration_status_id)
        INNER JOIN booking_room_guests AS brg
            ON brg.booking_room_id = br.id
           AND COALESCE(brg.status, 1) IN (0, 1, 2, 100)
        INNER JOIN guests AS g ON g.id = brg.guest_id
        LEFT JOIN rooms AS r ON r.room_number = br.room_number
        LEFT JOIN room_forms AS rf ON rf.id = COALESCE(r.room_form_id, br.RoomKind)
        LEFT JOIN room_classes AS rc ON rc.id = br.room_class_id
        LEFT JOIN companies AS c ON c.id = b.company_id
        LEFT JOIN nationalities AS n ON n.id = (
            SELECT n2.id
            FROM nationalities AS n2
            WHERE n2.nationality_id = g.nationality_code
               OR n2.nationality_code = g.nationality_code
            ORDER BY (n2.nationality_id = g.nationality_code) DESC, n2.id
            LIMIT 1
        )
        LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(id) FROM hotel_settings)
        WHERE COALESCE(rs.is_availability, 1) = 1
          AND (p_company_id IS NULL OR p_company_id = 0 OR b.company_id = p_company_id)
          AND (p_booking_id IS NULL OR p_booking_id = 0 OR b.id = p_booking_id)
    ),
    nationality_totals AS (
        SELECT
            NationalityName,
            COUNT(*) AS NationalityGuestCount,
            COUNT(DISTINCT RentalRoomId) AS NationalityRoomCount,
            SUM(Gender = 'M') AS NationalityMaleCount,
            SUM(Gender = 'F') AS NationalityFemaleCount,
            SUM(Gender NOT IN ('M', 'F')) AS NationalityOtherCount
        FROM report_rows
        GROUP BY NationalityName
    ),
    report_totals AS (
        SELECT
            COUNT(*) AS TotalGuest,
            COUNT(DISTINCT RentalRoomId) AS TotalRoom
        FROM report_rows
    )
    SELECT
        report_rows.*,
        (report_rows.Gender = 'M') AS GenderMale,
        (report_rows.Gender = 'F') AS GenderFemale,
        (report_rows.Gender NOT IN ('M', 'F')) AS GenderOther,
        nationality_totals.NationalityGuestCount,
        nationality_totals.NationalityRoomCount,
        COALESCE(ROUND(
            nationality_totals.NationalityGuestCount * 100 / NULLIF(report_totals.TotalGuest, 0),
            2
        ), 0.00) AS NationalityPercent,
        nationality_totals.NationalityMaleCount,
        nationality_totals.NationalityFemaleCount,
        nationality_totals.NationalityOtherCount,
        report_totals.TotalGuest,
        report_totals.TotalRoom,
        COALESCE(p_view_agency, 0) AS ViewAgency,
        COALESCE(p_show_booking, 0) AS ShowBooking
    FROM report_rows
    INNER JOIN nationality_totals
        ON nationality_totals.NationalityName = report_rows.NationalityName
    CROSS JOIN report_totals
    ORDER BY
        report_rows.StayDate,
        IF(COALESCE(p_view_agency, 0) = 1, report_rows.Company, ''),
        report_rows.BookingId,
        report_rows.RoomOrder,
        report_rows.RentalRoomId,
        report_rows.IsMainGuest DESC,
        report_rows.Guest;
END
SQL);
    }

    private function updateReturningGuests($db): void
    {
        $db->unprepared('DROP PROCEDURE IF EXISTS rpt_returning_guests');
        $db->unprepared(<<<'SQL'
CREATE PROCEDURE `rpt_returning_guests`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_filter_by_stay TINYINT
)
    READS SQL DATA
BEGIN
    WITH base_rows AS (
        SELECT
            g.id AS guest_id,
            g.passport_number AS passport,
            g.full_name AS guest_name,
            b.id AS booking_id,
            br.id AS rental_room_id,
            br.room_number,
            rc.code AS room_type,
            br.rate,
            COALESCE(brg.actual_arrival_date, br.arrival_date) AS arrival_date,
            COALESCE(brg.actual_checkout_date, br.departure_date) AS departure_date,
            c.name AS company,
            CONCAT(b.id, '|', br.arrival_date, '|', br.departure_date) AS visit_key
        FROM booking_room_guests AS brg
        INNER JOIN guests AS g ON g.id = brg.guest_id
        INNER JOIN booking_rooms AS br ON br.id = brg.booking_room_id
        INNER JOIN bookings AS b ON b.id = br.booking_id
        LEFT JOIN rooms AS r ON r.room_number = br.room_number
        LEFT JOIN room_classes AS rc ON rc.id = br.room_class_id
        LEFT JOIN companies AS c ON c.id = b.company_id
        WHERE b.deleted_at IS NULL
          AND br.deleted_at IS NULL
          AND COALESCE(brg.status, br.status, 0) IN (0, 1, 2)
          AND NULLIF(TRIM(g.passport_number), '') IS NOT NULL
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
    ),
    passport_single_room AS (
        SELECT passport, booking_id
        FROM base_rows
        GROUP BY passport, booking_id
        HAVING COUNT(*) = 1
    ),
    returning_passports AS (
        SELECT passport
        FROM passport_single_room
        GROUP BY passport
        HAVING COUNT(*) > 1
    ),
    in_period_guests AS (
        SELECT DISTINCT b.passport, b.guest_id
        FROM base_rows AS b
        INNER JOIN returning_passports AS rp ON rp.passport = b.passport
        WHERE (
            (b.arrival_date BETWEEN p_from_date AND p_to_date)
            OR (b.departure_date BETWEEN p_from_date AND p_to_date)
            OR (p_from_date < b.arrival_date AND p_to_date > b.departure_date)
        )
    ),
    filtered_rows AS (
        SELECT b.*
        FROM base_rows AS b
        WHERE (COALESCE(p_filter_by_stay, 0) = 0 AND b.passport IN (SELECT passport FROM in_period_guests))
           OR (COALESCE(p_filter_by_stay, 0) = 1 AND b.guest_id IN (SELECT guest_id FROM in_period_guests))
    )
    SELECT
        DENSE_RANK() OVER (ORDER BY fr.passport) AS STT,
        fr.passport AS Passport,
        fr.guest_name AS GuestName,
        CONCAT(COALESCE(hs.prefix_booking_id, ''), fr.booking_id) AS BookingId,
        fr.room_number AS Room,
        fr.room_type AS RoomType,
        fr.rate AS Rate,
        DATE_FORMAT(fr.arrival_date, '%d-%m-%Y') AS ArrivalDate,
        DATE_FORMAT(fr.departure_date, '%d-%m-%Y') AS DepartureDate,
        fr.company AS Company,
        fr.visit_key AS VisitKey
    FROM filtered_rows AS fr
    LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(id) FROM hotel_settings)
    ORDER BY fr.passport, fr.booking_id, fr.arrival_date, fr.room_number;
END
SQL);
    }

    private function updateExpectedRoomRevenue($db): void
    {
        $db->unprepared('DROP PROCEDURE IF EXISTS rpt_expected_room_revenue_night_audit');
        $db->unprepared(<<<'SQL'
CREATE PROCEDURE `rpt_expected_room_revenue_night_audit`(IN p_date DATE)
    READS SQL DATA
BEGIN
    DECLARE v_prefix VARCHAR(50) DEFAULT '';
    DECLARE v_child_code VARCHAR(50) DEFAULT 'BD';
    SELECT COALESCE(prefix_booking_id, '') INTO v_prefix FROM hotel_settings ORDER BY id LIMIT 1;
    SELECT COALESCE(NULLIF(NULLIF(TRIM(value), ''), '0'), 'BD') INTO v_child_code
      FROM hotel_configs WHERE name = 'Booking_BFChildSetServiceId' LIMIT 1;

    WITH eligible_rooms AS (
        SELECT
            br.id AS BookingRoomId,
            br.booking_id AS BookingId,
            br.room_number AS Room,
            br.arrival_date AS ArrivalDate,
            br.departure_date AS DepartureDate,
            br.note AS RoomNote,
            br.rate AS RoomRate,
            b.booking_name AS BookingName,
            b.company_id AS CompanyId,
            b.note AS BookingNote
        FROM booking_rooms br
        INNER JOIN bookings b ON b.id = br.booking_id
        LEFT JOIN registration_statuses rs ON (rs.id = b.registration_status_id OR rs.booking_status_id = b.registration_status_id)
        LEFT JOIN rooms r ON r.room_number = br.room_number
        WHERE br.status IN (0, 1)
          AND br.deleted_at IS NULL
          AND COALESCE(rs.is_availability, 1) = 1
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
          AND (
              (br.arrival_date <= p_date AND br.departure_date > p_date)
              OR (br.arrival_date = p_date AND br.departure_date = p_date AND br.status = 1)
          )
    ), posted_source AS (
        SELECT
            sb.Ma AS SourceId,
            sbd.Ma AS DetailNo,
            COALESCE(NULLIF(sb.RentalRoomId2, ''), sb.RentalRoomId1) AS BookingRoomId,
            sbd.ServiceId,
            COALESCE(sbd.DescriptionServive, sb.DescriptionServive, '') AS ServiceName,
            COALESCE(sbd.Amount, 0) AS RateTotal,
            COALESCE(sb.Guest, '') AS GuestSnapshot
        FROM service_bills sb
        INNER JOIN service_bill_details sbd ON sbd.BillServiceId = sb.Ma
        LEFT JOIN room_night_bills rnb ON rnb.bill_id = sb.Ma AND rnb.is_room_night = 1
        WHERE COALESCE(sb.Edit, 0) = 0
          AND sbd.ServiceId IS NOT NULL
          AND COALESCE(sbd.Quantity, 1) <> 0
          AND (
              (sbd.ServiceId = 'RM' AND rnb.date = p_date)
              OR (sbd.ServiceId = 'RM' AND DATE(sb.Date) = p_date
                  AND NOT EXISTS (SELECT 1 FROM room_night_bills rnx WHERE rnx.bill_id = sb.Ma))
              OR (sbd.ServiceId <> 'RM' AND DATE(sb.Date) = p_date)
          )

        UNION ALL

        SELECT
            sb.Ma AS SourceId,
            0 AS DetailNo,
            COALESCE(NULLIF(sb.RentalRoomId2, ''), sb.RentalRoomId1) AS BookingRoomId,
            sb.ServiceId,
            COALESCE(sb.DescriptionServive, '') AS ServiceName,
            COALESCE(sb.Amount, 0) AS RateTotal,
            COALESCE(sb.Guest, '') AS GuestSnapshot
        FROM service_bills sb
        WHERE COALESCE(sb.Edit, 0) = 0
          AND sb.ServiceId IS NOT NULL
          AND DATE(sb.Date) = p_date
          AND NOT EXISTS (SELECT 1 FROM service_bill_details sbx WHERE sbx.BillServiceId = sb.Ma)
    ), posted AS (
        SELECT MIN(SourceId) AS SourceId, MIN(DetailNo) AS DetailNo, BookingRoomId,
               ServiceId, MAX(ServiceName) AS ServiceName, SUM(RateTotal) AS RateTotal,
               MAX(GuestSnapshot) AS GuestSnapshot
        FROM posted_source
        GROUP BY BookingRoomId, ServiceId
    ), projected_source AS (
        SELECT
            brs.id AS SourceId,
            0 AS DetailNo,
            brs.booking_room_id AS BookingRoomId,
            brs.service_code AS ServiceId,
            COALESCE(NULLIF(brs.service_name, ''), brs.service_code) AS ServiceName,
            COALESCE(brs.total_amount, brs.quantity * brs.rate, 0) AS RateTotal,
            '' AS GuestSnapshot
        FROM booking_room_services brs
        WHERE brs.deleted_at IS NULL
          AND COALESCE(brs.is_posted, 0) = 0
          AND brs.service_bill_id IS NULL
          AND COALESCE(brs.quantity, 0) <> 0
          AND DATE(brs.service_date) = p_date

        UNION ALL

        SELECT
            0 AS SourceId,
            0 AS DetailNo,
            er.BookingRoomId,
            'RM' AS ServiceId,
            'Tiền phòng' AS ServiceName,
            COALESCE(er.RoomRate, 0) AS RateTotal,
            '' AS GuestSnapshot
        FROM eligible_rooms er
        WHERE COALESCE(er.RoomRate, 0) >= 0
          AND NOT EXISTS (
              SELECT 1 FROM posted_source ps
              WHERE ps.BookingRoomId = er.BookingRoomId AND ps.ServiceId = 'RM'
          )
          AND NOT EXISTS (
              SELECT 1 FROM booking_room_services rm
              WHERE rm.booking_room_id = er.BookingRoomId
                AND rm.service_code = 'RM'
                AND rm.deleted_at IS NULL
                AND DATE(rm.service_date) = p_date
          )

        UNION ALL

        SELECT
            bcbd.id AS SourceId,
            0 AS DetailNo,
            bc.booking_room_id AS BookingRoomId,
            v_child_code AS ServiceId,
            'Phụ thu ăn sáng trẻ em' AS ServiceName,
            COALESCE(bcbd.amount, 0) AS RateTotal,
            '' AS GuestSnapshot
        FROM booking_child_breakfast_details bcbd
        INNER JOIN booking_children bc ON bc.id = bcbd.booking_child_id
        WHERE DATE(bcbd.service_date) = p_date
          AND COALESCE(bcbd.breakfast, 0) = 1
          AND COALESCE(bcbd.is_extra_charge, 0) = 1
          AND COALESCE(bcbd.is_free, 0) = 0
          AND COALESCE(bcbd.amount, 0) > 0
          AND COALESCE(bc.child_status, 0) <> 3
          AND COALESCE(bc.age_group, '') <> 'baby'
          AND NOT EXISTS (
              SELECT 1 FROM service_bills csb
              WHERE csb.RentalRoomId1 = bc.booking_room_id
                AND csb.ServiceId = v_child_code
                AND csb.CustomerId1 = bc.id
                AND COALESCE(csb.Edit, 0) = 0
                AND DATE(csb.Date) = p_date
          )
          AND NOT EXISTS (
              SELECT 1 FROM booking_room_services cbrs
              WHERE cbrs.booking_room_id = bc.booking_room_id
                AND cbrs.service_code = v_child_code
                AND cbrs.deleted_at IS NULL
                AND DATE(cbrs.service_date) = p_date
          )
    ), projected AS (
        SELECT MIN(SourceId) AS SourceId, MIN(DetailNo) AS DetailNo, BookingRoomId,
               ServiceId, MAX(ServiceName) AS ServiceName, SUM(RateTotal) AS RateTotal,
               MAX(GuestSnapshot) AS GuestSnapshot
        FROM projected_source
        GROUP BY BookingRoomId, ServiceId
    ), report_rows AS (
        SELECT * FROM posted
        UNION ALL
        SELECT * FROM projected
    ), primary_guest AS (
        SELECT booking_room_id, guest_id,
               ROW_NUMBER() OVER (
                   PARTITION BY booking_room_id
                   ORDER BY is_primary DESC, id ASC
               ) AS row_no
        FROM booking_room_guests
        WHERE COALESCE(status, 0) <> 3
    )
    SELECT
        ROW_NUMBER() OVER (ORDER BY CASE WHEN rr.ServiceId = 'RM' THEN 0 ELSE 1 END, rr.ServiceId, er.Room, er.BookingId, rr.SourceId, rr.DetailNo) AS STT,
        CONCAT(v_prefix, er.BookingId) AS BookingCode,
        COALESCE(NULLIF(rr.GuestSnapshot, ''), NULLIF(TRIM(g.full_name), ''), er.BookingName, '') AS Guest,
        COALESCE(er.Room, '') AS Room,
        DATE_FORMAT(er.ArrivalDate, '%d-%m-%Y') AS ArrivalDate,
        DATE_FORMAT(er.DepartureDate, '%d-%m-%Y') AS DepartureDate,
        rr.ServiceId,
        COALESCE(NULLIF(hs.name, ''), NULLIF(rr.ServiceName, ''), rr.ServiceId, '') AS ServiceName,
        rr.RateTotal,
        COALESCE(c.name, c.trading_name, c.code, '') AS Company,
        COALESCE(NULLIF(er.RoomNote, ''), er.BookingNote, '') AS NoteBooking
    FROM report_rows rr
    INNER JOIN eligible_rooms er ON er.BookingRoomId = rr.BookingRoomId
    LEFT JOIN primary_guest pg ON pg.booking_room_id = er.BookingRoomId AND pg.row_no = 1
    LEFT JOIN guests g ON g.id = pg.guest_id
    LEFT JOIN hotel_services hs ON hs.code = rr.ServiceId
        AND hs.id = (SELECT MIN(hs0.id) FROM hotel_services hs0 WHERE hs0.code = rr.ServiceId)
    LEFT JOIN companies c ON c.id = er.CompanyId
    ORDER BY CASE WHEN rr.ServiceId = 'RM' THEN 0 ELSE 1 END, rr.ServiceId, er.Room, er.BookingId, rr.SourceId, rr.DetailNo;
END
SQL);
    }
};
