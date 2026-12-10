<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const SOURCE_CODE = 'MANAGEMENT_REVENUE_STATISTICS';
    private const REPORT_CODE = 'MANAGEMENT_REVENUE_STATISTICS';
    private const PROC_NAME = 'rpt_management_revenue_statistics';
    private const TEMPLATE_CODE = 'MANAGEMENT_REVENUE_STATISTICS_REFERENCE';

    public function up(): void
    {
        $db = DB::connection();
        $schema = $db->getDatabaseName();
        $provider = require database_path('report_templates/management_revenue_statistics_reference.php');
        $def = $provider->definition();

        if (in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            $db->unprepared('DROP PROCEDURE IF EXISTS `'.self::PROC_NAME.'`');
            $db->unprepared($this->procedureSql());
        }

        $db->transaction(function () use ($db, $schema, $def): void {
            $dsPayload = [
                'code' => self::SOURCE_CODE,
                'name' => 'Nguồn dữ liệu thống kê doanh thu điều hành',
                'description' => 'Chuyển đổi từ sp_232 / sp_223 / sp_065: tổng hợp doanh thu bộ phận (FO, HK, F&B, MICE) và chỉ số công suất điều hành theo Kỳ / MTD / YTD.',
                'source_type' => 'procedure',
                'schema_name' => $schema,
                'object_name' => self::PROC_NAME,
                'parameter_schema' => json_encode([
                    ['name' => 'p_from_date', 'mode' => 'IN', 'data_type' => 'date', 'database_type' => 'date', 'position' => 1, 'required' => true],
                    ['name' => 'p_to_date', 'mode' => 'IN', 'data_type' => 'date', 'database_type' => 'date', 'position' => 2, 'required' => true],
                    ['name' => 'p_is_not_tax', 'mode' => 'IN', 'data_type' => 'tinyint', 'database_type' => 'tinyint', 'position' => 3, 'required' => false],
                ], JSON_UNESCAPED_UNICODE),
                'field_schema' => json_encode([
                    ['name' => 'RowOrder', 'type' => 'integer', 'nullable' => false],
                    ['name' => 'SectionGroup', 'type' => 'string', 'nullable' => false],
                    ['name' => 'ItemCode', 'type' => 'string', 'nullable' => false],
                    ['name' => 'ItemName', 'type' => 'string', 'nullable' => false],
                    ['name' => 'SelectedAmount', 'type' => 'number', 'nullable' => false],
                    ['name' => 'MtdAmount', 'type' => 'number', 'nullable' => false],
                    ['name' => 'YtdAmount', 'type' => 'number', 'nullable' => false],
                ], JSON_UNESCAPED_UNICODE),
                'sample_parameters' => json_encode([
                    'p_from_date' => '2026-09-01',
                    'p_to_date' => '2026-09-11',
                    'p_is_not_tax' => 0,
                ]),
                'max_rows' => 200,
                'is_active' => 1,
                'last_discovered_at' => now(),
                'updated_at' => now(),
            ];

            $existingDs = $db->table('report_data_sources')->where('code', self::SOURCE_CODE)->first();
            if ($existingDs) {
                $db->table('report_data_sources')->where('id', $existingDs->id)->update($dsPayload);
                $dsId = (int) $existingDs->id;
            } else {
                $dsId = (int) $db->table('report_data_sources')->insertGetId($dsPayload + ['created_at' => now()]);
            }

            $tplPayload = [
                'group' => 'report',
                'name' => $def['name'],
                'report' => self::TEMPLATE_CODE,
                'report_data_source_id' => $dsId,
                'parameter_defaults' => json_encode(['p_is_not_tax' => 0]),
                'page_size' => $def['page_size'],
                'page_orientation' => $def['page_orientation'],
                'margin_top' => $def['margin_top'],
                'margin_bottom' => $def['margin_bottom'],
                'margin_left' => $def['margin_left'],
                'margin_right' => $def['margin_right'],
                'content_json' => json_encode($def['content_json'], JSON_UNESCAPED_UNICODE),
                'content_html' => $def['content_html'],
                'css' => $def['css'],
                'is_default' => 1,
                'version' => $def['version'],
                'updated_at' => now(),
            ];

            $existingTpl = $db->table('templates')->where('report', self::TEMPLATE_CODE)->first();
            if ($existingTpl) {
                $db->table('templates')->where('id', $existingTpl->id)->update($tplPayload);
                $tplId = (int) $existingTpl->id;
            } else {
                $tplId = (int) $db->table('templates')->insertGetId($tplPayload + ['created_at' => now()]);
            }

            $rdPayload = [
                'code' => self::REPORT_CODE,
                'name' => 'Báo cáo thống kê doanh thu điều hành',
                'group' => 'Báo cáo thống kê lễ tân',
                'description' => 'Tổng hợp doanh thu chi tiết theo bộ phận (FO, HK, F&B, MICE) và các chỉ số vận hành công suất kỳ hiện tại, MTD và YTD.',
                'report_data_source_id' => $dsId,
                'parameter_ui_schema' => json_encode([
                    ['name' => 'p_from_date', 'label' => 'Từ ngày', 'control' => 'date', 'default' => 'current_date', 'required' => true],
                    ['name' => 'p_to_date', 'label' => 'Đến ngày', 'control' => 'date', 'default' => 'current_date', 'required' => true],
                    ['name' => 'p_is_not_tax', 'label' => 'Chưa gồm thuế & phí', 'control' => 'checkbox', 'default' => false, 'required' => false],
                ], JSON_UNESCAPED_UNICODE),
                'sort_order' => 47,
                'is_active' => 1,
                'show_in_menu' => 1,
                'menu_locations' => json_encode(['frontdesk', 'reservation', 'management']),
                'menu_top_order' => 20,
                'menu_group_order' => 30,
                'menu_item_order' => 47,
                'updated_at' => now(),
            ];

            $existingRd = $db->table('report_definitions')->where('code', self::REPORT_CODE)->first();
            if ($existingRd) {
                $db->table('report_definitions')->where('id', $existingRd->id)->update($rdPayload);
                $rdId = (int) $existingRd->id;
            } else {
                $rdId = (int) $db->table('report_definitions')->insertGetId($rdPayload + ['created_at' => now()]);
            }

            $db->table('report_definition_template')->updateOrInsert(
                ['report_definition_id' => $rdId, 'template_id' => $tplId],
                ['is_default' => 1, 'sort_order' => 1, 'created_at' => now(), 'updated_at' => now()]
            );
        });
    }

    public function down(): void
    {
        $db = DB::connection();
        $db->transaction(function () use ($db): void {
            $rd = $db->table('report_definitions')->where('code', self::REPORT_CODE)->first();
            $tpl = $db->table('templates')->where('report', self::TEMPLATE_CODE)->first();
            if ($rd) {
                $db->table('report_definition_template')->where('report_definition_id', $rd->id)->delete();
                $db->table('report_definitions')->where('id', $rd->id)->delete();
            }
            if ($tpl) {
                $db->table('templates')->where('id', $tpl->id)->delete();
            }
            $db->table('report_data_sources')->where('code', self::SOURCE_CODE)->delete();
        });
        if (in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            $db->unprepared('DROP PROCEDURE IF EXISTS `'.self::PROC_NAME.'`');
        }
    }

    private function procedureSql(): string
    {
        return <<<'SQL'
CREATE PROCEDURE `rpt_management_revenue_statistics`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_is_not_tax TINYINT
)
    READS SQL DATA
