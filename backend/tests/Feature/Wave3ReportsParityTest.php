<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Controllers\Api\ReportDefinitionController;
use App\Models\ReportDefinition;
use Illuminate\Support\Facades\DB;
use ReflectionMethod;
use Tests\TestCase;

class Wave3ReportsParityTest extends TestCase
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

    public function test_two_period_revenue_exposes_checkout_room_id_and_drilldown_markup(): void
    {
        $db = $this->hktDb();

        $rows = $db->select(
            'CALL rpt_two_period_revenue(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            ['2026-08-01', '2026-08-30', '', '', '', '', 'Ma', 'ASC', 0, 0, 1]
        );

        $uatRow = null;
        foreach ($rows as $row) {
            $row = (array) $row;
            if (($row['DescriptionServive'] ?? '') === 'UAT11_Room_Charge_Jul_Paid_Aug') {
                $uatRow = $row;
                break;
            }
        }

        $this->assertNotNull($uatRow, 'Seeded cross-month UAT11 bill must appear in rpt_two_period_revenue');
        $this->assertSame('UAT11_RM_2P', $uatRow['CheckoutRoomId'] ?? null);
        $this->assertSame($uatRow['RegisterID2'] ?? null, $uatRow['CheckoutBookingCode'] ?? null);
        $this->assertEquals(1500000.0, (float) ($uatRow['Amount'] ?? 0));

        // Verify template CSS & markBookingReferences checkout drilldown
        $tpl = $db->table('templates')->where('report', 'TWO_PERIOD_REVENUE_REFERENCE')->first();
        $this->assertNotNull($tpl);
        $this->assertStringContainsString('9.5px', (string) $tpl->css);

        $report = new ReportDefinition(['code' => 'TWO_PERIOD_REVENUE']);
        $controller = app(ReportDefinitionController::class);
        $method = new ReflectionMethod($controller, 'markBookingReferences');
        $method->setAccessible(true);
        $marked = (string) $method->invoke($controller, '<td>{{row.RegisterID2}}</td>', $report);

        $this->assertStringContainsString('data-pms-target="checkout"', $marked);
        $this->assertStringContainsString('data-pms-room="{{row.CheckoutRoomId}}"', $marked);
    }

    public function test_service_revenue_detail_handles_zero_guard_free_toggle_and_native_summary_table(): void
    {
        $db = $this->hktDb();

        // 1. Metadata p_view_free default synced to false + both tables native Designer type='table'
        $def = $db->table('report_definitions')->where('code', 'SERVICE_REVENUE_DETAIL')->first();
        $this->assertNotNull($def);
        $schema = collect(json_decode((string) $def->parameter_ui_schema, true))->keyBy('name');
        $this->assertFalse((bool) ($schema['p_view_free']['default'] ?? true));

        $tpl = $db->table('templates')->where('report', 'SERVICE_REVENUE_DETAIL_REFERENCE')->first();
        $this->assertNotNull($tpl);
        $json = json_decode((string) $tpl->content_json, true);
        $outletsBlock = collect($json['detail'] ?? [])->firstWhere('id', 'service_revenue_detail_outlets');
        $this->assertNotNull($outletsBlock);
        $this->assertSame('table', $outletsBlock['type'] ?? null);
        $this->assertSame('service_summary', $outletsBlock['dataSource'] ?? null);

        // 2. Live SP: p_view_free = 0 vs 1 + RentalRoomId1='0' guard resolves room '209'
        $noFree = array_map(static fn ($r) => (array) $r, $db->select(
            'CALL rpt_service_revenue_detail(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            ['2026-08-30', '2026-08-30', 0, '00:00', '23:59', '', '', '', '', 0, 0]
        ));
        $withFree = array_map(static fn ($r) => (array) $r, $db->select(
            'CALL rpt_service_revenue_detail(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            ['2026-08-30', '2026-08-30', 0, '00:00', '23:59', '', '', '', '', 1, 0]
        ));

        $paidRow = collect($noFree)->firstWhere('Description', 'UAT11_Dinner_Paid_TransferZero');
        $this->assertNotNull($paidRow, 'Paid UAT11 service bill must appear when p_view_free=0');
        $this->assertSame('209', (string) ($paidRow['Room'] ?? $paidRow['RoomNumber'] ?? ''), 'RentalRoomId1="0" must fall back cleanly to room 209');

        $freeInNoFree = collect($noFree)->firstWhere('Description', 'UAT11_Dinner_Free_Comp');
        $freeInWithFree = collect($withFree)->firstWhere('Description', 'UAT11_Dinner_Free_Comp');
        $this->assertNull($freeInNoFree, 'Free service bill must be excluded when p_view_free=0');
        $this->assertNotNull($freeInWithFree, 'Free service bill must be included when p_view_free=1');
        $this->assertEquals(300000.0, (float) ($freeInWithFree['Amount'] ?? 0));
    }

    public function test_due_out_rooms_applies_standard_checkout_time_fallback(): void
    {
        $db = $this->hktDb();

        $rows = array_map(static fn ($r) => (array) $r, $db->select(
            'CALL rpt_due_out_rooms(?, ?, ?, ?, ?, ?, ?, ?)',
            ['2026-08-30', '2026-08-30', null, null, null, null, null, 1]
        ));

        $uatRow = collect($rows)->firstWhere('GuestName', 'UAT11_Guest_DueOut');
        $this->assertNotNull($uatRow, 'Seeded UAT11 due-out room must appear on 2026-08-30');
        $this->assertSame('30/08/2026 - 12:00', $uatRow['DepartureDate'] ?? null);

        foreach ($rows as $row) {
            $dep = trim((string) ($row['DepartureDate'] ?? ''));
            $this->assertFalse(str_ends_with($dep, '-'), "DepartureDate '{$dep}' must never end with empty time");
        }
    }
}
