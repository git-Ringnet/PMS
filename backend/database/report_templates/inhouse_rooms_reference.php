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
        $rows = DB::table('templates')->where('report', 'INHOUSE_ROOMS_STANDARD')->get(['id', 'css']);
        foreach ($rows as $row) {
            $css = $def['css'];
            $existing = (string) ($row->css ?? '');
            if (str_contains($existing, 'pms-xl-css:015500') && ! str_contains($css, 'pms-xl-css:015500')) {
                $css = "/* pms-xl-css:015500 */\n" . $css;
            }
            if (str_contains($existing, 'pms-number-format:legacy-comma') && ! str_contains($css, 'pms-number-format:legacy-comma')) {
                $css = "/* pms-number-format:legacy-comma */\n" . $css;
            }

            DB::table('templates')->where('id', $row->id)->update([
                'content_json' => json_encode($def['content_json'], JSON_UNESCAPED_UNICODE),
                'content_html' => $def['content_html'],
                'css' => $css,
                'updated_at' => now(),
            ]);
        }
    }

    public function definition(): array
    {
        return [
            'content_json' => $this->contentJson(),
            'content_html' => $this->html(),
            'css' => $this->css(),
        ];
    }

    public function contentJson(): array
    {
        return [
            'header' => [
                [
                    'id' => 'inhouse_rooms_header_band',
                    'type' => 'columns',
                    'columns' => [
                        ['width' => '30%', 'blocks' => [['id' => 'inhouse_rooms_logo', 'type' => 'text', 'content' => '<div class="hotel-logo">{{hotel.logo}}</div>']]],
                        ['width' => '70%', 'blocks' => [['id' => 'inhouse_rooms_hotel_information', 'type' => 'text', 'content' => '<div class="hotel-information"><div><b>Địa chỉ:</b> {{hotel.address}}</div><div><b>Người Dùng:</b> {{report.generated_by}} &nbsp; <b>Ngày:</b> {{report.generated_at}}</div></div>', 'style' => ['textAlign' => 'right']]]],
                    ],
                ],
                ['id' => 'inhouse_rooms_divider', 'type' => 'divider', 'content' => '<hr class="header-divider">'],
                ['id' => 'inhouse_rooms_title', 'type' => 'text', 'content' => '<h1>BÁO CÁO PHÒNG Ở</h1>', 'style' => ['fontSize' => '18px', 'textAlign' => 'center', 'fontWeight' => 'bold']],
                ['id' => 'inhouse_rooms_period', 'type' => 'text', 'content' => '<p class="period">Ngày: {{parameters.p_from_date}} &nbsp; ~ &nbsp; {{parameters.p_to_date}}</p>', 'style' => ['fontSize' => '12px', 'textAlign' => 'center']],
            ],
            'detail' => [
                [
                    'id' => 'inhouse_table',
                    'type' => 'table',
                    'dataSource' => 'rows',
                    'tableType' => 'dynamic',
                    'tableStyle' => 'grid',
                    'groupBy' => 'StayDateSort',
                    'groups' => [
                        ['id' => 'inhouse_date_group', 'field' => 'StayDateSort', 'label' => 'Ngày: {{row.StayDateGroup}}', 'className' => 'date-group-row', 'sort' => 'ASC'],
                        ['id' => 'inhouse_company_group', 'field' => 'CompanyId', 'label' => 'Công Ty: {{row.Company|Khách lẻ}}', 'className' => 'company-group-row', 'sort' => 'SOURCE'],
                        ['id' => 'inhouse_booking_group', 'field' => 'BookingId', 'label' => 'Đăng Ký: {{row.Booking}}', 'className' => 'booking-group-row', 'sort' => 'SOURCE'],
                        ['id' => 'inhouse_booking_note', 'field' => 'BookingNote', 'label' => 'Ghi Chú: {{row.BookingNote}}', 'className' => 'booking-note-row', 'sort' => 'SOURCE', 'skipEmpty' => true],
                    ],
                    'columns' => $this->columns(),
                    'customRows' => [
                        [
                            'id' => 'inhouse_company_total',
                            'scope' => 'group',
                            'level' => 1,
                            'className' => 'subgroup-total-row',
                            'cells' => [
                                ['id' => 'ih_ct_label', 'type' => 'text', 'content' => 'Tổng Theo C.ty', 'colspan' => 1, 'align' => 'right'],
                                ['id' => 'ih_ct_rooms', 'type' => 'binding', 'binding' => 'group.distinct.RentalRoomId', 'colspan' => 1, 'align' => 'center'],
                                ['id' => 'ih_ct_sp', 'type' => 'text', 'content' => '', 'colspan' => 4, 'align' => 'left'],
                                ['id' => 'ih_ct_rn', 'type' => 'binding', 'binding' => 'group.sum.RoomNight', 'colspan' => 1, 'align' => 'center'],
                                ['id' => 'ih_ct_ad', 'type' => 'binding', 'binding' => 'group.sum.Adult', 'colspan' => 1, 'align' => 'center'],
                                ['id' => 'ih_ct_ch', 'type' => 'binding', 'binding' => 'group.sum.ChildTotal', 'colspan' => 1, 'align' => 'center'],
                                ['id' => 'ih_ct_rt', 'type' => 'binding', 'binding' => 'group.sum.Rate', 'colspan' => 1, 'align' => 'right', 'format' => 'number', 'className' => 'rate-col'],
                                ['id' => 'ih_ct_dt', 'type' => 'text', 'content' => '', 'colspan' => 1, 'align' => 'center', 'className' => 'detail-col'],
                                ['id' => 'ih_ct_sr', 'type' => 'text', 'content' => '', 'colspan' => 1, 'align' => 'left'],
                            ],
                        ],
                        [
                            'id' => 'inhouse_date_total',
                            'scope' => 'group',
                            'level' => 0,
                            'className' => 'group-total-row',
                            'cells' => [
                                ['id' => 'ih_dt_label', 'type' => 'text', 'content' => 'Tổng Theo Ngày', 'colspan' => 1, 'align' => 'right'],
                                ['id' => 'ih_dt_rooms', 'type' => 'binding', 'binding' => 'group.distinct.RentalRoomId', 'colspan' => 1, 'align' => 'center'],
                                ['id' => 'ih_dt_sp', 'type' => 'text', 'content' => '', 'colspan' => 4, 'align' => 'left'],
                                ['id' => 'ih_dt_rn', 'type' => 'binding', 'binding' => 'group.sum.RoomNight', 'colspan' => 1, 'align' => 'center'],
                                ['id' => 'ih_dt_ad', 'type' => 'binding', 'binding' => 'group.sum.Adult', 'colspan' => 1, 'align' => 'center'],
                                ['id' => 'ih_dt_ch', 'type' => 'binding', 'binding' => 'group.sum.ChildTotal', 'colspan' => 1, 'align' => 'center'],
                                ['id' => 'ih_dt_rt', 'type' => 'binding', 'binding' => 'group.sum.Rate', 'colspan' => 1, 'align' => 'right', 'format' => 'number', 'className' => 'rate-col'],
                                ['id' => 'ih_dt_dt', 'type' => 'text', 'content' => '', 'colspan' => 1, 'align' => 'center', 'className' => 'detail-col'],
                                ['id' => 'ih_dt_sr', 'type' => 'text', 'content' => '', 'colspan' => 1, 'align' => 'left'],
                            ],
                        ],
                        [
                            'id' => 'inhouse_overall_total',
                            'scope' => 'table',
                            'position' => 'after',
                            'className' => 'overall-total-row',
                            'cells' => [
                                ['id' => 'ih_ov_label', 'type' => 'text', 'content' => 'Tổng Giai Đoạn', 'colspan' => 1, 'align' => 'right'],
                                ['id' => 'ih_ov_rooms', 'type' => 'binding', 'binding' => 'aggregate.rows.distinct_count.RentalRoomId', 'colspan' => 1, 'align' => 'center', 'format' => 'number'],
                                ['id' => 'ih_ov_sp', 'type' => 'text', 'content' => '', 'colspan' => 4, 'align' => 'left'],
                                ['id' => 'ih_ov_rn', 'type' => 'binding', 'binding' => 'aggregate.rows.sum.RoomNight', 'colspan' => 1, 'align' => 'center', 'format' => 'number'],
                                ['id' => 'ih_ov_ad', 'type' => 'binding', 'binding' => 'aggregate.rows.sum.Adult', 'colspan' => 1, 'align' => 'center', 'format' => 'number'],
                                ['id' => 'ih_ov_ch', 'type' => 'binding', 'binding' => 'aggregate.rows.sum.ChildTotal', 'colspan' => 1, 'align' => 'center', 'format' => 'number'],
                                ['id' => 'ih_ov_rt', 'type' => 'binding', 'binding' => 'aggregate.rows.sum.Rate', 'colspan' => 1, 'align' => 'right', 'format' => 'number', 'className' => 'rate-col'],
                                ['id' => 'ih_ov_dt', 'type' => 'text', 'content' => '', 'colspan' => 1, 'align' => 'center', 'className' => 'detail-col'],
                                ['id' => 'ih_ov_sr', 'type' => 'text', 'content' => '', 'colspan' => 1, 'align' => 'left'],
                            ],
                        ],
                    ],
                ],
                [
                    'id' => 'inhouse_summary_title',
                    'type' => 'text',
                    'content' => '<h2>BẢNG KÊ CHI TIẾT THEO LOẠI PHÒNG</h2>',
                    'style' => ['textAlign' => 'center', 'fontWeight' => 'bold'],
                ],
                [
                    'id' => 'inhouse_summary_table',
                    'type' => 'table',
                    'dataSource' => 'rows',
                    'tableType' => 'dynamic',
                    'tableStyle' => 'grid',
                    'groupBy' => 'SummaryRoomTypeCode',
                    'columns' => [
                        ['header' => 'Loại Phòng', 'value' => 'row.SummaryRoomTypeCode', 'width' => '24%', 'align' => 'center'],
                        ['header' => 'Số lượng', 'value' => 'group.distinct.RentalRoomId', 'width' => '15%', 'align' => 'center'],
                        ['header' => 'Đêm', 'value' => 'group.sum.RoomNight', 'width' => '15%', 'align' => 'center'],
                        ['header' => 'N.Lớn', 'value' => 'group.sum.Adult', 'width' => '15%', 'align' => 'center'],
                        ['header' => 'T.Em', 'value' => 'group.sum.ChildTotal', 'width' => '15%', 'align' => 'center'],
                        ['header' => 'Phần trăm', 'value' => 'row.RoomTypePercent', 'width' => '16%', 'align' => 'center'],
                    ],
                ],
            ],
            'footer' => [],
        ];
    }

    private function columns(): array
    {
        return [
            ['header' => 'Mã ĐK', 'value' => 'row.BookingCode', 'width' => '8%', 'align' => 'center'],
            ['header' => 'Phòng', 'value' => 'row.Room', 'width' => '6%', 'align' => 'center'],
            ['header' => 'Loại Phòng', 'value' => 'row.RoomTypeCode', 'width' => '7%', 'align' => 'center'],
            ['header' => 'Tên Khách', 'value' => 'row.GuestName', 'width' => '16%', 'align' => 'left'],
            ['header' => 'Ngày Đến', 'value' => 'row.ArrivalDate', 'width' => '12%', 'align' => 'center'],
            ['header' => 'Ngày Đi', 'value' => 'row.DepartureDate', 'width' => '12%', 'align' => 'center'],
            ['header' => 'Đêm', 'value' => 'row.RoomNight', 'width' => '5%', 'align' => 'center'],
            ['header' => 'N.Lớn', 'value' => 'row.Adult', 'width' => '5%', 'align' => 'center'],
            ['header' => 'T.Em', 'value' => 'row.ChildTotalDisplay', 'width' => '5%', 'align' => 'center'],
            ['header' => 'Giá Phòng', 'value' => 'row.Rate', 'width' => '9%', 'align' => 'right', 'format' => 'number'],
            ['header' => 'Phòng trễ không tới', 'value' => 'row.NoShowLate', 'width' => '6%', 'align' => 'center'],
            ['header' => 'Yêu Cầu Đặc Biệt', 'value' => 'row.Special', 'width' => '9%', 'align' => 'left'],
        ];
    }

    public function html(): string
    {
        return <<<'HTML'
<div class="report-header-band">
<style>.pms-template-block-inhouse_rooms_header_band, .pms-template-block-inhouse_rooms_header_band * { font-size: 13px !important; }</style>
<div id="inhouse_rooms_header_band" class="pms-template-block-inhouse_rooms_header_band" style="text-align: left; font-size: 13px; padding-top: 5px; padding-bottom: 5px; padding-left: 0px; padding-right: 0px; margin-top: 10px; margin-bottom: 10px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <table style="width: 100%; border: none; border-collapse: collapse; margin: 0; padding: 0;">
    <tr style="border: none;">
      <td style="width: 30%; border: none; padding: 0; vertical-align: top;" data-pms-value-type="string" data-pms-xl-mig="015500">
<style>.pms-template-block-inhouse_rooms_logo, .pms-template-block-inhouse_rooms_logo * { font-size: 14px !important; }</style>
<div id="inhouse_rooms_logo" class="pms-template-block-inhouse_rooms_logo" style="text-align: left; font-size: 14px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 0px; margin-bottom: 0px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px; margin-left: 20px">
  <div class="hotel-logo" style="min-height: 58px;">{{hotel.logo}}</div>
</div>
      </td>
      <td style="width: 70%; border: none; padding: 0; vertical-align: top;" data-pms-value-type="string" data-pms-xl-mig="015500">
<style>.pms-template-block-inhouse_rooms_hotel_information, .pms-template-block-inhouse_rooms_hotel_information * { font-size: 12px !important; }</style>
<div id="inhouse_rooms_hotel_information" class="pms-template-block-inhouse_rooms_hotel_information" style="text-align: right; font-size: 12px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 0px; margin-bottom: 0px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <div class="hotel-information"><div><b>Địa chỉ:</b> {{hotel.address}}</div><div><b>Người Dùng:</b> {{report.generated_by}} &nbsp; <b>Ngày:</b> {{report.generated_at}}</div></div>
</div>
      </td>
    </tr>
  </table>
</div>
<style>.pms-template-block-inhouse_rooms_divider, .pms-template-block-inhouse_rooms_divider * { font-size: 13px !important; }</style>
<div id="inhouse_rooms_divider" class="pms-template-block-inhouse_rooms_divider" style="text-align: left; font-size: 13px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 0px; margin-bottom: 6px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <hr class="header-divider">
</div>
<style>.pms-template-block-inhouse_rooms_title, .pms-template-block-inhouse_rooms_title * { font-size: 18px !important; }</style>
<div id="inhouse_rooms_title" class="pms-template-block-inhouse_rooms_title" style="text-align: center; font-size: 18px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 0px; margin-bottom: 0px; color: #1e293b; font-weight: bold; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <h1>BÁO CÁO PHÒNG Ở</h1>
</div>
<style>.pms-template-block-inhouse_rooms_period, .pms-template-block-inhouse_rooms_period * { font-size: 12px !important; }</style>
<div id="inhouse_rooms_period" class="pms-template-block-inhouse_rooms_period" style="text-align: center; font-size: 12px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 4px; margin-bottom: 14px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <p class="period">Ngày: {{parameters.p_from_date}} &nbsp; ~ &nbsp; {{parameters.p_to_date}}</p>
</div>
</div>

<div class="inhouse-wrap rate-visible-{{parameters.p_show_room_rate}} detail-visible-{{parameters.p_show_detail}}" data-show-rate="{{parameters.p_show_room_rate}}" data-show-detail="{{parameters.p_show_detail}}">
<table class="inhouse-table">
  <thead><tr><th class="col-w-code">Mã ĐK</th><th class="col-w-room">Phòng</th><th class="col-w-type">Loại<br>Phòng</th><th class="col-w-guest">Tên Khách</th><th class="col-w-date">Ngày Đến</th><th class="col-w-date">Ngày Đi</th><th class="col-w-num">Đêm</th><th class="col-w-num">N.Lớn</th><th class="col-w-num">T.Em</th><th class="rate-col col-w-rate">Giá<br>Phòng</th><th class="detail-col col-w-detail">Phòng trễ /<br>Không tới</th><th class="col-w-special">Yêu Cầu<br>Đặc Biệt</th></tr></thead>
  <tbody class="pms-grouped-rows" data-source="rows" data-group-configured="1" data-group-by="StayDateSort">
    <tr class="pms-group-header date-group-row" data-group-level="0" data-group-field="StayDateSort" data-group-sort="ASC"><td colspan="12" class="date-row" data-pms-value-type="string" data-pms-xl-mig="015500">Ngày: {{row.StayDateGroup}}</td></tr>
    <tr class="pms-group-header company-group-row" data-group-level="1" data-group-field="CompanyId" data-group-sort="SOURCE"><td colspan="12" class="company-row" data-pms-value-type="string" data-pms-xl-mig="015500">Công Ty: {{row.Company|Khách lẻ}}</td></tr>
    <tr class="pms-group-header booking-group-row" data-group-level="2" data-group-field="BookingId" data-group-sort="SOURCE"><td colspan="12" class="booking-row" data-pms-value-type="string" data-pms-xl-mig="015500">Đăng Ký: {{row.Booking}}</td></tr>
    <tr class="pms-group-header booking-note-row" data-group-level="3" data-group-field="BookingNote" data-group-sort="SOURCE" data-group-skip-empty="1"><td class="note-label" data-pms-value-type="string" data-pms-xl-mig="015500">Ghi Chú:</td><td colspan="11" class="note-content" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.BookingNote}}</td></tr>
    <tr class="pms-detail-row"><td class="col-center" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.BookingCode}}</td><td class="col-center" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.Room}}</td><td class="col-center" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.RoomTypeCode}}</td><td class="col-left" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.GuestName}}</td><td class="col-center col-nowrap" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.ArrivalDate}}</td><td class="col-center col-nowrap" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.DepartureDate}}</td><td class="col-center" data-pms-value-type="number" data-pms-xl-mig="015500">{{row.RoomNight}}</td><td class="col-center" data-pms-value-type="number" data-pms-xl-mig="015500">{{row.Adult}}</td><td class="col-center" data-pms-value-type="number" data-pms-xl-mig="015500">{{row.ChildTotalDisplay}}</td><td class="rate-col col-right" data-pms-value-type="number" data-pms-xl-mig="015500">{{row.Rate|number}}</td><td class="detail-col col-center" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.NoShowLate}}</td><td class="col-left" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.Special}}</td></tr>
    <tr class="pms-group-custom-row subgroup-total-row" data-group-level="1"><td class="group-total-label" data-pms-value-type="string" data-pms-xl-mig="015500">Tổng Theo C.ty</td><td class="group-total-value" data-pms-value-type="number" data-pms-xl-mig="015500">{{group.distinct.RentalRoomId}}</td><td colspan="4"></td><td class="group-total-value" data-pms-value-type="number" data-pms-xl-mig="015500">{{group.sum.RoomNight}}</td><td class="group-total-value" data-pms-value-type="number" data-pms-xl-mig="015500">{{group.sum.Adult}}</td><td class="group-total-value" data-pms-value-type="number" data-pms-xl-mig="015500">{{group.sum.ChildTotal}}</td><td class="rate-col group-total-value col-right" data-pms-value-type="number" data-pms-xl-mig="015500">{{group.sum.Rate|number}}</td><td class="detail-col"></td><td></td></tr>
    <tr class="pms-group-custom-row group-total-row" data-group-level="0"><td class="group-total-label" data-pms-value-type="string" data-pms-xl-mig="015500">Tổng Theo Ngày</td><td class="group-total-value" data-pms-value-type="number" data-pms-xl-mig="015500">{{group.distinct.RentalRoomId}}</td><td colspan="4"></td><td class="group-total-value" data-pms-value-type="number" data-pms-xl-mig="015500">{{group.sum.RoomNight}}</td><td class="group-total-value" data-pms-value-type="number" data-pms-xl-mig="015500">{{group.sum.Adult}}</td><td class="group-total-value" data-pms-value-type="number" data-pms-xl-mig="015500">{{group.sum.ChildTotal}}</td><td class="rate-col group-total-value col-right" data-pms-value-type="number" data-pms-xl-mig="015500">{{group.sum.Rate|number}}</td><td class="detail-col"></td><td></td></tr>
  </tbody>
  <tfoot>
    <tr class="overall-total-row"><td class="group-total-label" data-pms-value-type="string" data-pms-xl-mig="015500">Tổng Giai Đoạn</td><td class="group-total-value" data-pms-value-type="number" data-pms-xl-mig="015500">{{aggregate.rows.distinct_count.RentalRoomId|number}}</td><td colspan="4"></td><td class="group-total-value" data-pms-value-type="number" data-pms-xl-mig="015500">{{aggregate.rows.sum.RoomNight|number}}</td><td class="group-total-value" data-pms-value-type="number" data-pms-xl-mig="015500">{{aggregate.rows.sum.Adult|number}}</td><td class="group-total-value" data-pms-value-type="number" data-pms-xl-mig="015500">{{aggregate.rows.sum.ChildTotal|number}}</td><td class="rate-col group-total-value col-right" data-pms-value-type="number" data-pms-xl-mig="015500">{{aggregate.rows.sum.Rate|number}}</td><td class="detail-col"></td><td></td></tr>
  </tfoot>
