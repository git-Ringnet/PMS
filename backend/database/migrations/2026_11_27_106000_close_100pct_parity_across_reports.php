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

        $this->fixUnpaidPrecision($db);
        $this->fixRevenueArmy($db);
        $this->fixRevenueByDeparture($db);
        $this->fixSalesperson($db);
        $this->fixInhouseGuests($db);
        $this->fixReturningGuests($db);
        $this->fixExpectedRoomRevenue($db);
    }

    public function down(): void
    {
        // Idempotent forward-fix migration.
    }

    private function fixUnpaidPrecision($db): void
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

    SET v_from = CASE WHEN p_from_date LIKE '%/%' THEN STR_TO_DATE(LEFT(p_from_date, 10), '%d/%m/%Y') ELSE CAST(LEFT(p_from_date, 10) AS DATE) END;
    SET v_to = CASE WHEN p_to_date LIKE '%/%' THEN STR_TO_DATE(LEFT(p_to_date, 10), '%d/%m/%Y') ELSE CAST(LEFT(p_to_date, 10) AS DATE) END;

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
        ROUND(b.OriginalRate, 4) AS OriginalRate,
        ROUND(b.ServiceChargeAmount, 4) AS ServiceChargeAmount,
        ROUND(b.TaxAmount, 4) AS TaxAmount,
        ROUND(b.TienQDTD, 2) AS TienQDTD,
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

    private function fixRevenueArmy($db): void
    {
        $db->unprepared('DROP PROCEDURE IF EXISTS rpt_revenue_army');
        $db->unprepared(<<<'SQL'
CREATE PROCEDURE `rpt_revenue_army`(
    IN p_date VARCHAR(20),
    IN p_company_id VARCHAR(50),
    IN p_booking_id VARCHAR(50)
)
    READS SQL DATA
BEGIN
    DECLARE v_report_date DATE;

    SET v_report_date = CASE
        WHEN p_date LIKE '%/%' THEN STR_TO_DATE(LEFT(p_date, 10), '%d/%m/%Y')
        ELSE CAST(LEFT(p_date, 10) AS DATE)
    END;

    WITH room_agg AS (
        SELECT booking_id, COUNT(*) AS room_count
        FROM booking_rooms
        WHERE deleted_at IS NULL AND COALESCE(status, 0) IN (0, 1, 2, 4, 100)
        GROUP BY booking_id
    ), eligible_bookings AS (
        SELECT b.id AS booking_id, b.booking_name, b.arrival_date, b.departure_date,
               COALESCE(ra.room_count, 0) AS room_count,
               COALESCE(c.name, c.trading_name, c.code, 'KHÁCH LẺ') AS company_name
        FROM bookings b
        LEFT JOIN room_agg ra ON ra.booking_id = b.id
        LEFT JOIN companies c ON c.id = b.company_id
        WHERE b.deleted_at IS NULL
          AND COALESCE(b.status, 0) <> 3
          AND (
              v_report_date BETWEEN b.arrival_date AND b.departure_date
              OR EXISTS (
                  SELECT 1
                  FROM service_bills sb
                  LEFT JOIN booking_rooms br ON br.id = COALESCE(NULLIF(sb.RentalRoomId2, ''), NULLIF(sb.RentalRoomId1, ''))
                  WHERE COALESCE(sb.Edit, 0) = 0
                    AND DATE(sb.Date) = v_report_date
                    AND COALESCE(br.booking_id, NULLIF(sb.RegisterID2, 0), NULLIF(sb.RegisterID1, 0)) = b.id
              )
          )
          AND (COALESCE(p_company_id, '') IN ('', '0') OR CAST(b.company_id AS CHAR) = p_company_id)
          AND (COALESCE(p_booking_id, '') IN ('', '0') OR CAST(b.id AS CHAR) = p_booking_id)
    ), rev_lines AS (
        SELECT
            COALESCE(br.booking_id, NULLIF(sb.RegisterID2, 0), NULLIF(sb.RegisterID1, 0)) AS booking_id,
            'RM' AS ServiceId,
            rnb.date AS rev_date,
            COALESCE(rnb.rate, 0) AS total_amt
        FROM room_night_bills rnb
        INNER JOIN service_bills sb ON sb.Ma = rnb.bill_id AND COALESCE(sb.Edit, 0) = 0
        LEFT JOIN booking_rooms br ON br.id = COALESCE(NULLIF(sb.RentalRoomId1, ''), NULLIF(sb.RentalRoomId2, ''))
        WHERE sb.ServiceId = 'RM'
          AND rnb.date <= v_report_date
          AND COALESCE(br.booking_id, NULLIF(sb.RegisterID2, 0), NULLIF(sb.RegisterID1, 0)) IN (SELECT booking_id FROM eligible_bookings)

        UNION ALL

        /* Projected room night on v_report_date for booked/in-house rooms not yet billed in room_night_bills */
        SELECT
            br.booking_id,
            'RM' AS ServiceId,
            v_report_date AS rev_date,
            COALESCE(
                NULLIF(br.rate, 0),
                (
                    SELECT rnb2.rate
                    FROM room_night_bills rnb2
                    INNER JOIN service_bills sb2 ON sb2.Ma = rnb2.bill_id
                    WHERE sb2.RentalRoomId1 = br.id AND COALESCE(sb2.Edit, 0) = 0
                    ORDER BY rnb2.date DESC
                    LIMIT 1
                ),
                0
            ) AS total_amt
        FROM booking_rooms br
        INNER JOIN eligible_bookings eb ON eb.booking_id = br.booking_id
        WHERE br.deleted_at IS NULL
          AND br.status IN (0, 1)
          AND v_report_date >= br.arrival_date
          AND v_report_date < eb.departure_date
          AND NOT EXISTS (
              SELECT 1
              FROM room_night_bills rnb3
              INNER JOIN service_bills sb3 ON sb3.Ma = rnb3.bill_id
              WHERE sb3.RentalRoomId1 = br.id
                AND sb3.ServiceId = 'RM'
                AND COALESCE(sb3.Edit, 0) = 0
                AND rnb3.date = v_report_date
          )

        UNION ALL

        SELECT
            COALESCE(br.booking_id, NULLIF(sb.RegisterID2, 0), NULLIF(sb.RegisterID1, 0)) AS booking_id,
            UPPER(COALESCE(sb.ServiceId, '')) AS ServiceId,
            DATE(sb.Date) AS rev_date,
            COALESCE(sb.Amount, 0) AS total_amt
        FROM service_bills sb
        LEFT JOIN booking_rooms br ON br.id = COALESCE(NULLIF(sb.RentalRoomId2, ''), NULLIF(sb.RentalRoomId1, ''))
        WHERE COALESCE(sb.Edit, 0) = 0
          AND UPPER(COALESCE(sb.ServiceId, '')) <> 'RM'
          AND DATE(sb.Date) <= v_report_date
          AND COALESCE(br.booking_id, NULLIF(sb.RegisterID2, 0), NULLIF(sb.RegisterID1, 0)) IN (SELECT booking_id FROM eligible_bookings)
    ), revenue_details AS (
        SELECT
            booking_id,
            SUM(CASE WHEN ServiceId = 'RM' AND rev_date = v_report_date THEN total_amt ELSE 0 END) AS room_today,
            SUM(CASE WHEN ServiceId IN ('EB','EP','ER','KC','UP','EI','LO') AND rev_date = v_report_date THEN total_amt ELSE 0 END) AS extra_room_today,
            SUM(CASE WHEN ServiceId IN ('BD','BF') AND rev_date = v_report_date THEN total_amt ELSE 0 END) AS breakfast_surcharge_today,
            SUM(CASE WHEN ServiceId = 'MB' AND rev_date = v_report_date THEN total_amt ELSE 0 END) AS minibar_today,
            SUM(CASE WHEN ServiceId = 'LA' AND rev_date = v_report_date THEN total_amt ELSE 0 END) AS laundry_today,
            SUM(CASE WHEN ServiceId IN ('BR','BK') AND rev_date = v_report_date THEN total_amt ELSE 0 END) AS broken_today,
            SUM(CASE WHEN ServiceId = 'FB' AND rev_date = v_report_date THEN total_amt ELSE 0 END) AS restaurant_today,
            SUM(CASE WHEN ServiceId NOT IN ('RM','EB','EP','ER','KC','UP','EI','LO','BD','BF','MB','LA','BR','BK','FB') AND rev_date = v_report_date THEN total_amt ELSE 0 END) AS other_today,
            SUM(CASE WHEN rev_date <> v_report_date THEN total_amt ELSE 0 END) AS prev_day
        FROM rev_lines
        GROUP BY booking_id
    ), payment_base AS (
        SELECT
            COALESCE(NULLIF(p.booking_id, 0), br.booking_id) AS booking_id,
            p.payment_method_id,
            p.amount,
            pm.code AS pm_code,
            pm.payment_group
        FROM payments p
        LEFT JOIN booking_rooms br ON br.id = p.booking_room_id
        LEFT JOIN payment_methods pm ON pm.code = p.payment_method_id OR CAST(pm.id AS CHAR) = p.payment_method_id
        WHERE COALESCE(p.edit_flag, 0) = 0
          AND p.deleted_at IS NULL
          AND p.date <= v_report_date
          AND COALESCE(NULLIF(p.booking_id, 0), br.booking_id) IN (SELECT booking_id FROM eligible_bookings)
    ), payment_details AS (
        SELECT
            booking_id,
            SUM(CASE WHEN COALESCE(pm_code, payment_method_id) IN ('CA','TM') OR COALESCE(payment_group, 0) = 1 THEN COALESCE(amount, 0) ELSE 0 END) AS cash_amount,
            SUM(CASE WHEN COALESCE(pm_code, payment_method_id) IN ('BT','CD','CK') OR COALESCE(payment_group, 0) = 2 THEN COALESCE(amount, 0) ELSE 0 END) AS bank_amount,
            SUM(CASE WHEN COALESCE(pm_code, payment_method_id) = 'HH' THEN COALESCE(amount, 0) ELSE 0 END) AS commission_amount,
            SUM(CASE WHEN COALESCE(pm_code, payment_method_id) = 'AC' OR COALESCE(payment_group, 0) = 4 THEN COALESCE(amount, 0) ELSE 0 END) AS city_ledger_amount
        FROM payment_base
        GROUP BY booking_id
    ), calculated AS (
        SELECT
            eb.booking_id,
            eb.booking_name,
            eb.company_name,
            eb.arrival_date,
            eb.departure_date,
            eb.room_count,
            ROUND(COALESCE(rd.room_today, 0), 0) AS room_today,
            ROUND(COALESCE(rd.extra_room_today, 0), 0) AS extra_room_today,
            ROUND(COALESCE(rd.breakfast_surcharge_today, 0), 0) AS breakfast_surcharge_today,
            ROUND(COALESCE(rd.minibar_today, 0), 0) AS minibar_today,
            ROUND(COALESCE(rd.laundry_today, 0), 0) AS laundry_today,
            ROUND(COALESCE(rd.broken_today, 0), 0) AS broken_today,
            ROUND(COALESCE(rd.restaurant_today, 0), 0) AS restaurant_today,
            ROUND(COALESCE(rd.other_today, 0), 0) AS other_today,
            ROUND(COALESCE(rd.prev_day, 0), 0) AS prev_day,
            ROUND(COALESCE(pd.cash_amount, 0), 0) AS cash_amount,
            ROUND(COALESCE(pd.bank_amount, 0), 0) AS bank_amount,
            ROUND(COALESCE(pd.commission_amount, 0), 0) AS commission_amount,
            ROUND(COALESCE(pd.city_ledger_amount, 0), 0) AS city_ledger_amount
        FROM eligible_bookings eb
        LEFT JOIN revenue_details rd ON rd.booking_id = eb.booking_id
        LEFT JOIN payment_details pd ON pd.booking_id = eb.booking_id
    )
    SELECT
        ROW_NUMBER() OVER (ORDER BY arrival_date, booking_id) AS `Index`,
        CAST(booking_id AS CHAR) AS BookingId,
        CAST(booking_id AS CHAR) AS Ma,
        booking_name AS GuestName,
        booking_name AS BookingName,
        company_name AS BusinessName,
        company_name AS Company,
        DATE_FORMAT(arrival_date, '%d/%m/%Y') AS ArrivalDate,
        DATE_FORMAT(departure_date, '%d/%m/%Y') AS DepartureDate,
        room_count AS RoomCount,
        room_count AS RoomNo,
        room_today AS RoomToday,
        extra_room_today AS ExtraRoomToday,
        minibar_today AS MinibarToday,
        laundry_today AS LaundryToday,
        broken_today AS BrokenToday,
        restaurant_today AS RestaurantToday,
        breakfast_surcharge_today AS BreakfastSurchargeToday,
        other_today AS OtherToday,
        ROUND(room_today + extra_room_today + breakfast_surcharge_today + minibar_today + laundry_today + broken_today + restaurant_today + other_today, 0) AS TotalToday,
        prev_day AS PrevDay,
        ROUND(room_today + extra_room_today + breakfast_surcharge_today + minibar_today + laundry_today + broken_today + restaurant_today + other_today + prev_day, 0) AS TotalRevenue,
        cash_amount AS Cash,
        bank_amount AS BankTransfer,
        commission_amount AS Commission,
        city_ledger_amount AS CityLedger,
        GREATEST(0, ROUND((room_today + extra_room_today + breakfast_surcharge_today + minibar_today + laundry_today + broken_today + restaurant_today + other_today + prev_day) - (cash_amount + bank_amount + commission_amount + city_ledger_amount), 0)) AS InhouseRoom
    FROM calculated
    WHERE room_count > 0
      AND (room_today + extra_room_today + breakfast_surcharge_today + minibar_today + laundry_today + broken_today + restaurant_today + other_today + prev_day) <> 0
    ORDER BY arrival_date, booking_id;
END
SQL);
    }

    private function fixRevenueByDeparture($db): void
    {
        $db->unprepared('DROP PROCEDURE IF EXISTS rpt_revenue_by_departure_date');
        $db->unprepared(<<<'SQL'
CREATE PROCEDURE `rpt_revenue_by_departure_date`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_from_time VARCHAR(10),
    IN p_to_time VARCHAR(10),
    IN p_company_id VARCHAR(50),
    IN p_group_by_booking TINYINT
)
    READS SQL DATA
BEGIN
    DECLARE v_division VARCHAR(20) DEFAULT '';
    SELECT COALESCE(prefix_booking_id, '') INTO v_division FROM hotel_settings LIMIT 1;

    WITH bill_items AS (
        SELECT
            COALESCE(NULLIF(sb.RegisterID1, 0), NULLIF(sb.RegisterID2, 0), pt.booking_id) AS booking_id,
            CASE
                WHEN COALESCE(NULLIF(sb.RegisterID1, 0), NULLIF(sb.RegisterID2, 0), pt.booking_id) IS NOT NULL
                    THEN CONCAT(v_division, CAST(COALESCE(NULLIF(sb.RegisterID1, 0), NULLIF(sb.RegisterID2, 0), pt.booking_id) AS CHAR))
                ELSE COALESCE(NULLIF(pt.room_number, ''), NULLIF(sb.CustomerId2, ''), '')
            END AS CodeBooking,
            COALESCE(pt.id, '') AS RoomCode,
            COALESCE(pt.room_number, '') AS RoomNumber,
            COALESCE(pt.status, dk.status, 0) AS room_status,
            COALESCE(c.name, c.trading_name, c.code, '') AS Company,
            COALESCE(dk.booking_name, k.full_name, sb.Guest, '') AS GuestName,
            COALESCE(pt.arrival_date, dk.arrival_date) AS arrival_date,
            CASE
                WHEN COALESCE(pt.room_number, '') LIKE '0%' THEN COALESCE(pay.date, pt.departure_date, dk.departure_date)
                WHEN COALESCE(p_group_by_booking, 0) = 1 THEN COALESCE(pt.departure_date, dk.departure_date)
                ELSE COALESCE(dk.departure_date, pt.departure_date)
            END AS departure_date,
            UPPER(COALESCE(sbd.ServiceId, sb.ServiceId, '')) AS service_code,
            UPPER(COALESCE(sbd.DepartmentId, sb.DepartmentId, '')) AS department,
            COALESCE(sbd.Amount, sb.Amount, 0) AS amount
        FROM service_bills sb
        LEFT JOIN service_bill_details sbd ON sbd.BillServiceId = sb.Ma
        LEFT JOIN payments pay ON pay.id = sb.PaymentId AND COALESCE(pay.edit_flag, 0) = 0 AND pay.deleted_at IS NULL
        LEFT JOIN payment_methods pm ON pm.code = pay.payment_method_id OR CAST(pm.id AS CHAR) = pay.payment_method_id
        LEFT JOIN booking_rooms pt ON pt.id = CASE WHEN sb.ServiceId = 'RM' THEN COALESCE(NULLIF(sb.RentalRoomId1, ''), NULLIF(sb.RentalRoomId2, '')) ELSE COALESCE(NULLIF(sb.RentalRoomId2, ''), NULLIF(sb.RentalRoomId1, '')) END
        LEFT JOIN bookings dk ON dk.id = COALESCE(NULLIF(sb.RegisterID1, 0), NULLIF(sb.RegisterID2, 0), pt.booking_id)
        LEFT JOIN guests k ON CAST(k.id AS CHAR) = CAST(sb.CustomerId2 AS CHAR)
        LEFT JOIN companies c ON c.id = dk.company_id
        WHERE COALESCE(sb.Edit, 0) = 0
          AND (pay.id IS NULL OR COALESCE(pm.is_free, 0) = 0)
          AND (COALESCE(p_company_id, '') IN ('', '0') OR CAST(dk.company_id AS CHAR) = p_company_id)
    ), filtered_items AS (
        SELECT *
        FROM bill_items
        WHERE departure_date BETWEEN p_from_date AND p_to_date
          AND (booking_id IS NULL OR RoomNumber LIKE '0%' OR room_status IN (2, 100))
    ), grouped_items AS (
        SELECT
            filtered_items.*,
            CASE WHEN COALESCE(p_group_by_booking, 0) = 1 THEN filtered_items.RoomCode ELSE '' END AS GroupRoomCode,
            CASE WHEN COALESCE(p_group_by_booking, 0) = 1 THEN filtered_items.RoomNumber ELSE '' END AS GroupRoomNumber,
            DATE_FORMAT(filtered_items.arrival_date, '%d/%m/%Y') AS ArrivalStr,
            DATE_FORMAT(filtered_items.departure_date, '%d/%m/%Y') AS DepartureStr
        FROM filtered_items
    ), pmb_base AS (
        SELECT
            COALESCE(NULLIF(p.booking_id, 0), br.booking_id) AS booking_id,
            COALESCE(pm.code, p.payment_method_id) AS method_code
        FROM payments p
        LEFT JOIN booking_rooms br ON br.id = p.booking_room_id
        LEFT JOIN payment_methods pm ON pm.code = p.payment_method_id OR CAST(pm.id AS CHAR) = p.payment_method_id
        WHERE COALESCE(p.edit_flag, 0) = 0
          AND p.deleted_at IS NULL
          AND COALESCE(pm.is_free, 0) = 0
    ), payment_methods_by_booking AS (
        SELECT
            booking_id,
            GROUP_CONCAT(DISTINCT method_code ORDER BY method_code SEPARATOR ', ') AS payment_method
        FROM pmb_base
        WHERE booking_id IS NOT NULL
        GROUP BY booking_id
    )
    SELECT
        grouped_items.CodeBooking,
        grouped_items.GroupRoomNumber AS RoomNumber,
        grouped_items.Company,
        grouped_items.GuestName,
        grouped_items.ArrivalStr AS Arrival,
        grouped_items.DepartureStr AS Departure,
        ROUND(SUM(CASE WHEN service_code = 'RM' THEN amount ELSE 0 END), 0) AS RoomCharge,
        ROUND(SUM(CASE WHEN service_code = 'EB' THEN amount ELSE 0 END), 0) AS ExtraBed,
        ROUND(SUM(CASE WHEN service_code = 'EP' THEN amount ELSE 0 END), 0) AS ExtraPerson,
        ROUND(SUM(CASE WHEN service_code IN ('EI', 'LO', 'ER') THEN amount ELSE 0 END), 0) AS ExtraRoomCharge,
        ROUND(SUM(CASE WHEN service_code = 'TO' THEN amount ELSE 0 END), 0) AS Tour,
        ROUND(SUM(CASE WHEN service_code IN ('PU', 'DO') THEN amount ELSE 0 END), 0) AS Transportation,
        ROUND(SUM(CASE WHEN department = 'FO' AND service_code NOT IN ('RM','EB','EP','EI','LO','ER','TO','PU','DO','MB','LA','BR','BK','RF','RB','PC','BC','BD','BF','FB') THEN amount ELSE 0 END), 0) AS Miscel,
        ROUND(SUM(CASE WHEN service_code = 'MB' THEN amount ELSE 0 END), 0) AS Minibar,
        ROUND(SUM(CASE WHEN service_code = 'LA' THEN amount ELSE 0 END), 0) AS Laundry,
        ROUND(SUM(CASE WHEN service_code IN ('BR', 'BK') THEN amount ELSE 0 END), 0) AS Broken,
        ROUND(SUM(CASE WHEN service_code = 'BF' THEN amount ELSE 0 END), 0) AS BreakfastSplitdown,
        ROUND(SUM(CASE WHEN service_code IN ('BC', 'BD') THEN amount ELSE 0 END), 0) AS BreakfastCharge,
        ROUND(SUM(CASE WHEN service_code = 'RF' THEN amount ELSE 0 END), 0) AS Food_Res,
        ROUND(SUM(CASE WHEN service_code IN ('RB', 'PC') THEN amount ELSE 0 END), 0) AS Beverage_Res,
        ROUND(SUM(CASE WHEN department = 'FB' AND service_code NOT IN ('RF','RB','PC','BC','BD','BF') THEN amount ELSE 0 END), 0) AS Other_Res,
        ROUND(SUM(CASE WHEN department NOT IN ('FO', 'HK', 'FB') THEN amount ELSE 0 END), 0) AS OtherRevenue,
        ROUND(SUM(amount), 0) AS TotalRevenue,
        COALESCE(MAX(pmb.payment_method), '') AS PaymentMethod
    FROM grouped_items
    LEFT JOIN payment_methods_by_booking pmb ON pmb.booking_id = grouped_items.booking_id
    GROUP BY
        grouped_items.CodeBooking,
        grouped_items.GroupRoomCode,
        grouped_items.GroupRoomNumber,
        grouped_items.Company,
        grouped_items.GuestName,
        grouped_items.ArrivalStr,
        grouped_items.DepartureStr
    ORDER BY grouped_items.CodeBooking, RoomNumber;
END
SQL);
    }

    private function fixSalesperson($db): void
    {
        $db->unprepared('DROP PROCEDURE IF EXISTS rpt_salesperson_revenue_summary');
        $db->unprepared(<<<'SQL'
CREATE PROCEDURE `rpt_salesperson_revenue_summary`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_filter_mode INT,
    IN p_sales_person VARCHAR(50),
    IN p_market_segment VARCHAR(50),
    IN p_company_id VARCHAR(50),
    IN p_group_by VARCHAR(20),
    IN p_view_by_time TINYINT,
    IN p_from_time VARCHAR(10),
    IN p_to_time VARCHAR(10)
)
    READS SQL DATA
BEGIN
    DECLARE v_prefix VARCHAR(50) DEFAULT '';
    DECLARE v_capacity DECIMAL(15,2) DEFAULT 0;
    DECLARE v_from_dt DATETIME;
    DECLARE v_to_dt DATETIME;

    SELECT COALESCE(prefix_booking_id, '') INTO v_prefix FROM hotel_settings ORDER BY id LIMIT 1;
    SELECT COUNT(*) * (DATEDIFF(COALESCE(p_to_date, CURRENT_DATE()), COALESCE(p_from_date, CURRENT_DATE())) + 1)
      INTO v_capacity FROM rooms WHERE COALESCE(is_internal, 0) = 0;
    SET v_capacity = GREATEST(v_capacity, 1);

    SET v_from_dt = CAST(CONCAT(CASE WHEN COALESCE(p_view_by_time, 0) = 1 THEN DATE_SUB(COALESCE(p_from_date, CURRENT_DATE()), INTERVAL 1 DAY) ELSE COALESCE(p_from_date, CURRENT_DATE()) END, ' ', COALESCE(NULLIF(p_from_time, ''), '00:00'), ':00') AS DATETIME);
    SET v_to_dt = CAST(CONCAT(COALESCE(p_to_date, CURRENT_DATE()), ' ', COALESCE(NULLIF(p_to_time, ''), '23:59'), ':59') AS DATETIME);

    DROP TEMPORARY TABLE IF EXISTS tmp_salesperson_revenue_base;
    CREATE TEMPORARY TABLE tmp_salesperson_revenue_base AS
    SELECT
        CONCAT(v_prefix, b.id) AS BookingCode,
        COALESCE(NULLIF(b.booking_name, ''), '') AS BookingName,
        DATE_FORMAT(b.arrival_date, '%d/%m/%Y') AS ArrivalDate,
        DATE_FORMAT(b.departure_date, '%d/%m/%Y') AS DepartureDate,
        CASE WHEN COALESCE(p_filter_mode, 1) = 1 THEN GREATEST(DATEDIFF(b.departure_date, b.arrival_date), 0) * (SELECT COUNT(*) FROM booking_rooms br0 WHERE br0.booking_id = b.id AND br0.status NOT IN (3,100)) ELSE COALESCE(rev.RoomNight, 0) END AS RoomNights,
        COALESCE(rev.FocRoomNights, 0) AS FocRoomNights,
        COALESCE((SELECT SUM(br1.adults + br1.children_qty + br1.babies) FROM booking_rooms br1 WHERE br1.booking_id = b.id AND br1.status NOT IN (3,100)), 0) AS GuestQty,
        COALESCE(NULLIF(c.name, ''), 'KHÁCH LẺ') AS CompanyName,
        COALESCE(NULLIF(m.name, ''), NULLIF(m.code, ''), '') AS MarketSegment,
        COALESCE(rev.RoomRevenue, 0) AS RoomRevenue,
        COALESCE(rev.FbRevenue, 0) AS FbRevenue,
        COALESCE(rev.OtherRevenue, 0) AS OtherRevenue,
        COALESCE(rev.RoomRevenue, 0) + COALESCE(rev.FbRevenue, 0) + COALESCE(rev.OtherRevenue, 0) AS TotalRevenue,
        COALESCE(NULLIF(b.sales_person, ''), '') AS SalesPersonCode,
        COALESCE(NULLIF(b.sales_person, ''), '') AS SalesPersonName,
        COALESCE(rev.HuRoomNights, 0) AS HuRoomNights,
        COALESCE(rev.OriginalAmount, 0) AS OriginalAmount
    FROM bookings b
    LEFT JOIN registration_statuses rs ON (rs.id = b.registration_status_id OR rs.booking_status_id = b.registration_status_id)
    LEFT JOIN companies c ON c.id = b.company_id
    LEFT JOIN markets m ON m.id = b.market_id
    LEFT JOIN (
        SELECT x.booking_id,
               SUM(CASE WHEN x.ServiceId IN ('RM','EB','ER','LO','TB','DN','GN','HN','HT','LH','MR','MS','NB','TO','WS','BF') THEN x.Amount ELSE 0 END) AS RoomRevenue,
               SUM(CASE WHEN x.DepartmentId = 'FB' OR x.ServiceId = 'FB' THEN x.Amount ELSE 0 END) AS FbRevenue,
               SUM(CASE WHEN x.ServiceId NOT IN ('RM','EB','ER','LO','TB','DN','GN','HN','HT','LH','MR','MS','NB','TO','WS','BF','FB') AND COALESCE(x.DepartmentId, '') <> 'FB' THEN x.Amount ELSE 0 END) AS OtherRevenue,
               SUM(CASE WHEN x.ServiceId = 'RM' AND x.is_room_night = 1 THEN 1 ELSE 0 END) AS RoomNight,
               SUM(CASE WHEN x.ServiceId = 'RM' AND x.is_room_night = 1 AND (x.RateCode LIKE '%FOC%' OR (x.Amount = 0 AND x.RateCode NOT LIKE '%HU%')) THEN 1 ELSE 0 END) AS FocRoomNights,
               SUM(CASE WHEN x.ServiceId = 'RM' AND x.is_room_night = 1 AND x.RateCode LIKE '%HU%' THEN 1 ELSE 0 END) AS HuRoomNights,
               SUM(CASE WHEN x.ServiceId IN ('RM','EB','ER','LO','TB','DN','GN','HN','HT','LH','MR','MS','NB','TO','WS','BF') THEN x.OriginalAmount ELSE 0 END) AS OriginalAmount
        FROM (
            SELECT COALESCE(br.booking_id, NULLIF(sb.RegisterID2, 0), NULLIF(sb.RegisterID1, 0)) AS booking_id, sb.ServiceId, sb.DepartmentId,
                   CASE WHEN rnb.bill_id IS NOT NULL AND sb.ServiceId = 'RM' THEN COALESCE(rnb.rate, 0) ELSE COALESCE(sb.Amount, 0) END AS Amount,
                   CASE WHEN rnb.is_room_night = 1 AND sb.ServiceId = 'RM' THEN 1 ELSE 0 END AS is_room_night,
                   COALESCE(rnb.rate_code, '') AS RateCode,
                   CASE WHEN sb.ServiceId IN ('RM','EB','ER','LO','TB','DN','GN','HN','HT','LH','MR','MS','NB','TO','WS','BF') THEN COALESCE(NULLIF(rnb.rate, 0), sb.Amount) ELSE 0 END AS OriginalAmount
            FROM service_bills sb
            LEFT JOIN booking_rooms br ON br.id = COALESCE(NULLIF(TRIM(sb.RentalRoomId1), ''), NULLIF(TRIM(sb.RentalRoomId2), ''))
            LEFT JOIN bookings bx ON bx.id = COALESCE(br.booking_id, NULLIF(sb.RegisterID2, 0), NULLIF(sb.RegisterID1, 0))
            LEFT JOIN room_night_bills rnb ON rnb.bill_id = sb.Ma
            WHERE COALESCE(sb.Edit, 0) = 0 AND COALESCE(sb.Status, 1) <> 3
              AND (
                  (COALESCE(p_filter_mode, 1) = 1 AND DATE(COALESCE(rnb.date, sb.Date)) BETWEEN COALESCE(bx.arrival_date, DATE(COALESCE(rnb.date, sb.Date))) AND COALESCE(bx.departure_date, DATE(COALESCE(rnb.date, sb.Date))))
                  OR (COALESCE(p_filter_mode, 1) = 2 AND (
                      (COALESCE(p_view_by_time, 0) = 0 AND DATE(COALESCE(rnb.date, sb.Date)) BETWEEN COALESCE(p_from_date, CURRENT_DATE()) AND COALESCE(p_to_date, CURRENT_DATE()))
                      OR (COALESCE(p_view_by_time, 0) = 1 AND CAST(CONCAT(DATE(COALESCE(rnb.date, sb.Date)), ' ', COALESCE(NULLIF(sb.OpenTime, ''), '00:00'), ':00') AS DATETIME) BETWEEN v_from_dt AND v_to_dt)
                  ))
              )
        ) x
        WHERE x.booking_id IS NOT NULL
        GROUP BY x.booking_id
    ) rev ON rev.booking_id = b.id
    WHERE b.deleted_at IS NULL AND b.status NOT IN (3,4)
      AND COALESCE(rs.is_availability, 1) = 1
      AND ((COALESCE(p_filter_mode, 1) = 1 AND b.arrival_date BETWEEN COALESCE(p_from_date, CURRENT_DATE()) AND COALESCE(p_to_date, CURRENT_DATE())) OR (COALESCE(p_filter_mode, 1) = 2 AND rev.booking_id IS NOT NULL))
      AND (COALESCE(p_sales_person, '') = '' OR FIND_IN_SET(COALESCE(b.sales_person, ''), REPLACE(p_sales_person, ' ', '')) > 0)
      AND (COALESCE(p_market_segment, '') = '' OR CAST(b.market_id AS CHAR) = p_market_segment OR m.code = p_market_segment)
      AND (COALESCE(p_company_id, '') = '' OR p_company_id = '0' OR CAST(b.company_id AS CHAR) = p_company_id);

    SELECT SalesPersonCode, SalesPersonName, ROUND(SUM(RoomNights) * 100 / v_capacity, 2) AS OccupancyRate, SUM(RoomNights) AS RoomNights, SUM(GuestQty) AS GuestQty, CASE WHEN SUM(RoomNights) > 0 THEN ROUND(SUM(RoomRevenue) / SUM(RoomNights), 0) ELSE 0 END AS ActualADR, CASE WHEN SUM(RoomNights - FocRoomNights - HuRoomNights) > 0 THEN ROUND(SUM(OriginalAmount) / SUM(RoomNights - FocRoomNights - HuRoomNights), 0) ELSE 0 END AS RackADR, SUM(RoomRevenue) AS RoomRevenue, SUM(FbRevenue) AS FbRevenue, SUM(OtherRevenue) AS OtherRevenue, SUM(RoomRevenue + FbRevenue + OtherRevenue) AS TotalRevenue FROM tmp_salesperson_revenue_base GROUP BY SalesPersonCode, SalesPersonName ORDER BY TotalRevenue DESC, SalesPersonName;
    DROP TEMPORARY TABLE IF EXISTS tmp_salesperson_revenue_base;
END
SQL);

        $db->unprepared('DROP PROCEDURE IF EXISTS rpt_salesperson_revenue_detail');
        $db->unprepared(<<<'SQL'
CREATE PROCEDURE `rpt_salesperson_revenue_detail`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_filter_mode INT,
    IN p_sales_person VARCHAR(50),
    IN p_market_segment VARCHAR(50),
    IN p_company_id VARCHAR(50),
    IN p_group_by VARCHAR(20),
    IN p_view_by_time TINYINT,
    IN p_from_time VARCHAR(10),
    IN p_to_time VARCHAR(10)
)
    READS SQL DATA
