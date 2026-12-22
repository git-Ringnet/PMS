<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * HKT Feedback Remediation (Post-Phase 3):
 *  1. `rpt_room_forecast` & `rpt_weekly_room_report`:
 *     - Align before-Night-Audit (dt = v_system_date) and after-Night-Audit (dt < v_system_date)
 *       occupancy counting so posted RM room-nights (is_room_night = 1 on departure_date,
 *       early checkout with bill, Late Check-in with shifted arrival_date = D+1) are counted
 *       consistently on both sides without MySQL 8 Error 1137 temp-table reopens or Cartesian joins.
 *     - Update `tmp_rf_occ_adults` and `tmp_wr_occ_adults` so shifted Late Check-in rooms
 *       (`arrival_date = D+1`, `late_checkin_date = D`) resolve stay-date guests cleanly.
 *     - Align `posted_bills` filter in `rpt_room_forecast` across past and current/future dates
 *       (`b.id IS NULL OR (b.deleted_at IS NULL AND COALESCE(b.status, 0) <> 3)`) so real posted
 *       No-Show charges stay stable before & after Night Audit, while unposted forecast revenue
 *       prioritizes `TRIM(rate_code) LIKE 'FOC%' / 'HU%'` over stale `rbs.rm_amt`.
 *     - Unify OOO lock calculation across `dt <= v_system_date` in both SPs with
 *       `NightAuditSnapshotService::countOooRoomsForDate()` (`>=` cutoff, `TIME(end_date)='00:00:00'`,
 *       `unlock_username='system'`, requiring BOTH `end_date` and `unlocked_at` to pass cutoff for
 *       manual unlocks, while tolerating `unlocked_at < start_date` clock-skew).
 *  2. `rpt_inhouse_guests` (Option 2A) + `rpt_inhouse_rooms` + `rpt_expected_breakfast_1`/`_2`:
 *     - Add 8th parameter `IN p_actual TINYINT` to `rpt_inhouse_guests` (default `0` = Dự kiến,
 *       matching `INHOUSE_ROOMS` forecast & `EXPECTED_BREAKFAST` D+1; `1` = Thực tế, preserving
 *       100% legacy `sp_285` behavior), including shifted Late Check-in rooms across all branches.
 *     - Consistently exclude cancelled (`b.status = 3`) and unbilled no-show (`b.status = 4`)
 *       bookings even when a stale child `booking_rooms` row retains `br.status = 1`.
 *     - Update `INHOUSE_GUESTS` report metadata (`report_data_sources`, `report_definitions`,
 *       and all `templates` linked to `INHOUSE_GUESTS`) atomically, idempotently, and reversibly.
 */
