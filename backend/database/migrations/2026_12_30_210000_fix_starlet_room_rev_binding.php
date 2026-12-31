<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fix Starlet room forecast (tpl #74, STARLET_ROOM_FORECAST_REFERENCE) column 20
 * ("Doanh Thu Phòng") and its total row binding from RMRev (RM only) to RoomRev
 * (configured Revenue services, e.g. RM,EB,ER), matching RevPAR = RoomRev / InventoryAvailable
 * and AvgRate (when AverageRoomRateIncludedOthersRoomRevenue = 1).
 */
return new class extends Migration
{
    private const TEMPLATE_CODE = 'STARLET_ROOM_FORECAST_REFERENCE';

    private const DATA_SOURCE_CODE = 'STARLET_ROOM_FORECAST';

    private const BACKUP_NOTE = 'backup:2026_12_30_210000_starlet_room_rev';

    public function up(): void
    {
        if (! Schema::hasTable('templates')) {
            return;
        }

        $tpl = DB::table('templates')->where('report', self::TEMPLATE_CODE)->first();
        if ($tpl) {
            $html = (string) $tpl->content_html;
            $json = (string) $tpl->content_json;

            $newHtml = str_replace(
                ['{{row.RMRev|number}}', '{{aggregate.rows.sum.RMRev|number}}'],
                ['{{row.RoomRev|number}}', '{{aggregate.rows.sum.RoomRev|number}}'],
                $html
            );

            $decoded = json_decode($json, true);
            $newJson = $json;
            if (is_array($decoded)) {
                $changed = $this->replaceJsonBindings($decoded, [
                    'row.RMRev' => 'row.RoomRev',
                    'aggregate.rows.sum.RMRev' => 'aggregate.rows.sum.RoomRev',
                ]);
                if ($changed) {
                    $encoded = json_encode($decoded, JSON_UNESCAPED_UNICODE);
                    if ($encoded !== false) {
                        $newJson = $encoded;
                    }
                }
            }

            if ($newHtml !== $html || $newJson !== $json) {
                $this->backupTemplateIfNeeded($tpl);
                DB::table('templates')->where('id', $tpl->id)->update([
                    'content_html' => $newHtml,
                    'content_json' => $newJson,
                    'updated_at' => now(),
                ]);
            }
        }

        $this->addRoomRevToFieldSchema();
    }

    public function down(): void
    {
        if (! Schema::hasTable('templates')) {
            return;
        }

        $this->removeRoomRevFromFieldSchema();

        $tpl = DB::table('templates')->where('report', self::TEMPLATE_CODE)->first();
        if (! $tpl || ! Schema::hasTable('template_versions')) {
            return;
        }

        $backup = DB::table('template_versions')
            ->where('template_id', $tpl->id)
            ->where('note', self::BACKUP_NOTE)
            ->orderByDesc('id')
            ->first();

        if ($backup) {
            DB::table('templates')->where('id', $tpl->id)->update([
                'content_html' => $backup->content_html,
                'content_json' => $backup->content_json,
                'css' => $backup->css,
                'version' => $backup->version,
                'updated_at' => now(),
            ]);
            DB::table('template_versions')->where('id', $backup->id)->delete();
        }
    }

    private function backupTemplateIfNeeded(object $tpl): void
    {
        if (! Schema::hasTable('template_versions')) {
            return;
        }

        $exists = DB::table('template_versions')
            ->where('template_id', $tpl->id)
            ->where('note', self::BACKUP_NOTE)
            ->exists();

        if ($exists) {
            return;
        }

        DB::table('template_versions')->insert([
            'template_id' => $tpl->id,
            'report_data_source_id' => $tpl->report_data_source_id ?? null,
            'parameter_defaults' => $tpl->parameter_defaults ?? null,
            'version' => (string) ($tpl->version ?? '1.0'),
            'content_json' => $tpl->content_json,
            'content_html' => $tpl->content_html,
            'css' => $tpl->css,
            'note' => self::BACKUP_NOTE,
            'updated_by' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @param  array<string, string>  $map
     */
    private function replaceJsonBindings(mixed &$node, array $map): bool
    {
        if (! is_array($node)) {
            return false;
        }

        $changed = false;
        foreach ($node as $key => &$value) {
            if (($key === 'value' || $key === 'binding') && is_string($value) && isset($map[$value])) {
                $value = $map[$value];
                $changed = true;
            } elseif (is_array($value)) {
                if ($this->replaceJsonBindings($value, $map)) {
                    $changed = true;
                }
            }
        }
        unset($value);

        return $changed;
    }

    private function addRoomRevToFieldSchema(): void
    {
        if (! Schema::hasTable('report_data_sources')) {
            return;
        }

        $ds = DB::table('report_data_sources')->where('code', self::DATA_SOURCE_CODE)->first(['id', 'field_schema']);
        if (! $ds) {
            return;
        }

        $fields = json_decode((string) $ds->field_schema, true);
        if (! is_array($fields)) {
            return;
        }

        if (in_array('RoomRev', array_column($fields, 'name'), true)) {
            return;
        }

        $fields[] = ['name' => 'RoomRev', 'type' => 'number', 'nullable' => false];
        DB::table('report_data_sources')->where('id', $ds->id)->update([
            'field_schema' => json_encode($fields, JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);
    }

    private function removeRoomRevFromFieldSchema(): void
    {
        if (! Schema::hasTable('report_data_sources')) {
            return;
        }

        $ds = DB::table('report_data_sources')->where('code', self::DATA_SOURCE_CODE)->first(['id', 'field_schema']);
        if (! $ds) {
            return;
        }

        $fields = json_decode((string) $ds->field_schema, true);
        if (! is_array($fields)) {
            return;
        }

        $filtered = array_values(array_filter(
            $fields,
            static fn ($f): bool => ($f['name'] ?? '') !== 'RoomRev'
        ));

        if (count($filtered) !== count($fields)) {
            DB::table('report_data_sources')->where('id', $ds->id)->update([
                'field_schema' => json_encode($filtered, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);
        }
    }
};
