<?php

namespace Tests\Feature;

use App\Models\OrganizationDepartment;
use App\Models\Permission;
use App\Models\Position;
use App\Models\PositionBranchRole;
use App\Models\Role;
use App\Models\SystemBranch;
use App\Models\User;
use App\Models\UserBranchPosition;
use Database\Seeders\RbacMatrixSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Task 471 (note 4/12): quyền F&B thuộc ứng dụng POS; vị trí được gán ứng dụng nào thì mới vào ứng dụng đó
 * (kể cả tài khoản Super Admin đã gán vị trí).
 */
class Row471FbApplicationTest extends TestCase
{
    use RefreshDatabase;

    private function position(string $code): Position
    {
        $department = OrganizationDepartment::firstOrCreate(['code' => 'FO'], ['name' => 'Lễ tân', 'is_active' => true]);

        return Position::create(['organization_department_id' => $department->id, 'code' => $code, 'name' => $code, 'is_active' => true]);
    }

    private function assign(User $user, Position $position, SystemBranch $branch, string $app, Role $role): void
    {
        PositionBranchRole::create(['position_id' => $position->id, 'system_branch_id' => $branch->id, 'application_code' => $app, 'role_id' => $role->id, 'is_active' => true]);
        UserBranchPosition::create(['user_id' => $user->id, 'system_branch_id' => $branch->id, 'application_code' => $app, 'position_id' => $position->id]);
    }

    private function user(): User
    {
        return User::factory()->create(['username' => 'u471fb', 'password' => Hash::make('password123'), 'is_active_user' => true]);
    }

    public function test_super_admin_with_a_position_only_gets_the_assigned_applications(): void
    {
        $branch = SystemBranch::create(['code' => 'B1', 'name' => 'CN 1']);
        $super = Role::create(['code' => 'super_admin', 'name' => 'Super', 'level' => 1, 'is_active' => true]);
        $user = $this->user();
        $this->assign($user, $this->position('SA'), $branch, 'PMS', $super);

        $response = $this->postJson('/api/login', ['username' => 'u471fb', 'password' => 'password123'])->assertOk();

        $this->assertEqualsCanonicalizing(['PMS', 'SYS'], $response->json('applications'));
    }

    public function test_super_admin_gets_pos_after_position_is_given_the_pos_application(): void
    {
        $branch = SystemBranch::create(['code' => 'B1', 'name' => 'CN 1']);
        $super = Role::create(['code' => 'super_admin', 'name' => 'Super', 'level' => 1, 'is_active' => true]);
        $user = $this->user();
        $position = $this->position('SA');
        $this->assign($user, $position, $branch, 'PMS', $super);
        $this->assign($user, $position, $branch, 'POS', $super);

        $response = $this->postJson('/api/login', ['username' => 'u471fb', 'password' => 'password123'])->assertOk();

        $this->assertEqualsCanonicalizing(['PMS', 'POS', 'SYS'], $response->json('applications'));
    }

    public function test_fb_permissions_belong_to_the_pos_application(): void
    {
        $this->seed(RbacMatrixSeeder::class);

        $this->assertGreaterThan(0, Permission::where('module', 'FB')->count());
        $this->assertSame(0, Permission::where('module', 'FB')->where('application_code', '!=', 'POS')->count());
        $this->assertSame(0, Permission::where('module', '!=', 'FB')->where('application_code', 'POS')->count());
    }

    public function test_fb_role_permissions_only_apply_when_the_position_has_the_pos_application(): void
    {
        $this->seed(RbacMatrixSeeder::class);
        $branch = SystemBranch::create(['code' => 'B1', 'name' => 'CN 1']);
        $role = Role::create(['code' => 'fb_471', 'name' => 'FB 471', 'level' => 3, 'is_active' => true]);
        $fbView = Permission::where('code', 'fb.view')->firstOrFail();
        \App\Models\BranchRolePermission::create(['system_branch_id' => $branch->id, 'role_id' => $role->id, 'permission_id' => $fbView->id]);

        $pmsOnly = $this->user();
        $this->assign($pmsOnly, $this->position('P_PMS'), $branch, 'PMS', $role);
        $this->assertFalse($pmsOnly->hasPermission('fb.view', $branch->id));

        $withPos = User::factory()->create(['username' => 'u471pos', 'is_active_user' => true]);
        $this->assign($withPos, $this->position('P_POS'), $branch, 'POS', $role);
        $this->assertTrue($withPos->hasPermission('fb.view', $branch->id));
    }

    public function test_default_fb_positions_and_super_admin_are_given_the_pos_application(): void
    {
        SystemBranch::create(['code' => 'B1', 'name' => 'CN 1']);
        foreach (['SA', 'FB'] as $code) {
            OrganizationDepartment::firstOrCreate(['code' => $code], ['name' => $code, 'is_active' => true]);
        }
        foreach (['super_admin', 'fb_manager', 'fb_staff'] as $code) {
            Role::create(['code' => $code, 'name' => $code, 'level' => 3, 'is_active' => true]);
        }
        $this->seed(RbacMatrixSeeder::class);

        $fbPositionApps = PositionBranchRole::whereIn('role_id', Role::whereIn('code', ['fb_manager', 'fb_staff'])->pluck('id'))
            ->pluck('application_code')->unique()->values()->all();
        $this->assertSame(['POS'], $fbPositionApps);

        $superApps = PositionBranchRole::where('role_id', Role::where('code', 'super_admin')->value('id'))
            ->pluck('application_code')->unique()->sort()->values()->all();
        $this->assertSame(['PMS', 'POS'], $superApps);
    }
}
