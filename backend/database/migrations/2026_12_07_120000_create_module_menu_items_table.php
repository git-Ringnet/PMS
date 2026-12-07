<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Task 575: cấu hình menu cho module - mỗi dòng là một màn hình (tab) được mở trong một module,
 * ở chế độ đầy đủ hoặc chỉ xem. Màn hình mượn từ module khác (vd Phòng trống bên Buồng phòng) cũng nằm ở đây.
 */
return new class extends Migration
{
    public function up(): void
    {
        $schema = Schema::connection(config('database_domains.system_connection', 'mysql_system'));
        if ($schema->hasTable('module_menu_items')) {
            return;
        }

        $schema->create('module_menu_items', function (Blueprint $table) {
            $table->id();
            $table->string('module_route', 30);
            $table->string('tab', 40);
            $table->string('label', 120)->nullable();
            $table->string('access_mode', 20)->default('view_only');
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['module_route', 'tab']);
        });
    }

    public function down(): void
    {
        Schema::connection(config('database_domains.system_connection', 'mysql_system'))->dropIfExists('module_menu_items');
    }
};
