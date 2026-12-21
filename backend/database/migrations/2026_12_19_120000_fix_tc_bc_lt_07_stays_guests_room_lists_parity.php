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

        $this->updateInhouseRooms();
        $this->updateCheckedInGuests();
        $this->updateCheckedOutGuests();
        $this->updateDayUseRooms();
        $this->updateComplimentaryRooms();
        $this->updateArrivingRooms();
        $this->updateDepartingRooms();
        $this->updateDueInRooms();
        $this->updateDueOutRooms();
        $this->updateEarlyCheckoutRooms();
        $this->updateRoomSpecialRequests();
        $this->updateExtraBed();
        $this->updateSupplementaryServices();

        $this->updateInhouseRoomsMetadata($now);
        $this->mergeSampleParameters('CHECKED_IN_GUESTS', ['p_show_booking' => 1], [], $now);
        $this->mergeSampleParameters('CHECKED_OUT_GUESTS', ['p_show_booking' => 1], [], $now);
        $this->mergeSampleParameters('DUE_IN_ROOMS', [], [
            'p_room_class_id' => null,
            'p_registration_status_id' => null,
            'p_area' => '',
            'p_company_id' => null,
            'p_booking_id' => null,
        ], $now);
    }

    public function down(): void
    {
        // Forward-only TC_BC_LT_07 stays, guests & room lists parity migration.
    }

    private function recreateProcedure(string $name, string $createSql): void
    {
        DB::connection()->unprepared("DROP PROCEDURE IF EXISTS `{$name}`");
        DB::connection()->unprepared($createSql);
    }

    private function checkoutDateExpr(string $alias = 'br'): string
    {
        return "DATE(COALESCE({$alias}.CheckoutDate, DATE_ADD({$alias}.arrival_date, INTERVAL COALESCE({$alias}.ActutalNumOfDays, 0) DAY), {$alias}.departure_date))";
    }

    private function checkoutTimeExpr(string $alias = 'br', string $statusCol = 'status'): string
    {
        return "CASE WHEN {$alias}.{$statusCol} = 2 THEN COALESCE({$alias}.CheckoutTime, {$alias}.departure_time) ELSE COALESCE({$alias}.departure_time, {$alias}.CheckoutTime) END";
    }

    private function updateInhouseRooms(): void
    {
        $co = $this->checkoutDateExpr('br');
        $depTime = $this->checkoutTimeExpr('e', 'room_status');

        $this->recreateProcedure('rpt_inhouse_rooms', <<<SQL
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
    DECLARE v_actual TINYINT;
    SELECT DATE(system_date) INTO v_system_date FROM system_date_rolls ORDER BY id DESC LIMIT 1;
    SET v_system_date = COALESCE(v_system_date, CURRENT_DATE());
    SET v_actual = IF(p_actual IS NULL, IF(p_from_date > v_system_date, 0, 1), p_actual);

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
               {$co} AS checkout_date,
               COALESCE((
                   SELECT rnb.rate
                   FROM service_bills AS sb
                   INNER JOIN room_night_bills AS rnb ON rnb.bill_id = sb.Ma AND rnb.is_room_night = 1
                   WHERE sb.RentalRoomId1 = br.id
                     AND sb.Date >= d.stay_date
                     AND sb.Date < DATE_ADD(d.stay_date, INTERVAL 1 DAY)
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
                     AND sb.Date >= d.stay_date
                     AND sb.Date < DATE_ADD(d.stay_date, INTERVAL 1 DAY)
                     AND sb.ServiceId = 'RM'
                     AND COALESCE(sb.Edit, 0) = 0
               ) AS has_room_night
        FROM booking_rooms AS br
        CROSS JOIN report_dates AS d
        WHERE br.deleted_at IS NULL
          AND br.status IN (0, 1, 2, 4, 100)
    ),
    base_eligible AS (
        SELECT br.id, rd.stay_date, rd.checkout_date, rd.night_rate, rd.has_room_night,
               br.booking_id, br.room_number, br.room_class_id,
               br.original_room_class_id, br.arrival_date, br.departure_date, br.CheckoutDate,
               br.arrival_time, br.departure_time, br.CheckoutTime, br.ActutalNumOfDays, br.status AS room_status,
               br.rate, br.adults, br.babies, br.children_qty, br.extra_bed_qty, br.breakfast,
               br.note AS room_note, b.booking_name, b.note AS booking_note, b.special_requests,
               b.company_id, b.registration_status_id, b.has_vat, b.is_day_use,
               c.name AS company_name, rs.name AS registration_status_name,
               rc.code AS room_type_code, rc.name AS room_type_name, orc.name AS original_room_type_name,
               r.area, r.orders AS room_order, r.is_internal,
               CASE
                   WHEN br.status = 4 AND rd.has_room_night = 1 THEN 'X'
                   WHEN br.status = 1 AND rd.stay_date > DATE(br.arrival_date) + INTERVAL GREATEST(CAST(COALESCE(br.ActutalNumOfDays, 0) AS SIGNED) - 1, 0) DAY THEN 'X'
                   ELSE NULL
               END AS no_show_late,
               CASE
                   WHEN rd.stay_date = v_system_date AND br.status = 1 AND DATE(br.arrival_date) < rd.checkout_date
                        AND rd.checkout_date = v_system_date THEN 2
                   WHEN br.status = 1 AND (
                        (DATE(br.arrival_date) < rd.checkout_date AND rd.stay_date >= DATE(br.arrival_date) AND rd.stay_date < rd.checkout_date)
                        OR (DATE(br.arrival_date) = rd.checkout_date AND rd.stay_date = DATE(br.arrival_date) AND rd.has_room_night = 1)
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
        LEFT JOIN booking_rooms AS nxt
            ON br.status = 100
           AND br.move_room IS NOT NULL
           AND br.move_room <> ''
           AND br.move_room <> '0'
           AND nxt.id = br.move_room
           AND nxt.id <> br.id
           AND nxt.booking_id = br.booking_id
           AND nxt.deleted_at IS NULL
        LEFT JOIN room_classes AS orc ON orc.id = CAST(SUBSTRING_INDEX(br.original_room_class_id, '-', 1) AS UNSIGNED)
        LEFT JOIN rooms AS r ON r.room_number = br.room_number
        LEFT JOIN companies AS c ON c.id = b.company_id
        LEFT JOIN registration_statuses AS rs ON rs.booking_status_id = b.registration_status_id
        WHERE br.deleted_at IS NULL
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
          AND COALESCE(rs.is_availability, 1) = 1
          AND (
              br.status <> 100
              OR (
                  COALESCE(br.ActutalNumOfDays, 0) <> 0
                  AND rd.has_room_night = 1
                  AND (nxt.id IS NULL OR rd.stay_date < DATE(nxt.arrival_date))
              )
          )
          AND (br.status <> 4 OR rd.has_room_night = 1)
          AND (
              DATE(br.arrival_date) <> rd.checkout_date
              OR (rd.stay_date = DATE(br.arrival_date) AND rd.has_room_night = 1)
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
                  (DATE(br.arrival_date) = rd.checkout_date AND rd.stay_date = DATE(br.arrival_date) AND rd.has_room_night = 1 AND br.status IN (0, 1, 2, 4, 100))
                  OR (DATE(br.arrival_date) < rd.checkout_date AND (
                      (br.status = 1 AND rd.stay_date >= DATE(br.arrival_date) AND (rd.stay_date <= rd.checkout_date OR rd.has_room_night = 1))
                      OR (br.status = 0 AND rd.stay_date >= DATE(br.arrival_date) AND rd.stay_date < rd.checkout_date)
                      OR (br.status IN (2, 4, 100) AND rd.has_room_night = 1)
                  ))
              ))
              OR (rd.stay_date > v_system_date AND (
                  (DATE(br.arrival_date) = rd.checkout_date AND rd.stay_date = DATE(br.arrival_date) AND rd.has_room_night = 1 AND br.status IN (0, 1, 2, 4))
                  OR (DATE(br.arrival_date) < rd.checkout_date AND (
                      (br.status IN (0, 1) AND rd.stay_date >= DATE(br.arrival_date) AND rd.stay_date < rd.checkout_date)
                      OR (br.status = 4 AND rd.has_room_night = 1)
                  ))
              ))
          )
    ),
    eligible AS (
        SELECT *
        FROM base_eligible
        WHERE COALESCE(v_actual, 0) = 0 OR inhouse_actual IN (1, 2)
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
               CONCAT(DATE_FORMAT(e.checkout_date, '%d/%m/%Y'), IF({$depTime} IS NULL, '', CONCAT(' - ', TIME_FORMAT({$depTime}, '%H:%i')))) AS DepartureDate,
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
               CONCAT(DATE_FORMAT(e.checkout_date, '%d/%m/%Y'), IF({$depTime} IS NULL, '', CONCAT(' - ', TIME_FORMAT({$depTime}, '%H:%i')))),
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

    private function updateCheckedInGuests(): void
    {
        $co = $this->checkoutDateExpr('br');
        $coMoved = $this->checkoutDateExpr('moved_from');

        // Keep 6-param signature: p_show_booking is a template-only param (ui_only=false, default=true in parameter_ui_schema).
        $this->recreateProcedure('rpt_checked_in_guests', <<<SQL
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
    /* MySQL mapping of ProVista sp_144 with children/babies, timestamps, and D1 internal/0% filters (no is_availability filter). */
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
                WHEN br.status = 2 THEN COALESCE(DATE(brg.actual_checkout_date), {$co})
                ELSE {$co}
            END AS DepartureDateRaw,
            CASE
                WHEN br.status = 2 THEN COALESCE(brg.actual_checkout_time, br.CheckoutTime, br.departure_time)
                ELSE COALESCE(br.departure_time, br.CheckoutTime)
            END AS DepartureTimeRaw,
            COALESCE(br.actual_arrival_date, br.arrival_date) AS RoomArrivalDateSort,
            {$co} AS RoomDepartureDateSort,
            COALESCE(CASE WHEN br.status = 2 THEN br.CheckoutTime END, br.departure_time, br.CheckoutTime, '00:00:00') AS RoomCheckoutTimeSort,
            COALESCE(br.ActutalNumOfDays, GREATEST(0, DATEDIFF({$co}, DATE(br.arrival_date))), 0) AS NumOfDays,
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
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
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
                WHEN br.status = 2 THEN COALESCE(DATE(crm.actual_checkout_date), {$co})
                ELSE {$co}
            END AS DepartureDateRaw,
            CASE
                WHEN br.status = 2 THEN COALESCE(crm.actual_checkout_time, br.CheckoutTime, br.departure_time)
                ELSE COALESCE(br.departure_time, br.CheckoutTime)
            END AS DepartureTimeRaw,
            COALESCE(br.actual_arrival_date, br.arrival_date) AS RoomArrivalDateSort,
            {$co} AS RoomDepartureDateSort,
            COALESCE(CASE WHEN br.status = 2 THEN br.CheckoutTime END, br.departure_time, br.CheckoutTime, '00:00:00') AS RoomCheckoutTimeSort,
            COALESCE(br.ActutalNumOfDays, GREATEST(0, DATEDIFF({$co}, DATE(br.arrival_date))), 0) AS NumOfDays,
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
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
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
                AND {$coMoved} BETWEEN p_from_date AND p_to_date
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

    private function updateCheckedOutGuests(): void
    {
        $co = $this->checkoutDateExpr('br');

        // Keep 6-param signature: p_show_booking is a template-only param (ui_only=false, default=true in parameter_ui_schema).
        $this->recreateProcedure('rpt_checked_out_guests', <<<SQL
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
    /* MySQL mapping of ProVista sp_149 with children/babies, nationality counters, and D1 internal/0% filters (no is_availability filter). */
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
            COALESCE(DATE(brg.actual_checkout_date), {$co}) AS CheckoutDateRaw,
            COALESCE(DATE(brg.actual_checkout_date), {$co}) AS DepartureDateRaw,
            COALESCE(brg.actual_checkout_time, br.CheckoutTime, br.departure_time) AS DepartureTimeRaw,
            COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date) AS ArrivalDateRaw,
            COALESCE(brg.actual_arrival_time, br.arrival_time) AS ArrivalTimeRaw,
            COALESCE(br.actual_arrival_date, br.arrival_date) AS RoomArrivalDateSort,
            {$co} AS RoomDepartureDateSort,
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
            COALESCE(br.ActutalNumOfDays, GREATEST(0, DATEDIFF({$co}, DATE(br.arrival_date))), 0) AS NumOfDays,
            COALESCE(br.room_number, '') AS Room,
            COALESCE(br.adults, 0) AS Adult,
            COALESCE(br.babies, 0) + COALESCE(br.children_qty, 0) AS Child,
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
          AND COALESCE(DATE(brg.actual_checkout_date), {$co}) BETWEEN p_from_date AND p_to_date
          AND (p_company_id IS NULL OR p_company_id = 0 OR b.company_id = p_company_id)
          AND (p_booking_id IS NULL OR p_booking_id = 0 OR b.id = p_booking_id)
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')

        UNION ALL

        SELECT
            CONCAT('C:', bc.id) AS PersonKey,
            CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), b.id) AS BookingCode,
            b.id AS BookingId,
            CAST(b.id AS CHAR) AS BookingGroupKey,
            br.id AS RentalRoomId,
            bc.id AS CustomerId,
            COALESCE(crm.eff_status, 2) AS Status,
            COALESCE(DATE(crm.actual_checkout_date), {$co}) AS CheckoutDateRaw,
            COALESCE(DATE(crm.actual_checkout_date), {$co}) AS DepartureDateRaw,
            COALESCE(crm.actual_checkout_time, br.CheckoutTime, br.departure_time) AS DepartureTimeRaw,
            COALESCE(crm.actual_arrival_date, br.actual_arrival_date, br.arrival_date) AS ArrivalDateRaw,
            COALESCE(crm.actual_arrival_time, br.arrival_time) AS ArrivalTimeRaw,
            COALESCE(br.actual_arrival_date, br.arrival_date) AS RoomArrivalDateSort,
            {$co} AS RoomDepartureDateSort,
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
            COALESCE(br.ActutalNumOfDays, GREATEST(0, DATEDIFF({$co}, DATE(br.arrival_date))), 0) AS NumOfDays,
            COALESCE(br.room_number, '') AS Room,
            COALESCE(br.adults, 0) AS Adult,
            COALESCE(br.babies, 0) + COALESCE(br.children_qty, 0) AS Child,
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
          AND COALESCE(DATE(crm.actual_checkout_date), {$co}) BETWEEN p_from_date AND p_to_date
          AND (p_company_id IS NULL OR p_company_id = 0 OR b.company_id = p_company_id)
          AND (p_booking_id IS NULL OR p_booking_id = 0 OR b.id = p_booking_id)
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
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

    private function updateDayUseRooms(): void
    {
        $co = $this->checkoutDateExpr('br');
        $depTime = $this->checkoutTimeExpr('br');

        $this->recreateProcedure('rpt_day_use_rooms', <<<SQL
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
            DATE_FORMAT({$co}, '%d/%m/%Y'),
            IF({$depTime} IS NULL, '', CONCAT(' - ', TIME_FORMAT({$depTime}, '%H:%i')))
        ) AS DepartureDate,
        COALESCE(br.adults, 0) AS Adult,
        COALESCE(br.babies, 0) AS Baby,
        COALESCE(br.children_qty, 0) AS Child,
        COALESCE(br.babies, 0) + COALESCE(br.children_qty, 0) AS ChildTotal,
        CONCAT(COALESCE(br.adults, 0), '/', COALESCE(br.babies, 0) + COALESCE(br.children_qty, 0)) AS AdultChild,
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
      AND DATE(br.arrival_date) = {$co}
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
          SELECT 1 FROM booking_rooms AS prev
          WHERE prev.move_room = br.id
            AND prev.booking_id = br.booking_id
            AND prev.deleted_at IS NULL
            AND DATE(prev.arrival_date) < DATE(br.arrival_date)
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

    private function updateComplimentaryRooms(): void
    {
        $co = $this->checkoutDateExpr('br');

        $this->recreateProcedure('rpt_complimentary_rooms', <<<SQL
CREATE PROCEDURE `rpt_complimentary_rooms`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_room_rate_code VARCHAR(50)
)
    READS SQL DATA
BEGIN
    DECLARE v_system_date DATE;
    DECLARE v_tach_foc TINYINT DEFAULT 0;
    SELECT DATE(system_date) INTO v_system_date FROM system_date_rolls ORDER BY id DESC LIMIT 1;
    SET v_system_date = COALESCE(v_system_date, CURRENT_DATE());
    SELECT CASE WHEN LOWER(TRIM(COALESCE(MAX(value), '0'))) IN ('1', 'true', 'yes') THEN 1 ELSE 0 END INTO v_tach_foc
    FROM hotel_configs WHERE LOWER(name) = 'tachfoc';

    WITH RECURSIVE dates AS (
        SELECT p_from_date AS stay_date
        UNION ALL
        SELECT DATE_ADD(stay_date, INTERVAL 1 DAY)
        FROM dates
        WHERE stay_date < p_to_date
    ),
    daily_rm AS (
        SELECT sb.RentalRoomId1 AS rental_room_id, DATE(sb.Date) AS stay_date,
               SUM(COALESCE(rnb.rate, sb.Amount, 0)) AS room_rate,
               MAX(NULLIF(rnb.rate_code, '')) AS rate_code,
               MAX(CASE WHEN UPPER(COALESCE(p.payment_method_id, '')) = 'CL'
                          OR COALESCE(pm.is_free, 0) = 1 THEN 1 ELSE 0 END) AS has_free_payment,
               1 AS has_room_night
        FROM service_bills sb
        INNER JOIN room_night_bills rnb ON rnb.bill_id = sb.Ma AND rnb.is_room_night = 1
        LEFT JOIN payments p ON p.id = sb.PaymentId
        LEFT JOIN payment_methods pm ON pm.code = p.payment_method_id
        WHERE sb.ServiceId = 'RM'
          AND COALESCE(sb.Edit, 0) = 0
          AND sb.Date >= p_from_date
          AND sb.Date < DATE_ADD(p_to_date, INTERVAL 1 DAY)
        GROUP BY sb.RentalRoomId1, DATE(sb.Date)
    ),
    daily_setup_rm AS (
        SELECT brs.booking_room_id AS rental_room_id,
               brs.service_date AS stay_date,
               CAST(SUM(COALESCE(brs.total_amount, brs.quantity * brs.rate, 0)) AS DECIMAL(15,2)) AS room_rate,
               1 AS has_setup
        FROM booking_room_services brs
        WHERE brs.deleted_at IS NULL
          AND brs.service_code = 'RM'
          AND brs.service_date >= p_from_date
          AND brs.service_date < DATE_ADD(p_to_date, INTERVAL 1 DAY)
        GROUP BY brs.booking_room_id, brs.service_date
    ),
    room_days AS (
        SELECT br.id, d.stay_date,
               CASE
                   WHEN drm.has_room_night = 1 THEN drm.room_rate
                   WHEN dsr.has_setup = 1 THEN dsr.room_rate
                   ELSE COALESCE(br.rate, 0)
               END AS room_rate,
               UPPER(COALESCE(NULLIF(drm.rate_code, ''), NULLIF(br.rate_code, ''), '')) AS daily_rate_code,
               COALESCE(drm.has_room_night, 0) AS has_room_night,
               COALESCE(drm.has_free_payment, 0) AS has_free_payment
        FROM booking_rooms br
        CROSS JOIN dates d
        LEFT JOIN daily_rm drm ON drm.rental_room_id = br.id AND drm.stay_date = d.stay_date
        LEFT JOIN daily_setup_rm dsr ON dsr.rental_room_id = br.id AND dsr.stay_date = d.stay_date
        WHERE br.deleted_at IS NULL
          AND br.arrival_date <= p_to_date
          AND {$co} >= p_from_date
    ),
    eligible AS (
        SELECT rd.*, br.booking_id, br.room_number, br.room_class_id,
               br.arrival_date, {$co} AS checkout_date,
               br.ActutalNumOfDays, br.is_day_use, br.status, br.rate, br.rate_code,
               br.adults, br.babies, br.children_qty,
               b.note, b.company_id, b.booking_name
        FROM room_days rd
        INNER JOIN booking_rooms br ON br.id = rd.id
        INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL
        LEFT JOIN registration_statuses rs ON rs.booking_status_id = b.registration_status_id
        LEFT JOIN rooms r ON r.room_number = br.room_number
        WHERE br.deleted_at IS NULL
          AND COALESCE(rs.is_availability, 1) = 1
          AND (r.is_internal IS NULL OR r.is_internal = 0)
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
          AND br.status IN (0, 1, 2, 4, 100)
          AND (br.status <> 100 OR COALESCE(br.ActutalNumOfDays, 0) <> 0)
          AND rd.stay_date >= DATE(br.arrival_date)
          AND rd.stay_date <= DATE_ADD(DATE(br.arrival_date), INTERVAL GREATEST(CAST(COALESCE(br.ActutalNumOfDays, 0) AS SIGNED) - IF(COALESCE(br.is_day_use, 0) = 1, 0, 1), 0) DAY)
          AND (
              (v_tach_foc = 1
               AND (rd.stay_date >= v_system_date OR rd.has_room_night = 1)
               AND (rd.room_rate = 0 OR rd.has_free_payment = 1))
              OR
              (v_tach_foc <> 1
               AND (rd.stay_date >= v_system_date OR rd.has_room_night = 1)
               AND (
                  (rd.daily_rate_code LIKE 'FOC%' AND (rd.has_room_night = 0 OR rd.room_rate = 0))
                  OR rd.daily_rate_code LIKE 'HU%'
                  OR (rd.daily_rate_code NOT LIKE 'FOC%'
                      AND rd.daily_rate_code NOT LIKE 'HU%'
                      AND (rd.room_rate = 0 OR rd.has_free_payment = 1))
              ))
          )
    )
    SELECT e.stay_date AS StayDateGroup,
           CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), e.booking_id) AS BookingId,
           e.id AS RentalRoomId,
           COALESCE(e.booking_name, '') AS BookingName,
           COALESCE(NULLIF(TRIM(CONCAT_WS(' ', NULLIF(g.title, ''), g.full_name)), ''), e.booking_name, '') AS GuestName,
           e.room_number AS Room,
           rc.name AS RoomType,
           rc.code AS RoomTypeCode,
           DATE_FORMAT(e.arrival_date, '%d/%m/%Y') AS ArrivalDate,
           DATE_FORMAT(e.checkout_date, '%d/%m/%Y') AS DepartureDate,
           COALESCE(e.adults, 0) AS Adult,
           COALESCE(e.babies, 0) + COALESCE(e.children_qty, 0) AS ChildTotal,
           CONCAT(COALESCE(e.adults, 0), '/', COALESCE(e.babies, 0) + COALESCE(e.children_qty, 0)) AS AdultChild,
           c.name AS Company,
           CASE
               WHEN e.daily_rate_code LIKE 'FOC OWN%' THEN 'FOC OWNER'
               WHEN e.daily_rate_code LIKE 'FOC%' THEN 'FOC'
               WHEN e.daily_rate_code LIKE 'HU%' THEN 'HU'
               ELSE 'Compliment'
           END AS RoomRateCode,
           CAST(0 AS DECIMAL(15,2)) AS Rate,
           e.note AS Note,
           v_tach_foc AS TachFOCMode
    FROM eligible e
    LEFT JOIN room_classes rc ON rc.id = e.room_class_id
    LEFT JOIN booking_room_guests brg ON brg.booking_room_id = e.id
        AND brg.is_primary = 1 AND brg.status IN (0, 1, 2, 4, 100)
    LEFT JOIN guests g ON g.id = brg.guest_id
    LEFT JOIN companies c ON c.id = e.company_id
    LEFT JOIN hotel_settings hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings hs0)
    WHERE p_room_rate_code IS NULL OR p_room_rate_code = ''
       OR (UPPER(p_room_rate_code) = 'FOC' AND e.daily_rate_code LIKE 'FOC%' AND e.daily_rate_code NOT LIKE 'FOC OWN%')
       OR (UPPER(p_room_rate_code) IN ('FOC OWN', 'FOC OWNER') AND e.daily_rate_code LIKE 'FOC OWN%')
       OR (UPPER(p_room_rate_code) = 'HU' AND e.daily_rate_code LIKE 'HU%')
       OR (UPPER(p_room_rate_code) = 'COMPLIMENT'
           AND e.daily_rate_code NOT LIKE 'FOC%' AND e.daily_rate_code NOT LIKE 'HU%')
    ORDER BY e.stay_date, e.booking_id, e.room_number;
END
SQL);
    }

    private function updateArrivingRooms(): void
    {
        $co = $this->checkoutDateExpr('br');
        $depTime = $this->checkoutTimeExpr('br');

        $this->recreateProcedure('rpt_arriving_rooms', <<<SQL
CREATE PROCEDURE `rpt_arriving_rooms`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_room_class_id BIGINT,
    IN p_registration_status_id BIGINT,
    IN p_area VARCHAR(100),
    IN p_company_id BIGINT,
    IN p_booking_id BIGINT,
    IN p_show_main_guest TINYINT,
    IN p_show_room_rate TINYINT
)
    READS SQL DATA
BEGIN
    WITH RECURSIVE chain_walk AS (
        SELECT
            br0.id AS leaf_id,
            br0.id AS node_id,
            DATE(LEAST(DATE(br0.arrival_date), DATE(COALESCE(br0.actual_arrival_date, br0.arrival_date)))) AS node_arrival,
            br0.arrival_time AS node_arrival_time,
            0 AS depth
        FROM booking_rooms AS br0
        WHERE br0.deleted_at IS NULL
          AND br0.status IN (0, 1, 2)
        UNION ALL
        SELECT
            cw.leaf_id,
            prev.id AS node_id,
            DATE(LEAST(DATE(prev.arrival_date), DATE(COALESCE(prev.actual_arrival_date, prev.arrival_date)))) AS node_arrival,
            prev.arrival_time AS node_arrival_time,
            cw.depth + 1
        FROM chain_walk AS cw
        INNER JOIN booking_rooms AS prev
            ON prev.move_room = cw.node_id
           AND prev.id <> cw.node_id
           AND prev.deleted_at IS NULL
        WHERE cw.depth < 10
    ),
    chain_agg AS (
        SELECT
            leaf_id,
            CAST(NULLIF(SUBSTRING_INDEX(GROUP_CONCAT(COALESCE(CAST(node_arrival AS CHAR), '') ORDER BY depth DESC), ',', 1), '') AS DATE) AS chain_arrival_date,
            SUBSTRING_INDEX(
                GROUP_CONCAT(
                    IF(node_arrival_time IS NOT NULL, TIME_FORMAT(node_arrival_time, '%H:%i'), NULL)
                    ORDER BY depth DESC SEPARATOR ','
                ),
                ',',
                1
            ) AS chain_arrival_time,
            SUBSTRING_INDEX(GROUP_CONCAT(node_id ORDER BY depth DESC), ',', 1) AS root_id,
            GROUP_CONCAT(DISTINCT CAST(node_id AS CHAR) ORDER BY depth DESC SEPARATOR ',') AS chain_room_ids
        FROM chain_walk
        GROUP BY leaf_id
    )
    SELECT result.*
    FROM (
        SELECT
            DATE_FORMAT(COALESCE(ca.chain_arrival_date, LEAST(DATE(br.arrival_date), DATE(COALESCE(br.actual_arrival_date, br.arrival_date)))), '%d/%m/%Y') AS ArrivalDateGroup,
            CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), b.id, ' - ', b.booking_name) AS Booking,
            CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), b.id) AS BookingCode,
            b.id AS BookingId,
            b.id AS RegisterId,
            br.id AS RentalRoomId,
            CASE WHEN brg.is_primary = 1 THEN COALESCE(original.room_number, br.room_number, '') ELSE NULL END AS Room,
            CASE WHEN brg.is_primary = 1 THEN COALESCE(original_class.code, rc.code) ELSE NULL END AS RoomTypeCode,
            CASE WHEN brg.is_primary = 1 THEN COALESCE(original_class.name, rc.name) ELSE NULL END AS RoomType,
            CASE WHEN brg.is_primary = 1 THEN orc.name ELSE NULL END AS RoomTypeOriginal,
            TRIM(CONCAT_WS(' ', NULLIF(g.title, ''), g.full_name)) AS GuestName,
            CONCAT(
                DATE_FORMAT(COALESCE(ca.chain_arrival_date, LEAST(DATE(br.arrival_date), DATE(COALESCE(br.actual_arrival_date, br.arrival_date)))), '%d/%m/%Y'),
                IF(COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i')) IS NULL, '', CONCAT(' - ', COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i'))))
            ) AS ArrivalDate,
            CONCAT(
                DATE_FORMAT({$co}, '%d/%m/%Y'),
                IF({$depTime} IS NULL, '', CONCAT(' - ', TIME_FORMAT({$depTime}, '%H:%i')))
            ) AS DepartureDate,
            CASE WHEN brg.is_primary = 1 THEN br.extra_bed_qty ELSE NULL END AS ExtraBed,
            CASE
                WHEN brg.is_primary = 1 THEN
                    CASE
                        WHEN ca.root_id IS NOT NULL AND ca.root_id <> br.id
                            THEN GREATEST(0, DATEDIFF({$co}, ca.chain_arrival_date))
                        ELSE br.ActutalNumOfDays
                    END
                ELSE NULL
            END AS RoomNight,
            CASE
                WHEN brg.is_primary = 1 THEN
                    CASE WHEN original.id IS NOT NULL THEN COALESCE(original.adults, 0) ELSE COALESCE(br.adults, 0) END
                ELSE NULL
            END AS Adult,
            CASE
                WHEN brg.is_primary = 1 THEN
                    CASE
                        WHEN original.id IS NOT NULL THEN COALESCE(original.children_qty, 0) + COALESCE(original.babies, 0)
                        ELSE COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0)
                    END
                ELSE NULL
            END AS Child,
            CASE
                WHEN brg.is_primary = 1 THEN CONCAT(
                    CASE WHEN original.id IS NOT NULL THEN COALESCE(original.adults, 0) ELSE COALESCE(br.adults, 0) END,
                    ' / ',
                    CASE
                        WHEN original.id IS NOT NULL THEN COALESCE(original.children_qty, 0) + COALESCE(original.babies, 0)
                        ELSE COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0)
                    END
                )
                ELSE NULL
            END AS AdultChild,
            CASE
                WHEN brg.is_primary = 1 AND COALESCE(p_show_room_rate, 1) = 1 THEN
                    CASE WHEN original.id IS NOT NULL THEN original.rate ELSE br.rate END
                ELSE NULL
            END AS Rate,
            CASE WHEN brg.is_primary = 1 THEN NULLIF(CONCAT_WS(', ',
                IF(COALESCE(original.breakfast, br.breakfast, brg.breakfast, 0) = 1, 'BF', NULL),
                NULLIF((
                    SELECT GROUP_CONCAT(DISTINCT sr.code ORDER BY sr.sort_order, sr.code SEPARATOR ', ')
                    FROM booking_room_special_requests AS brsr
                    INNER JOIN special_requests AS sr ON sr.id = brsr.special_request_id
                    WHERE FIND_IN_SET(brsr.booking_room_id, COALESCE(ca.chain_room_ids, CAST(br.id AS CHAR))) > 0
                      AND (sr.code <> 'BF' OR COALESCE(original.breakfast, br.breakfast, brg.breakfast, 0) <> 1)
                ), '')
            ), '') ELSE NULL END AS Special,
            b.company_id AS CompanyId,
            c.name AS Company,
            COALESCE(NULLIF(TRIM(br.note), ''), b.note, '') AS Note,
            brg.is_primary AS IsMainGuest,
            g.guest_type AS GuestType,
            b.booking_name AS BookingName,
            COALESCE(original.breakfast, brg.breakfast, br.breakfast) AS Breakfast,
            g.phone AS Phone,
            CASE g.gender WHEN 0 THEN 'Nam' WHEN 1 THEN 'Nữ' ELSE 'Khác' END AS Gender,
            r.orders AS RoomOrder,
            COALESCE(rs.vietnamese, rs.name) AS BookingStatusName,
            b.special_requests AS SpecialDangKy
        FROM booking_rooms AS br
        INNER JOIN bookings AS b ON b.id = br.booking_id AND b.deleted_at IS NULL
        INNER JOIN booking_room_guests AS brg ON brg.booking_room_id = br.id AND brg.status IN (0, 1, 2)
        INNER JOIN guests AS g ON g.id = brg.guest_id
        INNER JOIN room_classes AS rc ON rc.id = br.room_class_id
        LEFT JOIN chain_agg AS ca ON ca.leaf_id = br.id
        LEFT JOIN booking_rooms AS original ON original.id = ca.root_id
        LEFT JOIN room_classes AS original_class ON original_class.id = original.room_class_id
        LEFT JOIN room_classes AS orc
            ON orc.id = CAST(SUBSTRING_INDEX(COALESCE(original.original_room_class_id, br.original_room_class_id), '-', 1) AS UNSIGNED)
        LEFT JOIN rooms AS r ON r.room_number = COALESCE(original.room_number, br.room_number)
        LEFT JOIN companies AS c ON c.id = b.company_id
        LEFT JOIN registration_statuses AS rs ON rs.booking_status_id = b.registration_status_id
        LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings hs0)
        WHERE br.deleted_at IS NULL
          AND br.status IN (0, 1, 2)
          AND b.status IN (0, 1, 2)
          AND (rs.id IS NULL OR rs.is_availability = 1)
          AND COALESCE(r.is_internal, 0) = 0
          AND (COALESCE(original.room_number, br.room_number) IS NULL OR COALESCE(original.room_number, br.room_number) NOT LIKE '0%')
          AND COALESCE(ca.chain_arrival_date, LEAST(DATE(br.arrival_date), DATE(COALESCE(br.actual_arrival_date, br.arrival_date)))) BETWEEN p_from_date AND p_to_date
          AND (COALESCE(p_show_main_guest, 1) = 0 OR brg.is_primary = 1)
          AND (p_area IS NULL OR p_area = '' OR r.area = p_area)
          AND (p_company_id IS NULL OR b.company_id = p_company_id)
          AND (p_booking_id IS NULL OR b.id = p_booking_id)
          AND (p_room_class_id IS NULL OR COALESCE(original.room_class_id, br.room_class_id) = p_room_class_id)
          AND (p_registration_status_id IS NULL OR b.registration_status_id = p_registration_status_id)

        UNION ALL

        SELECT
            DATE_FORMAT(COALESCE(ca.chain_arrival_date, LEAST(DATE(br.arrival_date), DATE(COALESCE(br.actual_arrival_date, br.arrival_date)))), '%d/%m/%Y') AS ArrivalDateGroup,
            CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), b.id, ' - ', b.booking_name) AS Booking,
            CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), b.id) AS BookingCode,
            b.id AS BookingId,
            b.id AS RegisterId,
            br.id AS RentalRoomId,
            NULL AS Room,
            NULL AS RoomTypeCode,
            NULL AS RoomType,
            NULL AS RoomTypeOriginal,
            TRIM(CONCAT_WS(' ', NULLIF(bc.title, ''), bc.full_name)) AS GuestName,
            CONCAT(
                DATE_FORMAT(COALESCE(ca.chain_arrival_date, LEAST(DATE(br.arrival_date), DATE(COALESCE(br.actual_arrival_date, br.arrival_date)))), '%d/%m/%Y'),
                IF(COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i')) IS NULL, '', CONCAT(' - ', COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i'))))
            ) AS ArrivalDate,
            CONCAT(
                DATE_FORMAT({$co}, '%d/%m/%Y'),
                IF({$depTime} IS NULL, '', CONCAT(' - ', TIME_FORMAT({$depTime}, '%H:%i')))
            ) AS DepartureDate,
            NULL AS ExtraBed,
            NULL AS RoomNight,
            NULL AS Adult,
            NULL AS Child,
            NULL AS AdultChild,
            NULL AS Rate,
            NULL AS Special,
            b.company_id AS CompanyId,
            c.name AS Company,
            COALESCE(NULLIF(TRIM(br.note), ''), b.note, '') AS Note,
            -1 AS IsMainGuest,
            bc.age_group AS GuestType,
            b.booking_name AS BookingName,
            COALESCE(original.breakfast, br.breakfast) AS Breakfast,
            bc.phone AS Phone,
            CASE bc.gender WHEN 0 THEN 'Nam' WHEN 1 THEN 'Nữ' ELSE 'Khác' END AS Gender,
            r.orders AS RoomOrder,
            NULL AS BookingStatusName,
            b.special_requests AS SpecialDangKy
        FROM booking_rooms AS br
        INNER JOIN bookings AS b ON b.id = br.booking_id AND b.deleted_at IS NULL
        LEFT JOIN chain_agg AS ca ON ca.leaf_id = br.id
        LEFT JOIN booking_rooms AS original ON original.id = ca.root_id
        INNER JOIN booking_children AS bc
            ON (
                (FIND_IN_SET(bc.booking_room_id, COALESCE(ca.chain_room_ids, CAST(br.id AS CHAR))) > 0 AND bc.child_status IN (0, 1, 2))
                OR EXISTS (
                    SELECT 1
                    FROM booking_room_children AS brc
                    WHERE brc.booking_child_id = bc.id
                      AND brc.booking_room_id = br.id
                      AND brc.status IN (0, 1, 2)
                )
            )
        LEFT JOIN rooms AS r ON r.room_number = COALESCE(original.room_number, br.room_number)
        LEFT JOIN companies AS c ON c.id = b.company_id
        LEFT JOIN registration_statuses AS rs ON rs.booking_status_id = b.registration_status_id
        LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings hs0)
        WHERE COALESCE(p_show_main_guest, 1) = 0
          AND br.deleted_at IS NULL
          AND br.status IN (0, 1, 2)
          AND b.status IN (0, 1, 2)
          AND (rs.id IS NULL OR rs.is_availability = 1)
          AND COALESCE(r.is_internal, 0) = 0
          AND (COALESCE(original.room_number, br.room_number) IS NULL OR COALESCE(original.room_number, br.room_number) NOT LIKE '0%')
          AND COALESCE(ca.chain_arrival_date, LEAST(DATE(br.arrival_date), DATE(COALESCE(br.actual_arrival_date, br.arrival_date)))) BETWEEN p_from_date AND p_to_date
          AND (p_area IS NULL OR p_area = '' OR r.area = p_area)
          AND (p_company_id IS NULL OR b.company_id = p_company_id)
          AND (p_booking_id IS NULL OR b.id = p_booking_id)
          AND (p_room_class_id IS NULL OR COALESCE(original.room_class_id, br.room_class_id) = p_room_class_id)
          AND (p_registration_status_id IS NULL OR b.registration_status_id = p_registration_status_id)
    ) AS result
    ORDER BY result.RoomOrder, result.RentalRoomId, result.IsMainGuest DESC, result.GuestName;
