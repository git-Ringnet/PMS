<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * P1 (2026-12-28):
 * - Task 644 (BOOKING_LOG_BY_TIME):
 *     + rpt_booking_log_by_time: fallback c.market_id khi JOIN markets; ưu tiên mk.code rồi mk.name;
 *       sắp xếp Create trước Cancel.
 *     + Template BOOKING_LOG_BY_TIME_REFERENCE (#73): đổi tiêu đề cột "Loại" -> "Thị Trường"
 *       và binding từ row.StatusBooking -> row.Type (giữ nguyên các cột Night/Note đã có).
 * - Task 654 (NATIONALITY_STATISTICS):
 *     + rpt_nationality_statistics_with_details: sửa đảo logic p_view_mode
 *       ('luotguest' = theo lượt khách 1 dòng/lần lưu trú, 'guestnight' = theo đêm khách 1 dòng/đêm);
 *       sửa lỗi nhân DATEDIFF trên từng dòng khi v_by_day = 1 (khi mở theo đêm mỗi dòng = 1 đêm, Day Use = 0).
 * - BP163 (ROOM_FORECAST):
 *     + Thêm mẫu 13 cột cho Buồng phòng (ROOM_FORECAST_HOUSEKEEPING_13), ẩn 4 cột tài chính
 *       (Revenue, AvgRate, AvgRate2, RevPAR) và gắn vào report ROOM_FORECAST.
 */
return new class extends Migration
{
    private const HK_TEMPLATE_CODE = 'ROOM_FORECAST_HOUSEKEEPING_13';

    public function up(): void
    {
        (new ReportProcedurePatch())->apply($this->procedurePatches(), false);
        $this->patchBookingLogTemplate(false);
        $this->upsertHousekeepingForecastTemplate();
    }

    public function down(): void
    {
        $this->removeHousekeepingForecastTemplate();
        $this->patchBookingLogTemplate(true);
        (new ReportProcedurePatch())->apply($this->procedurePatches(), true);
    }

    private function procedurePatches(): array
    {
        return [
            'rpt_booking_log_by_time' => [
                [
                    "        COALESCE(mk.code, '') AS bk_type,",
                    "        COALESCE(NULLIF(TRIM(mk.code), ''), NULLIF(TRIM(mk.name), ''), '') AS bk_type,",
                ],
                [
                    '    LEFT JOIN markets mk ON mk.id = b.market_id',
                    '    LEFT JOIN markets mk ON mk.id = COALESCE(b.market_id, c.market_id)',
                ],
                [
                    '        ROW_NUMBER() OVER (ORDER BY r.bk_date ASC, r.booking_id ASC, r.status_booking ASC) AS STT,',
                    '        ROW_NUMBER() OVER (ORDER BY r.status_booking DESC, r.bk_date ASC, r.booking_id ASC) AS STT,',
                ],
            ],
            'rpt_nationality_statistics_with_details' => [
                [
                    "    DECLARE v_by_day TINYINT DEFAULT LOWER(COALESCE(NULLIF(p_view_mode, ''), 'luotguest')) = 'luotguest';",
                    "    DECLARE v_by_day TINYINT DEFAULT LOWER(COALESCE(NULLIF(p_view_mode, ''), 'luotguest')) = 'guestnight';",
                ],
                [
                    "        SELECT s.*, COALESCE(d.dt, s.arrival_date) AS report_date,\n               DATEDIFF(s.departure_date, s.arrival_date) AS guest_nights",
                    "        SELECT s.*, COALESCE(d.dt, s.arrival_date) AS report_date,\n               CASE\n                   WHEN v_by_day = 1 THEN CASE WHEN s.day_use = 1 AND s.arrival_date = s.departure_date THEN 0 ELSE 1 END\n                   ELSE GREATEST(0, DATEDIFF(s.departure_date, s.arrival_date))\n               END AS guest_nights",
                ],
            ],
        ];
    }

    private function patchBookingLogTemplate(bool $rollback): void
    {
        if (! Schema::hasTable('templates')) {
            return;
        }

        $tpl = DB::table('templates')->where('report', 'BOOKING_LOG_BY_TIME_REFERENCE')->first(['id', 'content_html', 'content_json']);
        if (! $tpl) {
            return;
        }

        $html = (string) ($tpl->content_html ?? '');
        $json = (string) ($tpl->content_json ?? '');

        if (! $rollback) {
            $html = str_replace('<th>Loại</th>', '<th>Thị Trường</th>', $html);
            $html = str_replace('{{row.StatusBooking}}', '{{row.Type}}', $html);
            $json = str_replace('"header":"Loại","value":"row.StatusBooking"', '"header":"Thị Trường","value":"row.Type"', $json);
            $json = str_replace('"header": "Loại", "value": "row.StatusBooking"', '"header": "Thị Trường", "value": "row.Type"', $json);
        } else {
            $html = str_replace('<th>Thị Trường</th>', '<th>Loại</th>', $html);
            $html = str_replace('{{row.Type}}', '{{row.StatusBooking}}', $html);
            $json = str_replace('"header":"Thị Trường","value":"row.Type"', '"header":"Loại","value":"row.StatusBooking"', $json);
            $json = str_replace('"header": "Thị Trường", "value": "row.Type"', '"header": "Loại", "value": "row.StatusBooking"', $json);
        }

        if ($html !== $tpl->content_html || $json !== $tpl->content_json) {
            DB::table('templates')->where('id', $tpl->id)->update([
                'content_html' => $html,
                'content_json' => $json,
                'updated_at' => now(),
            ]);
        }
    }

    private function upsertHousekeepingForecastTemplate(): void
    {
        if (! Schema::hasTable('templates') || ! Schema::hasTable('report_definitions') || ! Schema::hasTable('report_definition_template')) {
            return;
        }

        $report = DB::table('report_definitions')->where('code', 'ROOM_FORECAST')->first(['id']);
        if (! $report) {
            return;
        }

        $provider = require database_path('report_templates/room_forecast_housekeeping_13_reference.php');
        $def = $provider->definition();

        $existing = DB::table('templates')->where('report', self::HK_TEMPLATE_CODE)->first(['id']);
        $payload = [
            'name' => $def['name'],
            'page_size' => $def['page_size'],
            'page_orientation' => $def['page_orientation'],
            'margin_top' => $def['margin_top'],
            'margin_right' => $def['margin_right'],
            'margin_bottom' => $def['margin_bottom'],
            'margin_left' => $def['margin_left'],
            'version' => $def['version'],
            'content_json' => json_encode($def['content_json'], JSON_UNESCAPED_UNICODE),
            'content_html' => $def['content_html'],
            'css' => $def['css'],
            'updated_at' => now(),
        ];

        if ($existing) {
            $templateId = (int) $existing->id;
            DB::table('templates')->where('id', $templateId)->update($payload);
        } else {
            $templateId = (int) DB::table('templates')->insertGetId($payload + [
                'report' => self::HK_TEMPLATE_CODE,
                'created_at' => now(),
            ]);
        }

        $linked = DB::table('report_definition_template')
            ->where('report_definition_id', $report->id)
            ->where('template_id', $templateId)
            ->exists();

        if (! $linked) {
            DB::table('report_definition_template')->insert([
                'report_definition_id' => $report->id,
                'template_id' => $templateId,
                'is_default' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function removeHousekeepingForecastTemplate(): void
    {
        if (! Schema::hasTable('templates') || ! Schema::hasTable('report_definition_template')) {
            return;
        }

        $existing = DB::table('templates')->where('report', self::HK_TEMPLATE_CODE)->first(['id']);
        if (! $existing) {
            return;
        }

        DB::table('report_definition_template')->where('template_id', $existing->id)->delete();
        DB::table('templates')->where('id', $existing->id)->delete();
    }
};
