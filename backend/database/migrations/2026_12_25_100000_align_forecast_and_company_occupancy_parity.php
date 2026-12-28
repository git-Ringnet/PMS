<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Align parity across the 3 core occupancy reports (ROOM_FORECAST, COMPANY_OCCUPANCY,
 * COMPANY_OCCUPANCY_DETAIL) against legacy SP1600 / sp_023 / sp_055 / sp_078:
 *  - Decision 2: Keep posted Status=4 (No-Show with charge) revenue in CSCT & CSCT Detail,
 *                without counting RoomNight (matching legacy sp_023/sp_055/sp_078 & rpt_room_forecast).
 *  - Decision 3: Restore AND v_is_room_night_day_use = 1 in rpt_room_forecast unposted
 *                same-day Day Use branches so OccRooms doesn't inflate before posting and
 *                drop by 1 after posting when IsRoomNightRoomDayUse = 0.
 *  - Decision 4: Add p_include_breakfast (8th optional param) to rpt_company_occupancy_detail
 *                and sort by CompanyCode, BookingId; export FocRoomNights/HuRoomNights/TotalByDate/
 *                OriginalTotal for weighted ADR footer totals.
 *  - Decision 5: Standardize fallback defaults to SP1600 (Revenue='RM', RevenueER='CN').
 *  - Also align RentalRoomId1-first precedence, legacy_is_day_use + p_area in CSCT RoomAvailable,
 *    and COALESCE(is_room_night, 0) = 1.
 */
