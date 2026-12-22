<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingRoom;
use App\Models\BookingRoomGuest;
use App\Models\Guest;
use App\Models\RoomClass;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Note 22/12: phòng đổi sang không ăn sáng thì khách trong phòng cũng phải không ăn sáng. */
class BookingRoomBreakfastSyncTest extends TestCase
{
    use RefreshDatabase;

    private function room(bool $breakfast): BookingRoom
    {
        DB::table('booking_statuses')->insertOrIgnore([['id' => 0, 'name' => 'Reservation'], ['id' => 1, 'name' => 'Checked In'], ['id' => 2, 'name' => 'Checked Out']]);
        $class = RoomClass::create(['code' => 'STD', 'name' => 'Standard', 'is_active' => true]);
        $booking = Booking::create(['booking_name' => 'BF', 'booking_date' => '2026-08-01', 'arrival_date' => '2026-08-05', 'departure_date' => '2026-08-08', 'status' => 0, 'created_by' => 'bf_user']);

        return BookingRoom::create(['booking_id' => $booking->id, 'room_class_id' => $class->id, 'arrival_date' => '2026-08-05', 'departure_date' => '2026-08-08', 'status' => BookingRoom::STATUS_BOOKED, 'breakfast' => $breakfast]);
    }

    private function guest(BookingRoom $room, int $status, bool $breakfast): BookingRoomGuest
    {
        return BookingRoomGuest::create(['booking_room_id' => $room->id, 'guest_id' => Guest::create(['full_name' => 'G'])->id, 'status' => $status, 'breakfast' => $breakfast]);
    }

    public function test_turning_room_breakfast_off_turns_it_off_for_guests_still_in_the_room(): void
    {
        $room = $this->room(true);
        $first = $this->guest($room, BookingRoomGuest::STATUS_ACTIVE, true);
        $second = $this->guest($room, BookingRoomGuest::STATUS_CHECKED_IN, true);
        $left = $this->guest($room, BookingRoomGuest::STATUS_CHECKED_OUT, true);

        $room->update(['breakfast' => false]);

        $this->assertFalse($first->fresh()->breakfast);
        $this->assertFalse($second->fresh()->breakfast);
        $this->assertTrue($left->fresh()->breakfast, 'Khách đã trả giữ nguyên lịch sử');
    }

    public function test_turning_room_breakfast_on_turns_it_on_for_guests(): void
    {
        $room = $this->room(false);
        $guest = $this->guest($room, BookingRoomGuest::STATUS_ACTIVE, false);

        $room->update(['breakfast' => true]);

        $this->assertTrue($guest->fresh()->breakfast);
    }

    public function test_command_lists_then_fixes_rooms_already_out_of_step(): void
    {
        $room = $this->room(false);
        $guest = $this->guest($room, BookingRoomGuest::STATUS_ACTIVE, true);

        $this->artisan('booking-rooms:sync-guest-breakfast')->expectsOutputToContain('Cần sửa (dry-run): 1 phòng')->assertSuccessful();
        $this->assertTrue($guest->fresh()->breakfast);

        $this->artisan('booking-rooms:sync-guest-breakfast', ['--apply' => true])->expectsOutputToContain('Đã sửa: 1 phòng')->assertSuccessful();
        $this->assertFalse($guest->fresh()->breakfast);
    }
}
