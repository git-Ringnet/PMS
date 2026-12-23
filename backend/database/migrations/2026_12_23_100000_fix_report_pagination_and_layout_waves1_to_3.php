<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Report Pagination & Layout Polish (Waves 1–3):
 *
 * 1. VIP_GUESTS_STANDARD (tpl#44 / R17):
 *    - Merge 10 trailing cells on `<tr class="pms-group-header">` into `<td class="group-value-cell" colspan="10">`
 *      (and sync `content_json` `groups[0].headerCells`) so `{{row.GuestType}}` is never crammed into an 8% column.
 *    - Enforce `table-layout: fixed` and `overflow-wrap: anywhere` on `.vip-guests-table`.
 * 2. UNPAID_SERVICE_BILLS_REFERENCE (tpl#48 / R321):
 *    - Normalize `<colgroup>` (and `content_json` widths) from 105% -> exact 100%.
 *    - Wrap `<table class="unpaid-service-bills-table">` inside `<div class="report-detail-band">`.
 * 3. RECEPTION_CASHIER_SHIFT_REFERENCE (tpl#55 / R15):
 *    - Preserve A4 portrait & 12px Roboto; tighten table cell `line-height: 1.2` / `padding: 3px 3px` via scoped CSS
 *      block, mark `.cashier-shift-allocation` & `.cashier-shift-signatures` with `data-pms-keep-together="1"`, and
 *      keep `.cashier-shift-section-title` attached to its table (`break-after: avoid`).
 * 4. STARLET_ROOM_FORECAST_REFERENCE (tpl#74):
 *    - Mark `.starlet-notes` with `data-pms-keep-together="1"`, wrap `<table class="starlet-table">` in
 *      `<div class="report-detail-band">`, and fix `.starlet-table td.num` specificity (`white-space: normal !important`)
 *      while preserving `12px` Roboto and `en-us-decimal`.
 * 5. CANCELLED_BOOKINGS_STANDARD (tpl#10):
 *    - Set `page_orientation` from `portrait` -> `landscape` (matching legacy Sheet 56 & reference template).
 * 6. DEPOSITS_SUMMARY_REFERENCE (tpl#57):
 *    - Set `page_orientation` from `portrait` -> `landscape` (matching legacy Sheet 71 & reference template).
 *    - Replace 13 `<col style="width:auto">` columns with balanced exact-100% percentage widths (HTML & JSON).
 * 7. Missing `<colgroup>` tables (tpl#15 NO_SHOW_BY_DAY, tpl#13 NO_SHOW, tpl#11 ROOM_MOVES,
 *    tpl#21 EARLY_CHECKOUT_ROOMS, tpl#22 TRANSPORTATION, tpl#23 RETURNING_GUESTS):
 *    - Insert exact 100%-sum `<colgroup>` (when absent) + wrap unwrapped detail tables in `.report-detail-band`
 *      + replace `tfoot{display:table-footer-group}` with `tfoot{display:table-row-group}` on No Show templates.
 * 8. Room lists, Expected Room Revenue, Management Revenue Statistics, and key summary/signature containers:
 *    - ARRIVING_ROOMS_STANDARD (tpl#1), DEPARTING_ROOMS_STANDARD (tpl#3), INHOUSE_GUESTS_STANDARD (tpl#18):
 *      keep summary blocks together (`data-pms-keep-together="1"`) & compact cell line-height/padding polish.
 *    - INHOUSE_ROOMS_STANDARD (tpl#4), EXPECTED_ROOM_REVENUE_REFERENCE (tpl#50),
 *      MANAGEMENT_REVENUE_STATISTICS_REFERENCE (tpl#75): zero table vertical margin for chunked PDF tables,
 *      `.report-detail-band` wrapper where missing, and `table-layout: fixed` + `.mgmt-chunk-title` on tpl#75.
 *    - Mark key summary/signature/grand-total blocks with `data-pms-keep-together="1"` on tpl#46, #51, #53, #58, #59, #66, #72.
 *
 * Single-connection, idempotent, and fully reversible migration using `DB::connection($this->getConnection())`.
 * Snapshots each modified row into `template_versions` prior to updating (using only base schema columns).
 */
return new class extends Migration
{
    private const CSS_VIP_START = '/* pms:wave3_vip_guests_start */';
    private const CSS_VIP_END = '/* pms:wave3_vip_guests_end */';
    private const CSS_CASHIER_START = '/* pms:wave3_pagination_start */';
    private const CSS_CASHIER_END = '/* pms:wave3_pagination_end */';
    private const CSS_STARLET_START = '/* pms:wave3_starlet_start */';
    private const CSS_STARLET_END = '/* pms:wave3_starlet_end */';
    private const CSS_ARRIVING_START = '/* pms:wave3_arriving_start */';
    private const CSS_ARRIVING_END = '/* pms:wave3_arriving_end */';
    private const CSS_DEPARTING_START = '/* pms:wave3_departing_start */';
    private const CSS_DEPARTING_END = '/* pms:wave3_departing_end */';
    private const CSS_INHOUSE_GUESTS_START = '/* pms:wave3_inhouse_guests_start */';
    private const CSS_INHOUSE_GUESTS_END = '/* pms:wave3_inhouse_guests_end */';
    private const CSS_INHOUSE_ROOMS_START = '/* pms:wave3_inhouse_rooms_start */';
    private const CSS_INHOUSE_ROOMS_END = '/* pms:wave3_inhouse_rooms_end */';
    private const CSS_EXPECTED_REV_START = '/* pms:wave3_expected_rev_start */';
    private const CSS_EXPECTED_REV_END = '/* pms:wave3_expected_rev_end */';
    private const CSS_MGMT_REV_START = '/* pms:wave3_mgmt_rev_start */';
    private const CSS_MGMT_REV_END = '/* pms:wave3_mgmt_rev_end */';
    private const CSS_SRD_START = '/* pms:wave3_srd_start */';
    private const CSS_SRD_END = '/* pms:wave3_srd_end */';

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
        $hasOrientation = $schema->hasColumn('templates', 'page_orientation');

        // Wave 3 Group 1–6
        $this->patchVipGuests($db, $hasVersions, $rollback);
        $this->patchUnpaidServiceBills($db, $hasVersions, $rollback);
        $this->patchReceptionCashierShift($db, $hasVersions, $rollback);
        $this->patchStarletRoomForecast($db, $hasVersions, $rollback);
        $this->patchCancelledBookings($db, $hasVersions, $hasOrientation, $rollback);
        $this->patchDepositsSummary($db, $hasVersions, $hasOrientation, $rollback);

        // Wave 3 Group 7: Missing <colgroup> tables (6 templates)
        $this->patchNoShowByDay($db, $hasVersions, $rollback);
        $this->patchNoShow($db, $hasVersions, $rollback);
        $this->patchRoomMoves($db, $hasVersions, $rollback);
        $this->patchEarlyCheckoutRooms($db, $hasVersions, $rollback);
        $this->patchTransportation($db, $hasVersions, $rollback);
        $this->patchReturningGuests($db, $hasVersions, $rollback);

        // Wave 3 Group 8: Room lists, Expected/Management Revenue & key keep-together containers
        $this->patchArrivingRooms($db, $hasVersions, $rollback);
        $this->patchDepartingRooms($db, $hasVersions, $rollback);
        $this->patchInhouseGuests($db, $hasVersions, $rollback);
        $this->patchInhouseRooms($db, $hasVersions, $rollback);
        $this->patchExpectedRoomRevenue($db, $hasVersions, $rollback);
        $this->patchManagementRevenueStatistics($db, $hasVersions, $rollback);
        $this->patchAdditionalKeepTogetherTemplates($db, $hasVersions, $rollback);
    }

    // -------------------------------------------------------------------------
    // Shared Helpers
    // -------------------------------------------------------------------------

    private function snapshot($db, object $tpl, string $note): void
    {
        $now = now();
        $db->table('template_versions')->insert([
            'template_id' => $tpl->id,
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

    /**
     * @param array<string, mixed> $updates
     */
    private function applyTemplateUpdate($db, object $tpl, array $updates, bool $hasVersions, string $note): void
    {
        $changed = false;
        foreach ($updates as $column => $value) {
            if (($tpl->{$column} ?? null) !== $value) {
                $changed = true;
                break;
            }
        }

        if (! $changed) {
            return;
        }

        if ($hasVersions) {
            $this->snapshot($db, $tpl, $note);
        }

        $updates['updated_at'] = now();
        $db->table('templates')->where('id', $tpl->id)->update($updates);
    }

    private function upsertCssBlock(string $css, string $start, string $end, string $block, bool $rollback): string
    {
        if ($rollback) {
            if (! str_contains($css, $start)) {
                return $css;
            }
            $pattern = '/(?:(?:\r?\n){2}|^)' . preg_quote($start, '/') . '.*?' . preg_quote($end, '/') . '/s';

            return preg_replace($pattern, '', $css) ?? $css;
        }

        $framed = $start . "\n" . trim($block) . "\n" . $end;
        if (str_contains($css, $start) && str_contains($css, $end)) {
            $pattern = '/' . preg_quote($start, '/') . '.*?' . preg_quote($end, '/') . '/s';

            return preg_replace($pattern, str_replace(['\\', '$'], ['\\\\', '\\$'], $framed), $css) ?? $css;
        }

        return ($css === '' ? '' : $css . "\n\n") . $framed;
    }

    /** @param list<string> $widths */
    private function buildColgroup(array $widths): string
    {
        $cols = '';
        foreach ($widths as $width) {
            $cols .= '<col style="width:' . $width . '">';
        }

        return '<colgroup>' . $cols . '</colgroup>';
    }

    /** @param list<string> $widths */
    private function toggleMissingColgroup(string $html, string $tableClass, array $widths, bool $rollback): string
    {
        $colgroup = $this->buildColgroup($widths);
        $tablePattern = '/(<table\b[^>]*\bclass="[^"]*\b' . preg_quote($tableClass, '/') . '\b[^"]*"[^>]*>)(.*?)(<\/table>)/s';

        return preg_replace_callback($tablePattern, static function (array $m) use ($colgroup, $rollback): string {
            [$full, $open, $inner, $close] = $m;
            if ($rollback) {
                if (! str_contains($inner, $colgroup)) {
                    return $full;
                }

                return $open . str_replace($colgroup, '', $inner) . $close;
            }
            if (stripos($inner, '<colgroup') !== false) {
                return $full;
            }

            return $open . $colgroup . $inner . $close;
        }, $html, 1) ?? $html;
    }

    /**
     * @param list<string> $fromWidths
     * @param list<string> $toWidths
     */
    private function replaceColgroupWidths(string $html, string $tableClass, array $fromWidths, array $toWidths): string
    {
        $tablePattern = '/(<table\b[^>]*\bclass="[^"]*\b' . preg_quote($tableClass, '/') . '\b[^"]*"[^>]*>\s*<colgroup>)(.*?)(<\/colgroup>)/is';

        return preg_replace_callback($tablePattern, static function (array $m) use ($fromWidths, $toWidths): string {
            [$full, $prefix, $body, $suffix] = $m;
            preg_match_all('/<col\b[^>]*style="[^"]*width\s*:\s*([^;"\s]+)[^"]*"[^>]*>/i', $body, $cols);
            $current = array_map(static fn (string $v): string => strtolower(trim($v)), $cols[1] ?? []);
            $expected = array_map(static fn (string $v): string => strtolower(trim($v)), $fromWidths);

            if ($current !== $expected || count($current) !== count($toWidths)) {
                return $full;
            }

            $idx = 0;
            $updatedBody = preg_replace_callback(
                '/(<col\b[^>]*style="[^"]*width\s*:\s*)([^;"\s]+)([^"]*"[^>]*>)/i',
                static function (array $cm) use ($toWidths, &$idx): string {
                    $replacement = $toWidths[$idx] ?? $cm[2];
                    $idx++;

                    return $cm[1] . $replacement . $cm[3];
                },
                $body
            );

            return $prefix . ($updatedBody ?? $body) . $suffix;
        }, $html, 1) ?? $html;
    }

    private function encodeJsonPreservingStyle(array $decoded, string $original): string
    {
        $flags = JSON_UNESCAPED_UNICODE;
        if (! str_contains($original, '\\/')) {
            $flags |= JSON_UNESCAPED_SLASHES;
        }

        return json_encode($decoded, $flags) ?: $original;
    }

    /**
     * @param list<string> $fromWidths
     * @param list<string> $toWidths
     */
    private function replaceJsonColumnWidths(?string $jsonStr, array $fromWidths, array $toWidths, bool $unsetOnMatch = false): ?string
    {
        if (! is_string($jsonStr) || $jsonStr === '') {
            return $jsonStr;
        }

        $json = json_decode($jsonStr, true);
        if (! is_array($json) || ! isset($json['detail']) || ! is_array($json['detail'])) {
            return $jsonStr;
        }

        $changed = false;
        foreach ($json['detail'] as &$block) {
            if (($block['type'] ?? '') !== 'table' || empty($block['columns']) || ! is_array($block['columns'])) {
                continue;
            }
            if (count($block['columns']) !== count($toWidths)) {
                continue;
            }
            $current = array_map(
                static fn (array $col): string => strtolower(trim((string) ($col['width'] ?? 'auto'))),
                $block['columns']
            );
            $expected = array_map(static fn (string $v): string => strtolower(trim($v)), $fromWidths);
            if ($current !== $expected) {
                continue;
            }
            foreach ($block['columns'] as $i => &$col) {
                if ($unsetOnMatch) {
                    unset($col['width']);
                } else {
                    $col['width'] = $toWidths[$i];
                }
            }
            unset($col);
            $changed = true;
        }
        unset($block);

        return $changed ? $this->encodeJsonPreservingStyle($json, $jsonStr) : $jsonStr;
    }

    private function toggleDetailBandWrap(string $html, string $tableClass, bool $rollback): string
    {
        $tablePattern = '/<table\b[^>]*\bclass="[^"]*\b' . preg_quote($tableClass, '/') . '\b[^"]*"[^>]*>.*?<\/table>/s';
        if ($rollback) {
            return preg_replace(
                '/<div class="report-detail-band">\s*(<table\b[^>]*\bclass="[^"]*\b' . preg_quote($tableClass, '/') . '\b[^"]*"[^>]*>.*?<\/table>)\s*<\/div>/s',
                '$1',
                $html,
                1
            ) ?? $html;
        }

        if (preg_match('/<div\b[^>]*\bclass="[^"]*\breport-detail-band\b[^"]*"/i', $html) === 1) {
            return $html;
        }

        return preg_replace($tablePattern, '<div class="report-detail-band">$0</div>', $html, 1) ?? $html;
    }

    private function toggleKeepTogetherOnTag(string $html, string $tagName, string $className, bool $rollback): string
    {
        $pattern = '/<' . preg_quote($tagName, '/') . '\b[^>]*\bclass="[^"]*\b' . preg_quote($className, '/') . '\b[^"]*"[^>]*>/i';

        return preg_replace_callback($pattern, static function (array $m) use ($rollback): string {
            $tag = $m[0];
            if ($rollback) {
                return preg_replace('/\s+data-pms-keep-together="1"/i', '', $tag) ?? $tag;
            }
            if (stripos($tag, 'data-pms-keep-together') !== false) {
                return $tag;
            }

            return substr($tag, 0, -1) . ' data-pms-keep-together="1">';
        }, $html) ?? $html;
    }

    private function toggleTfootRowGroup(string $css, bool $rollback): string
    {
        if ($rollback) {
            return preg_replace('/tfoot\s*\{\s*display\s*:\s*table-row-group\s*;?\s*\}/i', 'tfoot{display:table-footer-group}', $css) ?? $css;
        }

        return preg_replace('/tfoot\s*\{\s*display\s*:\s*table-footer-group\s*;?\s*\}/i', 'tfoot{display:table-row-group}', $css) ?? $css;
    }

    // -------------------------------------------------------------------------
    // 1. VIP_GUESTS_STANDARD (tpl#44)
    // -------------------------------------------------------------------------

    private function patchVipGuests($db, bool $hasVersions, bool $rollback): void
    {
        $rows = $db->table('templates')->where('report', 'VIP_GUESTS_STANDARD')->orderBy('id')->get();
        foreach ($rows as $tpl) {
            $html = (string) ($tpl->content_html ?? '');
            if ($rollback) {
                $html = preg_replace_callback(
                    '/<td class="group-value-cell" colspan="10"([^>]*)>(<span[^>]*>\{\{row\.GuestType\}\}<\/span>)<\/td>/s',
                    static fn (array $m): string => '<td class="group-value-cell"' . $m[1] . '>' . $m[2] . '</td>' . str_repeat("\n      <td></td>", 9),
                    $html,
                    1
                ) ?? $html;
            } else {
                $html = preg_replace_callback(
                    '/<td class="group-value-cell"(?![^>]*colspan=)([^>]*)>(<span[^>]*>\{\{row\.GuestType\}\}<\/span>)<\/td>(?:\s*<td><\/td>){9}/s',
                    static fn (array $m): string => '<td class="group-value-cell" colspan="10"' . $m[1] . '>' . $m[2] . '</td>',
                    $html,
                    1
                ) ?? $html;
            }

            $jsonStr = $tpl->content_json;
            if (is_string($jsonStr) && $jsonStr !== '') {
                $json = json_decode($jsonStr, true);
                if (is_array($json) && isset($json['detail']) && is_array($json['detail'])) {
                    $changedJson = false;
                    foreach ($json['detail'] as &$block) {
                        if (($block['id'] ?? '') !== 'vip_guests_table') {
                            continue;
                        }
                        foreach (['groups', 'grouping'] as $groupKey) {
                            if (empty($block[$groupKey][0]['headerCells']) || ! is_array($block[$groupKey][0]['headerCells'])) {
                                continue;
                            }
                            $cells = $block[$groupKey][0]['headerCells'];
                            if ($rollback) {
                                if (count($cells) === 2 && ($cells[1]['id'] ?? '') === 'group_value_cell' && (int) ($cells[1]['colspan'] ?? 1) === 10) {
                                    $cells[1]['colspan'] = 1;
                                    for ($i = 3; $i <= 11; $i++) {
                                        $cells[] = ['id' => 'group_empty_' . $i, 'type' => 'text', 'content' => '', 'colspan' => 1];
                                    }
                                    $block[$groupKey][0]['headerCells'] = $cells;
                                    $changedJson = true;
                                }
                            } else {
                                if (count($cells) === 11 && ($cells[1]['id'] ?? '') === 'group_value_cell' && (int) ($cells[1]['colspan'] ?? 1) === 1) {
                                    $cells[1]['colspan'] = 10;
                                    $block[$groupKey][0]['headerCells'] = [$cells[0], $cells[1]];
                                    $changedJson = true;
                                }
                            }
                        }
                    }
                    unset($block);
                    if ($changedJson) {
                        $jsonStr = $this->encodeJsonPreservingStyle($json, $jsonStr);
                    }
                }
            }

            $cssBlock = <<<'CSS'
.vip-guests-table {
  table-layout: fixed !important;
}
.vip-guests-table th,
.vip-guests-table td {
  overflow-wrap: anywhere;
}
CSS;
            $css = $this->upsertCssBlock((string) ($tpl->css ?? ''), self::CSS_VIP_START, self::CSS_VIP_END, $cssBlock, $rollback);

            $this->applyTemplateUpdate(
                $db,
                $tpl,
                ['content_html' => $html, 'content_json' => $jsonStr, 'css' => $css],
                $hasVersions,
                '2026_12_23_100000 ' . ($rollback ? 'rollback' : 'apply') . ' vip guests group header colspan & fixed layout'
            );
        }
    }

    // -------------------------------------------------------------------------
    // 2. UNPAID_SERVICE_BILLS_REFERENCE (tpl#48)
    // -------------------------------------------------------------------------

    private function patchUnpaidServiceBills($db, bool $hasVersions, bool $rollback): void
    {
        $oldWidths = ['3%', '5%', '8%', '13%', '7%', '7%', '14%', '11%', '7%', '5%', '5%', '7%', '4%', '5%', '4%'];
        $newWidths = ['3%', '5%', '7%', '12%', '7%', '7%', '13%', '10%', '7%', '5%', '5%', '7%', '4%', '4%', '4%'];
        [$from, $to] = $rollback ? [$newWidths, $oldWidths] : [$oldWidths, $newWidths];

        $rows = $db->table('templates')->where('report', 'UNPAID_SERVICE_BILLS_REFERENCE')->orderBy('id')->get();
        foreach ($rows as $tpl) {
            $html = (string) ($tpl->content_html ?? '');
            $html = $this->replaceColgroupWidths($html, 'unpaid-service-bills-table', $from, $to);
            $html = $this->toggleDetailBandWrap($html, 'unpaid-service-bills-table', $rollback);
            $jsonStr = $this->replaceJsonColumnWidths($tpl->content_json, $from, $to);

            $this->applyTemplateUpdate(
                $db,
                $tpl,
                ['content_html' => $html, 'content_json' => $jsonStr],
                $hasVersions,
                '2026_12_23_100000 ' . ($rollback ? 'rollback' : 'apply') . ' unpaid service bills 100% colgroup & detail band'
            );
        }
    }

    // -------------------------------------------------------------------------
    // 3. RECEPTION_CASHIER_SHIFT_REFERENCE (tpl#55)
    // -------------------------------------------------------------------------

    private function patchReceptionCashierShift($db, bool $hasVersions, bool $rollback): void
    {
        $oldWithWidths = ['7%', '6.5%', '17%', '13%', '6.5%', '6.5%', '4.5%', '6%', '8%', '6%', '19%'];
        $newWithWidths = ['7%', '6%', '15%', '13%', '6.5%', '6.5%', '6%', '6%', '11%', '6%', '17%'];
        $oldWithoutWidths = ['7%', '6.5%', '21%', '6.5%', '6.5%', '4.5%', '6%', '8%', '6%', '28%'];
        $newWithoutWidths = ['7%', '6%', '19.5%', '6.5%', '6.5%', '6%', '6%', '11%', '6%', '25.5%'];

        [$withFrom, $withTo] = $rollback ? [$newWithWidths, $oldWithWidths] : [$oldWithWidths, $newWithWidths];
        [$withoutFrom, $withoutTo] = $rollback ? [$newWithoutWidths, $oldWithoutWidths] : [$oldWithoutWidths, $newWithoutWidths];

        $withFromCg = $this->buildColgroup($withFrom);
        $withToCg = $this->buildColgroup($withTo);
        $withoutFromCg = $this->buildColgroup($withoutFrom);
        $withoutToCg = $this->buildColgroup($withoutTo);

        $rows = $db->table('templates')->where('report', 'RECEPTION_CASHIER_SHIFT_REFERENCE')->orderBy('id')->get();
        foreach ($rows as $tpl) {
            $html = (string) ($tpl->content_html ?? '');
            $html = $this->toggleKeepTogetherOnTag($html, 'section', 'cashier-shift-allocation', $rollback);
            $html = $this->toggleKeepTogetherOnTag($html, 'div', 'cashier-shift-signatures', $rollback);
            if (str_contains($html, $withFromCg)) {
                $html = str_replace($withFromCg, $withToCg, $html);
            }
            if (str_contains($html, $withoutFromCg)) {
                $html = str_replace($withoutFromCg, $withoutToCg, $html);
            }

            $jsonStr = $tpl->content_json;
            if (is_string($jsonStr) && $jsonStr !== '') {
                $jsonStr = $this->replaceJsonColumnWidths($jsonStr, $withFrom, $withTo);
                $jsonStr = $this->replaceJsonColumnWidths($jsonStr, $withoutFrom, $withoutTo);
            }
            if (is_string($jsonStr) && $jsonStr !== '') {
                $json = json_decode($jsonStr, true);
                if (is_array($json) && isset($json['footer']) && is_array($json['footer'])) {
                    $changedJson = false;
                    foreach ($json['footer'] as &$block) {
                        if (($block['id'] ?? '') === 'cashier_shift_signatures' && isset($block['content']) && is_string($block['content'])) {
                            $updated = $this->toggleKeepTogetherOnTag($block['content'], 'div', 'cashier-shift-signatures', $rollback);
                            if ($updated !== $block['content']) {
                                $block['content'] = $updated;
                                $changedJson = true;
                            }
                        }
                    }
                    unset($block);
                    if ($changedJson) {
                        $jsonStr = $this->encodeJsonPreservingStyle($json, $jsonStr);
                    }
                }
            }

            $cssBlock = <<<'CSS'
.cashier-shift-main-table th,
.cashier-shift-main-table td,
.cashier-shift-summary-table th,
.cashier-shift-summary-table td {
  line-height: 1.2 !important;
  padding: 3px 3px !important;
}
.cashier-shift-section-title {
  page-break-after: avoid !important;
  break-after: avoid !important;
}
CSS;
            $css = $this->upsertCssBlock((string) ($tpl->css ?? ''), self::CSS_CASHIER_START, self::CSS_CASHIER_END, $cssBlock, $rollback);

            $this->applyTemplateUpdate(
                $db,
                $tpl,
                ['content_html' => $html, 'content_json' => $jsonStr, 'css' => $css],
                $hasVersions,
                '2026_12_23_100000 ' . ($rollback ? 'rollback' : 'apply') . ' cashier shift compact pagination & keep-together'
            );
        }
    }

    // -------------------------------------------------------------------------
    // 4. STARLET_ROOM_FORECAST_REFERENCE (tpl#74)
    // -------------------------------------------------------------------------

    private function patchStarletRoomForecast($db, bool $hasVersions, bool $rollback): void
    {
        $rows = $db->table('templates')->where('report', 'STARLET_ROOM_FORECAST_REFERENCE')->orderBy('id')->get();
        foreach ($rows as $tpl) {
            $html = (string) ($tpl->content_html ?? '');
            $html = $this->toggleDetailBandWrap($html, 'starlet-table', $rollback);
            $html = $this->toggleKeepTogetherOnTag($html, 'div', 'starlet-notes', $rollback);

            $jsonStr = $tpl->content_json;
            if (is_string($jsonStr) && $jsonStr !== '') {
                $json = json_decode($jsonStr, true);
                if (is_array($json) && isset($json['footer']) && is_array($json['footer'])) {
                    $changedJson = false;
                    foreach ($json['footer'] as &$block) {
                        if (($block['id'] ?? '') === 'st_notes' && isset($block['content']) && is_string($block['content'])) {
                            $updated = $this->toggleKeepTogetherOnTag($block['content'], 'div', 'starlet-notes', $rollback);
                            if ($updated !== $block['content']) {
                                $block['content'] = $updated;
                                $changedJson = true;
                            }
                        }
                    }
                    unset($block);
                    if ($changedJson) {
                        $jsonStr = $this->encodeJsonPreservingStyle($json, $jsonStr);
                    }
                }
            }

            $cssBlock = <<<'CSS'
.starlet-table td.num {
  white-space: normal !important;
  overflow-wrap: anywhere;
}
.starlet-table th,
.starlet-table td {
  padding: 2px 1.5px !important;
}
.starlet-notes {
  page-break-inside: avoid !important;
  break-inside: avoid !important;
}
CSS;
            $css = $this->upsertCssBlock((string) ($tpl->css ?? ''), self::CSS_STARLET_START, self::CSS_STARLET_END, $cssBlock, $rollback);

            $this->applyTemplateUpdate(
                $db,
                $tpl,
                ['content_html' => $html, 'content_json' => $jsonStr, 'css' => $css],
                $hasVersions,
                '2026_12_23_100000 ' . ($rollback ? 'rollback' : 'apply') . ' starlet notes keep-together & td.num wrapping'
            );
        }
    }

    // -------------------------------------------------------------------------
    // 5. CANCELLED_BOOKINGS_STANDARD (tpl#10)
    // -------------------------------------------------------------------------

    private function patchCancelledBookings($db, bool $hasVersions, bool $hasOrientation, bool $rollback): void
    {
        if (! $hasOrientation) {
            return;
        }

        $targetOrientation = $rollback ? 'portrait' : 'landscape';
        $rows = $db->table('templates')->where('report', 'CANCELLED_BOOKINGS_STANDARD')->orderBy('id')->get();
        foreach ($rows as $tpl) {
            $this->applyTemplateUpdate(
                $db,
                $tpl,
                ['page_orientation' => $targetOrientation],
                $hasVersions,
                '2026_12_23_100000 ' . ($rollback ? 'rollback' : 'apply') . ' cancelled bookings landscape orientation'
            );
        }
    }

    // -------------------------------------------------------------------------
    // 6. DEPOSITS_SUMMARY_REFERENCE (tpl#57)
    // -------------------------------------------------------------------------

    private function patchDepositsSummary($db, bool $hasVersions, bool $hasOrientation, bool $rollback): void
    {
        $autoWidths = array_fill(0, 13, 'auto');
        $newWidths = ['7%', '6%', '8%', '5%', '9%', '11%', '11%', '7%', '7%', '8%', '7%', '8%', '6%'];
        [$from, $to] = $rollback ? [$newWidths, $autoWidths] : [$autoWidths, $newWidths];

        $rows = $db->table('templates')->where('report', 'DEPOSITS_SUMMARY_REFERENCE')->orderBy('id')->get();
        foreach ($rows as $tpl) {
            $html = $this->replaceColgroupWidths((string) ($tpl->content_html ?? ''), 'deposits-summary-table', $from, $to);
            $jsonStr = $this->replaceJsonColumnWidths($tpl->content_json, $from, $to, $rollback);

            $updates = [
                'content_html' => $html,
                'content_json' => $jsonStr,
            ];
            if ($hasOrientation) {
                $updates['page_orientation'] = $rollback ? 'portrait' : 'landscape';
            }

            $this->applyTemplateUpdate(
                $db,
                $tpl,
                $updates,
                $hasVersions,
                '2026_12_23_100000 ' . ($rollback ? 'rollback' : 'apply') . ' deposits summary landscape & 100% colgroup'
            );
        }
    }

    // -------------------------------------------------------------------------
    // 7. Missing <colgroup> tables (6 templates)
    // -------------------------------------------------------------------------

    private function patchNoShowByDay($db, bool $hasVersions, bool $rollback): void
    {
        $oldWidths = ['6%', '8%', '15%', '12%', '8%', '8%', '8%', '5%', '8%', '5%', '9%', '8%', '4%', '12%'];
        $newWidths = ['5%', '6%', '10%', '10%', '7%', '7%', '7%', '4%', '7%', '5%', '8%', '7%', '4%', '13%'];
        [$from, $to] = $rollback ? [$newWidths, $oldWidths] : [$oldWidths, $newWidths];

        $rows = $db->table('templates')->where('report', 'NO_SHOW_BY_DAY_STANDARD')->orderBy('id')->get();
        foreach ($rows as $tpl) {
            $html = (string) ($tpl->content_html ?? '');
            if ($rollback) {
                $html = $this->toggleDetailBandWrap($html, 'no-show-day-table', true);
                $html = $this->toggleMissingColgroup($html, 'no-show-day-table', $newWidths, true);
            } else {
                $html = $this->toggleMissingColgroup($html, 'no-show-day-table', $newWidths, false);
                $html = $this->toggleDetailBandWrap($html, 'no-show-day-table', false);
            }

            $css = $this->toggleTfootRowGroup((string) ($tpl->css ?? ''), $rollback);
            $jsonStr = $this->replaceJsonColumnWidths($tpl->content_json, $from, $to);

            $this->applyTemplateUpdate(
                $db,
                $tpl,
                ['content_html' => $html, 'content_json' => $jsonStr, 'css' => $css],
                $hasVersions,
                '2026_12_23_100000 ' . ($rollback ? 'rollback' : 'apply') . ' no show by day colgroup, detail band & tfoot'
            );
        }
    }

    private function patchNoShow($db, bool $hasVersions, bool $rollback): void
    {
        $oldWidths = ['6%', '8%', '15%', '12%', '8%', '8%', '5%', '8%', '5%', '9%', '8%', '4%', '12%'];
        $newWidths = ['5%', '6%', '11%', '11%', '7%', '7%', '4%', '7%', '5%', '8%', '8%', '4%', '17%'];
        [$from, $to] = $rollback ? [$newWidths, $oldWidths] : [$oldWidths, $newWidths];

        $rows = $db->table('templates')->where('report', 'NO_SHOW_STANDARD')->orderBy('id')->get();
        foreach ($rows as $tpl) {
            $html = (string) ($tpl->content_html ?? '');
            if ($rollback) {
                $html = $this->toggleDetailBandWrap($html, 'no-show-table', true);
                $html = $this->toggleMissingColgroup($html, 'no-show-table', $newWidths, true);
            } else {
                $html = $this->toggleMissingColgroup($html, 'no-show-table', $newWidths, false);
                $html = $this->toggleDetailBandWrap($html, 'no-show-table', false);
            }

            $css = $this->toggleTfootRowGroup((string) ($tpl->css ?? ''), $rollback);
            $jsonStr = $this->replaceJsonColumnWidths($tpl->content_json, $from, $to);

            $this->applyTemplateUpdate(
                $db,
                $tpl,
                ['content_html' => $html, 'content_json' => $jsonStr, 'css' => $css],
                $hasVersions,
                '2026_12_23_100000 ' . ($rollback ? 'rollback' : 'apply') . ' no show colgroup, detail band & tfoot'
            );
        }
    }

    private function patchRoomMoves($db, bool $hasVersions, bool $rollback): void
    {
        $oldWidths = ['4%', '8%', '14%', '9%', '6%', '11%', '8%', '9%', '7%', '8%', '11%', '8%', '8%', '9%'];
        $newWidths = ['3.5%', '6.5%', '11%', '7%', '5%', '6.5%', '7.5%', '7%', '5.5%', '6.5%', '6.5%', '7.5%', '7%', '13%'];
        [$from, $to] = $rollback ? [$newWidths, $oldWidths] : [$oldWidths, $newWidths];

        $rows = $db->table('templates')->where('report', 'ROOM_MOVES_STANDARD')->orderBy('id')->get();
        foreach ($rows as $tpl) {
            $html = $this->toggleMissingColgroup((string) ($tpl->content_html ?? ''), 'room-moves-table', $newWidths, $rollback);
            $jsonStr = $this->replaceJsonColumnWidths($tpl->content_json, $from, $to);

            $this->applyTemplateUpdate(
                $db,
                $tpl,
                ['content_html' => $html, 'content_json' => $jsonStr],
                $hasVersions,
                '2026_12_23_100000 ' . ($rollback ? 'rollback' : 'apply') . ' room moves 100% colgroup'
            );
        }
    }

    private function patchEarlyCheckoutRooms($db, bool $hasVersions, bool $rollback): void
    {
        $oldWidths = ['4%', '8%', '7%', '9%', '15%', '9%', '11%', '11%', '8%', '10%', '8%'];
        $newWidths = ['4%', '7%', '6%', '8%', '15%', '8%', '9%', '8%', '6%', '9%', '20%'];
        [$from, $to] = $rollback ? [$newWidths, $oldWidths] : [$oldWidths, $newWidths];

        $rows = $db->table('templates')->where('report', 'EARLY_CHECKOUT_ROOMS_STANDARD')->orderBy('id')->get();
        foreach ($rows as $tpl) {
            $html = $this->toggleMissingColgroup((string) ($tpl->content_html ?? ''), 'early-checkout-table', $newWidths, $rollback);
            $jsonStr = $this->replaceJsonColumnWidths($tpl->content_json, $from, $to);

            $this->applyTemplateUpdate(
                $db,
                $tpl,
                ['content_html' => $html, 'content_json' => $jsonStr],
                $hasVersions,
                '2026_12_23_100000 ' . ($rollback ? 'rollback' : 'apply') . ' early checkout rooms 100% colgroup'
            );
        }
    }

    private function patchTransportation($db, bool $hasVersions, bool $rollback): void
    {
        $widths = ['4%', '8%', '15%', '12%', '10%', '9%', '7%', '8%', '15%', '12%'];

        $rows = $db->table('templates')->where('report', 'TRANSPORTATION_STANDARD')->orderBy('id')->get();
        foreach ($rows as $tpl) {
            $html = $this->toggleMissingColgroup((string) ($tpl->content_html ?? ''), 'transportation-table', $widths, $rollback);

            $this->applyTemplateUpdate(
                $db,
                $tpl,
                ['content_html' => $html],
                $hasVersions,
                '2026_12_23_100000 ' . ($rollback ? 'rollback' : 'apply') . ' transportation 100% colgroup'
            );
        }
    }

    private function patchReturningGuests($db, bool $hasVersions, bool $rollback): void
    {
        $widths = ['6%', '12%', '9%', '13%', '13%', '12%', '12%', '23%'];

        $rows = $db->table('templates')->where('report', 'RETURNING_GUESTS_STANDARD')->orderBy('id')->get();
        foreach ($rows as $tpl) {
            $html = (string) ($tpl->content_html ?? '');
            if ($rollback) {
                $html = $this->toggleDetailBandWrap($html, 'returning-table', true);
                $html = $this->toggleMissingColgroup($html, 'returning-table', $widths, true);
                $html = $this->toggleKeepTogetherOnTag($html, 'div', 'grand-total', true);
            } else {
                $html = $this->toggleMissingColgroup($html, 'returning-table', $widths, false);
                $html = $this->toggleDetailBandWrap($html, 'returning-table', false);
                $html = $this->toggleKeepTogetherOnTag($html, 'div', 'grand-total', false);
            }

            $this->applyTemplateUpdate(
                $db,
                $tpl,
                ['content_html' => $html],
                $hasVersions,
                '2026_12_23_100000 ' . ($rollback ? 'rollback' : 'apply') . ' returning guests 100% colgroup & detail band'
            );
        }
    }

    // -------------------------------------------------------------------------
    // 8. Room Lists, Expected/Management Revenue & Key Keep-Together Containers
    // -------------------------------------------------------------------------

    private function patchArrivingRooms($db, bool $hasVersions, bool $rollback): void
    {
        $rows = $db->table('templates')->where('report', 'ARRIVING_ROOMS_STANDARD')->orderBy('id')->get();
        foreach ($rows as $tpl) {
            $html = $this->toggleKeepTogetherOnTag((string) ($tpl->content_html ?? ''), 'div', 'summary-section', $rollback);
            $cssBlock = <<<'CSS'
.arrival-report-table th,
.arrival-report-table td {
  line-height: 1.2;
  padding: 3px 2px;
}
.summary-section {
  break-inside: avoid;
  page-break-inside: avoid;
}
CSS;
            $css = $this->upsertCssBlock((string) ($tpl->css ?? ''), self::CSS_ARRIVING_START, self::CSS_ARRIVING_END, $cssBlock, $rollback);

            $this->applyTemplateUpdate(
                $db,
                $tpl,
                ['content_html' => $html, 'css' => $css],
                $hasVersions,
                '2026_12_23_100000 ' . ($rollback ? 'rollback' : 'apply') . ' arriving rooms summary keep-together & polish'
            );
        }
    }

    private function patchDepartingRooms($db, bool $hasVersions, bool $rollback): void
    {
        $rows = $db->table('templates')->where('report', 'DEPARTING_ROOMS_STANDARD')->orderBy('id')->get();
        foreach ($rows as $tpl) {
            $html = (string) ($tpl->content_html ?? '');
            if ($rollback) {
                $html = preg_replace(
                    '/<div class="summary-section" data-pms-keep-together="1">(<h2>BẢNG KÊ CHI TIẾT THEO LOẠI PHÒNG<\/h2>\s*<table class="room-type-summary-table">.*?<\/table>)<\/div>/s',
                    '$1',
                    $html,
                    1
                ) ?? $html;
            } elseif (! str_contains($html, 'data-pms-keep-together="1"')) {
                $html = preg_replace(
                    '/<h2>BẢNG KÊ CHI TIẾT THEO LOẠI PHÒNG<\/h2>\s*<table class="room-type-summary-table">.*?<\/table>/s',
                    '<div class="summary-section" data-pms-keep-together="1">$0</div>',
                    $html,
                    1
                ) ?? $html;
            }

            $cssBlock = <<<'CSS'
.departure-report-table th,
.departure-report-table td {
  line-height: 1.2;
  padding: 3px 2px;
}
.summary-section {
  break-inside: avoid;
  page-break-inside: avoid;
}
CSS;
            $css = $this->upsertCssBlock((string) ($tpl->css ?? ''), self::CSS_DEPARTING_START, self::CSS_DEPARTING_END, $cssBlock, $rollback);

            $this->applyTemplateUpdate(
                $db,
                $tpl,
                ['content_html' => $html, 'css' => $css],
                $hasVersions,
                '2026_12_23_100000 ' . ($rollback ? 'rollback' : 'apply') . ' departing rooms summary keep-together & polish'
            );
        }
    }

    private function patchInhouseGuests($db, bool $hasVersions, bool $rollback): void
    {
        $rows = $db->table('templates')->where('report', 'INHOUSE_GUESTS_STANDARD')->orderBy('id')->get();
        foreach ($rows as $tpl) {
            $html = (string) ($tpl->content_html ?? '');
            $html = $this->toggleDetailBandWrap($html, 'inhouse-guests-table', $rollback);
            if ($rollback) {
                $html = preg_replace(
                    '/<div class="summary-section" data-pms-keep-together="1">(<table\b[^>]*\bclass="[^"]*\bnationality-summary\b[^"]*"[^>]*>.*?<\/table>)<\/div>/s',
                    '$1',
                    $html,
                    1
                ) ?? $html;
            } elseif (! str_contains($html, 'data-pms-keep-together="1"')) {
                $html = preg_replace(
                    '/<table\b[^>]*\bclass="[^"]*\bnationality-summary\b[^"]*"[^>]*>.*?<\/table>/s',
                    '<div class="summary-section" data-pms-keep-together="1">$0</div>',
                    $html,
                    1
                ) ?? $html;
            }

            $cssBlock = <<<'CSS'
.inhouse-guests-table,
.nationality-summary {
  margin-top: 0 !important;
  margin-bottom: 0 !important;
}
.inhouse-guests-table th,
.inhouse-guests-table td {
  line-height: 1.2;
  padding: 3px 2px;
}
.summary-section {
  margin-top: 16px;
  break-inside: avoid;
  page-break-inside: avoid;
}
CSS;
            $css = $this->upsertCssBlock((string) ($tpl->css ?? ''), self::CSS_INHOUSE_GUESTS_START, self::CSS_INHOUSE_GUESTS_END, $cssBlock, $rollback);

            $this->applyTemplateUpdate(
                $db,
                $tpl,
                ['content_html' => $html, 'css' => $css],
                $hasVersions,
                '2026_12_23_100000 ' . ($rollback ? 'rollback' : 'apply') . ' inhouse guests summary keep-together & polish'
            );
        }
    }

    private function patchInhouseRooms($db, bool $hasVersions, bool $rollback): void
    {
        $rows = $db->table('templates')->where('report', 'INHOUSE_ROOMS_STANDARD')->orderBy('id')->get();
        foreach ($rows as $tpl) {
            $cssBlock = <<<'CSS'
.inhouse-table,
.summary-table,
.inhouse-wrap table {
  margin-top: 0 !important;
  margin-bottom: 0 !important;
}
CSS;
            $css = $this->upsertCssBlock((string) ($tpl->css ?? ''), self::CSS_INHOUSE_ROOMS_START, self::CSS_INHOUSE_ROOMS_END, $cssBlock, $rollback);

            $this->applyTemplateUpdate(
                $db,
                $tpl,
                ['css' => $css],
                $hasVersions,
                '2026_12_23_100000 ' . ($rollback ? 'rollback' : 'apply') . ' inhouse rooms zero table vertical margin'
            );
        }
    }

    private function patchExpectedRoomRevenue($db, bool $hasVersions, bool $rollback): void
    {
        $rows = $db->table('templates')->where('report', 'EXPECTED_ROOM_REVENUE_REFERENCE')->orderBy('id')->get();
        foreach ($rows as $tpl) {
            $html = $this->toggleDetailBandWrap((string) ($tpl->content_html ?? ''), 'expected-room-revenue-table', $rollback);
            $cssBlock = <<<'CSS'
.expected-room-revenue-table {
  margin-top: 0 !important;
  margin-bottom: 0 !important;
}
CSS;
            $css = $this->upsertCssBlock((string) ($tpl->css ?? ''), self::CSS_EXPECTED_REV_START, self::CSS_EXPECTED_REV_END, $cssBlock, $rollback);

            $this->applyTemplateUpdate(
                $db,
                $tpl,
                ['content_html' => $html, 'css' => $css],
                $hasVersions,
                '2026_12_23_100000 ' . ($rollback ? 'rollback' : 'apply') . ' expected room revenue detail band & zero margin'
            );
        }
    }

    private function patchManagementRevenueStatistics($db, bool $hasVersions, bool $rollback): void
    {
        $rows = $db->table('templates')->where('report', 'MANAGEMENT_REVENUE_STATISTICS_REFERENCE')->orderBy('id')->get();
        foreach ($rows as $tpl) {
            $html = (string) ($tpl->content_html ?? '');
            if ($rollback) {
                $html = str_replace('<div class="report-detail-band">{{horizontal_table_html}}</div>', '{{horizontal_table_html}}', $html);
            } elseif (! str_contains($html, 'class="report-detail-band"') && str_contains($html, '{{horizontal_table_html}}')) {
                $html = str_replace('{{horizontal_table_html}}', '<div class="report-detail-band">{{horizontal_table_html}}</div>', $html);
            }
            $html = $this->toggleKeepTogetherOnTag($html, 'div', 'grand-total', $rollback);

            $jsonStr = $tpl->content_json;
            if (is_string($jsonStr) && $jsonStr !== '') {
                $json = json_decode($jsonStr, true);
                if (is_array($json) && isset($json['footer']) && is_array($json['footer'])) {
                    $changedJson = false;
                    foreach ($json['footer'] as &$block) {
                        if (($block['id'] ?? '') === 'mgmt_footer' && isset($block['content']) && is_string($block['content'])) {
                            $updated = $this->toggleKeepTogetherOnTag($block['content'], 'div', 'grand-total', $rollback);
                            if ($updated !== $block['content']) {
                                $block['content'] = $updated;
                                $changedJson = true;
                            }
                        }
                    }
                    unset($block);
                    if ($changedJson) {
                        $jsonStr = $this->encodeJsonPreservingStyle($json, $jsonStr);
                    }
                }
            }

            $cssBlock = <<<'CSS'
.mgmt-table {
  table-layout: fixed;
  margin-top: 0 !important;
  margin-bottom: 0 !important;
}
.mgmt-chunk-title {
  page-break-after: avoid;
  break-after: avoid;
  font-size: 12px;
  font-weight: 600;
  margin: 10px 0 4px;
}
CSS;
            $css = $this->upsertCssBlock((string) ($tpl->css ?? ''), self::CSS_MGMT_REV_START, self::CSS_MGMT_REV_END, $cssBlock, $rollback);

            $this->applyTemplateUpdate(
                $db,
                $tpl,
                ['content_html' => $html, 'content_json' => $jsonStr, 'css' => $css],
                $hasVersions,
                '2026_12_23_100000 ' . ($rollback ? 'rollback' : 'apply') . ' management revenue fixed layout & chunk title css'
            );
        }
    }

    private function patchAdditionalKeepTogetherTemplates($db, bool $hasVersions, bool $rollback): void
    {
        // tpl#46 CANCELLED_INVOICES_PAYMENTS_REFERENCE
        foreach ($db->table('templates')->where('report', 'CANCELLED_INVOICES_PAYMENTS_REFERENCE')->orderBy('id')->get() as $tpl) {
            $html = (string) ($tpl->content_html ?? '');
            $html = $this->toggleKeepTogetherOnTag($html, 'table', 'signature-grid', $rollback);
            $html = $this->toggleKeepTogetherOnTag($html, 'div', 'signature-grid', $rollback);
            $this->applyTemplateUpdate(
                $db,
                $tpl,
                ['content_html' => $html],
                $hasVersions,
                '2026_12_23_100000 ' . ($rollback ? 'rollback' : 'apply') . ' cancelled invoices signature keep-together'
            );
        }

        // tpl#51 RECEPTION_REVENUE_ARMY_REFERENCE
        $oldSig = '<div style="display: flex; justify-content: space-between; margin-top: 18px; page-break-inside: avoid">';
        $newSig = '<div style="display: flex; justify-content: space-between; margin-top: 18px; page-break-inside: avoid" data-pms-keep-together="1">';
        foreach ($db->table('templates')->where('report', 'RECEPTION_REVENUE_ARMY_REFERENCE')->orderBy('id')->get() as $tpl) {
            $html = (string) ($tpl->content_html ?? '');
            $html = $this->toggleKeepTogetherOnTag($html, 'table', 'reception-revenue-army-summary-table', $rollback);
            if ($rollback) {
                $html = str_replace($newSig, $oldSig, $html);
            } elseif (str_contains($html, $oldSig)) {
                $html = str_replace($oldSig, $newSig, $html);
            }
            $this->applyTemplateUpdate(
                $db,
                $tpl,
                ['content_html' => $html],
                $hasVersions,
                '2026_12_23_100000 ' . ($rollback ? 'rollback' : 'apply') . ' reception revenue army summary & signature keep-together'
            );
        }

        // tpl#53 REVENUE_ARMY_REFERENCE
        foreach ($db->table('templates')->where('report', 'REVENUE_ARMY_REFERENCE')->orderBy('id')->get() as $tpl) {
            $html = $this->toggleKeepTogetherOnTag((string) ($tpl->content_html ?? ''), 'div', 'signature-grid', $rollback);
            $this->applyTemplateUpdate(
                $db,
                $tpl,
                ['content_html' => $html],
                $hasVersions,
                '2026_12_23_100000 ' . ($rollback ? 'rollback' : 'apply') . ' revenue army signature keep-together'
            );
        }

        // tpl#58 DAILY_SUMMARY_REFERENCE
        foreach ($db->table('templates')->where('report', 'DAILY_SUMMARY_REFERENCE')->orderBy('id')->get() as $tpl) {
            $html = $this->toggleKeepTogetherOnTag((string) ($tpl->content_html ?? ''), 'div', 'signatures', $rollback);
            $this->applyTemplateUpdate(
                $db,
                $tpl,
                ['content_html' => $html],
                $hasVersions,
                '2026_12_23_100000 ' . ($rollback ? 'rollback' : 'apply') . ' daily summary signature keep-together'
            );
        }

        // tpl#59 COMPANY_OCCUPANCY_DETAIL_REFERENCE
        foreach ($db->table('templates')->where('report', 'COMPANY_OCCUPANCY_DETAIL_REFERENCE')->orderBy('id')->get() as $tpl) {
            $html = $this->toggleKeepTogetherOnTag((string) ($tpl->content_html ?? ''), 'div', 'report-signatures', $rollback);
            $this->applyTemplateUpdate(
                $db,
                $tpl,
                ['content_html' => $html],
                $hasVersions,
                '2026_12_23_100000 ' . ($rollback ? 'rollback' : 'apply') . ' company occupancy detail signature keep-together'
            );
        }

        // tpl#66 SERVICE_REVENUE_DETAIL_REFERENCE
        foreach ($db->table('templates')->where('report', 'SERVICE_REVENUE_DETAIL_REFERENCE')->orderBy('id')->get() as $tpl) {
            $html = $this->toggleKeepTogetherOnTag((string) ($tpl->content_html ?? ''), 'table', 'srd-outlets', $rollback);
            $cssBlock = <<<'CSS'
.srd-table {
  margin-top: 0 !important;
  margin-bottom: 0 !important;
}
.srd-subtitle {
  page-break-after: avoid;
  break-after: avoid;
}
CSS;
            $css = $this->upsertCssBlock((string) ($tpl->css ?? ''), self::CSS_SRD_START, self::CSS_SRD_END, $cssBlock, $rollback);
            $this->applyTemplateUpdate(
                $db,
                $tpl,
                ['content_html' => $html, 'css' => $css],
                $hasVersions,
                '2026_12_23_100000 ' . ($rollback ? 'rollback' : 'apply') . ' service revenue detail outlets keep-together & margin'
            );
        }

        // tpl#72 ACCOMMODATION_REPORT_DK13_REFERENCE
        foreach ($db->table('templates')->where('report', 'ACCOMMODATION_REPORT_DK13_REFERENCE')->orderBy('id')->get() as $tpl) {
            $html = $this->toggleKeepTogetherOnTag((string) ($tpl->content_html ?? ''), 'div', 'grand-total', $rollback);
            $this->applyTemplateUpdate(
                $db,
                $tpl,
                ['content_html' => $html],
                $hasVersions,
                '2026_12_23_100000 ' . ($rollback ? 'rollback' : 'apply') . ' dk13 grand total keep-together'
            );
        }
    }
};
