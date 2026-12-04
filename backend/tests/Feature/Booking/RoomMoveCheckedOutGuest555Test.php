<?php

namespace Tests\Feature\Booking;

use App\Models\Booking;
use App\Models\BookingRoom;
use App\Models\BookingRoomGuest;
use App\Models\Guest;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Room;
use App\Models\RoomClass;
use App\Models\RoomForm;
use App\Models\SystemDateRoll;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Dòng 555 (note 01/12): phòng có 2 khách, check out trước 1 khách rồi chuyển phòng.
 * Phòng cũ: mọi khách về 100. Phòng mới: khách đã check out giữ nguyên status 2 (cả booking_room_guests
 * lẫn guests.guest_status), số khách trong phòng = số khách thực tế đang ở.
 */
class RoomMoveCheckedOutGuest555Test extends TestCase
{
    use RefreshDatabase;

    private Booking $booking;
    private RoomClass $roomClass;
    private RoomForm $roomForm;

    protected function setUp(): void
    {
        parent::setUp();

        $user = User::factory()->create(['username' => 'move555']);
        $this->actingAs($user);
        DB::table('booking_statuses')->insertOrIgnore([
            ['id' => Booking::STATUS_RESERVATION, 'name' => 'Reservation'],
            ['id' => Booking::STATUS_CHECKIN, 'name' => 'Checked In'],
            ['id' => Booking::STATUS_CHECKOUT, 'name' => 'Checked Out'],
            ['id' => Booking::STATUS_DELETED, 'name' => 'Deleted'],
            ['id' => Booking::STATUS_NO_SHOW, 'name' => 'No Show'],
            ['id' => Booking::STATUS_TRANSFER, 'name' => 'Moved'],
        ]);
        SystemDateRoll::create(['system_date' => '2026-08-16 00:00:00', 'actual_date' => '2026-08-16 00:00:00', 'shift' => '1', 'username' => 'move555']);
        $this->booking = Booking::create([
            'booking_name' => 'Row 555', 'booking_date' => '2026-08-11', 'arrival_date' => '2026-08-11',
            'departure_date' => '2026-08-18', 'created_by' => 'move555', 'updated_by' => 'move555', 'status' => Booking::STATUS_CHECKIN,
        ]);
        $this->roomClass = RoomClass::create(['code' => 'M555', 'name' => 'Move 555', 'is_active' => true]);
        $this->roomForm = RoomForm::create(['name' => 'Move 555 Form']);
        foreach (['410', '907', '902'] as $number) {
            Room::create(['room_number' => $number, 'room_class_id' => $this->roomClass->id, 'room_form_id' => $this->roomForm->id, 'floor' => 4, 'status' => 'available']);
        }
        $role = Role::firstOrCreate(['code' => 'move555_role'], ['name' => 'Move 555', 'level' => 3, 'department_scope' => 'FO', 'is_active' => true]);
        $permission = Permission::firstOrCreate(['code' => 'fo.room.move'], ['name' => 'fo.room.move', 'module' => 'FO']);
        $role->permissions()->syncWithoutDetaching([$permission->id]);
        $user->roles()->syncWithoutDetaching([$role->id]);
    }

    /** Phòng đang ở có 1 khách đang ở (A) và 1 khách đã check out sớm hôm qua (B). */
    private function roomWithEarlyCheckout(string $number, Guest $stay, Guest $out): BookingRoom
    {
        $room = BookingRoom::create([
            'booking_id' => $this->booking->id, 'room_class_id' => $this->roomClass->id, 'RoomKind' => $this->roomForm->id,
            'room_number' => $number, 'arrival_date' => '2026-08-11', 'departure_date' => '2026-08-19', 'rate' => 1000000,
            'adults' => 1, 'status' => BookingRoom::STATUS_CHECKED_IN,
        ]);
        BookingRoomGuest::create(['booking_room_id' => $room->id, 'guest_id' => $stay->id, 'is_primary' => true, 'status' => BookingRoomGuest::STATUS_CHECKED_IN]);
        BookingRoomGuest::create([
            'booking_room_id' => $room->id, 'guest_id' => $out->id, 'is_primary' => false, 'status' => BookingRoomGuest::STATUS_CHECKED_OUT,
            'actual_arrival_date' => '2026-08-11', 'actual_arrival_time' => '14:00:00',
            'actual_checkout_date' => '2026-08-15', 'actual_checkout_time' => '09:30:00',
        ]);
        $out->update(['guest_status' => 2]);
        $stay->update(['guest_status' => 1]);

        return $room;
    }

    private function assertCheckedOutGuestKeptOut(BookingRoom $newRoom, BookingRoom $oldRoom, Guest $stay, Guest $out): void
    {
        $newOut = BookingRoomGuest::where('booking_room_id', $newRoom->id)->where('guest_id', $out->id)->firstOrFail();
        $this->assertSame(BookingRoomGuest::STATUS_CHECKED_OUT, (int) $newOut->status, 'Khách đã check out phải giữ status 2 ở phòng mới');
        $this->assertSame('2026-08-15', $newOut->actual_checkout_date?->toDateString(), 'Giữ nguyên ngày check out thực tế');
        $this->assertSame(BookingRoomGuest::STATUS_CHECKED_IN, (int) BookingRoomGuest::where('booking_room_id', $newRoom->id)->where('guest_id', $stay->id)->value('status'));
        $this->assertSame(2, (int) $out->fresh()->guest_status, 'guests.guest_status của khách đã check out giữ 2');
        $this->assertSame(1, (int) $stay->fresh()->guest_status);
        $this->assertSame(1, (int) $newRoom->fresh()->adults, 'Số khách phòng mới = số khách thực tế đang ở');
    }

