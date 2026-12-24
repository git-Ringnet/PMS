<?php

namespace App\Services\Reports;

use DateInterval;
use DatePeriod;
use DateTimeImmutable;
use Throwable;

class ManagementRevenueStatisticsDataAdapter
{
    public function adapt(array $data): array
    {
        $rows = array_values(array_map(
            static fn ($row): array => (array) $row,
            is_array($data['rows'] ?? null) ? $data['rows'] : []
        ));

        $dailyByCode = [];
        $discoveredDates = [];
        $cleanedRows = [];

        foreach ($rows as $row) {
            $itemCode = (string) ($row['ItemCode'] ?? '');
            $rawJson = $row['DailyValuesJson'] ?? null;
            $decoded = [];
            if (is_string($rawJson) && trim($rawJson) !== '') {
                try {
                    $parsed = json_decode($rawJson, true, 512, JSON_THROW_ON_ERROR);
                    if (is_array($parsed)) {
                        foreach ($parsed as $dateKey => $val) {
                            $dateStr = $this->normalizeIsoDate((string) $dateKey);
                            if ($dateStr !== null && is_numeric($val)) {
                                $decoded[$dateStr] = (float) $val;
                                $discoveredDates[$dateStr] = true;
                            }
                        }
                    }
                } catch (Throwable) {
                    $decoded = [];
                }
            } elseif (is_array($rawJson)) {
                foreach ($rawJson as $dateKey => $val) {
                    $dateStr = $this->normalizeIsoDate((string) $dateKey);
                    if ($dateStr !== null && is_numeric($val)) {
                        $decoded[$dateStr] = (float) $val;
                        $discoveredDates[$dateStr] = true;
                    }
                }
            }

            if ($itemCode !== '') {
                $dailyByCode[$itemCode] = $decoded;
            }

            unset($row['DailyValuesJson']);
            $cleanedRows[] = $row;
        }

        $dateColumns = $this->buildDateColumns(
            $data['parameters']['p_from_date'] ?? null,
            $data['parameters']['p_to_date'] ?? null,
            array_keys($discoveredDates)
        );

        $data['rows'] = $cleanedRows;

        if (is_array($data['fields'] ?? null)) {
            $data['fields'] = array_values(array_filter(
                $data['fields'],
                static fn ($field): bool => $field !== 'DailyValuesJson'
            ));
        }

        $summary = is_array($data['summary'] ?? null) ? $data['summary'] : [];
        $summary['row_count'] = count($cleanedRows);
        $data['summary'] = $summary;
        $isNotTax = filter_var($data['parameters']['p_is_not_tax'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $data['tax_mode_label'] = $isNotTax ? 'Chưa gồm thuế & phí' : 'Đã gồm thuế & phí';
        $data['horizontal_table_html'] = $this->buildHorizontalTableHtml($cleanedRows, $dailyByCode, $dateColumns);

        return $data;
    }

    /**
     * @param array<int, string> $discoveredDates
     * @return array<string, string> Map of 'Y-m-d' => 'd/m/Y'
     */
    private function buildDateColumns(mixed $rawFrom, mixed $rawTo, array $discoveredDates): array
    {
        $from = $this->parseDate($rawFrom);
        $to = $this->parseDate($rawTo);

        if ($from !== null && $to !== null) {
            if ($from > $to) {
                $to = $from;
            }
            $days = (int) $from->diff($to)->format('%a') + 1;
            if ($days > 0 && $days <= 366) {
                $result = [];
                $period = new DatePeriod($from, new DateInterval('P1D'), $to->modify('+1 day'));
                foreach ($period as $dt) {
                    $result[$dt->format('Y-m-d')] = $dt->format('d/m/Y');
                }
                return $result;
            }
        }

        sort($discoveredDates);
        $result = [];
        foreach ($discoveredDates as $iso) {
            $dt = DateTimeImmutable::createFromFormat('Y-m-d', $iso);
            $result[$iso] = $dt ? $dt->format('d/m/Y') : $iso;
        }

        return $result;
    }

    private function parseDate(mixed $value): ?DateTimeImmutable
    {
        $str = trim((string) ($value ?? ''));
        if ($str === '') {
            return null;
        }

        $str = substr($str, 0, 10);
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y'] as $format) {
            $dt = DateTimeImmutable::createFromFormat('!' . $format, $str);
            if ($dt instanceof DateTimeImmutable && $dt->format($format) === $str) {
                return $dt;
            }
        }

        return null;
    }

    private function normalizeIsoDate(string $value): ?string
    {
        $dt = $this->parseDate($value);
        return $dt ? $dt->format('Y-m-d') : null;
    }

    private const MAX_NUMERIC_COLUMNS_PER_CHUNK = 8;

    /**
     * @param array<int, array<string, mixed>> $rows
     * @param array<string, array<string, float>> $dailyByCode
     * @param array<string, string> $dateColumns
     */
    private function buildHorizontalTableHtml(array $rows, array $dailyByCode, array $dateColumns): string
    {
        $chunks = $this->buildColumnChunks($dateColumns);
        $chunkCount = count($chunks);
        $parts = [];

        foreach ($chunks as $chunkIndex => $chunk) {
            if ($chunkCount > 1) {
                $title = $this->formatChunkHeading($chunk, $chunkIndex + 1, $chunkCount);
                $parts[] = '<div class="mgmt-chunk-title" style="font-weight: 600; font-size: 12px; color: #000000D9; margin: 8px 0 4px; page-break-after: avoid; break-after: avoid;">'
                    . $this->escape($title)
                    . '</div>';
            }

            $parts[] = $this->renderChunkTable($rows, $dailyByCode, $chunk['columns'], $chunk['single_day_mode']);
        }

        return '<div class="report-detail-band">' . implode('', $parts) . '</div>';
    }

    /**
     * Partition date + summary columns into horizontal chunks of at most 8 numeric columns
     * (9 total columns including label) while always keeping Trong Kỳ / MTD / YTD together
     * in the final chunk.
     *
     * @param array<string, string> $dateColumns
     * @return array<int, array{columns: array<int, array{kind: string, label: string, iso: ?string}>, single_day_mode: bool, first_date: ?string, last_date: ?string, has_summary: bool}>
     */
    private function buildColumnChunks(array $dateColumns): array
    {
        $dateCount = count($dateColumns);
        $summaryCols = [
            ['kind' => 'selected', 'label' => 'Trong Kỳ', 'iso' => null],
            ['kind' => 'mtd', 'label' => 'Lũy Kế Tháng (MTD)', 'iso' => null],
            ['kind' => 'ytd', 'label' => 'Lũy Kế Năm (YTD)', 'iso' => null],
        ];

        if ($dateCount === 0) {
            return [[
                'columns' => $summaryCols,
                'single_day_mode' => false,
                'first_date' => null,
                'last_date' => null,
                'has_summary' => true,
            ]];
        }

        if ($dateCount === 1) {
            $iso = (string) array_key_first($dateColumns);
            $label = (string) reset($dateColumns);

            return [[
                'columns' => [
                    ['kind' => 'day', 'label' => $label, 'iso' => $iso],
                    ['kind' => 'mtd', 'label' => 'Lũy Kế Tháng (MTD)', 'iso' => null],
                    ['kind' => 'ytd', 'label' => 'Lũy Kế Năm (YTD)', 'iso' => null],
                ],
                'single_day_mode' => true,
                'first_date' => $label,
                'last_date' => $label,
                'has_summary' => true,
            ]];
        }

        $dayCols = [];
        foreach ($dateColumns as $iso => $label) {
            $dayCols[] = ['kind' => 'day', 'label' => $label, 'iso' => $iso];
        }

        if ($dateCount + count($summaryCols) <= self::MAX_NUMERIC_COLUMNS_PER_CHUNK) {
            return [[
                'columns' => array_merge($dayCols, $summaryCols),
                'single_day_mode' => false,
                'first_date' => $dayCols[0]['label'],
                'last_date' => $dayCols[$dateCount - 1]['label'],
                'has_summary' => true,
            ]];
        }

        $daySlices = array_chunk($dayCols, self::MAX_NUMERIC_COLUMNS_PER_CHUNK);
        $chunks = [];
        $lastSliceIdx = count($daySlices) - 1;
        $summaryMerged = false;

        foreach ($daySlices as $sliceIdx => $slice) {
            $cols = $slice;
            $hasSummary = false;
            if ($sliceIdx === $lastSliceIdx && count($slice) + count($summaryCols) <= self::MAX_NUMERIC_COLUMNS_PER_CHUNK) {
                $cols = array_merge($cols, $summaryCols);
                $hasSummary = true;
                $summaryMerged = true;
            }
            $chunks[] = [
                'columns' => $cols,
                'single_day_mode' => false,
                'first_date' => $slice[0]['label'],
                'last_date' => $slice[count($slice) - 1]['label'],
                'has_summary' => $hasSummary,
            ];
        }

        if (! $summaryMerged) {
            $chunks[] = [
                'columns' => $summaryCols,
                'single_day_mode' => false,
                'first_date' => null,
                'last_date' => null,
                'has_summary' => true,
            ];
        }

        return $chunks;
    }

    /**
     * @param array{columns: array<int, array{kind: string, label: string, iso: ?string}>, single_day_mode: bool, first_date: ?string, last_date: ?string, has_summary: bool} $chunk
     */
    private function formatChunkHeading(array $chunk, int $part, int $totalParts): string
    {
        $prefix = "Phần {$part}/{$totalParts}: ";
        if ($chunk['first_date'] === null) {
            return $prefix . 'Tổng hợp Trong Kỳ / MTD / YTD';
        }

        $range = $chunk['first_date'] === $chunk['last_date']
            ? $chunk['first_date']
            : ($chunk['first_date'] . ' - ' . $chunk['last_date']);

        return $chunk['has_summary']
            ? ($prefix . 'Ngày ' . $range . ' & Tổng hợp')
            : ($prefix . 'Ngày ' . $range);
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @param array<string, array<string, float>> $dailyByCode
     * @param array<int, array{kind: string, label: string, iso: ?string}> $numericColumns
     */
    private function renderChunkTable(array $rows, array $dailyByCode, array $numericColumns, bool $singleDayMode): string
    {
        $numericColCount = count($numericColumns);
        $totalColCount = 1 + $numericColCount;

        $itemWidth = $numericColCount <= 3
            ? 46.0
            : ($numericColCount <= 6 ? 32.0 : 24.0);
        $remaining = 100.0 - $itemWidth;
        $singleNumWidth = round($remaining / max(1, $numericColCount), 2);
        $lastNumWidth = round($remaining - ($singleNumWidth * ($numericColCount - 1)), 2);

        $thStyle = 'border: 1px solid #cbd5e1; background: #e2e8f0; color: #000000D9; font-weight: 600; font-size: 12px; text-align: center; vertical-align: middle; padding: 6px 5px;';

        $colgroup = '<colgroup><col style="width:' . $itemWidth . '%">';
        for ($i = 0; $i < $numericColCount; $i++) {
            $w = ($i === $numericColCount - 1) ? $lastNumWidth : $singleNumWidth;
            $colgroup .= '<col style="width:' . $w . '%">';
        }
        $colgroup .= '</colgroup>';

        $thead = '<thead><tr>';
        $thead .= '<th style="' . $thStyle . ' text-align: center;">Khoản Mục / Chỉ Tiêu</th>';
        foreach ($numericColumns as $col) {
            $thead .= '<th style="' . $thStyle . '">' . $this->escape($col['label']) . '</th>';
        }
        $thead .= '</tr></thead>';

        $tbody = '<tbody>';
        if ($rows === []) {
            $tbody .= '<tr class="report-empty-row"><td colspan="' . $totalColCount . '" style="border: 1px solid #cbd5e1; text-align: center; padding: 10px; font-size: 12px; color: #000000D9;">Không có dữ liệu trong kỳ đã chọn.</td></tr>';
        } else {
            $currentSection = null;
            foreach ($rows as $row) {
                $section = trim((string) ($row['SectionGroup'] ?? ''));
                if ($section !== '' && $section !== $currentSection) {
                    $currentSection = $section;
                    $tbody .= '<tr class="pms-group-header" data-pms-row-role="group-header">'
                        . '<td colspan="' . $totalColCount . '" style="border: 1px solid #cbd5e1; background: #eef2f7; font-weight: 600; font-size: 12px; color: #000000D9; text-align: left; padding: 5px 6px;">'
                        . $this->escape($section)
                        . '</td></tr>';
                }

                $itemCode = (string) ($row['ItemCode'] ?? '');
                $itemName = (string) ($row['ItemName'] ?? '');
                $isTotal = str_ends_with($itemCode, '-SUM') || $itemCode === 'TOT-01';

                $rowClass = $isTotal ? ' class="report-total-row"' : '';
                $rowBg = $isTotal ? 'background: #f8fafc; font-weight: 600;' : 'font-weight: 400;';
                $tdBase = 'border: 1px solid #cbd5e1; font-size: 12px; color: #000000D9; vertical-align: middle; padding: 4px 5px; ' . $rowBg;

                $tbody .= '<tr' . $rowClass . '>';
                $tbody .= '<td class="left" style="' . $tdBase . ' text-align: left;">' . $this->escape($itemName) . '</td>';

                foreach ($numericColumns as $col) {
                    $val = match ($col['kind']) {
                        'day' => $singleDayMode
                            ? ($dailyByCode[$itemCode][$col['iso']] ?? ($row['SelectedAmount'] ?? 0))
                            : ($dailyByCode[$itemCode][$col['iso']] ?? 0),
                        'selected' => $row['SelectedAmount'] ?? 0,
                        'mtd' => $row['MtdAmount'] ?? 0,
                        'ytd' => $row['YtdAmount'] ?? 0,
                        default => 0,
                    };

                    $tbody .= '<td class="num" data-pms-value-type="number" style="' . $tdBase . ' text-align: right; white-space: nowrap;">'
                        . $this->formatNumeric($val, $itemCode)
                        . '</td>';
                }

                $tbody .= '</tr>';
            }
        }
        $tbody .= '</tbody>';

        return '<table class="mgmt-table" style="width: 100%; border-collapse: collapse; table-layout: fixed; font-family: Roboto, &quot;DejaVu Sans&quot;, sans-serif; font-size: 12px;">'
            . $colgroup
            . $thead
            . $tbody
            . '</table>';
    }

    private function formatNumeric(mixed $value, string $itemCode): string
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return '0';
        }

        $num = (float) $value;
        if ($itemCode === 'KPI-08') {
            return number_format($num, 2, '.', ',');
        }

        if (abs($num - round($num)) < 0.005) {
            return number_format(round($num), 0, '.', ',');
        }

        return rtrim(rtrim(number_format($num, 2, '.', ','), '0'), '.');
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
