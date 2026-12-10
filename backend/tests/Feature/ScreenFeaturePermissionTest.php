<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\ScreenFeatures;
use Database\Seeders\RbacMatrixSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phân quyền chức năng trong màn hình (call khách 08/12): mỗi nút trong màn hình là một quyền chức năng nằm dưới màn đó.
 * API gọi từ màn hình (header X-Screen) xét đúng quyền chức năng, kể cả khi user có quyền chung của API.
 */
class ScreenFeaturePermissionTest extends TestCase
{
    use RefreshDatabase;

    private function userWith(array $codes): User
    {
        $this->seed(RbacMatrixSeeder::class);
        $role = Role::create(['code' => 'test_' . uniqid(), 'name' => 'Test', 'level' => 3, 'is_active' => true]);
        $role->permissions()->sync(Permission::whereIn('code', $codes)->pluck('id'));
        $user = User::factory()->create();
        $user->roles()->attach($role->id);

        return $user;
    }

    private function callStatus(User $user, string $method, string $uri, string $screen): int
    {
        return $this->actingAs($user)->json($method, $uri, [], ['X-Screen' => $screen])->status();
    }

    public function test_seeder_creates_feature_permissions_under_each_screen(): void
    {
        $this->seed(RbacMatrixSeeder::class);

        foreach (ScreenFeatures::SCREENS as $screen => $definition) {
            $features = Permission::where('screen_code', $screen)->where('screen_type', 'feature')->pluck('action')->sort()->values()->all();
            $this->assertSame(collect(array_keys($definition['features']))->sort()->values()->all(), $features, $screen);
        }
        $this->assertSame('Thêm dịch vụ buồng phòng', Permission::where('code', 'fo.bill.hk_service')->value('name'));
    }

    public function test_feature_codes_never_reuse_an_existing_screen_permission_code(): void
    {
        $this->seed(RbacMatrixSeeder::class);

        $featureCodes = collect(ScreenFeatures::all())->map(fn ($row) => ScreenFeatures::code($row[0], $row[1]));
        $clash = Permission::whereIn('code', $featureCodes)->where('screen_type', '<>', 'feature')->pluck('code')->all();
        $this->assertSame([], $clash);
    }

    public function test_default_roles_keep_the_actions_they_already_had(): void
    {
        Role::create(['code' => 'fo_manager', 'name' => 'Trưởng lễ tân', 'level' => 2, 'is_active' => true]);
        $this->seed(RbacMatrixSeeder::class);

        $codes = Role::where('code', 'fo_manager')->first()->permissions()->pluck('code');
        foreach (['fo.bill.pay', 'fo.bill.service_add', 'fo.bill.checkout', 'fo.room_map.quick_checkin', 'fo.booking.edit_booking'] as $code) {
            $this->assertTrue($codes->contains($code), $code);
        }
    }

    public function test_view_only_invoice_user_cannot_post_housekeeping_bill_from_the_invoice_even_with_housekeeping_rights(): void
    {
        $user = $this->userWith(['fo.bill.view', 'hk.service.bill', 'fo.payment.create', 'fo.bill.create']);

        $this->actingAs($user)->postJson('/api/booking-room-services/post-housekeeping-bill', [], ['X-Screen' => 'checkout'])
            ->assertStatus(403)->assertJsonPath('code', 'NO_FEATURE_PERMISSION');
        $this->assertSame(403, $this->callStatus($user, 'POST', '/api/bookings/1/settle-payment', 'checkout'));
    }

    public function test_feature_permission_alone_is_enough_inside_the_screen(): void
    {
        $user = $this->userWith(['fo.bill.view', 'fo.bill.hk_service', 'fo.bill.pay']);

        $this->assertNotSame(403, $this->callStatus($user, 'POST', '/api/booking-room-services/post-housekeeping-bill', 'checkout'));
        $this->assertNotSame(403, $this->callStatus($user, 'POST', '/api/bookings/1/settle-payment', 'checkout'));
    }

    public function test_other_screens_check_their_own_features(): void
    {
        // Có quyền post bill bên Buồng phòng nhưng không có chức năng hủy hóa đơn của màn Buồng phòng.
        $user = $this->userWith(['hk.service.bill', 'hk.service.delete', 'hk.service.post_bill']);
        $this->assertNotSame(403, $this->callStatus($user, 'POST', '/api/booking-room-services/post-housekeeping-bill', 'minibar'));
        $this->assertSame(403, $this->callStatus($user, 'POST', '/api/housekeeping/service-bills/1/cancel', 'invoice-search'));
    }

    public function test_room_map_booking_and_warehouse_actions_are_blocked_without_the_feature(): void
    {
        $user = $this->userWith(['fo.room_map.view', 'fo.booking.view', 'fo.booking.edit', 'fo.booking.cancel', 'fo.checkin', 'hk.warehouse.manage']);

        $this->assertSame(403, $this->callStatus($user, 'PUT', '/api/rooms/1/status', 'room-map'));
        $this->assertSame(403, $this->callStatus($user, 'PATCH', '/api/bookings/1/rooms/1/check-in', 'room-map'));
        $this->assertSame(403, $this->callStatus($user, 'DELETE', '/api/bookings/1', 'create-res'));
        $this->assertSame(403, $this->callStatus($user, 'POST', '/api/inventory/transfer', 'inventory'));

        // Không gửi màn hình (API gọi ngoài giao diện) thì vẫn xét quyền chung của API như trước.
        $this->assertNotSame(403, $this->actingAs($user)->patchJson('/api/bookings/1/rooms/1/check-in', [], ['X-Module' => 'frontdesk'])->status());
    }

    public function test_granting_the_feature_unblocks_it(): void
    {
        $user = $this->userWith(['fo.booking.view', 'fo.booking.delete_booking', 'hk.warehouse.view', 'hk.warehouse.transfer_stock']);

        $this->assertNotSame(403, $this->callStatus($user, 'DELETE', '/api/bookings/999999', 'create-res'));
        $this->assertNotSame(403, $this->callStatus($user, 'POST', '/api/inventory/transfer', 'inventory'));
    }

    public function test_derive_maps_old_permissions_to_features(): void
    {
        $this->assertContains('fo.bill.hk_service', ScreenFeatures::derive(['hk.service.bill']));
        $this->assertNotContains('fo.bill.pay', ScreenFeatures::derive(['fo.payment.create']));
        $this->assertContains('fo.bill.pay', ScreenFeatures::derive(['fo.payment.create', 'fo.bill.create']));
        $this->assertContains('fo.room_map.room_status', ScreenFeatures::derive(['hk.view']));
    }

    public function test_config_catalogue_write_needs_the_matching_add_edit_or_delete_permission(): void
    {
        // Chỉ có quyền Thêm ca làm việc: thêm được (không bị chặn quyền), sửa / xóa bị chặn.
        $user = $this->userWith(['config.shifts.view', 'config.shifts.create']);

        $this->assertNotSame(403, $this->actingAs($user)->postJson('/api/shifts', [])->status());
        $this->assertSame(403, $this->actingAs($user)->putJson('/api/shifts/1', [])->status());
        $this->assertSame(403, $this->actingAs($user)->deleteJson('/api/shifts/1')->status());

        $editor = $this->userWith(['config.shifts.view', 'config.shifts.edit']);
        $this->assertSame(403, $this->actingAs($editor)->postJson('/api/shifts', [])->status());
        $this->assertNotSame(403, $this->actingAs($editor)->putJson('/api/shifts/999999', [])->status());
    }
}
