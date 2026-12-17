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
            'rpt_deposits_sale' => [
                [
                    "DATE_FORMAT(p.date, '%d/%m/%Y') AS PaymentDate,\n            LEFT(",
                    "DATE_FORMAT(p.date, '%d/%m/%Y') AS PaymentDate,\n            DATE_FORMAT(p.created_at, '%d/%m/%Y') AS CreatedDate,\n            LEFT(",
                ],
                [
                    "                ' / Thanh Toán: ',\n                COALESCE(p.payment_method_id, '')",
                    "                ': ',\n                COALESCE(NULLIF(pm.name, ''), p.payment_method_id, '')",
                ],
                [
                    "COALESCE(pm.name, p.payment_method_id, '') AS PaymentMethodName,",
                    "COALESCE(NULLIF(pm.name, ''), p.payment_method_id, '') AS PaymentMethodName,",
                ],
            ],
            'rpt_total_revenue' => [
                $this->fullBusinessDayPatch(),
                [
                    <<<'SQL'
        ROUND(SUM(bl.amount), 2) AS amount,
        ROUND(SUM(bl.original_rate), 2) AS original_rate,
        ROUND(SUM(bl.service_charge_amount), 2) AS service_charge_amount,
        ROUND(SUM(bl.tax_amount), 2) AS tax_amount
SQL,
                    <<<'SQL'
        SUM(bl.amount) AS amount,
        SUM(bl.original_rate) AS original_rate,
        SUM(bl.service_charge_amount) AS service_charge_amount,
        SUM(bl.tax_amount) AS tax_amount
SQL,
                ],
            ],
            'rpt_cancelled_invoices_payments_with_date' => $this->cancellationPatches(),
            'rpt_nationality_statistics' => [
                [
                    "        WHERE pn.stay_date < v_system_date\n        UNION\n        SELECT br.id AS rental_room_id, d.stay_date",
                    <<<'SQL'
        WHERE pn.stay_date < v_system_date
        UNION
        SELECT day_use.id AS rental_room_id, DATE(day_use.arrival_date) AS stay_date
        FROM booking_rooms day_use
        WHERE day_use.deleted_at IS NULL
          AND day_use.is_day_use = 1
          AND day_use.status IN (1, 2)
          AND DATE(day_use.arrival_date) = DATE(day_use.departure_date)
          AND DATE(day_use.arrival_date) BETWEEN v_from AND v_to
          AND DATE(day_use.arrival_date) < v_system_date
        UNION
        SELECT br.id AS rental_room_id, d.stay_date
SQL,
                ],
                [
                    "b.id AS booking_id\n        FROM room_nights rn",
                    "b.id AS booking_id,\n            CASE WHEN COALESCE(br.is_day_use, 0) = 1 AND DATE(br.arrival_date) = DATE(br.departure_date) THEN 0 ELSE 1 END AS night_count\n        FROM room_nights rn",
                ],
                [
                    'COUNT(*) AS GuestNight,',
                    'SUM(night_count) AS GuestNight,',
                ],
                [
                    "THEN COUNT(DISTINCT CONCAT(booking_id, ':', guest_id))\n                ELSE COUNT(*)",
                    "THEN COUNT(DISTINCT CONCAT(booking_id, ':', guest_id))\n                ELSE SUM(night_count)",
                ],
                [
                    "AND (COALESCE(p_guest_type, '') = '' OR LOWER(COALESCE(g.guest_type, '')) LIKE CONCAT('%', LOWER(p_guest_type), '%'))",
                    <<<'SQL'
AND (COALESCE(p_guest_type, '') = ''
              OR LOWER(TRIM(g.guest_type)) = LOWER(TRIM(p_guest_type))
              OR EXISTS (
                  SELECT 1 FROM guest_types gt
                  WHERE CAST(gt.id AS CHAR) = p_guest_type
                    AND LOWER(TRIM(g.guest_type)) IN (LOWER(gt.code), LOWER(gt.name))
              ))
SQL,
                ],
            ],
            'rpt_accommodation_register_dk14' => [
                ['AND br.move_room IS NULL', "AND COALESCE(NULLIF(TRIM(br.move_room), ''), '0') = '0'"],
                [
                    "        IF(g.dob IS NOT NULL, DATE_FORMAT(g.dob, '%d/%m/%Y'), '') AS Birthday,",
                    <<<'SQL'
        COALESCE(DATE_FORMAT(g.dob, '%d/%m/%Y'), '') AS Birthday,
        CASE WHEN LOWER(CAST(g.gender AS CHAR)) IN ('0', 'm', 'male', 'nam') THEN DATE_FORMAT(g.dob, '%d/%m/%Y') ELSE '' END AS MaleBirthday,
        CASE WHEN LOWER(CAST(g.gender AS CHAR)) IN ('1', 'f', 'female', 'nu', 'nữ') THEN DATE_FORMAT(g.dob, '%d/%m/%Y') ELSE '' END AS FemaleBirthday,
SQL,
                ],
                [
                    "        COALESCE(NULLIF(g.passport_number, ''), NULLIF(g.id_number, ''), '') AS PassPort,\n        COALESCE(NULLIF(g.id_type",
                    <<<'SQL'
        COALESCE(NULLIF(g.passport_number, ''), NULLIF(g.id_number, ''), '') AS PassPort,
        CONCAT_WS(' - ', COALESCE(NULLIF(g.passport_number, ''), NULLIF(g.id_number, '')),
            CASE WHEN NULLIF(g.passport_number, '') IS NULL AND NULLIF(g.id_number, '') IS NOT NULL
                 THEN DATE_FORMAT(g.id_issue_date, '%d/%m/%Y') END) AS IdentityDocument,
        '' AS NotificationContact, '' AS NotificationRecipient, '' AS RegistrationRemarks,
        COALESCE(NULLIF(g.id_type
SQL,
                ],
                [
                    "        CASE WHEN UPPER(COALESCE(n.nationality_id, g.nationality_code, '')) IN ('VNM', 'VN') THEN '1' ELSE '0' END AS VN,",
                    <<<'SQL'
        CONCAT_WS(' ', TIME_FORMAT(COALESCE(brg.actual_arrival_time, br.arrival_time), '%H:%i'),
            DATE_FORMAT(COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date), '%d/%m/%Y')) AS ArrivalStamp,
        CONCAT_WS(' ', TIME_FORMAT(COALESCE(brg.actual_checkout_time, br.CheckoutTime, br.departure_time), '%H:%i'),
            DATE_FORMAT(COALESCE(brg.actual_checkout_date, br.CheckoutDate, br.departure_date), '%d/%m/%Y')) AS DepartureStamp,
        IF(UPPER(COALESCE(n.nationality_id, g.nationality_code, '')) IN ('VNM', 'VN'), '1', '0') AS VN,
SQL,
                ],
            ],
            'rpt_accommodation_report_dk13' => [
                [
                    "        END AS DiffPercent\n    FROM grouped",
                    <<<'SQL'
        END AS DiffPercent,
        NULLIF(GREATEST(NumGuestCurrent - NumGuestCompare, 0), 0) AS IncreaseCount,
        NULLIF(GREATEST(NumGuestCompare - NumGuestCurrent, 0), 0) AS DecreaseCount,
        '' AS Remarks
    FROM grouped
SQL,
                ],
            ],
            'rpt_booking_log_by_time' => [
                [
                    'AND br.status IN (0, 1, 2, 4, 100)',
                    <<<'SQL'
AND (br.status IN (0, 1, 2, 4) OR (
          br.status = 100 AND NOT EXISTS (
              SELECT 1
              FROM booking_rooms replacement
              WHERE replacement.id = br.move_room
                AND replacement.booking_id = br.booking_id
                AND replacement.deleted_at IS NULL
                AND replacement.status IN (0, 1, 2, 4, 100)
                AND DATE(replacement.arrival_date) = DATE(br.arrival_date)
                AND DATE(replacement.departure_date) = DATE(br.departure_date)
          )
      ))
SQL,
                ],
            ],
            'rpt_service_revenue_detail' => [
                $this->fullBusinessDayPatch(),
                [
                    "WHERE v_services = '' OR FIND_IN_SET(bl.service_id, v_services) > 0",
                    "WHERE v_services IN ('', '*') OR FIND_IN_SET(bl.service_id, v_services) > 0",
                ],
                [
                    "            COALESCE(NULLIF(sb.RegisterID2, 0), br.booking_id) AS booking_id,\n            br.room_number,",
                    <<<'SQL'
            COALESCE(NULLIF(sb.RegisterID2, 0), br.booking_id, NULLIF(sb.RegisterId1, 0)) AS booking_id,
            br.room_number,
            CASE WHEN br.booking_id = b.id THEN br.id END AS checkout_room_id,
SQL,
                ],
                [
                    <<<'SQL'
        LEFT JOIN booking_rooms AS br
            ON br.id = COALESCE(NULLIF(sb.RentalRoomId2, ''), NULLIF(sb.RentalRoomId1, ''))
        LEFT JOIN bookings AS b
            ON b.id = COALESCE(NULLIF(sb.RegisterID2, 0), br.booking_id)
SQL,
                    <<<'SQL'
        LEFT JOIN booking_rooms AS br ON br.id = CASE
            WHEN NULLIF(TRIM(sb.RentalRoomId2), '') IS NOT NULL THEN TRIM(sb.RentalRoomId2)
            WHEN NULLIF(sb.RegisterId1, 0) IS NOT NULL AND sb.RegisterId1 <> NULLIF(sb.RegisterID2, 0) THEN (
                SELECT CASE WHEN COUNT(*) = 1 THEN MIN(target_room.id) END
                FROM booking_rooms AS target_room
                WHERE target_room.booking_id = sb.RegisterID2
                  AND target_room.status IN (0, 1, 2)
                  AND target_room.deleted_at IS NULL
            )
            WHEN NULLIF(sb.RegisterID2, 0) IS NULL OR sb.RegisterId1 = sb.RegisterID2 THEN NULLIF(TRIM(sb.RentalRoomId1), '')
        END
        LEFT JOIN bookings AS b
            ON b.id = COALESCE(NULLIF(sb.RegisterID2, 0), br.booking_id, NULLIF(sb.RegisterId1, 0))
SQL,
                ],
                [
                    "bl.bill_date, bl.booking_id, bl.room_number,\n            bl.arrival_date, bl.departure_date, bl.guest_name, bl.description,\n            bl.outlet_code, bl.username, bl.service_id,\n            SUM",
                    "bl.bill_date, bl.booking_id, bl.room_number,\n            bl.checkout_room_id, bl.arrival_date, bl.departure_date, bl.guest_name, bl.description,\n            bl.outlet_code, bl.username, bl.service_id,\n            SUM",
                ],
                [
                    "        GROUP BY\n            bl.bill_id, bl.payment_id, bl.bill_date, bl.booking_id, bl.room_number,\n            bl.arrival_date,",
                    "        GROUP BY bl.bill_id, bl.payment_id, bl.bill_date, bl.booking_id, bl.room_number,\n            bl.checkout_room_id, bl.arrival_date,",
                ],
                [
                    "COALESCE(g.room_number, '') AS Room,\n        g.guest_name AS GuestName,",
                    "COALESCE(g.room_number, '') AS Room,\n        COALESCE(g.checkout_room_id, '') AS CheckoutRoomId, g.guest_name AS GuestName,",
                ],
                [
                    'OVER (ORDER BY g.service_id, g.bill_date, g.bill_id) AS STT,',
                    'OVER (ORDER BY g.bill_date, g.service_id, g.bill_id) AS STT,',
                ],
                [
                    'ORDER BY g.service_id, g.bill_date, g.bill_id;',
                    'ORDER BY g.bill_date, g.service_id, g.bill_id;',
                ],
                [
                    <<<'SQL'
        ROUND(g.original_rate, 0) AS OriginalRate,
        ROUND(g.service_charge_amount, 0) AS ServiceChargeAmount,
        ROUND(g.tax_amount, 0) AS TaxAmount,
        ROUND(g.amount, 0) AS Amount,
SQL,
                    <<<'SQL'
        g.original_rate AS OriginalRate,
        g.service_charge_amount AS ServiceChargeAmount,
        g.tax_amount AS TaxAmount,
        g.amount AS Amount,
SQL,
                ],
            ],
            'rpt_starlet_room_forecast' => [
                [
                    "        0.00 AS bf_amt,\n        COALESCE(br.adults, 0) AS adults,",
                    <<<'SQL'
        CASE
            WHEN COALESCE(br.breakfast, 0) = 1 OR COALESCE(b.breakfast_included, 0) = 1
            THEN COALESCE(br.adults, 0) * COALESCE(hs.breakfast_adult_rate, 0)
                + COALESCE(br.children_qty, 0) * COALESCE(hs.breakfast_child_rate, 0)
            ELSE 0
        END AS bf_amt,
        COALESCE(br.adults, 0) AS adults,
SQL,
                ],
                [
                    "    WHERE d.dt >= v_system_date\n      AND COALESCE(rs.is_availability, 1) = 1",
                    "    LEFT JOIN hotel_settings hs ON hs.id = (SELECT MIN(id) FROM hotel_settings)\n    WHERE d.dt >= v_system_date AND COALESCE(rs.is_availability, 1) = 1",
                ],
                [
                    "        TenRooms,\n        AlmRooms,",
                    "        TenRooms,\n        0 AS SeriRooms,\n        AlmRooms,",
                ],
                [
                    <<<'SQL'
            v_total_rooms AS TotalRooms,
            COALESCE(l.ooo_cnt, 0) AS OutOfOrder,
            COALESCE(l.oos_cnt, 0) AS OutOfService,
            GREATEST(v_total_rooms - COALESCE(l.ooo_cnt, 0), 0) AS InventoryAvailable,
SQL,
                    <<<'SQL'
            COALESCE(snap.room_available + snap.ooo_room, v_total_rooms) AS TotalRooms,
            COALESCE(snap.ooo_room, l.ooo_cnt, 0) AS OutOfOrder,
            COALESCE(l.oos_cnt, 0) AS OutOfService,
            COALESCE(snap.room_available, GREATEST(v_total_rooms - COALESCE(l.ooo_cnt, 0), 0)) AS InventoryAvailable,
SQL,
                ],
                [
                    "        FROM tmp_st_dates d\n        LEFT JOIN tmp_st_locks l ON l.dt = d.dt",
                    <<<'SQL'
        FROM tmp_st_dates d
        LEFT JOIN night_audit_room_sales_forecast_snapshots snap
            ON v_area = '' AND d.dt < v_system_date
            AND snap.id = (
                SELECT s.id FROM night_audit_room_sales_forecast_snapshots s
                WHERE s.snapshot_date = d.dt
                ORDER BY s.id DESC
                LIMIT 1
            )
        LEFT JOIN tmp_st_locks l ON d.dt = l.dt
SQL,
                ],
                [
                    "        ROUND(CASE WHEN InventoryAvailable = 0 THEN 0 ELSE RMRev / InventoryAvailable END, 0) AS RevPAR\n    FROM daily",
                    "        ROUND(CASE WHEN InventoryAvailable = 0 THEN 0 ELSE RMRev / InventoryAvailable END, 0) AS RevPAR,\n        ROUND(CASE WHEN TotalPax = 0 THEN 0 ELSE OccRooms * 1.0 / TotalPax END, 2) AS ALOS\n    FROM daily",
                ],
            ],
        ];
    }

    private function fullBusinessDayPatch(): array
    {
        return [
            "SET v_to_time = IF(v_by_time = 1, COALESCE(TIME(NULLIF(TRIM(p_to_time), '')), '23:59:00'), '23:59:00');",
            "SET v_to_time = IF(v_by_time = 1, COALESCE(TIME(NULLIF(TRIM(p_to_time), '')), '23:59:00'), '23:59:59');",
        ];
    }

    private function cancellationPatches(): array
    {
        return [
            [
                "            ON duong.Pack1 = CAST(am.Ma AS CHAR)\n            OR duong.AdjustmentBillId = am.Ma",
                <<<'SQL'
            ON (duong.Pack1 = CAST(am.Ma AS CHAR)
                OR (NULLIF(duong.Pack1, '') IS NULL AND (
                    duong.AdjustmentBillId = am.Ma OR am.Pack1 = CAST(duong.Ma AS CHAR)
                )))
SQL,
            ],
            [
                "          AND duong.Pack1 IS NOT NULL\n          AND (",
                "          AND duong.Amount < 0\n          AND am.Amount > 0\n          AND am.Status = 3 AND am.Edit = 1\n          AND (",
            ],
            [
                'OR (p_show_dep_date = 0 AND CAST(am.UpdatedDate AS DATE) = v_from)',
                'OR (p_show_dep_date = 0 AND CAST(COALESCE(am.UpdatedDate, duong.UpdatedDate) AS DATE) BETWEEN v_from AND v_to)',
            ],
            [
                "            ON duong.reversal_ref = am.id\n            OR duong.reversal_ref = am.legacy_id",
                <<<'SQL'
            ON (duong.reversal_ref = am.id
                OR (duong.reversal_ref IS NULL AND am.reversal_ref = duong.id)
                OR (duong.reversal_ref = am.legacy_id AND NOT EXISTS (
                    SELECT 1 FROM payments native_payment
                    WHERE native_payment.id = duong.reversal_ref
                      AND native_payment.status = 3 AND native_payment.edit_flag = 1
                      AND native_payment.amount > 0
                )))
SQL,
            ],
            [
                <<<'SQL'
          AND duong.amount > 0
          AND am.amount < 0
          AND duong.deleted_at IS NULL
          AND CAST(COALESCE(am.date, am.created_at) AS DATE) BETWEEN v_from AND v_to
SQL,
                <<<'SQL'
          AND duong.amount < 0
          AND am.amount > 0
          AND am.status = 3 AND am.edit_flag = 1
          AND CAST(COALESCE(duong.date, duong.created_at) AS DATE) BETWEEN v_from AND v_to
SQL,
            ],
        ];
    }
};
