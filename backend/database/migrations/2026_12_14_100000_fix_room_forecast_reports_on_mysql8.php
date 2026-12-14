<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Sửa lỗi "Unable to execute the report stored procedure." trên MySQL 8:
 * - rpt_room_forecast: bảng tạm tmp_rf_posted_room bị dùng 2 lần trong cùng một câu lệnh
 *   (CTE eligible_rooms + JOIN prs) -> MySQL báo "Can't reopen table". Tách bản sao riêng cho CTE.
 * - Dự báo công suất phòng (Starlet): mặc định ngày 'current_date' không được giao diện hiểu,
 *   gửi nguyên chữ vào tham số DATE. Đổi sang '$today' như các báo cáo khác.
 */
return new class extends Migration
{
    private const STARLET_CODE = 'STARLET_ROOM_FORECAST';

    public function up(): void
    {
        (new ReportProcedurePatch)->apply($this->patches(), false);
        $this->replaceStarletDateDefault('current_date', '$today');
    }

    public function down(): void
    {
        (new ReportProcedurePatch)->apply($this->patches(), true);
        $this->replaceStarletDateDefault('$today', 'current_date');
    }

    private function replaceStarletDateDefault(string $from, string $to): void
    {
        $db = DB::connection();
        $definition = $db->table('report_definitions')->where('code', self::STARLET_CODE)->first();
        if (! $definition) {
            return;
        }

        $schema = json_decode((string) $definition->parameter_ui_schema, true);
        if (! is_array($schema)) {
            return;
        }

        foreach ($schema as &$parameter) {
            if (in_array($parameter['name'] ?? '', ['p_from_date', 'p_to_date'], true) && ($parameter['default'] ?? null) === $from) {
                $parameter['default'] = $to;
            }
        }
        unset($parameter);

        $db->table('report_definitions')->where('id', $definition->id)->update([
            'parameter_ui_schema' => json_encode($schema, JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);
    }

    private function patches(): array
    {
        return [
            'rpt_room_forecast' => [
                [
                    <<<'SQL'
    GROUP BY room_id, svc_date;

    DROP TEMPORARY TABLE IF EXISTS tmp_rf_brs;
SQL,
                    <<<'SQL'
    GROUP BY room_id, svc_date;

    DROP TEMPORARY TABLE IF EXISTS tmp_rf_posted_room_rm;
    CREATE TEMPORARY TABLE tmp_rf_posted_room_rm (
        room_id VARCHAR(50) NOT NULL,
        svc_date DATE NOT NULL,
        PRIMARY KEY (room_id, svc_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    INSERT INTO tmp_rf_posted_room_rm (room_id, svc_date)
    SELECT room_id, svc_date FROM tmp_rf_posted_room WHERE has_rm = 1;

    DROP TEMPORARY TABLE IF EXISTS tmp_rf_brs;
SQL,
                ],
                [
                    <<<'SQL'
                     FROM tmp_rf_posted_room pr0
                     WHERE pr0.room_id = br.id
                       AND pr0.svc_date = DATE(br.arrival_date)
                       AND pr0.has_rm = 1
SQL,
                    <<<'SQL'
                     FROM tmp_rf_posted_room_rm pr0
                     WHERE pr0.room_id = br.id
                       AND pr0.svc_date = DATE(br.arrival_date)
SQL,
                ],
                [
                    <<<'SQL'
    DROP TEMPORARY TABLE IF EXISTS tmp_rf_posted_room;
    DROP TEMPORARY TABLE IF EXISTS tmp_rf_brs;
END
SQL,
                    <<<'SQL'
    DROP TEMPORARY TABLE IF EXISTS tmp_rf_posted_room;
    DROP TEMPORARY TABLE IF EXISTS tmp_rf_posted_room_rm;
    DROP TEMPORARY TABLE IF EXISTS tmp_rf_brs;
END
SQL,
                ],
            ],
        ];
    }
};