BEGIN
    DECLARE v_prefix VARCHAR(50) DEFAULT '';
    DECLARE v_from_dt DATETIME;
    DECLARE v_to_dt DATETIME;

    SELECT COALESCE(prefix_booking_id, '') INTO v_prefix FROM hotel_settings ORDER BY id LIMIT 1;
    SET v_from_dt = CAST(CONCAT(CASE WHEN COALESCE(p_view_by_time, 0) = 1 THEN DATE_SUB(COALESCE(p_from_date, CURRENT_DATE()), INTERVAL 1 DAY) ELSE COALESCE(p_from_date, CURRENT_DATE()) END, ' ', COALESCE(NULLIF(p_from_time, ''), '00:00'), ':00') AS DATETIME);
    SET v_to_dt = CAST(CONCAT(COALESCE(p_to_date, CURRENT_DATE()), ' ', COALESCE(NULLIF(p_to_time, ''), '23:59'), ':59') AS DATETIME);

    SELECT
        CONCAT(v_prefix, b.id) AS BookingCode,
        COALESCE(NULLIF(b.booking_name, ''), '') AS BookingName,
        DATE_FORMAT(b.arrival_date, '%d/%m/%Y') AS ArrivalDate,
        DATE_FORMAT(b.departure_date, '%d/%m/%Y') AS DepartureDate,
        CASE WHEN COALESCE(p_filter_mode, 1) = 1 THEN GREATEST(DATEDIFF(b.departure_date, b.arrival_date), 0) * (SELECT COUNT(*) FROM booking_rooms br0 WHERE br0.booking_id = b.id AND br0.status NOT IN (3,100)) ELSE COALESCE(rev.RoomNight, 0) END AS RoomNights,
        COALESCE(rev.FocRoomNights, 0) AS FocRoomNights,
        COALESCE((SELECT SUM(br1.adults + br1.children_qty + br1.babies) FROM booking_rooms br1 WHERE br1.booking_id = b.id AND br1.status NOT IN (3,100)), 0) AS GuestQty,
        COALESCE(NULLIF(c.name, ''), 'KHÁCH LẺ') AS CompanyName,
        COALESCE(NULLIF(m.name, ''), NULLIF(m.code, ''), '') AS MarketSegment,
        COALESCE(rev.RoomRevenue, 0) AS RoomRevenue,
        COALESCE(rev.FbRevenue, 0) AS FbRevenue,
        COALESCE(rev.OtherRevenue, 0) AS OtherRevenue,
        COALESCE(rev.RoomRevenue, 0) + COALESCE(rev.FbRevenue, 0) + COALESCE(rev.OtherRevenue, 0) AS TotalRevenue,
        COALESCE(NULLIF(b.sales_person, ''), '') AS SalesPersonName
    FROM bookings b
    LEFT JOIN registration_statuses rs ON (rs.id = b.registration_status_id OR rs.booking_status_id = b.registration_status_id)
    LEFT JOIN companies c ON c.id = b.company_id
    LEFT JOIN markets m ON m.id = b.market_id
    LEFT JOIN (
        SELECT x.booking_id,
               SUM(CASE WHEN x.ServiceId IN ('RM','EB','ER','LO','TB','DN','GN','HN','HT','LH','MR','MS','NB','TO','WS','BF') THEN x.Amount ELSE 0 END) AS RoomRevenue,
               SUM(CASE WHEN x.DepartmentId = 'FB' OR x.ServiceId = 'FB' THEN x.Amount ELSE 0 END) AS FbRevenue,
               SUM(CASE WHEN x.ServiceId NOT IN ('RM','EB','ER','LO','TB','DN','GN','HN','HT','LH','MR','MS','NB','TO','WS','BF','FB') AND COALESCE(x.DepartmentId, '') <> 'FB' THEN x.Amount ELSE 0 END) AS OtherRevenue,
               SUM(CASE WHEN x.ServiceId = 'RM' AND x.is_room_night = 1 THEN 1 ELSE 0 END) AS RoomNight,
               SUM(CASE WHEN x.ServiceId = 'RM' AND x.is_room_night = 1 AND (x.RateCode LIKE '%FOC%' OR (x.Amount = 0 AND x.RateCode NOT LIKE '%HU%')) THEN 1 ELSE 0 END) AS FocRoomNights
        FROM (
            SELECT COALESCE(br.booking_id, NULLIF(sb.RegisterID2, 0), NULLIF(sb.RegisterID1, 0)) AS booking_id, sb.ServiceId, sb.DepartmentId,
                   CASE WHEN rnb.bill_id IS NOT NULL AND sb.ServiceId = 'RM' THEN COALESCE(rnb.rate, 0) ELSE COALESCE(sb.Amount, 0) END AS Amount,
                   CASE WHEN rnb.is_room_night = 1 AND sb.ServiceId = 'RM' THEN 1 ELSE 0 END AS is_room_night,
                   COALESCE(rnb.rate_code, '') AS RateCode
            FROM service_bills sb
            LEFT JOIN booking_rooms br ON br.id = COALESCE(NULLIF(TRIM(sb.RentalRoomId1), ''), NULLIF(TRIM(sb.RentalRoomId2), ''))
            LEFT JOIN bookings bx ON bx.id = COALESCE(br.booking_id, NULLIF(sb.RegisterID2, 0), NULLIF(sb.RegisterID1, 0))
            LEFT JOIN room_night_bills rnb ON rnb.bill_id = sb.Ma
            WHERE COALESCE(sb.Edit, 0) = 0 AND COALESCE(sb.Status, 1) <> 3
              AND (
                  (COALESCE(p_filter_mode, 1) = 1 AND DATE(COALESCE(rnb.date, sb.Date)) BETWEEN COALESCE(bx.arrival_date, DATE(COALESCE(rnb.date, sb.Date))) AND COALESCE(bx.departure_date, DATE(COALESCE(rnb.date, sb.Date))))
                  OR (COALESCE(p_filter_mode, 1) = 2 AND (
                      (COALESCE(p_view_by_time, 0) = 0 AND DATE(COALESCE(rnb.date, sb.Date)) BETWEEN COALESCE(p_from_date, CURRENT_DATE()) AND COALESCE(p_to_date, CURRENT_DATE()))
                      OR (COALESCE(p_view_by_time, 0) = 1 AND CAST(CONCAT(DATE(COALESCE(rnb.date, sb.Date)), ' ', COALESCE(NULLIF(sb.OpenTime, ''), '00:00'), ':00') AS DATETIME) BETWEEN v_from_dt AND v_to_dt)
                  ))
              )
        ) x
        WHERE x.booking_id IS NOT NULL
        GROUP BY x.booking_id
    ) rev ON rev.booking_id = b.id
    WHERE b.deleted_at IS NULL AND b.status NOT IN (3,4)
      AND COALESCE(rs.is_availability, 1) = 1
      AND ((COALESCE(p_filter_mode, 1) = 1 AND b.arrival_date BETWEEN COALESCE(p_from_date, CURRENT_DATE()) AND COALESCE(p_to_date, CURRENT_DATE())) OR (COALESCE(p_filter_mode, 1) = 2 AND rev.booking_id IS NOT NULL))
      AND (COALESCE(p_sales_person, '') = '' OR FIND_IN_SET(COALESCE(b.sales_person, ''), REPLACE(p_sales_person, ' ', '')) > 0)
      AND (COALESCE(p_market_segment, '') = '' OR CAST(b.market_id AS CHAR) = p_market_segment OR m.code = p_market_segment)
      AND (COALESCE(p_company_id, '') = '' OR p_company_id = '0' OR CAST(b.company_id AS CHAR) = p_company_id)
    ORDER BY SalesPersonName, ArrivalDate, BookingCode;
