<?php

namespace App\Services;

use App\Models\HotelSetting;

class TemplateRendererService
{
    private bool $enUsDecimalNumbers = false;

    private bool $legacyCommaIntegerNumbers = false;

    /** @var array<int, string> Chữ gốc của các nhãn đã đánh dấu trong lần render hiện tại (chỉ báo cáo) */
    private array $labelSources = [];

    /**
     * Render the template by replacing placeholders in HTML and injecting CSS.
     */
    public function render(string $html, ?string $css, array $data, array $options = []): string
    {
        $this->enUsDecimalNumbers = str_contains($css ?? '', 'pms-number-format:en-us-decimal');
        $this->legacyCommaIntegerNumbers = ! $this->enUsDecimalNumbers
            && str_contains($css ?? '', 'pms-number-format:legacy-comma');
        // 0. Dịch nhãn cố định của mẫu theo ngôn ngữ in (trước khi đổ dữ liệu nên dữ liệu thật không bị dịch)
        $html = $this->translateStaticLabels($html, $options);

        $data['aggregate'] = array_replace_recursive(
            is_array($data['aggregate'] ?? null) ? $data['aggregate'] : [],
            $this->buildListAggregates($data)
        );

        // 1. Flatten the structured data array to key-value pairs (e.g., customer.name => 'John')
        $flatData = $this->flattenData($data);

        // 2. Handle conditional blocks/rows, grouped report bodies, then ordinary detail rows.
        $html = $this->renderConditionalBlocks($html, $data);
        $html = $this->renderConditionalCustomRows($html, $data);
        $html = $this->renderConditionalTableColumns($html, $data);
        $html = $this->renderGroupedRows($html, $data);

        // 3. Handle detail rows in bands (dynamic table repeating)
        // Find tags with class="pms-detail-row" and data-source="..."
        $html = $this->renderDetailRows($html, $data);

        // 4. Replace single placeholders {{category.field}}
        foreach ($flatData as $key => $value) {
            $html = str_replace('{{'.$key.'}}', (string) $value, $html);
        }

        // Resolve distinct-group column sums: {{aggregate.<source>.group_sum.<groupField>.<valueField>|percent|number}}
        $html = $this->renderGroupSumAggregates($html, $data);

        $html = preg_replace_callback('/\{\{([a-zA-Z0-9_\.]+)\|number\}\}/', function (array $matches) use ($data): string {
            $value = $this->getValueByPath($data, $matches[1]);
            return $this->formatNumber($value);
        }, $html);

        $html = preg_replace_callback('/\{\{([a-zA-Z0-9_\.]+)\|percent\}\}/', function (array $matches) use ($data): string {
            return $this->formatPercent($this->getValueByPath($data, $matches[1]));
        }, $html);

        // Clean up any remaining unresolved or empty placeholders (e.g. {{}}, {{ }}, {{|number}})
        $html = preg_replace('/\{\{\s*[a-zA-Z0-9_\.]*(?:\|[a-zA-Z0-9_]*)?\s*\}\}/', '', $html);

        $html = $this->translateDataLabels($html, $data, $options);

        // 5. Inject CSS styles
        $compiledCss = $css ?? '';

        // Return completed HTML document
        return $this->buildFullHtmlDocument($html, $compiledCss, $options);
    }

