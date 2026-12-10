<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\PaymentMethod;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Dòng 548: bảng paymentMethods có cột order, các màn Đặt cọc / Thanh toán trước / Thanh toán hiện theo thứ tự này. */
class PaymentMethodOrder548Test extends TestCase
{
    use RefreshDatabase;

    private function actingAsConfigUser(): void
    {
        $user = User::factory()->create();
        $role = Role::firstOrCreate(['code' => 'pm_order_test'], ['name' => 'PM order', 'level' => 3, 'department_scope' => 'FO', 'is_active' => true]);
        foreach (['config.system.view', 'config.system.create', 'config.system.edit'] as $code) {
            $permission = Permission::firstOrCreate(['code' => $code], ['name' => $code, 'module' => 'CONFIG']);
            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }
        $user->roles()->attach($role->id);
        $this->actingAs($user);
    }

    public function test_payment_methods_are_listed_by_order_then_by_id_with_unordered_last(): void
    {
        $this->actingAsConfigUser();
        $cash = PaymentMethod::create(['code' => 'CA', 'name' => 'Tiền mặt']);
        $card = PaymentMethod::create(['code' => 'CC', 'name' => 'Thẻ', 'order' => 2]);
        $transfer = PaymentMethod::create(['code' => 'BT', 'name' => 'Chuyển khoản', 'order' => 1]);
        $debt = PaymentMethod::create(['code' => 'AC', 'name' => 'Công nợ']);

        $codes = collect($this->getJson('/api/payment-methods')->assertSuccessful()->json('data'))->pluck('code')->all();

        $this->assertSame(['BT', 'CC', 'CA', 'AC'], $codes);
    }

    public function test_order_is_saved_from_the_config_screen(): void
    {
        $this->actingAsConfigUser();
        $this->postJson('/api/payment-methods', ['code' => 'VC', 'name' => 'Voucher', 'order' => 5])
            ->assertCreated()->assertJsonPath('data.order', 5);
        $method = PaymentMethod::where('code', 'VC')->firstOrFail();

        $this->putJson("/api/payment-methods/{$method->id}", ['code' => 'VC', 'name' => 'Voucher', 'order' => 3])
            ->assertSuccessful()->assertJsonPath('data.order', 3);
        $this->assertDatabaseHas('payment_methods', ['id' => $method->id, 'order' => 3]);
    }

    /** Màn Đăng ký (Thêm đặt cọc, Phương thức thanh toán, Gán nhanh) lấy danh sách qua init-dropdowns. */
    public function test_registration_dropdowns_list_payment_methods_by_order(): void
    {
        $this->actingAsConfigUser();
        PaymentMethod::create(['code' => 'CL', 'name' => 'Complimentary']);
        PaymentMethod::create(['code' => 'CA', 'name' => 'Cash', 'order' => 1]);
        PaymentMethod::create(['code' => 'BT', 'name' => 'Bank transfer', 'order' => 2]);

        $codes = collect($this->getJson('/api/bookings/init-dropdowns')->assertSuccessful()->json('data.payment_methods'))->pluck('code')->all();

        $this->assertSame(['CA', 'BT', 'CL'], $codes);
    }
}
