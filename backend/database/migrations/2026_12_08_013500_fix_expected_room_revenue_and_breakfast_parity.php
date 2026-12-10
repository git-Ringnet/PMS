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
            'rpt_expected_room_revenue_night_audit' => [
                [
                    <<<'SQL'
    DECLARE v_prefix VARCHAR(50) DEFAULT '';
    SELECT COALESCE(prefix_booking_id, '') INTO v_prefix FROM hotel_settings ORDER BY id LIMIT 1;
SQL,
                    <<<'SQL'
    DECLARE v_prefix VARCHAR(50) DEFAULT '';
    DECLARE v_posted_room_ids MEDIUMTEXT DEFAULT '';
    SET SESSION group_concat_max_len = 1048576;
    SELECT COALESCE(prefix_booking_id, '') INTO v_prefix FROM hotel_settings ORDER BY id LIMIT 1;
    SELECT COALESCE(GROUP_CONCAT(DISTINCT rid), '') INTO v_posted_room_ids
    FROM (
        SELECT COALESCE(NULLIF(TRIM(sb0.RentalRoomId1), ''), sb0.RentalRoomId2) AS rid
        FROM room_night_bills rnb0
        INNER JOIN service_bills sb0 ON sb0.Ma = rnb0.bill_id
        WHERE rnb0.is_room_night = 1
          AND rnb0.date = p_date
          AND COALESCE(sb0.Edit, 0) = 0
          AND sb0.ServiceId = 'RM'
        UNION
        SELECT COALESCE(NULLIF(TRIM(sb0.RentalRoomId1), ''), sb0.RentalRoomId2) AS rid
        FROM service_bills sb0
        WHERE sb0.ServiceId = 'RM'
          AND COALESCE(sb0.Edit, 0) = 0
          AND sb0.Date >= p_date
          AND sb0.Date < DATE_ADD(p_date, INTERVAL 1 DAY)
          AND NOT EXISTS (
              SELECT 1 FROM room_night_bills rnb1
              WHERE rnb1.bill_id = sb0.Ma AND rnb1.is_room_night = 1
          )
    ) posted_rm_scope
    WHERE rid IS NOT NULL AND rid <> '';
SQL,
                ],
                [
                    <<<'SQL'
        WHERE br.status IN (0, 1)
          AND br.deleted_at IS NULL
          AND COALESCE(rs.is_availability, 1) = 1
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
          AND COALESCE(b.is_service_only, 0) = 0
          AND COALESCE(br.is_day_use, 0) = 0
          AND br.arrival_date <= p_date
          AND COALESCE(DATE_ADD(br.arrival_date, INTERVAL br.ActutalNumOfDays DAY), br.departure_date) > p_date
    ), posted_bill_ids AS (
SQL,
                    <<<'SQL'
        WHERE br.status IN (0, 1, 2, 100)
          AND br.deleted_at IS NULL
          AND COALESCE(rs.is_availability, 1) = 1
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
          AND COALESCE(b.is_service_only, 0) = 0
          AND (
              (
                  br.arrival_date <= p_date
                  AND (
                      (
                          COALESCE(DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date) > p_date
                          AND (br.status IN (0, 1) OR DATE(COALESCE(br.CheckoutDate, br.departure_date)) > p_date)
                      )
                      OR (
                          br.arrival_date = p_date
                          AND br.status IN (0, 1, 2)
                          AND (COALESCE(br.is_day_use, 0) = 1 OR COALESCE(br.ActutalNumOfDays, 0) = 0)
                      )
                  )
              )
              OR (v_posted_room_ids <> '' AND FIND_IN_SET(br.id, v_posted_room_ids) > 0)
          )
    ), posted_bill_ids AS (
SQL,
                ],
            ],
            'rpt_expected_breakfast_1' => [
                [
                    "              OR (d.report_date = COALESCE(brg.actual_arrival_date, br.arrival_date) AND br.arrival_time <= '00:01')\n          ))\n          OR (brg.id IS NULL AND (\n              (d.report_date BETWEEN DATE_ADD(br.arrival_date, INTERVAL 1 DAY) AND br.departure_date)\n              OR (br.arrival_date = br.departure_date AND d.report_date = br.arrival_date)\n              OR (d.report_date = br.arrival_date AND br.arrival_time <= '00:01')",
                    "              OR (d.report_date = COALESCE(brg.actual_arrival_date, br.arrival_date) AND br.arrival_time <= IF((SELECT UPPER(COALESCE(MAX(division), '')) FROM hotel_settings) = 'ARMY', '09:30:00', '00:01:00'))\n          ))\n          OR (brg.id IS NULL AND (\n              (d.report_date BETWEEN DATE_ADD(br.arrival_date, INTERVAL 1 DAY) AND br.departure_date)\n              OR (br.arrival_date = br.departure_date AND d.report_date = br.arrival_date)\n              OR (d.report_date = br.arrival_date AND br.arrival_time <= IF((SELECT UPPER(COALESCE(MAX(division), '')) FROM hotel_settings) = 'ARMY', '09:30:00', '00:01:00'))",
                ],
            ],
            'rpt_expected_breakfast_2' => [
                [
                    "              OR (d.report_date = COALESCE(brg.actual_arrival_date, br.arrival_date) AND br.arrival_time <= '00:01')\n          ))\n          OR (brg.id IS NULL AND (\n              (d.report_date BETWEEN DATE_ADD(br.arrival_date, INTERVAL 1 DAY) AND br.departure_date)\n              OR (br.arrival_date = br.departure_date AND d.report_date = br.arrival_date)\n              OR (d.report_date = br.arrival_date AND br.arrival_time <= '00:01')",
                    "              OR (d.report_date = COALESCE(brg.actual_arrival_date, br.arrival_date) AND br.arrival_time <= IF((SELECT UPPER(COALESCE(MAX(division), '')) FROM hotel_settings) = 'ARMY', '09:30:00', '00:01:00'))\n          ))\n          OR (brg.id IS NULL AND (\n              (d.report_date BETWEEN DATE_ADD(br.arrival_date, INTERVAL 1 DAY) AND br.departure_date)\n              OR (br.arrival_date = br.departure_date AND d.report_date = br.arrival_date)\n              OR (d.report_date = br.arrival_date AND br.arrival_time <= IF((SELECT UPPER(COALESCE(MAX(division), '')) FROM hotel_settings) = 'ARMY', '09:30:00', '00:01:00'))",
                ],
            ],
        ];
    }
};
