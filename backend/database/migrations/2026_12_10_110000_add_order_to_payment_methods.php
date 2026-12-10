<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Dòng 548: thứ tự hiển thị hình thức thanh toán ở màn Đặt cọc, Thanh toán trước, Thanh toán. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('payment_methods', 'order')) {
            Schema::table('payment_methods', function (Blueprint $table) {
                $table->integer('order')->nullable()->after('name');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('payment_methods', 'order')) {
            Schema::table('payment_methods', function (Blueprint $table) {
                $table->dropColumn('order');
            });
        }
    }
};
