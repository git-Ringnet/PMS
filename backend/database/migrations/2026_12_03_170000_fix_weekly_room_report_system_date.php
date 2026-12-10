<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const INVALID_FALLBACK = '(SELECT DATE(system_date) FROM hotel_settings ORDER BY id LIMIT 1),';

    private const FIXED_FALLBACK = '/* pms: weekly-room-system-date uses system_date_rolls below */';

    public function up(): void
    {
        $this->replaceFallback(self::INVALID_FALLBACK, self::FIXED_FALLBACK);
    }

    public function down(): void
    {
        $this->replaceFallback(self::FIXED_FALLBACK, self::INVALID_FALLBACK);
    }

    private function replaceFallback(string $before, string $after): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql') {
            return;
        }

        $definition = $db->selectOne('SHOW CREATE PROCEDURE `rpt_weekly_room_report`', [], false);
        $sql = (string) ($definition->{'Create Procedure'} ?? '');
        if (substr_count($sql, $after) === 1 && ! str_contains($sql, $before)) {
            return;
        }
        if (substr_count($sql, $before) !== 1 || str_contains($sql, $after)) {
            throw new RuntimeException('Unexpected system-date fallback in rpt_weekly_room_report.');
        }

        $sessionMode = $db->selectOne('SELECT @@SESSION.sql_mode AS sql_mode', [], false)->sql_mode;
        $db->statement('SET SESSION sql_mode = ?', [$definition->sql_mode]);

        try {
            $db->unprepared('DROP PROCEDURE `rpt_weekly_room_report`');
            try {
                $db->unprepared(str_replace($before, $after, $sql));
            } catch (Throwable $exception) {
                $db->unprepared($sql);

                throw $exception;
            }
        } finally {
            $db->statement('SET SESSION sql_mode = ?', [$sessionMode]);
        }
    }
};
