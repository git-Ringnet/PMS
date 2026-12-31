<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Fix verified report template & metadata defects:
 *  - tpl #53 (REVENUE_ARMY_REFERENCE): restore `data-group-configured="1"` stripped by
 *    2026_12_29_190000:288 (which caused TemplateRendererService to emit empty <tbody></tbody>).
 *  - tpl #43 (PAID_COMPANY_DEBTS_REFERENCE): force `text-align: center;` on all <th> cells
 *    per FE Design System (missed by 2026_12_29_190000:291).
 *  - tpl #95, #96, #97: populate missing `report_data_source_id` (60, 71, 72) matching
 *    their `report_definition_template` pivot links.
 */
return new class extends Migration
{
    private const SOURCE_LINKS = [
        95 => 60,
        96 => 71,
        97 => 72,
    ];

    public function up(): void
    {
        $db = DB::connection();
        if (! $db->getSchemaBuilder()->hasTable('templates')) {
            return;
        }

        $db->transaction(function () use ($db): void {
            // 1. Restore data-group-configured="1" on tpl #53 (idempotent)
            $t53 = $db->table('templates')->where('id', 53)->lockForUpdate()->first();
            if ($t53 && str_contains((string) $t53->content_html, '<tbody class="pms-grouped-rows" data-source="rows">')) {
                $db->table('templates')->where('id', 53)->update([
                    'content_html' => str_replace(
                        '<tbody class="pms-grouped-rows" data-source="rows">',
                        '<tbody class="pms-grouped-rows" data-source="rows" data-group-configured="1">',
                        (string) $t53->content_html
                    ),
                    'updated_at' => now(),
                ]);
            }

            // 2. Center-align all <th> cells on tpl #43 (matching 2026_12_29_190000 convention)
            $t43 = $db->table('templates')->where('id', 43)->lockForUpdate()->first();
            if ($t43) {
                $html43 = (string) $t43->content_html;
                $updated43 = preg_replace_callback(
                    '/<th\b([^>]*)>/i',
                    static function (array $m): string {
                        $attrs = $m[1];
                        if (preg_match('/style="([^"]*)"/i', $attrs, $sm)) {
                            $style = $sm[1];
                            $newStyle = preg_replace('/text-align\s*:\s*(?:left|right)/i', 'text-align: center', $style) ?? $style;
                            if ($newStyle === $style) {
                                return $m[0];
                            }

                            return '<th'.str_replace($sm[0], 'style="'.$newStyle.'"', $attrs).'>';
                        }

                        return $m[0];
                    },
                    $html43
                ) ?? $html43;
                if ($updated43 !== $html43) {
                    $db->table('templates')->where('id', 43)->update([
                        'content_html' => $updated43,
                        'updated_at' => now(),
                    ]);
                }
            }

            // 3. Populate missing report_data_source_id on tpl #95/#96/#97
            foreach (self::SOURCE_LINKS as $tplId => $dsId) {
                $exists = $db->table('report_data_sources')->where('id', $dsId)->exists();
                if ($exists) {
                    $db->table('templates')
                        ->where('id', $tplId)
                        ->whereNull('report_data_source_id')
                        ->update(['report_data_source_id' => $dsId, 'updated_at' => now()]);
                }
            }
        });
    }

    public function down(): void
    {
        $db = DB::connection();
        if (! $db->getSchemaBuilder()->hasTable('templates')) {
            return;
        }

        $db->transaction(function () use ($db): void {
            $t53 = $db->table('templates')->where('id', 53)->lockForUpdate()->first();
            if ($t53 && str_contains((string) $t53->content_html, '<tbody class="pms-grouped-rows" data-source="rows" data-group-configured="1">')) {
                $db->table('templates')->where('id', 53)->update([
                    'content_html' => str_replace(
                        '<tbody class="pms-grouped-rows" data-source="rows" data-group-configured="1">',
                        '<tbody class="pms-grouped-rows" data-source="rows">',
                        (string) $t53->content_html
                    ),
                    'updated_at' => now(),
                ]);
            }

            foreach (self::SOURCE_LINKS as $tplId => $dsId) {
                $db->table('templates')
                    ->where('id', $tplId)
                    ->where('report_data_source_id', $dsId)
                    ->update(['report_data_source_id' => null, 'updated_at' => now()]);
            }
        });
    }
};
