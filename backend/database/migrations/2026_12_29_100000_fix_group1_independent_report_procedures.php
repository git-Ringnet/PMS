<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;

/**
 * Fix verified independent Group 1 report stored-procedure bugs without touching
 * any report patched on 2026-12-28 or any shared frontend files:
 *  - rpt_total_revenue (62), rpt_service_revenue_detail (63), rpt_management_revenue_statistics (69):
 *      sum line original amount instead of unit price OriginalRate.
 *  - rpt_minibar_invoices (27), rpt_laundry_invoices (25), rpt_breakage_invoices (26):
 *      fix inverted p_order_type (ASC/DESC).
 *  - rpt_minibar_invoices_by_product (33), rpt_laundry_invoices_by_product (29), rpt_breakage_invoices_by_product (30):
 *      align p_shift filter with *_INVOICES (prefer sb_active.Ca / sb_origin.Ca before h.BillShift).
 *  - rpt_cancelled_bookings (10):
 *      join registration_statuses on booking_status_id instead of id in both branches.
 *  - rpt_cancelled_rooms (12):
 *      deduplicate booking_cancel_logs to latest entry per booking_room_id and filter br.status = 3 on CancelDate.
 *  - rpt_due_in_rooms (8), rpt_due_out_rooms (9):
 *      use ranked_guests (ROW_NUMBER() = 1) like arriving/departing rooms instead of hard is_primary = 1.
 *  - rpt_room_type_statistics (70):
 *      exclude non-active/deleted booking_rooms (status NOT IN 0,1,2) from posted room-night counts.
 *  - rpt_deposits_sale (32):
 *      honor p_show_deposit instead of hardcoding p.pack2 = 'DPR'.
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
        $oldHkOrder = <<<'SQL'
                CASE WHEN UPPER(COALESCE(p_order_by, 'MA')) = 'ROOM' AND UPPER(COALESCE(p_order_type, 'ASC')) = 'ASC' THEN Room END DESC,
                CASE WHEN UPPER(COALESCE(p_order_by, 'MA')) = 'ROOM' AND UPPER(COALESCE(p_order_type, 'ASC')) = 'DESC' THEN Room END ASC,
                CASE WHEN UPPER(COALESCE(p_order_by, 'MA')) = 'DATE' AND UPPER(COALESCE(p_order_type, 'ASC')) = 'ASC' THEN SortDate END DESC,
                CASE WHEN UPPER(COALESCE(p_order_by, 'MA')) = 'DATE' AND UPPER(COALESCE(p_order_type, 'ASC')) = 'DESC' THEN SortDate END ASC,
                CASE WHEN UPPER(COALESCE(p_order_by, 'MA')) = 'SERVICEID' AND UPPER(COALESCE(p_order_type, 'ASC')) = 'ASC' THEN SortServiceId END DESC,
                CASE WHEN UPPER(COALESCE(p_order_by, 'MA')) = 'SERVICEID' AND UPPER(COALESCE(p_order_type, 'ASC')) = 'DESC' THEN SortServiceId END ASC,
                CASE WHEN UPPER(COALESCE(p_order_by, 'MA')) = 'REFID' AND UPPER(COALESCE(p_order_type, 'ASC')) = 'ASC' THEN SortRefId END DESC,
                CASE WHEN UPPER(COALESCE(p_order_by, 'MA')) = 'REFID' AND UPPER(COALESCE(p_order_type, 'ASC')) = 'DESC' THEN SortRefId END ASC,
                CASE WHEN UPPER(COALESCE(p_order_type, 'ASC')) = 'ASC' THEN SortBillId END DESC,
                CASE WHEN UPPER(COALESCE(p_order_type, 'ASC')) = 'DESC' THEN SortBillId END ASC
SQL;

        $newHkOrder = <<<'SQL'
                CASE WHEN UPPER(COALESCE(p_order_by, 'MA')) = 'ROOM' AND UPPER(COALESCE(p_order_type, 'ASC')) = 'ASC' THEN Room END ASC,
                CASE WHEN UPPER(COALESCE(p_order_by, 'MA')) = 'ROOM' AND UPPER(COALESCE(p_order_type, 'ASC')) = 'DESC' THEN Room END DESC,
                CASE WHEN UPPER(COALESCE(p_order_by, 'MA')) = 'DATE' AND UPPER(COALESCE(p_order_type, 'ASC')) = 'ASC' THEN SortDate END ASC,
                CASE WHEN UPPER(COALESCE(p_order_by, 'MA')) = 'DATE' AND UPPER(COALESCE(p_order_type, 'ASC')) = 'DESC' THEN SortDate END DESC,
                CASE WHEN UPPER(COALESCE(p_order_by, 'MA')) = 'SERVICEID' AND UPPER(COALESCE(p_order_type, 'ASC')) = 'ASC' THEN SortServiceId END ASC,
                CASE WHEN UPPER(COALESCE(p_order_by, 'MA')) = 'SERVICEID' AND UPPER(COALESCE(p_order_type, 'ASC')) = 'DESC' THEN SortServiceId END DESC,
                CASE WHEN UPPER(COALESCE(p_order_by, 'MA')) = 'REFID' AND UPPER(COALESCE(p_order_type, 'ASC')) = 'ASC' THEN SortRefId END ASC,
                CASE WHEN UPPER(COALESCE(p_order_by, 'MA')) = 'REFID' AND UPPER(COALESCE(p_order_type, 'ASC')) = 'DESC' THEN SortRefId END DESC,
                CASE WHEN UPPER(COALESCE(p_order_type, 'ASC')) = 'ASC' THEN SortBillId END ASC,
                CASE WHEN UPPER(COALESCE(p_order_type, 'ASC')) = 'DESC' THEN SortBillId END DESC
SQL;

        $oldHkShift = "AND (p_shift IS NULL OR p_shift = '' OR CAST(h.BillShift AS CHAR) COLLATE utf8mb4_unicode_ci LIKE CONCAT('%', p_shift, '%'))";
        $newHkShift = "AND (p_shift IS NULL OR p_shift = '' OR COALESCE(NULLIF(TRIM(sb_active.Ca), ''), NULLIF(TRIM(sb_origin.Ca), ''), CAST(h.BillShift AS CHAR), '') COLLATE utf8mb4_unicode_ci LIKE CONCAT('%', p_shift, '%'))";

        $oldDueInJoin = "        INNER JOIN booking_room_guests AS brg ON brg.booking_room_id = br.id AND brg.status IN (0, 1, 2)\n        INNER JOIN guests AS g ON g.id = brg.guest_id";
        $newDueInJoin = <<<'SQL'
        INNER JOIN (
            SELECT
                rg.id,
                rg.booking_room_id,
                rg.guest_id,
                rg.status,
                rg.actual_checkout_date,
                CASE
                    WHEN ROW_NUMBER() OVER (
                        PARTITION BY rg.booking_room_id
                        ORDER BY rg.is_primary DESC,
                                 CASE rg.status WHEN 1 THEN 0 WHEN 0 THEN 1 WHEN 2 THEN 2 ELSE 3 END,
                                 rg.id ASC
                    ) = 1 THEN 1
                    ELSE 0
                END AS is_primary
            FROM booking_room_guests AS rg
            WHERE rg.status IN (0, 1, 2)
        ) AS brg ON brg.booking_room_id = br.id
        INNER JOIN guests AS g ON g.id = brg.guest_id
SQL;

        $oldDueOutJoin = <<<'SQL'
        INNER JOIN booking_room_guests AS brg
            ON brg.booking_room_id = br.id
           AND brg.status IN (0, 1, 2)
           AND (brg.actual_checkout_date IS NULL OR DATE(brg.actual_checkout_date) >= DATE(COALESCE(
                CASE WHEN br.CheckoutDate IS NOT NULL AND YEAR(br.CheckoutDate) > 0 AND MONTH(br.CheckoutDate) > 0 AND DAY(br.CheckoutDate) > 0 THEN br.CheckoutDate ELSE NULL END,
                CASE WHEN br.arrival_date IS NOT NULL AND YEAR(br.arrival_date) > 0 AND MONTH(br.arrival_date) > 0 AND DAY(br.arrival_date) > 0 AND br.ActutalNumOfDays IS NOT NULL THEN DATE_ADD(br.arrival_date, INTERVAL br.ActutalNumOfDays DAY) ELSE NULL END,
                CASE WHEN br.departure_date IS NOT NULL AND YEAR(br.departure_date) > 0 AND MONTH(br.departure_date) > 0 AND DAY(br.departure_date) > 0 THEN br.departure_date ELSE NULL END
            )))
        INNER JOIN guests AS g ON g.id = brg.guest_id
SQL;

        $newDueOutJoin = <<<'SQL'
        INNER JOIN (
            SELECT
                rg.id,
                rg.booking_room_id,
                rg.guest_id,
                rg.status,
                rg.actual_checkout_date,
                CASE
                    WHEN ROW_NUMBER() OVER (
                        PARTITION BY rg.booking_room_id
                        ORDER BY rg.is_primary DESC,
                                 CASE rg.status WHEN 1 THEN 0 WHEN 0 THEN 1 WHEN 2 THEN 2 ELSE 3 END,
                                 rg.id ASC
                    ) = 1 THEN 1
                    ELSE 0
                END AS is_primary
            FROM booking_room_guests AS rg
            WHERE rg.status IN (0, 1, 2)
        ) AS brg
            ON brg.booking_room_id = br.id
           AND (brg.actual_checkout_date IS NULL OR DATE(brg.actual_checkout_date) >= DATE(COALESCE(
                CASE WHEN br.CheckoutDate IS NOT NULL AND YEAR(br.CheckoutDate) > 0 AND MONTH(br.CheckoutDate) > 0 AND DAY(br.CheckoutDate) > 0 THEN br.CheckoutDate ELSE NULL END,
                CASE WHEN br.arrival_date IS NOT NULL AND YEAR(br.arrival_date) > 0 AND MONTH(br.arrival_date) > 0 AND DAY(br.arrival_date) > 0 AND br.ActutalNumOfDays IS NOT NULL THEN DATE_ADD(br.arrival_date, INTERVAL br.ActutalNumOfDays DAY) ELSE NULL END,
                CASE WHEN br.departure_date IS NOT NULL AND YEAR(br.departure_date) > 0 AND MONTH(br.departure_date) > 0 AND DAY(br.departure_date) > 0 THEN br.departure_date ELSE NULL END
            )))
        INNER JOIN guests AS g ON g.id = brg.guest_id
SQL;

        $oldCancelledRoomsWhere = <<<'SQL'
        (COALESCE(p_view_type, 'CancelDate') <> 'ArrivalDate'
            AND l.cancelled_at >= p_from_date
            AND l.cancelled_at < DATE_ADD(p_to_date, INTERVAL 1 DAY))
SQL;

        $newCancelledRoomsWhere = <<<'SQL'
        (COALESCE(p_view_type, 'CancelDate') <> 'ArrivalDate'
            AND l.cancelled_at >= p_from_date
            AND l.cancelled_at < DATE_ADD(p_to_date, INTERVAL 1 DAY)
            AND br.status = 3)
SQL;

        return [
            'rpt_total_revenue' => [
                [
                    'COALESCE(d.OriginalRate, 0) AS original_rate,',
                    'COALESCE(d.OriginalAmount, d.DetailBillOriginalAmount, d.OriginalRate * COALESCE(d.Quantity, 1), 0) AS original_rate,',
                ],
            ],
            'rpt_service_revenue_detail' => [
                [
                    'COALESCE(d.OriginalRate, 0) AS original_rate,',
                    'COALESCE(d.OriginalAmount, d.DetailBillOriginalAmount, d.OriginalRate * COALESCE(d.Quantity, 1), 0) AS original_rate,',
                ],
            ],
            'rpt_management_revenue_statistics' => [
                [
                    'CASE WHEN v_not_tax = 1 THEN COALESCE(sbd.OriginalRate, 0) ELSE COALESCE(sbd.Amount, 0) END AS amt,',
                    'CASE WHEN v_not_tax = 1 THEN COALESCE(sbd.OriginalAmount, sbd.DetailBillOriginalAmount, sbd.OriginalRate * COALESCE(sbd.Quantity, 1), 0) ELSE COALESCE(sbd.Amount, 0) END AS amt,',
                ],
            ],
            'rpt_minibar_invoices' => [
                [$oldHkOrder, $newHkOrder],
            ],
            'rpt_laundry_invoices' => [
                [$oldHkOrder, $newHkOrder],
            ],
            'rpt_breakage_invoices' => [
                [$oldHkOrder, $newHkOrder],
            ],
            'rpt_minibar_invoices_by_product' => [
                [$oldHkShift, $newHkShift],
            ],
            'rpt_laundry_invoices_by_product' => [
                [$oldHkShift, $newHkShift],
            ],
            'rpt_breakage_invoices_by_product' => [
                [$oldHkShift, $newHkShift],
            ],
            'rpt_cancelled_bookings' => [
                [
                    "        LEFT JOIN registration_statuses AS rs ON rs.id = b.registration_status_id\n        LEFT JOIN cancel_reasons AS cr ON cr.id = l.cancel_reason_id\n        LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(id) FROM hotel_settings)\n        WHERE l.cancel_type = 'booking'\n          AND b.status = 3\n          AND l.id = (\n              SELECT MAX(active_log.id)\n              FROM booking_cancel_logs AS active_log\n              WHERE active_log.booking_id = b.id\n                AND active_log.cancel_type = 'booking'\n          )\n          AND COALESCE(r.is_internal, 0) = 0",
                    "        LEFT JOIN registration_statuses AS rs ON rs.booking_status_id = b.registration_status_id\n        LEFT JOIN cancel_reasons AS cr ON cr.id = l.cancel_reason_id\n        LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(id) FROM hotel_settings)\n        WHERE l.cancel_type = 'booking'\n          AND b.status = 3\n          AND l.id = (\n              SELECT MAX(active_log.id)\n              FROM booking_cancel_logs AS active_log\n              WHERE active_log.booking_id = b.id\n                AND active_log.cancel_type = 'booking'\n          )\n          AND COALESCE(r.is_internal, 0) = 0",
                ],
                [
                    "        LEFT JOIN registration_statuses AS rs ON rs.id = b.registration_status_id\n        LEFT JOIN cancel_reasons AS cr ON cr.id = l.cancel_reason_id\n        LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(id) FROM hotel_settings)\n        LEFT JOIN (\n            SELECT\n                counted_room.booking_id,",
                    "        LEFT JOIN registration_statuses AS rs ON rs.booking_status_id = b.registration_status_id\n        LEFT JOIN cancel_reasons AS cr ON cr.id = l.cancel_reason_id\n        LEFT JOIN hotel_settings AS hs ON hs.id = (SELECT MIN(id) FROM hotel_settings)\n        LEFT JOIN (\n            SELECT\n                counted_room.booking_id,",
                ],
            ],
            'rpt_cancelled_rooms' => [
                [
                    "WHERE l.cancel_type = 'room'",
                    "WHERE l.cancel_type = 'room'\n      AND l.id = (SELECT MAX(l2.id) FROM booking_cancel_logs l2 WHERE l2.booking_room_id = l.booking_room_id AND l2.cancel_type = 'room')",
                ],
                [$oldCancelledRoomsWhere, $newCancelledRoomsWhere],
            ],
            'rpt_due_in_rooms' => [
                [$oldDueInJoin, $newDueInJoin],
            ],
            'rpt_due_out_rooms' => [
                [$oldDueOutJoin, $newDueOutJoin],
            ],
            'rpt_room_type_statistics' => [
                [
                    'IF(COALESCE(rs.is_availability,1)=1 AND b.id IS NOT NULL AND rn.is_room_night=1,1,0) nights,',
                    'IF(COALESCE(rs.is_availability,1)=1 AND b.id IS NOT NULL AND br.deleted_at IS NULL AND br.status IN (0,1,2,100) AND rn.is_room_night=1,1,0) nights,',
                ],
            ],
            'rpt_deposits_sale' => [
                [
                    "          AND (COALESCE(p_show_amount_zero, 0) = 1 OR p.amount <> 0)\n          AND COALESCE(p.pack2, '') = 'DPR'",
                    "          AND (COALESCE(p_show_amount_zero, 0) = 1 OR p.amount <> 0)\n          AND (COALESCE(p_show_deposit, 1) = 1 OR COALESCE(p.pack2, '') <> 'DPR')",
                ],
            ],
        ];
    }
};
