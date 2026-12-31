<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ReportDefinition;
use App\Services\Reports\ReportExportService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CompanyAndSalespersonParityTest extends TestCase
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

    public function test_company_occupancy_past_date_fallback_ooo_and_real_nationality(): void
    {
        $db = $this->hktDb();

        $nonZeroRooms = (int) $db->table('rooms')
            ->whereRaw('COALESCE(is_internal, 0) = 0')
            ->where('room_number', 'not like', '0%')
            ->count();

        // Past date 2026-08-15 (no Night Audit snapshot in pms_hkt1) -> fallback must return posted bill + deduct auto-unlocked OOO 301
        $summaryPast = array_map(static fn ($r) => (array) $r, $db->select(
            'CALL rpt_company_occupancy(?, ?, ?, ?, ?, ?, ?, ?)',
            ['2026-08-15', '2026-08-15', '', '', '', '', 'none', 1]
        ));
        $detailPast = array_map(static fn ($r) => (array) $r, $db->select(
            'CALL rpt_company_occupancy_detail(?, ?, ?, ?, ?, ?, ?, ?)',
            ['2026-08-15', '2026-08-15', '', '', '', '', '', 1]
        ));

        $this->assertNotEmpty($summaryPast, 'Past date without snapshot must fall back to posted service_bills');
        $this->assertNotEmpty($detailPast);

        $sumRn = array_sum(array_column($summaryPast, 'RoomNight'));
        $detRn = array_sum(array_column($detailPast, 'RoomNight'));
        $sumRev = (float) array_sum(array_column($summaryPast, 'TotalRevenue'));
        $detRev = (float) array_sum(array_column($detailPast, 'TotalRevenue'));

        $this->assertSame($sumRn, $detRn);
        $this->assertEquals($sumRev, $detRev);
        $this->assertGreaterThanOrEqual(1200000.0, $sumRev);

        // RoomAvailable must deduct at least the 1 auto-unlocked OOO room (301)
        $roomAvail = (int) ($summaryPast[0]['TotalRoomAvailable'] ?? $summaryPast[0]['RoomAvailable'] ?? 0);
        $this->assertLessThan($nonZeroRooms, $roomAvail, 'Auto-unlocked OOO room lock on 2026-08-15 must be deducted from RoomAvailable');

        $uatPastDetail = collect($detailPast)->firstWhere('GuestName', 'UAT11_BK_PAST_FALLBACK');
        $this->assertNotNull($uatPastDetail);
        $this->assertSame('KOR', $uatPastDetail['Nationality'] ?? null, 'Nationality must reflect actual guest nationality (KOR), not hardcoded VNM');

        // System date 2026-08-30: FOC room + FRA nationality + Master === Detail
        $summarySys = array_map(static fn ($r) => (array) $r, $db->select(
            'CALL rpt_company_occupancy(?, ?, ?, ?, ?, ?, ?, ?)',
            ['2026-08-30', '2026-08-30', '', '', '', '', 'none', 1]
        ));
        $detailSys = array_map(static fn ($r) => (array) $r, $db->select(
            'CALL rpt_company_occupancy_detail(?, ?, ?, ?, ?, ?, ?, ?)',
            ['2026-08-30', '2026-08-30', '', '', '', '', '', 1]
        ));

        $this->assertSame(
            array_sum(array_column($summarySys, 'RoomNight')),
            array_sum(array_column($detailSys, 'RoomNight'))
        );
        $this->assertEquals(
            (float) array_sum(array_column($summarySys, 'TotalRevenue')),
            (float) array_sum(array_column($detailSys, 'TotalRevenue'))
        );

        $focRow = collect($detailSys)->firstWhere('GuestName', 'UAT11_BK_FOC_FRA');
        $this->assertNotNull($focRow);
        $this->assertSame('FRA', $focRow['Nationality'] ?? null);
        $this->assertEquals(0.0, (float) ($focRow['AverageRateOriginal'] ?? -1));
    }

    public function test_salesperson_revenue_menu_modes_tax_parity_and_two_sheet_xlsx(): void
    {
        $db = $this->hktDb();

        // 1. Unified single menu entry + hidden time filters
        $sumDef = $db->table('report_definitions')->where('code', 'SALESPERSON_REVENUE_SUMMARY')->first();
        $detDef = $db->table('report_definitions')->where('code', 'SALESPERSON_REVENUE_DETAIL')->first();
        $this->assertNotNull($sumDef);
        $this->assertNotNull($detDef);
        $this->assertSame('Báo cáo doanh thu theo người bán', $sumDef->name);
        $this->assertSame(1, (int) $sumDef->show_in_menu);
        $this->assertSame(1, (int) $sumDef->is_active);
        $this->assertSame(0, (int) $detDef->show_in_menu);
        $this->assertSame(1, (int) $detDef->is_active);

        foreach ([$sumDef, $detDef] as $def) {
            $schema = collect(json_decode((string) $def->parameter_ui_schema, true))->keyBy('name');
            foreach (['p_view_by_time', 'p_from_time', 'p_to_time'] as $hiddenParam) {
                $this->assertSame('hidden', $schema[$hiddenParam]['control'] ?? null);
            }
        }

        // 2. Mode 1 (ArrivalDate) vs Mode 2 (StayNight) on 2026-08-30: Master === Detail
        foreach ([1, 2] as $mode) {
            $sumRows = array_map(static fn ($r) => (array) $r, $db->select(
                'CALL rpt_salesperson_revenue_summary(?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                ['2026-08-30', '2026-08-30', $mode, '', '', '', 'SALESPERSON', 0, '00:00', '23:59']
            ));
            $detRows = array_map(static fn ($r) => (array) $r, $db->select(
                'CALL rpt_salesperson_revenue_detail(?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                ['2026-08-30', '2026-08-30', $mode, '', '', '', 'SALESPERSON', 0, '00:00', '23:59']
            ));

            $this->assertSame(
                (int) array_sum(array_column($sumRows, 'RoomNights')),
                (int) array_sum(array_column($detRows, 'RoomNights')),
                "Salesperson Mode {$mode} RoomNights Master must match Detail"
            );
            $this->assertEquals(
                (float) array_sum(array_column($sumRows, 'TotalRevenue')),
                (float) array_sum(array_column($detRows, 'TotalRevenue')),
                "Salesperson Mode {$mode} TotalRevenue Master must match Detail"
            );

            $sale2 = collect($sumRows)->firstWhere('SalesPersonCode', 'UAT11_SALE2');
            $this->assertNotNull($sale2, "UAT11_SALE2 must appear in Mode {$mode}");
            $this->assertSame($mode === 1 ? 2 : 1, (int) $sale2['RoomNights']);
            $this->assertEquals($mode === 1 ? 3000000.0 : 1500000.0, (float) $sale2['TotalRevenue']);
        }

        // 3. Past-date tax deduction: 1,200,000 - 88,888.89 = 1,111,111
        $pastSale = array_map(static fn ($r) => (array) $r, $db->select(
            'CALL rpt_salesperson_revenue_summary(?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            ['2026-08-15', '2026-08-15', 2, 'UAT11_SALE1', '', '', 'SALESPERSON', 0, '00:00', '23:59']
        ));
        $this->assertCount(1, $pastSale);
        $this->assertEquals(1200000.0, (float) $pastSale[0]['TotalRevenue']);
        $this->assertEquals(1111111.0, (float) $pastSale[0]['RevWithoutTax']);

        // 4. 2-sheet XLSX export (Tổng hợp 8 cols + Chi tiết 17 cols, no Spa/Showroom)
        $reportModel = ReportDefinition::on('mysql_hkt1')->with('templates')->where('code', 'SALESPERSON_REVENUE_SUMMARY')->firstOrFail();
        $tplModel = $reportModel->templates->firstOrFail();
        $sumRows = array_map(static fn ($r) => (array) $r, $db->select(
            'CALL rpt_salesperson_revenue_summary(?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            ['2026-08-30', '2026-08-30', 2, '', '', '', 'SALESPERSON', 0, '00:00', '23:59']
        ));
        $detRows = array_map(static fn ($r) => (array) $r, $db->select(
            'CALL rpt_salesperson_revenue_detail(?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            ['2026-08-30', '2026-08-30', 2, '', '', '', 'SALESPERSON', 0, '00:00', '23:59']
        ));

        $workbook = app(ReportExportService::class)->buildSalespersonTwoSheetWorkbook($tplModel, [
            'hotel' => ['name' => 'HKT Hotel', 'address' => 'Test'],
            'report' => ['code' => 'SALESPERSON_REVENUE_SUMMARY', 'name' => $sumDef->name, 'generated_at' => '30/08/2026'],
            'parameters' => ['p_from_date' => '2026-08-30', 'p_to_date' => '2026-08-30', 'p_filter_mode' => 2],
            'rows' => $sumRows,
            'detail_rows' => $detRows,
        ]);

        $this->assertSame(['Tổng hợp', 'Chi tiết'], $workbook->getSheetNames());
        $this->assertSame('H', $workbook->getSheet(0)->getHighestDataColumn());
        $this->assertSame('Q', $workbook->getSheet(1)->getHighestDataColumn());
    }
}
