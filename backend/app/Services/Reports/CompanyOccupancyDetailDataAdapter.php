<?php

namespace App\Services\Reports;

final class CompanyOccupancyDetailDataAdapter
{
    public function adapt(array $result): array
    {
        $rows = $result['rows'] ?? [];
        if ($rows === []) {
            $result['aggregate']['rows']['summary_average_rate'] = 0;
            $result['aggregate']['rows']['summary_average_rate_original'] = 0;

            return $result;
        }

        $totalNonHuNights = 0.0;
        $weightedTotalByDate = 0.0;
        $totalPaidNights = 0.0;
        $weightedOriginal = 0.0;

        foreach ($rows as $row) {
            $rn = (float) ($row['RoomNight'] ?? 0);
            $hu = (float) ($row['HuRoomNights'] ?? $row['Hu'] ?? 0);
            $nonHu = max(0.0, $rn - $hu);
            $avg = (float) ($row['AverageRate'] ?? 0);
            $totalNonHuNights += $nonHu;
            $weightedTotalByDate += isset($row['TotalByDate']) ? (float) $row['TotalByDate'] : ($nonHu * $avg);

            $foc = (float) ($row['FocRoomNights'] ?? $row['Foc'] ?? 0);
            $paid = max(0.0, $rn - $foc - $hu);
            $origAvg = (float) ($row['AverageRateOriginal'] ?? 0);
            $totalPaidNights += $paid;
            $weightedOriginal += isset($row['OriginalTotal']) ? (float) $row['OriginalTotal'] : ($paid * $origAvg);
        }

        $result['aggregate']['rows']['summary_average_rate'] = $totalNonHuNights > 0
            ? round($weightedTotalByDate / $totalNonHuNights, 0)
            : 0;
        $result['aggregate']['rows']['summary_average_rate_original'] = $totalPaidNights > 0
            ? round($weightedOriginal / $totalPaidNights, 0)
            : 0;

        return $result;
    }
}
