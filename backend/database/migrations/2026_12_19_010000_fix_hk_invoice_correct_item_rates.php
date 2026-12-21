<?php

use Database\ReportPatches\HkInvoiceProcedures;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../report_patches/HkInvoiceProcedures.php';

return new class extends Migration
{
    private const ORIGINAL = 'COALESCE(d.Rate, 0) AS ItemRate';

    // Only the displayed unit price changes. Quantity and stored line totals are already signed.
    private const SIGNED = <<<'SQL'
CASE WHEN fb.Status = 'Correct' AND d.TotalAmount < 0
                 THEN -ABS(COALESCE(d.Rate, 0))
                 ELSE COALESCE(d.Rate, 0) END AS ItemRate
SQL;

    public function up(): void
    {
        $this->replaceRates(false);
    }

    public function down(): void
    {
        $this->replaceRates(true);
    }

    private function replaceRates(bool $rollback): void
    {
        HkInvoiceProcedures::apply(DB::connection($this->getConnection()), false, $rollback, [
            [self::ORIGINAL, self::SIGNED],
        ]);
    }
};
