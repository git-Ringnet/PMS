<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $this->patch(false);
    }

    public function down(): void
    {
        $this->patch(true);
    }

    private function patch(bool $rollback): void
    {
        $houseUse = "v_house_use = 1 AND (UPPER(TRIM(m.code)) IN ('HU', 'HOUSE USE') OR LOWER(TRIM(m.name)) = 'house use')";
        $breakfastStay = <<<'SQL'
ON fr.arrival_date <= d.report_date
       AND fr.breakfast_checkout_date >= DATE_ADD(d.report_date, INTERVAL 1 DAY)
       AND fr.room_status IN (0, 1, 2, 100)
SQL;

        (new ReportProcedurePatch)->apply(['rpt_daily_frontdesk' => [
            [
                "DECLARE v_cur_date DATE;\n\n    IF p_from_date",
                <<<'SQL'
DECLARE v_cur_date DATE;
    DECLARE v_house_use TINYINT DEFAULT 0;

    SET v_house_use = COALESCE((SELECT UPPER(TRIM(division)) = 'NAVY' FROM hotel_settings ORDER BY id LIMIT 1), 0);

    IF p_from_date
SQL,
            ],
            [
                "checkout_date DATE NOT NULL,\n        actual_days INT NOT NULL,",
                "checkout_date DATE NOT NULL,\n        breakfast_checkout_date DATE NOT NULL,\n        is_original_arrival TINYINT NOT NULL,\n        actual_days INT NOT NULL,",
            ],
            [
                "room_id, arrival_date, checkout_date, actual_days, is_day_use,",
                "room_id, arrival_date, checkout_date, breakfast_checkout_date, is_original_arrival, actual_days, is_day_use,",
            ],
            [
                "        DATE_ADD(br.arrival_date, INTERVAL br.ActutalNumOfDays DAY),\n        br.ActutalNumOfDays,",
                <<<'SQL'
        DATE_ADD(br.arrival_date, INTERVAL br.ActutalNumOfDays DAY),
        COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL br.ActutalNumOfDays DAY)),
        NOT EXISTS (
            SELECT 1 FROM booking_rooms AS previous_room
            WHERE previous_room.move_room = br.id
              AND previous_room.deleted_at IS NULL
              AND previous_room.actual_arrival_date <> br.arrival_date
        ),
        br.ActutalNumOfDays,
SQL,
            ],
            [
                "THEN 3\n            ELSE 4",
                "THEN 3\n            WHEN {$houseUse} THEN 5\n            ELSE 4",
            ],
            [
                "THEN 'Khách Corp'\n            ELSE 'Khách Walk-in, FIT, Fanpage'",
                "THEN 'Khách Corp'\n            WHEN {$houseUse} THEN 'Khách TCT Tân Cảng (Free)'\n            ELSE 'Khách Walk-in, FIT, Fanpage'",
            ],
            [
                "4, 'Khách Walk-in, FIT, Fanpage');\n        SET v_cur_date",
                <<<SQL
4, 'Khách Walk-in, FIT, Fanpage');
        INSERT INTO tmp_daily_frontdesk (`Date`, `DateFormatted`, `SegmentOrder`, `Segment`)
        SELECT v_cur_date, DATE_FORMAT(v_cur_date, '%d/%m/%Y'), 5, 'Khách TCT Tân Cảng (Free)'
        WHERE v_house_use = 1;
        SET v_cur_date
SQL,
            ],
            [
                "WHERE arrival_date BETWEEN v_from AND v_to\n        GROUP BY arrival_date, segment_order",
                "WHERE arrival_date BETWEEN v_from AND v_to AND is_original_arrival = 1\n        GROUP BY arrival_date, segment_order",
            ],
            [
                <<<'SQL'
ON fr.arrival_date <= DATE_ADD(d.report_date, INTERVAL 1 DAY)
       AND fr.checkout_date >= DATE_ADD(d.report_date, INTERVAL 1 DAY)
       AND fr.room_status IN (0, 1, 2, 100)
    LEFT JOIN booking_room_guests AS g
        ON g.booking_room_id = fr.room_id
       AND COALESCE(g.status, 0) <> 3
       AND (g.actual_arrival_date IS NULL OR g.actual_arrival_date <= DATE_ADD(d.report_date, INTERVAL 1 DAY))
       AND (g.actual_checkout_date IS NULL OR g.actual_checkout_date >= DATE_ADD(d.report_date, INTERVAL 1 DAY))
SQL,
                <<<SQL
{$breakfastStay}
    INNER JOIN booking_room_guests AS g
        ON g.booking_room_id = fr.room_id
       AND g.status IN (0, 1, 2, 100)
       AND COALESCE(g.actual_checkout_date, fr.breakfast_checkout_date) >= DATE_ADD(d.report_date, INTERVAL 1 DAY)
SQL,
            ],
            [
                <<<'SQL'
SUM(CASE
            WHEN g.id IS NULL THEN CASE WHEN fr.breakfast = 1 THEN fr.adults ELSE 0 END
            ELSE CASE WHEN COALESCE(g.breakfast, fr.breakfast, 0) = 1 THEN 1 ELSE 0 END
        END),
        SUM(CASE
            WHEN g.id IS NULL THEN CASE WHEN fr.breakfast = 1 THEN 0 ELSE fr.adults END
            ELSE CASE WHEN COALESCE(g.breakfast, fr.breakfast, 0) = 1 THEN 0 ELSE 1 END
        END)
SQL,
                "SUM(fr.breakfast = 1),\n        SUM(fr.breakfast = 0)",
            ],
            [
                <<<'SQL'
ON fr.arrival_date <= DATE_ADD(d.report_date, INTERVAL 1 DAY)
       AND fr.checkout_date >= DATE_ADD(d.report_date, INTERVAL 1 DAY)
       AND fr.room_status IN (0, 1, 2, 100)
    INNER JOIN tmp_frontdesk_children AS fc ON fc.room_id = fr.room_id
    INNER JOIN booking_children AS bc ON bc.id = fc.child_id AND COALESCE(bc.child_status, 0) <> 3
    LEFT JOIN booking_child_breakfast_details AS bfd
        ON bfd.booking_child_id = bc.id
       AND bfd.service_date = DATE_ADD(d.report_date, INTERVAL 1 DAY)
SQL,
                <<<SQL
{$breakfastStay}
    INNER JOIN booking_room_children AS brc ON brc.booking_room_id = fr.room_id
       AND brc.status IN (0, 1, 2, 100)
       AND COALESCE(brc.actual_checkout_date, fr.breakfast_checkout_date) >= DATE_ADD(d.report_date, INTERVAL 1 DAY)
    LEFT JOIN booking_child_breakfast_details AS bfd
        ON bfd.booking_child_id = brc.booking_child_id
       AND bfd.service_date = d.report_date
SQL,
            ],
            [
                <<<'SQL'
    DROP TEMPORARY TABLE IF EXISTS tmp_frontdesk_children;
    CREATE TEMPORARY TABLE tmp_frontdesk_children (
        child_id VARCHAR(50) NOT NULL,
        room_id VARCHAR(50) NOT NULL,
        PRIMARY KEY (child_id, room_id)
    );

    INSERT IGNORE INTO tmp_frontdesk_children (child_id, room_id)
    SELECT bc.id, bc.booking_room_id
    FROM booking_children AS bc
    WHERE bc.booking_room_id IS NOT NULL
      AND COALESCE(bc.child_status, 0) <> 3;

    INSERT IGNORE INTO tmp_frontdesk_children (child_id, room_id)
    SELECT bc.id, brc.booking_room_id
    FROM booking_children AS bc
    INNER JOIN booking_room_children AS brc ON brc.booking_child_id = bc.id AND COALESCE(brc.status, 1) <> 3
    WHERE COALESCE(bc.child_status, 0) <> 3;

SQL,
                '    /* Breakfast uses the child assignment for the occupied room. */',
            ],
            [
                "    DROP TEMPORARY TABLE IF EXISTS tmp_frontdesk_children;\n    DROP TEMPORARY TABLE IF EXISTS tmp_frontdesk_breakfast;",
                "    /* Cleanup the breakfast totals. */\n    DROP TEMPORARY TABLE IF EXISTS tmp_frontdesk_breakfast;",
            ],
        ]], $rollback);
    }
};
