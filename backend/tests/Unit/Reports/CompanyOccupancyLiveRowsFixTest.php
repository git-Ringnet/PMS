<?php

namespace Tests\Unit\Reports;

use PHPUnit\Framework\TestCase;

class CompanyOccupancyLiveRowsFixTest extends TestCase
{
    private function read(string $path): string
    {
        return (string) file_get_contents(dirname(__DIR__, 3).'/'.$path);
    }

    public function test_live_rows_follow_room_forecast_rules(): void
    {
        $migration = $this->read('database/migrations/2026_12_14_120000_fix_company_occupancy_live_rows_like_room_forecast.php');

        // Bill đã post cho hôm nay / tương lai được tính
        $this->assertStringContainsString('CREATE TEMPORARY TABLE tmp_co_live_bills AS', $migration);
        // Giá RM từng đêm chưa post, không có thì giá phòng
        $this->assertStringContainsString("COALESCE(ps.rm_amt, CASE WHEN UPPER(COALESCE(br.rate_code, '')) IN ('FOC', 'HU') THEN 0 ELSE COALESCE(br.rate, 0) END)", $migration);
        $this->assertStringContainsString('COALESCE(brs.is_posted, 0) = 0', $migration);
        // Phòng chưa xếp số vẫn được tính
        $this->assertStringContainsString('LEFT JOIN rooms r ON r.room_number = br.room_number', $migration);
        $this->assertStringContainsString("(br.room_number IS NULL OR br.room_number NOT LIKE '0%')", $migration);
        // Chi tiết công suất công ty có giường phụ / phụ thu / F&B / khác
        $this->assertStringContainsString('SUM(x.room_revenue), SUM(x.extra_bed), SUM(x.extra_rollaway), SUM(x.fb), SUM(x.other), SUM(x.original)', $migration);
    }

    public function test_snapshot_puts_standalone_breakfast_bill_into_other_revenue(): void
    {
        $service = $this->read('app/Services/NightAuditSnapshotService.php');

        $this->assertStringNotContainsString("} elseif (\$serviceCode === 'BF') {", $service);
    }

    public function test_old_company_occupancy_migrations_only_touch_current_connection(): void
    {
        foreach ([
            'database/migrations/2026_10_30_103000_update_company_occupancy_report.php',
            'database/migrations/2026_10_30_190000_update_company_occupancy_detail_report.php',
        ] as $path) {
            $migration = $this->read($path);
            $this->assertStringContainsString('$connections = [DB::getDefaultConnection()];', $migration, $path);
            $this->assertStringNotContainsString("'mysql_hkt1'", $migration, $path);
        }
    }
}
