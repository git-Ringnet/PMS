<?php

use App\Services\TemplateRendererService;

return new class
{
    public function definition(): array
    {
        return [
            'report' => 'BOOKING_LOG_BY_TIME_REFERENCE',
            'name' => 'Nhật ký đặt phòng theo thời gian - Mẫu chuẩn',
            'page_size' => 'A4',
            'page_orientation' => 'landscape',
            'margin_top' => 6,
            'margin_bottom' => 6,
            'margin_left' => 5,
            'margin_right' => 5,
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
  <h1>NHẬT KÝ ĐẶT PHÒNG THEO THỜI GIAN</h1>
  <p class="period"><b>Từ Ngày:</b> {{parameters.p_start_date}} &nbsp; ~ &nbsp; <b>Đến Ngày:</b> {{parameters.p_end_date}}</p>
</div>
<table class="bklog-table">
  <colgroup>
    <col style="width:3%"><col style="width:6%"><col style="width:7%"><col style="width:5%"><col style="width:8%">
    <col style="width:10%"><col style="width:4%"><col style="width:6%"><col style="width:6%"><col style="width:6%">
    <col style="width:4%"><col style="width:4%"><col style="width:3%"><col style="width:8%"><col style="width:7%">
    <col style="width:7%"><col style="width:6%">
  </colgroup>
  <thead>
    <tr>
      <th>STT</th>
      <th>Nhân Viên</th>
      <th>Thời Gian Đặt</th>
      <th>Mã ĐP</th>
      <th>Tên Đoàn / Khách</th>
      <th>Công Ty / TA</th>
      <th>Loại</th>
      <th>Trạng Thái</th>
      <th>Ngày Đến</th>
      <th>Ngày Đi</th>
      <th>Phòng/Đêm</th>
      <th>Khách</th>
      <th>Ăn Sáng</th>
      <th>Loại Phòng</th>
      <th>Số Phòng</th>
      <th>Giá BQ (ARR)</th>
      <th>Tổng Tiền Phòng</th>
    </tr>
  </thead>
  <tbody>
    <tr class="pms-detail-row" data-source="rows">
      <td class="center" data-pms-value-type="number">{{row.STT}}</td>
      <td class="center" data-pms-value-type="string">{{row.Clerk}}</td>
      <td class="center" data-pms-value-type="string">{{row.ReservationTime}}</td>
      <td class="center" data-pms-value-type="string">{{row.BookingID}}</td>
      <td class="left" data-pms-value-type="string">{{row.GroupName}}</td>
      <td class="left" data-pms-value-type="string">{{row.CompanyName}}</td>
      <td class="center" data-pms-value-type="string">{{row.StatusBooking}}</td>
      <td class="center" data-pms-value-type="string">{{row.Status}}</td>
      <td class="center" data-pms-value-type="string">{{row.ARV}}</td>
      <td class="center" data-pms-value-type="string">{{row.DEPT}}</td>
      <td class="center" data-pms-value-type="string">{{row.Rms}}</td>
      <td class="num" data-pms-value-type="number">{{row.Gst|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.Breakfast|number}}</td>
      <td class="left" data-pms-value-type="string">{{row.RoomType}}</td>
      <td class="left" data-pms-value-type="string">{{row.RoomAssigned}}</td>
      <td class="num" data-pms-value-type="number">{{row.ARR|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.TLLRev|number}}</td>
    </tr>
  </tbody>
  <tfoot>
    <tr class="report-total-row">
      <td colspan="11" class="right">Tổng Cộng ({{summary.row_count}} lượt đặt)</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.Gst|number}}</td>
      <td colspan="3"></td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.ARR|number}}</td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.TLLRev|number}}</td>
    </tr>
  </tfoot>
