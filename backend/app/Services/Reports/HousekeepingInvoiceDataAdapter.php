<?php

namespace App\Services\Reports;

use InvalidArgumentException;

/**
 * Boundary adapter for the LA/BR/MB housekeeping invoice reports.
 *
 * Filtering and money semantics stay in the report procedure. This adapter
 * removes its technical aggregate fields and expands the product payload for
 * the two tables used by the legacy layout.
 */
final class HousekeepingInvoiceDataAdapter
{
    public const OUTLETS = ['LA', 'BR', 'MB'];

    public const ROW_FIELDS = [
        'STT', 'BookingId', 'Room', 'Guest', 'DescriptionServive', 'Product',
        'TotalAmount', 'DiscountAmount', 'NetAmount', 'PaymentID', 'BillNote',
        'Username', 'Ca', 'HTTT', 'DateGroup', 'Status',
        'BillGroupKey', 'OpenTime', 'CorrectReason',
        'DetailSTT', 'ItemName', 'ItemQuantity', 'ItemRate', 'ItemAmount', 'ItemDiscount', 'ItemTotal',
    ];

    public function adapt(string $outlet, array $result): array
    {
        $outlet = strtoupper(trim($outlet));
        if (! in_array($outlet, self::OUTLETS, true)) {
            throw new InvalidArgumentException('Unsupported housekeeping invoice outlet.');
        }

        foreach (['rows', 'product_summary', 'totals'] as $key) {
            if (array_key_exists($key, $result) && ! is_array($result[$key])) {
                throw new InvalidArgumentException("Housekeeping report {$key} must be an array.");
            }
        }

        $parameters = is_array($result['parameters'] ?? null) ? $result['parameters'] : [];
        $viewType = strtolower(trim((string) ($parameters['p_view_type'] ?? '')));
        $isDetailMode = ! empty($parameters['p_show_details'])
            && ! in_array(strtolower(trim((string) $parameters['p_show_details'])), ['0', 'false', 'off', 'no'], true);

        $rows = array_values($result['rows'] ?? []);
        $totals = $result['totals'] ?? [];
        if ($rows !== [] && $totals === []) {
            if ($isDetailMode && ! array_key_exists('ReportTotalAmount', $rows[0])) {
                $totals = [
                    'TotalAmount' => array_sum(array_map(static fn (array $r): float => (float) ($r['ItemAmount'] ?? 0), $rows)),
                    'DiscountAmount' => array_sum(array_map(static fn (array $r): float => (float) ($r['ItemDiscount'] ?? 0), $rows)),
                    'NetAmount' => array_sum(array_map(static fn (array $r): float => (float) ($r['ItemTotal'] ?? 0), $rows)),
                ];
            } else {
                $totals = [
                    'TotalAmount' => $rows[0]['ReportTotalAmount'] ?? 0,
                    'DiscountAmount' => $rows[0]['ReportDiscountAmount'] ?? 0,
                    'NetAmount' => $rows[0]['ReportNetAmount'] ?? 0,
                ];
            }
        }

        $productSummary = array_values($result['product_summary'] ?? []);
        if ($productSummary === []) {
            $productSummary = $this->productSummary($rows, $isDetailMode);
        }

        $technicalFields = ['ProductItems', 'BillMa', 'ReportTotalAmount', 'ReportDiscountAmount', 'ReportNetAmount'];
        $rows = array_map(static function (array $row) use ($technicalFields): array {
            foreach ($technicalFields as $field) {
                unset($row[$field]);
            }
            if (is_string($row['Product'] ?? null) && $row['Product'] !== '') {
                $normalizedProduct = preg_replace('/\s*\*\s*/', "\n", trim($row['Product']));
                $row['Product'] = ltrim((string) $normalizedProduct, "\n");
            }

            return $row;
        }, $rows);

        if ($isDetailMode || array_key_exists('p_show_details', $parameters)) {
            $parameters['p_show_details'] = $isDetailMode ? 1 : 0;
        }
        if ($viewType === 'all' || array_key_exists('p_group_by_status', $parameters)) {
            $parameters['p_group_by_status'] = $viewType === 'all' ? 1 : 0;
        }
        if ($viewType === 'free' || array_key_exists('p_is_free_view', $parameters)) {
            $parameters['p_is_free_view'] = $viewType === 'free' ? 1 : 0;
        }

        $result['outlet'] = $outlet;
        $result['parameters'] = $parameters;
        $result['rows'] = $this->escapeValue($rows);
        $result['product_summary'] = $this->escapeValue($productSummary);
        $result['totals'] = $totals;
        $result['fields'] = array_values(array_filter(
            $result['fields'] ?? [],
            static fn (mixed $field): bool => ! in_array(is_array($field) ? ($field['name'] ?? '') : $field, $technicalFields, true)
        ));
        $result['summary'] = is_array($result['summary'] ?? null) ? $result['summary'] : [];

        return $result;
    }

    public function empty(string $outlet, array $parameters = []): array
    {
        return $this->adapt($outlet, [
            'parameters' => $parameters,
            'rows' => [],
            'product_summary' => [],
            'totals' => [],
        ]);
    }

    private function productSummary(array $rows, bool $isDetailMode): array
    {
        $products = [];
        $seenBills = [];

        foreach ($rows as $row) {
            if ($isDetailMode) {
                $billKey = (string) ($row['BillGroupKey'] ?? $row['BillMa'] ?? '');
                if ($billKey !== '' && isset($row['ProductItems'])) {
                    if (isset($seenBills[$billKey])) {
                        continue;
                    }
                    $seenBills[$billKey] = true;
                } elseif (! isset($row['ProductItems']) && isset($row['ItemName'])) {
                    $name = trim((string) ($row['ItemName'] ?? ''));
                    if ($name !== '') {
                        $products[$name] ??= ['Product' => $name, 'Quantity' => 0.0, 'TotalAmount' => 0.0];
                        $products[$name]['Quantity'] += (float) ($row['ItemQuantity'] ?? 0);
                        $products[$name]['TotalAmount'] += (float) ($row['ItemTotal'] ?? 0);
                    }
                    continue;
                }
            }

            $items = $row['ProductItems'] ?? [];
            if (is_string($items)) {
                $items = json_decode($items, true);
            }
            if (! is_array($items)) {
                continue;
            }

            foreach ($items as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $name = trim((string) ($item['Product'] ?? ''));
                if ($name === '') {
                    continue;
                }
                $products[$name] ??= ['Product' => $name, 'Quantity' => 0.0, 'TotalAmount' => 0.0];
                $products[$name]['Quantity'] += (float) ($item['Quantity'] ?? 0);
                $products[$name]['TotalAmount'] += (float) ($item['TotalAmount'] ?? 0);
            }
        }

        ksort($products, SORT_NATURAL | SORT_FLAG_CASE);

        return array_values($products);
    }

    private function escapeValue(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map(fn (mixed $item): mixed => $this->escapeValue($item), $value);
        }

        if (! is_string($value)) {
            return $value;
        }

        $escaped = htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');

        return strtr($escaped, ['{' => '&#123;', '}' => '&#125;']);
    }
}
