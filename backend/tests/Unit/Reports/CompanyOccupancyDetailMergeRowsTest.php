<?php

namespace Tests\Unit\Reports;

use PHPUnit\Framework\TestCase;

class CompanyOccupancyDetailMergeRowsTest extends TestCase
{
    private function migration(): string
    {
        return (string) file_get_contents(dirname(__DIR__, 3).'/database/migrations/2026_12_17_100000_merge_company_occupancy_detail_rows.php');
    }

    public function test_detail_has_one_row_per_booking(): void
    {
        // Số chụp ngày cũ + phần hôm nay / tương lai gộp lại theo booking
        $this->assertStringContainsString('GROUP BY d.BookingId, d.CompanyCode', $this->migration());
    }

    public function test_nights_and_rooms_follow_each_room_dates(): void
    {
        $migration = $this->migration();

        // Theo ngày đến - ngày đi của từng phòng (late check-in dời ngày đến phòng), như hệ thống cũ sp_078
        $this->assertStringContainsString('DATEDIFF(LEAST(COALESCE(br.CheckoutDate, br.departure_date), DATE_ADD(v_to, INTERVAL 1 DAY)), GREATEST(br.arrival_date, v_from))', $migration);
        $this->assertStringContainsString('br.status NOT IN (3, 100)', $migration);
        $this->assertStringContainsString('n ON n.booking_id = d.BookingId', $migration);
    }
}
