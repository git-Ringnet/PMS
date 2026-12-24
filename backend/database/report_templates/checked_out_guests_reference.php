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
        $rows = DB::table('templates')->where('report', 'CHECKED_OUT_GUESTS_STANDARD')->get(['id', 'css']);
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

    public function definition(bool $groupByCheckoutDay = true): array
    {
        return [
            'content_json' => $this->contentJson(),
            'content_html' => $this->html(),
            'css' => $this->css(),
        ];
    }

    /**
     * Kept as a no-op compatibility method for migration 2026_12_08_010000
     * which checks whether a legacy 13-column template can be transformed.
     */
    public function transformCheckoutGrouping(array $blocks, string $html, bool $rollback): ?array
    {
        return null;
    }

    public function blocks(): array
    {
        return $this->contentJson();
    }

    public function contentJson(): array
    {
        return [
            'header' => [
                [
                    'id' => 'checked_out_guests_header_band',
                    'type' => 'columns',
                    'columns' => [
                        ['width' => '30%', 'blocks' => [['id' => 'checked_out_guests_logo', 'type' => 'text', 'content' => '<div class="hotel-logo">{{hotel.logo}}</div>']]],
                        ['width' => '70%', 'blocks' => [['id' => 'checked_out_guests_hotel_information', 'type' => 'text', 'content' => '<div class="hotel-information"><div><b>Địa chỉ:</b> {{hotel.address}}</div><div><b>Người Dùng:</b> {{report.generated_by}} &nbsp; <b>Ngày:</b> {{report.generated_at}}</div></div>', 'style' => ['textAlign' => 'right']]]],
                    ],
                ],
                ['id' => 'checked_out_guests_divider', 'type' => 'divider', 'content' => '<hr class="header-divider">'],
                ['id' => 'checked_out_guests_title', 'type' => 'text', 'content' => '<h1>BÁO CÁO DANH SÁCH KHÁCH ĐÃ TRẢ PHÒNG</h1>', 'style' => ['textAlign' => 'center', 'fontWeight' => 'bold']],
                ['id' => 'checked_out_guests_period', 'type' => 'text', 'content' => '<p class="period"><b>Ngày:</b>&nbsp;&nbsp; {{parameters.p_from_date}} &nbsp;&nbsp; ~ &nbsp;&nbsp; {{parameters.p_to_date}}</p>', 'style' => ['textAlign' => 'center']],
            ],
            'detail' => [[
                'id' => 'checked_out_rows',
                'type' => 'table',
                'dataSource' => 'rows',
                'tableType' => 'dynamic',
                'tableStyle' => 'grid',
                'mergeKey' => 'RentalRoomId',
                'mergeCols' => [9],
                'groups' => [
                    [
                        'id' => 'checked_out_day_group',
                        'field' => 'CheckoutDateGroup',
                        'label' => '<b>Ngày trả phòng: {{row.CheckoutDateDisplay}}</b>',
                        'className' => 'date-group-row',
                        'sort' => 'ASC',
                        'skipEmpty' => true,
                    ],
                    [
                        'id' => 'checked_out_booking_group',
                        'field' => 'BookingGroupKey',
                        'label' => '<b>Tên ĐK: {{row.BookingName}}</b>',
                        'className' => 'booking-group-row',
                        'sort' => 'SOURCE',
                        'enabledBy' => 'parameters.p_show_booking',
                    ],
                    [
                        'id' => 'checked_out_booking_note',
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
                    ['header' => 'Ngày Đến', 'value' => 'row.ArrivalDate', 'width' => '13.5%', 'align' => 'center'],
                    ['header' => 'Ngày Đi', 'value' => 'row.DepartureDate', 'width' => '13.5%', 'align' => 'center'],
                    ['header' => 'Số Đêm', 'value' => 'row.NumOfDaysDisplay', 'width' => '5%', 'align' => 'center'],
                    ['header' => 'Quốc Tịch', 'value' => 'row.Nationality', 'width' => '7%', 'align' => 'center'],
                    ['header' => 'Ghi Chú', 'value' => 'row.RoomNote', 'width' => '14%', 'align' => 'left'],
                ],
                'customRows' => [[
                    'id' => 'checked_out_report_total',
                    'scope' => 'table',
                    'position' => 'after',
                    'className' => 'report-total-row',
                    'cells' => [
                        ['id' => 'co_tot_title', 'type' => 'text', 'content' => 'Tổng cộng:', 'colspan' => 3, 'align' => 'left'],
                        ['id' => 'co_tot_rl', 'type' => 'text', 'content' => 'Tổng số phòng', 'colspan' => 1, 'align' => 'center'],
                        ['id' => 'co_tot_rv', 'type' => 'binding', 'binding' => 'aggregate.rows.distinct_count.RentalRoomId', 'colspan' => 1, 'align' => 'center'],
                        ['id' => 'co_tot_gl', 'type' => 'text', 'content' => 'Tổng số khách', 'colspan' => 2, 'align' => 'center'],
                        ['id' => 'co_tot_gv', 'type' => 'binding', 'binding' => 'aggregate.rows.count', 'colspan' => 1, 'align' => 'center'],
                        ['id' => 'co_tot_nl', 'type' => 'text', 'content' => 'Tổng số đêm', 'colspan' => 1, 'align' => 'center'],
                        ['id' => 'co_tot_nv', 'type' => 'binding', 'binding' => 'aggregate.rows.sum.RoomNight', 'colspan' => 1, 'align' => 'center'],
                    ],
                ]],
            ]],
            'footer' => [[
                'id' => 'checked_out_summary',
                'type' => 'static-table',
                'tableStyle' => 'grid',
                'style' => ['fontSize' => '8px', 'marginTop' => '8px', 'width' => '48%', 'whiteSpace' => 'normal'],
                'columns' => [
                    ['width' => '28%'],
                    ['width' => '16%'],
                    ['width' => '40%'],
                    ['width' => '16%'],
                ],
                'rows' => [
                    ['cells' => [['content' => '<b>Phòng</b>'], ['content' => '<b>{{aggregate.rows.distinct_count.RentalRoomId}}</b>'], ['content' => '<b>Tên Khách</b>'], ['content' => '<b>{{aggregate.rows.count}}</b>']]],
                    ['cells' => [['content' => ''], ['content' => ''], ['content' => '<b>Người Việt Nam</b>'], ['content' => '<b>{{aggregate.rows.sum.IsVietnamese}}</b>']]],
                    ['cells' => [['content' => ''], ['content' => ''], ['content' => '<b>Người nước ngoài</b>'], ['content' => '<b>{{aggregate.rows.sum.IsForeign}}</b>']]],
                    ['cells' => [['content' => ''], ['content' => ''], ['content' => '<b>Khác</b>'], ['content' => '<b>{{aggregate.rows.sum.IsOther}}</b>']]],
                ],
            ]],
        ];
    }

    public function html(): string
    {
        return <<<'HTML'
<div class="report-header-band">
<style>.pms-template-block-checked_out_guests_header_band, .pms-template-block-checked_out_guests_header_band * { font-size: 13px !important; }</style>
<div id="checked_out_guests_header_band" class="pms-template-block-checked_out_guests_header_band" style="text-align: left; font-size: 13px; padding-top: 5px; padding-bottom: 5px; padding-left: 0px; padding-right: 0px; margin-top: 10px; margin-bottom: 10px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <table style="width: 100%; border: none; border-collapse: collapse; margin: 0; padding: 0;">
    <tr style="border: none;">
      <td style="width: 30%; border: none; padding: 0; vertical-align: top;" data-pms-value-type="string" data-pms-xl-mig="015500">
<style>.pms-template-block-checked_out_guests_logo, .pms-template-block-checked_out_guests_logo * { font-size: 14px !important; }</style>
<div id="checked_out_guests_logo" class="pms-template-block-checked_out_guests_logo" style="text-align: left; font-size: 14px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 0px; margin-bottom: 0px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px; margin-left: 20px">
  <div class="hotel-logo" style="min-height: 58px;">{{hotel.logo}}</div>
</div>
      </td>
      <td style="width: 70%; border: none; padding: 0; vertical-align: top;" data-pms-value-type="string" data-pms-xl-mig="015500">
<style>.pms-template-block-checked_out_guests_hotel_information, .pms-template-block-checked_out_guests_hotel_information * { font-size: 12px !important; }</style>
<div id="checked_out_guests_hotel_information" class="pms-template-block-checked_out_guests_hotel_information" style="text-align: right; font-size: 12px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 0px; margin-bottom: 0px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <div class="hotel-information"><div><b>Địa chỉ:</b> {{hotel.address}}</div><div><b>Người Dùng:</b> {{report.generated_by}} &nbsp; <b>Ngày:</b> {{report.generated_at}}</div></div>
</div>
      </td>
    </tr>
  </table>
</div>
<style>.pms-template-block-checked_out_guests_divider, .pms-template-block-checked_out_guests_divider * { font-size: 13px !important; }</style>
<div id="checked_out_guests_divider" class="pms-template-block-checked_out_guests_divider" style="text-align: left; font-size: 13px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 0px; margin-bottom: 6px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <hr class="header-divider">
</div>
<style>.pms-template-block-checked_out_guests_title, .pms-template-block-checked_out_guests_title * { font-size: 18px !important; }</style>
<div id="checked_out_guests_title" class="pms-template-block-checked_out_guests_title" style="text-align: center; font-size: 18px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 0px; margin-bottom: 0px; color: #1e293b; font-weight: bold; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <h1>BÁO CÁO DANH SÁCH KHÁCH ĐÃ TRẢ PHÒNG</h1>
</div>
<style>.pms-template-block-checked_out_guests_period, .pms-template-block-checked_out_guests_period * { font-size: 12px !important; }</style>
<div id="checked_out_guests_period" class="pms-template-block-checked_out_guests_period" style="text-align: center; font-size: 12px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 4px; margin-bottom: 14px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <p class="period"><b>Ngày:</b>&nbsp;&nbsp; {{parameters.p_from_date}} &nbsp;&nbsp; ~ &nbsp;&nbsp; {{parameters.p_to_date}}</p>
</div>
</div>

<table class="checked-out-table">
  <thead><tr><th>Mã ĐK</th><th>Phòng</th><th>Dạng<br>Phòng</th><th>Tên ĐK</th><th>Tên Khách</th><th>Ngày Đến</th><th>Ngày Đi</th><th>Số<br>Đêm</th><th>Quốc Tịch</th><th>Ghi Chú</th></tr></thead>
  <tbody class="pms-grouped-rows" data-source="rows" data-group-configured="1" data-group-by="CheckoutDateGroup" data-merge-key="RentalRoomId" data-merge-cols="9">
    <tr class="pms-group-header date-group-row" data-group-level="0" data-group-field="CheckoutDateGroup" data-group-sort="ASC" data-group-skip-empty="1"><td colspan="10" class="date-header" data-pms-value-type="string" data-pms-xl-mig="015500"><b>Ngày trả phòng: {{row.CheckoutDateDisplay}}</b></td></tr>
    <tr class="pms-group-header booking-group-row" data-group-level="1" data-group-field="BookingGroupKey" data-group-sort="SOURCE" data-group-enabled-by="parameters.p_show_booking"><td colspan="3" class="booking-header" data-pms-value-type="string" data-pms-xl-mig="015500"><b>Tên ĐK: {{row.BookingName}}</b></td><td colspan="1" class="total-label" data-pms-value-type="string" data-pms-xl-mig="015500"><b>Tổng số phòng</b></td><td colspan="1" class="total-value" data-pms-value-type="number" data-pms-xl-mig="015500"><b>{{group.distinct.RentalRoomId}}</b></td><td colspan="2" class="total-label" data-pms-value-type="string" data-pms-xl-mig="015500"><b>Tổng số khách</b></td><td colspan="1" class="total-value" data-pms-value-type="number" data-pms-xl-mig="015500"><b>{{group.count}}</b></td><td colspan="1" class="total-label" data-pms-value-type="string" data-pms-xl-mig="015500"><b>Tổng số đêm</b></td><td colspan="1" class="total-value" data-pms-value-type="number" data-pms-xl-mig="015500"><b>{{group.sum.RoomNight}}</b></td></tr>
    <tr class="pms-group-header booking-note-row" data-group-level="2" data-group-field="BookingNote" data-group-sort="SOURCE" data-group-enabled-by="parameters.p_show_note" data-group-skip-empty="1"><td colspan="10" class="note-row" data-pms-value-type="string" data-pms-xl-mig="015500"><b>Note:</b> {{row.BookingNote}}</td></tr>
    <tr class="pms-detail-row"><td class="col-center" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.BookingCodeDisplay}}</td><td class="col-center" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.RoomDisplay}}</td><td class="col-center" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.RoomTypeDisplay}}</td><td class="col-left" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.BookingNameDisplay}}</td><td class="col-left" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.GuestName}}</td><td class="col-center col-date" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.ArrivalDate}}</td><td class="col-center col-date" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.DepartureDate}}</td><td class="col-center" data-pms-value-type="number" data-pms-xl-mig="015500">{{row.NumOfDaysDisplay}}</td><td class="col-center" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.Nationality}}</td><td class="col-left col-note" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.RoomNote}}</td></tr>
  </tbody>
  <tfoot>
    <tr class="report-total-row"><td colspan="3" class="report-total-title" data-pms-value-type="string" data-pms-xl-mig="015500"><b>Tổng cộng:</b></td><td colspan="1" class="report-total-label" data-pms-value-type="string" data-pms-xl-mig="015500"><b>Tổng số phòng</b></td><td colspan="1" class="report-total-value" data-pms-value-type="number" data-pms-xl-mig="015500"><b>{{aggregate.rows.distinct_count.RentalRoomId}}</b></td><td colspan="2" class="report-total-label" data-pms-value-type="string" data-pms-xl-mig="015500"><b>Tổng số khách</b></td><td colspan="1" class="report-total-value" data-pms-value-type="number" data-pms-xl-mig="015500"><b>{{aggregate.rows.count}}</b></td><td colspan="1" class="report-total-label" data-pms-value-type="string" data-pms-xl-mig="015500"><b>Tổng số đêm</b></td><td colspan="1" class="report-total-value" data-pms-value-type="number" data-pms-xl-mig="015500"><b>{{aggregate.rows.sum.RoomNight}}</b></td></tr>
  </tfoot>
