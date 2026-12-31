<?php

namespace App\Services\Reports;

use App\Models\ReportDefinition;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Optional presentation data derived after a Store returns its rows.
 *
 * ReportDefinitionController stays transport-only. A future report that needs
 * calculated data belongs here (or in a dedicated enricher), not in the API
 * controller shared by every report.
 */
class ReportDatasetEnricher
{
    private readonly PaidCompanyDebtsDataAdapter $paidCompanyDebts;
    private readonly SalesInvoicesDataAdapter $salesInvoices;
    private readonly DepositsSaleDataAdapter $depositsSale;
    private readonly ReceptionCashierShiftDataAdapter $receptionCashierShift;
    private readonly SummaryServiceInvoicesDataAdapter $summaryServiceInvoices;
    private readonly SalespersonRevenueDataAdapter $salespersonRevenue;
    private readonly TotalRevenueDataAdapter $totalRevenue;
    private readonly CompanyOccupancyDataAdapter $companyOccupancy;
    private readonly CompanyOccupancyDetailDataAdapter $companyOccupancyDetail;

    private readonly NationalityStatisticsDataAdapter $nationalityStatistics;
    private readonly ManagementRevenueStatisticsDataAdapter $managementRevenueStatistics;
    private readonly RoomForecastDataAdapter $roomForecast;

    public function __construct(
        private readonly ArrivingRoomsSummaryService $arrivingRoomsSummary,
        private readonly HousekeepingInvoiceDataAdapter $housekeepingInvoices,
        private readonly CompanyDebtDataAdapter $companyDebt,
        ?PaidCompanyDebtsDataAdapter $paidCompanyDebts = null,
        ?SalesInvoicesDataAdapter $salesInvoices = null,
        ?DepositsSaleDataAdapter $depositsSale = null,
        ?ReceptionCashierShiftDataAdapter $receptionCashierShift = null,
        ?SummaryServiceInvoicesDataAdapter $summaryServiceInvoices = null,
        ?SalespersonRevenueDataAdapter $salespersonRevenue = null,
        ?TotalRevenueDataAdapter $totalRevenue = null,
        ?CompanyOccupancyDataAdapter $companyOccupancy = null,
        ?CompanyOccupancyDetailDataAdapter $companyOccupancyDetail = null,
        ?NationalityStatisticsDataAdapter $nationalityStatistics = null,
        ?ManagementRevenueStatisticsDataAdapter $managementRevenueStatistics = null,
        ?RoomForecastDataAdapter $roomForecast = null,
    ) {
        $this->paidCompanyDebts = $paidCompanyDebts ?? new PaidCompanyDebtsDataAdapter();
        $this->salesInvoices = $salesInvoices ?? new SalesInvoicesDataAdapter();
        $this->depositsSale = $depositsSale ?? new DepositsSaleDataAdapter();
        $this->receptionCashierShift = $receptionCashierShift ?? new ReceptionCashierShiftDataAdapter();
        $this->summaryServiceInvoices = $summaryServiceInvoices ?? new SummaryServiceInvoicesDataAdapter();
        $this->salespersonRevenue = $salespersonRevenue ?? new SalespersonRevenueDataAdapter();
        $this->totalRevenue = $totalRevenue ?? new TotalRevenueDataAdapter();
        $this->companyOccupancy = $companyOccupancy ?? new CompanyOccupancyDataAdapter();
        $this->companyOccupancyDetail = $companyOccupancyDetail ?? new CompanyOccupancyDetailDataAdapter();
        $this->nationalityStatistics = $nationalityStatistics ?? new NationalityStatisticsDataAdapter();
        $this->managementRevenueStatistics = $managementRevenueStatistics ?? new ManagementRevenueStatisticsDataAdapter();
        $this->roomForecast = $roomForecast ?? new RoomForecastDataAdapter();
    }

