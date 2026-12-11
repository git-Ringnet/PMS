<?php

use App\Support\PermissionMerge;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Task 597-603 (note 10/12): gom các ô quyền trùng, thêm chức năng No-show cho Sang ngày, các chức năng của
 * Kế hoạch phòng, ô Thêm / Xóa của Tạo menu. Vai trò đang thao tác được thì giữ nguyên thao tác.
 */
return new class extends Migration
{
    public function up(): void
    {
        PermissionMerge::run();
    }

    public function down(): void
    {
        $db = DB::connection(config('database_domains.system_connection', 'mysql_system'));
        $db->table('permissions')->whereIn('code', PermissionMerge::HIDDEN)->orWhereIn('alias_of', PermissionMerge::HIDDEN)->update(['is_hidden' => false]);
    }
};
