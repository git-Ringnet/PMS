<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    private const HOUSEKEEPING_PROCEDURES = [
        'rpt_laundry_invoices',
        'rpt_breakage_invoices',
        'rpt_minibar_invoices',
        'rpt_laundry_invoices_by_product',
        'rpt_breakage_invoices_by_product',
        'rpt_minibar_invoices_by_product',
    ];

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
        return array_fill_keys(self::HOUSEKEEPING_PROCEDURES, [['d.Deleted = 0', 'd.Deleted IN (0, 2)']]);
    }
};
