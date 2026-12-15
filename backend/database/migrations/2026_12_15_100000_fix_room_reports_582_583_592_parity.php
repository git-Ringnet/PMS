<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const PRE_NOTE = 'pre_2026_12_15_100000_room_reports_582_583_592';

    private const POST_NOTE = 'post_2026_12_15_100000_room_reports_582_583_592';

    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        $this->createArrivingRoomsProcedure();
        $this->createDepartingRoomsProcedure();
        $this->createCancelledRoomsProcedure();

        $this->patchArrivingTemplate();
        $this->patchDepartingTemplate();
        $this->patchCancelledTemplate();
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        $this->restorePreviousArrivingAndDeparting();

        foreach (['ARRIVING_ROOMS_STANDARD', 'DEPARTING_ROOMS_STANDARD', 'CANCELLED_ROOMS_STANDARD'] as $code) {
            $this->restoreTemplateSnapshot($code);
        }
    }

    private function createArrivingRoomsProcedure(): void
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
            COALESCE(br.note, b.note) AS Note,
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
            COALESCE(br.note, b.note) AS Note,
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

    private function createDepartingRoomsProcedure(): void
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
    ORDER BY base.DepartureDateGroup, base.CompanyId, base.BookingId,
        base.RoomOrder, base.RentalRoomId, base.IsMainGuest DESC, base.GuestName;
END
SQL);
    }

    private function createCancelledRoomsProcedure(): void
    {
        DB::unprepared('DROP PROCEDURE IF EXISTS `rpt_cancelled_rooms`');
        DB::unprepared(<<<'SQL'
CREATE PROCEDURE `rpt_cancelled_rooms`(
    IN p_from_date DATE, IN p_to_date DATE, IN p_view_type VARCHAR(20), IN p_booking_id BIGINT,
    IN p_division VARCHAR(20), IN p_group_by_reason TINYINT
)
    READS SQL DATA
BEGIN
    SELECT ROW_NUMBER() OVER (ORDER BY
            CASE WHEN COALESCE(p_group_by_reason, 0) = 1 THEN COALESCE(NULLIF(l.note, ''), cr.name, br.reason, 'Không có lý do') END,
            l.cancelled_at, b.id, br.room_number, br.id
        ) AS STT,
        br.id AS RoomId,
        CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), b.id) AS BookingCode,
        b.id AS BookingId,
        b.booking_name AS BookingName,
        c.name AS Company,
        DATE_FORMAT(b.booking_date, '%d/%m/%Y') AS DateDangKy,
        rs.name AS BookingStatus,
        br.room_number AS Room,
        DATE_FORMAT(br.arrival_date, '%d/%m/%Y') AS ArrivalDate,
        DATE_FORMAT(br.departure_date, '%d/%m/%Y') AS DepartureDate,
        DATE_FORMAT(l.cancelled_at, '%d/%m/%Y') AS CancelDate,
        TIME_FORMAT(l.cancelled_at, '%H:%i') AS CancelTime,
        COALESCE(l.cancelled_by_username, '') AS UserName,
        COALESCE(NULLIF(l.note, ''), cr.name, br.reason, '') AS CancelReason,
        COALESCE(NULLIF(l.note, ''), cr.name, br.reason, 'Không có lý do') AS CancelReasonGroup,
        DATEDIFF(br.arrival_date, DATE(l.cancelled_at)) AS SoCancelDate,
        br.rate AS Rate,
        rc.code AS RoomType,
        hs.division AS Division
    FROM booking_cancel_logs l
    INNER JOIN booking_rooms br ON br.id = l.booking_room_id
    INNER JOIN bookings b ON b.id = COALESCE(l.booking_id, br.booking_id)
    LEFT JOIN room_classes rc ON rc.id = br.room_class_id
    LEFT JOIN companies c ON c.id = b.company_id
    LEFT JOIN registration_statuses rs ON rs.booking_status_id = b.registration_status_id
    LEFT JOIN cancel_reasons cr ON cr.id = l.cancel_reason_id
    LEFT JOIN hotel_settings hs ON hs.id = (SELECT MIN(hs1.id) FROM hotel_settings hs1)
    WHERE l.cancel_type = 'room'
      AND (
          p_division IS NULL
          OR p_division = ''
          OR p_division = '__current__'
          OR CAST(p_division AS BINARY) = CAST(hs.division AS BINARY)
      )
      AND (p_booking_id IS NULL OR b.id = p_booking_id)
      AND (
        (COALESCE(p_view_type, 'CancelDate') = 'ArrivalDate'
            AND br.arrival_date >= p_from_date
            AND br.arrival_date < DATE_ADD(p_to_date, INTERVAL 1 DAY)
            AND br.status = 3)
        OR
        (COALESCE(p_view_type, 'CancelDate') <> 'ArrivalDate'
            AND l.cancelled_at >= p_from_date
            AND l.cancelled_at < DATE_ADD(p_to_date, INTERVAL 1 DAY))
      )
    ORDER BY
        CASE WHEN COALESCE(p_group_by_reason, 0) = 1 THEN COALESCE(NULLIF(l.note, ''), cr.name, br.reason, 'Không có lý do') END,
        l.cancelled_at, b.id, br.room_number, br.id;
