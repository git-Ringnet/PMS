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
        DB::table('templates')
            ->where('report', 'DUE_OUT_ROOMS_STANDARD')
            ->update([
                'name' => 'Danh sách phòng Due Out - Mẫu tham chiếu legacy',
                'page_size' => $def['page_size'],
                'page_orientation' => $def['page_orientation'],
                'margin_top' => $def['margin_top'],
                'margin_bottom' => $def['margin_bottom'],
                'margin_left' => $def['margin_left'],
                'margin_right' => $def['margin_right'],
                'content_json' => json_encode($def['content_json'], JSON_UNESCAPED_UNICODE),
                'content_html' => $def['content_html'],
                'css' => $def['css'],
                'version' => '1.0',
                'updated_at' => now(),
            ]);
    }

    public function definition(): array
    {
        return [
            'report' => 'DUE_OUT_ROOMS_STANDARD',
            'page_size' => 'A4',
            'page_orientation' => 'landscape',
            'margin_top' => 6,
            'margin_right' => 5,
            'margin_bottom' => 6,
            'margin_left' => 5,
            'content_json' => $this->blocks(),
            'content_html' => $this->html(),
            'css' => $this->css(),
        ];
    }

    private function blocks(): array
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
            'header' => [
                [
                    'id' => 'due_out_rooms_header_band',
                    'type' => 'columns',
                    'style' => array_merge($baseStyle, ['paddingTop' => '5px', 'paddingBottom' => '5px', 'marginTop' => '10px', 'marginBottom' => '10px']),
                    'columns' => [
                        [
                            'width' => '30%',
                            'blocks' => [[
                                'id' => 'due_out_rooms_logo',
                                'type' => 'text',
                                'content' => '<div class="hotel-logo" style="min-height: 58px;">{{hotel.logo}}</div>',
                                'style' => array_merge($baseStyle, ['fontSize' => '14px', 'marginLeft' => '20px']),
                            ]],
                        ],
                        [
                            'width' => '70%',
                            'blocks' => [[
                                'id' => 'due_out_rooms_hotel_information',
                                'type' => 'text',
                                'content' => '<div class="hotel-information"><div><b>Địa chỉ:</b> {{hotel.address}}</div><div><b>Người Dùng:</b> {{report.generated_by}} &nbsp; <b>Ngày:</b> {{report.generated_at}}</div></div>',
                                'style' => array_merge($baseStyle, ['textAlign' => 'right', 'fontSize' => '12px']),
                            ]],
                        ],
                    ],
                ],
                [
                    'id' => 'due_out_rooms_divider',
                    'type' => 'divider',
                    'content' => '<hr class="header-divider">',
                    'style' => array_merge($baseStyle, ['marginBottom' => '6px']),
                ],
                [
                    'id' => 'due_out_rooms_title',
                    'type' => 'text',
                    'content' => '<h1>DANH SÁCH PHÒNG DUE OUT</h1>',
                    'style' => array_merge($baseStyle, ['textAlign' => 'center', 'fontSize' => '18px', 'fontWeight' => 'bold']),
                ],
                [
                    'id' => 'due_out_rooms_period',
                    'type' => 'text',
                    'content' => '<p class="report-period"><b>Ngày:</b><span>{{parameters.p_from_date}}</span><b>~</b><span>{{parameters.p_to_date}}</span></p>',
                    'style' => array_merge($baseStyle, ['textAlign' => 'center', 'fontSize' => '12px', 'marginTop' => '4px', 'marginBottom' => '14px']),
                ],
            ],
            'detail' => [
                [
                    'id' => 'due_out_table',
                    'type' => 'table',
                    'dataSource' => 'rows',
                    'tableType' => 'dynamic',
                    'tableStyle' => 'grid',
                    'isNew' => false,
                    'groupBy' => 'DepartureDateGroup',
                    'groupHeader' => '<td colspan="12" class="date-row">Ngày: {{row.DepartureDateGroup}}</td>',
                    'groupFooter' => '<td colspan="2" class="total-label">Tổng Theo Ngày</td><td class="total-value">{{group.distinct.RentalRoomId}}</td><td colspan="5"></td><td class="total-value">{{group.sum.RoomNight}}</td><td class="total-value">{{group.sum.ExtraBed}}</td><td class="total-value">{{group.sum.Adult}} / {{group.sum.Child}}</td><td></td>',
                    'columns' => $this->columns(),
                    'customRows' => [[
                        'id' => 'due_out_period_total_row',
                        'enabledBy' => 'aggregate.rows.count',
                        'scope' => 'table',
                        'level' => 0,
                        'className' => 'report-total-row',
                        'cells' => [
                            ['id' => 'total_label', 'type' => 'text', 'content' => 'Tổng Giai Đoạn', 'colspan' => 2, 'align' => 'right', 'style' => ['fontWeight' => 'bold', 'backgroundColor' => '#f8fafc']],
                            ['id' => 'total_rooms', 'type' => 'binding', 'binding' => 'aggregate.rows.distinct_count.RentalRoomId', 'format' => 'number', 'colspan' => 1, 'align' => 'center', 'style' => ['fontWeight' => 'bold', 'backgroundColor' => '#f8fafc']],
                            ['id' => 'total_spacer', 'type' => 'text', 'content' => '', 'colspan' => 5, 'align' => 'left', 'style' => ['backgroundColor' => '#f8fafc']],
                            ['id' => 'total_nights', 'type' => 'binding', 'binding' => 'aggregate.rows.sum.RoomNight', 'format' => 'number', 'colspan' => 1, 'align' => 'center', 'style' => ['fontWeight' => 'bold', 'backgroundColor' => '#f8fafc']],
                            ['id' => 'total_extra_bed', 'type' => 'binding', 'binding' => 'aggregate.rows.sum.ExtraBed', 'format' => 'number', 'colspan' => 1, 'align' => 'center', 'style' => ['fontWeight' => 'bold', 'backgroundColor' => '#f8fafc']],
                            ['id' => 'total_guests', 'type' => 'text', 'content' => '{{aggregate.rows.sum.Adult|number}} / {{aggregate.rows.sum.Child|number}}', 'colspan' => 1, 'align' => 'center', 'style' => ['fontWeight' => 'bold', 'backgroundColor' => '#f8fafc']],
                            ['id' => 'total_note', 'type' => 'text', 'content' => '', 'colspan' => 1, 'align' => 'left', 'style' => ['backgroundColor' => '#f8fafc']],
                        ],
                    ]],
                    'tableClassName' => 'due-out-table',
                    'style' => ['fontSize' => '10.5px', 'marginTop' => '4px', 'marginBottom' => '0px'],
                ],
            ],
            'footer' => [],
        ];
    }

    private function columns(): array
    {
        return [
            ['header' => 'STT', 'value' => 'row.STT', 'width' => '4%', 'align' => 'center'],
            ['header' => 'Mã ĐK', 'value' => 'row.BookingCode', 'width' => '7%', 'align' => 'center'],
            ['header' => 'Tên Khách', 'value' => 'row.GuestName', 'width' => '15%', 'align' => 'left'],
            ['header' => 'Công Ty', 'value' => 'row.Company', 'width' => '12%', 'align' => 'left'],
            ['header' => 'Phòng', 'value' => 'row.Room', 'width' => '6%', 'align' => 'center'],
            ['header' => 'Loại Phòng', 'value' => 'row.RoomType', 'width' => '8%', 'align' => 'center'],
            ['header' => 'Ngày Đến', 'value' => 'row.ArrivalDate', 'width' => '11%', 'align' => 'center'],
            ['header' => 'Ngày Đi', 'value' => 'row.DepartureDate', 'width' => '11%', 'align' => 'center'],
            ['header' => 'Đêm', 'value' => 'row.RoomNight', 'width' => '5%', 'align' => 'center'],
            ['header' => 'TG', 'value' => 'row.ExtraBed', 'width' => '5%', 'align' => 'center'],
            ['header' => 'N.Lớn / T.Em', 'value' => 'row.AdultChild', 'width' => '8%', 'align' => 'center'],
            ['header' => 'Ghi Chú', 'value' => 'row.Note', 'width' => '8%', 'align' => 'left'],
        ];
    }

    private function html(): string
    {
        return <<<'HTML'
<div class="report-header-band">
<style>.pms-template-block-due_out_rooms_header_band, .pms-template-block-due_out_rooms_header_band * { font-size: 13px !important; }</style>
<div id="due_out_rooms_header_band" class="pms-template-block-due_out_rooms_header_band" style="text-align: left; font-size: 13px; padding-top: 5px; padding-bottom: 5px; padding-left: 0px; padding-right: 0px; margin-top: 10px; margin-bottom: 10px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <table style="width: 100%; border: none; border-collapse: collapse; margin: 0; padding: 0;">
    <tr style="border: none;">
      <td style="width: 30%; border: none; padding: 0; vertical-align: top;" data-pms-value-type="string" data-pms-xl-mig="015500">
<style>.pms-template-block-due_out_rooms_logo, .pms-template-block-due_out_rooms_logo * { font-size: 14px !important; }</style>
<div id="due_out_rooms_logo" class="pms-template-block-due_out_rooms_logo" style="text-align: left; font-size: 14px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 0px; margin-bottom: 0px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px; margin-left: 20px">
  <div class="hotel-logo" style="min-height: 58px;">{{hotel.logo}}</div>
</div>
      </td>
      <td style="width: 70%; border: none; padding: 0; vertical-align: top;" data-pms-value-type="string" data-pms-xl-mig="015500">
<style>.pms-template-block-due_out_rooms_hotel_information, .pms-template-block-due_out_rooms_hotel_information * { font-size: 12px !important; }</style>
<div id="due_out_rooms_hotel_information" class="pms-template-block-due_out_rooms_hotel_information" style="text-align: right; font-size: 12px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 0px; margin-bottom: 0px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <div class="hotel-information"><div><b>Địa chỉ:</b> {{hotel.address}}</div><div><b>Người Dùng:</b> {{report.generated_by}} &nbsp; <b>Ngày:</b> {{report.generated_at}}</div></div>
</div>
      </td>
    </tr>
  </table>
</div>
<style>.pms-template-block-due_out_rooms_divider, .pms-template-block-due_out_rooms_divider * { font-size: 13px !important; }</style>
<div id="due_out_rooms_divider" class="pms-template-block-due_out_rooms_divider" style="text-align: left; font-size: 13px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 0px; margin-bottom: 6px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <hr class="header-divider">
</div>
<style>.pms-template-block-due_out_rooms_title, .pms-template-block-due_out_rooms_title * { font-size: 18px !important; }</style>
<div id="due_out_rooms_title" class="pms-template-block-due_out_rooms_title" style="text-align: center; font-size: 18px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 0px; margin-bottom: 0px; color: #1e293b; font-weight: bold; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <h1>DANH SÁCH PHÒNG DUE OUT</h1>
</div>
<style>.pms-template-block-due_out_rooms_period, .pms-template-block-due_out_rooms_period * { font-size: 12px !important; }</style>
<div id="due_out_rooms_period" class="pms-template-block-due_out_rooms_period" style="text-align: center; font-size: 12px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 4px; margin-bottom: 14px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <p class="report-period"><b>Ngày:</b><span>{{parameters.p_from_date}}</span><b>~</b><span>{{parameters.p_to_date}}</span></p>
</div>
</div>
<div class="report-detail-band">
  <table class="due-out-table">
    <colgroup><col style="width:4%"><col style="width:7%"><col style="width:15%"><col style="width:12%"><col style="width:6%"><col style="width:8%"><col style="width:11%"><col style="width:11%"><col style="width:5%"><col style="width:5%"><col style="width:8%"><col style="width:8%"></colgroup>
    <thead><tr><th>STT</th><th>Mã ĐK</th><th>Tên Khách</th><th>Công Ty</th><th>Phòng</th><th>Loại<br>Phòng</th><th>Ngày Đến</th><th>Ngày Đi</th><th>Đêm</th><th>TG</th><th>N.Lớn<br>T.Em</th><th>Ghi Chú</th></tr></thead>
    <tbody class="pms-grouped-rows" data-source="rows" data-group-by="DepartureDateGroup">
      <tr class="pms-group-header"><td colspan="12" class="date-row" data-pms-value-type="string" data-pms-xl-mig="015500">Ngày: {{row.DepartureDateGroup}}</td></tr>
      <tr class="pms-detail-row"><td data-pms-value-type="number" data-pms-xl-mig="015500">{{row.STT}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.BookingCode}}</td><td data-no-translate data-pms-value-type="string" data-pms-xl-mig="015500">{{row.GuestName}}</td><td data-no-translate data-pms-value-type="string" data-pms-xl-mig="015500">{{row.Company}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.Room}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.RoomType}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.ArrivalDate}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.DepartureDate}}</td><td data-pms-value-type="number" data-pms-xl-mig="015500">{{row.RoomNight}}</td><td data-pms-value-type="number" data-pms-xl-mig="015500">{{row.ExtraBed}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.AdultChild}}</td><td data-no-translate data-pms-value-type="string" data-pms-xl-mig="015500">{{row.Note}}</td></tr>
      <tr class="pms-group-footer"><td colspan="2" class="total-label">Tổng Theo Ngày</td><td class="total-value" data-pms-value-type="number" data-pms-xl-mig="015500">{{group.distinct.RentalRoomId}}</td><td colspan="5"></td><td class="total-value" data-pms-value-type="number" data-pms-xl-mig="015500">{{group.sum.RoomNight}}</td><td class="total-value" data-pms-value-type="number" data-pms-xl-mig="015500">{{group.sum.ExtraBed}}</td><td class="total-value" data-pms-value-type="string" data-pms-xl-mig="015500">{{group.sum.Adult}} / {{group.sum.Child}}</td><td></td></tr>
    </tbody>
    <tfoot>
      <tr class="pms-custom-row report-total-row" data-visible-by="aggregate.rows.count"><td colspan="2" class="total-label" style="text-align:right;font-weight:bold;background:#f8fafc">Tổng Giai Đoạn</td><td class="total-value" style="text-align:center;font-weight:bold;background:#f8fafc" data-pms-value-type="number" data-pms-xl-mig="015500">{{aggregate.rows.distinct_count.RentalRoomId|number}}</td><td colspan="5" style="background:#f8fafc"></td><td class="total-value" style="text-align:center;font-weight:bold;background:#f8fafc" data-pms-value-type="number" data-pms-xl-mig="015500">{{aggregate.rows.sum.RoomNight|number}}</td><td class="total-value" style="text-align:center;font-weight:bold;background:#f8fafc" data-pms-value-type="number" data-pms-xl-mig="015500">{{aggregate.rows.sum.ExtraBed|number}}</td><td class="total-value" style="text-align:center;font-weight:bold;background:#f8fafc" data-pms-value-type="string" data-pms-xl-mig="015500">{{aggregate.rows.sum.Adult|number}} / {{aggregate.rows.sum.Child|number}}</td><td style="background:#f8fafc"></td></tr>
    </tfoot>
  </table>
