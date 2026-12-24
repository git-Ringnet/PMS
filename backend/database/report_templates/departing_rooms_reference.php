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
            ->where('report', 'DEPARTING_ROOMS_STANDARD')
            ->update([
                'name' => $def['name'],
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
            'report' => 'DEPARTING_ROOMS_STANDARD',
            'name' => 'Báo cáo phòng đi - Mẫu tham chiếu legacy',
            'page_size' => 'A4',
            'page_orientation' => 'portrait',
            'margin_top' => 6,
            'margin_bottom' => 6,
            'margin_left' => 5,
            'margin_right' => 5,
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
                    'id' => 'departing_rooms_header_band',
                    'type' => 'columns',
                    'style' => array_merge($baseStyle, ['paddingTop' => '5px', 'paddingBottom' => '5px', 'marginTop' => '10px', 'marginBottom' => '10px']),
                    'columns' => [
                        [
                            'width' => '30%',
                            'blocks' => [[
                                'id' => 'departing_rooms_logo',
                                'type' => 'text',
                                'content' => '<div class="hotel-logo" style="min-height: 58px;">{{hotel.logo}}</div>',
                                'style' => array_merge($baseStyle, ['fontSize' => '14px', 'marginLeft' => '20px']),
                            ]],
                        ],
                        [
                            'width' => '70%',
                            'blocks' => [[
                                'id' => 'departing_rooms_hotel_information',
                                'type' => 'text',
                                'content' => '<div class="hotel-information"><div><b>Địa chỉ:</b> {{hotel.address}}</div><div><b>Người Dùng:</b> {{report.generated_by}} &nbsp; <b>Ngày:</b> {{report.generated_at}}</div></div>',
                                'style' => array_merge($baseStyle, ['textAlign' => 'right', 'fontSize' => '12px']),
                            ]],
                        ],
                    ],
                ],
                [
                    'id' => 'departing_rooms_divider',
                    'type' => 'divider',
                    'content' => '<hr class="header-divider">',
                    'style' => array_merge($baseStyle, ['marginBottom' => '6px']),
                ],
                [
                    'id' => 'departing_rooms_title',
                    'type' => 'text',
                    'content' => '<h1>BÁO CÁO PHÒNG ĐI</h1>',
                    'style' => array_merge($baseStyle, ['textAlign' => 'center', 'fontSize' => '18px', 'fontWeight' => 'bold']),
                ],
                [
                    'id' => 'departing_rooms_period',
                    'type' => 'text',
                    'content' => '<p class="report-period"><b>Ngày:</b><span>{{parameters.p_from_date}}</span><b>~</b><span>{{parameters.p_to_date}}</span></p>',
                    'style' => array_merge($baseStyle, ['textAlign' => 'center', 'fontSize' => '12px', 'marginTop' => '4px', 'marginBottom' => '14px']),
                ],
            ],
            'detail' => [
                [
                    'id' => 'departure_grouped_table',
                    'type' => 'table',
                    'dataSource' => 'rows',
                    'tableType' => 'dynamic',
                    'tableStyle' => 'grid',
                    'isNew' => false,
                    'groupBy' => 'DepartureDateGroup',
                    'subgroupBy' => 'CompanyId',
                    'subsubgroupBy' => 'BookingId',
                    'groupHeader' => '<td colspan="12" class="date-row">Ngày: {{row.DepartureDateGroup}}</td>',
                    'subgroupHeader' => '<td colspan="12" class="company-row">Công Ty: {{row.Company|KHÁCH LẺ}}</td>',
                    'subsubgroupHeader' => '<td colspan="12" class="booking-row">Đăng Ký: {{row.BookingId}} - {{row.BookingName}}</td>',
                    'subsubgroupNote' => '<td class="note-label"></td><td colspan="11" class="note-content">{{row.Note}}</td>',
                    'subgroupFooter' => '<td class="group-total-label">Tổng Theo C.ty</td><td class="group-total-value">{{group.distinct.RentalRoomId}}</td><td colspan="4"></td><td class="group-total-value">{{group.sum.RoomNight}}</td><td></td><td class="group-total-value">{{group.sum.Adult}} / {{group.sum.InfantChild}}</td><td colspan="3"></td>',
                    'columns' => $this->columns(),
                    'style' => ['marginTop' => '4px', 'marginBottom' => '4px'],
                ],
                [
                    'id' => 'departure_period_totals',
                    'type' => 'text',
                    'content' => '',
                ],
                [
                    'id' => 'departure_room_type_title',
                    'type' => 'text',
                    'content' => '<h2>BẢNG KÊ CHI TIẾT THEO LOẠI PHÒNG</h2>',
                    'style' => ['textAlign' => 'center', 'fontWeight' => 'bold', 'marginTop' => '34px', 'marginBottom' => '12px'],
                ],
                [
                    'id' => 'departure_room_type_summary',
                    'type' => 'table',
                    'dataSource' => 'rows',
                    'tableType' => 'dynamic',
                    'tableStyle' => 'grid',
                    'isNew' => false,
                    'groupBy' => 'SummaryRoomTypeCode',
                    'groupFooter' => '<td>{{row.SummaryRoomTypeCode}}</td><td>{{group.sum.RoomQuantity}}</td><td>{{group.sum.RoomNight}}</td><td>{{group.sum.Adult}}</td><td>{{group.sum.InfantChild}}</td><td>{{row.RoomTypePercent}}%</td>',
                    'columns' => [
                        ['header' => 'Loại Phòng', 'value' => 'row.SummaryRoomTypeCode', 'width' => '25%', 'align' => 'center'],
                        ['header' => 'Số lượng', 'value' => 'row.RoomQuantity', 'width' => '15%', 'align' => 'center'],
                        ['header' => 'Đêm', 'value' => 'row.RoomNight', 'width' => '15%', 'align' => 'center'],
                        ['header' => 'N.Lớn', 'value' => 'row.Adult', 'width' => '15%', 'align' => 'center'],
                        ['header' => 'T.Em', 'value' => 'row.InfantChild', 'width' => '15%', 'align' => 'center'],
                        ['header' => 'Phần trăm', 'value' => 'row.RoomTypePercent', 'width' => '15%', 'align' => 'center'],
                    ],
                    'style' => ['marginTop' => '4px', 'marginBottom' => '4px'],
                    'customRows' => [[
                        'id' => 'departure_rooms_total',
                        'scope' => 'table',
                        'className' => 'room-report-total',
                        'cells' => [
                            ['id' => 'departure_rooms_total_label', 'type' => 'text', 'content' => 'Tổng số phòng', 'fontWeight' => '600'],
                            ['id' => 'departure_rooms_total_value', 'type' => 'binding', 'binding' => 'aggregate.rows.distinct_count.RentalRoomId', 'format' => 'number', 'align' => 'center', 'fontWeight' => '600'],
                            ['id' => 'departure_rooms_total_empty', 'type' => 'text', 'content' => '', 'colspan' => 4],
                        ],
                    ]],
                ],
            ],
            'footer' => [],
        ];
    }

    private function columns(): array
    {
        return [
            ['header' => 'Mã ĐK', 'value' => 'row.BookingCode', 'width' => '8.5%', 'align' => 'left'],
            ['header' => 'Phòng', 'value' => 'row.Room', 'width' => '5.5%', 'align' => 'center'],
            ['header' => 'Loại Phòng', 'value' => 'row.RoomTypeCode', 'width' => '6.5%', 'align' => 'center'],
            ['header' => 'Tên Khách', 'value' => 'row.GuestName', 'width' => '13.5%', 'align' => 'left'],
            ['header' => 'Ngày Đến', 'value' => 'row.ArrivalDate', 'width' => '12.5%', 'align' => 'center'],
            ['header' => 'Ngày Đi', 'value' => 'row.DepartureDate', 'width' => '12.5%', 'align' => 'center'],
            ['header' => 'Đêm', 'value' => 'row.RoomNight', 'width' => '5%', 'align' => 'center'],
            ['header' => 'Thêm Giường', 'value' => 'row.ExtraBed', 'width' => '6%', 'align' => 'center'],
            ['header' => 'N.Lớn / T.Em', 'value' => 'row.AdultInfantChild', 'width' => '7%', 'align' => 'center'],
            ['header' => 'Giá Phòng', 'value' => 'row.Rate', 'width' => '8.5%', 'align' => 'right'],
            ['header' => 'Dịch Vụ', 'value' => 'row.AmountServices', 'width' => '7%', 'align' => 'right'],
            ['header' => 'Yêu Cầu Đặc Biệt', 'value' => 'row.Special', 'width' => '7.5%', 'align' => 'left'],
        ];
    }

    private function html(): string
    {
        return <<<'HTML'
<div class="report-header-band">
<style>.pms-template-block-departing_rooms_header_band, .pms-template-block-departing_rooms_header_band * { font-size: 13px !important; }</style>
<div id="departing_rooms_header_band" class="pms-template-block-departing_rooms_header_band" style="text-align: left; font-size: 13px; padding-top: 5px; padding-bottom: 5px; padding-left: 0px; padding-right: 0px; margin-top: 10px; margin-bottom: 10px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <table style="width: 100%; border: none; border-collapse: collapse; margin: 0; padding: 0;">
    <tr style="border: none;">
      <td style="width: 30%; border: none; padding: 0; vertical-align: top;" data-pms-value-type="string" data-pms-xl-mig="015500">
<style>.pms-template-block-departing_rooms_logo, .pms-template-block-departing_rooms_logo * { font-size: 14px !important; }</style>
<div id="departing_rooms_logo" class="pms-template-block-departing_rooms_logo" style="text-align: left; font-size: 14px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 0px; margin-bottom: 0px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px; margin-left: 20px">
  <div class="hotel-logo" style="min-height: 58px;">{{hotel.logo}}</div>
</div>
      </td>
      <td style="width: 70%; border: none; padding: 0; vertical-align: top;" data-pms-value-type="string" data-pms-xl-mig="015500">
<style>.pms-template-block-departing_rooms_hotel_information, .pms-template-block-departing_rooms_hotel_information * { font-size: 12px !important; }</style>
<div id="departing_rooms_hotel_information" class="pms-template-block-departing_rooms_hotel_information" style="text-align: right; font-size: 12px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 0px; margin-bottom: 0px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <div class="hotel-information"><div><b>Địa chỉ:</b> {{hotel.address}}</div><div><b>Người Dùng:</b> {{report.generated_by}} &nbsp; <b>Ngày:</b> {{report.generated_at}}</div></div>
</div>
      </td>
    </tr>
  </table>
</div>
<style>.pms-template-block-departing_rooms_divider, .pms-template-block-departing_rooms_divider * { font-size: 13px !important; }</style>
<div id="departing_rooms_divider" class="pms-template-block-departing_rooms_divider" style="text-align: left; font-size: 13px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 0px; margin-bottom: 6px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <hr class="header-divider">
</div>
<style>.pms-template-block-departing_rooms_title, .pms-template-block-departing_rooms_title * { font-size: 18px !important; }</style>
<div id="departing_rooms_title" class="pms-template-block-departing_rooms_title" style="text-align: center; font-size: 18px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 0px; margin-bottom: 0px; color: #1e293b; font-weight: bold; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <h1>BÁO CÁO PHÒNG ĐI</h1>
</div>
<style>.pms-template-block-departing_rooms_period, .pms-template-block-departing_rooms_period * { font-size: 12px !important; }</style>
<div id="departing_rooms_period" class="pms-template-block-departing_rooms_period" style="text-align: center; font-size: 12px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 4px; margin-bottom: 14px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <p class="report-period"><b>Ngày:</b><span>{{parameters.p_from_date}}</span><b>~</b><span>{{parameters.p_to_date}}</span></p>
</div>
</div>
<div class="report-detail-band">
  <table class="departure-report-table">
    <thead><tr>
      <th>Mã ĐK</th><th>Phòng</th><th>Loại<br>Phòng</th><th>Tên Khách</th><th>Ngày Đến</th><th>Ngày Đi</th><th>Đêm</th><th>Thêm<br>Giường</th><th>N.Lớn /<br>T.Em</th>
      <th class="rate-col rate-visible-{{parameters.p_show_room_rate}}">Giá<br>Phòng</th>
      <th class="services-col services-rate-{{parameters.p_show_room_rate}} services-visible-{{parameters.p_show_services_amount}}">Dịch<br>Vụ</th>
      <th>Yêu Cầu<br>Đặc Biệt</th>
    </tr></thead>
    <tbody class="pms-grouped-rows" data-source="rows" data-group-by="DepartureDateGroup" data-subgroup-by="CompanyId" data-subsubgroup-by="BookingId">
      <tr class="pms-group-header"><td colspan="12" class="date-row" data-pms-value-type="string" data-pms-xl-mig="015500">Ngày: {{row.DepartureDateGroup}}</td></tr>
      <tr class="pms-subgroup-header"><td colspan="12" class="company-row" data-pms-value-type="string" data-pms-xl-mig="015500">Công Ty: {{row.Company|KHÁCH LẺ}}</td></tr>
      <tr class="pms-subsubgroup-header"><td colspan="12" class="booking-row" data-pms-value-type="string" data-pms-xl-mig="015500">Đăng Ký: {{row.BookingCode}} - {{row.BookingName}}</td></tr>
      <tr class="pms-subsubgroup-note"><td class="note-label"></td><td colspan="11" class="note-content" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.Note}}</td></tr>
      <tr class="pms-detail-row">
        <td class="green-text" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.BookingCode}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.Room}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.RoomTypeCode}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.GuestName}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.ArrivalDate}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.DepartureDate}}</td><td data-pms-value-type="number" data-pms-xl-mig="015500">{{row.RoomNight}}</td><td data-pms-value-type="number" data-pms-xl-mig="015500">{{row.ExtraBed}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.AdultInfantChild}}</td>
        <td class="rate-col rate-visible-{{parameters.p_show_room_rate}}" data-pms-value-type="number" data-pms-xl-mig="015500">{{row.Rate|number}}</td>
        <td class="services-col services-rate-{{parameters.p_show_room_rate}} services-visible-{{parameters.p_show_services_amount}}" data-pms-value-type="number" data-pms-xl-mig="015500">{{row.AmountServices|number}}</td>
        <td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.Special}}</td>
      </tr>
      <tr class="pms-subgroup-footer"><td class="group-total-label">Tổng Theo C.ty</td><td class="group-total-value" data-pms-value-type="number" data-pms-xl-mig="015500">{{group.distinct.RentalRoomId}}</td><td colspan="4"></td><td class="group-total-value" data-pms-value-type="number" data-pms-xl-mig="015500">{{group.sum.RoomNight}}</td><td></td><td class="group-total-value" data-pms-value-type="string" data-pms-xl-mig="015500">{{group.sum.Adult}} / {{group.sum.InfantChild}}</td><td class="rate-col rate-visible-{{parameters.p_show_room_rate}} group-total-value" data-pms-value-type="number" data-pms-xl-mig="015500">{{group.sum.Rate|number}}</td><td class="services-col services-rate-{{parameters.p_show_room_rate}} services-visible-{{parameters.p_show_services_amount}} group-total-value" data-pms-value-type="number" data-pms-xl-mig="015500">{{group.sum.AmountServices|number}}</td><td></td></tr>
      <tr class="pms-group-footer"><td class="group-total-label">Tổng Theo Ngày</td><td class="group-total-value" data-pms-value-type="number" data-pms-xl-mig="015500">{{group.distinct.RentalRoomId}}</td><td colspan="4"></td><td class="group-total-value" data-pms-value-type="number" data-pms-xl-mig="015500">{{group.sum.RoomNight}}</td><td></td><td class="group-total-value" data-pms-value-type="string" data-pms-xl-mig="015500">{{group.sum.Adult}} / {{group.sum.InfantChild}}</td><td class="rate-col rate-visible-{{parameters.p_show_room_rate}} group-total-value" data-pms-value-type="number" data-pms-xl-mig="015500">{{group.sum.Rate|number}}</td><td class="services-col services-rate-{{parameters.p_show_room_rate}} services-visible-{{parameters.p_show_services_amount}} group-total-value" data-pms-value-type="number" data-pms-xl-mig="015500">{{group.sum.AmountServices|number}}</td><td></td></tr>
    </tbody>
  <tfoot><tr class="overall-total-row">
      <td class="group-total-label">Tổng Giai Đoạn</td>
      <td class="group-total-value" data-pms-value-type="number" data-pms-xl-mig="015500">{{aggregate.rows.distinct_count.RentalRoomId|number}}</td>
      <td colspan="4"></td>
      <td class="group-total-value" data-pms-value-type="number" data-pms-xl-mig="015500">{{aggregate.rows.sum.RoomNight|number}}</td>
      <td></td>
      <td class="group-total-value" data-pms-value-type="string" data-pms-xl-mig="015500">{{aggregate.rows.sum.Adult|number}} / {{aggregate.rows.sum.InfantChild|number}}</td>
      <td class="rate-col rate-visible-{{parameters.p_show_room_rate}} group-total-value" data-pms-value-type="number" data-pms-xl-mig="015500">{{aggregate.rows.sum.Rate|number}}</td>
      <td class="services-col services-rate-{{parameters.p_show_room_rate}} services-visible-{{parameters.p_show_services_amount}} group-total-value" data-pms-value-type="number" data-pms-xl-mig="015500">{{aggregate.rows.sum.AmountServices|number}}</td>
      <td></td>
    </tr></tfoot>
  </table>

  <div class="summary-section" data-pms-keep-together="1">
  <h2>BẢNG KÊ CHI TIẾT THEO LOẠI PHÒNG</h2>
  <table class="room-type-summary-table">
    <thead><tr><th>Loại Phòng</th><th>Số lượng</th><th>Đêm</th><th>N.Lớn</th><th>T.Em</th><th>Phần trăm</th></tr></thead>
    <tbody class="pms-grouped-rows" data-source="rows" data-group-by="SummaryRoomTypeCode">
      <tr class="pms-group-footer"><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.SummaryRoomTypeCode}}</td><td data-pms-value-type="number" data-pms-xl-mig="015500">{{group.sum.RoomQuantity}}</td><td data-pms-value-type="number" data-pms-xl-mig="015500">{{group.sum.RoomNight}}</td><td data-pms-value-type="number" data-pms-xl-mig="015500">{{group.sum.Adult}}</td><td data-pms-value-type="number" data-pms-xl-mig="015500">{{group.sum.InfantChild}}</td><td data-pms-value-type="number" data-pms-xl-mig="015500">{{row.RoomTypePercent}}%</td></tr>
    </tbody>
  <tfoot><tr class="pms-custom-row room-report-total"><td>Tổng số phòng</td><td data-pms-value-type="number">{{aggregate.rows.distinct_count.RentalRoomId|number}}</td><td colspan="4"></td></tr></tfoot></table>
  </div>