    public function enrich(ReportDefinition $reportDefinition, array $data): array
    {
        $code = $this->reportCode($reportDefinition);
        $outlet = match ($code) {
            'LAUNDRY_INVOICES' => 'LA',
            'LAUNDRY_FREE_INVOICES' => 'LA',
            'BREAKAGE_FREE_INVOICES' => 'BR',
            'BREAKAGE_INVOICES' => 'BR',
            'MINIBAR_INVOICES' => 'MB',
            'MINIBAR_FREE_INVOICES' => 'MB',
            default => null,
        };
        if ($outlet !== null) {
            return $this->housekeepingInvoices->adapt($outlet, $data);
        }
        if ($code === 'COMPANY_DEBT') {
            return $this->companyDebt->adapt($this->resolveSystemUserNames($data));
        }
        if ($code === 'PAID_COMPANY_DEBTS') {
            return $this->paidCompanyDebts->adapt($this->resolvePaidDebtUserNames($data));
        }
        if (in_array($code, ['SALES_INVOICES', 'RPT_SALES_INVOICES'], true)) {
            return $this->salesInvoices->adapt($this->resolveSystemUserNames($data));
        }
        if ($code === 'DEPOSITS_SALE') {
            return $this->depositsSale->adapt($data);
        }
        if (in_array($code, ['RPT_RECEPTION_CASHIER_SHIFT', 'RECEPTION_CASHIER_SHIFT'], true)) {
            return $this->receptionCashierShift->adapt($data);
        }
        if (in_array($code, ['RPT_RECEPTION_REVENUE_ARMY', 'RECEPTION_REVENUE_ARMY'], true)) {
            return $this->enrichReceptionRevenueArmySummary($data);
        }
        if (in_array($code, ['SUMMARY_SERVICE_INVOICES', 'RPT_SUMMARY_SERVICE_INVOICES'], true)) {
            return $this->summaryServiceInvoices->adapt($data);
        }
        if ($code === 'DAILY_SUMMARY' || $code === 'RPT_DAILY_SUMMARY') {
            return $this->enrichDailySummaryLabels($data);
        }
        if (in_array($code, ['SALESPERSON_REVENUE_SUMMARY', 'SALESPERSON_REVENUE_DETAIL', 'RPT_SALESPERSON_REVENUE_SUMMARY', 'RPT_SALESPERSON_REVENUE_DETAIL'], true)) {
            return $this->salespersonRevenue->adapt($data);
        }
        if (in_array($code, ['TOTAL_REVENUE', 'RPT_TOTAL_REVENUE'], true)) {
            return $this->totalRevenue->adapt($data);
        }
        if (in_array($code, ['SERVICE_REVENUE_DETAIL', 'RPT_SERVICE_REVENUE_DETAIL'], true)) {
            return $this->totalRevenue->adaptDetail($data);
        }
        if (in_array($code, ['COMPANY_OCCUPANCY', 'RPT_COMPANY_OCCUPANCY'], true)) {
            return $this->companyOccupancy->adapt($data);
        }
        if (in_array($code, ['COMPANY_OCCUPANCY_DETAIL', 'RPT_COMPANY_OCCUPANCY_DETAIL'], true)) {
            return $this->companyOccupancyDetail->adapt($data);
        }
        if ($code === 'NATIONALITY_STATISTICS') {
            return $this->nationalityStatistics->adapt($data);
        }
        if (in_array($code, ['MANAGEMENT_REVENUE_STATISTICS', 'RPT_MANAGEMENT_REVENUE_STATISTICS'], true)) {
            return $this->managementRevenueStatistics->adapt($data);
        }
        if (in_array($code, ['EXPECTED_BREAKFAST', 'EXPECTED_BREAKFAST_1', 'EXPECTED_BREAKFAST_2'], true)) {
            return $this->enrichExpectedBreakfast($data);
        }
        if (in_array($code, ['STARLET_ROOM_FORECAST', 'RPT_STARLET_ROOM_FORECAST'], true)) {
            return $this->enrichStarletTotals($data);
        }
        if (in_array($code, ['ROOM_FORECAST', 'RPT_ROOM_FORECAST'], true)) {
            return $this->roomForecast->adapt($data);
        }
        if (in_array($code, ['ROOM_USAGE_SITUATION', 'RPT_ROOM_USAGE_SITUATION'], true)) {
            return $this->enrichRoomUsageTotals($data);
        }

        if (isset($data['room_type_summary'])) {
            return $data;
        }

        $summary = match ($code) {
            'ARRIVING_ROOMS' => $this->arrivingRoomsSummary->summarize($data['rows'] ?? []),
            default => null,
        };

        if ($summary === null) {
            return $data;
        }

        $data['room_type_summary'] = $summary['rows'];
        $data['room_type_summary_total'] = $summary['total'];

        return $data;
    }

