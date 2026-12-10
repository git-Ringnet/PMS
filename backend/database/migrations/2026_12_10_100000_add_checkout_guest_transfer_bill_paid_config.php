<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Dòng 546: check out 1 khách trong phòng còn khách ở.
 * 0 (mặc định): bill và dòng thanh toán của khách out giữ nguyên ở khách đó.
 * 1: chuyển bill và dòng thanh toán của khách đã thanh toán xong sang khách chính đang ở còn lại.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('hotel_configs')->where('name', 'CheckOutGuest_TransferBillPaidToPrimaryGuest')->exists()) {
            return;
        }

        DB::table('hotel_configs')->insert([
            'name' => 'CheckOutGuest_TransferBillPaidToPrimaryGuest',
            'value' => '0',
            'description' => 'Check out 1 khách: 0 = bill và thanh toán của khách vẫn ở khách đó; 1 = chuyển bill và thanh toán của khách đã thanh toán xong sang khách chính đang ở còn lại của phòng.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('hotel_configs')->where('name', 'CheckOutGuest_TransferBillPaidToPrimaryGuest')->delete();
    }
};