</table>
HTML;
    }

    public function blocks(): array
    {
        return [
            'header' => [
                ['id' => 'bklog_header', 'type' => 'text', 'content' => '<div class="hotel-header"><div class="hotel-logo">{{hotel.logo}}</div><div class="hotel-information"><div><b>Địa Chỉ:</b> {{hotel.address}}</div><div><b>Người Dùng:</b> {{report.generated_by}} &nbsp;&nbsp; <b>Ngày In:</b> {{report.generated_at}}</div></div></div>'],
                ['id' => 'bklog_div', 'type' => 'divider', 'content' => '<hr class="header-divider">'],
                ['id' => 'bklog_title', 'type' => 'text', 'content' => '<h1>NHẬT KÝ ĐẶT PHÒNG THEO THỜI GIAN</h1>', 'style' => ['textAlign' => 'center']],
                ['id' => 'bklog_period', 'type' => 'text', 'content' => '<p class="period"><b>Từ Ngày:</b> {{parameters.p_start_date}} &nbsp; ~ &nbsp; <b>Đến Ngày:</b> {{parameters.p_end_date}}</p>', 'style' => ['textAlign' => 'center']],
            ],
            'detail' => [[
                'id' => 'bklog_table', 'type' => 'table', 'dataSource' => 'rows', 'tableType' => 'dynamic', 'tableStyle' => 'grid',
                'columns' => [
                    ['header' => 'STT', 'value' => 'row.STT', 'width' => '3%', 'align' => 'center'],
                    ['header' => 'Nhân Viên', 'value' => 'row.Clerk', 'width' => '6%', 'align' => 'center'],
                    ['header' => 'Thời Gian Đặt', 'value' => 'row.ReservationTime', 'width' => '7%', 'align' => 'center'],
                    ['header' => 'Mã ĐP', 'value' => 'row.BookingID', 'width' => '5%', 'align' => 'center'],
                    ['header' => 'Tên Đoàn / Khách', 'value' => 'row.GroupName', 'width' => '8%', 'align' => 'left'],
                    ['header' => 'Công Ty / TA', 'value' => 'row.CompanyName', 'width' => '10%', 'align' => 'left'],
                    ['header' => 'Loại', 'value' => 'row.StatusBooking', 'width' => '4%', 'align' => 'center'],
                    ['header' => 'Trạng Thái', 'value' => 'row.Status', 'width' => '6%', 'align' => 'center'],
                    ['header' => 'Ngày Đến', 'value' => 'row.ARV', 'width' => '6%', 'align' => 'center'],
                    ['header' => 'Ngày Đi', 'value' => 'row.DEPT', 'width' => '6%', 'align' => 'center'],
                    ['header' => 'Phòng/Đêm', 'value' => 'row.Rms', 'width' => '4%', 'align' => 'center'],
                    ['header' => 'Khách', 'value' => 'row.Gst', 'width' => '4%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'Ăn Sáng', 'value' => 'row.Breakfast', 'width' => '3%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'Loại Phòng', 'value' => 'row.RoomType', 'width' => '8%', 'align' => 'left'],
                    ['header' => 'Số Phòng', 'value' => 'row.RoomAssigned', 'width' => '7%', 'align' => 'left'],
                    ['header' => 'Giá BQ (ARR)', 'value' => 'row.ARR', 'width' => '7%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'Tổng Tiền Phòng', 'value' => 'row.TLLRev', 'width' => '6%', 'align' => 'right', 'format' => 'number'],
                ],
                'customRows' => [[
                    'id' => 'bklog_total', 'scope' => 'table',
                    'cells' => [
                        ['type' => 'text', 'content' => 'Tổng Cộng ({{summary.row_count}} lượt đặt)', 'colspan' => 11, 'align' => 'right'],
                        ['type' => 'binding', 'binding' => 'aggregate.rows.sum.Gst', 'format' => 'number'],
                        ['type' => 'text', 'content' => '', 'colspan' => 3],
                        ['type' => 'binding', 'binding' => 'aggregate.rows.sum.ARR', 'format' => 'number'],
                        ['type' => 'binding', 'binding' => 'aggregate.rows.sum.TLLRev', 'format' => 'number'],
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
.bklog-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
.bklog-table th, .bklog-table td { border: 1px solid #cbd5e1; padding: 4px 3px; vertical-align: middle; overflow-wrap: anywhere; }
.bklog-table th { background: #e2e8f0; color: #1e293b; text-align: center; font-weight: 600; }
.bklog-table td.center { text-align: center; }
.bklog-table td.left { text-align: left; }
.bklog-table td.right { text-align: right; font-weight: 600; }
.bklog-table td.num { text-align: right; white-space: nowrap; }
.bklog-table tfoot td { background: #f8fafc; font-weight: 600; }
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
