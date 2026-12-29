<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * P3 (2026-12-28): Bổ sung 2 báo cáo còn thiếu hoàn toàn:
 * - BC178 (INHOUSE_ROOMS_BY_RATE): Danh sách phòng ở theo giá phòng (lọc rate <= p_max_rate), gắn menu Lễ tân ('frontdesk').
 * - BC30/BC75 (ROOM_USAGE_SITUATION): Báo cáo tình hình sử dụng phòng (tái dựng theo đặc tả Excel vì SQL gốc Sp_029 không có trong repo/clone),
 *   gắn menu Lễ tân ('frontdesk') và Buồng phòng ('housekeeping').
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            $this->createProcedures();
        }

        if (Schema::hasTable('report_data_sources')
            && Schema::hasTable('report_definitions')
            && Schema::hasTable('templates')
            && Schema::hasTable('report_definition_template')) {
            $this->seedInhouseRoomsByRate();
            $this->seedRoomUsageSituation();
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('report_definitions')) {
            foreach (['INHOUSE_ROOMS_BY_RATE', 'ROOM_USAGE_SITUATION'] as $code) {
                $report = DB::table('report_definitions')->where('code', $code)->first(['id']);
                if ($report) {
                    if (Schema::hasTable('report_definition_template')) {
                        DB::table('report_definition_template')->where('report_definition_id', $report->id)->delete();
                    }
                    DB::table('report_definitions')->where('id', $report->id)->delete();
                }
            }
        }

        if (Schema::hasTable('templates')) {
            DB::table('templates')->whereIn('report', [
                'INHOUSE_ROOMS_BY_RATE_REFERENCE',
                'ROOM_USAGE_SITUATION_REFERENCE',
            ])->delete();
        }

        if (Schema::hasTable('report_data_sources')) {
            DB::table('report_data_sources')->whereIn('code', [
                'INHOUSE_ROOMS_BY_RATE',
                'ROOM_USAGE_SITUATION',
            ])->delete();
        }

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::unprepared('DROP PROCEDURE IF EXISTS `rpt_inhouse_rooms_by_rate`');
            DB::unprepared('DROP PROCEDURE IF EXISTS `rpt_room_usage_situation`');
        }
    }

    private function createProcedures(): void
    {
        DB::unprepared('DROP PROCEDURE IF EXISTS `rpt_inhouse_rooms_by_rate`');
        DB::unprepared(<<<'SQL'
CREATE PROCEDURE `rpt_inhouse_rooms_by_rate`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_max_rate DECIMAL(15, 2),
    IN p_room_type VARCHAR(255)
)
    READS SQL DATA
BEGIN
    DECLARE v_from DATE DEFAULT COALESCE(p_from_date, CURRENT_DATE());
    DECLARE v_to DATE DEFAULT COALESCE(p_to_date, v_from);
    DECLARE v_max_rate DECIMAL(15, 2) DEFAULT p_max_rate;
    DECLARE v_room_type VARCHAR(255) DEFAULT TRIM(COALESCE(p_room_type, ''));

    SELECT
        ROW_NUMBER() OVER (ORDER BY br.room_number ASC, br.arrival_date ASC, br.id ASC) AS STT,
        CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), b.id) AS BookingCode,
        COALESCE(br.room_number, '') AS RoomNumber,
        COALESCE(rc.code, rc.name, '') AS RoomType,
        COALESCE(
            (SELECT g.full_name
             FROM booking_room_guests brg
             INNER JOIN guests g ON g.id = brg.guest_id
             WHERE brg.booking_room_id = br.id
               AND COALESCE(brg.status, 1) IN (0, 1, 2)
             ORDER BY COALESCE(brg.is_primary, 0) DESC, brg.id ASC
             LIMIT 1),
            b.booking_name,
            ''
        ) AS GuestName,
        COALESCE(c.name, '') AS CompanyName,
        DATE_FORMAT(DATE(COALESCE(br.actual_arrival_date, br.arrival_date)), '%d/%m/%Y') AS ArrivalDate,
        DATE_FORMAT(DATE(COALESCE(br.CheckoutDate, br.departure_date)), '%d/%m/%Y') AS DepartureDate,
        GREATEST(0, COALESCE(br.ActutalNumOfDays, DATEDIFF(DATE(COALESCE(br.CheckoutDate, br.departure_date)), DATE(COALESCE(br.actual_arrival_date, br.arrival_date))), 0)) AS RoomNight,
        COALESCE(br.adults, 0) AS Adults,
        COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0) AS Children,
        COALESCE(br.rate_code, '') AS RateCode,
        ROUND(COALESCE(br.rate, 0), 2) AS Rate
    FROM booking_rooms br
    INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL AND b.status NOT IN (3, 4)
    LEFT JOIN companies c ON c.id = b.company_id
    LEFT JOIN rooms r ON r.room_number = br.room_number
    LEFT JOIN room_classes rc ON rc.id = br.room_class_id
    LEFT JOIN registration_statuses rs ON (rs.booking_status_id = b.registration_status_id OR rs.id = b.registration_status_id)
    LEFT JOIN hotel_settings hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings hs0)
    WHERE br.deleted_at IS NULL
      AND br.status IN (0, 1, 2)
      AND COALESCE(rs.is_availability, 1) = 1
      AND COALESCE(r.is_internal, 0) = 0
      AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
      AND DATE(COALESCE(br.actual_arrival_date, br.arrival_date)) <= v_to
      AND (
          DATE(COALESCE(br.CheckoutDate, br.departure_date)) > v_from
          OR (COALESCE(br.is_day_use, 0) = 1 AND DATE(COALESCE(br.actual_arrival_date, br.arrival_date)) = DATE(COALESCE(br.CheckoutDate, br.departure_date)) AND DATE(COALESCE(br.actual_arrival_date, br.arrival_date)) BETWEEN v_from AND v_to)
      )
      AND (v_max_rate IS NULL OR v_max_rate <= 0 OR COALESCE(br.rate, 0) <= v_max_rate)
      AND (v_room_type = '' OR FIND_IN_SET(CAST(br.room_class_id AS CHAR), REPLACE(v_room_type, ' ', '')) > 0 OR FIND_IN_SET(COALESCE(rc.code, ''), REPLACE(v_room_type, ' ', '')) > 0)
    ORDER BY STT;
