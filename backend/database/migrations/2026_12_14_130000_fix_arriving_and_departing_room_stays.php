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
        $rootArrival = [
            '            MIN(node_arrival) AS chain_arrival_date,',
            "            CAST(NULLIF(SUBSTRING_INDEX(GROUP_CONCAT(COALESCE(CAST(node_arrival AS CHAR), '') ORDER BY depth DESC), ',', 1), '') AS DATE) AS chain_arrival_date,",
        ];
        $rootId = [
            '            SUM(node_nights) AS chain_total_nights',
            "            SUBSTRING_INDEX(GROUP_CONCAT(node_id ORDER BY depth DESC), ',', 1) AS root_id",
        ];
        $stayNights = [
            'COALESCE(ca.chain_total_nights, br.ActutalNumOfDays) ELSE NULL END AS RoomNight,',
            'CASE WHEN ca.root_id <> br.id THEN GREATEST(0, DATEDIFF(br.departure_date, ca.chain_arrival_date)) ELSE br.ActutalNumOfDays END ELSE NULL END AS RoomNight,',
        ];

        return [
            'rpt_arriving_rooms' => [
                $rootArrival,
                $rootId,
                [
                    <<<'SQL'
            CASE WHEN brg.is_primary = 1 THEN COALESCE(br.room_number, '') ELSE NULL END AS Room,
            CASE WHEN brg.is_primary = 1 THEN rc.code ELSE NULL END AS RoomTypeCode,
            CASE WHEN brg.is_primary = 1 THEN rc.name ELSE NULL END AS RoomType,
SQL,
                    <<<'SQL'
            CASE WHEN brg.is_primary = 1 THEN COALESCE(original.room_number, br.room_number, '') ELSE NULL END AS Room,
            CASE WHEN brg.is_primary = 1 THEN COALESCE(original_class.code, rc.code) ELSE NULL END AS RoomTypeCode,
            CASE WHEN brg.is_primary = 1 THEN COALESCE(original_class.name, rc.name) ELSE NULL END AS RoomType,
SQL,
                ],
                $stayNights,
                [
                    <<<'SQL'
            CASE WHEN brg.is_primary = 1 THEN br.adults ELSE NULL END AS Adult,
            CASE WHEN brg.is_primary = 1 THEN br.children_qty ELSE NULL END AS Child,
            CASE WHEN brg.is_primary = 1 THEN CONCAT(br.adults, ' / ', br.children_qty) ELSE NULL END AS AdultChild,
            CASE WHEN brg.is_primary = 1 AND COALESCE(p_show_room_rate, 1) = 1 THEN br.rate ELSE NULL END AS Rate,
SQL,
                    <<<'SQL'
            CASE WHEN brg.is_primary = 1 THEN COALESCE(original.adults, br.adults) ELSE NULL END AS Adult,
            CASE WHEN brg.is_primary = 1 THEN COALESCE(original.children_qty, br.children_qty, 0) + COALESCE(original.babies, br.babies, 0) ELSE NULL END AS Child,
            CASE WHEN brg.is_primary = 1 THEN CONCAT(COALESCE(original.adults, br.adults, 0), ' / ', COALESCE(original.children_qty, br.children_qty, 0) + COALESCE(original.babies, br.babies, 0)) ELSE NULL END AS AdultChild,
            CASE WHEN brg.is_primary = 1 AND COALESCE(p_show_room_rate, 1) = 1 THEN COALESCE(original.rate, br.rate) ELSE NULL END AS Rate,
SQL,
                ],
                $this->specialRequestsPatch('COALESCE(original.id, br.id)', 'COALESCE(original.breakfast, br.breakfast, brg.breakfast, 0)'),
                [
                    "        LEFT JOIN chain_agg AS ca ON ca.leaf_id = br.id\n        WHERE br.deleted_at IS NULL",
                    "        LEFT JOIN chain_agg AS ca ON ca.leaf_id = br.id\n        LEFT JOIN booking_rooms AS original ON original.id = ca.root_id\n        LEFT JOIN room_classes AS original_class ON original_class.id = original.room_class_id\n        WHERE br.deleted_at IS NULL",
                ],
            ],
            'rpt_departing_rooms' => [
                $rootArrival,
                [
                    <<<'SQL'
                    IF(node_arrival_time IS NOT NULL, TIME_FORMAT(node_arrival_time, '%H:%i'), NULL)
                    ORDER BY depth DESC SEPARATOR ','
SQL,
                    <<<'SQL'
                    COALESCE(TIME_FORMAT(node_arrival_time, '%H:%i'), '')
                    ORDER BY depth DESC SEPARATOR ','
SQL,
                ],
                $rootId,
                $stayNights,
                ...$this->departureTimesPatches(),
                $this->specialRequestsPatch('br.id', 'COALESCE(br.breakfast, brg.breakfast, 0)'),
            ],
        ];
    }

    private function specialRequestsPatch(string $roomId, string $breakfast): array
    {
        $before = <<<'SQL'
            CASE WHEN brg.is_primary = 1 THEN NULLIF(CONCAT_WS(', ',
                NULLIF((
                    SELECT GROUP_CONCAT(sr.code ORDER BY sr.sort_order, sr.code SEPARATOR ', ')
                    FROM booking_room_special_requests AS brsr
                    INNER JOIN special_requests AS sr ON sr.id = brsr.special_request_id
                    WHERE brsr.booking_room_id = br.id
                      AND sr.code <> 'BF'
                ), ''),
                IF(COALESCE(brg.breakfast, br.breakfast, 0) = 1, 'BF', NULL)
            ), '') ELSE NULL END AS Special,
SQL;
        $after = <<<SQL
            CASE WHEN brg.is_primary = 1 THEN NULLIF(CONCAT_WS(', ',
                IF($breakfast = 1, 'BF', NULL),
                NULLIF((
                    SELECT GROUP_CONCAT(DISTINCT sr.code ORDER BY sr.sort_order, sr.code SEPARATOR ', ')
                    FROM booking_room_special_requests AS brsr
                    INNER JOIN special_requests AS sr ON sr.id = brsr.special_request_id
                    WHERE brsr.booking_room_id = $roomId
                      AND (sr.code <> 'BF' OR $breakfast <> 1)
                ), '')
            ), '') ELSE NULL END AS Special,
SQL;

        return [$before, $after];
    }

    private function departureTimesPatches(): array
    {
        $before = <<<'SQL'
            CONCAT(
                DATE_FORMAT(COALESCE(ca.chain_arrival_date, br.arrival_date), '%d/%m/%Y'),
                IF(COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i')) IS NULL, '', CONCAT(' - ', COALESCE(NULLIF(ca.chain_arrival_time, ''), TIME_FORMAT(br.arrival_time, '%H:%i'))))
            ) AS ArrivalDate,
            CONCAT(
                DATE_FORMAT(br.departure_date, '%d/%m/%Y'),
                IF(br.departure_time IS NULL, '', CONCAT(' - ', TIME_FORMAT(br.departure_time, '%H:%i')))
            ) AS DepartureDate,
SQL;
        $after = <<<'SQL'
            CONCAT(
                DATE_FORMAT(COALESCE(ca.chain_arrival_date, br.arrival_date), '%d/%m/%Y'),
                COALESCE(CONCAT(' - ', NULLIF(COALESCE(ca.chain_arrival_time, TIME_FORMAT(br.arrival_time, '%H:%i')), '')), '')
            ) AS ArrivalDate,
            CONCAT(
                DATE_FORMAT(br.departure_date, '%d/%m/%Y'),
                COALESCE(CONCAT(' - ', TIME_FORMAT(
                    CASE WHEN br.status = 2 THEN COALESCE(br.CheckoutTime, br.departure_time) ELSE br.departure_time END,
                    '%H:%i'
                )), '')
            ) AS DepartureDate,
SQL;

        return array_map(
            fn (string $next) => [$before."\n".$next, $after."\n".$next],
            [
                '            CASE WHEN brg.is_primary = 1 THEN br.extra_bed_qty ELSE NULL END AS ExtraBed,',
                '            NULL AS ExtraBed,',
            ]
        );
    }
};
