<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Công suất công ty / Chi tiết / Doanh thu theo người bán: ngày đã Sang ngày lấy từ số chụp, số chụp lưu luôn
 * công ty / thị trường / nguồn khách / người bán của đăng ký lúc chụp -> đổi thị trường đăng ký sau đó báo cáo
 * không đổi (khách phản hồi booking 2). Hệ thống cũ (func_054 join SP2000) luôn lấy thông tin hiện tại của
 * đăng ký: số tiền / đêm vẫn lấy từ số chụp, còn thông tin đăng ký lấy từ bảng bookings hiện tại (đăng ký đã xóa
 * thì giữ thông tin lúc chụp). Công ty: đăng ký không có công ty thì giữ công ty lúc chụp (lấy từ bill).
 */
return new class extends Migration
{
    private const SNAPSHOT_FROM = "      FROM night_audit_company_occupancy_snapshots s\n";

    private const CURRENT_BOOKING = <<<'SQL'
      FROM (
        -- Thông tin đăng ký lấy hiện tại (giống phần hôm nay / tương lai), số tiền / đêm lấy từ số chụp
        SELECT s0.snapshot_date, s0.booking_id, s0.booking_code,
               CASE WHEN b.id IS NULL THEN s0.booking_name ELSE b.booking_name END AS booking_name,
               CASE WHEN b.id IS NULL THEN s0.booking_date ELSE b.booking_date END AS booking_date,
               CASE WHEN b.id IS NULL THEN s0.arrival_date ELSE b.arrival_date END AS arrival_date,
               CASE WHEN b.id IS NULL THEN s0.departure_date ELSE b.departure_date END AS departure_date,
               CASE WHEN b.company_id IS NULL THEN s0.company_id ELSE b.company_id END AS company_id,
               CASE WHEN b.company_id IS NULL THEN s0.company_code ELSE c.code END AS company_code,
               CASE WHEN b.company_id IS NULL THEN s0.company_name ELSE c.name END AS company_name,
               CASE WHEN b.id IS NULL THEN s0.market_id ELSE b.market_id END AS market_id,
               CASE WHEN b.id IS NULL THEN s0.market_code ELSE m.code END AS market_code,
               CASE WHEN b.id IS NULL THEN s0.market_name ELSE m.name END AS market_name,
               CASE WHEN b.id IS NULL THEN s0.source_id ELSE b.customer_source_id END AS source_id,
               CASE WHEN b.id IS NULL THEN s0.source_code ELSE cs.code END AS source_code,
               CASE WHEN b.id IS NULL THEN s0.source_name ELSE cs.name END AS source_name,
               CASE WHEN b.id IS NULL THEN s0.user_sale ELSE COALESCE(NULLIF(b.sales_person, ''), b.created_by) END AS user_sale,
               s0.area_codes, s0.room_types, s0.nationalities,
               s0.room_qty, s0.guest_qty, s0.room_night, s0.guest_night, s0.foc_room_nights, s0.hu_room_nights,
               s0.room_revenue, s0.breakfast_revenue, s0.extra_bed_revenue, s0.extra_rollaway_revenue, s0.fb_revenue, s0.other_revenue,
               s0.total_by_date, s0.original_total
          FROM night_audit_company_occupancy_snapshots s0
          LEFT JOIN bookings b ON b.id = s0.booking_id
          LEFT JOIN companies c ON c.id = b.company_id
          LEFT JOIN markets m ON m.id = b.market_id
          LEFT JOIN customer_sources cs ON cs.id = b.customer_source_id
         WHERE s0.snapshot_date BETWEEN v_from AND LEAST(v_to, DATE_SUB(v_system_date, INTERVAL 1 DAY))
      ) s

SQL;

    public function up(): void
    {
        $this->run(false);
    }

    public function down(): void
    {
        $this->run(true);
    }

    private function run(bool $rollback): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql') {
            return;
        }

        $patch = [[self::SNAPSHOT_FROM, self::CURRENT_BOOKING]];
        (new ReportProcedurePatch)->apply([
            'rpt_company_occupancy' => $patch,
            // Chi tiết: thông tin đăng ký giờ là một giá trị / booking -> nhóm theo booking (ONLY_FULL_GROUP_BY)
            'rpt_company_occupancy_detail' => [...$patch, [
                "    SELECT s.booking_id, s.booking_code, s.booking_name, COALESCE(s.company_code, 'WALKIN'), COALESCE(NULLIF(s.company_name, ''), 'KHÁCH LẺ'), s.booking_name,\n"
                ."           COALESCE(s.market_name, s.market_code, ''), COALESCE(s.source_name, s.source_code, ''), s.booking_date, s.arrival_date, s.departure_date,\n"
                ."           MAX(GREATEST(0, DATEDIFF(LEAST(s.departure_date,",
                "    SELECT s.booking_id, MAX(s.booking_code), MAX(s.booking_name), COALESCE(MAX(s.company_code), 'WALKIN'), COALESCE(NULLIF(MAX(s.company_name), ''), 'KHÁCH LẺ'), MAX(s.booking_name),\n"
                ."           COALESCE(MAX(s.market_name), MAX(s.market_code), ''), COALESCE(MAX(s.source_name), MAX(s.source_code), ''), MAX(s.booking_date), MAX(s.arrival_date), MAX(s.departure_date),\n"
                ."           MAX(GREATEST(0, DATEDIFF(LEAST(s.departure_date,",
            ], [
                "     GROUP BY s.booking_id, s.booking_code, s.booking_name, s.company_code, s.company_name, s.market_name, s.market_code, s.source_name, s.source_code, s.booking_date, s.arrival_date, s.departure_date, s.room_qty;",
                "     GROUP BY s.booking_id;",
            ]],
        ], $rollback);

        // Doanh thu theo người bán dùng chung phần tính số của Công suất công ty: sinh lại theo bản mới
        $items = require __DIR__.'/2026_12_17_110000_salesperson_revenue_like_company_occupancy.php';
        $source = $db->selectOne('SHOW CREATE PROCEDURE `rpt_company_occupancy`', [], false);
        $definition = $items::itemsProcedure((string) ($source->{'Create Procedure'} ?? ''));
        $session = $db->selectOne('SELECT @@SESSION.sql_mode AS sql_mode', [], false)->sql_mode;
        try {
            $db->statement('SET SESSION sql_mode = ?', [(string) $source->sql_mode]);
            $db->unprepared('DROP PROCEDURE IF EXISTS `rpt_company_occupancy_items`');
            $db->unprepared($definition);
        } finally {
            $db->statement('SET SESSION sql_mode = ?', [$session]);
        }
    }
};
