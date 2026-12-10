<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->applyAll(false);
    }

    public function down(): void
    {
        $this->applyAll(true);
    }

    private function applyAll(bool $rollback): void
    {
        $db = DB::connection();
        $db->transaction(function () use ($db, $rollback): void {
            foreach ($this->templatePatches() as $report => $patch) {
                $tpl = $db->table('templates')->where('report', $report)->lockForUpdate()->first();
                if (! $tpl) {
                    continue;
                }

                $html = str_replace("\r\n", "\n", (string) ($tpl->content_html ?? ''));
                $css = str_replace("\r\n", "\n", (string) ($tpl->css ?? ''));
                $json = (string) ($tpl->content_json ?? '');

                $htmlPairs = $rollback ? array_reverse($patch['html'] ?? []) : ($patch['html'] ?? []);
                foreach ($htmlPairs as [$from, $to]) {
                    [$search, $replace] = $rollback ? [$to, $from] : [$from, $to];
                    if (str_contains($html, $search)) {
                        $html = str_replace($search, $replace, $html);
                    }
                }

                $cssPairs = $rollback ? array_reverse($patch['css'] ?? []) : ($patch['css'] ?? []);
                foreach ($cssPairs as [$from, $to]) {
                    [$search, $replace] = $rollback ? [$to, $from] : [$from, $to];
                    if (str_contains($css, $search)) {
                        $css = str_replace($search, $replace, $css);
                    }
                }

                $jsonPairs = $rollback ? array_reverse($patch['json'] ?? []) : ($patch['json'] ?? []);
                foreach ($jsonPairs as [$from, $to]) {
                    [$search, $replace] = $rollback ? [$to, $from] : [$from, $to];
                    if ($json !== '' && str_contains($json, $search)) {
                        $json = str_replace($search, $replace, $json);
                    }
                }

                $db->table('templates')->where('id', $tpl->id)->update([
                    'content_html' => $html,
                    'css' => $css,
                    'content_json' => $json,
                    'updated_at' => now(),
                ]);
            }
        });
    }

    private function templatePatches(): array
    {
        return [
            'ARRIVING_ROOMS_STANDARD' => [
                'html' => [
                    [
                        '<td colspan="10" class="booking-row">Đăng Ký: {{row.BookingId}} - {{row.Company|KHÁCH LẺ}} - {{row.Phone}} - Liên hệ:</td>',
                        '<td colspan="10" class="booking-row">Đăng Ký: {{row.BookingCode}} - {{row.Company|KHÁCH LẺ}} - {{row.Phone}} - Liên hệ:</td>',
                    ],
                    [
                        '<td class="green-text">{{row.BookingId}}</td>',
                        '<td class="green-text">{{row.BookingCode}}</td>',
                    ],
                ],
                'json' => [
                    ['{{row.BookingId}}', '{{row.BookingCode}}'],
                    ['"value":"row.BookingId"', '"value":"row.BookingCode"'],
                    ['"value": "row.BookingId"', '"value": "row.BookingCode"'],
                ],
            ],
            'CHECKED_IN_GUESTS_STANDARD' => [
                'html' => [
                    ['<td>{{row.BookingId}}</td>', '<td>{{row.BookingCode}}</td>'],
                ],
                'json' => [
                    ['"value":"row.BookingId"', '"value":"row.BookingCode"'],
                    ['"value": "row.BookingId"', '"value": "row.BookingCode"'],
                ],
            ],
            'DEPARTING_ROOMS_STANDARD' => [
                'html' => [
                    [
                        "<th>N.Lớn<br>E.Bé / T.Em</th>",
                        "<th>N.Lớn /<br>T.Em</th>",
                    ],
                    [
                        '<td colspan="12" class="booking-row">Đăng Ký: {{row.BookingId}} - {{row.BookingName}}</td>',
                        '<td colspan="12" class="booking-row">Đăng Ký: {{row.BookingCode}} - {{row.BookingName}}</td>',
                    ],
                    [
                        '<tr class="pms-subsubgroup-note"><td class="note-label">Notice:</td><td colspan="11" class="note-content">{{row.Note}}</td></tr>',
                        '<tr class="pms-subsubgroup-note"><td class="note-label"></td><td colspan="11" class="note-content">{{row.Note}}</td></tr>',
                    ],
                    [
                        '<td class="green-text">{{row.BookingId}}</td>',
                        '<td class="green-text">{{row.BookingCode}}</td>',
                    ],
                    [
                        <<<'HTML'
      <tr class="pms-subgroup-footer"><td class="group-total-label">Tổng Theo C.ty</td><td class="group-total-value">{{group.distinct.RentalRoomId}}</td><td colspan="4"></td><td class="group-total-value">{{group.sum.RoomNight}}</td><td></td><td class="group-total-value">{{group.sum.Adult}} / {{group.sum.Infant}} / {{group.sum.Child}}</td><td colspan="3"></td></tr>
    </tbody>
  </table>

  <h2>BẢNG KÊ CHI TIẾT THEO LOẠI PHÒNG</h2>
  <table class="room-type-summary-table">
    <thead><tr><th>Loại Phòng</th><th>Số lượng</th><th>Đêm</th><th>N.Lớn</th><th>E.Bé</th><th>T.Em</th><th>Phần trăm</th></tr></thead>
    <tbody class="pms-grouped-rows" data-source="rows" data-group-by="SummaryRoomTypeCode">
      <tr class="pms-group-footer"><td>{{row.SummaryRoomTypeCode}}</td><td>{{group.sum.RoomQuantity}}</td><td>{{group.sum.RoomNight}}</td><td>{{group.sum.Adult}}</td><td>{{group.sum.Infant}}</td><td>{{group.sum.Child}}</td><td>{{row.RoomTypePercent}}%</td></tr>
    </tbody>
  </table>
HTML,
                        <<<'HTML'
      <tr class="pms-subgroup-footer"><td class="group-total-label">Tổng Theo C.ty</td><td class="group-total-value">{{group.distinct.RentalRoomId}}</td><td colspan="4"></td><td class="group-total-value">{{group.sum.RoomNight}}</td><td></td><td class="group-total-value">{{group.sum.Adult}} / {{group.sum.InfantChild}}</td><td class="rate-col rate-visible-{{parameters.p_show_room_rate}} group-total-value">{{group.sum.Rate|number}}</td><td class="services-col services-rate-{{parameters.p_show_room_rate}} services-visible-{{parameters.p_show_services_amount}} group-total-value">{{group.sum.AmountServices|number}}</td><td></td></tr>
      <tr class="pms-group-footer"><td class="group-total-label">Tổng Theo Ngày</td><td class="group-total-value">{{group.distinct.RentalRoomId}}</td><td colspan="4"></td><td class="group-total-value">{{group.sum.RoomNight}}</td><td></td><td class="group-total-value">{{group.sum.Adult}} / {{group.sum.InfantChild}}</td><td class="rate-col rate-visible-{{parameters.p_show_room_rate}} group-total-value">{{group.sum.Rate|number}}</td><td class="services-col services-rate-{{parameters.p_show_room_rate}} services-visible-{{parameters.p_show_services_amount}} group-total-value">{{group.sum.AmountServices|number}}</td><td></td></tr>
    </tbody>
  </table>

  <table class="overall-total-table">
    <tbody><tr>
      <td class="group-total-label">Tổng Giai Đoạn</td>
      <td class="group-total-value">{{aggregate.rows.distinct_count.RentalRoomId|number}}</td>
      <td colspan="4"></td>
      <td class="group-total-value">{{aggregate.rows.sum.RoomNight|number}}</td>
      <td></td>
      <td class="group-total-value">{{aggregate.rows.sum.Adult|number}} / {{aggregate.rows.sum.InfantChild|number}}</td>
      <td class="rate-col rate-visible-{{parameters.p_show_room_rate}} group-total-value">{{aggregate.rows.sum.Rate|number}}</td>
      <td class="services-col services-rate-{{parameters.p_show_room_rate}} services-visible-{{parameters.p_show_services_amount}} group-total-value">{{aggregate.rows.sum.AmountServices|number}}</td>
      <td></td>
    </tr></tbody>
  </table>

  <h2>BẢNG KÊ CHI TIẾT THEO LOẠI PHÒNG</h2>
  <table class="room-type-summary-table">
    <thead><tr><th>Loại Phòng</th><th>Số lượng</th><th>Đêm</th><th>N.Lớn</th><th>T.Em</th><th>Phần trăm</th></tr></thead>
    <tbody class="pms-grouped-rows" data-source="rows" data-group-by="SummaryRoomTypeCode">
      <tr class="pms-group-footer"><td>{{row.SummaryRoomTypeCode}}</td><td>{{group.sum.RoomQuantity}}</td><td>{{group.sum.RoomNight}}</td><td>{{group.sum.Adult}}</td><td>{{group.sum.InfantChild}}</td><td>{{row.RoomTypePercent}}%</td></tr>
    </tbody>
  </table>
HTML,
                    ],
                ],
                'css' => [
                    [
                        '.departure-report-table, .room-type-summary-table { width: 100%; border-collapse: collapse; table-layout: fixed; }',
                        '.departure-report-table, .overall-total-table, .room-type-summary-table { width: 100%; border-collapse: collapse; table-layout: fixed; } .overall-total-table { margin-top: 2px; } .overall-total-table td { border: 1px solid #c7cdd6; padding: 4px 4px; line-height: 1.15; }',
                    ],
                ],
                'json' => [
                    ['"value":"row.BookingId"', '"value":"row.BookingCode"'],
                    ['"value": "row.BookingId"', '"value": "row.BookingCode"'],
                    ['Notice:', ''],
                ],
            ],
            'INHOUSE_ROOMS_STANDARD' => [
                'html' => [
                    ['<td>{{row.BookingId}}</td>', '<td>{{row.BookingCode}}</td>'],
                    [
                        '<tr class="pms-detail-row"><td>{{row.BookingCode}}</td><td>{{row.Room}}</td><td>{{row.RoomTypeCode}}</td><td>{{row.GuestName}}</td><td>{{row.ArrivalDate}}</td><td>{{row.DepartureDate}}</td><td>{{row.RoomNight}}</td><td>{{row.Adult}}</td><td>{{row.Infant}}</td><td>{{row.Child}}</td><td class="rate-col">{{row.Rate|number}}</td><td class="detail-col">{{row.NoShowLate}}</td><td>{{row.Special}}</td><td>{{row.Note}}</td></tr></tbody></table>',
                        '<tr class="pms-detail-row"><td>{{row.BookingCode}}</td><td>{{row.Room}}</td><td>{{row.RoomTypeCode}}</td><td>{{row.GuestName}}</td><td>{{row.ArrivalDate}}</td><td>{{row.DepartureDate}}</td><td>{{row.RoomNight}}</td><td>{{row.Adult}}</td><td>{{row.Infant}}</td><td>{{row.Child}}</td><td class="rate-col">{{row.Rate|number}}</td><td class="detail-col">{{row.NoShowLate}}</td><td>{{row.Special}}</td><td>{{row.Note}}</td></tr><tr class="pms-subgroup-footer"><td class="group-total-label">Tổng Theo C.ty</td><td class="group-total-value">{{group.distinct.RentalRoomId}}</td><td colspan="4"></td><td class="group-total-value">{{group.sum.RoomNight}}</td><td class="group-total-value">{{group.sum.Adult}}</td><td class="group-total-value">{{group.sum.Infant}}</td><td class="group-total-value">{{group.sum.Child}}</td><td class="rate-col group-total-value">{{group.sum.Rate|number}}</td><td colspan="3"></td></tr><tr class="pms-group-footer"><td class="group-total-label">Tổng Theo Ngày</td><td class="group-total-value">{{group.distinct.RentalRoomId}}</td><td colspan="4"></td><td class="group-total-value">{{group.sum.RoomNight}}</td><td class="group-total-value">{{group.sum.Adult}}</td><td class="group-total-value">{{group.sum.Infant}}</td><td class="group-total-value">{{group.sum.Child}}</td><td class="rate-col group-total-value">{{group.sum.Rate|number}}</td><td colspan="3"></td></tr></tbody></table><table class="overall-total-table"><tbody><tr><td class="group-total-label">Tổng Giai Đoạn</td><td class="group-total-value">{{aggregate.rows.distinct_count.RentalRoomId|number}}</td><td colspan="4"></td><td class="group-total-value">{{aggregate.rows.sum.RoomNight|number}}</td><td class="group-total-value">{{aggregate.rows.sum.Adult|number}}</td><td class="group-total-value">{{aggregate.rows.sum.Infant|number}}</td><td class="group-total-value">{{aggregate.rows.sum.Child|number}}</td><td class="rate-col group-total-value">{{aggregate.rows.sum.Rate|number}}</td><td colspan="3"></td></tr></tbody></table>',
                    ],
                    [
                        '<tbody class="pms-grouped-rows" data-source="rows" data-group-by="SummaryRoomTypeCode"><tr class="pms-group-footer"><td>{{row.SummaryRoomTypeCode}}</td><td>{{group.distinct.RentalRoomId}}</td><td>{{group.sum.RoomNight}}</td><td>{{group.sum.Adult}}</td><td>{{group.sum.Infant}}</td><td>{{group.sum.Child}}</td><td>{{row.RoomTypePercent}}%</td></tr></tbody></table>',
                        '<tbody class="pms-grouped-rows" data-source="rows" data-group-by="SummaryRoomTypeCode"><tr class="pms-group-footer"><td>{{row.SummaryRoomTypeCode}}</td><td>{{group.distinct.RentalRoomId}}</td><td>{{group.sum.RoomNight}}</td><td>{{group.sum.Adult}}</td><td>{{group.sum.Infant}}</td><td>{{group.sum.Child}}</td><td>{{row.RoomTypePercent}}%</td></tr></tbody><tfoot><tr class="summary-total-row"><td><b>Tổng Bảng Kê</b></td><td><b>{{aggregate.rows.distinct_count.RentalRoomId|number}}</b></td><td><b>{{aggregate.rows.sum.RoomNight|number}}</b></td><td><b>{{aggregate.rows.sum.Adult|number}}</b></td><td><b>{{aggregate.rows.sum.Infant|number}}</b></td><td><b>{{aggregate.rows.sum.Child|number}}</b></td><td><b>100%</b></td></tr></tfoot></table><div class="report-footer-band"><div class="grand-total" style="margin-top:6px;text-align:right"><b>Tổng số dòng:</b> {{summary.row_count}}</div></div>',
                    ],
                ],
                'css' => [
                    [
                        '.inhouse-table,.summary-table{width:100%;border-collapse:collapse;table-layout:fixed}',
                        '.inhouse-table,.overall-total-table,.summary-table{width:100%;border-collapse:collapse;table-layout:fixed}.overall-total-table{margin-top:2px}.overall-total-table td,.group-total-label,.group-total-value{border:1px solid #ccc;padding:4px;font-weight:bold;background:#fff}.group-total-label{text-align:right}.group-total-value{text-align:center}',
                    ],
                ],
                'json' => [
                    ['"value":"row.BookingId"', '"value":"row.BookingCode"'],
                    ['"value": "row.BookingId"', '"value": "row.BookingCode"'],
                ],
            ],
            'DUE_IN_ROOMS_STANDARD' => [
                'html' => [
                    ['<td>{{row.BookingId}}</td>', '<td>{{row.BookingCode}}</td>'],
                ],
                'json' => [
                    ['"value":"row.BookingId"', '"value":"row.BookingCode"'],
                    ['"value": "row.BookingId"', '"value": "row.BookingCode"'],
                ],
            ],
            'CANCELLED_ROOMS_STANDARD' => [
                'html' => [
                    [
                        '<td>{{row.SoCancelDate}}</td></tr></tbody></table>',
                        '<td>{{row.SoCancelDate}}</td></tr></tbody><tfoot><tr class="report-total-row"><td colspan="14" style="text-align:right;font-weight:bold;background:#f8fafc">Tổng số phòng hủy: {{summary.row_count}}</td></tr></tfoot></table>',
                    ],
                    [
                        '<div class="total"><b>Total Report:</b> {{summary.row_count}}</div>',
                        '<div class="total"><b>Tổng báo cáo:</b> {{summary.row_count}}</div>',
                    ],
                ],
            ],
            'EXTRA_BED_STANDARD' => [
                'html' => [
                    [
                        '<td>{{row.ExtraBedTotal|number}}</td></tr></tbody></table>',
                        '<td>{{row.ExtraBedTotal|number}}</td></tr></tbody><tfoot><tr class="report-total-row"><td colspan="12" style="text-align:right;font-weight:bold;background:#f8fafc">Tổng cộng ({{summary.row_count}} dòng):</td><td style="text-align:center;font-weight:bold;background:#f8fafc">{{aggregate.rows.sum.ExtraBedQuantity|number}}</td><td style="background:#f8fafc"></td><td style="text-align:right;font-weight:bold;background:#f8fafc">{{aggregate.rows.sum.ExtraBedTotal|number}}</td></tr></tfoot></table>',
                    ],
                ],
            ],
            'EARLY_CHECKOUT_ROOMS_STANDARD' => [
                'html' => [
                    [
                        '<td>{{row.CheckoutUser}}</td><td>{{row.Note}}</td></tr>
    </tbody>
  </table>',
                        '<td>{{row.CheckoutUser}}</td><td>{{row.Note}}</td></tr>
    </tbody>
    <tfoot>
      <tr class="report-total-row"><td colspan="8" style="text-align:right;font-weight:bold;background:#f8fafc">Tổng cộng:</td><td style="text-align:center;font-weight:bold;background:#f8fafc">{{summary.row_count}}</td><td colspan="2" style="background:#f8fafc"></td></tr>
    </tfoot>
  </table>',
                    ],
                ],
            ],
            'VIP_GUESTS_STANDARD' => [
                'css' => [
                    ['font-size: 11px;', 'font-size: 12px;'],
                ],
            ],
            'RECEPTION_REVENUE_ARMY_REFERENCE' => [
                'html' => [
                    [
                        <<<'HTML'
<div style="display: flex; justify-content: space-between; margin-top: 18px; page-break-inside: avoid">
<div style="width: 19%;">
<div style="text-align: center; font-size: 9px;"><strong>NGƯỜI LẬP BIỂU</strong><div style="font-size: 8px; font-style: italic; margin-top: 2px;">(Ký, họ tên)</div><div style="height: 45px;"></div></div>
</div>
<div style="width: 19%;">
<div style="text-align: center; font-size: 9px;"><strong>THỦ QUỸ</strong><div style="font-size: 8px; font-style: italic; margin-top: 2px;">(Ký, họ tên)</div><div style="height: 45px;"></div></div>
</div>
<div style="width: 19%;">
<div style="text-align: center; font-size: 9px;"><strong>KẾ TOÁN TRƯỞNG</strong><div style="font-size: 8px; font-style: italic; margin-top: 2px;">(Ký, họ tên)</div><div style="height: 45px;"></div></div>
</div>
<div style="width: 19%;">
<div style="text-align: center; font-size: 9px;"><strong>KT DOANH THU</strong><div style="font-size: 8px; font-style: italic; margin-top: 2px;">(Ký, họ tên)</div><div style="height: 45px;"></div></div>
</div>
<div style="width: 19%;">
<div style="text-align: center; font-size: 9px;"><strong>GIÁM ĐỐC</strong><div style="font-size: 8px; font-style: italic; margin-top: 2px;">(Ký, họ tên, đóng dấu)</div><div style="height: 45px;"></div></div>
</div>
</div>
HTML,
                        <<<'HTML'
<table style="width: 100%; border: none; border-collapse: collapse; margin-top: 10px; page-break-inside: avoid">
<tr>
<td style="width: 20%; border: none; text-align: center; vertical-align: top; font-size: 9px"><strong>NGƯỜI LẬP BIỂU</strong><div style="font-size: 8px; font-style: italic; margin-top: 2px;">(Ký, họ tên)</div><div style="height: 32px;"></div></td>
<td style="width: 20%; border: none; text-align: center; vertical-align: top; font-size: 9px"><strong>THỦ QUỸ</strong><div style="font-size: 8px; font-style: italic; margin-top: 2px;">(Ký, họ tên)</div><div style="height: 32px;"></div></td>
<td style="width: 20%; border: none; text-align: center; vertical-align: top; font-size: 9px"><strong>KẾ TOÁN TRƯỞNG</strong><div style="font-size: 8px; font-style: italic; margin-top: 2px;">(Ký, họ tên)</div><div style="height: 32px;"></div></td>
<td style="width: 20%; border: none; text-align: center; vertical-align: top; font-size: 9px"><strong>KT DOANH THU</strong><div style="font-size: 8px; font-style: italic; margin-top: 2px;">(Ký, họ tên)</div><div style="height: 32px;"></div></td>
<td style="width: 20%; border: none; text-align: center; vertical-align: top; font-size: 9px"><strong>GIÁM ĐỐC</strong><div style="font-size: 8px; font-style: italic; margin-top: 2px;">(Ký, họ tên, đóng dấu)</div><div style="height: 32px;"></div></td>
</tr>
</table>
HTML,
                    ],
                ],
            ],
            'ROOM_FORECAST_REFERENCE' => [
                'html' => [
                    ['<th>Ngày<br>(1)</th>', '<th>Ngày</th>'],
                    ['<th>P.Đi<br>(2)</th>', '<th>P.Đi</th>'],
                    ['<th>K.Đi<br>(3)</th>', '<th>K.Đi</th>'],
                    ['<th>P.Đến<br>(4)</th>', '<th>P.Đến</th>'],
                    ['<th>K.Đến<br>(5)</th>', '<th>K.Đến</th>'],
                    ['<th>P.Ở<br>(6)</th>', '<th>P.Ở</th>'],
                    ['<th>K.Ở<br>(7)</th>', '<th>K.Ở</th>'],
                    ['<th>Nội bộ<br>(8)</th>', '<th>Nội bộ</th>'],
                    ['<th>Phòng MP<br>(9)</th>', '<th>Phòng MP</th>'],
                    ['<th>P.Bán<br>(10)</th>', '<th>P.Bán</th>'],
                    ['<th>Doanh Thu<br>(11)</th>', '<th>Doanh Thu</th>'],
                    ['<th>Giá phòng TB (w/o HU)<br>(12)</th>', '<th>Giá phòng TB (w/o HU)</th>'],
                    ['<th>Giá phòng TB (w/o HU,FOC)<br>(13)</th>', '<th>Giá phòng TB (w/o HU,FOC)</th>'],
                    ['<th>Phòng có thể bán<br>(14)</th>', '<th>Phòng có thể bán</th>'],
                    ['<th>Công suất<br>(15)</th>', '<th>Công suất</th>'],
                    ['<th>Công suất (w/o HU,FOC)<br>(16)</th>', '<th>Công suất (w/o HU,FOC)</th>'],
                    ['<th>DThu/Tổng phòng<br>(17)</th>', '<th>DThu/Tổng phòng</th>'],
                    ['<th>DT phòng<br>(11)</th>', '<th>DT phòng</th>'],
                    ['<th>P.Theo giờ<br>(12)</th>', '<th>P.Theo giờ</th>'],
                    ['<th>DT phòng khác<br>(13)</th>', '<th>DT phòng khác</th>'],
                    ['<th>Doanh Thu<br>(14)</th>', '<th>Doanh Thu</th>'],
                    ['<th>Giá phòng TB (w/o HU)<br>(15)</th>', '<th>Giá phòng TB (w/o HU)</th>'],
                    ['<th>Giá phòng TB (w/o HU,FOC)<br>(16)</th>', '<th>Giá phòng TB (w/o HU,FOC)</th>'],
                    ['<th>Phòng có thể bán<br>(17)</th>', '<th>Phòng có thể bán</th>'],
                    ['<th>Công suất<br>(18)</th>', '<th>Công suất</th>'],
                    ['<th>Công suất (w/o HU,FOC)<br>(19)</th>', '<th>Công suất (w/o HU,FOC)</th>'],
                    ['<th>DThu/Tổng phòng<br>(20)</th>', '<th>DThu/Tổng phòng</th>'],
                ],
                'json' => [
                    ['\n(1)', ''], ['\n(2)', ''], ['\n(3)', ''], ['\n(4)', ''], ['\n(5)', ''],
                    ['\n(6)', ''], ['\n(7)', ''], ['\n(8)', ''], ['\n(9)', ''], ['\n(10)', ''],
                    ['\n(11)', ''], ['\n(12)', ''], ['\n(13)', ''], ['\n(14)', ''], ['\n(15)', ''],
                    ['\n(16)', ''], ['\n(17)', ''], ['\n(18)', ''], ['\n(19)', ''], ['\n(20)', ''],
                ],
            ],
        ];
    }
};
