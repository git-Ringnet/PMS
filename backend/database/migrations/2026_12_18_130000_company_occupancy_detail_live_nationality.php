<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;

/**
 * Chi tiết công suất công ty: cột Quốc Tịch của hôm nay / tương lai trước đây ghi cứng 'VNM' -> lấy các quốc tịch
 * của khách trong đăng ký, cùng quy tắc với số chụp Sang ngày (NightAuditSnapshotService). Đăng ký chưa khai quốc tịch
 * vẫn hiện VNM như cũ. Chỉ đổi cột Quốc Tịch của báo cáo này; Công suất công ty không có cột quốc tịch.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->patch(false);
    }

    public function down(): void
    {
        $this->patch(true);
    }

    private function patch(bool $rollback): void
    {
        (new ReportProcedurePatch)->apply([
            'rpt_company_occupancy_detail' => [
                [
                    "COALESCE(NULLIF(GROUP_CONCAT(DISTINCT rc.code), ''), 'STD'), 'VNM', SUM(x.child_night)\n",
                    "COALESCE(NULLIF(GROUP_CONCAT(DISTINCT rc.code), ''), 'STD'),\n"
                    ."               COALESCE((SELECT GROUP_CONCAT(DISTINCT NULLIF(g.nationality_code, '') ORDER BY g.nationality_code SEPARATOR ', ')\n"
                    ."                           FROM booking_rooms gbr\n"
                    ."                           INNER JOIN booking_room_guests brg ON brg.booking_room_id = gbr.id AND brg.status <> 3\n"
                    ."                           INNER JOIN guests g ON g.id = brg.guest_id\n"
                    ."                          WHERE gbr.booking_id = b.id), 'VNM'),\n"
                    ."               SUM(x.child_night)\n",
                ],
            ],
        ], $rollback);
    }
};
