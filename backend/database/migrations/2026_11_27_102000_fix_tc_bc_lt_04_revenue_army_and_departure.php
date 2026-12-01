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

        $this->updateRevenueArmy($db);
        $this->updateRevenueByDepartureDate($db);
    }

    public function down(): void
    {
        // Idempotent forward-fix migration.
    }

    private function updateRevenueArmy($db): void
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
                  LEFT JOIN booking_rooms br ON br.id = COALESCE(NULLIF(sb.RentalRoomId2, 0), NULLIF(sb.RentalRoomId1, 0))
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
        LEFT JOIN booking_rooms br ON br.id = COALESCE(NULLIF(sb.RentalRoomId1, 0), NULLIF(sb.RentalRoomId2, 0))
        WHERE sb.ServiceId = 'RM'
          AND rnb.date <= v_report_date
          AND COALESCE(br.booking_id, NULLIF(sb.RegisterID2, 0), NULLIF(sb.RegisterID1, 0)) IN (SELECT booking_id FROM eligible_bookings)

        UNION ALL

        SELECT
            COALESCE(br.booking_id, NULLIF(sb.RegisterID2, 0), NULLIF(sb.RegisterID1, 0)) AS booking_id,
            UPPER(COALESCE(sb.ServiceId, '')) AS ServiceId,
            DATE(sb.Date) AS rev_date,
            COALESCE(sb.Amount, 0) AS total_amt
        FROM service_bills sb
        LEFT JOIN booking_rooms br ON br.id = COALESCE(NULLIF(sb.RentalRoomId2, 0), NULLIF(sb.RentalRoomId1, 0))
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

    private function updateRevenueByDepartureDate($db): void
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
                ELSE COALESCE(pt.room_number, '')
            END AS CodeBooking,
            COALESCE(pt.room_number, '') AS RoomNumber,
            COALESCE(c.name, c.trading_name, c.code, '') AS Company,
            COALESCE(dk.booking_name, k.full_name, sb.Guest, '') AS GuestName,
            COALESCE(pt.arrival_date, dk.arrival_date) AS arrival_date,
            CASE
                WHEN COALESCE(pt.room_number, '') LIKE '0%' THEN COALESCE(pay.date, pt.departure_date, dk.departure_date)
                WHEN sb.ServiceId = 'RM' THEN COALESCE(pt.departure_date, dk.departure_date)
                ELSE COALESCE(dk.departure_date, pt.departure_date)
            END AS departure_date,
            UPPER(COALESCE(sbd.ServiceId, sb.ServiceId, '')) AS service_code,
            UPPER(COALESCE(sbd.DepartmentId, sb.DepartmentId, '')) AS department,
            COALESCE(sbd.Amount, sb.Amount, 0) AS amount
        FROM service_bills sb
        LEFT JOIN service_bill_details sbd ON sbd.BillServiceId = sb.Ma
        LEFT JOIN payments pay ON pay.id = sb.PaymentId AND COALESCE(pay.edit_flag, 0) = 0 AND pay.deleted_at IS NULL
        LEFT JOIN payment_methods pm ON pm.code = pay.payment_method_id OR CAST(pm.id AS CHAR) = pay.payment_method_id
        LEFT JOIN booking_rooms pt ON pt.id = CASE WHEN sb.ServiceId = 'RM' THEN COALESCE(NULLIF(sb.RentalRoomId1, 0), NULLIF(sb.RentalRoomId2, 0)) ELSE COALESCE(NULLIF(sb.RentalRoomId2, 0), NULLIF(sb.RentalRoomId1, 0)) END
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
        MAX(filtered_items.CodeBooking) AS CodeBooking,
        CASE WHEN COALESCE(p_group_by_booking, 0) = 1 THEN '' ELSE MAX(filtered_items.RoomNumber) END AS RoomNumber,
        MAX(filtered_items.Company) AS Company,
        MAX(filtered_items.GuestName) AS GuestName,
        DATE_FORMAT(MAX(filtered_items.arrival_date), '%d/%m/%Y') AS Arrival,
        DATE_FORMAT(MAX(filtered_items.departure_date), '%d/%m/%Y') AS Departure,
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
    FROM filtered_items
    LEFT JOIN payment_methods_by_booking pmb ON pmb.booking_id = filtered_items.booking_id
    GROUP BY
        COALESCE(CAST(filtered_items.booking_id AS CHAR), filtered_items.CodeBooking),
        CASE WHEN COALESCE(p_group_by_booking, 0) = 1 THEN '' ELSE filtered_items.RoomNumber END
    ORDER BY MAX(filtered_items.CodeBooking), RoomNumber;
END
SQL);
    }
};
