<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->apply(true);
    }

    public function down(): void
    {
        $this->apply(false);
    }

    private function apply(bool $forward): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql' || ! $db->getSchemaBuilder()->hasTable('bookings')) {
            return;
        }

        $ddl = $db->selectOne('SHOW CREATE PROCEDURE rpt_accommodation_report_dk13')->{'Create Procedure'};
        $sql = str_replace("\r\n", "\n", (string) $ddl);
        if (! preg_match('/^CREATE (?:DEFINER=.*? )?PROCEDURE \x60?rpt_accommodation_report_dk13\x60?\s*\(/i', $sql)
            || ! str_contains($sql, 'READS SQL DATA') || preg_match('/\bCALL\s+/i', $sql)) {
            throw new RuntimeException('Unexpected DK13 definition');
        }

        $new = $this->transform($sql, $forward);
        if ($new === $sql) {
            return;
        }
        $db->unprepared('DROP PROCEDURE rpt_accommodation_report_dk13');
        try {
            $db->unprepared($new);
        } catch (Throwable $e) {
            $db->unprepared($sql);
            throw $e;
        }
    }

    // vw_033.MoveRoom = 0 survives when any successor has the same arrival
    // date. Collapse successors before checking both adult and child stays.
    public function transform(string $sql, bool $forward): string
    {
        $legacy = <<<'SQL'
AND NOT EXISTS (
              SELECT 1 FROM booking_rooms cp
              WHERE cp.move_room = br.id
                AND cp.deleted_at IS NULL
                AND DATE(cp.arrival_date) <> DATE(br.arrival_date)
          )
SQL;
        $fixed = <<<'SQL'
AND NOT EXISTS (
              SELECT 1 FROM dk13_moved m WHERE m.source_room = br.id
          )
SQL;
        $cte = <<<'SQL'
WITH dk13_moved AS (
        SELECT cp.move_room AS source_room
        FROM booking_rooms cp
        INNER JOIN booking_rooms src ON src.id = cp.move_room
        WHERE cp.deleted_at IS NULL AND cp.move_room IS NOT NULL
        GROUP BY cp.move_room
        HAVING MAX(CASE WHEN DATE(cp.arrival_date) = DATE(src.arrival_date) THEN 1 ELSE 0 END) = 0
    ),
    base_guests AS (
SQL;
        $original = ['WITH base_guests AS (', $legacy];
        $updated = [$cte, $fixed];
        [$from, $to] = $forward ? [$original, $updated] : [$updated, $original];
        if (substr_count($sql, $to[0]) === 1 && substr_count($sql, $to[1]) === 2) {
            return $sql;
        }
        if (substr_count($sql, $from[0]) !== 1 || substr_count($sql, $from[1]) !== 2) {
            throw new RuntimeException('Unexpected DK13 guest or child move filter');
        }

        return str_replace($from, $to, $sql);
    }
};
