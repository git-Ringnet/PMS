<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->install(true);
    }

    public function down(): void
    {
        $this->install(false);
    }

    private function install(bool $repair): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql') {
            return;
        }

        $base = require database_path('migrations/2026_09_18_140000_create_room_rate_statistics_report.php');
        $sql = $base->procedureSql();
        if ($repair) {
            $old = "DATE_FORMAT(r.ArrivalDate, '%d-%m-%Y') AS ArrivalDate,\n        DATE_FORMAT(r.DepartureDate, '%d-%m-%Y') AS DepartureDate";
            $new = "DATE_FORMAT(r.ArrivalDate, '%d/%m/%Y') AS ArrivalDate,\n        DATE_FORMAT(r.DepartureDate, '%d/%m/%Y') AS DepartureDate";
            if (substr_count($sql, $old) !== 1) {
                throw new RuntimeException('Unexpected room rate statistics SQL baseline.');
            }
            $sql = str_replace($old, $new, $sql);
        }

        $db->unprepared('DROP PROCEDURE IF EXISTS `rpt_room_rate_statistics`');
        $db->unprepared($sql);
    }
};
