<?php

namespace Tests\Unit\Reports;

use PHPUnit\Framework\TestCase;

/**
 * Migration 2026_12_24_120000: doanh thu Công suất công ty / Chi tiết theo thông số Revenue như Dự đoán bán phòng.
 * Kiểm tra trên nội dung store đang chạy (21/12 + 23/12): mỗi chỗ sửa khớp đúng 1 lần, rollback trả về y nguyên.
 */
class CompanyOccupancyRevenueFollowsConfigTest extends TestCase
{
    private const FILE = '2026_12_24_120000_company_occupancy_revenue_follows_revenue_config.php';

    private function dir(): string
    {
        return dirname(__DIR__, 3).'/database/migrations/';
    }

    private function patchesOf(string $file): array
    {
        $migration = require $this->dir().$file;

        return (fn () => $this->patches())->call($migration);
    }

    private function apply(string $sql, array $replacements, bool $rollback): string
    {
        foreach ($replacements as $index => [$before, $after]) {
            [$from, $to] = $rollback ? [$after, $before] : [$before, $after];
            $from = str_replace("\r\n", "\n", $from);
            $to = str_replace("\r\n", "\n", $to);
            $this->assertSame(1, substr_count($sql, $from), "Chỗ sửa #{$index} phải khớp đúng 1 lần");
            $this->assertStringNotContainsString($to, $sql, "Chỗ sửa #{$index} chưa được áp");
            $sql = str_replace($from, $to, $sql);
        }

        return $sql;
    }

    /** @return array<string, string> */
    private function currentProcedures(): array
    {
        $base = require $this->dir().'2026_12_21_120000_fix_company_occupancy_and_salesperson_revenue.php';
        $patches = $this->patchesOf('2026_12_23_100000_company_occupancy_reapply_adults_only_and_user_filter.php');
        $sql = [
            'rpt_company_occupancy' => (fn () => $this->companyOccupancyProcedureUp())->call($base),
            'rpt_company_occupancy_detail' => (fn () => $this->companyOccupancyDetailProcedureUp())->call($base),
        ];
        foreach ($sql as $name => $text) {
            $sql[$name] = $this->apply(str_replace("\r\n", "\n", trim($text)), $patches[$name], false);
        }

        return $sql;
    }

    public function test_patches_apply_once_and_roll_back_cleanly(): void
    {
        $patches = $this->patchesOf(self::FILE);
        $this->assertSame(['rpt_company_occupancy', 'rpt_company_occupancy_detail'], array_keys($patches));

        foreach ($this->currentProcedures() as $name => $sql) {
            $patched = $this->apply($sql, $patches[$name], false);

            // Ngày cũ tính từ bill, không cộng thêm dòng đã chụp lúc Sang ngày
            $this->assertStringNotContainsString('night_audit_company_occupancy_snapshots', $patched);
            // Doanh thu chỉ gồm dịch vụ trong Revenue, EB cũng vậy
            $this->assertStringNotContainsString('is_room =', $patched);
            $this->assertStringContainsString("CASE WHEN y.is_rev = 1 AND y.service_code = 'EB' THEN y.amount ELSE 0 END", $patched);
            $this->assertStringContainsString("CASE WHEN FIND_IN_SET('EB', v_live_rev_codes) > 0 THEN e.eb_part * e.eb_price ELSE 0 END", $patched);
            // "Chưa post" giống rpt_room_forecast
            $this->assertStringContainsString('brs.service_bill_id IS NULL AND brs.posted_at IS NULL', $patched);
            $this->assertStringNotContainsString('is_posted', $patched);

            $this->assertSame($sql, $this->apply($patched, $patches[$name], true), $name.' rollback phải trả về store trước đó');
        }
    }
}
