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

/**
 * Task 655 (note 29/12): popup Thống kê (Room map) đếm "Phòng COMP" khớp BC Phòng miễn phí / Dự đoán bán phòng:
 * mã giá bắt đầu FOC hoặc giá phòng của ngày xem = 0 (ưu tiên dịch vụ RM của ngày đó), trừ phòng mã HU.
 */
class RoomMapPopupFreeRooms655Test extends TestCase
{
    use RefreshDatabase;

    public function test_popup_comp_rooms_match_free_room_reports(): void
    {
        $this->actingAs(User::factory()->create());
        DB::table('booking_statuses')->insert([
            ['id' => 0, 'name' => 'Reservation'], ['id' => 1, 'name' => 'Checked In'], ['id' => 2, 'name' => 'Checked Out'],
        ]);
        $day = '2026-08-10';
        SystemDateRoll::create(['system_date' => $day, 'actual_date' => now(), 'shift' => '1', 'username' => 'room_stats_655']);

        $registration = RegistrationStatus::create(['booking_status_id' => 1, 'name' => 'Confirmed', 'is_availability' => true]);
        $form = RoomForm::create(['name' => 'Double']);
        $roomClass = RoomClass::create(['code' => 'STD', 'name' => 'Standard', 'is_active' => true]);
        foreach (range(101, 120) as $number) {
            Room::create([
                'room_number' => (string) $number, 'room_form_id' => $form->id, 'room_class_id' => $roomClass->id,
                'floor' => 1, 'room_status_code' => 'vacant_ready',
            ]);
        }
        $booking = Booking::create([
            'booking_name' => 'Fixture 655', 'booking_date' => '2026-08-09',
            'arrival_date' => '2026-08-09', 'departure_date' => '2026-08-12',
            'registration_status_id' => $registration->booking_status_id,
            'status' => Booking::STATUS_CHECKIN, 'is_master_room_rate' => false, 'created_by' => 'room_stats_655',
        ]);
        $stay = fn (string $number, array $details = []) => BookingRoom::create(array_replace([
            'booking_id' => $booking->id, 'room_number' => $number, 'room_class_id' => $roomClass->id,
            'arrival_date' => '2026-08-09', 'departure_date' => '2026-08-12',
            'actual_arrival_date' => '2026-08-09', 'status' => BookingRoom::STATUS_CHECKED_IN,
            'rate' => 500000, 'rate_code' => 'BAR', 'adults' => 2,
        ], $details));
        $roomRateOfDay = fn (BookingRoom $room, float $amount) => DB::table('booking_room_services')->insert([
            'booking_room_id' => $room->id, 'service_code' => 'RM', 'service_name' => 'Room', 'service_date' => $day,
            'quantity' => 1, 'rate' => $amount, 'total_amount' => $amount, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $stay('101', ['rate' => 0, 'rate_code' => null]);           // giá 0, không mã giá -> miễn phí
        $stay('102', ['rate_code' => 'FOC OWNER']);                  // mã FOC... -> miễn phí
        $stay('103', ['rate' => 0, 'rate_code' => 'FOC']);           // FOC 0đ -> miễn phí
        $roomRateOfDay($stay('104'), 0);                             // RM ngày xem = 0 -> miễn phí
        $stay('105', ['rate' => 0, 'rate_code' => 'HU']);            // phòng nội bộ, không phải COMP
        $roomRateOfDay($stay('106', ['rate' => 0]), 300000);         // RM ngày xem có giá -> không miễn phí
        $stay('107');                                                // phòng có giá

        $this->getJson("/api/rooms/stats?date={$day}&view=room_map_popup")->assertOk()
            ->assertJsonPath('data.occupied_projected', 7)
            ->assertJsonPath('data.forecast_comp_rooms', 4)
            ->assertJsonPath('data.forecast_comp_pax', 8)
            ->assertJsonPath('data.forecast_hu_rooms', 1)
            ->assertJsonPath('data.forecast_chargeable_rooms', 2)
            ->assertJsonPath('data.forecast_without_hu_rooms', 6);
    }
}
