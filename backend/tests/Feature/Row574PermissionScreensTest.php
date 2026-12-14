<?php

namespace Tests\Feature;

use App\Models\BranchRolePermission;
use App\Models\OrganizationDepartment;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SystemBranch;
use App\Models\User;
use Database\Seeders\RbacMatrixSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Task 574 (note 3/12): danh mục màn hình phân quyền đủ màn hình chính (sơ đồ phòng, phòng trống, kế hoạch phòng,
 * tìm kiếm chung...) và xem / sửa / xóa được màn hình đã tạo (trước đây chỉ thêm được).
 */
class Row574PermissionScreensTest extends TestCase
{
    use RefreshDatabase;

    private const NEW_SCREENS = [
        'fo.room_map' => 'fo.room_map.view',
        'fo.room_availability' => 'fo.room_availability.view',
        'fo.room_plan' => 'fo.room_plan.view',
        'fo.general_search' => 'fo.general_search.view',
        'fo.room_manage' => 'fo.room_manage.view',
        'fo.shift_work' => 'fo.shift_work.view',
    ];

    private function admin(): User
    {
        $user = User::factory()->create();
        $role = Role::firstOrCreate(['code' => 'super_admin'], ['name' => 'Super', 'level' => 1, 'is_active' => true]);
        $user->roles()->attach($role->id);

        return $user;
    }

    public function test_seeder_adds_the_main_screens_as_view_only_screens(): void
    {
        $this->seed(RbacMatrixSeeder::class);

        foreach (self::NEW_SCREENS as $screen => $viewCode) {
            // Chức năng trong màn hình (screen_type = feature, 08/12) không tính là thao tác Thêm/Sửa/Xóa của màn.
            $rows = Permission::where('screen_code', $screen)->where('screen_type', '<>', 'feature')->get();
            $this->assertSame(['view'], $rows->pluck('action')->all(), "$screen chỉ có quyền Xem");
            $this->assertSame($viewCode, $rows->first()->code);
            $this->assertSame('FO', $rows->first()->module);
            $this->assertSame('PMS', $rows->first()->application_code);
        }
    }

    public function test_default_front_office_roles_keep_access_to_the_new_main_screens(): void
    {
        $branch = SystemBranch::create(['code' => 'B1', 'name' => 'CN 1']);
        OrganizationDepartment::firstOrCreate(['code' => 'FO'], ['name' => 'FO', 'is_active' => true]);
        $staff = Role::create(['code' => 'fo_staff', 'name' => 'FO staff', 'level' => 3, 'is_active' => true]);
        $this->seed(RbacMatrixSeeder::class);

        $granted = BranchRolePermission::where('role_id', $staff->id)->where('system_branch_id', $branch->id)
            ->join('permissions', 'permissions.id', '=', 'branch_role_permissions.permission_id')->pluck('permissions.code');
        foreach (self::NEW_SCREENS as $viewCode) {
            $this->assertTrue($granted->contains($viewCode), "fo_staff phải có $viewCode");
        }
    }

    public function test_screens_can_be_listed_with_how_many_roles_use_them(): void
    {
        $this->seed(RbacMatrixSeeder::class);
        $branch = SystemBranch::create(['code' => 'B1', 'name' => 'CN 1']);
        $role = Role::create(['code' => 'r574', 'name' => 'R574', 'level' => 3, 'is_active' => true]);
        BranchRolePermission::create(['system_branch_id' => $branch->id, 'role_id' => $role->id, 'permission_id' => Permission::where('code', 'fo.room_plan.view')->value('id')]);

        $response = $this->actingAs($this->admin())->getJson('/api/permission-screens?application_code=PMS')->assertOk();

        $screen = collect($response->json('data'))->firstWhere('screen_code', 'fo.room_plan');
        $this->assertSame('Kế hoạch phòng', $screen['screen_name']);
        // 10/12 (task 598): Kế hoạch phòng có thêm các chức năng con.
        $this->assertContains('view', $screen['actions']);
        $this->assertContains('create_booking', $screen['actions']);
        $this->assertSame(1, $screen['role_count']);
        $this->assertFalse($screen['is_custom']);
    }

    public function test_only_screen_name_and_visibility_can_be_edited(): void
    {
        $this->seed(RbacMatrixSeeder::class);
        $path = Permission::where('code', 'fo.room_plan.view')->value('path');

        $this->actingAs($this->admin())->putJson('/api/permission-screens/fo.room_plan', ['screen_name' => 'Kế hoạch phòng (mới)', 'path' => '/khac'])
            ->assertOk();

        $this->assertSame('Kế hoạch phòng (mới)', Permission::where('code', 'fo.room_plan.view')->value('screen_name'));
        $this->assertSame($path, Permission::where('code', 'fo.room_plan.view')->value('path'));

        $this->actingAs($this->admin())->putJson('/api/permission-screens/fo.room_plan', ['is_hidden' => true])->assertOk();
        $this->assertTrue((bool) Permission::where('code', 'fo.room_plan.view')->value('is_hidden'));
        $this->assertSame('Kế hoạch phòng (mới)', Permission::where('code', 'fo.room_plan.view')->value('screen_name'));
    }

