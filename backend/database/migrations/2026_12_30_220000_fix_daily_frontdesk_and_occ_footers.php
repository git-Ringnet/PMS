<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fix verified report defects from full read-only audit (2026-12-30):
 *  1) rpt_daily_frontdesk (#44 DAILY_FRONTDESK):
 *       Add fr.arrival_date to GROUP BY to eliminate SQLSTATE[42000] 1055 crash
 *       under strict ONLY_FULL_GROUP_BY mode (referenced inside correlated EXISTS subquery).
 *  2) Weighted occupancy footer bindings (previously rendered BLANK because
 *     TemplateRendererService::buildListAggregates does not compute `avg`):
 *       - tpl #95 (ROOM_FORECAST_HOUSEKEEPING_13): bind forecast_totals.PercentOccupancy
 *         and forecast_totals.PercentOccupancy1 (already computed by RoomForecastDataAdapter).
 *       - tpl #97 (ROOM_USAGE_SITUATION_REFERENCE): bind room_usage_totals.OccupancyRate
 *         (computed by ReportDatasetEnricher::enrichRoomUsageTotals).
 */
return new class extends Migration
{
    private const TPL_RF_HK13_REPORT = 'ROOM_FORECAST_HOUSEKEEPING_13';

    private const TPL_RUS_REPORT = 'ROOM_USAGE_SITUATION_REFERENCE';

    private const TPL95_BACKUP_NOTE = 'backup:2026_12_30_220000_rf_hk13_footer';

    private const TPL97_BACKUP_NOTE = 'backup:2026_12_30_220000_rus_footer';

    public function up(): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        (new ReportProcedurePatch)->apply($this->patches(), false);
        $this->updateTemplateBindings(
            self::TPL_RF_HK13_REPORT,
            self::TPL95_BACKUP_NOTE,
            [
                'aggregate.rows.avg.PercentOccupancy1' => 'forecast_totals.PercentOccupancy1',
                'aggregate.rows.avg.PercentOccupancy' => 'forecast_totals.PercentOccupancy',
            ]
        );
        $this->updateTemplateBindings(
            self::TPL_RUS_REPORT,
            self::TPL97_BACKUP_NOTE,
            [
                'aggregate.rows.avg.OccupancyRate' => 'room_usage_totals.OccupancyRate',
            ]
        );
    }

    public function down(): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $this->restoreTemplateFromBackup(self::TPL_RUS_REPORT, self::TPL97_BACKUP_NOTE);
        $this->restoreTemplateFromBackup(self::TPL_RF_HK13_REPORT, self::TPL95_BACKUP_NOTE);
        (new ReportProcedurePatch)->apply($this->patches(), true);
    }

    private function patches(): array
    {
        return [
            'rpt_daily_frontdesk' => [
                [
                    "GROUP BY d.report_date, fr.segment_order, fr.room_id, fr.breakfast, fr.adults, fr.room_status\n    ) AS x",
                    "GROUP BY d.report_date, fr.segment_order, fr.room_id, fr.breakfast, fr.adults, fr.room_status, fr.arrival_date\n    ) AS x",
                ],
            ],
            'rpt_room_type_statistics' => [
                [
                    "        LEFT JOIN registration_statuses rs ON rs.id=b.registration_status_id\n        WHERE COALESCE(rn.date,sb.Date) >= p_from_date",
                    "        LEFT JOIN registration_statuses rs ON rs.id=b.registration_status_id\n        LEFT JOIN rooms r_int_p ON r_int_p.room_number=br.room_number\n        WHERE COALESCE(rn.date,sb.Date) >= p_from_date AND (br.id IS NULL OR COALESCE(r_int_p.is_internal,0)=0)",
                ],
                [
                    "        LEFT JOIN registration_statuses rs ON rs.id=b.registration_status_id\n        WHERE d.dt>=business_day AND br.status IN (0,1) AND COALESCE(rs.is_availability,1)=1",
                    "        LEFT JOIN registration_statuses rs ON rs.id=b.registration_status_id\n        LEFT JOIN rooms r_int_pl ON r_int_pl.room_number=br.room_number\n        WHERE d.dt>=business_day AND br.status IN (0,1) AND COALESCE(rs.is_availability,1)=1 AND COALESCE(r_int_pl.is_internal,0)=0",
                ],
                [
                    "        LEFT JOIN registration_statuses rs ON rs.id=b.registration_status_id\n        WHERE d.dt>=business_day AND br.deleted_at IS NULL AND br.status IN (0,1)",
                    "        LEFT JOIN registration_statuses rs ON rs.id=b.registration_status_id\n        LEFT JOIN rooms r_int_fb ON r_int_fb.room_number=br.room_number\n        WHERE d.dt>=business_day AND br.deleted_at IS NULL AND br.status IN (0,1) AND COALESCE(r_int_fb.is_internal,0)=0",
                ],
            ],
        ];
    }

    /**
     * @param  array<string, string>  $replacements
     */
    private function updateTemplateBindings(string $reportCode, string $backupNote, array $replacements): void
    {
        if (! Schema::hasTable('templates')) {
            return;
        }

        $tpl = DB::table('templates')->where('report', $reportCode)->first();
        if (! $tpl) {
            return;
        }

        $html = (string) $tpl->content_html;
        $json = (string) $tpl->content_json;

        $newHtml = str_replace(array_keys($replacements), array_values($replacements), $html);
        $newJson = str_replace(array_keys($replacements), array_values($replacements), $json);

        if ($newHtml === $html && $newJson === $json) {
            return;
        }

        $this->backupTemplateIfNeeded($tpl, $backupNote);
        DB::table('templates')->where('id', $tpl->id)->update([
            'content_html' => $newHtml,
            'content_json' => $newJson,
            'updated_at' => now(),
        ]);
    }

    private function backupTemplateIfNeeded(object $tpl, string $note): void
    {
        if (! Schema::hasTable('template_versions')) {
            return;
        }

        $exists = DB::table('template_versions')
            ->where('template_id', $tpl->id)
            ->where('note', $note)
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
            'note' => $note,
            'updated_by' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function restoreTemplateFromBackup(string $reportCode, string $note): void
    {
        if (! Schema::hasTable('templates') || ! Schema::hasTable('template_versions')) {
            return;
        }

        $tpl = DB::table('templates')->where('report', $reportCode)->first(['id']);
        if (! $tpl) {
            return;
        }

        $backup = DB::table('template_versions')
            ->where('template_id', $tpl->id)
            ->where('note', $note)
            ->orderByDesc('id')
            ->first();
        if (! $backup) {
            return;
        }

        DB::table('templates')->where('id', $tpl->id)->update([
            'content_html' => $backup->content_html,
            'content_json' => $backup->content_json,
            'css' => $backup->css,
            'version' => $backup->version,
            'updated_at' => now(),
        ]);

        DB::table('template_versions')->where('id', $backup->id)->delete();
    }
};