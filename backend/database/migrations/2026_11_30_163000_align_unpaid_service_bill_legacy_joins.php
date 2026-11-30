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
        $db->unprepared('DROP PROCEDURE IF EXISTS rpt_unpaid_service_bills');
        $db->unprepared($this->procedureSql());
    }

    public function procedureSql(): string
    {
        // sp_046 in Army/Navy/DTX: detail and service are INNER JOINs;
        // room ownership comes exclusively from RentalRoomId2.
        // Header tax formulas and per-detail repetition remain unchanged.
        return <<<'SQL'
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
        INNER JOIN service_bill_details AS dvct ON hddv.Ma = dvct.BillServiceId
        LEFT JOIN booking_rooms AS pt ON CAST(pt.id AS CHAR) = CAST(hddv.RentalRoomId2 AS CHAR)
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
    INNER JOIN hotel_services dv ON dv.code = b.ServiceId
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
SQL;
    }

    public function down(): void
    {
        // Restore the reviewed pre-deployment procedure snapshot; never change bill data.
    }
};
