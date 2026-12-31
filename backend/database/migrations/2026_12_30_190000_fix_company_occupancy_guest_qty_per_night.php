<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Align GuestQty ("SL Khách") and ChildQty with per-night room_night_bills guest counts
 * in rpt_company_occupancy (and regenerated rpt_company_occupancy_items):
 *
 * Previously, in the live bill branch of tmp_co_live:
 *   - guest_night used y.guests       = COALESCE(rnb.adult, br.adults, 0)
 *   - room_guests used y.room_guests  = COALESCE(br.adults, 0) (mutable current room state)
 *   - child_night used y.child_guests = COALESCE(rnb.child, br.children_qty, 0) + COALESCE(br.babies, 0)
 *   - room_child_guests used y.room_child_guests = COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0)
 *
 * When a guest checked in mid-stay or checked out early (e.g., GAL1 / G0000001 room 101:
 * rnb.adult=2 on 2026-09-03 vs current br.adults=3 after 3rd guest arrived 2026-09-05),
 * COMPANY_OCCUPANCY showed GuestQty=15 while GuestNight and COMPANY_OCCUPANCY_DETAIL showed 14.
 *
 * Only room-night rows (y.is_night = 1) contribute to room_guests/room_child_guests so that
 * non-RM service bills (DO/MB/LA/EB/FB, which have NULL rnb.adult) cannot contaminate MAX(room_guests)
 * by falling back to mutable br.adults.
 */
return new class extends Migration
{
    private function pairs(): array
    {
        return [
            [
                '                   y.is_night, y.is_night * y.guests, y.room_guests, y.is_night * y.child_guests, y.room_child_guests,',
                '                   y.is_night, y.is_night * y.guests, CASE WHEN y.is_night = 1 THEN y.guests ELSE 0 END, y.is_night * y.child_guests, CASE WHEN y.is_night = 1 THEN y.child_guests ELSE 0 END, /* co_guest_qty_rnb */',
            ],
            [
                '                   e.rn_part, e.rn_part * e.guests, e.room_guests, e.rn_part * e.child_guests, e.room_child_guests,',
                '                   e.rn_part, e.rn_part * e.guests, CASE WHEN e.rn_part = 1 THEN e.room_guests ELSE 0 END, e.rn_part * e.child_guests, CASE WHEN e.rn_part = 1 THEN e.room_child_guests ELSE 0 END, /* co_guest_qty_rn_part */',
            ],
        ];
    }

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
            if (! $rollback && substr_count($updated, $to) === 1) {
                continue;
            }
            if ($rollback && ! str_contains($updated, $to) && substr_count($updated, $from) === 1) {
                continue;
            }

            $search = $rollback ? $to : $from;
            $replace = $rollback ? $from : $to;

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
