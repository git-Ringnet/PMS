<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Excel Tasks 516, 588, 595 — Report stored-procedure parity, MySQL 8 safety & template layout fixes:
 * - Task 516 (516-A / EXPECTED_ROOM_REVENUE_NIGHT_AUDIT / tpl #50):
 *   + Bind any RM bill with a room_night_bills row (is_room_night IN (0, 1)) strictly to rnb.date
 *     so late-out/surcharge bills posted next day never leak onto the departure date.
 *   + Replace stale ActutalNumOfDays projection with EffectiveDepartureDate
 *     (GREATEST(departure_date, CheckoutDate) for active status 0/1; CheckoutDate/departure_date for 2/100).
 *   + Restrict planned Day Use to active rooms (status IN (0, 1)) explicitly flagged is_day_use=1,
 *     eliminating checked-out unpaid Day Use & lateCheckIn phantom rows while preserving paid Day Use.
 *   + Restrict non-planned rooms (checked-out/moved) to posted non-zero RM revenue and posted
 *     booking_room_services only (drops NV2941 0.00 row on Navy; preserves active FOC rooms).
 *   + Widen ArrivalDate/DepartureDate to 10% (nowrap) & RateTotal to 10% on EXPECTED_ROOM_REVENUE_REFERENCE.
 * - Task 588 (588-A / REVENUE_ARMY / tpl #53):
 *   + Eliminate all MySQL 8 hazards: zero CREATE TEMPORARY TABLE ... AS (GTID 1786), zero reopened
 *     temp tables (1137), zero collation mix (1267), iterative date table instead of recursive CTE.
 *   + Complete unbilled supplementary revenue for pre-check-in / active rooms: booking_room_services
 *     (including legacy SP2102 rows with is_posted=1, service_bill_id IS NULL), child breakfast
 *     surcharges (booking_child_breakfast_details -> Booking_BFChildSetServiceId / BD), ExtraBed
 *     fallback from booking_rooms, BC in BreakfastSurchargeToday, active Day Use.
 *   + Keep COUNT(br.room_number) per legacy sp_292 parity; upgrade REVENUE_ARMY_REFERENCE font stack to Roboto.
 * - Task 595 (595-A & 595-Map-A / TOTAL_REVENUE / tpl #65):
 *   + Fix MySQL 8 collation join hazard on payment_methods and filter strings in rpt_total_revenue.
 *   + Add data-pms-keep-together="1" to .tr-chart in content_html & content_json and remove the
 *     2026_12_15_112000 display:table/table-row-group screen override (DomPDF retains #pms-pdf-override)
 *     so the pie chart + 2-column legend never split across pages on Viewer/Print/PNG/PDF.
 *
 * Single-connection reversible migration using DB::connection($this->getConnection()).
 */
return new class extends Migration
{
    private const CSS_ERR_NOWRAP_START = '/* pms:tasks_516_588_595_err_nowrap_start */';
    private const CSS_ERR_NOWRAP_END = '/* pms:tasks_516_588_595_err_nowrap_end */';
    private const CSS_RA_FONT_START = '/* pms:tasks_516_588_595_ra_font_start */';
    private const CSS_RA_FONT_END = '/* pms:tasks_516_588_595_ra_font_end */';
    private const CSS_TR_CHART_START = '/* pms:tasks_516_588_595_tr_chart_start */';
    private const CSS_TR_CHART_END = '/* pms:tasks_516_588_595_tr_chart_end */';
    private const TR_TABLE_OVERRIDE_OLD = '.tr-chart { display: table; margin: 14px auto 0; page-break-inside: avoid; } .tr-chart-image, .tr-legend { display: table-cell; vertical-align: middle; } .tr-legend tbody { display: table-row-group; }';
    private const TR_TABLE_OVERRIDE_REMOVED = '/* pms:tasks_516_588_595_tr_table_override_removed */';

    public function up(): void
    {
        $db = DB::connection($this->getConnection());

        if (in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->installNewProcedures($db);
        }

        $this->patchTemplates($db, false);
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());

        $this->patchTemplates($db, true);

        if (in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->restorePreviousProcedures($db);
        }
    }

    private function installNewProcedures($db): void
    {
        $db->unprepared('DROP PROCEDURE IF EXISTS `rpt_expected_room_revenue_night_audit`');
        $db->unprepared($this->newExpectedRoomRevenueSql());

        $db->unprepared('DROP PROCEDURE IF EXISTS `rpt_revenue_army`');
        $db->unprepared($this->newRevenueArmySql());

        $db->unprepared('DROP PROCEDURE IF EXISTS `rpt_total_revenue`');
        $db->unprepared($this->newTotalRevenueSql());
    }

    private function restorePreviousProcedures($db): void
    {
        $db->unprepared('DROP PROCEDURE IF EXISTS `rpt_expected_room_revenue_night_audit`');
        $db->unprepared($this->previousExpectedRoomRevenueSql());

        $db->unprepared('DROP PROCEDURE IF EXISTS `rpt_revenue_army`');
        $db->unprepared($this->previousRevenueArmySql());

        $db->unprepared('DROP PROCEDURE IF EXISTS `rpt_total_revenue`');
        $db->unprepared($this->previousTotalRevenueSql());
    }

    private function patchTemplates($db, bool $rollback): void
    {
        $schema = $db->getSchemaBuilder();
        if (! $schema->hasTable('templates')) {
            return;
        }
        $hasVersions = $schema->hasTable('template_versions');

        $this->patchExpectedRoomRevenueTemplate($db, $hasVersions, $rollback);
        $this->patchRevenueArmyTemplate($db, $hasVersions, $rollback);
        $this->patchTotalRevenueTemplate($db, $hasVersions, $rollback);
    }

    private function snapshot($db, object $tpl, string $note): void
    {
        $now = now();
        $db->table('template_versions')->insert([
            'template_id' => $tpl->id,
            'report_data_source_id' => $tpl->report_data_source_id ?? null,
            'parameter_defaults' => $tpl->parameter_defaults ?? null,
            'version' => (string) ($tpl->version ?? '1.0'),
            'content_json' => $tpl->content_json,
            'content_html' => $tpl->content_html,
            'css' => $tpl->css,
            'note' => $note,
            'updated_by' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function upsertCssBlock(string $css, string $start, string $end, string $block, bool $rollback): string
    {
        $pattern = '/\r?\n?' . preg_quote($start, '/') . '.*?' . preg_quote($end, '/') . '/s';
        $cleaned = preg_replace($pattern, '', $css) ?? $css;
        if ($rollback) {
            return rtrim($cleaned) . ($cleaned !== '' ? "\n" : '');
        }

        return rtrim($cleaned) . "\n\n" . $start . "\n" . trim($block) . "\n" . $end . "\n";
    }

    private function patchExpectedRoomRevenueTemplate($db, bool $hasVersions, bool $rollback): void
    {
        $tpl = $db->table('templates')->where('report', 'EXPECTED_ROOM_REVENUE_REFERENCE')->first();
        if (! $tpl) {
            return;
        }

        $oldColgroup = '<colgroup><col style="width:4%"><col style="width:8%"><col style="width:16%"><col style="width:6%"><col style="width:8%"><col style="width:8%"><col style="width:6%"><col style="width:16%"><col style="width:9%"><col style="width:10%"><col style="width:9%"></colgroup>';
        $newColgroup = '<colgroup><col style="width:4%"><col style="width:8%"><col style="width:14%"><col style="width:6%"><col style="width:10%"><col style="width:10%"><col style="width:5%"><col style="width:15%"><col style="width:10%"><col style="width:10%"><col style="width:8%"></colgroup>';

        $html = (string) ($tpl->content_html ?? '');
        [$cgFrom, $cgTo] = $rollback ? [$newColgroup, $oldColgroup] : [$oldColgroup, $newColgroup];
        if (str_contains($html, $cgFrom)) {
            $html = str_replace($cgFrom, $cgTo, $html);
        }

        $widths = $rollback
            ? [
                'STT' => '4%', 'BookingCode' => '8%', 'Guest' => '16%', 'Room' => '6%',
                'ArrivalDate' => '8%', 'DepartureDate' => '8%', 'ServiceId' => '6%',
                'ServiceName' => '16%', 'RateTotal' => '9%', 'Company' => '10%', 'NoteBooking' => '9%',
            ]
            : [
                'STT' => '4%', 'BookingCode' => '8%', 'Guest' => '14%', 'Room' => '6%',
                'ArrivalDate' => '10%', 'DepartureDate' => '10%', 'ServiceId' => '5%',
                'ServiceName' => '15%', 'RateTotal' => '10%', 'Company' => '10%', 'NoteBooking' => '8%',
            ];

        $jsonStr = $tpl->content_json;
        if (is_string($jsonStr) && $jsonStr !== '') {
            $json = json_decode($jsonStr, true);
            if (is_array($json) && isset($json['detail']) && is_array($json['detail'])) {
                $changedJson = false;
                foreach ($json['detail'] as &$block) {
                    if (($block['id'] ?? '') !== 'expected_room_revenue_table' || empty($block['columns']) || ! is_array($block['columns'])) {
                        continue;
                    }
                    foreach ($block['columns'] as &$col) {
                        $field = $col['field'] ?? '';
                        if (isset($widths[$field]) && ($col['width'] ?? null) !== $widths[$field]) {
                            $col['width'] = $widths[$field];
                            $changedJson = true;
                        }
                    }
                    unset($col);
                }
                unset($block);
                if ($changedJson) {
                    $jsonStr = json_encode($json, JSON_UNESCAPED_UNICODE);
                }
            }
        }

        $cssBlock = <<<'CSS'
.expected-room-revenue-table tbody td:nth-child(5),
.expected-room-revenue-table tbody td:nth-child(6) {
  text-align: center;
  white-space: nowrap;
}
CSS;
        $css = $this->upsertCssBlock((string) ($tpl->css ?? ''), self::CSS_ERR_NOWRAP_START, self::CSS_ERR_NOWRAP_END, $cssBlock, $rollback);

        if ($html !== $tpl->content_html || $jsonStr !== $tpl->content_json || $css !== $tpl->css) {
            if ($hasVersions) {
                $this->snapshot($db, $tpl, '2026_12_22_100000 ' . ($rollback ? 'rollback' : 'apply') . ' Task 516 expected room revenue date widths & nowrap');
            }
            $db->table('templates')->where('id', $tpl->id)->update([
                'content_html' => $html,
                'content_json' => $jsonStr,
                'css' => $css,
                'updated_at' => now(),
            ]);
        }
    }

    private function patchRevenueArmyTemplate($db, bool $hasVersions, bool $rollback): void
    {
        $tpl = $db->table('templates')->where('report', 'REVENUE_ARMY_REFERENCE')->first();
        if (! $tpl) {
            return;
        }

        $cssBlock = <<<'CSS'
body, .report-header-band, .hotel-information, .report-title, .report-period,
.revenue-army-table, .revenue-army-table th, .revenue-army-table td,
.location-date, .signature-grid {
  font-family: Roboto, "DejaVu Sans", Arial, Helvetica, sans-serif;
}
CSS;
        $css = $this->upsertCssBlock((string) ($tpl->css ?? ''), self::CSS_RA_FONT_START, self::CSS_RA_FONT_END, $cssBlock, $rollback);

        if ($css !== $tpl->css) {
            if ($hasVersions) {
                $this->snapshot($db, $tpl, '2026_12_22_100000 ' . ($rollback ? 'rollback' : 'apply') . ' Task 588 revenue army Roboto font stack');
            }
            $db->table('templates')->where('id', $tpl->id)->update([
                'css' => $css,
                'updated_at' => now(),
            ]);
        }
    }

    private function patchTotalRevenueTemplate($db, bool $hasVersions, bool $rollback): void
    {
        $tpl = $db->table('templates')->where('report', 'TOTAL_REVENUE_REFERENCE')->first();
        if (! $tpl) {
            return;
        }

        $oldChartOpen = '<div class="tr-chart">';
        $newChartOpen = '<div class="tr-chart" data-pms-keep-together="1">';

        $html = (string) ($tpl->content_html ?? '');
        if ($rollback) {
            if (str_contains($html, $newChartOpen)) {
                $html = str_replace($newChartOpen, $oldChartOpen, $html);
            }
        } else {
            if (str_contains($html, $oldChartOpen) && ! str_contains($html, $newChartOpen)) {
                $html = str_replace($oldChartOpen, $newChartOpen, $html);
            }
        }

        $jsonStr = $tpl->content_json;
        if (is_string($jsonStr) && $jsonStr !== '') {
            $json = json_decode($jsonStr, true);
            if (is_array($json) && isset($json['detail']) && is_array($json['detail'])) {
                $changedJson = false;
                foreach ($json['detail'] as &$block) {
                    if (($block['id'] ?? '') !== 'total_revenue_chart' || ! is_string($block['content'] ?? null)) {
                        continue;
                    }
                    $content = $block['content'];
                    if ($rollback) {
                        if (str_contains($content, $newChartOpen)) {
                            $block['content'] = str_replace($newChartOpen, $oldChartOpen, $content);
                            $changedJson = true;
                        }
                    } else {
                        if (str_contains($content, $oldChartOpen) && ! str_contains($content, $newChartOpen)) {
                            $block['content'] = str_replace($oldChartOpen, $newChartOpen, $content);
                            $changedJson = true;
                        }
                    }
                }
                unset($block);
                if ($changedJson) {
                    $jsonStr = json_encode($json, JSON_UNESCAPED_UNICODE);
                }
            }
        }

        $css = (string) ($tpl->css ?? '');
        if ($rollback) {
            $css = $this->upsertCssBlock($css, self::CSS_TR_CHART_START, self::CSS_TR_CHART_END, '', true);
            if (str_contains($css, self::TR_TABLE_OVERRIDE_REMOVED)) {
                $css = str_replace(self::TR_TABLE_OVERRIDE_REMOVED, self::TR_TABLE_OVERRIDE_OLD, $css);
            }
        } else {
            if (str_contains($css, self::TR_TABLE_OVERRIDE_OLD)) {
                $css = str_replace(self::TR_TABLE_OVERRIDE_OLD, self::TR_TABLE_OVERRIDE_REMOVED, $css);
            }
            $cssBlock = <<<'CSS'
.tr-chart {
  display: flex;
  justify-content: center;
  align-items: center;
  gap: 28px;
  margin-top: 14px;
  page-break-inside: avoid;
  break-inside: avoid;
}
.tr-chart-image {
  display: block;
}
.tr-legend {
  display: table;
  width: auto !important;
}
.tr-legend tbody {
  display: grid;
  grid-template-columns: repeat(2, auto);
  column-gap: 18px;
  padding: 6px 8px;
}
CSS;
            $css = $this->upsertCssBlock($css, self::CSS_TR_CHART_START, self::CSS_TR_CHART_END, $cssBlock, false);
        }

        if ($html !== $tpl->content_html || $jsonStr !== $tpl->content_json || $css !== $tpl->css) {
            if ($hasVersions) {
                $this->snapshot($db, $tpl, '2026_12_22_100000 ' . ($rollback ? 'rollback' : 'apply') . ' Task 595 total revenue keep-together chart & flex legend');
            }
            $db->table('templates')->where('id', $tpl->id)->update([
                'content_html' => $html,
                'content_json' => $jsonStr,
                'css' => $css,
                'updated_at' => now(),
            ]);
        }
    }

    private function newExpectedRoomRevenueSql(): string
    {
        return <<<'SQL'
CREATE PROCEDURE `rpt_expected_room_revenue_night_audit`(IN p_date DATE)
    READS SQL DATA
BEGIN
    DECLARE v_prefix VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT '';
    DECLARE v_posted_room_ids MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT '';

    SET SESSION group_concat_max_len = 1048576;

    SET v_prefix = COALESCE((
        SELECT NULLIF(prefix_booking_id, '')
        FROM hotel_settings
        ORDER BY id
        LIMIT 1
    ), '');

    SELECT COALESCE(GROUP_CONCAT(DISTINCT rid), '') INTO v_posted_room_ids
    FROM (
        SELECT COALESCE(NULLIF(NULLIF(TRIM(sb0.RentalRoomId1), ''), '0'), NULLIF(NULLIF(TRIM(sb0.RentalRoomId2), ''), '0')) AS rid
        FROM room_night_bills rnb0
        INNER JOIN service_bills sb0 ON sb0.Ma = rnb0.bill_id
        WHERE COALESCE(rnb0.is_room_night, 0) IN (0, 1)
          AND rnb0.date = p_date
          AND COALESCE(sb0.Edit, 0) = 0
          AND sb0.ServiceId = 'RM'
        UNION
        SELECT COALESCE(NULLIF(NULLIF(TRIM(sb0.RentalRoomId1), ''), '0'), NULLIF(NULLIF(TRIM(sb0.RentalRoomId2), ''), '0')) AS rid
        FROM service_bills sb0
        WHERE sb0.ServiceId = 'RM'
          AND COALESCE(sb0.Edit, 0) = 0
          AND sb0.Date >= p_date
          AND sb0.Date < DATE_ADD(p_date, INTERVAL 1 DAY)
          AND NOT EXISTS (
              SELECT 1
              FROM room_night_bills rnb1
              WHERE rnb1.bill_id = sb0.Ma
          )
    ) posted_rm_scope
    WHERE rid IS NOT NULL AND rid <> '';

    WITH room_base AS (
        SELECT
            br.id AS BookingRoomId,
            br.booking_id AS BookingId,
            br.room_number AS Room,
            br.arrival_date AS ArrivalDate,
            CASE
                WHEN br.status IN (0, 1) THEN GREATEST(
                    COALESCE(br.departure_date, DATE(br.CheckoutDate), br.arrival_date),
                    COALESCE(DATE(br.CheckoutDate), br.departure_date, br.arrival_date)
                )
                ELSE COALESCE(DATE(br.CheckoutDate), br.departure_date, br.arrival_date)
            END AS EffectiveDepartureDate,
            br.status AS RoomStatus,
            IF(COALESCE(br.is_day_use, 0) = 1 OR COALESCE(b.is_day_use, 0) = 1, 1, 0) AS IsDayUse,
            br.note AS RoomNote,
            br.rate AS RoomRate,
            b.booking_name AS BookingName,
            b.company_id AS CompanyId,
            b.note AS BookingNote
        FROM booking_rooms br
        INNER JOIN bookings b
            ON b.id = br.booking_id
           AND b.deleted_at IS NULL
           AND COALESCE(b.status, 0) NOT IN (3, 4)
        LEFT JOIN registration_statuses rs
            ON rs.booking_status_id = b.registration_status_id
        LEFT JOIN rooms r
            ON r.room_number COLLATE utf8mb4_unicode_ci = br.room_number COLLATE utf8mb4_unicode_ci
        WHERE br.status IN (0, 1, 2, 100)
          AND br.deleted_at IS NULL
          AND COALESCE(rs.is_availability, 1) = 1
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
          AND COALESCE(b.is_service_only, 0) = 0
    ), eligible_rooms AS (
        SELECT
            rb.BookingRoomId,
            rb.BookingId,
            rb.Room,
            rb.ArrivalDate,
            rb.EffectiveDepartureDate,
            rb.RoomStatus,
            IF(
                rb.RoomStatus IN (0, 1)
                AND (
                    (rb.ArrivalDate <= p_date AND rb.EffectiveDepartureDate > p_date)
                    OR (rb.ArrivalDate = p_date AND rb.EffectiveDepartureDate = p_date AND rb.IsDayUse = 1)
                ),
                1,
                0
            ) AS IsPlannedStay,
            rb.RoomNote,
            rb.RoomRate,
            rb.BookingName,
            rb.CompanyId,
            rb.BookingNote
        FROM room_base rb
        WHERE (
            rb.RoomStatus IN (0, 1)
            AND (
                (rb.ArrivalDate <= p_date AND rb.EffectiveDepartureDate > p_date)
                OR (rb.ArrivalDate = p_date AND rb.EffectiveDepartureDate = p_date AND rb.IsDayUse = 1)
            )
        )
        OR (v_posted_room_ids <> '' AND FIND_IN_SET(rb.BookingRoomId COLLATE utf8mb4_unicode_ci, v_posted_room_ids) > 0)
    ), posted_bill_ids AS (
        SELECT night.bill_id AS BillId
        FROM room_night_bills night
        WHERE night.date = p_date
          AND COALESCE(night.is_room_night, 0) IN (0, 1)
        UNION
        SELECT bill.Ma AS BillId
        FROM service_bills bill
        WHERE bill.Date >= p_date
          AND bill.Date < DATE_ADD(p_date, INTERVAL 1 DAY)
          AND NOT EXISTS (
              SELECT 1
              FROM room_night_bills night
              WHERE night.bill_id = bill.Ma
          )
    ), posted_rm_raw AS (
        SELECT
            sb.Ma AS SourceId,
            COALESCE(sbd.Ma, 0) AS DetailNo,
            COALESCE(NULLIF(NULLIF(TRIM(sb.RentalRoomId1), ''), '0'), NULLIF(NULLIF(TRIM(sb.RentalRoomId2), ''), '0')) AS BookingRoomId,
            COALESCE(sbd.DescriptionServive, sb.DescriptionServive, 'Dịch vụ phòng nghỉ') AS ServiceName,
            CASE
                WHEN rnb.rate IS NULL THEN CASE
                    WHEN sb.ServiceId = 'RM' AND EXISTS (
                        SELECT 1
                        FROM service_bill_details bf_s
                        WHERE bf_s.BillServiceId = sb.Ma
                          AND COALESCE(bf_s.ServiceId, 'RM') <> 'RM'
                    ) THEN CASE
                        WHEN sbd.Ma IS NULL OR sbd.Ma = (
                            SELECT MIN(rm.Ma)
                            FROM service_bill_details rm
                            WHERE rm.BillServiceId = sb.Ma
                              AND COALESCE(rm.ServiceId, sb.ServiceId) = 'RM'
                        ) THEN COALESCE(sb.Amount, 0)
                        ELSE 0
                    END
                    ELSE COALESCE(sbd.Amount, sb.Amount, 0)
                END
                WHEN sbd.Ma IS NULL OR sbd.Ma = (
                    SELECT MIN(rm.Ma)
                    FROM service_bill_details rm
                    WHERE rm.BillServiceId = sb.Ma
                      AND COALESCE(rm.ServiceId, sb.ServiceId) = 'RM'
                ) THEN rnb.rate
                ELSE 0
            END AS RateTotal,
            COALESCE(sb.Guest, '') AS GuestSnapshot
        FROM posted_bill_ids candidate
        INNER JOIN service_bills sb ON sb.Ma = candidate.BillId
        LEFT JOIN service_bill_details sbd ON sbd.BillServiceId = sb.Ma
        LEFT JOIN room_night_bills rnb
            ON rnb.bill_id = sb.Ma
           AND rnb.date = p_date
           AND COALESCE(rnb.is_room_night, 0) IN (0, 1)
        WHERE COALESCE(sb.Edit, 0) = 0
          AND COALESCE(sbd.ServiceId, sb.ServiceId) = 'RM'
    ), posted_rm AS (
        SELECT
            MIN(SourceId) AS SourceId,
            MIN(DetailNo) AS DetailNo,
            BookingRoomId,
            'RM' AS ServiceId,
            MAX(ServiceName) AS ServiceName,
            SUM(RateTotal) AS RateTotal,
            MAX(GuestSnapshot) AS GuestSnapshot
        FROM posted_rm_raw
        WHERE BookingRoomId IS NOT NULL
        GROUP BY BookingRoomId
    ), room_revenue AS (
        SELECT
            COALESCE(posted.SourceId, 0) AS SourceId,
            COALESCE(posted.DetailNo, 0) AS DetailNo,
            er.BookingRoomId,
            'RM' AS ServiceId,
            COALESCE(posted.ServiceName, 'Dịch vụ phòng nghỉ') AS ServiceName,
            CASE
                WHEN er.IsPlannedStay = 1 THEN COALESCE(
                    posted.RateTotal,
                    (
                        SELECT SUM(COALESCE(brs.total_amount, brs.quantity * brs.rate))
                        FROM booking_room_services brs
                        WHERE brs.booking_room_id = er.BookingRoomId
                          AND brs.service_code = 'RM'
                          AND brs.service_date >= p_date
                          AND brs.service_date < DATE_ADD(p_date, INTERVAL 1 DAY)
                          AND brs.deleted_at IS NULL
                          AND brs.quantity <> 0
                          AND brs.service_bill_id IS NULL /* SP2102 may retain its posted flag without a bill link */
                    ),
                    NULLIF(er.RoomRate, 0),
                    (
                        SELECT rnb2.rate
                        FROM room_night_bills rnb2
                        INNER JOIN service_bills sb2 ON sb2.Ma = rnb2.bill_id
                        WHERE sb2.RentalRoomId1 = er.BookingRoomId
                          AND COALESCE(sb2.Edit, 0) = 0
                        ORDER BY rnb2.date DESC
                        LIMIT 1
                    ),
                    0
                )
                ELSE posted.RateTotal
            END AS RateTotal,
            COALESCE(posted.GuestSnapshot, '') AS GuestSnapshot
        FROM (
            SELECT DISTINCT BookingRoomId, RoomRate, IsPlannedStay
            FROM eligible_rooms
        ) er
        LEFT JOIN posted_rm posted
            ON posted.BookingRoomId COLLATE utf8mb4_unicode_ci = er.BookingRoomId COLLATE utf8mb4_unicode_ci
        WHERE er.IsPlannedStay = 1
           OR (posted.BookingRoomId IS NOT NULL AND COALESCE(posted.RateTotal, 0) <> 0)
    ), child_service AS (
        SELECT COALESCE((
            SELECT NULLIF(NULLIF(TRIM(hc.value), ''), '0')
            FROM hotel_configs hc
            WHERE hc.name = 'Booking_BFChildSetServiceId'
            LIMIT 1
        ), 'BD') COLLATE utf8mb4_unicode_ci AS ServiceId
    ), configured_services AS (
        SELECT
            brs.id AS SourceId,
            brs.booking_room_id AS BookingRoomId,
            brs.service_code AS ServiceId,
            NULLIF(brs.service_name, '') AS ServiceName,
            COALESCE(brs.total_amount, brs.quantity * brs.rate, 0) AS RateTotal
        FROM booking_room_services brs
        INNER JOIN eligible_rooms er
            ON er.BookingRoomId = brs.booking_room_id
        LEFT JOIN service_bills bill
            ON bill.Ma = brs.service_bill_id
        WHERE brs.deleted_at IS NULL
          AND brs.service_code <> 'RM'
          AND brs.quantity <> 0
          AND brs.service_date >= p_date
          AND brs.service_date < DATE_ADD(p_date, INTERVAL 1 DAY)
          AND (
              (er.RoomStatus IN (0, 1) AND (bill.Ma IS NULL OR (COALESCE(bill.Edit, 0) = 0 AND bill.Status NOT IN (3, 4))))
              OR (er.RoomStatus IN (2, 100) AND bill.Ma IS NOT NULL AND COALESCE(bill.Edit, 0) = 0 AND bill.Status NOT IN (3, 4))
          )
    ), additional_service_lines AS (
        SELECT SourceId, BookingRoomId, ServiceId, ServiceName, RateTotal
        FROM configured_services
        UNION ALL
        SELECT
            breakfast.id,
            child.booking_room_id,
            child_service.ServiceId,
            'Phụ thu ăn sáng trẻ em',
            breakfast.amount
        FROM booking_child_breakfast_details breakfast
        INNER JOIN booking_children child ON child.id = breakfast.booking_child_id
        INNER JOIN eligible_rooms er ON er.BookingRoomId = child.booking_room_id
        CROSS JOIN child_service
        WHERE er.RoomStatus IN (0, 1)
          AND breakfast.service_date = p_date
          AND breakfast.breakfast = 1
          AND breakfast.is_extra_charge = 1
          AND COALESCE(breakfast.is_free, 0) = 0
          AND breakfast.amount > 0
          AND COALESCE(child.child_status, 0) IN (0, 1)
          AND COALESCE(child.age_group, '') <> 'baby'
          AND NOT EXISTS (
              SELECT 1
              FROM configured_services cfg
              WHERE cfg.BookingRoomId = child.booking_room_id
                AND cfg.ServiceId COLLATE utf8mb4_unicode_ci = child_service.ServiceId COLLATE utf8mb4_unicode_ci
          )
    ), report_rows AS (
        SELECT * FROM room_revenue
        UNION ALL
        SELECT MIN(SourceId), 0, BookingRoomId, ServiceId, MAX(ServiceName), SUM(RateTotal), ''
        FROM additional_service_lines
        GROUP BY BookingRoomId, ServiceId
    ), primary_guest AS (
        SELECT
            booking_room_id,
            guest_id,
            ROW_NUMBER() OVER (PARTITION BY booking_room_id ORDER BY is_primary DESC, id ASC) AS row_no
        FROM booking_room_guests
        WHERE COALESCE(status, 0) <> 3
    )
    SELECT
        ROW_NUMBER() OVER (ORDER BY rr.ServiceId <> 'RM', rr.ServiceId, er.Room, er.BookingId, rr.SourceId, rr.DetailNo) AS STT,
        CONCAT(v_prefix, er.BookingId) AS BookingCode,
        COALESCE(NULLIF(rr.GuestSnapshot, ''), NULLIF(TRIM(g.full_name), ''), er.BookingName, '') AS Guest,
        COALESCE(er.Room, '') AS Room,
        DATE_FORMAT(er.ArrivalDate, '%d/%m/%Y') AS ArrivalDate,
        DATE_FORMAT(er.EffectiveDepartureDate, '%d/%m/%Y') AS DepartureDate,
        rr.ServiceId,
        COALESCE(NULLIF(hs.name, ''), NULLIF(rr.ServiceName, ''), rr.ServiceId, '') AS ServiceName,
        rr.RateTotal,
        COALESCE(c.name, c.trading_name, c.code, '') AS Company,
        COALESCE(NULLIF(er.RoomNote, ''), er.BookingNote, '') AS NoteBooking
    FROM report_rows rr
    INNER JOIN eligible_rooms er
        ON er.BookingRoomId COLLATE utf8mb4_unicode_ci = rr.BookingRoomId COLLATE utf8mb4_unicode_ci
    LEFT JOIN primary_guest pg
        ON pg.booking_room_id = er.BookingRoomId
       AND pg.row_no = 1
    LEFT JOIN guests g ON g.id = pg.guest_id
    LEFT JOIN hotel_services hs
        ON hs.code COLLATE utf8mb4_unicode_ci = rr.ServiceId COLLATE utf8mb4_unicode_ci
       AND hs.id = (
           SELECT MIN(hs0.id)
           FROM hotel_services hs0
           WHERE hs0.code COLLATE utf8mb4_unicode_ci = rr.ServiceId COLLATE utf8mb4_unicode_ci
       )
    LEFT JOIN companies c ON c.id = er.CompanyId
    ORDER BY rr.ServiceId <> 'RM', rr.ServiceId, er.Room, er.BookingId, rr.SourceId, rr.DetailNo;
END
SQL;
    }

    private function newRevenueArmySql(): string
    {
        return <<<'SQL'
CREATE PROCEDURE `rpt_revenue_army`(
    IN p_date VARCHAR(20),
    IN p_company_id VARCHAR(50),
    IN p_booking_id VARCHAR(50)
)
    READS SQL DATA
BEGIN
    DECLARE v_report_date DATE;
    DECLARE v_system_date DATE;
    DECLARE v_proj_start DATE;
    DECLARE v_dt DATE;
    DECLARE v_guard INT DEFAULT 0;
    DECLARE v_prefix VARCHAR(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT '';
    DECLARE v_company_id VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT '';
    DECLARE v_booking_id VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT '';
    DECLARE v_child_bf_code VARCHAR(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'BD';

    SET SESSION group_concat_max_len = 65535;

    SET v_company_id = COALESCE(TRIM(p_company_id), '') COLLATE utf8mb4_unicode_ci;
    SET v_booking_id = COALESCE(TRIM(p_booking_id), '') COLLATE utf8mb4_unicode_ci;

    SELECT COALESCE(MAX(DATE(system_date)), CURRENT_DATE()) INTO v_system_date
    FROM system_date_rolls;

    SET v_report_date = CASE
        WHEN p_date IS NULL OR TRIM(p_date) = '' THEN v_system_date
        WHEN p_date LIKE '%/%' THEN STR_TO_DATE(LEFT(TRIM(p_date), 10), '%d/%m/%Y')
        ELSE STR_TO_DATE(LEFT(TRIM(p_date), 10), '%Y-%m-%d')
    END;
    SET v_report_date = COALESCE(v_report_date, v_system_date, CURRENT_DATE());
    SET v_proj_start = LEAST(v_report_date, COALESCE(v_system_date, v_report_date));

    SET v_prefix = COALESCE((
        SELECT NULLIF(prefix_booking_id, '')
        FROM hotel_settings
        ORDER BY id
        LIMIT 1
    ), '');

    SET v_child_bf_code = COALESCE((
        SELECT NULLIF(NULLIF(UPPER(TRIM(hc.value)), ''), '0')
        FROM hotel_configs hc
        WHERE hc.name = 'Booking_BFChildSetServiceId'
        LIMIT 1
    ), 'BD');

    DROP TEMPORARY TABLE IF EXISTS tmp_ra_day_billed;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_cand_bookings;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_room_agg;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_bookings;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_rooms;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_dates;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_bills;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_billed_rm_dates;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_billed_svc_dates;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_brs_rm;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_brs_svc_dates;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_rev_lines;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_rev_details;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_payments;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_pay_details;

    CREATE TEMPORARY TABLE tmp_ra_day_billed (
        booking_id BIGINT NOT NULL PRIMARY KEY
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    INSERT IGNORE INTO tmp_ra_day_billed (booking_id)
    SELECT DISTINCT COALESCE(br2.booking_id, br1.booking_id, NULLIF(sb.RegisterID2, 0), NULLIF(sb.RegisterId1, 0)) AS booking_id
    FROM service_bills sb
    LEFT JOIN booking_rooms br2 ON br2.id = sb.RentalRoomId2
    LEFT JOIN booking_rooms br1 ON br1.id = sb.RentalRoomId1
    WHERE COALESCE(sb.Edit, 0) = 0
      AND sb.Date >= CAST(v_report_date AS DATETIME)
      AND sb.Date < DATE_ADD(CAST(v_report_date AS DATETIME), INTERVAL 1 DAY)
      AND COALESCE(br2.booking_id, br1.booking_id, NULLIF(sb.RegisterID2, 0), NULLIF(sb.RegisterId1, 0)) IS NOT NULL;

    INSERT IGNORE INTO tmp_ra_day_billed (booking_id)
    SELECT DISTINCT br.booking_id
    FROM booking_room_services brs
    INNER JOIN booking_rooms br ON br.id = brs.booking_room_id
    INNER JOIN bookings b0 ON b0.id = br.booking_id
    WHERE brs.deleted_at IS NULL
      AND br.deleted_at IS NULL
      AND b0.deleted_at IS NULL
      AND COALESCE(b0.status, 0) <> 3
      AND COALESCE(br.status, 0) IN (0, 1)
      AND brs.service_bill_id IS NULL
      AND COALESCE(brs.quantity, 0) <> 0
      AND DATE(brs.service_date) = v_report_date
      AND br.booking_id IS NOT NULL;

    INSERT IGNORE INTO tmp_ra_day_billed (booking_id)
    SELECT DISTINCT br.booking_id
    FROM booking_child_breakfast_details d
    INNER JOIN booking_children child ON child.id = d.booking_child_id
    INNER JOIN booking_rooms br ON br.id = child.booking_room_id
    INNER JOIN bookings b0 ON b0.id = br.booking_id
    WHERE br.deleted_at IS NULL
      AND b0.deleted_at IS NULL
      AND COALESCE(b0.status, 0) <> 3
      AND COALESCE(br.status, 0) IN (0, 1)
      AND COALESCE(child.child_status, 0) IN (0, 1)
      AND COALESCE(child.age_group, '') <> 'baby'
      AND d.breakfast = 1
      AND d.is_extra_charge = 1
      AND COALESCE(d.is_free, 0) = 0
      AND d.amount > 0
      AND d.service_date = v_report_date
      AND br.booking_id IS NOT NULL;

    CREATE TEMPORARY TABLE tmp_ra_cand_bookings (
        booking_id BIGINT NOT NULL PRIMARY KEY,
        booking_name TEXT NULL,
        arrival_date DATE NULL,
        departure_date DATE NULL,
        company_id BIGINT NULL,
        is_day_use TINYINT(1) NOT NULL DEFAULT 0
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    INSERT INTO tmp_ra_cand_bookings (booking_id, booking_name, arrival_date, departure_date, company_id, is_day_use)
    SELECT
        b.id,
        b.booking_name,
        b.arrival_date,
        COALESCE(b.departure_date, DATE_ADD(b.arrival_date, INTERVAL COALESCE(b.num_of_days, 0) DAY)),
        b.company_id,
        IF(COALESCE(b.is_day_use, 0) = 1, 1, 0)
    FROM bookings b
    LEFT JOIN tmp_ra_day_billed billed ON billed.booking_id = b.id
    WHERE b.deleted_at IS NULL
      AND (
          (
              v_report_date BETWEEN b.arrival_date AND COALESCE(b.departure_date, DATE_ADD(b.arrival_date, INTERVAL COALESCE(b.num_of_days, 0) DAY))
              AND COALESCE(b.status, 0) <> 3
          )
          OR billed.booking_id IS NOT NULL
      )
      AND (
          v_company_id IN ('', '0')
          OR (v_company_id REGEXP '^[0-9]+$' AND b.company_id = CAST(v_company_id AS UNSIGNED))
      )
      AND (
          v_booking_id IN ('', '0')
          OR (v_booking_id REGEXP '^[0-9]+$' AND b.id = CAST(v_booking_id AS UNSIGNED))
          OR CONCAT(v_prefix, CAST(b.id AS CHAR)) COLLATE utf8mb4_unicode_ci = v_booking_id
      );

    CREATE TEMPORARY TABLE tmp_ra_room_agg (
        booking_id BIGINT NOT NULL PRIMARY KEY,
        room_count INT NOT NULL DEFAULT 0,
        room_string TEXT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    INSERT INTO tmp_ra_room_agg (booking_id, room_count, room_string)
    SELECT
        br.booking_id,
        COUNT(br.room_number) AS room_count,
        GROUP_CONCAT(br.room_number ORDER BY br.room_number SEPARATOR ', ') AS room_string
    FROM booking_rooms br
    INNER JOIN tmp_ra_cand_bookings cb ON cb.booking_id = br.booking_id
    WHERE br.deleted_at IS NULL
      AND COALESCE(br.status, 0) IN (0, 1, 2, 4, 100)
    GROUP BY br.booking_id;

    CREATE TEMPORARY TABLE tmp_ra_bookings (
        booking_id BIGINT NOT NULL PRIMARY KEY,
        booking_name TEXT NULL,
        arrival_date DATE NULL,
        departure_date DATE NULL,
        room_count INT NOT NULL DEFAULT 0,
        company_name TEXT NULL,
        is_day_use TINYINT(1) NOT NULL DEFAULT 0
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    INSERT INTO tmp_ra_bookings (booking_id, booking_name, arrival_date, departure_date, room_count, company_name, is_day_use)
    SELECT
        cb.booking_id,
        CONCAT(
            COALESCE(cb.booking_name, ''),
            CASE
                WHEN COALESCE(ra.room_count, 0) = 0 OR COALESCE(ra.room_string, '') = '' THEN ''
                ELSE CONCAT(' - ', ra.room_string)
            END
        ) AS booking_name,
        cb.arrival_date,
        cb.departure_date,
        COALESCE(ra.room_count, 0) AS room_count,
        COALESCE(c.name, c.trading_name, c.code, 'KHÁCH LẺ') AS company_name,
        cb.is_day_use
    FROM tmp_ra_cand_bookings cb
    LEFT JOIN tmp_ra_room_agg ra ON ra.booking_id = cb.booking_id
    LEFT JOIN companies c ON c.id = cb.company_id;

    CREATE TEMPORARY TABLE tmp_ra_rooms (
        room_id VARCHAR(64) NOT NULL PRIMARY KEY,
        booking_id BIGINT NOT NULL,
        arrival_date DATE NULL,
        end_date DATE NULL,
        rate DECIMAL(18,2) NOT NULL DEFAULT 0,
        extra_bed_qty INT NOT NULL DEFAULT 0,
        extra_bed_rate DECIMAL(18,2) NOT NULL DEFAULT 0,
        is_day_use TINYINT(1) NOT NULL DEFAULT 0,
        status INT NOT NULL DEFAULT 0,
        KEY idx_ra_rooms_bk (booking_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    INSERT INTO tmp_ra_rooms (room_id, booking_id, arrival_date, end_date, rate, extra_bed_qty, extra_bed_rate, is_day_use, status)
    SELECT
        br.id AS room_id,
        br.booking_id,
        br.arrival_date,
        CASE
            WHEN COALESCE(br.status, 0) IN (0, 1) THEN GREATEST(
                COALESCE(br.departure_date, DATE(br.CheckoutDate), eb.departure_date, br.arrival_date),
                COALESCE(DATE(br.CheckoutDate), br.departure_date, eb.departure_date, br.arrival_date)
            )
            ELSE COALESCE(DATE(br.CheckoutDate), br.departure_date, eb.departure_date, br.arrival_date)
        END AS end_date,
        COALESCE(br.rate, 0) AS rate,
        COALESCE(br.extra_bed_qty, 0) AS extra_bed_qty,
        COALESCE(br.extra_bed_rate, 0) AS extra_bed_rate,
        IF(COALESCE(br.is_day_use, 0) = 1 OR eb.is_day_use = 1, 1, 0) AS is_day_use,
        COALESCE(br.status, 0) AS status
    FROM booking_rooms br
    INNER JOIN tmp_ra_bookings eb ON eb.booking_id = br.booking_id
    WHERE br.deleted_at IS NULL;

    CREATE TEMPORARY TABLE tmp_ra_dates (
        dt DATE NOT NULL PRIMARY KEY
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    SET v_dt = v_proj_start;
    SET v_guard = 0;
    WHILE v_dt <= v_report_date AND v_guard < 366 DO
        INSERT IGNORE INTO tmp_ra_dates (dt) VALUES (v_dt);
        SET v_dt = DATE_ADD(v_dt, INTERVAL 1 DAY);
        SET v_guard = v_guard + 1;
    END WHILE;
    INSERT IGNORE INTO tmp_ra_dates (dt) VALUES (v_report_date);

    CREATE TEMPORARY TABLE tmp_ra_bills (
        Ma BIGINT UNSIGNED NOT NULL PRIMARY KEY,
        ServiceId VARCHAR(64) NOT NULL DEFAULT '',
        rev_date DATE NULL,
        raw_total_amt0 DECIMAL(18,2) NULL,
        raw_amount DECIMAL(18,2) NULL,
        RegisterId1 BIGINT NULL,
        RegisterID2 BIGINT NULL,
        RentalRoomId1 VARCHAR(64) NULL,
        RentalRoomId2 VARCHAR(64) NULL,
        room1_booking_id BIGINT NULL,
        room2_booking_id BIGINT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    INSERT IGNORE INTO tmp_ra_bills
    SELECT sb.Ma, UPPER(COALESCE(sb.ServiceId, '')), DATE(sb.Date), sb.TotalAmount0, sb.Amount,
           sb.RegisterId1, sb.RegisterID2,
           NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0'),
           NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0'),
           NULL, NULL
    FROM service_bills sb
    INNER JOIN tmp_ra_bookings eb ON eb.booking_id = sb.RegisterID2
    WHERE COALESCE(sb.Edit, 0) = 0
      AND sb.Date < DATE_ADD(CAST(v_report_date AS DATETIME), INTERVAL 1 DAY);

    INSERT IGNORE INTO tmp_ra_bills
    SELECT sb.Ma, UPPER(COALESCE(sb.ServiceId, '')), DATE(sb.Date), sb.TotalAmount0, sb.Amount,
           sb.RegisterId1, sb.RegisterID2,
           NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0'),
           NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0'),
           NULL, NULL
    FROM service_bills sb
    INNER JOIN tmp_ra_bookings eb ON eb.booking_id = sb.RegisterId1
    WHERE COALESCE(sb.Edit, 0) = 0
      AND sb.Date < DATE_ADD(CAST(v_report_date AS DATETIME), INTERVAL 1 DAY);

    INSERT IGNORE INTO tmp_ra_bills
    SELECT sb.Ma, UPPER(COALESCE(sb.ServiceId, '')), DATE(sb.Date), sb.TotalAmount0, sb.Amount,
           sb.RegisterId1, sb.RegisterID2,
           NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0'),
           NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0'),
           r.booking_id, NULL
    FROM service_bills sb
    INNER JOIN tmp_ra_rooms r ON r.room_id = sb.RentalRoomId1
    WHERE COALESCE(sb.Edit, 0) = 0
      AND sb.Date < DATE_ADD(CAST(v_report_date AS DATETIME), INTERVAL 1 DAY);

    INSERT IGNORE INTO tmp_ra_bills
    SELECT sb.Ma, UPPER(COALESCE(sb.ServiceId, '')), DATE(sb.Date), sb.TotalAmount0, sb.Amount,
           sb.RegisterId1, sb.RegisterID2,
           NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0'),
           NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0'),
           NULL, r.booking_id
    FROM service_bills sb
    INNER JOIN tmp_ra_rooms r ON r.room_id = sb.RentalRoomId2
    WHERE COALESCE(sb.Edit, 0) = 0
      AND sb.Date < DATE_ADD(CAST(v_report_date AS DATETIME), INTERVAL 1 DAY);

    UPDATE tmp_ra_bills b
    INNER JOIN tmp_ra_rooms r ON r.room_id = b.RentalRoomId1
    SET b.room1_booking_id = r.booking_id
    WHERE b.room1_booking_id IS NULL;

    UPDATE tmp_ra_bills b
    INNER JOIN tmp_ra_rooms r ON r.room_id = b.RentalRoomId2
    SET b.room2_booking_id = r.booking_id
    WHERE b.room2_booking_id IS NULL;

    CREATE TEMPORARY TABLE tmp_ra_billed_rm_dates (
        room_id VARCHAR(64) NOT NULL,
        rev_date DATE NOT NULL,
        PRIMARY KEY (room_id, rev_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    INSERT IGNORE INTO tmp_ra_billed_rm_dates (room_id, rev_date)
    SELECT DISTINCT
        COALESCE(sb.RentalRoomId1, sb.RentalRoomId2) AS room_id,
        COALESCE(sb.rev_date, DATE(rnb.date)) AS rev_date
    FROM room_night_bills rnb
    INNER JOIN tmp_ra_bills sb ON sb.Ma = rnb.bill_id
    WHERE COALESCE(sb.RentalRoomId1, sb.RentalRoomId2) IS NOT NULL
      AND COALESCE(sb.rev_date, DATE(rnb.date)) IS NOT NULL;

    CREATE TEMPORARY TABLE tmp_ra_billed_svc_dates (
        room_id VARCHAR(64) NOT NULL,
        service_code VARCHAR(64) NOT NULL,
        rev_date DATE NOT NULL,
        PRIMARY KEY (room_id, service_code, rev_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    INSERT IGNORE INTO tmp_ra_billed_svc_dates (room_id, service_code, rev_date)
    SELECT DISTINCT
        COALESCE(sb.RentalRoomId1, sb.RentalRoomId2) AS room_id,
        sb.ServiceId AS service_code,
        sb.rev_date
    FROM tmp_ra_bills sb
    WHERE COALESCE(sb.RentalRoomId1, sb.RentalRoomId2) IS NOT NULL
      AND sb.rev_date IS NOT NULL
      AND sb.ServiceId <> '';

    CREATE TEMPORARY TABLE tmp_ra_brs_rm (
        room_id VARCHAR(64) NOT NULL,
        service_date DATE NOT NULL,
        rm_amt DECIMAL(18,2) NOT NULL DEFAULT 0,
        PRIMARY KEY (room_id, service_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    INSERT INTO tmp_ra_brs_rm (room_id, service_date, rm_amt)
    SELECT
        brs.booking_room_id AS room_id,
        DATE(brs.service_date) AS service_date,
        SUM(COALESCE(brs.total_amount, brs.rate * COALESCE(brs.quantity, 1), 0)) AS rm_amt
    FROM booking_room_services brs
    INNER JOIN tmp_ra_rooms r ON r.room_id = brs.booking_room_id
    WHERE brs.deleted_at IS NULL
      AND UPPER(brs.service_code) = 'RM'
      AND brs.service_date <= v_report_date
    GROUP BY brs.booking_room_id, DATE(brs.service_date);

    CREATE TEMPORARY TABLE tmp_ra_brs_svc_dates (
        room_id VARCHAR(64) NOT NULL,
        service_code VARCHAR(64) NOT NULL,
        rev_date DATE NOT NULL,
        PRIMARY KEY (room_id, service_code, rev_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    CREATE TEMPORARY TABLE tmp_ra_rev_lines (
        booking_id BIGINT NOT NULL,
        ServiceId VARCHAR(64) NOT NULL DEFAULT '',
        rev_date DATE NULL,
        total_amt DECIMAL(18,2) NOT NULL DEFAULT 0,
        KEY idx_ra_rl_bk (booking_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    /* 1. Billed room nights (SP3004 + SP3000) */
    INSERT INTO tmp_ra_rev_lines (booking_id, ServiceId, rev_date, total_amt)
    SELECT
        eb.booking_id,
        'RM',
        sb.rev_date,
        COALESCE(sb.raw_total_amt0, rnb.rate, sb.raw_amount, 0)
    FROM tmp_ra_bills sb
    INNER JOIN room_night_bills rnb ON rnb.bill_id = sb.Ma
    INNER JOIN tmp_ra_bookings eb
        ON eb.booking_id = COALESCE(NULLIF(sb.RegisterID2, 0), sb.room1_booking_id, sb.room2_booking_id, NULLIF(sb.RegisterId1, 0));

    /* 2. Projected unbilled RM nights (including active Day Use) */
    INSERT INTO tmp_ra_rev_lines (booking_id, ServiceId, rev_date, total_amt)
    SELECT
        r.booking_id,
        'RM',
        ds.dt,
        COALESCE(brs_rm.rm_amt, NULLIF(r.rate, 0), 0)
    FROM tmp_ra_rooms r
    INNER JOIN tmp_ra_dates ds
        ON (
            (ds.dt >= r.arrival_date AND ds.dt < r.end_date)
            OR (ds.dt = r.arrival_date AND r.end_date = r.arrival_date AND r.is_day_use = 1)
        )
       AND (ds.dt >= v_system_date OR ds.dt = v_report_date)
    LEFT JOIN tmp_ra_billed_rm_dates brm
        ON brm.room_id = r.room_id
       AND brm.rev_date = ds.dt
    LEFT JOIN tmp_ra_brs_rm brs_rm
        ON brs_rm.room_id = r.room_id
       AND brs_rm.service_date = ds.dt
    WHERE r.status IN (0, 1)
      AND brm.room_id IS NULL;

    /* 3. Billed non-RM services (room-owned & transferred via RentalRoomId2 -> RegisterID2) */
    INSERT INTO tmp_ra_rev_lines (booking_id, ServiceId, rev_date, total_amt)
    SELECT
        eb.booking_id,
        sb.ServiceId,
        sb.rev_date,
        COALESCE(sb.raw_total_amt0, sb.raw_amount, 0)
    FROM tmp_ra_bills sb
    INNER JOIN tmp_ra_bookings eb
        ON eb.booking_id = COALESCE(NULLIF(sb.RegisterID2, 0), sb.room2_booking_id, sb.room1_booking_id, NULLIF(sb.RegisterId1, 0))
    WHERE sb.ServiceId <> 'RM';

    /* 4. Unbilled supplementary services from booking_room_services (SP2102 / Task 588) */
    INSERT IGNORE INTO tmp_ra_brs_svc_dates (room_id, service_code, rev_date)
    SELECT DISTINCT
        r.room_id,
        UPPER(COALESCE(brs.service_code, '')),
        DATE(brs.service_date)
    FROM booking_room_services brs
    INNER JOIN tmp_ra_rooms r ON r.room_id = brs.booking_room_id
    LEFT JOIN tmp_ra_billed_svc_dates bsd
        ON bsd.room_id = r.room_id
       AND bsd.service_code = UPPER(brs.service_code) COLLATE utf8mb4_unicode_ci
       AND bsd.rev_date = DATE(brs.service_date)
    WHERE brs.deleted_at IS NULL
      AND r.status IN (0, 1)
      AND brs.service_bill_id IS NULL
      AND UPPER(COALESCE(brs.service_code, '')) <> 'RM'
      AND COALESCE(brs.quantity, 0) <> 0
      AND DATE(brs.service_date) >= v_proj_start
      AND DATE(brs.service_date) <= v_report_date
      AND bsd.room_id IS NULL;

    INSERT INTO tmp_ra_rev_lines (booking_id, ServiceId, rev_date, total_amt)
    SELECT
        r.booking_id,
        UPPER(COALESCE(brs.service_code, '')),
        DATE(brs.service_date),
        COALESCE(brs.total_amount, brs.quantity * brs.rate, 0)
    FROM booking_room_services brs
    INNER JOIN tmp_ra_rooms r ON r.room_id = brs.booking_room_id
    LEFT JOIN tmp_ra_billed_svc_dates bsd
        ON bsd.room_id = r.room_id
       AND bsd.service_code = UPPER(brs.service_code) COLLATE utf8mb4_unicode_ci
       AND bsd.rev_date = DATE(brs.service_date)
    WHERE brs.deleted_at IS NULL
      AND r.status IN (0, 1)
      AND brs.service_bill_id IS NULL
      AND UPPER(COALESCE(brs.service_code, '')) <> 'RM'
      AND COALESCE(brs.quantity, 0) <> 0
      AND DATE(brs.service_date) >= v_proj_start
      AND DATE(brs.service_date) <= v_report_date
      AND bsd.room_id IS NULL;

    /* 5. Unbilled Child Breakfast Surcharges from booking_child_breakfast_details (SP2401) */
    INSERT INTO tmp_ra_rev_lines (booking_id, ServiceId, rev_date, total_amt)
    SELECT
        r.booking_id,
        v_child_bf_code,
        d.service_date,
        d.amount
    FROM booking_child_breakfast_details d
    INNER JOIN booking_children child ON child.id = d.booking_child_id
    INNER JOIN tmp_ra_rooms r ON r.room_id = child.booking_room_id
    LEFT JOIN tmp_ra_billed_svc_dates bsd
        ON bsd.room_id = r.room_id
       AND bsd.service_code = v_child_bf_code
       AND bsd.rev_date = d.service_date
    LEFT JOIN tmp_ra_brs_svc_dates brsd
        ON brsd.room_id = r.room_id
       AND brsd.service_code = v_child_bf_code
       AND brsd.rev_date = d.service_date
    WHERE r.status IN (0, 1)
      AND COALESCE(child.child_status, 0) IN (0, 1)
      AND COALESCE(child.age_group, '') <> 'baby'
      AND d.breakfast = 1
      AND d.is_extra_charge = 1
      AND COALESCE(d.is_free, 0) = 0
      AND d.amount > 0
      AND d.service_date >= v_proj_start
      AND d.service_date <= v_report_date
      AND bsd.room_id IS NULL
      AND brsd.room_id IS NULL;

    /* 6. Unbilled ExtraBed fallback from booking_rooms (func_054:475-486) */
    INSERT INTO tmp_ra_rev_lines (booking_id, ServiceId, rev_date, total_amt)
    SELECT
        r.booking_id,
        'EB',
        ds.dt,
        r.extra_bed_qty * r.extra_bed_rate
    FROM tmp_ra_rooms r
    INNER JOIN tmp_ra_dates ds
        ON (
            (ds.dt >= r.arrival_date AND ds.dt < r.end_date)
            OR (ds.dt = r.arrival_date AND r.end_date = r.arrival_date AND r.is_day_use = 1)
        )
       AND (ds.dt >= v_system_date OR ds.dt = v_report_date)
    LEFT JOIN tmp_ra_billed_svc_dates bsd
        ON bsd.room_id = r.room_id
       AND bsd.service_code = 'EB'
       AND bsd.rev_date = ds.dt
    LEFT JOIN tmp_ra_brs_svc_dates brsd
        ON brsd.room_id = r.room_id
       AND brsd.service_code = 'EB'
       AND brsd.rev_date = ds.dt
    WHERE r.status IN (0, 1)
      AND r.extra_bed_qty > 0
      AND r.extra_bed_rate > 0
      AND bsd.room_id IS NULL
      AND brsd.room_id IS NULL;

    CREATE TEMPORARY TABLE tmp_ra_rev_details (
        booking_id BIGINT NOT NULL PRIMARY KEY,
        room_today DECIMAL(18,2) NOT NULL DEFAULT 0,
        extra_room_today DECIMAL(18,2) NOT NULL DEFAULT 0,
        breakfast_surcharge_today DECIMAL(18,2) NOT NULL DEFAULT 0,
        minibar_today DECIMAL(18,2) NOT NULL DEFAULT 0,
        laundry_today DECIMAL(18,2) NOT NULL DEFAULT 0,
        broken_today DECIMAL(18,2) NOT NULL DEFAULT 0,
        restaurant_today DECIMAL(18,2) NOT NULL DEFAULT 0,
        other_today DECIMAL(18,2) NOT NULL DEFAULT 0,
        prev_day DECIMAL(18,2) NOT NULL DEFAULT 0
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    INSERT INTO tmp_ra_rev_details (
        booking_id, room_today, extra_room_today, breakfast_surcharge_today,
        minibar_today, laundry_today, broken_today, restaurant_today, other_today, prev_day
    )
    SELECT
        booking_id,
        SUM(CASE WHEN ServiceId = 'RM' AND rev_date = v_report_date THEN total_amt ELSE 0 END) AS room_today,
        SUM(CASE WHEN ServiceId IN ('EB','EP','ER','KC','UP','EI','LO') AND rev_date = v_report_date THEN total_amt ELSE 0 END) AS extra_room_today,
        SUM(CASE WHEN ServiceId IN ('BD','BF','BC') AND rev_date = v_report_date THEN total_amt ELSE 0 END) AS breakfast_surcharge_today,
        SUM(CASE WHEN ServiceId IN ('MB','MN') AND rev_date = v_report_date THEN total_amt ELSE 0 END) AS minibar_today,
        SUM(CASE WHEN ServiceId = 'LA' AND rev_date = v_report_date THEN total_amt ELSE 0 END) AS laundry_today,
        SUM(CASE WHEN ServiceId IN ('BR','BK') AND rev_date = v_report_date THEN total_amt ELSE 0 END) AS broken_today,
        SUM(CASE WHEN ServiceId = 'FB' AND rev_date = v_report_date THEN total_amt ELSE 0 END) AS restaurant_today,
        SUM(CASE WHEN ServiceId NOT IN ('RM','EB','EP','ER','KC','UP','EI','LO','BD','BF','BC','MB','MN','LA','BR','BK','FB') AND rev_date = v_report_date THEN total_amt ELSE 0 END) AS other_today,
        SUM(CASE WHEN rev_date <> v_report_date THEN total_amt ELSE 0 END) AS prev_day
    FROM tmp_ra_rev_lines
    GROUP BY booking_id;

    CREATE TEMPORARY TABLE tmp_ra_payments (
        pay_pk BIGINT UNSIGNED NOT NULL PRIMARY KEY,
        booking_id BIGINT NOT NULL,
        payment_method_id VARCHAR(64) NULL,
        amount DECIMAL(18,2) NOT NULL DEFAULT 0
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    INSERT IGNORE INTO tmp_ra_payments (pay_pk, booking_id, payment_method_id, amount)
    SELECT p.id, p.booking_id, p.payment_method_id, COALESCE(p.amount, 0)
    FROM payments p
    INNER JOIN tmp_ra_bookings eb ON eb.booking_id = p.booking_id
    WHERE COALESCE(p.edit_flag, 0) = 0
      AND p.deleted_at IS NULL
      AND p.date < DATE_ADD(CAST(v_report_date AS DATETIME), INTERVAL 1 DAY);

    INSERT IGNORE INTO tmp_ra_payments (pay_pk, booking_id, payment_method_id, amount)
    SELECT p.id, r.booking_id, p.payment_method_id, COALESCE(p.amount, 0)
    FROM payments p
    INNER JOIN tmp_ra_rooms r ON r.room_id = p.booking_room_id
    WHERE COALESCE(p.edit_flag, 0) = 0
      AND p.deleted_at IS NULL
      AND COALESCE(p.booking_id, 0) = 0
      AND p.date < DATE_ADD(CAST(v_report_date AS DATETIME), INTERVAL 1 DAY);

    CREATE TEMPORARY TABLE tmp_ra_pay_details (
        booking_id BIGINT NOT NULL PRIMARY KEY,
        cash_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
        bank_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
        commission_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
        city_ledger_amount DECIMAL(18,2) NOT NULL DEFAULT 0
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    INSERT INTO tmp_ra_pay_details (booking_id, cash_amount, bank_amount, commission_amount, city_ledger_amount)
    SELECT
        p.booking_id,
        SUM(CASE WHEN COALESCE(pm.code, p.payment_method_id) COLLATE utf8mb4_unicode_ci IN ('CA','TM') OR COALESCE(pm.payment_group, 0) = 1 THEN p.amount ELSE 0 END) AS cash_amount,
        SUM(CASE WHEN COALESCE(pm.code, p.payment_method_id) COLLATE utf8mb4_unicode_ci IN ('BT','CD','CK') OR COALESCE(pm.payment_group, 0) = 2 THEN p.amount ELSE 0 END) AS bank_amount,
        SUM(CASE WHEN COALESCE(pm.code, p.payment_method_id) COLLATE utf8mb4_unicode_ci = 'HH' THEN p.amount ELSE 0 END) AS commission_amount,
        SUM(CASE WHEN COALESCE(pm.code, p.payment_method_id) COLLATE utf8mb4_unicode_ci = 'AC' OR COALESCE(pm.payment_group, 0) = 4 THEN p.amount ELSE 0 END) AS city_ledger_amount
    FROM tmp_ra_payments p
    LEFT JOIN payment_methods pm
        ON (
            pm.code COLLATE utf8mb4_unicode_ci = p.payment_method_id COLLATE utf8mb4_unicode_ci
            OR (p.payment_method_id REGEXP '^[0-9]+$' AND pm.id = CAST(p.payment_method_id AS UNSIGNED))
        )
    GROUP BY p.booking_id;

    WITH calculated AS (
        SELECT
            eb.booking_id,
            eb.booking_name,
            eb.company_name,
            eb.arrival_date,
            eb.departure_date,
            eb.room_count,
            ROUND(COALESCE(rd.room_today, 0), 0) AS room_today,
            ROUND(COALESCE(rd.extra_room_today, 0), 0) AS extra_room_today,
            ROUND(COALESCE(rd.breakfast_surcharge_today, 0), 0) AS breakfast_surcharge_today,
            ROUND(COALESCE(rd.minibar_today, 0), 0) AS minibar_today,
            ROUND(COALESCE(rd.laundry_today, 0), 0) AS laundry_today,
            ROUND(COALESCE(rd.broken_today, 0), 0) AS broken_today,
            ROUND(COALESCE(rd.restaurant_today, 0), 0) AS restaurant_today,
            ROUND(COALESCE(rd.other_today, 0), 0) AS other_today,
            ROUND(COALESCE(rd.prev_day, 0), 0) AS prev_day,
            ROUND(COALESCE(pd.cash_amount, 0), 0) AS cash_amount,
            ROUND(COALESCE(pd.bank_amount, 0), 0) AS bank_amount,
            ROUND(COALESCE(pd.commission_amount, 0), 0) AS commission_amount,
            ROUND(COALESCE(pd.city_ledger_amount, 0), 0) AS city_ledger_amount
        FROM tmp_ra_bookings eb
        LEFT JOIN tmp_ra_rev_details rd ON rd.booking_id = eb.booking_id
        LEFT JOIN tmp_ra_pay_details pd ON pd.booking_id = eb.booking_id
    )
    SELECT
        ROW_NUMBER() OVER (ORDER BY arrival_date, booking_id) AS `Index`,
        CONCAT(v_prefix, CAST(booking_id AS CHAR)) AS BookingId,
        CONCAT(v_prefix, CAST(booking_id AS CHAR)) AS Ma,
        booking_name AS GuestName,
        booking_name AS BookingName,
        company_name AS BusinessName,
        company_name AS Company,
        DATE_FORMAT(arrival_date, '%d/%m/%Y') AS ArrivalDate,
        DATE_FORMAT(departure_date, '%d/%m/%Y') AS DepartureDate,
        room_count AS RoomCount,
        room_count AS RoomNo,
        room_today AS RoomToday,
        extra_room_today AS ExtraRoomToday,
        minibar_today AS MinibarToday,
        laundry_today AS LaundryToday,
        broken_today AS BrokenToday,
        restaurant_today AS RestaurantToday,
        breakfast_surcharge_today AS BreakfastSurchargeToday,
        other_today AS OtherToday,
        ROUND(room_today + extra_room_today + breakfast_surcharge_today + minibar_today + laundry_today + broken_today + restaurant_today + other_today, 0) AS TotalToday,
        prev_day AS PrevDay,
        ROUND(room_today + extra_room_today + breakfast_surcharge_today + minibar_today + laundry_today + broken_today + restaurant_today + other_today + prev_day, 0) AS TotalRevenue,
        cash_amount AS Cash,
        bank_amount AS BankTransfer,
        commission_amount AS Commission,
        city_ledger_amount AS CityLedger,
        GREATEST(0, ROUND((room_today + extra_room_today + breakfast_surcharge_today + minibar_today + laundry_today + broken_today + restaurant_today + other_today + prev_day) - (cash_amount + bank_amount + commission_amount + city_ledger_amount), 0)) AS InhouseRoom
    FROM calculated
    WHERE room_count > 0
      AND (room_today + extra_room_today + breakfast_surcharge_today + minibar_today + laundry_today + broken_today + restaurant_today + other_today + prev_day) <> 0
    ORDER BY arrival_date, booking_id;

    DROP TEMPORARY TABLE IF EXISTS tmp_ra_day_billed;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_cand_bookings;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_room_agg;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_bookings;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_rooms;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_dates;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_bills;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_billed_rm_dates;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_billed_svc_dates;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_brs_rm;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_brs_svc_dates;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_rev_lines;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_rev_details;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_payments;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_pay_details;
END
SQL;
    }

    private function newTotalRevenueSql(): string
    {
        return <<<'SQL'
CREATE PROCEDURE `rpt_total_revenue`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_view_by_time TINYINT,
    IN p_from_time VARCHAR(5),
    IN p_to_time VARCHAR(5),
    IN p_department VARCHAR(10),
    IN p_outlet VARCHAR(10),
    IN p_user VARCHAR(50),
    IN p_view_free TINYINT,
    IN p_amount_type VARCHAR(10)
)
    READS SQL DATA
BEGIN
    /* p_amount_type (TOTAL / NOT_VAT) is applied by TotalRevenueDataAdapter:
       both amount and original_rate are returned below. */
    DECLARE v_to_date DATE;
    DECLARE v_from_date DATE;
    DECLARE v_by_time TINYINT;
    DECLARE v_from_time TIME;
    DECLARE v_to_time TIME;
    DECLARE v_month_start DATE;
    DECLARE v_year_start DATE;
    DECLARE v_department VARCHAR(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT '';
    DECLARE v_outlet VARCHAR(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT '';
    DECLARE v_user VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT '';

    SET v_to_date = COALESCE(p_to_date, p_from_date, CURRENT_DATE());
    SET v_from_date = LEAST(COALESCE(p_from_date, v_to_date), v_to_date);
    SET v_by_time = IF(COALESCE(p_view_by_time, 0) = 1, 1, 0);
    SET v_from_time = IF(v_by_time = 1, COALESCE(TIME(NULLIF(TRIM(p_from_time), '')), '00:00:00'), '00:00:00');
    SET v_to_time = IF(v_by_time = 1, COALESCE(TIME(NULLIF(TRIM(p_to_time), '')), '23:59:00'), '23:59:59');
    SET v_month_start = DATE_SUB(v_to_date, INTERVAL DAYOFMONTH(v_to_date) - 1 DAY);
    SET v_year_start = MAKEDATE(YEAR(v_to_date), 1);
    SET v_department = COALESCE(TRIM(p_department), '') COLLATE utf8mb4_unicode_ci;
    SET v_outlet = COALESCE(TRIM(p_outlet), '') COLLATE utf8mb4_unicode_ci;
    SET v_user = COALESCE(TRIM(p_user), '') COLLATE utf8mb4_unicode_ci;

    WITH bill_lines AS (
        SELECT
            sb.PaymentId AS payment_id,
            TIMESTAMP(DATE(sb.Date), COALESCE(NULLIF(TIME(sb.Date), '00:00:00'), TIME(NULLIF(TRIM(sb.OpenTime), '')), '00:00:00')) AS bill_at,
            DATE(sb.Date) AS bill_business_date,
            UPPER(TRIM(COALESCE(d.ServiceId, ''))) AS service_id,
            UPPER(TRIM(COALESCE(d.DepartmentId, ''))) AS department_id,
            CASE WHEN UPPER(TRIM(COALESCE(sb.ServiceId, ''))) = 'RM' THEN 1 ELSE 0 END AS is_room_bill,
            COALESCE(d.Amount, 0) AS amount,
            COALESCE(d.OriginalRate, 0) AS original_rate,
            COALESCE(d.ServiceChargeAmount, 0) AS service_charge_amount,
            COALESCE(d.TaxAmount, 0) AS tax_amount
        FROM service_bills AS sb
        INNER JOIN service_bill_details AS d
            ON d.BillServiceId = sb.Ma
        WHERE COALESCE(sb.Edit, 0) = 0
          AND sb.Date >= DATE_SUB(LEAST(v_year_start, v_from_date), INTERVAL 1 DAY)
          AND sb.Date < DATE_ADD(v_to_date, INTERVAL 1 DAY)
          AND (v_department = '' OR sb.DepartmentId COLLATE utf8mb4_unicode_ci = v_department)
          AND (v_outlet = '' OR sb.Outlet COLLATE utf8mb4_unicode_ci = v_outlet)
          AND (v_user = '' OR sb.Username COLLATE utf8mb4_unicode_ci = v_user)
          AND (
              NULLIF(TRIM(CAST(sb.PaymentId AS CHAR)), '') IS NULL
              OR EXISTS (
                  SELECT 1
                  FROM payments AS p
                  LEFT JOIN payment_methods AS pm
                      ON (
                          pm.code COLLATE utf8mb4_unicode_ci = p.payment_method_id COLLATE utf8mb4_unicode_ci
                          OR (p.payment_method_id REGEXP '^[0-9]+$' AND pm.id = CAST(p.payment_method_id AS UNSIGNED))
                      )
                  WHERE (p.payment_id = sb.PaymentId OR (p.legacy_id IS NOT NULL AND p.legacy_id = sb.PaymentId))
                    AND COALESCE(p.edit_flag, 0) = 0
                    AND p.deleted_at IS NULL
                    AND COALESCE(p.status, 0) <> 3
                    AND (COALESCE(p_view_free, 0) = 1 OR COALESCE(pm.is_free, 0) = 0)
              )
          )
    ),
    windows AS (
        SELECT 'DAY' AS period_code, 1 AS period_order,
               TIMESTAMP(DATE_SUB(v_from_date, INTERVAL v_by_time DAY), v_from_time) AS window_from,
               TIMESTAMP(v_to_date, v_to_time) AS window_to,
               0 AS unpaid_only
        UNION ALL
        SELECT 'MTD', 2, TIMESTAMP(DATE_SUB(v_month_start, INTERVAL v_by_time DAY), v_from_time), TIMESTAMP(v_to_date, v_to_time), 0
        UNION ALL
        SELECT 'YTD', 3, TIMESTAMP(DATE_SUB(v_year_start, INTERVAL v_by_time DAY), v_from_time), TIMESTAMP(v_to_date, v_to_time), 0
        UNION ALL
        SELECT 'CTM', 4, TIMESTAMP(DATE_SUB(v_month_start, INTERVAL v_by_time DAY), v_from_time), TIMESTAMP(v_to_date, v_to_time), 1
    )
    SELECT
        w.period_code,
        CASE WHEN w.period_code = 'DAY' THEN DATE_FORMAT(bl.bill_business_date, '%Y-%m-%d') ELSE '' END AS business_date,
        bl.service_id,
        bl.department_id,
        bl.is_room_bill,
        SUM(bl.amount) AS amount,
        SUM(bl.original_rate) AS original_rate,
        SUM(bl.service_charge_amount) AS service_charge_amount,
        SUM(bl.tax_amount) AS tax_amount
    FROM windows AS w
    INNER JOIN bill_lines AS bl
        ON bl.bill_at BETWEEN w.window_from AND w.window_to
       AND (w.unpaid_only = 0 OR bl.payment_id IS NULL)
    GROUP BY
        w.period_code, w.period_order,
        business_date,
        bl.service_id, bl.department_id, bl.is_room_bill
    ORDER BY w.period_order, business_date, bl.service_id, bl.department_id, bl.is_room_bill;
END
SQL;
    }

    private function previousExpectedRoomRevenueSql(): string
    {
        return <<<'SQL'
CREATE PROCEDURE `rpt_expected_room_revenue_night_audit`(IN p_date DATE)
    READS SQL DATA
BEGIN
    DECLARE v_prefix VARCHAR(50) DEFAULT '';
    DECLARE v_posted_room_ids MEDIUMTEXT DEFAULT '';
    SET SESSION group_concat_max_len = 1048576;
    SELECT COALESCE(prefix_booking_id, '') INTO v_prefix FROM hotel_settings ORDER BY id LIMIT 1;
    SELECT COALESCE(GROUP_CONCAT(DISTINCT rid), '') INTO v_posted_room_ids
    FROM (
        SELECT COALESCE(NULLIF(TRIM(sb0.RentalRoomId1), ''), sb0.RentalRoomId2) AS rid
        FROM room_night_bills rnb0
        INNER JOIN service_bills sb0 ON sb0.Ma = rnb0.bill_id
        WHERE rnb0.is_room_night = 1
          AND rnb0.date = p_date
          AND COALESCE(sb0.Edit, 0) = 0
          AND sb0.ServiceId = 'RM'
        UNION
        SELECT COALESCE(NULLIF(TRIM(sb0.RentalRoomId1), ''), sb0.RentalRoomId2) AS rid
        FROM service_bills sb0
        WHERE sb0.ServiceId = 'RM'
          AND COALESCE(sb0.Edit, 0) = 0
          AND sb0.Date >= p_date
          AND sb0.Date < DATE_ADD(p_date, INTERVAL 1 DAY)
          AND NOT EXISTS (
              SELECT 1 FROM room_night_bills rnb1
              WHERE rnb1.bill_id = sb0.Ma AND rnb1.is_room_night = 1
          )
    ) posted_rm_scope
    WHERE rid IS NOT NULL AND rid <> '';

    WITH eligible_rooms AS (
        SELECT
            br.id AS BookingRoomId,
            br.booking_id AS BookingId,
            br.room_number AS Room,
            br.arrival_date AS ArrivalDate,
            COALESCE(DATE_ADD(br.arrival_date, INTERVAL br.ActutalNumOfDays DAY), br.departure_date) AS DepartureDate,
            br.note AS RoomNote,
            br.rate AS RoomRate,
            b.booking_name AS BookingName,
            b.company_id AS CompanyId,
            b.note AS BookingNote
        FROM booking_rooms br
        INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL AND COALESCE(b.status, 0) NOT IN (3, 4)
        LEFT JOIN registration_statuses rs ON rs.booking_status_id = b.registration_status_id
        LEFT JOIN rooms r ON r.room_number = br.room_number
        WHERE br.status IN (0, 1, 2, 100)
          AND br.deleted_at IS NULL
          AND COALESCE(rs.is_availability, 1) = 1
          AND COALESCE(r.is_internal, 0) = 0
          AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
          AND COALESCE(b.is_service_only, 0) = 0
          AND (
              (
                  br.arrival_date <= p_date
                  AND (
                      (
                          COALESCE(DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date) > p_date
                          AND (br.status IN (0, 1) OR DATE(COALESCE(br.CheckoutDate, br.departure_date)) > p_date)
                      )
                      OR (
                          br.arrival_date = p_date
                          AND br.status IN (0, 1, 2)
                          AND (COALESCE(br.is_day_use, 0) = 1 OR COALESCE(br.ActutalNumOfDays, 0) = 0)
                      )
                  )
              )
              OR (v_posted_room_ids <> '' AND FIND_IN_SET(br.id, v_posted_room_ids) > 0)
          )
    ), posted_bill_ids AS (
        SELECT night.bill_id AS BillId
        FROM room_night_bills night
        WHERE night.date = p_date AND night.is_room_night = 1
        UNION
        SELECT bill.Ma
        FROM service_bills bill
        WHERE bill.Date >= p_date AND bill.Date < DATE_ADD(p_date, INTERVAL 1 DAY)
          AND NOT EXISTS (
              SELECT 1 FROM room_night_bills night
              WHERE night.bill_id = bill.Ma AND night.is_room_night = 1
          )
    ), posted_rm_raw AS (
        SELECT
            sb.Ma AS SourceId,
            COALESCE(sbd.Ma, 0) AS DetailNo,
            COALESCE(NULLIF(TRIM(sb.RentalRoomId1), ''), sb.RentalRoomId2) AS BookingRoomId,
            COALESCE(sbd.DescriptionServive, sb.DescriptionServive, 'Dịch vụ phòng nghỉ') AS ServiceName,
            CASE
                WHEN rnb.rate IS NULL THEN CASE
                    WHEN sb.ServiceId = 'RM' AND EXISTS (
                        SELECT 1
                        FROM service_bill_details bf_s
                        WHERE bf_s.BillServiceId = sb.Ma
                          AND COALESCE(bf_s.ServiceId, 'RM') <> 'RM'
                    ) THEN CASE
                        WHEN sbd.Ma IS NULL OR sbd.Ma = (
                            SELECT MIN(rm.Ma)
                            FROM service_bill_details rm
                            WHERE rm.BillServiceId = sb.Ma
                              AND COALESCE(rm.ServiceId, sb.ServiceId) = 'RM'
                        ) THEN COALESCE(sb.Amount, 0)
                        ELSE 0
                    END
                    ELSE COALESCE(sbd.Amount, sb.Amount, 0)
                END
                WHEN sbd.Ma IS NULL OR sbd.Ma = (
                    SELECT MIN(rm.Ma)
                    FROM service_bill_details rm
                    WHERE rm.BillServiceId = sb.Ma
                      AND COALESCE(rm.ServiceId, sb.ServiceId) = 'RM'
                ) THEN rnb.rate
                ELSE 0
            END AS RateTotal,
            COALESCE(sb.Guest, '') AS GuestSnapshot
        FROM posted_bill_ids candidate
        JOIN service_bills sb ON sb.Ma = candidate.BillId
        LEFT JOIN service_bill_details sbd ON sbd.BillServiceId = sb.Ma
        LEFT JOIN room_night_bills rnb ON rnb.bill_id = sb.Ma AND rnb.date = p_date AND COALESCE(rnb.is_room_night, 0) IN (0, 1)
        WHERE COALESCE(sb.Edit, 0) = 0
          AND COALESCE(sbd.ServiceId, sb.ServiceId) = 'RM'
    ), posted_rm AS (
        SELECT
            MIN(SourceId) AS SourceId,
            MIN(DetailNo) AS DetailNo,
            BookingRoomId,
            'RM' AS ServiceId,
            MAX(ServiceName) AS ServiceName,
            SUM(RateTotal) AS RateTotal,
            MAX(GuestSnapshot) AS GuestSnapshot
        FROM posted_rm_raw
        GROUP BY BookingRoomId
    ), room_revenue AS (
        SELECT
            COALESCE(posted.SourceId, 0) AS SourceId,
            COALESCE(posted.DetailNo, 0) AS DetailNo,
            er.BookingRoomId,
            'RM' AS ServiceId,
            COALESCE(posted.ServiceName, 'Dịch vụ phòng nghỉ') AS ServiceName,
            COALESCE(
                posted.RateTotal,
                (
                    SELECT SUM(COALESCE(brs.total_amount, brs.quantity * brs.rate))
                    FROM booking_room_services brs
                    WHERE brs.booking_room_id = er.BookingRoomId AND brs.service_code = 'RM'
                      AND brs.service_date >= p_date AND brs.service_date < DATE_ADD(p_date, INTERVAL 1 DAY)
                      AND brs.deleted_at IS NULL AND brs.quantity <> 0
                      AND brs.service_bill_id IS NULL /* SP2102 may retain its posted flag without a bill link */
                ),
                NULLIF(er.RoomRate, 0),
                (
                    SELECT rnb2.rate
                    FROM room_night_bills rnb2
                    INNER JOIN service_bills sb2 ON sb2.Ma = rnb2.bill_id
                    WHERE sb2.RentalRoomId1 = er.BookingRoomId AND COALESCE(sb2.Edit, 0) = 0
                    ORDER BY rnb2.date DESC
                    LIMIT 1
                ),
                0
            ) AS RateTotal,
            COALESCE(posted.GuestSnapshot, '') AS GuestSnapshot
        FROM (SELECT DISTINCT BookingRoomId, RoomRate FROM eligible_rooms) er
        LEFT JOIN posted_rm posted ON posted.BookingRoomId = er.BookingRoomId
    ), child_service AS (
        SELECT COALESCE((
            SELECT NULLIF(NULLIF(TRIM(hc.value), ''), '0')
            FROM hotel_configs hc WHERE hc.name = 'Booking_BFChildSetServiceId' LIMIT 1
        ), 'BD') AS ServiceId
    ), configured_services AS (
        SELECT brs.id AS SourceId, brs.booking_room_id AS BookingRoomId,
               brs.service_code AS ServiceId, NULLIF(brs.service_name, '') AS ServiceName,
               COALESCE(brs.total_amount, brs.quantity * brs.rate, 0) AS RateTotal
        FROM booking_room_services brs
        INNER JOIN eligible_rooms er ON er.BookingRoomId = brs.booking_room_id
        LEFT JOIN service_bills bill ON bill.Ma = brs.service_bill_id
        WHERE brs.deleted_at IS NULL AND brs.service_code <> 'RM' AND brs.quantity <> 0
          AND brs.service_date >= p_date AND brs.service_date < DATE_ADD(p_date, INTERVAL 1 DAY)
          AND (bill.Ma IS NULL OR (COALESCE(bill.Edit, 0) = 0 AND bill.Status NOT IN (3, 4)))
    ), additional_service_lines AS (
        SELECT SourceId, BookingRoomId, ServiceId, ServiceName, RateTotal FROM configured_services
        UNION ALL
        SELECT breakfast.id, child.booking_room_id, child_service.ServiceId,
               'Phụ thu ăn sáng trẻ em', breakfast.amount
        FROM booking_child_breakfast_details breakfast
        INNER JOIN booking_children child ON child.id = breakfast.booking_child_id
        INNER JOIN eligible_rooms er ON er.BookingRoomId = child.booking_room_id
        CROSS JOIN child_service
        WHERE breakfast.service_date = p_date AND breakfast.breakfast = 1
          AND breakfast.is_extra_charge = 1 AND COALESCE(breakfast.is_free, 0) = 0 AND breakfast.amount > 0
          AND COALESCE(child.child_status, 0) IN (0, 1) AND COALESCE(child.age_group, '') <> 'baby'
          AND NOT EXISTS (
              SELECT 1 FROM configured_services cfg
              WHERE cfg.BookingRoomId = child.booking_room_id AND cfg.ServiceId = child_service.ServiceId
          )
    ), report_rows AS (
        SELECT * FROM room_revenue
        UNION ALL
        SELECT MIN(SourceId), 0, BookingRoomId, ServiceId, MAX(ServiceName), SUM(RateTotal), ''
        FROM additional_service_lines
        GROUP BY BookingRoomId, ServiceId
    ), primary_guest AS (
        SELECT booking_room_id, guest_id, ROW_NUMBER() OVER (PARTITION BY booking_room_id ORDER BY is_primary DESC, id ASC) AS row_no
        FROM booking_room_guests
        WHERE COALESCE(status, 0) <> 3
    )
    SELECT
        ROW_NUMBER() OVER (ORDER BY rr.ServiceId <> 'RM', rr.ServiceId, er.Room, er.BookingId, rr.SourceId, rr.DetailNo) AS STT,
        CONCAT(v_prefix, er.BookingId) AS BookingCode,
        COALESCE(NULLIF(rr.GuestSnapshot, ''), NULLIF(TRIM(g.full_name), ''), er.BookingName, '') AS Guest,
        COALESCE(er.Room, '') AS Room,
        DATE_FORMAT(er.ArrivalDate, '%d/%m/%Y') AS ArrivalDate,
        DATE_FORMAT(er.DepartureDate, '%d/%m/%Y') AS DepartureDate,
        rr.ServiceId,
        COALESCE(NULLIF(hs.name, ''), NULLIF(rr.ServiceName, ''), rr.ServiceId, '') AS ServiceName,
        rr.RateTotal,
        COALESCE(c.name, c.trading_name, c.code, '') AS Company,
        COALESCE(NULLIF(er.RoomNote, ''), er.BookingNote, '') AS NoteBooking
    FROM report_rows rr
    INNER JOIN eligible_rooms er ON er.BookingRoomId = rr.BookingRoomId
    LEFT JOIN primary_guest pg ON pg.booking_room_id = er.BookingRoomId AND pg.row_no = 1
    LEFT JOIN guests g ON g.id = pg.guest_id
    LEFT JOIN hotel_services hs ON hs.code = rr.ServiceId
        AND hs.id = (SELECT MIN(hs0.id) FROM hotel_services hs0 WHERE hs0.code = rr.ServiceId)
    LEFT JOIN companies c ON c.id = er.CompanyId
    ORDER BY rr.ServiceId <> 'RM', rr.ServiceId, er.Room, er.BookingId, rr.SourceId, rr.DetailNo;
END
SQL;
    }

    private function previousRevenueArmySql(): string
    {
        return <<<'SQL'
CREATE PROCEDURE `rpt_revenue_army`(
    IN p_date VARCHAR(20),
    IN p_company_id VARCHAR(50),
    IN p_booking_id VARCHAR(50)
)
    READS SQL DATA
BEGIN
    DECLARE v_report_date DATE;
    DECLARE v_system_date DATE;
    DECLARE v_prefix VARCHAR(30) DEFAULT '';

    SET v_report_date = CASE
        WHEN p_date LIKE '%/%' THEN STR_TO_DATE(LEFT(p_date, 10), '%d/%m/%Y')
        ELSE CAST(LEFT(p_date, 10) AS DATE)
    END;
    SELECT COALESCE(prefix_booking_id, '') INTO v_prefix FROM hotel_settings ORDER BY id LIMIT 1;
    SELECT COALESCE(MAX(DATE(system_date)), CURRENT_DATE()) INTO v_system_date FROM system_date_rolls;

    DROP TEMPORARY TABLE IF EXISTS tmp_ra_day_billed;
    CREATE TEMPORARY TABLE tmp_ra_day_billed (
        booking_id BIGINT NOT NULL PRIMARY KEY
    ) AS
    SELECT DISTINCT COALESCE(br2.booking_id, br1.booking_id, NULLIF(sb.RegisterID2, 0), NULLIF(sb.RegisterId1, 0)) AS booking_id
    FROM service_bills sb
    LEFT JOIN booking_rooms br2 ON br2.id = sb.RentalRoomId2
    LEFT JOIN booking_rooms br1 ON br1.id = sb.RentalRoomId1
    WHERE COALESCE(sb.Edit, 0) = 0
      AND sb.Date >= CAST(v_report_date AS DATETIME)
      AND sb.Date < DATE_ADD(CAST(v_report_date AS DATETIME), INTERVAL 1 DAY)
      AND COALESCE(br2.booking_id, br1.booking_id, NULLIF(sb.RegisterID2, 0), NULLIF(sb.RegisterId1, 0)) IS NOT NULL;

    DROP TEMPORARY TABLE IF EXISTS tmp_ra_bookings;
    CREATE TEMPORARY TABLE tmp_ra_bookings (
        booking_id BIGINT NOT NULL PRIMARY KEY,
        booking_name TEXT NULL,
        arrival_date DATE NULL,
        departure_date DATE NULL,
        room_count INT NOT NULL DEFAULT 0,
        company_name TEXT NULL
    ) AS
    WITH cand_bookings AS (
        SELECT b.id, b.booking_name, b.arrival_date, b.departure_date, b.num_of_days, b.company_id
        FROM bookings b
        LEFT JOIN tmp_ra_day_billed billed ON billed.booking_id = b.id
        WHERE b.deleted_at IS NULL
          AND (
              (v_report_date BETWEEN b.arrival_date AND COALESCE(b.departure_date, DATE_ADD(b.arrival_date, INTERVAL COALESCE(b.num_of_days, 0) DAY)) AND COALESCE(b.status, 0) <> 3)
              OR billed.booking_id IS NOT NULL
          )
          AND (COALESCE(TRIM(p_company_id), '') IN ('', '0') OR CAST(b.company_id AS CHAR) = TRIM(p_company_id))
          AND (
              COALESCE(TRIM(p_booking_id), '') IN ('', '0')
              OR CAST(b.id AS CHAR) = TRIM(p_booking_id)
              OR CONCAT(v_prefix, CAST(b.id AS CHAR)) = TRIM(p_booking_id)
          )
    ), room_agg AS (
        SELECT
            br.booking_id,
            COUNT(br.room_number) AS room_count,
            GROUP_CONCAT(br.room_number ORDER BY br.room_number SEPARATOR ', ') AS room_string
        FROM booking_rooms br
        INNER JOIN cand_bookings cb ON cb.id = br.booking_id
        WHERE br.deleted_at IS NULL AND COALESCE(br.status, 0) IN (0, 1, 2, 4, 100)
        GROUP BY br.booking_id
    )
    SELECT
        cb.id AS booking_id,
        CONCAT(
            COALESCE(cb.booking_name, ''),
            CASE WHEN COALESCE(ra.room_count, 0) = 0 OR COALESCE(ra.room_string, '') = '' THEN '' ELSE CONCAT(' - ', ra.room_string) END
        ) AS booking_name,
        cb.arrival_date,
        COALESCE(cb.departure_date, DATE_ADD(cb.arrival_date, INTERVAL COALESCE(cb.num_of_days, 0) DAY)) AS departure_date,
        COALESCE(ra.room_count, 0) AS room_count,
        COALESCE(c.name, c.trading_name, c.code, 'KHÁCH LẺ') AS company_name
    FROM cand_bookings cb
    LEFT JOIN room_agg ra ON ra.booking_id = cb.id
    LEFT JOIN companies c ON c.id = cb.company_id;

    DROP TEMPORARY TABLE IF EXISTS tmp_ra_rooms;
    CREATE TEMPORARY TABLE tmp_ra_rooms (
        room_id VARCHAR(50) COLLATE utf8mb4_unicode_ci NOT NULL PRIMARY KEY,
        booking_id BIGINT NOT NULL,
        arrival_date DATE NULL,
        end_date DATE NULL,
        rate DECIMAL(18,2) NOT NULL DEFAULT 0,
        status INT NOT NULL DEFAULT 0,
        KEY idx_ra_rooms_bk (booking_id)
    ) AS
    SELECT
        br.id AS room_id,
        br.booking_id,
        br.arrival_date,
        COALESCE(br.CheckoutDate, br.departure_date, eb.departure_date) AS end_date,
        COALESCE(br.rate, 0) AS rate,
        COALESCE(br.status, 0) AS status
    FROM booking_rooms br
    INNER JOIN tmp_ra_bookings eb ON eb.booking_id = br.booking_id
    WHERE br.deleted_at IS NULL;

    DROP TEMPORARY TABLE IF EXISTS tmp_ra_bills;
    CREATE TEMPORARY TABLE tmp_ra_bills (
        Ma BIGINT UNSIGNED NOT NULL PRIMARY KEY,
        ServiceId VARCHAR(32) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
        rev_date DATE NULL,
        raw_total_amt0 DECIMAL(18,2) NULL,
        raw_amount DECIMAL(18,2) NULL,
        RegisterId1 BIGINT NULL,
        RegisterID2 BIGINT NULL,
        RentalRoomId1 VARCHAR(50) COLLATE utf8mb4_unicode_ci NULL,
        RentalRoomId2 VARCHAR(50) COLLATE utf8mb4_unicode_ci NULL,
        room1_booking_id BIGINT NULL,
        room2_booking_id BIGINT NULL
    );

    INSERT IGNORE INTO tmp_ra_bills
    SELECT sb.Ma, UPPER(COALESCE(sb.ServiceId, '')), DATE(sb.Date), sb.TotalAmount0, sb.Amount,
           sb.RegisterId1, sb.RegisterID2,
           NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0'),
           NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0'),
           NULL, NULL
    FROM service_bills sb
    INNER JOIN tmp_ra_bookings eb ON eb.booking_id = sb.RegisterID2
    WHERE COALESCE(sb.Edit, 0) = 0 AND sb.Date < DATE_ADD(CAST(v_report_date AS DATETIME), INTERVAL 1 DAY);

    INSERT IGNORE INTO tmp_ra_bills
    SELECT sb.Ma, UPPER(COALESCE(sb.ServiceId, '')), DATE(sb.Date), sb.TotalAmount0, sb.Amount,
           sb.RegisterId1, sb.RegisterID2,
           NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0'),
           NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0'),
           NULL, NULL
    FROM service_bills sb
    INNER JOIN tmp_ra_bookings eb ON eb.booking_id = sb.RegisterId1
    WHERE COALESCE(sb.Edit, 0) = 0 AND sb.Date < DATE_ADD(CAST(v_report_date AS DATETIME), INTERVAL 1 DAY);

    INSERT IGNORE INTO tmp_ra_bills
    SELECT sb.Ma, UPPER(COALESCE(sb.ServiceId, '')), DATE(sb.Date), sb.TotalAmount0, sb.Amount,
           sb.RegisterId1, sb.RegisterID2,
           NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0'),
           NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0'),
           r.booking_id, NULL
    FROM service_bills sb
    INNER JOIN tmp_ra_rooms r ON r.room_id = sb.RentalRoomId1
    WHERE COALESCE(sb.Edit, 0) = 0 AND sb.Date < DATE_ADD(CAST(v_report_date AS DATETIME), INTERVAL 1 DAY);

    INSERT IGNORE INTO tmp_ra_bills
    SELECT sb.Ma, UPPER(COALESCE(sb.ServiceId, '')), DATE(sb.Date), sb.TotalAmount0, sb.Amount,
           sb.RegisterId1, sb.RegisterID2,
           NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0'),
           NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0'),
           NULL, r.booking_id
    FROM service_bills sb
    INNER JOIN tmp_ra_rooms r ON r.room_id = sb.RentalRoomId2
    WHERE COALESCE(sb.Edit, 0) = 0 AND sb.Date < DATE_ADD(CAST(v_report_date AS DATETIME), INTERVAL 1 DAY);

    UPDATE tmp_ra_bills b
    INNER JOIN tmp_ra_rooms r ON r.room_id = b.RentalRoomId1
    SET b.room1_booking_id = r.booking_id
    WHERE b.room1_booking_id IS NULL;

    UPDATE tmp_ra_bills b
    INNER JOIN tmp_ra_rooms r ON r.room_id = b.RentalRoomId2
    SET b.room2_booking_id = r.booking_id
    WHERE b.room2_booking_id IS NULL;

    DROP TEMPORARY TABLE IF EXISTS tmp_ra_billed_rm_dates;
    CREATE TEMPORARY TABLE tmp_ra_billed_rm_dates (
        room_id VARCHAR(50) COLLATE utf8mb4_unicode_ci NOT NULL,
        rev_date DATE NOT NULL,
        PRIMARY KEY (room_id, rev_date)
    ) AS
    SELECT DISTINCT COALESCE(sb.RentalRoomId1, sb.RentalRoomId2) AS room_id, COALESCE(sb.rev_date, DATE(rnb.date)) AS rev_date
    FROM room_night_bills rnb
    INNER JOIN tmp_ra_bills sb ON sb.Ma = rnb.bill_id
    WHERE COALESCE(sb.RentalRoomId1, sb.RentalRoomId2) IS NOT NULL
      AND COALESCE(sb.rev_date, DATE(rnb.date)) IS NOT NULL;

    DROP TEMPORARY TABLE IF EXISTS tmp_ra_billed_svc_dates;
    CREATE TEMPORARY TABLE tmp_ra_billed_svc_dates (
        room_id VARCHAR(50) COLLATE utf8mb4_unicode_ci NOT NULL,
        service_code VARCHAR(32) COLLATE utf8mb4_unicode_ci NOT NULL,
        rev_date DATE NOT NULL,
        PRIMARY KEY (room_id, service_code, rev_date)
    ) AS
    SELECT DISTINCT COALESCE(sb.RentalRoomId1, sb.RentalRoomId2) AS room_id, sb.ServiceId AS service_code, sb.rev_date
    FROM tmp_ra_bills sb
    WHERE COALESCE(sb.RentalRoomId1, sb.RentalRoomId2) IS NOT NULL
      AND sb.rev_date IS NOT NULL
      AND sb.ServiceId <> '';

    DROP TEMPORARY TABLE IF EXISTS tmp_ra_brs_rm;
    CREATE TEMPORARY TABLE tmp_ra_brs_rm (
        room_id VARCHAR(50) COLLATE utf8mb4_unicode_ci NOT NULL,
        service_date DATE NOT NULL,
        rm_amt DECIMAL(18,2) NOT NULL DEFAULT 0,
        PRIMARY KEY (room_id, service_date)
    ) AS
    SELECT brs.booking_room_id AS room_id, DATE(brs.service_date) AS service_date,
           SUM(COALESCE(brs.total_amount, brs.rate * COALESCE(brs.quantity, 1), 0)) AS rm_amt
    FROM booking_room_services brs
    INNER JOIN tmp_ra_rooms r ON r.room_id = brs.booking_room_id
    WHERE brs.deleted_at IS NULL
      AND UPPER(brs.service_code) = 'RM'
      AND brs.service_date <= v_report_date
    GROUP BY brs.booking_room_id, DATE(brs.service_date);

    DROP TEMPORARY TABLE IF EXISTS tmp_ra_rev_lines;
    CREATE TEMPORARY TABLE tmp_ra_rev_lines (
        booking_id BIGINT NOT NULL,
        ServiceId VARCHAR(32) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
        rev_date DATE NULL,
        total_amt DECIMAL(18,2) NOT NULL DEFAULT 0,
        KEY idx_ra_rl_bk (booking_id)
    );

    /* 1. Billed room nights (SP3004 + SP3000) */
    INSERT INTO tmp_ra_rev_lines (booking_id, ServiceId, rev_date, total_amt)
    SELECT
        eb.booking_id,
        'RM',
        sb.rev_date,
        COALESCE(sb.raw_total_amt0, rnb.rate, sb.raw_amount, 0)
    FROM tmp_ra_bills sb
    INNER JOIN room_night_bills rnb ON rnb.bill_id = sb.Ma
    INNER JOIN tmp_ra_bookings eb ON eb.booking_id = COALESCE(NULLIF(sb.RegisterID2, 0), sb.room1_booking_id, sb.room2_booking_id, NULLIF(sb.RegisterId1, 0));

    /* 2. Projected unbilled RM nights on or after v_system_date (and on v_report_date if unbilled) */
    INSERT INTO tmp_ra_rev_lines (booking_id, ServiceId, rev_date, total_amt)
    WITH RECURSIVE date_span AS (
        SELECT LEAST(v_report_date, COALESCE(v_system_date, v_report_date)) AS dt
        UNION ALL
        SELECT DATE_ADD(dt, INTERVAL 1 DAY)
        FROM date_span
        WHERE dt < v_report_date
          AND dt < DATE_ADD(LEAST(v_report_date, COALESCE(v_system_date, v_report_date)), INTERVAL 365 DAY)
    )
    SELECT
        r.booking_id,
        'RM',
        ds.dt,
        COALESCE(brs_rm.rm_amt, NULLIF(r.rate, 0), 0)
    FROM tmp_ra_rooms r
    INNER JOIN date_span ds
        ON ds.dt >= r.arrival_date
       AND ds.dt < r.end_date
       AND (ds.dt >= v_system_date OR ds.dt = v_report_date)
    LEFT JOIN tmp_ra_billed_rm_dates brm ON brm.room_id = r.room_id AND brm.rev_date = ds.dt
    LEFT JOIN tmp_ra_brs_rm brs_rm ON brs_rm.room_id = r.room_id AND brs_rm.service_date = ds.dt
    WHERE r.status IN (0, 1)
      AND brm.room_id IS NULL;

    /* 3. Billed non-RM services (room-owned & transferred via RentalRoomId2 -> RegisterID2) */
    INSERT INTO tmp_ra_rev_lines (booking_id, ServiceId, rev_date, total_amt)
    SELECT
        eb.booking_id,
        sb.ServiceId,
        sb.rev_date,
        COALESCE(sb.raw_total_amt0, sb.raw_amount, 0)
    FROM tmp_ra_bills sb
    INNER JOIN tmp_ra_bookings eb ON eb.booking_id = COALESCE(NULLIF(sb.RegisterID2, 0), sb.room2_booking_id, sb.room1_booking_id, NULLIF(sb.RegisterId1, 0))
    WHERE sb.ServiceId <> 'RM';

    /* 4. Unbilled supplementary services from booking_room_services (SP2102 / Task 588) */
    INSERT INTO tmp_ra_rev_lines (booking_id, ServiceId, rev_date, total_amt)
    SELECT
        r.booking_id,
        UPPER(COALESCE(brs.service_code, '')),
        DATE(brs.service_date),
        COALESCE(brs.total_amount, brs.quantity * brs.rate, 0)
    FROM booking_room_services brs
    INNER JOIN tmp_ra_rooms r ON r.room_id = brs.booking_room_id
    LEFT JOIN tmp_ra_billed_svc_dates bsd
        ON bsd.room_id = r.room_id
       AND bsd.service_code = UPPER(brs.service_code)
       AND bsd.rev_date = DATE(brs.service_date)
    WHERE brs.deleted_at IS NULL
      AND r.status IN (0, 1, 2)
      AND brs.service_bill_id IS NULL
      AND COALESCE(brs.is_posted, 0) = 0
      AND UPPER(COALESCE(brs.service_code, '')) <> 'RM'
      AND DATE(brs.service_date) <= v_report_date
      AND bsd.room_id IS NULL;

    DROP TEMPORARY TABLE IF EXISTS tmp_ra_rev_details;
    CREATE TEMPORARY TABLE tmp_ra_rev_details (
        booking_id BIGINT NOT NULL PRIMARY KEY,
        room_today DECIMAL(18,2) NOT NULL DEFAULT 0,
        extra_room_today DECIMAL(18,2) NOT NULL DEFAULT 0,
        breakfast_surcharge_today DECIMAL(18,2) NOT NULL DEFAULT 0,
        minibar_today DECIMAL(18,2) NOT NULL DEFAULT 0,
        laundry_today DECIMAL(18,2) NOT NULL DEFAULT 0,
        broken_today DECIMAL(18,2) NOT NULL DEFAULT 0,
        restaurant_today DECIMAL(18,2) NOT NULL DEFAULT 0,
        other_today DECIMAL(18,2) NOT NULL DEFAULT 0,
        prev_day DECIMAL(18,2) NOT NULL DEFAULT 0
    ) AS
    SELECT
        booking_id,
        SUM(CASE WHEN ServiceId = 'RM' AND rev_date = v_report_date THEN total_amt ELSE 0 END) AS room_today,
        SUM(CASE WHEN ServiceId IN ('EB','EP','ER','KC','UP','EI','LO') AND rev_date = v_report_date THEN total_amt ELSE 0 END) AS extra_room_today,
        SUM(CASE WHEN ServiceId IN ('BD','BF') AND rev_date = v_report_date THEN total_amt ELSE 0 END) AS breakfast_surcharge_today,
        SUM(CASE WHEN ServiceId IN ('MB','MN') AND rev_date = v_report_date THEN total_amt ELSE 0 END) AS minibar_today,
        SUM(CASE WHEN ServiceId = 'LA' AND rev_date = v_report_date THEN total_amt ELSE 0 END) AS laundry_today,
        SUM(CASE WHEN ServiceId IN ('BR','BK') AND rev_date = v_report_date THEN total_amt ELSE 0 END) AS broken_today,
        SUM(CASE WHEN ServiceId = 'FB' AND rev_date = v_report_date THEN total_amt ELSE 0 END) AS restaurant_today,
        SUM(CASE WHEN ServiceId NOT IN ('RM','EB','EP','ER','KC','UP','EI','LO','BD','BF','MB','MN','LA','BR','BK','FB') AND rev_date = v_report_date THEN total_amt ELSE 0 END) AS other_today,
        SUM(CASE WHEN rev_date <> v_report_date THEN total_amt ELSE 0 END) AS prev_day
    FROM tmp_ra_rev_lines
    GROUP BY booking_id;

    DROP TEMPORARY TABLE IF EXISTS tmp_ra_payments;
    CREATE TEMPORARY TABLE tmp_ra_payments (
        pay_pk BIGINT UNSIGNED NOT NULL PRIMARY KEY,
        booking_id BIGINT NOT NULL,
        payment_method_id VARCHAR(50) COLLATE utf8mb4_unicode_ci NULL,
        amount DECIMAL(18,2) NOT NULL DEFAULT 0
    );

    INSERT IGNORE INTO tmp_ra_payments
    SELECT p.id, p.booking_id, p.payment_method_id, COALESCE(p.amount, 0)
    FROM payments p
    INNER JOIN tmp_ra_bookings eb ON eb.booking_id = p.booking_id
    WHERE COALESCE(p.edit_flag, 0) = 0
      AND p.deleted_at IS NULL
      AND p.date < DATE_ADD(CAST(v_report_date AS DATETIME), INTERVAL 1 DAY);

    INSERT IGNORE INTO tmp_ra_payments
    SELECT p.id, r.booking_id, p.payment_method_id, COALESCE(p.amount, 0)
    FROM payments p
    INNER JOIN tmp_ra_rooms r ON r.room_id = p.booking_room_id
    WHERE COALESCE(p.edit_flag, 0) = 0
      AND p.deleted_at IS NULL
      AND COALESCE(p.booking_id, 0) = 0
      AND p.date < DATE_ADD(CAST(v_report_date AS DATETIME), INTERVAL 1 DAY);

    DROP TEMPORARY TABLE IF EXISTS tmp_ra_pay_details;
    CREATE TEMPORARY TABLE tmp_ra_pay_details (
        booking_id BIGINT NOT NULL PRIMARY KEY,
        cash_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
        bank_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
        commission_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
        city_ledger_amount DECIMAL(18,2) NOT NULL DEFAULT 0
    ) AS
    SELECT
        p.booking_id,
        SUM(CASE WHEN COALESCE(pm.code, p.payment_method_id) IN ('CA','TM') OR COALESCE(pm.payment_group, 0) = 1 THEN p.amount ELSE 0 END) AS cash_amount,
        SUM(CASE WHEN COALESCE(pm.code, p.payment_method_id) IN ('BT','CD','CK') OR COALESCE(pm.payment_group, 0) = 2 THEN p.amount ELSE 0 END) AS bank_amount,
        SUM(CASE WHEN COALESCE(pm.code, p.payment_method_id) = 'HH' THEN p.amount ELSE 0 END) AS commission_amount,
        SUM(CASE WHEN COALESCE(pm.code, p.payment_method_id) = 'AC' OR COALESCE(pm.payment_group, 0) = 4 THEN p.amount ELSE 0 END) AS city_ledger_amount
    FROM tmp_ra_payments p
    LEFT JOIN payment_methods pm ON pm.code = p.payment_method_id OR CAST(pm.id AS CHAR) = p.payment_method_id
    GROUP BY p.booking_id;

    WITH calculated AS (
        SELECT
            eb.booking_id,
            eb.booking_name,
            eb.company_name,
            eb.arrival_date,
            eb.departure_date,
            eb.room_count,
            ROUND(COALESCE(rd.room_today, 0), 0) AS room_today,
            ROUND(COALESCE(rd.extra_room_today, 0), 0) AS extra_room_today,
            ROUND(COALESCE(rd.breakfast_surcharge_today, 0), 0) AS breakfast_surcharge_today,
            ROUND(COALESCE(rd.minibar_today, 0), 0) AS minibar_today,
            ROUND(COALESCE(rd.laundry_today, 0), 0) AS laundry_today,
            ROUND(COALESCE(rd.broken_today, 0), 0) AS broken_today,
            ROUND(COALESCE(rd.restaurant_today, 0), 0) AS restaurant_today,
            ROUND(COALESCE(rd.other_today, 0), 0) AS other_today,
            ROUND(COALESCE(rd.prev_day, 0), 0) AS prev_day,
            ROUND(COALESCE(pd.cash_amount, 0), 0) AS cash_amount,
            ROUND(COALESCE(pd.bank_amount, 0), 0) AS bank_amount,
            ROUND(COALESCE(pd.commission_amount, 0), 0) AS commission_amount,
            ROUND(COALESCE(pd.city_ledger_amount, 0), 0) AS city_ledger_amount
        FROM tmp_ra_bookings eb
        LEFT JOIN tmp_ra_rev_details rd ON rd.booking_id = eb.booking_id
        LEFT JOIN tmp_ra_pay_details pd ON pd.booking_id = eb.booking_id
    )
    SELECT
        ROW_NUMBER() OVER (ORDER BY arrival_date, booking_id) AS `Index`,
        CONCAT(v_prefix, CAST(booking_id AS CHAR)) AS BookingId,
        CONCAT(v_prefix, CAST(booking_id AS CHAR)) AS Ma,
        booking_name AS GuestName,
        booking_name AS BookingName,
        company_name AS BusinessName,
        company_name AS Company,
        DATE_FORMAT(arrival_date, '%d/%m/%Y') AS ArrivalDate,
        DATE_FORMAT(departure_date, '%d/%m/%Y') AS DepartureDate,
        room_count AS RoomCount,
        room_count AS RoomNo,
        room_today AS RoomToday,
        extra_room_today AS ExtraRoomToday,
        minibar_today AS MinibarToday,
        laundry_today AS LaundryToday,
        broken_today AS BrokenToday,
        restaurant_today AS RestaurantToday,
        breakfast_surcharge_today AS BreakfastSurchargeToday,
        other_today AS OtherToday,
        ROUND(room_today + extra_room_today + breakfast_surcharge_today + minibar_today + laundry_today + broken_today + restaurant_today + other_today, 0) AS TotalToday,
        prev_day AS PrevDay,
        ROUND(room_today + extra_room_today + breakfast_surcharge_today + minibar_today + laundry_today + broken_today + restaurant_today + other_today + prev_day, 0) AS TotalRevenue,
        cash_amount AS Cash,
        bank_amount AS BankTransfer,
        commission_amount AS Commission,
        city_ledger_amount AS CityLedger,
        GREATEST(0, ROUND((room_today + extra_room_today + breakfast_surcharge_today + minibar_today + laundry_today + broken_today + restaurant_today + other_today + prev_day) - (cash_amount + bank_amount + commission_amount + city_ledger_amount), 0)) AS InhouseRoom
    FROM calculated
    WHERE room_count > 0
      AND (room_today + extra_room_today + breakfast_surcharge_today + minibar_today + laundry_today + broken_today + restaurant_today + other_today + prev_day) <> 0
    ORDER BY arrival_date, booking_id;

    DROP TEMPORARY TABLE IF EXISTS tmp_ra_day_billed;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_bookings;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_rooms;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_bills;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_billed_rm_dates;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_billed_svc_dates;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_brs_rm;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_rev_lines;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_rev_details;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_payments;
    DROP TEMPORARY TABLE IF EXISTS tmp_ra_pay_details;
END
SQL;
    }

    private function previousTotalRevenueSql(): string
    {
        return <<<'SQL'
CREATE PROCEDURE `rpt_total_revenue`(
    IN p_from_date DATE,
    IN p_to_date DATE,
    IN p_view_by_time TINYINT,
    IN p_from_time VARCHAR(5),
    IN p_to_time VARCHAR(5),
    IN p_department VARCHAR(10),
    IN p_outlet VARCHAR(10),
    IN p_user VARCHAR(50),
    IN p_view_free TINYINT,
    IN p_amount_type VARCHAR(10)
)
    READS SQL DATA
BEGIN
    /* p_amount_type (TOTAL / NOT_VAT) is applied by TotalRevenueDataAdapter:
       both amount and original_rate are returned below. */
    DECLARE v_to_date DATE;
    DECLARE v_from_date DATE;
    DECLARE v_by_time TINYINT;
    DECLARE v_from_time TIME;
    DECLARE v_to_time TIME;
    DECLARE v_month_start DATE;
    DECLARE v_year_start DATE;

    SET v_to_date = COALESCE(p_to_date, p_from_date, CURRENT_DATE());
    SET v_from_date = LEAST(COALESCE(p_from_date, v_to_date), v_to_date);
    SET v_by_time = IF(COALESCE(p_view_by_time, 0) = 1, 1, 0);
    SET v_from_time = IF(v_by_time = 1, COALESCE(TIME(NULLIF(TRIM(p_from_time), '')), '00:00:00'), '00:00:00');
    SET v_to_time = IF(v_by_time = 1, COALESCE(TIME(NULLIF(TRIM(p_to_time), '')), '23:59:00'), '23:59:59');
    SET v_month_start = DATE_SUB(v_to_date, INTERVAL DAYOFMONTH(v_to_date) - 1 DAY);
    SET v_year_start = MAKEDATE(YEAR(v_to_date), 1);

    WITH bill_lines AS (
        SELECT
            sb.PaymentId AS payment_id,
            TIMESTAMP(DATE(sb.Date), COALESCE(NULLIF(TIME(sb.Date), '00:00:00'), TIME(NULLIF(TRIM(sb.OpenTime), '')), '00:00:00')) AS bill_at,
            DATE(sb.Date) AS bill_business_date,
            UPPER(TRIM(COALESCE(d.ServiceId, ''))) AS service_id,
            UPPER(TRIM(COALESCE(d.DepartmentId, ''))) AS department_id,
            CASE WHEN UPPER(TRIM(COALESCE(sb.ServiceId, ''))) = 'RM' THEN 1 ELSE 0 END AS is_room_bill,
            COALESCE(d.Amount, 0) AS amount,
            COALESCE(d.OriginalRate, 0) AS original_rate,
            COALESCE(d.ServiceChargeAmount, 0) AS service_charge_amount,
            COALESCE(d.TaxAmount, 0) AS tax_amount
        FROM service_bills AS sb
        INNER JOIN service_bill_details AS d
            ON d.BillServiceId = sb.Ma
        WHERE COALESCE(sb.Edit, 0) = 0
          AND sb.Date >= DATE_SUB(LEAST(v_year_start, v_from_date), INTERVAL 1 DAY)
          AND sb.Date < DATE_ADD(v_to_date, INTERVAL 1 DAY)
          AND (COALESCE(TRIM(p_department), '') = '' OR sb.DepartmentId = TRIM(p_department))
          AND (COALESCE(TRIM(p_outlet), '') = '' OR sb.Outlet = TRIM(p_outlet))
          AND (COALESCE(TRIM(p_user), '') = '' OR sb.Username = TRIM(p_user))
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
    ),
    windows AS (
        SELECT 'DAY' AS period_code, 1 AS period_order,
               TIMESTAMP(DATE_SUB(v_from_date, INTERVAL v_by_time DAY), v_from_time) AS window_from,
               TIMESTAMP(v_to_date, v_to_time) AS window_to,
               0 AS unpaid_only
        UNION ALL
        SELECT 'MTD', 2, TIMESTAMP(DATE_SUB(v_month_start, INTERVAL v_by_time DAY), v_from_time), TIMESTAMP(v_to_date, v_to_time), 0
        UNION ALL
        SELECT 'YTD', 3, TIMESTAMP(DATE_SUB(v_year_start, INTERVAL v_by_time DAY), v_from_time), TIMESTAMP(v_to_date, v_to_time), 0
        UNION ALL
        SELECT 'CTM', 4, TIMESTAMP(DATE_SUB(v_month_start, INTERVAL v_by_time DAY), v_from_time), TIMESTAMP(v_to_date, v_to_time), 1
    )
    SELECT
        w.period_code,
        CASE WHEN w.period_code = 'DAY' THEN DATE_FORMAT(bl.bill_business_date, '%Y-%m-%d') ELSE '' END AS business_date,
        bl.service_id,
        bl.department_id,
        bl.is_room_bill,
        SUM(bl.amount) AS amount,
        SUM(bl.original_rate) AS original_rate,
        SUM(bl.service_charge_amount) AS service_charge_amount,
        SUM(bl.tax_amount) AS tax_amount
    FROM windows AS w
    INNER JOIN bill_lines AS bl
        ON bl.bill_at BETWEEN w.window_from AND w.window_to
       AND (w.unpaid_only = 0 OR bl.payment_id IS NULL)
    GROUP BY
        w.period_code, w.period_order,
        business_date,
        bl.service_id, bl.department_id, bl.is_room_bill
    ORDER BY w.period_order, business_date, bl.service_id, bl.department_id, bl.is_room_bill;
END
SQL;
    }
};
