<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $connection = DB::connection();
        if ($connection->getDriverName() !== 'mysql') {
            return;
        }

        $source = require database_path('migrations/2026_11_23_140000_harmonize_company_occupancy_runtime_procedures.php');
        $sql = (new ReflectionMethod($source, 'detailProcedure'))->invoke($source);
        $changes = [
            'DECLARE v_system_date DATE DEFAULT CURRENT_DATE();' => 'DECLARE v_system_date DATE DEFAULT NULL;',
            'MAX(DATEDIFF(s.departure_date, s.arrival_date)), MAX(s.room_qty),' => 'MAX(GREATEST(0, DATEDIFF(LEAST(s.departure_date, DATE_ADD(v_to, INTERVAL 1 DAY)), GREATEST(s.arrival_date, v_from)))), MAX(s.room_qty),',
            'DATEDIFF(b.departure_date, b.arrival_date), COUNT(DISTINCT br.id),' => 'MAX(GREATEST(0, DATEDIFF(LEAST(COALESCE(br.CheckoutDate, br.departure_date), DATE_ADD(v_to, INTERVAL 1 DAY)), GREATEST(br.arrival_date, v_from)))), COUNT(DISTINCT br.id),',
        ];
        foreach ($changes as $before => $after) {
            if (substr_count($sql, $before) !== 1) {
                throw new RuntimeException("Không xác định được phần SQL sp_078: {$before}");
            }
            $sql = str_replace($before, $after, $sql);
        }

        $connection->unprepared('DROP PROCEDURE IF EXISTS `rpt_company_occupancy_detail`');
        $connection->unprepared($sql);
    }

    public function down(): void
    {
        // Không hoàn nguyên số đêm đã đối chiếu với sp_078.
    }
};
