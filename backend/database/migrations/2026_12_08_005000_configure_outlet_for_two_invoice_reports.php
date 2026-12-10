<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const REPORTS = [
        'UNPAID_SERVICE_BILLS' => ['rpt_unpaid_service_bills', ['control' => 'text']],
        'SALES_INVOICES' => ['rpt_sales_invoices', ['control' => 'select', 'options_source' => 'outlets']],
    ];

    public function up(): void
    {
        $this->updateOutletParameters(false);
    }

    public function down(): void
    {
        $this->updateOutletParameters(true);
    }

    private function updateOutletParameters(bool $rollback): void
    {
        $db = DB::connection();
        $db->transaction(function () use ($db, $rollback): void {
            foreach (self::REPORTS as $code => [$procedure, $control]) {
                $report = $db->table('report_definitions')->where('code', $code)->lockForUpdate()->first();
                if (! $report) {
                    continue;
                }

                $source = $db->table('report_data_sources')
                    ->where('id', $report->report_data_source_id)
                    ->where('source_type', 'procedure')
                    ->where('object_name', $procedure)
                    ->first(['parameter_schema']);
                if (! $source) {
                    continue;
                }

                $sourceParameters = json_decode($source->parameter_schema ?? '[]', true, flags: JSON_THROW_ON_ERROR);
                if (! in_array('p_outlet', array_column($sourceParameters, 'name'), true)) {
                    continue;
                }

                $schema = json_decode($report->parameter_ui_schema ?? '[]', true, flags: JSON_THROW_ON_ERROR);
                $field = [
                    'id' => 'invoice_report_outlet_20261208',
                    'name' => 'p_outlet',
                    'label' => 'Outlet',
                    'default' => '',
                    'required' => false,
                ] + $control;

                if ($rollback) {
                    $updated = array_values(array_filter($schema, fn (array $parameter) => $parameter != $field));
                } elseif (! in_array('p_outlet', array_column($schema, 'name'), true)) {
                    $updated = [...$schema, $field];
                } else {
                    continue;
                }

                if ($updated !== $schema) {
                    $db->table('report_definitions')->where('id', $report->id)->update([
                        'parameter_ui_schema' => json_encode($updated, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                        'updated_at' => now(),
                    ]);
                }
            }
        });
    }
};
