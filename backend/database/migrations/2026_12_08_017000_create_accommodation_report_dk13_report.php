<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const SOURCE_CODE = 'ACCOMMODATION_REPORT_DK13';
    private const REPORT_CODE = 'ACCOMMODATION_REPORT_DK13';
    private const PROC_NAME = 'rpt_accommodation_report_dk13';
    private const TEMPLATE_CODE = 'ACCOMMODATION_REPORT_DK13_REFERENCE';

    public function up(): void
    {
        $db = DB::connection();
        $schema = $db->getDatabaseName();
        $provider = require database_path('report_templates/accommodation_report_dk13_reference.php');
        $def = $provider->definition();

        if (in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            $db->unprepared('DROP PROCEDURE IF EXISTS `'.self::PROC_NAME.'`');
            $db->unprepared($this->procedureSql());
        }

        $db->transaction(function () use ($db, $schema, $def): void {
            $dsPayload = [
                'code' => self::SOURCE_CODE,
                'name' => 'Nguồn dữ liệu thống kê lưu trú ĐK 13',
                'description' => 'Chuyển đổi từ sp_296: so sánh số lượt khách khai báo lưu trú theo quốc tịch giữa hai kỳ.',
                'source_type' => 'procedure',
                'schema_name' => $schema,
                'object_name' => self::PROC_NAME,
                'parameter_schema' => json_encode([
                    ['name' => 'p_from_date', 'mode' => 'IN', 'data_type' => 'date', 'database_type' => 'date', 'position' => 1, 'required' => true],
                    ['name' => 'p_to_date', 'mode' => 'IN', 'data_type' => 'date', 'database_type' => 'date', 'position' => 2, 'required' => true],
                    ['name' => 'p_from_compare_date', 'mode' => 'IN', 'data_type' => 'date', 'database_type' => 'date', 'position' => 3, 'required' => true],
                    ['name' => 'p_to_compare_date', 'mode' => 'IN', 'data_type' => 'date', 'database_type' => 'date', 'position' => 4, 'required' => true],
                    ['name' => 'p_nationality_option', 'mode' => 'IN', 'data_type' => 'int', 'database_type' => 'int', 'position' => 5, 'required' => false],
                    ['name' => 'p_id_number_option', 'mode' => 'IN', 'data_type' => 'int', 'database_type' => 'int', 'position' => 6, 'required' => false],
                ], JSON_UNESCAPED_UNICODE),
                'field_schema' => json_encode([
                    ['name' => 'STT', 'type' => 'integer', 'nullable' => false],
                    ['name' => 'Nationality', 'type' => 'string', 'nullable' => false],
                    ['name' => 'NumGuestCurrent', 'type' => 'integer', 'nullable' => false],
                    ['name' => 'NumGuestCompare', 'type' => 'integer', 'nullable' => false],
                    ['name' => 'DiffCount', 'type' => 'integer', 'nullable' => false],
                    ['name' => 'DiffPercent', 'type' => 'number', 'nullable' => false],
                ], JSON_UNESCAPED_UNICODE),
                'sample_parameters' => json_encode([
                    'p_from_date' => '2026-09-01',
                    'p_to_date' => '2026-09-11',
                    'p_from_compare_date' => '2026-08-01',
                    'p_to_compare_date' => '2026-08-31',
                    'p_nationality_option' => 0,
                    'p_id_number_option' => 0,
                ]),
                'max_rows' => 1000,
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
                'parameter_defaults' => json_encode(['p_nationality_option' => 0, 'p_id_number_option' => 0]),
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
                'name' => 'Báo cáo thống kê lưu trú (ĐK 13)',
                'group' => 'Báo cáo thống kê lễ tân',
                'description' => 'So sánh số lượt khách lưu trú theo quốc tịch giữa kỳ hiện tại và kỳ đối chiếu (mẫu ĐK 13).',
                'report_data_source_id' => $dsId,
                'parameter_ui_schema' => json_encode([
                    ['name' => 'p_from_date', 'label' => 'Từ ngày', 'control' => 'date', 'default' => 'current_date', 'required' => true],
                    ['name' => 'p_to_date', 'label' => 'Đến ngày', 'control' => 'date', 'default' => 'current_date', 'required' => true],
                    ['name' => 'p_from_compare_date', 'label' => 'Từ ngày so sánh', 'control' => 'date', 'default' => 'current_date', 'required' => true],
                    ['name' => 'p_to_compare_date', 'label' => 'Đến ngày so sánh', 'control' => 'date', 'default' => 'current_date', 'required' => true],
                    [
                        'name' => 'p_nationality_option', 'label' => 'Nhóm quốc tịch', 'control' => 'select', 'default' => '0', 'required' => true,
                        'options' => [
                            ['value' => '0', 'label' => 'Tất cả'],
                            ['value' => '1', 'label' => 'Việt Nam (VNM)'],
                            ['value' => '2', 'label' => 'Nước ngoài'],
                        ],
                    ],
                    [
                        'name' => 'p_id_number_option', 'label' => 'Số giấy tờ tùy thân', 'control' => 'select', 'default' => '0', 'required' => true,
                        'options' => [
                            ['value' => '0', 'label' => 'Tất cả'],
                            ['value' => '1', 'label' => 'Đã có số giấy tờ'],
                            ['value' => '2', 'label' => 'Chưa có số giấy tờ'],
                        ],
                    ],
                ], JSON_UNESCAPED_UNICODE),
                'sort_order' => 50,
                'is_active' => 1,
                'show_in_menu' => 1,
                'menu_locations' => json_encode(['frontdesk', 'reservation', 'management']),
                'menu_top_order' => 20,
                'menu_group_order' => 30,
                'menu_item_order' => 50,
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
CREATE PROCEDURE `rpt_accommodation_report_dk13`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_from_compare_date DATE,
    IN p_to_compare_date DATE,
    IN p_nationality_option INT,
    IN p_id_number_option INT
)
    READS SQL DATA
BEGIN
    DECLARE v_from DATE DEFAULT COALESCE(p_from_date, CURRENT_DATE());
    DECLARE v_to DATE DEFAULT COALESCE(p_to_date, CURRENT_DATE());
    DECLARE v_cmp_from DATE DEFAULT COALESCE(p_from_compare_date, p_from_date, CURRENT_DATE());
    DECLARE v_cmp_to DATE DEFAULT COALESCE(p_to_compare_date, p_to_date, CURRENT_DATE());
    DECLARE v_nat_opt INT DEFAULT COALESCE(p_nationality_option, 0);
    DECLARE v_id_opt INT DEFAULT COALESCE(p_id_number_option, 0);

    WITH base_guests AS (
        SELECT
            DATE(COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date)) AS stay_arr,
            COALESCE(n.nationality_id, g.nationality_code, '---') AS nat_id,
            COALESCE(
                NULLIF(n.nationality_code, ''),
                NULLIF(CONCAT_WS(' - ', NULLIF(n.nationality_id, ''), NULLIF(n.nationality_name_en, '')), ''),
                'Unindentified'
            ) AS nat_display,
            COALESCE(NULLIF(TRIM(g.passport_number), ''), NULLIF(TRIM(g.id_number), ''), '') AS doc_no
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
        WHERE COALESCE(rs.is_availability, 1) = 1
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
          AND COALESCE(br.status, 0) IN (0, 1, 2)
          AND COALESCE(brg.status, br.status, 0) IN (0, 1, 2, 100)
          AND COALESCE(br.move_room, 0) = 0
          AND (
              DATE(COALESCE(brg.actual_checkout_date, br.CheckoutDate, br.departure_date))
                  <> DATE(COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date))
              OR COALESCE(brg.status, br.status, 0) <> 100
          )
          AND (
              (DATE(COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date)) BETWEEN v_from AND v_to)
              OR (DATE(COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date)) BETWEEN v_cmp_from AND v_cmp_to)
          )
    ),
    filtered AS (
        SELECT *
        FROM base_guests
        WHERE (
            v_nat_opt = 0
            OR (v_nat_opt = 1 AND UPPER(nat_id) IN ('VNM', 'VN'))
            OR (v_nat_opt = 2 AND UPPER(nat_id) NOT IN ('VNM', 'VN'))
        )
          AND (
            v_id_opt = 0
            OR (v_id_opt = 1 AND doc_no <> '')
            OR (v_id_opt = 2 AND doc_no = '')
        )
    ),
    grouped AS (
        SELECT
            nat_display AS Nationality,
            SUM(CASE WHEN stay_arr BETWEEN v_from AND v_to THEN 1 ELSE 0 END) AS NumGuestCurrent,
            SUM(CASE WHEN stay_arr BETWEEN v_cmp_from AND v_cmp_to THEN 1 ELSE 0 END) AS NumGuestCompare
        FROM filtered
        GROUP BY nat_display
        HAVING NumGuestCurrent > 0 OR NumGuestCompare > 0
    )
    SELECT
        ROW_NUMBER() OVER (ORDER BY NumGuestCurrent DESC, NumGuestCompare DESC, Nationality ASC) AS STT,
        Nationality,
        NumGuestCurrent,
        NumGuestCompare,
        (NumGuestCurrent - NumGuestCompare) AS DiffCount,
        CASE
            WHEN NumGuestCompare = 0 THEN 0.00
            ELSE ROUND((NumGuestCurrent - NumGuestCompare) * 100.0 / NumGuestCompare, 2)
        END AS DiffPercent
    FROM grouped
    ORDER BY STT;
END
SQL;
    }
};
