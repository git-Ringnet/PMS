<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Công suất công ty / Chi tiết công suất công ty: lọc "Chọn người dùng".
 * Ngày đã Sang ngày (số chụp) lấy người bán = sales_person, trống thì người tạo. Phần hôm nay / tương lai
 * lại khớp nếu sales_person HOẶC người tạo trùng -> lọc người tạo ra cả booking đã giao người bán khác
 * (chỉ ở ngày live), cộng các người dùng lại lớn hơn tổng báo cáo. Sửa phần live theo đúng cách của số chụp.
 * Chỉ sửa 2 báo cáo này; không sinh lại rpt_company_occupancy_items (Doanh thu theo người bán).
 */
return new class extends Migration
{
    private const OR_FILTER = "OR b.sales_person COLLATE utf8mb4_unicode_ci = p_user_sale OR b.created_by COLLATE utf8mb4_unicode_ci = p_user_sale)";

    private const ONE_FILTER = "OR COALESCE(NULLIF(b.sales_person, ''), b.created_by) COLLATE utf8mb4_unicode_ci = p_user_sale)";

    public function up(): void
    {
        $this->run(false);
    }

    public function down(): void
    {
        $this->run(true);
    }

    private function run(bool $rollback): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql') {
            return;
        }

        (new ReportProcedurePatch)->apply([
            'rpt_company_occupancy' => [
                [self::OR_FILTER, self::ONE_FILTER],
                ["COALESCE(b.sales_person, b.created_by, '')", "COALESCE(NULLIF(b.sales_person, ''), b.created_by, '')"],
            ],
            'rpt_company_occupancy_detail' => [
                [self::OR_FILTER, self::ONE_FILTER],
            ],
        ], $rollback);
    }
};
