<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * R630 / R631 / R632+R633 parity fixes:
 *  - R630 (rpt_company_occupancy + regenerated rpt_company_occupancy_items) & R631 (rpt_company_occupancy_detail):
 *      * Add OR COALESCE(b.is_day_use, 0) = 1 fallback ONLY for same-day stays
 *        (br.arrival_date = COALESCE(br.CheckoutDate, br.departure_date)) so mis-ticked
 *        stay-over rooms are never treated as day-use.
 *  - R631 (rpt_company_occupancy_detail subquery n):
 *      * Subtract uncharged late_checkins dates (no active RM bill with is_room_night = 1, Edit = 0, Status <> 3).
 *      * Add OR COALESCE(b2.is_day_use, 0) = 1 fallback for same-day day-use stays.
 *      * Exclude br.status = 4 from NoOfNight / NoOfRoom while keeping MaxCheckoutDate.
 *      * Add COLLATE utf8mb4_unicode_ci on rooms join.
 *  - R632+R633 (rpt_salesperson_revenue_summary / rpt_salesperson_revenue_detail):
 *      * Patch tmp_salesperson_tax (summary SP) with is_availability=1 (or status 4 / reg 25),
 *        is_internal=0, room_number NOT LIKE '0%', b_t.deleted_at IS NULL, b_t.status <> 3,
 *        RentalRoomId1-first precedence, and COLLATE utf8mb4_unicode_ci on rooms join.
 *      * Patch br_info (detail SP) with is_availability=1, is_internal=0, room_number NOT LIKE '0%',
 *        b_i.deleted_at IS NULL, b_i.status <> 3, and COLLATE utf8mb4_unicode_ci on rooms join.
 *      * Normalize FIND_IN_SET on p_sales_person in both SPs with TRIM + COLLATE utf8mb4_unicode_ci
 *        + comma-space normalization (preserving spaces inside names).
 *      * Apply hotel_configs.Revenue EB/ER gating in both SPs: when EB or ER is excluded from
 *        Revenue, move it from RoomRevenue into OtherRevenue so TotalRevenue stays conserved
 *        and zero revenue is lost. Keep HAVING using the full sum.
 */
