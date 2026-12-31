<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Fix R634 (rpt_daily_summary + DAILY_SUMMARY_REFERENCE #58) and R588 (rpt_revenue_army):
 *
 * 1) rpt_daily_summary:
 *    - Fix MySQL 8 GTID Error 1786 by splitting CREATE TEMPORARY TABLE tmp_ds_occ ... AS SELECT
 *      into CREATE TEMPORARY TABLE ...; INSERT INTO tmp_ds_occ (...) SELECT ...
 *    - Remove duplicate 'Tình trạng cơ sở vật chất' label on row 6-2 (leave Content empty so
 *      'Đã hoàn tất' renders cleanly in column 3).
 *    - Align v_foc_day & v_foc_month with DATE(COALESCE(rnb.date, sb.Date)), rooms collation join,
 *      and internal / pseudo-room / deleted / cancelled guards.
 *    - Rewrite v_adr_room_rev with rnb_agg subquery to prevent row multiplication, normalized
 *      RentalRoomId1/2 join, rooms collation join, and availability/internal/deleted/cancelled guards.
 *
 * 2) DAILY_SUMMARY_REFERENCE (#58):
 *    - Sync content_json & content_html to bind STT to row.GroupIndex and merge consecutive
 *      STT cells (1..7) via tbody.pms-grouped-rows + data-merge-key="GroupIndex" data-merge-cols="0".
 *
 * 3) rpt_revenue_army:
 *    - Add COLLATE utf8mb4_unicode_ci to both sides of r_chk.room_number = br.room_number and all
 *      VARCHAR room-id joins (tmp_ra_rooms.room_id / booking_rooms.id vs sb.RentalRoomId1/2,
 *      b.RentalRoomId1/2, brs.booking_room_id, child.booking_room_id, p.booking_room_id).
 *
 * Idempotent, strips DEFINER=, preserves procedure sql_mode, and rolls back on error.
 */
