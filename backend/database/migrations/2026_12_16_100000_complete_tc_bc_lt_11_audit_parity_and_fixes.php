<?php

use Illuminate\Database\Connection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection($this->getConnection() ?: DB::getDefaultConnection());

        if ($db->getDriverName() === 'mysql') {
            $this->ensureIndexes($db, false);
            $this->patchAllProcedures($db, false);
        }

        if (Schema::connection($db->getName())->hasTable('report_definitions')) {
            $this->syncParameterUiSchemas($db, false);
        }

        if (Schema::connection($db->getName())->hasTable('templates')
            && Schema::connection($db->getName())->hasTable('report_definitions')) {
            $this->syncAllTemplates($db, false);
        }
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection() ?: DB::getDefaultConnection());

        if (Schema::connection($db->getName())->hasTable('templates')
            && Schema::connection($db->getName())->hasTable('report_definitions')) {
            $this->syncAllTemplates($db, true);
        }

        if (Schema::connection($db->getName())->hasTable('report_definitions')) {
            $this->syncParameterUiSchemas($db, true);
        }

        if ($db->getDriverName() === 'mysql') {
            $this->patchAllProcedures($db, true);
            $this->ensureIndexes($db, true);
        }
    }

    private function ensureIndexes(Connection $db, bool $rollback): void
    {
        $indexes = [
            ['table' => 'payments', 'name' => 'idx_payments_payment_id', 'column' => 'payment_id'],
            ['table' => 'payments', 'name' => 'idx_payments_date', 'column' => 'date'],
            ['table' => 'service_bills', 'name' => 'idx_service_bills_date', 'column' => 'Date'],
            ['table' => 'service_bills', 'name' => 'idx_service_bills_rental_room_1', 'column' => 'RentalRoomId1'],
        ];

        $schema = Schema::connection($db->getName());
        foreach ($indexes as $index) {
            $table = $index['table'];
            $name = $index['name'];
            $col = $index['column'];
            if (! $schema->hasTable($table) || ! $schema->hasColumn($table, $col)) {
                continue;
            }

            $exists = $db->selectOne(
                'SELECT COUNT(*) AS cnt FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ?',
                [$table, $name]
            );
            $hasIndex = (int) ($exists->cnt ?? 0) > 0;

            if ($rollback && $hasIndex) {
                $db->statement("ALTER TABLE `{$table}` DROP INDEX `{$name}`");
            } elseif (! $rollback && ! $hasIndex) {
                $db->statement("ALTER TABLE `{$table}` ADD INDEX `{$name}` (`{$col}`)");
            }
        }
    }

    private function patchAllProcedures(Connection $db, bool $rollback): void
    {
        $map = [
            'rpt_daily_frontdesk' => $this->dailyFrontdeskPatches(),
            'rpt_management_revenue_statistics' => $this->managementRevenuePatches(),
            'rpt_nationality_statistics_with_details' => $this->nationalityPatches(),
            'rpt_accommodation_register_dk14' => $this->dk14Patches(),
            'rpt_accommodation_report_dk13' => $this->dk13Patches(),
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

    private function dailyFrontdeskPatches(): array
    {
        return [
            [
                <<<'SQL'
    FROM room_night_bills AS rnb
    INNER JOIN service_bills AS sb ON sb.Ma = rnb.bill_id AND sb.ServiceId = 'RM' AND sb.Edit = 0
    INNER JOIN tmp_frontdesk_rooms AS fr ON fr.room_id = COALESCE(NULLIF(TRIM(sb.RentalRoomId2), ''), NULLIF(TRIM(sb.RentalRoomId1), ''))
SQL,
                <<<'SQL'
    FROM room_night_bills AS rnb
    INNER JOIN service_bills AS sb ON sb.Ma = rnb.bill_id AND sb.ServiceId = 'RM' AND COALESCE(sb.Edit, 0) = 0 AND COALESCE(sb.Status, 1) <> 3
    INNER JOIN tmp_frontdesk_rooms AS fr ON fr.room_id = COALESCE(NULLIF(TRIM(sb.RentalRoomId1), ''), NULLIF(TRIM(sb.RentalRoomId2), ''))
SQL,
            ],
        ];
    }

    private function managementRevenuePatches(): array
    {
        return [
            [
                <<<'SQL'
    DECLARE v_eligible_rooms INT DEFAULT 0;
SQL,
                <<<'SQL'
    DECLARE v_eligible_rooms INT DEFAULT 0;
    DECLARE v_cur DATE;
    DECLARE v_daily_end DATE;
SQL,
            ],
            [
                <<<'SQL'
    DROP TEMPORARY TABLE IF EXISTS tmp_ms_out;
SQL,
                <<<'SQL'
    DROP TEMPORARY TABLE IF EXISTS tmp_ms_dates;
    DROP TEMPORARY TABLE IF EXISTS tmp_ms_daily_kpi;
    DROP TEMPORARY TABLE IF EXISTS tmp_ms_daily_json;
    DROP TEMPORARY TABLE IF EXISTS tmp_ms_out;
SQL,
            ],
            [
                <<<'SQL'
            WHEN sbd.ServiceId IN ('FU', 'HA', 'TG', 'DN', 'HN', 'LH', 'MR', 'WS') THEN 'MC-01'
            WHEN sbd.ServiceId IN ('MC', 'BH', 'IS', 'TT') THEN 'MC-02'
            WHEN sbd.ServiceId NOT IN ('RM','EB','ER','UP','EP','XM','PU','TO','EI','LO','CN','PH','MB','LA','BR','BK','SP','FB','RB','CB','PC','BU','AL','BD','BF','MC','BH','IS','TT','FU','HA','TG','SM','CM','SB','TE','BE','DO','TK','XT','RF','NB','RD','V1','V2','V3','VA','XK','DN','HN','LH','MR','WS')
                THEN 'FO-11'
SQL,
                <<<'SQL'
            WHEN sbd.ServiceId IN ('FU', 'HA', 'TG') THEN 'MC-01'
            WHEN sbd.ServiceId IN ('MC', 'BH', 'IS', 'TT') THEN 'MC-02'
            WHEN sbd.ServiceId NOT IN ('RM','EB','ER','UP','EP','XM','PU','TO','EI','LO','CN','PH','MB','LA','BR','BK','SP','FB','RB','CB','PC','BU','AL','BD','BF','MC','BH','IS','TT','FU','HA','TG','SM','CM','SB','TE','BE','DO','TK','XT','RF','NB','RD','V1','V2','V3','VA','XK')
                THEN 'FO-11'
SQL,
            ],
            [
                '    LEFT JOIN booking_rooms br ON br.id = COALESCE(NULLIF(TRIM(sb.RentalRoomId2), \'\'), NULLIF(TRIM(sb.RentalRoomId1), \'\'))',
                '    LEFT JOIN booking_rooms br ON br.id = COALESCE(NULLIF(TRIM(sb.RentalRoomId1), \'\'), NULLIF(TRIM(sb.RentalRoomId2), \'\'))',
            ],
            [
                '    INNER JOIN booking_rooms br ON br.id = COALESCE(NULLIF(TRIM(sb.RentalRoomId2), \'\'), NULLIF(TRIM(sb.RentalRoomId1), \'\'))',
                '    INNER JOIN booking_rooms br ON br.id = COALESCE(NULLIF(TRIM(sb.RentalRoomId1), \'\'), NULLIF(TRIM(sb.RentalRoomId2), \'\'))',
            ],
            [
                <<<'SQL'
        DATE(br.arrival_date) AS arr,
        DATE(br.departure_date) AS dep,
SQL,
                <<<'SQL'
        DATE(br.arrival_date) AS arr,
        DATE(COALESCE(br.CheckoutDate, br.departure_date)) AS dep,
SQL,
            ],
            [
                '      AND DATE(br.departure_date) >= v_system_date',
                '      AND DATE(COALESCE(br.CheckoutDate, br.departure_date)) >= v_system_date',
            ],
            [
                <<<'SQL'
        LEFT JOIN room_locks rl ON COALESCE(rl.is_active, 1) = 1
          AND COALESCE(rl.status, '1') <> '2'
          AND DATE(rl.end_date) >= p.s
SQL,
                <<<'SQL'
        LEFT JOIN room_locks rl ON COALESCE(rl.status, '1') IN ('1', '2')
          AND CASE
              WHEN COALESCE(rl.status, '1') = '2'
               AND DATE(rl.end_date) <= v_system_date
               AND TIME(rl.end_date) < COALESCE(
                   (SELECT CAST(NULLIF(TRIM(value), '') AS TIME) FROM hotel_configs WHERE name = 'FrmOOO_DefineLockByTime' LIMIT 1),
                   '00:00:00'
               )
                  THEN DATE_SUB(DATE(rl.end_date), INTERVAL 1 DAY)
              ELSE DATE(rl.end_date)
          END >= p.s
SQL,
            ],
            [
                <<<'SQL'
    SELECT
        RowOrder,
        SectionGroup,
        ItemCode,
        ItemName,
        SelectedAmount,
        MtdAmount,
        YtdAmount
    FROM tmp_ms_out
    ORDER BY RowOrder;
SQL,
                <<<'SQL'
    CREATE TEMPORARY TABLE tmp_ms_dates (
        dt DATE NOT NULL PRIMARY KEY
    );
    SET v_cur = v_from;
    SET v_daily_end = LEAST(v_to, DATE_ADD(v_from, INTERVAL 366 DAY));
    WHILE v_cur <= v_daily_end DO
        INSERT INTO tmp_ms_dates (dt) VALUES (v_cur);
        SET v_cur = DATE_ADD(v_cur, INTERVAL 1 DAY);
    END WHILE;

    CREATE TEMPORARY TABLE tmp_ms_daily_kpi (
        dt DATE NOT NULL PRIMARY KEY,
        tot_rooms BIGINT NOT NULL DEFAULT 0,
        ooo BIGINT NOT NULL DEFAULT 0,
        oos BIGINT NOT NULL DEFAULT 0,
        occ BIGINT NOT NULL DEFAULT 0,
        hu BIGINT NOT NULL DEFAULT 0,
        comp BIGINT NOT NULL DEFAULT 0,
        rm_rev DECIMAL(18, 2) NOT NULL DEFAULT 0.00,
        arr BIGINT NOT NULL DEFAULT 0,
        dep BIGINT NOT NULL DEFAULT 0,
        dayuse BIGINT NOT NULL DEFAULT 0,
        noshow BIGINT NOT NULL DEFAULT 0,
        cancels BIGINT NOT NULL DEFAULT 0,
        guests BIGINT NOT NULL DEFAULT 0
    );

    INSERT INTO tmp_ms_daily_kpi (dt, tot_rooms)
    SELECT d.dt, CASE WHEN d.dt >= COALESCE(v_op_date, d.dt) THEN v_eligible_rooms ELSE 0 END
    FROM tmp_ms_dates d;

    UPDATE tmp_ms_daily_kpi k
    LEFT JOIN (
        SELECT
            d.dt,
            COALESCE(COUNT(DISTINCT CASE WHEN UPPER(COALESCE(rl.lock_type, '')) = 'OOO' THEN rl.room_number END), 0) AS ooo,
            COALESCE(COUNT(DISTINCT CASE WHEN UPPER(COALESCE(rl.lock_type, '')) = 'OOS' THEN rl.room_number END), 0) AS oos
        FROM tmp_ms_dates d
        INNER JOIN room_locks rl ON COALESCE(rl.status, '1') IN ('1', '2')
          AND d.dt BETWEEN DATE(rl.start_date) AND DATE(rl.end_date)
          AND NOT (
              COALESCE(rl.status, '1') = '2'
              AND d.dt <= v_system_date
              AND d.dt = DATE(rl.end_date)
              AND TIME(rl.end_date) < COALESCE(
                  (SELECT CAST(NULLIF(TRIM(value), '') AS TIME) FROM hotel_configs WHERE name = 'FrmOOO_DefineLockByTime' LIMIT 1),
                  '00:00:00'
              )
          )
        INNER JOIN rooms r ON r.room_number = rl.room_number
          AND COALESCE(r.is_internal, 0) = 0
          AND rl.room_number NOT LIKE '0%'
        WHERE d.dt >= COALESCE(v_op_date, d.dt)
        GROUP BY d.dt
    ) lk ON lk.dt = k.dt
    SET k.ooo = COALESCE(lk.ooo, 0),
        k.oos = COALESCE(lk.oos, 0);

    UPDATE tmp_ms_daily_kpi k
    LEFT JOIN (
        SELECT
            mp.dt,
            COUNT(mp.rental_room_id) AS occ,
            COALESCE(SUM(mp.is_hu), 0) AS hu,
            COALESCE(SUM(mp.is_comp), 0) AS comp,
            COALESCE(SUM(mp.rm_amt), 0) AS rm_rev,
            COALESCE(SUM(mp.guests), 0) AS guests
        FROM tmp_ms_posted mp
        WHERE mp.dt BETWEEN v_from AND LEAST(v_daily_end, DATE_SUB(v_system_date, INTERVAL 1 DAY))
          AND mp.dt >= COALESCE(v_op_date, mp.dt)
        GROUP BY mp.dt
    ) po ON po.dt = k.dt
    SET k.occ = COALESCE(po.occ, 0),
        k.hu = COALESCE(po.hu, 0),
        k.comp = COALESCE(po.comp, 0),
        k.rm_rev = COALESCE(po.rm_rev, 0),
        k.guests = COALESCE(po.guests, 0);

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

    CREATE TEMPORARY TABLE tmp_ms_daily_json (
        ItemCode VARCHAR(20) NOT NULL PRIMARY KEY,
        DailyValuesJson LONGTEXT NULL
    );

    SET SESSION group_concat_max_len = 1048576;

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

    INSERT INTO tmp_ms_daily_json (ItemCode, DailyValuesJson)
    SELECT
        m.code,
        COALESCE(CONCAT('{', GROUP_CONCAT(CONCAT('"', DATE_FORMAT(d.dt, '%Y-%m-%d'), '":', CAST(CASE m.code
            WHEN 'TOT-01' THEN COALESCE(r.rev_amt, 0)
            WHEN 'TOT-02' THEN COALESCE(r.sc_amt, 0)
            WHEN 'TOT-03' THEN COALESCE(r.st_amt, 0)
            WHEN 'TOT-04' THEN COALESCE(r.vat_amt, 0)
            WHEN 'TOT-05' THEN COALESCE(r.paid_amt, 0)
            ELSE COALESCE(r.unpaid_amt, 0)
        END AS CHAR)) ORDER BY d.dt SEPARATOR ','), '}'), '{}')
    FROM (
        SELECT 'TOT-01' AS code
        UNION ALL SELECT 'TOT-02'
        UNION ALL SELECT 'TOT-03'
        UNION ALL SELECT 'TOT-04'
        UNION ALL SELECT 'TOT-05'
        UNION ALL SELECT 'TOT-06'
    ) m
    CROSS JOIN tmp_ms_dates d
    LEFT JOIN (
        SELECT
            bill_date,
            SUM(amt) AS rev_amt,
            SUM(sc_amt) AS sc_amt,
            SUM(st_amt) AS st_amt,
            SUM(vat_amt) AS vat_amt,
            SUM(CASE WHEN is_paid = 1 THEN amt ELSE 0 END) AS paid_amt,
            SUM(CASE WHEN is_paid = 0 THEN amt ELSE 0 END) AS unpaid_amt
        FROM tmp_ms_rev_raw
        WHERE bill_date BETWEEN v_from AND v_daily_end
        GROUP BY bill_date
    ) r ON r.bill_date = d.dt
    GROUP BY m.code;

    INSERT INTO tmp_ms_daily_json (ItemCode, DailyValuesJson)
    SELECT
        m.code,
        COALESCE(CONCAT('{', GROUP_CONCAT(CONCAT('"', DATE_FORMAT(k.dt, '%Y-%m-%d'), '":', CAST(CASE m.code
            WHEN 'KPI-01' THEN k.tot_rooms
            WHEN 'KPI-02' THEN k.ooo
            WHEN 'KPI-03' THEN k.oos
            WHEN 'KPI-04' THEN GREATEST(k.tot_rooms - k.ooo, 0)
            WHEN 'KPI-05' THEN k.occ
            WHEN 'KPI-06' THEN k.hu
            WHEN 'KPI-07' THEN k.comp
            WHEN 'KPI-08' THEN ROUND(CASE WHEN GREATEST(k.tot_rooms - k.ooo, 0) > 0 THEN k.occ * 100.0 / GREATEST(k.tot_rooms - k.ooo, 0) ELSE 0 END, 2)
            WHEN 'KPI-09' THEN ROUND(CASE WHEN (k.occ - k.hu) > 0 THEN k.rm_rev / (k.occ - k.hu) ELSE 0 END, 0)
            WHEN 'KPI-10' THEN ROUND(CASE WHEN GREATEST(k.tot_rooms - k.ooo, 0) > 0 THEN k.rm_rev / GREATEST(k.tot_rooms - k.ooo, 0) ELSE 0 END, 0)
            WHEN 'KPI-11' THEN k.arr
            WHEN 'KPI-12' THEN k.dep
            WHEN 'KPI-13' THEN k.dayuse
            WHEN 'KPI-14' THEN k.noshow
            WHEN 'KPI-15' THEN k.cancels
            ELSE k.guests
        END AS CHAR)) ORDER BY k.dt SEPARATOR ','), '}'), '{}')
    FROM (
        SELECT 'KPI-01' AS code
        UNION ALL SELECT 'KPI-02' UNION ALL SELECT 'KPI-03' UNION ALL SELECT 'KPI-04'
        UNION ALL SELECT 'KPI-05' UNION ALL SELECT 'KPI-06' UNION ALL SELECT 'KPI-07'
        UNION ALL SELECT 'KPI-08' UNION ALL SELECT 'KPI-09' UNION ALL SELECT 'KPI-10'
        UNION ALL SELECT 'KPI-11' UNION ALL SELECT 'KPI-12' UNION ALL SELECT 'KPI-13'
        UNION ALL SELECT 'KPI-14' UNION ALL SELECT 'KPI-15' UNION ALL SELECT 'KPI-16'
    ) m
    CROSS JOIN tmp_ms_daily_kpi k
    GROUP BY m.code;

    SELECT
        o.RowOrder,
        o.SectionGroup,
        o.ItemCode,
        o.ItemName,
        o.SelectedAmount,
        o.MtdAmount,
        o.YtdAmount,
        COALESCE(dj.DailyValuesJson, '{}') AS DailyValuesJson
    FROM tmp_ms_out o
    LEFT JOIN tmp_ms_daily_json dj ON dj.ItemCode = o.ItemCode
    ORDER BY o.RowOrder;
SQL,
            ],
        ];
    }

    private function nationalityPatches(): array
    {
        return [
            [
                <<<'SQL'
               CASE WHEN LOWER(CAST(g.gender AS CHAR)) IN ('0','m','male','nam') THEN 'M'
                    WHEN LOWER(CAST(g.gender AS CHAR)) IN ('1','f','female','nu','nữ') THEN 'F'
                    ELSE 'O' END AS gender
SQL,
                <<<'SQL'
               CASE WHEN REPLACE(LOWER(TRIM(COALESCE(g.title, ''))), '.', '') IN ('mr','boy','inf','kid') THEN 'M'
                    WHEN REPLACE(LOWER(TRIM(COALESCE(g.title, ''))), '.', '') IN ('ms','mrs','miss','girl') THEN 'F'
                    WHEN LOWER(TRIM(CAST(g.gender AS CHAR))) IN ('1','0','m','male','nam') THEN 'M'
                    WHEN LOWER(TRIM(CAST(g.gender AS CHAR))) IN ('2','f','female','nu','nữ') THEN 'F'
                    ELSE 'O' END AS gender
SQL,
            ],
        ];
    }

    private function dk14Patches(): array
    {
        $old = <<<'SQL'
    SELECT
        ROW_NUMBER() OVER (ORDER BY COALESCE(r.orders, 999999), br.room_number, COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date), brg.id) AS STT,
        br.id AS Ma,
        g.id AS CustomerId,
        b.id AS BookingId,
        CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), b.id) AS BookingCode,
        TRIM(CONCAT_WS(' ', NULLIF(g.title, ''), g.full_name)) AS FullName,
        CASE
            WHEN LOWER(CAST(g.gender AS CHAR)) IN ('0', 'm', 'male', 'nam') THEN 'M'
            WHEN LOWER(CAST(g.gender AS CHAR)) IN ('1', 'f', 'female', 'nu', 'nữ') THEN 'F'
            ELSE 'O'
        END AS Gender,
        COALESCE(DATE_FORMAT(g.dob, '%d/%m/%Y'), '') AS Birthday,
        CASE WHEN LOWER(CAST(g.gender AS CHAR)) IN ('0', 'm', 'male', 'nam') THEN DATE_FORMAT(g.dob, '%d/%m/%Y') ELSE '' END AS MaleBirthday,
        CASE WHEN LOWER(CAST(g.gender AS CHAR)) IN ('1', 'f', 'female', 'nu', 'nữ') THEN DATE_FORMAT(g.dob, '%d/%m/%Y') ELSE '' END AS FemaleBirthday,
        CASE WHEN UPPER(COALESCE(n.nationality_id, g.nationality_code, '')) IN ('VNM', 'VN') THEN 'C' ELSE 'D' END AS XDNS,
        COALESCE(NULLIF(g.address, ''), CONCAT_WS(', ', NULLIF(g.ward, ''), NULLIF(g.district, ''), NULLIF(g.province, '')), '') AS Address,
        COALESCE(g.occupation, '') AS NgheNghiep,
        COALESCE(br.room_number, '') AS NumOfRoom,
        COALESCE(br.rate, 0) AS Rate,
        COALESCE(br.ActutalNumOfDays, 0) AS ActualNumOfDays,
        COALESCE(br.NumOfDays, 0) AS NumOfDays,
        DATE_FORMAT(COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date), '%d/%m/%Y') AS ArrivalDate,
        DATE_FORMAT(COALESCE(brg.actual_checkout_date, br.CheckoutDate, br.departure_date), '%d/%m/%Y') AS DepartureDate,
        COALESCE(TIME_FORMAT(COALESCE(brg.actual_arrival_time, br.arrival_time), '%H:%i'), '') AS ArrivalTime,
        COALESCE(TIME_FORMAT(COALESCE(brg.actual_checkout_time, br.CheckoutTime, br.departure_time), '%H:%i'), '') AS OpenTimeDi,
        CONCAT_WS(' ', TIME_FORMAT(COALESCE(brg.actual_arrival_time, br.arrival_time), '%H:%i'),
            DATE_FORMAT(COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date), '%d/%m/%Y')) AS ArrivalStamp,
        CONCAT_WS(' ', TIME_FORMAT(COALESCE(brg.actual_checkout_time, br.CheckoutTime, br.departure_time), '%H:%i'),
            DATE_FORMAT(COALESCE(brg.actual_checkout_date, br.CheckoutDate, br.departure_date), '%d/%m/%Y')) AS DepartureStamp,
        IF(UPPER(COALESCE(n.nationality_id, g.nationality_code, '')) IN ('VNM', 'VN'), '1', '0') AS VN,
        COALESCE(NULLIF(g.passport_number, ''), NULLIF(g.id_number, ''), '') AS PassPort,
        CONCAT_WS(' - ', COALESCE(NULLIF(g.passport_number, ''), NULLIF(g.id_number, '')),
            CASE WHEN NULLIF(g.passport_number, '') IS NULL AND NULLIF(g.id_number, '') IS NOT NULL
                 THEN DATE_FORMAT(g.id_issue_date, '%d/%m/%Y') END) AS IdentityDocument,
        '' AS NotificationContact, '' AS NotificationRecipient, '' AS RegistrationRemarks,
        COALESCE(NULLIF(g.id_type, ''), IF(NULLIF(g.passport_number, '') IS NOT NULL, 'Hộ chiếu', 'CCCD')) AS KindOfPaper,
        COALESCE(NULLIF(TRIM(n.nationality_id), ''), NULLIF(TRIM(g.nationality_code), ''), '---') AS Nationality,
        COALESCE(NULLIF(TRIM(n.nationality_name), ''), NULLIF(TRIM(n.nationality_name_en), ''), 'Chưa xác định') AS FirstNameNationality,
        COALESCE(NULLIF(TRIM(n.nationality_code), ''), NULLIF(CONCAT_WS(' - ', NULLIF(TRIM(n.nationality_id), ''), NULLIF(TRIM(n.nationality_name_en), '')), ''), 'Unindentified') AS NationalityCode,
        COALESCE(g.visa_no, '') AS Visa,
        COALESCE(NULLIF(g.entry_purpose, ''), 'DL') AS PurposeId,
        IF(g.entry_date IS NOT NULL, DATE_FORMAT(g.entry_date, '%d/%m/%Y'), '') AS EntryDate,
        COALESCE(g.border_gate, '') AS BorderGate,
        IF(g.visa_expiry_date IS NOT NULL, DATE_FORMAT(g.visa_expiry_date, '%d/%m/%Y'), '') AS ExitDate,
        COALESCE(g.province, '') AS Tinh,
        COALESCE(br.status, 0) AS Status,
        COALESCE(r.orders, 999999) AS Orders,
        COALESCE(NULLIF(g.entry_purpose, ''), 'Du lịch') AS lydoluutru,
        IF(g.temp_residence_to IS NOT NULL, DATE_FORMAT(g.temp_residence_to, '%d/%m/%Y'), '') AS TemporaryStayUntil,
        IF(NULLIF(g.passport_number, '') IS NOT NULL, 'Passport', COALESCE(g.id_type, 'ID Card')) AS KindOfPaperId
    FROM booking_room_guests brg
    INNER JOIN booking_rooms br ON br.id = brg.booking_room_id AND br.deleted_at IS NULL
    INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL AND b.status NOT IN (3, 4)
    INNER JOIN guests g ON g.id = brg.guest_id
    LEFT JOIN registration_statuses rs ON (rs.id = b.registration_status_id OR rs.booking_status_id = b.registration_status_id)
    LEFT JOIN rooms r ON r.room_number = br.room_number
    LEFT JOIN nationalities n ON NULLIF(TRIM(g.nationality_code), '') IS NOT NULL
      AND n.id = (
        SELECT n2.id FROM nationalities n2
        WHERE n2.nationality_id = g.nationality_code OR n2.nationality_code = g.nationality_code
        ORDER BY (n2.nationality_id = g.nationality_code) DESC, n2.id
        LIMIT 1
    )
    LEFT JOIN hotel_settings hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings hs0)
    WHERE COALESCE(rs.is_availability, 1) = 1
      AND COALESCE(r.is_internal, 0) = 0
      AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
      AND COALESCE(br.status, 0) IN (0, 1, 2)
      AND COALESCE(brg.status, br.status, 0) IN (0, 1, 2)
      AND COALESCE(NULLIF(TRIM(br.move_room), ''), '0') = '0'
      AND DATE(COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date)) BETWEEN v_from AND v_to
      AND (
          COALESCE(NULLIF(UPPER(p_status_mode), ''), 'ALL') = 'ALL'
          OR (UPPER(p_status_mode) = 'INHOUSE' AND br.status = 1)
          OR (UPPER(p_status_mode) = 'CHECKEDOUT' AND br.status = 2)
      )
      AND (
          COALESCE(NULLIF(UPPER(p_nationality_scope), ''), 'ALL') = 'ALL'
          OR (UPPER(p_nationality_scope) = 'FOREIGN' AND UPPER(COALESCE(n.nationality_id, g.nationality_code, '')) NOT IN ('VNM', 'VN'))
          OR (UPPER(p_nationality_scope) = 'VN' AND UPPER(COALESCE(n.nationality_id, g.nationality_code, '')) IN ('VNM', 'VN'))
      )
      AND (COALESCE(p_room_number, '') = '' OR br.room_number = p_room_number)
    ORDER BY STT;
