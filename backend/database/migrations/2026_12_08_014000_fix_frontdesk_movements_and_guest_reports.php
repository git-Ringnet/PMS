<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        (new ReportProcedurePatch)->apply($this->patches(), false);
    }

    public function down(): void
    {
        (new ReportProcedurePatch)->apply($this->patches(), true);
    }

    private function patches(): array
    {
        return [
            'rpt_arriving_rooms' => [
                [
                    <<<'SQL'
BEGIN
    SELECT result.*
    FROM (
        SELECT
            DATE_FORMAT(LEAST(DATE(br.arrival_date), DATE(COALESCE(br.actual_arrival_date, br.arrival_date))), '%d-%m-%Y') AS ArrivalDateGroup,
            CONCAT(b.id, ' - ', b.booking_name) AS Booking,
            b.id AS BookingId,
            b.id AS RegisterId,
            br.id AS RentalRoomId,
            CASE WHEN brg.is_primary = 1 THEN COALESCE(br.room_number, '') ELSE NULL END AS Room,
            CASE WHEN brg.is_primary = 1 THEN rc.code ELSE NULL END AS RoomTypeCode,
            CASE WHEN brg.is_primary = 1 THEN rc.name ELSE NULL END AS RoomType,
            CASE WHEN brg.is_primary = 1 THEN orc.name ELSE NULL END AS RoomTypeOriginal,
            TRIM(CONCAT_WS(' ', NULLIF(g.title, ''), g.full_name)) AS GuestName,
            CONCAT(DATE_FORMAT(LEAST(DATE(br.arrival_date), DATE(COALESCE(br.actual_arrival_date, br.arrival_date))), '%d/%m/%Y'),
                IF(br.arrival_time IS NULL, '', CONCAT(' - ', TIME_FORMAT(br.arrival_time, '%H:%i')))) AS ArrivalDate,
            CONCAT(DATE_FORMAT(br.departure_date, '%d/%m/%Y'),
                IF(br.departure_time IS NULL, '', CONCAT(' - ', TIME_FORMAT(br.departure_time, '%H:%i')))) AS DepartureDate,
            CASE WHEN brg.is_primary = 1 THEN br.extra_bed_qty ELSE NULL END AS ExtraBed,
            CASE WHEN brg.is_primary = 1 THEN br.ActutalNumOfDays ELSE NULL END AS RoomNight,
            CASE WHEN brg.is_primary = 1 THEN br.adults ELSE NULL END AS Adult,
            CASE WHEN brg.is_primary = 1 THEN br.children_qty ELSE NULL END AS Child,
            CASE WHEN brg.is_primary = 1 THEN CONCAT(br.adults, ' / ', br.children_qty) ELSE NULL END AS AdultChild,
            CASE WHEN brg.is_primary = 1 AND COALESCE(p_show_room_rate, 1) = 1 THEN br.rate ELSE NULL END AS Rate,
            CASE WHEN brg.is_primary = 1 THEN (
                SELECT GROUP_CONCAT(sr.code ORDER BY sr.sort_order, sr.code SEPARATOR ', ')
                FROM booking_room_special_requests AS brsr
                INNER JOIN special_requests AS sr ON sr.id = brsr.special_request_id
                WHERE brsr.booking_room_id = br.id
            ) ELSE NULL END AS Special,
SQL,
                    <<<'SQL'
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
            MIN(node_arrival) AS chain_arrival_date,
            SUBSTRING_INDEX(
                GROUP_CONCAT(
                    IF(node_arrival_time IS NOT NULL, TIME_FORMAT(node_arrival_time, '%H:%i'), NULL)
                    ORDER BY depth DESC SEPARATOR ','
                ),
                ',',
                1
            ) AS chain_arrival_time,
            SUM(node_nights) AS chain_total_nights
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
            CASE WHEN brg.is_primary = 1 THEN COALESCE(br.room_number, '') ELSE NULL END AS Room,
            CASE WHEN brg.is_primary = 1 THEN rc.code ELSE NULL END AS RoomTypeCode,
            CASE WHEN brg.is_primary = 1 THEN rc.name ELSE NULL END AS RoomType,
            CASE WHEN brg.is_primary = 1 THEN orc.name ELSE NULL END AS RoomTypeOriginal,
            TRIM(CONCAT_WS(' ', NULLIF(g.title, ''), g.full_name)) AS GuestName,
            CONCAT(
                DATE_FORMAT(COALESCE(ca.chain_arrival_date, LEAST(DATE(br.arrival_date), DATE(COALESCE(br.actual_arrival_date, br.arrival_date)))), '%d/%m/%Y'),
                IF(COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i')) IS NULL, '', CONCAT(' - ', COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i'))))
            ) AS ArrivalDate,
            CONCAT(DATE_FORMAT(br.departure_date, '%d/%m/%Y'),
                IF(br.departure_time IS NULL, '', CONCAT(' - ', TIME_FORMAT(br.departure_time, '%H:%i')))) AS DepartureDate,
            CASE WHEN brg.is_primary = 1 THEN br.extra_bed_qty ELSE NULL END AS ExtraBed,
            CASE WHEN brg.is_primary = 1 THEN COALESCE(ca.chain_total_nights, br.ActutalNumOfDays) ELSE NULL END AS RoomNight,
            CASE WHEN brg.is_primary = 1 THEN br.adults ELSE NULL END AS Adult,
            CASE WHEN brg.is_primary = 1 THEN br.children_qty ELSE NULL END AS Child,
            CASE WHEN brg.is_primary = 1 THEN CONCAT(br.adults, ' / ', br.children_qty) ELSE NULL END AS AdultChild,
            CASE WHEN brg.is_primary = 1 AND COALESCE(p_show_room_rate, 1) = 1 THEN br.rate ELSE NULL END AS Rate,
            CASE WHEN brg.is_primary = 1 THEN NULLIF(CONCAT_WS(', ',
                NULLIF((
                    SELECT GROUP_CONCAT(sr.code ORDER BY sr.sort_order, sr.code SEPARATOR ', ')
                    FROM booking_room_special_requests AS brsr
                    INNER JOIN special_requests AS sr ON sr.id = brsr.special_request_id
                    WHERE brsr.booking_room_id = br.id
                      AND sr.code <> 'BF'
                ), ''),
                IF(COALESCE(brg.breakfast, br.breakfast, 0) = 1, 'BF', NULL)
            ), '') ELSE NULL END AS Special,
SQL,
                ],
                [
                    <<<'SQL'
        LEFT JOIN registration_statuses AS rs ON rs.booking_status_id = b.registration_status_id
        WHERE br.deleted_at IS NULL
          AND br.status IN (0, 1, 2)
          AND b.status IN (0, 1, 2)
          AND (rs.id IS NULL OR rs.is_availability = 1)
          AND LEAST(DATE(br.arrival_date), DATE(COALESCE(br.actual_arrival_date, br.arrival_date))) BETWEEN p_from_date AND p_to_date
          AND (COALESCE(p_show_main_guest, 1) = 0 OR brg.is_primary = 1)
          AND (p_area IS NULL OR p_area = '' OR r.area = p_area)
          AND (p_company_id IS NULL OR b.company_id = p_company_id)
          AND (p_booking_id IS NULL OR b.id = p_booking_id)
          AND (p_room_class_id IS NULL OR br.room_class_id = p_room_class_id)
          AND (p_registration_status_id IS NULL OR b.registration_status_id = p_registration_status_id)

        UNION ALL

        SELECT
            DATE_FORMAT(LEAST(DATE(br.arrival_date), DATE(COALESCE(br.actual_arrival_date, br.arrival_date))), '%d-%m-%Y') AS ArrivalDateGroup,
            CONCAT(b.id, ' - ', b.booking_name) AS Booking,
            b.id AS BookingId,
            b.id AS RegisterId,
            br.id AS RentalRoomId,
            NULL AS Room,
            NULL AS RoomTypeCode,
            NULL AS RoomType,
            NULL AS RoomTypeOriginal,
            TRIM(CONCAT_WS(' ', NULLIF(bc.title, ''), bc.full_name)) AS GuestName,
            CONCAT(DATE_FORMAT(LEAST(DATE(br.arrival_date), DATE(COALESCE(br.actual_arrival_date, br.arrival_date))), '%d/%m/%Y'),
                IF(br.arrival_time IS NULL, '', CONCAT(' - ', TIME_FORMAT(br.arrival_time, '%H:%i')))) AS ArrivalDate,
SQL,
                    <<<'SQL'
        LEFT JOIN registration_statuses AS rs ON rs.booking_status_id = b.registration_status_id
        LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings hs0)
        LEFT JOIN chain_agg AS ca ON ca.leaf_id = br.id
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
SQL,
                ],
                [
                    <<<'SQL'
        LEFT JOIN registration_statuses AS rs ON rs.booking_status_id = b.registration_status_id
        WHERE COALESCE(p_show_main_guest, 1) = 0
          AND br.deleted_at IS NULL
          AND br.status IN (0, 1, 2)
          AND b.status IN (0, 1, 2)
          AND (rs.id IS NULL OR rs.is_availability = 1)
          AND LEAST(DATE(br.arrival_date), DATE(COALESCE(br.actual_arrival_date, br.arrival_date))) BETWEEN p_from_date AND p_to_date
          AND (p_area IS NULL OR p_area = '' OR r.area = p_area)
SQL,
                    <<<'SQL'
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
SQL,
                ],
            ],
            'rpt_departing_rooms' => [
                [
                    <<<'SQL'
BEGIN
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
            DATE_FORMAT(br.departure_date, '%d-%m-%Y') AS DepartureDateGroup,
            CONCAT(b.id, ' - ', b.booking_name) AS Booking,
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
                DATE_FORMAT(br.arrival_date, '%d/%m/%Y'),
                IF(br.arrival_time IS NULL, '', CONCAT(' - ', TIME_FORMAT(br.arrival_time, '%H:%i')))
            ) AS ArrivalDate,
            CONCAT(
                DATE_FORMAT(br.departure_date, '%d/%m/%Y'),
                IF(br.departure_time IS NULL, '', CONCAT(' - ', TIME_FORMAT(br.departure_time, '%H:%i')))
            ) AS DepartureDate,
            CASE WHEN brg.is_primary = 1 THEN br.extra_bed_qty ELSE NULL END AS ExtraBed,
            CASE
                WHEN brg.is_primary = 1 AND COALESCE(p_show_room_rate, 1) = 1
                    THEN br.extra_bed_rate
                ELSE NULL
            END AS ExtraBedRate,
            CASE WHEN brg.is_primary = 1 THEN br.ActutalNumOfDays ELSE NULL END AS RoomNight,
            CASE WHEN brg.is_primary = 1 THEN br.adults ELSE NULL END AS Adult,
            CASE WHEN brg.is_primary = 1 THEN br.babies ELSE NULL END AS Infant,
            CASE WHEN brg.is_primary = 1 THEN br.children_qty ELSE NULL END AS Child,
            CASE
                WHEN brg.is_primary = 1
                    THEN CONCAT(br.adults, ' / ', br.babies, ' / ', br.children_qty)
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
                    WHERE sb.RentalRoomId1 = br.id
                      AND sb.Edit = 0
                      AND sb.Status = 1
                      AND sb.ServiceId <> 'RM'
                )
                ELSE NULL
            END AS AmountServices,
            CASE WHEN brg.is_primary = 1 THEN (
                SELECT GROUP_CONCAT(sr.code ORDER BY sr.sort_order, sr.code SEPARATOR ', ')
                FROM booking_room_special_requests AS brsr
                INNER JOIN special_requests AS sr ON sr.id = brsr.special_request_id
                WHERE brsr.booking_room_id = br.id
            ) ELSE NULL END AS Special,
