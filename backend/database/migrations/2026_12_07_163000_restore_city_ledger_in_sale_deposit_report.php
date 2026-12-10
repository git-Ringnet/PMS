<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    private const PATCH = [
        'rpt_deposits_sale' => [
            ["AND UPPER(TRIM(COALESCE(p.payment_method_id, ''))) <> 'AC'",
                '/* Include City Ledger according to the sp_039 department and method filters. */'],
            ['p.open_time AS OpenTime', "LEFT(p.open_time, 5) AS OpenTime"],
        ],
    ];

    public function up(): void
    {
        (new ReportProcedurePatch)->apply(self::PATCH, false);
    }

    public function down(): void
    {
        (new ReportProcedurePatch)->apply(self::PATCH, true);
    }
};
