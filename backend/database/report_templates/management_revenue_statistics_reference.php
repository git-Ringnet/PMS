<?php

use App\Services\Reports\ManagementRevenueStatisticsDataAdapter;
use App\Services\TemplateRendererService;

return new class
{
    public function definition(): array
    {
        return [
            'report' => 'MANAGEMENT_REVENUE_STATISTICS_REFERENCE',
            'name' => 'Báo cáo thống kê doanh thu & công suất điều hành - Mẫu chuẩn',
            'page_size' => 'A4',
            'page_orientation' => 'landscape',
            'margin_top' => 8,
            'margin_bottom' => 8,
            'margin_left' => 6,
            'margin_right' => 6,
            'version' => '1.1',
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
  <p class="period"><b>Kỳ Chọn:</b> {{parameters.p_from_date}} ~ {{parameters.p_to_date}} &nbsp;&nbsp;|&nbsp;&nbsp; <b>Chế Độ Thuế:</b> {{tax_mode_label}}</p>
</div>
<div class="report-detail-band">{{horizontal_table_html}}</div>
<div class="report-footer-band"><div class="grand-total" data-pms-keep-together="1"><b>Tổng Số Chỉ Tiêu:</b> {{summary.row_count}}</div></div>
HTML;
    }

    public function blocks(): array
    {
        return [
            'header' => [
                ['id' => 'mgmt_header', 'type' => 'text', 'content' => '<div class="hotel-header"><div class="hotel-logo">{{hotel.logo}}</div><div class="hotel-information"><div><b>Địa Chỉ:</b> {{hotel.address}}</div><div><b>Người Dùng:</b> {{report.generated_by}} &nbsp;&nbsp; <b>Ngày In:</b> {{report.generated_at}}</div></div></div>'],
                ['id' => 'mgmt_div', 'type' => 'divider', 'content' => '<hr class="header-divider">'],
                ['id' => 'mgmt_title', 'type' => 'text', 'content' => '<h1>BÁO CÁO THỐNG KÊ DOANH THU &amp; CÔNG SUẤT ĐIỀU HÀNH</h1>', 'style' => ['textAlign' => 'center']],
                ['id' => 'mgmt_period', 'type' => 'text', 'content' => '<p class="period"><b>Kỳ Chọn:</b> {{parameters.p_from_date}} ~ {{parameters.p_to_date}} &nbsp;&nbsp;|&nbsp;&nbsp; <b>Chế Độ Thuế:</b> {{tax_mode_label}}</p>', 'style' => ['textAlign' => 'center']],
            ],
            'detail' => [[
                'id' => 'mgmt_table_html',
                'type' => 'text',
                'content' => '{{horizontal_table_html}}',
            ]],
            'footer' => [[
                'id' => 'mgmt_footer',
                'type' => 'text',
                'content' => '<div class="report-footer-band"><div class="grand-total" data-pms-keep-together="1"><b>Tổng Số Chỉ Tiêu:</b> {{summary.row_count}}</div></div>',
            ]],
        ];
    }

    public function css(): string
    {
        return <<<'CSS'
/* pms-number-format:en-us-decimal */
body { font-family: Roboto, "DejaVu Sans", sans-serif; font-size: 12px; color: #000000D9; margin: 0; }
.hotel-header { display: grid; grid-template-columns: 175px 1fr; align-items: center; min-height: 60px; }
.hotel-logo img { max-width: 120px; max-height: 55px; object-fit: contain; }
.hotel-information { text-align: right; line-height: 1.6; font-size: 12px; }
.header-divider { margin: 4px 0 10px; border: 0; border-top: 1px solid #cbd5e1; }
h1 { margin: 0; text-align: center; font-size: 16px; font-weight: 700; }
.period { margin: 6px 0 12px; text-align: center; font-size: 12px; }
.mgmt-table { width: 100%; table-layout: fixed; border-collapse: collapse; font-size: 12px; margin-top: 0; margin-bottom: 0; }
.mgmt-chunk-title { page-break-after: avoid; break-after: avoid; font-size: 12px; font-weight: 600; margin: 10px 0 4px; }
.mgmt-table th, .mgmt-table td { border: 1px solid #cbd5e1; padding: 4px 5px; vertical-align: middle; overflow-wrap: anywhere; }
.mgmt-table th { background: #e2e8f0; color: #000000D9; text-align: center; font-weight: 600; font-size: 12px; }
.mgmt-table td.center { text-align: center; }
.mgmt-table td.left { text-align: left; }
.mgmt-table td.num { text-align: right; white-space: nowrap; }
.mgmt-table tr.pms-group-header td { background: #eef2f7; font-weight: 600; }
.mgmt-table tr.report-total-row td { background: #f8fafc; font-weight: 600; }
.grand-total { margin-top: 8px; text-align: right; font-size: 12px; }
@media print { thead { display: table-header-group; } tr { break-inside: avoid; } }
CSS;
    }

    public function render(array $data, ?TemplateRendererService $renderer = null): string
    {
        $renderer ??= new TemplateRendererService();
        if (! isset($data['horizontal_table_html'])) {
            $data = (new ManagementRevenueStatisticsDataAdapter())->adapt($data);
        }
        $d = $this->definition();
        return $renderer->render($this->html(), $this->css(), $data, array_intersect_key($d, array_flip(['page_size', 'page_orientation', 'margin_top', 'margin_bottom', 'margin_left', 'margin_right'])));
    }
};
