<?php

namespace Tests\Unit\Reports;

use PHPUnit\Framework\TestCase;

/**
 * Migration 2026_12_23_100000 áp lại 2 bản sửa 18/12 lên store do migration 21/12 tạo lại.
 * Kiểm tra trên đúng nội dung store của 21/12: mỗi chỗ sửa khớp đúng 1 lần, rollback trả về y nguyên.
 */
class CompanyOccupancyReapplyAdultsOnlyTest extends TestCase
{
    private function migrationsDir(): string
    {
        return dirname(__DIR__, 3).'/database/migrations/';
    }

    /** @return array<string, string> */
    private function proceduresFrom21Dec(): array
    {
        $migration = require $this->migrationsDir().'2026_12_21_120000_fix_company_occupancy_and_salesperson_revenue.php';

        return [
            'rpt_company_occupancy' => (fn () => $this->companyOccupancyProcedureUp())->call($migration),
            'rpt_company_occupancy_detail' => (fn () => $this->companyOccupancyDetailProcedureUp())->call($migration),
        ];
    }

    /** @return array<string, array<int, array{0: string, 1: string}>> */
    private function patches(): array
    {
        $migration = require $this->migrationsDir().'2026_12_23_100000_company_occupancy_reapply_adults_only_and_user_filter.php';

        return (fn () => $this->patches())->call($migration);
    }

    private function apply(string $sql, array $replacements, bool $rollback): string
    {
        foreach ($replacements as $index => [$before, $after]) {
            [$from, $to] = $rollback ? [$after, $before] : [$before, $after];
            $this->assertSame(1, substr_count($sql, $from), "Chỗ sửa #{$index} phải khớp đúng 1 lần");
            $this->assertStringNotContainsString($to, $sql, "Chỗ sửa #{$index} chưa được áp");
            $sql = str_replace($from, $to, $sql);
        }

        return $sql;
    }

    public function test_patches_apply_once_on_21_dec_procedures_and_roll_back_cleanly(): void
    {
        $patches = $this->patches();

        foreach ($this->proceduresFrom21Dec() as $name => $sql) {
            $sql = str_replace("\r\n", "\n", trim($sql));
            $patched = $this->apply($sql, $patches[$name], false);

            // Số khách chỉ người lớn, trẻ em (gồm em bé) để riêng; lọc người dùng giống ngày đã chốt
            $this->assertStringContainsString('s0.adult_qty AS guest_qty', $patched);
            $this->assertStringContainsString('s0.adult_night AS guest_night', $patched);
            $this->assertStringContainsString('COALESCE(rnb.adult, br.adults, 0) AS guests,', $patched);
            $this->assertStringContainsString('COALESCE(rnb.child, br.children_qty, 0) + COALESCE(br.babies, 0) AS child_guests,', $patched);
            $this->assertStringContainsString("COALESCE(NULLIF(b.sales_person, ''), b.created_by) COLLATE utf8mb4_unicode_ci = p_user_sale)", $patched);
            $this->assertStringNotContainsString('OR b.created_by COLLATE utf8mb4_unicode_ci = p_user_sale', $patched);
            // Giữ các sửa của 21/12
            $this->assertStringContainsString('has_rnb', $patched);
            $this->assertStringContainsString('COALESCE(br.CheckoutDate, br.departure_date) > cal.activity_date', $patched);

            $this->assertSame($sql, $this->apply($patched, $patches[$name], true), $name.' rollback phải trả về store 21/12');
        }

        $summary = $this->apply(str_replace("\r\n", "\n", trim($this->proceduresFrom21Dec()['rpt_company_occupancy'])), $patches['rpt_company_occupancy'], false);
        $this->assertStringContainsString('GuestQty, GuestNight, ChildQty, ChildNight,', $summary);
        $detail = $this->apply(str_replace("\r\n", "\n", trim($this->proceduresFrom21Dec()['rpt_company_occupancy_detail'])), $patches['rpt_company_occupancy_detail'], false);
        $this->assertStringContainsString("ChildSurchargeRevenue,\n           ChildNight\n", $detail);
    }

    public function test_only_touches_the_two_company_occupancy_reports(): void
    {
        $this->assertSame(['rpt_company_occupancy', 'rpt_company_occupancy_detail'], array_keys($this->patches()));
        $source = (string) file_get_contents($this->migrationsDir().'2026_12_23_100000_company_occupancy_reapply_adults_only_and_user_filter.php');
        $this->assertStringNotContainsString('rpt_company_occupancy_items', str_replace('không sinh lại rpt_company_occupancy_items', '', $source));
    }
}
