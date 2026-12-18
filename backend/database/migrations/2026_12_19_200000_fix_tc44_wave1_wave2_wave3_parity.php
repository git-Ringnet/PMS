<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * TC_BC_LT_01..12 (44 reports) - Wave 1, 2, 3 parity & metadata fixes:
 * - Task 516 (EXPECTED_ROOM_REVENUE_NIGHT_AUDIT): filter deleted/cancelled/no-show bookings,
 *   match day-use room_night_bills (is_room_night=0), keep gross sb.Amount on BF-split RM bills
 *   without rnb (650k -> 470k fix) while preserving additive split RM without BF.
 * - Task 609 (DEPOSITS_SALE): restrict rpt_deposits_sale to deposits only (pack2='DPR'),
 *   set default p_department='MR' (editable) and p_show_company ui_only=false.
 * - Task 590 (RECEPTION_CASHIER_SHIFT): set p_show_company ui_only=false so ReportsPage sends it.
 * - Task 611 (CANCELLED_INVOICES_PAYMENTS): format Room1 as 'CODE - R:ROOM', filter by cancel
 *   operation date, group by original service date, canonicalize PAYMENT reversal pairs
 *   (fixes 8 double-counted bidirectional legacy pairs & dual-date matching), hide redundant p_show_dep_date.
 * - R324 (INHOUSE_GUESTS) & R327 (VIP_GUESTS): prefer CheckoutDate/actual days over departure_date;
 *   fix unsafe registration_statuses OR join in rpt_inhouse_guests.
 * - Metadata: fill missing sample_parameters (incl. SALESPERSON_* read-only metadata, no SP edits),
 *   align SERVICE_REVENUE_DETAIL p_services default [] and sample p_view_free=true, bump max_rows
 *   for NATIONALITY_STATISTICS / DK14 / DK13 / BOOKING_LOG_BY_TIME.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->patchProcedures(false);
        $this->patchMetadata(false);
    }

    public function down(): void
    {
        $this->patchMetadata(true);
        $this->patchProcedures(true);
    }

    private function patchProcedures(bool $rollback): void
    {
        $db = DB::connection($this->getConnection());
        if (! in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $changes = [];
        foreach ($this->procedurePatches() as $name => $pairs) {
            $exists = $db->selectOne(
                'SELECT 1 FROM information_schema.routines WHERE routine_schema = DATABASE() AND routine_type = ? AND routine_name = ?',
                ['PROCEDURE', $name]
            );
            if (! $exists) {
                continue;
            }

            $definition = $db->selectOne('SHOW CREATE PROCEDURE `' . $name . '`');
            $original = (string) ($definition->{'Create Procedure'} ?? '');
            $updated = str_replace("\r\n", "\n", $original);

            foreach ($pairs as [$before, $after, $expected]) {
                [$from, $to] = $rollback ? [$after, $before] : [$before, $after];
                if (substr_count($updated, $to) === $expected && ! str_contains($updated, $from)) {
                    continue;
                }
                if (substr_count($updated, $from) !== $expected || ($from !== $to && str_contains($updated, $to) && ! str_contains($to, $from) && ! str_contains($from, $to))) {
                    throw new RuntimeException("Unexpected SQL anchor in {$name} (rollback=" . ($rollback ? '1' : '0') . ').');
                }
                $updated = str_replace($from, $to, $updated);
            }

            if ($updated !== str_replace("\r\n", "\n", $original)) {
                $changes[$name] = [$definition->sql_mode ?? null, $original, $updated];
            }
        }

        if ($changes === []) {
            return;
        }

        $sessionMode = $db->selectOne('SELECT @@SESSION.sql_mode AS sql_mode')->sql_mode;
        $applied = [];
        try {
            foreach ($changes as $name => [$sqlMode, $original, $updated]) {
                if ($sqlMode !== null) {
                    $db->statement('SET SESSION sql_mode = ?', [$sqlMode]);
                }
                $db->unprepared('DROP PROCEDURE `' . $name . '`');
                $db->unprepared($updated);
                $applied[$name] = [$sqlMode, $original];
            }
        } catch (Throwable $e) {
            foreach (array_reverse($applied, true) as $name => [$sqlMode, $original]) {
                if ($sqlMode !== null) {
                    $db->statement('SET SESSION sql_mode = ?', [$sqlMode]);
                }
                $db->unprepared('DROP PROCEDURE IF EXISTS `' . $name . '`');
                $db->unprepared($original);
            }
            throw $e;
        } finally {
            $db->statement('SET SESSION sql_mode = ?', [$sessionMode]);
        }
    }

    private function procedurePatches(): array
    {
        return [
            'rpt_expected_room_revenue_night_audit' => [
                [
                    '        INNER JOIN bookings b ON b.id = br.booking_id',
                    '        INNER JOIN bookings b ON b.id = br.booking_id AND b.deleted_at IS NULL AND COALESCE(b.status, 0) NOT IN (3, 4)',
                    1,
                ],
                [
                    '        LEFT JOIN room_night_bills rnb ON rnb.bill_id = sb.Ma AND rnb.is_room_night = 1 AND rnb.date = p_date',
                    '        LEFT JOIN room_night_bills rnb ON rnb.bill_id = sb.Ma AND rnb.date = p_date AND COALESCE(rnb.is_room_night, 0) IN (0, 1)',
                    1,
                ],
                [
                    '                WHEN rnb.rate IS NULL THEN COALESCE(sbd.Amount, sb.Amount, 0)',
                    <<<'SQL'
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
SQL,
                    1,
                ],
            ],
            'rpt_deposits_sale' => [
                [
                    "          AND (COALESCE(p_show_deposit, 1) = 1 OR COALESCE(p.pack2, '') <> 'DPR')",
                    "          AND COALESCE(p.pack2, '') = 'DPR'",
                    1,
                ],
            ],
            'rpt_cancelled_invoices_payments_with_date' => [
                [
                    "                ORDER BY\n                    DATE(duong.Date),\n                    COALESCE(am.DepartmentId, ''),",
                    "                ORDER BY\n                    DATE(am.Date),\n                    COALESCE(am.DepartmentId, ''),",
                    1,
                ],
                [
                    "                ELSE CONCAT(v_prefix, COALESCE(NULLIF(duong.RegisterID2, 0), NULLIF(duong.RegisterId1, 0), pt.booking_id), '/', pt.room_number)",
                    "                ELSE CONCAT(v_prefix, COALESCE(NULLIF(duong.RegisterID2, 0), NULLIF(duong.RegisterId1, 0), pt.booking_id), ' - R:', pt.room_number)",
                    1,
                ],
                [
                    "            DATE_FORMAT(duong.Date, '%d/%m/%Y') AS InvoiceDateFormatted,",
                    "            DATE_FORMAT(am.Date, '%d/%m/%Y') AS InvoiceDateFormatted,",
                    1,
                ],
                [
                    '              (COALESCE(p_show_dep_date, 1) = 1 AND CAST(am.Date AS DATE) BETWEEN v_from AND v_to)',
                    '              (COALESCE(p_show_dep_date, 1) = 1 AND CAST(duong.Date AS DATE) BETWEEN v_from AND v_to)',
                    1,
                ],
                [
                    "                ORDER BY\n                    DATE(duong.date),\n                    COALESCE(am.department_id, ''),",
                    "                ORDER BY\n                    DATE(COALESCE(am.date, am.created_at)),\n                    COALESCE(am.department_id, ''),",
                    1,
                ],
                [
                    "                ELSE CONCAT(v_prefix, COALESCE(NULLIF(duong.booking_id, 0), NULLIF(am.booking_id, 0), NULLIF(pt.booking_id, 0)), '/', pt.room_number)",
                    "                ELSE CONCAT(v_prefix, COALESCE(NULLIF(duong.booking_id, 0), NULLIF(am.booking_id, 0), NULLIF(pt.booking_id, 0)), ' - R:', pt.room_number)",
                    1,
                ],
                [
                    "            DATE_FORMAT(duong.date, '%d/%m/%Y') AS InvoiceDateFormatted,",
                    "            DATE_FORMAT(COALESCE(am.date, am.created_at), '%d/%m/%Y') AS InvoiceDateFormatted,",
                    1,
                ],
                [
                    <<<'SQL'
        INNER JOIN payments AS am
            ON (duong.reversal_ref = am.id
                OR (duong.reversal_ref IS NOT NULL AND am.legacy_id IS NOT NULL AND duong.reversal_ref = am.legacy_id AND NOT EXISTS (
                    SELECT 1 FROM payments native_payment
                    WHERE native_payment.id = duong.reversal_ref
                      AND native_payment.status = 3 AND native_payment.edit_flag = 1
                )))
        LEFT JOIN payment_methods AS pm ON (pm.code = duong.payment_method_id OR CAST(pm.id AS CHAR) = duong.payment_method_id)
        LEFT JOIN departments AS dep ON dep.code = am.department_id
        LEFT JOIN booking_rooms AS pt ON pt.id = COALESCE(duong.booking_room_id, am.booking_room_id)
        WHERE duong.status = 3
          AND duong.edit_flag = 1
          AND am.status = 3 AND am.edit_flag = 1
          AND (
              CAST(COALESCE(am.created_at, am.date) AS DATE) BETWEEN v_from AND v_to
              OR (am.reversal_ref IS NULL AND duong.amount < 0 AND am.amount > 0 AND CAST(COALESCE(duong.date, duong.created_at) AS DATE) BETWEEN v_from AND v_to)
          )
SQL,
                    <<<'SQL'
        INNER JOIN payments AS am
            ON (duong.reversal_ref = am.id
                OR am.reversal_ref = duong.id
                OR (duong.reversal_ref IS NOT NULL AND am.legacy_id IS NOT NULL AND duong.reversal_ref = am.legacy_id AND NOT EXISTS (
                    SELECT 1 FROM payments native_payment
                    WHERE native_payment.id = duong.reversal_ref
                      AND native_payment.status = 3 AND native_payment.edit_flag = 1
                ))
                OR (am.reversal_ref IS NOT NULL AND duong.legacy_id IS NOT NULL AND am.reversal_ref = duong.legacy_id AND NOT EXISTS (
                    SELECT 1 FROM payments native_payment
                    WHERE native_payment.id = am.reversal_ref
                      AND native_payment.status = 3 AND native_payment.edit_flag = 1
                )))
        LEFT JOIN payment_methods AS pm ON (pm.code = duong.payment_method_id OR CAST(pm.id AS CHAR) = duong.payment_method_id)
        LEFT JOIN departments AS dep ON dep.code = am.department_id
        LEFT JOIN booking_rooms AS pt ON pt.id = COALESCE(duong.booking_room_id, am.booking_room_id)
        WHERE duong.status = 3
          AND duong.edit_flag = 1
          AND am.status = 3 AND am.edit_flag = 1
          AND (
              (COALESCE(duong.amount, 0) < 0 AND COALESCE(am.amount, 0) > 0)
              OR (COALESCE(duong.amount, 0) = 0 AND COALESCE(am.amount, 0) = 0 AND duong.id > am.id)
          )
          AND CAST(COALESCE(duong.date, duong.created_at) AS DATE) BETWEEN v_from AND v_to
SQL,
                    1,
                ],
            ],
            'rpt_inhouse_guests' => [
                [
                    "            DATE_FORMAT(br.departure_date, '%d/%m/%Y') AS DepartureDate,",
                    "            DATE_FORMAT(COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date), '%d/%m/%Y') AS DepartureDate,",
                    1,
                ],
                [
                    '        LEFT JOIN registration_statuses AS rs ON (rs.id = b.registration_status_id OR rs.booking_status_id = b.registration_status_id)',
                    '        LEFT JOIN registration_statuses AS rs ON rs.booking_status_id = b.registration_status_id',
                    1,
                ],
            ],
            'rpt_vip_guests' => [
                [
                    "        DATE_FORMAT(COALESCE(brg.actual_checkout_date, br.departure_date), '%d-%m-%Y') AS DepartureDate,",
                    "        DATE_FORMAT(COALESCE(brg.actual_checkout_date, br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date), '%d-%m-%Y') AS DepartureDate,",
                    1,
                ],
                [
                    '           AND COALESCE(brg.actual_checkout_date, br.departure_date) >= DATE(p_from_date))',
                    '           AND COALESCE(brg.actual_checkout_date, br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, 0) DAY), br.departure_date) >= DATE(p_from_date))',
                    1,
                ],
            ],
        ];
    }

    private function patchMetadata(bool $rollback): void
    {
        $db = DB::connection($this->getConnection());
        $schema = $db->getSchemaBuilder();
        if (! $schema->hasTable('report_definitions') || ! $schema->hasTable('report_data_sources')) {
            return;
        }

        $now = now();

        // 1. parameter_ui_schema updates
        $uiUpdates = [
            'DEPOSITS_SALE' => [
                'p_department' => $rollback ? ['default' => ''] : ['default' => 'MR'],
                'p_show_company' => $rollback
                    ? ['__unset' => ['ui_only'], 'default' => 0]
                    : ['ui_only' => false, 'default' => false],
            ],
            'RECEPTION_CASHIER_SHIFT' => [
                'p_show_company' => $rollback
                    ? ['__unset' => ['ui_only'], 'default' => 0]
                    : ['ui_only' => false, 'default' => false],
            ],
            'SERVICE_REVENUE_DETAIL' => [
                'p_services' => $rollback ? ['default' => ''] : ['default' => []],
            ],
            'CANCELLED_INVOICES_PAYMENTS' => [
                'p_show_dep_date' => $rollback
                    ? ['control' => 'checkbox', 'default' => true]
                    : ['control' => 'hidden', 'default' => true],
            ],
        ];

        foreach ($uiUpdates as $code => $fieldPatches) {
            $rd = $db->table('report_definitions')->where('code', $code)->first();
            if (! $rd || empty($rd->parameter_ui_schema)) {
                continue;
            }
            $ui = json_decode((string) $rd->parameter_ui_schema, true);
            if (! is_array($ui)) {
                continue;
            }
            $changed = false;
            foreach ($ui as &$item) {
                if (! is_array($item)) {
                    continue;
                }
                $name = $item['name'] ?? null;
                if ($name === null || ! isset($fieldPatches[$name])) {
                    continue;
                }
                $patch = $fieldPatches[$name];
                foreach ($patch['__unset'] ?? [] as $dropKey) {
                    if (array_key_exists($dropKey, $item)) {
                        unset($item[$dropKey]);
                        $changed = true;
                    }
                }
                foreach ($patch as $k => $v) {
                    if ($k === '__unset') {
                        continue;
                    }
                    if (! array_key_exists($k, $item) || $item[$k] !== $v) {
                        $item[$k] = $v;
                        $changed = true;
                    }
                }
            }
            unset($item);
            if ($changed) {
                $db->table('report_definitions')->where('id', $rd->id)->update([
                    'parameter_ui_schema' => json_encode($ui, JSON_UNESCAPED_UNICODE),
                    'updated_at' => $now,
                ]);
            }
        }

        // 2. sample_parameters updates
        $sampleUpdates = [
            'CANCELLED_INVOICES_PAYMENTS' => ['p_show_dep_date' => 1],
            'SUMMARY_SERVICE_INVOICES' => ['p_show_dep_date' => 1, 'p_order_direction' => 'ASC'],
            'SERVICE_REVENUE_DETAIL' => ['p_view_free' => true],
            'SALESPERSON_REVENUE_SUMMARY' => ['p_view_by_time' => 0, 'p_from_time' => '00:00', 'p_to_time' => '23:59'],
            'SALESPERSON_REVENUE_DETAIL' => ['p_view_by_time' => 0, 'p_from_time' => '00:00', 'p_to_time' => '23:59'],
        ];

        foreach ($sampleUpdates as $code => $keys) {
            $rd = $db->table('report_definitions')->where('code', $code)->first();
            if (! $rd || ! $rd->report_data_source_id) {
                continue;
            }
            $ds = $db->table('report_data_sources')->where('id', $rd->report_data_source_id)->first();
            if (! $ds) {
                continue;
            }
            $sample = json_decode((string) ($ds->sample_parameters ?? '{}'), true);
            if (! is_array($sample)) {
                $sample = [];
            }
            $changed = false;
            foreach ($keys as $k => $v) {
                if ($rollback) {
                    if ($code === 'SERVICE_REVENUE_DETAIL' && $k === 'p_view_free') {
                        if (($sample[$k] ?? null) !== false) {
                            $sample[$k] = false;
                            $changed = true;
                        }
                    } elseif (array_key_exists($k, $sample)) {
                        unset($sample[$k]);
                        $changed = true;
                    }
                } else {
                    if (! array_key_exists($k, $sample) || ($code === 'SERVICE_REVENUE_DETAIL' && $k === 'p_view_free' && $sample[$k] !== true)) {
                        $sample[$k] = $v;
                        $changed = true;
                    }
                }
            }
            if ($changed) {
                $db->table('report_data_sources')->where('id', $ds->id)->update([
                    'sample_parameters' => json_encode($sample, JSON_UNESCAPED_UNICODE),
                    'updated_at' => $now,
                ]);
            }
        }

        // 3. max_rows bumps
        $maxRowsMap = [
            'NATIONALITY_STATISTICS' => [2000, 20000],
            'ACCOMMODATION_REGISTER_DK14' => [2000, 10000],
            'ACCOMMODATION_REPORT_DK13' => [1000, 5000],
            'BOOKING_LOG_BY_TIME' => [2000, 10000],
        ];
        foreach ($maxRowsMap as $code => [$oldMax, $newMax]) {
            $rd = $db->table('report_definitions')->where('code', $code)->first();
            if (! $rd || ! $rd->report_data_source_id) {
                continue;
            }
            $target = $rollback ? $oldMax : $newMax;
            $expected = $rollback ? $newMax : $oldMax;
            $db->table('report_data_sources')
                ->where('id', $rd->report_data_source_id)
                ->where('max_rows', $expected)
                ->update(['max_rows' => $target, 'updated_at' => $now]);
        }
    }
};
