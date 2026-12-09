<?php

use App\Support\ModuleScreens;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phân quyền màn hình 08/12 (góp ý lần 3): mỗi phân hệ có bộ quyền riêng cho từng màn hình (Sales tách khỏi Lễ tân,
 * Minibar / Giặt ủi / Đền bù... có quyền riêng). Bản riêng được cấp sẵn theo quyền gốc để không ai mất quyền.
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
            if (! $schema->hasColumn('permissions', 'alias_of')) {
                $table->string('alias_of', 120)->nullable()->after('is_hidden');
                $table->string('alias_scope', 60)->nullable()->after('alias_of');
                $table->index('alias_scope');
            }
        });

        // Màn hình thêm tay từ menu (bản trước) nay đã có quyền riêng sẵn -> bỏ bản thêm tay.
        $db = DB::connection($system);
        $paths = ['/housekeeping?tab=minibar', '/housekeeping?tab=laundry', '/housekeeping?tab=compensation', '/housekeeping?tab=invoice-search'];
        $ids = $db->table('permissions')->where('is_custom', true)->whereIn('path', $paths)->pluck('id');
        if ($ids->isNotEmpty()) {
            $db->table('branch_role_permissions')->whereIn('permission_id', $ids)->delete();
            if ($schema->hasTable('role_permissions')) {
                $db->table('role_permissions')->whereIn('permission_id', $ids)->delete();
            }
            $db->table('permissions')->whereIn('id', $ids)->delete();
        }

        ModuleScreens::sync();
    }

    public function down(): void
    {
        $system = config('database_domains.system_connection', 'mysql_system');
        $schema = Schema::connection($system);
        if (! $schema->hasColumn('permissions', 'alias_of')) {
            return;
        }
        $db = DB::connection($system);
        $ids = $db->table('permissions')->whereNotNull('alias_scope')
            ->orWhereIn('screen_code', array_keys(ModuleScreens::NEW_SCREENS))->pluck('id');
        $db->table('branch_role_permissions')->whereIn('permission_id', $ids)->delete();
        if ($schema->hasTable('role_permissions')) {
            $db->table('role_permissions')->whereIn('permission_id', $ids)->delete();
        }
        $db->table('permissions')->whereIn('id', $ids)->delete();
        $schema->table('permissions', function (Blueprint $table) {
            $table->dropIndex(['alias_scope']);
            $table->dropColumn(['alias_of', 'alias_scope']);
        });
    }
};