END
SQL);
    }

    private function fixInhouseGuests($db): void
    {
        $db->unprepared('DROP PROCEDURE IF EXISTS rpt_inhouse_guests');
        $db->unprepared(<<<'SQL'
CREATE PROCEDURE `rpt_inhouse_guests`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_company_id BIGINT,
    IN p_booking_id BIGINT,
    IN p_view_agency TINYINT,
    IN p_show_booking TINYINT,
    IN p_show_note TINYINT
)
    READS SQL DATA
BEGIN
    DECLARE v_system_date DATE;
    SELECT DATE(system_date) INTO v_system_date FROM system_date_rolls ORDER BY id DESC LIMIT 1;
    SET v_system_date = COALESCE(v_system_date, CURRENT_DATE());

    WITH RECURSIVE report_dates AS (
        SELECT p_from_date AS stay_date WHERE p_from_date IS NOT NULL AND p_to_date IS NOT NULL AND p_from_date <= p_to_date
        UNION ALL
        SELECT DATE_ADD(stay_date, INTERVAL 1 DAY) FROM report_dates WHERE stay_date < p_to_date
    ),
    posted_room_nights AS (
        SELECT DISTINCT sb.RentalRoomId1 AS rental_room_id, DATE(rnb.date) AS stay_date
        FROM service_bills AS sb
        INNER JOIN room_night_bills AS rnb ON rnb.bill_id = sb.Ma AND rnb.is_room_night = 1
        WHERE sb.ServiceId = 'RM' AND sb.Edit = 0 AND sb.RentalRoomId1 IS NOT NULL
    ),
    eligible_room_days AS (
        SELECT br.id AS rental_room_id, prn.stay_date
        FROM posted_room_nights AS prn
        INNER JOIN booking_rooms AS br ON br.id = prn.rental_room_id
        INNER JOIN report_dates AS rd ON rd.stay_date = prn.stay_date
        WHERE prn.stay_date < v_system_date AND br.status IN (1, 2, 100)
          AND (br.status <> 100 OR COALESCE(br.ActutalNumOfDays, 0) <> 0)
          AND prn.stay_date BETWEEN DATE(br.arrival_date) AND DATE(COALESCE(br.CheckoutDate, br.departure_date))
        UNION
        SELECT br.id AS rental_room_id, rd.stay_date
        FROM booking_rooms AS br
        INNER JOIN report_dates AS rd ON rd.stay_date >= v_system_date AND rd.stay_date >= DATE(br.arrival_date)
           AND rd.stay_date <= DATE_ADD(DATE(br.arrival_date), INTERVAL GREATEST(COALESCE(br.ActutalNumOfDays, 0) - IF(COALESCE(br.is_day_use, 0) = 1, 0, 1), 0) DAY)
        WHERE br.status = 1 AND (COALESCE(br.ActutalNumOfDays, 0) <> 0 OR COALESCE(br.is_day_use, 0) = 1)
          AND br.room_number IS NOT NULL AND br.room_number NOT LIKE '0%'
          AND rd.stay_date <= DATE(COALESCE(br.CheckoutDate, br.departure_date))
        UNION
        SELECT br.id AS rental_room_id, prn.stay_date
        FROM posted_room_nights AS prn
        INNER JOIN booking_rooms AS br ON br.id = prn.rental_room_id
        INNER JOIN report_dates AS rd ON rd.stay_date = prn.stay_date
        WHERE prn.stay_date >= v_system_date AND br.status = 1
          AND prn.stay_date BETWEEN DATE(br.arrival_date) AND DATE(COALESCE(br.CheckoutDate, br.departure_date))
        UNION
        SELECT br.id AS rental_room_id, v_system_date AS stay_date
        FROM booking_rooms AS br
        INNER JOIN report_dates AS rd ON rd.stay_date = v_system_date
        WHERE br.status = 1 AND DATE(COALESCE(br.CheckoutDate, br.departure_date)) = v_system_date
          AND v_system_date BETWEEN DATE(br.arrival_date) AND DATE(COALESCE(br.CheckoutDate, br.departure_date))
          AND EXISTS (SELECT 1 FROM posted_room_nights AS previous_night WHERE previous_night.rental_room_id = br.id AND previous_night.stay_date = DATE_SUB(v_system_date, INTERVAL 1 DAY))
    ),
    report_rows AS (
        SELECT
            erd.stay_date AS StayDate,
            DATE_FORMAT(erd.stay_date, '%d-%m-%Y') AS StayDateGroup,
            CONCAT(COALESCE(hs.prefix_booking_id, ''), b.id) AS BookingId,
            br.id AS RentalRoomId,
            brg.guest_id AS CustomerId,
            br.room_number AS Room,
            COALESCE(NULLIF(rf.name, ''), '---') AS RoomKind,
            COALESCE(NULLIF(rc.code, ''), '---') AS RoomType,
            b.booking_name AS BookingName,
            TRIM(CONCAT_WS(' ', NULLIF(g.title, ''), g.full_name)) AS Guest,
            DATE_FORMAT(COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date), '%d-%m-%Y') AS ArrivalDate,
            DATE_FORMAT(br.departure_date, '%d-%m-%Y') AS DepartureDate,
            br.ActutalNumOfDays AS NumOfDays,
            COALESCE(NULLIF(n.nationality_name_en, ''), NULLIF(n.nationality_name, ''), NULLIF(g.nationality_code, ''), 'Unidentified') AS NationalityName,
            COALESCE(NULLIF(g.nationality_code, ''), '---') AS Nationality,
            CASE WHEN g.title IN ('Mr.', 'Dr.') THEN 'M' ELSE 'F' END AS Gender,
            CASE WHEN COALESCE(p_show_note, 0) = 1 THEN COALESCE(NULLIF(br.note, ''), NULLIF(b.note, ''), '') ELSE '' END AS Note,
            COALESCE(NULLIF(b.note, ''), NULLIF(br.note, ''), '') AS BookingNote,
            b.company_id AS CompanyId,
            COALESCE(NULLIF(c.name, ''), 'Khách lẻ') AS Company,
            CASE WHEN COALESCE(p_view_agency, 0) = 1 THEN CONCAT(COALESCE(b.company_id, 0), ':', COALESCE(NULLIF(c.name, ''), 'Khách lẻ')) ELSE 'ALL' END AS AgencyGroupKey,
            CASE WHEN COALESCE(p_view_agency, 0) = 1 THEN COALESCE(NULLIF(c.name, ''), 'Khách lẻ') ELSE '' END AS AgencyLabel,
            CONCAT(b.id, ':', COALESCE(b.booking_name, '')) AS BookingGroupKey,
            COALESCE(r.orders, 999999) AS RoomOrder,
            brg.is_primary AS IsMainGuest
        FROM eligible_room_days AS erd
        INNER JOIN booking_rooms AS br ON br.id = erd.rental_room_id
        INNER JOIN bookings AS b ON b.id = br.booking_id
        LEFT JOIN registration_statuses AS rs ON (rs.id = b.registration_status_id OR rs.booking_status_id = b.registration_status_id)
        INNER JOIN booking_room_guests AS brg ON brg.booking_room_id = br.id
           AND COALESCE(brg.status, 1) IN (0, 1, 2, 100)
           AND NOT (COALESCE(brg.status, 1) = 2 AND brg.actual_checkout_date IS NOT NULL AND DATE(brg.actual_checkout_date) < erd.stay_date)
        INNER JOIN guests AS g ON g.id = brg.guest_id
        LEFT JOIN rooms AS r ON r.room_number = br.room_number
        LEFT JOIN room_forms AS rf ON rf.id = COALESCE(r.room_form_id, br.RoomKind)
        LEFT JOIN room_classes AS rc ON rc.id = br.room_class_id
        LEFT JOIN companies AS c ON c.id = b.company_id
        LEFT JOIN nationalities AS n ON n.id = (SELECT n2.id FROM nationalities AS n2 WHERE n2.nationality_id = g.nationality_code OR n2.nationality_code = g.nationality_code ORDER BY (n2.nationality_id = g.nationality_code) DESC, n2.id LIMIT 1)
        LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(id) FROM hotel_settings)
        WHERE COALESCE(rs.is_availability, 1) = 1
          AND (p_company_id IS NULL OR p_company_id = 0 OR b.company_id = p_company_id)
          AND (p_booking_id IS NULL OR p_booking_id = 0 OR b.id = p_booking_id)
    ),
    nationality_totals AS (
        SELECT NationalityName, COUNT(*) AS NationalityGuestCount, COUNT(DISTINCT RentalRoomId) AS NationalityRoomCount,
               SUM(Gender = 'M') AS NationalityMaleCount, SUM(Gender = 'F') AS NationalityFemaleCount, SUM(Gender NOT IN ('M', 'F')) AS NationalityOtherCount
        FROM report_rows GROUP BY NationalityName
    ),
    report_totals AS (
        SELECT COUNT(*) AS TotalGuest, COUNT(DISTINCT RentalRoomId) AS TotalRoom FROM report_rows
    )
    SELECT
        report_rows.*,
        (report_rows.Gender = 'M') AS GenderMale,
        (report_rows.Gender = 'F') AS GenderFemale,
        (report_rows.Gender NOT IN ('M', 'F')) AS GenderOther,
        nationality_totals.NationalityGuestCount,
        nationality_totals.NationalityRoomCount,
        COALESCE(ROUND(nationality_totals.NationalityGuestCount * 100 / NULLIF(report_totals.TotalGuest, 0), 2), 0.00) AS NationalityPercent,
        nationality_totals.NationalityMaleCount,
        nationality_totals.NationalityFemaleCount,
        nationality_totals.NationalityOtherCount,
        report_totals.TotalGuest,
        report_totals.TotalRoom,
        COALESCE(p_view_agency, 0) AS ViewAgency,
        COALESCE(p_show_booking, 0) AS ShowBooking
    FROM report_rows
    INNER JOIN nationality_totals ON nationality_totals.NationalityName = report_rows.NationalityName
    CROSS JOIN report_totals
    ORDER BY report_rows.StayDate, IF(COALESCE(p_view_agency, 0) = 1, report_rows.Company, ''), report_rows.BookingId, report_rows.RoomOrder, report_rows.RentalRoomId, report_rows.IsMainGuest DESC, report_rows.Guest;
