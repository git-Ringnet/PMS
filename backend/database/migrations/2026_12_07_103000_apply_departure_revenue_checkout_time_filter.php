<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    private const PROCEDURE = 'rpt_revenue_by_departure_date';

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
                <<<'SQL'
UPPER(COALESCE(sbd.ServiceId, sb.ServiceId, '')) AS service_code,
            UPPER(COALESCE(sbd.DepartmentId, sb.DepartmentId, '')) AS department,
SQL,
                <<<'SQL'
UPPER(COALESCE(sbd.ServiceId, sb.ServiceId, '')) AS service_code,
            NULLIF(TRIM(pt.CheckoutTime), '') AS checkout_time,
            UPPER(COALESCE(sbd.DepartmentId, sb.DepartmentId, '')) AS department,
SQL,
            ],
            [
                'WHERE departure_date BETWEEN p_from_date AND p_to_date',
                <<<'SQL'
WHERE TIMESTAMP(departure_date, COALESCE(checkout_time, NULLIF(TRIM(p_from_time), ''), '00:00:00'))
            BETWEEN TIMESTAMP(p_from_date, COALESCE(NULLIF(TRIM(p_from_time), ''), '00:00:00'))
                AND TIMESTAMP(p_to_date, COALESCE(NULLIF(TRIM(p_to_time), ''), '23:59:59'))
SQL,
            ],
        ];
    }
};
