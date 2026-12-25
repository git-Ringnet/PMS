<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;

/**
 * Dự báo công suất phòng (Mẫu Starlet) báo "Unable to execute the report stored procedure." trên MySQL 8:
 * CTE occ_combined (đọc tmp_st_posted, tmp_st_future) được dùng 2 lần trong cùng câu lệnh (occ_agg và pax_agg)
 * -> lỗi 1137 "Can't reopen table". MariaDB không báo lỗi này. Phần đếm khách dùng bảng tạm riêng, số liệu không đổi.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new ReportProcedurePatch)->apply($this->patches(), false);
    }

    public function down(): void
    {
        (new ReportProcedurePatch)->apply($this->patches(), true);
    }

    private function patches(): array
    {
        $patches = [
            [
                <<<'SQL'
    GROUP BY DATE(br.arrival_date);

    WITH occ_combined AS (
SQL,
                <<<'SQL'
    GROUP BY DATE(br.arrival_date);

    DROP TEMPORARY TABLE IF EXISTS tmp_st_occ_pax;
    CREATE TEMPORARY TABLE tmp_st_occ_pax (
        dt DATE NOT NULL,
        rental_room_id VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
        is_avail TINYINT NOT NULL DEFAULT 1,
        KEY (rental_room_id)
    );
    INSERT INTO tmp_st_occ_pax (dt, rental_room_id, is_avail)
    SELECT dt, rental_room_id, is_avail FROM tmp_st_posted
    UNION ALL
    SELECT dt, rental_room_id, is_avail FROM tmp_st_future;

    WITH occ_combined AS (
SQL,
            ],
            [
                'FROM occ_combined occ',
                'FROM tmp_st_occ_pax occ',
            ],
            [
                <<<'SQL'
    DROP TEMPORARY TABLE IF EXISTS tmp_st_cancel;
END
SQL,
                <<<'SQL'
    DROP TEMPORARY TABLE IF EXISTS tmp_st_cancel;
    DROP TEMPORARY TABLE IF EXISTS tmp_st_occ_pax;
END
SQL,
            ],
        ];

        // SHOW CREATE dùng LF kể cả khi file này được checkout với CRLF.
        return ['rpt_starlet_room_forecast' => array_map(fn (array $pair) => str_replace("\r\n", "\n", $pair), $patches)];
    }
};
