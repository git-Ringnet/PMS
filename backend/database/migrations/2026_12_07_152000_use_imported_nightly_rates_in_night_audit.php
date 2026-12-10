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
                <<<'SQL'
          AND COALESCE(DATE_ADD(br.arrival_date, INTERVAL br.ActutalNumOfDays DAY), br.departure_date) > p_date
    ), posted_rm_raw AS (
SQL,
                <<<'SQL'
          AND COALESCE(DATE_ADD(br.arrival_date, INTERVAL br.ActutalNumOfDays DAY), br.departure_date) > p_date
    ), posted_bill_ids AS (
        SELECT night.bill_id AS BillId
        FROM room_night_bills night
        WHERE night.date = p_date AND night.is_room_night = 1
        UNION
        SELECT bill.Ma
        FROM service_bills bill
        WHERE bill.Date >= p_date AND bill.Date < DATE_ADD(p_date, INTERVAL 1 DAY)
          AND NOT EXISTS (
              SELECT 1 FROM room_night_bills night
              WHERE night.bill_id = bill.Ma AND night.is_room_night = 1
          )
    ), posted_rm_raw AS (
SQL,
            ],
            [
                <<<'SQL'
        FROM service_bills sb
        LEFT JOIN service_bill_details sbd ON sbd.BillServiceId = sb.Ma
        LEFT JOIN room_night_bills rnb ON rnb.bill_id = sb.Ma AND rnb.is_room_night = 1
        WHERE COALESCE(sb.Edit, 0) = 0
          AND COALESCE(sbd.ServiceId, sb.ServiceId) = 'RM'
          AND (rnb.date = p_date OR (rnb.bill_id IS NULL AND DATE(sb.Date) = p_date))
SQL,
                <<<'SQL'
        FROM posted_bill_ids candidate
        JOIN service_bills sb ON sb.Ma = candidate.BillId
        LEFT JOIN service_bill_details sbd ON sbd.BillServiceId = sb.Ma
        LEFT JOIN room_night_bills rnb ON rnb.bill_id = sb.Ma AND rnb.is_room_night = 1 AND rnb.date = p_date
        WHERE COALESCE(sb.Edit, 0) = 0
          AND COALESCE(sbd.ServiceId, sb.ServiceId) = 'RM'
SQL,
            ],
            [
                'AND brs.service_bill_id IS NULL AND COALESCE(brs.is_posted, 0) = 0',
                'AND brs.service_bill_id IS NULL /* SP2102 may retain its posted flag without a bill link */',
            ],
            [
                <<<'SQL'
    ), projected_rm AS (
        SELECT
            0 AS SourceId,
            0 AS DetailNo,
            er.BookingRoomId,
            'RM' AS ServiceId,
            'Dịch vụ phòng nghỉ' AS ServiceName,
            COALESCE(
SQL,
                <<<'SQL'
    ), room_revenue AS (
        SELECT
            COALESCE(posted.SourceId, 0) AS SourceId,
            COALESCE(posted.DetailNo, 0) AS DetailNo,
            er.BookingRoomId,
            'RM' AS ServiceId,
            COALESCE(posted.ServiceName, 'Dịch vụ phòng nghỉ') AS ServiceName,
            COALESCE(
                posted.RateTotal,
SQL,
            ],
            [
                <<<'SQL'
            '' AS GuestSnapshot
        FROM eligible_rooms er
        WHERE NOT EXISTS (SELECT 1 FROM posted_rm_raw pm WHERE pm.BookingRoomId = er.BookingRoomId)
SQL,
                <<<'SQL'
            COALESCE(posted.GuestSnapshot, '') AS GuestSnapshot
        FROM (SELECT DISTINCT BookingRoomId, RoomRate FROM eligible_rooms) er
        LEFT JOIN posted_rm posted ON posted.BookingRoomId = er.BookingRoomId
SQL,
            ],
            [
                <<<'SQL'
        SELECT * FROM posted_rm
        UNION ALL
        SELECT * FROM projected_rm
SQL,
                '        SELECT * FROM room_revenue',
            ],
            [
                "DATE_FORMAT(er.ArrivalDate, '%d-%m-%Y')",
                "DATE_FORMAT(er.ArrivalDate, '%d/%m/%Y')",
            ],
            [
                "DATE_FORMAT(er.DepartureDate, '%d-%m-%Y')",
                "DATE_FORMAT(er.DepartureDate, '%d/%m/%Y')",
            ],
        ];
    }
};