SQL;

        $new = <<<'SQL'
    WITH raw_dk14 AS (
        SELECT
            br.id AS Ma,
            g.id AS CustomerId,
            b.id AS BookingId,
            CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), b.id) AS BookingCode,
            TRIM(CONCAT_WS(' ', NULLIF(g.title, ''), g.full_name)) AS FullName,
            CASE
                WHEN REPLACE(LOWER(TRIM(COALESCE(g.title, ''))), '.', '') IN ('mr', 'boy', 'inf', 'kid') THEN 'M'
                WHEN REPLACE(LOWER(TRIM(COALESCE(g.title, ''))), '.', '') IN ('ms', 'mrs', 'miss', 'girl') THEN 'F'
                WHEN LOWER(TRIM(CAST(g.gender AS CHAR))) IN ('1', '0', 'm', 'male', 'nam') THEN 'M'
                WHEN LOWER(TRIM(CAST(g.gender AS CHAR))) IN ('2', 'f', 'female', 'nu', 'nữ') THEN 'F'
                ELSE 'O'
            END AS Gender,
            COALESCE(DATE_FORMAT(g.dob, '%d/%m/%Y'), '') AS Birthday,
            COALESCE(NULLIF(g.address, ''), CONCAT_WS(', ', NULLIF(g.ward, ''), NULLIF(g.district, ''), NULLIF(g.province, '')), '') AS Address,
            COALESCE(g.occupation, '') AS NgheNghiep,
            COALESCE(br.room_number, '') AS NumOfRoom,
            COALESCE(br.rate, 0) AS Rate,
            COALESCE(br.ActutalNumOfDays, 0) AS ActualNumOfDays,
            COALESCE(br.NumOfDays, 0) AS NumOfDays,
            COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date) AS ArrDateRaw,
            COALESCE(brg.actual_checkout_date, br.CheckoutDate, br.departure_date) AS DepDateRaw,
            COALESCE(TIME_FORMAT(COALESCE(brg.actual_arrival_time, br.arrival_time), '%H:%i'), '') AS ArrivalTime,
            COALESCE(TIME_FORMAT(COALESCE(brg.actual_checkout_time, br.CheckoutTime, br.departure_time), '%H:%i'), '') AS OpenTimeDi,
            UPPER(COALESCE(n.nationality_id, g.nationality_code, '')) AS NatUpper,
            COALESCE(NULLIF(g.passport_number, ''), NULLIF(g.id_number, ''), '') AS PassPort,
            CONCAT_WS(' - ', COALESCE(NULLIF(g.passport_number, ''), NULLIF(g.id_number, '')),
                CASE WHEN NULLIF(g.passport_number, '') IS NULL AND NULLIF(g.id_number, '') IS NOT NULL
                     THEN DATE_FORMAT(g.id_issue_date, '%d/%m/%Y') END) AS IdentityDocument,
            COALESCE(NULLIF(g.id_type, ''), IF(NULLIF(g.passport_number, '') IS NOT NULL, 'Hộ chiếu', 'CCCD')) AS KindOfPaper,
            COALESCE(NULLIF(TRIM(n.nationality_id), ''), NULLIF(TRIM(g.nationality_code), ''), '---') AS Nationality,
            COALESCE(NULLIF(TRIM(n.nationality_name), ''), NULLIF(TRIM(n.nationality_name_en), ''), 'Chưa xác định') AS FirstNameNationality,
            COALESCE(NULLIF(TRIM(n.nationality_code), ''), NULLIF(CONCAT_WS(' - ', NULLIF(TRIM(n.nationality_id), ''), NULLIF(TRIM(n.nationality_name_en), '')), ''), 'Unindentified') AS NationalityCode,
            COALESCE(g.visa_no, '') AS Visa,
            COALESCE(NULLIF(g.entry_purpose, ''), 'DL') AS PurposeId,
            IF(g.entry_date IS NOT NULL, DATE_FORMAT(g.entry_date, '%d/%m/%Y'), '') AS EntryDate,
            COALESCE(g.border_gate, '') AS BorderGate,
            IF(g.visa_expiry_date IS NOT NULL, DATE_FORMAT(g.visa_expiry_date, '%d/%m/%Y'), '') AS ExitDate,
            COALESCE(g.province, '') AS Tinh,
            COALESCE(br.status, 0) AS Status,
            COALESCE(r.orders, 999999) AS Orders,
            COALESCE(NULLIF(g.entry_purpose, ''), 'Du lịch') AS lydoluutru,
            IF(g.temp_residence_to IS NOT NULL, DATE_FORMAT(g.temp_residence_to, '%d/%m/%Y'), '') AS TemporaryStayUntil,
            IF(NULLIF(g.passport_number, '') IS NOT NULL, 'Passport', COALESCE(g.id_type, 'ID Card')) AS KindOfPaperId,
            CAST(CONCAT('A-', brg.id) AS CHAR(64)) AS sort_key
        FROM booking_room_guests brg
        INNER JOIN booking_rooms br ON br.id = brg.booking_room_id AND br.deleted_at IS NULL
        INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL AND b.status NOT IN (3, 4)
        INNER JOIN guests g ON g.id = brg.guest_id
        LEFT JOIN registration_statuses rs ON (rs.id = b.registration_status_id OR rs.booking_status_id = b.registration_status_id)
        LEFT JOIN rooms r ON r.room_number = br.room_number
        LEFT JOIN nationalities n ON NULLIF(TRIM(g.nationality_code), '') IS NOT NULL
          AND n.id = (
            SELECT n2.id FROM nationalities n2
            WHERE n2.nationality_id = g.nationality_code OR n2.nationality_code = g.nationality_code
            ORDER BY (n2.nationality_id = g.nationality_code) DESC, n2.id
            LIMIT 1
        )
        LEFT JOIN hotel_settings hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings hs0)
        WHERE COALESCE(rs.is_availability, 1) = 1
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
          AND COALESCE(br.status, 0) IN (1, 2, 100)
          AND COALESCE(brg.status, br.status, 0) IN (0, 1, 2, 100)
          AND NOT EXISTS (
              SELECT 1 FROM booking_rooms cp
              WHERE cp.move_room = br.id
                AND cp.deleted_at IS NULL
                AND DATE(cp.arrival_date) <> DATE(br.arrival_date)
          )
          AND (
              DATE(COALESCE(brg.actual_checkout_date, br.CheckoutDate, br.departure_date))
                  <> DATE(COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date))
              OR COALESCE(brg.status, br.status, 0) <> 100
          )
          AND DATE(COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date)) BETWEEN v_from AND v_to
          AND (COALESCE(p_room_number, '') = '' OR br.room_number = p_room_number)

        UNION ALL

        SELECT
            br.id AS Ma,
            bc.id AS CustomerId,
            b.id AS BookingId,
            CONCAT(COALESCE(NULLIF(hs.prefix_booking_id, ''), 'BK'), b.id) AS BookingCode,
            TRIM(CONCAT_WS(' ', NULLIF(bc.title, ''), bc.full_name)) AS FullName,
            CASE
                WHEN REPLACE(LOWER(TRIM(COALESCE(bc.title, ''))), '.', '') IN ('mr', 'boy', 'inf', 'kid') THEN 'M'
                WHEN REPLACE(LOWER(TRIM(COALESCE(bc.title, ''))), '.', '') IN ('ms', 'mrs', 'miss', 'girl') THEN 'F'
                WHEN LOWER(TRIM(CAST(bc.gender AS CHAR))) IN ('1', '0', 'm', 'male', 'nam') THEN 'M'
                WHEN LOWER(TRIM(CAST(bc.gender AS CHAR))) IN ('2', 'f', 'female', 'nu', 'nữ') THEN 'F'
                ELSE 'O'
            END AS Gender,
            COALESCE(DATE_FORMAT(bc.dob, '%d/%m/%Y'), '') AS Birthday,
            COALESCE(NULLIF(bc.address, ''), CONCAT_WS(', ', NULLIF(bc.ward, ''), NULLIF(bc.district, ''), NULLIF(bc.province, '')), '') AS Address,
            '' AS NgheNghiep,
            COALESCE(br.room_number, '') AS NumOfRoom,
            COALESCE(br.rate, 0) AS Rate,
            COALESCE(br.ActutalNumOfDays, 0) AS ActualNumOfDays,
            COALESCE(br.NumOfDays, 0) AS NumOfDays,
            COALESCE(brc.actual_arrival_date, br.actual_arrival_date, br.arrival_date) AS ArrDateRaw,
            COALESCE(brc.actual_checkout_date, br.CheckoutDate, br.departure_date) AS DepDateRaw,
            COALESCE(TIME_FORMAT(COALESCE(brc.actual_arrival_time, br.arrival_time), '%H:%i'), '') AS ArrivalTime,
            COALESCE(TIME_FORMAT(COALESCE(brc.actual_checkout_time, br.CheckoutTime, br.departure_time), '%H:%i'), '') AS OpenTimeDi,
            UPPER(COALESCE(n.nationality_id, bc.nationality_code, '')) AS NatUpper,
            COALESCE(NULLIF(bc.passport_number, ''), NULLIF(bc.id_number, ''), '') AS PassPort,
            CONCAT_WS(' - ', COALESCE(NULLIF(bc.passport_number, ''), NULLIF(bc.id_number, '')),
                CASE WHEN NULLIF(bc.passport_number, '') IS NULL AND NULLIF(bc.id_number, '') IS NOT NULL
                     THEN DATE_FORMAT(bc.id_issue_date, '%d/%m/%Y') END) AS IdentityDocument,
            COALESCE(NULLIF(bc.id_type, ''), IF(NULLIF(bc.passport_number, '') IS NOT NULL, 'Hộ chiếu', 'CCCD')) AS KindOfPaper,
            COALESCE(NULLIF(TRIM(n.nationality_id), ''), NULLIF(TRIM(bc.nationality_code), ''), '---') AS Nationality,
            COALESCE(NULLIF(TRIM(n.nationality_name), ''), NULLIF(TRIM(n.nationality_name_en), ''), 'Chưa xác định') AS FirstNameNationality,
            COALESCE(NULLIF(TRIM(n.nationality_code), ''), NULLIF(CONCAT_WS(' - ', NULLIF(TRIM(n.nationality_id), ''), NULLIF(TRIM(n.nationality_name_en), '')), ''), 'Unindentified') AS NationalityCode,
            COALESCE(bc.visa_no, '') AS Visa,
            COALESCE(NULLIF(bc.entry_purpose, ''), 'DL') AS PurposeId,
            IF(bc.entry_date IS NOT NULL, DATE_FORMAT(bc.entry_date, '%d/%m/%Y'), '') AS EntryDate,
            COALESCE(bc.border_gate, '') AS BorderGate,
            IF(bc.visa_expiry_date IS NOT NULL, DATE_FORMAT(bc.visa_expiry_date, '%d/%m/%Y'), '') AS ExitDate,
            COALESCE(bc.province, '') AS Tinh,
            COALESCE(br.status, 0) AS Status,
            COALESCE(r.orders, 999999) AS Orders,
            COALESCE(NULLIF(bc.entry_purpose, ''), 'Du lịch') AS lydoluutru,
            IF(bc.temp_residence_to IS NOT NULL, DATE_FORMAT(bc.temp_residence_to, '%d/%m/%Y'), '') AS TemporaryStayUntil,
            IF(NULLIF(bc.passport_number, '') IS NOT NULL, 'Passport', COALESCE(bc.id_type, 'ID Card')) AS KindOfPaperId,
            CAST(CONCAT('C-', brc.id) AS CHAR(64)) AS sort_key
        FROM booking_room_children brc
        INNER JOIN booking_rooms br ON br.id = brc.booking_room_id AND br.deleted_at IS NULL
        INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL AND b.status NOT IN (3, 4)
        INNER JOIN booking_children bc ON bc.id = brc.booking_child_id
        LEFT JOIN registration_statuses rs ON (rs.id = b.registration_status_id OR rs.booking_status_id = b.registration_status_id)
        LEFT JOIN rooms r ON r.room_number = br.room_number
        LEFT JOIN nationalities n ON NULLIF(TRIM(bc.nationality_code), '') IS NOT NULL
          AND n.id = (
            SELECT n2.id FROM nationalities n2
            WHERE n2.nationality_id = bc.nationality_code OR n2.nationality_code = bc.nationality_code
            ORDER BY (n2.nationality_id = bc.nationality_code) DESC, n2.id
            LIMIT 1
        )
        LEFT JOIN hotel_settings hs ON hs.id = (SELECT MIN(hs0.id) FROM hotel_settings hs0)
        WHERE COALESCE(rs.is_availability, 1) = 1
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
          AND COALESCE(br.status, 0) IN (1, 2, 100)
          AND COALESCE(brc.status, br.status, 0) IN (0, 1, 2, 100)
          AND NOT EXISTS (
              SELECT 1 FROM booking_rooms cp
              WHERE cp.move_room = br.id
                AND cp.deleted_at IS NULL
                AND DATE(cp.arrival_date) <> DATE(br.arrival_date)
          )
          AND (
              DATE(COALESCE(brc.actual_checkout_date, br.CheckoutDate, br.departure_date))
                  <> DATE(COALESCE(brc.actual_arrival_date, br.actual_arrival_date, br.arrival_date))
              OR COALESCE(brc.status, br.status, 0) <> 100
          )
          AND DATE(COALESCE(brc.actual_arrival_date, br.actual_arrival_date, br.arrival_date)) BETWEEN v_from AND v_to
          AND (COALESCE(p_room_number, '') = '' OR br.room_number = p_room_number)
    )
    SELECT
        ROW_NUMBER() OVER (ORDER BY Orders, NumOfRoom, ArrDateRaw, sort_key) AS STT,
        Ma,
        CustomerId,
        BookingId,
        BookingCode,
        FullName,
        Gender,
        Birthday,
        CASE WHEN Gender = 'M' THEN Birthday ELSE '' END AS MaleBirthday,
        CASE WHEN Gender = 'F' THEN Birthday ELSE '' END AS FemaleBirthday,
        CASE WHEN NatUpper IN ('VNM', 'VN') THEN 'C' ELSE 'D' END AS XDNS,
        Address,
        NgheNghiep,
        NumOfRoom,
        Rate,
        ActualNumOfDays,
        NumOfDays,
        DATE_FORMAT(ArrDateRaw, '%d/%m/%Y') AS ArrivalDate,
        DATE_FORMAT(DepDateRaw, '%d/%m/%Y') AS DepartureDate,
        ArrivalTime,
        OpenTimeDi,
        CONCAT_WS(' ', NULLIF(ArrivalTime, ''), DATE_FORMAT(ArrDateRaw, '%d/%m/%Y')) AS ArrivalStamp,
        CONCAT_WS(' ', NULLIF(OpenTimeDi, ''), DATE_FORMAT(DepDateRaw, '%d/%m/%Y')) AS DepartureStamp,
        IF(NatUpper IN ('VNM', 'VN'), '1', '0') AS VN,
        PassPort,
        IdentityDocument,
        '' AS NotificationContact, '' AS NotificationRecipient, '' AS RegistrationRemarks,
        KindOfPaper,
        Nationality,
        FirstNameNationality,
        NationalityCode,
        Visa,
        PurposeId,
        EntryDate,
        BorderGate,
        ExitDate,
        Tinh,
        Status,
        Orders,
        lydoluutru,
        TemporaryStayUntil,
        KindOfPaperId
    FROM raw_dk14
    WHERE (
        COALESCE(NULLIF(UPPER(p_status_mode), ''), 'ALL') = 'ALL'
        OR (UPPER(p_status_mode) = 'INHOUSE' AND Status = 1)
        OR (UPPER(p_status_mode) = 'CHECKEDOUT' AND Status = 2)
    )
      AND (
        COALESCE(NULLIF(UPPER(p_nationality_scope), ''), 'ALL') = 'ALL'
        OR (UPPER(p_nationality_scope) = 'FOREIGN' AND NatUpper NOT IN ('VNM', 'VN'))
        OR (UPPER(p_nationality_scope) = 'VN' AND NatUpper IN ('VNM', 'VN'))
      )
    ORDER BY STT;