</div>
<div class="report-footer-band"></div>
HTML;
    }

    private function css(): string
    {
        return <<<'CSS'
/* pms-number-format:legacy-comma */
/* pms-xl-css:015500 */
body { color: #111; font-family: Arial, Helvetica, sans-serif; font-size: 8px; }
.hotel-header { display: grid; grid-template-columns: 175px 1fr; align-items: center; min-height: 85px; }
.hotel-logo { display: flex; align-items: center; justify-content: flex-start; min-height: 75px; }
.hotel-logo-image { display: block; max-width: 115px; max-height: 75px; object-fit: contain; }
.hotel-logo-fallback { display: grid; place-items: center; width: 72px; height: 72px; transform: rotate(45deg); background: linear-gradient(135deg, #22a4d6, #0b6fa4); color: white; font-size: 15px; font-weight: 800; }
.hotel-information { font-size: 9px; line-height: 1.9; }
.hotel-information > div { display: grid; grid-template-columns: 82px minmax(220px, 1fr) 55px auto; column-gap: 8px; }
.hotel-information .date-label { text-align: right; }
.header-divider { margin: 0 0 7px; border: 0; border-top: 1.5px solid #000; }
h1 { margin: 0; text-align: center; font-size: 20px; line-height: 1.25; }
h2 { margin: 34px 0 12px; text-align: center; font-size: 15px; }
.report-period { display: flex; justify-content: center; gap: 26px; margin: 8px 0 16px; font-size: 9px; }
.departure-report-table, .overall-total-table, .room-type-summary-table { width: 100%; border-collapse: collapse; table-layout: fixed; } .overall-total-table { margin-top: 2px; } .overall-total-table td { border: 1px solid #c7cdd6; padding: 4px 4px; line-height: 1.15; }
.departure-report-table th, .departure-report-table td, .room-type-summary-table th, .room-type-summary-table td { border: 1px solid #c7cdd6; padding: 4px 4px; line-height: 1.15; vertical-align: middle; overflow-wrap: anywhere; }
.departure-report-table th, .room-type-summary-table th { background: #d9e1ec; text-align: center; font-weight: 700; }
.departure-report-table td:nth-child(2), .departure-report-table td:nth-child(3), .departure-report-table td:nth-child(5), .departure-report-table td:nth-child(6), .departure-report-table td:nth-child(7), .departure-report-table td:nth-child(8), .departure-report-table td:nth-child(9) { text-align: center; }
.rate-col, .services-col { text-align: right; white-space: nowrap; }
.rate-visible-0, .services-rate-0, .services-visible-0 { display: none; }
.date-row { color: #b91c1c; font-weight: bold; background: #fff; text-align: left; font-size: 9.5px; border-left-color: transparent !important; border-right-color: transparent !important; }
.company-row, .booking-row { font-weight: bold; background: #fff; text-align: left; font-size: 9px; border-left-color: transparent !important; border-right-color: transparent !important; }
.note-label { text-align: right; font-weight: bold; background: #fff; vertical-align: top; }
.note-content { font-weight: bold; background: #fff; text-align: left; white-space: pre-wrap; font-size: 9px; }
.green-text { color: #16a34a; font-weight: bold; text-align: left !important; }
.group-total-label, .group-total-value { background: #fff; font-weight: 700; }
.group-total-label { text-align: right; }.group-total-value { text-align: center; }
.room-type-summary-table td { text-align: center; }
.grand-total { margin-top: 5px; text-align: right; }
@media print { thead { display: table-header-group; } tr { break-inside: avoid; } }.report-header-band table,.report-detail-band table,.report-footer-band table{margin-top:0;margin-bottom:0}
.room-report-total td { font-weight: 600; background: #f8fafc; }
html body { width: auto !important; font-family: "DejaVu Sans", sans-serif; }
@supports (display: grid) {
    html body { font-family: Roboto, "DejaVu Sans", sans-serif; }
}
/* pms-room-reports-583-fix:start */
.rate-visible-, .rate-visible-0, .rate-visible-false,
.services-rate-, .services-rate-0, .services-rate-false,
.services-visible-, .services-visible-0, .services-visible-false { display: none; }
.departure-report-table { width: 100%; border-collapse: collapse; table-layout: auto; }
.room-type-summary-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
.departure-report-table th, .departure-report-table td, .room-type-summary-table th, .room-type-summary-table td { overflow-wrap: break-word; word-break: normal; }
.departure-report-table td:nth-child(5), .departure-report-table td:nth-child(6) { white-space: nowrap; overflow-wrap: normal; }
.departure-report-table th:nth-child(1) { width: 8.5%; }
.departure-report-table th:nth-child(2) { width: 5.5%; }
.departure-report-table th:nth-child(3) { width: 6.5%; }
.departure-report-table th:nth-child(5), .departure-report-table th:nth-child(6) { width: 12.5%; }
.departure-report-table th:nth-child(7) { width: 5%; }
.departure-report-table th:nth-child(8) { width: 6%; }
.departure-report-table th:nth-child(9) { width: 7%; }
.departure-report-table tfoot .overall-total-row td { background: #f1f5f9; border: 1px solid #c7cdd6; padding: 4px 4px; font-weight: 700; }
.room-type-summary-table th:nth-child(1) { width: 25%; }
.room-type-summary-table th:nth-child(n+2) { width: 15%; }
/* pms-room-reports-583-fix:end */
.departure-report-table th, .departure-report-table td { line-height: 1.2; padding: 3px 2px; }
.summary-section { break-inside: avoid; page-break-inside: avoid; }
CSS;
    }
};
