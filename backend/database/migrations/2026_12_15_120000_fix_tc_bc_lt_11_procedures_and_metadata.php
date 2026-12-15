<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Connection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const ADDED_SALES_INVOICES_FIELDS = [
        ['name' => 'BankCard', 'type' => 'decimal', 'nullable' => false],
        ['name' => 'CreditCard', 'type' => 'decimal', 'nullable' => false],
        ['name' => 'DPBankCard', 'type' => 'decimal', 'nullable' => false],
        ['name' => 'DPCreditCard', 'type' => 'decimal', 'nullable' => false],
    ];

    public function up(): void
    {
        $db = DB::connection();
        if (in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            (new ReportProcedurePatch())->apply($this->patches(), false);
        }

        $db->transaction(function () use ($db): void {
            $this->updateManagementDefaults($db, false);
            $this->updateSalesInvoicesFieldSchema($db, false);
            $this->updateDepositsSaleDefaultFlag($db, false);
        });
    }

    public function down(): void
    {
        $db = DB::connection();
        $db->transaction(function () use ($db): void {
            $this->updateDepositsSaleDefaultFlag($db, true);
            $this->updateSalesInvoicesFieldSchema($db, true);
            $this->updateManagementDefaults($db, true);
        });

        if (in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            (new ReportProcedurePatch())->apply($this->patches(), true);
        }
    }

    private function patches(): array
    {
        return [
            'rpt_deposits_sale' => [
                [
                    "            p.payment_method_id AS PaymentMethod,",
                    "            COALESCE(NULLIF(pm.code, ''), p.payment_method_id) AS PaymentMethod,",
                ],
                [
                    "        LEFT JOIN payment_methods AS pm ON pm.code = p.payment_method_id",
                    "        LEFT JOIN payment_methods AS pm ON (pm.code = p.payment_method_id OR CAST(pm.id AS CHAR) = p.payment_method_id)",
                ],
                [
                    "AND (COALESCE(p_payment_method, '') = '' OR FIND_IN_SET(p.payment_method_id, REPLACE(p_payment_method, ' ', '')) > 0)",
                    "AND (COALESCE(p_payment_method, '') = '' OR FIND_IN_SET(COALESCE(NULLIF(pm.code, ''), p.payment_method_id), REPLACE(p_payment_method, ' ', '')) > 0)",
                ],
            ],
            'rpt_sales_invoices' => $this->salesInvoicesPatches(),
            'rpt_daily_frontdesk' => $this->dailyFrontdeskPatches(),
            'rpt_management_revenue_statistics' => [
                [
                    "LEFT JOIN booking_rooms br ON br.id = NULLIF(TRIM(sb.RentalRoomId1), '')",
                    "LEFT JOIN booking_rooms br ON br.id = COALESCE(NULLIF(TRIM(sb.RentalRoomId2), ''), NULLIF(TRIM(sb.RentalRoomId1), ''))",
                ],
            ],
            'rpt_total_revenue' => [
                [
                    "CASE WHEN v_by_time = 1 THEN sb.Date ELSE TIMESTAMP(DATE(sb.Date), COALESCE(TIME(NULLIF(TRIM(sb.OpenTime), '')), '00:00:00')) END AS bill_at,",
                    "TIMESTAMP(DATE(sb.Date), COALESCE(NULLIF(TIME(sb.Date), '00:00:00'), TIME(NULLIF(TRIM(sb.OpenTime), '')), '00:00:00')) AS bill_at,",
                ],
                [
                    <<<'SQL'
                  LEFT JOIN payment_methods AS pm
                      ON pm.code = p.payment_method_id
                  WHERE p.payment_id = sb.PaymentId
                    AND COALESCE(p.edit_flag, 0) = 0
                    AND p.deleted_at IS NULL
                    AND (COALESCE(p_view_free, 0) = 1 OR COALESCE(pm.is_free, 0) = 0)
SQL,
                    <<<'SQL'
                  LEFT JOIN payment_methods AS pm
                      ON (pm.code = p.payment_method_id OR CAST(pm.id AS CHAR) = p.payment_method_id)
                  WHERE p.payment_id = sb.PaymentId
                    AND COALESCE(p.edit_flag, 0) = 0
                    AND p.deleted_at IS NULL
                    AND COALESCE(p.status, 0) <> 3
                    AND (COALESCE(p_view_free, 0) = 1 OR COALESCE(pm.is_free, 0) = 0)
SQL,
                ],
            ],
            'rpt_service_revenue_detail' => [
                [
                    "AND CASE WHEN v_by_time = 1 THEN sb.Date ELSE TIMESTAMP(DATE(sb.Date), COALESCE(TIME(NULLIF(TRIM(sb.OpenTime), '')), '00:00:00')) END\n              BETWEEN",
                    "AND TIMESTAMP(DATE(sb.Date), COALESCE(NULLIF(TIME(sb.Date), '00:00:00'), TIME(NULLIF(TRIM(sb.OpenTime), '')), '00:00:00'))\n              BETWEEN",
                ],
                [
                    <<<'SQL'
                  LEFT JOIN payment_methods AS pm
                      ON pm.code = p.payment_method_id
                  WHERE p.payment_id = sb.PaymentId
                    AND COALESCE(p.edit_flag, 0) = 0
                    AND p.deleted_at IS NULL
                    AND (COALESCE(p_view_free, 0) = 1 OR COALESCE(pm.is_free, 0) = 0)
SQL,
                    <<<'SQL'
                  LEFT JOIN payment_methods AS pm
                      ON (pm.code = p.payment_method_id OR CAST(pm.id AS CHAR) = p.payment_method_id)
                  WHERE p.payment_id = sb.PaymentId
                    AND COALESCE(p.edit_flag, 0) = 0
                    AND p.deleted_at IS NULL
                    AND COALESCE(p.status, 0) <> 3
                    AND (COALESCE(p_view_free, 0) = 1 OR COALESCE(pm.is_free, 0) = 0)
SQL,
                ],
            ],
            'rpt_cancelled_invoices_payments_with_date' => [
                [
                    'LEFT JOIN payment_methods AS pm ON pm.code = duong.payment_method_id',
                    'LEFT JOIN payment_methods AS pm ON (pm.code = duong.payment_method_id OR CAST(pm.id AS CHAR) = duong.payment_method_id)',
                ],
            ],
        ];
    }

    private function salesInvoicesPatches(): array
    {
        $correlateNew = <<<'SQL'
                          COALESCE(p.invoice_id, 0) = 0 AND (
                              (bh.legacy_payment_id IS NOT NULL AND p.payment_id = bh.legacy_payment_id)
                              OR (NULLIF(TRIM(bh.payment_code), '') IS NOT NULL AND CAST(p.payment_id AS CHAR) = TRIM(bh.payment_code))
                              OR (bh.payment_id IS NOT NULL AND p.id = bh.payment_id)
                              OR (bh.legacy_payment_id IS NOT NULL AND p.id = bh.legacy_payment_id)
                          )
SQL;
        $inject = static fn (string $sql): string => str_replace('__CORRELATE__', $correlateNew, $sql);

        return [
            [
                "            COALESCE(bh.pack1, '') AS PaymentMethod,",
                $inject(<<<'SQL'
            COALESCE(
                NULLIF(TRIM(bh.pack1), ''),
                (
                    SELECT GROUP_CONCAT(
                        DISTINCT COALESCE(NULLIF(TRIM(pm.code), ''), TRIM(p.payment_method_id))
                        ORDER BY pm.`order` ASC, pm.id ASC
                        SEPARATOR ','
                    )
                    FROM payments p
                    LEFT JOIN payment_methods pm ON (pm.code = p.payment_method_id OR CAST(pm.id AS CHAR) = p.payment_method_id)
                    WHERE (
                          p.invoice_id = bh.id
                          OR (bh.legacy_id IS NOT NULL AND p.invoice_id = bh.legacy_id)
                          OR (
__CORRELATE__
                          )
                      )
                      AND COALESCE(p.edit_flag, 0) = 0 AND p.deleted_at IS NULL AND COALESCE(p.status, 0) <> 3
                ),
                ''
            ) AS PaymentMethod,
SQL),
            ],
            [
                <<<'SQL'
                  AND pm.payment_group = 2
                  AND COALESCE(p.pack2, '') <> 'DPR'
            ) AS Card,
            (
                SELECT COALESCE(SUM(p.amount), 0)
                FROM payments p
                LEFT JOIN payment_methods pm ON (pm.code = p.payment_method_id OR CAST(pm.id AS CHAR) = p.payment_method_id)
                WHERE (
                      p.invoice_id = bh.id
                      OR (bh.legacy_id IS NOT NULL AND p.invoice_id = bh.legacy_id)
                      OR (
                          p.invoice_id IS NULL AND (
                              (bh.legacy_payment_id IS NOT NULL AND p.payment_id = bh.legacy_payment_id)
                              OR (NULLIF(TRIM(bh.payment_code), '') IS NOT NULL AND CAST(p.payment_id AS CHAR) = TRIM(bh.payment_code))
                              OR (bh.payment_id IS NOT NULL AND p.id = bh.payment_id)
                          )
                      )
                  )
                  AND COALESCE(p.edit_flag, 0) = 0 AND p.deleted_at IS NULL AND COALESCE(p.status, 0) <> 3
                  AND pm.payment_group = 3
            ) AS Voucher,
SQL,
                $inject(<<<'SQL'
                  AND pm.payment_group = 2
                  AND COALESCE(p.pack2, '') <> 'DPR'
            ) AS Card,
            (
                SELECT COALESCE(SUM(p.amount), 0)
                FROM payments p
                LEFT JOIN payment_methods pm ON (pm.code = p.payment_method_id OR CAST(pm.id AS CHAR) = p.payment_method_id)
                WHERE (
                      p.invoice_id = bh.id
                      OR (bh.legacy_id IS NOT NULL AND p.invoice_id = bh.legacy_id)
                      OR (
__CORRELATE__
                      )
                  )
                  AND COALESCE(p.edit_flag, 0) = 0 AND p.deleted_at IS NULL AND COALESCE(p.status, 0) <> 3
                  AND pm.payment_group = 2
                  AND UPPER(TRIM(COALESCE(pm.code, p.payment_method_id, ''))) = 'BT'
                  AND COALESCE(p.pack2, '') <> 'DPR'
            ) AS BankCard,
            (
                SELECT COALESCE(SUM(p.amount), 0)
                FROM payments p
                LEFT JOIN payment_methods pm ON (pm.code = p.payment_method_id OR CAST(pm.id AS CHAR) = p.payment_method_id)
                WHERE (
                      p.invoice_id = bh.id
                      OR (bh.legacy_id IS NOT NULL AND p.invoice_id = bh.legacy_id)
                      OR (
__CORRELATE__
                      )
                  )
                  AND COALESCE(p.edit_flag, 0) = 0 AND p.deleted_at IS NULL AND COALESCE(p.status, 0) <> 3
                  AND pm.payment_group = 2
                  AND UPPER(TRIM(COALESCE(pm.code, p.payment_method_id, ''))) <> 'BT'
                  AND COALESCE(p.pack2, '') <> 'DPR'
            ) AS CreditCard,
            (
                SELECT COALESCE(SUM(p.amount), 0)
                FROM payments p
                LEFT JOIN payment_methods pm ON (pm.code = p.payment_method_id OR CAST(pm.id AS CHAR) = p.payment_method_id)
                WHERE (
                      p.invoice_id = bh.id
                      OR (bh.legacy_id IS NOT NULL AND p.invoice_id = bh.legacy_id)
                      OR (
                          p.invoice_id IS NULL AND (
                              (bh.legacy_payment_id IS NOT NULL AND p.payment_id = bh.legacy_payment_id)
                              OR (NULLIF(TRIM(bh.payment_code), '') IS NOT NULL AND CAST(p.payment_id AS CHAR) = TRIM(bh.payment_code))
                              OR (bh.payment_id IS NOT NULL AND p.id = bh.payment_id)
                          )
                      )
                  )
                  AND COALESCE(p.edit_flag, 0) = 0 AND p.deleted_at IS NULL AND COALESCE(p.status, 0) <> 3
                  AND pm.payment_group = 3
            ) AS Voucher,
SQL),
            ],
            [
                <<<'SQL'
                  AND pm.payment_group = 2
                  AND COALESCE(p.pack2, '') = 'DPR'
            ) AS DPCard,
            (
                SELECT COALESCE(p.vat_number, '')
                FROM payments p
SQL,
                $inject(<<<'SQL'
                  AND pm.payment_group = 2
                  AND COALESCE(p.pack2, '') = 'DPR'
            ) AS DPCard,
            (
                SELECT COALESCE(SUM(p.amount), 0)
                FROM payments p
                LEFT JOIN payment_methods pm ON (pm.code = p.payment_method_id OR CAST(pm.id AS CHAR) = p.payment_method_id)
                WHERE (
                      p.invoice_id = bh.id
                      OR (bh.legacy_id IS NOT NULL AND p.invoice_id = bh.legacy_id)
                      OR (
__CORRELATE__
                      )
                  )
                  AND COALESCE(p.edit_flag, 0) = 0 AND p.deleted_at IS NULL AND COALESCE(p.status, 0) <> 3
                  AND pm.payment_group = 2
                  AND UPPER(TRIM(COALESCE(pm.code, p.payment_method_id, ''))) = 'BT'
                  AND COALESCE(p.pack2, '') = 'DPR'
            ) AS DPBankCard,
            (
                SELECT COALESCE(SUM(p.amount), 0)
                FROM payments p
                LEFT JOIN payment_methods pm ON (pm.code = p.payment_method_id OR CAST(pm.id AS CHAR) = p.payment_method_id)
                WHERE (
                      p.invoice_id = bh.id
                      OR (bh.legacy_id IS NOT NULL AND p.invoice_id = bh.legacy_id)
                      OR (
__CORRELATE__
                      )
                  )
                  AND COALESCE(p.edit_flag, 0) = 0 AND p.deleted_at IS NULL AND COALESCE(p.status, 0) <> 3
                  AND pm.payment_group = 2
                  AND UPPER(TRIM(COALESCE(pm.code, p.payment_method_id, ''))) <> 'BT'
                  AND COALESCE(p.pack2, '') = 'DPR'
            ) AS DPCreditCard,
            (
                SELECT COALESCE(p.vat_number, '')
                FROM payments p
SQL),
            ],
            [
                <<<'SQL'
        AND CASE
            WHEN LENGTH(COALESCE(bh.pack1, '')) = 2 THEN bh.pack1
            ELSE SUBSTRING(COALESCE(bh.pack1, ''), 1, 2)
        END NOT IN (SELECT code FROM payment_methods WHERE is_free = 1)
        AND bh.amount <> 0
        AND COALESCE(bh.status, 0) <> 3
        AND (
            NOT EXISTS (SELECT 1 FROM payments p WHERE (
                      p.invoice_id = bh.id
                      OR (bh.legacy_id IS NOT NULL AND p.invoice_id = bh.legacy_id)
                      OR (
                          p.invoice_id IS NULL AND (
                              (bh.legacy_payment_id IS NOT NULL AND p.payment_id = bh.legacy_payment_id)
                              OR (NULLIF(TRIM(bh.payment_code), '') IS NOT NULL AND CAST(p.payment_id AS CHAR) = TRIM(bh.payment_code))
                              OR (bh.payment_id IS NOT NULL AND p.id = bh.payment_id)
                          )
                      )
                  ))
            OR EXISTS (SELECT 1 FROM payments p WHERE (
                      p.invoice_id = bh.id
                      OR (bh.legacy_id IS NOT NULL AND p.invoice_id = bh.legacy_id)
                      OR (
                          p.invoice_id IS NULL AND (
                              (bh.legacy_payment_id IS NOT NULL AND p.payment_id = bh.legacy_payment_id)
                              OR (NULLIF(TRIM(bh.payment_code), '') IS NOT NULL AND CAST(p.payment_id AS CHAR) = TRIM(bh.payment_code))
                              OR (bh.payment_id IS NOT NULL AND p.id = bh.payment_id)
                          )
                      )
                  )
                  AND COALESCE(p.edit_flag, 0) = 0 AND p.deleted_at IS NULL AND COALESCE(p.status, 0) <> 3)
        )
SQL,
                $inject(<<<'SQL'
        AND (
            NULLIF(TRIM(bh.pack1), '') IS NULL
            OR CASE
                WHEN LENGTH(TRIM(bh.pack1)) = 2 THEN TRIM(bh.pack1)
                ELSE SUBSTRING(TRIM(bh.pack1), 1, 2)
            END NOT IN (SELECT code FROM payment_methods WHERE is_free = 1)
        )
        AND bh.amount <> 0
        AND COALESCE(bh.status, 0) <> 3
        AND (
            NOT EXISTS (SELECT 1 FROM payments p WHERE (
                      p.invoice_id = bh.id
                      OR (bh.legacy_id IS NOT NULL AND p.invoice_id = bh.legacy_id)
                      OR (
__CORRELATE__
                      )
                  ))
            OR EXISTS (SELECT 1 FROM payments p
                  LEFT JOIN payment_methods pm ON (pm.code = p.payment_method_id OR CAST(pm.id AS CHAR) = p.payment_method_id)
                  WHERE (
                      p.invoice_id = bh.id
                      OR (bh.legacy_id IS NOT NULL AND p.invoice_id = bh.legacy_id)
                      OR (
__CORRELATE__
                      )
                  )
                  AND COALESCE(p.edit_flag, 0) = 0 AND p.deleted_at IS NULL AND COALESCE(p.status, 0) <> 3
                  AND (NULLIF(TRIM(bh.pack1), '') IS NOT NULL OR COALESCE(pm.is_free, 0) = 0))
        )
SQL),
            ],
            [
                "        Cash,\n        Card,\n        Voucher,\n        City,\n        DPCash,\n        DPCard,",
                "        Cash,\n        Card,\n        BankCard,\n        CreditCard,\n        Voucher,\n        City,\n        DPCash,\n        DPCard,\n        DPBankCard,\n        DPCreditCard,",
            ],
        ];
    }

    private function dailyFrontdeskPatches(): array
    {
        return [
            [
                <<<'SQL'
        br.arrival_date,
        DATE_ADD(br.arrival_date, INTERVAL br.ActutalNumOfDays DAY),
        COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL br.ActutalNumOfDays DAY)),
        NOT EXISTS (
            SELECT 1 FROM booking_rooms AS previous_room
            WHERE previous_room.move_room = br.id
              AND previous_room.deleted_at IS NULL
              AND previous_room.actual_arrival_date <> br.arrival_date
        ),
SQL,
                <<<'SQL'
        br.arrival_date,
        COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL br.ActutalNumOfDays DAY)),
        COALESCE(br.CheckoutDate, DATE_ADD(br.arrival_date, INTERVAL br.ActutalNumOfDays DAY)),
        NOT EXISTS (
            SELECT 1 FROM booking_rooms AS previous_room
            WHERE previous_room.move_room = br.id
              AND previous_room.deleted_at IS NULL
              AND NOT (COALESCE(previous_room.actual_arrival_date, previous_room.arrival_date) <=> br.arrival_date)
        ),
