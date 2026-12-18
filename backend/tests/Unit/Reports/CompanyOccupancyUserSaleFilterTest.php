<?php

namespace Tests\Unit\Reports;

use PHPUnit\Framework\TestCase;

class CompanyOccupancyUserSaleFilterTest extends TestCase
{
    public function test_live_user_filter_uses_sales_person_then_creator_like_snapshot(): void
    {
        $migration = (string) file_get_contents(dirname(__DIR__, 3).'/database/migrations/2026_12_18_100000_company_occupancy_user_sale_filter_like_snapshot.php');

        $this->assertStringContainsString('OR b.created_by COLLATE utf8mb4_unicode_ci = p_user_sale)', $migration);
        $this->assertStringContainsString("OR COALESCE(NULLIF(b.sales_person, ''), b.created_by) COLLATE utf8mb4_unicode_ci = p_user_sale)", $migration);
        $this->assertStringContainsString("'rpt_company_occupancy_detail'", $migration);
        // Chỉ sửa Công suất công ty / Chi tiết, không đụng Doanh thu theo người bán
        $this->assertStringNotContainsString('rpt_company_occupancy_items', str_replace('không sinh lại rpt_company_occupancy_items', '', $migration));
    }
}