    public function test_full_move_keeps_the_early_checked_out_guest_checked_out_in_the_new_room(): void
    {
        $stay = Guest::create(['full_name' => 'Khach o lai']);
        $out = Guest::create(['full_name' => 'Khach da out']);
        $source = $this->roomWithEarlyCheckout('907', $stay, $out);

        $this->postJson("/api/bookings/{$this->booking->id}/rooms/{$source->id}/move", [
            'move_type' => 'available', 'target_room_number' => '410', 'reason' => 'test 555', 'is_change_rate' => false,
        ])->assertSuccessful()->assertJsonPath('success', true);

        $target = BookingRoom::where('booking_id', $this->booking->id)->where('room_number', '410')->firstOrFail();
        $this->assertSame([100, 100], BookingRoomGuest::where('booking_room_id', $source->id)->pluck('status')->map(fn ($s) => (int) $s)->all(), 'Phòng cũ: mọi khách về 100');
        $this->assertCheckedOutGuestKeptOut($target, $source, $stay, $out);
    }

    /** Note 02/12: màn chọn khách không hiện khách đã check out; chỉ gửi khách đang ở mà khách đã out vẫn đi theo (giữ 2). */
    public function test_move_info_marks_checked_out_guest_and_full_move_with_only_staying_guests_still_carries_him(): void
    {
        $stay = Guest::create(['full_name' => 'Khach o lai']);
        $out = Guest::create(['full_name' => 'Khach da out']);
        $source = $this->roomWithEarlyCheckout('907', $stay, $out);

        $guests = collect($this->getJson("/api/bookings/{$this->booking->id}/rooms/{$source->id}/move-target-rooms")
            ->assertSuccessful()->json('data.current_room.guests'));
        $this->assertSame(BookingRoomGuest::STATUS_CHECKED_OUT, (int) $guests->firstWhere('guest_id', $out->id)['status']);
        $this->assertSame(BookingRoomGuest::STATUS_CHECKED_IN, (int) $guests->firstWhere('guest_id', $stay->id)['status']);

        $this->postJson("/api/bookings/{$this->booking->id}/rooms/{$source->id}/move", [
            'move_type' => 'available', 'target_room_number' => '410', 'reason' => 'test 555', 'is_change_rate' => false,
            'selected_guest_ids' => [$stay->id],
        ])->assertSuccessful()->assertJsonPath('success', true);

        $target = BookingRoom::where('booking_id', $this->booking->id)->where('room_number', '410')->firstOrFail();
        $this->assertSame([100, 100], BookingRoomGuest::where('booking_room_id', $source->id)->pluck('status')->map(fn ($s) => (int) $s)->all(), 'Phòng cũ: mọi khách về 100');
        $this->assertCheckedOutGuestKeptOut($target, $source, $stay, $out);
    }

    public function test_merge_move_keeps_the_early_checked_out_guest_checked_out_in_the_target_room(): void
    {
        $stay = Guest::create(['full_name' => 'Khach o lai']);
        $out = Guest::create(['full_name' => 'Khach da out']);
        $source = $this->roomWithEarlyCheckout('907', $stay, $out);
        $other = Guest::create(['full_name' => 'Khach phong dich']);
        $target = BookingRoom::create([
            'booking_id' => $this->booking->id, 'room_class_id' => $this->roomClass->id, 'RoomKind' => $this->roomForm->id,
            'room_number' => '902', 'arrival_date' => '2026-08-11', 'departure_date' => '2026-08-19', 'rate' => 1000000,
            'adults' => 1, 'status' => BookingRoom::STATUS_CHECKED_IN,
        ]);
        BookingRoomGuest::create(['booking_room_id' => $target->id, 'guest_id' => $other->id, 'is_primary' => true, 'status' => BookingRoomGuest::STATUS_CHECKED_IN]);

        $this->postJson("/api/bookings/{$this->booking->id}/rooms/{$source->id}/move", [
            'move_type' => 'merge', 'target_room_number' => '902', 'reason' => 'test 555', 'is_change_rate' => false,
        ])->assertSuccessful()->assertJsonPath('success', true);

        $newOut = BookingRoomGuest::where('booking_room_id', $target->id)->where('guest_id', $out->id)->firstOrFail();
        $this->assertSame(BookingRoomGuest::STATUS_CHECKED_OUT, (int) $newOut->status);
        $this->assertSame('2026-08-15', $newOut->actual_checkout_date?->toDateString());
        $this->assertSame(BookingRoomGuest::STATUS_CHECKED_IN, (int) BookingRoomGuest::where('booking_room_id', $target->id)->where('guest_id', $stay->id)->value('status'));
        $this->assertSame(2, (int) $out->fresh()->guest_status);
        $this->assertSame(2, (int) $target->fresh()->adults, 'Phòng đích: khách cũ + 1 khách đang ở chuyển tới, không đếm khách đã out');
    }
}