SQL,
                    <<<'SQL'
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
            MIN(node_arrival) AS chain_arrival_date,
            SUBSTRING_INDEX(
                GROUP_CONCAT(
                    IF(node_arrival_time IS NOT NULL, TIME_FORMAT(node_arrival_time, '%H:%i'), NULL)
                    ORDER BY depth DESC SEPARATOR ','
                ),
                ',',
                1
            ) AS chain_arrival_time,
            SUM(node_nights) AS chain_total_nights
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
                IF(br.departure_time IS NULL, '', CONCAT(' - ', TIME_FORMAT(br.departure_time, '%H:%i')))
            ) AS DepartureDate,
            CASE WHEN brg.is_primary = 1 THEN br.extra_bed_qty ELSE NULL END AS ExtraBed,
            CASE
                WHEN brg.is_primary = 1 AND COALESCE(p_show_room_rate, 1) = 1
                    THEN br.extra_bed_rate
                ELSE NULL
            END AS ExtraBedRate,
            CASE WHEN brg.is_primary = 1 THEN COALESCE(ca.chain_total_nights, br.ActutalNumOfDays) ELSE NULL END AS RoomNight,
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
                NULLIF((
                    SELECT GROUP_CONCAT(sr.code ORDER BY sr.sort_order, sr.code SEPARATOR ', ')
                    FROM booking_room_special_requests AS brsr
                    INNER JOIN special_requests AS sr ON sr.id = brsr.special_request_id
                    WHERE brsr.booking_room_id = br.id
                      AND sr.code <> 'BF'
                ), ''),
                IF(COALESCE(brg.breakfast, br.breakfast, 0) = 1, 'BF', NULL)
            ), '') ELSE NULL END AS Special,
