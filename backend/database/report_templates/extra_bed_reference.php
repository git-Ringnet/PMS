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
        $rows = DB::table('templates')->where('report', 'EXTRA_BED_STANDARD')->get(['id', 'css']);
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

    public function html(): string
    {
        return <<<'HTML'
<div class="report-header-band">
<style>.pms-template-block-extra_bed_header_band, .pms-template-block-extra_bed_header_band * { font-size: 13px !important; }</style>
<div id="extra_bed_header_band" class="pms-template-block-extra_bed_header_band" style="text-align: left; font-size: 13px; padding-top: 5px; padding-bottom: 5px; padding-left: 0px; padding-right: 0px; margin-top: 10px; margin-bottom: 10px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <table style="width: 100%; border: none; border-collapse: collapse; margin: 0; padding: 0;">
    <tr style="border: none;">
      <td style="width: 30%; border: none; padding: 0; vertical-align: top;" data-pms-value-type="string" data-pms-xl-mig="015500">
<style>.pms-template-block-extra_bed_logo, .pms-template-block-extra_bed_logo * { font-size: 14px !important; }</style>
<div id="extra_bed_logo" class="pms-template-block-extra_bed_logo" style="text-align: left; font-size: 14px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 0px; margin-bottom: 0px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px; margin-left: 20px">
  <div class="hotel-logo" style="min-height: 58px;">{{hotel.logo}}</div>
</div>
      </td>
      <td style="width: 70%; border: none; padding: 0; vertical-align: top;" data-pms-value-type="string" data-pms-xl-mig="015500">
<style>.pms-template-block-extra_bed_hotel_information, .pms-template-block-extra_bed_hotel_information * { font-size: 12px !important; }</style>
<div id="extra_bed_hotel_information" class="pms-template-block-extra_bed_hotel_information" style="text-align: right; font-size: 12px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 0px; margin-bottom: 0px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <div class="hotel-information"><div><b>Địa chỉ:</b> {{hotel.address}}</div><div><b>Người Dùng:</b> {{report.generated_by}} &nbsp; <b>Ngày:</b> {{report.generated_at}}</div></div>
</div>
      </td>
    </tr>
  </table>
</div>
<style>.pms-template-block-extra_bed_divider, .pms-template-block-extra_bed_divider * { font-size: 13px !important; }</style>
<div id="extra_bed_divider" class="pms-template-block-extra_bed_divider" style="text-align: left; font-size: 13px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 0px; margin-bottom: 6px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <hr class="header-divider">
</div>
<style>.pms-template-block-extra_bed_title, .pms-template-block-extra_bed_title * { font-size: 18px !important; }</style>
<div id="extra_bed_title" class="pms-template-block-extra_bed_title" style="text-align: center; font-size: 18px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 0px; margin-bottom: 0px; color: #1e293b; font-weight: bold; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <h1>BÁO CÁO EXTRA BED</h1>
</div>
<style>.pms-template-block-extra_bed_period, .pms-template-block-extra_bed_period * { font-size: 12px !important; }</style>
<div id="extra_bed_period" class="pms-template-block-extra_bed_period" style="text-align: center; font-size: 12px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 4px; margin-bottom: 14px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <p class="period"><b>Ngày:</b> {{parameters.p_from_date}} ~ {{parameters.p_to_date}}</p>
</div>
</div>

<table class="extra-bed-table"><thead><tr><th>Mã ĐK</th><th>Tên ĐK</th><th>Phòng</th><th>Tên khách</th><th>Loại phòng</th><th>Đến</th><th>Đi</th><th>N.Lớn/T.Em</th><th>Giá phòng</th><th>Ngày EB</th><th>SL EB</th><th>Giá EB</th><th>Thành tiền</th></tr></thead><tbody class="pms-grouped-rows" data-source="rows" data-group-configured="1" data-group-by="ServiceDateSort"><tr class="pms-group-header date-group-row" data-group-level="0" data-group-field="ServiceDateSort" data-group-sort="ASC"><td colspan="13" class="group-date-cell" data-pms-value-type="string" data-pms-xl-mig="015500"><b>Ngày: {{row.ServiceDate}}</b></td></tr><tr class="pms-detail-row"><td class="col-left" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.BookingCode}}</td><td class="col-left" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.BookingName}}</td><td class="col-center" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.Room}}</td><td class="col-left" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.Guest}}</td><td class="col-left" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.RoomType}}</td><td class="col-center" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.ArrivalDate}}</td><td class="col-center" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.DepartureDate}}</td><td class="col-center" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.AdultChild}}</td><td class="col-right" data-pms-value-type="number" data-pms-xl-mig="015500">{{row.RoomRate|number}}</td><td class="col-center" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.ServiceDate}}</td><td class="col-center" data-pms-value-type="number" data-pms-xl-mig="015500">{{row.ExtraBedQuantity|number}}</td><td class="col-right" data-pms-value-type="number" data-pms-xl-mig="015500">{{row.ExtraBedRate|number}}</td><td class="col-right" data-pms-value-type="number" data-pms-xl-mig="015500">{{row.ExtraBedTotal|number}}</td></tr></tbody><tfoot><tr class="report-total-row"><td colspan="10" class="total-label" data-pms-value-type="string" data-pms-xl-mig="015500">Tổng cộng ({{summary.row_count}} dòng):</td><td class="total-center" data-pms-value-type="number" data-pms-xl-mig="015500">{{aggregate.rows.sum.ExtraBedQuantity|number}}</td><td class="total-empty"></td><td class="total-right" data-pms-value-type="number" data-pms-xl-mig="015500">{{aggregate.rows.sum.ExtraBedTotal|number}}</td></tr></tfoot></table>
HTML;
    }

    public function contentJson(): array
    {
        $definitions = [
            ['Mã ĐK', 'BookingCode', '8%', 'left', null],
            ['Tên ĐK', 'BookingName', '12%', 'left', null],
            ['Phòng', 'Room', '6%', 'center', null],
            ['Tên khách', 'Guest', '12%', 'left', null],
            ['Loại phòng', 'RoomType', '9%', 'left', null],
            ['Đến', 'ArrivalDate', '7%', 'center', null],
            ['Đi', 'DepartureDate', '7%', 'center', null],
            ['N.Lớn/T.Em', 'AdultChild', '6%', 'center', null],
            ['Giá phòng', 'RoomRate', '8%', 'right', 'number'],
            ['Ngày EB', 'ServiceDate', '7%', 'center', null],
            ['SL EB', 'ExtraBedQuantity', '4%', 'center', 'number'],
            ['Giá EB', 'ExtraBedRate', '6%', 'right', 'number'],
            ['Thành tiền', 'ExtraBedTotal', '8%', 'right', 'number'],
        ];

        $columns = array_map(static fn (array $definition): array => [
            'header' => $definition[0],
            'value' => 'row.' . $definition[1],
            'width' => $definition[2],
            'align' => $definition[3],
            'format' => $definition[4],
        ], $definitions);

        return [
            'header' => [[
                'id' => 'extra_bed_header_band',
                'type' => 'columns',
                'columns' => [
                    ['width' => '30%', 'blocks' => [['id' => 'extra_bed_logo', 'type' => 'text', 'content' => '<div class="hotel-logo">{{hotel.logo}}</div>']]],
                    ['width' => '70%', 'blocks' => [['id' => 'extra_bed_hotel_information', 'type' => 'text', 'content' => '<div class="hotel-information"><div><b>Địa chỉ:</b> {{hotel.address}}</div><div><b>Người Dùng:</b> {{report.generated_by}} &nbsp; <b>Ngày:</b> {{report.generated_at}}</div></div>', 'style' => ['textAlign' => 'right']]]],
                ],
            ], [
                'id' => 'extra_bed_divider',
                'type' => 'divider',
                'content' => '<hr class="header-divider">',
            ], [
                'id' => 'extra_bed_title',
                'type' => 'text',
                'content' => '<h1>BÁO CÁO EXTRA BED</h1>',
                'style' => ['textAlign' => 'center', 'fontWeight' => 'bold'],
            ], [
                'id' => 'extra_bed_period',
                'type' => 'text',
                'content' => '<p class="period"><b>Ngày:</b> {{parameters.p_from_date}} ~ {{parameters.p_to_date}}</p>',
                'style' => ['textAlign' => 'center'],
            ]],
            'detail' => [[
                'id' => 'extra_bed_detail',
                'type' => 'table',
                'dataSource' => 'rows',
                'tableType' => 'dynamic',
                'tableStyle' => 'grid',
                'columns' => $columns,
                'groups' => [[
                    'id' => 'extra_bed_date_group',
                    'field' => 'ServiceDateSort',
                    'label' => '<b>Ngày: {{row.ServiceDate}}</b>',
                    'className' => 'date-group-row',
                    'sort' => 'ASC',
                ]],
                'customRows' => [[
                    'id' => 'extra_bed_report_total',
                    'scope' => 'table',
                    'position' => 'after',
                    'className' => 'report-total-row',
                    'cells' => [
                        ['id' => 'extra_bed_total_label', 'type' => 'text', 'content' => 'Tổng cộng ({{summary.row_count}} dòng):', 'colspan' => 10, 'align' => 'right'],
                        ['id' => 'extra_bed_total_qty', 'type' => 'binding', 'binding' => 'aggregate.rows.sum.ExtraBedQuantity', 'colspan' => 1, 'align' => 'center', 'format' => 'number'],
                        ['id' => 'extra_bed_total_rate_empty', 'type' => 'text', 'content' => '', 'colspan' => 1, 'align' => 'right'],
                        ['id' => 'extra_bed_total_amount', 'type' => 'binding', 'binding' => 'aggregate.rows.sum.ExtraBedTotal', 'colspan' => 1, 'align' => 'right', 'format' => 'number'],
                    ],
                ]],
            ]],
            'footer' => [],
        ];
    }

    public function css(): string
    {
        return <<<'CSS'
/* pms-number-format:legacy-comma */
body { color: #111; font-family: Arial, Helvetica, sans-serif; font-size: 8px; }
.hotel-header { display: grid; grid-template-columns: 175px 1fr; align-items: center; min-height: 55px; }
.hotel-logo { min-height: 45px; }
.hotel-logo img, .hotel-logo-image { max-width: 120px; max-height: 45px; object-fit: contain; }
.hotel-information { line-height: 1.6; }
hr, .header-divider { margin: 0 0 8px; border: 0; border-top: 1px solid #111; }
h1 { margin: 0; text-align: center; font-size: 16px; }
.period { margin: 6px 0 8px; text-align: center; }
.extra-bed-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
.extra-bed-table th, .extra-bed-table td { border: 1px solid #c7cdd6; padding: 3px 3px; line-height: 1.15; vertical-align: middle; overflow-wrap: break-word; word-break: normal; }
.extra-bed-table th { background: #d9e1ec; text-align: center; font-weight: 700; }
.extra-bed-table th:nth-child(1) { width: 8%; }
.extra-bed-table th:nth-child(2) { width: 12%; }
.extra-bed-table th:nth-child(3) { width: 6%; }
.extra-bed-table th:nth-child(4) { width: 12%; }
.extra-bed-table th:nth-child(5) { width: 9%; }
.extra-bed-table th:nth-child(6), .extra-bed-table th:nth-child(7), .extra-bed-table th:nth-child(10) { width: 7%; }
.extra-bed-table th:nth-child(8) { width: 6%; }
.extra-bed-table th:nth-child(9) { width: 8%; }
.extra-bed-table th:nth-child(11) { width: 4%; }
.extra-bed-table th:nth-child(12) { width: 6%; }
.extra-bed-table th:nth-child(13) { width: 8%; }
.extra-bed-table td.group-date-cell { background: #f4f6f8; text-align: left; font-weight: 700; }
.extra-bed-table td.col-left { text-align: left; }
.extra-bed-table td.col-center { text-align: center; }
.extra-bed-table td.col-right { text-align: right; white-space: nowrap; }
.extra-bed-table tfoot .report-total-row td { background: #f8fafc; font-weight: 700; }
.extra-bed-table tfoot .total-label { text-align: right; }
.extra-bed-table tfoot .total-center { text-align: center; }
.extra-bed-table tfoot .total-right { text-align: right; white-space: nowrap; }
@media print { thead { display: table-header-group; } tr { break-inside: avoid; } }
CSS;
    }
};
