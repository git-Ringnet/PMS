<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Chỉ thêm index để tìm bill theo đăng ký nhanh hơn; không thay đổi dữ liệu. */
return new class extends Migration
{
    private const INDEXES = [
        'service_bills_registerid1_index' => 'RegisterId1',
        'service_bills_registerid2_index' => 'RegisterID2',
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $name => $column) {
            if (Schema::hasColumn('service_bills', $column) && !Schema::hasIndex('service_bills', $name)) {
                Schema::table('service_bills', fn (Blueprint $table) => $table->index($column, $name));
            }
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::INDEXES) as $name) {
            if (Schema::hasTable('service_bills') && Schema::hasIndex('service_bills', $name)) {
                Schema::table('service_bills', fn (Blueprint $table) => $table->dropIndex($name));
            }
        }
    }
};
