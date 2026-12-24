<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Fix RoomNight, effective arrival date, checkout date, and move-room chain resolution
 * across the 4 stay-list report stored procedures:
 *  - rpt_arriving_rooms
 *  - rpt_due_in_rooms
 *  - rpt_departing_rooms
 *  - rpt_due_out_rooms
 *
 * Root causes resolved:
 *  1. Zero-date & NULL-safe arrival / checkout date expressions using `YEAR(col) > 0`
 *     (MySQL 8.0 STRICT_TRANS_TABLES,NO_ZERO_DATE safe — no `'0000-00-00'` literals).
 *  2. Cycle-safe recursive `chain_walk` (`visited` guard, `depth < 20`, non-empty
 *     `prev.move_room` check) preserving direct `prev.move_room = cw.node_id` join.
 *  3. Replace `GROUP_CONCAT` + `CAST(... AS DATE)` in `chain_agg` with native
 *     `ROW_NUMBER()` ranking (`chain_ranked` + `chain_agg`), eliminating string-cast
 *     NULLs, `group_concat_max_len` truncation, and `ONLY_FULL_GROUP_BY` hazards.
 *  4. Compute `RoomNight` consistently for linked moved rooms, partial moves
 *     (`actual_arrival_date < arrival_date` with `move_room IS NULL`), and rows with
 *     `ActutalNumOfDays IS NULL`, while preserving exact `br.ActutalNumOfDays` for
 *     unmoved normal / Day-Use / Late Check-in stays.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        $this->recreateProcedure('rpt_arriving_rooms', $this->arrivingRoomsProcedureSql(false));
        $this->recreateProcedure('rpt_due_in_rooms', $this->dueInRoomsProcedureSql(false));
        $this->recreateProcedure('rpt_departing_rooms', $this->departingRoomsProcedureSql(false));
        $this->recreateProcedure('rpt_due_out_rooms', $this->dueOutRoomsProcedureSql(false));
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        $this->recreateProcedure('rpt_arriving_rooms', $this->arrivingRoomsProcedureSql(true));
        $this->recreateProcedure('rpt_due_in_rooms', $this->dueInRoomsProcedureSql(true));
        $this->recreateProcedure('rpt_departing_rooms', $this->departingRoomsProcedureSql(true));
        $this->recreateProcedure('rpt_due_out_rooms', $this->dueOutRoomsProcedureSql(true));
    }

    private function recreateProcedure(string $name, string $sql): void
    {
        DB::unprepared("DROP PROCEDURE IF EXISTS `{$name}`");
        DB::unprepared($sql);
    }

    private function safeArrivalExpr(string $alias): string
    {
        return <<<SQL
CASE
                WHEN {$alias}.actual_arrival_date IS NOT NULL AND YEAR({$alias}.actual_arrival_date) > 0 AND MONTH({$alias}.actual_arrival_date) > 0 AND DAY({$alias}.actual_arrival_date) > 0
                 AND {$alias}.arrival_date IS NOT NULL AND YEAR({$alias}.arrival_date) > 0 AND MONTH({$alias}.arrival_date) > 0 AND DAY({$alias}.arrival_date) > 0
                    THEN LEAST(DATE({$alias}.arrival_date), DATE({$alias}.actual_arrival_date))
                WHEN {$alias}.arrival_date IS NOT NULL AND YEAR({$alias}.arrival_date) > 0 AND MONTH({$alias}.arrival_date) > 0 AND DAY({$alias}.arrival_date) > 0
                    THEN DATE({$alias}.arrival_date)
                WHEN {$alias}.actual_arrival_date IS NOT NULL AND YEAR({$alias}.actual_arrival_date) > 0 AND MONTH({$alias}.actual_arrival_date) > 0 AND DAY({$alias}.actual_arrival_date) > 0
                    THEN DATE({$alias}.actual_arrival_date)
                ELSE NULL
            END
SQL;
    }

    private function effectiveArrivalExpr(bool $legacy = false, bool $legacyUsesLeast = true): string
    {
        if ($legacy) {
            return $legacyUsesLeast
                ? 'COALESCE(ca.chain_arrival_date, LEAST(DATE(br.arrival_date), DATE(COALESCE(br.actual_arrival_date, br.arrival_date))))'
                : 'COALESCE(ca.chain_arrival_date, br.arrival_date)';
        }

        $safeBr = $this->safeArrivalExpr('br');

        return <<<SQL
COALESCE(
                ca.chain_arrival_date,
                {$safeBr}
            )
SQL;
    }

    private function checkoutDateExpr(string $alias = 'br', bool $legacy = false): string
    {
        if ($legacy) {
            return "DATE(COALESCE({$alias}.CheckoutDate, DATE_ADD({$alias}.arrival_date, INTERVAL COALESCE({$alias}.ActutalNumOfDays, 0) DAY), {$alias}.departure_date))";
        }

        return <<<SQL
DATE(COALESCE(
                CASE WHEN {$alias}.CheckoutDate IS NOT NULL AND YEAR({$alias}.CheckoutDate) > 0 AND MONTH({$alias}.CheckoutDate) > 0 AND DAY({$alias}.CheckoutDate) > 0 THEN {$alias}.CheckoutDate ELSE NULL END,
                CASE WHEN {$alias}.arrival_date IS NOT NULL AND YEAR({$alias}.arrival_date) > 0 AND MONTH({$alias}.arrival_date) > 0 AND DAY({$alias}.arrival_date) > 0 AND {$alias}.ActutalNumOfDays IS NOT NULL THEN DATE_ADD({$alias}.arrival_date, INTERVAL {$alias}.ActutalNumOfDays DAY) ELSE NULL END,
                CASE WHEN {$alias}.departure_date IS NOT NULL AND YEAR({$alias}.departure_date) > 0 AND MONTH({$alias}.departure_date) > 0 AND DAY({$alias}.departure_date) > 0 THEN {$alias}.departure_date ELSE NULL END
            ))
SQL;
    }

    private function roomNightExpr(string $co, string $effArr, bool $legacy = false): string
    {
        if ($legacy) {
            return <<<SQL
CASE
                        WHEN ca.root_id IS NOT NULL AND ca.root_id <> br.id
                            THEN GREATEST(0, DATEDIFF({$co}, ca.chain_arrival_date))
                        ELSE br.ActutalNumOfDays
                    END
SQL;
        }

        return <<<SQL
CASE
                        WHEN (ca.root_id IS NOT NULL AND ca.root_id <> br.id)
                          OR (
                              br.actual_arrival_date IS NOT NULL AND YEAR(br.actual_arrival_date) > 0
                              AND br.arrival_date IS NOT NULL AND YEAR(br.arrival_date) > 0
                              AND DATE(br.actual_arrival_date) < DATE(br.arrival_date)
                          )
                          OR br.ActutalNumOfDays IS NULL
                            THEN COALESCE(GREATEST(0, DATEDIFF({$co}, {$effArr})), COALESCE(br.ActutalNumOfDays, 0))
                        ELSE br.ActutalNumOfDays
                    END
SQL;
    }

    private function chainCteSql(bool $legacy = false): string
    {
        if ($legacy) {
            return <<<'SQL'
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
SQL;
        }

        $safeBr0 = $this->safeArrivalExpr('br0');
        $safePrev = $this->safeArrivalExpr('prev');

        return <<<SQL
    WITH RECURSIVE chain_walk AS (
        SELECT
            br0.id AS leaf_id,
            br0.id AS node_id,
            {$safeBr0} AS node_arrival,
            br0.arrival_time AS node_arrival_time,
            0 AS depth,
            CAST(CONCAT(',', CAST(br0.id AS CHAR(60)), ',') AS CHAR(2000)) AS visited
        FROM booking_rooms AS br0
        WHERE br0.deleted_at IS NULL
          AND br0.status IN (0, 1, 2)
        UNION ALL
        SELECT
            cw.leaf_id,
            prev.id AS node_id,
            {$safePrev} AS node_arrival,
            prev.arrival_time AS node_arrival_time,
            cw.depth + 1,
            CAST(CONCAT(cw.visited, CAST(prev.id AS CHAR(60)), ',') AS CHAR(2000))
        FROM chain_walk AS cw
        INNER JOIN booking_rooms AS prev
            ON prev.move_room = cw.node_id
           AND prev.move_room IS NOT NULL
           AND prev.move_room <> ''
           AND prev.id <> cw.node_id
           AND prev.deleted_at IS NULL
           AND LOCATE(CAST(CONCAT(',', CAST(prev.id AS CHAR(60)), ',') AS CHAR(64)), cw.visited) = 0
        WHERE cw.depth < 20
    ),
    chain_ranked AS (
        SELECT
            cw.leaf_id,
            cw.node_id,
            cw.node_arrival,
            cw.node_arrival_time,
            cw.depth,
            ROW_NUMBER() OVER (
                PARTITION BY cw.leaf_id
                ORDER BY cw.depth DESC, (cw.node_arrival IS NULL) ASC, cw.node_arrival ASC, cw.node_id ASC
            ) AS root_rn,
            ROW_NUMBER() OVER (
                PARTITION BY cw.leaf_id
                ORDER BY (cw.node_arrival IS NULL) ASC, cw.depth DESC, cw.node_arrival ASC, cw.node_id ASC
            ) AS arrival_date_rn,
            ROW_NUMBER() OVER (
                PARTITION BY cw.leaf_id
                ORDER BY (cw.node_arrival_time IS NULL) ASC, cw.depth DESC, (cw.node_arrival IS NULL) ASC, cw.node_arrival ASC, cw.node_id ASC
            ) AS arrival_time_rn
        FROM chain_walk AS cw
    ),
    chain_agg AS (
        SELECT
            cr.leaf_id,
            MAX(CASE WHEN cr.arrival_date_rn = 1 THEN cr.node_arrival END) AS chain_arrival_date,
            MAX(CASE WHEN cr.arrival_time_rn = 1 THEN TIME_FORMAT(cr.node_arrival_time, '%H:%i') END) AS chain_arrival_time,
            MAX(CASE WHEN cr.root_rn = 1 THEN cr.node_id END) AS root_id,
            GROUP_CONCAT(DISTINCT cr.node_id SEPARATOR ',') AS chain_room_ids
        FROM chain_ranked AS cr
        GROUP BY cr.leaf_id
    )
SQL;
    }

    private function arrivingRoomsProcedureSql(bool $legacy = false): string
    {
        $chainCte = $this->chainCteSql($legacy);
        $effArr = $this->effectiveArrivalExpr($legacy, true);
        $co = $this->checkoutDateExpr('br', $legacy);
        $roomNight = $this->roomNightExpr($co, $effArr, $legacy);
        $chainIds = $legacy ? 'COALESCE(ca.chain_room_ids, CAST(br.id AS CHAR))' : 'COALESCE(ca.chain_room_ids, br.id)';

        return <<<SQL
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
{$chainCte},
    ranked_guests AS (
        SELECT
            brg.*,
            ROW_NUMBER() OVER (
                PARTITION BY brg.booking_room_id
                ORDER BY brg.is_primary DESC,
                         CASE brg.status WHEN 1 THEN 0 WHEN 0 THEN 1 WHEN 2 THEN 2 ELSE 3 END,
                         brg.id ASC
            ) AS guest_rank
        FROM booking_room_guests AS brg
        WHERE brg.status IN (0, 1, 2)
    )
    SELECT result.*
    FROM (
        SELECT
            DATE_FORMAT({$effArr}, '%d/%m/%Y') AS ArrivalDateGroup,
            CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), b.id, ' - ', b.booking_name) AS Booking,
            CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), b.id) AS BookingCode,
            b.id AS BookingId,
            b.id AS RegisterId,
            br.id AS RentalRoomId,
            CASE WHEN brg.guest_rank = 1 THEN COALESCE(original.room_number, br.room_number, '') ELSE NULL END AS Room,
            CASE WHEN brg.guest_rank = 1 THEN COALESCE(original_class.code, rc.code) ELSE NULL END AS RoomTypeCode,
            CASE WHEN brg.guest_rank = 1 THEN COALESCE(original_class.name, rc.name) ELSE NULL END AS RoomType,
            CASE WHEN brg.guest_rank = 1 THEN orc.name ELSE NULL END AS RoomTypeOriginal,
            TRIM(CONCAT_WS(' ', NULLIF(g.title, ''), g.full_name)) AS GuestName,
            CONCAT(
                DATE_FORMAT({$effArr}, '%d/%m/%Y'),
                IF(COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i')) IS NULL, '', CONCAT(' - ', COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i'))))
            ) AS ArrivalDate,
            CONCAT(
                DATE_FORMAT({$co}, '%d/%m/%Y'),
                IF(CASE WHEN br.status = 2 THEN COALESCE(br.CheckoutTime, br.departure_time) ELSE COALESCE(br.departure_time, br.CheckoutTime) END IS NULL, '', CONCAT(' - ', TIME_FORMAT(CASE WHEN br.status = 2 THEN COALESCE(br.CheckoutTime, br.departure_time) ELSE COALESCE(br.departure_time, br.CheckoutTime) END, '%H:%i')))
            ) AS DepartureDate,
            CASE WHEN brg.guest_rank = 1 THEN br.extra_bed_qty ELSE NULL END AS ExtraBed,
            CASE
                WHEN brg.guest_rank = 1 THEN
                    {$roomNight}
                ELSE NULL
            END AS RoomNight,
            CASE
                WHEN brg.guest_rank = 1 THEN
                    CASE WHEN original.id IS NOT NULL THEN COALESCE(original.adults, 0) ELSE COALESCE(br.adults, 0) END
                ELSE NULL
            END AS Adult,
            CASE
                WHEN brg.guest_rank = 1 THEN
                    CASE
                        WHEN original.id IS NOT NULL THEN COALESCE(original.children_qty, 0) + COALESCE(original.babies, 0)
                        ELSE COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0)
                    END
                ELSE NULL
            END AS Child,
            CASE
                WHEN brg.guest_rank = 1 THEN CONCAT(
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
                WHEN brg.guest_rank = 1 AND COALESCE(p_show_room_rate, 1) = 1 THEN
                    CASE WHEN original.id IS NOT NULL THEN original.rate ELSE br.rate END
                ELSE NULL
            END AS Rate,
            CASE WHEN brg.guest_rank = 1 THEN NULLIF(CONCAT_WS(', ',
                IF(COALESCE(original.breakfast, br.breakfast, brg.breakfast, 0) = 1, 'BF', NULL),
                NULLIF((
                    SELECT GROUP_CONCAT(DISTINCT sr.code ORDER BY sr.sort_order, sr.code SEPARATOR ', ')
                    FROM booking_room_special_requests AS brsr
                    INNER JOIN special_requests AS sr ON sr.id = brsr.special_request_id
                    WHERE FIND_IN_SET(brsr.booking_room_id, {$chainIds}) > 0
                      AND (sr.code <> 'BF' OR COALESCE(original.breakfast, br.breakfast, brg.breakfast, 0) <> 1)
                ), '')
            ), '') ELSE NULL END AS Special,
            b.company_id AS CompanyId,
            c.name AS Company,
            COALESCE(NULLIF(TRIM(br.note), ''), b.note, '') AS Note,
            IF(brg.guest_rank = 1, 1, 0) AS IsMainGuest,
            g.guest_type AS GuestType,
            b.booking_name AS BookingName,
            COALESCE(original.breakfast, brg.breakfast, br.breakfast) AS Breakfast,
            g.phone AS Phone,
            CASE g.gender WHEN 1 THEN 'Nam' WHEN 2 THEN 'Nữ' ELSE 'Khác' END AS Gender,
            r.orders AS RoomOrder,
            COALESCE(rs.vietnamese, rs.name) AS BookingStatusName,
            b.special_requests AS SpecialDangKy
        FROM booking_rooms AS br
        INNER JOIN bookings AS b ON b.id = br.booking_id AND b.deleted_at IS NULL
        INNER JOIN ranked_guests AS brg ON brg.booking_room_id = br.id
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
          AND {$effArr} BETWEEN p_from_date AND p_to_date
          AND (COALESCE(p_show_main_guest, 1) = 0 OR brg.guest_rank = 1)
          AND (p_area IS NULL OR p_area = '' OR r.area = p_area)
          AND (p_company_id IS NULL OR b.company_id = p_company_id)
          AND (p_booking_id IS NULL OR b.id = p_booking_id)
          AND (p_room_class_id IS NULL OR COALESCE(original.room_class_id, br.room_class_id) = p_room_class_id)
          AND (p_registration_status_id IS NULL OR b.registration_status_id = p_registration_status_id)

        UNION ALL

        SELECT
            DATE_FORMAT({$effArr}, '%d/%m/%Y') AS ArrivalDateGroup,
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
                DATE_FORMAT({$effArr}, '%d/%m/%Y'),
                IF(COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i')) IS NULL, '', CONCAT(' - ', COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i'))))
            ) AS ArrivalDate,
            CONCAT(
                DATE_FORMAT({$co}, '%d/%m/%Y'),
                IF(CASE WHEN br.status = 2 THEN COALESCE(br.CheckoutTime, br.departure_time) ELSE COALESCE(br.departure_time, br.CheckoutTime) END IS NULL, '', CONCAT(' - ', TIME_FORMAT(CASE WHEN br.status = 2 THEN COALESCE(br.CheckoutTime, br.departure_time) ELSE COALESCE(br.departure_time, br.CheckoutTime) END, '%H:%i')))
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
            CASE bc.gender WHEN 1 THEN 'Nam' WHEN 2 THEN 'Nữ' ELSE 'Khác' END AS Gender,
            r.orders AS RoomOrder,
            NULL AS BookingStatusName,
            b.special_requests AS SpecialDangKy
        FROM booking_rooms AS br
        INNER JOIN bookings AS b ON b.id = br.booking_id AND b.deleted_at IS NULL
        LEFT JOIN chain_agg AS ca ON ca.leaf_id = br.id
        LEFT JOIN booking_rooms AS original ON original.id = ca.root_id
        INNER JOIN booking_children AS bc
            ON (
                (FIND_IN_SET(bc.booking_room_id, {$chainIds}) > 0 AND bc.child_status IN (0, 1, 2))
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
          AND {$effArr} BETWEEN p_from_date AND p_to_date
          AND (p_area IS NULL OR p_area = '' OR r.area = p_area)
          AND (p_company_id IS NULL OR b.company_id = p_company_id)
          AND (p_booking_id IS NULL OR b.id = p_booking_id)
          AND (p_room_class_id IS NULL OR COALESCE(original.room_class_id, br.room_class_id) = p_room_class_id)
          AND (p_registration_status_id IS NULL OR b.registration_status_id = p_registration_status_id)
    ) AS result
    ORDER BY result.RoomOrder, result.RentalRoomId, result.IsMainGuest DESC, result.GuestName;
END
SQL;
    }

    private function dueInRoomsProcedureSql(bool $legacy = false): string
    {
        $chainCte = $this->chainCteSql($legacy);
        $effArr = $this->effectiveArrivalExpr($legacy, true);
        $co = $this->checkoutDateExpr('br', $legacy);
        $roomNight = $this->roomNightExpr($co, $effArr, $legacy);
        $chainIds = $legacy ? 'COALESCE(ca.chain_room_ids, CAST(br.id AS CHAR))' : 'COALESCE(ca.chain_room_ids, br.id)';

        return <<<SQL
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
{$chainCte}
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
            {$effArr} AS ArrivalDateSort,
            DATE_FORMAT({$effArr}, '%d/%m/%Y') AS ArrivalDateGroup,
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
                DATE_FORMAT({$effArr}, '%d/%m/%Y'),
                IF(COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i')) IS NULL, '', CONCAT(' - ', COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i'))))
            ) AS ArrivalDate,
            CONCAT(
                DATE_FORMAT({$co}, '%d/%m/%Y'),
                IF(CASE WHEN br.status = 2 THEN COALESCE(br.CheckoutTime, br.departure_time) ELSE COALESCE(br.departure_time, br.CheckoutTime) END IS NULL, '', CONCAT(' - ', TIME_FORMAT(CASE WHEN br.status = 2 THEN COALESCE(br.CheckoutTime, br.departure_time) ELSE COALESCE(br.departure_time, br.CheckoutTime) END, '%H:%i')))
            ) AS DepartureDate,
            CASE
                WHEN brg.is_primary = 1 THEN
                    {$roomNight}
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
          AND {$effArr} BETWEEN p_from_date AND p_to_date
          AND (COALESCE(p_show_main_guest, 1) = 0 OR brg.is_primary = 1)
          AND (p_area IS NULL OR p_area = '' OR p_area = '0' OR r.area = p_area)
          AND (p_company_id IS NULL OR p_company_id = 0 OR b.company_id = p_company_id)
          AND (p_booking_id IS NULL OR p_booking_id = 0 OR b.id = p_booking_id)
          AND (p_room_class_id IS NULL OR p_room_class_id = 0 OR COALESCE(original.room_class_id, br.room_class_id) = p_room_class_id)
          AND (p_registration_status_id IS NULL OR p_registration_status_id = 0 OR b.registration_status_id = p_registration_status_id)

        UNION ALL

        SELECT
            {$effArr} AS ArrivalDateSort,
            DATE_FORMAT({$effArr}, '%d/%m/%Y') AS ArrivalDateGroup,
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
                DATE_FORMAT({$effArr}, '%d/%m/%Y'),
                IF(COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i')) IS NULL, '', CONCAT(' - ', COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i'))))
            ) AS ArrivalDate,
            CONCAT(
                DATE_FORMAT({$co}, '%d/%m/%Y'),
                IF(CASE WHEN br.status = 2 THEN COALESCE(br.CheckoutTime, br.departure_time) ELSE COALESCE(br.departure_time, br.CheckoutTime) END IS NULL, '', CONCAT(' - ', TIME_FORMAT(CASE WHEN br.status = 2 THEN COALESCE(br.CheckoutTime, br.departure_time) ELSE COALESCE(br.departure_time, br.CheckoutTime) END, '%H:%i')))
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
                (FIND_IN_SET(bc.booking_room_id, {$chainIds}) > 0 AND bc.child_status IN (0, 1, 2))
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
          AND {$effArr} BETWEEN p_from_date AND p_to_date
          AND (p_area IS NULL OR p_area = '' OR p_area = '0' OR r.area = p_area)
          AND (p_company_id IS NULL OR p_company_id = 0 OR b.company_id = p_company_id)
          AND (p_booking_id IS NULL OR p_booking_id = 0 OR b.id = p_booking_id)
          AND (p_room_class_id IS NULL OR p_room_class_id = 0 OR COALESCE(original.room_class_id, br.room_class_id) = p_room_class_id)
          AND (p_registration_status_id IS NULL OR p_registration_status_id = 0 OR b.registration_status_id = p_registration_status_id)
    ) AS base
    ORDER BY base.ArrivalDateSort, base.RoomOrder, base.BookingId,
        base.RentalRoomId, base.IsMainGuest DESC, base.GuestName;
