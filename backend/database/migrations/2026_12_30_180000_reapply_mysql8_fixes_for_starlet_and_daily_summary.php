<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Re-apply two MySQL 8 compatibility fixes that were overwritten by same-timestamp
 * wave1/wave2 migrations (2026_12_24_100000_fix_wave1 / 2026_12_24_110000_fix_wave2):
 *  - rpt_starlet_room_forecast: split tmp_st_occ_pax so occ_combined (wrapping
 *    tmp_st_posted / tmp_st_future) is not opened twice in the same query
 *    (MySQL 8 ERROR 1137: Can't reopen table).
 *  - rpt_daily_summary: replace CAST(NULLIF(TRIM(value), '') AS TIME) with
 *    CAST(CASE WHEN TRIM(value) <> '' THEN TRIM(value) END AS TIME)
 *    for FrmOOO_DefineLockByTime (MySQL 8 warning/error 1292).
 *
 * Self-contained (strips DEFINER= so it works on MySQL 8 without SUPER/SET_USER_ID),
 * idempotent, and fully reversible. Business numbers are unchanged.
 */
return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection();
        if (! in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $this->applyPatches($db, false);
    }

    public function down(): void
    {
        $db = DB::connection();
        if (! in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $this->applyPatches($db, true);
    }

    private function applyPatches($db, bool $rollback): void
    {
        $sessionMode = (string) ($db->selectOne('SELECT @@SESSION.sql_mode AS sql_mode', [], false)->sql_mode ?? '');
        $compiled = [];

        foreach ($this->patches() as $name => $pairs) {
            $row = $db->selectOne("SHOW CREATE PROCEDURE `{$name}`", [], false);
            if (! $row) {
                throw new RuntimeException("Missing procedure {$name}.");
            }

            $sqlMode = (string) ($row->sql_mode ?? '');
            $original = str_replace("\r\n", "\n", (string) ($row->{'Create Procedure'} ?? ''));
            $normalized = (string) preg_replace('/^CREATE\s+(?:DEFINER=\S+\s+)?PROCEDURE/', 'CREATE PROCEDURE', $original);
            $updated = $normalized;
            $ordered = $rollback ? array_reverse($pairs) : $pairs;

            foreach ($ordered as [$from, $to]) {
                $from = str_replace("\r\n", "\n", $from);
                $to = str_replace("\r\n", "\n", $to);
                $search = $rollback ? $to : $from;
                $replace = $rollback ? $from : $to;

                if (! $rollback && substr_count($updated, $to) === 1) {
                    continue;
                }
                if ($rollback && ! str_contains($updated, $to) && substr_count($updated, $from) === 1) {
                    continue;
                }
                if (substr_count($updated, $search) !== 1) {
                    throw new RuntimeException("Unexpected SQL in {$name}. No report procedures have been changed.");
                }
                $updated = str_replace($search, $replace, $updated);
            }

            if ($updated !== $normalized) {
                $compiled[$name] = [$sqlMode, $original, $updated];
            }
        }

        $applied = [];
        try {
            foreach ($compiled as $name => [$sqlMode, $original, $updated]) {
                if ($sqlMode !== '') {
                    $db->statement('SET SESSION sql_mode = ?', [$sqlMode]);
                }
                $db->unprepared("DROP PROCEDURE IF EXISTS `{$name}`");
                $db->unprepared($updated);
                $applied[$name] = [$sqlMode, $original];
            }
        } catch (Throwable $exception) {
            foreach (array_reverse($applied, true) as $name => [$sqlMode, $original]) {
                if ($sqlMode !== '') {
                    $db->statement('SET SESSION sql_mode = ?', [$sqlMode]);
                }
                $db->unprepared("DROP PROCEDURE IF EXISTS `{$name}`");
                $db->unprepared($original);
            }
            throw $exception;
        } finally {
            $db->statement('SET SESSION sql_mode = ?', [$sessionMode]);
        }
    }

    private function patches(): array
    {
        return [
            'rpt_starlet_room_forecast' => [
                [
                    '    WITH occ_combined AS (',
                    <<<'SQL'
    DROP TEMPORARY TABLE IF EXISTS tmp_st_occ_pax;
    CREATE TEMPORARY TABLE tmp_st_occ_pax (
        dt DATE NOT NULL,
        rental_room_id VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
        is_avail TINYINT NOT NULL DEFAULT 1,
        KEY (rental_room_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    INSERT INTO tmp_st_occ_pax (dt, rental_room_id, is_avail)
    SELECT dt, rental_room_id, is_avail FROM tmp_st_posted
    UNION ALL
    SELECT dt, rental_room_id, is_avail FROM tmp_st_future;

    WITH occ_combined AS (
SQL,
                ],
                [
                    '        FROM occ_combined occ',
                    '        FROM tmp_st_occ_pax occ',
                ],
                [
                    "    DROP TEMPORARY TABLE IF EXISTS tmp_st_cancel;\nEND",
                    "    DROP TEMPORARY TABLE IF EXISTS tmp_st_cancel;\n    DROP TEMPORARY TABLE IF EXISTS tmp_st_occ_pax;\nEND",
                ],
            ],
            'rpt_daily_summary' => [
                [
                    "CAST(NULLIF(TRIM(value), '') AS TIME)",
                    "CAST(CASE WHEN TRIM(value) <> '' THEN TRIM(value) END AS TIME)",
                ],
            ],
        ];
    }
};
