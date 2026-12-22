<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Wave 2 (R636 ĐK14 + R637 ĐK13):
 * - Gom bộ lọc ngày thành control `date-range` cho ACCOMMODATION_REGISTER_DK14 (1 cặp)
 *   và ACCOMMODATION_REPORT_DK13 (2 cặp: kỳ báo cáo & kỳ so sánh).
 * - Chuẩn hóa logic lọc chuỗi đổi phòng 1..N chặng (recursive CTE chặn self-loop/vòng lặp,
 *   guard move_room='0'), chuyển khách cục bộ / gộp phòng (move_room IS NULL) cho cả người lớn
 *   và trẻ em dùng chung giữa ĐK14 và ĐK13 -> đảm bảo COUNT(ĐK14) === SUM(NumGuestCurrent ĐK13).
 * - Gắn `data-no-translate` cho cột họ tên/địa chỉ trên mẫu ĐK14.
 */
return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection($this->getConnection());

        if ($db->getDriverName() === 'mysql') {
            $db->unprepared('DROP PROCEDURE IF EXISTS `rpt_accommodation_register_dk14`');
            $db->unprepared($this->dk14ProcedureUp());
            $db->unprepared('DROP PROCEDURE IF EXISTS `rpt_accommodation_report_dk13`');
            $db->unprepared($this->dk13ProcedureUp());
        }

        $this->updateUiSchemas($db, false);
        $this->updateDk14Template($db, false);
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());

        if ($db->getDriverName() === 'mysql') {
            $db->unprepared('DROP PROCEDURE IF EXISTS `rpt_accommodation_register_dk14`');
            $db->unprepared($this->dk14ProcedureDown());
            $db->unprepared('DROP PROCEDURE IF EXISTS `rpt_accommodation_report_dk13`');
            $db->unprepared($this->dk13ProcedureDown());
        }

        $this->updateUiSchemas($db, true);
        $this->updateDk14Template($db, true);
    }

    private function updateUiSchemas($db, bool $rollback): void
    {
        $this->transformSchema($db, 'ACCOMMODATION_REGISTER_DK14', function (array $schema) use ($rollback): array {
            foreach ($schema as &$item) {
                if (($item['name'] ?? '') === 'p_from_date') {
                    if ($rollback) {
                        $item['control'] = 'date';
                        $item['label'] = 'Từ ngày đến';
                        unset($item['range_end_parameter']);
                    } else {
                        $item['control'] = 'date-range';
                        $item['label'] = 'Chọn ngày đến';
                        $item['range_end_parameter'] = 'p_to_date';
                    }
                } elseif (($item['name'] ?? '') === 'p_to_date') {
                    $item['control'] = $rollback ? 'date' : 'hidden';
                    $item['label'] = 'Đến ngày đến';
                }
            }
            unset($item);

            return $schema;
        });

        $this->transformSchema($db, 'ACCOMMODATION_REPORT_DK13', function (array $schema) use ($rollback): array {
            foreach ($schema as &$item) {
                if (($item['name'] ?? '') === 'p_from_date') {
                    if ($rollback) {
                        $item['control'] = 'date';
                        $item['label'] = 'Từ ngày';
                        unset($item['range_end_parameter']);
                    } else {
                        $item['control'] = 'date-range';
                        $item['label'] = 'Kỳ báo cáo';
                        $item['range_end_parameter'] = 'p_to_date';
                    }
                } elseif (($item['name'] ?? '') === 'p_to_date') {
                    $item['control'] = $rollback ? 'date' : 'hidden';
                    $item['label'] = 'Đến ngày';
                } elseif (($item['name'] ?? '') === 'p_from_compare_date') {
                    if ($rollback) {
                        $item['control'] = 'date';
                        $item['label'] = 'Từ ngày so sánh';
                        unset($item['range_end_parameter']);
                    } else {
                        $item['control'] = 'date-range';
                        $item['label'] = 'Kỳ so sánh';
                        $item['range_end_parameter'] = 'p_to_compare_date';
                    }
                } elseif (($item['name'] ?? '') === 'p_to_compare_date') {
                    $item['control'] = $rollback ? 'date' : 'hidden';
                    $item['label'] = 'Đến ngày so sánh';
                }
            }
            unset($item);

            return $schema;
        });
    }

    private function transformSchema($db, string $code, callable $transformer): void
    {
        $def = $db->table('report_definitions')->where('code', $code)->first();
        if (! $def) {
            return;
        }
        $schema = json_decode((string) ($def->parameter_ui_schema ?? '[]'), true);
        if (! is_array($schema)) {
            return;
        }
        $updated = $transformer($schema);
        $encoded = json_encode($updated, JSON_UNESCAPED_UNICODE);
        if ($encoded !== false && $encoded !== $def->parameter_ui_schema) {
            $db->table('report_definitions')->where('id', $def->id)->update([
                'parameter_ui_schema' => $encoded,
                'updated_at' => now(),
            ]);
        }
    }

    private function updateDk14Template($db, bool $rollback): void
    {
        $tpl = $db->table('templates')->where('report', 'ACCOMMODATION_REGISTER_DK14_REFERENCE')->first();
        if (! $tpl) {
            return;
        }
        $html = (string) ($tpl->content_html ?? '');
        $pairs = [
            [
                '<td class="left" data-pms-value-type="string">{{row.FullName}}</td>',
                '<td class="left" data-no-translate data-pms-value-type="string">{{row.FullName}}</td>',
            ],
            [
                '<td class="left" data-pms-value-type="string">{{row.Address}}</td>',
                '<td class="left" data-no-translate data-pms-value-type="string">{{row.Address}}</td>',
            ],
        ];
        foreach ($pairs as [$orig, $next]) {
            [$from, $to] = $rollback ? [$next, $orig] : [$orig, $next];
            $html = str_replace($from, $to, $html);
        }
        if ($html !== $tpl->content_html) {
            $db->table('templates')->where('id', $tpl->id)->update([
                'content_html' => $html,
                'updated_at' => now(),
            ]);
        }
    }

    private function dk14ProcedureUp(): string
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

    WITH RECURSIVE room_chain AS (
        SELECT
            br0.id AS leaf_id,
            br0.id AS node_id,
            DATE(br0.arrival_date) AS node_room_arrival,
            0 AS depth,
            CAST(CONCAT(',', br0.id, ',') AS CHAR(2000)) AS visited
        FROM booking_rooms br0
        WHERE br0.deleted_at IS NULL
          AND COALESCE(br0.status, 0) IN (1, 2, 100)
        UNION ALL
        SELECT
            rc.leaf_id,
            prev.id AS node_id,
            DATE(prev.arrival_date) AS node_room_arrival,
            rc.depth + 1,
            CAST(CONCAT(rc.visited, prev.id, ',') AS CHAR(2000))
        FROM room_chain rc
        INNER JOIN booking_rooms prev
            ON NULLIF(NULLIF(TRIM(COALESCE(prev.move_room, '')), ''), '0') = rc.node_id
           AND prev.id <> rc.node_id
           AND prev.deleted_at IS NULL
           AND LOCATE(CONCAT(',', prev.id, ','), rc.visited) = 0
        WHERE rc.depth < 20
    ),
    chain_root AS (
        SELECT
            leaf_id,
            SUBSTRING_INDEX(GROUP_CONCAT(node_id ORDER BY depth DESC), ',', 1) AS root_id,
            CAST(NULLIF(SUBSTRING_INDEX(GROUP_CONCAT(CAST(node_room_arrival AS CHAR) ORDER BY depth DESC), ',', 1), '') AS DATE) AS root_room_arrival
        FROM room_chain
        GROUP BY leaf_id
    ),
    raw_dk14 AS (
        SELECT
            br.id AS Ma,
            g.id AS CustomerId,
            b.id AS BookingId,
            CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), b.id) AS BookingCode,
            TRIM(CONCAT_WS(' ', NULLIF(g.title, ''), g.full_name)) AS FullName,
            CASE
                WHEN REPLACE(LOWER(TRIM(COALESCE(g.title, ''))), '.', '') IN ('mr', 'boy', 'inf', 'kid') THEN 'M'
                WHEN REPLACE(LOWER(TRIM(COALESCE(g.title, ''))), '.', '') IN ('ms', 'mrs', 'miss', 'girl') THEN 'F'
                WHEN LOWER(TRIM(CAST(g.gender AS CHAR))) IN ('1', '0', 'm', 'male', 'nam') THEN 'M'
                WHEN LOWER(TRIM(CAST(g.gender AS CHAR))) IN ('2', 'f', 'female', 'nu', 'nữ') THEN 'F'
                ELSE 'O'
            END AS Gender,
            COALESCE(DATE_FORMAT(g.dob, '%d/%m/%Y'), '') AS Birthday,
            COALESCE(NULLIF(g.address, ''), CONCAT_WS(', ', NULLIF(g.ward, ''), NULLIF(g.district, ''), NULLIF(g.province, '')), '') AS Address,
            COALESCE(g.occupation, '') AS NgheNghiep,
            COALESCE(br.room_number, '') AS NumOfRoom,
            COALESCE(br.rate, 0) AS Rate,
            COALESCE(br.ActutalNumOfDays, 0) AS ActualNumOfDays,
            COALESCE(br.NumOfDays, 0) AS NumOfDays,
            COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date) AS ArrDateRaw,
            COALESCE(brg.actual_checkout_date, br.CheckoutDate, br.departure_date) AS DepDateRaw,
            COALESCE(TIME_FORMAT(COALESCE(brg.actual_arrival_time, br.arrival_time), '%H:%i'), '') AS ArrivalTime,
            COALESCE(TIME_FORMAT(COALESCE(brg.actual_checkout_time, br.CheckoutTime, br.departure_time), '%H:%i'), '') AS OpenTimeDi,
            UPPER(COALESCE(n.nationality_id, g.nationality_code, '')) AS NatUpper,
            COALESCE(NULLIF(g.passport_number, ''), NULLIF(g.id_number, ''), '') AS PassPort,
            CONCAT_WS(' - ', COALESCE(NULLIF(g.passport_number, ''), NULLIF(g.id_number, '')),
                CASE WHEN NULLIF(g.passport_number, '') IS NULL AND NULLIF(g.id_number, '') IS NOT NULL
                     THEN DATE_FORMAT(g.id_issue_date, '%d/%m/%Y') END) AS IdentityDocument,
            COALESCE(NULLIF(g.id_type, ''), IF(NULLIF(g.passport_number, '') IS NOT NULL, 'Hộ chiếu', 'CCCD')) AS KindOfPaper,
            COALESCE(NULLIF(TRIM(n.nationality_id), ''), NULLIF(TRIM(g.nationality_code), ''), '---') AS Nationality,
            COALESCE(NULLIF(TRIM(n.nationality_name), ''), NULLIF(TRIM(n.nationality_name_en), ''), 'Chưa xác định') AS FirstNameNationality,
            COALESCE(NULLIF(TRIM(n.nationality_code), ''), NULLIF(CONCAT_WS(' - ', NULLIF(TRIM(n.nationality_id), ''), NULLIF(TRIM(n.nationality_name_en), '')), ''), 'Unindentified') AS NationalityCode,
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
            IF(NULLIF(g.passport_number, '') IS NOT NULL, 'Passport', COALESCE(g.id_type, 'ID Card')) AS KindOfPaperId,
            CAST(CONCAT('A-', brg.id) AS CHAR(64)) AS sort_key
        FROM booking_room_guests brg
        INNER JOIN booking_rooms br ON br.id = brg.booking_room_id AND br.deleted_at IS NULL
        INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL AND b.status NOT IN (3, 4)
        INNER JOIN guests g ON g.id = brg.guest_id
        LEFT JOIN chain_root cr ON cr.leaf_id = br.id
        LEFT JOIN registration_statuses rs ON (rs.id = b.registration_status_id OR rs.booking_status_id = b.registration_status_id)
        LEFT JOIN rooms r ON r.room_number = br.room_number
        LEFT JOIN nationalities n ON NULLIF(TRIM(g.nationality_code), '') IS NOT NULL
          AND n.id = (
            SELECT n2.id FROM nationalities n2
            WHERE n2.nationality_id = g.nationality_code OR n2.nationality_code = g.nationality_code
            ORDER BY (n2.nationality_id = g.nationality_code) DESC, n2.id
            LIMIT 1
        )
        LEFT JOIN hotel_settings hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings hs0)
        WHERE COALESCE(rs.is_availability, 1) = 1
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
          AND COALESCE(br.status, 0) IN (1, 2, 100)
          AND COALESCE(brg.status, br.status, 0) IN (0, 1, 2, 100)
          AND (
              DATE(COALESCE(brg.actual_checkout_date, br.CheckoutDate, br.departure_date))
                  <> DATE(COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date))
              OR COALESCE(brg.status, br.status, 0) <> 100
          )
          AND (
              cr.root_id IS NULL
              OR cr.root_id = br.id
              OR DATE(br.arrival_date) = cr.root_room_arrival
          )
          AND NOT EXISTS (
              SELECT 1
              FROM booking_room_guests prev_brg
              INNER JOIN booking_rooms prev_br ON prev_br.id = prev_brg.booking_room_id AND prev_br.deleted_at IS NULL
              WHERE prev_brg.guest_id = brg.guest_id
                AND prev_brg.id <> brg.id
                AND prev_br.id <> br.id
                AND NULLIF(NULLIF(TRIM(COALESCE(prev_br.move_room, '')), ''), '0') IS NULL
                AND COALESCE(prev_brg.status, prev_br.status, 0) = 100
                AND DATE(prev_br.arrival_date) < DATE(br.arrival_date)
                AND DATE(COALESCE(prev_brg.actual_checkout_date, prev_br.CheckoutDate, prev_br.departure_date)) = DATE(br.arrival_date)
          )
          AND DATE(COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date)) BETWEEN v_from AND v_to
          AND (COALESCE(p_room_number, '') = '' OR br.room_number = p_room_number)

        UNION ALL

        SELECT
            br.id AS Ma,
            bc.id AS CustomerId,
            b.id AS BookingId,
            CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), b.id) AS BookingCode,
            TRIM(CONCAT_WS(' ', NULLIF(bc.title, ''), bc.full_name)) AS FullName,
            CASE
                WHEN REPLACE(LOWER(TRIM(COALESCE(bc.title, ''))), '.', '') IN ('mr', 'boy', 'inf', 'kid') THEN 'M'
                WHEN REPLACE(LOWER(TRIM(COALESCE(bc.title, ''))), '.', '') IN ('ms', 'mrs', 'miss', 'girl') THEN 'F'
                WHEN LOWER(TRIM(CAST(bc.gender AS CHAR))) IN ('1', '0', 'm', 'male', 'nam') THEN 'M'
                WHEN LOWER(TRIM(CAST(bc.gender AS CHAR))) IN ('2', 'f', 'female', 'nu', 'nữ') THEN 'F'
                ELSE 'O'
            END AS Gender,
            COALESCE(DATE_FORMAT(bc.dob, '%d/%m/%Y'), '') AS Birthday,
            COALESCE(NULLIF(bc.address, ''), CONCAT_WS(', ', NULLIF(bc.ward, ''), NULLIF(bc.district, ''), NULLIF(bc.province, '')), '') AS Address,
            '' AS NgheNghiep,
            COALESCE(br.room_number, '') AS NumOfRoom,
            COALESCE(br.rate, 0) AS Rate,
            COALESCE(br.ActutalNumOfDays, 0) AS ActualNumOfDays,
            COALESCE(br.NumOfDays, 0) AS NumOfDays,
            COALESCE(brc.actual_arrival_date, br.actual_arrival_date, br.arrival_date) AS ArrDateRaw,
            COALESCE(brc.actual_checkout_date, br.CheckoutDate, br.departure_date) AS DepDateRaw,
            COALESCE(TIME_FORMAT(COALESCE(brc.actual_arrival_time, br.arrival_time), '%H:%i'), '') AS ArrivalTime,
            COALESCE(TIME_FORMAT(COALESCE(brc.actual_checkout_time, br.CheckoutTime, br.departure_time), '%H:%i'), '') AS OpenTimeDi,
            UPPER(COALESCE(n.nationality_id, bc.nationality_code, '')) AS NatUpper,
            COALESCE(NULLIF(bc.passport_number, ''), NULLIF(bc.id_number, ''), '') AS PassPort,
            CONCAT_WS(' - ', COALESCE(NULLIF(bc.passport_number, ''), NULLIF(bc.id_number, '')),
                CASE WHEN NULLIF(bc.passport_number, '') IS NULL AND NULLIF(bc.id_number, '') IS NOT NULL
                     THEN DATE_FORMAT(bc.id_issue_date, '%d/%m/%Y') END) AS IdentityDocument,
            COALESCE(NULLIF(bc.id_type, ''), IF(NULLIF(bc.passport_number, '') IS NOT NULL, 'Hộ chiếu', 'CCCD')) AS KindOfPaper,
            COALESCE(NULLIF(TRIM(n.nationality_id), ''), NULLIF(TRIM(bc.nationality_code), ''), '---') AS Nationality,
            COALESCE(NULLIF(TRIM(n.nationality_name), ''), NULLIF(TRIM(n.nationality_name_en), ''), 'Chưa xác định') AS FirstNameNationality,
            COALESCE(NULLIF(TRIM(n.nationality_code), ''), NULLIF(CONCAT_WS(' - ', NULLIF(TRIM(n.nationality_id), ''), NULLIF(TRIM(n.nationality_name_en), '')), ''), 'Unindentified') AS NationalityCode,
            COALESCE(bc.visa_no, '') AS Visa,
            COALESCE(NULLIF(bc.entry_purpose, ''), 'DL') AS PurposeId,
            IF(bc.entry_date IS NOT NULL, DATE_FORMAT(bc.entry_date, '%d/%m/%Y'), '') AS EntryDate,
            COALESCE(bc.border_gate, '') AS BorderGate,
            IF(bc.visa_expiry_date IS NOT NULL, DATE_FORMAT(bc.visa_expiry_date, '%d/%m/%Y'), '') AS ExitDate,
            COALESCE(bc.province, '') AS Tinh,
            COALESCE(br.status, 0) AS Status,
            COALESCE(r.orders, 999999) AS Orders,
            COALESCE(NULLIF(bc.entry_purpose, ''), 'Du lịch') AS lydoluutru,
            IF(bc.temp_residence_to IS NOT NULL, DATE_FORMAT(bc.temp_residence_to, '%d/%m/%Y'), '') AS TemporaryStayUntil,
            IF(NULLIF(bc.passport_number, '') IS NOT NULL, 'Passport', COALESCE(bc.id_type, 'ID Card')) AS KindOfPaperId,
            CAST(CONCAT('C-', brc.id) AS CHAR(64)) AS sort_key
        FROM booking_room_children brc
        INNER JOIN booking_rooms br ON br.id = brc.booking_room_id AND br.deleted_at IS NULL
        INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL AND b.status NOT IN (3, 4)
        INNER JOIN booking_children bc ON bc.id = brc.booking_child_id
        LEFT JOIN chain_root cr ON cr.leaf_id = br.id
        LEFT JOIN registration_statuses rs ON (rs.id = b.registration_status_id OR rs.booking_status_id = b.registration_status_id)
        LEFT JOIN rooms r ON r.room_number = br.room_number
        LEFT JOIN nationalities n ON NULLIF(TRIM(bc.nationality_code), '') IS NOT NULL
          AND n.id = (
            SELECT n2.id FROM nationalities n2
            WHERE n2.nationality_id = bc.nationality_code OR n2.nationality_code = bc.nationality_code
            ORDER BY (n2.nationality_id = bc.nationality_code) DESC, n2.id
            LIMIT 1
        )
        LEFT JOIN hotel_settings hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings hs0)
        WHERE COALESCE(rs.is_availability, 1) = 1
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
          AND COALESCE(br.status, 0) IN (1, 2, 100)
          AND COALESCE(brc.status, br.status, 0) IN (0, 1, 2, 100)
          AND (
              DATE(COALESCE(brc.actual_checkout_date, br.CheckoutDate, br.departure_date))
                  <> DATE(COALESCE(brc.actual_arrival_date, br.actual_arrival_date, br.arrival_date))
              OR COALESCE(brc.status, br.status, 0) <> 100
          )
          AND (
              cr.root_id IS NULL
              OR cr.root_id = br.id
              OR DATE(br.arrival_date) = cr.root_room_arrival
          )
          AND NOT EXISTS (
              SELECT 1
              FROM booking_room_children prev_brc
              INNER JOIN booking_rooms prev_br ON prev_br.id = prev_brc.booking_room_id AND prev_br.deleted_at IS NULL
              WHERE prev_brc.booking_child_id = brc.booking_child_id
                AND prev_brc.id <> brc.id
                AND prev_br.id <> br.id
                AND NULLIF(NULLIF(TRIM(COALESCE(prev_br.move_room, '')), ''), '0') IS NULL
                AND COALESCE(prev_brc.status, prev_br.status, 0) = 100
                AND DATE(prev_br.arrival_date) < DATE(br.arrival_date)
                AND DATE(COALESCE(prev_brc.actual_checkout_date, prev_br.CheckoutDate, prev_br.departure_date)) = DATE(br.arrival_date)
          )
          AND DATE(COALESCE(brc.actual_arrival_date, br.actual_arrival_date, br.arrival_date)) BETWEEN v_from AND v_to
          AND (COALESCE(p_room_number, '') = '' OR br.room_number = p_room_number)
    )
    SELECT
        ROW_NUMBER() OVER (ORDER BY Orders, NumOfRoom, ArrDateRaw, sort_key) AS STT,
        Ma,
        CustomerId,
        BookingId,
        BookingCode,
        FullName,
        Gender,
        Birthday,
        CASE WHEN Gender = 'M' THEN Birthday ELSE '' END AS MaleBirthday,
        CASE WHEN Gender = 'F' THEN Birthday ELSE '' END AS FemaleBirthday,
        CASE WHEN NatUpper IN ('VNM', 'VN') THEN 'C' ELSE 'D' END AS XDNS,
        Address,
        NgheNghiep,
        NumOfRoom,
        Rate,
        ActualNumOfDays,
        NumOfDays,
        DATE_FORMAT(ArrDateRaw, '%d/%m/%Y') AS ArrivalDate,
        DATE_FORMAT(DepDateRaw, '%d/%m/%Y') AS DepartureDate,
        ArrivalTime,
        OpenTimeDi,
        CONCAT_WS(' ', NULLIF(ArrivalTime, ''), DATE_FORMAT(ArrDateRaw, '%d/%m/%Y')) AS ArrivalStamp,
        CONCAT_WS(' ', NULLIF(OpenTimeDi, ''), DATE_FORMAT(DepDateRaw, '%d/%m/%Y')) AS DepartureStamp,
        IF(NatUpper IN ('VNM', 'VN'), '1', '0') AS VN,
        PassPort,
        IdentityDocument,
        '' AS NotificationContact, '' AS NotificationRecipient, '' AS RegistrationRemarks,
        KindOfPaper,
        Nationality,
        FirstNameNationality,
        NationalityCode,
        Visa,
        PurposeId,
        EntryDate,
        BorderGate,
        ExitDate,
        Tinh,
        Status,
        Orders,
        lydoluutru,
        TemporaryStayUntil,
        KindOfPaperId
    FROM raw_dk14
    WHERE (
        COALESCE(NULLIF(UPPER(p_status_mode), ''), 'ALL') = 'ALL'
        OR (UPPER(p_status_mode) = 'INHOUSE' AND Status = 1)
        OR (UPPER(p_status_mode) = 'CHECKEDOUT' AND Status = 2)
    )
      AND (
        COALESCE(NULLIF(UPPER(p_nationality_scope), ''), 'ALL') = 'ALL'
        OR (UPPER(p_nationality_scope) = 'FOREIGN' AND NatUpper NOT IN ('VNM', 'VN'))
        OR (UPPER(p_nationality_scope) = 'VN' AND NatUpper IN ('VNM', 'VN'))
      )
    ORDER BY STT;
