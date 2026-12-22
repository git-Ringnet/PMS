<?php

namespace Tests\Unit\Reports;

use PHPUnit\Framework\TestCase;

class CompanyOccupancyDetailLiveNationalityTest extends TestCase
{
    public function test_live_nationality_comes_from_booking_guests_like_snapshot(): void
    {
        $root = dirname(__DIR__, 3);
        $migration = (string) file_get_contents($root.'/database/migrations/2026_12_18_130000_company_occupancy_detail_live_nationality.php');

        $this->assertStringContainsString("GROUP_CONCAT(DISTINCT NULLIF(g.nationality_code, '')", $migration);
        $this->assertStringContainsString('brg.status <> 3', $migration);
        $this->assertStringContainsString("->where('brg.status', '<>', 3)", (string) file_get_contents($root.'/app/Services/NightAuditSnapshotService.php'));
        // Chỉ sửa Chi tiết công suất công ty
        $this->assertStringNotContainsString("'rpt_company_occupancy' =>", $migration);
        $this->assertStringNotContainsString('rpt_company_occupancy_items', $migration);
    }
}