    public function test_adding_a_screen_with_an_existing_code_does_not_overwrite_it(): void
    {
        $this->seed(RbacMatrixSeeder::class);

        $this->actingAs($this->admin())->postJson('/api/permission-screens', [
            'application_code' => 'PMS', 'module' => 'FO', 'screen_code' => 'bill', 'screen_name' => 'Ghi đè', 'screen_type' => 'screen',
        ])->assertStatus(422);

        $this->assertSame('Hóa đơn phòng (Bill / Folio)', Permission::where('code', 'fo.bill.view')->value('screen_name'));
        $this->assertFalse((bool) Permission::where('code', 'fo.bill.view')->value('is_custom'));
    }

    public function test_custom_screen_can_be_deleted_and_grants_are_removed_after_confirmation(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->postJson('/api/permission-screens', [
            'application_code' => 'PMS', 'module' => 'FO', 'screen_code' => 'demo', 'screen_name' => 'Màn demo', 'screen_type' => 'screen',
        ])->assertCreated();
        $this->assertTrue((bool) Permission::where('screen_code', 'fo.demo')->first()->is_custom);

        $branch = SystemBranch::create(['code' => 'B1', 'name' => 'CN 1']);
        $role = Role::create(['code' => 'r574', 'name' => 'R574', 'level' => 3, 'is_active' => true]);
        BranchRolePermission::create(['system_branch_id' => $branch->id, 'role_id' => $role->id, 'permission_id' => Permission::where('code', 'fo.demo.view')->value('id')]);

        // đang cấp cho vai trò -> cần xác nhận
        $this->actingAs($admin)->deleteJson('/api/permission-screens/fo.demo')->assertStatus(422)->assertJsonPath('role_count', 1);
        $this->assertSame(4, Permission::where('screen_code', 'fo.demo')->count());

        $this->actingAs($admin)->deleteJson('/api/permission-screens/fo.demo?force=1')->assertOk();
        $this->assertSame(0, Permission::where('screen_code', 'fo.demo')->count());
        $this->assertSame(0, BranchRolePermission::where('role_id', $role->id)->count());
    }

    public function test_built_in_screens_cannot_be_deleted(): void
    {
        $this->seed(RbacMatrixSeeder::class);

        $this->actingAs($this->admin())->deleteJson('/api/permission-screens/fo.booking?force=1')
            ->assertStatus(403)
            ->assertJsonPath('message', 'Màn hình mặc định của hệ thống đang được dùng để kiểm tra quyền nên không xóa được. Có thể sửa tên hoặc bỏ tích quyền ở từng vai trò.');
        $this->assertGreaterThan(0, Permission::where('screen_code', 'fo.booking')->count());
    }

    public function test_screen_picked_from_the_menu_keeps_access_of_roles_that_already_open_it(): void
    {
        $this->seed(RbacMatrixSeeder::class);
        $admin = $this->admin();
        $branch = SystemBranch::create(['code' => 'B1', 'name' => 'CN 1']);
        $role = Role::create(['code' => 'r_hk', 'name' => 'HK', 'level' => 3, 'is_active' => true]);
        BranchRolePermission::create(['system_branch_id' => $branch->id, 'role_id' => $role->id, 'permission_id' => Permission::where('code', 'hk.service.view')->value('id')]);

        // Phân quyền màn hình 08/12: chọn "Minibar" từ menu, không phải nhập mã / đường dẫn.
        $this->actingAs($admin)->postJson('/api/permission-screens', [
            'application_code' => 'PMS', 'module' => 'HK', 'screen_code' => 'menu_housekeeping_minibar', 'screen_name' => 'Minibar',
            'screen_type' => 'screen', 'path' => '/housekeeping?tab=minibar', 'grant_from' => ['hk.service.view', 'hk.service.bill'],
        ])->assertCreated();

        $rows = Permission::where('screen_code', 'hk.menu_housekeeping_minibar')->get();
        $this->assertSame(['view'], $rows->pluck('action')->all());
        $this->assertTrue(BranchRolePermission::where(['role_id' => $role->id, 'permission_id' => $rows->first()->id])->exists());

        // Chọn lại đúng màn đó -> báo đã có, không tạo trùng.
        $this->actingAs($admin)->postJson('/api/permission-screens', [
            'application_code' => 'PMS', 'module' => 'HK', 'screen_code' => 'menu_housekeeping_minibar_2', 'screen_name' => 'Minibar',
            'screen_type' => 'screen', 'path' => '/housekeeping?tab=minibar',
        ])->assertStatus(422);

        // Đăng nhập trả về đường dẫn -> mã quyền Xem để menu và router chặn đúng màn hình.
        $this->actingAs($admin)->getJson('/api/me')->assertJsonPath('screen_paths./housekeeping?tab=minibar', 'hk.menu_housekeeping_minibar.view');
    }
}
