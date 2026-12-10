<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    private const PATCH = [
        'rpt_complimentary_rooms' => [[
            'GREATEST(br.ActutalNumOfDays - IF(br.is_day_use = 1, 0, 1), 0)',
            'GREATEST(CAST(br.ActutalNumOfDays AS SIGNED) - IF(br.is_day_use = 1, 0, 1), 0)',
        ]],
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
