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
        $rows = DB::table('templates')->where('report', 'CHECKED_IN_GUESTS_STANDARD')->get(['id', 'css']);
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
                    'id' => 'checked_in_guests_header_band',
                    'type' => 'columns',
                    'columns' => [
                        ['width' => '30%', 'blocks' => [['id' => 'checked_in_guests_logo', 'type' => 'text', 'content' => '<div class="hotel-logo">{{hotel.logo}}</div>']]],
                        ['width' => '70%', 'blocks' => [['id' => 'checked_in_guests_hotel_information', 'type' => 'text', 'content' => '<div class="hotel-information"><div><b>Địa chỉ:</b> {{hotel.address}}</div><div><b>Người Dùng:</b> {{report.generated_by}} &nbsp; <b>Ngày:</b> {{report.generated_at}}</div></div>', 'style' => ['textAlign' => 'right']]]],
                    ],
                ],
                ['id' => 'checked_in_guests_divider', 'type' => 'divider', 'content' => '<hr class="header-divider">'],
                ['id' => 'checked_in_guests_title', 'type' => 'text', 'content' => '<h1>BÁO CÁO DANH SÁCH KHÁCH ĐÃ NHẬN PHÒNG</h1>', 'style' => ['textAlign' => 'center', 'fontWeight' => 'bold']],
                ['id' => 'checked_in_guests_period', 'type' => 'text', 'content' => '<p class="period">Ngày: {{parameters.p_from_date}} &nbsp; ~ &nbsp; {{parameters.p_to_date}}</p>', 'style' => ['textAlign' => 'center']],
            ],
            'detail' => [[
                'id' => 'checked_in_rows',
                'type' => 'table',
                'dataSource' => 'rows',
                'tableType' => 'dynamic',
                'tableStyle' => 'grid',
                'mergeKey' => 'RentalRoomId',
                'mergeCols' => [9],
                'groups' => [
                    [
                        'id' => 'checked_in_date_group',
                        'field' => 'ArrivalDateGroup',
                        'label' => '<b>Ngày nhận phòng: {{row.ArrivalDateLabel}}</b>',
                        'className' => 'date-group-row',
                        'sort' => 'ASC',
                        'skipEmpty' => true,
                    ],
                    [
                        'id' => 'checked_in_booking_group',
                        'field' => 'BookingGroupKey',
                        'label' => '<b>Tên ĐK: {{row.BookingName}}</b>',
                        'className' => 'booking-group-row',
                        'sort' => 'SOURCE',
                        'enabledBy' => 'parameters.p_show_booking',
                    ],
                    [
                        'id' => 'checked_in_booking_note',
                        'field' => 'BookingNote',
                        'label' => '<b>Note:</b> {{row.BookingNote}}',
                        'className' => 'booking-note-row',
                        'sort' => 'SOURCE',
                        'enabledBy' => 'parameters.p_show_note',
                        'skipEmpty' => true,
                    ],
                ],
                'columns' => [
                    ['header' => 'Mã ĐK', 'value' => 'row.BookingCodeDisplay', 'width' => '7%', 'align' => 'center'],
                    ['header' => 'Phòng', 'value' => 'row.RoomDisplay', 'width' => '5.5%', 'align' => 'center'],
                    ['header' => 'Dạng Phòng', 'value' => 'row.RoomTypeDisplay', 'width' => '6.5%', 'align' => 'center'],
                    ['header' => 'Tên ĐK', 'value' => 'row.BookingNameDisplay', 'width' => '13.5%', 'align' => 'left'],
                    ['header' => 'Tên Khách', 'value' => 'row.GuestName', 'width' => '14.5%', 'align' => 'left'],
                    ['header' => 'Ngày Đến', 'value' => 'row.ActualArrivalDate', 'width' => '13.5%', 'align' => 'center'],
                    ['header' => 'Ngày Đi', 'value' => 'row.DepartureDate', 'width' => '13.5%', 'align' => 'center'],
                    ['header' => 'Số Đêm', 'value' => 'row.NumOfDaysDisplay', 'width' => '5%', 'align' => 'center'],
                    ['header' => 'Quốc Tịch', 'value' => 'row.Nationality', 'width' => '7%', 'align' => 'center'],
                    ['header' => 'Ghi Chú', 'value' => 'row.RoomNote', 'width' => '14%', 'align' => 'left'],
                ],
                'customRows' => [[
                    'id' => 'checked_in_report_total',
                    'scope' => 'table',
                    'position' => 'after',
                    'className' => 'report-total-row',
                    'cells' => [
                        ['id' => 'ci_tot_title', 'type' => 'text', 'content' => 'Tổng cộng:', 'colspan' => 3, 'align' => 'left'],
                        ['id' => 'ci_tot_rl', 'type' => 'text', 'content' => 'Tổng số phòng', 'colspan' => 1, 'align' => 'center'],
                        ['id' => 'ci_tot_rv', 'type' => 'binding', 'binding' => 'aggregate.rows.distinct_count.RentalRoomId', 'colspan' => 1, 'align' => 'center'],
                        ['id' => 'ci_tot_gl', 'type' => 'text', 'content' => 'Tổng số khách', 'colspan' => 2, 'align' => 'center'],
                        ['id' => 'ci_tot_gv', 'type' => 'binding', 'binding' => 'aggregate.rows.count', 'colspan' => 1, 'align' => 'center'],
                        ['id' => 'ci_tot_nl', 'type' => 'text', 'content' => 'Tổng số đêm', 'colspan' => 1, 'align' => 'center'],
                        ['id' => 'ci_tot_nv', 'type' => 'binding', 'binding' => 'aggregate.rows.sum.NumOfDays', 'colspan' => 1, 'align' => 'center'],
                    ],
                ]],
            ]],
            'footer' => [],
        ];
    }

    public function html(): string
    {
        return <<<'HTML'
<div class="report-header-band">
<style>.pms-template-block-checked_in_guests_header_band, .pms-template-block-checked_in_guests_header_band * { font-size: 13px !important; }</style>
<div id="checked_in_guests_header_band" class="pms-template-block-checked_in_guests_header_band" style="text-align: left; font-size: 13px; padding-top: 5px; padding-bottom: 5px; padding-left: 0px; padding-right: 0px; margin-top: 10px; margin-bottom: 10px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <table style="width: 100%; border: none; border-collapse: collapse; margin: 0; padding: 0;">
    <tr style="border: none;">
      <td style="width: 30%; border: none; padding: 0; vertical-align: top;" data-pms-value-type="string" data-pms-xl-mig="015500">
<style>.pms-template-block-checked_in_guests_logo, .pms-template-block-checked_in_guests_logo * { font-size: 14px !important; }</style>
<div id="checked_in_guests_logo" class="pms-template-block-checked_in_guests_logo" style="text-align: left; font-size: 14px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 0px; margin-bottom: 0px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px; margin-left: 20px">
  <div class="hotel-logo" style="min-height: 58px;">{{hotel.logo}}</div>
</div>
      </td>
      <td style="width: 70%; border: none; padding: 0; vertical-align: top;" data-pms-value-type="string" data-pms-xl-mig="015500">
<style>.pms-template-block-checked_in_guests_hotel_information, .pms-template-block-checked_in_guests_hotel_information * { font-size: 12px !important; }</style>
<div id="checked_in_guests_hotel_information" class="pms-template-block-checked_in_guests_hotel_information" style="text-align: right; font-size: 12px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 0px; margin-bottom: 0px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <div class="hotel-information"><div><b>Địa chỉ:</b> {{hotel.address}}</div><div><b>Người Dùng:</b> {{report.generated_by}} &nbsp; <b>Ngày:</b> {{report.generated_at}}</div></div>
</div>
      </td>
    </tr>
  </table>
</div>
<style>.pms-template-block-checked_in_guests_divider, .pms-template-block-checked_in_guests_divider * { font-size: 13px !important; }</style>
<div id="checked_in_guests_divider" class="pms-template-block-checked_in_guests_divider" style="text-align: left; font-size: 13px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 0px; margin-bottom: 6px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <hr class="header-divider">
</div>
<style>.pms-template-block-checked_in_guests_title, .pms-template-block-checked_in_guests_title * { font-size: 18px !important; }</style>
<div id="checked_in_guests_title" class="pms-template-block-checked_in_guests_title" style="text-align: center; font-size: 18px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 0px; margin-bottom: 0px; color: #1e293b; font-weight: bold; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <h1>BÁO CÁO DANH SÁCH KHÁCH ĐÃ NHẬN PHÒNG</h1>
</div>
<style>.pms-template-block-checked_in_guests_period, .pms-template-block-checked_in_guests_period * { font-size: 12px !important; }</style>
<div id="checked_in_guests_period" class="pms-template-block-checked_in_guests_period" style="text-align: center; font-size: 12px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 4px; margin-bottom: 14px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <p class="period">Ngày: {{parameters.p_from_date}} &nbsp; ~ &nbsp; {{parameters.p_to_date}}</p>
</div>
</div>

<table class="checked-in-table">
  <thead><tr><th>Mã ĐK</th><th>Phòng</th><th>Dạng<br>Phòng</th><th>Tên ĐK</th><th>Tên Khách</th><th>Ngày Đến</th><th>Ngày Đi</th><th>Số<br>Đêm</th><th>Quốc Tịch</th><th>Ghi Chú</th></tr></thead>
  <tbody class="pms-grouped-rows" data-source="rows" data-group-configured="1" data-group-by="ArrivalDateGroup" data-merge-key="RentalRoomId" data-merge-cols="9">
    <tr class="pms-group-header date-group-row" data-group-level="0" data-group-field="ArrivalDateGroup" data-group-sort="ASC" data-group-skip-empty="1"><td colspan="10" class="date-header" data-pms-value-type="string" data-pms-xl-mig="015500"><b>Ngày nhận phòng: {{row.ArrivalDateLabel}}</b></td></tr>
    <tr class="pms-group-header booking-group-row" data-group-level="1" data-group-field="BookingGroupKey" data-group-sort="SOURCE" data-group-enabled-by="parameters.p_show_booking"><td colspan="3" class="booking-header" data-pms-value-type="string" data-pms-xl-mig="015500"><b>Tên ĐK: {{row.BookingName}}</b></td><td colspan="1" class="total-label" data-pms-value-type="string" data-pms-xl-mig="015500"><b>Tổng số phòng</b></td><td colspan="1" class="total-value" data-pms-value-type="number" data-pms-xl-mig="015500"><b>{{group.distinct.RentalRoomId}}</b></td><td colspan="2" class="total-label" data-pms-value-type="string" data-pms-xl-mig="015500"><b>Tổng số khách</b></td><td colspan="1" class="total-value" data-pms-value-type="number" data-pms-xl-mig="015500"><b>{{group.count}}</b></td><td colspan="1" class="total-label" data-pms-value-type="string" data-pms-xl-mig="015500"><b>Tổng số đêm</b></td><td colspan="1" class="total-value" data-pms-value-type="number" data-pms-xl-mig="015500"><b>{{group.sum.NumOfDays}}</b></td></tr>
    <tr class="pms-group-header booking-note-row" data-group-level="2" data-group-field="BookingNote" data-group-sort="SOURCE" data-group-enabled-by="parameters.p_show_note" data-group-skip-empty="1"><td colspan="10" class="note-row" data-pms-value-type="string" data-pms-xl-mig="015500"><b>Note:</b> {{row.BookingNote}}</td></tr>
    <tr class="pms-detail-row"><td class="col-center" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.BookingCodeDisplay}}</td><td class="col-center" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.RoomDisplay}}</td><td class="col-center" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.RoomTypeDisplay}}</td><td class="col-left" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.BookingNameDisplay}}</td><td class="col-left" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.GuestName}}</td><td class="col-center col-date" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.ActualArrivalDate}}</td><td class="col-center col-date" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.DepartureDate}}</td><td class="col-center" data-pms-value-type="number" data-pms-xl-mig="015500">{{row.NumOfDaysDisplay}}</td><td class="col-center" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.Nationality}}</td><td class="col-left col-note" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.RoomNote}}</td></tr>
  </tbody>
  <tfoot>
    <tr class="report-total-row"><td colspan="3" class="report-total-title" data-pms-value-type="string" data-pms-xl-mig="015500"><b>Tổng cộng:</b></td><td colspan="1" class="report-total-label" data-pms-value-type="string" data-pms-xl-mig="015500"><b>Tổng số phòng</b></td><td colspan="1" class="report-total-value" data-pms-value-type="number" data-pms-xl-mig="015500"><b>{{aggregate.rows.distinct_count.RentalRoomId}}</b></td><td colspan="2" class="report-total-label" data-pms-value-type="string" data-pms-xl-mig="015500"><b>Tổng số khách</b></td><td colspan="1" class="report-total-value" data-pms-value-type="number" data-pms-xl-mig="015500"><b>{{aggregate.rows.count}}</b></td><td colspan="1" class="report-total-label" data-pms-value-type="string" data-pms-xl-mig="015500"><b>Tổng số đêm</b></td><td colspan="1" class="report-total-value" data-pms-value-type="number" data-pms-xl-mig="015500"><b>{{aggregate.rows.sum.NumOfDays}}</b></td></tr>
  </tfoot>
