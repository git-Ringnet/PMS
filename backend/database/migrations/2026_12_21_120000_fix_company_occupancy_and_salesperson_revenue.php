<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Wave 4 (R630 COMPANY_OCCUPANCY + R631 COMPANY_OCCUPANCY_DETAIL) &
 * Wave 5 (R632 + R633 SALESPERSON_REVENUE_SUMMARY / DETAIL):
 * - Sửa COALESCE(br.CheckoutDate, br.departure_date) tương thích dữ liệu import legacy và PMS mới.
 * - Sửa đếm OOO tính cả lock tự mở bởi system (is_active=2, status='Done', unlock_username='system').
 * - Bổ sung fallback ngày quá khứ thiếu Night Audit snapshot đọc trực tiếp bill đã post (func_054 BLOCK 1).
 * - Sửa R631: bỏ hardcode quốc tịch 'VNM' (lấy từ khách chính), chuẩn hóa AverageRate & AverageRateOriginal
 *   (trừ FOC/HU), lọc is_availability=1 ở NoOfNight/NoOfRoom.
 * - Nâng cấp R632/R633: sửa v_stay_to Mode 1 theo max CheckoutDate, bổ sung đầy đủ cột
 *   (FocRoomNights, HuRoomNights, RoomAvailable, RevWithoutTax, Adults, Children, UserCreated, RackADR/ActualADR),
 *   gộp 1 mục menu duy nhất (SALESPERSON_REVENUE_SUMMARY show_in_menu=1, SALESPERSON_REVENUE_DETAIL show_in_menu=0, is_active=1).
 * - Đồng bộ mẫu in #59, #60, #61, #62 theo chuẩn Wave 1 (Roboto, >=9.5px, numeric Excel, data-no-translate).
 */
