<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Sync past-date room_available in rpt_company_occupancy (and regenerated
 * rpt_company_occupancy_items) with rpt_room_forecast (SP7003/SP7005 snapshots):
 *
 * When a past date already has a night_audit_company_occupancy_daily_snapshots row
 * created by an older snapshot run (e.g. HKT1 2026-09-05: co.room_available=180 vs
 * rf.room_available=175 / rt.room_available=175), tmp_company_occ_calendar disagreed
 * with rpt_room_forecast / rpt_daily_summary / rpt_weekly_room_report by the OOO count.
 *
 * For non-area-filtered queries (COALESCE(p_area, '') IN ('', '0')), prefer
 * night_audit_room_sales_forecast_snapshots.room_available (fallback sum of
 * night_audit_room_type_snapshots.room_available, then d.room_available), matching
 * rpt_room_forecast.
 */
return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection();
        if (! in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $this->applyPatch($db, false);
        $this->regenerateCompanyOccupancyItems($db);
    }

    public function down(): void
    {
        $db = DB::connection();
        if (! in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $this->applyPatch($db, true);
        $this->regenerateCompanyOccupancyItems($db);
    }

    private function applyPatch($db, bool $rollback): void
    {
        $name = 'rpt_company_occupancy';
        $row = $db->selectOne("SHOW CREATE PROCEDURE `{$name}`", [], false);
        if (! $row) {
            throw new RuntimeException("Missing procedure {$name}.");
        }

        $sessionMode = (string) ($db->selectOne('SELECT @@SESSION.sql_mode AS sql_mode', [], false)->sql_mode ?? '');
        $sqlMode = (string) ($row->sql_mode ?? '');
        $original = str_replace("\r\n", "\n", (string) ($row->{'Create Procedure'} ?? ''));
        $normalized = (string) preg_replace('/^CREATE\s+(?:DEFINER=\S+\s+)?PROCEDURE/', 'CREATE PROCEDURE', $original);
        $updated = $normalized;

        [$from, $to] = $this->pair();
        $from = str_replace("\r\n", "\n", $from);
        $to = str_replace("\r\n", "\n", $to);
        $search = $rollback ? $to : $from;
        $replace = $rollback ? $from : $to;

        if (! $rollback && substr_count($updated, $to) === 1) {
            return;
        }
        if ($rollback && ! str_contains($updated, $to) && substr_count($updated, $from) === 1) {
            return;
        }
        if (substr_count($updated, $search) !== 1) {
            throw new RuntimeException("Unexpected SQL in {$name}. No report procedures have been changed.");
        }

        $updated = str_replace($search, $replace, $updated);

        try {
            if ($sqlMode !== '') {
                $db->statement('SET SESSION sql_mode = ?', [$sqlMode]);
            }
            $db->unprepared("DROP PROCEDURE IF EXISTS `{$name}`");
            $db->unprepared($updated);
        } finally {
            $db->statement('SET SESSION sql_mode = ?', [$sessionMode]);
        }
    }

    private function pair(): array
    {
        $old = <<<'SQL'
        IF v_has_snap > 0 THEN
            INSERT INTO tmp_company_occ_calendar (activity_date, room_available, avg_include_other, has_snapshot)
            SELECT v_date, d.room_available, d.average_room_rate_include_other_revenue, 1
              FROM night_audit_company_occupancy_daily_snapshots d
             WHERE d.snapshot_date = v_date
             LIMIT 1;
SQL;

        $new = <<<'SQL'
        IF v_has_snap > 0 THEN
            INSERT INTO tmp_company_occ_calendar (activity_date, room_available, avg_include_other, has_snapshot)
            SELECT v_date,
                   CASE
                       WHEN COALESCE(p_area, '') IN ('', '0') THEN COALESCE(
                           (SELECT s7003.room_available
                              FROM night_audit_room_sales_forecast_snapshots s7003
                             WHERE s7003.snapshot_date = v_date
                               AND s7003.room_available > 0
                             ORDER BY s7003.id DESC
                             LIMIT 1),
                           (SELECT SUM(s7005.room_available)
                              FROM night_audit_room_type_snapshots s7005
                             WHERE s7005.snapshot_date = v_date
                            HAVING SUM(s7005.room_available) > 0),
                           d.room_available
                       )
                       ELSE d.room_available
                   END,
                   d.average_room_rate_include_other_revenue,
                   1 /* sync_snap_avail_with_rf */
              FROM night_audit_company_occupancy_daily_snapshots d
             WHERE d.snapshot_date = v_date
             LIMIT 1;
SQL;

        return [$old, $new];
    }

    private function regenerateCompanyOccupancyItems($db): void
    {
        $source = $db->selectOne('SHOW CREATE PROCEDURE `rpt_company_occupancy`', [], false);
        if (! $source) {
            throw new RuntimeException('Missing rpt_company_occupancy procedure.');
        }

        $sqlMode = (string) ($source->sql_mode ?? '');
        $definition = str_replace("\r\n", "\n", (string) ($source->{'Create Procedure'} ?? ''));
        $definition = (string) preg_replace('/^CREATE\s+(?:DEFINER=\S+\s+)?PROCEDURE/', 'CREATE PROCEDURE', $definition);
        $definition = str_replace('PROCEDURE `rpt_company_occupancy`(', 'PROCEDURE `rpt_company_occupancy_items`(', $definition);
        $end = "\n    DROP TEMPORARY TABLE IF EXISTS tmp_company_occ_days;\n    CREATE TEMPORARY TABLE tmp_company_occ_days AS";

        if (substr_count($definition, 'PROCEDURE `rpt_company_occupancy_items`(') !== 1
            || substr_count($definition, $end) !== 1
            || ! str_contains($definition, 'INSERT INTO tmp_company_occ_items')) {
            throw new RuntimeException('Unexpected SQL structure in rpt_company_occupancy while regenerating rpt_company_occupancy_items.');
        }

        $itemsSql = substr($definition, 0, strpos($definition, $end))."\nEND";
        $sessionMode = (string) ($db->selectOne('SELECT @@SESSION.sql_mode AS sql_mode', [], false)->sql_mode ?? '');

        try {
            if ($sqlMode !== '') {
                $db->statement('SET SESSION sql_mode = ?', [$sqlMode]);
            }
            $db->unprepared('DROP PROCEDURE IF EXISTS `rpt_company_occupancy_items`');
            $db->unprepared($itemsSql);
        } finally {
            $db->statement('SET SESSION sql_mode = ?', [$sessionMode]);
        }
    }
};
