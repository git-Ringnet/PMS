<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RoomForecastErEbDoubleCountTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDriverName() !== 'mysql' || ! str_starts_with(DB::getDatabaseName(), 'pms_uat19_')) {
            $this->markTestSkipped('Requires isolated pms_uat19_* MariaDB database.');
        }
        $this->assertSame(DB::getDatabaseName(), DB::selectOne('SELECT DATABASE() AS db')->db);
        DB::beginTransaction();
        DB::table('hotel_configs')->updateOrInsert(['name' => 'SystemDate'], ['value' => '2035-09-05']);
        DB::table('hotel_configs')->updateOrInsert(['name' => 'OperationDate'], ['value' => '2035-09-01']);
        DB::table('hotel_configs')->updateOrInsert(['name' => 'Revenue'], ['value' => 'RM,EB,ER']);
        DB::table('hotel_configs')->updateOrInsert(['name' => 'RevenueER'], ['value' => 'EB,ER']);
        DB::table('companies')->insert(['id' => 919901, 'code' => 'QAER', 'name' => 'QAER']);
        DB::table('room_classes')->insert(['id' => 919901, 'code' => 'QAER', 'name' => 'QAER']);
        DB::table('rooms')->insert(['room_number' => 'QE901', 'room_form_id' => 1, 'room_class_id' => 919901, 'floor' => 1]);
        DB::table('rooms')->insert(['room_number' => 'QE902', 'room_form_id' => 1, 'room_class_id' => 919901, 'floor' => 1]);
    }

    protected function tearDown(): void
    {
        if ($this->app && DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    public function test_unposted_and_posted_eb_are_not_double_counted_in_er_or_revenue(): void
    {
        $past = '2035-09-04';
        $future = '2035-09-06';

        // Future unposted room with RM=1,000,000 + EB=200,000 + ER=150,000
        DB::table('bookings')->insert([
            'id' => 919901, 'company_id' => 919901, 'registration_status_id' => 1, 'status' => 1,
            'booking_name' => 'QAER Future', 'booking_date' => $future, 'created_by' => 'fixture',
            'arrival_date' => $future, 'departure_date' => '2035-09-07',
        ]);
        DB::table('booking_rooms')->insert([
            'id' => 'QE901', 'booking_id' => 919901, 'room_number' => 'QE901', 'room_class_id' => 919901,
            'arrival_date' => $future, 'departure_date' => '2035-09-07', 'CheckoutDate' => '2035-09-07',
            'ActutalNumOfDays' => 1, 'status' => 1, 'rate' => 1000000, 'extra_bed_qty' => 1,
            'extra_bed_rate' => 200000, 'rate_code' => 'BAR', 'adults' => 2, 'breakfast' => 0,
        ]);
        DB::table('booking_room_services')->insert([
            ['booking_room_id' => 'QE901', 'service_code' => 'RM', 'service_date' => $future, 'quantity' => 1, 'rate' => 1000000, 'total_amount' => 1000000],
            ['booking_room_id' => 'QE901', 'service_code' => 'EB', 'service_date' => $future, 'quantity' => 1, 'rate' => 200000, 'total_amount' => 200000],
            ['booking_room_id' => 'QE901', 'service_code' => 'ER', 'service_date' => $future, 'quantity' => 1, 'rate' => 150000, 'total_amount' => 150000],
        ]);

        // Past posted room with RM=800,000 + EB=300,000 + ER=100,000
        DB::table('bookings')->insert([
            'id' => 919902, 'company_id' => 919901, 'registration_status_id' => 1, 'status' => 1,
            'booking_name' => 'QAER Past', 'booking_date' => $past, 'created_by' => 'fixture',
            'arrival_date' => $past, 'departure_date' => '2035-09-05',
        ]);
        DB::table('booking_rooms')->insert([
            'id' => 'QE902', 'booking_id' => 919902, 'room_number' => 'QE902', 'room_class_id' => 919901,
            'arrival_date' => $past, 'departure_date' => '2035-09-05', 'CheckoutDate' => '2035-09-05',
            'ActutalNumOfDays' => 1, 'status' => 2, 'rate' => 800000, 'extra_bed_qty' => 1,
            'extra_bed_rate' => 300000, 'rate_code' => 'BAR', 'adults' => 2, 'breakfast' => 0,
        ]);
        $rmBill = DB::table('service_bills')->insertGetId([
            'Date' => $past, 'OpenTime' => '23:00', 'Guest' => 'QA', 'DepartmentId' => 'FO',
            'ServiceId' => 'RM', 'Username' => 'fixture', 'Amount' => 800000,
            'RentalRoomId1' => 'QE902', 'RentalRoomId2' => 'QE902', 'Status' => 1, 'Edit' => 0,
        ], 'Ma');
        DB::table('room_night_bills')->insert([
            'bill_id' => $rmBill, 'date' => $past, 'is_room_night' => 1, 'adult' => 2, 'breakfast_amount' => 0,
        ]);
        foreach (['EB' => 300000, 'ER' => 100000] as $svc => $amt) {
            DB::table('service_bills')->insert([
                'Date' => $past, 'OpenTime' => '15:00', 'Guest' => 'QA', 'DepartmentId' => 'FO',
                'ServiceId' => $svc, 'Username' => 'fixture', 'Amount' => $amt,
                'RentalRoomId1' => 'QE902', 'RentalRoomId2' => 'QE902', 'Status' => 1, 'Edit' => 0,
            ]);
        }

        $futureRow = DB::selectOne("CALL rpt_room_forecast(?, ?, '', '', '', 0, 1, '')", [$future, $future]);
        // ER must be ER (150,000) + EB (200,000) = 350,000 (NOT 550,000)
        $this->assertEqualsWithDelta(350000.0, (float) $futureRow->ER, 0.01);
        $this->assertEqualsWithDelta(1350000.0, (float) $futureRow->Revenue, 0.01);
        $this->assertEqualsWithDelta((float) $futureRow->RM + (float) $futureRow->ER, (float) $futureRow->Revenue, 0.01);

        $pastRow = DB::selectOne("CALL rpt_room_forecast(?, ?, '', '', '', 0, 1, '')", [$past, $past]);
        // ER must be ER (100,000) + EB (300,000) = 400,000 (NOT 700,000)
        $this->assertEqualsWithDelta(400000.0, (float) $pastRow->ER, 0.01);
        $this->assertEqualsWithDelta(1200000.0, (float) $pastRow->Revenue, 0.01);
        $this->assertEqualsWithDelta((float) $pastRow->RM + (float) $pastRow->ER, (float) $pastRow->Revenue, 0.01);
    }
}
