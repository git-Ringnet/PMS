<?php

namespace Tests\Unit\Reports;

use App\Services\Reports\CompanyOccupancyDataAdapter;
use PHPUnit\Framework\TestCase;

class CompanyOccupancyDataAdapterTest extends TestCase
{
    public function test_computes_occupancy_rates_and_adrs_correctly(): void
    {
        $adapter = new CompanyOccupancyDataAdapter();
        $result = $adapter->adapt([
            'rows' => [
                [
                    'CompanyCode' => 'COMP01',
                    'CompanyName' => 'Cong ty A',
                    'TotalRoomAvailable' => 200,
                    'RoomNight' => 50,
                    'RoomRevenue' => 50000000,
                    'OriginalTotal' => 50000000,
                    'RackRevenue' => 60000000,
                    'Foc' => 5,
                    'Hu' => 5,
                ],
                [
                    'CompanyCode' => 'COMP02',
                    'CompanyName' => 'Cong ty B',
                    'TotalRoomAvailable' => 200,
                    'RoomNight' => 30,
                    'RoomRevenue' => 30000000,
                    'OriginalTotal' => 30000000,
                    'RackRevenue' => 35000000,
                    'Foc' => 0,
                    'Hu' => 0,
                ],
            ],
            'parameters' => [
                'p_group_by' => 'COMPANY',
            ],
            'aggregate' => [
                'rows' => [],
            ],
        ]);

        // Total room nights: 80 / 200 = 40.0%
        $this->assertSame(40.0, $result['aggregate']['rows']['summary_occupancy']);
        // Actual ADR (excluding HU nights per e479eff3): 80,000,000 / (80 - 5) = 1,066,667
        $this->assertEquals(1066667, $result['aggregate']['rows']['summary_actual_adr']);
        // Paid nights: 80 - 10 = 70. Rack ADR: 80,000,000 / 70 = 1,142,857
        $this->assertEquals(1142857, $result['aggregate']['rows']['summary_rack_adr']);
        // Not grouped when p_group_by is COMPANY
        $this->assertSame('0', $result['parameters']['p_is_grouped']);
    }

    public function test_sets_grouped_flag_when_group_by_is_not_none_or_company(): void
    {
        $adapter = new CompanyOccupancyDataAdapter();
        $result = $adapter->adapt([
            'rows' => [
                [
                    'CompanyCode' => 'COMP01',
                    'TotalRoomAvailable' => 100,
                    'RoomNight' => 10,
                    'RoomRevenue' => 10000000,
                    'RackRevenue' => 10000000,
                    'Foc' => 0,
                    'Hu' => 0,
                ],
            ],
            'parameters' => [
                'p_group_by' => 'DAY_MARKET',
            ],
            'aggregate' => [
                'rows' => [],
            ],
        ]);

        $this->assertSame('1', $result['parameters']['p_is_grouped']);
        $this->assertSame(10.0, $result['aggregate']['rows']['summary_occupancy']);
    }

    public function test_handles_empty_rows_safely(): void
    {
        $adapter = new CompanyOccupancyDataAdapter();
        $result = $adapter->adapt([
            'rows' => [],
            'parameters' => [
                'p_group_by' => 'COMPANY',
            ],
            'aggregate' => [
                'rows' => [],
            ],
        ]);

        $this->assertSame(0, $result['aggregate']['rows']['summary_occupancy']);
        $this->assertSame(0, $result['aggregate']['rows']['summary_actual_adr']);
        $this->assertSame(0, $result['aggregate']['rows']['summary_rack_adr']);
        $this->assertSame('0', $result['parameters']['p_is_grouped']);
    }