</table>
</div>

<div class="summary-keep-together" data-pms-keep-together="1" style="break-inside: avoid; page-break-inside: avoid; margin-top: 12px;">
  <h2>BẢNG KÊ CHI TIẾT THEO LOẠI PHÒNG</h2>
  <table class="summary-table">
    <thead><tr><th>Loại Phòng</th><th>Số lượng</th><th>Đêm</th><th>N.Lớn</th><th>T.Em</th><th>Phần trăm</th></tr></thead>
    <tbody class="pms-grouped-rows" data-source="rows" data-group-by="SummaryRoomTypeCode">
      <tr class="pms-group-footer"><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.SummaryRoomTypeCode}}</td><td data-pms-value-type="number" data-pms-xl-mig="015500">{{group.distinct.RentalRoomId}}</td><td data-pms-value-type="number" data-pms-xl-mig="015500">{{group.sum.RoomNight}}</td><td data-pms-value-type="number" data-pms-xl-mig="015500">{{group.sum.Adult}}</td><td data-pms-value-type="number" data-pms-xl-mig="015500">{{group.sum.ChildTotal}}</td><td data-pms-value-type="number" data-pms-xl-mig="015500">{{row.RoomTypePercent}}%</td></tr>
    </tbody>
    <tfoot>
      <tr class="summary-total-row"><td><b>Tổng Bảng Kê</b></td><td data-pms-value-type="number" data-pms-xl-mig="015500"><b>{{aggregate.rows.distinct_count.RentalRoomId|number}}</b></td><td data-pms-value-type="number" data-pms-xl-mig="015500"><b>{{aggregate.rows.sum.RoomNight|number}}</b></td><td data-pms-value-type="number" data-pms-xl-mig="015500"><b>{{aggregate.rows.sum.Adult|number}}</b></td><td data-pms-value-type="number" data-pms-xl-mig="015500"><b>{{aggregate.rows.sum.ChildTotal|number}}</b></td><td><b>100%</b></td></tr>
    </tfoot>
  </table>
