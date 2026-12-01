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

    private function replaceProcedure(bool $applyFix): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql') {
            return;
        }

        $base = require database_path('migrations/2026_09_22_100000_create_revenue_reports_150_151_158.php');
        $sql = $base->revenueByDepartureDateProcedure($base->schemaCapabilities($db));

        if ($applyFix) {
            $replacements = [
                'CAST(filtered_items.booking_id AS CHAR) AS CodeBooking' => 'CAST(MIN(filtered_items.booking_id) AS CHAR) AS CodeBooking',
                "CASE WHEN COALESCE(p_group_by_booking, 0) = 1 THEN '' ELSE room_number END AS RoomNumber" => "CASE WHEN COALESCE(p_group_by_booking, 0) = 1 THEN '' ELSE MIN(room_number) END AS RoomNumber",
                'company_name AS Company' => 'MIN(company_name) AS Company',
                'guest_name AS GuestName' => 'MIN(guest_name) AS GuestName',
                "DATE_FORMAT(arrival_date, '%d/%m/%Y') AS Arrival" => "DATE_FORMAT(MIN(arrival_date), '%d/%m/%Y') AS Arrival",
                "DATE_FORMAT(departure_date, '%d/%m/%Y') AS Departure" => "DATE_FORMAT(MIN(departure_date), '%d/%m/%Y') AS Departure",
                "COALESCE(pmb.payment_method, '') AS PaymentMethod" => "COALESCE(MIN(pmb.payment_method), '') AS PaymentMethod",
            ];

            foreach ($replacements as $before => $after) {
                if (substr_count($sql, $before) !== 1) {
                    throw new RuntimeException('Unexpected revenue-by-departure procedure structure: '.$before);
                }
                $sql = str_replace($before, $after, $sql);
            }
        }

        $db->unprepared('DROP PROCEDURE IF EXISTS rpt_revenue_by_departure_date');
        $db->unprepared($sql);
    }
};
