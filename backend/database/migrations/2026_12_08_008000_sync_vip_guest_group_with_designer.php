<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const MIGRATION_GROUP = '_vip_guest_groups_20261208';

    public function up(): void
    {
        $this->syncGrouping(false);
    }

    public function down(): void
    {
        $this->syncGrouping(true);
    }

    private function syncGrouping(bool $rollback): void
    {
        $db = DB::connection();
        $db->transaction(function () use ($db, $rollback): void {
            $reportId = $db->table('report_definitions')->where('code', 'VIP_GUESTS')->value('id');
            if ($reportId === null) {
                return;
            }

            $template = $db->table('templates')->where('report', 'VIP_GUESTS_STANDARD')->lockForUpdate()->first();
            if (! $template) {
                return;
            }

            $links = $db->table('report_definition_template')->where('template_id', $template->id);
            if (! (clone $links)->where('report_definition_id', $reportId)->exists()
                || $links->where('report_definition_id', '<>', $reportId)->exists()) {
                return;
            }

            $blocks = json_decode($template->content_json ?? '{}', true, flags: JSON_THROW_ON_ERROR);
            if (($blocks['detail'][0]['id'] ?? '') !== 'vip_guests_table') {
                return;
            }

            $table = &$blocks['detail'][0];
            $groups = $table[$rollback ? 'groups' : 'grouping'] ?? [];
            if (array_column($groups, 'field') !== ['GuestType']
                || isset($table[$rollback ? 'grouping' : 'groups'])
                || ($rollback && ($table[self::MIGRATION_GROUP] ?? null) !== true)) {
                return;
            }

            $sort = strtoupper($groups[0]['sort'] ?? 'ASC') === 'DESC' ? 'DESC' : 'ASC';
            $legacy = [
                '<tbody class="pms-grouped-rows" data-source="rows" data-group-by="GuestType">',
                '<tr class="pms-group-header" data-group-field="GuestType">',
            ];
            $configured = [
                '<tbody class="pms-grouped-rows" data-source="rows" data-group-configured="1" data-group-by="GuestType">',
                '<tr class="pms-group-header" data-group-field="GuestType" data-group-level="0" data-group-sort="'.$sort.'">',
            ];
            [$from, $to] = $rollback ? [$configured, $legacy] : [$legacy, $configured];
            $html = $template->content_html ?? '';
            if (substr_count($html, $from[0]) !== 1 || substr_count($html, $from[1]) !== 1) {
                return;
            }

            if ($rollback) {
                $table['grouping'] = $groups;
                unset($table['groups'], $table[self::MIGRATION_GROUP]);
            } else {
                $table['groups'] = $groups;
                $table[self::MIGRATION_GROUP] = true;
                unset($table['grouping']);
            }

            $db->table('templates')->where('id', $template->id)->update([
                'content_json' => json_encode($blocks, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'content_html' => str_replace($from, $to, $html),
                'updated_at' => now(),
            ]);
        });
    }
};
