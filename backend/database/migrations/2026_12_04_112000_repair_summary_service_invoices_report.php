<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    private const PROCEDURE = 'rpt_summary_service_invoices';

    public function up(): void
    {
        (new ReportProcedurePatch)->apply([self::PROCEDURE => $this->patches()], false);
    }

    public function down(): void
    {
        (new ReportProcedurePatch)->apply([self::PROCEDURE => $this->patches()], true);
    }

    private function patches(): array
    {
        return [
            [
                "COALESCE(NULLIF(pm.code, ''), NULLIF(pay.payment_method_id, ''), '') AS PaymentMethod",
                <<<'SQL'
COALESCE((
            SELECT GROUP_CONCAT(DISTINCT NULLIF(settlement.payment_method_id, '')
                ORDER BY settlement.payment_method_id SEPARATOR ',')
            FROM payments settlement
            WHERE settlement.payment_id = CAST(sb.PaymentId AS CHAR)
        ), NULLIF(pm.code, ''), NULLIF(pay.payment_method_id, ''), '') AS PaymentMethod
SQL,
            ],
        ];
    }
};
