<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Task 566 (note 02/12): thanh toán một folio từng đánh dấu "đã thanh toán" (Status = 2) cho mọi bill buồng phòng
 * cùng số phòng, kể cả bill của folio chưa thanh toán -> bill chính chưa thanh toán không chuyển được
 * ("Cannot transfer a paid service."). Đưa các bản sao buồng phòng bị lệch về Status = 1 theo bill chính.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('housekeeping_service_bills') || !Schema::hasTable('service_bills')) {
            return;
        }

        DB::table('housekeeping_service_bills as h')
            ->join('service_bills as s', 's.Ma', '=', 'h.BillServiceId')
            ->where('h.Status', 2)
            ->where('h.BillEdit', 0)
            ->where('s.Status', 1)
            ->where('s.Edit', 0)
            ->whereNull('s.PaymentId')
            ->update(['h.Status' => 1]);
    }

    public function down(): void
    {
        // Không hoàn tác: dữ liệu cũ bị ghi lệch.
    }
};
