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

    private function replaceProcedure(bool $excludePlaceholder): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        $source = file_get_contents(database_path('migrations/2026_09_09_150000_create_transportation_report.php'));
        if (! preg_match("/DB::unprepared\(<<<'SQL'\s*(CREATE PROCEDURE rpt_transportation\([\s\S]*?)\s*SQL\);/", $source, $matches)) {
            throw new RuntimeException('Cannot load the original transportation report procedure.');
        }

        $sql = $matches[1];
        $needle = 'WHERE transport.transport_date BETWEEN p_from_date AND p_to_date';
        if (substr_count($sql, $needle) !== 1) {
            throw new RuntimeException('Unexpected transportation report procedure structure.');
        }

        if ($excludePlaceholder) {
            // Matches the untouched row created by CreateRegistrationPage.addShuttleRow().
            $sql = str_replace($needle, $needle . "\n      AND NOT (\n          COALESCE(transport.vehicle, '') = '7 Seater car'\n          AND COALESCE(transport.transport_time, '') = '12:00'\n          AND COALESCE(transport.rate, 0) = 0\n          AND TRIM(COALESCE(transport.code_number, '')) = ''\n          AND TRIM(COALESCE(transport.pickup_dropoff, '')) = ''\n          AND TRIM(COALESCE(transport.note, '')) = ''\n      )", $sql);
        }

        DB::unprepared('DROP PROCEDURE IF EXISTS rpt_transportation');
        DB::unprepared($sql);
    }
};
