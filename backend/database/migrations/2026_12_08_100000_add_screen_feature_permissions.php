<?php

use App\Support\ScreenFeatures;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phân quyền màn hình (call khách 08/12): mỗi nút/thao tác trong màn hình là một quyền chức năng nằm dưới màn hình
 * đó (<màn hình>.<chức năng>, screen_type = 'feature'), thêm cờ is_hidden để ẩn màn hình khỏi bảng phân quyền thay cho xóa.
 * Vai trò đang có quyền cũ tương ứng được cấp sẵn chức năng mới để sau nâng cấp không mất thao tác đang dùng.
 */
return new class extends Migration
{
    public function up(): void
    {
        $system = config('database_domains.system_connection', 'mysql_system');
        $schema = Schema::connection($system);
        if (! $schema->hasTable('permissions')) {
            return;
        }

        $schema->table('permissions', function (Blueprint $table) use ($schema) {
            $table->string('action', 30)->nullable()->change();
            if (! $schema->hasColumn('permissions', 'is_hidden')) {
                $table->boolean('is_hidden')->default(false)->after('is_custom');
            }
        });

        $db = DB::connection($system);
        $order = (int) $db->table('permissions')->max('sort_order');
        $featureIds = [];
        foreach (ScreenFeatures::all() as [$screen, $key, $name]) {
            $view = $db->table('permissions')->where('screen_code', $screen)->where('screen_type', '<>', 'feature')
                ->orderByRaw("action = 'view' desc")->first();
            if (! $view) {
                continue;
            }
            $code = ScreenFeatures::code($screen, $key);
            $values = [
                'name' => $name,
                'module' => $view->module,
                'application_code' => $view->application_code,
                'screen_code' => $screen,
                'screen_name' => $view->screen_name,
                'action' => $key,
                'screen_type' => 'feature',
                'is_custom' => false,
                'updated_at' => now(),
            ];
            $id = $db->table('permissions')->where('code', $code)->value('id');
            if ($id) {
                $db->table('permissions')->where('id', $id)->update($values);
            } else {
                $id = $db->table('permissions')->insertGetId($values + ['code' => $code, 'sort_order' => ++$order, 'created_at' => now()]);
            }
            $featureIds[$code] = $id;
        }

        // Cấp mặc định theo quyền cũ cho từng vai trò ở từng chi nhánh.
        $codeById = $db->table('permissions')->whereIn('code', ScreenFeatures::sourceCodes())->pluck('code', 'id');
        if ($schema->hasTable('branch_role_permissions')) {
            $grants = $db->table('branch_role_permissions')->whereIn('permission_id', $codeById->keys())
                ->get(['system_branch_id', 'role_id', 'permission_id'])
                ->groupBy(fn ($row) => $row->system_branch_id . ':' . $row->role_id);
            foreach ($grants as $key => $rows) {
                [$branchId, $roleId] = explode(':', $key);
                foreach (ScreenFeatures::derive($rows->map(fn ($row) => $codeById[$row->permission_id])->all()) as $code) {
                    if (! isset($featureIds[$code])) {
                        continue;
                    }
                    $exists = $db->table('branch_role_permissions')->where(['system_branch_id' => $branchId, 'role_id' => $roleId, 'permission_id' => $featureIds[$code]])->exists();
                    if (! $exists) {
                        $db->table('branch_role_permissions')->insert(['system_branch_id' => $branchId, 'role_id' => $roleId, 'permission_id' => $featureIds[$code], 'created_at' => now(), 'updated_at' => now()]);
                    }
                }
            }
        }
        if ($schema->hasTable('role_permissions')) {
            $grants = $db->table('role_permissions')->whereIn('permission_id', $codeById->keys())->get(['role_id', 'permission_id'])->groupBy('role_id');
            foreach ($grants as $roleId => $rows) {
                foreach (ScreenFeatures::derive($rows->map(fn ($row) => $codeById[$row->permission_id])->all()) as $code) {
                    if (isset($featureIds[$code])) {
                        $db->table('role_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $featureIds[$code]]);
                    }
                }
            }
        }
    }

    public function down(): void
    {
        $system = config('database_domains.system_connection', 'mysql_system');
        $db = DB::connection($system);
        $ids = $db->table('permissions')->where('screen_type', 'feature')->pluck('id');
        $db->table('branch_role_permissions')->whereIn('permission_id', $ids)->delete();
        $db->table('role_permissions')->whereIn('permission_id', $ids)->delete();
        $db->table('permissions')->whereIn('id', $ids)->delete();
        if (Schema::connection($system)->hasColumn('permissions', 'is_hidden')) {
            Schema::connection($system)->table('permissions', fn (Blueprint $table) => $table->dropColumn('is_hidden'));
        }
    }
};
