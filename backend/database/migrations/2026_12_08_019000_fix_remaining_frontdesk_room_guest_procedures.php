<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        (new ReportProcedurePatch)->apply($this->patches(), false);
    }

    public function down(): void
    {
        (new ReportProcedurePatch)->apply($this->patches(), true);
    }

    private function patches(): array
    {
        return [
            'rpt_room_moves' => [
                [
                    "        CONCAT(COALESCE(hs.prefix_booking_id, 'GAL'), old_br.booking_id) AS BookingCode,\n        old_br.booking_id AS BookingId,\n        CONCAT(COALESCE(hs.prefix_booking_id, 'GAL'), new_br.booking_id) AS BookingCode1,",
                    "        CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), old_br.booking_id) AS BookingCode,\n        old_br.booking_id AS BookingId,\n        CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), new_br.booking_id) AS BookingCode1,",
                ],
                [
                    "DATE_FORMAT(old_br.actual_arrival_date, '%d-%m-%Y') AS ArrivalDate,",
                    "DATE_FORMAT(old_br.actual_arrival_date, '%d/%m/%Y') AS ArrivalDate,",
                ],
                [
                    "DATE_FORMAT(brg.actual_arrival_date, '%d-%m-%Y') AS ArrivalDate1,",
                    "DATE_FORMAT(brg.actual_arrival_date, '%d/%m/%Y') AS ArrivalDate1,",
                ],
            ],
            'rpt_cancelled_rooms' => [
                [
                    "        CONCAT(COALESCE(hs.prefix_booking_id, 'GAL'), b.id) AS BookingCode,",
                    "        CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), b.id) AS BookingCode,",
                ],
            ],
            'rpt_room_special_requests' => [
                [
                    "        CONCAT(COALESCE(hs.prefix_booking_id, ''), b.id) AS BookingId,",
                    "        CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), b.id) AS BookingId,",
                ],
            ],
            'rpt_unpaid_service_bills' => [
                [
                    "        DATE_FORMAT(b.Date, '%d-%m-%Y') AS DateFormatted,",
                    "        DATE_FORMAT(b.Date, '%d/%m/%Y') AS DateFormatted,",
                ],
                [
                    "        COALESCE(DATE_FORMAT(COALESCE(b.PtArrivalDate, dk.arrival_date), '%d-%m-%Y'), '') AS ArrivalDate,\n        COALESCE(DATE_FORMAT(COALESCE(b.PtDepartureDate, dk.departure_date), '%d-%m-%Y'), '') AS DepartureDate,",
                    "        COALESCE(DATE_FORMAT(COALESCE(b.PtArrivalDate, dk.arrival_date), '%d/%m/%Y'), '') AS ArrivalDate,\n        COALESCE(DATE_FORMAT(COALESCE(b.PtDepartureDate, dk.departure_date), '%d/%m/%Y'), '') AS DepartureDate,",
                ],
            ],
            'rpt_revenue_by_departure_date' => [
                [
                    <<<'SQL'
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
            NULLIF(TRIM(pt.CheckoutTime), '') AS checkout_time,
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
SQL,
                    <<<'SQL'
    WITH pay_by_pid AS (
        SELECT
            p.payment_id,
            MAX(p.date) AS pay_date,
            MAX(CASE WHEN COALESCE(pm.is_free, 0) = 1 THEN 1 ELSE 0 END) AS is_free
        FROM payments p
        LEFT JOIN payment_methods pm ON pm.code = p.payment_method_id OR CAST(pm.id AS CHAR) = p.payment_method_id
        WHERE COALESCE(p.edit_flag, 0) = 0
          AND p.deleted_at IS NULL
          AND p.payment_id IS NOT NULL
        GROUP BY p.payment_id
    ), bill_items AS (
        SELECT
            COALESCE(NULLIF(sb.RegisterID1, 0), NULLIF(sb.RegisterID2, 0), pt.booking_id) AS booking_id,
            CASE
                WHEN COALESCE(NULLIF(sb.RegisterID1, 0), NULLIF(sb.RegisterID2, 0), pt.booking_id) IS NOT NULL
                    THEN CONCAT(COALESCE(NULLIF(v_division, ''), 'BK'), CAST(COALESCE(NULLIF(sb.RegisterID1, 0), NULLIF(sb.RegisterID2, 0), pt.booking_id) AS CHAR))
                ELSE COALESCE(NULLIF(pt.room_number, ''), NULLIF(sb.CustomerId2, ''), '')
            END AS CodeBooking,
            COALESCE(pt.id, '') AS RoomCode,
            COALESCE(pt.room_number, '') AS RoomNumber,
            COALESCE(pt.status, dk.status, 0) AS room_status,
            COALESCE(c.name, c.trading_name, c.code, '') AS Company,
            COALESCE(dk.booking_name, k.full_name, sb.Guest, '') AS GuestName,
            CASE
                WHEN COALESCE(p_group_by_booking, 0) = 1 THEN COALESCE(pt.arrival_date, dk.arrival_date)
                ELSE COALESCE(dk.arrival_date, pt.arrival_date)
            END AS arrival_date,
            CASE
                WHEN COALESCE(pt.room_number, '') LIKE '0%' THEN COALESCE(pay.pay_date, pt.departure_date, dk.departure_date)
                ELSE COALESCE(dk.departure_date, pt.departure_date)
            END AS departure_date,
            UPPER(COALESCE(sbd.ServiceId, sb.ServiceId, '')) AS service_code,
            NULLIF(TRIM(pt.CheckoutTime), '') AS checkout_time,
            UPPER(COALESCE(sbd.DepartmentId, sb.DepartmentId, '')) AS department,
            COALESCE(sbd.Amount, sb.Amount, 0) AS amount
        FROM service_bills sb
        LEFT JOIN service_bill_details sbd ON sbd.BillServiceId = sb.Ma
        LEFT JOIN pay_by_pid pay ON pay.payment_id = sb.PaymentId
        LEFT JOIN booking_rooms pt ON pt.id = CASE WHEN sb.ServiceId = 'RM' THEN COALESCE(NULLIF(sb.RentalRoomId1, ''), NULLIF(sb.RentalRoomId2, '')) ELSE COALESCE(NULLIF(sb.RentalRoomId2, ''), NULLIF(sb.RentalRoomId1, '')) END
        LEFT JOIN bookings dk ON dk.id = COALESCE(NULLIF(sb.RegisterID1, 0), NULLIF(sb.RegisterID2, 0), pt.booking_id)
        LEFT JOIN guests k ON CAST(k.id AS CHAR) = CAST(sb.CustomerId2 AS CHAR)
        LEFT JOIN companies c ON c.id = dk.company_id
        WHERE COALESCE(sb.Edit, 0) = 0
          AND (pay.payment_id IS NULL OR pay.is_free = 0)
SQL,
                ],
            ],
            'rpt_room_rate_statistics' => [
                [
                    "    SELECT COALESCE(prefix_booking_id, '') INTO v_division FROM hotel_settings LIMIT 1;",
                    "    SELECT COALESCE(NULLIF(prefix_booking_id, ''), 'BK') INTO v_division FROM hotel_settings ORDER BY id LIMIT 1;",
                ],
                [
                    <<<'SQL'
        FROM booking_rooms pt
        WHERE COALESCE(pt.rate_code, '') <> ''
          AND pt.room_number NOT LIKE '0%'
          AND pt.status NOT IN (3, 4)
          AND (
              COALESCE(p_rate_code, '') = ''
              OR FIND_IN_SET(pt.rate_code, p_rate_code) > 0
          )
SQL,
                    <<<'SQL'
        FROM booking_rooms pt
        LEFT JOIN bookings dk_filter ON dk_filter.id = pt.booking_id
        LEFT JOIN rooms rm_filter ON rm_filter.room_number = pt.room_number
        WHERE COALESCE(pt.rate_code, '') <> ''
          AND pt.deleted_at IS NULL
          AND (dk_filter.id IS NULL OR (dk_filter.deleted_at IS NULL AND dk_filter.status NOT IN (3, 4)))
          AND COALESCE(rm_filter.is_internal, 0) = 0
          AND (pt.room_number IS NULL OR pt.room_number NOT LIKE '0%')
          AND pt.status NOT IN (3, 4)
          AND (
              COALESCE(p_rate_code, '') = ''
              OR FIND_IN_SET(pt.rate_code, REPLACE(p_rate_code, ' ', '')) > 0
          )
SQL,
                ],
            ],
            'rpt_complimentary_rooms' => [
                [
                    "    SELECT COALESCE(CAST(value AS UNSIGNED), 1) INTO v_tach_foc\n    FROM hotel_configs WHERE name = 'TachFOC' LIMIT 1;",
                    "    SELECT CASE WHEN LOWER(TRIM(COALESCE(MAX(value), '1'))) IN ('1', 'true', 'yes') THEN 1 ELSE 0 END INTO v_tach_foc\n    FROM hotel_configs WHERE name = 'TachFOC';",
                ],
                [
                    "               b.note, b.company_id\n        FROM room_days rd",
                    "               b.note, b.company_id, b.booking_name\n        FROM room_days rd",
                ],
                [
                    <<<'SQL'
    SELECT e.stay_date AS StayDateGroup, e.booking_id AS BookingId, e.id AS RentalRoomId,
           TRIM(CONCAT_WS(' ', NULLIF(g.title, ''), g.full_name)) AS GuestName,
           e.room_number AS Room,
           DATE_FORMAT(e.arrival_date, '%d/%m/%Y') AS ArrivalDate,
           DATE_FORMAT(e.departure_date, '%d/%m/%Y') AS DepartureDate,
           c.name AS Company,
           CASE
               WHEN e.daily_rate_code LIKE 'FOC OWN%' THEN 'FOC OWNER'
               WHEN e.daily_rate_code LIKE 'FOC%' THEN 'FOC'
               WHEN e.daily_rate_code LIKE 'HU%' THEN 'HU'
               ELSE 'Compliment'
           END AS RoomRateCode,
           e.room_rate AS Rate, e.note AS Note, v_tach_foc AS TachFOCMode
    FROM eligible e
    INNER JOIN booking_room_guests brg ON brg.booking_room_id = e.id
        AND brg.is_primary = 1 AND brg.status IN (0, 1, 2, 4, 100)
    INNER JOIN guests g ON g.id = brg.guest_id
    LEFT JOIN companies c ON c.id = e.company_id
SQL,
                    <<<'SQL'
    SELECT e.stay_date AS StayDateGroup,
           CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), e.booking_id) AS BookingId,
           e.id AS RentalRoomId,
           COALESCE(NULLIF(TRIM(CONCAT_WS(' ', NULLIF(g.title, ''), g.full_name)), ''), e.booking_name, '') AS GuestName,
           e.room_number AS Room,
           DATE_FORMAT(e.arrival_date, '%d/%m/%Y') AS ArrivalDate,
           DATE_FORMAT(e.departure_date, '%d/%m/%Y') AS DepartureDate,
           c.name AS Company,
           CASE
               WHEN e.daily_rate_code LIKE 'FOC OWN%' THEN 'FOC OWNER'
               WHEN e.daily_rate_code LIKE 'FOC%' THEN 'FOC'
               WHEN e.daily_rate_code LIKE 'HU%' THEN 'HU'
               ELSE 'Compliment'
           END AS RoomRateCode,
           e.room_rate AS Rate, e.note AS Note, v_tach_foc AS TachFOCMode
    FROM eligible e
    LEFT JOIN booking_room_guests brg ON brg.booking_room_id = e.id
        AND brg.is_primary = 1 AND brg.status IN (0, 1, 2, 4, 100)
    LEFT JOIN guests g ON g.id = brg.guest_id
    LEFT JOIN companies c ON c.id = e.company_id
    LEFT JOIN hotel_settings hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings hs0)
SQL,
                ],
            ],
        ];
    }
};
