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

        $base = require database_path('migrations/2026_09_22_170000_create_revenue_reports_154_159_160_166_167_168.php');
        $sql = (new ReflectionClass($base))->getMethod('depositsSummaryProcedure')->invoke($base);
        if ($repair) {
            $replacements = [
                "SELECT COALESCE(MAX(CASE WHEN LOWER(name) IN ('prefix_booking_id', 'prefixbookingid') THEN value END), '')\n      INTO v_prefix FROM hotel_configs;"
                    => "SELECT COALESCE(prefix_booking_id, '') INTO v_prefix FROM hotel_settings ORDER BY id LIMIT 1;",
                "THEN PaymentDate END DESC,\n        PaymentDate ASC, MaDatCoc ASC;"
                    => "THEN COALESCE(s.payment_date, si.payment_date, si.invoice_date, p.date) END DESC,\n        COALESCE(s.payment_date, si.payment_date, si.invoice_date, p.date) ASC, p.id ASC;",
            ];
            foreach ($replacements as $old => $new) {
                if (substr_count($sql, $old) !== 1) {
                    throw new RuntimeException('Unexpected deposits summary SQL baseline.');
                }
                $sql = str_replace($old, $new, $sql);
            }
        }

        $db->unprepared('DROP PROCEDURE IF EXISTS `rpt_deposits_summary`');
        $db->unprepared($sql);
    }
};
