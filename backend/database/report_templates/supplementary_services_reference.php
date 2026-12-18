<?php

use Illuminate\Support\Facades\DB;

return new class
{
    public function apply(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        $def = $this->definition();
        DB::table('templates')->where('report', 'SUPPLEMENTARY_SERVICES_STANDARD')->update([
            'content_json' => json_encode($def['content_json'], JSON_UNESCAPED_UNICODE),
            'content_html' => $def['content_html'],
            'css' => $def['css'],
            'page_size' => $def['page_size'],
            'page_orientation' => $def['page_orientation'],
            'margin_top' => $def['margin_top'],
            'margin_right' => $def['margin_right'],
            'margin_bottom' => $def['margin_bottom'],
            'margin_left' => $def['margin_left'],
            'updated_at' => now(),
        ]);
    }

    public function definition(): array
    {
        return [
            'report' => 'SUPPLEMENTARY_SERVICES_STANDARD',
            'page_size' => 'A4',
            'page_orientation' => 'portrait',
            'margin_top' => 8,
            'margin_right' => 5,
            'margin_bottom' => 8,
            'margin_left' => 5,
            'content_json' => $this->contentJson(),
            'content_html' => $this->html(),
            'css' => $this->css(),
        ];
    }

    private function headerBlocks(): array
    {
        $headerProvider = require database_path('report_templates/minibar_invoices_by_product_reference.php');

        return $headerProvider->headerBlocks(
            'supplementary_services',
            '<h1>BÁO CÁO DỊCH VỤ BỔ SUNG</h1>',
            '<p class="period"><b>Ngày:</b> {{parameters.p_from_date}} ~ {{parameters.p_to_date}}</p>'
        );
    }

    private function html(): string
    {
        $headerProvider = require database_path('report_templates/minibar_invoices_by_product_reference.php');
        $headerHtml = $headerProvider->compileHeader($this->headerBlocks());

        return $headerHtml.<<<'HTML'
<div class="report-detail-band">
<table class="supplementary-services-table"><colgroup><col style="width:12%"><col style="width:8%"><col style="width:17%"><col style="width:12%"><col style="width:19%"><col style="width:9%"><col style="width:11%"><col style="width:12%"></colgroup><thead><tr><th>Mã ĐK</th><th>Phòng</th><th>Tên Khách</th><th>Ngày Dịch Vụ</th><th>Dịch Vụ</th><th>Số Lượng</th><th>Giá</th><th>Tổng</th></tr></thead>
<tbody class="pms-grouped-rows" data-source="rows" data-group-by="ServiceName">
<tr class="pms-group-header"><td colspan="8" style="text-align:left;" data-pms-value-type="string" data-pms-xl-mig="015500"><b>Dịch vụ: {{row.ServiceName}}</b></td></tr>
<tr class="pms-detail-row"><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.BookingCode}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.Room}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.Guest}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.ServiceDate}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.ServiceName}}</td><td data-pms-value-type="number" data-pms-xl-mig="015500">{{row.Quantity}}</td><td data-pms-value-type="number" data-pms-xl-mig="015500">{{row.Rate|number}}</td><td data-pms-value-type="number" data-pms-xl-mig="015500">{{row.Total|number}}</td></tr>
<tr class="pms-group-footer"><td colspan="4"></td><td style="text-align:right;"><b>Tổng:</b></td><td style="text-align:center;" data-pms-value-type="number" data-pms-xl-mig="015500"><b>{{row.GroupQuantity|number}}</b></td><td></td><td style="text-align:right;white-space:nowrap;" data-pms-value-type="number" data-pms-xl-mig="015500"><b>{{row.GroupTotal|number}}</b></td></tr>
</tbody>
<tfoot><tr class="pms-custom-row report-total-row" data-visible-by="aggregate.rows.count"><td colspan="5" class="total-label" style="text-align:right;font-weight:bold;background:#f1f5f9;">Tổng cộng ({{aggregate.rows.count|number}}):</td><td colspan="1" class="total-qty" style="text-align:center;font-weight:bold;background:#f1f5f9;" data-pms-value-type="number" data-pms-xl-mig="015500">{{aggregate.rows.sum.Quantity|number}}</td><td colspan="1" style="background:#f1f5f9;"></td><td colspan="1" class="total-amount" style="text-align:right;white-space:nowrap;font-weight:bold;background:#f1f5f9;" data-pms-value-type="number" data-pms-xl-mig="015500">{{aggregate.rows.sum.Total|number}}</td></tr></tfoot>
</table>
</div>
HTML;
    }

    private function contentJson(): array
    {
        return [
            'header' => $this->headerBlocks(),
            'detail' => [[
                'id' => 'supplementary_detail_table',
                'type' => 'table',
                'dataSource' => 'rows',
                'tableType' => 'dynamic',
                'tableStyle' => 'grid',
                'tableClassName' => 'supplementary-services-table',
                'columns' => [
                    ['header' => 'Mã ĐK', 'value' => 'row.BookingCode', 'width' => '12%', 'align' => 'left'],
                    ['header' => 'Phòng', 'value' => 'row.Room', 'width' => '8%', 'align' => 'center'],
                    ['header' => 'Tên Khách', 'value' => 'row.Guest', 'width' => '17%', 'align' => 'left'],
                    ['header' => 'Ngày Dịch Vụ', 'value' => 'row.ServiceDate', 'width' => '12%', 'align' => 'center'],
                    ['header' => 'Dịch Vụ', 'value' => 'row.ServiceName', 'width' => '19%', 'align' => 'left'],
                    ['header' => 'Số Lượng', 'value' => 'row.Quantity', 'width' => '9%', 'align' => 'center'],
                    ['header' => 'Giá', 'value' => 'row.Rate', 'width' => '11%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'Tổng', 'value' => 'row.Total', 'width' => '12%', 'align' => 'right', 'format' => 'number'],
                ],
                'groups' => [['field' => 'ServiceName', 'label' => '<b>Dịch vụ: {{row.ServiceName}}</b>', 'sort' => 'ASC']],
                'groupFooter' => '<td colspan="4"></td><td style="text-align:right;"><b>Tổng:</b></td><td style="text-align:center;" data-pms-value-type="number" data-pms-xl-mig="015500"><b>{{row.GroupQuantity|number}}</b></td><td></td><td style="text-align:right;white-space:nowrap;" data-pms-value-type="number" data-pms-xl-mig="015500"><b>{{row.GroupTotal|number}}</b></td>',
                'customRows' => [[
                    'id' => 'supplementary_services_total_row',
                    'enabledBy' => 'aggregate.rows.count',
                    'scope' => 'table',
                    'level' => 0,
                    'className' => 'report-total-row',
                    'cells' => [
                        ['id' => 'ss_total_label', 'type' => 'text', 'content' => 'Tổng cộng ({{aggregate.rows.count|number}}):', 'colspan' => 5, 'align' => 'right', 'className' => 'total-label', 'style' => ['fontWeight' => 'bold', 'backgroundColor' => '#f1f5f9']],
                        ['id' => 'ss_total_qty', 'type' => 'binding', 'binding' => 'aggregate.rows.sum.Quantity', 'format' => 'number', 'valueType' => 'number', 'colspan' => 1, 'align' => 'center', 'className' => 'total-qty', 'style' => ['fontWeight' => 'bold', 'backgroundColor' => '#f1f5f9']],
                        ['id' => 'ss_total_rate_empty', 'type' => 'text', 'content' => '', 'colspan' => 1, 'align' => 'right', 'style' => ['backgroundColor' => '#f1f5f9']],
                        ['id' => 'ss_total_amount', 'type' => 'binding', 'binding' => 'aggregate.rows.sum.Total', 'format' => 'number', 'valueType' => 'number', 'colspan' => 1, 'align' => 'right', 'className' => 'total-amount', 'style' => ['fontWeight' => 'bold', 'backgroundColor' => '#f1f5f9']],
                    ],
                ]],
            ]],
            'footer' => [],
        ];
    }

    private function css(): string
    {
        return <<<'CSS'
body { color: #111; font-family: Arial, Helvetica, sans-serif; font-size: 9px; }
.hotel-header { display: grid; grid-template-columns: 175px 1fr; align-items: center; min-height: 65px; }
.hotel-logo { display: flex; align-items: center; min-height: 55px; }
.hotel-logo img { max-width: 120px; max-height: 55px; object-fit: contain; }
.hotel-information { line-height: 1.8; }
hr, .header-divider { margin: 0 0 10px; border: 0; border-top: 1px solid #111; }
h1 { margin: 0; text-align: center; font-size: 18px; }
.period { margin: 8px 0 12px; text-align: center; }
.supplementary-services-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
.supplementary-services-table th, .supplementary-services-table td { border: 1px solid #c7cdd6; padding: 4px 3px; line-height: 1.15; vertical-align: middle; overflow-wrap: anywhere; }
.supplementary-services-table th { background: #d9e1ec; text-align: center; vertical-align: middle; font-weight: bold; }
.supplementary-services-table .pms-group-header td { background: #f4f6f8; }
.supplementary-services-table .pms-group-footer td { background: #fafafa; }
.supplementary-services-table tbody td:nth-child(2), .supplementary-services-table tbody td:nth-child(4), .supplementary-services-table tbody td:nth-child(6) { text-align: center; }
.supplementary-services-table tbody td:nth-child(7), .supplementary-services-table tbody td:nth-child(8) { text-align: right; white-space: nowrap; }
.supplementary-services-table tfoot .report-total-row td { background: #f1f5f9; font-weight: bold; }
.supplementary-services-table tfoot .total-label { text-align: right !important; }
.supplementary-services-table tfoot .total-qty { text-align: center !important; }
.supplementary-services-table tfoot .total-amount { text-align: right !important; white-space: nowrap; }
.report-header-band table, .report-detail-band table, .report-footer-band table { margin-top: 0; margin-bottom: 0; }
@media print { thead { display: table-header-group; } tr { break-inside: avoid; } }
CSS;
    }
};
