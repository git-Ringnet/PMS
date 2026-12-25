<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;

/**
 * Báo cáo thống kê mã giá phòng (dòng 648, 23/12): cột Trẻ em lấy cả trẻ em và em bé
 * (phòng có 1 trẻ em + 1 em bé phải lên 2, trước đây chỉ lên 1).
 */
return new class extends Migration
{
    public function up(): void
    {
        (new ReportProcedurePatch())->apply($this->patches(), false);
    }

    public function down(): void
    {
        (new ReportProcedurePatch())->apply($this->patches(), true);
    }

    private function patches(): array
    {
        return [
            'rpt_room_rate_statistics' => [
                [
                    'COALESCE(pt.children_qty, 0) AS Children,',
                    'COALESCE(pt.children_qty, 0) + COALESCE(pt.babies, 0) AS Children,',
                ],
            ],
        ];
    }
};
