<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->patch(false);
    }

    public function down(): void
    {
        $this->patch(true);
    }

    private function patch(bool $reverse): void
    {
        $db = DB::connection($this->getConnection());
        if (! in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }
        if (! $db->selectOne("SELECT 1 FROM information_schema.routines WHERE routine_schema = DATABASE()
            AND routine_type = 'PROCEDURE' AND routine_name = 'rpt_starlet_room_forecast'")) {
            return;
        }

        $current = $db->selectOne('SHOW CREATE PROCEDURE rpt_starlet_room_forecast');
        $original = $current->{'Create Procedure'} ?? '';
        $sql = str_replace("\r\n", "\n", $original);

        // sp_283 counts posted RM in the configured Revenue list even when IsRoomNight = 0.
        // Collect that part in the revenue aggregate only, so it never adds nights, guests or breakfast.
        $edits = [
            ['rev_all DECIMAL(18, 2) NOT NULL DEFAULT 0.00',
                "rev_all DECIMAL(18, 2) NOT NULL DEFAULT 0.00,\n        rm_non_night DECIMAL(18, 2) NOT NULL DEFAULT 0.00"],
            ['INSERT INTO tmp_st_posted_rev (dt, rev_all)',
                'INSERT INTO tmp_st_posted_rev (dt, rev_all, rm_non_night)'],
            ['SUM(COALESCE(sb.Amount, 0)) AS rev_all', <<<'SQL'
SUM(COALESCE(sb.Amount, 0)) AS rev_all,
        SUM(CASE
            WHEN sb.ServiceId = 'RM' AND rnb.is_room_night = 0
              AND COALESCE(br.is_day_use, 0) = 0
              AND DATE(COALESCE(rnb.date, sb.Date)) < v_system_date
            THEN COALESCE(sb.Amount, 0) ELSE 0
        END) AS rm_non_night
SQL],
            ['GREATEST(COALESCE(o.rm_only_rev, 0) - IF(v_inc_bf',
                'GREATEST(COALESCE(o.rm_only_rev, 0) + COALESCE(pr.rm_non_night, 0) - IF(v_inc_bf'],
        ];

        $changes = 0;
        foreach ($edits as [$from, $to]) {
            if ($reverse) {
                [$from, $to] = [$to, $from];
            }
            if (str_contains($sql, $to) && (! str_contains($sql, $from) || str_contains($to, $from))) {
                continue;
            }
            if (substr_count($sql, $from) !== 1) {
                throw new RuntimeException('Unrecognized Starlet source. Original procedure preserved.');
            }
            $sql = str_replace($from, $to, $sql);
            $changes++;
        }
        if (! $changes) {
            return;
        }
        if ($changes !== count($edits)) {
            throw new RuntimeException('Partially patched Starlet source. Original procedure preserved.');
        }

        $db->unprepared('DROP PROCEDURE rpt_starlet_room_forecast');
        try {
            $db->unprepared($sql);
        } catch (Throwable $exception) {
            $db->unprepared($original);
            throw $exception;
        }
    }
};
