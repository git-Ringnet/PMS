<?php

use Illuminate\Database\Connection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const REPORT = 'NATIONALITY_STATISTICS';
    private const SUMMARY = 'rpt_nationality_statistics';
    private const WITH_DETAILS = 'rpt_nationality_statistics_with_details';
    private const ADDED_FIELDS = [
        ['name' => 'RowKind', 'type' => 'string', 'nullable' => false],
        ['name' => 'GuestDetails', 'type' => 'string', 'nullable' => true],
    ];

    public function up(): void
    {
        $this->switchProcedure(false);
    }

    public function down(): void
    {
        $this->switchProcedure(true);
    }

    private function switchProcedure(bool $rollback): void
    {
        $db = DB::connection();
        if (! in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $report = $db->table('report_definitions')->where('code', self::REPORT)->first();
        if (! $report) {
            return;
        }

        $source = $db->table('report_data_sources')->where('id', $report->report_data_source_id)->first();
        [$from, $to] = $rollback ? [self::WITH_DETAILS, self::SUMMARY] : [self::SUMMARY, self::WITH_DETAILS];
        if (! $source || $source->object_name !== $from) {
            return;
        }

        $shared = $db->table('report_definitions')->where('report_data_source_id', $source->id)
            ->where('id', '<>', $report->id)->exists();
        if ($shared) {
            throw new RuntimeException('The nationality statistics data source is attached to another report.');
        }

        $fields = json_decode($source->field_schema ?? '[]', true, flags: JSON_THROW_ON_ERROR);
        foreach (self::ADDED_FIELDS as $field) {
            if ($rollback) {
                $fields = array_values(array_filter($fields, static fn ($item) => $item !== $field));
            } elseif (! in_array($field['name'], array_column($fields, 'name'), true)) {
                $fields[] = $field;
            }
        }
        if (! $rollback) {
            $db->unprepared('DROP PROCEDURE IF EXISTS `'.self::WITH_DETAILS.'`');
            $db->unprepared($this->procedureSql());
        }
        $db->transaction(function () use ($db, $from, $to, $source, $report, $fields, $rollback): void {
            $db->table('report_data_sources')->where('id', $source->id)->where('object_name', $from)->update([
                'object_name' => $to,
                'field_schema' => json_encode($fields, JSON_THROW_ON_ERROR),
                'updated_at' => now(),
            ]);
            if ($this->updateTemplate($db, (int) $report->id, $rollback)) {
                $this->updateProvinceDefault($db, (int) $report->id, $rollback);
            }
        });
        if ($rollback && ! $db->table('report_data_sources')->where('object_name', self::WITH_DETAILS)->exists()) {
            $db->unprepared('DROP PROCEDURE IF EXISTS `'.self::WITH_DETAILS.'`');
        }
    }

    private function updateTemplate(Connection $db, int $reportId, bool $rollback): bool
    {
        $template = $db->table('templates')->where('report', 'NATIONALITY_STATISTICS_REFERENCE')->lockForUpdate()->first();
        if (! $template || $template->content_json === null) {
            return false;
        }
        $links = $db->table('report_definition_template')->where('template_id', $template->id)->pluck('report_definition_id')->map(fn ($id) => (int) $id)->all();
        if ($links !== [$reportId]) {
            return false;
        }

        $reference = require database_path('report_templates/nationality_statistics_reference.php');
        preg_match('/<table class="nationality-table">.*?<\/table>/s', $reference->html(), $originalTable);
        $originalBlocks = $reference->blocks()['detail'];
        $newBlocks = $reference->guestTableBlocks();
        $originalHtml = $originalTable[0];
        $newHtml = $reference->guestTablesHtml();
        $blocks = json_decode($template->content_json, true, flags: JSON_THROW_ON_ERROR);
        [$oldDetail, $newDetail] = $rollback ? [$newBlocks, $originalBlocks] : [$originalBlocks, $newBlocks];
        [$oldTable, $newTable] = $rollback ? [$newHtml, $originalHtml] : [$originalHtml, $newHtml];
        if (($blocks['detail'] ?? null) !== $oldDetail || ! str_contains((string) $template->content_html, $oldTable)) {
            return false;
        }
        $blocks['detail'] = $newDetail;
        $style = "\n/* NATIONALITY_STATISTICS: guest tables */\n.nationality-table + .nationality-table { margin-top: 10px; }\n";
        $css = (string) $template->css;
        $db->table('templates')->where('id', $template->id)->update([
            'content_html' => str_replace($oldTable, $newTable, $template->content_html),
            'content_json' => json_encode($blocks, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'css' => $rollback ? str_replace($style, '', $css) : $css.$style,
            'updated_at' => now(),
        ]);

        return true;
    }

    private function updateProvinceDefault(Connection $db, int $reportId, bool $rollback): void
    {
        $report = $db->table('report_definitions')->where('id', $reportId)->lockForUpdate()->first();
        $fields = json_decode($report->parameter_ui_schema ?? '[]', true, flags: JSON_THROW_ON_ERROR);
        foreach ($fields as $index => $field) {
            if (($field['name'] ?? null) === 'p_is_detail_vn' && ($field['default'] ?? null) === $rollback) {
                $fields[$index]['default'] = ! $rollback;
                $db->table('report_definitions')->where('id', $reportId)->update([
                    'parameter_ui_schema' => json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    'updated_at' => now(),
                ]);
                break;
            }
        }
    }

    private function procedureSql(): string
    {
        return <<<'SQL'
CREATE PROCEDURE rpt_nationality_statistics_with_details(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_national VARCHAR(50),
    IN p_guest_type VARCHAR(50),
    IN p_view_mode VARCHAR(20),
    IN p_is_detail_vn TINYINT
)
READS SQL DATA
BEGIN
    DECLARE v_from DATE DEFAULT COALESCE(p_from_date, CURDATE());
    DECLARE v_to DATE DEFAULT COALESCE(p_to_date, v_from);
    DECLARE v_by_day TINYINT DEFAULT LOWER(COALESCE(NULLIF(p_view_mode, ''), 'luotguest')) = 'luotguest';

    WITH RECURSIVE dates AS (
        SELECT v_from AS dt WHERE v_by_day = 1 AND v_from <= v_to
        UNION ALL
        SELECT DATE_ADD(dt, INTERVAL 1 DAY) FROM dates WHERE dt < v_to
    ),
    stay_bounds AS (
        SELECT b.id AS booking_id, br.id AS rental_room_id, brg.guest_id, br.room_number AS room_number,
               CONCAT(COALESCE(hs.prefix_booking_id, ''), b.id) AS booking_code,
               COALESCE(rc.name, rc.code, '') AS room_type,
               DATE(COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date)) AS arrival_date,
               DATE(COALESCE(brg.actual_checkout_date, br.CheckoutDate, br.departure_date)) AS departure_date,
               COALESCE(br.is_day_use, 0) AS day_use, COALESCE(brg.is_primary, 0) AS main_guest,
               UPPER(COALESCE(NULLIF(TRIM(n.nationality_id), ''), NULLIF(TRIM(g.nationality_code), ''), '---')) AS nationality_code,
               COALESCE(NULLIF(TRIM(n.nationality_name_en), ''), NULLIF(TRIM(n.nationality_name), ''), 'Unidentified') AS nationality_name,
               NULLIF(TRIM(g.province), '') AS province,
               g.full_name, g.dob, g.passport_number, g.id_number, g.visa_no,
               CASE WHEN LOWER(CAST(g.gender AS CHAR)) IN ('0','m','male','nam') THEN 'M'
                    WHEN LOWER(CAST(g.gender AS CHAR)) IN ('1','f','female','nu','nữ') THEN 'F'
                    ELSE 'O' END AS gender
        FROM booking_rooms br
        JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL AND b.status NOT IN (3,4)
        JOIN booking_room_guests brg ON brg.booking_room_id = br.id AND brg.status IN (0,1,2)
        JOIN guests g ON g.id = brg.guest_id
        LEFT JOIN rooms r ON r.room_number = br.room_number
        LEFT JOIN room_classes rc ON rc.id = br.room_class_id
        LEFT JOIN hotel_settings hs ON hs.id = (SELECT MIN(id) FROM hotel_settings)
        LEFT JOIN nationalities n ON n.id = (
            SELECT n2.id FROM nationalities n2
            WHERE n2.nationality_id = g.nationality_code OR n2.nationality_code = g.nationality_code
            ORDER BY (n2.nationality_id = g.nationality_code) DESC, n2.id
            LIMIT 1
        )
        WHERE br.deleted_at IS NULL AND br.status IN (0,1,2)
          AND COALESCE(r.is_internal, 0) = 0 AND COALESCE(br.room_number, '') NOT LIKE '0%'
          AND (COALESCE(p_national, '') = '' OR g.nationality_code = p_national OR n.nationality_id = p_national)
          AND (COALESCE(p_guest_type, '') = ''
            OR LOWER(TRIM(g.guest_type)) = LOWER(TRIM(p_guest_type))
            OR EXISTS (
                SELECT 1 FROM guest_types gt
                WHERE (CAST(gt.id AS CHAR) = p_guest_type OR gt.code = p_guest_type OR gt.name = p_guest_type)
                  AND LOWER(TRIM(g.guest_type)) IN (CAST(gt.id AS CHAR), LOWER(gt.code), LOWER(gt.name))
            ))
    ),
    detail AS (
        SELECT s.*, COALESCE(d.dt, s.arrival_date) AS report_date,
               DATEDIFF(s.departure_date, s.arrival_date) AS guest_nights
        FROM stay_bounds s
        LEFT JOIN dates d ON v_by_day = 1 AND d.dt >= s.arrival_date
            AND (d.dt < s.departure_date OR (s.day_use = 1 AND d.dt = s.arrival_date AND s.arrival_date = s.departure_date))
        WHERE v_from <= v_to AND s.arrival_date <= v_to
          AND ((s.departure_date > s.arrival_date AND s.departure_date > v_from)
               OR (s.day_use = 1 AND s.departure_date = s.arrival_date AND s.departure_date >= v_from))
          AND (v_by_day = 0 OR d.dt IS NOT NULL)
    ),
    group_details AS (
        SELECT 'COUNTRY' AS kind, nationality_code, nationality_name AS label, guest_nights, gender, rental_room_id, main_guest
        FROM detail
        UNION ALL
        SELECT 'PROVINCE', nationality_code, CONCAT_WS(' - ', nationality_name, province), guest_nights, gender, rental_room_id, main_guest
        FROM detail
        WHERE nationality_code IN ('VNM', 'VN')
    ),
    summary AS (
        SELECT kind, MIN(nationality_code) AS NationalityCode, label AS FirstNameNationality,
               COUNT(*) AS Quantity, SUM(guest_nights) AS GuestNight,
               SUM(gender = 'M') AS Male, SUM(gender = 'F') AS Female, SUM(gender = 'O') AS Other,
               COUNT(DISTINCT CASE WHEN main_guest = 1 THEN rental_room_id END) AS Room
        FROM group_details
        GROUP BY kind, label
    ),
    report_rows AS (
        SELECT ROW_NUMBER() OVER (PARTITION BY kind ORDER BY FirstNameNationality) AS STT,
               NationalityCode, FirstNameNationality, Quantity, GuestNight, Male, Female, Other, Room,
               COALESCE(ROUND(GuestNight * 100.0 / NULLIF(SUM(GuestNight) OVER (PARTITION BY kind), 0), 2), 0) AS PerGuestNight,
               kind AS RowKind, NULL AS GuestDetails
        FROM summary
        UNION ALL
        SELECT ROW_NUMBER() OVER (ORDER BY booking_id, rental_room_id, guest_id, report_date),
               nationality_code, nationality_name, 1, guest_nights, 0, 0, 0, 0, 0, 'GUEST',
               JSON_OBJECT(
                   'BookingCode', booking_code, 'RoomNumber', COALESCE(room_number, ''), 'RoomType', room_type,
                   'ArrivalDate', DATE_FORMAT(arrival_date, '%d/%m/%Y'), 'DepartureDate', DATE_FORMAT(departure_date, '%d/%m/%Y'),
                   'GuestName', full_name, 'Birthday', COALESCE(DATE_FORMAT(dob, '%d/%m/%Y'), ''),
                   'Gender', CASE gender WHEN 'M' THEN 'Nam' WHEN 'F' THEN 'Nữ' ELSE 'Khác' END,
                   'Passport', COALESCE(passport_number, ''), 'IdentityNumber', COALESCE(id_number, ''), 'Visa', COALESCE(visa_no, '')
               )
        FROM detail
    )
    SELECT * FROM report_rows ORDER BY FIELD(RowKind, 'COUNTRY', 'PROVINCE', 'GUEST'), STT;
END
SQL;
    }
};