SQL,
            ],
            [
                "INNER JOIN tmp_frontdesk_rooms AS fr ON fr.room_id = sb.RentalRoomId1",
                "INNER JOIN tmp_frontdesk_rooms AS fr ON fr.room_id = COALESCE(NULLIF(TRIM(sb.RentalRoomId2), ''), NULLIF(TRIM(sb.RentalRoomId1), ''))",
            ],
            [
                <<<'SQL'
        SUM(CASE WHEN COALESCE(bfd.breakfast, 0) = 1 THEN 1 ELSE 0 END),
        SUM(CASE WHEN COALESCE(bfd.breakfast, 0) = 1 THEN 0 ELSE 1 END)
SQL,
                <<<'SQL'
        SUM(CASE WHEN COALESCE(bfd.breakfast, fr.breakfast, 0) = 1 THEN 1 ELSE 0 END),
        SUM(CASE WHEN COALESCE(bfd.breakfast, fr.breakfast, 0) = 1 THEN 0 ELSE 1 END)
SQL,
            ],
        ];
    }

    private function updateManagementDefaults(Connection $db, bool $rollback): void
    {
        $report = $db->table('report_definitions')->where('code', 'MANAGEMENT_REVENUE_STATISTICS')->first();
        if (! $report || ! $report->parameter_ui_schema) {
            return;
        }

        $params = json_decode($report->parameter_ui_schema, true);
        if (! is_array($params)) {
            return;
        }

        $changed = false;
        foreach ($params as $index => $param) {
            if (! is_array($param) || ($param['control'] ?? null) !== 'date') {
                continue;
            }
            $from = $rollback ? '$today' : 'current_date';
            $to = $rollback ? 'current_date' : '$today';
            if (($param['default'] ?? null) === $from) {
                $params[$index]['default'] = $to;
                $changed = true;
            }
        }

        if ($changed) {
            $db->table('report_definitions')->where('id', $report->id)->update([
                'parameter_ui_schema' => json_encode($params, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'updated_at' => now(),
            ]);
        }
    }

    private function updateSalesInvoicesFieldSchema(Connection $db, bool $rollback): void
    {
        $source = $db->table('report_data_sources')->where('code', 'RPT_SALES_INVOICES')->first();
        if (! $source) {
            return;
        }

        $fields = json_decode($source->field_schema ?? '[]', true);
        if (! is_array($fields)) {
            return;
        }

        $before = $fields;
        if ($rollback) {
            $addedNames = array_column(self::ADDED_SALES_INVOICES_FIELDS, 'name');
            $fields = array_values(array_filter($fields, static fn ($item) => ! in_array($item['name'] ?? null, $addedNames, true)));
        } else {
            foreach (self::ADDED_SALES_INVOICES_FIELDS as $field) {
                if (! in_array($field['name'], array_column($fields, 'name'), true)) {
                    $fields[] = $field;
                }
            }
        }

        if ($fields !== $before) {
            $db->table('report_data_sources')->where('id', $source->id)->update([
                'field_schema' => json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'updated_at' => now(),
            ]);
        }
    }

    private function updateDepositsSaleDefaultFlag(Connection $db, bool $rollback): void
    {
        $report = $db->table('report_definitions')->where('code', 'DEPOSITS_SALE')->first();
        if (! $report) {
            return;
        }

        $templateIds = $db->table('report_definition_template')
            ->where('report_definition_id', $report->id)
            ->where('is_default', 1)
            ->pluck('template_id');

        if ($templateIds->isEmpty()) {
            return;
        }

        $targetIds = [];
        foreach ($templateIds as $tplId) {
            $linkedReports = $db->table('report_definition_template as rdt')
                ->join('report_definitions as rd', 'rd.id', '=', 'rdt.report_definition_id')
                ->where('rdt.template_id', $tplId)
                ->pluck('rd.code')
                ->all();
            if ($linkedReports === ['DEPOSITS_SALE']) {
                $targetIds[] = $tplId;
            }
        }

        if ($targetIds !== []) {
            $db->table('templates')->whereIn('id', $targetIds)->update([
                'is_default' => $rollback ? 0 : 1,
                'updated_at' => now(),
            ]);
        }
    }
};
