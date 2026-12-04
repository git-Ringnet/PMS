<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\BookingRoomServiceController;
use App\Models\Booking;
use App\Models\BookingRoom;
use App\Models\HotelConfig;
use App\Models\HousekeepingServiceBill;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\PaymentSequence;
use App\Models\ServiceBill;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\RoomClass;
use App\Models\Shift;
use App\Models\SystemDateRoll;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Thanh toán: bill buồng phòng check Miễn phí tự thanh toán bằng CL phải lấy mã thanh toán lũy tiến
 * theo bảng mã thanh toán (payment_sequences), không dùng id tự tăng của payments (gây trùng mã).
 */
class HousekeepingFreeBillPaymentCodeTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private BookingRoom $room;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('db:seed', ['--class' => 'BookingStatusSeeder']);
        Shift::create(['name' => '1', 'start_time' => '06:00:00', 'end_time' => '14:00:00']);
        Shift::create(['name' => '2', 'start_time' => '14:00:00', 'end_time' => '22:00:00']);
        Shift::create(['name' => '3', 'start_time' => '22:00:00', 'end_time' => '06:00:00']);

        $this->user = User::factory()->create();
        $role = \App\Models\Role::create(['code' => 'hk_cancel_test', 'name' => 'HK cancel', 'level' => 3, 'department_scope' => 'HK', 'is_active' => true]);
        foreach (['hk.service.bill', 'hk.service.delete', 'fo.service.add', 'fo.service.edit', 'fo.service.view'] as $code) {
            $permission = \App\Models\Permission::firstOrCreate(['code' => $code], ['name' => $code, 'module' => 'HK']);
            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }
        $this->user->roles()->attach($role->id);
        HotelConfig::updateOrCreate(['name' => 'RuleUserCorrectOrPostBillPaymentOldDay'], ['value' => 'hk_cancel_test']);

        SystemDateRoll::create(['system_date' => '2026-08-06', 'actual_date' => now(), 'shift' => '1', 'username' => $this->user->username]);
        $booking = Booking::create([
            'booking_name' => 'GAL HK', 'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07',
            'num_of_days' => 1, 'booking_date' => '2026-08-06', 'created_by' => $this->user->username,
        ]);
        $roomClass = RoomClass::firstOrCreate(['code' => 'TEST'], ['name' => 'Test Room']);
        $this->room = BookingRoom::create([
            'id' => 'GHK-1', 'booking_id' => $booking->id, 'room_class_id' => $roomClass->id,
            'arrival_date' => '2026-08-06', 'departure_date' => '2026-08-07', 'rate' => 0,
        ]);
        $category = ProductCategory::create(['name' => 'Minibar', 'outlet' => 'MB']);
        $this->product = Product::create([
            'product_category_id' => $category->id, 'name' => 'Coca Cola', 'price' => 23000, 'open_key' => true,
        ]);
    }

    private function postFreeBill(): HousekeepingServiceBill
    {
        $this->actingAs($this->user)->postJson('/api/booking-room-services/post-housekeeping-bill', [
            'booking_room_id' => $this->room->id,
            'posting_source' => 'FO',
            'service_date' => '2026-08-06',
            'folio' => 1,
            'is_free' => true,
            'bills' => [[
                'group' => 'MB',
                'items' => [[
                    'id' => $this->product->id, 'name' => $this->product->name, 'qty' => 1,
                    'price' => 23000, 'original_rate' => 23000, 'net_price' => 23000, 'total_amount' => 23000,
                    'service_charge' => 0, 'special_tax' => 0, 'tax' => 0,
                ]],
            ]],
        ])->assertSuccessful();

        return HousekeepingServiceBill::latest('Ma')->firstOrFail();
    }

    public function test_free_housekeeping_bill_takes_next_payment_code_from_the_sequence(): void
    {
        PaymentMethod::create(['code' => 'CL', 'name' => 'Complimentary', 'payment_group' => 5, 'is_free' => true]);
        PaymentSequence::updateOrCreate(['sequence_key' => 'settlement'], ['current_value' => 100]);

        $first = $this->postFreeBill();
        $second = $this->postFreeBill();

        $firstServiceBill = ServiceBill::findOrFail($first->BillServiceId);
        $secondServiceBill = ServiceBill::findOrFail($second->BillServiceId);
        $this->assertSame('101', (string) $firstServiceBill->PaymentId);
        $this->assertSame('102', (string) $secondServiceBill->PaymentId);
        $this->assertSame(['101', '102'], Payment::where('payment_method_id', 'CL')->orderBy('id')->pluck('payment_id')->map(fn ($id) => (string) $id)->all());
        $this->assertSame(102, PaymentSequence::where('sequence_key', 'settlement')->value('current_value'));
    }
}
