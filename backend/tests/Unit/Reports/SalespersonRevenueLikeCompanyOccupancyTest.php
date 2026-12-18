<?php

namespace Tests\Unit\Reports;

use PHPUnit\Framework\TestCase;

class SalespersonRevenueLikeCompanyOccupancyTest extends TestCase
{
    private function migration(): object
    {
        return require dirname(__DIR__, 3).'/database/migrations/2026_12_17_110000_salesperson_revenue_like_company_occupancy.php';
    }

    public function test_items_procedure_is_the_company_occupancy_day_rows(): void
    {
        $definition = "CREATE DEFINER=`root`@`localhost` PROCEDURE `rpt_company_occupancy`(\n    IN p_from_date DATE\n)\nBEGIN\n"
            ."    INSERT INTO tmp_company_occ_items SELECT 1;\n"
            ."    DROP TEMPORARY TABLE IF EXISTS tmp_company_occ_days;\n    CREATE TEMPORARY TABLE tmp_company_occ_days AS SELECT 1;\n"
            ."    SELECT * FROM tmp_company_occ_days;\n    DROP TEMPORARY TABLE IF EXISTS tmp_company_occ_days;\nEND";

        $items = $this->migration()::itemsProcedure($definition);

        $this->assertStringStartsWith('CREATE PROCEDURE `rpt_company_occupancy_items`(', $items);
        $this->assertStringContainsString('INSERT INTO tmp_company_occ_items SELECT 1;', $items);
        $this->assertStringNotContainsString('tmp_company_occ_days', $items);
        $this->assertStringEndsWith("\nEND", $items);
    }

    public function test_salesperson_reports_group_company_occupancy_rows_by_sales_person(): void
    {
        $migration = $this->migration();

        foreach ([true, false] as $summary) {
            $sql = $migration::salespersonProcedure('x', $summary);
            $this->assertStringContainsString("CALL rpt_company_occupancy_items(v_from, v_to, '', p_company_id, p_market_segment, '', 'none', 1);", $sql);
            // Theo ngày đến: đăng ký có ngày đến trong kỳ, lấy cả kỳ lưu trú
            $this->assertStringContainsString('CALL rpt_company_occupancy_items(v_stay_from, v_stay_to,', $sql);
            $this->assertStringContainsString('FROM tmp_company_occ_items i', $sql);
            // Doanh thu phòng = tiền phòng + giường phụ + phụ thu như cột Doanh thu phòng của Công suất công ty
            $this->assertStringContainsString('SUM(i.RoomRevenue + i.ExtraBedRevenue + i.ExtraRollawayRevenue) AS RoomRevenue', $sql);
        }
    }
}
