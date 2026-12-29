<?php

namespace App\Services\Reports;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Computes weighted period summary ratios for ROOM_FORECAST (`sp_023`) footers
 * so totals reflect SUM(numerator) / SUM(denominator) instead of unweighted daily averages.
 */
class RoomForecastDataAdapter
{
    public function adapt(array $data): array
    {
        $rows = array_values(array_filter($data['rows'] ?? [], 'is_array'));

        $occ = 0.0;
        $hu = 0.0;
        $foc = 0.0;
        $roomSales = 0.0;
        $rm = 0.0;
        $rmDay = 0.0;
        $revenue = 0.0;
        $avail = 0.0;

        foreach ($rows as $row) {
            $occ += (float) ($row['OccRooms'] ?? 0);
            $hu += (float) ($row['HouseUse'] ?? 0);
            $foc += (float) ($row['FOCAll'] ?? 0);
            $roomSales += (float) ($row['RoomSales'] ?? 0);
            $rm += (float) ($row['RM'] ?? 0);
            $rmDay += (float) ($row['RMDay'] ?? 0);
            $revenue += (float) ($row['Revenue'] ?? 0);
            $avail += (float) ($row['RoomAvible'] ?? 0);
        }

        $avgIncludesOther = $this->avgRateIncludesOtherRoomRevenue();
        $includeDayUseInRoomRev = $this->includeDayUseInRoomRevenue();
        $avgRev = $avgIncludesOther ? $revenue : ($rm + ($includeDayUseInRoomRev ? $rmDay : 0.0));
        $paidSales = max($roomSales - $foc, 0.0);
        $paidOcc = max($occ - $hu - $foc, 0.0);

        $data['forecast_totals'] = [
            'AvgRate' => $roomSales > 0 ? round($avgRev / $roomSales, 0) : 0.0,
            'AvgRate2' => $paidSales > 0 ? round($avgRev / $paidSales, 0) : 0.0,
            'PercentOccupancy' => $avail > 0 ? round(($occ * 100.0) / $avail, 2) : 0.0,
            'PercentOccupancy1' => $avail > 0 ? round(($paidOcc * 100.0) / $avail, 2) : 0.0,
            'RevPAR' => $avail > 0 ? round($revenue / $avail, 0) : 0.0,
        ];

        return $data;
    }

    private function avgRateIncludesOtherRoomRevenue(): bool
    {
        try {
            if (! Schema::hasTable('hotel_configs')) {
                return false;
            }
            $value = DB::table('hotel_configs')
                ->whereRaw('LOWER(name) = ?', ['averageroomrateincludedothersroomrevenue'])
                ->value('value');

            return in_array(strtolower(trim((string) $value)), ['1', 'true', 'yes'], true);
        } catch (Throwable) {
            return false;
        }
    }

    private function includeDayUseInRoomRevenue(): bool
    {
        try {
            if (! Schema::hasTable('hotel_configs')) {
                return true;
            }
            $value = DB::table('hotel_configs')
                ->whereRaw('LOWER(name) = ?', ['includedayuseinroomrevenue'])
                ->value('value');

            if ($value === null || trim((string) $value) === '') {
                return true;
            }

            return in_array(strtolower(trim((string) $value)), ['1', 'true', 'yes'], true);
        } catch (Throwable) {
            return true;
        }
    }
}
