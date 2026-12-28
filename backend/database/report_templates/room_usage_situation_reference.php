<?php

return new class
{
    public function definition(): array
    {
        return [
            'code' => 'ROOM_USAGE_SITUATION',
            'report' => 'ROOM_USAGE_SITUATION_REFERENCE',
            'name' => 'Báo cáo tình hình sử dụng phòng',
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
            ['header' => 'Ngày', 'value' => 'row.ReportDate', 'width' => '9%', 'align' => 'center', 'format' => null, 'total' => null],
            ['header' => 'Tổng Phòng', 'value' => 'row.TotalRooms', 'width' => '7%', 'align' => 'right', 'format' => 'number', 'total' => 'aggregate.rows.sum.TotalRooms'],
            ['header' => 'Khóa OOO', 'value' => 'row.OooRooms', 'width' => '6%', 'align' => 'right', 'format' => 'number', 'total' => 'aggregate.rows.sum.OooRooms'],
            ['header' => 'Khóa OOS', 'value' => 'row.OosRooms', 'width' => '6%', 'align' => 'right', 'format' => 'number', 'total' => 'aggregate.rows.sum.OosRooms'],
            ['header' => 'Bán Được', 'value' => 'row.AvailableRooms', 'width' => '7%', 'align' => 'right', 'format' => 'number', 'total' => 'aggregate.rows.sum.AvailableRooms'],
            ['header' => 'Đến (KH)', 'value' => 'row.PlanArrRooms', 'width' => '6%', 'align' => 'right', 'format' => 'number', 'total' => 'aggregate.rows.sum.PlanArrRooms'],
            ['header' => 'Đến (TT)', 'value' => 'row.ActArrRooms', 'width' => '6%', 'align' => 'right', 'format' => 'number', 'total' => 'aggregate.rows.sum.ActArrRooms'],
            ['header' => 'Đi (KH)', 'value' => 'row.PlanDepRooms', 'width' => '6%', 'align' => 'right', 'format' => 'number', 'total' => 'aggregate.rows.sum.PlanDepRooms'],
            ['header' => 'Đi (TT)', 'value' => 'row.ActDepRooms', 'width' => '6%', 'align' => 'right', 'format' => 'number', 'total' => 'aggregate.rows.sum.ActDepRooms'],
            ['header' => 'Đêm Ở', 'value' => 'row.OccRooms', 'width' => '6%', 'align' => 'right', 'format' => 'number', 'total' => 'aggregate.rows.sum.OccRooms'],
            ['header' => 'Day Use', 'value' => 'row.DayUseRooms', 'width' => '6%', 'align' => 'right', 'format' => 'number', 'total' => 'aggregate.rows.sum.DayUseRooms'],
            ['header' => 'Nội Bộ', 'value' => 'row.HouseUseRooms', 'width' => '6%', 'align' => 'right', 'format' => 'number', 'total' => 'aggregate.rows.sum.HouseUseRooms'],
            ['header' => 'Miễn Phí', 'value' => 'row.FocRooms', 'width' => '6%', 'align' => 'right', 'format' => 'number', 'total' => 'aggregate.rows.sum.FocRooms'],
            ['header' => 'Khách Ở', 'value' => 'row.OccGuests', 'width' => '6%', 'align' => 'right', 'format' => 'number', 'total' => 'aggregate.rows.sum.OccGuests'],
            ['header' => 'Còn Trống', 'value' => 'row.VacantRooms', 'width' => '6%', 'align' => 'right', 'format' => 'number', 'total' => 'aggregate.rows.sum.VacantRooms'],
            ['header' => 'Công Suất (%)', 'value' => 'row.OccupancyRate', 'width' => '5%', 'align' => 'right', 'format' => 'percent', 'total' => 'aggregate.rows.avg.OccupancyRate'],
        ];
    }

    public function html(): string
    {
        $cols = $this->columns();
        $colgroup = '';
        $thead = '';
        $tbody = '';
        $tfoot = '<td class="total-label">Tổng / TB</td>';

        foreach ($cols as $idx => $col) {
            $colgroup .= '<col style="width:' . $col['width'] . '">';
            $thead .= '<th>' . $col['header'] . '</th>';
            $fmt = $col['format'] ? '|' . $col['format'] : '';
            $cls = $col['align'] === 'center' ? 'center' : 'num';
            $type = $col['format'] ? 'number' : 'string';
            $tbody .= '<td class="' . $cls . '" data-pms-value-type="' . $type . '">{{' . $col['value'] . $fmt . '}}</td>';
            if ($idx > 0) {
                $tfoot .= '<td class="num" data-pms-value-type="number">{{' . $col['total'] . '|' . $col['format'] . '}}</td>';
            }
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
  <h1>BÁO CÁO TÌNH HÌNH SỬ DỤNG PHÒNG</h1>
  <p class="period"><b>Từ Ngày:</b> {{parameters.p_from_date}} &nbsp; ~ &nbsp; <b>Đến Ngày:</b> {{parameters.p_to_date}}</p>
</div>
<table class="usage-table">
  <colgroup>' . $colgroup . '</colgroup>
  <thead><tr>' . $thead . '</tr></thead>
  <tbody><tr class="pms-detail-row" data-source="rows">' . $tbody . '</tr></tbody>
  <tfoot><tr class="report-total-row">' . $tfoot . '</tr></tfoot>
</table>
<p class="note"><b>Ghi chú:</b> Không tính phòng nội bộ (Is_internal = 1) và phòng ảo. KH: Kế hoạch; TT: Thực tế.</p>';
    }

    public function blocks(): array
    {
        $totalCells = [['type' => 'text', 'content' => 'Tổng / TB', 'align' => 'center']];
        foreach (array_slice($this->columns(), 1) as $col) {
            $totalCells[] = ['type' => 'binding', 'binding' => $col['total'], 'format' => $col['format'], 'align' => 'right'];
        }

        return [
            'header' => [
                ['id' => 'rus_header', 'type' => 'text', 'content' => '<div class="hotel-header"><div class="hotel-logo">{{hotel.logo}}</div><div class="hotel-information"><div><b>{{hotel.name}}</b></div><div><b>Địa Chỉ:</b> {{hotel.address}}</div><div><b>Người Dùng:</b> {{report.generated_by}} &nbsp;&nbsp; <b>Ngày In:</b> {{report.generated_at}}</div></div></div>'],
                ['id' => 'rus_div', 'type' => 'divider', 'content' => '<hr class="header-divider">'],
                ['id' => 'rus_title', 'type' => 'text', 'content' => '<h1>BÁO CÁO TÌNH HÌNH SỬ DỤNG PHÒNG</h1>', 'style' => ['textAlign' => 'center']],
                ['id' => 'rus_period', 'type' => 'text', 'content' => '<p class="period"><b>Từ Ngày:</b> {{parameters.p_from_date}} &nbsp; ~ &nbsp; <b>Đến Ngày:</b> {{parameters.p_to_date}}</p>', 'style' => ['textAlign' => 'center']],
            ],
            'detail' => [[
                'id' => 'rus_table',
                'type' => 'table',
                'dataSource' => 'rows',
                'tableType' => 'dynamic',
                'tableStyle' => 'grid',
                'tableClassName' => 'usage-table',
                'columns' => array_map(fn (array $col) => [
                    'header' => $col['header'],
                    'value' => $col['value'],
                    'width' => $col['width'],
                    'align' => $col['align'],
                    ...($col['format'] ? ['format' => $col['format']] : []),
                ], $this->columns()),
                'customRows' => [[
                    'id' => 'rus_total',
                    'scope' => 'table',
                    'cells' => $totalCells,
                ]],
            ]],
            'footer' => [
                ['id' => 'rus_note', 'type' => 'text', 'content' => '<p class="note"><b>Ghi chú:</b> Không tính phòng nội bộ (Is_internal = 1) và phòng ảo. KH: Kế hoạch; TT: Thực tế.</p>'],
            ],
        ];
    }

    public function css(): string
    {
        return <<<'CSS'
/* pms-number-format:legacy-comma */
body { font-family: Roboto, Arial, sans-serif; font-size: 10px; color: #0f172a; margin: 0; }
.hotel-header { display: grid; grid-template-columns: 175px 1fr; align-items: center; min-height: 55px; }
.hotel-logo img { max-width: 120px; max-height: 50px; object-fit: contain; }
.hotel-information { text-align: right; line-height: 1.5; font-size: 10px; }
.header-divider { margin: 4px 0 10px; border: 0; border-top: 1px solid #cbd5e1; }
h1 { margin: 0; text-align: center; font-size: 16px; font-weight: 700; }
.period { margin: 6px 0 10px; text-align: center; font-size: 10.5px; }
.usage-table { width: 100%; border-collapse: collapse; table-layout: fixed; font-size: 9.5px; }
.usage-table th, .usage-table td { border: 1px solid #cbd5e1; padding: 4px 3px; vertical-align: middle; overflow-wrap: anywhere; }
.usage-table th { background: #e2e8f0; color: #1e293b; text-align: center; font-weight: 600; }
.usage-table td.center { text-align: center; font-weight: 600; }
.usage-table td.num { text-align: right; white-space: nowrap; }
.usage-table tfoot td { background: #f8fafc; font-weight: 600; }
.usage-table .total-label { text-align: center; }
.note { margin-top: 8px; font-size: 9.5px; color: #334155; }
@media print { thead { display: table-header-group; } tr { break-inside: avoid; } }
CSS;
    }
};