SQL,
                ],
                [
                    "        LEFT JOIN companies AS c ON c.id = b.company_id\n        LEFT JOIN registration_statuses AS rs ON rs.booking_status_id = b.registration_status_id\n        WHERE br.deleted_at IS NULL\n          AND br.status IN (0, 1, 2)",
                    "        LEFT JOIN companies AS c ON c.id = b.company_id\n        LEFT JOIN registration_statuses AS rs ON rs.booking_status_id = b.registration_status_id\n        LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings hs0)\n        LEFT JOIN chain_agg AS ca ON ca.leaf_id = br.id\n        WHERE br.deleted_at IS NULL\n          AND br.status IN (0, 1, 2)",
                ],
                [
                    <<<'SQL'
        SELECT
            DATE_FORMAT(br.departure_date, '%d-%m-%Y') AS DepartureDateGroup,
            CONCAT(b.id, ' - ', b.booking_name) AS Booking,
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
                DATE_FORMAT(br.arrival_date, '%d/%m/%Y'),
                IF(br.arrival_time IS NULL, '', CONCAT(' - ', TIME_FORMAT(br.arrival_time, '%H:%i')))
            ) AS ArrivalDate,
            CONCAT(
                DATE_FORMAT(br.departure_date, '%d/%m/%Y'),
                IF(br.departure_time IS NULL, '', CONCAT(' - ', TIME_FORMAT(br.departure_time, '%H:%i')))
            ) AS DepartureDate,
            NULL AS ExtraBed,
            NULL AS ExtraBedRate,
            NULL AS RoomNight,
            NULL AS Adult,
            NULL AS Infant,
            NULL AS Child,
            NULL AS AdultInfantChild,
            NULL AS Rate,
            NULL AS AmountServices,
            NULL AS Special,
