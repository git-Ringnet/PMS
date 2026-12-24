<?php

use Illuminate\Support\Facades\DB;

return new class
{
    public function apply(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        $def = $this->definition();
        DB::table('templates')->where('report', 'ROOM_MOVES_STANDARD')->update([
            'page_size' => $def['page_size'],
            'page_orientation' => $def['page_orientation'],
            'margin_top' => $def['margin_top'],
            'margin_right' => $def['margin_right'],
            'margin_bottom' => $def['margin_bottom'],
            'margin_left' => $def['margin_left'],
            'content_json' => json_encode($def['content_json'], JSON_UNESCAPED_UNICODE),
            'content_html' => $def['content_html'],
            'css' => $def['css'],
            'updated_at' => now(),
        ]);
    }

    public function definition(): array
    {
        return [
            'report' => 'ROOM_MOVES_STANDARD',
            'page_size' => 'A4',
            'page_orientation' => 'landscape',
            'margin_top' => 6,
            'margin_right' => 5,
            'margin_bottom' => 6,
            'margin_left' => 5,
            'content_json' => [
                'header' => $this->header(),
                'detail' => $this->detail(),
                'footer' => $this->footer(),
            ],
            'content_html' => $this->html(),
            'css' => $this->css(),
        ];
    }

    private function header(): array
    {
        $baseStyle = [
            'textAlign' => 'left',
            'fontSize' => '13px',
            'paddingTop' => '0px',
            'paddingBottom' => '0px',
            'paddingLeft' => '0px',
            'paddingRight' => '0px',
            'marginTop' => '0px',
            'marginBottom' => '0px',
            'color' => '#1e293b',
            'fontWeight' => 'normal',
            'whiteSpace' => 'normal',
            'backgroundColor' => '',
            'borderSide' => 'all',
            'borderStyle' => 'none',
            'borderWidth' => '0px',
            'borderColor' => '#cbd5e1',
            'borderRadius' => '0px',
        ];

        return [
            [
                'id' => 'room_moves_header_band',
                'type' => 'columns',
                'style' => array_merge($baseStyle, ['paddingTop' => '5px', 'paddingBottom' => '5px', 'marginTop' => '10px', 'marginBottom' => '10px']),
                'columns' => [
                    [
                        'width' => '30%',
                        'blocks' => [[
                            'id' => 'room_moves_logo',
                            'type' => 'text',
                            'content' => '<div class="hotel-logo" style="min-height: 58px;">{{hotel.logo}}</div>',
                            'style' => array_merge($baseStyle, ['fontSize' => '14px', 'marginLeft' => '20px']),
                        ]],
                    ],
                    [
                        'width' => '70%',
                        'blocks' => [[
                            'id' => 'room_moves_hotel_information',
                            'type' => 'text',
                            'content' => '<div class="hotel-information"><div><b>Địa chỉ:</b> {{hotel.address}}</div><div><b>Người Dùng:</b> {{report.generated_by}} &nbsp; <b>Ngày:</b> {{report.generated_at}}</div></div>',
                            'style' => array_merge($baseStyle, ['textAlign' => 'right', 'fontSize' => '12px']),
                        ]],
                    ],
                ],
            ],
            [
                'id' => 'room_moves_divider',
                'type' => 'divider',
                'content' => '<hr class="header-divider">',
                'style' => array_merge($baseStyle, ['marginBottom' => '6px']),
            ],
            [
                'id' => 'room_moves_title',
                'type' => 'text',
                'content' => '<h1>BÁO CÁO CHUYỂN PHÒNG</h1>',
                'style' => array_merge($baseStyle, ['textAlign' => 'center', 'fontSize' => '18px', 'fontWeight' => 'bold']),
            ],
            [
                'id' => 'room_moves_period',
                'type' => 'text',
                'content' => '<p class="period"><b>Ngày:</b> {{parameters.p_from_date}} ~ {{parameters.p_to_date}}</p>',
                'style' => array_merge($baseStyle, ['textAlign' => 'center', 'fontSize' => '12px', 'marginTop' => '4px', 'marginBottom' => '14px']),
            ],
        ];
    }

    private function detail(): array
    {
        return [[
            'id' => 'room_moves_table',
            'type' => 'table',
            'dataSource' => 'rows',
            'tableType' => 'dynamic',
            'tableStyle' => 'grid',
            'columns' => $this->columns(),
            'customRows' => [[
                'id' => 'room_moves_total_row',
                'enabledBy' => '',
                'scope' => 'table',
                'level' => 0,
                'className' => 'report-total-row',
                'cells' => [
                    ['id' => 'total_label', 'type' => 'text', 'content' => 'Tổng số lượt chuyển:', 'colspan' => 4, 'align' => 'right', 'style' => ['fontWeight' => 'bold', 'backgroundColor' => '#f8fafc']],
                    ['id' => 'total_count', 'type' => 'binding', 'binding' => 'aggregate.rows.count', 'colspan' => 1, 'align' => 'center', 'style' => ['fontWeight' => 'bold', 'backgroundColor' => '#f8fafc']],
                    ['id' => 'total_spacer', 'type' => 'text', 'content' => '', 'colspan' => 9, 'align' => 'left', 'style' => ['backgroundColor' => '#f8fafc']],
                ],
            ]],
        ]];
    }

    private function footer(): array
    {
        return [];
    }

    private function columns(): array
    {
        return [
            ['header' => 'STT', 'value' => 'row.STT', 'width' => '3.5%', 'align' => 'center'],
            ['header' => 'Mã ĐK', 'value' => 'row.BookingCode', 'width' => '6.5%'],
            ['header' => 'Tên Khách', 'value' => 'row.Guest', 'width' => '11%'],
            ['header' => 'Ngày Đến', 'value' => 'row.ArrivalDate', 'width' => '7%', 'align' => 'center'],
            ['header' => 'Phòng', 'value' => 'row.Room', 'width' => '5%', 'align' => 'center'],
            ['header' => 'Loại Phòng', 'value' => 'row.RoomType', 'width' => '6.5%', 'align' => 'center'],
            ['header' => 'Giá Phòng', 'value' => 'row.Rate', 'format' => 'number', 'width' => '7.5%', 'align' => 'right'],
            ['header' => 'Ngày Chuyển', 'value' => 'row.ArrivalDate1', 'width' => '7%', 'align' => 'center'],
            ['header' => 'Phòng Chuyển', 'value' => 'row.Room1', 'width' => '5.5%', 'align' => 'center'],
            ['header' => 'BK Chuyển', 'value' => 'row.BookingCode1', 'width' => '6.5%', 'align' => 'center'],
            ['header' => 'Loại Phòng', 'value' => 'row.RoomType1', 'width' => '6.5%', 'align' => 'center'],
            ['header' => 'Giá Phòng', 'value' => 'row.Rate1', 'format' => 'number', 'width' => '7.5%', 'align' => 'right'],
            ['header' => 'Người Dùng', 'value' => 'row.Username', 'width' => '7%'],
            ['header' => 'Lý Do', 'value' => 'row.Reason', 'width' => '13%'],
        ];
    }

    private function html(): string
    {
        return <<<'HTML'
<div class="report-header-band">
<style>.pms-template-block-room_moves_header_band, .pms-template-block-room_moves_header_band * { font-size: 13px !important; }</style>
<div id="room_moves_header_band" class="pms-template-block-room_moves_header_band" style="text-align: left; font-size: 13px; padding-top: 5px; padding-bottom: 5px; padding-left: 0px; padding-right: 0px; margin-top: 10px; margin-bottom: 10px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <table style="width: 100%; border: none; border-collapse: collapse; margin: 0; padding: 0;">
    <tr style="border: none;">
      <td style="width: 30%; border: none; padding: 0; vertical-align: top;" data-pms-value-type="string" data-pms-xl-mig="015500">
<style>.pms-template-block-room_moves_logo, .pms-template-block-room_moves_logo * { font-size: 14px !important; }</style>
<div id="room_moves_logo" class="pms-template-block-room_moves_logo" style="text-align: left; font-size: 14px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 0px; margin-bottom: 0px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px; margin-left: 20px">
  <div class="hotel-logo" style="min-height: 58px;">{{hotel.logo}}</div>
</div>
      </td>
      <td style="width: 70%; border: none; padding: 0; vertical-align: top;" data-pms-value-type="string" data-pms-xl-mig="015500">
<style>.pms-template-block-room_moves_hotel_information, .pms-template-block-room_moves_hotel_information * { font-size: 12px !important; }</style>
<div id="room_moves_hotel_information" class="pms-template-block-room_moves_hotel_information" style="text-align: right; font-size: 12px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 0px; margin-bottom: 0px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <div class="hotel-information"><div><b>Địa chỉ:</b> {{hotel.address}}</div><div><b>Người Dùng:</b> {{report.generated_by}} &nbsp; <b>Ngày:</b> {{report.generated_at}}</div></div>
</div>
      </td>
    </tr>
  </table>
</div>
<style>.pms-template-block-room_moves_divider, .pms-template-block-room_moves_divider * { font-size: 13px !important; }</style>
<div id="room_moves_divider" class="pms-template-block-room_moves_divider" style="text-align: left; font-size: 13px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 0px; margin-bottom: 6px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <hr class="header-divider">
</div>
<style>.pms-template-block-room_moves_title, .pms-template-block-room_moves_title * { font-size: 18px !important; }</style>
<div id="room_moves_title" class="pms-template-block-room_moves_title" style="text-align: center; font-size: 18px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 0px; margin-bottom: 0px; color: #1e293b; font-weight: bold; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <h1>BÁO CÁO CHUYỂN PHÒNG</h1>
</div>
<style>.pms-template-block-room_moves_period, .pms-template-block-room_moves_period * { font-size: 12px !important; }</style>
<div id="room_moves_period" class="pms-template-block-room_moves_period" style="text-align: center; font-size: 12px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 4px; margin-bottom: 14px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <p class="period"><b>Ngày:</b> {{parameters.p_from_date}} ~ {{parameters.p_to_date}}</p>
</div>
</div>
<div class="report-detail-band">
<table class="room-moves-table">
<colgroup><col style="width:3.5%"><col style="width:6.5%"><col style="width:11%"><col style="width:7%"><col style="width:5%"><col style="width:6.5%"><col style="width:7.5%"><col style="width:7%"><col style="width:5.5%"><col style="width:6.5%"><col style="width:6.5%"><col style="width:7.5%"><col style="width:7%"><col style="width:13%"></colgroup>
<thead><tr><th>STT</th><th>Mã ĐK</th><th>Tên Khách</th><th>Ngày Đến</th><th>Phòng</th><th>Loại Phòng</th><th>Giá Phòng</th><th>Ngày Chuyển</th><th>Phòng Chuyển</th><th>BK Chuyển</th><th>Loại Phòng</th><th>Giá Phòng</th><th>Người Dùng</th><th>Lý Do</th></tr></thead>
<tbody><tr class="pms-detail-row" data-source="rows"><td data-pms-value-type="number" data-pms-xl-mig="015500">{{row.STT}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.BookingCode}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.Guest}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.ArrivalDate}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.Room}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.RoomType}}</td><td data-pms-value-type="number" data-pms-xl-mig="015500">{{row.Rate|number}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.ArrivalDate1}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.Room1}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.BookingCode1}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.RoomType1}}</td><td data-pms-value-type="number" data-pms-xl-mig="015500">{{row.Rate1|number}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.Username}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.Reason}}</td></tr></tbody>
<tfoot><tr class="pms-custom-row report-total-row"><td colspan="4" class="total-label" style="text-align:right;font-weight:bold;background:#f8fafc">Tổng số lượt chuyển:</td><td class="total-value" style="text-align:center;font-weight:bold;background:#f8fafc" data-pms-value-type="number" data-pms-xl-mig="015500">{{aggregate.rows.count}}</td><td colspan="9" style="background:#f8fafc"></td></tr></tfoot>
</table>
</div>
HTML;
    }

    private function css(): string
    {
        return <<<'CSS'
/* pms-number-format:legacy-comma */
/* pms-xl-css:015500 */
body { color: #111; font-family: Arial, Helvetica, sans-serif; font-size: 9px; }
.hotel-header { display: grid; grid-template-columns: 175px 1fr; align-items: center; min-height: 65px; }
.hotel-logo { display: flex; align-items: center; min-height: 55px; }
.hotel-logo img { max-width: 120px; max-height: 55px; object-fit: contain; }
.hotel-information { line-height: 1.8; }
hr { margin: 0 0 10px; border: 0; border-top: 1px solid #111; }
h1 { margin: 0; text-align: center; font-size: 18px; }
.period { margin: 8px 0 12px; text-align: center; }
.room-moves-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
.room-moves-table th, .room-moves-table td { border: 1px solid #c7cdd6; padding: 4px 3px; line-height: 1.15; overflow-wrap: anywhere; }
.room-moves-table th { background: #d9e1ec; text-align: center; }
.room-moves-table tbody td:nth-child(1), .room-moves-table tbody td:nth-child(4), .room-moves-table tbody td:nth-child(5), .room-moves-table tbody td:nth-child(6), .room-moves-table tbody td:nth-child(8), .room-moves-table tbody td:nth-child(9), .room-moves-table tbody td:nth-child(10), .room-moves-table tbody td:nth-child(11), .room-moves-table tbody td:nth-child(13) { text-align: center; }
.room-moves-table tbody td:nth-child(7), .room-moves-table tbody td:nth-child(12) { text-align: right; white-space: nowrap; }
.room-moves-table .report-total-row td { background: #f8fafc; font-weight: 700; }
.room-moves-table .report-total-row .total-label { text-align: right !important; }
.room-moves-table .report-total-row .total-value { text-align: center !important; }
@media print { thead { display: table-header-group; } tr { break-inside: avoid; } }
CSS;
    }
};
