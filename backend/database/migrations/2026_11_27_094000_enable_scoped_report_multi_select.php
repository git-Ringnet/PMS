<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    private const CONTROLS = [
        'RECEPTION_REVENUE_ARMY' => 'p_service',
        'ROOM_RATE_STATISTICS' => 'p_rate_code',
        'RECEPTION_CASHIER_SHIFT' => 'p_user',
    ];

    public function up(): void
    {
        $this->sync(true);
    }

    public function down(): void
    {
        $this->sync(false);
    }

    private function sync(bool $apply): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql') {
            return;
        }

        $base = require database_path('migrations/2026_09_21_180000_create_reception_revenue_army_report.php');
        $sql = $base->procedureSql();
        if ($apply) {
            $changes = [
                'IN p_service VARCHAR(10)' => 'IN p_service VARCHAR(500)',
                "sb.ServiceId = p_service" => "FIND_IN_SET(sb.ServiceId, REPLACE(p_service, ' ', '')) > 0",
            ];
            foreach ($changes as $old => $new) {
                if (substr_count($sql, $old) !== 1) {
                    throw new RuntimeException('Unexpected reception revenue SQL baseline.');
                }
                $sql = str_replace($old, $new, $sql);
            }
        }
        $db->unprepared('DROP PROCEDURE IF EXISTS `rpt_reception_revenue_army`');
        $db->unprepared($sql);

        foreach (self::CONTROLS as $report => $parameter) {
            $definition = $db->table('report_definitions')->where('code', $report)->first();
            if ($definition === null) {
                Log::warning('Report definition is absent on the current database.', ['report' => $report]);
                continue;
            }

            $schema = json_decode((string) $definition->parameter_ui_schema, true);
            if (! is_array($schema)) {
                Log::warning('Report UI schema is invalid; control was left unchanged.', ['report' => $report]);
                continue;
            }
            foreach ($schema as &$field) {
                if (($field['name'] ?? null) !== $parameter) {
                    continue;
                }
                if (($field['control'] ?? null) !== ($apply ? 'select' : 'multi-select')) {
                    Log::warning('Customized report control was left unchanged.', ['report' => $report, 'parameter' => $parameter]);
                    break;
                }
                $field['control'] = $apply ? 'multi-select' : 'select';
                $field['default'] = $apply ? [] : '';
                if ($apply) {
                    $field['empty_label'] = 'Chọn: 0';
                } elseif (($field['empty_label'] ?? null) === 'Chọn: 0') {
                    unset($field['empty_label']);
                }
                $db->table('report_definitions')->where('id', $definition->id)->update([
                    'parameter_ui_schema' => json_encode($schema, JSON_UNESCAPED_UNICODE),
                    'updated_at' => now(),
                ]);
                break;
            }
            unset($field);
        }

        $source = $db->table('report_data_sources')->where('code', 'RPT_RECEPTION_REVENUE_ARMY')->first();
        if ($source !== null) {
            $parameters = json_decode((string) $source->parameter_schema, true);
            if (is_array($parameters)) {
                foreach ($parameters as &$field) {
                    if (($field['name'] ?? null) === 'p_service'
                        && ($field['database_type'] ?? null) === ($apply ? 'varchar(10)' : 'varchar(500)')) {
                        $field['database_type'] = $apply ? 'varchar(500)' : 'varchar(10)';
                        break;
                    }
                }
                unset($field);
                $db->table('report_data_sources')->where('id', $source->id)->update([
                    'parameter_schema' => json_encode($parameters, JSON_UNESCAPED_UNICODE),
                    'updated_at' => now(),
                ]);
            }
        }
    }
};