return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection($this->getConnection());

        if ($db->getDriverName() === 'mysql') {
            $companySql = $this->companyOccupancyProcedureUp();
            $itemsSql = self::extractItemsProcedure($companySql);

            $db->unprepared('DROP PROCEDURE IF EXISTS `rpt_company_occupancy`');
            $db->unprepared($companySql);
            $db->unprepared('DROP PROCEDURE IF EXISTS `rpt_company_occupancy_items`');
            $db->unprepared($itemsSql);
            $db->unprepared('DROP PROCEDURE IF EXISTS `rpt_company_occupancy_detail`');
            $db->unprepared($this->companyOccupancyDetailProcedureUp());
            $db->unprepared('DROP PROCEDURE IF EXISTS `rpt_salesperson_revenue_summary`');
            $db->unprepared($this->salespersonSummaryProcedureUp());
            $db->unprepared('DROP PROCEDURE IF EXISTS `rpt_salesperson_revenue_detail`');
            $db->unprepared($this->salespersonDetailProcedureUp());
        }

        $this->updateMenuAndMetadata($db, false);
        $this->updateTemplates($db, false);
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());

        if ($db->getDriverName() === 'mysql') {
            $oldCompany = $this->companyOccupancyProcedureDown();
            $oldItems = self::extractItemsProcedure($oldCompany);

            $db->unprepared('DROP PROCEDURE IF EXISTS `rpt_company_occupancy`');
            $db->unprepared($oldCompany);
            $db->unprepared('DROP PROCEDURE IF EXISTS `rpt_company_occupancy_items`');
            $db->unprepared($oldItems);
            $db->unprepared('DROP PROCEDURE IF EXISTS `rpt_company_occupancy_detail`');
            $db->unprepared($this->companyOccupancyDetailProcedureDown());

            $prevSales = require database_path('migrations/2026_12_17_110000_salesperson_revenue_like_company_occupancy.php');
            $db->unprepared('DROP PROCEDURE IF EXISTS `rpt_salesperson_revenue_summary`');
            $db->unprepared($prevSales::salespersonProcedure('rpt_salesperson_revenue_summary', true));
            $db->unprepared('DROP PROCEDURE IF EXISTS `rpt_salesperson_revenue_detail`');
            $db->unprepared($prevSales::salespersonProcedure('rpt_salesperson_revenue_detail', false));
        }

        $this->updateMenuAndMetadata($db, true);
        $this->updateTemplates($db, true);
    }

    public static function extractItemsProcedure(string $definition): string
    {
        $definition = str_replace("\r\n", "\n", $definition);
        $definition = (string) preg_replace('/^CREATE\s+DEFINER=\S+\s+PROCEDURE/', 'CREATE PROCEDURE', $definition);
        $definition = str_replace('PROCEDURE `rpt_company_occupancy`(', 'PROCEDURE `rpt_company_occupancy_items`(', $definition);
        $end = "\n    DROP TEMPORARY TABLE IF EXISTS tmp_company_occ_days;\n    CREATE TEMPORARY TABLE tmp_company_occ_days AS";
        if (substr_count($definition, 'PROCEDURE `rpt_company_occupancy_items`(') !== 1
            || substr_count($definition, $end) !== 1
            || ! str_contains($definition, 'INSERT INTO tmp_company_occ_items')) {
            throw new RuntimeException('Unexpected SQL structure in rpt_company_occupancy.');
        }

        return substr($definition, 0, strpos($definition, $end))."\nEND";
    }

    private function updateMenuAndMetadata($db, bool $rollback): void
    {
        $db->table('report_definitions')->where('code', 'SALESPERSON_REVENUE_SUMMARY')->update([
            'name' => $rollback ? 'Báo cáo tổng hợp doanh thu theo người bán' : 'Báo cáo doanh thu theo người bán',
            'show_in_menu' => 1,
            'is_active' => 1,
            'updated_at' => now(),
        ]);

        $db->table('report_definitions')->where('code', 'SALESPERSON_REVENUE_DETAIL')->update([
            'show_in_menu' => $rollback ? 1 : 0,
            'is_active' => 1,
            'updated_at' => now(),
        ]);

        if (! $rollback) {
            $summaryFields = [
                ['name' => 'SalesPersonCode', 'type' => 'string', 'nullable' => true],
                ['name' => 'SalesPersonName', 'type' => 'string', 'nullable' => true],
                ['name' => 'OccupancyRate', 'type' => 'number', 'nullable' => true],
                ['name' => 'RoomNights', 'type' => 'number', 'nullable' => true],
                ['name' => 'FocRoomNights', 'type' => 'number', 'nullable' => true],
                ['name' => 'HuRoomNights', 'type' => 'number', 'nullable' => true],
                ['name' => 'GuestQty', 'type' => 'number', 'nullable' => true],
                ['name' => 'RoomAvailable', 'type' => 'number', 'nullable' => true],
                ['name' => 'ActualADR', 'type' => 'number', 'nullable' => true],
                ['name' => 'RackADR', 'type' => 'number', 'nullable' => true],
                ['name' => 'TotalByDate', 'type' => 'number', 'nullable' => true],
                ['name' => 'OriginalAmount', 'type' => 'number', 'nullable' => true],
                ['name' => 'RoomRevenue', 'type' => 'number', 'nullable' => true],
                ['name' => 'FbRevenue', 'type' => 'number', 'nullable' => true],
                ['name' => 'OtherRevenue', 'type' => 'number', 'nullable' => true],
                ['name' => 'TotalRevenue', 'type' => 'number', 'nullable' => true],
                ['name' => 'RevWithoutTax', 'type' => 'number', 'nullable' => true],
            ];
            $db->table('report_data_sources')->where('object_name', 'rpt_salesperson_revenue_summary')->update([
                'field_schema' => json_encode($summaryFields, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);

            $detailFields = [
                ['name' => 'BookingId', 'type' => 'number', 'nullable' => true],
                ['name' => 'BookingCode', 'type' => 'string', 'nullable' => true],
                ['name' => 'BookingName', 'type' => 'string', 'nullable' => true],
                ['name' => 'CompanyName', 'type' => 'string', 'nullable' => true],
                ['name' => 'MarketSegment', 'type' => 'string', 'nullable' => true],
                ['name' => 'ArrivalDate', 'type' => 'string', 'nullable' => true],
                ['name' => 'DepartureDate', 'type' => 'string', 'nullable' => true],
                ['name' => 'RoomNights', 'type' => 'number', 'nullable' => true],
                ['name' => 'FocRoomNights', 'type' => 'number', 'nullable' => true],
                ['name' => 'HuRoomNights', 'type' => 'number', 'nullable' => true],
                ['name' => 'GuestQty', 'type' => 'number', 'nullable' => true],
                ['name' => 'Adults', 'type' => 'number', 'nullable' => true],
                ['name' => 'Children', 'type' => 'number', 'nullable' => true],
                ['name' => 'UserCreated', 'type' => 'string', 'nullable' => true],
                ['name' => 'RackADR', 'type' => 'number', 'nullable' => true],
                ['name' => 'ActualADR', 'type' => 'number', 'nullable' => true],
                ['name' => 'ArrOriginal', 'type' => 'number', 'nullable' => true],
                ['name' => 'Arr', 'type' => 'number', 'nullable' => true],
                ['name' => 'OriginalAmount', 'type' => 'number', 'nullable' => true],
                ['name' => 'TotalByDate', 'type' => 'number', 'nullable' => true],
                ['name' => 'RoomRevenue', 'type' => 'number', 'nullable' => true],
                ['name' => 'FbRevenue', 'type' => 'number', 'nullable' => true],
                ['name' => 'OtherRevenue', 'type' => 'number', 'nullable' => true],
                ['name' => 'TotalRevenue', 'type' => 'number', 'nullable' => true],
                ['name' => 'SalesPersonCode', 'type' => 'string', 'nullable' => true],
                ['name' => 'SalesPersonName', 'type' => 'string', 'nullable' => true],
            ];
            $db->table('report_data_sources')->where('object_name', 'rpt_salesperson_revenue_detail')->update([
                'field_schema' => json_encode($detailFields, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);
        }
    }

    private function updateTemplates($db, bool $rollback): void
    {
        if ($rollback) {
            return;
        }

        $map = [
            'COMPANY_OCCUPANCY_REFERENCE' => 'company_occupancy_reference.php',
            'COMPANY_OCCUPANCY_DETAIL_REFERENCE' => 'company_occupancy_detail_reference.php',
            'SALESPERSON_REVENUE_SUMMARY_REFERENCE' => 'salesperson_revenue_summary_reference.php',
            'SALESPERSON_REVENUE_DETAIL_REFERENCE' => 'salesperson_revenue_detail_reference.php',
        ];

        foreach ($map as $reportCode => $file) {
            $tpl = $db->table('templates')->where('report', $reportCode)->first();
            if (! $tpl) {
                continue;
            }
            $def = (require database_path('report_templates/'.$file))->definition();
            $payload = [
                'content_json' => json_encode($def['content_json'], JSON_UNESCAPED_UNICODE),
                'content_html' => $def['content_html'],
                'css' => $def['css'],
                'updated_at' => now(),
            ];
            if ($reportCode === 'SALESPERSON_REVENUE_SUMMARY_REFERENCE') {
                $payload['name'] = 'Báo cáo doanh thu theo người bán';
            }
            $db->table('templates')->where('id', $tpl->id)->update($payload);
        }
    }

    private function companyOccupancyProcedureUp(): string
    {
        return <<<'SQL'
CREATE PROCEDURE `rpt_company_occupancy`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_area VARCHAR(50),
    IN p_company VARCHAR(50),
    IN p_segment VARCHAR(50),
    IN p_user_sale VARCHAR(50),
    IN p_group_by VARCHAR(30),
    IN p_include_breakfast TINYINT
)
    READS SQL DATA
BEGIN
    DECLARE v_from DATE DEFAULT COALESCE(p_from_date, CURRENT_DATE());
    DECLARE v_to DATE DEFAULT COALESCE(p_to_date, COALESCE(p_from_date, CURRENT_DATE()));
    DECLARE v_system_date DATE DEFAULT NULL;
    DECLARE v_operation_date DATE DEFAULT NULL;
    DECLARE v_date DATE DEFAULT NULL;
    DECLARE v_total_rooms INT DEFAULT 1;
    DECLARE v_capacity INT DEFAULT 1;
    DECLARE v_group_by VARCHAR(30) DEFAULT 'none';
    DECLARE v_avg_include_other TINYINT DEFAULT 1;
    DECLARE v_er_codes TEXT DEFAULT 'ER';
    DECLARE v_has_snap INT DEFAULT 0;
    DECLARE v_ooo_count INT DEFAULT 0;

    IF v_to < v_from THEN SET v_to = v_from; END IF;
    SELECT CAST(value AS DATE) INTO v_operation_date FROM hotel_configs WHERE LOWER(name) = 'operationdate' AND value <> '' LIMIT 1;
    IF v_operation_date IS NOT NULL AND v_from < v_operation_date THEN SET v_from = v_operation_date; END IF;
    SELECT CAST(value AS DATE) INTO v_system_date FROM hotel_configs WHERE LOWER(name) = 'systemdate' AND value <> '' LIMIT 1;
    IF v_system_date IS NULL THEN SELECT DATE(system_date) INTO v_system_date FROM system_date_rolls ORDER BY id DESC LIMIT 1; END IF;
    IF v_system_date IS NULL THEN SET v_system_date = CURRENT_DATE(); END IF;
    SET v_group_by = LOWER(COALESCE(NULLIF(p_group_by, ''), 'none'));
    IF v_group_by = 'company' THEN SET v_group_by = 'none'; END IF;
    IF v_group_by = 'market' THEN SET v_group_by = 'marketsegment'; END IF;
    IF v_group_by = 'source' THEN SET v_group_by = 'sourcecode'; END IF;
    IF v_group_by = 'day_market' THEN SET v_group_by = 'daysegment'; END IF;
    IF v_group_by = 'day_source' THEN SET v_group_by = 'daysourcecode'; END IF;
    SELECT COALESCE(NULLIF(value, ''), 'ER') INTO v_er_codes FROM hotel_configs WHERE LOWER(name) = 'revenueer' LIMIT 1;
    SELECT CASE WHEN LOWER(COALESCE(value, '1')) IN ('0', 'false', 'no') THEN 0 ELSE 1 END INTO v_avg_include_other FROM hotel_configs WHERE LOWER(name) = 'averageroomrateincludedothersroomrevenue' LIMIT 1;

    SELECT COUNT(*) INTO v_total_rooms FROM rooms WHERE COALESCE(is_internal, 0) = 0 AND room_number NOT LIKE '0%';
    IF v_total_rooms < 1 THEN SET v_total_rooms = 1; END IF;

    DROP TEMPORARY TABLE IF EXISTS tmp_company_occ_calendar;
    CREATE TEMPORARY TABLE tmp_company_occ_calendar (
        activity_date DATE PRIMARY KEY,
        room_available INT NOT NULL,
        avg_include_other TINYINT NOT NULL,
        has_snapshot TINYINT NOT NULL DEFAULT 0
    );
    SET v_date = v_from;
    WHILE v_date <= v_to DO
        SET v_has_snap = 0;
        IF v_date < v_system_date THEN
            SELECT COUNT(*) INTO v_has_snap
              FROM night_audit_company_occupancy_daily_snapshots d
             WHERE d.snapshot_date = v_date;
        END IF;

        IF v_has_snap > 0 THEN
            INSERT INTO tmp_company_occ_calendar (activity_date, room_available, avg_include_other, has_snapshot)
            SELECT v_date, d.room_available, d.average_room_rate_include_other_revenue, 1
              FROM night_audit_company_occupancy_daily_snapshots d
             WHERE d.snapshot_date = v_date
             LIMIT 1;
        ELSE
            SELECT COUNT(DISTINCT rl.room_number) INTO v_ooo_count
              FROM room_locks rl
              INNER JOIN rooms rm ON rm.room_number = rl.room_number
             WHERE COALESCE(rm.is_internal, 0) = 0
               AND rm.room_number NOT LIKE '0%'
               AND UPPER(COALESCE(rl.lock_type, 'OOO')) = 'OOO'
               AND v_date BETWEEN DATE(rl.start_date) AND DATE(rl.end_date)
               AND (
                   COALESCE(rl.is_active, 1) = 1
                   OR (
                       COALESCE(rl.is_active, 0) = 2
                       AND LOWER(COALESCE(rl.status, '')) = 'done'
                       AND LOWER(COALESCE(rl.unlock_username, '')) = 'system'
                   )
               );
            INSERT INTO tmp_company_occ_calendar (activity_date, room_available, avg_include_other, has_snapshot)
            VALUES (v_date, GREATEST(v_total_rooms - COALESCE(v_ooo_count, 0), 0), v_avg_include_other, 0);
        END IF;
        SET v_date = DATE_ADD(v_date, INTERVAL 1 DAY);
    END WHILE;
    SELECT COALESCE(SUM(room_available), 1) INTO v_capacity FROM tmp_company_occ_calendar;
    IF v_capacity < 1 THEN SET v_capacity = 1; END IF;

    DROP TEMPORARY TABLE IF EXISTS tmp_company_occ_items;
    CREATE TEMPORARY TABLE tmp_company_occ_items (
        BookingId BIGINT, CompanyCode VARCHAR(80), CompanyName VARCHAR(255), MarketCode VARCHAR(80), MarketName VARCHAR(255),
        SourceCode VARCHAR(80), SourceName VARCHAR(255), UserSale VARCHAR(100), AreaCodes VARCHAR(500), ActivityDate DATE,
        RoomQty INT, GuestQty INT, RoomNight INT, GuestNight INT, FocRoomNights INT, HuRoomNights INT,
        RoomRevenue DECIMAL(18,4), ExtraBedRevenue DECIMAL(18,4), ExtraRollawayRevenue DECIMAL(18,4), FbRevenue DECIMAL(18,4), OtherRevenue DECIMAL(18,4),
        TotalByDate DECIMAL(18,4), OriginalTotal DECIMAL(18,4), RoomAvailable INT, AvgIncludeOther TINYINT
    );

    -- Ngày quá khứ đã có Night Audit snapshot
    INSERT INTO tmp_company_occ_items
    SELECT s.booking_id, COALESCE(s.company_code, 'WALKIN'), COALESCE(NULLIF(s.company_name, ''), 'KHÁCH LẺ'),
           COALESCE(s.market_code, ''), COALESCE(s.market_name, ''), COALESCE(s.source_code, ''), COALESCE(s.source_name, ''), COALESCE(s.user_sale, ''), COALESCE(s.area_codes, ''),
           s.snapshot_date, s.room_qty, s.guest_qty, s.room_night, s.guest_night, s.foc_room_nights, s.hu_room_nights,
           s.room_revenue - CASE WHEN COALESCE(p_include_breakfast, 1) = 0 THEN s.breakfast_revenue ELSE 0 END,
           s.extra_bed_revenue, s.extra_rollaway_revenue, s.fb_revenue, s.other_revenue,
           s.total_by_date - CASE WHEN COALESCE(p_include_breakfast, 1) = 0 THEN s.breakfast_revenue ELSE 0 END,
           s.original_total,
           d.room_available, d.average_room_rate_include_other_revenue
      FROM (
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
      INNER JOIN night_audit_company_occupancy_daily_snapshots d ON d.snapshot_date = s.snapshot_date
     WHERE s.snapshot_date BETWEEN v_from AND LEAST(v_to, DATE_SUB(v_system_date, INTERVAL 1 DAY))
       AND (COALESCE(p_company, '') IN ('', '0') OR CAST(s.company_id AS CHAR) = p_company OR s.company_code COLLATE utf8mb4_unicode_ci = p_company)
       AND (COALESCE(p_segment, '') IN ('', '0') OR CAST(s.market_id AS CHAR) = p_segment OR s.market_code COLLATE utf8mb4_unicode_ci = p_segment)
       AND (COALESCE(p_user_sale, '') = '' OR s.user_sale COLLATE utf8mb4_unicode_ci = p_user_sale)
       AND (COALESCE(p_area, '') IN ('', '0') OR FIND_IN_SET(p_area COLLATE utf8mb4_unicode_ci, s.area_codes COLLATE utf8mb4_unicode_ci));

    -- Hôm nay / tương lai VÀ ngày quá khứ chưa có snapshot (fallback func_054 BLOCK 1):
    -- - Ngày quá khứ chưa có snapshot: chỉ lấy bill đã post (không lấy tiền dự kiến).
    -- - Hôm nay / tương lai: bill đã post + tiền dự kiến (dùng COALESCE(br.CheckoutDate, br.departure_date)).
    BEGIN
        DECLARE v_live_rev_codes TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'RM';
        DECLARE v_live_er_codes TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'ER';
        DECLARE v_live_foc_cp TINYINT DEFAULT 0;
        DECLARE v_live_cnt INT DEFAULT 0;

        SELECT COALESCE(NULLIF(REPLACE(UPPER(TRIM(COALESCE(value, ''))), ' ', ''), ''), 'RM') INTO v_live_rev_codes FROM hotel_configs WHERE LOWER(name) = 'revenue' LIMIT 1;
        SELECT COALESCE(NULLIF(REPLACE(UPPER(TRIM(COALESCE(value, ''))), ' ', ''), ''), 'ER') INTO v_live_er_codes FROM hotel_configs WHERE LOWER(name) = 'revenueer' LIMIT 1;
        SELECT CASE WHEN LOWER(TRIM(COALESCE(value, ''))) IN ('1', 'true', 'yes', 'on') THEN 1 ELSE 0 END INTO v_live_foc_cp FROM hotel_configs WHERE LOWER(name) = 'focbaogomcompliment' LIMIT 1;

        DROP TEMPORARY TABLE IF EXISTS tmp_co_live_cal;
        CREATE TEMPORARY TABLE tmp_co_live_cal (activity_date DATE PRIMARY KEY);
        INSERT INTO tmp_co_live_cal
        SELECT activity_date FROM tmp_company_occ_calendar WHERE has_snapshot = 0;

        SELECT COUNT(*) INTO v_live_cnt FROM tmp_co_live_cal;

        IF v_live_cnt > 0 THEN
            DROP TEMPORARY TABLE IF EXISTS tmp_co_live_bills;
            CREATE TEMPORARY TABLE tmp_co_live_bills AS
            SELECT x.*,
                   CASE WHEN x.service_code <> 'EB' AND FIND_IN_SET(x.service_code, v_live_er_codes) = 0 AND FIND_IN_SET(x.service_code, v_live_rev_codes) > 0 THEN 1 ELSE 0 END AS is_room,
                   CASE WHEN x.service_code <> 'EB' AND FIND_IN_SET(x.service_code, v_live_er_codes) > 0 THEN 1 ELSE 0 END AS is_er
              FROM (
                SELECT sb.Ma AS bill_id, DATE(COALESCE(rnb.date, sb.Date)) AS activity_date,
                       b.id AS booking_id, br.id AS booking_room_id, br.room_class_id, r.area,
                       CONVERT(UPPER(TRIM(COALESCE(sb.ServiceId, ''))) USING utf8mb4) COLLATE utf8mb4_unicode_ci AS service_code,
                       UPPER(TRIM(COALESCE(sb.DepartmentId, ''))) AS department,
                       COALESCE(sb.Amount, 0) AS amount,
                       CASE WHEN rnb.bill_id IS NOT NULL THEN 1 ELSE 0 END AS has_rnb,
                       rnb.is_room_night, UPPER(COALESCE(rnb.rate_code, '')) AS rnb_rate_code, rnb.rate AS rnb_rate,
                       COALESCE(rnb.adult, br.adults, 0) + COALESCE(rnb.child, br.children_qty, 0) AS guests,
                       COALESCE(br.adults, 0) + COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0) AS room_guests,
                       COALESCE(NULLIF(rnb.breakfast_amount, 0), (SELECT SUM(d.Amount) FROM service_bill_details d WHERE d.BillServiceId = sb.Ma AND UPPER(TRIM(d.ServiceId)) = 'BF'), 0) AS breakfast,
                       (SELECT SUM(COALESCE(d.OriginalAmount, d.DetailBillOriginalAmount, d.Amount)) FROM service_bill_details d
                         WHERE d.BillServiceId = sb.Ma
                           AND (UPPER(TRIM(d.ServiceId)) = 'EB'
                                OR FIND_IN_SET(CONVERT(UPPER(TRIM(d.ServiceId)) USING utf8mb4) COLLATE utf8mb4_unicode_ci, v_live_rev_codes) > 0
                                OR FIND_IN_SET(CONVERT(UPPER(TRIM(d.ServiceId)) USING utf8mb4) COLLATE utf8mb4_unicode_ci, v_live_er_codes) > 0)) AS original
                  FROM service_bills sb
                  LEFT JOIN room_night_bills rnb ON rnb.bill_id = sb.Ma
                  INNER JOIN tmp_co_live_cal cal_b ON cal_b.activity_date = DATE(COALESCE(rnb.date, sb.Date))
                  LEFT JOIN booking_rooms br ON br.id = COALESCE(
                      NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0'),
                      NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0')
                  )
                  LEFT JOIN bookings b ON b.id = COALESCE(br.booking_id, NULLIF(sb.RegisterID2, 0), sb.RegisterId1)
                  LEFT JOIN registration_statuses rs ON rs.booking_status_id = b.registration_status_id
                  LEFT JOIN registration_statuses rs_legacy ON rs.id IS NULL AND rs_legacy.id = b.registration_status_id
                  LEFT JOIN rooms r ON r.room_number = br.room_number
                 WHERE COALESCE(sb.Edit, 0) = 0 AND COALESCE(sb.Status, 1) <> 3
                   AND b.id IS NOT NULL AND b.deleted_at IS NULL AND b.status NOT IN (3, 4)
                   AND COALESCE(rs.is_availability, rs_legacy.is_availability, 1) = 1
                   AND COALESCE(r.is_internal, 0) = 0 AND (r.room_number IS NULL OR r.room_number NOT LIKE '0%')
              ) x;

            DROP TEMPORARY TABLE IF EXISTS tmp_co_live_posted;
            CREATE TEMPORARY TABLE tmp_co_live_posted AS
            SELECT booking_room_id, activity_date,
                   MAX(CASE WHEN service_code = 'RM' AND (
                        (has_rnb = 1 AND COALESCE(is_room_night, 1) = 1)
                        OR (has_rnb = 0 AND NOT EXISTS (
                            SELECT 1 FROM service_bills sb2
                            INNER JOIN room_night_bills rnb2 ON rnb2.bill_id = sb2.Ma
                             WHERE COALESCE(NULLIF(NULLIF(TRIM(COALESCE(sb2.RentalRoomId2, '')), ''), '0'), NULLIF(NULLIF(TRIM(COALESCE(sb2.RentalRoomId1, '')), ''), '0')) = tmp_co_live_bills.booking_room_id
                               AND DATE(rnb2.date) = tmp_co_live_bills.activity_date
                               AND COALESCE(sb2.Edit, 0) = 0 AND COALESCE(sb2.Status, 1) <> 3
                               AND COALESCE(rnb2.is_room_night, 0) = 1
                        ))
                        OR EXISTS (SELECT 1 FROM booking_rooms brd WHERE brd.id = tmp_co_live_bills.booking_room_id AND COALESCE(brd.is_day_use, 0) = 1)
                   ) THEN 1 ELSE 0 END) AS has_rm,
                   MAX(CASE WHEN service_code = 'EB' THEN 1 ELSE 0 END) AS has_eb
              FROM tmp_co_live_bills
             WHERE booking_room_id IS NOT NULL
             GROUP BY booking_room_id, activity_date;

            DROP TEMPORARY TABLE IF EXISTS tmp_co_live;
            CREATE TEMPORARY TABLE tmp_co_live (
                booking_id BIGINT, booking_room_id VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci, activity_date DATE,
                area VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci, room_class_id BIGINT,
                room_night INT, guest_night INT, room_guests INT, foc INT, hu INT,
                room_revenue DECIMAL(18,4), breakfast DECIMAL(18,4), extra_bed DECIMAL(18,4), extra_rollaway DECIMAL(18,4),
                fb DECIMAL(18,4), other DECIMAL(18,4), original DECIMAL(18,4)
            );

            -- Bill đã post (áp dụng cho cả ngày quá khứ thiếu snapshot và hôm nay/tương lai)
            INSERT INTO tmp_co_live
            SELECT y.booking_id, y.booking_room_id, y.activity_date, y.area, y.room_class_id,
                   y.is_night, y.is_night * y.guests, y.room_guests,
                   CASE WHEN y.is_night = 1 AND y.rnb_rate_code <> 'HU'
                             AND (y.rnb_rate_code LIKE 'FOC%' OR (v_live_foc_cp = 1 AND y.rnb_rate_code = 'CP') OR COALESCE(y.rnb_rate, y.amount) = 0) THEN 1 ELSE 0 END,
                   CASE WHEN y.is_night = 1 AND y.rnb_rate_code = 'HU' THEN 1 ELSE 0 END,
                   CASE WHEN y.department <> 'FB' AND y.is_room = 1 THEN y.amount ELSE 0 END,
                   CASE WHEN y.department <> 'FB' AND y.is_room = 1 THEN y.breakfast ELSE 0 END,
                   CASE WHEN y.department <> 'FB' AND y.is_room = 0 AND y.service_code = 'EB' THEN y.amount ELSE 0 END,
                   CASE WHEN y.department <> 'FB' AND y.is_room = 0 AND y.is_er = 1 THEN y.amount ELSE 0 END,
                   CASE WHEN y.department = 'FB' THEN y.amount ELSE 0 END,
                   CASE WHEN y.department <> 'FB' AND y.is_room = 0 AND y.service_code <> 'EB' AND y.is_er = 0 THEN y.amount ELSE 0 END,
                   CASE WHEN y.department <> 'FB' AND y.is_room = 1 THEN COALESCE(NULLIF(y.original, 0), y.amount) ELSE 0 END
              FROM (
                SELECT t.*,
                       CASE WHEN t.is_room = 1 AND (
                           (t.has_rnb = 1 AND COALESCE(t.is_room_night, 1) = 1)
                           OR (t.has_rnb = 0 AND t.service_code = 'RM' AND NOT EXISTS (
                               SELECT 1 FROM service_bills sb2
                               INNER JOIN room_night_bills rnb2 ON rnb2.bill_id = sb2.Ma
                                WHERE COALESCE(NULLIF(NULLIF(TRIM(COALESCE(sb2.RentalRoomId2, '')), ''), '0'), NULLIF(NULLIF(TRIM(COALESCE(sb2.RentalRoomId1, '')), ''), '0')) = t.booking_room_id
                                  AND DATE(rnb2.date) = t.activity_date
                                  AND COALESCE(sb2.Edit, 0) = 0 AND COALESCE(sb2.Status, 1) <> 3
                                  AND COALESCE(rnb2.is_room_night, 0) = 1
                           ))
                       ) THEN 1 ELSE 0 END AS is_night
                  FROM tmp_co_live_bills t
              ) y;

            -- Tiền dự kiến: CHỈ áp dụng cho hôm nay / tương lai (cal.activity_date >= v_system_date)
            INSERT INTO tmp_co_live
            SELECT e.booking_id, e.booking_room_id, e.activity_date, e.area, e.room_class_id,
                   e.rm_part, e.rm_part * e.guests, e.room_guests,
                   CASE WHEN e.rm_part = 1 AND e.rate_code <> 'HU' AND (e.rate_code LIKE 'FOC%' OR (v_live_foc_cp = 1 AND e.rate_code = 'CP') OR e.rm_price = 0) THEN 1 ELSE 0 END,
                   CASE WHEN e.rm_part = 1 AND e.rate_code = 'HU' THEN 1 ELSE 0 END,
                   e.rm_part * e.rm_price, e.rm_part * e.bf_amt,
                   e.eb_part * e.eb_price, e.er_amt, e.fb_amt, e.oth_amt,
                   e.rm_part * e.rm_price
              FROM (
                SELECT br.booking_id, br.id AS booking_room_id, cal.activity_date, r.area, br.room_class_id,
                       CASE WHEN COALESCE(f.has_rm, 0) = 0 THEN 1 ELSE 0 END AS rm_part,
                       CASE WHEN COALESCE(f.has_eb, 0) = 0 THEN 1 ELSE 0 END AS eb_part,
                       UPPER(COALESCE(br.rate_code, '')) AS rate_code,
                       COALESCE(br.adults, 0) + COALESCE(br.children_qty, 0) AS guests,
                       COALESCE(br.adults, 0) + COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0) AS room_guests,
                       COALESCE(ps.rm_amt, CASE WHEN UPPER(COALESCE(br.rate_code, '')) IN ('FOC', 'HU') THEN 0 ELSE COALESCE(br.rate, 0) END) AS rm_price,
                       COALESCE(ps.bf_amt, 0) AS bf_amt,
                       COALESCE(ps.eb_amt, COALESCE(br.extra_bed_rate, 0) * COALESCE(br.extra_bed_qty, 0)) AS eb_price,
                       COALESCE(ps.er_amt, 0) AS er_amt, COALESCE(ps.fb_amt, 0) AS fb_amt, COALESCE(ps.oth_amt, 0) AS oth_amt
                  FROM booking_rooms br
                  INNER JOIN bookings b ON b.id = br.booking_id
                  LEFT JOIN rooms r ON r.room_number = br.room_number
                  INNER JOIN tmp_co_live_cal cal ON cal.activity_date >= v_system_date
                        AND br.arrival_date <= cal.activity_date
                        AND (
                            COALESCE(br.CheckoutDate, br.departure_date) > cal.activity_date
                            OR (
                                br.arrival_date = COALESCE(br.CheckoutDate, br.departure_date)
                                AND COALESCE(br.is_day_use, 0) = 1
                                AND cal.activity_date = br.arrival_date
                            )
                        )
                  LEFT JOIN tmp_co_live_posted f ON f.booking_room_id = br.id AND f.activity_date = cal.activity_date
                  LEFT JOIN (
                    SELECT s.booking_room_id, s.svc_date,
                           SUM(CASE WHEN s.code = 'RM' THEN s.amount END) AS rm_amt,
                           SUM(CASE WHEN s.code = 'BF' THEN s.amount ELSE 0 END) AS bf_amt,
                           SUM(CASE WHEN s.code = 'EB' THEN s.amount END) AS eb_amt,
                           SUM(CASE WHEN s.is_posted = 0 AND s.code <> 'EB' AND FIND_IN_SET(s.code, v_live_er_codes) > 0 THEN s.amount ELSE 0 END) AS er_amt,
                           SUM(CASE WHEN s.is_posted = 0 AND s.department = 'FB' THEN s.amount ELSE 0 END) AS fb_amt,
                           SUM(CASE WHEN s.is_posted = 0 AND s.department <> 'FB' AND s.code NOT IN ('RM', 'BF', 'EB') AND FIND_IN_SET(s.code, v_live_er_codes) = 0 THEN s.amount ELSE 0 END) AS oth_amt
                      FROM (
                        SELECT brs.booking_room_id, DATE(brs.service_date) AS svc_date,
                               COALESCE(brs.is_posted, 0) AS is_posted,
                               CONVERT(UPPER(TRIM(COALESCE(brs.service_code, ''))) USING utf8mb4) COLLATE utf8mb4_unicode_ci AS code,
                               UPPER(COALESCE(brs.department, '')) AS department,
                               COALESCE(brs.total_amount, brs.quantity * brs.rate, 0) AS amount
                          FROM booking_room_services brs
                         WHERE brs.deleted_at IS NULL
                           AND (COALESCE(brs.is_posted, 0) = 0 OR UPPER(TRIM(COALESCE(brs.service_code, ''))) IN ('RM', 'BF', 'EB'))
                           AND DATE(brs.service_date) BETWEEN GREATEST(v_from, v_system_date) AND v_to
                      ) s
                     GROUP BY s.booking_room_id, s.svc_date
                  ) ps ON ps.booking_room_id = br.id AND ps.svc_date = cal.activity_date
                 WHERE b.deleted_at IS NULL AND br.deleted_at IS NULL AND b.status NOT IN (3, 4) AND br.status NOT IN (3, 100)
                   AND COALESCE((SELECT COALESCE(rs.is_availability, 1) FROM registration_statuses rs WHERE rs.booking_status_id = b.registration_status_id LIMIT 1),
                                (SELECT COALESCE(rs2.is_availability, 1) FROM registration_statuses rs2 WHERE rs2.id = b.registration_status_id LIMIT 1), 1) = 1
                   AND COALESCE(r.is_internal, 0) = 0 AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
              ) e;

            INSERT INTO tmp_company_occ_items
            SELECT b.id, COALESCE(c.code, 'WALKIN'), COALESCE(NULLIF(c.name, ''), 'KHÁCH LẺ'), COALESCE(m.code, ''), COALESCE(m.name, ''),
                   COALESCE(cs.code, ''), COALESCE(cs.name, ''), COALESCE(NULLIF(b.sales_person, ''), b.created_by, ''), COALESCE(x.area, ''), x.activity_date,
                   CASE WHEN x.room_night > 0 THEN 1 ELSE 0 END, CASE WHEN x.room_night > 0 THEN x.room_guests ELSE 0 END,
                   x.room_night, x.guest_night, x.foc, x.hu,
                   x.room_revenue - CASE WHEN COALESCE(p_include_breakfast, 1) = 0 THEN x.breakfast ELSE 0 END,
                   x.extra_bed, x.extra_rollaway, x.fb, x.other,
                   x.room_revenue - CASE WHEN COALESCE(p_include_breakfast, 1) = 0 THEN x.breakfast ELSE 0 END,
                   x.original, cal.room_available, cal.avg_include_other
              FROM (
                SELECT booking_id, booking_room_id, activity_date, MAX(area) AS area, MAX(room_guests) AS room_guests,
                       SUM(room_night) AS room_night, SUM(guest_night) AS guest_night, SUM(foc) AS foc, SUM(hu) AS hu,
                       SUM(room_revenue) AS room_revenue, SUM(breakfast) AS breakfast, SUM(extra_bed) AS extra_bed, SUM(extra_rollaway) AS extra_rollaway,
                       SUM(fb) AS fb, SUM(other) AS other, SUM(original) AS original
                  FROM tmp_co_live
                 GROUP BY booking_id, booking_room_id, activity_date
              ) x
              INNER JOIN bookings b ON b.id = x.booking_id
              INNER JOIN tmp_company_occ_calendar cal ON cal.activity_date = x.activity_date
              LEFT JOIN companies c ON c.id = b.company_id
              LEFT JOIN markets m ON m.id = b.market_id
              LEFT JOIN customer_sources cs ON cs.id = b.customer_source_id
             WHERE (COALESCE(p_company, '') IN ('', '0') OR CAST(b.company_id AS CHAR) = p_company OR c.code COLLATE utf8mb4_unicode_ci = p_company)
               AND (COALESCE(p_segment, '') IN ('', '0') OR CAST(b.market_id AS CHAR) = p_segment OR m.code COLLATE utf8mb4_unicode_ci = p_segment)
               AND (COALESCE(p_user_sale, '') = '' OR b.sales_person COLLATE utf8mb4_unicode_ci = p_user_sale OR b.created_by COLLATE utf8mb4_unicode_ci = p_user_sale)
               AND (COALESCE(p_area, '') IN ('', '0') OR x.area COLLATE utf8mb4_unicode_ci = p_area);

            DROP TEMPORARY TABLE IF EXISTS tmp_co_live;
            DROP TEMPORARY TABLE IF EXISTS tmp_co_live_posted;
            DROP TEMPORARY TABLE IF EXISTS tmp_co_live_bills;
        END IF;

        DROP TEMPORARY TABLE IF EXISTS tmp_co_live_cal;
    END;

    DROP TEMPORARY TABLE IF EXISTS tmp_company_occ_days;
    CREATE TEMPORARY TABLE tmp_company_occ_days AS
    SELECT BookingId, CompanyCode, CompanyName, MarketCode, MarketName, SourceCode, SourceName, UserSale, AreaCodes, ActivityDate,
           SUM(RoomQty) RoomQty, SUM(GuestQty) GuestQty, SUM(RoomNight) RoomNight, SUM(GuestNight) GuestNight,
           SUM(FocRoomNights) FocRoomNights, SUM(HuRoomNights) HuRoomNights, SUM(RoomRevenue) RoomRevenue,
           SUM(ExtraBedRevenue) ExtraBedRevenue, SUM(ExtraRollawayRevenue) ExtraRollawayRevenue, SUM(FbRevenue) FbRevenue, SUM(OtherRevenue) OtherRevenue,
           SUM(TotalByDate) TotalByDate, SUM(OriginalTotal) OriginalTotal, MAX(RoomAvailable) RoomAvailable, MAX(AvgIncludeOther) AvgIncludeOther
      FROM tmp_company_occ_items
     GROUP BY BookingId, CompanyCode, CompanyName, MarketCode, MarketName, SourceCode, SourceName, UserSale, AreaCodes, ActivityDate;

    DROP TEMPORARY TABLE IF EXISTS tmp_company_occ_rows;
    CREATE TEMPORARY TABLE tmp_company_occ_rows AS
    SELECT d.*,
           CASE v_group_by
             WHEN 'date' THEN DATE_FORMAT(d.ActivityDate, '%Y-%m-%d')
             WHEN 'marketsegment' THEN CONCAT('M:', COALESCE(NULLIF(d.MarketCode, ''), 'UNKNOWN'))
             WHEN 'sourcecode' THEN CONCAT('S:', COALESCE(NULLIF(d.SourceCode, ''), 'UNKNOWN'))
             WHEN 'daysegment' THEN CONCAT(DATE_FORMAT(d.ActivityDate, '%Y-%m-%d'), '|M:', COALESCE(NULLIF(d.MarketCode, ''), 'UNKNOWN'))
             WHEN 'daysourcecode' THEN CONCAT(DATE_FORMAT(d.ActivityDate, '%Y-%m-%d'), '|S:', COALESCE(NULLIF(d.SourceCode, ''), 'UNKNOWN'))
             ELSE '__none__'
           END GroupHeaderId,
           CASE v_group_by
             WHEN 'date' THEN CONCAT('Ngày: ', DATE_FORMAT(d.ActivityDate, '%d-%m-%Y'))
             WHEN 'marketsegment' THEN CONCAT('Thị trường: ', COALESCE(NULLIF(d.MarketName, ''), d.MarketCode, 'Không xác định'))
             WHEN 'sourcecode' THEN CONCAT('Nguồn khách: ', COALESCE(NULLIF(d.SourceName, ''), d.SourceCode, 'Không xác định'))
             WHEN 'daysegment' THEN CONCAT('Ngày: ', DATE_FORMAT(d.ActivityDate, '%d-%m-%Y'), ' - Thị trường: ', COALESCE(NULLIF(d.MarketName, ''), d.MarketCode, 'Không xác định'))
             WHEN 'daysourcecode' THEN CONCAT('Ngày: ', DATE_FORMAT(d.ActivityDate, '%d-%m-%Y'), ' - Nguồn khách: ', COALESCE(NULLIF(d.SourceName, ''), d.SourceCode, 'Không xác định'))
             ELSE ''
           END GroupHeader
      FROM tmp_company_occ_days d;

    DROP TEMPORARY TABLE IF EXISTS tmp_company_occ_summary;
    CREATE TEMPORARY TABLE tmp_company_occ_summary AS
    SELECT CompanyCode, CompanyName, GroupHeaderId, GroupHeader,
           SUM(RoomQty) RoomQty, SUM(GuestQty) GuestQty, SUM(RoomNight) RoomNight, SUM(GuestNight) GuestNight,
           SUM(FocRoomNights) FocRoomNights, SUM(HuRoomNights) HuRoomNights, SUM(RoomRevenue) RoomRevenue,
           SUM(ExtraBedRevenue) ExtraBedRevenue, SUM(ExtraRollawayRevenue) ExtraRollawayRevenue, SUM(FbRevenue) FbRevenue, SUM(OtherRevenue) OtherRevenue,
           SUM(TotalByDate) TotalByDate, SUM(OriginalTotal) OriginalTotal, COUNT(DISTINCT BookingId) BookingCount,
           MIN(ActivityDate) ActivityDate, CASE WHEN v_group_by IN ('date', 'daysegment', 'daysourcecode') THEN MAX(RoomAvailable) ELSE v_capacity END RoomAvailable,
           MAX(AvgIncludeOther) AvgIncludeOther
      FROM tmp_company_occ_rows
     GROUP BY CompanyCode, CompanyName, GroupHeaderId, GroupHeader;

    SELECT COALESCE(SUM(RoomRevenue + ExtraBedRevenue + ExtraRollawayRevenue + FbRevenue + OtherRevenue), 0) INTO @total_revenue FROM tmp_company_occ_summary;
    SELECT CompanyCode, CompanyName,
           ROUND(RoomRevenue + ExtraBedRevenue + ExtraRollawayRevenue + FbRevenue + OtherRevenue, 0) TotalRevenue,
           ROUND(CASE WHEN @total_revenue = 0 THEN 0 ELSE (RoomRevenue + ExtraBedRevenue + ExtraRollawayRevenue + FbRevenue + OtherRevenue) * 100 / @total_revenue END, 2) RevenuePercentage,
           ROUND(CASE WHEN RoomNight - HuRoomNights = 0 THEN 0 ELSE (RoomRevenue + ExtraBedRevenue + ExtraRollawayRevenue + CASE WHEN AvgIncludeOther = 1 THEN OtherRevenue ELSE 0 END) / (RoomNight - HuRoomNights) END, 0) AverageRevenue,
           RoomQty, RoomNight, FocRoomNights, HuRoomNights, ROUND(CASE WHEN RoomAvailable = 0 THEN 0 ELSE RoomNight * 100 / RoomAvailable END, 2) OccupancyRate,
           GuestQty, GuestNight,
           ROUND(RoomRevenue + ExtraBedRevenue + ExtraRollawayRevenue, 0) RoomRevenue,
           ROUND(RoomRevenue, 0) RmRevenue,
           ROUND(RoomRevenue + ExtraBedRevenue + ExtraRollawayRevenue, 0) Revenue,
           ROUND(ExtraBedRevenue, 0) ExtraBedRevenue, ROUND(ExtraRollawayRevenue, 0) ExtraRollawayRevenue, ROUND(FbRevenue, 0) FbRevenue, ROUND(OtherRevenue, 0) OtherRevenue,
           ROUND(TotalByDate, 0) TotalByDate, ROUND(OriginalTotal, 0) OriginalTotal,
           ROUND(CASE WHEN RoomNight = 0 THEN 0 ELSE TotalByDate / RoomNight END, 0) ActualADR,
           ROUND(CASE WHEN RoomNight - FocRoomNights - HuRoomNights <= 0 THEN 0 ELSE OriginalTotal / (RoomNight - FocRoomNights - HuRoomNights) END, 0) RackADR,
           v_capacity TotalRoomAvailable, RoomAvailable, BookingCount, DATE_FORMAT(ActivityDate, '%d/%m/%Y') ActivityDate,
           GroupHeader, GroupHeaderId, FocRoomNights Foc, HuRoomNights Hu
      FROM tmp_company_occ_summary
     ORDER BY GroupHeaderId, TotalRevenue DESC, CompanyName ASC;

    DROP TEMPORARY TABLE IF EXISTS tmp_company_occ_summary;
    DROP TEMPORARY TABLE IF EXISTS tmp_company_occ_rows;
    DROP TEMPORARY TABLE IF EXISTS tmp_company_occ_days;
    DROP TEMPORARY TABLE IF EXISTS tmp_company_occ_items;
    DROP TEMPORARY TABLE IF EXISTS tmp_company_occ_calendar;
END
SQL;
    }

    private function companyOccupancyDetailProcedureUp(): string
    {
        return <<<'SQL'
CREATE PROCEDURE `rpt_company_occupancy_detail`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_area VARCHAR(50),
    IN p_company VARCHAR(50),
    IN p_segment VARCHAR(50),
    IN p_user_sale VARCHAR(50),
    IN p_source_code VARCHAR(50)
)
    READS SQL DATA
BEGIN
    DECLARE v_from DATE DEFAULT COALESCE(p_from_date, CURRENT_DATE());
    DECLARE v_to DATE DEFAULT COALESCE(p_to_date, COALESCE(p_from_date, CURRENT_DATE()));
    DECLARE v_system_date DATE DEFAULT NULL;
    DECLARE v_operation_date DATE DEFAULT NULL;
    DECLARE v_date DATE DEFAULT NULL;
    DECLARE v_has_snap INT DEFAULT 0;
    DECLARE v_prefix VARCHAR(50) DEFAULT '';

    IF v_to < v_from THEN SET v_to = v_from; END IF;
    SELECT CAST(value AS DATE) INTO v_operation_date FROM hotel_configs WHERE LOWER(name) = 'operationdate' AND value <> '' LIMIT 1;
    IF v_operation_date IS NOT NULL AND v_from < v_operation_date THEN SET v_from = v_operation_date; END IF;
    SELECT CAST(value AS DATE) INTO v_system_date FROM hotel_configs WHERE LOWER(name) = 'systemdate' AND value <> '' LIMIT 1;
    IF v_system_date IS NULL THEN SELECT DATE(system_date) INTO v_system_date FROM system_date_rolls ORDER BY id DESC LIMIT 1; END IF;
    IF v_system_date IS NULL THEN SET v_system_date = CURRENT_DATE(); END IF;
    SELECT COALESCE(prefix_booking_id, '') INTO v_prefix FROM hotel_settings ORDER BY id LIMIT 1;

    DROP TEMPORARY TABLE IF EXISTS tmp_co_detail_cal;
    CREATE TEMPORARY TABLE tmp_co_detail_cal (activity_date DATE PRIMARY KEY, has_snapshot TINYINT NOT NULL DEFAULT 0);
    SET v_date = v_from;
    WHILE v_date <= v_to DO
        SET v_has_snap = 0;
        IF v_date < v_system_date THEN
            SELECT COUNT(*) INTO v_has_snap
              FROM night_audit_company_occupancy_daily_snapshots d
             WHERE d.snapshot_date = v_date;
        END IF;
        INSERT INTO tmp_co_detail_cal (activity_date, has_snapshot) VALUES (v_date, IF(v_has_snap > 0, 1, 0));
        SET v_date = DATE_ADD(v_date, INTERVAL 1 DAY);
    END WHILE;

    DROP TEMPORARY TABLE IF EXISTS tmp_company_occ_detail;
    CREATE TEMPORARY TABLE tmp_company_occ_detail (
        BookingId BIGINT, BookingCode VARCHAR(80), ReferenceCode VARCHAR(255), CompanyCode VARCHAR(80), CompanyName VARCHAR(255), GuestName VARCHAR(255),
        MarketSegment VARCHAR(255), SourceCode VARCHAR(255), BookingDate DATE, ArrivalDate DATE, DepartureDate DATE, NoOfNight INT, NoOfRoom INT,
        RoomNight INT, GuestNight INT, FocRoomNights INT, HuRoomNights INT,
        RoomRevenue DECIMAL(18,4), ExtraBedRevenue DECIMAL(18,4), ChildSurchargeRevenue DECIMAL(18,4),
        FbRevenue DECIMAL(18,4), OtherRevenue DECIMAL(18,4), TotalByDate DECIMAL(18,4), OriginalTotal DECIMAL(18,4),
        RoomType VARCHAR(500), Nationality VARCHAR(500)
    );

    -- Ngày quá khứ đã có Night Audit snapshot
    INSERT INTO tmp_company_occ_detail
    SELECT s.booking_id, MAX(s.booking_code), MAX(s.reference_code), COALESCE(MAX(s.company_code), 'WALKIN'), COALESCE(NULLIF(MAX(s.company_name), ''), 'KHÁCH LẺ'), MAX(s.booking_name),
           COALESCE(MAX(s.market_name), MAX(s.market_code), ''), COALESCE(MAX(s.source_name), MAX(s.source_code), ''), MAX(s.booking_date), MAX(s.arrival_date), MAX(s.departure_date),
           MAX(GREATEST(0, DATEDIFF(LEAST(s.departure_date, DATE_ADD(v_to, INTERVAL 1 DAY)), GREATEST(s.arrival_date, v_from)))), MAX(s.room_qty),
           SUM(s.room_night), SUM(s.guest_night), SUM(s.foc_room_nights), SUM(s.hu_room_nights),
           SUM(s.room_revenue), SUM(s.extra_bed_revenue), SUM(s.extra_rollaway_revenue), SUM(s.fb_revenue), SUM(s.other_revenue),
           SUM(s.total_by_date), SUM(s.original_total),
           COALESCE(NULLIF(MAX(s.room_types), ''), 'STD'), COALESCE(NULLIF(MAX(s.nationalities), ''), '')
      FROM (
        SELECT s0.snapshot_date, s0.booking_id, s0.booking_code,
               COALESCE(NULLIF(b.external_booking_code, ''), CASE WHEN b.id IS NULL THEN s0.booking_name ELSE b.booking_name END) AS reference_code,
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
      INNER JOIN night_audit_company_occupancy_daily_snapshots d ON d.snapshot_date = s.snapshot_date
     WHERE (COALESCE(p_company, '') IN ('', '0') OR CAST(s.company_id AS CHAR) = p_company OR s.company_code COLLATE utf8mb4_unicode_ci = p_company)
       AND (COALESCE(p_segment, '') IN ('', '0') OR CAST(s.market_id AS CHAR) = p_segment OR s.market_code COLLATE utf8mb4_unicode_ci = p_segment)
       AND (COALESCE(p_user_sale, '') = '' OR s.user_sale COLLATE utf8mb4_unicode_ci = p_user_sale)
       AND (COALESCE(p_source_code, '') IN ('', '0') OR CAST(s.source_id AS CHAR) = p_source_code OR s.source_code COLLATE utf8mb4_unicode_ci = p_source_code)
       AND (COALESCE(p_area, '') IN ('', '0') OR FIND_IN_SET(p_area COLLATE utf8mb4_unicode_ci, s.area_codes COLLATE utf8mb4_unicode_ci))
     GROUP BY s.booking_id;

    -- Hôm nay / tương lai VÀ ngày quá khứ chưa có snapshot
    BEGIN
        DECLARE v_live_rev_codes TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'RM';
        DECLARE v_live_er_codes TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'ER';
        DECLARE v_live_foc_cp TINYINT DEFAULT 0;
        DECLARE v_live_cnt INT DEFAULT 0;

        SELECT COALESCE(NULLIF(REPLACE(UPPER(TRIM(COALESCE(value, ''))), ' ', ''), ''), 'RM') INTO v_live_rev_codes FROM hotel_configs WHERE LOWER(name) = 'revenue' LIMIT 1;
        SELECT COALESCE(NULLIF(REPLACE(UPPER(TRIM(COALESCE(value, ''))), ' ', ''), ''), 'ER') INTO v_live_er_codes FROM hotel_configs WHERE LOWER(name) = 'revenueer' LIMIT 1;
        SELECT CASE WHEN LOWER(TRIM(COALESCE(value, ''))) IN ('1', 'true', 'yes', 'on') THEN 1 ELSE 0 END INTO v_live_foc_cp FROM hotel_configs WHERE LOWER(name) = 'focbaogomcompliment' LIMIT 1;

        DROP TEMPORARY TABLE IF EXISTS tmp_co_live_cal;
        CREATE TEMPORARY TABLE tmp_co_live_cal (activity_date DATE PRIMARY KEY);
        INSERT INTO tmp_co_live_cal
        SELECT activity_date FROM tmp_co_detail_cal WHERE has_snapshot = 0;

        SELECT COUNT(*) INTO v_live_cnt FROM tmp_co_live_cal;

        IF v_live_cnt > 0 THEN
            DROP TEMPORARY TABLE IF EXISTS tmp_co_live_bills;
            CREATE TEMPORARY TABLE tmp_co_live_bills AS
            SELECT x.*,
                   CASE WHEN x.service_code <> 'EB' AND FIND_IN_SET(x.service_code, v_live_er_codes) = 0 AND FIND_IN_SET(x.service_code, v_live_rev_codes) > 0 THEN 1 ELSE 0 END AS is_room,
                   CASE WHEN x.service_code <> 'EB' AND FIND_IN_SET(x.service_code, v_live_er_codes) > 0 THEN 1 ELSE 0 END AS is_er
              FROM (
                SELECT sb.Ma AS bill_id, DATE(COALESCE(rnb.date, sb.Date)) AS activity_date,
                       b.id AS booking_id, br.id AS booking_room_id, br.room_class_id, r.area,
                       CONVERT(UPPER(TRIM(COALESCE(sb.ServiceId, ''))) USING utf8mb4) COLLATE utf8mb4_unicode_ci AS service_code,
                       UPPER(TRIM(COALESCE(sb.DepartmentId, ''))) AS department,
                       COALESCE(sb.Amount, 0) AS amount,
                       CASE WHEN rnb.bill_id IS NOT NULL THEN 1 ELSE 0 END AS has_rnb,
                       rnb.is_room_night, UPPER(COALESCE(rnb.rate_code, '')) AS rnb_rate_code, rnb.rate AS rnb_rate,
                       COALESCE(rnb.adult, br.adults, 0) + COALESCE(rnb.child, br.children_qty, 0) AS guests,
                       COALESCE(br.adults, 0) + COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0) AS room_guests,
                       COALESCE(NULLIF(rnb.breakfast_amount, 0), (SELECT SUM(d.Amount) FROM service_bill_details d WHERE d.BillServiceId = sb.Ma AND UPPER(TRIM(d.ServiceId)) = 'BF'), 0) AS breakfast,
                       (SELECT SUM(COALESCE(d.OriginalAmount, d.DetailBillOriginalAmount, d.Amount)) FROM service_bill_details d
                         WHERE d.BillServiceId = sb.Ma
                           AND (UPPER(TRIM(d.ServiceId)) = 'EB'
                                OR FIND_IN_SET(CONVERT(UPPER(TRIM(d.ServiceId)) USING utf8mb4) COLLATE utf8mb4_unicode_ci, v_live_rev_codes) > 0
                                OR FIND_IN_SET(CONVERT(UPPER(TRIM(d.ServiceId)) USING utf8mb4) COLLATE utf8mb4_unicode_ci, v_live_er_codes) > 0)) AS original
                  FROM service_bills sb
                  LEFT JOIN room_night_bills rnb ON rnb.bill_id = sb.Ma
                  INNER JOIN tmp_co_live_cal cal_b ON cal_b.activity_date = DATE(COALESCE(rnb.date, sb.Date))
                  LEFT JOIN booking_rooms br ON br.id = COALESCE(
                      NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0'),
                      NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0')
                  )
                  LEFT JOIN bookings b ON b.id = COALESCE(br.booking_id, NULLIF(sb.RegisterID2, 0), sb.RegisterId1)
                  LEFT JOIN registration_statuses rs ON rs.booking_status_id = b.registration_status_id
                  LEFT JOIN registration_statuses rs_legacy ON rs.id IS NULL AND rs_legacy.id = b.registration_status_id
                  LEFT JOIN rooms r ON r.room_number = br.room_number
                 WHERE COALESCE(sb.Edit, 0) = 0 AND COALESCE(sb.Status, 1) <> 3
                   AND b.id IS NOT NULL AND b.deleted_at IS NULL AND b.status NOT IN (3, 4)
                   AND COALESCE(rs.is_availability, rs_legacy.is_availability, 1) = 1
                   AND COALESCE(r.is_internal, 0) = 0 AND (r.room_number IS NULL OR r.room_number NOT LIKE '0%')
              ) x;

            DROP TEMPORARY TABLE IF EXISTS tmp_co_live_posted;
            CREATE TEMPORARY TABLE tmp_co_live_posted AS
            SELECT booking_room_id, activity_date,
                   MAX(CASE WHEN service_code = 'RM' AND (
                        (has_rnb = 1 AND COALESCE(is_room_night, 1) = 1)
                        OR (has_rnb = 0 AND NOT EXISTS (
                            SELECT 1 FROM service_bills sb2
                            INNER JOIN room_night_bills rnb2 ON rnb2.bill_id = sb2.Ma
                             WHERE COALESCE(NULLIF(NULLIF(TRIM(COALESCE(sb2.RentalRoomId2, '')), ''), '0'), NULLIF(NULLIF(TRIM(COALESCE(sb2.RentalRoomId1, '')), ''), '0')) = tmp_co_live_bills.booking_room_id
                               AND DATE(rnb2.date) = tmp_co_live_bills.activity_date
                               AND COALESCE(sb2.Edit, 0) = 0 AND COALESCE(sb2.Status, 1) <> 3
                               AND COALESCE(rnb2.is_room_night, 0) = 1
                        ))
                        OR EXISTS (SELECT 1 FROM booking_rooms brd WHERE brd.id = tmp_co_live_bills.booking_room_id AND COALESCE(brd.is_day_use, 0) = 1)
                   ) THEN 1 ELSE 0 END) AS has_rm,
                   MAX(CASE WHEN service_code = 'EB' THEN 1 ELSE 0 END) AS has_eb
              FROM tmp_co_live_bills
             WHERE booking_room_id IS NOT NULL
             GROUP BY booking_room_id, activity_date;

            DROP TEMPORARY TABLE IF EXISTS tmp_co_live;
            CREATE TEMPORARY TABLE tmp_co_live (
                booking_id BIGINT, booking_room_id VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci, activity_date DATE,
                area VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci, room_class_id BIGINT,
                room_night INT, guest_night INT, room_guests INT, foc INT, hu INT,
                room_revenue DECIMAL(18,4), breakfast DECIMAL(18,4), extra_bed DECIMAL(18,4), extra_rollaway DECIMAL(18,4),
                fb DECIMAL(18,4), other DECIMAL(18,4), original DECIMAL(18,4)
            );

            INSERT INTO tmp_co_live
            SELECT y.booking_id, y.booking_room_id, y.activity_date, y.area, y.room_class_id,
                   y.is_night, y.is_night * y.guests, y.room_guests,
                   CASE WHEN y.is_night = 1 AND y.rnb_rate_code <> 'HU'
                             AND (y.rnb_rate_code LIKE 'FOC%' OR (v_live_foc_cp = 1 AND y.rnb_rate_code = 'CP') OR COALESCE(y.rnb_rate, y.amount) = 0) THEN 1 ELSE 0 END,
                   CASE WHEN y.is_night = 1 AND y.rnb_rate_code = 'HU' THEN 1 ELSE 0 END,
                   CASE WHEN y.department <> 'FB' AND y.is_room = 1 THEN y.amount ELSE 0 END,
                   CASE WHEN y.department <> 'FB' AND y.is_room = 1 THEN y.breakfast ELSE 0 END,
                   CASE WHEN y.department <> 'FB' AND y.is_room = 0 AND y.service_code = 'EB' THEN y.amount ELSE 0 END,
                   CASE WHEN y.department <> 'FB' AND y.is_room = 0 AND y.is_er = 1 THEN y.amount ELSE 0 END,
                   CASE WHEN y.department = 'FB' THEN y.amount ELSE 0 END,
                   CASE WHEN y.department <> 'FB' AND y.is_room = 0 AND y.service_code <> 'EB' AND y.is_er = 0 THEN y.amount ELSE 0 END,
                   CASE WHEN y.department <> 'FB' AND y.is_room = 1 THEN COALESCE(NULLIF(y.original, 0), y.amount) ELSE 0 END
              FROM (
                SELECT t.*,
                       CASE WHEN t.is_room = 1 AND (
                           (t.has_rnb = 1 AND COALESCE(t.is_room_night, 1) = 1)
                           OR (t.has_rnb = 0 AND t.service_code = 'RM' AND NOT EXISTS (
                               SELECT 1 FROM service_bills sb2
                               INNER JOIN room_night_bills rnb2 ON rnb2.bill_id = sb2.Ma
                                WHERE COALESCE(NULLIF(NULLIF(TRIM(COALESCE(sb2.RentalRoomId2, '')), ''), '0'), NULLIF(NULLIF(TRIM(COALESCE(sb2.RentalRoomId1, '')), ''), '0')) = t.booking_room_id
                                  AND DATE(rnb2.date) = t.activity_date
                                  AND COALESCE(sb2.Edit, 0) = 0 AND COALESCE(sb2.Status, 1) <> 3
                                  AND COALESCE(rnb2.is_room_night, 0) = 1
                           ))
                       ) THEN 1 ELSE 0 END AS is_night
                  FROM tmp_co_live_bills t
              ) y;

            INSERT INTO tmp_co_live
            SELECT e.booking_id, e.booking_room_id, e.activity_date, e.area, e.room_class_id,
                   e.rm_part, e.rm_part * e.guests, e.room_guests,
                   CASE WHEN e.rm_part = 1 AND e.rate_code <> 'HU' AND (e.rate_code LIKE 'FOC%' OR (v_live_foc_cp = 1 AND e.rate_code = 'CP') OR e.rm_price = 0) THEN 1 ELSE 0 END,
                   CASE WHEN e.rm_part = 1 AND e.rate_code = 'HU' THEN 1 ELSE 0 END,
                   e.rm_part * e.rm_price, e.rm_part * e.bf_amt,
                   e.eb_part * e.eb_price, e.er_amt, e.fb_amt, e.oth_amt,
                   e.rm_part * e.rm_price
              FROM (
                SELECT br.booking_id, br.id AS booking_room_id, cal.activity_date, r.area, br.room_class_id,
                       CASE WHEN COALESCE(f.has_rm, 0) = 0 THEN 1 ELSE 0 END AS rm_part,
                       CASE WHEN COALESCE(f.has_eb, 0) = 0 THEN 1 ELSE 0 END AS eb_part,
                       UPPER(COALESCE(br.rate_code, '')) AS rate_code,
                       COALESCE(br.adults, 0) + COALESCE(br.children_qty, 0) AS guests,
                       COALESCE(br.adults, 0) + COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0) AS room_guests,
                       COALESCE(ps.rm_amt, CASE WHEN UPPER(COALESCE(br.rate_code, '')) IN ('FOC', 'HU') THEN 0 ELSE COALESCE(br.rate, 0) END) AS rm_price,
                       COALESCE(ps.bf_amt, 0) AS bf_amt,
                       COALESCE(ps.eb_amt, COALESCE(br.extra_bed_rate, 0) * COALESCE(br.extra_bed_qty, 0)) AS eb_price,
                       COALESCE(ps.er_amt, 0) AS er_amt, COALESCE(ps.fb_amt, 0) AS fb_amt, COALESCE(ps.oth_amt, 0) AS oth_amt
                  FROM booking_rooms br
                  INNER JOIN bookings b ON b.id = br.booking_id
                  LEFT JOIN rooms r ON r.room_number = br.room_number
                  INNER JOIN tmp_co_live_cal cal ON cal.activity_date >= v_system_date
                        AND br.arrival_date <= cal.activity_date
                        AND (
                            COALESCE(br.CheckoutDate, br.departure_date) > cal.activity_date
                            OR (
                                br.arrival_date = COALESCE(br.CheckoutDate, br.departure_date)
                                AND COALESCE(br.is_day_use, 0) = 1
                                AND cal.activity_date = br.arrival_date
                            )
                        )
                  LEFT JOIN tmp_co_live_posted f ON f.booking_room_id = br.id AND f.activity_date = cal.activity_date
                  LEFT JOIN (
                    SELECT s.booking_room_id, s.svc_date,
                           SUM(CASE WHEN s.code = 'RM' THEN s.amount END) AS rm_amt,
                           SUM(CASE WHEN s.code = 'BF' THEN s.amount ELSE 0 END) AS bf_amt,
                           SUM(CASE WHEN s.code = 'EB' THEN s.amount END) AS eb_amt,
                           SUM(CASE WHEN s.is_posted = 0 AND s.code <> 'EB' AND FIND_IN_SET(s.code, v_live_er_codes) > 0 THEN s.amount ELSE 0 END) AS er_amt,
                           SUM(CASE WHEN s.is_posted = 0 AND s.department = 'FB' THEN s.amount ELSE 0 END) AS fb_amt,
                           SUM(CASE WHEN s.is_posted = 0 AND s.department <> 'FB' AND s.code NOT IN ('RM', 'BF', 'EB') AND FIND_IN_SET(s.code, v_live_er_codes) = 0 THEN s.amount ELSE 0 END) AS oth_amt
                      FROM (
                        SELECT brs.booking_room_id, DATE(brs.service_date) AS svc_date,
                               COALESCE(brs.is_posted, 0) AS is_posted,
                               CONVERT(UPPER(TRIM(COALESCE(brs.service_code, ''))) USING utf8mb4) COLLATE utf8mb4_unicode_ci AS code,
                               UPPER(COALESCE(brs.department, '')) AS department,
                               COALESCE(brs.total_amount, brs.quantity * brs.rate, 0) AS amount
                          FROM booking_room_services brs
                         WHERE brs.deleted_at IS NULL
                           AND (COALESCE(brs.is_posted, 0) = 0 OR UPPER(TRIM(COALESCE(brs.service_code, ''))) IN ('RM', 'BF', 'EB'))
                           AND DATE(brs.service_date) BETWEEN GREATEST(v_from, v_system_date) AND v_to
                      ) s
                     GROUP BY s.booking_room_id, s.svc_date
                  ) ps ON ps.booking_room_id = br.id AND ps.svc_date = cal.activity_date
                 WHERE b.deleted_at IS NULL AND br.deleted_at IS NULL AND b.status NOT IN (3, 4) AND br.status NOT IN (3, 100)
                   AND COALESCE((SELECT COALESCE(rs.is_availability, 1) FROM registration_statuses rs WHERE rs.booking_status_id = b.registration_status_id LIMIT 1),
                                (SELECT COALESCE(rs2.is_availability, 1) FROM registration_statuses rs2 WHERE rs2.id = b.registration_status_id LIMIT 1), 1) = 1
                   AND COALESCE(r.is_internal, 0) = 0 AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
              ) e;

            INSERT INTO tmp_company_occ_detail
            SELECT b.id, CONCAT(v_prefix, b.id), COALESCE(NULLIF(b.external_booking_code, ''), b.booking_name),
                   COALESCE(c.code, 'WALKIN'), COALESCE(NULLIF(c.name, ''), 'KHÁCH LẺ'), b.booking_name,
                   COALESCE(m.name, m.code, ''), COALESCE(cs.name, cs.code, ''), b.booking_date, b.arrival_date, b.departure_date,
                   MAX(x.room_night), COUNT(DISTINCT CASE WHEN x.room_night > 0 THEN x.booking_room_id END),
                   SUM(x.room_night), SUM(x.guest_night), SUM(x.foc), SUM(x.hu),
                   SUM(x.room_revenue), SUM(x.extra_bed), SUM(x.extra_rollaway), SUM(x.fb), SUM(x.other),
                   SUM(x.room_revenue), SUM(x.original),
                   COALESCE(NULLIF(GROUP_CONCAT(DISTINCT rc.code), ''), 'STD'),
                   ''
              FROM (
                SELECT booking_id, booking_room_id, MAX(area) AS area, MAX(room_class_id) AS room_class_id,
                       SUM(room_night) AS room_night, SUM(guest_night) AS guest_night, SUM(foc) AS foc, SUM(hu) AS hu,
                       SUM(room_revenue) AS room_revenue, SUM(extra_bed) AS extra_bed, SUM(extra_rollaway) AS extra_rollaway,
                       SUM(fb) AS fb, SUM(other) AS other, SUM(original) AS original
                  FROM tmp_co_live
                 GROUP BY booking_id, booking_room_id
              ) x
              INNER JOIN bookings b ON b.id = x.booking_id
              LEFT JOIN room_classes rc ON rc.id = x.room_class_id
              LEFT JOIN companies c ON c.id = b.company_id
              LEFT JOIN markets m ON m.id = b.market_id
              LEFT JOIN customer_sources cs ON cs.id = b.customer_source_id
             WHERE (COALESCE(p_company, '') IN ('', '0') OR CAST(b.company_id AS CHAR) = p_company OR c.code COLLATE utf8mb4_unicode_ci = p_company)
               AND (COALESCE(p_segment, '') IN ('', '0') OR CAST(b.market_id AS CHAR) = p_segment OR m.code COLLATE utf8mb4_unicode_ci = p_segment)
               AND (COALESCE(p_user_sale, '') = '' OR b.sales_person COLLATE utf8mb4_unicode_ci = p_user_sale OR b.created_by COLLATE utf8mb4_unicode_ci = p_user_sale)
               AND (COALESCE(p_source_code, '') IN ('', '0') OR CAST(b.customer_source_id AS CHAR) = p_source_code OR cs.code COLLATE utf8mb4_unicode_ci = p_source_code)
               AND (COALESCE(p_area, '') IN ('', '0') OR x.area COLLATE utf8mb4_unicode_ci = p_area)
             GROUP BY b.id, b.external_booking_code, b.booking_name, c.code, c.name, m.name, m.code, cs.name, cs.code, b.booking_date, b.arrival_date, b.departure_date;

            DROP TEMPORARY TABLE IF EXISTS tmp_co_live;
            DROP TEMPORARY TABLE IF EXISTS tmp_co_live_posted;
            DROP TEMPORARY TABLE IF EXISTS tmp_co_live_bills;
        END IF;

        DROP TEMPORARY TABLE IF EXISTS tmp_co_live_cal;
    END;

    SELECT ROW_NUMBER() OVER (ORDER BY CompanyName, ArrivalDate, BookingCode) RowNumber,
           BookingCode, ReferenceCode, CompanyName, GuestName, MarketSegment, SourceCode,
           DATE_FORMAT(BookingDate, '%d/%m/%Y') BookingDate,
           DATE_FORMAT(ArrivalDate, '%d/%m/%Y') ArrivalDate,
           DATE_FORMAT(DepartureDate, '%d/%m/%Y') DepartureDate,
           NoOfNight, NoOfRoom, RoomNight, GuestNight,
           ROUND(CASE WHEN RoomNight = 0 THEN 0 ELSE TotalByDate / RoomNight END, 0) AverageRate,
           ROUND(CASE WHEN RoomNight - FocRoomNights - HuRoomNights <= 0 THEN 0 ELSE OriginalTotal / (RoomNight - FocRoomNights - HuRoomNights) END, 0) AverageRateOriginal,
           ROUND(RoomRevenue + ExtraBedRevenue + ChildSurchargeRevenue, 0) RoomRevenue,
           ROUND(FbRevenue, 0) FbRevenue,
           ROUND(OtherRevenue, 0) OtherRevenue,
           ROUND(RoomRevenue + ExtraBedRevenue + ChildSurchargeRevenue + FbRevenue + OtherRevenue, 0) TotalRevenue,
           COALESCE(NULLIF(RoomType, ''), 'STD') RoomType,
           COALESCE(NULLIF(GuestNationality, ''), NULLIF(SnapshotNationality, ''), '') Nationality,
           CompanyCode,
           ROUND(ExtraBedRevenue, 0) ExtraBedRevenue,
           ROUND(ChildSurchargeRevenue, 0) ChildSurchargeRevenue
      FROM (
        SELECT d.BookingId, MAX(d.BookingCode) BookingCode, MAX(d.ReferenceCode) ReferenceCode, d.CompanyCode, MAX(d.CompanyName) CompanyName,
               MAX(d.GuestName) GuestName, MAX(d.MarketSegment) MarketSegment, MAX(d.SourceCode) SourceCode,
               MAX(d.BookingDate) BookingDate, MAX(d.ArrivalDate) ArrivalDate,
               COALESCE(MAX(n.MaxCheckoutDate), MAX(d.DepartureDate)) DepartureDate,
               COALESCE(MAX(n.NoOfNight), 0) NoOfNight, COALESCE(MAX(n.NoOfRoom), 0) NoOfRoom,
               SUM(d.RoomNight) RoomNight, SUM(d.GuestNight) GuestNight,
               SUM(d.FocRoomNights) FocRoomNights, SUM(d.HuRoomNights) HuRoomNights,
               SUM(d.RoomRevenue) RoomRevenue, SUM(d.ExtraBedRevenue) ExtraBedRevenue,
               SUM(d.ChildSurchargeRevenue) ChildSurchargeRevenue, SUM(d.FbRevenue) FbRevenue, SUM(d.OtherRevenue) OtherRevenue,
               SUM(d.TotalByDate) TotalByDate, SUM(d.OriginalTotal) OriginalTotal,
               MAX(d.RoomType) RoomType,
               MAX(d.Nationality) SnapshotNationality,
               MAX(nat.Nationalities) GuestNationality
          FROM tmp_company_occ_detail d
          LEFT JOIN (
            SELECT br.booking_id,
                   MAX(GREATEST(0, DATEDIFF(LEAST(COALESCE(br.CheckoutDate, br.departure_date), DATE_ADD(v_to, INTERVAL 1 DAY)), GREATEST(br.arrival_date, v_from)))) NoOfNight,
                   COUNT(DISTINCT br.id) NoOfRoom,
                   MAX(COALESCE(br.CheckoutDate, br.departure_date)) MaxCheckoutDate
              FROM booking_rooms br
              INNER JOIN bookings b2 ON b2.id = br.booking_id AND b2.deleted_at IS NULL AND b2.status NOT IN (3, 4)
              LEFT JOIN registration_statuses rs ON rs.booking_status_id = b2.registration_status_id
              LEFT JOIN registration_statuses rs_legacy ON rs.id IS NULL AND rs_legacy.id = b2.registration_status_id
              LEFT JOIN rooms r ON r.room_number = br.room_number
             WHERE br.deleted_at IS NULL AND br.status NOT IN (3, 100)
               AND COALESCE(rs.is_availability, rs_legacy.is_availability, 1) = 1
               AND COALESCE(r.is_internal, 0) = 0 AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
               AND br.arrival_date <= v_to
               AND (COALESCE(br.CheckoutDate, br.departure_date) > v_from
                    OR (br.arrival_date = COALESCE(br.CheckoutDate, br.departure_date) AND COALESCE(br.is_day_use, 0) = 1 AND br.arrival_date >= v_from))
             GROUP BY br.booking_id
          ) n ON n.booking_id = d.BookingId
          LEFT JOIN (
            SELECT br_n.booking_id,
                   GROUP_CONCAT(DISTINCT NULLIF(TRIM(g_n.nationality_code), '') ORDER BY COALESCE(brg_n.is_primary, 0) DESC, brg_n.id ASC SEPARATOR ', ') AS Nationalities
              FROM booking_rooms br_n
              INNER JOIN booking_room_guests brg_n ON brg_n.booking_room_id = br_n.id
              INNER JOIN guests g_n ON g_n.id = brg_n.guest_id
             WHERE br_n.deleted_at IS NULL
               AND NULLIF(TRIM(g_n.nationality_code), '') IS NOT NULL
             GROUP BY br_n.booking_id
          ) nat ON nat.booking_id = d.BookingId
         GROUP BY d.BookingId, d.CompanyCode
      ) t
     WHERE RoomNight <> 0 OR RoomRevenue + ExtraBedRevenue + ChildSurchargeRevenue + FbRevenue + OtherRevenue <> 0
     ORDER BY CompanyName, ArrivalDate, BookingCode;

    DROP TEMPORARY TABLE IF EXISTS tmp_company_occ_detail;
    DROP TEMPORARY TABLE IF EXISTS tmp_co_detail_cal;
END
SQL;
    }

    private function salespersonSummaryProcedureUp(): string
    {
        return <<<'SQL'
CREATE PROCEDURE `rpt_salesperson_revenue_summary`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_filter_mode INT,
    IN p_sales_person VARCHAR(50),
    IN p_market_segment VARCHAR(50),
    IN p_company_id VARCHAR(50),
    IN p_group_by VARCHAR(20),
    IN p_view_by_time TINYINT,
    IN p_from_time VARCHAR(10),
    IN p_to_time VARCHAR(10)
)
    READS SQL DATA