END
SQL;
    }

    private function dk13ProcedureUp(): string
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

    WITH RECURSIVE room_chain AS (
        SELECT
            br0.id AS leaf_id,
            br0.id AS node_id,
            DATE(br0.arrival_date) AS node_room_arrival,
            0 AS depth,
            CAST(CONCAT(',', br0.id, ',') AS CHAR(2000)) AS visited
        FROM booking_rooms br0
        WHERE br0.deleted_at IS NULL
          AND COALESCE(br0.status, 0) IN (1, 2, 100)
        UNION ALL
        SELECT
            rc.leaf_id,
            prev.id AS node_id,
            DATE(prev.arrival_date) AS node_room_arrival,
            rc.depth + 1,
            CAST(CONCAT(rc.visited, prev.id, ',') AS CHAR(2000))
        FROM room_chain rc
        INNER JOIN booking_rooms prev
            ON NULLIF(NULLIF(TRIM(COALESCE(prev.move_room, '')), ''), '0') = rc.node_id
           AND prev.id <> rc.node_id
           AND prev.deleted_at IS NULL
           AND LOCATE(CONCAT(',', prev.id, ','), rc.visited) = 0
        WHERE rc.depth < 20
    ),
    chain_root AS (
        SELECT
            leaf_id,
            SUBSTRING_INDEX(GROUP_CONCAT(node_id ORDER BY depth DESC), ',', 1) AS root_id,
            CAST(NULLIF(SUBSTRING_INDEX(GROUP_CONCAT(CAST(node_room_arrival AS CHAR) ORDER BY depth DESC), ',', 1), '') AS DATE) AS root_room_arrival
        FROM room_chain
        GROUP BY leaf_id
    ),
    base_guests AS (
        SELECT
            DATE(COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date)) AS stay_arr,
            COALESCE(NULLIF(TRIM(n.nationality_id), ''), NULLIF(TRIM(g.nationality_code), ''), '---') AS nat_id,
            COALESCE(
                NULLIF(TRIM(n.nationality_code), ''),
                NULLIF(CONCAT_WS(' - ', NULLIF(TRIM(n.nationality_id), ''), NULLIF(TRIM(n.nationality_name_en), '')), ''),
                'Unindentified'
            ) AS nat_display,
            COALESCE(NULLIF(TRIM(g.passport_number), ''), NULLIF(TRIM(g.id_number), ''), '') AS doc_no
        FROM booking_room_guests brg
        INNER JOIN booking_rooms br ON br.id = brg.booking_room_id AND br.deleted_at IS NULL
        INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL AND b.status NOT IN (3, 4)
        INNER JOIN guests g ON g.id = brg.guest_id
        LEFT JOIN chain_root cr ON cr.leaf_id = br.id
        LEFT JOIN registration_statuses rs ON (rs.id = b.registration_status_id OR rs.booking_status_id = b.registration_status_id)
        LEFT JOIN rooms r ON r.room_number = br.room_number
        LEFT JOIN nationalities n ON NULLIF(TRIM(g.nationality_code), '') IS NOT NULL
          AND n.id = (
            SELECT n2.id FROM nationalities n2
            WHERE n2.nationality_id = g.nationality_code OR n2.nationality_code = g.nationality_code
            ORDER BY (n2.nationality_id = g.nationality_code) DESC, n2.id
            LIMIT 1
        )
        WHERE COALESCE(rs.is_availability, 1) = 1
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
          AND COALESCE(br.status, 0) IN (1, 2, 100)
          AND COALESCE(brg.status, br.status, 0) IN (0, 1, 2, 100)
          AND (
              DATE(COALESCE(brg.actual_checkout_date, br.CheckoutDate, br.departure_date))
                  <> DATE(COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date))
              OR COALESCE(brg.status, br.status, 0) <> 100
          )
          AND (
              cr.root_id IS NULL
              OR cr.root_id = br.id
              OR DATE(br.arrival_date) = cr.root_room_arrival
          )
          AND NOT EXISTS (
              SELECT 1
              FROM booking_room_guests prev_brg
              INNER JOIN booking_rooms prev_br ON prev_br.id = prev_brg.booking_room_id AND prev_br.deleted_at IS NULL
              WHERE prev_brg.guest_id = brg.guest_id
                AND prev_brg.id <> brg.id
                AND prev_br.id <> br.id
                AND NULLIF(NULLIF(TRIM(COALESCE(prev_br.move_room, '')), ''), '0') IS NULL
                AND COALESCE(prev_brg.status, prev_br.status, 0) = 100
                AND DATE(prev_br.arrival_date) < DATE(br.arrival_date)
                AND DATE(COALESCE(prev_brg.actual_checkout_date, prev_br.CheckoutDate, prev_br.departure_date)) = DATE(br.arrival_date)
          )
          AND (
              (DATE(COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date)) BETWEEN v_from AND v_to)
              OR (DATE(COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date)) BETWEEN v_cmp_from AND v_cmp_to)
          )

        UNION ALL

        SELECT
            DATE(COALESCE(brc.actual_arrival_date, br.actual_arrival_date, br.arrival_date)) AS stay_arr,
            COALESCE(NULLIF(TRIM(n.nationality_id), ''), NULLIF(TRIM(bc.nationality_code), ''), '---') AS nat_id,
            COALESCE(
                NULLIF(TRIM(n.nationality_code), ''),
                NULLIF(CONCAT_WS(' - ', NULLIF(TRIM(n.nationality_id), ''), NULLIF(TRIM(n.nationality_name_en), '')), ''),
                'Unindentified'
            ) AS nat_display,
            COALESCE(NULLIF(TRIM(bc.passport_number), ''), NULLIF(TRIM(bc.id_number), ''), '') AS doc_no
        FROM booking_room_children brc
        INNER JOIN booking_rooms br ON br.id = brc.booking_room_id AND br.deleted_at IS NULL
        INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL AND b.status NOT IN (3, 4)
        INNER JOIN booking_children bc ON bc.id = brc.booking_child_id
        LEFT JOIN chain_root cr ON cr.leaf_id = br.id
        LEFT JOIN registration_statuses rs ON (rs.id = b.registration_status_id OR rs.booking_status_id = b.registration_status_id)
        LEFT JOIN rooms r ON r.room_number = br.room_number
        LEFT JOIN nationalities n ON NULLIF(TRIM(bc.nationality_code), '') IS NOT NULL
          AND n.id = (
            SELECT n2.id FROM nationalities n2
            WHERE n2.nationality_id = bc.nationality_code OR n2.nationality_code = bc.nationality_code
            ORDER BY (n2.nationality_id = bc.nationality_code) DESC, n2.id
            LIMIT 1
        )
        WHERE COALESCE(rs.is_availability, 1) = 1
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
          AND COALESCE(br.status, 0) IN (1, 2, 100)
          AND COALESCE(brc.status, br.status, 0) IN (0, 1, 2, 100)
          AND (
              DATE(COALESCE(brc.actual_checkout_date, br.CheckoutDate, br.departure_date))
                  <> DATE(COALESCE(brc.actual_arrival_date, br.actual_arrival_date, br.arrival_date))
              OR COALESCE(brc.status, br.status, 0) <> 100
          )
          AND (
              cr.root_id IS NULL
              OR cr.root_id = br.id
              OR DATE(br.arrival_date) = cr.root_room_arrival
          )
          AND NOT EXISTS (
              SELECT 1
              FROM booking_room_children prev_brc
              INNER JOIN booking_rooms prev_br ON prev_br.id = prev_brc.booking_room_id AND prev_br.deleted_at IS NULL
              WHERE prev_brc.booking_child_id = brc.booking_child_id
                AND prev_brc.id <> brc.id
                AND prev_br.id <> br.id
                AND NULLIF(NULLIF(TRIM(COALESCE(prev_br.move_room, '')), ''), '0') IS NULL
                AND COALESCE(prev_brc.status, prev_br.status, 0) = 100
                AND DATE(prev_br.arrival_date) < DATE(br.arrival_date)
                AND DATE(COALESCE(prev_brc.actual_checkout_date, prev_br.CheckoutDate, prev_br.departure_date)) = DATE(br.arrival_date)
          )
          AND (
              (DATE(COALESCE(brc.actual_arrival_date, br.actual_arrival_date, br.arrival_date)) BETWEEN v_from AND v_to)
              OR (DATE(COALESCE(brc.actual_arrival_date, br.actual_arrival_date, br.arrival_date)) BETWEEN v_cmp_from AND v_cmp_to)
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
        END AS DiffPercent,
        NULLIF(GREATEST(NumGuestCurrent - NumGuestCompare, 0), 0) AS IncreaseCount,
        NULLIF(GREATEST(NumGuestCompare - NumGuestCurrent, 0), 0) AS DecreaseCount,
        '' AS Remarks
    FROM grouped
    ORDER BY STT;
END
SQL;
    }

    private function dk14ProcedureDown(): string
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

    WITH raw_dk14 AS (
        SELECT
            br.id AS Ma, g.id AS CustomerId, b.id AS BookingId,
            CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), b.id) AS BookingCode,
            TRIM(CONCAT_WS(' ', NULLIF(g.title, ''), g.full_name)) AS FullName,
            CASE
                WHEN REPLACE(LOWER(TRIM(COALESCE(g.title, ''))), '.', '') IN ('mr', 'boy', 'inf', 'kid') THEN 'M'
                WHEN REPLACE(LOWER(TRIM(COALESCE(g.title, ''))), '.', '') IN ('ms', 'mrs', 'miss', 'girl') THEN 'F'
                WHEN LOWER(TRIM(CAST(g.gender AS CHAR))) IN ('1', '0', 'm', 'male', 'nam') THEN 'M'
                WHEN LOWER(TRIM(CAST(g.gender AS CHAR))) IN ('2', 'f', 'female', 'nu', 'nữ') THEN 'F'
                ELSE 'O'
            END AS Gender,
            COALESCE(DATE_FORMAT(g.dob, '%d/%m/%Y'), '') AS Birthday,
            COALESCE(NULLIF(g.address, ''), CONCAT_WS(', ', NULLIF(g.ward, ''), NULLIF(g.district, ''), NULLIF(g.province, '')), '') AS Address,
            COALESCE(g.occupation, '') AS NgheNghiep,
            COALESCE(br.room_number, '') AS NumOfRoom,
            COALESCE(br.rate, 0) AS Rate,
            COALESCE(br.ActutalNumOfDays, 0) AS ActualNumOfDays,
            COALESCE(br.NumOfDays, 0) AS NumOfDays,
            COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date) AS ArrDateRaw,
            COALESCE(brg.actual_checkout_date, br.CheckoutDate, br.departure_date) AS DepDateRaw,
            COALESCE(TIME_FORMAT(COALESCE(brg.actual_arrival_time, br.arrival_time), '%H:%i'), '') AS ArrivalTime,
            COALESCE(TIME_FORMAT(COALESCE(brg.actual_checkout_time, br.CheckoutTime, br.departure_time), '%H:%i'), '') AS OpenTimeDi,
            UPPER(COALESCE(n.nationality_id, g.nationality_code, '')) AS NatUpper,
            COALESCE(NULLIF(g.passport_number, ''), NULLIF(g.id_number, ''), '') AS PassPort,
            CONCAT_WS(' - ', COALESCE(NULLIF(g.passport_number, ''), NULLIF(g.id_number, '')),
                CASE WHEN NULLIF(g.passport_number, '') IS NULL AND NULLIF(g.id_number, '') IS NOT NULL
                     THEN DATE_FORMAT(g.id_issue_date, '%d/%m/%Y') END) AS IdentityDocument,
            COALESCE(NULLIF(g.id_type, ''), IF(NULLIF(g.passport_number, '') IS NOT NULL, 'Hộ chiếu', 'CCCD')) AS KindOfPaper,
            COALESCE(NULLIF(TRIM(n.nationality_id), ''), NULLIF(TRIM(g.nationality_code), ''), '---') AS Nationality,
            COALESCE(NULLIF(TRIM(n.nationality_name), ''), NULLIF(TRIM(n.nationality_name_en), ''), 'Chưa xác định') AS FirstNameNationality,
            COALESCE(NULLIF(TRIM(n.nationality_code), ''), NULLIF(CONCAT_WS(' - ', NULLIF(TRIM(n.nationality_id), ''), NULLIF(TRIM(n.nationality_name_en), '')), ''), 'Unindentified') AS NationalityCode,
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
            IF(NULLIF(g.passport_number, '') IS NOT NULL, 'Passport', COALESCE(g.id_type, 'ID Card')) AS KindOfPaperId,
            CAST(CONCAT('A-', brg.id) AS CHAR(64)) AS sort_key
        FROM booking_room_guests brg
        INNER JOIN booking_rooms br ON br.id = brg.booking_room_id AND br.deleted_at IS NULL
        INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL AND b.status NOT IN (3, 4)
        INNER JOIN guests g ON g.id = brg.guest_id
        LEFT JOIN registration_statuses rs ON (rs.id = b.registration_status_id OR rs.booking_status_id = b.registration_status_id)
        LEFT JOIN rooms r ON r.room_number = br.room_number
        LEFT JOIN nationalities n ON NULLIF(TRIM(g.nationality_code), '') IS NOT NULL
          AND n.id = (SELECT n2.id FROM nationalities n2 WHERE n2.nationality_id = g.nationality_code OR n2.nationality_code = g.nationality_code ORDER BY (n2.nationality_id = g.nationality_code) DESC, n2.id LIMIT 1)
        LEFT JOIN hotel_settings hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings hs0)
        WHERE COALESCE(rs.is_availability, 1) = 1
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
          AND COALESCE(br.status, 0) IN (1, 2, 100)
          AND COALESCE(brg.status, br.status, 0) IN (0, 1, 2, 100)
          AND (DATE(COALESCE(brg.actual_checkout_date, br.CheckoutDate, br.departure_date)) <> DATE(COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date)) OR COALESCE(brg.status, br.status, 0) <> 100)
          AND DATE(COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date)) BETWEEN v_from AND v_to
          AND (COALESCE(p_room_number, '') = '' OR br.room_number = p_room_number)

        UNION ALL

        SELECT
            br.id AS Ma, bc.id AS CustomerId, b.id AS BookingId,
            CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), b.id) AS BookingCode,
            TRIM(CONCAT_WS(' ', NULLIF(bc.title, ''), bc.full_name)) AS FullName,
            CASE
                WHEN REPLACE(LOWER(TRIM(COALESCE(bc.title, ''))), '.', '') IN ('mr', 'boy', 'inf', 'kid') THEN 'M'
                WHEN REPLACE(LOWER(TRIM(COALESCE(bc.title, ''))), '.', '') IN ('ms', 'mrs', 'miss', 'girl') THEN 'F'
                WHEN LOWER(TRIM(CAST(bc.gender AS CHAR))) IN ('1', '0', 'm', 'male', 'nam') THEN 'M'
                WHEN LOWER(TRIM(CAST(bc.gender AS CHAR))) IN ('2', 'f', 'female', 'nu', 'nữ') THEN 'F'
                ELSE 'O'
            END AS Gender,
            COALESCE(DATE_FORMAT(bc.dob, '%d/%m/%Y'), '') AS Birthday,
            COALESCE(NULLIF(bc.address, ''), CONCAT_WS(', ', NULLIF(bc.ward, ''), NULLIF(bc.district, ''), NULLIF(bc.province, '')), '') AS Address,
            '' AS NgheNghiep,
            COALESCE(br.room_number, '') AS NumOfRoom,
            COALESCE(br.rate, 0) AS Rate,
            COALESCE(br.ActutalNumOfDays, 0) AS ActualNumOfDays,
            COALESCE(br.NumOfDays, 0) AS NumOfDays,
            COALESCE(brc.actual_arrival_date, br.actual_arrival_date, br.arrival_date) AS ArrDateRaw,
            COALESCE(brc.actual_checkout_date, br.CheckoutDate, br.departure_date) AS DepDateRaw,
            COALESCE(TIME_FORMAT(COALESCE(brc.actual_arrival_time, br.arrival_time), '%H:%i'), '') AS ArrivalTime,
            COALESCE(TIME_FORMAT(COALESCE(brc.actual_checkout_time, br.CheckoutTime, br.departure_time), '%H:%i'), '') AS OpenTimeDi,
            UPPER(COALESCE(n.nationality_id, bc.nationality_code, '')) AS NatUpper,
            COALESCE(NULLIF(bc.passport_number, ''), NULLIF(bc.id_number, ''), '') AS PassPort,
            CONCAT_WS(' - ', COALESCE(NULLIF(bc.passport_number, ''), NULLIF(bc.id_number, '')),
                CASE WHEN NULLIF(bc.passport_number, '') IS NULL AND NULLIF(bc.id_number, '') IS NOT NULL
                     THEN DATE_FORMAT(bc.id_issue_date, '%d/%m/%Y') END) AS IdentityDocument,
            COALESCE(NULLIF(bc.id_type, ''), IF(NULLIF(bc.passport_number, '') IS NOT NULL, 'Hộ chiếu', 'CCCD')) AS KindOfPaper,
            COALESCE(NULLIF(TRIM(n.nationality_id), ''), NULLIF(TRIM(bc.nationality_code), ''), '---') AS Nationality,
            COALESCE(NULLIF(TRIM(n.nationality_name), ''), NULLIF(TRIM(n.nationality_name_en), ''), 'Chưa xác định') AS FirstNameNationality,
            COALESCE(NULLIF(TRIM(n.nationality_code), ''), NULLIF(CONCAT_WS(' - ', NULLIF(TRIM(n.nationality_id), ''), NULLIF(TRIM(n.nationality_name_en), '')), ''), 'Unindentified') AS NationalityCode,
            COALESCE(bc.visa_no, '') AS Visa,
            COALESCE(NULLIF(bc.entry_purpose, ''), 'DL') AS PurposeId,
            IF(bc.entry_date IS NOT NULL, DATE_FORMAT(bc.entry_date, '%d/%m/%Y'), '') AS EntryDate,
            COALESCE(bc.border_gate, '') AS BorderGate,
            IF(bc.visa_expiry_date IS NOT NULL, DATE_FORMAT(bc.visa_expiry_date, '%d/%m/%Y'), '') AS ExitDate,
            COALESCE(bc.province, '') AS Tinh,
            COALESCE(br.status, 0) AS Status,
            COALESCE(r.orders, 999999) AS Orders,
            COALESCE(NULLIF(bc.entry_purpose, ''), 'Du lịch') AS lydoluutru,
            IF(bc.temp_residence_to IS NOT NULL, DATE_FORMAT(bc.temp_residence_to, '%d/%m/%Y'), '') AS TemporaryStayUntil,
            IF(NULLIF(bc.passport_number, '') IS NOT NULL, 'Passport', COALESCE(bc.id_type, 'ID Card')) AS KindOfPaperId,
            CAST(CONCAT('C-', brc.id) AS CHAR(64)) AS sort_key
        FROM booking_room_children brc
        INNER JOIN booking_rooms br ON br.id = brc.booking_room_id AND br.deleted_at IS NULL
        INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL AND b.status NOT IN (3, 4)
        INNER JOIN booking_children bc ON bc.id = brc.booking_child_id
        LEFT JOIN registration_statuses rs ON (rs.id = b.registration_status_id OR rs.booking_status_id = b.registration_status_id)
        LEFT JOIN rooms r ON r.room_number = br.room_number
        LEFT JOIN nationalities n ON NULLIF(TRIM(bc.nationality_code), '') IS NOT NULL
          AND n.id = (SELECT n2.id FROM nationalities n2 WHERE n2.nationality_id = bc.nationality_code OR n2.nationality_code = bc.nationality_code ORDER BY (n2.nationality_id = bc.nationality_code) DESC, n2.id LIMIT 1)
        LEFT JOIN hotel_settings hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings hs0)
        WHERE COALESCE(rs.is_availability, 1) = 1
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
          AND COALESCE(br.status, 0) IN (1, 2, 100)
          AND COALESCE(brc.status, br.status, 0) IN (0, 1, 2, 100)
          AND (DATE(COALESCE(brc.actual_checkout_date, br.CheckoutDate, br.departure_date)) <> DATE(COALESCE(brc.actual_arrival_date, br.actual_arrival_date, br.arrival_date)) OR COALESCE(brc.status, br.status, 0) <> 100)
          AND DATE(COALESCE(brc.actual_arrival_date, br.actual_arrival_date, br.arrival_date)) BETWEEN v_from AND v_to
          AND (COALESCE(p_room_number, '') = '' OR br.room_number = p_room_number)
    )
    SELECT
        ROW_NUMBER() OVER (ORDER BY Orders, NumOfRoom, ArrDateRaw, sort_key) AS STT,
        Ma, CustomerId, BookingId, BookingCode, FullName, Gender, Birthday,
        CASE WHEN Gender = 'M' THEN Birthday ELSE '' END AS MaleBirthday,
        CASE WHEN Gender = 'F' THEN Birthday ELSE '' END AS FemaleBirthday,
        CASE WHEN NatUpper IN ('VNM', 'VN') THEN 'C' ELSE 'D' END AS XDNS,
        Address, NgheNghiep, NumOfRoom, Rate, ActualNumOfDays, NumOfDays,
        DATE_FORMAT(ArrDateRaw, '%d/%m/%Y') AS ArrivalDate,
        DATE_FORMAT(DepDateRaw, '%d/%m/%Y') AS DepartureDate,
        ArrivalTime, OpenTimeDi,
        CONCAT_WS(' ', NULLIF(ArrivalTime, ''), DATE_FORMAT(ArrDateRaw, '%d/%m/%Y')) AS ArrivalStamp,
        CONCAT_WS(' ', NULLIF(OpenTimeDi, ''), DATE_FORMAT(DepDateRaw, '%d/%m/%Y')) AS DepartureStamp,
        IF(NatUpper IN ('VNM', 'VN'), '1', '0') AS VN,
        PassPort, IdentityDocument,
        '' AS NotificationContact, '' AS NotificationRecipient, '' AS RegistrationRemarks,
        KindOfPaper, Nationality, FirstNameNationality, NationalityCode, Visa, PurposeId,
        EntryDate, BorderGate, ExitDate, Tinh, Status, Orders, lydoluutru, TemporaryStayUntil, KindOfPaperId
    FROM raw_dk14
    WHERE (COALESCE(NULLIF(UPPER(p_status_mode), ''), 'ALL') = 'ALL' OR (UPPER(p_status_mode) = 'INHOUSE' AND Status = 1) OR (UPPER(p_status_mode) = 'CHECKEDOUT' AND Status = 2))
      AND (COALESCE(NULLIF(UPPER(p_nationality_scope), ''), 'ALL') = 'ALL' OR (UPPER(p_nationality_scope) = 'FOREIGN' AND NatUpper NOT IN ('VNM', 'VN')) OR (UPPER(p_nationality_scope) = 'VN' AND NatUpper IN ('VNM', 'VN')))
    ORDER BY STT;
