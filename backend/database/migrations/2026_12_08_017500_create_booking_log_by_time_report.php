<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const SOURCE_CODE = 'BOOKING_LOG_BY_TIME';
    private const REPORT_CODE = 'BOOKING_LOG_BY_TIME';
    private const PROC_NAME = 'rpt_booking_log_by_time';
    private const TEMPLATE_CODE = 'BOOKING_LOG_BY_TIME_REFERENCE';

    public function up(): void
    {
        $db = DB::connection();
        $schema = $db->getDatabaseName();
        $provider = require database_path('report_templates/booking_log_by_time_reference.php');
        $def = $provider->definition();

        if (in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            $db->unprepared('DROP PROCEDURE IF EXISTS `'.self::PROC_NAME.'`');
            $db->unprepared($this->procedureSql());
        }

        $db->transaction(function () use ($db, $schema, $def): void {
            $dsPayload = [
                'code' => self::SOURCE_CODE,
                'name' => 'Nguồn dữ liệu nhật ký đặt phòng theo thời gian',
                'description' => 'Chuyển đổi từ sp_246: danh sách tạo/hủy đặt phòng theo thời gian thao tác.',
                'source_type' => 'procedure',
                'schema_name' => $schema,
                'object_name' => self::PROC_NAME,
                'parameter_schema' => json_encode([
                    ['name' => 'p_start_date', 'mode' => 'IN', 'data_type' => 'date', 'database_type' => 'date', 'position' => 1, 'required' => true],
                    ['name' => 'p_end_date', 'mode' => 'IN', 'data_type' => 'date', 'database_type' => 'date', 'position' => 2, 'required' => true],
                    ['name' => 'p_show_cancel', 'mode' => 'IN', 'data_type' => 'tinyint', 'database_type' => 'tinyint', 'position' => 3, 'required' => false],
                    ['name' => 'p_clerk', 'mode' => 'IN', 'data_type' => 'varchar', 'database_type' => 'varchar(100)', 'position' => 4, 'required' => false],
                    ['name' => 'p_market_segment', 'mode' => 'IN', 'data_type' => 'int', 'database_type' => 'int', 'position' => 5, 'required' => false],
                    ['name' => 'p_source_code', 'mode' => 'IN', 'data_type' => 'int', 'database_type' => 'int', 'position' => 6, 'required' => false],
                    ['name' => 'p_booking_status', 'mode' => 'IN', 'data_type' => 'int', 'database_type' => 'int', 'position' => 7, 'required' => false],
                ], JSON_UNESCAPED_UNICODE),
                'field_schema' => json_encode([
                    ['name' => 'STT', 'type' => 'integer', 'nullable' => false],
                    ['name' => 'Clerk', 'type' => 'string', 'nullable' => false],
                    ['name' => 'ReservationTime', 'type' => 'string', 'nullable' => false],
                    ['name' => 'BookingID', 'type' => 'string', 'nullable' => false],
                    ['name' => 'GroupName', 'type' => 'string', 'nullable' => false],
                    ['name' => 'CompanyName', 'type' => 'string', 'nullable' => false],
                    ['name' => 'Type', 'type' => 'string', 'nullable' => false],
                    ['name' => 'Status', 'type' => 'string', 'nullable' => false],
                    ['name' => 'ARV', 'type' => 'string', 'nullable' => false],
                    ['name' => 'DEPT', 'type' => 'string', 'nullable' => false],
                    ['name' => 'Night', 'type' => 'integer', 'nullable' => false],
                    ['name' => 'Rms', 'type' => 'string', 'nullable' => false],
                    ['name' => 'Gst', 'type' => 'integer', 'nullable' => false],
                    ['name' => 'Note', 'type' => 'string', 'nullable' => false],
                    ['name' => 'RoomAssigned', 'type' => 'string', 'nullable' => false],
                    ['name' => 'ARR', 'type' => 'number', 'nullable' => false],
                    ['name' => 'TLLRev', 'type' => 'number', 'nullable' => false],
                    ['name' => 'Division', 'type' => 'string', 'nullable' => false],
                    ['name' => 'StatusBooking', 'type' => 'string', 'nullable' => false],
                    ['name' => 'RoomType', 'type' => 'string', 'nullable' => false],
                    ['name' => 'OriginalRoomType', 'type' => 'string', 'nullable' => false],
                    ['name' => 'Breakfast', 'type' => 'integer', 'nullable' => false],
                ], JSON_UNESCAPED_UNICODE),
                'sample_parameters' => json_encode([
                    'p_start_date' => '2026-09-01',
                    'p_end_date' => '2026-09-11',
                    'p_show_cancel' => 0,
                    'p_clerk' => '',
                    'p_market_segment' => 0,
                    'p_source_code' => 0,
                    'p_booking_status' => 0,
                ]),
                'max_rows' => 2000,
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
                'parameter_defaults' => json_encode([
                    'p_show_cancel' => 0,
                    'p_clerk' => '',
                    'p_market_segment' => 0,
                    'p_source_code' => 0,
                    'p_booking_status' => 0,
                ]),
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
                'name' => 'Nhật ký đặt phòng theo thời gian',
                'group' => 'Báo cáo thống kê lễ tân',
                'description' => 'Nhật ký thao tác đặt phòng (tạo mới / hủy) trong khoảng thời gian theo nhân viên, phân khúc thị trường và trạng thái booking.',
                'report_data_source_id' => $dsId,
                'parameter_ui_schema' => json_encode([
                    ['name' => 'p_start_date', 'label' => 'Từ ngày', 'control' => 'date', 'default' => 'current_date', 'required' => true],
                    ['name' => 'p_end_date', 'label' => 'Đến ngày', 'control' => 'date', 'default' => 'current_date', 'required' => true],
                    ['name' => 'p_show_cancel', 'label' => 'Bao gồm phòng hủy', 'control' => 'checkbox', 'default' => false, 'required' => false],
                    ['name' => 'p_clerk', 'label' => 'Nhân viên', 'control' => 'select', 'options_source' => 'users', 'default' => '', 'required' => false],
                    ['name' => 'p_market_segment', 'label' => 'Phân khúc thị trường', 'control' => 'select', 'options_source' => 'markets', 'default' => '', 'required' => false],
                    ['name' => 'p_source_code', 'label' => 'Mã nguồn khách (ID)', 'control' => 'number', 'default' => 0, 'required' => false],
                    ['name' => 'p_booking_status', 'label' => 'Trạng thái booking', 'control' => 'select', 'options_source' => 'registration-statuses', 'default' => '', 'required' => false],
                ], JSON_UNESCAPED_UNICODE),
                'sort_order' => 51,
                'is_active' => 1,
                'show_in_menu' => 1,
                'menu_locations' => json_encode(['frontdesk', 'reservation', 'management']),
                'menu_top_order' => 20,
                'menu_group_order' => 30,
                'menu_item_order' => 51,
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
CREATE PROCEDURE `rpt_booking_log_by_time`(
    IN p_start_date DATE,
    IN p_end_date DATE,
    IN p_show_cancel TINYINT,
    IN p_clerk VARCHAR(100),
    IN p_market_segment INT,
    IN p_source_code INT,
    IN p_booking_status INT
)
    READS SQL DATA
BEGIN
    DECLARE v_start DATE DEFAULT COALESCE(p_start_date, CURRENT_DATE());
    DECLARE v_end DATE DEFAULT COALESCE(p_end_date, CURRENT_DATE());
    DECLARE v_show_cancel TINYINT DEFAULT COALESCE(p_show_cancel, 0);
    DECLARE v_clerk VARCHAR(100) DEFAULT TRIM(COALESCE(p_clerk, ''));
    DECLARE v_market INT DEFAULT COALESCE(p_market_segment, 0);
    DECLARE v_source INT DEFAULT COALESCE(p_source_code, 0);
    DECLARE v_status INT DEFAULT COALESCE(p_booking_status, 0);
    DECLARE v_min_stay DATE;
    DECLARE v_max_stay DATE;

    DROP TEMPORARY TABLE IF EXISTS tmp_bklog_cand;
    DROP TEMPORARY TABLE IF EXISTS tmp_bklog_rm;
    DROP TEMPORARY TABLE IF EXISTS tmp_bklog_gst;
    DROP TEMPORARY TABLE IF EXISTS tmp_bklog_rooms;
    DROP TEMPORARY TABLE IF EXISTS tmp_bklog_rt;
    DROP TEMPORARY TABLE IF EXISTS tmp_bklog_ort;

    CREATE TEMPORARY TABLE tmp_bklog_cand (
        booking_id BIGINT NOT NULL,
        rental_room_id VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL PRIMARY KEY,
        cancel_user VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL
    );

    INSERT INTO tmp_bklog_cand (booking_id, rental_room_id, cancel_user)
    SELECT
        b.id,
        br.id,
        NULL
    FROM bookings b
    INNER JOIN booking_rooms br ON br.booking_id = b.id AND br.deleted_at IS NULL
    WHERE b.deleted_at IS NULL
      AND br.status IN (0, 1, 2, 4, 100)
      AND b.booking_date >= v_start
      AND b.booking_date < DATE_ADD(v_end, INTERVAL 1 DAY)
      AND (v_market = 0 OR COALESCE(b.market_id, 0) = v_market OR b.company_id IS NOT NULL)
      AND (v_status = 0 OR COALESCE(b.registration_status_id, 0) = v_status);

    IF v_show_cancel = 1 THEN
        INSERT IGNORE INTO tmp_bklog_cand (booking_id, rental_room_id, cancel_user)
        SELECT
            b.id,
            br.id,
            bcl.cancelled_by_username
        FROM bookings b
        INNER JOIN booking_rooms br ON br.booking_id = b.id AND br.deleted_at IS NULL
        LEFT JOIN booking_cancel_logs bcl ON bcl.id = (
            SELECT MAX(bcl2.id) FROM booking_cancel_logs bcl2
            WHERE bcl2.booking_room_id = br.id
        )
        WHERE b.deleted_at IS NULL
          AND br.status = 3
          AND COALESCE(bcl.cancelled_at, br.updated_at, b.booking_date) >= v_start
          AND COALESCE(bcl.cancelled_at, br.updated_at, b.booking_date) < DATE_ADD(v_end, INTERVAL 1 DAY);
    END IF;

    SELECT
        COALESCE(MIN(DATE(b.arrival_date)), v_start),
        COALESCE(MAX(DATE(COALESCE(b.departure_date, DATE_ADD(b.arrival_date, INTERVAL COALESCE(b.num_of_days, 1) DAY)))), v_end)
    INTO v_min_stay, v_max_stay
    FROM tmp_bklog_cand cnd
    INNER JOIN bookings b ON b.id = cnd.booking_id;

    CREATE TEMPORARY TABLE tmp_bklog_rm (
        rental_room_id VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL PRIMARY KEY,
        rm_total DECIMAL(18, 2) NOT NULL DEFAULT 0.00
    );

    INSERT INTO tmp_bklog_rm (rental_room_id, rm_total)
    SELECT
        t.rental_room_id,
        SUM(t.amt) AS rm_total
    FROM (
        SELECT
            COALESCE(NULLIF(TRIM(sb.RentalRoomId2), ''), NULLIF(TRIM(sb.RentalRoomId1), '')) AS rental_room_id,
            COALESCE(sb.Amount, 0) AS amt
        FROM service_bills sb
        INNER JOIN room_night_bills rnb ON rnb.bill_id = sb.Ma AND rnb.is_room_night = 1
        WHERE COALESCE(sb.Edit, 0) = 0
          AND COALESCE(sb.Status, 1) <> 3
          AND sb.ServiceId = 'RM'
          AND COALESCE(NULLIF(TRIM(sb.RentalRoomId2), ''), NULLIF(TRIM(sb.RentalRoomId1), '')) IS NOT NULL
          AND rnb.date BETWEEN v_min_stay AND v_max_stay
    ) t
    INNER JOIN tmp_bklog_cand cnd ON cnd.rental_room_id = t.rental_room_id
    GROUP BY t.rental_room_id;

    CREATE TEMPORARY TABLE tmp_bklog_gst (
        rental_room_id VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL PRIMARY KEY,
        gst_cnt INT NOT NULL DEFAULT 0
    );

    INSERT INTO tmp_bklog_gst (rental_room_id, gst_cnt)
    SELECT
        brg.booking_room_id,
        COUNT(DISTINCT brg.guest_id)
    FROM tmp_bklog_cand cnd
    INNER JOIN booking_rooms br ON br.id = cnd.rental_room_id
    INNER JOIN booking_room_guests brg ON brg.booking_room_id = br.id
    WHERE (br.status = 3 AND COALESCE(brg.status, 3) = 3)
       OR (br.status <> 3 AND COALESCE(brg.status, 1) IN (0, 1, 2, 4, 100))
    GROUP BY brg.booking_room_id;

    CREATE TEMPORARY TABLE tmp_bklog_rooms (
        booking_id BIGINT NOT NULL,
        status_booking VARCHAR(10) NOT NULL,
        booking_code VARCHAR(40) NOT NULL,
        clerk VARCHAR(100) NOT NULL,
        res_time VARCHAR(30) NOT NULL,
        group_name VARCHAR(255) NOT NULL,
        company_name VARCHAR(255) NOT NULL,
        bk_type VARCHAR(50) NOT NULL,
        market_segment INT NOT NULL,
        source_code INT NOT NULL,
        status_name VARCHAR(100) NOT NULL,
        arv VARCHAR(10) NOT NULL,
        dept VARCHAR(10) NOT NULL,
        nights INT NOT NULL,
        room_nights INT NOT NULL,
        gst INT NOT NULL,
        note TEXT NULL,
        room_number VARCHAR(30) NOT NULL,
        rev DECIMAL(18, 2) NOT NULL,
        arr DECIMAL(18, 2) NOT NULL,
        division VARCHAR(50) NOT NULL,
        bk_date DATE NULL,
        rt_code VARCHAR(50) NOT NULL,
        rt_order INT NOT NULL,
        ort_code VARCHAR(50) NOT NULL,
        ort_order INT NOT NULL,
        breakfast INT NOT NULL,
        bk_status_id INT NOT NULL
    );

    INSERT INTO tmp_bklog_rooms
    SELECT
        b.id AS booking_id,
        CASE WHEN br.status = 3 THEN 'Cancel' ELSE 'Create' END AS status_booking,
        CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), b.id) AS booking_code,
        CASE
            WHEN br.status = 3 THEN COALESCE(NULLIF(cnd.cancel_user, ''), NULLIF(br.updated_by, ''), b.created_by, '')
            ELSE COALESCE(b.created_by, '')
        END AS clerk,
        CONCAT(
            DATE_FORMAT(b.booking_date, '%d/%m/%Y'),
            ' ',
            COALESCE(NULLIF(LEFT(CAST(b.booking_time AS CHAR), 5), ''), DATE_FORMAT(b.created_at, '%H:%i'), '00:00')
        ) AS res_time,
        COALESCE(b.booking_name, '') AS group_name,
        COALESCE(c.name, '') AS company_name,
        COALESCE(mk.code, '') AS bk_type,
        COALESCE(b.market_id, c.market_id, 0) AS market_segment,
        COALESCE(b.customer_source_id, c.customer_source_id, 0) AS source_code,
        COALESCE(rs.vietnamese, rs.name, '') AS status_name,
        DATE_FORMAT(b.arrival_date, '%d/%m/%Y') AS arv,
        DATE_FORMAT(COALESCE(b.departure_date, DATE_ADD(b.arrival_date, INTERVAL COALESCE(b.num_of_days, 0) DAY)), '%d/%m/%Y') AS dept,
        COALESCE(b.num_of_days, DATEDIFF(b.departure_date, b.arrival_date), 0) AS nights,
        COALESCE(br.ActutalNumOfDays, br.NumOfDays, 0) AS room_nights,
        COALESCE(gst.gst_cnt, 0) AS gst,
        COALESCE(b.note, '') AS note,
        COALESCE(br.room_number, '') AS room_number,
        COALESCE(
            rm.rm_total,
            CASE
                WHEN br.status = 3 THEN COALESCE(br.rate, 0) * GREATEST(COALESCE(br.NumOfDays, 1), 1)
                ELSE COALESCE(br.rate, 0) * GREATEST(COALESCE(br.ActutalNumOfDays, br.NumOfDays, 1), 1)
            END
        ) AS rev,
        CASE
            WHEN COALESCE(br.ActutalNumOfDays, 0) = 0 THEN COALESCE(
                rm.rm_total,
                CASE
                    WHEN br.status = 3 THEN COALESCE(br.rate, 0) * GREATEST(COALESCE(br.NumOfDays, 1), 1)
                    ELSE COALESCE(br.rate, 0)
                END
            )
            ELSE ROUND(
                COALESCE(
                    rm.rm_total,
                    CASE
                        WHEN br.status = 3 THEN COALESCE(br.rate, 0) * GREATEST(COALESCE(br.NumOfDays, 1), 1)
                        ELSE COALESCE(br.rate, 0) * GREATEST(COALESCE(br.ActutalNumOfDays, br.NumOfDays, 1), 1)
                    END
                ) / br.ActutalNumOfDays,
                2
            )
        END AS arr,
        COALESCE(hs.division, '') AS division,
        DATE(b.booking_date) AS bk_date,
        COALESCE(rc.code, rc.name, '') AS rt_code,
        COALESCE(rc.orders, 999999) AS rt_order,
        COALESCE(orc.code, rc.code, orc.name, rc.name, '') AS ort_code,
        COALESCE(orc.orders, rc.orders, 999999) AS ort_order,
        COALESCE(br.breakfast, 0) AS breakfast,
        COALESCE(b.registration_status_id, 0) AS bk_status_id
    FROM tmp_bklog_cand cnd
    INNER JOIN booking_rooms br ON br.id = cnd.rental_room_id AND br.deleted_at IS NULL
    INNER JOIN bookings b ON b.id = cnd.booking_id AND b.deleted_at IS NULL
    LEFT JOIN companies c ON c.id = b.company_id
    LEFT JOIN room_classes rc ON rc.id = br.room_class_id
    LEFT JOIN room_classes orc ON orc.id = COALESCE(br.original_room_class_id, br.room_class_id)
    LEFT JOIN registration_statuses rs ON (rs.booking_status_id = b.registration_status_id OR rs.id = b.registration_status_id)
    LEFT JOIN markets mk ON mk.id = b.market_id
    LEFT JOIN tmp_bklog_rm rm ON rm.rental_room_id = br.id
    LEFT JOIN tmp_bklog_gst gst ON gst.rental_room_id = br.id
    LEFT JOIN hotel_settings hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings hs0);

    CREATE TEMPORARY TABLE tmp_bklog_rt (
        booking_id BIGINT NOT NULL,
        status_booking VARCHAR(10) NOT NULL,
        room_type_summary VARCHAR(1000) NOT NULL,
        PRIMARY KEY (booking_id, status_booking)
    );

    INSERT INTO tmp_bklog_rt (booking_id, status_booking, room_type_summary)
    SELECT
        t.booking_id,
        t.status_booking,
        GROUP_CONCAT(CONCAT(t.rt_code, ' (', t.cnt, ')') ORDER BY t.rt_ord, t.rt_code SEPARATOR ', ') AS room_type_summary
    FROM (
        SELECT booking_id, status_booking, rt_code, MIN(rt_order) AS rt_ord, COUNT(*) AS cnt
        FROM tmp_bklog_rooms
        WHERE rt_code <> ''
        GROUP BY booking_id, status_booking, rt_code
    ) t
    GROUP BY t.booking_id, t.status_booking;

    CREATE TEMPORARY TABLE tmp_bklog_ort (
        booking_id BIGINT NOT NULL,
        status_booking VARCHAR(10) NOT NULL,
        orig_room_type_summary VARCHAR(1000) NOT NULL,
        PRIMARY KEY (booking_id, status_booking)
    );

    INSERT INTO tmp_bklog_ort (booking_id, status_booking, orig_room_type_summary)
    SELECT
        t.booking_id,
        t.status_booking,
        GROUP_CONCAT(CONCAT(t.ort_code, ' (', t.cnt, ')') ORDER BY t.ort_ord, t.ort_code SEPARATOR ', ') AS orig_room_type_summary
    FROM (
        SELECT booking_id, status_booking, ort_code, MIN(ort_order) AS ort_ord, COUNT(*) AS cnt
        FROM tmp_bklog_rooms
        WHERE ort_code <> ''
        GROUP BY booking_id, status_booking, ort_code
    ) t
    GROUP BY t.booking_id, t.status_booking;

    SELECT
        ROW_NUMBER() OVER (ORDER BY r.bk_date ASC, r.booking_id ASC, r.status_booking ASC) AS STT,
        r.clerk AS Clerk,
        r.res_time AS ReservationTime,
        r.booking_code AS BookingID,
        r.group_name AS GroupName,
        r.company_name AS CompanyName,
        r.bk_type AS Type,
        r.status_name AS Status,
        r.arv AS ARV,
        r.dept AS DEPT,
        r.nights AS Night,
        CONCAT(COUNT(*), '/', SUM(r.room_nights)) AS Rms,
        SUM(r.gst) AS Gst,
        r.note AS Note,
        COALESCE(GROUP_CONCAT(NULLIF(r.room_number, '') ORDER BY r.room_number SEPARATOR '.'), '') AS RoomAssigned,
        ROUND(SUM(r.arr), 0) AS ARR,
        ROUND(SUM(r.rev), 0) AS TLLRev,
        r.division AS Division,
        r.status_booking AS StatusBooking,
        COALESCE(rt.room_type_summary, '') AS RoomType,
        COALESCE(ort.orig_room_type_summary, '') AS OriginalRoomType,
        MAX(r.breakfast) AS Breakfast
    FROM tmp_bklog_rooms r
    LEFT JOIN tmp_bklog_rt rt ON rt.booking_id = r.booking_id AND rt.status_booking = r.status_booking
    LEFT JOIN tmp_bklog_ort ort ON ort.booking_id = r.booking_id AND ort.status_booking = r.status_booking
    WHERE (v_clerk = '' OR r.clerk = v_clerk)
      AND (v_market = 0 OR r.market_segment = v_market)
      AND (v_source = 0 OR r.source_code = v_source)
      AND (v_status = 0 OR r.bk_status_id = v_status)
    GROUP BY
        r.booking_id,
        r.booking_code,
        r.clerk,
        r.res_time,
        r.group_name,
        r.company_name,
        r.bk_type,
        r.status_name,
        r.arv,
        r.dept,
        r.nights,
        r.note,
        r.division,
        r.status_booking,
        r.bk_date,
        rt.room_type_summary,
        ort.orig_room_type_summary
    ORDER BY STT;

    DROP TEMPORARY TABLE IF EXISTS tmp_bklog_cand;
    DROP TEMPORARY TABLE IF EXISTS tmp_bklog_gst;
    DROP TEMPORARY TABLE IF EXISTS tmp_bklog_rm;
    DROP TEMPORARY TABLE IF EXISTS tmp_bklog_rooms;
    DROP TEMPORARY TABLE IF EXISTS tmp_bklog_rt;
    DROP TEMPORARY TABLE IF EXISTS tmp_bklog_ort;
END
SQL;
    }
};
