<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;

/**
 * Fix 3 verified bugs found in the 2026-12-28 deploy-backup 69-report audit:
 * 1. rpt_reception_cashier_shift: deduplicate booking_room_guests primary guest join
 *    so payments are never duplicated when a room has >1 active is_primary=1 row.
 * 2. rpt_revenue_army: exclude internal rooms (rooms.is_internal = 1 or room_number LIKE '0%')
 *    in tmp_ra_room_agg and tmp_ra_rooms.
 * 3. rpt_booking_log_by_time: exclude internal rooms (rooms.is_internal = 1 or room_number LIKE '0%')
 *    in both Create and Cancel candidate inserts into tmp_bklog_cand.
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
            'rpt_reception_cashier_shift' => [
                [
                    "    LEFT JOIN booking_room_guests brg ON brg.booking_room_id = br.id AND brg.is_primary = 1 AND COALESCE(brg.status, 0) <> 3",
                    <<<'SQL'
    LEFT JOIN (
        SELECT booking_room_id, guest_id
        FROM (
            SELECT
                booking_room_id,
                guest_id,
                ROW_NUMBER() OVER (PARTITION BY booking_room_id ORDER BY id ASC) AS rn
            FROM booking_room_guests
            WHERE is_primary = 1 AND COALESCE(status, 0) <> 3
        ) brg_ranked
        WHERE brg_ranked.rn = 1
    ) brg ON brg.booking_room_id = br.id
SQL,
                ],
            ],
            'rpt_revenue_army' => [
                [
                    "    FROM booking_rooms br\n    INNER JOIN tmp_ra_cand_bookings cb ON cb.booking_id = br.booking_id\n    WHERE br.deleted_at IS NULL\n      AND COALESCE(br.status, 0) IN (0, 1, 2, 4, 100)",
                    "    FROM booking_rooms br\n    INNER JOIN tmp_ra_cand_bookings cb ON cb.booking_id = br.booking_id\n    LEFT JOIN rooms r_chk ON r_chk.room_number = br.room_number\n    WHERE br.deleted_at IS NULL\n      AND COALESCE(br.status, 0) IN (0, 1, 2, 4, 100)\n      AND COALESCE(r_chk.is_internal, 0) = 0\n      AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')",
                ],
                [
                    "    FROM booking_rooms br\n    INNER JOIN tmp_ra_bookings eb ON eb.booking_id = br.booking_id\n    WHERE br.deleted_at IS NULL;",
                    "    FROM booking_rooms br\n    INNER JOIN tmp_ra_bookings eb ON eb.booking_id = br.booking_id\n    LEFT JOIN rooms r_chk ON r_chk.room_number = br.room_number\n    WHERE br.deleted_at IS NULL\n      AND COALESCE(r_chk.is_internal, 0) = 0\n      AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%');",
                ],
            ],
            'rpt_booking_log_by_time' => [
                [
                    "    FROM bookings b\n    INNER JOIN booking_rooms br ON br.booking_id = b.id AND br.deleted_at IS NULL\n    WHERE b.deleted_at IS NULL\n      AND (br.status IN (0, 1, 2, 4) OR (",
                    "    FROM bookings b\n    INNER JOIN booking_rooms br ON br.booking_id = b.id AND br.deleted_at IS NULL\n    LEFT JOIN rooms r_chk ON r_chk.room_number = br.room_number\n    WHERE b.deleted_at IS NULL\n      AND COALESCE(r_chk.is_internal, 0) = 0\n      AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')\n      AND (br.status IN (0, 1, 2, 4) OR (",
                ],
                [
                    "        FROM bookings b\n        INNER JOIN booking_rooms br ON br.booking_id = b.id AND br.deleted_at IS NULL\n        LEFT JOIN booking_cancel_logs bcl ON bcl.id = (",
                    "        FROM bookings b\n        INNER JOIN booking_rooms br ON br.booking_id = b.id AND br.deleted_at IS NULL\n        LEFT JOIN rooms r_chk ON r_chk.room_number = br.room_number\n        LEFT JOIN booking_cancel_logs bcl ON bcl.id = (",
                ],
                [
                    "        WHERE b.deleted_at IS NULL\n          AND br.status = 3",
                    "        WHERE b.deleted_at IS NULL\n          AND COALESCE(r_chk.is_internal, 0) = 0\n          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')\n          AND br.status = 3",
                ],
            ],
        ];
    }
};
