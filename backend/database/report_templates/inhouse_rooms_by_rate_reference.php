<?php

return new class
{
    public function definition(): array
    {
        return [
            'code' => 'INHOUSE_ROOMS_BY_RATE',
            'report' => 'INHOUSE_ROOMS_BY_RATE_REFERENCE',
            'name' => 'Danh sách phòng ở theo giá phòng',
            'page_size' => 'A4',
            'page_orientation' => 'landscape',
            'margin_top' => 8,
            'margin_right' => 8,
            'margin_bottom' => 8,
            'margin_left' => 8,
            'version' => '1.0',
            'content_json' => $this->blocks(),
            'content_html' => $this->html(),
            'css' => $this->css(),
        ];
    }

    public function columns(): array
    {
        return [
            ['header' => 'STT', 'value' => 'row.STT', 'width' => '4%', 'align' => 'center', 'format' => null],
            ['header' => 'Mã ĐK', 'value' => 'row.BookingCode', 'width' => '8%', 'align' => 'center', 'format' => null],
            ['header' => 'Số Phòng', 'value' => 'row.RoomNumber', 'width' => '7%', 'align' => 'center', 'format' => null],
            ['header' => 'Loại Phòng', 'value' => 'row.RoomType', 'width' => '9%', 'align' => 'left', 'format' => null],
            ['header' => 'Tên Khách', 'value' => 'row.GuestName', 'width' => '15%', 'align' => 'left', 'format' => null],
            ['header' => 'Công Ty / TA', 'value' => 'row.CompanyName', 'width' => '14%', 'align' => 'left', 'format' => null],
            ['header' => 'Ngày Đến', 'value' => 'row.ArrivalDate', 'width' => '8%', 'align' => 'center', 'format' => null],
            ['header' => 'Ngày Đi', 'value' => 'row.DepartureDate', 'width' => '8%', 'align' => 'center', 'format' => null],
            ['header' => 'Đêm', 'value' => 'row.RoomNight', 'width' => '5%', 'align' => 'center', 'format' => 'number'],
            ['header' => 'Người Lớn', 'value' => 'row.Adults', 'width' => '5%', 'align' => 'center', 'format' => 'number'],
            ['header' => 'Trẻ Em', 'value' => 'row.Children', 'width' => '5%', 'align' => 'center', 'format' => 'number'],
            ['header' => 'Mã Giá', 'value' => 'row.RateCode', 'width' => '6%', 'align' => 'center', 'format' => null],
            ['header' => 'Giá Phòng', 'value' => 'row.Rate', 'width' => '6%', 'align' => 'right', 'format' => 'number'],
        ];
    }

    public function html(): string
    {
        $cols = $this->columns();
        $colgroup = '';
        $thead = '';
        $tbody = '';

        foreach ($cols as $col) {
            $colgroup .= '<col style="width:' . $col['width'] . '">';
            $thead .= '<th>' . $col['header'] . '</th>';
            $fmt = $col['format'] ? '|' . $col['format'] : '';
            $cls = $col['align'] === 'center' ? 'center' : ($col['align'] === 'right' ? 'num' : 'left');
            $type = $col['format'] ? 'number' : 'string';
            $tbody .= '<td class="' . $cls . '" data-pms-value-type="' . $type . '">{{' . $col['value'] . $fmt . '}}</td>';
        }

        return '<div class="report-header">
  <div class="hotel-header">
    <div class="hotel-logo">{{hotel.logo}}</div>
    <div class="hotel-information">
      <div><b>{{hotel.name}}</b></div>
      <div><b>Địa Chỉ:</b> {{hotel.address}}</div>
      <div><b>Người Dùng:</b> {{report.generated_by}} &nbsp;&nbsp; <b>Ngày In:</b> {{report.generated_at}}</div>
    </div>
  </div>
  <hr class="header-divider">
  <h1>DANH SÁCH PHÒNG Ở THEO GIÁ PHÒNG</h1>
  <p class="period"><b>Từ Ngày:</b> {{parameters.p_from_date}} &nbsp; ~ &nbsp; <b>Đến Ngày:</b> {{parameters.p_to_date}} &nbsp;|&nbsp; <b>Giá Phòng ≤:</b> {{parameters.p_max_rate|number}}</p>
</div>
<table class="rate-rooms-table">
  <colgroup>' . $colgroup . '</colgroup>
  <thead><tr>' . $thead . '</tr></thead>
  <tbody><tr class="pms-detail-row" data-source="rows">' . $tbody . '</tr></tbody>
  <tfoot>
    <tr class="report-total-row">
      <td colspan="8" class="right">Tổng Cộng ({{summary.row_count}} dòng)</td>
      <td class="center" data-pms-value-type="number">{{aggregate.rows.sum.RoomNight|number}}</td>
      <td class="center" data-pms-value-type="number">{{aggregate.rows.sum.Adults|number}}</td>
      <td class="center" data-pms-value-type="number">{{aggregate.rows.sum.Children|number}}</td>
      <td></td>
      <td class="num" data-pms-value-type="number">{{aggregate.rows.sum.Rate|number}}</td>
    </tr>
  </tfoot>
</table>';
    }

    public function blocks(): array
    {
        return [
            'header' => [
                ['id' => 'irbr_header', 'type' => 'text', 'content' => '<div class="hotel-header"><div class="hotel-logo">{{hotel.logo}}</div><div class="hotel-information"><div><b>{{hotel.name}}</b></div><div><b>Địa Chỉ:</b> {{hotel.address}}</div><div><b>Người Dùng:</b> {{report.generated_by}} &nbsp;&nbsp; <b>Ngày In:</b> {{report.generated_at}}</div></div></div>'],
                ['id' => 'irbr_div', 'type' => 'divider', 'content' => '<hr class="header-divider">'],
                ['id' => 'irbr_title', 'type' => 'text', 'content' => '<h1>DANH SÁCH PHÒNG Ở THEO GIÁ PHÒNG</h1>', 'style' => ['textAlign' => 'center']],
                ['id' => 'irbr_period', 'type' => 'text', 'content' => '<p class="period"><b>Từ Ngày:</b> {{parameters.p_from_date}} &nbsp; ~ &nbsp; <b>Đến Ngày:</b> {{parameters.p_to_date}} &nbsp;|&nbsp; <b>Giá Phòng ≤:</b> {{parameters.p_max_rate|number}}</p>', 'style' => ['textAlign' => 'center']],
            ],
            'detail' => [[
                'id' => 'irbr_table',
                'type' => 'table',
                'dataSource' => 'rows',
                'tableType' => 'dynamic',
                'tableStyle' => 'grid',
                'tableClassName' => 'rate-rooms-table',
                'columns' => $this->columns(),
                'customRows' => [[
                    'id' => 'irbr_total',
                    'scope' => 'table',
                    'cells' => [
                        ['type' => 'text', 'content' => 'Tổng Cộng ({{summary.row_count}} dòng)', 'colspan' => 8, 'align' => 'right'],
                        ['type' => 'binding', 'binding' => 'aggregate.rows.sum.RoomNight', 'format' => 'number', 'align' => 'center'],
                        ['type' => 'binding', 'binding' => 'aggregate.rows.sum.Adults', 'format' => 'number', 'align' => 'center'],
                        ['type' => 'binding', 'binding' => 'aggregate.rows.sum.Children', 'format' => 'number', 'align' => 'center'],
                        ['type' => 'text', 'content' => ''],
                        ['type' => 'binding', 'binding' => 'aggregate.rows.sum.Rate', 'format' => 'number', 'align' => 'right'],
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
body { font-family: Roboto, Arial, sans-serif; font-size: 11px; color: #0f172a; margin: 0; }
.hotel-header { display: grid; grid-template-columns: 175px 1fr; align-items: center; min-height: 55px; }
.hotel-logo img { max-width: 120px; max-height: 50px; object-fit: contain; }
.hotel-information { text-align: right; line-height: 1.5; font-size: 10px; }
.header-divider { margin: 4px 0 10px; border: 0; border-top: 1px solid #cbd5e1; }
h1 { margin: 0; text-align: center; font-size: 16px; font-weight: 700; }
.period { margin: 6px 0 10px; text-align: center; font-size: 10.5px; }
.rate-rooms-table { width: 100%; border-collapse: collapse; table-layout: fixed; font-size: 10px; }
.rate-rooms-table th, .rate-rooms-table td { border: 1px solid #cbd5e1; padding: 4px 3px; vertical-align: middle; overflow-wrap: anywhere; }
.rate-rooms-table th { background: #e2e8f0; color: #1e293b; text-align: center; font-weight: 600; }
.rate-rooms-table td.center { text-align: center; }
.rate-rooms-table td.left { text-align: left; }
.rate-rooms-table td.right { text-align: right; font-weight: 600; }
.rate-rooms-table td.num { text-align: right; white-space: nowrap; }
.rate-rooms-table tfoot td { background: #f8fafc; font-weight: 600; }
@media print { thead { display: table-header-group; } tr { break-inside: avoid; } }
CSS;
    }
};
