<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AccommodationDk13Dk14ParityTest extends TestCase
{
    private function hktDb()
    {
        $db = DB::connection('mysql_hkt1');
        try {
            $db->getPdo();
        } catch (\Throwable $e) {
            $this->markTestSkipped('MySQL pms_hkt1 not available: '.$e->getMessage());
        }

        return $db;
    }

    public function test_dk14_and_dk13_ui_schemas_use_date_range_controls(): void
    {
        $db = $this->hktDb();

        $dk14 = $db->table('report_definitions')->where('code', 'ACCOMMODATION_REGISTER_DK14')->first();
        $dk13 = $db->table('report_definitions')->where('code', 'ACCOMMODATION_REPORT_DK13')->first();

        $this->assertNotNull($dk14);
        $this->assertNotNull($dk13);

        $dk14Schema = collect(json_decode((string) $dk14->parameter_ui_schema, true))->keyBy('name');
        $this->assertSame('date-range', $dk14Schema['p_from_date']['control'] ?? null);
        $this->assertSame('p_to_date', $dk14Schema['p_from_date']['range_end_parameter'] ?? null);
        $this->assertSame('hidden', $dk14Schema['p_to_date']['control'] ?? null);

        $dk13Schema = collect(json_decode((string) $dk13->parameter_ui_schema, true))->keyBy('name');
        $this->assertSame('date-range', $dk13Schema['p_from_date']['control'] ?? null);
        $this->assertSame('p_to_date', $dk13Schema['p_from_date']['range_end_parameter'] ?? null);
        $this->assertSame('hidden', $dk13Schema['p_to_date']['control'] ?? null);
        $this->assertSame('date-range', $dk13Schema['p_from_compare_date']['control'] ?? null);
        $this->assertSame('p_to_compare_date', $dk13Schema['p_from_compare_date']['range_end_parameter'] ?? null);
        $this->assertSame('hidden', $dk13Schema['p_to_compare_date']['control'] ?? null);
    }

    public function test_dk14_and_dk13_parity_across_month_and_move_chain_dates(): void
    {
        $db = $this->hktDb();

        foreach ([
            ['2026-08-01', '2026-08-31'],
            ['2026-08-28', '2026-08-31'],
            ['2026-08-29', '2026-08-29'],
        ] as [$from, $to]) {
            $dk14Rows = $db->select('CALL rpt_accommodation_register_dk14(?, ?, ?, ?, ?, ?)', [$from, $to, 'ALL', 'ALL', '', 'ALL']);
            $dk13Rows = $db->select('CALL rpt_accommodation_report_dk13(?, ?, ?, ?, ?, ?)', [$from, $to, $from, $to, 0, 0]);

            $dk14Count = count($dk14Rows);
            $dk13Sum = 0;
            foreach ($dk13Rows as $r) {
                $r = (array) $r;
                $dk13Sum += (int) ($r['NumGuestCurrent'] ?? $r['TotalGuests'] ?? 0);
            }

            $this->assertSame(
                $dk14Count,
                $dk13Sum,
                "DK14 ({$dk14Count}) must equal DK13 sum ({$dk13Sum}) for {$from}..{$to}"
            );
        }

        // Verify 3-hop move guest (UAT11_Guest_Move3Hop) arrived 2026-08-28 -> NOT counted as new arrival on 2026-08-29
        $day29 = $db->select('CALL rpt_accommodation_register_dk14(?, ?, ?, ?, ?, ?)', ['2026-08-29', '2026-08-29', 'ALL', 'ALL', '', 'ALL']);
        $day29Names = array_map(static fn ($r) => (string) (((array) $r)['FullName'] ?? ((array) $r)['GuestName'] ?? ''), $day29);
        $this->assertNotContains('UAT11_Guest_Move3Hop', $day29Names, '3-hop room move guest must not appear as new arrival on move day');

        // Verify counted ONCE across full window 2026-08-28..2026-08-31
        $window = $db->select('CALL rpt_accommodation_register_dk14(?, ?, ?, ?, ?, ?)', ['2026-08-28', '2026-08-31', 'ALL', 'ALL', '', 'ALL']);
        $move3Matches = array_filter($window, static fn ($r) => (((array) $r)['FullName'] ?? ((array) $r)['GuestName'] ?? '') === 'UAT11_Guest_Move3Hop');
        $this->assertCount(1, $move3Matches, '3-hop room move guest must be counted exactly once across stay range');
    }
}