    /**
     * Ngôn ngữ in: options['lang'] > header X-Print-Language > ngôn ngữ giao diện (X-Language).
     * options['translation_scope'] (vd template:<tên mẫu>): bản dịch riêng của mẫu được ưu tiên (task 524).
     * Lỗi dịch không bao giờ được làm hỏng bản in.
     */
    private function translateStaticLabels(string $html, array $options): string
    {
        if (! \Illuminate\Support\Facades\Facade::getFacadeApplication()?->bound('log')) {
            return $html;
        }

        $this->labelSources = [];

        try {
            $lang = $this->renderLanguage($options);
            if (! empty($options['data_labels']) && $lang) {
                // "Nam" trùng tên người nên chỉ nhận là nhãn khi nằm ở cột Giới tính
                $html = preg_replace('/(?<=>)\s*(\{\{(?:row|item)\.Gender\}\})\s*(?=<)/', $this->markLabel('@gender', '$1'), $html) ?? $html;
            }

            // Chữ viết tắt không dấu trên mẫu báo cáo (HTTT, NL, TM...): chỉ dịch ở báo cáo và chỉ khi chưa có bản dịch nhập tay
            $short = app(TranslationService::class)->enabled() ? (TranslationService::reportDataLabels()['short_labels'][$lang] ?? []) : [];

            return app(TranslationService::class)->translateTemplateHtml(
                $html,
                $lang,
                isset($options['translation_scope']) ? (string) $options['translation_scope'] : null,
                empty($options['data_labels']) ? null : function (string $source, string $text) use ($short): string {
                    $untranslated = TranslationService::normalize(html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8')) === $source;
                    if ($untranslated && isset($short[$source])) {
                        $text = str_replace(trim($text), htmlspecialchars($short[$source], ENT_NOQUOTES, 'UTF-8'), $text);
                    }

                    return $this->markLabel($source, $text);
                }
            );
        } catch (\Throwable $e) {
            try {
                \Illuminate\Support\Facades\Log::warning('Translate template failed: ' . $e->getMessage());
            } catch (\Throwable) {
                // Skip logging when container logger is unavailable.
            }

            return $html;
        }
    }

    private function renderLanguage(array $options): ?string
    {
        $request = request();
        $lang = $options['lang']
            ?? $request?->header('X-Print-Language')
            ?? $request?->header('X-Language');

        return $lang ? (string) $lang : null;
    }

    /** Đánh dấu tạm một nhãn bằng ký tự điều khiển; translateDataLabels() luôn gỡ hoặc đổi thành <span> trước khi trả HTML. */
    private function markLabel(string $source, string $text): string
    {
        $this->labelSources[] = $source;

        return "\x02".(count($this->labelSources) - 1)."\x1F".$text."\x03";
    }

    /**
     * Dịch nhãn hệ thống do Store / bộ chuyển đổi dữ liệu trả về (options['data_labels'], chỉ dùng cho báo cáo).
     * Chạy sau khi đã gom nhóm, sắp xếp, tính tổng nên không ảnh hưởng số liệu; chỉ đụng chữ hiển thị, không đụng thuộc tính HTML.
     * options['mark_labels']: bọc nhãn bằng <span data-i18n-src> để Chế độ dịch bấm sửa được ngay trên báo cáo.
     */
    private function translateDataLabels(string $html, array $data, array $options): string
    {
        if (empty($options['data_labels'])) {
            return $html;
        }

        $editable = ! empty($options['mark_labels']);
        try {
            $lang = $this->renderLanguage($options);
            $service = app(TranslationService::class);
            if ($lang && $service->enabled()) {
                $scope = isset($options['translation_scope']) ? (string) $options['translation_scope'] : null;
                $lists = TranslationService::reportDataLabels();
                $labels = array_fill_keys($lists['labels'], true);
                $reportName = TranslationService::normalize((string) ($data['report']['name'] ?? ''));
                if ($reportName !== '') {
                    $labels[$reportName] = true;
                }
                // Địa chỉ khách sạn (Cấu hình khách sạn): sửa được như nhãn; chưa có bản dịch thì tự chuyển sang tiếng Anh
                $address = TranslationService::normalize((string) ($data['hotel']['address'] ?? ''));
                if ($address !== '') {
                    $labels[$address] = true;
                }
                $genderLabels = array_fill_keys($lists['gender_labels'], true) + $labels;

                $translate = function (string $text, array $allowed) use ($service, $lang, $scope, $editable, $address): string {
                    // Giữ khoảng trắng và dấu nối quanh nhãn ("Loại: " + "Khác")
                    if (! preg_match('/^([\s:|\/,;–-]*)(.*?)(\s*)$/su', html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $m)
                        || ! preg_match('/\p{L}/u', $m[2])) {
                        return $text;
                    }
                    $label = $service->translateDataLabel(TranslationService::normalize($m[2]), $lang, $scope, $allowed);
                    if ($label !== null && $lang === 'en' && $address !== '' && $label['source'] === $address && $label['text'] === $address) {
                        $label['text'] = TranslationService::englishAddress($address);
                    }
                    if ($label === null || (! $editable && $label['text'].$label['rest'] === $m[2])) {
                        return $text;
                    }
                    $escape = static fn (string $value): string => htmlspecialchars($value, ENT_NOQUOTES, 'UTF-8');

                    return $escape($m[1]).$this->markLabel($label['source'], $escape($label['text'])).$escape($label['rest'].$m[3]);
                };

                $html = preg_replace_callback('/>([^<>]+)</', function (array $node) use ($translate, $labels, $genderLabels): string {
                    $parts = preg_split('/(\x02\d+\x1F[^\x03]*\x03)/', $node[1], -1, PREG_SPLIT_DELIM_CAPTURE);
                    foreach ($parts as $i => $part) {
                        if ($i % 2 === 0) {
                            $parts[$i] = $part === '' ? '' : $translate($part, $labels);
                        } elseif (preg_match('/^\x02(\d+)\x1F(.*)\x03$/s', $part, $m) && ($this->labelSources[(int) $m[1]] ?? '') === '@gender') {
                            $parts[$i] = $translate($m[2], $genderLabels);
                        }
                    }

                    return '>'.implode('', $parts).'<';
                }, $html) ?? $html;
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Translate report data labels failed: '.$e->getMessage());
        }

        $html = preg_replace_callback('/\x02(\d+)\x1F([^\x03]*)\x03/', function (array $m) use ($editable): string {
            $source = $this->labelSources[(int) $m[1]] ?? '';

            return $editable && $source !== '' && $source !== '@gender'
                ? '<span data-i18n-src="'.htmlspecialchars($source, ENT_QUOTES, 'UTF-8').'">'.$m[2].'</span>'
                : $m[2];
        }, $html) ?? $html;
        $this->labelSources = [];

        return $html;
    }

    private function buildListAggregates(array $data): array
    {
        $result = [];

        foreach ($data as $key => $value) {
            if (! is_array($value) || $key === 'aggregate') {
                continue;
            }

            if (array_is_list($value)) {
                $rows = array_values(array_filter($value, 'is_array'));
                $sum = [];
                $distinctCount = [];
                $fields = [];
                foreach ($rows as $row) {
                    $fields = array_unique(array_merge($fields, array_keys($row)));
                }
                foreach ($fields as $field) {
                    $values = array_column($rows, $field);
                    $sum[$field] = array_sum(array_map(static fn ($item): float => is_numeric($item) ? (float) $item : 0, $values));
                    $distinctValues = array_filter($values, static fn ($item): bool => is_scalar($item) && $item !== null && $item !== '');
                    $distinctCount[$field] = count(array_unique($distinctValues, SORT_REGULAR));
                }
                $result[$key] = ['count' => count($rows), 'sum' => $sum, 'distinct_count' => $distinctCount];
                continue;
            }

            $nested = $this->buildListAggregates($value);
            if ($nested !== []) {
                $result[$key] = $nested;
            }
        }

        return $result;
    }

    private function renderGroupSumAggregates(string $html, array $data): string
    {
        return preg_replace_callback(
            '/\{\{aggregate\.([a-zA-Z0-9_\.]+)\.group_sum\.([a-zA-Z0-9_]+)\.([a-zA-Z0-9_]+)(?:\|([a-zA-Z0-9_]+))?\}\}/',
            function (array $matches) use ($data): string {
                $items = $this->getValueByPath($data, $matches[1]);
                $sum = 0.0;

                if (is_array($items) && $items !== []) {
                    foreach ($this->groupItems($items, $matches[2]) as $groupRows) {
                        $first = $groupRows[0] ?? [];
                        $value = $first[$matches[3]] ?? null;
                        if (is_numeric($value)) {
                            $sum += (float) $value;
                        }
                    }
                }

                $modifier = $matches[4] ?? null;
                if ($modifier === 'percent') {
                    return $this->formatPercent($sum);
                }
                if ($modifier === 'number') {
                    return $this->formatNumber($sum);
                }

                return (string) $sum;
            },
            $html
        ) ?? $html;
    }

    private function renderConditionalBlocks(string $html, array $data): string
    {
        $pattern = '/<section\b([^>]*class="[^"]*\bpms-conditional-block\b[^"]*"[^>]*data-condition-id="([^"]+)"[^>]*)>(.*?)<\/section><!--pms-condition-end:\2-->/is';

        do {
            $previous = $html;
            $html = preg_replace_callback($pattern, function (array $matches) use ($data): string {
                $path = $this->attributeValue($matches[1], 'data-visible-by');
                $mode = $this->attributeValue($matches[1], 'data-visible-when') === 'falsy' ? 'falsy' : 'truthy';
                $visible = $path ? $this->isTruthy($this->getValueByPath($data, $path)) : true;
                if ($mode === 'falsy') {
                    $visible = ! $visible;
                }

                return $visible ? $matches[3] : '';
            }, $html);
        } while ($html !== $previous && str_contains($html, 'pms-conditional-block'));

        return $html;
    }

    private function renderConditionalCustomRows(string $html, array $data): string
    {
        $pattern = '/<tr\b([^>]*class="[^"]*\bpms-custom-row\b[^"]*"[^>]*)>(.*?)<\/tr>/is';

        return preg_replace_callback($pattern, function (array $matches) use ($data): string {
            $enabledBy = $this->attributeValue($matches[1], 'data-visible-by');
            if ($enabledBy) {
                $visible = $this->isTruthy($this->getValueByPath($data, $enabledBy));
                if ($this->attributeValue($matches[1], 'data-visible-when') === 'falsy') {
                    $visible = ! $visible;
                }
                if (! $visible) {
                    return '';
                }
            }

            $attributes = preg_replace('/\sdata-visible-(?:by|when)="[^"]*"/i', '', $matches[1]);
            return '<tr'.$attributes.'>'.$matches[2].'</tr>';
        }, $html);
    }

    /**
     * Remove table elements configured as conditionally visible in the Template Designer.
     * A single configured column is linked by `data-pms-column-id` across its header,
     * index header, detail cells, totals and optional col definition.
     */
    private function renderConditionalTableColumns(string $html, array $data): string
    {
        return preg_replace_callback('/<table\b([^>]*)>(.*?)<\/table>/is', function (array $matches) use ($data): string {
            $hadTrackedColumns = preg_match('/\bdata-pms-column-id="[^"]+"/i', $matches[2]) === 1;
            $body = $this->renderConditionalColumnTags($matches[2], $data, 'col');
            $body = $this->renderConditionalColumnTags($body, $data, 'th|td');

            preg_match_all('/\bdata-pms-column-id="([^"]+)"/i', $body, $columnMatches);
            $columnIds = array_values(array_unique($columnMatches[1] ?? []));
            if ($hadTrackedColumns && str_contains($body, 'data-pms-span-columns=')) {
                $visibleIdMap = array_flip($columnIds);
                $body = preg_replace_callback('/<(th|td)\b([^>]*\bdata-pms-span-columns="([^"]*)"[^>]*)>(.*?)<\/\1>/is', static function (array $cell) use ($visibleIdMap): string {
                    $spanIds = array_values(array_filter(array_map('trim', explode(',', $cell[3])), static fn (string $id): bool => $id !== ''));
                    if ($spanIds === []) {
                        $attributes = preg_replace('/\sdata-pms-span-columns="[^"]*"/i', '', $cell[2]) ?? $cell[2];

                        return '<'.$cell[1].$attributes.'>'.$cell[4].'</'.$cell[1].'>';
                    }

                    $visibleSpanCount = 0;
                    foreach ($spanIds as $id) {
                        if (isset($visibleIdMap[$id])) {
                            $visibleSpanCount++;
                        }
                    }
                    if ($visibleSpanCount === 0) {
                        return '';
                    }

                    $attributes = preg_replace('/\sdata-pms-span-columns="[^"]*"/i', '', $cell[2]) ?? $cell[2];
                    $attributes = preg_replace('/\scolspan="[^"]*"/i', ' colspan="'.$visibleSpanCount.'"', $attributes, 1, $replaced) ?? $attributes;
                    if (! $replaced) {
                        $attributes .= ' colspan="'.$visibleSpanCount.'"';
                    }

                    return '<'.$cell[1].$attributes.'>'.$cell[4].'</'.$cell[1].'>';
                }, $body) ?? $body;
            }
            if ($columnIds === []) {
                return '<table'.$matches[1].'>'.$body.'</table>';
            }

            $visibleColumnCount = max(1, count($columnIds));
            $body = preg_replace_callback('/<(th|td)\b([^>]*)>/i', static function (array $cell) use ($visibleColumnCount): string {
                if (! preg_match('/\bdata-pms-auto-colspan="[^"]*"/i', $cell[2])) {
                    return $cell[0];
                }

                $attributes = preg_replace('/\sdata-pms-auto-colspan="[^"]*"/i', '', $cell[2]);
                $attributes = preg_replace('/\scolspan="[^"]*"/i', ' colspan="'.$visibleColumnCount.'"', $attributes, 1, $replaced);
                if (! $replaced) {
                    $attributes .= ' colspan="'.$visibleColumnCount.'"';
                }

                return '<'.$cell[1].$attributes.'>';
            }, $body);

            $body = preg_replace('/\sdata-pms-column-id="[^"]*"/i', '', $body);

            return '<table'.$matches[1].'>'.$body.'</table>';
        }, $html);
    }

    private function renderConditionalColumnTags(string $html, array $data, string $tagPattern): string
    {
        if ($tagPattern === 'col') {
            return preg_replace_callback('/<col\b([^>]*\bdata-pms-column-id="[^"]+"[^>]*)>/is', function (array $column) use ($data): string {
                if (! $this->isVisibleColumnElement($column[1], $data)) {
                    return '';
                }

                return '<col'.$this->withoutColumnVisibilityAttributes($column[1]).'>';
            }, $html);
        }

        return preg_replace_callback('/<(?:'.$tagPattern.')\b([^>]*\bdata-pms-column-id="[^"]+"[^>]*)>(.*?)<\/(?:'.$tagPattern.')>/is', function (array $cell) use ($data): string {
            if (! $this->isVisibleColumnElement($cell[1], $data)) {
                return '';
            }

            $tag = str_starts_with(strtolower($cell[0]), '<th') ? 'th' : 'td';
            return '<'.$tag.$this->withoutColumnVisibilityAttributes($cell[1]).'>'.$cell[2].'</'.$tag.'>';
        }, $html);
    }

    private function isVisibleColumnElement(string $attributes, array $data): bool
    {
        $visibleBy = $this->attributeValue($attributes, 'data-visible-by');
        if (! $visibleBy) {
            return true;
        }

        $visible = $this->isTruthy($this->getValueByPath($data, $visibleBy));
        return $this->attributeValue($attributes, 'data-visible-when') === 'falsy' ? ! $visible : $visible;
    }

    private function withoutColumnVisibilityAttributes(string $attributes): string
    {
        return preg_replace('/\sdata-visible-(?:by|when)="[^"]*"/i', '', $attributes);
    }

    /**
     * Render a reusable two-level grouped table body.
     *
     * Supported row templates inside tbody.pms-grouped-rows:
     * pms-group-header, pms-subgroup-header, pms-detail-row and pms-group-footer.
     */
    private function renderGroupedRows(string $html, array $data): string
    {
        $pattern = '/<tbody\b([^>]*class="[^"]*\bpms-grouped-rows\b[^"]*"[^>]*)>(.*?)<\/tbody>/is';

        return preg_replace_callback($pattern, function ($matches) use ($data) {
            $attributes = $matches[1];
            $body = $matches[2];
            $source = $this->attributeValue($attributes, 'data-source') ?? 'rows';
            $groupBy = $this->attributeValue($attributes, 'data-group-by');
            $groupConfigured = $this->attributeValue($attributes, 'data-group-configured') === '1';
            $groupEnabledBy = $this->attributeValue($attributes, 'data-group-enabled-by');
            $subgroupBy = $this->attributeValue($attributes, 'data-subgroup-by');
            $subsubgroupBy = $this->attributeValue($attributes, 'data-subsubgroup-by');
            $mergeKey = $this->attributeValue($attributes, 'data-merge-key');
            $mergeCols = $this->parseMergeColumnIndices($this->attributeValue($attributes, 'data-merge-cols'));
            $items = $this->getValueByPath($data, $source);

            if (! is_array($items) || $items === [] || (! $groupConfigured && ! $groupBy)) {
                return '<tbody></tbody>';
            }

            $groupHeader = $this->groupedRowTemplate($body, 'pms-group-header');
            $subgroupHeader = $this->groupedRowTemplate($body, 'pms-subgroup-header');
            $subsubgroupHeader = $this->groupedRowTemplate($body, 'pms-subsubgroup-header');
            $subsubgroupNote = $this->groupedRowTemplate($body, 'pms-subsubgroup-note');
            $detail = $this->groupedRowTemplate($body, 'pms-detail-row');
            $subsubgroupFooter = $this->groupedRowTemplate($body, 'pms-subsubgroup-footer');
            $subgroupFooter = $this->groupedRowTemplate($body, 'pms-subgroup-footer');
            $groupFooter = $this->groupedRowTemplate($body, 'pms-group-footer');
            $groupCustomRows = $this->groupedRowTemplates($body, 'pms-group-custom-row', $data);
            $detailCustomRows = $this->groupedRowTemplates($body, 'pms-detail-custom-row', $data);
            $detailListRows = $this->groupedDetailListRowTemplates($body);
            $output = '';

            if ($groupConfigured) {
                $groups = $this->configuredGroups($body, $data);
                if ($groups === []) {
                    $output = $this->renderDetailRowsWithMerge($items, $detail, $detailCustomRows, $detailListRows, $mergeKey, $mergeCols);
                } else {
                    $output = $this->renderConfiguredGroupLevel($items, $groups, 0, $detail, $groupFooter, $groupCustomRows, $detailCustomRows, $detailListRows, $mergeKey, $mergeCols);
                }

                return '<tbody>'.$output.'</tbody>';
            }

            if ($groupEnabledBy && ! $this->isTruthy($this->getValueByPath($data, $groupEnabledBy))) {
                $output = $this->renderDetailRowsWithMerge($items, $detail, [], $detailListRows, $mergeKey, $mergeCols);

                return '<tbody>'.$output.'</tbody>';
            }

            foreach ($this->groupItems($items, $groupBy) as $groupRows) {
                $first = $groupRows[0] ?? [];
                $output .= $this->renderGroupedRowDefinition($groupHeader, $first, $groupRows);

                $subgroups = $subgroupBy ? $this->groupItems($groupRows, $subgroupBy) : [$groupRows];
                foreach ($subgroups as $subgroupRows) {
                    $subgroupFirst = $subgroupRows[0] ?? [];
                    $output .= $this->renderGroupedRowDefinition($subgroupHeader, $subgroupFirst, $subgroupRows);

                    if ($subsubgroupBy) {
                        $subsubgroups = $this->groupItems($subgroupRows, $subsubgroupBy);
                        foreach ($subsubgroups as $subsubgroupRows) {
                            $subsubgroupFirst = $subsubgroupRows[0] ?? [];
                            $output .= $this->renderGroupedRowDefinition($subsubgroupHeader, $subsubgroupFirst, $subsubgroupRows);
                            $output .= $this->renderGroupedRowDefinition($subsubgroupNote, $subsubgroupFirst, $subsubgroupRows);
                            $output .= $this->renderDetailRowsWithMerge($subsubgroupRows, $detail, [], $detailListRows, $mergeKey, $mergeCols);
                            $output .= $this->renderGroupedRowDefinition($subsubgroupFooter, $subsubgroupFirst, $subsubgroupRows);
                        }
                    } else {
                        $output .= $this->renderDetailRowsWithMerge($subgroupRows, $detail, [], $detailListRows, $mergeKey, $mergeCols);
                    }

                    $output .= $this->renderGroupedRowDefinition($subgroupFooter, $subgroupFirst, $subgroupRows);
                }

                $output .= $this->renderGroupedRowDefinition($groupFooter, $first, $groupRows);
            }

            return '<tbody>'.$output.'</tbody>';
        }, $html);
    }

    private function attributeValue(string $attributes, string $name): ?string
    {
        return preg_match('/\b'.preg_quote($name, '/').'="([^"]*)"/i', $attributes, $matches)
            ? $matches[1]
            : null;
    }

    private function isTruthy(mixed $value): bool
    {
        if (is_string($value)) {
            return ! in_array(strtolower(trim($value)), ['', '0', 'false', 'off', 'no'], true);
        }

        return (bool) $value;
    }

    private function configuredGroups(string $body, array $data): array
    {
        preg_match_all('/<tr\b([^>]*)>(.*?)<\/tr>/is', $body, $matches, PREG_SET_ORDER);
        $groups = [];
        $fallbackIndex = 0;

        foreach ($matches as $match) {
            $attributes = $match[1];
            $classes = $this->attributeValue($attributes, 'class') ?? '';
            if (! preg_match('/\bpms-group-header\b/', $classes)) {
                continue;
            }

            $originalLevel = $this->attributeValue($attributes, 'data-group-level');
            $level = $originalLevel !== null ? max(0, (int) $originalLevel) : $fallbackIndex;
            $fallbackIndex++;

            $field = $this->attributeValue($attributes, 'data-group-field');
            if (! $field) {
                continue;
            }

            $enabledBy = $this->attributeValue($attributes, 'data-group-enabled-by');
            if ($enabledBy && ! $this->isTruthy($this->getValueByPath($data, $enabledBy))) {
                continue;
            }

            $sort = match (strtoupper($this->attributeValue($attributes, 'data-group-sort') ?? 'ASC')) {
                'DESC' => 'DESC',
                'SOURCE' => 'SOURCE',
                default => 'ASC',
            };
            $groups[] = [
                'level' => $level,
                'field' => $field,
                'sort' => $sort,
                'skip_empty' => $this->attributeValue($attributes, 'data-group-skip-empty') === '1',
                'template' => $match[2],
                'tr_attributes' => $this->preserveRowPresentationAttributes($attributes),
            ];
        }

        return $groups;
    }

    private function renderConfiguredGroupLevel(array $items, array $groups, int $level, ?array $detail, ?array $groupFooter = null, array $groupCustomRows = [], array $detailCustomRows = [], array $detailListRows = [], ?string $mergeKey = null, array $mergeCols = []): string
    {
        if ($level >= count($groups)) {
            return $this->renderDetailRowsWithMerge($items, $detail, $detailCustomRows, $detailListRows, $mergeKey, $mergeCols);
        }

        $definition = $groups[$level];
        $groupLevel = $definition['level'] ?? $level;
        $grouped = $this->groupItemsWithKeys($items, $definition['field'], $definition['sort']);
        $output = '';

        foreach ($grouped as $groupRows) {
            $first = $groupRows[0] ?? [];
            $groupValue = trim((string) ($first[$definition['field']] ?? ''));
            $skipEmpty = (bool) ($definition['skip_empty'] ?? false) && $groupValue === '';
            if (! $skipEmpty) {
                $output .= $this->renderGroupedTemplate($definition['template'], $first, $groupRows, $definition['tr_attributes'] ?? '');
            }
            $output .= $this->renderConfiguredGroupLevel($groupRows, $groups, $level + 1, $detail, $groupFooter, $groupCustomRows, $detailCustomRows, $detailListRows, $mergeKey, $mergeCols);
            if (! $skipEmpty) {
                foreach ($groupCustomRows as $customRow) {
                    if ($customRow['level'] === $groupLevel) {
                        $output .= $this->renderGroupedTemplate($customRow['template'], $first, $groupRows, $customRow['tr_attributes'] ?? '');
                    }
                }
            }
            $hasOuterGroupCustomRow = $groupLevel === 0 && collect($groupCustomRows)->contains(fn (array $customRow): bool => $customRow['level'] === 0);
            if ($groupLevel === 0 && $groupFooter !== null && ! $hasOuterGroupCustomRow) {
                $output .= $this->renderGroupedRowDefinition($groupFooter, $first, $groupRows);
            }
        }

        return $output;
    }

    /**
     * @return array<int, int>
     */
    private function parseMergeColumnIndices(?string $raw): array
    {
        if ($raw === null || trim($raw) === '') {
            return [];
        }

        $indices = [];
        foreach (explode(',', $raw) as $part) {
            $trimmed = trim($part);
            if ($trimmed !== '' && ctype_digit($trimmed)) {
                $indices[(int) $trimmed] = (int) $trimmed;
            }
        }

        return array_values($indices);
    }

    private function renderDetailRowsWithMerge(array $items, ?array $detail, array $detailCustomRows, array $detailListRows, ?string $mergeKey, array $mergeCols): string
    {
        $rows = array_values(array_filter($items, 'is_array'));
        $count = count($rows);
        if ($count === 0) {
            return '';
        }

        $shouldMerge = $detail !== null && $mergeKey !== null && trim($mergeKey) !== '' && $mergeCols !== [];
        $output = '';

        $i = 0;
        while ($i < $count) {
            if (! $shouldMerge) {
                $row = $rows[$i];
                $output .= $this->renderGroupedRowDefinition($detail, $row, [$row]);
                foreach ($detailCustomRows as $customRow) {
                    $output .= $this->renderGroupedTemplate($customRow['template'], $row, [$row], $customRow['tr_attributes'] ?? '');
                }
                $output .= $this->renderDetailListRows($detailListRows, $row);
                $i++;
                continue;
            }

            $keyValue = $this->normalizeMergeKeyValue($rows[$i], $mergeKey);
            $span = 1;
            if ($keyValue !== '') {
                while (($i + $span) < $count) {
                    // Never span a rowspan across an intervening custom or child-list row.
                    if ($this->rowHasInterveningSupplementalRows($rows[$i + $span - 1], $detailCustomRows, $detailListRows)) {
                        break;
                    }
                    if ($this->normalizeMergeKeyValue($rows[$i + $span], $mergeKey) !== $keyValue) {
                        break;
                    }
                    $span++;
                }
            }

            $renderedRows = [];
            for ($offset = 0; $offset < $span; $offset++) {
                $row = $rows[$i + $offset];
                $renderedRows[] = $this->renderGroupedRowDefinition($detail, $row, [$row]);
            }

            $safeMergeCols = $span > 1 ? $this->resolveSafeMergeColumns($renderedRows, $mergeCols) : [];

            for ($offset = 0; $offset < $span; $offset++) {
                $row = $rows[$i + $offset];
                $rendered = $renderedRows[$offset];
                if ($span > 1 && $safeMergeCols !== []) {
                    $rendered = $this->applyRowspanToRenderedRow($rendered, $safeMergeCols, $span, $offset === 0);
                }
                $output .= $rendered;
                foreach ($detailCustomRows as $customRow) {
                    $output .= $this->renderGroupedTemplate($customRow['template'], $row, [$row], $customRow['tr_attributes'] ?? '');
                }
                $output .= $this->renderDetailListRows($detailListRows, $row);
            }

            $i += $span;
        }

        return $output;
    }

    private function normalizeMergeKeyValue(array $row, string $mergeKey): string
    {
        if (! array_key_exists($mergeKey, $row)) {
            return '';
        }

        $value = $row[$mergeKey];
        if (! is_scalar($value)) {
            return '';
        }

        return trim((string) $value);
    }

    private function rowHasInterveningSupplementalRows(array $row, array $detailCustomRows, array $detailListRows): bool
    {
        if ($detailCustomRows !== []) {
            return true;
        }

        foreach ($detailListRows as $definition) {
            $items = $row[$definition['field']] ?? [];
            if (is_array($items) && $items !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * Validate that every requested logical column index maps to a matching cell
     * (same start column and colspan, and not already rowspanned) on every row in the span.
     *
     * @param array<int, string> $renderedRows
     * @param array<int, int> $mergeCols
     * @return array<int, int>
     */
    private function resolveSafeMergeColumns(array $renderedRows, array $mergeCols): array
    {
        if ($renderedRows === [] || $mergeCols === []) {
            return [];
        }

        $mergeMap = array_flip($mergeCols);
        $rowLayouts = [];
        foreach ($renderedRows as $trHtml) {
            $layout = $this->extractRowCellLayout($trHtml);
            if ($layout === null) {
                return [];
            }
            $rowLayouts[] = $layout;
        }

        $firstLayout = $rowLayouts[0];
        $safe = [];
        foreach ($firstLayout as $colStart => $cellInfo) {
            if (! isset($mergeMap[$colStart])) {
                continue;
            }
            if ($cellInfo['tag'] !== 'td' || $cellInfo['rowspan'] > 1) {
                continue;
            }
            // If a cell spans multiple columns, require all its covered columns to be explicitly listed in mergeCols.
            $allCoveredRequested = true;
            for ($c = $colStart; $c < $colStart + $cellInfo['colspan']; $c++) {
                if (! isset($mergeMap[$c])) {
                    $allCoveredRequested = false;
                    break;
                }
            }
            if (! $allCoveredRequested) {
                continue;
            }

            $consistentAcrossSpan = true;
            for ($r = 1; $r < count($rowLayouts); $r++) {
                $peer = $rowLayouts[$r][$colStart] ?? null;
                if ($peer === null || $peer['tag'] !== 'td' || $peer['colspan'] !== $cellInfo['colspan'] || $peer['rowspan'] > 1) {
                    $consistentAcrossSpan = false;
                    break;
                }
            }
            if ($consistentAcrossSpan) {
                $safe[] = $colStart;
            }
        }

        return $safe;
    }

    /**
     * @return array<int, array{tag: string, colspan: int, rowspan: int}>|null
     */
    private function extractRowCellLayout(string $trHtml): ?array
    {
        if (! preg_match('/^<tr\b[^>]*>(.*)<\/tr>$/is', trim($trHtml), $trMatch)) {
            return null;
        }

        $layout = [];
        $colIndex = 0;
        preg_match_all('/<(td|th)\b([^>]*)>.*?<\/\1>/is', $trMatch[1], $matches, PREG_SET_ORDER);
        foreach ($matches as $cellMatch) {
            $tag = strtolower($cellMatch[1]);
            $attrs = $cellMatch[2];
            $colspan = $this->parsePositiveSpanAttribute($attrs, 'colspan');
            $rowspan = $this->parsePositiveSpanAttribute($attrs, 'rowspan');
            $layout[$colIndex] = [
                'tag' => $tag,
                'colspan' => $colspan,
                'rowspan' => $rowspan,
            ];
            $colIndex += $colspan;
        }

        return $layout;
    }

    private function parsePositiveSpanAttribute(string $attrs, string $name): int
    {
        if (preg_match('/\b'.preg_quote($name, '/').'="(\d+)"/i', $attrs, $match)) {
            $val = (int) $match[1];
            if ($val > 1) {
                return $val;
            }
        }

        return 1;
    }

    private function applyRowspanToRenderedRow(string $trHtml, array $mergeCols, int $span, bool $isFirst): string
    {
        if (! preg_match('/^<tr\b([^>]*)>(.*)<\/tr>$/is', trim($trHtml), $trMatch)) {
            return $trHtml;
        }

        $trAttrs = $trMatch[1];
        $trInner = $trMatch[2];
        $mergeMap = array_flip($mergeCols);
        $colIndex = 0;

        $updatedInner = preg_replace_callback('/<(td|th)\b([^>]*)>(.*?)<\/\1>/is', function (array $cellMatch) use (&$colIndex, $mergeMap, $span, $isFirst): string {
            $tag = strtolower($cellMatch[1]);
            $attrs = $cellMatch[2];
            $colStart = $colIndex;
            $colspan = $this->parsePositiveSpanAttribute($attrs, 'colspan');
            $colIndex += $colspan;

            if ($tag !== 'td' || ! isset($mergeMap[$colStart])) {
                return $cellMatch[0];
            }
            if (! $isFirst) {
                return '';
            }
            $cleanAttrs = preg_replace('/\s+rowspan="[^"]*"/i', '', $attrs) ?? $attrs;

            return '<td' . $cleanAttrs . ' rowspan="' . $span . '">' . $cellMatch[3] . '</td>';
        }, $trInner) ?? $trInner;

        if (! $isFirst && ! preg_match('/\bdata-pms-merged-continuation=/i', $trAttrs)) {
            $trAttrs .= ' data-pms-merged-continuation="1"';
        }

        return '<tr' . $trAttrs . '>' . $updatedInner . "</tr>\n";
    }

    private function groupItemsWithKeys(array $items, string $field, string $sort): array
    {
        $groups = [];
        foreach ($items as $item) {
            if (is_array($item)) {
                $groups[(string) ($item[$field] ?? '__null__')][] = $item;
            }
        }

        if ($sort !== 'SOURCE') {
            uksort($groups, static fn (string $left, string $right) => strnatcasecmp($left, $right) * ($sort === 'DESC' ? -1 : 1));
        }

        return array_values($groups);
    }

    /**
     * @return array{template: string, tr_attributes: string}|null
     */
    private function groupedRowTemplate(string $body, string $class): ?array
    {
        preg_match_all('/<tr\b([^>]*)>(.*?)<\/tr>/is', $body, $matches, PREG_SET_ORDER);
        foreach ($matches as $match) {
            $classes = $this->attributeValue($match[1], 'class') ?? '';
            if (preg_match('/\b'.preg_quote($class, '/').'\b/', $classes)) {
                return [
                    'template' => $match[2],
                    'tr_attributes' => $this->preserveRowPresentationAttributes($match[1]),
                ];
            }
        }

        return null;
    }

    private function renderGroupedRowDefinition(?array $definition, array $row, array $groupRows): string
    {
        if ($definition === null) {
            return '';
        }

        return $this->renderGroupedTemplate(
            $definition['template'],
            $row,
            $groupRows,
            $definition['tr_attributes'] ?? ''
        );
    }

    private function groupedRowTemplates(string $body, string $class, array $data = []): array
    {
        preg_match_all('/<tr\b([^>]*)>(.*?)<\/tr>/is', $body, $matches, PREG_SET_ORDER);
        $rows = [];

        foreach ($matches as $match) {
            $classes = $this->attributeValue($match[1], 'class') ?? '';
            if (! preg_match('/\b'.preg_quote($class, '/').'\b/', $classes)) {
                continue;
            }

            $visibleBy = $this->attributeValue($match[1], 'data-visible-by');
            if ($visibleBy) {
                $visible = $this->isTruthy($this->getValueByPath($data, $visibleBy));
                if ($this->attributeValue($match[1], 'data-visible-when') === 'falsy') {
                    $visible = ! $visible;
                }
                if (! $visible) {
                    continue;
                }
            }

            $rows[] = [
                'level' => max(0, (int) ($this->attributeValue($match[1], 'data-group-level') ?? 0)),
                'template' => $match[2],
                'tr_attributes' => $this->preserveRowPresentationAttributes($match[1]),
            ];
        }

        return $rows;
    }

    /**
     * Return opt-in child-list rows declared immediately after a grouped detail row.
     * Existing templates omit this class and retain their current output exactly.
     */
    private function groupedDetailListRowTemplates(string $body): array
    {
        preg_match_all('/<tr\b([^>]*)>(.*?)<\/tr>/is', $body, $matches, PREG_SET_ORDER);
        $rows = [];

        foreach ($matches as $match) {
            $classes = $this->attributeValue($match[1], 'class') ?? '';
            if (! preg_match('/\bpms-detail-list-row\b/', $classes)) {
                continue;
            }

            $field = $this->attributeValue($match[1], 'data-list-field');
            if (! $field) {
                continue;
            }

            $rows[] = [
                'field' => $field,
                'mode' => $this->attributeValue($match[1], 'data-list-mode') ?? 'item',
                'template' => $match[2],
                'tr_attributes' => $this->preserveRowPresentationAttributes($match[1]),
            ];
        }

        return $rows;
    }

    private function renderDetailListRows(array $definitions, array $row): string
    {
        $output = '';
        $renderedHeaders = [];
        $renderedFooters = [];

        foreach ($definitions as $definition) {
            $items = $row[$definition['field']] ?? [];
            if (! is_array($items) || $items === []) {
                continue;
            }

            $mode = $definition['mode'];
            $trAttrs = $definition['tr_attributes'] ?? '';
            if ($mode === 'header') {
                if (! isset($renderedHeaders[$definition['field']])) {
                    $output .= $this->renderGroupedTemplate($definition['template'], $row, [$row], $trAttrs);
                    $renderedHeaders[$definition['field']] = true;
                }
                continue;
            }

            if ($mode === 'footer') {
                $renderedFooters[$definition['field']] = $definition;
                continue;
            }

            foreach ($items as $item) {
                if (is_array($item)) {
                    $output .= $this->renderDetailListTemplate($definition['template'], $row, $item, $trAttrs);
                }
            }
        }

        foreach ($renderedFooters as $definition) {
            $output .= $this->renderGroupedTemplate($definition['template'], $row, [$row], $definition['tr_attributes'] ?? '');
        }

        return $output;
    }

    private function renderDetailListTemplate(string $template, array $row, array $item, string $trAttributes = ''): string
    {
        $rendered = $this->renderGroupedTemplate($template, $row, [$row], $trAttributes);

        return preg_replace_callback('/\{\{item\.([A-Za-z0-9_]+)(?:\|([^}]+))?\}\}/', function ($matches) use ($item) {
            $value = $item[$matches[1]] ?? null;
            $modifier = $matches[2] ?? null;
            if ($modifier === 'number') {
                return $this->formatNumber($value);
            }
            if ($modifier === 'percent') {
                return $this->formatPercent($value);
            }

            return ($value === null || $value === '') ? (string) ($modifier ?? '') : (string) $value;
        }, $rendered);
    }

    private function groupItems(array $items, string $field): array
    {
        $groups = [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $key = (string) ($item[$field] ?? '__null__');
            $groups[$key][] = $item;
        }

        return array_values($groups);
    }

    private function renderGroupedTemplate(?string $template, array $row, array $groupRows, string $trAttributes = ''): string
    {
        if ($template === null) {
            return '';
        }

        $rendered = preg_replace_callback('/\{\{row\.([A-Za-z0-9_]+)(?:\|([^}]+))?\}\}/', function ($matches) use ($row) {
            $value = $row[$matches[1]] ?? null;
            $modifier = $matches[2] ?? null;
            if ($modifier === 'number') {
                return $this->formatNumber($value);
            }
            if ($modifier === 'percent') {
                return $this->formatPercent($value);
            }

            return ($value === null || $value === '') ? (string) ($modifier ?? '') : (string) $value;
        }, $template);

        $rendered = preg_replace_callback('/\{\{group\.count(?:\|([^}]+))?\}\}/', function ($matches) use ($groupRows) {
            $count = count($groupRows);
            $modifier = $matches[1] ?? null;
            if ($modifier === 'number') {
                return $this->formatNumber($count);
            }
            if ($modifier === 'percent') {
                return $this->formatPercent($count);
            }
            return (string) $count;
        }, $rendered);
        $rendered = preg_replace_callback('/\{\{group\.distinct\.([A-Za-z0-9_]+)(?:\|([^}]+))?\}\}/', function ($matches) use ($groupRows) {
            $count = collect($groupRows)->pluck($matches[1])->filter(fn ($value) => $value !== null && $value !== '')->unique()->count();
            $modifier = $matches[2] ?? null;
            if ($modifier === 'number') {
                return $this->formatNumber($count);
            }
            if ($modifier === 'percent') {
                return $this->formatPercent($count);
            }
            return (string) $count;
        }, $rendered);
        $rendered = preg_replace_callback('/\{\{group\.sum\.([A-Za-z0-9_]+)(?:\|([^}]+))?\}\}/', function ($matches) use ($groupRows) {
            $sum = collect($groupRows)->sum(fn ($row) => is_numeric($row[$matches[1]] ?? null) ? (float) $row[$matches[1]] : 0);
            $modifier = $matches[2] ?? null;
            if ($modifier === 'number') {
                return $this->formatNumber($sum);
            }
            if ($modifier === 'percent') {
                return $this->formatPercent($sum);
            }
            return (string) $sum;
        }, $rendered);

        return '<tr'.$trAttributes.'>'.$rendered."</tr>\n";
    }

    private function preserveRowPresentationAttributes(string $attributes): string
    {
        $preserved = [];
        $role = $this->attributeValue($attributes, 'data-pms-row-role');
        $rawClasses = trim((string) ($this->attributeValue($attributes, 'class') ?? ''));
        if ($rawClasses !== '') {
            $directiveOnlyClasses = [
                'pms-detail-row',
                'pms-detail-custom-row',
                'pms-detail-list-row',
                'pms-custom-row',
            ];
            $roleByClass = [
                'pms-group-header' => 'group-header',
                'pms-subgroup-header' => 'subgroup-header',
                'pms-subsubgroup-header' => 'subsubgroup-header',
                'pms-subsubgroup-note' => 'subsubgroup-note',
                'pms-group-footer' => 'group-footer',
                'pms-subgroup-footer' => 'subgroup-footer',
                'pms-subsubgroup-footer' => 'subsubgroup-footer',
                'pms-group-custom-row' => 'group-footer',
            ];

            $tokens = array_values(array_filter(
                preg_split('/\s+/', $rawClasses) ?: [],
                static fn (string $cls): bool => $cls !== ''
            ));
            $kept = array_values(array_filter(
                $tokens,
                static fn (string $cls): bool => ! in_array($cls, $directiveOnlyClasses, true)
            ));
            if ($kept !== []) {
                $preserved[] = 'class="'.implode(' ', $kept).'"';
            }

            if ($role === null || trim($role) === '') {
                foreach ($roleByClass as $semanticClass => $mappedRole) {
                    if (in_array($semanticClass, $tokens, true)) {
                        $role = $mappedRole;
                        break;
                    }
                }
            }
        }

        if ($role !== null && trim($role) !== '') {
            $preserved[] = 'data-pms-row-role="'.trim($role).'"';
        }

        $keepTogether = $this->attributeValue($attributes, 'data-pms-keep-together');
        if ($keepTogether !== null && trim($keepTogether) !== '') {
            $preserved[] = 'data-pms-keep-together="'.trim($keepTogether).'"';
        }

        $style = trim((string) ($this->attributeValue($attributes, 'style') ?? ''));
        if ($style !== '') {
            $preserved[] = 'style="'.$style.'"';
        }

        return $preserved === [] ? '' : ' '.implode(' ', $preserved);
    }

    /**
     * Flatten a multidimensional array into dot-notation keys.
     */
    private function flattenData(array $array, string $prefix = ''): array
    {
        $result = [];
        foreach ($array as $key => $value) {
            if (is_array($value)) {
                // If it's a numeric array (list of items), we don't flatten it for direct replacement
                if (array_keys($value) === range(0, count($value) - 1)) {
                    continue;
                }
                $result = array_merge($result, $this->flattenData($value, $prefix.$key.'.'));
            } else {
                $result[$prefix.$key] = $value;
            }
        }

        return $result;
    }

    /**
     * Parse and render dynamic loops for rows inside Detail Band tables.
     * Searches for elements with class "pms-detail-row" and data-source attribute.
     */
    private function renderDetailRows(string $html, array $data): string
    {
        // Match elements like <tr class="pms-detail-row" data-source="booking.services">...</tr>
        // Regex handles attributes in different orders and whitespace
        $pattern = '/<tr\s+[^>]*class="[^"]*pms-detail-row[^"]*"[^>]*data-source="([^"]+)"[^>]*>(.*?)<\/tr>/is';

        return preg_replace_callback($pattern, function ($matches) use ($data) {
            $dataSourcePath = $matches[1]; // e.g., 'booking.services' or 'booking.rooms'
            $rowTemplate = $matches[2];     // The HTML content of the row

            // Extract items from data path
            $items = $this->getValueByPath($data, $dataSourcePath);

            if (empty($items) || ! is_array($items)) {
                return ''; // No items to render
            }

            $renderedRows = '';

            // Determine variable prefix from data source path (e.g. booking.services -> 'service')
            $parts = explode('.', $dataSourcePath);
            $itemPrefix = end($parts);
            // Singularize common prefixes: services -> service, rooms -> room, payments -> payment / item
            if ($itemPrefix === 'services') {
                $itemPrefix = 'service';
            } elseif ($itemPrefix === 'rooms') {
                $itemPrefix = 'room';
            } elseif ($itemPrefix === 'payments') {
                $itemPrefix = 'payment';
            } elseif ($itemPrefix === 'rows') {
                $itemPrefix = 'row';
            } else {
                $itemPrefix = 'item';
            }

            foreach ($items as $item) {
                $currentRow = $rowTemplate;
                $prefixPattern = preg_quote((string) $itemPrefix, '/');
                $currentRow = preg_replace_callback(
                    '/\{\{(?:'.$prefixPattern.'|item)\.([A-Za-z0-9_]+)(?:\|([^}]+))?\}\}/',
                    function (array $matches) use ($item): string {
                        $value = $item[$matches[1]] ?? null;
                        $modifier = $matches[2] ?? null;
                        if ($modifier === 'number') {
                            return $this->formatNumber($value);
                        }
                        if ($modifier === 'percent') {
                            return $this->formatPercent($value);
                        }

                        return ($value === null || $value === '') ? (string) ($modifier ?? '') : (string) $value;
                    },
                    $currentRow
                );
                // Wrap back in a table row tag, but remove class/data-source to make it standard
                $renderedRows .= '<tr>'.$currentRow."</tr>\n";
            }

            return $renderedRows;
        }, $html);
    }

    /**
     * Helper to retrieve value from nested array using dot notation.
     */
    private function getValueByPath(array $array, string $path)
    {
        $keys = explode('.', $path);
        foreach ($keys as $key) {
            if (isset($array[$key])) {
                $array = $array[$key];
            } else {
                return null;
            }
        }

        return $array;
    }

    private function formatPercent(mixed $value): string
    {
        return is_numeric($value) ? number_format((float) $value, 2, '.', '').'%' : '';
    }

    private function formatNumber(mixed $value): string
    {
        if (! is_numeric($value)) {
            return '';
        }

        $num = (float) $value;
        if (abs($num) < 0.000005) {
            $num = 0.0;
        }

        if ($this->enUsDecimalNumbers) {
            $formatted = rtrim(rtrim(number_format($num, 4, '.', ','), '0'), '.');
        } elseif ($this->legacyCommaIntegerNumbers) {
            $formatted = number_format($num, 0, '.', ',');
        } elseif (abs($num - round($num)) > 0.00001) {
            $formatted = rtrim(rtrim(number_format($num, 2, '.', ','), '0'), '.');
        } else {
            $formatted = number_format($num, 0, '.', ',');
        }

        return $formatted === '-0' ? '0' : $formatted;
    }

    /**
     * Generate structured mock data for previewing templates.
     */
    public function getMockData(string $group, ?string $templateName = null): array
    {
        $hotelSetting = HotelSetting::first();

        $hotelMock = [
            'name' => $hotelSetting ? $hotelSetting->hotel_name : 'GALLIOT HOTEL NHA TRANG',
            'address' => $hotelSetting ? ($hotelSetting->address ?? '61A Nguyen Thien Thuat, Loc Tho, Nha Trang') : '61A Nguyen Thien Thuat, Loc Tho, Nha Trang',
            'phone' => $hotelSetting ? ($hotelSetting->phone ?? '+84 258 3528 555') : '+84 258 3528 555',
            'email' => $hotelSetting ? ($hotelSetting->email ?? 'info@galliothotel.com') : 'info@galliothotel.com',
            'logo' => $hotelSetting && $hotelSetting->logo_url
                ? '<img src="'.$this->normalizeAssetUrl($hotelSetting->logo_url).'" style="height: 60px;" alt="Logo">'
                : '<div style="font-weight: bold; font-size: 24px; color: #0284c7;">GALLIOT HOTEL</div>',
        ];

        $customerMock = [
            'name' => 'MURZAGALIYEVA MARZHAN/2553403',
            'phone' => '0901234567',
            'email' => 'marzhan@gmail.com',
            'id_card' => '20260328-503282-1247143939/MRS',
        ];

        $isNavy = $templateName && str_contains(strtolower($templateName), 'navy');
        $isNavyDalat = $isNavy && $templateName && (
            str_contains(strtolower($templateName), 'dalat') ||
            str_contains(strtolower($templateName), 'da lat') ||
            str_contains(strtolower($templateName), 'đà lạt')
        );
        $isNavyNhatrang = $isNavy && $templateName && (
            str_contains(strtolower($templateName), 'nha trang') ||
            str_contains(strtolower($templateName), 'nhatrang')
        );

        if ($group === 'Booking Confirmation' && $isNavyNhatrang) {
            $hotelMock = [
                'name' => 'NAVY HOTEL NHA TRANG',
                'address' => '18-20 Tran Hung Dao, Loc Tho, Nha Trang',
                'phone' => '0258.3599.088',
                'fax' => '',
                'email' => 'info@navyhotel.vn',
                'website' => 'www.navyhotel.vn',
                'logo' => '<img src="/uploads/templates/navy_nhatrang_logo.png" style="height: 70px;" alt="Logo">',
            ];

            $customerMock = [
                'name' => 'MR VIACHASLAU FILIPCHUK',
                'phone' => '',
                'fax' => '',
                'email' => '',
                'id_card' => '',
            ];

            $bookingMock = [
                'code' => 'NV1836',
                'date' => '23/06/2026',
                'checkin_date' => '23/06/2026',
                'checkout_date' => '07/07/2026',
                'adults' => 2,
                'children' => 0,
                'nights' => 14,
                'lines' => [
                    [
                        'checkin' => '23/06/2026',
                        'checkout' => '06/07/2026',
                        'service' => 'Deluxe Triple City View',
                        'quantity' => '1',
                        'guests' => '2',
                        'unit_price' => '800,000',
                        'amount' => '10,400,000',
                    ],
                    [
                        'checkin' => '06/07/2026',
                        'checkout' => '07/07/2026',
                        'service' => 'Deluxe Triple City View',
                        'quantity' => '1',
                        'guests' => '2',
                        'unit_price' => '0',
                        'amount' => '0',
                    ],
                ],
            ];

            $paymentMock = [
                'total' => '10,400,000',
                'deposit' => '0',
                'balance' => '10,400,000',
                'method' => 'Bank transfer',
            ];

            $confirmationMock = [
                'from' => '',
                'company' => 'AMEGA TRAVEL',
                'printed_at' => 'Tuesday, 23/06/2026 09:29:27 AM',
                'payment_method' => 'Bank transfer',
                'guarantee_status' => 'EXPECTED CONFIRM',
                'notes' => 'Reservation No.900027592/Amega',
                'breakfast_yes_box' => '☐',
                'breakfast_no_box' => '☐',
                'vat_yes_box' => '☑',
                'vat_no_box' => '☐',
            ];

            return [
                'hotel' => $hotelMock,
                'customer' => $customerMock,
                'booking' => $bookingMock,
                'payment' => $paymentMock,
                'confirmation' => $confirmationMock,
            ];
        }

        if ($group === 'Booking Confirmation' && $isNavyDalat) {
            $hotelMock = [
                'name' => 'NAVY HOTEL ĐÀ LẠT',
                'address' => '25 Phù Đổng Thiên Vương, Phường Lâm Viên- Đà Lạt, Tỉnh Lâm Đồng',
                'phone' => '02633 553 105',
                'email' => 'info@navydalat.vn',
                'website' => 'www.navydalat.vn',
                'logo' => '<img src="/uploads/templates/navy_dalat_logo.png" style="height: 70px;" alt="Logo">',
            ];

            $customerMock = [
                'name' => 'Thái Văn Hiền',
                'phone' => '0901234567',
                'email' => 'hien@gmail.com',
                'id_card' => '',
            ];

            $bookingMock = [
                'code' => 'NVD271',
                'date' => '22/06/2026',
                'checkin_date' => '22/06/2026',
                'checkout_date' => '23/06/2026',
                'adults' => 2,
                'children' => 0,
                'nights' => 1,
                'lines' => [
                    [
                        'checkin' => '22/06/2026',
                        'checkout' => '23/06/2026',
                        'service' => 'Deluxe Twin',
                        'room_number' => '107',
                        'quantity' => '1',
                        'nights' => '1',
                        'guests' => '2',
                        'unit_price' => '780,000',
                        'amount' => '780,000',
                    ],
                ],
            ];

            $paymentMock = [
                'total' => '780,000',
                'deposit' => '780,000',
                'balance' => '0',
                'method' => 'Bank transfer thanh toán 100% 10 ngày trước ngày nhận phòng',
            ];

            $confirmationMock = [
                'contact_person' => '',
                'confirmed_by' => 'Hoàng Thị Thu Trang',
                'contact_phone' => '',
                'contact_email' => '',
                'company' => 'TONG CONG TY TAN CANG SAI GON',
                'tour_code' => '',
                'notes' => 'TCL',
                'room_note' => '1 Twin',
                'payment_method' => 'Bank transfer thanh toán 100% 10 ngày trước ngày nhận phòng',
                'bank_account_name' => 'CHI NHÁNH CÔNG TY CỔ PHẦN DỊCH VỤ BAY VÀ DU LỊCH BIỂN TÂN CẢNG TẠI ĐÀ LẠT',
                'bank_account_number' => '7451100001168',
                'bank_name' => 'MB Bank - chi nhánh Lâm Đồng',
                'transfer_content' => 'Thanh toán tiền phòng cho booking NVD271',
                'invoice_company' => '',
                'invoice_address' => '',
                'invoice_tax_code' => '',
                'invoice_email' => '',
            ];

            return [
                'hotel' => $hotelMock,
                'customer' => $customerMock,
                'booking' => $bookingMock,
                'payment' => $paymentMock,
                'confirmation' => $confirmationMock,
            ];
        }

        if ($group === 'Invoice' && ! $isNavy) {
            // Galliot Invoice Mock Data
            $customerMock = [
                'name' => 'PEGAS/9703607',
                'phone' => '0901234567',
                'email' => 'pegas@gmail.com',
                'id_card' => '20260328-503282-1247143939/MRS',
            ];

            $bookingMock = [
                'code' => 'GAL271',
                'date' => '07/06/2025',
                'payment_code' => 'PT-GAL271',
                'ta_com' => 'PEGAS',
                'room' => '202',
                'checkin_date' => '07/06/2025',
                'checkout_date' => '20/06/2025',
                'adults' => 1,
                'children' => 0,
                'nights' => 12,
                'services' => [
                    ['date' => '07/06/2025', 'name' => 'Dịch vụ phòng nghỉ', 'room' => '202', 'price' => '580,000', 'quantity' => 1, 'amount' => '580,000'],
                    ['date' => '08/06/2025', 'name' => 'Dịch vụ phòng nghỉ', 'room' => '202', 'price' => '580,000', 'quantity' => 1, 'amount' => '580,000'],
                    ['date' => '09/06/2025', 'name' => 'Dịch vụ phòng nghỉ', 'room' => '202', 'price' => '580,000', 'quantity' => 1, 'amount' => '580,000'],
                    ['date' => '10/06/2025', 'name' => 'Dịch vụ phòng nghỉ', 'room' => '202', 'price' => '580,000', 'quantity' => 1, 'amount' => '580,000'],
                    ['date' => '11/06/2025', 'name' => 'Dịch vụ phòng nghỉ', 'room' => '202', 'price' => '580,000', 'quantity' => 1, 'amount' => '580,000'],
                    ['date' => '12/06/2025', 'name' => 'Dịch vụ phòng nghỉ', 'room' => '202', 'price' => '580,000', 'quantity' => 1, 'amount' => '580,000'],
                    ['date' => '13/06/2025', 'name' => 'Dịch vụ phòng nghỉ', 'room' => '202', 'price' => '580,000', 'quantity' => 1, 'amount' => '580,000'],
                    ['date' => '14/06/2025', 'name' => 'Dịch vụ phòng nghỉ', 'room' => '202', 'price' => '580,000', 'quantity' => 1, 'amount' => '580,000'],
                    ['date' => '15/06/2025', 'name' => 'Dịch vụ phòng nghỉ', 'room' => '202', 'price' => '580,000', 'quantity' => 1, 'amount' => '580,000'],
                    ['date' => '16/06/2025', 'name' => 'Dịch vụ phòng nghỉ', 'room' => '202', 'price' => '580,000', 'quantity' => 1, 'amount' => '580,000'],
                    ['date' => '17/06/2025', 'name' => 'Dịch vụ phòng nghỉ', 'room' => '202', 'price' => '580,000', 'quantity' => 1, 'amount' => '580,000'],
                    ['date' => '18/06/2025', 'name' => 'Dịch vụ phòng nghỉ', 'room' => '202', 'price' => '580,000', 'quantity' => 1, 'amount' => '580,000'],
                ],
                'rooms' => [
                    ['room_number' => '202', 'room_class' => 'Delux Room', 'price' => '580,000'],
                ],
                'payments' => [
                    ['date' => '23/08/2025', 'time' => '14:36', 'ref' => 'Thu 17/07/25', 'method' => 'BT (thu hồi công nợ)', 'amount' => '6,960,000'],
                ],
            ];

            $roomMock = [
                'number' => '202',
                'class' => 'Delux Room',
                'price' => '580,000',
            ];

            $paymentMock = [
                'deposit' => '0',
                'total' => '6,960,000',
                'paid' => '6,960,000',
                'balance' => '0',
                'amount_in_words' => 'Sáu triệu chín trăm sáu mươi ngàn đồng chẵn',
                'method' => 'BT (thu hồi công nợ)',
            ];
        } else {
            // Navy Invoice (or default Invoice) Mock Data
            $bookingMock = [
                'code' => 'NV271',
                'date' => '28/03/2026',
                'payment_code' => 'PT-NV271',
                'ta_com' => 'Travel Concierge',
                'room' => '408',
                'checkin_date' => '28/03/2026',
                'checkout_date' => '04/04/2026',
                'adults' => 1,
                'children' => 0,
                'nights' => 7,
                'services' => [
                    ['date' => '28/03/2026', 'name' => 'Dịch vụ phòng nghỉ', 'room' => '408', 'price' => '380,000', 'quantity' => 1, 'amount' => '380,000'],
                    ['date' => '29/03/2026', 'name' => 'Dịch vụ phòng nghỉ', 'room' => '408', 'price' => '380,000', 'quantity' => 1, 'amount' => '380,000'],
                    ['date' => '30/03/2026', 'name' => 'Dịch vụ phòng nghỉ', 'room' => '408', 'price' => '380,000', 'quantity' => 1, 'amount' => '380,000'],
                    ['date' => '31/03/2026', 'name' => 'Dịch vụ phòng nghỉ', 'room' => '408', 'price' => '380,000', 'quantity' => 1, 'amount' => '380,000'],
                    ['date' => '01/04/2026', 'name' => 'Dịch vụ phòng nghỉ', 'room' => '408', 'price' => '380,000', 'quantity' => 1, 'amount' => '380,000'],
                    ['date' => '02/04/2026', 'name' => 'Dịch vụ phòng nghỉ', 'room' => '408', 'price' => '380,000', 'quantity' => 1, 'amount' => '380,000'],
                    ['date' => '03/04/2026', 'name' => 'Dịch vụ phòng nghỉ', 'room' => '408', 'price' => '0', 'quantity' => 1, 'amount' => '0'],
                ],
                'rooms' => [
                    ['room_number' => '408', 'room_class' => 'Superior Twin', 'price' => '380,000'],
                ],
                'payments' => [
                    ['date' => '26/03/2026', 'time' => '09:18', 'method' => 'Deposit (Bank transfer)', 'ref' => 'BT', 'amount' => '2,280,000'],
                ],
            ];

            $roomMock = [
                'number' => '408',
                'class' => 'Superior Twin',
                'price' => '380,000',
            ];

            $paymentMock = [
                'deposit' => '2,280,000',
                'total' => '2,280,000',
                'paid' => '0',
                'balance' => '0',
                'amount_in_words' => 'Không đồng',
                'method' => 'Deposit (Bank transfer)',
            ];
        }

        $registrationMock = [
            'confirmation_no' => 'GAL-2026-9703',
            'company' => 'CÔNG TY TNHH LỮ HÀNH ANH DƯƠNG / PEGAS TOURIST',
            'guest_name' => 'MURZAGALIYEVA MARZHAN',
            'id_passport' => 'N12345678',
            'nationality' => 'KAZAKHSTAN',
            'email' => 'marzhan@gmail.com',
            'phone' => '+7 701 123 4567',
            'arrival_date' => '24/06/2026',
            'departure_date' => '05/07/2026',
            'room_type' => 'Deluxe Sea View (DLX)',
            'room_no' => '408',
            'no_rooms' => '1',
            'no_guests' => '2 Adults, 0 Children',
            'room_rate' => '1,200,000',
            'no_nights' => '11',
            'deposit_method' => 'Credit Card / Visa',
            'payment_method' => 'Bank Transfer / Chuyển khoản',
            'special_requests' => 'High floor',
            'rate_label' => 'Giá phòng/đêm',
            'rate_label_en' => 'Room Rate',
            'deposit' => '2,000,000 VND',
            'staff' => 'Lễ tân',
            'signer' => 'MURZAGALIYEVA MARZHAN',
            'rooms' => [
                ['room_type' => 'Deluxe Sea View', 'room_number' => '408', 'arrival_date' => '24/06/2026', 'departure_date' => '05/07/2026', 'adults' => 2, 'children' => 0, 'rate' => '1,200,000 VND'],
            ],
        ];

        $customerMock['address'] = 'Nha Trang';
        $bookingMock['payments'] = array_map(
            static fn (array $row): array => $row + ['description' => $row['method'] ?? ''],
            $bookingMock['payments']
        );
        $invoiceMock = [
            'folio_label' => $bookingMock['code'].' - 1',
            'net' => '6,137,566', 'service_charge' => '306,878', 'tax' => '515,556',
            'day' => '20', 'month' => '6', 'year' => '2025', 'cashier' => 'Lễ tân',
        ];
        $worksheetMock = [
            'shift' => 'MORNING', 'date' => '24/06/2026', 'staff' => '<strong>Nguyễn Thị A</strong>', 'total_rooms' => '2',
            'table' => '<table style="width:100%;border-collapse:collapse;font-size:9px;border:1px solid #1e293b;"><tr><th style="border:1px solid #1e293b">STT</th><th style="border:1px solid #1e293b">PHÒNG</th><th style="border:1px solid #1e293b">LOẠI</th><th style="border:1px solid #1e293b">TÌNH TRẠNG</th></tr><tr><td style="border:1px solid #1e293b">1</td><td style="border:1px solid #1e293b">101</td><td style="border:1px solid #1e293b">DLX</td><td style="border:1px solid #1e293b">OD</td></tr><tr><td style="border:1px solid #1e293b">2</td><td style="border:1px solid #1e293b">102</td><td style="border:1px solid #1e293b">SUP</td><td style="border:1px solid #1e293b">VC</td></tr></table>',
            'legend' => '<div style="font-size:9px"><strong>OD</strong>: Occupied Dirty</div><div style="font-size:9px"><strong>VC</strong>: Vacant Clean</div>',
        ];
        $breakfastMock = ['booking_info' => 'GAL271/PEGAS', 'room_number' => '202', 'date' => '24/06/2026', 'guest_name' => 'NGUYEN VAN A'];

        return [
            'hotel' => $hotelMock,
            'customer' => $customerMock,
            'booking' => $bookingMock,
            'room' => $roomMock,
            'payment' => $paymentMock,
            'registration' => $registrationMock,
            'invoice' => $invoiceMock,
            'worksheet' => $worksheetMock,
            'breakfast' => $breakfastMock,
            // Receipt fields at top level for easy access
            'date' => '20260328-503282-',
            'guest_name' => 'NGUYEN VAN A',
            'phone' => '0901234567',
            'amount' => '2,500,000 đ',
            'amount_in_words' => 'Hai triệu năm trăm ngàn đồng chẵn',
            'content' => 'Thanh toán tiền đặt cọc phòng',
            'payment_method' => 'Tiền mặt / Cash',
            'booking_code' => '20260328-503282-',
            'room_no' => '408',
            'phone_no' => '0988246336',
        ];
    }

    /**
     * Combine the HTML body and CSS code into a standalone document suitable for browser previewing/printing.
     */
    private function buildFullHtmlDocument(string $bodyHtml, string $css, array $options = []): string
    {
        $pageSize = in_array($options['page_size'] ?? null, ['A3', 'A4', 'A5', 'Letter', 'Legal'], true)
            ? $options['page_size']
            : 'A4';
        $pageOrientation = ($options['page_orientation'] ?? null) === 'landscape' ? 'landscape' : 'portrait';
        $marginTop = $this->printMargin($options['margin_top'] ?? 10);
        $marginBottom = $this->printMargin($options['margin_bottom'] ?? 10);
        $marginLeft = $this->printMargin($options['margin_left'] ?? 10);
        $marginRight = $this->printMargin($options['margin_right'] ?? 10);

        return '<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Print Template Document</title>
    <style>
        /* General Web Reset */
        body {
            font-family: "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            margin: 0;
            padding-top: '.$marginTop.'mm;
            padding-bottom: '.$marginBottom.'mm;
            padding-left: '.$marginLeft.'mm;
            padding-right: '.$marginRight.'mm;
            box-sizing: border-box;
            color: #1e293b;
            font-size: 13px;
            line-height: 1.5;
            background-color: #fff;
            width: 100%;
        }
        
        /* Table Styles */
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
            margin-bottom: 10px;
        }
        th, td {
            padding: 8px 10px;
            text-align: left;
            border-bottom: 1px solid #e2e8f0;
        }
        th {
            background-color: #f8fafc;
            font-weight: bold;
            color: #475569;
        }
        
        /* Printed styles */
        @media print {
            body {
                background: none;
                color: #000;
                padding: 0 !important;
            }
            @page {
                size: '.$pageSize.' '.$pageOrientation.';
                margin: '.$marginTop.'mm '.$marginRight.'mm '.$marginBottom.'mm '.$marginLeft.'mm;
            }
            .no-print {
                display: none !important;
            }
            tr {
                page-break-inside: avoid;
            }
        }
        
        /* Dynamic User Injected CSS */
        /* Standard report header band; aligned with MINIBAR_INVOICES_BY_PRODUCT. */
        .report-header-band,
        .report-header {
            margin: 0 !important;
        }
        .report-header-band .hotel-header,
        .report-header .hotel-header {
            display: grid;
            grid-template-columns: 175px 1fr;
            align-items: center;
            min-height: 65px;
        }
        .report-header-band .hotel-logo,
        .report-header .hotel-logo {
            display: flex;
            align-items: center;
            min-height: 55px;
        }
        .report-header-band .hotel-logo img,
        .report-header .hotel-logo img {
            max-width: 120px;
            max-height: 55px;
            object-fit: contain;
        }
        .report-header-band .hotel-information,
        .report-header .hotel-information {
            font-size: 10.5px !important;
            line-height: 1.8 !important;
            text-align: right !important;
        }
        .report-header-band .hotel-meta,
        .report-header .hotel-meta,
        .report-header-band .hotel-header > div:not(.hotel-logo),
        .report-header .hotel-header > div:not(.hotel-logo) {
            font-size: 10.5px !important;
            line-height: 1.8 !important;
            text-align: right !important;
        }
        .report-header-band .header-divider,
        .report-header .header-divider,
        .report-header-band hr,
        .report-header hr {
            margin: 0 0 6px !important;
            border: 0 !important;
            border-top: 1px solid #cbd5e1 !important;
        }
        .report-header-band h1,
        .report-header h1 {
            margin: 0 !important;
            text-align: center !important;
            font-size: 18px !important;
            font-weight: 700 !important;
            line-height: 1.25 !important;
        }
        .report-header-band .period,
        .report-header-band .report-period,
        .report-header .period,
        .report-header .report-period {
            margin: 4px 0 14px !important;
            text-align: center !important;
            font-size: 11px !important;
            font-weight: 400 !important;
            line-height: 1.25 !important;
        }
        .report-header-band p,
        .report-header p {
            margin: 4px 0 14px !important;
            text-align: center !important;
            font-size: 11px !important;
            font-weight: 400 !important;
            line-height: 1.25 !important;
        }
        .report-header-band table, .report-detail-band table, .report-footer-band table {
            margin-top: 0;
            margin-bottom: 0;
        }
        '.$css.'

        /* The saved page metadata is authoritative over template CSS. */
        body {
            width: 100% !important;
            max-width: none !important;
            box-sizing: border-box !important;
            padding-top: '.$marginTop.'mm !important;
            padding-bottom: '.$marginBottom.'mm !important;
            padding-left: '.$marginLeft.'mm !important;
            padding-right: '.$marginRight.'mm !important;
        }
        @media print {
            body {
                padding: 0 !important;
            }
            @page {
                size: '.$pageSize.' '.$pageOrientation.';
                margin: '.$marginTop.'mm '.$marginRight.'mm '.$marginBottom.'mm '.$marginLeft.'mm;
            }
        }
    </style>
</head>
<body>
    '.$bodyHtml.'
</body>
</html>';
    }

    private function printMargin(mixed $value): int|float
    {
        return is_numeric($value) ? max(0, (float) $value) : 10;
    }

    private function normalizeAssetUrl(?string $url): string
    {
        $url = trim((string) $url);
        if ($url === '' || str_starts_with($url, '/') || preg_match('/^(https?:|data:|blob:)/i', $url)) {
            return $url;
        }

        return '/'.ltrim($url, '/');
    }
}
