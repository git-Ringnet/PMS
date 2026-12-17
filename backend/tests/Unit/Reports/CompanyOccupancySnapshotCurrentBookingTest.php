<?php

namespace Tests\Unit\Reports;

use PHPUnit\Framework\TestCase;

class CompanyOccupancySnapshotCurrentBookingTest extends TestCase
{
    public function test_snapshot_rows_use_current_booking_company_market_source_and_sale(): void
    {
        $migration = (string) file_get_contents(dirname(__DIR__, 3).'/database/migrations/2026_12_17_120000_company_occupancy_snapshot_use_current_booking_info.php');

        $this->assertStringContainsString('LEFT JOIN bookings b ON b.id = s0.booking_id', $migration);
        $this->assertStringContainsString('CASE WHEN b.id IS NULL THEN s0.market_id ELSE b.market_id END AS market_id', $migration);
        $this->assertStringContainsString('CASE WHEN b.id IS NULL THEN s0.source_id ELSE b.customer_source_id END AS source_id', $migration);
        $this->assertStringContainsString('CASE WHEN b.company_id IS NULL THEN s0.company_id ELSE b.company_id END AS company_id', $migration);
        $this->assertStringContainsString("COALESCE(NULLIF(b.sales_person, ''), b.created_by) END AS user_sale", $migration);
        // Doanh thu theo người bán dùng chung phần tính số -> sinh lại sau khi sửa Công suất công ty
        $this->assertStringContainsString('2026_12_17_110000_salesperson_revenue_like_company_occupancy.php', $migration);
        $this->assertStringContainsString("'     GROUP BY s.booking_id;'", str_replace('"', "'", $migration));
    }
}
