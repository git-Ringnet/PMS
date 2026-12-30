<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Sync IncludeDayUseInRoomRevenue and case-insensitive AverageRoomRateIncludedOthersRoomRevenue
 * across occupancy/ADR reports (long-term alignment with rpt_room_forecast):
 *  - rpt_starlet_room_forecast: include Day Use RM in RMRev (and exclude from RoomRev/RMRev when
 *    IncludeDayUseInRoomRevenue = 0), case-insensitive AverageRoomRateIncludedOthersRoomRevenue lookup.
 *  - rpt_company_occupancy & rpt_company_occupancy_detail: honor IncludeDayUseInRoomRevenue for both
 *    posted and unposted Day Use RM REVENUE ONLY (never altering RoomNight/GuestQty/FOC/HU counts).
 *  - rpt_company_occupancy_items: regenerate from updated rpt_company_occupancy so
 *    rpt_salesperson_revenue_summary / rpt_salesperson_revenue_detail inherit all company-occupancy
 *    parity fixes (adults-only guests, live bills, No-Show charge, AverageRoomRateIncludedOthersRoomRevenue,
 *    RackADR col-8 alignment, Day Use revenue & IncludeDayUseInRoomRevenue).
 *  - rpt_room_type_statistics: honor IncludeDayUseInRoomRevenue for posted/planned/fallback_rate
 *    REVENUE ONLY (never altering room-night counts), include unposted Day Use fallback rates when
 *    IncludeDayUseInRoomRevenue = 1 (keeping nights = 0 when IsRoomNightRoomDayUse = 0),
 *    and use case-insensitive AverageRoomRateIncludedOthersRoomRevenue lookup.
 *
 * NOTE: rpt_daily_summary (sp_279) intentionally keeps legacy DayUse = 0 exclusion.
 *       rpt_room_forecast is NOT touched (already fixed in 2026_12_29_171000).
 */
