<?php

namespace App\Services\Reports;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

final class SalespersonRevenueDataAdapter
{
    public function adapt(array $result): array
    {
        $rows = $result['rows'] ?? [];
        $usernames = collect($rows)
            ->flatMap(fn (array $row) => [
                trim((string) ($row['SalesPersonCode'] ?? $row['SalesPersonName'] ?? '')),
                trim((string) ($row['UserCreated'] ?? '')),
            ])
            ->filter(fn (string $value) => $value !== '')
            ->unique()
            ->values();

        $names = collect();
        $namesLower = [];
        if ($usernames->isNotEmpty()) {
            $connection = config('database_domains.system_connection', 'mysql_system');
            try {
                if (Schema::connection($connection)->hasTable('users')) {
                    $names = DB::connection($connection)
                        ->table('users')
                        ->whereIn('username', $usernames->all())
                        ->pluck('name', 'username');
                    foreach ($names as $username => $fullName) {
                        $namesLower[strtolower(trim((string) $username))] = (string) $fullName;
                    }
                }
            } catch (Throwable) {
                $names = collect();
                $namesLower = [];
            }
        }

        $resolveUserName = static function (string $username) use ($names, $namesLower): ?string {
            if ($username === '') {
                return null;
            }
            $exact = $names->get($username);
            if ($exact !== null && trim((string) $exact) !== '') {
                return (string) $exact;
            }
            $ci = $namesLower[strtolower($username)] ?? null;

            return ($ci !== null && trim($ci) !== '') ? $ci : null;
        };

        $params = $result['parameters'] ?? [];
        $totalRoomNights = 0.0;
        $totalFoc = 0.0;
        $totalHu = 0.0;
        $totalGuestQty = 0.0;
        $totalAdults = 0.0;
        $totalChildren = 0.0;
        $totalRoomRev = 0.0;
        $totalByDate = 0.0;
        $totalFbRev = 0.0;
        $totalOtherRev = 0.0;
        $totalRevWithoutTax = 0.0;
        $totalRev = 0.0;
        $totalOriginalAmount = 0.0;
        $capacity = 0.0;

        foreach ($rows as &$row) {
            if (! is_array($row)) {
                continue;
            }
            $rawSalesCode = trim((string) ($row['SalesPersonCode'] ?? $row['SalesPersonName'] ?? ''));
            $row['SalesPersonCode'] = $rawSalesCode;
            $row['SalesPersonName'] = $resolveUserName($rawSalesCode)
                ?: ($rawSalesCode !== '' ? $rawSalesCode : 'Chưa phân công');

            if (array_key_exists('UserCreated', $row)) {
                $creator = trim((string) ($row['UserCreated'] ?? ''));
                $row['UserCreatedName'] = $resolveUserName($creator) ?: $creator;
            }

            if (array_key_exists('ActualADR', $row) && ! array_key_exists('Arr', $row)) {
                $row['Arr'] = $row['ActualADR'];
            } elseif (array_key_exists('Arr', $row) && ! array_key_exists('ActualADR', $row)) {
                $row['ActualADR'] = $row['Arr'];
            }
            if (array_key_exists('RackADR', $row) && ! array_key_exists('ArrOriginal', $row)) {
                $row['ArrOriginal'] = $row['RackADR'];
            } elseif (array_key_exists('ArrOriginal', $row) && ! array_key_exists('RackADR', $row)) {
                $row['RackADR'] = $row['ArrOriginal'];
            }

            $drillParams = [
                'p_from_date' => $params['p_from_date'] ?? '',
                'p_to_date' => $params['p_to_date'] ?? '',
                'p_filter_mode' => $params['p_filter_mode'] ?? 1,
                'p_sales_person' => $rawSalesCode,
                'p_market_segment' => $params['p_market_segment'] ?? '',
                'p_company_id' => $params['p_company_id'] ?? '',
            ];
            $row['DrillPayload'] = htmlspecialchars(
                json_encode(['report' => 'SALESPERSON_REVENUE_DETAIL', 'parameters' => $drillParams], JSON_UNESCAPED_UNICODE) ?: '{}',
                ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5,
                'UTF-8'
            );

            $rn = (float) ($row['RoomNights'] ?? 0);
            $foc = (float) ($row['FocRoomNights'] ?? 0);
            $hu = (float) ($row['HuRoomNights'] ?? 0);
            $rowPaidNights = max(0.0, $rn - $foc - $hu);
            $totalRoomNights += $rn;
            $totalFoc += $foc;
            $totalHu += $hu;
            $totalGuestQty += (float) ($row['GuestQty'] ?? 0);
            $totalAdults += (float) ($row['Adults'] ?? 0);
            $totalChildren += (float) ($row['Children'] ?? 0);
            $rowRoomRev = (float) ($row['RoomRevenue'] ?? 0);
            $totalRoomRev += $rowRoomRev;
            $totalByDate += (float) ($row['TotalByDate'] ?? $rowRoomRev);
            $totalFbRev += (float) ($row['FbRevenue'] ?? 0);
            $totalOtherRev += (float) ($row['OtherRevenue'] ?? 0);
            $totalRevWithoutTax += (float) ($row['RevWithoutTax'] ?? ($row['TotalRevenue'] ?? 0));
            $totalRev += (float) ($row['TotalRevenue'] ?? 0);
            if (array_key_exists('OriginalAmount', $row) && is_numeric($row['OriginalAmount'])) {
                $totalOriginalAmount += (float) $row['OriginalAmount'];
            } elseif (array_key_exists('RackADR', $row) && is_numeric($row['RackADR']) && $rowPaidNights > 0) {
                $totalOriginalAmount += (float) $row['RackADR'] * $rowPaidNights;
            } else {
                $totalOriginalAmount += $rowRoomRev;
            }
            if ($capacity <= 0 && isset($row['RoomAvailable']) && is_numeric($row['RoomAvailable'])) {
                $capacity = (float) $row['RoomAvailable'];
            }
        }
        unset($row);

        $paidNights = max(0.0, $totalRoomNights - $totalFoc - $totalHu);
        $result['rows'] = $rows;
        $result['totals'] = [
            'OccupancyRate' => $capacity > 0 ? round(($totalRoomNights * 100.0) / $capacity, 2) : 0.0,
            'RoomNights' => $totalRoomNights,
            'FocRoomNights' => $totalFoc,
            'HuRoomNights' => $totalHu,
            'GuestQty' => $totalGuestQty,
            'Adults' => $totalAdults,
            'Children' => $totalChildren,
            'ActualADR' => $totalRoomNights > 0 ? round($totalByDate / $totalRoomNights, 0) : 0.0,
            'RackADR' => $paidNights > 0 ? round($totalOriginalAmount / $paidNights, 0) : 0.0,
            'RoomRevenue' => round($totalRoomRev, 0),
            'FbRevenue' => round($totalFbRev, 0),
            'OtherRevenue' => round($totalOtherRev, 0),
            'RevWithoutTax' => round($totalRevWithoutTax, 0),
            'TotalRevenue' => round($totalRev, 0),
        ];

        $fieldNames = array_column($result['fields'] ?? [], 'name');
        foreach ([
            ['name' => 'SalesPersonCode', 'type' => 'string', 'nullable' => true],
            ['name' => 'UserCreatedName', 'type' => 'string', 'nullable' => true],
            ['name' => 'DrillPayload', 'type' => 'string', 'nullable' => true],
        ] as $field) {
            if (! in_array($field['name'], $fieldNames, true)) {
                $result['fields'][] = $field;
            }
        }

        return $result;
    }
}