SQL;

        return [[$old, $new]];
    }

    private function dk13Patches(): array
    {
        $old = <<<'SQL'
    WITH base_guests AS (
        SELECT
            DATE(COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date)) AS stay_arr,
            COALESCE(NULLIF(TRIM(n.nationality_id), ''), NULLIF(TRIM(g.nationality_code), ''), '---') AS nat_id,
            COALESCE(
                NULLIF(TRIM(n.nationality_code), ''),
                NULLIF(CONCAT_WS(' - ', NULLIF(TRIM(n.nationality_id), ''), NULLIF(TRIM(n.nationality_name_en), '')), ''),
                'Unindentified'
            ) AS nat_display,
            COALESCE(NULLIF(TRIM(g.passport_number), ''), NULLIF(TRIM(g.id_number), ''), '') AS doc_no
        FROM booking_room_guests brg
        INNER JOIN booking_rooms br ON br.id = brg.booking_room_id AND br.deleted_at IS NULL
        INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL AND b.status NOT IN (3, 4)
        INNER JOIN guests g ON g.id = brg.guest_id
        LEFT JOIN registration_statuses rs ON (rs.id = b.registration_status_id OR rs.booking_status_id = b.registration_status_id)
        LEFT JOIN rooms r ON r.room_number = br.room_number
        LEFT JOIN nationalities n ON NULLIF(TRIM(g.nationality_code), '') IS NOT NULL
          AND n.id = (
            SELECT n2.id FROM nationalities n2
            WHERE n2.nationality_id = g.nationality_code OR n2.nationality_code = g.nationality_code
            ORDER BY (n2.nationality_id = g.nationality_code) DESC, n2.id
            LIMIT 1
        )
        WHERE COALESCE(rs.is_availability, 1) = 1
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
          AND COALESCE(br.status, 0) IN (0, 1, 2)
          AND COALESCE(brg.status, br.status, 0) IN (0, 1, 2, 100)
          AND COALESCE(NULLIF(TRIM(br.move_room), ''), '0') = '0'
          AND (
              DATE(COALESCE(brg.actual_checkout_date, br.CheckoutDate, br.departure_date))
                  <> DATE(COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date))
              OR COALESCE(brg.status, br.status, 0) <> 100
          )
          AND (
              (DATE(COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date)) BETWEEN v_from AND v_to)
              OR (DATE(COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date)) BETWEEN v_cmp_from AND v_cmp_to)
          )
    ),
