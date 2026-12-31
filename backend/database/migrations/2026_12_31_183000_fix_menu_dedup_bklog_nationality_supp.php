<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fix bundle (2026-12-31):
 *  - R481: Deduplicate 6 duplicate reports in report_menu_nodes (location='management'),
 *          keeping specific category and removing the duplicate copy inside generic 'Quản lý'.
 *  - R644: Safely guard rpt_booking_log_by_time temp-table status_booking join patch;
 *          add optional level-0 StatusBooking group header (Create before Cancel, enabled by p_show_cancel)
 *          to BOOKING_LOG_BY_TIME_REFERENCE (#73) in both content_json and content_html,
 *          and promote BookingID header & bklog-group-total to level 1.
 *  - R654: Emit ReportDate/StayDateGroup in GUEST JSON_OBJECT of rpt_nationality_statistics_with_details;
 *          add ui_only checkbox p_group_by_night (default false) to NATIONALITY_STATISTICS;
 *          add optional level-0 ReportDate group header (enabled by group_guest_by_night) to
 *          NATIONALITY_STATISTICS_REFERENCE (#70) in both content_json and content_html.
 *  - R656: Allow booking-level is_day_use = 1 alongside booking_room-level is_day_use = 1 on both
 *          r656_brs and r656_bcbd branches of rpt_supplementary_services.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->deduplicateManagementMenuNodes();
        $this->patchBookingLogProcedureIfSupported();
        $this->patchBookingLogTemplate73();
        $this->patchNationalityProcedure();
        $this->patchNationalityParameterSchema();
        $this->patchNationalityTemplate70();
        $this->patchSupplementaryServicesProcedure();
    }

    public function down(): void
    {
        // Non-destructive: do not re-insert duplicate menu nodes or discard designer edits on rollback.
        if (! $this->isMysql()) {
            return;
        }

        $this->patchNationalityParameterSchema(true);
        $this->revertNationalityProcedure();
        $this->revertSupplementaryServicesProcedure();
    }

    private function isMysql(): bool
    {
        return in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);
    }

    /** R481: Keep specific category nodes in location='management' and delete duplicate rows in generic 'Quản lý'. */
    private function deduplicateManagementMenuNodes(): void
    {
        if (! Schema::hasTable('report_menu_nodes')) {
            return;
        }

        $duplicates = DB::table('report_menu_nodes')
            ->select('report_definition_id')
            ->where('location', 'management')
            ->where('type', 'report')
            ->whereNotNull('report_definition_id')
            ->groupBy('report_definition_id')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('report_definition_id');

        foreach ($duplicates as $reportId) {
            $rows = DB::table('report_menu_nodes as n')
                ->leftJoin('report_menu_nodes as p', 'p.id', '=', 'n.parent_id')
                ->select('n.id', 'n.parent_id', 'p.name as parent_name')
                ->where('n.location', 'management')
                ->where('n.type', 'report')
                ->where('n.report_definition_id', $reportId)
                ->orderBy('n.id')
                ->get();

            if ($rows->count() <= 1) {
                continue;
            }

            $specific = $rows->filter(
                fn ($row) => mb_strtolower(trim((string) ($row->parent_name ?? ''))) !== 'quản lý'
            );
            $keepId = $specific->isNotEmpty() ? (int) $specific->first()->id : (int) $rows->first()->id;

            $deleteIds = $rows
                ->filter(fn ($row) => (int) $row->id !== $keepId && (
                    mb_strtolower(trim((string) ($row->parent_name ?? ''))) === 'quản lý'
                    || $specific->isEmpty()
                ))
                ->pluck('id')
                ->all();

            if ($deleteIds !== []) {
                DB::table('report_menu_nodes')->whereIn('id', $deleteIds)->delete();
            }
        }
    }

    /** R644: Only patch tmp_bklog_rt / tmp_bklog_ort joins if status_booking actually exists on those temp tables. */
    private function patchBookingLogProcedureIfSupported(): void
    {
        if (! $this->isMysql()) {
            return;
        }

        $sql = $this->showCreateProcedure('rpt_booking_log_by_time');
        if ($sql === '') {
            return;
        }

        $rtHasStatus = (bool) preg_match('/CREATE\s+TEMPORARY\s+TABLE\s+tmp_bklog_rt\s*\(([^;]*?)\);/is', $sql, $rtMatch)
            && stripos($rtMatch[1], 'status_booking') !== false;
        $ortHasStatus = (bool) preg_match('/CREATE\s+TEMPORARY\s+TABLE\s+tmp_bklog_ort\s*\(([^;]*?)\);/is', $sql, $ortMatch)
            && stripos($ortMatch[1], 'status_booking') !== false;

        $pairs = [];
        if ($rtHasStatus && ! str_contains($sql, 'rt.status_booking = r.status_booking')) {
            $pairs[] = [
                'LEFT JOIN tmp_bklog_rt rt ON rt.booking_id = r.booking_id',
                'LEFT JOIN tmp_bklog_rt rt ON rt.booking_id = r.booking_id AND rt.status_booking = r.status_booking',
            ];
        }
        if ($ortHasStatus && ! str_contains($sql, 'ort.status_booking = r.status_booking')) {
            $pairs[] = [
                'LEFT JOIN tmp_bklog_ort ort ON ort.booking_id = r.booking_id',
                'LEFT JOIN tmp_bklog_ort ort ON ort.booking_id = r.booking_id AND ort.status_booking = r.status_booking',
            ];
        }

        if ($pairs !== []) {
            (new ReportProcedurePatch)->apply(['rpt_booking_log_by_time' => $pairs], false);
        }
    }

    /** R644: Sync BOOKING_LOG_BY_TIME_REFERENCE (#73) content_html, content_json, and css. */
    private function patchBookingLogTemplate73(): void
    {
        if (! Schema::hasTable('templates')) {
            return;
        }

        $tpl = DB::table('templates')
            ->where('report', 'BOOKING_LOG_BY_TIME_REFERENCE')
            ->first(['id', 'content_html', 'content_json', 'css']);
        if (! $tpl) {
            return;
        }

        $html = (string) ($tpl->content_html ?? '');
        if (str_contains($html, 'bklog-status-header')) {
            return;
        }

        // 1) Patch bklog_summary HTML (19 columns) -> grouped tbody with optional level-0 StatusBooking header
        $summaryHeaderRow = '<tr class="pms-group-header bklog-status-header" data-group-level="0" data-group-field="StatusBooking" data-group-sort="DESC" data-group-enabled-by="parameters.p_show_cancel"><td colspan="19" class="left">{{row.StatusBooking}}</td></tr>';
        $html = preg_replace(
            '/(<section[^>]*data-condition-id="bklog_summary"[^>]*>.*?<table[^>]*>.*?<\/thead>\s*)<tbody>(\s*<tr\s+class="pms-detail-row"\s+data-source="rows">)/is',
            '$1<tbody class="pms-grouped-rows" data-source="rows" data-group-configured="1" data-group-by="StatusBooking">'."\n      ".$summaryHeaderRow.'$2',
            $html,
            1
        ) ?? $html;

        // 2) Patch bklog_detail HTML (12 columns) -> prepend level-0 StatusBooking header & promote BookingID + subtotal to level 1
        $detailHeaderRow = '<tr class="pms-group-header bklog-status-header" data-group-level="0" data-group-field="StatusBooking" data-group-sort="DESC" data-group-enabled-by="parameters.p_show_cancel"><td colspan="12" class="left">{{row.StatusBooking}}</td></tr>';
        $html = preg_replace(
            '/(<tr\s+class="pms-group-header\s+bklog-group-header"[^>]*?)data-group-level="0"/i',
            $detailHeaderRow."\n      ".'$1data-group-level="1"',
            $html,
            1
        ) ?? $html;
        $html = preg_replace(
            '/(<tr\s+class="pms-group-custom-row\s+bklog-group-total"[^>]*?)data-group-level="0"/i',
            '$1data-group-level="1"',
            $html,
            1
        ) ?? $html;

        // 3) Sync content_json (header[4] bklog_summary_blk_2 & header[5] bklog_detail_blk_3)
        $encodedJson = (string) ($tpl->content_json ?? '');
        $json = json_decode($encodedJson, true);
        if (is_array($json)) {
            $statusGroupSummary = [
                'id' => 'bklog_summary_blk_2_grp_status',
                'field' => 'StatusBooking',
                'label' => '',
                'className' => 'bklog-status-header',
                'enabledBy' => 'parameters.p_show_cancel',
                'sort' => 'DESC',
                'headerCells' => [[
                    'id' => 'bklog_summary_blk_2_gstatus_c_1',
                    'type' => 'binding',
                    'content' => '',
                    'binding' => 'row.StatusBooking',
                    'aggregateField' => '',
                    'colspan' => 19,
                    'align' => '',
                    'format' => '',
                    'className' => 'left',
                ]],
            ];
            $statusGroupDetail = [
                'id' => 'bklog_detail_blk_3_grp_status',
                'field' => 'StatusBooking',
                'label' => '',
                'className' => 'bklog-status-header',
                'enabledBy' => 'parameters.p_show_cancel',
                'sort' => 'DESC',
                'headerCells' => [[
                    'id' => 'bklog_detail_blk_3_gstatus_c_1',
                    'type' => 'binding',
                    'content' => '',
                    'binding' => 'row.StatusBooking',
                    'aggregateField' => '',
                    'colspan' => 12,
                    'align' => '',
                    'format' => '',
                    'className' => 'left',
                ]],
            ];

            foreach (['header', 'detail'] as $section) {
                if (! isset($json[$section]) || ! is_array($json[$section])) {
                    continue;
                }
                foreach ($json[$section] as &$block) {
                    if (! is_array($block)) {
                        continue;
                    }
                    $blockId = (string) ($block['id'] ?? '');
                    if ($blockId === 'bklog_summary_blk_2') {
                        $groups = is_array($block['groups'] ?? null) ? $block['groups'] : [];
                        $hasStatus = collect($groups)->contains(fn ($g) => ($g['field'] ?? '') === 'StatusBooking');
                        if (! $hasStatus) {
                            array_unshift($groups, $statusGroupSummary);
                            $block['groups'] = $groups;
                        }
                    } elseif ($blockId === 'bklog_detail_blk_3') {
                        $groups = is_array($block['groups'] ?? null) ? $block['groups'] : [];
                        $hasStatus = collect($groups)->contains(fn ($g) => ($g['field'] ?? '') === 'StatusBooking');
                        if (! $hasStatus) {
                            foreach ($groups as &$g) {
                                if (($g['field'] ?? '') === 'BookingID') {
                                    $g['level'] = 1;
                                }
                            }
                            unset($g);
                            array_unshift($groups, $statusGroupDetail);
                            $block['groups'] = $groups;
                        }
                        if (isset($block['customRows']) && is_array($block['customRows'])) {
                            foreach ($block['customRows'] as &$cr) {
                                if (($cr['className'] ?? '') === 'bklog-group-total' || ($cr['id'] ?? '') === 'bklog_detail_blk_3_cr_0') {
                                    $cr['level'] = 1;
                                }
                            }
                            unset($cr);
                        }
                    }
                }
                unset($block);
            }

            $encoded = json_encode($json, JSON_UNESCAPED_UNICODE);
            if ($encoded !== false) {
                $encodedJson = $encoded;
            }
        }

        // 4) Append CSS rule
        $css = (string) ($tpl->css ?? '');
        if (! str_contains($css, '.bklog-status-header td')) {
            $css .= "\n.bklog-status-header td { background: #e2e8f0; font-weight: 700; text-align: left; padding: 5px 6px; }\n";
        }

        DB::table('templates')->where('id', $tpl->id)->update([
            'content_html' => $html,
            'content_json' => $encodedJson,
            'css' => $css,
            'updated_at' => now(),
        ]);
    }

    /** R654: Add ReportDate & StayDateGroup to GUEST JSON_OBJECT in rpt_nationality_statistics_with_details. */
    private function patchNationalityProcedure(): void
    {
        if (! $this->isMysql()) {
            return;
        }

        $sql = $this->showCreateProcedure('rpt_nationality_statistics_with_details');
        if ($sql === '' || str_contains($sql, "'ReportDate'")) {
            return;
        }

        (new ReportProcedurePatch)->apply([
            'rpt_nationality_statistics_with_details' => [[
                "'Visa', COALESCE(visa_no, '')",
                "'Visa', COALESCE(visa_no, ''), 'ReportDate', DATE_FORMAT(report_date, '%Y-%m-%d'), 'StayDateGroup', DATE_FORMAT(report_date, '%d/%m/%Y')",
            ]],
        ], false);
    }

    private function revertNationalityProcedure(): void
    {
        $sql = $this->showCreateProcedure('rpt_nationality_statistics_with_details');
        if ($sql === '' || ! str_contains($sql, "'ReportDate'")) {
            return;
        }

        (new ReportProcedurePatch)->apply([
            'rpt_nationality_statistics_with_details' => [[
                "'Visa', COALESCE(visa_no, ''), 'ReportDate', DATE_FORMAT(report_date, '%Y-%m-%d'), 'StayDateGroup', DATE_FORMAT(report_date, '%d/%m/%Y')",
                "'Visa', COALESCE(visa_no, '')",
            ]],
        ], false);
    }

    /** R654: Append optional ui_only checkbox p_group_by_night (default false) to NATIONALITY_STATISTICS. */
    private function patchNationalityParameterSchema(bool $rollback = false): void
    {
        if (! Schema::hasTable('report_definitions')) {
            return;
        }

        $row = DB::table('report_definitions')
            ->where('code', 'NATIONALITY_STATISTICS')
            ->first(['id', 'parameter_ui_schema']);
        if (! $row || ! $row->parameter_ui_schema) {
            return;
        }

        $schema = json_decode((string) $row->parameter_ui_schema, true);
        if (! is_array($schema)) {
            return;
        }

        $hasParam = collect($schema)->contains(fn ($f) => is_array($f) && ($f['name'] ?? '') === 'p_group_by_night');
        if ($rollback) {
            if (! $hasParam) {
                return;
            }
            $schema = array_values(array_filter(
                $schema,
                fn ($f) => ! is_array($f) || ($f['name'] ?? '') !== 'p_group_by_night'
            ));
        } else {
            if ($hasParam) {
                return;
            }
            $schema[] = [
                'name' => 'p_group_by_night',
                'label' => 'Nhóm chi tiết theo đêm',
                'control' => 'checkbox',
                'default' => false,
                'required' => false,
                'ui_only' => true,
            ];
        }

        DB::table('report_definitions')->where('id', $row->id)->update([
            'parameter_ui_schema' => json_encode($schema, JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);
    }

    /** R654: Add optional level-0 ReportDate group header to guest_details table in NATIONALITY_STATISTICS_REFERENCE (#70). */
    private function patchNationalityTemplate70(): void
    {
        if (! Schema::hasTable('templates')) {
            return;
        }

        $tpl = DB::table('templates')
            ->where('report', 'NATIONALITY_STATISTICS_REFERENCE')
            ->first(['id', 'content_html', 'content_json', 'css']);
        if (! $tpl) {
            return;
        }

        $html = (string) ($tpl->content_html ?? '');
        if (str_contains($html, 'nat-night-group-header')) {
            return;
        }

        $html = preg_replace_callback(
            '/<tbody>\s*(<tr\s+class="pms-detail-row"\s+data-source="guest_details">)(.*?)<\/tr>\s*<\/tbody>/is',
            static function (array $m): string {
                $rowInner = str_replace('{{item.', '{{row.', $m[2]);

                return '<tbody class="pms-grouped-rows" data-source="guest_details" data-group-configured="1" data-group-by="ReportDate">'
                    .'<tr class="pms-group-header nat-night-group-header" data-group-level="0" data-group-field="ReportDate" data-group-sort="ASC" data-group-enabled-by="group_guest_by_night">'
                    .'<td colspan="13" class="left">Đêm lưu trú: {{row.StayDateGroup}}</td></tr>'
                    .'<tr class="pms-detail-row">'.$rowInner.'</tr></tbody>';
            },
            $html,
            1
        ) ?? $html;

        $encodedJson = (string) ($tpl->content_json ?? '');
        $json = json_decode($encodedJson, true);
        if (is_array($json) && isset($json['detail']) && is_array($json['detail'])) {
            foreach ($json['detail'] as &$block) {
                if (! is_array($block) || ($block['dataSource'] ?? '') !== 'guest_details') {
                    continue;
                }
                $groups = is_array($block['groups'] ?? null) ? $block['groups'] : [];
                $hasGroup = collect($groups)->contains(fn ($g) => ($g['field'] ?? '') === 'ReportDate');
                if (! $hasGroup) {
                    $groups[] = [
                        'id' => 'nat_stat_guest_night_group',
                        'field' => 'ReportDate',
                        'label' => 'Đêm lưu trú',
                        'className' => 'nat-night-group-header',
                        'enabledBy' => 'group_guest_by_night',
                        'sort' => 'ASC',
                        'headerCells' => [[
                            'id' => 'nat_stat_guest_night_group_cell',
                            'type' => 'text',
                            'content' => 'Đêm lưu trú: {{row.StayDateGroup}}',
                            'colspan' => 13,
                            'className' => 'left',
                        ]],
                    ];
                    $block['groups'] = $groups;
                }
                if (isset($block['columns']) && is_array($block['columns'])) {
                    foreach ($block['columns'] as &$col) {
                        if (is_array($col) && isset($col['value']) && str_starts_with((string) $col['value'], 'item.')) {
                            $col['value'] = 'row.'.substr((string) $col['value'], 5);
                        }
                    }
                    unset($col);
                }
            }
            unset($block);

            $encoded = json_encode($json, JSON_UNESCAPED_UNICODE);
            if ($encoded !== false) {
                $encodedJson = $encoded;
            }
        }

        $css = (string) ($tpl->css ?? '');
        if (! str_contains($css, '.nat-night-group-header td')) {
            $css .= "\n.nationality-table tr.nat-night-group-header td { background: #e2e8f0; font-weight: 700; text-align: left; padding: 5px 6px; }\n";
        }

        DB::table('templates')->where('id', $tpl->id)->update([
            'content_html' => $html,
            'content_json' => $encodedJson,
            'css' => $css,
            'updated_at' => now(),
        ]);
    }

    /** R656: Include booking-level is_day_use = 1 on both r656_brs and r656_bcbd branches of rpt_supplementary_services. */
    private function patchSupplementaryServicesProcedure(): void
    {
        if (! $this->isMysql()) {
            return;
        }

        $sql = $this->showCreateProcedure('rpt_supplementary_services');
        if ($sql === '' || str_contains($sql, 'OR COALESCE(b.is_day_use, 0) = 1')) {
            return;
        }

        $oldExpr = 'AND COALESCE(br.is_day_use, 0) = 1';
        $newExpr = 'AND (COALESCE(br.is_day_use, 0) = 1 OR COALESCE(b.is_day_use, 0) = 1)';
        if (substr_count($sql, $oldExpr) < 1) {
            return;
        }

        $updated = str_replace($oldExpr, $newExpr, $sql);
        $updated = preg_replace('/^CREATE\s+DEFINER=`[^`]+`@`[^`]+`\s+PROCEDURE\s+/i', 'CREATE PROCEDURE ', $updated) ?? $updated;
        DB::unprepared('DROP PROCEDURE IF EXISTS `rpt_supplementary_services`');
        DB::unprepared($updated);
    }

    private function revertSupplementaryServicesProcedure(): void
    {
        $sql = $this->showCreateProcedure('rpt_supplementary_services');
        if ($sql === '' || ! str_contains($sql, 'OR COALESCE(b.is_day_use, 0) = 1')) {
            return;
        }

        $oldExpr = 'AND (COALESCE(br.is_day_use, 0) = 1 OR COALESCE(b.is_day_use, 0) = 1)';
        $newExpr = 'AND COALESCE(br.is_day_use, 0) = 1';
        $updated = str_replace($oldExpr, $newExpr, $sql);
        $updated = preg_replace('/^CREATE\s+DEFINER=`[^`]+`@`[^`]+`\s+PROCEDURE\s+/i', 'CREATE PROCEDURE ', $updated) ?? $updated;
        DB::unprepared('DROP PROCEDURE IF EXISTS `rpt_supplementary_services`');
        DB::unprepared($updated);
    }

    private function showCreateProcedure(string $procedure): string
    {
        $exists = DB::selectOne(
            "SELECT COUNT(*) AS c FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE() AND ROUTINE_TYPE = 'PROCEDURE' AND ROUTINE_NAME = ?",
            [$procedure]
        );
        if ((int) ($exists->c ?? 0) === 0) {
            return '';
        }

        $row = DB::selectOne('SHOW CREATE PROCEDURE `'.$procedure.'`');

        return (string) ($row->{'Create Procedure'} ?? '');
    }
};
