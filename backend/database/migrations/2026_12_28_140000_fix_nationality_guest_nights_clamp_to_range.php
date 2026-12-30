<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Fix Task 654 (rpt_nationality_statistics_with_details):
 * In luotguest mode (v_by_day = 0), guest_nights used full DATEDIFF(departure_date, arrival_date),
 * counting nights outside [v_from, v_to] (caught on real HKT1 backup: 381 vs 361 = 20-night diff!).
 * Clamp luotguest guest_nights to [v_from, v_to] so both modes match exactly.
 */
return new class extends Migration
{
    private const PROC = 'rpt_nationality_statistics_with_details';

    private const OLD_EXPR = "               CASE\n                   WHEN v_by_day = 1 THEN CASE WHEN s.day_use = 1 AND s.arrival_date = s.departure_date THEN 0 ELSE 1 END\n                   ELSE GREATEST(0, DATEDIFF(s.departure_date, s.arrival_date))\n               END AS guest_nights";

    private const NEW_EXPR = "               CASE\n                   WHEN v_by_day = 1 THEN CASE WHEN s.day_use = 1 AND s.arrival_date = s.departure_date THEN 0 ELSE 1 END\n                   ELSE GREATEST(0, DATEDIFF(LEAST(s.departure_date, DATE_ADD(v_to, INTERVAL 1 DAY)), GREATEST(s.arrival_date, v_from)))\n               END AS guest_nights";

    public function up(): void
    {
        $this->apply(false);
    }

    public function down(): void
    {
        $this->apply(true);
    }

    private function apply(bool $rollback): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        $exists = DB::selectOne(
            "SELECT COUNT(*) AS c FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE() AND ROUTINE_TYPE = 'PROCEDURE' AND ROUTINE_NAME = ?",
            [self::PROC]
        );
        if ((int) ($exists->c ?? 0) === 0) {
            return;
        }

        $row = DB::selectOne('SHOW CREATE PROCEDURE `' . self::PROC . '`');
        $sql = (string) ($row->{'Create Procedure'} ?? '');
        if ($sql === '') {
            return;
        }

        $from = $rollback ? self::NEW_EXPR : self::OLD_EXPR;
        $to = $rollback ? self::OLD_EXPR : self::NEW_EXPR;
        if (! str_contains($sql, $from)) {
            return;
        }

        $updated = str_replace($from, $to, $sql);
        $updated = preg_replace('/^CREATE\s+DEFINER=`[^`]+`@`[^`]+`\s+PROCEDURE\s+/i', 'CREATE PROCEDURE ', $updated) ?? $updated;
        DB::unprepared('DROP PROCEDURE IF EXISTS `' . self::PROC . '`');
        DB::unprepared($updated);
    }
};
