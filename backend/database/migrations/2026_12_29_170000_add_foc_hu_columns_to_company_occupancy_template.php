<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Add missing FOC (FocRoomNights) and HU (HuRoomNights) columns to
 * Template #60 (COMPANY_OCCUPANCY_REFERENCE, report #57) when p_show_detail is enabled.
 *
 * Scope: strictly templates table (report = 'COMPANY_OCCUPANCY_REFERENCE').
 * No changes to stored procedures, report_definitions, or shared frontend files.
 */
return new class extends Migration
{
    private const REPORT_KEY = 'COMPANY_OCCUPANCY_REFERENCE';

    public function up(): void
    {
        $templates = DB::table('templates')
            ->where('report', self::REPORT_KEY)
            ->get(['id', 'content_html', 'content_json']);

        foreach ($templates as $tpl) {
            $html = $this->addColumnsToHtml((string) ($tpl->content_html ?? ''));
            $json = $this->addColumnsToJson((string) ($tpl->content_json ?? ''));

            DB::table('templates')
                ->where('id', $tpl->id)
                ->update([
                    'content_html' => $html,
                    'content_json' => $json,
                    'updated_at' => now(),
                ]);
        }
    }

    public function down(): void
    {
        $templates = DB::table('templates')
            ->where('report', self::REPORT_KEY)
            ->get(['id', 'content_html', 'content_json']);

        foreach ($templates as $tpl) {
            $html = $this->removeColumnsFromHtml((string) ($tpl->content_html ?? ''));
            $json = $this->removeColumnsFromJson((string) ($tpl->content_json ?? ''));

            DB::table('templates')
                ->where('id', $tpl->id)
                ->update([
                    'content_html' => $html,
                    'content_json' => $json,
                    'updated_at' => now(),
                ]);
        }
    }

    private function addColumnsToHtml(string $html): string
    {
        if ($html === '' || str_contains($html, 'company_occupancy_14')) {
            return $html;
        }

        $replacements = [
            // colgroup
            '<col data-pms-column-id="company_occupancy_13" data-visible-by="parameters.p_show_detail" data-visible-when="truthy" style="width:6%"></colgroup>'
                => '<col data-pms-column-id="company_occupancy_13" data-visible-by="parameters.p_show_detail" data-visible-when="truthy" style="width:6%"><col data-pms-column-id="company_occupancy_14" data-visible-by="parameters.p_show_detail" data-visible-when="truthy" style="width:4%"><col data-pms-column-id="company_occupancy_15" data-visible-by="parameters.p_show_detail" data-visible-when="truthy" style="width:4%"></colgroup>',
            // thead titles
            '<th data-pms-column-id="company_occupancy_13" data-visible-by="parameters.p_show_detail" data-visible-when="truthy">Giá Thêm Giường</th></tr>'
                => '<th data-pms-column-id="company_occupancy_13" data-visible-by="parameters.p_show_detail" data-visible-when="truthy">Giá Thêm Giường</th><th data-pms-column-id="company_occupancy_14" data-visible-by="parameters.p_show_detail" data-visible-when="truthy">FOC</th><th data-pms-column-id="company_occupancy_15" data-visible-by="parameters.p_show_detail" data-visible-when="truthy">HU</th></tr>',
            // thead index row
            '<th data-pms-column-id="company_occupancy_13" data-visible-by="parameters.p_show_detail" data-visible-when="truthy">14</th></tr>'
                => '<th data-pms-column-id="company_occupancy_13" data-visible-by="parameters.p_show_detail" data-visible-when="truthy">14</th><th data-pms-column-id="company_occupancy_14" data-visible-by="parameters.p_show_detail" data-visible-when="truthy">15</th><th data-pms-column-id="company_occupancy_15" data-visible-by="parameters.p_show_detail" data-visible-when="truthy">16</th></tr>',
            // group header colspan
            '<td data-pms-auto-colspan="1" colspan="14" class="group-header-cell">'
                => '<td data-pms-auto-colspan="1" colspan="16" class="group-header-cell">',
            // detail row
            '<td data-pms-column-id="company_occupancy_13" data-visible-by="parameters.p_show_detail" data-visible-when="truthy" class="right" data-pms-value-type="number">{{row.ExtraBedRevenue|number}}</td></tr>'
                => '<td data-pms-column-id="company_occupancy_13" data-visible-by="parameters.p_show_detail" data-visible-when="truthy" class="right" data-pms-value-type="number">{{row.ExtraBedRevenue|number}}</td><td data-pms-column-id="company_occupancy_14" data-visible-by="parameters.p_show_detail" data-visible-when="truthy" class="right" data-pms-value-type="number">{{row.FocRoomNights|number}}</td><td data-pms-column-id="company_occupancy_15" data-visible-by="parameters.p_show_detail" data-visible-when="truthy" class="right" data-pms-value-type="number">{{row.HuRoomNights|number}}</td></tr>',
            // group total row
            '<td data-pms-column-id="company_occupancy_13" data-visible-by="parameters.p_show_detail" data-visible-when="truthy" colspan="1" class="right" data-pms-value-type="number">{{group.sum.ExtraBedRevenue|number}}</td></tr>'
                => '<td data-pms-column-id="company_occupancy_13" data-visible-by="parameters.p_show_detail" data-visible-when="truthy" colspan="1" class="right" data-pms-value-type="number">{{group.sum.ExtraBedRevenue|number}}</td><td data-pms-column-id="company_occupancy_14" data-visible-by="parameters.p_show_detail" data-visible-when="truthy" colspan="1" class="right" data-pms-value-type="number">{{group.sum.FocRoomNights|number}}</td><td data-pms-column-id="company_occupancy_15" data-visible-by="parameters.p_show_detail" data-visible-when="truthy" colspan="1" class="right" data-pms-value-type="number">{{group.sum.HuRoomNights|number}}</td></tr>',
            // table footer total row
            '<td data-pms-column-id="company_occupancy_13" data-visible-by="parameters.p_show_detail" data-visible-when="truthy" colspan="1" class="right" data-pms-value-type="number">{{aggregate.rows.sum.ExtraBedRevenue|number}}</td></tr>'
                => '<td data-pms-column-id="company_occupancy_13" data-visible-by="parameters.p_show_detail" data-visible-when="truthy" colspan="1" class="right" data-pms-value-type="number">{{aggregate.rows.sum.ExtraBedRevenue|number}}</td><td data-pms-column-id="company_occupancy_14" data-visible-by="parameters.p_show_detail" data-visible-when="truthy" colspan="1" class="right" data-pms-value-type="number">{{aggregate.rows.sum.FocRoomNights|number}}</td><td data-pms-column-id="company_occupancy_15" data-visible-by="parameters.p_show_detail" data-visible-when="truthy" colspan="1" class="right" data-pms-value-type="number">{{aggregate.rows.sum.HuRoomNights|number}}</td></tr>',
        ];

        return str_replace(array_keys($replacements), array_values($replacements), $html);
    }

    private function removeColumnsFromHtml(string $html): string
    {
        if ($html === '' || ! str_contains($html, 'company_occupancy_14')) {
            return $html;
        }

        $replacements = [
            '<col data-pms-column-id="company_occupancy_13" data-visible-by="parameters.p_show_detail" data-visible-when="truthy" style="width:6%"><col data-pms-column-id="company_occupancy_14" data-visible-by="parameters.p_show_detail" data-visible-when="truthy" style="width:4%"><col data-pms-column-id="company_occupancy_15" data-visible-by="parameters.p_show_detail" data-visible-when="truthy" style="width:4%"></colgroup>'
                => '<col data-pms-column-id="company_occupancy_13" data-visible-by="parameters.p_show_detail" data-visible-when="truthy" style="width:6%"></colgroup>',
            '<th data-pms-column-id="company_occupancy_13" data-visible-by="parameters.p_show_detail" data-visible-when="truthy">Giá Thêm Giường</th><th data-pms-column-id="company_occupancy_14" data-visible-by="parameters.p_show_detail" data-visible-when="truthy">FOC</th><th data-pms-column-id="company_occupancy_15" data-visible-by="parameters.p_show_detail" data-visible-when="truthy">HU</th></tr>'
                => '<th data-pms-column-id="company_occupancy_13" data-visible-by="parameters.p_show_detail" data-visible-when="truthy">Giá Thêm Giường</th></tr>',
            '<th data-pms-column-id="company_occupancy_13" data-visible-by="parameters.p_show_detail" data-visible-when="truthy">14</th><th data-pms-column-id="company_occupancy_14" data-visible-by="parameters.p_show_detail" data-visible-when="truthy">15</th><th data-pms-column-id="company_occupancy_15" data-visible-by="parameters.p_show_detail" data-visible-when="truthy">16</th></tr>'
                => '<th data-pms-column-id="company_occupancy_13" data-visible-by="parameters.p_show_detail" data-visible-when="truthy">14</th></tr>',
            '<td data-pms-auto-colspan="1" colspan="16" class="group-header-cell">'
                => '<td data-pms-auto-colspan="1" colspan="14" class="group-header-cell">',
            '<td data-pms-column-id="company_occupancy_13" data-visible-by="parameters.p_show_detail" data-visible-when="truthy" class="right" data-pms-value-type="number">{{row.ExtraBedRevenue|number}}</td><td data-pms-column-id="company_occupancy_14" data-visible-by="parameters.p_show_detail" data-visible-when="truthy" class="right" data-pms-value-type="number">{{row.FocRoomNights|number}}</td><td data-pms-column-id="company_occupancy_15" data-visible-by="parameters.p_show_detail" data-visible-when="truthy" class="right" data-pms-value-type="number">{{row.HuRoomNights|number}}</td></tr>'
                => '<td data-pms-column-id="company_occupancy_13" data-visible-by="parameters.p_show_detail" data-visible-when="truthy" class="right" data-pms-value-type="number">{{row.ExtraBedRevenue|number}}</td></tr>',
            '<td data-pms-column-id="company_occupancy_13" data-visible-by="parameters.p_show_detail" data-visible-when="truthy" colspan="1" class="right" data-pms-value-type="number">{{group.sum.ExtraBedRevenue|number}}</td><td data-pms-column-id="company_occupancy_14" data-visible-by="parameters.p_show_detail" data-visible-when="truthy" colspan="1" class="right" data-pms-value-type="number">{{group.sum.FocRoomNights|number}}</td><td data-pms-column-id="company_occupancy_15" data-visible-by="parameters.p_show_detail" data-visible-when="truthy" colspan="1" class="right" data-pms-value-type="number">{{group.sum.HuRoomNights|number}}</td></tr>'
                => '<td data-pms-column-id="company_occupancy_13" data-visible-by="parameters.p_show_detail" data-visible-when="truthy" colspan="1" class="right" data-pms-value-type="number">{{group.sum.ExtraBedRevenue|number}}</td></tr>',
            '<td data-pms-column-id="company_occupancy_13" data-visible-by="parameters.p_show_detail" data-visible-when="truthy" colspan="1" class="right" data-pms-value-type="number">{{aggregate.rows.sum.ExtraBedRevenue|number}}</td><td data-pms-column-id="company_occupancy_14" data-visible-by="parameters.p_show_detail" data-visible-when="truthy" colspan="1" class="right" data-pms-value-type="number">{{aggregate.rows.sum.FocRoomNights|number}}</td><td data-pms-column-id="company_occupancy_15" data-visible-by="parameters.p_show_detail" data-visible-when="truthy" colspan="1" class="right" data-pms-value-type="number">{{aggregate.rows.sum.HuRoomNights|number}}</td></tr>'
                => '<td data-pms-column-id="company_occupancy_13" data-visible-by="parameters.p_show_detail" data-visible-when="truthy" colspan="1" class="right" data-pms-value-type="number">{{aggregate.rows.sum.ExtraBedRevenue|number}}</td></tr>',
        ];

        return str_replace(array_keys($replacements), array_values($replacements), $html);
    }

    private function addColumnsToJson(string $rawJson): string
    {
        if ($rawJson === '') {
            return $rawJson;
        }

        $doc = json_decode($rawJson, true);
        if (! is_array($doc) || ! isset($doc['detail'][0]) || ! is_array($doc['detail'][0])) {
            return $rawJson;
        }

        $table = &$doc['detail'][0];
        $existingIds = array_column($table['columns'] ?? [], 'id');
        if (in_array('company_occupancy_14', $existingIds, true)) {
            return $rawJson;
        }

        $headerStyle = [
            'backgroundColor' => '#d9deea',
            'border' => '1px solid #aeb5c0',
            'textAlign' => 'center',
            'fontWeight' => 'bold',
            'color' => '#000000',
        ];
        $cellStyle = [
            'border' => '1px solid #aeb5c0',
            'textAlign' => 'right',
            'padding' => '3px 2px',
        ];

        $table['topHeader'][] = ['id' => 'company_occupancy_index_14', 'columnId' => 'company_occupancy_14', 'content' => '15', 'align' => 'center'];
        $table['topHeader'][] = ['id' => 'company_occupancy_index_15', 'columnId' => 'company_occupancy_15', 'content' => '16', 'align' => 'center'];

        $table['columns'][] = [
            'id' => 'company_occupancy_14',
            'field' => 'FocRoomNights',
            'header' => 'FOC',
            'value' => 'row.FocRoomNights',
            'width' => '4%',
            'align' => 'right',
            'format' => 'number',
            'visibleWhen' => 'parameters.p_show_detail',
            'visibleWhenMode' => 'truthy',
            'headerStyle' => $headerStyle,
            'cellStyle' => $cellStyle,
        ];
        $table['columns'][] = [
            'id' => 'company_occupancy_15',
            'field' => 'HuRoomNights',
            'header' => 'HU',
            'value' => 'row.HuRoomNights',
            'width' => '4%',
            'align' => 'right',
            'format' => 'number',
            'visibleWhen' => 'parameters.p_show_detail',
            'visibleWhenMode' => 'truthy',
            'headerStyle' => $headerStyle,
            'cellStyle' => $cellStyle,
        ];

        if (isset($table['groups'][0]['headerCells'][0]['colspan'])) {
            $table['groups'][0]['headerCells'][0]['colspan'] = 16;
        }

        foreach ($table['customRows'] as &$cr) {
            if (($cr['id'] ?? '') === 'company_occupancy_total') {
                $cr['cells'][] = ['id' => 'tf_15', 'type' => 'binding', 'binding' => 'aggregate.rows.sum.FocRoomNights', 'format' => 'number', 'align' => 'right', 'fontWeight' => 'bold', 'columnId' => 'company_occupancy_14'];
                $cr['cells'][] = ['id' => 'tf_16', 'type' => 'binding', 'binding' => 'aggregate.rows.sum.HuRoomNights', 'format' => 'number', 'align' => 'right', 'fontWeight' => 'bold', 'columnId' => 'company_occupancy_15'];
            } elseif (($cr['id'] ?? '') === 'company_occupancy_group_total') {
                $cr['cells'][] = ['id' => 'gt_14', 'type' => 'binding', 'binding' => 'group.sum.FocRoomNights', 'format' => 'number', 'align' => 'right', 'fontWeight' => 'bold', 'columnId' => 'company_occupancy_14'];
                $cr['cells'][] = ['id' => 'gt_15', 'type' => 'binding', 'binding' => 'group.sum.HuRoomNights', 'format' => 'number', 'align' => 'right', 'fontWeight' => 'bold', 'columnId' => 'company_occupancy_15'];
            }
        }
        unset($cr);

        return (string) json_encode($doc, JSON_UNESCAPED_UNICODE);
    }

    private function removeColumnsFromJson(string $rawJson): string
    {
        if ($rawJson === '') {
            return $rawJson;
        }

        $doc = json_decode($rawJson, true);
        if (! is_array($doc) || ! isset($doc['detail'][0]) || ! is_array($doc['detail'][0])) {
            return $rawJson;
        }

        $dropColIds = ['company_occupancy_14', 'company_occupancy_15'];
        $table = &$doc['detail'][0];

        $table['topHeader'] = array_values(array_filter(
            $table['topHeader'] ?? [],
            static fn (array $cell): bool => ! in_array($cell['columnId'] ?? '', $dropColIds, true)
        ));
        $table['columns'] = array_values(array_filter(
            $table['columns'] ?? [],
            static fn (array $col): bool => ! in_array($col['id'] ?? '', $dropColIds, true)
        ));

        if (isset($table['groups'][0]['headerCells'][0]['colspan'])) {
            $table['groups'][0]['headerCells'][0]['colspan'] = 14;
        }

        foreach ($table['customRows'] as &$cr) {
            if (in_array($cr['id'] ?? '', ['company_occupancy_total', 'company_occupancy_group_total'], true)) {
                $cr['cells'] = array_values(array_filter(
                    $cr['cells'] ?? [],
                    static fn (array $cell): bool => ! in_array($cell['columnId'] ?? '', $dropColIds, true)
                ));
            }
        }
        unset($cr);

        return (string) json_encode($doc, JSON_UNESCAPED_UNICODE);
    }
};
