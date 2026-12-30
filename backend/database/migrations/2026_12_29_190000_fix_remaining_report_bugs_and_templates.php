<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Fixes remaining verified defects from the 2026-12-29 full 69-report audit on pms_hkt1:
 *  1. #1 ARRIVING_ROOMS (`rpt_arriving_rooms`): sort chronologically by ArrivalDate before RoomOrder
 *  2. #2 CHECKED_IN_GUESTS (`templates.id=2`): replace sum.NumOfDays -> sum.RoomNight (371 -> 178)
 *  3. #10 CANCELLED_BOOKINGS (`rpt_cancelled_bookings` + UI schema): honor ArrivalDate in summary branch;
 *     point p_booking_id lookup to `cancelled-bookings`
 *  4. #12 CANCELLED_ROOMS (`templates.id=12`): page_orientation -> 'landscape'
 *  5. #13 NO_SHOW (`rpt_no_show` + `templates.id=13`): include all charged room_night_bills nights (G0000116: 4 nights / 3,800,000);
 *     add missing `data-group-field="RoomType"` on group header row
 *  6. #14 SUPPLEMENTARY_SERVICES (`rpt_supplementary_services`): include posted services on moved rooms (`br.status = 100 AND brs.is_posted = 1`, +750,000)
 *  7. #17 CHECKED_OUT_GUESTS (`templates.id=17` + `rpt_checked_out_guests`): replace sum.NumOfDays -> sum.RoomNight (173 -> 89);
 *     honor `p_show_note` on RoomNote/NoteMoi/Note
 *  8. Chronological group ordering (`data-group-sort="SOURCE"`): #18 (tpl 18), #22 (tpl 22), #23 (tpl 23), #24 (tpl 24 & 69), #42 (tpl 45), #49 (tpl 52)
 *  9. #50 REVENUE_ARMY (`templates.id=53`): remove stale `data-group-configured="1"` (flat table has no group header row)
 * 10. #69 MANAGEMENT_REVENUE_STATISTICS (`rpt_management_revenue_statistics`): include `'BC'` in `FB-02` (align 200,000 with #62);
 *     strip raw `(sp_065)` label from section heading
 * 11. Center `<th>` inline `text-align: left` -> `text-align: center` in tpl #6, #7, #42, #44, #68
 */