END
SQL);
    }

    private function updateDepartingRooms(): void
    {
        $co = $this->checkoutDateExpr('br');
        $depTime = $this->checkoutTimeExpr('br');

        $this->recreateProcedure('rpt_departing_rooms', <<<SQL
CREATE PROCEDURE `rpt_departing_rooms`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_room_class_id BIGINT,
    IN p_registration_status_id BIGINT,
    IN p_area VARCHAR(100),
    IN p_company_id BIGINT,
    IN p_booking_id BIGINT,
    IN p_show_main_guest TINYINT,
    IN p_show_room_rate TINYINT,
    IN p_show_services_amount TINYINT
)
    READS SQL DATA
BEGIN
    WITH RECURSIVE chain_walk AS (
        SELECT
            br0.id AS leaf_id,
            br0.id AS node_id,
            DATE(LEAST(DATE(br0.arrival_date), DATE(COALESCE(br0.actual_arrival_date, br0.arrival_date)))) AS node_arrival,
            br0.arrival_time AS node_arrival_time,
            0 AS depth
        FROM booking_rooms AS br0
        WHERE br0.deleted_at IS NULL
          AND br0.status IN (0, 1, 2)
        UNION ALL
        SELECT
            cw.leaf_id,
            prev.id AS node_id,
            DATE(LEAST(DATE(prev.arrival_date), DATE(COALESCE(prev.actual_arrival_date, prev.arrival_date)))) AS node_arrival,
            prev.arrival_time AS node_arrival_time,
            cw.depth + 1
        FROM chain_walk AS cw
        INNER JOIN booking_rooms AS prev
            ON prev.move_room = cw.node_id
           AND prev.id <> cw.node_id
           AND prev.deleted_at IS NULL
        WHERE cw.depth < 10
    ),
    chain_agg AS (
        SELECT
            leaf_id,
            CAST(NULLIF(SUBSTRING_INDEX(GROUP_CONCAT(COALESCE(CAST(node_arrival AS CHAR), '') ORDER BY depth DESC), ',', 1), '') AS DATE) AS chain_arrival_date,
            SUBSTRING_INDEX(
                GROUP_CONCAT(
                    IF(node_arrival_time IS NOT NULL, TIME_FORMAT(node_arrival_time, '%H:%i'), NULL)
                    ORDER BY depth DESC SEPARATOR ','
                ),
                ',',
                1
            ) AS chain_arrival_time,
            SUBSTRING_INDEX(GROUP_CONCAT(node_id ORDER BY depth DESC), ',', 1) AS root_id,
            GROUP_CONCAT(DISTINCT CAST(node_id AS CHAR) ORDER BY depth DESC SEPARATOR ',') AS chain_room_ids
        FROM chain_walk
        GROUP BY leaf_id
    )
    SELECT
        base.*,
        CASE
            WHEN SUM(base.RoomQuantity) OVER () = 0 THEN 0
            ELSE ROUND(
                SUM(base.RoomQuantity) OVER (PARTITION BY base.SummaryRoomTypeCode)
                * 100 / SUM(base.RoomQuantity) OVER (),
                2
            )
        END AS RoomTypePercent
    FROM (
        SELECT
            {$co} AS DepartureDateSort,
            DATE_FORMAT({$co}, '%d/%m/%Y') AS DepartureDateGroup,
            CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), b.id, ' - ', b.booking_name) AS Booking,
            CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), b.id) AS BookingCode,
            b.id AS BookingId,
            b.id AS RegisterId,
            br.id AS RentalRoomId,
            CASE WHEN brg.is_primary = 1 THEN COALESCE(br.room_number, '') ELSE NULL END AS Room,
            CASE WHEN brg.is_primary = 1 THEN rc.code ELSE NULL END AS RoomTypeCode,
            CASE WHEN brg.is_primary = 1 THEN rc.name ELSE NULL END AS RoomType,
            rc.code AS SummaryRoomTypeCode,
            CASE WHEN brg.is_primary = 1 THEN orc.name ELSE NULL END AS RoomTypeOriginal,
            TRIM(CONCAT_WS(' ', NULLIF(g.title, ''), g.full_name)) AS GuestName,
            CONCAT(
                DATE_FORMAT(COALESCE(ca.chain_arrival_date, br.arrival_date), '%d/%m/%Y'),
                IF(COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i')) IS NULL, '', CONCAT(' - ', COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i'))))
            ) AS ArrivalDate,
            CONCAT(
                DATE_FORMAT({$co}, '%d/%m/%Y'),
                IF({$depTime} IS NULL, '', CONCAT(' - ', TIME_FORMAT({$depTime}, '%H:%i')))
            ) AS DepartureDate,
            CASE WHEN brg.is_primary = 1 THEN br.extra_bed_qty ELSE NULL END AS ExtraBed,
            CASE
                WHEN brg.is_primary = 1 AND COALESCE(p_show_room_rate, 1) = 1
                    THEN br.extra_bed_rate
                ELSE NULL
            END AS ExtraBedRate,
            CASE
                WHEN brg.is_primary = 1 THEN
                    CASE
                        WHEN ca.root_id IS NOT NULL AND ca.root_id <> br.id
                            THEN GREATEST(0, DATEDIFF({$co}, ca.chain_arrival_date))
                        ELSE br.ActutalNumOfDays
                    END
                ELSE NULL
            END AS RoomNight,
            CASE WHEN brg.is_primary = 1 THEN COALESCE(br.adults, 0) ELSE NULL END AS Adult,
            CASE WHEN brg.is_primary = 1 THEN COALESCE(br.babies, 0) ELSE NULL END AS Infant,
            CASE WHEN brg.is_primary = 1 THEN COALESCE(br.children_qty, 0) ELSE NULL END AS Child,
            CASE WHEN brg.is_primary = 1 THEN COALESCE(br.babies, 0) + COALESCE(br.children_qty, 0) ELSE NULL END AS InfantChild,
            CASE
                WHEN brg.is_primary = 1
                    THEN CONCAT(COALESCE(br.adults, 0), ' / ', COALESCE(br.babies, 0) + COALESCE(br.children_qty, 0))
                ELSE NULL
            END AS AdultInfantChild,
            CASE
                WHEN brg.is_primary = 1 AND COALESCE(p_show_room_rate, 1) = 1 THEN br.rate
                ELSE NULL
            END AS Rate,
            CASE
                WHEN brg.is_primary = 1
                    AND COALESCE(p_show_room_rate, 1) = 1
                    AND COALESCE(p_show_services_amount, 1) = 1
                THEN (
                    SELECT COALESCE(SUM(sb.Amount), 0)
                    FROM service_bills AS sb
                    WHERE COALESCE(NULLIF(TRIM(sb.RentalRoomId2), ''), sb.RentalRoomId1) = br.id
                      AND COALESCE(sb.Edit, 0) = 0
                      AND COALESCE(sb.Status, 1) <> 3
                      AND sb.ServiceId <> 'RM'
                )
                ELSE NULL
            END AS AmountServices,
            CASE WHEN brg.is_primary = 1 THEN NULLIF(CONCAT_WS(', ',
                IF(COALESCE(br.breakfast, original.breakfast, brg.breakfast, 0) = 1, 'BF', NULL),
                NULLIF((
                    SELECT GROUP_CONCAT(DISTINCT sr.code ORDER BY sr.sort_order, sr.code SEPARATOR ', ')
                    FROM booking_room_special_requests AS brsr
                    INNER JOIN special_requests AS sr ON sr.id = brsr.special_request_id
                    WHERE FIND_IN_SET(brsr.booking_room_id, COALESCE(ca.chain_room_ids, CAST(br.id AS CHAR))) > 0
                      AND (sr.code <> 'BF' OR COALESCE(br.breakfast, original.breakfast, brg.breakfast, 0) <> 1)
                ), '')
            ), '') ELSE NULL END AS Special,
            b.company_id AS CompanyId,
            c.name AS Company,
            COALESCE(br.note, b.note) AS Note,
            brg.is_primary AS IsMainGuest,
            g.guest_type AS GuestType,
            b.booking_name AS BookingName,
            COALESCE(brg.breakfast, br.breakfast) AS Breakfast,
            g.phone AS Phone,
            CASE g.gender WHEN 0 THEN 'Nam' WHEN 1 THEN 'Nữ' ELSE 'Khác' END AS Gender,
            r.orders AS RoomOrder,
            COALESCE(rs.vietnamese, rs.name) AS BookingStatusName,
            b.special_requests AS SpecialDangKy,
            CASE WHEN brg.is_primary = 1 THEN 1 ELSE 0 END AS RoomQuantity
        FROM booking_rooms AS br
        INNER JOIN bookings AS b ON b.id = br.booking_id AND b.deleted_at IS NULL
        INNER JOIN booking_room_guests AS brg
            ON brg.booking_room_id = br.id
           AND brg.status IN (0, 1, 2)
           AND (brg.actual_checkout_date IS NULL OR DATE(brg.actual_checkout_date) >= {$co})
        INNER JOIN guests AS g ON g.id = brg.guest_id
        INNER JOIN room_classes AS rc ON rc.id = br.room_class_id
        LEFT JOIN chain_agg AS ca ON ca.leaf_id = br.id
        LEFT JOIN booking_rooms AS original ON original.id = ca.root_id
        LEFT JOIN room_classes AS orc
            ON orc.id = CAST(SUBSTRING_INDEX(br.original_room_class_id, '-', 1) AS UNSIGNED)
        LEFT JOIN rooms AS r ON r.room_number = br.room_number
        LEFT JOIN companies AS c ON c.id = b.company_id
        LEFT JOIN registration_statuses AS rs ON rs.booking_status_id = b.registration_status_id
        LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings hs0)
        WHERE br.deleted_at IS NULL
          AND br.status IN (0, 1, 2)
          AND b.status IN (0, 1, 2)
          AND (rs.id IS NULL OR rs.is_availability = 1)
          AND {$co} BETWEEN p_from_date AND p_to_date
          AND (COALESCE(p_show_main_guest, 1) = 0 OR brg.is_primary = 1)
          AND (p_area IS NULL OR p_area = '' OR r.area = p_area)
          AND (p_company_id IS NULL OR b.company_id = p_company_id)
          AND (p_booking_id IS NULL OR b.id = p_booking_id)
          AND (p_room_class_id IS NULL OR br.room_class_id = p_room_class_id)
          AND (p_registration_status_id IS NULL OR b.registration_status_id = p_registration_status_id)
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')

        UNION ALL

        SELECT
            {$co} AS DepartureDateSort,
            DATE_FORMAT({$co}, '%d/%m/%Y') AS DepartureDateGroup,
            CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), b.id, ' - ', b.booking_name) AS Booking,
            CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), b.id) AS BookingCode,
            b.id AS BookingId,
            b.id AS RegisterId,
            br.id AS RentalRoomId,
            NULL AS Room,
            NULL AS RoomTypeCode,
            NULL AS RoomType,
            rc.code AS SummaryRoomTypeCode,
            NULL AS RoomTypeOriginal,
            TRIM(CONCAT_WS(' ', NULLIF(bc.title, ''), bc.full_name)) AS GuestName,
            CONCAT(
                DATE_FORMAT(COALESCE(ca.chain_arrival_date, br.arrival_date), '%d/%m/%Y'),
                IF(COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i')) IS NULL, '', CONCAT(' - ', COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i'))))
            ) AS ArrivalDate,
            CONCAT(
                DATE_FORMAT({$co}, '%d/%m/%Y'),
                IF({$depTime} IS NULL, '', CONCAT(' - ', TIME_FORMAT({$depTime}, '%H:%i')))
            ) AS DepartureDate,
            NULL AS ExtraBed,
            NULL AS ExtraBedRate,
            NULL AS RoomNight,
            NULL AS Adult,
            NULL AS Infant,
            NULL AS Child,
            NULL AS InfantChild,
            NULL AS AdultInfantChild,
            NULL AS Rate,
            NULL AS AmountServices,
            NULL AS Special,
            b.company_id AS CompanyId,
            c.name AS Company,
            COALESCE(br.note, b.note) AS Note,
            -1 AS IsMainGuest,
            bc.age_group AS GuestType,
            b.booking_name AS BookingName,
            br.breakfast AS Breakfast,
            bc.phone AS Phone,
            CASE bc.gender WHEN 0 THEN 'Nam' WHEN 1 THEN 'Nữ' ELSE 'Khác' END AS Gender,
            r.orders AS RoomOrder,
            NULL AS BookingStatusName,
            b.special_requests AS SpecialDangKy,
            0 AS RoomQuantity
        FROM booking_rooms AS br
        INNER JOIN bookings AS b ON b.id = br.booking_id AND b.deleted_at IS NULL
        LEFT JOIN chain_agg AS ca ON ca.leaf_id = br.id
        INNER JOIN booking_children AS bc
            ON (
                EXISTS (
                    SELECT 1
                    FROM booking_room_children AS brc
                    WHERE brc.booking_child_id = bc.id
                      AND brc.booking_room_id = br.id
                      AND brc.status IN (0, 1, 2)
                      AND (brc.actual_checkout_date IS NULL OR DATE(brc.actual_checkout_date) >= {$co})
                )
                OR (
                    NOT EXISTS (SELECT 1 FROM booking_room_children AS brc0 WHERE brc0.booking_child_id = bc.id)
                    AND FIND_IN_SET(bc.booking_room_id, COALESCE(ca.chain_room_ids, CAST(br.id AS CHAR))) > 0
                    AND bc.child_status IN (0, 1, 2)
                )
            )
        INNER JOIN room_classes AS rc ON rc.id = br.room_class_id
        LEFT JOIN rooms AS r ON r.room_number = br.room_number
        LEFT JOIN companies AS c ON c.id = b.company_id
        LEFT JOIN registration_statuses AS rs ON rs.booking_status_id = b.registration_status_id
        LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings hs0)
        WHERE COALESCE(p_show_main_guest, 1) = 0
          AND br.deleted_at IS NULL
          AND br.status IN (0, 1, 2)
          AND b.status IN (0, 1, 2)
          AND (rs.id IS NULL OR rs.is_availability = 1)
          AND {$co} BETWEEN p_from_date AND p_to_date
          AND (p_area IS NULL OR p_area = '' OR r.area = p_area)
          AND (p_company_id IS NULL OR b.company_id = p_company_id)
          AND (p_booking_id IS NULL OR b.id = p_booking_id)
          AND (p_room_class_id IS NULL OR br.room_class_id = p_room_class_id)
          AND (p_registration_status_id IS NULL OR b.registration_status_id = p_registration_status_id)
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
    ) AS base
    ORDER BY base.DepartureDateSort, base.CompanyId, base.BookingId,
        base.RoomOrder, base.RentalRoomId, base.IsMainGuest DESC, base.GuestName;
