<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Ensures INHOUSE_GUESTS_STANDARD (#18) has synchronized, non-collapsed
 * content_html and content_json (including distinct-group nationality percent sum)
 * on databases that already ran 2026_12_31_100000 before later Designer saves.
 *
 * Non-destructive: skips when the template is missing or already has all required
 * summary bindings in both content_html and content_json.
 */
return new class extends Migration
{
    private const REPORT_CODE = 'INHOUSE_GUESTS_STANDARD';

    private const GROUP_SUM_BINDING = 'aggregate.rows.group_sum.NationalityName.NationalityPercent';

    public function up(): void
    {
        $db = DB::connection();
        if (! $db->getSchemaBuilder()->hasTable('templates')) {
            return;
        }

        $tpl = $db->table('templates')->where('report', self::REPORT_CODE)->first();
        if (! $tpl) {
            return;
        }

        $html = (string) ($tpl->content_html ?? '');
        $json = (string) ($tpl->content_json ?? '');

        $htmlHealthy = str_contains($html, 'group.sum.DayRoomCount')
            && str_contains($html, 'aggregate.rows.sum.DayRoomCount')
            && str_contains($html, self::GROUP_SUM_BINDING);
        $jsonHealthy = str_contains($json, 'group.sum.DayRoomCount')
            && str_contains($json, 'aggregate.rows.sum.DayRoomCount')
            && str_contains($json, self::GROUP_SUM_BINDING);

        if ($htmlHealthy && $jsonHealthy) {
            return;
        }

        $ref = require database_path('report_templates/inhouse_guests_reference.php');
        $blocks = (new \ReflectionMethod($ref, 'blocks'))->invoke($ref);
        $referenceHtml = (new \ReflectionMethod($ref, 'html'))->invoke($ref);
        $referenceCss = (new \ReflectionMethod($ref, 'css'))->invoke($ref);

        $db->table('templates')
            ->where('id', $tpl->id)
            ->update([
                'page_size' => 'A4',
                'page_orientation' => 'portrait',
                'margin_top' => 6,
                'margin_right' => 5,
                'margin_bottom' => 6,
                'margin_left' => 5,
                'content_json' => json_encode($blocks, JSON_UNESCAPED_UNICODE),
                'content_html' => $referenceHtml,
                'css' => $referenceCss,
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // Intentionally left empty to avoid overwriting user-edited templates.
    }
};