return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection($this->getConnection());
        if (! in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $applied = $this->patchProcedures(false);
        try {
            $this->patchInhouseGuestsMetadata(false);
        } catch (Throwable $e) {
            $this->restoreProcedures($applied);
            throw $e;
        }
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        if (! in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $this->patchInhouseGuestsMetadata(true);
        $this->patchProcedures(true);
    }

    /**
     * Two-phase atomic patcher: validates ALL procedures in memory before dropping/recreating any.
     *
     * @return array<string, array{0: string, 1: string}> Map of applied procedure => [sql_mode, original_sql]
     */
    public function patchProcedures(bool $rollback): array
    {
        $db = DB::connection($this->getConnection());
        if (! in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            return [];
        }

        $database = $db->getDatabaseName();
        $plans = [];

        // Phase 1: Validate every procedure in memory before issuing any DDL.
        foreach ($this->procedurePatches() as $name => $replacements) {
            $exists = $db->selectOne(
                'SELECT 1 FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = ? AND ROUTINE_TYPE = ? AND ROUTINE_NAME = ?',
                [$database, 'PROCEDURE', $name]
            );
            if (! $exists) {
                continue;
            }

            $row = $db->selectOne("SHOW CREATE PROCEDURE `{$name}`");
            $original = (string) ($row->{'Create Procedure'} ?? '');
            if ($original === '') {
                continue;
            }

            $sqlMode = (string) ($row->sql_mode ?? '');
            $patched = $this->applyPatchSet($name, $original, $replacements, $rollback);
            if ($patched === str_replace("\r\n", "\n", $original)) {
                continue;
            }

            $plans[$name] = [$sqlMode, $original, $patched];
        }

        if ($plans === []) {
            return [];
        }

        // Phase 2: Apply DDL with full restore on failure.
        $sessionMode = (string) ($db->selectOne('SELECT @@SESSION.sql_mode AS mode')->mode ?? '');
        $applied = [];

        try {
            foreach ($plans as $name => [$sqlMode, $original, $patched]) {
                $applied[$name] = [$sqlMode, $original];
                $db->statement('SET SESSION sql_mode = ?', [$sqlMode]);
                $db->unprepared("DROP PROCEDURE IF EXISTS `{$name}`");
                $db->unprepared($patched);
            }
        } catch (Throwable $e) {
            $this->restoreProcedures($applied);
            throw $e;
        } finally {
            $db->statement('SET SESSION sql_mode = ?', [$sessionMode]);
        }

        return $applied;
    }

    /**
     * @param  array<string, array{0: string, 1: string}>  $applied
     */
    private function restoreProcedures(array $applied): void
    {
        if ($applied === []) {
            return;
        }

        $db = DB::connection($this->getConnection());
        $sessionMode = (string) ($db->selectOne('SELECT @@SESSION.sql_mode AS mode')->mode ?? '');

        try {
            foreach (array_reverse($applied, true) as $name => [$sqlMode, $original]) {
                try {
                    $db->statement('SET SESSION sql_mode = ?', [$sqlMode]);
                    $db->unprepared("DROP PROCEDURE IF EXISTS `{$name}`");
                    $db->unprepared($original);
                } catch (Throwable) {
                    // Best-effort restore before rethrowing the root exception.
                }
            }
        } finally {
            $db->statement('SET SESSION sql_mode = ?', [$sessionMode]);
        }
    }

    /**
     * @param  array<int, array{0: string, 1: string, 2: int}>  $replacements
     */
    private function applyPatchSet(string $name, string $sql, array $replacements, bool $rollback): string
    {
        $normalized = str_replace("\r\n", "\n", $sql);
        $ordered = $rollback ? array_reverse($replacements) : $replacements;

        foreach ($ordered as $index => [$before, $after, $expected]) {
            $from = $rollback ? $after : $before;
            $to = $rollback ? $before : $after;

            if ($from !== $to && (str_contains($to, $from) || str_contains($from, $to))) {
                throw new LogicException("Overlapping SQL anchor #{$index} in {$name}.");
            }

            $fromCount = substr_count($normalized, $from);
            $toCount = substr_count($normalized, $to);

            if ($fromCount === 0 && $toCount >= $expected) {
                continue;
            }
            if ($fromCount !== $expected || $toCount > 0) {
                throw new RuntimeException(
                    "Anchor mismatch for {$name}#{$index} (" . ($rollback ? 'down' : 'up') . "): expected {$expected}, found_from={$fromCount}, found_to={$toCount}."
                );
            }

            $normalized = str_replace($from, $to, $normalized);
        }

        return $normalized;
    }

    /**
     * @return array<string, array<int, array{0: string, 1: string, 2: int}>>
     */
    public function procedurePatches(): array
    {
        return [
            'rpt_room_forecast' => [
                // 0. Create tmp_rf_posted_room_span (single-reference helper to prevent MySQL 8 Error 1137)
                [
                    "    INSERT INTO tmp_rf_posted_room_rm (room_id, svc_date)\n"
                    . "    SELECT room_id, svc_date FROM tmp_rf_posted_room WHERE has_rm_night = 1;\n"
                    . "\n"
                    . "    DROP TEMPORARY TABLE IF EXISTS tmp_rf_brs;",
                    "    INSERT INTO tmp_rf_posted_room_rm (room_id, svc_date)\n"
                    . "    SELECT room_id, svc_date FROM tmp_rf_posted_room WHERE has_rm_night = 1;\n"
                    . "\n"
                    . "    DROP TEMPORARY TABLE IF EXISTS tmp_rf_posted_room_span;\n"
                    . "    CREATE TEMPORARY TABLE tmp_rf_posted_room_span (\n"
                    . "        room_id VARCHAR(50) NOT NULL,\n"
                    . "        min_svc_date DATE NOT NULL,\n"
                    . "        max_svc_date DATE NOT NULL,\n"
                    . "        PRIMARY KEY (room_id)\n"
                    . "    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;\n"
                    . "\n"
                    . "    INSERT INTO tmp_rf_posted_room_span (room_id, min_svc_date, max_svc_date)\n"
                    . "    SELECT room_id, MIN(svc_date), MAX(svc_date)\n"
                    . "    FROM tmp_rf_posted_room\n"
                    . "    WHERE has_rm_night = 1\n"
                    . "    GROUP BY room_id;\n"
                    . "\n"
                    . "    DROP TEMPORARY TABLE IF EXISTS tmp_rf_brs;",
                    1,
                ],
                // 0b. Allow shifted Late Check-in rooms (arrival_date = D+1, late_checkin_date = D) in tmp_rf_occ_adults
                [
                    "       AND COALESCE(br0.status, 0) IN (0, 1, 2, 100)\n"
                    . "       AND oc.dt >= DATE(br0.arrival_date)\n"
                    . "       AND oc.dt <= GREATEST(",
                    "       AND COALESCE(br0.status, 0) IN (0, 1, 2, 100)\n"
                    . "       AND (\n"
                    . "           oc.dt >= DATE(br0.arrival_date)\n"
                    . "           OR EXISTS (\n"
                    . "               SELECT 1 FROM late_checkins lc_br\n"
                    . "               WHERE lc_br.booking_room_id = br0.id\n"
                    . "                 AND DATE(lc_br.late_checkin_date) <= oc.dt\n"
                    . "           )\n"
                    . "       )\n"
                    . "       AND oc.dt <= GREATEST(",
                    1,
                ],
                // 1. Include rooms with posted RM room-nights in [v_from, v_to] inside eligible_rooms (Late Check-in / checkout-day RM)
                [
                    "            COALESCE(r.room_number, '') AS room_number,\n"
                    . "            b.breakfast_included AS booking_breakfast_included\n"
                    . "        FROM booking_rooms br\n"
                    . "        INNER JOIN bookings b ON b.id = br.booking_id\n"
                    . "        LEFT JOIN tmp_rf_root_arrival ra\n"
                    . "            ON ra.booking_room_id = br.id\n"
                    . "           AND ra.booking_id = br.booking_id\n"
                    . "        LEFT JOIN registration_statuses rs\n"
                    . "            ON rs.booking_status_id = b.registration_status_id\n"
                    . "        LEFT JOIN rooms r ON r.room_number = br.room_number",
                    "            COALESCE(r.room_number, '') AS room_number,\n"
                    . "            b.breakfast_included AS booking_breakfast_included,\n"
                    . "            pr_span.min_svc_date AS min_rm_night_date,\n"
                    . "            pr_span.max_svc_date AS max_rm_night_date\n"
                    . "        FROM booking_rooms br\n"
                    . "        INNER JOIN bookings b ON b.id = br.booking_id\n"
                    . "        LEFT JOIN tmp_rf_root_arrival ra\n"
                    . "            ON ra.booking_room_id = br.id\n"
                    . "           AND ra.booking_id = br.booking_id\n"
                    . "        LEFT JOIN registration_statuses rs\n"
                    . "            ON rs.booking_status_id = b.registration_status_id\n"
                    . "        LEFT JOIN rooms r ON r.room_number = br.room_number\n"
                    . "        LEFT JOIN tmp_rf_posted_room_span pr_span ON pr_span.room_id = br.id",
                    1,
                ],
                [
                    "          AND GREATEST(\n"
                    . "              DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)),\n"
                    . "              DATE(br.arrival_date)\n"
                    . "          ) >= v_from\n"
                    . "          AND LEAST(\n"
                    . "              DATE(br.arrival_date),\n"
                    . "              COALESCE(ra.root_arrival_date, DATE(br.arrival_date))\n"
                    . "          ) <= v_to\n"
                    . "    ), posted_bills AS (",
                    "          AND (\n"
                    . "              (\n"
                    . "                  GREATEST(\n"
                    . "                      DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)),\n"
                    . "                      DATE(br.arrival_date)\n"
                    . "                  ) >= v_from\n"
                    . "                  AND LEAST(\n"
                    . "                      DATE(br.arrival_date),\n"
                    . "                      COALESCE(ra.root_arrival_date, DATE(br.arrival_date))\n"
                    . "                  ) <= v_to\n"
                    . "              )\n"
                    . "              OR pr_span.room_id IS NOT NULL\n"
                    . "          )\n"
                    . "    ), posted_bills AS (",
                    1,
                ],
                // 2. Align posted_bills filter consistently before & after Night Audit (preserves legacy sp_023 No-Show & walk-in revenue while excluding deleted/cancelled bookings)
                [
                    "          -- RC-5 (sp_023:563-597, 643-649): past posted bills (e.g. no-show charges) are NOT filtered by IsAvailability or b.status IN (3,4)\n"
                    . "          AND (\n"
                    . "              (DATE(COALESCE(rnb.rnb_date, sb.Date)) < v_system_date\n"
                    . "                  AND (b.id IS NULL OR b.deleted_at IS NULL))\n"
                    . "              OR (DATE(COALESCE(rnb.rnb_date, sb.Date)) >= v_system_date\n"
                    . "                  AND (b.id IS NULL OR (b.deleted_at IS NULL AND b.status NOT IN (3, 4) AND COALESCE(rs.is_availability, 1) = 1)))\n"
                    . "          )",
                    "          -- Consistent posted-bill filter across past & current/future dates:\n"
                    . "          -- excludes deleted/cancelled bookings (b.status = 3) while keeping real posted No-Show charges stable before & after Night Audit.\n"
                    . "          AND (b.id IS NULL OR (b.deleted_at IS NULL AND COALESCE(b.status, 0) <> 3))",
                    1,
                ],
                // 3. Phase parity for OccRooms, OccAdult, HouseUse, FOCAll: posted RM night always counts on both sides of Night Audit
                [
                    "                 AND (\n"
                    . "                     (c.dt < v_system_date AND COALESCE(prs.has_rm_night, 0) = 1)\n"
                    . "                     OR (\n"
                    . "                         c.dt >= v_system_date\n"
                    . "                         AND (\n"
                    . "                             (c.dt >= er.arrival_date AND c.dt < er.departure_date)\n"
                    . "                             OR (\n"
                    . "                                 er.status IN (0, 1, 2)\n"
                    . "                                 AND er.arrival_date = c.dt\n"
                    . "                                 AND er.departure_date = c.dt\n"
                    . "                                 AND (er.has_same_day_rm_night = 1 OR (er.is_day_use = 1 AND v_is_room_night_day_use = 1))\n"
                    . "                             )\n"
                    . "                         )\n"
                    . "                     )\n"
                    . "                 )",
                    "                 AND (\n"
                    . "                     COALESCE(prs.has_rm_night, 0) = 1\n"
                    . "                     OR (\n"
                    . "                         c.dt >= v_system_date\n"
                    . "                         AND (\n"
                    . "                             (c.dt >= er.arrival_date AND c.dt < er.departure_date)\n"
                    . "                             OR (\n"
                    . "                                 er.status IN (0, 1, 2)\n"
                    . "                                 AND er.arrival_date = c.dt\n"
                    . "                                 AND er.departure_date = c.dt\n"
                    . "                                 AND er.is_day_use = 1\n"
                    . "                                 AND v_is_room_night_day_use = 1\n"
                    . "                             )\n"
                    . "                         )\n"
                    . "                     )\n"
                    . "                 )",
                    4,
                ],
                // 4. Match TRIM(rate_code) FOC% / HU% prefixes (even if stale rbs.rm_amt exists) in unposted RM_gross & RMDay
                [
                    "                THEN COALESCE(\n"
                    . "                    rbs.rm_amt,\n"
                    . "                    CASE\n"
                    . "                        WHEN UPPER(COALESCE(er.rate_code, '')) IN ('FOC', 'HU') THEN 0\n"
                    . "                        ELSE COALESCE(er.rate, 0)\n"
                    . "                    END\n"
                    . "                )",
                    "                THEN CASE\n"
                    . "                    WHEN UPPER(TRIM(COALESCE(er.rate_code, ''))) LIKE 'FOC%' OR UPPER(TRIM(COALESCE(er.rate_code, ''))) LIKE 'HU%' THEN 0\n"
                    . "                    ELSE COALESCE(rbs.rm_amt, COALESCE(er.rate, 0))\n"
                    . "                END",
                    2,
                ],
                // 5. Unify OOO lock calculation for c.dt <= v_system_date (matches NightAuditSnapshotService::countOooRoomsForDate)
                [
                    "                  AND (\n"
                    . "                      (\n"
                    . "                          c.dt < v_system_date\n"
                    . "                          AND (\n"
                    . "                              COALESCE(rl.is_active, 1) = 1\n"
                    . "                              OR (\n"
                    . "                                  (rl.is_active IN (0, 2) OR LOWER(COALESCE(rl.status, '')) IN ('done', '2', 'unlocked'))\n"
                    . "                                  AND (\n"
                    . "                                      LOWER(COALESCE(rl.unlock_username, '')) = 'system'\n"
                    . "                                      OR (\n"
                    . "                                          rl.unlocked_at IS NULL\n"
                    . "                                          AND (\n"
                    . "                                              rl.end_date IS NULL\n"
                    . "                                              OR DATE(rl.end_date) > c.dt\n"
                    . "                                              OR TIME(rl.end_date) = '00:00:00'\n"
                    . "                                              OR TIME(rl.end_date) >= v_ooo_cutoff\n"
                    . "                                          )\n"
                    . "                                      )\n"
                    . "                                      OR DATE(rl.unlocked_at) > c.dt\n"
                    . "                                      OR (DATE(rl.unlocked_at) = c.dt AND TIME(rl.unlocked_at) >= v_ooo_cutoff)\n"
                    . "                                  )\n"
                    . "                              )\n"
                    . "                          )\n"
                    . "                      )\n"
                    . "                      OR (\n"
                    . "                          c.dt = v_system_date\n"
                    . "                          AND (\n"
                    . "                              COALESCE(rl.is_active, 1) = 1\n"
                    . "                              OR (\n"
                    . "                                  (rl.is_active IN (0, 2) OR LOWER(COALESCE(rl.status, '')) IN ('done', '2', 'unlocked'))\n"
                    . "                                  AND (\n"
                    . "                                      (rl.end_date IS NOT NULL AND DATE(rl.end_date) > c.dt)\n"
                    . "                                      OR (COALESCE(rl.unlocked_at, rl.end_date) IS NOT NULL AND TIME(COALESCE(rl.unlocked_at, rl.end_date)) > v_ooo_cutoff)\n"
                    . "                                  )\n"
                    . "                              )\n"
                    . "                          )\n"
                    . "                      )\n"
                    . "                      OR (\n"
                    . "                          c.dt > v_system_date\n"
                    . "                          AND COALESCE(rl.is_active, 1) = 1\n"
                    . "                      )\n"
                    . "                  )",
                    "                  AND (\n"
                    . "                      (\n"
                    . "                          c.dt <= v_system_date\n"
                    . "                          AND (\n"
                    . "                              COALESCE(rl.is_active, 1) = 1\n"
                    . "                              OR (\n"
                    . "                                  (rl.is_active IN (0, 2) OR LOWER(COALESCE(rl.status, '')) IN ('done', '2', 'unlocked'))\n"
                    . "                                  AND (\n"
                    . "                                      LOWER(COALESCE(rl.unlock_username, '')) = 'system'\n"
                    . "                                      OR (\n"
                    . "                                          (\n"
                    . "                                              rl.end_date IS NULL\n"
                    . "                                              OR DATE(rl.end_date) > c.dt\n"
                    . "                                              OR TIME(rl.end_date) = '00:00:00'\n"
                    . "                                              OR TIME(rl.end_date) >= v_ooo_cutoff\n"
                    . "                                          )\n"
                    . "                                          AND (\n"
                    . "                                              rl.unlocked_at IS NULL\n"
                    . "                                              OR (rl.start_date IS NOT NULL AND DATE(rl.unlocked_at) < DATE(rl.start_date))\n"
                    . "                                              OR DATE(rl.unlocked_at) > c.dt\n"
                    . "                                              OR (DATE(rl.unlocked_at) = c.dt AND TIME(rl.unlocked_at) >= v_ooo_cutoff)\n"
                    . "                                          )\n"
                    . "                                      )\n"
                    . "                                  )\n"
                    . "                              )\n"
                    . "                          )\n"
                    . "                      )\n"
                    . "                      OR (\n"
                    . "                          c.dt > v_system_date\n"
                    . "                          AND COALESCE(rl.is_active, 1) = 1\n"
                    . "                      )\n"
                    . "                  )",
                    1,
                ],
                // 6. Include posted RM span dates in daily_base JOIN to eligible_rooms
                [
                    "        LEFT JOIN eligible_rooms er\n"
                    . "          ON (\n"
                    . "              er.departure_date = c.dt\n"
                    . "              OR er.true_arrival_date = c.dt\n"
                    . "              OR (c.dt >= er.arrival_date AND c.dt < er.departure_date)\n"
                    . "              OR (er.arrival_date = c.dt AND er.departure_date = c.dt)\n"
                    . "          )",
                    "        LEFT JOIN eligible_rooms er\n"
                    . "          ON (\n"
                    . "              er.departure_date = c.dt\n"
                    . "              OR er.true_arrival_date = c.dt\n"
                    . "              OR (c.dt >= er.arrival_date AND c.dt < er.departure_date)\n"
                    . "              OR (er.arrival_date = c.dt AND er.departure_date = c.dt)\n"
                    . "              OR (er.min_rm_night_date IS NOT NULL AND c.dt BETWEEN er.min_rm_night_date AND er.max_rm_night_date)\n"
                    . "          )",
                    1,
                ],
                // 7. Drop tmp_rf_posted_room_span on procedure exit
                [
                    "    DROP TEMPORARY TABLE IF EXISTS tmp_rf_brs;\n"
                    . "    DROP TEMPORARY TABLE IF EXISTS tmp_rf_posted_room_rm;",
                    "    DROP TEMPORARY TABLE IF EXISTS tmp_rf_brs;\n"
                    . "    DROP TEMPORARY TABLE IF EXISTS tmp_rf_posted_room_span;\n"
                    . "    DROP TEMPORARY TABLE IF EXISTS tmp_rf_posted_room_rm;",
                    1,
                ],
            ],

            'rpt_weekly_room_report' => [
                // 0. Create tmp_wr_rm_night_span (single-reference helper to prevent MySQL 8 Error 1137)
                [
                    "      AND COALESCE(NULLIF(TRIM(sb0.RentalRoomId1), ''), NULLIF(TRIM(sb0.RentalRoomId2), '')) IS NOT NULL;\n"
                    . "\n"
                    . "    -- Stay-date active adult count per room",
                    "      AND COALESCE(NULLIF(TRIM(sb0.RentalRoomId1), ''), NULLIF(TRIM(sb0.RentalRoomId2), '')) IS NOT NULL;\n"
                    . "\n"
                    . "    DROP TEMPORARY TABLE IF EXISTS tmp_wr_rm_night_span;\n"
                    . "    CREATE TEMPORARY TABLE tmp_wr_rm_night_span (\n"
                    . "        room_id VARCHAR(50) NOT NULL,\n"
                    . "        min_svc_date DATE NOT NULL,\n"
                    . "        max_svc_date DATE NOT NULL,\n"
                    . "        PRIMARY KEY (room_id)\n"
                    . "    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;\n"
                    . "\n"
                    . "    INSERT INTO tmp_wr_rm_night_span (room_id, min_svc_date, max_svc_date)\n"
                    . "    SELECT room_id, MIN(svc_date), MAX(svc_date)\n"
                    . "    FROM tmp_wr_rm_night\n"
                    . "    GROUP BY room_id;\n"
                    . "\n"
                    . "    -- Stay-date active adult count per room",
                    1,
                ],
                // 0b. Allow shifted Late Check-in rooms (arrival_date = D+1, late_checkin_date = D) in tmp_wr_occ_adults
                [
                    "       AND COALESCE(br0.status, 0) IN (0, 1, 2, 100)\n"
                    . "       AND oc.dt >= DATE(br0.arrival_date)\n"
                    . "       AND oc.dt <= GREATEST(",
                    "       AND COALESCE(br0.status, 0) IN (0, 1, 2, 100)\n"
                    . "       AND (\n"
                    . "           oc.dt >= DATE(br0.arrival_date)\n"
                    . "           OR EXISTS (\n"
                    . "               SELECT 1 FROM late_checkins lc_br\n"
                    . "               WHERE lc_br.booking_room_id = br0.id\n"
                    . "                 AND DATE(lc_br.late_checkin_date) <= oc.dt\n"
                    . "           )\n"
                    . "       )\n"
                    . "       AND oc.dt <= GREATEST(",
                    1,
                ],
                // 1. Align daily_occupied join (pre-filtered non-Cartesian range + posted RM span) and parity on wd.report_date >= v_system_date
                [
                    "        FROM week_days AS wd\n"
                    . "        INNER JOIN booking_rooms AS br\n"
                    . "            ON wd.report_date >= DATE(br.arrival_date)\n"
                    . "           AND wd.report_date <= GREATEST(\n"
                    . "               DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)),\n"
                    . "               DATE(br.arrival_date)\n"
                    . "           )\n"
                    . "        INNER JOIN bookings AS b ON b.id = br.booking_id\n"
                    . "        LEFT JOIN tmp_wr_rm_night AS rn",
                    "        FROM week_days AS wd\n"
                    . "        INNER JOIN (\n"
                    . "            SELECT\n"
                    . "                br0.*,\n"
                    . "                LEAST(DATE(br0.arrival_date), COALESCE(rns0.min_svc_date, DATE(br0.arrival_date))) AS eff_start_date,\n"
                    . "                GREATEST(\n"
                    . "                    DATE(COALESCE(br0.CheckoutDate, DATE_ADD(br0.arrival_date, INTERVAL COALESCE(br0.ActutalNumOfDays, 0) DAY), br0.departure_date)),\n"
                    . "                    DATE(br0.arrival_date),\n"
                    . "                    COALESCE(rns0.max_svc_date, DATE(br0.arrival_date))\n"
                    . "                ) AS eff_end_date\n"
                    . "            FROM booking_rooms AS br0\n"
                    . "            LEFT JOIN tmp_wr_rm_night_span AS rns0 ON rns0.room_id = br0.id\n"
                    . "            WHERE br0.deleted_at IS NULL\n"
                    . "              AND (\n"
                    . "                  (\n"
                    . "                      GREATEST(\n"
                    . "                          DATE(COALESCE(br0.CheckoutDate, DATE_ADD(br0.arrival_date, INTERVAL COALESCE(br0.ActutalNumOfDays, 0) DAY), br0.departure_date)),\n"
                    . "                          DATE(br0.arrival_date)\n"
                    . "                      ) >= v_start_date\n"
                    . "                      AND DATE(br0.arrival_date) <= v_end_date\n"
                    . "                  )\n"
                    . "                  OR rns0.room_id IS NOT NULL\n"
                    . "              )\n"
                    . "        ) AS br\n"
                    . "            ON wd.report_date BETWEEN br.eff_start_date AND br.eff_end_date\n"
                    . "        INNER JOIN bookings AS b ON b.id = br.booking_id\n"
                    . "        LEFT JOIN tmp_wr_rm_night AS rn",
                    1,
                ],
                [
                    "          AND (\n"
                    . "              (wd.report_date < v_system_date AND rn.room_id IS NOT NULL)\n"
                    . "              OR (\n"
                    . "                  wd.report_date >= v_system_date\n"
                    . "                  AND (\n"
                    . "                      (wd.report_date >= DATE(br.arrival_date)\n"
                    . "                          AND wd.report_date < DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)))\n"
                    . "                      OR (\n"
                    . "                          COALESCE(br.status, 0) IN (0, 1, 2)\n"
                    . "                          AND DATE(br.arrival_date) = wd.report_date\n"
                    . "                          AND DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)) = wd.report_date\n"
                    . "                          AND (rn.room_id IS NOT NULL OR (COALESCE(br.is_day_use, 0) = 1 AND v_is_room_night_day_use = 1))\n"
                    . "                      )\n"
                    . "                  )\n"
                    . "              )\n"
                    . "          )",
                    "          AND (\n"
                    . "              rn.room_id IS NOT NULL\n"
                    . "              OR (\n"
                    . "                  wd.report_date >= v_system_date\n"
                    . "                  AND (\n"
                    . "                      (wd.report_date >= DATE(br.arrival_date)\n"
                    . "                          AND wd.report_date < DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)))\n"
                    . "                      OR (\n"
                    . "                          COALESCE(br.status, 0) IN (0, 1, 2)\n"
                    . "                          AND DATE(br.arrival_date) = wd.report_date\n"
                    . "                          AND DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date)) = wd.report_date\n"
                    . "                          AND COALESCE(br.is_day_use, 0) = 1\n"
                    . "                          AND v_is_room_night_day_use = 1\n"
                    . "                      )\n"
                    . "                  )\n"
                    . "              )\n"
                    . "          )",
                    1,
                ],
                // 2. Unify OOO lock calculation for wd.report_date <= v_system_date
                [
                    "                  AND (\n"
                    . "                      (\n"
                    . "                          wd.report_date < v_system_date\n"
                    . "                          AND (\n"
                    . "                              COALESCE(rl.is_active, 1) = 1\n"
                    . "                              OR (\n"
                    . "                                  (rl.is_active IN (0, 2) OR LOWER(COALESCE(rl.status, '')) IN ('done', '2', 'unlocked'))\n"
                    . "                                  AND (\n"
                    . "                                      LOWER(COALESCE(rl.unlock_username, '')) = 'system'\n"
                    . "                                      OR (\n"
                    . "                                          rl.unlocked_at IS NULL\n"
                    . "                                          AND (\n"
                    . "                                              rl.end_date IS NULL\n"
                    . "                                              OR DATE(rl.end_date) > wd.report_date\n"
                    . "                                              OR TIME(rl.end_date) = '00:00:00'\n"
                    . "                                              OR TIME(rl.end_date) >= v_ooo_cutoff\n"
                    . "                                          )\n"
                    . "                                      )\n"
                    . "                                      OR DATE(rl.unlocked_at) > wd.report_date\n"
                    . "                                      OR (DATE(rl.unlocked_at) = wd.report_date AND TIME(rl.unlocked_at) >= v_ooo_cutoff)\n"
                    . "                                  )\n"
                    . "                              )\n"
                    . "                          )\n"
                    . "                      )\n"
                    . "                      OR (\n"
                    . "                          wd.report_date = v_system_date\n"
                    . "                          AND (\n"
                    . "                              COALESCE(rl.is_active, 1) = 1\n"
                    . "                              OR (\n"
                    . "                                  (rl.is_active IN (0, 2) OR LOWER(COALESCE(rl.status, '')) IN ('done', '2', 'unlocked'))\n"
                    . "                                  AND (\n"
                    . "                                      (rl.end_date IS NOT NULL AND DATE(rl.end_date) > wd.report_date)\n"
                    . "                                      OR (COALESCE(rl.unlocked_at, rl.end_date) IS NOT NULL AND TIME(COALESCE(rl.unlocked_at, rl.end_date)) > v_ooo_cutoff)\n"
                    . "                                  )\n"
                    . "                              )\n"
                    . "                          )\n"
                    . "                      )\n"
                    . "                      OR (\n"
                    . "                          wd.report_date > v_system_date\n"
                    . "                          AND COALESCE(rl.is_active, 1) = 1\n"
                    . "                      )\n"
                    . "                  )",
                    "                  AND (\n"
                    . "                      (\n"
                    . "                          wd.report_date <= v_system_date\n"
                    . "                          AND (\n"
                    . "                              COALESCE(rl.is_active, 1) = 1\n"
                    . "                              OR (\n"
                    . "                                  (rl.is_active IN (0, 2) OR LOWER(COALESCE(rl.status, '')) IN ('done', '2', 'unlocked'))\n"
                    . "                                  AND (\n"
                    . "                                      LOWER(COALESCE(rl.unlock_username, '')) = 'system'\n"
                    . "                                      OR (\n"
                    . "                                          (\n"
                    . "                                              rl.end_date IS NULL\n"
                    . "                                              OR DATE(rl.end_date) > wd.report_date\n"
                    . "                                              OR TIME(rl.end_date) = '00:00:00'\n"
                    . "                                              OR TIME(rl.end_date) >= v_ooo_cutoff\n"
                    . "                                          )\n"
                    . "                                          AND (\n"
                    . "                                              rl.unlocked_at IS NULL\n"
                    . "                                              OR (rl.start_date IS NOT NULL AND DATE(rl.unlocked_at) < DATE(rl.start_date))\n"
                    . "                                              OR DATE(rl.unlocked_at) > wd.report_date\n"
                    . "                                              OR (DATE(rl.unlocked_at) = wd.report_date AND TIME(rl.unlocked_at) >= v_ooo_cutoff)\n"
                    . "                                          )\n"
                    . "                                      )\n"
                    . "                                  )\n"
                    . "                              )\n"
                    . "                          )\n"
                    . "                      )\n"
                    . "                      OR (\n"
                    . "                          wd.report_date > v_system_date\n"
                    . "                          AND COALESCE(rl.is_active, 1) = 1\n"
                    . "                      )\n"
                    . "                  )",
                    1,
                ],
                // 3. Drop tmp_wr_rm_night_span on exit
                [
                    "    DROP TEMPORARY TABLE IF EXISTS tmp_wr_occ_adults;\n"
                    . "    DROP TEMPORARY TABLE IF EXISTS tmp_wr_root_arrival;\n"
                    . "    DROP TEMPORARY TABLE IF EXISTS tmp_wr_rm_night;",
                    "    DROP TEMPORARY TABLE IF EXISTS tmp_wr_occ_adults;\n"
                    . "    DROP TEMPORARY TABLE IF EXISTS tmp_wr_root_arrival;\n"
                    . "    DROP TEMPORARY TABLE IF EXISTS tmp_wr_rm_night_span;\n"
                    . "    DROP TEMPORARY TABLE IF EXISTS tmp_wr_rm_night;",
                    1,
                ],
            ],

            'rpt_inhouse_guests' => [
                // 0. Add 8th parameter IN p_actual TINYINT (default 0 = Dự kiến; 1 = Thực tế legacy sp_285)
                [
                    "    IN p_show_booking TINYINT,\n"
                    . "    IN p_show_note TINYINT\n"
                    . ")\n"
                    . "    READS SQL DATA\n"
                    . "BEGIN\n"
                    . "    DECLARE v_system_date DATE;\n"
                    . "    SELECT DATE(system_date) INTO v_system_date FROM system_date_rolls ORDER BY id DESC LIMIT 1;\n"
                    . "    SET v_system_date = COALESCE(v_system_date, CURRENT_DATE());",
                    "    IN p_show_booking TINYINT,\n"
                    . "    IN p_show_note TINYINT,\n"
                    . "    IN p_actual TINYINT\n"
                    . ")\n"
                    . "    READS SQL DATA\n"
                    . "BEGIN\n"
                    . "    DECLARE v_system_date DATE;\n"
                    . "    DECLARE v_actual TINYINT;\n"
                    . "    SELECT DATE(system_date) INTO v_system_date FROM system_date_rolls ORDER BY id DESC LIMIT 1;\n"
                    . "    SET v_system_date = COALESCE(v_system_date, CURRENT_DATE());\n"
                    . "    SET v_actual = COALESCE(p_actual, 0);",
                    1,
                ],
                // 1. Support Forecast (v_actual = 0), Actual (v_actual = 1 legacy sp_285), AND shifted Late Check-in rooms (arrival_date = D+1, late_checkin_date = D) across all branches
                [
                    "    eligible_room_days AS (\n"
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
                    "    eligible_room_days AS (\n"
                    . "        /* Quá khứ (< v_system_date): phòng có đêm RM đã post, kể cả Late Check-in (arrival_date dời sang D+1, status 0/1/2) */\n"
                    . "        SELECT br.id AS rental_room_id, prn.stay_date\n"
                    . "        FROM posted_room_nights AS prn\n"
                    . "        INNER JOIN booking_rooms AS br ON br.id = prn.rental_room_id AND br.deleted_at IS NULL\n"
                    . "        INNER JOIN report_dates AS rd ON rd.stay_date = prn.stay_date\n"
                    . "        WHERE prn.stay_date < v_system_date\n"
                    . "          AND (\n"
                    . "              br.status IN (1, 2, 100)\n"
                    . "              OR (br.status = 0 AND EXISTS (SELECT 1 FROM late_checkins AS lc_p WHERE lc_p.booking_room_id = br.id AND DATE(lc_p.late_checkin_date) <= prn.stay_date))\n"
                    . "          )\n"
                    . "          AND (br.status <> 100 OR COALESCE(br.ActutalNumOfDays, 0) <> 0)\n"
                    . "          AND prn.stay_date BETWEEN LEAST(DATE(br.arrival_date), COALESCE((SELECT MIN(DATE(lc0.late_checkin_date)) FROM late_checkins AS lc0 WHERE lc0.booking_room_id = br.id), DATE(br.arrival_date)))\n"
                    . "                                AND DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date))\n"
                    . "        UNION\n"
                    . "        /* Dự kiến cuối ngày (v_actual = 0): phòng đã nhận hoặc đặt trước chắc chắn ngủ lại đêm stay_date */\n"
                    . "        SELECT br.id AS rental_room_id, rd.stay_date\n"
                    . "        FROM booking_rooms AS br\n"
                    . "        INNER JOIN report_dates AS rd\n"
                    . "            ON rd.stay_date >= v_system_date\n"
                    . "           AND rd.stay_date >= DATE(br.arrival_date)\n"
                    . "           AND rd.stay_date < DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date))\n"
                    . "        WHERE v_actual = 0\n"
                    . "          AND br.deleted_at IS NULL\n"
                    . "          AND br.status IN (0, 1)\n"
                    . "          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')\n"
                    . "        UNION\n"
                    . "        /* Dự kiến (v_actual = 0): giữ phòng đã post đêm phòng RM (is_room_night = 1) trong ngày >= v_system_date (kể cả Late Check-in) */\n"
                    . "        SELECT br.id AS rental_room_id, prn.stay_date\n"
                    . "        FROM posted_room_nights AS prn\n"
                    . "        INNER JOIN booking_rooms AS br ON br.id = prn.rental_room_id AND br.deleted_at IS NULL\n"
                    . "        INNER JOIN report_dates AS rd ON rd.stay_date = prn.stay_date\n"
                    . "        WHERE v_actual = 0\n"
                    . "          AND prn.stay_date >= v_system_date\n"
                    . "          AND br.status IN (0, 1, 2)\n"
                    . "          AND prn.stay_date BETWEEN LEAST(DATE(br.arrival_date), COALESCE((SELECT MIN(DATE(lc0.late_checkin_date)) FROM late_checkins AS lc0 WHERE lc0.booking_room_id = br.id), DATE(br.arrival_date)))\n"
                    . "                                AND DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date))\n"
                    . "        UNION\n"
                    . "        /* Thực tế (v_actual = 1): bảo toàn 100% legacy sp_285 */\n"
                    . "        SELECT br.id AS rental_room_id, rd.stay_date\n"
                    . "        FROM booking_rooms AS br\n"
                    . "        INNER JOIN report_dates AS rd ON rd.stay_date >= v_system_date AND rd.stay_date >= DATE(br.arrival_date)\n"
                    . "           AND rd.stay_date <= DATE_ADD(DATE(br.arrival_date), INTERVAL GREATEST(CAST(COALESCE(br.ActutalNumOfDays, 0) AS SIGNED) - IF(COALESCE(br.is_day_use, 0) = 1, 0, 1), 0) DAY)\n"
                    . "        WHERE v_actual = 1 AND br.deleted_at IS NULL AND br.status = 1 AND (COALESCE(br.ActutalNumOfDays, 0) <> 0 OR COALESCE(br.is_day_use, 0) = 1)\n"
                    . "          AND br.room_number IS NOT NULL AND br.room_number NOT LIKE '0%'\n"
                    . "          AND rd.stay_date <= DATE(COALESCE(br.CheckoutDate, br.departure_date))\n"
                    . "        UNION\n"
                    . "        SELECT br.id AS rental_room_id, prn.stay_date\n"
                    . "        FROM posted_room_nights AS prn\n"
                    . "        INNER JOIN booking_rooms AS br ON br.id = prn.rental_room_id AND br.deleted_at IS NULL\n"
                    . "        INNER JOIN report_dates AS rd ON rd.stay_date = prn.stay_date\n"
                    . "        WHERE v_actual = 1 AND prn.stay_date >= v_system_date\n"
                    . "          AND (\n"
                    . "              br.status = 1\n"
                    . "              OR (br.status = 0 AND EXISTS (SELECT 1 FROM late_checkins AS lc_a WHERE lc_a.booking_room_id = br.id AND DATE(lc_a.late_checkin_date) <= prn.stay_date))\n"
                    . "          )\n"
                    . "          AND prn.stay_date BETWEEN LEAST(DATE(br.arrival_date), COALESCE((SELECT MIN(DATE(lc0.late_checkin_date)) FROM late_checkins AS lc0 WHERE lc0.booking_room_id = br.id), DATE(br.arrival_date)))\n"
                    . "                                AND DATE(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date))\n"
                    . "        UNION\n"
                    . "        SELECT br.id AS rental_room_id, v_system_date AS stay_date\n"
                    . "        FROM booking_rooms AS br\n"
                    . "        INNER JOIN report_dates AS rd ON rd.stay_date = v_system_date\n"
                    . "        WHERE v_actual = 1 AND br.deleted_at IS NULL AND br.status = 1 AND DATE(COALESCE(br.CheckoutDate, br.departure_date)) = v_system_date\n"
                    . "          AND v_system_date BETWEEN DATE(br.arrival_date) AND DATE(COALESCE(br.CheckoutDate, br.departure_date))\n"
                    . "          AND EXISTS (SELECT 1 FROM posted_room_nights AS previous_night WHERE previous_night.rental_room_id = br.id AND previous_night.stay_date = DATE_SUB(v_system_date, INTERVAL 1 DAY))\n"
                    . "    ),",
                    1,
                ],
                // 2. Coalesce NULL room_number for unassigned forecast rooms & exclude cancelled/no-show bookings
                [
                    "            brg.guest_id AS CustomerId,\n"
                    . "            br.room_number AS Room,",
                    "            brg.guest_id AS CustomerId,\n"
                    . "            COALESCE(br.room_number, '') AS Room,",
                    1,
                ],
                [
                    "        WHERE COALESCE(rs.is_availability, 1) = 1\n"
                    . "          AND COALESCE(r.is_internal, 0) = 0\n"
                    . "          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')\n"
                    . "          AND (p_company_id IS NULL OR p_company_id = 0 OR b.company_id = p_company_id)",
                    "        WHERE COALESCE(rs.is_availability, 1) = 1\n"
                    . "          AND COALESCE(b.status, 0) NOT IN (3, 4)\n"
                    . "          AND COALESCE(r.is_internal, 0) = 0\n"
                    . "          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')\n"
                    . "          AND (p_company_id IS NULL OR p_company_id = 0 OR b.company_id = p_company_id)",
                    1,
                ],
            ],

            'rpt_inhouse_rooms' => [
                // Exclude cancelled bookings (b.status = 3) and unbilled no-show bookings (b.status = 4 without RM night)
                // even when a stale child booking_room still has br.status = 1 (matches rpt_inhouse_guests / rpt_room_forecast).
                [
                    "        WHERE br.deleted_at IS NULL\n"
                    . "          AND COALESCE(r.is_internal, 0) = 0",
                    "        WHERE br.deleted_at IS NULL\n"
                    . "          AND COALESCE(b.status, 0) <> 3\n"
                    . "          AND (COALESCE(b.status, 0) <> 4 OR rd.has_room_night = 1)\n"
                    . "          AND COALESCE(r.is_internal, 0) = 0",
                    1,
                ],
            ],

            'rpt_expected_breakfast_1' => [
                [
                    "    INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL\n"
                    . "    LEFT JOIN registration_statuses rs ON rs.booking_status_id = b.registration_status_id",
                    "    INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL\n"
                    . "      AND COALESCE(b.status, 0) NOT IN (3, 4)\n"
                    . "    LEFT JOIN registration_statuses rs ON rs.booking_status_id = b.registration_status_id",
                    1,
                ],
                [
                    "        INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL\n"
                    . "        LEFT JOIN registration_statuses rs ON rs.booking_status_id = b.registration_status_id",
                    "        INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL\n"
                    . "          AND COALESCE(b.status, 0) NOT IN (3, 4)\n"
                    . "        LEFT JOIN registration_statuses rs ON rs.booking_status_id = b.registration_status_id",
                    1,
                ],
            ],

            'rpt_expected_breakfast_2' => [
                [
                    "    INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL\n"
                    . "    LEFT JOIN registration_statuses rs ON rs.booking_status_id = b.registration_status_id",
                    "    INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL\n"
                    . "      AND COALESCE(b.status, 0) NOT IN (3, 4)\n"
                    . "    LEFT JOIN registration_statuses rs ON rs.booking_status_id = b.registration_status_id",
                    1,
                ],
                [
                    "        INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL\n"
                    . "        LEFT JOIN registration_statuses rs ON rs.booking_status_id = b.registration_status_id",
                    "        INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL\n"
                    . "          AND COALESCE(b.status, 0) NOT IN (3, 4)\n"
                    . "        LEFT JOIN registration_statuses rs ON rs.booking_status_id = b.registration_status_id",
                    1,
                ],
            ],
        ];
    }

    public function patchInhouseGuestsMetadata(bool $rollback): void
    {
        $db = DB::connection($this->getConnection());
        $schema = $db->getSchemaBuilder();
        $now = now();
        $sourceIds = [];

        if ($schema->hasTable('report_data_sources')) {
            $sources = $db->table('report_data_sources')
                ->where('code', 'INHOUSE_GUESTS')
                ->orWhere('object_name', 'rpt_inhouse_guests')
                ->get(['id', 'parameter_schema', 'sample_parameters']);

            foreach ($sources as $source) {
                $sourceIds[] = (int) $source->id;
                $params = $this->decodeJsonArray($source->parameter_schema);
                $samples = $this->decodeJsonArray($source->sample_parameters);

                if ($rollback) {
                    $params = array_values(array_filter(
                        $params,
                        static fn ($p): bool => is_array($p) && ($p['name'] ?? '') !== 'p_actual'
                    ));
                    unset($samples['p_actual']);
                } else {
                    $hasActual = false;
                    foreach ($params as $p) {
                        if (is_array($p) && ($p['name'] ?? '') === 'p_actual') {
                            $hasActual = true;
                            break;
                        }
                    }
                    if (! $hasActual) {
                        $params[] = [
                            'name' => 'p_actual',
                            'mode' => 'IN',
                            'data_type' => 'tinyint',
                            'database_type' => 'tinyint',
                            'position' => count($params) + 1,
                            'required' => false,
                        ];
                    }
                    $samples['p_actual'] = 0;
                }

                $db->table('report_data_sources')->where('id', $source->id)->update([
                    'parameter_schema' => json_encode($params, JSON_UNESCAPED_UNICODE),
                    'sample_parameters' => json_encode($samples, JSON_UNESCAPED_UNICODE),
                    'updated_at' => $now,
                ]);
            }
        }

        if ($schema->hasTable('report_definitions')) {
            $defs = $db->table('report_definitions')
                ->where('code', 'INHOUSE_GUESTS')
                ->get(['id', 'parameter_ui_schema']);

            foreach ($defs as $def) {
                $ui = $this->decodeJsonArray($def->parameter_ui_schema);

                if ($rollback) {
                    $ui = array_values(array_filter(
                        $ui,
                        static fn ($item): bool => is_array($item) && ($item['name'] ?? '') !== 'p_actual'
                    ));
                } else {
                    $hasActual = false;
                    foreach ($ui as $item) {
                        if (is_array($item) && ($item['name'] ?? '') === 'p_actual') {
                            $hasActual = true;
                            break;
                        }
                    }
                    if (! $hasActual) {
                        $actualControl = [
                            'name' => 'p_actual',
                            'label' => 'Thực tế',
                            'control' => 'checkbox',
                            'default' => false,
                            'required' => false,
                            'options' => [],
                        ];
                        $inserted = [];
                        $placed = false;
                        foreach ($ui as $item) {
                            $inserted[] = $item;
                            if (! $placed && is_array($item) && ($item['name'] ?? '') === 'p_to_date') {
                                $inserted[] = $actualControl;
                                $placed = true;
                            }
                        }
                        if (! $placed) {
                            $inserted[] = $actualControl;
                        }
                        $ui = $inserted;
                    }
                }

                $db->table('report_definitions')->where('id', $def->id)->update([
                    'parameter_ui_schema' => json_encode($ui, JSON_UNESCAPED_UNICODE),
                    'updated_at' => $now,
                ]);
            }
        }

        if ($schema->hasTable('templates')) {
            $hasDsCol = $schema->hasColumn('templates', 'report_data_source_id');
            $tplQuery = $db->table('templates')
                ->where('report', 'INHOUSE_GUESTS_STANDARD');
            if ($hasDsCol && $sourceIds !== []) {
                $tplQuery->orWhereIn('report_data_source_id', $sourceIds);
            }
            $templates = $tplQuery->get(['id', 'parameter_defaults']);

            foreach ($templates as $tpl) {
                $defaults = $this->decodeJsonArray($tpl->parameter_defaults);
                if ($rollback) {
                    unset($defaults['p_actual']);
                } else {
                    $defaults['p_actual'] = 0;
                }

                $db->table('templates')->where('id', $tpl->id)->update([
                    'parameter_defaults' => json_encode($defaults, JSON_UNESCAPED_UNICODE),
                    'updated_at' => $now,
                ]);
            }
        }
    }

    /**
     * @return array<int|string, mixed>
     */
    private function decodeJsonArray(mixed $raw): array
    {
        if (is_array($raw)) {
            return $raw;
        }
        if (! is_string($raw) || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }
};
