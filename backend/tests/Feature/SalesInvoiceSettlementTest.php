<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingRoom;
use App\Models\Company;
use App\Models\Guest;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\PaymentSequence;
use App\Models\SalesInvoice;
use App\Models\Shift;
use App\Models\ServiceBill;
use App\Models\SystemDateRoll;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SalesInvoiceSettlementTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Booking $booking;
    private BookingRoom $room;
    private Guest $guest;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['username' => 'reception_user']);
        $role = \App\Models\Role::firstOrCreate(['code' => 'admin_test'], ['name' => 'Admin test', 'level' => 1, 'is_active' => true]);
        $perm = \App\Models\Permission::firstOrCreate(['code' => 'fo.payment.create'], ['name' => 'fo.payment.create', 'module' => 'FO']);
        $role->permissions()->syncWithoutDetaching([$perm->id]);
        foreach (['fo.bill.create', 'fo.deposit.create', 'fo.deposit.edit', 'fo.deposit.delete'] as $depositCode) {
            $role->permissions()->syncWithoutDetaching([\App\Models\Permission::firstOrCreate(['code' => $depositCode], ['name' => $depositCode, 'module' => 'FO'])->id]);
        }
        $this->user->roles()->attach($role->id);

        $this->actingAs($this->user);

        SystemDateRoll::create([
            'system_date' => '2026-09-16',
            'actual_date' => '2026-09-16',
            'shift'       => '1',
            'username'    => $this->user->username,
        ]);

        Shift::create(['name' => '1', 'start_time' => '06:00:00', 'end_time' => '14:00:00']);
        Shift::create(['name' => '2', 'start_time' => '14:00:00', 'end_time' => '22:00:00']);
        Shift::create(['name' => '3', 'start_time' => '22:00:00', 'end_time' => '06:00:00']);

        PaymentMethod::create(['code' => 'CA', 'name' => 'Tiền mặt', 'payment_group' => 1]);
        PaymentMethod::create(['code' => 'CK', 'name' => 'Chuyển khoản', 'payment_group' => 1]);

        PaymentSequence::firstOrCreate(
            ['sequence_key' => 'settlement'],
            ['current_value' => 9000]
        );
        PaymentSequence::firstOrCreate(
            ['sequence_key' => 'sales_invoice'],
            ['current_value' => 5000]
        );

        DB::table('booking_statuses')->insertOrIgnore([
            ['id' => 0, 'name' => 'Reservation'],
            ['id' => 1, 'name' => 'Checked In'],
            ['id' => 2, 'name' => 'Checked Out'],
            ['id' => 3, 'name' => 'Deleted'],
        ]);

        $this->booking = Booking::create([
            'booking_code'   => 'BK260916001',
            'booking_name'   => 'Nguyễn Văn Test',
            'booking_date'   => '2026-09-16',
            'arrival_date'   => '2026-09-16',
            'departure_date' => '2026-09-17',
            'created_by'     => $this->user->username,
            'status'         => Booking::STATUS_CHECKIN,
        ]);

        $this->guest = Guest::create([
            'full_name' => 'Nguyễn Văn Test',
            'phone'     => '0901234567',
        ]);

        $form = \App\Models\RoomForm::create(['name' => 'Standard']);
        $class = \App\Models\RoomClass::create([
            'code'      => 'STD',
            'name'      => 'Standard',
            'is_active' => true,
        ]);
        \App\Models\Room::create([
            'room_number'   => '102',
            'room_form_id'  => $form->id,
            'room_class_id' => $class->id,
            'floor'         => 1,
            'status'        => 'occupied',
        ]);

        $this->room = BookingRoom::create([
            'booking_id'     => $this->booking->id,
            'room_class_id'  => $class->id,
            'room_number'    => '102',
            'arrival_date'   => '2026-09-16',
            'departure_date' => '2026-09-17',
            'status'         => BookingRoom::STATUS_CHECKED_IN,
        ]);
    }

    public function test_settlement_creates_sales_invoice_record_with_tax_breakdown_and_links(): void
    {
        // 1. Tạo 2 dịch vụ:
        // Service 1: 1.000.000 VND, ServiceCharge 5%, Tax 8%
        $bill1 = ServiceBill::create([
            'Guest'          => 'Nguyễn Văn Test',
            'DepartmentId'   => 'FO',
            'ServiceId'      => 'LA',
            'Username'       => $this->user->username,
            'Date'           => '2026-09-16',
            'OpenTime'       => '08:00:00',
            'Amount'         => 1000000,
            'ServiceCharge'  => 5,
            'SpecialTax'     => 0,
            'Tax'            => 8,
            'Exchange'       => 1,
            'Edit'           => 0,
            'Status'         => 1,
            'Folio'          => '1',
            'RentalRoomId1'  => (string) $this->room->id,
            'RentalRoomId2'  => (string) $this->room->id,
            'RegisterId1'    => (string) $this->booking->id,
            'RegisterID2'    => (string) $this->booking->id,
        ]);

        // Service 2: 500.000 VND, không thuế phí
        $bill2 = ServiceBill::create([
            'Guest'          => 'Nguyễn Văn Test',
            'DepartmentId'   => 'FO',
            'ServiceId'      => 'FB',
            'Username'       => $this->user->username,
            'Date'           => '2026-09-16',
            'OpenTime'       => '09:00:00',
            'Amount'         => 500000,
            'ServiceCharge'  => 0,
            'SpecialTax'     => 0,
            'Tax'            => 0,
            'Exchange'       => 1,
            'Edit'           => 0,
            'Status'         => 1,
            'Folio'          => '1',
            'RentalRoomId1'  => (string) $this->room->id,
            'RentalRoomId2'  => (string) $this->room->id,
            'RegisterId1'    => (string) $this->booking->id,
            'RegisterID2'    => (string) $this->booking->id,
        ]);

        // Tổng tiền cần thanh toán = 1.500.000 VND
        $response = $this->postJson("/api/bookings/{$this->booking->id}/settle-payment", [
            'folio_id'        => '1',
            'booking_room_id' => $this->room->id,
            'payments'        => [
                ['payment_method_id' => 'CA', 'amount' => 1500000, 'note' => 'Tiền mặt'],
            ],
            'department_id'   => 'FO',
        ]);

        $response->assertOk();
        $response->assertJsonPath('success', true);

        // 2. Kiểm tra bản ghi trong bảng vật lý sales_invoices
        $salesInvoice = SalesInvoice::where('booking_id', $this->booking->id)->first();
        $this->assertNotNull($salesInvoice);
        $this->assertEquals(1500000, (float) $salesInvoice->amount);
        $this->assertEquals('00005001', $salesInvoice->bill_id);
        $this->assertEquals('R:102', $salesInvoice->room);
        $this->assertEquals(1, $salesInvoice->status);

        // Kiểm tra đẳng thức công thức: OriginalRate + Tax + ServiceChargeAmount = Amount
        $sum = (float) $salesInvoice->original_rate + (float) $salesInvoice->tax + (float) $salesInvoice->service_charge_amount;
        $this->assertEqualsWithDelta(1500000.0, $sum, 0.05);

        // 3. Kiểm tra mối quan hệ 3 bảng vật lý: service_bills.InvoiceId = payments.invoice_id = sales_invoices.id
        $bill1->refresh();
        $bill2->refresh();
        $this->assertEquals((string) $salesInvoice->id, (string) $bill1->InvoiceId);
        $this->assertEquals((string) $salesInvoice->id, (string) $bill2->InvoiceId);

        $payment = Payment::where('booking_id', $this->booking->id)->first();
        $this->assertNotNull($payment);
        $this->assertEquals($salesInvoice->id, $payment->invoice_id);

        // Kiểm tra Eloquent Relationships
        $this->assertEquals($salesInvoice->id, $payment->salesInvoice->id);
        $this->assertCount(2, $salesInvoice->serviceBills);
        $this->assertCount(1, $salesInvoice->payments);
    }

    public function test_zero_balance_settlement_creates_one_zero_payment_and_closes_bill_using_deposit(): void
    {
        $bill = ServiceBill::create([
            'Guest' => 'Nguyễn Văn Test', 'DepartmentId' => 'FO', 'ServiceId' => 'LA',
            'Username' => $this->user->username, 'Date' => '2026-09-16', 'OpenTime' => '08:00:00',
            'Amount' => 500000, 'Exchange' => 1, 'Edit' => 0, 'Status' => 1, 'Folio' => '1',
            'RegisterId1' => (string) $this->booking->id, 'RentalRoomId1' => (string) $this->room->id,
            'RegisterID2' => (string) $this->booking->id, 'RentalRoomId2' => (string) $this->room->id,
        ]);
        $deposit = Payment::create([
            'booking_id' => $this->booking->id, 'booking_room_id' => (string) $this->room->id,
            'date' => '2026-09-16', 'amount' => 500000, 'pack2' => Payment::PACK2_DEPOSIT,
            'folio_id' => 1, 'payment_method_id' => 'CA', 'status' => Payment::STATUS_PENDING,
            'edit_flag' => 0, 'created_by' => $this->user->username,
        ]);

        $this->postJson("/api/bookings/{$this->booking->id}/settle-payment", [
            'folio_id' => '1', 'booking_room_id' => $this->room->id,
            'payments' => [['payment_method_id' => 'CA', 'amount' => 0]],
            'service_bill_ids' => [$bill->Ma], 'department_id' => 'FO',
            'date' => '2026-09-16', 'open_time' => '10:00', 'shift_id' => '1',
            'zero_balance_close' => true,
        ])->assertOk()->assertJsonPath('success', true);

        $bill->refresh();
        $deposit->refresh();
        $salesInvoice = SalesInvoice::where('booking_id', $this->booking->id)->firstOrFail();
        $zeroPayment = Payment::where('booking_id', $this->booking->id)
            ->whereNull('pack2')->whereNull('pack4')->firstOrFail();

        $this->assertSame(2, (int) $bill->Status);
        $this->assertSame((string) $salesInvoice->id, (string) $bill->InvoiceId);
        $this->assertSame(2, (int) $deposit->status);
        $this->assertSame((string) $zeroPayment->payment_id, (string) $deposit->payment_id);
        $this->assertSame((string) $salesInvoice->id, (string) $deposit->invoice_id);
        $this->assertEquals(0, (float) $zeroPayment->amount);
        $this->assertSame((string) $salesInvoice->id, (string) $zeroPayment->invoice_id);
        $this->assertEquals(500000, (float) $salesInvoice->amount);
    }

    public function test_zero_balance_settlement_closes_a_zero_amount_bill_without_deposit(): void
    {
        $bill = ServiceBill::create([
            'Guest' => 'Nguyễn Văn Test', 'DepartmentId' => 'FO', 'ServiceId' => 'MB',
            'Username' => $this->user->username, 'Date' => '2026-09-16', 'OpenTime' => '08:00:00',
            'Amount' => 0, 'Exchange' => 1, 'Edit' => 0, 'Status' => 1, 'Folio' => '1',
            'RegisterId1' => (string) $this->booking->id, 'RentalRoomId1' => (string) $this->room->id,
            'RegisterID2' => (string) $this->booking->id, 'RentalRoomId2' => (string) $this->room->id,
        ]);

        $this->postJson("/api/bookings/{$this->booking->id}/settle-payment", [
            'folio_id' => '1', 'booking_room_id' => $this->room->id,
            'payments' => [['payment_method_id' => 'CA', 'amount' => 0]],
            'service_bill_ids' => [$bill->Ma], 'department_id' => 'FO',
            'date' => '2026-09-16', 'open_time' => '10:00', 'shift_id' => '1',
            'zero_balance_close' => true,
        ])->assertOk()->assertJsonPath('success', true);

        $bill->refresh();
        $salesInvoice = SalesInvoice::where('booking_id', $this->booking->id)->firstOrFail();
        $this->assertSame(2, (int) $bill->Status);
        $this->assertSame((string) $salesInvoice->id, (string) $bill->InvoiceId);
        $this->assertEquals(0, (float) $salesInvoice->amount);
    }

    public function test_zero_payment_cannot_create_an_invoice_without_an_unpaid_service_bill(): void
    {
        $this->postJson("/api/bookings/{$this->booking->id}/settle-payment", [
            'folio_id' => '1', 'booking_room_id' => $this->room->id,
            'payments' => [['payment_method_id' => 'CA', 'amount' => 0]],
            'department_id' => 'FO', 'date' => '2026-09-16', 'open_time' => '10:00', 'shift_id' => '1',
            'zero_balance_close' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors('payments');

        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('sales_invoices', 0);
    }

    public function test_settlement_persists_the_selected_shift_and_rejects_a_time_from_another_shift(): void
    {
        $bill = ServiceBill::create([
            'Guest' => 'Nguyễn Văn Test', 'DepartmentId' => 'FO', 'ServiceId' => 'LA',
            'Username' => $this->user->username, 'Date' => '2026-09-16', 'OpenTime' => '08:00:00',
            'Amount' => 500000, 'Exchange' => 1, 'Edit' => 0, 'Status' => 1, 'Folio' => '1',
            'RegisterId1' => (string) $this->booking->id, 'RentalRoomId1' => (string) $this->room->id,
            'RegisterID2' => (string) $this->booking->id, 'RentalRoomId2' => (string) $this->room->id,
        ]);

        $basePayload = [
            'folio_id' => '1', 'booking_room_id' => $this->room->id,
            'payments' => [['payment_method_id' => 'CA', 'amount' => 500000]],
            'service_bill_ids' => [$bill->Ma], 'department_id' => 'FO',
            'date' => '2026-09-16', 'open_time' => '15:58',
        ];

        $this->postJson("/api/bookings/{$this->booking->id}/settle-payment", $basePayload + ['shift_id' => '1'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('shift_id');
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('sales_invoices', 0);

        $this->postJson("/api/bookings/{$this->booking->id}/settle-payment", $basePayload + ['shift_id' => '2'])
            ->assertSuccessful();

        $payment = Payment::where('booking_id', $this->booking->id)->firstOrFail();
        $invoice = SalesInvoice::where('booking_id', $this->booking->id)->firstOrFail();
        $this->assertSame('2', (string) $payment->shift);
        $this->assertSame('15:58', substr((string) $payment->open_time, 0, 5));
        $this->assertSame('2', (string) $invoice->ca);
    }

    public function test_settlement_is_rejected_when_no_shift_is_configured(): void
    {
        Shift::query()->delete();
        $bill = ServiceBill::create([
            'Guest' => 'Nguyễn Văn Test', 'DepartmentId' => 'FO', 'ServiceId' => 'LA',
            'Username' => $this->user->username, 'Date' => '2026-09-16', 'OpenTime' => '08:00:00',
            'Amount' => 500000, 'Exchange' => 1, 'Edit' => 0, 'Status' => 1, 'Folio' => '1',
            'RegisterId1' => (string) $this->booking->id, 'RentalRoomId1' => (string) $this->room->id,
            'RegisterID2' => (string) $this->booking->id, 'RentalRoomId2' => (string) $this->room->id,
        ]);

        $this->postJson("/api/bookings/{$this->booking->id}/settle-payment", [
            'folio_id' => '1', 'booking_room_id' => $this->room->id,
            'payments' => [['payment_method_id' => 'CA', 'amount' => 500000]],
            'service_bill_ids' => [$bill->Ma], 'department_id' => 'FO',
            'date' => '2026-09-16', 'open_time' => '10:00', 'shift_id' => '1',
        ])->assertUnprocessable()->assertJsonValidationErrors('shift_id');

        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('sales_invoices', 0);
    }

    public function test_settlement_accepts_a_date_after_the_booking_stay(): void
    {
        // Khách đã checkout (ở 10–12/09) rồi mới thanh toán vào ngày hệ thống 16/09: không ràng theo giai đoạn ở.
        $this->booking->update(['arrival_date' => '2026-09-10', 'departure_date' => '2026-09-12']);
        $this->room->update(['arrival_date' => '2026-09-10', 'departure_date' => '2026-09-12']);
        $bill = ServiceBill::create([
            'Guest' => 'Nguyễn Văn Test', 'DepartmentId' => 'FO', 'ServiceId' => 'LA',
            'Username' => $this->user->username, 'Date' => '2026-09-11', 'OpenTime' => '08:00:00',
            'Amount' => 500000, 'Exchange' => 1, 'Edit' => 0, 'Status' => 1, 'Folio' => '1',
            'RegisterId1' => (string) $this->booking->id, 'RentalRoomId1' => (string) $this->room->id,
            'RegisterID2' => (string) $this->booking->id, 'RentalRoomId2' => (string) $this->room->id,
        ]);

        $this->postJson("/api/bookings/{$this->booking->id}/settle-payment", [
            'folio_id' => '1', 'booking_room_id' => $this->room->id,
            'payments' => [['payment_method_id' => 'CA', 'amount' => 500000]],
            'service_bill_ids' => [$bill->Ma], 'department_id' => 'FO',
            'date' => '2026-09-16', 'open_time' => '10:00', 'shift_id' => '1',
        ])->assertSuccessful();

        $this->assertDatabaseHas('payments', ['booking_id' => $this->booking->id, 'amount' => 500000]);
    }

    public function test_virtual_folio_settlement_accepts_payment_without_guest_or_stay_date_bounds(): void
    {
        $virtualBooking = Booking::create([
            'booking_code' => 'BK260830V001',
            'booking_name' => 'PHÒNG ẢO 004',
            'booking_date' => '2026-08-30',
            'arrival_date' => '2026-08-30',
            'departure_date' => '2026-08-31',
            'created_by' => $this->user->username,
            'status' => Booking::STATUS_RESERVATION,
            'is_service_only' => true,
        ]);
        \App\Models\Room::create([
            'room_number' => '004',
            'room_form_id' => DB::table('rooms')->where('room_number', '102')->value('room_form_id'),
            'room_class_id' => $this->room->room_class_id,
            'floor' => '0',
            'is_internal' => true,
        ]);
        $virtualRoom = BookingRoom::create([
            'booking_id' => $virtualBooking->id,
            'room_class_id' => $this->room->room_class_id,
            'room_number' => '004',
            'arrival_date' => '2026-08-30',
            'departure_date' => '2026-08-31',
            'status' => BookingRoom::STATUS_BOOKED,
        ]);
        $bill = ServiceBill::create([
            'Guest' => 'PHÒNG ẢO 004',
            'DepartmentId' => 'FO',
            'ServiceId' => 'LA',
            'Username' => $this->user->username,
            'Date' => '2026-09-16',
            'OpenTime' => '09:00:00',
            'Amount' => 250000,
            'Exchange' => 1,
            'Edit' => 0,
            'Status' => 1,
            'Folio' => '1',
            'RegisterId1' => (string) $virtualBooking->id,
            'RegisterID2' => (string) $virtualBooking->id,
            'RentalRoomId1' => (string) $virtualRoom->id,
            'RentalRoomId2' => (string) $virtualRoom->id,
        ]);

        $this->postJson("/api/bookings/{$virtualBooking->id}/settle-payment", [
            'folio_id' => '1',
            'booking_room_id' => $virtualRoom->id,
            'payments' => [['payment_method_id' => 'CA', 'amount' => 250000]],
            'service_bill_ids' => [$bill->Ma],
            'department_id' => 'FO',
            'date' => '2026-09-16',
            'open_time' => '10:00',
            'shift_id' => '1',
        ])->assertOk()->assertJsonPath('success', true);

        $this->assertDatabaseHas('payments', [
            'booking_id' => $virtualBooking->id,
            'booking_room_id' => $virtualRoom->id,
            'guest_id' => null,
            'amount' => 250000,
            'status' => Payment::STATUS_PAID,
        ]);
        $this->assertDatabaseHas('sales_invoices', [
            'booking_id' => $virtualBooking->id,
            'booking_room_id' => $virtualRoom->id,
            'guest_id' => null,
            'invoice_date' => '2026-09-16 00:00:00',
        ]);
    }

    public function test_city_ledger_requires_the_booking_company_debt_setting(): void
    {
        $company = Company::create(['name' => 'Company without credit', 'sync_acc' => false]);
        $this->booking->update(['company_id' => $company->id]);
        PaymentMethod::create(['code' => 'AC', 'name' => 'City ledger', 'payment_group' => 4]);
        $bill = ServiceBill::create([
            'Guest' => 'Nguyễn Văn Test', 'DepartmentId' => 'FO', 'ServiceId' => 'LA',
            'Username' => $this->user->username, 'Date' => '2026-09-16', 'OpenTime' => '08:00:00',
            'Amount' => 500000, 'Exchange' => 1, 'Edit' => 0, 'Status' => 1, 'Folio' => '1',
            'RegisterId1' => (string) $this->booking->id, 'RentalRoomId1' => (string) $this->room->id,
            'RegisterID2' => (string) $this->booking->id, 'RentalRoomId2' => (string) $this->room->id,
        ]);
        $payload = [
            'folio_id' => '1', 'booking_room_id' => $this->room->id,
            'payments' => [['payment_method_id' => 'AC', 'amount' => 500000]],
            'service_bill_ids' => [$bill->Ma], 'department_id' => 'FO',
            'date' => '2026-09-16', 'open_time' => '10:00', 'shift_id' => '1',
        ];

        $this->postJson("/api/bookings/{$this->booking->id}/settle-payment", $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('payments');
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('sales_invoices', 0);
    }

    public function test_payment_cancellation_marks_sales_invoice_status_as_cancelled(): void
    {
        // Tạo dịch vụ 800.000
        $bill = ServiceBill::create([
            'Guest'          => 'Nguyễn Văn Test',
            'DepartmentId'   => 'FO',
            'ServiceId'      => 'LA',
            'Username'       => $this->user->username,
            'Date'           => '2026-09-16',
            'OpenTime'       => '10:00:00',
            'Amount'         => 800000,
            'Exchange'       => 1,
            'Edit'           => 0,
            'Status'         => 1,
            'Folio'          => '1',
            'RentalRoomId1'  => (string) $this->room->id,
            'RentalRoomId2'  => (string) $this->room->id,
            'RegisterId1'    => (string) $this->booking->id,
            'RegisterID2'    => (string) $this->booking->id,
        ]);

        $this->postJson("/api/bookings/{$this->booking->id}/settle-payment", [
            'folio_id'        => '1',
            'booking_room_id' => $this->room->id,
            'payments'        => [
                ['payment_method_id' => 'CA', 'amount' => 800000],
            ],
            'department_id'   => 'FO',
        ])->assertOk();

        $payment = Payment::where('booking_id', $this->booking->id)->where('status', Payment::STATUS_PAID)->first();
        $this->assertNotNull($payment);
        $this->assertNotNull($payment->invoice_id);

        // Hủy payment
        $delResponse = $this->deleteJson("/api/payments/{$payment->id}", [
            'reason' => 'Khách hủy hóa đơn',
        ]);
        $delResponse->assertOk();

        // sales_invoices status 3 là trạng thái hủy theo mapping legacy.
        $salesInvoice = SalesInvoice::find($payment->invoice_id);
        $this->assertNotNull($salesInvoice);
        $this->assertEquals(3, $salesInvoice->status);

        // Bill được nhả InvoiceId
        $bill->refresh();
        $this->assertNull($bill->InvoiceId);
    }

    public function test_task_228_cancelling_a_payment_clears_payment_id_and_invoice_amount_and_stamps_shift(): void
    {
        $bill = ServiceBill::create([
            'Guest' => 'Nguyễn Văn Test', 'DepartmentId' => 'FO', 'ServiceId' => 'LA',
            'Username' => $this->user->username, 'Date' => '2026-09-16', 'OpenTime' => '10:00:00',
            'Amount' => 800000, 'Exchange' => 1, 'Edit' => 0, 'Status' => 1, 'Folio' => '1',
            'RentalRoomId1' => (string) $this->room->id, 'RentalRoomId2' => (string) $this->room->id,
            'RegisterId1' => (string) $this->booking->id, 'RegisterID2' => (string) $this->booking->id,
        ]);
        $this->postJson("/api/bookings/{$this->booking->id}/settle-payment", [
            'folio_id' => '1', 'booking_room_id' => $this->room->id,
            'payments' => [['payment_method_id' => 'CA', 'amount' => 800000]], 'department_id' => 'FO',
        ])->assertOk();
        $payment = Payment::where('booking_id', $this->booking->id)->where('status', Payment::STATUS_PAID)->first();
        $this->assertNotNull($payment->payment_id);
        $invoiceId = $payment->invoice_id;

        $this->deleteJson("/api/payments/{$payment->id}", ['reason' => 'Khách hủy hóa đơn'])->assertOk();

        // Hai dòng thanh toán đã xóa (dòng gốc + dòng âm) không còn mã thanh toán và dòng âm có ca.
        $rows = Payment::withTrashed()->where('booking_id', $this->booking->id)->get();
        $this->assertCount(2, $rows);
        foreach ($rows as $row) {
            $this->assertNull($row->payment_id, 'payments.payment_id phải NULL sau khi xóa thanh toán');
            $this->assertSame(1, (int) $row->edit_flag);
            $this->assertSame(Payment::STATUS_DELETED, (int) $row->status);
        }
        $this->assertNotNull($rows->firstWhere('amount', '<', 0)->shift, 'Dòng âm không được để shift NULL');

        // Task 228 (mô tả): hai dòng cùng mô tả kết thúc bằng " Correct: <lý do>", không còn [REVERSAL].
        $this->assertCount(1, $rows->pluck('description')->unique());
        foreach ($rows as $row) {
            $this->assertStringEndsWith(' Correct: Khách hủy hóa đơn', (string) $row->description);
            $this->assertStringNotContainsString('[REVERSAL]', (string) $row->description);
        }

        // Hóa đơn: hủy, bỏ liên kết thanh toán và số tiền.
        $invoice = SalesInvoice::find($invoiceId);
        $this->assertEquals(3, $invoice->status);
        $this->assertNull($invoice->payment_id);
        $this->assertNull($invoice->payment_code);
        $this->assertNull($invoice->amount);
    }

    /** Task 566 (note server 02/12): thanh toán Folio 2 không được đánh dấu đã thanh toán cho bill buồng phòng của Folio 1. */
    public function test_settlement_only_marks_housekeeping_bills_of_the_paid_service_bills(): void
    {
        $makeBill = function (string $folio): array {
            $bill = ServiceBill::create([
                'Guest' => 'Nguyễn Văn Test', 'DepartmentId' => 'FO', 'ServiceId' => 'MB',
                'Username' => $this->user->username, 'Date' => '2026-09-16', 'OpenTime' => '08:00:00',
                'Amount' => 0, 'Exchange' => 1, 'Edit' => 0, 'Status' => 1, 'Folio' => $folio,
                'RegisterId1' => (string) $this->booking->id, 'RentalRoomId1' => (string) $this->room->id,
                'RegisterID2' => (string) $this->booking->id, 'RentalRoomId2' => (string) $this->room->id,
            ]);
            $hk = \App\Models\HousekeepingServiceBill::create([
                'BookingId' => $this->booking->id, 'GuestId' => $this->guest->id, 'RoomNo' => '102', 'Date' => '2026-09-16',
                'Department' => 'FO', 'Outlet' => 'MB', 'BillServiceId' => $bill->Ma, 'BillEdit' => 0, 'Status' => 1,
            ]);

            return [$bill, $hk];
        };
        [$folio1Bill, $folio1Hk] = $makeBill('1');
        [$folio2Bill, $folio2Hk] = $makeBill('2');

        $this->postJson("/api/bookings/{$this->booking->id}/settle-payment", [
            'folio_id' => '2', 'booking_room_id' => $this->room->id,
            'payments' => [['payment_method_id' => 'CA', 'amount' => 0]],
            'service_bill_ids' => [$folio2Bill->Ma], 'department_id' => 'FO',
            'date' => '2026-09-16', 'open_time' => '10:00', 'shift_id' => '1',
            'zero_balance_close' => true,
        ])->assertOk()->assertJsonPath('success', true);

        $this->assertSame(2, (int) $folio2Bill->fresh()->Status);
        $this->assertSame(2, (int) $folio2Hk->fresh()->Status, 'Bill buồng phòng của Folio 2 đã thanh toán');
        $this->assertSame(1, (int) $folio1Bill->fresh()->Status);
        $this->assertSame(1, (int) $folio1Hk->fresh()->Status, 'Bill buồng phòng của Folio 1 chưa thanh toán phải giữ Status 1');
    }
}