return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql') {
            return;
        }

        $this->patchArrivingRoomsUp($db);
        $this->patchCancelledBookingsUp($db);
        $this->patchNoShowUp($db);
        $this->patchSupplementaryServicesUp($db);
        $this->patchCheckedOutGuestsUp($db);
        $this->patchMgmtRevStatsUp($db);
        $this->patchTemplatesUp($db);
        $this->patchUiSchemasUp($db);
    }

    public function down(): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql') {
            return;
        }

        $this->patchUiSchemasDown($db);
        $this->patchTemplatesDown($db);
        $this->patchMgmtRevStatsDown($db);
        $this->patchCheckedOutGuestsDown($db);
        $this->patchSupplementaryServicesDown($db);
        $this->patchNoShowDown($db);
        $this->patchCancelledBookingsDown($db);
        $this->patchArrivingRoomsDown($db);
    }

    private function patchArrivingRoomsUp($db): void
    {
        $sql = $this->getProcSql($db, 'rpt_arriving_rooms');
        $old = 'ORDER BY result.RoomOrder, result.RentalRoomId, result.IsMainGuest DESC, result.GuestName;';
        $new = "ORDER BY STR_TO_DATE(result.ArrivalDateGroup, '%d/%m/%Y'), result.RoomOrder, result.RentalRoomId, result.IsMainGuest DESC, result.GuestName;";
        if (str_contains($sql, $old)) {
            $this->recreateProc($db, 'rpt_arriving_rooms', $this->replaceOnce($sql, $old, $new, 'arriving_rooms up'));
        }
    }

    private function patchArrivingRoomsDown($db): void
    {
        $sql = $this->getProcSql($db, 'rpt_arriving_rooms');
        $old = "ORDER BY STR_TO_DATE(result.ArrivalDateGroup, '%d/%m/%Y'), result.RoomOrder, result.RentalRoomId, result.IsMainGuest DESC, result.GuestName;";
        $new = 'ORDER BY result.RoomOrder, result.RentalRoomId, result.IsMainGuest DESC, result.GuestName;';
        if (str_contains($sql, $old)) {
            $this->recreateProc($db, 'rpt_arriving_rooms', $this->replaceOnce($sql, $old, $new, 'arriving_rooms down'));
        }
    }

    private function patchCancelledBookingsUp($db): void
    {
        $sql = $this->getProcSql($db, 'rpt_cancelled_bookings');
        $old = "AND DATE(l.cancelled_at) BETWEEN p_from_date AND p_to_date\n          AND (p_booking_id IS NULL OR b.id = p_booking_id)";
        $new = "AND (\n              (COALESCE(p_view_type, 'CancelDate') = 'ArrivalDate' AND b.arrival_date BETWEEN p_from_date AND p_to_date)\n              OR (COALESCE(p_view_type, 'CancelDate') <> 'ArrivalDate' AND DATE(l.cancelled_at) BETWEEN p_from_date AND p_to_date)\n          )\n          AND (p_booking_id IS NULL OR b.id = p_booking_id)";
        if (str_contains($sql, $old)) {
            $this->recreateProc($db, 'rpt_cancelled_bookings', $this->replaceOnce($sql, $old, $new, 'cancelled_bookings up'));
        }
    }

    private function patchCancelledBookingsDown($db): void
    {
        $sql = $this->getProcSql($db, 'rpt_cancelled_bookings');
        $old = "AND (\n              (COALESCE(p_view_type, 'CancelDate') = 'ArrivalDate' AND b.arrival_date BETWEEN p_from_date AND p_to_date)\n              OR (COALESCE(p_view_type, 'CancelDate') <> 'ArrivalDate' AND DATE(l.cancelled_at) BETWEEN p_from_date AND p_to_date)\n          )\n          AND (p_booking_id IS NULL OR b.id = p_booking_id)";
        $new = "AND DATE(l.cancelled_at) BETWEEN p_from_date AND p_to_date\n          AND (p_booking_id IS NULL OR b.id = p_booking_id)";
        if (str_contains($sql, $old)) {
            $this->recreateProc($db, 'rpt_cancelled_bookings', $this->replaceOnce($sql, $old, $new, 'cancelled_bookings down'));
        }
    }

    private function patchNoShowUp($db): void
    {
        $sql = $this->getProcSql($db, 'rpt_no_show');
        $oldJoin = "    ) charged ON charged.RoomId = br.id\n        AND charged.ChargeDate = COALESCE(billing.BillingDate, DATE(ns.noshow_date))";
        $newJoin = "    ) charged ON charged.RoomId = br.id\n        AND (billing.BillingDate IS NULL OR charged.ChargeDate = billing.BillingDate)";
        if (str_contains($sql, $oldJoin)) {
            $this->recreateProc($db, 'rpt_no_show', $this->replaceOnce($sql, $oldJoin, $newJoin, 'no_show up'));
        }
    }

    private function patchNoShowDown($db): void
    {
        $sql = $this->getProcSql($db, 'rpt_no_show');
        $oldJoin = "    ) charged ON charged.RoomId = br.id\n        AND (billing.BillingDate IS NULL OR charged.ChargeDate = billing.BillingDate)";
        $newJoin = "    ) charged ON charged.RoomId = br.id\n        AND charged.ChargeDate = COALESCE(billing.BillingDate, DATE(ns.noshow_date))";
        if (str_contains($sql, $oldJoin)) {
            $this->recreateProc($db, 'rpt_no_show', $this->replaceOnce($sql, $oldJoin, $newJoin, 'no_show down'));
        }
    }

    private function patchSupplementaryServicesUp($db): void
    {
        $sql = $this->getProcSql($db, 'rpt_supplementary_services');
        $old = "AND br.status IN (0, 1, 2)\n          AND b.deleted_at IS NULL";
        $new = "AND (br.status IN (0, 1, 2) OR (br.status = 100 AND COALESCE(brs.is_posted, 0) = 1))\n          AND b.deleted_at IS NULL";
        // Only patch the BRS branch (first occurrence); keep BCBD branch unchanged
        if (str_contains($sql, 'OR (br.status = 100 AND COALESCE(brs.is_posted, 0) = 1)')) {
            return;
        }
        $target = "AND br.status IN (0, 1, 2)";
        if (str_contains($sql, $target)) {
            $this->recreateProc($db, 'rpt_supplementary_services', $this->replaceOnce(
                $sql,
                $target,
                "AND (br.status IN (0, 1, 2) OR (br.status = 100 AND COALESCE(brs.is_posted, 0) = 1))",
                'supp_services up'
            ));
        }
    }

    private function patchSupplementaryServicesDown($db): void
    {
        $sql = $this->getProcSql($db, 'rpt_supplementary_services');
        $old = "AND (br.status IN (0, 1, 2) OR (br.status = 100 AND COALESCE(brs.is_posted, 0) = 1))";
        $new = "AND br.status IN (0, 1, 2)";
        if (str_contains($sql, $old)) {
            $this->recreateProc($db, 'rpt_supplementary_services', $this->replaceOnce($sql, $old, $new, 'supp_services down'));
        }
    }

    private function patchCheckedOutGuestsUp($db): void
    {
        $sql = $this->getProcSql($db, 'rpt_checked_out_guests');
        $old = "        s.RoomNote,\n        s.RoomNote AS NoteMoi,\n        s.RoomNote AS Note,";
        $new = "        IF(COALESCE(p_show_note, 1) = 1, s.RoomNote, '') AS RoomNote,\n        IF(COALESCE(p_show_note, 1) = 1, s.RoomNote, '') AS NoteMoi,\n        IF(COALESCE(p_show_note, 1) = 1, s.RoomNote, '') AS Note,";
        if (str_contains($sql, $old)) {
            $this->recreateProc($db, 'rpt_checked_out_guests', $this->replaceOnce($sql, $old, $new, 'checked_out up'));
        }
    }

    private function patchCheckedOutGuestsDown($db): void
    {
        $sql = $this->getProcSql($db, 'rpt_checked_out_guests');
        $old = "        IF(COALESCE(p_show_note, 1) = 1, s.RoomNote, '') AS RoomNote,\n        IF(COALESCE(p_show_note, 1) = 1, s.RoomNote, '') AS NoteMoi,\n        IF(COALESCE(p_show_note, 1) = 1, s.RoomNote, '') AS Note,";
        $new = "        s.RoomNote,\n        s.RoomNote AS NoteMoi,\n        s.RoomNote AS Note,";
        if (str_contains($sql, $old)) {
            $this->recreateProc($db, 'rpt_checked_out_guests', $this->replaceOnce($sql, $old, $new, 'checked_out down'));
        }
    }

    private function patchMgmtRevStatsUp($db): void
    {
        $sql = $this->getProcSql($db, 'rpt_management_revenue_statistics');
        $changed = false;
        $oldIn = "WHEN sbd.ServiceId IN ('AL', 'BD', 'BF', 'BU', 'BE')";
        $newIn = "WHEN sbd.ServiceId IN ('AL', 'BC', 'BD', 'BF', 'BU', 'BE')";
        if (str_contains($sql, $oldIn)) {
            $sql = $this->replaceOnce($sql, $oldIn, $newIn, 'mgmt_rev_stats up BC');
            $changed = true;
        }
        $oldNotIn = "'BU','AL','BD','BF','MC'";
        $newNotIn = "'BU','AL','BC','BD','BF','MC'";
        if (str_contains($sql, $oldNotIn)) {
            $sql = str_replace($oldNotIn, $newNotIn, $sql);
            $changed = true;
        }
        $oldLbl = "'VI. Chỉ số Công suất & Vận hành (sp_065)'";
        $newLbl = "'VI. Chỉ số Công suất & Vận hành'";
        if (str_contains($sql, $oldLbl)) {
            $sql = $this->replaceOnce($sql, $oldLbl, $newLbl, 'mgmt_rev_stats up label');
            $changed = true;
        }
        if ($changed) {
            $this->recreateProc($db, 'rpt_management_revenue_statistics', $sql);
        }
    }

    private function patchMgmtRevStatsDown($db): void
    {
        $sql = $this->getProcSql($db, 'rpt_management_revenue_statistics');
        $changed = false;
        $oldIn = "WHEN sbd.ServiceId IN ('AL', 'BC', 'BD', 'BF', 'BU', 'BE')";
        $newIn = "WHEN sbd.ServiceId IN ('AL', 'BD', 'BF', 'BU', 'BE')";
        if (str_contains($sql, $oldIn)) {
            $sql = $this->replaceOnce($sql, $oldIn, $newIn, 'mgmt_rev_stats down BC');
            $changed = true;
        }
        $oldNotIn = "'BU','AL','BC','BD','BF','MC'";
        $newNotIn = "'BU','AL','BD','BF','MC'";
        if (str_contains($sql, $oldNotIn)) {
            $sql = str_replace($oldNotIn, $newNotIn, $sql);
            $changed = true;
        }
        $oldLbl = "'VI. Chỉ số Công suất & Vận hành'";
        $newLbl = "'VI. Chỉ số Công suất & Vận hành (sp_065)'";
        if (str_contains($sql, $oldLbl)) {
            $sql = $this->replaceOnce($sql, $oldLbl, $newLbl, 'mgmt_rev_stats down label');
            $changed = true;
        }
        if ($changed) {
            $this->recreateProc($db, 'rpt_management_revenue_statistics', $sql);
        }
    }

    private function patchTemplatesUp($db): void
    {
        // #2 CHECKED_IN_GUESTS & #17 CHECKED_OUT_GUESTS: sum.NumOfDays -> sum.RoomNight
        foreach ([2, 17] as $tid) {
            $tpl = $db->table('templates')->where('id', $tid)->first();
            if (!$tpl) continue;
            $html = str_replace(
                ['{{group.sum.NumOfDays}}', '{{aggregate.rows.sum.NumOfDays}}'],
                ['{{group.sum.RoomNight}}', '{{aggregate.rows.sum.RoomNight}}'],
                (string)$tpl->content_html
            );
            $json = str_replace(
                ['{{group.sum.NumOfDays}}', '{{aggregate.rows.sum.NumOfDays}}', 'group.sum.NumOfDays', 'aggregate.rows.sum.NumOfDays'],
                ['{{group.sum.RoomNight}}', '{{aggregate.rows.sum.RoomNight}}', 'group.sum.RoomNight', 'aggregate.rows.sum.RoomNight'],
                (string)$tpl->content_json
            );
            $db->table('templates')->where('id', $tid)->update([
                'content_html' => $html,
                'content_json' => $json,
                'updated_at' => now(),
            ]);
        }

        // #12 CANCELLED_ROOMS: landscape
        $db->table('templates')->where('id', 12)->update([
            'page_orientation' => 'landscape',
            'updated_at' => now(),
        ]);

        // #13 NO_SHOW: add data-group-field="RoomType"
        $this->patchTemplateHtml($db, 13, function (string $html): string {
            return str_replace(
                '<tr class="pms-group-header"><td colspan="13" class="charge-group"',
                '<tr class="pms-group-header" data-group-level="0" data-group-field="RoomType" data-group-sort="SOURCE"><td colspan="13" class="charge-group"',
                $html
            );
        });

        // Chronological date group sort -> SOURCE
        $sourceSortFields = [
            18 => 'StayDateGroup',
            22 => 'DateGroup',
            23 => 'Passport',
            24 => 'DateGroup',
            45 => 'InvoiceDateFormatted',
            52 => 'DateHDBH',
            67 => 'DateGroup',
            69 => 'DateGroup',
        ];
        foreach ($sourceSortFields as $tid => $field) {
            $this->patchTemplateHtml($db, $tid, function (string $html) use ($field): string {
                $pattern = '/(<tr[^>]*class="[^"]*pms-group-header[^"]*"[^>]*data-group-field="' . preg_quote($field, '/') . '"[^>]*)data-group-sort="ASC"/i';
                $replaced = preg_replace($pattern, '$1data-group-sort="SOURCE"', $html);
                if ($replaced === $html && !preg_match('/data-group-field="' . preg_quote($field, '/') . '"[^>]*data-group-sort=/i', $html)) {
                    $patternAdd = '/(<tr[^>]*class="[^"]*pms-group-header[^"]*"[^>]*data-group-field="' . preg_quote($field, '/') . '")/i';
                    $replaced = preg_replace($patternAdd, '$1 data-group-sort="SOURCE"', $html);
                }
                return $replaced ?? $html;
            });
        }

        // #50 REVENUE_ARMY (tpl 53): remove stale data-group-configured="1"
        $this->patchTemplateHtml($db, 53, fn (string $html): string => str_replace(' data-group-configured="1"', '', $html));

        // Center inline text-align:left on <th> in tpl #6, #7, #42, #44, #68
        foreach ([6, 7, 42, 44, 68] as $tid) {
            $this->patchTemplateHtml($db, $tid, function (string $html): string {
                return preg_replace_callback('/<th\b([^>]*)>/is', static function (array $m): string {
                    return '<th' . preg_replace('/text-align\s*:\s*left/i', 'text-align: center', $m[1]) . '>';
                }, $html) ?? $html;
            });
        }
    }

    private function patchTemplatesDown($db): void
    {
        foreach ([2, 17] as $tid) {
            $tpl = $db->table('templates')->where('id', $tid)->first();
            if (!$tpl) continue;
            $html = str_replace(
                ['{{group.sum.RoomNight}}', '{{aggregate.rows.sum.RoomNight}}'],
                ['{{group.sum.NumOfDays}}', '{{aggregate.rows.sum.NumOfDays}}'],
                (string)$tpl->content_html
            );
            $json = str_replace(
                ['{{group.sum.RoomNight}}', '{{aggregate.rows.sum.RoomNight}}', 'group.sum.RoomNight', 'aggregate.rows.sum.RoomNight'],
                ['{{group.sum.NumOfDays}}', '{{aggregate.rows.sum.NumOfDays}}', 'group.sum.NumOfDays', 'aggregate.rows.sum.NumOfDays'],
                (string)$tpl->content_json
            );
            $db->table('templates')->where('id', $tid)->update([
                'content_html' => $html,
                'content_json' => $json,
                'updated_at' => now(),
            ]);
        }

        $db->table('templates')->where('id', 12)->update([
            'page_orientation' => 'portrait',
            'updated_at' => now(),
        ]);

        $this->patchTemplateHtml($db, 13, fn (string $html): string => str_replace(
            '<tr class="pms-group-header" data-group-level="0" data-group-field="RoomType" data-group-sort="SOURCE"><td colspan="13" class="charge-group"',
            '<tr class="pms-group-header"><td colspan="13" class="charge-group"',
            $html
        ));

        foreach ([18, 22, 23, 24, 45, 52, 67, 69] as $tid) {
            $this->patchTemplateHtml($db, $tid, fn (string $html): string => str_replace('data-group-sort="SOURCE"', 'data-group-sort="ASC"', $html));
        }

        $this->patchTemplateHtml($db, 53, fn (string $html): string => str_replace(
            '<tbody class="pms-grouped-rows" data-source="rows">',
            '<tbody class="pms-grouped-rows" data-source="rows" data-group-configured="1">',
            $html
        ));
    }

    private function patchUiSchemasUp($db): void
    {
        // #10 CANCELLED_BOOKINGS: point p_booking_id to cancelled-bookings
        $this->updateUiFieldSource($db, 'CANCELLED_BOOKINGS', 'p_booking_id', 'cancelled-bookings');
    }

    private function patchUiSchemasDown($db): void
    {
        $this->updateUiFieldSource($db, 'CANCELLED_BOOKINGS', 'p_booking_id', 'bookings');
    }

    private function updateUiFieldSource($db, string $code, string $fieldName, string $source): void
    {
        $row = $db->table('report_definitions')->where('code', $code)->first();
        if (!$row) return;
        $ui = json_decode($row->parameter_ui_schema ?? '[]', true) ?: [];
        foreach ($ui as &$f) {
            if (($f['name'] ?? '') === $fieldName) {
                $f['options_source'] = $source;
            }
        }
        unset($f);
        $db->table('report_definitions')->where('id', $row->id)->update([
            'parameter_ui_schema' => json_encode($ui, JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);
    }

    private function patchTemplateHtml($db, int $templateId, callable $transform): void
    {
        $tpl = $db->table('templates')->where('id', $templateId)->first();
        if (!$tpl) return;
        $next = $transform((string)$tpl->content_html);
        if ($next !== (string)$tpl->content_html) {
            $db->table('templates')->where('id', $templateId)->update([
                'content_html' => $next,
                'updated_at' => now(),
            ]);
        }
    }

    private function getProcSql($db, string $procName): string
    {
        $rows = $db->select("SHOW CREATE PROCEDURE `{$procName}`");
        if (empty($rows)) {
            throw new RuntimeException("Procedure not found: {$procName}");
        }
        $sql = (string)($rows[0]->{'Create Procedure'} ?? '');
        $sql = preg_replace('/CREATE\s+DEFINER=`[^`]+`@`[^`]+`\s+PROCEDURE/', 'CREATE PROCEDURE', $sql);
        return str_replace("\r\n", "\n", $sql);
    }

    private function recreateProc($db, string $procName, string $sql): void
    {
        $db->unprepared("DROP PROCEDURE IF EXISTS `{$procName}`");
        $db->unprepared($sql);
    }

    private function replaceOnce(string $haystack, string $needle, string $replacement, string $label): string
    {
        $pos = strpos($haystack, $needle);
        if ($pos === false) {
            throw new RuntimeException("Patch anchor not found for {$label}");
        }
        return substr_replace($haystack, $replacement, $pos, strlen($needle));
    }
};