return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection();
        if (! in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        (new ReportProcedurePatch)->apply($this->patches(), false);
        $this->updateDetailMetadata($db, false);
    }

    public function down(): void
    {
        $db = DB::connection();
        if (! in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        (new ReportProcedurePatch)->apply($this->patches(), true);
        $this->updateDetailMetadata($db, true);
    }

    private function patches(): array
    {
        $oldDayUseBlock = <<<'SQL'
                                 er.status IN (0, 1)
                                 AND er.arrival_date = c.dt
                                 AND er.departure_date = c.dt
                                 AND er.is_day_use = 1
                                 AND COALESCE(prs.has_rm, 0) = 0
SQL;
        $newDayUseBlock = <<<'SQL'
                                 er.status IN (0, 1)
                                 AND er.arrival_date = c.dt
                                 AND er.departure_date = c.dt
                                 AND er.is_day_use = 1
                                 AND v_is_room_night_day_use = 1
                                 AND COALESCE(prs.has_rm, 0) = 0
SQL;

        return [
            'rpt_room_forecast' => [
                [
                    "    DECLARE v_revenue_codes TEXT DEFAULT 'RM,EB,ER,LO,TB,DN,GN,HN,HT,LH,MR,MS,NB,TO,WS,EI';\n    DECLARE v_er_codes TEXT DEFAULT 'ER,LO,TB,DN,GN,HN,HT,LH,MR,MS,NB,TO,WS,EI';",
                    "    DECLARE v_revenue_codes TEXT DEFAULT 'RM';\n    DECLARE v_er_codes TEXT DEFAULT 'CN';",
                ],
                [
                    $oldDayUseBlock."\n                             )\n                         )\n                     )\n                 )\n                THEN er.id\n            END) AS OccRooms,",
                    $newDayUseBlock."\n                             )\n                         )\n                     )\n                 )\n                THEN er.id\n            END) AS OccRooms,",
                ],
                [
                    $oldDayUseBlock."\n                             )\n                         )\n                     )\n                 )\n                THEN COALESCE(NULLIF(occ_a.guest_cnt, 0), COALESCE(er.adults, 0)) + COALESCE(er.children_qty, 0)",
                    $newDayUseBlock."\n                             )\n                         )\n                     )\n                 )\n                THEN COALESCE(NULLIF(occ_a.guest_cnt, 0), COALESCE(er.adults, 0)) + COALESCE(er.children_qty, 0)",
                ],
                [
                    $oldDayUseBlock."\n                             )\n                         )\n                     )\n                 )\n                 AND UPPER(COALESCE(NULLIF(prs.rm_rate_code, ''), NULLIF(TRIM(er.rate_code), ''), '')) LIKE 'HU%'",
                    $newDayUseBlock."\n                             )\n                         )\n                     )\n                 )\n                 AND UPPER(COALESCE(NULLIF(prs.rm_rate_code, ''), NULLIF(TRIM(er.rate_code), ''), '')) LIKE 'HU%'",
                ],
                [
                    $oldDayUseBlock."\n                             )\n                         )\n                     )\n                 )\n                 AND COALESCE(er.room_internal, 0) = 0",
                    $newDayUseBlock."\n                             )\n                         )\n                     )\n                 )\n                 AND COALESCE(er.room_internal, 0) = 0",
                ],
            ],
            'rpt_company_occupancy' => [
                [
                    "    DECLARE v_er_codes TEXT DEFAULT 'ER';",
                    "    DECLARE v_er_codes TEXT DEFAULT 'CN';",
                ],
                [
                    "    SELECT COALESCE(NULLIF(value, ''), 'ER') INTO v_er_codes FROM hotel_configs WHERE LOWER(name) = 'revenueer' LIMIT 1;",
                    "    SELECT COALESCE(NULLIF(value, ''), 'CN') INTO v_er_codes FROM hotel_configs WHERE LOWER(name) = 'revenueer' LIMIT 1;",
                ],
                [
                    "    SELECT COUNT(*) INTO v_total_rooms FROM rooms WHERE COALESCE(is_internal, 0) = 0 AND room_number NOT LIKE '0%';",
                    "    SELECT COUNT(*) INTO v_total_rooms FROM rooms r_tot LEFT JOIN room_classes rc_tot ON rc_tot.id = r_tot.room_class_id WHERE COALESCE(r_tot.is_internal, 0) = 0 AND r_tot.room_number NOT LIKE '0%' AND COALESCE(rc_tot.legacy_is_day_use, 1) = 1 AND (COALESCE(p_area, '') IN ('', '0') OR r_tot.area COLLATE utf8mb4_unicode_ci = p_area);",
                ],
                [
                    "              FROM room_locks rl\n              INNER JOIN rooms rm ON rm.room_number = rl.room_number\n             WHERE COALESCE(rm.is_internal, 0) = 0\n               AND rm.room_number NOT LIKE '0%'",
                    "              FROM room_locks rl\n              INNER JOIN rooms rm ON rm.room_number = rl.room_number\n              LEFT JOIN room_classes rc_rm ON rc_rm.id = rm.room_class_id\n             WHERE COALESCE(rm.is_internal, 0) = 0\n               AND rm.room_number NOT LIKE '0%'\n               AND COALESCE(rc_rm.legacy_is_day_use, 1) = 1\n               AND (COALESCE(p_area, '') IN ('', '0') OR rm.area COLLATE utf8mb4_unicode_ci = p_area)",
                ],
                [
                    "        DECLARE v_live_er_codes TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'ER';",
                    "        DECLARE v_live_er_codes TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'CN';",
                ],
                [
                    "        DECLARE v_live_foc_cp TINYINT DEFAULT 0;\n        DECLARE v_live_cnt INT DEFAULT 0;",
                    "        DECLARE v_live_foc_cp TINYINT DEFAULT 0;\n        DECLARE v_live_day_use_rn TINYINT DEFAULT 0;\n        DECLARE v_live_cnt INT DEFAULT 0;",
                ],
                [
                    "        SELECT CASE WHEN LOWER(TRIM(COALESCE(value, ''))) IN ('1', 'true', 'yes', 'on') THEN 1 ELSE 0 END INTO v_live_foc_cp FROM hotel_configs WHERE LOWER(name) = 'focbaogomcompliment' LIMIT 1;\n\n        DROP TEMPORARY TABLE IF EXISTS tmp_co_live_cal;",
                    "        SELECT CASE WHEN LOWER(TRIM(COALESCE(value, ''))) IN ('1', 'true', 'yes', 'on') THEN 1 ELSE 0 END INTO v_live_foc_cp FROM hotel_configs WHERE LOWER(name) = 'focbaogomcompliment' LIMIT 1;\n        SELECT CASE WHEN LOWER(TRIM(COALESCE(value, ''))) IN ('1', 'true', 'yes') THEN 1 ELSE 0 END INTO v_live_day_use_rn FROM hotel_configs WHERE LOWER(name) = 'isroomnightroomdayuse' LIMIT 1;\n\n        DROP TEMPORARY TABLE IF EXISTS tmp_co_live_cal;",
                ],
                [
                    "                            OR (\n                                br.arrival_date = COALESCE(br.CheckoutDate, br.departure_date)\n                                AND COALESCE(br.is_day_use, 0) = 1\n                                AND cal.activity_date = br.arrival_date\n                            )",
                    "                            OR (\n                                br.arrival_date = COALESCE(br.CheckoutDate, br.departure_date)\n                                AND COALESCE(br.is_day_use, 0) = 1\n                                AND v_live_day_use_rn = 1\n                                AND cal.activity_date = br.arrival_date\n                            )",
                ],
                [
                    "        SELECT COALESCE(NULLIF(REPLACE(UPPER(TRIM(COALESCE(value, ''))), ' ', ''), ''), 'ER') INTO v_live_er_codes FROM hotel_configs WHERE LOWER(name) = 'revenueer' LIMIT 1;",
                    "        SELECT COALESCE(NULLIF(REPLACE(UPPER(TRIM(COALESCE(value, ''))), ' ', ''), ''), 'CN') INTO v_live_er_codes FROM hotel_configs WHERE LOWER(name) = 'revenueer' LIMIT 1;",
                ],
                [
                    "                       b.id AS booking_id, br.id AS booking_room_id, br.room_class_id, r.area,",
                    "                       b.id AS booking_id, b.status AS booking_status, br.id AS booking_room_id, br.room_class_id, r.area,",
                ],
                [
                    "                  LEFT JOIN booking_rooms br ON br.id = COALESCE(\n                      NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0'),\n                      NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0')\n                  )",
                    "                  LEFT JOIN booking_rooms br ON br.id = COALESCE(\n                      NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0'),\n                      NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0')\n                  )",
                ],
                [
                    "                 WHERE COALESCE(sb.Edit, 0) = 0 AND COALESCE(sb.Status, 1) <> 3\n                   AND b.id IS NOT NULL AND b.deleted_at IS NULL AND b.status NOT IN (3, 4)",
                    "                 WHERE COALESCE(sb.Edit, 0) = 0 AND COALESCE(sb.Status, 1) <> 3\n                   AND b.id IS NOT NULL AND b.deleted_at IS NULL AND b.status <> 3",
                ],
                [
                    "                       CASE WHEN t.is_room = 1 AND (\n                           (t.has_rnb = 1 AND COALESCE(t.is_room_night, 1) = 1)\n                           OR (t.has_rnb = 0 AND t.service_code = 'RM' AND NOT EXISTS (\n                               SELECT 1 FROM service_bills sb2\n                               INNER JOIN room_night_bills rnb2 ON rnb2.bill_id = sb2.Ma\n                                WHERE COALESCE(NULLIF(NULLIF(TRIM(COALESCE(sb2.RentalRoomId2, '')), ''), '0'), NULLIF(NULLIF(TRIM(COALESCE(sb2.RentalRoomId1, '')), ''), '0')) = t.booking_room_id",
                    "                       CASE WHEN t.is_room = 1 AND COALESCE(t.booking_status, 0) <> 4 AND (\n                           (t.has_rnb = 1 AND COALESCE(t.is_room_night, 0) = 1)\n                           OR (t.has_rnb = 0 AND t.service_code = 'RM' AND NOT EXISTS (\n                               SELECT 1 FROM service_bills sb2\n                               INNER JOIN room_night_bills rnb2 ON rnb2.bill_id = sb2.Ma\n                                WHERE COALESCE(NULLIF(NULLIF(TRIM(COALESCE(sb2.RentalRoomId1, '')), ''), '0'), NULLIF(NULLIF(TRIM(COALESCE(sb2.RentalRoomId2, '')), ''), '0')) = t.booking_room_id",
                ],
                [
                    "                   CASE WHEN y.is_night = 1 AND y.rnb_rate_code <> 'HU'\n                             AND (y.rnb_rate_code LIKE 'FOC%' OR (v_live_foc_cp = 1 AND y.rnb_rate_code = 'CP') OR COALESCE(y.rnb_rate, y.amount) = 0) THEN 1 ELSE 0 END,\n                   CASE WHEN y.is_night = 1 AND y.rnb_rate_code = 'HU' THEN 1 ELSE 0 END,",
                    "                   CASE WHEN y.is_night = 1 AND y.rnb_rate_code NOT LIKE 'HU%'\n                             AND (y.rnb_rate_code LIKE 'FOC%' OR (v_live_foc_cp = 1 AND y.rnb_rate_code = 'CP') OR COALESCE(y.rnb_rate, y.amount) = 0) THEN 1 ELSE 0 END,\n                   CASE WHEN y.is_night = 1 AND y.rnb_rate_code LIKE 'HU%' THEN 1 ELSE 0 END,",
                ],
            ],
            'rpt_company_occupancy_detail' => [
                [
                    "    IN p_source_code VARCHAR(50)\n)",
                    "    IN p_source_code VARCHAR(50),\n    IN p_include_breakfast TINYINT\n)",
                ],
                [
                    "           SUM(s.room_revenue), SUM(s.extra_bed_revenue), SUM(s.extra_rollaway_revenue), SUM(s.fb_revenue), SUM(s.other_revenue),\n           SUM(s.total_by_date), SUM(s.original_total),",
                    "           SUM(s.room_revenue - CASE WHEN COALESCE(p_include_breakfast, 1) = 0 THEN s.breakfast_revenue ELSE 0 END), SUM(s.extra_bed_revenue), SUM(s.extra_rollaway_revenue), SUM(s.fb_revenue), SUM(s.other_revenue),\n           SUM(s.total_by_date - CASE WHEN COALESCE(p_include_breakfast, 1) = 0 THEN s.breakfast_revenue ELSE 0 END), SUM(s.original_total),",
                ],
                [
                    "        DECLARE v_live_er_codes TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'ER';",
                    "        DECLARE v_live_er_codes TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'CN';",
                ],
                [
                    "        DECLARE v_live_foc_cp TINYINT DEFAULT 0;\n        DECLARE v_live_cnt INT DEFAULT 0;",
                    "        DECLARE v_live_foc_cp TINYINT DEFAULT 0;\n        DECLARE v_live_day_use_rn TINYINT DEFAULT 0;\n        DECLARE v_live_cnt INT DEFAULT 0;",
                ],
                [
                    "        SELECT CASE WHEN LOWER(TRIM(COALESCE(value, ''))) IN ('1', 'true', 'yes', 'on') THEN 1 ELSE 0 END INTO v_live_foc_cp FROM hotel_configs WHERE LOWER(name) = 'focbaogomcompliment' LIMIT 1;\n\n        DROP TEMPORARY TABLE IF EXISTS tmp_co_live_cal;",
                    "        SELECT CASE WHEN LOWER(TRIM(COALESCE(value, ''))) IN ('1', 'true', 'yes', 'on') THEN 1 ELSE 0 END INTO v_live_foc_cp FROM hotel_configs WHERE LOWER(name) = 'focbaogomcompliment' LIMIT 1;\n        SELECT CASE WHEN LOWER(TRIM(COALESCE(value, ''))) IN ('1', 'true', 'yes') THEN 1 ELSE 0 END INTO v_live_day_use_rn FROM hotel_configs WHERE LOWER(name) = 'isroomnightroomdayuse' LIMIT 1;\n\n        DROP TEMPORARY TABLE IF EXISTS tmp_co_live_cal;",
                ],
                [
                    "                            OR (\n                                br.arrival_date = COALESCE(br.CheckoutDate, br.departure_date)\n                                AND COALESCE(br.is_day_use, 0) = 1\n                                AND cal.activity_date = br.arrival_date\n                            )",
                    "                            OR (\n                                br.arrival_date = COALESCE(br.CheckoutDate, br.departure_date)\n                                AND COALESCE(br.is_day_use, 0) = 1\n                                AND v_live_day_use_rn = 1\n                                AND cal.activity_date = br.arrival_date\n                            )",
                ],
                [
                    "        SELECT COALESCE(NULLIF(REPLACE(UPPER(TRIM(COALESCE(value, ''))), ' ', ''), ''), 'ER') INTO v_live_er_codes FROM hotel_configs WHERE LOWER(name) = 'revenueer' LIMIT 1;",
                    "        SELECT COALESCE(NULLIF(REPLACE(UPPER(TRIM(COALESCE(value, ''))), ' ', ''), ''), 'CN') INTO v_live_er_codes FROM hotel_configs WHERE LOWER(name) = 'revenueer' LIMIT 1;",
                ],
                [
                    "                       b.id AS booking_id, br.id AS booking_room_id, br.room_class_id, r.area,",
                    "                       b.id AS booking_id, b.status AS booking_status, br.id AS booking_room_id, br.room_class_id, r.area,",
                ],
                [
                    "                  LEFT JOIN booking_rooms br ON br.id = COALESCE(\n                      NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0'),\n                      NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0')\n                  )",
                    "                  LEFT JOIN booking_rooms br ON br.id = COALESCE(\n                      NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId1, '')), ''), '0'),\n                      NULLIF(NULLIF(TRIM(COALESCE(sb.RentalRoomId2, '')), ''), '0')\n                  )",
                ],
                [
                    "                 WHERE COALESCE(sb.Edit, 0) = 0 AND COALESCE(sb.Status, 1) <> 3\n                   AND b.id IS NOT NULL AND b.deleted_at IS NULL AND b.status NOT IN (3, 4)",
                    "                 WHERE COALESCE(sb.Edit, 0) = 0 AND COALESCE(sb.Status, 1) <> 3\n                   AND b.id IS NOT NULL AND b.deleted_at IS NULL AND b.status <> 3",
                ],
                [
                    "                       CASE WHEN t.is_room = 1 AND (\n                           (t.has_rnb = 1 AND COALESCE(t.is_room_night, 1) = 1)\n                           OR (t.has_rnb = 0 AND t.service_code = 'RM' AND NOT EXISTS (\n                               SELECT 1 FROM service_bills sb2\n                               INNER JOIN room_night_bills rnb2 ON rnb2.bill_id = sb2.Ma\n                                WHERE COALESCE(NULLIF(NULLIF(TRIM(COALESCE(sb2.RentalRoomId2, '')), ''), '0'), NULLIF(NULLIF(TRIM(COALESCE(sb2.RentalRoomId1, '')), ''), '0')) = t.booking_room_id",
                    "                       CASE WHEN t.is_room = 1 AND COALESCE(t.booking_status, 0) <> 4 AND (\n                           (t.has_rnb = 1 AND COALESCE(t.is_room_night, 0) = 1)\n                           OR (t.has_rnb = 0 AND t.service_code = 'RM' AND NOT EXISTS (\n                               SELECT 1 FROM service_bills sb2\n                               INNER JOIN room_night_bills rnb2 ON rnb2.bill_id = sb2.Ma\n                                WHERE COALESCE(NULLIF(NULLIF(TRIM(COALESCE(sb2.RentalRoomId1, '')), ''), '0'), NULLIF(NULLIF(TRIM(COALESCE(sb2.RentalRoomId2, '')), ''), '0')) = t.booking_room_id",
                ],
                [
                    "                   CASE WHEN y.is_night = 1 AND y.rnb_rate_code <> 'HU'\n                             AND (y.rnb_rate_code LIKE 'FOC%' OR (v_live_foc_cp = 1 AND y.rnb_rate_code = 'CP') OR COALESCE(y.rnb_rate, y.amount) = 0) THEN 1 ELSE 0 END,\n                   CASE WHEN y.is_night = 1 AND y.rnb_rate_code = 'HU' THEN 1 ELSE 0 END,",
                    "                   CASE WHEN y.is_night = 1 AND y.rnb_rate_code NOT LIKE 'HU%'\n                             AND (y.rnb_rate_code LIKE 'FOC%' OR (v_live_foc_cp = 1 AND y.rnb_rate_code = 'CP') OR COALESCE(y.rnb_rate, y.amount) = 0) THEN 1 ELSE 0 END,\n                   CASE WHEN y.is_night = 1 AND y.rnb_rate_code LIKE 'HU%' THEN 1 ELSE 0 END,",
                ],
                [
                    "                   SUM(x.room_revenue), SUM(x.extra_bed), SUM(x.extra_rollaway), SUM(x.fb), SUM(x.other),\n                   SUM(x.room_revenue), SUM(x.original),",
                    "                   SUM(x.room_revenue - CASE WHEN COALESCE(p_include_breakfast, 1) = 0 THEN x.breakfast ELSE 0 END), SUM(x.extra_bed), SUM(x.extra_rollaway), SUM(x.fb), SUM(x.other),\n                   SUM(x.room_revenue - CASE WHEN COALESCE(p_include_breakfast, 1) = 0 THEN x.breakfast ELSE 0 END), SUM(x.original),",
                ],
                [
                    "                       SUM(room_revenue) AS room_revenue, SUM(extra_bed) AS extra_bed, SUM(extra_rollaway) AS extra_rollaway,",
                    "                       SUM(room_revenue) AS room_revenue, SUM(breakfast) AS breakfast, SUM(extra_bed) AS extra_bed, SUM(extra_rollaway) AS extra_rollaway,",
                ],
                [
                    "    SELECT ROW_NUMBER() OVER (ORDER BY CompanyName, ArrivalDate, BookingCode) RowNumber,",
                    "    SELECT ROW_NUMBER() OVER (ORDER BY CompanyCode, BookingId) RowNumber,",
                ],
                [
                    "           ROUND(ExtraBedRevenue, 0) ExtraBedRevenue,\n           ROUND(ChildSurchargeRevenue, 0) ChildSurchargeRevenue,\n           ChildNight\n      FROM (",
                    "           ROUND(ExtraBedRevenue, 0) ExtraBedRevenue,\n           ROUND(ChildSurchargeRevenue, 0) ChildSurchargeRevenue,\n           ChildNight,\n           FocRoomNights,\n           HuRoomNights,\n           ROUND(TotalByDate, 0) TotalByDate,\n           ROUND(OriginalTotal, 0) OriginalTotal\n      FROM (",
                ],
                [
                    "     ORDER BY CompanyName, ArrivalDate, BookingCode;",
                    "     ORDER BY CompanyCode, BookingId;",
                ],
            ],
        ];
    }

    private function updateDetailMetadata($db, bool $rollback): void
    {
        $schema = $db->getSchemaBuilder();
        if (! $schema->hasTable('report_data_sources') || ! $schema->hasTable('report_definitions')) {
            return;
        }

        $source = $db->table('report_data_sources')
            ->where('object_name', 'rpt_company_occupancy_detail')
            ->first(['id', 'parameter_schema', 'sample_parameters']);
        if ($source) {
            $params = json_decode((string) ($source->parameter_schema ?? '[]'), true) ?: [];
            $samples = json_decode((string) ($source->sample_parameters ?? '{}'), true) ?: [];
            $params = array_values(array_filter($params, static fn ($p) => ($p['name'] ?? null) !== 'p_include_breakfast'));
            if ($rollback) {
                unset($samples['p_include_breakfast']);
            } else {
                $params[] = [
                    'name' => 'p_include_breakfast',
                    'mode' => 'IN',
                    'data_type' => 'tinyint',
                    'database_type' => 'tinyint',
                    'position' => 8,
                    'required' => false,
                ];
                $samples['p_include_breakfast'] = 1;
            }
            $db->table('report_data_sources')->where('id', $source->id)->update([
                'parameter_schema' => json_encode($params, JSON_UNESCAPED_UNICODE),
                'sample_parameters' => json_encode($samples, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);
        }

        $def = $db->table('report_definitions')
            ->where('code', 'COMPANY_OCCUPANCY_DETAIL')
            ->first(['id', 'parameter_ui_schema']);
        if ($def) {
            $ui = json_decode((string) ($def->parameter_ui_schema ?? '[]'), true) ?: [];
            $ui = array_values(array_filter($ui, static fn ($f) => ($f['name'] ?? null) !== 'p_include_breakfast'));
            if (! $rollback) {
                $ui[] = [
                    'name' => 'p_include_breakfast',
                    'label' => 'Doanh thu tiền phòng bao gồm ăn sáng',
                    'control' => 'checkbox',
                    'default' => true,
                    'required' => false,
                ];
            }
            $db->table('report_definitions')->where('id', $def->id)->update([
                'parameter_ui_schema' => json_encode($ui, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);
        }

        if (! $rollback && $schema->hasTable('templates')) {
            $tplFile = database_path('report_templates/company_occupancy_detail_reference.php');
            if (is_file($tplFile)) {
                $tplDef = (require $tplFile)->definition();
                $db->table('templates')
                    ->where('report', 'COMPANY_OCCUPANCY_DETAIL_REFERENCE')
                    ->update([
                        'content_html' => $tplDef['content_html'],
                        'content_json' => json_encode($tplDef['content_json'], JSON_UNESCAPED_UNICODE),
                        'updated_at' => now(),
                    ]);
            }
        }

        // Fix COMPANY_OCCUPANCY p_show_detail: toggle its own 14-column detail view
        // (Đêm Khách, Tiền Phòng, Giá Thêm Giường) instead of redirecting to COMPANY_OCCUPANCY_DETAIL.
        $coDef = $db->table('report_definitions')
            ->where('code', 'COMPANY_OCCUPANCY')
            ->first(['id', 'parameter_ui_schema']);
        if ($coDef) {
            $coUi = json_decode((string) ($coDef->parameter_ui_schema ?? '[]'), true) ?: [];
            $changed = false;
            foreach ($coUi as &$field) {
                if (($field['name'] ?? null) === 'p_show_detail') {
                    if ($rollback) {
                        $field['view_mode'] = 'detail';
                        $field['linked_report_code'] = 'COMPANY_OCCUPANCY_DETAIL';
                        $field['view_mode_when'] = [
                            'parameter' => 'p_group_by',
                            'equals' => ['none', ''],
                            'unless_truthy' => ['p_group_by_date', 'p_group_by_market', 'p_group_by_source'],
                        ];
                    } else {
                        unset($field['view_mode'], $field['linked_report_code'], $field['view_mode_when']);
                    }
                    $changed = true;
                }
            }
            unset($field);
            if ($changed) {
                $db->table('report_definitions')->where('id', $coDef->id)->update([
                    'parameter_ui_schema' => json_encode($coUi, JSON_UNESCAPED_UNICODE),
                    'updated_at' => now(),
                ]);
            }
        }
    }
};
