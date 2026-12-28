<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;

/**
 * Báo cáo doanh thu đăng ký theo ngày đi (dòng 649): store trả thêm CheckoutRoomId để nhấp đúp mở hóa đơn của đúng phòng.
 * Khi nhóm theo đăng ký thì để trống, mở hóa đơn của đăng ký. Số liệu và cột hiển thị không đổi.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new ReportProcedurePatch)->apply($this->patches(), false);
    }

    public function down(): void
    {
        (new ReportProcedurePatch)->apply($this->patches(), true);
    }

    private function patches(): array
    {
        return [
            'rpt_revenue_by_departure_date' => [[
                "        PaymentMethod\n    FROM aggregated\n",
                "        PaymentMethod,\n        GroupRoomCode AS CheckoutRoomId\n    FROM aggregated\n",
            ]],
        ];
    }
};