return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection();
        if (! in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $this->applyPatches($db, $this->patches(), false);
        $this->regenerateCompanyOccupancyItems($db);
    }

    public function down(): void
    {
        $db = DB::connection();
        if (! in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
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
            $normalized = (string) preg_replace('/^CREATE\s+(?:DEFINER=\S+\s+)?PROCEDURE/', 'CREATE PROCEDURE', $original);
            $updated = $normalized;
            $orderedPairs = $rollback ? array_reverse($pairs) : $pairs;

            foreach ($orderedPairs as [$from, $to]) {
                $from = str_replace("\r\n", "\n", $from);
                $to = str_replace("\r\n", "\n", $to);
                $search = $rollback ? $to : $from;
                $replace = $rollback ? $from : $to;

                if (! $rollback && substr_count($updated, $to) === 1 && substr_count($updated, $from) === 0) {
                    continue;
                }
                if ($rollback && substr_count($updated, $from) === 1 && substr_count($updated, $to) === 0) {
                    continue;
                }
                if (substr_count($updated, $search) !== 1) {
                    throw new RuntimeException(
                        "Unexpected SQL in {$name} (rollback=" . ($rollback ? '1' : '0')
                        . ', found=' . substr_count($updated, $search)
                        . '). No report procedures have been changed.'
                    );
                }

                $updated = str_replace($search, $replace, $updated);
            }

            if ($updated !== $normalized) {
                $compiled[$name] = [$sqlMode, $original, $updated];
            }
        }

        if ($compiled === []) {
            return;
        }

        $applied = [];
        try {
            foreach ($compiled as $name => [$sqlMode, $original, $updated]) {
                if ($sqlMode !== '') {
                    $db->statement('SET SESSION sql_mode = ?', [$sqlMode]);
                }
                $applied[$name] = [$sqlMode, $original];
                $db->unprepared("DROP PROCEDURE IF EXISTS `{$name}`");
                $db->unprepared($updated);
            }
        } catch (Throwable $e) {
            foreach (array_reverse($applied, true) as $name => [$sqlMode, $original]) {
                try {
                    if ($sqlMode !== '') {
                        $db->statement('SET SESSION sql_mode = ?', [$sqlMode]);
                    }
                    $db->unprepared("DROP PROCEDURE IF EXISTS `{$name}`");
                    $db->unprepared($original);
                } catch (Throwable) {
                }
            }
            throw $e;
        } finally {
            $db->statement('SET SESSION sql_mode = ?', [$sessionMode]);
        }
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

        $itemsSql = substr($definition, 0, strpos($definition, $end)) . "\nEND";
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

    private function patches(): array
    {
        $dayUseBillsOld = '                       COALESCE(br.is_day_use, 0) AS is_day_use,';
        $dayUseBillsNew = '                       CASE WHEN br.arrival_date = COALESCE(br.CheckoutDate, br.departure_date) AND (COALESCE(br.is_day_use, 0) = 1 OR COALESCE(b.is_day_use, 0) = 1) THEN 1 ELSE 0 END AS is_day_use, /* day_use_fb_bills */';

        $dayUseRmPartOld = '                       CASE WHEN COALESCE(f.has_rm, 0) = 0 AND NOT (br.arrival_date = COALESCE(br.CheckoutDate, br.departure_date) AND COALESCE(br.is_day_use, 0) = 1 AND v_live_inc_day_use = 0) THEN 1 ELSE 0 END AS rm_part,';
        $dayUseRmPartNew = '                       CASE WHEN COALESCE(f.has_rm, 0) = 0 AND NOT (br.arrival_date = COALESCE(br.CheckoutDate, br.departure_date) AND (COALESCE(br.is_day_use, 0) = 1 OR COALESCE(b.is_day_use, 0) = 1) AND v_live_inc_day_use = 0) THEN 1 ELSE 0 END AS rm_part, /* day_use_fb_rm */';

        $dayUseRnPartOld = '                       CASE WHEN COALESCE(f.has_rm, 0) = 0 AND NOT (br.arrival_date = COALESCE(br.CheckoutDate, br.departure_date) AND COALESCE(br.is_day_use, 0) = 1 AND v_live_day_use_rn = 0) THEN 1 ELSE 0 END AS rn_part,';
        $dayUseRnPartNew = '                       CASE WHEN COALESCE(f.has_rm, 0) = 0 AND NOT (br.arrival_date = COALESCE(br.CheckoutDate, br.departure_date) AND (COALESCE(br.is_day_use, 0) = 1 OR COALESCE(b.is_day_use, 0) = 1) AND v_live_day_use_rn = 0) THEN 1 ELSE 0 END AS rn_part, /* day_use_fb_rn */';

        $dayUseCalOld = <<<'SQL'
                            OR (
                                br.arrival_date = COALESCE(br.CheckoutDate, br.departure_date)
                                AND COALESCE(br.is_day_use, 0) = 1
                                AND cal.activity_date = br.arrival_date
                            )
SQL;
        $dayUseCalNew = <<<'SQL'
                            OR (
                                br.arrival_date = COALESCE(br.CheckoutDate, br.departure_date)
                                AND (COALESCE(br.is_day_use, 0) = 1 OR COALESCE(b.is_day_use, 0) = 1)
                                AND cal.activity_date = br.arrival_date
                            ) /* day_use_fb_cal */
SQL;

        $codSubqueryNOld = <<<'SQL'
            SELECT br.booking_id,
                   MAX(GREATEST(0, DATEDIFF(LEAST(COALESCE(br.CheckoutDate, br.departure_date), DATE_ADD(v_to, INTERVAL 1 DAY)), GREATEST(br.arrival_date, v_from)))) NoOfNight,
                   COUNT(DISTINCT br.id) NoOfRoom,
                   MAX(COALESCE(br.CheckoutDate, br.departure_date)) MaxCheckoutDate
              FROM booking_rooms br
              INNER JOIN bookings b2 ON b2.id = br.booking_id AND b2.deleted_at IS NULL AND b2.status NOT IN (3, 4)
              LEFT JOIN registration_statuses rs ON rs.booking_status_id = b2.registration_status_id
              LEFT JOIN registration_statuses rs_legacy ON rs.id IS NULL AND rs_legacy.id = b2.registration_status_id
              LEFT JOIN rooms r ON r.room_number = br.room_number
             WHERE br.deleted_at IS NULL AND br.status NOT IN (3, 100)
               AND COALESCE(rs.is_availability, rs_legacy.is_availability, 1) = 1
               AND COALESCE(r.is_internal, 0) = 0 AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
               AND br.arrival_date <= v_to
               AND (COALESCE(br.CheckoutDate, br.departure_date) > v_from
                    OR (br.arrival_date = COALESCE(br.CheckoutDate, br.departure_date) AND COALESCE(br.is_day_use, 0) = 1 AND br.arrival_date >= v_from))
             GROUP BY br.booking_id
SQL;

        $codSubqueryNNew = <<<'SQL'
            SELECT br.booking_id,
                   MAX(CASE WHEN br.status = 4 THEN 0 ELSE GREATEST(0,
                       DATEDIFF(LEAST(COALESCE(br.CheckoutDate, br.departure_date), DATE_ADD(v_to, INTERVAL 1 DAY)), GREATEST(br.arrival_date, v_from))
                       - COALESCE((
                           SELECT COUNT(DISTINCT COALESCE(DATE(lc.late_checkin_date), DATE(lc.actual_arrival_date)))
                             FROM late_checkins lc
                            WHERE lc.booking_room_id = br.id
                              AND COALESCE(lc.status, 0) <> 3
                              AND COALESCE(DATE(lc.late_checkin_date), DATE(lc.actual_arrival_date)) >= GREATEST(br.arrival_date, v_from)
                              AND COALESCE(DATE(lc.late_checkin_date), DATE(lc.actual_arrival_date)) < LEAST(COALESCE(br.CheckoutDate, br.departure_date), DATE_ADD(v_to, INTERVAL 1 DAY))
                              AND NOT EXISTS (
                                  SELECT 1
                                    FROM service_bills sb_lc
                                    INNER JOIN room_night_bills rnb_lc ON rnb_lc.bill_id = sb_lc.Ma
                                   WHERE COALESCE(NULLIF(NULLIF(TRIM(COALESCE(sb_lc.RentalRoomId1, '')), ''), '0'), NULLIF(NULLIF(TRIM(COALESCE(sb_lc.RentalRoomId2, '')), ''), '0')) = br.id
                                     AND UPPER(TRIM(COALESCE(sb_lc.ServiceId, ''))) = 'RM'
                                     AND COALESCE(rnb_lc.is_room_night, 0) = 1
                                     AND COALESCE(sb_lc.Edit, 0) = 0
                                     AND COALESCE(sb_lc.Status, 1) <> 3
                                     AND DATE(rnb_lc.date) = COALESCE(DATE(lc.late_checkin_date), DATE(lc.actual_arrival_date))
                              )
                       ), 0)
                   ) END) NoOfNight, /* cod_n_parity */
                   COUNT(DISTINCT CASE WHEN br.status <> 4 THEN br.id END) NoOfRoom,
                   MAX(COALESCE(br.CheckoutDate, br.departure_date)) MaxCheckoutDate
              FROM booking_rooms br
              INNER JOIN bookings b2 ON b2.id = br.booking_id AND b2.deleted_at IS NULL AND b2.status NOT IN (3, 4)
              LEFT JOIN registration_statuses rs ON rs.booking_status_id = b2.registration_status_id
              LEFT JOIN registration_statuses rs_legacy ON rs.id IS NULL AND rs_legacy.id = b2.registration_status_id
              LEFT JOIN rooms r ON r.room_number COLLATE utf8mb4_unicode_ci = br.room_number COLLATE utf8mb4_unicode_ci
             WHERE br.deleted_at IS NULL AND br.status NOT IN (3, 100)
               AND COALESCE(rs.is_availability, rs_legacy.is_availability, 1) = 1
               AND COALESCE(r.is_internal, 0) = 0 AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
               AND br.arrival_date <= v_to
               AND (COALESCE(br.CheckoutDate, br.departure_date) > v_from
                    OR (br.arrival_date = COALESCE(br.CheckoutDate, br.departure_date) AND (COALESCE(br.is_day_use, 0) = 1 OR COALESCE(b2.is_day_use, 0) = 1) AND br.arrival_date >= v_from))
             GROUP BY br.booking_id
SQL;

        $spTaxOld = <<<'SQL'
        SELECT COALESCE(br_t.booking_id, NULLIF(sb_t.RegisterID2, 0), sb_t.RegisterId1) AS booking_id,
               COALESCE(sbd_t.TaxAmount, 0) AS tax_amount
          FROM service_bills sb_t
          INNER JOIN service_bill_details sbd_t ON sbd_t.BillServiceId = sb_t.Ma
          LEFT JOIN room_night_bills rnb_t ON rnb_t.bill_id = sb_t.Ma
          LEFT JOIN booking_rooms br_t ON br_t.id = COALESCE(
              NULLIF(NULLIF(TRIM(COALESCE(sb_t.RentalRoomId2, '')), ''), '0'),
              NULLIF(NULLIF(TRIM(COALESCE(sb_t.RentalRoomId1, '')), ''), '0')
          )
         WHERE COALESCE(sb_t.Edit, 0) = 0
           AND COALESCE(sb_t.Status, 1) <> 3
           AND DATE(COALESCE(rnb_t.date, sb_t.Date)) BETWEEN v_tax_from AND v_tax_to
SQL;

        $spTaxNew = <<<'SQL'
        SELECT COALESCE(br_t.booking_id, NULLIF(sb_t.RegisterID2, 0), sb_t.RegisterId1) AS booking_id,
               COALESCE(sbd_t.TaxAmount, 0) AS tax_amount
          FROM service_bills sb_t
          INNER JOIN service_bill_details sbd_t ON sbd_t.BillServiceId = sb_t.Ma
          LEFT JOIN room_night_bills rnb_t ON rnb_t.bill_id = sb_t.Ma
          LEFT JOIN booking_rooms br_t ON br_t.id = COALESCE(
              NULLIF(NULLIF(TRIM(COALESCE(sb_t.RentalRoomId1, '')), ''), '0'),
              NULLIF(NULLIF(TRIM(COALESCE(sb_t.RentalRoomId2, '')), ''), '0')
          )
          LEFT JOIN bookings b_t ON b_t.id = COALESCE(br_t.booking_id, NULLIF(sb_t.RegisterID2, 0), sb_t.RegisterId1)
          LEFT JOIN registration_statuses rs_t ON rs_t.booking_status_id = b_t.registration_status_id
          LEFT JOIN registration_statuses rs_t_leg ON rs_t.id IS NULL AND rs_t_leg.id = b_t.registration_status_id
          LEFT JOIN rooms r_t ON r_t.room_number COLLATE utf8mb4_unicode_ci = br_t.room_number COLLATE utf8mb4_unicode_ci
         WHERE COALESCE(sb_t.Edit, 0) = 0
           AND COALESCE(sb_t.Status, 1) <> 3
           AND b_t.id IS NOT NULL
           AND b_t.deleted_at IS NULL
           AND b_t.status <> 3
           AND (
               COALESCE(rs_t.is_availability, rs_t_leg.is_availability, 1) = 1
               OR COALESCE(b_t.status, 0) = 4
               OR COALESCE(br_t.status, 0) = 4
               OR COALESCE(b_t.registration_status_id, 0) = 25
           )
           AND COALESCE(r_t.is_internal, 0) = 0
           AND (br_t.room_number IS NULL OR br_t.room_number NOT LIKE '0%')
           AND DATE(COALESCE(rnb_t.date, sb_t.Date)) BETWEEN v_tax_from AND v_tax_to /* sp_tax_parity */
SQL;

        $spBrInfoOld = <<<'SQL'
        SELECT br.booking_id,
               MAX(COALESCE(br.CheckoutDate, br.departure_date)) AS max_checkout_date,
               SUM(COALESCE(br.adults, 0)) AS adults,
               SUM(COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0)) AS children
          FROM booking_rooms br
         WHERE br.deleted_at IS NULL AND br.status NOT IN (3, 100)
         GROUP BY br.booking_id
SQL;

        $spBrInfoNew = <<<'SQL'
        SELECT br.booking_id,
               MAX(COALESCE(br.CheckoutDate, br.departure_date)) AS max_checkout_date,
               SUM(COALESCE(br.adults, 0)) AS adults,
               SUM(COALESCE(br.children_qty, 0) + COALESCE(br.babies, 0)) AS children
          FROM booking_rooms br
          INNER JOIN bookings b_i ON b_i.id = br.booking_id
          LEFT JOIN registration_statuses rs_i ON rs_i.booking_status_id = b_i.registration_status_id
          LEFT JOIN registration_statuses rs_i_leg ON rs_i.id IS NULL AND rs_i_leg.id = b_i.registration_status_id
          LEFT JOIN rooms r_i ON r_i.room_number COLLATE utf8mb4_unicode_ci = br.room_number COLLATE utf8mb4_unicode_ci
         WHERE br.deleted_at IS NULL AND br.status NOT IN (3, 100)
           AND b_i.deleted_at IS NULL AND b_i.status <> 3
           AND COALESCE(rs_i.is_availability, rs_i_leg.is_availability, 1) = 1
           AND COALESCE(r_i.is_internal, 0) = 0
           AND (br.room_number IS NULL OR br.room_number NOT LIKE '0%')
         GROUP BY br.booking_id /* sp_br_info_parity */
SQL;

        $spFindInSetOld = "       AND (COALESCE(p_sales_person, '') = '' OR FIND_IN_SET(COALESCE(b.sales_person, ''), REPLACE(p_sales_person, ' ', '')) > 0)";
        $spFindInSetNew = "       AND (TRIM(COALESCE(p_sales_person, '')) = '' OR FIND_IN_SET(TRIM(COALESCE(b.sales_person, '')) COLLATE utf8mb4_unicode_ci, REPLACE(REPLACE(TRIM(p_sales_person), ', ', ','), ' ,', ',') COLLATE utf8mb4_unicode_ci) > 0) /* sp_find_in_set_parity */";

        $spRevDeclOld = "    DECLARE v_stay_to DATE DEFAULT NULL;";
        $spRevDeclNew = "    DECLARE v_stay_to /* sp_rev_cfg_decl */ DATE DEFAULT NULL;\n    DECLARE v_rev_codes_top TEXT DEFAULT 'RM,EB,ER';\n    DECLARE v_eb_in_rev TINYINT DEFAULT 1;\n    DECLARE v_er_in_rev TINYINT DEFAULT 1;";

        $spRevLoadOld = "    SELECT COALESCE(prefix_booking_id, '') INTO v_prefix FROM hotel_settings ORDER BY id LIMIT 1;";
        $spRevLoadNew = "    SELECT /* sp_rev_cfg_load */ COALESCE(prefix_booking_id, '') INTO v_prefix FROM hotel_settings ORDER BY id LIMIT 1;\n    SELECT COALESCE(NULLIF(REPLACE(UPPER(TRIM(COALESCE(value, ''))), ' ', ''), ''), 'RM') INTO v_rev_codes_top FROM hotel_configs WHERE LOWER(name) = 'revenue' LIMIT 1;\n    SET v_eb_in_rev = IF(FIND_IN_SET('EB', v_rev_codes_top) > 0, 1, 0);\n    SET v_er_in_rev = IF(FIND_IN_SET('ER', v_rev_codes_top) > 0, 1, 0);";

        $spRevSumOld = <<<'SQL'
           SUM(i.RoomRevenue + i.ExtraBedRevenue + i.ExtraRollawayRevenue) AS RoomRevenue,
           SUM(i.FbRevenue) AS FbRevenue,
           SUM(i.OtherRevenue) AS OtherRevenue,
SQL;
        $spRevSumNew = <<<'SQL'
           SUM(i.RoomRevenue + IF(v_eb_in_rev = 1, i.ExtraBedRevenue, 0) + IF(v_er_in_rev = 1, i.ExtraRollawayRevenue, 0)) AS RoomRevenue,
           SUM(i.FbRevenue) AS FbRevenue,
           SUM(i.OtherRevenue + IF(v_eb_in_rev = 0, i.ExtraBedRevenue, 0) + IF(v_er_in_rev = 0, i.ExtraRollawayRevenue, 0)) AS OtherRevenue, /* sp_rev_eb_er_gate */
SQL;

        $coUnpostedStatusOld = '                 WHERE b.deleted_at IS NULL AND br.deleted_at IS NULL AND b.status NOT IN (3, 4) AND br.status NOT IN (3, 100)';
        $coUnpostedStatusNew = '                 WHERE b.deleted_at IS NULL AND br.deleted_at IS NULL AND b.status NOT IN (3, 4) AND br.status IN (0, 1) /* co_live_unposted_inhouse_only */';

        return [
            'rpt_company_occupancy' => [
                [$dayUseBillsOld, $dayUseBillsNew],
                [$dayUseRmPartOld, $dayUseRmPartNew],
                [$dayUseRnPartOld, $dayUseRnPartNew],
                [$dayUseCalOld, $dayUseCalNew],
                [$coUnpostedStatusOld, $coUnpostedStatusNew],
            ],
            'rpt_company_occupancy_detail' => [
                [$dayUseBillsOld, $dayUseBillsNew],
                [$dayUseRmPartOld, $dayUseRmPartNew],
                [$dayUseRnPartOld, $dayUseRnPartNew],
                [$dayUseCalOld, $dayUseCalNew],
                [$coUnpostedStatusOld, $coUnpostedStatusNew],
                [$codSubqueryNOld, $codSubqueryNNew],
            ],
            'rpt_salesperson_revenue_summary' => [
                [$spRevDeclOld, $spRevDeclNew],
                [$spRevLoadOld, $spRevLoadNew],
                [$spTaxOld, $spTaxNew],
                [$spRevSumOld, $spRevSumNew],
                [$spFindInSetOld, $spFindInSetNew],
            ],
            'rpt_salesperson_revenue_detail' => [
                [$spRevDeclOld, $spRevDeclNew],
                [$spRevLoadOld, $spRevLoadNew],
                [$spBrInfoOld, $spBrInfoNew],
                [$spRevSumOld, $spRevSumNew],
                [$spFindInSetOld, $spFindInSetNew],
            ],
        ];
    }
};
