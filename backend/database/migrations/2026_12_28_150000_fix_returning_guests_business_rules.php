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

        $db->unprepared('DROP PROCEDURE IF EXISTS rpt_returning_guests');
        $db->unprepared($this->newProcedureSql());
    }

    public function down(): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql') {
            return;
        }

        $db->unprepared('DROP PROCEDURE IF EXISTS rpt_returning_guests');
        $db->unprepared($this->legacyProcedureSql());
    }

    private function newProcedureSql(): string
    {
        return <<<'SQL'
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
            COALESCE(brg.status, br.status, 0) AS stay_status,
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
            CAST(b.id AS CHAR) AS visit_key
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
    returning_passports AS (
        SELECT passport
        FROM base_rows
        GROUP BY passport
        HAVING COUNT(DISTINCT booking_id) > 1
    ),
    in_period_passports AS (
        SELECT DISTINCT b.passport
        FROM base_rows AS b
        INNER JOIN returning_passports AS rp ON rp.passport = b.passport
        WHERE (
            (b.arrival_date BETWEEN p_from_date AND p_to_date)
            OR (b.departure_date BETWEEN p_from_date AND p_to_date)
            OR (b.arrival_date <= p_to_date AND b.departure_date >= p_from_date)
        )
    ),
    filtered_rows AS (
        SELECT b.*
        FROM base_rows AS b
        INNER JOIN in_period_passports AS ip ON ip.passport = b.passport
        WHERE COALESCE(p_filter_by_stay, 0) = 0
           OR (
               (b.arrival_date BETWEEN p_from_date AND p_to_date)
               OR (b.departure_date BETWEEN p_from_date AND p_to_date)
               OR (b.arrival_date <= p_to_date AND b.departure_date >= p_from_date)
           )
    ),
    room_revenue AS (
        SELECT
            CASE WHEN sb.ServiceId = 'RM' THEN sb.RentalRoomId1 ELSE sb.RentalRoomId2 END AS rental_room_id,
            SUM(sb.Amount) AS revenue
        FROM service_bills AS sb
        WHERE sb.Edit = 0
          AND (sb.ServiceId = 'RM' OR sb.RentalRoomId2 IN (SELECT rental_room_id FROM filtered_rows))
          AND (sb.ServiceId <> 'RM' OR sb.RentalRoomId1 IN (SELECT rental_room_id FROM filtered_rows))
        GROUP BY CASE WHEN sb.ServiceId = 'RM' THEN sb.RentalRoomId1 ELSE sb.RentalRoomId2 END
    )
    SELECT
        DENSE_RANK() OVER (ORDER BY fr.passport) AS STT,
        fr.passport AS Passport,
        fr.guest_name AS GuestName,
        CONCAT(COALESCE(hs.prefix_booking_id, ''), fr.booking_id) AS BookingId,
        fr.room_number AS Room,
        fr.room_type AS RoomType,
        fr.rate AS Rate,
        DATE_FORMAT(fr.arrival_date, '%d/%m/%Y') AS ArrivalDate,
        DATE_FORMAT(fr.departure_date, '%d/%m/%Y') AS DepartureDate,
        fr.company AS Company,
        fr.visit_key AS VisitKey,
        COALESCE(rr.revenue, 0) AS Revenue
    FROM filtered_rows AS fr
    LEFT JOIN room_revenue AS rr ON rr.rental_room_id = fr.rental_room_id
    LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(id) FROM hotel_settings)
    ORDER BY fr.passport, fr.booking_id, fr.arrival_date, fr.room_number;
END
SQL;
    }

    private function legacyProcedureSql(): string
    {
        return <<<'SQL'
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
            COALESCE(brg.status, br.status, 0) AS stay_status,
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
          AND NULLIF(TRIM(g.passport_number), '') IS NOT NULL
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
    ),
    passport_single_room AS (
        SELECT passport, booking_id FROM base_rows GROUP BY passport, booking_id HAVING COUNT(*) = 1
    ),
    returning_passports AS (
        SELECT passport FROM passport_single_room GROUP BY passport HAVING COUNT(*) > 1
    ),
    in_period_guests AS (
        SELECT DISTINCT b.passport, b.guest_id
        FROM base_rows AS b
        INNER JOIN returning_passports AS rp ON rp.passport = b.passport
        WHERE b.stay_status IN (0, 1, 2)
          AND ((b.arrival_date BETWEEN p_from_date AND p_to_date) OR (b.departure_date BETWEEN p_from_date AND p_to_date) OR (b.arrival_date <= p_to_date AND b.departure_date >= p_from_date))
    ),
    filtered_rows AS (
        SELECT b.* FROM base_rows AS b
        WHERE (COALESCE(p_filter_by_stay, 0) = 0 AND b.passport IN (SELECT passport FROM in_period_guests))
           OR (COALESCE(p_filter_by_stay, 0) = 1 AND b.guest_id IN (SELECT guest_id FROM in_period_guests))
    ),
    room_revenue AS (
        SELECT
            CASE WHEN sb.ServiceId = 'RM' THEN sb.RentalRoomId1 ELSE sb.RentalRoomId2 END AS rental_room_id,
            SUM(sb.Amount) AS revenue
        FROM service_bills AS sb
        WHERE sb.Edit = 0
          AND (sb.ServiceId = 'RM' OR sb.RentalRoomId2 IN (SELECT rental_room_id FROM filtered_rows))
          AND (sb.ServiceId <> 'RM' OR sb.RentalRoomId1 IN (SELECT rental_room_id FROM filtered_rows))
        GROUP BY CASE WHEN sb.ServiceId = 'RM' THEN sb.RentalRoomId1 ELSE sb.RentalRoomId2 END
    )
    SELECT
        DENSE_RANK() OVER (ORDER BY fr.passport) AS STT,
        fr.passport AS Passport,
        fr.guest_name AS GuestName,
        CONCAT(COALESCE(hs.prefix_booking_id, ''), fr.booking_id) AS BookingId,
        fr.room_number AS Room,
        fr.room_type AS RoomType,
        fr.rate AS Rate,
        DATE_FORMAT(fr.arrival_date, '%d/%m/%Y') AS ArrivalDate,
        DATE_FORMAT(fr.departure_date, '%d/%m/%Y') AS DepartureDate,
        fr.company AS Company,
        fr.visit_key AS VisitKey,
        COALESCE(rr.revenue, 0) AS Revenue
    FROM filtered_rows AS fr
    LEFT JOIN room_revenue AS rr ON rr.rental_room_id = fr.rental_room_id
    LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(id) FROM hotel_settings)
    ORDER BY fr.passport, fr.booking_id, fr.arrival_date, fr.room_number;
END
SQL;
    }
};
