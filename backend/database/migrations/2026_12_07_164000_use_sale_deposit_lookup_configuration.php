<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const SOURCES = [
        'p_shift' => ['report-shifts', 'sale-deposit-shifts'],
        'p_department' => ['service-departments', 'sale-deposit-departments'],
    ];

    private const SHIFT_TIMES = [
        'from' => 'p_from_time',
        'to' => 'p_to_time',
        'default_from' => '00:00',
        'default_to' => '23:59',
    ];

    private const ADDED_CASCADE = 'sale_deposit_shift_cascade';

    public function up(): void
    {
        $this->updateOptions(false);
    }

    public function down(): void
    {
        $this->updateOptions(true);
    }

    private function updateOptions(bool $rollback): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql') {
            return;
        }

        $db->transaction(function () use ($db, $rollback): void {
            $reports = $db->table('report_definitions');
            $report = $reports->where('code', 'DEPOSITS_SALE')->lockForUpdate()->first();
            if (! $report) {
                return;
            }
            $fields = json_decode($report->parameter_ui_schema, true, flags: JSON_THROW_ON_ERROR);
            $before = $fields;
            foreach ($fields as &$field) {
                $parameter = $field['name'] ?? '';
                if (! isset(self::SOURCES[$parameter])) {
                    continue;
                }
                [$old, $new] = self::SOURCES[$parameter];
                if (($field['options_source'] ?? '') !== ($rollback ? $new : $old)) {
                    continue;
                }
                $field['options_source'] = $rollback ? $old : $new;
                if ($parameter === 'p_shift') {
                    if ($rollback && ($field['cascade_shift_times']['id'] ?? null) === self::ADDED_CASCADE) {
                        unset($field['cascade_shift_times']['id']);
                        if ($field['cascade_shift_times'] == self::SHIFT_TIMES) {
                            unset($field['cascade_shift_times']);
                        }
                    } elseif (! $rollback && ! array_key_exists('cascade_shift_times', $field)) {
                        $field['cascade_shift_times'] = self::SHIFT_TIMES + ['id' => self::ADDED_CASCADE];
                    }
                }
            }
            unset($field);
            if ($fields !== $before) {
                $db->table('report_definitions')->where('id', $report->id)->update([
                    'parameter_ui_schema' => json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    'updated_at' => now(),
                ]);
            }
        });
    }
};
