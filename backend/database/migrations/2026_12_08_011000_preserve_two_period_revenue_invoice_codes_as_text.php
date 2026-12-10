<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const PREVIOUS_CELL_TYPE = '_invoice_code_previous_type_20261208';

    public function up(): void
    {
        $this->syncInvoiceCode(false);
    }

    public function down(): void
    {
        $this->syncInvoiceCode(true);
    }

    private function syncInvoiceCode(bool $rollback): void
    {
        $db = DB::connection();
        $db->transaction(function () use ($db, $rollback): void {
            $reportId = $db->table('report_definitions')->where('code', 'TWO_PERIOD_REVENUE')->value('id');
            $template = $db->table('templates')->where('report', 'TWO_PERIOD_REVENUE_REFERENCE')->lockForUpdate()->first();
            if ($reportId === null || ! $template) {
                return;
            }

            $links = $db->table('report_definition_template')->where('template_id', $template->id);
            if (! (clone $links)->where('report_definition_id', $reportId)->exists()
                || $links->where('report_definition_id', '<>', $reportId)->exists()) {
                return;
            }

            $blocks = json_decode($template->content_json ?? '{}', true, flags: JSON_THROW_ON_ERROR);
            if (($blocks['detail'][0]['id'] ?? '') !== 'two_period_revenue_table') {
                return;
            }
            $columnIndex = array_search('two_period_revenue_column_Ma', array_map(
                fn (array $column) => $column['id'] ?? null,
                $blocks['detail'][0]['columns'] ?? [],
            ), true);
            if ($columnIndex === false) {
                return;
            }
            $column = &$blocks['detail'][0]['columns'][$columnIndex];
            if (($column['value'] ?? '') !== 'row.Ma' || ($column['format'] ?? null) !== ($rollback ? null : 'number')) {
                return;
            }

            $html = $template->content_html ?? '';
            $expression = $rollback ? '\{\{row\.Ma\}\}' : '\{\{row\.Ma\|number\}\}';
            if (preg_match_all('~<td\b([^>]*)>'.$expression.'</td>~', $html, $matches) !== 1) {
                return;
            }
            $attributes = $matches[1][0];
            if ($rollback) {
                $previousType = $column[self::PREVIOUS_CELL_TYPE] ?? null;
                if (! in_array($previousType, ['number', 'implicit'], true) || ! str_contains($attributes, ' data-pms-value-type="text"')) {
                    return;
                }
                $marker = $previousType === 'number' ? ' data-pms-value-type="number"' : '';
                $nextCell = '<td'.str_replace(' data-pms-value-type="text"', $marker, $attributes).'>{{row.Ma|number}}</td>';
                $column['format'] = 'number';
                unset($column[self::PREVIOUS_CELL_TYPE]);
            } else {
                $stripped = str_replace(' data-pms-value-type="number"', '', $attributes);
                if (str_contains($stripped, 'data-pms-value-type=')) {
                    return;
                }
                $nextAttributes = $stripped === $attributes
                    ? $attributes.' data-pms-value-type="text"'
                    : str_replace(' data-pms-value-type="number"', ' data-pms-value-type="text"', $attributes);
                $nextCell = '<td'.$nextAttributes.'>{{row.Ma}}</td>';
                $column['format'] = null;
                $column[self::PREVIOUS_CELL_TYPE] = $stripped === $attributes ? 'implicit' : 'number';
            }

            $db->table('templates')->where('id', $template->id)->update([
                'content_json' => json_encode($blocks, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'content_html' => str_replace($matches[0][0], $nextCell, $html),
                'updated_at' => now(),
            ]);
        });
    }
};