BEGIN
    DECLARE v_from DATE DEFAULT COALESCE(p_from_date, CURRENT_DATE());
    DECLARE v_to DATE DEFAULT COALESCE(p_to_date, v_from);
    DECLARE v_not_tax TINYINT DEFAULT COALESCE(p_is_not_tax, 0);
    DECLARE v_month_start DATE;
    DECLARE v_year_start DATE;
    DECLARE v_scan_start DATE;
    DECLARE v_system_date DATE DEFAULT CURRENT_DATE();
    DECLARE v_op_date DATE DEFAULT NULL;
    DECLARE v_kpi_sel_start DATE;
    DECLARE v_kpi_mtd_start DATE;
    DECLARE v_kpi_ytd_start DATE;
    DECLARE v_eligible_rooms INT DEFAULT 0;

    IF v_to < v_from THEN
        SET v_to = v_from;
    END IF;

    SET v_month_start = DATE_FORMAT(v_to, '%Y-%m-01');
    SET v_year_start = DATE_FORMAT(v_to, '%Y-01-01');
    SET v_scan_start = LEAST(v_from, v_month_start, v_year_start);

    SELECT
        COALESCE(
            MAX(CASE
                WHEN LOWER(name) IN ('systemdate', 'system_date') AND TRIM(COALESCE(value, '')) REGEXP '^[0-9]{4}-[0-9]{2}-[0-9]{2}'
                    THEN STR_TO_DATE(LEFT(TRIM(value), 10), '%Y-%m-%d')
                ELSE NULL
            END),
            (SELECT DATE(sdr.system_date) FROM system_date_rolls AS sdr ORDER BY sdr.id DESC LIMIT 1),
            CURRENT_DATE()
        ),
        MAX(CASE
            WHEN LOWER(name) = 'operationdate' AND TRIM(COALESCE(value, '')) REGEXP '^[0-9]{4}[/-][0-9]{2}[/-][0-9]{2}'
                THEN STR_TO_DATE(REPLACE(LEFT(TRIM(value), 10), '/', '-'), '%Y-%m-%d')
            ELSE NULL
        END)
    INTO v_system_date, v_op_date
    FROM hotel_configs;

    SET v_kpi_sel_start = GREATEST(v_from, COALESCE(v_op_date, v_from));
    SET v_kpi_mtd_start = GREATEST(v_month_start, COALESCE(v_op_date, v_month_start));
    SET v_kpi_ytd_start = GREATEST(v_year_start, COALESCE(v_op_date, v_year_start));

    SELECT COUNT(*) INTO v_eligible_rooms
    FROM rooms r
    WHERE COALESCE(r.is_internal, 0) = 0
      AND r.room_number NOT LIKE '0%';

    DROP TEMPORARY TABLE IF EXISTS tmp_ms_fb_outlets;
    DROP TEMPORARY TABLE IF EXISTS tmp_ms_rev_raw;
    DROP TEMPORARY TABLE IF EXISTS tmp_ms_kpi;
    DROP TEMPORARY TABLE IF EXISTS tmp_ms_posted;
    DROP TEMPORARY TABLE IF EXISTS tmp_ms_future;
    DROP TEMPORARY TABLE IF EXISTS tmp_ms_out;

    CREATE TEMPORARY TABLE tmp_ms_fb_outlets (
        code VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL PRIMARY KEY
    );
    INSERT INTO tmp_ms_fb_outlets (code)
    SELECT DISTINCT o.code
    FROM outlets o
    WHERE o.department_code = 'FB'
      AND o.code IS NOT NULL
      AND o.code <> '';

    CREATE TEMPORARY TABLE tmp_ms_rev_raw (
        bill_date DATE NOT NULL,
        item_code VARCHAR(20) NOT NULL,
        amt DECIMAL(18, 2) NOT NULL DEFAULT 0.00,
        sc_amt DECIMAL(18, 2) NOT NULL DEFAULT 0.00,
        st_amt DECIMAL(18, 2) NOT NULL DEFAULT 0.00,
        vat_amt DECIMAL(18, 2) NOT NULL DEFAULT 0.00,
        is_paid TINYINT NOT NULL DEFAULT 0
    );

    INSERT INTO tmp_ms_rev_raw (bill_date, item_code, amt, sc_amt, st_amt, vat_amt, is_paid)
    SELECT
        DATE(sb.Date) AS bill_date,
        CASE
            WHEN sbd.ServiceId IN ('RM', 'CN')
             AND NOT (
                 sbd.ServiceId = 'RM'
                 AND COALESCE(br.is_day_use, 0) = 1
                 AND (br.actual_arrival_date IS NULL OR DATE(br.actual_arrival_date) = DATE(br.arrival_date))
             ) THEN 'FO-01'
            WHEN sbd.ServiceId = 'RM'
             AND COALESCE(br.is_day_use, 0) = 1
             AND (br.actual_arrival_date IS NULL OR DATE(br.actual_arrival_date) = DATE(br.arrival_date)) THEN 'FO-02'
            WHEN sbd.ServiceId = 'EB' THEN 'FO-03'
            WHEN sbd.ServiceId IN ('ER', 'EP', 'TE') THEN 'FO-04'
            WHEN sbd.ServiceId = 'SB' THEN 'FO-05'
            WHEN sbd.ServiceId = 'EI' THEN 'FO-06'
            WHEN sbd.ServiceId = 'LO' THEN 'FO-07'
            WHEN sbd.ServiceId = 'UP' THEN 'FO-08'
            WHEN sbd.ServiceId IN ('TO', 'XM', 'CM', 'XR', 'TK', 'PU', 'DO', 'XT', 'XK') THEN 'FO-09'
            WHEN sbd.ServiceId = 'RD' THEN 'FO-10'
            WHEN sbd.ServiceId = 'VA' THEN 'FO-12'
            WHEN sbd.ServiceId = 'NB' THEN 'FO-13'
            WHEN sbd.ServiceId IN ('V1', 'V2', 'V3') THEN 'FO-14'
            WHEN sbd.ServiceId = 'MB' THEN 'HK-01'
            WHEN sbd.ServiceId = 'LA' THEN 'HK-02'
            WHEN sbd.ServiceId IN ('BR', 'BK') THEN 'HK-03'
            WHEN sbd.ServiceId = 'BF' AND sb.ServiceId = 'RM' THEN 'FB-01'
            WHEN sbd.ServiceId IN ('AL', 'BD', 'BF', 'BU', 'BE') AND COALESCE(sb.ServiceId, '') <> 'RM' AND COALESCE(sb.Outlet, '') = 'RC' THEN 'FB-02'
            WHEN sbd.ServiceId = 'RF' AND fb.code IS NOT NULL THEN 'FB-03'
            WHEN sbd.ServiceId IN ('RB', 'CB', 'PC') AND fb.code IS NOT NULL THEN 'FB-04'
            WHEN sbd.ServiceId = 'SM' THEN 'FB-05'
            WHEN sbd.DepartmentId = 'FB' AND fb.code IS NOT NULL AND sbd.ServiceId NOT IN ('RF', 'RB', 'BF', 'MR', 'BT', 'CB', 'PC', 'WD', 'BQ', 'SM') THEN 'FB-06'
            WHEN sbd.ServiceId IN ('FU', 'HA', 'TG', 'DN', 'HN', 'LH', 'MR', 'WS') THEN 'MC-01'
            WHEN sbd.ServiceId IN ('MC', 'BH', 'IS', 'TT') THEN 'MC-02'
            WHEN sbd.ServiceId NOT IN ('RM','EB','ER','UP','EP','XM','PU','TO','EI','LO','CN','PH','MB','LA','BR','BK','SP','FB','RB','CB','PC','BU','AL','BD','BF','MC','BH','IS','TT','FU','HA','TG','SM','CM','SB','TE','BE','DO','TK','XT','RF','NB','RD','V1','V2','V3','VA','XK','DN','HN','LH','MR','WS')
                THEN 'FO-11'
            ELSE 'OTHER'
        END AS item_code,
        CASE WHEN v_not_tax = 1 THEN COALESCE(sbd.OriginalRate, 0) ELSE COALESCE(sbd.Amount, 0) END AS amt,
        COALESCE(sbd.ServiceChargeAmount, 0) AS sc_amt,
        COALESCE(sbd.SpecialTaxAmount, 0) AS st_amt,
        COALESCE(sbd.TaxAmount, 0) AS vat_amt,
        CASE WHEN sb.PaymentId IS NOT NULL AND TRIM(CAST(sb.PaymentId AS CHAR)) <> '' THEN 1 ELSE 0 END AS is_paid
    FROM service_bills sb
    INNER JOIN service_bill_details sbd ON sbd.BillServiceId = sb.Ma
    LEFT JOIN tmp_ms_fb_outlets fb ON fb.code = sb.Outlet
    LEFT JOIN booking_rooms br ON br.id = NULLIF(TRIM(sb.RentalRoomId1), '')
    WHERE COALESCE(sb.Edit, 0) = 0
      AND COALESCE(sb.Status, 1) <> 3
      AND COALESCE(sbd.Pack1, '') NOT IN ('MR', 'WD')
      AND DATE(sb.Date) BETWEEN v_scan_start AND v_to
      AND (
          sb.PaymentId IS NULL
          OR NOT EXISTS (
              SELECT 1
              FROM payments p
              INNER JOIN payment_methods pm ON (
                  pm.code = p.payment_method_id
                  OR CAST(pm.id AS CHAR) = p.payment_method_id
              )
              WHERE (p.id = sb.PaymentId OR p.legacy_id = sb.PaymentId)
                AND COALESCE(p.edit_flag, 0) = 0
                AND p.deleted_at IS NULL
                AND COALESCE(pm.is_free, 0) = 1
          )
      );

    CREATE TEMPORARY TABLE tmp_ms_posted (
        dt DATE NOT NULL,
        rental_room_id VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
        is_hu TINYINT NOT NULL DEFAULT 0,
        is_comp TINYINT NOT NULL DEFAULT 0,
        rm_amt DECIMAL(18, 2) NOT NULL DEFAULT 0.00,
        guests INT NOT NULL DEFAULT 0,
        PRIMARY KEY (dt, rental_room_id)
    );
    INSERT INTO tmp_ms_posted
    SELECT
        DATE(COALESCE(rnb.date, sb.Date)) AS dt,
        br.id AS rental_room_id,
        MAX(CASE WHEN UPPER(COALESCE(NULLIF(TRIM(rnb.rate_code), ''), br.rate_code, '')) = 'HU' THEN 1 ELSE 0 END) AS is_hu,
        MAX(CASE
            WHEN UPPER(COALESCE(NULLIF(TRIM(rnb.rate_code), ''), br.rate_code, '')) = 'FOC'
              OR (UPPER(COALESCE(NULLIF(TRIM(rnb.rate_code), ''), br.rate_code, '')) <> 'HU' AND COALESCE(sb.Amount, 0) = 0)
            THEN 1 ELSE 0
        END) AS is_comp,
        SUM(COALESCE(sb.Amount, 0)) AS rm_amt,
        COALESCE(MAX(rnb.adult), MAX(br.adults), 0) + COALESCE(MAX(rnb.child), MAX(br.children_qty), 0) AS guests
    FROM service_bills sb
    INNER JOIN room_night_bills rnb ON rnb.bill_id = sb.Ma AND rnb.is_room_night = 1
    INNER JOIN booking_rooms br ON br.id = COALESCE(NULLIF(TRIM(sb.RentalRoomId2), ''), NULLIF(TRIM(sb.RentalRoomId1), ''))
      AND br.deleted_at IS NULL
    INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL
    LEFT JOIN registration_statuses rs ON (rs.booking_status_id = b.registration_status_id OR rs.id = b.registration_status_id)
    LEFT JOIN rooms r ON r.room_number = br.room_number
    WHERE COALESCE(sb.Edit, 0) = 0
      AND COALESCE(sb.Status, 1) <> 3
      AND sb.ServiceId = 'RM'
      AND DATE(COALESCE(rnb.date, sb.Date)) BETWEEN v_scan_start AND LEAST(v_to, DATE_SUB(v_system_date, INTERVAL 1 DAY))
      AND COALESCE(rs.is_availability, 1) = 1
      AND COALESCE(r.is_internal, 0) = 0
      AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
    GROUP BY DATE(COALESCE(rnb.date, sb.Date)), br.id;

    CREATE TEMPORARY TABLE tmp_ms_future (
        arr DATE NOT NULL,
        dep DATE NOT NULL,
        is_day_use TINYINT NOT NULL,
        is_hu TINYINT NOT NULL,
        is_comp TINYINT NOT NULL,
        rate DECIMAL(18, 2) NOT NULL,
        guests INT NOT NULL
    );
    INSERT INTO tmp_ms_future
    SELECT
        DATE(br.arrival_date) AS arr,
        DATE(br.departure_date) AS dep,
        COALESCE(br.is_day_use, 0) AS is_day_use,
        CASE WHEN UPPER(COALESCE(br.rate_code, '')) = 'HU' THEN 1 ELSE 0 END AS is_hu,
        CASE WHEN UPPER(COALESCE(br.rate_code, '')) = 'FOC' OR (UPPER(COALESCE(br.rate_code, '')) <> 'HU' AND COALESCE(br.rate, 0) = 0) THEN 1 ELSE 0 END AS is_comp,
        COALESCE(br.rate, 0) AS rate,
        COALESCE(br.adults, 0) + COALESCE(br.children_qty, 0) AS guests
    FROM booking_rooms br
    INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL AND b.status NOT IN (3, 4)
    LEFT JOIN registration_statuses rs ON (rs.booking_status_id = b.registration_status_id OR rs.id = b.registration_status_id)
    LEFT JOIN rooms r ON r.room_number = br.room_number
    WHERE br.deleted_at IS NULL
      AND br.status IN (0, 1, 2)
      AND v_to >= v_system_date
      AND DATE(br.departure_date) >= v_system_date
      AND DATE(br.arrival_date) <= v_to
      AND COALESCE(rs.is_availability, 1) = 1
      AND COALESCE(r.is_internal, 0) = 0
      AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%');

    CREATE TEMPORARY TABLE tmp_ms_out (
        RowOrder INT NOT NULL,
        SectionGroup VARCHAR(120) NOT NULL,
        ItemCode VARCHAR(20) NOT NULL,
        ItemName VARCHAR(180) NOT NULL,
        SelectedAmount DECIMAL(18, 2) NOT NULL DEFAULT 0.00,
        MtdAmount DECIMAL(18, 2) NOT NULL DEFAULT 0.00,
        YtdAmount DECIMAL(18, 2) NOT NULL DEFAULT 0.00
    );

    INSERT INTO tmp_ms_out (RowOrder, SectionGroup, ItemCode, ItemName, SelectedAmount, MtdAmount, YtdAmount)
    SELECT
        m.ord,
        m.sec,
        m.code,
        m.name,
        COALESCE(SUM(CASE WHEN r.bill_date BETWEEN v_from AND v_to THEN r.amt ELSE 0 END), 0),
        COALESCE(SUM(CASE WHEN r.bill_date BETWEEN v_month_start AND v_to THEN r.amt ELSE 0 END), 0),
        COALESCE(SUM(CASE WHEN r.bill_date BETWEEN v_year_start AND v_to THEN r.amt ELSE 0 END), 0)
    FROM (
        SELECT 1 AS ord, 'I. Doanh thu Tiền sảnh (FO)' AS sec, 'FO-01' AS code, '1. Tiền phòng lưu trú (Room Charge)' AS name
        UNION ALL SELECT 2, 'I. Doanh thu Tiền sảnh (FO)', 'FO-02', '2. Phòng sử dụng trong ngày (Day Use)'
        UNION ALL SELECT 3, 'I. Doanh thu Tiền sảnh (FO)', 'FO-03', '3. Giường phụ (Extra Bed)'
        UNION ALL SELECT 4, 'I. Doanh thu Tiền sảnh (FO)', 'FO-04', '4. Phụ thu thêm người (Extra Person)'
        UNION ALL SELECT 5, 'I. Doanh thu Tiền sảnh (FO)', 'FO-05', '5. Sofa Bed'
        UNION ALL SELECT 6, 'I. Doanh thu Tiền sảnh (FO)', 'FO-06', '6. Nhận phòng sớm (Early Check-in)'
        UNION ALL SELECT 7, 'I. Doanh thu Tiền sảnh (FO)', 'FO-07', '7. Trả phòng muộn (Late Check-out)'
        UNION ALL SELECT 8, 'I. Doanh thu Tiền sảnh (FO)', 'FO-08', '8. Nâng hạng phòng (Upselling)'
        UNION ALL SELECT 9, 'I. Doanh thu Tiền sảnh (FO)', 'FO-09', '9. Tour & Thuê xe'
        UNION ALL SELECT 10, 'I. Doanh thu Tiền sảnh (FO)', 'FO-10', '10. Chuyển/Hoàn đặt cọc (RD)'
        UNION ALL SELECT 11, 'I. Doanh thu Tiền sảnh (FO)', 'FO-11', '11. Dịch vụ FO khác (Miscellaneous)'
        UNION ALL SELECT 12, 'I. Doanh thu Tiền sảnh (FO)', 'FO-12', '12. Doanh thu khác (Other Revenue)'
        UNION ALL SELECT 13, 'I. Doanh thu Tiền sảnh (FO)', 'FO-13', '13. Giường nội bộ (Internal Bed)'
        UNION ALL SELECT 14, 'I. Doanh thu Tiền sảnh (FO)', 'FO-14', '14. VIP Code'
        UNION ALL SELECT 16, 'II. Doanh thu Buồng phòng (HK)', 'HK-01', '1. Minibar'
        UNION ALL SELECT 17, 'II. Doanh thu Buồng phòng (HK)', 'HK-02', '2. Giặt ủi (Laundry)'
        UNION ALL SELECT 18, 'II. Doanh thu Buồng phòng (HK)', 'HK-03', '3. Bồi thường / Đổ vỡ (Broken)'
        UNION ALL SELECT 20, 'III. Doanh thu Ẩm thực (F&B)', 'FB-01', '1. Ăn sáng tách gói (BF on RM)'
        UNION ALL SELECT 21, 'III. Doanh thu Ẩm thực (F&B)', 'FB-02', '2. Ăn sáng bán lẻ (BF Charge)'
        UNION ALL SELECT 22, 'III. Doanh thu Ẩm thực (F&B)', 'FB-03', '3. Thức ăn (Food)'
        UNION ALL SELECT 23, 'III. Doanh thu Ẩm thực (F&B)', 'FB-04', '4. Đồ uống (Beverage)'
        UNION ALL SELECT 24, 'III. Doanh thu Ẩm thực (F&B)', 'FB-05', '5. Thực đơn trọn gói (Set Menu)'
        UNION ALL SELECT 25, 'III. Doanh thu Ẩm thực (F&B)', 'FB-06', '6. Doanh thu F&B khác'
        UNION ALL SELECT 27, 'IV. Doanh thu Hội nghị (MICE)', 'MC-01', '1. Hội nghị & Tiệc (MICE)'
        UNION ALL SELECT 28, 'IV. Doanh thu Hội nghị (MICE)', 'MC-02', '2. Dịch vụ MICE khác'
    ) m
    LEFT JOIN tmp_ms_rev_raw r ON r.item_code = m.code
    GROUP BY m.ord, m.sec, m.code, m.name;

    INSERT INTO tmp_ms_out (RowOrder, SectionGroup, ItemCode, ItemName, SelectedAmount, MtdAmount, YtdAmount)
    SELECT
        g.ord,
        g.sec,
        g.code,
        g.name,
        COALESCE(a.sel_amt, 0),
        COALESCE(a.mtd_amt, 0),
        COALESCE(a.ytd_amt, 0)
    FROM (
        SELECT 15 AS ord, 'I. Doanh thu Tiền sảnh (FO)' AS sec, 'FO-SUM' AS code, 'Cộng Doanh thu Tiền sảnh (FO Revenue)' AS name, 'FO-' AS prefix
        UNION ALL SELECT 19, 'II. Doanh thu Buồng phòng (HK)', 'HK-SUM', 'Cộng Doanh thu Buồng phòng (HK Revenue)', 'HK-'
        UNION ALL SELECT 26, 'III. Doanh thu Ẩm thực (F&B)', 'FB-SUM', 'Cộng Doanh thu Ẩm thực (F&B Revenue)', 'FB-'
        UNION ALL SELECT 29, 'IV. Doanh thu Hội nghị (MICE)', 'MC-SUM', 'Cộng Doanh thu Hội nghị (MICE Revenue)', 'MC-'
    ) g
    LEFT JOIN (
        SELECT
            CONCAT(LEFT(item_code, 2), '-') AS prefix,
            SUM(CASE WHEN bill_date BETWEEN v_from AND v_to THEN amt ELSE 0 END) AS sel_amt,
            SUM(CASE WHEN bill_date BETWEEN v_month_start AND v_to THEN amt ELSE 0 END) AS mtd_amt,
            SUM(CASE WHEN bill_date BETWEEN v_year_start AND v_to THEN amt ELSE 0 END) AS ytd_amt
        FROM tmp_ms_rev_raw
        WHERE LEFT(item_code, 3) IN ('FO-', 'HK-', 'FB-', 'MC-')
        GROUP BY CONCAT(LEFT(item_code, 2), '-')
    ) a ON a.prefix = g.prefix;

    INSERT INTO tmp_ms_out (RowOrder, SectionGroup, ItemCode, ItemName, SelectedAmount, MtdAmount, YtdAmount)
    SELECT m.ord, 'V. Tổng hợp Thuế & Thanh toán', m.code, m.name,
        CASE m.code WHEN 'TOT-01' THEN t.rev_sel WHEN 'TOT-02' THEN t.sc_sel WHEN 'TOT-03' THEN t.st_sel WHEN 'TOT-04' THEN t.vat_sel WHEN 'TOT-05' THEN t.paid_sel ELSE t.unpaid_sel END,
        CASE m.code WHEN 'TOT-01' THEN t.rev_mtd WHEN 'TOT-02' THEN t.sc_mtd WHEN 'TOT-03' THEN t.st_mtd WHEN 'TOT-04' THEN t.vat_mtd WHEN 'TOT-05' THEN t.paid_mtd ELSE t.unpaid_mtd END,
        CASE m.code WHEN 'TOT-01' THEN t.rev_ytd WHEN 'TOT-02' THEN t.sc_ytd WHEN 'TOT-03' THEN t.st_ytd WHEN 'TOT-04' THEN t.vat_ytd WHEN 'TOT-05' THEN t.paid_ytd ELSE t.unpaid_ytd END
    FROM (
        SELECT 30 AS ord, 'TOT-01' AS code, 'Tổng Doanh thu (Total Revenue)' AS name
        UNION ALL SELECT 31, 'TOT-02', 'Phí phục vụ (Service Charge)'
        UNION ALL SELECT 32, 'TOT-03', 'Thuế TTĐB (Special Tax)'
        UNION ALL SELECT 33, 'TOT-04', 'Thuế GTGT (VAT)'
        UNION ALL SELECT 34, 'TOT-05', 'Dịch vụ đã thanh toán (Service Paid)'
        UNION ALL SELECT 35, 'TOT-06', 'Dịch vụ chưa thanh toán (Unpaid)'
    ) m
    CROSS JOIN (
        SELECT
            COALESCE(SUM(CASE WHEN bill_date BETWEEN v_from AND v_to THEN amt ELSE 0 END), 0) AS rev_sel,
            COALESCE(SUM(CASE WHEN bill_date BETWEEN v_month_start AND v_to THEN amt ELSE 0 END), 0) AS rev_mtd,
            COALESCE(SUM(CASE WHEN bill_date BETWEEN v_year_start AND v_to THEN amt ELSE 0 END), 0) AS rev_ytd,
            COALESCE(SUM(CASE WHEN bill_date BETWEEN v_from AND v_to THEN sc_amt ELSE 0 END), 0) AS sc_sel,
            COALESCE(SUM(CASE WHEN bill_date BETWEEN v_month_start AND v_to THEN sc_amt ELSE 0 END), 0) AS sc_mtd,
            COALESCE(SUM(CASE WHEN bill_date BETWEEN v_year_start AND v_to THEN sc_amt ELSE 0 END), 0) AS sc_ytd,
            COALESCE(SUM(CASE WHEN bill_date BETWEEN v_from AND v_to THEN st_amt ELSE 0 END), 0) AS st_sel,
            COALESCE(SUM(CASE WHEN bill_date BETWEEN v_month_start AND v_to THEN st_amt ELSE 0 END), 0) AS st_mtd,
            COALESCE(SUM(CASE WHEN bill_date BETWEEN v_year_start AND v_to THEN st_amt ELSE 0 END), 0) AS st_ytd,
            COALESCE(SUM(CASE WHEN bill_date BETWEEN v_from AND v_to THEN vat_amt ELSE 0 END), 0) AS vat_sel,
            COALESCE(SUM(CASE WHEN bill_date BETWEEN v_month_start AND v_to THEN vat_amt ELSE 0 END), 0) AS vat_mtd,
            COALESCE(SUM(CASE WHEN bill_date BETWEEN v_year_start AND v_to THEN vat_amt ELSE 0 END), 0) AS vat_ytd,
            COALESCE(SUM(CASE WHEN is_paid = 1 AND bill_date BETWEEN v_from AND v_to THEN amt ELSE 0 END), 0) AS paid_sel,
            COALESCE(SUM(CASE WHEN is_paid = 1 AND bill_date BETWEEN v_month_start AND v_to THEN amt ELSE 0 END), 0) AS paid_mtd,
            COALESCE(SUM(CASE WHEN is_paid = 1 AND bill_date BETWEEN v_year_start AND v_to THEN amt ELSE 0 END), 0) AS paid_ytd,
            COALESCE(SUM(CASE WHEN is_paid = 0 AND bill_date BETWEEN v_from AND v_to THEN amt ELSE 0 END), 0) AS unpaid_sel,
            COALESCE(SUM(CASE WHEN is_paid = 0 AND bill_date BETWEEN v_month_start AND v_to THEN amt ELSE 0 END), 0) AS unpaid_mtd,
            COALESCE(SUM(CASE WHEN is_paid = 0 AND bill_date BETWEEN v_year_start AND v_to THEN amt ELSE 0 END), 0) AS unpaid_ytd
        FROM tmp_ms_rev_raw
    ) t;

    CREATE TEMPORARY TABLE tmp_ms_kpi (
        period_key VARCHAR(10) NOT NULL PRIMARY KEY,
        tot_rooms BIGINT NOT NULL DEFAULT 0,
        ooo BIGINT NOT NULL DEFAULT 0,
        oos BIGINT NOT NULL DEFAULT 0,
        occ BIGINT NOT NULL DEFAULT 0,
        hu BIGINT NOT NULL DEFAULT 0,
        comp BIGINT NOT NULL DEFAULT 0,
        rm_rev DECIMAL(18, 2) NOT NULL DEFAULT 0.00,
        arr BIGINT NOT NULL DEFAULT 0,
        dep BIGINT NOT NULL DEFAULT 0,
        dayuse BIGINT NOT NULL DEFAULT 0,
        noshow BIGINT NOT NULL DEFAULT 0,
        cancels BIGINT NOT NULL DEFAULT 0,
        guests BIGINT NOT NULL DEFAULT 0
    );

    INSERT INTO tmp_ms_kpi (period_key, tot_rooms)
    SELECT 'SEL', CASE WHEN v_kpi_sel_start <= v_to THEN v_eligible_rooms * (DATEDIFF(v_to, v_kpi_sel_start) + 1) ELSE 0 END
    UNION ALL
    SELECT 'MTD', CASE WHEN v_kpi_mtd_start <= v_to THEN v_eligible_rooms * (DATEDIFF(v_to, v_kpi_mtd_start) + 1) ELSE 0 END
    UNION ALL
    SELECT 'YTD', CASE WHEN v_kpi_ytd_start <= v_to THEN v_eligible_rooms * (DATEDIFF(v_to, v_kpi_ytd_start) + 1) ELSE 0 END;

    UPDATE tmp_ms_kpi k
    LEFT JOIN (
        SELECT
            p.period_key,
            COALESCE(SUM(CASE WHEN UPPER(COALESCE(rl.lock_type, '')) = 'OOO' THEN GREATEST(DATEDIFF(LEAST(DATE(rl.end_date), p.e), GREATEST(DATE(rl.start_date), p.s)) + 1, 0) ELSE 0 END), 0) AS ooo,
            COALESCE(SUM(CASE WHEN UPPER(COALESCE(rl.lock_type, '')) = 'OOS' THEN GREATEST(DATEDIFF(LEAST(DATE(rl.end_date), p.e), GREATEST(DATE(rl.start_date), p.s)) + 1, 0) ELSE 0 END), 0) AS oos
        FROM (
            SELECT 'SEL' AS period_key, v_kpi_sel_start AS s, v_to AS e
            UNION ALL SELECT 'MTD', v_kpi_mtd_start, v_to
            UNION ALL SELECT 'YTD', v_kpi_ytd_start, v_to
        ) p
        LEFT JOIN room_locks rl ON COALESCE(rl.is_active, 1) = 1
          AND COALESCE(rl.status, '1') <> '2'
          AND DATE(rl.end_date) >= p.s
          AND DATE(rl.start_date) <= p.e
        LEFT JOIN rooms r ON r.room_number = rl.room_number
        WHERE p.s <= p.e AND (rl.id IS NULL OR (COALESCE(r.is_internal, 0) = 0 AND rl.room_number NOT LIKE '0%'))
        GROUP BY p.period_key
    ) lk ON lk.period_key = k.period_key
    SET k.ooo = COALESCE(lk.ooo, 0),
        k.oos = COALESCE(lk.oos, 0);

    UPDATE tmp_ms_kpi k
    LEFT JOIN (
        SELECT
            p.period_key,
            COUNT(mp.rental_room_id) AS occ,
            COALESCE(SUM(mp.is_hu), 0) AS hu,
            COALESCE(SUM(mp.is_comp), 0) AS comp,
            COALESCE(SUM(mp.rm_amt), 0) AS rm_rev,
            COALESCE(SUM(mp.guests), 0) AS guests
        FROM (
            SELECT 'SEL' AS period_key, v_kpi_sel_start AS s, v_to AS e
            UNION ALL SELECT 'MTD', v_kpi_mtd_start, v_to
            UNION ALL SELECT 'YTD', v_kpi_ytd_start, v_to
        ) p
        LEFT JOIN tmp_ms_posted mp ON mp.dt BETWEEN p.s AND LEAST(p.e, DATE_SUB(v_system_date, INTERVAL 1 DAY))
        GROUP BY p.period_key
    ) po ON po.period_key = k.period_key
    SET k.occ = COALESCE(po.occ, 0),
        k.hu = COALESCE(po.hu, 0),
        k.comp = COALESCE(po.comp, 0),
        k.rm_rev = COALESCE(po.rm_rev, 0),
        k.guests = COALESCE(po.guests, 0);

    UPDATE tmp_ms_kpi k
    LEFT JOIN (
        SELECT
            f.period_key,
            COALESCE(SUM(f.nights), 0) AS occ,
            COALESCE(SUM(f.is_hu * f.nights), 0) AS hu,
            COALESCE(SUM(f.is_comp * f.nights), 0) AS comp,
            COALESCE(SUM(f.rate * f.nights), 0) AS rm_rev,
            COALESCE(SUM(f.guests * f.nights), 0) AS guests
        FROM (
            SELECT
                p.period_key,
                CASE
                    WHEN f0.arr IS NULL THEN 0
                    WHEN f0.arr = f0.dep AND f0.is_day_use = 1 AND f0.arr BETWEEN p.s AND p.e THEN 1
                    ELSE GREATEST(DATEDIFF(LEAST(f0.dep, DATE_ADD(p.e, INTERVAL 1 DAY)), GREATEST(f0.arr, p.s)), 0)
                END AS nights,
                COALESCE(f0.is_hu, 0) AS is_hu,
                COALESCE(f0.is_comp, 0) AS is_comp,
                COALESCE(f0.rate, 0) AS rate,
                COALESCE(f0.guests, 0) AS guests
            FROM (
                SELECT 'SEL' AS period_key, GREATEST(v_kpi_sel_start, v_system_date) AS s, v_to AS e
                UNION ALL SELECT 'MTD', GREATEST(v_kpi_mtd_start, v_system_date), v_to
                UNION ALL SELECT 'YTD', GREATEST(v_kpi_ytd_start, v_system_date), v_to
            ) p
            LEFT JOIN tmp_ms_future f0 ON p.s <= p.e AND f0.dep >= p.s AND f0.arr <= p.e
        ) f
        GROUP BY f.period_key
    ) fu ON fu.period_key = k.period_key
    SET k.occ = k.occ + COALESCE(fu.occ, 0),
        k.hu = k.hu + COALESCE(fu.hu, 0),
        k.comp = k.comp + COALESCE(fu.comp, 0),
        k.rm_rev = k.rm_rev + COALESCE(fu.rm_rev, 0),
        k.guests = k.guests + COALESCE(fu.guests, 0);

    UPDATE tmp_ms_kpi k
    LEFT JOIN (
        SELECT
            p.period_key,
            COALESCE(SUM(CASE WHEN br.status IN (0,1,2) AND COALESCE(rs.is_availability, 1) = 1 AND DATE(br.arrival_date) BETWEEN p.s AND p.e THEN 1 ELSE 0 END), 0) AS arr,
            COALESCE(SUM(CASE WHEN br.status IN (0,1,2) AND COALESCE(rs.is_availability, 1) = 1 AND DATE(COALESCE(br.CheckoutDate, br.departure_date)) BETWEEN p.s AND p.e THEN 1 ELSE 0 END), 0) AS dep,
            COALESCE(SUM(CASE WHEN br.status IN (0,1,2) AND COALESCE(rs.is_availability, 1) = 1 AND COALESCE(br.is_day_use, 0) = 1 AND DATE(br.arrival_date) BETWEEN p.s AND p.e THEN 1 ELSE 0 END), 0) AS dayuse,
            COALESCE(SUM(CASE WHEN br.status = 4 AND DATE(br.arrival_date) BETWEEN p.s AND p.e THEN 1 ELSE 0 END), 0) AS noshow,
            COALESCE(SUM(CASE WHEN br.status = 3 AND DATE(br.arrival_date) BETWEEN p.s AND p.e THEN 1 ELSE 0 END), 0) AS cancels
        FROM (
            SELECT 'SEL' AS period_key, v_kpi_sel_start AS s, v_to AS e
            UNION ALL SELECT 'MTD', v_kpi_mtd_start, v_to
            UNION ALL SELECT 'YTD', v_kpi_ytd_start, v_to
        ) p
        INNER JOIN booking_rooms br ON br.deleted_at IS NULL
          AND br.status IN (0, 1, 2, 3, 4)
          AND (
              DATE(br.arrival_date) BETWEEN p.s AND p.e
              OR DATE(COALESCE(br.CheckoutDate, br.departure_date)) BETWEEN p.s AND p.e
          )
        INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL
        LEFT JOIN registration_statuses rs ON (rs.booking_status_id = b.registration_status_id OR rs.id = b.registration_status_id)
        LEFT JOIN rooms r ON r.room_number = br.room_number
        WHERE COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
        GROUP BY p.period_key
    ) mv ON mv.period_key = k.period_key
    SET k.arr = COALESCE(mv.arr, 0),
        k.dep = COALESCE(mv.dep, 0),
        k.dayuse = COALESCE(mv.dayuse, 0),
        k.noshow = COALESCE(mv.noshow, 0),
        k.cancels = COALESCE(mv.cancels, 0);

    INSERT INTO tmp_ms_out (RowOrder, SectionGroup, ItemCode, ItemName, SelectedAmount, MtdAmount, YtdAmount)
    SELECT
        m.ord,
        'VI. Chỉ số Công suất & Vận hành (sp_065)',
        m.code,
        m.name,
        CASE m.code
            WHEN 'KPI-01' THEN k.sel_tot
            WHEN 'KPI-02' THEN k.sel_ooo
            WHEN 'KPI-03' THEN k.sel_oos
            WHEN 'KPI-04' THEN k.sel_avl
            WHEN 'KPI-05' THEN k.sel_occ
            WHEN 'KPI-06' THEN k.sel_hu
            WHEN 'KPI-07' THEN k.sel_comp
            WHEN 'KPI-08' THEN ROUND(CASE WHEN k.sel_avl > 0 THEN k.sel_occ * 100.0 / k.sel_avl ELSE 0 END, 2)
            WHEN 'KPI-09' THEN ROUND(CASE WHEN (k.sel_occ - k.sel_hu) > 0 THEN k.sel_rev / (k.sel_occ - k.sel_hu) ELSE 0 END, 0)
            WHEN 'KPI-10' THEN ROUND(CASE WHEN k.sel_avl > 0 THEN k.sel_rev / k.sel_avl ELSE 0 END, 0)
            WHEN 'KPI-11' THEN k.sel_arr
            WHEN 'KPI-12' THEN k.sel_dep
            WHEN 'KPI-13' THEN k.sel_du
            WHEN 'KPI-14' THEN k.sel_ns
            WHEN 'KPI-15' THEN k.sel_cn
            ELSE k.sel_gst
        END,
        CASE m.code
            WHEN 'KPI-01' THEN k.mtd_tot
            WHEN 'KPI-02' THEN k.mtd_ooo
            WHEN 'KPI-03' THEN k.mtd_oos
            WHEN 'KPI-04' THEN k.mtd_avl
            WHEN 'KPI-05' THEN k.mtd_occ
            WHEN 'KPI-06' THEN k.mtd_hu
            WHEN 'KPI-07' THEN k.mtd_comp
            WHEN 'KPI-08' THEN ROUND(CASE WHEN k.mtd_avl > 0 THEN k.mtd_occ * 100.0 / k.mtd_avl ELSE 0 END, 2)
            WHEN 'KPI-09' THEN ROUND(CASE WHEN (k.mtd_occ - k.mtd_hu) > 0 THEN k.mtd_rev / (k.mtd_occ - k.mtd_hu) ELSE 0 END, 0)
            WHEN 'KPI-10' THEN ROUND(CASE WHEN k.mtd_avl > 0 THEN k.mtd_rev / k.mtd_avl ELSE 0 END, 0)
            WHEN 'KPI-11' THEN k.mtd_arr
            WHEN 'KPI-12' THEN k.mtd_dep
            WHEN 'KPI-13' THEN k.mtd_du
            WHEN 'KPI-14' THEN k.mtd_ns
            WHEN 'KPI-15' THEN k.mtd_cn
            ELSE k.mtd_gst
        END,
        CASE m.code
            WHEN 'KPI-01' THEN k.ytd_tot
            WHEN 'KPI-02' THEN k.ytd_ooo
            WHEN 'KPI-03' THEN k.ytd_oos
            WHEN 'KPI-04' THEN k.ytd_avl
            WHEN 'KPI-05' THEN k.ytd_occ
            WHEN 'KPI-06' THEN k.ytd_hu
            WHEN 'KPI-07' THEN k.ytd_comp
            WHEN 'KPI-08' THEN ROUND(CASE WHEN k.ytd_avl > 0 THEN k.ytd_occ * 100.0 / k.ytd_avl ELSE 0 END, 2)
            WHEN 'KPI-09' THEN ROUND(CASE WHEN (k.ytd_occ - k.ytd_hu) > 0 THEN k.ytd_rev / (k.ytd_occ - k.ytd_hu) ELSE 0 END, 0)
            WHEN 'KPI-10' THEN ROUND(CASE WHEN k.ytd_avl > 0 THEN k.ytd_rev / k.ytd_avl ELSE 0 END, 0)
            WHEN 'KPI-11' THEN k.ytd_arr
            WHEN 'KPI-12' THEN k.ytd_dep
            WHEN 'KPI-13' THEN k.ytd_du
            WHEN 'KPI-14' THEN k.ytd_ns
            WHEN 'KPI-15' THEN k.ytd_cn
            ELSE k.ytd_gst
        END
    FROM (
        SELECT 36 AS ord, 'KPI-01' AS code, 'Tổng số đêm phòng (Total Room Nights)' AS name
        UNION ALL SELECT 37, 'KPI-02', 'Phòng khóa bảo trì (OOO)'
        UNION ALL SELECT 38, 'KPI-03', 'Phòng tạm ngưng (OOS)'
        UNION ALL SELECT 39, 'KPI-04', 'Phòng sẵn sàng bán (Available)'
        UNION ALL SELECT 40, 'KPI-05', 'Tổng đêm phòng đã ở/bán (Occupied)'
        UNION ALL SELECT 41, 'KPI-06', 'Phòng nội bộ (House Use)'
        UNION ALL SELECT 42, 'KPI-07', 'Phòng miễn phí (Complimentary)'
        UNION ALL SELECT 43, 'KPI-08', 'Công suất phòng (%) (Occupancy %)'
        UNION ALL SELECT 44, 'KPI-09', 'Giá phòng bình quân (ARR w/o HU)'
        UNION ALL SELECT 45, 'KPI-10', 'Doanh thu / Phòng sẵn sàng (RevPAR)'
        UNION ALL SELECT 46, 'KPI-11', 'Phòng khách đến (Arrivals)'
        UNION ALL SELECT 47, 'KPI-12', 'Phòng khách đi (Departures)'
        UNION ALL SELECT 48, 'KPI-13', 'Phòng trong ngày (Day Use)'
        UNION ALL SELECT 49, 'KPI-14', 'Phòng No-Show'
        UNION ALL SELECT 50, 'KPI-15', 'Phòng hủy (Cancellations)'
        UNION ALL SELECT 51, 'KPI-16', 'Tổng số lượt khách (Total Guests)'
    ) m
    CROSS JOIN (
        SELECT
            MAX(CASE WHEN period_key = 'SEL' THEN tot_rooms END) AS sel_tot,
            MAX(CASE WHEN period_key = 'MTD' THEN tot_rooms END) AS mtd_tot,
            MAX(CASE WHEN period_key = 'YTD' THEN tot_rooms END) AS ytd_tot,
            MAX(CASE WHEN period_key = 'SEL' THEN ooo END) AS sel_ooo,
            MAX(CASE WHEN period_key = 'MTD' THEN ooo END) AS mtd_ooo,
            MAX(CASE WHEN period_key = 'YTD' THEN ooo END) AS ytd_ooo,
            MAX(CASE WHEN period_key = 'SEL' THEN oos END) AS sel_oos,
            MAX(CASE WHEN period_key = 'MTD' THEN oos END) AS mtd_oos,
            MAX(CASE WHEN period_key = 'YTD' THEN oos END) AS ytd_oos,
            MAX(CASE WHEN period_key = 'SEL' THEN GREATEST(tot_rooms - ooo, 0) END) AS sel_avl,
            MAX(CASE WHEN period_key = 'MTD' THEN GREATEST(tot_rooms - ooo, 0) END) AS mtd_avl,
            MAX(CASE WHEN period_key = 'YTD' THEN GREATEST(tot_rooms - ooo, 0) END) AS ytd_avl,
            MAX(CASE WHEN period_key = 'SEL' THEN occ END) AS sel_occ,
            MAX(CASE WHEN period_key = 'MTD' THEN occ END) AS mtd_occ,
            MAX(CASE WHEN period_key = 'YTD' THEN occ END) AS ytd_occ,
            MAX(CASE WHEN period_key = 'SEL' THEN hu END) AS sel_hu,
            MAX(CASE WHEN period_key = 'MTD' THEN hu END) AS mtd_hu,
            MAX(CASE WHEN period_key = 'YTD' THEN hu END) AS ytd_hu,
            MAX(CASE WHEN period_key = 'SEL' THEN comp END) AS sel_comp,
            MAX(CASE WHEN period_key = 'MTD' THEN comp END) AS mtd_comp,
            MAX(CASE WHEN period_key = 'YTD' THEN comp END) AS ytd_comp,
            MAX(CASE WHEN period_key = 'SEL' THEN rm_rev END) AS sel_rev,
            MAX(CASE WHEN period_key = 'MTD' THEN rm_rev END) AS mtd_rev,
            MAX(CASE WHEN period_key = 'YTD' THEN rm_rev END) AS ytd_rev,
            MAX(CASE WHEN period_key = 'SEL' THEN arr END) AS sel_arr,
            MAX(CASE WHEN period_key = 'MTD' THEN arr END) AS mtd_arr,
            MAX(CASE WHEN period_key = 'YTD' THEN arr END) AS ytd_arr,
            MAX(CASE WHEN period_key = 'SEL' THEN dep END) AS sel_dep,
            MAX(CASE WHEN period_key = 'MTD' THEN dep END) AS mtd_dep,
            MAX(CASE WHEN period_key = 'YTD' THEN dep END) AS ytd_dep,
            MAX(CASE WHEN period_key = 'SEL' THEN dayuse END) AS sel_du,
            MAX(CASE WHEN period_key = 'MTD' THEN dayuse END) AS mtd_du,
            MAX(CASE WHEN period_key = 'YTD' THEN dayuse END) AS ytd_du,
            MAX(CASE WHEN period_key = 'SEL' THEN noshow END) AS sel_ns,
            MAX(CASE WHEN period_key = 'MTD' THEN noshow END) AS mtd_ns,
            MAX(CASE WHEN period_key = 'YTD' THEN noshow END) AS ytd_ns,
            MAX(CASE WHEN period_key = 'SEL' THEN cancels END) AS sel_cn,
            MAX(CASE WHEN period_key = 'MTD' THEN cancels END) AS mtd_cn,
            MAX(CASE WHEN period_key = 'YTD' THEN cancels END) AS ytd_cn,
            MAX(CASE WHEN period_key = 'SEL' THEN guests END) AS sel_gst,
            MAX(CASE WHEN period_key = 'MTD' THEN guests END) AS mtd_gst,
            MAX(CASE WHEN period_key = 'YTD' THEN guests END) AS ytd_gst
        FROM tmp_ms_kpi
    ) k;

    SELECT
        RowOrder,
        SectionGroup,
        ItemCode,
        ItemName,
        SelectedAmount,
        MtdAmount,
        YtdAmount
    FROM tmp_ms_out
    ORDER BY RowOrder;

    DROP TEMPORARY TABLE IF EXISTS tmp_ms_fb_outlets;
    DROP TEMPORARY TABLE IF EXISTS tmp_ms_rev_raw;
    DROP TEMPORARY TABLE IF EXISTS tmp_ms_kpi;
    DROP TEMPORARY TABLE IF EXISTS tmp_ms_posted;
    DROP TEMPORARY TABLE IF EXISTS tmp_ms_future;
    DROP TEMPORARY TABLE IF EXISTS tmp_ms_out;
END
SQL;
    }
};
