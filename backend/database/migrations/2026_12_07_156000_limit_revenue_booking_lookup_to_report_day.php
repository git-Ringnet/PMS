<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    private const PROCEDURE = 'rpt_revenue_army';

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
        GROUP BY booking_id
    ), eligible_bookings AS (
SQL,
                <<<'SQL'
        GROUP BY booking_id
    ), day_billed_bookings AS (
        SELECT DISTINCT COALESCE(br.booking_id, NULLIF(sb.RegisterID2, 0), NULLIF(sb.RegisterID1, 0)) AS booking_id
        FROM service_bills sb
        LEFT JOIN booking_rooms br ON br.id = COALESCE(NULLIF(sb.RentalRoomId2, ''), NULLIF(sb.RentalRoomId1, ''))
        WHERE COALESCE(sb.Edit, 0) = 0
          AND sb.Date >= v_report_date AND sb.Date < DATE_ADD(v_report_date, INTERVAL 1 DAY)
    ), eligible_bookings AS (
SQL,
            ],
            [
                <<<'SQL'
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
SQL,
                <<<'SQL'
        LEFT JOIN room_agg ra ON ra.booking_id = b.id
        LEFT JOIN companies c ON c.id = b.company_id
        LEFT JOIN day_billed_bookings billed ON billed.booking_id = b.id
        WHERE b.deleted_at IS NULL
          AND COALESCE(b.status, 0) <> 3
          AND (v_report_date BETWEEN b.arrival_date AND b.departure_date OR billed.booking_id IS NOT NULL)
SQL,
            ],
        ];
    }
};
