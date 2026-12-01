<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->replaceProcedure(true);
    }

    public function down(): void
    {
        $this->replaceProcedure(false);
    }

    private function replaceProcedure(bool $excludeRestored): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        // The original migration is immutable and provides the complete report contract.
        $source = file_get_contents(database_path('migrations/2026_08_28_190000_create_cancelled_bookings_report.php'));
        if (! preg_match("/DB::unprepared\(<<<'SQL'\s*(CREATE PROCEDURE rpt_cancelled_bookings\([\s\S]*?)\s*SQL\);/", $source, $matches)) {
            throw new RuntimeException('Cannot load the original cancellation report procedure.');
        }

        $sql = $matches[1];
        $needle = "WHERE l.cancel_type = 'booking'";
        if (substr_count($sql, $needle) !== 2) {
            throw new RuntimeException('Unexpected cancellation report procedure structure.');
        }

        if ($excludeRestored) {
            $sql = str_replace($needle, $needle . "\n          AND b.status = 3\n          AND l.id = (\n              SELECT MAX(active_log.id)\n              FROM booking_cancel_logs AS active_log\n              WHERE active_log.booking_id = b.id\n                AND active_log.cancel_type = 'booking'\n          )", $sql);
        }

        DB::unprepared('DROP PROCEDURE IF EXISTS rpt_cancelled_bookings');
        DB::unprepared($sql);
    }
};