    public function test_exposes_legacy_rm_eb_er_columns_without_changing_other_reports(): void
    {
        $adapter = new CompanyOccupancyDataAdapter();
        $result = $adapter->adapt([
            'rows' => [[
                'RoomNight' => 1,
                'RmRevenue' => 1000000,
                'ExtraBedRevenue' => 150000,
                'ExtraRollawayRevenue' => 50000,
                'FbRevenue' => 0,
                'OtherRevenue' => 0,
                'TotalRoomAvailable' => 10,
            ]],
            'parameters' => ['p_group_by' => 'date'],
            'aggregate' => ['rows' => []],
            'fields' => [],
        ]);

        $this->assertSame(1000000.0, $result['rows'][0]['RmRevenue']);
        $this->assertSame(1200000.0, $result['rows'][0]['Revenue']);
        $this->assertEquals(1200000, $result['aggregate']['rows']['summary_actual_adr']);
        $this->assertSame('1', $result['parameters']['p_is_grouped']);
        $this->assertContains('Revenue', array_column($result['fields'], 'name'));

        // When procedure already provides RoomRevenue (including EB/ER), do not double-count.
        $noDoubleCount = $adapter->adapt([
            'rows' => [[
                'RoomNight' => 1,
                'RoomRevenue' => 1000000,
                'ExtraBedRevenue' => 150000,
                'ExtraRollawayRevenue' => 50000,
                'FbRevenue' => 0,
                'OtherRevenue' => 0,
                'TotalRoomAvailable' => 10,
            ]],
            'parameters' => ['p_group_by' => 'date'],
            'aggregate' => ['rows' => []],
            'fields' => [],
        ]);

        $this->assertSame(1000000.0, $noDoubleCount['rows'][0]['Revenue']);
        $this->assertEquals(1000000, $noDoubleCount['aggregate']['rows']['summary_actual_adr']);
    }

    public function test_uses_legacy_total_by_date_and_original_total_for_summary_adrs(): void
    {
        $adapter = new CompanyOccupancyDataAdapter();
        $result = $adapter->adapt([
            'rows' => [[
                'RoomNight' => 97,
                'Foc' => 5,
                'Hu' => 9,
                'RoomRevenue' => 61337000,
                'ExtraBedRevenue' => 1000000,
                'TotalByDate' => 59737000,
                'OriginalTotal' => 59737000,
                'TotalRoomAvailable' => 180,
            ]],
            'parameters' => ['p_group_by' => 'none'],
            'aggregate' => ['rows' => []],
            'fields' => [],
        ]);

        // Actual ADR excludes HU nights (97 - 9 = 88) per e479eff3: 59,737,000 / 88 = 678,830
        $this->assertSame(678830.0, $result['aggregate']['rows']['summary_actual_adr']);
        $this->assertSame(719723.0, $result['aggregate']['rows']['summary_rack_adr']);
    }

    public function test_company_code_drills_into_detail_report_for_that_company(): void
    {
        $result = (new CompanyOccupancyDataAdapter())->adapt([
            'rows' => [
                ['CompanyCode' => 'CTY0002', 'GroupHeaderId' => '__none__', 'RoomNight' => 2, 'TotalRoomAvailable' => 10],
                ['CompanyCode' => 'CTY0003', 'GroupHeaderId' => '2026-09-02|M:GIT', 'RoomNight' => 1, 'TotalRoomAvailable' => 10],
                ['CompanyCode' => 'WALKIN', 'GroupHeaderId' => '__none__', 'RoomNight' => 1, 'TotalRoomAvailable' => 10],
            ],
            'parameters' => ['p_from_date' => '2026-09-01', 'p_to_date' => '2026-09-07', 'p_user_sale' => 'admin', 'p_group_by' => 'none'],
            'aggregate' => ['rows' => []],
            'fields' => [],
        ]);

        $drill = json_decode(html_entity_decode($result['rows'][0]['CompanyDrill'], ENT_QUOTES, 'UTF-8'), true);
        $this->assertSame('COMPANY_OCCUPANCY_DETAIL', $drill['report']);
        $this->assertSame('CTY0002', $drill['parameters']['p_company']);
        $this->assertSame('2026-09-01', $drill['parameters']['p_from_date']);
        $this->assertSame('2026-09-07', $drill['parameters']['p_to_date']);
        $this->assertSame('admin', $drill['parameters']['p_user_sale']);

        $grouped = json_decode(html_entity_decode($result['rows'][1]['CompanyDrill'], ENT_QUOTES, 'UTF-8'), true);
        $this->assertSame('2026-09-02', $grouped['parameters']['p_from_date']);
        $this->assertSame('2026-09-02', $grouped['parameters']['p_to_date']);
        $this->assertSame('GIT', $grouped['parameters']['p_segment']);

        $this->assertSame('', $result['rows'][2]['CompanyDrill']);
        $this->assertStringNotContainsString('"', $result['rows'][0]['CompanyDrill']);
    }
}
