<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingChild;
use App\Models\BookingRoom;
use App\Models\BookingRoomGuest;
use App\Models\Guest;
use App\Models\Permission;
use App\Models\RegistrationStatus;
use App\Models\Role;
use App\Models\Room;
use App\Models\RoomClass;
use App\Models\RoomForm;
use App\Models\SystemDateRoll;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Dòng 474: khách/trẻ em đã check out (status = 2) không được sửa/xóa;
 * gia hạn ở màn hình thông tin phòng không được trùng số phòng.
 */
class Row474CheckedOutGuestTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private ?BookingRoom $room568 = null;
    private ?Guest $leaving568 = null;
    private RoomClass $roomClass;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\BookingStatusSeeder::class);
        $this->user = User::factory()->create(['username' => 'row474_user']);
        $role = Role::create(['code' => 'row474_role', 'name' => 'Row 474', 'level' => 3, 'department_scope' => 'FO', 'is_active' => true]);
        foreach (['fo.booking.edit', 'fo.guest.edit'] as $code) {
            $permission = Permission::firstOrCreate(['code' => $code], ['name' => $code, 'module' => 'FO']);
            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }
        $this->user->roles()->attach($role->id);
        $this->actingAs($this->user);

        SystemDateRoll::create(['system_date' => '2026-08-09 00:00:00', 'actual_date' => '2026-08-09 00:00:00', 'shift' => '1', 'username' => 'row474_user']);
        RegistrationStatus::create(['id' => 1, 'booking_status_id' => 1, 'name' => 'Guaranteed', 'is_availability' => true]);
        $this->roomClass = RoomClass::create(['code' => 'DLX', 'name' => 'Deluxe', 'base_adults' => 2, 'max_adults' => 3, 'standard_capacity' => 2, 'max_capacity' => 4, 'is_active' => true]);
        $form = RoomForm::create(['name' => 'Form']);
        foreach (['401', '402'] as $number) {
            Room::create(['room_number' => $number, 'room_class_id' => $this->roomClass->id, 'room_form_id' => $form->id, 'floor' => 4, 'status' => 'available']);
        }
    }

    private function booking(string $arrival, string $departure, int $status = Booking::STATUS_CHECKIN): Booking
    {
        return Booking::create([
            'booking_name' => 'Row474', 'hotel_id' => 1, 'arrival_date' => $arrival, 'departure_date' => $departure,
            'num_of_days' => 2, 'booking_date' => $arrival, 'created_by' => 'row474_user', 'status' => $status, 'registration_status_id' => 1,
        ]);
    }

    private function room(Booking $booking, string $roomNumber, string $arrival, string $departure, int $status): BookingRoom
    {
        return BookingRoom::create([
            'booking_id' => $booking->id, 'room_class_id' => $this->roomClass->id, 'room_number' => $roomNumber,
            'arrival_date' => $arrival, 'departure_date' => $departure, 'actual_arrival_date' => $arrival,
            'status' => $status, 'adults' => 3, 'rate' => 1000000,
        ]);
    }

    private function inhouseRoom(Booking $booking, string $roomNumber): BookingRoom
    {
        return $this->room($booking, $roomNumber, '2026-08-09', '2026-08-11', BookingRoom::STATUS_CHECKED_IN);
    }

    private function guest(BookingRoom $room, string $name, int $status, bool $primary = false): Guest
    {
        $guest = Guest::create(['full_name' => $name]);
        BookingRoomGuest::create([
            'booking_room_id' => $room->id, 'guest_id' => $guest->id, 'status' => $status,
            'actual_arrival_date' => '2026-08-09', 'is_primary' => $primary,
        ]);

        return $guest;
    }

    public function test_checked_out_guest_cannot_be_edited_or_deleted(): void
    {
        $room = $this->inhouseRoom($this->booking('2026-08-09', '2026-08-11'), '401');
        $this->guest($room, 'Guest 1', BookingRoomGuest::STATUS_CHECKED_IN, true);
        $this->guest($room, 'Guest 2', BookingRoomGuest::STATUS_CHECKED_IN);
        $out = $this->guest($room, 'Guest 3', BookingRoomGuest::STATUS_CHECKED_OUT);

        $this->putJson("/api/booking-rooms/{$room->id}/guests/{$out->id}", ['full_name' => 'Doi ten'])->assertStatus(422);
        $this->assertSame('Guest 3', $out->fresh()->full_name);
        $this->deleteJson("/api/booking-rooms/{$room->id}/guests/{$out->id}")->assertStatus(422);
        $this->assertNotNull(Guest::find($out->id));

        $active = BookingRoomGuest::where('booking_room_id', $room->id)->where('status', BookingRoomGuest::STATUS_CHECKED_IN)->first();
        $this->putJson("/api/booking-rooms/{$room->id}/guests/{$active->guest_id}", ['full_name' => 'Doi ten dc'])->assertSuccessful();
    }

    public function test_bulk_update_rejects_checked_out_guest_and_child(): void
    {
        $booking = $this->booking('2026-08-09', '2026-08-11');
        $room = $this->inhouseRoom($booking, '401');
        $active = $this->guest($room, 'Guest 1', BookingRoomGuest::STATUS_CHECKED_IN, true);
        $out = $this->guest($room, 'Guest 3', BookingRoomGuest::STATUS_CHECKED_OUT);
        $child = BookingChild::create(['booking_id' => $booking->id, 'booking_room_id' => $room->id, 'full_name' => 'Child 1', 'age_group' => 'child', 'child_status' => 2]);

        $this->postJson("/api/bookings/{$booking->id}/bulk-update-guests", ['guests' => [['id' => $out->id, 'full_name' => 'X']]])->assertStatus(422);
        $this->postJson("/api/bookings/{$booking->id}/bulk-update-guests", ['children' => [['id' => $child->id, 'full_name' => 'X']]])->assertStatus(422);
        $this->assertSame('Guest 3', $out->fresh()->full_name);
        $this->assertSame('Child 1', $child->fresh()->full_name);

        $this->postJson("/api/bookings/{$booking->id}/bulk-update-guests", ['guests' => [['id' => $active->id, 'full_name' => 'Guest 1 moi']]])->assertSuccessful();
        $this->assertSame('Guest 1 moi', $active->fresh()->full_name);
    }

    public function test_checked_out_child_cannot_be_edited_or_deleted(): void
    {
        $booking = $this->booking('2026-08-09', '2026-08-11');
        $room = $this->inhouseRoom($booking, '401');
        $child = BookingChild::create(['booking_id' => $booking->id, 'booking_room_id' => $room->id, 'full_name' => 'Child 1', 'age_group' => 'child', 'child_status' => 2]);

        $this->putJson("/api/booking-children/{$child->id}", ['full_name' => 'Doi'])->assertStatus(422);
        $this->deleteJson("/api/bookings/{$booking->id}/children/{$child->id}")->assertStatus(422);
        $this->assertNotNull(BookingChild::find($child->id));
    }

    public function test_booking_guests_exposes_stay_status_per_guest(): void
    {
        $booking = $this->booking('2026-08-09', '2026-08-11');
        $room = $this->inhouseRoom($booking, '401');
        $this->guest($room, 'Guest 1', BookingRoomGuest::STATUS_CHECKED_IN, true);
        $this->guest($room, 'Guest 3', BookingRoomGuest::STATUS_CHECKED_OUT);

        $guests = collect($this->getJson("/api/bookings/{$booking->id}/guests")->assertOk()->json('data.0.guests'));

        $this->assertEqualsCanonicalizing([1, 2], $guests->pluck('stay_status')->all());
    }

    public function test_extending_room_into_another_bookings_room_number_is_rejected(): void
    {
        $mine = $this->inhouseRoom($this->booking('2026-08-09', '2026-08-11'), '401');
        $primary = $this->guest($mine, 'Guest 1', BookingRoomGuest::STATUS_CHECKED_IN, true);
        $this->room($this->booking('2026-08-12', '2026-08-14', Booking::STATUS_RESERVATION), '401', '2026-08-12', '2026-08-14', BookingRoom::STATUS_BOOKED);

        // Gia hạn sang 13/08 chồng lên booking khác đã giữ phòng 401 (12-14/08) -> bị từ chối, ngày đi giữ nguyên.
        $this->putJson("/api/booking-rooms/{$mine->id}/guests/{$primary->id}", ['departure_date' => '2026-08-13'])->assertStatus(422);
        $this->assertSame('2026-08-11', $mine->fresh()->departure_date->toDateString());

        // Gia hạn đến 12/08 (ngày đi trùng ngày đến của booking sau) vẫn được.
        $this->putJson("/api/booking-rooms/{$mine->id}/guests/{$primary->id}", ['departure_date' => '2026-08-12'])->assertSuccessful();
        $this->assertSame('2026-08-12', $mine->fresh()->departure_date->toDateString());
    }

    /** Hết phòng loại DLX đêm 11/08: phòng 402 và một phòng chưa gán số đều đã được giữ. */
    private function fillRoomClassOnAugust11(): void
    {
        $other = $this->booking('2026-08-11', '2026-08-13', Booking::STATUS_RESERVATION);
        $this->room($other, '402', '2026-08-11', '2026-08-13', BookingRoom::STATUS_BOOKED);
        BookingRoom::create([
            'booking_id' => $other->id, 'room_class_id' => $this->roomClass->id, 'room_number' => null,
            'arrival_date' => '2026-08-11', 'departure_date' => '2026-08-13',
            'status' => BookingRoom::STATUS_BOOKED, 'adults' => 2, 'rate' => 1000000,
        ]);
    }

    public function test_extension_over_room_class_av_is_blocked_when_over_is_not_allowed(): void
    {
        \App\Models\HotelConfig::updateOrCreate(['name' => 'AllowOverRoomTypeRoomKind'], ['value' => '0', 'is_visible' => true]);
        $mine = $this->inhouseRoom($this->booking('2026-08-09', '2026-08-11'), '401');
        $primary = $this->guest($mine, 'Guest 1', BookingRoomGuest::STATUS_CHECKED_IN, true);
        $this->fillRoomClassOnAugust11();

        $this->putJson("/api/booking-rooms/{$mine->id}/guests/{$primary->id}", ['departure_date' => '2026-08-12', 'confirm_overbooking' => true])
            ->assertStatus(422);
        $this->assertSame('2026-08-11', $mine->fresh()->departure_date->toDateString());
    }

    public function test_extension_over_room_class_av_requires_confirmation_when_over_is_allowed(): void
    {
        \App\Models\HotelConfig::updateOrCreate(['name' => 'AllowOverRoomTypeRoomKind'], ['value' => '1', 'is_visible' => true]);
        $mine = $this->inhouseRoom($this->booking('2026-08-09', '2026-08-11'), '401');
        $primary = $this->guest($mine, 'Guest 1', BookingRoomGuest::STATUS_CHECKED_IN, true);
        $this->fillRoomClassOnAugust11();

        // Chưa xác nhận: hỏi lại, không lưu gì (kể cả thông tin khách gửi kèm).
        $this->putJson("/api/booking-rooms/{$mine->id}/guests/{$primary->id}", ['departure_date' => '2026-08-12', 'full_name' => 'Doi ten'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'OVERBOOKING_CONFIRMATION_REQUIRED');
        $this->assertSame('2026-08-11', $mine->fresh()->departure_date->toDateString());
        $this->assertSame('Guest 1', $primary->fresh()->full_name);

        // Đã xác nhận: lưu.
        $this->putJson("/api/booking-rooms/{$mine->id}/guests/{$primary->id}", ['departure_date' => '2026-08-12', 'confirm_overbooking' => true])
            ->assertSuccessful();
        $this->assertSame('2026-08-12', $mine->fresh()->departure_date->toDateString());
    }

    public function test_old_registration_list_exposes_checked_out_guest_of_inhouse_room(): void
    {
        $booking = $this->booking('2026-08-09', '2026-08-11');
        $room = $this->inhouseRoom($booking, '401');
        $this->guest($room, 'Guest 1', BookingRoomGuest::STATUS_CHECKED_IN, true);
        $out = $this->guest($room, 'Guest 3', BookingRoomGuest::STATUS_CHECKED_OUT);

        $rooms = $this->getJson('/api/bookings?status=0,1,2,3,4&with_billing=1&stay_only=1')->assertOk()->json('data');
        $bookingRow = collect($rooms)->firstWhere('id', $booking->id);
        $guests = collect($bookingRow['booking_rooms'][0]['guests'] ?? []);

        // Màn hình hóa đơn - Đăng ký cũ cần status từng khách để hiện riêng khách đã check out lẻ.
        $this->assertEqualsCanonicalizing([1, 2], $guests->pluck('status')->map(fn ($s) => (int) $s)->all());
        $this->assertTrue($guests->contains(fn ($g) => (string) ($g['guest_id'] ?? '') === (string) $out->id));
    }

    public function test_room_map_counts_only_guests_still_in_the_room(): void
    {
        $booking = $this->booking('2026-08-09', '2026-08-11');
        $room = $this->inhouseRoom($booking, '401');
        $this->guest($room, 'Guest 1', BookingRoomGuest::STATUS_CHECKED_IN, true);
        $this->guest($room, 'Guest 2', BookingRoomGuest::STATUS_CHECKED_IN);
        $this->guest($room, 'Guest 3', BookingRoomGuest::STATUS_CHECKED_OUT);
        $child = BookingChild::create(['booking_id' => $booking->id, 'booking_room_id' => $room->id, 'full_name' => 'Child 1', 'age_group' => 'child', 'child_status' => 2]);
        \App\Models\BookingRoomChild::where('booking_child_id', $child->id)->update(['status' => 1]);

        $rooms = collect($this->getJson('/api/rooms?date=2026-08-10')->assertOk()->json('data'));
        $row = $rooms->firstWhere('room_number', '401');

        $this->assertSame(2, (int) $row['adults']);
        $this->assertSame(0, (int) $row['children']);
        $this->assertSame(2, (int) $row['guest_count']);
        // Note 26/11: tooltip danh sách tên khách cũng không còn khách đã check out.
        $this->assertSame(['Guest 1', 'Guest 2'], $row['guest_details']);
    }

    public function test_old_registration_departure_filter_includes_booking_with_guest_checked_out_in_range(): void
    {
        $booking = $this->booking('2026-08-09', '2026-08-20');
        $room = $this->room($booking, '401', '2026-08-09', '2026-08-20', BookingRoom::STATUS_CHECKED_IN);
        $this->guest($room, 'Guest 1', BookingRoomGuest::STATUS_CHECKED_IN, true);
        $out = $this->guest($room, 'Guest 3', BookingRoomGuest::STATUS_CHECKED_OUT);
        BookingRoomGuest::where('guest_id', $out->id)->update(['actual_checkout_date' => '2026-08-10 11:00:00']);

        $inRange = collect($this->getJson('/api/bookings?status=0,1,2,3,4&with_billing=1&stay_only=1&from_date=2026-08-10&to_date=2026-08-10&date_type=departure')->assertOk()->json('data'));
        $outRange = collect($this->getJson('/api/bookings?status=0,1,2,3,4&with_billing=1&stay_only=1&from_date=2026-08-12&to_date=2026-08-12&date_type=departure')->assertOk()->json('data'));

        $this->assertNotNull($inRange->firstWhere('id', $booking->id));
        $this->assertNull($outRange->firstWhere('id', $booking->id));
    }

    /**
     * Note 26/11: lưu lại đăng ký (Tạo đăng ký) sau khi check out sớm 1 khách không được xóa
     * hay đổi trạng thái khách/trẻ em đã check out, khách còn ở giữ nguyên.
     */
    public function test_saving_registration_keeps_checked_out_guest_and_child(): void
    {
        $booking = $this->booking('2026-08-09', '2026-08-11');
        $room = $this->inhouseRoom($booking, '401');
        $room->update(['adults' => 2, 'children_qty' => 1]);
        $primary = $this->guest($room, 'Guest 1', BookingRoomGuest::STATUS_CHECKED_IN, true);
        $staying = $this->guest($room, 'Guest 2', BookingRoomGuest::STATUS_CHECKED_IN);
        $out = $this->guest($room, 'Guest 3', BookingRoomGuest::STATUS_CHECKED_OUT);
        $childIn = BookingChild::create(['booking_id' => $booking->id, 'booking_room_id' => $room->id, 'full_name' => 'Child 1', 'age_group' => 'child', 'child_status' => 1]);
        $childOut = BookingChild::create(['booking_id' => $booking->id, 'booking_room_id' => $room->id, 'full_name' => 'Child 2', 'age_group' => 'child', 'child_status' => 2]);
        \Illuminate\Support\Facades\DB::table('markets')->insertOrIgnore(['id' => 1, 'name' => 'FIT', 'code' => 'FIT']);
        \Illuminate\Support\Facades\DB::table('customer_sources')->insertOrIgnore(['id' => 1, 'name' => 'WalkIn', 'code' => 'WI']);
        \Illuminate\Support\Facades\DB::table('companies')->insertOrIgnore(['id' => 1, 'name' => 'WalkIn Company', 'code' => 'WIC']);

        $this->putJson("/api/bookings/{$booking->id}", [
            'booking_name' => 'Row474', 'arrival_date' => '2026-08-09', 'departure_date' => '2026-08-11', 'num_of_days' => 2,
            'registration_status_id' => 1, 'company_id' => 1, 'market_id' => 1, 'customer_source_id' => 1,
            'room_allocations' => [[
                'roomClassId' => $this->roomClass->id, 'quantity' => 1,
                'rooms' => [[
                    'bookingRoomId' => $room->id, 'roomNumber' => '401', 'arrivalDate' => '2026-08-09', 'departureDate' => '2026-08-11',
                    'price' => 1000000, 'adults' => 2, 'children' => 1, 'guestName' => 'Guest 1',
                ]],
            ]],
        ])->assertSuccessful();

        $statuses = BookingRoomGuest::where('booking_room_id', $room->id)->pluck('status', 'guest_id')->map(fn ($s) => (int) $s);
        $this->assertSame(BookingRoomGuest::STATUS_CHECKED_OUT, $statuses[$out->id] ?? null, 'Khách đã check out bị xóa hoặc đổi trạng thái');
        $this->assertSame(BookingRoomGuest::STATUS_CHECKED_IN, $statuses[$staying->id] ?? null, 'Khách còn ở bị xóa');
        $this->assertSame(BookingRoomGuest::STATUS_CHECKED_IN, $statuses[$primary->id] ?? null);
        $this->assertNotNull(BookingChild::find($childOut->id), 'Trẻ em đã check out bị xóa');
        $this->assertSame(2, (int) BookingChild::find($childOut->id)->child_status);
        $this->assertNotNull(BookingChild::find($childIn->id), 'Trẻ em còn ở bị xóa');
    }

    // ---- Note 27/11: khôi phục khách đã check out lẻ (phòng vẫn còn khách ở) ----

    private function grantCheckout(): void
    {
        $role = $this->user->roles()->first();
        foreach (['fo.checkout', 'fo.frontdesk.view'] as $code) {
            $permission = Permission::firstOrCreate(['code' => $code], ['name' => $code, 'module' => 'FO']);
            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }
    }

    /** Phòng 2 khách đang ở, check out lẻ 1 khách qua API Trả phòng của màn Hóa đơn. */
    private function roomWithOneGuestCheckedOut(): array
    {
        $booking = $this->booking('2026-08-09', '2026-08-11');
        $room = $this->inhouseRoom($booking, '401');
        $room->update(['adults' => 2]);
        $staying = $this->guest($room, 'Guest 1', BookingRoomGuest::STATUS_CHECKED_IN, true);
        $leaving = $this->guest($room, 'Guest 2', BookingRoomGuest::STATUS_CHECKED_IN);

        $this->postJson("/api/booking-rooms/{$room->id}/checkout", ['guest_ids' => [(string) $leaving->id]])->assertSuccessful();
        $this->assertSame(1, (int) $room->fresh()->adults, 'Check out lẻ phải giảm số người lớn trên booking_rooms');
        $this->assertSame(BookingRoom::STATUS_CHECKED_IN, (int) $room->fresh()->status);

        return [$room, $staying, $leaving];
    }

    public function test_note_2711_checked_out_guest_of_inhouse_room_can_be_restored(): void
    {
        $this->grantCheckout();
        [$room, , $leaving] = $this->roomWithOneGuestCheckedOut();

        $this->postJson("/api/booking-rooms/{$room->id}/guests/{$leaving->id}/restore-checkout")
            ->assertSuccessful()
            ->assertJsonPath('success', true);

        $pivot = BookingRoomGuest::where('booking_room_id', $room->id)->where('guest_id', $leaving->id)->first();
        $this->assertSame(BookingRoomGuest::STATUS_CHECKED_IN, (int) $pivot->status);
        // Trở lại như khách đang ở: ngày/giờ đi dự kiến của phòng, không còn người check out.
        $this->assertSame('2026-08-11', \Illuminate\Support\Carbon::parse($pivot->actual_checkout_date)->toDateString());
        $this->assertSame(\App\Support\StandardStayTimes::checkOut(), $pivot->actual_checkout_time);
        $this->assertNull($pivot->checkout_by);
        $this->assertSame(2, (int) $room->fresh()->adults, 'Khôi phục phải cộng lại số người lớn trên booking_rooms');
        $this->assertSame(BookingRoom::STATUS_CHECKED_IN, (int) $room->fresh()->status);

        // Sơ đồ phòng đếm lại đủ 2 khách.
        $row = collect($this->getJson('/api/rooms?date=2026-08-10')->assertOk()->json('data'))->firstWhere('room_number', '401');
        $this->assertSame(2, (int) $row['adults']);
    }

    public function test_note_2711_restored_guest_can_be_checked_out_again(): void
    {
        $this->grantCheckout();
        [$room, , $leaving] = $this->roomWithOneGuestCheckedOut();
        $this->postJson("/api/booking-rooms/{$room->id}/guests/{$leaving->id}/restore-checkout")->assertSuccessful();

        $this->postJson("/api/booking-rooms/{$room->id}/checkout", ['guest_ids' => [(string) $leaving->id]])->assertSuccessful();

        $this->assertSame(BookingRoomGuest::STATUS_CHECKED_OUT, (int) BookingRoomGuest::where('booking_room_id', $room->id)->where('guest_id', $leaving->id)->value('status'));
        $this->assertSame(1, (int) $room->fresh()->adults);
    }

    public function test_note_2711_guest_restore_does_not_require_recheckout_role(): void
    {
        $this->grantCheckout();
        [$room, , $leaving] = $this->roomWithOneGuestCheckedOut();
        // Khách không yêu cầu phân quyền RoleUserReCheckout cho việc khôi phục khách.
        \App\Models\HotelConfig::updateOrCreate(['name' => 'RoleUserReCheckout'], ['value' => 'other_role']);

        $this->postJson("/api/booking-rooms/{$room->id}/guests/{$leaving->id}/restore-checkout")->assertSuccessful();
        $this->assertSame(2, (int) $room->fresh()->adults);
    }

    public function test_note_2711_guest_checked_out_on_an_earlier_day_can_be_restored_while_room_is_inhouse(): void
    {
        $this->grantCheckout();
        [$room, , $leaving] = $this->roomWithOneGuestCheckedOut();
        // Không giới hạn ngày hệ thống: phòng còn inhouse là được khôi phục.
        SystemDateRoll::query()->update(['system_date' => '2026-08-10 00:00:00']);

        $this->postJson("/api/booking-rooms/{$room->id}/guests/{$leaving->id}/restore-checkout")->assertSuccessful();
        $this->assertSame(BookingRoomGuest::STATUS_CHECKED_IN, (int) BookingRoomGuest::where('guest_id', $leaving->id)->value('status'));
        $this->assertSame(2, (int) $room->fresh()->adults);
    }

    public function test_note_2711_guest_restore_rejected_when_room_already_checked_out(): void
    {
        $this->grantCheckout();
        $booking = $this->booking('2026-08-09', '2026-08-11');
        $room = $this->room($booking, '401', '2026-08-09', '2026-08-09', BookingRoom::STATUS_CHECKED_OUT);
        $guest = $this->guest($room, 'Guest 1', BookingRoomGuest::STATUS_CHECKED_OUT, true);
        BookingRoomGuest::where('guest_id', $guest->id)->update(['actual_checkout_date' => '2026-08-09', 'actual_checkout_time' => '10:00:00']);

        // Phòng đã trả hết khách: khôi phục theo phòng, không khôi phục lẻ từng khách.
        $this->postJson("/api/booking-rooms/{$room->id}/guests/{$guest->id}/restore-checkout")->assertStatus(422);
    }

    public function test_note_2711_guest_restore_rejects_guest_still_in_room(): void
    {
        $this->grantCheckout();
        [$room, $staying] = $this->roomWithOneGuestCheckedOut();

        $this->postJson("/api/booking-rooms/{$room->id}/guests/{$staying->id}/restore-checkout")->assertStatus(422);
        $this->assertSame(1, (int) $room->fresh()->adults);
    }

    // ---- Task 568: check out / khôi phục / in hóa đơn phải có lịch sử thao tác đọc được ----

    private function logsAfter(\Closure $action): array
    {
        $last = (int) \App\Models\ActivityLog::max('id');
        $action();

        return \App\Models\ActivityLog::where('id', '>', $last)->orderBy('id')->get(['action', 'component', 'description'])
            ->map(fn ($log) => [$log->action, $log->component, preg_replace('/Đăng Ký [A-Z]*\d+/u', 'Đăng Ký #', $log->description)])->all();
    }

    public function test_row568_partial_guest_checkout_and_restore_are_logged(): void
    {
        $this->grantCheckout();
        $logs = $this->logsAfter(fn () => [$this->room568, $this->leaving568] = [...$this->checkOutOneGuest()]);
        $room = $this->room568;

        $this->assertSame([['CheckOut', 'Trả phòng', "* Check Out Khách: Guest 2 - Phòng: 401 ({$room->id}) - Đăng Ký #"]], $logs);

        $logs = $this->logsAfter(fn () => $this->postJson("/api/booking-rooms/{$room->id}/guests/{$this->leaving568->id}/restore-checkout")->assertSuccessful());
        $this->assertSame([['Restore', 'Trả phòng', "* Khôi Phục Check Out Khách: Guest 2 - Phòng: 401 ({$room->id}) - Đăng Ký #"]], $logs);
    }

    private function checkOutOneGuest(): array
    {
        [$room, , $leaving] = $this->roomWithOneGuestCheckedOut();

        return [$room, $leaving];
    }

    public function test_row568_child_checkout_is_logged(): void
    {
        $this->grantCheckout();
        $booking = $this->booking('2026-08-09', '2026-08-11');
        $room = $this->inhouseRoom($booking, '401');
        $this->guest($room, 'Guest 1', BookingRoomGuest::STATUS_CHECKED_IN, true);
        $child = BookingChild::create(['booking_id' => $booking->id, 'booking_room_id' => $room->id, 'full_name' => 'Child 1', 'age_group' => 'child', 'child_status' => 1]);

        $logs = $this->logsAfter(fn () => $this->postJson("/api/booking-rooms/{$room->id}/children/{$child->id}/checkout")->assertSuccessful());

        $this->assertSame([['CheckOut', 'Trả phòng', "* Check Out Trẻ Em: Child 1 - Phòng: 401 ({$room->id}) - Đăng Ký #"]], $logs);
    }

    public function test_row568_invoice_print_is_logged_as_print_not_as_new_record(): void
    {
        $this->grantCheckout();
        $booking = $this->booking('2026-08-09', '2026-08-11');
        $this->inhouseRoom($booking, '401');

        $logs = $this->logsAfter(fn () => $this->postJson('/api/checkout/invoice-print', ['scope' => 'total', 'booking_id' => $booking->id])->assertSuccessful());

        $this->assertSame([['Report', 'Trả phòng', '* In Hóa Đơn Cho Đăng Ký ' . \App\Services\ActivityLogService::bookingCode($booking->id) . ' - Toàn bộ đăng ký']],
            array_map(fn ($row) => [$row[0], $row[1], str_replace('Đăng Ký #', 'Đăng Ký ' . \App\Services\ActivityLogService::bookingCode($booking->id), $row[2])], $logs));
    }
}
