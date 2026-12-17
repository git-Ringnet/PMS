<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Dòng 448: sắp xếp menu báo cáo của module Báo cáo quản lý theo hệ thống cũ (/manage):
 * 4 danh mục Báo cáo doanh thu / Báo cáo thống kê / Báo cáo hủy/xóa / Quản lý, đúng thứ tự từng mục.
 * Theo menu thật của hệ thống cũ (ảnh khách gửi 17/12). Báo cáo cũ chưa có trên PMS mới thì chưa xếp:
 * tổng doanh thu chi tiết thuế, thu ngân tổng hợp, tổng doanh thu F&B, bán hàng theo hóa đơn F&B,
 * thống kê theo thị trường, thống kê phòng và doanh thu (màn Quản lý phòng).
 * Giống thao tác Lưu ở Cấu hình menu báo cáo (ReportMenuService::save): chỉ báo cáo trong cây mới hiện ở module này.
 */
return new class extends Migration
{
    private const LOCATION = 'management';

    private const TREE = [
        'Báo cáo doanh thu' => [
            'REVENUE_BY_DEPARTURE_DATE',   // BÁO CÁO DOANH THU ĐĂNG KÝ THEO NGÀY ĐI
            'TOTAL_REVENUE',               // BÁO CÁO TỔNG DOANH THU
            'SERVICE_REVENUE_DETAIL',      // BÁO CÁO DOANH THU DỊCH VỤ CHI TIẾT
            'COMPANY_DEBT',                // BÁO CÁO CÔNG NỢ CÔNG TY
            'SALES_INVOICES',              // BÁO CÁO HÓA ĐƠN BÁN HÀNG
            'TWO_PERIOD_REVENUE',          // BÁO CÁO DOANH THU HAI GIAI ĐOẠN
            'UNPAID_SERVICE_BILLS',        // BÁO CÁO HÓA ĐƠN DỊCH VỤ CHƯA THANH TOÁN
        ],
        'Báo cáo thống kê' => [
            'ROOM_FORECAST',               // BÁO CÁO DỰ ĐOÁN BÁN PHÒNG
            'NATIONALITY_STATISTICS',      // BÁO CÁO KHÁCH THEO QUỐC TỊCH
            'COMPANY_OCCUPANCY',           // BÁO CÁO CÔNG SUẤT CÔNG TY
            'COMPANY_OCCUPANCY_DETAIL',    // BÁO CÁO CHI TIẾT CÔNG SUẤT CÔNG TY
            'COMPLIMENTARY_ROOMS',         // BÁO CÁO PHÒNG MIỄN PHÍ
            'BOOKING_LOG_BY_TIME',         // BÁO CÁO NHẬT KÝ ĐẶT PHÒNG THEO NGÀY VÀ THỜI GIAN
        ],
        'Báo cáo hủy/xóa' => [
            'NO_SHOW',                     // BÁO CÁO PHÒNG NO SHOW
            'NO_SHOW_BY_DAY',              // BÁO CÁO PHÒNG NO SHOW THEO NGÀY
            'CANCELLED_ROOMS',             // BÁO CÁO PHÒNG HỦY
            'CANCELLED_INVOICES_PAYMENTS', // BÁO CÁO XÓA HÓA ĐƠN/THANH TOÁN
        ],
        'Quản lý' => [
            'TOTAL_REVENUE',
            'SERVICE_REVENUE_DETAIL',
            'ROOM_FORECAST',
            'BOOKING_LOG_BY_TIME',
            'COMPANY_OCCUPANCY',
            'CANCELLED_INVOICES_PAYMENTS',
        ],
    ];

    public function up(): void
    {
        $db = DB::connection();
        if (! $db->getSchemaBuilder()->hasTable('report_menu_nodes')) {
            return;
        }

        $ids = $db->table('report_definitions')->pluck('id', 'code');

        $db->transaction(function () use ($db, $ids): void {
            $db->table('report_menu_nodes')->where('location', self::LOCATION)->delete();

            $inTree = [];
            $groupOrder = 0;
            foreach (self::TREE as $groupName => $codes) {
                $groupId = $db->table('report_menu_nodes')->insertGetId([
                    'location' => self::LOCATION, 'parent_id' => null, 'type' => 'group',
                    'name' => $groupName, 'report_definition_id' => null, 'sort_order' => $groupOrder++,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $order = 0;
                foreach ($codes as $code) {
                    if (! isset($ids[$code])) {
                        continue;
                    }
                    $db->table('report_menu_nodes')->insert([
                        'location' => self::LOCATION, 'parent_id' => $groupId, 'type' => 'report',
                        'name' => null, 'report_definition_id' => $ids[$code], 'sort_order' => $order++,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                    $inTree[(int) $ids[$code]] = true;
                }
            }

            foreach ($db->table('report_definitions')->get(['id', 'menu_locations', 'show_in_menu']) as $report) {
                $current = json_decode((string) ($report->menu_locations ?? ''), true);
                $locations = is_array($current) ? $current : ['reservation'];
                if ((int) $report->show_in_menu === 0) {
                    $locations = [];
                }
                $next = isset($inTree[(int) $report->id])
                    ? array_values(array_unique([...$locations, self::LOCATION]))
                    : array_values(array_diff($locations, [self::LOCATION]));
                if ($next === $current && (bool) $report->show_in_menu === ($next !== [])) {
                    continue;
                }
                $db->table('report_definitions')->where('id', $report->id)->update([
                    'menu_locations' => json_encode($next),
                    'show_in_menu' => $next !== [],
                ]);
            }
        });
    }

    public function down(): void
    {
        // Không khôi phục cây cũ (module Quản lý trước đó chưa có cấu hình menu); chỉnh lại tại Cấu hình menu báo cáo.
    }
};
