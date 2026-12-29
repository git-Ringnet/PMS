<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingRoom;
use App\Models\RegistrationStatus;
use App\Models\Room;
use App\Models\RoomClass;
use App\Models\RoomForm;
use App\Models\SystemDateRoll;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RoomMapPopupStatistics501Test extends TestCase
{
    use RefreshDatabase;

    public function test_popup_uses_legacy_flags_and_counts_stays_without_changing_standard_stats(): void
    {
        $this->actingAs(User::factory()->create());
        DB::table('booking_statuses')->insert([
            ['id' => 0, 'name' => 'Reservation'], ['id' => 1, 'name' => 'Checked In'], ['id' => 2, 'name' => 'Checked Out'],
        ]);
        $day = '2026-08-10';
        SystemDateRoll::create(['system_date' => $day, 'actual_date' => now(), 'shift' => '1', 'username' => 'room_stats_test']);

        $registration = RegistrationStatus::create(['booking_status_id' => 1, 'name' => 'Confirmed', 'is_availability' => true]);
        $form = RoomForm::create(['name' => 'Double']);
        $roomClass = RoomClass::create(['code' => 'STD', 'name' => 'Standard', 'is_active' => true]);
        $legacyExcluded = RoomClass::create(['code' => 'OLD', 'name' => 'Legacy excluded', 'is_active' => true]);
        $legacyExcluded->forceFill(['legacy_is_day_use' => false])->save();

        foreach (range(101, 280) as $number) {
            Room::create([
                'room_number' => (string) $number, 'room_form_id' => $form->id,
                'room_class_id' => $number === 108 ? $legacyExcluded->id : $roomClass->id,
                'floor' => 1, 'room_status_code' => $number >= 278 ? 'ooo' : 'vacant_ready',
            ]);
        }

        $booking = function (bool $git, ?bool $walkIn, string $bookingDate = '2026-08-09') use ($registration): Booking {
            $booking = Booking::create([
                'booking_name' => 'Fixture 501', 'booking_date' => $bookingDate,
                'arrival_date' => '2026-08-09', 'departure_date' => '2026-08-12',
                'registration_status_id' => $registration->booking_status_id,
                'status' => Booking::STATUS_CHECKIN, 'is_master_room_rate' => $git,
                'created_by' => 'room_stats_test',
            ]);
            $booking->forceFill(['legacy_walk_in' => $walkIn])->save();

            return $booking;
        };
        $stay = fn (Booking $booking, ?string $number, array $details = []) => BookingRoom::create(array_replace([
            'booking_id' => $booking->id, 'room_number' => $number, 'room_class_id' => $roomClass->id,
            'arrival_date' => '2026-08-09', 'departure_date' => '2026-08-12',
            'actual_arrival_date' => '2026-08-09', 'status' => BookingRoom::STATUS_CHECKED_IN,
            'rate' => 500000, 'rate_code' => 'BAR', 'adults' => 2,
        ], $details));

        $legacyGroup = $booking(false, false);
        $legacyRetail = $booking(true, true);
        $pmsGroup = $booking(true, null);
        $pmsRetail = $booking(false, null);
        $todayBooking = $booking(false, null, $day);
        $stay($legacyGroup, '101', ['rate' => 0]);
        $stay($legacyGroup, '102', ['rate_code' => 'FOC', 'rate' => 0]);
        $stay($legacyRetail, '103', ['rate_code' => 'FOC', 'children_qty' => 1]);
        $stay($legacyGroup, '104', ['rate_code' => 'HU', 'rate' => 0]);
        $stay($pmsGroup, '105');
        $dayUse = ['arrival_date' => $day, 'departure_date' => $day, 'actual_arrival_date' => null, 'is_day_use' => true];
        $stay($todayBooking, '106', $dayUse + ['status' => BookingRoom::STATUS_BOOKED]);
        $stay($todayBooking, '106', $dayUse + ['status' => BookingRoom::STATUS_CHECKED_OUT, 'adults' => 3, 'CheckoutDate' => $day]);
        $overnight = $stay($pmsRetail, '107', [
            'arrival_date' => $day, 'departure_date' => '2026-08-11', 'actual_arrival_date' => null, 'status' => BookingRoom::STATUS_BOOKED,
        ]);
        // Preserve an inconsistent imported flag to exercise the date check.
        $overnight->forceFill(['is_day_use' => true])->saveQuietly();
        $stay($legacyGroup, '108', ['room_class_id' => $legacyExcluded->id]);
        $stay($pmsRetail, null, [
            'room_class_id' => $legacyExcluded->id, 'arrival_date' => $day,
            'actual_arrival_date' => null, 'status' => BookingRoom::STATUS_BOOKED,
        ]);
        $stay($legacyGroup, '109', ['departure_date' => $day, 'children_qty' => 1]);
        foreach (range(110, 122) as $number) {
            $stay($pmsRetail, (string) $number, ['departure_date' => $day]);
        }
        foreach (range(123, 131) as $number) {
            $stay($pmsRetail, (string) $number);
        }
        foreach (['132', '133'] as $number) {
            $stay($todayBooking, $number, $dayUse + ['status' => BookingRoom::STATUS_BOOKED]);
        }
        foreach ([2, 3] as $adults) {
            $stay($pmsRetail, '134', [
                'status' => BookingRoom::STATUS_CHECKED_OUT, 'adults' => $adults, 'children_qty' => 1, 'babies' => 1,
            ])->forceFill(['CheckoutDate' => $day, 'NumOfDays' => 3, 'ActutalNumOfDays' => 1])->saveQuietly();
        }

        $this->getJson("/api/rooms/stats?date={$day}")->assertOk()
            ->assertJsonPath('data.total_rooms', 180)
            ->assertJsonPath('data.occupied_projected', 17)
            ->assertJsonPath('data.vacant_projected', 160)
            ->assertJsonPath('data.early_departures', 1)
            ->assertJsonPath('data.forecast_comp_rooms', 2)
            ->assertJsonPath('data.forecast_group_rooms', 2)
            ->assertJsonPath('data.forecast_group_pax', 5)
            ->assertJsonPath('data.same_day_reservations', 3)
            ->assertJsonMissingPath('data.physical_room_numbers');

        $popup = $this->getJson("/api/rooms/stats?date={$day}&view=room_map_popup")->assertOk()
            ->assertJsonPath('data.total_rooms', 179)
            ->assertJsonPath('data.ooo', 3)
            ->assertJsonPath('data.saleable_rooms', 176)
            ->assertJsonPath('data.occupied_projected', 15)
            ->assertJsonPath('data.vacant_projected', 161)
            ->assertJsonPath('data.departures_pending', 17)
            ->assertJsonPath('data.early_departures', 2)
            ->assertJsonPath('data.early_departures_pax', 5)
            ->assertJsonPath('data.day_rooms', 4)
            ->assertJsonPath('data.day_rooms_pax', 9)
            ->assertJsonPath('data.same_day_reservations', 4)
            ->assertJsonPath('data.same_day_reservations_pax', 9)
            // Task 655 (note 29/12): COMP gồm 101 (giá 0), 102 (FOC 0đ), 103 (mã FOC) như BC Phòng miễn phí.
            ->assertJsonPath('data.forecast_comp_rooms', 3)
            ->assertJsonPath('data.forecast_hu_rooms', 1)
            ->assertJsonPath('data.forecast_chargeable_rooms', 11)
            ->assertJsonPath('data.forecast_without_hu_rooms', 14)
            ->assertJsonPath('data.forecast_group_rooms', 5)
            ->assertJsonPath('data.forecast_group_pax', 10)
            ->assertJsonPath('data.forecast_retail_rooms', 27)
            ->assertJsonPath('data.forecast_retail_pax', 54);

        $this->assertNotContains('108', array_map('strval', $popup->json('data.physical_room_numbers')));
        $this->assertArrayNotHasKey('legacy_is_day_use', $legacyExcluded->toArray());
        $this->assertArrayNotHasKey('legacy_walk_in', $legacyRetail->toArray());

        Room::where('room_number', '277')->update(['room_status_code' => 'oos']);

        $this->getJson("/api/rooms/stats?date={$day}&view=room_map_popup")->assertOk()
            ->assertJsonPath('data.oos', 1)
            ->assertJsonPath('data.saleable_rooms', 176)
            ->assertJsonPath('data.occupied_projected', 15)
            ->assertJsonPath('data.vacant_projected', 160);

        $this->getJson("/api/rooms/stats?date={$day}")->assertOk()
            ->assertJsonPath('data.oos', 1)
            ->assertJsonPath('data.vacant_projected', 160);
    }

    public function test_popup_edge_cases_for_inactive_unassigned_overdue_booked_booking_day_use_and_future_date(): void
    {
        $this->actingAs(User::factory()->create());
        DB::table('booking_statuses')->insert([
            ['id' => 0, 'name' => 'Reservation'], ['id' => 1, 'name' => 'Checked In'], ['id' => 2, 'name' => 'Checked Out'],
        ]);
        $day = '2026-08-10';
        $futureDay = '2026-08-12';
        SystemDateRoll::create(['system_date' => $day, 'actual_date' => now(), 'shift' => '1', 'username' => 'room_stats_test']);

        $registration = RegistrationStatus::create(['booking_status_id' => 1, 'name' => 'Confirmed', 'is_availability' => true]);
        $form = RoomForm::create(['name' => 'Double']);
        $activeClass = RoomClass::create(['code' => 'STD', 'name' => 'Standard', 'is_active' => true]);
        $inactiveClass = RoomClass::create(['code' => 'OFF', 'name' => 'Inactive Class', 'is_active' => false]);
        $legacyExcluded = RoomClass::create(['code' => 'OLD', 'name' => 'Legacy Excluded', 'is_active' => true]);
        $legacyExcluded->forceFill(['legacy_is_day_use' => false])->save();

        foreach (['101', '102', '103'] as $number) {
            Room::create([
                'room_number' => $number, 'room_form_id' => $form->id,
                'room_class_id' => $number === '103' ? $legacyExcluded->id : $activeClass->id,
                'floor' => 1, 'room_status_code' => 'vacant_ready',
            ]);
        }

        // 1) Unassigned BOOKED thuộc loại phòng ngưng sử dụng (is_active = false) bị loại khỏi dự báo/đến.
        $inactiveBooking = Booking::create([
            'booking_name' => 'Inactive Unassigned', 'booking_date' => $day,
            'arrival_date' => $day, 'departure_date' => '2026-08-13',
            'registration_status_id' => $registration->booking_status_id,
            'status' => Booking::STATUS_RESERVATION, 'is_master_room_rate' => false,
            'created_by' => 'room_stats_test',
        ]);
        BookingRoom::create([
            'booking_id' => $inactiveBooking->id, 'room_number' => null, 'room_class_id' => $inactiveClass->id,
            'arrival_date' => $day, 'departure_date' => '2026-08-13',
            'status' => BookingRoom::STATUS_BOOKED, 'rate' => 500000, 'adults' => 2,
        ]);

        // 2) Booking quá hạn chưa check-in (BOOKED ngày hôm trước) với FOC 0đ không đẩy COMP vượt occupied_projected.
        $overdueComp = Booking::create([
            'booking_name' => 'Overdue FOC', 'booking_date' => '2026-08-08',
            'arrival_date' => '2026-08-09', 'departure_date' => '2026-08-11',
            'registration_status_id' => $registration->booking_status_id,
            'status' => Booking::STATUS_RESERVATION, 'is_master_room_rate' => false,
            'created_by' => 'room_stats_test',
        ]);
        BookingRoom::create([
            'booking_id' => $overdueComp->id, 'room_number' => '101', 'room_class_id' => $activeClass->id,
            'arrival_date' => '2026-08-09', 'departure_date' => '2026-08-11',
            'status' => BookingRoom::STATUS_BOOKED, 'rate' => 0, 'rate_code' => 'FOC', 'adults' => 2,
        ]);

        // 3) Day Use chỉ đánh dấu trên booking header (bookings.is_day_use = 1, arrival = departure = $day).
        $headerDayUse = Booking::create([
            'booking_name' => 'Header Day Use', 'booking_date' => $day,
            'arrival_date' => $day, 'departure_date' => $day, 'num_of_days' => 0,
            'is_day_use' => true, 'registration_status_id' => $registration->booking_status_id,
            'status' => Booking::STATUS_CHECKOUT, 'is_master_room_rate' => false,
            'created_by' => 'room_stats_test',
        ]);
        BookingRoom::create([
            'booking_id' => $headerDayUse->id, 'room_number' => '102', 'room_class_id' => $activeClass->id,
            'arrival_date' => $day, 'departure_date' => $day, 'is_day_use' => false,
            'status' => BookingRoom::STATUS_CHECKED_OUT, 'rate' => 300000, 'adults' => 3, 'children_qty' => 1,
            'CheckoutDate' => $day, 'NumOfDays' => 0, 'ActutalNumOfDays' => 0,
        ]);

        // 4) Kiểm tra chế độ xem tương lai: phòng CHECKED_IN trả ở $day+1 không tính vào 2026-08-12; phòng BOOKED kéo dài 11->14 được tính.
        $departedBeforeFuture = Booking::create([
            'booking_name' => 'Inhouse Leaving Early', 'booking_date' => '2026-08-09',
            'arrival_date' => '2026-08-09', 'departure_date' => '2026-08-11',
            'registration_status_id' => $registration->booking_status_id,
            'status' => Booking::STATUS_CHECKIN, 'is_master_room_rate' => true,
            'created_by' => 'room_stats_test',
        ]);
        $departedBeforeFuture->forceFill(['legacy_walk_in' => false])->save();
        BookingRoom::create([
            'booking_id' => $departedBeforeFuture->id, 'room_number' => '101', 'room_class_id' => $activeClass->id,
            'arrival_date' => '2026-08-09', 'departure_date' => '2026-08-11',
            'actual_arrival_date' => '2026-08-09', 'status' => BookingRoom::STATUS_CHECKED_IN,
            'rate' => 500000, 'adults' => 2,
        ]);

        $futureSpanning = Booking::create([
            'booking_name' => 'Future Spanning Stay', 'booking_date' => $day,
            'arrival_date' => '2026-08-11', 'departure_date' => '2026-08-14',
            'registration_status_id' => $registration->booking_status_id,
            'status' => Booking::STATUS_RESERVATION, 'is_master_room_rate' => true,
            'created_by' => 'room_stats_test',
        ]);
        $futureSpanning->forceFill(['legacy_walk_in' => false])->save();
        BookingRoom::create([
            'booking_id' => $futureSpanning->id, 'room_number' => '102', 'room_class_id' => $activeClass->id,
            'arrival_date' => '2026-08-11', 'departure_date' => '2026-08-14',
            'status' => BookingRoom::STATUS_BOOKED, 'rate' => 700000, 'adults' => 2,
        ]);

        // Hiện tại: chỉ có 101 CHECKED_IN ở qua đêm; không lấy unassigned của inactiveClass và không lấy overdue FOC từ 09/08.
        $this->getJson("/api/rooms/stats?date={$day}&view=room_map_popup")->assertOk()
            ->assertJsonPath('data.total_rooms', 2)
            ->assertJsonPath('data.arrivals_pending', 0)
            ->assertJsonPath('data.occupied_projected', 1)
            ->assertJsonPath('data.forecast_comp_rooms', 0)
            ->assertJsonPath('data.day_rooms', 1)
            ->assertJsonPath('data.day_rooms_pax', 4)
            ->assertJsonPath('data.same_day_reservations', 1)
            ->assertJsonPath('data.same_day_reservations_pax', 4);

        // Tương lai (2026-08-12): chỉ có 102 (futureSpanning đoàn 2 người lớn) hiện diện; 101 đã đi từ 11/08 bị loại.
        $this->getJson("/api/rooms/stats?date={$futureDay}&view=room_map_popup")->assertOk()
            ->assertJsonPath('data.total_rooms', 2)
            ->assertJsonPath('data.occupied_current', 1)
            ->assertJsonPath('data.occupied_projected', 1)
            ->assertJsonPath('data.forecast_group_rooms', 1)
            ->assertJsonPath('data.forecast_group_pax', 2)
            ->assertJsonPath('data.forecast_retail_rooms', 0)
            ->assertJsonPath('data.vacant_projected', 1);
    }
}