END
SQL);
    }

    private function updateDueInRooms(): void
    {
        $co = $this->checkoutDateExpr('br');
        $depTime = $this->checkoutTimeExpr('br');

        $this->recreateProcedure('rpt_due_in_rooms', <<<SQL
CREATE PROCEDURE `rpt_due_in_rooms`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_area VARCHAR(100),
    IN p_company_id BIGINT,
    IN p_booking_id BIGINT,
    IN p_room_class_id BIGINT,
    IN p_registration_status_id BIGINT,
    IN p_show_main_guest TINYINT
)
    READS SQL DATA
BEGIN
    WITH RECURSIVE chain_walk AS (
        SELECT
            br0.id AS leaf_id,
            br0.id AS node_id,
            DATE(LEAST(DATE(br0.arrival_date), DATE(COALESCE(br0.actual_arrival_date, br0.arrival_date)))) AS node_arrival,
            br0.arrival_time AS node_arrival_time,
            0 AS depth
        FROM booking_rooms AS br0
        WHERE br0.deleted_at IS NULL
          AND br0.status IN (0, 1, 2)
        UNION ALL
        SELECT
            cw.leaf_id,
            prev.id AS node_id,
            DATE(LEAST(DATE(prev.arrival_date), DATE(COALESCE(prev.actual_arrival_date, prev.arrival_date)))) AS node_arrival,
            prev.arrival_time AS node_arrival_time,
            cw.depth + 1
        FROM chain_walk AS cw
        INNER JOIN booking_rooms AS prev
            ON prev.move_room = cw.node_id
           AND prev.id <> cw.node_id
           AND prev.deleted_at IS NULL
        WHERE cw.depth < 10
    ),
    chain_agg AS (
        SELECT
            leaf_id,
            CAST(NULLIF(SUBSTRING_INDEX(GROUP_CONCAT(COALESCE(CAST(node_arrival AS CHAR), '') ORDER BY depth DESC), ',', 1), '') AS DATE) AS chain_arrival_date,
            SUBSTRING_INDEX(
                GROUP_CONCAT(
                    IF(node_arrival_time IS NOT NULL, TIME_FORMAT(node_arrival_time, '%H:%i'), NULL)
                    ORDER BY depth DESC SEPARATOR ','
                ),
                ',',
                1
            ) AS chain_arrival_time,
            SUBSTRING_INDEX(GROUP_CONCAT(node_id ORDER BY depth DESC), ',', 1) AS root_id,
            GROUP_CONCAT(DISTINCT CAST(node_id AS CHAR) ORDER BY depth DESC SEPARATOR ',') AS chain_room_ids
        FROM chain_walk
        GROUP BY leaf_id
    )
    SELECT
        CASE
            WHEN base.RoomQuantity = 1 THEN CAST(SUM(base.RoomQuantity) OVER (
                PARTITION BY base.ArrivalDateSort
                ORDER BY base.RoomOrder, base.BookingId, base.RentalRoomId, base.IsMainGuest DESC, base.GuestName
                ROWS BETWEEN UNBOUNDED PRECEDING AND CURRENT ROW
            ) AS UNSIGNED)
            ELSE NULL
        END AS STT,
        base.*
    FROM (
        SELECT
            COALESCE(ca.chain_arrival_date, LEAST(DATE(br.arrival_date), DATE(COALESCE(br.actual_arrival_date, br.arrival_date)))) AS ArrivalDateSort,
            DATE_FORMAT(COALESCE(ca.chain_arrival_date, LEAST(DATE(br.arrival_date), DATE(COALESCE(br.actual_arrival_date, br.arrival_date)))), '%d/%m/%Y') AS ArrivalDateGroup,
            CASE WHEN brg.is_primary = 1 THEN CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), b.id) ELSE NULL END AS BookingCode,
            b.id AS BookingId,
            b.id AS RegisterId,
            br.id AS RentalRoomId,
            CASE WHEN brg.is_primary = 1 THEN COALESCE(original.room_number, br.room_number, '') ELSE NULL END AS Room,
            CASE WHEN brg.is_primary = 1 THEN COALESCE(original_class.code, rc.code) ELSE NULL END AS RoomType,
            CASE WHEN brg.is_primary = 1 THEN COALESCE(original_class.code, rc.code) ELSE NULL END AS RoomTypeCode,
            CASE WHEN brg.is_primary = 1 THEN orc.name ELSE NULL END AS RoomTypeOriginal,
            TRIM(CONCAT_WS(' ', NULLIF(g.title, ''), g.full_name)) AS GuestName,
            CONCAT(
                DATE_FORMAT(COALESCE(ca.chain_arrival_date, LEAST(DATE(br.arrival_date), DATE(COALESCE(br.actual_arrival_date, br.arrival_date)))), '%d/%m/%Y'),
                IF(COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i')) IS NULL, '', CONCAT(' - ', COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i'))))
            ) AS ArrivalDate,
            CONCAT(
                DATE_FORMAT({$co}, '%d/%m/%Y'),
                IF({$depTime} IS NULL, '', CONCAT(' - ', TIME_FORMAT({$depTime}, '%H:%i')))
            ) AS DepartureDate,
            CASE
                WHEN brg.is_primary = 1 THEN
                    CASE
                        WHEN ca.root_id IS NOT NULL AND ca.root_id <> br.id
                            THEN GREATEST(0, DATEDIFF({$co}, ca.chain_arrival_date))
                        ELSE br.ActutalNumOfDays
                    END
                ELSE NULL
            END AS RoomNight,
            CASE WHEN brg.is_primary = 1 THEN br.extra_bed_qty ELSE NULL END AS ExtraBed,
            CASE
                WHEN brg.is_primary = 1 THEN
                    CASE WHEN original.id IS NOT NULL THEN COALESCE(original.adults, 0) ELSE COALESCE(br.adults, 0) END
                ELSE NULL
            END AS Adult,
            CASE
                WHEN brg.is_primary = 1 THEN
                    CASE
                        WHEN original.id IS NOT NULL THEN COALESCE(original.children_qty, 0) + COALESCE(original.babies, 0)
                        ELSE COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0)
                    END
                ELSE NULL
            END AS Child,
            CASE
                WHEN brg.is_primary = 1 THEN CONCAT(
                    CASE WHEN original.id IS NOT NULL THEN COALESCE(original.adults, 0) ELSE COALESCE(br.adults, 0) END,
                    ' / ',
                    CASE
                        WHEN original.id IS NOT NULL THEN COALESCE(original.children_qty, 0) + COALESCE(original.babies, 0)
                        ELSE COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0)
                    END
                )
                ELSE NULL
            END AS AdultChild,
            CASE
                WHEN brg.is_primary = 1 THEN
                    CASE WHEN original.id IS NOT NULL THEN original.rate ELSE br.rate END
                ELSE NULL
            END AS Rate,
            b.company_id AS CompanyId,
            c.name AS Company,
            b.booking_name AS BookingName,
            CASE WHEN brg.is_primary = 1 THEN COALESCE(rs.vietnamese, rs.name) ELSE NULL END AS BookingStatusName,
            COALESCE(NULLIF(TRIM(br.note), ''), b.note, '') AS Note,
            brg.is_primary AS IsMainGuest,
            r.orders AS RoomOrder,
            CASE WHEN brg.is_primary = 1 THEN 1 ELSE 0 END AS RoomQuantity
        FROM booking_rooms AS br
        INNER JOIN bookings AS b ON b.id = br.booking_id AND b.deleted_at IS NULL
        INNER JOIN booking_room_guests AS brg ON brg.booking_room_id = br.id AND brg.status IN (0, 1, 2)
        INNER JOIN guests AS g ON g.id = brg.guest_id
        INNER JOIN room_classes AS rc ON rc.id = br.room_class_id
        LEFT JOIN chain_agg AS ca ON ca.leaf_id = br.id
        LEFT JOIN booking_rooms AS original ON original.id = ca.root_id
        LEFT JOIN room_classes AS original_class ON original_class.id = original.room_class_id
        LEFT JOIN room_classes AS orc
            ON orc.id = CAST(SUBSTRING_INDEX(COALESCE(original.original_room_class_id, br.original_room_class_id), '-', 1) AS UNSIGNED)
        LEFT JOIN rooms AS r ON r.room_number = COALESCE(original.room_number, br.room_number)
        LEFT JOIN companies AS c ON c.id = b.company_id
        LEFT JOIN registration_statuses AS rs ON rs.booking_status_id = b.registration_status_id
        LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings hs0)
        WHERE br.deleted_at IS NULL
          AND br.status IN (0, 1, 2)
          AND b.status IN (0, 1, 2)
          AND (rs.id IS NULL OR rs.is_availability = 1)
          AND COALESCE(r.is_internal, 0) = 0
          AND (COALESCE(original.room_number, br.room_number) IS NULL OR COALESCE(original.room_number, br.room_number) NOT LIKE '0%')
          AND COALESCE(ca.chain_arrival_date, LEAST(DATE(br.arrival_date), DATE(COALESCE(br.actual_arrival_date, br.arrival_date)))) BETWEEN p_from_date AND p_to_date
          AND (COALESCE(p_show_main_guest, 1) = 0 OR brg.is_primary = 1)
          AND (p_area IS NULL OR p_area = '' OR p_area = '0' OR r.area = p_area)
          AND (p_company_id IS NULL OR p_company_id = 0 OR b.company_id = p_company_id)
          AND (p_booking_id IS NULL OR p_booking_id = 0 OR b.id = p_booking_id)
          AND (p_room_class_id IS NULL OR p_room_class_id = 0 OR COALESCE(original.room_class_id, br.room_class_id) = p_room_class_id)
          AND (p_registration_status_id IS NULL OR p_registration_status_id = 0 OR b.registration_status_id = p_registration_status_id)

        UNION ALL

        SELECT
            COALESCE(ca.chain_arrival_date, LEAST(DATE(br.arrival_date), DATE(COALESCE(br.actual_arrival_date, br.arrival_date)))) AS ArrivalDateSort,
            DATE_FORMAT(COALESCE(ca.chain_arrival_date, LEAST(DATE(br.arrival_date), DATE(COALESCE(br.actual_arrival_date, br.arrival_date)))), '%d/%m/%Y') AS ArrivalDateGroup,
            NULL AS BookingCode,
            b.id AS BookingId,
            b.id AS RegisterId,
            br.id AS RentalRoomId,
            NULL AS Room,
            NULL AS RoomType,
            NULL AS RoomTypeCode,
            NULL AS RoomTypeOriginal,
            TRIM(CONCAT_WS(' ', NULLIF(bc.title, ''), bc.full_name)) AS GuestName,
            CONCAT(
                DATE_FORMAT(COALESCE(ca.chain_arrival_date, LEAST(DATE(br.arrival_date), DATE(COALESCE(br.actual_arrival_date, br.arrival_date)))), '%d/%m/%Y'),
                IF(COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i')) IS NULL, '', CONCAT(' - ', COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i'))))
            ) AS ArrivalDate,
            CONCAT(
                DATE_FORMAT({$co}, '%d/%m/%Y'),
                IF({$depTime} IS NULL, '', CONCAT(' - ', TIME_FORMAT({$depTime}, '%H:%i')))
            ) AS DepartureDate,
            NULL AS RoomNight,
            NULL AS ExtraBed,
            NULL AS Adult,
            NULL AS Child,
            NULL AS AdultChild,
            NULL AS Rate,
            b.company_id AS CompanyId,
            c.name AS Company,
            b.booking_name AS BookingName,
            NULL AS BookingStatusName,
            COALESCE(NULLIF(TRIM(br.note), ''), b.note, '') AS Note,
            -1 AS IsMainGuest,
            r.orders AS RoomOrder,
            0 AS RoomQuantity
        FROM booking_rooms AS br
        INNER JOIN bookings AS b ON b.id = br.booking_id AND b.deleted_at IS NULL
        LEFT JOIN chain_agg AS ca ON ca.leaf_id = br.id
        LEFT JOIN booking_rooms AS original ON original.id = ca.root_id
        INNER JOIN booking_children AS bc
            ON (
                (FIND_IN_SET(bc.booking_room_id, COALESCE(ca.chain_room_ids, CAST(br.id AS CHAR))) > 0 AND bc.child_status IN (0, 1, 2))
                OR EXISTS (
                    SELECT 1
                    FROM booking_room_children AS brc
                    WHERE brc.booking_child_id = bc.id
                      AND brc.booking_room_id = br.id
                      AND brc.status IN (0, 1, 2)
                )
            )
        LEFT JOIN rooms AS r ON r.room_number = COALESCE(original.room_number, br.room_number)
        LEFT JOIN companies AS c ON c.id = b.company_id
        LEFT JOIN registration_statuses AS rs ON rs.booking_status_id = b.registration_status_id
        WHERE COALESCE(p_show_main_guest, 1) = 0
          AND br.deleted_at IS NULL
          AND br.status IN (0, 1, 2)
          AND b.status IN (0, 1, 2)
          AND (rs.id IS NULL OR rs.is_availability = 1)
          AND COALESCE(r.is_internal, 0) = 0
          AND (COALESCE(original.room_number, br.room_number) IS NULL OR COALESCE(original.room_number, br.room_number) NOT LIKE '0%')
          AND COALESCE(ca.chain_arrival_date, LEAST(DATE(br.arrival_date), DATE(COALESCE(br.actual_arrival_date, br.arrival_date)))) BETWEEN p_from_date AND p_to_date
          AND (p_area IS NULL OR p_area = '' OR p_area = '0' OR r.area = p_area)
          AND (p_company_id IS NULL OR p_company_id = 0 OR b.company_id = p_company_id)
          AND (p_booking_id IS NULL OR p_booking_id = 0 OR b.id = p_booking_id)
          AND (p_room_class_id IS NULL OR p_room_class_id = 0 OR COALESCE(original.room_class_id, br.room_class_id) = p_room_class_id)
          AND (p_registration_status_id IS NULL OR p_registration_status_id = 0 OR b.registration_status_id = p_registration_status_id)
    ) AS base
    ORDER BY base.ArrivalDateSort, base.RoomOrder, base.BookingId,
        base.RentalRoomId, base.IsMainGuest DESC, base.GuestName;
