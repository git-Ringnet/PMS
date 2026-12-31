<?php

namespace App\Services\Reports;

use Illuminate\Support\Facades\DB;

final class CompanyOccupancyDataAdapter
{
    public function adapt(array $result): array
    {
        $inputRows = $result['rows'] ?? [];
        $needsRevConfig = false;
        foreach ($inputRows as $candidate) {
            if (! array_key_exists('Revenue', $candidate) && ! array_key_exists('RoomRevenue', $candidate)) {
                $needsRevConfig = true;
                break;
            }
        }
        $ebInRev = true;
        $erInRev = true;
        if ($needsRevConfig) {
            try {
                $revRaw = DB::table('hotel_configs')
                    ->whereRaw("LOWER(name) = 'revenue'")
                    ->value('value');
                if ($revRaw !== null && trim((string) $revRaw) !== '') {
                    $revCodes = array_filter(array_map('trim', explode(',', strtoupper((string) $revRaw))));
                    $ebInRev = in_array('EB', $revCodes, true);
                    $erInRev = in_array('ER', $revCodes, true);
                }
            } catch (\Throwable) {
                $ebInRev = true;
                $erInRev = true;
            }
        }

        $rows = array_map(static function (array $row) use ($ebInRev, $erInRev): array {
            // The legacy grouped-detail layout exposes RM and EB separately,
            // while its default column "Doanh thu phòng" is RM + EB + ER (gated
            // by hotel_configs.Revenue). Prefer Revenue, then RoomRevenue to avoid
            // double-counting EB/ER when the procedure already includes them.
            $hasRmRevenue = array_key_exists('RmRevenue', $row) && $row['RmRevenue'] !== null;
            $rmRevenue = (float) ($row['RmRevenue'] ?? $row['RoomRevenue'] ?? 0);
            $extraBedRevenue = (float) ($row['ExtraBedRevenue'] ?? 0);
            $extraRollawayRevenue = (float) ($row['ExtraRollawayRevenue'] ?? 0);

            $row['RmRevenue'] = $rmRevenue;
            $row['Revenue'] = (float) (
                $row['Revenue']
                ?? $row['RoomRevenue']
                ?? ($hasRmRevenue
                    ? $rmRevenue + ($ebInRev ? $extraBedRevenue : 0.0) + ($erInRev ? $extraRollawayRevenue : 0.0)
                    : $rmRevenue)
            );

            return $row;
        }, $inputRows);
        $params = $result['parameters'] ?? [];
        $rows = $this->withCompanyDrill($rows, $params);
        $result['rows'] = $rows;
        $groupBy = strtoupper((string) ($params['p_group_by'] ?? 'COMPANY'));
        $isGrouped = ! in_array($groupBy, ['COMPANY', 'NONE', ''], true);

        $result['parameters']['p_is_grouped'] = $isGrouped ? '1' : '0';

        if (empty($rows)) {
            $result['aggregate']['rows']['summary_occupancy'] = 0;
            $result['aggregate']['rows']['summary_actual_adr'] = 0;
            $result['aggregate']['rows']['summary_rack_adr'] = 0;
            $result['aggregate']['rows']['summary_average_revenue'] = 0;

            return $result;
        }

        $totalRoomNight = array_sum(array_map(static fn (array $row): float => (float) ($row['RoomNight'] ?? 0), $rows));
        $totalRevenue = array_sum(array_map(static fn (array $row): float => (float) ($row['TotalRevenue'] ?? ($row['Revenue'] ?? $row['RoomRevenue'] ?? 0) + ($row['FbRevenue'] ?? 0) + ($row['OtherRevenue'] ?? 0)), $rows));
        // legacy func_store148: Actual ADR uses TotalByDate (RM after the BF
        // toggle), while Rack ADR uses OriginalTotal. EB/ER and a master bill
        // therefore remain visible in revenue but do not distort Actual ADR.
        $totalByDate = array_sum(array_map(static fn (array $row): float => (float) ($row['TotalByDate'] ?? $row['Revenue'] ?? $row['RoomRevenue'] ?? 0), $rows));
        $originalTotal = array_sum(array_map(static fn (array $row): float => (float) ($row['OriginalTotal'] ?? $row['RackRevenue'] ?? $row['TotalByDate'] ?? $row['Revenue'] ?? $row['RoomRevenue'] ?? 0), $rows));
        $totalFoc = array_sum(array_map(static fn (array $row): float => (float) ($row['FocRoomNights'] ?? $row['Foc'] ?? 0), $rows));
        $totalHu = array_sum(array_map(static fn (array $row): float => (float) ($row['HuRoomNights'] ?? $row['Hu'] ?? 0), $rows));
        // TotalRoomAvailable là tổng công suất của toàn kỳ. RoomAvailable có thể là
        // công suất của từng group ngày nên không được lấy làm tổng báo cáo.
        $totalRoomAvailable = (int) ($rows[0]['TotalRoomAvailable'] ?? $rows[0]['RoomAvailable'] ?? 0);

        if ($totalRoomAvailable <= 0) {
            $totalRoomAvailable = 1;
        }

        $summaryOccupancy = round(($totalRoomNight * 100.0) / $totalRoomAvailable, 2);
        $nonHuNights = $totalRoomNight - $totalHu;
        $summaryActualAdr = $nonHuNights > 0 ? round($totalByDate / $nonHuNights, 0) : 0;
        $paidNights = $totalRoomNight - $totalFoc - $totalHu;
        $summaryRackAdr = $paidNights > 0 ? round($originalTotal / $paidNights, 0) : 0;
        $summaryAverageRevenue = ($totalRoomNight - $totalHu) > 0
            ? round($totalRevenue / ($totalRoomNight - $totalHu), 0)
            : 0;

        $result['aggregate']['rows']['summary_occupancy'] = $summaryOccupancy;
        $result['aggregate']['rows']['summary_actual_adr'] = $summaryActualAdr;
        $result['aggregate']['rows']['summary_rack_adr'] = $summaryRackAdr;
        $result['aggregate']['rows']['summary_average_revenue'] = $summaryAverageRevenue;

        $fieldNames = array_column($result['fields'] ?? [], 'name');
        foreach ([
            ['name' => 'RmRevenue', 'type' => 'number', 'nullable' => true],
            ['name' => 'Revenue', 'type' => 'number', 'nullable' => true],
            ['name' => 'CompanyDrill', 'type' => 'string', 'nullable' => true],
        ] as $field) {
            if (! in_array($field['name'], $fieldNames, true)) {
                $result['fields'][] = $field;
            }
        }

        return $result;
    }

