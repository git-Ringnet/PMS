<?php

namespace App\Services\Reports;

final class NationalityStatisticsDataAdapter
{
    public function adapt(array $data): array
    {
        if (isset($data['nationality_summary'])) {
            return $data;
        }

        $country = [];
        $province = [];
        $guests = [];
        $hasClassifiedRows = false;
        foreach ($data['rows'] ?? [] as $sourceRow) {
            $row = (array) $sourceRow;
            $hasClassifiedRows = $hasClassifiedRows || isset($row['RowKind']);
            $rowKind = $row['RowKind'] ?? 'COUNTRY';
            $details = $row['GuestDetails'] ?? null;
            unset($row['RowKind'], $row['GuestDetails']);

            if ($rowKind === 'GUEST' && is_string($details)) {
                $detail = json_decode($details, true, flags: JSON_INVALID_UTF8_SUBSTITUTE);
                if (is_array($detail)) {
                    $guests[] = $this->escapeStrings($detail) + ['GuestNight' => (int) ($row['GuestNight'] ?? 0)];
                }
            } elseif ($rowKind === 'PROVINCE') {
                $province[] = $this->escapeStrings($row);
            } elseif ($rowKind === 'COUNTRY') {
                $country[] = $this->escapeStrings($row);
            }
        }

        $data['nationality_summary'] = $country;
        $data['vietnam_summary'] = $province;
        $data['guest_details'] = $guests;
        $data['total_night_percent'] = [
            'nationality_summary' => array_sum(array_column($country, 'GuestNight')) > 0 ? 100 : 0,
            'vietnam_summary' => array_sum(array_column($province, 'GuestNight')) > 0 ? 100 : 0,
        ];
        $provinceOnly = filter_var($data['parameters']['p_is_detail_vn'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $data['show_vietnam_summary'] = filter_var($data['parameters']['p_is_detail_vn'] ?? true, FILTER_VALIDATE_BOOLEAN);
        $data['rows'] = $hasClassifiedRows && $provinceOnly ? $province : $country;
        $data['fields'] = array_values(array_filter($data['fields'] ?? [], static fn ($field) =>
            ! in_array($field['name'] ?? null, ['RowKind', 'GuestDetails'], true)
        ));
        $data['summary']['row_count'] = $hasClassifiedRows ? count($guests) : count($data['rows']);

        return $data;
    }

    private function escapeStrings(array $row): array
    {
        return array_map(static function (mixed $value): mixed {
            if (! is_string($value)) {
                return $value;
            }

            return strtr(htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), ['{' => '&#123;', '}' => '&#125;']);
        }, $row);
    }
}