END
SQL;
    }

    private function departingRoomsProcedureSql(bool $legacy = false): string
    {
        $chainCte = $this->chainCteSql($legacy);
        $effArr = $this->effectiveArrivalExpr($legacy, false);
        $co = $this->checkoutDateExpr('br', $legacy);
        $coBrG = $this->checkoutDateExpr('br_g', $legacy);
        $roomNight = $this->roomNightExpr($co, $effArr, $legacy);
        $chainIds = $legacy ? 'COALESCE(ca.chain_room_ids, CAST(br.id AS CHAR))' : 'COALESCE(ca.chain_room_ids, br.id)';

        return <<<SQL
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
{$chainCte},
    ranked_guests AS (
        SELECT
            brg.*,
            ROW_NUMBER() OVER (
                PARTITION BY brg.booking_room_id
                ORDER BY brg.is_primary DESC,
                         CASE brg.status WHEN 1 THEN 0 WHEN 0 THEN 1 WHEN 2 THEN 2 ELSE 3 END,
                         brg.id ASC
            ) AS guest_rank
        FROM booking_room_guests AS brg
        INNER JOIN booking_rooms AS br_g ON br_g.id = brg.booking_room_id AND br_g.deleted_at IS NULL
        WHERE brg.status IN (0, 1, 2)
          AND (brg.actual_checkout_date IS NULL OR DATE(brg.actual_checkout_date) >= {$coBrG})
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
            CASE WHEN brg.guest_rank = 1 THEN COALESCE(br.room_number, '') ELSE NULL END AS Room,
            CASE WHEN brg.guest_rank = 1 THEN rc.code ELSE NULL END AS RoomTypeCode,
            CASE WHEN brg.guest_rank = 1 THEN rc.name ELSE NULL END AS RoomType,
            rc.code AS SummaryRoomTypeCode,
            CASE WHEN brg.guest_rank = 1 THEN orc.name ELSE NULL END AS RoomTypeOriginal,
            TRIM(CONCAT_WS(' ', NULLIF(g.title, ''), g.full_name)) AS GuestName,
            CONCAT(
                DATE_FORMAT({$effArr}, '%d/%m/%Y'),
                IF(COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i')) IS NULL, '', CONCAT(' - ', COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i'))))
            ) AS ArrivalDate,
            CONCAT(
                DATE_FORMAT({$co}, '%d/%m/%Y'),
                IF(CASE WHEN br.status = 2 THEN COALESCE(br.CheckoutTime, br.departure_time) ELSE COALESCE(br.departure_time, br.CheckoutTime) END IS NULL, '', CONCAT(' - ', TIME_FORMAT(CASE WHEN br.status = 2 THEN COALESCE(br.CheckoutTime, br.departure_time) ELSE COALESCE(br.departure_time, br.CheckoutTime) END, '%H:%i')))
            ) AS DepartureDate,
            CASE WHEN brg.guest_rank = 1 THEN br.extra_bed_qty ELSE NULL END AS ExtraBed,
            CASE
                WHEN brg.guest_rank = 1 AND COALESCE(p_show_room_rate, 1) = 1
                    THEN br.extra_bed_rate
                ELSE NULL
            END AS ExtraBedRate,
            CASE
                WHEN brg.guest_rank = 1 THEN
                    {$roomNight}
                ELSE NULL
            END AS RoomNight,
            CASE WHEN brg.guest_rank = 1 THEN COALESCE(br.adults, 0) ELSE NULL END AS Adult,
            CASE WHEN brg.guest_rank = 1 THEN COALESCE(br.babies, 0) ELSE NULL END AS Infant,
            CASE WHEN brg.guest_rank = 1 THEN COALESCE(br.children_qty, 0) ELSE NULL END AS Child,
            CASE WHEN brg.guest_rank = 1 THEN COALESCE(br.babies, 0) + COALESCE(br.children_qty, 0) ELSE NULL END AS InfantChild,
            CASE
                WHEN brg.guest_rank = 1
                    THEN CONCAT(COALESCE(br.adults, 0), ' / ', COALESCE(br.babies, 0) + COALESCE(br.children_qty, 0))
                ELSE NULL
            END AS AdultInfantChild,
            CASE
                WHEN brg.guest_rank = 1 AND COALESCE(p_show_room_rate, 1) = 1 THEN br.rate
                ELSE NULL
            END AS Rate,
            CASE
                WHEN brg.guest_rank = 1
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
            CASE WHEN brg.guest_rank = 1 THEN NULLIF(CONCAT_WS(', ',
                IF(COALESCE(br.breakfast, original.breakfast, brg.breakfast, 0) = 1, 'BF', NULL),
                NULLIF((
                    SELECT GROUP_CONCAT(DISTINCT sr.code ORDER BY sr.sort_order, sr.code SEPARATOR ', ')
                    FROM booking_room_special_requests AS brsr
                    INNER JOIN special_requests AS sr ON sr.id = brsr.special_request_id
                    WHERE FIND_IN_SET(brsr.booking_room_id, {$chainIds}) > 0
                      AND (sr.code <> 'BF' OR COALESCE(br.breakfast, original.breakfast, brg.breakfast, 0) <> 1)
                ), '')
            ), '') ELSE NULL END AS Special,
            b.company_id AS CompanyId,
            c.name AS Company,
            COALESCE(br.note, b.note) AS Note,
            IF(brg.guest_rank = 1, 1, 0) AS IsMainGuest,
            g.guest_type AS GuestType,
            b.booking_name AS BookingName,
            COALESCE(brg.breakfast, br.breakfast) AS Breakfast,
            g.phone AS Phone,
            CASE g.gender WHEN 1 THEN 'Nam' WHEN 2 THEN 'Nữ' ELSE 'Khác' END AS Gender,
            r.orders AS RoomOrder,
            COALESCE(rs.vietnamese, rs.name) AS BookingStatusName,
            b.special_requests AS SpecialDangKy,
            CASE WHEN brg.guest_rank = 1 THEN 1 ELSE 0 END AS RoomQuantity
        FROM booking_rooms AS br
        INNER JOIN bookings AS b ON b.id = br.booking_id AND b.deleted_at IS NULL
        INNER JOIN ranked_guests AS brg ON brg.booking_room_id = br.id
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
          AND (COALESCE(p_show_main_guest, 1) = 0 OR brg.guest_rank = 1)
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
                DATE_FORMAT({$effArr}, '%d/%m/%Y'),
                IF(COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i')) IS NULL, '', CONCAT(' - ', COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i'))))
            ) AS ArrivalDate,
            CONCAT(
                DATE_FORMAT({$co}, '%d/%m/%Y'),
                IF(CASE WHEN br.status = 2 THEN COALESCE(br.CheckoutTime, br.departure_time) ELSE COALESCE(br.departure_time, br.CheckoutTime) END IS NULL, '', CONCAT(' - ', TIME_FORMAT(CASE WHEN br.status = 2 THEN COALESCE(br.CheckoutTime, br.departure_time) ELSE COALESCE(br.departure_time, br.CheckoutTime) END, '%H:%i')))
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
            CASE bc.gender WHEN 1 THEN 'Nam' WHEN 2 THEN 'Nữ' ELSE 'Khác' END AS Gender,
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
                    AND FIND_IN_SET(bc.booking_room_id, {$chainIds}) > 0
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
SQL;
    }

    private function dueOutRoomsProcedureSql(bool $legacy = false): string
    {
        $chainCte = $this->chainCteSql($legacy);
        $effArr = $this->effectiveArrivalExpr($legacy, false);
        $co = $this->checkoutDateExpr('br', $legacy);
        $roomNight = $this->roomNightExpr($co, $effArr, $legacy);
        $chainIds = $legacy ? 'COALESCE(ca.chain_room_ids, CAST(br.id AS CHAR))' : 'COALESCE(ca.chain_room_ids, br.id)';

        return <<<SQL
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
    DECLARE v_std_checkout_time VARCHAR(5) DEFAULT '12:00';

    SELECT COALESCE(TIME_FORMAT(TIME(NULLIF(TRIM(value), '')), '%H:%i'), '12:00')
      INTO v_std_checkout_time
      FROM hotel_configs
     WHERE LOWER(name) = 'standardcheckouttime'
     LIMIT 1;
    IF v_std_checkout_time IS NULL OR v_std_checkout_time = '' THEN
        SET v_std_checkout_time = '12:00';
    END IF;

{$chainCte}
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
                DATE_FORMAT({$effArr}, '%d/%m/%Y'),
                IF(COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i')) IS NULL, '', CONCAT(' - ', COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i'))))
            ) AS ArrivalDate,
            CONCAT(
                DATE_FORMAT({$co}, '%d/%m/%Y'),
                ' - ',
                COALESCE(
                    TIME_FORMAT(CASE WHEN br.status = 2 THEN COALESCE(br.CheckoutTime, br.departure_time) ELSE COALESCE(br.departure_time, br.CheckoutTime) END, '%H:%i'),
                    v_std_checkout_time
                )
            ) AS DepartureDate,
            CASE
                WHEN brg.is_primary = 1 THEN
                    {$roomNight}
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
                DATE_FORMAT({$effArr}, '%d/%m/%Y'),
                IF(COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i')) IS NULL, '', CONCAT(' - ', COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i'))))
            ) AS ArrivalDate,
            CONCAT(
                DATE_FORMAT({$co}, '%d/%m/%Y'),
                ' - ',
                COALESCE(
                    TIME_FORMAT(CASE WHEN br.status = 2 THEN COALESCE(br.CheckoutTime, br.departure_time) ELSE COALESCE(br.departure_time, br.CheckoutTime) END, '%H:%i'),
                    v_std_checkout_time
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
                      AND (brc.actual_checkout_date IS NULL OR DATE(brc.actual_checkout_date) >= {$co})
                )
                OR (
                    NOT EXISTS (SELECT 1 FROM booking_room_children AS brc0 WHERE brc0.booking_child_id = bc.id)
                    AND FIND_IN_SET(bc.booking_room_id, {$chainIds}) > 0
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
SQL;
    }
};
