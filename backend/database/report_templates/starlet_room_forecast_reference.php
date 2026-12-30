<?php

use App\Services\TemplateRendererService;

return new class
{
    public function definition(): array
    {
        return [
            'report' => 'STARLET_ROOM_FORECAST_REFERENCE',
            'name' => 'Dự báo công suất & doanh thu phòng (Starlet) - Mẫu chuẩn',
            'page_size' => 'A4',
            'page_orientation' => 'landscape',
            'margin_top' => 6,
            'margin_bottom' => 6,
            'margin_left' => 4,
            'margin_right' => 4,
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
  <h1>BÁO CÁO DỰ BÁO PHÒNG &amp; DOANH THU (MẪU STARLET)</h1>
  <p class="period"><b>Từ Ngày:</b> {{parameters.p_from_date}} &nbsp; ~ &nbsp; <b>Đến Ngày:</b> {{parameters.p_to_date}}</p>
</div>
<div class="report-detail-band">
<table class="starlet-table">
  <colgroup>
    <col style="width:6.5%"><col style="width:4%"><col style="width:3.5%"><col style="width:3.5%"><col style="width:4%">
    <col style="width:4%"><col style="width:3.5%"><col style="width:3.5%"><col style="width:4%"><col style="width:4.5%">
    <col style="width:4.5%"><col style="width:3.5%"><col style="width:3.5%"><col style="width:3.5%"><col style="width:3.5%">
    <col style="width:3.5%"><col style="width:3.5%"><col style="width:3.5%"><col style="width:3.5%"><col style="width:3.5%">
    <col style="width:8.5%"><col style="width:7.5%"><col style="width:7%">
  </colgroup>
  <thead>
    <tr>
      <th>Ngày</th>
      <th>Tổng Phòng</th>
      <th>OOO</th>
      <th>OOS</th>
      <th>Bán Được</th>
      <th>Đã Thuê</th>
      <th>Nội Bộ (HU)</th>
      <th>Miễn Phí</th>
      <th>Có Thu Phí</th>
      <th>Công Suất (%)</th>
      <th>CS Thu Phí (%)</th>
      <th>DEF</th>
      <th>TEN</th>
      <th>ALM</th>
      <th>Đến</th>
      <th>Đi</th>
      <th>Day Use</th>
      <th>No-Show</th>
      <th>Hủy</th>
      <th>Khách</th>
      <th>Doanh Thu Phòng</th>
      <th>Giá BQ (ARR)</th>
      <th>RevPAR</th>
    </tr>
  </thead>
  <tbody>
    <tr class="pms-detail-row" data-source="rows">
      <td class="center" data-pms-value-type="string">{{row.DateDisplay}}</td>
      <td class="num" data-pms-value-type="number">{{row.TotalRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.OutOfOrder|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.OutOfService|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.InventoryAvailable|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.OccRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.HouseUse|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.Complimentary|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.PaidOcc|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.PercentOcc|percent}}</td>
      <td class="num" data-pms-value-type="number">{{row.PercentOccPaid|percent}}</td>
      <td class="num" data-pms-value-type="number">{{row.DefRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.TenRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.AlmRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.ArrRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.DepRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.DayUseRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.NoShowRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.CancelledRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.TotalPax|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.RoomRev|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.AvgRate|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.RevPAR|number}}</td>
    </tr>
  </tbody>
  <tfoot>
    <tr class="report-total-row">
      <td class="center">Tổng Kỳ</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.TotalRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.OutOfOrder|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.OutOfService|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.InventoryAvailable|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.OccRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.HouseUse|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.Complimentary|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.PaidOcc|number}}</td>
      <td class="center" data-pms-value-type="string">—</td>
      <td class="center" data-pms-value-type="string">—</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.DefRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.TenRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.AlmRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.ArrRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.DepRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.DayUseRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.NoShowRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.CancelledRooms|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.TotalPax|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.RoomRev|number}}</td>
      <td class="center" data-pms-value-type="string">—</td>
      <td class="center" data-pms-value-type="string">—</td>
    </tr>
  </tfoot>