SQL,
                    <<<'SQL'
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
                IF(br.departure_time IS NULL, '', CONCAT(' - ', TIME_FORMAT(br.departure_time, '%H:%i')))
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
SQL,
                ],
                [
                    "        LEFT JOIN companies AS c ON c.id = b.company_id\n        LEFT JOIN registration_statuses AS rs ON rs.booking_status_id = b.registration_status_id\n        WHERE COALESCE(p_show_main_guest, 1) = 0",
                    "        LEFT JOIN companies AS c ON c.id = b.company_id\n        LEFT JOIN registration_statuses AS rs ON rs.booking_status_id = b.registration_status_id\n        LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings hs0)\n        LEFT JOIN chain_agg AS ca ON ca.leaf_id = br.id\n        WHERE COALESCE(p_show_main_guest, 1) = 0",
                ],
            ],
            'rpt_inhouse_rooms' => [
                [
                    <<<'SQL'
    result AS (
        SELECT e.stay_date AS StayDateGroup,
               CONCAT(e.booking_id, ' - ', e.booking_name) AS Booking,
               e.booking_id AS BookingId, e.booking_id AS RegisterId, e.id AS RentalRoomId,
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
               CASE WHEN g.is_primary = 1 THEN e.adults ELSE NULL END AS Adult,
               CASE WHEN g.is_primary = 1 THEN e.babies ELSE NULL END AS Infant,
               CASE WHEN g.is_primary = 1 THEN e.children_qty ELSE NULL END AS Child,
               CASE WHEN g.is_primary = 1 THEN CONCAT(e.adults, ' / ', e.babies, ' / ', e.children_qty) ELSE NULL END AS AdultChild,
               CASE WHEN g.is_primary = 1 AND p_show_room_rate = 1 THEN e.night_rate ELSE NULL END AS Rate,
               CASE WHEN p_show_detail = 1 THEN e.no_show_late ELSE NULL END AS NoShowLate,
               CASE WHEN g.is_primary = 1 THEN e.special_requests ELSE NULL END AS Special,
               COALESCE(e.room_note, e.booking_note) AS Note, e.company_id AS CompanyId,
               e.company_name AS Company, e.registration_status_name AS BookingStatusName,
               g.is_primary AS IsMainGuest, e.room_type_code AS SummaryRoomTypeCode,
               e.room_order AS RoomOrder
        FROM eligible e
        INNER JOIN booking_room_guests g ON g.booking_room_id = e.id AND g.status IN (0, 1, 2, 4, 100)
        INNER JOIN guests gu ON gu.id = g.guest_id
        WHERE (COALESCE(p_show_main_guest, 1) = 0 OR g.is_primary = 1)

        UNION ALL

        SELECT e.stay_date, CONCAT(e.booking_id, ' - ', e.booking_name), e.booking_id, e.booking_id, e.id,
               NULL, NULL, NULL, NULL, TRIM(CONCAT_WS(' ', NULLIF(ch.title, ''), ch.full_name)),
               CONCAT(DATE_FORMAT(e.arrival_date, '%d/%m/%Y'), IF(e.arrival_time IS NULL, '', CONCAT(' - ', TIME_FORMAT(e.arrival_time, '%H:%i')))),
               CONCAT(DATE_FORMAT(e.departure_date, '%d/%m/%Y'), IF(e.departure_time IS NULL, '', CONCAT(' - ', TIME_FORMAT(e.departure_time, '%H:%i')))),
               NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL,
               e.company_id, e.company_name, NULL, -1, e.room_type_code, e.room_order
        FROM eligible e
        INNER JOIN booking_room_children brc ON brc.booking_room_id = e.id AND brc.status IN (0, 1, 2, 4, 100)
        INNER JOIN booking_children ch ON ch.id = brc.booking_child_id
        WHERE COALESCE(p_show_main_guest, 1) = 0
    ),
SQL,
                    <<<'SQL'
    result AS (
        SELECT DATE_FORMAT(e.stay_date, '%d/%m/%Y') AS StayDateGroup,
               CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), e.booking_id, ' - ', e.booking_name) AS Booking,
               CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), e.booking_id) AS BookingCode,
               e.booking_id AS BookingId, e.booking_id AS RegisterId, e.id AS RentalRoomId,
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
               CASE WHEN g.is_primary = 1 THEN e.adults ELSE NULL END AS Adult,
               CASE WHEN g.is_primary = 1 THEN e.babies ELSE NULL END AS Infant,
               CASE WHEN g.is_primary = 1 THEN e.children_qty ELSE NULL END AS Child,
               CASE WHEN g.is_primary = 1 THEN CONCAT(e.adults, ' / ', e.babies, ' / ', e.children_qty) ELSE NULL END AS AdultChild,
               CASE WHEN g.is_primary = 1 AND p_show_room_rate = 1 THEN e.night_rate ELSE NULL END AS Rate,
               CASE WHEN p_show_detail = 1 THEN e.no_show_late ELSE NULL END AS NoShowLate,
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
               COALESCE(e.room_note, e.booking_note) AS Note, COALESCE(e.company_id, 0) AS CompanyId,
               e.company_name AS Company, e.registration_status_name AS BookingStatusName,
               g.is_primary AS IsMainGuest, e.room_type_code AS SummaryRoomTypeCode,
               e.room_order AS RoomOrder, e.stay_date AS StayDateSort
        FROM eligible e
        INNER JOIN booking_room_guests g ON g.booking_room_id = e.id AND g.status IN (0, 1, 2, 4, 100)
        INNER JOIN guests gu ON gu.id = g.guest_id
        LEFT JOIN hotel_settings hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings hs0)
        WHERE (COALESCE(p_show_main_guest, 1) = 0 OR g.is_primary = 1)

        UNION ALL

        SELECT DATE_FORMAT(e.stay_date, '%d/%m/%Y'),
               CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), e.booking_id, ' - ', e.booking_name),
               CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), e.booking_id),
               e.booking_id, e.booking_id, e.id,
               NULL, NULL, NULL, NULL, TRIM(CONCAT_WS(' ', NULLIF(ch.title, ''), ch.full_name)),
               CONCAT(DATE_FORMAT(e.arrival_date, '%d/%m/%Y'), IF(e.arrival_time IS NULL, '', CONCAT(' - ', TIME_FORMAT(e.arrival_time, '%H:%i')))),
               CONCAT(DATE_FORMAT(e.departure_date, '%d/%m/%Y'), IF(e.departure_time IS NULL, '', CONCAT(' - ', TIME_FORMAT(e.departure_time, '%H:%i')))),
               NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL,
               COALESCE(e.company_id, 0), e.company_name, NULL, -1, e.room_type_code, e.room_order, e.stay_date
        FROM eligible e
        INNER JOIN booking_room_children brc ON brc.booking_room_id = e.id AND brc.status IN (0, 1, 2, 4, 100)
        INNER JOIN booking_children ch ON ch.id = brc.booking_child_id
        LEFT JOIN hotel_settings hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings hs0)
        WHERE COALESCE(p_show_main_guest, 1) = 0
    ),
