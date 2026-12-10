<?php

use App\Services\TemplateRendererService;

return new class
{
    public function definition(): array
    {
        return [
            'report' => 'MANAGEMENT_REVENUE_STATISTICS_REFERENCE',
            'name' => 'Báo cáo thống kê doanh thu & công suất điều hành - Mẫu chuẩn',
            'page_size' => 'A4',
            'page_orientation' => 'portrait',
            'margin_top' => 8,
            'margin_bottom' => 8,
            'margin_left' => 8,
            'margin_right' => 8,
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
  <h1>BÁO CÁO THỐNG KÊ DOANH THU &amp; CÔNG SUẤT ĐIỀU HÀNH</h1>
  <p class="period"><b>Kỳ Chọn:</b> {{parameters.p_from_date}} ~ {{parameters.p_to_date}} &nbsp;&nbsp;|&nbsp;&nbsp; <b>Chế Độ Thuế:</b> {{parameters.p_is_not_tax}}</p>
</div>
<table class="mgmt-table">
  <colgroup>
    <col style="width:5%">
    <col style="width:19%">
    <col style="width:31%">
    <col style="width:15%">
    <col style="width:15%">
    <col style="width:15%">
  </colgroup>
  <thead>
    <tr>
      <th>STT</th>
      <th>Nhóm Chỉ Tiêu</th>
      <th>Khoản Mục Doanh Thu / Vận Hành</th>
      <th>Trong Kỳ (Selected)</th>
      <th>Lũy Kế Tháng (MTD)</th>
      <th>Lũy Kế Năm (YTD)</th>
    </tr>
  </thead>
  <tbody>
    <tr class="pms-detail-row" data-source="rows">
      <td class="center" data-pms-value-type="number">{{row.RowOrder}}</td>
      <td class="left" data-pms-value-type="string">{{row.SectionGroup}}</td>
      <td class="left" data-pms-value-type="string">{{row.ItemName}}</td>
      <td class="num" data-pms-value-type="number">{{row.SelectedAmount|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.MtdAmount|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.YtdAmount|number}}</td>
    </tr>
  </tbody>
</table>
<div class="report-footer-band"><div class="grand-total"><b>Tổng Số Chỉ Tiêu:</b> {{summary.row_count}}</div></div>
HTML;
    }

    public function blocks(): array
    {
        return [
            'header' => [
                ['id' => 'mgmt_header', 'type' => 'text', 'content' => '<div class="hotel-header"><div class="hotel-logo">{{hotel.logo}}</div><div class="hotel-information"><div><b>Địa Chỉ:</b> {{hotel.address}}</div><div><b>Người Dùng:</b> {{report.generated_by}} &nbsp;&nbsp; <b>Ngày In:</b> {{report.generated_at}}</div></div></div>'],
                ['id' => 'mgmt_div', 'type' => 'divider', 'content' => '<hr class="header-divider">'],
                ['id' => 'mgmt_title', 'type' => 'text', 'content' => '<h1>BÁO CÁO THỐNG KÊ DOANH THU &amp; CÔNG SUẤT ĐIỀU HÀNH</h1>', 'style' => ['textAlign' => 'center']],
                ['id' => 'mgmt_period', 'type' => 'text', 'content' => '<p class="period"><b>Kỳ Chọn:</b> {{parameters.p_from_date}} ~ {{parameters.p_to_date}} &nbsp;&nbsp;|&nbsp;&nbsp; <b>Chế Độ Thuế:</b> {{parameters.p_is_not_tax}}</p>', 'style' => ['textAlign' => 'center']],
            ],
            'detail' => [[
                'id' => 'mgmt_table', 'type' => 'table', 'dataSource' => 'rows', 'tableType' => 'dynamic', 'tableStyle' => 'grid',
                'columns' => [
                    ['header' => 'STT', 'value' => 'row.RowOrder', 'width' => '5%', 'align' => 'center'],
                    ['header' => 'Nhóm Chỉ Tiêu', 'value' => 'row.SectionGroup', 'width' => '19%', 'align' => 'left'],
                    ['header' => 'Khoản Mục Doanh Thu / Vận Hành', 'value' => 'row.ItemName', 'width' => '31%', 'align' => 'left'],
                    ['header' => 'Trong Kỳ (Selected)', 'value' => 'row.SelectedAmount', 'width' => '15%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'Lũy Kế Tháng (MTD)', 'value' => 'row.MtdAmount', 'width' => '15%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'Lũy Kế Năm (YTD)', 'value' => 'row.YtdAmount', 'width' => '15%', 'align' => 'right', 'format' => 'number'],
                ],
            ]],
            'footer' => [],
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
.mgmt-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
.mgmt-table th, .mgmt-table td { border: 1px solid #cbd5e1; padding: 4px 5px; vertical-align: middle; overflow-wrap: anywhere; }
.mgmt-table th { background: #e2e8f0; color: #1e293b; text-align: center; font-weight: 600; }
.mgmt-table td.center { text-align: center; }
.mgmt-table td.left { text-align: left; }
.mgmt-table td.num { text-align: right; white-space: nowrap; }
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
