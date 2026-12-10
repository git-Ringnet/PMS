<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        (new ReportProcedurePatch)->apply($this->patches(), false);
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'mysql'
            && DB::table('templates')
                ->where('report_data_source_id', DB::table('report_data_sources')->where('code', 'CHECKED_OUT_GUESTS')->select('id'))
                ->where('content_html', 'like', '%CheckoutDateDisplay%')
                ->exists()) {
            throw new RuntimeException('A checked-out guests template still uses CheckoutDateDisplay.');
        }

        (new ReportProcedurePatch)->apply($this->patches(), true);
    }

    private function patches(): array
    {
        return ['rpt_checked_out_guests' => [[
            <<<'SQL'
        brg.actual_checkout_date AS CheckoutDate,
        brg.actual_checkout_time AS CheckoutTime,
SQL,
            <<<'SQL'
        brg.actual_checkout_date AS CheckoutDate,
        DATE_FORMAT(brg.actual_checkout_date, '%d/%m/%Y') AS CheckoutDateDisplay,
        brg.actual_checkout_time AS CheckoutTime,
SQL,
        ]]];
    }
};
