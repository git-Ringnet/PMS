<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Task 568: đổi màu nền hệ thống chỉ ghi một dòng cho mỗi lần đổi thật. */
class Row568SystemLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_theme_color_is_logged_once_with_old_and_new_value(): void
    {
        $this->actingAs(User::factory()->withRole('super_admin')->create());
        $last = (int) ActivityLog::max('id');

        $this->putJson('/api/system-theme', ['color' => '#ff0000'])->assertOk();
        // Lưu lại đúng màu đang dùng (kể cả khác chữ hoa/thường) không ghi thêm
        $this->putJson('/api/system-theme', ['color' => '#ff0000'])->assertOk();
        $this->putJson('/api/system-theme', ['color' => '#FF0000'])->assertOk();
        $this->putJson('/api/system-theme', ['color' => '#00ff00'])->assertOk();

        $this->assertSame([
            '* Đổi màu nền hệ thống: #006bdb -> #ff0000',
            '* Đổi màu nền hệ thống: #FF0000 -> #00ff00',
        ], ActivityLog::where('id', '>', $last)->orderBy('id')->pluck('description')->all());
    }
}