END
SQL);
    }

    private function fixReturningGuests($db): void
    {
        $db->unprepared('DROP PROCEDURE IF EXISTS rpt_returning_guests');
        $db->unprepared(<<<'SQL'
CREATE PROCEDURE `rpt_returning_guests`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_filter_by_stay TINYINT
)
    READS SQL DATA
BEGIN
    WITH base_rows AS (
        SELECT
            g.id AS guest_id,
            g.passport_number AS passport,
            g.full_name AS guest_name,
            b.id AS booking_id,
            br.id AS rental_room_id,
            br.room_number,
            rc.code AS room_type,
            br.rate,
            COALESCE(brg.actual_arrival_date, br.arrival_date) AS arrival_date,
            COALESCE(brg.actual_checkout_date, br.departure_date) AS departure_date,
            c.name AS company,
            CONCAT(b.id, '|', br.arrival_date, '|', br.departure_date) AS visit_key
        FROM booking_room_guests AS brg
        INNER JOIN guests AS g ON g.id = brg.guest_id
        INNER JOIN booking_rooms AS br ON br.id = brg.booking_room_id
        INNER JOIN bookings AS b ON b.id = br.booking_id
        LEFT JOIN rooms AS r ON r.room_number = br.room_number
        LEFT JOIN room_classes AS rc ON rc.id = br.room_class_id
        LEFT JOIN companies AS c ON c.id = b.company_id
        WHERE b.deleted_at IS NULL
          AND br.deleted_at IS NULL
          AND COALESCE(brg.status, br.status, 0) IN (0, 1, 2)
          AND NULLIF(TRIM(g.passport_number), '') IS NOT NULL
          AND g.passport_number <> '[MASKED:PP:DA39A3EE]'
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
    ),
    passport_single_room AS (
        SELECT passport, booking_id FROM base_rows GROUP BY passport, booking_id HAVING COUNT(*) = 1
    ),
    returning_passports AS (
        SELECT passport FROM passport_single_room GROUP BY passport HAVING COUNT(*) > 1
    ),
    in_period_guests AS (
        SELECT DISTINCT b.passport, b.guest_id
        FROM base_rows AS b
        INNER JOIN returning_passports AS rp ON rp.passport = b.passport
        WHERE ((b.arrival_date BETWEEN p_from_date AND p_to_date) OR (b.departure_date BETWEEN p_from_date AND p_to_date) OR (p_from_date < b.arrival_date AND p_to_date > b.departure_date))
    ),
    filtered_rows AS (
        SELECT b.* FROM base_rows AS b
        WHERE (COALESCE(p_filter_by_stay, 0) = 0 AND b.passport IN (SELECT passport FROM in_period_guests))
           OR (COALESCE(p_filter_by_stay, 0) = 1 AND b.guest_id IN (SELECT guest_id FROM in_period_guests))
    )
    SELECT
        DENSE_RANK() OVER (ORDER BY fr.passport) AS STT,
        fr.passport AS Passport,
        fr.guest_name AS GuestName,
        CONCAT(COALESCE(hs.prefix_booking_id, ''), fr.booking_id) AS BookingId,
        fr.room_number AS Room,
        fr.room_type AS RoomType,
        fr.rate AS Rate,
        DATE_FORMAT(fr.arrival_date, '%d-%m-%Y') AS ArrivalDate,
        DATE_FORMAT(fr.departure_date, '%d-%m-%Y') AS DepartureDate,
        fr.company AS Company,
        fr.visit_key AS VisitKey
    FROM filtered_rows AS fr
    LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(id) FROM hotel_settings)
    ORDER BY fr.passport, fr.booking_id, fr.arrival_date, fr.room_number;
