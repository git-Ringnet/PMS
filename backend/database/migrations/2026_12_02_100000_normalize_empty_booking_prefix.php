<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Dòng 561 (note 01/12): tiền tố mã đăng ký bị xóa trong Cấu hình khách sạn được lưu NULL nên báo cáo SQL
 * (COALESCE(prefix, 'GAL') hoặc CONCAT(prefix, id)) quay về GAL hoặc mã rỗng. Chuẩn hóa NULL thành chuỗi rỗng
 * cho khớp với ứng dụng (HotelSetting::bookingCodePrefix).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hotel_settings') && Schema::hasColumn('hotel_settings', 'prefix_booking_id')) {
            DB::table('hotel_settings')->whereNull('prefix_booking_id')->update(['prefix_booking_id' => '']);
        }
    }

    public function down(): void
    {
        // Không hoàn tác: NULL và chuỗi rỗng đều nghĩa là không có tiền tố.
    }
};
