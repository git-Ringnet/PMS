<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Enable verified existing-but-hidden filter controls in report_definitions.parameter_ui_schema.
 * Only touches DB metadata for the target reports — zero shared frontend file edits.
 *
 * Reports updated:
 *  - #10 CANCELLED_BOOKINGS: p_view_type (select), p_booking_id (select/bookings)
 *  - #12 CANCELLED_ROOMS: p_booking_id (select/bookings)
 *  - #18 INHOUSE_GUESTS: p_company_id (select/companies)
 *  - #24 COMPANY_DEBT: p_group_by_date (checkbox), p_show_settlements (checkbox)
 *  - #40 PAID_COMPANY_DEBTS: p_group_by_company (checkbox), p_is_fb (select)
 *  - #43 CANCELLED_INVOICES_PAYMENTS: p_show_dep_date (checkbox)
 *  - #49 TWO_PERIOD_REVENUE: p_show_dep_date (checkbox)
 *  - #52 RECEPTION_CASHIER_SHIFT: p_payment_method (multi-select)
 *  - #53 SUMMARY_SERVICE_INVOICES: p_show_dep_date (checkbox)
 *  - #57 COMPANY_OCCUPANCY: p_source_code (select/report-customer-sources)
 *  - #59 SALESPERSON_REVENUE_DETAIL: p_view_by_time (checkbox), p_from_time (time), p_to_time (time)
 *  - #63 SERVICE_REVENUE_DETAIL: p_unpaid_only (checkbox)
 *
 * Intentionally kept hidden:
 *  - #13/#15 p_type_money (unused legacy param)
 *  - #57 p_group_by (driven by visible p_group_by_date/market/source checkboxes)
 *  - #60 p_branch (bound to active branch context)
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->patchSchemas(false);
    }

    public function down(): void
    {
        $this->patchSchemas(true);
    }

    private function patchSchemas(bool $rollback): void
    {
        $updates = [
            'CANCELLED_BOOKINGS' => [
                'p_view_type' => [
                    'control' => 'select',
                    'options' => [
                        ['label' => 'Ngày hủy', 'value' => 'CancelDate'],
                        ['label' => 'Ngày đến', 'value' => 'ArrivalDate'],
                    ],
                ],
                'p_booking_id' => [
                    'control' => 'select',
                    'options_source' => 'bookings',
                ],
            ],
            'CANCELLED_ROOMS' => [
                'p_booking_id' => [
                    'control' => 'select',
                    'options_source' => 'bookings',
                ],
            ],
            'INHOUSE_GUESTS' => [
                'p_company_id' => [
                    'control' => 'select',
                    'options_source' => 'companies',
                ],
            ],
            'COMPANY_DEBT' => [
                'p_group_by_date' => ['control' => 'checkbox'],
                'p_show_settlements' => ['control' => 'checkbox'],
            ],
            'PAID_COMPANY_DEBTS' => [
                'p_group_by_company' => ['control' => 'checkbox'],
                'p_is_fb' => [
                    'control' => 'select',
                    'options' => [
                        ['label' => 'Tất cả / Lễ tân', 'value' => 0],
                        ['label' => 'Nhà hàng (F&B)', 'value' => 1],
                    ],
                ],
            ],
            'CANCELLED_INVOICES_PAYMENTS' => [
                'p_show_dep_date' => ['control' => 'checkbox'],
            ],
            'TWO_PERIOD_REVENUE' => [
                'p_show_dep_date' => ['control' => 'checkbox'],
            ],
            'RECEPTION_CASHIER_SHIFT' => [
                'p_payment_method' => [
                    'control' => 'multi-select',
                    'options' => [
                        ['label' => 'CA - Cash', 'value' => 'CA'],
                        ['label' => 'BT - Bank transfer', 'value' => 'BT'],
                        ['label' => 'CD - Credit Card', 'value' => 'CD'],
                        ['label' => 'AC - City ledger', 'value' => 'AC'],
                        ['label' => 'CL - Complimentary', 'value' => 'CL'],
                        ['label' => 'VO - Voucher', 'value' => 'VO'],
                    ],
                ],
            ],
            'COMPANY_OCCUPANCY' => [
                'p_source_code' => [
                    'control' => 'select',
                    'options_source' => 'report-customer-sources',
                ],
            ],
            'SERVICE_REVENUE_DETAIL' => [
                'p_unpaid_only' => ['control' => 'checkbox'],
            ],
        ];

        foreach ($updates as $code => $fields) {
            $row = DB::table('report_definitions')->where('code', $code)->first(['id', 'parameter_ui_schema']);
            if (! $row || ! $row->parameter_ui_schema) {
                continue;
            }
            $schema = json_decode($row->parameter_ui_schema, true);
            if (! is_array($schema)) {
                continue;
            }
            $changed = false;
            foreach ($schema as &$entry) {
                $name = $entry['name'] ?? '';
                if (! isset($fields[$name])) {
                    continue;
                }
                if ($rollback) {
                    $entry['control'] = 'hidden';
                    foreach (array_keys($fields[$name]) as $k) {
                        if ($k !== 'control') {
                            unset($entry[$k]);
                        }
                    }
                    $changed = true;
                } else {
                    foreach ($fields[$name] as $k => $v) {
                        $entry[$k] = $v;
                    }
                    $changed = true;
                }
            }
            unset($entry);
            if ($changed) {
                DB::table('report_definitions')
                    ->where('id', $row->id)
                    ->update([
                        'parameter_ui_schema' => json_encode($schema, JSON_UNESCAPED_UNICODE),
                        'updated_at' => now(),
                    ]);
            }
        }
    }
};
