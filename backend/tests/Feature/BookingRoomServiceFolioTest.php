<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingRoom;
use App\Models\BookingRoomGuest;
use App\Models\BookingRoomService;
use App\Models\Department;
use App\Models\Guest;
use App\Models\HousekeepingOutlet;
use App\Models\HousekeepingServiceBill;
use App\Models\HotelService;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Room;
use App\Models\RoomClass;
use App\Models\RoomForm;
use App\Models\ServiceBill;
use App\Models\ServiceBillDetail;
use App\Models\Shift;
use App\Models\SystemDateRoll;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookingRoomServiceFolioTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('db:seed', ['--class' => 'BookingStatusSeeder']);
        Shift::create(['name' => '1', 'start_time' => '06:00:00', 'end_time' => '14:00:00']);
        Shift::create(['name' => '2', 'start_time' => '14:00:00', 'end_time' => '22:00:00']);
        Shift::create(['name' => '3', 'start_time' => '22:00:00', 'end_time' => '06:00:00']);
    }

    private function createFolioUser(): User
    {
        $user = User::factory()->create();
        $role = \App\Models\Role::firstOrCreate(['code' => 'folio_test'], ['name' => 'Folio test', 'level' => 3, 'department_scope' => 'FO', 'is_active' => true]);
        foreach (['fo.service.view', 'fo.service.add', 'fo.service.edit', 'fo.service.delete', 'fo.payment.create', 'fo.bill.create', 'fo.deposit.create', 'fo.deposit.edit', 'fo.deposit.delete'] as $code) {
            $permission = \App\Models\Permission::firstOrCreate(['code' => $code], ['name' => $code, 'module' => 'FO']);
            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }
        $user->roles()->attach($role->id);
        \App\Models\HotelConfig::updateOrCreate(['name' => 'RuleUserCorrectOrPostBillPaymentOldDay'], ['value' => 'folio_test']);
        return $user;
    }

    private function allowPastDateTransferToAnotherBooking(): void
    {
        \App\Models\HotelConfig::updateOrCreate(['name' => 'Bill_TransBillPastDateToAnotherBK'], ['value' => '1']);
        \App\Models\HotelConfig::updateOrCreate(['name' => 'RoleUserAllowTransBillPastDateToAnotherBK'], ['value' => 'folio_test']);
    }

    // ---- Note 27/11: thông số RoleUserAllowTransBillPastDateToAnotherBK (chuyển bill/cọc ngày cũ sang BK khác) ----

    /** BK A có bill ngày 28/09, ngày hệ thống 29/09; BK B là booking khác. Công tắc Bill_TransBillPastDateToAnotherBK giữ mặc định 0. */
    private function pastDateTransferScenario(): array
    {
        $user = $this->createFolioUser();
        \App\Models\SystemDateRoll::create(['system_date' => '2026-09-29', 'actual_date' => now(), 'shift' => '1', 'username' => $user->username]);
        \App\Models\HotelConfig::updateOrCreate(['name' => 'Bill_TransBillPastDateToAnotherBK'], ['value' => '0']);
        $make = fn (string $name) => Booking::create([
            'booking_name' => $name, 'arrival_date' => '2026-09-27', 'departure_date' => '2026-09-30',
            'num_of_days' => 3, 'booking_date' => '2026-09-27', 'created_by' => $user->username, 'status' => Booking::STATUS_CHECKIN,
        ]);
        $bookingA = $make('BK A');
        $bookingB = $make('BK B');
        $roomA1 = $this->makeRoom($bookingA, 'BKA-101');
        $roomA2 = $this->makeRoom($bookingA, 'BKA-102');
        $roomB = $this->makeRoom($bookingB, 'BKB-201');
        foreach ([$roomA1, $roomA2, $roomB] as $room) {
            $room->update(['status' => BookingRoom::STATUS_CHECKED_IN, 'arrival_date' => '2026-09-27', 'departure_date' => '2026-09-30']);
        }
        $bill = $this->makeBill('Bill ngày cũ 28/09');
        $bill->update([
            'Date' => '2026-09-28 00:00:00', 'Amount' => 1000000, 'RegisterId1' => $bookingA->id, 'RentalRoomId1' => $roomA1->id,
            'RegisterID2' => $bookingA->id, 'RentalRoomId2' => $roomA1->id, 'Status' => 1, 'Edit' => 0,
        ]);

        return [$user, $bookingA, $bookingB, $roomA1, $roomA2, $roomB, $bill];
    }

    public function test_note_2711_role_param_alone_allows_past_date_bill_to_another_booking(): void
    {
        [$user, , $bookingB, $roomA1, , $roomB, $bill] = $this->pastDateTransferScenario();
        \App\Models\HotelConfig::updateOrCreate(['name' => 'RoleUserAllowTransBillPastDateToAnotherBK'], ['value' => 'folio_test']);

        $this->actingAs($user)->patchJson("/api/booking-rooms/{$roomA1->id}/services/folio", [
            'service_bill_ids' => [$bill->Ma], 'target_booking_id' => $bookingB->id, 'target_room_id' => $roomB->id,
        ])->assertSuccessful();

        $this->assertDatabaseHas('service_bills', ['RentalRoomId2' => $roomB->id, 'Amount' => 1000000, 'Edit' => 0, 'Status' => 1]);
    }

    public function test_note_2711_past_date_bill_to_another_booking_is_denied_without_role(): void
    {
        [$user, , $bookingB, $roomA1, , $roomB, $bill] = $this->pastDateTransferScenario();
        \App\Models\HotelConfig::updateOrCreate(['name' => 'RoleUserAllowTransBillPastDateToAnotherBK'], ['value' => 'other_role']);

        $this->actingAs($user)->patchJson("/api/booking-rooms/{$roomA1->id}/services/folio", [
            'service_bill_ids' => [$bill->Ma], 'target_booking_id' => $bookingB->id, 'target_room_id' => $roomB->id,
        ])->assertStatus(403);

        $this->assertDatabaseHas('service_bills', ['Ma' => $bill->Ma, 'Edit' => 0, 'Status' => 1]);
    }

    public function test_note_2711_past_date_bill_moves_freely_inside_the_same_booking(): void
    {
        [$user, $bookingA, , $roomA1, $roomA2, , $bill] = $this->pastDateTransferScenario();
        \App\Models\HotelConfig::updateOrCreate(['name' => 'RoleUserAllowTransBillPastDateToAnotherBK'], ['value' => '']);

        $this->actingAs($user)->patchJson("/api/booking-rooms/{$roomA1->id}/services/folio", [
            'service_bill_ids' => [$bill->Ma], 'target_booking_id' => $bookingA->id, 'target_room_id' => $roomA2->id,
        ])->assertSuccessful();
    }

    public function test_note_2711_same_day_bill_moves_to_another_booking_without_role(): void
    {
        [$user, , $bookingB, $roomA1, , $roomB, $bill] = $this->pastDateTransferScenario();
        \App\Models\HotelConfig::updateOrCreate(['name' => 'RoleUserAllowTransBillPastDateToAnotherBK'], ['value' => '']);
        $bill->update(['Date' => '2026-09-29 00:00:00']);

        $this->actingAs($user)->patchJson("/api/booking-rooms/{$roomA1->id}/services/folio", [
            'service_bill_ids' => [$bill->Ma], 'target_booking_id' => $bookingB->id, 'target_room_id' => $roomB->id,
        ])->assertSuccessful();
    }

    /** Task 566 (note server 02/12): bill chính chưa thanh toán nhưng bản sao buồng phòng bị ghi "đã thanh toán" nhầm vẫn chuyển được. */
    public function test_unpaid_bill_with_stale_paid_housekeeping_copy_can_be_transferred(): void
    {
        [$user, , $bookingB, $roomA1, , $roomB, $bill] = $this->pastDateTransferScenario();
        \App\Models\HotelConfig::updateOrCreate(['name' => 'RoleUserAllowTransBillPastDateToAnotherBK'], ['value' => '']);
        $bill->update(['Date' => '2026-09-29 00:00:00']);
        $hk = HousekeepingServiceBill::create(['BillServiceId' => $bill->Ma, 'Status' => 2, 'BillEdit' => 0, 'Outlet' => 'MB', 'Department' => 'FO', 'Currency' => 'VND']);

        $this->actingAs($user)->patchJson("/api/booking-rooms/{$roomA1->id}/services/folio", [
            'service_bill_ids' => [$bill->Ma], 'target_booking_id' => $bookingB->id, 'target_room_id' => $roomB->id,
        ])->assertSuccessful();

        $this->assertDatabaseHas('service_bills', ['RentalRoomId2' => $roomB->id, 'Status' => 1, 'Edit' => 0]);
    }

    public function test_note_2711_role_param_alone_allows_past_date_deposit_to_another_booking(): void
    {
        [$user, $bookingA, $bookingB] = $this->pastDateTransferScenario();
        \App\Models\HotelConfig::updateOrCreate(['name' => 'RoleUserAllowTransBillPastDateToAnotherBK'], ['value' => 'folio_test']);
        $deposit = \App\Models\Payment::create([
            'booking_id' => $bookingA->id, 'date' => '2026-09-28', 'amount' => 500000,
            'pack2' => \App\Models\Payment::PACK2_DEPOSIT, 'folio_id' => 1, 'status' => \App\Models\Payment::STATUS_PENDING, 'edit_flag' => 0,
        ]);

        $this->actingAs($user)->postJson('/api/payments/transfer', [
            'payment_ids' => [$deposit->id], 'target_booking_id' => $bookingB->id,
        ])->assertSuccessful();

        $this->assertSame(1, (int) $deposit->fresh()->edit_flag);
    }

    // ---- Note 27/11: thông số RoleUserPostBillCheckedOutRoom (post bill cho BK/phòng đã check out) ----

    private const CHECKED_OUT_POST_DENIED = 'Tài khoản không có quyền post bill cho Booking/ Phòng đã check out';

    /** Booking có 1 phòng đã check out trong ngày hệ thống 06/08; $bookingStatus = 1 (Master chờ check out) hoặc 2. */
    private function checkedOutPostingScenario(int $bookingStatus = Booking::STATUS_CHECKIN): array
    {
        $user = $this->createFolioUser();
        SystemDateRoll::create(['system_date' => '2026-08-06', 'actual_date' => now(), 'shift' => '1', 'username' => $user->username]);
        $booking = Booking::create([
            'booking_name' => 'GAL CO', 'arrival_date' => '2026-08-05', 'departure_date' => '2026-08-06',
            'num_of_days' => 1, 'booking_date' => '2026-08-05', 'created_by' => $user->username, 'status' => $bookingStatus,
        ]);
        $room = $this->makeRoom($booking, 'GALCO-105');
        $room->update(['status' => BookingRoom::STATUS_CHECKED_OUT, 'arrival_date' => '2026-08-05', 'departure_date' => '2026-08-06', 'CheckoutDate' => '2026-08-06']);
        $guest = Guest::create(['full_name' => 'Khach da out']);
        BookingRoomGuest::create(['booking_room_id' => $room->id, 'guest_id' => $guest->id, 'is_primary' => true, 'status' => BookingRoomGuest::STATUS_CHECKED_OUT]);
        $department = Department::firstOrCreate(['code' => 'FO'], ['name' => 'Reception']);
        $service = HotelService::create(['code' => 'MB', 'name' => 'Minibar', 'unit' => 'Lan', 'price' => 100000, 'department_id' => $department->id]);
        $department->hotelServices()->attach($service->id, ['description' => 'Dịch vụ minibar']);

        return [$user, $booking, $room];
    }

    private function foPostPayload(array $target): array
    {
        return $target + ['date_from' => '2026-08-06', 'date_to' => '2026-08-06', 'service_code' => 'MB', 'quantity' => 1, 'rate' => 100000, 'folio' => 1, 'currency' => 'VND'];
    }

    public function test_note_2711_user_without_role_cannot_post_service_to_checked_out_room(): void
    {
        [$user, , $room] = $this->checkedOutPostingScenario();
        \App\Models\HotelConfig::updateOrCreate(['name' => 'RoleUserPostBillCheckedOutRoom'], ['value' => 'other_role']);

        $this->actingAs($user)->postJson('/api/booking-room-services/post-fo-service-bill', $this->foPostPayload(['booking_room_id' => $room->id]))
            ->assertStatus(403)->assertJsonPath('message', self::CHECKED_OUT_POST_DENIED);
        $this->actingAs($user)->postJson('/api/booking-room-services/post-room-charge', [
            'booking_room_id' => $room->id, 'date_from' => '2026-08-06', 'date_to' => '2026-08-06', 'mode' => 'surcharge', 'rate' => 100000, 'folio' => 1, 'currency' => 'VND',
        ])->assertStatus(403);
        $this->assertSame(0, ServiceBill::count());
    }

    public function test_note_2711_user_without_role_cannot_post_to_master_of_old_registration(): void
    {
        // Master ở Đăng ký cũ: mọi phòng đã check out, Master còn chờ check out (status 1) hoặc đã check out (status 2).
        foreach ([Booking::STATUS_CHECKIN, Booking::STATUS_CHECKOUT] as $status) {
            ServiceBill::query()->delete();
            [$user, $booking] = $this->checkedOutPostingScenario($status);
            \App\Models\HotelConfig::updateOrCreate(['name' => 'RoleUserPostBillCheckedOutRoom'], ['value' => 'other_role']);

            $this->actingAs($user)->postJson('/api/booking-room-services/post-fo-service-bill', $this->foPostPayload(['booking_id' => $booking->id]))
                ->assertStatus(403);
            $this->assertSame(0, ServiceBill::count(), "Master booking status {$status} vẫn post được");
            SystemDateRoll::query()->delete();
            HotelService::query()->delete();
        }
    }

    public function test_note_2711_role_param_alone_allows_posting_to_checked_out_room(): void
    {
        [$user, , $room] = $this->checkedOutPostingScenario();
        \App\Models\HotelConfig::updateOrCreate(['name' => 'RoleUserPostBillCheckedOutRoom'], ['value' => 'folio_test']);

        $this->actingAs($user)->postJson('/api/booking-room-services/post-fo-service-bill', $this->foPostPayload(['booking_room_id' => $room->id]))
            ->assertSuccessful();
        $this->assertSame(1, ServiceBill::where('RentalRoomId2', $room->id)->count());
    }

    private function allowRoomRateAdjustment(): void
    {
        \App\Models\HotelConfig::updateOrCreate(['name' => 'RoleUserAdjustRoomRate'], ['value' => 'folio_test']);
    }

    public function test_room_service_cancel_accepts_service_bill_ids_without_mirror_rows_and_legacy_owner_fields(): void
    {
        $user = $this->createFolioUser();
        $booking = Booking::create([
            'booking_name' => 'GAL1', 'arrival_date' => now()->toDateString(), 'departure_date' => now()->addDay()->toDateString(),
            'num_of_days' => 1, 'booking_date' => now()->toDateString(), 'created_by' => $user->username,
        ]);
        $room = $this->makeRoom($booking, 'GAL1-105');
        $currentOwnerBill = $this->makeBill('Dịch vụ bill owner hiện tại');
        $currentOwnerBill->update([
            'DepartmentId' => 'FO',
            'Date' => now(), 'Amount' => 200000, 'RegisterId1' => $booking->id, 'RentalRoomId1' => $room->id,
            'RegisterID2' => $booking->id, 'RentalRoomId2' => $room->id, 'Status' => 1, 'Edit' => 0,
        ]);
        $legacyOwnerBill = $this->makeBill('Dịch vụ bill owner legacy');
        $legacyOwnerBill->update([
            'DepartmentId' => 'FO',
            'Date' => now(), 'Amount' => 100000, 'RegisterId1' => $booking->id, 'RentalRoomId1' => $room->id,
            'RegisterID2' => null, 'RentalRoomId2' => null, 'Status' => 1, 'Edit' => 0,
        ]);

        $this->actingAs($user)
            ->postJson("/api/booking-rooms/{$room->id}/services/cancel", [
                'service_bill_ids' => [$currentOwnerBill->Ma, $legacyOwnerBill->Ma], 'reason' => 'Sửa bill',
            ])
            ->assertSuccessful();

        $this->assertDatabaseHas('service_bills', ['Ma' => $currentOwnerBill->Ma, 'Amount' => 200000, 'Edit' => 1, 'Status' => 3]);
        $this->assertDatabaseHas('service_bills', ['Ma' => $legacyOwnerBill->Ma, 'Amount' => 100000, 'Edit' => 1, 'Status' => 3]);
        $this->assertDatabaseHas('service_bills', ['Pack1' => (string) $currentOwnerBill->Ma, 'Amount' => -200000, 'Status' => 3]);
        $this->assertDatabaseHas('service_bills', ['Pack1' => (string) $legacyOwnerBill->Ma, 'Amount' => -100000, 'Status' => 3]);
        $this->assertDatabaseCount('booking_room_services', 0);
    }

    public function test_task_228_cancelled_service_reversal_line_uses_system_date_and_operation_time(): void
    {
        SystemDateRoll::create(['system_date' => '2026-08-10', 'actual_date' => '2026-08-10', 'shift' => '1', 'username' => 'test']);
        $user = $this->createFolioUser();
        $booking = Booking::create([
            'booking_name' => 'GAL1', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-11',
            'num_of_days' => 5, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);
        $room = $this->makeRoom($booking, 'GAL1-105');
        // Bill ngày 06/08 lúc 08:00 (dòng dương), bị xóa vào ngày hệ thống 10/08.
        $bill = $this->makeBill('Dịch vụ bill ngày cũ');
        $bill->update([
            'DepartmentId' => 'FO', 'Date' => '2026-08-06 00:00:00', 'OpenTime' => '08:00', 'Amount' => 200000,
            'RegisterId1' => $booking->id, 'RentalRoomId1' => $room->id,
            'RegisterID2' => $booking->id, 'RentalRoomId2' => $room->id, 'Status' => 1, 'Edit' => 0,
        ]);

        $this->actingAs($user)
            ->postJson("/api/booking-rooms/{$room->id}/services/cancel", ['service_bill_ids' => [$bill->Ma], 'reason' => 'Sửa bill'])
            ->assertSuccessful();

        $positive = ServiceBill::find($bill->Ma);
        $negative = ServiceBill::where('Pack1', (string) $bill->Ma)->where('Amount', -200000)->first();
        $this->assertNotNull($negative);
        $this->assertStringStartsWith('2026-08-06', (string) $positive->Date, 'Dòng dương giữ nguyên ngày post bill');
        $this->assertSame('08:00', $positive->OpenTime);
        $this->assertStringStartsWith('2026-08-10', (string) $negative->Date, 'Dòng âm lấy ngày hệ thống');
        $this->assertSame(now()->format('H:i'), $negative->OpenTime, 'Dòng âm lấy giờ thao tác');
        $this->assertSame(10, (int) $negative->Day);
    }

    public function test_task_228_cancelled_housekeeping_and_master_reversal_lines_use_system_date_and_operation_time(): void
    {
        SystemDateRoll::create(['system_date' => '2026-08-10', 'actual_date' => '2026-08-10', 'shift' => '1', 'username' => 'test']);
        $user = $this->createFolioUser();
        $role = \App\Models\Role::where('code', 'folio_test')->first();
        $permission = \App\Models\Permission::firstOrCreate(['code' => 'hk.service.delete'], ['name' => 'hk.service.delete', 'module' => 'HK']);
        $role->permissions()->syncWithoutDetaching([$permission->id]);
        $booking = Booking::create([
            'booking_name' => 'GAL1', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-11',
            'num_of_days' => 5, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);

        // Master: bill ngày 06/08 08:00 (RegisterID2 = booking, không gắn phòng).
        $masterBill = $this->makeBill('Dịch vụ Master');
        $masterBill->update([
            'DepartmentId' => 'FO', 'Date' => '2026-08-06 00:00:00', 'OpenTime' => '08:00', 'Amount' => 100000,
            'RegisterId1' => $booking->id, 'RegisterID2' => $booking->id, 'RentalRoomId2' => null, 'Status' => 1, 'Edit' => 0,
        ]);
        $this->actingAs($user)
            ->postJson("/api/booking-rooms/master-{$booking->id}/services/cancel", ['service_bill_ids' => [$masterBill->Ma], 'reason' => 'Xóa master'])
            ->assertSuccessful();
        $masterNegative = ServiceBill::where('Pack1', (string) $masterBill->Ma)->where('Amount', -100000)->first();
        $this->assertNotNull($masterNegative);
        $this->assertStringStartsWith('2026-08-10', (string) $masterNegative->Date);
        $this->assertSame(now()->format('H:i'), $masterNegative->OpenTime);
        $this->assertStringStartsWith('2026-08-06', (string) ServiceBill::find($masterBill->Ma)->Date);

        // Hóa đơn Buồng phòng: bill ngày 06/08 09:30.
        $hkBill = $this->makeBill('Dịch vụ HK');
        $hkBill->update(['DepartmentId' => 'HK', 'Date' => '2026-08-06 00:00:00', 'OpenTime' => '09:30', 'Amount' => 120000, 'Status' => 1, 'Edit' => 0]);
        $invoice = \App\Models\HousekeepingServiceBill::create([
            'BookingId' => $booking->id, 'BillAmount' => 120000, 'BillOriginalAmount' => 120000, 'Status' => 1,
            'Outlet' => 'HK', 'Date' => '2026-08-06 00:00:00', 'Department' => 'HK', 'BillServiceId' => $hkBill->Ma, 'BillEdit' => 0,
        ]);
        $this->actingAs($user)
            ->postJson("/api/housekeeping/service-bills/{$invoice->Ma}/cancel", ['reason' => 'Xóa HK'])
            ->assertSuccessful();
        $hkNegative = ServiceBill::where('Pack1', (string) $hkBill->Ma)->where('Amount', -120000)->first();
        $this->assertNotNull($hkNegative);
        $this->assertStringStartsWith('2026-08-10', (string) $hkNegative->Date);
        $this->assertSame(now()->format('H:i'), $hkNegative->OpenTime);
        $this->assertStringStartsWith('2026-08-06', (string) ServiceBill::find($hkBill->Ma)->Date);
    }

    public function test_room_service_cancel_rejects_a_bill_owned_by_another_room(): void
    {
        $user = $this->createFolioUser();
        $booking = Booking::create([
            'booking_name' => 'GAL1', 'arrival_date' => now()->toDateString(), 'departure_date' => now()->addDay()->toDateString(),
            'num_of_days' => 1, 'booking_date' => now()->toDateString(), 'created_by' => $user->username,
        ]);
        $selectedRoom = $this->makeRoom($booking, 'GAL1-105');
        $billOwnerRoom = $this->makeRoom($booking, 'GAL1-106');
        $bill = $this->makeBill('Bill của phòng khác');
        $bill->update([
            'Date' => now(), 'Amount' => 150000, 'RegisterId1' => $booking->id, 'RentalRoomId1' => $billOwnerRoom->id,
            'RegisterID2' => $booking->id, 'RentalRoomId2' => $billOwnerRoom->id, 'Status' => 1, 'Edit' => 0,
        ]);

        $this->actingAs($user)
            ->postJson("/api/booking-rooms/{$selectedRoom->id}/services/cancel", [
                'service_bill_ids' => [$bill->Ma], 'reason' => 'Không thuộc phòng',
            ])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Có bill không thuộc phòng đã chọn.');

        $this->assertDatabaseHas('service_bills', ['Ma' => $bill->Ma, 'Amount' => 150000, 'Edit' => 0, 'Status' => 1]);
        $this->assertSame(1, ServiceBill::where('Amount', 150000)->count());
    }

    public function test_room_service_cancel_rejects_partial_mirror_selection_when_using_bill_ids(): void
    {
        $user = $this->createFolioUser();
        $booking = Booking::create([
            'booking_name' => 'GAL1', 'arrival_date' => now()->toDateString(), 'departure_date' => now()->addDay()->toDateString(),
            'num_of_days' => 1, 'booking_date' => now()->toDateString(), 'created_by' => $user->username,
        ]);
        $room = $this->makeRoom($booking, 'GAL1-105');
        $bill = $this->makeBill('Bill nhiều chi tiết');
        $bill->update([
            'DepartmentId' => 'FO',
            'Date' => now(), 'Amount' => 250000, 'RegisterId1' => $booking->id, 'RentalRoomId1' => $room->id,
            'RegisterID2' => $booking->id, 'RentalRoomId2' => $room->id, 'Status' => 1, 'Edit' => 0,
        ]);
        $firstService = $this->makeService($room, $bill->Ma);
        $secondService = $this->makeService($room, $bill->Ma);

        $this->actingAs($user)
            ->postJson("/api/booking-rooms/{$room->id}/services/cancel", [
                'service_bill_ids' => [$bill->Ma], 'service_ids' => [$firstService->id], 'reason' => 'Chỉ chọn một dòng',
            ])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Phải chọn toàn bộ chi tiết của cùng một hóa đơn dịch vụ để xóa.');

        $this->assertDatabaseHas('service_bills', ['Ma' => $bill->Ma, 'Edit' => 0, 'Status' => 1]);

        $this->actingAs($user)
            ->postJson("/api/booking-rooms/{$room->id}/services/cancel", [
                'service_bill_ids' => [$bill->Ma], 'service_ids' => [$firstService->id, $secondService->id], 'reason' => 'Chọn đủ dòng',
            ])
            ->assertSuccessful();

        $this->assertSoftDeleted('booking_room_services', ['id' => $firstService->id]);
        $this->assertSoftDeleted('booking_room_services', ['id' => $secondService->id]);
    }

    public function test_room_service_cancel_by_bill_without_mirror_ids_deletes_all_server_mirrors(): void
    {
        $user = $this->createFolioUser();
        $booking = Booking::create([
            'booking_name' => 'GAL1', 'arrival_date' => now()->toDateString(), 'departure_date' => now()->addDay()->toDateString(),
            'num_of_days' => 1, 'booking_date' => now()->toDateString(), 'created_by' => $user->username,
        ]);
        $room = $this->makeRoom($booking, 'GAL1-105');
        $bill = $this->makeBill('Phụ thu thêm giường (BK_1=>R_105)');
        $bill->update([
            'DepartmentId' => 'FO',
            'Date' => now(), 'Amount' => 300000, 'RegisterId1' => $booking->id, 'RentalRoomId1' => $room->id,
            'RegisterID2' => null, 'RentalRoomId2' => $room->id, 'Status' => 1, 'Edit' => 0,
        ]);
        $hiddenMirror = $this->makeService($room, $bill->Ma);

        $this->actingAs($user)
            ->postJson("/api/booking-rooms/{$room->id}/services/cancel", [
                'service_bill_ids' => [$bill->Ma], 'reason' => 'Bill không có mirror hiển thị',
            ])
            ->assertSuccessful();

        $this->assertDatabaseHas('service_bills', ['Ma' => $bill->Ma, 'Edit' => 1, 'Status' => 3]);
        $this->assertSoftDeleted('booking_room_services', ['id' => $hiddenMirror->id]);
    }

    public function test_room_service_cancel_keeps_legacy_service_ids_contract(): void
    {
        $user = $this->createFolioUser();
        $booking = Booking::create([
            'booking_name' => 'GAL1', 'arrival_date' => now()->toDateString(), 'departure_date' => now()->addDay()->toDateString(),
            'num_of_days' => 1, 'booking_date' => now()->toDateString(), 'created_by' => $user->username,
        ]);
        $room = $this->makeRoom($booking, 'GAL1-105');
        $bill = $this->makeBill('Dịch vụ contract cũ');
        $bill->update([
            'DepartmentId' => 'FO',
            'Date' => now(), 'Amount' => 125000, 'RegisterId1' => $booking->id, 'RentalRoomId1' => $room->id,
            'RegisterID2' => $booking->id, 'RentalRoomId2' => $room->id, 'Status' => 1, 'Edit' => 0,
        ]);
        $service = $this->makeService($room, $bill->Ma);

        $this->actingAs($user)
            ->postJson("/api/booking-rooms/{$room->id}/services/cancel", [
                'service_ids' => [$service->id], 'reason' => 'Tương thích',
            ])
            ->assertSuccessful();

        $this->assertDatabaseHas('service_bills', ['Ma' => $bill->Ma, 'Edit' => 1, 'Status' => 3]);
        $this->assertSoftDeleted('booking_room_services', ['id' => $service->id]);
    }

    public function test_room_service_transfer_accepts_a_legacy_bill_without_mirror_rows(): void
    {
        $user = $this->createFolioUser();
        $this->allowPastDateTransferToAnotherBooking();
        $sourceBooking = Booking::create([
            'booking_name' => 'GAL1', 'arrival_date' => now()->toDateString(), 'departure_date' => now()->addDay()->toDateString(),
            'num_of_days' => 1, 'booking_date' => now()->toDateString(), 'created_by' => $user->username,
        ]);
        $targetBooking = Booking::create([
            'booking_name' => 'GAL2', 'arrival_date' => now()->toDateString(), 'departure_date' => now()->addDay()->toDateString(),
            'num_of_days' => 1, 'booking_date' => now()->toDateString(), 'created_by' => $user->username,
        ]);
        $sourceRoom = $this->makeRoom($sourceBooking, 'GAL1-105');
        $targetRoom = $this->makeRoom($targetBooking, 'GAL2-205');
        $bill = $this->makeBill('Dịch vụ legacy không có mirror');
        $bill->update([
            'Date' => now(), 'Amount' => 175000, 'RegisterId1' => $sourceBooking->id, 'RentalRoomId1' => $sourceRoom->id,
            'RegisterID2' => $sourceBooking->id, 'RentalRoomId2' => $sourceRoom->id, 'Status' => 1, 'Edit' => 0,
        ]);

        $this->actingAs($user)
            ->patchJson("/api/booking-rooms/{$sourceRoom->id}/services/folio", [
                'service_bill_ids' => [$bill->Ma], 'target_booking_id' => $targetBooking->id, 'target_room_id' => $targetRoom->id,
            ])
            ->assertSuccessful();

        $this->assertDatabaseHas('service_bills', ['Ma' => $bill->Ma, 'Edit' => 1, 'Status' => 4]);
        $firstTransferBill = ServiceBill::where('RentalRoomId2', $targetRoom->id)
            ->where('Amount', 175000)->where('Edit', 0)->where('Status', 1)->firstOrFail();
        $this->assertDatabaseHas('service_bills', ['Amount' => -175000, 'Status' => 4]);

        // A transferred bill keeps its original RegisterId1; RentalRoomId2 still identifies its current room owner.
        $this->actingAs($user)
            ->patchJson("/api/booking-rooms/{$targetRoom->id}/services/folio", [
                'service_bill_ids' => [$firstTransferBill->Ma], 'target_booking_id' => $sourceBooking->id, 'target_room_id' => $sourceRoom->id,
            ])
            ->assertSuccessful();

        $this->assertDatabaseHas('service_bills', ['RentalRoomId2' => $sourceRoom->id, 'Amount' => 175000, 'Edit' => 0, 'Status' => 1]);
        $this->assertDatabaseCount('booking_room_services', 0);
    }

    public function test_room_service_transfer_rejects_a_bill_owned_by_another_room(): void
    {
        $user = $this->createFolioUser();
        $sourceBooking = Booking::create([
            'booking_name' => 'GAL1', 'arrival_date' => now()->toDateString(), 'departure_date' => now()->addDay()->toDateString(),
            'num_of_days' => 1, 'booking_date' => now()->toDateString(), 'created_by' => $user->username,
        ]);
        $targetBooking = Booking::create([
            'booking_name' => 'GAL2', 'arrival_date' => now()->toDateString(), 'departure_date' => now()->addDay()->toDateString(),
            'num_of_days' => 1, 'booking_date' => now()->toDateString(), 'created_by' => $user->username,
        ]);
        $selectedRoom = $this->makeRoom($sourceBooking, 'GAL1-105');
        $ownerRoom = $this->makeRoom($sourceBooking, 'GAL1-106');
        $targetRoom = $this->makeRoom($targetBooking, 'GAL2-205');
        $bill = $this->makeBill('Bill thuộc phòng khác');
        $bill->update([
            'Date' => now(), 'Amount' => 150000, 'RegisterId1' => $sourceBooking->id, 'RentalRoomId1' => $ownerRoom->id,
            'RegisterID2' => $sourceBooking->id, 'RentalRoomId2' => $ownerRoom->id, 'Status' => 1, 'Edit' => 0,
        ]);

        $this->actingAs($user)
            ->patchJson("/api/booking-rooms/{$selectedRoom->id}/services/folio", [
                'service_bill_ids' => [$bill->Ma], 'target_booking_id' => $targetBooking->id, 'target_room_id' => $targetRoom->id,
            ])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Có bill không thuộc phòng đã chọn.');

        $this->assertDatabaseHas('service_bills', ['Ma' => $bill->Ma, 'Amount' => 150000, 'Edit' => 0, 'Status' => 1]);
        $this->assertSame(1, ServiceBill::where('Amount', 150000)->count());
    }

    public function test_room_service_transfer_requires_all_mirror_rows_and_keeps_service_ids_compatibility(): void
    {
        $user = $this->createFolioUser();
        $this->allowPastDateTransferToAnotherBooking();
        $sourceBooking = Booking::create([
            'booking_name' => 'GAL1', 'arrival_date' => now()->toDateString(), 'departure_date' => now()->addDay()->toDateString(),
            'num_of_days' => 1, 'booking_date' => now()->toDateString(), 'created_by' => $user->username,
        ]);
        $targetBooking = Booking::create([
            'booking_name' => 'GAL2', 'arrival_date' => now()->toDateString(), 'departure_date' => now()->addDay()->toDateString(),
            'num_of_days' => 1, 'booking_date' => now()->toDateString(), 'created_by' => $user->username,
        ]);
        $sourceRoom = $this->makeRoom($sourceBooking, 'GAL1-105');
        $targetRoom = $this->makeRoom($targetBooking, 'GAL2-205');
        $bill = $this->makeBill('Bill nhiều dòng');
        $bill->update([
            'Date' => now(), 'Amount' => 250000, 'RegisterId1' => $sourceBooking->id, 'RentalRoomId1' => $sourceRoom->id,
            'RegisterID2' => $sourceBooking->id, 'RentalRoomId2' => $sourceRoom->id, 'Status' => 1, 'Edit' => 0,
        ]);
        $firstService = $this->makeService($sourceRoom, $bill->Ma);
        $secondService = $this->makeService($sourceRoom, $bill->Ma);

        // Chọn theo dòng chi tiết (service_ids) vẫn phải chọn đủ mọi dòng của cùng một bill.
        $this->actingAs($user)
            ->patchJson("/api/booking-rooms/{$sourceRoom->id}/services/folio", [
                'service_ids' => [$firstService->id],
                'target_booking_id' => $targetBooking->id, 'target_room_id' => $targetRoom->id,
            ])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Phải chọn toàn bộ chi tiết của cùng một hóa đơn dịch vụ để chuyển.');

        $this->assertDatabaseHas('service_bills', ['Ma' => $bill->Ma, 'Edit' => 0, 'Status' => 1]);

        // Chuyển theo bill: server tự lấy toàn bộ chi tiết của bill, bỏ qua id chi tiết client gửi thiếu/cũ.
        $this->actingAs($user)
            ->patchJson("/api/booking-rooms/{$sourceRoom->id}/services/folio", [
                'service_bill_ids' => [$bill->Ma], 'service_ids' => [$firstService->id],
                'target_booking_id' => $targetBooking->id, 'target_room_id' => $targetRoom->id,
            ])
            ->assertSuccessful();

        $this->assertSoftDeleted('booking_room_services', ['id' => $firstService->id]);
        $this->assertSoftDeleted('booking_room_services', ['id' => $secondService->id]);
        $this->assertSame(2, \App\Models\BookingRoomService::where('booking_room_id', $targetRoom->id)->where('service_code', 'MB')->count());
    }

    public function test_room_service_transfer_by_bill_ignores_stale_detail_ids_and_can_target_the_master(): void
    {
        $user = $this->createFolioUser();
        $booking = Booking::create([
            'booking_name' => 'GAL1', 'arrival_date' => now()->toDateString(), 'departure_date' => now()->addDay()->toDateString(),
            'num_of_days' => 1, 'booking_date' => now()->toDateString(), 'created_by' => $user->username,
        ]);
        $room = $this->makeRoom($booking, 'GAL1-STALE');
        $otherRoom = $this->makeRoom($booking, 'GAL1-OTHER');
        $bill = $this->makeBill('Minibar');
        $bill->update([
            'Date' => now(), 'Amount' => 57500, 'RegisterId1' => $booking->id, 'RentalRoomId1' => $room->id,
            'RegisterID2' => $booking->id, 'RentalRoomId2' => $room->id, 'Status' => 1, 'Edit' => 0,
        ]);
        $service = $this->makeService($room, $bill->Ma);
        // Dòng chi tiết cũ đã nằm ở phòng khác (dữ liệu client chưa làm mới) từng làm lỗi "Có dịch vụ không thuộc phòng đã chọn".
        $staleService = $this->makeService($otherRoom, $bill->Ma);

        $this->actingAs($user)
            ->patchJson("/api/booking-rooms/{$room->id}/services/folio", [
                'service_bill_ids' => [$bill->Ma], 'service_ids' => [$service->id, $staleService->id],
                'target_booking_id' => $booking->id, 'target_room_id' => null,
            ])
            ->assertSuccessful();

        $this->assertDatabaseHas('service_bills', ['Ma' => $bill->Ma, 'Edit' => 1, 'Status' => 4]);
        $this->assertDatabaseHas('service_bills', ['RegisterID2' => $booking->id, 'RentalRoomId2' => null, 'Amount' => 57500, 'Edit' => 0]);
    }

    public function test_folio_drag_updates_only_the_selected_room_service_and_its_linked_bill(): void
    {
        $user = $this->createFolioUser();
        $booking = Booking::create([
            'booking_name' => 'GAL1', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07',
            'num_of_days' => 1, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);
        $sourceRoom = $this->makeRoom($booking, 'GAL1-105');
        $otherRoom = $this->makeRoom($booking, 'GAL1-106');
        $selectedBill = $this->makeBill('Dịch vụ Guest 2');
        $otherBill = $this->makeBill('Dịch vụ phòng khác');
        $selectedService = $this->makeService($sourceRoom, $selectedBill->Ma);
        $otherService = $this->makeService($otherRoom, $otherBill->Ma);

        $this->actingAs($user)
            ->patchJson("/api/booking-rooms/{$sourceRoom->id}/services/folio", [
                'service_ids' => [$selectedService->id], 'folio' => 2,
            ])
            ->assertSuccessful();

        $this->assertDatabaseHas('booking_room_services', ['id' => $selectedService->id, 'folio' => 2]);
        $this->assertDatabaseHas('service_bills', ['Ma' => $selectedBill->Ma, 'Folio' => '2']);
        $this->assertDatabaseHas('booking_room_services', ['id' => $otherService->id, 'folio' => 1]);
        $this->assertDatabaseHas('service_bills', ['Ma' => $otherBill->Ma, 'Folio' => '1']);
    }

    /** Dòng Excel 31/10/2026: kéo bill chuyển từ phòng khác sang (không có dòng booking_room_services) sang folio khác báo lỗi. */
    public function test_folio_drag_accepts_direct_bills_transferred_into_the_room_together_with_services(): void
    {
        $user = $this->createFolioUser();
        $booking = Booking::create([
            'booking_name' => 'GAL1', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07',
            'num_of_days' => 1, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);
        $room = $this->makeRoom($booking, 'GAL1-1312');
        $originRoom = $this->makeRoom($booking, 'GAL1-1412');
        $serviceBill = $this->makeBill('Tiền ăn tối');
        $service = $this->makeService($room, $serviceBill->Ma);
        $transferredBill = $this->makeBill('Phí tiền sân bay (R_1412=>R_1312)');
        $transferredBill->update([
            'RegisterId1' => $booking->id, 'RentalRoomId1' => $originRoom->id,
            'RegisterID2' => $booking->id, 'RentalRoomId2' => $room->id, 'Status' => 1, 'Edit' => 0,
        ]);
        $legacyBill = $this->makeBill('Bill gốc của phòng');
        $legacyBill->update(['RentalRoomId1' => $room->id, 'RentalRoomId2' => null, 'RegisterID2' => null]);

        $this->actingAs($user)
            ->patchJson("/api/booking-rooms/{$room->id}/services/folio", [
                'service_ids' => [$service->id],
                'service_bill_ids' => [$transferredBill->Ma, $legacyBill->Ma],
                'folio' => 3,
            ])
            ->assertSuccessful();

        $this->assertDatabaseHas('booking_room_services', ['id' => $service->id, 'folio' => 3]);
        $this->assertDatabaseHas('service_bills', ['Ma' => $serviceBill->Ma, 'Folio' => '3']);
        $this->assertDatabaseHas('service_bills', ['Ma' => $transferredBill->Ma, 'Folio' => '3']);
        $this->assertDatabaseHas('service_bills', ['Ma' => $legacyBill->Ma, 'Folio' => '3']);

        // Chỉ bill thuần (không kèm service_ids) cũng chuyển được.
        $this->actingAs($user)
            ->patchJson("/api/booking-rooms/{$room->id}/services/folio", [
                'service_bill_ids' => [$transferredBill->Ma], 'folio' => 2,
            ])
            ->assertSuccessful();
        $this->assertDatabaseHas('service_bills', ['Ma' => $transferredBill->Ma, 'Folio' => '2']);
    }

    /** Task 570: đổi folio bill gắn thẳng vào phòng / bill Master phải báo realtime cho máy khác. */
    public function test_task_570_folio_move_of_direct_and_master_bills_notifies_other_machines(): void
    {
        $user = $this->createFolioUser();
        $booking = Booking::create([
            'booking_name' => 'GAL1', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07',
            'num_of_days' => 1, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);
        $room = $this->makeRoom($booking, 'GAL1-1312');
        $roomBill = $this->makeBill('Bill phòng');
        $roomBill->update(['RegisterID2' => $booking->id, 'RentalRoomId2' => $room->id, 'Status' => 1, 'Edit' => 0]);
        $masterBill = $this->makeBill('Bill Master');
        $masterBill->update(['RegisterID2' => $booking->id, 'RentalRoomId2' => null, 'Status' => 1, 'Edit' => 0]);

        \Illuminate\Support\Facades\Event::fake([\App\Events\ReservationUpdated::class]);
        foreach ([[$room->id, $roomBill], ['master-' . $booking->id, $masterBill]] as $i => [$target, $bill]) {
            $this->actingAs($user)->patchJson("/api/booking-rooms/{$target}/services/folio", [
                'service_bill_ids' => [$bill->Ma], 'folio' => 2,
            ])->assertSuccessful();
            \Illuminate\Support\Facades\Event::assertDispatchedTimes(\App\Events\ReservationUpdated::class, $i + 1);
        }
    }

    public function test_folio_drag_rejects_a_direct_bill_owned_by_another_room(): void
    {
        $user = $this->createFolioUser();
        $booking = Booking::create([
            'booking_name' => 'GAL1', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07',
            'num_of_days' => 1, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);
        $room = $this->makeRoom($booking, 'GAL1-1312');
        $otherRoom = $this->makeRoom($booking, 'GAL1-1412');
        $bill = $this->makeBill('Bill phòng khác');
        // Bill gốc của phòng này nhưng đã chuyển sang phòng khác -> không còn thuộc phòng này.
        $bill->update(['RentalRoomId1' => $room->id, 'RegisterID2' => $booking->id, 'RentalRoomId2' => $otherRoom->id]);
        $paidBill = $this->makeBill('Bill đã thanh toán');
        $paidBill->update(['RentalRoomId2' => $room->id, 'PaymentId' => 34, 'Status' => 2]);

        $this->actingAs($user)
            ->patchJson("/api/booking-rooms/{$room->id}/services/folio", ['service_bill_ids' => [$bill->Ma], 'folio' => 2])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Có dịch vụ không thuộc phòng đang chọn.');
        // Dòng 476 (note 28/11): bill đã thanh toán của chính phòng này vẫn đổi folio được.
        $this->actingAs($user)
            ->patchJson("/api/booking-rooms/{$room->id}/services/folio", ['service_bill_ids' => [$paidBill->Ma], 'folio' => 2])
            ->assertSuccessful();

        $this->assertDatabaseHas('service_bills', ['Ma' => $bill->Ma, 'Folio' => '1']);
        $this->assertDatabaseHas('service_bills', ['Ma' => $paidBill->Ma, 'Folio' => '2']);
    }

    /** Dòng 230: sửa mô tả bill đã thanh toán và dòng thanh toán (tất toán) trên Hóa đơn. */
    public function test_row_230_description_of_paid_bill_and_settlement_payment_can_be_edited(): void
    {
        $user = $this->createFolioUser();
        $booking = Booking::create([
            'booking_name' => 'GAL1', 'arrival_date' => '2026-08-09', 'departure_date' => '2026-08-11',
            'num_of_days' => 2, 'booking_date' => '2026-08-09', 'created_by' => $user->username,
        ]);
        $room = $this->makeRoom($booking, 'GAL1-104');
        PaymentMethod::firstOrCreate(['code' => 'BT'], ['name' => 'Bank transfer', 'payment_group' => 3]);
        $settlement = Payment::create([
            'booking_id' => $booking->id, 'booking_room_id' => $room->id, 'date' => '2026-08-12', 'open_time' => '15:42',
            'description' => 'Thanh toán -ddddd Bank transfer', 'amount' => 1200000, 'currency' => 'VND',
            'pack2' => 'DPR', 'pack4' => 'PY', 'folio_id' => 3, 'payment_id' => 5, 'payment_method_id' => 'BT',
            'status' => Payment::STATUS_PAID, 'edit_flag' => 0,
        ]);
        $bill = $this->makeBill('Dịch vụ phòng nghỉ - Phòng 104');
        $bill->update(['ServiceId' => 'RM', 'DepartmentId' => 'FO', 'RentalRoomId2' => $room->id, 'PaymentId' => 5, 'Status' => 2]);

        $this->actingAs($user)
            ->putJson("/api/payments/{$settlement->id}", ['description' => 'Thanh toán chuyển khoản'])
            ->assertSuccessful();
        $this->assertDatabaseHas('payments', ['id' => $settlement->id, 'description' => 'Thanh toán chuyển khoản', 'amount' => 1200000]);

        $this->actingAs($user)
            ->patchJson("/api/service-bills/{$bill->Ma}/description", ['description' => 'Tiền phòng 104'])
            ->assertSuccessful();
        $this->assertDatabaseHas('service_bills', ['Ma' => $bill->Ma, 'DescriptionServive' => 'Tiền phòng 104']);
        // MySQL thật: UpdatedHour varchar(5), UpdatedUser varchar(10) (SQLite test không chặn độ dài).
        $fresh = $bill->fresh();
        $this->assertLessThanOrEqual(5, mb_strlen((string) $fresh->UpdatedHour));
        $this->assertMatchesRegularExpression('/^\d{2}:\d{2}$/', (string) $fresh->UpdatedHour);
        $this->assertLessThanOrEqual(10, mb_strlen((string) $fresh->UpdatedUser));
    }

    public function test_folio_drag_rejects_a_service_from_another_room(): void
    {
        $user = $this->createFolioUser();
        $booking = Booking::create([
            'booking_name' => 'GAL1', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07',
            'num_of_days' => 1, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);
        $sourceRoom = $this->makeRoom($booking, 'GAL1-105');
        $otherService = $this->makeService($this->makeRoom($booking, 'GAL1-106'), $this->makeBill('Dịch vụ khác')->Ma);

        $this->actingAs($user)
            ->patchJson("/api/booking-rooms/{$sourceRoom->id}/services/folio", [
                'service_ids' => [$otherService->id], 'folio' => 2,
            ])
            ->assertStatus(422);

        $this->assertDatabaseHas('booking_room_services', ['id' => $otherService->id, 'folio' => 1]);
    }

    /** Dòng 476 (note 28/11): bill đã thanh toán vẫn kéo chuyển folio được (chia folio để in bill). */
    public function test_row476_paid_service_can_move_to_another_folio(): void
    {
        $user = $this->createFolioUser();
        $booking = Booking::create([
            'booking_name' => 'GAL1', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07',
            'num_of_days' => 1, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);
        $room = $this->makeRoom($booking, 'GAL1-105');
        $paidBill = $this->makeBill('Dịch vụ đã thanh toán');
        $paidBill->update(['PaymentId' => 211, 'Status' => 2, 'RentalRoomId2' => $room->id]);
        $paidService = $this->makeService($room, $paidBill->Ma);

        $this->actingAs($user)
            ->patchJson("/api/booking-rooms/{$room->id}/services/folio", [
                'service_ids' => [$paidService->id], 'folio' => 2,
            ])
            ->assertSuccessful();

        $this->assertDatabaseHas('booking_room_services', ['id' => $paidService->id, 'folio' => 2]);
        $this->assertDatabaseHas('service_bills', ['Ma' => $paidBill->Ma, 'Folio' => '2', 'PaymentId' => 211, 'Status' => 2]);
    }

    /** Dòng 476: đổi folio theo mã bill thì dòng mirror (booking_room_services) cùng bill trong phòng cũng đổi theo. */
    public function test_row476_folio_move_by_bill_id_syncs_mirror_rows_of_the_room(): void
    {
        $user = $this->createFolioUser();
        $booking = Booking::create([
            'booking_name' => 'GAL1', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07',
            'num_of_days' => 1, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);
        $room = $this->makeRoom($booking, 'GAL1-1312');
        $bill = $this->makeBill('Minibar (R_1412=>R_1312)');
        $bill->update(['RentalRoomId2' => $room->id, 'PaymentId' => 34, 'Status' => 2]);
        $mirror = $this->makeService($room, $bill->Ma);

        $this->actingAs($user)
            ->patchJson("/api/booking-rooms/{$room->id}/services/folio", ['service_bill_ids' => [$bill->Ma], 'folio' => 3])
            ->assertSuccessful();

        $this->assertDatabaseHas('service_bills', ['Ma' => $bill->Ma, 'Folio' => '3']);
        $this->assertDatabaseHas('booking_room_services', ['id' => $mirror->id, 'folio' => 3]);
    }

    public function test_row476_deleted_bill_still_cannot_move_folio(): void
    {
        $user = $this->createFolioUser();
        $booking = Booking::create([
            'booking_name' => 'GAL1', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07',
            'num_of_days' => 1, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);
        $room = $this->makeRoom($booking, 'GAL1-105');
        $deletedBill = $this->makeBill('Dịch vụ đã xóa');
        $deletedBill->update(['Edit' => 1, 'Status' => 3, 'RentalRoomId2' => $room->id]);
        $service = $this->makeService($room, $deletedBill->Ma);

        $this->actingAs($user)
            ->patchJson("/api/booking-rooms/{$room->id}/services/folio", [
                'service_ids' => [$service->id], 'folio' => 2,
            ])
            ->assertStatus(422);

        $this->assertDatabaseHas('service_bills', ['Ma' => $deletedBill->Ma, 'Folio' => '1']);
    }

    public function test_row476_paid_housekeeping_bill_can_move_to_another_folio(): void
    {
        $user = $this->createFolioUser();
        $booking = Booking::create([
            'booking_name' => 'GAL1', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07',
            'num_of_days' => 1, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);
        $room = $this->makeRoom($booking, 'GAL1-105');
        $bill = $this->makeBill('Paid housekeeping service');
        $bill->update(['RentalRoomId2' => $room->id]);
        $service = $this->makeService($room, $bill->Ma);
        HousekeepingServiceBill::create([
            'BillServiceId' => $bill->Ma, 'Status' => 2, 'Outlet' => 'MB', 'Department' => 'HK', 'Currency' => 'VND',
        ]);

        $this->actingAs($user)
            ->patchJson("/api/booking-rooms/{$room->id}/services/folio", [
                'service_ids' => [$service->id], 'folio' => 2,
            ])
            ->assertSuccessful();

        $this->assertDatabaseHas('booking_room_services', ['id' => $service->id, 'folio' => 2]);
        $this->assertDatabaseHas('service_bills', ['Ma' => $bill->Ma, 'Folio' => '2']);
    }

    /** Dòng 476: dòng thanh toán đã chốt (settlement) cũng đổi folio được. */
    public function test_row476_settled_payment_can_move_to_another_folio(): void
    {
        $user = $this->createFolioUser();
        $booking = Booking::create([
            'booking_name' => 'GAL1', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07',
            'num_of_days' => 1, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);
        $room = $this->makeRoom($booking, 'GAL1-105');
        $settled = Payment::create([
            'booking_id' => $booking->id, 'booking_room_id' => $room->id, 'date' => '2026-08-06', 'amount' => 400000,
            'pack2' => 'DPR', 'pack4' => 'PY', 'folio_id' => 2, 'payment_id' => 34, 'payment_method_id' => 'CA',
            'status' => Payment::STATUS_PAID, 'edit_flag' => 0,
        ]);
        $deleted = Payment::create([
            'booking_id' => $booking->id, 'booking_room_id' => $room->id, 'date' => '2026-08-06', 'amount' => 100000,
            'pack2' => 'DPR', 'pack4' => 'PY', 'folio_id' => 2, 'payment_id' => 35, 'payment_method_id' => 'CA',
            'status' => Payment::STATUS_DELETED, 'edit_flag' => 1,
        ]);

        $this->actingAs($user)->patchJson("/api/payments/{$settled->id}/folio", ['folio_id' => 3])->assertSuccessful();
        $this->assertSame(3, (int) $settled->fresh()->folio_id);
        $this->assertSame(34, (int) $settled->fresh()->payment_id);

        $this->actingAs($user)->patchJson("/api/payments/{$deleted->id}/folio", ['folio_id' => 3])->assertStatus(422);
        $this->assertSame(2, (int) $deleted->fresh()->folio_id);
    }

    public function test_front_desk_deposit_uses_dpr_without_advance_payment_code(): void
    {
        $user = $this->createFolioUser();
        $booking = Booking::create([
            'booking_name' => 'GAL1', 'arrival_date' => now()->toDateString(), 'departure_date' => now()->addDay()->toDateString(),
            'num_of_days' => 1, 'booking_date' => now()->toDateString(), 'created_by' => $user->username,
        ]);
        PaymentMethod::create(['code' => 'CA', 'name' => 'Cash', 'payment_group' => 1]);

        $this->actingAs($user)
            ->postJson("/api/bookings/{$booking->id}/payments", [
                'date' => now()->toDateString(), 'amount' => 500000, 'payment_method_id' => 'CA',
                'description' => 'Deposit (Cash)', 'pack2' => Payment::PACK2_DEPOSIT,
            ])
            ->assertSuccessful();

        $this->assertDatabaseHas('payments', [
            'booking_id' => $booking->id, 'pack2' => Payment::PACK2_DEPOSIT, 'pack4' => null, 'amount' => 500000,
        ]);
    }

    public function test_front_desk_advance_payment_keeps_the_selected_folio(): void
    {
        $user = $this->createFolioUser();
        $booking = Booking::create([
            'booking_name' => 'GAL1', 'arrival_date' => now()->toDateString(), 'departure_date' => now()->addDay()->toDateString(),
            'num_of_days' => 1, 'booking_date' => now()->toDateString(), 'created_by' => $user->username,
        ]);
        PaymentMethod::create(['code' => 'CA', 'name' => 'Cash', 'payment_group' => 1]);

        $this->actingAs($user)
            ->postJson("/api/bookings/{$booking->id}/payments", [
                'date' => now()->toDateString(), 'amount' => 500000, 'payment_method_id' => 'CA',
                'description' => 'Advance Payment (Cash)', 'pack4' => Payment::PACK4_ADVANCE,
                'folio_id' => 3,
            ])
            ->assertSuccessful()
            ->assertJsonPath('message', 'Thanh toán trước thành công!');

        $this->assertDatabaseHas('payments', [
            'booking_id' => $booking->id, 'folio_id' => 3, 'pack4' => Payment::PACK4_ADVANCE,
            'pack2' => null, 'amount' => 500000,
        ]);
    }

    public function test_front_desk_advance_payment_is_rejected_without_shift_configuration(): void
    {
        Shift::query()->delete();
        $user = $this->createFolioUser();
        $booking = Booking::create([
            'booking_name' => 'GAL1', 'arrival_date' => now()->toDateString(), 'departure_date' => now()->addDay()->toDateString(),
            'num_of_days' => 1, 'booking_date' => now()->toDateString(), 'created_by' => $user->username,
        ]);
        PaymentMethod::create(['code' => 'CA', 'name' => 'Cash', 'payment_group' => 1]);

        $this->actingAs($user)
            ->postJson("/api/bookings/{$booking->id}/payments", [
                'date' => now()->toDateString(), 'open_time' => '10:00', 'shift_id' => '1',
                'amount' => 500000, 'payment_method_id' => 'CA', 'pack4' => Payment::PACK4_ADVANCE,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('shift_id');

        $this->assertDatabaseCount('payments', 0);
    }

    public function test_folio_drag_moves_multiple_unused_deposits_only(): void
    {
        $user = $this->createFolioUser();
        $booking = Booking::create([
            'booking_name' => 'GAL1', 'arrival_date' => now()->toDateString(), 'departure_date' => now()->addDay()->toDateString(),
            'num_of_days' => 1, 'booking_date' => now()->toDateString(), 'created_by' => $user->username,
        ]);
        $firstDeposit = Payment::create(['booking_id' => $booking->id, 'date' => now()->toDateString(), 'amount' => 100000, 'pack2' => 'DPR', 'folio_id' => 1, 'status' => 1, 'edit_flag' => 0]);
        $secondDeposit = Payment::create(['booking_id' => $booking->id, 'date' => now()->toDateString(), 'amount' => 200000, 'pack2' => 'DPR', 'folio_id' => 1, 'status' => 1, 'edit_flag' => 0]);
        $usedDeposit = Payment::create(['booking_id' => $booking->id, 'date' => now()->toDateString(), 'amount' => 300000, 'pack2' => 'DPR', 'folio_id' => 1, 'payment_id' => 211, 'status' => 2, 'edit_flag' => 0]);

        $this->actingAs($user)
            ->patchJson("/api/payments/{$firstDeposit->id}/folio", [
                'folio_id' => 2, 'payment_ids' => [$firstDeposit->id, $secondDeposit->id],
            ])
            ->assertSuccessful();

        $this->assertDatabaseHas('payments', ['id' => $firstDeposit->id, 'folio_id' => 2]);
        $this->assertDatabaseHas('payments', ['id' => $secondDeposit->id, 'folio_id' => 2]);
        $this->assertDatabaseHas('payments', ['id' => $usedDeposit->id, 'folio_id' => 1]);
    }

    /** Dòng 476 (note 28/11): cọc đã dùng thanh toán (dòng đã thanh toán) vẫn đổi folio được. */
    public function test_row476_used_deposit_can_move_to_another_folio(): void
    {
        $user = $this->createFolioUser();
        $booking = Booking::create([
            'booking_name' => 'GAL1', 'arrival_date' => now()->toDateString(), 'departure_date' => now()->addDay()->toDateString(),
            'num_of_days' => 1, 'booking_date' => now()->toDateString(), 'created_by' => $user->username,
        ]);
        $usedDeposit = Payment::create(['booking_id' => $booking->id, 'date' => now()->toDateString(), 'amount' => 300000, 'pack2' => 'DPR', 'folio_id' => 1, 'payment_id' => 211, 'status' => 2, 'edit_flag' => 0]);

        $this->actingAs($user)
            ->patchJson("/api/payments/{$usedDeposit->id}/folio", ['folio_id' => 2])
            ->assertSuccessful();

        $this->assertDatabaseHas('payments', ['id' => $usedDeposit->id, 'folio_id' => 2, 'payment_id' => 211]);
    }

    /** Dòng 456/536: chi tiết hóa đơn buồng phòng lấy đơn giá sản phẩm trên bill (giá lúc post), không phải giá trước thuế. */
    public function test_row536_housekeeping_bill_details_return_posted_unit_price(): void
    {
        $user = $this->createFolioUser();
        $bill = $this->makeBill('Minibar');
        $bill->update(['Amount' => 230000, 'Tax' => 10, 'ServiceCharge' => 5]);
        ServiceBillDetail::create([
            'BillServiceId' => $bill->Ma, 'Ma' => 1, 'DepartmentId' => 'HK', 'ServiceId' => 'MB',
            'DescriptionServive' => '7Up', 'OriginalRate' => 199134.20, 'Amount' => 230000,
        ]);
        $category = ProductCategory::create(['name' => 'Minibar', 'outlet' => 'MB']);
        // Giá cấu hình hiện tại đã đổi sau khi post (200,000), bill vẫn post 230,000.
        $product = Product::create(['product_category_id' => $category->id, 'name' => '7Up', 'price' => 200000]);
        $hkBill = HousekeepingServiceBill::create([
            'BillServiceId' => $bill->Ma, 'BillAmount' => 230000, 'Status' => 1, 'Outlet' => 'MB', 'Department' => 'HK', 'Currency' => 'VND',
        ]);
        \App\Models\HousekeepingServiceBillDetail::create([
            'BillId' => $hkBill->Ma, 'DetailId' => 1, 'MaProduct' => $product->id, 'Product' => '7Up', 'Rate' => 230000,
            'Quantity' => 1, 'TotalAmount' => 230000, 'DiscountAmount' => 0, 'IncreaseAmount' => 0, 'Deleted' => 0,
        ]);

        $line = $this->actingAs($user)->getJson("/api/service-bills/{$bill->Ma}/details")->assertOk()->json('data.0');

        $this->assertEquals(230000, (float) $line['product_unit_price']);
        $this->assertEquals(230000, (float) $line['Amount']);
    }

    public function test_service_bill_details_endpoint_returns_all_invoice_lines(): void
    {
        $user = $this->createFolioUser();
        $bill = $this->makeBill('Minibar chuyá»ƒn phÃ²ng');
        ServiceBillDetail::create([
            'BillServiceId' => $bill->Ma, 'Ma' => 1, 'DepartmentId' => 'HK', 'ServiceId' => 'MB',
            'DescriptionServive' => 'NÆ°á»›c suá»‘i', 'OriginalRate' => 15000, 'Amount' => 30000,
        ]);
        ServiceBillDetail::create([
            'BillServiceId' => $bill->Ma, 'Ma' => 2, 'DepartmentId' => 'HK', 'ServiceId' => 'MB',
            'DescriptionServive' => 'Bia', 'OriginalRate' => 65000, 'Amount' => 65000,
        ]);

        $this->actingAs($user)
            ->getJson("/api/service-bills/{$bill->Ma}/details")
            ->assertSuccessful()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.DescriptionServive', 'NÆ°á»›c suá»‘i')
            ->assertJsonPath('data.1.DescriptionServive', 'Bia');
    }

    public function test_front_desk_service_bill_keeps_the_selected_secondary_guest(): void
    {
        $user = $this->createFolioUser();
        $booking = Booking::create([
            'booking_name' => 'GAL1', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07',
            'num_of_days' => 1, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);
        $room = $this->makeRoom($booking, 'GAL1-105');
        $roomForm = RoomForm::firstOrCreate(['name' => 'Test Form']);
        Room::create([
            'room_number' => '105',
            'room_form_id' => $roomForm->id,
            'room_class_id' => $room->room_class_id,
            'floor' => '1',
        ]);
        $room->update(['room_number' => '105']);
        $primary = Guest::create(['full_name' => 'Khach chinh']);
        $secondary = Guest::create(['full_name' => 'Khach phu']);
        BookingRoomGuest::create(['booking_room_id' => $room->id, 'guest_id' => $primary->id, 'is_primary' => true, 'status' => BookingRoomGuest::STATUS_CHECKED_IN]);
        BookingRoomGuest::create(['booking_room_id' => $room->id, 'guest_id' => $secondary->id, 'is_primary' => false, 'status' => BookingRoomGuest::STATUS_CHECKED_IN]);
        $department = Department::firstOrCreate(['code' => 'FO'], ['name' => 'Reception/ Lê Tân']);
        $service = HotelService::create([
            'code' => 'MB', 'name' => 'Minibar', 'unit' => 'Lan', 'price' => 100000,
            'service_charge' => 5, 'special_tax' => 2, 'tax' => 10, 'department_id' => $department->id,
        ]);
        $department->hotelServices()->attach($service->id, ['description' => 'Dịch vụ minibar']);

        $this->actingAs($user)
            ->postJson('/api/booking-room-services/post-fo-service-bill', [
                'booking_room_id' => $room->id, 'guest_id' => $secondary->id, 'date_from' => '2026-08-06',
                'date_to' => '2026-08-06', 'service_code' => 'MB', 'quantity' => 1, 'rate' => 100000,
                'folio' => 1, 'currency' => 'VND',
            ])
            ->assertSuccessful();

        $this->assertDatabaseHas('service_bills', [
            'RentalRoomId1' => $room->id, 'RentalRoomId2' => $room->id,
            'CustomerId1' => $secondary->id, 'CustomerId2' => $secondary->id,
            // Dòng 543: mô tả "Tên dịch vụ + số phòng"
            'DescriptionServive' => 'Minibar 105',
            'ServiceCharge' => 5, 'SpecialTax' => 2, 'Tax' => 10,
        ]);
        $bill = ServiceBill::where('RentalRoomId1', $room->id)->where('ServiceId', 'MB')->firstOrFail();
        $this->assertDatabaseHas('service_bill_details', [
            'BillServiceId' => $bill->Ma, 'ServiceCharge' => 5, 'SpecialTax' => 2, 'Tax' => 10,
        ]);
        // A direct posted bill does not require a pre-existing service setup mirror.
        $this->assertSame(1, ServiceBill::where('RentalRoomId1', $room->id)
            ->where('ServiceId', 'MB')->where('Edit', 0)->count());
        $this->assertEquals(100000, $bill->Amount);
    }

    public function test_front_desk_room_charge_keeps_the_selected_secondary_guest(): void
    {
        $user = $this->createFolioUser();
        $booking = Booking::create([
            'booking_name' => 'GAL1', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07',
            'num_of_days' => 1, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);
        $booking->update(['is_master_room_rate' => false]);
        $room = $this->makeRoom($booking, 'GAL1-106');
        $primary = Guest::create(['full_name' => 'Khach chinh']);
        $secondary = Guest::create(['full_name' => 'Khach phu']);
        BookingRoomGuest::create(['booking_room_id' => $room->id, 'guest_id' => $primary->id, 'is_primary' => true, 'status' => BookingRoomGuest::STATUS_CHECKED_IN]);
        BookingRoomGuest::create(['booking_room_id' => $room->id, 'guest_id' => $secondary->id, 'is_primary' => false, 'status' => BookingRoomGuest::STATUS_CHECKED_IN]);
        $department = Department::firstOrCreate(['code' => 'FO'], ['name' => 'Reception/ Lê Tân']);
        HotelService::create([
            'code' => 'RM', 'name' => 'Dịch vụ phòng nghỉ',
            'service_charge' => 6, 'special_tax' => 3, 'tax' => 9,
            'department_id' => $department->id,
        ]);

        $this->actingAs($user)
            ->postJson('/api/booking-room-services/post-room-charge', [
                'booking_room_id' => $room->id, 'guest_id' => $secondary->id, 'date_from' => '2026-08-06',
                'date_to' => '2026-08-06', 'mode' => 'surcharge', 'rate' => 100000, 'folio' => 1, 'currency' => 'VND',
            ])
            ->assertSuccessful();

        $this->assertDatabaseHas('service_bills', [
            'RentalRoomId1' => $room->id, 'RentalRoomId2' => $room->id,
            'CustomerId1' => $secondary->id, 'CustomerId2' => $secondary->id,
            'ServiceCharge' => 6, 'SpecialTax' => 3, 'Tax' => 9,
        ]);
        // Bổ sung tiền phòng lưu mã RM (không phải ER), is_room_night = 0, không tách ăn sáng.
        $this->assertSame(0, ServiceBill::where('RentalRoomId1', $room->id)->where('ServiceId', 'ER')->count());
        $surchargeBill = ServiceBill::where('RentalRoomId1', $room->id)->where('ServiceId', 'RM')->sole();
        $this->assertEquals(100000, $surchargeBill->Amount);
        $this->assertDatabaseHas('service_bill_details', [
            'BillServiceId' => $surchargeBill->Ma, 'ServiceId' => 'RM', 'ServiceCharge' => 6, 'SpecialTax' => 3, 'Tax' => 9,
        ]);
        $this->assertSame(1, ServiceBillDetail::where('BillServiceId', $surchargeBill->Ma)->count());
        $this->assertDatabaseHas('room_night_bills', ['bill_id' => $surchargeBill->Ma, 'is_room_night' => 0]);

        // Tiền phòng chuẩn (Tự động) vẫn được post, không bị bill bổ sung chặn lại.
        $this->actingAs($user)
            ->postJson('/api/booking-room-services/post-room-charge', [
                'booking_room_id' => $room->id, 'guest_id' => $secondary->id, 'date_from' => '2026-08-06',
                'date_to' => '2026-08-06', 'mode' => 'auto', 'folio' => 1, 'currency' => 'VND',
            ])
            ->assertSuccessful();
        $this->assertSame(2, ServiceBill::where('RentalRoomId1', $room->id)->where('ServiceId', 'RM')->where('Edit', 0)->count());
        $this->assertEquals(100000, $surchargeBill->fresh()->Amount);
        $this->assertSame([$surchargeBill->Ma], ServiceBill::where('RentalRoomId1', $room->id)->onlySupplementalRoomCharge()->pluck('Ma')->all());
    }

    public function test_front_desk_service_bill_accepts_a_negative_offset_rate(): void
    {
        $user = $this->createFolioUser();
        $booking = Booking::create([
            'booking_name' => 'GAL1', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07',
            'num_of_days' => 1, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);
        $room = $this->makeRoom($booking, 'GAL1-107');
        $guest = Guest::create(['full_name' => 'Khach can tru']);
        BookingRoomGuest::create(['booking_room_id' => $room->id, 'guest_id' => $guest->id, 'is_primary' => true, 'status' => BookingRoomGuest::STATUS_CHECKED_IN]);
        $department = Department::firstOrCreate(['code' => 'FO'], ['name' => 'Reception/ Lê Tân']);
        $service = HotelService::create(['code' => 'OT', 'name' => 'Other/Dịch Vụ Khác', 'price' => 0, 'department_id' => $department->id]);
        $department->hotelServices()->attach($service->id, ['description' => 'Other/Dịch Vụ Khác']);

        $this->actingAs($user)
            ->postJson('/api/booking-room-services/post-fo-service-bill', [
                'booking_room_id' => $room->id, 'guest_id' => $guest->id, 'date_from' => '2026-08-06',
                'date_to' => '2026-08-06', 'service_code' => 'OT', 'quantity' => 1, 'rate' => -50000,
                'folio' => 1, 'currency' => 'VND',
            ])
            ->assertSuccessful();

        $bill = ServiceBill::where('RentalRoomId1', $room->id)->where('ServiceId', 'OT')->sole();
        $this->assertEquals(-50000, $bill->Amount);
    }

    public function test_custom_room_charge_accepts_zero_and_negative_rates_but_requires_a_rate(): void
    {
        $user = $this->createFolioUser();
        $booking = Booking::create([
            'booking_name' => 'GAL1', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07',
            'num_of_days' => 1, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);
        $booking->update(['is_master_room_rate' => false]);
        $room = $this->makeRoom($booking, 'GAL1-108');
        $guest = Guest::create(['full_name' => 'Khach tien phong']);
        BookingRoomGuest::create(['booking_room_id' => $room->id, 'guest_id' => $guest->id, 'is_primary' => true, 'status' => BookingRoomGuest::STATUS_CHECKED_IN]);
        $department = Department::firstOrCreate(['code' => 'FO'], ['name' => 'Reception/ Lê Tân']);
        HotelService::create(['code' => 'RM', 'name' => 'Dịch vụ phòng nghỉ', 'department_id' => $department->id]);
        $payload = [
            'booking_room_id' => $room->id, 'guest_id' => $guest->id, 'date_from' => '2026-08-06',
            'date_to' => '2026-08-06', 'mode' => 'surcharge', 'folio' => 1, 'currency' => 'VND',
        ];

        $this->actingAs($user)->postJson('/api/booking-room-services/post-room-charge', $payload + ['rate' => 0])->assertSuccessful();
        $this->actingAs($user)->postJson('/api/booking-room-services/post-room-charge', $payload + ['rate' => -100000])->assertSuccessful();
        $this->actingAs($user)->postJson('/api/booking-room-services/post-room-charge', $payload)->assertStatus(422);

        $amounts = ServiceBill::where('RentalRoomId1', $room->id)->where('ServiceId', 'RM')->orderBy('Ma')->pluck('Amount')->map(fn ($amount) => (float) $amount)->all();
        $this->assertSame([0.0, -100000.0], $amounts);
    }

    public function test_room_charge_update_preserves_existing_room_owner_after_flag_is_enabled(): void
    {
        $user = $this->createFolioUser();
        $booking = Booking::create([
            'booking_name' => 'GAL1', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07',
            'num_of_days' => 1, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
            'is_master_room_rate' => false,
        ]);
        $room = $this->makeRoom($booking, 'GAL1-106A');
        $guest = Guest::create(['full_name' => 'Khach phong']);
        BookingRoomGuest::create([
            'booking_room_id' => $room->id, 'guest_id' => $guest->id,
            'is_primary' => true, 'status' => BookingRoomGuest::STATUS_CHECKED_IN,
        ]);
        $bill = ServiceBill::create([
            'Date' => '2026-08-06', 'OpenTime' => '08:00', 'Guest' => $guest->full_name,
            'DepartmentId' => 'FO', 'ServiceId' => 'RM', 'Amount' => 500000,
            'RegisterId1' => $booking->id, 'RentalRoomId1' => $room->id, 'CustomerId1' => $guest->id,
            'RegisterID2' => $booking->id, 'RentalRoomId2' => $room->id, 'CustomerId2' => $guest->id,
            'Edit' => 0, 'Status' => 1, 'Username' => $user->username,
        ]);
        $service = BookingRoomService::create([
            'booking_room_id' => $room->id, 'guest_id' => $guest->id, 'service_bill_id' => $bill->Ma,
            'service_code' => 'RM', 'service_date' => '2026-08-06', 'quantity' => 1,
            'rate' => 500000, 'folio' => 1, 'is_room' => 1, 'is_posted' => 1,
        ]);
        $booking->update(['is_master_room_rate' => true]);

        $this->actingAs($user)
            ->postJson('/api/booking-room-services/post-room-charge', [
                'booking_room_id' => $room->id, 'guest_id' => $guest->id,
                'date_from' => '2026-08-06', 'date_to' => '2026-08-06',
                'mode' => 'update', 'rate' => 550000, 'folio' => 1, 'currency' => 'VND',
            ])
            ->assertSuccessful();

        $this->assertDatabaseHas('service_bills', [
            'Ma' => $bill->Ma, 'Amount' => 550000,
            'RentalRoomId2' => $room->id, 'CustomerId2' => $guest->id,
        ]);
        $this->assertDatabaseHas('booking_room_services', [
            'id' => $service->id, 'service_bill_id' => $bill->Ma, 'is_room' => 1,
        ]);
        $this->assertSame(1, ServiceBill::where('ServiceId', 'RM')->count());
    }

    /**
     * Row 351: adjusting the price of a night whose bill already exists never
     * creates a second bill and leaves the existing bill's amount alone.
     */
    public function test_supplementary_room_charge_uses_existing_bill_update_path_without_creating_a_duplicate(): void
    {
        $user = $this->createFolioUser();
        $date = now()->toDateString();
        $booking = Booking::create([
            'booking_name' => 'RM supplementary path', 'arrival_date' => $date, 'departure_date' => now()->addDay()->toDateString(),
            'num_of_days' => 1, 'booking_date' => $date, 'created_by' => $user->username,
        ]);
        $room = $this->makeRoom($booking, 'RM-SUPPLEMENTARY-01');
        $bill = ServiceBill::create([
            'Date' => $date . ' 00:00:00', 'OpenTime' => '00:00', 'Guest' => 'Room Guest',
            'DepartmentId' => 'FO', 'ServiceId' => 'RM', 'DescriptionServive' => 'Dịch vụ phòng nghỉ',
            'Amount' => 500000, 'RegisterId1' => $booking->id, 'RentalRoomId1' => $room->id,
            'RegisterID2' => $booking->id, 'RentalRoomId2' => $room->id,
            'Edit' => 0, 'Status' => 1, 'Username' => $user->username,
        ]);
        BookingRoomService::create([
            'booking_room_id' => $room->id, 'service_bill_id' => $bill->Ma,
            'service_code' => 'RM', 'service_date' => $date, 'quantity' => 1,
            'rate' => 500000, 'folio' => 1, 'is_room' => 1, 'is_posted' => 1,
        ]);
        $this->assertSame(1, ServiceBill::where('ServiceId', 'RM')->whereDate('Date', $date)->count(), 'fixture RM bill count');

        $this->actingAs($user)
            ->postJson("/api/booking-rooms/{$room->id}/services", [
                'service_code' => 'RM', 'service_name' => 'Dịch vụ phòng nghỉ',
                'service_date' => $date, 'quantity' => 1, 'rate' => 550000, 'is_room' => 1,
            ])
            ->assertSuccessful()
            ->assertJsonMissing(['service_bill']);

        $roomBills = ServiceBill::where('ServiceId', 'RM')->whereDate('Date', $date)->get(['Ma', 'Amount', 'Status', 'Edit']);
        $this->assertSame(1, $roomBills->count(), 'after RM update: ' . $roomBills->toJson());
        $this->assertDatabaseHas('service_bills', ['Ma' => $bill->Ma, 'Amount' => 500000]);
        $this->assertSame(1, BookingRoomService::where('booking_room_id', $room->id)
            ->where('service_code', 'RM')->whereDate('service_date', $date)->where('is_posted', 1)->count());
        $this->assertSame(550000.0, (float) BookingRoomService::where('booking_room_id', $room->id)
            ->where('service_code', 'RM')->whereDate('service_date', $date)->where('is_posted', 0)->value('rate'));
    }

    public function test_front_desk_git_service_is_owned_by_master_while_preserving_source_room(): void
    {
        $user = $this->createFolioUser();
        $booking = Booking::create([
            'booking_name' => 'GAL1', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07',
            'num_of_days' => 1, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);
        $room = $this->makeRoom($booking, 'GAL1-107');
        $guest = Guest::create(['full_name' => 'Khach GIT']);
        BookingRoomGuest::create([
            'booking_room_id' => $room->id, 'guest_id' => $guest->id,
            'is_primary' => true, 'status' => BookingRoomGuest::STATUS_CHECKED_IN,
        ]);
        $department = Department::firstOrCreate(['code' => 'FO'], ['name' => 'Reception/ Lê Tân']);
        $department->hotelServices()->attach(HotelService::create(['code' => 'MB', 'name' => 'Minibar', 'unit' => 'Lan', 'price' => 100000, 'department_id' => $department->id])->id);

        $this->actingAs($user)
            ->postJson('/api/booking-room-services/post-fo-service-bill', [
                'booking_room_id' => $room->id, 'guest_id' => $guest->id,
                'date_from' => '2026-08-06', 'date_to' => '2026-08-06',
                'service_code' => 'MB', 'quantity' => 1, 'rate' => 100000,
                'folio' => 1, 'is_room' => 0, 'currency' => 'VND',
            ])
            ->assertSuccessful();

        $this->assertDatabaseHas('service_bills', [
            'RegisterId1' => $booking->id, 'RentalRoomId1' => $room->id, 'CustomerId1' => $guest->id,
            'RegisterID2' => $booking->id, 'RentalRoomId2' => null, 'CustomerId2' => null,
        ]);
        $masterBill = ServiceBill::where('RegisterId1', $booking->id)->where('ServiceId', 'MB')->sole();
        $this->assertEquals(100000, $masterBill->Amount);
        $this->assertDatabaseHas('service_bill_details', ['BillServiceId' => $masterBill->Ma, 'Amount' => 100000]);
    }

    public function test_master_auto_room_charge_posts_only_inhouse_rooms_with_assigned_room_numbers(): void
    {
        $user = $this->createFolioUser();
        $booking = Booking::create([
            'booking_name' => 'GAL1', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07',
            'num_of_days' => 1, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);
        $booking->update(['is_master_room_rate' => true]);
        $inhouseRoom = $this->makeRoom($booking, 'GAL1-101');
        $reservedRoom = $this->makeRoom($booking, 'GAL1-102');
        $unassignedRoom = $this->makeRoom($booking, 'GAL1-UNASSIGNED');
        $roomForm = RoomForm::firstOrCreate(['name' => 'Test Form']);
        Room::create([
            'room_number' => '101',
            'room_form_id' => $roomForm->id,
            'room_class_id' => $inhouseRoom->room_class_id,
            'floor' => '1',
        ]);
        Room::create([
            'room_number' => '102',
            'room_form_id' => $roomForm->id,
            'room_class_id' => $reservedRoom->room_class_id,
            'floor' => '1',
        ]);
        BookingRoom::withoutEvents(function () use ($inhouseRoom, $reservedRoom, $unassignedRoom) {
            $inhouseRoom->update(['room_number' => '101', 'status' => BookingRoom::STATUS_CHECKED_IN, 'rate' => 500000]);
            $reservedRoom->update(['room_number' => '102', 'status' => BookingRoom::STATUS_BOOKED, 'rate' => 500000]);
            $unassignedRoom->update(['status' => BookingRoom::STATUS_CHECKED_IN, 'rate' => 500000]);
        });
        // Dòng 543 (note 01/12): bill tự động chuyển về master, Guest = tên khách phát sinh của mã phòng thuê 1.
        $roomGuest = Guest::create(['full_name' => 'Khach phong 101']);
        BookingRoomGuest::create(['booking_room_id' => $inhouseRoom->id, 'guest_id' => $roomGuest->id, 'is_primary' => true, 'status' => BookingRoomGuest::STATUS_CHECKED_IN]);
        $department = Department::firstOrCreate(['code' => 'FO'], ['name' => 'Reception/ Lê Tân']);
        HotelService::create([
            'code' => 'RM', 'name' => 'Dịch vụ phòng nghỉ',
            'service_charge' => 5, 'special_tax' => 1, 'tax' => 8,
            'department_id' => $department->id,
        ]);

        $this->actingAs($user)
            ->postJson('/api/booking-room-services/post-room-charge', [
                'booking_id' => $booking->id,
                'date_from' => '2026-08-06',
                'date_to' => '2026-08-06',
                'mode' => 'auto',
                'folio' => 1,
                'currency' => 'VND',
            ])
            ->assertSuccessful();

        $this->assertDatabaseHas('service_bills', [
            'RentalRoomId1' => $inhouseRoom->id,
            'CustomerId1' => $roomGuest->id,
            'Guest' => 'Khach phong 101',
            'RegisterID2' => $booking->id,
            'RentalRoomId2' => null,
            'CustomerId2' => null,
            'ServiceId' => 'RM',
            'ServiceCharge' => 5,
            'SpecialTax' => 1,
            'Tax' => 8,
            'Edit' => 0,
        ]);
        $this->assertDatabaseMissing('service_bills', ['RentalRoomId1' => $reservedRoom->id, 'ServiceId' => 'RM', 'Edit' => 0]);
        $this->assertDatabaseMissing('service_bills', ['RentalRoomId1' => $unassignedRoom->id, 'ServiceId' => 'RM', 'Edit' => 0]);
    }

    public function test_master_no_post_changes_do_not_overwrite_room_no_post_flags(): void
    {
        $user = $this->createFolioUser();
        $role = $user->roles()->firstOrFail();
        $permission = \App\Models\Permission::firstOrCreate(['code' => 'fo.booking.edit'], ['name' => 'fo.booking.edit', 'module' => 'FO']);
        $frontDeskView = \App\Models\Permission::firstOrCreate(['code' => 'fo.frontdesk.view'], ['name' => 'fo.frontdesk.view', 'module' => 'FO']);
        $role->permissions()->syncWithoutDetaching([$permission->id, $frontDeskView->id]);

        $booking = Booking::create([
            'booking_name' => 'No Post scope test', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07',
            'num_of_days' => 1, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);
        $blockedRoom = $this->makeRoom($booking, 'GAL1-NP-ROOM');
        $allowedRoom = $this->makeRoom($booking, 'GAL1-POST-ROOM');
        $blockedRoom->update(['no_post' => true]);

        $this->actingAs($user)
            ->patchJson("/api/bookings/{$booking->id}/no-post", ['no_post' => true])
            ->assertSuccessful();

        $this->assertDatabaseHas('bookings', ['id' => $booking->id, 'no_post' => true]);
        $this->assertDatabaseHas('booking_rooms', ['id' => $blockedRoom->id, 'no_post' => true]);
        $this->assertDatabaseHas('booking_rooms', ['id' => $allowedRoom->id, 'no_post' => false]);

        $this->actingAs($user)
            ->patchJson("/api/bookings/{$booking->id}/no-post", ['no_post' => false])
            ->assertSuccessful();

        $this->assertDatabaseHas('booking_rooms', ['id' => $blockedRoom->id, 'no_post' => true]);
        $this->assertDatabaseHas('booking_rooms', ['id' => $allowedRoom->id, 'no_post' => false]);
    }

    public function test_master_room_charge_skips_only_rooms_with_room_level_no_post(): void
    {
        $user = $this->createFolioUser();
        $booking = Booking::create([
            'booking_name' => 'Master room charge No Post test', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07',
            'num_of_days' => 1, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);
        $booking->update(['is_master_room_rate' => true]);
        $blockedRoom = $this->makeRoom($booking, 'GAL1-NP-201');
        $allowedRoom = $this->makeRoom($booking, 'GAL1-POST-202');
        $roomForm = RoomForm::firstOrCreate(['name' => 'Test Form']);
        foreach ([['201', $blockedRoom], ['202', $allowedRoom]] as [$number, $bookingRoom]) {
            Room::create([
                'room_number' => $number,
                'room_form_id' => $roomForm->id,
                'room_class_id' => $bookingRoom->room_class_id,
                'floor' => '1',
            ]);
        }
        BookingRoom::withoutEvents(function () use ($blockedRoom, $allowedRoom) {
            $blockedRoom->update(['room_number' => '201', 'status' => BookingRoom::STATUS_CHECKED_IN, 'rate' => 500000, 'no_post' => true]);
            $allowedRoom->update(['room_number' => '202', 'status' => BookingRoom::STATUS_CHECKED_IN, 'rate' => 500000]);
        });
        $department = Department::firstOrCreate(['code' => 'FO'], ['name' => 'Reception']);
        HotelService::create([
            'code' => 'RM', 'name' => 'Dịch vụ phòng nghỉ',
            'service_charge' => 5, 'special_tax' => 1, 'tax' => 8,
            'department_id' => $department->id,
        ]);

        $response = $this->actingAs($user)
            ->postJson('/api/booking-room-services/post-room-charge', [
                'booking_id' => $booking->id,
                'date_from' => '2026-08-06',
                'date_to' => '2026-08-06',
                'mode' => 'auto',
                'folio' => 1,
                'currency' => 'VND',
            ])
            ->assertSuccessful()
            ->assertJsonPath('skipped_no_post_rooms.0', '201');

        $this->assertStringContainsString('bỏ qua các phòng đang bật No Post: 201', $response->json('message'));
        $this->assertDatabaseHas('service_bills', [
            'RentalRoomId1' => $allowedRoom->id, 'ServiceId' => 'RM', 'Edit' => 0,
        ]);
        $this->assertDatabaseMissing('service_bills', [
            'RentalRoomId1' => $blockedRoom->id, 'ServiceId' => 'RM', 'Edit' => 0,
        ]);
    }

    public function test_room_charge_posts_pending_booking_services_for_selected_dates_once(): void
    {
        $user = $this->createFolioUser();
        $user->update(['name' => 'Test User', 'employee_code' => 'NV001']);
        SystemDateRoll::create([
            'system_date' => '2026-08-06', 'actual_date' => now(), 'shift' => '1', 'username' => $user->username,
        ]);
        $booking = Booking::create([
            'booking_name' => 'GAL1', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-08',
            'num_of_days' => 2, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);
        $booking->update(['is_master_room_rate' => false]);
        $room = $this->makeRoom($booking, 'GAL1-109');
        $room->update(['departure_date' => '2026-08-08', 'rate' => 500000]);
        $guest = Guest::create(['full_name' => 'Khach chinh']);
        BookingRoomGuest::create([
            'booking_room_id' => $room->id, 'guest_id' => $guest->id,
            'is_primary' => true, 'status' => BookingRoomGuest::STATUS_CHECKED_IN,
        ]);
        $department = Department::firstOrCreate(['code' => 'FO'], ['name' => 'Reception']);
        $minibar = HotelService::create(['code' => 'MB', 'name' => 'Minibar', 'price' => 100000, 'department_id' => $department->id]);
        $childBreakfast = HotelService::create(['code' => 'BD', 'name' => 'Child breakfast surcharge', 'price' => 80000, 'department_id' => $department->id]);
        $breakfast = HotelService::create(['code' => 'BF', 'name' => 'Breakfast', 'price' => 50000, 'department_id' => $department->id]);
        $department->hotelServices()->attach([
            $minibar->id => ['description' => 'Minibar'],
            $childBreakfast->id => ['description' => 'Phụ thu ăn sáng trẻ em'],
            $breakfast->id => ['description' => 'Ăn sáng'],
        ]);
        $fitService = BookingRoomService::create([
            'booking_room_id' => $room->id, 'service_code' => 'MB', 'service_name' => 'Minibar',
            'service_date' => '2026-08-06', 'quantity' => 2, 'rate' => 100000, 'folio' => 2,
            'is_room' => 1, 'is_posted' => 0,
        ]);
        $gitService = BookingRoomService::create([
            'booking_room_id' => $room->id, 'service_code' => 'BD', 'service_name' => 'Child breakfast surcharge',
            'service_date' => '2026-08-06', 'quantity' => 1, 'rate' => 80000, 'folio' => 3,
            'is_room' => 0, 'is_posted' => 0, 'note' => 'Phụ thu ăn sáng trẻ em: Child 1',
        ]);
        $outsideRange = BookingRoomService::create([
            'booking_room_id' => $room->id, 'service_code' => 'BF', 'service_name' => 'Breakfast',
            'service_date' => '2026-08-07', 'quantity' => 1, 'rate' => 50000, 'folio' => 1,
            'is_room' => 1, 'is_posted' => 0,
        ]);

        $payload = [
            'booking_room_id' => $room->id, 'date_from' => '2026-08-06', 'date_to' => '2026-08-06',
            'mode' => 'auto', 'folio' => 1, 'currency' => 'VND',
        ];

        $this->actingAs($user)->postJson('/api/booking-room-services/post-room-charge', $payload)->assertSuccessful();
        $this->actingAs($user)->postJson('/api/booking-room-services/post-room-charge', $payload)->assertSuccessful();

        $fitService->refresh();
        $gitService->refresh();
        $outsideRange->refresh();

        $this->assertSame(1, (int) $fitService->is_posted);
        $this->assertNotNull($fitService->service_bill_id);
        $this->assertDatabaseHas('service_bills', [
            'Ma' => $fitService->service_bill_id, 'ServiceId' => 'MB', 'Amount' => 200000,
            'Folio' => '2', 'RentalRoomId2' => $room->id, 'CustomerId2' => $guest->id,
            'employee_code' => 'NV001', 'Ca' => '1',
        ]);
        $this->assertSame('Test User', ServiceBill::findOrFail($fitService->service_bill_id)->employeeOperator->name);
        $this->assertSame('NV001', $fitService->posted_by_employee_code);
        $this->assertSame(1, (int) $gitService->is_posted);
        $this->assertNotNull($gitService->service_bill_id);
        $this->assertDatabaseHas('service_bills', [
            'Ma' => $gitService->service_bill_id, 'ServiceId' => 'BD', 'Amount' => 80000,
            'Folio' => '3', 'RegisterID2' => $booking->id, 'RentalRoomId2' => null, 'CustomerId2' => null,
            'DescriptionServive' => 'Phụ thu ăn sáng trẻ em - Child 1',
        ]);
        $this->assertDatabaseHas('service_bill_details', [
            'BillServiceId' => $gitService->service_bill_id,
            'ServiceId' => 'BD',
            'DescriptionServive' => 'Phụ thu ăn sáng trẻ em - Child 1',
        ]);
        $this->assertSame(0, (int) $outsideRange->is_posted);
        $this->assertNull($outsideRange->service_bill_id);
        $this->assertSame(1, ServiceBill::where('ServiceId', 'MB')->count());
        $this->assertSame(1, ServiceBill::where('ServiceId', 'BD')->count());
        $this->actingAs($user)
            ->getJson('/api/bookings?with_billing=true')
            ->assertSuccessful()
            ->assertJsonFragment(['employee_code' => 'NV001', 'name' => 'Test User'])
            ->assertJsonFragment(['code' => 'MB', 'name' => 'Minibar']);
    }

    public function test_quick_transfer_from_master_keeps_the_negative_audit_line(): void
    {
        $user = $this->createFolioUser();
        $booking = Booking::create([
            'booking_name' => 'GAL1', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07',
            'num_of_days' => 1, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);
        $booking->update(['is_master_room_rate' => true]);
        $targetRoom = $this->makeRoom($booking, 'GAL1-108');
        $guest = Guest::create(['full_name' => 'Khach nhan']);
        BookingRoomGuest::create([
            'booking_room_id' => $targetRoom->id, 'guest_id' => $guest->id,
            'is_primary' => true, 'status' => BookingRoomGuest::STATUS_CHECKED_IN,
        ]);
        $sourceBill = $this->makeBill('Dich vu tai Master');
        $sourceBill->update([
            'ServiceId' => 'RM',
            'RegisterId1' => $booking->id,
            'RegisterID2' => $booking->id,
            'RentalRoomId2' => null,
            'CustomerId2' => null,
            'Amount' => 100000,
            'Quantity' => 1,
            'Status' => 1,
            'Edit' => 0,
        ]);

        $this->actingAs($user)
            ->postJson("/api/booking-rooms/{$targetRoom->id}/services/quick-transfer", [
                'bill_ids' => [$sourceBill->Ma],
                'target_guest_id' => $guest->id,
            ])
            ->assertSuccessful();

        $sourceBill->refresh();
        $positiveBill = ServiceBill::where('RentalRoomId2', $targetRoom->id)
            ->where('Edit', 0)
            ->where('Status', 1)
            ->firstOrFail();
        $negativeBill = ServiceBill::where('RegisterID2', $booking->id)
            ->where('Amount', -100000)
            ->where('Edit', 1)
            ->where('Status', 4)
            ->firstOrFail();

        $this->assertSame(1, (int) $sourceBill->Edit);
        $this->assertSame(4, (int) $sourceBill->Status);
        $this->assertTrue((bool) $booking->fresh()->is_master_room_rate);
        $this->assertSame((string) $positiveBill->Ma, (string) $negativeBill->Pack1);
        $this->assertSame((string) $guest->id, (string) $positiveBill->CustomerId2);
        $this->assertSame(1, (int) $positiveBill->Folio);
        $this->assertEquals(100000, $positiveBill->Amount);
        $this->assertEquals(-100000, $negativeBill->Amount);
        $this->assertEquals(100000, ServiceBill::where('RegisterId1', $booking->id)
            ->where('Edit', 0)->where('Status', 1)->sum('Amount'));
    }

    public function test_quick_transfer_candidates_group_by_bill_service_and_use_fo_description(): void
    {
        $user = $this->createFolioUser();
        $booking = Booking::create([
            'booking_name' => 'GAL1', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07',
            'num_of_days' => 1, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);
        $sourceRoom = $this->makeRoom($booking, 'GAL1-106');
        $targetRoom = $this->makeRoom($booking, 'GAL1-108');
        $department = Department::firstOrCreate(['code' => 'FO'], ['name' => 'Reception']);
        $childBreakfast = HotelService::create([
            'code' => 'BD', 'name' => 'Child breakfast', 'price' => 90000, 'department_id' => $department->id,
        ]);
        $extraBed = HotelService::create([
            'code' => 'EB', 'name' => 'Extra bed', 'price' => 200000, 'department_id' => $department->id,
        ]);
        $department->hotelServices()->attach([
            $childBreakfast->id => ['description' => 'Phụ thu ăn sáng trẻ em'],
            $extraBed->id => ['description' => 'Phụ thu thêm giường'],
        ]);

        $roomBill = ServiceBill::create([
            'Date' => '2026-08-06 00:00:00', 'OpenTime' => '08:00', 'Guest' => 'Guest 1',
            'DepartmentId' => 'FO', 'Outlet' => 'FO', 'ServiceId' => 'BD',
            'DescriptionServive' => 'Phụ thu ăn sáng trẻ em - Child 1',
            'RegisterID2' => $booking->id, 'RentalRoomId2' => $sourceRoom->id,
            'Amount' => 90000, 'Status' => 1, 'Edit' => 0, 'Username' => 'test',
        ]);
        BookingRoomService::create([
            'booking_room_id' => $sourceRoom->id, 'service_bill_id' => $roomBill->Ma,
            'service_code' => 'WRONG_SOURCE_CODE', 'service_date' => '2026-08-06',
            'quantity' => 1, 'rate' => 90000, 'folio' => 1,
        ]);
        ServiceBill::create([
            'Date' => '2026-08-06 00:00:00', 'OpenTime' => '09:00', 'Guest' => 'Master',
            'DepartmentId' => 'FO', 'Outlet' => 'FO', 'ServiceId' => 'EB',
            'DescriptionServive' => 'Phụ thu thêm giường - Phòng 106',
            'RegisterID2' => $booking->id, 'RentalRoomId2' => null,
            'Amount' => 200000, 'Status' => 1, 'Edit' => 0, 'Username' => 'test',
        ]);

        $this->actingAs($user)
            ->getJson("/api/booking-rooms/{$targetRoom->id}/services/quick-transfer-candidates")
            ->assertSuccessful()
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment([
                'bill_id' => $roomBill->Ma,
                'category' => 'BD',
                'category_label' => 'Phụ thu ăn sáng trẻ em',
            ])
            ->assertJsonFragment([
                'category' => 'EB',
                'category_label' => 'Phụ thu thêm giường',
            ])
            ->assertJsonMissing(['category' => 'FO']);
    }

    public function test_quick_transfer_candidates_include_checkout_bill_without_booking_room_service_mirror(): void
    {
        $user = $this->createFolioUser();
        $booking = Booking::create([
            'booking_name' => 'DIRECT-BILL', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-08',
            'num_of_days' => 2, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);
        $sourceRoom = $this->makeRoom($booking, 'DIRECT-201');
        $targetRoom = $this->makeRoom($booking, 'DIRECT-205');

        $sourceBill = ServiceBill::create([
            'Date' => '2026-08-06 00:00:00', 'OpenTime' => '10:00', 'Guest' => 'Guest source',
            'DepartmentId' => 'FO', 'Outlet' => 'FO', 'ServiceId' => 'LA',
            'DescriptionServive' => 'Giặt ủi',
            'RegisterID2' => $booking->id, 'RentalRoomId2' => $sourceRoom->id,
            'Amount' => 17250, 'Status' => 1, 'Edit' => 0, 'Username' => 'test',
        ]);
        $targetBill = ServiceBill::create([
            'Date' => '2026-08-06 00:00:00', 'OpenTime' => '10:05', 'Guest' => 'Guest target',
            'DepartmentId' => 'FO', 'Outlet' => 'FO', 'ServiceId' => 'BR',
            'DescriptionServive' => 'Hàng đền bù',
            'RegisterID2' => $booking->id, 'RentalRoomId2' => $targetRoom->id,
            'Amount' => 230000, 'Status' => 1, 'Edit' => 0, 'Username' => 'test',
        ]);

        $this->actingAs($user)
            ->getJson("/api/booking-rooms/{$targetRoom->id}/services/quick-transfer-candidates")
            ->assertSuccessful()
            ->assertJsonFragment([
                'bill_id' => $sourceBill->Ma,
                'source_room_id' => $sourceRoom->id,
                'description' => 'Giặt ủi',
            ])
            ->assertJsonMissing(['bill_id' => $targetBill->Ma]);

        $this->actingAs($user)
            ->postJson("/api/booking-rooms/{$targetRoom->id}/services/quick-transfer", [
                'bill_ids' => [$sourceBill->Ma],
            ])
            ->assertSuccessful();

        $sourceBill->refresh();
        $positiveBill = ServiceBill::where('RentalRoomId2', $targetRoom->id)
            ->where('ServiceId', 'LA')
            ->where('Edit', 0)
            ->where('Status', 1)
            ->firstOrFail();
        $this->assertSame(4, (int) $sourceBill->Status);
        $this->assertSame(1, (int) $sourceBill->Edit);
        $this->assertDatabaseHas('booking_room_services', [
            'booking_room_id' => $targetRoom->id,
            'service_bill_id' => $positiveBill->Ma,
            'service_code' => 'LA',
            'is_posted' => 1,
        ]);
    }

    public function test_fo_service_list_only_returns_services_assigned_to_fo(): void
    {
        $user = $this->createFolioUser();
        $fo = Department::firstOrCreate(['code' => 'FO'], ['name' => 'Reception']);
        $fb = Department::firstOrCreate(['code' => 'FB'], ['name' => 'Restaurant']);
        $foService = HotelService::create([
            'code' => 'FO-SVC', 'name' => 'Dich vu FO', 'price' => 100000, 'department_id' => $fo->id,
        ]);
        $fbService = HotelService::create([
            'code' => 'FB-SVC', 'name' => 'Dich vu FB', 'price' => 200000, 'department_id' => $fb->id,
        ]);
        $sharedService = HotelService::create([
            'code' => 'SHARED', 'name' => 'Dich vu dung chung', 'price' => 300000, 'department_id' => $fb->id,
        ]);
        $fo->hotelServices()->attach([$foService->id, $sharedService->id]);
        $fb->hotelServices()->attach([$fbService->id, $sharedService->id]);

        $this->actingAs($user)
            ->getJson('/api/booking-services/fo-list')
            ->assertSuccessful()
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment(['code' => 'FO-SVC'])
            ->assertJsonFragment(['code' => 'SHARED'])
            ->assertJsonMissing(['code' => 'FB-SVC']);
    }

    public function test_housekeeping_bill_uses_outlet_tax_profile_for_header_and_product_profiles_for_details(): void
    {
        $user = $this->createFolioUser();
        SystemDateRoll::create([
            'system_date' => '2026-08-06', 'actual_date' => now(), 'shift' => '1', 'username' => $user->username,
        ]);
        $booking = Booking::create([
            'booking_name' => 'GAL1', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07',
            'num_of_days' => 1, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);
        $room = $this->makeRoom($booking, 'GAL1-HK');
        HousekeepingOutlet::updateOrCreate(['code' => 'MB'], [
            'name' => 'Minibar', 'service_code' => 'MB', 'is_active' => true, 'show_in_add_service' => true,
            'default_service_charge_percent' => 7, 'default_special_tax_percent' => 4, 'default_tax_percent' => 11,
        ]);
        $category = ProductCategory::create(['name' => 'Minibar', 'outlet' => 'MB']);
        $product = Product::create([
            'product_category_id' => $category->id,
            'name' => 'Nước suối',
            'price' => 100000,
            'service_charge_percent' => 5,
            'special_tax_percent' => 2,
            'tax_percent' => 10,
            'open_key' => true,
        ]);
        $secondProduct = Product::create([
            'product_category_id' => $category->id,
            'name' => 'Bánh ngọt',
            'price' => 50000,
            'service_charge_percent' => 3,
            'special_tax_percent' => 0,
            'tax_percent' => 8,
            'open_key' => true,
        ]);

        $this->actingAs($user)
            ->postJson('/api/booking-room-services/post-housekeeping-bill', [
                'booking_room_id' => $room->id,
                'posting_source' => 'HK',
                'service_date' => '2026-08-06',
                'folio' => 1,
                'bills' => [[
                    'group' => 'MB',
                    'items' => [[
                        'id' => $product->id,
                        'name' => $product->name,
                        'qty' => 1,
                        'price' => 100000,
                        'original_rate' => 100000,
                        'net_price' => 100000,
                        'total_amount' => 100000,
                        'service_charge' => 0,
                        'special_tax' => 0,
                        'tax' => 0,
                    ], [
                        'id' => $secondProduct->id,
                        'name' => $secondProduct->name,
                        'qty' => 1,
                        'price' => 50000,
                        'original_rate' => 50000,
                        'net_price' => 50000,
                        'total_amount' => 50000,
                        'service_charge' => 0,
                        'special_tax' => 0,
                        'tax' => 0,
                    ]],
                ]],
            ])
            ->assertSuccessful();

        $bill = ServiceBill::where('RentalRoomId1', $room->id)->where('ServiceId', 'MB')->firstOrFail();
        $this->assertDatabaseHas('service_bills', [
            'Ma' => $bill->Ma, 'ServiceCharge' => 7, 'SpecialTax' => 4, 'Tax' => 11,
        ]);
        $this->assertDatabaseHas('service_bill_details', [
            'BillServiceId' => $bill->Ma, 'ServiceCharge' => 5, 'SpecialTax' => 2, 'Tax' => 10,
        ]);
        $this->assertDatabaseHas('housekeeping_service_bills', [
            'BillServiceId' => $bill->Ma, 'BillServicesCharge' => 7, 'BillSpecialTax' => 4, 'BillTax' => 11,
        ]);
        $hkBill = HousekeepingServiceBill::where('BillServiceId', $bill->Ma)->sole();
        $this->assertDatabaseHas('housekeeping_service_bill_details', [
            'BillId' => $hkBill->getKey(), 'MaProduct' => $product->id, 'Quantity' => 1,
        ]);
        $this->assertDatabaseHas('service_bill_details', [
            'BillServiceId' => $bill->Ma, 'ServiceCharge' => 3, 'SpecialTax' => 0, 'Tax' => 8,
        ]);
        $this->assertEquals(150000, $bill->Amount);
    }

    public function test_housekeeping_bill_falls_back_to_hotel_service_tax_profile_when_outlet_defaults_are_zero(): void
    {
        $user = $this->createFolioUser();
        SystemDateRoll::create([
            'system_date' => '2026-08-06', 'actual_date' => now(), 'shift' => '1', 'username' => $user->username,
        ]);
        $booking = Booking::create([
            'booking_name' => 'GAL-BR', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07',
            'num_of_days' => 1, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);
        $room = $this->makeRoom($booking, 'GAL-BR-101');
        HousekeepingOutlet::updateOrCreate(['code' => 'BR'], [
            'name' => 'Hàng đền bù', 'service_code' => 'BR', 'is_active' => true, 'show_in_add_service' => true,
            'default_service_charge_percent' => 0, 'default_special_tax_percent' => 0, 'default_tax_percent' => 0,
        ]);
        $hkDept = \App\Models\Department::firstOrCreate(['code' => 'HK'], ['name' => 'Housekeeping', 'is_active' => true]);
        \App\Models\HotelService::updateOrCreate(['code' => 'BR'], [
            'name' => 'Broken', 'department_id' => $hkDept->id, 'service_charge' => 5, 'special_tax' => 0, 'tax' => 8, 'is_active' => true,
        ]);
        $category = ProductCategory::create(['name' => 'Breakage', 'outlet' => 'BR']);
        $product = Product::create([
            'product_category_id' => $category->id,
            'name' => 'Ly thủy tinh',
            'price' => 100000,
            'service_charge_percent' => 5,
            'special_tax_percent' => 0,
            'tax_percent' => 8,
            'open_key' => true,
        ]);

        $this->actingAs($user)
            ->postJson('/api/booking-room-services/post-housekeeping-bill', [
                'booking_room_id' => $room->id,
                'posting_source' => 'HK',
                'service_date' => '2026-08-06',
                'folio' => 1,
                'bills' => [[
                    'group' => 'BR',
                    'items' => [[
                        'id' => $product->id,
                        'name' => $product->name,
                        'qty' => 1,
                        'price' => 100000,
                        'original_rate' => 100000,
                        'net_price' => 100000,
                        'total_amount' => 100000,
                    ]],
                ]],
            ])
            ->assertSuccessful();

        $bill = ServiceBill::where('RentalRoomId1', $room->id)->where('ServiceId', 'BR')->firstOrFail();
        $this->assertDatabaseHas('service_bills', [
            'Ma' => $bill->Ma, 'ServiceCharge' => 5, 'SpecialTax' => 0, 'Tax' => 8,
        ]);
        $this->assertDatabaseHas('housekeeping_service_bills', [
            'BillServiceId' => $bill->Ma, 'BillServicesCharge' => 5, 'BillSpecialTax' => 0, 'BillTax' => 8,
        ]);
    }

    public function test_housekeeping_bill_adjustment_without_product_id_preserves_bill_tax_profile_on_details(): void
    {
        $user = $this->createFolioUser();
        \App\Models\HotelConfig::updateOrCreate(['name' => 'RuleUserModifyRateBillService'], ['value' => 'folio_test']);
        SystemDateRoll::create([
            'system_date' => '2026-08-06', 'actual_date' => now(), 'shift' => '1', 'username' => $user->username,
        ]);
        $booking = Booking::create([
            'booking_name' => 'GAL-ADJ', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07',
            'num_of_days' => 1, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);
        $room = $this->makeRoom($booking, 'GAL-ADJ-101');
        HousekeepingOutlet::updateOrCreate(['code' => 'BR'], [
            'name' => 'Hàng đền bù', 'service_code' => 'BR', 'is_active' => true, 'show_in_add_service' => true,
            'default_service_charge_percent' => 5, 'default_special_tax_percent' => 0, 'default_tax_percent' => 8,
        ]);
        $existingBill = ServiceBill::create([
            'Date' => '2026-08-06 00:00:00', 'OpenTime' => '10:00', 'Guest' => 'Khách A',
            'DepartmentId' => 'HK', 'ServiceId' => 'BR', 'Outlet' => 'BR',
            'DescriptionServive' => 'Hàng đền bù', 'Quantity' => 1, 'Amount' => 113400,
            'ServiceCharge' => 5, 'SpecialTax' => 0, 'Tax' => 8,
            'Currency' => 'VND', 'Exchange' => 1, 'Edit' => 0, 'Folio' => '1', 'Status' => 1,
            'RegisterId1' => $booking->id, 'RentalRoomId1' => $room->id,
            'RegisterID2' => $booking->id, 'RentalRoomId2' => $room->id,
            'Username' => $user->username,
        ]);

        // Điều chỉnh từ Checkout gửi item tổng hợp id='adjustment-1' với tax=0, service_charge=0
        $this->actingAs($user)
            ->postJson('/api/booking-room-services/post-housekeeping-bill', [
                'booking_room_id' => $room->id,
                'service_bill_id' => $existingBill->Ma,
                'posting_source' => 'FO',
                'service_date' => '2026-08-06',
                'folio' => 1,
                'bills' => [[
                    'group' => 'BR',
                    'items' => [[
                        'id' => 'adjustment-1',
                        'name' => 'Ly thủy tinh vỡ',
                        'qty' => 1,
                        'price' => 226800,
                        'original_rate' => 226800,
                        'net_price' => 226800,
                        'total_amount' => 226800,
                        'service_charge' => 0,
                        'special_tax' => 0,
                        'tax' => 0,
                    ]],
                ]],
            ])
            ->assertSuccessful();

        $detail = ServiceBillDetail::where('BillServiceId', $existingBill->Ma)->sole();
        $this->assertEquals(5.0, (float) $detail->ServiceCharge);
        $this->assertEquals(8.0, (float) $detail->Tax);
        $this->assertEqualsWithDelta(10000.0, (float) $detail->ServiceChargeAmount, 0.5);
        $this->assertEqualsWithDelta(16800.0, (float) $detail->TaxAmount, 0.5);
    }

    public function test_housekeeping_bill_scans_all_items_for_non_zero_tax_when_outlet_and_service_are_zero(): void
    {
        $user = $this->createFolioUser();
        SystemDateRoll::create([
            'system_date' => '2026-08-06', 'actual_date' => now(), 'shift' => '1', 'username' => $user->username,
        ]);
        $booking = Booking::create([
            'booking_name' => 'GAL-AM', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07',
            'num_of_days' => 1, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);
        $room = $this->makeRoom($booking, 'GAL-AM-101');
        HousekeepingOutlet::updateOrCreate(['code' => 'AM'], [
            'name' => 'Amenity', 'service_code' => 'AM', 'is_active' => true, 'show_in_add_service' => true,
            'default_service_charge_percent' => 0, 'default_special_tax_percent' => 0, 'default_tax_percent' => 0,
        ]);
        $category = ProductCategory::create(['name' => 'Amenity', 'outlet' => 'Amenity']);
        $zeroProd = Product::create([
            'product_category_id' => $category->id, 'name' => 'Bàn chải miễn thuế', 'price' => 10000,
            'service_charge_percent' => 0, 'special_tax_percent' => 0, 'tax_percent' => 0, 'open_key' => true,
        ]);
        $taxedProd = Product::create([
            'product_category_id' => $category->id, 'name' => 'Dao cạo có thuế', 'price' => 50000,
            'service_charge_percent' => 5, 'special_tax_percent' => 0, 'tax_percent' => 10, 'open_key' => true,
        ]);

        $this->actingAs($user)
            ->postJson('/api/booking-room-services/post-housekeeping-bill', [
                'booking_room_id' => $room->id, 'posting_source' => 'HK', 'service_date' => '2026-08-06', 'folio' => 1,
                'bills' => [['group' => 'AM', 'items' => [
                    ['id' => $zeroProd->id, 'name' => $zeroProd->name, 'qty' => 1, 'price' => 10000, 'original_rate' => 10000, 'net_price' => 10000, 'total_amount' => 10000],
                    ['id' => $taxedProd->id, 'name' => $taxedProd->name, 'qty' => 1, 'price' => 50000, 'original_rate' => 50000, 'net_price' => 50000, 'total_amount' => 50000],
                ]]],
            ])
            ->assertSuccessful();

        $bill = ServiceBill::where('RentalRoomId1', $room->id)->where('ServiceId', 'AM')->sole();
        $this->assertEquals(5.0, (float) $bill->ServiceCharge);
        $this->assertEquals(10.0, (float) $bill->Tax);
    }

    public function test_housekeeping_bill_accepts_an_overridden_price_only_for_a_flexible_product(): void
    {
        $user = $this->createFolioUser();
        SystemDateRoll::create(['system_date' => '2026-08-06', 'actual_date' => now(), 'shift' => '1', 'username' => $user->username]);
        $booking = Booking::create([
            'booking_name' => 'GAL Flexible', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07',
            'num_of_days' => 1, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);
        $room = $this->makeRoom($booking, 'GAL-FLEX');
        HousekeepingOutlet::firstOrCreate(['code' => 'MB'], [
            'name' => 'Minibar', 'service_code' => 'MB', 'is_active' => true, 'show_in_add_service' => true,
        ]);
        $category = ProductCategory::create(['name' => 'Minibar', 'outlet' => 'MB']);
        $product = Product::create([
            'product_category_id' => $category->id, 'name' => 'Sản phẩm linh động', 'price' => 100000,
            'flexible_price' => true, 'open_key' => true,
        ]);

        $this->actingAs($user)
            ->postJson('/api/booking-room-services/post-housekeeping-bill', [
                'booking_room_id' => $room->id, 'posting_source' => 'HK', 'service_date' => '2026-08-06', 'folio' => 1,
                'bills' => [['group' => 'MB', 'items' => [[
                    'id' => $product->id, 'name' => $product->name, 'qty' => 1,
                    'price' => 125000, 'original_rate' => 125000, 'net_price' => 125000, 'total_amount' => 125000,
                    'service_charge' => 0, 'special_tax' => 0, 'tax' => 0,
                ]]]],
            ])
            ->assertSuccessful();

        $bill = ServiceBill::where('RentalRoomId1', $room->id)->where('ServiceId', 'MB')->sole();
        $this->assertSame(125000.0, (float) $bill->Amount);
        $this->assertDatabaseHas('housekeeping_service_bill_details', ['MaProduct' => $product->id, 'Rate' => 125000]);
    }

    public function test_housekeeping_bill_rejects_an_overridden_price_for_a_fixed_product(): void
    {
        $user = $this->createFolioUser();
        SystemDateRoll::create(['system_date' => '2026-08-06', 'actual_date' => now(), 'shift' => '1', 'username' => $user->username]);
        $booking = Booking::create([
            'booking_name' => 'GAL Fixed', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07',
            'num_of_days' => 1, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);
        $room = $this->makeRoom($booking, 'GAL-FIXED');
        HousekeepingOutlet::firstOrCreate(['code' => 'MB'], [
            'name' => 'Minibar', 'service_code' => 'MB', 'is_active' => true, 'show_in_add_service' => true,
        ]);
        $category = ProductCategory::create(['name' => 'Minibar', 'outlet' => 'MB']);
        $product = Product::create([
            'product_category_id' => $category->id, 'name' => 'Sản phẩm cố định', 'price' => 100000,
            'flexible_price' => false, 'open_key' => true,
        ]);

        $this->actingAs($user)
            ->postJson('/api/booking-room-services/post-housekeeping-bill', [
                'booking_room_id' => $room->id, 'posting_source' => 'HK', 'service_date' => '2026-08-06', 'folio' => 1,
                'bills' => [['group' => 'MB', 'items' => [[
                    'id' => $product->id, 'name' => $product->name, 'qty' => 1,
                    'price' => 125000, 'original_rate' => 125000, 'net_price' => 125000, 'total_amount' => 125000,
                    'service_charge' => 0, 'special_tax' => 0, 'tax' => 0,
                ]]]],
            ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Sản phẩm có giá cố định không được phép thay đổi đơn giá.');

        $this->assertDatabaseMissing('service_bills', ['RentalRoomId1' => $room->id, 'ServiceId' => 'MB']);
    }

    public function test_no_post_blocks_front_desk_fo_and_housekeeping_posting_with_consistent_warning(): void
    {
        $user = $this->createFolioUser();
        $booking = Booking::create([
            'booking_name' => 'No Post test', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07',
            'num_of_days' => 1, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);
        $room = $this->makeRoom($booking, 'GAL1-NP');
        $room->update(['no_post' => true]);
        $warning = 'Phòng đang ở trạng thái No Post. Vui lòng kiểm tra lại thông tin.';

        $this->actingAs($user)
            ->postJson('/api/booking-room-services/post-fo-service-bill', [
                'booking_room_id' => $room->id,
                'date_from' => '2026-08-06', 'date_to' => '2026-08-06',
                'service_code' => 'MB', 'quantity' => 1, 'rate' => 100000,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('message', $warning);

        $this->actingAs($user)
            ->postJson('/api/booking-room-services/post-housekeeping-bill', [
                'booking_room_id' => $room->id,
                'posting_source' => 'FO',
                'bills' => [['group' => 'MB', 'items' => [['code' => 'MB', 'qty' => 1, 'price' => 100000, 'tax' => 0]]]],
            ])
            ->assertUnprocessable()
            ->assertJsonPath('message', $warning);

        $this->assertDatabaseCount('service_bills', 0);
    }

    public function test_booking_no_post_blocks_room_service_housekeeping_room_charge_and_rate_adjustment(): void
    {
        $user = $this->createFolioUser();
        $this->allowRoomRateAdjustment();
        $booking = Booking::create([
            'booking_name' => 'Booking No Post test', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07',
            'num_of_days' => 1, 'booking_date' => '2026-08-06', 'created_by' => $user->username, 'no_post' => true,
        ]);
        $room = $this->makeRoom($booking, 'GAL1-BK-NP');
        $room->update(['status' => BookingRoom::STATUS_CHECKED_IN]);
        $warning = 'Phòng đang ở trạng thái No Post. Vui lòng kiểm tra lại thông tin.';

        $this->actingAs($user)
            ->postJson('/api/booking-room-services/post-fo-service-bill', [
                'booking_room_id' => $room->id,
                'date_from' => '2026-08-06', 'date_to' => '2026-08-06',
                'service_code' => 'MB', 'quantity' => 1, 'rate' => 100000,
            ])
            ->assertUnprocessable()->assertJsonPath('message', $warning);

        $this->actingAs($user)
            ->postJson('/api/booking-room-services/post-housekeeping-bill', [
                'booking_room_id' => $room->id,
                'bills' => [['group' => 'MB', 'items' => [['code' => 'MB', 'qty' => 1, 'price' => 100000, 'tax' => 0]]]],
            ])
            ->assertUnprocessable()->assertJsonPath('message', $warning);

        $this->actingAs($user)
            ->postJson('/api/booking-room-services/post-room-charge', [
                'booking_room_id' => $room->id,
                'date_from' => '2026-08-06', 'date_to' => '2026-08-06', 'mode' => 'auto',
            ])
            ->assertUnprocessable()->assertJsonPath('message', $warning);

        $this->actingAs($user)
            ->postJson("/api/bookings/{$booking->id}/adjust-room-rate", [
                'booking_room_id' => $room->id, 'service_date' => '2026-08-06',
                'rate' => 500000, 'reason' => 'No Post regression test',
            ])
            ->assertUnprocessable()->assertJsonPath('message', $warning);

        $this->assertDatabaseCount('service_bills', 0);
    }

    public function test_fo_service_bill_cannot_be_posted_before_room_arrival(): void
    {
        $user = $this->createFolioUser();
        $booking = Booking::create([
            'booking_name' => 'Date bound test', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07',
            'num_of_days' => 1, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);
        $room = $this->makeRoom($booking, 'GAL1-DATE');

        $this->actingAs($user)
            ->postJson('/api/booking-room-services/post-fo-service-bill', [
                'booking_room_id' => $room->id,
                'date_from' => '2026-08-05', 'date_to' => '2026-08-06',
                'service_code' => 'MB', 'quantity' => 1, 'rate' => 100000,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Ngày dịch vụ phải nằm trong thời gian lưu trú, từ ngày đến đến ngày đi.');

        $this->assertDatabaseCount('service_bills', 0);
    }

    public function test_fo_service_bill_allows_the_departure_date(): void
    {
        $user = $this->createFolioUser();
        $booking = Booking::create([
            'booking_name' => 'FO departure-date test', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07',
            'num_of_days' => 1, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);
        $room = $this->makeRoom($booking, 'GAL1-FO-DEPARTURE');
        $department = Department::firstOrCreate(['code' => 'FO'], ['name' => 'Reception']);
        $department->hotelServices()->attach(HotelService::create(['code' => 'MB', 'name' => 'Minibar', 'price' => 100000, 'department_id' => $department->id])->id);

        $this->actingAs($user)
            ->postJson('/api/booking-room-services/post-fo-service-bill', [
                'booking_room_id' => $room->id,
                'date_from' => '2026-08-07', 'date_to' => '2026-08-07',
                'service_code' => 'MB', 'quantity' => 1, 'rate' => 100000,
            ])
            ->assertSuccessful();

        $this->assertDatabaseHas('service_bills', [
            'RegisterId1' => $booking->id, 'RentalRoomId1' => $room->id, 'ServiceId' => 'MB', 'Date' => '2026-08-07 00:00:00',
        ]);
    }

    public function test_room_charge_is_limited_to_the_last_occupied_night(): void
    {
        $user = $this->createFolioUser();
        $booking = Booking::create([
            'booking_name' => 'Room night bound test', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-08',
            'num_of_days' => 2, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);
        $room = $this->makeRoom($booking, 'GAL1-RN');
        $room->update(['departure_date' => '2026-08-08']);

        $this->actingAs($user)
            ->postJson('/api/booking-room-services/post-room-charge', [
                'booking_room_id' => $room->id,
                'date_from' => '2026-08-07', 'date_to' => '2026-08-08',
                'mode' => 'auto', 'folio' => 1,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Ngày tiền phòng phải nằm từ ngày đến đến đêm cuối trước ngày đi.');

        $this->assertDatabaseCount('service_bills', 0);
    }

    public function test_late_checkin_room_charge_can_post_from_the_original_arrival_date(): void
    {
        $user = $this->createFolioUser();
        SystemDateRoll::create(['system_date' => '2026-08-07', 'actual_date' => now(), 'shift' => '1', 'username' => $user->username]);
        $booking = Booking::create([
            'booking_name' => 'Late checkin', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-09',
            'num_of_days' => 3, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);
        $room = $this->makeRoom($booking, 'GAL1-LATE');
        // Late check-in không charge: ngày đến dời từ 06/08 sang 07/08.
        $room->forceFill(['arrival_date' => '2026-08-07', 'departure_date' => '2026-08-09'])->saveQuietly();
        \App\Models\LateCheckin::create([
            'booking_room_id' => $room->id, 'late_checkin_date' => '2026-08-06', 'actual_arrival_date' => '2026-08-07',
            'late_checkin_time' => '23:00', 'reason' => 'NightAudit No Show One Day + No Charge', 'status' => 1,
            'username' => $user->username, 'shift' => '1',
        ]);
        $payload = ['booking_room_id' => $room->id, 'mode' => 'surcharge', 'rate' => 500000, 'folio' => 1];

        $this->actingAs($user)->postJson('/api/booking-room-services/post-room-charge', $payload + ['date_from' => '2026-08-06', 'date_to' => '2026-08-06'])
            ->assertSuccessful();
        // Được post trước cho tương lai đến đêm cuối trước ngày đi, không quá ngày đi.
        $this->actingAs($user)->postJson('/api/booking-room-services/post-room-charge', $payload + ['date_from' => '2026-08-08', 'date_to' => '2026-08-08'])
            ->assertSuccessful();
        $this->actingAs($user)->postJson('/api/booking-room-services/post-room-charge', $payload + ['date_from' => '2026-08-09', 'date_to' => '2026-08-09'])
            ->assertUnprocessable();

        $this->assertEqualsCanonicalizing(['2026-08-06', '2026-08-08'], ServiceBill::where('RentalRoomId1', $room->id)
            ->pluck('Date')->map(fn ($date) => substr((string) $date, 0, 10))->all());
    }

    public function test_room_charge_and_service_can_post_on_the_system_date_outside_the_stay(): void
    {
        $user = $this->createFolioUser();
        SystemDateRoll::create(['system_date' => '2026-08-10', 'actual_date' => now(), 'shift' => '1', 'username' => $user->username]);
        $booking = Booking::create([
            'booking_name' => 'Post bu', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-08',
            'num_of_days' => 2, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);
        $room = $this->makeRoom($booking, 'GAL1-SYSDATE');
        $room->forceFill(['departure_date' => '2026-08-08'])->saveQuietly();
        $department = Department::firstOrCreate(['code' => 'FO'], ['name' => 'Reception']);
        $department->hotelServices()->attach(HotelService::create(['code' => 'MB', 'name' => 'Minibar', 'price' => 100000, 'department_id' => $department->id])->id);

        $roomPayload = ['booking_room_id' => $room->id, 'mode' => 'surcharge', 'rate' => 300000, 'folio' => 1];
        $this->actingAs($user)->postJson('/api/booking-room-services/post-room-charge', $roomPayload + ['date_from' => '2026-08-10', 'date_to' => '2026-08-10'])
            ->assertSuccessful();
        $this->actingAs($user)->postJson('/api/booking-room-services/post-room-charge', $roomPayload + ['date_from' => '2026-08-09', 'date_to' => '2026-08-09'])
            ->assertUnprocessable();

        $servicePayload = ['booking_room_id' => $room->id, 'service_code' => 'MB', 'quantity' => 1, 'rate' => 100000];
        $this->actingAs($user)->postJson('/api/booking-room-services/post-fo-service-bill', $servicePayload + ['date_from' => '2026-08-10', 'date_to' => '2026-08-10'])
            ->assertSuccessful();
        $this->actingAs($user)->postJson('/api/booking-room-services/post-fo-service-bill', $servicePayload + ['date_from' => '2026-08-09', 'date_to' => '2026-08-09'])
            ->assertUnprocessable();
    }

    public function test_fo_service_can_be_posted_ahead_until_the_departure_date(): void
    {
        $user = $this->createFolioUser();
        SystemDateRoll::create(['system_date' => '2026-08-06', 'actual_date' => now(), 'shift' => '1', 'username' => $user->username]);
        $booking = Booking::create([
            'booking_name' => 'Post truoc', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-09',
            'num_of_days' => 3, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);
        $room = $this->makeRoom($booking, 'GAL1-AHEAD');
        $room->forceFill(['departure_date' => '2026-08-09'])->saveQuietly();
        $department = Department::firstOrCreate(['code' => 'FO'], ['name' => 'Reception']);
        $department->hotelServices()->attach(HotelService::create(['code' => 'BF', 'name' => 'Breakfast', 'price' => 100000, 'department_id' => $department->id])->id);

        $this->actingAs($user)->postJson('/api/booking-room-services/post-fo-service-bill', [
            'booking_room_id' => $room->id, 'service_code' => 'BF', 'quantity' => 1, 'rate' => 100000,
            'date_from' => '2026-08-07', 'date_to' => '2026-08-09',
        ])->assertSuccessful();

        $this->assertSame(3, ServiceBill::where('RentalRoomId1', $room->id)->where('ServiceId', 'BF')->count());
    }

    public function test_fo_service_bill_keeps_the_description_entered_on_the_post_screen(): void
    {
        $user = $this->createFolioUser();
        SystemDateRoll::create(['system_date' => '2026-08-06', 'actual_date' => now(), 'shift' => '1', 'username' => $user->username]);
        $booking = Booking::create([
            'booking_name' => 'Mo ta post bill', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-08',
            'num_of_days' => 2, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);
        $room = $this->makeRoom($booking, 'GAL1-DESC');
        $room->forceFill(['departure_date' => '2026-08-08'])->saveQuietly();
        $department = Department::firstOrCreate(['code' => 'FO'], ['name' => 'Reception']);
        $department->hotelServices()->attach(HotelService::create(['code' => 'TO', 'name' => 'Tour/ Vé Tham Quan', 'price' => 0, 'department_id' => $department->id])->id, ['description' => 'Vé tham quan']);

        $payload = ['booking_room_id' => $room->id, 'service_code' => 'TO', 'quantity' => 1, 'rate' => 0, 'date_from' => '2026-08-06', 'date_to' => '2026-08-06'];
        $this->actingAs($user)->postJson('/api/booking-room-services/post-fo-service-bill', $payload + ['description' => '  Vé tham quan Bà Nà  '])
            ->assertSuccessful();
        $this->actingAs($user)->postJson('/api/booking-room-services/post-fo-service-bill', $payload + ['description' => ''])
            ->assertSuccessful();

        $bills = ServiceBill::where('RentalRoomId1', $room->id)->orderBy('Ma')->get();
        $this->assertSame('Vé tham quan Bà Nà', $bills[0]->DescriptionServive);
        $this->assertSame('Vé tham quan Bà Nà', ServiceBillDetail::where('BillServiceId', $bills[0]->Ma)->value('DescriptionServive'));
        // Bỏ trống mô tả thì vẫn dùng mô tả mặc định theo mã dịch vụ.
        // Dòng 543 (note 30/11): bỏ trống mô tả thì lấy hotel_services.name + số phòng
        $this->assertStringStartsWith('Tour/ Vé Tham Quan', $bills[1]->DescriptionServive);
        $this->assertNotSame('Vé tham quan Bà Nà', $bills[1]->DescriptionServive);
    }

    public function test_room_charge_keeps_the_description_entered_on_the_post_screen(): void
    {
        $user = $this->createFolioUser();
        SystemDateRoll::create(['system_date' => '2026-08-06', 'actual_date' => now(), 'shift' => '1', 'username' => $user->username]);
        $booking = Booking::create([
            'booking_name' => 'Mo ta tien phong', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-08',
            'num_of_days' => 2, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);
        $room = $this->makeRoom($booking, 'GAL1-RMDESC');
        $room->forceFill(['departure_date' => '2026-08-08'])->saveQuietly();

        $payload = ['booking_room_id' => $room->id, 'mode' => 'surcharge', 'rate' => 300000, 'folio' => 1];
        $this->actingAs($user)->postJson('/api/booking-room-services/post-room-charge', $payload + ['date_from' => '2026-08-06', 'date_to' => '2026-08-06', 'description' => 'Phụ thu nhận phòng sớm'])
            ->assertSuccessful();
        $this->actingAs($user)->postJson('/api/booking-room-services/post-room-charge', $payload + ['date_from' => '2026-08-07', 'date_to' => '2026-08-07', 'description' => ''])
            ->assertSuccessful();

        $this->assertSame('Phụ thu nhận phòng sớm', ServiceBill::where('RentalRoomId1', $room->id)->whereDate('Date', '2026-08-06')->value('DescriptionServive'));
        $this->assertNotSame('Phụ thu nhận phòng sớm', ServiceBill::where('RentalRoomId1', $room->id)->whereDate('Date', '2026-08-07')->value('DescriptionServive'));
    }

    public function test_task_477_deleting_an_old_day_setup_bill_lets_room_charge_repost_it(): void
    {
        $user = $this->createFolioUser();
        SystemDateRoll::create(['system_date' => '2026-08-08', 'actual_date' => now(), 'shift' => '1', 'username' => $user->username]);
        $booking = Booking::create([
            'booking_name' => 'Task 477', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-09',
            'num_of_days' => 3, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);
        $room = $this->makeRoom($booking, 'GAL1-477');
        $room->forceFill(['departure_date' => '2026-08-09'])->saveQuietly();
        $room = BookingRoom::where('booking_id', $booking->id)->firstOrFail();
        $department = Department::firstOrCreate(['code' => 'FO'], ['name' => 'Reception']);
        $department->hotelServices()->attach(HotelService::create(['code' => BookingRoomService::CODE_EXTRA_BED, 'name' => 'Extra Bed', 'price' => 200000, 'department_id' => $department->id])->id);
        BookingRoomService::create([
            'booking_room_id' => $room->id, 'service_code' => BookingRoomService::CODE_EXTRA_BED, 'service_name' => 'Extra Bed',
            'service_date' => '2026-08-06', 'quantity' => 1, 'rate' => 200000, 'total_amount' => 200000,
            'department' => 'FO', 'is_room' => 1, 'folio' => 1, 'is_posted' => 0,
        ]);
        $roomCharge = ['booking_room_id' => $room->id, 'mode' => 'update', 'rate' => 500000, 'folio' => 1, 'date_from' => '2026-08-06', 'date_to' => '2026-08-06'];
        $activeEb = fn () => ServiceBill::where('RentalRoomId1', $room->id)->where('ServiceId', BookingRoomService::CODE_EXTRA_BED)->where('Status', 1)->where('Edit', 0);

        $this->actingAs($user)->postJson('/api/booking-room-services/post-room-charge', $roomCharge)->assertSuccessful();
        $this->assertSame(1, $activeEb()->count());

        // Xóa toàn bộ dịch vụ ngày cũ (tiền phòng + EB) rồi post lại tiền phòng ngày đó.
        $this->actingAs($user)->postJson("/api/booking-rooms/{$room->id}/services/cancel", ['service_bill_ids' => $activeEb()->pluck('Ma')->all(), 'reason' => 'Post lại'])
            ->assertSuccessful();
        $roomBillIds = ServiceBill::where('RentalRoomId1', $room->id)->where('ServiceId', 'RM')->where('Status', 1)->where('Edit', 0)->pluck('Ma')->all();
        $this->actingAs($user)->postJson("/api/booking-rooms/master-{$booking->id}/services/cancel", ['service_bill_ids' => $roomBillIds, 'reason' => 'Post lại'])
            ->assertSuccessful();
        $this->assertSame(0, $activeEb()->count());

        $this->actingAs($user)->postJson('/api/booking-room-services/post-room-charge', $roomCharge)->assertSuccessful();
        $this->assertSame(1, $activeEb()->count());
        $this->assertEquals(200000, (float) $activeEb()->value('Amount'));
    }

    /**
     * Dòng 465: phòng có tiền phòng + phụ thu thêm người (EP) cài sẵn; post tiền phòng tự động rồi xóa hết bill,
     * post lại tiền phòng tự động phải post lại cả EP (không chỉ tiền phòng).
     */
    public function test_row465_auto_room_charge_reposts_setup_extra_services_after_bills_are_deleted(): void
    {
        $user = $this->createFolioUser();
        SystemDateRoll::create(['system_date' => '2026-08-06', 'actual_date' => now(), 'shift' => '1', 'username' => $user->username]);
        $booking = Booking::create([
            'booking_name' => 'Task 465', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07',
            'num_of_days' => 1, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);
        $room = $this->makeRoom($booking, 'GAL1-465');
        $room->forceFill(['status' => BookingRoom::STATUS_CHECKED_IN, 'rate' => 770000])->saveQuietly();
        $department = Department::firstOrCreate(['code' => 'FO'], ['name' => 'Reception']);
        $department->hotelServices()->attach(HotelService::create(['code' => 'EP', 'name' => 'Extra Person', 'price' => 350000, 'department_id' => $department->id])->id);
        $setupRows = [];
        foreach ([['RM', 770000], ['EP', 350000]] as [$code, $rate]) {
            $row = BookingRoomService::create([
                'booking_room_id' => $room->id, 'service_code' => $code, 'service_name' => $code,
                'service_date' => '2026-08-06', 'quantity' => 1, 'rate' => $rate, 'total_amount' => $rate,
                'department' => 'FO', 'is_room' => 1, 'folio' => 1, 'is_posted' => 0,
            ]);
            // Dòng cài ở màn đăng ký từ trước khi post.
            $row->forceFill(['created_at' => '2026-08-05 10:00:00'])->saveQuietly();
            $setupRows[$code] = $row;
        }
        $auto = ['booking_room_id' => $room->id, 'mode' => 'auto', 'folio' => 1, 'date_from' => '2026-08-06', 'date_to' => '2026-08-06'];
        $active = fn (string $code) => ServiceBill::where('RentalRoomId1', $room->id)->where('ServiceId', $code)->where('Status', 1)->where('Edit', 0);

        $first = $this->actingAs($user)->postJson('/api/booking-room-services/post-room-charge', $auto);
        $this->assertTrue($first->isSuccessful(), 'Post lần đầu: ' . $first->getContent());
        $this->assertSame(1, $active('EP')->count(), 'Lần post đầu phải có EP');

        // Xóa hết bill (bill ở phòng xóa tại phòng, bill đang ở Master xóa tại Master).
        $roomBills = ServiceBill::where('RentalRoomId1', $room->id)->where('Status', 1)->where('Edit', 0)->where('RentalRoomId2', $room->id)->pluck('Ma')->all();
        $masterBills = ServiceBill::where('RentalRoomId1', $room->id)->where('Status', 1)->where('Edit', 0)->whereNull('RentalRoomId2')->pluck('Ma')->all();
        if ($roomBills) {
            $cancel = $this->actingAs($user)->postJson("/api/booking-rooms/{$room->id}/services/cancel", ['service_bill_ids' => $roomBills, 'reason' => 'Post lại']);
            $this->assertTrue($cancel->isSuccessful(), 'Xóa bill phòng: ' . $cancel->getContent());
        }
        if ($masterBills) {
            $cancel = $this->actingAs($user)->postJson("/api/booking-rooms/master-{$booking->id}/services/cancel", ['service_bill_ids' => $masterBills, 'reason' => 'Post lại']);
            $this->assertTrue($cancel->isSuccessful(), 'Xóa bill Master: ' . $cancel->getContent());
        }
        $this->assertSame(0, $active('EP')->count());
        $this->assertDatabaseHas('booking_room_services', ['id' => $setupRows['EP']->id, 'service_bill_id' => null, 'is_posted' => 0]);

        $this->actingAs($user)->postJson('/api/booking-room-services/post-room-charge', $auto)->assertSuccessful();
        $this->assertSame(1, $active('RM')->count());
        $this->assertSame(1, $active('EP')->count(), 'Post lại tự động phải post lại cả EP');
    }

    /**
     * Dòng 465 (dữ liệu cũ trước 18/11): dòng cài sẵn EP vẫn trỏ service_bill_id tới bill đã xóa (is_posted = 1)
     * -> post tiền phòng tự động phải coi như chưa post và post lại EP, gắn mã bill mới.
     */
    public function test_row465_setup_row_still_linked_to_a_deleted_bill_is_reposted(): void
    {
        $user = $this->createFolioUser();
        SystemDateRoll::create(['system_date' => '2026-08-06', 'actual_date' => now(), 'shift' => '1', 'username' => $user->username]);
        $booking = Booking::create([
            'booking_name' => 'Task 465 legacy', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07',
            'num_of_days' => 1, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);
        $room = $this->makeRoom($booking, 'GAL1-465L');
        $room->forceFill(['status' => BookingRoom::STATUS_CHECKED_IN, 'rate' => 770000])->saveQuietly();
        $department = Department::firstOrCreate(['code' => 'FO'], ['name' => 'Reception']);
        $department->hotelServices()->attach(HotelService::create(['code' => 'EP', 'name' => 'Extra Person', 'price' => 350000, 'department_id' => $department->id])->id);
        BookingRoomService::create([
            'booking_room_id' => $room->id, 'service_code' => 'RM', 'service_name' => 'RM', 'service_date' => '2026-08-06',
            'quantity' => 1, 'rate' => 770000, 'total_amount' => 770000, 'department' => 'FO', 'is_room' => 1, 'folio' => 1, 'is_posted' => 0,
        ]);
        $deletedBill = $this->makeBill('Phụ thu thêm người (Correct : xóa)');
        $deletedBill->update(['ServiceId' => 'EP', 'Amount' => 350000, 'Edit' => 1, 'Status' => 3, 'RentalRoomId1' => $room->id, 'RentalRoomId2' => $room->id]);
        $ep = BookingRoomService::create([
            'booking_room_id' => $room->id, 'service_code' => 'EP', 'service_name' => 'Extra Person', 'service_date' => '2026-08-06',
            'quantity' => 1, 'rate' => 350000, 'total_amount' => 350000, 'department' => 'FO', 'is_room' => 1, 'folio' => 1,
            'is_posted' => 1, 'service_bill_id' => $deletedBill->Ma, 'service_bill_detail_no' => 1, 'posted_at' => '2026-08-05 09:00:00',
        ]);

        $this->actingAs($user)->postJson('/api/booking-room-services/post-room-charge', [
            'booking_room_id' => $room->id, 'mode' => 'auto', 'folio' => 1, 'date_from' => '2026-08-06', 'date_to' => '2026-08-06',
        ])->assertSuccessful();

        $newEp = ServiceBill::where('RentalRoomId1', $room->id)->where('ServiceId', 'EP')->where('Status', 1)->where('Edit', 0)->first();
        $this->assertNotNull($newEp, 'Phải post lại EP');
        $this->assertEquals(350000, (float) $newEp->Amount);
        $this->assertSame((int) $newEp->Ma, (int) $ep->fresh()->service_bill_id);
    }

    /** Dòng 459: các đường post bill ghi đồng nhất mã đăng ký / phòng / khách / công ty (1 và 2). */
    public function test_row459_every_posting_path_fills_registration_guest_and_company_links(): void
    {
        $user = $this->createFolioUser();
        SystemDateRoll::create(['system_date' => '2026-08-06', 'actual_date' => now(), 'shift' => '1', 'username' => $user->username]);
        $company = \App\Models\Company::create(['name' => 'Cong ty 459']);
        $booking = Booking::create([
            'booking_name' => 'Task 459', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07', 'company_id' => $company->id,
            'num_of_days' => 1, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);
        $room = $this->makeRoom($booking, 'GAL459-101');
        $room->forceFill(['status' => BookingRoom::STATUS_CHECKED_IN, 'rate' => 500000])->saveQuietly();
        $guest = Guest::create(['full_name' => 'Khach 459']);
        BookingRoomGuest::create(['booking_room_id' => $room->id, 'guest_id' => $guest->id, 'is_primary' => true, 'status' => BookingRoomGuest::STATUS_CHECKED_IN]);
        $department = Department::firstOrCreate(['code' => 'FO'], ['name' => 'Reception']);
        foreach ([['MS', 'Dịch vụ khác'], ['EP', 'Extra Person']] as [$code, $name]) {
            $department->hotelServices()->attach(HotelService::create(['code' => $code, 'name' => $name, 'price' => 100000, 'department_id' => $department->id])->id);
        }
        HousekeepingOutlet::firstOrCreate(['code' => 'MB'], ['name' => 'Minibar', 'service_code' => 'MB', 'is_active' => true, 'show_in_add_service' => true]);
        $product = Product::create(['product_category_id' => ProductCategory::create(['name' => 'Minibar', 'outlet' => 'MB'])->id, 'name' => 'Pepsi', 'price' => 20000]);
        BookingRoomService::create([
            'booking_room_id' => $room->id, 'service_code' => 'EP', 'service_name' => 'Extra Person', 'service_date' => '2026-08-06',
            'quantity' => 1, 'rate' => 100000, 'total_amount' => 100000, 'department' => 'FO', 'is_room' => 1, 'folio' => 1, 'is_posted' => 0,
        ]);

        // Hóa đơn: thêm dịch vụ FO, bill buồng phòng, tiền phòng tự động (kèm EP cài sẵn).
        $this->actingAs($user)->postJson('/api/booking-room-services/post-fo-service-bill', [
            'booking_room_id' => $room->id, 'date_from' => '2026-08-06', 'date_to' => '2026-08-06',
            'service_code' => 'MS', 'quantity' => 1, 'rate' => 100000, 'folio' => 1, 'currency' => 'VND',
        ])->assertSuccessful();
        $this->actingAs($user)->postJson('/api/booking-room-services/post-housekeeping-bill', [
            'booking_room_id' => $room->id, 'posting_source' => 'FO', 'service_date' => '2026-08-06', 'folio' => 1,
            'bills' => [['group' => 'MB', 'items' => [[
                'id' => $product->id, 'name' => 'Pepsi', 'qty' => 1, 'price' => 20000, 'original_rate' => 20000,
                'net_price' => 20000, 'total_amount' => 20000, 'service_charge' => 0, 'special_tax' => 0, 'tax' => 0,
            ]]]],
        ])->assertSuccessful();
        $this->actingAs($user)->postJson('/api/booking-room-services/post-room-charge', [
            'booking_room_id' => $room->id, 'mode' => 'auto', 'folio' => 1, 'date_from' => '2026-08-06', 'date_to' => '2026-08-06',
        ])->assertSuccessful();

        $roomBills = ServiceBill::where('RentalRoomId2', $room->id)->where('Edit', 0)->get();
        $this->assertGreaterThanOrEqual(3, $roomBills->count());
        foreach ($roomBills as $bill) {
            $label = "Bill {$bill->ServiceId} (Ma {$bill->Ma})";
            $this->assertSame((string) $booking->id, (string) $bill->RegisterId1, "$label thiếu RegisterId1");
            $this->assertSame((string) $booking->id, (string) $bill->RegisterID2, "$label thiếu RegisterID2");
            $this->assertSame((string) $room->id, (string) $bill->RentalRoomId1, "$label thiếu RentalRoomId1");
            $this->assertSame((string) $guest->id, (string) $bill->CustomerId1, "$label thiếu CustomerId1");
            $this->assertSame((string) $guest->id, (string) $bill->CustomerId2, "$label thiếu CustomerId2");
            $this->assertSame((string) $company->id, (string) $bill->CompanyId1, "$label thiếu CompanyId1");
            $this->assertSame((string) $company->id, (string) $bill->CompanyId2, "$label thiếu CompanyId2");
        }
    }

    /** Dòng 459: bill đang ở Master chỉ được bổ sung công ty, không gắn khách (vẫn là bill Master). */
    public function test_row459_master_bill_keeps_no_current_room_or_guest(): void
    {
        $company = \App\Models\Company::create(['name' => 'Cong ty 459M']);
        $booking = Booking::create([
            'booking_name' => 'Task 459M', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07', 'company_id' => $company->id,
            'num_of_days' => 1, 'booking_date' => '2026-08-06', 'created_by' => 'test',
        ]);
        $room = $this->makeRoom($booking, 'GAL459-M');
        BookingRoomGuest::create(['booking_room_id' => $room->id, 'guest_id' => Guest::create(['full_name' => 'Khach M'])->id, 'is_primary' => true, 'status' => BookingRoomGuest::STATUS_CHECKED_IN]);
        $bill = $this->makeBill('Dịch vụ phòng nghỉ (R_101=>BK)');
        $bill->update(['RegisterId1' => $booking->id, 'RentalRoomId1' => $room->id, 'RegisterID2' => $booking->id, 'RentalRoomId2' => null, 'CustomerId2' => null]);

        $fresh = $bill->fresh();
        $this->assertNull($fresh->RentalRoomId2);
        $this->assertNull($fresh->CustomerId2);
        $this->assertSame((string) $company->id, (string) $fresh->CompanyId2);
        $this->assertSame((string) $company->id, (string) $fresh->CompanyId1);
    }

    /**
     * Dòng 459: kéo chuyển bill RM chỉ nối thêm phần chuyển, giữ nguyên mô tả gốc
     * (vd "Dịch vụ phòng nghỉ 505 (R_505=>R_102) (R_102=>R_103)"); chạy lại tiền phòng của phòng gốc
     * không được ghi đè mô tả/số tiền của bill RM đã chuyển đi.
     */
    public function test_row459_transferred_room_charge_keeps_original_description(): void
    {
        $user = $this->createFolioUser();
        SystemDateRoll::create(['system_date' => '2026-08-06', 'actual_date' => now(), 'shift' => '1', 'username' => $user->username]);
        $booking = Booking::create([
            'booking_name' => 'Task 459 RM', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07', 'status' => Booking::STATUS_CHECKIN, 'is_master_room_rate' => 0,
            'num_of_days' => 1, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);
        $rooms = [];
        $form = RoomForm::firstOrCreate(['name' => 'Test Form']);
        foreach (['505', '102', '103'] as $number) {
            $r = $this->makeRoom($booking, "GAL459-{$number}");
            Room::create(['room_number' => $number, 'room_form_id' => $form->id, 'room_class_id' => $r->room_class_id, 'floor' => '1']);
            $r->forceFill(['room_number' => $number, 'status' => BookingRoom::STATUS_CHECKED_IN, 'rate' => 500000])->saveQuietly();
            $rooms[$number] = $r;
        }
        $auto = fn (BookingRoom $r) => ['booking_room_id' => $r->id, 'mode' => 'auto', 'folio' => 1, 'date_from' => '2026-08-06', 'date_to' => '2026-08-06'];
        $this->actingAs($user)->postJson('/api/booking-room-services/post-room-charge', $auto($rooms['505']))->assertSuccessful();
        $rm = ServiceBill::where('RentalRoomId1', $rooms['505']->id)->where('ServiceId', 'RM')->where('Edit', 0)->firstOrFail();
        $original = $rm->DescriptionServive;
        $this->assertStringContainsString('505', $original);

        $move = function (BookingRoom $from, BookingRoom $to) use ($user, $booking) {
            $bill = ServiceBill::where('RentalRoomId2', $from->id)->where('ServiceId', 'RM')->where('Edit', 0)->firstOrFail();
            $this->actingAs($user)->patchJson("/api/booking-rooms/{$from->id}/services/folio", [
                'service_bill_ids' => [$bill->Ma], 'target_booking_id' => $booking->id, 'target_room_id' => $to->id,
            ])->assertSuccessful();
        };
        $move($rooms['505'], $rooms['102']);
        $move($rooms['102'], $rooms['103']);

        $moved = ServiceBill::where('RentalRoomId2', $rooms['103']->id)->where('ServiceId', 'RM')->where('Edit', 0)->firstOrFail();
        $this->assertSame("{$original} (R_505=>R_102) (R_102=>R_103)", $moved->DescriptionServive);

        // Chạy lại tiền phòng phòng 505 cùng ngày: không ghi đè bill RM đã chuyển sang 103.
        $this->actingAs($user)->postJson('/api/booking-room-services/post-room-charge', $auto($rooms['505']))->assertSuccessful();
        $this->assertSame("{$original} (R_505=>R_102) (R_102=>R_103)", $moved->fresh()->DescriptionServive);
        $this->assertSame((string) $rooms['103']->id, (string) $moved->fresh()->RentalRoomId2);
    }

    /** Dòng 459: bill RM đang ở Master (GIT) kéo xuống phòng 102 giữ mô tả gốc của phòng 505, chỉ nối thêm (BK=>R). */
    public function test_row459_master_room_charge_moved_to_room_keeps_original_description(): void
    {
        $user = $this->createFolioUser();
        SystemDateRoll::create(['system_date' => '2026-08-06', 'actual_date' => now(), 'shift' => '1', 'username' => $user->username]);
        $booking = Booking::create([
            'booking_name' => 'Task 459 GIT', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07', 'status' => Booking::STATUS_CHECKIN, 'is_master_room_rate' => 1,
            'num_of_days' => 1, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);
        $form = RoomForm::firstOrCreate(['name' => 'Test Form']);
        $rooms = [];
        foreach (['505', '102'] as $number) {
            $r = $this->makeRoom($booking, "GALGIT-{$number}");
            Room::create(['room_number' => $number, 'room_form_id' => $form->id, 'room_class_id' => $r->room_class_id, 'floor' => '1']);
            $r->forceFill(['room_number' => $number, 'status' => BookingRoom::STATUS_CHECKED_IN, 'rate' => 500000])->saveQuietly();
            $rooms[$number] = $r;
        }
        $this->actingAs($user)->postJson('/api/booking-room-services/post-room-charge', [
            'booking_room_id' => $rooms['505']->id, 'mode' => 'auto', 'folio' => 1, 'date_from' => '2026-08-06', 'date_to' => '2026-08-06',
        ])->assertSuccessful();
        $masterRm = ServiceBill::where('RentalRoomId1', $rooms['505']->id)->where('ServiceId', 'RM')->where('Edit', 0)->whereNull('RentalRoomId2')->firstOrFail();
        $original = $masterRm->DescriptionServive;
        $this->assertStringContainsString('505', $original);

        // Đứng ở phòng 102, tập hợp/kéo bill RM của Master về phòng.
        $this->actingAs($user)->postJson("/api/booking-rooms/{$rooms['102']->id}/services/quick-transfer", ['bill_ids' => [$masterRm->Ma]])
            ->assertSuccessful();

        $moved = ServiceBill::where('RentalRoomId2', $rooms['102']->id)->where('ServiceId', 'RM')->where('Edit', 0)->firstOrFail();
        $this->assertSame("{$original} (BK_{$booking->id}=>R_102)", $moved->DescriptionServive);
    }

    public function test_master_room_charge_does_not_post_after_a_room_specific_departure(): void
    {
        $user = $this->createFolioUser();
        $booking = Booking::create([
            'booking_name' => 'Master room night bound test', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-08',
            'num_of_days' => 2, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);
        $room = $this->makeRoom($booking, 'GAL1-MASTER-RN');
        BookingRoom::withoutEvents(fn () => $room->update([
            'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07',
            'status' => BookingRoom::STATUS_CHECKED_IN,
        ]));

        $this->actingAs($user)
            ->postJson('/api/booking-room-services/post-room-charge', [
                'booking_id' => $booking->id,
                'date_from' => '2026-08-07', 'date_to' => '2026-08-07',
                'mode' => 'update', 'rate' => 500000, 'folio' => 1,
            ])
            ->assertSuccessful();

        $this->assertDatabaseCount('service_bills', 0);
    }

    public function test_day_use_room_allows_posting_room_charge_on_same_day(): void
    {
        $user = $this->createFolioUser();
        $this->allowRoomRateAdjustment();
        $booking = Booking::create([
            'booking_name' => 'Day use room charge test', 'arrival_date' => '2026-08-31', 'departure_date' => '2026-08-31',
            'num_of_days' => 0, 'booking_date' => '2026-08-31', 'is_day_use' => true, 'created_by' => $user->username,
        ]);
        $room = $this->makeRoom($booking, 'GAL1-DU-RN');
        BookingRoom::withoutEvents(fn () => $room->update([
            'arrival_date' => '2026-08-31', 'departure_date' => '2026-08-31',
            'is_day_use' => true, 'rate' => 500000, 'status' => BookingRoom::STATUS_CHECKED_IN,
        ]));

        $this->actingAs($user)
            ->postJson('/api/booking-room-services/post-room-charge', [
                'booking_room_id' => $room->id,
                'date_from' => '2026-08-31', 'date_to' => '2026-08-31',
                'mode' => 'update', 'rate' => 500000, 'folio' => 1,
            ])
            ->assertSuccessful();

        $this->assertDatabaseHas('service_bills', [
            'RegisterId1' => $booking->id,
            'RentalRoomId1' => $room->id,
            'ServiceId' => 'RM',
            'Amount' => 500000,
            'Date' => '2026-08-31 00:00:00',
        ]);
    }

    /**
     * Phòng ngày đến = ngày đi nhưng không tick "Ở theo giờ": lễ tân vẫn post tay được tiền phòng vào đúng ngày ở.
     */
    public function test_same_day_room_without_day_use_allows_manual_room_charge(): void
    {
        $user = $this->createFolioUser();
        $this->allowRoomRateAdjustment();
        $booking = Booking::create([
            'booking_name' => 'Same day room charge test', 'arrival_date' => '2026-08-30', 'departure_date' => '2026-08-30',
            'num_of_days' => 0, 'booking_date' => '2026-08-30', 'is_day_use' => false, 'created_by' => $user->username,
        ]);
        $room = $this->makeRoom($booking, 'GAL1-SD-RN');
        BookingRoom::withoutEvents(fn () => $room->update([
            'arrival_date' => '2026-08-30', 'departure_date' => '2026-08-30',
            'is_day_use' => false, 'rate' => 890000, 'status' => BookingRoom::STATUS_CHECKED_IN,
        ]));

        $this->actingAs($user)
            ->postJson('/api/booking-room-services/post-room-charge', [
                'booking_room_id' => $room->id,
                'date_from' => '2026-08-30', 'date_to' => '2026-08-30',
                'mode' => 'update', 'rate' => 890000, 'folio' => 1,
            ])
            ->assertSuccessful();

        $this->assertDatabaseHas('service_bills', [
            'RentalRoomId1' => $room->id, 'ServiceId' => 'RM', 'Amount' => 890000, 'Date' => '2026-08-30 00:00:00',
        ]);
    }

    public function test_day_use_room_charge_without_room_night_is_not_treated_as_supplemental(): void
    {
        $user = $this->createFolioUser();
        $this->allowRoomRateAdjustment();
        \App\Models\HotelConfig::updateOrCreate(['name' => 'IsRoomNightRoomDayUse'], ['value' => '0']);
        $booking = Booking::create([
            'booking_name' => 'Day use no room night test', 'arrival_date' => '2026-08-31', 'departure_date' => '2026-08-31',
            'num_of_days' => 0, 'booking_date' => '2026-08-31', 'is_day_use' => true, 'created_by' => $user->username,
        ]);
        $room = $this->makeRoom($booking, 'GAL1-DU-NORN');
        BookingRoom::withoutEvents(fn () => $room->update([
            'arrival_date' => '2026-08-31', 'departure_date' => '2026-08-31',
            'is_day_use' => true, 'rate' => 500000, 'status' => BookingRoom::STATUS_CHECKED_IN,
        ]));

        $this->actingAs($user)
            ->postJson('/api/booking-room-services/post-room-charge', [
                'booking_room_id' => $room->id,
                'date_from' => '2026-08-31', 'date_to' => '2026-08-31',
                'mode' => 'update', 'rate' => 500000, 'folio' => 1,
            ])
            ->assertSuccessful();

        $bill = ServiceBill::where('RentalRoomId1', $room->id)->where('ServiceId', 'RM')->sole();
        $this->assertDatabaseHas('room_night_bills', ['bill_id' => $bill->Ma, 'is_room_night' => 0]);
        // Tiền phòng Day Use vẫn là bill tiền phòng chuẩn, không bị coi là bổ sung tiền phòng.
        $this->assertSame([$bill->Ma], ServiceBill::where('RentalRoomId1', $room->id)->excludeSupplementalRoomCharge()->pluck('Ma')->all());
    }

    public function test_day_use_room_allows_posting_fo_service_on_same_day(): void
    {
        $user = $this->createFolioUser();
        $booking = Booking::create([
            'booking_name' => 'Day use fo service test', 'arrival_date' => '2026-08-31', 'departure_date' => '2026-08-31',
            'num_of_days' => 0, 'booking_date' => '2026-08-31', 'is_day_use' => true, 'created_by' => $user->username,
        ]);
        $room = $this->makeRoom($booking, 'GAL1-DU-FO');
        BookingRoom::withoutEvents(fn () => $room->update([
            'arrival_date' => '2026-08-31', 'departure_date' => '2026-08-31',
            'is_day_use' => true, 'status' => BookingRoom::STATUS_CHECKED_IN,
        ]));
        $department = Department::firstOrCreate(['code' => 'FO'], ['name' => 'Reception']);
        $service = HotelService::firstOrCreate(
            ['code' => 'PNL'],
            ['name' => 'Penalty/ Phí phạt', 'price' => 500000, 'department_id' => $department->id, 'is_active' => true]
        );
        $service->departments()->syncWithoutDetaching([$department->id]);

        $this->actingAs($user)
            ->postJson('/api/booking-room-services/post-fo-service-bill', [
                'booking_room_id' => $room->id,
                'date_from' => '2026-08-31', 'date_to' => '2026-08-31',
                'service_code' => 'PNL', 'quantity' => 1, 'rate' => 500000, 'folio' => 1,
            ])
            ->assertSuccessful();

        $this->assertDatabaseHas('service_bills', [
            'RegisterId1' => $booking->id,
            'RentalRoomId1' => $room->id,
            'ServiceId' => 'PNL',
            'Amount' => 500000,
            'Date' => '2026-08-31 00:00:00',
        ]);
    }

    public function test_checkout_invoice_total_prints_all_rooms_and_master_bills_of_the_booking(): void
    {
        $user = $this->createFolioUser();
        $booking = Booking::create([
            'booking_name' => 'Đoàn Anh Hậu', 'arrival_date' => '2026-08-19', 'departure_date' => '2026-08-21',
            'num_of_days' => 2, 'booking_date' => '2026-08-19', 'created_by' => $user->username,
        ]);
        $other = Booking::create([
            'booking_name' => 'Khác', 'arrival_date' => '2026-08-19', 'departure_date' => '2026-08-21',
            'num_of_days' => 2, 'booking_date' => '2026-08-19', 'created_by' => $user->username,
        ]);
        $room410 = $this->makeRoom($booking, 'INV-410');
        $room504 = $this->makeRoom($booking, 'INV-504');
        $this->assignRoomNumber($room410, '410');
        $this->assignRoomNumber($room504, '504');

        $rm410 = $this->makeBill('Dịch vụ phòng nghỉ');
        $rm410->update(['ServiceId' => 'RM', 'RegisterId1' => $booking->id, 'RentalRoomId1' => $room410->id, 'Amount' => 500000, 'Tax' => 8, 'ServiceCharge' => 5, 'Edit' => 0, 'Status' => 1]);
        $minibar = $this->makeBill('Minibar/Phí Minibar');
        $minibar->update(['RegisterId1' => $booking->id, 'RentalRoomId1' => $room504->id, 'Amount' => 65000, 'Tax' => 8, 'ServiceCharge' => 5, 'Edit' => 0, 'Status' => 1]);
        ServiceBillDetail::create(['BillServiceId' => $minibar->Ma, 'Ma' => 1, 'DepartmentId' => 'HK', 'ServiceId' => 'MB', 'DescriptionServive' => 'BIA 333', 'Quantity' => 1, 'Amount' => 40000, 'OriginalRate' => 40000]);
        ServiceBillDetail::create(['BillServiceId' => $minibar->Ma, 'Ma' => 2, 'DepartmentId' => 'HK', 'ServiceId' => 'MB', 'DescriptionServive' => 'Nước suối Aqua 500ml', 'Quantity' => 1, 'Amount' => 25000, 'OriginalRate' => 25000]);
        // Bill phòng 504 đã chuyển lên Master: vẫn thuộc đăng ký, cột Phòng hiện phòng gốc.
        $toMaster = $this->makeBill('Dịch vụ phòng nghỉ');
        $toMaster->update(['ServiceId' => 'RM', 'RegisterId1' => $booking->id, 'RentalRoomId1' => $room504->id, 'RegisterID2' => $booking->id, 'Amount' => 500000, 'Edit' => 0, 'Status' => 1]);
        // Bill đã chuyển sang đăng ký khác và bill đã xóa không được in.
        $movedOut = $this->makeBill('Đã chuyển đi');
        $movedOut->update(['RegisterId1' => $booking->id, 'RentalRoomId1' => $room410->id, 'RegisterID2' => $other->id, 'Amount' => 999000, 'Edit' => 0, 'Status' => 1]);
        $deleted = $this->makeBill('Đã xóa');
        $deleted->update(['RegisterId1' => $booking->id, 'RentalRoomId1' => $room410->id, 'Amount' => 777000, 'Edit' => 1, 'Status' => 3]);

        PaymentMethod::firstOrCreate(['code' => 'CA'], ['name' => 'Cash (Tiền mặt)', 'payment_group' => 1]);
        Payment::create([
            'booking_id' => $booking->id, 'date' => '2026-08-20', 'description' => 'Cash (Tiền mặt)', 'amount' => 300000,
            'currency' => 'VND', 'pack2' => 'DPR', 'folio_id' => 1, 'payment_method_id' => 'CA', 'status' => Payment::STATUS_PENDING, 'edit_flag' => 0,
        ]);
        Payment::create([
            'booking_id' => $booking->id, 'date' => '2026-08-20', 'description' => 'Cọc đã hủy', 'amount' => 100000,
            'currency' => 'VND', 'pack2' => 'DPR', 'folio_id' => 1, 'payment_method_id' => 'CA', 'status' => Payment::STATUS_PENDING, 'edit_flag' => 1,
        ]);

        $response = $this->actingAs($user)
            ->postJson('/api/checkout/invoice-print', ['scope' => 'total', 'booking_id' => $booking->id])
            ->assertSuccessful();

        $data = $response->json('data');
        $this->assertEqualsCanonicalizing([$rm410->Ma, $minibar->Ma, $toMaster->Ma], array_column($data['services'], 'id'));
        $lines = collect($data['services'])->keyBy('id');
        $this->assertSame('410', $lines[$rm410->Ma]['room_number']);
        $this->assertSame('504', $lines[$toMaster->Ma]['room_number']);
        $this->assertSame(['BIA 333', 'Nước suối Aqua 500ml'], array_column($lines[$minibar->Ma]['items'], 'name'));
        $this->assertSame(['Cash (Tiền mặt)'], array_column($data['payments'], 'description'));

        $summary = $data['summary'];
        $this->assertEquals(1065000, $summary['total']);
        $this->assertEquals(300000, $summary['paid']);
        $this->assertEquals(765000, $summary['balance']);
        $this->assertEqualsWithDelta(1065000, $summary['net'] + $summary['service_charge'] + $summary['tax'], 2);
        $this->assertGreaterThan(0, $summary['tax']);
        $this->assertTrue($data['header']['is_total']);
        $this->assertSame('Đoàn Anh Hậu', $data['header']['guest_name']);
    }

    public function test_checkout_invoice_selection_prints_only_the_visible_active_lines(): void
    {
        $user = $this->createFolioUser();
        $booking = Booking::create([
            'booking_name' => 'GAL1', 'arrival_date' => '2026-08-19', 'departure_date' => '2026-08-21',
            'num_of_days' => 2, 'booking_date' => '2026-08-19', 'created_by' => $user->username,
        ]);
        $room = $this->makeRoom($booking, 'INV-SEL-104');
        $this->assignRoomNumber($room, '104');
        $shown = $this->makeBill('Dịch vụ phòng nghỉ - Phòng 104');
        $shown->update(['ServiceId' => 'RM', 'RegisterId1' => $booking->id, 'RentalRoomId1' => $room->id, 'Amount' => 600000, 'Edit' => 0, 'Status' => 1]);
        $otherFolio = $this->makeBill('Folio khác');
        $otherFolio->update(['RegisterId1' => $booking->id, 'RentalRoomId1' => $room->id, 'Amount' => 50000, 'Edit' => 0, 'Status' => 1]);
        $deleted = $this->makeBill('Đã xóa');
        $deleted->update(['RegisterId1' => $booking->id, 'RentalRoomId1' => $room->id, 'Amount' => 70000, 'Edit' => 1, 'Status' => 3]);

        $data = $this->actingAs($user)
            ->postJson('/api/checkout/invoice-print', [
                'scope' => 'selection', 'booking_id' => $booking->id, 'room_id' => $room->id, 'folio' => '1',
                'service_bill_ids' => [$shown->Ma, $deleted->Ma], 'payment_ids' => [],
            ])
            ->assertSuccessful()
            ->json('data');

        $this->assertSame([$shown->Ma], array_column($data['services'], 'id'));
        $this->assertSame('104', $data['header']['room_number']);
        $this->assertSame('1', $data['header']['folio']);
        $this->assertEquals(600000, $data['summary']['total']);
        $this->assertEquals(600000, $data['summary']['balance']);
    }

    private function assignRoomNumber(BookingRoom $room, string $number): void
    {
        $roomForm = RoomForm::firstOrCreate(['name' => 'Test Form']);
        Room::create(['room_number' => $number, 'room_form_id' => $roomForm->id, 'room_class_id' => $room->room_class_id, 'floor' => '1']);
        $room->update(['room_number' => $number]);
    }

    public function test_cancelling_room_charge_bill_deletes_matching_room_night_bill_row(): void
    {
        $user = $this->createFolioUser();
        $booking = Booking::create([
            'booking_name' => 'Cancel RM deletes room_night_bills', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-08',
            'num_of_days' => 2, 'booking_date' => '2026-08-06', 'is_master_room_rate' => false, 'created_by' => $user->username,
        ]);
        $room = $this->makeRoom($booking, 'GAL1-CAN-RNB');
        BookingRoom::withoutEvents(fn () => $room->update([
            'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-08',
            'rate' => 500000, 'status' => BookingRoom::STATUS_CHECKED_IN,
        ]));

        $this->actingAs($user)
            ->postJson('/api/booking-room-services/post-room-charge', [
                'booking_room_id' => $room->id,
                'date_from' => '2026-08-06', 'date_to' => '2026-08-06',
                'mode' => 'update', 'rate' => 500000, 'folio' => 1,
            ])
            ->assertSuccessful();

        $roomBill = ServiceBill::where('RentalRoomId1', $room->id)->where('ServiceId', 'RM')->sole();
        $this->assertDatabaseHas('room_night_bills', ['bill_id' => $roomBill->Ma]);

        $masterBill = $roomBill->replicate();
        $masterBill->RentalRoomId1 = null;
        $masterBill->RentalRoomId2 = null;
        $masterBill->RegisterID2 = $booking->id;
        $masterBill->save();
        \App\Models\RoomNightBill::create([
            'bill_id' => $masterBill->Ma, 'date' => '2026-08-06', 'rate' => 500000, 'is_room_night' => 1,
        ]);

        $cancelRoom = $this->actingAs($user)
            ->postJson("/api/booking-rooms/{$room->id}/services/cancel", [
                'service_bill_ids' => [$roomBill->Ma],
                'reason' => 'Xóa tiền phòng',
            ]);
        $this->assertTrue($cancelRoom->isSuccessful(), 'Cancel room failed: ' . $cancelRoom->getContent());
        $this->assertDatabaseMissing('room_night_bills', ['bill_id' => $roomBill->Ma]);

        $cancelMaster = $this->actingAs($user)
            ->postJson("/api/booking-rooms/master-{$booking->id}/services/cancel", [
                'service_bill_ids' => [$masterBill->Ma],
                'reason' => 'Xóa tiền phòng Master',
            ]);
        $this->assertTrue($cancelMaster->isSuccessful(), 'Cancel master failed: ' . $cancelMaster->getContent());
        $this->assertDatabaseMissing('room_night_bills', ['bill_id' => $masterBill->Ma]);
    }

    /** Kéo chuyển bill sang khách khác trong cùng phòng: bill mới cùng phòng, thuộc khách nhận. */
    public function test_transfer_bill_to_another_guest_in_the_same_room(): void
    {
        $user = $this->createFolioUser();
        $booking = Booking::create([
            'booking_name' => 'GAL1', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07',
            'num_of_days' => 1, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);
        $room = $this->makeRoom($booking, 'GAL1-609');
        $guest1 = Guest::create(['full_name' => 'Guest 1']);
        $guest2 = Guest::create(['full_name' => 'Guest 2']);
        BookingRoomGuest::create(['booking_room_id' => $room->id, 'guest_id' => $guest1->id, 'is_primary' => true, 'status' => BookingRoomGuest::STATUS_CHECKED_IN]);
        BookingRoomGuest::create(['booking_room_id' => $room->id, 'guest_id' => $guest2->id, 'is_primary' => false, 'status' => BookingRoomGuest::STATUS_CHECKED_IN]);
        $bill = $this->makeBill('Minibar');
        $bill->update(['RentalRoomId1' => $room->id, 'RentalRoomId2' => $room->id, 'CustomerId1' => $guest1->id, 'CustomerId2' => $guest1->id, 'Amount' => 20000, 'Status' => 1, 'Edit' => 0]);
        $this->makeService($room, $bill->Ma)->update(['guest_id' => $guest1->id, 'is_posted' => 1]);

        $this->actingAs($user)
            ->patchJson("/api/booking-rooms/{$room->id}/services/folio", [
                'service_bill_ids' => [$bill->Ma],
                'target_booking_id' => $booking->id,
                'target_room_id' => $room->id,
                'target_guest_id' => $guest2->id,
            ])
            ->assertSuccessful();

        $this->assertSame(4, (int) $bill->fresh()->Status);
        $positive = ServiceBill::where('RentalRoomId2', $room->id)->where('Edit', 0)->where('Status', 1)->firstOrFail();
        $this->assertSame((string) $guest2->id, (string) $positive->CustomerId2);
        $this->assertSame('Guest 2', $positive->Guest);
        $this->assertDatabaseHas('booking_room_services', ['booking_room_id' => $room->id, 'service_bill_id' => $positive->Ma, 'guest_id' => $guest2->id]);
    }

    /** Task 554: kéo chuyển đặt cọc / thanh toán trước sang khách khác trong cùng phòng. */
    public function test_transfer_deposit_and_advance_to_another_guest_in_the_same_room(): void
    {
        $user = $this->createFolioUser();
        SystemDateRoll::create(['system_date' => '2026-08-06', 'actual_date' => now(), 'shift' => '1', 'username' => $user->username]);
        $booking = Booking::create([
            'booking_name' => 'GAL37', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07',
            'num_of_days' => 1, 'booking_date' => '2026-08-06', 'created_by' => $user->username, 'status' => Booking::STATUS_CHECKIN,
        ]);
        $room = $this->makeRoom($booking, 'GAL37-609');
        $room->update(['status' => BookingRoom::STATUS_CHECKED_IN]);
        $guest1 = Guest::create(['full_name' => 'Guest 1']);
        $guest2 = Guest::create(['full_name' => 'Guest 2']);
        BookingRoomGuest::create(['booking_room_id' => $room->id, 'guest_id' => $guest1->id, 'is_primary' => true, 'status' => BookingRoomGuest::STATUS_CHECKED_IN]);
        BookingRoomGuest::create(['booking_room_id' => $room->id, 'guest_id' => $guest2->id, 'is_primary' => false, 'status' => BookingRoomGuest::STATUS_CHECKED_IN]);
        $base = ['booking_id' => $booking->id, 'booking_room_id' => $room->id, 'guest_id' => $guest1->id, 'date' => '2026-08-06',
            'folio_id' => 1, 'status' => \App\Models\Payment::STATUS_PENDING, 'edit_flag' => 0];
        $deposit = \App\Models\Payment::create($base + ['amount' => 500000, 'pack2' => \App\Models\Payment::PACK2_DEPOSIT]);
        $advance = \App\Models\Payment::create($base + ['amount' => 300000, 'pack4' => \App\Models\Payment::PACK4_ADVANCE]);

        $response = $this->actingAs($user)->postJson('/api/payments/transfer', [
            'payment_ids' => [$deposit->id, $advance->id], 'target_booking_id' => $booking->id,
            'target_room_id' => $room->id, 'target_guest_id' => $guest2->id,
        ]);
        $this->assertTrue($response->isSuccessful(), $response->getContent());

        $this->assertSame(1, (int) $deposit->fresh()->edit_flag);
        $this->assertSame(1, (int) $advance->fresh()->edit_flag);
        $moved = \App\Models\Payment::where('booking_room_id', $room->id)->where('edit_flag', 0)->get();
        $this->assertEqualsCanonicalizing([500000, 300000], $moved->pluck('amount')->map(fn ($v) => (int) $v)->all());
        $this->assertTrue($moved->every(fn ($p) => (string) $p->guest_id === (string) $guest2->id));
    }

    /** Tách dịch vụ: bill FO gắn thẳng vào phòng (không có dòng booking_room_services) báo "Có dịch vụ không thuộc phòng đã chọn". */
    public function test_split_folio_splits_direct_room_bill_by_amount(): void
    {
        $user = $this->createFolioUser();
        // Dựng dữ liệu không qua sự kiện model để bộ phát realtime chưa ghi nhận booking này.
        [$booking, $room, $otherRoom, $bill] = \Illuminate\Database\Eloquent\Model::withoutEvents(function () use ($user) {
            $booking = Booking::create([
                'booking_name' => 'GAL16', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07',
                'num_of_days' => 1, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
            ]);
            $room = BookingRoom::forceCreate(['id' => 'GAL16-301', 'booking_id' => $booking->id, 'room_class_id' => RoomClass::firstOrCreate(['code' => 'TEST'], ['name' => 'Test Room'])->id, 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07', 'rate' => 0]);
            $otherRoom = BookingRoom::forceCreate(['id' => 'GAL16-302', 'booking_id' => $booking->id, 'room_class_id' => RoomClass::firstOrCreate(['code' => 'TEST'], ['name' => 'Test Room'])->id, 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07', 'rate' => 0]);
            $bill = $this->makeBill('Kid Surcharge/ Phụ thu trẻ em');
            $bill->update(['Amount' => 500000, 'Folio' => '1', 'Status' => 1, 'Edit' => 0, 'RegisterID2' => $booking->id, 'RentalRoomId2' => $room->id]);
            ServiceBillDetail::create(['BillServiceId' => $bill->Ma, 'Ma' => 1, 'DepartmentId' => 'FO', 'ServiceId' => 'KC', 'DescriptionServive' => 'Kid Surcharge', 'Amount' => 500000, 'Quantity' => 1, 'OriginalRate' => 500000]);
            return [$booking, $room, $otherRoom, $bill];
        });

        \Illuminate\Support\Facades\Event::fake([\App\Events\ReservationUpdated::class]);
        $this->actingAs($user)
            ->postJson("/api/booking-rooms/{$room->id}/services/split-folio", ['bill_ids' => [$bill->Ma], 'folio' => 1, 'amount' => 250000])
            ->assertSuccessful();
        // Máy khác mở màn Hóa đơn nhận tin realtime (trước đây đổi service_bills không phát gì)
        \Illuminate\Support\Facades\Event::assertDispatched(\App\Events\ReservationUpdated::class, fn ($event) => (string) $event->reservationId === (string) $booking->id);

        $this->assertDatabaseHas('service_bills', ['Ma' => $bill->Ma, 'Amount' => 250000]);
        $this->assertSame(2, ServiceBill::where('RentalRoomId2', $room->id)->where('Amount', 250000)->count());
        $this->assertEquals(500000, ServiceBillDetail::whereIn('BillServiceId', ServiceBill::where('RentalRoomId2', $room->id)->pluck('Ma'))->sum('Amount'));

        // Bill của phòng khác thì không được tách từ phòng này
        $this->actingAs($user)
            ->postJson("/api/booking-rooms/{$otherRoom->id}/services/split-folio", ['bill_ids' => [$bill->Ma], 'folio' => 1, 'amount' => 100000])
            ->assertStatus(422);
    }

    /** Task 610: tách 1 bill chỉ được đổi chi tiết của bill đó, không ghi đè chi tiết của bill khác. */
    private function task610Scenario(): array
    {
        $user = $this->createFolioUser();
        $booking = Booking::create([
            'booking_name' => 'GAL20', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07',
            'num_of_days' => 1, 'booking_date' => '2026-08-06', 'created_by' => $user->username,
        ]);
        $room = $this->makeRoom($booking, 'GAL20-301');
        $otherRoom = $this->makeRoom($booking, 'GAL20-302');
        $make = function (BookingRoom $target, float $amount, array $detail) use ($booking) {
            $bill = $this->makeBill('Bill');
            $bill->update(['Amount' => $amount, 'Folio' => '1', 'Status' => 1, 'Edit' => 0, 'RegisterID2' => $booking->id, 'RentalRoomId2' => $target->id]);
            ServiceBillDetail::create($detail + ['BillServiceId' => $bill->Ma, 'Ma' => 1, 'DepartmentId' => 'FO', 'DescriptionServive' => 'x', 'Amount' => $amount, 'Quantity' => 1]);
            return $bill;
        };
        // Như ảnh khách: BF 180.000 (đơn giá chưa thuế phí 158.730,16) và Minibar 40.000.
        $bf = $make($room, 180000, ['ServiceId' => 'BF', 'OriginalRate' => 158730.16, 'ServiceCharge' => 5, 'Tax' => 8,
            'ServiceChargeAmount' => 7936.51, 'TaxAmount' => 13333.33, 'OriginalAmount' => 158730.16, 'DetailBillOriginalAmount' => 158730.16]);
        $minibar = $make($room, 40000, ['ServiceId' => 'MB', 'OriginalRate' => 17316.02, 'Quantity' => 2]);
        $otherBill = $make($otherRoom, 70000, ['ServiceId' => 'LA', 'OriginalRate' => 70000]);

        return [$user, $booking, $room, $bf, $minibar, $otherBill];
    }

    private function assertTask610Split(ServiceBill $bf, int $splitId, ServiceBill $minibar, ServiceBill $otherBill): void
    {
        $detail = fn ($id) => ServiceBillDetail::where('BillServiceId', $id)->sole();
        // Bill khác (cùng phòng và khác phòng) giữ nguyên.
        $this->assertEquals([40000, 2], [(float) $detail($minibar->Ma)->Amount, (float) $detail($minibar->Ma)->Quantity]);
        $this->assertEquals([70000, 1], [(float) $detail($otherBill->Ma)->Amount, (float) $detail($otherBill->Ma)->Quantity]);
        // Bill đang tách: tiền, số lượng, thuế phí hai phần cộng lại bằng bill gốc.
        $source = $detail($bf->Ma);
        $split = $detail($splitId);
        $this->assertEquals(80000, (float) $source->Amount);
        $this->assertEquals(100000, (float) $split->Amount);
        foreach (['Quantity' => 1, 'ServiceChargeAmount' => 7936.51, 'TaxAmount' => 13333.33, 'OriginalAmount' => 158730.16, 'DetailBillOriginalAmount' => 158730.16] as $column => $total) {
            $this->assertEqualsWithDelta($total, (float) $source->$column + (float) $split->$column, 0.001, $column);
        }
        $this->assertEqualsWithDelta(0.56, (float) $split->Quantity, 0.005);
    }

    public function test_task_610_split_direct_room_bill_only_changes_details_of_that_bill(): void
    {
        [$user, , $room, $bf, $minibar, $otherBill] = $this->task610Scenario();

        $splitId = $this->actingAs($user)->postJson("/api/booking-rooms/{$room->id}/services/split-folio", ['bill_ids' => [$bf->Ma], 'folio' => 1, 'amount' => 100000])
            ->assertSuccessful()->json('data.service_bill_id');

        $this->assertTask610Split($bf, $splitId, $minibar, $otherBill);
    }

    public function test_task_610_split_master_bill_only_changes_details_of_that_bill(): void
    {
        [$user, $booking, , $bf, $minibar, $otherBill] = $this->task610Scenario();
        $bf->update(['RentalRoomId2' => null]);

        $splitId = $this->actingAs($user)->postJson("/api/booking-rooms/master-{$booking->id}/services/split-folio", ['bill_ids' => [$bf->Ma], 'folio' => 1, 'amount' => 100000])
            ->assertSuccessful()->json('data.service_bill_id');

        $this->assertTask610Split($bf, $splitId, $minibar, $otherBill);
    }

    public function test_task_610_split_room_service_bill_only_changes_details_of_that_bill(): void
    {
        [$user, , $room, $bf, $minibar, $otherBill] = $this->task610Scenario();
        $service = $this->makeService($room, $bf->Ma);
        \Illuminate\Support\Facades\DB::table('booking_room_services')->where('id', $service->id)->update([
            'service_code' => 'BF', 'quantity' => 1, 'rate' => 180000, 'total_amount' => 180000, 'service_bill_detail_no' => 1,
        ]);

        $splitId = $this->actingAs($user)->postJson("/api/booking-rooms/{$room->id}/services/split-folio", ['service_ids' => [$service->id], 'folio' => 1, 'amount' => 100000])
            ->assertSuccessful()->json('data.service_bill_id');

        $this->assertTask610Split($bf, $splitId, $minibar, $otherBill);
    }

    private function makeRoom(Booking $booking, string $id): BookingRoom
    {
        $roomClass = RoomClass::firstOrCreate(['code' => 'TEST'], ['name' => 'Test Room']);

        return BookingRoom::create([
            'id' => $id, 'booking_id' => $booking->id, 'room_class_id' => $roomClass->id,
            'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07', 'rate' => 0,
        ]);
    }

    private function makeBill(string $description): ServiceBill
    {
        return ServiceBill::create([
            'Date' => '2026-08-06 00:00:00', 'OpenTime' => '00:00', 'Guest' => 'Guest 2',
            'DepartmentId' => 'HK', 'ServiceId' => 'MB', 'DescriptionServive' => $description, 'Username' => 'test',
        ]);
    }

    private function makeService(BookingRoom $room, int $billId): BookingRoomService
    {
        return BookingRoomService::create([
            'booking_room_id' => $room->id, 'service_bill_id' => $billId, 'service_code' => 'MB',
            'service_date' => '2026-08-06', 'quantity' => 1, 'rate' => 100000, 'folio' => 1,
        ]);
    }
}
