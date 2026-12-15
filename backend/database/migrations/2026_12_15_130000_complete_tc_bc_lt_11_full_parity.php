<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Connection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection();
        if (in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            (new ReportProcedurePatch())->apply($this->patches(), false);
        }

        $db->transaction(function () use ($db): void {
            $this->updateDepositsSalePaymentMethods($db, false);
            $this->updateTotalRevenueSumLabelCell($db, false);
            $this->updateBookingLogBreakfastCell($db, false);
        });
    }

    public function down(): void
    {
        $db = DB::connection();
        $db->transaction(function () use ($db): void {
            $this->updateBookingLogBreakfastCell($db, true);
            $this->updateTotalRevenueSumLabelCell($db, true);
            $this->updateDepositsSalePaymentMethods($db, true);
        });

        if (in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            (new ReportProcedurePatch())->apply($this->patches(), true);
        }
    }

    private function patches(): array
    {
        return [
            'rpt_deposits_sale' => $this->depositsSalePatches(),
            'rpt_sales_invoices' => $this->salesInvoicesPatches(),
            'rpt_total_revenue' => $this->totalRevenuePatches(),
            'rpt_service_revenue_detail' => $this->serviceRevenueDetailPatches(),
            'rpt_cancelled_invoices_payments_with_date' => $this->cancelledInvoicesPaymentsPatches(),
            'rpt_daily_frontdesk' => $this->dailyFrontdeskPatches(),
            'rpt_management_revenue_statistics' => $this->managementRevenuePatches(),
            'rpt_booking_log_by_time' => $this->bookingLogPatches(),
        ];
    }

    private function depositsSalePatches(): array
    {
        return [
            [
                '(SELECT sb.InvoiceId FROM service_bills AS sb WHERE sb.PaymentId = p.id ORDER BY sb.Ma LIMIT 1) AS BillID,',
                'COALESCE((SELECT sb.InvoiceId FROM service_bills AS sb WHERE (sb.PaymentId = p.payment_id OR (p.legacy_id IS NOT NULL AND sb.PaymentId = p.legacy_id) OR (sb.PaymentId = p.id AND NOT EXISTS (SELECT 1 FROM payments p2 WHERE p2.payment_id = sb.PaymentId))) ORDER BY sb.Ma LIMIT 1), p.invoice_id) AS BillID,',
            ],
            [
                "            COALESCE(NULLIF(p.guest_display, ''), NULLIF(b.booking_name, ''), NULLIF(g.full_name, ''), '') AS GuestInfo,",
                <<<'SQL'
            CASE
                WHEN COALESCE(b.id, p.booking_id) IS NOT NULL
                 AND TRIM(COALESCE(p.guest_display, '')) LIKE CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), COALESCE(b.id, p.booking_id), ' - %')
                    THEN TRIM(SUBSTRING(TRIM(p.guest_display), CHAR_LENGTH(CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), COALESCE(b.id, p.booking_id))) + 4))
                ELSE COALESCE(NULLIF(p.guest_display, ''), NULLIF(b.booking_name, ''), NULLIF(g.full_name, ''), '')
            END AS GuestInfo,
