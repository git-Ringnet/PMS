<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;

/**
 * MySQL 8 hiểu chuỗi trong TIME(NULLIF('08:30', '')) và CAST(NULLIF('2026-09-05', '') AS DATE) là số: giờ thành 00:00:08,
 * ngày thành NULL, kèm cảnh báo 1292 (có chỗ thành lỗi "Unable to execute the report stored procedure."). MariaDB vẫn đúng.
 * - Phòng dự kiến đi: lỗi với mọi điều kiện lọc.
 * - Doanh thu dịch vụ chi tiết, Tổng doanh thu: lỗi khi lọc theo giờ.
 * - Báo cáo tổng hợp ngày: đọc sai giờ chốt khóa phòng (FrmOOO_DefineLockByTime).
 * - Khai báo lưu trú DK13, DK14: thiếu khách của phòng đổi trong ngày nhận phòng.
 * Các chỗ này chỉ đổi cách viết, ý nghĩa giữ nguyên.
 *
 * Thu ngân lễ tân, Đặt cọc (Module Sale): lọc đến 13:10 bị mất phiếu 13:10:43, riêng MySQL 8 mất cả phiếu 13:10:00
 * vì so sánh giờ với tham số theo kiểu chữ. So theo giờ:phút như sp_039 (cột giờ cũ chỉ lưu HH:mm).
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
        $time = fn (string $column): array => [
            "TIME(NULLIF(TRIM($column), ''))",
            "TIME(CASE WHEN TRIM($column) <> '' THEN TRIM($column) END)",
        ];
        // Ngày nhận phòng luôn có giá trị nên GROUP_CONCAT không bao giờ ra chuỗi rỗng.
        $firstArrival = "SUBSTRING_INDEX(GROUP_CONCAT(CAST(node_room_arrival AS CHAR) ORDER BY depth DESC), ',', 1)";
        $rootArrival = ["CAST(NULLIF($firstArrival, '') AS DATE)", "CAST($firstArrival AS DATE)"];
        $minuteRange = fn (string $from, string $time): array => [
            "$from BETWEEN p_from_time AND p_to_time",
            "TIME_FORMAT($time, '%H:%i') BETWEEN TIME_FORMAT(p_from_time, '%H:%i') AND TIME_FORMAT(p_to_time, '%H:%i')",
        ];

        return [
            'rpt_due_out_rooms' => [$time('value')],
            'rpt_service_revenue_detail' => [$time('p_from_time'), $time('p_to_time'), $time('sb.OpenTime')],
            'rpt_total_revenue' => [$time('p_from_time'), $time('p_to_time'), $time('sb.OpenTime')],
            'rpt_daily_summary' => [[
                "CAST(NULLIF(TRIM(value), '') AS TIME)",
                "CAST(CASE WHEN TRIM(value) <> '' THEN TRIM(value) END AS TIME)",
            ]],
            'rpt_accommodation_report_dk13' => [$rootArrival],
            'rpt_accommodation_register_dk14' => [$rootArrival],
            'rpt_reception_cashier_shift' => [$minuteRange(
                'TIME(COALESCE(p.open_time, TIME(p.created_at)))',
                'COALESCE(p.open_time, TIME(p.created_at))'
            )],
            'rpt_deposits_sale' => [$minuteRange('p.open_time', 'p.open_time')],
        ];
    }
};
