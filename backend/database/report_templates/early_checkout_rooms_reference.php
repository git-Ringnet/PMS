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
        DB::table('templates')->where('report', 'EARLY_CHECKOUT_ROOMS_STANDARD')->update([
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
            'report' => 'EARLY_CHECKOUT_ROOMS_STANDARD',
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
                    'id' => 'early_checkout_rooms_header_band',
                    'type' => 'columns',
                    'style' => array_merge($baseStyle, ['paddingTop' => '5px', 'paddingBottom' => '5px', 'marginTop' => '10px', 'marginBottom' => '10px']),
                    'columns' => [
                        [
                            'width' => '30%',
                            'blocks' => [[
                                'id' => 'early_checkout_rooms_logo',
                                'type' => 'text',
                                'content' => '<div class="hotel-logo" style="min-height: 58px;">{{hotel.logo}}</div>',
                                'style' => array_merge($baseStyle, ['fontSize' => '14px', 'marginLeft' => '20px']),
                            ]],
                        ],
                        [
                            'width' => '70%',
                            'blocks' => [[
                                'id' => 'early_checkout_rooms_hotel_information',
                                'type' => 'text',
                                'content' => '<div class="hotel-information"><div><b>Địa chỉ:</b> {{hotel.address}}</div><div><b>Người Dùng:</b> {{report.generated_by}} &nbsp; <b>Ngày:</b> {{report.generated_at}}</div></div>',
                                'style' => array_merge($baseStyle, ['textAlign' => 'right', 'fontSize' => '12px']),
                            ]],
                        ],
                    ],
                ],
                [
                    'id' => 'early_checkout_rooms_divider',
                    'type' => 'divider',
                    'content' => '<hr class="header-divider">',
                    'style' => array_merge($baseStyle, ['marginBottom' => '6px']),
                ],
                [
                    'id' => 'early_checkout_rooms_title',
                    'type' => 'text',
                    'content' => '<h1>BÁO CÁO PHÒNG CHECKOUT SỚM</h1>',
                    'style' => array_merge($baseStyle, ['textAlign' => 'center', 'fontSize' => '18px', 'fontWeight' => 'bold']),
                ],
                [
                    'id' => 'early_checkout_rooms_period',
                    'type' => 'text',
                    'content' => '<p class="report-period"><b>Ngày checkout:</b><span>{{parameters.p_from_date}}</span><b>~</b><span>{{parameters.p_to_date}}</span></p>',
                    'style' => array_merge($baseStyle, ['textAlign' => 'center', 'fontSize' => '12px', 'marginTop' => '4px', 'marginBottom' => '14px']),
                ],
            ],
            'detail' => [
                [
                    'id' => 'early_checkout_table',
                    'type' => 'table',
                    'dataSource' => 'rows',
                    'tableType' => 'dynamic',
                    'tableStyle' => 'grid',
                    'isNew' => false,
                    'groupBy' => 'CheckoutDateGroup',
                    'groupHeader' => '<td colspan="11" class="date-row">Ngày checkout: {{row.CheckoutDateGroup}}</td>',
                    'columns' => $this->columns(),
                    'customRows' => [[
                        'id' => 'early_checkout_total_row',
                        'enabledBy' => '',
                        'scope' => 'table',
                        'level' => 0,
                        'className' => 'report-total-row',
                        'cells' => [
                            ['id' => 'total_label', 'type' => 'text', 'content' => 'Tổng cộng:', 'colspan' => 2, 'align' => 'right', 'style' => ['fontWeight' => 'bold', 'backgroundColor' => '#f8fafc']],
                            ['id' => 'total_count', 'type' => 'binding', 'binding' => 'aggregate.rows.count', 'colspan' => 1, 'align' => 'center', 'style' => ['fontWeight' => 'bold', 'backgroundColor' => '#f8fafc']],
                            ['id' => 'total_spacer', 'type' => 'text', 'content' => '', 'colspan' => 8, 'align' => 'left', 'style' => ['backgroundColor' => '#f8fafc']],
                        ],
                    ]],
                    'style' => ['fontSize' => '9px', 'marginTop' => '4px', 'marginBottom' => '0px'],
                ],
            ],
            'footer' => [],
        ];
    }

    private function columns(): array
    {
        return [
            ['header' => 'STT', 'value' => 'row.STT', 'width' => '4%', 'align' => 'center'],
            ['header' => 'Mã ĐK', 'value' => 'row.BookingId', 'width' => '7%', 'align' => 'center'],
            ['header' => 'Phòng', 'value' => 'row.Room', 'width' => '6%', 'align' => 'center'],
            ['header' => 'Loại phòng', 'value' => 'row.RoomType', 'width' => '8%', 'align' => 'center'],
            ['header' => 'Tên khách', 'value' => 'row.GuestName', 'width' => '15%', 'align' => 'left'],
            ['header' => 'Ngày đến', 'value' => 'row.ArrivalDate', 'width' => '8%', 'align' => 'center'],
            ['header' => 'Ngày đi dự kiến', 'value' => 'row.PlannedDepartureDate', 'width' => '9%', 'align' => 'center'],
            ['header' => 'Ngày checkout', 'value' => 'row.ActualCheckoutDate', 'width' => '8%', 'align' => 'center'],
            ['header' => 'Số ngày sớm', 'value' => 'row.EarlyCheckoutDays', 'width' => '6%', 'align' => 'center'],
            ['header' => 'Người checkout', 'value' => 'row.CheckoutUser', 'width' => '9%', 'align' => 'center'],
            ['header' => 'Ghi chú', 'value' => 'row.Note', 'width' => '20%', 'align' => 'left'],
        ];
    }

    private function html(): string
    {
        return <<<'HTML'
<div class="report-header-band">
<style>.pms-template-block-early_checkout_rooms_header_band, .pms-template-block-early_checkout_rooms_header_band * { font-size: 13px !important; }</style>
<div id="early_checkout_rooms_header_band" class="pms-template-block-early_checkout_rooms_header_band" style="text-align: left; font-size: 13px; padding-top: 5px; padding-bottom: 5px; padding-left: 0px; padding-right: 0px; margin-top: 10px; margin-bottom: 10px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <table style="width: 100%; border: none; border-collapse: collapse; margin: 0; padding: 0;">
    <tr style="border: none;">
      <td style="width: 30%; border: none; padding: 0; vertical-align: top;" data-pms-value-type="string" data-pms-xl-mig="015500">
<style>.pms-template-block-early_checkout_rooms_logo, .pms-template-block-early_checkout_rooms_logo * { font-size: 14px !important; }</style>
<div id="early_checkout_rooms_logo" class="pms-template-block-early_checkout_rooms_logo" style="text-align: left; font-size: 14px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 0px; margin-bottom: 0px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px; margin-left: 20px">
  <div class="hotel-logo" style="min-height: 58px;">{{hotel.logo}}</div>
</div>
      </td>
      <td style="width: 70%; border: none; padding: 0; vertical-align: top;" data-pms-value-type="string" data-pms-xl-mig="015500">
<style>.pms-template-block-early_checkout_rooms_hotel_information, .pms-template-block-early_checkout_rooms_hotel_information * { font-size: 12px !important; }</style>
<div id="early_checkout_rooms_hotel_information" class="pms-template-block-early_checkout_rooms_hotel_information" style="text-align: right; font-size: 12px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 0px; margin-bottom: 0px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <div class="hotel-information"><div><b>Địa chỉ:</b> {{hotel.address}}</div><div><b>Người Dùng:</b> {{report.generated_by}} &nbsp; <b>Ngày:</b> {{report.generated_at}}</div></div>
</div>
      </td>
    </tr>
  </table>
</div>
<style>.pms-template-block-early_checkout_rooms_divider, .pms-template-block-early_checkout_rooms_divider * { font-size: 13px !important; }</style>
<div id="early_checkout_rooms_divider" class="pms-template-block-early_checkout_rooms_divider" style="text-align: left; font-size: 13px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 0px; margin-bottom: 6px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <hr class="header-divider">
</div>
<style>.pms-template-block-early_checkout_rooms_title, .pms-template-block-early_checkout_rooms_title * { font-size: 18px !important; }</style>
<div id="early_checkout_rooms_title" class="pms-template-block-early_checkout_rooms_title" style="text-align: center; font-size: 18px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 0px; margin-bottom: 0px; color: #1e293b; font-weight: bold; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <h1>BÁO CÁO PHÒNG CHECKOUT SỚM</h1>
</div>
<style>.pms-template-block-early_checkout_rooms_period, .pms-template-block-early_checkout_rooms_period * { font-size: 12px !important; }</style>
<div id="early_checkout_rooms_period" class="pms-template-block-early_checkout_rooms_period" style="text-align: center; font-size: 12px; padding-top: 0px; padding-bottom: 0px; padding-left: 0px; padding-right: 0px; margin-top: 4px; margin-bottom: 14px; color: #1e293b; font-weight: normal; white-space: normal; border-side: all; border-style: none; border-width: 0px; border-color: #cbd5e1; border-radius: 0px">
  <p class="report-period"><b>Ngày checkout:</b><span>{{parameters.p_from_date}}</span><b>~</b><span>{{parameters.p_to_date}}</span></p>
</div>
</div>
<div class="report-detail-band">
  <table class="early-checkout-table">
    <colgroup><col style="width:4%"><col style="width:7%"><col style="width:6%"><col style="width:8%"><col style="width:15%"><col style="width:8%"><col style="width:9%"><col style="width:8%"><col style="width:6%"><col style="width:9%"><col style="width:20%"></colgroup>
    <thead><tr><th>STT</th><th>Mã ĐK</th><th>Phòng</th><th>Loại phòng</th><th>Tên khách</th><th>Ngày đến</th><th>Ngày đi dự kiến</th><th>Ngày checkout</th><th>Số ngày sớm</th><th>Người checkout</th><th>Ghi chú</th></tr></thead>
    <tbody class="pms-grouped-rows" data-source="rows" data-group-by="CheckoutDateGroup">
      <tr class="pms-group-header"><td colspan="11" class="date-row" data-pms-value-type="string" data-pms-xl-mig="015500">Ngày checkout: {{row.CheckoutDateGroup}}</td></tr>
      <tr class="pms-detail-row"><td data-pms-value-type="number" data-pms-xl-mig="015500">{{row.STT}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.BookingId}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.Room}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.RoomType}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.GuestName}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.ArrivalDate}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.PlannedDepartureDate}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.ActualCheckoutDate}}</td><td data-pms-value-type="number" data-pms-xl-mig="015500">{{row.EarlyCheckoutDays}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.CheckoutUser}}</td><td data-pms-value-type="string" data-pms-xl-mig="015500">{{row.Note}}</td></tr>
    </tbody>
    <tfoot>
      <tr class="pms-custom-row report-total-row"><td colspan="2" class="total-label" style="text-align:right;font-weight:bold;background:#f8fafc">Tổng cộng:</td><td class="total-value" style="text-align:center;font-weight:bold;background:#f8fafc" data-pms-value-type="number" data-pms-xl-mig="015500">{{aggregate.rows.count}}</td><td colspan="8" style="background:#f8fafc"></td></tr>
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
body { color: #111; font-family: Arial, Helvetica, sans-serif; font-size: 9px; }
.hotel-header { display: grid; grid-template-columns: 180px 1fr; align-items: center; min-height: 66px; }
.hotel-logo { display: flex; align-items: center; min-height: 58px; }
.hotel-logo-image { display: block; max-width: 120px; max-height: 58px; object-fit: contain; }
.hotel-information { line-height: 1.8; }
.hotel-information .generated-date { margin-left: 36px; }
.header-divider { margin: 0 0 5px; border: 0; border-top: 1.5px solid #000; }
h1 { margin: 0; text-align: center; font-size: 20px; line-height: 1.25; }
.report-period { display: flex; justify-content: center; gap: 24px; margin: 7px 0 12px; }
.early-checkout-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
.early-checkout-table th, .early-checkout-table td { border: 1px solid #b9c3d0; padding: 4px; line-height: 1.15; vertical-align: middle; overflow-wrap: anywhere; }
.early-checkout-table th { background: #d9e1ec; text-align: center; font-weight: 700; }
.early-checkout-table tbody td:nth-child(1), .early-checkout-table tbody td:nth-child(2), .early-checkout-table tbody td:nth-child(3), .early-checkout-table tbody td:nth-child(4), .early-checkout-table tbody td:nth-child(6), .early-checkout-table tbody td:nth-child(7), .early-checkout-table tbody td:nth-child(8), .early-checkout-table tbody td:nth-child(9) { text-align: center; }
.date-row { color: #b91c1c; background: #fff; font-weight: 700; text-align: left !important; }
.early-checkout-table .report-total-row td { background: #f8fafc; font-weight: 700; }
.early-checkout-table .report-total-row .total-label { text-align: right !important; }
.early-checkout-table .report-total-row .total-value { text-align: center !important; }
@media print { thead { display: table-header-group; } tr { break-inside: avoid; } }
CSS;
    }
};