    private function reportCode(ReportDefinition $reportDefinition): string
    {
        return strtoupper((string) ($reportDefinition->reportDataSource?->code ?: $reportDefinition->code));
    }

    private function resolveSystemUserNames(array $data): array
    {
        $usernames = collect($data['rows'] ?? [])->pluck('Username')->filter()->unique()->values();
        if ($usernames->isEmpty()) {
            return $data;
        }

        $connection = config('database_domains.system_connection', 'mysql_system');
        try {
            if (! Schema::connection($connection)->hasTable('users')) {
                return $data;
            }
            $names = DB::connection($connection)->table('users')
                ->whereIn('username', $usernames)
                ->pluck('name', 'username');
        } catch (Throwable) {
            return $data;
        }

        foreach ($data['rows'] as &$row) {
            $username = (string) ($row['Username'] ?? '');
            $row['Username'] = $names[$username] ?? $username;
        }
        unset($row);

        return $data;
    }

    private function resolvePaidDebtUserNames(array $data): array
    {
        $rows = $data['rows'] ?? [];
        if (empty($rows)) {
            return $data;
        }

        $usernames = collect($rows)
            ->flatMap(fn (array $r) => [$r['UserCN'] ?? '', $r['UserTT'] ?? '', $r['Username'] ?? ''])
            ->filter()
            ->unique()
            ->values();

        if ($usernames->isEmpty()) {
            return $data;
        }

        $connection = config('database_domains.system_connection', 'mysql_system');
        try {
            if (! Schema::connection($connection)->hasTable('users')) {
                return $data;
            }
            $names = DB::connection($connection)->table('users')
                ->whereIn('username', $usernames)
                ->pluck('name', 'username');
        } catch (Throwable) {
            return $data;
        }

        foreach ($data['rows'] as &$row) {
            if (! empty($row['UserCN']) && isset($names[$row['UserCN']])) {
                $row['UserCN'] = $names[$row['UserCN']];
            }
            if (! empty($row['UserTT']) && isset($names[$row['UserTT']])) {
                $row['UserTT'] = $names[$row['UserTT']];
            }
            if (! empty($row['Username']) && isset($names[$row['Username']])) {
                $row['Username'] = $names[$row['Username']];
            }
        }
        unset($row);

        return $data;
    }

    private function enrichExpectedBreakfast(array $data): array
    {
        if (isset($data['country_summary'])) {
            return $data;
        }

        $rows = $data['rows'] ?? [];
        $countries = [];
        $totalPax = 0;

        foreach ($rows as $row) {
            $nationality = trim((string) ($row['Nationality'] ?? '')) ?: 'Không xác định';
            $isDetailRow = ! empty($row['IsDetailRow'])
                || (array_key_exists('DetailRoom', $row) && ! array_key_exists('IsBreakfast', $row) && ! array_key_exists('BookingCode', $row));
            if ($isDetailRow) {
                $pax = 1;
            } else {
                $pax = (int) ($row['TotalPax'] ?? 0);
                if ($pax <= 0) {
                    $pax = (int) ($row['Adults'] ?? 0) + (int) ($row['Children'] ?? 0) + (int) ($row['ChildrenNK'] ?? 0);
                    if ($pax <= 0) {
                        $pax = 1;
                    }
                }
            }
            if (!isset($countries[$nationality])) {
                $countries[$nationality] = 0;
            }
            $countries[$nationality] += $pax;
            $totalPax += $pax;
        }

        $summary = [];
        foreach ($countries as $nationality => $qty) {
            $percentage = $totalPax > 0 ? round(($qty / $totalPax) * 100, 2) : 0.00;
            $summary[] = [
                'Nationality' => $nationality,
                'Quantity' => $qty,
                'Percentage' => number_format($percentage, 2) . '%',
            ];
        }

        usort($summary, fn ($a, $b) => $b['Quantity'] <=> $a['Quantity']);

        $data['country_summary'] = $summary;
        $data['totals'] = array_merge($data['totals'] ?? [], [
            'CountryTotalPax' => $totalPax,
        ]);

        return $data;
    }

