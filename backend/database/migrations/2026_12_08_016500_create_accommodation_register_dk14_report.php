<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const SOURCE_CODE = 'ACCOMMODATION_REGISTER_DK14';
    private const REPORT_CODE = 'ACCOMMODATION_REGISTER_DK14';
    private const PROC_NAME = 'rpt_accommodation_register_dk14';
    private const TEMPLATE_CODE = 'ACCOMMODATION_REGISTER_DK14_REFERENCE';

    public function up(): void
    {
        $db = DB::connection();
        $schema = $db->getDatabaseName();
        $provider = require database_path('report_templates/accommodation_register_dk14_reference.php');
        $def = $provider->definition();

        if (in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            $db->unprepared('DROP PROCEDURE IF EXISTS `'.self::PROC_NAME.'`');
            $db->unprepared($this->procedureSql());
        }

        $db->transaction(function () use ($db, $schema, $def): void {
            $dsPayload = [
                'code' => self::SOURCE_CODE,
                'name' => 'Nguồn dữ liệu sổ đăng ký lưu trú ĐK 14',
                'description' => 'Chuyển đổi từ vw_033: danh sách khai báo tạm trú ĐK 14 (PA08).',
                'source_type' => 'procedure',
                'schema_name' => $schema,
                'object_name' => self::PROC_NAME,
                'parameter_schema' => json_encode([
                    ['name' => 'p_from_date', 'mode' => 'IN', 'data_type' => 'date', 'database_type' => 'date', 'position' => 1, 'required' => true],
                    ['name' => 'p_to_date', 'mode' => 'IN', 'data_type' => 'date', 'database_type' => 'date', 'position' => 2, 'required' => true],
                    ['name' => 'p_status_mode', 'mode' => 'IN', 'data_type' => 'varchar', 'database_type' => 'varchar(20)', 'position' => 3, 'required' => false],
                    ['name' => 'p_nationality_scope', 'mode' => 'IN', 'data_type' => 'varchar', 'database_type' => 'varchar(20)', 'position' => 4, 'required' => false],
                    ['name' => 'p_room_number', 'mode' => 'IN', 'data_type' => 'varchar', 'database_type' => 'varchar(30)', 'position' => 5, 'required' => false],
                ], JSON_UNESCAPED_UNICODE),
                'field_schema' => json_encode([
                    ['name' => 'STT', 'type' => 'integer', 'nullable' => false],
                    ['name' => 'Ma', 'type' => 'string', 'nullable' => false],
                    ['name' => 'CustomerId', 'type' => 'string', 'nullable' => false],
                    ['name' => 'BookingId', 'type' => 'integer', 'nullable' => false],
                    ['name' => 'BookingCode', 'type' => 'string', 'nullable' => false],
                    ['name' => 'FullName', 'type' => 'string', 'nullable' => false],
                    ['name' => 'Gender', 'type' => 'string', 'nullable' => false],
                    ['name' => 'Birthday', 'type' => 'string', 'nullable' => true],
                    ['name' => 'Address', 'type' => 'string', 'nullable' => true],
                    ['name' => 'NumOfRoom', 'type' => 'string', 'nullable' => true],
                    ['name' => 'ActualNumOfDays', 'type' => 'integer', 'nullable' => false],
                    ['name' => 'ArrivalDate', 'type' => 'string', 'nullable' => false],
                    ['name' => 'DepartureDate', 'type' => 'string', 'nullable' => false],
                    ['name' => 'PassPort', 'type' => 'string', 'nullable' => true],
                    ['name' => 'KindOfPaper', 'type' => 'string', 'nullable' => true],
                    ['name' => 'Nationality', 'type' => 'string', 'nullable' => true],
                    ['name' => 'NationalityCode', 'type' => 'string', 'nullable' => true],
                    ['name' => 'Visa', 'type' => 'string', 'nullable' => true],
                    ['name' => 'lydoluutru', 'type' => 'string', 'nullable' => true],
                ], JSON_UNESCAPED_UNICODE),
                'sample_parameters' => json_encode([
                    'p_from_date' => '2026-09-01',
                    'p_to_date' => '2026-09-11',
                    'p_status_mode' => 'ALL',
                    'p_nationality_scope' => 'ALL',
                    'p_room_number' => '',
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
                'parameter_defaults' => json_encode(['p_status_mode' => 'ALL', 'p_nationality_scope' => 'ALL']),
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
                'name' => 'Sổ đăng ký lưu trú (ĐK 14)',
                'group' => 'Báo cáo thống kê lễ tân',
                'description' => 'Sổ đăng ký tạm trú ĐK 14 phục vụ khai báo lưu trú công an.',
                'report_data_source_id' => $dsId,
                'parameter_ui_schema' => json_encode([
                    ['name' => 'p_from_date', 'label' => 'Từ ngày đến', 'control' => 'date', 'default' => 'current_date', 'required' => true],
                    ['name' => 'p_to_date', 'label' => 'Đến ngày đến', 'control' => 'date', 'default' => 'current_date', 'required' => true],
                    [
                        'name' => 'p_status_mode', 'label' => 'Trạng thái khách', 'control' => 'select', 'default' => 'ALL', 'required' => true,
                        'options' => [
                            ['value' => 'ALL', 'label' => 'Tất cả (Đang ở & Đã trả)'],
                            ['value' => 'INHOUSE', 'label' => 'Khách đang ở'],
                            ['value' => 'CHECKEDOUT', 'label' => 'Khách đã trả phòng'],
                        ],
                    ],
                    [
                        'name' => 'p_nationality_scope', 'label' => 'Phạm vi quốc tịch', 'control' => 'select', 'default' => 'ALL', 'required' => true,
                        'options' => [
                            ['value' => 'ALL', 'label' => 'Tất cả'],
                            ['value' => 'FOREIGN', 'label' => 'Khách nước ngoài'],
                            ['value' => 'VN', 'label' => 'Khách Việt Nam'],
                        ],
                    ],
                    ['name' => 'p_room_number', 'label' => 'Phòng', 'control' => 'select', 'default' => '', 'required' => false, 'options_source' => 'rooms'],
                ], JSON_UNESCAPED_UNICODE),
                'sort_order' => 49,
                'is_active' => 1,
                'show_in_menu' => 1,
                'menu_locations' => json_encode(['frontdesk', 'reservation', 'management']),
                'menu_top_order' => 20,
                'menu_group_order' => 30,
                'menu_item_order' => 49,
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
CREATE PROCEDURE `rpt_accommodation_register_dk14`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_status_mode VARCHAR(20),
    IN p_nationality_scope VARCHAR(20),
    IN p_room_number VARCHAR(30)
)
    READS SQL DATA
BEGIN
    DECLARE v_from DATE DEFAULT COALESCE(p_from_date, CURRENT_DATE());
    DECLARE v_to DATE DEFAULT COALESCE(p_to_date, CURRENT_DATE());

    SELECT
        ROW_NUMBER() OVER (ORDER BY COALESCE(r.orders, 999999), br.room_number, COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date), brg.id) AS STT,
        br.id AS Ma,
        g.id AS CustomerId,
        b.id AS BookingId,
        CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), b.id) AS BookingCode,
        TRIM(CONCAT_WS(' ', NULLIF(g.title, ''), g.full_name)) AS FullName,
        CASE
            WHEN LOWER(CAST(g.gender AS CHAR)) IN ('0', 'm', 'male', 'nam') THEN 'M'
            WHEN LOWER(CAST(g.gender AS CHAR)) IN ('1', 'f', 'female', 'nu', 'nữ') THEN 'F'
            ELSE 'O'
        END AS Gender,
        IF(g.dob IS NOT NULL, DATE_FORMAT(g.dob, '%d/%m/%Y'), '') AS Birthday,
        CASE WHEN UPPER(COALESCE(n.nationality_id, g.nationality_code, '')) IN ('VNM', 'VN') THEN 'C' ELSE 'D' END AS XDNS,
        COALESCE(NULLIF(g.address, ''), CONCAT_WS(', ', NULLIF(g.ward, ''), NULLIF(g.district, ''), NULLIF(g.province, '')), '') AS Address,
        COALESCE(g.occupation, '') AS NgheNghiep,
        COALESCE(br.room_number, '') AS NumOfRoom,
        COALESCE(br.rate, 0) AS Rate,
        COALESCE(br.ActutalNumOfDays, 0) AS ActualNumOfDays,
        COALESCE(br.NumOfDays, 0) AS NumOfDays,
        DATE_FORMAT(COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date), '%d/%m/%Y') AS ArrivalDate,
        DATE_FORMAT(COALESCE(brg.actual_checkout_date, br.CheckoutDate, br.departure_date), '%d/%m/%Y') AS DepartureDate,
        COALESCE(TIME_FORMAT(COALESCE(brg.actual_arrival_time, br.arrival_time), '%H:%i'), '') AS ArrivalTime,
        COALESCE(TIME_FORMAT(COALESCE(brg.actual_checkout_time, br.CheckoutTime, br.departure_time), '%H:%i'), '') AS OpenTimeDi,
        CASE WHEN UPPER(COALESCE(n.nationality_id, g.nationality_code, '')) IN ('VNM', 'VN') THEN '1' ELSE '0' END AS VN,
        COALESCE(NULLIF(g.passport_number, ''), NULLIF(g.id_number, ''), '') AS PassPort,
        COALESCE(NULLIF(g.id_type, ''), IF(NULLIF(g.passport_number, '') IS NOT NULL, 'Hộ chiếu', 'CCCD')) AS KindOfPaper,
        COALESCE(n.nationality_id, g.nationality_code, '---') AS Nationality,
        COALESCE(n.nationality_name, n.nationality_name_en, 'Chưa xác định') AS FirstNameNationality,
        COALESCE(NULLIF(n.nationality_code, ''), CONCAT_WS(' - ', NULLIF(n.nationality_id, ''), NULLIF(n.nationality_name_en, '')), 'Unindentified') AS NationalityCode,
        COALESCE(g.visa_no, '') AS Visa,
        COALESCE(NULLIF(g.entry_purpose, ''), 'DL') AS PurposeId,
        IF(g.entry_date IS NOT NULL, DATE_FORMAT(g.entry_date, '%d/%m/%Y'), '') AS EntryDate,
        COALESCE(g.border_gate, '') AS BorderGate,
        IF(g.visa_expiry_date IS NOT NULL, DATE_FORMAT(g.visa_expiry_date, '%d/%m/%Y'), '') AS ExitDate,
        COALESCE(g.province, '') AS Tinh,
        COALESCE(br.status, 0) AS Status,
        COALESCE(r.orders, 999999) AS Orders,
        COALESCE(NULLIF(g.entry_purpose, ''), 'Du lịch') AS lydoluutru,
        IF(g.temp_residence_to IS NOT NULL, DATE_FORMAT(g.temp_residence_to, '%d/%m/%Y'), '') AS TemporaryStayUntil,
        IF(NULLIF(g.passport_number, '') IS NOT NULL, 'Passport', COALESCE(g.id_type, 'ID Card')) AS KindOfPaperId
    FROM booking_room_guests brg
    INNER JOIN booking_rooms br ON br.id = brg.booking_room_id AND br.deleted_at IS NULL
    INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL AND b.status NOT IN (3, 4)
    INNER JOIN guests g ON g.id = brg.guest_id
    LEFT JOIN registration_statuses rs ON (rs.id = b.registration_status_id OR rs.booking_status_id = b.registration_status_id)
    LEFT JOIN rooms r ON r.room_number = br.room_number
    LEFT JOIN nationalities n ON n.id = (
        SELECT n2.id FROM nationalities n2
        WHERE n2.nationality_id = g.nationality_code OR n2.nationality_code = g.nationality_code
        ORDER BY (n2.nationality_id = g.nationality_code) DESC, n2.id
        LIMIT 1
    )
    LEFT JOIN hotel_settings hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings hs0)
    WHERE COALESCE(rs.is_availability, 1) = 1
      AND COALESCE(r.is_internal, 0) = 0
      AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
      AND COALESCE(br.status, 0) IN (0, 1, 2)
      AND COALESCE(brg.status, br.status, 0) IN (0, 1, 2)
      AND br.move_room IS NULL
      AND DATE(COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date)) BETWEEN v_from AND v_to
      AND (
          COALESCE(NULLIF(UPPER(p_status_mode), ''), 'ALL') = 'ALL'
          OR (UPPER(p_status_mode) = 'INHOUSE' AND br.status = 1)
          OR (UPPER(p_status_mode) = 'CHECKEDOUT' AND br.status = 2)
      )
      AND (
          COALESCE(NULLIF(UPPER(p_nationality_scope), ''), 'ALL') = 'ALL'
          OR (UPPER(p_nationality_scope) = 'FOREIGN' AND UPPER(COALESCE(n.nationality_id, g.nationality_code, '')) NOT IN ('VNM', 'VN'))
          OR (UPPER(p_nationality_scope) = 'VN' AND UPPER(COALESCE(n.nationality_id, g.nationality_code, '')) IN ('VNM', 'VN'))
      )
      AND (COALESCE(p_room_number, '') = '' OR br.room_number = p_room_number)
    ORDER BY STT;
END
SQL;
    }
};
