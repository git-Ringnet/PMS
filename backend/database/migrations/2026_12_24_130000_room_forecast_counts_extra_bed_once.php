<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;

/**
 * Báo cáo dự đoán bán phòng: cột "DT phòng khác" cộng giường phụ 2 lần khi EB được khai ở cả Revenue lẫn RevenueER, nên
 * DT phòng + P.Theo giờ + DT phòng khác không bằng Doanh Thu. EB đã được cộng riêng nên bỏ khỏi danh sách RevenueER.
 * Cột Doanh Thu không đổi.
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
        $before = "    SET v_eb_in_revenue = IF(FIND_IN_SET('EB', v_revenue_codes) > 0, 1, 0);\n\n";
        $after = '    SET v_breakfast_adult_rate = COALESCE(';

        return ['rpt_room_forecast' => [[
            $before.$after,
            $before."    -- EB cộng riêng vào cột ER, bỏ khỏi RevenueER để không tính 2 lần.\n    SET v_er_codes = TRIM(BOTH ',' FROM REPLACE(CONCAT(',', v_er_codes, ','), ',EB,', ','));\n\n".$after,
        ]]];
    }
};
