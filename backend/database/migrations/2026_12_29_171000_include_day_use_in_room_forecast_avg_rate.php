<?php

use App\Support\ReportProcedurePatch;
use Illuminate\Database\Migrations\Migration;

/**
 * Include Day Use room revenue (RMDay) in ROOM_FORECAST AvgRate / AvgRate2
 * when AverageRoomRateIncludedOthersRoomRevenue = 0 and IncludeDayUseInRoomRevenue = 1.
 * Leaves AverageRoomRateIncludedOthersRoomRevenue = 1, Revenue, RM, RMDay, OccRooms,
 * RoomSales, PercentOccupancy, and RevPAR untouched.
 */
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
        $oldAvg = <<<'SQL'
        CAST(COALESCE(ROUND((CASE WHEN v_avg_rate_inc_other = 1 THEN Revenue ELSE RM END) / NULLIF(RoomSales, 0), 0), 0) AS DECIMAL(15,2)) AS AvgRate,
        CAST(COALESCE(ROUND((CASE WHEN v_avg_rate_inc_other = 1 THEN Revenue ELSE RM END) / NULLIF(GREATEST(RoomSales - FOCAll, 0), 0), 0), 0) AS DECIMAL(15,2)) AS AvgRate2,
SQL;

        $newAvg = <<<'SQL'
        CAST(COALESCE(ROUND((CASE WHEN v_avg_rate_inc_other = 1 THEN Revenue ELSE RM + CASE WHEN v_include_day_use_in_rev = 1 THEN RMDay ELSE 0 END END) / NULLIF(RoomSales, 0), 0), 0) AS DECIMAL(15,2)) AS AvgRate,
        CAST(COALESCE(ROUND((CASE WHEN v_avg_rate_inc_other = 1 THEN Revenue ELSE RM + CASE WHEN v_include_day_use_in_rev = 1 THEN RMDay ELSE 0 END END) / NULLIF(GREATEST(RoomSales - FOCAll, 0), 0), 0), 0) AS DECIMAL(15,2)) AS AvgRate2,
SQL;

        return [
            'rpt_room_forecast' => [
                [$oldAvg, $newAvg],
            ],
        ];
    }
};
