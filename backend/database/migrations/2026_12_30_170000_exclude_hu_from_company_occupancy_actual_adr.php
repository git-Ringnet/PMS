<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Exclude House Use (HU) nights from Column 6 ("Giá Phòng Trung Bình" / ActualADR / AverageRate)
 * in COMPANY_OCCUPANCY and COMPANY_OCCUPANCY_DETAIL so it matches ROOM_FORECAST.AvgRate (w/o HU):
 *   ActualADR   = TotalByDate / (RoomNight - HuRoomNights)   (0 when <= 0)
 *   AverageRate = TotalByDate / (RoomNight - HuRoomNights)   (0 when <= 0)
 * Also updates Note 6 on templates #60 (COMPANY_OCCUPANCY_REFERENCE) with template_versions backup.
 */
return new class extends Migration
{
    private const BACKUP_PREFIX = 'CO_COL6_HU_20261230:';

    public function up(): void
    {
        $db = DB::connection();
        if (! in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $this->patchProcedures($db, false);
        $this->patchTemplateNote($db, false);
    }

    public function down(): void
    {
        $db = DB::connection();
        if (! in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $this->patchProcedures($db, true);
        $this->patchTemplateNote($db, true);
    }

    private function patchProcedures($db, bool $rollback): void
    {
        $sessionMode = (string) ($db->selectOne('SELECT @@SESSION.sql_mode AS sql_mode', [], false)->sql_mode ?? '');
        $patches = [
            'rpt_company_occupancy' => [
                '           ROUND(CASE WHEN RoomNight = 0 THEN 0 ELSE TotalByDate / RoomNight END, 0) ActualADR,',
                '           ROUND(CASE WHEN RoomNight - HuRoomNights <= 0 THEN 0 ELSE TotalByDate / (RoomNight - HuRoomNights) END, 0) ActualADR, /* co_adr_ex_hu */',
            ],
            'rpt_company_occupancy_detail' => [
                '           ROUND(CASE WHEN RoomNight = 0 THEN 0 ELSE TotalByDate / RoomNight END, 0) AverageRate,',
                '           ROUND(CASE WHEN RoomNight - HuRoomNights <= 0 THEN 0 ELSE TotalByDate / (RoomNight - HuRoomNights) END, 0) AverageRate, /* cod_adr_ex_hu */',
            ],
        ];

        $compiled = [];
        foreach ($patches as $name => [$from, $to]) {
            $row = $db->selectOne("SHOW CREATE PROCEDURE `{$name}`", [], false);
            if (! $row) {
                throw new RuntimeException("Missing procedure {$name}.");
            }
            $sqlMode = (string) ($row->sql_mode ?? '');
            $original = str_replace("\r\n", "\n", (string) ($row->{'Create Procedure'} ?? ''));
            $normalized = (string) preg_replace('/^CREATE\s+(?:DEFINER=\S+\s+)?PROCEDURE/', 'CREATE PROCEDURE', $original);
            $updated = $normalized;

            if (! $rollback && substr_count($updated, $to) === 1) {
                continue;
            }
            if ($rollback && ! str_contains($updated, $to) && substr_count($updated, $from) === 1) {
                continue;
            }

            $search = $rollback ? $to : $from;
            $replace = $rollback ? $from : $to;
            if (substr_count($updated, $search) !== 1) {
                throw new RuntimeException("Unexpected SQL in {$name}. No report procedures have been changed.");
            }
            $updated = str_replace($search, $replace, $updated);
            $compiled[$name] = [$sqlMode, $updated];
        }

        try {
            foreach ($compiled as $name => [$sqlMode, $sql]) {
                if ($sqlMode !== '') {
                    $db->statement('SET SESSION sql_mode = ?', [$sqlMode]);
                }
                $db->unprepared("DROP PROCEDURE IF EXISTS `{$name}`");
                $db->unprepared($sql);
            }
        } finally {
            $db->statement('SET SESSION sql_mode = ?', [$sessionMode]);
        }
    }

    private function patchTemplateNote($db, bool $rollback): void
    {
        if (! $db->getSchemaBuilder()->hasTable('templates')) {
            return;
        }
        $hasVersions = $db->getSchemaBuilder()->hasTable('template_versions');

        $db->transaction(function () use ($db, $rollback, $hasVersions): void {
            if ($rollback) {
                if (! $hasVersions) {
                    return;
                }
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

                return;
            }

            $rows = $db->table('templates')
                ->where('report', 'COMPANY_OCCUPANCY_REFERENCE')
                ->lockForUpdate()
                ->get();

            foreach ($rows as $row) {
                $html = (string) $row->content_html;
                $json = (string) $row->content_json;
                $newHtml = str_replace(
                    '6. Average Room Rate (Doanh thu TB): 8/4',
                    '6. Average Room Rate (Doanh thu TB): 8 / (4 - HU)',
                    $html
                );
                $newJson = str_replace(
                    '6. Average Room Rate (Doanh thu TB): 8\/4',
                    '6. Average Room Rate (Doanh thu TB): 8 \/ (4 - HU)',
                    $json
                );
                $newJson = str_replace(
                    '6. Average Room Rate (Doanh thu TB): 8/4',
                    '6. Average Room Rate (Doanh thu TB): 8 / (4 - HU)',
                    $newJson
                );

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
};
