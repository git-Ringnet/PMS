<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Dòng 548: thứ tự hình thức thanh toán khách chốt: Cash, Bank, Credit, City ledger, Complimentary, Voucher. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['CA', 'BT', 'CD', 'AC', 'CL', 'VO'] as $index => $code) {
            DB::table('payment_methods')->where('code', $code)->update(['order' => $index + 1]);
        }
    }

    public function down(): void
    {
        // Không khôi phục thứ tự cũ vì mỗi chi nhánh có thể đã nhập khác nhau.
    }
};
