<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingChild;
use App\Models\BookingRoom;
use App\Models\BookingRoomGuest;
use App\Models\Guest;
use App\Models\Permission;
use App\Models\Room;
use App\Models\RoomClass;
use App\Models\RoomForm;
use App\Models\RoomLock;
use App\Models\Role;
use App\Models\SystemDateRoll;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CheckoutRestoreTest extends TestCase
{
    use RefreshDatabase;

    private Booking $booking;
    private BookingRoom $bookingRoom;
    private Guest $earlyGuest;
    private Guest $lastGuest;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::factory()->create(['username' => 'checkout_restore_user']);
        $role = Role::firstOrCreate(
            ['code' => 'checkout_restore_test'],
            ['name' => 'Checkout restore test', 'level' => 3, 'department_scope' => 'FO', 'is_active' => true]
        );
        foreach (['fo.checkout', 'fo.frontdesk.view'] as $code) {
            $permission = Permission::firstOrCreate(['code' => $code], ['name' => $code, 'module' => 'FO']);
            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }
        $user->roles()->attach($role->id);
        \App\Models\HotelConfig::updateOrCreate(['name' => 'RoleUserReCheckout'], ['value' => 'checkout_restore_test']);
        $this->actingAs($user);
        DB::table('booking_statuses')->insert([
            ['id' => 0, 'name' => 'Reservation'],
            ['id' => 1, 'name' => 'Checked In'],
            ['id' => 2, 'name' => 'Checked Out'],
        ]);
        SystemDateRoll::create(['system_date' => '2026-08-04', 'actual_date' => '2026-08-04', 'shift' => '1', 'username' => 'checkout_restore_user']);

        $roomForm = RoomForm::create(['name' => 'Standard']);
        $roomClass = RoomClass::create(['code' => 'STD', 'name' => 'Standard', 'is_active' => true]);
        Room::create(['room_number' => '101', 'room_form_id' => $roomForm->id, 'room_class_id' => $roomClass->id, 'floor' => 1, 'status' => 'checkout']);
        $this->booking = Booking::create([
            'booking_name' => 'Booking checkout', 'booking_date' => '2026-08-01',
            'arrival_date' => '2026-08-01', 'departure_date' => '2026-08-05',
            'status' => Booking::STATUS_CHECKOUT, 'created_by' => 'checkout_restore_user',
        ]);
        $this->bookingRoom = BookingRoom::create([
            'booking_id' => $this->booking->id, 'room_number' => '101', 'room_class_id' => $roomClass->id,
            'arrival_date' => '2026-08-01', 'departure_date' => '2026-08-05',
            'status' => BookingRoom::STATUS_CHECKED_OUT, 'CheckoutDate' => '2026-08-04', 'CheckoutTime' => '12:00:00',
        ]);
        $this->earlyGuest = Guest::create(['full_name' => 'Khach checkout som']);
        $this->lastGuest = Guest::create(['full_name' => 'Khach checkout cuoi']);
        BookingRoomGuest::create([
            'booking_room_id' => $this->bookingRoom->id, 'guest_id' => $this->earlyGuest->id,
            'status' => BookingRoomGuest::STATUS_CHECKED_OUT, 'actual_checkout_date' => '2026-08-04', 'actual_checkout_time' => '09:00:00',
        ]);
        BookingRoomGuest::create([
            'booking_room_id' => $this->bookingRoom->id, 'guest_id' => $this->lastGuest->id,
            'status' => BookingRoomGuest::STATUS_CHECKED_OUT, 'actual_checkout_date' => '2026-08-04', 'actual_checkout_time' => '12:00:00',
        ]);
    }

    /**
     * Chỉ khôi phục nhóm khách thuộc lần checkout cuối cùng (cùng ngày/giờ cuối);
     * khách đã checkout lẻ trước đó (dù cùng ngày hệ thống) vẫn giữ trạng thái đã đi.
     */
    public function test_restore_room_checkout_only_restores_last_checkout_group_and_keeps_checkout_date(): void
    {
        $previousDayGuest = Guest::create(['full_name' => 'Khach di tu hom truoc']);
        BookingRoomGuest::create([
            'booking_room_id' => $this->bookingRoom->id, 'guest_id' => $previousDayGuest->id,
            'status' => BookingRoomGuest::STATUS_CHECKED_OUT, 'actual_checkout_date' => '2026-08-03', 'actual_checkout_time' => '11:00:00',
        ]);
        $movedChild = BookingChild::create([
            'booking_id' => $this->booking->id,
            'booking_room_id' => $this->bookingRoom->id,
            'full_name' => 'Moved child history',
            'child_status' => BookingRoomGuest::STATUS_CHECKED_OUT,
        ]);
        DB::table('booking_room_children')
            ->where('booking_child_id', $movedChild->id)
            ->where('booking_room_id', $this->bookingRoom->id)
            ->update(['status' => BookingRoom::STATUS_MOVED]);
        $earlyChild = BookingChild::create([
            'booking_id' => $this->booking->id,
            'booking_room_id' => $this->bookingRoom->id,
            'full_name' => 'Early child',
            'child_status' => BookingRoomGuest::STATUS_CHECKED_OUT,
        ]);
        DB::table('booking_room_children')
            ->where('booking_child_id', $earlyChild->id)
            ->where('booking_room_id', $this->bookingRoom->id)
            ->update(['actual_checkout_date' => '2026-08-04', 'actual_checkout_time' => '09:00:00']);
        $currentChild = BookingChild::create([
            'booking_id' => $this->booking->id,
            'booking_room_id' => $this->bookingRoom->id,
            'full_name' => 'Current child',
            'child_status' => BookingRoomGuest::STATUS_CHECKED_OUT,
        ]);
        DB::table('booking_room_children')
            ->where('booking_child_id', $currentChild->id)
            ->where('booking_room_id', $this->bookingRoom->id)
            ->update(['actual_checkout_date' => '2026-08-04', 'actual_checkout_time' => '12:00:00']);

        Room::where('room_number', '101')->update(['room_status_code' => 'vacant_dirty']);

        $this->postJson("/api/booking-rooms/{$this->bookingRoom->id}/restore-checkout")->assertSuccessful();

        $this->assertDatabaseHas('booking_rooms', [
            'id' => $this->bookingRoom->id,
            'status' => BookingRoom::STATUS_CHECKED_IN,
            'departure_date' => '2026-08-04 00:00:00',
            'CheckoutDate' => '2026-08-04 00:00:00',
            'CheckoutTime' => '12:00:00',
            'NumOfDays' => 3,
            'ActutalNumOfDays' => 3,
            'adults' => 1,
            'children_qty' => 1,
        ]);
        $this->assertDatabaseHas('rooms', [
            'room_number' => '101',
            'room_status_code' => 'occupied_dirty',
        ]);
        $this->assertDatabaseHas('booking_room_guests', [
            'booking_room_id' => $this->bookingRoom->id,
            'guest_id' => $this->lastGuest->id,
            'status' => BookingRoomGuest::STATUS_CHECKED_IN,
            'actual_checkout_date' => '2026-08-04',
            'actual_checkout_time' => '12:00:00',
        ]);
        // Khách và trẻ checkout lẻ lúc 09:00 cùng ngày không được mở lại
        $this->assertDatabaseHas('booking_room_guests', ['booking_room_id' => $this->bookingRoom->id, 'guest_id' => $this->earlyGuest->id, 'status' => BookingRoomGuest::STATUS_CHECKED_OUT]);
        $this->assertDatabaseHas('booking_room_guests', ['booking_room_id' => $this->bookingRoom->id, 'guest_id' => $previousDayGuest->id, 'status' => BookingRoomGuest::STATUS_CHECKED_OUT]);
        $this->assertDatabaseHas('booking_children', ['id' => $earlyChild->id, 'child_status' => BookingRoomGuest::STATUS_CHECKED_OUT]);
        $this->assertDatabaseHas('booking_room_children', [
            'booking_child_id' => $movedChild->id,
            'booking_room_id' => $this->bookingRoom->id,
            'status' => BookingRoom::STATUS_MOVED,
        ]);
        $this->assertDatabaseHas('booking_room_children', [
            'booking_child_id' => $currentChild->id,
            'booking_room_id' => $this->bookingRoom->id,
            'status' => BookingRoomGuest::STATUS_CHECKED_IN,
            'actual_checkout_date' => '2026-08-04',
            'actual_checkout_time' => '12:00:00',
        ]);
        $this->assertDatabaseHas('bookings', ['id' => $this->booking->id, 'status' => Booking::STATUS_CHECKIN]);
    }

    public function test_restore_room_checkout_is_blocked_when_the_room_is_already_inhouse(): void
    {
        BookingRoom::create([
            'booking_id' => $this->booking->id, 'room_number' => '101', 'room_class_id' => $this->bookingRoom->room_class_id,
            'arrival_date' => '2026-08-04', 'departure_date' => '2026-08-05', 'status' => BookingRoom::STATUS_CHECKED_IN,
        ]);

        $this->postJson("/api/booking-rooms/{$this->bookingRoom->id}/restore-checkout")
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_restore_room_checkout_is_blocked_when_the_room_is_locked(): void
    {
        RoomLock::create([
            'room_number' => '101', 'start_date' => '2026-08-04 00:00:00', 'end_date' => '2026-08-04 23:59:59',
            'lock_type' => 'OOO', 'is_active' => RoomLock::STATUS_ACTIVE,
        ]);

        $this->postJson("/api/booking-rooms/{$this->bookingRoom->id}/restore-checkout")
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_restore_master_checkout_only_reopens_booking_status(): void
    {
        $this->postJson("/api/bookings/{$this->booking->id}/restore-checkout")->assertSuccessful();

        $this->assertDatabaseHas('bookings', ['id' => $this->booking->id, 'status' => Booking::STATUS_CHECKIN]);
        $this->assertDatabaseHas('booking_rooms', ['id' => $this->bookingRoom->id, 'status' => BookingRoom::STATUS_CHECKED_OUT]);
        $this->assertDatabaseHas('booking_room_guests', ['booking_room_id' => $this->bookingRoom->id, 'guest_id' => $this->lastGuest->id, 'status' => BookingRoomGuest::STATUS_CHECKED_OUT]);
    }

    public function test_restore_room_checkout_is_blocked_when_checkout_date_is_before_system_date(): void
    {
        SystemDateRoll::create(['system_date' => '2026-08-06', 'actual_date' => '2026-08-06', 'shift' => '1', 'username' => 'checkout_restore_user']);

        $this->postJson("/api/booking-rooms/{$this->bookingRoom->id}/restore-checkout")
            ->assertStatus(422)
            ->assertJsonPath('success', false);
        $this->assertDatabaseHas('booking_rooms', ['id' => $this->bookingRoom->id, 'status' => BookingRoom::STATUS_CHECKED_OUT]);
    }

    public function test_restore_room_checkout_is_blocked_when_another_booking_reserves_the_room_today(): void
    {
        $other = Booking::create([
            'booking_name' => 'Next guest', 'booking_date' => '2026-08-04',
            'arrival_date' => '2026-08-04', 'departure_date' => '2026-08-06',
            'status' => Booking::STATUS_RESERVATION, 'created_by' => 'checkout_restore_user',
        ]);
        BookingRoom::create([
            'booking_id' => $other->id, 'room_number' => '101', 'room_class_id' => $this->bookingRoom->room_class_id,
            'arrival_date' => '2026-08-04', 'departure_date' => '2026-08-06', 'status' => BookingRoom::STATUS_BOOKED,
        ]);

        $this->postJson("/api/booking-rooms/{$this->bookingRoom->id}/restore-checkout")
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_restore_checkout_requires_a_role_listed_in_role_user_recheckout(): void
    {
        // Đã khai báo role nhưng user không thuộc role đó → bị từ chối.
        \App\Models\HotelConfig::where('name', 'RoleUserReCheckout')->update(['value' => 'some_other_role']);

        $this->postJson("/api/booking-rooms/{$this->bookingRoom->id}/restore-checkout")
            ->assertForbidden()->assertJsonPath('code', 'recheckout_denied');
        $this->postJson("/api/bookings/{$this->booking->id}/restore-checkout")
            ->assertForbidden()->assertJsonPath('code', 'recheckout_denied');

        $this->assertDatabaseHas('booking_rooms', ['id' => $this->bookingRoom->id, 'status' => BookingRoom::STATUS_CHECKED_OUT]);
        $this->assertDatabaseHas('bookings', ['id' => $this->booking->id, 'status' => Booking::STATUS_CHECKOUT]);
    }

    public function test_restore_checkout_is_denied_when_role_user_recheckout_is_blank(): void
    {
        \App\Models\HotelConfig::where('name', 'RoleUserReCheckout')->update(['value' => '']);

        $this->postJson("/api/bookings/{$this->booking->id}/restore-checkout")
            ->assertForbidden()->assertJsonPath('code', 'recheckout_denied');
    }

    public function test_restore_early_checkout_succeeds_even_when_future_booking_reserves_after_checkout_date(): void
    {
        $this->bookingRoom->forceFill(['departure_date' => '2026-08-04', 'planned_departure_date' => '2026-08-08'])->saveQuietly();
        $other = Booking::create([
            'booking_name' => 'Future guest', 'booking_date' => '2026-08-04',
            'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07',
            'status' => Booking::STATUS_RESERVATION, 'created_by' => 'checkout_restore_user',
        ]);
        BookingRoom::create([
            'booking_id' => $other->id, 'room_number' => '101', 'room_class_id' => $this->bookingRoom->room_class_id,
            'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07', 'status' => BookingRoom::STATUS_BOOKED,
        ]);

        $this->postJson("/api/booking-rooms/{$this->bookingRoom->id}/restore-checkout")->assertSuccessful();
        $room = $this->bookingRoom->fresh();
        $this->assertSame(BookingRoom::STATUS_CHECKED_IN, (int) $room->status);
        $this->assertSame('2026-08-04', $room->departure_date->toDateString());
    }

    public function test_restore_early_checkout_is_not_blocked_by_future_lock_after_checkout_date(): void
    {
        $this->bookingRoom->forceFill(['departure_date' => '2026-08-04', 'planned_departure_date' => '2026-08-08'])->saveQuietly();
        RoomLock::create([
            'room_number' => '101', 'start_date' => '2026-08-06 00:00:00', 'end_date' => '2026-08-06 23:59:59',
            'lock_type' => 'OOO', 'is_active' => RoomLock::STATUS_ACTIVE,
        ]);

        $this->postJson("/api/booking-rooms/{$this->bookingRoom->id}/restore-checkout")->assertSuccessful();
    }

    public function test_restore_checkout_ignores_a_reservation_arriving_on_the_planned_departure_date(): void
    {
        $other = Booking::create([
            'booking_name' => 'Next stay', 'booking_date' => '2026-08-04',
            'arrival_date' => '2026-08-05', 'departure_date' => '2026-08-06',
            'status' => Booking::STATUS_RESERVATION, 'created_by' => 'checkout_restore_user',
        ]);
        BookingRoom::create([
            'booking_id' => $other->id, 'room_number' => '101', 'room_class_id' => $this->bookingRoom->room_class_id,
            'arrival_date' => '2026-08-05', 'departure_date' => '2026-08-06', 'status' => BookingRoom::STATUS_BOOKED,
        ]);

        $this->postJson("/api/booking-rooms/{$this->bookingRoom->id}/restore-checkout")->assertSuccessful();
    }

    public function test_restore_checkout_of_extended_room_keeps_extended_departure_date_and_nights(): void
    {
        // NV2 / phòng 1312: đặt 30/08 -> 01/09, gia hạn tới 05/09 rồi check out đúng 05/09.
        $this->bookingRoom->forceFill([
            'arrival_date' => '2026-07-30', 'departure_date' => '2026-08-04', 'planned_departure_date' => '2026-08-01',
            'NumOfDays' => 2, 'ActutalNumOfDays' => 5, 'CheckoutDate' => '2026-08-04',
        ])->saveQuietly();

        $this->postJson("/api/booking-rooms/{$this->bookingRoom->id}/restore-checkout")->assertSuccessful();

        $room = $this->bookingRoom->fresh();
        $this->assertSame(BookingRoom::STATUS_CHECKED_IN, (int) $room->status);
        $this->assertSame('2026-08-04', $room->departure_date->toDateString());
        $this->assertSame('2026-08-04', \Carbon\Carbon::parse($room->CheckoutDate)->toDateString());
        $this->assertSame(5, (int) $room->ActutalNumOfDays);
        $this->assertSame('2026-08-01', $room->planned_departure_date->toDateString());
    }

    public function test_restore_checkout_of_early_checkout_room_keeps_checkout_date_and_updates_nights(): void
    {
        $this->bookingRoom->forceFill([
            'arrival_date' => '2026-08-01', 'departure_date' => '2026-08-04', 'planned_departure_date' => '2026-08-08',
            'NumOfDays' => 7, 'ActutalNumOfDays' => 3, 'CheckoutDate' => '2026-08-04',
        ])->saveQuietly();

        $this->postJson("/api/booking-rooms/{$this->bookingRoom->id}/restore-checkout")->assertSuccessful();

        $room = $this->bookingRoom->fresh();
        $this->assertSame('2026-08-04', $room->departure_date->toDateString());
        $this->assertSame('2026-08-04', \Carbon\Carbon::parse($room->CheckoutDate)->toDateString());
        $this->assertSame(3, (int) $room->NumOfDays);
        $this->assertSame(3, (int) $room->ActutalNumOfDays);
    }

    public function test_restore_reopens_all_guests_in_the_same_last_checkout_group(): void
    {
        BookingRoomGuest::where('guest_id', $this->earlyGuest->id)->update(['actual_checkout_time' => '12:00:00']);
        BookingRoomGuest::where('guest_id', $this->lastGuest->id)->update(['actual_checkout_time' => '12:00:00']);

        $this->postJson("/api/booking-rooms/{$this->bookingRoom->id}/restore-checkout")->assertSuccessful();

        $this->assertSame(0, BookingRoomGuest::where('booking_room_id', $this->bookingRoom->id)
            ->where('status', BookingRoomGuest::STATUS_CHECKED_OUT)->count(), 'Còn khách status 2 sau khi khôi phục');
    }

    public function test_row507_checkout_writes_one_checkout_time_for_all_guests_of_the_room(): void
    {
        Room::create(['room_number' => '102', 'room_form_id' => RoomForm::first()->id, 'room_class_id' => $this->bookingRoom->room_class_id, 'floor' => 1, 'status' => 'occupied']);
        $room = BookingRoom::create([
            'booking_id' => $this->booking->id, 'room_number' => '102', 'room_class_id' => $this->bookingRoom->room_class_id,
            'arrival_date' => '2026-08-01', 'departure_date' => '2026-08-04', 'status' => BookingRoom::STATUS_CHECKED_IN,
        ]);
        $ids = [];
        foreach (['A', 'B', 'C'] as $name) {
            $guest = Guest::create(['full_name' => "Khach {$name}"]);
            BookingRoomGuest::create(['booking_room_id' => $room->id, 'guest_id' => $guest->id, 'status' => BookingRoomGuest::STATUS_CHECKED_IN]);
            $ids[] = (string) $guest->id;
        }
        $this->booking->update(['status' => Booking::STATUS_CHECKIN]);

        $this->postJson("/api/booking-rooms/{$room->id}/checkout", ['guest_ids' => $ids])->assertSuccessful();

        $times = BookingRoomGuest::where('booking_room_id', $room->id)->pluck('actual_checkout_time')->unique();
        $this->assertCount(1, $times, 'Giờ check out của các khách cùng lần trả phòng phải giống nhau');
        $this->assertSame($times->first(), substr((string) $room->fresh()->CheckoutTime, 0, 8));
    }

    public function test_restore_checkout_of_regular_room_keeps_checkout_date(): void
    {
        $this->postJson("/api/booking-rooms/{$this->bookingRoom->id}/restore-checkout")->assertSuccessful();

        $room = $this->bookingRoom->fresh();
        $this->assertSame('2026-08-04', $room->departure_date->toDateString());
        $this->assertSame(3, (int) $room->NumOfDays);
        $this->assertSame(3, (int) $room->ActutalNumOfDays);
    }

    /** Task 568: khôi phục check out phòng và đăng ký đều có lịch sử thao tác đọc được. */
    public function test_row568_restore_checkout_writes_readable_activity_logs(): void
    {
        $last = (int) \App\Models\ActivityLog::max('id');

        $this->postJson("/api/booking-rooms/{$this->bookingRoom->id}/restore-checkout")->assertOk();

        $logs = \App\Models\ActivityLog::where('id', '>', $last)->get();
        $this->assertCount(1, $logs);
        $this->assertSame('Restore', $logs[0]->action);
        $this->assertSame('Trả phòng', $logs[0]->component);
        $this->assertStringStartsWith("* Khôi Phục Check Out Phòng - Phòng: 101 ({$this->bookingRoom->id}) - Đăng Ký ", $logs[0]->description);
        $this->assertStringEndsWith('- Khách: Khach checkout cuoi', $logs[0]->description);
    }

    public function test_row568_restore_master_checkout_is_logged(): void
    {
        $last = (int) \App\Models\ActivityLog::max('id');

        $this->postJson("/api/bookings/{$this->booking->id}/restore-checkout")->assertOk();

        $logs = \App\Models\ActivityLog::where('id', '>', $last)->get();
        $this->assertCount(1, $logs);
        $this->assertSame('Restore', $logs[0]->action);
        $this->assertStringStartsWith('* Khôi Phục Check Out Cho Đăng Ký ', $logs[0]->description);
    }
}
