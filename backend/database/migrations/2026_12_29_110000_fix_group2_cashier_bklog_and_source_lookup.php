<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Group 2 targeted fixes — strictly preserving all 2026-12-28 patches:
 *  - rpt_reception_cashier_shift (#52): support overnight time windows (from_time > to_time)
 *    and honor user-entered p_from_time/p_to_time even when p_shift is selected (preserving 2e4dfba1 shift dedupe).
 *  - rpt_booking_log_by_time (#67): compute weighted ARR = SUM(r.rev) / SUM(r.room_nights) instead of SUM(r.arr)
 *    so multi-room bookings are not inflated (preserving 2e4dfba1 internal-room exclusion).
 *  - COMPANY_OCCUPANCY_DETAIL (#56): wire p_source_code options_source to existing 'report-customer-sources'
 *    endpoint in ReportLookupController (no shared controller edits needed).
 *
 * Historical RoomAvailable / OOO snapshot drift on 2026-09-04 & 2026-09-05 in backup data is intentionally
 * NOT overridden because legacy spec requires historical Room AV to read Night Audit snapshots.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new ReportProcedurePatch)->apply($this->patches(), false);
        $this->patchSourceCodeLookup(false);
    }

    public function down(): void
    {
        (new ReportProcedurePatch)->apply($this->patches(), true);
        $this->patchSourceCodeLookup(true);
    }

    private function patches(): array
    {
        $oldCashierTime = <<<'SQL'
      AND (COALESCE(p_shift, '') <> '' OR COALESCE(p_from_time, '') = '' OR COALESCE(p_to_time, '') = ''
           OR TIME_FORMAT(COALESCE(p.open_time, TIME(p.created_at)), '%H:%i') BETWEEN TIME_FORMAT(p_from_time, '%H:%i') AND TIME_FORMAT(p_to_time, '%H:%i'))
SQL;

        $newCashierTime = <<<'SQL'
      AND (
          COALESCE(TRIM(p_from_time), '') = ''
          OR COALESCE(TRIM(p_to_time), '') = ''
          OR (
              LEFT(TRIM(p_from_time), 5) <= LEFT(TRIM(p_to_time), 5)
              AND LEFT(COALESCE(NULLIF(p.open_time, ''), DATE_FORMAT(p.created_at, '%H:%i')), 5)
                  BETWEEN LEFT(TRIM(p_from_time), 5) AND LEFT(TRIM(p_to_time), 5)
          )
          OR (
              LEFT(TRIM(p_from_time), 5) > LEFT(TRIM(p_to_time), 5)
              AND (
                  LEFT(COALESCE(NULLIF(p.open_time, ''), DATE_FORMAT(p.created_at, '%H:%i')), 5) >= LEFT(TRIM(p_from_time), 5)
                  OR LEFT(COALESCE(NULLIF(p.open_time, ''), DATE_FORMAT(p.created_at, '%H:%i')), 5) <= LEFT(TRIM(p_to_time), 5)
              )
          )
      )
SQL;

        return [
            'rpt_reception_cashier_shift' => [
                [$oldCashierTime, $newCashierTime],
            ],
            'rpt_booking_log_by_time' => [
                [
                    '        ROUND(SUM(r.arr), 0) AS ARR,',
                    '        ROUND(CASE WHEN SUM(r.room_nights) > 0 THEN SUM(r.rev) / SUM(r.room_nights) ELSE 0 END, 0) AS ARR,',
                ],
            ],
        ];
    }

    private function patchSourceCodeLookup(bool $rollback): void
    {
        $row = DB::table('report_definitions')
            ->where('code', 'COMPANY_OCCUPANCY_DETAIL')
            ->first(['id', 'parameter_ui_schema']);
        if (! $row || ! $row->parameter_ui_schema) {
            return;
        }

        $schema = json_decode($row->parameter_ui_schema, true);
        if (! is_array($schema)) {
            return;
        }

        $changed = false;
        foreach ($schema as &$field) {
            if (($field['name'] ?? '') !== 'p_source_code') {
                continue;
            }
            if ($rollback) {
                if (isset($field['options_source'])) {
                    unset($field['options_source']);
                    $changed = true;
                }
            } else {
                if (($field['options_source'] ?? '') !== 'report-customer-sources') {
                    $field['options_source'] = 'report-customer-sources';
                    $changed = true;
                }
            }
        }
        unset($field);

        if ($changed) {
            DB::table('report_definitions')
                ->where('id', $row->id)
                ->update([
                    'parameter_ui_schema' => json_encode($schema, JSON_UNESCAPED_UNICODE),
                    'updated_at' => now(),
                ]);
        }
    }
};