END
SQL);
    }

    private function updateDueOutRooms(): void
    {
        $co = $this->checkoutDateExpr('br');
        $depTime = $this->checkoutTimeExpr('br');

        $this->recreateProcedure('rpt_due_out_rooms', <<<SQL
CREATE PROCEDURE `rpt_due_out_rooms`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_room_class_id BIGINT,
    IN p_registration_status_id BIGINT,
    IN p_area VARCHAR(100),
    IN p_company_id BIGINT,
    IN p_booking_id BIGINT,
    IN p_show_main_guest TINYINT
)
    READS SQL DATA
BEGIN
    WITH RECURSIVE chain_walk AS (
        SELECT
            br0.id AS leaf_id,
            br0.id AS node_id,
            DATE(LEAST(DATE(br0.arrival_date), DATE(COALESCE(br0.actual_arrival_date, br0.arrival_date)))) AS node_arrival,
            br0.arrival_time AS node_arrival_time,
            0 AS depth
        FROM booking_rooms AS br0
        WHERE br0.deleted_at IS NULL
          AND br0.status IN (0, 1, 2)
        UNION ALL
        SELECT
            cw.leaf_id,
            prev.id AS node_id,
            DATE(LEAST(DATE(prev.arrival_date), DATE(COALESCE(prev.actual_arrival_date, prev.arrival_date)))) AS node_arrival,
            prev.arrival_time AS node_arrival_time,
            cw.depth + 1
        FROM chain_walk AS cw
        INNER JOIN booking_rooms AS prev
            ON prev.move_room = cw.node_id
           AND prev.id <> cw.node_id
           AND prev.deleted_at IS NULL
        WHERE cw.depth < 10
    ),
    chain_agg AS (
        SELECT
            leaf_id,
            CAST(NULLIF(SUBSTRING_INDEX(GROUP_CONCAT(COALESCE(CAST(node_arrival AS CHAR), '') ORDER BY depth DESC), ',', 1), '') AS DATE) AS chain_arrival_date,
            SUBSTRING_INDEX(
                GROUP_CONCAT(
                    IF(node_arrival_time IS NOT NULL, TIME_FORMAT(node_arrival_time, '%H:%i'), NULL)
                    ORDER BY depth DESC SEPARATOR ','
                ),
                ',',
                1
            ) AS chain_arrival_time,
            SUBSTRING_INDEX(GROUP_CONCAT(node_id ORDER BY depth DESC), ',', 1) AS root_id,
            GROUP_CONCAT(DISTINCT CAST(node_id AS CHAR) ORDER BY depth DESC SEPARATOR ',') AS chain_room_ids
        FROM chain_walk
        GROUP BY leaf_id
    )
    SELECT
        CASE
            WHEN base.RoomQuantity = 1 THEN CAST(SUM(base.RoomQuantity) OVER (
                PARTITION BY base.DepartureDateSort
                ORDER BY base.RoomOrder, base.RentalRoomId, base.IsMainGuest DESC, base.GuestName
                ROWS BETWEEN UNBOUNDED PRECEDING AND CURRENT ROW
            ) AS UNSIGNED)
            ELSE NULL
        END AS STT,
        base.*
    FROM (
        SELECT
            {$co} AS DepartureDateSort,
            DATE_FORMAT({$co}, '%d/%m/%Y') AS DepartureDateGroup,
            1 AS PeriodGroup,
            CASE WHEN brg.is_primary = 1 THEN CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), b.id) ELSE NULL END AS BookingCode,
            CASE WHEN brg.is_primary = 1 THEN b.id ELSE NULL END AS BookingId,
            b.id AS RegisterId,
            br.id AS RentalRoomId,
            CASE WHEN brg.is_primary = 1 THEN COALESCE(br.room_number, '') ELSE NULL END AS Room,
            CASE WHEN brg.is_primary = 1 THEN rc.code ELSE NULL END AS RoomType,
            TRIM(CONCAT_WS(' ', NULLIF(g.title, ''), g.full_name)) AS GuestName,
            CONCAT(
                DATE_FORMAT(COALESCE(ca.chain_arrival_date, br.arrival_date), '%d/%m/%Y'),
                IF(COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i')) IS NULL, '', CONCAT(' - ', COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i'))))
            ) AS ArrivalDate,
            CONCAT(
                DATE_FORMAT({$co}, '%d/%m/%Y'),
                IF({$depTime} IS NULL, '', CONCAT(' - ', TIME_FORMAT({$depTime}, '%H:%i')))
            ) AS DepartureDate,
            CASE
                WHEN brg.is_primary = 1 THEN
                    CASE
                        WHEN ca.root_id IS NOT NULL AND ca.root_id <> br.id
                            THEN GREATEST(0, DATEDIFF({$co}, ca.chain_arrival_date))
                        ELSE br.ActutalNumOfDays
                    END
                ELSE NULL
            END AS RoomNight,
            CASE WHEN brg.is_primary = 1 THEN br.extra_bed_qty ELSE NULL END AS ExtraBed,
            CASE WHEN brg.is_primary = 1 THEN COALESCE(br.adults, 0) ELSE NULL END AS Adult,
            CASE WHEN brg.is_primary = 1 THEN COALESCE(br.babies, 0) + COALESCE(br.children_qty, 0) ELSE NULL END AS Child,
            CASE
                WHEN brg.is_primary = 1
                    THEN CONCAT(COALESCE(br.adults, 0), ' / ', COALESCE(br.babies, 0) + COALESCE(br.children_qty, 0))
                ELSE NULL
            END AS AdultChild,
            b.company_id AS CompanyId,
            c.name AS Company,
            b.booking_name AS BookingName,
            CASE WHEN brg.is_primary = 1 THEN COALESCE(rs.vietnamese, rs.name) ELSE NULL END AS BookingStatusName,
            COALESCE(NULLIF(TRIM(br.note), ''), b.note, '') AS Note,
            brg.is_primary AS IsMainGuest,
            r.orders AS RoomOrder,
            CASE WHEN brg.is_primary = 1 THEN 1 ELSE 0 END AS RoomQuantity
        FROM booking_rooms AS br
        INNER JOIN bookings AS b ON b.id = br.booking_id AND b.deleted_at IS NULL
        INNER JOIN booking_room_guests AS brg
            ON brg.booking_room_id = br.id
           AND brg.status IN (0, 1, 2)
           AND (brg.actual_checkout_date IS NULL OR DATE(brg.actual_checkout_date) >= {$co})
        INNER JOIN guests AS g ON g.id = brg.guest_id
        INNER JOIN room_classes AS rc ON rc.id = br.room_class_id
        LEFT JOIN chain_agg AS ca ON ca.leaf_id = br.id
        LEFT JOIN rooms AS r ON r.room_number = br.room_number
        LEFT JOIN companies AS c ON c.id = b.company_id
        LEFT JOIN registration_statuses AS rs ON rs.booking_status_id = b.registration_status_id
        LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings hs0)
        WHERE br.deleted_at IS NULL
          AND br.status IN (0, 1, 2)
          AND b.status IN (0, 1, 2)
          AND (rs.id IS NULL OR rs.is_availability = 1)
          AND {$co} BETWEEN p_from_date AND p_to_date
          AND (COALESCE(p_show_main_guest, 1) = 0 OR brg.is_primary = 1)
          AND (p_area IS NULL OR p_area = '' OR p_area = '0' OR r.area = p_area)
          AND (p_company_id IS NULL OR p_company_id = 0 OR b.company_id = p_company_id)
          AND (p_booking_id IS NULL OR p_booking_id = 0 OR b.id = p_booking_id)
          AND (p_room_class_id IS NULL OR p_room_class_id = 0 OR br.room_class_id = p_room_class_id)
          AND (p_registration_status_id IS NULL OR p_registration_status_id = 0 OR b.registration_status_id = p_registration_status_id)
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')

        UNION ALL

        SELECT
            {$co} AS DepartureDateSort,
            DATE_FORMAT({$co}, '%d/%m/%Y') AS DepartureDateGroup,
            1 AS PeriodGroup,
            NULL AS BookingCode,
            NULL AS BookingId,
            b.id AS RegisterId,
            br.id AS RentalRoomId,
            NULL AS Room,
            NULL AS RoomType,
            TRIM(CONCAT_WS(' ', NULLIF(bc.title, ''), bc.full_name)) AS GuestName,
            CONCAT(
                DATE_FORMAT(COALESCE(ca.chain_arrival_date, br.arrival_date), '%d/%m/%Y'),
                IF(COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i')) IS NULL, '', CONCAT(' - ', COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i'))))
            ) AS ArrivalDate,
            CONCAT(
                DATE_FORMAT({$co}, '%d/%m/%Y'),
                IF({$depTime} IS NULL, '', CONCAT(' - ', TIME_FORMAT({$depTime}, '%H:%i')))
            ) AS DepartureDate,
            NULL AS RoomNight,
            NULL AS ExtraBed,
            NULL AS Adult,
            NULL AS Child,
            NULL AS AdultChild,
            b.company_id AS CompanyId,
            c.name AS Company,
            b.booking_name AS BookingName,
            NULL AS BookingStatusName,
            COALESCE(NULLIF(TRIM(br.note), ''), b.note, '') AS Note,
            -1 AS IsMainGuest,
            r.orders AS RoomOrder,
            0 AS RoomQuantity
        FROM booking_rooms AS br
        INNER JOIN bookings AS b ON b.id = br.booking_id AND b.deleted_at IS NULL
        LEFT JOIN chain_agg AS ca ON ca.leaf_id = br.id
        INNER JOIN booking_children AS bc
            ON (
                EXISTS (
                    SELECT 1
                    FROM booking_room_children AS brc
                    WHERE brc.booking_child_id = bc.id
                      AND brc.booking_room_id = br.id
                      AND brc.status IN (0, 1, 2)
                      AND (brc.actual_checkout_date IS NULL OR DATE(brc.actual_checkout_date) >= {$co})
                )
                OR (
                    NOT EXISTS (SELECT 1 FROM booking_room_children AS brc0 WHERE brc0.booking_child_id = bc.id)
                    AND FIND_IN_SET(bc.booking_room_id, COALESCE(ca.chain_room_ids, CAST(br.id AS CHAR))) > 0
                    AND bc.child_status IN (0, 1, 2)
                )
            )
        INNER JOIN room_classes AS rc ON rc.id = br.room_class_id
        LEFT JOIN rooms AS r ON r.room_number = br.room_number
        LEFT JOIN companies AS c ON c.id = b.company_id
        LEFT JOIN registration_statuses AS rs ON rs.booking_status_id = b.registration_status_id
        WHERE COALESCE(p_show_main_guest, 1) = 0
          AND br.deleted_at IS NULL
          AND br.status IN (0, 1, 2)
          AND b.status IN (0, 1, 2)
          AND (rs.id IS NULL OR rs.is_availability = 1)
          AND {$co} BETWEEN p_from_date AND p_to_date
          AND (p_area IS NULL OR p_area = '' OR p_area = '0' OR r.area = p_area)
          AND (p_company_id IS NULL OR p_company_id = 0 OR b.company_id = p_company_id)
          AND (p_booking_id IS NULL OR p_booking_id = 0 OR b.id = p_booking_id)
          AND (p_room_class_id IS NULL OR p_room_class_id = 0 OR br.room_class_id = p_room_class_id)
          AND (p_registration_status_id IS NULL OR p_registration_status_id = 0 OR b.registration_status_id = p_registration_status_id)
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
          AND EXISTS (
              SELECT 1
              FROM booking_room_guests AS eligible_guest
              WHERE eligible_guest.booking_room_id = br.id
                AND eligible_guest.status IN (0, 1, 2)
                AND (eligible_guest.actual_checkout_date IS NULL OR DATE(eligible_guest.actual_checkout_date) >= {$co})
          )
    ) AS base
    ORDER BY base.DepartureDateSort, base.RoomOrder, base.RentalRoomId,
        base.IsMainGuest DESC, base.GuestName;
