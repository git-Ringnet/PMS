<?php

use Illuminate\Database\Connection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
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
            'rpt_starlet_room_forecast' => $this->starletPatches(),
            'rpt_management_revenue_statistics' => $this->managementRevenuePatches(),
            'rpt_service_revenue_detail' => $this->serviceRevenueDetailPatches(),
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
        $updated = str_replace("\r\n", "\n", $sql);
        $orderedPatches = $rollback ? array_reverse($patches) : $patches;

        foreach ($orderedPatches as [$from, $to]) {
            $search = str_replace("\r\n", "\n", $rollback ? $to : $from);
            $replace = str_replace("\r\n", "\n", $rollback ? $from : $to);
            if (str_contains($updated, $search)) {
                $updated = str_replace($search, $replace, $updated);
            }
        }

        if ($updated !== str_replace("\r\n", "\n", $sql)) {
            $db->unprepared("DROP PROCEDURE IF EXISTS `{$procedure}`");
            $db->unprepared($updated);
        }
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
                <<<'SQL'
    CREATE TEMPORARY TABLE tmp_st_posted (
        dt DATE NOT NULL,
        rental_room_id VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
        booking_status_id INT NOT NULL,
        rate_code VARCHAR(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
        is_day_use TINYINT NOT NULL DEFAULT 0,
        is_avail TINYINT NOT NULL DEFAULT 1,
        source_kind VARCHAR(10) NOT NULL DEFAULT 'POSTED',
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
        'POSTED' AS source_kind,
        SUM(COALESCE(sb.Amount, 0)) AS rm_amt,
        SUM(CASE WHEN COALESCE(br.is_day_use, 0) = 0 THEN COALESCE(sb.Amount, 0) ELSE 0 END) AS rm_only_amt,
        CASE
            WHEN COALESCE(MAX(rs.is_availability), 1) = 0 THEN 0
            WHEN MAX(rnb.bill_id) IS NOT NULL THEN SUM(COALESCE(rnb.breakfast_amount, 0))
            WHEN SUM(COALESCE(bf_d.bf_sbd_amt, 0)) > 0 THEN SUM(COALESCE(bf_d.bf_sbd_amt, 0))
            WHEN MAX(COALESCE(br.breakfast, 0)) = 1 OR MAX(COALESCE(b.breakfast_included, 0)) = 1
                THEN MAX(COALESCE(br.adults, 0)) * MAX(COALESCE(hs.breakfast_adult_rate, 0))
                    + MAX(COALESCE(br.children_qty, 0)) * MAX(COALESCE(hs.breakfast_child_rate, 0))
            ELSE 0
        END AS bf_amt,
        COALESCE(MAX(rnb.adult), MAX(br.adults), 0) AS adults,
        COALESCE(MAX(rnb.child), MAX(br.children_qty), 0) AS children,
        COALESCE(MAX(rnb.extra_bed), MAX(br.extra_bed_qty), 0) AS extra_bed
    FROM service_bills sb
    LEFT JOIN room_night_bills rnb ON rnb.bill_id = sb.Ma
    LEFT JOIN (
        SELECT BillServiceId, SUM(COALESCE(Amount, 0)) AS bf_sbd_amt
        FROM service_bill_details
        WHERE ServiceId = 'BF'
        GROUP BY BillServiceId
    ) bf_d ON bf_d.BillServiceId = sb.Ma
    INNER JOIN booking_rooms br ON br.id = COALESCE(NULLIF(TRIM(sb.RentalRoomId1), ''), NULLIF(TRIM(sb.RentalRoomId2), ''))
      AND br.deleted_at IS NULL
    INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL
    LEFT JOIN registration_statuses rs ON (rs.booking_status_id = b.registration_status_id OR rs.id = b.registration_status_id)
    LEFT JOIN rooms r ON r.room_number = br.room_number
    LEFT JOIN hotel_settings hs ON hs.id = (SELECT MIN(id) FROM hotel_settings)
    WHERE COALESCE(sb.Edit, 0) = 0
      AND COALESCE(sb.Status, 1) <> 3
      AND sb.ServiceId = 'RM'
      AND DATE(COALESCE(rnb.date, sb.Date)) BETWEEN v_from AND v_to
      AND (
          (DATE(COALESCE(rnb.date, sb.Date)) < v_system_date AND rnb.is_room_night = 1)
          OR (DATE(COALESCE(rnb.date, sb.Date)) >= v_system_date AND COALESCE(rnb.is_room_night, 1) = 1 AND COALESCE(rs.is_availability, 1) = 1)
      )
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
SQL,
                <<<'SQL'
    CREATE TEMPORARY TABLE tmp_st_future (
        dt DATE NOT NULL,
        rental_room_id VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
        booking_status_id INT NOT NULL,
        rate_code VARCHAR(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
        is_day_use TINYINT NOT NULL DEFAULT 0,
        is_avail TINYINT NOT NULL DEFAULT 1,
        source_kind VARCHAR(10) NOT NULL DEFAULT 'FUTURE',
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
        'FUTURE' AS source_kind,
        COALESCE(brs_d.day_amt, br.rate, 0) AS rm_amt,
SQL,
            ],
            [
                <<<'SQL'
            SUM(CASE WHEN v_inc_bf = 1 THEN rm_amt ELSE GREATEST(rm_amt - bf_amt, 0) END) AS rm_rev,
            SUM(CASE WHEN v_inc_bf = 1 THEN rm_only_amt ELSE GREATEST(rm_only_amt - CASE WHEN is_day_use = 0 THEN bf_amt ELSE 0 END, 0) END) AS rm_only_rev,
            SUM(CASE WHEN is_avail = 1 THEN bf_amt ELSE 0 END) AS bf_total
        FROM occ_combined
        GROUP BY dt
    ),
SQL,
                <<<'SQL'
            SUM(rm_amt) AS rm_rev,
            SUM(CASE WHEN source_kind = 'FUTURE' THEN rm_amt ELSE 0 END) AS future_rm_rev,
            SUM(rm_only_amt) AS rm_only_rev,
            SUM(CASE WHEN is_avail = 1 THEN bf_amt ELSE 0 END) AS bf_total,
            SUM(CASE WHEN is_avail = 1 AND is_day_use = 0 THEN bf_amt ELSE 0 END) AS rm_only_bf_total
        FROM occ_combined
        GROUP BY dt
    ),
SQL,
            ],
            [
                <<<'SQL'
            GREATEST(COALESCE(pr.rev_all, o.rm_rev, 0) - IF(v_inc_bf = 0, COALESCE(o.bf_total, 0), 0), 0) AS RoomRev,
            COALESCE(o.rm_only_rev, 0) AS RMRev
SQL,
                <<<'SQL'
            GREATEST(
                CASE
                    WHEN d.dt < v_system_date THEN COALESCE(pr.rev_all, o.rm_rev, 0)
                    ELSE COALESCE(pr.rev_all, 0) + COALESCE(o.future_rm_rev, 0)
                END
                - IF(v_inc_bf = 0, COALESCE(o.bf_total, 0), 0),
                0
            ) AS RoomRev,
            GREATEST(COALESCE(o.rm_only_rev, 0) - IF(v_inc_bf = 0, COALESCE(o.rm_only_bf_total, 0), 0), 0) AS RMRev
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
                "WHEN sbd.ServiceId IN ('AL', 'BD', 'BF', 'BU', 'BE') AND COALESCE(sb.ServiceId, '') <> 'RM' AND COALESCE(sb.Outlet, '') = 'RC' THEN 'FB-02'",
                "WHEN sbd.ServiceId IN ('AL', 'BD', 'BF', 'BU', 'BE') AND COALESCE(sb.ServiceId, '') <> 'RM' AND (fb.code IS NOT NULL OR COALESCE(sb.Outlet, '') IN ('', 'RC') OR sb.DepartmentId = 'FB') THEN 'FB-02'",
            ],
        ];
    }

    /**
     * @return array<int, array{0: string, 1: string}>
     */
    private function serviceRevenueDetailPatches(): array
    {
        return [
            [
                <<<'SQL'
            UPPER(TRIM(COALESCE(sb.Outlet, ''))) AS outlet_code,
            COALESCE(sb.Username, '') AS username,
SQL,
                <<<'SQL'
            UPPER(TRIM(COALESCE(sb.Outlet, ''))) AS outlet_code,
            UPPER(TRIM(COALESCE(sb.DepartmentId, ''))) AS sb_department_id,
            COALESCE(sb.Username, '') AS username,
SQL,
            ],
            [
                <<<'SQL'
                  AND TIMESTAMP(v_to_date, v_to_time)
          AND (COALESCE(TRIM(p_department), '') = '' OR sb.DepartmentId = TRIM(p_department))
          AND (COALESCE(TRIM(p_outlet), '') = '' OR sb.Outlet = TRIM(p_outlet))
SQL,
                <<<'SQL'
                  AND TIMESTAMP(v_to_date, v_to_time)
          AND (COALESCE(TRIM(p_outlet), '') = '' OR sb.Outlet = TRIM(p_outlet))
SQL,
            ],
            [
                <<<'SQL'
        FROM bill_lines AS bl
        WHERE v_services IN ('', '*') OR FIND_IN_SET(bl.service_id, v_services) > 0
SQL,
                <<<'SQL'
        FROM bill_lines AS bl
        LEFT JOIN hotel_services AS srv_d ON srv_d.code = bl.service_id
        LEFT JOIN departments AS dep_d ON dep_d.id = srv_d.department_id
        WHERE (v_services IN ('', '*') OR FIND_IN_SET(bl.service_id, v_services) > 0)
          AND (
              COALESCE(TRIM(p_department), '') = ''
              OR (
                  (COALESCE(TRIM(p_outlet), '') <> '' OR v_services NOT IN ('', '*'))
                  AND bl.sb_department_id = UPPER(TRIM(p_department))
              )
              OR (
                  COALESCE(TRIM(p_outlet), '') = ''
                  AND v_services IN ('', '*')
                  AND (
                      (UPPER(TRIM(p_department)) = 'HK' AND bl.service_id IN ('MB', 'LA', 'BR'))
                      OR (UPPER(TRIM(p_department)) = 'FO' AND bl.sb_department_id = 'FO' AND bl.service_id NOT IN ('BF', 'BS', 'MB', 'LA', 'BR'))
                      OR (UPPER(TRIM(p_department)) = 'FB' AND (bl.sb_department_id = 'FB' OR bl.service_id IN ('BF', 'BS') OR (UPPER(COALESCE(dep_d.code, '')) = 'FB' AND bl.service_id <> 'SR')))
                      OR (UPPER(TRIM(p_department)) NOT IN ('HK', 'FO', 'FB') AND bl.sb_department_id = UPPER(TRIM(p_department)))
                  )
              )
          )
SQL,
            ],
        ];
    }

    private function syncTemplates(Connection $db, bool $rollback): void
    {
        $replacementsByCode = [
            'TOTAL_REVENUE' => [
                ['<div class="tr-header">', '<div class="tr-header hotel-header">'],
                ['<th>Tiền phòng</th>', '<th>Tiền Phòng</th>'],
                ['<th>Ăn sáng (tách từ tiền phòng)</th>', '<th>Ăn Sáng (Tách Từ Tiền Phòng)</th>'],
            ],
            'SERVICE_REVENUE_DETAIL' => [
                ['<div class="srd-header">', '<div class="srd-header hotel-header">'],
                ['<div class="srd-meta">', '<div class="srd-meta hotel-information">'],
            ],
            'CANCELLED_INVOICES_PAYMENTS' => [
                ['<div class="report-header-grid">', '<div class="report-header-grid hotel-header">'],
            ],
            'DAILY_FRONTDESK' => [
                ['<div class="report-header-grid">', '<div class="report-header-grid hotel-header">'],
            ],
        ];

        foreach ($replacementsByCode as $code => $pairs) {
            foreach ($this->exclusiveTemplates($db, $code) as $tpl) {
                $html = (string) ($tpl->content_html ?? '');
                $json = (string) ($tpl->content_json ?? '');
                $newHtml = $html;
                $newJson = $json;

                $ordered = $rollback ? array_reverse($pairs) : $pairs;
                foreach ($ordered as [$from, $to]) {
                    $search = $rollback ? $to : $from;
                    $replace = $rollback ? $from : $to;
                    $newHtml = str_replace($search, $replace, $newHtml);
                    $newJson = str_replace($search, $replace, $newJson);
                    $newJson = str_replace(json_encode($search, JSON_UNESCAPED_UNICODE), json_encode($replace, JSON_UNESCAPED_UNICODE), $newJson);
                }

                if ($newHtml !== $html || $newJson !== $json) {
                    $db->table('templates')->where('id', $tpl->id)->update([
                        'content_html' => $newHtml,
                        'content_json' => $newJson === '' ? $tpl->content_json : $newJson,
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
            ->select('t.id', 't.content_html', 't.content_json')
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
