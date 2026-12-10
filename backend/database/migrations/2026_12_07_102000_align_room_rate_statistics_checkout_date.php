<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    private const PROCEDURE = 'rpt_room_rate_statistics';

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
        // sp_287 uses CheckoutDate for the displayed date and for date-range eligibility.
        return [
            ['COALESCE(pt.departure_date, pt.CheckoutDate) AS DepartureDate', 'COALESCE(pt.CheckoutDate, pt.departure_date) AS DepartureDate'],
            ['DATEDIFF(COALESCE(pt.departure_date, pt.CheckoutDate), pt.arrival_date)', 'DATEDIFF(COALESCE(pt.CheckoutDate, pt.departure_date), pt.arrival_date)'],
            ['OR COALESCE(pt.departure_date, pt.CheckoutDate) BETWEEN v_from AND v_to', 'OR COALESCE(pt.CheckoutDate, pt.departure_date) BETWEEN v_from AND v_to'],
            ['OR (pt.arrival_date < v_from AND COALESCE(pt.departure_date, pt.CheckoutDate) > v_to)', 'OR (pt.arrival_date < v_from AND COALESCE(pt.CheckoutDate, pt.departure_date) > v_to)'],
        ];
    }
};
