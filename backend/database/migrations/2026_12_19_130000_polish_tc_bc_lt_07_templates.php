<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const SNAPSHOT_NOTE = 'Pre-polish backup (2026_12_19_130000_polish_tc_bc_lt_07_templates)';

    private const TEMPLATE_PROVIDERS = [
        'COMPLIMENTARY_ROOMS_STANDARD' => 'report_templates/complimentary_rooms_reference.php',
        'DAY_USE_ROOMS_STANDARD' => 'report_templates/day_use_rooms_reference.php',
        'EXPECTED_BREAKFAST_DETAIL' => 'report_templates/expected_breakfast_detail_reference.php',
        'ROOM_STATUS_HISTORY_STANDARD' => 'report_templates/room_status_history_reference.php',
        'SUPPLEMENTARY_SERVICES_STANDARD' => 'report_templates/supplementary_services_reference.php',
    ];

    public function up(): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql') {
            return;
        }

        $schema = Schema::connection($db->getName());
        if (! $schema->hasTable('templates')) {
            return;
        }

        $hasVersions = $schema->hasTable('template_versions');
        $hasVersionSourceCol = $hasVersions && $schema->hasColumn('template_versions', 'report_data_source_id');
        $hasVersionDefaultsCol = $hasVersions && $schema->hasColumn('template_versions', 'parameter_defaults');
        $now = now();

        $db->transaction(function () use ($db, $hasVersions, $hasVersionSourceCol, $hasVersionDefaultsCol, $now): void {
            foreach (self::TEMPLATE_PROVIDERS as $reportKey => $relativePath) {
                $providerPath = database_path($relativePath);
                if (! is_file($providerPath)) {
                    continue;
                }

                $provider = require $providerPath;
                $def = is_object($provider) && method_exists($provider, 'definition')
                    ? $provider->definition()
                    : (is_array($provider) ? $provider : []);

                if ($def === [] || empty($def['content_html']) || empty($def['css']) || ! array_key_exists('content_json', $def)) {
                    continue;
                }

                $newHtml = (string) $def['content_html'];
                $newJson = is_string($def['content_json'])
                    ? $def['content_json']
                    : json_encode($def['content_json'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

                $templates = $db->table('templates')
                    ->where('report', $reportKey)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get([
                        'id',
                        'report_data_source_id',
                        'parameter_defaults',
                        'version',
                        'page_size',
                        'page_orientation',
                        'margin_top',
                        'margin_right',
                        'margin_bottom',
                        'margin_left',
                        'content_json',
                        'content_html',
                        'css',
                    ]);

                foreach ($templates as $template) {
                    $existingCss = (string) ($template->css ?? '');
                    $newCss = $this->normalizeCssMarkers((string) $def['css'], $existingCss);

                    $payload = [
                        'content_html' => $newHtml,
                        'content_json' => $newJson,
                        'css' => $newCss,
                    ];

                    foreach (['page_size', 'page_orientation', 'margin_top', 'margin_right', 'margin_bottom', 'margin_left'] as $col) {
                        if (isset($def[$col])) {
                            $payload[$col] = $def[$col];
                        }
                    }

                    $changed = false;
                    foreach ($payload as $col => $value) {
                        if ((string) ($template->{$col} ?? '') !== (string) $value) {
                            $changed = true;
                            break;
                        }
                    }

                    if (! $changed) {
                        continue;
                    }

                    if ($hasVersions) {
                        $alreadySnapshotted = $db->table('template_versions')
                            ->where('template_id', $template->id)
                            ->where('note', self::SNAPSHOT_NOTE)
                            ->exists();

                        if (! $alreadySnapshotted) {
                            $snapshot = [
                                'template_id' => $template->id,
                                'version' => (string) ($template->version ?? '1.0'),
                                'content_json' => $template->content_json,
                                'content_html' => $template->content_html,
                                'css' => $template->css,
                                'note' => self::SNAPSHOT_NOTE,
                                'updated_by' => null,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ];
                            if ($hasVersionSourceCol) {
                                $snapshot['report_data_source_id'] = $template->report_data_source_id;
                            }
                            if ($hasVersionDefaultsCol) {
                                $snapshot['parameter_defaults'] = $template->parameter_defaults;
                            }
                            $db->table('template_versions')->insert($snapshot);
                        }
                    }

                    $payload['updated_at'] = $now;
                    $db->table('templates')
                        ->where('id', $template->id)
                        ->update($payload);
                }
            }
        });
    }

    public function down(): void
    {
        // Non-destructive forward-only template polish migration.
        // Prior template layouts are snapshotted in `template_versions` (note: self::SNAPSHOT_NOTE) when present.
    }

    private function normalizeCssMarkers(string $newCss, string $existingCss): string
    {
        $legacyMarker = '/* pms-number-format:legacy-comma */';
        $xlMarker = '/* pms-xl-css:015500 */';
        $hasXl = str_contains($newCss, $xlMarker) || str_contains($existingCss, $xlMarker);

        $body = str_replace([$legacyMarker, $xlMarker], '', $newCss);
        $body = ltrim($body, "\r\n");

        return $legacyMarker."\n".($hasXl ? $xlMarker."\n" : '').$body;
    }
};
