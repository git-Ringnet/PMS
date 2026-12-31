<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\ActivityLogController;
use App\Models\ActivityLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

/** Danh sách Lịch sử thao tác: phân trang khi trùng giá trị sắp xếp, và bộ lọc Màn hình. */
class ActivityLogListTest extends TestCase
{
    use RefreshDatabase;

    private function log(string $component, int $version = 2): int
    {
        return ActivityLog::create([
            'user_name' => 'A', 'action' => 'Modify', 'module' => 'other', 'component' => $component,
            'description' => 'x', 'log_version' => $version, 'created_at' => '2026-12-30 08:00:00',
        ])->id;
    }

    private function index(array $query): array
    {
        $request = Request::create('/api/activity-logs', 'GET', $query);
        $this->app->instance('request', $request); // paginate() đọc số trang từ request hiện hành

        return (new ActivityLogController())->index($request)->getData(true)['data'];
    }

    public function test_rows_with_equal_sort_value_are_ordered_by_id_so_pages_never_repeat(): void
    {
        ActivityLog::query()->delete();
        $ids = array_map(fn () => $this->log('Room map'), range(1, 5));

        foreach (['action', 'module', 'created_at', 'user_name'] as $sort) {
            foreach (['desc', 'asc'] as $dir) {
                $got = [];
                foreach ([1, 2, 3] as $page) {
                    $got = array_merge($got, array_column($this->index(['sort_by' => $sort, 'sort_dir' => $dir, 'per_page' => 2, 'page' => $page]), 'id'));
                }
                $this->assertSame($dir === 'desc' ? array_reverse($ids) : $ids, $got, "{$sort} {$dir}");
            }
        }
    }

    public function test_screen_filter_uses_the_same_names_as_the_table(): void
    {
        ActivityLog::query()->delete();
        $oldLogin = $this->log('LoginPage', 1);
        $newLogin = $this->log('Đăng nhập');
        $oldBooking = $this->log('Booking', 1);
        $oldManage = $this->log('Quản lý Đặt phòng', 1);
        $oldMap = $this->log('Sơ đồ phòng', 1);
        $map = $this->log('Room map');

        $options = (new ActivityLogController())->stats()->getData(true)['data']['components_list'];
        $this->assertEqualsCanonicalizing(['Đăng nhập', 'Tạo đăng ký', 'Room map'], $options);

        $expected = ['Đăng nhập' => [$oldLogin, $newLogin], 'Tạo đăng ký' => [$oldBooking, $oldManage], 'Room map' => [$oldMap, $map]];
        foreach ($expected as $screen => $ids) {
            $rows = $this->index(['component' => $screen]);
            $this->assertEqualsCanonicalizing($ids, array_column($rows, 'id'), $screen);
        }
    }
}
