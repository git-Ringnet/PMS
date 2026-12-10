<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    private const PATCH = [
        'rpt_cancelled_invoices_payments' => [
            ["DATE_FORMAT(COALESCE(am.created_at, am.date), '%d/%m/%Y') AS CreatedDate",
                "DATE_FORMAT(COALESCE(am.date, am.created_at), '%d/%m/%Y') AS CreatedDate"],
            ['CAST(COALESCE(am.created_at, am.date) AS DATE) BETWEEN v_from AND v_to',
                'CAST(COALESCE(am.date, am.created_at) AS DATE) BETWEEN v_from AND v_to'],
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