SQL,
                ],
                [
                    "    ORDER BY result.RoomOrder, result.RentalRoomId, result.IsMainGuest DESC, result.GuestName;",
                    "    ORDER BY result.StayDateSort, result.CompanyId, result.BookingId, result.RoomOrder, result.RentalRoomId, result.IsMainGuest DESC, result.GuestName;",
                ],
            ],
            'rpt_checked_in_guests' => [
                [
                    <<<'SQL'
                SELECT
                    b.id AS BookingId,
                    br.id AS RentalRoomId,
                    brg.guest_id AS CustomerId,
                    b.booking_name AS BookingName,
                    COALESCE(br.room_number, '') AS Room,
                    rc.code AS RoomTypeCode,
                    TRIM(CONCAT_WS(' ', NULLIF(g.title, ''), g.full_name)) AS GuestName,
                    g.title AS Title,
                    COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date) AS ArrivalDateRaw,
                    DATE_FORMAT(COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date), '%d/%m/%Y') AS ActualArrivalDate,
                    DATE_FORMAT(br.departure_date, '%d/%m/%Y') AS DepartureDate,
                    br.ActutalNumOfDays AS RoomNight,
                    COALESCE(g.nationality_code, '') AS Nationality,
                    CASE WHEN COALESCE(p_show_note, 1) = 1 THEN COALESCE(br.note, b.note, '') ELSE '' END AS Note,
                    br.status AS Status,
                    br.CheckoutDate,
                    brg.is_primary AS IsMainGuest,
                    r.orders AS RoomOrder
                FROM booking_rooms br
                INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL
                INNER JOIN booking_room_guests brg ON brg.booking_room_id = br.id AND brg.status IN (0, 1, 2, 5, 100, 101, 102)
                INNER JOIN guests g ON g.id = brg.guest_id
                INNER JOIN room_classes rc ON rc.id = br.room_class_id
                LEFT JOIN rooms r ON r.room_number = br.room_number
