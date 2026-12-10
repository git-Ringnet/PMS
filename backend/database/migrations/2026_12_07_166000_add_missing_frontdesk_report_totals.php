<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const TEMPLATES = [
        'COMPLIMENTARY_ROOMS_STANDARD',
        'DUE_OUT_ROOMS_STANDARD',
        'EARLY_CHECKOUT_ROOMS_STANDARD',
        'ROOM_STATUS_HISTORY_STANDARD',
        'EXPECTED_BREAKFAST_DETAIL',
    ];

    private const BLOCK = [
        'id' => 'frontdesk_report_row_total',
        'type' => 'text',
        'content' => '<div style="text-align:right;font-size:12px;font-weight:600">Tổng số dòng: {{summary.row_count}}</div>',
    ];

    public function up(): void
    {
        $this->updateTotals(false);
    }

    public function down(): void
    {
        $this->updateTotals(true);
    }

    private function updateTotals(bool $rollback): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql') {
            return;
        }

        $db->transaction(function () use ($db, $rollback): void {
            $templates = $db->table('templates')->whereIn('report', self::TEMPLATES)
                ->lockForUpdate()->get(['id', 'content_json', 'content_html']);
            foreach ($templates as $template) {
                if (! $template->content_json || ! $template->content_html) {
                    continue;
                }
                $design = json_decode($template->content_json, true, flags: JSON_THROW_ON_ERROR);
                $html = $template->content_html;
                if (array_key_exists('footer', $design) && ! is_array($design['footer'])) {
                    continue;
                }
                $footer = $design['footer'] ?? [];
                $block = self::BLOCK;
                $footerCreated = ! array_key_exists('footer', $design)
                    || in_array($block['id'].'_new_footer', array_column($footer, 'id'), true);
                if ($footerCreated) {
                    $block['id'] .= '_new_footer';
                }
                $compiled = '<div id="'.$block['id'].'">'.$block['content'].'</div>';
                if ($rollback) {
                    $index = array_search($block, $footer);
                    if ($index === false || substr_count($html, $compiled) !== 1) {
                        continue;
                    }
                    array_splice($footer, $index, 1);
                    $html = str_replace($compiled, '', $html);
                } else {
                    if (str_contains($html, '{{summary.row_count') || str_contains($html, '{{aggregate.rows.count')
                        || in_array($block['id'], array_column($footer, 'id'), true)) {
                        continue;
                    }
                    $footer[] = $block;
                    $html .= $compiled;
                }
                if ($rollback && $footerCreated && $footer === []) {
                    unset($design['footer']);
                } else {
                    $design['footer'] = $footer;
                }
                $db->table('templates')->where('id', $template->id)->update([
                    'content_json' => json_encode($design, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    'content_html' => $html,
                    'updated_at' => now(),
                ]);
            }
        });
    }
};
