<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Quản lý phòng: phân quyền theo màn hình. Một quyền Xem màn hình cho cả hai chế độ
 * (Thống kê phòng và Doanh thu), không có quyền riêng cho doanh thu. Chỉ đổi tên quyền cho người cấu hình hiểu rõ.
 */
return new class extends Migration
{
    private const CODES = ['fo.room_manage.view', 'sales.fo.room_manage.view'];

    public function up(): void
    {
        $this->rename('Xem quản lý phòng (Thống kê phòng và Doanh thu)');
    }

    public function down(): void
    {
        $this->rename('Xem quản lý phòng');
    }

    private function rename(string $name): void
    {
        $system = config('database_domains.system_connection', 'mysql_system');
        if (! Schema::connection($system)->hasTable('permissions')) {
            return;
        }
        DB::connection($system)->table('permissions')->whereIn('code', self::CODES)->update(['name' => $name, 'updated_at' => now()]);
    }
};
