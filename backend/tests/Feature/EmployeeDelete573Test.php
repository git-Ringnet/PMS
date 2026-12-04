<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Task 573 (note 03/12) / TC_HT_05: nhân viên chưa có phát sinh thao tác thì xóa hẳn;
 * đã có phát sinh thì không xóa, chỉ ngừng sử dụng và báo rõ lý do.
 */
class EmployeeDelete573Test extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $user = User::factory()->create(['name' => 'Admin 573']);
        $role = Role::firstOrCreate(['code' => 'admin_573'], ['name' => 'Admin 573', 'level' => 1, 'is_active' => true]);
        foreach (['system.user.manage', 'system.user.view'] as $code) {
            $permission = Permission::firstOrCreate(['code' => $code], ['name' => $code, 'module' => 'SYSTEM']);
            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }
        $user->roles()->attach($role->id);

        return $user;
    }

    public function test_new_employee_without_activity_is_deleted(): void
    {
        $staff = User::factory()->create(['name' => 'NV mới 573']);
        $role = Role::firstOrCreate(['code' => 'staff_573'], ['name' => 'Staff 573', 'level' => 5, 'is_active' => true]);
        $staff->roles()->attach($role->id);
        // Chỉ đăng nhập thử thì chưa tính là phát sinh thao tác.
        ActivityLog::create(['user_id' => $staff->id, 'user_name' => $staff->name, 'action' => 'login', 'module' => 'auth', 'description' => 'Đăng nhập']);

        $this->actingAs($this->admin())
            ->deleteJson("/api/users/{$staff->id}")
            ->assertOk()
            ->assertJsonPath('deleted', true);

        $this->assertNull(User::find($staff->id));
        $this->assertDatabaseMissing('user_roles', ['user_id' => $staff->id]);
    }

    public function test_employee_with_activity_is_only_deactivated_with_clear_message(): void
    {
        $staff = User::factory()->create(['name' => 'NV cũ 573']);
        ActivityLog::create(['user_id' => $staff->id, 'user_name' => $staff->name, 'action' => 'Add', 'module' => 'booking', 'description' => '* Thêm đăng ký']);

        $this->actingAs($this->admin())
            ->deleteJson("/api/users/{$staff->id}")
            ->assertOk()
            ->assertJsonPath('deleted', false)
            ->assertJsonPath('message', "Nhân viên '{$staff->name}' đã có phát sinh thao tác trên hệ thống nên không xóa được, đã chuyển sang ngừng sử dụng.");

        $this->assertNotNull(User::find($staff->id));
        $this->assertFalse((bool) $staff->fresh()->is_active_user);
    }

    public function test_employee_who_posted_bills_is_not_deleted(): void
    {
        $staff = User::factory()->create(['name' => 'NV post bill 573']);
        \App\Models\ServiceBill::create([
            'Date' => '2026-09-02 00:00:00', 'OpenTime' => '10:00', 'Guest' => 'Khách 573', 'DepartmentId' => 'FO', 'ServiceId' => 'MB',
            'Quantity' => 1, 'Amount' => 10000, 'Status' => 1, 'Username' => $staff->username,
        ]);

        $this->actingAs($this->admin())
            ->deleteJson("/api/users/{$staff->id}")
            ->assertOk()
            ->assertJsonPath('deleted', false);

        $this->assertNotNull(User::find($staff->id));
    }

    public function test_delete_is_written_to_activity_log(): void
    {
        $staff = User::factory()->create(['name' => 'NV log 573']);

        $this->actingAs($this->admin())->deleteJson("/api/users/{$staff->id}")->assertOk();

        $this->assertSame(
            "* Xóa nhân viên '{$staff->name}' (Tên đăng nhập: {$staff->username})",
            ActivityLog::where('target_type', 'User')->where('target_id', (string) $staff->id)->value('description')
        );
    }
}