BEGIN
    DECLARE v_from DATE DEFAULT COALESCE(p_from_date, CURRENT_DATE());
    DECLARE v_to DATE DEFAULT COALESCE(p_to_date, p_from_date, CURRENT_DATE());
    DECLARE v_mode INT DEFAULT COALESCE(p_filter_mode, 1);
    DECLARE v_prefix VARCHAR(50) DEFAULT '';
    DECLARE v_capacity DECIMAL(18,2) DEFAULT 1;
    DECLARE v_stay_from DATE DEFAULT NULL;
    DECLARE v_stay_to DATE DEFAULT NULL;
    DECLARE v_tax_from DATE DEFAULT NULL;
    DECLARE v_tax_to DATE DEFAULT NULL;

    IF v_to < v_from THEN SET v_to = v_from; END IF;
    SELECT COALESCE(prefix_booking_id, '') INTO v_prefix FROM hotel_settings ORDER BY id LIMIT 1;

    -- Phòng sẵn sàng bán của kỳ báo cáo (như Công suất công ty)
    CALL rpt_company_occupancy_items(v_from, v_to, '', p_company_id, p_market_segment, '', 'none', 1);
    SELECT GREATEST(COALESCE(SUM(room_available), 0), 1) INTO v_capacity FROM tmp_company_occ_calendar;

    SET v_tax_from = v_from;
    SET v_tax_to = v_to;

    DROP TEMPORARY TABLE IF EXISTS tmp_salesperson_bookings;
    CREATE TEMPORARY TABLE tmp_salesperson_bookings (booking_id BIGINT PRIMARY KEY);
    IF v_mode = 1 THEN
        INSERT INTO tmp_salesperson_bookings
        SELECT b.id FROM bookings b
         WHERE b.deleted_at IS NULL AND b.status NOT IN (3, 4) AND b.arrival_date BETWEEN v_from AND v_to;

        SELECT MIN(b.arrival_date),
               MAX(GREATEST(b.arrival_date, b.departure_date, COALESCE(br_max.max_checkout_date, b.departure_date)))
          INTO v_stay_from, v_stay_to
          FROM bookings b
          LEFT JOIN (
            SELECT booking_id, MAX(COALESCE(CheckoutDate, departure_date)) AS max_checkout_date
              FROM booking_rooms
             WHERE deleted_at IS NULL AND status NOT IN (3, 100)
             GROUP BY booking_id
          ) br_max ON br_max.booking_id = b.id
         WHERE b.deleted_at IS NULL AND b.status NOT IN (3, 4) AND b.arrival_date BETWEEN v_from AND v_to;

        IF v_stay_from IS NOT NULL THEN
            SET v_tax_from = v_stay_from;
            SET v_tax_to = v_stay_to;
            CALL rpt_company_occupancy_items(v_stay_from, v_stay_to, '', p_company_id, p_market_segment, '', 'none', 1);
        ELSE
            DELETE FROM tmp_company_occ_items;
        END IF;
    END IF;

    DROP TEMPORARY TABLE IF EXISTS tmp_salesperson_tax;
    CREATE TEMPORARY TABLE tmp_salesperson_tax AS
    SELECT tx0.booking_id, SUM(tx0.tax_amount) AS tax_amount
      FROM (
        SELECT COALESCE(br_t.booking_id, NULLIF(sb_t.RegisterID2, 0), sb_t.RegisterId1) AS booking_id,
               COALESCE(sbd_t.TaxAmount, 0) AS tax_amount
          FROM service_bills sb_t
          INNER JOIN service_bill_details sbd_t ON sbd_t.BillServiceId = sb_t.Ma
          LEFT JOIN room_night_bills rnb_t ON rnb_t.bill_id = sb_t.Ma
          LEFT JOIN booking_rooms br_t ON br_t.id = COALESCE(
              NULLIF(NULLIF(TRIM(COALESCE(sb_t.RentalRoomId2, '')), ''), '0'),
              NULLIF(NULLIF(TRIM(COALESCE(sb_t.RentalRoomId1, '')), ''), '0')
          )
         WHERE COALESCE(sb_t.Edit, 0) = 0
           AND COALESCE(sb_t.Status, 1) <> 3
           AND DATE(COALESCE(rnb_t.date, sb_t.Date)) BETWEEN v_tax_from AND v_tax_to
      ) tx0
     WHERE tx0.booking_id IS NOT NULL
     GROUP BY tx0.booking_id;

    DROP TEMPORARY TABLE IF EXISTS tmp_salesperson_revenue_base;
    CREATE TEMPORARY TABLE tmp_salesperson_revenue_base AS
    SELECT i.BookingId,
           COALESCE(NULLIF(b.sales_person, ''), '') AS SalesPersonCode,
           COALESCE(NULLIF(b.sales_person, ''), '') AS SalesPersonName,
           SUM(i.RoomNight) AS RoomNight,
           SUM(i.GuestQty) AS GuestQty,
           SUM(i.FocRoomNights) AS FocRoomNights,
           SUM(i.HuRoomNights) AS HuRoomNights,
           SUM(i.RoomRevenue + i.ExtraBedRevenue + i.ExtraRollawayRevenue) AS RoomRevenue,
           SUM(i.FbRevenue) AS FbRevenue,
           SUM(i.OtherRevenue) AS OtherRevenue,
           SUM(i.TotalByDate) AS TotalByDate,
           SUM(i.OriginalTotal) AS OriginalTotal,
           COALESCE(MAX(tx.tax_amount), 0) AS TaxAmount
      FROM tmp_company_occ_items i
      INNER JOIN bookings b ON b.id = i.BookingId
      LEFT JOIN tmp_salesperson_bookings f ON f.booking_id = i.BookingId
      LEFT JOIN tmp_salesperson_tax tx ON tx.booking_id = i.BookingId
     WHERE (v_mode <> 1 OR f.booking_id IS NOT NULL)
       AND (COALESCE(p_sales_person, '') = '' OR FIND_IN_SET(COALESCE(b.sales_person, ''), REPLACE(p_sales_person, ' ', '')) > 0)
     GROUP BY i.BookingId, b.sales_person
    HAVING SUM(i.RoomNight) <> 0 OR SUM(i.RoomRevenue + i.ExtraBedRevenue + i.ExtraRollawayRevenue + i.FbRevenue + i.OtherRevenue) <> 0;

    SELECT SalesPersonCode,
           SalesPersonName,
           ROUND(SUM(RoomNight) * 100 / v_capacity, 2) AS OccupancyRate,
           SUM(RoomNight) AS RoomNights,
           SUM(FocRoomNights) AS FocRoomNights,
           SUM(HuRoomNights) AS HuRoomNights,
           SUM(GuestQty) AS GuestQty,
           ROUND(v_capacity, 0) AS RoomAvailable,
           ROUND(CASE WHEN SUM(RoomNight) = 0 THEN 0 ELSE SUM(TotalByDate) / SUM(RoomNight) END, 0) AS ActualADR,
           ROUND(CASE WHEN SUM(RoomNight - FocRoomNights - HuRoomNights) <= 0 THEN 0 ELSE SUM(OriginalTotal) / SUM(RoomNight - FocRoomNights - HuRoomNights) END, 0) AS RackADR,
           ROUND(SUM(TotalByDate), 0) AS TotalByDate,
           ROUND(SUM(OriginalTotal), 0) AS OriginalAmount,
           ROUND(SUM(RoomRevenue), 0) AS RoomRevenue,
           ROUND(SUM(FbRevenue), 0) AS FbRevenue,
           ROUND(SUM(OtherRevenue), 0) AS OtherRevenue,
           ROUND(SUM(RoomRevenue + FbRevenue + OtherRevenue), 0) AS TotalRevenue,
           ROUND(SUM(RoomRevenue + FbRevenue + OtherRevenue - TaxAmount), 0) AS RevWithoutTax
      FROM tmp_salesperson_revenue_base
     GROUP BY SalesPersonCode, SalesPersonName
     ORDER BY TotalRevenue DESC, SalesPersonName;

    DROP TEMPORARY TABLE IF EXISTS tmp_salesperson_revenue_base;
    DROP TEMPORARY TABLE IF EXISTS tmp_salesperson_tax;
    DROP TEMPORARY TABLE IF EXISTS tmp_salesperson_bookings;
    DROP TEMPORARY TABLE IF EXISTS tmp_company_occ_items;
    DROP TEMPORARY TABLE IF EXISTS tmp_company_occ_calendar;
