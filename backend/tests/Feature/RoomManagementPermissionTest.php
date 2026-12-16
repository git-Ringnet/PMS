<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacMatrixSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Quản lý phòng: phân quyền theo màn hình. Có quyền Xem màn hình thì xem được cả Thống kê phòng lẫn Doanh thu;
 * không có thì chặn cả hai. Sales có bản quyền riêng (sales.fo.room_manage.view).
 */
class RoomManagementPermissionTest extends TestCase
{
    use RefreshDatabase;

    private function userWith(array $codes): User
    {
        $this->seed(RbacMatrixSeeder::class);
        $role = Role::create(['code' => 'rm_'.uniqid(), 'name' => 'Test', 'level' => 3, 'is_active' => true]);
        $role->permissions()->sync(Permission::whereIn('code', $codes)->pluck('id'));
        $user = User::factory()->create();
        $user->roles()->attach($role->id);

        return $user;
    }

    private function callStatus(User $user, string $mode, string $module): int
    {
        return $this->actingAs($user)
            ->json('GET', "/api/room-management/report?mode=$mode&from=2026-09-01&to=2026-09-01", [], ['X-Module' => $module, 'X-Screen' => 'manage-rooms'])
            ->status();
    }

    public function test_permission_is_a_single_view_right_named_for_both_modes(): void
    {
        $this->seed(RbacMatrixSeeder::class);
        $rows = Permission::where('screen_code', 'fo.room_manage')->where('screen_type', '<>', 'feature')->get();
        $this->assertSame(['view'], $rows->pluck('action')->all());
        $this->assertStringContainsString('Doanh thu', $rows->first()->name);
    }

    public function test_user_without_the_screen_permission_is_blocked_in_both_modes(): void
    {
        $user = $this->userWith(['fo.frontdesk.view']);
        foreach (['statistics', 'revenue'] as $mode) {
            $this->assertSame(403, $this->callStatus($user, $mode, 'frontdesk'), $mode);
            $this->assertSame(403, $this->callStatus($user, $mode, 'export'), $mode);
        }
        $this->actingAs($user)->getJson('/api/room-management/export?mode=revenue&from=2026-09-01&to=2026-09-01')->assertStatus(403);
    }

    public function test_view_permission_opens_statistics_and_revenue_without_extra_rights(): void
    {
        $user = $this->userWith(['fo.frontdesk.view', 'fo.room_manage.view']);
        foreach (['statistics', 'revenue'] as $mode) {
            $this->assertNotSame(403, $this->callStatus($user, $mode, 'frontdesk'), $mode);
        }
    }

    public function test_sales_module_uses_its_own_screen_permission(): void
    {
        $reception = $this->userWith(['fo.room_manage.view']);
        $this->assertNotSame(403, $this->callStatus($reception, 'revenue', 'frontdesk'));
        $this->assertSame(403, $this->callStatus($reception, 'revenue', 'reservation'));

        $sales = $this->userWith(['fo.reservation.view', 'sales.fo.room_manage.view']);
        $this->assertNotSame(403, $this->callStatus($sales, 'revenue', 'reservation'));
        $this->assertSame(403, $this->callStatus($sales, 'revenue', 'frontdesk'));
    }
}