    /**
     * Nhấp đúp mã công ty: mở Chi tiết công suất công ty theo công ty đang chọn,
     * cùng kỳ và bộ lọc. Dòng nhóm theo ngày / thị trường / nguồn khách truyền
     * thêm ngày / thị trường / nguồn của nhóm. Khách lẻ (không có công ty) không truyền.
     */
    private function withCompanyDrill(array $rows, array $params): array
    {
        $codes = array_values(array_unique(array_filter(array_map(
            static fn (array $row): string => (string) ($row['CompanyCode'] ?? ''),
            $rows
        ))));
        if ($codes === []) {
            return $rows;
        }
        // Bộ lọc của báo cáo chi tiết chọn theo id; thủ tục nhận cả mã nên
        // không tra được id (vd. chạy ngoài ứng dụng) thì truyền mã.
        try {
            $companyIds = DB::table('companies')->whereIn('code', $codes)->pluck('id', 'code')->all();
            $marketIds = DB::table('markets')->pluck('id', 'code')->all();
        } catch (\Throwable) {
            $companyIds = array_combine($codes, $codes);
            $marketIds = [];
        }

        return array_map(static function (array $row) use ($params, $companyIds, $marketIds): array {
            $companyId = $companyIds[(string) ($row['CompanyCode'] ?? '')] ?? null;
            if ($companyId === null || ($row['CompanyCode'] ?? '') === 'WALKIN') {
                $row['CompanyDrill'] = '';

                return $row;
            }

            $drill = [
                'p_from_date' => $params['p_from_date'] ?? '',
                'p_to_date' => $params['p_to_date'] ?? '',
                'p_company' => $companyId,
                'p_area' => $params['p_area'] ?? '',
                'p_segment' => $params['p_segment'] ?? '',
                'p_user_sale' => $params['p_user_sale'] ?? '',
                'p_source_code' => $params['p_source_code'] ?? '',
            ];
            foreach (explode('|', (string) ($row['GroupHeaderId'] ?? '')) as $part) {
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $part)) {
                    $drill['p_from_date'] = $part;
                    $drill['p_to_date'] = $part;
                } elseif (str_starts_with($part, 'M:') && $part !== 'M:UNKNOWN') {
                    $code = substr($part, 2);
                    $drill['p_segment'] = $marketIds[$code] ?? $code;
                } elseif (str_starts_with($part, 'S:') && $part !== 'S:UNKNOWN') {
                    $drill['p_source_code'] = substr($part, 2);
                }
            }

            $row['CompanyDrill'] = htmlspecialchars(
                json_encode(['report' => 'COMPANY_OCCUPANCY_DETAIL', 'parameters' => $drill], JSON_UNESCAPED_UNICODE),
                ENT_QUOTES,
                'UTF-8'
            );

            return $row;
        }, $rows);
    }
}

