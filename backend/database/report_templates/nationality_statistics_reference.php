<?php

use App\Services\TemplateRendererService;

return new class
{
    public function definition(): array
    {
        return [
            'report' => 'NATIONALITY_STATISTICS_REFERENCE',
            'name' => 'Báo cáo thống kê theo quốc tịch - Mẫu chuẩn',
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
  <h1>BÁO CÁO THỐNG KÊ THEO QUỐC TỊCH</h1>
  <p class="period"><b>Từ Ngày:</b> {{parameters.p_from_date}} &nbsp; ~ &nbsp; <b>Đến Ngày:</b> {{parameters.p_to_date}}</p>
</div>
<table class="nationality-table">
  <colgroup>
    <col style="width:6%">
    <col style="width:12%">
    <col style="width:28%">
    <col style="width:9%">
    <col style="width:10%">
    <col style="width:8%">
    <col style="width:8%">
    <col style="width:7%">
    <col style="width:6%">
    <col style="width:6%">
  </colgroup>
  <thead>
    <tr>
      <th>STT</th>
      <th>Mã Quốc Gia</th>
      <th>Tên Quốc Gia / Tỉnh Thành</th>
      <th>Số Lượt Khách</th>
      <th>Số Đêm Khách</th>
      <th>Nam</th>
      <th>Nữ</th>
      <th>Khác</th>
      <th>Số Phòng</th>
      <th>Tỉ Lệ Đêm (%)</th>
    </tr>
  </thead>
  <tbody>
    <tr class="pms-detail-row" data-source="rows">
      <td class="center" data-pms-value-type="number">{{row.STT}}</td>
      <td class="center" data-pms-value-type="string">{{row.NationalityCode}}</td>
      <td class="left" data-pms-value-type="string">{{row.FirstNameNationality}}</td>
      <td class="num" data-pms-value-type="number">{{row.Quantity|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.GuestNight|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.Male|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.Female|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.Other|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.Room|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.PerGuestNight|percent}}</td>
    </tr>
  </tbody>
  <tfoot>
    <tr class="report-total-row">
      <td colspan="3" class="right">Tổng Cộng</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.Quantity|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.GuestNight|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.Male|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.Female|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.Other|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.Room|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.PerGuestNight|percent}}</td>
    </tr>
  </tfoot>
</table>
<div class="report-footer-band"><div class="grand-total"><b>Tổng Số Dòng:</b> {{summary.row_count}}</div></div>
HTML;
    }

    public function blocks(): array
    {
        return [
            'header' => [
                ['id' => 'nat_stat_header', 'type' => 'text', 'content' => '<div class="hotel-header"><div class="hotel-logo">{{hotel.logo}}</div><div class="hotel-information"><div><b>Địa Chỉ:</b> {{hotel.address}}</div><div><b>Người Dùng:</b> {{report.generated_by}} &nbsp;&nbsp; <b>Ngày In:</b> {{report.generated_at}}</div></div></div>'],
                ['id' => 'nat_stat_div', 'type' => 'divider', 'content' => '<hr class="header-divider">'],
                ['id' => 'nat_stat_title', 'type' => 'text', 'content' => '<h1>BÁO CÁO THỐNG KÊ THEO QUỐC TỊCH</h1>', 'style' => ['textAlign' => 'center']],
                ['id' => 'nat_stat_period', 'type' => 'text', 'content' => '<p class="period"><b>Từ Ngày:</b> {{parameters.p_from_date}} &nbsp; ~ &nbsp; <b>Đến Ngày:</b> {{parameters.p_to_date}}</p>', 'style' => ['textAlign' => 'center']],
            ],
            'detail' => [[
                'id' => 'nat_stat_table', 'type' => 'table', 'dataSource' => 'rows', 'tableType' => 'dynamic', 'tableStyle' => 'grid',
                'columns' => [
                    ['header' => 'STT', 'value' => 'row.STT', 'width' => '6%', 'align' => 'center'],
                    ['header' => 'Mã Quốc Gia', 'value' => 'row.NationalityCode', 'width' => '12%', 'align' => 'center'],
                    ['header' => 'Tên Quốc Gia / Tỉnh Thành', 'value' => 'row.FirstNameNationality', 'width' => '28%', 'align' => 'left'],
                    ['header' => 'Số Lượt Khách', 'value' => 'row.Quantity', 'width' => '9%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'Số Đêm Khách', 'value' => 'row.GuestNight', 'width' => '10%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'Nam', 'value' => 'row.Male', 'width' => '8%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'Nữ', 'value' => 'row.Female', 'width' => '8%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'Khác', 'value' => 'row.Other', 'width' => '7%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'Số Phòng', 'value' => 'row.Room', 'width' => '6%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'Tỉ Lệ Đêm (%)', 'value' => 'row.PerGuestNight', 'width' => '6%', 'align' => 'right', 'format' => 'percent'],
                ],
                'customRows' => [[
                    'id' => 'nat_stat_total', 'scope' => 'table',
                    'cells' => [
                        ['type' => 'text', 'content' => 'Tổng Cộng', 'colspan' => 3, 'align' => 'right'],
                        ['type' => 'binding', 'binding' => 'aggregate.rows.sum.Quantity', 'format' => 'number'],
                        ['type' => 'binding', 'binding' => 'aggregate.rows.sum.GuestNight', 'format' => 'number'],
                        ['type' => 'binding', 'binding' => 'aggregate.rows.sum.Male', 'format' => 'number'],
                        ['type' => 'binding', 'binding' => 'aggregate.rows.sum.Female', 'format' => 'number'],
                        ['type' => 'binding', 'binding' => 'aggregate.rows.sum.Other', 'format' => 'number'],
                        ['type' => 'binding', 'binding' => 'aggregate.rows.sum.Room', 'format' => 'number'],
                        ['type' => 'binding', 'binding' => 'aggregate.rows.sum.PerGuestNight', 'format' => 'percent'],
                    ],
                ]],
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
.nationality-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
.nationality-table th, .nationality-table td { border: 1px solid #cbd5e1; padding: 5px 4px; vertical-align: middle; overflow-wrap: anywhere; }
.nationality-table th { background: #e2e8f0; color: #1e293b; text-align: center; font-weight: 600; }
.nationality-table td.center { text-align: center; }
.nationality-table td.left { text-align: left; }
.nationality-table td.right { text-align: right; font-weight: 600; }
.nationality-table td.num { text-align: right; white-space: nowrap; }
.nationality-table tfoot td { background: #f8fafc; font-weight: 600; }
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
