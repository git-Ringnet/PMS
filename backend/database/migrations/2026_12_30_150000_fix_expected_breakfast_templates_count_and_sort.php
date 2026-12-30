<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const BACKUP_PREFIX = 'EB_R626_FIX_20261230:';

    private const REPORTS = [
        'EXPECTED_BREAKFAST_ARMY_SUMMARY',
        'EXPECTED_BREAKFAST_DTX_SUMMARY',
        'EXPECTED_BREAKFAST_DETAIL',
    ];

    public function up(): void
    {
        $db = DB::connection();
        if (! $db->getSchemaBuilder()->hasTable('templates')) {
            return;
        }
        $hasVersions = $db->getSchemaBuilder()->hasTable('template_versions');

        $db->transaction(function () use ($db, $hasVersions): void {
            $rows = $db->table('templates')->whereIn('report', self::REPORTS)->lockForUpdate()->get();
            foreach ($rows as $row) {
                $html = (string) $row->content_html;
                $json = (string) $row->content_json;
                $newHtml = $html;
                $newJson = $json;

                if (in_array($row->report, ['EXPECTED_BREAKFAST_ARMY_SUMMARY', 'EXPECTED_BREAKFAST_DTX_SUMMARY'], true)) {
                    $newHtml = str_replace('{{row.DateTotalRooms|default:group.count}}', '{{group.count}}', $newHtml);
                }

                // Preserve chronological DateGroup order returned by rpt_expected_breakfast_1/2
                // instead of lexicographical dd/mm/yyyy sorting (e.g. 31/08 after 10/09).
                $newHtml = preg_replace_callback(
                    '/<tbody\b([^>]*\bdata-group-by="DateGroup"[^>]*)>/i',
                    static function (array $match): string {
                        $attrs = $match[1];
                        if (preg_match('/\bdata-group-sort="[^"]*"/i', $attrs)) {
                            return '<tbody'.preg_replace('/\bdata-group-sort="[^"]*"/i', 'data-group-sort="SOURCE"', $attrs).'>';
                        }

                        return '<tbody'.$attrs.' data-group-sort="SOURCE">';
                    },
                    $newHtml
                ) ?? $newHtml;

                // Configured multi-level groups (data-group-configured="1") read data-group-sort on the <tr> header.
                $newHtml = preg_replace_callback(
                    '/<tr\b([^>]*\bdata-group-field="DateGroup"[^>]*)>/i',
                    static function (array $match): string {
                        $attrs = $match[1];
                        if (preg_match('/\bdata-group-sort="[^"]*"/i', $attrs)) {
                            return '<tr'.preg_replace('/\bdata-group-sort="[^"]*"/i', 'data-group-sort="SOURCE"', $attrs).'>';
                        }

                        return '<tr'.$attrs.' data-group-sort="SOURCE">';
                    },
                    $newHtml
                ) ?? $newHtml;

                if ($json !== '') {
                    $decoded = json_decode($json, true);
                    if (is_array($decoded) && isset($decoded['detail'][0]['groups']) && is_array($decoded['detail'][0]['groups'])) {
                        $changedJson = false;
                        foreach ($decoded['detail'][0]['groups'] as &$group) {
                            if (is_array($group) && ($group['field'] ?? null) === 'DateGroup' && ($group['sort'] ?? null) !== 'SOURCE') {
                                $group['sort'] = 'SOURCE';
                                $changedJson = true;
                            }
                        }
                        unset($group);
                        if ($changedJson) {
                            $newJson = json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                        }
                    }
                }

                if ($newHtml === $html && $newJson === $json) {
                    continue;
                }

                if ($hasVersions) {
                    $db->table('template_versions')->insert([
                        'template_id' => $row->id,
                        'version' => $row->version,
                        'report_data_source_id' => $row->report_data_source_id,
                        'parameter_defaults' => $row->parameter_defaults,
                        'content_html' => $html,
                        'content_json' => $json,
                        'css' => $row->css,
                        'note' => self::BACKUP_PREFIX.hash('sha256', $newHtml.$newJson),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                $db->table('templates')->where('id', $row->id)->update([
                    'content_html' => $newHtml,
                    'content_json' => $newJson,
                    'updated_at' => now(),
                ]);
            }
        });
    }

    public function down(): void
    {
        $db = DB::connection();
        if (! $db->getSchemaBuilder()->hasTable('templates') || ! $db->getSchemaBuilder()->hasTable('template_versions')) {
            return;
        }

        $db->transaction(function () use ($db): void {
            $backups = $db->table('template_versions')
                ->where('note', 'like', self::BACKUP_PREFIX.'%')
                ->orderByDesc('id')
                ->get();

            foreach ($backups as $backup) {
                $row = $db->table('templates')->where('id', $backup->template_id)->lockForUpdate()->first();
                if (! $row) {
                    continue;
                }
                $expectedHash = substr((string) $backup->note, strlen(self::BACKUP_PREFIX));
                if (hash('sha256', ((string) $row->content_html).((string) $row->content_json)) !== $expectedHash) {
                    continue;
                }
                $db->table('templates')->where('id', $row->id)->update([
                    'content_html' => $backup->content_html,
                    'content_json' => $backup->content_json,
                    'updated_at' => now(),
                ]);
                $db->table('template_versions')->where('id', $backup->id)->delete();
            }
        });
    }
};
