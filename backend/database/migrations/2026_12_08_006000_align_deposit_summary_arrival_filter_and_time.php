<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;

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
        return ['rpt_deposits_summary' => [
            [
                "COALESCE(s.payment_time, p.open_time, DATE_FORMAT(p.created_at, '%H:%i')) AS TimePayment",
                "LEFT(COALESCE(s.payment_time, p.open_time, DATE_FORMAT(p.created_at, '%H:%i')), 5) AS TimePayment",
            ],
            [
                '(COALESCE(p_option, 1) = 5 AND COALESCE(br.arrival_date, b.arrival_date) BETWEEN COALESCE(p_from_date, CURRENT_DATE()) AND COALESCE(p_to_date, CURRENT_DATE()))',
                <<<'SQL'
(COALESCE(p_option, 1) = 5 AND (
            b.arrival_date BETWEEN COALESCE(p_from_date, CURRENT_DATE()) AND COALESCE(p_to_date, CURRENT_DATE())
            OR br.arrival_date BETWEEN COALESCE(p_from_date, CURRENT_DATE()) AND COALESCE(p_to_date, CURRENT_DATE())
        ))
SQL,
            ],
        ]];
    }
};