SQL,
                    <<<'SQL'
                SELECT
                    CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), b.id) AS BookingCode,
                    b.id AS BookingId,
                    b.company_id AS CompanyId,
                    br.id AS RentalRoomId,
                    brg.guest_id AS CustomerId,
                    b.booking_name AS BookingName,
                    COALESCE(br.room_number, '') AS Room,
                    rc.code AS RoomTypeCode,
                    TRIM(CONCAT_WS(' ', NULLIF(g.title, ''), g.full_name)) AS GuestName,
                    g.title AS Title,
                    COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date) AS ArrivalDateRaw,
                    DATE_FORMAT(COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date), '%d/%m/%Y') AS ActualArrivalDate,
                    DATE_FORMAT(br.departure_date, '%d/%m/%Y') AS DepartureDate,
                    br.ActutalNumOfDays AS RoomNight,
                    COALESCE(g.nationality_code, '') AS Nationality,
                    CASE WHEN COALESCE(p_show_note, 1) = 1 THEN COALESCE(NULLIF(b.note, ''), br.note, '') ELSE '' END AS Note,
                    br.status AS Status,
                    br.CheckoutDate,
                    brg.is_primary AS IsMainGuest,
                    r.orders AS RoomOrder
                FROM booking_rooms br
                INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL
                INNER JOIN booking_room_guests brg ON brg.booking_room_id = br.id AND brg.status IN (0, 1, 2, 5, 100, 101, 102)
                INNER JOIN guests g ON g.id = brg.guest_id
                INNER JOIN room_classes rc ON rc.id = br.room_class_id
                LEFT JOIN rooms r ON r.room_number = br.room_number
                LEFT JOIN hotel_settings hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings hs0)
