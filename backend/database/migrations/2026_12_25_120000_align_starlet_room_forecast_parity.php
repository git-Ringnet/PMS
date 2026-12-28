<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;

/**
 * Align rpt_starlet_room_forecast (R627) with rpt_room_forecast / SP1600 parity:
 *  - Read IsRoomNightRoomDayUse from hotel_configs (default 0) so unposted Day Use
 *    bookings only count as OccRooms when the config enables Day Use room-nights.
 *  - Default rnb.is_room_night to 0 instead of 1 for consistency with SP1600.
 *  - Keep Status=4 (No-Show with charge) posted revenue while excluding it from RoomNight/OccRooms.
 *  - Normalize ServiceId and v_rev_services with UPPER(TRIM(...)) and exclude Status=3.
 */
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
            'rpt_starlet_room_forecast' => [
                [
                    <<<'SQL'
    DECLARE v_ooo_cutoff TIME DEFAULT '23:59:00';
    DECLARE v_total_rooms INT DEFAULT 0;
SQL,
                    <<<'SQL'
    DECLARE v_total_rooms INT DEFAULT 0;
    DECLARE v_ooo_cutoff TIME DEFAULT '23:59:00';
    DECLARE v_is_room_night_day_use TINYINT DEFAULT 0;
SQL,
                ],
                [
                    <<<'SQL'
    INTO v_system_date, v_rev_services, v_arr_inc_other, v_ooo_cutoff
    FROM hotel_configs;

    DROP TEMPORARY TABLE IF EXISTS tmp_st_dates;
SQL,
                    <<<'SQL'
    INTO v_system_date, v_rev_services, v_arr_inc_other, v_ooo_cutoff
    FROM hotel_configs;

    SELECT CASE WHEN LOWER(TRIM(COALESCE(value, ''))) IN ('1', 'true', 'yes') THEN 1 ELSE 0 END
      INTO v_is_room_night_day_use
    FROM hotel_configs
    WHERE LOWER(name) = 'isroomnightroomdayuse'
    LIMIT 1;

    DROP TEMPORARY TABLE IF EXISTS tmp_st_dates;
SQL,
                ],
                [
                    <<<'SQL'
        MAX(CASE WHEN COALESCE(rnb.is_room_night, 1) = 0 THEN 0 ELSE COALESCE(rs.is_availability, 1) END) AS is_avail,
SQL,
                    <<<'SQL'
        MAX(CASE
            WHEN COALESCE(b.status, 0) = 4 THEN 0
            WHEN COALESCE(rnb.is_room_night, 0) = 0 THEN 0
            ELSE COALESCE(rs.is_availability, 1)
        END) AS is_avail,
SQL,
                ],
                [
                    <<<'SQL'
      AND FIND_IN_SET(sb.ServiceId, REPLACE(v_rev_services, ' ', '')) > 0
SQL,
                    <<<'SQL'
      AND FIND_IN_SET(UPPER(TRIM(sb.ServiceId)), REPLACE(UPPER(v_rev_services), ' ', '')) > 0
      AND COALESCE(b.status, 0) <> 3
SQL,
                ],
                [
                    <<<'SQL'
        1 AS is_avail,
        'FUTURE' AS source_kind,
SQL,
                    <<<'SQL'
        CASE
            WHEN COALESCE(br.is_day_use, 0) = 1
              AND DATE(br.arrival_date) = DATE(COALESCE(br.CheckoutDate, br.departure_date))
              AND v_is_room_night_day_use = 0
            THEN 0
            ELSE 1
        END AS is_avail,
        'FUTURE' AS source_kind,
SQL,
                ],
            ],
        ];
    }
};
