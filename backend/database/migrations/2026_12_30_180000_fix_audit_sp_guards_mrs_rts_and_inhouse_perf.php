<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Fix verified report SP defects, latent internal-room/soft-delete guards, and performance:
 *  - rpt_inhouse_rooms (#04): pre-aggregate room_night_bills once into room_night_agg (ROW_NUMBER)
 *    and bound room_days to stay range OR billed night (fixes 3-year ~5-6.7s slowdown -> <100ms,
 *    preserving late check-in nights where sb.Date = arrival_date - 1).
 *  - rpt_ooo_lock_history (#06), rpt_oos_lock_history (#07): add rooms.is_internal=0 & NOT LIKE '0%' guard.
 *  - rpt_room_moves (#11): add deleted_at, active booking status, is_internal=0, NOT LIKE '0%' on both old/new legs.
 *  - rpt_cancelled_rooms (#12): add deleted_at, is_internal=0, NOT LIKE '0%' guard.
 *  - rpt_no_show (#13): keep intentional 4x G0000116 behavior (2026_12_29_190000); add deleted_at,
 *    is_internal=0, NOT LIKE '0%', and sb.Status <> 3 guards.
 *  - rpt_no_show_by_day (#15): add deleted_at, is_internal=0, NOT LIKE '0%', and sb.Status <> 3 guards.
 *  - rpt_transportation (#22): exclude b.status = 4 (No-Show) in addition to 3 (Cancelled).
 *  - rpt_paid_company_debts_legacy_army_v2 (#40): add s.deleted_at IS NULL, p.deleted_at IS NULL,
 *    br/b deleted_at guards, is_internal=0 & NOT LIKE '0%' guard.
 *  - rpt_management_revenue_statistics (#69): add br.status IN (0,1,2) in tmp_ms_posted and honor
 *    IsRoomNightRoomDayUse in tmp_ms_future (matches RF/CO/STARLET/RTS).
 *  - rpt_room_type_statistics (#70): ROUND instead of TRUNCATE on ADR and TotalADR.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        (new ReportProcedurePatch)->apply($this->patches(), false);
    }

    public function down(): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        (new ReportProcedurePatch)->apply($this->patches(), true);
    }

    private function patches(): array
    {
        $irOld = <<<'SQL'
    room_days AS (
        SELECT br.id, d.stay_date,
               DATE(COALESCE(br.CheckoutDate, br.departure_date, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY))) AS checkout_date,
               COALESCE((
                   SELECT rnb.rate
                   FROM service_bills AS sb
                   INNER JOIN room_night_bills AS rnb ON rnb.bill_id = sb.Ma AND rnb.is_room_night = 1
                   WHERE sb.RentalRoomId1 = br.id
                     AND sb.Date >= d.stay_date
                     AND sb.Date < DATE_ADD(d.stay_date, INTERVAL 1 DAY)
                     AND sb.ServiceId = 'RM'
                     AND COALESCE(sb.Edit, 0) = 0
                     AND COALESCE(sb.Status, 1) <> 3
                   ORDER BY sb.Ma DESC
                   LIMIT 1
               ), br.rate) AS night_rate,
               EXISTS (
                   SELECT 1
                   FROM service_bills AS sb
                   INNER JOIN room_night_bills AS rnb ON rnb.bill_id = sb.Ma AND rnb.is_room_night = 1
                   WHERE sb.RentalRoomId1 = br.id
                     AND sb.Date >= d.stay_date
                     AND sb.Date < DATE_ADD(d.stay_date, INTERVAL 1 DAY)
                     AND sb.ServiceId = 'RM'
                     AND COALESCE(sb.Edit, 0) = 0
                     AND COALESCE(sb.Status, 1) <> 3
               ) AS has_room_night
        FROM booking_rooms AS br
        CROSS JOIN report_dates AS d
        WHERE br.deleted_at IS NULL
          AND br.status IN (0, 1, 2, 4, 100)
    ),
SQL;
        $irNew = <<<'SQL'
    room_night_agg AS (
        SELECT br_id, stay_date, night_rate
        FROM (
            SELECT sb.RentalRoomId1 AS br_id,
                   DATE(sb.Date) AS stay_date,
                   rnb.rate AS night_rate,
                   ROW_NUMBER() OVER (PARTITION BY sb.RentalRoomId1, DATE(sb.Date) ORDER BY sb.Ma DESC) AS rn
            FROM service_bills AS sb
            INNER JOIN room_night_bills AS rnb ON rnb.bill_id = sb.Ma AND rnb.is_room_night = 1
            WHERE p_from_date IS NOT NULL
              AND p_to_date IS NOT NULL
              AND sb.Date >= p_from_date
              AND sb.Date < DATE_ADD(p_to_date, INTERVAL 1 DAY)
              AND sb.ServiceId = 'RM'
              AND COALESCE(sb.Edit, 0) = 0
              AND COALESCE(sb.Status, 1) <> 3
        ) AS ranked_rn
        WHERE rn = 1
    ),
    room_days AS (
        SELECT br.id, d.stay_date,
               DATE(COALESCE(br.CheckoutDate, br.departure_date, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY))) AS checkout_date,
               COALESCE(rna.night_rate, br.rate) AS night_rate,
               IF(rna.br_id IS NOT NULL, 1, 0) AS has_room_night
        FROM booking_rooms AS br
        INNER JOIN report_dates AS d
            ON d.stay_date BETWEEN DATE(br.arrival_date) AND DATE(COALESCE(br.CheckoutDate, br.departure_date, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY)))
        LEFT JOIN room_night_agg AS rna ON rna.br_id = br.id AND rna.stay_date = d.stay_date
        WHERE br.deleted_at IS NULL
          AND br.status IN (0, 1, 2, 4, 100)
        UNION
        SELECT br.id, rna.stay_date,
               DATE(COALESCE(br.CheckoutDate, br.departure_date, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY))) AS checkout_date,
               COALESCE(rna.night_rate, br.rate) AS night_rate,
               1 AS has_room_night
        FROM room_night_agg AS rna
        INNER JOIN booking_rooms AS br ON br.id = rna.br_id
        WHERE br.deleted_at IS NULL
          AND br.status IN (0, 1, 2, 4, 100) /* ir_perf_20261230 */
    ),
SQL;

        return [
            'rpt_inhouse_rooms' => [
                [$irOld, $irNew],
            ],
            'rpt_ooo_lock_history' => [
                [
                    "    FROM room_locks rl\n    WHERE UPPER(COALESCE(rl.lock_type, 'OOO')) = 'OOO'",
                    "    FROM room_locks rl\n    LEFT JOIN rooms r_int ON r_int.room_number = rl.room_number\n    WHERE /* ooo_int_guard */ UPPER(COALESCE(rl.lock_type, 'OOO')) = 'OOO'\n      AND COALESCE(r_int.is_internal, 0) = 0\n      AND (rl.room_number IS NULL OR rl.room_number NOT LIKE '0%')",
                ],
            ],
            'rpt_oos_lock_history' => [
                [
                    "    FROM room_locks rl\n    WHERE UPPER(rl.lock_type) = 'OOS'",
                    "    FROM room_locks rl\n    LEFT JOIN rooms r_int ON r_int.room_number = rl.room_number\n    WHERE /* oos_int_guard */ UPPER(rl.lock_type) = 'OOS'\n      AND COALESCE(r_int.is_internal, 0) = 0\n      AND (rl.room_number IS NULL OR rl.room_number NOT LIKE '0%')",
                ],
            ],
            'rpt_room_moves' => [
                [
                    "    LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(id) FROM hotel_settings)\n    WHERE old_br.status = 100",
                    "    LEFT JOIN bookings AS old_b_int ON old_b_int.id = old_br.booking_id\n    LEFT JOIN bookings AS new_b_int ON new_b_int.id = new_br.booking_id\n    LEFT JOIN rooms AS old_r_int ON old_r_int.room_number = old_br.room_number\n    LEFT JOIN rooms AS new_r_int ON new_r_int.room_number = new_br.room_number\n    LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(id) FROM hotel_settings)\n    WHERE /* rm_int_guard */ old_br.status = 100\n      AND old_br.deleted_at IS NULL\n      AND new_br.deleted_at IS NULL\n      AND (old_b_int.id IS NULL OR (old_b_int.deleted_at IS NULL AND COALESCE(old_b_int.status, 0) NOT IN (3, 4)))\n      AND (new_b_int.id IS NULL OR (new_b_int.deleted_at IS NULL AND COALESCE(new_b_int.status, 0) NOT IN (3, 4)))\n      AND COALESCE(old_r_int.is_internal, 0) = 0\n      AND COALESCE(new_r_int.is_internal, 0) = 0\n      AND (old_br.room_number IS NULL OR old_br.room_number NOT LIKE '0%')\n      AND (new_br.room_number IS NULL OR new_br.room_number NOT LIKE '0%')",
                ],
            ],
            'rpt_cancelled_rooms' => [
                [
                    "    LEFT JOIN hotel_settings hs ON hs.id = (SELECT MIN(hs1.id) FROM hotel_settings hs1)\n    WHERE l.cancel_type = 'room'",
                    "    LEFT JOIN rooms r_int ON r_int.room_number = br.room_number\n    LEFT JOIN hotel_settings hs ON hs.id = (SELECT MIN(hs1.id) FROM hotel_settings hs1)\n    WHERE /* cr_int_guard */ l.cancel_type = 'room'\n      AND br.deleted_at IS NULL\n      AND b.deleted_at IS NULL\n      AND COALESCE(r_int.is_internal, 0) = 0\n      AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')",
                ],
            ],
            'rpt_no_show' => [
                [
                    "    LEFT JOIN companies c ON c.id = b.company_id\n    LEFT JOIN hotel_settings hs ON hs.id = (SELECT MIN(id) FROM hotel_settings)",
                    "    LEFT JOIN companies c ON c.id = b.company_id\n    LEFT JOIN rooms r_int ON /* ns_int_join */ r_int.room_number = br.room_number\n    LEFT JOIN hotel_settings hs ON hs.id = (SELECT MIN(id) FROM hotel_settings)",
                ],
                [
                    "        WHERE sb.ServiceId = 'RM' AND sb.Edit = 0\n          AND sb.Date >= p_from_date AND sb.Date < DATE_ADD(p_to_date, INTERVAL 1 DAY)",
                    "        WHERE /* ns_sb_guard */ sb.ServiceId = 'RM' AND sb.Edit = 0 AND COALESCE(sb.Status, 1) <> 3\n          AND sb.Date >= p_from_date AND sb.Date < DATE_ADD(p_to_date, INTERVAL 1 DAY)",
                ],
                [
                    '    WHERE br.status = 4 AND ns.noshow_date IS NOT NULL',
                    "    WHERE /* ns_int_guard */ br.status = 4 AND ns.noshow_date IS NOT NULL\n      AND br.deleted_at IS NULL\n      AND b.deleted_at IS NULL\n      AND COALESCE(r_int.is_internal, 0) = 0\n      AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')",
                ],
            ],
            'rpt_no_show_by_day' => [
                [
                    "    LEFT JOIN companies c ON c.id = b.company_id\n    LEFT JOIN hotel_settings hs ON hs.id = (SELECT MIN(id) FROM hotel_settings)",
                    "    LEFT JOIN companies c ON c.id = b.company_id\n    LEFT JOIN rooms r_int ON /* nsd_int_join */ r_int.room_number = br.room_number\n    LEFT JOIN hotel_settings hs ON hs.id = (SELECT MIN(id) FROM hotel_settings)",
                ],
                [
                    "        WHERE sb.ServiceId = 'RM' AND sb.Edit = 0\n        GROUP BY sb.RentalRoomId1, DATE(sb.Date)",
                    "        WHERE /* nsd_sb_guard */ sb.ServiceId = 'RM' AND sb.Edit = 0 AND COALESCE(sb.Status, 1) <> 3\n        GROUP BY sb.RentalRoomId1, DATE(sb.Date)",
                ],
                [
                    "    WHERE lc.late_checkin_date >= p_from_date\n      AND lc.late_checkin_date < DATE_ADD(p_to_date, INTERVAL 1 DAY)",
                    "    WHERE /* nsd_int_guard */ lc.late_checkin_date >= p_from_date\n      AND lc.late_checkin_date < DATE_ADD(p_to_date, INTERVAL 1 DAY)\n      AND br.deleted_at IS NULL\n      AND b.deleted_at IS NULL\n      AND COALESCE(r_int.is_internal, 0) = 0\n      AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')",
                ],
            ],
            'rpt_transportation' => [
                [
                    "        WHERE b.deleted_at IS NULL\n          AND COALESCE(b.status, 0) <> 3",
                    "        WHERE /* trans_ns_guard */ b.deleted_at IS NULL\n          AND COALESCE(b.status, 0) NOT IN (3, 4)",
                ],
            ],
            'rpt_paid_company_debts_legacy_army_v2' => [
                [
                    '           AND s.edit_flag = 0',
                    "           AND /* pcd_s_del */ s.edit_flag = 0\n           AND s.deleted_at IS NULL",
                ],
                [
                    "        WHERE p.payment_method_id = 'AC'\n          AND p.amount > 0\n          AND p.edit_flag = 0",
                    "        WHERE /* pcd_p_guard */ p.payment_method_id = 'AC'\n          AND p.amount > 0\n          AND p.edit_flag = 0\n          AND p.deleted_at IS NULL\n          AND (br.id IS NULL OR br.deleted_at IS NULL)\n          AND (b.id IS NULL OR b.deleted_at IS NULL)\n          AND COALESCE(r.is_internal, 0) = 0\n          AND (COALESCE(r.room_number, br.room_number) IS NULL OR COALESCE(r.room_number, br.room_number) NOT LIKE '0%')",
                ],
            ],
            'rpt_management_revenue_statistics' => [
                [
                    "    DECLARE v_eligible_rooms INT DEFAULT 0;\n    DECLARE v_cur DATE;",
                    "    DECLARE v_eligible_rooms INT DEFAULT 0;\n    DECLARE v_is_room_night_day_use TINYINT DEFAULT 0; /* mrs_rn_du */\n    DECLARE v_cur DATE;",
                ],
                [
                    '    SELECT COUNT(*) INTO v_eligible_rooms',
                    "    SELECT COALESCE(MAX(CASE WHEN LOWER(name) = 'isroomnightroomdayuse' AND LOWER(TRIM(COALESCE(value, ''))) IN ('1', 'true', 'yes') THEN 1 ELSE 0 END), 0) INTO v_is_room_night_day_use FROM hotel_configs;\n    SELECT /* mrs_read_rn_du */ COUNT(*) INTO v_eligible_rooms",
                ],
                [
                    "    INNER JOIN booking_rooms br ON br.id = COALESCE(NULLIF(TRIM(sb.RentalRoomId1), ''), NULLIF(TRIM(sb.RentalRoomId2), ''))\n      AND br.deleted_at IS NULL",
                    "    INNER JOIN booking_rooms br ON /* mrs_no_ns */ br.id = COALESCE(NULLIF(TRIM(sb.RentalRoomId1), ''), NULLIF(TRIM(sb.RentalRoomId2), ''))\n      AND br.deleted_at IS NULL\n      AND br.status IN (0, 1, 2, 100)",
                ],
                [
                    '          OR (DATE(br.arrival_date) = DATE(COALESCE(br.CheckoutDate, br.departure_date)) AND d.dt = DATE(br.arrival_date) AND COALESCE(br.is_day_use, 0) = 1)',
                    '          OR (/* mrs_du_flag */ v_is_room_night_day_use = 1 AND DATE(br.arrival_date) = DATE(COALESCE(br.CheckoutDate, br.departure_date)) AND d.dt = DATE(br.arrival_date) AND COALESCE(br.is_day_use, 0) = 1)',
                ],
            ],
            'rpt_room_type_statistics' => [
                [
                    '           TRUNCATE(adr_base/COALESCE(NULLIF(occupied-house_use,0),1),0) ADR, revenue Rev,',
                    '           ROUND(adr_base/COALESCE(NULLIF(occupied-house_use,0),1),0) ADR, revenue Rev, /* rts_round_adr */',
                ],
                [
                    '           IF(seq=1,TRUNCATE(SUM(adr_base) OVER()/COALESCE(NULLIF(SUM(occupied-house_use) OVER(),0),1),0),0) TotalADR,',
                    '           IF(seq=1,ROUND(SUM(adr_base) OVER()/COALESCE(NULLIF(SUM(occupied-house_use) OVER(),0),1),0),0) TotalADR, /* rts_round_tadr */',
                ],
            ],
        ];
    }
};