SQL;

        $new = <<<'SQL'
    WITH base_guests AS (
        SELECT
            DATE(COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date)) AS stay_arr,
            COALESCE(NULLIF(TRIM(n.nationality_id), ''), NULLIF(TRIM(g.nationality_code), ''), '---') AS nat_id,
            COALESCE(
                NULLIF(TRIM(n.nationality_code), ''),
                NULLIF(CONCAT_WS(' - ', NULLIF(TRIM(n.nationality_id), ''), NULLIF(TRIM(n.nationality_name_en), '')), ''),
                'Unindentified'
            ) AS nat_display,
            COALESCE(NULLIF(TRIM(g.passport_number), ''), NULLIF(TRIM(g.id_number), ''), '') AS doc_no
        FROM booking_room_guests brg
        INNER JOIN booking_rooms br ON br.id = brg.booking_room_id AND br.deleted_at IS NULL
        INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL AND b.status NOT IN (3, 4)
        INNER JOIN guests g ON g.id = brg.guest_id
        LEFT JOIN registration_statuses rs ON (rs.id = b.registration_status_id OR rs.booking_status_id = b.registration_status_id)
        LEFT JOIN rooms r ON r.room_number = br.room_number
        LEFT JOIN nationalities n ON NULLIF(TRIM(g.nationality_code), '') IS NOT NULL
          AND n.id = (
            SELECT n2.id FROM nationalities n2
            WHERE n2.nationality_id = g.nationality_code OR n2.nationality_code = g.nationality_code
            ORDER BY (n2.nationality_id = g.nationality_code) DESC, n2.id
            LIMIT 1
        )
        WHERE COALESCE(rs.is_availability, 1) = 1
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
          AND COALESCE(br.status, 0) IN (1, 2, 100)
          AND COALESCE(brg.status, br.status, 0) IN (0, 1, 2, 100)
          AND NOT EXISTS (
              SELECT 1 FROM booking_rooms cp
              WHERE cp.move_room = br.id
                AND cp.deleted_at IS NULL
                AND DATE(cp.arrival_date) <> DATE(br.arrival_date)
          )
          AND (
              DATE(COALESCE(brg.actual_checkout_date, br.CheckoutDate, br.departure_date))
                  <> DATE(COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date))
              OR COALESCE(brg.status, br.status, 0) <> 100
          )
          AND (
              (DATE(COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date)) BETWEEN v_from AND v_to)
              OR (DATE(COALESCE(brg.actual_arrival_date, br.actual_arrival_date, br.arrival_date)) BETWEEN v_cmp_from AND v_cmp_to)
          )

        UNION ALL

        SELECT
            DATE(COALESCE(brc.actual_arrival_date, br.actual_arrival_date, br.arrival_date)) AS stay_arr,
            COALESCE(NULLIF(TRIM(n.nationality_id), ''), NULLIF(TRIM(bc.nationality_code), ''), '---') AS nat_id,
            COALESCE(
                NULLIF(TRIM(n.nationality_code), ''),
                NULLIF(CONCAT_WS(' - ', NULLIF(TRIM(n.nationality_id), ''), NULLIF(TRIM(n.nationality_name_en), '')), ''),
                'Unindentified'
            ) AS nat_display,
            COALESCE(NULLIF(TRIM(bc.passport_number), ''), NULLIF(TRIM(bc.id_number), ''), '') AS doc_no
        FROM booking_room_children brc
        INNER JOIN booking_rooms br ON br.id = brc.booking_room_id AND br.deleted_at IS NULL
        INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL AND b.status NOT IN (3, 4)
        INNER JOIN booking_children bc ON bc.id = brc.booking_child_id
        LEFT JOIN registration_statuses rs ON (rs.id = b.registration_status_id OR rs.booking_status_id = b.registration_status_id)
        LEFT JOIN rooms r ON r.room_number = br.room_number
        LEFT JOIN nationalities n ON NULLIF(TRIM(bc.nationality_code), '') IS NOT NULL
          AND n.id = (
            SELECT n2.id FROM nationalities n2
            WHERE n2.nationality_id = bc.nationality_code OR n2.nationality_code = bc.nationality_code
            ORDER BY (n2.nationality_id = bc.nationality_code) DESC, n2.id
            LIMIT 1
        )
        WHERE COALESCE(rs.is_availability, 1) = 1
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
          AND COALESCE(br.status, 0) IN (1, 2, 100)
          AND COALESCE(brc.status, br.status, 0) IN (0, 1, 2, 100)
          AND NOT EXISTS (
              SELECT 1 FROM booking_rooms cp
              WHERE cp.move_room = br.id
                AND cp.deleted_at IS NULL
                AND DATE(cp.arrival_date) <> DATE(br.arrival_date)
          )
          AND (
              DATE(COALESCE(brc.actual_checkout_date, br.CheckoutDate, br.departure_date))
                  <> DATE(COALESCE(brc.actual_arrival_date, br.actual_arrival_date, br.arrival_date))
              OR COALESCE(brc.status, br.status, 0) <> 100
          )
          AND (
              (DATE(COALESCE(brc.actual_arrival_date, br.actual_arrival_date, br.arrival_date)) BETWEEN v_from AND v_to)
              OR (DATE(COALESCE(brc.actual_arrival_date, br.actual_arrival_date, br.arrival_date)) BETWEEN v_cmp_from AND v_cmp_to)
          )
    ),
