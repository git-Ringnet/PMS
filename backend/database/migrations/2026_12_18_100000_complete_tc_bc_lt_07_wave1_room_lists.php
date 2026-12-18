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

        $this->updateArrivingRooms();
        $this->updateDepartingRooms();
        $this->updateRoomMoves($now);
        $this->updateEarlyCheckoutRooms($now);
        $this->updateRoomSpecialRequests($now);
        $this->updateComplimentaryRooms($now);
        $this->updateDueInRooms($now);
        $this->updateDueOutRooms($now);
    }

    private function updateArrivingRooms(): void
    {
        DB::unprepared('DROP PROCEDURE IF EXISTS `rpt_arriving_rooms`');
        DB::unprepared(<<<'SQL'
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
                DATE_FORMAT(br.departure_date, '%d/%m/%Y'),
                IF(
                    CASE WHEN br.status = 2 THEN COALESCE(br.CheckoutTime, br.departure_time) ELSE br.departure_time END IS NULL,
                    '',
                    CONCAT(' - ', TIME_FORMAT(CASE WHEN br.status = 2 THEN COALESCE(br.CheckoutTime, br.departure_time) ELSE br.departure_time END, '%H:%i'))
                )
            ) AS DepartureDate,
            CASE WHEN brg.is_primary = 1 THEN br.extra_bed_qty ELSE NULL END AS ExtraBed,
            CASE
                WHEN brg.is_primary = 1 THEN
                    CASE
                        WHEN ca.root_id IS NOT NULL AND ca.root_id <> br.id
                            THEN GREATEST(0, DATEDIFF(br.departure_date, ca.chain_arrival_date))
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
                DATE_FORMAT(br.departure_date, '%d/%m/%Y'),
                IF(
                    CASE WHEN br.status = 2 THEN COALESCE(br.CheckoutTime, br.departure_time) ELSE br.departure_time END IS NULL,
                    '',
                    CONCAT(' - ', TIME_FORMAT(CASE WHEN br.status = 2 THEN COALESCE(br.CheckoutTime, br.departure_time) ELSE br.departure_time END, '%H:%i'))
                )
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
        DB::unprepared('DROP PROCEDURE IF EXISTS `rpt_departing_rooms`');
        DB::unprepared(<<<'SQL'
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
            br.departure_date AS DepartureDateSort,
            DATE_FORMAT(br.departure_date, '%d/%m/%Y') AS DepartureDateGroup,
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
                DATE_FORMAT(br.departure_date, '%d/%m/%Y'),
                IF(
                    CASE WHEN br.status = 2 THEN COALESCE(br.CheckoutTime, br.departure_time) ELSE br.departure_time END IS NULL,
                    '',
                    CONCAT(' - ', TIME_FORMAT(CASE WHEN br.status = 2 THEN COALESCE(br.CheckoutTime, br.departure_time) ELSE br.departure_time END, '%H:%i'))
                )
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
                            THEN GREATEST(0, DATEDIFF(br.departure_date, ca.chain_arrival_date))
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
           AND (brg.actual_checkout_date IS NULL OR brg.actual_checkout_date >= br.departure_date)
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
          AND br.departure_date BETWEEN p_from_date AND p_to_date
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
            br.departure_date AS DepartureDateSort,
            DATE_FORMAT(br.departure_date, '%d/%m/%Y') AS DepartureDateGroup,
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
                DATE_FORMAT(br.departure_date, '%d/%m/%Y'),
                IF(
                    CASE WHEN br.status = 2 THEN COALESCE(br.CheckoutTime, br.departure_time) ELSE br.departure_time END IS NULL,
                    '',
                    CONCAT(' - ', TIME_FORMAT(CASE WHEN br.status = 2 THEN COALESCE(br.CheckoutTime, br.departure_time) ELSE br.departure_time END, '%H:%i'))
                )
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
                      AND (brc.actual_checkout_date IS NULL OR brc.actual_checkout_date >= br.departure_date)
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
          AND br.departure_date BETWEEN p_from_date AND p_to_date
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

    private function updateRoomMoves($now): void
    {
        DB::unprepared('DROP PROCEDURE IF EXISTS `rpt_room_moves`');
        DB::unprepared(<<<'SQL'
CREATE PROCEDURE `rpt_room_moves`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_user VARCHAR(100),
    IN p_sort_by VARCHAR(20),
    IN p_order_type VARCHAR(20)
)
    READS SQL DATA
BEGIN
    SELECT
        ROW_NUMBER() OVER (ORDER BY
            CASE WHEN p_sort_by = 'Room' AND p_order_type = 'ASC' THEN CAST(NULLIF(old_br.room_number, '') AS UNSIGNED) END ASC,
            CASE WHEN p_sort_by = 'Room' AND p_order_type = 'DESC' THEN CAST(NULLIF(old_br.room_number, '') AS UNSIGNED) END DESC,
            CASE WHEN p_sort_by = 'Room1' AND p_order_type = 'ASC' THEN CAST(NULLIF(new_br.room_number, '') AS UNSIGNED) END ASC,
            CASE WHEN p_sort_by = 'Room1' AND p_order_type = 'DESC' THEN CAST(NULLIF(new_br.room_number, '') AS UNSIGNED) END DESC,
            CASE WHEN p_sort_by = 'ArrivalDate' AND p_order_type = 'ASC' THEN old_br.actual_arrival_date END ASC,
            CASE WHEN p_sort_by = 'ArrivalDate' AND p_order_type = 'DESC' THEN old_br.actual_arrival_date END DESC,
            CASE WHEN p_sort_by = 'ArrivalDate1' AND p_order_type = 'ASC' THEN brg.actual_arrival_date END ASC,
            CASE WHEN p_sort_by = 'ArrivalDate1' AND p_order_type = 'DESC' THEN brg.actual_arrival_date END DESC,
            old_br.id
        ) AS STT,
        CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), old_br.booking_id) AS BookingCode,
        old_br.booking_id AS BookingId,
        CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), new_br.booking_id) AS BookingCode1,
        new_br.booking_id AS BookingId1,
        old_br.id AS RentalRoomId,
        new_br.id AS RentalRoomId1,
        DATE_FORMAT(old_br.actual_arrival_date, '%d/%m/%Y') AS ArrivalDate,
        old_br.room_number AS Room,
        old_rc.code AS RoomTypeCode,
        old_rc.name AS RoomType,
        old_br.rate AS Rate,
        old_br.move_room AS MoveRoom,
        DATE_FORMAT(brg.actual_arrival_date, '%d/%m/%Y') AS ArrivalDate1,
        new_br.room_number AS Room1,
        new_rc.code AS RoomTypeCode1,
        new_rc.name AS RoomType1,
        new_br.rate AS Rate1,
        new_br.check_in_user AS Username,
        TRIM(CONCAT_WS(' ', NULLIF(g.title, ''), g.full_name)) AS Guest,
        old_br.reason AS Reason,
        old_br.departure_date AS OldDepartureDate
    FROM booking_rooms AS old_br
    INNER JOIN booking_rooms AS new_br ON new_br.id = old_br.move_room
    INNER JOIN (
        SELECT booking_room_id, MIN(guest_id) AS guest_id, actual_arrival_date
        FROM booking_room_guests
        GROUP BY booking_room_id, actual_arrival_date
    ) AS brg ON brg.booking_room_id = new_br.id
    INNER JOIN guests AS g ON g.id = brg.guest_id
    INNER JOIN room_classes AS old_rc ON old_rc.id = old_br.room_class_id
    INNER JOIN room_classes AS new_rc ON new_rc.id = new_br.room_class_id
    LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(id) FROM hotel_settings)
    WHERE old_br.status = 100
      AND brg.actual_arrival_date >= p_from_date
      AND brg.actual_arrival_date < DATE_ADD(p_to_date, INTERVAL 1 DAY)
      AND (p_user IS NULL OR p_user = '' OR new_br.check_in_user LIKE CONCAT('%', p_user, '%'))
    ORDER BY
        CASE WHEN p_sort_by = 'Room' AND p_order_type = 'ASC' THEN CAST(NULLIF(old_br.room_number, '') AS UNSIGNED) END ASC,
        CASE WHEN p_sort_by = 'Room' AND p_order_type = 'DESC' THEN CAST(NULLIF(old_br.room_number, '') AS UNSIGNED) END DESC,
        CASE WHEN p_sort_by = 'Room1' AND p_order_type = 'ASC' THEN CAST(NULLIF(new_br.room_number, '') AS UNSIGNED) END ASC,
        CASE WHEN p_sort_by = 'Room1' AND p_order_type = 'DESC' THEN CAST(NULLIF(new_br.room_number, '') AS UNSIGNED) END DESC,
        CASE WHEN p_sort_by = 'ArrivalDate' AND p_order_type = 'ASC' THEN old_br.actual_arrival_date END ASC,
        CASE WHEN p_sort_by = 'ArrivalDate' AND p_order_type = 'DESC' THEN old_br.actual_arrival_date END DESC,
        CASE WHEN p_sort_by = 'ArrivalDate1' AND p_order_type = 'ASC' THEN brg.actual_arrival_date END ASC,
        CASE WHEN p_sort_by = 'ArrivalDate1' AND p_order_type = 'DESC' THEN brg.actual_arrival_date END DESC,
        old_br.id;
