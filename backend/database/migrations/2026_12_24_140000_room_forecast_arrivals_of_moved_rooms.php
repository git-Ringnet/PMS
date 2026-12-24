<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;

/**
 * Dòng 625: P.Đến / K.Đến của Dự đoán bán phòng sai khi chuyển phòng. Chỉ tính phòng gốc vào ngày khách đến:
 *  - Tách khách sang phòng mới hôm sau: phòng mới không còn là phòng đến của ngày chuyển, khách tính vào ngày đến gốc.
 *  - Gộp phòng: phòng gốc và phòng nhận đều là phòng đến vào ngày của mình, khách gộp không tính 2 lần.
 * Không đổi các cột khác.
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
        return ['rpt_room_forecast' => [
            [
                <<<'SQL'
    DROP TEMPORARY TABLE IF EXISTS tmp_rf_root_arrival;
    CREATE TEMPORARY TABLE tmp_rf_root_arrival (
        booking_room_id VARCHAR(50) NOT NULL,
        booking_id BIGINT UNSIGNED NOT NULL,
        root_arrival_date DATE NOT NULL,
        PRIMARY KEY (booking_room_id, booking_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    INSERT INTO tmp_rf_root_arrival (booking_room_id, booking_id, root_arrival_date)
    WITH RECURSIVE move_chain AS (
        SELECT
            src.booking_id,
            CAST(src.move_room AS CHAR(50)) COLLATE utf8mb4_unicode_ci AS target_id,
            DATE(src.arrival_date) AS root_dt,
            CAST(CONCAT(',', src.id, ',', src.move_room, ',') AS CHAR(1000)) COLLATE utf8mb4_unicode_ci AS visited_ids,
            1 AS hop_depth
        FROM booking_rooms src
        WHERE src.deleted_at IS NULL
          AND src.booking_id IS NOT NULL
          AND src.move_room IS NOT NULL
          AND src.move_room <> ''
          AND src.move_room <> src.id
        UNION ALL
        SELECT
            mc.booking_id,
            CAST(nxt.move_room AS CHAR(50)) COLLATE utf8mb4_unicode_ci AS target_id,
            LEAST(mc.root_dt, DATE(nxt.arrival_date)) AS root_dt,
            CONCAT(mc.visited_ids, nxt.move_room, ',') AS visited_ids,
            mc.hop_depth + 1 AS hop_depth
        FROM move_chain mc
        INNER JOIN booking_rooms nxt
            ON nxt.id = mc.target_id
           AND nxt.booking_id = mc.booking_id
           AND nxt.deleted_at IS NULL
           AND nxt.move_room IS NOT NULL
           AND nxt.move_room <> ''
           AND nxt.move_room <> nxt.id
        WHERE mc.hop_depth < 20
          AND LOCATE(CONCAT(',', nxt.move_room, ','), mc.visited_ids) = 0
    )
    SELECT target_id, booking_id, MIN(root_dt) AS root_arrival_date
    FROM move_chain
    GROUP BY target_id, booking_id;
SQL,
                <<<'SQL'
    -- Không dò chuỗi chuyển phòng nữa, chỉ đánh dấu phòng do chuyển (is_created) hoặc tách khách (is_split) mà có: không phải phòng đến.
    -- Gộp vào phòng đang ở: phòng nhận vẫn là phòng đến, trừ số khách gộp sang (merged_guests) vì phòng gốc đã tính.
    DROP TEMPORARY TABLE IF EXISTS tmp_rf_moved_in;
    CREATE TEMPORARY TABLE tmp_rf_moved_in (
        booking_room_id VARCHAR(50) NOT NULL,
        is_created TINYINT NOT NULL DEFAULT 0,
        is_split TINYINT NOT NULL DEFAULT 0,
        split_from_created TINYINT NOT NULL DEFAULT 0,
        merged_guests INT NOT NULL DEFAULT 0,
        PRIMARY KEY (booking_room_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    INSERT INTO tmp_rf_moved_in (booking_room_id, is_created, is_split, split_from_created, merged_guests)
    WITH move_links AS (
        SELECT
            tgt.id AS target_id,
            COALESCE(src.adults, 0) + COALESCE(src.children_qty, 0) AS guests,
            CASE
                WHEN src.booking_id = tgt.booking_id
                 AND DATE(COALESCE(src.CheckoutDate, src.departure_date)) = DATE(tgt.arrival_date)
                 AND NOT EXISTS (
                     -- Khách sang sau khi phòng nhận đã có sẵn = gộp phòng
                     SELECT 1
                     FROM booking_room_guests gt
                     INNER JOIN booking_room_guests gs
                         ON gs.guest_id = gt.guest_id AND gs.booking_room_id = src.id AND gs.status = 100
                     WHERE gt.booking_room_id = tgt.id
                       AND gt.created_at > tgt.created_at + INTERVAL 1 MINUTE
                 )
                THEN 1 ELSE 0
            END AS is_created
        FROM booking_rooms src
        INNER JOIN booking_rooms tgt ON tgt.id = src.move_room AND tgt.id <> src.id AND tgt.deleted_at IS NULL
        WHERE src.deleted_at IS NULL
          AND src.move_room <> ''
          AND src.status IN (1, 2, 100)
    ), split_rooms AS (
        SELECT
            tgt.id AS target_id,
            MAX(CASE WHEN ml.target_id IS NOT NULL THEN 1 ELSE 0 END) AS from_created
        FROM booking_rooms tgt
        INNER JOIN booking_room_guests gt ON gt.booking_room_id = tgt.id
        INNER JOIN booking_room_guests gs
            ON gs.guest_id = gt.guest_id AND gs.booking_room_id <> tgt.id AND gs.status = 100
        INNER JOIN booking_rooms src
            ON src.id = gs.booking_room_id AND src.booking_id = tgt.booking_id AND src.deleted_at IS NULL
        LEFT JOIN move_links ml ON ml.target_id = src.id AND ml.is_created = 1
        WHERE tgt.deleted_at IS NULL
          AND tgt.actual_arrival_date < tgt.arrival_date
          AND YEAR(tgt.actual_arrival_date) > 0
        GROUP BY tgt.id
    )
    SELECT target_id, MAX(is_created), MAX(is_split), MAX(from_created), SUM(merged)
    FROM (
        SELECT target_id, is_created, 0 AS is_split, 0 AS from_created, CASE WHEN is_created = 1 THEN 0 ELSE guests END AS merged
        FROM move_links
        UNION ALL
        SELECT target_id, 0, 1, from_created, 0 FROM split_rooms
    ) moved
    GROUP BY target_id;
SQL,
            ],
            [
                <<<'SQL'
            LEAST(
                DATE(br.arrival_date),
                COALESCE(ra.root_arrival_date, DATE(br.arrival_date))
            ) AS true_arrival_date,
SQL,
                <<<'SQL'
            DATE(CASE WHEN mi.is_split = 1 THEN br.actual_arrival_date ELSE br.arrival_date END) AS true_arrival_date,
SQL,
            ],
            [
                <<<'SQL'
            CASE
                WHEN br.move_room IS NOT NULL
                 AND br.move_room <> ''
                 AND br.move_room <> br.id
                 AND EXISTS (
                     SELECT 1
                     FROM booking_rooms nxt
                     WHERE nxt.id = br.move_room
                       AND nxt.booking_id = br.booking_id
                       AND nxt.deleted_at IS NULL
                       AND COALESCE(nxt.status, 0) IN (0, 1, 2)
                 )
                THEN 1
                ELSE 0
            END AS is_moved_away,
SQL,
                <<<'SQL'
            CASE WHEN COALESCE(mi.is_created, 0) = 1 OR COALESCE(mi.is_split, 0) = 1 THEN 0 ELSE 1 END AS is_arrival_room,
            CASE
                WHEN COALESCE(mi.is_created, 0) = 1 OR COALESCE(mi.split_from_created, 0) = 1 THEN 0
                ELSE GREATEST(COALESCE(br.adults, 0) + COALESCE(br.children_qty, 0) - COALESCE(mi.merged_guests, 0), 0)
            END AS arrival_guests,
SQL,
            ],
            [
                <<<'SQL'
        LEFT JOIN tmp_rf_root_arrival ra
            ON ra.booking_room_id = br.id
           AND ra.booking_id = br.booking_id
SQL,
                <<<'SQL'
        LEFT JOIN tmp_rf_moved_in mi ON mi.booking_room_id = br.id
SQL,
            ],
            [
                <<<'SQL'
                  AND LEAST(
                      DATE(br.arrival_date),
                      COALESCE(ra.root_arrival_date, DATE(br.arrival_date))
                  ) <= v_to
SQL,
                <<<'SQL'
                  AND DATE(CASE WHEN mi.is_split = 1 THEN br.actual_arrival_date ELSE br.arrival_date END) <= v_to
SQL,
            ],
            [
                <<<'SQL'
                WHEN er.status IN (0, 1, 2) AND er.is_moved_away = 0 AND er.true_arrival_date = c.dt THEN er.id
SQL,
                <<<'SQL'
                WHEN er.is_arrival_room = 1 AND er.true_arrival_date = c.dt THEN er.id
SQL,
            ],
            [
                <<<'SQL'
                WHEN er.status IN (0, 1, 2) AND er.is_moved_away = 0 AND er.true_arrival_date = c.dt
                THEN COALESCE(er.adults, 0) + COALESCE(er.children_qty, 0)
SQL,
                <<<'SQL'
                WHEN er.true_arrival_date = c.dt THEN er.arrival_guests
SQL,
            ],
            [
                <<<'SQL'
    DROP TEMPORARY TABLE IF EXISTS tmp_rf_late_next;
    DROP TEMPORARY TABLE IF EXISTS tmp_rf_root_arrival;
SQL,
                <<<'SQL'
    DROP TEMPORARY TABLE IF EXISTS tmp_rf_late_next;
    DROP TEMPORARY TABLE IF EXISTS tmp_rf_moved_in;
SQL,
            ],
        ]];
    }
};