return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql') {
            return;
        }

        $this->applyPatches($db, $this->patches(), false);
        $this->regenerateCompanyOccupancyItems($db);
    }

    public function down(): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql') {
            return;
        }

        $this->applyPatches($db, $this->patches(), true);
        $this->regenerateCompanyOccupancyItems($db);
    }

    private function applyPatches($db, array $procedures, bool $rollback): void
    {
        $sessionMode = (string) ($db->selectOne('SELECT @@SESSION.sql_mode AS sql_mode', [], false)->sql_mode ?? '');
        $compiled = [];

        foreach ($procedures as $name => $pairs) {
            $row = $db->selectOne("SHOW CREATE PROCEDURE `{$name}`", [], false);
            if (! $row) {
                throw new RuntimeException("Missing procedure {$name}.");
            }
            $sqlMode = (string) ($row->sql_mode ?? '');
            $original = str_replace("\r\n", "\n", (string) ($row->{'Create Procedure'} ?? ''));
            $updated = (string) preg_replace('/^CREATE\s+(?:DEFINER=\S+\s+)?PROCEDURE/', 'CREATE PROCEDURE', $original);
            $orderedPairs = $rollback ? array_reverse($pairs) : $pairs;

            foreach ($orderedPairs as [$from, $to]) {
                $from = str_replace("\r\n", "\n", $from);
                $to = str_replace("\r\n", "\n", $to);
                $search = $rollback ? $to : $from;
                $replace = $rollback ? $from : $to;

                if (! $rollback && substr_count($updated, $to) === 1) {
                    continue;
                }
                if ($rollback && ! str_contains($updated, $to) && substr_count($updated, $from) === 1) {
                    continue;
                }
                if (substr_count($updated, $search) !== 1) {
                    throw new RuntimeException("Unexpected SQL in {$name}. No report procedures have been changed.");
                }
                $updated = str_replace($search, $replace, $updated);
            }

            if ($updated !== (string) preg_replace('/^CREATE\s+(?:DEFINER=\S+\s+)?PROCEDURE/', 'CREATE PROCEDURE', $original)) {
                $compiled[$name] = [$sqlMode, $updated];
            }
        }

        try {
            foreach ($compiled as $name => [$sqlMode, $sql]) {
                if ($sqlMode !== '') {
                    $db->statement('SET SESSION sql_mode = ?', [$sqlMode]);
                }
                $db->unprepared("DROP PROCEDURE IF EXISTS `{$name}`");
                $db->unprepared($sql);
            }
        } finally {
            $db->statement('SET SESSION sql_mode = ?', [$sessionMode]);
        }
    }

    private function patches(): array
    {
        // Note: ReportProcedurePatch checks `!str_contains($updated, $to)` on both up and down,
        // so we use `str_replace`-safe non-substring replacements via explicit anchor markers.
        $starletOldVars = "    DECLARE v_is_room_night_day_use TINYINT DEFAULT 0;\n    DECLARE v_cur DATE;";
        $starletNewVars = "    DECLARE v_is_room_night_day_use TINYINT DEFAULT 0;\n    DECLARE v_include_day_use_in_rev TINYINT DEFAULT 1;\n    DECLARE v_cur DATE; /* du_rev_cfg */";

        $starletOldAvgCfg = "        COALESCE(NULLIF(LEFT(MAX(CASE WHEN name = 'AverageRoomRateIncludedOthersRoomRevenue' THEN TRIM(value) END), 1), ''), '0'),";
        $starletNewAvgCfg = "        COALESCE(MAX(CASE WHEN LOWER(name) = 'averageroomrateincludedothersroomrevenue' AND LOWER(TRIM(COALESCE(value, ''))) IN ('1', 'true', 'yes') THEN '1' ELSE NULL END), '0'),";

        $starletOldDuCfg = <<<'SQL'
    WHERE LOWER(name) = 'isroomnightroomdayuse'
    LIMIT 1;
SQL;
        $starletNewDuCfg = <<<'SQL'
    WHERE LOWER(name) = 'isroomnightroomdayuse'
    LIMIT 1; /* read_inc_du */

    SELECT COALESCE(MAX(CASE
            WHEN LOWER(name) = 'includedayuseinroomrevenue' AND NULLIF(TRIM(COALESCE(value, '')), '') IS NOT NULL
                THEN CASE WHEN LOWER(TRIM(value)) IN ('1', 'true', 'yes') THEN 1 ELSE 0 END
            ELSE NULL
        END), 1)
      INTO v_include_day_use_in_rev
    FROM hotel_configs;
SQL;

        $starletOldPostedRm = "        SUM(CASE WHEN COALESCE(br.is_day_use, 0) = 0 THEN COALESCE(sb.Amount, 0) ELSE 0 END) AS rm_only_amt,";
        $starletNewPostedRm = "        SUM(CASE WHEN COALESCE(br.is_day_use, 0) = 0 OR v_include_day_use_in_rev = 1 THEN COALESCE(sb.Amount, 0) ELSE 0 END) AS rm_only_amt,";

        $starletOldPostedRev = "      AND FIND_IN_SET(UPPER(TRIM(sb.ServiceId)), REPLACE(UPPER(v_rev_services), ' ', '')) > 0\n      AND COALESCE(b.status, 0) <> 3";
        $starletNewPostedRev = "      AND FIND_IN_SET(UPPER(TRIM(sb.ServiceId)), REPLACE(UPPER(v_rev_services), ' ', '')) > 0\n      AND COALESCE(b.status, 0) <> 3 /* du_rev_filter */\n      AND NOT (v_include_day_use_in_rev = 0 AND UPPER(TRIM(sb.ServiceId)) = 'RM' AND COALESCE(br.is_day_use, 0) = 1)";

        $starletOldFutureRm = "        COALESCE(brs_d.day_amt, br.rate, 0) AS rm_amt,\n        CASE WHEN COALESCE(br.is_day_use, 0) = 0 THEN COALESCE(brs_d.day_amt, br.rate, 0) ELSE 0 END AS rm_only_amt,";
        $starletNewFutureRm = "        CASE WHEN COALESCE(br.is_day_use, 0) = 0 OR v_include_day_use_in_rev = 1 THEN COALESCE(brs_d.day_amt, br.rate, 0) ELSE 0 END AS rm_amt,\n        CASE WHEN COALESCE(br.is_day_use, 0) = 0 OR v_include_day_use_in_rev = 1 THEN COALESCE(brs_d.day_amt, br.rate, 0) ELSE 0 END AS rm_only_amt,";

        $starletOldBfAgg = "            SUM(CASE WHEN is_day_use = 0 THEN bf_amt ELSE 0 END) AS rm_only_bf_total";
        $starletNewBfAgg = "            SUM(CASE WHEN is_day_use = 0 OR v_include_day_use_in_rev = 1 THEN bf_amt ELSE 0 END) AS rm_only_bf_total";

        $coOldVars = "        DECLARE v_live_day_use_rn TINYINT DEFAULT 0;\n        DECLARE v_live_cnt INT DEFAULT 0;";
        $coNewVars = "        DECLARE v_live_day_use_rn TINYINT DEFAULT 0;\n        DECLARE v_live_inc_day_use TINYINT DEFAULT 1;\n        DECLARE v_live_cnt INT DEFAULT 0; /* du_rev_cfg */";

        $coOldCfg = "        SELECT CASE WHEN LOWER(TRIM(COALESCE(value, ''))) IN ('1', 'true', 'yes') THEN 1 ELSE 0 END INTO v_live_day_use_rn FROM hotel_configs WHERE LOWER(name) = 'isroomnightroomdayuse' LIMIT 1;";
        $coNewCfg = <<<'SQL'
        SELECT CASE WHEN LOWER(TRIM(COALESCE(value, ''))) IN ('1', 'true', 'yes') THEN 1 ELSE 0 END INTO v_live_day_use_rn FROM hotel_configs WHERE LOWER(name) = 'isroomnightroomdayuse' LIMIT 1; /* read_inc_du */
        SELECT COALESCE(MAX(CASE
                WHEN LOWER(name) = 'includedayuseinroomrevenue' AND NULLIF(TRIM(COALESCE(value, '')), '') IS NOT NULL
                    THEN CASE WHEN LOWER(TRIM(value)) IN ('1', 'true', 'yes') THEN 1 ELSE 0 END
                ELSE NULL
            END), 1) INTO v_live_inc_day_use FROM hotel_configs;
SQL;

        $coOldBillsSelect = "                       COALESCE(sb.Amount, 0) AS amount,";
        $coNewBillsSelect = "                       COALESCE(sb.Amount, 0) AS amount,\n                       COALESCE(br.is_day_use, 0) AS is_day_use,";

        $coOldLiveRev = <<<'SQL'
                   CASE WHEN y.department <> 'FB' AND y.is_room = 1 THEN y.amount ELSE 0 END,
                   CASE WHEN y.department <> 'FB' AND y.is_room = 1 THEN y.breakfast ELSE 0 END,
                   CASE WHEN y.department <> 'FB' AND y.is_room = 0 AND y.service_code = 'EB' THEN y.amount ELSE 0 END,
                   CASE WHEN y.department <> 'FB' AND y.is_room = 0 AND y.is_er = 1 THEN y.amount ELSE 0 END,
                   CASE WHEN y.department = 'FB' THEN y.amount ELSE 0 END,
                   CASE WHEN y.department <> 'FB' AND y.is_room = 0 AND y.service_code <> 'EB' AND y.is_er = 0 THEN y.amount ELSE 0 END,
                   CASE WHEN y.department <> 'FB' AND (y.is_room = 1 OR y.is_er = 1 OR y.service_code = 'EB')
                             AND NOT (y.is_night = 1 AND y.rnb_rate_code LIKE 'HU%')
                             AND NOT (y.is_night = 1 AND (y.rnb_rate_code LIKE 'FOC%' OR (v_live_foc_cp = 1 AND y.rnb_rate_code = 'CP') OR COALESCE(y.rnb_rate, y.amount) = 0))
                        THEN y.amount - CASE WHEN COALESCE(p_include_breakfast, 1) = 0 AND y.is_room = 1 THEN y.breakfast ELSE 0 END
                        ELSE 0 END
SQL;
        $coNewLiveRev = <<<'SQL'
                   CASE WHEN y.department <> 'FB' AND y.is_room = 1 AND NOT (v_live_inc_day_use = 0 AND y.service_code = 'RM' AND y.is_day_use = 1) THEN y.amount ELSE 0 END,
                   CASE WHEN y.department <> 'FB' AND y.is_room = 1 AND NOT (v_live_inc_day_use = 0 AND y.service_code = 'RM' AND y.is_day_use = 1) THEN y.breakfast ELSE 0 END,
                   CASE WHEN y.department <> 'FB' AND y.is_room = 0 AND y.service_code = 'EB' THEN y.amount ELSE 0 END,
                   CASE WHEN y.department <> 'FB' AND y.is_room = 0 AND y.is_er = 1 THEN y.amount ELSE 0 END,
                   CASE WHEN y.department = 'FB' THEN y.amount ELSE 0 END,
                   CASE WHEN y.department <> 'FB' AND y.is_room = 0 AND y.service_code <> 'EB' AND y.is_er = 0 THEN y.amount ELSE 0 END,
                   CASE WHEN y.department <> 'FB' AND (y.is_room = 1 OR y.is_er = 1 OR y.service_code = 'EB')
                             AND NOT (v_live_inc_day_use = 0 AND y.service_code = 'RM' AND y.is_day_use = 1)
                             AND NOT (y.is_night = 1 AND y.rnb_rate_code LIKE 'HU%')
                             AND NOT (y.is_night = 1 AND (y.rnb_rate_code LIKE 'FOC%' OR (v_live_foc_cp = 1 AND y.rnb_rate_code = 'CP') OR COALESCE(y.rnb_rate, y.amount) = 0))
                        THEN y.amount - CASE WHEN COALESCE(p_include_breakfast, 1) = 0 AND y.is_room = 1 THEN y.breakfast ELSE 0 END
                        ELSE 0 END
SQL;

        $coOldRmPart = "                       CASE WHEN COALESCE(f.has_rm, 0) = 0 THEN 1 ELSE 0 END AS rm_part,";
        $coNewRmPart = "                       CASE WHEN COALESCE(f.has_rm, 0) = 0 AND NOT (br.arrival_date = COALESCE(br.CheckoutDate, br.departure_date) AND COALESCE(br.is_day_use, 0) = 1 AND v_live_inc_day_use = 0) THEN 1 ELSE 0 END AS rm_part,";

        $rtOldVars = '    DECLARE include_other BOOLEAN;';
        $rtNewVars = "    DECLARE include_other BOOLEAN;\n    DECLARE include_day_use BOOLEAN DEFAULT TRUE;\n    DECLARE day_use_rn BOOLEAN DEFAULT FALSE; /* du_rev_cfg */";

        $rtOldCfg = <<<'SQL'
    SELECT COALESCE(MAX(CASE WHEN name IN ('SystemDate','system_date') THEN LEFT(value,10) END),
                    (SELECT system_date FROM system_date_rolls ORDER BY id DESC LIMIT 1), CURRENT_DATE()),
           REPLACE(COALESCE(NULLIF(MAX(IF(name='Revenue',value,NULL)),''),'RM'),' ',''),
           COALESCE(MAX(IF(name='AverageRoomRateIncludedOthersRoomRevenue',value,NULL)),0) = '1'
    INTO business_day, services, include_other FROM hotel_configs;
SQL;
        $rtNewCfg = <<<'SQL'
    SELECT COALESCE(MAX(CASE WHEN LOWER(name) IN ('systemdate','system_date') THEN LEFT(value,10) END),
                    (SELECT system_date FROM system_date_rolls ORDER BY id DESC LIMIT 1), CURRENT_DATE()),
           REPLACE(COALESCE(NULLIF(MAX(IF(LOWER(name)='revenue',value,NULL)),''),'RM'),' ',''),
           COALESCE(MAX(CASE WHEN LOWER(name)='averageroomrateincludedothersroomrevenue' AND LOWER(TRIM(COALESCE(value,''))) IN ('1','true','yes') THEN 1 ELSE NULL END), 0) = 1,
           COALESCE(MAX(CASE WHEN LOWER(name)='includedayuseinroomrevenue' AND NULLIF(TRIM(COALESCE(value,'')),'') IS NOT NULL
                             THEN CASE WHEN LOWER(TRIM(value)) IN ('1','true','yes') THEN 1 ELSE 0 END
                             ELSE NULL END), 1) = 1,
           COALESCE(MAX(CASE WHEN LOWER(name)='isroomnightroomdayuse' AND LOWER(TRIM(COALESCE(value,''))) IN ('1','true','yes') THEN 1 ELSE NULL END), 0) = 1
    INTO business_day, services, include_other, include_day_use, day_use_rn FROM hotel_configs;
SQL;

        $rtOldPostedAmt = '               COALESCE(NULLIF(sb.TotalAmount0,0),sb.Amount,0) amount,';
        $rtNewPostedAmt = "               IF(NOT include_day_use AND UPPER(TRIM(sb.ServiceId))='RM' AND COALESCE(br.is_day_use,0)=1, 0, COALESCE(NULLIF(sb.TotalAmount0,0),sb.Amount,0)) amount,";

        $rtOldPlannedAmt = '               SUM(s.total_amount) amount,';
        $rtNewPlannedAmt = "               SUM(IF(NOT include_day_use AND UPPER(TRIM(s.service_code))='RM' AND COALESCE(br.is_day_use,0)=1, 0, s.total_amount)) amount,";

        $rtOldFallback = <<<'SQL'
    ), fallback_rate AS (
        SELECT d.dt,br.id stay_id,br.room_class_id class_id,'RM' svc,br.rate amount,1 nights,br.rate_code
        FROM dates d JOIN booking_rooms br ON br.arrival_date<=d.dt AND br.departure_date>d.dt
SQL;
        $rtNewFallback = <<<'SQL'
    ), fallback_rate AS (
        SELECT d.dt,br.id stay_id,br.room_class_id class_id,'RM' svc,
               IF(NOT include_day_use AND COALESCE(br.is_day_use,0)=1,0,br.rate) amount,
               IF(COALESCE(br.is_day_use,0)=1 AND br.arrival_date=COALESCE(br.CheckoutDate,br.departure_date) AND NOT day_use_rn,0,1) nights,br.rate_code
        FROM dates d JOIN booking_rooms br ON br.arrival_date<=d.dt AND (
            COALESCE(br.CheckoutDate,br.departure_date)>d.dt
            OR (COALESCE(br.is_day_use,0)=1 AND br.arrival_date=COALESCE(br.CheckoutDate,br.departure_date) AND br.arrival_date=d.dt)
        )
SQL;

        return [
            'rpt_starlet_room_forecast' => [
                [$starletOldVars, $starletNewVars],
                [$starletOldAvgCfg, $starletNewAvgCfg],
                [$starletOldDuCfg, $starletNewDuCfg],
                [$starletOldPostedRm, $starletNewPostedRm],
                [$starletOldPostedRev, $starletNewPostedRev],
                [$starletOldFutureRm, $starletNewFutureRm],
                [$starletOldBfAgg, $starletNewBfAgg],
            ],
            'rpt_company_occupancy' => [
                [$coOldVars, $coNewVars],
                [$coOldCfg, $coNewCfg],
                [$coOldBillsSelect, $coNewBillsSelect],
                [$coOldLiveRev, $coNewLiveRev],
                [$coOldRmPart, $coNewRmPart],
            ],
            'rpt_company_occupancy_detail' => [
                [$coOldVars, $coNewVars],
                [$coOldCfg, $coNewCfg],
                [$coOldBillsSelect, $coNewBillsSelect],
                [$coOldLiveRev, $coNewLiveRev],
                [$coOldRmPart, $coNewRmPart],
            ],
            'rpt_room_type_statistics' => [
                [$rtOldVars, $rtNewVars],
                [$rtOldCfg, $rtNewCfg],
                [$rtOldPostedAmt, $rtNewPostedAmt],
                [$rtOldPlannedAmt, $rtNewPlannedAmt],
                [$rtOldFallback, $rtNewFallback],
            ],
        ];
    }

    private function regenerateCompanyOccupancyItems($db): void
    {
        $source = $db->selectOne('SHOW CREATE PROCEDURE `rpt_company_occupancy`', [], false);
        if (! $source) {
            throw new RuntimeException('Missing rpt_company_occupancy procedure.');
        }

        $sqlMode = (string) ($source->sql_mode ?? '');
        $definition = str_replace("\r\n", "\n", (string) ($source->{'Create Procedure'} ?? ''));
        $definition = (string) preg_replace('/^CREATE\s+(?:DEFINER=\S+\s+)?PROCEDURE/', 'CREATE PROCEDURE', $definition);
        $definition = str_replace('PROCEDURE `rpt_company_occupancy`(', 'PROCEDURE `rpt_company_occupancy_items`(', $definition);
        $end = "\n    DROP TEMPORARY TABLE IF EXISTS tmp_company_occ_days;\n    CREATE TEMPORARY TABLE tmp_company_occ_days AS";

        if (substr_count($definition, 'PROCEDURE `rpt_company_occupancy_items`(') !== 1
            || substr_count($definition, $end) !== 1
            || ! str_contains($definition, 'INSERT INTO tmp_company_occ_items')) {
            throw new RuntimeException('Unexpected SQL structure in rpt_company_occupancy while regenerating rpt_company_occupancy_items.');
        }

        $itemsSql = substr($definition, 0, strpos($definition, $end))."\nEND";
        $sessionMode = (string) ($db->selectOne('SELECT @@SESSION.sql_mode AS sql_mode', [], false)->sql_mode ?? '');

        try {
            if ($sqlMode !== '') {
                $db->statement('SET SESSION sql_mode = ?', [$sqlMode]);
            }
            $db->unprepared('DROP PROCEDURE IF EXISTS `rpt_company_occupancy_items`');
            $db->unprepared($itemsSql);
        } finally {
            $db->statement('SET SESSION sql_mode = ?', [$sessionMode]);
        }
    }
};
