<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const SOURCE_MIGRATION = '2026_11_23_140000_harmonize_company_occupancy_runtime_procedures.php';
    private const OLD_DECLARATION = 'DECLARE v_system_date DATE DEFAULT CURRENT_DATE();';
    private const NEW_DECLARATION = 'DECLARE v_system_date DATE DEFAULT NULL;';

    public function up(): void
    {
        $connection = DB::connection(DB::getDefaultConnection());
        if ($connection->getDriverName() !== 'mysql') {
            return;
        }

        $source = require database_path('migrations/'.self::SOURCE_MIGRATION);
        foreach ([
            'rpt_company_occupancy' => 'summaryProcedure',
            'rpt_company_occupancy_detail' => 'detailProcedure',
        ] as $procedure => $sourceMethod) {
            $method = new \ReflectionMethod($source, $sourceMethod);
            $sql = $method->invoke($source);
            if (! is_string($sql) || substr_count($sql, self::OLD_DECLARATION) !== 1) {
                throw new \RuntimeException("Không xác định được ngày nghiệp vụ trong {$procedure}.");
            }

            $sql = str_replace(self::OLD_DECLARATION, self::NEW_DECLARATION, $sql);
            $connection->unprepared('DROP PROCEDURE IF EXISTS `'.$procedure.'`');
            $connection->unprepared($sql);
        }
    }

    public function down(): void
    {
        // Không hoàn nguyên procedure để tránh dùng ngày máy chủ thay ngày nghiệp vụ.
    }
};
