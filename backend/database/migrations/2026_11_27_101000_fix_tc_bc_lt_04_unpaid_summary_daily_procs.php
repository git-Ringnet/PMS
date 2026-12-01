<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql') {
            return;
        }

        $this->updateUnpaidServiceBills($db);
        $this->updateSummaryServiceInvoices($db);
        $this->updateDailySummary($db);
    }

    public function down(): void
    {
        // Idempotent forward-fix migration; previous definitions remain in git history.
    }

    private function updateUnpaidServiceBills($db): void
    {
        $db->unprepared('DROP PROCEDURE IF EXISTS rpt_unpaid_service_bills');
        $db->unprepared(<<<'SQL'
CREATE PROCEDURE `rpt_unpaid_service_bills`(
    IN p_from_date VARCHAR(20),
    IN p_to_date VARCHAR(20),
    IN p_user VARCHAR(50),
    IN p_sort_by VARCHAR(50),
    IN p_sort_type VARCHAR(10),
    IN p_department VARCHAR(50),
    IN p_service VARCHAR(50),
    IN p_company VARCHAR(100),
    IN p_outlet VARCHAR(50)
)
    READS SQL DATA
BEGIN
    DECLARE v_division VARCHAR(20) DEFAULT '';
    DECLARE v_from DATE;
    DECLARE v_to DATE;

    SELECT COALESCE(prefix_booking_id, '') INTO v_division FROM hotel_settings LIMIT 1;

    IF p_from_date LIKE '%/%' THEN
        SET v_from = STR_TO_DATE(LEFT(p_from_date, 10), '%d/%m/%Y');
    ELSE
        SET v_from = CAST(LEFT(p_from_date, 10) AS DATE);
    END IF;

    IF p_to_date LIKE '%/%' THEN
        SET v_to = STR_TO_DATE(LEFT(p_to_date, 10), '%d/%m/%Y');
    ELSE
        SET v_to = CAST(LEFT(p_to_date, 10) AS DATE);
    END IF;

    WITH raw_bills AS (
        SELECT
            hddv.Ma,
            hddv.Date,
            hddv.RefId,
            hddv.PaymentId,
            hddv.RegisterID2,
            hddv.RentalRoomId2,
            hddv.RentalRoomId1,
            hddv.CustomerId2,
            COALESCE(dvct.DescriptionServive, hddv.DescriptionServive, '') AS DescriptionServive,
            hddv.Status,
            hddv.Username,
            hddv.OpenTime,
            hddv.ServiceId,
            hddv.ServiceCharge,
            hddv.Tax,
            hddv.SpecialTax,
            hddv.Outlet,
            hddv.DepartmentId,
            COALESCE(dvct.Amount, hddv.TotalAmount0, hddv.Amount, 0) AS TienQDTD,
            (((COALESCE(hddv.TotalAmount0, hddv.Amount, 0) * 100) / (100 + COALESCE(hddv.Tax, 0)) * 100) / (100 + COALESCE(hddv.SpecialTax, 0)) * 100) / (100 + COALESCE(hddv.ServiceCharge, 0)) AS OriginalRate,
            (((COALESCE(hddv.TotalAmount0, hddv.Amount, 0) * 100) / (100 + COALESCE(hddv.Tax, 0)) * 100) / (100 + COALESCE(hddv.SpecialTax, 0)) * COALESCE(hddv.ServiceCharge, 0)) / (100 + COALESCE(hddv.ServiceCharge, 0)) AS ServiceChargeAmount,
            (COALESCE(hddv.TotalAmount0, hddv.Amount, 0) * COALESCE(hddv.Tax, 0)) / (100 + COALESCE(hddv.Tax, 0)) AS TaxAmount,
            pt.arrival_date AS PtArrivalDate,
            pt.departure_date AS PtDepartureDate,
            pt.booking_id AS PtBookingId,
            pt.room_number AS PtRoom,
            CASE
                WHEN hddv.RegisterID2 IS NULL THEN
                    CASE
                        WHEN pt.booking_id IS NULL THEN COALESCE(pt.room_number, '')
                        ELSE CONCAT(v_division, pt.booking_id, '_R:', COALESCE(pt.room_number, ''))
                    END
                ELSE CONCAT(v_division, hddv.RegisterID2)
            END AS BookingIdFormatted,
            COALESCE(pt.booking_id, hddv.RegisterID2) AS ResolvedBookingId
        FROM service_bills AS hddv
        LEFT JOIN service_bill_details AS dvct ON hddv.Ma = dvct.BillServiceId
        LEFT JOIN booking_rooms AS pt ON (CAST(pt.id AS CHAR) = CAST(hddv.RentalRoomId2 AS CHAR) OR CAST(pt.id AS CHAR) = CAST(hddv.RentalRoomId1 AS CHAR))
        WHERE hddv.Edit = 0
          AND hddv.PaymentId IS NULL
          AND CAST(hddv.Date AS DATE) BETWEEN v_from AND v_to
          AND (COALESCE(p_user, '') = '' OR hddv.Username = p_user)
          AND (COALESCE(p_department, '') = '' OR hddv.DepartmentId = p_department)
          AND (COALESCE(p_service, '') = '' OR FIND_IN_SET(hddv.ServiceId, REPLACE(p_service, ' ', '')) > 0)
          AND (COALESCE(p_outlet, '') = '' OR hddv.Outlet = p_outlet)
    )
    SELECT
        ROW_NUMBER() OVER (
            ORDER BY
                b.ServiceId ASC,
                CASE WHEN p_sort_by = 'Date' AND p_sort_type = 'DESC' THEN b.Date END DESC,
                CASE WHEN p_sort_by = 'Date' AND (p_sort_type IS NULL OR p_sort_type = 'ASC') THEN b.Date END ASC,
                CASE WHEN (p_sort_by IS NULL OR p_sort_by = 'Ma') AND p_sort_type = 'DESC' THEN b.Ma END DESC,
                CASE WHEN (p_sort_by IS NULL OR p_sort_by = 'Ma') AND (p_sort_type IS NULL OR p_sort_type = 'ASC') THEN b.Ma END ASC,
                b.Ma ASC
        ) AS `Index`,
        b.Ma,
        DATE_FORMAT(b.Date, '%d-%m-%Y') AS DateFormatted,
        COALESCE(b.RefId, '') AS RefId,
        COALESCE(b.PaymentId, '') AS PaymentId,
        b.BookingIdFormatted AS BookingId,
        COALESCE(DATE_FORMAT(COALESCE(b.PtArrivalDate, dk.arrival_date), '%d-%m-%Y'), '') AS ArrivalDate,
        COALESCE(DATE_FORMAT(COALESCE(b.PtDepartureDate, dk.departure_date), '%d-%m-%Y'), '') AS DepartureDate,
        COALESCE(comp.name, comp.trading_name, comp.code, '') AS BusinessName,
        CASE
            WHEN b.RegisterID2 IS NULL THEN COALESCE(k.full_name, dk.booking_name, '')
            ELSE COALESCE(dk.booking_name, k.full_name, '')
        END AS Guest,
        COALESCE(b.DescriptionServive, '') AS DescriptionServive,
        ROUND(b.OriginalRate, 0) AS OriginalRate,
        ROUND(b.ServiceChargeAmount, 0) AS ServiceChargeAmount,
        ROUND(b.TaxAmount, 0) AS TaxAmount,
        ROUND(b.TienQDTD, 0) AS TienQDTD,
        b.Status,
        COALESCE(b.Username, '') AS Username,
        COALESCE(b.OpenTime, '') AS OpenTime,
        b.ServiceId,
        COALESCE(dv.name, b.ServiceId) AS ServiceName,
        '' AS HTTT
    FROM raw_bills b
    LEFT JOIN bookings dk ON dk.id = b.ResolvedBookingId
    LEFT JOIN guests k ON (CAST(k.id AS CHAR) = CAST(b.CustomerId2 AS CHAR))
    LEFT JOIN companies comp ON (comp.id = dk.company_id OR comp.code = dk.company_id)
    LEFT JOIN hotel_services dv ON dv.code = b.ServiceId
    WHERE (
        COALESCE(p_company, '') = ''
        OR comp.code LIKE CONCAT('%', p_company, '%')
        OR comp.name LIKE CONCAT('%', p_company, '%')
    )
    ORDER BY
        b.ServiceId ASC,
        CASE WHEN p_sort_by = 'Date' AND p_sort_type = 'DESC' THEN b.Date END DESC,
        CASE WHEN p_sort_by = 'Date' AND (p_sort_type IS NULL OR p_sort_type = 'ASC') THEN b.Date END ASC,
        CASE WHEN (p_sort_by IS NULL OR p_sort_by = 'Ma') AND p_sort_type = 'DESC' THEN b.Ma END DESC,
        CASE WHEN (p_sort_by IS NULL OR p_sort_by = 'Ma') AND (p_sort_type IS NULL OR p_sort_type = 'ASC') THEN b.Ma END ASC,
        b.Ma ASC;
END
SQL);
    }

    private function updateSummaryServiceInvoices($db): void
    {
        $db->unprepared('DROP PROCEDURE IF EXISTS rpt_summary_service_invoices');
        $db->unprepared(<<<'SQL'
CREATE PROCEDURE `rpt_summary_service_invoices`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_department VARCHAR(20),
    IN p_services TEXT,
    IN p_user VARCHAR(50),
    IN p_order_by VARCHAR(20),
    IN p_show_deleted TINYINT,
    IN p_group_by_service TINYINT,
    IN p_group_by_date TINYINT,
    IN p_show_dep_date TINYINT,
    IN p_order_direction VARCHAR(10)
)
    READS SQL DATA
BEGIN
    DECLARE v_division VARCHAR(20) DEFAULT '';
    DECLARE v_dir VARCHAR(4) DEFAULT 'ASC';

    SELECT COALESCE(prefix_booking_id, '') INTO v_division FROM hotel_settings LIMIT 1;
    SET v_dir = CASE WHEN UPPER(COALESCE(p_order_direction, 'ASC')) = 'DESC' THEN 'DESC' ELSE 'ASC' END;

    WITH single_room_bookings AS (
        SELECT booking_id, MAX(room_number) AS room_number
        FROM booking_rooms
        WHERE deleted_at IS NULL AND COALESCE(status, 0) IN (0, 1, 2)
        GROUP BY booking_id
        HAVING COUNT(*) = 1
    )
    SELECT
        ROW_NUMBER() OVER (ORDER BY DATE(sb.Date), sb.Ma) AS Stt,
        CASE
            WHEN COALESCE(sb.RegisterID2, br.booking_id) IS NOT NULL
                THEN CONCAT(v_division, CAST(COALESCE(sb.RegisterID2, br.booking_id) AS CHAR))
            ELSE COALESCE(NULLIF(b.external_booking_code, ''), '')
        END AS BookingCode,
        COALESCE(br.room_number, srb.room_number, sb.RentalRoomId2, '') AS RoomNumber,
        DATE_FORMAT(COALESCE(br.arrival_date, b.arrival_date), '%d/%m/%Y') AS ArrivalDate,
        DATE_FORMAT(COALESCE(br.departure_date, b.departure_date), '%d/%m/%Y') AS DepartureDate,
        COALESCE(NULLIF(b.booking_name, ''), NULLIF(sb.Guest, ''), '') AS GuestName,
        COALESCE(NULLIF(sb.DescriptionServive, ''), NULLIF(hs.name, ''), sb.ServiceId) AS Description,
        CAST(COALESCE(sb.Amount, 0) AS DECIMAL(15,2)) AS Amount,
        COALESCE(NULLIF(pm.code, ''), NULLIF(pay.payment_method_id, ''), '') AS PaymentMethod,
        COALESCE(NULLIF(c.name, ''), 'KHÁCH LẺ') AS CompanyName,
        COALESCE(NULLIF(sb.OpenTime, ''), DATE_FORMAT(sb.Date, '%H:%i')) AS OpenTime,
        COALESCE(NULLIF(sb.Pack3, ''), '') AS Note,
        sb.ServiceId AS ServiceCode,
        CASE
            WHEN sb.ServiceId IN ('BC','BD','BF','EB','EI','EP','ER','LO','RM','TB','DN','GN','HN','HT','LH','MR','MS','NB','TO','WS') THEN 'Doanh Thu Phòng'
            WHEN COALESCE(sb.DepartmentId, '') = 'FB' OR sb.ServiceId IN ('FB','OT','RB','RF') THEN 'Doanh Thu Nhà Hàng'
            WHEN sb.ServiceId = 'MB' THEN 'Doanh Thu Minibar'
            WHEN sb.ServiceId = 'LA' THEN 'Doanh Thu Giặt Là'
            WHEN sb.ServiceId IN ('PU','DO') THEN 'Doanh Thu Vận Chuyển'
            ELSE 'Doanh Thu Dịch Vụ'
        END AS RevenueGroupName,
        CONCAT('Dịch vụ: ', sb.ServiceId, ' - ', COALESCE(NULLIF(hs.name, ''), sb.ServiceId)) AS ServiceGroupHeader,
        DATE_FORMAT(sb.Date, '%d/%m/%Y') AS DateGroupHeader
    FROM service_bills AS sb
    LEFT JOIN booking_rooms AS br ON br.id = COALESCE(NULLIF(sb.RentalRoomId2, 0), NULLIF(sb.RentalRoomId1, 0))
    LEFT JOIN bookings AS b ON b.id = COALESCE(NULLIF(sb.RegisterID2, 0), br.booking_id)
    LEFT JOIN single_room_bookings AS srb ON srb.booking_id = b.id
    LEFT JOIN companies AS c ON c.id = COALESCE(b.company_id, sb.CompanyId2)
    LEFT JOIN payments AS pay ON pay.id = sb.PaymentId
    LEFT JOIN payment_methods AS pm ON pm.code = pay.payment_method_id
    LEFT JOIN hotel_services AS hs ON hs.code = sb.ServiceId
    WHERE (
        (COALESCE(p_show_dep_date, 0) = 1 AND DATE(sb.Date) BETWEEN COALESCE(p_from_date, CURRENT_DATE()) AND COALESCE(p_to_date, CURRENT_DATE()))
        OR (COALESCE(p_show_dep_date, 0) = 0 AND DATE(sb.Date) = COALESCE(p_from_date, CURRENT_DATE()))
    )
      AND (COALESCE(p_show_deleted, 0) = 1 OR COALESCE(sb.Edit, 0) = 0)
      AND (COALESCE(p_department, '') = '' OR sb.DepartmentId = p_department)
      AND (COALESCE(p_services, '') = '' OR FIND_IN_SET(sb.ServiceId, REPLACE(p_services, ' ', '')) > 0)
      AND (COALESCE(p_user, '') = '' OR COALESCE(NULLIF(sb.Username, ''), NULLIF(sb.CreatedUser, '')) = p_user)
    ORDER BY
        CASE WHEN v_dir = 'ASC' AND p_order_by = 'Room' THEN COALESCE(br.room_number, srb.room_number, sb.RentalRoomId2, '') END ASC,
        CASE WHEN v_dir = 'DESC' AND p_order_by = 'Room' THEN COALESCE(br.room_number, srb.room_number, sb.RentalRoomId2, '') END DESC,
        CASE WHEN v_dir = 'ASC' AND p_order_by = 'Ma' THEN sb.Ma END ASC,
        CASE WHEN v_dir = 'DESC' AND p_order_by = 'Ma' THEN sb.Ma END DESC,
        CASE WHEN v_dir = 'ASC' AND (p_order_by = 'Date' OR p_order_by IS NULL OR p_order_by = '') THEN sb.Date END ASC,
        CASE WHEN v_dir = 'DESC' AND (p_order_by = 'Date' OR p_order_by IS NULL OR p_order_by = '') THEN sb.Date END DESC,
        sb.Ma ASC;
END
SQL);

        $ds = $db->table('report_data_sources')->where('object_name', 'rpt_summary_service_invoices')->first();
        if ($ds) {
            $params = json_decode((string) $ds->parameter_schema, true) ?: [];
            $names = array_column($params, 'name');
            if (! in_array('p_show_dep_date', $names, true)) {
                $params[] = ['name' => 'p_show_dep_date', 'mode' => 'IN', 'data_type' => 'tinyint'];
            }
            if (! in_array('p_order_direction', $names, true)) {
                $params[] = ['name' => 'p_order_direction', 'mode' => 'IN', 'data_type' => 'varchar'];
            }
            $db->table('report_data_sources')->where('id', $ds->id)->update([
                'parameter_schema' => json_encode($params, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);
        }

        $def = $db->table('report_definitions')->where('code', 'SUMMARY_SERVICE_INVOICES')->first();
        if ($def) {
            $ui = json_decode((string) $def->parameter_ui_schema, true) ?: [];
            $uiNames = array_column($ui, 'name');
            if (! in_array('p_show_dep_date', $uiNames, true)) {
                $ui[] = ['name' => 'p_show_dep_date', 'label' => 'Theo khoảng ngày', 'control' => 'checkbox', 'default' => 0];
            }
            if (! in_array('p_order_direction', $uiNames, true)) {
                $ui[] = [
                    'name' => 'p_order_direction',
                    'label' => 'Chiều sắp xếp',
                    'control' => 'select',
                    'default' => 'ASC',
                    'options' => [
                        ['label' => 'Tăng dần (ASC)', 'value' => 'ASC'],
                        ['label' => 'Giảm dần (DESC)', 'value' => 'DESC'],
                    ],
                ];
            }
            $db->table('report_definitions')->where('id', $def->id)->update([
                'parameter_ui_schema' => json_encode($ui, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);
        }
    }

    private function updateDailySummary($db): void
    {
        $db->unprepared('DROP PROCEDURE IF EXISTS rpt_daily_summary');
        $db->unprepared(<<<'SQL'
CREATE PROCEDURE `rpt_daily_summary`(IN p_date DATE)
    READS SQL DATA
BEGIN
    DECLARE v_date DATE DEFAULT COALESCE(p_date, CURRENT_DATE());
    DECLARE v_month_start DATE;
    DECLARE v_total_day DECIMAL(15,2) DEFAULT 0;
    DECLARE v_total_month DECIMAL(15,2) DEFAULT 0;
    DECLARE v_room_day DECIMAL(15,2) DEFAULT 0;
    DECLARE v_room_month DECIMAL(15,2) DEFAULT 0;
    DECLARE v_fb_day DECIMAL(15,2) DEFAULT 0;
    DECLARE v_fb_month DECIMAL(15,2) DEFAULT 0;
    DECLARE v_mb_day DECIMAL(15,2) DEFAULT 0;
    DECLARE v_mb_month DECIMAL(15,2) DEFAULT 0;
    DECLARE v_la_day DECIMAL(15,2) DEFAULT 0;
    DECLARE v_la_month DECIMAL(15,2) DEFAULT 0;
    DECLARE v_transport_day DECIMAL(15,2) DEFAULT 0;
    DECLARE v_transport_month DECIMAL(15,2) DEFAULT 0;
    DECLARE v_conference_day DECIMAL(15,2) DEFAULT 0;
    DECLARE v_conference_month DECIMAL(15,2) DEFAULT 0;
    DECLARE v_vpth_day DECIMAL(15,2) DEFAULT 0;
    DECLARE v_vpth_month DECIMAL(15,2) DEFAULT 0;
    DECLARE v_shop_day DECIMAL(15,2) DEFAULT 0;
    DECLARE v_shop_month DECIMAL(15,2) DEFAULT 0;
    DECLARE v_other_day DECIMAL(15,2) DEFAULT 0;
    DECLARE v_other_month DECIMAL(15,2) DEFAULT 0;
    DECLARE v_inhouse INT DEFAULT 0;
    DECLARE v_inhouse_daily INT DEFAULT 0;
    DECLARE v_checkin INT DEFAULT 0;
    DECLARE v_checkout INT DEFAULT 0;
    DECLARE v_foc_day INT DEFAULT 0;
    DECLARE v_foc_month INT DEFAULT 0;
    DECLARE v_room_available INT DEFAULT 0;
    DECLARE v_occ DECIMAL(15,2) DEFAULT 0;
    DECLARE v_adr DECIMAL(15,2) DEFAULT 0;
    DECLARE v_revenue_list TEXT DEFAULT 'BC,BD,BF,EB,EI,EP,ER,LO,RM,TB,DN,GN,HN,HT,LH,MR,MS,NB,TO,WS';
    DECLARE v_fb_list TEXT DEFAULT 'FB,OT,RB,RF';
    DECLARE v_conference_list TEXT DEFAULT '';
    DECLARE v_minibar_list TEXT DEFAULT 'MB';
    DECLARE v_laundry_list TEXT DEFAULT 'LA';
    DECLARE v_transport_list TEXT DEFAULT 'PU,DO';
    DECLARE v_vpth_list TEXT DEFAULT '';
    DECLARE v_shop_list TEXT DEFAULT '';
    DECLARE v_include_others TINYINT DEFAULT 0;

    SET v_month_start = DATE_FORMAT(v_date, '%Y-%m-01');
    SELECT COALESCE(NULLIF(MAX(CASE WHEN LOWER(name) = 'revenue' THEN value END), ''), v_revenue_list),
           COALESCE(NULLIF(MAX(CASE WHEN LOWER(name) = 'fbrevenue' THEN value END), ''), v_fb_list),
           COALESCE(NULLIF(MAX(CASE WHEN LOWER(name) = 'conferencerevenue' THEN value END), ''), v_conference_list),
           COALESCE(NULLIF(MAX(CASE WHEN LOWER(name) = 'minibarrevenue' THEN value END), ''), v_minibar_list),
           COALESCE(NULLIF(MAX(CASE WHEN LOWER(name) = 'laundryrevenue' THEN value END), ''), v_laundry_list),
           COALESCE(NULLIF(MAX(CASE WHEN LOWER(name) = 'transportationrevenue' THEN value END), ''), v_transport_list),
           COALESCE(NULLIF(MAX(CASE WHEN LOWER(name) IN ('vpthrevenue', 'officerevenue') THEN value END), ''), v_vpth_list),
           COALESCE(NULLIF(MAX(CASE WHEN LOWER(name) = 'shoprevenue' THEN value END), ''), v_shop_list),
           COALESCE(MAX(CASE WHEN LOWER(name) = 'averageroomrateincludedothersroomrevenue' THEN CAST(value AS UNSIGNED) END), 0)
      INTO v_revenue_list, v_fb_list, v_conference_list, v_minibar_list, v_laundry_list,
           v_transport_list, v_vpth_list, v_shop_list, v_include_others
      FROM hotel_configs;

    SELECT COALESCE(SUM(CASE WHEN DATE(Date) = v_date THEN Amount ELSE 0 END), 0),
           COALESCE(SUM(Amount), 0),
           COALESCE(SUM(CASE WHEN DATE(Date) = v_date AND FIND_IN_SET(ServiceId, REPLACE(v_revenue_list, ' ', '')) > 0 THEN Amount ELSE 0 END), 0),
           COALESCE(SUM(CASE WHEN DATE(Date) BETWEEN v_month_start AND v_date AND FIND_IN_SET(ServiceId, REPLACE(v_revenue_list, ' ', '')) > 0 THEN Amount ELSE 0 END), 0),
           COALESCE(SUM(CASE WHEN DATE(Date) = v_date AND (DepartmentId = 'FB' OR FIND_IN_SET(ServiceId, REPLACE(v_fb_list, ' ', '')) > 0) THEN Amount ELSE 0 END), 0),
           COALESCE(SUM(CASE WHEN DATE(Date) BETWEEN v_month_start AND v_date AND (DepartmentId = 'FB' OR FIND_IN_SET(ServiceId, REPLACE(v_fb_list, ' ', '')) > 0) THEN Amount ELSE 0 END), 0),
           COALESCE(SUM(CASE WHEN DATE(Date) = v_date AND FIND_IN_SET(ServiceId, REPLACE(v_minibar_list, ' ', '')) > 0 THEN Amount ELSE 0 END), 0),
           COALESCE(SUM(CASE WHEN DATE(Date) BETWEEN v_month_start AND v_date AND FIND_IN_SET(ServiceId, REPLACE(v_minibar_list, ' ', '')) > 0 THEN Amount ELSE 0 END), 0),
           COALESCE(SUM(CASE WHEN DATE(Date) = v_date AND FIND_IN_SET(ServiceId, REPLACE(v_laundry_list, ' ', '')) > 0 THEN Amount ELSE 0 END), 0),
           COALESCE(SUM(CASE WHEN DATE(Date) BETWEEN v_month_start AND v_date AND FIND_IN_SET(ServiceId, REPLACE(v_laundry_list, ' ', '')) > 0 THEN Amount ELSE 0 END), 0),
           COALESCE(SUM(CASE WHEN DATE(Date) = v_date AND FIND_IN_SET(ServiceId, REPLACE(v_transport_list, ' ', '')) > 0 THEN Amount ELSE 0 END), 0),
           COALESCE(SUM(CASE WHEN DATE(Date) BETWEEN v_month_start AND v_date AND FIND_IN_SET(ServiceId, REPLACE(v_transport_list, ' ', '')) > 0 THEN Amount ELSE 0 END), 0),
           COALESCE(SUM(CASE WHEN DATE(Date) = v_date AND FIND_IN_SET(ServiceId, REPLACE(v_conference_list, ' ', '')) > 0 THEN Amount ELSE 0 END), 0),
           COALESCE(SUM(CASE WHEN DATE(Date) BETWEEN v_month_start AND v_date AND FIND_IN_SET(ServiceId, REPLACE(v_conference_list, ' ', '')) > 0 THEN Amount ELSE 0 END), 0),
           COALESCE(SUM(CASE WHEN DATE(Date) = v_date AND FIND_IN_SET(ServiceId, REPLACE(v_vpth_list, ' ', '')) > 0 THEN Amount ELSE 0 END), 0),
           COALESCE(SUM(CASE WHEN DATE(Date) BETWEEN v_month_start AND v_date AND FIND_IN_SET(ServiceId, REPLACE(v_vpth_list, ' ', '')) > 0 THEN Amount ELSE 0 END), 0),
           COALESCE(SUM(CASE WHEN DATE(Date) = v_date AND FIND_IN_SET(ServiceId, REPLACE(v_shop_list, ' ', '')) > 0 THEN Amount ELSE 0 END), 0),
           COALESCE(SUM(CASE WHEN DATE(Date) BETWEEN v_month_start AND v_date AND FIND_IN_SET(ServiceId, REPLACE(v_shop_list, ' ', '')) > 0 THEN Amount ELSE 0 END), 0),
           COALESCE(SUM(CASE WHEN DATE(Date) = v_date AND FIND_IN_SET(ServiceId, REPLACE(v_revenue_list, ' ', '')) = 0 AND FIND_IN_SET(ServiceId, REPLACE(v_fb_list, ' ', '')) = 0 AND FIND_IN_SET(ServiceId, REPLACE(v_conference_list, ' ', '')) = 0 AND FIND_IN_SET(ServiceId, REPLACE(v_minibar_list, ' ', '')) = 0 AND FIND_IN_SET(ServiceId, REPLACE(v_laundry_list, ' ', '')) = 0 AND FIND_IN_SET(ServiceId, REPLACE(v_transport_list, ' ', '')) = 0 AND FIND_IN_SET(ServiceId, REPLACE(v_vpth_list, ' ', '')) = 0 AND FIND_IN_SET(ServiceId, REPLACE(v_shop_list, ' ', '')) = 0 AND COALESCE(DepartmentId, '') <> 'FB' THEN Amount ELSE 0 END), 0),
           COALESCE(SUM(CASE WHEN DATE(Date) BETWEEN v_month_start AND v_date AND FIND_IN_SET(ServiceId, REPLACE(v_revenue_list, ' ', '')) = 0 AND FIND_IN_SET(ServiceId, REPLACE(v_fb_list, ' ', '')) = 0 AND FIND_IN_SET(ServiceId, REPLACE(v_conference_list, ' ', '')) = 0 AND FIND_IN_SET(ServiceId, REPLACE(v_minibar_list, ' ', '')) = 0 AND FIND_IN_SET(ServiceId, REPLACE(v_laundry_list, ' ', '')) = 0 AND FIND_IN_SET(ServiceId, REPLACE(v_transport_list, ' ', '')) = 0 AND FIND_IN_SET(ServiceId, REPLACE(v_vpth_list, ' ', '')) = 0 AND FIND_IN_SET(ServiceId, REPLACE(v_shop_list, ' ', '')) = 0 AND COALESCE(DepartmentId, '') <> 'FB' THEN Amount ELSE 0 END), 0)
      INTO v_total_day, v_total_month, v_room_day, v_room_month, v_fb_day, v_fb_month,
           v_mb_day, v_mb_month, v_la_day, v_la_month, v_transport_day, v_transport_month,
           v_conference_day, v_conference_month, v_vpth_day, v_vpth_month,
           v_shop_day, v_shop_month, v_other_day, v_other_month
      FROM service_bills
     WHERE COALESCE(Edit, 0) = 0 AND COALESCE(Status, 1) <> 3
       AND DATE(Date) BETWEEN v_month_start AND v_date;

    SELECT COUNT(*) INTO v_checkin
      FROM booking_rooms br
      LEFT JOIN bookings b ON b.id = br.booking_id
      LEFT JOIN registration_statuses rs ON rs.id = b.registration_status_id
     WHERE COALESCE(br.actual_arrival_date, br.arrival_date) = v_date
       AND br.status IN (0,1,2)
       AND COALESCE(rs.is_availability, 1) = 1
       AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%');

    SELECT COUNT(*) INTO v_checkout
      FROM booking_rooms br
      LEFT JOIN bookings b ON b.id = br.booking_id
      LEFT JOIN registration_statuses rs ON rs.id = b.registration_status_id
     WHERE br.departure_date = v_date
       AND br.status IN (0,1,2)
       AND COALESCE(rs.is_availability, 1) = 1
       AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%');

    SELECT COUNT(DISTINCT br.id) INTO v_inhouse
      FROM service_bills sb
      INNER JOIN room_night_bills rnb ON rnb.bill_id = sb.Ma AND rnb.is_room_night = 1 AND rnb.date = v_date
      INNER JOIN booking_rooms br ON br.id = sb.RentalRoomId1
      LEFT JOIN bookings b ON b.id = br.booking_id
      LEFT JOIN registration_statuses rs ON rs.id = b.registration_status_id
     WHERE sb.ServiceId = 'RM' AND COALESCE(sb.Edit, 0) = 0
       AND COALESCE(rs.is_availability, 1) = 1;

    SELECT COUNT(*) INTO v_inhouse_daily
      FROM booking_rooms br
      LEFT JOIN bookings b ON b.id = br.booking_id
      LEFT JOIN registration_statuses rs ON rs.id = b.registration_status_id
     WHERE br.status = 1
       AND v_date >= br.arrival_date AND v_date < br.departure_date
       AND COALESCE(rs.is_availability, 1) = 1
       AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%');

    SELECT COUNT(*) INTO v_foc_day
      FROM service_bills sb
      INNER JOIN room_night_bills rnb ON rnb.bill_id = sb.Ma AND rnb.is_room_night = 1
      LEFT JOIN booking_rooms br ON br.id = sb.RentalRoomId1
      LEFT JOIN bookings b ON b.id = br.booking_id
      LEFT JOIN registration_statuses rs ON rs.id = b.registration_status_id
     WHERE sb.ServiceId = 'RM' AND COALESCE(sb.Edit, 0) = 0 AND rnb.date = v_date
       AND COALESCE(rs.is_availability, 1) = 1
       AND (rnb.rate_code = 'FOC' OR (COALESCE(rnb.rate, 0) = 0 AND COALESCE(rnb.rate_code, '') <> 'HU'));

    SELECT COUNT(*) INTO v_foc_month
      FROM service_bills sb
      INNER JOIN room_night_bills rnb ON rnb.bill_id = sb.Ma AND rnb.is_room_night = 1
      LEFT JOIN booking_rooms br ON br.id = sb.RentalRoomId1
      LEFT JOIN bookings b ON b.id = br.booking_id
      LEFT JOIN registration_statuses rs ON rs.id = b.registration_status_id
     WHERE sb.ServiceId = 'RM' AND COALESCE(sb.Edit, 0) = 0 AND rnb.date BETWEEN v_month_start AND v_date
       AND COALESCE(rs.is_availability, 1) = 1
       AND (rnb.rate_code = 'FOC' OR (COALESCE(rnb.rate, 0) = 0 AND COALESCE(rnb.rate_code, '') <> 'HU'));

    SELECT COUNT(*) INTO v_room_available FROM rooms WHERE COALESCE(is_internal, 0) = 0;
    SET v_room_available = GREATEST(v_room_available - (
        SELECT COUNT(DISTINCT room_number) FROM room_locks
         WHERE lock_type IN ('OOO','OOS') AND is_active IN (1,2)
           AND start_date <= CONCAT(v_date, ' 23:59:59') AND end_date >= CONCAT(v_date, ' 00:00:00')
    ), 0);
    SET v_occ = CASE WHEN v_room_available > 0 THEN ROUND(v_inhouse * 100 / v_room_available, 2) ELSE 0 END;
    SET v_adr = CASE WHEN v_inhouse > 0 THEN ROUND(v_room_day / v_inhouse, 0) ELSE 0 END;

    SELECT * FROM (
        SELECT '1-1' AS SortOrder, 1 AS GroupIndex, 'Tổng doanh thu' AS Content, v_total_day AS DateAmount, v_total_month AS MonthAmount, NULL AS PlanAmount, NULL AS Rate, 1 AS IsBold, '' AS CustomText
        UNION ALL SELECT '1-2',1,'Doanh thu phòng',v_room_day,v_room_month,NULL,NULL,0,''
        UNION ALL SELECT '1-3',1,'Doanh thu nhà hàng',v_fb_day,v_fb_month,NULL,NULL,0,''
        UNION ALL SELECT '1-4',1,'Doanh thu hội nghị',v_conference_day,v_conference_month,NULL,NULL,0,''
        UNION ALL SELECT '1-5',1,'Doanh thu Minibar',v_mb_day,v_mb_month,NULL,NULL,0,''
        UNION ALL SELECT '1-6',1,'Doanh thu VPTH',v_vpth_day,v_vpth_month,NULL,NULL,0,''
        UNION ALL SELECT '1-7',1,'Doanh thu giặt ủi',v_la_day,v_la_month,NULL,NULL,0,''
        UNION ALL SELECT '1-8',1,'Doanh thu shop',v_shop_day,v_shop_month,NULL,NULL,0,''
        UNION ALL SELECT '1-9',1,'Doanh thu vận chuyển',v_transport_day,v_transport_month,NULL,NULL,0,''
        UNION ALL SELECT '1-10',1,'Doanh thu dịch vụ khác',v_other_day,v_other_month,NULL,NULL,0,''
        UNION ALL SELECT '1-11',1,'FOC',v_foc_day,v_foc_month,NULL,NULL,0,''
        UNION ALL SELECT '2-1',2,'Hoạt động khách sạn',NULL,NULL,NULL,NULL,1,''
        UNION ALL SELECT '2-2',2,'Số phòng In house',v_inhouse_daily,NULL,NULL,NULL,0,''
        UNION ALL SELECT '2-3',2,'Check in',v_checkin,NULL,NULL,NULL,0,''
        UNION ALL SELECT '2-4',2,'Check out',v_checkout,NULL,NULL,NULL,0,''
        UNION ALL SELECT '2-5',2,'Số phòng ở cuối ngày',v_inhouse,NULL,NULL,NULL,0,''
        UNION ALL SELECT '3-1',3,'Công suất phòng (OCC)/%',v_occ,NULL,NULL,NULL,1,CONCAT(v_occ,'%')
        UNION ALL SELECT '4-1',4,'Giá phòng bình quân (ADR)',v_adr,NULL,NULL,NULL,1,''
        UNION ALL SELECT '5-1',5,'Ý kiến khách hàng',NULL,NULL,NULL,NULL,1,''
        UNION ALL SELECT '6-1',6,'Tình trạng cơ sở vật chất',NULL,NULL,NULL,NULL,1,''
        UNION ALL SELECT '6-2',6,'Tình trạng cơ sở vật chất',1,NULL,NULL,NULL,1,''
        UNION ALL SELECT '7-1',7,'Đề xuất',NULL,NULL,NULL,NULL,1,''
    ) AS result_rows ORDER BY GroupIndex, CAST(SUBSTRING_INDEX(SortOrder, '-', -1) AS UNSIGNED);
END
SQL);
    }
};
