<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingRoom;
use App\Models\CustomerSource;
use App\Models\RegistrationStatus;
use App\Models\Room;
use App\Models\RoomClass;
use App\Models\RoomForm;
use App\Models\RoomLock;
use App\Models\SystemDateRoll;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RoomOccupancyStatisticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_room_map_and_statistics_project_every_future_stay_day_from_the_selected_date(): void
    {
        $this->actingAs(User::factory()->create());
        DB::table('booking_statuses')->insert([
            ['id' => 0, 'name' => 'Reservation'],
            ['id' => 1, 'name' => 'Checked In'],
            ['id' => 2, 'name' => 'Checked Out'],
        ]);
        SystemDateRoll::create([
            'system_date' => '2026-08-04',
            'actual_date' => now(),
            'shift' => '1',
            'username' => 'room_stats_test',
        ]);

        $registrationStatus = RegistrationStatus::create([
            'booking_status_id' => 1,
            'name' => 'Confirmed',
            'is_availability' => true,
        ]);
        $form = RoomForm::create(['name' => 'Double']);
        $class = RoomClass::create(['code' => 'DLX', 'name' => 'Deluxe', 'is_active' => true]);
        Room::create([
            'room_number' => '101',
            'room_form_id' => $form->id,
            'room_class_id' => $class->id,
            'floor' => 1,
            'room_status_code' => 'vacant_ready',
        ]);
        $booking = Booking::create([
            'booking_name' => 'Future room map stay',
            'booking_date' => '2026-08-04',
            'arrival_date' => '2026-08-07',
            'departure_date' => '2026-08-09',
            'num_of_days' => 2,
            'status' => Booking::STATUS_RESERVATION,
            'registration_status_id' => $registrationStatus->booking_status_id,
            'created_by' => 'room_stats_test',
        ]);
        $dayUseRoom = BookingRoom::create([
            'booking_id' => $booking->id,
            'room_number' => '101',
            'room_class_id' => $class->id,
            'arrival_date' => '2026-08-07',
            'departure_date' => '2026-08-09',
            'status' => BookingRoom::STATUS_BOOKED,
        ]);

        $roomOn = fn (string $date) => collect($this->getJson("/api/rooms?date={$date}")
            ->assertSuccessful()->json('data'))->firstWhere('room_number', '101');

        $arrival = $roomOn('2026-08-07');
        $this->assertSame('reserved', $arrival['booking_status']);
        $this->assertTrue($arrival['has_arrival_today']);
        $this->assertFalse($arrival['has_departure_today']);

        $inhouse = $roomOn('2026-08-08');
        $this->assertSame('occupied', $inhouse['booking_status']);
        $this->assertFalse($inhouse['has_arrival_today']);
        $this->assertFalse($inhouse['has_departure_today']);

        $departure = $roomOn('2026-08-09');
        $this->assertSame('checkout', $departure['booking_status']);
        $this->assertFalse($departure['has_arrival_today']);
        $this->assertTrue($departure['has_departure_today']);

        $this->getJson('/api/rooms/stats?date=2026-08-07')
            ->assertSuccessful()
            ->assertJsonPath('data.arrivals_total', 1)
            ->assertJsonPath('data.arrivals_assigned', 1)
            ->assertJsonPath('data.occupied_projected', 1)
            ->assertJsonPath('data.departures_total', 0);
        $this->getJson('/api/rooms/stats?date=2026-08-08')
            ->assertSuccessful()
            ->assertJsonPath('data.arrivals_total', 0)
            ->assertJsonPath('data.occupied_projected', 1)
            ->assertJsonPath('data.departures_total', 0);
        $this->getJson('/api/rooms/stats?date=2026-08-09')
            ->assertSuccessful()
            ->assertJsonPath('data.occupied_projected', 0)
            ->assertJsonPath('data.departures_pending', 1)
            ->assertJsonPath('data.departures_total', 1);
    }

    public function test_unchecked_in_day_use_room_is_a_pending_departure_not_an_inhouse_room(): void
    {
        $this->actingAs(User::factory()->create());

        SystemDateRoll::create([
            'system_date' => '2026-10-13',
            'actual_date' => now(),
            'shift' => '1',
            'username' => 'room_stats_test',
        ]);

        DB::table('booking_statuses')->insert([
            ['id' => 0, 'name' => 'Reservation'],
            ['id' => 1, 'name' => 'Checked In'],
            ['id' => 2, 'name' => 'Checked Out'],
        ]);

        $registrationStatus = RegistrationStatus::create([
            'booking_status_id' => 1,
            'name' => 'Confirmed',
            'is_availability' => true,
        ]);
        $form = RoomForm::create(['name' => 'Double']);
        $class = RoomClass::create(['code' => 'DLX', 'name' => 'Deluxe', 'is_active' => true]);
        Room::create([
            'room_number' => '101',
            'room_form_id' => $form->id,
            'room_class_id' => $class->id,
            'floor' => 1,
            'room_status_code' => 'vacant_ready',
        ]);

        $booking = Booking::create([
            'booking_name' => 'Unchecked-in day use',
            'booking_date' => '2026-10-13',
            'arrival_date' => '2026-10-13',
            'departure_date' => '2026-10-13',
            'num_of_days' => 1,
            'is_day_use' => true,
            'status' => Booking::STATUS_RESERVATION,
            'registration_status_id' => $registrationStatus->booking_status_id,
            'created_by' => 'room_stats_test',
        ]);
        $dayUseRoom = BookingRoom::create([
            'booking_id' => $booking->id,
            'room_number' => '101',
            'room_class_id' => $class->id,
            'arrival_date' => '2026-10-13',
            'departure_date' => '2026-10-13',
            'is_day_use' => true,
            'status' => BookingRoom::STATUS_BOOKED,
        ]);

        $this->getJson('/api/rooms/stats?date=2026-10-13')
            ->assertSuccessful()
            ->assertJsonPath('data.departures_checked_out', 0)
            ->assertJsonPath('data.departures_pending', 1)
            ->assertJsonPath('data.departures_total', 1)
            ->assertJsonPath('data.occupied_current', 0)
            ->assertJsonPath('data.occupied_projected', 0)
            ->assertJsonPath('data.occupied_current_pax', 0);

        $roomMapRoom = collect($this->getJson('/api/rooms?date=2026-10-13')
            ->assertSuccessful()
            ->json('data'))
            ->firstWhere('room_number', '101');
        $this->assertSame('reserved', $roomMapRoom['booking_status']);
        $this->assertTrue($roomMapRoom['is_day_use']);
        $this->assertTrue($roomMapRoom['has_arrival_today']);
        $this->assertTrue($roomMapRoom['has_departure_today']);

        $dayUseRoom->update([
            'status' => BookingRoom::STATUS_CHECKED_IN,
            'actual_arrival_date' => '2026-10-13',
        ]);
        $this->getJson('/api/rooms/stats?date=2026-10-13')
            ->assertSuccessful()
            ->assertJsonPath('data.occupied_current', 1)
            ->assertJsonPath('data.occupied_projected', 0)
            ->assertJsonPath('data.departures_pending', 1);
        $checkedInDayUseOnMap = collect($this->getJson('/api/rooms?date=2026-10-13')
            ->assertSuccessful()
            ->json('data'))
            ->firstWhere('room_number', '101');
        $this->assertSame('occupied', $checkedInDayUseOnMap['booking_status']);
        $this->assertTrue($checkedInDayUseOnMap['is_day_use']);
        $this->assertTrue($checkedInDayUseOnMap['has_departure_today']);

        $dayUseRoom->update([
            'status' => BookingRoom::STATUS_CHECKED_OUT,
            'CheckoutDate' => '2026-10-13',
        ]);
        $this->getJson('/api/rooms/stats?date=2026-10-13')
            ->assertSuccessful()
            ->assertJsonPath('data.occupied_current', 0)
            ->assertJsonPath('data.occupied_projected', 0)
            ->assertJsonPath('data.departures_checked_out', 1)
            ->assertJsonPath('data.departures_pending', 0);

        $checkedOutBooking = Booking::create([
            'booking_name' => 'Checked out on actual date',
            'booking_date' => '2026-10-10',
            'arrival_date' => '2026-10-10',
            'departure_date' => '2026-10-12',
            'num_of_days' => 2,
            'status' => Booking::STATUS_RESERVATION,
            'registration_status_id' => $registrationStatus->booking_status_id,
            'created_by' => 'room_stats_test',
        ]);
        $checkedOutRoom = BookingRoom::create([
            'booking_id' => $checkedOutBooking->id,
            'room_number' => '101',
            'room_class_id' => $class->id,
            'arrival_date' => '2026-10-10',
            'departure_date' => '2026-10-12',
            'CheckoutDate' => '2026-10-13',
            'status' => BookingRoom::STATUS_CHECKED_OUT,
        ]);

        $departure = collect($this->getJson('/api/bookings?arrival_date=2026-10-13&status=0,1,2&list_mode=departures&stay_only=true')
            ->assertSuccessful()
            ->json('data'))
            ->pluck('booking_rooms')
            ->flatten(1)
            ->firstWhere('id', $checkedOutRoom->id);
        $this->assertNotNull($departure);
        $this->assertNotEmpty($departure['CheckoutDate']);
        $this->assertSame('2026-10-13', \Carbon\Carbon::parse($departure['CheckoutDate'])
            ->timezone(config('app.timezone'))->toDateString());
    }

    public function test_all_room_map_statistics_follow_business_rules(): void
    {
        $this->actingAs(User::factory()->create());

        DB::table('booking_statuses')->insert([
            ['id' => 0, 'name' => 'Reservation'],
            ['id' => 1, 'name' => 'Checked In'],
            ['id' => 2, 'name' => 'Checked Out'],
        ]);

        $availableStatus = RegistrationStatus::create(['booking_status_id' => 1, 'name' => 'Confirmed', 'is_availability' => true]);
        $ignoredStatus = RegistrationStatus::create(['booking_status_id' => 29, 'name' => 'Waiting', 'is_availability' => false]);
        $walkInSource = CustomerSource::create(['code' => 'WALKIN', 'name' => 'Khách vãng lai']);
        $form = RoomForm::create(['name' => 'Double']);
        $class = RoomClass::create(['code' => 'DLX', 'name' => 'Deluxe', 'is_active' => true]);

        foreach (['101', '102', '103', '105', '106'] as $roomNumber) {
            Room::create([
                'room_number' => $roomNumber,
                'room_form_id' => $form->id,
                'room_class_id' => $class->id,
                'floor' => 1,
                'room_status_code' => 'vacant_ready',
            ]);
        }
        // Phòng thật ở tầng trệt vẫn phải được tính nếu số phòng không bắt đầu bằng 0.
        Room::create([
            'room_number' => '104',
            'room_form_id' => $form->id,
            'room_class_id' => $class->id,
            'floor' => 0,
            'grid_row' => 0,
            'grid_column' => 0,
            'is_internal' => false,
        ]);
        Room::create([
            'room_number' => '900',
            'room_form_id' => $form->id,
            'room_class_id' => $class->id,
            'floor' => 9,
            'is_internal' => true,
        ]);
        Room::create([
            'room_number' => '001',
            'room_form_id' => $form->id,
            'room_class_id' => $class->id,
            'floor' => 1,
            'is_internal' => false,
        ]);

        $this->createLock('103', 'OOO');
        $this->createLock('104', 'OOS');

        $occupiedRoom = $this->createBookingRoom(
            '101',
            $class->id,
            $availableStatus->booking_status_id,
            BookingRoom::STATUS_CHECKED_IN
        );
        $occupiedRoom->update([
            'actual_arrival_date' => '2026-09-04',
            'planned_departure_date' => '2026-09-04',
            'NumOfDays' => 3,
        ]);
        $occupiedRoom->update(['departure_date' => '2026-09-08']);
        $this->assertSame('2026-09-04', $occupiedRoom->fresh()->planned_departure_date->toDateString());
        $this->assertSame(3, $occupiedRoom->fresh()->NumOfDays);

        // Các booking này không được tính vì tình trạng đăng ký hoặc loại phòng không hợp lệ.
        $this->createBookingRoom('102', $class->id, $ignoredStatus->booking_status_id, BookingRoom::STATUS_CHECKED_IN);
        $this->createBookingRoom('900', $class->id, $availableStatus->booking_status_id, BookingRoom::STATUS_CHECKED_IN);
        $this->createBookingRoom('001', $class->id, $availableStatus->booking_status_id, BookingRoom::STATUS_CHECKED_IN);

        $arrivalBooking = Booking::create([
            'booking_name' => 'Arrival today',
            'booking_date' => '2026-09-04',
            'arrival_date' => '2026-09-04',
            'departure_date' => '2026-09-06',
            'num_of_days' => 2,
            'status' => Booking::STATUS_RESERVATION,
            'registration_status_id' => $availableStatus->booking_status_id,
            'customer_source_id' => $walkInSource->id,
            'created_by' => 'room_stats_test',
        ]);
        BookingRoom::create([
            'booking_id' => $arrivalBooking->id,
            'room_number' => '105',
            'room_class_id' => $class->id,
            'arrival_date' => '2026-09-04',
            'departure_date' => '2026-09-06',
            'status' => BookingRoom::STATUS_BOOKED,
        ]);

        // Reservation hợp lệ chưa gán số phòng vẫn phải tính vào Phòng đến và dự kiến cuối ngày.
        $unassignedBooking = Booking::create([
            'booking_name' => 'Unassigned arrival today',
            'booking_date' => '2026-09-01',
            'arrival_date' => '2026-09-04',
            'departure_date' => '2026-09-06',
            'num_of_days' => 2,
            'status' => Booking::STATUS_RESERVATION,
            'registration_status_id' => $availableStatus->booking_status_id,
            'created_by' => 'room_stats_test',
        ]);
        BookingRoom::create([
            'booking_id' => $unassignedBooking->id,
            'room_number' => null,
            'room_class_id' => $class->id,
            'arrival_date' => '2026-09-04',
            'departure_date' => '2026-09-06',
            'adults' => 2,
            'status' => BookingRoom::STATUS_BOOKED,
        ]);
        $dayUseBooking = Booking::create([
            'booking_name' => 'Day use today',
            'booking_date' => '2026-09-04',
            'arrival_date' => '2026-09-04',
            'departure_date' => '2026-09-04',
            'num_of_days' => 0,
            'is_day_use' => true,
            'status' => Booking::STATUS_CHECKOUT,
            'registration_status_id' => $availableStatus->booking_status_id,
            'created_by' => 'room_stats_test',
        ]);
        $dayUseRoom = BookingRoom::create([
            'booking_id' => $dayUseBooking->id,
            'room_number' => '106',
            'room_class_id' => $class->id,
            'arrival_date' => '2026-09-04',
            'departure_date' => '2026-09-04',
            'planned_departure_date' => '2026-09-04',
            // Day-use has zero nights; one would falsely classify it as an early departure.
            'NumOfDays' => 0,
            'CheckoutDate' => '2026-09-04',
            'is_day_use' => true,
            'status' => BookingRoom::STATUS_CHECKED_OUT,
        ]);
        $this->assertTrue(BookingRoom::stayOnly()->whereKey($dayUseRoom->id)->exists());

        $earlyBooking = Booking::create([
            'booking_name' => 'Early checkout',
            'booking_date' => '2026-09-01',
            'arrival_date' => '2026-09-01',
            'departure_date' => '2026-09-04',
            'num_of_days' => 3,
            'status' => Booking::STATUS_CHECKOUT,
            'registration_status_id' => $availableStatus->booking_status_id,
            'created_by' => 'room_stats_test',
        ]);
        BookingRoom::create([
            'booking_id' => $earlyBooking->id,
            'room_number' => '102',
            'room_class_id' => $class->id,
            'arrival_date' => '2026-09-01',
            'departure_date' => '2026-09-04',
            'planned_departure_date' => '2026-09-06',
            'NumOfDays' => 5,
            'CheckoutDate' => '2026-09-04',
            'status' => BookingRoom::STATUS_CHECKED_OUT,
        ]);

        $response = $this->getJson('/api/rooms/stats?date=2026-09-04')->assertSuccessful();

        $response->assertJsonPath('data.total_rooms', 6)
            ->assertJsonPath('data.ooo', 1)
            ->assertJsonPath('data.oos', 1)
            // Phòng có thể bán = tổng - OOO, không trừ OOS (legacy sp_136 / popup hệ thống cũ).
            ->assertJsonPath('data.saleable_rooms', 5)
            ->assertJsonPath('data.occupancy_base_rooms', 5)
            ->assertJsonPath('data.occupied_current', 1)
            ->assertJsonPath('data.occupied_current_pax', 1)
            ->assertJsonPath('data.occupied_projected', 3)
            ->assertJsonPath('data.occupied_projected_pax', 4)
            ->assertJsonPath('data.vacant_projected', 2)
            ->assertJsonPath('data.occupancy_rate', 60)
            ->assertJsonPath('data.arrivals_checked_in', 2)
            ->assertJsonPath('data.arrivals_checked_in_pax', 2)
            ->assertJsonPath('data.arrivals_pending', 2)
            ->assertJsonPath('data.arrivals_pending_pax', 3)
            ->assertJsonPath('data.arrivals_total', 4)
            ->assertJsonPath('data.arrivals_total_pax', 5)
            ->assertJsonPath('data.arrivals_assigned', 3)
            ->assertJsonPath('data.arrivals_assigned_pax', 3)
            ->assertJsonPath('data.departures_checked_out', 2)
            ->assertJsonPath('data.departures_checked_out_pax', 2)
            ->assertJsonPath('data.departures_pending', 0)
            ->assertJsonPath('data.departures_total', 2)
            ->assertJsonPath('data.early_departures', 1)
            ->assertJsonPath('data.extended_stays', 1)
            ->assertJsonPath('data.day_rooms', 1)
            ->assertJsonPath('data.same_day_reservations', 2)
            ->assertJsonPath('data.same_day_reservations_pax', 2)
            ->assertJsonPath('data.walk_in_rooms', 1)
            ->assertJsonPath('data.walk_in_pax', 1);

        // Ca biên: toàn bộ phòng là OOO thì mẫu số và công suất phải về 0, không chia cho 0.
        RoomLock::where('room_number', '104')->delete();
        foreach (['101', '102', '104', '105', '106'] as $roomNumber) {
            $this->createLock($roomNumber, 'OOO');
        }

        $this->getJson('/api/rooms/stats?date=2026-09-04')
            ->assertSuccessful()
            ->assertJsonPath('data.ooo', 6)
            ->assertJsonPath('data.saleable_rooms', 0)
            ->assertJsonPath('data.occupancy_base_rooms', 0)
            ->assertJsonPath('data.occupied_projected', 0)
            ->assertJsonPath('data.vacant_projected', 0)
            ->assertJsonPath('data.occupancy_rate', 0);
    }

    private function createBookingRoom(
        string $roomNumber,
        int $roomClassId,
        int $registrationStatusId,
        int $status
    ): BookingRoom {
        $booking = Booking::create([
            'booking_name' => 'Booking ' . $roomNumber,
            'booking_date' => '2026-09-01',
            'arrival_date' => '2026-09-01',
            'departure_date' => '2026-09-06',
            'num_of_days' => 5,
            'status' => $status,
            'registration_status_id' => $registrationStatusId,
            'created_by' => 'room_stats_test',
        ]);

        return BookingRoom::create([
            'booking_id' => $booking->id,
            'room_number' => $roomNumber,
            'room_class_id' => $roomClassId,
            'arrival_date' => '2026-09-01',
            'departure_date' => '2026-09-06',
            'status' => $status,
        ]);
    }

    private function createLock(string $roomNumber, string $lockType): RoomLock
    {
        return RoomLock::create([
            'room_number' => $roomNumber,
            'start_date' => '2026-09-04 00:00:00',
            'end_date' => '2026-09-04 23:59:59',
            'lock_type' => $lockType,
            'is_active' => RoomLock::STATUS_ACTIVE,
        ]);
    }

    /** Dòng 288: phòng có khách đang ở mà rooms còn lưu OOO (ghi sai khi sửa lịch khóa) vẫn phải tính là đang ở. */
    public function test_inhouse_room_with_stale_ooo_status_is_still_counted(): void
    {
        $this->actingAs(User::factory()->create());
        DB::table('booking_statuses')->insert([['id' => 0, 'name' => 'Reservation'], ['id' => 1, 'name' => 'Checked In'], ['id' => 2, 'name' => 'Checked Out']]);
        \App\Models\SystemDateRoll::create(['system_date' => '2026-09-04', 'actual_date' => now(), 'shift' => '1', 'username' => 'test']);
        $status = RegistrationStatus::create(['booking_status_id' => 1, 'name' => 'Confirmed', 'is_availability' => true]);
        $form = RoomForm::create(['name' => 'Double']);
        $class = RoomClass::create(['code' => 'DLX', 'name' => 'Deluxe', 'is_active' => true]);
        foreach (['101' => 'ooo', '102' => 'ooo', '103' => 'vacant_ready'] as $number => $code) {
            Room::create(['room_number' => $number, 'room_form_id' => $form->id, 'room_class_id' => $class->id, 'floor' => 1, 'room_status_code' => $code]);
        }
        // 101: có khách đang ở nhưng rooms ghi sai OOO; 102: OOO chỉnh tay, không có khách
        $this->createBookingRoom('101', $class->id, $status->booking_status_id, BookingRoom::STATUS_CHECKED_IN);

        $this->getJson('/api/rooms/stats?date=2026-09-04')->assertSuccessful()
            ->assertJsonPath('data.ooo', 1)
            ->assertJsonPath('data.occupied_current', 1)
            ->assertJsonPath('data.occupied_projected', 1);
    }

    /**
     * HKT1 04/09: phòng 207 (OOO) / 208 (OOS) đã mở khóa nhưng end_date còn tới 05/09,
     * khách đã nhận phòng -> thẻ Đang ở 25 trong khi danh sách đang ở 27.
     */
    public function test_inhouse_room_with_unlocked_lock_still_spanning_date_is_counted(): void
    {
        $this->actingAs(User::factory()->create());
        DB::table('booking_statuses')->insert([['id' => 0, 'name' => 'Reservation'], ['id' => 1, 'name' => 'Checked In'], ['id' => 2, 'name' => 'Checked Out']]);
        \App\Models\SystemDateRoll::create(['system_date' => '2026-09-04', 'actual_date' => now(), 'shift' => '1', 'username' => 'test']);
        $status = RegistrationStatus::create(['booking_status_id' => 1, 'name' => 'Confirmed', 'is_availability' => true]);
        $form = RoomForm::create(['name' => 'Double']);
        $class = RoomClass::create(['code' => 'DLX', 'name' => 'Deluxe', 'is_active' => true]);
        foreach (['207', '208', '209'] as $number) {
            Room::create(['room_number' => $number, 'room_form_id' => $form->id, 'room_class_id' => $class->id, 'floor' => 2, 'room_status_code' => 'occupied_dirty']);
        }
        foreach (['207' => 'OOO', '208' => 'OOS'] as $number => $type) {
            RoomLock::create([
                'room_number' => $number, 'start_date' => '2026-08-31 10:53:24', 'end_date' => '2026-09-05 23:59:59',
                'reason' => 'test', 'status' => 'Done', 'lock_type' => $type, 'is_active' => RoomLock::STATUS_UNLOCKED,
                'unlocked_at' => now(),
            ]);
        }
        foreach (['207', '208', '209'] as $number) {
            $this->createBookingRoom($number, $class->id, $status->booking_status_id, BookingRoom::STATUS_CHECKED_IN);
        }

        $this->getJson('/api/rooms/stats?date=2026-09-04')->assertSuccessful()
            ->assertJsonPath('data.occupied_current', 3)
            ->assertJsonPath('data.ooo', 0)
            ->assertJsonPath('data.oos', 0);
    }

    /**
     * Dòng 392 (HKT1 04/09): 807 (tick Day Use), 205, 405 (không tick) chưa nhận phòng, ngày đến = ngày đi
     * -> đều là phòng đi; danh sách phòng chưa trả có đủ; phòng ở cuối ngày không đổi.
     */
    public function test_same_day_reservations_count_as_departures_with_or_without_day_use_flag(): void
    {
        $this->actingAs(User::factory()->create());
        DB::table('booking_statuses')->insert([['id' => 0, 'name' => 'Reservation'], ['id' => 1, 'name' => 'Checked In'], ['id' => 2, 'name' => 'Checked Out']]);
        \App\Models\SystemDateRoll::create(['system_date' => '2026-09-04', 'actual_date' => now(), 'shift' => '1', 'username' => 'test']);
        $status = RegistrationStatus::create(['booking_status_id' => 1, 'name' => 'Confirmed', 'is_availability' => true]);
        $form = RoomForm::create(['name' => 'Double']);
        $class = RoomClass::create(['code' => 'DLX', 'name' => 'Deluxe', 'is_active' => true]);
        foreach (['101', '102', '205', '405', '807', '406'] as $number) {
            Room::create(['room_number' => $number, 'room_form_id' => $form->id, 'room_class_id' => $class->id, 'floor' => 1, 'room_status_code' => 'vacant_ready']);
        }

        // 101 ở tiếp, 102 đến hạn trả hôm nay
        $this->createBookingRoom('101', $class->id, $status->booking_status_id, BookingRoom::STATUS_CHECKED_IN);
        $this->createBookingRoom('102', $class->id, $status->booking_status_id, BookingRoom::STATUS_CHECKED_IN)
            ->update(['departure_date' => '2026-09-04']);
        foreach (['205' => false, '405' => false, '807' => true] as $number => $dayUse) {
            $this->createBookingRoom($number, $class->id, $status->booking_status_id, BookingRoom::STATUS_BOOKED)
                ->update(['arrival_date' => '2026-09-04', 'departure_date' => '2026-09-04', 'is_day_use' => $dayUse]);
        }
        // 406 đến hôm nay ở qua đêm: là phòng đến, không phải phòng đi
        $this->createBookingRoom('406', $class->id, $status->booking_status_id, BookingRoom::STATUS_BOOKED)
            ->update(['arrival_date' => '2026-09-04', 'departure_date' => '2026-09-07']);

        $this->getJson('/api/rooms/stats?date=2026-09-04')->assertSuccessful()
            ->assertJsonPath('data.departures_pending', 4)
            ->assertJsonPath('data.departures_total', 4)
            ->assertJsonPath('data.arrivals_total', 4)
            ->assertJsonPath('data.occupied_current', 2)
            // Cuối ngày = 2 + 4 - 4 = 2 (101 ở tiếp + 406 ở qua đêm)
            ->assertJsonPath('data.occupied_projected', 2);

        $rooms = collect($this->getJson('/api/bookings?arrival_date=2026-09-04&status=0,1,2&list_mode=departures&stay_only=1&per_page=100')
            ->assertSuccessful()
            ->json('data'))
            ->flatMap(fn ($booking) => $booking['booking_rooms'] ?? [])
            ->pluck('room_number')
            ->sort()
            ->values()
            ->all();
        $this->assertSame(['102', '205', '405', '807'], $rooms);
    }

    /** Note khách (ô Đã đi 2/9, đúng 2/10): phòng đặt trong ngày chưa gán số phòng vẫn là phòng chưa trả như danh sách. */
    public function test_unassigned_same_day_reservation_counts_in_departure_total_like_pending_list(): void
    {
        $this->actingAs(User::factory()->create());
        DB::table('booking_statuses')->insert([['id' => 0, 'name' => 'Reservation'], ['id' => 1, 'name' => 'Checked In'], ['id' => 2, 'name' => 'Checked Out']]);
        SystemDateRoll::create(['system_date' => '2026-09-04', 'actual_date' => now(), 'shift' => '1', 'username' => 'test']);
        $status = RegistrationStatus::create(['booking_status_id' => 1, 'name' => 'Confirmed', 'is_availability' => true]);
        $form = RoomForm::create(['name' => 'Double']);
        $class = RoomClass::create(['code' => 'DLX', 'name' => 'Deluxe', 'is_active' => true]);
        foreach (['101', '102', '103'] as $number) {
            Room::create(['room_number' => $number, 'room_form_id' => $form->id, 'room_class_id' => $class->id, 'floor' => 1, 'room_status_code' => 'vacant_ready']);
        }

        // 101 đã trả hôm nay, 102 đang ở đến hạn trả hôm nay, 103 ở tiếp
        $this->createBookingRoom('101', $class->id, $status->booking_status_id, BookingRoom::STATUS_CHECKED_OUT)
            ->update(['departure_date' => '2026-09-04', 'CheckoutDate' => '2026-09-04 10:00:00']);
        $this->createBookingRoom('102', $class->id, $status->booking_status_id, BookingRoom::STATUS_CHECKED_IN)
            ->update(['departure_date' => '2026-09-04']);
        $this->createBookingRoom('103', $class->id, $status->booking_status_id, BookingRoom::STATUS_CHECKED_IN);
        // Đặt trong ngày (đến = đi = hôm nay) chưa gán số phòng
        $unassigned = $this->createBookingRoom('101', $class->id, $status->booking_status_id, BookingRoom::STATUS_BOOKED);
        $unassigned->update(['room_number' => null, 'arrival_date' => '2026-09-04', 'departure_date' => '2026-09-04']);

        $listed = collect($this->getJson('/api/bookings?arrival_date=2026-09-04&status=0,1,2&list_mode=departures&stay_only=1&per_page=100')
            ->assertSuccessful()
            ->json('data'))
            ->flatMap(fn ($booking) => $booking['booking_rooms'] ?? [])
            ->pluck('id');
        $this->assertTrue($listed->contains($unassigned->id), 'danh sách Phòng chưa trả có phòng chưa gán số');

        $this->getJson('/api/rooms/stats?date=2026-09-04')->assertSuccessful()
            ->assertJsonPath('data.departures_checked_out', 1)
            ->assertJsonPath('data.departures_pending', 2)
            ->assertJsonPath('data.departures_total', 3);
    }

    /** Mở khóa lúc giờ thật nhỏ hơn giờ bắt đầu khóa cùng ngày nghiệp vụ vẫn phải cắt ngày kết thúc. */
    public function test_unlock_end_date_uses_business_date_not_wall_clock(): void
    {
        $lock = new RoomLock(['start_date' => '2026-08-31 10:53:24', 'end_date' => '2026-09-05 23:59:59']);

        // Ngày hệ thống 31/08, giờ thật 10:44 (trước 10:53) -> cắt về giờ bắt đầu, không giữ tới 05/09.
        $this->assertSame('2026-08-31 10:53:24', RoomLock::unlockEndDate($lock, '2026-08-31 10:44:03'));
        // Mở khóa ngày sau -> cắt về lúc mở khóa.
        $this->assertSame('2026-09-01 10:44:03', RoomLock::unlockEndDate($lock, '2026-09-01 10:44:03'));
        // Khóa tương lai -> không đổi.
        $this->assertNull(RoomLock::unlockEndDate($lock, '2026-08-30 15:00:00'));
        // Khóa đã kết thúc trước lúc mở -> không kéo dài.
        $ended = new RoomLock(['start_date' => '2026-08-31 08:00:00', 'end_date' => '2026-08-31 09:00:00']);
        $this->assertNull(RoomLock::unlockEndDate($ended, '2026-08-31 10:44:03'));
    }

    public function test_bulk_unlock_cuts_end_date_when_wall_clock_is_before_lock_start(): void
    {
        // 09/12: mở khóa phòng cần quyền Xóa của màn Khóa phòng.
        $user = User::factory()->create();
        $role = \App\Models\Role::firstOrCreate(['code' => 'test_lock_admin'], ['name' => 'test_lock_admin', 'level' => 3, 'is_active' => true]);
        $user->roles()->attach($role->id, ['system_branch_id' => null]);
        foreach (['view' => 'view', 'add' => 'create', 'edit' => 'edit', 'delete' => 'delete'] as $action => $suffix) {
            $permission = \App\Models\Permission::firstOrCreate(['code' => "fo.room_lock.$suffix"], [
                'name' => "Khóa phòng $action", 'module' => 'FO', 'application_code' => 'PMS', 'screen_code' => 'fo.room_lock', 'action' => $action,
            ]);
            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }
        $this->actingAs($user);
        \App\Models\SystemDateRoll::create(['system_date' => '2026-08-31', 'actual_date' => now(), 'shift' => '1', 'username' => 'test']);
        $form = RoomForm::create(['name' => 'Double']);
        $class = RoomClass::create(['code' => 'DLX', 'name' => 'Deluxe', 'is_active' => true]);
        Room::create(['room_number' => '207', 'room_form_id' => $form->id, 'room_class_id' => $class->id, 'floor' => 2, 'room_status_code' => 'ooo']);
        $lock = RoomLock::create([
            'room_number' => '207', 'start_date' => '2026-08-31 10:53:24', 'end_date' => '2026-09-05 23:59:59',
            'reason' => 'hư tivi', 'status' => 'Active', 'lock_type' => 'OOO', 'is_active' => RoomLock::STATUS_ACTIVE,
        ]);

        \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2026-10-26 10:44:03', 'Asia/Ho_Chi_Minh'));
        try {
            $this->postJson('/api/room-locks/bulk-unlock', ['lock_ids' => [$lock->id]])->assertSuccessful();
        } finally {
            \Carbon\Carbon::setTestNow();
        }

        $lock->refresh();
        $this->assertSame(RoomLock::STATUS_UNLOCKED, $lock->is_active);
        $this->assertSame('2026-08-31 10:53:24', $lock->end_date->format('Y-m-d H:i:s'));
    }

    /**
     * Room map xem tương lai (note 30/10): thẻ Đi / Đang ở phải theo ngày xem, không lấy phòng
     * đang check-in của ngày hệ thống có ngày đi trước ngày xem.
     */
    public function test_future_view_counts_departures_and_inhouse_of_the_viewed_date_only(): void
    {
        DB::table('booking_statuses')->insert([
            ['id' => 0, 'name' => 'Reservation'], ['id' => 1, 'name' => 'Checked In'], ['id' => 2, 'name' => 'Checked Out'],
        ]);
        SystemDateRoll::create(['system_date' => '2026-08-04', 'actual_date' => now(), 'shift' => '1', 'username' => 'room_stats_test']);
        $registrationStatus = RegistrationStatus::create(['booking_status_id' => 1, 'name' => 'Confirmed', 'is_availability' => true]);
        $form = RoomForm::create(['name' => 'Double']);
        $class = RoomClass::create(['code' => 'DLX', 'name' => 'Deluxe', 'is_active' => true]);
        foreach (['101', '102'] as $number) {
            Room::create(['room_number' => $number, 'room_form_id' => $form->id, 'room_class_id' => $class->id, 'floor' => 1, 'room_status_code' => 'vacant_ready']);
        }
        $booking = Booking::create([
            'booking_name' => 'Future stats', 'booking_date' => '2026-08-03', 'arrival_date' => '2026-08-03', 'departure_date' => '2026-08-09',
            'num_of_days' => 6, 'status' => Booking::STATUS_CHECKIN, 'registration_status_id' => $registrationStatus->booking_status_id, 'created_by' => 'room_stats_test',
        ]);
        // Phòng 101 đang ở (check-in), đi ngày 06; phòng 102 đặt trước 07 -> 09.
        BookingRoom::create(['booking_id' => $booking->id, 'room_number' => '101', 'room_class_id' => $class->id,
            'arrival_date' => '2026-08-03', 'departure_date' => '2026-08-06', 'status' => BookingRoom::STATUS_CHECKED_IN]);
        BookingRoom::create(['booking_id' => $booking->id, 'room_number' => '102', 'room_class_id' => $class->id,
            'arrival_date' => '2026-08-07', 'departure_date' => '2026-08-09', 'status' => BookingRoom::STATUS_BOOKED]);

        $stats = fn (string $date) => app(\App\Services\RoomOccupancyStatisticsService::class)->calculate(\Carbon\Carbon::parse($date));

        $this->assertSame(1, $stats('2026-08-05')['occupied_current']);
        $this->assertSame(0, $stats('2026-08-05')['departures_total']);
        $this->assertSame(1, $stats('2026-08-06')['departures_total']);   // 101 đi đúng ngày 06
        // Dòng 151 (note 01/12): phòng có ngày đi = ngày xem vẫn đếm là đang ở; cuối ngày thì không còn.
        $this->assertSame(1, $stats('2026-08-06')['occupied_current']);
        $this->assertSame(0, $stats('2026-08-06')['occupied_projected']);
        $this->assertSame(0, $stats('2026-08-06')['departures_checked_out']);
        $this->assertSame(0, $stats('2026-08-07')['arrivals_checked_in']);
        $this->assertSame(0, $stats('2026-08-07')['departures_total']);   // 101 đã đi từ 06, không tính lại
        // Ngày 07: 102 mới đến -> thuộc Đến, chưa phải Đang ở (khớp ô phòng/danh sách), nhưng có trong dự kiến cuối ngày.
        $this->assertSame(0, $stats('2026-08-07')['occupied_current']);
        $this->assertSame(1, $stats('2026-08-07')['occupied_projected']);
        $this->assertSame(1, $stats('2026-08-08')['occupied_current']);   // chỉ 102 dự kiến ở, không lấy 101
        $this->assertSame(1, $stats('2026-08-09')['departures_total']);   // 102 dự kiến đi
        $this->assertSame(0, $stats('2026-08-10')['occupied_current']);
    }

    /** Note 22/12: phòng có khách đi đúng ngày bị khóa OOO vẫn là phòng đi, khớp danh sách Phòng chưa trả. */
    public function test_departures_include_rooms_locked_on_the_departure_date(): void
    {
        DB::table('booking_statuses')->insert([
            ['id' => 0, 'name' => 'Reservation'], ['id' => 1, 'name' => 'Checked In'], ['id' => 2, 'name' => 'Checked Out'],
        ]);
        SystemDateRoll::create(['system_date' => '2026-09-05', 'actual_date' => now(), 'shift' => '1', 'username' => 'room_stats_test']);
        $registrationStatus = RegistrationStatus::create(['booking_status_id' => 1, 'name' => 'Confirmed', 'is_availability' => true]);
        $form = RoomForm::create(['name' => 'Double']);
        $class = RoomClass::create(['code' => 'DLX', 'name' => 'Deluxe', 'is_active' => true]);
        $booking = Booking::create([
            'booking_name' => 'Locked departure', 'booking_date' => '2026-09-05', 'arrival_date' => '2026-09-05', 'departure_date' => '2026-09-06',
            'num_of_days' => 1, 'status' => Booking::STATUS_CHECKIN, 'registration_status_id' => $registrationStatus->booking_status_id, 'created_by' => 'room_stats_test',
        ]);
        foreach (['106', '205'] as $number) {
            Room::create(['room_number' => $number, 'room_form_id' => $form->id, 'room_class_id' => $class->id, 'floor' => 1, 'room_status_code' => 'occupied_ready']);
            BookingRoom::create(['booking_id' => $booking->id, 'room_number' => $number, 'room_class_id' => $class->id,
                'arrival_date' => '2026-09-05', 'departure_date' => '2026-09-06', 'status' => BookingRoom::STATUS_CHECKED_IN, 'adults' => 2]);
        }
        RoomLock::create([
            'room_number' => '205', 'start_date' => '2026-09-06 00:00:00', 'end_date' => '2026-09-06 23:59:59',
            'reason' => 'bảo trì', 'status' => 'New', 'lock_type' => 'OOO', 'is_active' => RoomLock::STATUS_ACTIVE,
        ]);

        $stats = app(\App\Services\RoomOccupancyStatisticsService::class)->calculate(\Carbon\Carbon::parse('2026-09-06'));

        $this->assertSame(1, $stats['ooo']);
        $this->assertSame(2, $stats['departures_total']);
        $this->assertSame(4, $stats['departures_total_pax']);
        $this->assertSame(2, $stats['departures_pending']);
        // Phòng khóa không nằm trong "Đang ở" nên cũng không bị trừ khỏi dự kiến cuối ngày.
        $this->assertSame(1, $stats['occupied_current']);
        $this->assertSame(0, $stats['occupied_projected']);
    }

    /**
     * Checklist Sơ đồ phòng › Đã đi ("số liệu còn lỗi ở trường hợp phòng có ngày đến = ngày đi"):
     * một phòng trả khách rồi bán tiếp lượt trong ngày (đến = đi) thì có 2 lượt đi / 2 lượt đến,
     * thẻ phải đếm theo từng lượt như danh sách và legacy sp_178 (count(*) SP2100).
     */
    public function test_same_room_with_two_stays_in_one_day_counts_each_departure_and_arrival(): void
    {
        DB::table('booking_statuses')->insert([
            ['id' => 0, 'name' => 'Reservation'], ['id' => 1, 'name' => 'Checked In'], ['id' => 2, 'name' => 'Checked Out'],
        ]);
        SystemDateRoll::create(['system_date' => '2026-08-31', 'actual_date' => now(), 'shift' => '1', 'username' => 'room_stats_test']);
        $registrationStatus = RegistrationStatus::create(['booking_status_id' => 1, 'name' => 'Confirmed', 'is_availability' => true]);
        $form = RoomForm::create(['name' => 'Double']);
        $class = RoomClass::create(['code' => 'DLX', 'name' => 'Deluxe', 'is_active' => true]);
        Room::create(['room_number' => '107', 'room_form_id' => $form->id, 'room_class_id' => $class->id, 'floor' => 1, 'room_status_code' => 'vacant_ready']);
        $booking = Booking::create([
            'booking_name' => 'Two stays', 'booking_date' => '2026-08-30', 'arrival_date' => '2026-08-30', 'departure_date' => '2026-08-31',
            'num_of_days' => 1, 'status' => Booking::STATUS_CHECKIN, 'registration_status_id' => $registrationStatus->booking_status_id, 'created_by' => 'room_stats_test',
        ]);
        // Lượt 1: ở 30 -> 31, đã trả ngày 31. Lượt 2: trong ngày 31 (đến = đi), đã trả ngày 31.
        foreach ([['2026-08-30', '2026-08-31'], ['2026-08-31', '2026-08-31']] as [$arrival, $departure]) {
            $stay = BookingRoom::create(['booking_id' => $booking->id, 'room_number' => '107', 'room_class_id' => $class->id,
                'arrival_date' => $arrival, 'departure_date' => $departure, 'actual_arrival_date' => $arrival, 'status' => BookingRoom::STATUS_CHECKED_OUT]);
            $stay->forceFill(['CheckoutDate' => '2026-08-31'])->save();
        }

        $stats = app(\App\Services\RoomOccupancyStatisticsService::class)->calculate(\Carbon\Carbon::parse('2026-08-31'));
        $this->assertSame(2, $stats['departures_checked_out']);
        $this->assertSame(2, $stats['departures_total']);
        $this->assertSame(1, $stats['arrivals_checked_in']);   // chỉ lượt 2 đến ngày 31
    }

    /**
     * Checklist Room map › Công suất: tổng phòng bỏ loại phòng ngưng dùng; phòng ở theo giờ có số khách;
     * dự báo cuối ngày tách COMP (giá 0đ + mã FOC) / HU trên cùng tập "Phòng ở".
     */
    public function test_statistics_popup_totals_and_forecast_breakdown(): void
    {
        DB::table('booking_statuses')->insert([
            ['id' => 0, 'name' => 'Reservation'], ['id' => 1, 'name' => 'Checked In'], ['id' => 2, 'name' => 'Checked Out'],
        ]);
        SystemDateRoll::create(['system_date' => '2026-08-10', 'actual_date' => now(), 'shift' => '1', 'username' => 'room_stats_test']);
        $registrationStatus = RegistrationStatus::create(['booking_status_id' => 1, 'name' => 'Confirmed', 'is_availability' => true]);
        $form = RoomForm::create(['name' => 'Double']);
        $active = RoomClass::create(['code' => 'DLX', 'name' => 'Deluxe', 'is_active' => true]);
        $inactive = RoomClass::create(['code' => 'DP', 'name' => 'Dự phòng', 'is_active' => false]);
        foreach (['101', '102', '103', '104', '105'] as $number) {
            Room::create(['room_number' => $number, 'room_form_id' => $form->id, 'room_class_id' => $active->id, 'floor' => 1, 'room_status_code' => 'vacant_ready']);
        }
        Room::create(['room_number' => '901', 'room_form_id' => $form->id, 'room_class_id' => $inactive->id, 'floor' => 9, 'room_status_code' => 'vacant_ready']);
        $booking = Booking::create([
            'booking_name' => 'Popup', 'booking_date' => '2026-08-09', 'arrival_date' => '2026-08-09', 'departure_date' => '2026-08-12',
            'num_of_days' => 3, 'status' => Booking::STATUS_CHECKIN, 'registration_status_id' => $registrationStatus->booking_status_id, 'created_by' => 'room_stats_test',
        ]);
        $stay = fn (string $room, float $rate, ?string $code, array $extra = []) => BookingRoom::create(array_merge([
            'booking_id' => $booking->id, 'room_number' => $room, 'room_class_id' => $active->id,
            'arrival_date' => '2026-08-09', 'departure_date' => '2026-08-12', 'actual_arrival_date' => '2026-08-09',
            'status' => BookingRoom::STATUS_CHECKED_IN, 'rate' => $rate, 'rate_code' => $code, 'adults' => 2,
        ], $extra));
        $stay('101', 500000, 'BAR');
        $stay('102', 0, 'FOC');          // COMP
        $stay('103', 0, 'BAR');          // Dòng 150 (note 27/11): giá 0đ là COMP
        $stay('104', 300000, 'HU');      // House use
        $stay('105', 400000, null, ['arrival_date' => '2026-08-10', 'departure_date' => '2026-08-10', 'actual_arrival_date' => '2026-08-10', 'is_day_use' => true, 'adults' => 3]);

        $stats = app(\App\Services\RoomOccupancyStatisticsService::class)->calculate(\Carbon\Carbon::parse('2026-08-10'));

        $this->assertSame(5, $stats['total_rooms']);       // bỏ phòng 901 thuộc loại phòng ngưng dùng
        $this->assertSame(5, $stats['saleable_rooms']);
        $this->assertSame(1, $stats['day_rooms']);
        $this->assertSame(3, $stats['day_rooms_pax']);
        // Dòng 150 (note 27/11): Phòng ở = đang ở (5) - chưa out (day use 105) + chưa in (0) = 4.
        $this->assertSame(4, $stats['occupied_projected']);
        $this->assertSame(2, $stats['forecast_comp_rooms']);        // 102, 103 giá 0đ
        $this->assertSame(1, $stats['forecast_hu_rooms']);
        $this->assertSame(1, $stats['forecast_internal_rooms']);    // Phòng nội bộ = mã giá HU
        $this->assertSame(1, $stats['forecast_chargeable_rooms']);  // 4 - COMP 2 - HU 1
        $this->assertSame(3, $stats['forecast_without_hu_rooms']);  // 4 - HU 1
        $this->assertSame(500000.0, (float) $stats['forecast_revenue']);

        // Khách đoàn / lẻ chỉ đếm các phòng dự kiến ở ngoài COMP và HU. Day Use 105 trả trong ngày.
        $this->assertSame(1, $stats['forecast_group_rooms']);
        $this->assertSame(2, $stats['forecast_group_pax']);
        $this->assertSame(0, $stats['forecast_retail_rooms']);
        $booking->forceFill(['is_master_room_rate' => false])->save();
        $stats = app(\App\Services\RoomOccupancyStatisticsService::class)->calculate(\Carbon\Carbon::parse('2026-08-10'));
        $this->assertSame(0, $stats['forecast_group_rooms']);
        $this->assertSame(1, $stats['forecast_retail_rooms']);
        $this->assertSame(2, $stats['forecast_retail_pax']);

        // Phòng có thể bán = tổng - OOO, không trừ OOS (legacy sp_136, popup hệ thống cũ).
        Room::create(['room_number' => '106', 'room_form_id' => $form->id, 'room_class_id' => $active->id, 'floor' => 1, 'room_status_code' => 'vacant_ready']);
        \App\Models\RoomLock::create([
            'room_number' => '106', 'lock_type' => 'OOS', 'start_date' => '2026-08-01', 'end_date' => '2026-08-30',
            'is_active' => 1, 'status' => 'Active', 'reason' => 'test',
        ]);
        $stats = app(\App\Services\RoomOccupancyStatisticsService::class)->calculate(\Carbon\Carbon::parse('2026-08-10'));
        $this->assertSame(6, $stats['total_rooms']);
        $this->assertSame(1, $stats['oos']);
        $this->assertSame(6, $stats['saleable_rooms']);
        $this->assertSame(2, $stats['vacant_projected']);
    }

    /** Dòng 150 (note 27/11): công thức Phòng ở cuối ngày, COMP/HU, số khách các dòng Trạng thái phòng. */
    public function test_row150_end_of_day_formula_comp_hu_and_pax(): void
    {
        DB::table('booking_statuses')->insert([
            ['id' => 0, 'name' => 'Reservation'], ['id' => 1, 'name' => 'Checked In'], ['id' => 2, 'name' => 'Checked Out'],
        ]);
        SystemDateRoll::create(['system_date' => '2026-08-10', 'actual_date' => now(), 'shift' => '1', 'username' => 'room_stats_test']);
        $registrationStatus = RegistrationStatus::create(['booking_status_id' => 1, 'name' => 'Confirmed', 'is_availability' => true]);
        $form = RoomForm::create(['name' => 'Double']);
        $class = RoomClass::create(['code' => 'DLX', 'name' => 'Deluxe', 'is_active' => true]);
        foreach (['101', '102', '103', '104', '105', '106', '107'] as $number) {
            Room::create(['room_number' => $number, 'room_form_id' => $form->id, 'room_class_id' => $class->id, 'floor' => 1, 'room_status_code' => 'vacant_ready']);
        }
        $walkIn = CustomerSource::create(['code' => 'WALKIN', 'name' => 'Khách vãng lai PMS']);
        $legacyWalkIn = CustomerSource::create(['code' => 'WI', 'name' => 'Khách vãng lai legacy']);
        $booking = Booking::create([
            'booking_name' => 'Row 150', 'booking_date' => '2026-08-09', 'arrival_date' => '2026-08-09', 'departure_date' => '2026-08-12',
            'num_of_days' => 3, 'status' => Booking::STATUS_CHECKIN, 'registration_status_id' => $registrationStatus->booking_status_id, 'created_by' => 'room_stats_test',
            'customer_source_id' => $walkIn->id, 'is_master_room_rate' => true,
        ]);
        $retailBooking = $booking->replicate()->fill(['customer_source_id' => $legacyWalkIn->id, 'is_master_room_rate' => false]);
        $retailBooking->save();
        $stay = fn (string $room, float $rate, ?string $code, array $extra = []) => BookingRoom::create(array_merge([
            'booking_id' => $booking->id, 'room_number' => $room, 'room_class_id' => $class->id,
            'arrival_date' => '2026-08-09', 'departure_date' => '2026-08-12', 'actual_arrival_date' => '2026-08-09',
            'status' => BookingRoom::STATUS_CHECKED_IN, 'rate' => $rate, 'rate_code' => $code, 'adults' => 2,
        ], $extra));
        $stay('101', 500000, 'BAR', ['planned_departure_date' => '2026-08-10']); // gia hạn hôm nay
        $stay('102', 0, 'BAR');                                          // COMP (giá 0đ)
        $stay('103', 300000, 'HU', ['planned_departure_date' => '2026-08-09']); // HU gia hạn từ hôm trước
        $stay('104', 500000, 'BAR', ['departure_date' => '2026-08-10']); // chưa out
        $stay('105', 400000, 'BAR', ['arrival_date' => '2026-08-10', 'departure_date' => '2026-08-10', 'actual_arrival_date' => '2026-08-10', 'is_day_use' => true]); // day use chưa out
        $stay('106', 500000, 'BAR', ['booking_id' => $retailBooking->id, 'arrival_date' => '2026-08-10', 'departure_date' => '2026-08-11', 'actual_arrival_date' => null, 'status' => BookingRoom::STATUS_BOOKED, 'adults' => 3]); // chưa in
        $stay('107', 500000, 'BAR', ['arrival_date' => '2026-08-08', 'departure_date' => '2026-08-12', 'actual_arrival_date' => '2026-08-08',
            'status' => BookingRoom::STATUS_CHECKED_OUT, 'adults' => 2])
            ->forceFill(['CheckoutDate' => '2026-08-10', 'NumOfDays' => 4, 'ActutalNumOfDays' => 2])->save(); // trả sớm

        $stats = app(\App\Services\RoomOccupancyStatisticsService::class)->calculate(\Carbon\Carbon::parse('2026-08-10'));

        $this->assertSame(5, $stats['occupied_current']);
        $this->assertSame(2, $stats['departures_pending']);
        $this->assertSame(1, $stats['arrivals_pending']);
        // Phòng ở = 5 - 2 + 1 = 4; pax = 10 - 4 + 3 = 9.
        $this->assertSame(4, $stats['occupied_projected']);
        $this->assertSame(9, $stats['occupied_projected_pax']);
        $this->assertSame(1, $stats['forecast_comp_rooms']);
        $this->assertSame(1, $stats['forecast_hu_rooms']);
        $this->assertSame(1, $stats['forecast_internal_rooms']);
        $this->assertSame(2, $stats['forecast_chargeable_rooms']);
        $this->assertSame(3, $stats['forecast_without_hu_rooms']);
        $this->assertSame(1, $stats['forecast_group_rooms']);
        $this->assertSame(2, $stats['forecast_group_pax']);
        $this->assertSame(1, $stats['forecast_retail_rooms']);
        $this->assertSame(3, $stats['forecast_retail_pax']);
        $this->assertSame(1, $stats['extended_stays']);
        $this->assertSame(2, $stats['extended_stays_pax']);
        $this->assertSame(2, $stats['walk_in_rooms']);
        $this->assertSame(5, $stats['walk_in_pax']);
        // Trả phòng sớm có số khách.
        $this->assertSame(1, $stats['early_departures']);
        $this->assertSame(2, $stats['early_departures_pax']);
    }
}