</table>
</div>
HTML;
    }

    public function blocks(): array
    {
        return [
            'header' => [
                ['id' => 'st_header', 'type' => 'text', 'content' => '<div class="hotel-header"><div class="hotel-logo">{{hotel.logo}}</div><div class="hotel-information"><div><b>Địa Chỉ:</b> {{hotel.address}}</div><div><b>Người Dùng:</b> {{report.generated_by}} &nbsp;&nbsp; <b>Ngày In:</b> {{report.generated_at}}</div></div></div>'],
                ['id' => 'st_div', 'type' => 'divider', 'content' => '<hr class="header-divider">'],
                ['id' => 'st_title', 'type' => 'text', 'content' => '<h1>BÁO CÁO DỰ BÁO PHÒNG &amp; DOANH THU (MẪU STARLET)</h1>', 'style' => ['textAlign' => 'center']],
                ['id' => 'st_period', 'type' => 'text', 'content' => '<p class="period"><b>Từ Ngày:</b> {{parameters.p_from_date}} &nbsp; ~ &nbsp; <b>Đến Ngày:</b> {{parameters.p_to_date}}</p>', 'style' => ['textAlign' => 'center']],
            ],
            'detail' => [[
                'id' => 'st_table', 'type' => 'table', 'dataSource' => 'rows', 'tableType' => 'dynamic', 'tableStyle' => 'grid',
                'columns' => [
                    ['header' => 'Ngày', 'value' => 'row.DateDisplay', 'width' => '6.5%', 'align' => 'center'],
                    ['header' => 'Tổng Phòng', 'value' => 'row.TotalRooms', 'width' => '4%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'OOO', 'value' => 'row.OutOfOrder', 'width' => '3.5%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'OOS', 'value' => 'row.OutOfService', 'width' => '3.5%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'Bán Được', 'value' => 'row.InventoryAvailable', 'width' => '4%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'Đã Thuê', 'value' => 'row.OccRooms', 'width' => '4%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'Nội Bộ (HU)', 'value' => 'row.HouseUse', 'width' => '3.5%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'Miễn Phí', 'value' => 'row.Complimentary', 'width' => '3.5%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'Có Thu Phí', 'value' => 'row.PaidOcc', 'width' => '4%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'Công Suất (%)', 'value' => 'row.PercentOcc', 'width' => '4.5%', 'align' => 'right', 'format' => 'percent'],
                    ['header' => 'CS Thu Phí (%)', 'value' => 'row.PercentOccPaid', 'width' => '4.5%', 'align' => 'right', 'format' => 'percent'],
                    ['header' => 'DEF', 'value' => 'row.DefRooms', 'width' => '3.5%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'TEN', 'value' => 'row.TenRooms', 'width' => '3.5%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'ALM', 'value' => 'row.AlmRooms', 'width' => '3.5%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'Đến', 'value' => 'row.ArrRooms', 'width' => '3.5%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'Đi', 'value' => 'row.DepRooms', 'width' => '3.5%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'Day Use', 'value' => 'row.DayUseRooms', 'width' => '3.5%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'No-Show', 'value' => 'row.NoShowRooms', 'width' => '3.5%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'Hủy', 'value' => 'row.CancelledRooms', 'width' => '3.5%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'Khách', 'value' => 'row.TotalPax', 'width' => '3.5%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'Doanh Thu Phòng', 'value' => 'row.RoomRev', 'width' => '8.5%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'Giá BQ (ARR)', 'value' => 'row.AvgRate', 'width' => '7.5%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'RevPAR', 'value' => 'row.RevPAR', 'width' => '7%', 'align' => 'right', 'format' => 'number'],
                ],
                'customRows' => [[
                    'id' => 'st_total', 'scope' => 'table',
                    'cells' => [
                        ['type' => 'text', 'content' => 'Tổng Kỳ', 'align' => 'center'],
                        ['type' => 'binding', 'binding' => 'aggregate.rows.sum.TotalRooms', 'format' => 'number'],
                        ['type' => 'binding', 'binding' => 'aggregate.rows.sum.OutOfOrder', 'format' => 'number'],
                        ['type' => 'binding', 'binding' => 'aggregate.rows.sum.OutOfService', 'format' => 'number'],
                        ['type' => 'binding', 'binding' => 'aggregate.rows.sum.InventoryAvailable', 'format' => 'number'],
                        ['type' => 'binding', 'binding' => 'aggregate.rows.sum.OccRooms', 'format' => 'number'],
                        ['type' => 'binding', 'binding' => 'aggregate.rows.sum.HouseUse', 'format' => 'number'],
                        ['type' => 'binding', 'binding' => 'aggregate.rows.sum.Complimentary', 'format' => 'number'],
                        ['type' => 'binding', 'binding' => 'aggregate.rows.sum.PaidOcc', 'format' => 'number'],
                        ['type' => 'text', 'content' => '—', 'align' => 'center'],
                        ['type' => 'text', 'content' => '—', 'align' => 'center'],
                        ['type' => 'binding', 'binding' => 'aggregate.rows.sum.DefRooms', 'format' => 'number'],
                        ['type' => 'binding', 'binding' => 'aggregate.rows.sum.TenRooms', 'format' => 'number'],
                        ['type' => 'binding', 'binding' => 'aggregate.rows.sum.AlmRooms', 'format' => 'number'],
                        ['type' => 'binding', 'binding' => 'aggregate.rows.sum.ArrRooms', 'format' => 'number'],
                        ['type' => 'binding', 'binding' => 'aggregate.rows.sum.DepRooms', 'format' => 'number'],
                        ['type' => 'binding', 'binding' => 'aggregate.rows.sum.DayUseRooms', 'format' => 'number'],
                        ['type' => 'binding', 'binding' => 'aggregate.rows.sum.NoShowRooms', 'format' => 'number'],
                        ['type' => 'binding', 'binding' => 'aggregate.rows.sum.CancelledRooms', 'format' => 'number'],
                        ['type' => 'binding', 'binding' => 'aggregate.rows.sum.TotalPax', 'format' => 'number'],
                        ['type' => 'binding', 'binding' => 'aggregate.rows.sum.RoomRev', 'format' => 'number'],
                        ['type' => 'text', 'content' => '—', 'align' => 'center'],
                        ['type' => 'text', 'content' => '—', 'align' => 'center'],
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
.starlet-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
.starlet-table th, .starlet-table td { border: 1px solid #cbd5e1; padding: 2px 1.5px; vertical-align: middle; overflow-wrap: anywhere; }
.starlet-table th { background: #e2e8f0; color: #1e293b; text-align: center; font-weight: 600; }
.starlet-table td.center { text-align: center; }
.starlet-table td.num { text-align: right; white-space: normal; overflow-wrap: anywhere; }
.starlet-table tfoot td { background: #f8fafc; font-weight: 600; }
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