</div>
HTML;
    }

    public function css(): string
    {
        return <<<'CSS'
/* pms-number-format:legacy-comma */
body { font-family: Arial, sans-serif; font-size: 8.5px; color: #111; }
.hotel-header { display: grid; grid-template-columns: 175px 1fr; min-height: 65px; align-items: center; }
.hotel-logo { min-height: 55px; }
.hotel-logo img, .hotel-logo-image { max-width: 115px; max-height: 55px; object-fit: contain; }
.hotel-information { font-size: 9px; line-height: 1.8; }
hr, .header-divider { border: 0; border-top: 1.5px solid #000; }
h1 { text-align: center; font-size: 20px; margin: 5px 0; }
.period { text-align: center; font-weight: bold; }
.inhouse-wrap { width: 100%; }
.inhouse-table { width: 100%; border-collapse: collapse; table-layout: auto; margin-top: 0; margin-bottom: 0; }
.summary-table { width: 100%; border-collapse: collapse; table-layout: fixed; margin-top: 0; margin-bottom: 0; }
.inhouse-table th, .inhouse-table td, .summary-table th, .summary-table td { border: 1px solid #ccc; padding: 4px; vertical-align: middle; overflow-wrap: break-word; word-break: normal; }
.inhouse-table th, .summary-table th { background: #d9e1ec; text-align: center; font-weight: 700; }
.inhouse-table th.col-w-code { width: 8%; }
.inhouse-table th.col-w-room { width: 6%; }
.inhouse-table th.col-w-type { width: 7%; }
.inhouse-table th.col-w-date { width: 12%; }
.inhouse-table th.col-w-num { width: 5%; }
.inhouse-table th.col-w-rate { width: 9%; }
.inhouse-table th.col-w-detail { width: 6%; }
.inhouse-table td.col-left { text-align: left; }
.inhouse-table td.col-center { text-align: center; }
.inhouse-table td.col-right { text-align: right; white-space: nowrap; }
.inhouse-table td.col-nowrap { white-space: nowrap; }
.inhouse-table td.date-row { color: #851c1c; font-weight: bold; text-align: left; background: #fff; }
.inhouse-table td.company-row, .inhouse-table td.booking-row { font-weight: bold; text-align: left; background: #fff; }
.inhouse-table td.note-label { font-weight: bold; text-align: left; background: #fff; }
.inhouse-table td.note-content { text-align: left; background: #fff; white-space: pre-wrap; }
.inhouse-table td.group-total-label { font-weight: bold; text-align: right; background: #f8fafc; }
.inhouse-table td.group-total-value { font-weight: bold; text-align: center; background: #f8fafc; }
.inhouse-table td.group-total-value.col-right { text-align: right; white-space: nowrap; }
.inhouse-table tr.subgroup-total-row td, .inhouse-table tr.group-total-row td { background: #f8fafc; font-weight: bold; }
.inhouse-table tfoot tr.overall-total-row td { background: #eef2f7; font-weight: bold; border: 1px solid #ccc; }
.inhouse-wrap .rate-col, .inhouse-wrap .detail-col { display: none; }
.inhouse-wrap.rate-visible-1 .rate-col,
.inhouse-wrap.rate-visible-true .rate-col,
.inhouse-wrap.detail-visible-1 .rate-col,
.inhouse-wrap.detail-visible-true .rate-col,
.inhouse-wrap.rate-visible-1 .detail-col,
.inhouse-wrap.rate-visible-true .detail-col,
.inhouse-wrap.detail-visible-1 .detail-col,
.inhouse-wrap.detail-visible-true .detail-col { display: table-cell; }
.summary-keep-together { break-inside: avoid; page-break-inside: avoid; margin-top: 12px; }
.summary-keep-together h2 { text-align: center; margin: 4px 0 6px; font-size: 14px; font-weight: 700; }
.summary-table th:nth-child(1) { width: 24%; }
.summary-table th:nth-child(2), .summary-table th:nth-child(3), .summary-table th:nth-child(4), .summary-table th:nth-child(5) { width: 15%; }
.summary-table th:nth-child(6) { width: 16%; }
.summary-table td { text-align: center; }
.summary-table tfoot .summary-total-row td { background: #f1f5f9; font-weight: 700; }
@media print { thead { display: table-header-group; } tr { break-inside: avoid; } .summary-keep-together { break-inside: avoid; page-break-inside: avoid; } }
CSS;
    }
};
