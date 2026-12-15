<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->updateTemplates(false);
    }

    public function down(): void
    {
        $this->updateTemplates(true);
    }

    private function updateTemplates(bool $rollback): void
    {
        $db = DB::connection();
        $db->transaction(function () use ($db, $rollback): void {
            foreach ($this->templates() as $code => [$replacements, $style]) {
                $template = $db->table('templates')->where('report', $code.'_REFERENCE')->lockForUpdate()->first();
                if (! $template) {
                    continue;
                }

                $reports = $db->table('report_definition_template as pivot')
                    ->join('report_definitions as report', 'report.id', '=', 'pivot.report_definition_id')
                    ->where('pivot.template_id', $template->id)
                    ->pluck('report.code')->all();
                if ($reports !== [$code]) {
                    continue;
                }

                $pairs = $rollback ? array_reverse($replacements) : $replacements;
                $changeText = static function (string $text) use ($pairs, $rollback): string {
                    foreach ($pairs as [$original, $replacement]) {
                        [$from, $to] = $rollback ? [$replacement, $original] : [$original, $replacement];
                        $text = str_replace($from, $to, $text);
                    }

                    return $text;
                };
                $html = $changeText((string) $template->content_html);
                $json = $template->content_json;
                if ($json !== null) {
                    $blocks = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
                    $before = $blocks;
                    array_walk_recursive($blocks, static function (&$value) use ($changeText, $code, $rollback): void {
                        if (is_string($value)) {
                            $value = $changeText($value);
                            if ($code === 'DEPOSITS_SALE') {
                                $labels = ['Mã TT' => 'Hình Thức Thanh Toán', 'row.PaymentMethod' => 'row.PaymentMethodName'];
                                $bindings = $rollback ? array_flip($labels) : $labels;
                                $value = $bindings[$value] ?? $value;
                            }
                        }
                    });
                    if ($code === 'STARLET_ROOM_FORECAST') {
                        $this->updateStarletDesigner($blocks, $rollback);
                    }
                    if ($code === 'SERVICE_REVENUE_DETAIL') {
                        $this->updateServiceDetailDesigner($blocks, $changeText, $rollback);
                    }
                    if ($code === 'ACCOMMODATION_REPORT_DK13') {
                        $reference = require database_path('report_templates/accommodation_report_dk13_reference.php');
                        $this->replaceDesignerBlock($blocks, $reference->blocks()['detail'][0], $reference->comparisonTableBlock(), $rollback);
                    }
                    if ($code === 'ACCOMMODATION_REGISTER_DK14') {
                        $reference = require database_path('report_templates/accommodation_register_dk14_reference.php');
                        $this->replaceDesignerBlock($blocks, $reference->blocks()['detail'][0], $reference->registrationTableBlock(), $rollback);
                    }
                    if ($blocks !== $before) {
                        $json = json_encode($blocks, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                    }
                }
                $css = (string) $template->css;
                $appendix = "\n/* TC_BC_LT_11 ".$code." */\n".$style."\n";
                if ($rollback) {
                    $css = str_replace($appendix, '', $css);
                } elseif (! str_contains($css, $appendix)) {
                    $css .= $appendix;
                }

                if ($html !== $template->content_html || $json !== $template->content_json || $css !== $template->css) {
                    $db->table('templates')->where('id', $template->id)->update([
                        'content_html' => $html,
                        'content_json' => $json,
                        'css' => $css,
                        'updated_at' => now(),
                    ]);
                }
            }
        });
    }

    private function templates(): array
    {
        $reportFont = 'body, body [style*="font-family"] { font-family: Roboto, "DejaVu Sans", sans-serif !important; }';
        $decimalFormat = "\n/* pms-number-format:en-us-decimal */";
        $serviceHeader = '<tr class="pms-group-header"><td colspan="17" class="srd-group">Dịch vụ: {{row.ServiceName}}</td></tr>';
        $dateHeader = '<tr class="pms-group-header"><td colspan="17" class="srd-group">Ngày: {{row.BillDate}}</td></tr>';
        $serviceSubtotal = $this->subtotal('pms-subgroup-footer', 'Tổng doanh thu theo dịch vụ');
        $dk13 = require database_path('report_templates/accommodation_report_dk13_reference.php');
        preg_match('/<table class="dk13-table">.*?<\/table>/s', $dk13->html(), $dk13Table);
        $dk14 = require database_path('report_templates/accommodation_register_dk14_reference.php');
        preg_match('/<table class="dk14-table">.*?<\/table>/s', $dk14->html(), $dk14Table);

        return [
            'DEPOSITS_SALE' => [
                [
                    ['>Mã TT</th>', '>Hình Thức Thanh Toán</th>'],
                    ['{{row.PaymentMethod}}', '{{row.PaymentMethodName}}'],
                ],
                $reportFont,
            ],
            'ACCOMMODATION_REGISTER_DK14' => [
                [[$dk14Table[0], $dk14->registrationTableHtml()]],
                $reportFont,
            ],
            'ACCOMMODATION_REPORT_DK13' => [
                [[$dk13Table[0], $dk13->comparisonTableHtml()]],
                $reportFont,
            ],
            'TOTAL_REVENUE' => [
                [
                    ['{{revenue.chart_svg}}', '{{revenue.chart_image}}'],
                    ['>Số tiền đã thanh toán</td>', '>Tổng doanh thu</td>'],
                ],
                $reportFont.$decimalFormat."\n".'.tr-chart { display: table; margin: 14px auto 0; page-break-inside: avoid; } .tr-chart-image, .tr-legend { display: table-cell; vertical-align: middle; } .tr-legend tbody { display: table-row-group; }',
            ],
            'BOOKING_LOG_BY_TIME' => [
                [],
                $reportFont."\n".'.bklog-table tfoot td { white-space: normal; overflow-wrap: break-word; } .bklog-table tfoot tr { page-break-inside: avoid; }',
            ],
            'STARLET_ROOM_FORECAST' => [
                [
                    [
                        '<col style="width:8.5%"><col style="width:7.5%"><col style="width:7%">',
                        '<col style="width:8.5%"><col style="width:7.5%"><col style="width:7%" data-tc-bc-lt-11-starlet="1"><col style="width:4%"><col style="width:4%">',
                    ],
                    [
                        '<th>RevPAR</th>',
                        '<th data-tc-bc-lt-11-starlet="1">RevPAR</th><th>SERI</th><th>ALOS</th>',
                    ],
                    [
                        '<td class="num" data-pms-value-type="number">{{row.RevPAR|number}}</td>',
                        '<td class="num" data-pms-value-type="number" data-tc-bc-lt-11-starlet="1">{{row.RevPAR|number}}</td><td class="num" data-pms-value-type="number">{{row.SeriRooms|number}}</td><td class="num" data-pms-value-type="number">{{row.ALOS}}</td>',
                    ],
                    [
                        '<td class="num" data-pms-value-type="number">{{aggregate.rows.sum.RMRev|number}}</td>',
                        '<td class="num" data-pms-value-type="number" data-tc-bc-lt-11-starlet="1">{{aggregate.rows.sum.RMRev|number}}</td><td class="center" data-tc-bc-lt-11-starlet-total="1">—</td><td class="center" data-tc-bc-lt-11-starlet-total="1">—</td>',
                    ],
                ],
                $reportFont."\n".'.starlet-table th, .starlet-table td { white-space: normal; overflow-wrap: break-word; padding-left: 2px; padding-right: 2px; }',
            ],
            'SERVICE_REVENUE_DETAIL' => [
                [
                    ['data-group-by="ServiceName">', 'data-group-by="BillDate" data-subgroup-by="ServiceName">'],
                    [$serviceHeader, $dateHeader.str_replace('pms-group-header', 'pms-subgroup-header', $serviceHeader)],
                    [
                        ' data-pms-booking="{{row.BookingCode}}" data-pms-value-type="string" data-pms-xl-mig="015500"',
                        ' data-pms-value-type="string" data-pms-xl-mig="015500" data-tc-bc-lt-11-booking="1"',
                    ],
                    [' data-pms-booking="{{row.BookingCode}}"', ' data-pms-value-type="string" data-tc-bc-lt-11-booking="1"'],
                    [
                        '</tr><tr class="pms-group-footer"><td colspan="9" class="right subtotal">Tổng doanh thu theo dịch vụ</td>',
                        '</tr>'.$serviceSubtotal.'<tr class="pms-group-footer"><td colspan="9" class="right subtotal">Tổng doanh thu theo ngày</td>',
                    ],
                    [
                        'Tổng doanh thu theo outlet</h2><table class="srd-outlets"><thead><tr><th>Outlet</th>',
                        'Tổng doanh thu theo dịch vụ</h2><table class="srd-outlets"><thead><tr><th>Dịch Vụ</th>',
                    ],
                    ['data-source="outlet_summary"><td>{{item.OutletName}}</td>', 'data-source="service_summary"><td>{{item.ServiceName}}</td>'],
                ],
                $reportFont.$decimalFormat."\n".'.srd-table tr { page-break-inside: avoid; } .srd-table thead { display: table-header-group; } .srd-table th, .srd-table td { white-space: normal; overflow-wrap: break-word; }',
            ],
        ];
    }

    private function replaceDesignerBlock(array &$blocks, array $old, array $new, bool $rollback): void
    {
        [$from, $to] = $rollback ? [$new, $old] : [$old, $new];
        foreach ($blocks['detail'] ?? [] as $index => $block) {
            if ($block === $from) {
                $blocks['detail'][$index] = $to;
            }
        }
    }

    private function updateStarletDesigner(array &$blocks, bool $rollback): void
    {
        foreach ($blocks['detail'] ?? [] as $index => $block) {
            if (($block['id'] ?? null) !== 'st_table' || empty($block['columns'])) {
                continue;
            }

            $columns = [
                ['id' => 'tc_lt_11_seri', 'header' => 'SERI', 'value' => 'row.SeriRooms', 'width' => '4%', 'align' => 'right', 'format' => 'number'],
                ['id' => 'tc_lt_11_alos', 'header' => 'ALOS', 'value' => 'row.ALOS', 'width' => '4%', 'align' => 'right'],
            ];
            $ids = array_column($columns, 'id');
            $found = array_intersect($ids, array_column($block['columns'], 'id'));
            if ($rollback && $found === $ids) {
                $block['columns'] = array_values(array_filter($block['columns'], static fn ($column) => ! in_array($column['id'] ?? null, $ids, true)));
            } elseif (! $rollback && $found === []) {
                array_push($block['columns'], ...$columns);
            } else {
                continue;
            }
            foreach ($block['customRows'] ?? [] as $row => $config) {
                if (($config['scope'] ?? null) !== 'table' || ! isset($config['cells'])) {
                    continue;
                }
                $extra = ['type' => 'text', 'content' => '—', 'align' => 'center'];
                $footerCells = [
                    ['id' => 'tc_lt_11_seri_total'] + $extra,
                    ['id' => 'tc_lt_11_alos_total'] + $extra,
                ];
                $footerIds = array_column($footerCells, 'id');
                $block['customRows'][$row]['cells'] = $rollback
                    ? array_values(array_filter($config['cells'], static fn ($cell) => ! in_array($cell['id'] ?? null, $footerIds, true)))
                    : [...$config['cells'], ...$footerCells];
            }
            $blocks['detail'][$index] = $block;
        }
    }

    private function updateServiceDetailDesigner(array &$blocks, Closure $changeText, bool $rollback): void
    {
        $reference = require database_path('report_templates/service_revenue_detail_reference.php');
        $original = $reference->blocks()['detail'][0];
        $columns = array_map(static function (array $column): array {
            return [
                'id' => 'service_detail_'.$column['field'],
                'header' => $column['header'],
                'value' => 'row.'.$column['field'],
                'width' => $column['width'],
                'align' => $column['class'] === 'num' ? 'right' : $column['class'],
                'format' => $column['class'] === 'num' ? 'number' : '',
                'headerStyle' => ['textAlign' => 'center'],
            ];
        }, $reference->columns());
        $rows = [];
        foreach (['Tổng doanh thu theo ngày', 'Tổng doanh thu theo dịch vụ', 'Tổng doanh thu'] as $level => $label) {
            $isGrandTotal = $level === 2;
            $prefix = $isGrandTotal ? 'aggregate.rows.sum.' : 'group.sum.';
            $cells = [['type' => 'text', 'content' => $label, 'colspan' => 9, 'align' => 'right']];
            foreach (['OriginalRate', 'ServiceChargeAmount', 'TaxAmount', 'Amount'] as $field) {
                $cells[] = ['type' => 'binding', 'binding' => $prefix.$field, 'format' => 'number', 'align' => 'right'];
            }
            $cells[] = ['type' => 'text', 'content' => '', 'colspan' => 4];
            $rows[] = [
                'id' => 'service_detail_total_'.$level,
                'scope' => $isGrandTotal ? 'table' : 'group',
                'level' => $isGrandTotal ? 0 : $level,
                'className' => $isGrandTotal ? 'srd-total' : '',
                'cells' => $cells,
            ];
        }
        $table = [
            'id' => $original['id'],
            'type' => 'table',
            'tableType' => 'dynamic',
            'tableClassName' => 'srd-table',
            'dataSource' => 'rows',
            'allowSourceGroupOrder' => true,
            'columns' => $columns,
            'groups' => [
                ['id' => 'service_detail_date', 'field' => 'BillDate', 'label' => 'Ngày: {{row.BillDate}}', 'className' => 'srd-group', 'sort' => 'SOURCE'],
                ['id' => 'service_detail_service', 'field' => 'ServiceName', 'label' => 'Dịch vụ: {{row.ServiceName}}', 'className' => 'srd-group', 'sort' => 'SOURCE'],
            ],
            'customRows' => $rows,
        ];
        foreach ($blocks['detail'] ?? [] as $index => $block) {
            if ($rollback && $block === $table) {
                $blocks['detail'][$index] = $original;
            } elseif (! $rollback && ($block['id'] ?? null) === $original['id'] && ($block['type'] ?? null) === 'text'
                && ($block['content'] ?? null) === $changeText($original['content'])) {
                $blocks['detail'][$index] = $table;
            }
        }
    }

    private function subtotal(string $class, string $label): string
    {
        $html = '<tr class="'.$class.'"><td colspan="9" class="right subtotal">'.$label.'</td>';
        foreach (['OriginalRate', 'ServiceChargeAmount', 'TaxAmount', 'Amount'] as $field) {
            $html .= '<td class="num subtotal" data-pms-value-type="number">{{group.sum.'.$field.'|number}}</td>';
        }

        return $html.'<td colspan="4" class="subtotal"></td></tr>';
    }
};
