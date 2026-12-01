<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    private const CASCADE = [
        'from' => 'p_from_time',
        'to' => 'p_to_time',
        'default_from' => '00:00',
        'default_to' => '23:59',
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

        $base = require database_path('migrations/2026_09_22_100000_create_revenue_reports_150_151_158.php');
        $sql = $base->receptionCashierShiftProcedure($base->schemaCapabilities($db));
        if ($apply) {
            $old = <<<'SQL'
      AND (COALESCE(p_from_time, '') = '' OR TIME(COALESCE(p.open_time, TIME(p.created_at))) >= p_from_time)
      AND (COALESCE(p_to_time, '') = '' OR TIME(COALESCE(p.open_time, TIME(p.created_at))) <= p_to_time)
SQL;
            $new = <<<'SQL'
      AND (COALESCE(p_shift, '') <> '' OR COALESCE(p_from_time, '') = '' OR COALESCE(p_to_time, '') = ''
           OR TIME(COALESCE(p.open_time, TIME(p.created_at))) BETWEEN p_from_time AND p_to_time)
SQL;
            if (substr_count($sql, $old) !== 1) {
                throw new RuntimeException('Unexpected cashier shift SQL baseline.');
            }
            $sql = str_replace($old, $new, $sql);
        }
        $db->unprepared('DROP PROCEDURE IF EXISTS `rpt_reception_cashier_shift`');
        $db->unprepared($sql);

        $definition = $db->table('report_definitions')->where('code', 'RECEPTION_CASHIER_SHIFT')->first();
        if ($definition === null) {
            Log::warning('Cashier shift report definition is absent on the current database.');
            return;
        }
        $schema = json_decode((string) $definition->parameter_ui_schema, true);
        if (! is_array($schema)) {
            Log::warning('Cashier shift UI schema is invalid; cascade was left unchanged.');
            return;
        }
        foreach ($schema as &$field) {
            if (($field['name'] ?? null) !== 'p_shift') {
                continue;
            }
            if ($apply && ! isset($field['cascade_shift_times'])) {
                $field['cascade_shift_times'] = self::CASCADE;
            } elseif (! $apply && ($field['cascade_shift_times'] ?? null) === self::CASCADE) {
                unset($field['cascade_shift_times']);
            } else {
                Log::warning('Customized cashier shift cascade was left unchanged.');
                break;
            }
            $db->table('report_definitions')->where('id', $definition->id)->update([
                'parameter_ui_schema' => json_encode($schema, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);
            break;
        }
        unset($field);
    }
};