return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection($this->getConnection());

        if (in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->patchProcedures($db);
        }

        $this->patchDailySummaryTemplate($db, false);
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        $this->patchDailySummaryTemplate($db, true);
        // Stored procedure fixes are intentionally preserved to avoid reintroducing
        // GTID Error 1786, collation mix errors (1267), or parity regressions.
    }

    private function patchProcedures($db): void
    {
        $sessionMode = (string) ($db->selectOne('SELECT @@SESSION.sql_mode AS sql_mode', [], false)->sql_mode ?? '');
        $compiled = [];

        foreach (['rpt_daily_summary', 'rpt_revenue_army'] as $name) {
            $row = $db->selectOne("SHOW CREATE PROCEDURE `{$name}`", [], false);
            if (! $row) {
                continue;
            }

            $sqlMode = (string) ($row->sql_mode ?? '');
            $original = str_replace("\r\n", "\n", (string) ($row->{'Create Procedure'} ?? ''));
            $normalized = (string) preg_replace(
                '/^CREATE\s+(?:DEFINER\s*=\s*\S+\s+)?PROCEDURE\s+/i',
                'CREATE PROCEDURE ',
                $original
            );

            $updated = $name === 'rpt_daily_summary'
                ? $this->patchDailySummarySql($normalized)
                : $this->patchRevenueArmySql($normalized);

            if ($updated !== $normalized) {
                $compiled[$name] = [$sqlMode, $original, $updated];
            }
        }

        $applied = [];
        try {
            foreach ($compiled as $name => [$sqlMode, $original, $updated]) {
                if ($sqlMode !== '') {
                    $db->statement('SET SESSION sql_mode = ?', [$sqlMode]);
                }
                $db->unprepared("DROP PROCEDURE IF EXISTS `{$name}`");
                $db->unprepared($updated);
                $applied[$name] = [$sqlMode, $original];
            }
        } catch (Throwable $exception) {
            foreach (array_reverse($applied, true) as $name => [$sqlMode, $original]) {
                if ($sqlMode !== '') {
                    $db->statement('SET SESSION sql_mode = ?', [$sqlMode]);
                }
                $db->unprepared("DROP PROCEDURE IF EXISTS `{$name}`");
                $db->unprepared($original);
            }
            throw $exception;
        } finally {
            $db->statement('SET SESSION sql_mode = ?', [$sessionMode]);
        }
    }

    private function patchDailySummarySql(string $sql): string
    {
        // 1. GTID Error 1786 fix on tmp_ds_occ
        if (! str_contains($sql, 'INSERT INTO tmp_ds_occ')) {
            $patched = preg_replace(
                '/(ENGINE=InnoDB\s+DEFAULT\s+CHARSET=utf8mb4\s+COLLATE=utf8mb4_unicode_ci)\s+AS\s*(?:\r?\n\s*(?:\/\*.*?\*\/\s*)?)?SELECT\s+room_id\s*,/is',
                "$1;\n    INSERT INTO tmp_ds_occ (room_id, actual_arrival, is_hu, has_posted_rm)\n    SELECT room_id,",
                $sql,
                1
            );
            if ($patched !== null && $patched !== $sql) {
                $sql = $patched;
            }
        }

        // 2. Remove duplicate 'Tình trạng cơ sở vật chất' label on row 6-2
        $patched = preg_replace(
            "/'6-2'\\s*,\\s*6\\s*,\\s*'Tình trạng cơ sở vật chất'/u",
            "'6-2',6,''",
            $sql
        );
        if ($patched !== null) {
            $sql = $patched;
        }

        // 3. v_foc_day: rnb.date priority + rooms collation join + guards
        if (! preg_match('/INTO\s+v_foc_day\b[^;]*r\.is_internal/is', $sql)) {
            $focDaySql = <<<'SQL'
SELECT COUNT(*) INTO v_foc_day
      FROM room_night_bills rnb
      INNER JOIN service_bills sb ON sb.Ma = rnb.bill_id AND COALESCE(sb.Edit, 0) = 0 AND COALESCE(sb.Status, 1) <> 3
      LEFT JOIN booking_rooms br ON br.id = COALESCE(NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0'), NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0'))
      LEFT JOIN bookings b ON b.id = br.booking_id
      LEFT JOIN registration_statuses rs ON rs.booking_status_id = b.registration_status_id
      LEFT JOIN rooms r ON r.room_number COLLATE utf8mb4_unicode_ci = br.room_number COLLATE utf8mb4_unicode_ci
     WHERE UPPER(TRIM(sb.ServiceId)) = 'RM'
       AND rnb.is_room_night = 1
       AND DATE(COALESCE(rnb.date, sb.Date)) = v_date
       AND COALESCE(rs.is_availability, 1) = 1
       AND COALESCE(r.is_internal, 0) = 0
       AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
       AND (br.id IS NULL OR (br.deleted_at IS NULL AND br.status NOT IN (3, 4)))
       AND (b.id IS NULL OR (b.deleted_at IS NULL AND COALESCE(b.status, 0) NOT IN (3, 4)))
       AND (rnb.rate_code = 'FOC' OR (COALESCE(sb.TotalAmount0, rnb.rate, 0) = 0 AND COALESCE(rnb.rate_code, '') <> 'HU'));
SQL;
            $patched = preg_replace_callback(
                '/SELECT\s+COUNT\s*\(\s*\*\s*\)\s+INTO\s+v_foc_day\b[^;]*;/is',
                static fn (): string => $focDaySql,
                $sql,
                1
            );
            if ($patched !== null) {
                $sql = $patched;
            }
        }

        // 4. v_foc_month: rnb.date priority + rooms collation join + guards
        if (! preg_match('/INTO\s+v_foc_month\b[^;]*r\.is_internal/is', $sql)) {
            $focMonthSql = <<<'SQL'
SELECT COUNT(*) INTO v_foc_month
      FROM room_night_bills rnb
      INNER JOIN service_bills sb ON sb.Ma = rnb.bill_id AND COALESCE(sb.Edit, 0) = 0 AND COALESCE(sb.Status, 1) <> 3
      LEFT JOIN booking_rooms br ON br.id = COALESCE(NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0'), NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0'))
      LEFT JOIN bookings b ON b.id = br.booking_id
      LEFT JOIN registration_statuses rs ON rs.booking_status_id = b.registration_status_id
      LEFT JOIN rooms r ON r.room_number COLLATE utf8mb4_unicode_ci = br.room_number COLLATE utf8mb4_unicode_ci
     WHERE UPPER(TRIM(sb.ServiceId)) = 'RM'
       AND rnb.is_room_night = 1
       AND DATE(COALESCE(rnb.date, sb.Date)) BETWEEN v_month_start AND v_date
       AND COALESCE(rs.is_availability, 1) = 1
       AND COALESCE(r.is_internal, 0) = 0
       AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
       AND (br.id IS NULL OR (br.deleted_at IS NULL AND br.status NOT IN (3, 4)))
       AND (b.id IS NULL OR (b.deleted_at IS NULL AND COALESCE(b.status, 0) NOT IN (3, 4)))
       AND (rnb.rate_code = 'FOC' OR (COALESCE(sb.TotalAmount0, rnb.rate, 0) = 0 AND COALESCE(rnb.rate_code, '') <> 'HU'));
