<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Fix verified remaining HKT report bugs (audited empirically on 2026-12-30 backup):
 *  - R643 (rpt_weekly_room_report): adults-only arr_guests, dep_guests, occ_guests (match rpt_room_forecast).
 *  - R626 (rpt_expected_breakfast_1 & _2):
 *      - _2: map guest_state = 100 (moved room leg) to 'Inhouse' per HKT 28/12 note.
 *      - _1 & _2: replace hardcoded '09:30:00' late_checkins cutoff with v_cutoff_time.
 *      - _1 & _2: resolve child counts, amounts, and detail rows from booking_room_children history
 *        (with fallback when a child has no history row) so moved children aren't dropped.
 *  - R641 (rpt_daily_frontdesk):
 *      - remove same-day status=100 exclusion in is_original_arrival so 2-hop room moves aren't double-counted.
 *      - tighten registration_statuses join to booking_status_id and exclude b.status IN (3, 4).
 *      - filter breakfast guest/child counts by actual_arrival_date <= report_date.
 *  - R629 (rpt_checked_out_guests):
 *      - add recursive chain_walk CTE for moved rooms (root arrival_date/time and chain total NumOfDays).
 *      - reorder br.departure_date before ActutalNumOfDays fallback.
 *      - partition RoomNight sequencing by RentalRoomId only (avoid double-counting across split checkout dates).
 *  - R623 (rpt_inhouse_rooms):
 *      - include same-day late_checkins with room night (G0000057) and br.status=0 late_checkins (G0000133).
 *      - include active Day Use (is_day_use=1) when v_actual=1 (G0000131), matching rpt_inhouse_guests.
 *  - R627 (rpt_starlet_room_forecast):
 *      - filter pax_agg by COALESCE(brg.actual_arrival_date, br.arrival_date) <= occ.dt.
 *  - R654 (rpt_nationality_statistics_with_details):
 *      - honor p_is_detail_vn on PROVINCE summary rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        (new ReportProcedurePatch)->apply($this->patches(), false);
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        (new ReportProcedurePatch)->apply($this->patches(), true);
    }

    private function patches(): array
    {
        // R626 moved-children helper subquery snippet (history-aware with fallback for unlinked children)
        $oldChildCountBase = <<<'SQL'
            FROM booking_children bc
            INNER JOIN booking_child_breakfast_details bcbd ON bcbd.booking_child_id = bc.id
            WHERE bc.booking_room_id = ar.booking_room_id
              AND bc.child_status <> 3
SQL;
        $newChildCountBase = <<<'SQL'
            FROM booking_children bc
            INNER JOIN booking_child_breakfast_details bcbd ON bcbd.booking_child_id = bc.id
            WHERE bc.child_status <> 3
              AND (
                  EXISTS (
                      SELECT 1
                      FROM booking_room_children brc_h
                      WHERE brc_h.booking_child_id = bc.id
                        AND brc_h.booking_room_id = ar.booking_room_id
                        AND COALESCE(brc_h.status, 0) <> 3
                        AND DATE(COALESCE(brc_h.actual_arrival_date, ar.arrival_date)) <= CASE
                            WHEN ar.is_day_use = 1 THEN ar.report_date
                            ELSE DATE_SUB(ar.report_date, INTERVAL 1 DAY)
                        END
                        AND (brc_h.actual_checkout_date IS NULL OR DATE(brc_h.actual_checkout_date) >= ar.report_date)
                  )
                  OR (
                      bc.booking_room_id = ar.booking_room_id
                      AND NOT EXISTS (
                          SELECT 1 FROM booking_room_children brc_any WHERE brc_any.booking_child_id = bc.id
                      )
                  )
              )
SQL;

        $oldChildFlagBase = <<<'SQL'
            WHEN (SELECT COUNT(*) FROM booking_children bc
                  INNER JOIN booking_child_breakfast_details bcbd ON bcbd.booking_child_id = bc.id
                  WHERE bc.booking_room_id = ar.booking_room_id
                    AND bc.child_status <> 3
SQL;
        $newChildFlagBase = <<<'SQL'
            WHEN (SELECT COUNT(*) FROM booking_children bc
                  INNER JOIN booking_child_breakfast_details bcbd ON bcbd.booking_child_id = bc.id
                  WHERE bc.child_status <> 3
                    AND (
                        EXISTS (
                            SELECT 1
                            FROM booking_room_children brc_h
                            WHERE brc_h.booking_child_id = bc.id
                              AND brc_h.booking_room_id = ar.booking_room_id
                              AND COALESCE(brc_h.status, 0) <> 3
                              AND DATE(COALESCE(brc_h.actual_arrival_date, ar.arrival_date)) <= CASE
                                  WHEN ar.is_day_use = 1 THEN ar.report_date
                                  ELSE DATE_SUB(ar.report_date, INTERVAL 1 DAY)
                              END
                              AND (brc_h.actual_checkout_date IS NULL OR DATE(brc_h.actual_checkout_date) >= ar.report_date)
                        )
                        OR (
                            bc.booking_room_id = ar.booking_room_id
                            AND NOT EXISTS (
                                SELECT 1 FROM booking_room_children brc_any WHERE brc_any.booking_child_id = bc.id
                            )
                        )
                    )
SQL;

        $oldChildAmtBase = <<<'SQL'
            FROM booking_children bc
            INNER JOIN booking_child_breakfast_details bcbd ON bcbd.booking_child_id = bc.id
            WHERE bc.booking_room_id = s.booking_room_id
              AND bc.child_status <> 3
SQL;
        $newChildAmtBase = <<<'SQL'
            FROM booking_children bc
            INNER JOIN booking_child_breakfast_details bcbd ON bcbd.booking_child_id = bc.id
            WHERE bc.child_status <> 3
              AND (
                  EXISTS (
                      SELECT 1
                      FROM booking_room_children brc_h
                      WHERE brc_h.booking_child_id = bc.id
                        AND brc_h.booking_room_id = s.booking_room_id
                        AND COALESCE(brc_h.status, 0) <> 3
                        AND DATE(COALESCE(brc_h.actual_arrival_date, brx.arrival_date)) <= CASE
                            WHEN COALESCE(brx.is_day_use, 0) = 1 THEN s.report_date
                            ELSE DATE_SUB(s.report_date, INTERVAL 1 DAY)
                        END
                        AND (brc_h.actual_checkout_date IS NULL OR DATE(brc_h.actual_checkout_date) >= s.report_date)
                  )
                  OR (
                      bc.booking_room_id = s.booking_room_id
                      AND NOT EXISTS (
                          SELECT 1 FROM booking_room_children brc_any WHERE brc_any.booking_child_id = bc.id
                      )
                  )
              )
SQL;

        $oldEb2ChildJoin = '    INNER JOIN booking_children bc ON bc.booking_room_id = s.booking_room_id AND bc.child_status <> 3';
        $newEb2ChildJoin = <<<'SQL'
    INNER JOIN booking_children bc
        ON bc.child_status <> 3
       AND (
           EXISTS (
               SELECT 1
               FROM booking_room_children brc_h
               WHERE brc_h.booking_child_id = bc.id
                 AND brc_h.booking_room_id = s.booking_room_id
                 AND COALESCE(brc_h.status, 0) <> 3
                 AND DATE(COALESCE(brc_h.actual_arrival_date, s.arrival_date)) <= CASE
                     WHEN s.is_day_use = 1 THEN s.report_date
                     ELSE DATE_SUB(s.report_date, INTERVAL 1 DAY)
                 END
                 AND (brc_h.actual_checkout_date IS NULL OR DATE(brc_h.actual_checkout_date) >= s.report_date)
           )
           OR (
               bc.booking_room_id = s.booking_room_id
               AND NOT EXISTS (
                   SELECT 1 FROM booking_room_children brc_any WHERE brc_any.booking_child_id = bc.id
               )
           )
       )
SQL;

        // R626 eb1 has 3 distinct count blocks + 1 flag block + 2 amount blocks
        // We patch each uniquely with surrounding context.
        $eb1Pairs = [
            [
                "AND (br.arrival_date < d.report_date OR (br.arrival_time IS NOT NULL AND br.arrival_time <= '09:30:00'))",
                "AND (br.arrival_date < d.report_date OR (br.arrival_time IS NOT NULL AND br.arrival_time <= v_cutoff_time))",
            ],
            [
                $oldChildCountBase . "\n              AND bcbd.service_date = CASE\n                  WHEN ar.is_day_use = 1 THEN ar.report_date\n                  ELSE DATE_SUB(ar.report_date, INTERVAL 1 DAY)\n              END\n              AND COALESCE(bcbd.breakfast, 0) = 1\n              AND (COALESCE(bcbd.amount, 0) > 0 OR COALESCE(bcbd.is_extra_charge, 0) = 1)",
                $newChildCountBase . "\n              AND bcbd.service_date = CASE\n                  WHEN ar.is_day_use = 1 THEN ar.report_date\n                  ELSE DATE_SUB(ar.report_date, INTERVAL 1 DAY)\n              END\n              AND COALESCE(bcbd.breakfast, 0) = 1\n              AND (COALESCE(bcbd.amount, 0) > 0 OR COALESCE(bcbd.is_extra_charge, 0) = 1)",
            ],
            [
                $oldChildCountBase . "\n              AND bcbd.service_date = CASE\n                  WHEN ar.is_day_use = 1 THEN ar.report_date\n                  ELSE DATE_SUB(ar.report_date, INTERVAL 1 DAY)\n              END\n              AND COALESCE(bcbd.breakfast, 0) = 1\n              AND COALESCE(bcbd.amount, 0) = 0\n              AND COALESCE(bcbd.is_extra_charge, 0) = 0",
                $newChildCountBase . "\n              AND bcbd.service_date = CASE\n                  WHEN ar.is_day_use = 1 THEN ar.report_date\n                  ELSE DATE_SUB(ar.report_date, INTERVAL 1 DAY)\n              END\n              AND COALESCE(bcbd.breakfast, 0) = 1\n              AND COALESCE(bcbd.amount, 0) = 0\n              AND COALESCE(bcbd.is_extra_charge, 0) = 0",
            ],
            [
                $oldChildCountBase . "\n              AND bcbd.service_date = CASE\n                  WHEN ar.is_day_use = 1 THEN ar.report_date\n                  ELSE DATE_SUB(ar.report_date, INTERVAL 1 DAY)\n              END\n              AND COALESCE(bcbd.breakfast, 0) = 0",
                $newChildCountBase . "\n              AND bcbd.service_date = CASE\n                  WHEN ar.is_day_use = 1 THEN ar.report_date\n                  ELSE DATE_SUB(ar.report_date, INTERVAL 1 DAY)\n              END\n              AND COALESCE(bcbd.breakfast, 0) = 0",
            ],
            [
                $oldChildFlagBase . "\n                    AND bcbd.service_date = CASE\n                        WHEN ar.is_day_use = 1 THEN ar.report_date\n                        ELSE DATE_SUB(ar.report_date, INTERVAL 1 DAY)\n                    END\n                    AND COALESCE(bcbd.breakfast, 0) = 1",
                $newChildFlagBase . "\n                    AND bcbd.service_date = CASE\n                        WHEN ar.is_day_use = 1 THEN ar.report_date\n                        ELSE DATE_SUB(ar.report_date, INTERVAL 1 DAY)\n                    END\n                    AND COALESCE(bcbd.breakfast, 0) = 1",
            ],
            [
                "WHEN COALESCE(bcbd.breakfast, 0) = 1\n                    AND COALESCE(bcbd.is_extra_charge, 0) = 0\n                    THEN COALESCE(bcbd.amount, 0)\n                ELSE 0\n            END)\n" . $oldChildAmtBase,
                "WHEN COALESCE(bcbd.breakfast, 0) = 1\n                    AND COALESCE(bcbd.is_extra_charge, 0) = 0\n                    THEN COALESCE(bcbd.amount, 0)\n                ELSE 0\n            END)\n" . $newChildAmtBase,
            ],
            [
                "WHEN COALESCE(bcbd.breakfast, 0) = 1\n                    AND COALESCE(bcbd.is_extra_charge, 0) = 1\n                    THEN COALESCE(bcbd.amount, 0)\n                ELSE 0\n            END)\n" . $oldChildAmtBase,
                "WHEN COALESCE(bcbd.breakfast, 0) = 1\n                    AND COALESCE(bcbd.is_extra_charge, 0) = 1\n                    THEN COALESCE(bcbd.amount, 0)\n                ELSE 0\n            END)\n" . $newChildAmtBase,
            ],
        ];

        $eb2Pairs = [
            [
                "AND (br.arrival_date < d.report_date OR (br.arrival_time IS NOT NULL AND br.arrival_time <= '09:30:00'))",
                "AND (br.arrival_date < d.report_date OR (br.arrival_time IS NOT NULL AND br.arrival_time <= v_cutoff_time))",
            ],
            [
                $oldChildCountBase . "\n              AND bcbd.service_date = CASE\n                  WHEN ar.is_day_use = 1 THEN ar.report_date\n                  ELSE DATE_SUB(ar.report_date, INTERVAL 1 DAY)\n              END\n              AND COALESCE(bcbd.breakfast, 0) = 1\n              AND (COALESCE(bcbd.amount, 0) > 0 OR COALESCE(bcbd.is_extra_charge, 0) = 1)",
                $newChildCountBase . "\n              AND bcbd.service_date = CASE\n                  WHEN ar.is_day_use = 1 THEN ar.report_date\n                  ELSE DATE_SUB(ar.report_date, INTERVAL 1 DAY)\n              END\n              AND COALESCE(bcbd.breakfast, 0) = 1\n              AND (COALESCE(bcbd.amount, 0) > 0 OR COALESCE(bcbd.is_extra_charge, 0) = 1)",
            ],
            [
                $oldChildCountBase . "\n              AND bcbd.service_date = CASE\n                  WHEN ar.is_day_use = 1 THEN ar.report_date\n                  ELSE DATE_SUB(ar.report_date, INTERVAL 1 DAY)\n              END\n              AND COALESCE(bcbd.breakfast, 0) = 1\n              AND COALESCE(bcbd.amount, 0) = 0\n              AND COALESCE(bcbd.is_extra_charge, 0) = 0",
                $newChildCountBase . "\n              AND bcbd.service_date = CASE\n                  WHEN ar.is_day_use = 1 THEN ar.report_date\n                  ELSE DATE_SUB(ar.report_date, INTERVAL 1 DAY)\n              END\n              AND COALESCE(bcbd.breakfast, 0) = 1\n              AND COALESCE(bcbd.amount, 0) = 0\n              AND COALESCE(bcbd.is_extra_charge, 0) = 0",
            ],
            [
                $oldChildCountBase . "\n              AND bcbd.service_date = CASE\n                  WHEN ar.is_day_use = 1 THEN ar.report_date\n                  ELSE DATE_SUB(ar.report_date, INTERVAL 1 DAY)\n              END\n              AND COALESCE(bcbd.breakfast, 0) = 0",
                $newChildCountBase . "\n              AND bcbd.service_date = CASE\n                  WHEN ar.is_day_use = 1 THEN ar.report_date\n                  ELSE DATE_SUB(ar.report_date, INTERVAL 1 DAY)\n              END\n              AND COALESCE(bcbd.breakfast, 0) = 0",
            ],
            [
                $oldChildFlagBase . "\n                    AND bcbd.service_date = CASE\n                        WHEN ar.is_day_use = 1 THEN ar.report_date\n                        ELSE DATE_SUB(ar.report_date, INTERVAL 1 DAY)\n                    END\n                    AND COALESCE(bcbd.breakfast, 0) = 1",
                $newChildFlagBase . "\n                    AND bcbd.service_date = CASE\n                        WHEN ar.is_day_use = 1 THEN ar.report_date\n                        ELSE DATE_SUB(ar.report_date, INTERVAL 1 DAY)\n                    END\n                    AND COALESCE(bcbd.breakfast, 0) = 1",
            ],
            [$oldEb2ChildJoin, $newEb2ChildJoin],
            [
                "CASE r.guest_state WHEN 2 THEN 'Checked out' WHEN 1 THEN 'Inhouse' WHEN 0 THEN 'Reserved' ELSE '' END AS GuestState",
                "CASE r.guest_state WHEN 2 THEN 'Checked out' WHEN 1 THEN 'Inhouse' WHEN 100 THEN 'Inhouse' WHEN 0 THEN 'Reserved' ELSE '' END AS GuestState",
            ],
        ];

        // R629 (rpt_checked_out_guests): add recursive chain_walk + departure_date before ActutalNumOfDays + RentalRoomId-only partition
        $coOldWith = "    WITH child_links AS (";
        $coNewWith = <<<'SQL'
    WITH RECURSIVE chain_walk AS (
        SELECT
            br0.id AS leaf_id,
            br0.id AS node_id,
            CASE
                WHEN br0.actual_arrival_date IS NOT NULL AND YEAR(br0.actual_arrival_date) > 0 AND MONTH(br0.actual_arrival_date) > 0 AND DAY(br0.actual_arrival_date) > 0
                 AND br0.arrival_date IS NOT NULL AND YEAR(br0.arrival_date) > 0 AND MONTH(br0.arrival_date) > 0 AND DAY(br0.arrival_date) > 0
                    THEN LEAST(DATE(br0.arrival_date), DATE(br0.actual_arrival_date))
                WHEN br0.arrival_date IS NOT NULL AND YEAR(br0.arrival_date) > 0 AND MONTH(br0.arrival_date) > 0 AND DAY(br0.arrival_date) > 0
                    THEN DATE(br0.arrival_date)
                WHEN br0.actual_arrival_date IS NOT NULL AND YEAR(br0.actual_arrival_date) > 0 AND MONTH(br0.actual_arrival_date) > 0 AND DAY(br0.actual_arrival_date) > 0
                    THEN DATE(br0.actual_arrival_date)
                ELSE NULL
            END AS node_arrival,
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
            CASE
                WHEN prev.actual_arrival_date IS NOT NULL AND YEAR(prev.actual_arrival_date) > 0 AND MONTH(prev.actual_arrival_date) > 0 AND DAY(prev.actual_arrival_date) > 0
                 AND prev.arrival_date IS NOT NULL AND YEAR(prev.arrival_date) > 0 AND MONTH(prev.arrival_date) > 0 AND DAY(prev.arrival_date) > 0
                    THEN LEAST(DATE(prev.arrival_date), DATE(prev.actual_arrival_date))
                WHEN prev.arrival_date IS NOT NULL AND YEAR(prev.arrival_date) > 0 AND MONTH(prev.arrival_date) > 0 AND DAY(prev.arrival_date) > 0
                    THEN DATE(prev.arrival_date)
                WHEN prev.actual_arrival_date IS NOT NULL AND YEAR(prev.actual_arrival_date) > 0 AND MONTH(prev.actual_arrival_date) > 0 AND DAY(prev.actual_arrival_date) > 0
                    THEN DATE(prev.actual_arrival_date)
                ELSE NULL
            END AS node_arrival,
            prev.arrival_time AS node_arrival_time,
            cw.depth + 1,
            CAST(CONCAT(cw.visited, CAST(prev.id AS CHAR(60)), ',') AS CHAR(2000)) AS visited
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
            cw.node_arrival,
            cw.node_arrival_time,
            cw.depth,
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
            leaf_id,
            MAX(CASE WHEN arrival_date_rn = 1 THEN node_arrival END) AS root_arrival_date,
            MAX(CASE WHEN arrival_time_rn = 1 THEN node_arrival_time END) AS root_arrival_time,
            MAX(depth) AS move_depth
        FROM chain_ranked
        GROUP BY leaf_id
    ),
    child_links AS (
SQL;

        $coOldDepExpr = 'DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date))';
        $coNewDepExpr = 'DATE(COALESCE(br.CheckoutDate, br.departure_date, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY)))';

        return [
            // R643: weekly room report adults-only
            'rpt_weekly_room_report' => [
                [
                    'SUM(COALESCE(br.adults, 0) + COALESCE(br.children_qty, 0)) AS arr_guests',
                    'SUM(COALESCE(br.adults, 0)) AS arr_guests',
                ],
                [
                    'SUM(COALESCE(br.adults, 0) + COALESCE(br.children_qty, 0)) AS dep_guests',
                    'SUM(COALESCE(br.adults, 0)) AS dep_guests',
                ],
                [
                    'SUM(COALESCE(NULLIF(occ_a.guest_cnt, 0), COALESCE(br.adults, 0)) + COALESCE(br.children_qty, 0)) AS occ_guests',
                    'SUM(COALESCE(NULLIF(occ_a.guest_cnt, 0), COALESCE(br.adults, 0))) AS occ_guests',
                ],
            ],

            // R626: expected breakfast summary & detail
            'rpt_expected_breakfast_1' => $eb1Pairs,
            'rpt_expected_breakfast_2' => $eb2Pairs,

            // R641: daily frontdesk (2-hop room move, booking_status_id join, guest/child arrival guard)
            'rpt_daily_frontdesk' => [
                [
                    "              AND previous_room.status IN (0, 1, 2, 100)\n              AND NOT (previous_room.status = 100 AND previous_room.arrival_date = previous_room.CheckoutDate)",
                    "              AND previous_room.status IN (0, 1, 2, 100) /* r641_2hop */\n              AND NOT (\n                  previous_room.status = 100\n                  AND previous_room.arrival_date = previous_room.CheckoutDate\n                  AND NOT EXISTS (\n                      SELECT 1 FROM booking_rooms AS p2\n                      WHERE p2.move_room = previous_room.id\n                        AND p2.deleted_at IS NULL\n                        AND p2.status IN (0, 1, 2, 100)\n                  )\n              )",
                ],
                [
                    "INNER JOIN bookings AS b ON b.id = br.booking_id AND b.deleted_at IS NULL\n",
                    "INNER JOIN bookings AS b ON b.id = br.booking_id AND b.deleted_at IS NULL AND COALESCE(b.status, 0) NOT IN (3, 4) /* r641_bstatus */\n",
                ],
                [
                    'LEFT JOIN registration_statuses AS rs ON (rs.id = b.registration_status_id OR rs.booking_status_id = b.registration_status_id)',
                    'LEFT JOIN registration_statuses AS rs ON rs.booking_status_id = b.registration_status_id',
                ],
                [
                    "                    WHERE g0.booking_room_id = fr.room_id\n                      AND COALESCE(g0.status, fr.room_status) IN (0, 1, 2, 100)\n",
                    "                    WHERE g0.booking_room_id = fr.room_id\n                      AND COALESCE(g0.status, fr.room_status) IN (0, 1, 2, 100) /* r641_g0arr */\n                      AND DATE(COALESCE(g0.actual_arrival_date, fr.arrival_date)) <= d.report_date\n",
                ],
                [
                    "           AND COALESCE(g.status, fr.room_status) IN (0, 1, 2, 100)\n           AND COALESCE(g.actual_checkout_date, fr.breakfast_checkout_date) >= DATE_ADD(d.report_date, INTERVAL 1 DAY)",
                    "           AND COALESCE(g.status, fr.room_status) IN (0, 1, 2, 100)\n           AND DATE(COALESCE(g.actual_arrival_date, fr.arrival_date)) <= d.report_date /* r641_garr */\n           AND COALESCE(g.actual_checkout_date, fr.breakfast_checkout_date) >= DATE_ADD(d.report_date, INTERVAL 1 DAY)",
                ],
                [
                    "       AND COALESCE(brc.status, fr.room_status) IN (0, 1, 2, 100)\n       AND COALESCE(brc.actual_checkout_date, fr.breakfast_checkout_date) >= DATE_ADD(d.report_date, INTERVAL 1 DAY)",
                    "       AND COALESCE(brc.status, fr.room_status) IN (0, 1, 2, 100)\n       AND DATE(COALESCE(brc.actual_arrival_date, fr.arrival_date)) <= d.report_date /* r641_brcarr */\n       AND COALESCE(brc.actual_checkout_date, fr.breakfast_checkout_date) >= DATE_ADD(d.report_date, INTERVAL 1 DAY)",
                ],
            ],

            // R629: checked out guests (chain_walk + departure_date precedence + single RoomNight per room)
            'rpt_checked_out_guests' => [
                [$coOldWith, $coNewWith],
                [
                    'COALESCE(DATE(brg.actual_checkout_date), ' . $coOldDepExpr . ') AS CheckoutDateRaw,',
                    'COALESCE(DATE(brg.actual_checkout_date), ' . $coNewDepExpr . ') AS CheckoutDateRaw,',
                ],
                [
                    'COALESCE(DATE(brg.actual_checkout_date), ' . $coOldDepExpr . ') AS DepartureDateRaw,',
                    'COALESCE(DATE(brg.actual_checkout_date), ' . $coNewDepExpr . ') AS DepartureDateRaw,',
                ],
                [
                    "COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date) AS ArrivalDateRaw,\n            COALESCE(brg.actual_arrival_time, br.arrival_time) AS ArrivalTimeRaw,",
                    "CASE WHEN COALESCE(ca.move_depth, 0) > 0 AND ca.root_arrival_date IS NOT NULL THEN ca.root_arrival_date ELSE COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date) END AS ArrivalDateRaw,\n            CASE WHEN COALESCE(ca.move_depth, 0) > 0 AND ca.root_arrival_time IS NOT NULL THEN ca.root_arrival_time ELSE COALESCE(brg.actual_arrival_time, br.arrival_time) END AS ArrivalTimeRaw,",
                ],
                [
                    "            COALESCE(br.actual_arrival_date, br.arrival_date) AS RoomArrivalDateSort,\n            " . $coOldDepExpr . " AS RoomDepartureDateSort,\n            COALESCE(br.CheckoutTime, br.departure_time, '00:00:00') AS RoomCheckoutTimeSort,\n            brg.checkin_by AS UserCheckin,",
                    "            COALESCE(br.actual_arrival_date, br.arrival_date) AS RoomArrivalDateSort,\n            " . $coNewDepExpr . " AS RoomDepartureDateSort,\n            COALESCE(br.CheckoutTime, br.departure_time, '00:00:00') AS RoomCheckoutTimeSort,\n            brg.checkin_by AS UserCheckin,",
                ],
                [
                    "            COALESCE(br.actual_arrival_date, br.arrival_date) AS RoomArrivalDateSort,\n            " . $coOldDepExpr . " AS RoomDepartureDateSort,\n            COALESCE(br.CheckoutTime, br.departure_time, '00:00:00') AS RoomCheckoutTimeSort,\n            crm.checkin_by AS UserCheckin,",
                    "            COALESCE(br.actual_arrival_date, br.arrival_date) AS RoomArrivalDateSort,\n            " . $coNewDepExpr . " AS RoomDepartureDateSort,\n            COALESCE(br.CheckoutTime, br.departure_time, '00:00:00') AS RoomCheckoutTimeSort,\n            crm.checkin_by AS UserCheckin,",
                ],
                [
                    "            g.visa_expiry_date AS VisaDate,\n            COALESCE(br.ActutalNumOfDays, GREATEST(0, DATEDIFF(" . $coOldDepExpr . ", DATE(br.arrival_date))), 0) AS NumOfDays,",
                    "            g.visa_expiry_date AS VisaDate,\n            CASE WHEN COALESCE(ca.move_depth, 0) > 0 AND ca.root_arrival_date IS NOT NULL THEN GREATEST(0, DATEDIFF(" . $coNewDepExpr . ", ca.root_arrival_date)) ELSE COALESCE(br.ActutalNumOfDays, GREATEST(0, DATEDIFF(" . $coNewDepExpr . ", DATE(br.arrival_date))), 0) END AS NumOfDays,",
                ],
                [
                    "            bc.visa_expiry_date AS VisaDate,\n            COALESCE(br.ActutalNumOfDays, GREATEST(0, DATEDIFF(" . $coOldDepExpr . ", DATE(br.arrival_date))), 0) AS NumOfDays,",
                    "            bc.visa_expiry_date AS VisaDate,\n            CASE WHEN COALESCE(ca.move_depth, 0) > 0 AND ca.root_arrival_date IS NOT NULL THEN GREATEST(0, DATEDIFF(" . $coNewDepExpr . ", ca.root_arrival_date)) ELSE COALESCE(br.ActutalNumOfDays, GREATEST(0, DATEDIFF(" . $coNewDepExpr . ", DATE(br.arrival_date))), 0) END AS NumOfDays,",
                ],
                [
                    "INNER JOIN booking_rooms AS br ON br.id = brg.booking_room_id AND br.deleted_at IS NULL\n        INNER JOIN bookings AS b ON b.id = br.booking_id AND b.deleted_at IS NULL\n        INNER JOIN guests AS g ON g.id = brg.guest_id",
                    "INNER JOIN booking_rooms AS br ON br.id = brg.booking_room_id AND br.deleted_at IS NULL\n        LEFT JOIN chain_agg AS ca ON ca.leaf_id = br.id\n        INNER JOIN bookings AS b ON b.id = br.booking_id AND b.deleted_at IS NULL\n        INNER JOIN guests AS g ON g.id = brg.guest_id",
                ],
                [
                    'AND COALESCE(DATE(brg.actual_checkout_date), ' . $coOldDepExpr . ') BETWEEN p_from_date AND p_to_date',
                    'AND COALESCE(DATE(brg.actual_checkout_date), ' . $coNewDepExpr . ') BETWEEN p_from_date AND p_to_date',
                ],
                [
                    'COALESCE(DATE(crm.actual_checkout_date), ' . $coOldDepExpr . ') AS CheckoutDateRaw,',
                    'COALESCE(DATE(crm.actual_checkout_date), ' . $coNewDepExpr . ') AS CheckoutDateRaw,',
                ],
                [
                    'COALESCE(DATE(crm.actual_checkout_date), ' . $coOldDepExpr . ') AS DepartureDateRaw,',
                    'COALESCE(DATE(crm.actual_checkout_date), ' . $coNewDepExpr . ') AS DepartureDateRaw,',
                ],
                [
                    "COALESCE(crm.actual_arrival_date, br.actual_arrival_date, br.arrival_date) AS ArrivalDateRaw,\n            COALESCE(crm.actual_arrival_time, br.arrival_time) AS ArrivalTimeRaw,",
                    "CASE WHEN COALESCE(ca.move_depth, 0) > 0 AND ca.root_arrival_date IS NOT NULL THEN ca.root_arrival_date ELSE COALESCE(crm.actual_arrival_date, br.actual_arrival_date, br.arrival_date) END AS ArrivalDateRaw,\n            CASE WHEN COALESCE(ca.move_depth, 0) > 0 AND ca.root_arrival_time IS NOT NULL THEN ca.root_arrival_time ELSE COALESCE(crm.actual_arrival_time, br.arrival_time) END AS ArrivalTimeRaw,",
                ],
                [
                    "        FROM booking_rooms AS br\n        INNER JOIN bookings AS b ON b.id = br.booking_id AND b.deleted_at IS NULL\n        INNER JOIN child_room_map AS crm ON crm.booking_room_id = br.id AND crm.eff_status IN (1, 2)",
                    "        FROM booking_rooms AS br\n        LEFT JOIN chain_agg AS ca ON ca.leaf_id = br.id\n        INNER JOIN bookings AS b ON b.id = br.booking_id AND b.deleted_at IS NULL\n        INNER JOIN child_room_map AS crm ON crm.booking_room_id = br.id AND crm.eff_status IN (1, 2)",
                ],
                [
                    'AND COALESCE(DATE(crm.actual_checkout_date), ' . $coOldDepExpr . ') BETWEEN p_from_date AND p_to_date',
                    'AND COALESCE(DATE(crm.actual_checkout_date), ' . $coNewDepExpr . ') BETWEEN p_from_date AND p_to_date',
                ],
                [
                    "PARTITION BY p.RentalRoomId, p.CheckoutDateGroup\n",
                    "PARTITION BY p.RentalRoomId /* r629_single_rn */\n",
                ],
            ],

            // R623: rpt_inhouse_rooms (align late check-in & v_actual=1 day-use with rpt_inhouse_guests / rpt_room_forecast)
            'rpt_inhouse_rooms' => [
                [
                    "                        OR (DATE(br.arrival_date) = rd.checkout_date AND rd.stay_date = DATE(br.arrival_date) AND rd.has_room_night = 1)\n                        OR rd.has_room_night = 1\n                   ) THEN 1\n                   WHEN rd.stay_date < v_system_date AND br.status IN (1, 2, 100) AND rd.has_room_night = 1 THEN 1",
                    "                        OR (DATE(br.arrival_date) = rd.checkout_date AND rd.stay_date = DATE(br.arrival_date) AND (rd.has_room_night = 1 OR (rd.stay_date = v_system_date AND COALESCE(br.is_day_use, 0) = 1)))\n                        OR rd.has_room_night = 1\n                   ) THEN 1 /* r623_ia */\n                   WHEN rd.stay_date < v_system_date AND (br.status IN (1, 2, 100) OR (br.status = 0 AND EXISTS (SELECT 1 FROM late_checkins AS lc_ia WHERE lc_ia.booking_room_id = br.id AND DATE(lc_ia.late_checkin_date) = rd.stay_date))) AND rd.has_room_night = 1 THEN 1",
                ],
                [
                    "          AND (\n              DATE(br.arrival_date) <> rd.checkout_date\n              OR (rd.stay_date = DATE(br.arrival_date) AND rd.has_room_night = 1)\n          )",
                    "          AND (\n              DATE(br.arrival_date) <> rd.checkout_date\n              OR (rd.stay_date = DATE(br.arrival_date) AND (rd.has_room_night = 1 OR (COALESCE(v_actual, 0) <> 0 AND COALESCE(br.is_day_use, 0) = 1 AND br.status = 1)))\n              OR (rd.has_room_night = 1 AND EXISTS (SELECT 1 FROM late_checkins AS lc_sd WHERE lc_sd.booking_room_id = br.id AND DATE(lc_sd.late_checkin_date) = rd.stay_date))\n          )",
                ],
                [
                    "              (rd.stay_date < v_system_date AND rd.has_room_night = 1 AND br.status IN (1, 2, 4, 100))",
                    "              (rd.stay_date < v_system_date AND rd.has_room_night = 1 AND (br.status IN (1, 2, 4, 100) OR (br.status = 0 AND EXISTS (SELECT 1 FROM late_checkins AS lc_p WHERE lc_p.booking_room_id = br.id AND DATE(lc_p.late_checkin_date) = rd.stay_date))))",
                ],
                [
                    "                  (DATE(br.arrival_date) = rd.checkout_date AND rd.stay_date = DATE(br.arrival_date) AND rd.has_room_night = 1 AND br.status IN (0, 1, 2, 4, 100))",
                    "                  (DATE(br.arrival_date) = rd.checkout_date AND rd.stay_date = DATE(br.arrival_date) AND ((rd.has_room_night = 1 AND br.status IN (0, 1, 2, 4, 100)) OR (COALESCE(v_actual, 0) <> 0 AND COALESCE(br.is_day_use, 0) = 1 AND br.status = 1))) /* r623_sys_du */",
                ],
                [
                    "                      OR (br.status = 0 AND rd.stay_date >= DATE(br.arrival_date) AND rd.stay_date < rd.checkout_date)",
                    "                      OR (br.status = 0 AND ((rd.stay_date >= DATE(br.arrival_date) AND rd.stay_date < rd.checkout_date) OR (rd.has_room_night = 1 AND EXISTS (SELECT 1 FROM late_checkins AS lc_t WHERE lc_t.booking_room_id = br.id AND DATE(lc_t.late_checkin_date) = rd.stay_date))))",
                ],
            ],

            // R627: rpt_starlet_room_forecast pax_agg arrival_date guard (keep late_checkins on late_checkin_date)
            'rpt_starlet_room_forecast' => [
                [
                    "          AND occ.is_avail = 1\n          AND COALESCE(brg.status, 1) IN (0, 1, 2, 4, 100)\n",
                    "          AND occ.is_avail = 1\n          AND COALESCE(brg.status, 1) IN (0, 1, 2, 4, 100) /* r627_pax_arr */\n          AND (EXISTS (SELECT 1 FROM late_checkins AS lc_pax WHERE lc_pax.booking_room_id = br.id AND DATE(lc_pax.late_checkin_date) = occ.dt) OR DATE(COALESCE(brg.actual_arrival_date, br.arrival_date)) <= occ.dt)\n",
                ],
            ],

            // R654: honor p_is_detail_vn on PROVINCE rows
            'rpt_nationality_statistics_with_details' => [
                [
                    "        SELECT 'PROVINCE', nationality_code, CONCAT_WS(' - ', nationality_name, province), guest_nights, gender, rental_room_id, main_guest\n        FROM detail\n        WHERE nationality_code IN ('VNM', 'VN')\n",
                    "        SELECT 'PROVINCE', nationality_code, CONCAT_WS(' - ', nationality_name, province), guest_nights, gender, rental_room_id, main_guest\n        FROM detail\n        WHERE nationality_code IN ('VNM', 'VN') /* r654_vn */\n          AND COALESCE(p_is_detail_vn, 0) = 1\n",
                ],
            ],
        ];
    }
};