END
SQL);

        DB::unprepared('DROP PROCEDURE IF EXISTS `rpt_room_usage_situation`');
        DB::unprepared(<<<'SQL'
CREATE PROCEDURE `rpt_room_usage_situation`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_room_type VARCHAR(255)
)
    READS SQL DATA
BEGIN
    DECLARE v_from DATE DEFAULT COALESCE(p_from_date, CURRENT_DATE());
    DECLARE v_to DATE DEFAULT COALESCE(p_to_date, v_from);
    DECLARE v_room_type VARCHAR(255) DEFAULT TRIM(COALESCE(p_room_type, ''));
    DECLARE v_total_rooms INT DEFAULT 0;

    SELECT COUNT(*) INTO v_total_rooms
    FROM rooms r
    LEFT JOIN room_classes rc ON rc.id = r.room_class_id
    WHERE COALESCE(r.is_internal, 0) = 0
      AND r.room_number NOT LIKE '0%'
      AND COALESCE(rc.legacy_is_day_use, 1) = 1
      AND (v_room_type = '' OR FIND_IN_SET(CAST(r.room_class_id AS CHAR), REPLACE(v_room_type, ' ', '')) > 0 OR FIND_IN_SET(COALESCE(rc.code, ''), REPLACE(v_room_type, ' ', '')) > 0);

    WITH RECURSIVE dates AS (
        SELECT v_from AS dt
        UNION ALL
        SELECT DATE_ADD(dt, INTERVAL 1 DAY) FROM dates WHERE dt < v_to AND DATEDIFF(dt, v_from) < 366
    ),
    base AS (
    SELECT
        d.dt,
        DATE_FORMAT(d.dt, '%d/%m/%Y') AS ReportDate,
        v_total_rooms AS TotalRooms,
        COALESCE((
            SELECT COUNT(DISTINCT rl.room_number)
            FROM room_locks rl
            INNER JOIN rooms r0 ON r0.room_number = rl.room_number
            LEFT JOIN room_classes rc0 ON rc0.id = r0.room_class_id
            WHERE COALESCE(r0.is_internal, 0) = 0
              AND r0.room_number NOT LIKE '0%'
              AND UPPER(COALESCE(rl.lock_type, '')) = 'OOO'
              AND DATE(rl.start_date) <= d.dt
              AND DATE(COALESCE(rl.end_date, rl.start_date)) >= d.dt
              AND (rl.unlocked_at IS NULL OR DATE(rl.unlocked_at) > d.dt OR DATE(rl.unlocked_at) < DATE(rl.start_date))
              AND (v_room_type = '' OR FIND_IN_SET(CAST(r0.room_class_id AS CHAR), REPLACE(v_room_type, ' ', '')) > 0 OR FIND_IN_SET(COALESCE(rc0.code, ''), REPLACE(v_room_type, ' ', '')) > 0)
        ), 0) AS OooRooms,
        COALESCE((
            SELECT COUNT(DISTINCT rl.room_number)
            FROM room_locks rl
            INNER JOIN rooms r0 ON r0.room_number = rl.room_number
            LEFT JOIN room_classes rc0 ON rc0.id = r0.room_class_id
            WHERE COALESCE(r0.is_internal, 0) = 0
              AND r0.room_number NOT LIKE '0%'
              AND UPPER(COALESCE(rl.lock_type, '')) = 'OOS'
              AND DATE(rl.start_date) <= d.dt
              AND DATE(COALESCE(rl.end_date, rl.start_date)) >= d.dt
              AND (rl.unlocked_at IS NULL OR DATE(rl.unlocked_at) > d.dt OR DATE(rl.unlocked_at) < DATE(rl.start_date))
              AND (v_room_type = '' OR FIND_IN_SET(CAST(r0.room_class_id AS CHAR), REPLACE(v_room_type, ' ', '')) > 0 OR FIND_IN_SET(COALESCE(rc0.code, ''), REPLACE(v_room_type, ' ', '')) > 0)
        ), 0) AS OosRooms,
        GREATEST(0, v_total_rooms - COALESCE((
            SELECT COUNT(DISTINCT rl.room_number)
            FROM room_locks rl
            INNER JOIN rooms r0 ON r0.room_number = rl.room_number
            LEFT JOIN room_classes rc0 ON rc0.id = r0.room_class_id
            WHERE COALESCE(r0.is_internal, 0) = 0
              AND r0.room_number NOT LIKE '0%'
              AND UPPER(COALESCE(rl.lock_type, '')) = 'OOO'
              AND DATE(rl.start_date) <= d.dt
              AND DATE(COALESCE(rl.end_date, rl.start_date)) >= d.dt
              AND (rl.unlocked_at IS NULL OR DATE(rl.unlocked_at) > d.dt OR DATE(rl.unlocked_at) < DATE(rl.start_date))
              AND (v_room_type = '' OR FIND_IN_SET(CAST(r0.room_class_id AS CHAR), REPLACE(v_room_type, ' ', '')) > 0 OR FIND_IN_SET(COALESCE(rc0.code, ''), REPLACE(v_room_type, ' ', '')) > 0)
        ), 0)) AS AvailableRooms,
        COALESCE((
            SELECT COUNT(*)
            FROM booking_rooms br
            INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL AND b.status NOT IN (3, 4)
            LEFT JOIN rooms r0 ON r0.room_number = br.room_number
            LEFT JOIN room_classes rc0 ON rc0.id = br.room_class_id
            LEFT JOIN registration_statuses rs ON (rs.booking_status_id = b.registration_status_id OR rs.id = b.registration_status_id)
            WHERE br.deleted_at IS NULL AND br.status IN (0, 1, 2)
              AND COALESCE(rs.is_availability, 1) = 1
              AND COALESCE(r0.is_internal, 0) = 0
              AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
              AND br.move_room IS NULL
              AND DATE(br.arrival_date) = d.dt
              AND (v_room_type = '' OR FIND_IN_SET(CAST(br.room_class_id AS CHAR), REPLACE(v_room_type, ' ', '')) > 0 OR FIND_IN_SET(COALESCE(rc0.code, ''), REPLACE(v_room_type, ' ', '')) > 0)
        ), 0) AS PlanArrRooms,
        COALESCE((
            SELECT COUNT(*)
            FROM booking_rooms br
            INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL AND b.status NOT IN (3, 4)
            LEFT JOIN rooms r0 ON r0.room_number = br.room_number
            LEFT JOIN room_classes rc0 ON rc0.id = br.room_class_id
            WHERE br.deleted_at IS NULL AND br.status IN (1, 2)
              AND COALESCE(r0.is_internal, 0) = 0
              AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
              AND br.move_room IS NULL
              AND DATE(COALESCE(br.actual_arrival_date, br.arrival_date)) = d.dt
              AND (v_room_type = '' OR FIND_IN_SET(CAST(br.room_class_id AS CHAR), REPLACE(v_room_type, ' ', '')) > 0 OR FIND_IN_SET(COALESCE(rc0.code, ''), REPLACE(v_room_type, ' ', '')) > 0)
        ), 0) AS ActArrRooms,
        COALESCE((
            SELECT COUNT(*)
            FROM booking_rooms br
            INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL AND b.status NOT IN (3, 4)
            LEFT JOIN rooms r0 ON r0.room_number = br.room_number
            LEFT JOIN room_classes rc0 ON rc0.id = br.room_class_id
            LEFT JOIN registration_statuses rs ON (rs.booking_status_id = b.registration_status_id OR rs.id = b.registration_status_id)
            WHERE br.deleted_at IS NULL AND br.status IN (0, 1, 2)
              AND COALESCE(rs.is_availability, 1) = 1
              AND COALESCE(r0.is_internal, 0) = 0
              AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
              AND DATE(br.departure_date) = d.dt
              AND (v_room_type = '' OR FIND_IN_SET(CAST(br.room_class_id AS CHAR), REPLACE(v_room_type, ' ', '')) > 0 OR FIND_IN_SET(COALESCE(rc0.code, ''), REPLACE(v_room_type, ' ', '')) > 0)
        ), 0) AS PlanDepRooms,
        COALESCE((
            SELECT COUNT(*)
            FROM booking_rooms br
            INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL AND b.status NOT IN (3, 4)
            LEFT JOIN rooms r0 ON r0.room_number = br.room_number
            LEFT JOIN room_classes rc0 ON rc0.id = br.room_class_id
            WHERE br.deleted_at IS NULL AND br.status = 2
              AND COALESCE(r0.is_internal, 0) = 0
              AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
              AND DATE(COALESCE(br.CheckoutDate, br.departure_date)) = d.dt
              AND (v_room_type = '' OR FIND_IN_SET(CAST(br.room_class_id AS CHAR), REPLACE(v_room_type, ' ', '')) > 0 OR FIND_IN_SET(COALESCE(rc0.code, ''), REPLACE(v_room_type, ' ', '')) > 0)
        ), 0) AS ActDepRooms,
        COALESCE((
            SELECT COUNT(*)
            FROM booking_rooms br
            INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL AND b.status NOT IN (3, 4)
            LEFT JOIN rooms r0 ON r0.room_number = br.room_number
            LEFT JOIN room_classes rc0 ON rc0.id = br.room_class_id
            LEFT JOIN registration_statuses rs ON (rs.booking_status_id = b.registration_status_id OR rs.id = b.registration_status_id)
            WHERE br.deleted_at IS NULL AND br.status IN (0, 1, 2)
              AND COALESCE(rs.is_availability, 1) = 1
              AND COALESCE(r0.is_internal, 0) = 0
              AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
              AND DATE(COALESCE(br.actual_arrival_date, br.arrival_date)) <= d.dt
              AND DATE(COALESCE(br.CheckoutDate, br.departure_date)) > d.dt
              AND (v_room_type = '' OR FIND_IN_SET(CAST(br.room_class_id AS CHAR), REPLACE(v_room_type, ' ', '')) > 0 OR FIND_IN_SET(COALESCE(rc0.code, ''), REPLACE(v_room_type, ' ', '')) > 0)
        ), 0) AS OccRooms,
        COALESCE((
            SELECT COUNT(*)
            FROM booking_rooms br
            INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL AND b.status NOT IN (3, 4)
            LEFT JOIN rooms r0 ON r0.room_number = br.room_number
            LEFT JOIN room_classes rc0 ON rc0.id = br.room_class_id
            LEFT JOIN registration_statuses rs ON (rs.booking_status_id = b.registration_status_id OR rs.id = b.registration_status_id)
            WHERE br.deleted_at IS NULL AND br.status IN (0, 1, 2)
              AND COALESCE(rs.is_availability, 1) = 1
              AND COALESCE(r0.is_internal, 0) = 0
              AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
              AND COALESCE(br.is_day_use, 0) = 1
              AND DATE(COALESCE(br.actual_arrival_date, br.arrival_date)) = d.dt
              AND DATE(COALESCE(br.CheckoutDate, br.departure_date)) = d.dt
              AND (v_room_type = '' OR FIND_IN_SET(CAST(br.room_class_id AS CHAR), REPLACE(v_room_type, ' ', '')) > 0 OR FIND_IN_SET(COALESCE(rc0.code, ''), REPLACE(v_room_type, ' ', '')) > 0)
        ), 0) AS DayUseRooms,
        COALESCE((
            SELECT COUNT(*)
            FROM booking_rooms br
            INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL AND b.status NOT IN (3, 4)
            LEFT JOIN rooms r0 ON r0.room_number = br.room_number
            LEFT JOIN room_classes rc0 ON rc0.id = br.room_class_id
            LEFT JOIN registration_statuses rs ON (rs.booking_status_id = b.registration_status_id OR rs.id = b.registration_status_id)
            WHERE br.deleted_at IS NULL AND br.status IN (0, 1, 2)
              AND COALESCE(rs.is_availability, 1) = 1
              AND COALESCE(r0.is_internal, 0) = 0
              AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
              AND UPPER(TRIM(COALESCE(br.rate_code, ''))) LIKE 'HU%'
              AND DATE(COALESCE(br.actual_arrival_date, br.arrival_date)) <= d.dt
              AND DATE(COALESCE(br.CheckoutDate, br.departure_date)) > d.dt
              AND (v_room_type = '' OR FIND_IN_SET(CAST(br.room_class_id AS CHAR), REPLACE(v_room_type, ' ', '')) > 0 OR FIND_IN_SET(COALESCE(rc0.code, ''), REPLACE(v_room_type, ' ', '')) > 0)
        ), 0) AS HouseUseRooms,
        COALESCE((
            SELECT COUNT(*)
            FROM booking_rooms br
            INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL AND b.status NOT IN (3, 4)
            LEFT JOIN rooms r0 ON r0.room_number = br.room_number
            LEFT JOIN room_classes rc0 ON rc0.id = br.room_class_id
            LEFT JOIN registration_statuses rs ON (rs.booking_status_id = b.registration_status_id OR rs.id = b.registration_status_id)
            WHERE br.deleted_at IS NULL AND br.status IN (0, 1, 2)
              AND COALESCE(rs.is_availability, 1) = 1
              AND COALESCE(r0.is_internal, 0) = 0
              AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
              AND (UPPER(TRIM(COALESCE(br.rate_code, ''))) LIKE 'FOC%' OR COALESCE(br.rate, 0) = 0)
              AND UPPER(TRIM(COALESCE(br.rate_code, ''))) NOT LIKE 'HU%'
              AND DATE(COALESCE(br.actual_arrival_date, br.arrival_date)) <= d.dt
              AND DATE(COALESCE(br.CheckoutDate, br.departure_date)) > d.dt
              AND (v_room_type = '' OR FIND_IN_SET(CAST(br.room_class_id AS CHAR), REPLACE(v_room_type, ' ', '')) > 0 OR FIND_IN_SET(COALESCE(rc0.code, ''), REPLACE(v_room_type, ' ', '')) > 0)
        ), 0) AS FocRooms,
        COALESCE((
            SELECT SUM(COALESCE(br.adults, 0) + COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0))
            FROM booking_rooms br
            INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL AND b.status NOT IN (3, 4)
            LEFT JOIN rooms r0 ON r0.room_number = br.room_number
            LEFT JOIN room_classes rc0 ON rc0.id = br.room_class_id
            LEFT JOIN registration_statuses rs ON (rs.booking_status_id = b.registration_status_id OR rs.id = b.registration_status_id)
            WHERE br.deleted_at IS NULL AND br.status IN (0, 1, 2)
              AND COALESCE(rs.is_availability, 1) = 1
              AND COALESCE(r0.is_internal, 0) = 0
              AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
              AND DATE(COALESCE(br.actual_arrival_date, br.arrival_date)) <= d.dt
              AND DATE(COALESCE(br.CheckoutDate, br.departure_date)) > d.dt
              AND (v_room_type = '' OR FIND_IN_SET(CAST(br.room_class_id AS CHAR), REPLACE(v_room_type, ' ', '')) > 0 OR FIND_IN_SET(COALESCE(rc0.code, ''), REPLACE(v_room_type, ' ', '')) > 0)
        ), 0) AS OccGuests
    FROM dates d
    )
    SELECT
        ReportDate,
        TotalRooms,
        OooRooms,
        OosRooms,
        AvailableRooms,
        PlanArrRooms,
        ActArrRooms,
        PlanDepRooms,
        ActDepRooms,
        OccRooms,
        DayUseRooms,
        HouseUseRooms,
        FocRooms,
        OccGuests,
        GREATEST(0, AvailableRooms - OccRooms) AS VacantRooms,
        COALESCE(ROUND(OccRooms * 100.0 / NULLIF(AvailableRooms, 0), 2), 0.00) AS OccupancyRate
    FROM base
    ORDER BY dt ASC;
