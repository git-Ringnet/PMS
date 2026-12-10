<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const FIELD = ['name' => 'CheckoutDateDisplay', 'type' => 'string', 'nullable' => true];

    public function up(): void
    {
        $this->syncTemplate(false);
    }

    public function down(): void
    {
        $this->syncTemplate(true);
    }

    private function syncTemplate(bool $rollback): void
    {
        $db = DB::connection();
        $reference = require database_path('report_templates/checked_out_guests_reference.php');
        $db->transaction(function () use ($db, $reference, $rollback): void {
            $report = $db->table('report_definitions')->where('code', 'CHECKED_OUT_GUESTS')->first();
            if (! $report) {
                return;
            }

            $template = $db->table('templates')->where('report', 'CHECKED_OUT_GUESTS_STANDARD')->lockForUpdate()->first();
            if (! $template) {
                return;
            }
            $blocks = json_decode((string) $template->content_json, true, flags: JSON_THROW_ON_ERROR);
            $after = $reference->transformCheckoutGrouping($blocks ?? [], $template->content_html, $rollback);
            if ($after === null) {
                return;
            }

            $links = $db->table('report_definition_template')->where('template_id', $template->id);
            if (! (clone $links)->where('report_definition_id', $report->id)->exists()
                || $links->where('report_definition_id', '<>', $report->id)->exists()) {
                return;
            }

            $source = $db->table('report_data_sources')->where('id', $report->report_data_source_id)
                ->where('code', 'CHECKED_OUT_GUESTS')->where('object_name', 'rpt_checked_out_guests')
                ->lockForUpdate()->first();
            if (! $source) {
                return;
            }

            $fields = json_decode($source->field_schema ?? '[]', true, flags: JSON_THROW_ON_ERROR);
            $updated = $fields;
            if ($rollback) {
                $updated = array_values(array_filter($fields, fn (array $field) => $field != self::FIELD));
            } elseif (! in_array(self::FIELD['name'], array_column($fields, 'name'), true)) {
                $updated[] = self::FIELD;
            }
            if ($fields !== $updated) {
                $db->table('report_data_sources')->where('id', $source->id)->update([
                    'field_schema' => json_encode($updated, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    'updated_at' => now(),
                ]);
            }

            $db->table('templates')->where('id', $template->id)->update([
                'content_json' => json_encode($after['content_json'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'content_html' => $after['content_html'],
                'updated_at' => now(),
            ]);
        });
    }
};
