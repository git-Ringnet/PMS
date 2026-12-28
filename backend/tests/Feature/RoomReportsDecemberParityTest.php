<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RoomReportsDecemberParityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDriverName() !== 'mysql' || !str_starts_with(DB::getDatabaseName(), 'pms_uat19_')) {
            $this->markTestSkipped('Requires isolated pms_uat19_* MariaDB schema with migrated room reports.');
        }
        $this->assertSame(DB::getDatabaseName(), DB::selectOne('SELECT DATABASE() AS db')->db);
        DB::beginTransaction();
        DB::table('hotel_configs')->updateOrInsert(['name' => 'SystemDate'], ['value' => '2035-09-01']);
        DB::table('hotel_configs')->updateOrInsert(['name' => 'OperationDate'], ['value' => '2035-08-01']);
        DB::table('hotel_configs')->updateOrInsert(['name' => 'Revenue'], ['value' => 'RM,EB']);
        DB::table('companies')->insert(['id' => 916270, 'code' => 'QA627', 'name' => 'QA627']);
        DB::table('room_classes')->insert(['id' => 916270, 'code' => 'QA627', 'name' => 'QA627']);
    }

    protected function tearDown(): void
    {
        if ($this->app && DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    private function room(int $id, string $from, string $to, array $extra = [], ?int $booking = null): string
    {
        $key = 'Q'.(916270 + $id);
        $bid = $booking ?? 916270 + $id;
        if (!$booking) {
            DB::table('bookings')->insert([
                'id' => $bid, 'company_id' => 916270, 'registration_status_id' => 1, 'status' => 1,
                'booking_name' => $key, 'booking_date' => $from, 'created_by' => 'fixture',
                'arrival_date' => $from, 'departure_date' => $to,
            ]);
        }
        DB::table('rooms')->insert(['room_number' => $key, 'room_form_id' => 1, 'room_class_id' => 916270, 'floor' => 1]);
        DB::table('booking_rooms')->insert($extra + [
            'id' => $key, 'booking_id' => $bid, 'room_number' => $key, 'room_class_id' => 916270,
            'arrival_date' => $from, 'departure_date' => $to, 'CheckoutDate' => $to,
            'ActutalNumOfDays' => (strtotime($to) - strtotime($from)) / 86400, 'status' => 1,
            'rate' => 500000, 'rate_code' => 'QA', 'adults' => 2, 'breakfast' => 1,
        ]);
        return $key;
    }

    private function postRoomBill(string $room, string $date, int $night = 1): void
    {
        $bill = DB::table('service_bills')->insertGetId([
            'Date' => $date, 'OpenTime' => '12:00', 'Guest' => 'QA', 'DepartmentId' => 'FO',
            'ServiceId' => 'RM', 'Username' => 'fixture', 'Amount' => 450000, 'RentalRoomId1' => $room,
            'RentalRoomId2' => $room, 'Status' => 1, 'Edit' => 0,
        ], 'Ma');
        DB::table('room_night_bills')->insert([
            'bill_id' => $bill, 'date' => $date, 'is_room_night' => $night, 'adult' => 2, 'breakfast_amount' => 50000,
        ]);
    }

    private function rows(string $procedure, string $day, array $params = []): array
    {
        $values = [$day, $day, ...$params];
        $sql = 'CALL rpt_'.$procedure.'('.implode(',', array_fill(0, count($values), '?')).')';
        return DB::select($sql, $values);
    }

    public function test_641_previous_ten_less_three_departures_and_breakfast_fallback(): void
    {
        for ($i = 1; $i <= 10; $i++) {
            $this->room($i, '2035-09-01', $i <= 3 ? '2035-09-02' : '2035-09-04');
        }
        $this->room(11, '2035-09-02', '2035-09-02', ['is_day_use' => 1]);
        $rows = $this->rows('daily_frontdesk', '2035-09-02');
        $this->assertSame(7, (int) array_sum(array_column($rows, 'InhouseRoom')));
        $this->assertSame(14, (int) array_sum(array_column($rows, 'BreakfastGuestNum')));
    }

    public function test_643_and_627_use_first_rental_date_even_with_stale_planned_date(): void
    {
        $this->room(1, '2035-09-02', '2035-09-03', ['status' => 100, 'move_room' => 'Q916272']);
        $this->room(2, '2035-09-03', '2035-09-05', ['actual_arrival_date' => '2035-09-01'], 916271);
        foreach (['2035-09-02' => 1, '2035-09-03' => 0] as $date => $expected) {
            $weekly = $this->rows('weekly_room_report', $date, ['__current__'])[0];
            $starlet = $this->rows('starlet_room_forecast', $date, [null, 1])[0];
            $this->assertSame($expected, (int) $weekly->arr_rooms);
            $this->assertSame($expected * 2, (int) $weekly->arr_guests);
            $this->assertSame($expected, (int) $starlet->ArrRooms);
            $this->assertSame($expected, (int) array_sum(array_column($this->rows('daily_frontdesk', $date), 'CheckinRoom')));
        }
    }

    public function test_627_posted_non_night_replaces_estimate_and_breakfast_is_deducted_once(): void
    {
        $day = '2035-09-01';
        $this->postRoomBill($this->room(1, $day, '2035-09-02'), $day, 0);
        $this->postRoomBill($this->room(2, $day, '2035-09-03'), $day);
        foreach ([1 => 900000, 0 => 800000] as $bf => $revenue) {
            $row = $this->rows('starlet_room_forecast', $day, [null, $bf])[0];
            $this->assertSame(1, (int) $row->OccRooms);
            $this->assertSame($revenue, (int) $row->RoomRev);
            $this->assertSame(800000, (int) $row->RoomRevWithoutBreakfast);
        }
    }

    public function test_630_631_no_double_count_or_uncharged_late_checkin(): void
    {
        $day = '2035-09-01';
        $this->postRoomBill($this->room(1, $day, '2035-09-02'), $day, 0);
        $this->postRoomBill($this->room(2, $day, $day, ['is_day_use' => 1]), $day, 0);
        $this->room(3, $day, $day, ['is_day_use' => 0]);
        $this->room(4, $day, $day, ['is_day_use' => 1]);
        $late = $this->room(5, $day, '2035-09-03');
        DB::table('late_checkins')->insert([
            'booking_room_id' => $late, 'late_checkin_date' => $day, 'actual_arrival_date' => '2035-09-02',
            'late_checkin_time' => '00:30', 'reason' => 'QA', 'status' => 1, 'username' => 'QA', 'shift' => 1,
        ]);
        // With IsRoomNightRoomDayUse = 0, unposted Day Use (room 4) adds 0 RoomNight / 0 room revenue estimate.
        $this->checkCompany($day, 0, 900000);
        // With IsRoomNightRoomDayUse = 1, unposted Day Use (room 4) contributes 1 RoomNight and its 500,000 rate.
        DB::table('hotel_configs')->updateOrInsert(['name' => 'IsRoomNightRoomDayUse'], ['value' => '1']);
        $this->checkCompany($day, 1, 1400000);
        DB::table('hotel_configs')->updateOrInsert(['name' => 'IsRoomNightRoomDayUse'], ['value' => '0']);
        $this->checkCompany('2035-09-02', 1, 500000);
        $past = '2035-08-29';
        $this->postRoomBill($this->room(6, $past, $past, ['is_day_use' => 1]), $past);
        $this->checkCompany($past, 1, 450000);
    }

    private function checkCompany(string $day, int $nights, int $revenue): void
    {
        foreach (['company_occupancy' => ['none', 1], 'company_occupancy_detail' => [null, 1]] as $proc => $params) {
            $rows = $this->rows($proc, $day, [null, 'QA627', null, null, ...$params]);
            $this->assertSame($nights, (int) array_sum(array_column($rows, 'RoomNight')), $proc.' '.$day);
            $this->assertSame($revenue, (int) array_sum(array_column($rows, 'RoomRevenue')), $proc.' '.$day);
        }
    }
}
