<?php

namespace Tests\Feature;

use App\Services\RoomManagementReportService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Quản lý phòng (sp_065 / sp_232 / sp_223): Thống kê phòng + Doanh thu (Total, MTD, YTD, cột so sánh).
 * Chạy trên MySQL: DB_CONNECTION=mysql DB_DATABASE=pms_hkt1 php vendor/bin/phpunit tests/Feature/RoomManagementReportTest.php
 */
class RoomManagementReportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('Cần MySQL/MariaDB.');
        }
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    private function bill(string $date, string $service, string $dept, float $amount, ?int $paymentId = null): void
    {
        static $seq = 9_000_000_000;
        $ma = DB::table('service_bills')->insertGetId([
            'Date' => $date.' 10:00:00', 'OpenTime' => '10:00', 'Guest' => 'TEST', 'DepartmentId' => $dept,
            'ServiceId' => $service, 'Username' => 'test', 'Amount' => $amount, 'PaymentId' => $paymentId,
        ]);
        DB::table('service_bill_details')->insert([
            'BillServiceId' => $ma, 'Ma' => ++$seq, 'DepartmentId' => $dept, 'ServiceId' => $service,
            'Amount' => $amount, 'OriginalRate' => $amount * 0.8, 'TaxAmount' => $amount * 0.1,
        ]);
    }

    public function test_revenue_total_mtd_ytd_and_compare_column(): void
    {
        // Kỳ xem 10-12/03/2031; cùng kỳ năm trước 10-12/03/2030; 05/03/2031 (trong MTD), 05/01/2031 (trong YTD).
        foreach (['2031-03-10' => 1_000_000, '2031-03-11' => 2_000_000, '2031-03-12' => 3_000_000] as $d => $a) {
            $this->bill($d, 'RM', 'FO', $a);
        }
        $this->bill('2031-03-11', 'MB', 'HK', 100_000);
        $this->bill('2031-03-05', 'RM', 'FO', 400_000);
        $this->bill('2031-01-05', 'RM', 'FO', 50_000);
        foreach (['2030-03-10', '2030-03-11', '2030-03-12'] as $d) {
            $this->bill($d, 'RM', 'FO', 500_000);
        }

        $r = app(RoomManagementReportService::class)->revenue('2031-03-10', '2031-03-12', false, '2030-03-10', '2030-03-12');
        $rows = array_column($r['rows'], null, 'key');

        $this->assertSame(['2031-03-10', '2031-03-11', '2031-03-12'], $r['days']);
        $this->assertSame('2031-03-01', $r['mtd_from']);
        $this->assertSame('2031-01-01', $r['ytd_from']);
        $this->assertSame(['from' => '2030-03-10', 'to' => '2030-03-12'], $r['compare']);

        $room = $rows['FO-01'];
        $this->assertEquals(6_000_000, $room['total']);          // Total = tổng các ngày xem
        $this->assertEquals(6_400_000, $room['mtd']);            // + 05/03
        $this->assertEquals(6_450_000, $room['ytd']);            // + 05/01
        $this->assertEquals(1_500_000, $room['compare']);        // SUM khoảng so sánh
        $this->assertEquals(2_000_000, $room['values']['2031-03-11']);

        $this->assertEquals(100_000, $rows['HK-01']['total']);
        $this->assertEquals(6_000_000, $rows['FO-SUM']['total']); // nhóm = tổng các dòng con
        $this->assertEquals(100_000, $rows['HK-SUM']['total']);
        $this->assertEquals(6_100_000, $rows['TOTAL']['total']);
        $this->assertEquals(0, $rows['MC-SUM']['total']);

        $noCompare = app(RoomManagementReportService::class)->revenue('2031-03-10', '2031-03-12');
        $this->assertNull($noCompare['compare']);
        $this->assertArrayNotHasKey('compare', $noCompare['rows'][0]);
    }

    public function test_revenue_not_tax_uses_original_rate(): void
    {
        $this->bill('2031-04-10', 'RM', 'FO', 1_000_000);
        $r = app(RoomManagementReportService::class)->revenue('2031-04-10', '2031-04-10', true);
        $this->assertEquals(800_000, array_column($r['rows'], null, 'key')['FO-01']['total']);
    }

    public function test_statistics_total_column_sums_counts_and_recomputes_ratios(): void
    {
        $r = app(RoomManagementReportService::class)->statistics('2026-08-30', '2026-09-05');
        $rows = array_column($r['rows'], null, 'key');
        $this->assertCount(7, $r['days']);
        $this->assertCount(31, $r['rows']);

        foreach (['occupied', 'hu', 'comp', 'arrival_room', 'departure_room', 'room_revenue', 'ooo', 'oos'] as $key) {
            $this->assertEquals(array_sum($rows[$key]['values']), $rows[$key]['total'], $key);
        }

        $t = fn (string $k) => $rows[$k]['total'];
        $this->assertEquals($t('total_room') - $t('ooo'), $t('available'));
        $this->assertEquals($t('occupied') - $t('hu'), $t('occupied_wo_hu'));
        $this->assertEquals($t('occupied') - $t('hu') - $t('comp'), $t('occupied_wo_hu_comp'));
        $this->assertEquals(round($t('occupied') / $t('available') * 100, 2), $t('occ_pct'));
        $this->assertEquals(round($t('room_revenue') / $t('occupied_wo_hu'), 0), $t('arr_wo_hu'));
        $this->assertEquals($t('available') - $t('occupied'), $t('vacant'));
    }

    public function test_range_over_limit_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        app(RoomManagementReportService::class)->statistics('2026-01-01', '2026-12-31');
    }
}
