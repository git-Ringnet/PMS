<?php

namespace App\Services\Reports;

/**
 * Builds the DEPOSITS_SALE currency allocation by payment method.
 */
final class DepositsSaleDataAdapter
{
    private const AMOUNT_FIELDS = [
        'CashAmount',
        'DepositAmount',
        'PositiveAmount',
        'RefundAmount',
        'Amount',
    ];

    public function adapt(array $data): array
    {
        $groups = [];
        $showCompany = filter_var(
            $data['parameters']['p_show_company'] ?? false,
            FILTER_VALIDATE_BOOLEAN
        );

        $rows = [];
        foreach ($data['rows'] ?? [] as $sourceRow) {
            $row = (array) $sourceRow;
            $bookingCode = trim((string) ($row['BookingCode'] ?? ''));
            $guest = trim((string) ($row['GuestInfo'] ?? ''));
            if ($bookingCode !== '' && preg_match('/\p{L}/u', $bookingCode) && isset($row['GuestInfo'])) {
                $withoutCode = preg_replace('/^'.preg_quote($bookingCode, '/').'(?:\s|[-–—:;,.\/])+\s*/iu', '', $guest, 1);
                if ($withoutCode !== null && $withoutCode !== '') {
                    $row['GuestInfo'] = $withoutCode;
                }
            }
            if ($showCompany) {
                $company = trim((string) ($row['CompanyName'] ?? ''));
                $currentGuest = trim((string) ($row['GuestInfo'] ?? ''));
                if ($company !== '') {
                    $row['GuestInfo'] = $currentGuest !== ''
                        ? $currentGuest . ' — ' . $company
                        : $company;
                }
            }
            $rows[] = $row;
            $methodCode = strtoupper(trim((string) ($row['PaymentMethod'] ?? '')));
            $key = $methodCode;

            if (! isset($groups[$key])) {
                $methodName = trim((string) ($row['PaymentMethodName'] ?? ''));
                $groups[$key] = [
                    'PaymentMethod' => $methodCode,
                    'PaymentMethodName' => $methodName !== '' ? $methodName : ($methodCode !== '' ? $methodCode : 'Không xác định'),
                    ...array_fill_keys(self::AMOUNT_FIELDS, 0.0),
                ];
            }

            foreach (self::AMOUNT_FIELDS as $field) {
                $groups[$key][$field] += (float) ($row[$field] ?? 0);
            }
        }

        $allocations = array_values($groups);
        usort($allocations, static fn (array $left, array $right): int =>
            $left['PaymentMethod'] <=> $right['PaymentMethod']
        );

        $data['rows'] = $rows;
        $data['currency_allocations'] = $this->escapeValue($allocations);

        return $data;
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
