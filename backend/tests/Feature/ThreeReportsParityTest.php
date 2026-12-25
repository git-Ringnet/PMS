<?php

namespace Tests\Feature;

use App\Services\Reports\CompanyOccupancyDetailDataAdapter;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ThreeReportsParityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDriverName() !== 'mysql' || !str_starts_with(DB::getDatabaseName(), 'pms_uat19_')) {
            $this->markTestSkipped('Requires isolated pms_uat19_* MariaDB database.');
        }
        $this->assertSame(DB::getDatabaseName(), DB::selectOne('SELECT DATABASE() AS db')->db);
        DB::beginTransaction();
        DB::table('hotel_configs')->updateOrInsert(['name' => 'SystemDate'], ['value' => '2035-09-06']);
        DB::table('hotel_configs')->updateOrInsert(['name' => 'OperationDate'], ['value' => '2035-09-01']);
        DB::table('hotel_configs')->updateOrInsert(['name' => 'Revenue'], ['value' => 'RM']);
        DB::table('hotel_configs')->updateOrInsert(['name' => 'RevenueER'], ['value' => 'CN']);
        DB::table('hotel_configs')->updateOrInsert(['name' => 'IsRoomNightRoomDayUse'], ['value' => '0']);
        DB::table('companies')->insert([
            ['id' => 920001, 'code' => 'ZCOMP', 'name' => 'AAA Company'],
            ['id' => 920002, 'code' => 'ACOMP', 'name' => 'ZZZ Company'],
        ]);
        DB::table('room_classes')->insert(['id' => 920001, 'code' => 'Q3R', 'name' => 'Q3R', 'legacy_is_day_use' => 1]);
        foreach (['Q3R1', 'Q3R2', 'Q3R3'] as $rn) {
            DB::table('rooms')->insert(['room_number' => $rn, 'room_form_id' => 1, 'room_class_id' => 920001, 'floor' => 1]);
        }
    }

    protected function tearDown(): void
    {
        if ($this->app && DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    public function test_three_reports_parity_noshow_revenue_day_use_breakfast_and_sort(): void
    {
        $day = '2035-09-06';

        // 1. Normal checked-in stay (ACOMP, RM=1,000,000, BF=100,000)
        DB::table('bookings')->insert([
            'id' => 920010,
            'company_id' => 920002,
            'registration_status_id' => 1,
            'status' => 1,
            'booking_name' => 'Normal Stay',
            'booking_date' => $day,
            'created_by' => 'qa',
            'arrival_date' => $day,
            'departure_date' => '2035-09-07',
        ]);
        DB::table('booking_rooms')->insert([
            'id' => 'Q3R1',
            'booking_id' => 920010,
            'room_number' => 'Q3R1',
            'room_class_id' => 920001,
            'arrival_date' => $day,
            'departure_date' => '2035-09-07',
            'CheckoutDate' => '2035-09-07',
            'ActutalNumOfDays' => 1,
            'status' => 1,
            'rate' => 1000000,
            'rate_code' => 'BAR',
            'adults' => 2,
            'breakfast' => 1,
        ]);
        $bill1 = DB::table('service_bills')->insertGetId([
            'Date' => $day,
            'OpenTime' => '23:00',
            'Guest' => 'QA',
            'DepartmentId' => 'FO',
            'ServiceId' => 'RM',
            'Username' => 'qa',
            'Amount' => 1000000,
            'RentalRoomId1' => 'Q3R1',
            'RentalRoomId2' => 'Q3R1',
            'Status' => 1,
            'Edit' => 0,
        ], 'Ma');
        DB::table('room_night_bills')->insert([
            'bill_id' => $bill1,
            'date' => $day,
            'is_room_night' => 1,
            'adult' => 2,
            'breakfast_amount' => 100000,
        ]);

        // 2. No-Show Status=4 with posted RM charge (ZCOMP, RM=500,000, is_room_night=1)
        // Expected: revenue KEPT in all 3 reports, RoomNight/OccRooms = 0 in all 3 reports!
        DB::table('bookings')->insert([
            'id' => 920005,
            'company_id' => 920001,
            'registration_status_id' => 1,
            'status' => 4,
            'booking_name' => 'NoShow Charged',
            'booking_date' => $day,
            'created_by' => 'qa',
            'arrival_date' => $day,
            'departure_date' => $day,
        ]);
        DB::table('booking_rooms')->insert([
            'id' => 'Q3R2',
            'booking_id' => 920005,
            'room_number' => 'Q3R2',
            'room_class_id' => 920001,
            'arrival_date' => $day,
            'departure_date' => $day,
            'CheckoutDate' => $day,
            'ActutalNumOfDays' => 0,
            'status' => 4,
            'rate' => 500000,
            'rate_code' => 'BAR',
            'adults' => 2,
            'breakfast' => 0,
        ]);
        $bill2 = DB::table('service_bills')->insertGetId([
            'Date' => $day,
            'OpenTime' => '23:00',
            'Guest' => 'QA',
            'DepartmentId' => 'FO',
            'ServiceId' => 'RM',
            'Username' => 'qa',
            'Amount' => 500000,
            'RentalRoomId1' => 'Q3R2',
            'RentalRoomId2' => 'Q3R2',
            'Status' => 1,
            'Edit' => 0,
        ], 'Ma');
        DB::table('room_night_bills')->insert([
            'bill_id' => $bill2,
            'date' => $day,
            'is_room_night' => 1,
            'adult' => 2,
            'breakfast_amount' => 0,
        ]);

        // 3. Unposted same-day Day Use with IsRoomNightRoomDayUse=0 -> MUST NOT inflate OccRooms!
        DB::table('bookings')->insert([
            'id' => 920011,
            'company_id' => 920002,
            'registration_status_id' => 1,
            'status' => 1,
            'booking_name' => 'DayUse Unposted',
            'booking_date' => $day,
            'created_by' => 'qa',
            'arrival_date' => $day,
            'departure_date' => $day,
        ]);
        DB::table('booking_rooms')->insert([
            'id' => 'Q3R3',
            'booking_id' => 920011,
            'room_number' => 'Q3R3',
            'room_class_id' => 920001,
            'arrival_date' => $day,
            'departure_date' => $day,
            'CheckoutDate' => $day,
            'ActutalNumOfDays' => 0,
            'is_day_use' => 1,
            'status' => 1,
            'rate' => 300000,
            'rate_code' => 'BAR',
            'adults' => 1,
            'breakfast' => 0,
        ]);

        $rf = DB::selectOne("CALL rpt_room_forecast(?, ?, '', '', '', 0, 1, '')", [$day, $day]);
        $co = DB::select("CALL rpt_company_occupancy(?, ?, '', '', '', '', 'none', 1)", [$day, $day]);
        $cdWithBf = DB::select("CALL rpt_company_occupancy_detail(?, ?, '', '', '', '', '', 1)", [$day, $day]);
        $cdNoBf = DB::select("CALL rpt_company_occupancy_detail(?, ?, '', '', '', '', '', 0)", [$day, $day]);

        // Day Use unposted with IsRoomNightRoomDayUse=0 & NoShow Status=4 -> OccRooms = 1 (Q3R1 only)
        $this->assertSame(1, (int) $rf->OccRooms, 'RF OccRooms must exclude Status=4 & unposted DayUse when IsRoomNightRoomDayUse=0');
        $this->assertSame(1, (int) array_sum(array_column($co, 'RoomNight')), 'CO RoomNight must match RF');
        $this->assertSame(1, (int) array_sum(array_column($cdWithBf, 'RoomNight')), 'CD RoomNight must match RF');

        // Revenue includes Q3R1 (1,000,000) + Q3R2 NoShow (500,000) = 1,500,000 in CO & CD
        $this->assertEqualsWithDelta(1500000.0, (float) array_sum(array_column($co, 'RoomRevenue')), 0.01);
        $this->assertEqualsWithDelta(1500000.0, (float) array_sum(array_column($cdWithBf, 'RoomRevenue')), 0.01);

        // Breakfast toggle in CD: 1,500,000 - 100,000 = 1,400,000
        $this->assertEqualsWithDelta(1400000.0, (float) array_sum(array_column($cdNoBf, 'RoomRevenue')), 0.01);

        // Sort order in CD: CompanyCode ASC, BookingId ASC (ACOMP before ZCOMP, even though ZZZ > AAA)
        $this->assertSame('ACOMP', $cdWithBf[0]->CompanyCode);
        $this->assertSame('ZCOMP', $cdWithBf[count($cdWithBf) - 1]->CompanyCode);

        // Adapter computes weighted AverageRate footer total
        $adapted = (new CompanyOccupancyDetailDataAdapter)->adapt([
            'rows' => array_map(static fn($r) => (array) $r, $cdWithBf),
        ]);
        $this->assertEqualsWithDelta(1500000.0, (float) $adapted['aggregate']['rows']['summary_average_rate'], 0.01);
    }
}
