<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Adds missing legacy left-panel controls verified live on https://hotel.hktsolution.vn/pms/modules/:
 *  - #65 ACCOMMODATION_REGISTER_DK14 (`?name=kinhdoanhdichvuluutru`):
 *      + `p_id_number_option` ("Giấy tờ": ALL / HAS_ID / NO_ID)
 *  - #67 BOOKING_LOG_BY_TIME (`?name=bookingenteredonandby`):
 *      + `p_division` ("Chi nhánh": __current__ / __all__)
 *      + `p_show_detail` ("Chi tiết": 0 = grouped by booking, 1 = detail row per room)
 *  - #13 NO_SHOW & #15 NO_SHOW_BY_DAY:
 *      + Fix `p_division = '__all__'` returning 0 rows (align with `p_division = '__current__'`)
 */
return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql') {
            return;
        }
        $this->patchDk14Up($db);
        $this->patchBookingLogUp($db);
        $this->patchNoShowDivisionUp($db);
        $this->updateSchemasUp($db);
    }

    public function down(): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql') {
            return;
        }
        $this->updateSchemasDown($db);
        $this->patchNoShowDivisionDown($db);
        $this->patchDk14Down($db);
        $this->patchBookingLogDown($db);
    }

    private function patchNoShowDivisionUp($db): void
    {
        $old = "p_division IS NULL OR p_division = '' OR p_division = '__current__' OR hs.division = p_division";
        $new = "p_division IS NULL OR p_division = '' OR p_division = '__current__' OR p_division = '__all__' OR hs.division = p_division";
        foreach (['rpt_no_show', 'rpt_no_show_by_day'] as $proc) {
            $sql = $this->getProcSql($db, $proc);
            if (str_contains($sql, "p_division = '__all__'")) {
                continue;
            }
            $sql = $this->replaceOnce($sql, $old, $new, "{$proc} up division __all__");
            $this->recreateProc($db, $proc, $sql);
        }
    }

    private function patchNoShowDivisionDown($db): void
    {
        $old = "p_division IS NULL OR p_division = '' OR p_division = '__current__' OR p_division = '__all__' OR hs.division = p_division";
        $new = "p_division IS NULL OR p_division = '' OR p_division = '__current__' OR hs.division = p_division";
        foreach (['rpt_no_show', 'rpt_no_show_by_day'] as $proc) {
            $sql = $this->getProcSql($db, $proc);
            if (!str_contains($sql, "p_division = '__all__'")) {
                continue;
            }
            $sql = $this->replaceOnce($sql, $old, $new, "{$proc} down division __all__");
            $this->recreateProc($db, $proc, $sql);
        }
    }

    private function patchDk14Up($db): void
    {
        $sql = $this->getProcSql($db, 'rpt_accommodation_register_dk14');
        if (str_contains($sql, 'p_id_number_option')) {
            return;
        }

        $oldSig = "IN p_room_number VARCHAR(30)\n)";
        $newSig = "IN p_room_number VARCHAR(30),\n    IN p_id_number_option VARCHAR(20)\n)";
        $sql = $this->replaceOnce($sql, $oldSig, $newSig, 'dk14 up sig');

        $oldWhere = "OR (UPPER(p_nationality_scope) = 'VN' AND NatUpper IN ('VNM', 'VN'))\n      )";
        $newWhere = $oldWhere . "\n      AND (\n        COALESCE(NULLIF(UPPER(TRIM(p_id_number_option)), ''), 'ALL') = 'ALL'\n        OR (UPPER(TRIM(p_id_number_option)) = 'HAS_ID' AND NULLIF(TRIM(PassPort), '') IS NOT NULL)\n        OR (UPPER(TRIM(p_id_number_option)) = 'NO_ID' AND NULLIF(TRIM(PassPort), '') IS NULL)\n      )";
        $sql = $this->replaceOnce($sql, $oldWhere, $newWhere, 'dk14 up where');

        $this->recreateProc($db, 'rpt_accommodation_register_dk14', $sql);
    }

    private function patchDk14Down($db): void
    {
        $sql = $this->getProcSql($db, 'rpt_accommodation_register_dk14');
        if (!str_contains($sql, 'p_id_number_option')) {
            return;
        }

        $oldSig = "IN p_room_number VARCHAR(30),\n    IN p_id_number_option VARCHAR(20)\n)";
        $newSig = "IN p_room_number VARCHAR(30)\n)";
        $sql = $this->replaceOnce($sql, $oldSig, $newSig, 'dk14 down sig');

        $removeWhere = "\n      AND (\n        COALESCE(NULLIF(UPPER(TRIM(p_id_number_option)), ''), 'ALL') = 'ALL'\n        OR (UPPER(TRIM(p_id_number_option)) = 'HAS_ID' AND NULLIF(TRIM(PassPort), '') IS NOT NULL)\n        OR (UPPER(TRIM(p_id_number_option)) = 'NO_ID' AND NULLIF(TRIM(PassPort), '') IS NULL)\n      )";
        $sql = $this->replaceOnce($sql, $removeWhere, '', 'dk14 down where');

        $this->recreateProc($db, 'rpt_accommodation_register_dk14', $sql);
    }

    private function patchBookingLogUp($db): void
    {
        $sql = $this->getProcSql($db, 'rpt_booking_log_by_time');
        if (str_contains($sql, 'p_show_detail')) {
            return;
        }

        $oldSig = "IN p_booking_status INT\n)";
        $newSig = "IN p_booking_status INT,\n    IN p_division VARCHAR(50),\n    IN p_show_detail TINYINT\n)";
        $sql = $this->replaceOnce($sql, $oldSig, $newSig, 'bklog up sig');

        $oldDecl = "DECLARE v_status INT DEFAULT COALESCE(p_booking_status, 0);";
        $newDecl = $oldDecl . "\n    DECLARE v_division VARCHAR(50) DEFAULT TRIM(COALESCE(p_division, ''));\n    DECLARE v_show_detail TINYINT DEFAULT COALESCE(p_show_detail, 0);";
        $sql = $this->replaceOnce($sql, $oldDecl, $newDecl, 'bklog up decl');

        $oldStart = "    SELECT\n        ROW_NUMBER() OVER (ORDER BY r.status_booking DESC, r.bk_date ASC, r.booking_id ASC) AS STT,";
        $oldEnd = "        ort.orig_room_type_summary\n    ORDER BY STT;";

        $startPos = strpos($sql, $oldStart);
        $endPos = strpos($sql, $oldEnd);
        if ($startPos === false || $endPos === false || $endPos <= $startPos) {
            throw new RuntimeException('Cannot locate final SELECT block in rpt_booking_log_by_time');
        }
        $endPos += strlen($oldEnd);
        $origSelect = substr($sql, $startPos, $endPos - $startPos);

        // Add division filter to summary branch
        $origSelectWithDiv = $this->replaceOnce(
            $origSelect,
            "AND (v_status = 0 OR r.bk_status_id = v_status OR r.rs_id = v_status OR r.rs_booking_status_id = v_status)",
            "AND (v_status = 0 OR r.bk_status_id = v_status OR r.rs_id = v_status OR r.rs_booking_status_id = v_status)\n      AND (v_division IN ('', '__all__', '__current__') OR r.division = v_division)",
            'bklog up summary div'
        );

        $detailSelect = <<<'SQL'
    IF v_show_detail = 1 THEN
        SELECT
            ROW_NUMBER() OVER (ORDER BY r.status_booking DESC, r.bk_date ASC, r.booking_id ASC, r.rt_order ASC, r.room_number ASC) AS STT,
            r.clerk AS Clerk,
            r.res_time AS ReservationTime,
            r.booking_code AS BookingID,
            r.group_name AS GroupName,
            r.company_name AS CompanyName,
            r.bk_type AS Type,
            r.status_name AS Status,
            r.arv AS ARV,
            r.dept AS DEPT,
            r.nights AS Night,
            CONCAT(1, '/', r.room_nights) AS Rms,
            r.gst AS Gst,
            r.note AS Note,
            r.room_number AS RoomAssigned,
            ROUND(CASE WHEN r.room_nights > 0 THEN r.rev / r.room_nights ELSE r.rev END, 0) AS ARR,
            ROUND(r.rev, 0) AS TLLRev,
            r.division AS Division,
            r.status_booking AS StatusBooking,
            r.rt_code AS RoomType,
            r.ort_code AS OriginalRoomType,
            CASE WHEN r.breakfast = 1 THEN 'BF' ELSE '' END AS Breakfast
        FROM tmp_bklog_rooms r
        WHERE (v_clerk = '' OR r.clerk = v_clerk)
          AND (v_market = 0 OR r.market_segment = v_market)
          AND (v_source = 0 OR r.source_code = v_source)
          AND (v_status = 0 OR r.bk_status_id = v_status OR r.rs_id = v_status OR r.rs_booking_status_id = v_status)
          AND (v_division IN ('', '__all__', '__current__') OR r.division = v_division)
        ORDER BY STT;
    ELSE
SQL;

        $replacement = $detailSelect . "\n" . $origSelectWithDiv . "\n    END IF;";
        $sql = substr_replace($sql, $replacement, $startPos, $endPos - $startPos);

        $this->recreateProc($db, 'rpt_booking_log_by_time', $sql);
    }

    private function patchBookingLogDown($db): void
    {
        $sql = $this->getProcSql($db, 'rpt_booking_log_by_time');
        if (!str_contains($sql, 'p_show_detail')) {
            return;
        }

        $oldSig = "IN p_booking_status INT,\n    IN p_division VARCHAR(50),\n    IN p_show_detail TINYINT\n)";
        $newSig = "IN p_booking_status INT\n)";
        $sql = $this->replaceOnce($sql, $oldSig, $newSig, 'bklog down sig');

        $removeDecl = "\n    DECLARE v_division VARCHAR(50) DEFAULT TRIM(COALESCE(p_division, ''));\n    DECLARE v_show_detail TINYINT DEFAULT COALESCE(p_show_detail, 0);";
        $sql = $this->replaceOnce($sql, $removeDecl, '', 'bklog down decl');

        $detailStart = strpos($sql, "    IF v_show_detail = 1 THEN\n");
        $elseMarker = "    ELSE\n";
        $elsePos = $detailStart !== false ? strpos($sql, $elseMarker, $detailStart) : false;
        $endIfMarker = "\n    END IF;";
        $endIfPos = $elsePos !== false ? strpos($sql, $endIfMarker, $elsePos) : false;

        if ($detailStart === false || $elsePos === false || $endIfPos === false) {
            throw new RuntimeException('Cannot locate IF v_show_detail block in rpt_booking_log_by_time');
        }

        $summary = substr($sql, $elsePos + strlen($elseMarker), $endIfPos - ($elsePos + strlen($elseMarker)));
        $summary = str_replace("\n      AND (v_division IN ('', '__all__', '__current__') OR r.division = v_division)", '', $summary);
        $sql = substr_replace($sql, $summary, $detailStart, ($endIfPos + strlen($endIfMarker)) - $detailStart);

        $this->recreateProc($db, 'rpt_booking_log_by_time', $sql);
    }

    private function updateSchemasUp($db): void
    {
        // #65 ACCOMMODATION_REGISTER_DK14
        $this->appendDsParam($db, 'ACCOMMODATION_REGISTER_DK14', [
            'mode' => 'IN',
            'name' => 'p_id_number_option',
            'position' => 6,
            'required' => false,
            'data_type' => 'varchar',
            'database_type' => 'varchar(20)',
        ]);
        $this->upsertUiField($db, 'ACCOMMODATION_REGISTER_DK14', [
            'name' => 'p_id_number_option',
            'label' => 'Giấy tờ',
            'control' => 'select',
            'default' => 'ALL',
            'options' => [
                ['label' => 'Tất cả', 'value' => 'ALL'],
                ['label' => 'Có số giấy tờ', 'value' => 'HAS_ID'],
                ['label' => 'Không có số giấy tờ', 'value' => 'NO_ID'],
            ],
            'required' => false,
        ]);

        // #67 BOOKING_LOG_BY_TIME
        $this->appendDsParam($db, 'BOOKING_LOG_BY_TIME', [
            'mode' => 'IN',
            'name' => 'p_division',
            'position' => 8,
            'required' => false,
            'data_type' => 'varchar',
            'database_type' => 'varchar(50)',
        ]);
        $this->appendDsParam($db, 'BOOKING_LOG_BY_TIME', [
            'mode' => 'IN',
            'name' => 'p_show_detail',
            'position' => 9,
            'required' => false,
            'data_type' => 'tinyint',
            'database_type' => 'tinyint',
        ]);
        $this->insertUiFieldAfter($db, 'BOOKING_LOG_BY_TIME', 'p_end_date', [
            'name' => 'p_division',
            'label' => 'Chi nhánh',
            'control' => 'select',
            'default' => '__current__',
            'options' => [
                ['label' => 'Tất cả chi nhánh', 'value' => '__all__'],
                ['label' => 'Chi nhánh hiện tại', 'value' => '__current__'],
            ],
            'required' => false,
        ]);
        $this->insertUiFieldBefore($db, 'BOOKING_LOG_BY_TIME', 'p_show_cancel', [
            'name' => 'p_show_detail',
            'label' => 'Chi tiết',
            'control' => 'checkbox',
            'default' => false,
            'required' => false,
        ]);
    }

    private function updateSchemasDown($db): void
    {
        $this->removeDsParam($db, 'ACCOMMODATION_REGISTER_DK14', 'p_id_number_option');
        $this->removeUiField($db, 'ACCOMMODATION_REGISTER_DK14', 'p_id_number_option');

        $this->removeDsParam($db, 'BOOKING_LOG_BY_TIME', 'p_division');
        $this->removeDsParam($db, 'BOOKING_LOG_BY_TIME', 'p_show_detail');
        $this->removeUiField($db, 'BOOKING_LOG_BY_TIME', 'p_division');
        $this->removeUiField($db, 'BOOKING_LOG_BY_TIME', 'p_show_detail');
    }

    private function appendDsParam($db, string $code, array $param): void
    {
        $row = $db->table('report_data_sources')->where('code', $code)->first();
        if (!$row) {
            return;
        }
        $schema = json_decode($row->parameter_schema ?? '[]', true) ?: [];
        foreach ($schema as $existing) {
            if (($existing['name'] ?? '') === $param['name']) {
                return;
            }
        }
        $schema[] = $param;
        $db->table('report_data_sources')->where('id', $row->id)->update([
            'parameter_schema' => json_encode($schema, JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);
    }

    private function removeDsParam($db, string $code, string $name): void
    {
        $row = $db->table('report_data_sources')->where('code', $code)->first();
        if (!$row) {
            return;
        }
        $schema = json_decode($row->parameter_schema ?? '[]', true) ?: [];
        $schema = array_values(array_filter($schema, fn($p) => ($p['name'] ?? '') !== $name));
        $db->table('report_data_sources')->where('id', $row->id)->update([
            'parameter_schema' => json_encode($schema, JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);
    }

    private function upsertUiField($db, string $code, array $field): void
    {
        $row = $db->table('report_definitions')->where('code', $code)->first();
        if (!$row) {
            return;
        }
        $ui = json_decode($row->parameter_ui_schema ?? '[]', true) ?: [];
        foreach ($ui as $idx => $existing) {
            if (($existing['name'] ?? '') === $field['name']) {
                $ui[$idx] = $field;
                $db->table('report_definitions')->where('id', $row->id)->update([
                    'parameter_ui_schema' => json_encode($ui, JSON_UNESCAPED_UNICODE),
                    'updated_at' => now(),
                ]);
                return;
            }
        }
        $ui[] = $field;
        $db->table('report_definitions')->where('id', $row->id)->update([
            'parameter_ui_schema' => json_encode($ui, JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);
    }

    private function insertUiFieldAfter($db, string $code, string $afterName, array $field): void
    {
        $row = $db->table('report_definitions')->where('code', $code)->first();
        if (!$row) {
            return;
        }
        $ui = json_decode($row->parameter_ui_schema ?? '[]', true) ?: [];
        foreach ($ui as $existing) {
            if (($existing['name'] ?? '') === $field['name']) {
                return;
            }
        }
        $next = [];
        $inserted = false;
        foreach ($ui as $existing) {
            $next[] = $existing;
            if (($existing['name'] ?? '') === $afterName) {
                $next[] = $field;
                $inserted = true;
            }
        }
        if (!$inserted) {
            $next[] = $field;
        }
        $db->table('report_definitions')->where('id', $row->id)->update([
            'parameter_ui_schema' => json_encode($next, JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);
    }

    private function insertUiFieldBefore($db, string $code, string $beforeName, array $field): void
    {
        $row = $db->table('report_definitions')->where('code', $code)->first();
        if (!$row) {
            return;
        }
        $ui = json_decode($row->parameter_ui_schema ?? '[]', true) ?: [];
        foreach ($ui as $existing) {
            if (($existing['name'] ?? '') === $field['name']) {
                return;
            }
        }
        $next = [];
        $inserted = false;
        foreach ($ui as $existing) {
            if (($existing['name'] ?? '') === $beforeName) {
                $next[] = $field;
                $inserted = true;
            }
            $next[] = $existing;
        }
        if (!$inserted) {
            $next[] = $field;
        }
        $db->table('report_definitions')->where('id', $row->id)->update([
            'parameter_ui_schema' => json_encode($next, JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);
    }

    private function removeUiField($db, string $code, string $name): void
    {
        $row = $db->table('report_definitions')->where('code', $code)->first();
        if (!$row) {
            return;
        }
        $ui = json_decode($row->parameter_ui_schema ?? '[]', true) ?: [];
        $ui = array_values(array_filter($ui, fn($f) => ($f['name'] ?? '') !== $name));
        $db->table('report_definitions')->where('id', $row->id)->update([
            'parameter_ui_schema' => json_encode($ui, JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);
    }

    private function getProcSql($db, string $procName): string
    {
        $rows = $db->select("SHOW CREATE PROCEDURE `{$procName}`");
        if (empty($rows)) {
            throw new RuntimeException("Procedure not found: {$procName}");
        }
        $sql = (string) ($rows[0]->{'Create Procedure'} ?? '');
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
