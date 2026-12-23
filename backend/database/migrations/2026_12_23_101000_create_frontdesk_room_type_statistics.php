<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const SOURCE_CODE = 'RPT_ROOM_TYPE_STATISTICS';
    private const REPORT_CODE = 'ROOM_TYPE_STATISTICS';
    private const PROC_NAME = 'rpt_room_type_statistics';
    private const TEMPLATE_CODE = 'ROOM_TYPE_STATISTICS_REFERENCE';

    public function up(): void
    {
        $db = DB::connection();
        $schema = $db->getDatabaseName();
        $provider = require database_path('report_templates/room_type_statistics_reference.php');
        $def = $provider->definition();

        if (! in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }
        $existing = $db->table('report_definitions')->where('code', self::REPORT_CODE)->first();
        $installed = $db->selectOne("SELECT COUNT(*) AS n FROM information_schema.ROUTINES
            WHERE ROUTINE_SCHEMA = DATABASE() AND ROUTINE_NAME = ? AND ROUTINE_TYPE = 'PROCEDURE'", [self::PROC_NAME])->n;
        if ($existing && $installed && $db->table('report_data_sources')
            ->where('id', $existing->report_data_source_id)->where('code', self::SOURCE_CODE)
            ->where('object_name', self::PROC_NAME)->exists()) {
            return;
        }
        if ($existing || $installed || $db->table('templates')->where('report', self::TEMPLATE_CODE)->exists()
            || $db->table('report_data_sources')->where('code', self::SOURCE_CODE)->exists()) {
            throw new RuntimeException('Conflicting room type report metadata');
        }
        $db->unprepared($this->procedureSql());

        try {
            $db->transaction(function () use ($db, $schema, $def): void {
                $dsPayload = [
                    'code' => self::SOURCE_CODE,
                    'name' => 'Nguồn dữ liệu thống kê theo loại phòng',
                    'description' => 'Thống kê phòng, doanh thu và công suất theo loại phòng (sp_245).',
                    'source_type' => 'procedure',
                    'schema_name' => $schema,
                    'object_name' => self::PROC_NAME,
                    'parameter_schema' => json_encode([
                        ['name' => 'p_from_date', 'mode' => 'IN', 'data_type' => 'date', 'database_type' => 'date', 'position' => 1, 'required' => true],
                        ['name' => 'p_to_date', 'mode' => 'IN', 'data_type' => 'date', 'database_type' => 'date', 'position' => 2, 'required' => true],
                        ['name' => 'p_room_class_id', 'mode' => 'IN', 'data_type' => 'varchar', 'database_type' => 'varchar(50)', 'position' => 3, 'required' => false],
                        ['name' => 'p_company_id', 'mode' => 'IN', 'data_type' => 'varchar', 'database_type' => 'varchar(50)', 'position' => 4, 'required' => false],
                        ['name' => 'p_group_day', 'mode' => 'IN', 'data_type' => 'tinyint', 'database_type' => 'tinyint', 'position' => 5, 'required' => false],
                    ], JSON_UNESCAPED_UNICODE),
                    'field_schema' => json_encode([
                        ['name' => 'RoomTypeCode', 'type' => 'string', 'nullable' => false],
                        ['name' => 'RoomType', 'type' => 'string', 'nullable' => false],
                        ['name' => 'Inventory', 'type' => 'number', 'nullable' => false],
                        ['name' => 'OOO', 'type' => 'number', 'nullable' => false],
                        ['name' => 'RoomAvailable', 'type' => 'number', 'nullable' => false],
                        ['name' => 'NoOfNight', 'type' => 'number', 'nullable' => false],
                        ['name' => 'ADR', 'type' => 'number', 'nullable' => false],
                        ['name' => 'Rev', 'type' => 'number', 'nullable' => false],
                        ['name' => 'RevenuePercent', 'type' => 'number', 'nullable' => false],
                        ['name' => 'OccupancyPercent', 'type' => 'number', 'nullable' => false],
                        ['name' => 'HU', 'type' => 'number', 'nullable' => false],
                        ['name' => 'TotalADR', 'type' => 'number', 'nullable' => false],
                        ['name' => 'TotalShare', 'type' => 'number', 'nullable' => false],
                        ['name' => 'TotalOccupancy', 'type' => 'number', 'nullable' => false],
                    ], JSON_UNESCAPED_UNICODE),
                    'sample_parameters' => json_encode([
                        'p_from_date' => '2026-09-01',
                        'p_to_date' => '2026-09-11',
                        'p_room_class_id' => '',
                        'p_company_id' => '', 'p_group_day' => 0,
                    ]),
                    'max_rows' => 5000,
                    'is_active' => 1,
                    'last_discovered_at' => now(),
                    'updated_at' => now(),
                ];

                $dsId = (int) $db->table('report_data_sources')->insertGetId($dsPayload + ['created_at' => now()]);

                $tplPayload = [
                    'group' => 'report',
                    'name' => $def['name'],
                    'report' => self::TEMPLATE_CODE,
                    'report_data_source_id' => $dsId,
                    'parameter_defaults' => json_encode(['p_room_class_id' => '', 'p_company_id' => '', 'p_group_day' => 0]),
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

                $tplId = (int) $db->table('templates')->insertGetId($tplPayload + ['created_at' => now()]);

                $rdPayload = [
                    'code' => self::REPORT_CODE,
                    'name' => 'Thống kê theo loại phòng',
                    'group' => 'Báo cáo thống kê lễ tân',
                    'description' => 'Thống kê phòng, doanh thu và công suất theo loại phòng (sp_245).',
                    'report_data_source_id' => $dsId,
                    'parameter_ui_schema' => json_encode([
                        ['name' => 'p_from_date', 'label' => 'Từ ngày', 'control' => 'date', 'default' => 'current_date', 'required' => true],
                        ['name' => 'p_to_date', 'label' => 'Đến ngày', 'control' => 'date', 'default' => 'current_date', 'required' => true],
                        ['name' => 'p_room_class_id', 'label' => 'Loại phòng', 'control' => 'select', 'options_source' => 'room-classes', 'default' => '', 'required' => false],
                        ['name' => 'p_company_id', 'label' => 'Công ty', 'control' => 'select', 'options_source' => 'companies', 'default' => '', 'required' => false],
                        ['name' => 'p_group_day', 'label' => 'Nhóm theo ngày', 'control' => 'checkbox', 'default' => false, 'required' => false],
                    ], JSON_UNESCAPED_UNICODE),
                    'sort_order' => 72,
                    'is_active' => 1,
                    'show_in_menu' => 1,
                    'menu_locations' => json_encode(['frontdesk']),
                    'menu_top_order' => 20,
                    'menu_group_order' => 30,
                    'menu_item_order' => 72,
                    'updated_at' => now(),
                ];

                $rdId = (int) $db->table('report_definitions')->insertGetId($rdPayload + ['created_at' => now()]);

                $db->table('report_definition_template')->updateOrInsert(
                    ['report_definition_id' => $rdId, 'template_id' => $tplId],
                    ['is_default' => 1, 'sort_order' => 1, 'created_at' => now(), 'updated_at' => now()]
                );
            });
        } catch (Throwable $error) {
            $db->unprepared('DROP PROCEDURE IF EXISTS '.self::PROC_NAME);
            throw $error;
        }
    }

    public function down(): void
    {
        $db = DB::connection();
        if (! in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }
        $def = (require database_path('report_templates/room_type_statistics_reference.php'))->definition();
        $tpl = $db->table('templates')->where('report', self::TEMPLATE_CODE)->first();
        $rd = $db->table('report_definitions')->where('code', self::REPORT_CODE)->first();
        if (! $tpl || ! $rd) {
            return;
        }
        if ($tpl->report_data_source_id != $rd->report_data_source_id
            || ! $db->table('report_data_sources')->where('id', $rd->report_data_source_id)->where('code', self::SOURCE_CODE)->exists()
            || ! $db->table('report_definition_template')->where('report_definition_id', $rd->id)->where('template_id', $tpl->id)->exists()
            || $tpl->content_html !== $def['content_html'] || $tpl->css !== $def['css']
            || json_decode($tpl->content_json, true) != $def['content_json']
            || $db->table('report_definition_template')->where('report_definition_id', $rd->id)->count() !== 1
            || $db->table('templates')->where('report_data_source_id', $rd->report_data_source_id)->count() !== 1) {
            throw new RuntimeException('Preserve customized room type report before rollback');
        }
        $db->transaction(function () use ($db, $tpl, $rd): void {
            $db->table('report_definition_template')->where('report_definition_id', $rd->id)->where('template_id', $tpl->id)->delete();
            $db->table('report_definitions')->where('id', $rd->id)->delete();
            $db->table('templates')->where('id', $tpl->id)->delete();
            $db->table('report_data_sources')->where('code', self::SOURCE_CODE)->delete();
        });
        $db->unprepared('DROP PROCEDURE IF EXISTS '.self::PROC_NAME);
    }

    private function procedureSql(): string
    {
        return <<<'SQL'
CREATE PROCEDURE rpt_room_type_statistics(
    IN p_from_date DATE, IN p_to_date DATE, IN p_room_class_id VARCHAR(50),
    IN p_company_id VARCHAR(50), IN p_group_day TINYINT
)
READS SQL DATA
BEGIN
    DECLARE business_day DATE;
    DECLARE services TEXT;
    DECLARE include_other BOOLEAN;

    IF p_from_date IS NULL OR p_to_date IS NULL OR DATEDIFF(p_to_date,p_from_date) NOT BETWEEN 0 AND 365 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Chọn khoảng thời gian hợp lệ, tối đa 366 ngày';
    END IF;

    SELECT COALESCE(MAX(CASE WHEN name IN ('SystemDate','system_date') THEN LEFT(value,10) END),
                    (SELECT system_date FROM system_date_rolls ORDER BY id DESC LIMIT 1), CURRENT_DATE()),
           REPLACE(COALESCE(NULLIF(MAX(IF(name='Revenue',value,NULL)),''),'RM'),' ',''),
           COALESCE(MAX(IF(name='AverageRoomRateIncludedOthersRoomRevenue',value,NULL)),0) = '1'
    INTO business_day, services, include_other FROM hotel_configs;

    WITH RECURSIVE dates(dt) AS (
        SELECT p_from_date UNION ALL SELECT DATE_ADD(dt,INTERVAL 1 DAY) FROM dates WHERE dt < p_to_date
    ), inventory AS (
        SELECT d.dt, c.id, c.code, c.name, c.orders, COUNT(*) inventory,
               SUM(EXISTS(SELECT 1 FROM room_locks l WHERE l.room_number=r.room_number AND l.lock_type='OOO'
                   AND l.is_active=1 AND l.start_date < d.dt + INTERVAL 1 DAY
                   AND (l.end_date IS NULL OR l.end_date > d.dt))) locked
        FROM dates d CROSS JOIN room_classes c JOIN rooms r ON r.room_class_id=c.id
        WHERE COALESCE(c.legacy_is_day_use,1)=1 AND r.room_number NOT LIKE '0%'
          AND (COALESCE(p_room_class_id,'') IN ('','0') OR c.id=p_room_class_id)
        GROUP BY d.dt,c.id,c.code,c.name,c.orders
    ), posted AS (
        SELECT DATE(COALESCE(rn.date,sb.Date)) dt, br.id stay_id, br.room_class_id class_id, sb.ServiceId svc,
               COALESCE(NULLIF(sb.TotalAmount0,0),sb.Amount,0) amount,
               IF(COALESCE(rs.is_availability,1)=1 AND b.id IS NOT NULL AND rn.is_room_night=1,1,0) nights,
               br.rate_code
        FROM service_bills sb
        LEFT JOIN room_night_bills rn ON rn.bill_id=sb.Ma
        LEFT JOIN booking_rooms br ON br.id=COALESCE(NULLIF(sb.RentalRoomId1,''),sb.RentalRoomId2)
        LEFT JOIN bookings b ON b.id=br.booking_id
        LEFT JOIN registration_statuses rs ON rs.id=b.registration_status_id
        WHERE COALESCE(rn.date,sb.Date) >= p_from_date AND COALESCE(rn.date,sb.Date) < p_to_date + INTERVAL 1 DAY
          AND sb.Edit=0 AND COALESCE(sb.Status,1)<>3 AND FIND_IN_SET(sb.ServiceId,services)
          AND (br.id IS NOT NULL OR (sb.RentalRoomId1 IS NULL AND sb.RentalRoomId2 IS NULL AND sb.RegisterID2 IS NOT NULL))
          AND (COALESCE(p_company_id,'') IN ('','0') OR IF(br.id IS NULL,sb.CompanyId2,b.company_id)=p_company_id)
    ), planned AS (
        SELECT br.id stay_id, d.dt, br.room_class_id class_id, s.service_code svc,
               SUM(s.total_amount) amount, IF(s.service_code='RM',1,0) nights, br.rate_code
        FROM dates d JOIN booking_room_services s ON s.service_date=d.dt AND s.deleted_at IS NULL AND COALESCE(s.is_posted,0)=0
        JOIN booking_rooms br ON br.id=s.booking_room_id AND br.deleted_at IS NULL
        JOIN bookings b ON b.id=br.booking_id AND b.deleted_at IS NULL
        LEFT JOIN registration_statuses rs ON rs.id=b.registration_status_id
        WHERE d.dt>=business_day AND br.status IN (0,1) AND COALESCE(rs.is_availability,1)=1
          AND br.arrival_date<=d.dt AND (br.departure_date>d.dt OR (br.is_day_use=1 AND br.arrival_date=d.dt))
          AND FIND_IN_SET(s.service_code,services) AND (COALESCE(p_company_id,'') IN ('','0') OR b.company_id=p_company_id)
          AND NOT EXISTS (SELECT 1 FROM posted p WHERE p.stay_id=br.id AND p.dt=d.dt AND p.svc=s.service_code)
        GROUP BY br.id,d.dt,br.room_class_id,s.service_code,br.rate_code
    ), fallback_rate AS (
        SELECT d.dt,br.id stay_id,br.room_class_id class_id,'RM' svc,br.rate amount,1 nights,br.rate_code
        FROM dates d JOIN booking_rooms br ON br.arrival_date<=d.dt AND br.departure_date>d.dt
        JOIN bookings b ON b.id=br.booking_id AND b.deleted_at IS NULL
        LEFT JOIN registration_statuses rs ON rs.id=b.registration_status_id
        WHERE d.dt>=business_day AND br.deleted_at IS NULL AND br.status IN (0,1)
          AND COALESCE(rs.is_availability,1)=1 AND FIND_IN_SET('RM',services)
          AND (COALESCE(p_company_id,'') IN ('','0') OR b.company_id=p_company_id)
          AND NOT EXISTS (SELECT 1 FROM posted p WHERE p.stay_id=br.id AND p.dt=d.dt AND p.svc='RM')
          AND NOT EXISTS (SELECT 1 FROM planned p WHERE p.stay_id=br.id AND p.dt=d.dt AND p.svc='RM')
    ), charges AS (
        SELECT dt,stay_id,class_id,svc,amount,nights,rate_code FROM posted
        UNION ALL SELECT dt,stay_id,class_id,svc,amount,nights,rate_code FROM planned
        UNION ALL SELECT dt,stay_id,class_id,svc,amount,nights,rate_code FROM fallback_rate
    ), amounts AS (
        SELECT dt,class_id,SUM(amount) rev,SUM(IF(svc='RM',amount,0)) rm,
               SUM(nights) nights,SUM(IF(rate_code='HU',nights,0)) hu
        FROM charges GROUP BY dt,class_id
    ), daily AS (
        SELECT i.dt,i.id,i.code,i.name,i.orders,i.inventory,
               COALESCE((SELECT MAX(s.ooo) FROM night_audit_room_type_snapshots s
                         WHERE s.snapshot_date=i.dt AND s.room_type_code=i.code AND s.room_type=i.name),i.locked) ooo,
               COALESCE(a.rev,0) rev,COALESCE(a.rm,0) rm,COALESCE(a.nights,0) nights,COALESCE(a.hu,0) hu
        FROM inventory i LEFT JOIN amounts a ON a.dt=i.dt AND a.class_id=i.id
        UNION ALL
        SELECT dt,0,'','Booking Revenue',2147483647,0,0,rev,rm,0,0 FROM amounts
        WHERE class_id IS NULL AND COALESCE(p_room_class_id,'') IN ('','0') AND rev<>0
    ), grouped AS (
        SELECT period_start,id,code,name,orders,
               SUM(inventory) inv,SUM(ooo) blocked,SUM(inventory-ooo) available,
               SUM(rev) revenue,SUM(IF(include_other,rev,rm)) adr_base,SUM(nights) occupied,SUM(hu) house_use
        FROM (SELECT daily.*, IF(p_group_day=1,dt,p_from_date) AS period_start FROM daily) bucket
        GROUP BY period_start,id,code,name,orders
    ), metrics AS (
        SELECT g.*,SUM(revenue) OVER (PARTITION BY period_start) period_rev,
               SUM(available) OVER (PARTITION BY period_start) period_av,
               ROW_NUMBER() OVER (ORDER BY period_start,orders,id) seq
        FROM grouped g
    )
    SELECT code RoomTypeCode, CONCAT(IF(p_group_day=1,DATE_FORMAT(period_start,'%d/%m/%Y · '),''),name) RoomType,
           inv Inventory, blocked OOO, available RoomAvailable, occupied NoOfNight, house_use HU,
           TRUNCATE(adr_base/COALESCE(NULLIF(occupied-house_use,0),1),0) ADR, revenue Rev,
           COALESCE(100.0*revenue/NULLIF(period_rev,0),0) RevenuePercent,
           COALESCE(100.0*occupied/NULLIF(period_av,0),0) OccupancyPercent,
           IF(seq=1,TRUNCATE(SUM(adr_base) OVER()/COALESCE(NULLIF(SUM(occupied-house_use) OVER(),0),1),0),0) TotalADR,
           IF(seq=1 AND SUM(revenue) OVER()<>0,100,0) TotalShare,
           IF(seq=1,COALESCE(100.0*SUM(occupied) OVER()/NULLIF(SUM(available) OVER(),0),0),0) TotalOccupancy
    FROM metrics ORDER BY seq;
END
SQL;
    }
};