END
SQL);
    }

    private function seedInhouseRoomsByRate(): void
    {
        $provider = require database_path('report_templates/inhouse_rooms_by_rate_reference.php');
        $def = $provider->definition();

        $sourceId = $this->upsertDataSource('INHOUSE_ROOMS_BY_RATE', [
            'name' => 'Danh sách phòng ở theo giá phòng (BC178)',
            'description' => 'Lọc danh sách phòng ở theo khoảng ngày và giá phòng nhỏ hơn hoặc bằng giá nhập.',
            'schema_name' => DB::connection()->getDatabaseName() ?: null,
            'object_name' => 'rpt_inhouse_rooms_by_rate',
            'parameter_schema' => json_encode([
                ['name' => 'p_from_date', 'mode' => 'IN', 'data_type' => 'date', 'required' => true],
                ['name' => 'p_to_date', 'mode' => 'IN', 'data_type' => 'date', 'required' => true],
                ['name' => 'p_max_rate', 'mode' => 'IN', 'data_type' => 'decimal', 'required' => false],
                ['name' => 'p_room_type', 'mode' => 'IN', 'data_type' => 'varchar', 'required' => false],
            ], JSON_UNESCAPED_UNICODE),
            'field_schema' => json_encode([
                ['name' => 'STT', 'type' => 'integer', 'nullable' => false],
                ['name' => 'BookingCode', 'type' => 'string', 'nullable' => true],
                ['name' => 'RoomNumber', 'type' => 'string', 'nullable' => true],
                ['name' => 'RoomType', 'type' => 'string', 'nullable' => true],
                ['name' => 'GuestName', 'type' => 'string', 'nullable' => true],
                ['name' => 'CompanyName', 'type' => 'string', 'nullable' => true],
                ['name' => 'ArrivalDate', 'type' => 'string', 'nullable' => true],
                ['name' => 'DepartureDate', 'type' => 'string', 'nullable' => true],
                ['name' => 'RoomNight', 'type' => 'integer', 'nullable' => true],
                ['name' => 'Adults', 'type' => 'integer', 'nullable' => true],
                ['name' => 'Children', 'type' => 'integer', 'nullable' => true],
                ['name' => 'RateCode', 'type' => 'string', 'nullable' => true],
                ['name' => 'Rate', 'type' => 'number', 'nullable' => true],
            ], JSON_UNESCAPED_UNICODE),
            'sample_parameters' => json_encode([
                'p_from_date' => now()->toDateString(),
                'p_to_date' => now()->toDateString(),
                'p_max_rate' => null,
                'p_room_type' => '',
            ], JSON_UNESCAPED_UNICODE),
            'max_rows' => 2000,
            'is_active' => true,
        ]);

        $templateId = $this->upsertTemplate($def);

        $this->upsertReportDefinition('INHOUSE_ROOMS_BY_RATE', [
            'name' => 'Danh sách phòng ở theo giá phòng',
            'description' => 'BC178: Lọc danh sách phòng đang ở theo giá phòng nhỏ hơn hoặc bằng giá nhập.',
            'group' => 'Báo cáo phòng',
            'report_data_source_id' => $sourceId,
            'parameter_ui_schema' => json_encode([
                ['name' => 'p_from_date', 'label' => 'Từ ngày', 'control' => 'date-range', 'range_end_parameter' => 'p_to_date', 'default' => '$today', 'required' => true],
                ['name' => 'p_to_date', 'label' => 'Đến ngày', 'control' => 'hidden', 'default' => '$today', 'required' => true],
                ['name' => 'p_max_rate', 'label' => 'Giá phòng tối đa (≤)', 'control' => 'number', 'default' => '', 'required' => false],
                ['name' => 'p_room_type', 'label' => 'Loại phòng', 'control' => 'multi-select', 'options_source' => 'room-classes', 'default' => '', 'required' => false],
            ], JSON_UNESCAPED_UNICODE),
            'menu_locations' => json_encode(['frontdesk'], JSON_UNESCAPED_UNICODE),
            'menu_group_order' => 10,
            'menu_item_order' => 95,
            'show_in_menu' => true,
            'is_active' => true,
        ], $templateId);
    }

    private function seedRoomUsageSituation(): void
    {
        $provider = require database_path('report_templates/room_usage_situation_reference.php');
        $def = $provider->definition();

        $sourceId = $this->upsertDataSource('ROOM_USAGE_SITUATION', [
            'name' => 'Báo cáo tình hình sử dụng phòng (Sp_029)',
            'description' => 'Thống kê kế hoạch và thực tế phòng đến, đi, đêm ở, phòng khóa OOO/OOS và công suất.',
            'schema_name' => DB::connection()->getDatabaseName() ?: null,
            'object_name' => 'rpt_room_usage_situation',
            'parameter_schema' => json_encode([
                ['name' => 'p_from_date', 'mode' => 'IN', 'data_type' => 'date', 'required' => true],
                ['name' => 'p_to_date', 'mode' => 'IN', 'data_type' => 'date', 'required' => true],
                ['name' => 'p_room_type', 'mode' => 'IN', 'data_type' => 'varchar', 'required' => false],
            ], JSON_UNESCAPED_UNICODE),
            'field_schema' => json_encode([
                ['name' => 'ReportDate', 'type' => 'string', 'nullable' => false],
                ['name' => 'TotalRooms', 'type' => 'integer', 'nullable' => true],
                ['name' => 'OooRooms', 'type' => 'integer', 'nullable' => true],
                ['name' => 'OosRooms', 'type' => 'integer', 'nullable' => true],
                ['name' => 'AvailableRooms', 'type' => 'integer', 'nullable' => true],
                ['name' => 'PlanArrRooms', 'type' => 'integer', 'nullable' => true],
                ['name' => 'ActArrRooms', 'type' => 'integer', 'nullable' => true],
                ['name' => 'PlanDepRooms', 'type' => 'integer', 'nullable' => true],
                ['name' => 'ActDepRooms', 'type' => 'integer', 'nullable' => true],
                ['name' => 'OccRooms', 'type' => 'integer', 'nullable' => true],
                ['name' => 'DayUseRooms', 'type' => 'integer', 'nullable' => true],
                ['name' => 'HouseUseRooms', 'type' => 'integer', 'nullable' => true],
                ['name' => 'FocRooms', 'type' => 'integer', 'nullable' => true],
                ['name' => 'OccGuests', 'type' => 'integer', 'nullable' => true],
                ['name' => 'VacantRooms', 'type' => 'integer', 'nullable' => true],
                ['name' => 'OccupancyRate', 'type' => 'number', 'nullable' => true],
            ], JSON_UNESCAPED_UNICODE),
            'sample_parameters' => json_encode([
                'p_from_date' => now()->toDateString(),
                'p_to_date' => now()->toDateString(),
                'p_room_type' => '',
            ], JSON_UNESCAPED_UNICODE),
            'max_rows' => 1000,
            'is_active' => true,
        ]);

        $templateId = $this->upsertTemplate($def);

        $this->upsertReportDefinition('ROOM_USAGE_SITUATION', [
            'name' => 'Báo cáo tình hình sử dụng phòng',
            'description' => 'BC30/BC75 (Sp_029): Thống kê kế hoạch và thực tế phòng đến, đi, đêm ở và công suất.',
            'group' => 'Báo cáo phòng',
            'report_data_source_id' => $sourceId,
            'parameter_ui_schema' => json_encode([
                ['name' => 'p_from_date', 'label' => 'Từ ngày', 'control' => 'date-range', 'range_end_parameter' => 'p_to_date', 'default' => '$today', 'required' => true],
                ['name' => 'p_to_date', 'label' => 'Đến ngày', 'control' => 'hidden', 'default' => '$today', 'required' => true],
                ['name' => 'p_room_type', 'label' => 'Loại phòng', 'control' => 'multi-select', 'options_source' => 'room-classes', 'default' => '', 'required' => false],
            ], JSON_UNESCAPED_UNICODE),
            'menu_locations' => json_encode(['frontdesk', 'housekeeping'], JSON_UNESCAPED_UNICODE),
            'menu_group_order' => 10,
            'menu_item_order' => 96,
            'show_in_menu' => true,
            'is_active' => true,
        ], $templateId);
    }

    private function upsertDataSource(string $code, array $attributes): int
    {
        $existing = DB::table('report_data_sources')->where('code', $code)->first(['id']);
        if ($existing) {
            DB::table('report_data_sources')->where('id', $existing->id)->update($attributes + ['updated_at' => now()]);
            return (int) $existing->id;
        }

        return (int) DB::table('report_data_sources')->insertGetId($attributes + [
            'code' => $code,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function upsertTemplate(array $def): int
    {
        $existing = DB::table('templates')->where('report', $def['report'])->first(['id']);
        $payload = [
            'name' => $def['name'],
            'page_size' => $def['page_size'],
            'page_orientation' => $def['page_orientation'],
            'margin_top' => $def['margin_top'],
            'margin_right' => $def['margin_right'],
            'margin_bottom' => $def['margin_bottom'],
            'margin_left' => $def['margin_left'],
            'version' => $def['version'],
            'content_json' => json_encode($def['content_json'], JSON_UNESCAPED_UNICODE),
            'content_html' => $def['content_html'],
            'css' => $def['css'],
            'updated_at' => now(),
        ];

        if ($existing) {
            DB::table('templates')->where('id', $existing->id)->update($payload);
            return (int) $existing->id;
        }

        return (int) DB::table('templates')->insertGetId($payload + [
            'report' => $def['report'],
            'created_at' => now(),
        ]);
    }

    private function upsertReportDefinition(string $code, array $attributes, int $templateId): void
    {
        $existing = DB::table('report_definitions')->where('code', $code)->first(['id']);
        if ($existing) {
            DB::table('report_definitions')->where('id', $existing->id)->update($attributes + ['updated_at' => now()]);
            $reportId = (int) $existing->id;
        } else {
            $reportId = (int) DB::table('report_definitions')->insertGetId($attributes + [
                'code' => $code,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $linked = DB::table('report_definition_template')
            ->where('report_definition_id', $reportId)
            ->where('template_id', $templateId)
            ->exists();

        if (! $linked) {
            DB::table('report_definition_template')->insert([
                'report_definition_id' => $reportId,
                'template_id' => $templateId,
                'is_default' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
};
