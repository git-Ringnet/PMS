<?php

use Illuminate\Database\Connection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    private const REPORTS = [
        'ARRIVING_ROOMS' => 'arrival',
        'DEPARTING_ROOMS' => 'departure',
        'CANCELLED_ROOMS' => 'cancellation',
    ];

    private const BEFORE = 'Trước bản sửa mẫu phòng đến, đi, hủy (582/583/592)';
    private const AFTER = 'Mẫu phòng đến, đi, hủy (582/583/592)';

    public function up(): void
    {
        $db = DB::connection();
        $db->transaction(function () use ($db): void {
            foreach (self::REPORTS as $report => $layout) {
                $template = $this->standardTemplate($db, $report);
                if (!$template || $db->table('template_versions')->where('template_id', $template->id)->where('note', self::AFTER)->exists()) {
                    continue;
                }

                $before = $this->content($template);
                $blocks = json_decode((string) $template->content_json, true);
                $html = str_replace("\r\n", "\n", (string) $template->content_html);
                $css = (string) $template->css;
                if (!is_array($blocks) || !$this->{$layout}($blocks, $html, $css)) {
                    Log::warning('Mẫu báo cáo khác cấu trúc đã đối chiếu, bỏ qua bản vá 582/583/592.', ['report' => $report]);
                    continue;
                }

                $after = [
                    'content_json' => json_encode($blocks, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    'content_html' => $html,
                    'css' => $css . <<<'CSS'

html body { width: auto !important; font-family: "DejaVu Sans", sans-serif; }
@supports (display: grid) {
    html body { font-family: Roboto, "DejaVu Sans", sans-serif; }
}
CSS,
                    'version' => number_format((float) $template->version + 0.1, 1, '.', ''),
                ];
                $this->storeVersion($db, $template, $before, self::BEFORE);
                $this->storeVersion($db, $template, $after, self::AFTER);
                $db->table('templates')->where('id', $template->id)->update($after + ['updated_at' => now()]);
            }
        });
    }

    public function down(): void
    {
        $db = DB::connection();
        $db->transaction(function () use ($db): void {
            foreach (array_keys(self::REPORTS) as $report) {
                $template = $this->standardTemplate($db, $report);
                if (!$template) {
                    continue;
                }

                $versions = $db->table('template_versions')->where('template_id', $template->id)
                    ->whereIn('note', [self::BEFORE, self::AFTER])->get()->keyBy('note');
                if (!$versions->has(self::AFTER) || !$versions->has(self::BEFORE)) {
                    continue;
                }
                if ($this->content($versions[self::AFTER]) !== $this->content($template)) {
                    Log::warning('Mẫu báo cáo đã được chỉnh tiếp, giữ nguyên khi hoàn tác.', ['report' => $report]);
                    continue;
                }

                $db->table('templates')->where('id', $template->id)
                    ->update($this->content($versions[self::BEFORE]) + ['updated_at' => now()]);
                $db->table('template_versions')->whereIn('id', $versions->pluck('id'))->delete();
            }
        });
    }

    private function standardTemplate(Connection $db, string $report): ?object
    {
        $templates = $db->table('templates')->where('report', $report.'_STANDARD')->lockForUpdate()->get();
        if ($templates->count() !== 1) {
            return null;
        }

        $template = $templates->first();
        $owners = $db->table('report_definition_template as link')
            ->join('report_definitions as report', 'report.id', '=', 'link.report_definition_id')
            ->where('link.template_id', $template->id)->pluck('report.code')->all();

        return $owners === [$report] ? $template : null;
    }

    private function content(object $template): array
    {
        return [
            'content_json' => $template->content_json,
            'content_html' => $template->content_html,
            'css' => $template->css,
            'version' => $template->version,
        ];
    }

    private function storeVersion(Connection $db, object $template, array $content, string $note): void
    {
        $db->table('template_versions')->insert($content + [
            'template_id' => $template->id,
            'report_data_source_id' => $template->report_data_source_id,
            'parameter_defaults' => $template->parameter_defaults,
            'note' => $note,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function arrival(array &$blocks, string &$html, string &$css): bool
    {
        $table = $this->blockIndex($blocks['detail'] ?? [], 'arrival_grouped_table');
        if ($table === null
            || !preg_match('~<table class="overall-total-table">.*?</table>~s', $html, $period)
            || !preg_match('~<div class="summary-section">.*?</table>\s*</div>~s', $html, $summary)) {
            return false;
        }

        $html = str_replace(
            ['Đăng Ký: {{row.BookingId}}', '>{{row.BookingId}}</td>', 'N.Lớn T.Em', 'Mã DK'],
            ['Đăng Ký: {{row.BookingCode}}', '>{{row.BookingCode}}</td>', 'N.Lớn / T.Em', 'Mã ĐK'],
            $html
        );
        $html = preg_replace('~data-pms-value-type="number"([^>]*>\s*(?:<b>)?\{\{(?:item\.guests|room_type_summary_total\.guests)\}\})~', 'data-pms-value-type="string"$1', $html);
        preg_match('~<table class="overall-total-table">.*?</table>~s', $html, $period);
        preg_match('~<div class="summary-section">.*?</table>\s*</div>~s', $html, $summary);
        foreach ($blocks['detail'][$table]['columns'] as &$column) {
            if ($column['value'] === 'row.BookingId') {
                $column['value'] = 'row.BookingCode';
            }
            $column['header'] = str_replace(['N.Lớn T.Em', 'Mã DK'], ['N.Lớn / T.Em', 'Mã ĐK'], $column['header']);
        }
        unset($column);
        if (isset($blocks['detail'][$table]['subsubgroupHeader'])) {
            $blocks['detail'][$table]['subsubgroupHeader'] = str_replace(
                'Đăng Ký: {{row.BookingId}}',
                'Đăng Ký: {{row.BookingCode}}',
                $blocks['detail'][$table]['subsubgroupHeader']
            );
        }
        $blocks['detail'][] = ['id' => 'arrival_period_totals', 'type' => 'text', 'content' => $period[0]];
        $blocks['detail'][] = [
            'id' => 'arrival_room_type_summary', 'type' => 'text',
            'content' => str_replace('N.Lớn T.Em', 'N.Lớn / T.Em', $summary[0]),
        ];

        $css .= <<<'CSS'

.arrival-report-table th, .arrival-report-table td,
.overall-total-table td, .summary-table th, .summary-table td {
    font-family: inherit; font-size: 12px;
    padding: 3px 4px; overflow-wrap: anywhere; vertical-align: middle;
}
.arrival-report-table th, .summary-table th { text-align: center; }
.arrival-report-table th:nth-child(2), .arrival-report-table th:nth-child(3) { width: 9%; }
.arrival-report-table th:nth-child(4) { width: 10%; }
.arrival-report-table th:nth-child(5), .arrival-report-table th:nth-child(6) { width: 14%; }
.arrival-report-table th:nth-child(7) { width: 7%; }
.arrival-report-table th:nth-child(10) { width: 11%; }
.arrival-report-table td:nth-child(5), .arrival-report-table td:nth-child(6) { overflow-wrap: normal; }
CSS;

        return true;
    }

    private function departure(array &$blocks, string &$html, string &$css): bool
    {
        $detail = $this->blockIndex($blocks['detail'] ?? [], 'departure_grouped_table');
        $summary = $this->blockIndex($blocks['detail'] ?? [], 'departure_room_type_summary');
        if ($detail === null || $summary === null
            || !preg_match('~<table class="overall-total-table">.*?</table>~s', $html, $period)
            || !preg_match('~<table class="room-type-summary-table">.*?</table>~s', $html, $summaryTable)
            || !str_contains($summaryTable[0], 'group.sum.InfantChild')) {
            return false;
        }

        foreach ($blocks['detail'][$detail]['columns'] as &$column) {
            if ($column['value'] === 'row.AdultInfantChild') {
                $column['header'] = 'N.Lớn / T.Em';
            }
        }
        unset($column);
        foreach (['subgroupFooter', 'groupFooter'] as $field) {
            if (isset($blocks['detail'][$detail][$field])) {
                $blocks['detail'][$detail][$field] = str_replace(
                    '{{group.sum.Infant}} / {{group.sum.Child}}',
                    '{{group.sum.InfantChild}}',
                    $blocks['detail'][$detail][$field]
                );
            }
        }
        $table = &$blocks['detail'][$summary];
        $table['columns'] = array_values(array_filter($table['columns'], fn ($column) => $column['value'] !== 'row.Infant'));
        foreach ($table['columns'] as &$column) {
            if ($column['value'] === 'row.Child') {
                $column['value'] = 'row.InfantChild';
            }
        }
        unset($column);
        $table['groupFooter'] = str_replace(
            ['<td>{{group.sum.Infant}}</td>', '{{group.sum.Child}}'],
            ['', '{{group.sum.InfantChild}}'],
            $table['groupFooter']
        );
        $binding = 'aggregate.rows.distinct_count.RentalRoomId';
        $table['customRows'][] = $this->totalRow('departure_rooms_total', 'Tổng số phòng', $binding, count($table['columns']) - 2);
        unset($table);

        array_splice($blocks['detail'], $detail + 1, 0, [[
            'id' => 'departure_period_totals', 'type' => 'text', 'content' => $period[0],
        ]]);
        $this->removeBlock($blocks['footer'], 'departure_grand_total');
        $footer = '<tfoot><tr class="pms-custom-row room-report-total"><td>Tổng số phòng</td>'
            .'<td data-pms-value-type="number">{{'.$binding.'|number}}</td><td colspan="4"></td></tr></tfoot>';
        $html = str_replace($summaryTable[0], str_replace('</table>', $footer.'</table>', $summaryTable[0]), $html);
        $html = str_replace('<div class="grand-total"><b>Tổng số dòng:</b> {{summary.row_count}}</div>', '', $html);
        $css .= "\n.room-report-total td { font-weight: 600; background: #f8fafc; }";

        return true;
    }

    private function cancellation(array &$blocks, string &$html, string &$css): bool
    {
        $table = $this->blockIndex($blocks['detail'] ?? [], 'cancelled_rooms_table');
        if ($table === null || !preg_match('~<tfoot>[^<]*<tr class="report-total-row">.*?</tfoot>~s', $html, $oldFooter)
            || !str_contains($html, 'class="reason-group"')) {
            return false;
        }

        $label = 'Tổng số phòng hủy';
        $cells = count($blocks['detail'][$table]['columns']);
        $total = $this->totalRow('cancelled_rooms_table_total', $label, 'summary.row_count', 0);
        $total['cells'][0]['colspan'] = $cells - 1;
        $total['cells'][0]['align'] = 'right';
        $blocks['detail'][$table]['customRows'][] = $total;
        $this->removeBlock($blocks['footer'], 'cancelled_rooms_total');

        $footer = '<tfoot><tr class="pms-custom-row room-report-total"><td colspan="'.($cells - 1).'" style="text-align:right;">'
            .$label.'</td><td data-pms-value-type="number">{{summary.row_count|number}}</td></tr></tfoot>';
        $html = str_replace(
            [$oldFooter[0], '<div class="total"><b>Tổng báo cáo:</b> {{summary.row_count}}</div>', '<div class="total"><b>Total Report:</b> {{summary.row_count}}</div>'],
            [$footer, '', ''],
            $html
        );
        $css .= <<<'CSS'

.cancelled-rooms-table .reason-group, tr.reason-group > td, td.reason-group { text-align: left !important; }
.cancelled-rooms-table th:nth-child(5), .cancelled-rooms-table th:nth-child(8),
.cancelled-rooms-table th:nth-child(9), .cancelled-rooms-table th:nth-child(10) { width: 10%; }
.cancelled-rooms-table th:nth-child(1) { width: 4%; }
.cancelled-rooms-table th:nth-child(11) { width: 7%; }
.cancelled-rooms-table td:nth-child(5), .cancelled-rooms-table td:nth-child(8),
.cancelled-rooms-table td:nth-child(9), .cancelled-rooms-table td:nth-child(10),
.cancelled-rooms-table td:nth-child(11) { white-space: nowrap; overflow-wrap: normal; }
.room-report-total td { font-weight: 600; background: #f8fafc; }
CSS;

        return true;
    }

    private function blockIndex(array $blocks, string $id): ?int
    {
        foreach ($blocks as $index => $block) {
            if (($block['id'] ?? null) === $id) {
                return $index;
            }
        }

        return null;
    }

    private function removeBlock(array &$blocks, string $id): void
    {
        $blocks = array_values(array_filter($blocks, fn ($block) => ($block['id'] ?? null) !== $id));
    }

    private function totalRow(string $id, string $label, string $binding, int $emptyColumns): array
    {
        $cells = [
            ['id' => $id.'_label', 'type' => 'text', 'content' => $label, 'fontWeight' => '600'],
            ['id' => $id.'_value', 'type' => 'binding', 'binding' => $binding, 'format' => 'number', 'align' => 'center', 'fontWeight' => '600'],
        ];
        if ($emptyColumns > 0) {
            $cells[] = ['id' => $id.'_empty', 'type' => 'text', 'content' => '', 'colspan' => $emptyColumns];
        }

        return ['id' => $id, 'scope' => 'table', 'className' => 'room-report-total', 'cells' => $cells];
    }
};
