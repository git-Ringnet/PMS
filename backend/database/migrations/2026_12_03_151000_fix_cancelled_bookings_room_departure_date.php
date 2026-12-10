<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const ORIGINAL = "DATE_FORMAT(br.departure_date, '%d/%m/%Y') AS RoomDepartureDate";

    // Match SP2100.ArrivalDate + NumOfDays, including zero-night reservations.
    private const CORRECTED = <<<'SQL'
DATE_FORMAT(COALESCE(
                DATE_ADD(br.arrival_date, INTERVAL br.NumOfDays DAY),
                br.CheckoutDate,
                br.departure_date
            ), '%d/%m/%Y') AS RoomDepartureDate
SQL;

    public function up(): void
    {
        $this->replaceProjection(self::ORIGINAL, self::CORRECTED);
    }

    public function down(): void
    {
        $this->replaceProjection(self::CORRECTED, self::ORIGINAL);
    }

    private function replaceProjection(string $oldProjection, string $newProjection): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql') {
            return;
        }

        $definition = $db->selectOne('SHOW CREATE PROCEDURE `rpt_cancelled_bookings`', [], false);
        $procedure = (string) ($definition->{'Create Procedure'} ?? '');
        if (substr_count($procedure, $newProjection) === 1 && ! str_contains($procedure, $oldProjection)) {
            return;
        }
        if (substr_count($procedure, $oldProjection) !== 1 || str_contains($procedure, $newProjection)) {
            throw new RuntimeException('Unexpected RoomDepartureDate projection in rpt_cancelled_bookings.');
        }

        $updated = str_replace($oldProjection, $newProjection, $procedure);
        $session = $db->selectOne('SELECT @@SESSION.sql_mode AS sql_mode', [], false);
        $db->statement('SET SESSION sql_mode = ?', [$definition->sql_mode]);

        try {
            $db->unprepared('DROP PROCEDURE `rpt_cancelled_bookings`');
            try {
                $db->unprepared($updated);
            } catch (Throwable $exception) {
                $db->unprepared($procedure);

                throw $exception;
            }
        } finally {
            $db->statement('SET SESSION sql_mode = ?', [$session->sql_mode]);
        }
    }
};
