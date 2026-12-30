<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Phương án A: Align rpt_company_occupancy (and regenerated rpt_company_occupancy_items)
 * with rpt_company_occupancy_detail, rpt_starlet_room_forecast, rpt_room_forecast, and
 * rpt_room_type_statistics on live hotel_configs.AverageRoomRateIncludedOthersRoomRevenue:
 *  - Keep snapshot room_available (tmp_company_occ_calendar.room_available) for past dates
 *    so %OCC and RevPAR denominators remain locked after night audit.
 *  - Keep live service_bills / room_night_bills revenue reads (from 2026_12_28_112330 / c2c60b29)
 *    so past bill adjustments are always reflected immediately.
 *  - Use live v_avg_include_other (instead of snapshot cal.avg_include_other) in the live branch
 *    for TotalByDate and AvgIncludeOther so CO === COD === SALESPERSON under both cfg=0 and cfg=1.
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

        $pairs = $this->pairs();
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

        if ($updated === $normalized) {
            return;
        }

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

    private function pairs(): array
    {
        return [
            [
                '                   x.room_revenue - CASE WHEN COALESCE(p_include_breakfast, 1) = 0 THEN x.breakfast ELSE 0 END + CASE WHEN COALESCE(cal.avg_include_other, 0) = 1 THEN x.extra_bed + x.extra_rollaway ELSE 0 END,',
                '                   x.room_revenue - CASE WHEN COALESCE(p_include_breakfast, 1) = 0 THEN x.breakfast ELSE 0 END + CASE WHEN COALESCE(v_avg_include_other, 0) = 1 THEN x.extra_bed + x.extra_rollaway ELSE 0 END, /* live_avg_opt_a */',
            ],
            [
                '                   x.original, cal.room_available, cal.avg_include_other, CASE WHEN x.room_night > 0 THEN x.room_child_guests ELSE 0 END, x.child_night',
                '                   x.original, cal.room_available, v_avg_include_other, CASE WHEN x.room_night > 0 THEN x.room_child_guests ELSE 0 END, x.child_night /* live_avg_flag_opt_a */',
            ],
        ];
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
