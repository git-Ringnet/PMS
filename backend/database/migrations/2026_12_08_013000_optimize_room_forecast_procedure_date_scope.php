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
            'rpt_room_forecast' => [
                [
                    <<<'SQL'
                AND rc.code = p_room_type
          )
      );

    WITH RECURSIVE calendar AS (
SQL,
                    <<<'SQL'
                AND rc.code = p_room_type
          )
      );

    DROP TEMPORARY TABLE IF EXISTS tmp_rf_posted_room;
    CREATE TEMPORARY TABLE tmp_rf_posted_room (
        room_id VARCHAR(50) NOT NULL,
        svc_date DATE NOT NULL,
        has_rm TINYINT NOT NULL DEFAULT 0,
        has_eb TINYINT NOT NULL DEFAULT 0,
        PRIMARY KEY (room_id, svc_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    INSERT INTO tmp_rf_posted_room (room_id, svc_date, has_rm, has_eb)
    SELECT
        COALESCE(NULLIF(TRIM(sb0.RentalRoomId2), ''), NULLIF(TRIM(sb0.RentalRoomId1), '')) AS room_id,
        DATE(COALESCE(rnb0.date, sb0.Date)) AS svc_date,
        MAX(CASE WHEN UPPER(TRIM(sb0.ServiceId)) = 'RM' AND COALESCE(rnb0.is_room_night, 1) = 1 THEN 1 ELSE 0 END) AS has_rm,
        MAX(CASE WHEN UPPER(TRIM(sb0.ServiceId)) = 'EB' THEN 1 ELSE 0 END) AS has_eb
    FROM service_bills sb0
    LEFT JOIN room_night_bills rnb0 ON rnb0.bill_id = sb0.Ma
    WHERE COALESCE(sb0.Edit, 0) = 0
      AND COALESCE(sb0.Status, 1) <> 3
      AND UPPER(TRIM(sb0.ServiceId)) IN ('RM', 'EB')
      AND DATE(COALESCE(rnb0.date, sb0.Date)) BETWEEN v_from AND v_to
      AND COALESCE(NULLIF(TRIM(sb0.RentalRoomId2), ''), NULLIF(TRIM(sb0.RentalRoomId1), '')) IS NOT NULL
    GROUP BY room_id, svc_date;

    DROP TEMPORARY TABLE IF EXISTS tmp_rf_brs;
    CREATE TEMPORARY TABLE tmp_rf_brs (
        booking_room_id VARCHAR(50) NOT NULL,
        svc_date DATE NOT NULL,
        rm_amt DECIMAL(15,2) NULL,
        eb_amt DECIMAL(15,2) NULL,
        er_amt DECIMAL(15,2) NOT NULL DEFAULT 0,
        oth_amt DECIMAL(15,2) NOT NULL DEFAULT 0,
        PRIMARY KEY (booking_room_id, svc_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    INSERT INTO tmp_rf_brs (booking_room_id, svc_date, rm_amt, eb_amt, er_amt, oth_amt)
    SELECT
        brs.booking_room_id,
        DATE(brs.service_date) AS svc_date,
        SUM(CASE WHEN UPPER(TRIM(brs.service_code)) = 'RM' AND COALESCE(brs.is_posted, 0) = 0 THEN brs.total_amount ELSE NULL END) AS rm_amt,
        SUM(CASE WHEN UPPER(TRIM(brs.service_code)) = 'EB' AND COALESCE(brs.is_posted, 0) = 0 THEN brs.total_amount ELSE NULL END) AS eb_amt,
        COALESCE(SUM(CASE WHEN FIND_IN_SET(UPPER(TRIM(brs.service_code)), v_er_codes) > 0 AND COALESCE(brs.is_posted, 0) = 0 THEN brs.total_amount ELSE 0 END), 0) AS er_amt,
        COALESCE(SUM(CASE WHEN UPPER(TRIM(brs.service_code)) NOT IN ('RM', 'EB') AND FIND_IN_SET(UPPER(TRIM(brs.service_code)), v_revenue_codes) > 0 AND COALESCE(brs.is_posted, 0) = 0 THEN brs.total_amount ELSE 0 END), 0) AS oth_amt
    FROM booking_room_services brs
    WHERE brs.deleted_at IS NULL
      AND DATE(brs.service_date) BETWEEN v_from AND v_to
    GROUP BY brs.booking_room_id, DATE(brs.service_date);

    WITH RECURSIVE calendar AS (
SQL,
                ],
                [
                    <<<'SQL'
            CASE
                WHEN DATE(br.arrival_date) = DATE(br.departure_date)
                 AND COALESCE(br.status, 0) IN (1, 2)
                 AND EXISTS (
                     SELECT 1
                     FROM service_bills sb0
                     INNER JOIN room_night_bills rnb0 ON rnb0.bill_id = sb0.Ma
                     WHERE COALESCE(NULLIF(TRIM(sb0.RentalRoomId2), ''), NULLIF(TRIM(sb0.RentalRoomId1), '')) = br.id
                       AND COALESCE(sb0.Edit, 0) = 0
                       AND COALESCE(sb0.Status, 1) <> 3
                       AND UPPER(TRIM(sb0.ServiceId)) = 'RM'
                       AND COALESCE(rnb0.is_room_night, 1) = 1
                       AND DATE(COALESCE(rnb0.date, sb0.Date)) = DATE(br.arrival_date)
                 )
                THEN 1
                ELSE 0
            END AS has_same_day_rm_night,
SQL,
                    <<<'SQL'
            CASE
                WHEN DATE(br.arrival_date) = DATE(br.departure_date)
                 AND COALESCE(br.status, 0) IN (1, 2)
                 AND EXISTS (
                     SELECT 1
                     FROM tmp_rf_posted_room pr0
                     WHERE pr0.room_id = br.id
                       AND pr0.svc_date = DATE(br.arrival_date)
                       AND pr0.has_rm = 1
                 )
                THEN 1
                ELSE 0
            END AS has_same_day_rm_night,
SQL,
                ],
                [
                    "          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')\n          AND (COALESCE(p_area, '') = '' OR r.area = p_area)\n    ), posted_bills AS (",
                    <<<'SQL'
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
          AND (COALESCE(p_area, '') = '' OR r.area = p_area)
          AND GREATEST(DATE(br.departure_date), DATE(br.arrival_date)) >= v_from
          AND (
              LEAST(DATE(br.arrival_date), DATE(COALESCE(br.actual_arrival_date, br.arrival_date))) <= v_to
              OR EXISTS (
                  SELECT 1
                  FROM booking_rooms AS prev0
                  WHERE prev0.booking_id = br.booking_id
                    AND prev0.move_room = br.id
                    AND prev0.deleted_at IS NULL
                    AND LEAST(DATE(prev0.arrival_date), DATE(COALESCE(prev0.actual_arrival_date, prev0.arrival_date))) <= v_to
              )
          )
    ), posted_bills AS (
SQL,
                ],
                [
                    <<<'SQL'
            COALESCE(pb.posted_rm, 0) + COALESCE(SUM(CASE
                WHEN (c.dt >= v_system_date OR COALESCE(pb.posted_rm, 0) + COALESCE(pb.posted_rmday, 0) + COALESCE(pb.posted_eb, 0) + COALESCE(pb.posted_er, 0) + COALESCE(pb.posted_oth, 0) = 0)
                 AND ((c.dt >= er.arrival_date AND c.dt < er.departure_date)
                   OR (er.status IN (0, 1, 2) AND er.arrival_date = c.dt AND er.departure_date = c.dt AND er.is_day_use = 1))
                 AND er.is_day_use = 0
                 AND NOT EXISTS (
                     SELECT 1
                     FROM service_bills sb1
                     LEFT JOIN room_night_bills rnb1 ON rnb1.bill_id = sb1.Ma
                     WHERE COALESCE(NULLIF(TRIM(sb1.RentalRoomId2), ''), NULLIF(TRIM(sb1.RentalRoomId1), '')) = er.id
                       AND COALESCE(sb1.Edit, 0) = 0
                       AND COALESCE(sb1.Status, 1) <> 3
                       AND UPPER(TRIM(sb1.ServiceId)) = 'RM'
                       AND DATE(COALESCE(rnb1.date, sb1.Date)) = c.dt
                 )
                THEN GREATEST(
                    COALESCE(
                        (
                            SELECT SUM(brs.total_amount)
                            FROM booking_room_services brs
                            WHERE brs.booking_room_id = er.id
                              AND UPPER(TRIM(brs.service_code)) = 'RM'
                              AND DATE(brs.service_date) = c.dt
                              AND COALESCE(brs.is_posted, 0) = 0
                              AND brs.deleted_at IS NULL
                        ),
                        CASE
                            WHEN UPPER(COALESCE(er.rate_code, '')) IN ('FOC', 'HU') THEN 0
                            ELSE COALESCE(er.rate, 0)
                        END
                    ) - CASE
                        WHEN p_include_breakfast = 0
                         AND (COALESCE(er.breakfast, 0) = 1 OR COALESCE(er.booking_breakfast_included, 0) = 1)
                        THEN COALESCE(er.adults, 0) * v_breakfast_adult_rate + COALESCE(er.children_qty, 0) * v_breakfast_child_rate
                        ELSE 0
                    END,
                    0
                )
                ELSE 0
            END), 0) AS RM,
            COALESCE(pb.posted_rmday, 0) + COALESCE(SUM(CASE
                WHEN (c.dt >= v_system_date OR COALESCE(pb.posted_rm, 0) + COALESCE(pb.posted_rmday, 0) + COALESCE(pb.posted_eb, 0) + COALESCE(pb.posted_er, 0) + COALESCE(pb.posted_oth, 0) = 0)
                 AND ((c.dt >= er.arrival_date AND c.dt < er.departure_date)
                   OR (er.status IN (0, 1, 2) AND er.arrival_date = c.dt AND er.departure_date = c.dt AND er.is_day_use = 1))
                 AND er.is_day_use = 1
                 AND NOT EXISTS (
                     SELECT 1
                     FROM service_bills sb1
                     LEFT JOIN room_night_bills rnb1 ON rnb1.bill_id = sb1.Ma
                     WHERE COALESCE(NULLIF(TRIM(sb1.RentalRoomId2), ''), NULLIF(TRIM(sb1.RentalRoomId1), '')) = er.id
                       AND COALESCE(sb1.Edit, 0) = 0
                       AND COALESCE(sb1.Status, 1) <> 3
                       AND UPPER(TRIM(sb1.ServiceId)) = 'RM'
                       AND DATE(COALESCE(rnb1.date, sb1.Date)) = c.dt
                 )
                THEN GREATEST(
                    COALESCE(
                        (
                            SELECT SUM(brs.total_amount)
                            FROM booking_room_services brs
                            WHERE brs.booking_room_id = er.id
                              AND UPPER(TRIM(brs.service_code)) = 'RM'
                              AND DATE(brs.service_date) = c.dt
                              AND COALESCE(brs.is_posted, 0) = 0
                              AND brs.deleted_at IS NULL
                        ),
                        CASE
                            WHEN UPPER(COALESCE(er.rate_code, '')) IN ('FOC', 'HU') THEN 0
                            ELSE COALESCE(er.rate, 0)
                        END
                    ) - CASE
                        WHEN p_include_breakfast = 0
                         AND (COALESCE(er.breakfast, 0) = 1 OR COALESCE(er.booking_breakfast_included, 0) = 1)
                        THEN COALESCE(er.adults, 0) * v_breakfast_adult_rate + COALESCE(er.children_qty, 0) * v_breakfast_child_rate
                        ELSE 0
                    END,
                    0
                )
                ELSE 0
            END), 0) AS RMDay,
            COALESCE(pb.posted_eb, 0) + COALESCE(SUM(CASE
                WHEN (c.dt >= v_system_date OR COALESCE(pb.posted_rm, 0) + COALESCE(pb.posted_rmday, 0) + COALESCE(pb.posted_eb, 0) + COALESCE(pb.posted_er, 0) + COALESCE(pb.posted_oth, 0) = 0)
                 AND ((c.dt >= er.arrival_date AND c.dt < er.departure_date)
                   OR (er.status IN (0, 1, 2) AND er.arrival_date = c.dt AND er.departure_date = c.dt AND er.is_day_use = 1))
                 AND NOT EXISTS (
                     SELECT 1
                     FROM service_bills sb2
                     LEFT JOIN room_night_bills rnb2 ON rnb2.bill_id = sb2.Ma
                     WHERE COALESCE(NULLIF(TRIM(sb2.RentalRoomId2), ''), NULLIF(TRIM(sb2.RentalRoomId1), '')) = er.id
                       AND COALESCE(sb2.Edit, 0) = 0
                       AND COALESCE(sb2.Status, 1) <> 3
                       AND UPPER(TRIM(sb2.ServiceId)) = 'EB'
                       AND DATE(COALESCE(rnb2.date, sb2.Date)) = c.dt
                 )
                THEN COALESCE(
                    (
                        SELECT SUM(brs.total_amount)
                        FROM booking_room_services brs
                        WHERE brs.booking_room_id = er.id
                          AND UPPER(TRIM(brs.service_code)) = 'EB'
                          AND DATE(brs.service_date) = c.dt
                          AND COALESCE(brs.is_posted, 0) = 0
                          AND brs.deleted_at IS NULL
                    ),
                    COALESCE(er.extra_bed_rate, 0) * COALESCE(er.extra_bed_qty, 0)
                )
                ELSE 0
            END), 0) AS EB,
            COALESCE(pb.posted_er, 0) + COALESCE(SUM(CASE
                WHEN (c.dt >= v_system_date OR COALESCE(pb.posted_rm, 0) + COALESCE(pb.posted_rmday, 0) + COALESCE(pb.posted_eb, 0) + COALESCE(pb.posted_er, 0) + COALESCE(pb.posted_oth, 0) = 0)
                 AND ((c.dt >= er.arrival_date AND c.dt < er.departure_date)
                   OR (er.status IN (0, 1, 2) AND er.arrival_date = c.dt AND er.departure_date = c.dt AND er.is_day_use = 1))
                THEN COALESCE((
                    SELECT SUM(brs.total_amount)
                    FROM booking_room_services brs
                    WHERE brs.booking_room_id = er.id
                      AND FIND_IN_SET(UPPER(TRIM(brs.service_code)), v_er_codes) > 0
                      AND DATE(brs.service_date) = c.dt
                      AND COALESCE(brs.is_posted, 0) = 0
                      AND brs.deleted_at IS NULL
                ), 0)
                ELSE 0
            END), 0) AS ER,
            COALESCE(pb.posted_oth, 0) + COALESCE(SUM(CASE
                WHEN (c.dt >= v_system_date OR COALESCE(pb.posted_rm, 0) + COALESCE(pb.posted_rmday, 0) + COALESCE(pb.posted_eb, 0) + COALESCE(pb.posted_er, 0) + COALESCE(pb.posted_oth, 0) = 0)
                 AND ((c.dt >= er.arrival_date AND c.dt < er.departure_date)
                   OR (er.status IN (0, 1, 2) AND er.arrival_date = c.dt AND er.departure_date = c.dt AND er.is_day_use = 1))
                THEN COALESCE((
                    SELECT SUM(brs.total_amount)
                    FROM booking_room_services brs
                    WHERE brs.booking_room_id = er.id
                      AND UPPER(TRIM(brs.service_code)) NOT IN ('RM', 'EB')
                      AND FIND_IN_SET(UPPER(TRIM(brs.service_code)), v_revenue_codes) > 0
                      AND DATE(brs.service_date) = c.dt
                      AND COALESCE(brs.is_posted, 0) = 0
                      AND brs.deleted_at IS NULL
                ), 0)
                ELSE 0
            END), 0) AS OthRev,
SQL,
                    <<<'SQL'
            COALESCE(pb.posted_rm, 0) + COALESCE(SUM(CASE
                WHEN (c.dt >= v_system_date OR COALESCE(pb.posted_rm, 0) + COALESCE(pb.posted_rmday, 0) + COALESCE(pb.posted_eb, 0) + COALESCE(pb.posted_er, 0) + COALESCE(pb.posted_oth, 0) = 0)
                 AND ((c.dt >= er.arrival_date AND c.dt < er.departure_date)
                   OR (er.status IN (0, 1, 2) AND er.arrival_date = c.dt AND er.departure_date = c.dt AND er.is_day_use = 1))
                 AND er.is_day_use = 0
                 AND COALESCE(prs.has_rm, 0) = 0
                THEN GREATEST(
                    COALESCE(
                        rbs.rm_amt,
                        CASE
                            WHEN UPPER(COALESCE(er.rate_code, '')) IN ('FOC', 'HU') THEN 0
                            ELSE COALESCE(er.rate, 0)
                        END
                    ) - CASE
                        WHEN p_include_breakfast = 0
                         AND (COALESCE(er.breakfast, 0) = 1 OR COALESCE(er.booking_breakfast_included, 0) = 1)
                        THEN COALESCE(er.adults, 0) * v_breakfast_adult_rate + COALESCE(er.children_qty, 0) * v_breakfast_child_rate
                        ELSE 0
                    END,
                    0
                )
                ELSE 0
            END), 0) AS RM,
            COALESCE(pb.posted_rmday, 0) + COALESCE(SUM(CASE
                WHEN (c.dt >= v_system_date OR COALESCE(pb.posted_rm, 0) + COALESCE(pb.posted_rmday, 0) + COALESCE(pb.posted_eb, 0) + COALESCE(pb.posted_er, 0) + COALESCE(pb.posted_oth, 0) = 0)
                 AND ((c.dt >= er.arrival_date AND c.dt < er.departure_date)
                   OR (er.status IN (0, 1, 2) AND er.arrival_date = c.dt AND er.departure_date = c.dt AND er.is_day_use = 1))
                 AND er.is_day_use = 1
                 AND COALESCE(prs.has_rm, 0) = 0
                THEN GREATEST(
                    COALESCE(
                        rbs.rm_amt,
                        CASE
                            WHEN UPPER(COALESCE(er.rate_code, '')) IN ('FOC', 'HU') THEN 0
                            ELSE COALESCE(er.rate, 0)
                        END
                    ) - CASE
                        WHEN p_include_breakfast = 0
                         AND (COALESCE(er.breakfast, 0) = 1 OR COALESCE(er.booking_breakfast_included, 0) = 1)
                        THEN COALESCE(er.adults, 0) * v_breakfast_adult_rate + COALESCE(er.children_qty, 0) * v_breakfast_child_rate
                        ELSE 0
                    END,
                    0
                )
                ELSE 0
            END), 0) AS RMDay,
            COALESCE(pb.posted_eb, 0) + COALESCE(SUM(CASE
                WHEN (c.dt >= v_system_date OR COALESCE(pb.posted_rm, 0) + COALESCE(pb.posted_rmday, 0) + COALESCE(pb.posted_eb, 0) + COALESCE(pb.posted_er, 0) + COALESCE(pb.posted_oth, 0) = 0)
                 AND ((c.dt >= er.arrival_date AND c.dt < er.departure_date)
                   OR (er.status IN (0, 1, 2) AND er.arrival_date = c.dt AND er.departure_date = c.dt AND er.is_day_use = 1))
                 AND COALESCE(prs.has_eb, 0) = 0
                THEN COALESCE(
                    rbs.eb_amt,
                    COALESCE(er.extra_bed_rate, 0) * COALESCE(er.extra_bed_qty, 0)
                )
                ELSE 0
            END), 0) AS EB,
            COALESCE(pb.posted_er, 0) + COALESCE(SUM(CASE
                WHEN (c.dt >= v_system_date OR COALESCE(pb.posted_rm, 0) + COALESCE(pb.posted_rmday, 0) + COALESCE(pb.posted_eb, 0) + COALESCE(pb.posted_er, 0) + COALESCE(pb.posted_oth, 0) = 0)
                 AND ((c.dt >= er.arrival_date AND c.dt < er.departure_date)
                   OR (er.status IN (0, 1, 2) AND er.arrival_date = c.dt AND er.departure_date = c.dt AND er.is_day_use = 1))
                THEN COALESCE(rbs.er_amt, 0)
                ELSE 0
            END), 0) AS ER,
            COALESCE(pb.posted_oth, 0) + COALESCE(SUM(CASE
                WHEN (c.dt >= v_system_date OR COALESCE(pb.posted_rm, 0) + COALESCE(pb.posted_rmday, 0) + COALESCE(pb.posted_eb, 0) + COALESCE(pb.posted_er, 0) + COALESCE(pb.posted_oth, 0) = 0)
                 AND ((c.dt >= er.arrival_date AND c.dt < er.departure_date)
                   OR (er.status IN (0, 1, 2) AND er.arrival_date = c.dt AND er.departure_date = c.dt AND er.is_day_use = 1))
                THEN COALESCE(rbs.oth_amt, 0)
                ELSE 0
            END), 0) AS OthRev,
SQL,
                ],
                [
                    "        FROM calendar c\n        LEFT JOIN eligible_rooms er ON 1 = 1\n        LEFT JOIN posted_bills pb ON pb.bill_date = c.dt",
                    <<<'SQL'
        FROM calendar c
        LEFT JOIN eligible_rooms er
          ON (
              er.departure_date = c.dt
              OR er.true_arrival_date = c.dt
              OR (c.dt >= er.arrival_date AND c.dt < er.departure_date)
              OR (er.arrival_date = c.dt AND er.departure_date = c.dt)
          )
        LEFT JOIN posted_bills pb ON pb.bill_date = c.dt
        LEFT JOIN tmp_rf_posted_room prs ON prs.room_id = er.id AND prs.svc_date = c.dt
        LEFT JOIN tmp_rf_brs rbs ON rbs.booking_room_id = er.id AND rbs.svc_date = c.dt
SQL,
                ],
                [
                    "    FROM daily_calc\n    ORDER BY report_date ASC;\nEND",
                    "    FROM daily_calc\n    ORDER BY report_date ASC;\n\n    DROP TEMPORARY TABLE IF EXISTS tmp_rf_posted_room;\n    DROP TEMPORARY TABLE IF EXISTS tmp_rf_brs;\nEND",
                ],
            ],
        ];
    }
};
