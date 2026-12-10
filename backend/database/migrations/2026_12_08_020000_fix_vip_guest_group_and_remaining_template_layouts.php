<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const SNAPSHOT_KEY = '_batch_c_020000_previous';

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
            if ($rollback) {
                $this->restoreVipTemplate($db);
                $this->applyStringPatches($db, true);

                return;
            }

            $this->syncVipTemplate($db);
            $this->applyStringPatches($db, false);
        });
    }

    private function syncVipTemplate($db): void
    {
        $template = $db->table('templates')->where('report', 'VIP_GUESTS_STANDARD')->lockForUpdate()->first();
        if (! $template) {
            return;
        }

        $provider = require database_path('report_templates/vip_guests_reference.php');
        $def = $provider->definition(false, true);

        $blocks = json_decode($template->content_json ?? '{}', true) ?: [];
        $currentHtml = (string) ($template->content_html ?? '');
        $currentCss = (string) ($template->css ?? '');

        $snapshot = [
            'content_html' => $currentHtml,
            'css' => $currentCss,
            'content_json' => $template->content_json,
        ];

        $newJson = $def['content_json'];
        $newJson[self::SNAPSHOT_KEY] = $snapshot;

        $newCss = "/* pms-number-format:legacy-comma */\n".str_replace('font-size: 11px;', 'font-size: 12px;', $def['css']);
        $newHtml = preg_replace_callback('/<td([^>]*)data-pms-value-type="number"([^>]*)>/', static function (array $m): string {
            if (str_contains($m[1].$m[2], 'data-pms-xl-mig')) {
                return $m[0];
            }

            return '<td'.$m[1].'data-pms-value-type="number" data-pms-xl-mig="015500"'.$m[2].'>';
        }, $def['content_html']);

        $db->table('templates')->where('id', $template->id)->update([
            'content_html' => $newHtml,
            'css' => $newCss,
            'content_json' => json_encode($newJson, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'updated_at' => now(),
        ]);
    }

    private function restoreVipTemplate($db): void
    {
        $template = $db->table('templates')->where('report', 'VIP_GUESTS_STANDARD')->lockForUpdate()->first();
        if (! $template) {
            return;
        }

        $blocks = json_decode((string) ($template->content_json ?? '{}'), true);
        if (! is_array($blocks) || ! isset($blocks[self::SNAPSHOT_KEY])) {
            return;
        }

        $snapshot = $blocks[self::SNAPSHOT_KEY];
        $db->table('templates')->where('id', $template->id)->update([
            'content_html' => $snapshot['content_html'] ?? '',
            'css' => $snapshot['css'] ?? '',
            'content_json' => $snapshot['content_json'] ?? null,
            'updated_at' => now(),
        ]);
    }

    private function applyStringPatches($db, bool $rollback): void
    {
        foreach ($this->patches() as $report => $patch) {
            $tpl = $db->table('templates')->where('report', $report)->lockForUpdate()->first();
            if (! $tpl) {
                continue;
            }

            $html = str_replace("\r\n", "\n", (string) ($tpl->content_html ?? ''));
            $css = str_replace("\r\n", "\n", (string) ($tpl->css ?? ''));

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

            $db->table('templates')->where('id', $tpl->id)->update([
                'content_html' => $html,
                'css' => $css,
                'updated_at' => now(),
            ]);
        }
    }

    private function patches(): array
    {
        return [
            'BREAKAGE_INVOICES_BY_PRODUCT_STANDARD' => [
                'html' => [
                    [
                        '<section class="pms-conditional-block" data-condition-id="laundry_product_title" data-visible-by="parameters.p_freeitem" data-visible-when="falsy"><h1>BÁO CÁO HÓA ĐƠN HÀNG BỂ VỠ (THEO SẢN PHẨM)</h1></section><!--pms-condition-end:laundry_product_title--><section class="pms-conditional-block" data-condition-id="laundry_product_title_free" data-visible-by="parameters.p_freeitem"><h1>BÁO CÁO HÓA ĐƠN HÀNG BỂ VỠ (THEO SẢN PHẨM) - FREE</h1></section><!--pms-condition-end:laundry_product_title_free-->',
                        '<section class="pms-conditional-block" data-condition-id="breakage_product_title" data-visible-by="parameters.p_freeitem" data-visible-when="falsy"><h1>BÁO CÁO HÓA ĐƠN HÀNG BỂ VỠ (THEO SẢN PHẨM)</h1></section><!--pms-condition-end:breakage_product_title--><section class="pms-conditional-block" data-condition-id="breakage_product_title_free" data-visible-by="parameters.p_freeitem"><div style="margin:0;text-align:center;font-size:18px;font-weight:bold;">BÁO CÁO HÓA ĐƠN HÀNG BỂ VỠ (THEO SẢN PHẨM) - FREE</div></section><!--pms-condition-end:breakage_product_title_free-->',
                    ],
                    [
                        '<tr class="pms-group-custom-row" data-group-level="1"><td colspan="7">Tổng Tiền</td><td data-pms-value-type="number" data-pms-xl-mig="015500">{{group.sum.Total|number}}</td></tr><tr class="pms-group-footer"><td colspan="7">Tổng Tiền</td><td data-pms-value-type="number" data-pms-xl-mig="015500">{{group.sum.Total|number}}</td></tr></tbody><tfoot><tr><td colspan="7">Tổng Tiền</td><td data-pms-value-type="number" data-pms-xl-mig="015500">{{aggregate.rows.sum.Total|number}}</td></tr></tfoot>',
                        '<tr class="pms-group-custom-row product-subtotal-row" data-group-level="0"><td colspan="7" style="font-weight:bold;text-align:right;background:#f8fafc;">Tổng Tiền</td><td style="font-weight:bold;text-align:right;background:#f8fafc;" data-pms-value-type="number" data-pms-xl-mig="015500">{{group.sum.Total|number}}</td></tr><tr class="pms-group-custom-row" data-group-level="1"><td colspan="7" style="font-weight:bold;text-align:right;">Tổng Tiền</td><td style="font-weight:bold;text-align:right;" data-pms-value-type="number" data-pms-xl-mig="015500">{{group.sum.Total|number}}</td></tr></tbody><tfoot><tr><td colspan="7" style="font-weight:bold;text-align:right;">Tổng Tiền</td><td style="font-weight:bold;text-align:right;" data-pms-value-type="number" data-pms-xl-mig="015500">{{aggregate.rows.sum.Total|number}}</td></tr></tfoot>',
                    ],
                ],
                'css' => [
                    [
                        '.product-report tfoot td{background:#e2e8f0;font-weight:bold}',
                        '.product-report tfoot td{background:#e2e8f0;font-weight:bold}.product-report .type-group{color:#dc2626;font-weight:bold;background:#ffffff}',
                    ],
                ],
            ],
            'BREAKAGE_FREE_INVOICES_STANDARD' => [
                'html' => [
                    ['<table class="laundry-free-invoices-table">', '<table class="breakage-free-invoices-table">'],
                    ['<th>HTTT</th>', '<th>Thanh Toán</th>'],
                    ['<table class="laundry-free-product-summary">', '<table class="breakage-free-product-summary">'],
                ],
                'css' => [
                    ['.laundry-free-invoices-table', '.breakage-free-invoices-table'],
                    ['.laundry-free-product-summary', '.breakage-free-product-summary'],
                ],
            ],
            'RECEPTION_CASHIER_SHIFT_REFERENCE' => [
                'css' => [
                    [
                        '.cashier-shift-signatures { display: flex; justify-content: space-between; margin: 26px 0 0; text-align: center; page-break-inside: avoid; }',
                        '.cashier-shift-signatures { display: flex; justify-content: space-between; margin: 26px 0 0; text-align: center; }',
                    ],
                ],
            ],
            'ROOM_SPECIAL_REQUESTS_REFERENCE' => [
                'html' => [
                    [
                        <<<'HTML'
  <tbody class="pms-grouped-rows" data-source="rows" data-group-configured="1">
    <tr class="pms-detail-row">
      <td style="text-align: center; color: #16a34a; font-weight: bold;" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.BookingId}}</td>
      <td style="text-align: center;" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.Room}}</td>
      <td style="text-align: left;" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.RoomType}}</td>
      <td style="text-align: left;" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.GuestName}}</td>
      <td style="text-align: center;" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.ArrivalDate}}</td>
      <td style="text-align: center;" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.DepartureDate}}</td>
      <td style="text-align: center;" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.AdultsDisplay}}</td>
      <td style="text-align: center;" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.ChildrenDisplay}}</td>
      <td style="text-align: left; color: #0f172a; font-weight: 500;" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.SpecialRequests}}</td>
    </tr>
    <tr class="pms-detail-custom-row booking-registration-row">
      <td colspan="1" style="text-align: left; font-weight: bold;">Đăng Ký:</td>
      <td colspan="8" style="text-align: left; font-weight: bold;" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.BookingId}}</td>
    </tr>
    <tr class="pms-detail-custom-row booking-note-row">
      <td colspan="1" style="text-align: left; font-weight: bold;">Ghi Chú:</td>
      <td colspan="8" style="text-align: left; font-weight: normal; white-space: pre-wrap;" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.BookingNote}}</td>
    </tr>
  </tbody>
