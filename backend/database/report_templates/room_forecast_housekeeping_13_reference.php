<?php

return new class
{
    public function definition(): array
    {
        return [
            'code' => 'ROOM_FORECAST',
            'report' => 'ROOM_FORECAST_HOUSEKEEPING_13',
            'name' => 'Báo cáo dự đoán bán phòng (Buồng phòng - 13 cột)',
            'page_size' => 'A4',
            'page_orientation' => 'landscape',
            'margin_top' => 10,
            'margin_right' => 10,
            'margin_bottom' => 8,
            'margin_left' => 10,
            'version' => '1.0',
            'content_json' => $this->blocks(),
            'content_html' => $this->html(),
            'css' => $this->css(),
        ];
    }

    public function columns(): array
    {
        return [
            ['header' => "Ngày\n(1)", 'value' => 'row.Date', 'width' => '10%', 'align' => 'center', 'format' => null, 'className' => 'date'],
            ['header' => "P.Đi\n(2)", 'value' => 'row.DepRooms', 'width' => '7%', 'align' => 'right', 'format' => 'number', 'total' => 'aggregate.rows.sum.DepRooms'],
            ['header' => "K.Đi\n(3)", 'value' => 'row.DepAdult', 'width' => '7%', 'align' => 'right', 'format' => 'number', 'total' => 'aggregate.rows.sum.DepAdult'],
            ['header' => "P.Đến\n(4)", 'value' => 'row.ArrRooms', 'width' => '7%', 'align' => 'right', 'format' => 'number', 'total' => 'aggregate.rows.sum.ArrRooms'],
            ['header' => "K.Đến\n(5)", 'value' => 'row.ArrAdult', 'width' => '7%', 'align' => 'right', 'format' => 'number', 'total' => 'aggregate.rows.sum.ArrAdult'],
            ['header' => "P.Ở\n(6)", 'value' => 'row.OccRooms', 'width' => '7%', 'align' => 'right', 'format' => 'number', 'total' => 'aggregate.rows.sum.OccRooms'],
            ['header' => "K.Ở\n(7)", 'value' => 'row.OccAdult', 'width' => '7%', 'align' => 'right', 'format' => 'number', 'total' => 'aggregate.rows.sum.OccAdult'],
            ['header' => "Nội bộ\n(8)", 'value' => 'row.HouseUse', 'width' => '7%', 'align' => 'right', 'format' => 'number', 'total' => 'aggregate.rows.sum.HouseUse'],
            ['header' => "Phòng MP\n(9)", 'value' => 'row.FOCAll', 'width' => '8%', 'align' => 'right', 'format' => 'number', 'total' => 'aggregate.rows.sum.FOCAll'],
            ['header' => "P.Bán\n(10)", 'value' => 'row.RoomSales', 'width' => '7%', 'align' => 'right', 'format' => 'number', 'total' => 'aggregate.rows.sum.RoomSales'],
            ['header' => "Phòng có thể bán\n(11)", 'value' => 'row.RoomAvible', 'width' => '9%', 'align' => 'right', 'format' => 'number', 'total' => 'aggregate.rows.sum.RoomAvible'],
            ['header' => "Công suất\n(12)", 'value' => 'row.PercentOccupancy', 'width' => '8%', 'align' => 'right', 'format' => 'percent', 'total' => 'aggregate.rows.avg.PercentOccupancy'],
            ['header' => "Công suất (w/o HU,FOC)\n(13)", 'value' => 'row.PercentOccupancy1', 'width' => '9%', 'align' => 'right', 'format' => 'percent', 'total' => 'aggregate.rows.avg.PercentOccupancy1'],
        ];
    }

    public function html(): string
    {
        $cols = $this->columns();
        $colgroup = '';
        $thead = '';
        $tbody = '';
        $tfoot = '<td class="total-label">Tổng Cộng</td>';

        foreach ($cols as $idx => $col) {
            $colgroup .= '<col style="width:' . $col['width'] . '">';
            $thead .= '<th>' . str_replace("\n", '<br>', $col['header']) . '</th>';
            $fmt = $col['format'] ? '|' . $col['format'] : '';
            $cls = trim(($col['className'] ?? '') . ($col['align'] === 'center' ? ' center' : ''));
            $type = $col['format'] ? 'number' : 'string';
            $tbody .= '<td' . ($cls ? ' class="' . $cls . '"' : '') . ' data-pms-value-type="' . $type . '">{{' . $col['value'] . $fmt . '}}</td>';
            if ($idx > 0) {
                $tfoot .= '<td data-pms-value-type="number">{{' . $col['total'] . '|' . $col['format'] . '}}</td>';
            }
        }

        return '<div class="report-header-band">
  <div class="report-header-grid">
    <div class="hotel-logo">{{hotel.logo}}</div>
    <div class="hotel-information">
      <div><b>{{hotel.name}}</b></div>
      <div><b>Địa chỉ:</b> {{hotel.address}}</div>
      <div><b>Nhân viên:</b> {{report.generated_by}} &nbsp;&nbsp;&nbsp;&nbsp; <b>Ngày:</b> {{report.generated_at}}</div>
    </div>
  </div>
  <div class="header-divider"></div>
  <h1>BÁO CÁO DỰ ĐOÁN BÁN PHÒNG</h1>
  <p class="period"><b>Ngày:</b> {{parameters.p_from_date}} &nbsp; ~ &nbsp; {{parameters.p_to_date}}</p>
</div>
<table class="room-forecast-table">
  <colgroup>' . $colgroup . '</colgroup>
  <thead><tr>' . $thead . '</tr></thead>
  <tbody><tr class="pms-detail-row" data-source="rows">' . $tbody . '</tr></tbody>
  <tfoot><tr class="report-total-row">' . $tfoot . '</tr></tfoot>
</table>
<div class="signatures">
  <span>Trưởng bộ phận buồng phòng</span>
  <span>Lễ Tân Trưởng</span>
</div>';
    }

    public function blocks(): array
    {
        $cols = array_map(fn (array $col) => [
            'header' => $col['header'],
            'value' => $col['value'],
            'width' => $col['width'],
            'align' => $col['align'],
            ...($col['format'] ? ['format' => $col['format']] : []),
        ], $this->columns());

        $totalCells = [['type' => 'text', 'content' => 'Tổng Cộng', 'align' => 'center']];
        foreach (array_slice($this->columns(), 1) as $col) {
            $totalCells[] = ['type' => 'binding', 'binding' => $col['total'], 'format' => $col['format'], 'align' => 'right'];
        }

        return [
            'header' => [
                ['id' => 'rf_hk_header', 'type' => 'text', 'content' => '<div class="report-header-grid"><div class="hotel-logo">{{hotel.logo}}</div><div class="hotel-information"><div><b>{{hotel.name}}</b></div><div><b>Địa chỉ:</b> {{hotel.address}}</div><div><b>Nhân viên:</b> {{report.generated_by}} &nbsp;&nbsp;&nbsp;&nbsp; <b>Ngày:</b> {{report.generated_at}}</div></div></div>'],
                ['id' => 'rf_hk_div', 'type' => 'divider', 'content' => '<div class="header-divider"></div>'],
                ['id' => 'rf_hk_title', 'type' => 'text', 'content' => '<h1>BÁO CÁO DỰ ĐOÁN BÁN PHÒNG</h1>', 'style' => ['textAlign' => 'center', 'fontWeight' => 'bold', 'fontSize' => '18px']],
                ['id' => 'rf_hk_period', 'type' => 'text', 'content' => '<p class="period"><b>Ngày:</b> {{parameters.p_from_date}} &nbsp; ~ &nbsp; {{parameters.p_to_date}}</p>', 'style' => ['textAlign' => 'center']],
            ],
            'detail' => [[
                'id' => 'room_forecast_hk_table',
                'type' => 'table',
                'dataSource' => 'rows',
                'tableType' => 'dynamic',
                'tableStyle' => 'grid',
                'tableClassName' => 'room-forecast-table',
                'columns' => $cols,
                'customRows' => [[
                    'id' => 'room_forecast_hk_total',
                    'scope' => 'table',
                    'cells' => $totalCells,
                ]],
            ]],
            'footer' => [[
                'id' => 'rf_hk_signatures',
                'type' => 'columns',
                'columns' => [
                    ['width' => '50%', 'blocks' => [['type' => 'text', 'content' => '<p style="text-align:center;font-weight:bold;">Trưởng bộ phận buồng phòng</p>']]],
                    ['width' => '50%', 'blocks' => [['type' => 'text', 'content' => '<p style="text-align:center;font-weight:bold;">Lễ Tân Trưởng</p>']]],
                ],
            ]],
        ];
    }

    public function css(): string
    {
        return <<<'CSS'
/* pms-number-format:legacy-comma */
body { font-family: Roboto, Arial, Helvetica, sans-serif; color: #111111; font-size: 10px; line-height: 1.3; }
.report-header-grid { display: flex; justify-content: space-between; align-items: flex-start; min-height: 50px; }
.hotel-logo img { max-height: 55px; max-width: 190px; object-fit: contain; }
.hotel-information { text-align: right; font-size: 10px; line-height: 1.5; }
.header-divider { border-top: 1px solid #111111; margin: 4px 0 10px; }
.report-header-band h1 { font-size: 18px; text-align: center; margin: 6px 0 4px; font-weight: bold; color: #111111; }
.period { text-align: center; font-size: 10px; margin: 2px 0 12px; color: #111111; font-weight: bold; }
.room-forecast-table { width: 100%; border-collapse: collapse; table-layout: fixed; font-size: 9.5px; line-height: 1.25; }
.room-forecast-table th, .room-forecast-table td { border: 1px solid #aeb5c0; padding: 4px 3px; vertical-align: middle; overflow-wrap: anywhere; }
.room-forecast-table thead th { background: #dee2ed; text-align: center; font-weight: bold; white-space: normal; }
.room-forecast-table td { text-align: right; }
.room-forecast-table td.date { color: #16a34a; font-weight: bold; text-align: center; }
.room-forecast-table tfoot td { background: #dee2ed; font-weight: bold; }
.room-forecast-table .total-label { text-align: center; }
.signatures { display: flex; justify-content: space-around; margin-top: 30px; font-size: 11px; font-weight: bold; }
@media print { thead { display: table-header-group; } tr { break-inside: avoid; } }
CSS;
    }
};
