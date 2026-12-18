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
        DB::table('templates')->where('report', 'ROOM_STATUS_HISTORY_STANDARD')->update([
            'content_json' => json_encode($def['content_json'], JSON_UNESCAPED_UNICODE),
            'content_html' => $def['content_html'],
            'css' => $def['css'],
            'page_size' => $def['page_size'],
            'page_orientation' => $def['page_orientation'],
            'margin_top' => $def['margin_top'],
            'margin_bottom' => $def['margin_bottom'],
            'margin_left' => $def['margin_left'],
            'margin_right' => $def['margin_right'],
            'version' => '1.0',
            'updated_at' => now(),
        ]);
    }

    public function definition(): array
    {
        return [
            'report' => 'ROOM_STATUS_HISTORY_STANDARD',
            'page_size' => 'A4',
            'page_orientation' => 'portrait',
            'margin_top' => 6,
            'margin_right' => 5,
            'margin_bottom' => 6,
            'margin_left' => 5,
            'content_json' => [
                'header' => $this->header(),
                'detail' => $this->detail(),
                'footer' => $this->footer(),
            ],
            'content_html' => $this->html(),
            'css' => $this->css(),
        ];
    }

    private function header(): array
    {
        $headerProvider = require database_path('report_templates/minibar_invoices_by_product_reference.php');

        return $headerProvider->headerBlocks(
            'room_status_history',
            '<h1>BÁO CÁO THAY ĐỔI TÌNH TRẠNG PHÒNG</h1>',
            '<p class="period"><b>Ngày:</b> {{parameters.p_from_date}} ~ {{parameters.p_to_date}}</p>'
        );
    }

    private function detail(): array
    {
        return [[
            'id' => 'room_status_history_table',
            'type' => 'table',
            'dataSource' => 'rows',
            'tableType' => 'dynamic',
            'tableStyle' => 'grid',
            'tableClassName' => 'room-status-history-table',
            'columns' => $this->columns(),
            'customRows' => [[
                'id' => 'room_status_history_total_row',
                'enabledBy' => '',
                'scope' => 'table',
                'level' => 0,
                'className' => 'report-total-row',
                'cells' => [
                    ['id' => 'rsh_total_label', 'type' => 'text', 'content' => 'Tổng:', 'colspan' => 1, 'align' => 'center', 'className' => 'total-label', 'style' => ['fontWeight' => 'bold', 'backgroundColor' => '#f1f5f9']],
                    ['id' => 'rsh_total_count', 'type' => 'binding', 'binding' => 'aggregate.rows.count', 'format' => 'number', 'valueType' => 'number', 'colspan' => 1, 'align' => 'center', 'className' => 'total-value', 'style' => ['fontWeight' => 'bold', 'backgroundColor' => '#f1f5f9']],
                    ['id' => 'rsh_total_spacer', 'type' => 'text', 'content' => '', 'colspan' => 3, 'align' => 'left', 'style' => ['backgroundColor' => '#f1f5f9']],
                ],
            ]],
        ]];
    }

    private function footer(): array
    {
        return [];
    }

    private function columns(): array
    {
        return [
            ['header' => 'Phòng', 'value' => 'row.Room', 'width' => '11%', 'align' => 'center'],
            ['header' => 'Thời gian thao tác', 'value' => 'row.Date', 'width' => '24%', 'align' => 'center'],
            ['header' => 'Người dùng', 'value' => 'row.Username', 'width' => '13%', 'align' => 'center'],
            ['header' => 'Từ trạng thái', 'value' => 'row.StatusFromVietnamese', 'width' => '26%', 'align' => 'center'],
            ['header' => 'Sang trạng thái', 'value' => 'row.StatusToVietnamese', 'width' => '26%', 'align' => 'center'],
        ];
    }

    private function html(): string
    {
        $headerProvider = require database_path('report_templates/minibar_invoices_by_product_reference.php');
        $headerHtml = $headerProvider->compileHeader($this->header());

        return $headerHtml.<<<'HTML'
<div class="report-detail-band">
<table class="room-status-history-table"><colgroup><col style="width:11%"><col style="width:24%"><col style="width:13%"><col style="width:26%"><col style="width:26%"></colgroup><thead><tr><th>Phòng</th><th>Thời gian thao tác</th><th>Người dùng</th><th>Từ trạng thái</th><th>Sang trạng thái</th></tr></thead><tbody><tr class="pms-detail-row" data-source="rows"><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.Room}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.Date}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.Username}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.StatusFromVietnamese}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.StatusToVietnamese}}</td></tr></tbody><tfoot><tr class="pms-custom-row report-total-row"><td colspan="1" class="total-label" style="text-align:center;font-weight:bold;background:#f1f5f9;">Tổng:</td><td colspan="1" class="total-value" style="text-align:center;font-weight:bold;background:#f1f5f9;" data-pms-value-type="number" data-pms-xl-mig="015500">{{aggregate.rows.count|number}}</td><td colspan="3" style="background:#f1f5f9;"></td></tr></tfoot></table>
</div>
HTML;
    }

    private function css(): string
    {
        return <<<'CSS'
body{color:#111;font-family:Arial,Helvetica,sans-serif;font-size:9px}.hotel-header{display:grid;grid-template-columns:175px 1fr;align-items:center;min-height:65px}.hotel-logo{display:flex;align-items:center;min-height:55px}.hotel-logo img{max-width:120px;max-height:55px;object-fit:contain}.hotel-information{line-height:1.8}hr,.header-divider{margin:0;border:0;border-top:1px solid #111}h1{margin:48px 0 0;text-align:center;font-size:20px}.period{margin:32px 0 38px;text-align:center;font-weight:bold}.room-status-history-table{width:100%;border-collapse:collapse;table-layout:fixed}.room-status-history-table th,.room-status-history-table td{border:1px solid #bfc4cc;padding:5px 4px;line-height:1.15;text-align:center;vertical-align:middle;overflow-wrap:anywhere}.room-status-history-table th{background:#d9e1ec;font-weight:bold}.room-status-history-table td{font-weight:600}.room-status-history-table tfoot .report-total-row td{background:#f1f5f9;font-weight:bold}.report-header-band table,.report-detail-band table,.report-footer-band table{margin-top:0;margin-bottom:0}@media print{thead{display:table-header-group}tr{break-inside:avoid}}
CSS;
    }
};