END
SQL);
    }

    private function updateEarlyCheckoutRooms(): void
    {
        $co = $this->checkoutDateExpr('br');

        $this->recreateProcedure('rpt_early_checkout_rooms', <<<SQL
CREATE PROCEDURE `rpt_early_checkout_rooms`(
    IN p_from_date DATE,
    IN p_to_date DATE
)
    READS SQL DATA
BEGIN
    WITH checkout_rooms AS (
        SELECT
            br.*,
            {$co} AS effective_checkout_date,
            CASE
                WHEN (br.planned_departure_date IS NULL
                      OR (DATE(br.planned_departure_date) = DATE(br.departure_date)
                          AND DATE(br.planned_departure_date) = {$co}))
                     AND COALESCE(br.is_day_use, 0) = 0
                     AND COALESCE(br.ActutalNumOfDays, 0) < COALESCE(br.NumOfDays, 0)
                     AND DATE_ADD(DATE(br.arrival_date), INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY) = {$co}
                    THEN DATE_ADD(DATE(br.arrival_date), INTERVAL COALESCE(br.NumOfDays, 0) DAY)
                ELSE DATE(br.planned_departure_date)
            END AS effective_planned_departure
        FROM booking_rooms AS br
        WHERE br.deleted_at IS NULL
          AND br.status = 2
          AND {$co} BETWEEN p_from_date AND p_to_date
          AND NOT (
              br.move_room IS NOT NULL
              AND br.move_room <> ''
              AND br.move_room <> br.id
              AND EXISTS (
                  SELECT 1
                  FROM booking_rooms AS nxt
                  WHERE nxt.id = br.move_room
                    AND nxt.booking_id = br.booking_id
                    AND nxt.deleted_at IS NULL
              )
          )
    )
    SELECT
        ROW_NUMBER() OVER (ORDER BY br.effective_checkout_date, r.orders, br.id) AS STT,
        DATE_FORMAT(br.effective_checkout_date, '%d/%m/%Y') AS CheckoutDateGroup,
        1 AS PeriodGroup,
        br.id AS RentalRoomId,
        CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), b.id) AS BookingId,
        br.room_number AS Room,
        rc.code AS RoomType,
        COALESCE(
            NULLIF(
                (SELECT TRIM(CONCAT_WS(' ', NULLIF(g.title, ''), g.full_name))
                 FROM booking_room_guests AS brg
                 INNER JOIN guests AS g ON g.id = brg.guest_id
                 WHERE brg.booking_room_id = br.id
                   AND brg.status <> 3
                 ORDER BY brg.is_primary DESC,
                          CASE brg.status WHEN 2 THEN 0 WHEN 1 THEN 1 WHEN 0 THEN 2 ELSE 3 END,
                          brg.id ASC
                 LIMIT 1),
                ''
            ),
            b.booking_name,
            ''
        ) AS GuestName,
        DATE_FORMAT(br.arrival_date, '%d/%m/%Y') AS ArrivalDate,
        DATE_FORMAT(br.effective_planned_departure, '%d/%m/%Y') AS PlannedDepartureDate,
        DATE_FORMAT(br.effective_checkout_date, '%d/%m/%Y') AS ActualCheckoutDate,
        DATEDIFF(br.effective_planned_departure, br.effective_checkout_date) AS EarlyCheckoutDays,
        br.check_out_user AS CheckoutUser,
        COALESCE(NULLIF(TRIM(br.note), ''), NULLIF(TRIM(b.note), ''), '') AS Note,
        r.orders AS RoomOrder
    FROM checkout_rooms AS br
    INNER JOIN bookings AS b
        ON b.id = br.booking_id
       AND b.deleted_at IS NULL
    INNER JOIN room_classes AS rc ON rc.id = br.room_class_id
    LEFT JOIN registration_statuses AS rs ON rs.booking_status_id = b.registration_status_id
    LEFT JOIN rooms AS r ON r.room_number = br.room_number
    LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings AS hs0)
    WHERE br.effective_planned_departure IS NOT NULL
      AND br.effective_checkout_date < br.effective_planned_departure
      AND COALESCE(rs.is_availability, 1) = 1
      AND COALESCE(r.is_internal, 0) = 0
      AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
    ORDER BY br.effective_checkout_date, r.orders, br.id;