</table>
HTML;
    }

    public function css(): string
    {
        return <<<'CSS'
/* pms-number-format:legacy-comma */
body { color: #111; font-family: Arial, Helvetica, sans-serif; font-size: 8px; }
h1 { margin: 8px 0 4px; text-align: center; font-size: 18px; font-weight: 700; }
.hotel-logo img, .hotel-logo-image { max-width: 120px; max-height: 55px; object-fit: contain; }
.header-divider { border: 0; border-top: 1px solid #111; margin: 0 0 6px; }
.period { margin: 0 0 10px; text-align: center; font-weight: 700; }
.checked-in-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
.checked-in-table th, .checked-in-table td { border: 1px solid #c6cbd2; padding: 3px 4px; vertical-align: middle; overflow-wrap: break-word; word-break: normal; line-height: 1.2; }
.checked-in-table th { background: #dce3ef; text-align: center; font-weight: 700; }
.checked-in-table th:nth-child(1) { width: 7%; }
.checked-in-table th:nth-child(2) { width: 5.5%; }
.checked-in-table th:nth-child(3) { width: 6.5%; }
.checked-in-table th:nth-child(4) { width: 13.5%; }
.checked-in-table th:nth-child(5) { width: 14.5%; }
.checked-in-table th:nth-child(6), .checked-in-table th:nth-child(7) { width: 13.5%; }
.checked-in-table th:nth-child(8) { width: 5%; }
.checked-in-table th:nth-child(9) { width: 7%; }
.checked-in-table th:nth-child(10) { width: 14%; }
.checked-in-table td.col-center { text-align: center; }
.checked-in-table td.col-left { text-align: left; }
.checked-in-table td.col-note { text-align: left; vertical-align: middle; white-space: pre-wrap; }
.checked-in-table td.date-header { background: #fff; color: #b91c1c; text-align: left; font-weight: 700; }
.checked-in-table td.booking-header { background: #f8fafc; text-align: left; font-weight: 700; }
.checked-in-table td.total-label { background: #f1f5f9; text-align: center; font-weight: 700; }
.checked-in-table td.total-value { background: #fff; text-align: center; font-weight: 700; }
.checked-in-table td.note-row { background: #fff; text-align: left; font-weight: 400; white-space: pre-wrap; }
.checked-in-table tfoot .report-total-row td { background: #dce3ef; font-weight: 700; }
.checked-in-table tfoot .report-total-title { text-align: left; }
.checked-in-table tfoot .report-total-label { text-align: center; }
.checked-in-table tfoot .report-total-value { text-align: center; }
@media print { thead { display: table-header-group; } tr { break-inside: avoid; } }
CSS;
    }
};
