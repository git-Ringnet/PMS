<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const REPORTS = [
        'LAUNDRY_INVOICES', 'BREAKAGE_INVOICES', 'MINIBAR_INVOICES',
        'LAUNDRY_FREE_INVOICES', 'BREAKAGE_FREE_INVOICES', 'MINIBAR_FREE_INVOICES',
        'LAUNDRY_INVOICES_BY_PRODUCT', 'BREAKAGE_INVOICES_BY_PRODUCT',
    ];

    private const MARKER = ' data-pms-value-type="number" data-pms-hk-numeric-migration="20261208"';

    private const FIELD_BINDINGS = [
        'row.TotalAmount', 'row.DiscountAmount', 'row.NetAmount',
        'row.Rate', 'row.Quantity', 'row.Amount', 'row.Total', 'item.TotalAmount',
    ];

    public function up(): void
    {
        $this->syncNumericCells(false);
    }

    public function down(): void
    {
        $this->syncNumericCells(true);
    }

    private function syncNumericCells(bool $rollback): void
    {
        $db = DB::connection();
        $db->transaction(function () use ($db, $rollback): void {
            foreach (self::REPORTS as $reportCode) {
                $reportId = $db->table('report_definitions')->where('code', $reportCode)->value('id');
                $template = $db->table('templates')->where('report', $reportCode.'_STANDARD')->lockForUpdate()->first();
                if ($reportId === null || ! $template) {
                    continue;
                }
                $links = $db->table('report_definition_template')->where('template_id', $template->id);
                if (! (clone $links)->where('report_definition_id', $reportId)->exists()
                    || $links->where('report_definition_id', '<>', $reportId)->exists()) {
                    continue;
                }

                $html = (string) $template->content_html;
                if ($rollback) {
                    $updated = str_replace(self::MARKER, '', $html);
                } elseif (str_contains((string) $template->css, 'pms-number-format:legacy-comma')
                    || str_contains($html, 'pms-number-format:legacy-comma')) {
                    $blocks = json_decode($template->content_json ?? '{}', true, flags: JSON_THROW_ON_ERROR);
                    $updated = $this->markDetailCells($html, $blocks['detail'] ?? []);
                } else {
                    continue;
                }
                if ($updated !== $html) {
                    $db->table('templates')->where('id', $template->id)->update([
                        'content_html' => $updated,
                        'updated_at' => now(),
                    ]);
                }
            }
        });
    }

    private function markDetailCells(string $html, array $blocks): string
    {
        $numericBindings = [];
        foreach ($blocks as $block) {
            if (($block['type'] ?? '') !== 'table') {
                continue;
            }
            foreach ($block['columns'] ?? [] as $column) {
                $binding = $column['value'] ?? '';
                if (($column['format'] ?? '') === 'number' && in_array($binding, self::FIELD_BINDINGS, true)) {
                    $numericBindings[$binding] = true;
                }
            }
        }

        // The saved Designer already declares these fields numeric. Older compiled HTML omitted the Excel type marker.
        $updated = preg_replace_callback('~<tr\b[^>]*class="[^"]*\bpms-detail-row\b[^"]*"[^>]*>.*?</tr>~s', function (array $row) use ($numericBindings): string {
            return preg_replace_callback('~<td\b([^>]*)>(\s*\{\{((?:row|item)\.\w+)\|number\}\}\s*)</td>~', function (array $cell) use ($numericBindings): string {
                if (! isset($numericBindings[$cell[3]]) || str_contains($cell[1], 'data-pms-value-type=')) {
                    return $cell[0];
                }

                return '<td'.$cell[1].self::MARKER.'>'.$cell[2].'</td>';
            }, $row[0]) ?? $row[0];
        }, $html);

        return $updated ?? $html;
    }
};