SQL;
            $patched = preg_replace_callback(
                '/SELECT\s+COUNT\s*\(\s*\*\s*\)\s+INTO\s+v_foc_month\b[^;]*;/is',
                static fn (): string => $focMonthSql,
                $sql,
                1
            );
            if ($patched !== null) {
                $sql = $patched;
            }
        }

        // 5. v_adr_room_rev: rnb_agg subquery + normalized room join + rooms collation join + guards
        if (! str_contains($sql, 'rnb_agg.rnb_date')) {
            $adrRevSql = <<<'SQL'
SELECT COALESCE(SUM(COALESCE(sb.TotalAmount0, sb.Amount, 0)), 0) INTO v_adr_room_rev
      FROM service_bills sb
      LEFT JOIN (
          SELECT bill_id, MIN(DATE(date)) AS rnb_date
          FROM room_night_bills
          GROUP BY bill_id
      ) rnb_agg ON rnb_agg.bill_id = sb.Ma
      LEFT JOIN booking_rooms br ON br.id = COALESCE(NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0'), NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0'))
      LEFT JOIN bookings b ON b.id = br.booking_id
      LEFT JOIN registration_statuses rs ON rs.booking_status_id = b.registration_status_id
      LEFT JOIN rooms r ON r.room_number COLLATE utf8mb4_unicode_ci = br.room_number COLLATE utf8mb4_unicode_ci
     WHERE COALESCE(sb.Edit, 0) = 0
       AND COALESCE(sb.Status, 1) <> 3
       AND DATE(COALESCE(rnb_agg.rnb_date, sb.Date)) = v_date
       AND COALESCE(br.is_day_use, 0) = 0
       AND COALESCE(rs.is_availability, 1) = 1
       AND COALESCE(r.is_internal, 0) = 0
       AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
       AND (br.id IS NULL OR (br.deleted_at IS NULL AND br.status NOT IN (3, 4)))
       AND (b.id IS NULL OR (b.deleted_at IS NULL AND COALESCE(b.status, 0) NOT IN (3, 4)))
       AND (
           (v_include_others = 1 AND FIND_IN_SET(UPPER(TRIM(sb.ServiceId)), v_adr_rev_list) > 0)
           OR (v_include_others <> 1 AND UPPER(TRIM(sb.ServiceId)) = 'RM')
       );