END
SQL);
    }

    private function fixExpectedRoomRevenue($db): void
    {
        $db->unprepared('DROP PROCEDURE IF EXISTS rpt_expected_room_revenue_night_audit');
        $db->unprepared(<<<'SQL'
CREATE PROCEDURE `rpt_expected_room_revenue_night_audit`(IN p_date DATE)
    READS SQL DATA
BEGIN
    DECLARE v_prefix VARCHAR(50) DEFAULT '';
    SELECT COALESCE(prefix_booking_id, '') INTO v_prefix FROM hotel_settings ORDER BY id LIMIT 1;

    WITH eligible_rooms AS (
        SELECT
            br.id AS BookingRoomId,
            br.booking_id AS BookingId,
            br.room_number AS Room,
            br.arrival_date AS ArrivalDate,
            COALESCE(b.departure_date, br.departure_date) AS DepartureDate,
            br.note AS RoomNote,
            br.rate AS RoomRate,
            b.booking_name AS BookingName,
            b.company_id AS CompanyId,
            b.note AS BookingNote
        FROM booking_rooms br
        INNER JOIN bookings b ON b.id = br.booking_id
        LEFT JOIN registration_statuses rs ON (rs.id = b.registration_status_id OR rs.booking_status_id = b.registration_status_id)
        LEFT JOIN rooms r ON r.room_number = br.room_number
        WHERE br.status IN (0, 1)
          AND br.deleted_at IS NULL
          AND COALESCE(rs.is_availability, 1) = 1
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
          AND (
              (br.arrival_date <= p_date AND (br.departure_date > p_date OR b.departure_date > p_date))
              OR (br.arrival_date = p_date AND br.departure_date = p_date AND br.status = 1)
          )
    ), posted_rm_raw AS (
        SELECT
            sb.Ma AS SourceId,
            COALESCE(sbd.Ma, 0) AS DetailNo,
            COALESCE(NULLIF(TRIM(sb.RentalRoomId1), ''), sb.RentalRoomId2) AS BookingRoomId,
            COALESCE(sbd.DescriptionServive, sb.DescriptionServive, 'Dịch vụ phòng nghỉ') AS ServiceName,
            COALESCE(rnb.rate, sbd.Amount, sb.Amount, 0) AS RateTotal,
            COALESCE(sb.Guest, '') AS GuestSnapshot
        FROM service_bills sb
        LEFT JOIN service_bill_details sbd ON sbd.BillServiceId = sb.Ma
        LEFT JOIN room_night_bills rnb ON rnb.bill_id = sb.Ma AND rnb.is_room_night = 1
        WHERE COALESCE(sb.Edit, 0) = 0
          AND COALESCE(sbd.ServiceId, sb.ServiceId) = 'RM'
          AND (rnb.date = p_date OR (rnb.bill_id IS NULL AND DATE(sb.Date) = p_date))
    ), posted_rm AS (
        SELECT
            MIN(SourceId) AS SourceId,
            MIN(DetailNo) AS DetailNo,
            BookingRoomId,
            'RM' AS ServiceId,
            MAX(ServiceName) AS ServiceName,
            SUM(RateTotal) AS RateTotal,
            MAX(GuestSnapshot) AS GuestSnapshot
        FROM posted_rm_raw
        GROUP BY BookingRoomId
    ), projected_rm AS (
        SELECT
            0 AS SourceId,
            0 AS DetailNo,
            er.BookingRoomId,
            'RM' AS ServiceId,
            'Dịch vụ phòng nghỉ' AS ServiceName,
            COALESCE(
                NULLIF(er.RoomRate, 0),
                (
                    SELECT rnb2.rate
                    FROM room_night_bills rnb2
                    INNER JOIN service_bills sb2 ON sb2.Ma = rnb2.bill_id
                    WHERE sb2.RentalRoomId1 = er.BookingRoomId AND COALESCE(sb2.Edit, 0) = 0
                    ORDER BY rnb2.date DESC
                    LIMIT 1
                ),
                0
            ) AS RateTotal,
            '' AS GuestSnapshot
        FROM eligible_rooms er
        WHERE NOT EXISTS (SELECT 1 FROM posted_rm_raw pm WHERE pm.BookingRoomId = er.BookingRoomId)
    ), report_rows AS (
        SELECT * FROM posted_rm
        UNION ALL
        SELECT * FROM projected_rm
    ), primary_guest AS (
        SELECT booking_room_id, guest_id, ROW_NUMBER() OVER (PARTITION BY booking_room_id ORDER BY is_primary DESC, id ASC) AS row_no
        FROM booking_room_guests
        WHERE COALESCE(status, 0) <> 3
    )
    SELECT
        ROW_NUMBER() OVER (ORDER BY er.Room, er.BookingId, rr.SourceId, rr.DetailNo) AS STT,
        CONCAT(v_prefix, er.BookingId) AS BookingCode,
        COALESCE(NULLIF(rr.GuestSnapshot, ''), NULLIF(TRIM(g.full_name), ''), er.BookingName, '') AS Guest,
        COALESCE(er.Room, '') AS Room,
        DATE_FORMAT(er.ArrivalDate, '%d-%m-%Y') AS ArrivalDate,
        DATE_FORMAT(er.DepartureDate, '%d-%m-%Y') AS DepartureDate,
        rr.ServiceId,
        COALESCE(NULLIF(hs.name, ''), NULLIF(rr.ServiceName, ''), rr.ServiceId, '') AS ServiceName,
        rr.RateTotal,
        COALESCE(c.name, c.trading_name, c.code, '') AS Company,
        COALESCE(NULLIF(er.RoomNote, ''), er.BookingNote, '') AS NoteBooking
    FROM report_rows rr
    INNER JOIN eligible_rooms er ON er.BookingRoomId = rr.BookingRoomId
    LEFT JOIN primary_guest pg ON pg.booking_room_id = er.BookingRoomId AND pg.row_no = 1
    LEFT JOIN guests g ON g.id = pg.guest_id
    LEFT JOIN hotel_services hs ON hs.code = rr.ServiceId
        AND hs.id = (SELECT MIN(hs0.id) FROM hotel_services hs0 WHERE hs0.code = rr.ServiceId)
    LEFT JOIN companies c ON c.id = er.CompanyId
    ORDER BY er.Room, er.BookingId, rr.SourceId, rr.DetailNo;
END
SQL);
    }
};