END
SQL;
    }

    private function salespersonDetailProcedureUp(): string
    {
        return <<<'SQL'
CREATE PROCEDURE `rpt_salesperson_revenue_detail`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_filter_mode INT,
    IN p_sales_person VARCHAR(50),
    IN p_market_segment VARCHAR(50),
    IN p_company_id VARCHAR(50),
    IN p_group_by VARCHAR(20),
    IN p_view_by_time TINYINT,
    IN p_from_time VARCHAR(10),
    IN p_to_time VARCHAR(10)
)
    READS SQL DATA
BEGIN
    DECLARE v_from DATE DEFAULT COALESCE(p_from_date, CURRENT_DATE());
    DECLARE v_to DATE DEFAULT COALESCE(p_to_date, p_from_date, CURRENT_DATE());
    DECLARE v_mode INT DEFAULT COALESCE(p_filter_mode, 1);
    DECLARE v_prefix VARCHAR(50) DEFAULT '';
    DECLARE v_stay_from DATE DEFAULT NULL;
    DECLARE v_stay_to DATE DEFAULT NULL;

    IF v_to < v_from THEN SET v_to = v_from; END IF;
    SELECT COALESCE(prefix_booking_id, '') INTO v_prefix FROM hotel_settings ORDER BY id LIMIT 1;

    CALL rpt_company_occupancy_items(v_from, v_to, '', p_company_id, p_market_segment, '', 'none', 1);

    DROP TEMPORARY TABLE IF EXISTS tmp_salesperson_bookings;
    CREATE TEMPORARY TABLE tmp_salesperson_bookings (booking_id BIGINT PRIMARY KEY);
    IF v_mode = 1 THEN
        INSERT INTO tmp_salesperson_bookings
        SELECT b.id FROM bookings b
         WHERE b.deleted_at IS NULL AND b.status NOT IN (3, 4) AND b.arrival_date BETWEEN v_from AND v_to;

        SELECT MIN(b.arrival_date),
               MAX(GREATEST(b.arrival_date, b.departure_date, COALESCE(br_max.max_checkout_date, b.departure_date)))
          INTO v_stay_from, v_stay_to
          FROM bookings b
          LEFT JOIN (
            SELECT booking_id, MAX(COALESCE(CheckoutDate, departure_date)) AS max_checkout_date
              FROM booking_rooms
             WHERE deleted_at IS NULL AND status NOT IN (3, 100)
             GROUP BY booking_id
          ) br_max ON br_max.booking_id = b.id
         WHERE b.deleted_at IS NULL AND b.status NOT IN (3, 4) AND b.arrival_date BETWEEN v_from AND v_to;

        IF v_stay_from IS NOT NULL THEN
            CALL rpt_company_occupancy_items(v_stay_from, v_stay_to, '', p_company_id, p_market_segment, '', 'none', 1);
        ELSE
            DELETE FROM tmp_company_occ_items;
        END IF;
    END IF;

    DROP TEMPORARY TABLE IF EXISTS tmp_salesperson_revenue_base;
    CREATE TEMPORARY TABLE tmp_salesperson_revenue_base AS
    SELECT i.BookingId,
           CONCAT(v_prefix, i.BookingId) AS BookingCode,
           COALESCE(NULLIF(b.booking_name, ''), '') AS BookingName,
           b.arrival_date AS ArrivalDate,
           COALESCE(MAX(br_info.max_checkout_date), b.departure_date) AS DepartureDate,
           COALESCE(NULLIF(b.sales_person, ''), '') AS SalesPersonCode,
           COALESCE(NULLIF(b.sales_person, ''), '') AS SalesPersonName,
           COALESCE(NULLIF(b.created_by, ''), '') AS UserCreated,
           MAX(i.CompanyName) AS CompanyName,
           MAX(i.MarketName) AS MarketSegment,
           SUM(i.RoomNight) AS RoomNight,
           SUM(i.GuestQty) AS GuestQty,
           COALESCE(MAX(br_info.adults), SUM(i.GuestQty), 0) AS Adults,
           COALESCE(MAX(br_info.children), 0) AS Children,
           SUM(i.FocRoomNights) AS FocRoomNights,
           SUM(i.HuRoomNights) AS HuRoomNights,
           SUM(i.RoomRevenue + i.ExtraBedRevenue + i.ExtraRollawayRevenue) AS RoomRevenue,
           SUM(i.FbRevenue) AS FbRevenue,
           SUM(i.OtherRevenue) AS OtherRevenue,
           SUM(i.TotalByDate) AS TotalByDate,
           SUM(i.OriginalTotal) AS OriginalTotal
      FROM tmp_company_occ_items i
      INNER JOIN bookings b ON b.id = i.BookingId
      LEFT JOIN tmp_salesperson_bookings f ON f.booking_id = i.BookingId
      LEFT JOIN (
        SELECT br.booking_id,
               MAX(COALESCE(br.CheckoutDate, br.departure_date)) AS max_checkout_date,
               SUM(COALESCE(br.adults, 0)) AS adults,
               SUM(COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0)) AS children
          FROM booking_rooms br
         WHERE br.deleted_at IS NULL AND br.status NOT IN (3, 100)
         GROUP BY br.booking_id
      ) br_info ON br_info.booking_id = i.BookingId
     WHERE (v_mode <> 1 OR f.booking_id IS NOT NULL)
       AND (COALESCE(p_sales_person, '') = '' OR FIND_IN_SET(COALESCE(b.sales_person, ''), REPLACE(p_sales_person, ' ', '')) > 0)
     GROUP BY i.BookingId, b.booking_name, b.arrival_date, b.departure_date, b.sales_person, b.created_by
    HAVING SUM(i.RoomNight) <> 0 OR SUM(i.RoomRevenue + i.ExtraBedRevenue + i.ExtraRollawayRevenue + i.FbRevenue + i.OtherRevenue) <> 0;

    SELECT BookingId,
           BookingCode,
           BookingName,
           CompanyName,
           MarketSegment,
           DATE_FORMAT(ArrivalDate, '%d/%m/%Y') AS ArrivalDate,
           DATE_FORMAT(DepartureDate, '%d/%m/%Y') AS DepartureDate,
           RoomNight AS RoomNights,
           FocRoomNights,
           HuRoomNights,
           GuestQty,
           Adults,
           Children,
           UserCreated,
           ROUND(CASE WHEN RoomNight - FocRoomNights - HuRoomNights <= 0 THEN 0 ELSE OriginalTotal / (RoomNight - FocRoomNights - HuRoomNights) END, 0) AS RackADR,
           ROUND(CASE WHEN RoomNight = 0 THEN 0 ELSE TotalByDate / RoomNight END, 0) AS ActualADR,
           ROUND(CASE WHEN RoomNight - FocRoomNights - HuRoomNights <= 0 THEN 0 ELSE OriginalTotal / (RoomNight - FocRoomNights - HuRoomNights) END, 0) AS ArrOriginal,
           ROUND(CASE WHEN RoomNight = 0 THEN 0 ELSE TotalByDate / RoomNight END, 0) AS Arr,
           ROUND(OriginalTotal, 0) AS OriginalAmount,
           ROUND(TotalByDate, 0) AS TotalByDate,
           ROUND(RoomRevenue, 0) AS RoomRevenue,
           ROUND(FbRevenue, 0) AS FbRevenue,
           ROUND(OtherRevenue, 0) AS OtherRevenue,
           ROUND(RoomRevenue + FbRevenue + OtherRevenue, 0) AS TotalRevenue,
           SalesPersonCode,
           SalesPersonName
      FROM tmp_salesperson_revenue_base
     ORDER BY SalesPersonName, tmp_salesperson_revenue_base.ArrivalDate, BookingId;

    DROP TEMPORARY TABLE IF EXISTS tmp_salesperson_revenue_base;
    DROP TEMPORARY TABLE IF EXISTS tmp_salesperson_bookings;
    DROP TEMPORARY TABLE IF EXISTS tmp_company_occ_items;
    DROP TEMPORARY TABLE IF EXISTS tmp_company_occ_calendar;
END
SQL;
    }

    private function companyOccupancyProcedureDown(): string
    {
        return str_replace(
            'COALESCE(br.CheckoutDate, br.departure_date)',
            'br.departure_date',
            $this->companyOccupancyProcedureUp()
        );
    }

    private function companyOccupancyDetailProcedureDown(): string
    {
        return str_replace(
            "COALESCE(NULLIF(GuestNationality, ''), NULLIF(SnapshotNationality, ''), '') Nationality",
            "COALESCE(NULLIF(SnapshotNationality, ''), 'VNM') Nationality",
            $this->companyOccupancyDetailProcedureUp()
        );
    }
};
