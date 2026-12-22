<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingChild;
use App\Models\BookingRoom;
use App\Models\BookingRoomGuest;
use App\Models\Guest;
use App\Models\HotelConfig;
use App\Models\RoomClass;
use App\Models\RoomForm;
use App\Models\Room;
use App\Models\Payment;
use App\Models\PaymentDebtSettlement;
use App\Models\Permission;
use App\Models\Role;
use App\Models\ServiceBill;
use App\Models\ServiceBillDetail;
use App\Models\HotelSetting;
use App\Models\SystemDateRoll;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CheckoutBusinessRulesTest extends TestCase
{
    use RefreshDatabase;

    private Booking $booking;
    private BookingRoom $room;
    private Guest $guest;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::factory()->create(['username' => 'checkout_rules_user']);
        $role = Role::firstOrCreate(
            ['code' => 'checkout_rules_test'],
            ['name' => 'Checkout rules test', 'level' => 3, 'department_scope' => 'FO', 'is_active' => true]
        );
        foreach (['fo.checkout', 'fo.frontdesk.view', 'fo.service.add', 'fo.service.edit'] as $permissionCode) {
            $permission = Permission::firstOrCreate(
                ['code' => $permissionCode],
                ['name' => $permissionCode, 'module' => 'FO']
            );
            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }
        $user->roles()->attach($role->id);
        $this->actingAs($user);
        DB::table('booking_statuses')->insert([
            ['id' => 0, 'name' => 'Reservation'], ['id' => 1, 'name' => 'Checked In'], ['id' => 2, 'name' => 'Checked Out'],
        ]);
        SystemDateRoll::create(['system_date' => '2026-08-04', 'actual_date' => '2026-08-04', 'shift' => '1', 'username' => 'checkout_rules_user']);
        $form = RoomForm::create(['name' => 'Standard']);
        $class = RoomClass::create(['code' => 'STD', 'name' => 'Standard', 'is_active' => true]);
        Room::create(['room_number' => '101', 'room_form_id' => $form->id, 'room_class_id' => $class->id, 'floor' => 1, 'status' => 'occupied']);
        $this->booking = Booking::create(['booking_name' => 'Checkout rules', 'booking_date' => '2026-08-01', 'arrival_date' => '2026-08-01', 'departure_date' => '2026-08-06', 'status' => Booking::STATUS_CHECKIN, 'created_by' => 'checkout_rules_user']);
        $this->room = BookingRoom::create(['booking_id' => $this->booking->id, 'room_number' => '101', 'room_class_id' => $class->id, 'arrival_date' => '2026-08-01', 'departure_date' => '2026-08-06', 'status' => BookingRoom::STATUS_CHECKED_IN]);
        $this->guest = Guest::create(['full_name' => 'Guest checkout']);
        BookingRoomGuest::create(['booking_room_id' => $this->room->id, 'guest_id' => $this->guest->id, 'status' => BookingRoomGuest::STATUS_CHECKED_IN, 'is_primary' => true]);
        HotelConfig::create(['name' => 'AllowEarlyCheckout', 'value' => '1', 'description' => 'Allow early checkout']);
        HotelConfig::updateOrCreate(
            ['name' => 'RoleUserAdjustRoomRate'],
            ['value' => 'checkout_rules_test']
        );
        HotelSetting::create(['hotel_name' => 'Checkout test hotel', 'breakfast_adult_rate' => 50000]);
    }

    public function test_master_checkout_blocks_when_any_active_room_checks_out_early(): void
    {
        $this->postJson("/api/bookings/{$this->booking->id}/checkout")
            ->assertStatus(422)
            ->assertJsonPath('code', 'early_checkout_not_allowed')
            ->assertJsonPath('message', 'Không thể check out sớm cho một số phòng');

        $this->assertDatabaseHas('bookings', ['id' => $this->booking->id, 'status' => Booking::STATUS_CHECKIN]);
        $this->assertDatabaseHas('booking_rooms', ['id' => $this->room->id, 'status' => BookingRoom::STATUS_CHECKED_IN]);

        $this->room->update(['departure_date' => '2026-08-04']);
        $this->postJson("/api/bookings/{$this->booking->id}/checkout")->assertSuccessful();

        $this->assertDatabaseHas('bookings', ['id' => $this->booking->id, 'status' => Booking::STATUS_CHECKOUT]);
        $this->assertDatabaseHas('booking_rooms', ['id' => $this->room->id, 'status' => BookingRoom::STATUS_CHECKED_OUT]);
    }

    public function test_master_checkout_lists_rooms_with_unpaid_bills_without_changing_stay_data(): void
    {
        $this->room->update(['departure_date' => '2026-08-04']);
        Room::create([
            'room_number' => '107',
            'room_form_id' => RoomForm::firstOrFail()->id,
            'room_class_id' => RoomClass::firstOrFail()->id,
            'floor' => 1,
            'status' => 'occupied',
        ]);
        $secondRoom = BookingRoom::create([
            'booking_id' => $this->booking->id,
            'room_number' => '107',
            'room_class_id' => RoomClass::firstOrFail()->id,
            'arrival_date' => '2026-08-01',
            'departure_date' => '2026-08-04',
            'status' => BookingRoom::STATUS_CHECKED_IN,
        ]);
        $secondGuest = Guest::create(['full_name' => 'Guest room 107']);
        BookingRoomGuest::create([
            'booking_room_id' => $secondRoom->id,
            'guest_id' => $secondGuest->id,
            'status' => BookingRoomGuest::STATUS_CHECKED_IN,
            'is_primary' => true,
        ]);

        $firstBill = ServiceBill::create([
            'Date' => '2026-08-04', 'OpenTime' => '12:00', 'Guest' => $this->guest->full_name,
            'DepartmentId' => 'FO', 'ServiceId' => 'MB', 'Username' => 'checkout_rules_user',
            'Edit' => 0, 'Status' => 1, 'RegisterId1' => $this->booking->id,
            'RentalRoomId1' => $this->room->id, 'RegisterID2' => $this->booking->id,
            'RentalRoomId2' => $this->room->id, 'CustomerId2' => $this->guest->id,
        ]);
        $secondBill = ServiceBill::create([
            'Date' => '2026-08-04', 'OpenTime' => '12:00', 'Guest' => $secondGuest->full_name,
            'DepartmentId' => 'FO', 'ServiceId' => 'MB', 'Username' => 'checkout_rules_user',
            'Edit' => 0, 'Status' => 1, 'RegisterId1' => $this->booking->id,
            'RentalRoomId1' => $secondRoom->id, 'RegisterID2' => $this->booking->id,
            'RentalRoomId2' => $secondRoom->id, 'CustomerId2' => $secondGuest->id,
        ]);

        $response = $this->postJson("/api/bookings/{$this->booking->id}/checkout")
            ->assertStatus(422)
            ->assertJsonPath('code', 'unpaid_master')
            ->assertJsonPath('message', 'Bạn cần thanh toán hết công nợ của các phòng sau:');

        $this->assertSame([
            ['room_id' => (string) $this->room->id, 'room_number' => '101', 'guest_name' => $this->guest->full_name],
            ['room_id' => (string) $secondRoom->id, 'room_number' => '107', 'guest_name' => $secondGuest->full_name],
        ], $response->json('data.unpaid_rooms'));
        $this->assertDatabaseHas('bookings', ['id' => $this->booking->id, 'status' => Booking::STATUS_CHECKIN]);
        $this->assertDatabaseHas('booking_rooms', ['id' => $this->room->id, 'status' => BookingRoom::STATUS_CHECKED_IN]);
        $this->assertDatabaseHas('booking_rooms', ['id' => $secondRoom->id, 'status' => BookingRoom::STATUS_CHECKED_IN]);
        $this->assertDatabaseHas('booking_room_guests', ['booking_room_id' => $this->room->id, 'guest_id' => $this->guest->id, 'status' => BookingRoomGuest::STATUS_CHECKED_IN]);
        $this->assertDatabaseHas('booking_room_guests', ['booking_room_id' => $secondRoom->id, 'guest_id' => $secondGuest->id, 'status' => BookingRoomGuest::STATUS_CHECKED_IN]);
        $this->assertDatabaseHas('service_bills', ['Ma' => $firstBill->Ma, 'Status' => 1, 'PaymentId' => null]);
        $this->assertDatabaseHas('service_bills', ['Ma' => $secondBill->Ma, 'Status' => 1, 'PaymentId' => null]);

        $firstBill->update(['Status' => 2, 'PaymentId' => 'paid-1']);
        $secondBill->update(['Status' => 2, 'PaymentId' => 'paid-2']);
        $this->postJson("/api/bookings/{$this->booking->id}/checkout")->assertSuccessful();
        $this->assertDatabaseHas('bookings', ['id' => $this->booking->id, 'status' => Booking::STATUS_CHECKOUT]);
        $this->assertDatabaseHas('booking_rooms', ['id' => $secondRoom->id, 'status' => BookingRoom::STATUS_CHECKED_OUT]);
    }

    public function test_master_checkout_does_not_attribute_master_bill_to_its_source_room(): void
    {
        ServiceBill::create([
            'Date' => '2026-08-04', 'OpenTime' => '12:00', 'Guest' => $this->guest->full_name,
            'DepartmentId' => 'FO', 'ServiceId' => 'MB', 'Username' => 'checkout_rules_user',
            'Edit' => 0, 'Status' => 1, 'RegisterId1' => $this->booking->id,
            'RentalRoomId1' => $this->room->id, 'RegisterID2' => $this->booking->id,
            'RentalRoomId2' => null,
        ]);

        $this->postJson("/api/bookings/{$this->booking->id}/checkout")
            ->assertStatus(422)
            ->assertJsonPath('code', 'unpaid_master')
            ->assertJsonPath('message', 'Master còn hóa đơn chưa thanh toán.')
            ->assertJsonPath('data.unpaid_rooms', []);
        $this->assertDatabaseHas('booking_rooms', ['id' => $this->room->id, 'status' => BookingRoom::STATUS_CHECKED_IN]);
    }

    /** Tạo thêm phòng đã check out (vd 207) cùng khách, dùng cho các test "chỉ kiểm tra phòng đang out". */
    private function makeCheckedOutRoom(string $roomNumber = '207'): array
    {
        Room::create([
            'room_number' => $roomNumber,
            'room_form_id' => RoomForm::firstOrFail()->id,
            'room_class_id' => RoomClass::firstOrFail()->id,
            'floor' => 2,
            'status' => 'vacant_ready',
        ]);
        $outRoom = BookingRoom::create([
            'booking_id' => $this->booking->id,
            'room_number' => $roomNumber,
            'room_class_id' => RoomClass::firstOrFail()->id,
            'arrival_date' => '2026-08-01',
            'departure_date' => '2026-08-06',
            'status' => BookingRoom::STATUS_CHECKED_OUT,
        ]);
        $outGuest = Guest::create(['full_name' => 'Guest room ' . $roomNumber]);
        BookingRoomGuest::create([
            'booking_room_id' => $outRoom->id,
            'guest_id' => $outGuest->id,
            'status' => BookingRoomGuest::STATUS_CHECKED_OUT,
            'is_primary' => true,
        ]);

        return [$outRoom, $outGuest];
    }

    private function unpaidBillFor(BookingRoom $room, Guest $guest): ServiceBill
    {
        return ServiceBill::create([
            'Date' => '2026-08-04', 'OpenTime' => '12:00', 'Guest' => $guest->full_name,
            'DepartmentId' => 'FO', 'ServiceId' => 'EP', 'Username' => 'checkout_rules_user',
            'Edit' => 0, 'Status' => 1, 'RegisterId1' => $this->booking->id,
            'RentalRoomId1' => $room->id, 'RegisterID2' => $this->booking->id,
            'RentalRoomId2' => $room->id, 'CustomerId2' => $guest->id,
        ]);
    }

    /** Booking B và phòng của B, dùng cho các test bill chuyển sang booking khác. */
    private function makeOtherBookingRoom(): array
    {
        $other = Booking::create(['booking_name' => 'BK B', 'arrival_date' => '2026-08-03', 'departure_date' => '2026-08-04',
            'num_of_days' => 1, 'booking_date' => '2026-08-03', 'created_by' => 'checkout_rules_user']);
        $otherRoom = BookingRoom::create(['booking_id' => $other->id, 'room_class_id' => $this->room->room_class_id,
            'arrival_date' => '2026-08-03', 'departure_date' => '2026-08-04', 'status' => BookingRoom::STATUS_CHECKED_IN, 'rate' => 0]);
        BookingRoomGuest::create(['booking_room_id' => $otherRoom->id, 'guest_id' => Guest::create(['full_name' => 'Guest B'])->id,
            'status' => BookingRoomGuest::STATUS_CHECKED_IN, 'is_primary' => true]);
        return [$other, $otherRoom];
    }

    /** GAL22: bill phòng 207 -> Master BK 22 -> phòng 802 của BK 24 chưa thanh toán: không chặn BK 22, vẫn chặn BK 24. */
    public function test_master_checkout_ignores_unpaid_bill_transferred_to_a_room_of_another_booking(): void
    {
        $this->room->update(['departure_date' => '2026-08-04']);
        [$other, $otherRoom] = $this->makeOtherBookingRoom();
        $this->unpaidBillFor($this->room, $this->guest)->update(['RegisterID2' => $other->id, 'RentalRoomId2' => $otherRoom->id]);

        $this->postJson("/api/bookings/{$other->id}/checkout")->assertStatus(422)->assertJsonPath('code', 'unpaid_master');
        $this->postJson("/api/bookings/{$this->booking->id}/checkout")->assertSuccessful();
    }

    public function test_master_checkout_ignores_unpaid_bill_transferred_to_the_master_of_another_booking(): void
    {
        $this->room->update(['departure_date' => '2026-08-04']);
        [$other] = $this->makeOtherBookingRoom();
        $this->unpaidBillFor($this->room, $this->guest)->update(['RegisterID2' => $other->id, 'RentalRoomId2' => null, 'CustomerId2' => null]);

        $this->postJson("/api/bookings/{$other->id}/checkout")->assertStatus(422)->assertJsonPath('code', 'unpaid_master');
        $this->postJson("/api/bookings/{$this->booking->id}/checkout")->assertSuccessful();
    }

    /** Out phòng cuối: bill đã chuyển sang Master của booking khác không giữ booking gốc ở trạng thái đang ở. */
    public function test_last_room_checkout_closes_booking_when_unpaid_bill_was_transferred_to_another_master(): void
    {
        $this->room->update(['departure_date' => '2026-08-04']);
        [$other] = $this->makeOtherBookingRoom();
        $this->unpaidBillFor($this->room, $this->guest)->update(['RegisterID2' => $other->id, 'RentalRoomId2' => null, 'CustomerId2' => null]);

        $this->postJson("/api/booking-rooms/{$this->room->id}/checkout", ['guest_ids' => [$this->guest->id]])->assertSuccessful();

        $this->assertDatabaseHas('bookings', ['id' => $this->booking->id, 'status' => Booking::STATUS_CHECKOUT]);
    }

    /** Còn bill chưa thanh toán ở Master của chính booking thì out phòng cuối vẫn giữ trạng thái đang ở. */
    public function test_last_room_checkout_keeps_booking_open_when_own_master_bill_is_unpaid(): void
    {
        $this->room->update(['departure_date' => '2026-08-04']);
        $this->unpaidBillFor($this->room, $this->guest)->update(['RentalRoomId2' => null, 'CustomerId2' => null]);

        $this->postJson("/api/booking-rooms/{$this->room->id}/checkout", ['guest_ids' => [$this->guest->id]])->assertSuccessful();

        $this->assertDatabaseHas('bookings', ['id' => $this->booking->id, 'status' => Booking::STATUS_CHECKIN]);
    }

    /** Bill dữ liệu cũ chỉ có nơi gốc (chưa có RegisterID2 / RentalRoomId2) vẫn là nợ của booking gốc. */
    public function test_master_checkout_still_blocks_on_legacy_bill_that_only_has_its_origin(): void
    {
        $this->room->update(['departure_date' => '2026-08-04']);
        $bill = $this->unpaidBillFor($this->room, $this->guest);
        \Illuminate\Support\Facades\DB::table('service_bills')->where('Ma', $bill->Ma)
            ->update(['RegisterID2' => null, 'RentalRoomId2' => null, 'CustomerId2' => null]);

        $this->postJson("/api/bookings/{$this->booking->id}/checkout")->assertStatus(422)->assertJsonPath('code', 'unpaid_master');
    }

    public function test_master_checkout_ignores_unpaid_bill_of_a_room_that_was_already_checked_out(): void
    {
        $this->room->update(['departure_date' => '2026-08-04']);
        // Booking 10: phòng 207 out trước, sau đó xóa thanh toán -> hóa đơn của 207 chưa thanh toán.
        [$outRoom, $outGuest] = $this->makeCheckedOutRoom();
        $outBill = $this->unpaidBillFor($outRoom, $outGuest);

        $this->postJson("/api/bookings/{$this->booking->id}/checkout")->assertSuccessful();

        $this->assertDatabaseHas('booking_rooms', ['id' => $this->room->id, 'status' => BookingRoom::STATUS_CHECKED_OUT]);
        $this->assertDatabaseHas('bookings', ['id' => $this->booking->id, 'status' => Booking::STATUS_CHECKOUT]);
        $this->assertDatabaseHas('service_bills', ['Ma' => $outBill->Ma, 'Status' => 1, 'PaymentId' => null]);
    }

    public function test_master_checkout_lists_only_rooms_being_checked_out_not_the_checked_out_room(): void
    {
        [$outRoom, $outGuest] = $this->makeCheckedOutRoom();
        $this->unpaidBillFor($outRoom, $outGuest);
        $this->unpaidBillFor($this->room, $this->guest);

        $response = $this->postJson("/api/bookings/{$this->booking->id}/checkout")
            ->assertStatus(422)
            ->assertJsonPath('code', 'unpaid_master');

        $this->assertSame(
            [['room_id' => (string) $this->room->id, 'room_number' => '101', 'guest_name' => $this->guest->full_name]],
            $response->json('data.unpaid_rooms')
        );
        $this->assertDatabaseHas('booking_rooms', ['id' => $this->room->id, 'status' => BookingRoom::STATUS_CHECKED_IN]);
    }

    public function test_master_checkout_ignores_debt_of_a_room_that_was_already_checked_out(): void
    {
        $this->room->update(['departure_date' => '2026-08-04']);
        [$outRoom, $outGuest] = $this->makeCheckedOutRoom();
        Payment::create([
            'booking_id' => $this->booking->id,
            'booking_room_id' => $outRoom->id,
            'guest_id' => $outGuest->id,
            'guest_display' => $outGuest->full_name,
            'date' => '2026-08-04',
            'amount' => 500000,
            'payment_method_id' => 'AC',
            'status' => Payment::STATUS_PENDING,
            'edit_flag' => 0,
            'created_by' => 'checkout_rules_user',
        ]);

        $this->postJson("/api/bookings/{$this->booking->id}/checkout")->assertSuccessful();
        $this->assertDatabaseHas('booking_rooms', ['id' => $this->room->id, 'status' => BookingRoom::STATUS_CHECKED_OUT]);
    }

    public function test_master_checkout_still_blocks_on_master_level_bill_when_another_room_is_checked_out(): void
    {
        [$outRoom, $outGuest] = $this->makeCheckedOutRoom();
        ServiceBill::create([
            'Date' => '2026-08-04', 'OpenTime' => '12:00', 'Guest' => $outGuest->full_name,
            'DepartmentId' => 'FO', 'ServiceId' => 'MB', 'Username' => 'checkout_rules_user',
            'Edit' => 0, 'Status' => 1, 'RegisterId1' => $this->booking->id,
            'RentalRoomId1' => $outRoom->id, 'RegisterID2' => $this->booking->id,
            'RentalRoomId2' => null,
        ]);

        $this->postJson("/api/bookings/{$this->booking->id}/checkout")
            ->assertStatus(422)
            ->assertJsonPath('code', 'unpaid_master')
            ->assertJsonPath('data.unpaid_rooms', []);
    }

    public function test_master_checkout_is_not_blocked_by_unsettled_company_debt(): void
    {
        $this->room->update(['departure_date' => '2026-08-04']);
        // Khách yêu cầu: công nợ AC (City ledger...) không liên quan nghiệp vụ checkout;
        // lễ tân giải trừ công nợ sau khi khách thanh toán.
        $debt = Payment::create([
            'booking_id' => $this->booking->id,
            'booking_room_id' => $this->room->id,
            'guest_id' => $this->guest->id,
            'guest_display' => $this->guest->full_name,
            'date' => '2026-08-04',
            'amount' => 1000000,
            'payment_method_id' => 'AC',
            'status' => Payment::STATUS_PENDING,
            'edit_flag' => 0,
            'created_by' => 'checkout_rules_user',
        ]);
        PaymentDebtSettlement::create([
            'payment_id' => $debt->id,
            'payment_date' => '2026-08-04',
            'payment_time' => '12:00',
            'payment_method_id' => 'CA',
            'amount' => 400000,
            'edit_flag' => 0,
            'created_by' => 'checkout_rules_user',
        ]);

        $this->postJson("/api/bookings/{$this->booking->id}/checkout")->assertSuccessful();

        $this->assertDatabaseHas('bookings', ['id' => $this->booking->id, 'status' => Booking::STATUS_CHECKOUT]);
        $this->assertDatabaseHas('booking_rooms', ['id' => $this->room->id, 'status' => BookingRoom::STATUS_CHECKED_OUT]);
        // Công nợ vẫn còn nguyên để lễ tân giải trừ sau.
        $this->assertDatabaseHas('payments', ['id' => $debt->id, 'payment_method_id' => 'AC', 'edit_flag' => 0, 'deleted_at' => null]);
        $this->assertSame(1, PaymentDebtSettlement::where('payment_id', $debt->id)->count());
    }

    public function test_master_checkout_with_company_debt_and_no_settlement_succeeds(): void
    {
        $this->room->update(['departure_date' => '2026-08-04']);
        // Booking 10: City ledger 7.700.000 chưa có dòng giải trừ nào, gắn master (booking_room_id = null).
        $debt = Payment::create([
            'booking_id' => $this->booking->id,
            'booking_room_id' => null,
            'guest_display' => $this->guest->full_name,
            'date' => '2026-08-03',
            'amount' => 7700000,
            'payment_method_id' => 'AC',
            'status' => Payment::STATUS_PENDING,
            'edit_flag' => 0,
            'created_by' => 'checkout_rules_user',
        ]);

        $this->postJson("/api/bookings/{$this->booking->id}/checkout")->assertSuccessful();

        $this->assertDatabaseHas('bookings', ['id' => $this->booking->id, 'status' => Booking::STATUS_CHECKOUT]);
        $this->assertDatabaseHas('payments', ['id' => $debt->id, 'edit_flag' => 0]);
        $this->assertSame(0, PaymentDebtSettlement::where('payment_id', $debt->id)->count());
    }

    public function test_early_room_checkout_requires_remaining_nights_to_be_charged(): void
    {
        $this->postJson("/api/booking-rooms/{$this->room->id}/checkout", ['guest_ids' => [$this->guest->id]])
            ->assertStatus(422)
            ->assertJsonPath('code', 'early_checkout')
            ->assertJsonPath('message', 'Phòng 101 check out sớm 2 ngày, bạn có muốn tính tiền cho những đêm còn lại?');

        foreach (['2026-08-04', '2026-08-05'] as $date) {
            ServiceBill::create([
                'Date' => $date, 'OpenTime' => '12:00', 'Guest' => $this->guest->full_name,
                'DepartmentId' => 'FO', 'ServiceId' => 'RM', 'Username' => 'checkout_rules_user',
                'Edit' => 0, 'Status' => 2, 'PaymentId' => 1,
                'RegisterId1' => $this->booking->id, 'RentalRoomId1' => $this->room->id,
            ]);
        }

        $this->postJson("/api/booking-rooms/{$this->room->id}/checkout", ['guest_ids' => [$this->guest->id]])->assertSuccessful();
        $this->assertDatabaseHas('booking_rooms', [
            'id' => $this->room->id,
            'status' => BookingRoom::STATUS_CHECKED_OUT,
            'departure_date' => '2026-08-04 00:00:00',
            'ActutalNumOfDays' => 3,
            'CheckoutDate' => '2026-08-04 00:00:00',
            'planned_departure_date' => '2026-08-06 00:00:00',
            'NumOfDays' => 5,
        ]);
    }

    public function test_early_room_checkout_can_proceed_without_charge_after_confirmation(): void
    {
        $this->postJson("/api/booking-rooms/{$this->room->id}/checkout", [
            'guest_ids' => [$this->guest->id],
            'skip_remaining_room_charge' => true,
        ])->assertSuccessful();

        $this->assertDatabaseHas('booking_rooms', ['id' => $this->room->id, 'status' => BookingRoom::STATUS_CHECKED_OUT]);
    }

    public function test_room_checkout_is_blocked_when_it_has_unpaid_bills(): void
    {
        $base = ['Date' => '2026-08-04', 'OpenTime' => '12:00', 'Guest' => $this->guest->full_name, 'DepartmentId' => 'FO', 'ServiceId' => 'MB', 'Username' => 'checkout_rules_user', 'Edit' => 0, 'RegisterId1' => $this->booking->id, 'RentalRoomId1' => $this->room->id, 'RegisterID2' => $this->booking->id, 'RentalRoomId2' => $this->room->id];
        $unpaid = ServiceBill::create([...$base, 'Status' => 1]);
        $paid = ServiceBill::create([...$base, 'Status' => 2, 'PaymentId' => 1]);

        $this->postJson("/api/booking-rooms/{$this->room->id}/checkout", ['guest_ids' => [$this->guest->id], 'skip_remaining_room_charge' => true])
            ->assertStatus(422)
            ->assertJsonPath('code', 'unpaid_bill');

        $this->assertDatabaseHas('booking_rooms', ['id' => $this->room->id, 'status' => BookingRoom::STATUS_CHECKED_IN]);
        $this->assertDatabaseHas('service_bills', ['Ma' => $unpaid->Ma, 'RentalRoomId2' => $this->room->id]);
        $this->assertDatabaseHas('service_bills', ['Ma' => $paid->Ma, 'RentalRoomId2' => $this->room->id, 'PaymentId' => 1]);
    }

    public function test_room_checkout_is_not_blocked_when_debt_has_remaining_balance(): void
    {
        $debt = Payment::create([
            'booking_id' => $this->booking->id,
            'booking_room_id' => $this->room->id,
            'date' => '2026-08-04',
            'guest_display' => $this->guest->full_name,
            'amount' => 1000000,
            'payment_method_id' => 'AC',
            'status' => Payment::STATUS_PENDING,
            'edit_flag' => 0,
            'created_by' => 'checkout_rules_user',
        ]);
        PaymentDebtSettlement::create([
            'payment_id' => $debt->id,
            'payment_date' => '2026-08-04',
            'payment_time' => '12:00',
            'payment_method_id' => 'CA',
            'amount' => 400000,
            'edit_flag' => 0,
            'created_by' => 'checkout_rules_user',
        ]);

        $this->postJson("/api/booking-rooms/{$this->room->id}/checkout", [
            'guest_ids' => [$this->guest->id],
            'skip_remaining_room_charge' => true,
        ])->assertSuccessful();

        $this->assertDatabaseHas('booking_rooms', ['id' => $this->room->id, 'status' => BookingRoom::STATUS_CHECKED_OUT]);
        $this->assertDatabaseHas('payments', ['id' => $debt->id, 'payment_method_id' => 'AC', 'edit_flag' => 0]);
    }

    public function test_room_checkout_allows_unpaid_room_charge_when_room_rate_is_sent_to_master(): void
    {
        $this->booking->update(['is_master_room_rate' => true]);
        ServiceBill::create([
            'Date' => '2026-08-04', 'OpenTime' => '12:00', 'Guest' => $this->guest->full_name,
            'DepartmentId' => 'FO', 'ServiceId' => 'RM', 'Username' => 'checkout_rules_user',
            'Edit' => 0, 'Status' => 1, 'RegisterId1' => $this->booking->id,
            'RentalRoomId1' => $this->room->id, 'RentalRoomId2' => $this->room->id,
        ]);

        $this->postJson("/api/booking-rooms/{$this->room->id}/checkout", [
            'guest_ids' => [$this->guest->id],
            'skip_remaining_room_charge' => true,
        ])->assertSuccessful();

        $this->assertDatabaseHas('booking_rooms', ['id' => $this->room->id, 'status' => BookingRoom::STATUS_CHECKED_OUT]);
        $this->assertDatabaseHas('bookings', ['id' => $this->booking->id, 'status' => Booking::STATUS_CHECKIN]);
    }

    public function test_room_checkout_reopens_booking_when_unpaid_master_room_charge_remains(): void
    {
        $this->booking->update(['status' => Booking::STATUS_CHECKOUT, 'is_master_room_rate' => true]);
        ServiceBill::create([
            'Date' => '2026-08-04', 'OpenTime' => '12:00', 'Guest' => $this->booking->booking_name,
            'DepartmentId' => 'FO', 'ServiceId' => 'RM', 'Username' => 'checkout_rules_user',
            'Edit' => 0, 'Status' => 1, 'RegisterId1' => $this->booking->id,
            'RentalRoomId1' => $this->room->id, 'RegisterID2' => $this->booking->id,
            'RentalRoomId2' => $this->room->id,
        ]);

        $this->postJson("/api/booking-rooms/{$this->room->id}/checkout", [
            'guest_ids' => [$this->guest->id],
            'skip_remaining_room_charge' => true,
        ])->assertSuccessful();

        $this->assertDatabaseHas('bookings', ['id' => $this->booking->id, 'status' => Booking::STATUS_CHECKIN]);
    }

    public function test_master_can_adjust_an_unpaid_room_charge_with_audit_bills(): void
    {
        $this->room->update(['adults' => 2, 'breakfast' => true]);
        $original = ServiceBill::create([
            'Date' => '2026-08-03', 'OpenTime' => '12:00', 'Guest' => $this->guest->full_name,
            'DepartmentId' => 'FO', 'ServiceId' => 'RM', 'Amount' => 650000, 'Username' => 'checkout_rules_user',
            'Edit' => 0, 'Status' => 1, 'RegisterId1' => $this->booking->id, 'RegisterID2' => $this->booking->id,
            'RentalRoomId1' => $this->room->id, 'RentalRoomId2' => $this->room->id,
        ]);

        $this->postJson("/api/bookings/{$this->booking->id}/adjust-room-rate", [
            'booking_room_id' => $this->room->id, 'service_date' => '2026-08-03', 'rate' => 700000,
            'reason' => 'Sửa giá hợp đồng', 'update_room_rate' => true,
        ])->assertSuccessful();

        $this->assertDatabaseHas('service_bills', ['Ma' => $original->Ma, 'Edit' => 1, 'Status' => 3, 'IsAdjustment' => 1]);
        $this->assertDatabaseHas('service_bills', ['AdjustmentBillId' => $original->Ma, 'Amount' => -650000, 'Edit' => 1, 'Status' => 3, 'IsAdjustment' => 1]);
        $this->assertDatabaseHas('service_bills', ['AdjustmentBillId' => $original->Ma, 'Amount' => 700000, 'Edit' => 0, 'Status' => 1, 'IsAdjustment' => 1]);
        $this->assertDatabaseHas('booking_rooms', ['id' => $this->room->id, 'rate' => 700000]);
        $adjustment = ServiceBill::where('AdjustmentBillId', $original->Ma)->where('Edit', 0)->firstOrFail();
        $this->assertSame(3, ServiceBillDetail::where('BillServiceId', $adjustment->Ma)->count());
        $this->assertDatabaseHas('service_bill_details', ['BillServiceId' => $adjustment->Ma, 'Ma' => 2, 'ServiceId' => 'BF', 'Amount' => 100000]);
        $this->assertDatabaseHas('service_bill_details', ['BillServiceId' => $adjustment->Ma, 'Ma' => 3, 'ServiceId' => 'RM', 'Amount' => -100000]);
    }

    /** Task 459: charge các đêm còn lại khi check out sớm (màn Hóa đơn không gửi mô tả) ghi mô tả chuẩn của tiền phòng. */
    public function test_task_459_early_checkout_room_charge_uses_the_standard_room_description(): void
    {
        $this->room->update(['rate' => 500000, 'base_price' => 500000]);

        $this->postJson('/api/booking-room-services/post-room-charge', [
            'booking_room_id' => $this->room->id, 'date_from' => '2026-08-05', 'date_to' => '2026-08-05',
            'mode' => 'auto', 'folio' => 1, 'charge_percent' => 100, 'currency' => 'VND',
        ])->assertSuccessful();

        $bill = ServiceBill::where('RentalRoomId1', $this->room->id)->where('ServiceId', 'RM')->whereDate('Date', '2026-08-05')->firstOrFail();
        $this->assertSame('Dịch vụ phòng nghỉ 101', $bill->DescriptionServive);
    }

    /** Task 459 (note 09/12): dòng âm điều chỉnh tiền phòng mang đúng mô tả bill gốc, không ghi "Dòng âm điều chỉnh tiền phòng: ...". */
    public function test_task_459_adjust_room_rate_negative_line_keeps_the_original_description(): void
    {
        $original = ServiceBill::create([
            'Date' => '2026-08-03', 'OpenTime' => '12:00', 'Guest' => $this->guest->full_name,
            'DepartmentId' => 'FO', 'ServiceId' => 'RM', 'DescriptionServive' => 'Dịch vụ phòng nghỉ 101', 'Amount' => 650000,
            'Username' => 'checkout_rules_user', 'Edit' => 0, 'Status' => 1, 'RegisterId1' => $this->booking->id, 'RegisterID2' => $this->booking->id,
            'RentalRoomId1' => $this->room->id, 'RentalRoomId2' => $this->room->id,
        ]);

        $this->postJson("/api/bookings/{$this->booking->id}/adjust-room-rate", [
            'booking_room_id' => $this->room->id, 'service_date' => '2026-08-03', 'rate' => 700000, 'reason' => 'abc',
        ])->assertSuccessful();

        $negative = ServiceBill::where('AdjustmentBillId', $original->Ma)->where('Amount', -650000)->firstOrFail();
        $this->assertSame('Dịch vụ phòng nghỉ 101 (Điều chỉnh: abc)', $original->fresh()->DescriptionServive);
        $this->assertSame($original->fresh()->DescriptionServive, $negative->DescriptionServive);
        $this->assertStringNotContainsString('Dòng âm điều chỉnh tiền phòng', $negative->DescriptionServive);
    }

    public function test_adjust_room_rate_for_many_rooms_in_one_request_skips_nights_outside_each_stay(): void
    {
        Room::create(['room_number' => '102', 'room_form_id' => RoomForm::firstOrFail()->id, 'room_class_id' => $this->room->room_class_id, 'floor' => 1, 'status' => 'occupied']);
        $secondRoom = BookingRoom::create(['booking_id' => $this->booking->id, 'room_number' => '102', 'room_class_id' => $this->room->room_class_id, 'arrival_date' => '2026-08-03', 'departure_date' => '2026-08-06', 'status' => BookingRoom::STATUS_CHECKED_IN]);
        $bill = fn (BookingRoom $room, string $date) => ServiceBill::create([
            'Date' => $date, 'OpenTime' => '12:00', 'Guest' => 'Guest', 'DepartmentId' => 'FO', 'ServiceId' => 'RM',
            'Amount' => 500000, 'Username' => 'checkout_rules_user', 'Edit' => 0, 'Status' => 1,
            'RegisterId1' => $this->booking->id, 'RegisterID2' => $this->booking->id,
            'RentalRoomId1' => $room->id, 'RentalRoomId2' => $room->id,
        ]);
        $a = $bill($this->room, '2026-08-02');
        $b = $bill($this->room, '2026-08-03');
        $c = $bill($secondRoom, '2026-08-03');

        $this->postJson("/api/bookings/{$this->booking->id}/adjust-room-rate", [
            'booking_room_ids' => [(string) $this->room->id, (string) $secondRoom->id],
            'service_dates' => ['2026-08-02', '2026-08-03'],
            'rate' => 800000, 'reason' => 'Đổi giá đoàn',
        ])->assertSuccessful()->assertJsonPath('data.count', 3);

        foreach ([$a, $b, $c] as $original) {
            $this->assertDatabaseHas('service_bills', ['AdjustmentBillId' => $original->Ma, 'Amount' => 800000, 'Edit' => 0]);
        }
        // Phòng 102 nhận phòng 03/08 nên không được tạo tiền phòng đêm 02/08.
        $this->assertSame(0, ServiceBill::where('RentalRoomId1', $secondRoom->id)->whereDate('Date', '2026-08-02')->count());
    }

    public function test_adjust_room_rate_for_many_rooms_changes_nothing_when_one_room_bill_is_paid(): void
    {
        Room::create(['room_number' => '102', 'room_form_id' => RoomForm::firstOrFail()->id, 'room_class_id' => $this->room->room_class_id, 'floor' => 1, 'status' => 'occupied']);
        $secondRoom = BookingRoom::create(['booking_id' => $this->booking->id, 'room_number' => '102', 'room_class_id' => $this->room->room_class_id, 'arrival_date' => '2026-08-01', 'departure_date' => '2026-08-06', 'status' => BookingRoom::STATUS_CHECKED_IN]);
        $unpaid = ServiceBill::create(['Date' => '2026-08-03', 'OpenTime' => '12:00', 'Guest' => 'G', 'DepartmentId' => 'FO', 'ServiceId' => 'RM', 'Amount' => 500000, 'Username' => 'u', 'Edit' => 0, 'Status' => 1, 'RegisterId1' => $this->booking->id, 'RegisterID2' => $this->booking->id, 'RentalRoomId1' => $this->room->id, 'RentalRoomId2' => $this->room->id]);
        ServiceBill::create(['Date' => '2026-08-03', 'OpenTime' => '12:00', 'Guest' => 'G', 'DepartmentId' => 'FO', 'ServiceId' => 'RM', 'Amount' => 500000, 'Username' => 'u', 'Edit' => 0, 'Status' => 2, 'PaymentId' => 9, 'RegisterId1' => $this->booking->id, 'RegisterID2' => $this->booking->id, 'RentalRoomId1' => $secondRoom->id, 'RentalRoomId2' => $secondRoom->id]);

        $this->postJson("/api/bookings/{$this->booking->id}/adjust-room-rate", [
            'booking_room_ids' => [$this->room->id, $secondRoom->id],
            'service_dates' => ['2026-08-03'],
            'rate' => 800000, 'reason' => 'Đổi giá đoàn',
        ])->assertStatus(422);

        $this->assertDatabaseHas('service_bills', ['Ma' => $unpaid->Ma, 'Edit' => 0, 'Amount' => 500000]);
        $this->assertSame(0, ServiceBill::where('AdjustmentBillId', $unpaid->Ma)->count());
    }

    public function test_early_checkout_returns_only_dates_without_room_charge(): void
    {
        ServiceBill::create([
            'Date' => '2026-08-04', 'OpenTime' => '12:00', 'Guest' => $this->guest->full_name,
            'DepartmentId' => 'FO', 'ServiceId' => 'RM', 'Username' => 'checkout_rules_user',
            'Edit' => 0, 'Status' => 2, 'PaymentId' => 1,
            'RegisterId1' => $this->booking->id, 'RentalRoomId1' => $this->room->id,
        ]);

        $this->postJson("/api/booking-rooms/{$this->room->id}/checkout", ['guest_ids' => [$this->guest->id]])
            ->assertStatus(422)
            ->assertJsonPath('data.remaining_dates', ['2026-08-05']);
    }

    public function test_child_can_checkout_separately_while_an_adult_remains(): void
    {
        $child = BookingChild::create([
            'booking_id' => $this->booking->id, 'booking_room_id' => $this->room->id,
            'full_name' => 'Child checkout', 'child_status' => BookingRoomGuest::STATUS_CHECKED_IN,
        ]);

        $this->postJson("/api/booking-rooms/{$this->room->id}/children/{$child->id}/checkout")->assertSuccessful();
        $this->assertDatabaseHas('booking_children', ['id' => $child->id, 'child_status' => BookingRoomGuest::STATUS_CHECKED_OUT]);
    }

    public function test_partial_checkout_updates_guest_counts_on_booking_room(): void
    {
        $this->room->update(['adults' => 2, 'children_qty' => 1, 'babies' => 1]);
        $secondGuest = Guest::create(['full_name' => 'Second guest']);
        BookingRoomGuest::create(['booking_room_id' => $this->room->id, 'guest_id' => $secondGuest->id, 'status' => BookingRoomGuest::STATUS_CHECKED_IN, 'is_primary' => false]);
        $child = BookingChild::create([
            'booking_id' => $this->booking->id, 'booking_room_id' => $this->room->id,
            'full_name' => 'Child', 'age_group' => 'child', 'child_status' => BookingRoomGuest::STATUS_CHECKED_IN,
        ]);
        $baby = BookingChild::create([
            'booking_id' => $this->booking->id, 'booking_room_id' => $this->room->id,
            'full_name' => 'Baby', 'age_group' => 'baby', 'child_status' => BookingRoomGuest::STATUS_CHECKED_IN,
        ]);

        // Checkout 1 trong 2 người lớn: phòng vẫn đang ở, adults 2 → 1.
        $this->postJson("/api/booking-rooms/{$this->room->id}/checkout", ['guest_ids' => [$secondGuest->id]])->assertSuccessful();
        $this->assertDatabaseHas('booking_rooms', ['id' => $this->room->id, 'status' => BookingRoom::STATUS_CHECKED_IN, 'adults' => 1]);

        // Checkout trẻ em và em bé: trừ đúng cột theo nhóm tuổi.
        $this->postJson("/api/booking-rooms/{$this->room->id}/children/{$child->id}/checkout")->assertSuccessful();
        $this->postJson("/api/booking-rooms/{$this->room->id}/children/{$baby->id}/checkout")->assertSuccessful();
        $this->assertDatabaseHas('booking_rooms', ['id' => $this->room->id, 'adults' => 1, 'children_qty' => 0, 'babies' => 0]);
    }

    /** Note 21/12 (BK 26, phòng 508): khách đã chuyển sang phòng khác (status 100) không còn được tính là khách đang ở. */
    private function addMovedGuest(): Guest
    {
        $moved = Guest::create(['full_name' => 'Guest moved']);
        BookingRoomGuest::create(['booking_room_id' => $this->room->id, 'guest_id' => $moved->id, 'status' => 100, 'is_primary' => false]);
        $this->room->update(['adults' => 2]);
        return $moved;
    }

    public function test_note_2112_room_is_checked_out_when_the_only_other_guest_was_moved_to_another_room(): void
    {
        $this->addMovedGuest();

        $this->postJson("/api/booking-rooms/{$this->room->id}/checkout", ['guest_ids' => [$this->guest->id], 'skip_remaining_room_charge' => true])
            ->assertSuccessful()
            ->assertJsonPath('data.room_checked_out', true);

        $this->assertDatabaseHas('booking_rooms', ['id' => $this->room->id, 'status' => BookingRoom::STATUS_CHECKED_OUT]);
    }

    public function test_note_2112_room_with_a_child_is_checked_out_when_the_other_adult_was_moved(): void
    {
        $this->addMovedGuest();
        $child = BookingChild::create([
            'booking_id' => $this->booking->id, 'booking_room_id' => $this->room->id,
            'full_name' => 'Child 508', 'child_status' => BookingRoomGuest::STATUS_CHECKED_IN,
        ]);

        $this->postJson("/api/booking-rooms/{$this->room->id}/checkout", ['guest_ids' => [$this->guest->id], 'skip_remaining_room_charge' => true])->assertSuccessful();

        $this->assertDatabaseHas('booking_rooms', ['id' => $this->room->id, 'status' => BookingRoom::STATUS_CHECKED_OUT]);
        $this->assertDatabaseHas('booking_children', ['id' => $child->id, 'child_status' => BookingRoomGuest::STATUS_CHECKED_OUT]);
    }

    /** Dữ liệu kẹt như phòng 508: một khách đã trả lẻ, khách còn lại đã chuyển phòng, phòng vẫn "đang ở". */
    private function makeStuckRoom(): BookingChild
    {
        $this->addMovedGuest();
        BookingRoomGuest::where('booking_room_id', $this->room->id)->where('guest_id', $this->guest->id)
            ->update(['status' => BookingRoomGuest::STATUS_CHECKED_OUT, 'actual_checkout_date' => '2026-08-03', 'actual_checkout_time' => '17:02:44', 'checkout_by' => 'old_user']);
        return BookingChild::create([
            'booking_id' => $this->booking->id, 'booking_room_id' => $this->room->id,
            'full_name' => 'Child stuck', 'child_status' => BookingRoomGuest::STATUS_CHECKED_IN,
        ]);
    }

    public function test_note_2112_master_checkout_also_closes_a_room_stuck_with_no_guest_staying(): void
    {
        $this->makeStuckRoom();

        $this->room->update(['departure_date' => '2026-08-04']);
        $this->booking->update(['departure_date' => '2026-08-04']);

        $this->postJson("/api/bookings/{$this->booking->id}/checkout")->assertSuccessful();

        $this->assertDatabaseHas('booking_rooms', ['id' => $this->room->id, 'status' => BookingRoom::STATUS_CHECKED_OUT]);
    }

    public function test_note_2112_stuck_command_dry_run_lists_but_does_not_change_data(): void
    {
        $this->makeStuckRoom();

        $this->artisan('booking-rooms:close-stuck-checkin')->expectsOutputToContain('đi sớm 3 đêm, chưa tính tiền các đêm còn lại')->expectsOutputToContain('Cần đóng (dry-run): 1 phòng')->assertSuccessful();

        $this->assertDatabaseHas('booking_rooms', ['id' => $this->room->id, 'status' => BookingRoom::STATUS_CHECKED_IN]);
    }

    public function test_note_2112_stuck_command_apply_closes_the_room_like_a_normal_checkout(): void
    {
        $child = $this->makeStuckRoom();

        $this->artisan('booking-rooms:close-stuck-checkin', ['--apply' => true])->expectsOutputToContain('Đã đóng: 1 phòng')->assertSuccessful();

        $room = $this->room->fresh();
        $this->assertSame(BookingRoom::STATUS_CHECKED_OUT, (int) $room->status);
        $this->assertSame('2026-08-03', substr((string) $room->CheckoutDate, 0, 10));
        $this->assertSame('17:02:44', substr((string) $room->CheckoutTime, 0, 8));
        $this->assertSame('old_user', $room->check_out_user);
        $this->assertDatabaseHas('booking_children', ['id' => $child->id, 'child_status' => BookingRoomGuest::STATUS_CHECKED_OUT]);
        $this->assertDatabaseHas('rooms', ['room_number' => '101', 'room_status_code' => 'vacant_dirty']);
        $this->artisan('booking-rooms:close-stuck-checkin')->expectsOutputToContain('Cần đóng (dry-run): 0 phòng')->assertSuccessful();
    }

    public function test_note_2112_stuck_command_ignores_rooms_that_still_have_a_guest_staying(): void
    {
        $this->addMovedGuest();
        $second = $this->addSecondGuest();
        BookingRoomGuest::where('booking_room_id', $this->room->id)->where('guest_id', $this->guest->id)
            ->update(['status' => BookingRoomGuest::STATUS_CHECKED_OUT]);

        $this->artisan('booking-rooms:close-stuck-checkin', ['--apply' => true])->expectsOutputToContain('Đã đóng: 0 phòng')->assertSuccessful();

        $this->assertDatabaseHas('booking_rooms', ['id' => $this->room->id, 'status' => BookingRoom::STATUS_CHECKED_IN]);
        $this->assertDatabaseHas('booking_room_guests', ['guest_id' => $second->id, 'status' => BookingRoomGuest::STATUS_CHECKED_IN]);
    }

    /** Dòng 546: phòng 2 khách, chưa đến ngày out. */
    private function addSecondGuest(): Guest
    {
        $second = Guest::create(['full_name' => 'Guest 2']);
        BookingRoomGuest::create(['booking_room_id' => $this->room->id, 'guest_id' => $second->id, 'status' => BookingRoomGuest::STATUS_CHECKED_IN, 'is_primary' => false]);
        $this->room->update(['adults' => 2]);
        return $second;
    }

    private function paidBillFor(Guest $guest): ServiceBill
    {
        $bill = $this->unpaidBillFor($this->room, $guest);
        $bill->update(['Amount' => 20000, 'Status' => 2, 'PaymentId' => 'P1']);
        return $bill;
    }

    public function test_row_546_partial_checkout_is_blocked_when_the_guest_has_unpaid_bills(): void
    {
        $second = $this->addSecondGuest();
        $bill = $this->unpaidBillFor($this->room, $second);

        $this->postJson("/api/booking-rooms/{$this->room->id}/checkout", ['guest_ids' => [$second->id]])
            ->assertStatus(422)
            ->assertJsonPath('code', 'unpaid_guest_bill');

        $this->assertDatabaseHas('booking_room_guests', ['booking_room_id' => $this->room->id, 'guest_id' => $second->id, 'status' => BookingRoomGuest::STATUS_CHECKED_IN]);
        $this->assertSame((string) $second->id, (string) $bill->fresh()->CustomerId2);
    }

    public function test_row_547_guest_without_bills_checks_out_even_if_roommate_has_unpaid_bills(): void
    {
        $second = $this->addSecondGuest();
        $this->unpaidBillFor($this->room, $this->guest);

        $this->postJson("/api/booking-rooms/{$this->room->id}/checkout", ['guest_ids' => [$second->id]])->assertSuccessful();
        $this->assertDatabaseHas('booking_room_guests', ['guest_id' => $second->id, 'status' => BookingRoomGuest::STATUS_CHECKED_OUT]);
    }

    public function test_row_546_default_param_keeps_paid_bills_and_payments_on_the_checked_out_guest(): void
    {
        $second = $this->addSecondGuest();
        $bill = $this->paidBillFor($second);
        $payment = Payment::create(['booking_id' => $this->booking->id, 'booking_room_id' => $this->room->id, 'guest_id' => $second->id,
            'date' => '2026-08-04', 'amount' => 20000, 'folio_id' => 1, 'status' => Payment::STATUS_PENDING, 'edit_flag' => 0]);

        $this->postJson("/api/booking-rooms/{$this->room->id}/checkout", ['guest_ids' => [$second->id]])->assertSuccessful();

        $this->assertSame((string) $second->id, (string) $bill->fresh()->CustomerId2);
        $this->assertSame((string) $second->id, (string) $payment->fresh()->guest_id);
    }

    public function test_row_546_param_1_moves_paid_bills_and_payments_to_the_remaining_guest(): void
    {
        HotelConfig::updateOrCreate(['name' => 'CheckOutGuest_TransferBillPaidToPrimaryGuest'], ['value' => '1']);
        $second = $this->addSecondGuest();
        $bill = $this->paidBillFor($second);
        $payment = Payment::create(['booking_id' => $this->booking->id, 'booking_room_id' => $this->room->id, 'guest_id' => $second->id,
            'date' => '2026-08-04', 'amount' => 20000, 'folio_id' => 1, 'status' => Payment::STATUS_PENDING, 'edit_flag' => 0]);

        $this->postJson("/api/booking-rooms/{$this->room->id}/checkout", ['guest_ids' => [$second->id]])->assertSuccessful();

        $this->assertSame((string) $this->guest->id, (string) $bill->fresh()->CustomerId2);
        $this->assertSame((string) $this->guest->id, (string) $payment->fresh()->guest_id);
    }

    /** NV18/705: Guest 2 out trước, sau đó mới có bill post vào Guest 2 (khách đã out). */
    private function billPostedAfterGuestCheckedOut(): array
    {
        $this->room->update(['departure_date' => '2026-08-04']);
        $second = $this->addSecondGuest();
        $this->postJson("/api/booking-rooms/{$this->room->id}/checkout", ['guest_ids' => [$second->id]])->assertSuccessful();
        $bill = $this->unpaidBillFor($this->room, $second);
        $bill->update(['Amount' => 120000]);
        return [$second, $bill];
    }

    public function test_room_checkout_ignores_unpaid_bill_of_a_guest_who_already_checked_out(): void
    {
        [$second, $bill] = $this->billPostedAfterGuestCheckedOut();

        $preview = $this->postJson("/api/bookings/{$this->booking->id}/checkout-preview", ['room_ids' => [$this->room->id]])->assertSuccessful();
        $this->assertTrue((bool) $preview->json('data.rooms.0.eligible'));
        // Không chặn nhưng vẫn cảnh báo để lễ tân không quên bill của khách đã out.
        $warning = $preview->json('data.rooms.0.checked_out_guest_unpaid_bills');
        $this->assertCount(1, $warning);
        $this->assertSame($bill->Ma, $warning[0]['id']);
        $this->assertSame('Guest 2', $warning[0]['guest_name']);
        $this->assertEquals(120000, $warning[0]['amount']);

        $this->postJson("/api/booking-rooms/{$this->room->id}/checkout", ['guest_ids' => [$this->guest->id]])->assertSuccessful();

        $this->assertDatabaseHas('booking_rooms', ['id' => $this->room->id, 'status' => BookingRoom::STATUS_CHECKED_OUT]);
        // Bill vẫn nằm ở khách đã out, không tự chuyển sang khách đang ở, vẫn chưa thanh toán.
        $fresh = $bill->fresh();
        $this->assertSame((string) $second->id, (string) $fresh->CustomerId2);
        $this->assertSame((string) $this->room->id, (string) $fresh->RentalRoomId2);
        $this->assertNull($fresh->PaymentId);
    }

    public function test_checkout_preview_has_no_warning_when_checked_out_guest_has_no_unpaid_bill(): void
    {
        $this->room->update(['departure_date' => '2026-08-04']);
        $second = $this->addSecondGuest();
        $this->postJson("/api/booking-rooms/{$this->room->id}/checkout", ['guest_ids' => [$second->id]])->assertSuccessful();
        $this->unpaidBillFor($this->room, $this->guest);

        $preview = $this->postJson("/api/bookings/{$this->booking->id}/checkout-preview", ['room_ids' => [$this->room->id]])->assertSuccessful();
        $this->assertSame([], $preview->json('data.rooms.0.checked_out_guest_unpaid_bills'));
    }

    public function test_room_checkout_still_blocks_on_unpaid_bill_of_the_current_guest(): void
    {
        $this->billPostedAfterGuestCheckedOut();
        $this->unpaidBillFor($this->room, $this->guest);

        $this->postJson("/api/booking-rooms/{$this->room->id}/checkout", ['guest_ids' => [$this->guest->id]])
            ->assertStatus(422)
            ->assertJsonPath('code', 'unpaid_bill');
    }

    public function test_master_checkout_ignores_unpaid_bill_of_a_guest_who_already_checked_out(): void
    {
        $this->billPostedAfterGuestCheckedOut();

        $this->postJson("/api/bookings/{$this->booking->id}/checkout")->assertSuccessful();

        $this->assertDatabaseHas('booking_rooms', ['id' => $this->room->id, 'status' => BookingRoom::STATUS_CHECKED_OUT]);
    }

    public function test_row_546_primary_guest_checking_out_keeps_bills_without_guest_on_that_guest(): void
    {
        $second = $this->addSecondGuest();
        // Bill phòng không ghi khách: thuộc khách chính.
        $bill = $this->paidBillFor($this->guest);
        $bill->update(['CustomerId2' => null, 'CustomerId1' => null]);

        $this->postJson("/api/booking-rooms/{$this->room->id}/checkout", ['guest_ids' => [$this->guest->id]])->assertSuccessful();

        $this->assertSame((string) $this->guest->id, (string) $bill->fresh()->CustomerId2);
    }
}