</div>
HTML;
    }

    private function css(): string
    {
        return <<<'CSS'
/* pms-number-format:legacy-comma */
/* pms-xl-css:015500 */
body { color: #111; font-family: Roboto, "DejaVu Sans", Arial, sans-serif; font-size: 10.5px; }
.hotel-header { display: grid; grid-template-columns: 180px 1fr; align-items: center; min-height: 66px; }
.hotel-logo { display: flex; align-items: center; min-height: 58px; }
.hotel-logo-image { display: block; max-width: 120px; max-height: 58px; object-fit: contain; }
.hotel-logo-fallback { display: grid; place-items: center; width: 56px; height: 56px; background: #1688bd; color: #fff; font-weight: 800; }
.hotel-information { line-height: 1.8; font-size: 10.5px; }
.hotel-information .generated-date { margin-left: 36px; }
.header-divider { margin: 0 0 5px; border: 0; border-top: 1.5px solid #000; }
h1 { margin: 0; text-align: center; font-size: 16px; line-height: 1.25; }
.report-period { display: flex; justify-content: center; gap: 24px; margin: 7px 0 12px; font-size: 11px; }
.due-out-table { width: 100%; border-collapse: collapse; table-layout: fixed; font-size: 10.5px; }
.due-out-table th, .due-out-table td { border: 1px solid #b9c3d0; padding: 4px; line-height: 1.15; vertical-align: middle; overflow-wrap: anywhere; }
.due-out-table th { background: #d9e1ec; text-align: center; font-weight: 700; }
.due-out-table tbody td:nth-child(1), .due-out-table tbody td:nth-child(2), .due-out-table tbody td:nth-child(5), .due-out-table tbody td:nth-child(6), .due-out-table tbody td:nth-child(7), .due-out-table tbody td:nth-child(8), .due-out-table tbody td:nth-child(9), .due-out-table tbody td:nth-child(10), .due-out-table tbody td:nth-child(11) { text-align: center; }
.date-row { color: #b91c1c; background: #fff; font-weight: 700; text-align: left !important; }
.total-label { background: #fff; font-weight: 700; text-align: right !important; }
.total-value { background: #fff; font-weight: 700; text-align: center !important; }
.due-out-table .report-total-row td { background: #f8fafc; font-weight: 700; }
@media print { thead { display: table-header-group; } tr { break-inside: avoid; } }.report-header-band table,.report-detail-band table,.report-footer-band table{margin-top:0;margin-bottom:0}
CSS;
    }
};