END
SQL);
    }

    private function patchArrivingTemplate(): void
    {
        $template = $this->findGuardedTemplate('ARRIVING_ROOMS_STANDARD', 'ARRIVING_ROOMS');
        if (! $template) {
            return;
        }

        $widths = ['9%', '7%', '8%', '12%', '14%', '14%', '6%', '8%', '10%', '12%'];
        $colgroup = '<colgroup>' . implode('', array_map(fn (string $w): string => '<col style="width: ' . $w . ';">', $widths)) . '</colgroup>';

        $overallHtml = <<<HTML
<table class="overall-total-table">
    {$colgroup}
    <tbody><tr>
      <td class="group-total-label">Tổng Giai Đoạn</td>
      <td class="group-total-value" data-pms-value-type="number" data-pms-xl-mig="015500">{{room_type_summary_total.qty}}</td>
      <td colspan="5"></td>
      <td class="group-total-value" data-pms-value-type="string" data-pms-xl-mig="015500">{{room_type_summary_total.guests}}</td>
      <td colspan="2"></td>
    </tr></tbody>
  </table>
HTML;

        $json = $this->decodeJson($template->content_json);
        $json = $this->updateBlockColumnWidths($json, 'arrival_grouped_table', $widths);
        $json = $this->updateBlockContent($json, 'arrival_period_totals', $overallHtml);

        $html = preg_replace('/<table class="overall-total-table">.*?<\/table>/s', $overallHtml, (string) $template->content_html, 1) ?? (string) $template->content_html;
        $cssBlock = <<<'CSS'
/* pms-room-reports-582-fix:start */
.arrival-report-table, .overall-total-table, .summary-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
.arrival-report-table th, .arrival-report-table td, .overall-total-table td, .summary-table th, .summary-table td { overflow-wrap: break-word; word-break: normal; }
.arrival-report-table td:nth-child(5), .arrival-report-table td:nth-child(6) { overflow-wrap: normal; }
.arrival-report-table th:nth-child(1), .overall-total-table td:nth-child(1) { width: 9%; }
.arrival-report-table th:nth-child(2), .overall-total-table td:nth-child(2) { width: 7%; }
.arrival-report-table th:nth-child(3) { width: 8%; }
.arrival-report-table th:nth-child(4) { width: 12%; }
.arrival-report-table th:nth-child(5), .arrival-report-table th:nth-child(6) { width: 14%; }
.arrival-report-table th:nth-child(7) { width: 6%; }
.arrival-report-table th:nth-child(8), .overall-total-table td:nth-child(4) { width: 8%; }
.arrival-report-table th:nth-child(9) { width: 10%; }
.arrival-report-table th:nth-child(10) { width: 12%; }
.overall-total-table td:nth-child(3) { width: 54%; }
.overall-total-table td:nth-child(5) { width: 22%; }
.overall-total-table td, .overall-total-table td.group-total-label, .overall-total-table td.group-total-value { background: #f1f5f9; border: 1px solid #ccc; }
.summary-table th:nth-child(1) { width: 24%; }
.summary-table th:nth-child(2), .summary-table th:nth-child(3), .summary-table th:nth-child(5) { width: 18%; }
.summary-table th:nth-child(4) { width: 22%; }
/* pms-room-reports-582-fix:end */
CSS;
        $css = $this->upsertCssSection((string) $template->css, 'pms-room-reports-582-fix', $cssBlock);

        $this->savePatchedTemplate($template, $json, $html, $css);
    }

    private function patchDepartingTemplate(): void
    {
        $template = $this->findGuardedTemplate('DEPARTING_ROOMS_STANDARD', 'DEPARTING_ROOMS');
        if (! $template) {
            return;
        }

        $widths = ['8.5%', '5.5%', '6.5%', '13.5%', '12.5%', '12.5%', '5%', '6%', '7%', '8.5%', '7%', '7.5%'];
        $summaryWidths = ['25%', '15%', '15%', '15%', '15%', '15%'];

        $overallFooterRow = <<<'HTML'
<tfoot><tr class="overall-total-row">
      <td class="group-total-label">Tổng Giai Đoạn</td>
      <td class="group-total-value" data-pms-value-type="number" data-pms-xl-mig="015500">{{aggregate.rows.distinct_count.RentalRoomId|number}}</td>
      <td colspan="4"></td>
      <td class="group-total-value" data-pms-value-type="number" data-pms-xl-mig="015500">{{aggregate.rows.sum.RoomNight|number}}</td>
      <td></td>
      <td class="group-total-value" data-pms-value-type="string" data-pms-xl-mig="015500">{{aggregate.rows.sum.Adult|number}} / {{aggregate.rows.sum.InfantChild|number}}</td>
      <td class="rate-col rate-visible-{{parameters.p_show_room_rate}} group-total-value" data-pms-value-type="number" data-pms-xl-mig="015500">{{aggregate.rows.sum.Rate|number}}</td>
      <td class="services-col services-rate-{{parameters.p_show_room_rate}} services-visible-{{parameters.p_show_services_amount}} group-total-value" data-pms-value-type="number" data-pms-xl-mig="015500">{{aggregate.rows.sum.AmountServices|number}}</td>
      <td></td>
    </tr></tfoot>
HTML;

        $json = $this->decodeJson($template->content_json);
        $json = $this->updateBlockColumnWidths($json, 'departure_grouped_table', $widths);
        $json = $this->updateBlockColumnWidths($json, 'departure_room_type_summary', $summaryWidths);
        $json = $this->updateBlockContent($json, 'departure_period_totals', '');

        $html = (string) $template->content_html;
        $html = preg_replace('/\s*<tfoot><tr class="overall-total-row">.*?<\/tfoot>/s', '', $html) ?? $html;
        $html = preg_replace('/(<tbody class="pms-grouped-rows"[^>]*>.*?<\/tbody>\s*)(<\/table>)/s', '$1' . $overallFooterRow . "\n  " . '$2', $html, 1) ?? $html;
        $html = preg_replace('/\s*<table class="overall-total-table">.*?<\/table>/s', '', $html, 1) ?? $html;

        $cssBlock = <<<'CSS'
/* pms-room-reports-583-fix:start */
.rate-visible-, .rate-visible-0, .rate-visible-false,
.services-rate-, .services-rate-0, .services-rate-false,
.services-visible-, .services-visible-0, .services-visible-false { display: none; }
.departure-report-table { width: 100%; border-collapse: collapse; table-layout: auto; }
.room-type-summary-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
.departure-report-table th, .departure-report-table td, .room-type-summary-table th, .room-type-summary-table td { overflow-wrap: break-word; word-break: normal; }
.departure-report-table td:nth-child(5), .departure-report-table td:nth-child(6) { white-space: nowrap; overflow-wrap: normal; }
.departure-report-table th:nth-child(1) { width: 8.5%; }
.departure-report-table th:nth-child(2) { width: 5.5%; }
.departure-report-table th:nth-child(3) { width: 6.5%; }
.departure-report-table th:nth-child(5), .departure-report-table th:nth-child(6) { width: 12.5%; }
.departure-report-table th:nth-child(7) { width: 5%; }
.departure-report-table th:nth-child(8) { width: 6%; }
.departure-report-table th:nth-child(9) { width: 7%; }
.departure-report-table tfoot .overall-total-row td { background: #f1f5f9; border: 1px solid #c7cdd6; padding: 4px 4px; font-weight: 700; }
.room-type-summary-table th:nth-child(1) { width: 25%; }
.room-type-summary-table th:nth-child(n+2) { width: 15%; }
/* pms-room-reports-583-fix:end */
CSS;
        $css = $this->upsertCssSection((string) $template->css, 'pms-room-reports-583-fix', $cssBlock);

        $this->savePatchedTemplate($template, $json, $html, $css);
    }

    private function patchCancelledTemplate(): void
    {
        $template = $this->findGuardedTemplate('CANCELLED_ROOMS_STANDARD', 'CANCELLED_ROOMS');
        if (! $template) {
            return;
        }

        $widths = ['3.5%', '7%', '10%', '9.5%', '8.25%', '9%', '4.5%', '8.25%', '8.25%', '8.25%', '4.5%', '7%', '7%', '5%'];
        $json = $this->decodeJson($template->content_json);
        $json = $this->updateBlockColumnWidths($json, 'cancelled_rooms_table', $widths);

        $cssBlock = <<<'CSS'
/* pms-room-reports-592-fix:start */
.cancelled-rooms-table th, .cancelled-rooms-table td { overflow-wrap: break-word; word-break: normal; }
.cancelled-rooms-table th:nth-child(1) { width: 3.5%; }
.cancelled-rooms-table th:nth-child(2) { width: 7%; }
.cancelled-rooms-table th:nth-child(3) { width: 10%; }
.cancelled-rooms-table th:nth-child(4) { width: 9.5%; }
.cancelled-rooms-table th:nth-child(5),
.cancelled-rooms-table th:nth-child(8),
.cancelled-rooms-table th:nth-child(9),
.cancelled-rooms-table th:nth-child(10) { width: 8.25%; }
.cancelled-rooms-table th:nth-child(6) { width: 9%; }
.cancelled-rooms-table th:nth-child(7),
.cancelled-rooms-table th:nth-child(11) { width: 4.5%; }
.cancelled-rooms-table th:nth-child(12),
.cancelled-rooms-table th:nth-child(13) { width: 7%; }
.cancelled-rooms-table th:nth-child(14) { width: 5%; }
.cancelled-rooms-table td:nth-child(5),
.cancelled-rooms-table td:nth-child(8),
.cancelled-rooms-table td:nth-child(9),
.cancelled-rooms-table td:nth-child(10),
.cancelled-rooms-table td:nth-child(11) { white-space: nowrap; overflow-wrap: normal; }
/* pms-room-reports-592-fix:end */
CSS;
        $css = $this->upsertCssSection((string) $template->css, 'pms-room-reports-592-fix', $cssBlock);

        $this->savePatchedTemplate($template, $json, (string) $template->content_html, $css);
    }

    private function findGuardedTemplate(string $templateReportCode, string $definitionCode): ?object
    {
        $template = DB::table('templates')->where('report', $templateReportCode)->first();
        if (! $template) {
            return null;
        }

        $linked = DB::table('report_definition_template as rdt')
            ->join('report_definitions as rd', 'rd.id', '=', 'rdt.report_definition_id')
            ->where('rdt.template_id', $template->id)
            ->pluck('rd.code')
            ->all();

        if ($linked !== [] && $linked !== [$definitionCode]) {
            return null;
        }

        return $template;
    }

    private function decodeJson(?string $raw): array
    {
        $decoded = json_decode((string) $raw, true);

        return is_array($decoded) ? $decoded : [];
    }

    private function updateBlockColumnWidths(array $blocks, string $blockId, array $widths): array
    {
        foreach ($blocks as &$items) {
            if (! is_array($items)) {
                continue;
            }
            foreach ($items as &$block) {
                if (! is_array($block) || ($block['id'] ?? null) !== $blockId || empty($block['columns'])) {
                    continue;
                }
                foreach ($widths as $idx => $width) {
                    if (isset($block['columns'][$idx]) && is_array($block['columns'][$idx])) {
                        $block['columns'][$idx]['width'] = $width;
                    }
                }
            }
        }

        return $blocks;
    }

    private function updateBlockContent(array $blocks, string $blockId, string $content): array
    {
        foreach ($blocks as &$items) {
            if (! is_array($items)) {
                continue;
            }
            foreach ($items as &$block) {
                if (is_array($block) && ($block['id'] ?? null) === $blockId) {
                    $block['content'] = $content;
                }
            }
        }

        return $blocks;
    }

    private function upsertCssSection(string $css, string $marker, string $section): string
    {
        $pattern = '/\s*\/\* ' . preg_quote($marker, '/') . ':start \*\/.*?\/\* ' . preg_quote($marker, '/') . ':end \*\//s';
        $clean = trim((string) preg_replace($pattern, '', $css));

        return $clean === '' ? $section : $clean . "\n" . $section;
    }

    private function savePatchedTemplate(object $template, array $json, string $html, string $css): void
    {
        $now = now();
        if (! DB::table('template_versions')->where('template_id', $template->id)->where('note', self::PRE_NOTE)->exists()) {
            DB::table('template_versions')->insert([
                'template_id' => $template->id,
                'report_data_source_id' => $template->report_data_source_id,
                'parameter_defaults' => $template->parameter_defaults,
                'version' => (string) ($template->version ?? '1.0'),
                'content_json' => $template->content_json,
                'content_html' => $template->content_html,
                'css' => $template->css,
                'note' => self::PRE_NOTE,
                'updated_by' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $encodedJson = $json === [] ? $template->content_json : json_encode($json, JSON_UNESCAPED_UNICODE);
        $nextVersion = $this->bumpPatchVersion((string) ($template->version ?? '1.0'));

        DB::table('templates')->where('id', $template->id)->update([
            'content_json' => $encodedJson,
            'content_html' => $html,
            'css' => $css,
            'version' => $nextVersion,
            'updated_at' => $now,
        ]);

        DB::table('template_versions')->updateOrInsert(
            ['template_id' => $template->id, 'note' => self::POST_NOTE],
            [
                'report_data_source_id' => $template->report_data_source_id,
                'parameter_defaults' => $template->parameter_defaults,
                'version' => $nextVersion,
                'content_json' => $encodedJson,
                'content_html' => $html,
                'css' => $css,
                'updated_by' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );
    }

    private function restoreTemplateSnapshot(string $templateReportCode): void
    {
        $template = DB::table('templates')->where('report', $templateReportCode)->first();
        if (! $template) {
            return;
        }

        $pre = DB::table('template_versions')->where('template_id', $template->id)->where('note', self::PRE_NOTE)->orderByDesc('id')->first();
        $post = DB::table('template_versions')->where('template_id', $template->id)->where('note', self::POST_NOTE)->orderByDesc('id')->first();
        if (! $pre || ! $post) {
            return;
        }

        $unmodified = (string) $template->content_html === (string) $post->content_html
            && (string) $template->css === (string) $post->css
            && (string) $template->content_json === (string) $post->content_json;

        if ($unmodified) {
            DB::table('templates')->where('id', $template->id)->update([
                'version' => $pre->version,
                'content_json' => $pre->content_json,
                'content_html' => $pre->content_html,
                'css' => $pre->css,
                'updated_at' => now(),
            ]);
        }

        DB::table('template_versions')->where('template_id', $template->id)->whereIn('note', [self::PRE_NOTE, self::POST_NOTE])->delete();
    }

    private function bumpPatchVersion(string $version): string
    {
        if (preg_match('/^(\d+)\.(\d+)(?:\.(\d+))?$/', trim($version), $m)) {
            $minor = (int) $m[2];
            $patch = isset($m[3]) ? ((int) $m[3] + 1) : 1;

            return $m[1] . '.' . $minor . '.' . $patch;
        }

        return $version . '.1';
    }

    private function restorePreviousArrivingAndDeparting(): void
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
            COALESCE(br0.ActutalNumOfDays, 0) AS node_nights,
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
            COALESCE(prev.ActutalNumOfDays, 0) AS node_nights,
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
            SUBSTRING_INDEX(GROUP_CONCAT(node_id ORDER BY depth DESC), ',', 1) AS root_id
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
            CONCAT(DATE_FORMAT(br.departure_date, '%d/%m/%Y'),
                IF(br.departure_time IS NULL, '', CONCAT(' - ', TIME_FORMAT(br.departure_time, '%H:%i')))) AS DepartureDate,
            CASE WHEN brg.is_primary = 1 THEN br.extra_bed_qty ELSE NULL END AS ExtraBed,
            CASE WHEN brg.is_primary = 1 THEN CASE WHEN ca.root_id <> br.id THEN GREATEST(0, DATEDIFF(br.departure_date, ca.chain_arrival_date)) ELSE br.ActutalNumOfDays END ELSE NULL END AS RoomNight,
            CASE WHEN brg.is_primary = 1 THEN COALESCE(original.adults, br.adults) ELSE NULL END AS Adult,
            CASE WHEN brg.is_primary = 1 THEN COALESCE(original.children_qty, br.children_qty, 0) + COALESCE(original.babies, br.babies, 0) ELSE NULL END AS Child,
            CASE WHEN brg.is_primary = 1 THEN CONCAT(COALESCE(original.adults, br.adults, 0), ' / ', COALESCE(original.children_qty, br.children_qty, 0) + COALESCE(original.babies, br.babies, 0)) ELSE NULL END AS AdultChild,
            CASE WHEN brg.is_primary = 1 AND COALESCE(p_show_room_rate, 1) = 1 THEN COALESCE(original.rate, br.rate) ELSE NULL END AS Rate,
            CASE WHEN brg.is_primary = 1 THEN NULLIF(CONCAT_WS(', ',
                IF(COALESCE(original.breakfast, br.breakfast, brg.breakfast, 0) = 1, 'BF', NULL),
                NULLIF((
                    SELECT GROUP_CONCAT(DISTINCT sr.code ORDER BY sr.sort_order, sr.code SEPARATOR ', ')
                    FROM booking_room_special_requests AS brsr
                    INNER JOIN special_requests AS sr ON sr.id = brsr.special_request_id
                    WHERE brsr.booking_room_id = COALESCE(original.id, br.id)
                      AND (sr.code <> 'BF' OR COALESCE(original.breakfast, br.breakfast, brg.breakfast, 0) <> 1)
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
            b.special_requests AS SpecialDangKy
        FROM booking_rooms AS br
        INNER JOIN bookings AS b ON b.id = br.booking_id AND b.deleted_at IS NULL
        INNER JOIN booking_room_guests AS brg ON brg.booking_room_id = br.id AND brg.status IN (0, 1, 2)
        INNER JOIN guests AS g ON g.id = brg.guest_id
        INNER JOIN room_classes AS rc ON rc.id = br.room_class_id
        LEFT JOIN room_classes AS orc
            ON orc.id = CAST(SUBSTRING_INDEX(br.original_room_class_id, '-', 1) AS UNSIGNED)
        LEFT JOIN rooms AS r ON r.room_number = br.room_number
        LEFT JOIN companies AS c ON c.id = b.company_id
        LEFT JOIN registration_statuses AS rs ON rs.booking_status_id = b.registration_status_id
        LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings hs0)
        LEFT JOIN chain_agg AS ca ON ca.leaf_id = br.id
        LEFT JOIN booking_rooms AS original ON original.id = ca.root_id
        LEFT JOIN room_classes AS original_class ON original_class.id = original.room_class_id
        WHERE br.deleted_at IS NULL
          AND br.status IN (0, 1, 2)
          AND b.status IN (0, 1, 2)
          AND (rs.id IS NULL OR rs.is_availability = 1)
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
          AND COALESCE(ca.chain_arrival_date, LEAST(DATE(br.arrival_date), DATE(COALESCE(br.actual_arrival_date, br.arrival_date)))) BETWEEN p_from_date AND p_to_date
          AND (COALESCE(p_show_main_guest, 1) = 0 OR brg.is_primary = 1)
          AND (p_area IS NULL OR p_area = '' OR r.area = p_area)
          AND (p_company_id IS NULL OR b.company_id = p_company_id)
          AND (p_booking_id IS NULL OR b.id = p_booking_id)
          AND (p_room_class_id IS NULL OR br.room_class_id = p_room_class_id)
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
            CONCAT(DATE_FORMAT(br.departure_date, '%d/%m/%Y'),
                IF(br.departure_time IS NULL, '', CONCAT(' - ', TIME_FORMAT(br.departure_time, '%H:%i')))) AS DepartureDate,
            NULL AS ExtraBed,
            NULL AS RoomNight,
            NULL AS Adult,
            NULL AS Child,
            NULL AS AdultChild,
            NULL AS Rate,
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
            b.special_requests AS SpecialDangKy
        FROM booking_rooms AS br
        INNER JOIN bookings AS b ON b.id = br.booking_id AND b.deleted_at IS NULL
        INNER JOIN booking_children AS bc ON bc.booking_room_id = br.id AND bc.child_status IN (0, 1, 2)
        LEFT JOIN rooms AS r ON r.room_number = br.room_number
        LEFT JOIN companies AS c ON c.id = b.company_id
        LEFT JOIN registration_statuses AS rs ON rs.booking_status_id = b.registration_status_id
        LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings hs0)
        LEFT JOIN chain_agg AS ca ON ca.leaf_id = br.id
        WHERE COALESCE(p_show_main_guest, 1) = 0
          AND br.deleted_at IS NULL
          AND br.status IN (0, 1, 2)
          AND b.status IN (0, 1, 2)
          AND (rs.id IS NULL OR rs.is_availability = 1)
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
          AND COALESCE(ca.chain_arrival_date, LEAST(DATE(br.arrival_date), DATE(COALESCE(br.actual_arrival_date, br.arrival_date)))) BETWEEN p_from_date AND p_to_date
          AND (p_area IS NULL OR p_area = '' OR r.area = p_area)
          AND (p_company_id IS NULL OR b.company_id = p_company_id)
          AND (p_booking_id IS NULL OR b.id = p_booking_id)
          AND (p_room_class_id IS NULL OR br.room_class_id = p_room_class_id)
          AND (p_registration_status_id IS NULL OR b.registration_status_id = p_registration_status_id)
    ) AS result
    ORDER BY result.RoomOrder, result.RentalRoomId, result.IsMainGuest DESC, result.GuestName;
END
SQL);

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
            COALESCE(br0.ActutalNumOfDays, 0) AS node_nights,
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
            COALESCE(prev.ActutalNumOfDays, 0) AS node_nights,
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
                    COALESCE(TIME_FORMAT(node_arrival_time, '%H:%i'), '')
                    ORDER BY depth DESC SEPARATOR ','
                ),
                ',',
                1
            ) AS chain_arrival_time,
            SUBSTRING_INDEX(GROUP_CONCAT(node_id ORDER BY depth DESC), ',', 1) AS root_id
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
                COALESCE(CONCAT(' - ', NULLIF(COALESCE(ca.chain_arrival_time, TIME_FORMAT(br.arrival_time, '%H:%i')), '')), '')
            ) AS ArrivalDate,
            CONCAT(
                DATE_FORMAT(br.departure_date, '%d/%m/%Y'),
                COALESCE(CONCAT(' - ', TIME_FORMAT(
                    CASE WHEN br.status = 2 THEN COALESCE(br.CheckoutTime, br.departure_time) ELSE br.departure_time END,
                    '%H:%i'
                )), '')
            ) AS DepartureDate,
            CASE WHEN brg.is_primary = 1 THEN br.extra_bed_qty ELSE NULL END AS ExtraBed,
            CASE
                WHEN brg.is_primary = 1 AND COALESCE(p_show_room_rate, 1) = 1
                    THEN br.extra_bed_rate
                ELSE NULL
            END AS ExtraBedRate,
            CASE WHEN brg.is_primary = 1 THEN CASE WHEN ca.root_id <> br.id THEN GREATEST(0, DATEDIFF(br.departure_date, ca.chain_arrival_date)) ELSE br.ActutalNumOfDays END ELSE NULL END AS RoomNight,
            CASE WHEN brg.is_primary = 1 THEN br.adults ELSE NULL END AS Adult,
            CASE WHEN brg.is_primary = 1 THEN br.babies ELSE NULL END AS Infant,
            CASE WHEN brg.is_primary = 1 THEN br.children_qty ELSE NULL END AS Child,
            CASE WHEN brg.is_primary = 1 THEN COALESCE(br.babies, 0) + COALESCE(br.children_qty, 0) ELSE NULL END AS InfantChild,
            CASE
                WHEN brg.is_primary = 1
                    THEN CONCAT(br.adults, ' / ', COALESCE(br.babies, 0) + COALESCE(br.children_qty, 0))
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
                IF(COALESCE(br.breakfast, brg.breakfast, 0) = 1, 'BF', NULL),
                NULLIF((
                    SELECT GROUP_CONCAT(DISTINCT sr.code ORDER BY sr.sort_order, sr.code SEPARATOR ', ')
                    FROM booking_room_special_requests AS brsr
                    INNER JOIN special_requests AS sr ON sr.id = brsr.special_request_id
                    WHERE brsr.booking_room_id = br.id
                      AND (sr.code <> 'BF' OR COALESCE(br.breakfast, brg.breakfast, 0) <> 1)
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
        LEFT JOIN room_classes AS orc
            ON orc.id = CAST(SUBSTRING_INDEX(br.original_room_class_id, '-', 1) AS UNSIGNED)
        LEFT JOIN rooms AS r ON r.room_number = br.room_number
        LEFT JOIN companies AS c ON c.id = b.company_id
        LEFT JOIN registration_statuses AS rs ON rs.booking_status_id = b.registration_status_id
        LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings hs0)
        LEFT JOIN chain_agg AS ca ON ca.leaf_id = br.id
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
                COALESCE(CONCAT(' - ', NULLIF(COALESCE(ca.chain_arrival_time, TIME_FORMAT(br.arrival_time, '%H:%i')), '')), '')
            ) AS ArrivalDate,
            CONCAT(
                DATE_FORMAT(br.departure_date, '%d/%m/%Y'),
                COALESCE(CONCAT(' - ', TIME_FORMAT(
                    CASE WHEN br.status = 2 THEN COALESCE(br.CheckoutTime, br.departure_time) ELSE br.departure_time END,
                    '%H:%i'
                )), '')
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
        INNER JOIN booking_room_children AS brc
            ON brc.booking_room_id = br.id
           AND brc.status IN (0, 1, 2)
           AND (brc.actual_checkout_date IS NULL OR brc.actual_checkout_date >= br.departure_date)
        INNER JOIN booking_children AS bc ON bc.id = brc.booking_child_id
        INNER JOIN room_classes AS rc ON rc.id = br.room_class_id
        LEFT JOIN rooms AS r ON r.room_number = br.room_number
        LEFT JOIN companies AS c ON c.id = b.company_id
        LEFT JOIN registration_statuses AS rs ON rs.booking_status_id = b.registration_status_id
        LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings hs0)
        LEFT JOIN chain_agg AS ca ON ca.leaf_id = br.id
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
    ORDER BY base.DepartureDateGroup, base.CompanyId, base.BookingId,
        base.RoomOrder, base.RentalRoomId, base.IsMainGuest DESC, base.GuestName;
END
SQL);
    }
};