SQL,
            ],
            [
                '    ORDER BY base.PaymentDate, base.OpenTime, base.CompanyName, base.BookingCode, base.PaymentId;',
                "    ORDER BY STR_TO_DATE(base.PaymentDate, '%d/%m/%Y'), base.OpenTime, base.CompanyName, base.BookingCode, base.PaymentId;",
            ],
        ];
    }

    private function salesInvoicesPatches(): array
    {
        $oldUnpaidPaymentClause = <<<'SQL'
                          p.invoice_id IS NULL AND (
                              (bh.legacy_payment_id IS NOT NULL AND p.payment_id = bh.legacy_payment_id)
                              OR (NULLIF(TRIM(bh.payment_code), '') IS NOT NULL AND CAST(p.payment_id AS CHAR) = TRIM(bh.payment_code))
                              OR (bh.payment_id IS NOT NULL AND p.id = bh.payment_id)
                          )
SQL;
        $newUnpaidPaymentClause = <<<'SQL'
                          COALESCE(p.invoice_id, 0) = 0 AND (
                              (bh.legacy_payment_id IS NOT NULL AND p.payment_id = bh.legacy_payment_id)
                              OR (NULLIF(TRIM(bh.payment_code), '') IS NOT NULL AND CAST(p.payment_id AS CHAR) = TRIM(bh.payment_code))
                              OR (bh.payment_id IS NOT NULL AND p.id = bh.payment_id)
                              OR (bh.legacy_payment_id IS NOT NULL AND p.id = bh.legacy_payment_id)
                          )
SQL;

        return [
            [
                $oldUnpaidPaymentClause."\n                      )\n                  )\n                  AND COALESCE(p.edit_flag, 0) = 0 AND p.deleted_at IS NULL AND COALESCE(p.status, 0) <> 3\n                  AND pm.payment_group = 1\n                  AND COALESCE(p.pack2, '') <> 'DPR'\n            ) AS Cash,",
                $newUnpaidPaymentClause."\n                      )\n                  )\n                  AND COALESCE(p.edit_flag, 0) = 0 AND p.deleted_at IS NULL AND COALESCE(p.status, 0) <> 3\n                  AND pm.payment_group = 1\n                  AND COALESCE(p.pack2, '') <> 'DPR'\n            ) AS Cash,",
            ],
            [
                $oldUnpaidPaymentClause."\n                      )\n                  )\n                  AND COALESCE(p.edit_flag, 0) = 0 AND p.deleted_at IS NULL AND COALESCE(p.status, 0) <> 3\n                  AND pm.payment_group = 2\n                  AND COALESCE(p.pack2, '') <> 'DPR'\n            ) AS Card,",
                $newUnpaidPaymentClause."\n                      )\n                  )\n                  AND COALESCE(p.edit_flag, 0) = 0 AND p.deleted_at IS NULL AND COALESCE(p.status, 0) <> 3\n                  AND pm.payment_group = 2\n                  AND COALESCE(p.pack2, '') <> 'DPR'\n            ) AS Card,",
            ],
            [
                $oldUnpaidPaymentClause."\n                      )\n                  )\n                  AND COALESCE(p.edit_flag, 0) = 0 AND p.deleted_at IS NULL AND COALESCE(p.status, 0) <> 3\n                  AND pm.payment_group = 3\n            ) AS Voucher,",
                $newUnpaidPaymentClause."\n                      )\n                  )\n                  AND COALESCE(p.edit_flag, 0) = 0 AND p.deleted_at IS NULL AND COALESCE(p.status, 0) <> 3\n                  AND pm.payment_group = 3\n            ) AS Voucher,",
            ],
            [
                $oldUnpaidPaymentClause."\n                      )\n                  )\n                  AND COALESCE(p.edit_flag, 0) = 0 AND p.deleted_at IS NULL AND COALESCE(p.status, 0) <> 3\n                  AND pm.payment_group = 4\n            ) AS City,",
                $newUnpaidPaymentClause."\n                      )\n                  )\n                  AND COALESCE(p.edit_flag, 0) = 0 AND p.deleted_at IS NULL AND COALESCE(p.status, 0) <> 3\n                  AND pm.payment_group = 4\n            ) AS City,",
            ],
            [
                $oldUnpaidPaymentClause."\n                      )\n                  )\n                  AND COALESCE(p.edit_flag, 0) = 0 AND p.deleted_at IS NULL AND COALESCE(p.status, 0) <> 3\n                  AND pm.payment_group = 1\n                  AND COALESCE(p.pack2, '') = 'DPR'\n            ) AS DPCash,",
                $newUnpaidPaymentClause."\n                      )\n                  )\n                  AND COALESCE(p.edit_flag, 0) = 0 AND p.deleted_at IS NULL AND COALESCE(p.status, 0) <> 3\n                  AND pm.payment_group = 1\n                  AND COALESCE(p.pack2, '') = 'DPR'\n            ) AS DPCash,",
            ],
            [
                $oldUnpaidPaymentClause."\n                      )\n                  )\n                  AND COALESCE(p.edit_flag, 0) = 0 AND p.deleted_at IS NULL AND COALESCE(p.status, 0) <> 3\n                  AND pm.payment_group = 2\n                  AND COALESCE(p.pack2, '') = 'DPR'\n            ) AS DPCard,",
                $newUnpaidPaymentClause."\n                      )\n                  )\n                  AND COALESCE(p.edit_flag, 0) = 0 AND p.deleted_at IS NULL AND COALESCE(p.status, 0) <> 3\n                  AND pm.payment_group = 2\n                  AND COALESCE(p.pack2, '') = 'DPR'\n            ) AS DPCard,",
            ],
            [
                $oldUnpaidPaymentClause."\n                      )\n                  )\n                  AND COALESCE(p.edit_flag, 0) = 0 AND p.deleted_at IS NULL AND COALESCE(p.status, 0) <> 3\n                  AND p.vat_number IS NOT NULL AND p.vat_number <> ''\n                LIMIT 1\n            ) AS VATNo",
                $newUnpaidPaymentClause."\n                      )\n                  )\n                  AND COALESCE(p.edit_flag, 0) = 0 AND p.deleted_at IS NULL AND COALESCE(p.status, 0) <> 3\n                  AND p.vat_number IS NOT NULL AND p.vat_number <> ''\n                LIMIT 1\n            ) AS VATNo",
            ],
            [
                <<<'SQL'
        AND (
            NULLIF(TRIM(bh.pack1), '') IS NULL
            OR CASE
                WHEN LENGTH(TRIM(bh.pack1)) = 2 THEN TRIM(bh.pack1)
                ELSE SUBSTRING(TRIM(bh.pack1), 1, 2)
            END NOT IN (SELECT code FROM payment_methods WHERE is_free = 1)
        )
        AND bh.amount <> 0
SQL,
                <<<'SQL'
        AND (
            NULLIF(TRIM(bh.pack1), '') IS NULL
            OR EXISTS (
                SELECT 1
                FROM payment_methods pm_nonfree
                WHERE COALESCE(pm_nonfree.is_free, 0) = 0
                  AND FIND_IN_SET(pm_nonfree.code, REPLACE(UPPER(TRIM(bh.pack1)), ' ', '')) > 0
            )
            OR NOT EXISTS (
                SELECT 1
                FROM payment_methods pm_free
                WHERE pm_free.is_free = 1
                  AND FIND_IN_SET(pm_free.code, REPLACE(UPPER(TRIM(bh.pack1)), ' ', '')) > 0
            )
        )
        AND bh.amount <> 0
SQL,
            ],
        ];
    }

    private function totalRevenuePatches(): array
    {
        return [
            [
                <<<'SQL'
          AND (
              sb.PaymentId IS NULL
              OR EXISTS (
                  SELECT 1
                  FROM payments AS p
                  LEFT JOIN payment_methods AS pm
                      ON (pm.code = p.payment_method_id OR CAST(pm.id AS CHAR) = p.payment_method_id)
                  WHERE p.payment_id = sb.PaymentId
                    AND COALESCE(p.edit_flag, 0) = 0
                    AND p.deleted_at IS NULL
                    AND COALESCE(p.status, 0) <> 3
                    AND (COALESCE(p_view_free, 0) = 1 OR COALESCE(pm.is_free, 0) = 0)
              )
          )
SQL,
                <<<'SQL'
          AND (
              NULLIF(TRIM(CAST(sb.PaymentId AS CHAR)), '') IS NULL
              OR EXISTS (
                  SELECT 1
                  FROM payments AS p
                  LEFT JOIN payment_methods AS pm
                      ON (pm.code = p.payment_method_id OR CAST(pm.id AS CHAR) = p.payment_method_id)
                  WHERE (p.payment_id = sb.PaymentId OR (p.legacy_id IS NOT NULL AND p.legacy_id = sb.PaymentId))
                    AND COALESCE(p.edit_flag, 0) = 0
                    AND p.deleted_at IS NULL
                    AND COALESCE(p.status, 0) <> 3
                    AND (COALESCE(p_view_free, 0) = 1 OR COALESCE(pm.is_free, 0) = 0)
              )
          )
SQL,
            ],
        ];
    }

    private function serviceRevenueDetailPatches(): array
    {
        return [
            [
                <<<'SQL'
          AND (
              sb.PaymentId IS NULL
              OR EXISTS (
                  SELECT 1
                  FROM payments AS p
                  LEFT JOIN payment_methods AS pm
                      ON (pm.code = p.payment_method_id OR CAST(pm.id AS CHAR) = p.payment_method_id)
                  WHERE p.payment_id = sb.PaymentId
                    AND COALESCE(p.edit_flag, 0) = 0
                    AND p.deleted_at IS NULL
                    AND COALESCE(p.status, 0) <> 3
                    AND (COALESCE(p_view_free, 0) = 1 OR COALESCE(pm.is_free, 0) = 0)
              )
          )
SQL,
                <<<'SQL'
          AND (
              NULLIF(TRIM(CAST(sb.PaymentId AS CHAR)), '') IS NULL
              OR EXISTS (
                  SELECT 1
                  FROM payments AS p
                  LEFT JOIN payment_methods AS pm
                      ON (pm.code = p.payment_method_id OR CAST(pm.id AS CHAR) = p.payment_method_id)
                  WHERE (p.payment_id = sb.PaymentId OR (p.legacy_id IS NOT NULL AND p.legacy_id = sb.PaymentId))
                    AND COALESCE(p.edit_flag, 0) = 0
                    AND p.deleted_at IS NULL
                    AND COALESCE(p.status, 0) <> 3
                    AND (COALESCE(p_view_free, 0) = 1 OR COALESCE(pm.is_free, 0) = 0)
              )
          )
SQL,
            ],
            [
                <<<'SQL'
    payment_modes AS (
        SELECT
            p.payment_id,
            GROUP_CONCAT(DISTINCT p.payment_method_id ORDER BY p.payment_method_id SEPARATOR ', ') AS payment_mode
        FROM payments AS p
        WHERE p.payment_id IN (SELECT DISTINCT g.payment_id FROM grouped AS g WHERE g.payment_id IS NOT NULL)
          AND COALESCE(p.edit_flag, 0) = 0
          AND p.deleted_at IS NULL
        GROUP BY p.payment_id
    )
SQL,
                <<<'SQL'
    payment_modes AS (
        SELECT
            g_key.payment_key AS payment_id,
            GROUP_CONCAT(DISTINCT p.payment_method_id ORDER BY p.payment_method_id SEPARATOR ', ') AS payment_mode
        FROM (
            SELECT DISTINCT g.payment_id AS payment_key
            FROM grouped AS g
            WHERE g.payment_id IS NOT NULL
        ) AS g_key
        INNER JOIN payments AS p
            ON (p.payment_id = g_key.payment_key OR (p.legacy_id IS NOT NULL AND p.legacy_id = g_key.payment_key))
        WHERE COALESCE(p.edit_flag, 0) = 0
          AND p.deleted_at IS NULL
          AND COALESCE(p.status, 0) <> 3
        GROUP BY g_key.payment_key
    )
SQL,
            ],
        ];
    }

    private function cancelledInvoicesPaymentsPatches(): array
    {
        return [
            [
                <<<'SQL'
            CASE
                WHEN pt.room_number IS NULL AND duong.RegisterID2 IS NOT NULL THEN CONCAT(v_prefix, duong.RegisterID2)
                WHEN pt.room_number IS NOT NULL AND duong.RegisterID2 IS NULL THEN pt.room_number
                WHEN pt.room_number IS NULL AND duong.RegisterID2 IS NULL THEN ''
                ELSE CONCAT(v_prefix, duong.RegisterID2, '/', pt.room_number)
            END AS Room1,
SQL,
                <<<'SQL'
            CASE
                WHEN pt.room_number IS NULL AND COALESCE(NULLIF(duong.RegisterID2, 0), NULLIF(duong.RegisterId1, 0), pt.booking_id) IS NOT NULL
                    THEN CONCAT(v_prefix, COALESCE(NULLIF(duong.RegisterID2, 0), NULLIF(duong.RegisterId1, 0), pt.booking_id))
                WHEN pt.room_number IS NOT NULL AND COALESCE(NULLIF(duong.RegisterID2, 0), NULLIF(duong.RegisterId1, 0), pt.booking_id) IS NULL
                    THEN pt.room_number
                WHEN pt.room_number IS NULL AND COALESCE(NULLIF(duong.RegisterID2, 0), NULLIF(duong.RegisterId1, 0), pt.booking_id) IS NULL
                    THEN ''
                ELSE CONCAT(v_prefix, COALESCE(NULLIF(duong.RegisterID2, 0), NULLIF(duong.RegisterId1, 0), pt.booking_id), '/', pt.room_number)
            END AS Room1,
SQL,
            ],
            [
                '        LEFT JOIN booking_rooms AS pt ON pt.id = duong.RentalRoomId2',
                '        LEFT JOIN booking_rooms AS pt ON pt.id = COALESCE(NULLIF(TRIM(duong.RentalRoomId2), \'\'), CASE WHEN NULLIF(duong.RegisterID2, 0) IS NULL THEN NULLIF(TRIM(duong.RentalRoomId1), \'\') END)',
            ],
            [
                <<<'SQL'
            CASE
                WHEN pt.room_number IS NULL AND duong.booking_id IS NOT NULL THEN CONCAT(v_prefix, duong.booking_id)
                WHEN pt.room_number IS NOT NULL AND duong.booking_id IS NULL THEN pt.room_number
                WHEN pt.room_number IS NULL AND duong.booking_id IS NULL THEN ''
                ELSE CONCAT(v_prefix, duong.booking_id, '/', pt.room_number)
            END AS Room1,
SQL,
                <<<'SQL'
            CASE
                WHEN pt.room_number IS NULL AND COALESCE(NULLIF(duong.booking_id, 0), NULLIF(pt.booking_id, 0)) IS NOT NULL
                    THEN CONCAT(v_prefix, COALESCE(NULLIF(duong.booking_id, 0), NULLIF(pt.booking_id, 0)))
                WHEN pt.room_number IS NOT NULL AND COALESCE(NULLIF(duong.booking_id, 0), NULLIF(pt.booking_id, 0)) IS NULL
                    THEN pt.room_number
                WHEN pt.room_number IS NULL AND COALESCE(NULLIF(duong.booking_id, 0), NULLIF(pt.booking_id, 0)) IS NULL
                    THEN ''
                ELSE CONCAT(v_prefix, COALESCE(NULLIF(duong.booking_id, 0), NULLIF(pt.booking_id, 0)), '/', pt.room_number)
            END AS Room1,
SQL,
            ],
        ];
    }

    private function dailyFrontdeskPatches(): array
    {
        return [
            [
                "    DECLARE v_house_use TINYINT DEFAULT 0;\n\n    SET v_house_use = COALESCE((SELECT UPPER(TRIM(division)) = 'NAVY' FROM hotel_settings ORDER BY id LIMIT 1), 0);",
                <<<'SQL'
    DECLARE v_house_use TINYINT DEFAULT 0;
    DECLARE v_system_date DATE DEFAULT CURRENT_DATE();

    SET v_house_use = COALESCE((SELECT UPPER(TRIM(division)) = 'NAVY' FROM hotel_settings ORDER BY id LIMIT 1), 0);
    SELECT COALESCE(
        MAX(CASE
            WHEN LOWER(name) IN ('systemdate', 'system_date') AND TRIM(COALESCE(value, '')) REGEXP '^[0-9]{4}-[0-9]{2}-[0-9]{2}'
                THEN STR_TO_DATE(LEFT(TRIM(value), 10), '%Y-%m-%d')
            ELSE NULL
        END),
        (SELECT DATE(sdr.system_date) FROM system_date_rolls AS sdr ORDER BY sdr.id DESC LIMIT 1),
        CURRENT_DATE()
    ) INTO v_system_date
    FROM hotel_configs;
SQL,
            ],
            [
                '    LEFT JOIN registration_statuses AS rs ON rs.id = b.registration_status_id',
                '    LEFT JOIN registration_statuses AS rs ON (rs.id = b.registration_status_id OR rs.booking_status_id = b.registration_status_id)',
            ],
            [
                <<<'SQL'
    DROP TEMPORARY TABLE IF EXISTS tmp_frontdesk_occupancy;
    CREATE TEMPORARY TABLE tmp_frontdesk_occupancy (
        stay_date DATE NOT NULL,
        segment_order INT NOT NULL,
        room_count INT NOT NULL,
        PRIMARY KEY (stay_date, segment_order)
    );

    INSERT INTO tmp_frontdesk_occupancy (stay_date, segment_order, room_count)
    SELECT
        rnb.date,
        fr.segment_order,
        COUNT(DISTINCT fr.room_id)
    FROM room_night_bills AS rnb
    INNER JOIN service_bills AS sb ON sb.Ma = rnb.bill_id AND sb.ServiceId = 'RM' AND sb.Edit = 0
    INNER JOIN tmp_frontdesk_rooms AS fr ON fr.room_id = COALESCE(NULLIF(TRIM(sb.RentalRoomId2), ''), NULLIF(TRIM(sb.RentalRoomId1), ''))
    WHERE rnb.is_room_night = 1
      AND rnb.date BETWEEN DATE_SUB(v_from, INTERVAL 1 DAY) AND v_to
      AND rnb.date >= fr.arrival_date
      AND rnb.date < fr.checkout_date
      AND NOT EXISTS (
          SELECT 1
          FROM late_checkins AS lc
          WHERE lc.booking_room_id = fr.room_id
            AND DATE(lc.actual_arrival_date) = rnb.date
            AND COALESCE(lc.status, 0) <> 3
      )
    GROUP BY rnb.date, fr.segment_order;
SQL,
                <<<'SQL'
    DROP TEMPORARY TABLE IF EXISTS tmp_frontdesk_occ_dates;
    CREATE TEMPORARY TABLE tmp_frontdesk_occ_dates (
        dt DATE NOT NULL PRIMARY KEY
    );
    SET v_cur_date = GREATEST(DATE_SUB(v_from, INTERVAL 1 DAY), v_system_date);
    WHILE v_cur_date <= v_to DO
        INSERT IGNORE INTO tmp_frontdesk_occ_dates (dt) VALUES (v_cur_date);
        SET v_cur_date = DATE_ADD(v_cur_date, INTERVAL 1 DAY);
    END WHILE;

    DROP TEMPORARY TABLE IF EXISTS tmp_frontdesk_occ_rooms;
    CREATE TEMPORARY TABLE tmp_frontdesk_occ_rooms (
        stay_date DATE NOT NULL,
        segment_order INT NOT NULL,
        room_id VARCHAR(50) NOT NULL,
        PRIMARY KEY (stay_date, segment_order, room_id)
    );

    INSERT IGNORE INTO tmp_frontdesk_occ_rooms (stay_date, segment_order, room_id)
    SELECT
        rnb.date,
        fr.segment_order,
        fr.room_id
    FROM room_night_bills AS rnb
    INNER JOIN service_bills AS sb ON sb.Ma = rnb.bill_id AND sb.ServiceId = 'RM' AND sb.Edit = 0
    INNER JOIN tmp_frontdesk_rooms AS fr ON fr.room_id = COALESCE(NULLIF(TRIM(sb.RentalRoomId2), ''), NULLIF(TRIM(sb.RentalRoomId1), ''))
    WHERE rnb.is_room_night = 1
      AND rnb.date BETWEEN DATE_SUB(v_from, INTERVAL 1 DAY) AND v_to
      AND rnb.date >= fr.arrival_date
      AND rnb.date < fr.checkout_date
      AND NOT EXISTS (
          SELECT 1
          FROM late_checkins AS lc
          WHERE lc.booking_room_id = fr.room_id
            AND COALESCE(DATE(lc.late_checkin_date), DATE(lc.actual_arrival_date)) = rnb.date
            AND COALESCE(lc.status, 0) <> 3
      );

    INSERT IGNORE INTO tmp_frontdesk_occ_rooms (stay_date, segment_order, room_id)
    SELECT
        d.dt,
        fr.segment_order,
        fr.room_id
    FROM tmp_frontdesk_occ_dates AS d
    INNER JOIN tmp_frontdesk_rooms AS fr
        ON fr.room_status IN (0, 1)
       AND d.dt >= fr.arrival_date
       AND d.dt < fr.checkout_date
    WHERE NOT EXISTS (
        SELECT 1
        FROM late_checkins AS lc
        WHERE lc.booking_room_id = fr.room_id
          AND COALESCE(DATE(lc.late_checkin_date), DATE(lc.actual_arrival_date)) = d.dt
          AND COALESCE(lc.status, 0) <> 3
    );

    DROP TEMPORARY TABLE IF EXISTS tmp_frontdesk_occupancy;
    CREATE TEMPORARY TABLE tmp_frontdesk_occupancy (
        stay_date DATE NOT NULL,
        segment_order INT NOT NULL,
        room_count INT NOT NULL,
        PRIMARY KEY (stay_date, segment_order)
    );

    INSERT INTO tmp_frontdesk_occupancy (stay_date, segment_order, room_count)
    SELECT stay_date, segment_order, COUNT(*)
    FROM tmp_frontdesk_occ_rooms
    GROUP BY stay_date, segment_order;
SQL,
            ],
            [
                '       AND g.status IN (0, 1, 2, 100)',
                '       AND COALESCE(g.status, fr.room_status) IN (0, 1, 2, 100)',
            ],
            [
                '       AND brc.status IN (0, 1, 2, 100)',
                '       AND COALESCE(brc.status, fr.room_status) IN (0, 1, 2, 100)',
            ],
            [
                <<<'SQL'
    DROP TEMPORARY TABLE IF EXISTS tmp_frontdesk_dates;
    DROP TEMPORARY TABLE IF EXISTS tmp_frontdesk_occupancy;
    DROP TEMPORARY TABLE IF EXISTS tmp_daily_frontdesk;
SQL,
                <<<'SQL'
    DROP TEMPORARY TABLE IF EXISTS tmp_frontdesk_dates;
    DROP TEMPORARY TABLE IF EXISTS tmp_frontdesk_occupancy;
    DROP TEMPORARY TABLE IF EXISTS tmp_frontdesk_occ_rooms;
    DROP TEMPORARY TABLE IF EXISTS tmp_frontdesk_occ_dates;
    DROP TEMPORARY TABLE IF EXISTS tmp_daily_frontdesk;
SQL,
            ],
        ];
    }

    private function managementRevenuePatches(): array
    {
        return [
            [
                <<<'SQL'
              WHERE (p.id = sb.PaymentId OR p.legacy_id = sb.PaymentId)
                AND COALESCE(p.edit_flag, 0) = 0
                AND p.deleted_at IS NULL
                AND COALESCE(pm.is_free, 0) = 1
SQL,
                <<<'SQL'
              WHERE (p.payment_id = sb.PaymentId OR (p.legacy_id IS NOT NULL AND p.legacy_id = sb.PaymentId))
                AND COALESCE(p.edit_flag, 0) = 0
                AND p.deleted_at IS NULL
                AND COALESCE(p.status, 0) <> 3
                AND COALESCE(pm.is_free, 0) = 1
SQL,
            ],
        ];
    }

    private function bookingLogPatches(): array
    {
        return [
            [
                '        MAX(r.breakfast) AS Breakfast',
                "        CASE WHEN MAX(r.breakfast) = 1 THEN 'BF' ELSE '' END AS Breakfast",
            ],
        ];
    }

    private function updateDepositsSalePaymentMethods(Connection $db, bool $rollback): void
    {
        $report = $db->table('report_definitions')->where('code', 'DEPOSITS_SALE')->first();
        if (! $report || ! $report->parameter_ui_schema) {
            return;
        }

        $params = json_decode($report->parameter_ui_schema, true);
        if (! is_array($params)) {
            return;
        }

        $clOption = ['label' => 'Complimentary', 'value' => 'CL'];
        $changed = false;
        foreach ($params as $index => $param) {
            if (($param['name'] ?? null) !== 'p_payment_method' || ! is_array($param['options'] ?? null)) {
                continue;
            }

            $values = array_column($param['options'], 'value');
            if ($rollback) {
                if (in_array('CL', $values, true)) {
                    $params[$index]['options'] = array_values(array_filter(
                        $param['options'],
                        static fn (array $opt): bool => ($opt['value'] ?? null) !== 'CL'
                    ));
                    $changed = true;
                }
            } elseif (! in_array('CL', $values, true)) {
                $params[$index]['options'][] = $clOption;
                $changed = true;
            }
        }

        if ($changed) {
            $db->table('report_definitions')->where('id', $report->id)->update([
                'parameter_ui_schema' => json_encode($params, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'updated_at' => now(),
            ]);
        }
    }

    private function updateTotalRevenueSumLabelCell(Connection $db, bool $rollback): void
    {
        $template = $this->exclusiveTemplate($db, 'TOTAL_REVENUE');
        if (! $template) {
            return;
        }

        $old = '<td class="center" data-pms-value-type="number" data-pms-xl-mig="015500">{{revenue.sum.Label}}</td>';
        $new = '<td class="center" data-pms-value-type="string" data-pms-xl-mig="015500">{{revenue.sum.Label}}</td>';
        $html = (string) $template->content_html;
        $updated = $rollback ? str_replace($new, $old, $html) : str_replace($old, $new, $html);

        if ($updated !== $html) {
            $db->table('templates')->where('id', $template->id)->update([
                'content_html' => $updated,
                'updated_at' => now(),
            ]);
        }
    }

    private function updateBookingLogBreakfastCell(Connection $db, bool $rollback): void
    {
        $template = $this->exclusiveTemplate($db, 'BOOKING_LOG_BY_TIME');
        if (! $template) {
            return;
        }

        $old = '<td class="num" data-pms-value-type="number">{{row.Breakfast|number}}</td>';
        $new = '<td class="center" data-pms-value-type="string">{{row.Breakfast}}</td>';
        $html = (string) $template->content_html;
        $updatedHtml = $rollback ? str_replace($new, $old, $html) : str_replace($old, $new, $html);

        $json = $template->content_json;
        if ($json !== null) {
            $blocks = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
            foreach ($blocks['detail'][0]['columns'] ?? [] as $colIndex => $col) {
                if (($col['value'] ?? null) !== 'row.Breakfast') {
                    continue;
                }
                if ($rollback) {
                    $blocks['detail'][0]['columns'][$colIndex]['align'] = 'right';
                    $blocks['detail'][0]['columns'][$colIndex]['format'] = 'number';
                } else {
                    $blocks['detail'][0]['columns'][$colIndex]['align'] = 'center';
                    unset($blocks['detail'][0]['columns'][$colIndex]['format']);
                }
            }
            $json = json_encode($blocks, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        }

        if ($updatedHtml !== $html || $json !== $template->content_json) {
            $db->table('templates')->where('id', $template->id)->update([
                'content_html' => $updatedHtml,
                'content_json' => $json,
                'updated_at' => now(),
            ]);
        }
    }

    private function exclusiveTemplate(Connection $db, string $code): ?object
    {
        $report = $db->table('report_definitions')->where('code', $code)->first();
        if (! $report) {
            return null;
        }

        $templateIds = $db->table('report_definition_template')
            ->where('report_definition_id', $report->id)
            ->pluck('template_id')
            ->all();

        foreach ($templateIds as $templateId) {
            $shared = $db->table('report_definition_template')
                ->where('template_id', $templateId)
                ->where('report_definition_id', '<>', $report->id)
                ->exists();
            if (! $shared) {
                return $db->table('templates')->where('id', $templateId)->first();
            }
        }

        return null;
    }
};
