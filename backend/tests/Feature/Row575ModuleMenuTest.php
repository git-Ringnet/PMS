<?php

namespace Tests\Feature;

use App\Models\ModuleMenuItem;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Task 575 (note 3/12): cấu hình menu cho module - thêm màn hình sang module khác, chế độ chỉ xem.
 * Chế độ chỉ xem chặn cả API: request ghi gửi từ màn chỉ xem bị từ chối.
 */
class Row575ModuleMenuTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $user = User::factory()->create();
        $role = Role::firstOrCreate(['code' => 'super_admin'], ['name' => 'Super', 'level' => 1, 'is_active' => true]);
        $user->roles()->attach($role->id);

        return $user;
    }

    private function payload(array $extra = []): array
    {
        return array_merge(['module_route' => '/housekeeping', 'tab' => 'available', 'label' => 'Phòng trống', 'access_mode' => 'view_only'], $extra);
    }

    public function test_admin_can_add_a_screen_to_another_module_as_view_only(): void
    {
        $response = $this->actingAs($this->admin())->postJson('/api/module-menu-items', $this->payload())->assertCreated();

        $this->assertSame('view_only', $response->json('data.access_mode'));
        $this->assertDatabaseHas('module_menu_items', ['module_route' => '/housekeeping', 'tab' => 'available', 'is_active' => 1]);
    }

    public function test_every_logged_in_user_can_read_the_active_menu_items(): void
    {
        ModuleMenuItem::create($this->payload());
        ModuleMenuItem::create($this->payload(['tab' => 'search', 'is_active' => false]));

        $rows = $this->actingAs(User::factory()->create())->getJson('/api/module-menu-items')->assertOk()->json('data');

        $this->assertSame(['available'], collect($rows)->pluck('tab')->all());
    }

    public function test_only_admin_can_change_the_menu(): void
    {
        $this->actingAs(User::factory()->create())->postJson('/api/module-menu-items', $this->payload())->assertStatus(403);
    }

    public function test_unknown_module_screen_or_mode_and_duplicates_are_rejected(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->postJson('/api/module-menu-items', $this->payload(['module_route' => '/reports']))->assertStatus(422);
        $this->actingAs($admin)->postJson('/api/module-menu-items', $this->payload(['tab' => 'checkout']))->assertStatus(422);
        $this->actingAs($admin)->postJson('/api/module-menu-items', $this->payload(['access_mode' => 'write']))->assertStatus(422);

        $this->actingAs($admin)->postJson('/api/module-menu-items', $this->payload())->assertCreated();
        $this->actingAs($admin)->postJson('/api/module-menu-items', $this->payload())->assertStatus(422);
    }

    public function test_admin_can_change_mode_toggle_and_delete(): void
    {
        $admin = $this->admin();
        $item = ModuleMenuItem::create($this->payload());

        $this->actingAs($admin)->putJson("/api/module-menu-items/{$item->id}", ['access_mode' => 'full', 'is_active' => false, 'label' => 'Đổi tên'])->assertOk();
        $item->refresh();
        $this->assertSame('full', $item->access_mode);
        $this->assertFalse($item->is_active);
        $this->assertSame('Đổi tên', $item->label);

        $this->actingAs($admin)->deleteJson("/api/module-menu-items/{$item->id}")->assertOk();
        $this->assertDatabaseMissing('module_menu_items', ['id' => $item->id]);
    }

    public function test_view_only_screen_rejects_write_requests_but_allows_reading(): void
    {
        $admin = $this->admin();
        $headers = ['X-Screen-Mode' => 'view-only'];

        $this->actingAs($admin)->withHeaders($headers)->postJson('/api/bookings', [])
            ->assertStatus(403)->assertJsonPath('code', 'VIEW_ONLY_SCREEN');
        $this->actingAs($admin)->withHeaders($headers)->deleteJson('/api/bookings/1')->assertStatus(403)->assertJsonPath('code', 'VIEW_ONLY_SCREEN');
        $this->actingAs($admin)->withHeaders($headers)->putJson('/api/bookings/1', [])->assertStatus(403)->assertJsonPath('code', 'VIEW_ONLY_SCREEN');

        $this->actingAs($admin)->withHeaders($headers)->getJson('/api/module-menu-items')->assertOk();
    }

    public function test_view_only_screen_still_allows_saving_personal_view_settings(): void
    {
        $response = $this->actingAs($this->admin())->withHeaders(['X-Screen-Mode' => 'view-only'])->putJson('/api/user-settings', []);

        $this->assertNotSame('VIEW_ONLY_SCREEN', $response->json('code'));
    }

    public function test_without_the_header_writes_follow_normal_permissions(): void
    {
        $response = $this->actingAs($this->admin())->postJson('/api/bookings', []);

        $this->assertNotSame('VIEW_ONLY_SCREEN', $response->json('code'));
    }
}
