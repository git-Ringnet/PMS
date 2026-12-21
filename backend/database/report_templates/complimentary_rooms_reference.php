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
        DB::table('templates')->where('report', 'COMPLIMENTARY_ROOMS_STANDARD')->update([
            'page_size' => $def['page_size'],
            'page_orientation' => $def['page_orientation'],
            'margin_top' => $def['margin_top'],
            'margin_right' => $def['margin_right'],
            'margin_bottom' => $def['margin_bottom'],
            'margin_left' => $def['margin_left'],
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
            'report' => 'COMPLIMENTARY_ROOMS_STANDARD',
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
                    'id' => 'complimentary_rooms_header_band',
                    'type' => 'columns',
                    'style' => array_merge($baseStyle, ['paddingTop' => '5px', 'paddingBottom' => '5px', 'marginTop' => '10px', 'marginBottom' => '10px']),
                    'columns' => [
                        [
                            'width' => '30%',
                            'blocks' => [[
                                'id' => 'complimentary_rooms_logo',
                                'type' => 'text',
                                'content' => '<div class="hotel-logo" style="min-height: 58px;">{{hotel.logo}}</div>',
                                'style' => array_merge($baseStyle, ['fontSize' => '14px', 'marginLeft' => '20px']),
                            ]],
                        ],
                        [
                            'width' => '70%',
                            'blocks' => [[
                                'id' => 'complimentary_rooms_hotel_information',
                                'type' => 'text',
                                'content' => '<div class="hotel-information"><div><b>Địa chỉ:</b> {{hotel.address}}</div><div><b>Người Dùng:</b> {{report.generated_by}} &nbsp; <b>Ngày:</b> {{report.generated_at}}</div></div>',
                                'style' => array_merge($baseStyle, ['textAlign' => 'right', 'fontSize' => '12px']),
                            ]],
                        ],
                    ],
                ],
                [
                    'id' => 'complimentary_rooms_divider',
                    'type' => 'divider',
                    'content' => '<hr class="header-divider">',
                    'style' => array_merge($baseStyle, ['marginBottom' => '6px']),
                ],
                [
                    'id' => 'complimentary_rooms_title',
                    'type' => 'text',
                    'content' => '<h1>BÁO CÁO PHÒNG MIỄN PHÍ</h1>',
                    'style' => array_merge($baseStyle, ['textAlign' => 'center', 'fontSize' => '18px', 'fontWeight' => 'bold']),
                ],
                [
                    'id' => 'complimentary_rooms_period',
                    'type' => 'text',
                    'content' => '<p class="period">Ngày: {{parameters.p_from_date}} &nbsp; ~ &nbsp; {{parameters.p_to_date}}</p>',
                    'style' => array_merge($baseStyle, ['textAlign' => 'center', 'fontSize' => '12px', 'marginTop' => '4px', 'marginBottom' => '14px']),
                ],
            ],
            'detail' => [[
                'id' => 'complimentary_rooms_table',
                'type' => 'table',
                'dataSource' => 'rows',
                'tableType' => 'dynamic',
                'tableStyle' => 'grid',
                'tableClassName' => 'complimentary-table',
                'groupBy' => 'StayDateGroup',
                'groupHeader' => '<td colspan="11" class="date-row">Ngày: {{row.StayDateGroup}}</td>',
                'columns' => $this->columns(),
                'customRows' => [[
                    'id' => 'complimentary_rooms_total_row',
                    'enabledBy' => 'aggregate.rows.count',
                    'scope' => 'table',
                    'level' => 0,
                    'className' => 'report-total-row',
                    'cells' => [
                        ['id' => 'total_label', 'type' => 'text', 'content' => 'Tổng cộng:', 'colspan' => 3, 'align' => 'right', 'className' => 'total-label', 'style' => ['fontWeight' => 'bold', 'backgroundColor' => '#f8fafc']],
                        ['id' => 'total_count', 'type' => 'binding', 'binding' => 'aggregate.rows.count', 'format' => 'number', 'valueType' => 'number', 'colspan' => 1, 'align' => 'center', 'className' => 'total-value', 'style' => ['fontWeight' => 'bold', 'backgroundColor' => '#f8fafc']],
                        ['id' => 'total_spacer_mid', 'type' => 'text', 'content' => '', 'colspan' => 3, 'align' => 'left', 'style' => ['backgroundColor' => '#f8fafc']],
                        ['id' => 'total_guests', 'type' => 'text', 'content' => '{{aggregate.rows.sum.Adult|number}}/{{aggregate.rows.sum.ChildTotal|number}}', 'valueType' => 'string', 'colspan' => 1, 'align' => 'center', 'className' => 'total-value', 'style' => ['fontWeight' => 'bold', 'backgroundColor' => '#f8fafc']],
                        ['id' => 'total_spacer_end', 'type' => 'text', 'content' => '', 'colspan' => 3, 'align' => 'left', 'style' => ['backgroundColor' => '#f8fafc']],
                    ],
                ]],
            ]],
            'footer' => [],
        ];
    }

    private function columns(): array
    {
        return [
            ['header' => 'Mã ĐK', 'value' => 'row.BookingId', 'width' => '7%', 'align' => 'center'],
            ['header' => 'Tên Đăng Ký', 'value' => 'row.BookingName', 'width' => '11%', 'align' => 'left'],
            ['header' => 'Tên Khách', 'value' => 'row.GuestName', 'width' => '12%', 'align' => 'left'],
            ['header' => 'Phòng', 'value' => 'row.Room', 'width' => '5%', 'align' => 'center'],
            ['header' => 'Loại Phòng', 'value' => 'row.RoomType', 'width' => '10%', 'align' => 'left'],
            ['header' => 'Ngày Đến', 'value' => 'row.ArrivalDate', 'width' => '8%', 'align' => 'center'],
            ['header' => 'Ngày Đi', 'value' => 'row.DepartureDate', 'width' => '8%', 'align' => 'center'],
            ['header' => 'N.Lớn/T.Em', 'value' => 'row.AdultChild', 'width' => '7%', 'align' => 'center', 'valueType' => 'string'],
            ['header' => 'Công Ty', 'value' => 'row.Company', 'width' => '12%', 'align' => 'left'],
            ['header' => 'Mã Giá Phòng', 'value' => 'row.RoomRateCode', 'width' => '8%', 'align' => 'center'],
            ['header' => 'Ghi Chú', 'value' => 'row.Note', 'width' => '12%', 'align' => 'left'],
        ];
    }

    private function html(): string
    {
        return <<<'HTML'
<div class="report-header-band">
<style>.pms-template-block-complimentary_rooms_header_band, .pms-template-block-complimentary_rooms_header_band * { font-size: 13px !important; }</style>
<div id="complimentary_rooms_header_band" class="pms-template-block-complimentary_rooms_header_band" style="text-align: left; font-size: 13px; padding-top: 5px; padding-bottom: 5px; padding-left: 0px; padding-right: 0px; margin-top: 10px; margin-bottom: 10px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <table style="width: 100%; border: none; border-collapse: collapse; margin: 0; padding: 0;">
    <tr style="border: none;">
      <td style="width: 30%; border: none; padding: 0; vertical-align: top;" data-pms-value-type="string" data-pms-xl-mig="015500">
<style>.pms-template-block-complimentary_rooms_logo, .pms-template-block-complimentary_rooms_logo * { font-size: 14px !important; }</style>
<div id="complimentary_rooms_logo" class="pms-template-block-complimentary_rooms_logo" style="text-align: left; font-size: 14px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 0px; margin-bottom: 0px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px; margin-left: 20px">
  <div class="hotel-logo" style="min-height: 58px;">{{hotel.logo}}</div>
</div>
      </td>
      <td style="width: 70%; border: none; padding: 0; vertical-align: top;" data-pms-value-type="string" data-pms-xl-mig="015500">
<style>.pms-template-block-complimentary_rooms_hotel_information, .pms-template-block-complimentary_rooms_hotel_information * { font-size: 12px !important; }</style>
<div id="complimentary_rooms_hotel_information" class="pms-template-block-complimentary_rooms_hotel_information" style="text-align: right; font-size: 12px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 0px; margin-bottom: 0px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <div class="hotel-information"><div><b>Địa chỉ:</b> {{hotel.address}}</div><div><b>Người Dùng:</b> {{report.generated_by}} &nbsp; <b>Ngày:</b> {{report.generated_at}}</div></div>
</div>
      </td>
    </tr>
  </table>
</div>
<style>.pms-template-block-complimentary_rooms_divider, .pms-template-block-complimentary_rooms_divider * { font-size: 13px !important; }</style>
<div id="complimentary_rooms_divider" class="pms-template-block-complimentary_rooms_divider" style="text-align: left; font-size: 13px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 0px; margin-bottom: 6px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <hr class="header-divider">
</div>
<style>.pms-template-block-complimentary_rooms_title, .pms-template-block-complimentary_rooms_title * { font-size: 18px !important; }</style>
<div id="complimentary_rooms_title" class="pms-template-block-complimentary_rooms_title" style="text-align: center; font-size: 18px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 0px; margin-bottom: 0px; color: #1e293b; font-weight: bold; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <h1>BÁO CÁO PHÒNG MIỄN PHÍ</h1>
</div>
<style>.pms-template-block-complimentary_rooms_period, .pms-template-block-complimentary_rooms_period * { font-size: 12px !important; }</style>
<div id="complimentary_rooms_period" class="pms-template-block-complimentary_rooms_period" style="text-align: center; font-size: 12px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 4px; margin-bottom: 14px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <p class="period">Ngày: {{parameters.p_from_date}} &nbsp; ~ &nbsp; {{parameters.p_to_date}}</p>
</div>
</div>
<div class="report-detail-band">
<table class="complimentary-table"><colgroup><col style="width:7%"><col style="width:11%"><col style="width:12%"><col style="width:5%"><col style="width:10%"><col style="width:8%"><col style="width:8%"><col style="width:7%"><col style="width:12%"><col style="width:8%"><col style="width:12%"></colgroup><thead><tr><th>Mã ĐK</th><th>Tên Đăng Ký</th><th>Tên Khách</th><th>Phòng</th><th>Loại Phòng</th><th>Ngày Đến</th><th>Ngày Đi</th><th>N.Lớn/T.Em</th><th>Công Ty</th><th>Mã Giá Phòng</th><th>Ghi Chú</th></tr></thead><tbody class="pms-grouped-rows" data-source="rows" data-group-by="StayDateGroup"><tr class="pms-group-header"><td colspan="11" class="date-row" data-pms-value-type="string" data-pms-xl-mig="015500">Ngày: {{row.StayDateGroup}}</td></tr><tr class="pms-detail-row"><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.BookingId}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.BookingName}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.GuestName}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.Room}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.RoomType}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.ArrivalDate}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.DepartureDate}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.AdultChild}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.Company}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.RoomRateCode}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.Note}}</td></tr></tbody><tfoot><tr class="pms-custom-row report-total-row" data-visible-by="aggregate.rows.count"><td colspan="3" class="total-label" style="text-align:right;font-weight:bold;background:#f8fafc">Tổng cộng:</td><td colspan="1" class="total-value" style="text-align:center;font-weight:bold;background:#f8fafc" data-pms-value-type="number" data-pms-xl-mig="015500">{{aggregate.rows.count|number}}</td><td colspan="3" style="background:#f8fafc"></td><td colspan="1" class="total-value" style="text-align:center;font-weight:bold;background:#f8fafc" data-pms-value-type="string" data-pms-xl-mig="015500">{{aggregate.rows.sum.Adult|number}}/{{aggregate.rows.sum.ChildTotal|number}}</td><td colspan="3" style="background:#f8fafc"></td></tr></tfoot></table>
</div>
HTML;
    }

    private function css(): string
    {
        return <<<'CSS'
/* pms-number-format:legacy-comma */
/* pms-xl-css:015500 */
body{font-family:Arial,sans-serif;font-size:9px;color:#111}.hotel-header{display:grid;grid-template-columns:175px 1fr;min-height:65px;align-items:center}.hotel-logo{min-height:55px}.hotel-information{font-size:9px;line-height:1.8}hr,.header-divider{border:0;border-top:1.5px solid #000}h1{text-align:center;font-size:20px;margin:5px 0}.period{text-align:center;font-weight:bold}.complimentary-table{width:100%;border-collapse:collapse;table-layout:fixed}.complimentary-table th,.complimentary-table td{border:1px solid #ccc;padding:4px 5px;vertical-align:middle;overflow-wrap:break-word;word-break:normal}.complimentary-table th{background:#d9e1ec;text-align:center;vertical-align:middle;font-weight:700}.complimentary-table tbody td:nth-child(1),.complimentary-table tbody td:nth-child(4),.complimentary-table tbody td:nth-child(6),.complimentary-table tbody td:nth-child(7),.complimentary-table tbody td:nth-child(8),.complimentary-table tbody td:nth-child(10){text-align:center}.pms-group-header,.pms-group-header td,.date-row{font-weight:bold;color:#851c1c;text-align:left !important}.complimentary-table tfoot .report-total-row td{background:#f8fafc;font-weight:700}.complimentary-table tfoot .report-total-row .total-label{text-align:right !important}.complimentary-table tfoot .report-total-row .total-value{text-align:center !important}@media print{thead{display:table-header-group}tr{break-inside:avoid}}.report-header-band table,.report-detail-band table,.report-footer-band table{margin-top:0;margin-bottom:0}
CSS;
    }
};
