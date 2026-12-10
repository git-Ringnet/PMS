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
                'LEFT JOIN booking_rooms AS br ON br.id = COALESCE(NULLIF(sb.RentalRoomId2, 0), NULLIF(sb.RentalRoomId1, 0))',
                <<<'SQL'
LEFT JOIN booking_rooms AS br ON br.id = COALESCE(
        NULLIF(NULLIF(sb.RentalRoomId2, ''), '0'),
        NULLIF(NULLIF(sb.RentalRoomId1, ''), '0')
    )
SQL,
            ],
            [
                'LEFT JOIN payments AS pay ON pay.id = sb.PaymentId',
                <<<'SQL'
LEFT JOIN payments AS pay
        ON pay.id = sb.PaymentId
        AND NOT EXISTS (
            SELECT 1 FROM payments AS settlement_lookup
            WHERE settlement_lookup.payment_id = CAST(sb.PaymentId AS CHAR)
        )
SQL,
            ],
        ];
    }
};
