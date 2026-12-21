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
        $rows = DB::table('templates')->where('report', 'DAY_USE_ROOMS_STANDARD')->get(['id', 'css']);
        foreach ($rows as $row) {
            $css = $def['css'];
            $existing = (string) ($row->css ?? '');
            if (str_contains($existing, 'pms-xl-css:015500') && ! str_contains($css, 'pms-xl-css:015500')) {
                $css = str_replace(
                    "/* pms-number-format:legacy-comma */\n",
                    "/* pms-number-format:legacy-comma */\n/* pms-xl-css:015500 */\n",
                    $css
                );
            }
            if (! str_contains($css, 'pms-number-format:legacy-comma')) {
                $css = "/* pms-number-format:legacy-comma */\n" . $css;
            }

            DB::table('templates')->where('id', $row->id)->update([
                'page_size' => $def['page_size'],
                'page_orientation' => $def['page_orientation'],
                'margin_top' => $def['margin_top'],
                'margin_right' => $def['margin_right'],
                'margin_bottom' => $def['margin_bottom'],
                'margin_left' => $def['margin_left'],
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
            'report' => 'DAY_USE_ROOMS_STANDARD',
            'page_size' => 'A4',
            'page_orientation' => 'landscape',
            'margin_top' => 6,
            'margin_right' => 5,
            'margin_bottom' => 6,
            'margin_left' => 5,
            'content_json' => $this->contentJson(),
            'content_html' => $this->html(),
            'css' => $this->css(),
        ];
    }

    public function contentJson(): array
    {
        return [
            'header' => [[
                'id' => 'day_use_rooms_header_band',
                'type' => 'columns',
                'columns' => [
                    ['width' => '30%', 'blocks' => [['id' => 'day_use_rooms_logo', 'type' => 'text', 'content' => '<div class="hotel-logo">{{hotel.logo}}</div>']]],
                    ['width' => '70%', 'blocks' => [['id' => 'day_use_rooms_hotel_information', 'type' => 'text', 'content' => '<div class="hotel-information"><div><b>Địa chỉ:</b> {{hotel.address}}</div><div><b>Người Dùng:</b> {{report.generated_by}} &nbsp; <b>Ngày:</b> {{report.generated_at}}</div></div>', 'style' => ['textAlign' => 'right']]]],
                ],
            ], [
                'id' => 'day_use_rooms_divider',
                'type' => 'divider',
                'content' => '<hr class="header-divider">',
            ], [
                'id' => 'day_use_rooms_title',
                'type' => 'text',
                'content' => '<h1>BÁO CÁO PHÒNG Ở TRONG NGÀY (DAY USE)</h1>',
                'style' => ['textAlign' => 'center', 'fontWeight' => 'bold'],
            ], [
                'id' => 'day_use_rooms_period',
                'type' => 'text',
                'content' => '<p class="report-period">Ngày: {{parameters.p_from_date}} &nbsp;~&nbsp; {{parameters.p_to_date}}</p>',
                'style' => ['textAlign' => 'center'],
            ]],
            'detail' => [[
                'id' => 'day_use_table',
                'type' => 'table',
                'dataSource' => 'rows',
                'tableType' => 'dynamic',
                'tableStyle' => 'grid',
                'tableClassName' => 'day-use-table',
                'isNew' => false,
                'groupBy' => 'ArrivalDateSort',
                'groups' => [[
                    'id' => 'day_use_arrival_group',
                    'field' => 'ArrivalDateSort',
                    'label' => 'Ngày đến: {{row.ArrivalDateOnly}}',
                    'className' => 'date-group-row',
                    'sort' => 'ASC',
                ]],
                'columns' => $this->columns(),
                'customRows' => [[
                    'id' => 'day_use_report_total',
                    'enabledBy' => 'aggregate.rows.count',
                    'scope' => 'table',
                    'level' => 0,
                    'position' => 'after',
                    'className' => 'report-total-row',
                    'cells' => [
                        ['id' => 'day_use_total_label', 'type' => 'text', 'content' => 'Tổng toàn bộ:', 'colspan' => 2, 'align' => 'left', 'className' => 'total-label', 'style' => ['fontWeight' => 'bold', 'backgroundColor' => '#d9e1ec']],
                        ['id' => 'day_use_total_rooms', 'type' => 'binding', 'binding' => 'aggregate.rows.distinct_count.RentalRoomId', 'colspan' => 1, 'align' => 'center', 'valueType' => 'number', 'className' => 'total-value', 'style' => ['fontWeight' => 'bold', 'backgroundColor' => '#d9e1ec']],
                        ['id' => 'day_use_total_spacer', 'type' => 'text', 'content' => '', 'colspan' => 3, 'align' => 'left', 'style' => ['backgroundColor' => '#d9e1ec']],
                        ['id' => 'day_use_total_guests', 'type' => 'text', 'content' => '{{aggregate.rows.sum.Adult|number}}/{{aggregate.rows.sum.ChildTotal|number}}', 'colspan' => 1, 'align' => 'center', 'valueType' => 'string', 'className' => 'total-value', 'style' => ['fontWeight' => 'bold', 'backgroundColor' => '#d9e1ec']],
                        ['id' => 'day_use_total_rate', 'type' => 'binding', 'binding' => 'aggregate.rows.sum.Rate', 'colspan' => 1, 'align' => 'right', 'format' => 'number', 'valueType' => 'number', 'className' => 'total-value total-rate', 'style' => ['fontWeight' => 'bold', 'backgroundColor' => '#d9e1ec']],
                        ['id' => 'day_use_total_note_empty', 'type' => 'text', 'content' => '', 'colspan' => 1, 'align' => 'left', 'style' => ['backgroundColor' => '#d9e1ec']],
                    ],
                ]],
            ]],
            'footer' => [],
        ];
    }

    private function columns(): array
    {
        return [
            ['header' => 'Mã ĐK', 'value' => 'row.BookingId', 'width' => '9%', 'align' => 'center'],
            ['header' => 'Công Ty', 'value' => 'row.Company', 'width' => '17%', 'align' => 'left'],
            ['header' => 'Phòng', 'value' => 'row.Room', 'width' => '7%', 'align' => 'center'],
            ['header' => 'Loại Phòng', 'value' => 'row.RoomType', 'width' => '9%', 'align' => 'center'],
            ['header' => 'Ngày Đến', 'value' => 'row.ArrivalDate', 'width' => '12%', 'align' => 'center'],
            ['header' => 'Ngày Đi', 'value' => 'row.DepartureDate', 'width' => '12%', 'align' => 'center'],
            ['header' => 'N.Lớn/T.Em', 'value' => 'row.AdultChild', 'width' => '8%', 'align' => 'center', 'valueType' => 'string'],
            ['header' => 'Giá Phòng', 'value' => 'row.Rate', 'width' => '10%', 'align' => 'right', 'format' => 'number'],
            ['header' => 'Ghi Chú', 'value' => 'row.Note', 'width' => '16%', 'align' => 'left'],
        ];
    }

    public function html(): string
    {
        return <<<'HTML'
<div class="report-header-band">
<style>.pms-template-block-day_use_rooms_header_band, .pms-template-block-day_use_rooms_header_band * { font-size: 13px !important; }</style>
<div id="day_use_rooms_header_band" class="pms-template-block-day_use_rooms_header_band" style="text-align: left; font-size: 13px; padding-top: 5px; padding-bottom: 5px; padding-left: 0px; padding-right: 0px; margin-top: 10px; margin-bottom: 10px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <table style="width: 100%; border: none; border-collapse: collapse; margin: 0; padding: 0;">
    <tr style="border: none;">
      <td style="width: 30%; border: none; padding: 0; vertical-align: top;" data-pms-value-type="string" data-pms-xl-mig="015500">
<style>.pms-template-block-day_use_rooms_logo, .pms-template-block-day_use_rooms_logo * { font-size: 14px !important; }</style>
<div id="day_use_rooms_logo" class="pms-template-block-day_use_rooms_logo" style="text-align: left; font-size: 14px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 0px; margin-bottom: 0px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px; margin-left: 20px">
  <div class="hotel-logo" style="min-height: 58px;">{{hotel.logo}}</div>
</div>
      </td>
      <td style="width: 70%; border: none; padding: 0; vertical-align: top;" data-pms-value-type="string" data-pms-xl-mig="015500">
<style>.pms-template-block-day_use_rooms_hotel_information, .pms-template-block-day_use_rooms_hotel_information * { font-size: 12px !important; }</style>
<div id="day_use_rooms_hotel_information" class="pms-template-block-day_use_rooms_hotel_information" style="text-align: right; font-size: 12px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 0px; margin-bottom: 0px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <div class="hotel-information"><div><b>Địa chỉ:</b> {{hotel.address}}</div><div><b>Người Dùng:</b> {{report.generated_by}} &nbsp; <b>Ngày:</b> {{report.generated_at}}</div></div>
</div>
      </td>
    </tr>
  </table>
</div>
<style>.pms-template-block-day_use_rooms_divider, .pms-template-block-day_use_rooms_divider * { font-size: 13px !important; }</style>
<div id="day_use_rooms_divider" class="pms-template-block-day_use_rooms_divider" style="text-align: left; font-size: 13px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 0px; margin-bottom: 6px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <hr class="header-divider">
</div>
<style>.pms-template-block-day_use_rooms_title, .pms-template-block-day_use_rooms_title * { font-size: 18px !important; }</style>
<div id="day_use_rooms_title" class="pms-template-block-day_use_rooms_title" style="text-align: center; font-size: 18px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 0px; margin-bottom: 0px; color: #1e293b; font-weight: bold; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <h1>BÁO CÁO PHÒNG Ở TRONG NGÀY (DAY USE)</h1>
</div>
<style>.pms-template-block-day_use_rooms_period, .pms-template-block-day_use_rooms_period * { font-size: 12px !important; }</style>
<div id="day_use_rooms_period" class="pms-template-block-day_use_rooms_period" style="text-align: center; font-size: 12px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 4px; margin-bottom: 14px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <p class="report-period">Ngày: {{parameters.p_from_date}} &nbsp;~&nbsp; {{parameters.p_to_date}}</p>
</div>
</div>
<div class="report-detail-band">
<table class="day-use-table"><colgroup><col style="width:9%"><col style="width:17%"><col style="width:7%"><col style="width:9%"><col style="width:12%"><col style="width:12%"><col style="width:8%"><col style="width:10%"><col style="width:16%"></colgroup><thead><tr><th>Mã ĐK</th><th>Công Ty</th><th>Phòng</th><th>Loại Phòng</th><th>Ngày Đến</th><th>Ngày Đi</th><th>N.Lớn/T.Em</th><th>Giá Phòng</th><th>Ghi Chú</th></tr></thead><tbody class="pms-grouped-rows" data-source="rows" data-group-configured="1" data-group-by="ArrivalDateSort"><tr class="pms-group-header date-group-row" data-group-level="0" data-group-field="ArrivalDateSort" data-group-sort="ASC"><td colspan="9" class="date-row" data-pms-value-type="string" data-pms-xl-mig="015500">Ngày đến: {{row.ArrivalDateOnly}}</td></tr><tr class="pms-detail-row"><td class="col-center" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.BookingId}}</td><td class="col-left" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.Company}}</td><td class="col-center" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.Room}}</td><td class="col-center" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.RoomType}}</td><td class="col-center" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.ArrivalDate}}</td><td class="col-center" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.DepartureDate}}</td><td class="col-center" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.AdultChild}}</td><td class="col-right" data-pms-value-type="number" data-pms-xl-mig="015500">{{row.Rate|number}}</td><td class="col-left" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.Note}}</td></tr></tbody><tfoot><tr class="pms-custom-row report-total-row" data-visible-by="aggregate.rows.count"><td colspan="2" class="total-label" data-pms-value-type="string" data-pms-xl-mig="015500">Tổng toàn bộ:</td><td class="total-value" data-pms-value-type="number" data-pms-xl-mig="015500">{{aggregate.rows.distinct_count.RentalRoomId}}</td><td colspan="3"></td><td class="total-value" data-pms-value-type="string" data-pms-xl-mig="015500">{{aggregate.rows.sum.Adult|number}}/{{aggregate.rows.sum.ChildTotal|number}}</td><td class="total-value total-rate" data-pms-value-type="number" data-pms-xl-mig="015500">{{aggregate.rows.sum.Rate|number}}</td><td></td></tr></tfoot></table>
</div>
HTML;
    }

    public function css(): string
    {
        return <<<'CSS'
/* pms-number-format:legacy-comma */
body { font-family: Arial, sans-serif; color: #111; font-size: 9px; }
.hotel-header { display: grid; grid-template-columns: 180px 1fr; min-height: 58px; align-items: center; }
.hotel-logo img, .hotel-logo-image { max-width: 120px; max-height: 52px; object-fit: contain; }
.header-divider { border: 0; border-top: 1px solid #111; margin: 4px 0 8px; }
h1 { text-align: center; font-size: 18px; margin: 5px 0; }
.report-period { text-align: center; margin: 4px 0 10px; }
.day-use-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
.day-use-table th, .day-use-table td { border: 1px solid #b8c0cc; padding: 4px; vertical-align: middle; overflow-wrap: break-word; word-break: normal; }
.day-use-table th { background: #d9e1ec; text-align: center; vertical-align: middle; font-weight: 700; }
.day-use-table th:nth-child(1) { width: 9%; }
.day-use-table th:nth-child(2) { width: 17%; }
.day-use-table th:nth-child(3) { width: 7%; }
.day-use-table th:nth-child(4) { width: 9%; }
.day-use-table th:nth-child(5), .day-use-table th:nth-child(6) { width: 12%; }
.day-use-table th:nth-child(7) { width: 8%; }
.day-use-table th:nth-child(8) { width: 10%; }
.day-use-table th:nth-child(9) { width: 16%; }
.day-use-table td.date-row { color: #dc2626; font-weight: 700; background: #fff; text-align: left; }
.day-use-table td.col-left { text-align: left; }
.day-use-table td.col-center { text-align: center; }
.day-use-table td.col-right { text-align: right; white-space: nowrap; }
.day-use-table tfoot .report-total-row td { background: #d9e1ec; font-weight: 700; }
.day-use-table tfoot .total-label { text-align: left; }
.day-use-table tfoot .total-value { text-align: center; }
.day-use-table tfoot .total-rate { text-align: right; white-space: nowrap; }
.report-header-band table, .report-detail-band table, .report-footer-band table { margin-top: 0; margin-bottom: 0; }
@media print { thead { display: table-header-group; } tr { break-inside: avoid; } }
CSS;
    }
};