    private function enrichReceptionRevenueArmySummary(array $data): array
    {
        if (isset($data['revenue_summary'])) {
            return $data;
        }

        $preferredOrder = [
            'Doanh Thu Phòng',
            'Doanh Thu Giặt Ủi',
            'Doanh Thu Dịch Vụ',
        ];
        $groupTotals = [];

        foreach ($data['rows'] ?? [] as $row) {
            $amount = $row['Amount'] ?? null;
            if (! is_numeric($amount)) {
                continue;
            }

            $label = trim((string) ($row['NameVI'] ?? ''));
            if ($label === '') {
                $displayName = strtoupper(trim((string) ($row['DisplayName'] ?? '')));
                $label = match ($displayName) {
                    'ROOMREVENUE' => 'Doanh Thu Phòng',
                    'LAUNDRYREVENUE' => 'Doanh Thu Giặt Ủi',
                    default => 'Doanh Thu Dịch Vụ',
                };
            }

            $groupTotals[$label] = ($groupTotals[$label] ?? 0.0) + (float) $amount;
        }

        $summary = [];
        foreach ($preferredOrder as $label) {
            if (array_key_exists($label, $groupTotals)) {
                $summary[] = ['GroupName' => $label, 'TotalAmount' => round($groupTotals[$label], 2)];
                unset($groupTotals[$label]);
            }
        }
        foreach ($groupTotals as $label => $total) {
            $summary[] = ['GroupName' => $label, 'TotalAmount' => round($total, 2)];
        }

        if ($summary === []) {
            $summary = [
                ['GroupName' => 'Doanh Thu Phòng', 'TotalAmount' => 0.0],
                ['GroupName' => 'Doanh Thu Dịch Vụ', 'TotalAmount' => 0.0],
            ];
        }

        $data['revenue_summary'] = $summary;

        return $data;
    }

    private function enrichDailySummaryLabels(array $data): array
    {
        $date = $data['parameters']['p_date'] ?? null;
        $parsedDate = null;
        if (is_string($date)) {
            $trimmedDate = trim($date);
            if ($trimmedDate !== '') {
                try {
                    if (preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $trimmedDate)) {
                        $candidate = \Carbon\Carbon::createFromFormat('!d/m/Y', $trimmedDate);
                        if ($candidate instanceof \Carbon\Carbon && $candidate->format('d/m/Y') === $trimmedDate) {
                            $parsedDate = $candidate;
                        }
                    } elseif (preg_match('/^\d{4}-\d{2}-\d{2}(?:[T ]\d{2}:\d{2}(?::\d{2}(?:\.\d+)?)?(?:Z|[+-]\d{2}:?\d{2})?)?$/', $trimmedDate)) {
                        $parsedDate = \Carbon\Carbon::parse($trimmedDate);
                    }
                } catch (Throwable) {
                    $parsedDate = null;
                }
            }
        }
        $data['parameters']['p_month_label'] = $parsedDate ? $parsedDate->format('m/Y') : '';
        $data['parameters']['p_date_display'] = $parsedDate ? $parsedDate->format('d/m/Y') : '';