SQL,
                ],
                [
                    "        WHERE ranked.row_num = 1\n          AND ranked.ArrivalDateRaw BETWEEN p_from_date AND p_to_date",
                    "        WHERE ranked.row_num = 1\n          AND (p_company_id IS NULL OR p_company_id = 0 OR ranked.CompanyId = p_company_id)\n          AND (p_booking_id IS NULL OR p_booking_id = 0 OR ranked.BookingId = p_booking_id)\n          AND ranked.ArrivalDateRaw BETWEEN p_from_date AND p_to_date",
                ],
            ],
            'rpt_due_in_rooms' => [
                [
                    "        DATE_FORMAT(br.arrival_date, '%d/%m/%Y') AS ArrivalDateGroup,\n        b.id AS BookingId, b.id AS RegisterId, br.id AS RentalRoomId,",
                    "        DATE_FORMAT(br.arrival_date, '%d/%m/%Y') AS ArrivalDateGroup,\n        CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), b.id) AS BookingCode,\n        b.id AS BookingId, b.id AS RegisterId, br.id AS RentalRoomId,",
                ],
                [
                    "    LEFT JOIN companies c ON c.id = b.company_id\n    LEFT JOIN registration_statuses rs ON rs.booking_status_id = b.registration_status_id",
                    "    LEFT JOIN companies c ON c.id = b.company_id\n    LEFT JOIN hotel_settings hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings hs0)\n    LEFT JOIN registration_statuses rs ON rs.booking_status_id = b.registration_status_id",
                ],
            ],
            'rpt_inhouse_guests' => [
                [
                    <<<'SQL'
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
SQL,
                    <<<'SQL'
            DATE_FORMAT(erd.stay_date, '%d/%m/%Y') AS StayDateGroup,
            CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), b.id) AS BookingId,
            br.id AS RentalRoomId,
            brg.guest_id AS CustomerId,
            br.room_number AS Room,
            COALESCE(NULLIF(rf.name, ''), '---') AS RoomKind,
            COALESCE(NULLIF(rc.code, ''), '---') AS RoomType,
            b.booking_name AS BookingName,
            TRIM(CONCAT_WS(' ', NULLIF(g.title, ''), g.full_name)) AS Guest,
            DATE_FORMAT(COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date), '%d/%m/%Y') AS ArrivalDate,
            DATE_FORMAT(br.departure_date, '%d/%m/%Y') AS DepartureDate,
SQL,
                ],
                [
                    "           AND NOT (COALESCE(brg.status, 1) = 2 AND brg.actual_checkout_date IS NOT NULL AND DATE(brg.actual_checkout_date) < erd.stay_date)",
                    "           AND NOT (COALESCE(brg.status, 1) = 2 AND brg.actual_checkout_date IS NOT NULL AND (\n               DATE(brg.actual_checkout_date) < erd.stay_date\n               OR (DATE(brg.actual_checkout_date) = erd.stay_date AND DATE(brg.actual_checkout_date) < DATE(COALESCE(br.CheckoutDate, br.departure_date)))\n           ))",
                ],
            ],
            'rpt_returning_guests' => [
                [
                    "        WHERE ((b.arrival_date BETWEEN p_from_date AND p_to_date) OR (b.departure_date BETWEEN p_from_date AND p_to_date) OR (p_from_date < b.arrival_date AND p_to_date > b.departure_date))",
                    "        WHERE ((b.arrival_date BETWEEN p_from_date AND p_to_date) OR (b.departure_date BETWEEN p_from_date AND p_to_date) OR (b.arrival_date <= p_to_date AND b.departure_date >= p_from_date))",
                ],
                [
                    "        DATE_FORMAT(fr.arrival_date, '%d-%m-%Y') AS ArrivalDate,\n        DATE_FORMAT(fr.departure_date, '%d-%m-%Y') AS DepartureDate,",
                    "        DATE_FORMAT(fr.arrival_date, '%d/%m/%Y') AS ArrivalDate,\n        DATE_FORMAT(fr.departure_date, '%d/%m/%Y') AS DepartureDate,",
                ],
            ],
        ];
    }
};
