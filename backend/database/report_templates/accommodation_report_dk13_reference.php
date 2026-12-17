<?php

use App\Services\TemplateRendererService;

return new class
{
    public function definition(): array
    {
        return [
            'report' => 'ACCOMMODATION_REPORT_DK13_REFERENCE',
            'name' => 'Báo cáo thống kê lưu trú (ĐK 13) - Mẫu chuẩn',
            'page_size' => 'A4',
            'page_orientation' => 'portrait',
            'margin_top' => 8,
            'margin_bottom' => 8,
            'margin_left' => 10,
            'margin_right' => 10,
            'version' => '1.0',
            'content_html' => $this->html(),
            'content_json' => $this->blocks(),
            'css' => $this->css(),
        ];
    }

    public function html(): string
    {
        return <<<'HTML'
<div class="report-header">
  <div class="hotel-header">
    <div class="hotel-logo">{{hotel.logo}}</div>
    <div class="hotel-information">
      <div><b>Địa Chỉ:</b> {{hotel.address}}</div>
      <div><b>Người Dùng:</b> {{report.generated_by}} &nbsp;&nbsp; <b>Ngày In:</b> {{report.generated_at}}</div>
    </div>
  </div>
  <hr class="header-divider">
  <h1>BÁO CÁO THỐNG KÊ LƯU TRÚ (ĐK 13)</h1>
  <p class="period"><b>Kỳ Báo Cáo:</b> {{parameters.p_from_date}} ~ {{parameters.p_to_date}} &nbsp;&nbsp;|&nbsp;&nbsp; <b>Kỳ So Sánh:</b> {{parameters.p_from_compare_date}} ~ {{parameters.p_to_compare_date}}</p>
</div>
<table class="dk13-table">
  <colgroup>
    <col style="width:7%">
    <col style="width:37%">
    <col style="width:15%">
    <col style="width:15%">
    <col style="width:13%">
    <col style="width:13%">
  </colgroup>
  <thead>
    <tr>
      <th>STT</th>
      <th>Quốc Tịch</th>
      <th>Số Khách Kỳ Này</th>
      <th>Số Khách Kỳ Trước</th>
      <th>Chênh Lệch</th>
      <th>Tỉ Lệ Thay Đổi (%)</th>
    </tr>
  </thead>
  <tbody>
    <tr class="pms-detail-row" data-source="rows">
      <td class="center" data-pms-value-type="number">{{row.STT}}</td>
      <td class="left" data-pms-value-type="string">{{row.Nationality}}</td>
      <td class="num" data-pms-value-type="number">{{row.NumGuestCurrent|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.NumGuestCompare|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.DiffCount|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.DiffPercent|percent}}</td>
    </tr>
  </tbody>
  <tfoot>
    <tr class="report-total-row">
      <td colspan="2" class="right">Tổng Cộng</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.NumGuestCurrent|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.NumGuestCompare|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.DiffCount|number}}</td>
      <td class="center" data-pms-value-type="string">—</td>
    </tr>
  </tfoot>
</table>
<div class="report-footer-band"><div class="grand-total"><b>Tổng Số Quốc Tịch:</b> {{summary.row_count}}</div></div>
HTML;
    }

    public function blocks(): array
    {
        return [
            'header' => [
                ['id' => 'dk13_header', 'type' => 'text', 'content' => '<div class="hotel-header"><div class="hotel-logo">{{hotel.logo}}</div><div class="hotel-information"><div><b>Địa Chỉ:</b> {{hotel.address}}</div><div><b>Người Dùng:</b> {{report.generated_by}} &nbsp;&nbsp; <b>Ngày In:</b> {{report.generated_at}}</div></div></div>'],
                ['id' => 'dk13_div', 'type' => 'divider', 'content' => '<hr class="header-divider">'],
                ['id' => 'dk13_title', 'type' => 'text', 'content' => '<h1>BÁO CÁO THỐNG KÊ LƯU TRÚ (ĐK 13)</h1>', 'style' => ['textAlign' => 'center']],
                ['id' => 'dk13_period', 'type' => 'text', 'content' => '<p class="period"><b>Kỳ Báo Cáo:</b> {{parameters.p_from_date}} ~ {{parameters.p_to_date}} &nbsp;&nbsp;|&nbsp;&nbsp; <b>Kỳ So Sánh:</b> {{parameters.p_from_compare_date}} ~ {{parameters.p_to_compare_date}}</p>', 'style' => ['textAlign' => 'center']],
            ],
            'detail' => [[
                'id' => 'dk13_table', 'type' => 'table', 'dataSource' => 'rows', 'tableType' => 'dynamic', 'tableStyle' => 'grid',
                'columns' => [
                    ['header' => 'STT', 'value' => 'row.STT', 'width' => '7%', 'align' => 'center'],
                    ['header' => 'Quốc Tịch', 'value' => 'row.Nationality', 'width' => '37%', 'align' => 'left'],
                    ['header' => 'Số Khách Kỳ Này', 'value' => 'row.NumGuestCurrent', 'width' => '15%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'Số Khách Kỳ Trước', 'value' => 'row.NumGuestCompare', 'width' => '15%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'Chênh Lệch', 'value' => 'row.DiffCount', 'width' => '13%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'Tỉ Lệ Thay Đổi (%)', 'value' => 'row.DiffPercent', 'width' => '13%', 'align' => 'right', 'format' => 'percent'],
                ],
                'customRows' => [[
                    'id' => 'dk13_total', 'scope' => 'table',
                    'cells' => [
                        ['type' => 'text', 'content' => 'Tổng Cộng', 'colspan' => 2, 'align' => 'right'],
                        ['type' => 'binding', 'binding' => 'aggregate.rows.sum.NumGuestCurrent', 'format' => 'number'],
                        ['type' => 'binding', 'binding' => 'aggregate.rows.sum.NumGuestCompare', 'format' => 'number'],
                        ['type' => 'binding', 'binding' => 'aggregate.rows.sum.DiffCount', 'format' => 'number'],
                        ['type' => 'text', 'content' => '—', 'align' => 'center'],
                    ],
                ]],
            ]],
            'footer' => [],
        ];
    }

    public function comparisonTableHtml(): string
    {
        return <<<'HTML'
<table class="dk13-table">
  <colgroup>
    <col style="width:34%"><col style="width:21%"><col style="width:14%"><col style="width:14%"><col style="width:17%">
  </colgroup>
  <thead>
    <tr>
      <th rowspan="2">Quốc Tịch</th>
      <th rowspan="2">Số Lượt Khách Lưu Trú</th>
      <th colspan="2">So Với Kỳ Đối Chiếu</th>
      <th rowspan="2">Ghi Chú</th>
    </tr>
    <tr><th>Tăng</th><th>Giảm</th></tr>
  </thead>
  <tbody>
    <tr class="pms-detail-row" data-source="rows">
      <td class="left" data-pms-value-type="string">{{row.Nationality}}</td>
      <td class="num" data-pms-value-type="number">{{row.NumGuestCurrent|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.IncreaseCount|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.DecreaseCount|number}}</td>
      <td></td>
    </tr>
  </tbody>
  <tfoot>
    <tr class="report-total-row">
      <td class="left">Tổng Số</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.NumGuestCurrent|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.IncreaseCount|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.DecreaseCount|number}}</td>
      <td></td>
    </tr>
  </tfoot>
