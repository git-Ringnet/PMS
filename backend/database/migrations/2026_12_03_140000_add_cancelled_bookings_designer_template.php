<?php

use Illuminate\Database\Connection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    private const REPORT = 'CANCELLED_BOOKINGS';

    private const STANDARD = 'CANCELLED_BOOKINGS_STANDARD';

    private const DESIGNER = 'CANCELLED_BOOKINGS_DESIGNER_V2';

    // The stock reference and the standard template verified on HKT1–HKT4.
    private const STANDARD_FINGERPRINTS = [
        '088d60775ecba1f0511279d9ff0cedc698dbb237b1ca9b89ea9efd93547f910a',
        '9ca7a684cf463129967fce5dcd598d72648ba7c307aaa7aab8c1e2e7ed8377a5',
    ];

    public function up(): void
    {
        $db = DB::connection();
        $db->transaction(function () use ($db): void {
            $report = $this->lockReport($db);
            if (! $report || ! $report->report_data_source_id) {
                return;
            }

            $defaults = $this->linkedTemplates($db, $report)->where('p.is_default', true)->get();
            $standard = $defaults->first();
            if ($defaults->count() !== 1
                || $standard->report !== self::STANDARD
                || (int) $standard->report_data_source_id !== (int) $report->report_data_source_id
                || ! in_array($this->fingerprint($standard), self::STANDARD_FINGERPRINTS, true)) {
                Log::info('Cancelled bookings Designer upgrade skipped for a non-standard default.', [
                    'database' => $db->getDatabaseName(),
                ]);

                return;
            }

            $asset = database_path('report_templates/cancelled_bookings_designer_v2');
            $blocks = file_get_contents($asset.'.json');
            $html = file_get_contents($asset.'.html');
            if ($blocks === false || $html === false) {
                throw new RuntimeException('The Cancelled Bookings Designer template is incomplete.');
            }
            $blocks = json_encode(json_decode($blocks, true, 512, JSON_THROW_ON_ERROR), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $now = now();

            $existing = $db->table('templates')->where('report', self::DESIGNER)->first();
            if ($existing) {
                $linked = $this->linkedTemplates($db, $report)->where('t.id', $existing->id)->exists();
                if (! $linked
                    || (int) $existing->report_data_source_id !== (int) $report->report_data_source_id
                    || $existing->content_json !== $blocks
                    || $existing->content_html !== $html
                    || $existing->css !== $standard->css) {
                    return;
                }
                $templateId = $existing->id;
            } else {
                $templateId = $db->table('templates')->insertGetId([
                    'report' => self::DESIGNER,
                    'name' => 'Báo cáo hủy đăng ký - Mẫu Designer',
                    'group' => $standard->group,
                    'report_data_source_id' => $report->report_data_source_id,
                    'parameter_defaults' => $standard->parameter_defaults,
                    'page_size' => $standard->page_size,
                    'page_orientation' => $standard->page_orientation,
                    'margin_top' => $standard->margin_top,
                    'margin_bottom' => $standard->margin_bottom,
                    'margin_left' => $standard->margin_left,
                    'margin_right' => $standard->margin_right,
                    'content_json' => $blocks,
                    'content_html' => $html,
                    'css' => $standard->css,
                    'is_default' => false,
                    'version' => '2.0',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $db->table('report_definition_template')->insert([
                    'report_definition_id' => $report->id,
                    'template_id' => $templateId,
                    'is_default' => false,
                    'sort_order' => $standard->linked_sort_order,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $this->switchDefault($db, $report->id, $standard->id, $templateId);
        });
    }

    public function down(): void
    {
        $db = DB::connection();
        $db->transaction(function () use ($db): void {
            $report = $this->lockReport($db);
            if (! $report) {
                return;
            }

            $linked = $this->linkedTemplates($db, $report)
                ->whereIn('t.report', [self::STANDARD, self::DESIGNER])
                ->get()
                ->keyBy('report');

            $designer = $linked->get(self::DESIGNER);
            $standard = $linked->get(self::STANDARD);
            if ($designer && $standard && $designer->linked_default
                && (int) $standard->report_data_source_id === (int) $report->report_data_source_id
                && $this->linkedTemplates($db, $report)->where('p.is_default', true)->get()->count() === 1) {
                // Keep both versions, including later Designer edits, available for selection.
                $this->switchDefault($db, $report->id, $designer->id, $standard->id);
            }
        });
    }

    private function lockReport(Connection $db): ?object
    {
        return $db->table('report_definitions')->where('code', self::REPORT)->lockForUpdate()->first();
    }

    private function linkedTemplates(Connection $db, object $report): \Illuminate\Database\Query\Builder
    {
        return $db->table('report_definition_template as p')
            ->join('templates as t', 't.id', '=', 'p.template_id')
            ->where('p.report_definition_id', $report->id)
            ->select('t.*', 'p.is_default as linked_default', 'p.sort_order as linked_sort_order')
            ->lockForUpdate();
    }

    private function switchDefault(Connection $db, int $reportId, int $previousId, int $nextId): void
    {
        $now = now();
        $db->table('report_definition_template')
            ->where('report_definition_id', $reportId)
            ->where('template_id', $previousId)
            ->update(['is_default' => false, 'updated_at' => $now]);
        $db->table('report_definition_template')
            ->where('report_definition_id', $reportId)
            ->where('template_id', $nextId)
            ->update(['is_default' => true, 'updated_at' => $now]);
    }

    private function fingerprint(object $template): string
    {
        $parts = [$template->content_json, $template->content_html, $template->css];
        $hashes = array_map(
            static fn ($part) => hash('sha256', str_replace("\r\n", "\n", (string) $part)),
            $parts
        );

        return hash('sha256', implode('', $hashes));
    }
};
