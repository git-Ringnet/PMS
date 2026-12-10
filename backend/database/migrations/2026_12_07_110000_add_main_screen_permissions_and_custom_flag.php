<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Task 574 (note 3/12): bổ sung các màn hình chính còn thiếu trong danh mục phân quyền (chỉ quyền Xem) và
 * cột is_custom để biết màn hình nào do người dùng tự thêm (được phép xóa). Đồng bộ với RbacMatrixSeeder.
 * Vai trò đang có quyền vào Lễ tân / Đặt phòng được cấp sẵn quyền Xem các màn hình mới để không bị mất màn hình đang dùng.
 */
return new class extends Migration
{
    private const SCREENS = [
        'fo.room_map' => ['Sơ đồ phòng', 'fo.room_map.view', 'Xem sơ đồ phòng'],
        'fo.room_availability' => ['Phòng trống (Thống kê phòng trống)', 'fo.room_availability.view', 'Xem phòng trống'],
        'fo.room_plan' => ['Kế hoạch phòng', 'fo.room_plan.view', 'Xem kế hoạch phòng'],
        'fo.general_search' => ['Tìm kiếm chung', 'fo.general_search.view', 'Xem tìm kiếm chung'],
        'fo.room_manage' => ['Quản lý phòng', 'fo.room_manage.view', 'Xem quản lý phòng'],
        'fo.shift_work' => ['D.S công việc (Công việc theo ca)', 'fo.shift_work.view', 'Xem danh sách công việc'],
    ];

    public function up(): void
    {
        $system = config('database_domains.system_connection', 'mysql_system');
        $schema = Schema::connection($system);
        if (! $schema->hasTable('permissions')) {
            return;
        }

        if (! $schema->hasColumn('permissions', 'is_custom')) {
            $schema->table('permissions', function (Blueprint $table) {
                $table->boolean('is_custom')->default(false)->after('sort_order');
            });
        }
        if (! $schema->hasColumn('permissions', 'screen_code')) {
            return;
        }

        $db = DB::connection($system);
        $now = now();
        $sortOrder = (int) $db->table('permissions')->max('sort_order');
        $newIds = [];

        foreach (self::SCREENS as $screenCode => [$screenName, $code, $name]) {
            $db->table('permissions')->updateOrInsert(['code' => $code], [
                'name' => $name, 'module' => 'FO', 'application_code' => 'PMS', 'screen_code' => $screenCode,
                'screen_name' => $screenName, 'action' => 'view', 'screen_type' => 'screen',
                'sort_order' => ++$sortOrder, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $newIds[] = $db->table('permissions')->where('code', $code)->value('id');
        }

        $db->table('permissions')->where('screen_code', 'fo.guest')->update(['screen_name' => 'Thông tin khách hàng (Hồ sơ khách)']);
        // Tên cũ "Sơ đồ phòng" trùng với màn hình Sơ đồ phòng mới nên đổi cho rõ: quyền này là vào module Lễ tân.
        $db->table('permissions')->where('screen_code', 'fo.frontdesk')->update(['screen_name' => 'Lễ tân - vào module (Front Desk)']);

        $baseIds = $db->table('permissions')->whereIn('code', ['fo.frontdesk.view', 'fo.booking.view'])->pluck('id');
        if ($baseIds->isEmpty()) {
            return;
        }

        if ($schema->hasTable('role_permissions')) {
            $roleIds = $db->table('role_permissions')->whereIn('permission_id', $baseIds)->distinct()->pluck('role_id');
            foreach ($roleIds as $roleId) {
                foreach ($newIds as $permissionId) {
                    $db->table('role_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $permissionId]);
                }
            }
        }

        if ($schema->hasTable('branch_role_permissions')) {
            $pairs = $db->table('branch_role_permissions')->whereIn('permission_id', $baseIds)
                ->select('system_branch_id', 'role_id')->distinct()->get();
            foreach ($pairs as $pair) {
                foreach ($newIds as $permissionId) {
                    $db->table('branch_role_permissions')->insertOrIgnore([
                        'system_branch_id' => $pair->system_branch_id, 'role_id' => $pair->role_id,
                        'permission_id' => $permissionId, 'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        $system = config('database_domains.system_connection', 'mysql_system');
        $schema = Schema::connection($system);
        if (! $schema->hasTable('permissions')) {
            return;
        }
        $db = DB::connection($system);
        $ids = $db->table('permissions')->whereIn('code', array_column(self::SCREENS, 1))->pluck('id');
        foreach (['branch_role_permissions', 'role_permissions'] as $table) {
            if ($schema->hasTable($table)) {
                $db->table($table)->whereIn('permission_id', $ids)->delete();
            }
        }
        $db->table('permissions')->whereIn('id', $ids)->delete();
        if ($schema->hasColumn('permissions', 'is_custom')) {
            $schema->table('permissions', fn (Blueprint $table) => $table->dropColumn('is_custom'));
        }
    }
};
