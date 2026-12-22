<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingChild;
use App\Models\BookingRoom;
use App\Models\BookingRoomGuest;
use App\Models\BookingRoomService;
use App\Models\BookingRoomSpecialRequest;
use App\Models\Company;
use App\Models\CustomerSource;
use App\Models\Guest;
use App\Models\HotelConfig;
use App\Models\Market;
use App\Models\Payment;
use App\Models\Permission;
use App\Models\RegistrationStatus;
use App\Models\Role;
use App\Models\Room;
use App\Models\RoomClass;
use App\Models\RoomForm;
use App\Models\SalesInvoice;
use App\Models\ServiceBill;
use App\Models\SpecialRequest;
use App\Models\SystemDateRoll;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Kiểm thử hồi quy Đợt 2 (Vòng đời khách & Chuyển phòng):
 * SYS-LIFE-001..005, SYS-MOVE-001..004 và Bonus #3 (Booking/BookingRoom update guest sync).
 */
class Phase2StayLifecycleAndRoomMoveFixesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private RoomClass $roomClass;
    private RoomForm $roomForm;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['username' => 'phase2_user']);
        $role = Role::firstOrCreate(
            ['code' => 'phase2_admin'],
            ['name' => 'Phase 2 Admin', 'level' => 1, 'department_scope' => 'FO', 'is_active' => true]
        );
        $permissionCodes = [
            'fo.frontdesk.view',
            'fo.booking.create', 'fo.booking.view', 'fo.booking.edit',
            'fo.room.move', 'fo.checkin', 'fo.checkout',
            'fo.guest.add', 'fo.guest.edit', 'fo.guest.delete',
            'fo.service.add', 'fo.service.edit', 'fo.service.delete', 'fo.service.view',
            'fo.bill.view', 'fo.bill.create', 'fo.payment.create',
        ];
        foreach ($permissionCodes as $code) {
            $perm = Permission::firstOrCreate(['code' => $code], ['name' => $code, 'module' => 'FO']);
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }
        $this->user->roles()->syncWithoutDetaching([$role->id]);
        $this->actingAs($this->user);

        DB::table('booking_statuses')->insertOrIgnore([
            ['id' => Booking::STATUS_RESERVATION, 'name' => 'Reservation'],
            ['id' => Booking::STATUS_CHECKIN, 'name' => 'Checked In'],
            ['id' => Booking::STATUS_CHECKOUT, 'name' => 'Checked Out'],
            ['id' => Booking::STATUS_DELETED, 'name' => 'Deleted'],
            ['id' => Booking::STATUS_NO_SHOW, 'name' => 'No Show'],
            ['id' => Booking::STATUS_TRANSFER, 'name' => 'Moved'],
        ]);

        SystemDateRoll::create([
            'system_date' => '2026-08-16 00:00:00',
            'actual_date' => '2026-08-16 00:00:00',
            'shift' => '1',
            'username' => $this->user->username,
        ]);

        $this->roomClass = RoomClass::create([
            'code' => 'P2STD',
            'name' => 'Phase 2 Standard',
            'is_active' => true,
        ]);
        $this->roomForm = RoomForm::create([
            'code' => 'P2F',
            'name' => 'Phase 2 Form',
            'max_adults' => 4,
        ]);

        foreach (['101', '102', '103', '104'] as $number) {
            Room::create([
                'room_number' => $number,
                'room_class_id' => $this->roomClass->id,
                'room_form_id' => $this->roomForm->id,
                'floor' => 1,
                'max_guests' => 4,
                'status' => 'available',
                'room_status_code' => 'vacant_ready',
                'clean_status' => 'clean',
                'is_active' => true,
            ]);
        }
    }

    private function makeBooking(string $name, array $overrides = []): Booking
    {
        return Booking::create(array_merge([
            'booking_name' => $name,
            'booking_date' => '2026-08-14',
            'arrival_date' => '2026-08-14',
            'departure_date' => '2026-08-19',
            'status' => Booking::STATUS_CHECKIN,
            'created_by' => $this->user->username,
            'updated_by' => $this->user->username,
        ], $overrides));
    }

    private function makeRoom(Booking $booking, string $roomNumber, array $overrides = []): BookingRoom
    {
        return BookingRoom::create(array_merge([
            'booking_id' => $booking->id,
            'room_class_id' => $this->roomClass->id,
            'RoomKind' => $this->roomForm->id,
            'room_number' => $roomNumber,
            'arrival_date' => '2026-08-14',
            'actual_arrival_date' => '2026-08-14',
            'departure_date' => '2026-08-19',
            'rate' => 1000000,
            'adults' => 1,
            'status' => BookingRoom::STATUS_CHECKED_IN,
            'check_in_user' => 'original_clerk',
        ], $overrides));
    }

    private function attachGuest(BookingRoom $room, Guest $guest, bool $primary = false, int $status = BookingRoomGuest::STATUS_CHECKED_IN, array $overrides = []): BookingRoomGuest
    {
        return BookingRoomGuest::create(array_merge([
            'booking_room_id' => $room->id,
            'guest_id' => $guest->id,
            'is_primary' => $primary,
            'status' => $status,
            'actual_arrival_date' => '2026-08-14',
            'actual_arrival_time' => '14:00:00',
        ], $overrides));
    }

    private function makeBill(Booking $booking, BookingRoom $originRoom, ?Guest $guest, array $overrides = []): ServiceBill
    {
        return ServiceBill::create(array_merge([
            'Date' => '2026-08-15 00:00:00',
            'OpenTime' => '10:00',
            'Guest' => $guest?->full_name ?? '',
            'DepartmentId' => 'FO',
            'ServiceId' => 'MB',
            'DescriptionServive' => 'Minibar',
            'Quantity' => 1,
            'Amount' => 100000,
            'RegisterId1' => $booking->id,
            'RentalRoomId1' => $originRoom->id,
            'CustomerId1' => $guest?->id,
            'RegisterID2' => $booking->id,
            'RentalRoomId2' => $originRoom->id,
            'CustomerId2' => $guest?->id,
            'Status' => 1,
            'Edit' => 0,
            'Username' => $this->user->username,
        ], $overrides));
    }

    // =========================================================================
    // SYS-LIFE-001: GuestController::checkoutGuest
    // =========================================================================

    public function test_life001_checkout_guest_blocks_when_guest_has_unpaid_bill(): void
    {
        $booking = $this->makeBooking('LIFE-001 Unpaid');
        $room = $this->makeRoom($booking, '101', ['adults' => 2]);
        $g1 = Guest::create(['full_name' => 'Khách Chính']);
        $g2 = Guest::create(['full_name' => 'Khách Phụ Nợ']);
        $this->attachGuest($room, $g1, true);
        $this->attachGuest($room, $g2, false);
        $this->makeBill($booking, $room, $g2, ['PaymentId' => null, 'Status' => 1]);

        $this->postJson("/api/booking-rooms/{$room->id}/guests/{$g2->id}/checkout")
            ->assertStatus(422)
            ->assertJsonPath('code', 'unpaid_guest_bill');

        $this->assertDatabaseHas('booking_room_guests', [
            'booking_room_id' => $room->id,
            'guest_id' => $g2->id,
            'status' => BookingRoomGuest::STATUS_CHECKED_IN,
        ]);
        $this->assertSame(2, (int) $room->fresh()->adults);
    }

    public function test_life001_checkout_guest_partial_decrements_adults_transfers_primary_and_syncs_status(): void
    {
        $booking = $this->makeBooking('LIFE-001 Partial');
        $room = $this->makeRoom($booking, '101', ['adults' => 2]);
        $g1 = Guest::create(['full_name' => 'Khách Chính Out']);
        $g2 = Guest::create(['full_name' => 'Khách Phụ Ở Lại']);
        $this->attachGuest($room, $g1, true);
        $this->attachGuest($room, $g2, false);
        $nullBill = $this->makeBill($booking, $room, null, [
            'CustomerId1' => null,
            'CustomerId2' => null,
            'PaymentId' => 'P-001',
            'Status' => 2,
        ]);

        $this->postJson("/api/booking-rooms/{$room->id}/guests/{$g1->id}/checkout")
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame(1, (int) $room->fresh()->adults);
        $this->assertSame(BookingRoom::STATUS_CHECKED_IN, (int) $room->fresh()->status);
        $this->assertDatabaseHas('booking_room_guests', [
            'booking_room_id' => $room->id,
            'guest_id' => $g1->id,
            'status' => BookingRoomGuest::STATUS_CHECKED_OUT,
            'is_primary' => 0,
        ]);
        $this->assertDatabaseHas('booking_room_guests', [
            'booking_room_id' => $room->id,
            'guest_id' => $g2->id,
            'status' => BookingRoomGuest::STATUS_CHECKED_IN,
            'is_primary' => 1,
        ]);
        $this->assertSame(2, (int) $g1->fresh()->guest_status);
        $this->assertSame((string) $g1->id, (string) $nullBill->fresh()->CustomerId2);
    }

    public function test_life001_checkout_guest_last_guest_closes_room_booking_and_marks_vacant_dirty(): void
    {
        $booking = $this->makeBooking('LIFE-001 Last', ['departure_date' => '2026-08-16']);
        $room = $this->makeRoom($booking, '101', ['adults' => 1, 'departure_date' => '2026-08-16']);
        $g1 = Guest::create(['full_name' => 'Khách Duy Nhất']);
        $this->attachGuest($room, $g1, true);
        $bill = $this->makeBill($booking, $room, $g1, ['PaymentId' => null, 'Status' => 1]);

        // Còn bill chưa thanh toán -> chặn trả phòng
        $this->postJson("/api/booking-rooms/{$room->id}/guests/{$g1->id}/checkout")
            ->assertStatus(422)
            ->assertJsonPath('code', 'unpaid_bill');

        // Thanh toán xong -> checkout khách cuối cùng phải đóng luôn phòng + booking + vacant_dirty
        $bill->update(['PaymentId' => 'P-99', 'Status' => 2]);
        $this->postJson("/api/booking-rooms/{$room->id}/guests/{$g1->id}/checkout")
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame(BookingRoom::STATUS_CHECKED_OUT, (int) $room->fresh()->status);
        $this->assertSame(Booking::STATUS_CHECKOUT, (int) $booking->fresh()->status);
        $this->assertSame('vacant_dirty', Room::where('room_number', '101')->value('room_status_code'));
        // Full room checkout giữ is_primary = 1 trên khách cuối
        $this->assertDatabaseHas('booking_room_guests', [
            'booking_room_id' => $room->id,
            'guest_id' => $g1->id,
            'status' => BookingRoomGuest::STATUS_CHECKED_OUT,
            'is_primary' => 1,
        ]);
    }

    public function test_life001_checkout_guest_rejects_moved_and_noshow_guests(): void
    {
        $booking = $this->makeBooking('LIFE-001 Invalid Status');
        $room = $this->makeRoom($booking, '101', ['adults' => 1]);
        $stay = Guest::create(['full_name' => 'Đang Ở']);
        $moved = Guest::create(['full_name' => 'Đã Chuyển']);
        $noshow = Guest::create(['full_name' => 'No Show']);
        $this->attachGuest($room, $stay, true, BookingRoomGuest::STATUS_CHECKED_IN);
        $this->attachGuest($room, $moved, false, BookingRoomGuest::STATUS_MOVED);
        $this->attachGuest($room, $noshow, false, BookingRoomGuest::STATUS_NOSHOW);

        $this->postJson("/api/booking-rooms/{$room->id}/guests/{$moved->id}/checkout")->assertStatus(422);
        $this->postJson("/api/booking-rooms/{$room->id}/guests/{$noshow->id}/checkout")->assertStatus(422);
    }

    // =========================================================================
    // SYS-LIFE-002: GuestController::restoreGuestCheckout (Q3 guardrail + adults + primary)
    // =========================================================================

    public function test_life002_restore_guest_checkout_does_not_inflate_adults_keeps_single_primary_and_preserves_note2711(): void
    {
        // Note 27/11 (Q3): RoleUserReCheckout rỗng vẫn cho phép khôi phục khách lẻ khi phòng còn inhouse, kể cả out hôm trước.
        HotelConfig::updateOrCreate(['name' => 'RoleUserReCheckout'], ['value' => '']);

        $booking = $this->makeBooking('LIFE-002 Restore');
        $room = $this->makeRoom($booking, '101', ['adults' => 2]);
        $g1 = Guest::create(['full_name' => 'Khách 1']);
        $g2 = Guest::create(['full_name' => 'Khách 2']);
        $this->attachGuest($room, $g1, true);
        $this->attachGuest($room, $g2, false);

        // Mô phỏng dữ liệu bị lệch cũ: g1 đã out hôm trước nhưng adults vẫn là 2 và is_primary=1 còn dính
        BookingRoomGuest::where('booking_room_id', $room->id)
            ->where('guest_id', $g1->id)
            ->update([
                'status' => BookingRoomGuest::STATUS_CHECKED_OUT,
                'is_primary' => true,
                'actual_checkout_date' => '2026-08-15',
            ]);
        BookingRoomGuest::where('booking_room_id', $room->id)
            ->where('guest_id', $g2->id)
            ->update(['is_primary' => true]);

        // Khôi phục lần 1 (out ngày hôm trước, không cần RoleUserReCheckout) -> adults=2 (KHÔNG phình thành 3), chỉ 1 primary
        $this->postJson("/api/booking-rooms/{$room->id}/guests/{$g1->id}/restore-checkout")
            ->assertOk()
            ->assertJsonPath('success', true);
        $this->assertSame(2, (int) $room->fresh()->adults);
        $this->assertSame(1, BookingRoomGuest::where('booking_room_id', $room->id)->where('is_primary', true)->count());

        // Lặp lại checkout lẻ -> restore 3 chu kỳ liên tiếp: adults luôn 2 -> 1 -> 2, không bao giờ > 2
        for ($i = 0; $i < 3; $i++) {
            $this->postJson("/api/booking-rooms/{$room->id}/checkout", ['guest_ids' => [$g1->id]])->assertOk();
            $this->assertSame(1, (int) $room->fresh()->adults);
            $this->postJson("/api/booking-rooms/{$room->id}/guests/{$g1->id}/restore-checkout")->assertOk();
            $this->assertSame(2, (int) $room->fresh()->adults);
            $this->assertSame(1, BookingRoomGuest::where('booking_room_id', $room->id)->where('is_primary', true)->count());
        }
    }

    // =========================================================================
    // SYS-LIFE-003: GuestController::checkoutScope dual is_primary = 1
    // =========================================================================

    public function test_life003_partial_checkout_primary_demotes_departing_primary_after_pinning_null_bills(): void
    {
        $booking = $this->makeBooking('LIFE-003 Primary');
        $room = $this->makeRoom($booking, '101', ['adults' => 2]);
        $g1 = Guest::create(['full_name' => 'Khách Chính']);
        $g2 = Guest::create(['full_name' => 'Khách Phụ']);
        $this->attachGuest($room, $g1, true);
        $this->attachGuest($room, $g2, false);

        $unassignedPaidBill = $this->makeBill($booking, $room, null, [
            'CustomerId1' => null,
            'CustomerId2' => null,
            'PaymentId' => 'P-546',
            'Status' => 2,
        ]);

        $this->postJson("/api/booking-rooms/{$room->id}/checkout", ['guest_ids' => [$g1->id]])->assertOk();

        // Đóng dấu bill NULL cho khách chính vừa out trước khi hạ is_primary (Task 546)
        $this->assertSame((string) $g1->id, (string) $unassignedPaidBill->fresh()->CustomerId2);
        // Chỉ còn đúng 1 khách is_primary=1 (là khách đang ở g2), khách đã out g1 về is_primary=0
        $this->assertSame(1, BookingRoomGuest::where('booking_room_id', $room->id)->where('is_primary', true)->count());
        $this->assertDatabaseHas('booking_room_guests', [
            'booking_room_id' => $room->id,
            'guest_id' => $g1->id,
            'status' => BookingRoomGuest::STATUS_CHECKED_OUT,
            'is_primary' => 0,
        ]);
        $this->assertDatabaseHas('booking_room_guests', [
            'booking_room_id' => $room->id,
            'guest_id' => $g2->id,
            'status' => BookingRoomGuest::STATUS_CHECKED_IN,
            'is_primary' => 1,
        ]);
    }

    // =========================================================================
    // SYS-LIFE-004: CheckOutGuest_TransferBillPaidToPrimaryGuest = 1 scope
    // =========================================================================

    public function test_life004_transfer_bill_param_1_scoped_to_current_room_and_handles_empty_customer_id2(): void
    {
        HotelConfig::updateOrCreate(['name' => 'CheckOutGuest_TransferBillPaidToPrimaryGuest'], ['value' => '1']);

        $booking = $this->makeBooking('LIFE-004 Scope');
        $room = $this->makeRoom($booking, '101', ['adults' => 2]);
        $otherRoom = $this->makeRoom($booking, '102', ['adults' => 1]);
        $stay = Guest::create(['full_name' => 'Khách Ở Lại']);
        $leave = Guest::create(['full_name' => 'Khách Rời Phòng']);
        $this->attachGuest($room, $stay, true);
        $this->attachGuest($room, $leave, false);

        // 1. Bill đang ở phòng nguồn -> PHẢI chuyển sang $stay
        $roomBill = $this->makeBill($booking, $room, $leave, ['Status' => 2, 'PaymentId' => 'P1']);
        // 2. Bill legacy tại phòng với CustomerId2 = '' (chuỗi rỗng) -> PHẢI chuyển sang $stay
        $legacyEmptyStrBill = $this->makeBill($booking, $room, $leave, [
            'RegisterID2' => null,
            'RentalRoomId2' => null,
            'CustomerId2' => '',
            'Status' => 2,
            'PaymentId' => 'P2',
        ]);
        // 3. Bill đã đẩy về Master -> KHÔNG được đụng CustomerId2
        $masterBill = $this->makeBill($booking, $room, $leave, [
            'RegisterID2' => $booking->id,
            'RentalRoomId2' => null,
            'CustomerId2' => $leave->id,
            'Status' => 2,
            'PaymentId' => 'P3',
        ]);
        // 4. Bill đã chuyển sang phòng 102 -> KHÔNG được đụng CustomerId2
        $otherRoomBill = $this->makeBill($booking, $room, $leave, [
            'RentalRoomId2' => $otherRoom->id,
            'CustomerId2' => $leave->id,
            'Status' => 2,
            'PaymentId' => 'P4',
        ]);
        // 5. Bill đã hủy (Edit=1) -> KHÔNG được đụng CustomerId2
        $voidBill = $this->makeBill($booking, $room, $leave, [
            'Edit' => 1,
            'Status' => 2,
            'PaymentId' => 'P5',
        ]);

        $this->postJson("/api/booking-rooms/{$room->id}/checkout", ['guest_ids' => [$leave->id]])->assertOk();

        $this->assertSame((string) $stay->id, (string) $roomBill->fresh()->CustomerId2);
        $this->assertSame((string) $stay->id, (string) $legacyEmptyStrBill->fresh()->CustomerId2);
        $this->assertSame((string) $leave->id, (string) $masterBill->fresh()->CustomerId2);
        $this->assertSame((string) $leave->id, (string) $otherRoomBill->fresh()->CustomerId2);
        $this->assertSame((string) $leave->id, (string) $voidBill->fresh()->CustomerId2);
    }

    // =========================================================================
    // SYS-LIFE-005: addGuest & removeGuest
    // =========================================================================

    public function test_life005_add_guest_saves_extended_fields_enforces_single_primary_and_ignores_inactive_rows(): void
    {
        $booking = $this->makeBooking('LIFE-005 Add');
        $room = $this->makeRoom($booking, '101', ['adults' => 1]);
        $stay = Guest::create(['full_name' => 'Khách Đang Ở']);
        $out = Guest::create(['full_name' => 'Khách Đã Out']);
        $cancelled = Guest::create(['full_name' => 'Khách Hủy']);
        $moved = Guest::create(['full_name' => 'Khách Chuyển']);
        $this->attachGuest($room, $stay, true, BookingRoomGuest::STATUS_CHECKED_IN);
        $this->attachGuest($room, $out, false, BookingRoomGuest::STATUS_CHECKED_OUT);
        $this->attachGuest($room, $cancelled, false, BookingRoomGuest::STATUS_CANCELLED);
        $this->attachGuest($room, $moved, false, BookingRoomGuest::STATUS_MOVED);

        $res = $this->postJson("/api/booking-rooms/{$room->id}/guests", [
            'full_name' => 'Khách Mới VIP',
            'title' => 'Ms.',
            'id_type' => 'CCCD',
            'id_number' => '079099000111',
            'id_issue_date' => '2024-01-15',
            'residence_type' => '1',
            'guest_type' => '2',
            'is_primary' => true,
        ])->assertStatus(201);

        $newGuestId = $res->json('data.guest.id');
        $newGuest = Guest::findOrFail($newGuestId);
        $this->assertSame('Ms.', $newGuest->title);
        $this->assertSame('CCCD', $newGuest->id_type);
        $this->assertSame('2024-01-15', $newGuest->id_issue_date?->toDateString());
        $this->assertSame('1', (string) $newGuest->residence_type);
        $this->assertSame('2', (string) $newGuest->guest_type);

        // Chỉ đếm 2 khách đang ở (stay + newGuest), bỏ qua out/cancelled/moved
        $this->assertSame(2, (int) $room->fresh()->adults);
        // Chỉ có đúng 1 is_primary = 1 (khách mới)
        $this->assertSame(1, BookingRoomGuest::where('booking_room_id', $room->id)->where('is_primary', true)->count());
        $this->assertDatabaseHas('booking_room_guests', [
            'booking_room_id' => $room->id,
            'guest_id' => $newGuestId,
            'is_primary' => 1,
        ]);

        // Phòng STATUS_BOOKED đặt trước 3 người lớn, mới nhập 1 tên -> thêm người thứ 2 không được co adults xuống 2
        $bookedRoom = $this->makeRoom($booking, '102', ['adults' => 3, 'status' => BookingRoom::STATUS_BOOKED]);
        $bGuest = Guest::create(['full_name' => 'Khách Đặt 1']);
        $this->attachGuest($bookedRoom, $bGuest, true, BookingRoomGuest::STATUS_ACTIVE);

        $this->postJson("/api/booking-rooms/{$bookedRoom->id}/guests", [
            'full_name' => 'Khách Đặt 2',
        ])->assertStatus(201);
        $this->assertSame(3, (int) $bookedRoom->fresh()->adults);
    }

    public function test_life005_remove_guest_excludes_cancelled_and_noshow_from_active_adults(): void
    {
        $booking = $this->makeBooking('LIFE-005 Remove');
        $room = $this->makeRoom($booking, '101', ['adults' => 1, 'arrival_date' => '2026-08-16', 'actual_arrival_date' => '2026-08-16']);
        $stay = Guest::create(['full_name' => 'Khách Duy Nhất']);
        $cancelled = Guest::create(['full_name' => 'Khách Hủy']);
        $noshow = Guest::create(['full_name' => 'Khách NoShow']);
        $this->attachGuest($room, $stay, true, BookingRoomGuest::STATUS_CHECKED_IN, ['actual_arrival_date' => '2026-08-16']);
        $this->attachGuest($room, $cancelled, false, BookingRoomGuest::STATUS_CANCELLED, ['actual_arrival_date' => '2026-08-16']);
        $this->attachGuest($room, $noshow, false, BookingRoomGuest::STATUS_NOSHOW, ['actual_arrival_date' => '2026-08-16']);

        // Chỉ còn 1 khách đang ở (2 dòng kia là hủy & no-show) -> phải chặn xóa
        $this->deleteJson("/api/booking-rooms/{$room->id}/guests/{$stay->id}")
            ->assertStatus(422);

        // Thêm khách đang ở thứ 2 -> xóa khách chính phải đẩy khách đang ở thứ 2 lên primary và adults = 1 (không đếm hủy/no-show)
        $stay2 = Guest::create(['full_name' => 'Khách Đang Ở 2']);
        $this->attachGuest($room, $stay2, false, BookingRoomGuest::STATUS_CHECKED_IN, ['actual_arrival_date' => '2026-08-16']);
        $room->update(['adults' => 2]);

        $this->deleteJson("/api/booking-rooms/{$room->id}/guests/{$stay->id}")->assertOk();
        $this->assertSame(1, (int) $room->fresh()->adults);
        $this->assertDatabaseHas('booking_room_guests', [
            'booking_room_id' => $room->id,
            'guest_id' => $stay2->id,
            'is_primary' => 1,
        ]);
    }

    // =========================================================================
    // SYS-MOVE-001: status=3 exclusion, status=2 timestamp preservation, 0-guest guard, primary, merge dedup
    // =========================================================================

    public function test_move001_available_move_ignores_cancelled_preserves_early_checkout_timestamp_and_blocks_zero_staying(): void
    {
        $booking = $this->makeBooking('MOVE-001 Available');
        $source = $this->makeRoom($booking, '101', ['adults' => 1]);
        $stay = Guest::create(['full_name' => 'Khách Đang Ở']);
        $earlyOut = Guest::create(['full_name' => 'Khách Out Sớm']);
        $cancelled = Guest::create(['full_name' => 'Khách Đã Hủy']);

        $this->attachGuest($source, $stay, true, BookingRoomGuest::STATUS_CHECKED_IN);
        $this->attachGuest($source, $earlyOut, false, BookingRoomGuest::STATUS_CHECKED_OUT, [
            'actual_checkout_date' => '2026-08-15',
            'actual_checkout_time' => '09:15:00',
            'checkout_by' => 'early_clerk',
        ]);
        $this->attachGuest($source, $cancelled, false, BookingRoomGuest::STATUS_CANCELLED);

        // Chọn mỗi khách đã out hoặc đã hủy -> phải chặn 422 (0 khách đang ở)
        $this->postJson("/api/bookings/{$booking->id}/rooms/{$source->id}/move", [
            'move_type' => 'available',
            'target_room_number' => '102',
            'reason' => 'Test 0 staying',
            'selected_guest_ids' => [$earlyOut->id],
        ])->assertStatus(422);

        $this->postJson("/api/bookings/{$booking->id}/rooms/{$source->id}/move", [
            'move_type' => 'available',
            'target_room_number' => '102',
            'reason' => 'Test cancelled only',
            'selected_guest_ids' => [$cancelled->id],
        ])->assertStatus(422);

        // Chuyển khách đang ở -> khách out sớm đi theo giữ status=2 (Task 555), phòng cũ giữ nguyên timestamp checkout gốc;
        // khách hủy (status=3) ở nguyên phòng cũ và KHÔNG được phục sinh sang phòng mới!
        $this->postJson("/api/bookings/{$booking->id}/rooms/{$source->id}/move", [
            'move_type' => 'available',
            'target_room_number' => '102',
            'reason' => 'Chuyển phòng hợp lệ',
            'selected_guest_ids' => [$stay->id],
        ])->assertOk()->assertJsonPath('success', true);

        $target = BookingRoom::where('booking_id', $booking->id)->where('room_number', '102')->firstOrFail();

        // Phòng cũ: stay -> 100 (mốc ngày hệ thống), earlyOut -> 100 (GIỮ mốc 2026-08-15 09:15:00 early_clerk), cancelled -> giữ nguyên 3
        $srcEarly = BookingRoomGuest::where('booking_room_id', $source->id)->where('guest_id', $earlyOut->id)->firstOrFail();
        $this->assertSame(BookingRoomGuest::STATUS_MOVED, (int) $srcEarly->status);
        $this->assertSame('2026-08-15', $srcEarly->actual_checkout_date?->toDateString());
        $this->assertSame('09:15:00', $srcEarly->actual_checkout_time);
        $this->assertSame('early_clerk', $srcEarly->checkout_by);

        $this->assertDatabaseHas('booking_room_guests', [
            'booking_room_id' => $source->id,
            'guest_id' => $cancelled->id,
            'status' => BookingRoomGuest::STATUS_CANCELLED,
        ]);

        // Phòng mới: chỉ có stay (status=1, primary=1) và earlyOut (status=2, primary=0); KHÔNG có cancelled
        $this->assertSame(1, (int) $target->adults);
        $this->assertDatabaseHas('booking_room_guests', [
            'booking_room_id' => $target->id,
            'guest_id' => $stay->id,
            'status' => BookingRoomGuest::STATUS_CHECKED_IN,
            'is_primary' => 1,
        ]);
        $this->assertDatabaseHas('booking_room_guests', [
            'booking_room_id' => $target->id,
            'guest_id' => $earlyOut->id,
            'status' => BookingRoomGuest::STATUS_CHECKED_OUT,
            'is_primary' => 0,
        ]);
        $this->assertDatabaseMissing('booking_room_guests', [
            'booking_room_id' => $target->id,
            'guest_id' => $cancelled->id,
        ]);
    }

    public function test_move001_partial_available_move_sets_primary_on_new_room_and_promotes_only_active_guest_on_source(): void
    {
        $booking = $this->makeBooking('MOVE-001 Partial Primary');
        $source = $this->makeRoom($booking, '101', ['adults' => 2]);
        $primary = Guest::create(['full_name' => 'Khách Chính']);
        $earlyOut = Guest::create(['full_name' => 'Khách Out Trước']);
        $cancelled = Guest::create(['full_name' => 'Khách Hủy']);
        $secondary = Guest::create(['full_name' => 'Khách Phụ Đang Ở']);

        // Đặt thứ tự id để earlyOut & cancelled đứng TRƯỚC secondary nhằm kiểm chứng không promote nhầm
        $this->attachGuest($source, $primary, true, BookingRoomGuest::STATUS_CHECKED_IN);
        $this->attachGuest($source, $earlyOut, false, BookingRoomGuest::STATUS_CHECKED_OUT);
        $this->attachGuest($source, $cancelled, false, BookingRoomGuest::STATUS_CANCELLED);
        $this->attachGuest($source, $secondary, false, BookingRoomGuest::STATUS_CHECKED_IN);

        // 1. Chuyển riêng khách chính sang 102 -> 101 phải promote $secondary (KHÔNG phải $earlyOut hay $cancelled)
        $this->postJson("/api/bookings/{$booking->id}/rooms/{$source->id}/move", [
            'move_type' => 'available',
            'target_room_number' => '102',
            'reason' => 'Tách khách chính',
            'selected_guest_ids' => [$primary->id],
        ])->assertOk();

        $this->assertDatabaseHas('booking_room_guests', [
            'booking_room_id' => $source->id,
            'guest_id' => $secondary->id,
            'is_primary' => 1,
        ]);
        $this->assertDatabaseHas('booking_room_guests', [
            'booking_room_id' => $source->id,
            'guest_id' => $earlyOut->id,
            'is_primary' => 0,
        ]);

        // 2. Thêm 1 khách phụ nữa vào phòng 102 rồi tách riêng khách phụ sang 103 -> 103 phải tự có is_primary=1
        $room102 = BookingRoom::where('booking_id', $booking->id)->where('room_number', '102')->firstOrFail();
        $subOn102 = Guest::create(['full_name' => 'Khách Phụ 102']);
        $this->attachGuest($room102, $subOn102, false, BookingRoomGuest::STATUS_CHECKED_IN);
        $room102->update(['adults' => 2]);

        $this->postJson("/api/bookings/{$booking->id}/rooms/{$room102->id}/move", [
            'move_type' => 'available',
            'target_room_number' => '103',
            'reason' => 'Tách khách phụ',
            'selected_guest_ids' => [$subOn102->id],
        ])->assertOk();

        $room103 = BookingRoom::where('booking_id', $booking->id)->where('room_number', '103')->firstOrFail();
        $this->assertDatabaseHas('booking_room_guests', [
            'booking_room_id' => $room103->id,
            'guest_id' => $subOn102->id,
            'is_primary' => 1,
        ]);
    }

    public function test_move001_merge_ignores_cancelled_protects_target_active_guest_and_deduplicates_adults(): void
    {
        $booking = $this->makeBooking('MOVE-001 Merge');
        $source = $this->makeRoom($booking, '101', ['adults' => 2]);
        $target = $this->makeRoom($booking, '102', ['adults' => 1]);

        $staySource = Guest::create(['full_name' => 'Khách Nguồn']);
        $targetActive = Guest::create(['full_name' => 'Khách Đích Đang Ở']);
        $cancelled = Guest::create(['full_name' => 'Khách Nguồn Hủy']);

        // $targetActive đang ở (status=1, primary=1) tại 102, nhưng từng ở và đã out (status=2) tại 101;
        // $staySource cũng đồng thời có mặt ở 101; $cancelled là status=3 tại 101.
        $this->attachGuest($source, $staySource, true, BookingRoomGuest::STATUS_CHECKED_IN);
        $this->attachGuest($source, $targetActive, false, BookingRoomGuest::STATUS_CHECKED_OUT, [
            'actual_checkout_date' => '2026-08-15',
            'actual_checkout_time' => '10:00:00',
            'checkout_by' => 'prev_clerk',
        ]);
        $this->attachGuest($source, $cancelled, false, BookingRoomGuest::STATUS_CANCELLED);
        $this->attachGuest($target, $targetActive, true, BookingRoomGuest::STATUS_CHECKED_IN);

        $this->postJson("/api/bookings/{$booking->id}/rooms/{$source->id}/move", [
            'move_type' => 'merge',
            'target_room_number' => '102',
            'reason' => 'Gộp phòng kiểm tra bảo vệ khách đích',
            'selected_guest_ids' => [$staySource->id],
            'confirm_exceed_capacity' => true,
        ])->assertOk();

        // $targetActive tại phòng 102 PHẢI giữ nguyên status=1 và is_primary=1 (KHÔNG bị hạ về status=2!)
        $this->assertDatabaseHas('booking_room_guests', [
            'booking_room_id' => $target->id,
            'guest_id' => $targetActive->id,
            'status' => BookingRoomGuest::STATUS_CHECKED_IN,
            'is_primary' => 1,
        ]);
        // $cancelled không bị copy sang 102 và giữ nguyên status=3 ở 101
        $this->assertDatabaseMissing('booking_room_guests', [
            'booking_room_id' => $target->id,
            'guest_id' => $cancelled->id,
        ]);
        $this->assertDatabaseHas('booking_room_guests', [
            'booking_room_id' => $source->id,
            'guest_id' => $cancelled->id,
            'status' => BookingRoomGuest::STATUS_CANCELLED,
        ]);
        // adults của target = 2 (targetActive + staySource)
        $this->assertSame(2, (int) $target->fresh()->adults);

        // Trường hợp gộp trùng 1 khách đang có sẵn trong phòng đích -> không đếm trùng adults!
        $source2 = $this->makeRoom($booking, '103', ['adults' => 1]);
        $this->attachGuest($source2, $staySource, true, BookingRoomGuest::STATUS_CHECKED_IN);

        $this->postJson("/api/bookings/{$booking->id}/rooms/{$source2->id}/move", [
            'move_type' => 'merge',
            'target_room_number' => '102',
            'reason' => 'Gộp khách trùng',
            'selected_guest_ids' => [$staySource->id],
            'confirm_exceed_capacity' => true,
        ])->assertOk();
        $this->assertSame(2, (int) $target->fresh()->adults);
    }

    // =========================================================================
    // SYS-MOVE-002: available bills, partial primary payments, cross-booking sync, merge is_posted=0
    // =========================================================================

    public function test_move002_available_full_move_transfers_null_and_legacy_room_bills_but_keeps_master(): void
    {
        $booking = $this->makeBooking('MOVE-002 Available Bills');
        $source = $this->makeRoom($booking, '101', ['adults' => 1]);
        $g1 = Guest::create(['full_name' => 'Khách 101']);
        $this->attachGuest($source, $g1, true);

        $nullGuestRoomBill = $this->makeBill($booking, $source, null, [
            'RentalRoomId2' => $source->id,
            'CustomerId1' => null,
            'CustomerId2' => null,
        ]);
        $legacyRoomBill = $this->makeBill($booking, $source, $g1, [
            'RegisterID2' => null,
            'RentalRoomId2' => null,
            'CustomerId2' => null,
        ]);
        $masterBill = $this->makeBill($booking, $source, $g1, [
            'ServiceId' => 'RM',
            'RegisterID2' => $booking->id,
            'RentalRoomId2' => null,
            'CustomerId2' => null,
        ]);
        $editedBill = $this->makeBill($booking, $source, $g1, ['Edit' => 1]);

        $this->postJson("/api/bookings/{$booking->id}/rooms/{$source->id}/move", [
            'move_type' => 'available',
            'target_room_number' => '102',
            'reason' => 'Chuyển toàn bộ phòng',
        ])->assertOk();

        $target = BookingRoom::where('booking_id', $booking->id)->where('room_number', '102')->firstOrFail();
        $this->assertSame((string) $target->id, (string) $nullGuestRoomBill->fresh()->RentalRoomId2);
        $this->assertSame((string) $target->id, (string) $legacyRoomBill->fresh()->RentalRoomId2);
        $this->assertNull($masterBill->fresh()->RentalRoomId2);
        $this->assertSame((string) $source->id, (string) $editedBill->fresh()->RentalRoomId2);
    }

    public function test_move002_available_partial_primary_move_does_not_steal_staying_secondary_bills_or_payments(): void
    {
        $booking = $this->makeBooking('MOVE-002 Partial Primary');
        $source = $this->makeRoom($booking, '101', ['adults' => 2]);
        $primary = Guest::create(['full_name' => 'Khách Chính']);
        $secondary = Guest::create(['full_name' => 'Khách Phụ Ở Lại']);
        $this->attachGuest($source, $primary, true);
        $this->attachGuest($source, $secondary, false);

        $primaryBill = $this->makeBill($booking, $source, $primary);
        $unassignedBill = $this->makeBill($booking, $source, null, ['CustomerId1' => null, 'CustomerId2' => null]);
        $secondaryBill = $this->makeBill($booking, $source, $secondary);

        $primaryPay = Payment::create([
            'booking_id' => $booking->id, 'booking_room_id' => $source->id, 'guest_id' => $primary->id,
            'date' => '2026-08-15', 'amount' => 200000, 'folio_id' => 1, 'status' => Payment::STATUS_PAID, 'edit_flag' => 0,
        ]);
        $unassignedPay = Payment::create([
            'booking_id' => $booking->id, 'booking_room_id' => $source->id, 'guest_id' => null,
            'date' => '2026-08-15', 'amount' => 150000, 'folio_id' => 1, 'status' => Payment::STATUS_PAID, 'edit_flag' => 0,
        ]);
        $secondaryPay = Payment::create([
            'booking_id' => $booking->id, 'booking_room_id' => $source->id, 'guest_id' => $secondary->id,
            'date' => '2026-08-15', 'amount' => 300000, 'folio_id' => 1, 'status' => Payment::STATUS_PAID, 'edit_flag' => 0,
        ]);

        $this->postJson("/api/bookings/{$booking->id}/rooms/{$source->id}/move", [
            'move_type' => 'available',
            'target_room_number' => '102',
            'reason' => 'Tách riêng khách chính',
            'selected_guest_ids' => [$primary->id],
        ])->assertOk();

        $target = BookingRoom::where('booking_id', $booking->id)->where('room_number', '102')->firstOrFail();

        $this->assertSame((string) $target->id, (string) $primaryBill->fresh()->RentalRoomId2);
        $this->assertSame((string) $target->id, (string) $unassignedBill->fresh()->RentalRoomId2);
        $this->assertSame((string) $source->id, (string) $secondaryBill->fresh()->RentalRoomId2);

        $this->assertSame((string) $target->id, (string) $primaryPay->fresh()->booking_room_id);
        $this->assertSame((string) $target->id, (string) $unassignedPay->fresh()->booking_room_id);
        $this->assertSame((string) $source->id, (string) $secondaryPay->fresh()->booking_room_id);
    }

    public function test_move002_cross_booking_merge_syncs_payment_invoice_booking_id_payment_value_and_keeps_posted_services(): void
    {
        $sourceBooking = $this->makeBooking('BK Nguồn', ['payment_value' => 500000]);
        $targetBooking = $this->makeBooking('BK Đích', ['payment_value' => 0]);
        $sourceRoom = $this->makeRoom($sourceBooking, '101', ['adults' => 1]);
        $targetRoom = $this->makeRoom($targetBooking, '102', ['adults' => 1]);
        $srcGuest = Guest::create(['full_name' => 'Khách BK Nguồn']);
        $tgtGuest = Guest::create(['full_name' => 'Khách BK Đích']);
        $otherGuest = Guest::create(['full_name' => 'Khách Cũ Đã Rời']);
        $this->attachGuest($sourceRoom, $srcGuest, true);
        $this->attachGuest($targetRoom, $tgtGuest, true);

        $deposit = Payment::create([
            'booking_id' => $sourceBooking->id,
            'booking_room_id' => $sourceRoom->id,
            'guest_id' => $srcGuest->id,
            'date' => '2026-08-15',
            'amount' => 500000,
            'pack2' => Payment::PACK2_DEPOSIT,
            'folio_id' => 1,
            'status' => Payment::STATUS_PAID,
            'edit_flag' => 0,
        ]);
        $invoice = SalesInvoice::create([
            'booking_id' => $sourceBooking->id,
            'booking_room_id' => $sourceRoom->id,
            'guest_room_id' => $sourceRoom->id . $srcGuest->id,
            'guest_id' => $srcGuest->id,
            'room' => 'R:101',
            'invoice_date' => '2026-08-15 10:00:00',
            'amount' => 500000,
            'status' => 1,
            'payment_code' => (string) $deposit->id,
        ]);

        // Dịch vụ chưa post tương lai (is_posted=0) -> PHẢI chuyển sang phòng đích;
        // Dịch vụ đã post (is_posted=1) của khách khác không gắn với bill chuyển -> PHẢI ở lại phòng nguồn!
        $unpostedFutureSvc = BookingRoomService::create([
            'booking_room_id' => $sourceRoom->id,
            'guest_id' => null,
            'service_code' => 'EB',
            'service_name' => 'Extra Bed',
            'service_date' => '2026-08-17',
            'quantity' => 1,
            'rate' => 200000,
            'total_amount' => 200000,
            'folio' => 1,
            'is_room' => 1,
            'is_posted' => 0,
        ]);
        $postedOtherSvc = BookingRoomService::create([
            'booking_room_id' => $sourceRoom->id,
            'guest_id' => $otherGuest->id,
            'service_code' => 'LD',
            'service_name' => 'Laundry Posted',
            'service_date' => '2026-08-16',
            'quantity' => 1,
            'rate' => 80000,
            'total_amount' => 80000,
            'folio' => 1,
            'is_room' => 1,
            'is_posted' => 1,
        ]);

        $this->postJson("/api/bookings/{$sourceBooking->id}/rooms/{$sourceRoom->id}/move", [
            'move_type' => 'merge',
            'target_room_number' => '102',
            'reason' => 'Gộp khác booking',
            'selected_guest_ids' => [$srcGuest->id],
            'confirm_exceed_capacity' => true,
        ])->assertOk();

        // Đồng bộ booking_id + booking_room_id trên Payment & SalesInvoice + payment_value trên cả 2 booking
        $this->assertSame((string) $targetBooking->id, (string) $deposit->fresh()->booking_id);
        $this->assertSame((string) $targetRoom->id, (string) $deposit->fresh()->booking_room_id);
        $this->assertSame((string) $targetBooking->id, (string) $invoice->fresh()->booking_id);
        $this->assertSame((string) $targetRoom->id, (string) $invoice->fresh()->booking_room_id);
        $this->assertEquals(0.0, (float) $sourceBooking->fresh()->payment_value);
        $this->assertEquals(500000.0, (float) $targetBooking->fresh()->payment_value);

        // Dịch vụ chưa post tương lai sang phòng đích; dịch vụ đã post của khách khác ở lại phòng nguồn
        $this->assertSame((string) $targetRoom->id, (string) $unpostedFutureSvc->fresh()->booking_room_id);
        $this->assertSame((string) $sourceRoom->id, (string) $postedOtherSvc->fresh()->booking_room_id);
    }

    // =========================================================================
    // SYS-MOVE-003: check_in_user preservation, stayOnly on merge, reject already-moved source
    // =========================================================================

    public function test_move003_preserves_check_in_user_blocks_virtual_merge_target_and_already_moved_source(): void
    {
        $booking = $this->makeBooking('MOVE-003 Safety');
        $source = $this->makeRoom($booking, '101', ['adults' => 1, 'check_in_user' => 'clerk_alpha']);
        $g1 = Guest::create(['full_name' => 'Khách Alpha']);
        $this->attachGuest($source, $g1, true);

        // Tạo phòng nội bộ (is_internal=true) và phòng 0-prefix đang ở status=1 -> merge phải từ chối qua stayOnly()
        Room::where('room_number', '104')->update(['is_internal' => true]);
        $this->makeRoom($booking, '104', ['adults' => 1, 'status' => BookingRoom::STATUS_CHECKED_IN]);
        $this->postJson("/api/bookings/{$booking->id}/rooms/{$source->id}/move", [
            'move_type' => 'merge',
            'target_room_number' => '104',
            'reason' => 'Không được gộp vào phòng nội bộ/ảo',
            'selected_guest_ids' => [$g1->id],
        ])->assertStatus(422);

        // Available move giữ nguyên check_in_user = 'clerk_alpha'
        $this->postJson("/api/bookings/{$booking->id}/rooms/{$source->id}/move", [
            'move_type' => 'available',
            'target_room_number' => '102',
            'reason' => 'Giữ check_in_user',
        ])->assertOk();

        $newRoom = BookingRoom::where('booking_id', $booking->id)->where('room_number', '102')->firstOrFail();
        $this->assertSame('clerk_alpha', $newRoom->check_in_user);

        // Phòng nguồn đã status=100 -> gọi move lần nữa phải bị chặn 422
        $this->postJson("/api/bookings/{$booking->id}/rooms/{$source->id}/move", [
            'move_type' => 'available',
            'target_room_number' => '103',
            'reason' => 'Chuyển lại phòng đã chuyển',
        ])->assertStatus(422);
    }

    // =========================================================================
    // SYS-MOVE-004: BookingRoom::moveToRoom
    // =========================================================================

    public function test_move004_model_move_to_room_excludes_cancelled_preserves_status2_transfers_billing_and_marks_dirty(): void
    {
        $booking = $this->makeBooking('MOVE-004 Model');
        $source = $this->makeRoom($booking, '101', ['adults' => 1, 'check_in_user' => 'clerk_model']);
        $stay = Guest::create(['full_name' => 'Khách Ở Model']);
        $earlyOut = Guest::create(['full_name' => 'Khách Out Model']);
        $cancelled = Guest::create(['full_name' => 'Khách Hủy Model']);

        $this->attachGuest($source, $stay, true, BookingRoomGuest::STATUS_CHECKED_IN);
        $this->attachGuest($source, $earlyOut, false, BookingRoomGuest::STATUS_CHECKED_OUT, [
            'actual_checkout_date' => '2026-08-15',
            'actual_checkout_time' => '08:30:00',
            'checkout_by' => 'early_clerk',
        ]);
        $this->attachGuest($source, $cancelled, false, BookingRoomGuest::STATUS_CANCELLED);

        $activeChild = BookingChild::create([
            'booking_id' => $booking->id, 'booking_room_id' => $source->id,
            'full_name' => 'Bé Đang Ở', 'child_status' => BookingRoomGuest::STATUS_CHECKED_IN,
        ]);
        $outChild = BookingChild::create([
            'booking_id' => $booking->id, 'booking_room_id' => $source->id,
            'full_name' => 'Bé Đã Out', 'child_status' => BookingRoomGuest::STATUS_CHECKED_OUT,
        ]);

        $roomBill = $this->makeBill($booking, $source, $stay);
        $masterBill = $this->makeBill($booking, $source, $stay, [
            'ServiceId' => 'RM', 'RegisterID2' => $booking->id, 'RentalRoomId2' => null, 'CustomerId2' => null,
        ]);
        $roomPayment = Payment::create([
            'booking_id' => $booking->id, 'booking_room_id' => $source->id, 'guest_id' => $stay->id,
            'date' => '2026-08-15', 'amount' => 120000, 'folio_id' => 1, 'status' => Payment::STATUS_PAID, 'edit_flag' => 0,
        ]);
        $masterPayment = Payment::create([
            'booking_id' => $booking->id, 'booking_room_id' => null, 'guest_id' => null,
            'date' => '2026-08-15', 'amount' => 500000, 'folio_id' => 3, 'status' => Payment::STATUS_PAID, 'edit_flag' => 0,
        ]);
        $invoice = SalesInvoice::create([
            'booking_id' => $booking->id, 'booking_room_id' => $source->id, 'guest_room_id' => $source->id . $stay->id,
            'guest_id' => $stay->id, 'room' => 'R:101', 'invoice_date' => '2026-08-15 11:00:00',
            'amount' => 120000, 'status' => 1, 'payment_code' => (string) $roomPayment->id,
        ]);
        $srMaster = SpecialRequest::create([
            'code' => 'HIGH_FLOOR',
            'name' => 'Tầng cao',
            'is_active' => true,
        ]);
        $specialReq = BookingRoomSpecialRequest::create([
            'booking_room_id' => $source->id,
            'special_request_id' => $srMaster->id,
            'note' => 'Tầng cao',
        ]);

        $newRoom = $source->moveToRoom('102', '2026-08-16', $this->user->username, 'Đổi phòng qua form sửa');

        // Khách: stay=1, earlyOut=2 (giữ ngày out gốc), cancelled không bị copy & giữ status=3 ở source
        $this->assertSame(1, (int) $newRoom->adults);
        $this->assertSame('clerk_model', $newRoom->check_in_user);
        $this->assertDatabaseHas('booking_room_guests', ['booking_room_id' => $newRoom->id, 'guest_id' => $stay->id, 'status' => BookingRoomGuest::STATUS_CHECKED_IN, 'is_primary' => 1]);
        $this->assertDatabaseHas('booking_room_guests', ['booking_room_id' => $newRoom->id, 'guest_id' => $earlyOut->id, 'status' => BookingRoomGuest::STATUS_CHECKED_OUT, 'is_primary' => 0]);
        $this->assertDatabaseMissing('booking_room_guests', ['booking_room_id' => $newRoom->id, 'guest_id' => $cancelled->id]);
        $this->assertDatabaseHas('booking_room_guests', ['booking_room_id' => $source->id, 'guest_id' => $cancelled->id, 'status' => BookingRoomGuest::STATUS_CANCELLED]);

        $srcEarly = BookingRoomGuest::where('booking_room_id', $source->id)->where('guest_id', $earlyOut->id)->firstOrFail();
        $this->assertSame(BookingRoomGuest::STATUS_MOVED, (int) $srcEarly->status);
        $this->assertSame('2026-08-15', $srcEarly->actual_checkout_date?->toDateString());
        $this->assertSame('08:30:00', $srcEarly->actual_checkout_time);
        $this->assertSame('early_clerk', $srcEarly->checkout_by);

        // Trẻ em: chỉ bé đang ở chuyển sang phòng mới; bé đã out không bị phục sinh
        $this->assertSame((string) $newRoom->id, (string) $activeChild->fresh()->booking_room_id);
        $this->assertSame((string) $source->id, (string) $outChild->fresh()->booking_room_id);
        $this->assertSame(BookingRoomGuest::STATUS_CHECKED_OUT, (int) $outChild->fresh()->child_status);

        // Bill/Payment/Invoice/SpecialRequest tại phòng chuyển sang phòng mới; Master giữ nguyên
        $this->assertSame((string) $newRoom->id, (string) $roomBill->fresh()->RentalRoomId2);
        $this->assertNull($masterBill->fresh()->RentalRoomId2);
        $this->assertSame((string) $newRoom->id, (string) $roomPayment->fresh()->booking_room_id);
        $this->assertNull($masterPayment->fresh()->booking_room_id);
        $this->assertSame((string) $newRoom->id, (string) $invoice->fresh()->booking_room_id);
        $this->assertSame('R:102', $invoice->fresh()->room);
        $this->assertSame((string) $newRoom->id, (string) $specialReq->fresh()->booking_room_id);

        // Phòng vật lý cũ chuyển sang vacant_dirty & guest_status đồng bộ đúng
        $this->assertSame('vacant_dirty', Room::where('room_number', '101')->value('room_status_code'));
        $this->assertSame(1, (int) $stay->fresh()->guest_status);
        $this->assertSame(2, (int) $earlyOut->fresh()->guest_status);
    }

    // =========================================================================
    // Bonus #3: BookingController::update & BookingRoomController::update
    // =========================================================================

    public function test_bonus3_booking_and_room_update_do_not_resurrect_or_delete_checked_out_or_moved_guests(): void
    {
        $regStatus = RegistrationStatus::firstOrCreate(
            ['id' => 1],
            ['name' => 'Guaranteed', 'booking_status_id' => 1, 'is_availability' => 1]
        );
        $company = Company::create(['name' => 'Test Co P2', 'code' => 'P2CO', 'is_active' => true]);
        $market = Market::create(['name' => 'FIT P2', 'code' => 'FITP2', 'is_active' => true]);
        $source = CustomerSource::create(['name' => 'Direct P2', 'code' => 'DIRP2', 'is_active' => true]);

        $booking = $this->makeBooking('Bonus 3 Sync', [
            'status' => Booking::STATUS_RESERVATION,
            'registration_status_id' => $regStatus->id,
            'company_id' => $company->id,
            'market_id' => $market->id,
            'customer_source_id' => $source->id,
        ]);
        $bookedRoom = $this->makeRoom($booking, '101', ['adults' => 1, 'status' => BookingRoom::STATUS_BOOKED]);

        $cancelledHist = Guest::create(['full_name' => 'Khách Hủy Cũ']);
        $movedHist = Guest::create(['full_name' => 'Khách Chuyển Cũ']);
        $activeBookedPrimary = Guest::create(['full_name' => 'Khách Đặt Chính']);

        // Đặt bản ghi đã rời phòng có id nhỏ hơn khách đang đặt để kiểm chứng không chọn nhầm hoặc xóa/phục sinh
        $this->attachGuest($bookedRoom, $cancelledHist, false, BookingRoomGuest::STATUS_CANCELLED);
        $this->attachGuest($bookedRoom, $movedHist, false, BookingRoomGuest::STATUS_MOVED, [
            'actual_checkout_date' => '2026-08-15',
        ]);
        $this->attachGuest($bookedRoom, $activeBookedPrimary, true, BookingRoomGuest::STATUS_ACTIVE);

        // 1. BookingController::update với adults=1 & guestName mới
        $this->putJson("/api/bookings/{$booking->id}", [
            'booking_name' => 'Bonus 3 Sync Updated',
            'arrival_date' => '2026-08-14',
            'departure_date' => '2026-08-19',
            'registration_status_id' => $regStatus->id,
            'company_id' => $company->id,
            'market_id' => $market->id,
            'customer_source_id' => $source->id,
            'room_allocations' => [[
                'roomClassId' => $this->roomClass->id,
                'quantity' => 1,
                'price' => 1000000,
                'rooms' => [[
                    'bookingRoomId' => $bookedRoom->id,
                    'roomNumber' => '101',
                    'arrivalDate' => '2026-08-14',
                    'departureDate' => '2026-08-19',
                    'adults' => 1,
                    'guestName' => 'Khách Chính Đã Đổi Tên',
                ]],
            ]],
        ])->assertOk();

        // Khách chính đổi tên; khách hủy & khách chuyển GIỮ NGUYÊN status=3 và status=100 (không bị phục sinh hay xóa!)
        $this->assertSame('Khách Chính Đã Đổi Tên', $activeBookedPrimary->fresh()->full_name);
        $this->assertDatabaseHas('booking_room_guests', [
            'booking_room_id' => $bookedRoom->id,
            'guest_id' => $cancelledHist->id,
            'status' => BookingRoomGuest::STATUS_CANCELLED,
        ]);
        $this->assertDatabaseHas('booking_room_guests', [
            'booking_room_id' => $bookedRoom->id,
            'guest_id' => $movedHist->id,
            'status' => BookingRoomGuest::STATUS_MOVED,
        ]);

        // 2. BookingRoomController::update trên phòng đang ở (STATUS_CHECKED_IN) có khách out sớm mang is_primary=1 lỗi cũ
        $inhouseBooking = $this->makeBooking('Bonus 3 Inhouse');
        $inhouseRoom = $this->makeRoom($inhouseBooking, '102', ['adults' => 1, 'status' => BookingRoom::STATUS_CHECKED_IN]);
        $earlyOut = Guest::create(['full_name' => 'Khách Out Sớm']);
        $activeInhousePrimary = Guest::create(['full_name' => 'Khách Đang Ở Chính']);
        $this->attachGuest($inhouseRoom, $earlyOut, true, BookingRoomGuest::STATUS_CHECKED_OUT, [
            'actual_checkout_date' => '2026-08-15',
        ]);
        $this->attachGuest($inhouseRoom, $activeInhousePrimary, true, BookingRoomGuest::STATUS_CHECKED_IN);

        $this->putJson("/api/bookings/{$inhouseBooking->id}/rooms/{$inhouseRoom->id}", [
            'guest_name' => 'Tên Mới Từ Room Update',
        ])->assertOk();

        $this->assertSame('Tên Mới Từ Room Update', $activeInhousePrimary->fresh()->full_name);
        $this->assertSame('Khách Out Sớm', $earlyOut->fresh()->full_name);
        $this->assertDatabaseHas('booking_room_guests', [
            'booking_room_id' => $inhouseRoom->id,
            'guest_id' => $earlyOut->id,
            'status' => BookingRoomGuest::STATUS_CHECKED_OUT,
        ]);
    }

    // =========================================================================
    // Adversarial Review Regressions (#2, #3, #4, #5, #6, #7, #8, #10, #11, #13, #14)
    // =========================================================================

    public function test_review_add_guest_rejects_checked_out_or_existing_active_guest_without_wiping_primary(): void
    {
        $booking = $this->makeBooking('Review #2 AddGuest');
        $room = $this->makeRoom($booking, '101', ['adults' => 1]);
        $stay = Guest::create(['full_name' => 'Khách Chính Đang Ở', 'id_number' => '07900111222']);
        $checkedOut = Guest::create(['full_name' => 'Khách Đã Out', 'id_number' => '07900333444']);
        $this->attachGuest($room, $stay, true, BookingRoomGuest::STATUS_CHECKED_IN);
        $this->attachGuest($room, $checkedOut, false, BookingRoomGuest::STATUS_CHECKED_OUT);

        // Thử thêm lại khách đã checkout với is_primary=true -> bị chặn 422, KHÔNG xóa is_primary của $stay và KHÔNG sửa tên $checkedOut!
        $this->postJson("/api/booking-rooms/{$room->id}/guests", [
            'full_name' => 'Bị Ghi Đè Tên',
            'id_number' => '07900333444',
            'is_primary' => true,
        ])->assertStatus(422);

        $this->assertSame('Khách Đã Out', $checkedOut->fresh()->full_name);
        $this->assertDatabaseHas('booking_room_guests', [
            'booking_room_id' => $room->id,
            'guest_id' => $stay->id,
            'is_primary' => 1,
        ]);

        // Thử thêm lại khách đang ở trong phòng qua inherit_guest_id -> chặn 422, giữ nguyên primary
        $this->postJson("/api/booking-rooms/{$room->id}/guests", [
            'full_name' => $stay->full_name,
            'inherit_guest_id' => $stay->id,
            'is_primary' => true,
        ])->assertStatus(422);
        $this->assertSame(1, BookingRoomGuest::where('booking_room_id', $room->id)->where('is_primary', true)->count());
    }

    public function test_review_checkout_blocks_booked_room_and_closes_booking_when_only_other_room_was_moved(): void
    {
        // #3: Không cho checkoutGuest / checkoutRoom trên phòng STATUS_BOOKED (0)
        $bookedBk = $this->makeBooking('Review #3 Booked', ['status' => Booking::STATUS_RESERVATION, 'departure_date' => '2026-08-16']);
        $bookedRoom = $this->makeRoom($bookedBk, '101', ['status' => BookingRoom::STATUS_BOOKED, 'adults' => 2, 'departure_date' => '2026-08-16']);
        $bg1 = Guest::create(['full_name' => 'Booked 1']);
        $bg2 = Guest::create(['full_name' => 'Booked 2']);
        $this->attachGuest($bookedRoom, $bg1, true, BookingRoomGuest::STATUS_ACTIVE);
        $this->attachGuest($bookedRoom, $bg2, false, BookingRoomGuest::STATUS_ACTIVE);

        $this->postJson("/api/booking-rooms/{$bookedRoom->id}/guests/{$bg2->id}/checkout")->assertStatus(422);
        $this->postJson("/api/booking-rooms/{$bookedRoom->id}/checkout", ['guest_ids' => [$bg2->id]])->assertStatus(422);
        $this->assertSame(BookingRoom::STATUS_BOOKED, (int) $bookedRoom->fresh()->status);

        // #4: Booking có phòng cũ status=100 (đã chuyển) + phòng mới 102 -> checkout phòng 102 phải đóng luôn Booking về STATUS_CHECKOUT!
        $movedBk = $this->makeBooking('Review #4 Moved Room', ['departure_date' => '2026-08-16']);
        $oldMoved = $this->makeRoom($movedBk, '102', ['status' => BookingRoom::STATUS_MOVED, 'departure_date' => '2026-08-16']);
        $currentRoom = $this->makeRoom($movedBk, '103', ['status' => BookingRoom::STATUS_CHECKED_IN, 'adults' => 1, 'departure_date' => '2026-08-16']);
        $oldMoved->update(['move_room' => $currentRoom->id]);
        $g = Guest::create(['full_name' => 'Khách Phòng 103']);
        $this->attachGuest($currentRoom, $g, true, BookingRoomGuest::STATUS_CHECKED_IN);

        $this->postJson("/api/booking-rooms/{$currentRoom->id}/guests/{$g->id}/checkout")->assertOk();
        $this->assertSame(BookingRoom::STATUS_CHECKED_OUT, (int) $currentRoom->fresh()->status);
        $this->assertSame(Booking::STATUS_CHECKOUT, (int) $movedBk->fresh()->status);
    }

    public function test_review_remove_guest_rejects_missing_and_historical_pivots(): void
    {
        $booking = $this->makeBooking('Review #8 Remove');
        $room = $this->makeRoom($booking, '101', ['adults' => 2, 'arrival_date' => '2026-08-16', 'actual_arrival_date' => '2026-08-16']);
        $g1 = Guest::create(['full_name' => 'Ở 1']);
        $g2 = Guest::create(['full_name' => 'Ở 2']);
        $moved = Guest::create(['full_name' => 'Đã Chuyển']);
        $orphan = Guest::create(['full_name' => 'Khách Không Thuộc Phòng']);

        $this->attachGuest($room, $g1, true, BookingRoomGuest::STATUS_CHECKED_IN, ['actual_arrival_date' => '2026-08-16']);
        $this->attachGuest($room, $g2, false, BookingRoomGuest::STATUS_CHECKED_IN, ['actual_arrival_date' => '2026-08-16']);
        $this->attachGuest($room, $moved, false, BookingRoomGuest::STATUS_MOVED, ['actual_arrival_date' => '2026-08-16']);

        // Không được xóa bản ghi lịch sử status=100 dù phòng còn >= 2 khách đang ở
        $this->deleteJson("/api/booking-rooms/{$room->id}/guests/{$moved->id}")->assertStatus(422);
        $this->assertDatabaseHas('booking_room_guests', ['booking_room_id' => $room->id, 'guest_id' => $moved->id, 'status' => BookingRoomGuest::STATUS_MOVED]);

        // Guest không thuộc phòng -> 404 và KHÔNG xóa nhầm hồ sơ guests!
        $this->deleteJson("/api/booking-rooms/{$room->id}/guests/{$orphan->id}")->assertStatus(404);
        $this->assertDatabaseHas('guests', ['id' => $orphan->id]);
    }

    public function test_review_merge_blocks_booked_source_keeps_rm_and_posted_services_and_excludes_cancelled_invoices(): void
    {
        $bkA = $this->makeBooking('Review #5/#6/#7 A');
        $bkB = $this->makeBooking('Review #5/#6/#7 B');

        // #5: Không cho gộp từ phòng STATUS_BOOKED
        $bookedSrc = $this->makeRoom($bkA, '101', ['status' => BookingRoom::STATUS_BOOKED, 'adults' => 1]);
        $target = $this->makeRoom($bkB, '102', ['status' => BookingRoom::STATUS_CHECKED_IN, 'adults' => 1]);
        $gBooked = Guest::create(['full_name' => 'Khách Booked']);
        $gTarget = Guest::create(['full_name' => 'Khách Đích']);
        $this->attachGuest($bookedSrc, $gBooked, true, BookingRoomGuest::STATUS_ACTIVE);
        $this->attachGuest($target, $gTarget, true, BookingRoomGuest::STATUS_CHECKED_IN);

        $this->postJson("/api/bookings/{$bkA->id}/rooms/{$bookedSrc->id}/move", [
            'move_type' => 'merge',
            'target_room_number' => '102',
            'reason' => 'Không được gộp từ phòng chưa check-in',
            'selected_guest_ids' => [$gBooked->id],
        ])->assertStatus(422);

        // #6 & #7: Gộp hợp lệ từ phòng 103 -> 102
        $src = $this->makeRoom($bkA, '103', ['status' => BookingRoom::STATUS_CHECKED_IN, 'adults' => 2]);
        $gPrimary = Guest::create(['full_name' => 'Khách Chính 103']);
        $gStaySub = Guest::create(['full_name' => 'Khách Phụ Ở Lại 103']);
        $this->attachGuest($src, $gPrimary, true, BookingRoomGuest::STATUS_CHECKED_IN);
        $this->attachGuest($src, $gStaySub, false, BookingRoomGuest::STATUS_CHECKED_IN);

        // Dịch vụ RM tương lai + dịch vụ đã post của chính $gPrimary (không gắn bill chuyển) -> PHẢI ở lại 103!
        $futureRmSvc = BookingRoomService::create([
            'booking_room_id' => $src->id, 'guest_id' => $gPrimary->id,
            'service_code' => 'RM', 'service_name' => 'Room Charge', 'service_date' => '2026-08-17',
            'quantity' => 1, 'rate' => 1000000, 'total_amount' => 1000000, 'folio' => 1, 'is_room' => 1, 'is_posted' => 0,
        ]);
        $postedMasterSvc = BookingRoomService::create([
            'booking_room_id' => $src->id, 'guest_id' => $gPrimary->id,
            'service_code' => 'EB', 'service_name' => 'Posted EB', 'service_date' => '2026-08-15',
            'quantity' => 1, 'rate' => 200000, 'total_amount' => 200000, 'folio' => 1, 'is_room' => 1, 'is_posted' => 1,
        ]);

        // Hóa đơn thanh toán ĐÃ HỦY (status=3) -> KHÔNG chuyển sang 102!
        $cancelledInvoice = SalesInvoice::create([
            'booking_id' => $bkA->id, 'booking_room_id' => $src->id, 'guest_room_id' => $src->id . $gPrimary->id,
            'guest_id' => $gPrimary->id, 'room' => 'R:103', 'invoice_date' => '2026-08-15 09:00:00',
            'amount' => 100000, 'status' => 3, 'payment_code' => '999',
        ]);
        // #11: Khoản thanh toán & hóa đơn active của khách phụ khi chuyển khách chính -> chuyển sang 102 & remap guest_id sang $gPrimary!
        $subPayment = Payment::create([
            'booking_id' => $bkA->id, 'booking_room_id' => $src->id, 'guest_id' => $gStaySub->id,
            'date' => '2026-08-15', 'amount' => 75000, 'folio_id' => 1, 'status' => Payment::STATUS_PAID, 'edit_flag' => 0,
        ]);
        $subInvoice = SalesInvoice::create([
            'booking_id' => $bkA->id, 'booking_room_id' => $src->id, 'guest_room_id' => $src->id . $gStaySub->id,
            'guest_id' => $gStaySub->id, 'room' => 'R:103', 'invoice_date' => '2026-08-15 11:00:00',
            'amount' => 75000, 'status' => 1, 'payment_code' => (string) $subPayment->id,
        ]);

        $this->postJson("/api/bookings/{$bkA->id}/rooms/{$src->id}/move", [
            'move_type' => 'merge',
            'target_room_number' => '102',
            'reason' => 'Kiểm thử #6, #7, #11',
            'selected_guest_ids' => [$gPrimary->id],
            'confirm_exceed_capacity' => true,
        ])->assertOk();

        $this->assertSame((string) $src->id, (string) $futureRmSvc->fresh()->booking_room_id);
        $this->assertSame((string) $src->id, (string) $postedMasterSvc->fresh()->booking_room_id);
        $this->assertSame((string) $src->id, (string) $cancelledInvoice->fresh()->booking_room_id);
        $this->assertSame((string) $bkA->id, (string) $cancelledInvoice->fresh()->booking_id);
        $this->assertSame((string) $target->id, (string) $subPayment->fresh()->booking_room_id);
        $this->assertSame((string) $gPrimary->id, (string) $subPayment->fresh()->guest_id);
        $this->assertSame((string) $gPrimary->id, (string) $subInvoice->fresh()->guest_id);
        $this->assertSame($target->id . $gPrimary->id, $subInvoice->fresh()->guest_room_id);
    }

    public function test_review_merge_clears_stale_checkout_by_and_does_not_clobber_already_staying_target_guest(): void
    {
        $booking = $this->makeBooking('Review #10 Merge Target');
        $src = $this->makeRoom($booking, '101', ['adults' => 2]);
        $target = $this->makeRoom($booking, '102', ['adults' => 2]);

        $gReturning = Guest::create(['full_name' => 'Khách Quay Lại 102']);
        $gAlreadyIn = Guest::create(['full_name' => 'Khách Đang Ở 102']);
        $gTargetPrimary = Guest::create(['full_name' => 'Khách Chính 102']);

        // Ở 102: $gReturning từng out (status=2, checkout_by='old_clerk', is_primary=1 lỗi cũ), $gAlreadyIn đang ở từ 2026-08-14
        $this->attachGuest($target, $gTargetPrimary, true, BookingRoomGuest::STATUS_CHECKED_IN);
        $this->attachGuest($target, $gAlreadyIn, false, BookingRoomGuest::STATUS_CHECKED_IN, [
            'actual_arrival_date' => '2026-08-14',
            'actual_arrival_time' => '13:00:00',
            'checkin_by' => 'first_clerk',
        ]);
        $this->attachGuest($target, $gReturning, true, BookingRoomGuest::STATUS_CHECKED_OUT, [
            'actual_checkout_date' => '2026-08-15',
            'checkout_by' => 'old_clerk',
        ]);

        // Ở 101: cả 2 khách đều đang ở và gộp sang 102
        $this->attachGuest($src, $gReturning, true, BookingRoomGuest::STATUS_CHECKED_IN);
        $this->attachGuest($src, $gAlreadyIn, false, BookingRoomGuest::STATUS_CHECKED_IN);

        $this->postJson("/api/bookings/{$booking->id}/rooms/{$src->id}/move", [
            'move_type' => 'merge',
            'target_room_number' => '102',
            'reason' => 'Kiểm thử #10',
            'selected_guest_ids' => [$gReturning->id, $gAlreadyIn->id],
            'confirm_exceed_capacity' => true,
        ])->assertOk();

        // $gReturning ở 102: checkout_by phải được xóa null, is_primary=0 (không tạo 2 primary ở 102!)
        $retPivot = BookingRoomGuest::where('booking_room_id', $target->id)->where('guest_id', $gReturning->id)->firstOrFail();
        $this->assertSame(BookingRoomGuest::STATUS_CHECKED_IN, (int) $retPivot->status);
        $this->assertNull($retPivot->checkout_by);
        $this->assertFalse((bool) $retPivot->is_primary);

        // $gAlreadyIn ở 102: không bị ghi đè actual_arrival_date / checkin_by gốc!
        $alreadyPivot = BookingRoomGuest::where('booking_room_id', $target->id)->where('guest_id', $gAlreadyIn->id)->firstOrFail();
        $this->assertSame('2026-08-14', $alreadyPivot->actual_arrival_date?->toDateString());
        $this->assertSame('first_clerk', $alreadyPivot->checkin_by);
    }

    public function test_review_room_update_promotes_fallback_active_guest_and_clears_stale_inactive_primary(): void
    {
        $booking = $this->makeBooking('Review #14 Fallback Primary');
        $room = $this->makeRoom($booking, '101', ['adults' => 1]);
        $earlyOut = Guest::create(['full_name' => 'Khách Out Lỗi Primary']);
        $activeSub = Guest::create(['full_name' => 'Khách Đang Ở Chưa Primary']);

        $this->attachGuest($room, $earlyOut, true, BookingRoomGuest::STATUS_CHECKED_OUT);
        $this->attachGuest($room, $activeSub, false, BookingRoomGuest::STATUS_CHECKED_IN);

        $this->putJson("/api/bookings/{$booking->id}/rooms/{$room->id}", [
            'guest_name' => 'Đã Tự Sửa Primary',
        ])->assertOk();

        $this->assertSame('Đã Tự Sửa Primary', $activeSub->fresh()->full_name);
        $this->assertDatabaseHas('booking_room_guests', ['booking_room_id' => $room->id, 'guest_id' => $activeSub->id, 'is_primary' => 1]);
        $this->assertDatabaseHas('booking_room_guests', ['booking_room_id' => $room->id, 'guest_id' => $earlyOut->id, 'is_primary' => 0]);
        $this->assertSame(1, BookingRoomGuest::where('booking_room_id', $room->id)->where('is_primary', true)->count());
    }

    public function test_review_pass2_legacy_status0_guest_in_checked_in_room_can_checkout_cleanly(): void
    {
        $booking = $this->makeBooking('Review Pass 2 Legacy Status 0', ['departure_date' => '2026-08-16']);
        $room = $this->makeRoom($booking, '101', ['adults' => 2, 'departure_date' => '2026-08-16']);
        $g1 = Guest::create(['full_name' => 'Khách Status 1']);
        $gLegacy0 = Guest::create(['full_name' => 'Khách Legacy Status 0']);
        $this->attachGuest($room, $g1, true, BookingRoomGuest::STATUS_CHECKED_IN);
        $this->attachGuest($room, $gLegacy0, false, BookingRoomGuest::STATUS_ACTIVE);

        // Checkout toàn bộ cả 2 khách (gồm khách legacy status=0 trong phòng đang ở) -> phải đóng phòng, không kẹt phòng!
        $this->postJson("/api/booking-rooms/{$room->id}/checkout", [
            'guest_ids' => [$g1->id, $gLegacy0->id],
        ])->assertOk()->assertJsonPath('data.room_checked_out', true);

        $this->assertSame(BookingRoom::STATUS_CHECKED_OUT, (int) $room->fresh()->status);
        $this->assertSame(Booking::STATUS_CHECKOUT, (int) $booking->fresh()->status);
        $this->assertDatabaseHas('booking_room_guests', ['booking_room_id' => $room->id, 'guest_id' => $gLegacy0->id, 'status' => BookingRoomGuest::STATUS_CHECKED_OUT]);
    }
}
