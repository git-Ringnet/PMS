<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * TC_BC_LT_01..12 (44 reports) - Template layout & FE Design System polish:
 * - RECEPTION_CASHIER_SHIFT_REFERENCE (Task 590): fix with_company (11-col) subtotal colspan
 *   7+1+3 -> 8+1+2 and grand-total 2+4+1+1+3 -> 2+5+1+1+2 in both content_html & content_json
 *   (leaving 10-col without_company intact), fix without_company colgroup to sum to 100%, and
 *   apply Roboto 12px + right-aligned totals.
 * - DAILY_SUMMARY_REFERENCE (Task 634): show {{parameters.p_date}} in NGÀY header, add
 *   data-bold="{{row.IsBold}}" on detail <td> cells (TemplateRendererService strips <tr> attrs)
 *   for bold/tinted main rows, and apply Roboto 12px.
 * - EXPECTED_ROOM_REVENUE_REFERENCE (Task 516): apply Roboto 12px and cell alignment on A4 portrait.
 *
 * Snapshots each modified template row into template_versions prior to update.
 * Preserves existing number-format directives (does not alter en-us-decimal on Starlet/Management).
 */
return new class extends Migration
{
    private const CSS_CASHIER_START = '/* pms:tc44_cashier_12px_start */';
    private const CSS_CASHIER_END = '/* pms:tc44_cashier_12px_end */';
    private const CSS_DS_START = '/* pms:tc44_daily_summary_12px_start */';
    private const CSS_DS_END = '/* pms:tc44_daily_summary_12px_end */';
    private const CSS_ERR_START = '/* pms:tc44_expected_rev_12px_start */';
    private const CSS_ERR_END = '/* pms:tc44_expected_rev_12px_end */';

    public function up(): void
    {
        $this->patchAll(false);
    }

    public function down(): void
    {
        $this->patchAll(true);
    }

    private function patchAll(bool $rollback): void
    {
        $db = DB::connection($this->getConnection());
        $schema = $db->getSchemaBuilder();
        if (! $schema->hasTable('templates')) {
            return;
        }
        $hasVersions = $schema->hasTable('template_versions');

        $this->patchCashierShift($db, $hasVersions, $rollback);
        $this->patchDailySummary($db, $hasVersions, $rollback);
        $this->patchExpectedRoomRevenue($db, $hasVersions, $rollback);
    }

    private function snapshot($db, object $tpl, string $note): void
    {
        $now = now();
        $db->table('template_versions')->insert([
            'template_id' => $tpl->id,
            'report_data_source_id' => $tpl->report_data_source_id ?? null,
            'parameter_defaults' => $tpl->parameter_defaults ?? null,
            'version' => (string) ($tpl->version ?? '1.0'),
            'content_json' => $tpl->content_json,
            'content_html' => $tpl->content_html,
            'css' => $tpl->css,
            'note' => $note,
            'updated_by' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function upsertCssBlock(string $css, string $start, string $end, string $block, bool $rollback): string
    {
        $pattern = '/\r?\n?' . preg_quote($start, '/') . '.*?' . preg_quote($end, '/') . '/s';
        $cleaned = preg_replace($pattern, '', $css) ?? $css;
        if ($rollback) {
            return $cleaned;
        }
        return rtrim($cleaned) . "\n\n" . $start . "\n" . trim($block) . "\n" . $end . "\n";
    }

    private function patchCashierShift($db, bool $hasVersions, bool $rollback): void
    {
        $tpl = $db->table('templates')->where('report', 'RECEPTION_CASHIER_SHIFT_REFERENCE')->first();
        if (! $tpl) {
            return;
        }

        $html = (string) ($tpl->content_html ?? '');
        $marker = '<!--pms-condition-end:cashier_shift_detail_table-->';
        $pos = strpos($html, $marker);
        if ($pos !== false) {
            $withSection = substr($html, 0, $pos);
            $rest = substr($html, $pos);

            $htmlPairs = [
                [
                    '<tr class="pms-group-custom-row cashier-shift-subtotal" data-group-level="1"><td colspan="7" style="font-weight: bold; background-color: #d9deea">Tổng</td><td colspan="1" style="font-weight: bold; background-color: #d9deea" data-pms-value-type="number">{{group.sum.Amount|number}}</td><td colspan="3" style="background-color: #d9deea"></td></tr>',
                    '<tr class="pms-group-custom-row cashier-shift-subtotal" data-group-level="1"><td colspan="8" style="font-weight: bold; background-color: #d9deea">Tổng</td><td colspan="1" style="font-weight: bold; background-color: #d9deea" data-pms-value-type="number">{{group.sum.Amount|number}}</td><td colspan="2" style="background-color: #d9deea"></td></tr>',
                ],
                [
                    '<tr class="pms-group-custom-row cashier-shift-subtotal" data-group-level="0"><td colspan="7" style="font-weight: bold; background-color: #d9deea" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.ShowDeposit}} Total</td><td colspan="1" style="font-weight: bold; background-color: #d9deea" data-pms-value-type="number">{{group.sum.Amount|number}}</td><td colspan="3" style="background-color: #d9deea"></td></tr>',
                    '<tr class="pms-group-custom-row cashier-shift-subtotal" data-group-level="0"><td colspan="8" style="font-weight: bold; background-color: #d9deea" data-pms-value-type="string" data-pms-xl-mig="015500">{{row.ShowDeposit}} Total</td><td colspan="1" style="font-weight: bold; background-color: #d9deea" data-pms-value-type="number">{{group.sum.Amount|number}}</td><td colspan="2" style="background-color: #d9deea"></td></tr>',
                ],
                [
                    '<tr class="pms-custom-row cashier-shift-grand-total"><td colspan="2" style="font-weight: bold; background-color: #d1d5db" data-pms-value-type="string" data-pms-xl-mig="015500">Tổng số: {{aggregate.rows.count}}</td><td colspan="4" style="background-color: #d1d5db"></td><td colspan="1" style="font-weight: bold; background-color: #d1d5db">Tổng</td><td colspan="1" style="font-weight: bold; background-color: #d1d5db" data-pms-value-type="number">{{aggregate.rows.sum.Amount|number}}</td><td colspan="3" style="background-color: #d1d5db"></td></tr>',
                    '<tr class="pms-custom-row cashier-shift-grand-total"><td colspan="2" style="font-weight: bold; background-color: #d1d5db" data-pms-value-type="string" data-pms-xl-mig="015500">Tổng số: {{aggregate.rows.count}}</td><td colspan="5" style="background-color: #d1d5db"></td><td colspan="1" style="font-weight: bold; background-color: #d1d5db">Tổng</td><td colspan="1" style="font-weight: bold; background-color: #d1d5db" data-pms-value-type="number">{{aggregate.rows.sum.Amount|number}}</td><td colspan="2" style="background-color: #d1d5db"></td></tr>',
                ],
            ];
            foreach ($htmlPairs as [$old, $new]) {
                [$from, $to] = $rollback ? [$new, $old] : [$old, $new];
                if (str_contains($withSection, $from)) {
                    $withSection = str_replace($from, $to, $withSection);
                }
            }

            $oldColgroup = '<colgroup><col style="width:7%"><col style="width:6.5%"><col style="width:13%"><col style="width:6.5%"><col style="width:6.5%"><col style="width:4.5%"><col style="width:6%"><col style="width:8%"><col style="width:6%"><col style="width:19%"></colgroup>';
            $newColgroup = '<colgroup><col style="width:7%"><col style="width:6.5%"><col style="width:21%"><col style="width:6.5%"><col style="width:6.5%"><col style="width:4.5%"><col style="width:6%"><col style="width:8%"><col style="width:6%"><col style="width:28%"></colgroup>';
            [$cgFrom, $cgTo] = $rollback ? [$newColgroup, $oldColgroup] : [$oldColgroup, $newColgroup];
            if (str_contains($rest, $cgFrom)) {
                $rest = str_replace($cgFrom, $cgTo, $rest);
            }

            $html = $withSection . $rest;
        }

        // Sync content_json for cashier_shift_detail_table (with_company only)
        $jsonStr = $tpl->content_json;
        if (is_string($jsonStr) && $jsonStr !== '') {
            $json = json_decode($jsonStr, true);
            if (is_array($json) && isset($json['detail']) && is_array($json['detail'])) {
                foreach ($json['detail'] as &$block) {
                    if (($block['id'] ?? '') !== 'cashier_shift_detail_table' || empty($block['customRows'])) {
                        continue;
                    }
                    foreach ($block['customRows'] as &$row) {
                        foreach ($row['cells'] ?? [] as &$cell) {
                            $cid = $cell['id'] ?? '';
                            if (in_array($cid, ['method_subtotal_label', 'type_subtotal_label'], true)) {
                                $cell['colspan'] = $rollback ? 7 : 8;
                            } elseif (in_array($cid, ['method_subtotal_blank', 'type_subtotal_blank', 'grand_empty_right'], true)) {
                                $cell['colspan'] = $rollback ? 3 : 2;
                            } elseif ($cid === 'grand_empty_left') {
                                $cell['colspan'] = $rollback ? 4 : 5;
                            }
                        }
                        unset($cell);
                    }
                    unset($row);
                }
                unset($block);
                $jsonStr = json_encode($json, JSON_UNESCAPED_UNICODE);
            }
        }

        $cssBlock = <<<'CSS'
body, .report-header-band, .hotel-information, .cashier-shift-filter-summary,
.cashier-shift-main-table, .cashier-shift-summary-table,
.cashier-shift-main-table th, .cashier-shift-main-table td,
.cashier-shift-summary-table th, .cashier-shift-summary-table td,
.cashier-shift-main-table .pms-group-header td,
.cashier-shift-signatures {
  font-family: Roboto, "DejaVu Sans", sans-serif !important;
  font-size: 12px !important;
}
.cashier-shift-main-table thead th,
.cashier-shift-summary-table thead th {
  text-align: center !important;
  vertical-align: middle !important;
}
.cashier-shift-main-table .cashier-shift-subtotal td:nth-child(1),
.cashier-shift-main-table .cashier-shift-subtotal td:nth-child(2),
.cashier-shift-main-table .cashier-shift-grand-total td:nth-child(3),
.cashier-shift-main-table .cashier-shift-grand-total td:nth-child(4),
.cashier-shift-summary-table .cashier-shift-grand-total td:not(:first-child) {
  text-align: right !important;
}
CSS;
        $css = $this->upsertCssBlock((string) ($tpl->css ?? ''), self::CSS_CASHIER_START, self::CSS_CASHIER_END, $cssBlock, $rollback);

        if ($html !== $tpl->content_html || $jsonStr !== $tpl->content_json || $css !== $tpl->css) {
            if ($hasVersions) {
                $this->snapshot($db, $tpl, '2026_12_19_220000 ' . ($rollback ? 'rollback' : 'apply') . ' cashier shift colspan & 12px');
            }
            $db->table('templates')->where('id', $tpl->id)->update([
                'content_html' => $html,
                'content_json' => $jsonStr,
                'css' => $css,
                'updated_at' => now(),
            ]);
        }
    }

    private function patchDailySummary($db, bool $hasVersions, bool $rollback): void
    {
        $tpl = $db->table('templates')->where('report', 'DAILY_SUMMARY_REFERENCE')->first();
        if (! $tpl) {
            return;
        }

        $html = (string) ($tpl->content_html ?? '');
        $pairs = [
            ['<th>NGÀY</th>', '<th>NGÀY {{parameters.p_date}}</th>'],
            [
                '<td class="center">{{row.SortOrder}}</td><td class="left">{{row.Content}}</td><td class="right">{{row.DateAmountDisplay}}</td><td class="right">{{row.MonthAmountDisplay}}</td><td class="right">{{row.PlanAmountDisplay}}</td><td class="right">{{row.Rate}}</td>',
                '<td class="center" data-bold="{{row.IsBold}}">{{row.SortOrder}}</td><td class="left" data-bold="{{row.IsBold}}">{{row.Content}}</td><td class="right" data-bold="{{row.IsBold}}">{{row.DateAmountDisplay}}</td><td class="right" data-bold="{{row.IsBold}}">{{row.MonthAmountDisplay}}</td><td class="right" data-bold="{{row.IsBold}}">{{row.PlanAmountDisplay}}</td><td class="right" data-bold="{{row.IsBold}}">{{row.Rate}}</td>',
            ],
        ];
        foreach ($pairs as [$old, $new]) {
            [$from, $to] = $rollback ? [$new, $old] : [$old, $new];
            if (str_contains($html, $from)) {
                $html = str_replace($from, $to, $html);
            }
        }

        $jsonStr = $tpl->content_json;
        if (is_string($jsonStr) && $jsonStr !== '') {
            $json = json_decode($jsonStr, true);
            if (is_array($json) && isset($json['detail']) && is_array($json['detail'])) {
                foreach ($json['detail'] as &$block) {
                    if (($block['id'] ?? '') !== 'daily_summary_table' || empty($block['columns'])) {
                        continue;
                    }
                    foreach ($block['columns'] as &$col) {
                        if (($col['field'] ?? '') === 'DateAmountDisplay') {
                            $col['header'] = $rollback ? 'NGÀY' : 'NGÀY {{parameters.p_date}}';
                        }
                    }
                    unset($col);
                }
                unset($block);
                $jsonStr = json_encode($json, JSON_UNESCAPED_UNICODE);
            }
        }

        $cssBlock = <<<'CSS'
body, .report-header, .hotel-information, .period,
.daily-summary-table, .daily-summary-table th, .daily-summary-table td,
.signatures {
  font-family: Roboto, "DejaVu Sans", sans-serif !important;
  font-size: 12px !important;
}
.daily-summary-table th {
  text-align: center !important;
  vertical-align: middle !important;
}
.daily-summary-table td[data-bold="1"] {
  font-weight: bold !important;
  background-color: #f1f5f9 !important;
}
CSS;
        $css = $this->upsertCssBlock((string) ($tpl->css ?? ''), self::CSS_DS_START, self::CSS_DS_END, $cssBlock, $rollback);

        if ($html !== $tpl->content_html || $jsonStr !== $tpl->content_json || $css !== $tpl->css) {
            if ($hasVersions) {
                $this->snapshot($db, $tpl, '2026_12_19_220000 ' . ($rollback ? 'rollback' : 'apply') . ' daily summary header, bold rows & 12px');
            }
            $db->table('templates')->where('id', $tpl->id)->update([
                'content_html' => $html,
                'content_json' => $jsonStr,
                'css' => $css,
                'updated_at' => now(),
            ]);
        }
    }

    private function patchExpectedRoomRevenue($db, bool $hasVersions, bool $rollback): void
    {
        $tpl = $db->table('templates')->where('report', 'EXPECTED_ROOM_REVENUE_REFERENCE')->first();
        if (! $tpl) {
            return;
        }

        $cssBlock = <<<'CSS'
body, .hotel-information, .report-date,
.expected-room-revenue-table, .expected-room-revenue-table th, .expected-room-revenue-table td {
  font-family: Roboto, "DejaVu Sans", sans-serif !important;
  font-size: 12px !important;
}
.expected-room-revenue-table thead th {
  text-align: center !important;
  vertical-align: middle !important;
}
.expected-room-revenue-table tbody td:nth-child(1),
.expected-room-revenue-table tbody td:nth-child(2),
.expected-room-revenue-table tbody td:nth-child(4),
.expected-room-revenue-table tbody td:nth-child(5),
.expected-room-revenue-table tbody td:nth-child(6),
.expected-room-revenue-table tbody td:nth-child(7) {
  text-align: center;
}
.expected-room-revenue-table tbody td:nth-child(9),
.expected-room-revenue-table tfoot td:nth-child(1),
.expected-room-revenue-table tfoot td:nth-child(2) {
  text-align: right;
}
CSS;
        $css = $this->upsertCssBlock((string) ($tpl->css ?? ''), self::CSS_ERR_START, self::CSS_ERR_END, $cssBlock, $rollback);

        if ($css !== $tpl->css) {
            if ($hasVersions) {
                $this->snapshot($db, $tpl, '2026_12_19_220000 ' . ($rollback ? 'rollback' : 'apply') . ' expected room revenue 12px & alignment');
            }
            $db->table('templates')->where('id', $tpl->id)->update([
                'css' => $css,
                'updated_at' => now(),
            ]);
        }
    }
};
