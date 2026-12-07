<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Task 471 (note 4/12): phân quyền F&B thuộc ứng dụng POS (Provista F&B), không còn nằm trong ứng dụng PMS.
 * - Chuyển các quyền module FB sang application_code = POS (mã quyền giữ nguyên).
 * - Vị trí đang có Role chứa quyền FB ở ứng dụng PMS được gán thêm ứng dụng POS (cùng Role) để không mất quyền,
 *   nhân viên giữ vị trí đó nhận ứng dụng POS tương ứng. Super Admin được thêm ứng dụng POS.
 */
return new class extends Migration
{
    public function up(): void
    {
        $system = config('database_domains.system_connection', 'mysql_system');
        $schema = Schema::connection($system);
        if (! $schema->hasTable('permissions') || ! $schema->hasColumn('permissions', 'application_code')) {
            return;
        }

        $db = DB::connection($system);
        $db->table('permissions')->where('module', 'FB')->update(['application_code' => 'POS']);

        if (! $schema->hasTable('position_branch_roles') || ! $schema->hasTable('branch_role_permissions')) {
            return;
        }

        $fbIds = $db->table('permissions')->where('module', 'FB')->pluck('id');
        $superRoleId = $db->table('roles')->where('code', 'super_admin')->value('id');
        $now = now();

        $pmsAssignments = $db->table('position_branch_roles')->where('application_code', 'PMS')->where('is_active', true)->get();
        foreach ($pmsAssignments as $assignment) {
            $hasFb = (int) $assignment->role_id === (int) $superRoleId
                || $db->table('branch_role_permissions')
                    ->where('system_branch_id', $assignment->system_branch_id)
                    ->where('role_id', $assignment->role_id)
                    ->whereIn('permission_id', $fbIds)
                    ->exists();
            if (! $hasFb) {
                continue;
            }

            $db->table('position_branch_roles')->updateOrInsert(
                ['position_id' => $assignment->position_id, 'system_branch_id' => $assignment->system_branch_id, 'application_code' => 'POS'],
                ['role_id' => $assignment->role_id, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]
            );

            if ($schema->hasTable('user_branch_positions')) {
                $holders = $db->table('user_branch_positions')
                    ->where('position_id', $assignment->position_id)
                    ->where('system_branch_id', $assignment->system_branch_id)
                    ->where('application_code', 'PMS')
                    ->pluck('user_id');
                foreach ($holders as $userId) {
                    $db->table('user_branch_positions')->updateOrInsert(
                        ['user_id' => $userId, 'system_branch_id' => $assignment->system_branch_id, 'application_code' => 'POS'],
                        ['position_id' => $assignment->position_id, 'created_at' => $now, 'updated_at' => $now]
                    );
                }
            }
        }
    }

    public function down(): void
    {
        $system = config('database_domains.system_connection', 'mysql_system');
        if (Schema::connection($system)->hasTable('permissions')) {
            DB::connection($system)->table('permissions')->where('module', 'FB')->update(['application_code' => 'PMS']);
        }
    }
};
