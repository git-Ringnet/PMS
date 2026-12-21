<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        $now = now();

        $this->updateReceptionRevenueArmy($now);
        $this->updateSummaryServiceInvoices($now);
        $this->updateUnpaidServiceBills($now);
        $this->updateTwoPeriodRevenue($now);
    }

    private function updateReceptionRevenueArmy($now): void
    {
        DB::unprepared('DROP PROCEDURE IF EXISTS `rpt_reception_revenue_army`');
        DB::unprepared(<<<'SQL'
CREATE PROCEDURE rpt_reception_revenue_army(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_user VARCHAR(50),
    IN p_service VARCHAR(1000)
)
READS SQL DATA
BEGIN
    DECLARE v_room_codes VARCHAR(500) DEFAULT 'RM';
    DECLARE v_laundry_codes VARCHAR(500) DEFAULT 'LA';

    SELECT COALESCE(NULLIF(TRIM(MAX(CASE WHEN LOWER(name) = 'forevenuereport_roomrevenue' THEN value END)), ''), 'RM'),
           COALESCE(NULLIF(TRIM(MAX(CASE WHEN LOWER(name) = 'forevenuereport_laundryrevenue' THEN value END)), ''), 'LA')
      INTO v_room_codes, v_laundry_codes
    FROM hotel_configs;

    WITH detail_totals AS (
        SELECT
            d.BillServiceId,
            SUM(COALESCE(d.OriginalAmount, d.DetailBillOriginalAmount, d.OriginalRate * COALESCE(d.Quantity, 1), 0)) AS OriginalRate,
            SUM(COALESCE(d.ServiceChargeAmount, 0)) AS ServiceChargeAmount,
            SUM(COALESCE(d.SpecialTaxAmount, 0)) AS SpecialTaxAmount,
            SUM(COALESCE(d.TaxAmount, 0)) AS TaxAmount
        FROM service_bill_details AS d
        GROUP BY d.BillServiceId
    ),
    payment_descriptions AS (
        SELECT
            p.payment_id AS PaymentID,
            GROUP_CONCAT(DISTINCT NULLIF(TRIM(p.payment_method_id), '') ORDER BY p.payment_method_id SEPARATOR ',') AS PaymentMethod,
            GROUP_CONCAT(DISTINCT NULLIF(TRIM(p.description), '') ORDER BY p.description SEPARATOR ',') AS Description
        FROM payments AS p
        WHERE p.payment_id IS NOT NULL
          AND COALESCE(p.edit_flag, 0) = 0
        GROUP BY p.payment_id
    ),
    source_rows AS (
        SELECT
            sb.Ma,
            sb.Date AS RawDate,
            sb.OpenTime,
            sb.Guest,
            sb.DepartmentId,
            sb.ServiceId,
            sb.DescriptionServive,
            COALESCE(sb.TotalAmount0, sb.Amount, 0) AS Amount,
            CASE
                WHEN COALESCE(sb.ServiceCharge, 0) > 0 OR COALESCE(sb.SpecialTax, 0) > 0 OR COALESCE(sb.Tax, 0) > 0
                    THEN COALESCE(sb.ServiceCharge, 0)
                ELSE COALESCE(hs_service.service_charge, hs_outlet.service_charge, 0)
            END AS ServiceCharge,
            CASE
                WHEN COALESCE(sb.ServiceCharge, 0) > 0 OR COALESCE(sb.SpecialTax, 0) > 0 OR COALESCE(sb.Tax, 0) > 0
                    THEN COALESCE(sb.SpecialTax, 0)
                ELSE COALESCE(hs_service.special_tax, hs_outlet.special_tax, 0)
            END AS SpecialTax,
            CASE
                WHEN COALESCE(sb.ServiceCharge, 0) > 0 OR COALESCE(sb.SpecialTax, 0) > 0 OR COALESCE(sb.Tax, 0) > 0
                    THEN COALESCE(sb.Tax, 0)
                ELSE COALESCE(hs_service.tax, hs_outlet.tax, 0)
            END AS Tax,
            sb.PaymentId,
            sb.RegisterID2,
            sb.RegisterId1,
            sb.Username,
            COALESCE(br.room_number, '') AS Room,
            COALESCE(br.arrival_date, b.arrival_date) AS RawArrivalDate,
            COALESCE(br.departure_date, b.departure_date) AS RawDepartureDate,
            b.id AS BookingId,
            COALESCE(c.name, '') AS Company,
            COALESCE(hs.prefix_booking_id, '') AS BookingPrefix,
            COALESCE(hs_service.name, hs_outlet.name, sb.ServiceId) AS FirstNameService,
            CASE
                WHEN FIND_IN_SET(sb.ServiceId, REPLACE(v_room_codes, ' ', '')) > 0 THEN 'RoomRevenue'
                WHEN FIND_IN_SET(sb.ServiceId, REPLACE(v_laundry_codes, ' ', '')) > 0 THEN 'LaundryRevenue'
                ELSE 'ServiceRevenue'
            END AS DisplayName,
            CASE
                WHEN FIND_IN_SET(sb.ServiceId, REPLACE(v_room_codes, ' ', '')) > 0 THEN 'Room Revenue'
                WHEN FIND_IN_SET(sb.ServiceId, REPLACE(v_laundry_codes, ' ', '')) > 0 THEN 'Laundry Revenue'
                ELSE 'Service Revenue'
            END AS Name,
            CASE
                WHEN FIND_IN_SET(sb.ServiceId, REPLACE(v_room_codes, ' ', '')) > 0 THEN 'Doanh Thu Phòng'
                WHEN FIND_IN_SET(sb.ServiceId, REPLACE(v_laundry_codes, ' ', '')) > 0 THEN 'Doanh Thu Giặt Ủi'
                ELSE 'Doanh Thu Dịch Vụ'
            END AS NameVI,
            dt.OriginalRate AS DetailOriginalRate,
            dt.ServiceChargeAmount AS DetailServiceChargeAmount,
            dt.SpecialTaxAmount AS DetailSpecialTaxAmount,
            dt.TaxAmount AS DetailTaxAmount,
            COALESCE(pay.PaymentMethod, '') AS PaymentMethod,
            COALESCE(pay.Description, '') AS Description
        FROM service_bills AS sb
        LEFT JOIN booking_rooms AS br
            ON br.id = COALESCE(
                NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0'),
                NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0')
            )
        LEFT JOIN bookings AS b
            ON b.id = COALESCE(NULLIF(sb.RegisterID2, 0), br.booking_id, NULLIF(sb.RegisterId1, 0))
        LEFT JOIN companies AS c
            ON c.id = COALESCE(b.company_id, sb.CompanyId2)
        LEFT JOIN hotel_settings AS hs
            ON hs.id = (SELECT MIN(setting.id) FROM hotel_settings AS setting)
        LEFT JOIN hotel_services AS hs_service
            ON hs_service.code = sb.ServiceId
        LEFT JOIN hotel_services AS hs_outlet
            ON hs_outlet.code = sb.Outlet
        LEFT JOIN detail_totals AS dt
            ON dt.BillServiceId = sb.Ma
        LEFT JOIN payment_descriptions AS pay
            ON pay.PaymentID = sb.PaymentId
        WHERE COALESCE(sb.Edit, 0) = 0
          AND sb.DepartmentId IN ('FO', 'HK')
          AND sb.Date >= p_from_date
          AND sb.Date < DATE_ADD(p_to_date, INTERVAL 1 DAY)
          AND (COALESCE(TRIM(p_user), '') = '' OR sb.Username = TRIM(p_user))
          AND (
              COALESCE(TRIM(p_service), '') = ''
              OR FIND_IN_SET(UPPER(sb.ServiceId), UPPER(REPLACE(TRIM(p_service), ' ', ''))) > 0
          )
    ),
    rated_rows AS (
        SELECT
            sr.*,
            (1 + sr.ServiceCharge / 100.0) * (1 + sr.SpecialTax / 100.0) * (1 + sr.Tax / 100.0) AS TaxFactor,
            CASE WHEN COALESCE(sr.DetailTaxAmount, 0) > 0 OR COALESCE(sr.DetailServiceChargeAmount, 0) > 0 OR COALESCE(sr.DetailSpecialTaxAmount, 0) > 0 THEN 1 ELSE 0 END AS HasDetailTax
        FROM source_rows AS sr
    )
    SELECT
        CONCAT(BookingPrefix, COALESCE(NULLIF(RegisterID2, 0), BookingId, '')) AS BookingId,
        DATE_FORMAT(RawDate, '%d/%m/%Y') AS Date,
        Room,
        DATE_FORMAT(RawArrivalDate, '%d/%m/%Y') AS ArrivalDate,
        DATE_FORMAT(RawDepartureDate, '%d/%m/%Y') AS DepartureDate,
        COALESCE(Guest, '') AS GuestName,
        COALESCE(DescriptionServive, '') AS DescriptionServive,
        ROUND(CASE WHEN HasDetailTax = 1 THEN DetailOriginalRate ELSE Amount / NULLIF(TaxFactor, 0) END, 2) AS OriginalRate,
        ROUND(CASE WHEN HasDetailTax = 1 THEN DetailServiceChargeAmount ELSE (Amount / NULLIF(TaxFactor, 0)) * (ServiceCharge / 100.0) END, 2) AS ServiceChargeAmount,
        ROUND(CASE WHEN HasDetailTax = 1 THEN DetailSpecialTaxAmount ELSE ((Amount / NULLIF(TaxFactor, 0)) * (1 + ServiceCharge / 100.0)) * (SpecialTax / 100.0) END, 2) AS SpecialTaxAmount,
        ROUND(CASE WHEN HasDetailTax = 1 THEN DetailTaxAmount ELSE Amount * Tax / NULLIF(100.0 + Tax, 0) END, 2) AS TaxAmount,
        Amount,
        PaymentMethod,
        Company,
        COALESCE(OpenTime, '') AS OpenTime,
        Description,
        DisplayName,
        ServiceId,
        FirstNameService,
        Name,
        NameVI
    FROM rated_rows
    ORDER BY
        CASE DisplayName WHEN 'RoomRevenue' THEN 1 WHEN 'LaundryRevenue' THEN 2 ELSE 3 END ASC,
        ServiceId ASC,
        RawDate ASC,
        Ma ASC;
END
SQL);

        $uiSchema = [
            ['name' => 'p_from_date', 'label' => 'Ngày', 'control' => 'date-range', 'range_end_parameter' => 'p_to_date', 'default' => '$today', 'required' => true],
            ['name' => 'p_to_date', 'label' => 'Đến ngày', 'control' => 'hidden', 'default' => '$today', 'required' => true],
            ['name' => 'p_service', 'label' => 'Dịch vụ', 'control' => 'multi-select', 'default' => [], 'required' => false, 'options_source' => 'hotel-services', 'empty_label' => '-- Tất cả --'],
            ['name' => 'p_user', 'label' => 'Người dùng', 'control' => 'select', 'default' => '', 'required' => false, 'options_source' => 'users'],
        ];
        DB::table('report_definitions')->where('code', 'RECEPTION_REVENUE_ARMY')->update([
            'parameter_ui_schema' => json_encode($uiSchema, JSON_UNESCAPED_UNICODE),
            'updated_at' => $now,
        ]);

        $this->syncTemplates('RECEPTION_REVENUE_ARMY', 'RECEPTION_REVENUE_ARMY_REFERENCE', database_path('report_templates/reception_revenue_army_reference.php'), $now);
    }

    private function updateSummaryServiceInvoices($now): void
    {
        DB::unprepared('DROP PROCEDURE IF EXISTS `rpt_summary_service_invoices`');
        DB::unprepared(<<<'SQL'
CREATE PROCEDURE rpt_summary_service_invoices(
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
        SELECT booking_id, MAX(room_number) AS room_number, MAX(id) AS room_id
        FROM booking_rooms
        WHERE deleted_at IS NULL AND COALESCE(status, 0) IN (0, 1, 2)
        GROUP BY booking_id
        HAVING COUNT(*) = 1
    ),
    room_primary_guests AS (
        SELECT brg.booking_room_id,
               SUBSTRING_INDEX(
                   GROUP_CONCAT(g.full_name ORDER BY COALESCE(brg.is_primary, 0) DESC, brg.id ASC SEPARATOR '||'),
                   '||', 1
               ) AS guest_name
        FROM booking_room_guests AS brg
        INNER JOIN guests AS g ON g.id = brg.guest_id
        WHERE COALESCE(TRIM(g.full_name), '') <> ''
        GROUP BY brg.booking_room_id
    ),
    detail_agg AS (
        SELECT
            d.BillServiceId,
            GROUP_CONCAT(
                CASE
                    WHEN COALESCE(TRIM(d.DescriptionServive), '') <> ''
                        THEN CONCAT(
                            TRIM(d.DescriptionServive),
                            CASE WHEN COALESCE(d.Quantity, 1) > 1
                                THEN CONCAT(' (SL: ', TRIM(TRAILING '.' FROM TRIM(TRAILING '0' FROM CAST(d.Quantity AS CHAR))), ')')
                                ELSE ''
                            END
                        )
                    ELSE NULL
                END
                ORDER BY d.Ma ASC
                SEPARATOR ', '
            ) AS ItemsText,
            SUM(COALESCE(d.OriginalAmount, d.DetailBillOriginalAmount, d.OriginalRate * COALESCE(d.Quantity, 1), 0)) AS DetailOriginalRate,
            SUM(COALESCE(d.ServiceChargeAmount, 0)) AS DetailServiceChargeAmount,
            SUM(COALESCE(d.TaxAmount, 0)) AS DetailTaxAmount
        FROM service_bill_details AS d
        GROUP BY d.BillServiceId
    ),
    pay_agg AS (
        SELECT
            CAST(p.payment_id AS CHAR) AS PaymentKey,
            GROUP_CONCAT(DISTINCT NULLIF(TRIM(p.payment_method_id), '') ORDER BY p.payment_method_id SEPARATOR ',') AS PaymentMethod,
            GROUP_CONCAT(DISTINCT NULLIF(TRIM(p.description), '') ORDER BY p.description SEPARATOR ', ') AS PayDescription
        FROM payments AS p
        WHERE p.payment_id IS NOT NULL
          AND COALESCE(p.edit_flag, 0) = 0
        GROUP BY CAST(p.payment_id AS CHAR)
    ),
    base AS (
        SELECT
            sb.Ma,
            sb.Date AS RawDate,
            DATE(sb.Date) AS DateSort,
            CASE
                WHEN COALESCE(NULLIF(sb.RegisterID2, 0), br.booking_id) IS NOT NULL
                    THEN CONCAT(v_division, CAST(COALESCE(NULLIF(sb.RegisterID2, 0), br.booking_id) AS CHAR))
                ELSE COALESCE(NULLIF(b.external_booking_code, ''), '')
            END AS BookingCode,
            COALESCE(br.id, CASE WHEN NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0') IS NULL AND NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0') IS NULL THEN srb.room_id ELSE NULL END) AS CheckoutRoomId,
            COALESCE(
                NULLIF(br.room_number, ''),
                CASE
                    WHEN NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0') IS NULL
                     AND NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0') IS NULL
                        THEN srb.room_number
                    ELSE NULL
                END,
                ''
            ) AS RoomNumber,
            DATE_FORMAT(COALESCE(br.arrival_date, b.arrival_date), '%d/%m/%Y') AS ArrivalDate,
            DATE_FORMAT(COALESCE(br.departure_date, b.departure_date), '%d/%m/%Y') AS DepartureDate,
            CASE
                WHEN br.id IS NOT NULL THEN COALESCE(NULLIF(TRIM(k.full_name), ''), NULLIF(TRIM(rpg.guest_name), ''), NULLIF(TRIM(sb.Guest), ''), NULLIF(TRIM(b.booking_name), ''), '')
                ELSE COALESCE(NULLIF(TRIM(b.booking_name), ''), NULLIF(TRIM(sb.Guest), ''), '')
            END AS GuestName,
            COALESCE(NULLIF(TRIM(hs.name), ''), NULLIF(TRIM(hs_out.name), ''), sb.ServiceId) AS ServiceName,
            CASE
                WHEN (sb.DepartmentId = 'HK' OR sb.ServiceId IN ('MB', 'MN', 'LA', 'BR'))
                 AND NULLIF(TRIM(da.ItemsText), '') IS NOT NULL
                 AND (
                     NULLIF(TRIM(sb.DescriptionServive), '') IS NULL
                     OR LOWER(TRIM(sb.DescriptionServive)) IN ('minibar', 'giặt ủi', 'giặt là', 'hàng đền bù', 'laundry', 'broken', 'breakage', 'amenity')
                 )
                    THEN CONCAT(COALESCE(NULLIF(TRIM(sb.DescriptionServive), ''), COALESCE(hs.name, sb.ServiceId)), ' (', da.ItemsText, ')')
                ELSE COALESCE(NULLIF(TRIM(sb.DescriptionServive), ''), NULLIF(TRIM(da.ItemsText), ''), NULLIF(TRIM(hs.name), ''), sb.ServiceId)
            END AS Description,
            CAST(COALESCE(sb.TotalAmount0, sb.Amount, 0) AS DECIMAL(15,2)) AS Amount,
            CASE
                WHEN COALESCE(da.DetailTaxAmount, 0) > 0 OR COALESCE(da.DetailServiceChargeAmount, 0) > 0
                    THEN ROUND(da.DetailOriginalRate, 2)
                ELSE ROUND(
                    COALESCE(sb.TotalAmount0, sb.Amount, 0)
                    / NULLIF(
                        (1 + COALESCE(NULLIF(sb.ServiceCharge, 0), hs.service_charge, hs_out.service_charge, 0) / 100.0)
                        * (1 + COALESCE(NULLIF(sb.SpecialTax, 0), hs.special_tax, hs_out.special_tax, 0) / 100.0)
                        * (1 + COALESCE(NULLIF(sb.Tax, 0), hs.tax, hs_out.tax, 0) / 100.0),
                        0
                    ),
                    2
                )
            END AS OriginalRate,
            CASE
                WHEN COALESCE(da.DetailTaxAmount, 0) > 0 OR COALESCE(da.DetailServiceChargeAmount, 0) > 0
                    THEN ROUND(da.DetailServiceChargeAmount, 2)
                ELSE ROUND(
                    (
                        COALESCE(sb.TotalAmount0, sb.Amount, 0)
                        / NULLIF(
                            (1 + COALESCE(NULLIF(sb.ServiceCharge, 0), hs.service_charge, hs_out.service_charge, 0) / 100.0)
                            * (1 + COALESCE(NULLIF(sb.SpecialTax, 0), hs.special_tax, hs_out.special_tax, 0) / 100.0)
                            * (1 + COALESCE(NULLIF(sb.Tax, 0), hs.tax, hs_out.tax, 0) / 100.0),
                            0
                        )
                    ) * (COALESCE(NULLIF(sb.ServiceCharge, 0), hs.service_charge, hs_out.service_charge, 0) / 100.0),
                    2
                )
            END AS ServiceChargeAmount,
            CASE
                WHEN COALESCE(da.DetailTaxAmount, 0) > 0 OR COALESCE(da.DetailServiceChargeAmount, 0) > 0
                    THEN ROUND(da.DetailTaxAmount, 2)
                ELSE ROUND(
                    COALESCE(sb.TotalAmount0, sb.Amount, 0)
                    * COALESCE(NULLIF(sb.Tax, 0), hs.tax, hs_out.tax, 0)
                    / NULLIF(100.0 + COALESCE(NULLIF(sb.Tax, 0), hs.tax, hs_out.tax, 0), 0),
                    2
                )
            END AS TaxAmount,
            COALESCE(pa.PaymentMethod, NULLIF(TRIM(pay.payment_method_id), ''), '') AS PaymentMethod,
            COALESCE(NULLIF(TRIM(c.name), ''), 'KHÁCH LẺ') AS CompanyName,
            COALESCE(NULLIF(TRIM(sb.OpenTime), ''), DATE_FORMAT(sb.Date, '%H:%i')) AS OpenTime,
            DATE_FORMAT(COALESCE(sb.CreatedDate, sb.created_at, sb.Date), '%d/%m/%Y %H:%i') AS CreatedAt,
            COALESCE(NULLIF(TRIM(sb.Pack3), ''), NULLIF(TRIM(pa.PayDescription), ''), '') AS Note,
            sb.ServiceId AS ServiceCode,
            CASE
                WHEN sb.ServiceId IN ('BC','BD','BF','EB','EI','EP','ER','LO','RM','TB','DN','GN','HN','HT','LH','MR','MS','NB','TO','WS') THEN 'Doanh Thu Phòng'
                WHEN COALESCE(sb.DepartmentId, '') = 'FB' OR sb.ServiceId IN ('FB','OT','RB','RF') THEN 'Doanh Thu Nhà Hàng'
                WHEN sb.ServiceId IN ('MB','MN') THEN 'Doanh Thu Minibar'
                WHEN sb.ServiceId = 'LA' THEN 'Doanh Thu Giặt Là'
                WHEN sb.ServiceId IN ('PU','DO') THEN 'Doanh Thu Vận Chuyển'
                ELSE 'Doanh Thu Dịch Vụ'
            END AS RevenueGroupName,
            CONCAT('Dịch vụ: ', sb.ServiceId, ' - ', COALESCE(NULLIF(TRIM(hs.name), ''), NULLIF(TRIM(hs_out.name), ''), sb.ServiceId)) AS ServiceGroupHeader,
            DATE_FORMAT(sb.Date, '%d/%m/%Y') AS DateGroupHeader
        FROM service_bills AS sb
        LEFT JOIN booking_rooms AS br ON br.id = COALESCE(
            NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0'),
            NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0')
        )
        LEFT JOIN bookings AS b ON b.id = COALESCE(NULLIF(sb.RegisterID2, 0), br.booking_id, NULLIF(sb.RegisterId1, 0))
        LEFT JOIN single_room_bookings AS srb ON srb.booking_id = b.id
        LEFT JOIN guests AS k ON CAST(k.id AS CHAR) = NULLIF(NULLIF(TRIM(COALESCE(sb.CustomerId2, '')), ''), '0')
        LEFT JOIN room_primary_guests AS rpg ON rpg.booking_room_id = br.id
        LEFT JOIN companies AS c ON c.id = COALESCE(b.company_id, sb.CompanyId2)
        LEFT JOIN detail_agg AS da ON da.BillServiceId = sb.Ma
        LEFT JOIN pay_agg AS pa ON pa.PaymentKey = CAST(sb.PaymentId AS CHAR)
        LEFT JOIN payments AS pay
            ON pay.id = sb.PaymentId
            AND COALESCE(pay.edit_flag, 0) = 0
            AND pa.PaymentKey IS NULL
        LEFT JOIN hotel_services AS hs ON hs.code = sb.ServiceId
        LEFT JOIN hotel_services AS hs_out ON hs_out.code = sb.Outlet
        WHERE DATE(sb.Date) BETWEEN COALESCE(p_from_date, CURRENT_DATE()) AND COALESCE(p_to_date, CURRENT_DATE())
          AND (COALESCE(p_show_deleted, 0) = 1 OR COALESCE(sb.Edit, 0) = 0)
          AND (COALESCE(TRIM(p_department), '') = '' OR sb.DepartmentId = TRIM(p_department))
          AND (COALESCE(TRIM(p_services), '') = '' OR FIND_IN_SET(UPPER(sb.ServiceId), UPPER(REPLACE(TRIM(p_services), ' ', ''))) > 0)
          AND (COALESCE(TRIM(p_user), '') = '' OR COALESCE(NULLIF(sb.Username, ''), NULLIF(sb.CreatedUser, '')) = TRIM(p_user))
    )
    SELECT
        ROW_NUMBER() OVER (ORDER BY DateSort ASC, Ma ASC) AS Stt,
        Ma,
        BookingCode,
        CheckoutRoomId,
        RoomNumber,
        ArrivalDate,
        DepartureDate,
        GuestName,
        ServiceName,
        Description,
        OriginalRate,
        ServiceChargeAmount,
        TaxAmount,
        Amount,
        PaymentMethod,
        CompanyName,
        OpenTime,
        CreatedAt,
        Note,
        ServiceCode,
        RevenueGroupName,
        ServiceGroupHeader,
        DateGroupHeader
    FROM base
    ORDER BY
        CASE WHEN COALESCE(p_group_by_date, 0) = 1 THEN DateSort END ASC,
        CASE RevenueGroupName
            WHEN 'Doanh Thu Phòng' THEN 1
            WHEN 'Doanh Thu Nhà Hàng' THEN 2
            WHEN 'Doanh Thu Minibar' THEN 3
            WHEN 'Doanh Thu Giặt Là' THEN 4
            WHEN 'Doanh Thu Vận Chuyển' THEN 5
            ELSE 6
        END ASC,
        CASE WHEN COALESCE(p_group_by_service, 0) = 1 THEN ServiceCode END ASC,
        CASE WHEN v_dir = 'ASC' AND p_order_by = 'Room' THEN RoomNumber END ASC,
        CASE WHEN v_dir = 'DESC' AND p_order_by = 'Room' THEN RoomNumber END DESC,
        CASE WHEN v_dir = 'ASC' AND p_order_by = 'Ma' THEN Ma END ASC,
        CASE WHEN v_dir = 'DESC' AND p_order_by = 'Ma' THEN Ma END DESC,
        CASE WHEN v_dir = 'ASC' AND (p_order_by = 'Date' OR p_order_by IS NULL OR p_order_by = '') THEN RawDate END ASC,
        CASE WHEN v_dir = 'DESC' AND (p_order_by = 'Date' OR p_order_by IS NULL OR p_order_by = '') THEN RawDate END DESC,
        Ma ASC;
END
SQL);

        $uiSchema = [
            ['name' => 'p_from_date', 'label' => 'Từ ngày', 'control' => 'date-range', 'range_end_parameter' => 'p_to_date', 'default' => '$today', 'required' => true],
            ['name' => 'p_to_date', 'label' => 'Đến ngày', 'control' => 'hidden', 'default' => '$today', 'required' => true],
            ['name' => 'p_department', 'label' => 'Bộ phận', 'control' => 'select', 'default' => '', 'required' => false, 'options_source' => 'service-departments'],
            ['name' => 'p_services', 'label' => 'Dịch vụ', 'control' => 'multi-select', 'default' => [], 'required' => false, 'options_source' => 'hotel-services', 'empty_label' => '-- Tất cả --'],
            ['name' => 'p_user', 'label' => 'Người dùng', 'control' => 'select', 'default' => '', 'required' => false, 'options_source' => 'users'],
            ['name' => 'p_order_by', 'label' => 'Sắp xếp theo', 'control' => 'select', 'default' => 'Date', 'required' => true, 'options' => [
                ['value' => 'Date', 'label' => 'Ngày'],
                ['value' => 'Room', 'label' => 'Phòng'],
                ['value' => 'Ma', 'label' => 'Mã'],
            ]],
            ['name' => 'p_order_direction', 'label' => 'Chiều sắp xếp', 'control' => 'select', 'default' => 'ASC', 'options' => [
                ['label' => 'Tăng dần (ASC)', 'value' => 'ASC'],
                ['label' => 'Giảm dần (DESC)', 'value' => 'DESC'],
            ]],
            ['name' => 'p_show_deleted', 'label' => 'Hiển thị đã xóa', 'control' => 'checkbox', 'default' => false, 'required' => false],
            ['name' => 'p_group_by_service', 'label' => 'Nhóm theo dịch vụ', 'control' => 'checkbox', 'default' => true, 'required' => false],
            ['name' => 'p_group_by_date', 'label' => 'Nhóm theo ngày', 'control' => 'checkbox', 'default' => false, 'required' => false],
            ['name' => 'p_show_dep_date', 'label' => 'Theo khoảng ngày', 'control' => 'hidden', 'default' => 1, 'required' => false],
        ];
        DB::table('report_definitions')->where('code', 'SUMMARY_SERVICE_INVOICES')->update([
            'parameter_ui_schema' => json_encode($uiSchema, JSON_UNESCAPED_UNICODE),
            'updated_at' => $now,
        ]);

        $source = DB::table('report_data_sources')->whereIn('code', ['SUMMARY_SERVICE_INVOICES', 'RPT_SUMMARY_SERVICE_INVOICES'])->first();
        if ($source) {
            $fields = json_decode((string) ($source->field_schema ?? '[]'), true) ?: [];
            $existing = array_column($fields, 'name');
            foreach ([
                ['name' => 'ServiceName', 'label' => 'Tên dịch vụ', 'type' => 'string'],
                ['name' => 'CreatedAt', 'label' => 'Ngày tạo', 'type' => 'string'],
                ['name' => 'CheckoutRoomId', 'label' => 'CheckoutRoomId', 'type' => 'string'],
                ['name' => 'OriginalRate', 'label' => 'Giá gốc', 'type' => 'number'],
                ['name' => 'ServiceChargeAmount', 'label' => 'Phí dịch vụ', 'type' => 'number'],
                ['name' => 'TaxAmount', 'label' => 'Thuế', 'type' => 'number'],
            ] as $f) {
                if (! in_array($f['name'], $existing, true)) {
                    $fields[] = $f;
                }
            }
            DB::table('report_data_sources')->where('id', $source->id)->update([
                'field_schema' => json_encode($fields, JSON_UNESCAPED_UNICODE),
                'updated_at' => $now,
            ]);
        }

        $this->syncTemplates('SUMMARY_SERVICE_INVOICES', 'SUMMARY_SERVICE_INVOICES_REFERENCE', database_path('report_templates/summary_service_invoices_reference.php'), $now);
    }

    private function updateUnpaidServiceBills($now): void
    {
        DB::unprepared('DROP PROCEDURE IF EXISTS `rpt_unpaid_service_bills`');
        DB::unprepared(<<<'SQL'
CREATE PROCEDURE rpt_unpaid_service_bills(
    IN p_from_date VARCHAR(20),
    IN p_to_date VARCHAR(20),
    IN p_user VARCHAR(50),
    IN p_sort_by VARCHAR(50),
    IN p_sort_type VARCHAR(10),
    IN p_department VARCHAR(50),
    IN p_service VARCHAR(1000),
    IN p_company VARCHAR(100),
    IN p_outlet VARCHAR(50)
)
READS SQL DATA
BEGIN
    DECLARE v_division VARCHAR(20) DEFAULT '';
    DECLARE v_from DATE;
    DECLARE v_to DATE;

    SELECT COALESCE(prefix_booking_id, '') INTO v_division FROM hotel_settings LIMIT 1;

    SET v_from = CASE WHEN p_from_date LIKE '%/%' THEN STR_TO_DATE(LEFT(p_from_date, 10), '%d/%m/%Y') ELSE CAST(LEFT(p_from_date, 10) AS DATE) END;
    SET v_to = CASE WHEN p_to_date LIKE '%/%' THEN STR_TO_DATE(LEFT(p_to_date, 10), '%d/%m/%Y') ELSE CAST(LEFT(p_to_date, 10) AS DATE) END;

    WITH sbd_agg AS (
        SELECT
            d.BillServiceId,
            MIN(NULLIF(TRIM(d.DescriptionServive), '')) AS FirstDescription,
            SUM(COALESCE(d.OriginalAmount, d.DetailBillOriginalAmount, d.OriginalRate * COALESCE(d.Quantity, 1), 0)) AS DetailOriginalRate,
            SUM(COALESCE(d.ServiceChargeAmount, 0)) AS DetailServiceChargeAmount,
            SUM(COALESCE(d.SpecialTaxAmount, 0)) AS DetailSpecialTaxAmount,
            SUM(COALESCE(d.TaxAmount, 0)) AS DetailTaxAmount
        FROM service_bill_details AS d
        GROUP BY d.BillServiceId
    ),
    raw_bills AS (
        SELECT
            hddv.Ma,
            hddv.Date,
            hddv.RefId,
            hddv.PaymentId,
            hddv.RegisterID2,
            hddv.RentalRoomId2,
            hddv.RentalRoomId1,
            hddv.CustomerId2,
            COALESCE(NULLIF(TRIM(hddv.DescriptionServive), ''), da.FirstDescription, '') AS DescriptionServive,
            hddv.Status,
            hddv.Username,
            hddv.OpenTime,
            hddv.ServiceId,
            COALESCE(hddv.TotalAmount0, hddv.Amount, 0) AS TienQDTD,
            CASE
                WHEN COALESCE(hddv.Tax, 0) > 0 OR COALESCE(hddv.ServiceCharge, 0) > 0 OR COALESCE(hddv.SpecialTax, 0) > 0
                    THEN (((COALESCE(hddv.TotalAmount0, hddv.Amount, 0) * 100.0) / NULLIF(100.0 + COALESCE(hddv.Tax, 0), 0) * 100.0) / NULLIF(100.0 + COALESCE(hddv.SpecialTax, 0), 0) * 100.0) / NULLIF(100.0 + COALESCE(hddv.ServiceCharge, 0), 0)
                WHEN COALESCE(da.DetailTaxAmount, 0) > 0 OR COALESCE(da.DetailServiceChargeAmount, 0) > 0 OR COALESCE(da.DetailSpecialTaxAmount, 0) > 0
                    THEN da.DetailOriginalRate
                ELSE (((COALESCE(hddv.TotalAmount0, hddv.Amount, 0) * 100.0) / NULLIF(100.0 + COALESCE(dv.tax, dv_out.tax, 0), 0) * 100.0) / NULLIF(100.0 + COALESCE(dv.special_tax, dv_out.special_tax, 0), 0) * 100.0) / NULLIF(100.0 + COALESCE(dv.service_charge, dv_out.service_charge, 0), 0)
            END AS OriginalRate,
            CASE
                WHEN COALESCE(hddv.Tax, 0) > 0 OR COALESCE(hddv.ServiceCharge, 0) > 0 OR COALESCE(hddv.SpecialTax, 0) > 0
                    THEN (((COALESCE(hddv.TotalAmount0, hddv.Amount, 0) * 100.0) / NULLIF(100.0 + COALESCE(hddv.Tax, 0), 0) * 100.0) / NULLIF(100.0 + COALESCE(hddv.SpecialTax, 0), 0) * COALESCE(hddv.ServiceCharge, 0)) / NULLIF(100.0 + COALESCE(hddv.ServiceCharge, 0), 0)
                WHEN COALESCE(da.DetailTaxAmount, 0) > 0 OR COALESCE(da.DetailServiceChargeAmount, 0) > 0 OR COALESCE(da.DetailSpecialTaxAmount, 0) > 0
                    THEN da.DetailServiceChargeAmount
                ELSE (((COALESCE(hddv.TotalAmount0, hddv.Amount, 0) * 100.0) / NULLIF(100.0 + COALESCE(dv.tax, dv_out.tax, 0), 0) * 100.0) / NULLIF(100.0 + COALESCE(dv.special_tax, dv_out.special_tax, 0), 0) * COALESCE(dv.service_charge, dv_out.service_charge, 0)) / NULLIF(100.0 + COALESCE(dv.service_charge, dv_out.service_charge, 0), 0)
            END AS ServiceChargeAmount,
            CASE
                WHEN COALESCE(hddv.Tax, 0) > 0 OR COALESCE(hddv.ServiceCharge, 0) > 0 OR COALESCE(hddv.SpecialTax, 0) > 0
                    THEN (COALESCE(hddv.TotalAmount0, hddv.Amount, 0) * COALESCE(hddv.Tax, 0)) / NULLIF(100.0 + COALESCE(hddv.Tax, 0), 0)
                WHEN COALESCE(da.DetailTaxAmount, 0) > 0 OR COALESCE(da.DetailServiceChargeAmount, 0) > 0 OR COALESCE(da.DetailSpecialTaxAmount, 0) > 0
                    THEN da.DetailTaxAmount
                ELSE (COALESCE(hddv.TotalAmount0, hddv.Amount, 0) * COALESCE(dv.tax, dv_out.tax, 0)) / NULLIF(100.0 + COALESCE(dv.tax, dv_out.tax, 0), 0)
            END AS TaxAmount,
            pt.id AS CheckoutRoomId,
            pt.arrival_date AS PtArrivalDate,
            pt.departure_date AS PtDepartureDate,
            pt.booking_id AS PtBookingId,
            pt.room_number AS PtRoom,
            COALESCE(pt.booking_id, NULLIF(hddv.RegisterID2, 0), NULLIF(hddv.RegisterId1, 0)) AS ResolvedBookingId,
            CASE
                WHEN pt.room_number IS NOT NULL AND TRIM(pt.room_number) <> '' AND COALESCE(pt.booking_id, NULLIF(hddv.RegisterID2, 0), NULLIF(hddv.RegisterId1, 0)) IS NOT NULL
                    THEN CONCAT(v_division, COALESCE(pt.booking_id, NULLIF(hddv.RegisterID2, 0), NULLIF(hddv.RegisterId1, 0)), '_R:', pt.room_number)
                WHEN COALESCE(pt.booking_id, NULLIF(hddv.RegisterID2, 0), NULLIF(hddv.RegisterId1, 0)) IS NOT NULL
                    THEN CONCAT(v_division, COALESCE(pt.booking_id, NULLIF(hddv.RegisterID2, 0), NULLIF(hddv.RegisterId1, 0)))
                ELSE COALESCE(pt.room_number, '')
            END AS BookingIdFormatted,
            CASE
                WHEN COALESCE(pt.booking_id, NULLIF(hddv.RegisterID2, 0), NULLIF(hddv.RegisterId1, 0)) IS NOT NULL
                    THEN CONCAT(v_division, COALESCE(pt.booking_id, NULLIF(hddv.RegisterID2, 0), NULLIF(hddv.RegisterId1, 0)))
                ELSE ''
            END AS CheckoutBookingCode,
            COALESCE(dv.name, dv_out.name, hddv.ServiceId) AS ServiceName
        FROM service_bills AS hddv
        LEFT JOIN sbd_agg AS da ON da.BillServiceId = hddv.Ma
        LEFT JOIN booking_rooms AS pt
            ON pt.id = COALESCE(
                NULLIF(NULLIF(TRIM(COALESCE(hddv.RentalRoomId2, '')), ''), '0'),
                CASE WHEN NULLIF(hddv.RegisterID2, 0) IS NULL THEN NULLIF(NULLIF(TRIM(COALESCE(hddv.RentalRoomId1, '')), ''), '0') ELSE NULL END
            )
        LEFT JOIN hotel_services AS dv ON dv.code = hddv.ServiceId
        LEFT JOIN hotel_services AS dv_out ON dv_out.code = hddv.Outlet
        WHERE COALESCE(hddv.Edit, 0) = 0
          AND hddv.PaymentId IS NULL
          AND CAST(hddv.Date AS DATE) BETWEEN v_from AND v_to
          AND (COALESCE(TRIM(p_user), '') = '' OR hddv.Username = TRIM(p_user))
          AND (COALESCE(TRIM(p_department), '') = '' OR hddv.DepartmentId = TRIM(p_department))
          AND (COALESCE(TRIM(p_service), '') = '' OR FIND_IN_SET(UPPER(hddv.ServiceId), UPPER(REPLACE(TRIM(p_service), ' ', ''))) > 0)
          AND (COALESCE(TRIM(p_outlet), '') = '' OR hddv.Outlet = TRIM(p_outlet))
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
        DATE_FORMAT(b.Date, '%d/%m/%Y') AS DateFormatted,
        COALESCE(b.RefId, '') AS RefId,
        COALESCE(b.PaymentId, '') AS PaymentId,
        b.BookingIdFormatted AS BookingId,
        b.CheckoutBookingCode,
        b.CheckoutRoomId,
        COALESCE(DATE_FORMAT(COALESCE(b.PtArrivalDate, dk.arrival_date), '%d/%m/%Y'), '') AS ArrivalDate,
        COALESCE(DATE_FORMAT(COALESCE(b.PtDepartureDate, dk.departure_date), '%d/%m/%Y'), '') AS DepartureDate,
        COALESCE(comp.name, comp.trading_name, comp.code, '') AS BusinessName,
        CASE
            WHEN b.RegisterID2 IS NULL THEN COALESCE(k.full_name, dk.booking_name, '')
            ELSE COALESCE(dk.booking_name, k.full_name, '')
        END AS Guest,
        COALESCE(b.DescriptionServive, '') AS DescriptionServive,
        ROUND(b.OriginalRate, 2) AS OriginalRate,
        ROUND(b.ServiceChargeAmount, 2) AS ServiceChargeAmount,
        ROUND(b.TaxAmount, 2) AS TaxAmount,
        ROUND(b.TienQDTD, 2) AS TienQDTD,
        b.Status,
        COALESCE(b.Username, '') AS Username,
        COALESCE(b.OpenTime, '') AS OpenTime,
        b.ServiceId,
        b.ServiceName,
        '' AS HTTT
    FROM raw_bills b
    LEFT JOIN bookings dk ON dk.id = b.ResolvedBookingId
    LEFT JOIN guests k ON (CAST(k.id AS CHAR) = CAST(b.CustomerId2 AS CHAR))
    LEFT JOIN companies comp ON (comp.id = dk.company_id OR comp.code = dk.company_id)
    WHERE (
        COALESCE(TRIM(p_company), '') = ''
        OR CAST(comp.id AS CHAR) = TRIM(p_company)
        OR comp.code LIKE CONCAT('%', TRIM(p_company), '%')
        OR comp.name LIKE CONCAT('%', TRIM(p_company), '%')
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

        $uiSchema = [
            ['name' => 'p_from_date', 'label' => 'Chọn ngày', 'control' => 'date-range', 'range_end_parameter' => 'p_to_date', 'default' => '$today', 'required' => true],
            ['name' => 'p_to_date', 'label' => 'Đến ngày', 'control' => 'hidden', 'default' => '$today', 'required' => true],
            ['name' => 'p_user', 'label' => 'Chọn người dùng', 'control' => 'select', 'default' => '', 'required' => false, 'options_source' => 'users'],
            ['name' => 'p_sort_by', 'label' => 'Sắp xếp theo', 'control' => 'select', 'default' => 'Ma', 'required' => false, 'options' => [
                ['label' => 'Mã', 'value' => 'Ma'],
                ['label' => 'Ngày', 'value' => 'Date'],
            ]],
            ['name' => 'p_sort_type', 'label' => 'Thứ tự sắp xếp', 'control' => 'select', 'default' => 'ASC', 'required' => false, 'options' => [
                ['label' => 'Tăng dần (ASC)', 'value' => 'ASC'],
                ['label' => 'Giảm dần (DESC)', 'value' => 'DESC'],
            ]],
            ['name' => 'p_department', 'label' => 'Bộ phận', 'control' => 'select', 'default' => '', 'required' => false, 'options_source' => 'service-departments'],
            ['name' => 'p_service', 'label' => 'Dịch vụ', 'control' => 'multi-select', 'default' => [], 'required' => false, 'options_source' => 'hotel-services', 'empty_label' => '-- Tất cả --'],
            ['name' => 'p_company', 'label' => 'Công ty', 'control' => 'select', 'default' => '', 'required' => false, 'options_source' => 'companies'],
            ['id' => 'invoice_report_outlet_20261208', 'name' => 'p_outlet', 'label' => 'Outlet', 'control' => 'select', 'default' => '', 'required' => false, 'options_source' => 'outlets'],
        ];
        DB::table('report_definitions')->where('code', 'UNPAID_SERVICE_BILLS')->update([
            'parameter_ui_schema' => json_encode($uiSchema, JSON_UNESCAPED_UNICODE),
            'updated_at' => $now,
        ]);

        $source = DB::table('report_data_sources')->whereIn('code', ['UNPAID_SERVICE_BILLS', 'RPT_UNPAID_SERVICE_BILLS'])->first();
        if ($source) {
            $fields = json_decode((string) ($source->field_schema ?? '[]'), true) ?: [];
            $existing = array_column($fields, 'name');
            foreach ([
                ['name' => 'CheckoutBookingCode', 'label' => 'CheckoutBookingCode', 'type' => 'string'],
                ['name' => 'CheckoutRoomId', 'label' => 'CheckoutRoomId', 'type' => 'string'],
            ] as $f) {
                if (! in_array($f['name'], $existing, true)) {
                    $fields[] = $f;
                }
            }
            DB::table('report_data_sources')->where('id', $source->id)->update([
                'field_schema' => json_encode($fields, JSON_UNESCAPED_UNICODE),
                'updated_at' => $now,
            ]);
        }

        $this->syncTemplates('UNPAID_SERVICE_BILLS', 'UNPAID_SERVICE_BILLS_REFERENCE', database_path('report_templates/unpaid_service_bills_reference.php'), $now);
    }

    private function updateTwoPeriodRevenue($now): void
    {
        DB::unprepared('DROP PROCEDURE IF EXISTS `rpt_two_period_revenue`');
        DB::unprepared(<<<'SQL'
CREATE PROCEDURE rpt_two_period_revenue(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_department VARCHAR(50),
    IN p_outlet VARCHAR(50),
    IN p_services VARCHAR(1000),
    IN p_user VARCHAR(50),
    IN p_order_by VARCHAR(20),
    IN p_order_direction VARCHAR(4),
    IN p_group_by_day TINYINT,
    IN p_show_registration TINYINT,
    IN p_show_dep_date TINYINT
)
READS SQL DATA
BEGIN
    DECLARE v_order_by VARCHAR(20) DEFAULT 'MA';
    DECLARE v_order_direction VARCHAR(4) DEFAULT 'ASC';

    SET v_order_by = CASE UPPER(TRIM(COALESCE(p_order_by, '')))
        WHEN 'DATE' THEN 'DATE'
        WHEN 'INVOICEID' THEN 'INVOICEID'
        WHEN 'ROOM' THEN 'ROOM'
        ELSE 'MA'
    END;
    SET v_order_direction = CASE UPPER(TRIM(COALESCE(p_order_direction, '')))
        WHEN 'DESC' THEN 'DESC'
        ELSE 'ASC'
    END;

    WITH sbd_agg AS (
        SELECT
            d.BillServiceId,
            SUM(COALESCE(d.OriginalAmount, d.DetailBillOriginalAmount, d.OriginalRate * COALESCE(d.Quantity, 1), 0)) AS DetailOriginalRate,
            SUM(COALESCE(d.ServiceChargeAmount, 0)) AS DetailServiceChargeAmount,
            SUM(COALESCE(d.SpecialTaxAmount, 0)) AS DetailSpecialTaxAmount,
            SUM(COALESCE(d.TaxAmount, 0)) AS DetailTaxAmount
        FROM service_bill_details AS d
        GROUP BY d.BillServiceId
    ),
    base_rows AS (
        SELECT
            sb.Ma AS Ma,
            COALESCE(NULLIF(sb.RegisterID2, 0), br.booking_id, 0) AS BookingKey,
            COALESCE(
                CONCAT(
                    COALESCE(hs.prefix_booking_id, ''),
                    COALESCE(NULLIF(sb.RegisterID2, 0), br.booking_id)
                ),
                ''
            ) AS RegisterID2,
            DATE_FORMAT(COALESCE(br.arrival_date, b.arrival_date), '%d/%m/%Y') AS ArrivalDateVW,
            DATE_FORMAT(COALESCE(br.departure_date, b.departure_date), '%d/%m/%Y') AS DepartureDateVW,
            COALESCE(NULLIF(b.booking_name, ''), NULLIF(sb.Guest, ''), '') AS Guest,
            DATE_FORMAT(sb.Date, '%d/%m/%Y') AS DateHDDV,
            COALESCE(sb.DescriptionServive, '') AS DescriptionServive,
            ROUND(
                CASE
                    WHEN COALESCE(sb.Tax, 0) > 0 OR COALESCE(sb.ServiceCharge, 0) > 0 OR COALESCE(sb.SpecialTax, 0) > 0
                        THEN (
                            COALESCE(sb.TotalAmount0, sb.Amount, 0) * 100.0
                            / NULLIF(100.0 + COALESCE(sb.Tax, 0), 0)
                            * 100.0 / NULLIF(100.0 + COALESCE(sb.SpecialTax, 0), 0)
                            * 100.0 / NULLIF(100.0 + COALESCE(sb.ServiceCharge, 0), 0)
                        )
                    WHEN COALESCE(da.DetailTaxAmount, 0) > 0 OR COALESCE(da.DetailServiceChargeAmount, 0) > 0 OR COALESCE(da.DetailSpecialTaxAmount, 0) > 0
                        THEN da.DetailOriginalRate
                    ELSE (
                        COALESCE(sb.TotalAmount0, sb.Amount, 0) * 100.0
                        / NULLIF(100.0 + COALESCE(srv.tax, srv_out.tax, 0), 0)
                        * 100.0 / NULLIF(100.0 + COALESCE(srv.special_tax, srv_out.special_tax, 0), 0)
                        * 100.0 / NULLIF(100.0 + COALESCE(srv.service_charge, srv_out.service_charge, 0), 0)
                    )
                END,
                2
            ) AS OriginalRate,
            ROUND(
                CASE
                    WHEN COALESCE(sb.Tax, 0) > 0 OR COALESCE(sb.ServiceCharge, 0) > 0 OR COALESCE(sb.SpecialTax, 0) > 0
                        THEN (
                            COALESCE(sb.TotalAmount0, sb.Amount, 0) * 100.0
                            / NULLIF(100.0 + COALESCE(sb.Tax, 0), 0)
                            * 100.0 / NULLIF(100.0 + COALESCE(sb.SpecialTax, 0), 0)
                            * COALESCE(sb.ServiceCharge, 0)
                            / NULLIF(100.0 + COALESCE(sb.ServiceCharge, 0), 0)
                        )
                    WHEN COALESCE(da.DetailTaxAmount, 0) > 0 OR COALESCE(da.DetailServiceChargeAmount, 0) > 0 OR COALESCE(da.DetailSpecialTaxAmount, 0) > 0
                        THEN da.DetailServiceChargeAmount
                    ELSE (
                        COALESCE(sb.TotalAmount0, sb.Amount, 0) * 100.0
                        / NULLIF(100.0 + COALESCE(srv.tax, srv_out.tax, 0), 0)
                        * 100.0 / NULLIF(100.0 + COALESCE(srv.special_tax, srv_out.special_tax, 0), 0)
                        * COALESCE(srv.service_charge, srv_out.service_charge, 0)
                        / NULLIF(100.0 + COALESCE(srv.service_charge, srv_out.service_charge, 0), 0)
                    )
                END,
                2
            ) AS ServiceChargeAmount,
            ROUND(
                CASE
                    WHEN COALESCE(sb.Tax, 0) > 0 OR COALESCE(sb.ServiceCharge, 0) > 0 OR COALESCE(sb.SpecialTax, 0) > 0
                        THEN (
                            COALESCE(sb.TotalAmount0, sb.Amount, 0) * 100.0
                            / NULLIF(100.0 + COALESCE(sb.Tax, 0), 0)
                            * COALESCE(sb.SpecialTax, 0)
                            / NULLIF(100.0 + COALESCE(sb.SpecialTax, 0), 0)
                        )
                    WHEN COALESCE(da.DetailTaxAmount, 0) > 0 OR COALESCE(da.DetailServiceChargeAmount, 0) > 0 OR COALESCE(da.DetailSpecialTaxAmount, 0) > 0
                        THEN da.DetailSpecialTaxAmount
                    ELSE (
                        COALESCE(sb.TotalAmount0, sb.Amount, 0) * 100.0
                        / NULLIF(100.0 + COALESCE(srv.tax, srv_out.tax, 0), 0)
                        * COALESCE(srv.special_tax, srv_out.special_tax, 0)
                        / NULLIF(100.0 + COALESCE(srv.special_tax, srv_out.special_tax, 0), 0)
                    )
                END,
                2
            ) AS SpecialTaxAmount,
            ROUND(
                CASE
                    WHEN COALESCE(sb.Tax, 0) > 0 OR COALESCE(sb.ServiceCharge, 0) > 0 OR COALESCE(sb.SpecialTax, 0) > 0
                        THEN (
                            COALESCE(sb.TotalAmount0, sb.Amount, 0)
                            * COALESCE(sb.Tax, 0)
                            / NULLIF(100.0 + COALESCE(sb.Tax, 0), 0)
                        )
                    WHEN COALESCE(da.DetailTaxAmount, 0) > 0 OR COALESCE(da.DetailServiceChargeAmount, 0) > 0 OR COALESCE(da.DetailSpecialTaxAmount, 0) > 0
                        THEN da.DetailTaxAmount
                    ELSE (
                        COALESCE(sb.TotalAmount0, sb.Amount, 0)
                        * COALESCE(srv.tax, srv_out.tax, 0)
                        / NULLIF(100.0 + COALESCE(srv.tax, srv_out.tax, 0), 0)
                    )
                END,
                2
            ) AS TaxAmount,
            COALESCE(sb.TotalAmount0, sb.Amount, 0) AS Amount,
            COALESCE(NULLIF(si.pack1, ''), method_summary.PaymentMethod, '') AS PaymentMethod,
            COALESCE(c.name, 'KHÁCH LẺ') AS Company,
            COALESCE(sb.Username, '') AS Username,
            COALESCE(sb.OpenTime, '') AS OpenTime,
            COALESCE(sb.Outlet, '') AS Outlet,
            COALESCE(o.name, sb.Outlet, '') AS OutletName,
            COALESCE(sb.ServiceId, '') AS ServiceId,
            COALESCE(srv.name, srv_out.name, sb.ServiceId, '') AS FirstNameService,
            DATE_FORMAT(si.invoice_date, '%Y-%m-%d') AS DateHDBH,
            DATE_FORMAT(si.invoice_date, '%d/%m/%Y') AS DateHDBHLabel,
            sb.InvoiceId AS InvoiceId,
            COALESCE(br.room_number, '') AS Room,
            DATE(sb.Date) AS ServiceDateSort,
            DATE(si.invoice_date) AS InvoiceDateSort
        FROM service_bills AS sb
        INNER JOIN sales_invoices AS si
            ON si.id = sb.InvoiceId
        LEFT JOIN sbd_agg AS da
            ON da.BillServiceId = sb.Ma
        LEFT JOIN (
            SELECT
                p.invoice_id,
                GROUP_CONCAT(DISTINCT p.payment_method_id ORDER BY p.payment_method_id SEPARATOR ', ') AS PaymentMethod,
                MAX(CASE WHEN COALESCE(pm.is_free, 0) = 0 THEN 1 ELSE 0 END) AS HasNonFreeMethod
            FROM payments AS p
            LEFT JOIN payment_methods AS pm
                ON pm.code = p.payment_method_id
            WHERE p.invoice_id IS NOT NULL
              AND p.edit_flag = 0
            GROUP BY p.invoice_id
        ) AS method_summary
            ON method_summary.invoice_id = si.id
        LEFT JOIN booking_rooms AS br
            ON br.id = COALESCE(
                NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0'),
                NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0')
            )
        LEFT JOIN bookings AS b
            ON b.id = COALESCE(NULLIF(sb.RegisterID2, 0), br.booking_id)
        LEFT JOIN companies AS c
            ON c.id = COALESCE(b.company_id, sb.CompanyId2)
        LEFT JOIN hotel_services AS srv
            ON srv.code = sb.ServiceId
        LEFT JOIN hotel_services AS srv_out
            ON srv_out.code = sb.Outlet
        LEFT JOIN outlets AS o
            ON o.code = sb.Outlet
        LEFT JOIN hotel_settings AS hs
            ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings AS hs0)
        WHERE COALESCE(sb.Edit, 0) = 0
          AND sb.PaymentId IS NOT NULL
          AND si.invoice_date IS NOT NULL
          AND sb.Date IS NOT NULL
          AND (
              (
                  NULLIF(si.pack1, '') IS NOT NULL
                  AND NOT EXISTS (
                      SELECT 1
                      FROM payment_methods AS pm
                      WHERE pm.code = si.pack1
                        AND pm.is_free = 1
                  )
              )
              OR (
                  NULLIF(si.pack1, '') IS NULL
                  AND COALESCE(method_summary.HasNonFreeMethod, 0) = 1
              )
          )
          AND (
              (COALESCE(p_show_dep_date, 1) = 1
                  AND si.invoice_date >= p_from_date
                  AND si.invoice_date < DATE_ADD(p_to_date, INTERVAL 1 DAY))
              OR
              (COALESCE(p_show_dep_date, 1) = 0
                  AND DATE(sb.Date) = p_from_date)
          )
          AND (
              YEAR(sb.Date) <> YEAR(si.invoice_date)
              OR MONTH(sb.Date) <> MONTH(si.invoice_date)
          )
          AND (COALESCE(TRIM(p_department), '') = '' OR sb.DepartmentId = TRIM(p_department))
          AND (COALESCE(TRIM(p_outlet), '') = '' OR sb.Outlet = TRIM(p_outlet))
          AND (COALESCE(TRIM(p_user), '') = '' OR sb.Username = TRIM(p_user))
          AND (
              COALESCE(TRIM(p_services), '') = ''
              OR FIND_IN_SET(
                  UPPER(sb.ServiceId),
                  UPPER(REPLACE(TRIM(p_services), ' ', ''))
              ) > 0
          )
    )
    SELECT
        ROW_NUMBER() OVER (
            ORDER BY
                CASE WHEN COALESCE(p_group_by_day, 0) = 1 THEN base.InvoiceDateSort END ASC,
                CASE WHEN v_order_by = 'MA' AND v_order_direction = 'ASC' THEN base.BookingKey END ASC,
                CASE WHEN v_order_by = 'MA' AND v_order_direction = 'DESC' THEN base.BookingKey END DESC,
                CASE WHEN v_order_by = 'MA' AND v_order_direction = 'ASC' THEN base.ServiceDateSort END ASC,
                CASE WHEN v_order_by = 'MA' AND v_order_direction = 'DESC' THEN base.ServiceDateSort END DESC,
                CASE WHEN v_order_by = 'MA' AND v_order_direction = 'ASC' THEN base.Ma END ASC,
                CASE WHEN v_order_by = 'MA' AND v_order_direction = 'DESC' THEN base.Ma END DESC,
                CASE WHEN v_order_by = 'DATE' AND v_order_direction = 'ASC' THEN base.ServiceDateSort END ASC,
                CASE WHEN v_order_by = 'DATE' AND v_order_direction = 'DESC' THEN base.ServiceDateSort END DESC,
                CASE WHEN v_order_by = 'INVOICEID' AND v_order_direction = 'ASC' THEN base.InvoiceId END ASC,
                CASE WHEN v_order_by = 'INVOICEID' AND v_order_direction = 'DESC' THEN base.InvoiceId END DESC,
                CASE WHEN v_order_by = 'ROOM' AND v_order_direction = 'ASC' THEN base.Room END ASC,
                CASE WHEN v_order_by = 'ROOM' AND v_order_direction = 'DESC' THEN base.Room END DESC,
                base.BookingKey ASC,
                base.Ma ASC
        ) AS STT,
        base.Ma,
        base.RegisterID2,
        base.ArrivalDateVW,
        base.DepartureDateVW,
        base.Guest,
        base.DateHDDV,
        base.DescriptionServive,
        base.OriginalRate,
        base.ServiceChargeAmount,
        base.SpecialTaxAmount,
        base.TaxAmount,
        base.Amount,
        base.PaymentMethod,
        base.Company,
        base.Username,
        base.OpenTime,
        base.Outlet,
        base.OutletName,
        base.ServiceId,
        base.FirstNameService,
        base.DateHDBH,
        base.DateHDBHLabel,
        base.InvoiceId,
        base.Room
    FROM base_rows AS base
    ORDER BY
        CASE WHEN COALESCE(p_group_by_day, 0) = 1 THEN base.InvoiceDateSort END ASC,
        CASE WHEN v_order_by = 'MA' AND v_order_direction = 'ASC' THEN base.BookingKey END ASC,
        CASE WHEN v_order_by = 'MA' AND v_order_direction = 'DESC' THEN base.BookingKey END DESC,
        CASE WHEN v_order_by = 'MA' AND v_order_direction = 'ASC' THEN base.ServiceDateSort END ASC,
        CASE WHEN v_order_by = 'MA' AND v_order_direction = 'DESC' THEN base.ServiceDateSort END DESC,
        CASE WHEN v_order_by = 'MA' AND v_order_direction = 'ASC' THEN base.Ma END ASC,
        CASE WHEN v_order_by = 'MA' AND v_order_direction = 'DESC' THEN base.Ma END DESC,
        CASE WHEN v_order_by = 'DATE' AND v_order_direction = 'ASC' THEN base.ServiceDateSort END ASC,
        CASE WHEN v_order_by = 'DATE' AND v_order_direction = 'DESC' THEN base.ServiceDateSort END DESC,
        CASE WHEN v_order_by = 'INVOICEID' AND v_order_direction = 'ASC' THEN base.InvoiceId END ASC,
        CASE WHEN v_order_by = 'INVOICEID' AND v_order_direction = 'DESC' THEN base.InvoiceId END DESC,
        CASE WHEN v_order_by = 'ROOM' AND v_order_direction = 'ASC' THEN base.Room END ASC,
        CASE WHEN v_order_by = 'ROOM' AND v_order_direction = 'DESC' THEN base.Room END DESC,
        base.BookingKey ASC,
        base.Ma ASC;
END
SQL);

        $uiSchema = [
            ['name' => 'p_from_date', 'label' => 'Ngày', 'control' => 'date-range', 'range_end_parameter' => 'p_to_date', 'default' => '$month_start', 'required' => true],
            ['name' => 'p_to_date', 'label' => 'Đến ngày', 'control' => 'hidden', 'default' => '$month_end', 'required' => true],
            ['name' => 'p_department', 'label' => 'Bộ phận', 'control' => 'select', 'default' => '', 'required' => false, 'options_source' => 'service-departments'],
            ['name' => 'p_outlet', 'label' => 'Outlet', 'control' => 'select', 'default' => '', 'required' => false, 'options_source' => 'outlets'],
            ['name' => 'p_services', 'label' => 'Dịch vụ', 'control' => 'multi-select', 'default' => [], 'required' => false, 'options_source' => 'hotel-services', 'empty_label' => '-- Tất cả --'],
            ['name' => 'p_user', 'label' => 'Chọn người dùng', 'control' => 'select', 'default' => '', 'required' => false, 'options_source' => 'users'],
            ['name' => 'p_order_by', 'label' => 'Sắp xếp theo', 'control' => 'select', 'layout' => 'inline', 'default' => 'Ma', 'required' => true, 'options' => [
                ['label' => 'Mã hóa đơn', 'value' => 'Ma'],
                ['label' => 'Ngày dịch vụ', 'value' => 'Date'],
                ['label' => 'Mã hóa đơn thanh toán', 'value' => 'InvoiceId'],
                ['label' => 'Phòng', 'value' => 'Room'],
            ]],
            ['name' => 'p_order_direction', 'label' => 'Thứ tự', 'control' => 'select', 'layout' => 'inline', 'default' => 'ASC', 'required' => true, 'options' => [
                ['label' => 'Tăng dần', 'value' => 'ASC'],
                ['label' => 'Giảm dần', 'value' => 'DESC'],
            ]],
            ['name' => 'p_group_by_day', 'label' => 'Nhóm theo ngày', 'control' => 'checkbox', 'default' => false, 'required' => false],
            ['name' => 'p_show_registration', 'label' => 'Đăng ký', 'control' => 'checkbox', 'default' => false, 'required' => false],
            ['name' => 'p_show_dep_date', 'label' => 'Chế độ ngày thanh toán', 'control' => 'hidden', 'default' => 1, 'required' => false],
        ];
        DB::table('report_definitions')->where('code', 'TWO_PERIOD_REVENUE')->update([
            'parameter_ui_schema' => json_encode($uiSchema, JSON_UNESCAPED_UNICODE),
            'updated_at' => $now,
        ]);
    }

    private function syncTemplates(string $reportCode, string $templateReportKey, string $providerPath, $now): void
    {
        if (! Schema::hasTable('templates')) {
            return;
        }
        $provider = require $providerPath;
        $def = $provider->definition();
        $ids = DB::table('templates')->where('report', $templateReportKey)->pluck('id')->all();
        if (Schema::hasTable('report_definition_template')) {
            $linked = DB::table('report_definition_template AS rdt')
                ->join('report_definitions AS rd', 'rd.id', '=', 'rdt.report_definition_id')
                ->where('rd.code', $reportCode)
                ->pluck('rdt.template_id')
                ->all();
            $ids = array_values(array_unique(array_merge($ids, $linked)));
        }
        foreach (DB::table('templates')->whereIn('id', $ids)->get(['id', 'css']) as $tpl) {
            $css = $def['css'];
            if (str_contains((string) $tpl->css, 'pms-number-format:legacy-comma') && ! str_contains($css, 'pms-number-format:legacy-comma')) {
                $css = "/* pms-number-format:legacy-comma */\n" . $css;
            }
            $payload = [
                'content_html' => $def['content_html'],
                'content_json' => json_encode($def['content_json'], JSON_UNESCAPED_UNICODE),
                'css' => $css,
                'updated_at' => $now,
            ];
            foreach (['page_size', 'page_orientation', 'margin_top', 'margin_right', 'margin_bottom', 'margin_left'] as $k) {
                if (isset($def[$k])) {
                    $payload[$k] = $def[$k];
                }
            }
            DB::table('templates')->where('id', $tpl->id)->update($payload);
        }
    }

    public function down(): void
    {
        // Forward-only report parity fix.
    }
};
