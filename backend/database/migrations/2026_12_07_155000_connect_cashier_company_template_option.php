<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->updateTemplate(false);
    }

    public function down(): void
    {
        $this->updateTemplate(true);
    }

    private function updateTemplate(bool $rollback): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql') {
            return;
        }
        $reference = require database_path('report_templates/reception_cashier_shift_reference.php');

        $db->transaction(function () use ($db, $reference, $rollback): void {
            $templates = $db->table('templates')->where('report', 'RECEPTION_CASHIER_SHIFT_REFERENCE')
                ->lockForUpdate()->get(['id', 'content_json', 'content_html']);

            foreach ($templates as $template) {
                if (! $template->content_json) {
                    continue;
                }
                $design = json_decode($template->content_json, true, flags: JSON_THROW_ON_ERROR);
                $detail = $design['detail'] ?? [];
                foreach ($detail as $index => $table) {
                    $columns = $table['columns'] ?? [];
                    if (($table['id'] ?? null) !== 'cashier_shift_detail_table'
                        || ($columns[array_key_last($columns)]['field'] ?? null) !== 'Company'
                        || ($table['tableClassName'] ?? null) !== 'cashier-shift-main-table') {
                        continue;
                    }
                    if ($rollback) {
                        unset($table['visibleWhen'], $table['visibleWhenMode']);
                    } elseif (! empty($table['visibleWhen'])) {
                        break;
                    }

                    $variants = $reference->companyTableVariants($table);
                    $stockHtml = $reference->compileBlock($table);
                    $variantHtml = implode('', array_map($reference->compileBlock(...), $variants));
                    [$before, $after] = $rollback ? [$variantHtml, $stockHtml] : [$stockHtml, $variantHtml];
                    if (substr_count((string) $template->content_html, $before) !== 1) {
                        break;
                    }
                    if ($rollback && array_slice($detail, $index, 2) !== $variants) {
                        break;
                    }

                    array_splice($detail, $index, $rollback ? 2 : 1, $rollback ? [$table] : $variants);
                    $design['detail'] = $detail;
                    $db->table('templates')->where('id', $template->id)->update([
                        'content_json' => json_encode($design, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                        'content_html' => str_replace($before, $after, $template->content_html),
                        'updated_at' => now(),
                    ]);
                    break;
                }
            }
        });
    }
};