SQL;

        return [[$old, $new]];
    }

    private function bookingLogPatches(): array
    {
        return [
            [
                <<<'SQL'
      AND b.booking_date >= v_start
      AND b.booking_date < DATE_ADD(v_end, INTERVAL 1 DAY)
      AND (v_market = 0 OR COALESCE(b.market_id, 0) = v_market OR b.company_id IS NOT NULL)
      AND (v_status = 0 OR COALESCE(b.registration_status_id, 0) = v_status);
SQL,
                <<<'SQL'
      AND b.booking_date >= v_start
      AND b.booking_date < DATE_ADD(v_end, INTERVAL 1 DAY);
SQL,
            ],
            [
                <<<'SQL'
    CREATE TEMPORARY TABLE tmp_bklog_rm (
        rental_room_id VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL PRIMARY KEY,
        rm_total DECIMAL(18, 2) NOT NULL DEFAULT 0.00
    );

    INSERT INTO tmp_bklog_rm (rental_room_id, rm_total)
    SELECT
        t.rental_room_id,
        SUM(t.amt) AS rm_total
    FROM (
        SELECT
            COALESCE(NULLIF(TRIM(sb.RentalRoomId2), ''), NULLIF(TRIM(sb.RentalRoomId1), '')) AS rental_room_id,
            COALESCE(sb.Amount, 0) AS amt
        FROM service_bills sb
        INNER JOIN room_night_bills rnb ON rnb.bill_id = sb.Ma AND rnb.is_room_night = 1
        WHERE COALESCE(sb.Edit, 0) = 0
          AND COALESCE(sb.Status, 1) <> 3
          AND sb.ServiceId = 'RM'
          AND COALESCE(NULLIF(TRIM(sb.RentalRoomId2), ''), NULLIF(TRIM(sb.RentalRoomId1), '')) IS NOT NULL
          AND rnb.date BETWEEN v_min_stay AND v_max_stay
    ) t
    INNER JOIN tmp_bklog_cand cnd ON cnd.rental_room_id = t.rental_room_id
    GROUP BY t.rental_room_id;
SQL,
                <<<'SQL'
    CREATE TEMPORARY TABLE tmp_bklog_rm (
        rental_room_id VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL PRIMARY KEY,
        rm_total DECIMAL(18, 2) NOT NULL DEFAULT 0.00,
        posted_nights INT NOT NULL DEFAULT 0
    );

    INSERT INTO tmp_bklog_rm (rental_room_id, rm_total, posted_nights)
    SELECT
        t.rental_room_id,
        SUM(t.amt) AS rm_total,
        COUNT(DISTINCT t.stay_dt) AS posted_nights
    FROM (
        SELECT
            COALESCE(NULLIF(TRIM(sb.RentalRoomId1), ''), NULLIF(TRIM(sb.RentalRoomId2), '')) AS rental_room_id,
            DATE(COALESCE(rnb.date, sb.Date)) AS stay_dt,
            COALESCE(sb.Amount, 0) AS amt
        FROM service_bills sb
        INNER JOIN room_night_bills rnb ON rnb.bill_id = sb.Ma AND rnb.is_room_night = 1
        WHERE COALESCE(sb.Edit, 0) = 0
          AND COALESCE(sb.Status, 1) <> 3
          AND sb.ServiceId = 'RM'
          AND COALESCE(NULLIF(TRIM(sb.RentalRoomId1), ''), NULLIF(TRIM(sb.RentalRoomId2), '')) IS NOT NULL
          AND rnb.date BETWEEN v_min_stay AND v_max_stay
    ) t
    INNER JOIN tmp_bklog_cand cnd ON cnd.rental_room_id = t.rental_room_id
    GROUP BY t.rental_room_id;
SQL,
            ],
            [
                <<<'SQL'
        breakfast INT NOT NULL,
        bk_status_id INT NOT NULL
    );
SQL,
                <<<'SQL'
        breakfast INT NOT NULL,
        bk_status_id INT NOT NULL,
        rs_id INT NOT NULL,
        rs_booking_status_id INT NOT NULL
    );
SQL,
            ],
            [
                <<<'SQL'
        COALESCE(
            rm.rm_total,
            CASE
                WHEN br.status = 3 THEN COALESCE(br.rate, 0) * GREATEST(COALESCE(br.NumOfDays, 1), 1)
                ELSE COALESCE(br.rate, 0) * GREATEST(COALESCE(br.ActutalNumOfDays, br.NumOfDays, 1), 1)
            END
        ) AS rev,
        CASE
            WHEN COALESCE(br.ActutalNumOfDays, 0) = 0 THEN COALESCE(
                rm.rm_total,
                CASE
                    WHEN br.status = 3 THEN COALESCE(br.rate, 0) * GREATEST(COALESCE(br.NumOfDays, 1), 1)
                    ELSE COALESCE(br.rate, 0)
                END
            )
            ELSE ROUND(
                COALESCE(
                    rm.rm_total,
                    CASE
                        WHEN br.status = 3 THEN COALESCE(br.rate, 0) * GREATEST(COALESCE(br.NumOfDays, 1), 1)
                        ELSE COALESCE(br.rate, 0) * GREATEST(COALESCE(br.ActutalNumOfDays, br.NumOfDays, 1), 1)
                    END
                ) / br.ActutalNumOfDays,
                2
            )
        END AS arr,
        COALESCE(hs.division, '') AS division,
        DATE(b.booking_date) AS bk_date,
        COALESCE(rc.code, rc.name, '') AS rt_code,
        COALESCE(rc.orders, 999999) AS rt_order,
        COALESCE(orc.code, rc.code, orc.name, rc.name, '') AS ort_code,
        COALESCE(orc.orders, rc.orders, 999999) AS ort_order,
        COALESCE(br.breakfast, 0) AS breakfast,
        COALESCE(b.registration_status_id, 0) AS bk_status_id
    FROM tmp_bklog_cand cnd
    INNER JOIN booking_rooms br ON br.id = cnd.rental_room_id AND br.deleted_at IS NULL
    INNER JOIN bookings b ON b.id = cnd.booking_id AND b.deleted_at IS NULL
    LEFT JOIN companies c ON c.id = b.company_id
    LEFT JOIN room_classes rc ON rc.id = br.room_class_id
    LEFT JOIN room_classes orc ON orc.id = COALESCE(br.original_room_class_id, br.room_class_id)
SQL,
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
        COALESCE(hs.division, '') AS division,
        DATE(b.booking_date) AS bk_date,
        COALESCE(rc.code, rc.name, '') AS rt_code,
        COALESCE(rc.orders, 999999) AS rt_order,
        COALESCE(orc.code, rc.code, orc.name, rc.name, '') AS ort_code,
        COALESCE(orc.orders, rc.orders, 999999) AS ort_order,
        COALESCE(br.breakfast, 0) AS breakfast,
        COALESCE(b.registration_status_id, 0) AS bk_status_id,
        COALESCE(rs.id, 0) AS rs_id,
        COALESCE(rs.booking_status_id, 0) AS rs_booking_status_id
    FROM tmp_bklog_cand cnd
    INNER JOIN booking_rooms br ON br.id = cnd.rental_room_id AND br.deleted_at IS NULL
    INNER JOIN bookings b ON b.id = cnd.booking_id AND b.deleted_at IS NULL
    LEFT JOIN companies c ON c.id = b.company_id
    LEFT JOIN room_classes rc ON rc.id = br.room_class_id
    LEFT JOIN room_classes orc ON orc.id = COALESCE(
        CASE
            WHEN TRIM(COALESCE(br.original_room_class_id, '')) REGEXP '^[0-9]+(-[0-9]+)?$'
                THEN CAST(SUBSTRING_INDEX(TRIM(br.original_room_class_id), '-', 1) AS UNSIGNED)
            ELSE NULL
        END,
        br.room_class_id
    )
SQL,
            ],
            [
                '      AND (v_status = 0 OR r.bk_status_id = v_status)',
                '      AND (v_status = 0 OR r.bk_status_id = v_status OR r.rs_id = v_status OR r.rs_booking_status_id = v_status)',
            ],
        ];
    }

    private function starletPatches(): array
    {
        return [
            [
                <<<'SQL'
    WHERE COALESCE(rl.is_active, 1) = 1
      AND COALESCE(rl.status, '1') <> '2'
    GROUP BY d.dt;
SQL,
                <<<'SQL'
    WHERE COALESCE(rl.status, '1') IN ('1', '2')
      AND NOT (
          COALESCE(rl.status, '1') = '2'
          AND d.dt <= v_system_date
          AND d.dt = DATE(rl.end_date)
          AND TIME(rl.end_date) < COALESCE(
              (SELECT CAST(NULLIF(TRIM(value), '') AS TIME) FROM hotel_configs WHERE name = 'FrmOOO_DefineLockByTime' LIMIT 1),
              '00:00:00'
          )
      )
    GROUP BY d.dt;
SQL,
            ],
            [
                <<<'SQL'
    CREATE TEMPORARY TABLE tmp_st_posted (
        dt DATE NOT NULL,
        rental_room_id VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
        booking_status_id INT NOT NULL,
        rate_code VARCHAR(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
        rm_amt DECIMAL(18, 2) NOT NULL DEFAULT 0.00,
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
        SUM(COALESCE(sb.Amount, 0)) AS rm_amt,
        SUM(COALESCE(rnb.breakfast_amount, 0)) AS bf_amt,
        COALESCE(MAX(rnb.adult), MAX(br.adults), 0) AS adults,
        COALESCE(MAX(rnb.child), MAX(br.children_qty), 0) AS children,
        COALESCE(MAX(rnb.extra_bed), MAX(br.extra_bed_qty), 0) AS extra_bed
    FROM service_bills sb
    INNER JOIN room_night_bills rnb ON rnb.bill_id = sb.Ma AND rnb.is_room_night = 1
    INNER JOIN booking_rooms br ON br.id = COALESCE(NULLIF(TRIM(sb.RentalRoomId2), ''), NULLIF(TRIM(sb.RentalRoomId1), ''))
      AND br.deleted_at IS NULL
    INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL
    LEFT JOIN registration_statuses rs ON (rs.booking_status_id = b.registration_status_id OR rs.id = b.registration_status_id)
    LEFT JOIN rooms r ON r.room_number = br.room_number
    WHERE COALESCE(sb.Edit, 0) = 0
      AND COALESCE(sb.Status, 1) <> 3
      AND sb.ServiceId = 'RM'
      AND DATE(COALESCE(rnb.date, sb.Date)) BETWEEN v_from AND LEAST(v_to, DATE_SUB(v_system_date, INTERVAL 1 DAY))
      AND COALESCE(rs.is_availability, 1) = 1
      AND COALESCE(r.is_internal, 0) = 0
      AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
      AND (v_area = '' OR COALESCE(r.area, '') = v_area)
    GROUP BY DATE(COALESCE(rnb.date, sb.Date)), br.id, COALESCE(b.registration_status_id, 0);

    CREATE TEMPORARY TABLE tmp_st_posted_rev (
        dt DATE NOT NULL PRIMARY KEY,
        rev_all DECIMAL(18, 2) NOT NULL DEFAULT 0.00
    );
    INSERT INTO tmp_st_posted_rev (dt, rev_all)
    SELECT
        DATE(COALESCE(rnb.date, sb.Date)) AS dt,
        SUM(COALESCE(sb.Amount, 0)) AS rev_all
    FROM service_bills sb
    LEFT JOIN room_night_bills rnb ON rnb.bill_id = sb.Ma
    LEFT JOIN booking_rooms br ON br.id = COALESCE(NULLIF(TRIM(sb.RentalRoomId2), ''), NULLIF(TRIM(sb.RentalRoomId1), ''))
    LEFT JOIN rooms r ON r.room_number = br.room_number
    WHERE COALESCE(sb.Edit, 0) = 0
      AND COALESCE(sb.Status, 1) <> 3
      AND FIND_IN_SET(sb.ServiceId, REPLACE(v_rev_services, ' ', '')) > 0
      AND DATE(COALESCE(rnb.date, sb.Date)) BETWEEN v_from AND LEAST(v_to, DATE_SUB(v_system_date, INTERVAL 1 DAY))
      AND (v_area = '' OR br.id IS NULL OR COALESCE(r.area, '') = v_area)
    GROUP BY DATE(COALESCE(rnb.date, sb.Date));

    CREATE TEMPORARY TABLE tmp_st_future (
        dt DATE NOT NULL,
        rental_room_id VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
        booking_status_id INT NOT NULL,
        rate_code VARCHAR(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
        rm_amt DECIMAL(18, 2) NOT NULL DEFAULT 0.00,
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
        COALESCE(br.rate, 0) AS rm_amt,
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
          (d.dt >= DATE(br.arrival_date) AND d.dt < DATE(br.departure_date))
          OR (DATE(br.arrival_date) = DATE(br.departure_date) AND d.dt = DATE(br.arrival_date) AND COALESCE(br.is_day_use, 0) = 1)
      )
    INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL AND b.status NOT IN (3, 4)
    LEFT JOIN registration_statuses rs ON (rs.booking_status_id = b.registration_status_id OR rs.id = b.registration_status_id)
    LEFT JOIN rooms r ON r.room_number = br.room_number
    LEFT JOIN hotel_settings hs ON hs.id = (SELECT MIN(id) FROM hotel_settings)
    WHERE d.dt >= v_system_date AND COALESCE(rs.is_availability, 1) = 1
      AND COALESCE(r.is_internal, 0) = 0
      AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
      AND (v_area = '' OR COALESCE(r.area, '') = v_area);
SQL,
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

    CREATE TEMPORARY TABLE tmp_st_posted_rev (
        dt DATE NOT NULL PRIMARY KEY,
        rev_all DECIMAL(18, 2) NOT NULL DEFAULT 0.00
    );
    INSERT INTO tmp_st_posted_rev (dt, rev_all)
    SELECT
        DATE(COALESCE(rnb.date, sb.Date)) AS dt,
        SUM(COALESCE(sb.Amount, 0)) AS rev_all
    FROM service_bills sb
    LEFT JOIN room_night_bills rnb ON rnb.bill_id = sb.Ma
    LEFT JOIN booking_rooms br ON br.id = COALESCE(NULLIF(TRIM(sb.RentalRoomId1), ''), NULLIF(TRIM(sb.RentalRoomId2), ''))
    LEFT JOIN bookings b ON b.id = COALESCE(br.booking_id, sb.RegisterID2) AND b.deleted_at IS NULL
    LEFT JOIN registration_statuses rs ON (rs.booking_status_id = b.registration_status_id OR rs.id = b.registration_status_id)
    LEFT JOIN rooms r ON r.room_number = br.room_number
    WHERE COALESCE(sb.Edit, 0) = 0
      AND COALESCE(sb.Status, 1) <> 3
      AND FIND_IN_SET(sb.ServiceId, REPLACE(v_rev_services, ' ', '')) > 0
      AND DATE(COALESCE(rnb.date, sb.Date)) BETWEEN v_from AND v_to
      AND (DATE(COALESCE(rnb.date, sb.Date)) < v_system_date OR COALESCE(rs.is_availability, 1) = 1)
      AND (v_area = '' OR br.id IS NULL OR COALESCE(r.area, '') = v_area)
    GROUP BY DATE(COALESCE(rnb.date, sb.Date));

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
            ],
            [
                <<<'SQL'
            SUM(CASE WHEN v_inc_bf = 1 THEN rm_amt ELSE GREATEST(rm_amt - bf_amt, 0) END) AS rm_rev,
            SUM(bf_amt) AS bf_total
        FROM occ_combined
        GROUP BY dt
    ),
    daily AS (
        SELECT
            d.dt AS DateRaw,
            DATE_FORMAT(d.dt, '%d/%m/%Y') AS DateDisplay,
            COALESCE(snap.room_available + snap.ooo_room, v_total_rooms) AS TotalRooms,
            COALESCE(snap.ooo_room, l.ooo_cnt, 0) AS OutOfOrder,
            COALESCE(l.oos_cnt, 0) AS OutOfService,
            COALESCE(snap.room_available, GREATEST(v_total_rooms - COALESCE(l.ooo_cnt, 0), 0)) AS InventoryAvailable,
            COALESCE(o.occ_rooms, 0) AS OccRooms,
            COALESCE(o.hu_rooms, 0) AS HouseUse,
            COALESCE(o.comp_rooms, 0) AS Complimentary,
            GREATEST(COALESCE(o.occ_rooms, 0) - COALESCE(o.hu_rooms, 0) - COALESCE(o.comp_rooms, 0), 0) AS PaidOcc,
            COALESCE(o.def_rooms, 0) AS DefRooms,
            COALESCE(o.ten_rooms, 0) AS TenRooms,
            COALESCE(o.alm_rooms, 0) AS AlmRooms,
            COALESCE(ar.cnt, 0) AS ArrRooms,
            COALESCE(dp.cnt, 0) AS DepRooms,
            COALESCE(du.cnt, 0) AS DayUseRooms,
            COALESCE(ns.cnt, 0) AS NoShowRooms,
            COALESCE(cn.cnt, 0) AS CancelledRooms,
            COALESCE(o.extra_bed, 0) AS ExtraBed,
            COALESCE(o.adults, 0) AS Adults,
            COALESCE(o.children, 0) AS Children,
            COALESCE(o.adults, 0) + COALESCE(o.children, 0) AS TotalPax,
            CASE
                WHEN d.dt < v_system_date AND v_arr_inc_other = '1' THEN
                    GREATEST(COALESCE(pr.rev_all, o.rm_rev, 0) - IF(v_inc_bf = 0, COALESCE(o.bf_total, 0), 0), 0)
                ELSE COALESCE(o.rm_rev, 0)
            END AS RMRev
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
        LEFT JOIN occ_agg o ON o.dt = d.dt
        LEFT JOIN tmp_st_posted_rev pr ON pr.dt = d.dt
        LEFT JOIN tmp_st_arr ar ON ar.dt = d.dt
        LEFT JOIN tmp_st_dep dp ON dp.dt = d.dt
        LEFT JOIN tmp_st_dayuse du ON du.dt = d.dt
        LEFT JOIN tmp_st_ns ns ON ns.dt = d.dt
        LEFT JOIN tmp_st_cancel cn ON cn.dt = d.dt
    )
    SELECT
        DateRaw,
        DateDisplay,
        TotalRooms,
        OutOfOrder,
        OutOfService,
        InventoryAvailable,
        OccRooms,
        HouseUse,
        Complimentary,
        PaidOcc,
        ROUND(CASE WHEN InventoryAvailable = 0 THEN 0 ELSE OccRooms * 100.0 / InventoryAvailable END, 2) AS PercentOcc,
        ROUND(CASE WHEN InventoryAvailable = 0 THEN 0 ELSE PaidOcc * 100.0 / InventoryAvailable END, 2) AS PercentOccPaid,
        DefRooms,
        TenRooms,
        0 AS SeriRooms,
        AlmRooms,
        ArrRooms,
        DepRooms,
        DayUseRooms,
        NoShowRooms,
        CancelledRooms,
        ExtraBed,
        Adults,
        Children,
        TotalPax,
        ROUND(RMRev, 0) AS RMRev,
        ROUND(CASE WHEN (OccRooms - HouseUse) <= 0 THEN 0 ELSE RMRev / (OccRooms - HouseUse) END, 0) AS AvgRate,
        ROUND(CASE WHEN InventoryAvailable = 0 THEN 0 ELSE RMRev / InventoryAvailable END, 0) AS RevPAR,
        ROUND(CASE WHEN TotalPax = 0 THEN 0 ELSE OccRooms * 1.0 / TotalPax END, 2) AS ALOS
    FROM daily
SQL,
                <<<'SQL'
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
    daily AS (
        SELECT
            d.dt AS DateRaw,
            DATE_FORMAT(d.dt, '%d/%m/%Y') AS DateDisplay,
            COALESCE(snap.room_available + snap.ooo_room, v_total_rooms) AS TotalRooms,
            COALESCE(snap.ooo_room, l.ooo_cnt, 0) AS OutOfOrder,
            COALESCE(l.oos_cnt, 0) AS OutOfService,
            COALESCE(snap.room_available, GREATEST(v_total_rooms - COALESCE(l.ooo_cnt, 0), 0)) AS InventoryAvailable,
            COALESCE(o.occ_rooms, 0) AS OccRooms,
            COALESCE(o.hu_rooms, 0) AS HouseUse,
            COALESCE(o.comp_rooms, 0) AS Complimentary,
            GREATEST(COALESCE(o.occ_rooms, 0) - COALESCE(o.hu_rooms, 0) - COALESCE(o.comp_rooms, 0), 0) AS PaidOcc,
            COALESCE(o.def_rooms, 0) AS DefRooms,
            COALESCE(o.ten_rooms, 0) AS TenRooms,
            COALESCE(o.alm_rooms, 0) AS AlmRooms,
            COALESCE(ar.cnt, 0) AS ArrRooms,
            COALESCE(dp.cnt, 0) AS DepRooms,
            COALESCE(du.cnt, 0) AS DayUseRooms,
            COALESCE(ns.cnt, 0) AS NoShowRooms,
            COALESCE(cn.cnt, 0) AS CancelledRooms,
            COALESCE(o.extra_bed, 0) AS ExtraBed,
            COALESCE(o.adults, 0) AS Adults,
            COALESCE(o.children, 0) AS Children,
            COALESCE(NULLIF(px.guest_cnt, 0), COALESCE(o.adults, 0) + COALESCE(o.children, 0)) AS TotalPax,
            GREATEST(COALESCE(pr.rev_all, o.rm_rev, 0) - IF(v_inc_bf = 0, COALESCE(o.bf_total, 0), 0), 0) AS RoomRev,
            COALESCE(o.rm_only_rev, 0) AS RMRev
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
        LEFT JOIN occ_agg o ON o.dt = d.dt
        LEFT JOIN pax_agg px ON px.dt = d.dt
        LEFT JOIN tmp_st_posted_rev pr ON pr.dt = d.dt
        LEFT JOIN tmp_st_arr ar ON ar.dt = d.dt
        LEFT JOIN tmp_st_dep dp ON dp.dt = d.dt
        LEFT JOIN tmp_st_dayuse du ON du.dt = d.dt
        LEFT JOIN tmp_st_ns ns ON ns.dt = d.dt
        LEFT JOIN tmp_st_cancel cn ON cn.dt = d.dt
    )
    SELECT
        DateRaw,
        DateDisplay,
        TotalRooms,
        OutOfOrder,
        OutOfService,
        InventoryAvailable,
        OccRooms,
        HouseUse,
        Complimentary,
        PaidOcc,
        ROUND(CASE WHEN InventoryAvailable = 0 THEN 0 ELSE OccRooms * 100.0 / InventoryAvailable END, 2) AS PercentOcc,
        ROUND(CASE WHEN InventoryAvailable = 0 THEN 0 ELSE PaidOcc * 100.0 / InventoryAvailable END, 2) AS PercentOccPaid,
        DefRooms,
        TenRooms,
        0 AS SeriRooms,
        AlmRooms,
        ArrRooms,
        DepRooms,
        DayUseRooms,
        NoShowRooms,
        CancelledRooms,
        ExtraBed,
        Adults,
        Children,
        TotalPax,
        ROUND(RMRev, 0) AS RMRev,
        ROUND(RoomRev, 0) AS RoomRev,
        ROUND(CASE WHEN (OccRooms - HouseUse) <= 0 THEN 0 ELSE (CASE WHEN v_arr_inc_other = '1' THEN RoomRev ELSE RMRev END) / (OccRooms - HouseUse) END, 0) AS AvgRate,
        ROUND(CASE WHEN InventoryAvailable = 0 THEN 0 ELSE RoomRev / InventoryAvailable END, 0) AS RevPAR,
        ROUND(CASE WHEN TotalPax = 0 THEN 0 ELSE OccRooms * 1.0 / TotalPax END, 2) AS ALOS
    FROM daily
SQL,
            ],
        ];
    }

    private function syncParameterUiSchemas(Connection $db, bool $rollback): void
    {
        $update = function (string $code, callable $mutator) use ($db): void {
            $row = $db->table('report_definitions')->where('code', $code)->first();
            if (! $row || ! $row->parameter_ui_schema) {
                return;
            }
            $params = json_decode((string) $row->parameter_ui_schema, true);
            if (! is_array($params)) {
                return;
            }
            $updated = $mutator($params);
            $encoded = json_encode($updated, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            if ($encoded !== (string) $row->parameter_ui_schema) {
                $db->table('report_definitions')->where('id', $row->id)->update([
                    'parameter_ui_schema' => $encoded,
                    'updated_at' => now(),
                ]);
            }
        };

        $update('DEPOSITS_SALE', static function (array $params) use ($rollback): array {
            foreach ($params as $i => $param) {
                if (($param['name'] ?? null) === 'p_department') {
                    $params[$i]['default'] = $rollback ? 'MR' : '';
                }
            }
            return $params;
        });

        $update('SALES_INVOICES', static function (array $params) use ($rollback): array {
            foreach ($params as $i => $param) {
                if (($param['name'] ?? null) === 'p_sort_by') {
                    if ($rollback) {
                        $params[$i]['control'] = 'hidden';
                        unset($params[$i]['options']);
                    } else {
                        $params[$i]['control'] = 'select';
                        $params[$i]['options'] = [
                            ['value' => 'Date', 'label' => 'Ngày'],
                            ['value' => 'Room', 'label' => 'Phòng'],
                        ];
                    }
                } elseif (($param['name'] ?? null) === 'p_sort_type') {
                    if ($rollback) {
                        $params[$i]['control'] = 'hidden';
                        unset($params[$i]['options']);
                    } else {
                        $params[$i]['control'] = 'select';
                        $params[$i]['options'] = [
                            ['value' => 'ASC', 'label' => 'Tăng dần (ASC)'],
                            ['value' => 'DESC', 'label' => 'Giảm dần (DESC)'],
                        ];
                    }
                }
            }
            return $params;
        });

        $update('CANCELLED_INVOICES_PAYMENTS', static function (array $params) use ($rollback): array {
            foreach ($params as $i => $param) {
                if (($param['name'] ?? null) === 'p_service') {
                    if ($rollback) {
                        $params[$i]['options_source'] = 'hotel-services';
                        unset($params[$i]['visible_when']);
                    } else {
                        $params[$i]['options_source'] = 'revenue-detail-services';
                        $params[$i]['visible_when'] = ['parameter' => 'p_mode', 'equals' => 'BILL'];
                    }
                }
            }
            return $params;
        });

        foreach (['TOTAL_REVENUE', 'SERVICE_REVENUE_DETAIL'] as $reportCode) {
            $update($reportCode, static function (array $params) use ($rollback): array {
                foreach ($params as $i => $param) {
                    if (in_array($param['name'] ?? null, ['p_from_time', 'p_to_time'], true)) {
                        if ($rollback) {
                            unset($params[$i]['disabled_when']);
                        } else {
                            $params[$i]['disabled_when'] = ['parameter' => 'p_view_by_time', 'truthy' => false];
                        }
                    }
                }
                return $params;
            });
        }
    }

    private function syncAllTemplates(Connection $db, bool $rollback): void
    {
        $applyReplacements = function (string $code, array $htmlPairs, array $jsonPairs = [], array $cssPairs = []) use ($db, $rollback): void {
            foreach ($this->exclusiveTemplates($db, $code) as $tpl) {
                $html = (string) ($tpl->content_html ?? '');
                $json = (string) ($tpl->content_json ?? '');
                $css = (string) ($tpl->css ?? '');

                $replaceAll = static function (string $source, array $pairs) use ($rollback): string {
                    $ordered = $rollback ? array_reverse($pairs) : $pairs;
                    foreach ($ordered as [$old, $new]) {
                        $source = str_replace($rollback ? $new : $old, $rollback ? $old : $new, $source);
                    }
                    return $source;
                };

                $newHtml = $replaceAll($html, $htmlPairs);
                $newJson = $replaceAll($json, $jsonPairs);
                $newCss = $replaceAll($css, $cssPairs);

                if ($newHtml !== $html || $newJson !== $json || $newCss !== $css) {
                    $db->table('templates')->where('id', $tpl->id)->update([
                        'content_html' => $newHtml,
                        'content_json' => $newJson === '' ? $tpl->content_json : $newJson,
                        'css' => $newCss === '' ? $tpl->css : $newCss,
                        'updated_at' => now(),
                    ]);
                }
            }
        };

        $applyReplacements('DEPOSITS_SALE', [
            ['font-size: 9px', 'font-size: 12px'],
            ['font-size: 10px', 'font-size: 12px'],
            ['width: 12%; text-align: left;', 'width: 12%; text-align: center;'],
            ['width: 8%; text-align: right;', 'width: 8%; text-align: center;'],
            ['width: 28%; text-align: left;', 'width: 28%; text-align: center;'],
            ['width: 14%; text-align: right;', 'width: 14%; text-align: center;'],
            ['width: 20%; text-align: right;', 'width: 20%; text-align: center;'],
            ['>Mô tả</th>', '>Mô Tả</th>'],
            ['>Tổng Theo C.ty</td>', '>Tổng Theo Nhóm</td>'],
        ], [
            ['"fontSize":"9px"', '"fontSize":"12px"'],
            ['"fontSize":"10px"', '"fontSize":"12px"'],
            ['"header":"Tên Khách","value":"row.GuestInfo","width":"12%","align":"left","headerStyle":{"textAlign":"left"', '"header":"Tên Khách","value":"row.GuestInfo","width":"12%","align":"left","headerStyle":{"textAlign":"center"'],
            ['"header":"Tổng","value":"row.Amount","width":"8%","align":"right","format":"number","headerStyle":{"textAlign":"right"', '"header":"Tổng","value":"row.Amount","width":"8%","align":"right","format":"number","headerStyle":{"textAlign":"center"'],
            ['"header":"Mô tả","value":"row.Description","width":"28%","align":"left","headerStyle":{"textAlign":"left"', '"header":"Mô Tả","value":"row.Description","width":"28%","align":"left","headerStyle":{"textAlign":"center"'],
            ['"content":"Tổng Theo C.ty"', '"content":"Tổng Theo Nhóm"'],
        ], [
            ['font-size: 9px;', 'font-size: 12px;'],
            ['font-size: 10px;', 'font-size: 12px;'],
        ]);

        $applyReplacements('SALES_INVOICES', [
            ['font-size: 10px;', 'font-size: 12px;'],
            ['font-size: 9.5px;', 'font-size: 12px;'],
            ['<th style="text-align: right;">', '<th style="text-align: center;">'],
            ['<th style="text-align: left;">', '<th style="text-align: center;">'],
        ], [
            ['"fontSize":"10px"', '"fontSize":"12px"'],
            ['"fontSize":"9.5px"', '"fontSize":"12px"'],
        ], [
            ['font-size: 8.5px;', 'font-size: 12px;'],
            ['font-size: 9.5px;', 'font-size: 12px;'],
        ]);

        $applyReplacements('CANCELLED_INVOICES_PAYMENTS', [
            ['font-size: 9.5px;', 'font-size: 12px;'],
            ['font-size: 10px;', 'font-size: 12px;'],
        ], [
            ['"fontSize":"9.5px"', '"fontSize":"12px"'],
            ['"fontSize":"10px"', '"fontSize":"12px"'],
        ], [
            ['font-size: 9.5px;', 'font-size: 12px;'],
            ['font-size: 10px;', 'font-size: 12px;'],
        ]);

        $applyReplacements('DAILY_FRONTDESK', [
            ['<th>Số phòng<br>check in</th>', '<th>Số Phòng Check-in</th>'],
            ['<th>Số phòng<br>check out</th>', '<th>Số Phòng Check-out</th>'],
            ['<th>Số phòng<br>inhouse</th>', '<th>Số Phòng In-house</th>'],
            ['<th>Tổng số<br>phòng ở<br>trong ngày</th>', '<th>Tổng Số Phòng Ở Trong Ngày</th>'],
            ['<th>Số lượng<br>khách ăn<br>sáng ngày<br>hôm sau</th>', '<th>Số Khách Ăn Sáng Ngày Hôm Sau</th>'],
            ['<th>Số lượng<br>khách<br>không ăn<br>sáng ngày<br>hôm sau</th>', '<th>Số Khách Không Ăn Sáng Ngày Hôm Sau</th>'],
            ['<th>Ghi chú</th>', '<th>Ghi Chú</th>'],
            ['<th>Ý kiến phản hồi<br>khách hàng</th>', '<th>Ý Kiến Phản Hồi Khách Hàng</th>'],
        ], [
            ['"fontSize":"9.5px"', '"fontSize":"12px"'],
            ['"fontSize":"10px"', '"fontSize":"12px"'],
            ['"header":"Số phòng<br>check in"', '"header":"Số Phòng Check-in"'],
            ['"header":"Số phòng<br>check out"', '"header":"Số Phòng Check-out"'],
            ['"header":"Số phòng<br>inhouse"', '"header":"Số Phòng In-house"'],
            ['"header":"Tổng số<br>phòng ở<br>trong ngày"', '"header":"Tổng Số Phòng Ở Trong Ngày"'],
            ['"header":"Số lượng<br>khách ăn<br>sáng ngày<br>hôm sau"', '"header":"Số Khách Ăn Sáng Ngày Hôm Sau"'],
            ['"header":"Số lượng<br>khách<br>không ăn<br>sáng ngày<br>hôm sau"', '"header":"Số Khách Không Ăn Sáng Ngày Hôm Sau"'],
            ['"header":"Ghi chú"', '"header":"Ghi Chú"'],
            ['"header":"Ý kiến phản hồi<br>khách hàng"', '"header":"Ý Kiến Phản Hồi Khách Hàng"'],
        ], [
            ['font-size: 9.5px;', 'font-size: 12px;'],
            ['font-size: 10px;', 'font-size: 12px;'],
        ]);

        $applyReplacements('TOTAL_REVENUE', [
            ['<th>Thêm giường</th>', '<th>Thêm Giường</th>'],
            ['<th>Phụ thu thêm người</th>', '<th>Phụ Thu Thêm Người</th>'],
            ['<th>Phụ thu tiền phòng</th>', '<th>Phụ Thu Tiền Phòng</th>'],
            ['<th>Vé tham quan</th>', '<th>Vé Tham Quan</th>'],
            ['<th>DV đưa đón</th>', '<th>DV Đưa Đón</th>'],
            ['<th>DT khác</th>', '<th>DT Khác</th>'],
            ['<th>Giặt ủi</th>', '<th>Giặt Ủi</th>'],
            ['<th>Hàng đền bù</th>', '<th>Hàng Đền Bù</th>'],
            ['<th>Thức ăn</th>', '<th>Thức Ăn</th>'],
            ['<th>Đồ uống</th>', '<th>Đồ Uống</th>'],
            ['<th>Ăn sáng</th>', '<th>Ăn Sáng</th>'],
        ], [
            ['<th>Thêm giường<\/th>', '<th>Thêm Giường<\/th>'],
            ['<th>Phụ thu thêm người<\/th>', '<th>Phụ Thu Thêm Người<\/th>'],
            ['<th>Phụ thu tiền phòng<\/th>', '<th>Phụ Thu Tiền Phòng<\/th>'],
            ['<th>Vé tham quan<\/th>', '<th>Vé Tham Quan<\/th>'],
            ['<th>DV đưa đón<\/th>', '<th>DV Đưa Đón<\/th>'],
            ['<th>DT khác<\/th>', '<th>DT Khác<\/th>'],
            ['<th>Giặt ủi<\/th>', '<th>Giặt Ủi<\/th>'],
            ['<th>Hàng đền bù<\/th>', '<th>Hàng Đền Bù<\/th>'],
            ['<th>Thức ăn<\/th>', '<th>Thức Ăn<\/th>'],
            ['<th>Đồ uống<\/th>', '<th>Đồ Uống<\/th>'],
            ['<th>Ăn sáng<\/th>', '<th>Ăn Sáng<\/th>'],
        ], [
            ['font-size: 7.4px;', 'font-size: 12px;'],
            ['font-size: 8px;', 'font-size: 12px;'],
            ['font-size: 9px;', 'font-size: 12px;'],
            ['font-size: 10px;', 'font-size: 12px;'],
        ]);

        $applyReplacements('SERVICE_REVENUE_DETAIL', [
            ['<th>Tên khách</th>', '<th>Tên Khách</th>'],
            ['<th>Ngày đến</th>', '<th>Ngày Đến</th>'],
            ['<th>Ngày đi</th>', '<th>Ngày Đi</th>'],
            ['<th>Mô tả</th>', '<th>Mô Tả</th>'],
            ['<th>Giá gốc</th>', '<th>Giá Gốc</th>'],
            ['<th>Phí dịch vụ</th>', '<th>Phí Dịch Vụ</th>'],
            ['<th>Người dùng</th>', '<th>Người Dùng</th>'],
        ], [
            ['"header":"Tên khách"', '"header":"Tên Khách"'],
            ['"header":"Ngày đến"', '"header":"Ngày Đến"'],
            ['"header":"Ngày đi"', '"header":"Ngày Đi"'],
            ['"header":"Mô tả"', '"header":"Mô Tả"'],
            ['"header":"Giá gốc"', '"header":"Giá Gốc"'],
            ['"header":"Phí dịch vụ"', '"header":"Phí Dịch Vụ"'],
            ['"header":"Người dùng"', '"header":"Người Dùng"'],
            ['<th>Giá gốc<\/th>', '<th>Giá Gốc<\/th>'],
            ['<th>Phí dịch vụ<\/th>', '<th>Phí Dịch Vụ<\/th>'],
        ], [
            ['font-size: 7.5px;', 'font-size: 12px;'],
            ['font-size: 8px;', 'font-size: 12px;'],
            ['font-size: 9px;', 'font-size: 12px;'],
            ['font-size: 10px;', 'font-size: 12px;'],
            ['font-size: 11px;', 'font-size: 12px;'],
        ]);

        $applyReplacements('NATIONALITY_STATISTICS', [], [], [
            ['font-size: 8.5px;', 'font-size: 12px;'],
        ]);

        $applyReplacements('ACCOMMODATION_REGISTER_DK14', [], [], [
            ['font-size: 8.5px;', 'font-size: 12px;'],
        ]);

        $applyReplacements('BOOKING_LOG_BY_TIME', [], [], [
            ['font-size: 8px;', 'font-size: 12px;'],
        ]);

        $applyReplacements('STARLET_ROOM_FORECAST', [], [], [
            ['font-size: 7.5px;', 'font-size: 12px;'],
            ['font-size: 8.5px;', 'font-size: 12px;'],
        ]);

        $this->syncManagementRevenueTemplate($db, $rollback);
    }

    private function syncManagementRevenueTemplate(Connection $db, bool $rollback): void
    {
        $oldHtml = <<<'HTML'
<div class="report-header">
  <div class="hotel-header">
    <div class="hotel-logo">{{hotel.logo}}</div>
    <div class="hotel-information">
      <div><b>Địa Chỉ:</b> {{hotel.address}}</div>
      <div><b>Người Dùng:</b> {{report.generated_by}} &nbsp;&nbsp; <b>Ngày In:</b> {{report.generated_at}}</div>
    </div>
  </div>
  <hr class="header-divider">
  <h1>BÁO CÁO THỐNG KÊ DOANH THU &amp; CÔNG SUẤT ĐIỀU HÀNH</h1>
  <p class="period"><b>Kỳ Chọn:</b> {{parameters.p_from_date}} ~ {{parameters.p_to_date}} &nbsp;&nbsp;|&nbsp;&nbsp; <b>Chế Độ Thuế:</b> {{parameters.p_is_not_tax}}</p>
</div>
<table class="mgmt-table">
  <colgroup>
    <col style="width:5%">
    <col style="width:19%">
    <col style="width:31%">
    <col style="width:15%">
    <col style="width:15%">
    <col style="width:15%">
  </colgroup>
  <thead>
    <tr>
      <th>STT</th>
      <th>Nhóm Chỉ Tiêu</th>
      <th>Khoản Mục Doanh Thu / Vận Hành</th>
      <th>Trong Kỳ (Selected)</th>
      <th>Lũy Kế Tháng (MTD)</th>
      <th>Lũy Kế Năm (YTD)</th>
    </tr>
  </thead>
  <tbody>
    <tr class="pms-detail-row" data-source="rows">
      <td class="center" data-pms-value-type="number">{{row.RowOrder}}</td>
      <td class="left" data-pms-value-type="string">{{row.SectionGroup}}</td>
      <td class="left" data-pms-value-type="string">{{row.ItemName}}</td>
      <td class="num" data-pms-value-type="number">{{row.SelectedAmount|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.MtdAmount|number}}</td>
      <td class="num" data-pms-value-type="number">{{row.YtdAmount|number}}</td>
    </tr>
  </tbody>
</table>
<div class="report-footer-band"><div class="grand-total"><b>Tổng Số Chỉ Tiêu:</b> {{summary.row_count}}</div></div>
HTML;

        $oldJson = '{"header":[{"id":"mgmt_header","type":"text","content":"<div class=\"hotel-header\"><div class=\"hotel-logo\">{{hotel.logo}}<\/div><div class=\"hotel-information\"><div><b>Địa Chỉ:<\/b> {{hotel.address}}<\/div><div><b>Người Dùng:<\/b> {{report.generated_by}} &nbsp;&nbsp; <b>Ngày In:<\/b> {{report.generated_at}}<\/div><\/div><\/div>"},{"id":"mgmt_div","type":"divider","content":"<hr class=\"header-divider\">"},{"id":"mgmt_title","type":"text","content":"<h1>BÁO CÁO THỐNG KÊ DOANH THU &amp; CÔNG SUẤT ĐIỀU HÀNH<\/h1>","style":{"textAlign":"center"}},{"id":"mgmt_period","type":"text","content":"<p class=\"period\"><b>Kỳ Chọn:<\/b> {{parameters.p_from_date}} ~ {{parameters.p_to_date}} &nbsp;&nbsp;|&nbsp;&nbsp; <b>Chế Độ Thuế:<\/b> {{parameters.p_is_not_tax}}<\/p>","style":{"textAlign":"center"}}],"detail":[{"id":"mgmt_table","type":"table","dataSource":"rows","tableType":"dynamic","tableStyle":"grid","columns":[{"header":"STT","value":"row.RowOrder","width":"5%","align":"center"},{"header":"Nhóm Chỉ Tiêu","value":"row.SectionGroup","width":"19%","align":"left"},{"header":"Khoản Mục Doanh Thu \/ Vận Hành","value":"row.ItemName","width":"31%","align":"left"},{"header":"Trong Kỳ (Selected)","value":"row.SelectedAmount","width":"15%","align":"right","format":"number"},{"header":"Lũy Kế Tháng (MTD)","value":"row.MtdAmount","width":"15%","align":"right","format":"number"},{"header":"Lũy Kế Năm (YTD)","value":"row.YtdAmount","width":"15%","align":"right","format":"number"}]}],"footer":[]}';

        $oldCss = <<<'CSS'
/* pms-number-format:en-us-decimal */
body { font-family: Roboto, Arial, sans-serif; font-size: 12px; color: #0f172a; margin: 0; }
.hotel-header { display: grid; grid-template-columns: 175px 1fr; align-items: center; min-height: 60px; }
.hotel-logo img { max-width: 120px; max-height: 55px; object-fit: contain; }
.hotel-information { text-align: right; line-height: 1.6; }
.header-divider { margin: 4px 0 10px; border: 0; border-top: 1px solid #cbd5e1; }
h1 { margin: 0; text-align: center; font-size: 16px; font-weight: 700; }
.period { margin: 6px 0 12px; text-align: center; }
.mgmt-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
.mgmt-table th, .mgmt-table td { border: 1px solid #cbd5e1; padding: 4px 5px; vertical-align: middle; overflow-wrap: anywhere; }
.mgmt-table th { background: #e2e8f0; color: #1e293b; text-align: center; font-weight: 600; }
.mgmt-table td.center { text-align: center; }
.mgmt-table td.left { text-align: left; }
.mgmt-table td.num { text-align: right; white-space: nowrap; }
.grand-total { margin-top: 8px; text-align: right; }
@media print { thead { display: table-header-group; } tr { break-inside: avoid; } }
/* TC_BC_LT_11_EXPORTS MANAGEMENT_REVENUE_STATISTICS */
body, body [style*="font-family"] { font-family: Roboto, "DejaVu Sans", sans-serif !important; }
.mgmt-table { font-size: 9.5px; } .mgmt-table th, .mgmt-table td { padding: 3px 4px; }
CSS;

        $reference = (require database_path('report_templates/management_revenue_statistics_reference.php'))->definition();

        foreach ($this->exclusiveTemplates($db, 'MANAGEMENT_REVENUE_STATISTICS') as $tpl) {
            if ($rollback) {
                $db->table('templates')->where('id', $tpl->id)->update([
                    'page_orientation' => 'portrait',
                    'content_html' => $oldHtml,
                    'content_json' => $oldJson,
                    'css' => $oldCss,
                    'updated_at' => now(),
                ]);
            } else {
                $db->table('templates')->where('id', $tpl->id)->update([
                    'page_orientation' => $reference['page_orientation'] ?? 'landscape',
                    'content_html' => $reference['content_html'],
                    'content_json' => json_encode($reference['content_json'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    'css' => $reference['css'],
                    'updated_at' => now(),
                ]);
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
