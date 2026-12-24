<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Dòng 625, 630, 631: Dự đoán bán phòng, Công suất công ty, Chi tiết công suất công ty phải ra cùng doanh thu với mọi
 * cách khai báo Revenue / RevenueER, cả ngày cũ (từ bill) lẫn ngày tới (tiền dự kiến).
 */
class CompanyOccupancyRevenueMatchesForecastTest extends TestCase
{
    private const PAST = '2026-08-20';

    private const FUTURE = '2031-01-15';

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('MySQL driver required for stored procedure test.');
        }
        DB::beginTransaction();
        // Dự đoán bán phòng không lấy ngày trước OperationDate
        $this->config('OperationDate', '2026-01-01');
        // Chỉ giữ dữ liệu của test ở 2 ngày kiểm tra
        DB::table('service_bills')->whereDate('Date', self::PAST)->delete();
        DB::table('booking_rooms')->where('departure_date', '>', '2030-01-01')->update(['arrival_date' => '2026-09-01', 'departure_date' => '2026-09-02', 'CheckoutDate' => null]);
    }

    protected function tearDown(): void
    {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    /** Revenue, RevenueER, doanh thu ngày cũ, Khác ngày cũ, doanh thu ngày tới, Khác ngày tới. */
    public static function configurations(): array
    {
        return [
            'RM (mẫu Navy)' => ['RM', 'CN', 1300000, 320000, 900000, 320000],
            'RM, EB, KC (mẫu DTX)' => ['RM,EB,KC', 'KC', 1550000, 70000, 1150000, 70000],
            'Có dịch vụ ngoài RevenueER' => ['RM,EB,LO,KC', 'CN', 1620000, 0, 1220000, 0],
            'RevenueER không nằm trong Revenue' => ['RM', 'KC,LO', 1300000, 320000, 900000, 320000],
        ];
    }

    #[DataProvider('configurations')]
    public function test_three_reports_share_the_same_room_revenue(string $revenue, string $er, int $past, int $pastOther, int $future, int $futureOther): void
    {
        $this->config('Revenue', $revenue);
        $this->config('RevenueER', $er);
        [$stay, $noShow] = $this->rooms(2);

        $this->stay($stay, self::PAST, 1);
        $this->stay($noShow, self::PAST, 25);
        $this->bill('RM', 1000000, $stay, self::PAST, true);
        $this->bill('EB', 50000, $stay, self::PAST);
        $this->bill('KC', 200000, $stay, self::PAST);
        $this->bill('LO', 70000, $stay, self::PAST);
        $this->bill('RM', 300000, $noShow, self::PAST);   // phạt không đến: có doanh thu, không có đêm phòng
        $this->staleSnapshot(self::PAST);                 // số chụp lúc Sang ngày không được thay số từ bill

        $this->assertRevenue(self::PAST, $past, $pastOther);

        $this->stay($stay, self::FUTURE, 1);
        foreach (['EB' => 50000, 'KC' => 200000, 'LO' => 70000] as $code => $amount) {
            $this->expected($code, $amount, $stay, self::FUTURE);
        }

        $this->assertRevenue(self::FUTURE, $future, $futureOther);
    }

    /** Server HKT1 khai EB ở cả Revenue lẫn RevenueER: "DT phòng khác" từng ra 2.400.000 trong khi giường phụ chỉ 1.200.000. */
    public function test_extra_bed_declared_in_both_configs_is_counted_once_in_other_room_revenue(): void
    {
        $this->config('Revenue', 'RM,EB,KC');
        $this->config('RevenueER', 'EB,KC');
        [$room] = $this->rooms(1);
        $this->stay($room, self::PAST, 1);
        $this->bill('RM', 1000000, $room, self::PAST, true);
        $this->bill('EB', 50000, $room, self::PAST);
        $this->bill('KC', 200000, $room, self::PAST);
        $this->assertColumnsAddUp(self::PAST, 250000, 1250000);

        $this->stay($room, self::FUTURE, 1);
        $this->expected('EB', 50000, $room, self::FUTURE);
        $this->expected('KC', 200000, $room, self::FUTURE);
        $this->assertColumnsAddUp(self::FUTURE, 250000, 1150000);
    }

    public function test_moved_room_bill_stays_with_the_original_room_and_company(): void
    {
        $this->config('Revenue', 'RM');
        $this->config('RevenueER', 'CN');
        [$origin, $receiver] = $this->rooms(2);
        foreach ([$origin, $receiver] as $room) {
            $this->stay($room, self::FUTURE, 1);
        }
        // Bill 700.000 của phòng gốc đã chuyển sang phòng của đăng ký khác; phòng nhận chưa post, giá 900.000
        $this->bill('RM', 700000, $origin, self::FUTURE, true, $receiver);

        $detail = collect(DB::select('CALL rpt_company_occupancy_detail(?,?,?,?,?,?,?)', [self::FUTURE, self::FUTURE, '', '', '', '', '']));
        $revenue = fn (string $room): float => (float) $detail->filter(
            fn ($row) => preg_match('/\\D?0*'.DB::table('booking_rooms')->where('id', $room)->value('booking_id').'$/', (string) $row->BookingCode)
        )->sum('RoomRevenue');

        $this->assertEqualsWithDelta(1600000, (float) $this->forecast(self::FUTURE, 1)->Revenue, 0.01);
        $this->assertEqualsWithDelta(1600000, $this->summary(self::FUTURE, 1, 'Revenue'), 0.01, 'Không cộng thêm tiền dự kiến cho phòng gốc');
        $this->assertEqualsWithDelta(700000, $revenue($origin), 0.01, 'Doanh thu thuộc đăng ký gốc');
        $this->assertEqualsWithDelta(900000, $revenue($receiver), 0.01);
    }

    public function test_checked_out_day_use_room_and_free_rate_have_no_expected_room_revenue(): void
    {
        $this->config('Revenue', 'RM');
        $this->config('RevenueER', 'CN');
        [$dayUse, $free] = $this->rooms(2);
        $this->stay($dayUse, self::FUTURE, 1);
        DB::table('booking_rooms')->where('id', $dayUse)->update(['departure_date' => self::FUTURE, 'ActutalNumOfDays' => 0, 'is_day_use' => 1, 'status' => 2]);
        $this->stay($free, self::FUTURE, 1);
        DB::table('booking_rooms')->where('id', $free)->update(['rate_code' => 'FOC']);
        $this->expected('RM', 900000, $free, self::FUTURE);

        $this->assertEqualsWithDelta(0, (float) $this->forecast(self::FUTURE, 1)->Revenue, 0.01);
        $this->assertEqualsWithDelta(0, $this->summary(self::FUTURE, 1, 'Revenue'), 0.01);
        $this->assertSame(1, (int) $this->summary(self::FUTURE, 1, 'RoomNight'));
    }

    public function test_breakfast_is_deducted_from_expected_revenue_like_the_forecast(): void
    {
        $this->config('Revenue', 'RM');
        $this->config('RevenueER', 'CN');
        $this->config('BreakfastRateLon', '100000');
        $this->config('BreakfastRateChild', '0');
        [$room] = $this->rooms(1);
        $this->stay($room, self::FUTURE, 1, breakfast: 1);

        $this->assertEqualsWithDelta(700000, (float) $this->forecast(self::FUTURE, 0)->Revenue, 0.01, '900.000 trừ 2 suất ăn sáng');
        $this->assertEqualsWithDelta(700000, $this->summary(self::FUTURE, 0, 'Revenue'), 0.01);
        $this->assertEqualsWithDelta(900000, $this->summary(self::FUTURE, 1, 'Revenue'), 0.01);
    }

    private function assertRevenue(string $date, int $revenue, int $other): void
    {
        $detail = DB::select('CALL rpt_company_occupancy_detail(?,?,?,?,?,?,?)', [$date, $date, '', '', '', '', '']);
        $forecast = $this->forecast($date, 1);

        $this->assertEqualsWithDelta($revenue, (float) $forecast->Revenue, 0.01, "Dự đoán bán phòng $date");
        $this->assertEqualsWithDelta($revenue, $this->summary($date, 1, 'Revenue'), 0.01, "Công suất công ty $date");
        $this->assertEqualsWithDelta($revenue, array_sum(array_column($detail, 'RoomRevenue')), 0.01, "Chi tiết công suất công ty $date");
        $this->assertEqualsWithDelta($other, $this->summary($date, 1, 'OtherRevenue') + $this->summary($date, 1, 'FbRevenue'), 0.01, "Khác $date");
        $this->assertSame(1, (int) $forecast->OccRooms, "Đêm phòng Dự đoán $date");
        $this->assertSame(1, (int) $this->summary($date, 1, 'RoomNight'), "Đêm phòng Công suất $date");
    }

    private function assertColumnsAddUp(string $date, int $other, int $revenue): void
    {
        $row = $this->forecast($date, 1);
        $this->assertEqualsWithDelta($other, (float) $row->ER, 0.01, "DT phòng khác $date");
        $this->assertEqualsWithDelta($revenue, (float) $row->Revenue, 0.01, "Doanh Thu $date");
        $this->assertEqualsWithDelta($revenue, $row->RM + $row->RMDay + $row->ER, 0.01, "DT phòng + P.Theo giờ + DT phòng khác = Doanh Thu $date");
        $this->assertEqualsWithDelta($revenue, $this->summary($date, 1, 'Revenue'), 0.01, "Công suất công ty $date");
    }

    private function forecast(string $date, int $breakfast): object
    {
        return DB::select('CALL rpt_room_forecast(?,?,?,?,?,?,?,?)', [$date, $date, '', '', '', 1, $breakfast, ''])[0];
    }

    private function summary(string $date, int $breakfast, string $field): float
    {
        $rows = DB::select('CALL rpt_company_occupancy(?,?,?,?,?,?,?,?)', [$date, $date, '', '', '', '', 'none', $breakfast]);

        return (float) array_sum(array_column($rows, $field));
    }

    /** @return string[] phòng thường của các đăng ký khác nhau */
    private function rooms(int $count): array
    {
        $ids = DB::table('booking_rooms as br')->join('bookings as b', 'b.id', '=', 'br.booking_id')->join('rooms as r', 'r.room_number', '=', 'br.room_number')
            ->whereNull('br.deleted_at')->whereNull('b.deleted_at')->where('r.is_internal', 0)->where('br.room_number', 'not like', '0%')
            ->groupBy('br.booking_id')->selectRaw('MIN(br.id) as id')->orderBy('id')->limit($count)->pluck('id')->all();
        if (count($ids) < $count) {
            $this->markTestSkipped('Không có booking_room để dựng dữ liệu.');
        }

        return $ids;
    }

    private function stay(string $id, string $date, int $registrationStatus, int $breakfast = 0): void
    {
        $bookingId = DB::table('booking_rooms')->where('id', $id)->value('booking_id');
        DB::table('booking_rooms')->where('id', $id)->update([
            'arrival_date' => $date, 'departure_date' => date('Y-m-d', strtotime("$date +1 day")), 'CheckoutDate' => null,
            'ActutalNumOfDays' => 1, 'status' => $date === self::PAST ? 2 : 0, 'is_day_use' => 0, 'adults' => 2, 'children_qty' => 0, 'babies' => 0, 'rate' => 900000, 'rate_code' => 'RACK',
            'extra_bed_qty' => 0, 'extra_bed_rate' => 0, 'breakfast' => $breakfast,
        ]);
        DB::table('booking_room_services')->where('booking_room_id', $id)->delete();
        DB::table('booking_room_guests')->where('booking_room_id', $id)->update(['status' => 3]);
        DB::table('bookings')->where('id', $bookingId)->update(['status' => 1, 'registration_status_id' => $registrationStatus]);
    }

    private function bill(string $code, int $amount, string $roomId, string $date, bool $night = false, ?string $receiver = null): void
    {
        $id = DB::table('service_bills')->insertGetId([
            'Date' => "$date 10:00:00", 'OpenTime' => '10:00', 'Guest' => 'Test', 'DepartmentId' => 'FO', 'ServiceId' => $code, 'Username' => 'test',
            'Amount' => $amount, 'Edit' => 0, 'Status' => 1, 'RentalRoomId1' => $roomId, 'RentalRoomId2' => $receiver ?? $roomId,
        ], 'Ma');
        if ($night) {
            DB::table('room_night_bills')->insert(['bill_id' => $id, 'date' => $date, 'adult' => 2, 'child' => 0, 'is_room_night' => 1, 'rate' => $amount, 'rate_code' => 'RACK']);
        }
    }

    private function expected(string $code, int $amount, string $roomId, string $date): void
    {
        DB::table('booking_room_services')->insert([
            'booking_room_id' => $roomId, 'service_code' => $code, 'service_date' => $date, 'quantity' => 1, 'rate' => $amount, 'total_amount' => $amount, 'department' => 'FO', 'is_posted' => 0,
        ]);
    }

    private function staleSnapshot(string $date): void
    {
        $run = DB::table('night_audit_company_occupancy_daily_snapshots')->value('night_audit_run_id');
        if ($run) {
            DB::table('night_audit_company_occupancy_daily_snapshots')->insert(['night_audit_run_id' => $run, 'snapshot_date' => $date, 'total_rooms' => 100, 'room_available' => 100]);
        }
    }

    private function config(string $name, string $value): void
    {
        DB::table('hotel_configs')->whereRaw('LOWER(name) = ?', [strtolower($name)])->delete();
        DB::table('hotel_configs')->insert(['name' => $name, 'value' => $value, 'description' => 'test', 'is_visible' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }
}
