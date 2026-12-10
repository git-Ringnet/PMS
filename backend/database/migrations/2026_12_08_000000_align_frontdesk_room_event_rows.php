<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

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
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql') {
            return;
        }
        // Legacy checkouts can retain only the booked and actual length of stay.
        $effectiveDeparture = <<<'SQL'
CASE
            WHEN (br.planned_departure_date IS NULL
                  OR (br.planned_departure_date = br.departure_date AND br.planned_departure_date = br.CheckoutDate))
                 AND br.is_day_use = 0
                 AND br.ActutalNumOfDays < br.NumOfDays
                 AND DATE_ADD(br.arrival_date, INTERVAL br.ActutalNumOfDays DAY) = br.CheckoutDate
                THEN DATE_ADD(br.arrival_date, INTERVAL br.NumOfDays DAY)
            ELSE br.planned_departure_date
        END
SQL;

        $specialRequestSql = $db->selectOne('SHOW CREATE PROCEDURE `rpt_room_special_requests`', [], false)->{'Create Procedure'};
        $countGrouping = "        br.adults,\n        br.children_qty,\n";
        $hadCountGrouping = str_contains(str_replace("\r\n", "\n", $specialRequestSql), $countGrouping)
            || str_contains($specialRequestSql, '/* former grouping included guest counts */');
        $originalGrouping = <<<'SQL'
    GROUP BY
        b.id,
        b.note,
        br.id,
        r.room_number,
        rc.name,
        br.arrival_date,
        br.departure_date,
        hs.prefix_booking_id,
        b.booking_name
    ORDER BY b.id ASC, br.arrival_date ASC, r.room_number ASC;
SQL;
        if ($hadCountGrouping) {
            $originalGrouping = str_replace('        hs.prefix_booking_id,', $countGrouping.'        hs.prefix_booking_id,', $originalGrouping);
        }
        $requestOrder = ($hadCountGrouping ? "    /* former grouping included guest counts */\n" : '')
            .'    ORDER BY b.id ASC, br.arrival_date ASC, r.room_number ASC, br.id ASC;';

        (new ReportProcedurePatch)->apply([
            'rpt_due_in_rooms' => [[
                "AND (rs.id IS NULL OR rs.is_availability = 1)\n      AND br.arrival_date BETWEEN p_from_date AND p_to_date",
                <<<'SQL'
AND (rs.id IS NULL OR rs.is_availability = 1)
      AND NOT EXISTS (
          SELECT 1 FROM booking_rooms AS previous_room
          WHERE previous_room.move_room = br.id
            AND previous_room.status = 100
            AND previous_room.deleted_at IS NULL
            AND DATE_ADD(previous_room.arrival_date, INTERVAL previous_room.ActutalNumOfDays DAY) BETWEEN p_from_date AND p_to_date
      )
      AND br.arrival_date BETWEEN p_from_date AND p_to_date
SQL,
            ]],
            'rpt_early_checkout_rooms' => [
                [
                    "BEGIN\n    SELECT\n        ROW_NUMBER()",
                    "BEGIN\n    WITH checkout_rooms AS (\n        SELECT br.*, {$effectiveDeparture} AS effective_planned_departure\n"
                        ."        FROM booking_rooms AS br\n        WHERE br.deleted_at IS NULL AND br.status = 2\n"
                        ."          AND br.CheckoutDate BETWEEN p_from_date AND p_to_date\n    )\n    SELECT\n        ROW_NUMBER()",
                ],
                ['    FROM booking_rooms AS br' . "\n    INNER JOIN bookings", '    FROM checkout_rooms AS br' . "\n    INNER JOIN bookings"],
                ["DATE_FORMAT(br.planned_departure_date, '%d/%m/%Y')", "DATE_FORMAT(br.effective_planned_departure, '%d/%m/%Y')"],
                ['DATEDIFF(br.planned_departure_date, br.CheckoutDate)', 'DATEDIFF(br.effective_planned_departure, br.CheckoutDate)'],
                [
                    "WHERE br.deleted_at IS NULL\n      AND br.status = 2\n      AND br.CheckoutDate BETWEEN p_from_date AND p_to_date\n"
                        ."      AND br.planned_departure_date IS NOT NULL\n      AND br.CheckoutDate < br.planned_departure_date",
                    'WHERE br.CheckoutDate < br.effective_planned_departure',
                ],
            ],
            'rpt_room_moves' => [[
                'new_br.booking_id AS BookingCode1',
                "CONCAT(COALESCE(hs.prefix_booking_id, 'GAL'), new_br.booking_id) AS BookingCode1",
            ]],
            'rpt_room_status_history' => [[
                "TIME(history.changed_at)), '%d-%m-%Y %H:%i:%s') AS Date",
                "TIME(history.changed_at)), '%d/%m/%Y %H:%i:%s') AS Date",
            ]],
            'rpt_room_special_requests' => [
                [
                    'ON rs.id = br.status',
                    'ON rs.booking_status_id = b.registration_status_id',
                ],
                [
                    "br.arrival_date < p_to_date AND br.departure_date > p_from_date",
                    "br.arrival_date <= DATE(p_to_date) AND br.departure_date >= DATE(p_from_date)",
                ],
                ["DATE_FORMAT(br.arrival_date, '%d-%m-%Y')", "DATE_FORMAT(br.arrival_date, '%d/%m/%Y')"],
                ["DATE_FORMAT(br.departure_date, '%d-%m-%Y')", "DATE_FORMAT(br.departure_date, '%d/%m/%Y')"],
                [
                    <<<'SQL'
GROUP_CONCAT(DISTINCT sr.name ORDER BY sr.sort_order, sr.id SEPARATOR ', ') AS SpecialRequests
    FROM booking_room_special_requests AS brsr
    INNER JOIN special_requests AS sr
        ON sr.id = brsr.special_request_id
    INNER JOIN booking_rooms AS br
        ON br.id = brsr.booking_room_id
       AND br.deleted_at IS NULL
SQL,
                    <<<'SQL'
requests.SpecialRequests
    FROM (
        SELECT brsr.booking_room_id,
            GROUP_CONCAT(DISTINCT sr.name ORDER BY sr.sort_order, sr.id SEPARATOR ', ') AS SpecialRequests
        FROM booking_room_special_requests AS brsr
        INNER JOIN special_requests AS sr ON sr.id = brsr.special_request_id
        GROUP BY brsr.booking_room_id
    ) AS requests
    INNER JOIN booking_rooms AS br
        ON br.id = requests.booking_room_id
       AND br.deleted_at IS NULL
SQL,
                ],
                [$originalGrouping, $requestOrder],
            ],
        ], $rollback);
    }
};
