<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const SOURCE_CODE = 'STARLET_ROOM_FORECAST';
    private const REPORT_CODE = 'STARLET_ROOM_FORECAST';
    private const PROC_NAME = 'rpt_starlet_room_forecast';
    private const TEMPLATE_CODE = 'STARLET_ROOM_FORECAST_REFERENCE';

    public function up(): void
    {
        $db = DB::connection();
        $schema = $db->getDatabaseName();
        $provider = require database_path('report_templates/starlet_room_forecast_reference.php');
        $def = $provider->definition();

        if (in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            $db->unprepared('DROP PROCEDURE IF EXISTS `'.self::PROC_NAME.'`');
            $db->unprepared($this->procedureSql());
        }

        $db->transaction(function () use ($db, $schema, $def): void {
            $dsPayload = [
                'code' => self::SOURCE_CODE,
                'name' => 'Nguồn dữ liệu dự báo phòng Starlet',
                'description' => 'Chuyển đổi từ sp_283: dự báo công suất, trạng thái DEF/TEN/ALM, khách và doanh thu phòng theo từng ngày.',
                'source_type' => 'procedure',
                'schema_name' => $schema,
                'object_name' => self::PROC_NAME,
                'parameter_schema' => json_encode([
                    ['name' => 'p_from_date', 'mode' => 'IN', 'data_type' => 'date', 'database_type' => 'date', 'position' => 1, 'required' => true],
                    ['name' => 'p_to_date', 'mode' => 'IN', 'data_type' => 'date', 'database_type' => 'date', 'position' => 2, 'required' => true],
                    ['name' => 'p_area', 'mode' => 'IN', 'data_type' => 'varchar', 'database_type' => 'varchar(50)', 'position' => 3, 'required' => false],
                    ['name' => 'p_include_breakfast', 'mode' => 'IN', 'data_type' => 'tinyint', 'database_type' => 'tinyint', 'position' => 4, 'required' => false],
                ], JSON_UNESCAPED_UNICODE),
                'field_schema' => json_encode([
                    ['name' => 'DateRaw', 'type' => 'string', 'nullable' => false],
                    ['name' => 'DateDisplay', 'type' => 'string', 'nullable' => false],
                    ['name' => 'TotalRooms', 'type' => 'integer', 'nullable' => false],
                    ['name' => 'OutOfOrder', 'type' => 'integer', 'nullable' => false],
                    ['name' => 'OutOfService', 'type' => 'integer', 'nullable' => false],
                    ['name' => 'InventoryAvailable', 'type' => 'integer', 'nullable' => false],
                    ['name' => 'OccRooms', 'type' => 'integer', 'nullable' => false],
                    ['name' => 'HouseUse', 'type' => 'integer', 'nullable' => false],
                    ['name' => 'Complimentary', 'type' => 'integer', 'nullable' => false],
                    ['name' => 'PaidOcc', 'type' => 'integer', 'nullable' => false],
                    ['name' => 'PercentOcc', 'type' => 'number', 'nullable' => false],
                    ['name' => 'PercentOccPaid', 'type' => 'number', 'nullable' => false],
                    ['name' => 'DefRooms', 'type' => 'integer', 'nullable' => false],
                    ['name' => 'TenRooms', 'type' => 'integer', 'nullable' => false],
                    ['name' => 'AlmRooms', 'type' => 'integer', 'nullable' => false],
                    ['name' => 'ArrRooms', 'type' => 'integer', 'nullable' => false],
                    ['name' => 'DepRooms', 'type' => 'integer', 'nullable' => false],
                    ['name' => 'DayUseRooms', 'type' => 'integer', 'nullable' => false],
                    ['name' => 'NoShowRooms', 'type' => 'integer', 'nullable' => false],
                    ['name' => 'CancelledRooms', 'type' => 'integer', 'nullable' => false],
                    ['name' => 'ExtraBed', 'type' => 'integer', 'nullable' => false],
                    ['name' => 'Adults', 'type' => 'integer', 'nullable' => false],
                    ['name' => 'Children', 'type' => 'integer', 'nullable' => false],
                    ['name' => 'TotalPax', 'type' => 'integer', 'nullable' => false],
                    ['name' => 'RMRev', 'type' => 'number', 'nullable' => false],
                    ['name' => 'AvgRate', 'type' => 'number', 'nullable' => false],
                    ['name' => 'RevPAR', 'type' => 'number', 'nullable' => false],
                ], JSON_UNESCAPED_UNICODE),
                'sample_parameters' => json_encode([
                    'p_from_date' => '2026-09-01',
                    'p_to_date' => '2026-09-11',
                    'p_area' => '',
                    'p_include_breakfast' => 1,
                ]),
                'max_rows' => 400,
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
                'parameter_defaults' => json_encode(['p_area' => '', 'p_include_breakfast' => 1]),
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
                'name' => 'Dự báo công suất phòng (Mẫu Starlet)',
                'group' => 'Báo cáo thống kê lễ tân',
                'description' => 'Báo cáo dự báo công suất phòng, trạng thái booking, khách và doanh thu phòng theo mẫu Starlet.',
                'report_data_source_id' => $dsId,
                'parameter_ui_schema' => json_encode([
                    ['name' => 'p_from_date', 'label' => 'Từ ngày', 'control' => 'date', 'default' => 'current_date', 'required' => true],
                    ['name' => 'p_to_date', 'label' => 'Đến ngày', 'control' => 'date', 'default' => 'current_date', 'required' => true],
                    ['name' => 'p_area', 'label' => 'Khu vực / Tòa nhà', 'control' => 'select', 'options_source' => 'areas', 'default' => '', 'required' => false],
                    ['name' => 'p_include_breakfast', 'label' => 'Bao gồm ăn sáng', 'control' => 'checkbox', 'default' => true, 'required' => false],
                ], JSON_UNESCAPED_UNICODE),
                'sort_order' => 52,
                'is_active' => 1,
                'show_in_menu' => 1,
                'menu_locations' => json_encode(['frontdesk', 'reservation', 'management']),
                'menu_top_order' => 20,
                'menu_group_order' => 30,
                'menu_item_order' => 52,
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
CREATE PROCEDURE `rpt_starlet_room_forecast`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_area VARCHAR(50),
    IN p_include_breakfast TINYINT
)
    READS SQL DATA
BEGIN
    DECLARE v_from DATE DEFAULT COALESCE(p_from_date, CURRENT_DATE());
    DECLARE v_to DATE DEFAULT COALESCE(p_to_date, v_from);
    DECLARE v_area VARCHAR(50) DEFAULT TRIM(COALESCE(p_area, ''));
    DECLARE v_inc_bf TINYINT DEFAULT COALESCE(p_include_breakfast, 1);
    DECLARE v_system_date DATE DEFAULT CURRENT_DATE();
    DECLARE v_rev_services VARCHAR(200) DEFAULT 'RM';
    DECLARE v_arr_inc_other CHAR(1) DEFAULT '0';
    DECLARE v_total_rooms INT DEFAULT 0;
    DECLARE v_cur DATE;

    IF v_to < v_from THEN
        SET v_to = v_from;
    END IF;
    IF DATEDIFF(v_to, v_from) > 366 THEN
        SET v_to = DATE_ADD(v_from, INTERVAL 366 DAY);
    END IF;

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
        COALESCE(NULLIF(MAX(CASE WHEN name = 'Revenue' THEN TRIM(value) END), ''), 'RM'),
        COALESCE(NULLIF(LEFT(MAX(CASE WHEN name = 'AverageRoomRateIncludedOthersRoomRevenue' THEN TRIM(value) END), 1), ''), '0')
    INTO v_system_date, v_rev_services, v_arr_inc_other
    FROM hotel_configs;

    DROP TEMPORARY TABLE IF EXISTS tmp_st_dates;
    DROP TEMPORARY TABLE IF EXISTS tmp_st_rooms;
    DROP TEMPORARY TABLE IF EXISTS tmp_st_locks;
    DROP TEMPORARY TABLE IF EXISTS tmp_st_posted;
    DROP TEMPORARY TABLE IF EXISTS tmp_st_posted_rev;
    DROP TEMPORARY TABLE IF EXISTS tmp_st_future;
    DROP TEMPORARY TABLE IF EXISTS tmp_st_dayuse;
    DROP TEMPORARY TABLE IF EXISTS tmp_st_arr;
    DROP TEMPORARY TABLE IF EXISTS tmp_st_dep;
    DROP TEMPORARY TABLE IF EXISTS tmp_st_ns;
    DROP TEMPORARY TABLE IF EXISTS tmp_st_cancel;

    CREATE TEMPORARY TABLE tmp_st_dates (
        dt DATE NOT NULL PRIMARY KEY
    );
    SET v_cur = v_from;
    WHILE v_cur <= v_to DO
        INSERT INTO tmp_st_dates (dt) VALUES (v_cur);
        SET v_cur = DATE_ADD(v_cur, INTERVAL 1 DAY);
    END WHILE;

    CREATE TEMPORARY TABLE tmp_st_rooms (
        room_number VARCHAR(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL PRIMARY KEY
    );
    INSERT INTO tmp_st_rooms (room_number)
    SELECT r.room_number
    FROM rooms r
    WHERE COALESCE(r.is_internal, 0) = 0
      AND r.room_number NOT LIKE '0%'
      AND (v_area = '' OR COALESCE(r.area, '') = v_area);

    SELECT COUNT(*) INTO v_total_rooms FROM tmp_st_rooms;

    CREATE TEMPORARY TABLE tmp_st_locks (
        dt DATE NOT NULL PRIMARY KEY,
        ooo_cnt INT NOT NULL DEFAULT 0,
        oos_cnt INT NOT NULL DEFAULT 0
    );
    INSERT INTO tmp_st_locks (dt, ooo_cnt, oos_cnt)
    SELECT
        d.dt,
        COUNT(DISTINCT CASE WHEN UPPER(COALESCE(rl.lock_type, '')) = 'OOO' THEN rl.room_number END) AS ooo_cnt,
        COUNT(DISTINCT CASE WHEN UPPER(COALESCE(rl.lock_type, '')) = 'OOS' THEN rl.room_number END) AS oos_cnt
    FROM tmp_st_dates d
    INNER JOIN room_locks rl ON d.dt BETWEEN DATE(rl.start_date) AND DATE(rl.end_date)
    INNER JOIN tmp_st_rooms rm ON rm.room_number = rl.room_number
    WHERE COALESCE(rl.is_active, 1) = 1
      AND COALESCE(rl.status, '1') <> '2'
    GROUP BY d.dt;

    CREATE TEMPORARY TABLE tmp_st_posted (
        dt DATE NOT NULL,
        rental_room_id VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
        booking_status_id INT NOT NULL,
        rate_code VARCHAR(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
        rm_amt DECIMAL(18, 2) NOT NULL DEFAULT 0.00,
        bf_amt DECIMAL(18, 2) NOT NULL DEFAULT 0.00,
        adults INT NOT NULL DEFAULT 0,
        children INT NOT NULL DEFAULT 0,
        extra_bed INT NOT NULL DEFAULT 0,
        PRIMARY KEY (dt, rental_room_id)
    );
    INSERT INTO tmp_st_posted
    SELECT
        DATE(COALESCE(rnb.date, sb.Date)) AS dt,
        br.id AS rental_room_id,
        COALESCE(b.registration_status_id, 0) AS booking_status_id,
        UPPER(COALESCE(MAX(NULLIF(TRIM(rnb.rate_code), '')), MAX(br.rate_code), '')) AS rate_code,
        SUM(COALESCE(sb.Amount, 0)) AS rm_amt,
        SUM(COALESCE(rnb.breakfast_amount, 0)) AS bf_amt,
        COALESCE(MAX(rnb.adult), MAX(br.adults), 0) AS adults,
        COALESCE(MAX(rnb.child), MAX(br.children_qty), 0) AS children,
        COALESCE(MAX(rnb.extra_bed), MAX(br.extra_bed_qty), 0) AS extra_bed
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
      AND DATE(COALESCE(rnb.date, sb.Date)) BETWEEN v_from AND LEAST(v_to, DATE_SUB(v_system_date, INTERVAL 1 DAY))
      AND COALESCE(rs.is_availability, 1) = 1
      AND COALESCE(r.is_internal, 0) = 0
      AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
      AND (v_area = '' OR COALESCE(r.area, '') = v_area)
    GROUP BY DATE(COALESCE(rnb.date, sb.Date)), br.id, COALESCE(b.registration_status_id, 0);

    CREATE TEMPORARY TABLE tmp_st_posted_rev (
        dt DATE NOT NULL PRIMARY KEY,
        rev_all DECIMAL(18, 2) NOT NULL DEFAULT 0.00
    );
    INSERT INTO tmp_st_posted_rev (dt, rev_all)
    SELECT
        DATE(COALESCE(rnb.date, sb.Date)) AS dt,
        SUM(COALESCE(sb.Amount, 0)) AS rev_all
    FROM service_bills sb
    LEFT JOIN room_night_bills rnb ON rnb.bill_id = sb.Ma
    LEFT JOIN booking_rooms br ON br.id = COALESCE(NULLIF(TRIM(sb.RentalRoomId2), ''), NULLIF(TRIM(sb.RentalRoomId1), ''))
    LEFT JOIN rooms r ON r.room_number = br.room_number
    WHERE COALESCE(sb.Edit, 0) = 0
      AND COALESCE(sb.Status, 1) <> 3
      AND FIND_IN_SET(sb.ServiceId, REPLACE(v_rev_services, ' ', '')) > 0
      AND DATE(COALESCE(rnb.date, sb.Date)) BETWEEN v_from AND LEAST(v_to, DATE_SUB(v_system_date, INTERVAL 1 DAY))
      AND (v_area = '' OR br.id IS NULL OR COALESCE(r.area, '') = v_area)
    GROUP BY DATE(COALESCE(rnb.date, sb.Date));

    CREATE TEMPORARY TABLE tmp_st_future (
        dt DATE NOT NULL,
        rental_room_id VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
        booking_status_id INT NOT NULL,
        rate_code VARCHAR(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
        rm_amt DECIMAL(18, 2) NOT NULL DEFAULT 0.00,
        bf_amt DECIMAL(18, 2) NOT NULL DEFAULT 0.00,
        adults INT NOT NULL DEFAULT 0,
        children INT NOT NULL DEFAULT 0,
        extra_bed INT NOT NULL DEFAULT 0,
        PRIMARY KEY (dt, rental_room_id)
    );
    INSERT INTO tmp_st_future
    SELECT
        d.dt,
        br.id AS rental_room_id,
        COALESCE(b.registration_status_id, 0) AS booking_status_id,
        UPPER(COALESCE(br.rate_code, '')) AS rate_code,
        COALESCE(br.rate, 0) AS rm_amt,
        0.00 AS bf_amt,
        COALESCE(br.adults, 0) AS adults,
        COALESCE(br.children_qty, 0) AS children,
        COALESCE(br.extra_bed_qty, 0) AS extra_bed
    FROM tmp_st_dates d
    INNER JOIN booking_rooms br ON br.deleted_at IS NULL
      AND br.status IN (0, 1, 2)
      AND (
          (d.dt >= DATE(br.arrival_date) AND d.dt < DATE(br.departure_date))
          OR (DATE(br.arrival_date) = DATE(br.departure_date) AND d.dt = DATE(br.arrival_date) AND COALESCE(br.is_day_use, 0) = 1)
      )
    INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL AND b.status NOT IN (3, 4)
    LEFT JOIN registration_statuses rs ON (rs.booking_status_id = b.registration_status_id OR rs.id = b.registration_status_id)
    LEFT JOIN rooms r ON r.room_number = br.room_number
    WHERE d.dt >= v_system_date
      AND COALESCE(rs.is_availability, 1) = 1
      AND COALESCE(r.is_internal, 0) = 0
      AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
      AND (v_area = '' OR COALESCE(r.area, '') = v_area);

    CREATE TEMPORARY TABLE tmp_st_arr (dt DATE NOT NULL PRIMARY KEY, cnt INT NOT NULL);
    INSERT INTO tmp_st_arr
    SELECT DATE(br.arrival_date) AS dt, COUNT(*) AS cnt
    FROM booking_rooms br
    INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL
    LEFT JOIN registration_statuses rs ON (rs.booking_status_id = b.registration_status_id OR rs.id = b.registration_status_id)
    LEFT JOIN rooms r ON r.room_number = br.room_number
    WHERE br.deleted_at IS NULL AND br.status IN (0, 1, 2)
      AND DATE(br.arrival_date) BETWEEN v_from AND v_to
      AND COALESCE(rs.is_availability, 1) = 1
      AND COALESCE(r.is_internal, 0) = 0
      AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
      AND (v_area = '' OR COALESCE(r.area, '') = v_area)
    GROUP BY DATE(br.arrival_date);

    CREATE TEMPORARY TABLE tmp_st_dep (dt DATE NOT NULL PRIMARY KEY, cnt INT NOT NULL);
    INSERT INTO tmp_st_dep
    SELECT DATE(COALESCE(br.CheckoutDate, br.departure_date)) AS dt, COUNT(*) AS cnt
    FROM booking_rooms br
    INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL
    LEFT JOIN registration_statuses rs ON (rs.booking_status_id = b.registration_status_id OR rs.id = b.registration_status_id)
    LEFT JOIN rooms r ON r.room_number = br.room_number
    WHERE br.deleted_at IS NULL AND br.status IN (0, 1, 2)
      AND DATE(COALESCE(br.CheckoutDate, br.departure_date)) BETWEEN v_from AND v_to
      AND COALESCE(rs.is_availability, 1) = 1
      AND COALESCE(r.is_internal, 0) = 0
      AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
      AND (v_area = '' OR COALESCE(r.area, '') = v_area)
    GROUP BY DATE(COALESCE(br.CheckoutDate, br.departure_date));

    CREATE TEMPORARY TABLE tmp_st_dayuse (dt DATE NOT NULL PRIMARY KEY, cnt INT NOT NULL);
    INSERT INTO tmp_st_dayuse
    SELECT DATE(br.arrival_date) AS dt, COUNT(*) AS cnt
    FROM booking_rooms br
    INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL
    LEFT JOIN registration_statuses rs ON (rs.booking_status_id = b.registration_status_id OR rs.id = b.registration_status_id)
    LEFT JOIN rooms r ON r.room_number = br.room_number
    WHERE br.deleted_at IS NULL AND br.status IN (0, 1, 2)
      AND COALESCE(br.is_day_use, 0) = 1
      AND DATE(br.arrival_date) BETWEEN v_from AND v_to
      AND COALESCE(rs.is_availability, 1) = 1
      AND COALESCE(r.is_internal, 0) = 0
      AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
      AND (v_area = '' OR COALESCE(r.area, '') = v_area)
    GROUP BY DATE(br.arrival_date);

    CREATE TEMPORARY TABLE tmp_st_ns (dt DATE NOT NULL PRIMARY KEY, cnt INT NOT NULL);
    INSERT INTO tmp_st_ns
    SELECT DATE(br.arrival_date) AS dt, COUNT(*) AS cnt
    FROM booking_rooms br
    LEFT JOIN rooms r ON r.room_number = br.room_number
    WHERE br.deleted_at IS NULL AND br.status = 4
      AND DATE(br.arrival_date) BETWEEN v_from AND v_to
      AND COALESCE(r.is_internal, 0) = 0
      AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
      AND (v_area = '' OR COALESCE(r.area, '') = v_area)
    GROUP BY DATE(br.arrival_date);

    CREATE TEMPORARY TABLE tmp_st_cancel (dt DATE NOT NULL PRIMARY KEY, cnt INT NOT NULL);
    INSERT INTO tmp_st_cancel
    SELECT DATE(br.arrival_date) AS dt, COUNT(*) AS cnt
    FROM booking_rooms br
    LEFT JOIN rooms r ON r.room_number = br.room_number
    WHERE br.deleted_at IS NULL AND br.status = 3
      AND DATE(br.arrival_date) BETWEEN v_from AND v_to
      AND COALESCE(r.is_internal, 0) = 0
      AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
      AND (v_area = '' OR COALESCE(r.area, '') = v_area)
    GROUP BY DATE(br.arrival_date);

    WITH occ_combined AS (
        SELECT * FROM tmp_st_posted
        UNION ALL
        SELECT * FROM tmp_st_future
    ),
    occ_agg AS (
        SELECT
            dt,
            COUNT(*) AS occ_rooms,
            SUM(CASE WHEN rate_code = 'HU' THEN 1 ELSE 0 END) AS hu_rooms,
            SUM(CASE WHEN rate_code = 'FOC' OR (rate_code <> 'HU' AND rm_amt = 0) THEN 1 ELSE 0 END) AS comp_rooms,
            SUM(CASE WHEN booking_status_id = 1 AND rate_code <> 'HU' AND rate_code <> 'FOC' AND rm_amt > 0 THEN 1 ELSE 0 END) AS def_rooms,
            SUM(CASE WHEN booking_status_id = 20 AND rate_code <> 'HU' AND rate_code <> 'FOC' AND rm_amt > 0 THEN 1 ELSE 0 END) AS ten_rooms,
            SUM(CASE WHEN booking_status_id = 27 AND rate_code <> 'HU' AND rate_code <> 'FOC' AND rm_amt > 0 THEN 1 ELSE 0 END) AS alm_rooms,
            SUM(adults) AS adults,
            SUM(children) AS children,
            SUM(extra_bed) AS extra_bed,
            SUM(CASE WHEN v_inc_bf = 1 THEN rm_amt ELSE GREATEST(rm_amt - bf_amt, 0) END) AS rm_rev,
            SUM(bf_amt) AS bf_total
        FROM occ_combined
        GROUP BY dt
    ),
    daily AS (
        SELECT
            d.dt AS DateRaw,
            DATE_FORMAT(d.dt, '%d/%m/%Y') AS DateDisplay,
            v_total_rooms AS TotalRooms,
            COALESCE(l.ooo_cnt, 0) AS OutOfOrder,
            COALESCE(l.oos_cnt, 0) AS OutOfService,
            GREATEST(v_total_rooms - COALESCE(l.ooo_cnt, 0), 0) AS InventoryAvailable,
            COALESCE(o.occ_rooms, 0) AS OccRooms,
            COALESCE(o.hu_rooms, 0) AS HouseUse,
            COALESCE(o.comp_rooms, 0) AS Complimentary,
            GREATEST(COALESCE(o.occ_rooms, 0) - COALESCE(o.hu_rooms, 0) - COALESCE(o.comp_rooms, 0), 0) AS PaidOcc,
            COALESCE(o.def_rooms, 0) AS DefRooms,
            COALESCE(o.ten_rooms, 0) AS TenRooms,
            COALESCE(o.alm_rooms, 0) AS AlmRooms,
            COALESCE(ar.cnt, 0) AS ArrRooms,
            COALESCE(dp.cnt, 0) AS DepRooms,
            COALESCE(du.cnt, 0) AS DayUseRooms,
            COALESCE(ns.cnt, 0) AS NoShowRooms,
            COALESCE(cn.cnt, 0) AS CancelledRooms,
            COALESCE(o.extra_bed, 0) AS ExtraBed,
            COALESCE(o.adults, 0) AS Adults,
            COALESCE(o.children, 0) AS Children,
            COALESCE(o.adults, 0) + COALESCE(o.children, 0) AS TotalPax,
            CASE
                WHEN d.dt < v_system_date AND v_arr_inc_other = '1' THEN
                    GREATEST(COALESCE(pr.rev_all, o.rm_rev, 0) - IF(v_inc_bf = 0, COALESCE(o.bf_total, 0), 0), 0)
                ELSE COALESCE(o.rm_rev, 0)
            END AS RMRev
        FROM tmp_st_dates d
        LEFT JOIN tmp_st_locks l ON l.dt = d.dt
        LEFT JOIN occ_agg o ON o.dt = d.dt
        LEFT JOIN tmp_st_posted_rev pr ON pr.dt = d.dt
        LEFT JOIN tmp_st_arr ar ON ar.dt = d.dt
        LEFT JOIN tmp_st_dep dp ON dp.dt = d.dt
        LEFT JOIN tmp_st_dayuse du ON du.dt = d.dt
        LEFT JOIN tmp_st_ns ns ON ns.dt = d.dt
        LEFT JOIN tmp_st_cancel cn ON cn.dt = d.dt
    )
    SELECT
        DateRaw,
        DateDisplay,
        TotalRooms,
        OutOfOrder,
        OutOfService,
        InventoryAvailable,
        OccRooms,
        HouseUse,
        Complimentary,
        PaidOcc,
        ROUND(CASE WHEN InventoryAvailable = 0 THEN 0 ELSE OccRooms * 100.0 / InventoryAvailable END, 2) AS PercentOcc,
        ROUND(CASE WHEN InventoryAvailable = 0 THEN 0 ELSE PaidOcc * 100.0 / InventoryAvailable END, 2) AS PercentOccPaid,
        DefRooms,
        TenRooms,
        AlmRooms,
        ArrRooms,
        DepRooms,
        DayUseRooms,
        NoShowRooms,
        CancelledRooms,
        ExtraBed,
        Adults,
        Children,
        TotalPax,
        ROUND(RMRev, 0) AS RMRev,
        ROUND(CASE WHEN (OccRooms - HouseUse) <= 0 THEN 0 ELSE RMRev / (OccRooms - HouseUse) END, 0) AS AvgRate,
        ROUND(CASE WHEN InventoryAvailable = 0 THEN 0 ELSE RMRev / InventoryAvailable END, 0) AS RevPAR
    FROM daily
    ORDER BY DateRaw;

    DROP TEMPORARY TABLE IF EXISTS tmp_st_dates;
    DROP TEMPORARY TABLE IF EXISTS tmp_st_rooms;
    DROP TEMPORARY TABLE IF EXISTS tmp_st_locks;
    DROP TEMPORARY TABLE IF EXISTS tmp_st_posted;
    DROP TEMPORARY TABLE IF EXISTS tmp_st_posted_rev;
    DROP TEMPORARY TABLE IF EXISTS tmp_st_future;
    DROP TEMPORARY TABLE IF EXISTS tmp_st_dayuse;
    DROP TEMPORARY TABLE IF EXISTS tmp_st_arr;
    DROP TEMPORARY TABLE IF EXISTS tmp_st_dep;
    DROP TEMPORARY TABLE IF EXISTS tmp_st_ns;
    DROP TEMPORARY TABLE IF EXISTS tmp_st_cancel;
END
SQL;
    }
};
