<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('room_classes', function (Blueprint $table): void {
            $table->boolean('legacy_is_day_use')->nullable();
        });

        Schema::table('bookings', function (Blueprint $table): void {
            $table->boolean('legacy_walk_in')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bookings', fn (Blueprint $table) => $table->dropColumn('legacy_walk_in'));
        Schema::table('room_classes', fn (Blueprint $table) => $table->dropColumn('legacy_is_day_use'));
    }
};