</table>

<div class="summary-keep-together" data-pms-keep-together="1" style="break-inside: avoid; page-break-inside: avoid; margin-top: 8px;">
  <table class="guest-summary">
    <tbody>
      <tr><td class="summary-label summary-room" data-pms-value-type="string" data-pms-xl-mig="015500"><b>Phòng</b></td><td class="summary-val" data-pms-value-type="number" data-pms-xl-mig="015500"><b>{{aggregate.rows.distinct_count.RentalRoomId}}</b></td><td class="summary-label" data-pms-value-type="string" data-pms-xl-mig="015500"><b>Tên Khách</b></td><td class="summary-val summary-room" data-pms-value-type="number" data-pms-xl-mig="015500"><b>{{aggregate.rows.count}}</b></td></tr>
      <tr><td></td><td></td><td class="summary-label" data-pms-value-type="string" data-pms-xl-mig="015500"><b>Người Việt Nam</b></td><td class="summary-val" data-pms-value-type="number" data-pms-xl-mig="015500"><b>{{aggregate.rows.sum.IsVietnamese}}</b></td></tr>
      <tr><td></td><td></td><td class="summary-label" data-pms-value-type="string" data-pms-xl-mig="015500"><b>Người nước ngoài</b></td><td class="summary-val" data-pms-value-type="number" data-pms-xl-mig="015500"><b>{{aggregate.rows.sum.IsForeign}}</b></td></tr>
      <tr><td></td><td></td><td class="summary-label" data-pms-value-type="string" data-pms-xl-mig="015500"><b>Khác</b></td><td class="summary-val" data-pms-value-type="number" data-pms-xl-mig="015500"><b>{{aggregate.rows.sum.IsOther}}</b></td></tr>
    </tbody>
  </table>
