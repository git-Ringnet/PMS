<?php

use App\Services\TemplateRendererService;

return new class
{
    // Keep the spelling and formulas printed in the legacy LT372 reference.
    private const NOTE = <<<'HTML'
<div class="rt-note">Note (Ghi chú)<br>
-Room Revene = RM<br>
-Total OCC = Room sales + FOC + HU<br>
-ARR (w/o HU) = RM / (Total OCC - HU)<br>
-%OCC = Total OCC / Room Available</div>
HTML;

    public function definition(): array
    {
        return [
            'report' => 'ROOM_TYPE_STATISTICS_REFERENCE',
            'name' => 'Thống kê theo loại phòng - Mẫu chuẩn',
            'page_size' => 'A4',
            'page_orientation' => 'portrait',
            'margin_top' => 6,
            'margin_bottom' => 6,
            'margin_left' => 4,
            'margin_right' => 4,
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
  <h1>BÁO CÁO THỐNG KÊ THEO LOẠI PHÒNG</h1>
  <p class="period"><b>Từ Ngày:</b> {{parameters.p_from_date}} &nbsp; ~ &nbsp; <b>Đến Ngày:</b> {{parameters.p_to_date}}</p>
</div>
<table class="stats-table">
  <thead>
    <tr><th>Mã LP</th><th>Loại Phòng</th><th>Tổng Phòng</th><th>Phòng OOO</th><th>Phòng Có Thể Bán</th><th>Phòng Chiếm Dụng</th><th>Giá Phòng TB</th><th>Doanh Thu Phòng</th><th>DT Phòng (%)</th><th>Công Suất (%)</th></tr>
    <tr><th>1</th><th>2</th><th>3</th><th>4</th><th>5</th><th>6</th><th>7</th><th>8</th><th>9</th><th>10</th></tr>
  </thead>
  <tbody class="pms-grouped-rows" data-source="rows" data-group-configured="1" data-group-by="DateGroup">
    <tr class="pms-group-header date-group-row" data-group-level="0" data-group-field="DateGroup" data-group-sort="SOURCE" data-group-enabled-by="parameters.p_group_day">
      <td colspan="10" class="date-group" data-pms-value-type="string">Ngày: {{row.DateGroup}}</td>
    </tr>
    <tr class="pms-detail-row">
      <td class="center" data-pms-value-type="string">{{row.RoomTypeCode}}</td>
      <td class="center" data-pms-value-type="string">{{row.RoomType}}</td>
      <td class="num" data-pms-value-type="number">{{row.Inventory|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.OOO|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.RoomAvailable|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.NoOfNight|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.ADR|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.Rev|number}}</td>
      <td class="num" data-pms-value-type="percent">{{row.RevenuePercent|percent}}</td>
      <td class="num" data-pms-value-type="percent">{{row.OccupancyPercent|percent}}</td>
    </tr>
    <tr class="pms-group-custom-row date-total-row" data-group-level="0" data-visible-by="parameters.p_group_day">
      <td colspan="2" class="total-label">Tổng:</td>
      <td class="num" data-pms-value-type="number">{{group.sum.Inventory|number}}</td>
      <td class="num" data-pms-value-type="number">{{group.sum.OOO|number}}</td>
      <td class="num" data-pms-value-type="number">{{group.sum.RoomAvailable|number}}</td>
      <td class="num" data-pms-value-type="number">{{group.sum.NoOfNight|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.DayADR|number}}</td>
      <td class="num" data-pms-value-type="number">{{group.sum.Rev|number}}</td>
      <td class="num" data-pms-value-type="percent">{{row.DayShare|percent}}</td>
      <td class="num" data-pms-value-type="percent">{{row.DayOccupancy|percent}}</td>
    </tr>
  </tbody>
  <tfoot>
    <tr><td colspan="2" class="total-label">Tổng:</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.Inventory|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.OOO|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.RoomAvailable|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.NoOfNight|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.TotalADR|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.Rev|number}}</td>
      <td class="num" data-pms-value-type="percent">{{aggregate.rows.sum.TotalShare|percent}}</td>
      <td class="num" data-pms-value-type="percent">{{aggregate.rows.sum.TotalOccupancy|percent}}</td>
    </tr>
  </tfoot>
</table>
HTML
        . "\n" . self::NOTE;
    }

    public function blocks(): array
    {
        return [
            'header' => [
                ['id' => 'rt_header', 'type' => 'text', 'content' => '<div class="hotel-header"><div class="hotel-logo">{{hotel.logo}}</div><div class="hotel-information"><div><b>Địa Chỉ:</b> {{hotel.address}}</div><div><b>Người Dùng:</b> {{report.generated_by}} &nbsp;&nbsp; <b>Ngày In:</b> {{report.generated_at}}</div></div></div>'],
                ['id' => 'rt_div', 'type' => 'divider', 'content' => '<hr class="header-divider">'],
                ['id' => 'rt_title', 'type' => 'text', 'content' => '<h1>BÁO CÁO THỐNG KÊ THEO LOẠI PHÒNG</h1>', 'style' => ['textAlign' => 'center']],
                ['id' => 'rt_period', 'type' => 'text', 'content' => '<p class="period"><b>Từ Ngày:</b> {{parameters.p_from_date}} &nbsp; ~ &nbsp; <b>Đến Ngày:</b> {{parameters.p_to_date}}</p>', 'style' => ['textAlign' => 'center']],
            ],
            'detail' => [[
                'id' => 'rt_table', 'type' => 'table', 'dataSource' => 'rows', 'tableType' => 'dynamic', 'tableStyle' => 'grid',
                'groups' => [[
                    'id' => 'rt_date_group',
                    'field' => 'DateGroup',
                    'label' => 'Ngày: {{row.DateGroup}}',
                    'className' => 'date-group',
                    'sort' => 'SOURCE',
                    'enabledBy' => 'parameters.p_group_day',
                ]],
                'columns' => [
                    ['header' => 'Mã LP', 'value' => 'row.RoomTypeCode', 'width' => '8%', 'align' => 'center'],
                    ['header' => 'Loại Phòng', 'value' => 'row.RoomType', 'width' => '17%', 'align' => 'center'],
                    ['header' => 'Tổng Phòng', 'value' => 'row.Inventory', 'width' => '8%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'Phòng OOO', 'value' => 'row.OOO', 'width' => '7%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'Phòng Có Thể Bán', 'value' => 'row.RoomAvailable', 'width' => '9%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'Phòng Chiếm Dụng', 'value' => 'row.NoOfNight', 'width' => '9%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'Giá Phòng TB', 'value' => 'row.ADR', 'width' => '11%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'Doanh Thu Phòng', 'value' => 'row.Rev', 'width' => '13%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'DT Phòng (%)', 'value' => 'row.RevenuePercent', 'width' => '9%', 'align' => 'right', 'format' => 'percent'],
                    ['header' => 'Công Suất (%)', 'value' => 'row.OccupancyPercent', 'width' => '9%', 'align' => 'right', 'format' => 'percent'],
                ],
                'customRows' => [[
                    'id' => 'rt_total', 'scope' => 'table',
                    'cells' => [
                        ['type' => 'text', 'content' => 'Tổng:'],
                        ['type' => 'text', 'content' => ''],
                        ['type' => 'binding', 'binding' => 'aggregate.rows.sum.Inventory', 'format' => 'number'],
                        ['type' => 'binding', 'binding' => 'aggregate.rows.sum.OOO', 'format' => 'number'],
                        ['type' => 'binding', 'binding' => 'aggregate.rows.sum.RoomAvailable', 'format' => 'number'],
                        ['type' => 'binding', 'binding' => 'aggregate.rows.sum.NoOfNight', 'format' => 'number'],
                        ['type' => 'binding', 'binding' => 'aggregate.rows.sum.TotalADR', 'format' => 'number'],
                        ['type' => 'binding', 'binding' => 'aggregate.rows.sum.Rev', 'format' => 'number'],
                        ['type' => 'binding', 'binding' => 'aggregate.rows.sum.TotalShare', 'format' => 'percent'],
                        ['type' => 'binding', 'binding' => 'aggregate.rows.sum.TotalOccupancy', 'format' => 'percent'],
                    ],
                ], [
                    'id' => 'rt_day_total', 'scope' => 'group', 'level' => 0, 'visibleBy' => 'parameters.p_group_day',
                    'cells' => [
                        ['type' => 'text', 'content' => 'Tổng:'],
                        ['type' => 'text', 'content' => ''],
                        ['type' => 'binding', 'binding' => 'group.sum.Inventory', 'format' => 'number'],
                        ['type' => 'binding', 'binding' => 'group.sum.OOO', 'format' => 'number'],
                        ['type' => 'binding', 'binding' => 'group.sum.RoomAvailable', 'format' => 'number'],
                        ['type' => 'binding', 'binding' => 'group.sum.NoOfNight', 'format' => 'number'],
                        ['type' => 'binding', 'binding' => 'row.DayADR', 'format' => 'number'],
                        ['type' => 'binding', 'binding' => 'group.sum.Rev', 'format' => 'number'],
                        ['type' => 'binding', 'binding' => 'row.DayShare', 'format' => 'percent'],
                        ['type' => 'binding', 'binding' => 'row.DayOccupancy', 'format' => 'percent'],
                    ],
                ]],
            ]],
            'footer' => [
                ['id' => 'rt_note', 'type' => 'text', 'content' => self::NOTE, 'style' => ['textAlign' => 'left']],
            ],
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
.stats-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
.stats-table th, .stats-table td { border: 1px solid #cbd5e1; padding: 4px 2px; vertical-align: middle; overflow-wrap: anywhere; }
.stats-table th { background: #e2e8f0; color: #1e293b; text-align: center; font-weight: 600; }
.stats-table td.center { text-align: center; }
.stats-table td.num { text-align: right; white-space: normal; }
.stats-table tr.date-group-row td.date-group { text-align: left; font-weight: 700; background: #ffffff; padding: 5px 6px; }
.stats-table tr.date-total-row td { background: #e2e8f0; font-weight: 700; }
.stats-table td.total-label { text-align: right; font-weight: 700; padding-right: 6px; }
.stats-table tfoot td { background: #e2e8f0; font-weight: 700; }
.rt-note { margin-top: 16px; text-align: left; font-size: 12px; line-height: 1.15; font-weight: 400; page-break-inside: avoid; }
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
