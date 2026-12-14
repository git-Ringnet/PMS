<?php

namespace Tests\Feature;

use App\Models\ModuleMenuItem;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\ModuleScreens;
use Database\Seeders\RbacMatrixSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phân quyền màn hình 08/12 (góp ý lần 3, theo khung hệ thống cũ): mỗi phân hệ có bộ quyền riêng cho từng màn hình.
 * Tích "Booking" ở Lễ tân không cho phép Booking ở Sales và ngược lại; Minibar / Giặt ủi / Đền bù có quyền riêng.
 */
class ModuleScreenPermissionTest extends TestCase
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

    private function callStatus(User $user, string $method, string $uri, string $module, string $screen): int
    {
        return $this->actingAs($user)->json($method, $uri, [], ['X-Module' => $module, 'X-Screen' => $screen])->status();
    }

    public function test_every_module_screen_has_its_own_permissions_copied_from_the_shared_one(): void
    {
        $this->seed(RbacMatrixSeeder::class);

        $this->assertSame('fo.booking.delete_booking', Permission::where('code', 'sales.fo.booking.delete_booking')->value('alias_of'));
        $this->assertSame('SALE', Permission::where('code', 'sales.fo.booking.view')->value('alias_scope'));
        foreach (['hk.minibar.view', 'hk.minibar.post_bill', 'hk.laundry.view', 'hk.compensation.view', 'hk.invoice_search.cancel_bill',
            'fo.residence.view', 'fo.allotment_detail.view', 'fo.print_breakfast.view', 'hk.create_menu.view',
            'fo.reservation.view', 'hkm.fo.room_map.view'] as $code) {
            $this->assertTrue(Permission::where('code', $code)->exists(), $code);
        }
    }

    public function test_code_is_resolved_by_module_and_screen(): void
    {
        $this->seed(RbacMatrixSeeder::class);

        $this->assertSame('sales.fo.booking.create', ModuleScreens::resolve('fo.booking.create', 'SALE', 'create-res'));
        $this->assertSame('fo.booking.create', ModuleScreens::resolve('fo.booking.create', 'FO', 'create-res'));
        $this->assertSame('hk.minibar.post_bill', ModuleScreens::resolve('hk.service.post_bill', 'HK', 'minibar'));
        $this->assertSame('hk.service.post_bill', ModuleScreens::resolve('hk.service.post_bill', 'HK', 'add-service'));
        $this->assertSame('fo.payment.create', ModuleScreens::resolve('fo.payment.create', 'SALE', 'create-res'));
        $this->assertSame('fo.booking.create', ModuleScreens::resolve('fo.booking.create', null));
    }

    public function test_reception_booking_rights_do_not_open_sales_booking_and_vice_versa(): void
    {
        $reception = $this->userWith(['fo.frontdesk.view', 'fo.booking.view', 'fo.booking.cancel', 'fo.booking.delete_booking']);
        $this->assertNotSame(403, $this->callStatus($reception, 'DELETE', '/api/bookings/999999', 'frontdesk', 'create-res'));
        $this->assertSame(403, $this->callStatus($reception, 'DELETE', '/api/bookings/999999', 'reservation', 'create-res'));

        $sales = $this->userWith(['fo.reservation.view', 'sales.fo.booking.view', 'sales.fo.booking.cancel', 'sales.fo.booking.delete_booking']);
        $this->assertNotSame(403, $this->callStatus($sales, 'DELETE', '/api/bookings/999999', 'reservation', 'create-res'));
        $this->assertSame(403, $this->callStatus($sales, 'DELETE', '/api/bookings/999999', 'frontdesk', 'create-res'));
    }

    public function test_minibar_has_its_own_post_bill_permission(): void
    {
        $user = $this->userWith(['hk.view', 'hk.service.view', 'hk.service.bill', 'hk.service.post_bill']);

        $this->assertSame(403, $this->callStatus($user, 'POST', '/api/booking-room-services/post-housekeeping-bill', 'housekeeping', 'minibar'));
        $this->assertNotSame(403, $this->callStatus($user, 'POST', '/api/booking-room-services/post-housekeeping-bill', 'housekeeping', 'add-service'));
    }

    public function test_existing_roles_keep_access_in_every_module_after_upgrade(): void
    {
        Role::create(['code' => 'fo_manager', 'name' => 'Trưởng lễ tân', 'level' => 2, 'is_active' => true]);
        $this->seed(RbacMatrixSeeder::class);

        $codes = Role::where('code', 'fo_manager')->first()->permissions()->pluck('code');
        foreach (['fo.booking.edit_booking', 'sales.fo.booking.edit_booking', 'fo.reservation.view', 'sales.fo.room_map.view'] as $code) {
            $this->assertTrue($codes->contains($code), $code);
        }
    }

    public function test_add_screen_to_module_creates_its_permissions_and_menu_item(): void
    {
        $admin = $this->userWith(['system.user.manage', 'system.user.view']);

        $this->actingAs($admin)->postJson('/api/permission-screens/module', ['module_route' => '/housekeeping', 'tab' => 'available', 'label' => 'Phòng trống'])
            ->assertCreated()->assertJsonPath('data.screen_code', 'hkm.fo.room_availability');
        $this->assertSame('HK', Permission::where('code', 'hkm.fo.room_availability.view')->value('alias_scope'));
        $this->assertTrue(ModuleMenuItem::where(['module_route' => '/housekeeping', 'tab' => 'available', 'is_active' => true])->exists());
        // Màn hình mới chưa cấp cho vai trò nào
        $this->assertSame(0, \App\Models\BranchRolePermission::whereIn('permission_id', Permission::where('screen_code', 'hkm.fo.room_availability')->pluck('id'))->count());

        $this->actingAs($admin)->postJson('/api/permission-screens/module', ['module_route' => '/housekeeping', 'tab' => 'available'])->assertStatus(422);
        $this->actingAs($admin)->postJson('/api/permission-screens/module', ['module_route' => '/housekeeping', 'tab' => 'room-map'])->assertStatus(422);
        $aliases = $this->actingAs($admin)->getJson('/api/me')->json('permission_aliases');
        $this->assertSame('hkm.fo.room_availability.view', $aliases['HK']['fo.room_availability.view'] ?? null);
    }

    public function test_added_screen_can_be_view_only_and_removed_from_module(): void
    {
        $admin = $this->userWith(['system.user.manage', 'system.user.view']);

        $this->actingAs($admin)->postJson('/api/permission-screens/module', ['module_route' => '/housekeeping', 'tab' => 'search', 'access_mode' => 'view_only'])
            ->assertCreated();
        $this->assertSame('view_only', ModuleMenuItem::where(['module_route' => '/housekeeping', 'tab' => 'search'])->value('access_mode'));
        $this->assertTrue((bool) Permission::where('code', 'hkm.fo.general_search.view')->value('is_custom'));

        // Task 574: màn đã thêm xóa được, gỡ luôn khỏi menu phân hệ
        $this->actingAs($admin)->deleteJson('/api/permission-screens/hkm.fo.general_search')->assertOk();
        $this->assertFalse(Permission::where('screen_code', 'hkm.fo.general_search')->exists());
        $this->assertFalse(ModuleMenuItem::where(['module_route' => '/housekeeping', 'tab' => 'search'])->exists());
        // Màn có sẵn của phân hệ vẫn không xóa được
        $this->actingAs($admin)->deleteJson('/api/permission-screens/hkm.fo.room_map')->assertStatus(403);
    }

    public function test_screens_opened_in_old_menu_config_get_their_own_permissions_without_losing_access(): void
    {
        $this->seed(RbacMatrixSeeder::class);
        ModuleMenuItem::create(['module_route' => '/housekeeping', 'tab' => 'available', 'access_mode' => 'view_only', 'is_active' => true, 'sort_order' => 1]);
        $role = Role::create(['code' => 'hk_old', 'name' => 'HK cũ', 'level' => 3, 'is_active' => true]);
        $role->permissions()->sync(Permission::whereIn('code', ['hk.view', 'fo.room_availability.view'])->pluck('id'));

        ModuleScreens::sync();

        $this->assertTrue((bool) Permission::where('code', 'hkm.fo.room_availability.view')->value('is_custom'));
        $this->assertTrue($role->permissions()->where('code', 'hkm.fo.room_availability.view')->exists());
    }

    /** Bị chặn bởi quyền màn hình (middleware), không tính lỗi nghiệp vụ / thông số của controller. */
    private function deniedByPermission(User $user, string $method, string $uri, string $module, string $screen): bool
    {
        $response = $this->actingAs($user)->json($method, $uri, [], ['X-Module' => $module, 'X-Screen' => $screen]);

        return $response->status() === 403 && $response->json('message') === 'Bạn không có quyền thực hiện thao tác này.';
    }

    public function test_room_lock_view_only_cannot_lock_edit_or_unlock(): void
    {
        $viewer = $this->userWith(['fo.frontdesk.view', 'fo.room_lock.view']);
        foreach ([['POST', '/api/room-locks/bulk-lock'], ['POST', '/api/room-locks/bulk-unlock'], ['POST', '/api/room-locks/bulk-update'], ['DELETE', '/api/room-locks/999999'], ['PUT', '/api/room-locks/999999']] as [$method, $uri]) {
            $this->assertTrue($this->deniedByPermission($viewer, $method, $uri, 'frontdesk', 'room-map'), "$method $uri");
        }

        $locker = $this->userWith(['fo.frontdesk.view', 'fo.room_lock.view', 'fo.room_lock.create']);
        $this->assertFalse($this->deniedByPermission($locker, 'POST', '/api/room-locks/bulk-lock', 'frontdesk', 'room-map'));
        $this->assertTrue($this->deniedByPermission($locker, 'POST', '/api/room-locks/bulk-unlock', 'frontdesk', 'room-map'));
        // Khóa phòng ở Sales có quyền riêng
        $this->assertTrue($this->deniedByPermission($locker, 'POST', '/api/room-locks/bulk-lock', 'reservation', 'lock-room'));
        $sales = $this->userWith(['fo.reservation.view', 'sales.fo.room_lock.view', 'sales.fo.room_lock.create']);
        $this->assertFalse($this->deniedByPermission($sales, 'POST', '/api/room-locks/bulk-lock', 'reservation', 'lock-room'));
    }

    public function test_payment_screen_edit_and_delete_cells_are_enforced(): void
    {
        $cashier = $this->userWith(['fo.frontdesk.view', 'fo.payment.view', 'fo.payment.create']);
        $this->assertTrue($this->deniedByPermission($cashier, 'PUT', '/api/payments/999999', 'frontdesk', 'create-res'));
        $this->assertTrue($this->deniedByPermission($cashier, 'DELETE', '/api/payments/999999', 'frontdesk', 'create-res'));

        $editor = $this->userWith(['fo.frontdesk.view', 'fo.payment.view', 'fo.payment.edit']);
        $this->assertFalse($this->deniedByPermission($editor, 'PUT', '/api/payments/999999', 'frontdesk', 'create-res'));
        $this->assertTrue($this->deniedByPermission($editor, 'DELETE', '/api/payments/999999', 'frontdesk', 'create-res'));
    }

    public function test_create_menu_and_activity_log_export_cells_are_enforced(): void
    {
        $category = \App\Models\ProductCategory::create(['name' => 'Nhóm Test RBAC', 'outlet' => 'MB']);
        $product = \App\Models\Product::create([
            'name' => 'SP Test RBAC',
            'product_category_id' => $category->id,
            'product_code' => 'MB-RBAC-01',
            'currency' => 'VNĐ',
            'price' => 10000,
        ]);

        $viewer = $this->userWith(['hk.view', 'hk.create_menu.view']);
        foreach ([
            ['POST', '/api/products'],
            ['PUT', "/api/products/{$product->id}"],
            ['DELETE', "/api/products/{$product->id}"],
            ['POST', '/api/products/bulk-toggle-active'],
            ['POST', '/api/products/import'],
            ['POST', '/api/product-categories'],
            ['PUT', "/api/product-categories/{$category->id}"],
            ['DELETE', "/api/product-categories/{$category->id}"],
        ] as [$method, $uri]) {
            $this->assertTrue($this->deniedByPermission($viewer, $method, $uri, 'housekeeping', 'create-menu'), "viewer $method $uri");
        }

        $creator = $this->userWith(['hk.view', 'hk.create_menu.view', 'hk.create_menu.add']);
        foreach ([['POST', '/api/products'], ['POST', '/api/product-categories'], ['POST', '/api/products/import']] as [$method, $uri]) {
            $this->assertFalse($this->deniedByPermission($creator, $method, $uri, 'housekeeping', 'create-menu'), "creator allow $method $uri");
        }
        foreach ([['PUT', "/api/products/{$product->id}"], ['DELETE', "/api/products/{$product->id}"], ['POST', '/api/products/bulk-toggle-active'], ['PUT', "/api/product-categories/{$category->id}"], ['DELETE', "/api/product-categories/{$category->id}"]] as [$method, $uri]) {
            $this->assertTrue($this->deniedByPermission($creator, $method, $uri, 'housekeeping', 'create-menu'), "creator deny $method $uri");
        }

        $editor = $this->userWith(['hk.view', 'hk.create_menu.view', 'hk.create_menu.edit']);
        foreach ([['PUT', "/api/products/{$product->id}"], ['PUT', "/api/product-categories/{$category->id}"], ['POST', '/api/products/bulk-toggle-active']] as [$method, $uri]) {
            $this->assertFalse($this->deniedByPermission($editor, $method, $uri, 'housekeeping', 'create-menu'), "editor allow $method $uri");
        }
        foreach ([['POST', '/api/products'], ['POST', '/api/products/import'], ['DELETE', "/api/products/{$product->id}"], ['POST', '/api/product-categories'], ['DELETE', "/api/product-categories/{$category->id}"]] as [$method, $uri]) {
            $this->assertTrue($this->deniedByPermission($editor, $method, $uri, 'housekeeping', 'create-menu'), "editor deny $method $uri");
        }

        $deleter = $this->userWith(['hk.view', 'hk.create_menu.view', 'hk.create_menu.delete']);
        foreach ([['POST', '/api/products'], ['PUT', "/api/products/{$product->id}"], ['POST', '/api/products/bulk-toggle-active'], ['POST', '/api/products/import'], ['POST', '/api/product-categories'], ['PUT', "/api/product-categories/{$category->id}"]] as [$method, $uri]) {
            $this->assertTrue($this->deniedByPermission($deleter, $method, $uri, 'housekeeping', 'create-menu'), "deleter deny $method $uri");
        }
        foreach ([['DELETE', "/api/products/{$product->id}"], ['DELETE', "/api/product-categories/{$category->id}"]] as [$method, $uri]) {
            $this->assertFalse($this->deniedByPermission($deleter, $method, $uri, 'housekeeping', 'create-menu'), "deleter allow $method $uri");
        }

        // R603: action column in permissions table must align with RoleManageTab matrix (view/add/edit/delete)
        ModuleScreens::sync();
        $this->assertSame('view', Permission::where('code', 'hk.create_menu.view')->value('action'));
        $this->assertSame('add', Permission::where('code', 'hk.create_menu.add')->value('action'));

        $addPermission = Permission::where('code', 'hk.create_menu.add')->firstOrFail();
        $legacyPermission = $addPermission->replicate(['code']);
        $legacyPermission->code = 'hk.create_menu.create';
        $legacyPermission->save();
        $role = Role::create(['code' => 'legacy_menu_editor', 'name' => 'Legacy Menu', 'level' => 3, 'is_active' => true]);
        $role->permissions()->attach($legacyPermission->id);
        $legacyUser = User::factory()->create();
        $legacyUser->roles()->attach($role->id);
        $this->assertFalse($this->deniedByPermission($legacyUser, 'POST', '/api/products', 'housekeeping', 'create-menu'));

        ModuleScreens::sync();
        $this->assertFalse(Permission::where('code', 'hk.create_menu.create')->exists());
        $this->assertTrue($role->permissions()->where('permissions.id', $addPermission->id)->exists());
        $this->assertSame('edit', Permission::where('code', 'hk.create_menu.edit')->value('action'));
        $this->assertSame('delete', Permission::where('code', 'hk.create_menu.delete')->value('action'));

        $logViewer = $this->userWith(['fo.frontdesk.view', 'mgmt.activity_log']);
        $this->assertTrue($this->deniedByPermission($logViewer, 'POST', '/api/activity-logs/export', 'frontdesk', 'history'));
        $exporter = $this->userWith(['fo.frontdesk.view', 'mgmt.activity_log', 'mgmt.activity_log.export']);
        $this->assertFalse($this->deniedByPermission($exporter, 'POST', '/api/activity-logs/export', 'frontdesk', 'history'));
    }
}