</div>
HTML;
    }

    public function css(): string
    {
        return <<<'CSS'
/* pms-number-format:legacy-comma */
body { color: #111; font-family: Arial, Helvetica, sans-serif; font-size: 8px; }
.report-header-band table,.report-detail-band table,.report-footer-band table{margin-top:0;margin-bottom:0}
h1 { margin: 8px 0 4px; text-align: center; font-size: 18px; font-weight: 700; }
.hotel-logo img, .hotel-logo-image { max-width: 120px; max-height: 55px; object-fit: contain; }
.header-divider { border: 0; border-top: 1px solid #111; margin: 0 0 6px; }
.period { margin: 0 0 10px; text-align: center; font-weight: 700; }
.checked-out-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
.checked-out-table th, .checked-out-table td { border: 1px solid #c6cbd2; padding: 3px 4px; vertical-align: middle; overflow-wrap: break-word; word-break: normal; line-height: 1.2; }
.checked-out-table th { background: #dce3ef; text-align: center; font-weight: 700; }
.checked-out-table th:nth-child(1) { width: 7%; }
.checked-out-table th:nth-child(2) { width: 5.5%; }
.checked-out-table th:nth-child(3) { width: 6.5%; }
.checked-out-table th:nth-child(4) { width: 13.5%; }
.checked-out-table th:nth-child(5) { width: 14.5%; }
.checked-out-table th:nth-child(6), .checked-out-table th:nth-child(7) { width: 13.5%; }
.checked-out-table th:nth-child(8) { width: 5%; }
.checked-out-table th:nth-child(9) { width: 7%; }
.checked-out-table th:nth-child(10) { width: 14%; }
.checked-out-table td.col-center { text-align: center; }
.checked-out-table td.col-left { text-align: left; }
.checked-out-table td.col-note { text-align: left; vertical-align: middle; white-space: pre-wrap; }
.checked-out-table td.date-header { background: #fff; color: #b91c1c; text-align: left; font-weight: 700; }
.checked-out-table td.booking-header { background: #f8fafc; text-align: left; font-weight: 700; }
.checked-out-table td.total-label { background: #f1f5f9; text-align: center; font-weight: 700; }
.checked-out-table td.total-value { background: #fff; text-align: center; font-weight: 700; }
.checked-out-table td.note-row { background: #fff; text-align: left; font-weight: 400; white-space: pre-wrap; }
.checked-out-table tfoot .report-total-row td { background: #dce3ef; font-weight: 700; }
.checked-out-table tfoot .report-total-title { text-align: left; }
.checked-out-table tfoot .report-total-label { text-align: center; }
.checked-out-table tfoot .report-total-value { text-align: center; }
.summary-keep-together { break-inside: avoid; page-break-inside: avoid; margin-top: 8px; }
.guest-summary { width: 48%; border-collapse: collapse; table-layout: fixed; }
.guest-summary td { border: 1px solid #c6cbd2; padding: 3px 5px; height: 16px; }
.guest-summary td:nth-child(1) { width: 28%; }
.guest-summary td:nth-child(2) { width: 16%; }
.guest-summary td:nth-child(3) { width: 40%; }
.guest-summary td:nth-child(4) { width: 16%; }
.guest-summary .summary-label { text-align: left; }
.guest-summary .summary-val { text-align: right; }
.guest-summary .summary-room { background: #dce3ef; }
@media print { thead { display: table-header-group; } tr { break-inside: avoid; } .summary-keep-together { break-inside: avoid; page-break-inside: avoid; } }
CSS;
    }
};
