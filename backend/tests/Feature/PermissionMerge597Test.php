<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\PermissionMerge;
use Database\Seeders\RbacMatrixSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Task 597-603 (note 10/12). */
class PermissionMerge597Test extends TestCase
{
    use RefreshDatabase;

    private function userWith(array $codes): User
    {
        $this->seed(RbacMatrixSeeder::class);
        $role = Role::create(['code' => 'test_' . uniqid(), 'name' => 'Test', 'level' => 3, 'is_active' => true]);
        $ids = Permission::whereIn('code', $codes)->pluck('id');
        $this->assertCount(count($codes), $ids, 'Thiếu mã quyền: ' . implode(', ', array_diff($codes, Permission::whereIn('id', $ids)->pluck('code')->all())));
        $role->permissions()->sync($ids);
        $user = User::factory()->create();
        $user->roles()->attach($role->id);

        return $user;
    }

    private function denied(User $user, string $method, string $uri, string $module, string $screen): bool
    {
        $response = $this->actingAs($user)->json($method, $uri, [], ['X-Module' => $module, 'X-Screen' => $screen]);

        return $response->status() === 403;
    }

    public function test_duplicate_rows_are_hidden_but_module_access_stays(): void
    {
        $this->seed(RbacMatrixSeeder::class);
        foreach (['fo.payment.create', 'fo.checkin', 'fo.checkout', 'fo.room.move', 'fo.booking.noshow', 'hk.room.status', 'fo.frontdesk.add', 'hk.service.post_bill'] as $code) {
            $this->assertTrue((bool) Permission::where('code', $code)->value('is_hidden'), $code);
        }
        $this->assertFalse((bool) Permission::where('code', 'fo.frontdesk.view')->value('is_hidden'));
        $this->assertSame('Nhận phòng / giao phòng nhanh', Permission::where('code', 'fo.room_map.quick_checkin')->value('name'));
        // Buồng phòng chỉ xem Kế hoạch phòng, Sales không giao phòng -> không có ô thừa.
        $this->assertFalse(Permission::where('code', 'like', 'hkm.fo.room_plan.%')->where('screen_type', 'feature')->exists());
        $this->assertFalse(Permission::where('code', 'sales.fo.room_plan.checkin')->exists());
        foreach (['fo.night_audit.noshow', 'fo.room_plan.create_booking', 'sales.fo.room_plan.cancel_room', 'hk.create_menu.add', 'hk.create_menu.delete'] as $code) {
            $this->assertTrue(Permission::where('code', $code)->exists(), $code);
        }
    }

    public function test_hidden_permissions_follow_the_remaining_checkboxes(): void
    {
        $this->seed(RbacMatrixSeeder::class);
        $id = fn (string $code) => (int) Permission::where('code', $code)->value('id');

        // Chỉ tích Thanh toán trong Hóa đơn -> có quyền thu tiền; không tích gì thì quyền cũ bị bỏ dù gửi lên.
        $ids = PermissionMerge::apply([$id('fo.bill.pay')]);
        $this->assertContains($id('fo.payment.create'), $ids);
        $ids = PermissionMerge::apply([$id('fo.bill.view'), $id('fo.payment.create'), $id('fo.checkin'), $id('fo.room.move')]);
        $this->assertNotContains($id('fo.payment.create'), $ids);
        $this->assertNotContains($id('fo.checkin'), $ids);
        $this->assertNotContains($id('fo.room.move'), $ids);
        $this->assertContains($id('fo.checkin'), PermissionMerge::apply([$id('fo.room_map.quick_checkin')]));

        // Buồng phòng: Post bill đi theo ô Thêm của đúng màn.
        $ids = PermissionMerge::apply([$id('hk.minibar.bill')]);
        $this->assertContains($id('hk.minibar.post_bill'), $ids);
        $this->assertNotContains($id('hk.service.post_bill'), $ids);
        $this->assertNotContains($id('hk.minibar.cancel_bill'), $ids);
    }

    public function test_row_597_noshow_needs_its_own_checkbox(): void
    {
        $without = $this->userWith(['fo.frontdesk.view', 'fo.night_audit']);
        $this->assertTrue($this->denied($without, 'POST', '/api/night-audit/no-show', 'frontdesk', 'day-close'));
        $this->assertTrue($this->denied($without, 'POST', '/api/night-audit/late-check-in', 'frontdesk', 'day-close'));
        $with = $this->userWith(['fo.frontdesk.view', 'fo.night_audit', 'fo.night_audit.noshow']);
        $this->assertFalse($this->denied($with, 'POST', '/api/night-audit/no-show', 'frontdesk', 'day-close'));
    }

    public function test_row_598_room_plan_actions_have_their_own_checkboxes(): void
    {
        $viewer = $this->userWith(['fo.frontdesk.view', 'fo.room_plan.view', 'fo.booking.view', 'fo.booking.create', 'fo.booking.edit', 'fo.booking.cancel']);
        $this->assertTrue($this->denied($viewer, 'POST', '/api/bookings', 'frontdesk', 'room-plan'));

        $this->assertTrue($this->denied($viewer, 'PUT', '/api/bookings/999999/rooms/999999', 'frontdesk', 'room-plan'));
        $mover = $this->userWith(['fo.frontdesk.view', 'fo.room_plan.view', 'fo.room_plan.room_move']);
        $this->assertFalse($this->denied($mover, 'PUT', '/api/bookings/999999/rooms/999999', 'frontdesk', 'room-plan'));

        $creator = $this->userWith(['fo.frontdesk.view', 'fo.room_plan.view', 'fo.room_plan.create_booking']);
        $this->assertFalse($this->denied($creator, 'POST', '/api/bookings', 'frontdesk', 'room-plan'));
    }

    public function test_row_603_create_menu_add_edit_delete_are_separate(): void
    {
        $editor = $this->userWith(['hk.create_menu.view', 'hk.create_menu.edit']);
        $this->assertTrue($this->denied($editor, 'POST', '/api/products', 'housekeeping', 'create-menu'));
        $this->assertTrue($this->denied($editor, 'POST', '/api/product-categories', 'housekeeping', 'create-menu'));
        $this->assertFalse($this->denied($editor, 'POST', '/api/products/bulk-toggle-active', 'housekeeping', 'create-menu'));

        $adder = $this->userWith(['hk.create_menu.view', 'hk.create_menu.add']);
        $this->assertFalse($this->denied($adder, 'POST', '/api/products', 'housekeeping', 'create-menu'));
        $this->assertTrue($this->denied($adder, 'POST', '/api/products/bulk-toggle-active', 'housekeeping', 'create-menu'));
    }
}