SQL;
            $patched = preg_replace_callback(
                '/SELECT\s+COALESCE\s*\(\s*SUM\s*\(\s*COALESCE\s*\(\s*sb\.TotalAmount0\s*,\s*sb\.Amount\s*,\s*0\s*\)\s*\)\s*,\s*0\s*\)\s+INTO\s+v_adr_room_rev\b[^;]*;/is',
                static fn (): string => $adrRevSql,
                $sql,
                1
            );
            if ($patched !== null) {
                $sql = $patched;
            }
        }

        return $sql;
    }

    private function patchRevenueArmySql(string $sql): string
    {
        $replacements = [
            'ON r_chk.room_number = br.room_number' => 'ON r_chk.room_number COLLATE utf8mb4_unicode_ci = br.room_number COLLATE utf8mb4_unicode_ci',
            'ON br2.id = sb.RentalRoomId2' => 'ON br2.id COLLATE utf8mb4_unicode_ci = sb.RentalRoomId2 COLLATE utf8mb4_unicode_ci',
            'ON br1.id = sb.RentalRoomId1' => 'ON br1.id COLLATE utf8mb4_unicode_ci = sb.RentalRoomId1 COLLATE utf8mb4_unicode_ci',
            'ON br.id = brs.booking_room_id' => 'ON br.id COLLATE utf8mb4_unicode_ci = brs.booking_room_id COLLATE utf8mb4_unicode_ci',
            'ON br.id = child.booking_room_id' => 'ON br.id COLLATE utf8mb4_unicode_ci = child.booking_room_id COLLATE utf8mb4_unicode_ci',
            'ON r.room_id = sb.RentalRoomId1' => 'ON r.room_id COLLATE utf8mb4_unicode_ci = sb.RentalRoomId1 COLLATE utf8mb4_unicode_ci',
            'ON r.room_id = sb.RentalRoomId2' => 'ON r.room_id COLLATE utf8mb4_unicode_ci = sb.RentalRoomId2 COLLATE utf8mb4_unicode_ci',
            'ON r.room_id = b.RentalRoomId1' => 'ON r.room_id COLLATE utf8mb4_unicode_ci = b.RentalRoomId1 COLLATE utf8mb4_unicode_ci',
            'ON r.room_id = b.RentalRoomId2' => 'ON r.room_id COLLATE utf8mb4_unicode_ci = b.RentalRoomId2 COLLATE utf8mb4_unicode_ci',
            'ON r.room_id = brs.booking_room_id' => 'ON r.room_id COLLATE utf8mb4_unicode_ci = brs.booking_room_id COLLATE utf8mb4_unicode_ci',
            'ON r.room_id = child.booking_room_id' => 'ON r.room_id COLLATE utf8mb4_unicode_ci = child.booking_room_id COLLATE utf8mb4_unicode_ci',
            'ON r.room_id = p.booking_room_id' => 'ON r.room_id COLLATE utf8mb4_unicode_ci = p.booking_room_id COLLATE utf8mb4_unicode_ci',
        ];

        foreach ($replacements as $from => $to) {
            if (str_contains($sql, $from)) {
                $sql = str_replace($from, $to, $sql);
            }
        }

        return $sql;
    }

    private function patchDailySummaryTemplate($db, bool $rollback): void
    {
        $schema = $db->getSchemaBuilder();
        if (! $schema->hasTable('templates')) {
            return;
        }

        $hasVersions = $schema->hasTable('template_versions');

        $db->transaction(function () use ($db, $hasVersions, $rollback): void {
            $templates = $db->table('templates')
                ->where('report', 'DAILY_SUMMARY_REFERENCE')
                ->lockForUpdate()
                ->get();

            foreach ($templates as $tpl) {
                $html = (string) ($tpl->content_html ?? '');
                $jsonStr = $tpl->content_json;

                if ($rollback) {
                    $newHtml = str_replace(
                        '<tbody class="pms-grouped-rows" data-source="rows" data-group-configured="1" data-merge-key="GroupIndex" data-merge-cols="0"><tr class="pms-detail-row">',
                        '<tbody><tr class="pms-detail-row" data-source="rows">',
                        $html
                    );
                    $newHtml = str_replace('{{row.GroupIndex}}', '{{row.SortOrder}}', $newHtml);
                } else {
                    $newHtml = $html;
                    if (! str_contains($newHtml, 'data-merge-key="GroupIndex"')) {
                        $replaced = preg_replace(
                            '/<tbody\b[^>]*>\s*<tr\b[^>]*class="[^"]*\bpms-detail-row\b[^"]*"[^>]*>/is',
                            '<tbody class="pms-grouped-rows" data-source="rows" data-group-configured="1" data-merge-key="GroupIndex" data-merge-cols="0"><tr class="pms-detail-row">',
                            $newHtml,
                            1
                        );
                        if ($replaced !== null) {
                            $newHtml = $replaced;
                        }
                    }
                    $newHtml = str_replace('{{row.SortOrder}}', '{{row.GroupIndex}}', $newHtml);
                }

                $newJsonStr = $jsonStr;
                if (is_string($jsonStr) && $jsonStr !== '') {
                    $json = json_decode($jsonStr, true);
                    if (is_array($json) && isset($json['detail']) && is_array($json['detail'])) {
                        $changedJson = false;
                        foreach ($json['detail'] as &$block) {
                            if (($block['id'] ?? '') !== 'daily_summary_table' || ! is_array($block['columns'] ?? null)) {
                                continue;
                            }
                            if ($rollback) {
                                if (isset($block['tbodyDataAttrs'])) {
                                    unset($block['tbodyDataAttrs']);
                                    $changedJson = true;
                                }
                            } else {
                                $expectedAttrs = ['data-merge-key' => 'GroupIndex', 'data-merge-cols' => '0'];
                                if (($block['tbodyDataAttrs'] ?? null) !== $expectedAttrs) {
                                    $block['tbodyDataAttrs'] = $expectedAttrs;
                                    $changedJson = true;
                                }
                            }
                            foreach ($block['columns'] as &$col) {
                                if (! is_array($col)) {
                                    continue;
                                }
                                $isStt = ($col['header'] ?? '') === 'STT'
                                    || in_array($col['field'] ?? '', ['SortOrder', 'GroupIndex'], true);
                                if (! $isStt) {
                                    continue;
                                }
                                $targetField = $rollback ? 'SortOrder' : 'GroupIndex';
                                $targetValue = 'row.'.$targetField;
                                if (($col['field'] ?? '') !== $targetField || ($col['value'] ?? '') !== $targetValue) {
                                    $col['field'] = $targetField;
                                    $col['value'] = $targetValue;
                                    $changedJson = true;
                                }
                            }
                            unset($col);
                        }
                        unset($block);

                        if ($changedJson) {
                            $newJsonStr = json_encode($json, JSON_UNESCAPED_UNICODE);
                        }
                    }
                }

                if ($newHtml !== $html || $newJsonStr !== $jsonStr) {
                    if ($hasVersions) {
                        $now = now();
                        $db->table('template_versions')->insert([
                            'template_id' => $tpl->id,
                            'report_data_source_id' => $tpl->report_data_source_id ?? null,
                            'parameter_defaults' => $tpl->parameter_defaults ?? null,
                            'version' => (string) ($tpl->version ?? '1.0'),
                            'content_json' => $tpl->content_json,
                            'content_html' => $tpl->content_html,
                            'css' => $tpl->css,
                            'note' => '2026_12_31_180000 '.($rollback ? 'rollback' : 'apply').' R634 merged GroupIndex STT',
                            'updated_by' => null,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                    $db->table('templates')->where('id', $tpl->id)->update([
                        'content_html' => $newHtml,
                        'content_json' => $newJsonStr,
                        'updated_at' => now(),
                    ]);
                }
            }
        });
    }
};