END
SQL);
    }

    private function updateRoomSpecialRequests(): void
    {
        $co = $this->checkoutDateExpr('br');

        $this->recreateProcedure('rpt_room_special_requests', <<<SQL
CREATE PROCEDURE `rpt_room_special_requests`(
    IN p_from_date DATETIME,
    IN p_to_date DATETIME,
    IN p_date_type TINYINT
)
    READS SQL DATA
BEGIN
    SELECT
        CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), b.id) AS BookingId,
        COALESCE(b.note, '') AS BookingNote,
        COALESCE(r.room_number, '') AS Room,
        COALESCE(rc.name, '') AS RoomType,
        COALESCE(
            (SELECT TRIM(CONCAT_WS(' ', NULLIF(g.title, ''), g.full_name))
             FROM booking_room_guests AS brg
             INNER JOIN guests AS g ON g.id = brg.guest_id
             WHERE brg.booking_room_id = br.id
               AND brg.status <> 3
             ORDER BY brg.is_primary DESC, brg.id ASC
             LIMIT 1),
            b.booking_name,
            ''
        ) AS GuestName,
        DATE_FORMAT(br.arrival_date, '%d/%m/%Y') AS ArrivalDate,
        DATE_FORMAT({$co}, '%d/%m/%Y') AS DepartureDate,
        COALESCE(br.adults, 0) AS Adults,
        COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0) AS Children,
        CONCAT(COALESCE(br.adults, 0), '/', COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0)) AS AdultChild,
        CONCAT(COALESCE(br.adults, 0), '/', COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0)) AS AdultsDisplay,
        CAST(COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0) AS CHAR) AS ChildrenDisplay,
        requests.SpecialRequests
    FROM (
        SELECT brsr.booking_room_id,
            GROUP_CONCAT(DISTINCT sr.name ORDER BY sr.sort_order, sr.id SEPARATOR ', ') AS SpecialRequests
        FROM booking_room_special_requests AS brsr
        INNER JOIN special_requests AS sr ON sr.id = brsr.special_request_id
        GROUP BY brsr.booking_room_id
    ) AS requests
    INNER JOIN booking_rooms AS br
        ON br.id = requests.booking_room_id
       AND br.deleted_at IS NULL
       AND br.status NOT IN (3, 4)
    INNER JOIN bookings AS b
        ON b.id = br.booking_id
       AND b.deleted_at IS NULL
    LEFT JOIN rooms AS r
        ON r.room_number = br.room_number
    LEFT JOIN room_classes AS rc
        ON rc.id = br.room_class_id
    LEFT JOIN registration_statuses AS rs
        ON rs.booking_status_id = b.registration_status_id
    LEFT JOIN hotel_settings AS hs
        ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings AS hs0)
    WHERE COALESCE(r.is_internal, 0) = 0
      AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
      AND COALESCE(rs.is_availability, 1) = 1
      AND (rs.bk_definite IS NULL OR rs.bk_definite <> 4)
      AND (
          (COALESCE(p_date_type, 0) = 0 AND DATE(br.arrival_date) <= DATE(p_to_date) AND {$co} >= DATE(p_from_date))
          OR (p_date_type = 1 AND DATE(br.arrival_date) BETWEEN DATE(p_from_date) AND DATE(p_to_date))
          OR (p_date_type = 2 AND {$co} BETWEEN DATE(p_from_date) AND DATE(p_to_date))
      )
    /* former grouping included guest counts */
    ORDER BY b.id ASC, br.arrival_date ASC, r.room_number ASC, br.id ASC;
