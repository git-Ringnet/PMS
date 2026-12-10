<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const SOURCE_CODE = 'NATIONALITY_STATISTICS';
    private const REPORT_CODE = 'NATIONALITY_STATISTICS';
    private const PROC_NAME = 'rpt_nationality_statistics';
    private const TEMPLATE_CODE = 'NATIONALITY_STATISTICS_REFERENCE';

    public function up(): void
    {
        $db = DB::connection();
        $schema = $db->getDatabaseName();
        $provider = require database_path('report_templates/nationality_statistics_reference.php');
        $def = $provider->definition();

        if (in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            $db->unprepared('DROP PROCEDURE IF EXISTS `'.self::PROC_NAME.'`');
            $db->unprepared($this->procedureSql());
        }

        $db->transaction(function () use ($db, $schema, $def): void {
            $dsPayload = [
                'code' => self::SOURCE_CODE,
                'name' => 'Nguồn dữ liệu thống kê theo quốc tịch',
                'description' => 'Chuyển đổi từ sp_126 / sp_052: thống kê lượt khách, đêm khách, giới tính theo quốc tịch / tỉnh thành.',
                'source_type' => 'procedure',
                'schema_name' => $schema,
                'object_name' => self::PROC_NAME,
                'parameter_schema' => json_encode([
                    ['name' => 'p_from_date', 'mode' => 'IN', 'data_type' => 'date', 'database_type' => 'date', 'position' => 1, 'required' => true],
                    ['name' => 'p_to_date', 'mode' => 'IN', 'data_type' => 'date', 'database_type' => 'date', 'position' => 2, 'required' => true],
                    ['name' => 'p_national', 'mode' => 'IN', 'data_type' => 'varchar', 'database_type' => 'varchar(50)', 'position' => 3, 'required' => false],
                    ['name' => 'p_guest_type', 'mode' => 'IN', 'data_type' => 'varchar', 'database_type' => 'varchar(50)', 'position' => 4, 'required' => false],
                    ['name' => 'p_view_mode', 'mode' => 'IN', 'data_type' => 'varchar', 'database_type' => 'varchar(20)', 'position' => 5, 'required' => false],
                    ['name' => 'p_is_detail_vn', 'mode' => 'IN', 'data_type' => 'tinyint', 'database_type' => 'tinyint', 'position' => 6, 'required' => false],
                ], JSON_UNESCAPED_UNICODE),
                'field_schema' => json_encode([
                    ['name' => 'STT', 'type' => 'integer', 'nullable' => false],
                    ['name' => 'NationalityCode', 'type' => 'string', 'nullable' => true],
                    ['name' => 'FirstNameNationality', 'type' => 'string', 'nullable' => false],
                    ['name' => 'Quantity', 'type' => 'integer', 'nullable' => false],
                    ['name' => 'GuestNight', 'type' => 'integer', 'nullable' => false],
                    ['name' => 'Male', 'type' => 'integer', 'nullable' => false],
                    ['name' => 'Female', 'type' => 'integer', 'nullable' => false],
                    ['name' => 'Other', 'type' => 'integer', 'nullable' => false],
                    ['name' => 'Room', 'type' => 'integer', 'nullable' => false],
                    ['name' => 'PerGuestNight', 'type' => 'number', 'nullable' => false],
                ], JSON_UNESCAPED_UNICODE),
                'sample_parameters' => json_encode([
                    'p_from_date' => '2026-09-01',
                    'p_to_date' => '2026-09-11',
                    'p_national' => '',
                    'p_guest_type' => '',
                    'p_view_mode' => 'luotguest',
                    'p_is_detail_vn' => 0,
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
                'parameter_defaults' => json_encode(['p_view_mode' => 'luotguest', 'p_is_detail_vn' => 0]),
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
                'name' => 'Báo cáo thống kê theo quốc tịch',
                'group' => 'Báo cáo thống kê lễ tân',
                'description' => 'Thống kê số lượt khách, đêm khách, giới tính, số phòng và tỉ lệ theo quốc tịch hoặc tỉnh thành Việt Nam.',
                'report_data_source_id' => $dsId,
                'parameter_ui_schema' => json_encode([
                    ['name' => 'p_from_date', 'label' => 'Từ ngày', 'control' => 'date', 'default' => 'current_date', 'required' => true],
                    ['name' => 'p_to_date', 'label' => 'Đến ngày', 'control' => 'date', 'default' => 'current_date', 'required' => true],
                    ['name' => 'p_national', 'label' => 'Mã quốc tịch', 'control' => 'text', 'default' => '', 'required' => false],
                    ['name' => 'p_guest_type', 'label' => 'Loại khách', 'control' => 'text', 'default' => '', 'required' => false],
                    [
                        'name' => 'p_view_mode', 'label' => 'Chế độ xem', 'control' => 'select', 'default' => 'luotguest', 'required' => true,
                        'options' => [
                            ['value' => 'luotguest', 'label' => 'Theo lượt khách'],
                            ['value' => 'guestnight', 'label' => 'Theo đêm khách'],
                        ],
                    ],
                    ['name' => 'p_is_detail_vn', 'label' => 'Chi tiết tỉnh/thành Việt Nam', 'control' => 'checkbox', 'default' => false, 'required' => false],
                ], JSON_UNESCAPED_UNICODE),
                'sort_order' => 48,
                'is_active' => 1,
                'show_in_menu' => 1,
                'menu_locations' => json_encode(['frontdesk', 'reservation', 'management']),
                'menu_top_order' => 20,
                'menu_group_order' => 30,
                'menu_item_order' => 48,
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
CREATE PROCEDURE `rpt_nationality_statistics`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_national VARCHAR(50),
    IN p_guest_type VARCHAR(50),
    IN p_view_mode VARCHAR(20),
    IN p_is_detail_vn TINYINT
)
    READS SQL DATA
BEGIN
    DECLARE v_from DATE DEFAULT COALESCE(p_from_date, CURRENT_DATE());
    DECLARE v_to DATE DEFAULT COALESCE(p_to_date, CURRENT_DATE());
    DECLARE v_system_date DATE DEFAULT CURRENT_DATE();

    SELECT COALESCE(
        MAX(CASE
            WHEN LOWER(name) IN ('systemdate', 'system_date') AND TRIM(COALESCE(value, '')) REGEXP '^[0-9]{4}-[0-9]{2}-[0-9]{2}'
                THEN STR_TO_DATE(LEFT(TRIM(value), 10), '%Y-%m-%d')
            ELSE NULL
        END),
        (SELECT DATE(sdr.system_date) FROM system_date_rolls AS sdr ORDER BY sdr.id DESC LIMIT 1),
        CURRENT_DATE()
    ) INTO v_system_date
    FROM hotel_configs;

    WITH RECURSIVE dates AS (
        SELECT v_from AS stay_date
        UNION ALL
        SELECT DATE_ADD(stay_date, INTERVAL 1 DAY) FROM dates WHERE stay_date < v_to
    ),
    posted_nights AS (
        SELECT DISTINCT
            COALESCE(NULLIF(TRIM(sb.RentalRoomId2), ''), NULLIF(TRIM(sb.RentalRoomId1), '')) AS rental_room_id,
            DATE(COALESCE(rnb.date, sb.Date)) AS stay_date
        FROM service_bills sb
        INNER JOIN room_night_bills rnb ON rnb.bill_id = sb.Ma AND rnb.is_room_night = 1
        WHERE COALESCE(sb.Edit, 0) = 0
          AND COALESCE(sb.Status, 1) <> 3
          AND sb.ServiceId = 'RM'
          AND DATE(COALESCE(rnb.date, sb.Date)) BETWEEN v_from AND v_to
    ),
    room_nights AS (
        SELECT pn.rental_room_id, pn.stay_date
        FROM posted_nights pn
        WHERE pn.stay_date < v_system_date
        UNION
        SELECT br.id AS rental_room_id, d.stay_date
        FROM booking_rooms br
        INNER JOIN dates d ON d.stay_date >= v_system_date
          AND (
              (d.stay_date >= DATE(br.arrival_date) AND d.stay_date < DATE(br.departure_date))
              OR (DATE(br.arrival_date) = DATE(br.departure_date) AND d.stay_date = DATE(br.arrival_date) AND COALESCE(br.is_day_use, 0) = 1)
          )
        WHERE br.deleted_at IS NULL
          AND br.status IN (0, 1, 2)
    ),
    guest_stays AS (
        SELECT
            rn.stay_date,
            br.id AS rental_room_id,
            g.id AS guest_id,
            UPPER(COALESCE(NULLIF(TRIM(n.nationality_id), ''), NULLIF(TRIM(g.nationality_code), ''), '---')) AS nat_code,
            CASE
                WHEN COALESCE(p_is_detail_vn, 0) = 1
                 AND UPPER(COALESCE(NULLIF(TRIM(n.nationality_id), ''), NULLIF(TRIM(g.nationality_code), ''), '')) IN ('VNM', 'VN')
                THEN COALESCE(NULLIF(TRIM(g.province), ''), 'Việt Nam (Chưa rõ tỉnh)')
                ELSE COALESCE(NULLIF(TRIM(n.nationality_name), ''), NULLIF(TRIM(n.nationality_name_en), ''), NULLIF(TRIM(n.nationality_code), ''), 'Chưa xác định')
            END AS nat_label,
            CASE
                WHEN LOWER(CAST(g.gender AS CHAR)) IN ('0', 'm', 'male', 'nam') THEN 'M'
                WHEN LOWER(CAST(g.gender AS CHAR)) IN ('1', 'f', 'female', 'nu', 'nữ') THEN 'F'
                ELSE 'O'
            END AS gender_norm,
            b.id AS booking_id
        FROM room_nights rn
        INNER JOIN booking_rooms br ON br.id = rn.rental_room_id AND br.deleted_at IS NULL
        INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL AND b.status NOT IN (3, 4)
        LEFT JOIN registration_statuses rs ON (rs.id = b.registration_status_id OR rs.booking_status_id = b.registration_status_id)
        LEFT JOIN rooms r ON r.room_number = br.room_number
        INNER JOIN booking_room_guests brg ON brg.booking_room_id = br.id
          AND COALESCE(brg.status, 1) IN (0, 1, 2, 100)
          AND NOT (COALESCE(brg.status, 1) = 2 AND brg.actual_checkout_date IS NOT NULL AND DATE(brg.actual_checkout_date) < rn.stay_date)
        INNER JOIN guests g ON g.id = brg.guest_id
        LEFT JOIN nationalities n ON n.id = (
            SELECT n2.id FROM nationalities n2
            WHERE n2.nationality_id = g.nationality_code OR n2.nationality_code = g.nationality_code
            ORDER BY (n2.nationality_id = g.nationality_code) DESC, n2.id
            LIMIT 1
        )
        WHERE COALESCE(rs.is_availability, 1) = 1
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
          AND (COALESCE(p_national, '') = '' OR UPPER(COALESCE(g.nationality_code, '')) LIKE CONCAT('%', UPPER(p_national), '%') OR UPPER(COALESCE(n.nationality_id, '')) LIKE CONCAT('%', UPPER(p_national), '%'))
          AND (COALESCE(p_guest_type, '') = '' OR LOWER(COALESCE(g.guest_type, '')) LIKE CONCAT('%', LOWER(p_guest_type), '%'))
    ),
    grouped AS (
        SELECT
            MIN(nat_code) AS NationalityCode,
            nat_label AS FirstNameNationality,
            CASE
                WHEN LOWER(COALESCE(p_view_mode, 'luotguest')) = 'luotguest'
                THEN COUNT(DISTINCT CONCAT(booking_id, ':', guest_id))
                ELSE COUNT(*)
            END AS Quantity,
            COUNT(*) AS GuestNight,
            COUNT(DISTINCT CASE WHEN gender_norm = 'M' THEN CONCAT(booking_id, ':', guest_id) END) AS Male,
            COUNT(DISTINCT CASE WHEN gender_norm = 'F' THEN CONCAT(booking_id, ':', guest_id) END) AS Female,
            COUNT(DISTINCT CASE WHEN gender_norm = 'O' THEN CONCAT(booking_id, ':', guest_id) END) AS Other,
            COUNT(DISTINCT rental_room_id) AS Room
        FROM guest_stays
        GROUP BY nat_label
    )
    SELECT
        ROW_NUMBER() OVER (ORDER BY GuestNight DESC, Quantity DESC, FirstNameNationality ASC) AS STT,
        NationalityCode,
        FirstNameNationality,
        Quantity,
        GuestNight,
        Male,
        Female,
        Other,
        Room,
        COALESCE(ROUND(GuestNight * 100.0 / NULLIF(SUM(GuestNight) OVER (), 0), 2), 0.00) AS PerGuestNight
    FROM grouped
    ORDER BY STT;
END
SQL;
    }
};
