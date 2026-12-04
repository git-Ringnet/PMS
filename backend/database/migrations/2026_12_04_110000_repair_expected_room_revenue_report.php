<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    private const PROCEDURE = 'rpt_expected_room_revenue_night_audit';

    public function up(): void
    {
        (new ReportProcedurePatch)->apply([self::PROCEDURE => $this->patches()], false);
    }

    public function down(): void
    {
        (new ReportProcedurePatch)->apply([self::PROCEDURE => $this->patches()], true);
    }

    private function patches(): array
    {
        return [
            [
                'COALESCE(b.departure_date, br.departure_date) AS DepartureDate',
                'COALESCE(DATE_ADD(br.arrival_date, INTERVAL br.ActutalNumOfDays DAY), br.departure_date) AS DepartureDate',
            ],
            [
                'LEFT JOIN registration_statuses rs ON (rs.id = b.registration_status_id OR rs.booking_status_id = b.registration_status_id)',
                'LEFT JOIN registration_statuses rs ON rs.booking_status_id = b.registration_status_id',
            ],
            [
                <<<'SQL'
          AND (
              (br.arrival_date <= p_date AND (br.departure_date > p_date OR b.departure_date > p_date))
              OR (br.arrival_date = p_date AND br.departure_date = p_date AND br.status = 1)
          )
    ), posted_rm_raw AS (
SQL,
                <<<'SQL'
          AND COALESCE(b.is_service_only, 0) = 0
          AND COALESCE(br.is_day_use, 0) = 0
          AND br.arrival_date <= p_date
          AND COALESCE(DATE_ADD(br.arrival_date, INTERVAL br.ActutalNumOfDays DAY), br.departure_date) > p_date
    ), posted_rm_raw AS (
SQL,
            ],
            [
                <<<'SQL'
            COALESCE(
                NULLIF(er.RoomRate, 0),
SQL,
                <<<'SQL'
            COALESCE(
                (
                    SELECT SUM(COALESCE(brs.total_amount, brs.quantity * brs.rate))
                    FROM booking_room_services brs
                    WHERE brs.booking_room_id = er.BookingRoomId AND brs.service_code = 'RM'
                      AND brs.service_date >= p_date AND brs.service_date < DATE_ADD(p_date, INTERVAL 1 DAY)
                      AND brs.deleted_at IS NULL AND brs.quantity <> 0
                      AND brs.service_bill_id IS NULL AND COALESCE(brs.is_posted, 0) = 0
                ),
                NULLIF(er.RoomRate, 0),
SQL,
            ],
            [
                <<<'SQL'
    ), report_rows AS (
        SELECT * FROM posted_rm
        UNION ALL
        SELECT * FROM projected_rm
    ), primary_guest AS (
SQL,
                <<<'SQL'
    ), child_service AS (
        SELECT COALESCE((
            SELECT NULLIF(NULLIF(TRIM(hc.value), ''), '0')
            FROM hotel_configs hc WHERE hc.name = 'Booking_BFChildSetServiceId' LIMIT 1
        ), 'BD') AS ServiceId
    ), configured_services AS (
        SELECT brs.id AS SourceId, brs.booking_room_id AS BookingRoomId,
               brs.service_code AS ServiceId, NULLIF(brs.service_name, '') AS ServiceName,
               COALESCE(brs.total_amount, brs.quantity * brs.rate, 0) AS RateTotal
        FROM booking_room_services brs
        INNER JOIN eligible_rooms er ON er.BookingRoomId = brs.booking_room_id
        LEFT JOIN service_bills bill ON bill.Ma = brs.service_bill_id
        WHERE brs.deleted_at IS NULL AND brs.service_code <> 'RM' AND brs.quantity <> 0
          AND brs.service_date >= p_date AND brs.service_date < DATE_ADD(p_date, INTERVAL 1 DAY)
          AND (bill.Ma IS NULL OR (COALESCE(bill.Edit, 0) = 0 AND bill.Status NOT IN (3, 4)))
    ), additional_service_lines AS (
        SELECT SourceId, BookingRoomId, ServiceId, ServiceName, RateTotal FROM configured_services
        UNION ALL
        SELECT breakfast.id, child.booking_room_id, child_service.ServiceId,
               'Phụ thu ăn sáng trẻ em', breakfast.amount
        FROM booking_child_breakfast_details breakfast
        INNER JOIN booking_children child ON child.id = breakfast.booking_child_id
        INNER JOIN eligible_rooms er ON er.BookingRoomId = child.booking_room_id
        CROSS JOIN child_service
        WHERE breakfast.service_date = p_date AND breakfast.breakfast = 1
          AND breakfast.is_extra_charge = 1 AND COALESCE(breakfast.is_free, 0) = 0 AND breakfast.amount > 0
          AND COALESCE(child.child_status, 0) IN (0, 1) AND COALESCE(child.age_group, '') <> 'baby'
          AND NOT EXISTS (
              SELECT 1 FROM configured_services cfg
              WHERE cfg.BookingRoomId = child.booking_room_id AND cfg.ServiceId = child_service.ServiceId
          )
    ), report_rows AS (
        SELECT * FROM posted_rm
        UNION ALL
        SELECT * FROM projected_rm
        UNION ALL
        SELECT MIN(SourceId), 0, BookingRoomId, ServiceId, MAX(ServiceName), SUM(RateTotal), ''
        FROM additional_service_lines
        GROUP BY BookingRoomId, ServiceId
    ), primary_guest AS (
SQL,
            ],
            [
                'ROW_NUMBER() OVER (ORDER BY er.Room, er.BookingId, rr.SourceId, rr.DetailNo) AS STT',
                "ROW_NUMBER() OVER (ORDER BY rr.ServiceId <> 'RM', rr.ServiceId, er.Room, er.BookingId, rr.SourceId, rr.DetailNo) AS STT",
            ],
            [
                'ORDER BY er.Room, er.BookingId, rr.SourceId, rr.DetailNo;',
                "ORDER BY rr.ServiceId <> 'RM', rr.ServiceId, er.Room, er.BookingId, rr.SourceId, rr.DetailNo;",
            ],
        ];
    }
};
