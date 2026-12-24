<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingRoom;
use App\Models\BookingRoomService;
use App\Models\Company;
use App\Models\CustomerSource;
use App\Models\Guest;
use App\Models\HotelConfig;
use App\Models\HotelService;
use App\Models\HousekeepingOutlet;
use App\Models\HousekeepingServiceBill;
use App\Models\HousekeepingServiceBillDetail;
use App\Models\Market;
use App\Models\Payment;
use App\Models\PaymentDebtSettlement;
use App\Models\PaymentMethod;
use App\Models\PaymentSequence;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\RegistrationStatus;
use App\Models\Role;
use App\Models\Room;
use App\Models\RoomClass;
use App\Models\RoomForm;
use App\Models\SalesInvoice;
use App\Models\ServiceBill;
use App\Models\ServiceBillDetail;
use App\Models\Shift;
use App\Models\SystemDateRoll;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Kiểm thử hồi quy Đợt 1:
 * PAY-001, PAY-002, PAY-003, PAY-004, PAY-005, PAY-006 (phần an toàn), PAY-007 (phần an toàn),
 * BILL-001 (cancel + cancelHK + transfer), BILL-002 (phần an toàn), HK-001.
 */
class Phase1BillingPaymentHousekeepingFixesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Company $company;
    private Booking $booking;
    private BookingRoom $room;
    private Guest $guest;
    private RoomClass $roomClass;
    private RoomForm $roomForm;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['username' => 'phase1_user']);
        $role = Role::firstOrCreate(
            ['code' => 'phase1_admin'],
            ['name' => 'Phase 1 Admin', 'level' => 1, 'is_active' => true]
        );
        $permissionCodes = [
            'fo.booking.create', 'fo.booking.view', 'fo.booking.edit',
            'fo.payment.create', 'fo.payment.delete',
            'fo.deposit.create', 'fo.deposit.edit', 'fo.deposit.delete',
            'fo.bill.view', 'fo.bill.create',
            'fo.service.add', 'fo.service.edit', 'fo.service.delete', 'fo.service.view',
            'hk.service.bill', 'hk.service.delete',
        ];
        foreach ($permissionCodes as $code) {
            $perm = Permission::firstOrCreate(['code' => $code], ['name' => $code, 'module' => 'FO']);
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }
        $this->user->roles()->attach($role->id);
        $this->actingAs($this->user);

        HotelConfig::updateOrCreate(['name' => 'RuleUserCorrectOrPostBillPaymentOldDay'], ['value' => 'phase1_admin']);
        HotelConfig::updateOrCreate(['name' => 'RoleUserAdjustRoomRate'], ['value' => 'phase1_admin']);
        HotelConfig::updateOrCreate(['name' => 'RuleUserModifyRateBillService'], ['value' => 'phase1_admin']);
        HotelConfig::updateOrCreate(['name' => 'RuleUserTransferBillBetweenBookings'], ['value' => 'phase1_admin']);
        HotelConfig::updateOrCreate(['name' => 'SearchHouseKeeping_AllowHKCorrectBillFO'], ['value' => '1']);

        SystemDateRoll::create([
            'system_date' => '2026-09-16',
            'actual_date' => '2026-09-16',
            'shift' => '2',
            'username' => $this->user->username,
        ]);

        Shift::create(['name' => '1', 'start_time' => '06:00:00', 'end_time' => '14:00:00']);
        Shift::create(['name' => '2', 'start_time' => '14:00:00', 'end_time' => '22:00:00']);
        Shift::create(['name' => '3', 'start_time' => '22:00:00', 'end_time' => '06:00:00']);

        PaymentMethod::firstOrCreate(['code' => 'CA'], ['name' => 'Tiền mặt', 'payment_group' => 1, 'is_free' => false, 'is_inactive' => false]);
        PaymentMethod::firstOrCreate(['code' => 'CK'], ['name' => 'Chuyển khoản', 'payment_group' => 1, 'is_free' => false, 'is_inactive' => false]);
        PaymentMethod::firstOrCreate(['code' => 'AC'], ['name' => 'Công nợ', 'payment_group' => 4, 'is_free' => false, 'is_inactive' => false]);
        PaymentMethod::firstOrCreate(['code' => 'CL'], ['name' => 'Complimentary', 'payment_group' => 5, 'is_free' => true, 'is_inactive' => false]);
        PaymentMethod::firstOrCreate(['code' => 'OLD'], ['name' => 'Ngừng dùng', 'payment_group' => 1, 'is_free' => false, 'is_inactive' => true]);

        PaymentSequence::updateOrCreate(['sequence_key' => 'settlement'], ['current_value' => 9000]);
        PaymentSequence::updateOrCreate(['sequence_key' => 'sales_invoice'], ['current_value' => 5000]);

        DB::table('booking_statuses')->insertOrIgnore([
            ['id' => 0, 'name' => 'Reservation'],
            ['id' => 1, 'name' => 'Checked In'],
            ['id' => 2, 'name' => 'Checked Out'],
            ['id' => 3, 'name' => 'Deleted'],
        ]);

        $this->company = Company::create([
            'name' => 'Công ty Kiểm thử Đợt 1',
            'code' => 'P1CO',
            'sync_acc' => true,
            'is_active' => true,
        ]);

        $this->booking = Booking::create([
            'booking_code' => 'BK260916P1',
            'booking_name' => 'Nguyễn Văn Đợt Một',
            'booking_date' => '2026-09-16',
            'arrival_date' => '2026-09-15',
            'departure_date' => '2026-09-18',
            'company_id' => $this->company->id,
            'created_by' => $this->user->username,
            'status' => Booking::STATUS_CHECKIN,
        ]);

        $this->guest = Guest::create([
            'full_name' => 'Nguyễn Văn Đợt Một',
            'phone' => '0901234567',
        ]);

        $this->roomForm = RoomForm::create(['name' => 'Standard']);
        $this->roomClass = RoomClass::create(['code' => 'STD', 'name' => 'Standard', 'is_active' => true]);
        Room::create([
            'room_number' => '102',
            'room_form_id' => $this->roomForm->id,
            'room_class_id' => $this->roomClass->id,
            'floor' => 1,
            'status' => 'occupied',
        ]);
        $this->room = BookingRoom::create([
            'booking_id' => $this->booking->id,
            'room_class_id' => $this->roomClass->id,
            'room_number' => '102',
            'arrival_date' => '2026-09-15',
            'departure_date' => '2026-09-18',
            'status' => BookingRoom::STATUS_CHECKED_IN,
        ]);
    }

    private function createServiceBill(array $overrides = []): ServiceBill
    {
        return ServiceBill::create(array_merge([
            'Guest' => 'Nguyễn Văn Đợt Một',
            'DepartmentId' => 'FO',
            'ServiceId' => 'LA',
            'DescriptionServive' => 'Dịch vụ kiểm thử',
            'Username' => $this->user->username,
            'Date' => '2026-09-16',
            'OpenTime' => '10:00',
            'Quantity' => 1,
            'Amount' => 500000,
            'ServiceCharge' => 0,
            'SpecialTax' => 0,
            'Tax' => 0,
            'Exchange' => 1,
            'Edit' => 0,
            'Status' => 1,
            'Folio' => '1',
            'RegisterId1' => (string) $this->booking->id,
            'RegisterID2' => (string) $this->booking->id,
            'RentalRoomId1' => (string) $this->room->id,
            'RentalRoomId2' => (string) $this->room->id,
        ], $overrides));
    }

    public function test_pay001_blocks_cancelling_ac_settlement_while_active_debt_settlement_exists_and_allows_after_delete(): void
    {
        $bill = $this->createServiceBill(['Amount' => 1000000]);

        $this->postJson("/api/bookings/{$this->booking->id}/settle-payment", [
            'folio_id' => '1',
            'booking_room_id' => $this->room->id,
            'payments' => [['payment_method_id' => 'AC', 'amount' => 1000000]],
            'department_id' => 'FO',
            'date' => '2026-09-16',
            'open_time' => '10:00',
            'shift_id' => '1',
        ])->assertOk();

        $acPayment = Payment::where('booking_id', $this->booking->id)
            ->where('payment_method_id', 'AC')
            ->firstOrFail();

        $settlementRes = $this->postJson("/api/payments/{$acPayment->id}/debt-settlements", [
            'payment_date' => '2026-09-16',
            'payment_time' => '11:00',
            'payment_method_id' => 'CA',
            'amount' => 400000,
            'description' => 'Thu công nợ đợt 1',
        ])->assertStatus(201);
        $settlementId = $settlementRes->json('data.id');

        // Không được hủy AC khi còn giải trừ đang hiệu lực
        $this->deleteJson("/api/payments/{$acPayment->id}", ['reason' => 'Hủy nhầm AC'])
            ->assertStatus(422);

        $this->assertSame(0, (int) $acPayment->fresh()->edit_flag);
        $this->assertSame(2, (int) $bill->fresh()->Status);
        $this->assertSame(0, (int) PaymentDebtSettlement::findOrFail($settlementId)->edit_flag);

        // Xóa dòng giải trừ công nợ -> xóa lại lần 2 bị chặn 422
        $this->deleteJson("/api/payments/{$acPayment->id}/debt-settlements/{$settlementId}")->assertOk();
        $this->deleteJson("/api/payments/{$acPayment->id}/debt-settlements/{$settlementId}")->assertStatus(422);
        $this->assertSame(1, (int) PaymentDebtSettlement::findOrFail($settlementId)->edit_flag);

        // Sau khi đã xóa giải trừ, hủy lần thanh toán AC thành công
        $this->deleteJson("/api/payments/{$acPayment->id}", ['reason' => 'Hủy AC sau khi xóa giải trừ'])->assertOk();
        $this->assertSame(1, (int) Payment::withTrashed()->findOrFail($acPayment->id)->edit_flag);
        $this->assertSame(1, (int) $bill->fresh()->Status);
        $this->assertNull($bill->fresh()->PaymentId);
        $this->assertNull($bill->fresh()->InvoiceId);
    }

    public function test_pay002_cancelling_zero_balance_settlement_creates_paired_zero_reversal_row_preserving_folio_and_row494(): void
    {
        $bill = $this->createServiceBill(['Amount' => 0, 'ServiceId' => 'MB', 'Folio' => '2']);

        $this->postJson("/api/bookings/{$this->booking->id}/settle-payment", [
            'folio_id' => '2',
            'booking_room_id' => $this->room->id,
            'payments' => [['payment_method_id' => 'CA', 'amount' => 0]],
            'service_bill_ids' => [$bill->Ma],
            'department_id' => 'FO',
            'date' => '2026-09-16',
            'open_time' => '10:00',
            'shift_id' => '1',
            'zero_balance_close' => true,
        ])->assertOk();

        $zeroPayment = Payment::where('booking_id', $this->booking->id)->firstOrFail();

        $this->deleteJson("/api/payments/{$zeroPayment->id}", ['reason' => 'Hủy chốt 0đ'])->assertOk();

        $rows = Payment::withTrashed()->where('booking_id', $this->booking->id)->orderBy('id')->get();
        $this->assertCount(2, $rows, 'Hủy thanh toán 0đ phải tạo đủ cặp dòng gốc + dòng đảo');

        $original = $rows->firstWhere('id', $zeroPayment->id);
        $reversal = $rows->firstWhere('id', '!=', $zeroPayment->id);

        $this->assertNotNull($original->deleted_at);
        $this->assertNull($reversal->deleted_at);
        $this->assertSame((int) $reversal->id, (int) $original->reversal_ref);
        $this->assertSame((int) $original->id, (int) $reversal->reversal_ref);
        $this->assertEquals(0.0, (float) $reversal->amount);
        $this->assertSame(2, (int) $reversal->folio_id);
        $this->assertNotNull($reversal->shift);

        // Row 494: scopeDeletedOriginals chỉ trả dòng gốc, không nhân đôi dòng đảo
        $deletedOriginals = Payment::deletedOriginals()->where('booking_id', $this->booking->id)->get();
        $this->assertCount(1, $deletedOriginals);
        $this->assertSame((int) $original->id, (int) $deletedOriginals->first()->id);
    }

    public function test_pay003_cancelled_sales_invoice_zeroes_breakdown_and_is_excluded_from_default_index(): void
    {
        $bill1 = $this->createServiceBill(['Amount' => 1134000, 'ServiceCharge' => 5, 'Tax' => 8]);
        $this->postJson("/api/bookings/{$this->booking->id}/settle-payment", [
            'folio_id' => '1',
            'booking_room_id' => $this->room->id,
            'payments' => [['payment_method_id' => 'CA', 'amount' => 1134000]],
            'service_bill_ids' => [$bill1->Ma],
            'department_id' => 'FO',
            'date' => '2026-09-16',
            'open_time' => '10:00',
            'shift_id' => '1',
        ])->assertOk();

        $cancelledPayment = Payment::where('booking_id', $this->booking->id)->firstOrFail();
        $cancelledInvoiceId = $cancelledPayment->invoice_id;
        $this->deleteJson("/api/payments/{$cancelledPayment->id}", ['reason' => 'Hủy hóa đơn VAT test'])->assertOk();

        $cancelledInvoice = SalesInvoice::findOrFail($cancelledInvoiceId);
        $this->assertSame(3, (int) $cancelledInvoice->status);
        $this->assertNull($cancelledInvoice->amount);
        $this->assertNull($cancelledInvoice->payment_code);
        $this->assertEquals(0.0, (float) $cancelledInvoice->original_rate);
        $this->assertEquals(0.0, (float) $cancelledInvoice->service_charge_amount);
        $this->assertEquals(0.0, (float) $cancelledInvoice->special_tax);
        $this->assertEquals(0.0, (float) $cancelledInvoice->tax);
        $this->assertEquals(0.0, (float) $cancelledInvoice->discount);

        // Tạo thêm 1 hóa đơn hiệu lực 500.000
        $bill2 = $this->createServiceBill(['Amount' => 500000, 'Folio' => '2']);
        $this->postJson("/api/bookings/{$this->booking->id}/settle-payment", [
            'folio_id' => '2',
            'booking_room_id' => $this->room->id,
            'payments' => [['payment_method_id' => 'CA', 'amount' => 500000]],
            'service_bill_ids' => [$bill2->Ma],
            'department_id' => 'FO',
            'date' => '2026-09-16',
            'open_time' => '10:30',
            'shift_id' => '1',
        ])->assertOk();

        // Mặc định GET /api/sales-invoices loại hóa đơn status=3
        $defaultRes = $this->getJson('/api/sales-invoices')->assertOk();
        $this->assertSame(1, $defaultRes->json('summary.total_invoices'));
        $this->assertEquals(500000.0, (float) $defaultRes->json('summary.total_amount'));
        $this->assertEquals(500000.0, (float) $defaultRes->json('summary.total_original_rate'));

        // Truyền ?status=all vẫn trả cả 2 dòng nhưng summary không bị cộng dồn breakdown đã hủy
        $allRes = $this->getJson('/api/sales-invoices?status=all')->assertOk();
        $this->assertSame(2, $allRes->json('summary.total_invoices'));
        $this->assertEquals(500000.0, (float) $allRes->json('summary.total_amount'));
        $this->assertEquals(500000.0, (float) $allRes->json('summary.total_original_rate'));
        $this->assertEquals(0.0, (float) $allRes->json('summary.total_tax'));

        // Truyền ?status=3 vẫn xem được hóa đơn đã hủy
        $cancelledRes = $this->getJson('/api/sales-invoices?status=3')->assertOk();
        $this->assertCount(1, $cancelledRes->json('data'));
    }

    public function test_pay004_settlement_closes_only_exact_bill_service_ids_and_preserves_task_562_transferred_hk_bills(): void
    {
        $otherBooking = Booking::create([
            'booking_code' => 'BK260916P2',
            'booking_name' => 'Booking Khác',
            'booking_date' => '2026-09-16',
            'arrival_date' => '2026-09-15',
            'departure_date' => '2026-09-18',
            'created_by' => $this->user->username,
            'status' => Booking::STATUS_CHECKIN,
        ]);

        $billPaid = $this->createServiceBill(['ServiceId' => 'MB', 'Amount' => 100000]);
        $billTransferred = $this->createServiceBill(['ServiceId' => 'MB', 'Amount' => 200000]);
        $billOtherBooking = $this->createServiceBill([
            'ServiceId' => 'MB',
            'Amount' => 150000,
            'RegisterId1' => (string) $otherBooking->id,
            'RegisterID2' => (string) $otherBooking->id,
            'RentalRoomId1' => 'OTHER-ROOM',
            'RentalRoomId2' => 'OTHER-ROOM',
        ]);

        $hkOwn = HousekeepingServiceBill::create([
            'BookingId' => $this->booking->id, 'RoomNo' => '102', 'Date' => '2026-09-16',
            'Department' => 'HK', 'Outlet' => 'MB', 'BillServiceId' => $billPaid->Ma, 'BillEdit' => 0, 'Status' => 1,
        ]);
        // Task 562: bill HK chuyển từ phòng 205 của booking khác sang phòng 102 vẫn giữ RoomNo/BookingId gốc
        $hkTransferred = HousekeepingServiceBill::create([
            'BookingId' => $otherBooking->id, 'RoomNo' => '205', 'Date' => '2026-09-16',
            'Department' => 'HK', 'Outlet' => 'MB', 'BillServiceId' => $billTransferred->Ma, 'BillEdit' => 0, 'Status' => 1,
        ]);
        // Bill HK cùng số phòng 102 nhưng BillServiceId NULL hoặc thuộc booking khác — không được đóng!
        $hkOrphanNull = HousekeepingServiceBill::create([
            'BookingId' => $otherBooking->id, 'RoomNo' => '102', 'Date' => '2026-09-16',
            'Department' => 'HK', 'Outlet' => 'MB', 'BillServiceId' => null, 'BillEdit' => 0, 'Status' => 1,
        ]);
        $hkOtherBooking = HousekeepingServiceBill::create([
            'BookingId' => $otherBooking->id, 'RoomNo' => '102', 'Date' => '2026-09-16',
            'Department' => 'HK', 'Outlet' => 'MB', 'BillServiceId' => $billOtherBooking->Ma, 'BillEdit' => 0, 'Status' => 1,
        ]);

        $this->postJson("/api/bookings/{$this->booking->id}/settle-payment", [
            'folio_id' => '1',
            'booking_room_id' => $this->room->id,
            'service_bill_ids' => [$billPaid->Ma, $billTransferred->Ma],
            'payments' => [['payment_method_id' => 'CA', 'amount' => 300000]],
            'department_id' => 'FO',
            'date' => '2026-09-16',
            'open_time' => '10:00',
            'shift_id' => '1',
        ])->assertOk();

        $this->assertSame(2, (int) $hkOwn->fresh()->Status);
        $this->assertSame(2, (int) $hkTransferred->fresh()->Status, 'Bill HK đã chuyển phòng theo Task 562 phải được đóng');
        $this->assertSame(1, (int) $hkOrphanNull->fresh()->Status, 'Bill HK có BillServiceId NULL không được đóng nhầm');
        $this->assertSame(1, (int) $hkOtherBooking->fresh()->Status, 'Bill HK của booking khác cùng số phòng không được đóng nhầm');
    }

    public function test_pay005_master_settlement_rejects_bills_from_other_booking_or_room(): void
    {
        $otherBooking = Booking::create([
            'booking_code' => 'BK260916OTHER',
            'booking_name' => 'Khách Booking B',
            'booking_date' => '2026-09-16',
            'arrival_date' => '2026-09-15',
            'departure_date' => '2026-09-18',
            'created_by' => $this->user->username,
            'status' => Booking::STATUS_CHECKIN,
        ]);

        $foreignMasterBill = $this->createServiceBill([
            'Amount' => 400000,
            'RegisterId1' => (string) $otherBooking->id,
            'RegisterID2' => (string) $otherBooking->id,
            'RentalRoomId1' => null,
            'RentalRoomId2' => null,
        ]);
        $ownRoomBill = $this->createServiceBill(['Amount' => 300000]);
        $ownMasterBill = $this->createServiceBill([
            'Amount' => 600000,
            'RentalRoomId1' => null,
            'RentalRoomId2' => null,
        ]);

        // Master Booking A không được thanh toán bill của Booking B
        $this->postJson("/api/bookings/{$this->booking->id}/settle-payment", [
            'folio_id' => '1',
            'service_bill_ids' => [$foreignMasterBill->Ma],
            'payments' => [['payment_method_id' => 'CA', 'amount' => 400000]],
            'department_id' => 'FO',
            'date' => '2026-09-16',
            'open_time' => '10:00',
            'shift_id' => '1',
        ])->assertStatus(422);

        // Master Booking A không được thanh toán bill đang nằm ở folio phòng
        $this->postJson("/api/bookings/{$this->booking->id}/settle-payment", [
            'folio_id' => '1',
            'service_bill_ids' => [$ownRoomBill->Ma],
            'payments' => [['payment_method_id' => 'CA', 'amount' => 300000]],
            'department_id' => 'FO',
            'date' => '2026-09-16',
            'open_time' => '10:00',
            'shift_id' => '1',
        ])->assertStatus(422);

        $this->assertSame(1, (int) $foreignMasterBill->fresh()->Status);
        $this->assertSame(1, (int) $ownRoomBill->fresh()->Status);
        $this->assertDatabaseCount('sales_invoices', 0);

        // Thanh toán đúng bill Master của Booking A thành công
        $this->postJson("/api/bookings/{$this->booking->id}/settle-payment", [
            'folio_id' => '1',
            'service_bill_ids' => [$ownMasterBill->Ma],
            'payments' => [['payment_method_id' => 'CA', 'amount' => 600000]],
            'department_id' => 'FO',
            'date' => '2026-09-16',
            'open_time' => '10:00',
            'shift_id' => '1',
        ])->assertOk();

        $this->assertSame(2, (int) $ownMasterBill->fresh()->Status);
    }

    public function test_pay006_safe_fixes_payment_value_scope_empty_guard_deposit_refund_outlet_and_debt_date(): void
    {
        // 1. Không có bill và không có cọc -> chặn tạo SalesInvoice rỗng
        $this->postJson("/api/bookings/{$this->booking->id}/settle-payment", [
            'folio_id' => '1',
            'booking_room_id' => $this->room->id,
            'payments' => [['payment_method_id' => 'CA', 'amount' => 0]],
            'department_id' => 'FO',
            'date' => '2026-09-16',
            'open_time' => '10:00',
            'shift_id' => '1',
        ])->assertStatus(422)->assertJsonValidationErrors('payments');
        $this->assertDatabaseCount('sales_invoices', 0);

        // 2. Có cọc 300k + thanh toán bill 1tr (thêm 700k tiền mặt) -> payment_value vẫn giữ đúng 300k
        Payment::create([
            'booking_id' => $this->booking->id,
            'booking_room_id' => (string) $this->room->id,
            'date' => '2026-09-16',
            'amount' => 300000,
            'pack2' => Payment::PACK2_DEPOSIT,
            'folio_id' => 1,
            'payment_method_id' => 'CA',
            'status' => Payment::STATUS_PENDING,
            'edit_flag' => 0,
            'created_by' => $this->user->username,
        ]);
        $bill = $this->createServiceBill(['Amount' => 1000000]);

        $this->postJson("/api/bookings/{$this->booking->id}/settle-payment", [
            'folio_id' => '1',
            'booking_room_id' => $this->room->id,
            'payments' => [['payment_method_id' => 'CA', 'amount' => 700000]],
            'department_id' => 'AC',
            'date' => '2026-09-16',
            'open_time' => '10:00',
            'shift_id' => '1',
        ])->assertOk();

        $this->assertEquals(300000.0, (float) $this->booking->fresh()->payment_value);
        $acDeptInvoice = SalesInvoice::latest('id')->firstOrFail();
        $this->assertSame('RC', $acDeptInvoice->outlet, 'Bộ phận AC phải giữ outlet RC theo commit 2d2d7ad7');

        // 3. Hoàn tiền cọc chưa dùng (không có bill nhưng còn cọc ở Folio 2) vẫn hoạt động (PaymentModal)
        Payment::create([
            'booking_id' => $this->booking->id,
            'booking_room_id' => (string) $this->room->id,
            'date' => '2026-09-16',
            'amount' => 250000,
            'pack2' => Payment::PACK2_DEPOSIT,
            'folio_id' => 2,
            'payment_method_id' => 'CA',
            'status' => Payment::STATUS_PENDING,
            'edit_flag' => 0,
            'created_by' => $this->user->username,
        ]);
        $this->postJson("/api/bookings/{$this->booking->id}/settle-payment", [
            'folio_id' => '2',
            'booking_room_id' => $this->room->id,
            'payments' => [['payment_method_id' => 'CA', 'amount' => -250000, 'note' => 'Hoàn tiền đặt cọc']],
            'department_id' => 'FB',
            'date' => '2026-09-16',
            'open_time' => '10:15',
            'shift_id' => '1',
        ])->assertOk();
        $this->assertSame('FB', SalesInvoice::latest('id')->firstOrFail()->outlet);

        // 4. Giải trừ công nợ trước ngày tạo công nợ -> 422
        $acDebt = Payment::create([
            'booking_id' => $this->booking->id,
            'date' => '2026-09-15',
            'amount' => 500000,
            'payment_method_id' => 'AC',
            'payment_id' => '9999',
            'status' => Payment::STATUS_PAID,
            'edit_flag' => 0,
            'created_by' => $this->user->username,
        ]);
        $this->postJson("/api/payments/{$acDebt->id}/debt-settlements", [
            'payment_date' => '2026-09-14',
            'payment_method_id' => 'CA',
            'amount' => 100000,
        ])->assertStatus(422);
        $this->postJson("/api/payments/{$acDebt->id}/debt-settlements", [
            'payment_date' => '2026-09-15',
            'payment_method_id' => 'CA',
            'amount' => 100000,
        ])->assertStatus(201);
    }

    public function test_pay007_booking_store_validates_deposit_method_populates_shift_and_destroy_preserves_folio(): void
    {
        $regStatus = RegistrationStatus::create([
            'booking_status_id' => 20,
            'name' => 'Confirmed',
            'is_availability' => true,
        ]);
        $market = Market::create(['name' => 'FIT', 'code' => 'FIT']);
        $source = CustomerSource::create(['name' => 'Direct', 'code' => 'DIR']);

        $basePayload = [
            'booking_name' => 'BK Cọc PAY007',
            'company_id' => $this->company->id,
            'arrival_date' => '2026-10-10',
            'departure_date' => '2026-10-12',
            'num_of_days' => 2,
            'registration_status_id' => $regStatus->booking_status_id,
            'market_id' => $market->id,
            'customer_source_id' => $source->id,
            'room_allocations' => [[
                'roomClassId' => $this->roomClass->id,
                'quantity' => 1,
                'rooms' => [['roomClassId' => $this->roomClass->id, 'arrivalDate' => '2026-10-10', 'departureDate' => '2026-10-12']],
            ]],
        ];

        // Chặn hình thức AC, miễn phí CL, ngừng dùng OLD khi tạo booking kèm cọc
        foreach (['AC', 'CL', 'OLD'] as $invalidCode) {
            $this->postJson('/api/bookings', $basePayload + [
                'deposit_details' => [[
                    'amount' => 500000,
                    'paymentMethodId' => $invalidCode,
                    'date' => '16/09/2026',
                    'time' => '15:30',
                ]],
            ])->assertStatus(422);
        }

        // Tạo booking kèm cọc CA hợp lệ -> tự gán shift='2' (khớp 15:30)
        $res = $this->postJson('/api/bookings', $basePayload + [
            'deposit_details' => [[
                'amount' => 500000,
                'paymentMethodId' => 'CA',
                'date' => '16/09/2026',
                'time' => '15:30',
                'note' => 'Cọc đăng ký',
            ]],
        ])->assertSuccessful();

        $newBookingId = $res->json('data.id');
        $deposit = Payment::where('booking_id', $newBookingId)->firstOrFail();
        $this->assertSame('CA', $deposit->payment_method_id);
        $this->assertSame('2', (string) $deposit->shift);
        $this->assertEquals(500000.0, (float) Booking::findOrFail($newBookingId)->payment_value);

        // Xóa cọc Folio 2 -> dòng đảo giữ nguyên folio_id=2 và có shift
        $depositFolio2 = Payment::create([
            'booking_id' => $this->booking->id,
            'booking_room_id' => (string) $this->room->id,
            'date' => '2026-09-16',
            'amount' => 300000,
            'pack2' => Payment::PACK2_DEPOSIT,
            'folio_id' => 2,
            'payment_method_id' => 'CA',
            'status' => Payment::STATUS_PENDING,
            'edit_flag' => 0,
            'created_by' => $this->user->username,
        ]);
        $this->deleteJson("/api/payments/{$depositFolio2->id}", ['reason' => 'Hủy cọc folio 2'])->assertOk();
        $reversal = Payment::where('reversal_ref', $depositFolio2->id)->firstOrFail();
        $this->assertSame(2, (int) $reversal->folio_id);
        $this->assertEquals(-300000.0, (float) $reversal->amount);
        $this->assertNotNull($reversal->shift);
    }

    public function test_bill001_negates_negative_bills_legacy_total_amount0_and_transfer_negative_details_preserving_nulls(): void
    {
        // 1. Hủy bill âm phòng (-200k) có TotalAmount0=-200k và TotalAmount1=NULL
        $negRoomBill = $this->createServiceBill([
            'Amount' => -200000,
            'TotalAmount0' => -200000,
            'TotalAmount1' => null,
        ]);
        $this->postJson("/api/booking-rooms/{$this->room->id}/services/cancel", [
            'service_bill_ids' => [$negRoomBill->Ma],
            'reason' => 'Hủy bill âm',
        ])->assertOk();

        $revRoom = ServiceBill::where('Pack1', (string) $negRoomBill->Ma)->firstOrFail();
        $this->assertEquals(200000.0, (float) $revRoom->Amount);
        $this->assertEquals(200000.0, (float) $revRoom->TotalAmount0);
        $this->assertNull($revRoom->TotalAmount1, 'Cột NULL không được biến thành 0');

        // 2. Hủy bill âm Master (-150k)
        $negMasterBill = $this->createServiceBill([
            'Amount' => -150000,
            'TotalAmount0' => -150000,
            'RentalRoomId1' => null,
            'RentalRoomId2' => null,
        ]);
        $this->postJson("/api/booking-rooms/master-{$this->booking->id}/services/cancel", [
            'service_bill_ids' => [$negMasterBill->Ma],
            'reason' => 'Hủy bill âm master',
        ])->assertOk();
        $revMaster = ServiceBill::where('Pack1', (string) $negMasterBill->Ma)->firstOrFail();
        $this->assertEquals(150000.0, (float) $revMaster->Amount);
        $this->assertEquals(150000.0, (float) $revMaster->TotalAmount0);

        // 3. Chuyển bill (transferFolio) có dòng ServiceBillDetail âm (-100k trừ ăn sáng) -> dòng đảo detail phải là +100k
        Room::create([
            'room_number' => '103',
            'room_form_id' => $this->roomForm->id,
            'room_class_id' => $this->roomClass->id,
            'floor' => 1,
            'status' => 'occupied',
        ]);
        $targetRoom = BookingRoom::create([
            'booking_id' => $this->booking->id,
            'room_class_id' => $this->roomClass->id,
            'room_number' => '103',
            'arrival_date' => '2026-09-15',
            'departure_date' => '2026-09-18',
            'status' => BookingRoom::STATUS_CHECKED_IN,
        ]);
        $rmBill = $this->createServiceBill(['ServiceId' => 'RM', 'Amount' => 1000000, 'TotalAmount0' => 1000000]);
        ServiceBillDetail::create([
            'BillServiceId' => $rmBill->Ma, 'Ma' => 1, 'DepartmentId' => 'FO', 'ServiceId' => 'RM',
            'DescriptionServive' => 'Tiền phòng', 'Amount' => 1000000, 'Currency' => 'VND', 'Exchange' => 1,
        ]);
        ServiceBillDetail::create([
            'BillServiceId' => $rmBill->Ma, 'Ma' => 2, 'DepartmentId' => 'FO', 'ServiceId' => 'BF',
            'DescriptionServive' => 'Ăn sáng', 'Amount' => 100000, 'Currency' => 'VND', 'Exchange' => 1,
        ]);
        ServiceBillDetail::create([
            'BillServiceId' => $rmBill->Ma, 'Ma' => 3, 'DepartmentId' => 'FO', 'ServiceId' => 'RM',
            'DescriptionServive' => 'Trừ ăn sáng', 'Amount' => -100000, 'Currency' => 'VND', 'Exchange' => 1,
        ]);

        $this->patchJson("/api/booking-rooms/{$this->room->id}/services/folio", [
            'service_bill_ids' => [$rmBill->Ma],
            'target_booking_id' => $this->booking->id,
            'target_room_id' => $targetRoom->id,
        ])->assertOk();

        $negTransfer = ServiceBill::where('Status', 4)->where('Amount', -1000000)->firstOrFail();
        $this->assertEquals(-1000000.0, (float) $negTransfer->TotalAmount0);
        $negDetails = ServiceBillDetail::where('BillServiceId', $negTransfer->Ma)->orderBy('Ma')->get();
        $this->assertEquals(-1000000.0, (float) $negDetails[0]->Amount);
        $this->assertEquals(-100000.0, (float) $negDetails[1]->Amount);
        $this->assertEquals(100000.0, (float) $negDetails[2]->Amount, 'Chi tiết âm -100k khi chuyển bill phải đảo thành +100k');
    }

    public function test_bill002_safe_fixes_master_mirror_cleanup_vat_number_guard_and_bidirectional_adjustment_pack1(): void
    {
        // 1. VATNumber chặn hủy bill phòng, hủy bill master và điều chỉnh tiền phòng
        $vatRoomBill = $this->createServiceBill(['ServiceId' => 'RM', 'Amount' => 900000, 'VatId' => null, 'VATNumber' => '0001234']);
        $this->postJson("/api/booking-rooms/{$this->room->id}/services/cancel", [
            'service_bill_ids' => [$vatRoomBill->Ma],
            'reason' => 'Thử hủy bill có VATNumber',
        ])->assertStatus(422);

        $this->postJson("/api/bookings/{$this->booking->id}/adjust-room-rate", [
            'booking_room_id' => (string) $this->room->id,
            'service_date' => '2026-09-16',
            'rate' => 800000,
            'reason' => 'Thử điều chỉnh bill có VATNumber',
        ])->assertStatus(422);

        $vatMasterBill = $this->createServiceBill([
            'Amount' => 500000,
            'VatId' => null,
            'VATNumber' => '0005678',
            'RentalRoomId1' => null,
            'RentalRoomId2' => null,
        ]);
        $this->postJson("/api/booking-rooms/master-{$this->booking->id}/services/cancel", [
            'service_bill_ids' => [$vatMasterBill->Ma],
            'reason' => 'Thử hủy master có VATNumber',
        ])->assertStatus(422);

        // 2. Hủy bill Master dọn sạch BookingRoomService mirror không phải setup
        $masterBill = $this->createServiceBill([
            'ServiceId' => 'LA',
            'Amount' => 250000,
            'RentalRoomId1' => null,
            'RentalRoomId2' => null,
        ]);
        $mirror = BookingRoomService::create([
            'booking_room_id' => $this->room->id,
            'service_bill_id' => $masterBill->Ma,
            'service_code' => 'LA',
            'service_name' => 'Giặt ủi mirror',
            'service_date' => '2026-09-16',
            'quantity' => 1,
            'rate' => 250000,
            'total_amount' => 250000,
            'is_posted' => 1,
            'posted_at' => now()->subMinute(),
            'created_by' => $this->user->username,
        ]);
        $this->postJson("/api/booking-rooms/master-{$this->booking->id}/services/cancel", [
            'service_bill_ids' => [$masterBill->Ma],
            'reason' => 'Hủy bill master kèm mirror',
        ])->assertOk();
        $this->assertSoftDeleted('booking_room_services', ['id' => $mirror->id]);

        // 3. Điều chỉnh tiền phòng ghi Pack1 hai chiều giữa original và negative
        $foDept = \App\Models\Department::firstOrCreate(['code' => 'FO'], ['name' => 'Lễ tân']);
        HotelService::firstOrCreate(['code' => 'RM'], ['name' => 'Tiền phòng', 'department_id' => $foDept->id, 'service_charge' => 5, 'tax' => 8]);
        $rmOrig = $this->createServiceBill([
            'ServiceId' => 'RM',
            'Date' => '2026-09-15',
            'Amount' => 1200000,
            'TotalAmount0' => 1200000,
        ]);
        $adjRes = $this->postJson("/api/bookings/{$this->booking->id}/adjust-room-rate", [
            'booking_room_id' => (string) $this->room->id,
            'service_date' => '2026-09-15',
            'rate' => 1000000,
            'reason' => 'Giảm giá đêm đầu',
        ])->assertOk();

        $negId = $adjRes->json('data.negative_bill_id');
        $rmOrig->refresh();
        $negBill = ServiceBill::findOrFail($negId);
        $this->assertSame((string) $negId, (string) $rmOrig->Pack1);
        $this->assertSame((string) $rmOrig->Ma, (string) $negBill->Pack1);
        $this->assertSame((int) $rmOrig->Ma, (int) $negBill->AdjustmentBillId);
        $this->assertEquals(-1200000.0, (float) $negBill->TotalAmount0);
    }

    public function test_hk001_post_edit_and_reverse_housekeeping_bills_populate_net_total_tax_shift_foc_and_avoid_dup_cl(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-16 15:30:00', 'Asia/Ho_Chi_Minh'));
        try {
            HousekeepingOutlet::updateOrCreate(
                ['code' => 'MB'],
                [
                    'name' => 'Minibar',
                    'service_code' => 'MB',
                    'default_service_charge_percent' => 5,
                    'default_special_tax_percent' => 0,
                    'default_tax_percent' => 8,
                    'is_active' => true,
                ]
            );
            $category = ProductCategory::create(['name' => 'Minibar', 'outlet' => 'MB']);
            $product = Product::create([
                'product_category_id' => $category->id,
                'name' => 'Nước suối',
                'price' => 50000,
                'service_charge_percent' => 5,
                'special_tax_percent' => 0,
                'tax_percent' => 8,
                'open_key' => true,
            ]);

            // 1. Bill HK thường (có thuế/phí): ghi đủ BillTotalAmount (NET), BillServicesChargeAmount, BillTaxAmount, BillTime, BillShift=2, FOCType=0
            $this->postJson('/api/booking-room-services/post-housekeeping-bill', [
                'booking_room_id' => $this->room->id,
                'posting_source' => 'HK',
                'service_date' => '2026-09-16',
                'folio' => 1,
                'is_free' => false,
                'bills' => [[
                    'group' => 'MB',
                    'items' => [[
                        'id' => $product->id, 'name' => $product->name, 'qty' => 2,
                        'price' => 50000, 'original_rate' => 50000, 'net_price' => 50000, 'total_amount' => 100000,
                        'service_charge' => 5, 'special_tax' => 0, 'tax' => 8,
                    ]],
                ]],
            ])->assertSuccessful();

            $paidHk = HousekeepingServiceBill::latest('Ma')->firstOrFail();
            $this->assertEquals(100000.0, (float) $paidHk->BillAmount);
            $this->assertEquals(100000.0, (float) $paidHk->BillTotalAmount);
            $this->assertEquals(100000.0, (float) $paidHk->BillOriginalAmount);
            $this->assertSame(0, (int) $paidHk->FOCType);
            $this->assertSame('15:30', $paidHk->BillTime);
            $this->assertSame(2, (int) $paidHk->BillShift);
            $this->assertGreaterThan(0.0, (float) $paidHk->BillServicesChargeAmount);
            $this->assertGreaterThan(0.0, (float) $paidHk->BillTaxAmount);

            // Hủy bill HK vào ngày/ca mới -> dòng đảo HK được đóng dấu Date/BillTime/BillShift/BillUsername theo ngày hệ thống
            SystemDateRoll::create([
                'system_date' => '2026-09-17',
                'actual_date' => '2026-09-17',
                'shift' => '1',
                'username' => $this->user->username,
            ]);
            Carbon::setTestNow(Carbon::parse('2026-09-17 09:15:00', 'Asia/Ho_Chi_Minh'));
            $this->postJson("/api/housekeeping/service-bills/{$paidHk->Ma}/cancel", ['reason' => 'Khách không dùng'])->assertOk();
            $revHk = HousekeepingServiceBill::where('Ma', '!=', $paidHk->Ma)->latest('Ma')->firstOrFail();
            $this->assertSame('2026-09-17', Carbon::parse($revHk->Date)->toDateString());
            $this->assertSame('09:15', $revHk->BillTime);
            $this->assertSame(1, (int) $revHk->BillShift);
            $this->assertSame($this->user->username, $revHk->BillUsername);
            $this->assertEquals(-100000.0, (float) $revHk->BillTotalAmount);

            // 2. Bill HK miễn phí (client gửi total_amount=50000) -> server ép NET=0 trên ServiceBill, HK header & detail; giữ Original=50000 & Discount=100%; CL dùng shift ca 2
            Carbon::setTestNow(Carbon::parse('2026-09-17 16:00:00', 'Asia/Ho_Chi_Minh'));
            $this->postJson('/api/booking-room-services/post-housekeeping-bill', [
                'booking_room_id' => $this->room->id,
                'posting_source' => 'FO',
                'service_date' => '2026-09-17',
                'folio' => 1,
                'is_free' => true,
                'bills' => [[
                    'group' => 'MB',
                    'items' => [[
                        'id' => $product->id, 'name' => $product->name, 'qty' => 1,
                        'price' => 50000, 'original_rate' => 50000, 'net_price' => 50000, 'total_amount' => 50000,
                        'service_charge' => 5, 'special_tax' => 0, 'tax' => 8,
                    ]],
                ]],
            ])->assertSuccessful();

            $freeHk = HousekeepingServiceBill::latest('Ma')->firstOrFail();
            $freeSb = ServiceBill::findOrFail($freeHk->BillServiceId);
            $freeHkDetail = HousekeepingServiceBillDetail::where('BillId', $freeHk->Ma)->sole();
            $freeSbDetail = ServiceBillDetail::where('BillServiceId', $freeSb->Ma)->sole();
            $clPayment = Payment::where('payment_id', $freeSb->PaymentId)->sole();

            $this->assertEquals(0.0, (float) $freeSb->Amount);
            $this->assertEquals(0.0, (float) $freeHk->BillAmount);
            $this->assertEquals(0.0, (float) $freeHk->BillTotalAmount, 'BillTotalAmount phải là NET 0 khi miễn phí');
            $this->assertEquals(50000.0, (float) $freeHk->BillOriginalAmount);
            $this->assertEquals(50000.0, (float) $freeHk->BillDiscountAmount);
            $this->assertEquals(100.0, (float) $freeHk->BillDiscount);
            $this->assertSame(1, (int) $freeHk->FOCType);
            $this->assertSame(2, (int) $freeHk->BillShift);
            $this->assertEquals(0.0, (float) $freeHkDetail->TotalAmount);
            $this->assertEquals(100.0, (float) $freeHkDetail->Discount);
            $this->assertEquals(0.0, (float) $freeSbDetail->Amount);
            $this->assertSame('2', (string) $clPayment->shift);

            // 3. Chỉnh sửa lại chính bill miễn phí đó -> KHÔNG tạo trùng dòng Payment CL và KHÔNG nhảy số settlement sequence
            $seqBeforeEdit = PaymentSequence::where('sequence_key', 'settlement')->value('current_value');
            $this->postJson('/api/booking-room-services/post-housekeeping-bill', [
                'booking_room_id' => $this->room->id,
                'service_bill_id' => $freeSb->Ma,
                'posting_source' => 'FO',
                'service_date' => '2026-09-17',
                'folio' => 1,
                'is_free' => true,
                'note' => 'Cập nhật ghi chú FOC',
                'bills' => [[
                    'group' => 'MB',
                    'items' => [[
                        'id' => $product->id, 'name' => $product->name, 'qty' => 2,
                        'price' => 50000, 'original_rate' => 50000, 'net_price' => 50000, 'total_amount' => 100000,
                        'service_charge' => 5, 'special_tax' => 0, 'tax' => 8,
                    ]],
                ]],
            ])->assertSuccessful();

            $this->assertSame(1, Payment::where('payment_method_id', 'CL')->count(), 'Sửa bill miễn phí không được sinh thêm dòng CL trùng');
            $this->assertSame($seqBeforeEdit, PaymentSequence::where('sequence_key', 'settlement')->value('current_value'));
            $this->assertEquals(100000.0, (float) $freeHk->fresh()->BillOriginalAmount);
            $this->assertEquals(0.0, (float) $freeHk->fresh()->BillTotalAmount);

            // 4. Bỏ check miễn phí (is_free: true -> false) -> đảo dòng CL cũ, nhả PaymentId và đưa bill về Status=1 (chưa thanh toán)
            $this->postJson('/api/booking-room-services/post-housekeeping-bill', [
                'booking_room_id' => $this->room->id,
                'service_bill_id' => $freeSb->Ma,
                'posting_source' => 'FO',
                'service_date' => '2026-09-17',
                'folio' => 1,
                'is_free' => false,
                'bills' => [[
                    'group' => 'MB',
                    'items' => [[
                        'id' => $product->id, 'name' => $product->name, 'qty' => 2,
                        'price' => 50000, 'original_rate' => 50000, 'net_price' => 50000,
                        // Bỏ trống total_amount để kiểm tra nhân đúng qty * net_price = 100000
                    ]],
                ]],
            ])->assertSuccessful();

            $freeSb->refresh();
            $freeHk->refresh();
            $this->assertNull($freeSb->PaymentId);
            $this->assertSame(1, (int) $freeSb->Status);
            $this->assertEquals(100000.0, (float) $freeSb->Amount);
            $this->assertSame(1, (int) $freeHk->Status);
            $this->assertSame(0, (int) $freeHk->FOCType);
            $this->assertEquals(100000.0, (float) $freeHk->BillTotalAmount);
            $this->assertSame(0, Payment::where('payment_method_id', 'CL')->where('edit_flag', 0)->count(), 'Dòng CL cũ phải được hủy');
            $this->assertSame(2, Payment::withTrashed()->where('payment_method_id', 'CL')->where('edit_flag', 1)->count(), 'Phải có đủ cặp dòng gốc + dòng đảo CL');

            // 5. Không được sửa bill HK đã thanh toán CA hoặc đã xuất VAT hoặc đã hủy
            $this->postJson("/api/bookings/{$this->booking->id}/settle-payment", [
                'folio_id' => '1', 'booking_room_id' => $this->room->id,
                'service_bill_ids' => [$freeSb->Ma],
                'payments' => [['payment_method_id' => 'CA', 'amount' => 100000]],
                'department_id' => 'FO', 'date' => '2026-09-17', 'open_time' => '16:10', 'shift_id' => '2',
            ])->assertOk();

            $this->postJson('/api/booking-room-services/post-housekeeping-bill', [
                'booking_room_id' => $this->room->id,
                'service_bill_id' => $freeSb->Ma,
                'posting_source' => 'FO',
                'service_date' => '2026-09-17',
                'folio' => 1,
                'is_free' => true,
                'bills' => [[
                    'group' => 'MB',
                    'items' => [['id' => $product->id, 'name' => $product->name, 'qty' => 1, 'price' => 50000]],
                ]],
            ])->assertStatus(422);

            $vatHkSb = $this->createServiceBill(['ServiceId' => 'MB', 'Amount' => 50000, 'VATNumber' => 'VAT-HK-1']);
            $this->postJson('/api/booking-room-services/post-housekeeping-bill', [
                'booking_room_id' => $this->room->id,
                'service_bill_id' => $vatHkSb->Ma,
                'posting_source' => 'FO',
                'service_date' => '2026-09-17',
                'folio' => 1,
                'is_free' => false,
                'bills' => [[
                    'group' => 'MB',
                    'items' => [['id' => $product->id, 'name' => $product->name, 'qty' => 1, 'price' => 50000]],
                ]],
            ])->assertStatus(422);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_review_edge_cases_transferred_master_bill_non_positive_bill_ids_empty_status_and_deposit_time(): void
    {
        // 1. Bill Master chuyển từ Booking A sang Booking B (RegisterId1=A, RegisterID2=B, RentalRoomId1/2=NULL) -> Booking A không được thanh toán
        $bookingB = Booking::create([
            'booking_code' => 'BK260916EDGE',
            'booking_name' => 'Booking B Edge',
            'booking_date' => '2026-09-16',
            'arrival_date' => '2026-09-15',
            'departure_date' => '2026-09-18',
            'created_by' => $this->user->username,
            'status' => Booking::STATUS_CHECKIN,
        ]);
        $transferredMasterBill = $this->createServiceBill([
            'Amount' => 700000,
            'RegisterId1' => (string) $this->booking->id,
            'RegisterID2' => (string) $bookingB->id,
            'RentalRoomId1' => null,
            'RentalRoomId2' => null,
        ]);
        $this->postJson("/api/bookings/{$this->booking->id}/settle-payment", [
            'folio_id' => '1',
            'service_bill_ids' => [$transferredMasterBill->Ma],
            'payments' => [['payment_method_id' => 'CA', 'amount' => 700000]],
            'department_id' => 'FO', 'date' => '2026-09-16', 'open_time' => '10:00', 'shift_id' => '1',
        ])->assertStatus(422);
        $this->assertSame(1, (int) $transferredMasterBill->fresh()->Status);

        // 2. service_bill_ids chứa 0 hoặc số âm -> chặn 422 (không rơi vào nhánh thanh toán toàn bộ folio)
        $roomBill = $this->createServiceBill(['Amount' => 300000]);
        $this->postJson("/api/bookings/{$this->booking->id}/settle-payment", [
            'folio_id' => '1', 'booking_room_id' => $this->room->id,
            'service_bill_ids' => [0],
            'payments' => [['payment_method_id' => 'CA', 'amount' => 300000]],
            'department_id' => 'FO', 'date' => '2026-09-16', 'open_time' => '10:00', 'shift_id' => '1',
        ])->assertStatus(422)->assertJsonValidationErrors('service_bill_ids.0');
        $this->assertSame(1, (int) $roomBill->fresh()->Status);

        // 3. GET /api/sales-invoices?status= (chuỗi rỗng bị ConvertEmptyStringsToNull đổi thành null) vẫn trả hóa đơn hiệu lực và loại status=3
        $this->postJson("/api/bookings/{$this->booking->id}/settle-payment", [
            'folio_id' => '1', 'booking_room_id' => $this->room->id,
            'service_bill_ids' => [$roomBill->Ma],
            'payments' => [['payment_method_id' => 'CA', 'amount' => 300000]],
            'date' => '2026-09-16', 'open_time' => '10:00', 'shift_id' => '1',
        ])->assertOk();
        $this->assertSame('RC', SalesInvoice::latest('id')->firstOrFail()->outlet, 'Không truyền department_id (mặc định MR) phải giữ outlet RC');
        $emptyStatusRes = $this->getJson('/api/sales-invoices?status=')->assertOk();
        $this->assertSame(1, $emptyStatusRes->json('summary.total_invoices'));

        // 4. BookingController::store validate giờ đặt cọc ('9:45' -> 09:45:00 ca 1; 'abc' -> 422)
        $regStatus = RegistrationStatus::create(['booking_status_id' => 21, 'name' => 'Confirmed 21', 'is_availability' => true]);
        $market = Market::create(['name' => 'FIT 2', 'code' => 'FIT2']);
        $source = CustomerSource::create(['name' => 'Direct 2', 'code' => 'DIR2']);
        $payload = [
            'booking_name' => 'BK Time Edge', 'company_id' => $this->company->id,
            'arrival_date' => '2026-10-20', 'departure_date' => '2026-10-22', 'num_of_days' => 2,
            'registration_status_id' => $regStatus->booking_status_id, 'market_id' => $market->id, 'customer_source_id' => $source->id,
            'room_allocations' => [['roomClassId' => $this->roomClass->id, 'quantity' => 1, 'rooms' => [['roomClassId' => $this->roomClass->id, 'arrivalDate' => '2026-10-20', 'departureDate' => '2026-10-22']]]],
        ];
        foreach (['abc', '25:99'] as $badTime) {
            $this->postJson('/api/bookings', $payload + [
                'deposit_details' => [['amount' => 200000, 'paymentMethodId' => 'CA', 'date' => '16/09/2026', 'time' => $badTime]],
            ])->assertStatus(422);
        }

        $okRes = $this->postJson('/api/bookings', $payload + [
            'deposit_details' => [['amount' => 200000, 'paymentMethodId' => 'CA', 'date' => '16/09/2026', 'time' => '9:45']],
        ])->assertSuccessful();
        $dep = Payment::where('booking_id', $okRes->json('data.id'))->firstOrFail();
        $this->assertSame('09:45:00', $dep->open_time);
        $this->assertSame('1', (string) $dep->shift);
    }
}