END
SQL);
    }

    private function updateExtraBed(): void
    {
        $co = $this->checkoutDateExpr('br');
        $activeCo = $this->checkoutDateExpr('active_br');

        $this->recreateProcedure('rpt_extra_bed', <<<SQL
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

    DROP TEMPORARY TABLE IF EXISTS tmp_eb_bills;
    CREATE TEMPORARY TABLE tmp_eb_bills (
        Ma BIGINT UNSIGNED NOT NULL PRIMARY KEY,
        ServiceDate DATE NOT NULL,
        RentalRoomId1 VARCHAR(50) NULL,
        RentalRoomId2 VARCHAR(50) NULL,
        Quantity DECIMAL(15,2) NULL,
        Amount DECIMAL(15,2) NULL,
        Guest VARCHAR(255) NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    INSERT INTO tmp_eb_bills (Ma, ServiceDate, RentalRoomId1, RentalRoomId2, Quantity, Amount, Guest)
    SELECT sb.Ma, DATE(sb.Date), NULLIF(TRIM(sb.RentalRoomId1), ''), NULLIF(TRIM(sb.RentalRoomId2), ''), sb.Quantity, sb.Amount, sb.Guest
    FROM service_bills AS sb
    WHERE sb.ServiceId = 'EB'
      AND COALESCE(sb.Edit, 0) = 0
      AND sb.Date >= p_from_date
      AND sb.Date < DATE_ADD(p_to_date, INTERVAL 1 DAY);

    DROP TEMPORARY TABLE IF EXISTS tmp_eb_linked;
    CREATE TEMPORARY TABLE tmp_eb_linked (
        BillId BIGINT UNSIGNED NOT NULL PRIMARY KEY,
        BookingRoomId VARCHAR(50) NULL,
        Quantity DECIMAL(15,2) NULL,
        Rate DECIMAL(15,2) NULL,
        Total DECIMAL(15,2) NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    INSERT INTO tmp_eb_linked (BillId, BookingRoomId, Quantity, Rate, Total)
    SELECT brs.service_bill_id, MAX(brs.booking_room_id), SUM(brs.quantity), MAX(brs.rate), SUM(brs.total_amount)
    FROM booking_room_services AS brs
    INNER JOIN tmp_eb_bills AS eb0 ON eb0.Ma = brs.service_bill_id
    WHERE brs.deleted_at IS NULL
      AND brs.service_code = 'EB'
    GROUP BY brs.service_bill_id;

    DROP TEMPORARY TABLE IF EXISTS tmp_eb_detail;
    CREATE TEMPORARY TABLE tmp_eb_detail (
        BillServiceId BIGINT UNSIGNED NOT NULL PRIMARY KEY,
        Quantity DECIMAL(15,2) NULL,
        Total DECIMAL(15,2) NULL,
        Rate DECIMAL(15,2) NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    INSERT INTO tmp_eb_detail (BillServiceId, Quantity, Total, Rate)
    SELECT sbd.BillServiceId, SUM(sbd.Quantity), SUM(sbd.Amount), MAX(sbd.OriginalRate)
    FROM service_bill_details AS sbd
    INNER JOIN tmp_eb_bills AS eb1 ON eb1.Ma = sbd.BillServiceId
    WHERE sbd.ServiceId = 'EB'
    GROUP BY sbd.BillServiceId;

    DROP TEMPORARY TABLE IF EXISTS tmp_eb_posted_keys;
    CREATE TEMPORARY TABLE tmp_eb_posted_keys (
        BookingRoomId VARCHAR(50) NOT NULL,
        ServiceDate DATE NOT NULL,
        PRIMARY KEY (BookingRoomId, ServiceDate)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    INSERT IGNORE INTO tmp_eb_posted_keys (BookingRoomId, ServiceDate)
    SELECT COALESCE(b0.RentalRoomId1, b0.RentalRoomId2), b0.ServiceDate
    FROM tmp_eb_bills AS b0
    WHERE COALESCE(b0.RentalRoomId1, b0.RentalRoomId2) IS NOT NULL
    UNION
    SELECT NULLIF(TRIM(b1.RentalRoomId2), ''), DATE(b1.Date)
    FROM service_bills AS b1
    WHERE b1.ServiceId = 'EB'
      AND COALESCE(b1.Edit, 0) = 0
      AND b1.Date >= GREATEST(p_from_date, v_system_date)
      AND b1.Date < DATE_ADD(p_to_date, INTERVAL 1 DAY)
      AND NULLIF(TRIM(b1.RentalRoomId2), '') IS NOT NULL;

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
    SELECT
        sb.Ma AS BillId,
        sb.ServiceDate,
        COALESCE(NULLIF(le.BookingRoomId, ''), br1.id, br2.id) AS BookingRoomId,
        COALESCE(NULLIF(le.Quantity, 0), NULLIF(sb.Quantity, 0), NULLIF(pd.Quantity, 0), IF(COALESCE(sb.Amount, 0) > 0, 1, 0)) AS ExtraBedQuantity,
        CASE
            WHEN COALESCE(NULLIF(le.Quantity, 0), NULLIF(sb.Quantity, 0), NULLIF(pd.Quantity, 0), IF(COALESCE(sb.Amount, 0) > 0, 1, 0)) > 0
                THEN COALESCE(sb.Amount, le.Total, pd.Total, 0) / COALESCE(NULLIF(le.Quantity, 0), NULLIF(sb.Quantity, 0), NULLIF(pd.Quantity, 0), IF(COALESCE(sb.Amount, 0) > 0, 1, 0))
            ELSE COALESCE(le.Rate, pd.Rate, 0)
        END AS ExtraBedRate,
        COALESCE(sb.Amount, le.Total, pd.Total, 0) AS ExtraBedTotal,
        sb.Guest AS GuestSnapshot,
        1 AS IsPosted,
        'service_bill' AS Source
    FROM tmp_eb_bills AS sb
    LEFT JOIN tmp_eb_linked AS le ON le.BillId = sb.Ma
    LEFT JOIN tmp_eb_detail AS pd ON pd.BillServiceId = sb.Ma
    LEFT JOIN booking_rooms AS br1 ON br1.id = sb.RentalRoomId1
    LEFT JOIN booking_rooms AS br2 ON br2.id = sb.RentalRoomId2
    WHERE COALESCE(NULLIF(le.BookingRoomId, ''), br1.id, br2.id) IS NOT NULL
      AND COALESCE(NULLIF(le.Quantity, 0), NULLIF(sb.Quantity, 0), NULLIF(pd.Quantity, 0), IF(COALESCE(sb.Amount, 0) > 0, 1, 0)) > 0;

    INSERT INTO tmp_eb_rows (BillId, ServiceDate, BookingRoomId, ExtraBedQuantity, ExtraBedRate, ExtraBedTotal, GuestSnapshot, IsPosted, Source)
    SELECT
        brs.id AS BillId,
        DATE(brs.service_date) AS ServiceDate,
        brs.booking_room_id AS BookingRoomId,
        brs.quantity AS ExtraBedQuantity,
        brs.rate AS ExtraBedRate,
        brs.total_amount AS ExtraBedTotal,
        NULL AS GuestSnapshot,
        0 AS IsPosted,
        'booking_room_service' AS Source
    FROM booking_room_services AS brs
    INNER JOIN booking_rooms AS active_br
        ON active_br.id = brs.booking_room_id
       AND active_br.deleted_at IS NULL
       AND active_br.status IN (0, 1, 2)
    LEFT JOIN tmp_eb_posted_keys AS pk
        ON pk.BookingRoomId = brs.booking_room_id
       AND pk.ServiceDate = DATE(brs.service_date)
    WHERE brs.deleted_at IS NULL
      AND brs.service_code = 'EB'
      AND brs.service_date >= GREATEST(p_from_date, v_system_date)
      AND brs.service_date < DATE_ADD(p_to_date, INTERVAL 1 DAY)
      AND brs.service_date >= DATE(active_br.arrival_date)
      AND (
          ({$activeCo} > DATE(active_br.arrival_date) AND brs.service_date < {$activeCo})
          OR ({$activeCo} = DATE(active_br.arrival_date) AND DATE(brs.service_date) = DATE(active_br.arrival_date))
      )
      AND COALESCE(brs.is_posted, 0) = 0
      AND brs.service_bill_id IS NULL
      AND brs.quantity > 0
      AND (active_br.room_number IS NULL OR active_br.room_number NOT LIKE '0%')
      AND pk.BookingRoomId IS NULL;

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
            ROW_NUMBER() OVER (PARTITION BY sb.RentalRoomId1, DATE(rnb.date) ORDER BY sb.Ma DESC) AS row_no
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
        DATE_FORMAT({$co}, '%d/%m/%Y') AS DepartureDate,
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
    INNER JOIN booking_rooms AS br ON br.id = eb.BookingRoomId AND br.deleted_at IS NULL
    INNER JOIN bookings AS b ON b.id = br.booking_id AND b.deleted_at IS NULL
    LEFT JOIN registration_statuses AS rs ON rs.booking_status_id = b.registration_status_id
    LEFT JOIN rooms AS r ON r.room_number = br.room_number
    LEFT JOIN room_classes AS rc ON rc.id = br.room_class_id
    LEFT JOIN primary_guest AS pg ON pg.booking_room_id = br.id AND pg.row_no = 1
    LEFT JOIN guests AS g ON g.id = pg.guest_id
    LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings AS hs0)
    LEFT JOIN posted_room_rate AS prr ON prr.BookingRoomId = br.id AND prr.ServiceDate = DATE(eb.ServiceDate) AND prr.row_no = 1
    LEFT JOIN setup_room_rate AS srr ON srr.BookingRoomId = br.id AND srr.ServiceDate = DATE(eb.ServiceDate)
    WHERE COALESCE(r.is_internal, 0) = 0
      AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
      AND COALESCE(rs.is_availability, 1) = 1
      AND (p_booking_id IS NULL OR TRIM(p_booking_id) IN ('', '0') OR CAST(b.id AS CHAR) = TRIM(p_booking_id))
    ORDER BY eb.ServiceDate, br.room_number, b.id, eb.BillId;

    DROP TEMPORARY TABLE IF EXISTS tmp_eb_rooms_setup;
    DROP TEMPORARY TABLE IF EXISTS tmp_eb_rooms_rate;
    DROP TEMPORARY TABLE IF EXISTS tmp_eb_rooms;
    DROP TEMPORARY TABLE IF EXISTS tmp_eb_rows;
    DROP TEMPORARY TABLE IF EXISTS tmp_eb_posted_keys;
    DROP TEMPORARY TABLE IF EXISTS tmp_eb_detail;
    DROP TEMPORARY TABLE IF EXISTS tmp_eb_linked;
    DROP TEMPORARY TABLE IF EXISTS tmp_eb_bills;
END
SQL);
    }

    private function updateSupplementaryServices(): void
    {
        $this->recreateProcedure('rpt_supplementary_services', <<<'SQL'
CREATE PROCEDURE `rpt_supplementary_services`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_service_codes VARCHAR(2000)
)
    READS SQL DATA
BEGIN
    DECLARE v_bf_child_code VARCHAR(20) DEFAULT 'BD';
    DECLARE v_bf_child_name VARCHAR(255) DEFAULT 'Breakfast Child/Ăn Sáng Trẻ Em';
    DECLARE v_filter_codes TEXT DEFAULT '';

    SELECT COALESCE(
        NULLIF(UPPER(TRIM(MAX(value))), ''),
        (SELECT NULLIF(UPPER(TRIM(booking_bf_child_set_service_id)), '') FROM hotel_settings ORDER BY id LIMIT 1),
        'BD'
    ) INTO v_bf_child_code
    FROM hotel_configs
    WHERE LOWER(name) = 'booking_bfchildsetserviceid';

    SELECT COALESCE(NULLIF(MAX(name), ''), v_bf_child_name)
      INTO v_bf_child_name
    FROM hotel_services
    WHERE UPPER(TRIM(code)) = v_bf_child_code;

    SET v_filter_codes = REPLACE(UPPER(COALESCE(p_service_codes, '')), ' ', '');

    WITH combined AS (
        SELECT
            brs.service_date AS sort_date,
            b.id AS booking_num_id,
            br.room_number AS Room,
            CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), b.id) AS BookingCode,
            COALESCE(
                (SELECT TRIM(CONCAT_WS(' ', NULLIF(g.title, ''), g.full_name))
                 FROM booking_room_guests AS brg
                 INNER JOIN guests AS g ON g.id = brg.guest_id
                 WHERE brg.booking_room_id = br.id
                   AND brg.status <> 3
                 ORDER BY brg.is_primary DESC, brg.id ASC
                 LIMIT 1),
                b.booking_name,
                ''
            ) AS Guest,
            COALESCE(NULLIF(brs.service_name, ''), NULLIF(hsrv.name, ''), brs.service_code) AS ServiceName,
            UPPER(TRIM(brs.service_code)) AS ServiceCode,
            CAST(COALESCE(brs.quantity, 0) AS DECIMAL(15,2)) AS Quantity,
            CAST(COALESCE(brs.rate, 0) AS DECIMAL(15,2)) AS Rate,
            CAST(COALESCE(brs.total_amount, 0) AS DECIMAL(15,2)) AS Total,
            COALESCE(brs.is_room, 0) AS IsRoom,
            COALESCE(brs.is_posted, 0) AS IsPosted,
            CAST(brs.id AS CHAR(64)) AS ServiceId
        FROM booking_room_services AS brs
        INNER JOIN booking_rooms AS br
            ON br.id = brs.booking_room_id
           AND br.deleted_at IS NULL
           AND br.status IN (0, 1, 2)
        INNER JOIN bookings AS b
            ON b.id = br.booking_id
           AND b.deleted_at IS NULL
           AND b.status NOT IN (3, 4)
        LEFT JOIN registration_statuses AS rs ON rs.booking_status_id = b.registration_status_id
        LEFT JOIN rooms AS r ON r.room_number = br.room_number
        LEFT JOIN hotel_services AS hsrv ON hsrv.code = brs.service_code
        LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings AS hs0)
        WHERE brs.deleted_at IS NULL
          AND UPPER(TRIM(brs.service_code)) <> 'RM'
          AND brs.service_date >= p_from_date
          AND brs.service_date < DATE_ADD(p_to_date, INTERVAL 1 DAY)
          AND COALESCE(rs.is_availability, 1) = 1
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
          AND (v_filter_codes = '' OR FIND_IN_SET(UPPER(TRIM(brs.service_code)), v_filter_codes) > 0)

        UNION ALL

        SELECT
            bcbd.service_date AS sort_date,
            b.id AS booking_num_id,
            br.room_number AS Room,
            CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), b.id) AS BookingCode,
            COALESCE(
                NULLIF(TRIM(bc.full_name), ''),
                (SELECT TRIM(CONCAT_WS(' ', NULLIF(g.title, ''), g.full_name))
                 FROM booking_room_guests AS brg
                 INNER JOIN guests AS g ON g.id = brg.guest_id
                 WHERE brg.booking_room_id = br.id
                   AND brg.status <> 3
                 ORDER BY brg.is_primary DESC, brg.id ASC
                 LIMIT 1),
                b.booking_name,
                ''
            ) AS Guest,
            v_bf_child_name AS ServiceName,
            v_bf_child_code AS ServiceCode,
            CAST(1 AS DECIMAL(15,2)) AS Quantity,
            CAST(COALESCE(bcbd.amount, 0) AS DECIMAL(15,2)) AS Rate,
            CAST(COALESCE(bcbd.amount, 0) AS DECIMAL(15,2)) AS Total,
            COALESCE(bcbd.is_room, 0) AS IsRoom,
            0 AS IsPosted,
            CONCAT('BCBD-', bcbd.id) AS ServiceId
        FROM booking_child_breakfast_details AS bcbd
        INNER JOIN booking_children AS bc
            ON bc.id = bcbd.booking_child_id
           AND COALESCE(bc.child_status, 0) <> 3
        INNER JOIN booking_rooms AS br
            ON br.id = bc.booking_room_id
           AND br.deleted_at IS NULL
           AND br.status IN (0, 1, 2)
        INNER JOIN bookings AS b
            ON b.id = br.booking_id
           AND b.deleted_at IS NULL
           AND b.status NOT IN (3, 4)
        LEFT JOIN registration_statuses AS rs ON rs.booking_status_id = b.registration_status_id
        LEFT JOIN rooms AS r ON r.room_number = br.room_number
        LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings AS hs0)
        WHERE COALESCE(bcbd.is_extra_charge, 0) = 1
          AND COALESCE(bcbd.is_free, 0) = 0
          AND COALESCE(bcbd.amount, 0) > 0
          AND bcbd.service_date >= p_from_date
          AND bcbd.service_date < DATE_ADD(p_to_date, INTERVAL 1 DAY)
          AND COALESCE(rs.is_availability, 1) = 1
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
          AND (v_filter_codes = '' OR FIND_IN_SET(v_bf_child_code, v_filter_codes) > 0)
          AND NOT EXISTS (
              SELECT 1
              FROM booking_room_services AS dup
              WHERE dup.booking_room_id = br.id
                AND dup.deleted_at IS NULL
                AND dup.service_date = bcbd.service_date
                AND UPPER(TRIM(dup.service_code)) = v_bf_child_code
          )
    )
    SELECT
        ROW_NUMBER() OVER (ORDER BY c.sort_date, c.ServiceName, c.Room, c.booking_num_id, c.ServiceId) AS STT,
        c.BookingCode,
        c.Room,
        c.Guest,
        DATE_FORMAT(c.sort_date, '%d/%m/%Y') AS ServiceDate,
        c.ServiceName,
        c.ServiceCode,
        c.Quantity,
        c.Rate,
        c.Total,
        SUM(c.Quantity) OVER (PARTITION BY c.ServiceName) AS GroupQuantity,
        SUM(c.Total) OVER (PARTITION BY c.ServiceName) AS GroupTotal,
        c.IsRoom,
        c.IsPosted,
        c.ServiceId
    FROM combined AS c
    ORDER BY c.sort_date, c.ServiceName, c.Room, c.booking_num_id, c.ServiceId;
