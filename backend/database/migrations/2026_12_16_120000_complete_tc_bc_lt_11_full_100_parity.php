<?php

use Illuminate\Database\Connection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const TC_BC_LT_11_CODES = [
        'DEPOSITS_SALE',
        'SALES_INVOICES',
        'TOTAL_REVENUE',
        'CANCELLED_INVOICES_PAYMENTS',
        'DAILY_FRONTDESK',
        'MANAGEMENT_REVENUE_STATISTICS',
        'NATIONALITY_STATISTICS',
        'ACCOMMODATION_REGISTER_DK14',
        'ACCOMMODATION_REPORT_DK13',
        'BOOKING_LOG_BY_TIME',
        'STARLET_ROOM_FORECAST',
        'SERVICE_REVENUE_DETAIL',
    ];

    private const DS_CSS_MARKER_START = '/* pms:tc_bc_lt_11_ds_12px_start */';
    private const DS_CSS_MARKER_END = '/* pms:tc_bc_lt_11_ds_12px_end */';

    public function up(): void
    {
        $db = DB::connection($this->getConnection());

        if (in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->patchProcedures($db, false);
        }

        $this->syncTemplates($db, false);
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());

        $this->syncTemplates($db, true);

        if (in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->patchProcedures($db, true);
        }
    }

    private function patchProcedures(Connection $db, bool $rollback): void
    {
        $map = [
            'rpt_cancelled_invoices_payments_with_date' => $this->cancelledInvoicesPaymentsPatches(),
            'rpt_management_revenue_statistics' => $this->managementRevenuePatches(),
            'rpt_accommodation_register_dk14' => $this->dk14Patches(),
            'rpt_booking_log_by_time' => $this->bookingLogPatches(),
            'rpt_starlet_room_forecast' => $this->starletPatches(),
        ];

        foreach ($map as $procedure => $patches) {
            $this->patchProcedure($db, $procedure, $patches, $rollback);
        }
    }

    /**
     * @param array<int, array{0: string, 1: string}> $patches
     */
    private function patchProcedure(Connection $db, string $procedure, array $patches, bool $rollback): void
    {
        $exists = $db->selectOne(
            'SELECT COUNT(*) AS cnt FROM information_schema.routines WHERE routine_schema = DATABASE() AND routine_type = ? AND routine_name = ?',
            ['PROCEDURE', $procedure]
        );
        if ((int) ($exists->cnt ?? 0) === 0) {
            return;
        }

        $row = $db->selectOne("SHOW CREATE PROCEDURE `{$procedure}`");
        $sql = (string) ($row->{'Create Procedure'} ?? '');
        if ($sql === '') {
            return;
        }

        $sql = preg_replace('/^CREATE\s+DEFINER=`[^`]+`@`[^`]+`\s+PROCEDURE\s+/i', 'CREATE PROCEDURE ', $sql) ?? $sql;
        $updated = $sql;
        $orderedPatches = $rollback ? array_reverse($patches) : $patches;

        foreach ($orderedPatches as [$from, $to]) {
            $search = $rollback ? $to : $from;
            $replace = $rollback ? $from : $to;
            if (str_contains($updated, $search)) {
                $updated = str_replace($search, $replace, $updated);
            }
        }

        if ($updated !== $sql) {
            $db->unprepared("DROP PROCEDURE IF EXISTS `{$procedure}`");
            $db->unprepared($updated);
        }
    }

    /**
     * @return array<int, array{0: string, 1: string}>
     */
    private function cancelledInvoicesPaymentsPatches(): array
    {
        return [
            [
                <<<'SQL'
        WHERE duong.Status = 3
          AND duong.Edit = 1
          AND duong.Amount < 0
          AND am.Amount > 0
          AND am.Status = 3 AND am.Edit = 1
SQL,
                <<<'SQL'
        WHERE duong.Status = 3
          AND duong.Edit = 1
          AND am.Status = 3 AND am.Edit = 1
          AND (
              (COALESCE(duong.Amount, 0) < 0 AND COALESCE(am.Amount, 0) > 0)
              OR (
                  COALESCE(duong.Amount, 0) = 0 AND COALESCE(am.Amount, 0) = 0
                  AND duong.Ma > am.Ma
                  AND (
                      (NULLIF(duong.Pack1, '') IS NULL AND am.Pack1 = CAST(duong.Ma AS CHAR))
                      OR (NULLIF(am.Pack1, '') IS NULL AND duong.Pack1 = CAST(am.Ma AS CHAR))
                      OR (duong.Pack1 = CAST(am.Ma AS CHAR) AND am.Pack1 = CAST(duong.Ma AS CHAR))
                      OR (NULLIF(duong.Pack1, '') IS NULL AND NULLIF(am.Pack1, '') IS NULL AND duong.AdjustmentBillId = am.Ma)
                  )
              )
          )
SQL,
            ],
            [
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
                <<<'SQL'
            CASE
                WHEN pt.room_number IS NULL AND COALESCE(NULLIF(duong.booking_id, 0), NULLIF(am.booking_id, 0), NULLIF(pt.booking_id, 0)) IS NOT NULL
                    THEN CONCAT(v_prefix, COALESCE(NULLIF(duong.booking_id, 0), NULLIF(am.booking_id, 0), NULLIF(pt.booking_id, 0)))
                WHEN pt.room_number IS NOT NULL AND COALESCE(NULLIF(duong.booking_id, 0), NULLIF(am.booking_id, 0), NULLIF(pt.booking_id, 0)) IS NULL
                    THEN pt.room_number
                WHEN pt.room_number IS NULL AND COALESCE(NULLIF(duong.booking_id, 0), NULLIF(am.booking_id, 0), NULLIF(pt.booking_id, 0)) IS NULL
                    THEN ''
                ELSE CONCAT(v_prefix, COALESCE(NULLIF(duong.booking_id, 0), NULLIF(am.booking_id, 0), NULLIF(pt.booking_id, 0)), '/', pt.room_number)
            END AS Room1,
SQL,
            ],
            [
                <<<'SQL'
        FROM payments AS duong
        INNER JOIN payments AS am
            ON (duong.reversal_ref = am.id
                OR (duong.reversal_ref IS NULL AND am.reversal_ref = duong.id)
                OR (duong.reversal_ref = am.legacy_id AND NOT EXISTS (
                    SELECT 1 FROM payments native_payment
                    WHERE native_payment.id = duong.reversal_ref
                      AND native_payment.status = 3 AND native_payment.edit_flag = 1
                      AND native_payment.amount > 0
                )))
        LEFT JOIN payment_methods AS pm ON (pm.code = duong.payment_method_id OR CAST(pm.id AS CHAR) = duong.payment_method_id)
        LEFT JOIN departments AS dep ON dep.code = am.department_id
        LEFT JOIN booking_rooms AS pt ON pt.id = duong.booking_room_id
        WHERE duong.status = 3
          AND duong.edit_flag = 1
          AND duong.amount < 0
          AND am.amount > 0
          AND am.status = 3 AND am.edit_flag = 1
          AND CAST(COALESCE(duong.date, duong.created_at) AS DATE) BETWEEN v_from AND v_to
SQL,
                <<<'SQL'
        FROM payments AS duong
        INNER JOIN payments AS am
            ON (duong.reversal_ref = am.id
                OR (duong.reversal_ref IS NOT NULL AND am.legacy_id IS NOT NULL AND duong.reversal_ref = am.legacy_id AND NOT EXISTS (
                    SELECT 1 FROM payments native_payment
                    WHERE native_payment.id = duong.reversal_ref
                      AND native_payment.status = 3 AND native_payment.edit_flag = 1
                )))
        LEFT JOIN payment_methods AS pm ON (pm.code = duong.payment_method_id OR CAST(pm.id AS CHAR) = duong.payment_method_id)
        LEFT JOIN departments AS dep ON dep.code = am.department_id
        LEFT JOIN booking_rooms AS pt ON pt.id = COALESCE(duong.booking_room_id, am.booking_room_id)
        WHERE duong.status = 3
          AND duong.edit_flag = 1
          AND am.status = 3 AND am.edit_flag = 1
          AND (
              CAST(COALESCE(am.created_at, am.date) AS DATE) BETWEEN v_from AND v_to
              OR (am.reversal_ref IS NULL AND duong.amount < 0 AND am.amount > 0 AND CAST(COALESCE(duong.date, duong.created_at) AS DATE) BETWEEN v_from AND v_to)
          )
SQL,
            ],
        ];
    }

    /**
     * @return array<int, array{0: string, 1: string}>
     */
    private function managementRevenuePatches(): array
    {
        return [
            [
                <<<'SQL'
    DROP TEMPORARY TABLE IF EXISTS tmp_ms_future;
    DROP TEMPORARY TABLE IF EXISTS tmp_ms_dates;
SQL,
                <<<'SQL'
    DROP TEMPORARY TABLE IF EXISTS tmp_ms_future;
    DROP TEMPORARY TABLE IF EXISTS tmp_ms_f_dates;
    DROP TEMPORARY TABLE IF EXISTS tmp_ms_dates;
SQL,
            ],
            [
                <<<'SQL'
    CREATE TEMPORARY TABLE tmp_ms_rev_raw (
        bill_date DATE NOT NULL,
        item_code VARCHAR(20) NOT NULL,
        amt DECIMAL(18, 2) NOT NULL DEFAULT 0.00,
        sc_amt DECIMAL(18, 2) NOT NULL DEFAULT 0.00,
        st_amt DECIMAL(18, 2) NOT NULL DEFAULT 0.00,
        vat_amt DECIMAL(18, 2) NOT NULL DEFAULT 0.00,
        is_paid TINYINT NOT NULL DEFAULT 0
    );

    INSERT INTO tmp_ms_rev_raw (bill_date, item_code, amt, sc_amt, st_amt, vat_amt, is_paid)
    SELECT
        DATE(sb.Date) AS bill_date,
        CASE
            WHEN sbd.ServiceId IN ('RM', 'CN')
             AND NOT (
                 sbd.ServiceId = 'RM'
                 AND COALESCE(br.is_day_use, 0) = 1
                 AND (br.actual_arrival_date IS NULL OR DATE(br.actual_arrival_date) = DATE(br.arrival_date))
             ) THEN 'FO-01'
            WHEN sbd.ServiceId = 'RM'
             AND COALESCE(br.is_day_use, 0) = 1
             AND (br.actual_arrival_date IS NULL OR DATE(br.actual_arrival_date) = DATE(br.arrival_date)) THEN 'FO-02'
            WHEN sbd.ServiceId = 'EB' THEN 'FO-03'
            WHEN sbd.ServiceId IN ('ER', 'EP', 'TE') THEN 'FO-04'
            WHEN sbd.ServiceId = 'SB' THEN 'FO-05'
            WHEN sbd.ServiceId = 'EI' THEN 'FO-06'
            WHEN sbd.ServiceId = 'LO' THEN 'FO-07'
            WHEN sbd.ServiceId = 'UP' THEN 'FO-08'
            WHEN sbd.ServiceId IN ('TO', 'XM', 'CM', 'XR', 'TK', 'PU', 'DO', 'XT', 'XK') THEN 'FO-09'
            WHEN sbd.ServiceId = 'RD' THEN 'FO-10'
            WHEN sbd.ServiceId = 'VA' THEN 'FO-12'
            WHEN sbd.ServiceId = 'NB' THEN 'FO-13'
            WHEN sbd.ServiceId IN ('V1', 'V2', 'V3') THEN 'FO-14'
            WHEN sbd.ServiceId = 'MB' THEN 'HK-01'
            WHEN sbd.ServiceId = 'LA' THEN 'HK-02'
            WHEN sbd.ServiceId IN ('BR', 'BK') THEN 'HK-03'
            WHEN sbd.ServiceId = 'BF' AND sb.ServiceId = 'RM' THEN 'FB-01'
            WHEN sbd.ServiceId IN ('AL', 'BD', 'BF', 'BU', 'BE') AND COALESCE(sb.ServiceId, '') <> 'RM' AND COALESCE(sb.Outlet, '') = 'RC' THEN 'FB-02'
            WHEN sbd.ServiceId = 'RF' AND fb.code IS NOT NULL THEN 'FB-03'
            WHEN sbd.ServiceId IN ('RB', 'CB', 'PC') AND fb.code IS NOT NULL THEN 'FB-04'
            WHEN sbd.ServiceId = 'SM' THEN 'FB-05'
            WHEN sbd.DepartmentId = 'FB' AND fb.code IS NOT NULL AND sbd.ServiceId NOT IN ('RF', 'RB', 'BF', 'MR', 'BT', 'CB', 'PC', 'WD', 'BQ', 'SM') THEN 'FB-06'
            WHEN sbd.ServiceId IN ('FU', 'HA', 'TG') THEN 'MC-01'
            WHEN sbd.ServiceId IN ('MC', 'BH', 'IS', 'TT') THEN 'MC-02'
            WHEN sbd.ServiceId NOT IN ('RM','EB','ER','UP','EP','XM','PU','TO','EI','LO','CN','PH','MB','LA','BR','BK','SP','FB','RB','CB','PC','BU','AL','BD','BF','MC','BH','IS','TT','FU','HA','TG','SM','CM','SB','TE','BE','DO','TK','XT','RF','NB','RD','V1','V2','V3','VA','XK')
                THEN 'FO-11'
            ELSE 'OTHER'
        END AS item_code,
        CASE WHEN v_not_tax = 1 THEN COALESCE(sbd.OriginalRate, 0) ELSE COALESCE(sbd.Amount, 0) END AS amt,
        COALESCE(sbd.ServiceChargeAmount, 0) AS sc_amt,
        COALESCE(sbd.SpecialTaxAmount, 0) AS st_amt,
        COALESCE(sbd.TaxAmount, 0) AS vat_amt,
        CASE WHEN sb.PaymentId IS NOT NULL AND TRIM(CAST(sb.PaymentId AS CHAR)) <> '' THEN 1 ELSE 0 END AS is_paid
SQL,
                <<<'SQL'
    CREATE TEMPORARY TABLE tmp_ms_rev_raw (
        bill_date DATE NOT NULL,
        item_code VARCHAR(20) NOT NULL,
        is_fo_misc TINYINT NOT NULL DEFAULT 0,
        amt DECIMAL(18, 6) NOT NULL DEFAULT 0.000000,
        sc_amt DECIMAL(18, 6) NOT NULL DEFAULT 0.000000,
        st_amt DECIMAL(18, 6) NOT NULL DEFAULT 0.000000,
        vat_amt DECIMAL(18, 6) NOT NULL DEFAULT 0.000000,
        is_paid TINYINT NOT NULL DEFAULT 0
    );

    INSERT INTO tmp_ms_rev_raw (bill_date, item_code, is_fo_misc, amt, sc_amt, st_amt, vat_amt, is_paid)
    SELECT
        DATE(sb.Date) AS bill_date,
        CASE
            WHEN sbd.ServiceId IN ('RM', 'CN')
             AND NOT (
                 sbd.ServiceId = 'RM'
                 AND COALESCE(br.is_day_use, 0) = 1
                 AND (br.actual_arrival_date IS NULL OR DATE(br.actual_arrival_date) = DATE(br.arrival_date))
             ) THEN 'FO-01'
            WHEN sbd.ServiceId = 'RM'
             AND COALESCE(br.is_day_use, 0) = 1
             AND (br.actual_arrival_date IS NULL OR DATE(br.actual_arrival_date) = DATE(br.arrival_date)) THEN 'FO-02'
            WHEN sbd.ServiceId = 'EB' THEN 'FO-03'
            WHEN sbd.ServiceId IN ('ER', 'EP', 'TE') THEN 'FO-04'
            WHEN sbd.ServiceId = 'SB' THEN 'FO-05'
            WHEN sbd.ServiceId = 'EI' THEN 'FO-06'
            WHEN sbd.ServiceId = 'LO' THEN 'FO-07'
            WHEN sbd.ServiceId = 'UP' THEN 'FO-08'
            WHEN sbd.ServiceId IN ('TO', 'XM', 'CM', 'XR', 'TK', 'PU', 'DO', 'XT', 'XK') THEN 'FO-09'
            WHEN sbd.ServiceId = 'RD' THEN 'FO-10'
            WHEN sbd.ServiceId = 'VA' THEN 'FO-12'
            WHEN sbd.ServiceId = 'NB' THEN 'FO-13'
            WHEN sbd.ServiceId IN ('V1', 'V2', 'V3') THEN 'FO-14'
            WHEN sbd.ServiceId = 'MB' THEN 'HK-01'
            WHEN sbd.ServiceId = 'LA' THEN 'HK-02'
            WHEN sbd.ServiceId IN ('BR', 'BK') THEN 'HK-03'
            WHEN sbd.ServiceId = 'BF' AND sb.ServiceId = 'RM' THEN 'FB-01'
            WHEN sbd.ServiceId IN ('AL', 'BD', 'BF', 'BU', 'BE') AND COALESCE(sb.ServiceId, '') <> 'RM' AND COALESCE(sb.Outlet, '') = 'RC' THEN 'FB-02'
            WHEN sbd.ServiceId = 'RF' AND fb.code IS NOT NULL THEN 'FB-03'
            WHEN sbd.ServiceId IN ('RB', 'CB', 'PC') AND fb.code IS NOT NULL THEN 'FB-04'
            WHEN sbd.ServiceId = 'SM' THEN 'FB-05'
            WHEN sbd.DepartmentId = 'FB' AND fb.code IS NOT NULL AND sbd.ServiceId NOT IN ('RF', 'RB', 'BF', 'MR', 'BT', 'CB', 'PC', 'WD', 'BQ', 'SM') THEN 'FB-06'
            WHEN sbd.ServiceId IN ('FU', 'HA', 'TG') THEN 'MC-01'
            WHEN sbd.ServiceId IN ('MC', 'BH', 'IS', 'TT') THEN 'MC-02'
            WHEN sbd.ServiceId NOT IN ('RM','EB','ER','UP','EP','XM','PU','TO','EI','LO','CN','PH','MB','LA','BR','BK','SP','FB','RB','CB','PC','BU','AL','BD','BF','MC','BH','IS','TT','FU','HA','TG','SM','CM','SB','TE','BE','DO','TK','XT','RF','NB','RD','V1','V2','V3','VA','XK')
                THEN 'FO-11'
            ELSE 'OTHER'
        END AS item_code,
        CASE
            WHEN sbd.ServiceId NOT IN ('RM','EB','ER','UP','EP','XM','PU','TO','EI','LO','CN','PH','MB','LA','BR','BK','SP','FB','RB','CB','PC','BU','AL','BD','BF','MC','BH','IS','TT','FU','HA','TG','SM','CM','SB','TE','BE','DO','TK','XT','RF','NB','RD','V1','V2','V3','VA','XK')
                THEN 1
            ELSE 0
        END AS is_fo_misc,
        CASE WHEN v_not_tax = 1 THEN COALESCE(sbd.OriginalRate, 0) ELSE COALESCE(sbd.Amount, 0) END AS amt,
        COALESCE(sbd.ServiceChargeAmount, 0) AS sc_amt,
        COALESCE(sbd.SpecialTaxAmount, 0) AS st_amt,
        COALESCE(sbd.TaxAmount, 0) AS vat_amt,
        CASE WHEN sb.PaymentId IS NOT NULL AND TRIM(CAST(sb.PaymentId AS CHAR)) <> '' THEN 1 ELSE 0 END AS is_paid
SQL,
            ],
            [
                <<<'SQL'
        SUM(COALESCE(sb.Amount, 0)) AS rm_amt,
        COALESCE(MAX(rnb.adult), MAX(br.adults), 0) + COALESCE(MAX(rnb.child), MAX(br.children_qty), 0) AS guests
SQL,
                <<<'SQL'
        SUM(COALESCE(sb.Amount, 0)) AS rm_amt,
        COALESCE(MAX(rnb.adult), MAX(br.adults), 0) AS guests
SQL,
            ],
            [
                <<<'SQL'
    CREATE TEMPORARY TABLE tmp_ms_future (
        arr DATE NOT NULL,
        dep DATE NOT NULL,
        is_day_use TINYINT NOT NULL,
        is_hu TINYINT NOT NULL,
        is_comp TINYINT NOT NULL,
        rate DECIMAL(18, 2) NOT NULL,
        guests INT NOT NULL
    );
    INSERT INTO tmp_ms_future
    SELECT
        DATE(br.arrival_date) AS arr,
        DATE(COALESCE(br.CheckoutDate, br.departure_date)) AS dep,
        COALESCE(br.is_day_use, 0) AS is_day_use,
        CASE WHEN UPPER(COALESCE(br.rate_code, '')) = 'HU' THEN 1 ELSE 0 END AS is_hu,
        CASE WHEN UPPER(COALESCE(br.rate_code, '')) = 'FOC' OR (UPPER(COALESCE(br.rate_code, '')) <> 'HU' AND COALESCE(br.rate, 0) = 0) THEN 1 ELSE 0 END AS is_comp,
        COALESCE(br.rate, 0) AS rate,
        COALESCE(br.adults, 0) + COALESCE(br.children_qty, 0) AS guests
    FROM booking_rooms br
    INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL AND b.status NOT IN (3, 4)
    LEFT JOIN registration_statuses rs ON (rs.booking_status_id = b.registration_status_id OR rs.id = b.registration_status_id)
    LEFT JOIN rooms r ON r.room_number = br.room_number
    WHERE br.deleted_at IS NULL
      AND br.status IN (0, 1, 2)
      AND v_to >= v_system_date
      AND DATE(COALESCE(br.CheckoutDate, br.departure_date)) >= v_system_date
      AND DATE(br.arrival_date) <= v_to
      AND COALESCE(rs.is_availability, 1) = 1
      AND COALESCE(r.is_internal, 0) = 0
      AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%');
SQL,
                <<<'SQL'
    CREATE TEMPORARY TABLE tmp_ms_f_dates (
        dt DATE NOT NULL PRIMARY KEY
    );
    IF v_to >= v_system_date THEN
        SET v_cur = v_system_date;
        SET v_daily_end = LEAST(v_to, DATE_ADD(v_system_date, INTERVAL 366 DAY));
        WHILE v_cur <= v_daily_end DO
            INSERT INTO tmp_ms_f_dates (dt) VALUES (v_cur);
            SET v_cur = DATE_ADD(v_cur, INTERVAL 1 DAY);
        END WHILE;
    END IF;

    CREATE TEMPORARY TABLE tmp_ms_future (
        dt DATE NOT NULL,
        rental_room_id VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
        is_hu TINYINT NOT NULL,
        is_comp TINYINT NOT NULL,
        rate DECIMAL(18, 2) NOT NULL,
        guests INT NOT NULL,
        PRIMARY KEY (dt, rental_room_id)
    );
    INSERT INTO tmp_ms_future
    SELECT
        d.dt,
        br.id AS rental_room_id,
        CASE WHEN UPPER(COALESCE(br.rate_code, '')) = 'HU' THEN 1 ELSE 0 END AS is_hu,
        CASE
            WHEN UPPER(COALESCE(br.rate_code, '')) = 'FOC'
              OR (UPPER(COALESCE(br.rate_code, '')) <> 'HU' AND COALESCE(brs_d.day_amt, br.rate, 0) = 0)
            THEN 1 ELSE 0
        END AS is_comp,
        COALESCE(brs_d.day_amt, br.rate, 0) AS rate,
        COALESCE(br.adults, 0) AS guests
    FROM tmp_ms_f_dates d
    INNER JOIN booking_rooms br ON br.deleted_at IS NULL
      AND br.status IN (0, 1, 2)
      AND (
          (d.dt >= DATE(br.arrival_date) AND d.dt < DATE(COALESCE(br.CheckoutDate, br.departure_date)))
          OR (DATE(br.arrival_date) = DATE(COALESCE(br.CheckoutDate, br.departure_date)) AND d.dt = DATE(br.arrival_date) AND COALESCE(br.is_day_use, 0) = 1)
      )
    INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL AND b.status NOT IN (3, 4)
    LEFT JOIN registration_statuses rs ON (rs.booking_status_id = b.registration_status_id OR rs.id = b.registration_status_id)
    LEFT JOIN rooms r ON r.room_number = br.room_number
    LEFT JOIN (
        SELECT
            brs.booking_room_id,
            DATE(brs.service_date) AS svc_dt,
            SUM(COALESCE(brs.total_amount, 0)) AS day_amt
        FROM booking_room_services brs
        WHERE brs.service_code = 'RM'
        GROUP BY brs.booking_room_id, DATE(brs.service_date)
    ) brs_d ON brs_d.booking_room_id = br.id AND brs_d.svc_dt = d.dt
    WHERE COALESCE(rs.is_availability, 1) = 1
      AND COALESCE(r.is_internal, 0) = 0
      AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%');
SQL,
            ],
            [
                <<<'SQL'
    LEFT JOIN tmp_ms_rev_raw r ON r.item_code = m.code
    GROUP BY m.ord, m.sec, m.code, m.name;

    INSERT INTO tmp_ms_out (RowOrder, SectionGroup, ItemCode, ItemName, SelectedAmount, MtdAmount, YtdAmount)
    SELECT
        g.ord,
        g.sec,
        g.code,
        g.name,
        COALESCE(a.sel_amt, 0),
        COALESCE(a.mtd_amt, 0),
        COALESCE(a.ytd_amt, 0)
    FROM (
        SELECT 15 AS ord, 'I. Doanh thu Tiền sảnh (FO)' AS sec, 'FO-SUM' AS code, 'Cộng Doanh thu Tiền sảnh (FO Revenue)' AS name, 'FO-' AS prefix
        UNION ALL SELECT 19, 'II. Doanh thu Buồng phòng (HK)', 'HK-SUM', 'Cộng Doanh thu Buồng phòng (HK Revenue)', 'HK-'
        UNION ALL SELECT 26, 'III. Doanh thu Ẩm thực (F&B)', 'FB-SUM', 'Cộng Doanh thu Ẩm thực (F&B Revenue)', 'FB-'
        UNION ALL SELECT 29, 'IV. Doanh thu Hội nghị (MICE)', 'MC-SUM', 'Cộng Doanh thu Hội nghị (MICE Revenue)', 'MC-'
    ) g
    LEFT JOIN (
        SELECT
            CONCAT(LEFT(item_code, 2), '-') AS prefix,
            SUM(CASE WHEN bill_date BETWEEN v_from AND v_to THEN amt ELSE 0 END) AS sel_amt,
            SUM(CASE WHEN bill_date BETWEEN v_month_start AND v_to THEN amt ELSE 0 END) AS mtd_amt,
            SUM(CASE WHEN bill_date BETWEEN v_year_start AND v_to THEN amt ELSE 0 END) AS ytd_amt
        FROM tmp_ms_rev_raw
        WHERE LEFT(item_code, 3) IN ('FO-', 'HK-', 'FB-', 'MC-')
        GROUP BY CONCAT(LEFT(item_code, 2), '-')
    ) a ON a.prefix = g.prefix;
SQL,
                <<<'SQL'
    LEFT JOIN tmp_ms_rev_raw r ON r.item_code = m.code OR (m.code = 'FO-11' AND r.is_fo_misc = 1)
    GROUP BY m.ord, m.sec, m.code, m.name;

    INSERT INTO tmp_ms_out (RowOrder, SectionGroup, ItemCode, ItemName, SelectedAmount, MtdAmount, YtdAmount)
    SELECT
        g.ord,
        g.sec,
        g.code,
        g.name,
        COALESCE(SUM(CASE WHEN ((g.prefix = 'FO-' AND r.is_fo_misc = 1) OR LEFT(r.item_code, 3) = g.prefix) AND r.bill_date BETWEEN v_from AND v_to THEN r.amt ELSE 0 END), 0),
        COALESCE(SUM(CASE WHEN ((g.prefix = 'FO-' AND r.is_fo_misc = 1) OR LEFT(r.item_code, 3) = g.prefix) AND r.bill_date BETWEEN v_month_start AND v_to THEN r.amt ELSE 0 END), 0),
        COALESCE(SUM(CASE WHEN ((g.prefix = 'FO-' AND r.is_fo_misc = 1) OR LEFT(r.item_code, 3) = g.prefix) AND r.bill_date BETWEEN v_year_start AND v_to THEN r.amt ELSE 0 END), 0)
    FROM (
        SELECT 15 AS ord, 'I. Doanh thu Tiền sảnh (FO)' AS sec, 'FO-SUM' AS code, 'Cộng Doanh thu Tiền sảnh (FO Revenue)' AS name, 'FO-' AS prefix
        UNION ALL SELECT 19, 'II. Doanh thu Buồng phòng (HK)', 'HK-SUM', 'Cộng Doanh thu Buồng phòng (HK Revenue)', 'HK-'
        UNION ALL SELECT 26, 'III. Doanh thu Ẩm thực (F&B)', 'FB-SUM', 'Cộng Doanh thu Ẩm thực (F&B Revenue)', 'FB-'
        UNION ALL SELECT 29, 'IV. Doanh thu Hội nghị (MICE)', 'MC-SUM', 'Cộng Doanh thu Hội nghị (MICE Revenue)', 'MC-'
    ) g
    LEFT JOIN tmp_ms_rev_raw r ON LEFT(r.item_code, 3) = g.prefix OR (g.prefix = 'FO-' AND r.is_fo_misc = 1)
    GROUP BY g.ord, g.sec, g.code, g.name;
SQL,
            ],
            [
                <<<'SQL'
    UPDATE tmp_ms_kpi k
    LEFT JOIN (
        SELECT
            f.period_key,
            COALESCE(SUM(f.nights), 0) AS occ,
            COALESCE(SUM(f.is_hu * f.nights), 0) AS hu,
            COALESCE(SUM(f.is_comp * f.nights), 0) AS comp,
            COALESCE(SUM(f.rate * f.nights), 0) AS rm_rev,
            COALESCE(SUM(f.guests * f.nights), 0) AS guests
        FROM (
            SELECT
                p.period_key,
                CASE
                    WHEN f0.arr IS NULL THEN 0
                    WHEN f0.arr = f0.dep AND f0.is_day_use = 1 AND f0.arr BETWEEN p.s AND p.e THEN 1
                    ELSE GREATEST(DATEDIFF(LEAST(f0.dep, DATE_ADD(p.e, INTERVAL 1 DAY)), GREATEST(f0.arr, p.s)), 0)
                END AS nights,
                COALESCE(f0.is_hu, 0) AS is_hu,
                COALESCE(f0.is_comp, 0) AS is_comp,
                COALESCE(f0.rate, 0) AS rate,
                COALESCE(f0.guests, 0) AS guests
            FROM (
                SELECT 'SEL' AS period_key, GREATEST(v_kpi_sel_start, v_system_date) AS s, v_to AS e
                UNION ALL SELECT 'MTD', GREATEST(v_kpi_mtd_start, v_system_date), v_to
                UNION ALL SELECT 'YTD', GREATEST(v_kpi_ytd_start, v_system_date), v_to
            ) p
            LEFT JOIN tmp_ms_future f0 ON p.s <= p.e AND f0.dep >= p.s AND f0.arr <= p.e
        ) f
        GROUP BY f.period_key
    ) fu ON fu.period_key = k.period_key
    SET k.occ = k.occ + COALESCE(fu.occ, 0),
        k.hu = k.hu + COALESCE(fu.hu, 0),
        k.comp = k.comp + COALESCE(fu.comp, 0),
        k.rm_rev = k.rm_rev + COALESCE(fu.rm_rev, 0),
        k.guests = k.guests + COALESCE(fu.guests, 0);

    UPDATE tmp_ms_kpi k
    LEFT JOIN (
        SELECT
            p.period_key,
            COALESCE(SUM(CASE WHEN br.status IN (0,1,2) AND COALESCE(rs.is_availability, 1) = 1 AND DATE(br.arrival_date) BETWEEN p.s AND p.e THEN 1 ELSE 0 END), 0) AS arr,
            COALESCE(SUM(CASE WHEN br.status IN (0,1,2) AND COALESCE(rs.is_availability, 1) = 1 AND DATE(COALESCE(br.CheckoutDate, br.departure_date)) BETWEEN p.s AND p.e THEN 1 ELSE 0 END), 0) AS dep,
            COALESCE(SUM(CASE WHEN br.status IN (0,1,2) AND COALESCE(rs.is_availability, 1) = 1 AND COALESCE(br.is_day_use, 0) = 1 AND DATE(br.arrival_date) BETWEEN p.s AND p.e THEN 1 ELSE 0 END), 0) AS dayuse,
            COALESCE(SUM(CASE WHEN br.status = 4 AND DATE(br.arrival_date) BETWEEN p.s AND p.e THEN 1 ELSE 0 END), 0) AS noshow,
            COALESCE(SUM(CASE WHEN br.status = 3 AND DATE(br.arrival_date) BETWEEN p.s AND p.e THEN 1 ELSE 0 END), 0) AS cancels
        FROM (
            SELECT 'SEL' AS period_key, v_kpi_sel_start AS s, v_to AS e
            UNION ALL SELECT 'MTD', v_kpi_mtd_start, v_to
            UNION ALL SELECT 'YTD', v_kpi_ytd_start, v_to
        ) p
        INNER JOIN booking_rooms br ON br.deleted_at IS NULL
          AND br.status IN (0, 1, 2, 3, 4)
          AND (
              DATE(br.arrival_date) BETWEEN p.s AND p.e
              OR DATE(COALESCE(br.CheckoutDate, br.departure_date)) BETWEEN p.s AND p.e
          )
        INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL
        LEFT JOIN registration_statuses rs ON (rs.booking_status_id = b.registration_status_id OR rs.id = b.registration_status_id)
        LEFT JOIN rooms r ON r.room_number = br.room_number
        WHERE COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
        GROUP BY p.period_key
    ) mv ON mv.period_key = k.period_key
    SET k.arr = COALESCE(mv.arr, 0),
        k.dep = COALESCE(mv.dep, 0),
        k.dayuse = COALESCE(mv.dayuse, 0),
        k.noshow = COALESCE(mv.noshow, 0),
        k.cancels = COALESCE(mv.cancels, 0);
SQL,
                <<<'SQL'
    UPDATE tmp_ms_kpi k
    LEFT JOIN (
        SELECT
            p.period_key,
            COUNT(f0.rental_room_id) AS occ,
            COALESCE(SUM(f0.is_hu), 0) AS hu,
            COALESCE(SUM(f0.is_comp), 0) AS comp,
            COALESCE(SUM(f0.rate), 0) AS rm_rev,
            COALESCE(SUM(f0.guests), 0) AS guests
        FROM (
            SELECT 'SEL' AS period_key, GREATEST(v_kpi_sel_start, v_system_date) AS s, v_to AS e
            UNION ALL SELECT 'MTD', GREATEST(v_kpi_mtd_start, v_system_date), v_to
            UNION ALL SELECT 'YTD', GREATEST(v_kpi_ytd_start, v_system_date), v_to
        ) p
        LEFT JOIN tmp_ms_future f0 ON p.s <= p.e AND f0.dt BETWEEN p.s AND p.e
        GROUP BY p.period_key
    ) fu ON fu.period_key = k.period_key
    SET k.occ = k.occ + COALESCE(fu.occ, 0),
        k.hu = k.hu + COALESCE(fu.hu, 0),
        k.comp = k.comp + COALESCE(fu.comp, 0),
        k.rm_rev = k.rm_rev + COALESCE(fu.rm_rev, 0),
        k.guests = k.guests + COALESCE(fu.guests, 0);

    UPDATE tmp_ms_kpi k
    LEFT JOIN (
        SELECT
            p.period_key,
            COALESCE(SUM(CASE WHEN br.status IN (0,1,2) AND COALESCE(rs.is_availability, 1) = 1 AND DATE(br.arrival_date) BETWEEN p.s AND p.e THEN 1 ELSE 0 END), 0) AS arr,
            COALESCE(SUM(CASE WHEN br.status IN (0,1,2) AND COALESCE(rs.is_availability, 1) = 1 AND DATE(COALESCE(br.CheckoutDate, br.departure_date)) BETWEEN p.s AND p.e THEN 1 ELSE 0 END), 0) AS dep,
            COALESCE(SUM(CASE WHEN br.status IN (0,1,2) AND COALESCE(rs.is_availability, 1) = 1 AND COALESCE(br.is_day_use, 0) = 1 AND DATE(br.arrival_date) BETWEEN p.s AND p.e THEN 1 ELSE 0 END), 0) AS dayuse,
            COALESCE(SUM(CASE WHEN br.status = 4 AND DATE(br.arrival_date) BETWEEN p.s AND p.e THEN 1 ELSE 0 END), 0) AS noshow
        FROM (
            SELECT 'SEL' AS period_key, v_kpi_sel_start AS s, v_to AS e
            UNION ALL SELECT 'MTD', v_kpi_mtd_start, v_to
            UNION ALL SELECT 'YTD', v_kpi_ytd_start, v_to
        ) p
        INNER JOIN booking_rooms br ON br.deleted_at IS NULL
          AND br.status IN (0, 1, 2, 4)
          AND (
              DATE(br.arrival_date) BETWEEN p.s AND p.e
              OR DATE(COALESCE(br.CheckoutDate, br.departure_date)) BETWEEN p.s AND p.e
          )
        INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL
        LEFT JOIN registration_statuses rs ON (rs.booking_status_id = b.registration_status_id OR rs.id = b.registration_status_id)
        LEFT JOIN rooms r ON r.room_number = br.room_number
        WHERE COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
        GROUP BY p.period_key
    ) mv ON mv.period_key = k.period_key
    SET k.arr = COALESCE(mv.arr, 0),
        k.dep = COALESCE(mv.dep, 0),
        k.dayuse = COALESCE(mv.dayuse, 0),
        k.noshow = COALESCE(mv.noshow, 0);

    UPDATE tmp_ms_kpi k
    LEFT JOIN (
        SELECT
            p.period_key,
            COUNT(*) AS cancels
        FROM (
            SELECT 'SEL' AS period_key, v_kpi_sel_start AS s, v_to AS e
            UNION ALL SELECT 'MTD', v_kpi_mtd_start, v_to
            UNION ALL SELECT 'YTD', v_kpi_ytd_start, v_to
        ) p
        INNER JOIN booking_cancel_logs bcl
           ON bcl.cancel_type = 'room'
          AND bcl.cancelled_at IS NOT NULL
          AND DATE(bcl.cancelled_at) BETWEEN p.s AND p.e
        GROUP BY p.period_key
    ) cn ON cn.period_key = k.period_key
    SET k.cancels = COALESCE(cn.cancels, 0);
SQL,
            ],
            [
                <<<'SQL'
    UPDATE tmp_ms_daily_kpi k
    LEFT JOIN (
        SELECT
            d.dt,
            COUNT(*) AS occ,
            COALESCE(SUM(f0.is_hu), 0) AS hu,
            COALESCE(SUM(f0.is_comp), 0) AS comp,
            COALESCE(SUM(f0.rate), 0) AS rm_rev,
            COALESCE(SUM(f0.guests), 0) AS guests
        FROM tmp_ms_dates d
        INNER JOIN tmp_ms_future f0
          ON d.dt >= v_system_date
         AND d.dt >= COALESCE(v_op_date, d.dt)
         AND (
             (d.dt >= f0.arr AND d.dt < f0.dep)
             OR (f0.arr = f0.dep AND f0.is_day_use = 1 AND d.dt = f0.arr)
         )
        GROUP BY d.dt
    ) fu ON fu.dt = k.dt
    SET k.occ = k.occ + COALESCE(fu.occ, 0),
        k.hu = k.hu + COALESCE(fu.hu, 0),
        k.comp = k.comp + COALESCE(fu.comp, 0),
        k.rm_rev = k.rm_rev + COALESCE(fu.rm_rev, 0),
        k.guests = k.guests + COALESCE(fu.guests, 0);

    UPDATE tmp_ms_daily_kpi k
    LEFT JOIN (
        SELECT
            d.dt,
            COALESCE(SUM(CASE WHEN br.status IN (0, 1, 2) AND COALESCE(rs.is_availability, 1) = 1 AND DATE(br.arrival_date) = d.dt THEN 1 ELSE 0 END), 0) AS arr,
            COALESCE(SUM(CASE WHEN br.status IN (0, 1, 2) AND COALESCE(rs.is_availability, 1) = 1 AND DATE(COALESCE(br.CheckoutDate, br.departure_date)) = d.dt THEN 1 ELSE 0 END), 0) AS dep,
            COALESCE(SUM(CASE WHEN br.status IN (0, 1, 2) AND COALESCE(rs.is_availability, 1) = 1 AND COALESCE(br.is_day_use, 0) = 1 AND DATE(br.arrival_date) = d.dt THEN 1 ELSE 0 END), 0) AS dayuse,
            COALESCE(SUM(CASE WHEN br.status = 4 AND DATE(br.arrival_date) = d.dt THEN 1 ELSE 0 END), 0) AS noshow,
            COALESCE(SUM(CASE WHEN br.status = 3 AND DATE(br.arrival_date) = d.dt THEN 1 ELSE 0 END), 0) AS cancels
        FROM tmp_ms_dates d
        INNER JOIN booking_rooms br ON br.deleted_at IS NULL
          AND br.status IN (0, 1, 2, 3, 4)
          AND (DATE(br.arrival_date) = d.dt OR DATE(COALESCE(br.CheckoutDate, br.departure_date)) = d.dt)
        INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL
        LEFT JOIN registration_statuses rs ON (rs.booking_status_id = b.registration_status_id OR rs.id = b.registration_status_id)
        LEFT JOIN rooms r ON r.room_number = br.room_number
        WHERE d.dt >= COALESCE(v_op_date, d.dt)
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
        GROUP BY d.dt
    ) mv ON mv.dt = k.dt
    SET k.arr = COALESCE(mv.arr, 0),
        k.dep = COALESCE(mv.dep, 0),
        k.dayuse = COALESCE(mv.dayuse, 0),
        k.noshow = COALESCE(mv.noshow, 0),
        k.cancels = COALESCE(mv.cancels, 0);
SQL,
                <<<'SQL'
    UPDATE tmp_ms_daily_kpi k
    LEFT JOIN (
        SELECT
            d.dt,
            COUNT(*) AS occ,
            COALESCE(SUM(f0.is_hu), 0) AS hu,
            COALESCE(SUM(f0.is_comp), 0) AS comp,
            COALESCE(SUM(f0.rate), 0) AS rm_rev,
            COALESCE(SUM(f0.guests), 0) AS guests
        FROM tmp_ms_dates d
        INNER JOIN tmp_ms_future f0
          ON d.dt >= v_system_date
         AND d.dt >= COALESCE(v_op_date, d.dt)
         AND f0.dt = d.dt
        GROUP BY d.dt
    ) fu ON fu.dt = k.dt
    SET k.occ = k.occ + COALESCE(fu.occ, 0),
        k.hu = k.hu + COALESCE(fu.hu, 0),
        k.comp = k.comp + COALESCE(fu.comp, 0),
        k.rm_rev = k.rm_rev + COALESCE(fu.rm_rev, 0),
        k.guests = k.guests + COALESCE(fu.guests, 0);

    UPDATE tmp_ms_daily_kpi k
    LEFT JOIN (
        SELECT
            d.dt,
            COALESCE(SUM(CASE WHEN br.status IN (0, 1, 2) AND COALESCE(rs.is_availability, 1) = 1 AND DATE(br.arrival_date) = d.dt THEN 1 ELSE 0 END), 0) AS arr,
            COALESCE(SUM(CASE WHEN br.status IN (0, 1, 2) AND COALESCE(rs.is_availability, 1) = 1 AND DATE(COALESCE(br.CheckoutDate, br.departure_date)) = d.dt THEN 1 ELSE 0 END), 0) AS dep,
            COALESCE(SUM(CASE WHEN br.status IN (0, 1, 2) AND COALESCE(rs.is_availability, 1) = 1 AND COALESCE(br.is_day_use, 0) = 1 AND DATE(br.arrival_date) = d.dt THEN 1 ELSE 0 END), 0) AS dayuse,
            COALESCE(SUM(CASE WHEN br.status = 4 AND DATE(br.arrival_date) = d.dt THEN 1 ELSE 0 END), 0) AS noshow
        FROM tmp_ms_dates d
        INNER JOIN booking_rooms br ON br.deleted_at IS NULL
          AND br.status IN (0, 1, 2, 4)
          AND (DATE(br.arrival_date) = d.dt OR DATE(COALESCE(br.CheckoutDate, br.departure_date)) = d.dt)
        INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL
        LEFT JOIN registration_statuses rs ON (rs.booking_status_id = b.registration_status_id OR rs.id = b.registration_status_id)
        LEFT JOIN rooms r ON r.room_number = br.room_number
        WHERE d.dt >= COALESCE(v_op_date, d.dt)
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
        GROUP BY d.dt
    ) mv ON mv.dt = k.dt
    SET k.arr = COALESCE(mv.arr, 0),
        k.dep = COALESCE(mv.dep, 0),
        k.dayuse = COALESCE(mv.dayuse, 0),
        k.noshow = COALESCE(mv.noshow, 0);

    UPDATE tmp_ms_daily_kpi k
    LEFT JOIN (
        SELECT
            d.dt,
            COUNT(*) AS cancels
        FROM tmp_ms_dates d
        INNER JOIN booking_cancel_logs bcl
           ON bcl.cancel_type = 'room'
          AND bcl.cancelled_at IS NOT NULL
          AND DATE(bcl.cancelled_at) = d.dt
        WHERE d.dt >= COALESCE(v_op_date, d.dt)
        GROUP BY d.dt
    ) cn ON cn.dt = k.dt
    SET k.cancels = COALESCE(cn.cancels, 0);
SQL,
            ],
            [
                <<<'SQL'
    INSERT INTO tmp_ms_daily_json (ItemCode, DailyValuesJson)
    SELECT
        t.item_code,
        COALESCE(CONCAT('{', GROUP_CONCAT(CONCAT('"', DATE_FORMAT(t.dt, '%Y-%m-%d'), '":', CAST(COALESCE(t.amt, 0) AS CHAR)) ORDER BY t.dt SEPARATOR ','), '}'), '{}')
    FROM (
        SELECT item_code, bill_date AS dt, SUM(amt) AS amt
        FROM tmp_ms_rev_raw
        WHERE bill_date BETWEEN v_from AND v_daily_end
          AND item_code <> 'OTHER'
        GROUP BY item_code, bill_date
    ) t
    GROUP BY t.item_code;

    INSERT INTO tmp_ms_daily_json (ItemCode, DailyValuesJson)
    SELECT
        t.item_code,
        COALESCE(CONCAT('{', GROUP_CONCAT(CONCAT('"', DATE_FORMAT(t.dt, '%Y-%m-%d'), '":', CAST(COALESCE(t.amt, 0) AS CHAR)) ORDER BY t.dt SEPARATOR ','), '}'), '{}')
    FROM (
        SELECT CONCAT(LEFT(item_code, 2), '-SUM') AS item_code, bill_date AS dt, SUM(amt) AS amt
        FROM tmp_ms_rev_raw
        WHERE bill_date BETWEEN v_from AND v_daily_end
          AND LEFT(item_code, 3) IN ('FO-', 'HK-', 'FB-', 'MC-')
        GROUP BY CONCAT(LEFT(item_code, 2), '-SUM'), bill_date
    ) t
    GROUP BY t.item_code;
SQL,
                <<<'SQL'
    INSERT INTO tmp_ms_daily_json (ItemCode, DailyValuesJson)
    SELECT
        t.item_code,
        COALESCE(CONCAT('{', GROUP_CONCAT(CONCAT('"', DATE_FORMAT(t.dt, '%Y-%m-%d'), '":', CAST(COALESCE(t.amt, 0) AS CHAR)) ORDER BY t.dt SEPARATOR ','), '}'), '{}')
    FROM (
        SELECT
            CASE WHEN k.kind = 'FOMISC' THEN 'FO-11' ELSE r.item_code END AS item_code,
            r.bill_date AS dt,
            SUM(r.amt) AS amt
        FROM tmp_ms_rev_raw r
        INNER JOIN (SELECT 'MAIN' AS kind UNION ALL SELECT 'FOMISC') k
           ON (k.kind = 'MAIN' AND r.item_code <> 'OTHER')
           OR (k.kind = 'FOMISC' AND r.is_fo_misc = 1 AND r.item_code <> 'FO-11')
        WHERE r.bill_date BETWEEN v_from AND v_daily_end
        GROUP BY CASE WHEN k.kind = 'FOMISC' THEN 'FO-11' ELSE r.item_code END, r.bill_date
    ) t
    GROUP BY t.item_code;

    INSERT INTO tmp_ms_daily_json (ItemCode, DailyValuesJson)
    SELECT
        t.item_code,
        COALESCE(CONCAT('{', GROUP_CONCAT(CONCAT('"', DATE_FORMAT(t.dt, '%Y-%m-%d'), '":', CAST(COALESCE(t.amt, 0) AS CHAR)) ORDER BY t.dt SEPARATOR ','), '}'), '{}')
    FROM (
        SELECT
            CASE WHEN k.kind = 'FOSUM' THEN 'FO-SUM' ELSE CONCAT(LEFT(r.item_code, 2), '-SUM') END AS item_code,
            r.bill_date AS dt,
            SUM(r.amt) AS amt
        FROM tmp_ms_rev_raw r
        INNER JOIN (SELECT 'MAIN' AS kind UNION ALL SELECT 'FOSUM') k
           ON (k.kind = 'MAIN' AND LEFT(r.item_code, 3) IN ('FO-', 'HK-', 'FB-', 'MC-'))
           OR (k.kind = 'FOSUM' AND r.is_fo_misc = 1 AND r.item_code <> 'FO-11')
        WHERE r.bill_date BETWEEN v_from AND v_daily_end
        GROUP BY CASE WHEN k.kind = 'FOSUM' THEN 'FO-SUM' ELSE CONCAT(LEFT(r.item_code, 2), '-SUM') END, r.bill_date
    ) t
    GROUP BY t.item_code;
SQL,
            ],
            [
                <<<'SQL'
    DROP TEMPORARY TABLE IF EXISTS tmp_ms_future;
    DROP TEMPORARY TABLE IF EXISTS tmp_ms_dates;
SQL,
                <<<'SQL'
    DROP TEMPORARY TABLE IF EXISTS tmp_ms_future;
    DROP TEMPORARY TABLE IF EXISTS tmp_ms_f_dates;
    DROP TEMPORARY TABLE IF EXISTS tmp_ms_dates;
SQL,
            ],
        ];
    }

    /**
     * @return array<int, array{0: string, 1: string}>
     */
    private function dk14Patches(): array
    {
        return [
            [
                <<<'SQL'
          AND COALESCE(br.status, 0) IN (1, 2, 100)
          AND COALESCE(brg.status, br.status, 0) IN (0, 1, 2, 100)
          AND NOT EXISTS (
              SELECT 1 FROM booking_rooms cp
              WHERE cp.move_room = br.id
                AND cp.deleted_at IS NULL
                AND DATE(cp.arrival_date) <> DATE(br.arrival_date)
          )
SQL,
                <<<'SQL'
          AND COALESCE(br.status, 0) IN (1, 2, 100)
          AND COALESCE(brg.status, br.status, 0) IN (0, 1, 2, 100)
SQL,
            ],
            [
                <<<'SQL'
          AND COALESCE(br.status, 0) IN (1, 2, 100)
          AND COALESCE(brc.status, br.status, 0) IN (0, 1, 2, 100)
          AND NOT EXISTS (
              SELECT 1 FROM booking_rooms cp
              WHERE cp.move_room = br.id
                AND cp.deleted_at IS NULL
                AND DATE(cp.arrival_date) <> DATE(br.arrival_date)
          )
SQL,
                <<<'SQL'
          AND COALESCE(br.status, 0) IN (1, 2, 100)
          AND COALESCE(brc.status, br.status, 0) IN (0, 1, 2, 100)
SQL,
            ],
        ];
    }

    /**
     * @return array<int, array{0: string, 1: string}>
     */
    private function bookingLogPatches(): array
    {
        return [
            [
                <<<'SQL'
    DROP TEMPORARY TABLE IF EXISTS tmp_bklog_cand;
    DROP TEMPORARY TABLE IF EXISTS tmp_bklog_rm;
SQL,
                <<<'SQL'
    DROP TEMPORARY TABLE IF EXISTS tmp_bklog_cand;
    DROP TEMPORARY TABLE IF EXISTS tmp_bklog_brs;
    DROP TEMPORARY TABLE IF EXISTS tmp_bklog_rm;
SQL,
            ],
            [
                <<<'SQL'
    INNER JOIN tmp_bklog_cand cnd ON cnd.rental_room_id = t.rental_room_id
    GROUP BY t.rental_room_id;

    CREATE TEMPORARY TABLE tmp_bklog_gst (
SQL,
                <<<'SQL'
    INNER JOIN tmp_bklog_cand cnd ON cnd.rental_room_id = t.rental_room_id
    GROUP BY t.rental_room_id;

    CREATE TEMPORARY TABLE tmp_bklog_brs (
        rental_room_id VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL PRIMARY KEY,
        brs_rev DECIMAL(18, 2) NOT NULL DEFAULT 0.00
    );

    INSERT INTO tmp_bklog_brs (rental_room_id, brs_rev)
    SELECT
        t.rental_room_id,
        COALESCE(SUM(t.day_sum), 0)
        + GREATEST(t.stay_days - COUNT(*), 0) * t.rate AS brs_rev
    FROM (
        SELECT
            cnd.rental_room_id,
            CASE
                WHEN DATE(br.arrival_date) = DATE(br.departure_date) AND COALESCE(br.is_day_use, 0) = 1 THEN 1
                ELSE GREATEST(COALESCE(br.ActutalNumOfDays, br.NumOfDays, DATEDIFF(DATE(br.departure_date), DATE(br.arrival_date))), 0)
            END AS stay_days,
            COALESCE(br.rate, 0) AS rate,
            DATE(brs.service_date) AS svc_dt,
            SUM(COALESCE(brs.total_amount, 0)) AS day_sum
        FROM tmp_bklog_cand cnd
        INNER JOIN booking_rooms br ON br.id = cnd.rental_room_id AND br.deleted_at IS NULL
        INNER JOIN booking_room_services brs ON brs.booking_room_id = br.id AND brs.service_code = 'RM'
        WHERE br.status IN (0, 1)
          AND DATE(brs.service_date) >= DATE(br.arrival_date)
          AND DATE(brs.service_date) <= DATE_ADD(
              DATE(br.arrival_date),
              INTERVAL GREATEST(
                  CASE
                      WHEN DATE(br.arrival_date) = DATE(br.departure_date) AND COALESCE(br.is_day_use, 0) = 1 THEN 1
                      ELSE GREATEST(COALESCE(br.ActutalNumOfDays, br.NumOfDays, DATEDIFF(DATE(br.departure_date), DATE(br.arrival_date))), 1)
                  END - 1,
                  0
              ) DAY
          )
        GROUP BY cnd.rental_room_id, stay_days, rate, DATE(brs.service_date)
    ) t
    GROUP BY t.rental_room_id, t.stay_days, t.rate;

    CREATE TEMPORARY TABLE tmp_bklog_gst (
SQL,
            ],
            [
                <<<'SQL'
        CASE
            WHEN br.status IN (0, 1) THEN
                COALESCE(rm.rm_total, 0) + GREATEST(
                    CASE
                        WHEN DATE(br.arrival_date) = DATE(br.departure_date) AND COALESCE(br.is_day_use, 0) = 1 THEN 1
                        ELSE GREATEST(COALESCE(br.ActutalNumOfDays, br.NumOfDays, DATEDIFF(DATE(br.departure_date), DATE(br.arrival_date))), 0)
                    END - COALESCE(rm.posted_nights, 0),
                    0
                ) * COALESCE(br.rate, 0)
            WHEN br.status = 3 THEN COALESCE(rm.rm_total, COALESCE(br.rate, 0) * GREATEST(COALESCE(br.NumOfDays, 1), 1))
            ELSE COALESCE(rm.rm_total, COALESCE(br.rate, 0) * GREATEST(COALESCE(br.ActutalNumOfDays, br.NumOfDays, 1), 1))
        END AS rev,
        CASE
            WHEN COALESCE(br.ActutalNumOfDays, 0) = 0 THEN
                CASE
                    WHEN br.status IN (0, 1) THEN
                        COALESCE(rm.rm_total, 0) + GREATEST(
                            CASE
                                WHEN DATE(br.arrival_date) = DATE(br.departure_date) AND COALESCE(br.is_day_use, 0) = 1 THEN 1
                                ELSE GREATEST(COALESCE(br.ActutalNumOfDays, br.NumOfDays, DATEDIFF(DATE(br.departure_date), DATE(br.arrival_date))), 0)
                            END - COALESCE(rm.posted_nights, 0),
                            0
                        ) * COALESCE(br.rate, 0)
                    WHEN br.status = 3 THEN COALESCE(rm.rm_total, COALESCE(br.rate, 0) * GREATEST(COALESCE(br.NumOfDays, 1), 1))
                    ELSE COALESCE(rm.rm_total, COALESCE(br.rate, 0))
                END
            ELSE ROUND(
                (
                    CASE
                        WHEN br.status IN (0, 1) THEN
                            COALESCE(rm.rm_total, 0) + GREATEST(
                                CASE
                                    WHEN DATE(br.arrival_date) = DATE(br.departure_date) AND COALESCE(br.is_day_use, 0) = 1 THEN 1
                                    ELSE GREATEST(COALESCE(br.ActutalNumOfDays, br.NumOfDays, DATEDIFF(DATE(br.departure_date), DATE(br.arrival_date))), 0)
                                END - COALESCE(rm.posted_nights, 0),
                                0
                            ) * COALESCE(br.rate, 0)
                        WHEN br.status = 3 THEN COALESCE(rm.rm_total, COALESCE(br.rate, 0) * GREATEST(COALESCE(br.NumOfDays, 1), 1))
                        ELSE COALESCE(rm.rm_total, COALESCE(br.rate, 0) * GREATEST(COALESCE(br.ActutalNumOfDays, br.NumOfDays, 1), 1))
                    END
                ) / br.ActutalNumOfDays,
                2
            )
        END AS arr,
SQL,
                <<<'SQL'
        CASE
            WHEN br.status IN (0, 1) THEN
                COALESCE(
                    brs.brs_rev,
                    COALESCE(rm.rm_total, 0) + GREATEST(
                        CASE
                            WHEN DATE(br.arrival_date) = DATE(br.departure_date) AND COALESCE(br.is_day_use, 0) = 1 THEN 1
                            ELSE GREATEST(COALESCE(br.ActutalNumOfDays, br.NumOfDays, DATEDIFF(DATE(br.departure_date), DATE(br.arrival_date))), 0)
                        END - COALESCE(rm.posted_nights, 0),
                        0
                    ) * COALESCE(br.rate, 0)
                )
            WHEN br.status = 3 THEN COALESCE(rm.rm_total, COALESCE(br.rate, 0) * GREATEST(COALESCE(br.NumOfDays, 1), 1))
            ELSE COALESCE(rm.rm_total, COALESCE(br.rate, 0) * GREATEST(COALESCE(br.ActutalNumOfDays, br.NumOfDays, 1), 1))
        END AS rev,
        CASE
            WHEN COALESCE(br.ActutalNumOfDays, 0) = 0 THEN
                CASE
                    WHEN br.status IN (0, 1) THEN
                        COALESCE(
                            brs.brs_rev,
                            COALESCE(rm.rm_total, 0) + GREATEST(
                                CASE
                                    WHEN DATE(br.arrival_date) = DATE(br.departure_date) AND COALESCE(br.is_day_use, 0) = 1 THEN 1
                                    ELSE GREATEST(COALESCE(br.ActutalNumOfDays, br.NumOfDays, DATEDIFF(DATE(br.departure_date), DATE(br.arrival_date))), 0)
                                END - COALESCE(rm.posted_nights, 0),
                                0
                            ) * COALESCE(br.rate, 0)
                        )
                    WHEN br.status = 3 THEN COALESCE(rm.rm_total, COALESCE(br.rate, 0) * GREATEST(COALESCE(br.NumOfDays, 1), 1))
                    ELSE COALESCE(rm.rm_total, COALESCE(br.rate, 0))
                END
            ELSE ROUND(
                (
                    CASE
                        WHEN br.status IN (0, 1) THEN
                            COALESCE(
                                brs.brs_rev,
                                COALESCE(rm.rm_total, 0) + GREATEST(
                                    CASE
                                        WHEN DATE(br.arrival_date) = DATE(br.departure_date) AND COALESCE(br.is_day_use, 0) = 1 THEN 1
                                        ELSE GREATEST(COALESCE(br.ActutalNumOfDays, br.NumOfDays, DATEDIFF(DATE(br.departure_date), DATE(br.arrival_date))), 0)
                                    END - COALESCE(rm.posted_nights, 0),
                                    0
                                ) * COALESCE(br.rate, 0)
                            )
                        WHEN br.status = 3 THEN COALESCE(rm.rm_total, COALESCE(br.rate, 0) * GREATEST(COALESCE(br.NumOfDays, 1), 1))
                        ELSE COALESCE(rm.rm_total, COALESCE(br.rate, 0) * GREATEST(COALESCE(br.ActutalNumOfDays, br.NumOfDays, 1), 1))
                    END
                ) / br.ActutalNumOfDays,
                2
            )
        END AS arr,
SQL,
            ],
            [
                <<<'SQL'
    LEFT JOIN tmp_bklog_rm rm ON rm.rental_room_id = br.id
    LEFT JOIN tmp_bklog_gst gst ON gst.rental_room_id = br.id
SQL,
                <<<'SQL'
    LEFT JOIN tmp_bklog_rm rm ON rm.rental_room_id = br.id
    LEFT JOIN tmp_bklog_brs brs ON brs.rental_room_id = br.id
    LEFT JOIN tmp_bklog_gst gst ON gst.rental_room_id = br.id
SQL,
            ],
            [
                <<<'SQL'
    CREATE TEMPORARY TABLE tmp_bklog_rt (
        booking_id BIGINT NOT NULL,
        status_booking VARCHAR(10) NOT NULL,
        room_type_summary VARCHAR(1000) NOT NULL,
        PRIMARY KEY (booking_id, status_booking)
    );

    INSERT INTO tmp_bklog_rt (booking_id, status_booking, room_type_summary)
    SELECT
        t.booking_id,
        t.status_booking,
        GROUP_CONCAT(CONCAT(t.rt_code, ' (', t.cnt, ')') ORDER BY t.rt_ord, t.rt_code SEPARATOR ', ') AS room_type_summary
    FROM (
        SELECT booking_id, status_booking, rt_code, MIN(rt_order) AS rt_ord, COUNT(*) AS cnt
        FROM tmp_bklog_rooms
        WHERE rt_code <> ''
        GROUP BY booking_id, status_booking, rt_code
    ) t
    GROUP BY t.booking_id, t.status_booking;

    CREATE TEMPORARY TABLE tmp_bklog_ort (
        booking_id BIGINT NOT NULL,
        status_booking VARCHAR(10) NOT NULL,
        orig_room_type_summary VARCHAR(1000) NOT NULL,
        PRIMARY KEY (booking_id, status_booking)
    );

    INSERT INTO tmp_bklog_ort (booking_id, status_booking, orig_room_type_summary)
    SELECT
        t.booking_id,
        t.status_booking,
        GROUP_CONCAT(CONCAT(t.ort_code, ' (', t.cnt, ')') ORDER BY t.ort_ord, t.ort_code SEPARATOR ', ') AS orig_room_type_summary
    FROM (
        SELECT booking_id, status_booking, ort_code, MIN(ort_order) AS ort_ord, COUNT(*) AS cnt
        FROM tmp_bklog_rooms
        WHERE ort_code <> ''
        GROUP BY booking_id, status_booking, ort_code
    ) t
    GROUP BY t.booking_id, t.status_booking;
SQL,
                <<<'SQL'
    CREATE TEMPORARY TABLE tmp_bklog_rt (
        booking_id BIGINT NOT NULL PRIMARY KEY,
        room_type_summary VARCHAR(1000) NOT NULL
    );

    INSERT INTO tmp_bklog_rt (booking_id, room_type_summary)
    SELECT
        t.booking_id,
        GROUP_CONCAT(CONCAT(t.rt_code, ' (', t.cnt, ')') ORDER BY t.rt_ord, t.rt_code SEPARATOR ', ') AS room_type_summary
    FROM (
        SELECT booking_id, rt_code, MIN(rt_order) AS rt_ord, COUNT(*) AS cnt
        FROM tmp_bklog_rooms
        WHERE rt_code <> ''
        GROUP BY booking_id, rt_code
    ) t
    GROUP BY t.booking_id;

    CREATE TEMPORARY TABLE tmp_bklog_ort (
        booking_id BIGINT NOT NULL PRIMARY KEY,
        orig_room_type_summary VARCHAR(1000) NOT NULL
    );

    INSERT INTO tmp_bklog_ort (booking_id, orig_room_type_summary)
    SELECT
        t.booking_id,
        GROUP_CONCAT(CONCAT(t.ort_code, ' (', t.cnt, ')') ORDER BY t.ort_ord, t.ort_code SEPARATOR ', ') AS orig_room_type_summary
    FROM (
        SELECT booking_id, ort_code, MIN(ort_order) AS ort_ord, COUNT(*) AS cnt
        FROM tmp_bklog_rooms
        WHERE ort_code <> ''
        GROUP BY booking_id, ort_code
    ) t
    GROUP BY t.booking_id;
SQL,
            ],
            [
                <<<'SQL'
    LEFT JOIN tmp_bklog_rt rt ON rt.booking_id = r.booking_id AND rt.status_booking = r.status_booking
    LEFT JOIN tmp_bklog_ort ort ON ort.booking_id = r.booking_id AND ort.status_booking = r.status_booking
SQL,
                <<<'SQL'
    LEFT JOIN tmp_bklog_rt rt ON rt.booking_id = r.booking_id
    LEFT JOIN tmp_bklog_ort ort ON ort.booking_id = r.booking_id
SQL,
            ],
            [
                <<<'SQL'
    DROP TEMPORARY TABLE IF EXISTS tmp_bklog_cand;
    DROP TEMPORARY TABLE IF EXISTS tmp_bklog_gst;
    DROP TEMPORARY TABLE IF EXISTS tmp_bklog_rm;
SQL,
                <<<'SQL'
    DROP TEMPORARY TABLE IF EXISTS tmp_bklog_cand;
    DROP TEMPORARY TABLE IF EXISTS tmp_bklog_gst;
    DROP TEMPORARY TABLE IF EXISTS tmp_bklog_brs;
    DROP TEMPORARY TABLE IF EXISTS tmp_bklog_rm;
SQL,
            ],
        ];
    }

    /**
     * @return array<int, array{0: string, 1: string}>
     */
    private function starletPatches(): array
    {
        return [
            [
                <<<'SQL'
    CREATE TEMPORARY TABLE tmp_st_posted (
        dt DATE NOT NULL,
        rental_room_id VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
        booking_status_id INT NOT NULL,
        rate_code VARCHAR(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
        is_day_use TINYINT NOT NULL DEFAULT 0,
        rm_amt DECIMAL(18, 2) NOT NULL DEFAULT 0.00,
        rm_only_amt DECIMAL(18, 2) NOT NULL DEFAULT 0.00,
        bf_amt DECIMAL(18, 2) NOT NULL DEFAULT 0.00,
        adults INT NOT NULL DEFAULT 0,
        children INT NOT NULL DEFAULT 0,
        extra_bed INT NOT NULL DEFAULT 0,
        PRIMARY KEY (dt, rental_room_id)
    );
    INSERT INTO tmp_st_posted
    SELECT
        DATE(COALESCE(rnb.date, sb.Date)) AS dt,
        br.id AS rental_room_id,
        COALESCE(b.registration_status_id, 0) AS booking_status_id,
        UPPER(COALESCE(MAX(NULLIF(TRIM(rnb.rate_code), '')), MAX(br.rate_code), '')) AS rate_code,
        MAX(COALESCE(br.is_day_use, 0)) AS is_day_use,
        SUM(COALESCE(sb.Amount, 0)) AS rm_amt,
        SUM(CASE WHEN COALESCE(br.is_day_use, 0) = 0 THEN COALESCE(sb.Amount, 0) ELSE 0 END) AS rm_only_amt,
        SUM(COALESCE(rnb.breakfast_amount, 0)) AS bf_amt,
        COALESCE(MAX(rnb.adult), MAX(br.adults), 0) AS adults,
        COALESCE(MAX(rnb.child), MAX(br.children_qty), 0) AS children,
        COALESCE(MAX(rnb.extra_bed), MAX(br.extra_bed_qty), 0) AS extra_bed
    FROM service_bills sb
    INNER JOIN room_night_bills rnb ON rnb.bill_id = sb.Ma AND rnb.is_room_night = 1
    INNER JOIN booking_rooms br ON br.id = COALESCE(NULLIF(TRIM(sb.RentalRoomId1), ''), NULLIF(TRIM(sb.RentalRoomId2), ''))
      AND br.deleted_at IS NULL
    INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL
    LEFT JOIN registration_statuses rs ON (rs.booking_status_id = b.registration_status_id OR rs.id = b.registration_status_id)
    LEFT JOIN rooms r ON r.room_number = br.room_number
    WHERE COALESCE(sb.Edit, 0) = 0
      AND COALESCE(sb.Status, 1) <> 3
      AND sb.ServiceId = 'RM'
      AND DATE(COALESCE(rnb.date, sb.Date)) BETWEEN v_from AND v_to
      AND COALESCE(rs.is_availability, 1) = 1
      AND COALESCE(r.is_internal, 0) = 0
      AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
      AND (v_area = '' OR COALESCE(r.area, '') = v_area)
    GROUP BY DATE(COALESCE(rnb.date, sb.Date)), br.id, COALESCE(b.registration_status_id, 0);
SQL,
                <<<'SQL'
    CREATE TEMPORARY TABLE tmp_st_posted (
        dt DATE NOT NULL,
        rental_room_id VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
        booking_status_id INT NOT NULL,
        rate_code VARCHAR(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
        is_day_use TINYINT NOT NULL DEFAULT 0,
        is_avail TINYINT NOT NULL DEFAULT 1,
        rm_amt DECIMAL(18, 2) NOT NULL DEFAULT 0.00,
        rm_only_amt DECIMAL(18, 2) NOT NULL DEFAULT 0.00,
        bf_amt DECIMAL(18, 2) NOT NULL DEFAULT 0.00,
        adults INT NOT NULL DEFAULT 0,
        children INT NOT NULL DEFAULT 0,
        extra_bed INT NOT NULL DEFAULT 0,
        PRIMARY KEY (dt, rental_room_id)
    );
    INSERT INTO tmp_st_posted
    SELECT
        DATE(COALESCE(rnb.date, sb.Date)) AS dt,
        br.id AS rental_room_id,
        COALESCE(b.registration_status_id, 0) AS booking_status_id,
        UPPER(COALESCE(MAX(NULLIF(TRIM(rnb.rate_code), '')), MAX(br.rate_code), '')) AS rate_code,
        MAX(COALESCE(br.is_day_use, 0)) AS is_day_use,
        MAX(COALESCE(rs.is_availability, 1)) AS is_avail,
        SUM(COALESCE(sb.Amount, 0)) AS rm_amt,
        SUM(CASE WHEN COALESCE(br.is_day_use, 0) = 0 THEN COALESCE(sb.Amount, 0) ELSE 0 END) AS rm_only_amt,
        SUM(CASE WHEN COALESCE(rs.is_availability, 1) = 1 THEN COALESCE(rnb.breakfast_amount, 0) ELSE 0 END) AS bf_amt,
        COALESCE(MAX(rnb.adult), MAX(br.adults), 0) AS adults,
        COALESCE(MAX(rnb.child), MAX(br.children_qty), 0) AS children,
        COALESCE(MAX(rnb.extra_bed), MAX(br.extra_bed_qty), 0) AS extra_bed
    FROM service_bills sb
    INNER JOIN room_night_bills rnb ON rnb.bill_id = sb.Ma AND rnb.is_room_night = 1
    INNER JOIN booking_rooms br ON br.id = COALESCE(NULLIF(TRIM(sb.RentalRoomId1), ''), NULLIF(TRIM(sb.RentalRoomId2), ''))
      AND br.deleted_at IS NULL
    INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL
    LEFT JOIN registration_statuses rs ON (rs.booking_status_id = b.registration_status_id OR rs.id = b.registration_status_id)
    LEFT JOIN rooms r ON r.room_number = br.room_number
    WHERE COALESCE(sb.Edit, 0) = 0
      AND COALESCE(sb.Status, 1) <> 3
      AND sb.ServiceId = 'RM'
      AND DATE(COALESCE(rnb.date, sb.Date)) BETWEEN v_from AND v_to
      AND (DATE(COALESCE(rnb.date, sb.Date)) < v_system_date OR COALESCE(rs.is_availability, 1) = 1)
      AND COALESCE(r.is_internal, 0) = 0
      AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
      AND (v_area = '' OR COALESCE(r.area, '') = v_area)
    GROUP BY DATE(COALESCE(rnb.date, sb.Date)), br.id, COALESCE(b.registration_status_id, 0);
SQL,
            ],
            [
                <<<'SQL'
    CREATE TEMPORARY TABLE tmp_st_future (
        dt DATE NOT NULL,
        rental_room_id VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
        booking_status_id INT NOT NULL,
        rate_code VARCHAR(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
        is_day_use TINYINT NOT NULL DEFAULT 0,
        rm_amt DECIMAL(18, 2) NOT NULL DEFAULT 0.00,
        rm_only_amt DECIMAL(18, 2) NOT NULL DEFAULT 0.00,
        bf_amt DECIMAL(18, 2) NOT NULL DEFAULT 0.00,
        adults INT NOT NULL DEFAULT 0,
        children INT NOT NULL DEFAULT 0,
        extra_bed INT NOT NULL DEFAULT 0,
        PRIMARY KEY (dt, rental_room_id)
    );
    INSERT INTO tmp_st_future
    SELECT
        d.dt,
        br.id AS rental_room_id,
        COALESCE(b.registration_status_id, 0) AS booking_status_id,
        UPPER(COALESCE(br.rate_code, '')) AS rate_code,
        COALESCE(br.is_day_use, 0) AS is_day_use,
        COALESCE(br.rate, 0) AS rm_amt,
        CASE WHEN COALESCE(br.is_day_use, 0) = 0 THEN COALESCE(br.rate, 0) ELSE 0 END AS rm_only_amt,
        CASE
            WHEN COALESCE(br.breakfast, 0) = 1 OR COALESCE(b.breakfast_included, 0) = 1
            THEN COALESCE(br.adults, 0) * COALESCE(hs.breakfast_adult_rate, 0)
                + COALESCE(br.children_qty, 0) * COALESCE(hs.breakfast_child_rate, 0)
            ELSE 0
        END AS bf_amt,
        COALESCE(br.adults, 0) AS adults,
        COALESCE(br.children_qty, 0) AS children,
        COALESCE(br.extra_bed_qty, 0) AS extra_bed
    FROM tmp_st_dates d
    INNER JOIN booking_rooms br ON br.deleted_at IS NULL
      AND br.status IN (0, 1, 2)
      AND (
          (d.dt >= DATE(br.arrival_date) AND d.dt < DATE(COALESCE(br.CheckoutDate, br.departure_date)))
          OR (DATE(br.arrival_date) = DATE(COALESCE(br.CheckoutDate, br.departure_date)) AND d.dt = DATE(br.arrival_date) AND COALESCE(br.is_day_use, 0) = 1)
      )
    INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL AND b.status NOT IN (3, 4)
    LEFT JOIN registration_statuses rs ON (rs.booking_status_id = b.registration_status_id OR rs.id = b.registration_status_id)
    LEFT JOIN rooms r ON r.room_number = br.room_number
    LEFT JOIN hotel_settings hs ON hs.id = (SELECT MIN(id) FROM hotel_settings)
    WHERE d.dt >= v_system_date AND COALESCE(rs.is_availability, 1) = 1
      AND COALESCE(r.is_internal, 0) = 0
      AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
      AND (v_area = '' OR COALESCE(r.area, '') = v_area)
      AND NOT EXISTS (
          SELECT 1 FROM tmp_st_posted mp
          WHERE mp.dt = d.dt AND mp.rental_room_id = br.id
      );
SQL,
                <<<'SQL'
    CREATE TEMPORARY TABLE tmp_st_future (
        dt DATE NOT NULL,
        rental_room_id VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
        booking_status_id INT NOT NULL,
        rate_code VARCHAR(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
        is_day_use TINYINT NOT NULL DEFAULT 0,
        is_avail TINYINT NOT NULL DEFAULT 1,
        rm_amt DECIMAL(18, 2) NOT NULL DEFAULT 0.00,
        rm_only_amt DECIMAL(18, 2) NOT NULL DEFAULT 0.00,
        bf_amt DECIMAL(18, 2) NOT NULL DEFAULT 0.00,
        adults INT NOT NULL DEFAULT 0,
        children INT NOT NULL DEFAULT 0,
        extra_bed INT NOT NULL DEFAULT 0,
        PRIMARY KEY (dt, rental_room_id)
    );
    INSERT INTO tmp_st_future
    SELECT
        d.dt,
        br.id AS rental_room_id,
        COALESCE(b.registration_status_id, 0) AS booking_status_id,
        UPPER(COALESCE(br.rate_code, '')) AS rate_code,
        COALESCE(br.is_day_use, 0) AS is_day_use,
        1 AS is_avail,
        COALESCE(brs_d.day_amt, br.rate, 0) AS rm_amt,
        CASE WHEN COALESCE(br.is_day_use, 0) = 0 THEN COALESCE(brs_d.day_amt, br.rate, 0) ELSE 0 END AS rm_only_amt,
        CASE
            WHEN COALESCE(br.breakfast, 0) = 1 OR COALESCE(b.breakfast_included, 0) = 1
            THEN COALESCE(br.adults, 0) * COALESCE(hs.breakfast_adult_rate, 0)
                + COALESCE(br.children_qty, 0) * COALESCE(hs.breakfast_child_rate, 0)
            ELSE 0
        END AS bf_amt,
        COALESCE(br.adults, 0) AS adults,
        COALESCE(br.children_qty, 0) AS children,
        COALESCE(br.extra_bed_qty, 0) AS extra_bed
    FROM tmp_st_dates d
    INNER JOIN booking_rooms br ON br.deleted_at IS NULL
      AND br.status IN (0, 1, 2)
      AND (
          (d.dt >= DATE(br.arrival_date) AND d.dt < DATE(COALESCE(br.CheckoutDate, br.departure_date)))
          OR (DATE(br.arrival_date) = DATE(COALESCE(br.CheckoutDate, br.departure_date)) AND d.dt = DATE(br.arrival_date) AND COALESCE(br.is_day_use, 0) = 1)
      )
    INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL AND b.status NOT IN (3, 4)
    LEFT JOIN registration_statuses rs ON (rs.booking_status_id = b.registration_status_id OR rs.id = b.registration_status_id)
    LEFT JOIN rooms r ON r.room_number = br.room_number
    LEFT JOIN hotel_settings hs ON hs.id = (SELECT MIN(id) FROM hotel_settings)
    LEFT JOIN (
        SELECT
            brs.booking_room_id,
            DATE(brs.service_date) AS svc_dt,
            SUM(COALESCE(brs.total_amount, 0)) AS day_amt
        FROM booking_room_services brs
        WHERE brs.service_code = 'RM'
        GROUP BY brs.booking_room_id, DATE(brs.service_date)
    ) brs_d ON brs_d.booking_room_id = br.id AND brs_d.svc_dt = d.dt
    WHERE d.dt >= v_system_date AND COALESCE(rs.is_availability, 1) = 1
      AND COALESCE(r.is_internal, 0) = 0
      AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
      AND (v_area = '' OR COALESCE(r.area, '') = v_area)
      AND NOT EXISTS (
          SELECT 1 FROM tmp_st_posted mp
          WHERE mp.dt = d.dt AND mp.rental_room_id = br.id
      );
SQL,
            ],
            [
                <<<'SQL'
    occ_agg AS (
        SELECT
            dt,
            COUNT(*) AS occ_rooms,
            SUM(CASE WHEN rate_code = 'HU' THEN 1 ELSE 0 END) AS hu_rooms,
            SUM(CASE WHEN rate_code = 'FOC' OR (rate_code <> 'HU' AND rm_amt = 0) THEN 1 ELSE 0 END) AS comp_rooms,
            SUM(CASE WHEN booking_status_id = 1 AND rate_code <> 'HU' AND rate_code <> 'FOC' AND rm_amt > 0 THEN 1 ELSE 0 END) AS def_rooms,
            SUM(CASE WHEN booking_status_id = 20 AND rate_code <> 'HU' AND rate_code <> 'FOC' AND rm_amt > 0 THEN 1 ELSE 0 END) AS ten_rooms,
            SUM(CASE WHEN booking_status_id = 27 AND rate_code <> 'HU' AND rate_code <> 'FOC' AND rm_amt > 0 THEN 1 ELSE 0 END) AS alm_rooms,
            SUM(adults) AS adults,
            SUM(children) AS children,
            SUM(extra_bed) AS extra_bed,
            SUM(CASE WHEN v_inc_bf = 1 THEN rm_amt ELSE GREATEST(rm_amt - bf_amt, 0) END) AS rm_rev,
            SUM(CASE WHEN v_inc_bf = 1 THEN rm_only_amt ELSE GREATEST(rm_only_amt - CASE WHEN is_day_use = 0 THEN bf_amt ELSE 0 END, 0) END) AS rm_only_rev,
            SUM(bf_amt) AS bf_total
        FROM occ_combined
        GROUP BY dt
    ),
    pax_agg AS (
        SELECT
            occ.dt,
            COUNT(*) AS guest_cnt
        FROM occ_combined occ
        INNER JOIN booking_rooms br ON br.id = occ.rental_room_id AND br.deleted_at IS NULL
        INNER JOIN booking_room_guests brg ON brg.booking_room_id = br.id
          AND COALESCE(brg.status, 1) IN (0, 1, 2, 4, 100)
          AND (
              COALESCE(br.ActutalNumOfDays, 0) = 0
              OR (
                  occ.dt > DATE_ADD(DATE(br.arrival_date), INTERVAL CASE WHEN COALESCE(br.ActutalNumOfDays, 0) = 0 THEN 0 ELSE br.ActutalNumOfDays - 1 END DAY)
                  AND DATE(COALESCE(brg.actual_checkout_date, br.CheckoutDate, br.departure_date)) > DATE_ADD(DATE(br.arrival_date), INTERVAL CASE WHEN COALESCE(br.ActutalNumOfDays, 0) = 0 THEN 0 ELSE br.ActutalNumOfDays - 1 END DAY)
              )
              OR DATE(COALESCE(brg.actual_checkout_date, br.CheckoutDate, br.departure_date)) > occ.dt
          )
        GROUP BY occ.dt
    ),
SQL,
                <<<'SQL'
    occ_agg AS (
        SELECT
            dt,
            SUM(CASE WHEN is_avail = 1 THEN 1 ELSE 0 END) AS occ_rooms,
            SUM(CASE WHEN is_avail = 1 AND rate_code = 'HU' THEN 1 ELSE 0 END) AS hu_rooms,
            SUM(CASE WHEN is_avail = 1 AND (rate_code = 'FOC' OR (rate_code <> 'HU' AND rm_amt = 0)) THEN 1 ELSE 0 END) AS comp_rooms,
            SUM(CASE WHEN is_avail = 1 AND booking_status_id = 1 AND rate_code <> 'HU' AND rate_code <> 'FOC' AND rm_amt > 0 THEN 1 ELSE 0 END) AS def_rooms,
            SUM(CASE WHEN is_avail = 1 AND booking_status_id = 20 AND rate_code <> 'HU' AND rate_code <> 'FOC' AND rm_amt > 0 THEN 1 ELSE 0 END) AS ten_rooms,
            SUM(CASE WHEN is_avail = 1 AND booking_status_id = 27 AND rate_code <> 'HU' AND rate_code <> 'FOC' AND rm_amt > 0 THEN 1 ELSE 0 END) AS alm_rooms,
            SUM(CASE WHEN is_avail = 1 THEN adults ELSE 0 END) AS adults,
            SUM(CASE WHEN is_avail = 1 THEN children ELSE 0 END) AS children,
            SUM(CASE WHEN is_avail = 1 THEN extra_bed ELSE 0 END) AS extra_bed,
            SUM(CASE WHEN v_inc_bf = 1 THEN rm_amt ELSE GREATEST(rm_amt - bf_amt, 0) END) AS rm_rev,
            SUM(CASE WHEN v_inc_bf = 1 THEN rm_only_amt ELSE GREATEST(rm_only_amt - CASE WHEN is_day_use = 0 THEN bf_amt ELSE 0 END, 0) END) AS rm_only_rev,
            SUM(CASE WHEN is_avail = 1 THEN bf_amt ELSE 0 END) AS bf_total
        FROM occ_combined
        GROUP BY dt
    ),
    pax_agg AS (
        SELECT
            occ.dt,
            COUNT(*) AS guest_cnt
        FROM occ_combined occ
        INNER JOIN booking_rooms br ON br.id = occ.rental_room_id AND br.deleted_at IS NULL
        INNER JOIN booking_room_guests brg ON brg.booking_room_id = br.id
          AND occ.is_avail = 1
          AND COALESCE(brg.status, 1) IN (0, 1, 2, 4, 100)
          AND (
              COALESCE(br.ActutalNumOfDays, 0) = 0
              OR (
                  occ.dt > DATE_ADD(DATE(br.arrival_date), INTERVAL CASE WHEN COALESCE(br.ActutalNumOfDays, 0) = 0 THEN 0 ELSE br.ActutalNumOfDays - 1 END DAY)
                  AND DATE(COALESCE(brg.actual_checkout_date, br.CheckoutDate, br.departure_date)) > DATE_ADD(DATE(br.arrival_date), INTERVAL CASE WHEN COALESCE(br.ActutalNumOfDays, 0) = 0 THEN 0 ELSE br.ActutalNumOfDays - 1 END DAY)
              )
              OR DATE(COALESCE(brg.actual_checkout_date, br.CheckoutDate, br.departure_date)) > occ.dt
          )
        GROUP BY occ.dt
    ),
SQL,
            ],
        ];
    }

    private function syncTemplates(Connection $db, bool $rollback): void
    {
        $dsBlock = "\n" . self::DS_CSS_MARKER_START . "\n"
            . 'body, body [style*="font-family"], .report-header-band, .report-header { font-family: Roboto, "DejaVu Sans", sans-serif !important; }' . "\n"
            . '.report-header-band, .report-header-band .hotel-information, .report-header-band .hotel-meta, .report-header-band .hotel-header > div:not(.hotel-logo), .report-header-band .period, .report-header-band .report-period, .report-header-band p, .report-header .hotel-information, .report-header .period, .report-header p, .tr-header .tr-meta, .srd-header .srd-meta { font-size: 12px !important; line-height: 1.5 !important; font-family: Roboto, "DejaVu Sans", sans-serif !important; }' . "\n"
            . 'table th { text-align: center !important; vertical-align: middle !important; font-family: Roboto, "DejaVu Sans", sans-serif !important; font-size: 12px !important; }' . "\n"
            . self::DS_CSS_MARKER_END . "\n";

        foreach (self::TC_BC_LT_11_CODES as $code) {
            foreach ($this->exclusiveTemplates($db, $code) as $tpl) {
                $html = (string) ($tpl->content_html ?? '');
                $json = (string) ($tpl->content_json ?? '');
                $css = (string) ($tpl->css ?? '');

                $newHtml = $html;
                $newJson = $json;
                $newCss = $css;

                $originalCssFont = in_array($code, [
                    'NATIONALITY_STATISTICS',
                    'ACCOMMODATION_REGISTER_DK14',
                    'ACCOMMODATION_REPORT_DK13',
                    'BOOKING_LOG_BY_TIME',
                    'STARLET_ROOM_FORECAST',
                ], true)
                    ? 'font-family: Roboto, Arial, sans-serif;'
                    : 'font-family: Arial, Helvetica, sans-serif;';

                if ($rollback) {
                    $newCss = str_replace($dsBlock, '', $newCss);
                    if ($code !== 'MANAGEMENT_REVENUE_STATISTICS' && $code !== 'DEPOSITS_SALE') {
                        $newCss = str_replace('font-family: Roboto, "DejaVu Sans", sans-serif;', $originalCssFont, $newCss);
                    }
                    $newHtml = str_replace('Roboto, "DejaVu Sans", sans-serif', 'Arial, Helvetica, sans-serif', $newHtml);
                    if ($code === 'DEPOSITS_SALE') {
                        $newJson = str_replace('"fontFamily":"Roboto"', '"fontFamily":"Arial"', $newJson);
                    }
                } else {
                    if ($code !== 'MANAGEMENT_REVENUE_STATISTICS' && $code !== 'DEPOSITS_SALE') {
                        $newCss = str_replace($originalCssFont, 'font-family: Roboto, "DejaVu Sans", sans-serif;', $newCss);
                    }
                    if (! str_contains($newCss, self::DS_CSS_MARKER_START)) {
                        $newCss .= $dsBlock;
                    }
                    $newHtml = str_replace('Arial, Helvetica, sans-serif', 'Roboto, "DejaVu Sans", sans-serif', $newHtml);
                    if ($code === 'DEPOSITS_SALE') {
                        $newJson = str_replace('"fontFamily":"Arial"', '"fontFamily":"Roboto"', $newJson);
                    }
                }

                if ($newHtml !== $html || $newJson !== $json || $newCss !== $css) {
                    $db->table('templates')->where('id', $tpl->id)->update([
                        'content_html' => $newHtml,
                        'content_json' => $newJson === '' ? $tpl->content_json : $newJson,
                        'css' => $newCss,
                        'updated_at' => now(),
                    ]);
                }
            }
        }
    }

    /**
     * @return array<int, object>
     */
    private function exclusiveTemplates(Connection $db, string $code): array
    {
        return $db->table('templates as t')
            ->join('report_definition_template as p', 'p.template_id', '=', 't.id')
            ->join('report_definitions as d', 'd.id', '=', 'p.report_definition_id')
            ->where('d.code', $code)
            ->select('t.id', 't.content_html', 't.content_json', 't.css')
            ->get()
            ->filter(function ($tpl) use ($db, $code): bool {
                $codes = $db->table('report_definition_template as p2')
                    ->join('report_definitions as d2', 'd2.id', '=', 'p2.report_definition_id')
                    ->where('p2.template_id', $tpl->id)
                    ->pluck('d2.code')
                    ->unique()
                    ->values()
                    ->all();

                return $codes === [$code];
            })
            ->all();
    }
};
