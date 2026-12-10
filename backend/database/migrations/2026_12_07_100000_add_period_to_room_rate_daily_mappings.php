<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Task 526 note 04/12: lưu giá cũ của loại giá trên từng ngày khi điều chỉnh bảng giá,
 * để các ngày trước ngày điều chỉnh giữ nguyên giá ban đầu.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('room_rate_daily_mappings', 'Period')) {
            return;
        }

        Schema::table('room_rate_daily_mappings', function (Blueprint $table) {
            $table->longText('Period')->nullable()->after('Code');
        });
    }

    public function down(): void
    {
        if (!Schema::hasColumn('room_rate_daily_mappings', 'Period')) {
            return;
        }

        Schema::table('room_rate_daily_mappings', function (Blueprint $table) {
            $table->dropColumn('Period');
        });
    }
};