END
SQL);

        $this->syncTemplates('ROOM_MOVES_STANDARD', database_path('report_templates/room_moves_reference.php'), $now);
    }

    private function updateEarlyCheckoutRooms($now): void
    {
        $this->syncTemplates('EARLY_CHECKOUT_ROOMS_STANDARD', database_path('report_templates/early_checkout_rooms_reference.php'), $now);
    }

    private function updateRoomSpecialRequests($now): void
    {
        DB::unprepared('DROP PROCEDURE IF EXISTS `rpt_room_special_requests`');
        DB::unprepared(<<<'SQL'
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
            (SELECT g.full_name
             FROM booking_room_guests AS brg
             INNER JOIN guests AS g ON g.id = brg.guest_id
             WHERE brg.booking_room_id = br.id
             ORDER BY brg.is_primary DESC, brg.id ASC
             LIMIT 1),
            b.booking_name,
            ''
        ) AS GuestName,
        DATE_FORMAT(br.arrival_date, '%d/%m/%Y') AS ArrivalDate,
        DATE_FORMAT(br.departure_date, '%d/%m/%Y') AS DepartureDate,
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
        ON hs.id = (SELECT MIN(id) FROM hotel_settings)
    WHERE COALESCE(r.is_internal, 0) = 0
      AND (r.room_number IS NULL OR r.room_number NOT LIKE '0%')
      AND (rs.bk_definite IS NULL OR rs.bk_definite <> 4)
      AND (
          (COALESCE(p_date_type, 0) = 0 AND br.arrival_date <= DATE(p_to_date) AND br.departure_date >= DATE(p_from_date))
          OR (p_date_type = 1 AND br.arrival_date BETWEEN p_from_date AND p_to_date)
          OR (p_date_type = 2 AND br.departure_date BETWEEN p_from_date AND p_to_date)
      )
    /* former grouping included guest counts */
    ORDER BY b.id ASC, br.arrival_date ASC, r.room_number ASC, br.id ASC;
END
SQL);

        $this->syncTemplates('ROOM_SPECIAL_REQUESTS_REFERENCE', database_path('report_templates/room_special_requests_reference.php'), $now);
    }

    private function updateComplimentaryRooms($now): void
    {
        DB::unprepared('DROP PROCEDURE IF EXISTS `rpt_complimentary_rooms`');
        DB::unprepared(<<<'SQL'
CREATE PROCEDURE `rpt_complimentary_rooms`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_room_rate_code VARCHAR(50)
)
    READS SQL DATA
BEGIN
    DECLARE v_system_date DATE;
    DECLARE v_tach_foc TINYINT DEFAULT 1;
    SELECT DATE(system_date) INTO v_system_date FROM system_date_rolls ORDER BY id DESC LIMIT 1;
    SET v_system_date = COALESCE(v_system_date, CURRENT_DATE());
    SELECT CASE WHEN LOWER(TRIM(COALESCE(MAX(value), '1'))) IN ('1', 'true', 'yes') THEN 1 ELSE 0 END INTO v_tach_foc
    FROM hotel_configs WHERE name = 'TachFOC';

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
          AND sb.Edit = 0
          AND DATE(sb.Date) BETWEEN p_from_date AND p_to_date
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
          AND brs.service_date BETWEEN p_from_date AND p_to_date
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
    ),
    eligible AS (
        SELECT rd.*, br.booking_id, br.room_number, br.arrival_date, br.departure_date,
               br.ActutalNumOfDays, br.is_day_use, br.status, br.rate, br.rate_code,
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
          AND (br.status <> 100 OR br.ActutalNumOfDays <> 0)
          AND rd.stay_date >= br.arrival_date
          AND rd.stay_date <= DATE_ADD(br.arrival_date, INTERVAL GREATEST(CAST(br.ActutalNumOfDays AS SIGNED) - IF(br.is_day_use = 1, 0, 1), 0) DAY)
          AND (
              (v_tach_foc = 1
               AND (rd.stay_date >= v_system_date OR rd.has_room_night = 1)
               AND (rd.room_rate = 0 OR rd.has_free_payment = 1))
              OR
              (v_tach_foc <> 1 AND (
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
           COALESCE(NULLIF(TRIM(CONCAT_WS(' ', NULLIF(g.title, ''), g.full_name)), ''), e.booking_name, '') AS GuestName,
           e.room_number AS Room,
           DATE_FORMAT(e.arrival_date, '%d/%m/%Y') AS ArrivalDate,
           DATE_FORMAT(e.departure_date, '%d/%m/%Y') AS DepartureDate,
           c.name AS Company,
           CASE
               WHEN e.daily_rate_code LIKE 'FOC OWN%' THEN 'FOC OWNER'
               WHEN e.daily_rate_code LIKE 'FOC%' THEN 'FOC'
               WHEN e.daily_rate_code LIKE 'HU%' THEN 'HU'
               ELSE 'Compliment'
           END AS RoomRateCode,
           e.room_rate AS Rate, e.note AS Note, v_tach_foc AS TachFOCMode
    FROM eligible e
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

        $this->syncTemplates('COMPLIMENTARY_ROOMS_STANDARD', database_path('report_templates/complimentary_rooms_reference.php'), $now);
    }

    private function updateDueInRooms($now): void
    {
        DB::unprepared('DROP PROCEDURE IF EXISTS `rpt_due_in_rooms`');
        DB::unprepared(<<<'SQL'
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
                DATE_FORMAT(br.departure_date, '%d/%m/%Y'),
                IF(
                    CASE WHEN br.status = 2 THEN COALESCE(br.CheckoutTime, br.departure_time) ELSE br.departure_time END IS NULL,
                    '',
                    CONCAT(' - ', TIME_FORMAT(CASE WHEN br.status = 2 THEN COALESCE(br.CheckoutTime, br.departure_time) ELSE br.departure_time END, '%H:%i'))
                )
            ) AS DepartureDate,
            CASE
                WHEN brg.is_primary = 1 THEN
                    CASE
                        WHEN ca.root_id IS NOT NULL AND ca.root_id <> br.id
                            THEN GREATEST(0, DATEDIFF(br.departure_date, ca.chain_arrival_date))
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
                DATE_FORMAT(br.departure_date, '%d/%m/%Y'),
                IF(
                    CASE WHEN br.status = 2 THEN COALESCE(br.CheckoutTime, br.departure_time) ELSE br.departure_time END IS NULL,
                    '',
                    CONCAT(' - ', TIME_FORMAT(CASE WHEN br.status = 2 THEN COALESCE(br.CheckoutTime, br.departure_time) ELSE br.departure_time END, '%H:%i'))
                )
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

        $this->syncTemplates('DUE_IN_ROOMS_STANDARD', database_path('report_templates/due_in_rooms_reference.php'), $now);
    }

    private function updateDueOutRooms($now): void
    {
        DB::unprepared('DROP PROCEDURE IF EXISTS `rpt_due_out_rooms`');
        DB::unprepared(<<<'SQL'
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
            br.departure_date AS DepartureDateSort,
            DATE_FORMAT(br.departure_date, '%d/%m/%Y') AS DepartureDateGroup,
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
                DATE_FORMAT(br.departure_date, '%d/%m/%Y'),
                IF(
                    CASE WHEN br.status = 2 THEN COALESCE(br.CheckoutTime, br.departure_time) ELSE br.departure_time END IS NULL,
                    '',
                    CONCAT(' - ', TIME_FORMAT(CASE WHEN br.status = 2 THEN COALESCE(br.CheckoutTime, br.departure_time) ELSE br.departure_time END, '%H:%i'))
                )
            ) AS DepartureDate,
            CASE
                WHEN brg.is_primary = 1 THEN
                    CASE
                        WHEN ca.root_id IS NOT NULL AND ca.root_id <> br.id
                            THEN GREATEST(0, DATEDIFF(br.departure_date, ca.chain_arrival_date))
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
           AND (brg.actual_checkout_date IS NULL OR brg.actual_checkout_date >= br.departure_date)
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
          AND br.departure_date BETWEEN p_from_date AND p_to_date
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
            br.departure_date AS DepartureDateSort,
            DATE_FORMAT(br.departure_date, '%d/%m/%Y') AS DepartureDateGroup,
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
                DATE_FORMAT(br.departure_date, '%d/%m/%Y'),
                IF(
                    CASE WHEN br.status = 2 THEN COALESCE(br.CheckoutTime, br.departure_time) ELSE br.departure_time END IS NULL,
                    '',
                    CONCAT(' - ', TIME_FORMAT(CASE WHEN br.status = 2 THEN COALESCE(br.CheckoutTime, br.departure_time) ELSE br.departure_time END, '%H:%i'))
                )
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
                      AND (brc.actual_checkout_date IS NULL OR brc.actual_checkout_date >= br.departure_date)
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
          AND br.departure_date BETWEEN p_from_date AND p_to_date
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
                AND (eligible_guest.actual_checkout_date IS NULL OR eligible_guest.actual_checkout_date >= br.departure_date)
          )
    ) AS base
    ORDER BY base.DepartureDateSort, base.RoomOrder, base.RentalRoomId,
        base.IsMainGuest DESC, base.GuestName;
END
SQL);

        if (Schema::hasTable('report_definitions')) {
            $def = DB::table('report_definitions')->where('code', 'DUE_OUT_ROOMS')->first(['id', 'parameter_ui_schema']);
            if ($def) {
                $schema = json_decode((string) ($def->parameter_ui_schema ?? '[]'), true);
                if (! is_array($schema) || $schema === []) {
                    $schema = [
                        ['name' => 'p_from_date', 'label' => 'Chọn ngày', 'control' => 'date-range', 'range_end_parameter' => 'p_to_date', 'default' => '$today', 'required' => true],
                        ['name' => 'p_to_date', 'label' => 'Đến ngày', 'control' => 'hidden', 'default' => '$today', 'required' => true],
                        ['name' => 'p_room_class_id', 'label' => 'Chọn loại phòng', 'control' => 'select', 'default' => '', 'required' => false, 'options_source' => 'room-classes'],
                        ['name' => 'p_registration_status_id', 'label' => 'Chọn tình trạng đăng ký', 'control' => 'select', 'default' => '', 'required' => false, 'options_source' => 'registration-statuses'],
                        ['name' => 'p_area', 'label' => 'Chọn khu vực', 'control' => 'select', 'default' => '', 'required' => false, 'options_source' => 'areas'],
                        ['name' => 'p_company_id', 'label' => 'Chọn công ty', 'control' => 'select', 'default' => '', 'required' => false, 'options_source' => 'companies'],
                        ['name' => 'p_booking_id', 'label' => 'Chọn đăng ký', 'control' => 'select', 'default' => '', 'required' => false, 'options_source' => 'bookings'],
                    ];
                }

                $found = false;
                foreach ($schema as &$item) {
                    if (is_array($item) && ($item['name'] ?? '') === 'p_show_main_guest') {
                        $item['label'] = 'Chỉ hiển thị khách chính';
                        $item['control'] = 'checkbox';
                        $item['default'] = true;
                        $item['required'] = false;
                        $found = true;
                    }
                }
                unset($item);

                if (! $found) {
                    $schema[] = [
                        'name' => 'p_show_main_guest',
                        'label' => 'Chỉ hiển thị khách chính',
                        'control' => 'checkbox',
                        'default' => true,
                        'required' => false,
                    ];
                }

                DB::table('report_definitions')->where('id', $def->id)->update([
                    'parameter_ui_schema' => json_encode($schema, JSON_UNESCAPED_UNICODE),
                    'updated_at' => $now,
                ]);
            }
        }

        $this->syncTemplates('DUE_OUT_ROOMS_STANDARD', database_path('report_templates/due_out_rooms_reference.php'), $now);
    }

    private function syncTemplates(string $templateReportKey, string $providerPath, $now): void
    {
        if (! Schema::hasTable('templates')) {
            return;
        }

        $provider = require $providerPath;
        $def = is_object($provider) && method_exists($provider, 'definition')
            ? $provider->definition()
            : (is_array($provider) ? $provider : []);

        if ($def === [] || empty($def['content_html']) || empty($def['css']) || ! array_key_exists('content_json', $def)) {
            return;
        }

        $templates = DB::table('templates')
            ->where('report', $templateReportKey)
            ->get(['id', 'css']);

        foreach ($templates as $tpl) {
            $existingCss = (string) ($tpl->css ?? '');
            $css = (string) $def['css'];
            if (str_contains($existingCss, 'pms-xl-css:015500') && ! str_contains($css, 'pms-xl-css:015500')) {
                $css = "/* pms-xl-css:015500 */\n".$css;
            }
            if (str_contains($existingCss, 'pms-number-format:legacy-comma') && ! str_contains($css, 'pms-number-format:legacy-comma')) {
                $css = "/* pms-number-format:legacy-comma */\n".$css;
            }

            $payload = [
                'content_html' => (string) $def['content_html'],
                'content_json' => is_string($def['content_json'])
                    ? $def['content_json']
                    : json_encode($def['content_json'], JSON_UNESCAPED_UNICODE),
                'css' => $css,
                'updated_at' => $now,
            ];
            foreach (['page_size', 'page_orientation', 'margin_top', 'margin_right', 'margin_bottom', 'margin_left'] as $key) {
                if (isset($def[$key])) {
                    $payload[$key] = $def[$key];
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