END
SQL);
    }

    private function updateInhouseRoomsMetadata(mixed $now): void
    {
        $db = DB::connection();
        $schema = $db->getSchemaBuilder();

        if ($schema->hasTable('report_definitions')) {
            $rd = $db->table('report_definitions')->where('code', 'INHOUSE_ROOMS')->first(['id', 'parameter_ui_schema']);
            if ($rd && ! empty($rd->parameter_ui_schema)) {
                $decoded = json_decode((string) $rd->parameter_ui_schema, true);
                if (is_array($decoded)) {
                    $updated = false;
                    $updateParam = static function (array &$item) use (&$updated): void {
                        if (($item['name'] ?? null) === 'p_actual') {
                            $item['default'] = true;
                            $item['label'] = 'Thực tế (chỉ lấy phòng đã/đang ở; tắt để xem dự kiến tương lai)';
                            $updated = true;
                        }
                    };
                    if (isset($decoded['parameters']) && is_array($decoded['parameters'])) {
                        foreach ($decoded['parameters'] as &$p) {
                            if (is_array($p)) {
                                $updateParam($p);
                            }
                        }
                        unset($p);
                    } else {
                        foreach ($decoded as &$p) {
                            if (is_array($p)) {
                                $updateParam($p);
                            }
                        }
                        unset($p);
                    }
                    if ($updated) {
                        $db->table('report_definitions')->where('id', $rd->id)->update([
                            'parameter_ui_schema' => json_encode($decoded, JSON_UNESCAPED_UNICODE),
                            'updated_at' => $now,
                        ]);
                    }
                }
            }
        }

        $this->mergeSampleParameters('INHOUSE_ROOMS', ['p_actual' => 1], [
            'p_room_class_id' => null,
            'p_registration_status_id' => null,
            'p_area' => '',
            'p_company_id' => null,
            'p_booking_id' => null,
        ], $now);
    }

    private function mergeSampleParameters(string $reportCode, array $overrides, array $defaultsIfMissing, mixed $now): void
    {
        $db = DB::connection();
        $schema = $db->getSchemaBuilder();
        if (! $schema->hasTable('report_definitions') || ! $schema->hasTable('report_data_sources')) {
            return;
        }

        $rd = $db->table('report_definitions')->where('code', $reportCode)->first(['report_data_source_id']);
        if (! $rd || ! $rd->report_data_source_id) {
            return;
        }

        $rds = $db->table('report_data_sources')->where('id', $rd->report_data_source_id)->first(['id', 'sample_parameters']);
        if (! $rds) {
            return;
        }

        $current = json_decode((string) ($rds->sample_parameters ?? '{}'), true);
        if (! is_array($current)) {
            $current = [];
        }

        $next = $current;
        foreach ($defaultsIfMissing as $k => $v) {
            if (! array_key_exists($k, $next)) {
                $next[$k] = $v;
            }
        }
        foreach ($overrides as $k => $v) {
            $next[$k] = $v;
        }

        if ($next !== $current) {
            $db->table('report_data_sources')->where('id', $rds->id)->update([
                'sample_parameters' => json_encode($next, JSON_UNESCAPED_UNICODE),
                'updated_at' => $now,
            ]);
        }
    }
};