        foreach ($data['rows'] as &$row) {
            if (! is_array($row)) {
                continue;
            }
            $sortOrder = trim((string) ($row['SortOrder'] ?? ''));
            if (! array_key_exists('GroupIndex', $row) && $sortOrder !== '' && preg_match('/^(\d+)/', $sortOrder, $groupMatch)) {
                $row['GroupIndex'] = (int) $groupMatch[1];
            }
            $isSectionHeader = $sortOrder !== '' && ! str_contains($sortOrder, '-');
            $row['IsSectionHeader'] = $isSectionHeader ? 1 : 0;

            if ($sortOrder === '3-1') {
                $row['DateAmountDisplay'] = is_numeric($row['DateAmount'] ?? null)
                    ? number_format((float) $row['DateAmount'], 2, '.', ',') . '%'
                    : '0.00%';
                $row['MonthAmountDisplay'] = is_numeric($row['MonthAmount'] ?? null)
                    ? number_format((float) $row['MonthAmount'], 2, '.', ',') . '%'
                    : '0.00%';
                $row['PlanAmountDisplay'] = is_numeric($row['PlanAmount'] ?? null) && (float) $row['PlanAmount'] !== 0.0
                    ? number_format((float) $row['PlanAmount'], 2, '.', ',') . '%'
                    : '';
            } elseif ($sortOrder === '6-2') {
                $row['DateAmountDisplay'] = 'Đã hoàn tất';
                $row['MonthAmountDisplay'] = '';
                $row['PlanAmountDisplay'] = '';
            } elseif ($isSectionHeader && ($row['DateAmount'] === null || (float) $row['DateAmount'] === 0.0) && ($row['MonthAmount'] === null || (float) $row['MonthAmount'] === 0.0) && ! in_array($sortOrder, ['1', '2'], true)) {
                $row['DateAmountDisplay'] = '';
                $row['MonthAmountDisplay'] = '';
                $row['PlanAmountDisplay'] = '';
            } else {
                $row['DateAmountDisplay'] = is_numeric($row['DateAmount'] ?? null)
                    ? number_format((float) $row['DateAmount'], 0, '.', ',')
                    : '';
                $row['MonthAmountDisplay'] = is_numeric($row['MonthAmount'] ?? null)
                    ? number_format((float) $row['MonthAmount'], 0, '.', ',')
                    : '';
                $row['PlanAmountDisplay'] = is_numeric($row['PlanAmount'] ?? null) && (float) $row['PlanAmount'] !== 0.0
                    ? number_format((float) $row['PlanAmount'], 0, '.', ',')
                    : '';
            }
        }
        unset($row);

        return $data;
    }

    private function enrichStarletTotals(array $data): array
    {
        $avail = 0.0;
        $occ = 0.0;
        $hu = 0.0;
        $paid = 0.0;
        $pax = 0.0;
        $rmRev = 0.0;
        $roomRev = 0.0;

        foreach ($data['rows'] ?? [] as $row) {
            $avail += (float) ($row['InventoryAvailable'] ?? 0);
            $occ += (float) ($row['OccRooms'] ?? 0);
            $hu += (float) ($row['HouseUse'] ?? 0);
            $paid += (float) ($row['PaidOcc'] ?? 0);
            $pax += (float) ($row['TotalPax'] ?? 0);
            $rowRmRev = (float) ($row['RMRev'] ?? 0);
            $rmRev += $rowRmRev;
            $roomRev += (float) ($row['RoomRev'] ?? $rowRmRev);
        }

        $arrIncludesOther = false;
        try {
            if (Schema::hasTable('hotel_configs')) {
                $val = DB::table('hotel_configs')
                    ->whereRaw('LOWER(name) = ?', ['averageroomrateincludedothersroomrevenue'])
                    ->value('value');
                $arrIncludesOther = in_array(strtolower(trim((string) $val)), ['1', 'true', 'yes'], true);
            }
        } catch (Throwable) {
            $arrIncludesOther = false;
        }

        $paidOccBase = $occ - $hu;
        $avgRev = $arrIncludesOther ? $roomRev : $rmRev;
        $data['starlet_totals'] = [
            'PercentOcc' => $avail > 0 ? round(($occ * 100.0) / $avail, 2) : 0.0,
            'PercentOccPaid' => $avail > 0 ? round(($paid * 100.0) / $avail, 2) : 0.0,
            'AvgRate' => $paidOccBase > 0 ? round($avgRev / $paidOccBase, 0) : 0.0,
            'RevPAR' => $avail > 0 ? round($roomRev / $avail, 0) : 0.0,
            'ALOS' => $pax > 0 ? round($occ / $pax, 2) : 0.0,
        ];

        return $data;
    }

    private function enrichRoomUsageTotals(array $data): array
    {
        $avail = 0.0;
        $occ = 0.0;

        foreach ($data['rows'] ?? [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $avail += (float) ($row['AvailableRooms'] ?? 0);
            $occ += (float) ($row['OccRooms'] ?? 0);
        }

        $data['room_usage_totals'] = [
            'OccupancyRate' => $avail > 0 ? round(($occ * 100.0) / $avail, 2) : 0.0,
        ];

        return $data;
    }
}
