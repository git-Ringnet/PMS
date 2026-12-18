<?php

namespace Tests\Unit\Reports;

use PHPUnit\Framework\TestCase;

class CompanyOccupancyGuestAdultsOnlyTest extends TestCase
{
    public function test_guest_counts_adults_only_and_children_kept_in_separate_column(): void
    {
        $migration = (string) file_get_contents(dirname(__DIR__, 3).'/database/migrations/2026_12_18_110000_company_occupancy_guest_adults_only_child_column.php');

        // Số chụp: SL Khách / Đêm khách đọc cột người lớn, trẻ em (gồm em bé) để riêng
        $this->assertStringContainsString('s0.adult_qty AS guest_qty', $migration);
        $this->assertStringContainsString('s0.adult_night AS guest_night', $migration);
        // Hôm nay / tương lai: người lớn; trẻ em + em bé vào cột riêng
        $this->assertStringContainsString('COALESCE(rnb.adult, br.adults, 0) AS guests,', $migration);
        $this->assertStringContainsString('COALESCE(rnb.child, br.children_qty, 0) + COALESCE(br.babies, 0) AS child_guests,', $migration);
        $this->assertStringContainsString('GuestQty, GuestNight, ChildQty, ChildNight,', $migration);
        $this->assertStringContainsString('ChildSurchargeRevenue,\n           ChildNight\n', $migration);
        // Chỉ 2 báo cáo này, không sinh lại thủ tục của Doanh thu theo người bán
        $this->assertStringNotContainsString('itemsProcedure', $migration);
    }

    public function test_night_audit_snapshot_stores_adult_and_child_split(): void
    {
        $service = (string) file_get_contents(dirname(__DIR__, 3).'/app/Services/NightAuditSnapshotService.php');

        $this->assertStringContainsString("\$group['adult_night'] += (int) (\$bill->rnb_adult ?? \$bill->booking_room_adults ?? 0);", $service);
        $this->assertStringContainsString("(int) (\$bill->booking_room_babies ?? 0);", $service);
        $this->assertStringContainsString("'child_qty' => 0,", $service);
    }
}
