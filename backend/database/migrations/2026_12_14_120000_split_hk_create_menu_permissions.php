<?php

use App\Support\ModuleScreens;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Dòng R603: Tách quyền màn Tạo menu (hk.create_menu) thành Xem / Thêm / Sửa / Xóa,
 * đồng thời giữ quyền cho các vai trò đã có hk.create_menu.edit hoặc hk.warehouse.manage.
 */
return new class extends Migration
{
    public function up(): void
    {
        $system = config('database_domains.system_connection', 'mysql_system');
        if (! Schema::connection($system)->hasTable('permissions')) {
            return;
        }

        ModuleScreens::sync();
    }

    public function down(): void
    {
        $system = config('database_domains.system_connection', 'mysql_system');
        $schema = Schema::connection($system);
        if (! $schema->hasTable('permissions')) {
            return;
        }

        $db = DB::connection($system);
        $ids = $db->table('permissions')
            ->whereIn('code', ['hk.create_menu.create', 'hk.create_menu.delete'])
            ->pluck('id');

        if ($ids->isNotEmpty()) {
            if ($schema->hasTable('branch_role_permissions')) {
                $db->table('branch_role_permissions')->whereIn('permission_id', $ids)->delete();
            }
            if ($schema->hasTable('role_permissions')) {
                $db->table('role_permissions')->whereIn('permission_id', $ids)->delete();
            }
            $db->table('permissions')->whereIn('id', $ids)->delete();
        }
    }
};