</table>
HTML;
    }

    public function comparisonTableBlock(): array
    {
        $counts = [
            ['header' => 'Số Lượt Khách Lưu Trú', 'value' => 'row.NumGuestCurrent', 'width' => '21%'],
            ['header' => 'Tăng', 'value' => 'row.IncreaseCount', 'width' => '14%'],
            ['header' => 'Giảm', 'value' => 'row.DecreaseCount', 'width' => '14%'],
        ];
        $countColumns = array_map(static fn ($column) => $column + ['align' => 'right', 'format' => 'number', 'headerStyle' => ['textAlign' => 'center']], $counts);
        $totals = array_map(static fn ($column) => [
            'type' => 'binding', 'binding' => 'aggregate.rows.sum.'.substr($column['value'], 4),
            'format' => 'number', 'align' => 'right',
        ], $counts);

        return [
            'id' => 'dk13_table', 'type' => 'table', 'dataSource' => 'rows', 'tableType' => 'dynamic', 'tableStyle' => 'grid',
            'tableClassName' => 'dk13-table', 'hasTwoTierHeader' => true,
            'topHeader' => [
                ['label' => '', 'colspan' => 2, 'align' => 'center'],
                ['label' => 'So Với Kỳ Đối Chiếu', 'colspan' => 2, 'align' => 'center'],
                ['label' => '', 'colspan' => 1, 'align' => 'center'],
            ],
            'columns' => [
                ['header' => 'Quốc Tịch', 'value' => 'row.Nationality', 'width' => '34%', 'align' => 'left', 'headerStyle' => ['textAlign' => 'center']],
                ...$countColumns,
                ['header' => 'Ghi Chú', 'value' => 'row.Remarks', 'width' => '17%', 'align' => 'left', 'headerStyle' => ['textAlign' => 'center']],
            ],
            'customRows' => [[
                'id' => 'dk13_total', 'scope' => 'table',
                'cells' => [
                    ['type' => 'text', 'content' => 'Tổng Số', 'align' => 'left'],
                    ...$totals,
                    ['type' => 'text', 'content' => ''],
                ],
            ]],
        ];
    }

    public function css(): string
    {
        return <<<'CSS'
/* pms-number-format:legacy-comma */
body { font-family: Roboto, Arial, sans-serif; font-size: 12px; color: #0f172a; margin: 0; }
.hotel-header { display: grid; grid-template-columns: 175px 1fr; align-items: center; min-height: 60px; }
.hotel-logo img { max-width: 120px; max-height: 55px; object-fit: contain; }
.hotel-information { text-align: right; line-height: 1.6; }
.header-divider { margin: 4px 0 10px; border: 0; border-top: 1px solid #cbd5e1; }
h1 { margin: 0; text-align: center; font-size: 16px; font-weight: 700; }
.period { margin: 6px 0 12px; text-align: center; }
.dk13-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
.dk13-table th, .dk13-table td { border: 1px solid #cbd5e1; padding: 5px 6px; vertical-align: middle; overflow-wrap: anywhere; }
.dk13-table th { background: #e2e8f0; color: #1e293b; text-align: center; font-weight: 600; }
.dk13-table td.center { text-align: center; }
.dk13-table td.left { text-align: left; }
.dk13-table td.right { text-align: right; font-weight: 600; }
.dk13-table td.num { text-align: right; white-space: nowrap; }
.dk13-table tfoot td { background: #f8fafc; font-weight: 600; }
.grand-total { margin-top: 8px; text-align: right; }
@media print { thead { display: table-header-group; } tr { break-inside: avoid; } }
CSS;
    }

    public function render(array $data, ?TemplateRendererService $renderer = null): string
    {
        $renderer ??= new TemplateRendererService();
        $d = $this->definition();
        return $renderer->render($this->html(), $this->css(), $data, array_intersect_key($d, array_flip(['page_size', 'page_orientation', 'margin_top', 'margin_bottom', 'margin_left', 'margin_right'])));
    }
};
