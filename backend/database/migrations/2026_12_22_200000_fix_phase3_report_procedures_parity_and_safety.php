<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Phase 3 — Report Stored Procedures Parity, StayAudit Alignment & Safety Fixes.
 *
 * Applies atomic, idempotent, fully reversible patches across 20 report stored procedures
 * (Cluster 1 Stay/Guest/Forecast/Breakfast + Cluster 2 Finance/CompanyOccupancy/Management/Starlet)
 * without modifying any historical migration files or touching `rpt_company_occupancy_items`.
 *
 * Cluster 1 (10 SPs):
 *  - rpt_inhouse_rooms: exclude due-out-today (inhouse_actual=2) from forecast (p_actual=0);
 *    filter booking_room_guests by stay_date arrival/checkout (with late_checkins & day-use support);
 *    deduplicate primary guest via ROW_NUMBER() and compute stay-date Adult count.
 *  - rpt_inhouse_guests: exclude soft-deleted rooms/bookings, internal & 0% rooms; cast UNSIGNED
 *    ActutalNumOfDays; exclude status=100 moved-out guests and future-arriving guests (with
 *    late_checkins support); preserve legacy sp_285 actual-inhouse room scope.
 *  - rpt_expected_breakfast_1 & rpt_expected_breakfast_2: exclude status=100 moved-out guests when
 *    actual_checkout_date < report_date; include late_checkin guests in summary & detail queries;
 *    filter non-breakfast children from detail rows when p_show_type=1; emit IsDetailRow=1 in _2.
 *  - rpt_room_forecast & rpt_weekly_room_report: exclude is_internal=1 in rpt_room_forecast;
 *    fix RPT-SP-001 (payments.payment_id via row-safe EXISTS); compute stay-date OccAdult/occ_guests
 *    from booking_room_guests (with fallback to br.adults when no guest rows exist).
 *  - rpt_arriving_rooms & rpt_departing_rooms: fix Q1 inverted gender (1=Nam, 2=Nữ); deduplicate
 *    primary guest rows via ROW_NUMBER().
 *  - rpt_complimentary_rooms: fix RPT-SP-001 (payments.payment_id via row-safe EXISTS), add
 *    Status<>3, and deduplicate GuestName via LIMIT 1 scalar subquery.
 *  - rpt_vip_guests: fix Q2 MySQL 8 CAST(gt.id AS CHAR) join + REGEXP GuestTypeId guard +
 *    catalog-authoritative VIP-only filter (excludes Normal/Thường even if id=2); keep legacy
 *    sp_295 statuses (0,1,2,3,4,100); fix br.room_number NOT LIKE '0%' & chronological ordering.
 *
 * Cluster 2 (10 SPs):
 *  - rpt_company_occupancy & rpt_company_occupancy_detail: restore Q6 adults-only GuestQty/GuestNight
 *    + separate ChildQty/ChildNight columns (2026_12_18_110000) and p_user_sale filter
 *    (2026_12_18_100000) overwritten by 2026_12_21_120000, preserving GuestNationality & OOO logic.
 *  - rpt_sales_invoices: fix RPT-SP-001 & COALESCE(p.invoice_id,0)=0 gate blocking all 10 payment
 *    split columns; add PAY-003 status NOT IN (3,4) on sales_invoices & payments; add null-safe
 *    pm.payment_group fallback (CA/TM, BT/CD/CK, VO, AC; keeping ON unallocated).
 *  - rpt_deposits_sale: fix RPT-SP-001 (remove unsafe sb.PaymentId=p.id), prefer p.invoice_id,
 *    add Edit=0, Status<>3, and p.status NOT IN (3,4).
 *  - rpt_summary_service_invoices: fix RPT-SP-001 (replace raw pay.id join with aggregated
 *    pay_inv_agg CTE), add p.deleted_at IS NULL, p.status NOT IN (3,4), and sb.Status<>3.
 *  - rpt_management_revenue_statistics: fix OOO/OOS=0 bug in both period & daily KPIs (include
 *    is_active=1 and auto-unlocked Done/system locks, exclude cancelled); add p.status NOT IN (3,4)
 *    and brs.deleted_at IS NULL.
 *  - rpt_starlet_room_forecast: fix Day-Use posted RM double-count on dt >= v_system_date; align
 *    FrmOOO_DefineLockByTime check for status='done'.
 *  - rpt_unpaid_service_bills: exclude void service bills (COALESCE(hddv.Status, 1) <> 3).
 *  - rpt_company_debt_legacy_dtx_v2: exclude void/cancelled invoices & payments (NOT IN (3,4)),
 *    deleted payments, and void/edited service_bills.
 *  - rpt_two_period_revenue: exclude void/cancelled invoices, bills, and payments.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->patchProcedures(false);
    }

    public function down(): void
    {
        $this->patchProcedures(true);
    }

    public function patchProcedures(bool $rollback): void
    {
        $db = DB::connection($this->getConnection());
        if (! in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $changes = [];
        foreach ($this->procedurePatches() as $name => $pairs) {
            $exists = $db->selectOne(
                'SELECT 1 FROM information_schema.routines WHERE routine_schema = DATABASE() AND routine_type = ? AND routine_name = ?',
                ['PROCEDURE', $name]
            );
            if (! $exists) {
                continue;
            }

            $definition = $db->selectOne('SHOW CREATE PROCEDURE `' . $name . '`');
            $original = (string) ($definition->{'Create Procedure'} ?? '');
            $updated = str_replace("\r\n", "\n", $original);

            $orderedPairs = $rollback ? array_reverse($pairs) : $pairs;
            foreach ($orderedPairs as $idx => [$before, $after, $expected]) {
                [$from, $to] = $rollback ? [$after, $before] : [$before, $after];
                if ($from !== $to && (str_contains($to, $from) || str_contains($from, $to))) {
                    throw new LogicException("Overlapping SQL anchor #{$idx} in {$name}.");
                }
                if (substr_count($updated, $to) === $expected && ! str_contains($updated, $from)) {
                    continue;
                }
                if (substr_count($updated, $from) !== $expected || str_contains($updated, $to)) {
                    throw new RuntimeException(
                        "Unexpected SQL anchor #{$idx} in {$name} (rollback=" . ($rollback ? '1' : '0')
                        . ', found_from=' . substr_count($updated, $from)
                        . ', found_to=' . substr_count($updated, $to)
                        . ", expected={$expected})."
                    );
                }
                $updated = str_replace($from, $to, $updated);
            }

            if ($updated !== str_replace("\r\n", "\n", $original)) {
                $changes[$name] = [$definition->sql_mode ?? null, $original, $updated];
            }
        }

        if ($changes === []) {
            return;
        }

        $sessionMode = $db->selectOne('SELECT @@SESSION.sql_mode AS sql_mode')->sql_mode;
        $applied = [];
        try {
            foreach ($changes as $name => [$sqlMode, $original, $updated]) {
                if ($sqlMode !== null) {
                    $db->statement('SET SESSION sql_mode = ?', [$sqlMode]);
                }
                $applied[$name] = [$sqlMode, $original];
                $db->unprepared('DROP PROCEDURE `' . $name . '`');
                $db->unprepared($updated);
            }
        } catch (Throwable $e) {
            foreach (array_reverse($applied, true) as $name => [$sqlMode, $original]) {
                try {
                    if ($sqlMode !== null) {
                        $db->statement('SET SESSION sql_mode = ?', [$sqlMode]);
                    }
                    $db->unprepared('DROP PROCEDURE IF EXISTS `' . $name . '`');
                    $db->unprepared($original);
                } catch (Throwable) {
                }
            }
            throw $e;
        } finally {
            $db->statement('SET SESSION sql_mode = ?', [$sessionMode]);
        }
    }

    /**
     * @return array<string, array<int, array{0: string, 1: string, 2: int}>>
     */
    public function procedurePatches(): array
    {
        return array_merge(
            $this->cluster1Patches(),
            $this->cluster2Patches()
        );
    }

    /**
     * @return array<string, array<int, array{0: string, 1: string, 2: int}>>
     */
    private function cluster1Patches(): array
    {
        return [
            'rpt_inhouse_rooms' => [
                [
                    "                     AND sb.ServiceId = 'RM'\n"
                    . "                     AND COALESCE(sb.Edit, 0) = 0\n"
                    . "                   ORDER BY sb.Ma DESC",
                    "                     AND sb.ServiceId = 'RM'\n"
                    . "                     AND COALESCE(sb.Edit, 0) = 0\n"
                    . "                     AND COALESCE(sb.Status, 1) <> 3\n"
                    . "                   ORDER BY sb.Ma DESC",
                    1,
                ],
                [
                    "                     AND sb.ServiceId = 'RM'\n"
                    . "                     AND COALESCE(sb.Edit, 0) = 0\n"
                    . "               ) AS has_room_night",
                    "                     AND sb.ServiceId = 'RM'\n"
                    . "                     AND COALESCE(sb.Edit, 0) = 0\n"
                    . "                     AND COALESCE(sb.Status, 1) <> 3\n"
                    . "               ) AS has_room_night",
                    1,
                ],
                [
                    "                   WHEN rd.stay_date = v_system_date AND br.status = 1 AND DATE(br.arrival_date) < rd.checkout_date\n"
                    . "                        AND rd.checkout_date = v_system_date THEN 2",
                    "                   WHEN rd.stay_date = v_system_date AND br.status = 1 AND DATE(br.arrival_date) < rd.checkout_date\n"
                    . "                        AND rd.checkout_date = v_system_date AND rd.has_room_night = 0 THEN 2",
                    1,
                ],
                [
                    "    eligible AS (\n"
                    . "        SELECT *\n"
                    . "        FROM base_eligible\n"
                    . "        WHERE COALESCE(v_actual, 0) = 0 OR inhouse_actual IN (1, 2)\n"
                    . "    ),",
                    "    eligible AS (\n"
                    . "        SELECT *\n"
                    . "        FROM base_eligible\n"
                    . "        WHERE (COALESCE(v_actual, 0) = 0 AND inhouse_actual <> 2)\n"
                    . "           OR (COALESCE(v_actual, 0) <> 0 AND inhouse_actual IN (1, 2))\n"
                    . "    ),\n"
                    . "    active_room_guests AS (\n"
                    . "        SELECT\n"
                    . "            e.id AS rental_room_id,\n"
                    . "            e.stay_date,\n"
                    . "            g.id AS brg_id,\n"
                    . "            g.guest_id,\n"
                    . "            g.breakfast AS guest_breakfast,\n"
                    . "            ROW_NUMBER() OVER (\n"
                    . "                PARTITION BY e.id, e.stay_date\n"
                    . "                ORDER BY g.is_primary DESC,\n"
                    . "                         CASE g.status WHEN 1 THEN 0 WHEN 0 THEN 1 WHEN 2 THEN 2 WHEN 100 THEN 3 ELSE 4 END,\n"
                    . "                         g.id ASC\n"
                    . "            ) AS guest_rank,\n"
                    . "            COUNT(*) OVER (PARTITION BY e.id, e.stay_date) AS active_adult_cnt\n"
                    . "        FROM eligible AS e\n"
                    . "        INNER JOIN booking_room_guests AS g\n"
                    . "            ON g.booking_room_id = e.id\n"
                    . "           AND g.status IN (0, 1, 2, 4, 100)\n"
                    . "           AND (\n"
                    . "               g.actual_arrival_date IS NULL\n"
                    . "               OR DATE(g.actual_arrival_date) <= e.stay_date\n"
                    . "               OR EXISTS (\n"
                    . "                   SELECT 1 FROM late_checkins AS lc\n"
                    . "                   WHERE lc.booking_room_id = e.id\n"
                    . "                     AND DATE(lc.late_checkin_date) <= e.stay_date\n"
                    . "                     AND DATE(lc.actual_arrival_date) >= DATE(g.actual_arrival_date)\n"
                    . "               )\n"
                    . "           )\n"
                    . "           AND NOT (\n"
                    . "               (g.status = 100 AND g.actual_checkout_date IS NOT NULL AND DATE(g.actual_checkout_date) <= e.stay_date)\n"
                    . "               OR (\n"
                    . "                   g.status = 2\n"
                    . "                   AND g.actual_checkout_date IS NOT NULL\n"
                    . "                   AND NOT (DATE(e.arrival_date) = e.checkout_date AND e.stay_date = DATE(e.arrival_date))\n"
                    . "                   AND (\n"
                    . "                       DATE(g.actual_checkout_date) < e.stay_date\n"
                    . "                       OR (\n"
                    . "                           DATE(g.actual_checkout_date) = e.stay_date\n"
                    . "                           AND (e.has_room_night = 0 OR DATE(g.actual_checkout_date) < e.checkout_date)\n"
                    . "                       )\n"
                    . "                   )\n"
                    . "               )\n"
                    . "           )\n"
                    . "    ),",
                    1,
                ],
                [
                    "               CASE WHEN g.is_primary = 1 THEN COALESCE(e.room_number, '') ELSE NULL END AS Room,\n"
                    . "               CASE WHEN g.is_primary = 1 THEN e.room_type_code ELSE NULL END AS RoomTypeCode,\n"
                    . "               CASE WHEN g.is_primary = 1 THEN e.room_type_name ELSE NULL END AS RoomType,\n"
                    . "               CASE WHEN g.is_primary = 1 THEN e.original_room_type_name ELSE NULL END AS RoomTypeOriginal,\n"
                    . "               TRIM(CONCAT_WS(' ', NULLIF(gu.title, ''), gu.full_name)) AS GuestName,\n"
                    . "               CONCAT(DATE_FORMAT(e.arrival_date, '%d/%m/%Y'), IF(e.arrival_time IS NULL, '', CONCAT(' - ', TIME_FORMAT(e.arrival_time, '%H:%i')))) AS ArrivalDate,\n"
                    . "               CONCAT(DATE_FORMAT(e.checkout_date, '%d/%m/%Y'), IF(CASE WHEN e.room_status = 2 THEN COALESCE(e.CheckoutTime, e.departure_time) ELSE COALESCE(e.departure_time, e.CheckoutTime) END IS NULL, '', CONCAT(' - ', TIME_FORMAT(CASE WHEN e.room_status = 2 THEN COALESCE(e.CheckoutTime, e.departure_time) ELSE COALESCE(e.departure_time, e.CheckoutTime) END, '%H:%i')))) AS DepartureDate,\n"
                    . "               DATE_FORMAT(e.CheckoutDate, '%d/%m/%Y') AS ActualDepartureDate,\n"
                    . "               CASE WHEN g.is_primary = 1 THEN e.extra_bed_qty ELSE NULL END AS ExtraBed,\n"
                    . "               CASE WHEN g.is_primary = 1 THEN e.ActutalNumOfDays ELSE NULL END AS RoomNight,\n"
                    . "               CASE WHEN g.is_primary = 1 THEN COALESCE(e.adults, 0) ELSE NULL END AS Adult,\n"
                    . "               CASE WHEN g.is_primary = 1 THEN COALESCE(e.babies, 0) ELSE NULL END AS Infant,\n"
                    . "               CASE WHEN g.is_primary = 1 THEN COALESCE(e.children_qty, 0) ELSE NULL END AS Child,\n"
                    . "               CASE WHEN g.is_primary = 1 THEN COALESCE(e.children_qty, 0) + COALESCE(e.babies, 0) ELSE 0 END AS ChildTotal,\n"
                    . "               CASE WHEN g.is_primary = 1 THEN COALESCE(e.children_qty, 0) + COALESCE(e.babies, 0) ELSE NULL END AS ChildTotalDisplay,\n"
                    . "               CASE WHEN g.is_primary = 1 THEN CONCAT(COALESCE(e.adults, 0), ' / ', COALESCE(e.children_qty, 0) + COALESCE(e.babies, 0)) ELSE NULL END AS AdultChild,\n"
                    . "               CASE WHEN g.is_primary = 1 AND COALESCE(p_show_room_rate, 0) = 1 THEN e.night_rate ELSE NULL END AS Rate,\n"
                    . "               CASE WHEN COALESCE(p_show_detail, 0) = 1 THEN e.no_show_late ELSE NULL END AS NoShowLate,\n"
                    . "               CASE WHEN g.is_primary = 1 THEN NULLIF(CONCAT_WS(', ',\n"
                    . "                   NULLIF((\n"
                    . "                       SELECT GROUP_CONCAT(sr.code ORDER BY sr.sort_order, sr.code SEPARATOR ', ')\n"
                    . "                       FROM booking_room_special_requests AS brsr\n"
                    . "                       INNER JOIN special_requests AS sr ON sr.id = brsr.special_request_id\n"
                    . "                       WHERE brsr.booking_room_id = e.id\n"
                    . "                         AND sr.code <> 'BF'\n"
                    . "                   ), ''),\n"
                    . "                   IF(COALESCE(g.breakfast, e.breakfast, 0) = 1, 'BF', NULL)\n"
                    . "               ), '') ELSE NULL END AS Special,\n"
                    . "               COALESCE(NULLIF(e.room_note, ''), e.booking_note) AS Note,\n"
                    . "               TRIM(COALESCE(e.booking_note, '')) AS BookingNote,\n"
                    . "               COALESCE(e.company_id, 0) AS CompanyId,\n"
                    . "               e.company_name AS Company,\n"
                    . "               e.registration_status_name AS BookingStatusName,\n"
                    . "               g.is_primary AS IsMainGuest,\n"
                    . "               e.inhouse_actual AS InhouseActual,\n"
                    . "               e.room_type_code AS SummaryRoomTypeCode,\n"
                    . "               e.room_order AS RoomOrder,\n"
                    . "               e.stay_date AS StayDateSort\n"
                    . "        FROM eligible AS e\n"
                    . "        INNER JOIN booking_room_guests AS g ON g.booking_room_id = e.id AND g.status IN (0, 1, 2, 4, 100)\n"
                    . "        INNER JOIN guests AS gu ON gu.id = g.guest_id\n"
                    . "        LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings AS hs0)\n"
                    . "        WHERE (COALESCE(p_show_main_guest, 1) = 0 OR g.is_primary = 1)",
                    "               CASE WHEN arg.guest_rank = 1 THEN COALESCE(e.room_number, '') ELSE NULL END AS Room,\n"
                    . "               CASE WHEN arg.guest_rank = 1 THEN e.room_type_code ELSE NULL END AS RoomTypeCode,\n"
                    . "               CASE WHEN arg.guest_rank = 1 THEN e.room_type_name ELSE NULL END AS RoomType,\n"
                    . "               CASE WHEN arg.guest_rank = 1 THEN e.original_room_type_name ELSE NULL END AS RoomTypeOriginal,\n"
                    . "               TRIM(CONCAT_WS(' ', NULLIF(gu.title, ''), gu.full_name)) AS GuestName,\n"
                    . "               CONCAT(DATE_FORMAT(e.arrival_date, '%d/%m/%Y'), IF(e.arrival_time IS NULL, '', CONCAT(' - ', TIME_FORMAT(e.arrival_time, '%H:%i')))) AS ArrivalDate,\n"
                    . "               CONCAT(DATE_FORMAT(e.checkout_date, '%d/%m/%Y'), IF(CASE WHEN e.room_status = 2 THEN COALESCE(e.CheckoutTime, e.departure_time) ELSE COALESCE(e.departure_time, e.CheckoutTime) END IS NULL, '', CONCAT(' - ', TIME_FORMAT(CASE WHEN e.room_status = 2 THEN COALESCE(e.CheckoutTime, e.departure_time) ELSE COALESCE(e.departure_time, e.CheckoutTime) END, '%H:%i')))) AS DepartureDate,\n"
                    . "               DATE_FORMAT(e.CheckoutDate, '%d/%m/%Y') AS ActualDepartureDate,\n"
                    . "               CASE WHEN arg.guest_rank = 1 THEN e.extra_bed_qty ELSE NULL END AS ExtraBed,\n"
                    . "               CASE WHEN arg.guest_rank = 1 THEN e.ActutalNumOfDays ELSE NULL END AS RoomNight,\n"
                    . "               CASE WHEN arg.guest_rank = 1 THEN COALESCE(NULLIF(arg.active_adult_cnt, 0), COALESCE(e.adults, 0)) ELSE NULL END AS Adult,\n"
                    . "               CASE WHEN arg.guest_rank = 1 THEN COALESCE(e.babies, 0) ELSE NULL END AS Infant,\n"
                    . "               CASE WHEN arg.guest_rank = 1 THEN COALESCE(e.children_qty, 0) ELSE NULL END AS Child,\n"
                    . "               CASE WHEN arg.guest_rank = 1 THEN COALESCE(e.children_qty, 0) + COALESCE(e.babies, 0) ELSE 0 END AS ChildTotal,\n"
                    . "               CASE WHEN arg.guest_rank = 1 THEN COALESCE(e.children_qty, 0) + COALESCE(e.babies, 0) ELSE NULL END AS ChildTotalDisplay,\n"
                    . "               CASE WHEN arg.guest_rank = 1 THEN CONCAT(COALESCE(NULLIF(arg.active_adult_cnt, 0), COALESCE(e.adults, 0)), ' / ', COALESCE(e.children_qty, 0) + COALESCE(e.babies, 0)) ELSE NULL END AS AdultChild,\n"
                    . "               CASE WHEN arg.guest_rank = 1 AND COALESCE(p_show_room_rate, 0) = 1 THEN e.night_rate ELSE NULL END AS Rate,\n"
                    . "               CASE WHEN COALESCE(p_show_detail, 0) = 1 THEN e.no_show_late ELSE NULL END AS NoShowLate,\n"
                    . "               CASE WHEN arg.guest_rank = 1 THEN NULLIF(CONCAT_WS(', ',\n"
                    . "                   NULLIF((\n"
                    . "                       SELECT GROUP_CONCAT(sr.code ORDER BY sr.sort_order, sr.code SEPARATOR ', ')\n"
                    . "                       FROM booking_room_special_requests AS brsr\n"
                    . "                       INNER JOIN special_requests AS sr ON sr.id = brsr.special_request_id\n"
                    . "                       WHERE brsr.booking_room_id = e.id\n"
                    . "                         AND sr.code <> 'BF'\n"
                    . "                   ), ''),\n"
                    . "                   IF(COALESCE(arg.guest_breakfast, e.breakfast, 0) = 1, 'BF', NULL)\n"
                    . "               ), '') ELSE NULL END AS Special,\n"
                    . "               COALESCE(NULLIF(e.room_note, ''), e.booking_note) AS Note,\n"
                    . "               TRIM(COALESCE(e.booking_note, '')) AS BookingNote,\n"
                    . "               COALESCE(e.company_id, 0) AS CompanyId,\n"
                    . "               e.company_name AS Company,\n"
                    . "               e.registration_status_name AS BookingStatusName,\n"
                    . "               IF(arg.guest_rank = 1, 1, 0) AS IsMainGuest,\n"
                    . "               e.inhouse_actual AS InhouseActual,\n"
                    . "               e.room_type_code AS SummaryRoomTypeCode,\n"
                    . "               e.room_order AS RoomOrder,\n"
                    . "               e.stay_date AS StayDateSort\n"
                    . "        FROM eligible AS e\n"
                    . "        INNER JOIN active_room_guests AS arg ON arg.rental_room_id = e.id AND arg.stay_date = e.stay_date\n"
                    . "        INNER JOIN guests AS gu ON gu.id = arg.guest_id\n"
                    . "        LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings AS hs0)\n"
                    . "        WHERE (COALESCE(p_show_main_guest, 1) = 0 OR arg.guest_rank = 1)",
                    1,
                ],
            ],

            'rpt_inhouse_guests' => [
                [
                    "    posted_room_nights AS (\n"
                    . "        SELECT DISTINCT sb.RentalRoomId1 AS rental_room_id, DATE(rnb.date) AS stay_date\n"
                    . "        FROM service_bills AS sb\n"
                    . "        INNER JOIN room_night_bills AS rnb ON rnb.bill_id = sb.Ma AND rnb.is_room_night = 1\n"
                    . "        WHERE sb.ServiceId = 'RM' AND sb.Edit = 0 AND sb.RentalRoomId1 IS NOT NULL\n"
                    . "    ),\n"
                    . "    eligible_room_days AS (\n"
                    . "        SELECT br.id AS rental_room_id, prn.stay_date\n"
                    . "        FROM posted_room_nights AS prn\n"
                    . "        INNER JOIN booking_rooms AS br ON br.id = prn.rental_room_id\n"
                    . "        INNER JOIN report_dates AS rd ON rd.stay_date = prn.stay_date\n"
                    . "        WHERE prn.stay_date < v_system_date AND br.status IN (1, 2, 100)\n"
                    . "          AND (br.status <> 100 OR COALESCE(br.ActutalNumOfDays, 0) <> 0)\n"
                    . "          AND prn.stay_date BETWEEN DATE(br.arrival_date) AND DATE(COALESCE(br.CheckoutDate, br.departure_date))\n"
                    . "        UNION\n"
                    . "        SELECT br.id AS rental_room_id, rd.stay_date\n"
                    . "        FROM booking_rooms AS br\n"
                    . "        INNER JOIN report_dates AS rd ON rd.stay_date >= v_system_date AND rd.stay_date >= DATE(br.arrival_date)\n"
                    . "           AND rd.stay_date <= DATE_ADD(DATE(br.arrival_date), INTERVAL GREATEST(COALESCE(br.ActutalNumOfDays, 0) - IF(COALESCE(br.is_day_use, 0) = 1, 0, 1), 0) DAY)\n"
                    . "        WHERE br.status = 1 AND (COALESCE(br.ActutalNumOfDays, 0) <> 0 OR COALESCE(br.is_day_use, 0) = 1)\n"
                    . "          AND br.room_number IS NOT NULL AND br.room_number NOT LIKE '0%'\n"
                    . "          AND rd.stay_date <= DATE(COALESCE(br.CheckoutDate, br.departure_date))\n"
                    . "        UNION\n"
                    . "        SELECT br.id AS rental_room_id, prn.stay_date\n"
                    . "        FROM posted_room_nights AS prn\n"
                    . "        INNER JOIN booking_rooms AS br ON br.id = prn.rental_room_id\n"
                    . "        INNER JOIN report_dates AS rd ON rd.stay_date = prn.stay_date\n"
                    . "        WHERE prn.stay_date >= v_system_date AND br.status = 1\n"
                    . "          AND prn.stay_date BETWEEN DATE(br.arrival_date) AND DATE(COALESCE(br.CheckoutDate, br.departure_date))\n"
                    . "        UNION\n"
                    . "        SELECT br.id AS rental_room_id, v_system_date AS stay_date\n"
                    . "        FROM booking_rooms AS br\n"
                    . "        INNER JOIN report_dates AS rd ON rd.stay_date = v_system_date\n"
                    . "        WHERE br.status = 1 AND DATE(COALESCE(br.CheckoutDate, br.departure_date)) = v_system_date\n"
                    . "          AND v_system_date BETWEEN DATE(br.arrival_date) AND DATE(COALESCE(br.CheckoutDate, br.departure_date))\n"
                    . "          AND EXISTS (SELECT 1 FROM posted_room_nights AS previous_night WHERE previous_night.rental_room_id = br.id AND previous_night.stay_date = DATE_SUB(v_system_date, INTERVAL 1 DAY))\n"
                    . "    ),",
                    "    posted_room_nights AS (\n"
                    . "        SELECT DISTINCT sb.RentalRoomId1 AS rental_room_id, DATE(COALESCE(rnb.date, sb.Date)) AS stay_date\n"
                    . "        FROM service_bills AS sb\n"
                    . "        INNER JOIN room_night_bills AS rnb ON rnb.bill_id = sb.Ma AND rnb.is_room_night = 1\n"
                    . "        WHERE sb.ServiceId = 'RM' AND COALESCE(sb.Edit, 0) = 0 AND COALESCE(sb.Status, 1) <> 3 AND sb.RentalRoomId1 IS NOT NULL\n"
                    . "    ),\n"
                    . "    eligible_room_days AS (\n"
                    . "        SELECT br.id AS rental_room_id, prn.stay_date\n"
                    . "        FROM posted_room_nights AS prn\n"
                    . "        INNER JOIN booking_rooms AS br ON br.id = prn.rental_room_id AND br.deleted_at IS NULL\n"
                    . "        INNER JOIN report_dates AS rd ON rd.stay_date = prn.stay_date\n"
                    . "        WHERE prn.stay_date < v_system_date AND br.status IN (1, 2, 100)\n"
                    . "          AND (br.status <> 100 OR COALESCE(br.ActutalNumOfDays, 0) <> 0)\n"
                    . "          AND prn.stay_date BETWEEN DATE(br.arrival_date) AND DATE(COALESCE(br.CheckoutDate, br.departure_date))\n"
                    . "        UNION\n"
                    . "        SELECT br.id AS rental_room_id, rd.stay_date\n"
                    . "        FROM booking_rooms AS br\n"
                    . "        INNER JOIN report_dates AS rd ON rd.stay_date >= v_system_date AND rd.stay_date >= DATE(br.arrival_date)\n"
                    . "           AND rd.stay_date <= DATE_ADD(DATE(br.arrival_date), INTERVAL GREATEST(CAST(COALESCE(br.ActutalNumOfDays, 0) AS SIGNED) - IF(COALESCE(br.is_day_use, 0) = 1, 0, 1), 0) DAY)\n"
                    . "        WHERE br.deleted_at IS NULL AND br.status = 1 AND (COALESCE(br.ActutalNumOfDays, 0) <> 0 OR COALESCE(br.is_day_use, 0) = 1)\n"
                    . "          AND br.room_number IS NOT NULL AND br.room_number NOT LIKE '0%'\n"
                    . "          AND rd.stay_date <= DATE(COALESCE(br.CheckoutDate, br.departure_date))\n"
                    . "        UNION\n"
                    . "        SELECT br.id AS rental_room_id, prn.stay_date\n"
                    . "        FROM posted_room_nights AS prn\n"
                    . "        INNER JOIN booking_rooms AS br ON br.id = prn.rental_room_id AND br.deleted_at IS NULL\n"
                    . "        INNER JOIN report_dates AS rd ON rd.stay_date = prn.stay_date\n"
                    . "        WHERE prn.stay_date >= v_system_date AND br.status = 1\n"
                    . "          AND prn.stay_date BETWEEN DATE(br.arrival_date) AND DATE(COALESCE(br.CheckoutDate, br.departure_date))\n"
                    . "        UNION\n"
                    . "        SELECT br.id AS rental_room_id, v_system_date AS stay_date\n"
                    . "        FROM booking_rooms AS br\n"
                    . "        INNER JOIN report_dates AS rd ON rd.stay_date = v_system_date\n"
                    . "        WHERE br.deleted_at IS NULL AND br.status = 1 AND DATE(COALESCE(br.CheckoutDate, br.departure_date)) = v_system_date\n"
                    . "          AND v_system_date BETWEEN DATE(br.arrival_date) AND DATE(COALESCE(br.CheckoutDate, br.departure_date))\n"
                    . "          AND EXISTS (SELECT 1 FROM posted_room_nights AS previous_night WHERE previous_night.rental_room_id = br.id AND previous_night.stay_date = DATE_SUB(v_system_date, INTERVAL 1 DAY))\n"
                    . "    ),",
                    1,
                ],
                [
                    "        FROM eligible_room_days AS erd\n"
                    . "        INNER JOIN booking_rooms AS br ON br.id = erd.rental_room_id\n"
                    . "        INNER JOIN bookings AS b ON b.id = br.booking_id\n"
                    . "        LEFT JOIN registration_statuses AS rs ON rs.booking_status_id = b.registration_status_id\n"
                    . "        INNER JOIN booking_room_guests AS brg ON brg.booking_room_id = br.id\n"
                    . "           AND COALESCE(brg.status, 1) IN (0, 1, 2, 100)\n"
                    . "           AND NOT (COALESCE(brg.status, 1) = 2 AND brg.actual_checkout_date IS NOT NULL AND (\n"
                    . "               DATE(brg.actual_checkout_date) < erd.stay_date\n"
                    . "               OR (DATE(brg.actual_checkout_date) = erd.stay_date AND DATE(brg.actual_checkout_date) < DATE(COALESCE(br.CheckoutDate, br.departure_date)))\n"
                    . "           ))\n"
                    . "        INNER JOIN guests AS g ON g.id = brg.guest_id\n"
                    . "        LEFT JOIN rooms AS r ON r.room_number = br.room_number\n"
                    . "        LEFT JOIN room_forms AS rf ON rf.id = COALESCE(r.room_form_id, br.RoomKind)\n"
                    . "        LEFT JOIN room_classes AS rc ON rc.id = br.room_class_id\n"
                    . "        LEFT JOIN companies AS c ON c.id = b.company_id\n"
                    . "        LEFT JOIN nationalities AS n ON n.id = (SELECT n2.id FROM nationalities AS n2 WHERE n2.nationality_id = g.nationality_code OR n2.nationality_code = g.nationality_code ORDER BY (n2.nationality_id = g.nationality_code) DESC, n2.id LIMIT 1)\n"
                    . "        LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(id) FROM hotel_settings)\n"
                    . "        WHERE COALESCE(rs.is_availability, 1) = 1\n"
                    . "          AND (p_company_id IS NULL OR p_company_id = 0 OR b.company_id = p_company_id)",
                    "        FROM eligible_room_days AS erd\n"
                    . "        INNER JOIN booking_rooms AS br ON br.id = erd.rental_room_id AND br.deleted_at IS NULL\n"
                    . "        INNER JOIN bookings AS b ON b.id = br.booking_id AND b.deleted_at IS NULL\n"
                    . "        LEFT JOIN registration_statuses AS rs ON rs.booking_status_id = b.registration_status_id\n"
                    . "        INNER JOIN booking_room_guests AS brg ON brg.booking_room_id = br.id\n"
                    . "           AND COALESCE(brg.status, 1) IN (0, 1, 2, 100)\n"
                    . "           AND (\n"
                    . "               brg.actual_arrival_date IS NULL\n"
                    . "               OR DATE(brg.actual_arrival_date) <= erd.stay_date\n"
                    . "               OR EXISTS (\n"
                    . "                   SELECT 1 FROM late_checkins AS lc\n"
                    . "                   WHERE lc.booking_room_id = br.id\n"
                    . "                     AND DATE(lc.late_checkin_date) <= erd.stay_date\n"
                    . "                     AND DATE(lc.actual_arrival_date) >= DATE(brg.actual_arrival_date)\n"
                    . "               )\n"
                    . "           )\n"
                    . "           AND NOT (\n"
                    . "               (COALESCE(brg.status, 1) = 100 AND brg.actual_checkout_date IS NOT NULL AND DATE(brg.actual_checkout_date) <= erd.stay_date)\n"
                    . "               OR (\n"
                    . "                   COALESCE(brg.status, 1) = 2\n"
                    . "                   AND brg.actual_checkout_date IS NOT NULL\n"
                    . "                   AND (\n"
                    . "                       DATE(brg.actual_checkout_date) < erd.stay_date\n"
                    . "                       OR (\n"
                    . "                           DATE(brg.actual_checkout_date) = erd.stay_date\n"
                    . "                           AND DATE(brg.actual_checkout_date) < DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date))\n"
                    . "                       )\n"
                    . "                   )\n"
                    . "               )\n"
                    . "           )\n"
                    . "        INNER JOIN guests AS g ON g.id = brg.guest_id\n"
                    . "        LEFT JOIN rooms AS r ON r.room_number = br.room_number\n"
                    . "        LEFT JOIN room_forms AS rf ON rf.id = COALESCE(r.room_form_id, br.RoomKind)\n"
                    . "        LEFT JOIN room_classes AS rc ON rc.id = br.room_class_id\n"
                    . "        LEFT JOIN companies AS c ON c.id = b.company_id\n"
                    . "        LEFT JOIN nationalities AS n ON n.id = (SELECT n2.id FROM nationalities AS n2 WHERE n2.nationality_id = g.nationality_code OR n2.nationality_code = g.nationality_code ORDER BY (n2.nationality_id = g.nationality_code) DESC, n2.id LIMIT 1)\n"
                    . "        LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(id) FROM hotel_settings)\n"
                    . "        WHERE COALESCE(rs.is_availability, 1) = 1\n"
                    . "          AND COALESCE(r.is_internal, 0) = 0\n"
                    . "          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')\n"
                    . "          AND (p_company_id IS NULL OR p_company_id = 0 OR b.company_id = p_company_id)",
                    1,
                ],
            ],

            'rpt_expected_breakfast_1' => [
                [
                    "          (brg.id IS NOT NULL\n"
                    . "              AND (brg.status <> 2 OR brg.actual_checkout_date IS NULL OR DATE(brg.actual_checkout_date) >= d.report_date)",
                    "          (brg.id IS NOT NULL\n"
                    . "              AND (brg.status NOT IN (2, 100) OR brg.actual_checkout_date IS NULL OR DATE(brg.actual_checkout_date) >= d.report_date)",
                    1,
                ],
                [
                    "               AND brg.status <> 3\n"
                    . "               AND (brg.status <> 2 OR brg.actual_checkout_date IS NULL OR DATE(brg.actual_checkout_date) >= ar.report_date)\n"
                    . "               AND (\n"
                    . "                   DATE(COALESCE(brg.actual_arrival_date, ar.arrival_date)) < ar.report_date\n"
                    . "                   OR (\n"
                    . "                       DATE(COALESCE(brg.actual_arrival_date, ar.arrival_date)) = ar.report_date\n"
                    . "                       AND ar.arrival_time IS NOT NULL\n"
                    . "                       AND ar.arrival_time <= v_cutoff_time\n"
                    . "                   )\n"
                    . "               )",
                    "               AND brg.status <> 3\n"
                    . "               AND (brg.status NOT IN (2, 100) OR brg.actual_checkout_date IS NULL OR DATE(brg.actual_checkout_date) >= ar.report_date)\n"
                    . "               AND (\n"
                    . "                   (ar.is_late_checkin = 1 AND DATE(COALESCE(brg.actual_arrival_date, ar.arrival_date)) <= ar.report_date)\n"
                    . "                   OR DATE(COALESCE(brg.actual_arrival_date, ar.arrival_date)) < ar.report_date\n"
                    . "                   OR (\n"
                    . "                       DATE(COALESCE(brg.actual_arrival_date, ar.arrival_date)) = ar.report_date\n"
                    . "                       AND ar.arrival_time IS NOT NULL\n"
                    . "                       AND ar.arrival_time <= v_cutoff_time\n"
                    . "                   )\n"
                    . "               )",
                    2,
                ],
                [
                    "                      AND brg.status <> 3\n"
                    . "                      AND (brg.status <> 2 OR brg.actual_checkout_date IS NULL OR DATE(brg.actual_checkout_date) >= ar.report_date)\n"
                    . "                      AND (\n"
                    . "                          DATE(COALESCE(brg.actual_arrival_date, ar.arrival_date)) < ar.report_date\n"
                    . "                          OR (\n"
                    . "                              DATE(COALESCE(brg.actual_arrival_date, ar.arrival_date)) = ar.report_date\n"
                    . "                              AND ar.arrival_time IS NOT NULL\n"
                    . "                              AND ar.arrival_time <= v_cutoff_time\n"
                    . "                          )\n"
                    . "                      )",
                    "                      AND brg.status <> 3\n"
                    . "                      AND (brg.status NOT IN (2, 100) OR brg.actual_checkout_date IS NULL OR DATE(brg.actual_checkout_date) >= ar.report_date)\n"
                    . "                      AND (\n"
                    . "                          (ar.is_late_checkin = 1 AND DATE(COALESCE(brg.actual_arrival_date, ar.arrival_date)) <= ar.report_date)\n"
                    . "                          OR DATE(COALESCE(brg.actual_arrival_date, ar.arrival_date)) < ar.report_date\n"
                    . "                          OR (\n"
                    . "                              DATE(COALESCE(brg.actual_arrival_date, ar.arrival_date)) = ar.report_date\n"
                    . "                              AND ar.arrival_time IS NOT NULL\n"
                    . "                              AND ar.arrival_time <= v_cutoff_time\n"
                    . "                          )\n"
                    . "                      )",
                    1,
                ],
            ],

            'rpt_expected_breakfast_2' => [
                [
                    "          (brg.id IS NOT NULL\n"
                    . "              AND (brg.status <> 2 OR brg.actual_checkout_date IS NULL OR DATE(brg.actual_checkout_date) >= d.report_date)",
                    "          (brg.id IS NOT NULL\n"
                    . "              AND (brg.status NOT IN (2, 100) OR brg.actual_checkout_date IS NULL OR DATE(brg.actual_checkout_date) >= d.report_date)",
                    1,
                ],
                [
                    "        room_type_name VARCHAR(50),\n"
                    . "        is_late_checkin TINYINT,\n"
                    . "        guest_name VARCHAR(255),",
                    "        room_type_name VARCHAR(50),\n"
                    . "        is_late_checkin TINYINT,\n"
                    . "        is_day_use TINYINT,\n"
                    . "        guest_name VARCHAR(255),",
                    1,
                ],
                [
                    "        ar.room_type_name,\n"
                    . "        ar.is_late_checkin,\n"
                    . "        COALESCE(\n"
                    . "            (SELECT TRIM(CONCAT_WS(' ', NULLIF(g.title, ''), g.full_name))",
                    "        ar.room_type_name,\n"
                    . "        ar.is_late_checkin,\n"
                    . "        ar.is_day_use,\n"
                    . "        COALESCE(\n"
                    . "            (SELECT TRIM(CONCAT_WS(' ', NULLIF(g.title, ''), g.full_name))",
                    1,
                ],
                [
                    "               AND brg.status <> 3\n"
                    . "               AND (brg.status <> 2 OR brg.actual_checkout_date IS NULL OR DATE(brg.actual_checkout_date) >= ar.report_date)\n"
                    . "               AND (\n"
                    . "                   DATE(COALESCE(brg.actual_arrival_date, ar.arrival_date)) < ar.report_date\n"
                    . "                   OR (\n"
                    . "                       DATE(COALESCE(brg.actual_arrival_date, ar.arrival_date)) = ar.report_date\n"
                    . "                       AND ar.arrival_time IS NOT NULL\n"
                    . "                       AND ar.arrival_time <= v_cutoff_time\n"
                    . "                   )\n"
                    . "               )",
                    "               AND brg.status <> 3\n"
                    . "               AND (brg.status NOT IN (2, 100) OR brg.actual_checkout_date IS NULL OR DATE(brg.actual_checkout_date) >= ar.report_date)\n"
                    . "               AND (\n"
                    . "                   (ar.is_late_checkin = 1 AND DATE(COALESCE(brg.actual_arrival_date, ar.arrival_date)) <= ar.report_date)\n"
                    . "                   OR DATE(COALESCE(brg.actual_arrival_date, ar.arrival_date)) < ar.report_date\n"
                    . "                   OR (\n"
                    . "                       DATE(COALESCE(brg.actual_arrival_date, ar.arrival_date)) = ar.report_date\n"
                    . "                       AND ar.arrival_time IS NOT NULL\n"
                    . "                       AND ar.arrival_time <= v_cutoff_time\n"
                    . "                   )\n"
                    . "               )",
                    2,
                ],
                [
                    "                      AND brg.status <> 3\n"
                    . "                      AND (brg.status <> 2 OR brg.actual_checkout_date IS NULL OR DATE(brg.actual_checkout_date) >= ar.report_date)\n"
                    . "                      AND (\n"
                    . "                          DATE(COALESCE(brg.actual_arrival_date, ar.arrival_date)) < ar.report_date\n"
                    . "                          OR (\n"
                    . "                              DATE(COALESCE(brg.actual_arrival_date, ar.arrival_date)) = ar.report_date\n"
                    . "                              AND ar.arrival_time IS NOT NULL\n"
                    . "                              AND ar.arrival_time <= v_cutoff_time\n"
                    . "                          )\n"
                    . "                      )",
                    "                      AND brg.status <> 3\n"
                    . "                      AND (brg.status NOT IN (2, 100) OR brg.actual_checkout_date IS NULL OR DATE(brg.actual_checkout_date) >= ar.report_date)\n"
                    . "                      AND (\n"
                    . "                          (ar.is_late_checkin = 1 AND DATE(COALESCE(brg.actual_arrival_date, ar.arrival_date)) <= ar.report_date)\n"
                    . "                          OR DATE(COALESCE(brg.actual_arrival_date, ar.arrival_date)) < ar.report_date\n"
                    . "                          OR (\n"
                    . "                              DATE(COALESCE(brg.actual_arrival_date, ar.arrival_date)) = ar.report_date\n"
                    . "                              AND ar.arrival_time IS NOT NULL\n"
                    . "                              AND ar.arrival_time <= v_cutoff_time\n"
                    . "                          )\n"
                    . "                      )",
                    1,
                ],
                [
                    "       AND brg.status <> 3\n"
                    . "       AND (brg.status <> 2 OR brg.actual_checkout_date IS NULL OR DATE(brg.actual_checkout_date) >= s.report_date)\n"
                    . "       AND (\n"
                    . "           DATE(COALESCE(brg.actual_arrival_date, s.arrival_date)) < s.report_date\n"
                    . "           OR (\n"
                    . "               DATE(COALESCE(brg.actual_arrival_date, s.arrival_date)) = s.report_date\n"
                    . "               AND s.arrival_time IS NOT NULL\n"
                    . "               AND s.arrival_time <= v_cutoff_time\n"
                    . "           )\n"
                    . "       )",
                    "       AND brg.status <> 3\n"
                    . "       AND (brg.status NOT IN (2, 100) OR brg.actual_checkout_date IS NULL OR DATE(brg.actual_checkout_date) >= s.report_date)\n"
                    . "       AND (\n"
                    . "           (s.is_late_checkin = 1 AND DATE(COALESCE(brg.actual_arrival_date, s.arrival_date)) <= s.report_date)\n"
                    . "           OR DATE(COALESCE(brg.actual_arrival_date, s.arrival_date)) < s.report_date\n"
                    . "           OR (\n"
                    . "               DATE(COALESCE(brg.actual_arrival_date, s.arrival_date)) = s.report_date\n"
                    . "               AND s.arrival_time IS NOT NULL\n"
                    . "               AND s.arrival_time <= v_cutoff_time\n"
                    . "           )\n"
                    . "       )",
                    1,
                ],
                [
                    "    FROM tmp_room_summary s\n"
                    . "    INNER JOIN booking_children bc ON bc.booking_room_id = s.booking_room_id AND bc.child_status <> 3;\n"
                    . "\n"
                    . "    -- Return detail result",
                    "    FROM tmp_room_summary s\n"
                    . "    INNER JOIN booking_children bc ON bc.booking_room_id = s.booking_room_id AND bc.child_status <> 3\n"
                    . "    WHERE (\n"
                    . "        p_show_type <> 1\n"
                    . "        OR EXISTS (\n"
                    . "            SELECT 1\n"
                    . "            FROM booking_child_breakfast_details bcbd\n"
                    . "            WHERE bcbd.booking_child_id = bc.id\n"
                    . "              AND bcbd.service_date = CASE\n"
                    . "                  WHEN s.is_day_use = 1 THEN s.report_date\n"
                    . "                  ELSE DATE_SUB(s.report_date, INTERVAL 1 DAY)\n"
                    . "              END\n"
                    . "              AND COALESCE(bcbd.breakfast, 0) = 1\n"
                    . "        )\n"
                    . "    );\n"
                    . "\n"
                    . "    -- Return detail result",
                    1,
                ],
                [
                    "        SUM(CASE WHEN r.room_row_num = 1 THEN r.total_pax ELSE 0 END) OVER () AS ReportTotalPax\n"
                    . "    FROM ranked_details r",
                    "        SUM(CASE WHEN r.room_row_num = 1 THEN r.total_pax ELSE 0 END) OVER () AS ReportTotalPax,\n"
                    . "        1 AS IsDetailRow\n"
                    . "    FROM ranked_details r",
                    1,
                ],
            ],

            'rpt_room_forecast' => [
                [
                    "        MAX(CASE WHEN UPPER(TRIM(sb0.ServiceId)) = 'RM' AND COALESCE(rnb0.is_room_night, 0) = 1\n"
                    . "                  AND (UPPER(COALESCE(p0.payment_method_id, '')) = 'CL' OR COALESCE(pm0.is_free, 0) = 1)\n"
                    . "                 THEN 1 ELSE 0 END) AS has_free_payment,\n"
                    . "        MAX(CASE WHEN UPPER(TRIM(sb0.ServiceId)) = 'EB' THEN 1 ELSE 0 END) AS has_eb,\n"
                    . "        MAX(CASE WHEN FIND_IN_SET(UPPER(TRIM(sb0.ServiceId)), v_er_codes) > 0 THEN 1 ELSE 0 END) AS has_er,\n"
                    . "        MAX(CASE WHEN UPPER(TRIM(sb0.ServiceId)) NOT IN ('RM', 'EB')\n"
                    . "                  AND FIND_IN_SET(UPPER(TRIM(sb0.ServiceId)), v_revenue_codes) > 0\n"
                    . "                 THEN 1 ELSE 0 END) AS has_oth\n"
                    . "    FROM service_bills sb0\n"
                    . "    LEFT JOIN tmp_rf_rnb rnb0 ON rnb0.bill_id = sb0.Ma\n"
                    . "    LEFT JOIN payments p0 ON p0.id = sb0.PaymentId\n"
                    . "    LEFT JOIN payment_methods pm0 ON pm0.code = p0.payment_method_id",
                    "        MAX(CASE\n"
                    . "            WHEN UPPER(TRIM(sb0.ServiceId)) = 'RM'\n"
                    . "             AND COALESCE(rnb0.is_room_night, 0) = 1\n"
                    . "             AND sb0.PaymentId IS NOT NULL\n"
                    . "             AND EXISTS (\n"
                    . "                 SELECT 1\n"
                    . "                 FROM payments p0\n"
                    . "                 LEFT JOIN payment_methods pm0 ON pm0.code = p0.payment_method_id\n"
                    . "                 WHERE (p0.payment_id = sb0.PaymentId OR (p0.legacy_id IS NOT NULL AND p0.legacy_id = sb0.PaymentId))\n"
                    . "                   AND COALESCE(p0.edit_flag, 0) = 0\n"
                    . "                   AND COALESCE(p0.status, 1) NOT IN (3, 4)\n"
                    . "                   AND p0.deleted_at IS NULL\n"
                    . "                   AND (UPPER(COALESCE(p0.payment_method_id, '')) = 'CL' OR COALESCE(pm0.is_free, 0) = 1)\n"
                    . "             )\n"
                    . "            THEN 1 ELSE 0\n"
                    . "        END) AS has_free_payment,\n"
                    . "        MAX(CASE WHEN UPPER(TRIM(sb0.ServiceId)) = 'EB' THEN 1 ELSE 0 END) AS has_eb,\n"
                    . "        MAX(CASE WHEN FIND_IN_SET(UPPER(TRIM(sb0.ServiceId)), v_er_codes) > 0 THEN 1 ELSE 0 END) AS has_er,\n"
                    . "        MAX(CASE WHEN UPPER(TRIM(sb0.ServiceId)) NOT IN ('RM', 'EB')\n"
                    . "                  AND FIND_IN_SET(UPPER(TRIM(sb0.ServiceId)), v_revenue_codes) > 0\n"
                    . "                 THEN 1 ELSE 0 END) AS has_oth\n"
                    . "    FROM service_bills sb0\n"
                    . "    LEFT JOIN tmp_rf_rnb rnb0 ON rnb0.bill_id = sb0.Ma",
                    1,
                ],
                [
                    "    END IF;\n"
                    . "\n"
                    . "    -- Multi-hop root arrival resolution with cycle protection (guards self-loops and multi-hop cycles)\n"
                    . "    DROP TEMPORARY TABLE IF EXISTS tmp_rf_root_arrival;",
                    "    END IF;\n"
                    . "\n"
                    . "    -- Stay-date active adult count per room (separate temp table to avoid MySQL 8 Error 1137)\n"
                    . "    DROP TEMPORARY TABLE IF EXISTS tmp_rf_occ_adults;\n"
                    . "    CREATE TEMPORARY TABLE tmp_rf_occ_adults (\n"
                    . "        booking_room_id VARCHAR(50) NOT NULL,\n"
                    . "        svc_date DATE NOT NULL,\n"
                    . "        guest_cnt INT NOT NULL DEFAULT 0,\n"
                    . "        PRIMARY KEY (booking_room_id, svc_date)\n"
                    . "    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;\n"
                    . "\n"
                    . "    INSERT INTO tmp_rf_occ_adults (booking_room_id, svc_date, guest_cnt)\n"
                    . "    WITH RECURSIVE occ_cal AS (\n"
                    . "        SELECT v_from AS dt\n"
                    . "        UNION ALL\n"
                    . "        SELECT dt + INTERVAL 1 DAY FROM occ_cal WHERE dt < v_to\n"
                    . "    )\n"
                    . "    SELECT brg0.booking_room_id, oc.dt, COUNT(brg0.id)\n"
                    . "    FROM occ_cal oc\n"
                    . "    INNER JOIN booking_rooms br0\n"
                    . "        ON br0.deleted_at IS NULL\n"
                    . "       AND COALESCE(br0.status, 0) IN (0, 1, 2, 100)\n"
                    . "       AND oc.dt >= DATE(br0.arrival_date)\n"
                    . "       AND oc.dt <= GREATEST(\n"
                    . "           DATE(COALESCE(br0.CheckoutDate, DATE_ADD(br0.arrival_date, INTERVAL COALESCE(br0.ActutalNumOfDays, 0) DAY), br0.departure_date)),\n"
                    . "           DATE(br0.arrival_date)\n"
                    . "       )\n"
                    . "    INNER JOIN booking_room_guests brg0\n"
                    . "        ON brg0.booking_room_id = br0.id\n"
                    . "       AND COALESCE(brg0.status, 1) IN (0, 1, 2, 4, 100)\n"
                    . "       AND (\n"
                    . "           brg0.actual_arrival_date IS NULL\n"
                    . "           OR DATE(brg0.actual_arrival_date) <= oc.dt\n"
                    . "           OR EXISTS (\n"
                    . "               SELECT 1 FROM late_checkins lc0\n"
                    . "               WHERE lc0.booking_room_id = br0.id\n"
                    . "                 AND DATE(lc0.late_checkin_date) <= oc.dt\n"
                    . "                 AND DATE(lc0.actual_arrival_date) >= DATE(brg0.actual_arrival_date)\n"
                    . "           )\n"
                    . "       )\n"
                    . "       AND (\n"
                    . "           (DATE(br0.arrival_date) = DATE(COALESCE(br0.CheckoutDate, DATE_ADD(br0.arrival_date, INTERVAL COALESCE(br0.ActutalNumOfDays, 0) DAY), br0.departure_date)) AND oc.dt = DATE(br0.arrival_date))\n"
                    . "           OR brg0.actual_checkout_date IS NULL\n"
                    . "           OR DATE(brg0.actual_checkout_date) > oc.dt\n"
                    . "       )\n"
                    . "    GROUP BY brg0.booking_room_id, oc.dt;\n"
                    . "\n"
                    . "    -- Multi-hop root arrival resolution with cycle protection (guards self-loops and multi-hop cycles)\n"
                    . "    DROP TEMPORARY TABLE IF EXISTS tmp_rf_root_arrival;",
                    1,
                ],
                [
                    "          )\n"
                    . "          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')\n"
                    . "          AND (COALESCE(p_area, '') = '' OR r.area = p_area)",
                    "          )\n"
                    . "          AND COALESCE(r.is_internal, 0) = 0\n"
                    . "          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')\n"
                    . "          AND (COALESCE(p_area, '') = '' OR r.area = p_area)",
                    1,
                ],
                [
                    "          )\n"
                    . "          AND (COALESCE(p_area, '') = '' OR r.area = p_area)\n"
                    . "        GROUP BY DATE(COALESCE(rnb.rnb_date, sb.Date))",
                    "          )\n"
                    . "          AND COALESCE(r.is_internal, 0) = 0\n"
                    . "          AND (COALESCE(p_area, '') = '' OR r.area = p_area)\n"
                    . "        GROUP BY DATE(COALESCE(rnb.rnb_date, sb.Date))",
                    1,
                ],
                [
                    "                THEN COALESCE(er.adults, 0) + COALESCE(er.children_qty, 0)\n"
                    . "                ELSE 0\n"
                    . "            END), 0) AS OccAdult,",
                    "                THEN COALESCE(NULLIF(occ_a.guest_cnt, 0), COALESCE(er.adults, 0)) + COALESCE(er.children_qty, 0)\n"
                    . "                ELSE 0\n"
                    . "            END), 0) AS OccAdult,",
                    1,
                ],
                [
                    "                 AND (er.room_internal = 1 OR UPPER(COALESCE(NULLIF(prs.rm_rate_code, ''), NULLIF(TRIM(er.rate_code), ''), '')) LIKE 'HU%')\n"
                    . "                THEN er.id\n"
                    . "            END) AS HouseUse,",
                    "                 AND UPPER(COALESCE(NULLIF(prs.rm_rate_code, ''), NULLIF(TRIM(er.rate_code), ''), '')) LIKE 'HU%'\n"
                    . "                THEN er.id\n"
                    . "            END) AS HouseUse,",
                    1,
                ],
                [
                    "        LEFT JOIN tmp_rf_bf_adults bfa ON bfa.booking_room_id = er.id AND bfa.svc_date = c.dt\n"
                    . "        GROUP BY c.dt,",
                    "        LEFT JOIN tmp_rf_bf_adults bfa ON bfa.booking_room_id = er.id AND bfa.svc_date = c.dt\n"
                    . "        LEFT JOIN tmp_rf_occ_adults occ_a ON occ_a.booking_room_id = er.id AND occ_a.svc_date = c.dt\n"
                    . "        GROUP BY c.dt,",
                    1,
                ],
                [
                    "    ORDER BY report_date ASC;\n"
                    . "\n"
                    . "    DROP TEMPORARY TABLE IF EXISTS tmp_rf_bf_adults;\n"
                    . "    DROP TEMPORARY TABLE IF EXISTS tmp_rf_late_next;",
                    "    ORDER BY report_date ASC;\n"
                    . "\n"
                    . "    DROP TEMPORARY TABLE IF EXISTS tmp_rf_occ_adults;\n"
                    . "    DROP TEMPORARY TABLE IF EXISTS tmp_rf_bf_adults;\n"
                    . "    DROP TEMPORARY TABLE IF EXISTS tmp_rf_late_next;",
                    1,
                ],
            ],

            'rpt_weekly_room_report' => [
                [
                    "      AND COALESCE(NULLIF(TRIM(sb0.RentalRoomId1), ''), NULLIF(TRIM(sb0.RentalRoomId2), '')) IS NOT NULL;\n"
                    . "\n"
                    . "    -- Multi-hop root arrival resolution with cycle protection (guards self-loops and multi-hop cycles)\n"
                    . "    DROP TEMPORARY TABLE IF EXISTS tmp_wr_root_arrival;",
                    "      AND COALESCE(NULLIF(TRIM(sb0.RentalRoomId1), ''), NULLIF(TRIM(sb0.RentalRoomId2), '')) IS NOT NULL;\n"
                    . "\n"
                    . "    -- Stay-date active adult count per room\n"
                    . "    DROP TEMPORARY TABLE IF EXISTS tmp_wr_occ_adults;\n"
                    . "    CREATE TEMPORARY TABLE tmp_wr_occ_adults (\n"
                    . "        booking_room_id VARCHAR(50) NOT NULL,\n"
                    . "        svc_date DATE NOT NULL,\n"
                    . "        guest_cnt INT NOT NULL DEFAULT 0,\n"
                    . "        PRIMARY KEY (booking_room_id, svc_date)\n"
                    . "    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;\n"
                    . "\n"
                    . "    INSERT INTO tmp_wr_occ_adults (booking_room_id, svc_date, guest_cnt)\n"
                    . "    WITH RECURSIVE occ_cal AS (\n"
                    . "        SELECT v_start_date AS dt\n"
                    . "        UNION ALL\n"
                    . "        SELECT DATE_ADD(dt, INTERVAL 1 DAY) FROM occ_cal WHERE dt < v_end_date\n"
                    . "    )\n"
                    . "    SELECT brg0.booking_room_id, oc.dt, COUNT(brg0.id)\n"
                    . "    FROM occ_cal oc\n"
                    . "    INNER JOIN booking_rooms br0\n"
                    . "        ON br0.deleted_at IS NULL\n"
                    . "       AND COALESCE(br0.status, 0) IN (0, 1, 2, 100)\n"
                    . "       AND oc.dt >= DATE(br0.arrival_date)\n"
                    . "       AND oc.dt <= GREATEST(\n"
                    . "           DATE(COALESCE(br0.CheckoutDate, DATE_ADD(br0.arrival_date, INTERVAL COALESCE(br0.ActutalNumOfDays, 0) DAY), br0.departure_date)),\n"
                    . "           DATE(br0.arrival_date)\n"
                    . "       )\n"
                    . "    INNER JOIN booking_room_guests brg0\n"
                    . "        ON brg0.booking_room_id = br0.id\n"
                    . "       AND COALESCE(brg0.status, 1) IN (0, 1, 2, 4, 100)\n"
                    . "       AND (\n"
                    . "           brg0.actual_arrival_date IS NULL\n"
                    . "           OR DATE(brg0.actual_arrival_date) <= oc.dt\n"
                    . "           OR EXISTS (\n"
                    . "               SELECT 1 FROM late_checkins lc0\n"
                    . "               WHERE lc0.booking_room_id = br0.id\n"
                    . "                 AND DATE(lc0.late_checkin_date) <= oc.dt\n"
                    . "                 AND DATE(lc0.actual_arrival_date) >= DATE(brg0.actual_arrival_date)\n"
                    . "           )\n"
                    . "       )\n"
                    . "       AND (\n"
                    . "           (DATE(br0.arrival_date) = DATE(COALESCE(br0.CheckoutDate, DATE_ADD(br0.arrival_date, INTERVAL COALESCE(br0.ActutalNumOfDays, 0) DAY), br0.departure_date)) AND oc.dt = DATE(br0.arrival_date))\n"
                    . "           OR brg0.actual_checkout_date IS NULL\n"
                    . "           OR DATE(brg0.actual_checkout_date) > oc.dt\n"
                    . "       )\n"
                    . "    GROUP BY brg0.booking_room_id, oc.dt;\n"
                    . "\n"
                    . "    -- Multi-hop root arrival resolution with cycle protection (guards self-loops and multi-hop cycles)\n"
                    . "    DROP TEMPORARY TABLE IF EXISTS tmp_wr_root_arrival;",
                    1,
                ],
                [
                    "            COUNT(DISTINCT br.id) AS occ_rooms,\n"
                    . "            -- D6: adults + children_qty (excluding babies) to match ROOM_FORECAST\n"
                    . "            SUM(COALESCE(br.adults, 0) + COALESCE(br.children_qty, 0)) AS occ_guests\n"
                    . "        FROM week_days AS wd",
                    "            COUNT(DISTINCT br.id) AS occ_rooms,\n"
                    . "            -- D6: adults + children_qty (excluding babies) to match ROOM_FORECAST\n"
                    . "            SUM(COALESCE(NULLIF(occ_a.guest_cnt, 0), COALESCE(br.adults, 0)) + COALESCE(br.children_qty, 0)) AS occ_guests\n"
                    . "        FROM week_days AS wd",
                    1,
                ],
                [
                    "        LEFT JOIN tmp_wr_rm_night AS rn\n"
                    . "            ON rn.room_id = br.id\n"
                    . "           AND rn.svc_date = wd.report_date\n"
                    . "        LEFT JOIN registration_statuses AS rs ON rs.booking_status_id = b.registration_status_id",
                    "        LEFT JOIN tmp_wr_rm_night AS rn\n"
                    . "            ON rn.room_id = br.id\n"
                    . "           AND rn.svc_date = wd.report_date\n"
                    . "        LEFT JOIN tmp_wr_occ_adults AS occ_a\n"
                    . "            ON occ_a.booking_room_id = br.id\n"
                    . "           AND occ_a.svc_date = wd.report_date\n"
                    . "        LEFT JOIN registration_statuses AS rs ON rs.booking_status_id = b.registration_status_id",
                    1,
                ],
                [
                    "    ORDER BY wd.report_date ASC;\n"
                    . "\n"
                    . "    DROP TEMPORARY TABLE IF EXISTS tmp_wr_root_arrival;\n"
                    . "    DROP TEMPORARY TABLE IF EXISTS tmp_wr_rm_night;",
                    "    ORDER BY wd.report_date ASC;\n"
                    . "\n"
                    . "    DROP TEMPORARY TABLE IF EXISTS tmp_wr_occ_adults;\n"
                    . "    DROP TEMPORARY TABLE IF EXISTS tmp_wr_root_arrival;\n"
                    . "    DROP TEMPORARY TABLE IF EXISTS tmp_wr_rm_night;",
                    1,
                ],
            ],

            'rpt_arriving_rooms' => [
                [
                    "        FROM chain_walk\n"
                    . "        GROUP BY leaf_id\n"
                    . "    )\n"
                    . "    SELECT result.*",
                    "        FROM chain_walk\n"
                    . "        GROUP BY leaf_id\n"
                    . "    ),\n"
                    . "    ranked_guests AS (\n"
                    . "        SELECT\n"
                    . "            brg.*,\n"
                    . "            ROW_NUMBER() OVER (\n"
                    . "                PARTITION BY brg.booking_room_id\n"
                    . "                ORDER BY brg.is_primary DESC,\n"
                    . "                         CASE brg.status WHEN 1 THEN 0 WHEN 0 THEN 1 WHEN 2 THEN 2 ELSE 3 END,\n"
                    . "                         brg.id ASC\n"
                    . "            ) AS guest_rank\n"
                    . "        FROM booking_room_guests AS brg\n"
                    . "        WHERE brg.status IN (0, 1, 2)\n"
                    . "    )\n"
                    . "    SELECT result.*",
                    1,
                ],
                [
                    "            CASE WHEN brg.is_primary = 1 THEN COALESCE(original.room_number, br.room_number, '') ELSE NULL END AS Room,\n"
                    . "            CASE WHEN brg.is_primary = 1 THEN COALESCE(original_class.code, rc.code) ELSE NULL END AS RoomTypeCode,\n"
                    . "            CASE WHEN brg.is_primary = 1 THEN COALESCE(original_class.name, rc.name) ELSE NULL END AS RoomType,\n"
                    . "            CASE WHEN brg.is_primary = 1 THEN orc.name ELSE NULL END AS RoomTypeOriginal,\n"
                    . "            TRIM(CONCAT_WS(' ', NULLIF(g.title, ''), g.full_name)) AS GuestName,\n"
                    . "            CONCAT(\n"
                    . "                DATE_FORMAT(COALESCE(ca.chain_arrival_date, LEAST(DATE(br.arrival_date), DATE(COALESCE(br.actual_arrival_date, br.arrival_date)))), '%d/%m/%Y'),\n"
                    . "                IF(COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i')) IS NULL, '', CONCAT(' - ', COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i'))))\n"
                    . "            ) AS ArrivalDate,\n"
                    . "            CONCAT(\n"
                    . "                DATE_FORMAT(DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)), '%d/%m/%Y'),\n"
                    . "                IF(CASE WHEN br.status = 2 THEN COALESCE(br.CheckoutTime, br.departure_time) ELSE COALESCE(br.departure_time, br.CheckoutTime) END IS NULL, '', CONCAT(' - ', TIME_FORMAT(CASE WHEN br.status = 2 THEN COALESCE(br.CheckoutTime, br.departure_time) ELSE COALESCE(br.departure_time, br.CheckoutTime) END, '%H:%i')))\n"
                    . "            ) AS DepartureDate,\n"
                    . "            CASE WHEN brg.is_primary = 1 THEN br.extra_bed_qty ELSE NULL END AS ExtraBed,\n"
                    . "            CASE\n"
                    . "                WHEN brg.is_primary = 1 THEN\n"
                    . "                    CASE\n"
                    . "                        WHEN ca.root_id IS NOT NULL AND ca.root_id <> br.id\n"
                    . "                            THEN GREATEST(0, DATEDIFF(DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)), ca.chain_arrival_date))\n"
                    . "                        ELSE br.ActutalNumOfDays\n"
                    . "                    END\n"
                    . "                ELSE NULL\n"
                    . "            END AS RoomNight,\n"
                    . "            CASE\n"
                    . "                WHEN brg.is_primary = 1 THEN\n"
                    . "                    CASE WHEN original.id IS NOT NULL THEN COALESCE(original.adults, 0) ELSE COALESCE(br.adults, 0) END\n"
                    . "                ELSE NULL\n"
                    . "            END AS Adult,\n"
                    . "            CASE\n"
                    . "                WHEN brg.is_primary = 1 THEN\n"
                    . "                    CASE\n"
                    . "                        WHEN original.id IS NOT NULL THEN COALESCE(original.children_qty, 0) + COALESCE(original.babies, 0)\n"
                    . "                        ELSE COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0)\n"
                    . "                    END\n"
                    . "                ELSE NULL\n"
                    . "            END AS Child,\n"
                    . "            CASE\n"
                    . "                WHEN brg.is_primary = 1 THEN CONCAT(\n"
                    . "                    CASE WHEN original.id IS NOT NULL THEN COALESCE(original.adults, 0) ELSE COALESCE(br.adults, 0) END,\n"
                    . "                    ' / ',\n"
                    . "                    CASE\n"
                    . "                        WHEN original.id IS NOT NULL THEN COALESCE(original.children_qty, 0) + COALESCE(original.babies, 0)\n"
                    . "                        ELSE COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0)\n"
                    . "                    END\n"
                    . "                )\n"
                    . "                ELSE NULL\n"
                    . "            END AS AdultChild,\n"
                    . "            CASE\n"
                    . "                WHEN brg.is_primary = 1 AND COALESCE(p_show_room_rate, 1) = 1 THEN\n"
                    . "                    CASE WHEN original.id IS NOT NULL THEN original.rate ELSE br.rate END\n"
                    . "                ELSE NULL\n"
                    . "            END AS Rate,\n"
                    . "            CASE WHEN brg.is_primary = 1 THEN NULLIF(CONCAT_WS(', ',\n"
                    . "                IF(COALESCE(original.breakfast, br.breakfast, brg.breakfast, 0) = 1, 'BF', NULL),\n"
                    . "                NULLIF((\n"
                    . "                    SELECT GROUP_CONCAT(DISTINCT sr.code ORDER BY sr.sort_order, sr.code SEPARATOR ', ')\n"
                    . "                    FROM booking_room_special_requests AS brsr\n"
                    . "                    INNER JOIN special_requests AS sr ON sr.id = brsr.special_request_id\n"
                    . "                    WHERE FIND_IN_SET(brsr.booking_room_id, COALESCE(ca.chain_room_ids, CAST(br.id AS CHAR))) > 0\n"
                    . "                      AND (sr.code <> 'BF' OR COALESCE(original.breakfast, br.breakfast, brg.breakfast, 0) <> 1)\n"
                    . "                ), '')\n"
                    . "            ), '') ELSE NULL END AS Special,\n"
                    . "            b.company_id AS CompanyId,\n"
                    . "            c.name AS Company,\n"
                    . "            COALESCE(NULLIF(TRIM(br.note), ''), b.note, '') AS Note,\n"
                    . "            brg.is_primary AS IsMainGuest,\n"
                    . "            g.guest_type AS GuestType,\n"
                    . "            b.booking_name AS BookingName,\n"
                    . "            COALESCE(original.breakfast, brg.breakfast, br.breakfast) AS Breakfast,\n"
                    . "            g.phone AS Phone,\n"
                    . "            CASE g.gender WHEN 0 THEN 'Nam' WHEN 1 THEN 'Nữ' ELSE 'Khác' END AS Gender,\n"
                    . "            r.orders AS RoomOrder,\n"
                    . "            COALESCE(rs.vietnamese, rs.name) AS BookingStatusName,\n"
                    . "            b.special_requests AS SpecialDangKy\n"
                    . "        FROM booking_rooms AS br\n"
                    . "        INNER JOIN bookings AS b ON b.id = br.booking_id AND b.deleted_at IS NULL\n"
                    . "        INNER JOIN booking_room_guests AS brg ON brg.booking_room_id = br.id AND brg.status IN (0, 1, 2)\n"
                    . "        INNER JOIN guests AS g ON g.id = brg.guest_id\n"
                    . "        INNER JOIN room_classes AS rc ON rc.id = br.room_class_id\n"
                    . "        LEFT JOIN chain_agg AS ca ON ca.leaf_id = br.id\n"
                    . "        LEFT JOIN booking_rooms AS original ON original.id = ca.root_id\n"
                    . "        LEFT JOIN room_classes AS original_class ON original_class.id = original.room_class_id\n"
                    . "        LEFT JOIN room_classes AS orc\n"
                    . "            ON orc.id = CAST(SUBSTRING_INDEX(COALESCE(original.original_room_class_id, br.original_room_class_id), '-', 1) AS UNSIGNED)\n"
                    . "        LEFT JOIN rooms AS r ON r.room_number = COALESCE(original.room_number, br.room_number)\n"
                    . "        LEFT JOIN companies AS c ON c.id = b.company_id\n"
                    . "        LEFT JOIN registration_statuses AS rs ON rs.booking_status_id = b.registration_status_id\n"
                    . "        LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings hs0)\n"
                    . "        WHERE br.deleted_at IS NULL\n"
                    . "          AND br.status IN (0, 1, 2)\n"
                    . "          AND b.status IN (0, 1, 2)\n"
                    . "          AND (rs.id IS NULL OR rs.is_availability = 1)\n"
                    . "          AND COALESCE(r.is_internal, 0) = 0\n"
                    . "          AND (COALESCE(original.room_number, br.room_number) IS NULL OR COALESCE(original.room_number, br.room_number) NOT LIKE '0%')\n"
                    . "          AND COALESCE(ca.chain_arrival_date, LEAST(DATE(br.arrival_date), DATE(COALESCE(br.actual_arrival_date, br.arrival_date)))) BETWEEN p_from_date AND p_to_date\n"
                    . "          AND (COALESCE(p_show_main_guest, 1) = 0 OR brg.is_primary = 1)",
                    "            CASE WHEN brg.guest_rank = 1 THEN COALESCE(original.room_number, br.room_number, '') ELSE NULL END AS Room,\n"
                    . "            CASE WHEN brg.guest_rank = 1 THEN COALESCE(original_class.code, rc.code) ELSE NULL END AS RoomTypeCode,\n"
                    . "            CASE WHEN brg.guest_rank = 1 THEN COALESCE(original_class.name, rc.name) ELSE NULL END AS RoomType,\n"
                    . "            CASE WHEN brg.guest_rank = 1 THEN orc.name ELSE NULL END AS RoomTypeOriginal,\n"
                    . "            TRIM(CONCAT_WS(' ', NULLIF(g.title, ''), g.full_name)) AS GuestName,\n"
                    . "            CONCAT(\n"
                    . "                DATE_FORMAT(COALESCE(ca.chain_arrival_date, LEAST(DATE(br.arrival_date), DATE(COALESCE(br.actual_arrival_date, br.arrival_date)))), '%d/%m/%Y'),\n"
                    . "                IF(COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i')) IS NULL, '', CONCAT(' - ', COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i'))))\n"
                    . "            ) AS ArrivalDate,\n"
                    . "            CONCAT(\n"
                    . "                DATE_FORMAT(DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)), '%d/%m/%Y'),\n"
                    . "                IF(CASE WHEN br.status = 2 THEN COALESCE(br.CheckoutTime, br.departure_time) ELSE COALESCE(br.departure_time, br.CheckoutTime) END IS NULL, '', CONCAT(' - ', TIME_FORMAT(CASE WHEN br.status = 2 THEN COALESCE(br.CheckoutTime, br.departure_time) ELSE COALESCE(br.departure_time, br.CheckoutTime) END, '%H:%i')))\n"
                    . "            ) AS DepartureDate,\n"
                    . "            CASE WHEN brg.guest_rank = 1 THEN br.extra_bed_qty ELSE NULL END AS ExtraBed,\n"
                    . "            CASE\n"
                    . "                WHEN brg.guest_rank = 1 THEN\n"
                    . "                    CASE\n"
                    . "                        WHEN ca.root_id IS NOT NULL AND ca.root_id <> br.id\n"
                    . "                            THEN GREATEST(0, DATEDIFF(DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)), ca.chain_arrival_date))\n"
                    . "                        ELSE br.ActutalNumOfDays\n"
                    . "                    END\n"
                    . "                ELSE NULL\n"
                    . "            END AS RoomNight,\n"
                    . "            CASE\n"
                    . "                WHEN brg.guest_rank = 1 THEN\n"
                    . "                    CASE WHEN original.id IS NOT NULL THEN COALESCE(original.adults, 0) ELSE COALESCE(br.adults, 0) END\n"
                    . "                ELSE NULL\n"
                    . "            END AS Adult,\n"
                    . "            CASE\n"
                    . "                WHEN brg.guest_rank = 1 THEN\n"
                    . "                    CASE\n"
                    . "                        WHEN original.id IS NOT NULL THEN COALESCE(original.children_qty, 0) + COALESCE(original.babies, 0)\n"
                    . "                        ELSE COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0)\n"
                    . "                    END\n"
                    . "                ELSE NULL\n"
                    . "            END AS Child,\n"
                    . "            CASE\n"
                    . "                WHEN brg.guest_rank = 1 THEN CONCAT(\n"
                    . "                    CASE WHEN original.id IS NOT NULL THEN COALESCE(original.adults, 0) ELSE COALESCE(br.adults, 0) END,\n"
                    . "                    ' / ',\n"
                    . "                    CASE\n"
                    . "                        WHEN original.id IS NOT NULL THEN COALESCE(original.children_qty, 0) + COALESCE(original.babies, 0)\n"
                    . "                        ELSE COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0)\n"
                    . "                    END\n"
                    . "                )\n"
                    . "                ELSE NULL\n"
                    . "            END AS AdultChild,\n"
                    . "            CASE\n"
                    . "                WHEN brg.guest_rank = 1 AND COALESCE(p_show_room_rate, 1) = 1 THEN\n"
                    . "                    CASE WHEN original.id IS NOT NULL THEN original.rate ELSE br.rate END\n"
                    . "                ELSE NULL\n"
                    . "            END AS Rate,\n"
                    . "            CASE WHEN brg.guest_rank = 1 THEN NULLIF(CONCAT_WS(', ',\n"
                    . "                IF(COALESCE(original.breakfast, br.breakfast, brg.breakfast, 0) = 1, 'BF', NULL),\n"
                    . "                NULLIF((\n"
                    . "                    SELECT GROUP_CONCAT(DISTINCT sr.code ORDER BY sr.sort_order, sr.code SEPARATOR ', ')\n"
                    . "                    FROM booking_room_special_requests AS brsr\n"
                    . "                    INNER JOIN special_requests AS sr ON sr.id = brsr.special_request_id\n"
                    . "                    WHERE FIND_IN_SET(brsr.booking_room_id, COALESCE(ca.chain_room_ids, CAST(br.id AS CHAR))) > 0\n"
                    . "                      AND (sr.code <> 'BF' OR COALESCE(original.breakfast, br.breakfast, brg.breakfast, 0) <> 1)\n"
                    . "                ), '')\n"
                    . "            ), '') ELSE NULL END AS Special,\n"
                    . "            b.company_id AS CompanyId,\n"
                    . "            c.name AS Company,\n"
                    . "            COALESCE(NULLIF(TRIM(br.note), ''), b.note, '') AS Note,\n"
                    . "            IF(brg.guest_rank = 1, 1, 0) AS IsMainGuest,\n"
                    . "            g.guest_type AS GuestType,\n"
                    . "            b.booking_name AS BookingName,\n"
                    . "            COALESCE(original.breakfast, brg.breakfast, br.breakfast) AS Breakfast,\n"
                    . "            g.phone AS Phone,\n"
                    . "            CASE g.gender WHEN 1 THEN 'Nam' WHEN 2 THEN 'Nữ' ELSE 'Khác' END AS Gender,\n"
                    . "            r.orders AS RoomOrder,\n"
                    . "            COALESCE(rs.vietnamese, rs.name) AS BookingStatusName,\n"
                    . "            b.special_requests AS SpecialDangKy\n"
                    . "        FROM booking_rooms AS br\n"
                    . "        INNER JOIN bookings AS b ON b.id = br.booking_id AND b.deleted_at IS NULL\n"
                    . "        INNER JOIN ranked_guests AS brg ON brg.booking_room_id = br.id\n"
                    . "        INNER JOIN guests AS g ON g.id = brg.guest_id\n"
                    . "        INNER JOIN room_classes AS rc ON rc.id = br.room_class_id\n"
                    . "        LEFT JOIN chain_agg AS ca ON ca.leaf_id = br.id\n"
                    . "        LEFT JOIN booking_rooms AS original ON original.id = ca.root_id\n"
                    . "        LEFT JOIN room_classes AS original_class ON original_class.id = original.room_class_id\n"
                    . "        LEFT JOIN room_classes AS orc\n"
                    . "            ON orc.id = CAST(SUBSTRING_INDEX(COALESCE(original.original_room_class_id, br.original_room_class_id), '-', 1) AS UNSIGNED)\n"
                    . "        LEFT JOIN rooms AS r ON r.room_number = COALESCE(original.room_number, br.room_number)\n"
                    . "        LEFT JOIN companies AS c ON c.id = b.company_id\n"
                    . "        LEFT JOIN registration_statuses AS rs ON rs.booking_status_id = b.registration_status_id\n"
                    . "        LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings hs0)\n"
                    . "        WHERE br.deleted_at IS NULL\n"
                    . "          AND br.status IN (0, 1, 2)\n"
                    . "          AND b.status IN (0, 1, 2)\n"
                    . "          AND (rs.id IS NULL OR rs.is_availability = 1)\n"
                    . "          AND COALESCE(r.is_internal, 0) = 0\n"
                    . "          AND (COALESCE(original.room_number, br.room_number) IS NULL OR COALESCE(original.room_number, br.room_number) NOT LIKE '0%')\n"
                    . "          AND COALESCE(ca.chain_arrival_date, LEAST(DATE(br.arrival_date), DATE(COALESCE(br.actual_arrival_date, br.arrival_date)))) BETWEEN p_from_date AND p_to_date\n"
                    . "          AND (COALESCE(p_show_main_guest, 1) = 0 OR brg.guest_rank = 1)",
                    1,
                ],
                [
                    "            CASE bc.gender WHEN 0 THEN 'Nam' WHEN 1 THEN 'Nữ' ELSE 'Khác' END AS Gender,",
                    "            CASE bc.gender WHEN 1 THEN 'Nam' WHEN 2 THEN 'Nữ' ELSE 'Khác' END AS Gender,",
                    1,
                ],
            ],

            'rpt_departing_rooms' => [
                [
                    "        FROM chain_walk\n"
                    . "        GROUP BY leaf_id\n"
                    . "    )\n"
                    . "    SELECT\n"
                    . "        base.*,",
                    "        FROM chain_walk\n"
                    . "        GROUP BY leaf_id\n"
                    . "    ),\n"
                    . "    ranked_guests AS (\n"
                    . "        SELECT\n"
                    . "            brg.*,\n"
                    . "            ROW_NUMBER() OVER (\n"
                    . "                PARTITION BY brg.booking_room_id\n"
                    . "                ORDER BY brg.is_primary DESC,\n"
                    . "                         CASE brg.status WHEN 1 THEN 0 WHEN 0 THEN 1 WHEN 2 THEN 2 ELSE 3 END,\n"
                    . "                         brg.id ASC\n"
                    . "            ) AS guest_rank\n"
                    . "        FROM booking_room_guests AS brg\n"
                    . "        INNER JOIN booking_rooms AS br_g ON br_g.id = brg.booking_room_id AND br_g.deleted_at IS NULL\n"
                    . "        WHERE brg.status IN (0, 1, 2)\n"
                    . "          AND (brg.actual_checkout_date IS NULL OR DATE(brg.actual_checkout_date) >= DATE(COALESCE(br_g.CheckoutDate, DATE_ADD(br_g.arrival_date, INTERVAL COALESCE(br_g.ActutalNumOfDays, 0) DAY), br_g.departure_date)))\n"
                    . "    )\n"
                    . "    SELECT\n"
                    . "        base.*,",
                    1,
                ],
                [
                    "            CASE WHEN brg.is_primary = 1 THEN COALESCE(br.room_number, '') ELSE NULL END AS Room,\n"
                    . "            CASE WHEN brg.is_primary = 1 THEN rc.code ELSE NULL END AS RoomTypeCode,\n"
                    . "            CASE WHEN brg.is_primary = 1 THEN rc.name ELSE NULL END AS RoomType,\n"
                    . "            rc.code AS SummaryRoomTypeCode,\n"
                    . "            CASE WHEN brg.is_primary = 1 THEN orc.name ELSE NULL END AS RoomTypeOriginal,\n"
                    . "            TRIM(CONCAT_WS(' ', NULLIF(g.title, ''), g.full_name)) AS GuestName,\n"
                    . "            CONCAT(\n"
                    . "                DATE_FORMAT(COALESCE(ca.chain_arrival_date, br.arrival_date), '%d/%m/%Y'),\n"
                    . "                IF(COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i')) IS NULL, '', CONCAT(' - ', COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i'))))\n"
                    . "            ) AS ArrivalDate,\n"
                    . "            CONCAT(\n"
                    . "                DATE_FORMAT(DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)), '%d/%m/%Y'),\n"
                    . "                IF(CASE WHEN br.status = 2 THEN COALESCE(br.CheckoutTime, br.departure_time) ELSE COALESCE(br.departure_time, br.CheckoutTime) END IS NULL, '', CONCAT(' - ', TIME_FORMAT(CASE WHEN br.status = 2 THEN COALESCE(br.CheckoutTime, br.departure_time) ELSE COALESCE(br.departure_time, br.CheckoutTime) END, '%H:%i')))\n"
                    . "            ) AS DepartureDate,\n"
                    . "            CASE WHEN brg.is_primary = 1 THEN br.extra_bed_qty ELSE NULL END AS ExtraBed,\n"
                    . "            CASE\n"
                    . "                WHEN brg.is_primary = 1 AND COALESCE(p_show_room_rate, 1) = 1\n"
                    . "                    THEN br.extra_bed_rate\n"
                    . "                ELSE NULL\n"
                    . "            END AS ExtraBedRate,\n"
                    . "            CASE\n"
                    . "                WHEN brg.is_primary = 1 THEN\n"
                    . "                    CASE\n"
                    . "                        WHEN ca.root_id IS NOT NULL AND ca.root_id <> br.id\n"
                    . "                            THEN GREATEST(0, DATEDIFF(DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)), ca.chain_arrival_date))\n"
                    . "                        ELSE br.ActutalNumOfDays\n"
                    . "                    END\n"
                    . "                ELSE NULL\n"
                    . "            END AS RoomNight,\n"
                    . "            CASE WHEN brg.is_primary = 1 THEN COALESCE(br.adults, 0) ELSE NULL END AS Adult,\n"
                    . "            CASE WHEN brg.is_primary = 1 THEN COALESCE(br.babies, 0) ELSE NULL END AS Infant,\n"
                    . "            CASE WHEN brg.is_primary = 1 THEN COALESCE(br.children_qty, 0) ELSE NULL END AS Child,\n"
                    . "            CASE WHEN brg.is_primary = 1 THEN COALESCE(br.babies, 0) + COALESCE(br.children_qty, 0) ELSE NULL END AS InfantChild,\n"
                    . "            CASE\n"
                    . "                WHEN brg.is_primary = 1\n"
                    . "                    THEN CONCAT(COALESCE(br.adults, 0), ' / ', COALESCE(br.babies, 0) + COALESCE(br.children_qty, 0))\n"
                    . "                ELSE NULL\n"
                    . "            END AS AdultInfantChild,\n"
                    . "            CASE\n"
                    . "                WHEN brg.is_primary = 1 AND COALESCE(p_show_room_rate, 1) = 1 THEN br.rate\n"
                    . "                ELSE NULL\n"
                    . "            END AS Rate,\n"
                    . "            CASE\n"
                    . "                WHEN brg.is_primary = 1\n"
                    . "                    AND COALESCE(p_show_room_rate, 1) = 1\n"
                    . "                    AND COALESCE(p_show_services_amount, 1) = 1\n"
                    . "                THEN (\n"
                    . "                    SELECT COALESCE(SUM(sb.Amount), 0)\n"
                    . "                    FROM service_bills AS sb\n"
                    . "                    WHERE COALESCE(NULLIF(TRIM(sb.RentalRoomId2), ''), sb.RentalRoomId1) = br.id\n"
                    . "                      AND COALESCE(sb.Edit, 0) = 0\n"
                    . "                      AND COALESCE(sb.Status, 1) <> 3\n"
                    . "                      AND sb.ServiceId <> 'RM'\n"
                    . "                )\n"
                    . "                ELSE NULL\n"
                    . "            END AS AmountServices,\n"
                    . "            CASE WHEN brg.is_primary = 1 THEN NULLIF(CONCAT_WS(', ',\n"
                    . "                IF(COALESCE(br.breakfast, original.breakfast, brg.breakfast, 0) = 1, 'BF', NULL),\n"
                    . "                NULLIF((\n"
                    . "                    SELECT GROUP_CONCAT(DISTINCT sr.code ORDER BY sr.sort_order, sr.code SEPARATOR ', ')\n"
                    . "                    FROM booking_room_special_requests AS brsr\n"
                    . "                    INNER JOIN special_requests AS sr ON sr.id = brsr.special_request_id\n"
                    . "                    WHERE FIND_IN_SET(brsr.booking_room_id, COALESCE(ca.chain_room_ids, CAST(br.id AS CHAR))) > 0\n"
                    . "                      AND (sr.code <> 'BF' OR COALESCE(br.breakfast, original.breakfast, brg.breakfast, 0) <> 1)\n"
                    . "                ), '')\n"
                    . "            ), '') ELSE NULL END AS Special,\n"
                    . "            b.company_id AS CompanyId,\n"
                    . "            c.name AS Company,\n"
                    . "            COALESCE(br.note, b.note) AS Note,\n"
                    . "            brg.is_primary AS IsMainGuest,\n"
                    . "            g.guest_type AS GuestType,\n"
                    . "            b.booking_name AS BookingName,\n"
                    . "            COALESCE(brg.breakfast, br.breakfast) AS Breakfast,\n"
                    . "            g.phone AS Phone,\n"
                    . "            CASE g.gender WHEN 0 THEN 'Nam' WHEN 1 THEN 'Nữ' ELSE 'Khác' END AS Gender,\n"
                    . "            r.orders AS RoomOrder,\n"
                    . "            COALESCE(rs.vietnamese, rs.name) AS BookingStatusName,\n"
                    . "            b.special_requests AS SpecialDangKy,\n"
                    . "            CASE WHEN brg.is_primary = 1 THEN 1 ELSE 0 END AS RoomQuantity\n"
                    . "        FROM booking_rooms AS br\n"
                    . "        INNER JOIN bookings AS b ON b.id = br.booking_id AND b.deleted_at IS NULL\n"
                    . "        INNER JOIN booking_room_guests AS brg\n"
                    . "            ON brg.booking_room_id = br.id\n"
                    . "           AND brg.status IN (0, 1, 2)\n"
                    . "           AND (brg.actual_checkout_date IS NULL OR DATE(brg.actual_checkout_date) >= DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)))\n"
                    . "        INNER JOIN guests AS g ON g.id = brg.guest_id\n"
                    . "        INNER JOIN room_classes AS rc ON rc.id = br.room_class_id\n"
                    . "        LEFT JOIN chain_agg AS ca ON ca.leaf_id = br.id\n"
                    . "        LEFT JOIN booking_rooms AS original ON original.id = ca.root_id\n"
                    . "        LEFT JOIN room_classes AS orc\n"
                    . "            ON orc.id = CAST(SUBSTRING_INDEX(br.original_room_class_id, '-', 1) AS UNSIGNED)\n"
                    . "        LEFT JOIN rooms AS r ON r.room_number = br.room_number\n"
                    . "        LEFT JOIN companies AS c ON c.id = b.company_id\n"
                    . "        LEFT JOIN registration_statuses AS rs ON rs.booking_status_id = b.registration_status_id\n"
                    . "        LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings hs0)\n"
                    . "        WHERE br.deleted_at IS NULL\n"
                    . "          AND br.status IN (0, 1, 2)\n"
                    . "          AND b.status IN (0, 1, 2)\n"
                    . "          AND (rs.id IS NULL OR rs.is_availability = 1)\n"
                    . "          AND DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)) BETWEEN p_from_date AND p_to_date\n"
                    . "          AND (COALESCE(p_show_main_guest, 1) = 0 OR brg.is_primary = 1)",
                    "            CASE WHEN brg.guest_rank = 1 THEN COALESCE(br.room_number, '') ELSE NULL END AS Room,\n"
                    . "            CASE WHEN brg.guest_rank = 1 THEN rc.code ELSE NULL END AS RoomTypeCode,\n"
                    . "            CASE WHEN brg.guest_rank = 1 THEN rc.name ELSE NULL END AS RoomType,\n"
                    . "            rc.code AS SummaryRoomTypeCode,\n"
                    . "            CASE WHEN brg.guest_rank = 1 THEN orc.name ELSE NULL END AS RoomTypeOriginal,\n"
                    . "            TRIM(CONCAT_WS(' ', NULLIF(g.title, ''), g.full_name)) AS GuestName,\n"
                    . "            CONCAT(\n"
                    . "                DATE_FORMAT(COALESCE(ca.chain_arrival_date, br.arrival_date), '%d/%m/%Y'),\n"
                    . "                IF(COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i')) IS NULL, '', CONCAT(' - ', COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i'))))\n"
                    . "            ) AS ArrivalDate,\n"
                    . "            CONCAT(\n"
                    . "                DATE_FORMAT(DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)), '%d/%m/%Y'),\n"
                    . "                IF(CASE WHEN br.status = 2 THEN COALESCE(br.CheckoutTime, br.departure_time) ELSE COALESCE(br.departure_time, br.CheckoutTime) END IS NULL, '', CONCAT(' - ', TIME_FORMAT(CASE WHEN br.status = 2 THEN COALESCE(br.CheckoutTime, br.departure_time) ELSE COALESCE(br.departure_time, br.CheckoutTime) END, '%H:%i')))\n"
                    . "            ) AS DepartureDate,\n"
                    . "            CASE WHEN brg.guest_rank = 1 THEN br.extra_bed_qty ELSE NULL END AS ExtraBed,\n"
                    . "            CASE\n"
                    . "                WHEN brg.guest_rank = 1 AND COALESCE(p_show_room_rate, 1) = 1\n"
                    . "                    THEN br.extra_bed_rate\n"
                    . "                ELSE NULL\n"
                    . "            END AS ExtraBedRate,\n"
                    . "            CASE\n"
                    . "                WHEN brg.guest_rank = 1 THEN\n"
                    . "                    CASE\n"
                    . "                        WHEN ca.root_id IS NOT NULL AND ca.root_id <> br.id\n"
                    . "                            THEN GREATEST(0, DATEDIFF(DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)), ca.chain_arrival_date))\n"
                    . "                        ELSE br.ActutalNumOfDays\n"
                    . "                    END\n"
                    . "                ELSE NULL\n"
                    . "            END AS RoomNight,\n"
                    . "            CASE WHEN brg.guest_rank = 1 THEN COALESCE(br.adults, 0) ELSE NULL END AS Adult,\n"
                    . "            CASE WHEN brg.guest_rank = 1 THEN COALESCE(br.babies, 0) ELSE NULL END AS Infant,\n"
                    . "            CASE WHEN brg.guest_rank = 1 THEN COALESCE(br.children_qty, 0) ELSE NULL END AS Child,\n"
                    . "            CASE WHEN brg.guest_rank = 1 THEN COALESCE(br.babies, 0) + COALESCE(br.children_qty, 0) ELSE NULL END AS InfantChild,\n"
                    . "            CASE\n"
                    . "                WHEN brg.guest_rank = 1\n"
                    . "                    THEN CONCAT(COALESCE(br.adults, 0), ' / ', COALESCE(br.babies, 0) + COALESCE(br.children_qty, 0))\n"
                    . "                ELSE NULL\n"
                    . "            END AS AdultInfantChild,\n"
                    . "            CASE\n"
                    . "                WHEN brg.guest_rank = 1 AND COALESCE(p_show_room_rate, 1) = 1 THEN br.rate\n"
                    . "                ELSE NULL\n"
                    . "            END AS Rate,\n"
                    . "            CASE\n"
                    . "                WHEN brg.guest_rank = 1\n"
                    . "                    AND COALESCE(p_show_room_rate, 1) = 1\n"
                    . "                    AND COALESCE(p_show_services_amount, 1) = 1\n"
                    . "                THEN (\n"
                    . "                    SELECT COALESCE(SUM(sb.Amount), 0)\n"
                    . "                    FROM service_bills AS sb\n"
                    . "                    WHERE COALESCE(NULLIF(TRIM(sb.RentalRoomId2), ''), sb.RentalRoomId1) = br.id\n"
                    . "                      AND COALESCE(sb.Edit, 0) = 0\n"
                    . "                      AND COALESCE(sb.Status, 1) <> 3\n"
                    . "                      AND sb.ServiceId <> 'RM'\n"
                    . "                )\n"
                    . "                ELSE NULL\n"
                    . "            END AS AmountServices,\n"
                    . "            CASE WHEN brg.guest_rank = 1 THEN NULLIF(CONCAT_WS(', ',\n"
                    . "                IF(COALESCE(br.breakfast, original.breakfast, brg.breakfast, 0) = 1, 'BF', NULL),\n"
                    . "                NULLIF((\n"
                    . "                    SELECT GROUP_CONCAT(DISTINCT sr.code ORDER BY sr.sort_order, sr.code SEPARATOR ', ')\n"
                    . "                    FROM booking_room_special_requests AS brsr\n"
                    . "                    INNER JOIN special_requests AS sr ON sr.id = brsr.special_request_id\n"
                    . "                    WHERE FIND_IN_SET(brsr.booking_room_id, COALESCE(ca.chain_room_ids, CAST(br.id AS CHAR))) > 0\n"
                    . "                      AND (sr.code <> 'BF' OR COALESCE(br.breakfast, original.breakfast, brg.breakfast, 0) <> 1)\n"
                    . "                ), '')\n"
                    . "            ), '') ELSE NULL END AS Special,\n"
                    . "            b.company_id AS CompanyId,\n"
                    . "            c.name AS Company,\n"
                    . "            COALESCE(br.note, b.note) AS Note,\n"
                    . "            IF(brg.guest_rank = 1, 1, 0) AS IsMainGuest,\n"
                    . "            g.guest_type AS GuestType,\n"
                    . "            b.booking_name AS BookingName,\n"
                    . "            COALESCE(brg.breakfast, br.breakfast) AS Breakfast,\n"
                    . "            g.phone AS Phone,\n"
                    . "            CASE g.gender WHEN 1 THEN 'Nam' WHEN 2 THEN 'Nữ' ELSE 'Khác' END AS Gender,\n"
                    . "            r.orders AS RoomOrder,\n"
                    . "            COALESCE(rs.vietnamese, rs.name) AS BookingStatusName,\n"
                    . "            b.special_requests AS SpecialDangKy,\n"
                    . "            CASE WHEN brg.guest_rank = 1 THEN 1 ELSE 0 END AS RoomQuantity\n"
                    . "        FROM booking_rooms AS br\n"
                    . "        INNER JOIN bookings AS b ON b.id = br.booking_id AND b.deleted_at IS NULL\n"
                    . "        INNER JOIN ranked_guests AS brg ON brg.booking_room_id = br.id\n"
                    . "        INNER JOIN guests AS g ON g.id = brg.guest_id\n"
                    . "        INNER JOIN room_classes AS rc ON rc.id = br.room_class_id\n"
                    . "        LEFT JOIN chain_agg AS ca ON ca.leaf_id = br.id\n"
                    . "        LEFT JOIN booking_rooms AS original ON original.id = ca.root_id\n"
                    . "        LEFT JOIN room_classes AS orc\n"
                    . "            ON orc.id = CAST(SUBSTRING_INDEX(br.original_room_class_id, '-', 1) AS UNSIGNED)\n"
                    . "        LEFT JOIN rooms AS r ON r.room_number = br.room_number\n"
                    . "        LEFT JOIN companies AS c ON c.id = b.company_id\n"
                    . "        LEFT JOIN registration_statuses AS rs ON rs.booking_status_id = b.registration_status_id\n"
                    . "        LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings hs0)\n"
                    . "        WHERE br.deleted_at IS NULL\n"
                    . "          AND br.status IN (0, 1, 2)\n"
                    . "          AND b.status IN (0, 1, 2)\n"
                    . "          AND (rs.id IS NULL OR rs.is_availability = 1)\n"
                    . "          AND DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)) BETWEEN p_from_date AND p_to_date\n"
                    . "          AND (COALESCE(p_show_main_guest, 1) = 0 OR brg.guest_rank = 1)",
                    1,
                ],
                [
                    "            CASE bc.gender WHEN 0 THEN 'Nam' WHEN 1 THEN 'Nữ' ELSE 'Khác' END AS Gender,",
                    "            CASE bc.gender WHEN 1 THEN 'Nam' WHEN 2 THEN 'Nữ' ELSE 'Khác' END AS Gender,",
                    1,
                ],
            ],

            'rpt_complimentary_rooms' => [
                [
                    "               MAX(CASE WHEN UPPER(COALESCE(p.payment_method_id, '')) = 'CL'\n"
                    . "                          OR COALESCE(pm.is_free, 0) = 1 THEN 1 ELSE 0 END) AS has_free_payment,\n"
                    . "               1 AS has_room_night\n"
                    . "        FROM service_bills sb\n"
                    . "        INNER JOIN room_night_bills rnb ON rnb.bill_id = sb.Ma AND rnb.is_room_night = 1\n"
                    . "        LEFT JOIN payments p ON p.id = sb.PaymentId\n"
                    . "        LEFT JOIN payment_methods pm ON pm.code = p.payment_method_id\n"
                    . "        WHERE sb.ServiceId = 'RM'\n"
                    . "          AND COALESCE(sb.Edit, 0) = 0\n"
                    . "          AND sb.Date >= p_from_date",
                    "               MAX(CASE\n"
                    . "                   WHEN sb.PaymentId IS NOT NULL\n"
                    . "                    AND EXISTS (\n"
                    . "                        SELECT 1\n"
                    . "                        FROM payments p\n"
                    . "                        LEFT JOIN payment_methods pm ON pm.code = p.payment_method_id\n"
                    . "                        WHERE (p.payment_id = sb.PaymentId OR (p.legacy_id IS NOT NULL AND p.legacy_id = sb.PaymentId))\n"
                    . "                          AND COALESCE(p.edit_flag, 0) = 0\n"
                    . "                          AND COALESCE(p.status, 1) NOT IN (3, 4)\n"
                    . "                          AND p.deleted_at IS NULL\n"
                    . "                          AND (UPPER(COALESCE(p.payment_method_id, '')) = 'CL' OR COALESCE(pm.is_free, 0) = 1)\n"
                    . "                    )\n"
                    . "                   THEN 1 ELSE 0\n"
                    . "               END) AS has_free_payment,\n"
                    . "               1 AS has_room_night\n"
                    . "        FROM service_bills sb\n"
                    . "        INNER JOIN room_night_bills rnb ON rnb.bill_id = sb.Ma AND rnb.is_room_night = 1\n"
                    . "        WHERE sb.ServiceId = 'RM'\n"
                    . "          AND COALESCE(sb.Edit, 0) = 0\n"
                    . "          AND COALESCE(sb.Status, 1) <> 3\n"
                    . "          AND sb.Date >= p_from_date",
                    1,
                ],
                [
                    "           COALESCE(e.booking_name, '') AS BookingName,\n"
                    . "           COALESCE(NULLIF(TRIM(CONCAT_WS(' ', NULLIF(g.title, ''), g.full_name)), ''), e.booking_name, '') AS GuestName,\n"
                    . "           e.room_number AS Room,",
                    "           COALESCE(e.booking_name, '') AS BookingName,\n"
                    . "           COALESCE(\n"
                    . "               (\n"
                    . "                   SELECT NULLIF(TRIM(CONCAT_WS(' ', NULLIF(g0.title, ''), g0.full_name)), '')\n"
                    . "                   FROM booking_room_guests brg0\n"
                    . "                   INNER JOIN guests g0 ON g0.id = brg0.guest_id\n"
                    . "                   WHERE brg0.booking_room_id = e.id\n"
                    . "                     AND brg0.status IN (0, 1, 2, 4, 100)\n"
                    . "                   ORDER BY brg0.is_primary DESC,\n"
                    . "                            CASE brg0.status WHEN 1 THEN 0 WHEN 0 THEN 1 WHEN 2 THEN 2 ELSE 3 END,\n"
                    . "                            brg0.id ASC\n"
                    . "                   LIMIT 1\n"
                    . "               ),\n"
                    . "               e.booking_name,\n"
                    . "               ''\n"
                    . "           ) AS GuestName,\n"
                    . "           e.room_number AS Room,",
                    1,
                ],
                [
                    "    LEFT JOIN room_classes rc ON rc.id = e.room_class_id\n"
                    . "    LEFT JOIN booking_room_guests brg ON brg.booking_room_id = e.id\n"
                    . "        AND brg.is_primary = 1 AND brg.status IN (0, 1, 2, 4, 100)\n"
                    . "    LEFT JOIN guests g ON g.id = brg.guest_id\n"
                    . "    LEFT JOIN companies c ON c.id = e.company_id",
                    "    LEFT JOIN room_classes rc ON rc.id = e.room_class_id\n"
                    . "    LEFT JOIN companies c ON c.id = e.company_id",
                    1,
                ],
            ],

            'rpt_vip_guests' => [
                [
                    "        COALESCE(gt.id, CAST(g.guest_type AS UNSIGNED), 0) AS GuestTypeId,",
                    "        COALESCE(gt.id, CASE WHEN TRIM(COALESCE(g.guest_type, '')) REGEXP '^[0-9]+$' THEN CAST(TRIM(g.guest_type) AS UNSIGNED) ELSE 0 END, 0) AS GuestTypeId,",
                    1,
                ],
                [
                    "    LEFT JOIN guest_types AS gt\n"
                    . "        ON gt.id = g.guest_type\n"
                    . "        OR gt.code = g.guest_type\n"
                    . "        OR gt.name = g.guest_type",
                    "    LEFT JOIN guest_types AS gt\n"
                    . "        ON CAST(gt.id AS CHAR) COLLATE utf8mb4_unicode_ci = TRIM(g.guest_type)\n"
                    . "        OR gt.code = TRIM(g.guest_type)\n"
                    . "        OR gt.name = TRIM(g.guest_type)",
                    1,
                ],
                [
                    "    WHERE COALESCE(r.is_internal, 0) = 0\n"
                    . "      AND (r.room_number IS NULL OR r.room_number NOT LIKE '0%')\n"
                    . "      AND (brg.status IS NULL OR brg.status <> 3)\n"
                    . "      AND (gt.code IS NULL OR gt.code <> 'RegularGuest')\n"
                    . "      AND COALESCE(g.guest_type, '') <> '6'\n"
                    . "      AND (\n"
                    . "          gt.code LIKE '%VIP%'\n"
                    . "          OR gt.name LIKE '%VIP%'\n"
                    . "          OR g.guest_type LIKE '%VIP%'\n"
                    . "          OR g.guest_type IN ('1', '2', '3', '4')\n"
                    . "      )\n"
                    . "      AND (\n"
                    . "          COALESCE(p_guest_type, 0) = 0\n"
                    . "          OR gt.id = p_guest_type\n"
                    . "          OR gt.code = CONCAT('VIP', p_guest_type)\n"
                    . "          OR gt.code = CONCAT('VIP ', p_guest_type)\n"
                    . "          OR g.guest_type = CAST(p_guest_type AS CHAR)\n"
                    . "      )",
                    "    WHERE COALESCE(r.is_internal, 0) = 0\n"
                    . "      AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')\n"
                    . "      AND (br.status = 3 OR COALESCE(brg.status, 0) <> 3)\n"
                    . "      AND (\n"
                    . "          (gt.id IS NOT NULL AND (\n"
                    . "              UPPER(COALESCE(gt.code, '')) LIKE '%VIP%'\n"
                    . "              OR UPPER(COALESCE(gt.name, '')) LIKE '%VIP%'\n"
                    . "          ))\n"
                    . "          OR (gt.id IS NULL AND (\n"
                    . "              UPPER(COALESCE(g.guest_type, '')) LIKE '%VIP%'\n"
                    . "              OR (\n"
                    . "                  TRIM(COALESCE(g.guest_type, '')) IN ('1', '2', '3', '4')\n"
                    . "                  AND NOT EXISTS (SELECT 1 FROM guest_types gt_chk WHERE CAST(gt_chk.id AS CHAR) COLLATE utf8mb4_unicode_ci = TRIM(g.guest_type))\n"
                    . "              )\n"
                    . "          ))\n"
                    . "      )\n"
                    . "      AND (\n"
                    . "          COALESCE(p_guest_type, 0) = 0\n"
                    . "          OR gt.id = p_guest_type\n"
                    . "          OR (\n"
                    . "              gt.id IS NULL\n"
                    . "              AND (\n"
                    . "                  TRIM(COALESCE(g.guest_type, '')) = CAST(p_guest_type AS CHAR) COLLATE utf8mb4_unicode_ci\n"
                    . "                  OR UPPER(TRIM(COALESCE(g.guest_type, ''))) = CONCAT('VIP', p_guest_type) COLLATE utf8mb4_unicode_ci\n"
                    . "                  OR UPPER(TRIM(COALESCE(g.guest_type, ''))) = CONCAT('VIP ', p_guest_type) COLLATE utf8mb4_unicode_ci\n"
                    . "              )\n"
                    . "          )\n"
                    . "          OR (\n"
                    . "              NOT EXISTS (SELECT 1 FROM guest_types gt_param WHERE gt_param.id = p_guest_type)\n"
                    . "              AND (\n"
                    . "                  UPPER(COALESCE(gt.code, '')) = CONCAT('VIP', p_guest_type) COLLATE utf8mb4_unicode_ci\n"
                    . "                  OR UPPER(COALESCE(gt.code, '')) = CONCAT('VIP ', p_guest_type) COLLATE utf8mb4_unicode_ci\n"
                    . "                  OR UPPER(COALESCE(gt.name, '')) = CONCAT('VIP ', p_guest_type) COLLATE utf8mb4_unicode_ci\n"
                    . "              )\n"
                    . "          )\n"
                    . "      )",
                    1,
                ],
                [
                    "        GuestName ASC,\n"
                    . "        ArrivalDate ASC;",
                    "        GuestName ASC,\n"
                    . "        COALESCE(brg.actual_arrival_date, br.arrival_date) ASC;",
                    1,
                ],
            ],
        ];
    }

    /**
     * @return array<string, array<int, array{0: string, 1: string, 2: int}>>
     */
    private function cluster2Patches(): array
    {
        $coShared = [
            [
                "               s0.room_qty, s0.guest_qty, s0.room_night, s0.guest_night, s0.foc_room_nights, s0.hu_room_nights,\n",
                "               s0.room_qty, s0.adult_qty AS guest_qty, s0.room_night, s0.adult_night AS guest_night, s0.child_qty, s0.child_night,\n"
                . "               s0.foc_room_nights, s0.hu_room_nights,\n",
                1,
            ],
            [
                "                       COALESCE(rnb.adult, br.adults, 0) + COALESCE(rnb.child, br.children_qty, 0) AS guests,\n"
                . "                       COALESCE(br.adults, 0) + COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0) AS room_guests,\n",
                "                       COALESCE(rnb.adult, br.adults, 0) AS guests,\n"
                . "                       COALESCE(rnb.child, br.children_qty, 0) + COALESCE(br.babies, 0) AS child_guests,\n"
                . "                       COALESCE(br.adults, 0) AS room_guests,\n"
                . "                       COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0) AS room_child_guests,\n",
                1,
            ],
            [
                "                       COALESCE(br.adults, 0) + COALESCE(br.children_qty, 0) AS guests,\n"
                . "                       COALESCE(br.adults, 0) + COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0) AS room_guests,\n",
                "                       COALESCE(br.adults, 0) AS guests,\n"
                . "                       COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0) AS child_guests,\n"
                . "                       COALESCE(br.adults, 0) AS room_guests,\n"
                . "                       COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0) AS room_child_guests,\n",
                1,
            ],
            [
                '                room_night INT, guest_night INT, room_guests INT, foc INT, hu INT,',
                '                room_night INT, guest_night INT, room_guests INT, child_night INT, room_child_guests INT, foc INT, hu INT,',
                1,
            ],
            [
                "                   y.is_night, y.is_night * y.guests, y.room_guests,\n",
                "                   y.is_night, y.is_night * y.guests, y.room_guests, y.is_night * y.child_guests, y.room_child_guests,\n",
                1,
            ],
            [
                "                   e.rm_part, e.rm_part * e.guests, e.room_guests,\n",
                "                   e.rm_part, e.rm_part * e.guests, e.room_guests, e.rm_part * e.child_guests, e.room_child_guests,\n",
                1,
            ],
            [
                "OR b.sales_person COLLATE utf8mb4_unicode_ci = p_user_sale OR b.created_by COLLATE utf8mb4_unicode_ci = p_user_sale)",
                "OR COALESCE(NULLIF(b.sales_person, ''), b.created_by) COLLATE utf8mb4_unicode_ci = p_user_sale)",
                1,
            ],
        ];

        $siOldLink = "                      p.invoice_id = bh.id\n"
            . "                      OR (bh.legacy_id IS NOT NULL AND p.invoice_id = bh.legacy_id)\n"
            . "                      OR (\n"
            . "                          COALESCE(p.invoice_id, 0) = 0 AND (\n"
            . "                              (bh.legacy_payment_id IS NOT NULL AND p.payment_id = bh.legacy_payment_id)\n"
            . "                              OR (NULLIF(TRIM(bh.payment_code), '') IS NOT NULL AND CAST(p.payment_id AS CHAR) = TRIM(bh.payment_code))\n"
            . "                              OR (bh.payment_id IS NOT NULL AND p.id = bh.payment_id)\n"
            . "                              OR (bh.legacy_payment_id IS NOT NULL AND p.id = bh.legacy_payment_id)\n"
            . "                          )\n"
            . "                      )";

        $siNewLink = "                      p.invoice_id = bh.id\n"
            . "                      OR (bh.legacy_id IS NOT NULL AND p.invoice_id = bh.legacy_id)\n"
            . "                      OR (\n"
            . "                          NOT EXISTS (\n"
            . "                              SELECT 1 FROM payments p_inv\n"
            . "                              WHERE (p_inv.invoice_id = bh.id OR (bh.legacy_id IS NOT NULL AND p_inv.invoice_id = bh.legacy_id))\n"
            . "                                AND COALESCE(p_inv.edit_flag, 0) = 0 AND p_inv.deleted_at IS NULL AND COALESCE(p_inv.status, 0) NOT IN (3, 4)\n"
            . "                          )\n"
            . "                          AND (\n"
            . "                              (bh.legacy_payment_id IS NOT NULL AND p.payment_id = bh.legacy_payment_id)\n"
            . "                              OR (NULLIF(TRIM(bh.payment_code), '') IS NOT NULL AND CAST(p.payment_id AS CHAR) = TRIM(bh.payment_code))\n"
            . "                              OR (bh.payment_id IS NOT NULL AND p.payment_id = bh.payment_id)\n"
            . "                              OR (bh.payment_id IS NOT NULL AND p.id = bh.payment_id AND NOT EXISTS (SELECT 1 FROM payments p_chk WHERE p_chk.payment_id = bh.payment_id))\n"
            . "                          )\n"
            . "                      )";

        $siOldLinkFirst = "                          p.invoice_id = bh.id\n"
            . "                          OR (bh.legacy_id IS NOT NULL AND p.invoice_id = bh.legacy_id)\n"
            . "                          OR (\n"
            . "                          COALESCE(p.invoice_id, 0) = 0 AND (\n"
            . "                              (bh.legacy_payment_id IS NOT NULL AND p.payment_id = bh.legacy_payment_id)\n"
            . "                              OR (NULLIF(TRIM(bh.payment_code), '') IS NOT NULL AND CAST(p.payment_id AS CHAR) = TRIM(bh.payment_code))\n"
            . "                              OR (bh.payment_id IS NOT NULL AND p.id = bh.payment_id)\n"
            . "                              OR (bh.legacy_payment_id IS NOT NULL AND p.id = bh.legacy_payment_id)\n"
            . "                          )\n"
            . "                          )";

        $siNewLinkFirst = "                          p.invoice_id = bh.id\n"
            . "                          OR (bh.legacy_id IS NOT NULL AND p.invoice_id = bh.legacy_id)\n"
            . "                          OR (\n"
            . "                              NOT EXISTS (\n"
            . "                                  SELECT 1 FROM payments p_inv\n"
            . "                                  WHERE (p_inv.invoice_id = bh.id OR (bh.legacy_id IS NOT NULL AND p_inv.invoice_id = bh.legacy_id))\n"
            . "                                    AND COALESCE(p_inv.edit_flag, 0) = 0 AND p_inv.deleted_at IS NULL AND COALESCE(p_inv.status, 0) NOT IN (3, 4)\n"
            . "                              )\n"
            . "                              AND (\n"
            . "                                  (bh.legacy_payment_id IS NOT NULL AND p.payment_id = bh.legacy_payment_id)\n"
            . "                                  OR (NULLIF(TRIM(bh.payment_code), '') IS NOT NULL AND CAST(p.payment_id AS CHAR) = TRIM(bh.payment_code))\n"
            . "                                  OR (bh.payment_id IS NOT NULL AND p.payment_id = bh.payment_id)\n"
            . "                                  OR (bh.payment_id IS NOT NULL AND p.id = bh.payment_id AND NOT EXISTS (SELECT 1 FROM payments p_chk WHERE p_chk.payment_id = bh.payment_id))\n"
            . "                              )\n"
            . "                          )";

        return [
            'rpt_company_occupancy' => [
                ...$coShared,
                [
                    "        TotalByDate DECIMAL(18,4), OriginalTotal DECIMAL(18,4), RoomAvailable INT, AvgIncludeOther TINYINT\n",
                    "        TotalByDate DECIMAL(18,4), OriginalTotal DECIMAL(18,4), RoomAvailable INT, AvgIncludeOther TINYINT, ChildQty INT, ChildNight INT\n",
                    1,
                ],
                [
                    "           s.original_total,\n           d.room_available, d.average_room_rate_include_other_revenue\n",
                    "           s.original_total,\n           d.room_available, d.average_room_rate_include_other_revenue, s.child_qty, s.child_night\n",
                    1,
                ],
                [
                    "                   x.original, cal.room_available, cal.avg_include_other\n",
                    "                   x.original, cal.room_available, cal.avg_include_other, CASE WHEN x.room_night > 0 THEN x.room_child_guests ELSE 0 END, x.child_night\n",
                    1,
                ],
                [
                    "                SELECT booking_id, booking_room_id, activity_date, MAX(area) AS area, MAX(room_guests) AS room_guests,\n",
                    "                SELECT booking_id, booking_room_id, activity_date, MAX(area) AS area, MAX(room_guests) AS room_guests, MAX(room_child_guests) AS room_child_guests, SUM(child_night) AS child_night,\n",
                    1,
                ],
                [
                    "    SELECT BookingId, CompanyCode, CompanyName, MarketCode, MarketName, SourceCode, SourceName, UserSale, AreaCodes, ActivityDate,\n"
                    . "           SUM(RoomQty) RoomQty, SUM(GuestQty) GuestQty, SUM(RoomNight) RoomNight, SUM(GuestNight) GuestNight,\n",
                    "    SELECT BookingId, CompanyCode, CompanyName, MarketCode, MarketName, SourceCode, SourceName, UserSale, AreaCodes, ActivityDate,\n"
                    . "           SUM(RoomQty) RoomQty, SUM(GuestQty) GuestQty, SUM(RoomNight) RoomNight, SUM(GuestNight) GuestNight, SUM(ChildQty) ChildQty, SUM(ChildNight) ChildNight,\n",
                    1,
                ],
                [
                    "    SELECT CompanyCode, CompanyName, GroupHeaderId, GroupHeader,\n"
                    . "           SUM(RoomQty) RoomQty, SUM(GuestQty) GuestQty, SUM(RoomNight) RoomNight, SUM(GuestNight) GuestNight,\n",
                    "    SELECT CompanyCode, CompanyName, GroupHeaderId, GroupHeader,\n"
                    . "           SUM(RoomQty) RoomQty, SUM(GuestQty) GuestQty, SUM(RoomNight) RoomNight, SUM(GuestNight) GuestNight, SUM(ChildQty) ChildQty, SUM(ChildNight) ChildNight,\n",
                    1,
                ],
                [
                    "           GuestQty, GuestNight,\n",
                    "           GuestQty, GuestNight, ChildQty, ChildNight,\n",
                    1,
                ],
            ],

            'rpt_company_occupancy_detail' => [
                ...$coShared,
                [
                    "        RoomType VARCHAR(500), Nationality VARCHAR(500)\n",
                    "        RoomType VARCHAR(500), Nationality VARCHAR(500), ChildNight INT\n",
                    1,
                ],
                [
                    "           COALESCE(NULLIF(MAX(s.room_types), ''), 'STD'), COALESCE(NULLIF(MAX(s.nationalities), ''), '')\n",
                    "           COALESCE(NULLIF(MAX(s.room_types), ''), 'STD'), COALESCE(NULLIF(MAX(s.nationalities), ''), ''), SUM(s.child_night)\n",
                    1,
                ],
                [
                    "                   COALESCE(NULLIF(GROUP_CONCAT(DISTINCT rc.code), ''), 'STD'),\n                   ''\n",
                    "                   COALESCE(NULLIF(GROUP_CONCAT(DISTINCT rc.code), ''), 'STD'),\n                   '',\n                   SUM(x.child_night)\n",
                    1,
                ],
                [
                    "                       SUM(room_night) AS room_night, SUM(guest_night) AS guest_night, SUM(foc) AS foc, SUM(hu) AS hu,\n",
                    "                       SUM(room_night) AS room_night, SUM(guest_night) AS guest_night, SUM(child_night) AS child_night, SUM(foc) AS foc, SUM(hu) AS hu,\n",
                    1,
                ],
                [
                    "               MAX(d.RoomType) RoomType,\n               MAX(d.Nationality) SnapshotNationality,\n               MAX(nat.Nationalities) GuestNationality\n",
                    "               MAX(d.RoomType) RoomType,\n               MAX(d.Nationality) SnapshotNationality,\n               MAX(nat.Nationalities) GuestNationality,\n               SUM(d.ChildNight) ChildNight\n",
                    1,
                ],
                [
                    "           ROUND(ExtraBedRevenue, 0) ExtraBedRevenue,\n           ROUND(ChildSurchargeRevenue, 0) ChildSurchargeRevenue\n",
                    "           ROUND(ExtraBedRevenue, 0) ExtraBedRevenue,\n           ROUND(ChildSurchargeRevenue, 0) ChildSurchargeRevenue,\n           ChildNight\n",
                    1,
                ],
            ],

            'rpt_sales_invoices' => [
                [$siOldLinkFirst, $siNewLinkFirst, 1],
                [$siOldLink, $siNewLink, 13],
                [
                    "AND COALESCE(p.edit_flag, 0) = 0 AND p.deleted_at IS NULL AND COALESCE(p.status, 0) <> 3",
                    "AND COALESCE(p.edit_flag, 0) = 0 AND p.deleted_at IS NULL AND COALESCE(p.status, 0) NOT IN (3, 4)",
                    13,
                ],
                [
                    "        AND bh.amount <> 0\n"
                    . "        AND COALESCE(bh.status, 0) <> 3\n"
                    . "        AND (",
                    "        AND bh.amount <> 0\n"
                    . "        AND COALESCE(bh.status, 0) NOT IN (3, 4)\n"
                    . "        AND (",
                    1,
                ],
                [
                    "                  AND pm.payment_group = 1\n",
                    "                  AND (pm.payment_group = 1 OR (pm.payment_group IS NULL AND UPPER(TRIM(COALESCE(pm.code, p.payment_method_id, ''))) IN ('CA', 'TM')))\n",
                    2,
                ],
                [
                    "                  AND pm.payment_group = 2\n",
                    "                  AND (pm.payment_group = 2 OR (pm.payment_group IS NULL AND UPPER(TRIM(COALESCE(pm.code, p.payment_method_id, ''))) IN ('BT', 'CD', 'CK')))\n",
                    6,
                ],
                [
                    "                  AND pm.payment_group = 3\n",
                    "                  AND (pm.payment_group = 3 OR (pm.payment_group IS NULL AND UPPER(TRIM(COALESCE(pm.code, p.payment_method_id, ''))) = 'VO'))\n",
                    1,
                ],
                [
                    "                  AND pm.payment_group = 4\n",
                    "                  AND (pm.payment_group = 4 OR (pm.payment_group IS NULL AND UPPER(TRIM(COALESCE(pm.code, p.payment_method_id, ''))) = 'AC'))\n",
                    1,
                ],
                [
                    "                  AND UPPER(TRIM(COALESCE(pm.code, p.payment_method_id, ''))) = 'BT'\n",
                    "                  AND UPPER(TRIM(COALESCE(pm.code, p.payment_method_id, ''))) IN ('BT', 'CK')\n",
                    2,
                ],
                [
                    "                  AND UPPER(TRIM(COALESCE(pm.code, p.payment_method_id, ''))) <> 'BT'\n",
                    "                  AND UPPER(TRIM(COALESCE(pm.code, p.payment_method_id, ''))) NOT IN ('BT', 'CK')\n",
                    2,
                ],
            ],

            'rpt_deposits_sale' => [
                [
                    "            COALESCE((SELECT sb.InvoiceId FROM service_bills AS sb WHERE (sb.PaymentId = p.payment_id OR (p.legacy_id IS NOT NULL AND sb.PaymentId = p.legacy_id) OR (sb.PaymentId = p.id AND NOT EXISTS (SELECT 1 FROM payments p2 WHERE p2.payment_id = sb.PaymentId))) ORDER BY sb.Ma LIMIT 1), p.invoice_id) AS BillID,",
                    "            COALESCE(p.invoice_id, (SELECT sb.InvoiceId FROM service_bills AS sb WHERE (sb.PaymentId = p.payment_id OR (p.legacy_id IS NOT NULL AND sb.PaymentId = p.legacy_id)) AND COALESCE(sb.Edit, 0) = 0 AND COALESCE(sb.Status, 1) <> 3 AND sb.InvoiceId IS NOT NULL ORDER BY sb.Ma LIMIT 1)) AS BillID,",
                    1,
                ],
                [
                    "        WHERE p.deleted_at IS NULL\n"
                    . "          AND p.edit_flag = 0\n"
                    . "          /* Include City Ledger",
                    "        WHERE p.deleted_at IS NULL\n"
                    . "          AND p.edit_flag = 0\n"
                    . "          AND COALESCE(p.status, 1) NOT IN (3, 4)\n"
                    . "          /* Include City Ledger",
                    1,
                ],
            ],

            'rpt_summary_service_invoices' => [
                [
                    "    pay_agg AS (\n"
                    . "        SELECT\n"
                    . "            CAST(p.payment_id AS CHAR) AS PaymentKey,\n"
                    . "            GROUP_CONCAT(DISTINCT NULLIF(TRIM(p.payment_method_id), '') ORDER BY p.payment_method_id SEPARATOR ',') AS PaymentMethod,\n"
                    . "            GROUP_CONCAT(DISTINCT NULLIF(TRIM(p.description), '') ORDER BY p.description SEPARATOR ', ') AS PayDescription\n"
                    . "        FROM payments AS p\n"
                    . "        WHERE p.payment_id IS NOT NULL\n"
                    . "          AND COALESCE(p.edit_flag, 0) = 0\n"
                    . "        GROUP BY CAST(p.payment_id AS CHAR)\n"
                    . "    ),",
                    "    pay_agg AS (\n"
                    . "        SELECT\n"
                    . "            CAST(p.payment_id AS CHAR) AS PaymentKey,\n"
                    . "            GROUP_CONCAT(DISTINCT NULLIF(TRIM(p.payment_method_id), '') ORDER BY p.payment_method_id SEPARATOR ',') AS PaymentMethod,\n"
                    . "            GROUP_CONCAT(DISTINCT NULLIF(TRIM(p.description), '') ORDER BY p.description SEPARATOR ', ') AS PayDescription\n"
                    . "        FROM payments AS p\n"
                    . "        WHERE p.payment_id IS NOT NULL\n"
                    . "          AND p.deleted_at IS NULL\n"
                    . "          AND COALESCE(p.edit_flag, 0) = 0\n"
                    . "          AND COALESCE(p.status, 0) NOT IN (3, 4)\n"
                    . "        GROUP BY CAST(p.payment_id AS CHAR)\n"
                    . "    ),\n"
                    . "    pay_inv_agg AS (\n"
                    . "        SELECT\n"
                    . "            p.invoice_id,\n"
                    . "            GROUP_CONCAT(DISTINCT NULLIF(TRIM(p.payment_method_id), '') ORDER BY p.payment_method_id SEPARATOR ',') AS PaymentMethod,\n"
                    . "            GROUP_CONCAT(DISTINCT NULLIF(TRIM(p.description), '') ORDER BY p.description SEPARATOR ', ') AS PayDescription\n"
                    . "        FROM payments AS p\n"
                    . "        WHERE p.invoice_id IS NOT NULL\n"
                    . "          AND p.deleted_at IS NULL\n"
                    . "          AND COALESCE(p.edit_flag, 0) = 0\n"
                    . "          AND COALESCE(p.status, 0) NOT IN (3, 4)\n"
                    . "        GROUP BY p.invoice_id\n"
                    . "    ),",
                    1,
                ],
                [
                    "            COALESCE(pa.PaymentMethod, NULLIF(TRIM(pay.payment_method_id), ''), '') AS PaymentMethod,\n"
                    . "            COALESCE(NULLIF(TRIM(c.name), ''), 'KHÁCH LẺ') AS CompanyName,\n"
                    . "            COALESCE(NULLIF(TRIM(sb.OpenTime), ''), DATE_FORMAT(sb.Date, '%H:%i')) AS OpenTime,\n"
                    . "            DATE_FORMAT(COALESCE(sb.CreatedDate, sb.created_at, sb.Date), '%d/%m/%Y %H:%i') AS CreatedAt,\n"
                    . "            COALESCE(NULLIF(TRIM(sb.Pack3), ''), NULLIF(TRIM(pa.PayDescription), ''), '') AS Note,",
                    "            COALESCE(pa.PaymentMethod, pia.PaymentMethod, '') AS PaymentMethod,\n"
                    . "            COALESCE(NULLIF(TRIM(c.name), ''), 'KHÁCH LẺ') AS CompanyName,\n"
                    . "            COALESCE(NULLIF(TRIM(sb.OpenTime), ''), DATE_FORMAT(sb.Date, '%H:%i')) AS OpenTime,\n"
                    . "            DATE_FORMAT(COALESCE(sb.CreatedDate, sb.created_at, sb.Date), '%d/%m/%Y %H:%i') AS CreatedAt,\n"
                    . "            COALESCE(NULLIF(TRIM(sb.Pack3), ''), NULLIF(TRIM(pa.PayDescription), ''), NULLIF(TRIM(pia.PayDescription), ''), '') AS Note,",
                    1,
                ],
                [
                    "        LEFT JOIN pay_agg AS pa ON pa.PaymentKey = CAST(sb.PaymentId AS CHAR)\n"
                    . "        LEFT JOIN payments AS pay\n"
                    . "            ON pay.id = sb.PaymentId\n"
                    . "            AND COALESCE(pay.edit_flag, 0) = 0\n"
                    . "            AND pa.PaymentKey IS NULL\n"
                    . "        LEFT JOIN hotel_services AS hs ON hs.code = sb.ServiceId\n"
                    . "        LEFT JOIN hotel_services AS hs_out ON hs_out.code = sb.Outlet\n"
                    . "        WHERE DATE(sb.Date) BETWEEN COALESCE(p_from_date, CURRENT_DATE()) AND COALESCE(p_to_date, CURRENT_DATE())\n"
                    . "          AND (COALESCE(p_show_deleted, 0) = 1 OR COALESCE(sb.Edit, 0) = 0)",
                    "        LEFT JOIN pay_agg AS pa ON pa.PaymentKey = CAST(sb.PaymentId AS CHAR)\n"
                    . "        LEFT JOIN pay_inv_agg AS pia ON pia.invoice_id = sb.InvoiceId AND pa.PaymentKey IS NULL\n"
                    . "        LEFT JOIN hotel_services AS hs ON hs.code = sb.ServiceId\n"
                    . "        LEFT JOIN hotel_services AS hs_out ON hs_out.code = sb.Outlet\n"
                    . "        WHERE DATE(sb.Date) BETWEEN COALESCE(p_from_date, CURRENT_DATE()) AND COALESCE(p_to_date, CURRENT_DATE())\n"
                    . "          AND (COALESCE(p_show_deleted, 0) = 1 OR (COALESCE(sb.Edit, 0) = 0 AND COALESCE(sb.Status, 1) <> 3))",
                    1,
                ],
            ],

            'rpt_management_revenue_statistics' => [
                [
                    "                AND p.deleted_at IS NULL\n"
                    . "                AND COALESCE(p.status, 0) <> 3\n"
                    . "                AND COALESCE(pm.is_free, 0) = 1",
                    "                AND p.deleted_at IS NULL\n"
                    . "                AND COALESCE(p.status, 0) NOT IN (3, 4)\n"
                    . "                AND COALESCE(pm.is_free, 0) = 1",
                    1,
                ],
                [
                    "        FROM booking_room_services brs\n"
                    . "        WHERE brs.service_code = 'RM'\n"
                    . "        GROUP BY brs.booking_room_id, DATE(brs.service_date)",
                    "        FROM booking_room_services brs\n"
                    . "        WHERE brs.service_code = 'RM'\n"
                    . "          AND brs.deleted_at IS NULL\n"
                    . "        GROUP BY brs.booking_room_id, DATE(brs.service_date)",
                    1,
                ],
                [
                    "            COALESCE(SUM(CASE WHEN UPPER(COALESCE(rl.lock_type, '')) = 'OOO' THEN GREATEST(DATEDIFF(LEAST(DATE(rl.end_date), p.e), GREATEST(DATE(rl.start_date), p.s)) + 1, 0) ELSE 0 END), 0) AS ooo,\n"
                    . "            COALESCE(SUM(CASE WHEN UPPER(COALESCE(rl.lock_type, '')) = 'OOS' THEN GREATEST(DATEDIFF(LEAST(DATE(rl.end_date), p.e), GREATEST(DATE(rl.start_date), p.s)) + 1, 0) ELSE 0 END), 0) AS oos\n"
                    . "        FROM (\n"
                    . "            SELECT 'SEL' AS period_key, v_kpi_sel_start AS s, v_to AS e\n"
                    . "            UNION ALL SELECT 'MTD', v_kpi_mtd_start, v_to\n"
                    . "            UNION ALL SELECT 'YTD', v_kpi_ytd_start, v_to\n"
                    . "        ) p\n"
                    . "        LEFT JOIN room_locks rl ON COALESCE(rl.status, '1') IN ('1', '2')\n"
                    . "          AND CASE\n"
                    . "              WHEN COALESCE(rl.status, '1') = '2'\n"
                    . "               AND DATE(rl.end_date) <= v_system_date\n"
                    . "               AND TIME(rl.end_date) < COALESCE(\n"
                    . "                   (SELECT CAST(NULLIF(TRIM(value), '') AS TIME) FROM hotel_configs WHERE name = 'FrmOOO_DefineLockByTime' LIMIT 1),\n"
                    . "                   '00:00:00'\n"
                    . "               )\n"
                    . "                  THEN DATE_SUB(DATE(rl.end_date), INTERVAL 1 DAY)\n"
                    . "              ELSE DATE(rl.end_date)\n"
                    . "          END >= p.s",
                    "            COALESCE(SUM(CASE WHEN UPPER(COALESCE(rl.lock_type, '')) = 'OOO' THEN GREATEST(DATEDIFF(LEAST(CASE WHEN (COALESCE(rl.status, '1') = '2' OR LOWER(COALESCE(rl.status, '')) = 'done') AND LOWER(COALESCE(rl.unlock_username, '')) <> 'system' AND TIME(rl.end_date) <> '00:00:00' AND DATE(rl.end_date) <= v_system_date AND TIME(rl.end_date) < COALESCE((SELECT CASE WHEN TRIM(COALESCE(value, '')) REGEXP '^([0-1]?[0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9]$' THEN CAST(TRIM(value) AS TIME) WHEN TRIM(COALESCE(value, '')) REGEXP '^([0-1]?[0-9]|2[0-3]):[0-5][0-9]$' THEN CAST(CONCAT(TRIM(value), ':00') AS TIME) WHEN TRIM(COALESCE(value, '')) IN ('24:00', '24:00:00') THEN CAST('23:59:59' AS TIME) ELSE NULL END FROM hotel_configs WHERE LOWER(name) = 'frmooo_definelockbytime' LIMIT 1), CAST('00:00:00' AS TIME)) THEN DATE_SUB(DATE(rl.end_date), INTERVAL 1 DAY) ELSE DATE(rl.end_date) END, p.e), GREATEST(DATE(rl.start_date), p.s)) + 1, 0) ELSE 0 END), 0) AS ooo,\n"
                    . "            COALESCE(SUM(CASE WHEN UPPER(COALESCE(rl.lock_type, '')) = 'OOS' THEN GREATEST(DATEDIFF(LEAST(CASE WHEN (COALESCE(rl.status, '1') = '2' OR LOWER(COALESCE(rl.status, '')) = 'done') AND LOWER(COALESCE(rl.unlock_username, '')) <> 'system' AND TIME(rl.end_date) <> '00:00:00' AND DATE(rl.end_date) <= v_system_date AND TIME(rl.end_date) < COALESCE((SELECT CASE WHEN TRIM(COALESCE(value, '')) REGEXP '^([0-1]?[0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9]$' THEN CAST(TRIM(value) AS TIME) WHEN TRIM(COALESCE(value, '')) REGEXP '^([0-1]?[0-9]|2[0-3]):[0-5][0-9]$' THEN CAST(CONCAT(TRIM(value), ':00') AS TIME) WHEN TRIM(COALESCE(value, '')) IN ('24:00', '24:00:00') THEN CAST('23:59:59' AS TIME) ELSE NULL END FROM hotel_configs WHERE LOWER(name) = 'frmooo_definelockbytime' LIMIT 1), CAST('00:00:00' AS TIME)) THEN DATE_SUB(DATE(rl.end_date), INTERVAL 1 DAY) ELSE DATE(rl.end_date) END, p.e), GREATEST(DATE(rl.start_date), p.s)) + 1, 0) ELSE 0 END), 0) AS oos\n"
                    . "        FROM (\n"
                    . "            SELECT 'SEL' AS period_key, v_kpi_sel_start AS s, v_to AS e\n"
                    . "            UNION ALL SELECT 'MTD', v_kpi_mtd_start, v_to\n"
                    . "            UNION ALL SELECT 'YTD', v_kpi_ytd_start, v_to\n"
                    . "        ) p\n"
                    . "        LEFT JOIN room_locks rl ON (\n"
                    . "            COALESCE(rl.is_active, 0) = 1\n"
                    . "            OR (COALESCE(rl.is_active, 0) = 2 AND LOWER(COALESCE(rl.status, '')) = 'done' AND LOWER(COALESCE(rl.unlock_username, '')) = 'system')\n"
                    . "            OR COALESCE(rl.status, '1') IN ('1', '2')\n"
                    . "        )\n"
                    . "          AND LOWER(COALESCE(rl.status, '')) NOT IN ('cancelled', 'canceled', '3')\n"
                    . "          AND CASE\n"
                    . "              WHEN (COALESCE(rl.status, '1') = '2' OR LOWER(COALESCE(rl.status, '')) = 'done')\n"
                    . "               AND LOWER(COALESCE(rl.unlock_username, '')) <> 'system'\n"
                    . "               AND TIME(rl.end_date) <> '00:00:00'\n"
                    . "               AND DATE(rl.end_date) <= v_system_date\n"
                    . "               AND TIME(rl.end_date) < COALESCE(\n"
                    . "                   (SELECT CASE WHEN TRIM(COALESCE(value, '')) REGEXP '^([0-1]?[0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9]$' THEN CAST(TRIM(value) AS TIME) WHEN TRIM(COALESCE(value, '')) REGEXP '^([0-1]?[0-9]|2[0-3]):[0-5][0-9]$' THEN CAST(CONCAT(TRIM(value), ':00') AS TIME) WHEN TRIM(COALESCE(value, '')) IN ('24:00', '24:00:00') THEN CAST('23:59:59' AS TIME) ELSE NULL END FROM hotel_configs WHERE LOWER(name) = 'frmooo_definelockbytime' LIMIT 1),\n"
                    . "                   CAST('00:00:00' AS TIME)\n"
                    . "               )\n"
                    . "                  THEN DATE_SUB(DATE(rl.end_date), INTERVAL 1 DAY)\n"
                    . "              ELSE DATE(rl.end_date)\n"
                    . "          END >= p.s",
                    1,
                ],
                [
                    "        INNER JOIN room_locks rl ON COALESCE(rl.status, '1') IN ('1', '2')\n"
                    . "          AND d.dt BETWEEN DATE(rl.start_date) AND DATE(rl.end_date)\n"
                    . "          AND NOT (\n"
                    . "              COALESCE(rl.status, '1') = '2'\n"
                    . "              AND d.dt <= v_system_date\n"
                    . "              AND d.dt = DATE(rl.end_date)\n"
                    . "              AND TIME(rl.end_date) < COALESCE(\n"
                    . "                  (SELECT CAST(NULLIF(TRIM(value), '') AS TIME) FROM hotel_configs WHERE name = 'FrmOOO_DefineLockByTime' LIMIT 1),\n"
                    . "                  '00:00:00'\n"
                    . "              )\n"
                    . "          )",
                    "        INNER JOIN room_locks rl ON (\n"
                    . "            COALESCE(rl.is_active, 0) = 1\n"
                    . "            OR (COALESCE(rl.is_active, 0) = 2 AND LOWER(COALESCE(rl.status, '')) = 'done' AND LOWER(COALESCE(rl.unlock_username, '')) = 'system')\n"
                    . "            OR COALESCE(rl.status, '1') IN ('1', '2')\n"
                    . "        )\n"
                    . "          AND LOWER(COALESCE(rl.status, '')) NOT IN ('cancelled', 'canceled', '3')\n"
                    . "          AND d.dt BETWEEN DATE(rl.start_date) AND DATE(rl.end_date)\n"
                    . "          AND NOT (\n"
                    . "              (COALESCE(rl.status, '1') = '2' OR LOWER(COALESCE(rl.status, '')) = 'done')\n"
                    . "              AND LOWER(COALESCE(rl.unlock_username, '')) <> 'system'\n"
                    . "              AND TIME(rl.end_date) <> '00:00:00'\n"
                    . "              AND d.dt <= v_system_date\n"
                    . "              AND d.dt = DATE(rl.end_date)\n"
                    . "              AND TIME(rl.end_date) < COALESCE(\n"
                    . "                  (SELECT CASE WHEN TRIM(COALESCE(value, '')) REGEXP '^([0-1]?[0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9]$' THEN CAST(TRIM(value) AS TIME) WHEN TRIM(COALESCE(value, '')) REGEXP '^([0-1]?[0-9]|2[0-3]):[0-5][0-9]$' THEN CAST(CONCAT(TRIM(value), ':00') AS TIME) WHEN TRIM(COALESCE(value, '')) IN ('24:00', '24:00:00') THEN CAST('23:59:59' AS TIME) ELSE NULL END FROM hotel_configs WHERE LOWER(name) = 'frmooo_definelockbytime' LIMIT 1),\n"
                    . "                  CAST('00:00:00' AS TIME)\n"
                    . "              )\n"
                    . "          )",
                    1,
                ],
            ],

            'rpt_starlet_room_forecast' => [
                [
                    "      AND NOT (\n"
                    . "          COALESCE(rl.status, '1') = '2'\n"
                    . "          AND d.dt <= v_system_date\n"
                    . "          AND d.dt = DATE(rl.end_date)\n"
                    . "          AND TIME(rl.end_date) < COALESCE(\n"
                    . "              (SELECT CAST(NULLIF(TRIM(value), '') AS TIME) FROM hotel_configs WHERE name = 'FrmOOO_DefineLockByTime' LIMIT 1),\n"
                    . "              '00:00:00'\n"
                    . "          )\n"
                    . "      )",
                    "      AND NOT (\n"
                    . "          (COALESCE(rl.status, '1') = '2' OR LOWER(COALESCE(rl.status, '')) = 'done')\n"
                    . "          AND LOWER(COALESCE(rl.unlock_username, '')) <> 'system'\n"
                    . "          AND TIME(rl.end_date) <> '00:00:00'\n"
                    . "          AND d.dt <= v_system_date\n"
                    . "          AND d.dt = DATE(rl.end_date)\n"
                    . "          AND TIME(rl.end_date) < COALESCE(\n"
                    . "              (SELECT CASE WHEN TRIM(COALESCE(value, '')) REGEXP '^([0-1]?[0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9]$' THEN CAST(TRIM(value) AS TIME) WHEN TRIM(COALESCE(value, '')) REGEXP '^([0-1]?[0-9]|2[0-3]):[0-5][0-9]$' THEN CAST(CONCAT(TRIM(value), ':00') AS TIME) WHEN TRIM(COALESCE(value, '')) IN ('24:00', '24:00:00') THEN CAST('23:59:59' AS TIME) ELSE NULL END FROM hotel_configs WHERE LOWER(name) = 'frmooo_definelockbytime' LIMIT 1),\n"
                    . "              CAST('00:00:00' AS TIME)\n"
                    . "          )\n"
                    . "      )",
                    1,
                ],
                [
                    "          OR (DATE(COALESCE(rnb.date, sb.Date)) >= v_system_date AND COALESCE(rnb.is_room_night, 1) = 1 AND COALESCE(rs.is_availability, 1) = 1)",
                    "          OR (DATE(COALESCE(rnb.date, sb.Date)) >= v_system_date AND (COALESCE(rnb.is_room_night, 1) = 1 OR COALESCE(br.is_day_use, 0) = 1) AND COALESCE(rs.is_availability, 1) = 1)",
                    1,
                ],
            ],

            'rpt_unpaid_service_bills' => [
                [
                    "        WHERE COALESCE(hddv.Edit, 0) = 0\n"
                    . "          AND hddv.PaymentId IS NULL",
                    "        WHERE COALESCE(hddv.Edit, 0) = 0\n"
                    . "          AND COALESCE(hddv.Status, 1) <> 3\n"
                    . "          AND hddv.PaymentId IS NULL",
                    1,
                ],
            ],

            'rpt_company_debt_legacy_dtx_v2' => [
                [
                    "        WHERE p.payment_method_id = 'AC'\n"
                    . "          AND COALESCE(p.pack2, '') = ''\n"
                    . "          AND (UPPER(COALESCE(hs.division, '')) <> 'ARMY' OR COALESCE(p.department_id, '') <> 'FB')\n"
                    . "          AND p.edit_flag = 0\n"
                    . "          AND (COALESCE(p_all, 0) = 1",
                    "        WHERE p.payment_method_id = 'AC'\n"
                    . "          AND COALESCE(p.pack2, '') = ''\n"
                    . "          AND (UPPER(COALESCE(hs.division, '')) <> 'ARMY' OR COALESCE(p.department_id, '') <> 'FB')\n"
                    . "          AND p.edit_flag = 0\n"
                    . "          AND p.deleted_at IS NULL\n"
                    . "          AND COALESCE(p.status, 0) NOT IN (3, 4)\n"
                    . "          AND COALESCE(si.status, 0) NOT IN (3, 4)\n"
                    . "          AND (COALESCE(p_all, 0) = 1",
                    1,
                ],
                [
                    "          AND EXISTS (\n"
                    . "              SELECT 1 FROM service_bills AS sb\n"
                    . "              WHERE (si.legacy_id IS NOT NULL AND sb.InvoiceId = si.legacy_id)\n"
                    . "                 OR (si.legacy_id IS NULL AND sb.InvoiceId = si.id)\n"
                    . "          )",
                    "          AND EXISTS (\n"
                    . "              SELECT 1 FROM service_bills AS sb\n"
                    . "              WHERE ((si.legacy_id IS NOT NULL AND sb.InvoiceId = si.legacy_id)\n"
                    . "                 OR (si.legacy_id IS NULL AND sb.InvoiceId = si.id))\n"
                    . "                AND COALESCE(sb.Edit, 0) = 0\n"
                    . "                AND COALESCE(sb.Status, 1) <> 3\n"
                    . "          )",
                    1,
                ],
            ],

            'rpt_two_period_revenue' => [
                [
                    "            WHERE p.invoice_id IS NOT NULL\n"
                    . "              AND p.edit_flag = 0\n"
                    . "            GROUP BY p.invoice_id",
                    "            WHERE p.invoice_id IS NOT NULL\n"
                    . "              AND p.deleted_at IS NULL\n"
                    . "              AND p.edit_flag = 0\n"
                    . "              AND COALESCE(p.status, 0) NOT IN (3, 4)\n"
                    . "            GROUP BY p.invoice_id",
                    1,
                ],
                [
                    "        WHERE COALESCE(sb.Edit, 0) = 0\n"
                    . "          AND sb.PaymentId IS NOT NULL",
                    "        WHERE COALESCE(sb.Edit, 0) = 0\n"
                    . "          AND COALESCE(sb.Status, 1) <> 3\n"
                    . "          AND COALESCE(si.status, 0) NOT IN (3, 4)\n"
                    . "          AND sb.PaymentId IS NOT NULL",
                    1,
                ],
            ],
        ];
    }
};
