<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    private const PATCH = ['rpt_inhouse_rooms' => [
        [
            'GREATEST(br.ActutalNumOfDays - 1, 0)',
            'GREATEST(CAST(br.ActutalNumOfDays AS SIGNED) - 1, 0)',
        ],
        [
        <<<'SQL'
OR (rd.stay_date <> v_system_date AND rd.stay_date >= br.arrival_date
                AND rd.stay_date < br.departure_date AND rd.has_room_night = 1)
SQL,
        <<<'SQL'
OR (rd.stay_date <> v_system_date AND rd.stay_date >= br.arrival_date
                AND rd.stay_date < br.departure_date
                AND (
                    rd.has_room_night = 1
                    OR (p_actual = 0 AND rd.stay_date > v_system_date AND br.status IN (0, 1))
                ))
SQL,
        ],
    ]];

    public function up(): void
    {
        (new ReportProcedurePatch)->apply(self::PATCH, false);
    }

    public function down(): void
    {
        (new ReportProcedurePatch)->apply(self::PATCH, true);
    }
};
