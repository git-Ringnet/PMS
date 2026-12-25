<?php

namespace Tests\Unit\Reports;

use App\Services\DashboardOverviewService;
use Illuminate\Support\Collection;
use ReflectionClass;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Dòng 635: Top 5 công suất phòng của Dashboard khớp báo cáo Công suất công ty.
 */
class DashboardTopOccupancyTest extends TestCase
{
    private function invoke(string $method, mixed ...$arguments): mixed
    {
        $service = (new ReflectionClass(DashboardOverviewService::class))->newInstanceWithoutConstructor();

        return (new ReflectionMethod($service, $method))->invoke($service, ...$arguments);
    }

    private function night(int $bookingId, int $nights, string $company = 'A'): object
    {
        return (object) ['night_date' => '2026-09-04', 'booking_id' => $bookingId, 'company_name' => $company, 'room_nights' => $nights];
    }

    public function test_rate_is_room_nights_over_available_rooms(): void
    {
        $rows = $this->invoke('topGroups', collect([
            $this->night(1, 2, 'Saigontourist'),
            $this->night(2, 5, 'Vietravel'),
            $this->night(3, 3, 'Vietravel'),
        ]), 'company_name', 181);

        $this->assertSame([
            ['name' => 'Vietravel', 'room_nights' => 8, 'occupancy_rate' => 4.42],
            ['name' => 'Saigontourist', 'room_nights' => 2, 'occupancy_rate' => 1.1],
        ], $rows);
    }

    public function test_top_groups_keeps_five_rows_and_handles_no_capacity(): void
    {
        $nights = collect(range(1, 7))->map(fn ($i) => $this->night($i, $i, 'C'.$i));
        $rows = $this->invoke('topGroups', $nights, 'company_name', 0);

        $this->assertSame(['C7', 'C6', 'C5', 'C4', 'C3'], array_column($rows, 'name'));
        $this->assertEquals(0, $rows[0]['occupancy_rate']);
    }

    public function test_nationality_nights_follow_rooms_and_keep_the_report_total(): void
    {
        $room = fn (int $bookingId, ?string $code) => (object) ['night_date' => '2026-09-04', 'booking_id' => $bookingId, 'nationality_name' => $code];

        /** @var Collection $rows */
        $rows = $this->invoke(
            'nationalityNights',
            // Đăng ký 1: 3 đêm nhưng chỉ còn 2 phòng ở (1 phòng đã trả còn bill); đăng ký 2: không có khách.
            collect([$this->night(1, 3), $this->night(2, 1)]),
            collect([$room(1, 'KOR'), $room(1, 'VNM')]),
            collect([1 => 'KOR'])
        );

        $totals = $rows->groupBy('nationality_name')->map->sum('room_nights')->all();
        $this->assertEquals(['KOR' => 2, 'VNM' => 1, '' => 1], $totals);
        $this->assertSame(4, $rows->sum('room_nights'));
    }

    public function test_top_groups_supports_guest_source_field(): void
    {
        $sourceNight = fn (int $bookingId, int $nights, string $source) => (object) [
            'night_date' => '2026-09-05',
            'booking_id' => $bookingId,
            'source_name' => $source,
            'room_nights' => $nights,
        ];

        $rows = $this->invoke('topGroups', collect([
            $sourceNight(1, 2, 'Khách trực tiếp'),
            $sourceNight(2, 1, 'Booking.com'),
            $sourceNight(3, 1, 'Khách trực tiếp'),
        ]), 'source_name', 180);

        $this->assertSame([
            ['name' => 'Khách trực tiếp', 'room_nights' => 3, 'occupancy_rate' => 1.67],
            ['name' => 'Booking.com', 'room_nights' => 1, 'occupancy_rate' => 0.56],
        ], $rows);
    }
}
