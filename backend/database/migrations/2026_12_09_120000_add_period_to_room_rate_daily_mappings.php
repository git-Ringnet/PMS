<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Task 526 (Th note 4/12): giá đã chụp của từng ngày. Khi sửa giá một loại giá (TT/CT...), các ngày dùng loại giá đó
 * mà trước ngày điều chỉnh giữ lại bảng giá cũ ở cột này; trống = lấy giá hiện tại của loại giá.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('room_rate_daily_mappings', 'Period')) {
            Schema::table('room_rate_daily_mappings', function (Blueprint $table) {
                $table->longText('Period')->nullable()->after('Code');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('room_rate_daily_mappings', 'Period')) {
            Schema::table('room_rate_daily_mappings', function (Blueprint $table) {
                $table->dropColumn('Period');
            });
        }
    }
};