HTML,
                        <<<'HTML'
  <tbody class="pms-grouped-rows" data-source="rows" data-group-configured="1" data-group-by="BookingId">
    <tr class="pms-group-header booking-registration-row" data-group-level="0" data-group-field="BookingId" data-group-sort="SOURCE">
      <td colspan="1" style="text-align: left; font-weight: bold;">Đăng Ký:</td>
      <td colspan="8" style="text-align: left; font-weight: bold;" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.BookingId}}</td>
    </tr>
    <tr class="pms-group-header booking-note-row" data-group-level="1" data-group-field="BookingNote" data-group-sort="SOURCE">
      <td colspan="1" style="text-align: left; font-weight: bold;">Ghi Chú:</td>
      <td colspan="8" style="text-align: left; font-weight: normal; white-space: pre-wrap;" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.BookingNote}}</td>
    </tr>
    <tr class="pms-detail-row">
      <td style="text-align: center; color: #16a34a; font-weight: bold;" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.BookingId}}</td>
      <td style="text-align: center;" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.Room}}</td>
      <td style="text-align: left;" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.RoomType}}</td>
      <td style="text-align: left;" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.GuestName}}</td>
      <td style="text-align: center;" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.ArrivalDate}}</td>
      <td style="text-align: center;" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.DepartureDate}}</td>
      <td style="text-align: center;" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.AdultsDisplay}}</td>
      <td style="text-align: center;" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.ChildrenDisplay}}</td>
      <td style="text-align: left; color: #0f172a; font-weight: 500;" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.SpecialRequests}}</td>
    </tr>
  </tbody>
HTML,
                    ],
                ],
                'css' => [
                    [
                        "    font-size: 11px;\n    line-height: 1.3;",
                        "    font-size: 12px;\n    line-height: 1.3;",
                    ],
                ],
            ],
            'COMPANY_DEBT_LEGACY_DTX_V3' => [
                'css' => [
                    [
                        '.money { text-align: right !important; }',
                        '.money, .company-debt-table td.money, .company-debt-summary td.money { text-align: right !important; }',
                    ],
                ],
            ],
        ];
    }
};