END
SQL;
    }

    private function dk13ProcedureDown(): string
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

    WITH dk13_moved AS (
        SELECT cp.move_room AS source_room
        FROM booking_rooms cp
        INNER JOIN booking_rooms src ON src.id = cp.move_room
        WHERE cp.deleted_at IS NULL AND cp.move_room IS NOT NULL
        GROUP BY cp.move_room
        HAVING MAX(CASE WHEN DATE(cp.arrival_date) = DATE(src.arrival_date) THEN 1 ELSE 0 END) = 0
    ),
    base_guests AS (
        SELECT
            DATE(COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date)) AS stay_arr,
            COALESCE(NULLIF(TRIM(n.nationality_id), ''), NULLIF(TRIM(g.nationality_code), ''), '---') AS nat_id,
            COALESCE(NULLIF(TRIM(n.nationality_code), ''), NULLIF(CONCAT_WS(' - ', NULLIF(TRIM(n.nationality_id), ''), NULLIF(TRIM(n.nationality_name_en), '')), ''), 'Unindentified') AS nat_display,
            COALESCE(NULLIF(TRIM(g.passport_number), ''), NULLIF(TRIM(g.id_number), ''), '') AS doc_no
        FROM booking_room_guests brg
        INNER JOIN booking_rooms br ON br.id = brg.booking_room_id AND br.deleted_at IS NULL
        INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL AND b.status NOT IN (3, 4)
        INNER JOIN guests g ON g.id = brg.guest_id
        LEFT JOIN registration_statuses rs ON (rs.id = b.registration_status_id OR rs.booking_status_id = b.registration_status_id)
        LEFT JOIN rooms r ON r.room_number = br.room_number
        LEFT JOIN nationalities n ON NULLIF(TRIM(g.nationality_code), '') IS NOT NULL
          AND n.id = (SELECT n2.id FROM nationalities n2 WHERE n2.nationality_id = g.nationality_code OR n2.nationality_code = g.nationality_code ORDER BY (n2.nationality_id = g.nationality_code) DESC, n2.id LIMIT 1)
        WHERE COALESCE(rs.is_availability, 1) = 1
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
          AND COALESCE(br.status, 0) IN (1, 2, 100)
          AND COALESCE(brg.status, br.status, 0) IN (0, 1, 2, 100)
          AND NOT EXISTS (SELECT 1 FROM dk13_moved m WHERE m.source_room = br.id)
          AND (DATE(COALESCE(brg.actual_checkout_date, br.CheckoutDate, br.departure_date)) <> DATE(COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date)) OR COALESCE(brg.status, br.status, 0) <> 100)
          AND ((DATE(COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date)) BETWEEN v_from AND v_to) OR (DATE(COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date)) BETWEEN v_cmp_from AND v_cmp_to))

        UNION ALL

        SELECT
            DATE(COALESCE(brc.actual_arrival_date, br.actual_arrival_date, br.arrival_date)) AS stay_arr,
            COALESCE(NULLIF(TRIM(n.nationality_id), ''), NULLIF(TRIM(bc.nationality_code), ''), '---') AS nat_id,
            COALESCE(NULLIF(TRIM(n.nationality_code), ''), NULLIF(CONCAT_WS(' - ', NULLIF(TRIM(n.nationality_id), ''), NULLIF(TRIM(n.nationality_name_en), '')), ''), 'Unindentified') AS nat_display,
            COALESCE(NULLIF(TRIM(bc.passport_number), ''), NULLIF(TRIM(bc.id_number), ''), '') AS doc_no
        FROM booking_room_children brc
        INNER JOIN booking_rooms br ON br.id = brc.booking_room_id AND br.deleted_at IS NULL
        INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL AND b.status NOT IN (3, 4)
        INNER JOIN booking_children bc ON bc.id = brc.booking_child_id
        LEFT JOIN registration_statuses rs ON (rs.id = b.registration_status_id OR rs.booking_status_id = b.registration_status_id)
        LEFT JOIN rooms r ON r.room_number = br.room_number
        LEFT JOIN nationalities n ON NULLIF(TRIM(bc.nationality_code), '') IS NOT NULL
          AND n.id = (SELECT n2.id FROM nationalities n2 WHERE n2.nationality_id = bc.nationality_code OR n2.nationality_code = bc.nationality_code ORDER BY (n2.nationality_id = bc.nationality_code) DESC, n2.id LIMIT 1)
        WHERE COALESCE(rs.is_availability, 1) = 1
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
          AND COALESCE(br.status, 0) IN (1, 2, 100)
          AND COALESCE(brc.status, br.status, 0) IN (0, 1, 2, 100)
          AND NOT EXISTS (SELECT 1 FROM dk13_moved m WHERE m.source_room = br.id)
          AND (DATE(COALESCE(brc.actual_checkout_date, br.CheckoutDate, br.departure_date)) <> DATE(COALESCE(brc.actual_arrival_date, br.actual_arrival_date, br.arrival_date)) OR COALESCE(brc.status, br.status, 0) <> 100)
          AND ((DATE(COALESCE(brc.actual_arrival_date, br.actual_arrival_date, br.arrival_date)) BETWEEN v_from AND v_to) OR (DATE(COALESCE(brc.actual_arrival_date, br.actual_arrival_date, br.arrival_date)) BETWEEN v_cmp_from AND v_cmp_to))
    ),
    filtered AS (
        SELECT * FROM base_guests
        WHERE (v_nat_opt = 0 OR (v_nat_opt = 1 AND UPPER(nat_id) IN ('VNM', 'VN')) OR (v_nat_opt = 2 AND UPPER(nat_id) NOT IN ('VNM', 'VN')))
          AND (v_id_opt = 0 OR (v_id_opt = 1 AND doc_no <> '') OR (v_id_opt = 2 AND doc_no = ''))
    ),
    grouped AS (
        SELECT nat_display AS Nationality,
               SUM(CASE WHEN stay_arr BETWEEN v_from AND v_to THEN 1 ELSE 0 END) AS NumGuestCurrent,
               SUM(CASE WHEN stay_arr BETWEEN v_cmp_from AND v_cmp_to THEN 1 ELSE 0 END) AS NumGuestCompare
        FROM filtered GROUP BY nat_display HAVING NumGuestCurrent > 0 OR NumGuestCompare > 0
    )
    SELECT ROW_NUMBER() OVER (ORDER BY NumGuestCurrent DESC, NumGuestCompare DESC, Nationality ASC) AS STT,
           Nationality, NumGuestCurrent, NumGuestCompare,
           (NumGuestCurrent - NumGuestCompare) AS DiffCount,
           CASE WHEN NumGuestCompare = 0 THEN 0.00 ELSE ROUND((NumGuestCurrent - NumGuestCompare) * 100.0 / NumGuestCompare, 2) END AS DiffPercent,
           NULLIF(GREATEST(NumGuestCurrent - NumGuestCompare, 0), 0) AS IncreaseCount,
           NULLIF(GREATEST(NumGuestCompare - NumGuestCurrent, 0), 0) AS DecreaseCount,
           '' AS Remarks
    FROM grouped ORDER BY STT;
END
SQL;
    }
};
