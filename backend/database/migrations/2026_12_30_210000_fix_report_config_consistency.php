<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Fix verified report config consistency defects (read-only audit 2026-12-30):
 *  1) AverageRoomRateIncludedOthersRoomRevenue boolean parsing:
 *       Unify rpt_company_occupancy, rpt_company_occupancy_detail, rpt_company_occupancy_items
 *       to canonical whitelist IN ('1', 'true', 'yes') (matching RTS, DS, RF, ST, PHP services)
 *       so 'on', 'off', '' no longer diverge (previously CO=ON while RTS/DS=OFF).
 *  2) hotel_configs.Revenue (EB/ER gating) in CO / COD / CO_ITEMS:
 *       When EB or ER is removed from hotel_configs.Revenue (e.g. Revenue='RM'), exclude them
 *       from RoomRevenue / Revenue / TotalByDate / ActualADR to match RF (#60) and RTS (#70),
 *       while keeping ExtraBedRevenue / ExtraRollawayRevenue columns and TotalRevenue intact.
 *       (100% unchanged when Revenue='RM,EB,ER'.)
 *  3) BreakfastRateLon / BreakfastRateChild precedence:
 *       Align rpt_starlet_room_forecast (#68) and rpt_expected_breakfast_1 (#38) to the same
 *       COALESCE(hotel_configs.BreakfastRateLon/Child, hotel_settings.breakfast_*_rate, 0)
 *       precedence as rpt_room_forecast (#60).
 *  4) Booking_BFChildSetServiceId alignment:
 *       Align invalid seeded hotel_settings.booking_bf_child_set_service_id='BF_CHILD' -> 'BD'
 *       (only when 'BF_CHILD' does not exist in hotel_services and 'BD' exists), and add
 *       hotel_settings fallback in rpt_expected_breakfast_1/2 matching rpt_supplementary_services.
 *  5) operationdate clamping:
 *       Add the same operationdate clamp used by RF/CO/WK/MRS to rpt_starlet_room_forecast (#68)
 *       and rpt_room_type_statistics (#70).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        (new ReportProcedurePatch)->apply($this->patches(), false);
        $this->alignBfChildServiceIdUp();
    }

    public function down(): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $this->alignBfChildServiceIdDown();
        (new ReportProcedurePatch)->apply($this->patches(), true);
    }

    private function alignBfChildServiceIdUp(): void
    {
        $db = DB::connection();
        if (! $db->getSchemaBuilder()->hasTable('hotel_settings') || ! $db->getSchemaBuilder()->hasTable('hotel_services')) {
            return;
        }
        $hasBfChild = $db->table('hotel_services')->whereRaw("UPPER(TRIM(code)) = 'BF_CHILD'")->exists();
        $hasBd = $db->table('hotel_services')->whereRaw("UPPER(TRIM(code)) = 'BD'")->exists();
        if (! $hasBfChild && $hasBd) {
            $db->table('hotel_settings')
                ->where('booking_bf_child_set_service_id', 'BF_CHILD')
                ->update(['booking_bf_child_set_service_id' => 'BD', 'updated_at' => now()]);
        }
    }

    private function alignBfChildServiceIdDown(): void
    {
        // Intentionally non-destructive on rollback: 'BF_CHILD' does not exist in hotel_services.
    }

    private function patches(): array
    {
        $avgOld = "SELECT CASE WHEN LOWER(COALESCE(value, '1')) IN ('0', 'false', 'no') THEN 0 ELSE 1 END INTO v_avg_include_other FROM hotel_configs WHERE LOWER(name) = 'averageroomrateincludedothersroomrevenue' LIMIT 1;";
        $avgNew = "SELECT COALESCE(MAX(CASE WHEN LOWER(TRIM(COALESCE(value, ''))) IN ('1', 'true', 'yes') THEN 1 ELSE 0 END), 0) INTO v_avg_include_other FROM hotel_configs WHERE LOWER(name) = 'averageroomrateincludedothersroomrevenue'; /* cfg_avg_wl */";

        $revDeclOld = '    DECLARE v_er_codes TEXT DEFAULT \'CN\';';
        $revDeclNew = "    DECLARE v_er_codes /* cfg_rev_flags */ TEXT DEFAULT 'CN';\n    DECLARE v_eb_in_rev TINYINT DEFAULT 1;\n    DECLARE v_er_in_rev TINYINT DEFAULT 1;\n    DECLARE v_rev_codes_top TEXT DEFAULT 'RM,EB,ER';";

        $revLoadOld = "SELECT COALESCE(NULLIF(value, ''), 'CN') INTO v_er_codes FROM hotel_configs WHERE LOWER(name) = 'revenueer' LIMIT 1;";
        $revLoadNew = "SELECT /* cfg_rev_load */ COALESCE(NULLIF(value, ''), 'CN') INTO v_er_codes FROM hotel_configs WHERE LOWER(name) = 'revenueer' LIMIT 1;\n    SELECT COALESCE(NULLIF(REPLACE(UPPER(TRIM(COALESCE(value, ''))), ' ', ''), ''), 'RM') INTO v_rev_codes_top FROM hotel_configs WHERE LOWER(name) = 'revenue' LIMIT 1;\n    SET v_eb_in_rev = IF(FIND_IN_SET('EB', v_rev_codes_top) > 0, 1, 0);\n    SET v_er_in_rev = IF(FIND_IN_SET('ER', v_rev_codes_top) > 0, 1, 0);";

        $coSnapTotOld = 's.total_by_date - CASE WHEN COALESCE(p_include_breakfast, 1) = 0 THEN s.breakfast_revenue ELSE 0 END + CASE WHEN COALESCE(d.average_room_rate_include_other_revenue, 0) = 1 THEN s.extra_bed_revenue + s.extra_rollaway_revenue ELSE 0 END,';
        $coSnapTotNew = 's.total_by_date - CASE WHEN COALESCE(p_include_breakfast, 1) = 0 THEN s.breakfast_revenue ELSE 0 END + CASE WHEN COALESCE(d.average_room_rate_include_other_revenue, 0) = 1 THEN (IF(v_eb_in_rev = 1, s.extra_bed_revenue, 0) + IF(v_er_in_rev = 1, s.extra_rollaway_revenue, 0)) ELSE 0 END, /* cfg_snap_rev */';

        $coLiveTotOld = 'x.room_revenue - CASE WHEN COALESCE(p_include_breakfast, 1) = 0 THEN x.breakfast ELSE 0 END + CASE WHEN COALESCE(v_avg_include_other, 0) = 1 THEN x.extra_bed + x.extra_rollaway ELSE 0 END, /* live_avg_opt_a */';
        $coLiveTotNew = 'x.room_revenue - CASE WHEN COALESCE(p_include_breakfast, 1) = 0 THEN x.breakfast ELSE 0 END + CASE WHEN COALESCE(v_avg_include_other, 0) = 1 THEN (IF(v_eb_in_rev = 1, x.extra_bed, 0) + IF(v_er_in_rev = 1, x.extra_rollaway, 0)) ELSE 0 END, /* live_avg_opt_a cfg_live_rev */';

        $codLiveTotOld = 'SUM(x.room_revenue - CASE WHEN COALESCE(p_include_breakfast, 1) = 0 THEN x.breakfast ELSE 0 END + CASE WHEN COALESCE(v_avg_include_other, 0) = 1 THEN x.extra_bed + x.extra_rollaway ELSE 0 END), SUM(x.original),';
        $codLiveTotNew = 'SUM(x.room_revenue - CASE WHEN COALESCE(p_include_breakfast, 1) = 0 THEN x.breakfast ELSE 0 END + CASE WHEN COALESCE(v_avg_include_other, 0) = 1 THEN (IF(v_eb_in_rev = 1, x.extra_bed, 0) + IF(v_er_in_rev = 1, x.extra_rollaway, 0)) ELSE 0 END), SUM(x.original), /* cfg_cod_live_rev */';

        $codDeclOld = '    DECLARE v_avg_include_other TINYINT DEFAULT 1;';
        $codDeclNew = "    DECLARE v_avg_include_other /* cfg_cod_flags */ TINYINT DEFAULT 1;\n    DECLARE v_eb_in_rev TINYINT DEFAULT 1;\n    DECLARE v_er_in_rev TINYINT DEFAULT 1;\n    DECLARE v_rev_codes_top TEXT DEFAULT 'RM,EB,ER';";

        $codLoadOld = $avgOld;
        $codLoadNew = "SELECT /* cfg_cod_load */ COALESCE(MAX(CASE WHEN LOWER(TRIM(COALESCE(value, ''))) IN ('1', 'true', 'yes') THEN 1 ELSE 0 END), 0) INTO v_avg_include_other FROM hotel_configs WHERE LOWER(name) = 'averageroomrateincludedothersroomrevenue';\n    SELECT COALESCE(NULLIF(REPLACE(UPPER(TRIM(COALESCE(value, ''))), ' ', ''), ''), 'RM') INTO v_rev_codes_top FROM hotel_configs WHERE LOWER(name) = 'revenue' LIMIT 1;\n    SET v_eb_in_rev = IF(FIND_IN_SET('EB', v_rev_codes_top) > 0, 1, 0);\n    SET v_er_in_rev = IF(FIND_IN_SET('ER', v_rev_codes_top) > 0, 1, 0);";

        $ebBfChildOld = "COALESCE(MAX(CASE WHEN LOWER(name) = 'booking_bfchildsetserviceid' THEN UPPER(TRIM(COALESCE(value, ''))) END), ''),";
        $ebBfChildNew = "COALESCE(NULLIF(MAX(CASE WHEN LOWER(name) = 'booking_bfchildsetserviceid' THEN UPPER(TRIM(COALESCE(value, ''))) END), ''), (SELECT NULLIF(UPPER(TRIM(booking_bf_child_set_service_id)), '') FROM hotel_settings ORDER BY id LIMIT 1), ''), /* cfg_eb_bfchild */";

        $eb1AdultOld = 'WHEN COALESCE(brx.breakfast, 0) = 1 THEN COALESCE((SELECT breakfast_adult_rate FROM hotel_settings ORDER BY id LIMIT 1), 0) * COALESCE(s.adults, 0)';
        $eb1AdultNew = "WHEN COALESCE(brx.breakfast, 0) = 1 THEN COALESCE((SELECT MAX(CASE WHEN LOWER(name) = 'breakfastratelon' AND REPLACE(TRIM(COALESCE(value, '')), ',', '') REGEXP '^[0-9]+(\\\\.[0-9]+)?$' THEN CAST(REPLACE(TRIM(value), ',', '') AS DECIMAL(15,2)) END) FROM hotel_configs), (SELECT breakfast_adult_rate FROM hotel_settings ORDER BY id LIMIT 1), 0) * COALESCE(s.adults, 0) /* cfg_eb_bflon */";

        $stDeclOld = '    DECLARE v_cur DATE; /* du_rev_cfg */';
        $stDeclNew = "    DECLARE /* cfg_st_vars */ v_cur DATE; /* du_rev_cfg */\n    DECLARE v_op_date DATE DEFAULT NULL;\n    DECLARE v_bf_adult_rate DECIMAL(15,2) DEFAULT 0;\n    DECLARE v_bf_child_rate DECIMAL(15,2) DEFAULT 0;";

        $stCfgOld = "    SELECT COALESCE(MAX(CASE\n            WHEN LOWER(name) = 'includedayuseinroomrevenue' AND NULLIF(TRIM(COALESCE(value, '')), '') IS NOT NULL\n                THEN CASE WHEN LOWER(TRIM(value)) IN ('1', 'true', 'yes') THEN 1 ELSE 0 END\n            ELSE NULL\n        END), 1)\n      INTO v_include_day_use_in_rev\n    FROM hotel_configs;";
        $stCfgNew = "    SELECT COALESCE(MAX(CASE\n            WHEN LOWER(name) = 'includedayuseinroomrevenue' AND NULLIF(TRIM(COALESCE(value, '')), '') IS NOT NULL\n                THEN CASE WHEN LOWER(TRIM(value)) IN ('1', 'true', 'yes') THEN 1 ELSE 0 END\n            ELSE NULL\n        END), 1),\n        MAX(CASE\n            WHEN LOWER(name) = 'operationdate' AND TRIM(COALESCE(value, '')) REGEXP '^[0-9]{4}-[0-9]{2}-[0-9]{2}'\n                THEN STR_TO_DATE(LEFT(TRIM(value), 10), '%Y-%m-%d')\n            WHEN LOWER(name) = 'operationdate' AND TRIM(COALESCE(value, '')) REGEXP '^[0-9]{4}/[0-9]{2}/[0-9]{2}'\n                THEN STR_TO_DATE(LEFT(TRIM(value), 10), '%Y/%m/%d')\n            WHEN LOWER(name) = 'operationdate' AND TRIM(COALESCE(value, '')) REGEXP '^[0-9]{2}/[0-9]{2}/[0-9]{4}'\n                THEN STR_TO_DATE(LEFT(TRIM(value), 10), '%d/%m/%Y')\n            ELSE NULL\n        END),\n        COALESCE(MAX(CASE\n            WHEN LOWER(name) = 'breakfastratelon' AND REPLACE(TRIM(COALESCE(value, '')), ',', '') REGEXP '^[0-9]+(\\\\.[0-9]+)?$'\n                THEN CAST(REPLACE(TRIM(value), ',', '') AS DECIMAL(15,2))\n            ELSE NULL\n        END), (SELECT hs0.breakfast_adult_rate FROM hotel_settings hs0 ORDER BY hs0.id LIMIT 1), 0),\n        COALESCE(MAX(CASE\n            WHEN LOWER(name) = 'breakfastratechild' AND REPLACE(TRIM(COALESCE(value, '')), ',', '') REGEXP '^[0-9]+(\\\\.[0-9]+)?$'\n                THEN CAST(REPLACE(TRIM(value), ',', '') AS DECIMAL(15,2))\n            ELSE NULL\n        END), (SELECT hs0.breakfast_child_rate FROM hotel_settings hs0 ORDER BY hs0.id LIMIT 1), 0)\n      INTO v_include_day_use_in_rev, v_op_date, v_bf_adult_rate, v_bf_child_rate\n    FROM hotel_configs;\n    IF v_op_date IS NOT NULL AND v_from < v_op_date THEN\n        SET v_from = v_op_date;\n    END IF; /* cfg_st_load */";

        $stBf1Old = "                THEN MAX(COALESCE(br.adults, 0)) * MAX(COALESCE(hs.breakfast_adult_rate, 0))\n                    + MAX(COALESCE(br.children_qty, 0)) * MAX(COALESCE(hs.breakfast_child_rate, 0))";
        $stBf1New = "                THEN MAX(COALESCE(br.adults, 0)) * v_bf_adult_rate\n                    + MAX(COALESCE(br.children_qty, 0)) * v_bf_child_rate /* cfg_st_bf1 */";

        $stBf2Old = "            THEN COALESCE(br.adults, 0) * COALESCE(hs.breakfast_adult_rate, 0)\n                + COALESCE(br.children_qty, 0) * COALESCE(hs.breakfast_child_rate, 0)";
        $stBf2New = "            THEN COALESCE(br.adults, 0) * v_bf_adult_rate\n                + COALESCE(br.children_qty, 0) * v_bf_child_rate /* cfg_st_bf2 */";

        $rtsDeclOld = '    DECLARE day_use_rn BOOLEAN DEFAULT FALSE; /* du_rev_cfg */';
        $rtsDeclNew = "    DECLARE /* cfg_rts_op */ day_use_rn BOOLEAN DEFAULT FALSE; /* du_rev_cfg */\n    DECLARE op_date DATE DEFAULT NULL;\n    DECLARE eff_from DATE DEFAULT p_from_date;";

        $rtsIntoOld = '    INTO business_day, services, include_other, include_day_use, day_use_rn FROM hotel_configs;';
        $rtsIntoNew = "           ,MAX(CASE\n                WHEN LOWER(name)='operationdate' AND TRIM(COALESCE(value,'')) REGEXP '^[0-9]{4}-[0-9]{2}-[0-9]{2}' THEN STR_TO_DATE(LEFT(TRIM(value),10),'%Y-%m-%d')\n                WHEN LOWER(name)='operationdate' AND TRIM(COALESCE(value,'')) REGEXP '^[0-9]{4}/[0-9]{2}/[0-9]{2}' THEN STR_TO_DATE(LEFT(TRIM(value),10),'%Y/%m/%d')\n                WHEN LOWER(name)='operationdate' AND TRIM(COALESCE(value,'')) REGEXP '^[0-9]{2}/[0-9]{2}/[0-9]{4}' THEN STR_TO_DATE(LEFT(TRIM(value),10),'%d/%m/%Y')\n                ELSE NULL END)\n    INTO business_day, services, include_other, include_day_use, day_use_rn, op_date FROM hotel_configs;\n    IF op_date IS NOT NULL AND eff_from < op_date THEN SET eff_from = op_date; END IF; /* cfg_rts_clamp */";

        $rtsDatesOld = '    WITH RECURSIVE dates(dt) AS ('."\n".'        SELECT p_from_date UNION ALL SELECT DATE_ADD(dt,INTERVAL 1 DAY) FROM dates WHERE dt < p_to_date';
        $rtsDatesNew = '    WITH RECURSIVE dates(dt) AS ('."\n".'        SELECT eff_from WHERE eff_from <= p_to_date UNION ALL SELECT DATE_ADD(dt,INTERVAL 1 DAY) FROM dates WHERE dt < p_to_date /* cfg_rts_dates */';

        return [
            'rpt_company_occupancy' => [
                [$revDeclOld, $revDeclNew],
                [$revLoadOld, $revLoadNew],
                [$avgOld, $avgNew],
                [$coSnapTotOld, $coSnapTotNew],
                [$coLiveTotOld, $coLiveTotNew],
                [
                    'ROUND(RoomRevenue + ExtraBedRevenue + ExtraRollawayRevenue, 0) RoomRevenue,',
                    'ROUND(RoomRevenue + IF(v_eb_in_rev = 1, ExtraBedRevenue, 0) + IF(v_er_in_rev = 1, ExtraRollawayRevenue, 0), 0) RoomRevenue, /* cfg_co_rmrev */',
                ],
                [
                    'ROUND(RoomRevenue + ExtraBedRevenue + ExtraRollawayRevenue, 0) Revenue,',
                    'ROUND(RoomRevenue + IF(v_eb_in_rev = 1, ExtraBedRevenue, 0) + IF(v_er_in_rev = 1, ExtraRollawayRevenue, 0), 0) Revenue, /* cfg_co_rev */',
                ],
            ],
            'rpt_company_occupancy_detail' => [
                [$codDeclOld, $codDeclNew],
                [$codLoadOld, $codLoadNew],
                [
                    'SUM(s.total_by_date - CASE WHEN COALESCE(p_include_breakfast, 1) = 0 THEN s.breakfast_revenue ELSE 0 END + CASE WHEN COALESCE(d.average_room_rate_include_other_revenue, 0) = 1 THEN s.extra_bed_revenue + s.extra_rollaway_revenue ELSE 0 END), SUM(s.original_total),',
                    'SUM(s.total_by_date - CASE WHEN COALESCE(p_include_breakfast, 1) = 0 THEN s.breakfast_revenue ELSE 0 END + CASE WHEN COALESCE(d.average_room_rate_include_other_revenue, 0) = 1 THEN (IF(v_eb_in_rev = 1, s.extra_bed_revenue, 0) + IF(v_er_in_rev = 1, s.extra_rollaway_revenue, 0)) ELSE 0 END), SUM(s.original_total), /* cfg_cod_snap_rev */',
                ],
                [$codLiveTotOld, $codLiveTotNew],
                [
                    'ROUND(RoomRevenue + ExtraBedRevenue + ChildSurchargeRevenue, 0) RoomRevenue,',
                    'ROUND(RoomRevenue + IF(v_eb_in_rev = 1, ExtraBedRevenue, 0) + IF(v_er_in_rev = 1, ChildSurchargeRevenue, 0), 0) RoomRevenue, /* cfg_cod_rmrev */',
                ],
            ],
            'rpt_company_occupancy_items' => [
                [$revDeclOld, $revDeclNew],
                [$revLoadOld, $revLoadNew],
                [$avgOld, $avgNew],
                [$coSnapTotOld, $coSnapTotNew],
                [$coLiveTotOld, $coLiveTotNew],
            ],
            'rpt_expected_breakfast_1' => [
                [$ebBfChildOld, $ebBfChildNew],
                [$eb1AdultOld, $eb1AdultNew],
            ],
            'rpt_expected_breakfast_2' => [
                [$ebBfChildOld, $ebBfChildNew],
            ],
            'rpt_starlet_room_forecast' => [
                [$stDeclOld, $stDeclNew],
                [$stCfgOld, $stCfgNew],
                [$stBf1Old, $stBf1New],
                [$stBf2Old, $stBf2New],
            ],
            'rpt_room_type_statistics' => [
                [$rtsDeclOld, $rtsDeclNew],
                [$rtsIntoOld, $rtsIntoNew],
                [$rtsDatesOld, $rtsDatesNew],
                [
                    "    ), snap_dates AS (\n        SELECT DISTINCT snapshot_date\n        FROM night_audit_room_type_snapshots\n        WHERE snapshot_date BETWEEN p_from_date AND p_to_date",
                    "    ), snap_dates AS (\n        SELECT DISTINCT snapshot_date\n        FROM night_audit_room_type_snapshots\n        WHERE /* cfg_rts_sd */ snapshot_date BETWEEN eff_from AND p_to_date",
                ],
                [
                    "        FROM night_audit_room_type_snapshots s\n        WHERE s.snapshot_date BETWEEN p_from_date AND p_to_date",
                    "        FROM night_audit_room_type_snapshots s\n        WHERE /* cfg_rts_sr */ s.snapshot_date BETWEEN eff_from AND p_to_date",
                ],
            ],
        ];
    }
};
