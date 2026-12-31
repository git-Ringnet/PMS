<?php

namespace App\Services\Reports;

/**
 * Compiles structured Report Designer JSON (`content_json`) into runtime HTML (`content_html`).
 *
 * Mirrors `TemplateEditorModal.vue::compileBlockToHtml` so templates seeded or updated
 * from migrations and reference providers stay 100% compatible with the visual Designer.
 */
final class DesignerTemplateCompiler
{
    private const DIMENSION_PROPS = [
        'marginTop', 'marginBottom', 'marginLeft', 'marginRight',
        'paddingTop', 'paddingBottom', 'paddingLeft', 'paddingRight',
        'width', 'height', 'fontSize', 'borderWidth', 'borderRadius',
    ];

    private const BLOCK_TEXT_STYLE_KEYS = ['textAlign', 'fontSize', 'fontWeight', 'color'];

    public static function compile(array $blocks): string
    {
        $html = '';

        foreach (['header', 'detail', 'footer'] as $band) {
            $html .= "<div class=\"report-{$band}-band\">\n";
            foreach ($blocks[$band] ?? [] as $block) {
                if (is_array($block)) {
                    $html .= self::compileBlock($block);
                }
            }
            $html .= "</div>\n";
        }

        return $html;
    }

    public static function compileBlock(array $block): string
    {
        if (($block['visible'] ?? true) === false) {
            return '';
        }

        $id = (string) ($block['id'] ?? 'block');
        $safeId = preg_replace('/[^a-zA-Z0-9_-]/', '-', $id) ?: 'block';
        $scopeClass = 'pms-block-' . $safeId;
        $compiledStyles = self::resolveBlockStyles($block);
        $styleCss = self::styleObjectToCss($compiledStyles, false);

        $styleTags = '';
        $overrides = is_array($block['textStyleOverrides'] ?? null) ? $block['textStyleOverrides'] : [];
        if (! empty($overrides['fontSize']) && ! empty($block['style']['fontSize'])) {
            $fontSize = self::normalizeCssDimension($block['style']['fontSize']);
            $styleTags .= "<style>.{$scopeClass}, .{$scopeClass} * { font-size: {$fontSize} !important; }</style>\n";
        }
        if (($block['type'] ?? '') === 'text') {
            $scoped = self::scopedBlockTextStyleCss(".{$scopeClass}", $block['style'] ?? [], $overrides);
            if ($scoped !== '') {
                $styleTags .= "<style>{$scoped}</style>\n";
            }
        }

        $visibility = self::normalizeBlockVisibility($block);
        $visibleWhen = $visibility['visibleWhen'];
        $visibleMode = $visibility['visibleWhenMode'];
        $conditionOpen = $visibleWhen !== ''
            ? "<section class=\"pms-conditional-block\" data-condition-id=\"{$safeId}\" data-visible-by=\"{$visibleWhen}\" data-visible-when=\"{$visibleMode}\">\n"
            : '';

        $keepTogetherAttr = self::shouldKeepTogether($block, $compiledStyles) ? ' data-pms-keep-together="1"' : '';
        $extraBlockClass = trim((string) ($block['className'] ?? ''));
        $wrapperClass = $extraBlockClass !== '' ? "{$scopeClass} {$extraBlockClass}" : $scopeClass;
        $out = $conditionOpen . $styleTags . "<div id=\"{$id}\" class=\"{$wrapperClass}\"{$keepTogetherAttr} style=\"{$styleCss}\">\n";
        $type = (string) ($block['type'] ?? 'text');

        if ($type === 'text' || $type === 'divider') {
            $out .= '  ' . (string) ($block['content'] ?? '') . "\n";
        } elseif ($type === 'spacer') {
            $h = (int) ($block['height'] ?? 20);
            $out .= "  <div style=\"height: {$h}px;\"></div>\n";
        } elseif ($type === 'shape') {
            $h = max(1, (int) ($block['height'] ?? 40));
            $out .= "  <div aria-hidden=\"true\" style=\"height: {$h}px;\"></div>\n";
        } elseif ($type === 'page-break') {
            $out .= "  <div class=\"pms-page-break\" style=\"break-after: page; page-break-after: always; height: 0;\"></div>\n";
        } elseif ($type === 'image') {
            if (! empty($block['imageUrl'])) {
                $out .= '  <img src="' . $block['imageUrl'] . "\" style=\"max-height: 80px; max-width: 100%;\" alt=\"Image\">\n";
            } elseif (! empty($block['content'])) {
                $out .= '  {{' . $block['content'] . "}}\n";
            }
        } elseif ($type === 'table') {
            $out .= self::compileTableBlock($block);
        } elseif ($type === 'static-table') {
            $out .= self::compileStaticTableBlock($block);
        } elseif ($type === 'columns') {
            $out .= self::compileColumnsBlock($block);
        }

        $out .= "</div>\n";
        if ($conditionOpen !== '') {
            $out .= "</section><!--pms-condition-end:{$safeId}-->\n";
        }

        return $out;
    }

    private static function compileTableBlock(array $block): string
    {
        $tableStyle = (string) ($block['tableStyle'] ?? 'grid');
        $tableClassName = (string) ($block['tableClassName'] ?? '');

        if ($tableClassName !== '') {
            $thStyle = 'padding: 4px 6px; border: 1px solid #718096;';
            $tdStyle = 'padding: 4px 6px; border: 1px solid #718096;';
        } elseif ($tableStyle === 'grid') {
            $thStyle = 'padding: 6px 8px; border-bottom: 2px solid #cbd5e1; border-right: 1px solid #cbd5e1;';
            $tdStyle = 'padding: 6px 8px; border-bottom: 1px solid #e2e8f0; border-right: 1px solid #e2e8f0;';
        } elseif ($tableStyle === 'horizontal') {
            $thStyle = 'padding: 6px 8px; border-bottom: 2px solid #cbd5e1;';
            $tdStyle = 'padding: 6px 8px; border-bottom: 1px solid #e2e8f0;';
        } else {
            $thStyle = 'padding: 6px 8px; border: none;';
            $tdStyle = 'padding: 6px 8px; border: none;';
        }

        $columns = array_values(array_filter(is_array($block['columns'] ?? null) ? $block['columns'] : [], 'is_array'));
        $dataSource = (string) ($block['dataSource'] ?? 'rows');
        $tableClassAttr = $tableClassName !== '' ? " class=\"{$tableClassName}\"" : '';

        $hasColWidths = false;
        $hasConditionalCols = false;
        foreach ($columns as $col) {
            if (! empty($col['width'])) {
                $hasColWidths = true;
            }
            if (! empty($col['visibleWhen'])) {
                $hasConditionalCols = true;
            }
        }
        $tableLayoutCss = $hasColWidths ? ' table-layout: fixed;' : '';
        $out = "  <table{$tableClassAttr} style=\"width: 100%; border-collapse: collapse; border: none;{$tableLayoutCss}\">\n";

        if ($hasColWidths) {
            $out .= '    <colgroup>';
            foreach ($columns as $col) {
                $colAttrs = self::columnRuntimeAttributes($columns, (string) ($col['id'] ?? ''));
                $width = (string) ($col['width'] ?? 'auto');
                $out .= "<col{$colAttrs} style=\"width: {$width};\">";
            }
            $out .= "</colgroup>\n";
        }

        $out .= "    <thead>\n";
        $topHeader = is_array($block['topHeader'] ?? null) ? $block['topHeader'] : [];
        $hasTwoTier = ($block['hasTwoTierHeader'] ?? false) === true && $topHeader !== [];
        $coveredByTopHeader = [];
        if ($hasTwoTier) {
            $out .= "      <tr class=\"pms-top-header-row\">\n";
            $colCursor = 0;
            foreach ($topHeader as $cell) {
                $topStyle = self::mergeConfiguredStyles(
                    ['textAlign' => $cell['align'] ?? 'center', 'fontWeight' => 'bold'],
                    is_array($cell['style'] ?? null) ? $cell['style'] : []
                );
                $colspan = max(1, (int) ($cell['colspan'] ?? 1));
                $rowspan = max(1, (int) ($cell['rowspan'] ?? 1));
                $rowspanAttr = $rowspan > 1 ? " rowspan=\"{$rowspan}\"" : '';
                if ($rowspan > 1) {
                    for ($k = 0; $k < $colspan; $k++) {
                        $coveredByTopHeader[$colCursor + $k] = true;
                    }
                }
                $spanAttr = '';
                if ($hasConditionalCols) {
                    $coveredIds = [];
                    if (! empty($cell['columnIds']) && is_array($cell['columnIds'])) {
                        $coveredIds = array_values(array_filter(array_map(static fn ($id): string => trim((string) $id), $cell['columnIds'])));
                    } else {
                        foreach (array_slice($columns, $colCursor, $colspan) as $coveredCol) {
                            $cid = trim((string) ($coveredCol['id'] ?? ''));
                            if ($cid !== '') {
                                $coveredIds[] = $cid;
                            }
                        }
                    }
                    if ($coveredIds !== []) {
                        $spanAttr = ' data-pms-span-columns="' . implode(',', $coveredIds) . '"';
                    }
                }
                $topClass = trim((string) ($cell['className'] ?? ''));
                $topClassAttr = $topClass !== '' ? " class=\"{$topClass}\"" : '';
                $colCursor += $colspan;
                $content = self::contentForTextStyle((string) ($cell['content'] ?? $cell['label'] ?? ''), $topStyle);
                $out .= "        <th{$topClassAttr}{$spanAttr} colspan=\"{$colspan}\"{$rowspanAttr} style=\"{$thStyle} " . self::styleObjectToCss($topStyle, true) . "\">{$content}</th>\n";
            }
            $out .= "      </tr>\n";
        }

        if (! $hasTwoTier || count($coveredByTopHeader) < count($columns)) {
            $out .= "      <tr>\n";
            foreach ($columns as $colIdx => $col) {
                if ($hasTwoTier && isset($coveredByTopHeader[$colIdx])) {
                    continue;
                }
                $baseHeaderStyle = ! empty($col['align'])
                    ? ['textAlign' => $col['align'], 'fontWeight' => 'bold']
                    : ((! empty($col['headerClassName']) || $tableClassName !== '') ? ['fontWeight' => 'bold'] : ['textAlign' => 'left', 'fontWeight' => 'bold']);
                $headerStyle = self::mergeConfiguredStyles(
                    $baseHeaderStyle,
                    is_array($col['headerStyle'] ?? null) ? $col['headerStyle'] : []
                );
                $colAttrs = self::columnRuntimeAttributes($columns, (string) ($col['id'] ?? ''));
                $headerClass = trim((string) ($col['headerClassName'] ?? ''));
                $headerClassAttr = $headerClass !== '' ? " class=\"{$headerClass}\"" : '';
                $width = (string) ($col['width'] ?? 'auto');
                $content = self::contentForTextStyle((string) ($col['header'] ?? ''), $headerStyle);
                $out .= "        <th{$colAttrs}{$headerClassAttr} style=\"{$thStyle} width: {$width}; " . self::styleObjectToCss($headerStyle, true) . "\">{$content}</th>\n";
            }
            $out .= "      </tr>\n";
        }

        if (! $hasTwoTier && $topHeader !== []) {
            $out .= "      <tr class=\"index-row\">\n";
            foreach ($topHeader as $cell) {
                $colAttrs = self::columnRuntimeAttributes($columns, (string) ($cell['columnId'] ?? ''));
                $align = (string) ($cell['align'] ?? 'center');
                $out .= "        <th{$colAttrs} style=\"{$thStyle} text-align: {$align}; font-weight: bold;\">" . (string) ($cell['content'] ?? '') . "</th>\n";
            }
            $out .= "      </tr>\n";
        }
        $out .= "    </thead>\n";

        $groups = self::normalizeTableGroups($block);
        $customRows = array_values(array_filter(is_array($block['customRows'] ?? null) ? $block['customRows'] : [], 'is_array'));
        $groupCustomRows = array_values(array_filter($customRows, static fn (array $r): bool => ($r['scope'] ?? '') === 'group'));
        $detailCustomRows = array_values(array_filter($customRows, static fn (array $r): bool => ($r['scope'] ?? '') === 'detail'));
        $detailListRows = array_values(array_filter($customRows, static fn (array $r): bool => ($r['scope'] ?? '') === 'detail-list'));
        $tableCustomRows = array_values(array_filter($customRows, static fn (array $r): bool => ! in_array($r['scope'] ?? '', ['group', 'detail', 'detail-list'], true)));

        if ($groups !== []) {
            $firstField = (string) $groups[0]['field'];
            $tbodyEnabledBy = ! empty($block['groupEnabledBy']) ? ' data-group-enabled-by="' . $block['groupEnabledBy'] . '"' : '';
            $tbodyExtraAttrs = self::renderDataAttrs($block['tbodyDataAttrs'] ?? null);
            $out .= "    <tbody class=\"pms-grouped-rows\" data-source=\"{$dataSource}\" data-group-configured=\"1\" data-group-by=\"{$firstField}\"{$tbodyEnabledBy}{$tbodyExtraAttrs}>\n";
            foreach ($groups as $index => $group) {
                $enabledBy = ! empty($group['enabledBy']) ? ' data-group-enabled-by="' . $group['enabledBy'] . '"' : '';
                $groupClass = ! empty($group['className']) ? ' ' . $group['className'] : '';
                $sort = (string) ($group['sort'] ?? 'ASC');
                $field = (string) $group['field'];
                $skipEmptyAttr = ! empty($group['skipEmpty']) ? ' data-group-skip-empty="1"' : '';

                if (! empty($group['headerCells']) && is_array($group['headerCells'])) {
                    $cellsHtml = '';
                    foreach ($group['headerCells'] as $cell) {
                        $cellClass = ! empty($cell['className']) ? ' class="' . $cell['className'] . '"' : '';
                        $resolved = self::mergeConfiguredStyles(
                            ['textAlign' => $cell['align'] ?? 'left', 'fontWeight' => 'bold'],
                            self::customTableCellTextStyle($cell)
                        );
                        $autoColspan = ! empty($cell['autoColspan']) ? ' data-pms-auto-colspan="1"' : '';
                        $colspan = max(1, (int) ($cell['colspan'] ?? 1));
                        $extraAttrs = self::renderDataAttrs($cell['dataAttrs'] ?? null);
                        $content = self::contentForTextStyle(self::customCellContent($cell, $dataSource), $resolved);
                        $cellsHtml .= "<td{$autoColspan} colspan=\"{$colspan}\"{$cellClass}{$extraAttrs} style=\"{$tdStyle} " . self::styleObjectToCss($resolved, true) . "\">{$content}</td>";
                    }
                } else {
                    $colspan = max(1, count($columns));
                    $tdClass = ! empty($group['className']) ? ' class="' . $group['className'] . '"' : '';
                    $label = (string) ($group['label'] ?? "Nhóm: {{row.{$field}}}");
                    $cellsHtml = "<td data-pms-auto-colspan=\"1\" colspan=\"{$colspan}\"{$tdClass}>{$label}</td>";
                }

                $out .= "      <tr class=\"pms-group-header{$groupClass}\" data-group-level=\"{$index}\" data-group-field=\"{$field}\" data-group-sort=\"{$sort}\"{$enabledBy}{$skipEmptyAttr}>{$cellsHtml}</tr>\n";
            }
        } else {
            $out .= "    <tbody>\n";
        }

        if (($block['hideDetailRow'] ?? false) !== true) {
            $detailSourceAttr = $groups !== [] ? '' : " data-source=\"{$dataSource}\"";
            $detailRowClass = trim((string) ($block['detailRowClass'] ?? ''));
            $detailRowClassAttr = $detailRowClass !== '' ? "pms-detail-row {$detailRowClass}" : 'pms-detail-row';
            $detailRowExtra = self::renderDataAttrs($block['detailRowDataAttrs'] ?? null);
            $out .= "      <tr class=\"{$detailRowClassAttr}\"{$detailSourceAttr}{$detailRowExtra}>\n";
            foreach ($columns as $col) {
                $format = (string) ($col['format'] ?? '');
                $modifier = $format === 'number' ? '|number' : ($format === 'percent' ? '|percent' : '');
                $baseDetailStyle = ! empty($col['align'])
                    ? ['textAlign' => $col['align']]
                    : (! empty($col['className']) ? [] : ['textAlign' => 'left']);
                $detailStyle = self::mergeConfiguredStyles(
                    $baseDetailStyle,
                    is_array($col['cellStyle'] ?? null) ? $col['cellStyle'] : []
                );
                $colClass = ! empty($col['className']) ? ' class="' . $col['className'] . '"' : (($col['field'] ?? '') === 'CompanyCode' ? ' class="company-code"' : '');
                $colAttrs = self::columnRuntimeAttributes($columns, (string) ($col['id'] ?? ''));
                $valueTypeAttr = self::cellValueTypeAttribute($col, $format);
                $cellExtraAttrs = self::renderDataAttrs($col['dataAttrs'] ?? null);
                $val = (string) ($col['value'] ?? '');
                $cellExpr = $val !== '' ? "{{{$val}{$modifier}}}" : '';
                $out .= "        <td{$colAttrs}{$colClass}{$valueTypeAttr}{$cellExtraAttrs} style=\"{$tdStyle} " . self::styleObjectToCss($detailStyle, true) . "\">{$cellExpr}</td>\n";
            }
            $out .= "      </tr>\n";
        }

        foreach ($detailCustomRows as $row) {
            $out .= self::compileCustomRow($row, 'pms-detail-custom-row', '', $columns, $dataSource, $tdStyle);
        }
        foreach ($detailListRows as $row) {
            $listField = trim((string) ($row['listField'] ?? ''));
            if (! preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $listField)) {
                continue;
            }
            $listMode = in_array($row['listMode'] ?? '', ['header', 'footer'], true) ? $row['listMode'] : 'item';
            $out .= self::compileCustomRow($row, 'pms-detail-list-row', " data-list-field=\"{$listField}\" data-list-mode=\"{$listMode}\"", $columns, $dataSource, $tdStyle);
        }
        foreach ($groupCustomRows as $row) {
            $lvl = max(0, (int) ($row['level'] ?? 0));
            $out .= self::compileCustomRow($row, 'pms-group-custom-row', " data-group-level=\"{$lvl}\"", $columns, $dataSource, $tdStyle);
        }
        $hasOuterCustomRow = false;
        foreach ($groupCustomRows as $row) {
            if (max(0, (int) ($row['level'] ?? 0)) === 0) {
                $hasOuterCustomRow = true;
                break;
            }
        }
        if ($groups !== [] && ! empty($block['groupFooter']) && ! $hasOuterCustomRow) {
            $out .= '      <tr class="pms-group-footer">' . $block['groupFooter'] . "</tr>\n";
        }
        $out .= "    </tbody>\n";

        $extraFooterRows = [];
        if ($tableCustomRows === []) {
            if (! empty($block['summaryRow']['cells']) && is_array($block['summaryRow']['cells'])) {
                $extraFooterRows[] = $block['summaryRow'];
            } elseif (isset($block['summaryRow']) && is_array($block['summaryRow']) && array_is_list($block['summaryRow']) && $block['summaryRow'] !== []) {
                $extraFooterRows[] = ['cells' => $block['summaryRow']];
            }
            if (! empty($block['footer']['cells']) && is_array($block['footer']['cells'])) {
                $extraFooterRows[] = $block['footer'];
            } elseif (isset($block['footer']) && is_array($block['footer']) && array_is_list($block['footer'])) {
                foreach ($block['footer'] as $item) {
                    if (is_array($item) && ! empty($item['cells']) && is_array($item['cells'])) {
                        $extraFooterRows[] = $item;
                    }
                }
            }
        }
        $footerRows = $tableCustomRows !== [] ? $tableCustomRows : $extraFooterRows;
        if ($footerRows !== []) {
            $out .= "    <tfoot>\n";
            foreach ($footerRows as $row) {
                $out .= self::compileCustomRow($row, 'pms-custom-row', '', $columns, $dataSource, $tdStyle);
            }
            $out .= "    </tfoot>\n";
        }

        $out .= "  </table>\n";

        return $out;
    }

    private static function compileCustomRow(array $row, string $baseClass, string $extraAttrs, array $columns, string $dataSource, string $tdStyle): string
    {
        $rowClass = ! empty($row['className']) ? ' ' . $row['className'] : '';
        $visibleBy = ! empty($row['enabledBy']) ? ' data-visible-by="' . $row['enabledBy'] . '"' : '';
        $visibleMode = ! empty($row['enabledBy']) && ($row['visibleWhenMode'] ?? '') === 'falsy' ? ' data-visible-when="falsy"' : '';

        $out = "      <tr class=\"{$baseClass}{$rowClass}\"{$extraAttrs}{$visibleBy}{$visibleMode}>\n";
        foreach ($row['cells'] ?? [] as $cell) {
            if (! is_array($cell)) {
                continue;
            }
            $cellClass = ! empty($cell['className']) ? ' class="' . $cell['className'] . '"' : '';
            $baseCellStyle = ! empty($cell['align'])
                ? ['textAlign' => $cell['align'], 'fontWeight' => 'bold']
                : (! empty($cell['className']) ? ['fontWeight' => 'bold'] : ['textAlign' => 'left', 'fontWeight' => 'bold']);
            $resolved = self::mergeConfiguredStyles(
                $baseCellStyle,
                self::customTableCellTextStyle($cell)
            );
            $colAttrs = self::columnRuntimeAttributes($columns, (string) ($cell['columnId'] ?? ''));
            $colspan = max(1, (int) ($cell['colspan'] ?? 1));
            $format = (string) ($cell['format'] ?? '');
            $valueTypeAttr = self::cellValueTypeAttribute($cell, $format);
            $cellExtraAttrs = self::renderDataAttrs($cell['dataAttrs'] ?? null);
            $content = self::contentForTextStyle(self::customCellContent($cell, $dataSource), $resolved);
            $out .= "        <td{$colAttrs} colspan=\"{$colspan}\"{$cellClass}{$valueTypeAttr}{$cellExtraAttrs} style=\"{$tdStyle} " . self::styleObjectToCss($resolved, true) . "\">{$content}</td>\n";
        }

        return $out . "      </tr>\n";
    }

    private static function compileStaticTableBlock(array $block): string
    {
        $tableStyle = (string) ($block['tableStyle'] ?? 'grid');
        $tdStyle = 'padding: 6px 8px;';
        if ($tableStyle === 'grid') {
            $tdStyle .= ' border: 1px solid #cbd5e1;';
        } elseif ($tableStyle === 'horizontal') {
            $tdStyle .= ' border-bottom: 1px solid #cbd5e1; border-top: 1px solid #cbd5e1;';
        } else {
            $tdStyle .= ' border: none;';
        }

        $columns = is_array($block['columns'] ?? null) ? $block['columns'] : [];
        $hasColWidths = false;
        foreach ($columns as $col) {
            if (is_array($col) && ! empty($col['width'])) {
                $hasColWidths = true;
                break;
            }
        }
        $tableLayoutCss = $hasColWidths ? ' table-layout: fixed;' : '';
        $tableClassName = trim((string) ($block['tableClassName'] ?? ''));
        $tableClassAttr = $tableClassName !== '' ? " class=\"{$tableClassName}\"" : '';
        $out = "  <table{$tableClassAttr} style=\"width: 100%; border-collapse: collapse; border: none;{$tableLayoutCss}\">\n";
        if ($hasColWidths) {
            $out .= '    <colgroup>';
            foreach ($columns as $col) {
                $width = is_array($col) ? (string) ($col['width'] ?? 'auto') : 'auto';
                $out .= "<col style=\"width: {$width};\">";
            }
            $out .= "</colgroup>\n";
        }
        $out .= "    <tbody>\n";
        $rows = is_array($block['rows'] ?? null) ? array_values($block['rows']) : [];
        foreach ($rows as $rowIndex => $row) {
            if (! is_array($row)) {
                continue;
            }
            $rowStyleArr = is_array($row['style'] ?? null) ? $row['style'] : [];
            $rowClass = trim((string) ($row['className'] ?? ''));
            $rowClassAttr = $rowClass !== '' ? " class=\"{$rowClass}\"" : '';
            $out .= "      <tr{$rowClassAttr} style=\"" . self::styleObjectToCss($rowStyleArr, true) . "\">\n";
            foreach ($row['cells'] ?? [] as $colIdx => $cell) {
                if (! is_array($cell) || self::isStaticCellCovered($rows, $rowIndex, (int) $colIdx)) {
                    continue;
                }
                $colWidth = (string) ($columns[$colIdx]['width'] ?? 'auto');
                $resolved = self::mergeConfiguredStyles($rowStyleArr, is_array($cell['style'] ?? null) ? $cell['style'] : []);
                $cellCss = self::styleObjectToCss($resolved, true);
                $cellClass = trim((string) ($cell['className'] ?? ''));
                $cellClassAttr = $cellClass !== '' ? " class=\"{$cellClass}\"" : '';
                $cellExtraAttrs = self::renderDataAttrs($cell['dataAttrs'] ?? null);
                $content = self::contentForTextStyle((string) ($cell['content'] ?? ''), $resolved);
                $colspan = max(1, (int) ($cell['colspan'] ?? 1));
                $rowspan = max(1, (int) ($cell['rowspan'] ?? 1));
                $out .= "        <td colspan=\"{$colspan}\" rowspan=\"{$rowspan}\"{$cellClassAttr}{$cellExtraAttrs} style=\"{$tdStyle} width: {$colWidth}; {$cellCss}\">{$content}</td>\n";
            }
            $out .= "      </tr>\n";
        }

        return $out . "    </tbody>\n  </table>\n";
    }

    private static function compileColumnsBlock(array $block): string
    {
        $out = "  <table style=\"width: 100%; border: none; border-collapse: collapse; margin: 0; padding: 0;\">\n    <tr style=\"border: none;\">\n";
        foreach ($block['columns'] ?? [] as $col) {
            if (! is_array($col)) {
                continue;
            }
            $width = (string) ($col['width'] ?? '50%');
            $out .= "      <td style=\"width: {$width}; border: none; padding: 0; vertical-align: top;\">\n";
            foreach ($col['blocks'] ?? [] as $subBlock) {
                if (is_array($subBlock)) {
                    $out .= self::compileBlock($subBlock);
                }
            }
            $out .= "      </td>\n";
        }

        return $out . "    </tr>\n  </table>\n";
    }

    private static function customCellContent(array $cell, string $source): string
    {
        $format = (string) ($cell['format'] ?? '');
        $modifier = $format === 'number' ? '|number' : ($format === 'percent' ? '|percent' : '');
        $type = (string) ($cell['type'] ?? 'text');

        if ($type === 'binding') {
            return '{{' . ($cell['binding'] ?: 'summary.row_count') . $modifier . '}}';
        }
        if ($type === 'count') {
            return "{{aggregate.{$source}.count{$modifier}}}";
        }
        if ($type === 'sum') {
            $field = (string) ($cell['aggregateField'] ?? 'Total');

            return "{{aggregate.{$source}.sum.{$field}{$modifier}}}";
        }
        if ($type === 'distinct_count') {
            $field = (string) ($cell['aggregateField'] ?? 'BookingId');

            return "{{aggregate.{$source}.distinct_count.{$field}{$modifier}}}";
        }

        return (string) ($cell['content'] ?? '');
    }

    private static function columnRuntimeAttributes(array $columns, string $columnId): string
    {
        if ($columnId === '') {
            return '';
        }

        $column = null;
        foreach ($columns as $candidate) {
            if (($candidate['id'] ?? '') === $columnId) {
                $column = $candidate;
                break;
            }
        }
        if ($column === null) {
            return '';
        }

        $visibleAttrs = '';
        if (! empty($column['visibleWhen'])) {
            $mode = ($column['visibleWhenMode'] ?? 'truthy') === 'falsy' ? 'falsy' : 'truthy';
            $visibleAttrs = ' data-visible-by="' . $column['visibleWhen'] . "\" data-visible-when=\"{$mode}\"";
        }

        return " data-pms-column-id=\"{$columnId}\"{$visibleAttrs}";
    }

    private static function cellValueTypeAttribute(array $config, string $format): string
    {
        $explicit = (string) ($config['valueType'] ?? '');
        if ($explicit === 'text' || $explicit === 'string' || $explicit === 'number') {
            return " data-pms-value-type=\"{$explicit}\"";
        }

        return $format === 'number' ? ' data-pms-value-type="number"' : '';
    }

    private static function customTableCellTextStyle(array $cell): array
    {
        $style = is_array($cell['style'] ?? null) ? $cell['style'] : [];
        foreach (['fontSize', 'fontWeight', 'align' => 'textAlign'] as $from => $to) {
            $srcKey = is_int($from) ? $to : $from;
            if (! empty($cell[$srcKey]) && empty($style[$to])) {
                $style[$to] = $cell[$srcKey];
            }
        }

        return $style;
    }

    private static function resolveBlockStyles(array $block): array
    {
        $styles = is_array($block['style'] ?? null) ? $block['style'] : [];
        foreach (self::DIMENSION_PROPS as $prop) {
            if (isset($styles[$prop]) && $styles[$prop] !== '') {
                $styles[$prop] = self::normalizeCssDimension($styles[$prop]);
            }
        }

        if (! empty($styles['borderSide']) && $styles['borderSide'] !== 'all') {
            $side = (string) $styles['borderSide'];
            $cap = ucfirst($side);
            foreach (['Style', 'Width', 'Color'] as $suffix) {
                $key = 'border' . $suffix;
                if (isset($styles[$key])) {
                    $styles['border' . $cap . $suffix] = $styles[$key];
                    unset($styles[$key]);
                }
            }
            foreach (['top', 'bottom', 'left', 'right'] as $other) {
                if ($other !== $side) {
                    $styles['border' . ucfirst($other) . 'Style'] = 'none';
                }
            }
        }
        unset($styles['borderSide']);

        $ml = (string) ($styles['marginLeft'] ?? '');
        $mr = (string) ($styles['marginRight'] ?? '');
        $hasLeft = $ml !== '' && $ml !== '0px' && $ml !== '0' && $ml !== 'auto';
        $hasRight = $mr !== '' && $mr !== '0px' && $mr !== '0' && $mr !== 'auto';
        if (empty($styles['width']) || $styles['width'] === '100%') {
            if ($hasLeft && $hasRight) {
                $styles['width'] = "calc(100% - {$ml} - {$mr})";
            } elseif ($hasRight) {
                $styles['width'] = "calc(100% - {$mr})";
            } elseif ($hasLeft) {
                $styles['width'] = "calc(100% - {$ml})";
            }
        }
        $styles['boxSizing'] = 'border-box';
        if (self::isTruthyKeepTogetherFlag($block['keepTogether'] ?? null)) {
            if (empty($styles['pageBreakInside'])) {
                $styles['pageBreakInside'] = 'avoid';
            }
            if (empty($styles['breakInside'])) {
                $styles['breakInside'] = 'avoid';
            }
        }

        return $styles;
    }

    private static function shouldKeepTogether(array $block, array $compiledStyles): bool
    {
        if (self::isTruthyKeepTogetherFlag($block['keepTogether'] ?? null)) {
            return true;
        }

        $pageBreakInside = strtolower(trim((string) ($compiledStyles['pageBreakInside'] ?? '')));
        $breakInside = strtolower(trim((string) ($compiledStyles['breakInside'] ?? '')));

        return $pageBreakInside === 'avoid' || in_array($breakInside, ['avoid', 'avoid-page'], true);
    }

    private static function normalizeBlockVisibility(array $block): array
    {
        $condition = $block['visibleWhen'] ?? null;
        if (! $condition) {
            return ['visibleWhen' => '', 'visibleWhenMode' => 'truthy'];
        }
        if (is_string($condition)) {
            return [
                'visibleWhen' => $condition,
                'visibleWhenMode' => ($block['visibleWhenMode'] ?? 'truthy') === 'falsy' ? 'falsy' : 'truthy',
            ];
        }
        if (is_array($condition)) {
            $parameter = trim((string) ($condition['parameter'] ?? ''));
            $equals = $condition['equals'] ?? null;
            if ($parameter !== '' && in_array($equals, [true, false, 0, 1], true)) {
                return [
                    'visibleWhen' => str_starts_with($parameter, 'parameters.') ? $parameter : "parameters.{$parameter}",
                    'visibleWhenMode' => ($equals === false || $equals === 0) ? 'falsy' : 'truthy',
                ];
            }
        }

        return ['visibleWhen' => '', 'visibleWhenMode' => 'truthy'];
    }

    private static function isTruthyKeepTogetherFlag(mixed $flag): bool
    {
        if (is_bool($flag)) {
            return $flag;
        }
        if (is_int($flag) || is_float($flag)) {
            return (int) $flag !== 0;
        }
        if (is_string($flag)) {
            return in_array(strtolower(trim($flag)), ['1', 'true', 'yes', 'on'], true);
        }

        return false;
    }

    private static function normalizeCssDimension(mixed $value): string
    {
        $str = trim((string) $value);
        if ($str === '') {
            return '';
        }

        return preg_match('/^-?\d+(?:\.\d+)?$/', $str) ? "{$str}px" : $str;
    }

    private static function mergeConfiguredStyles(array ...$styles): array
    {
        $result = [];
        foreach ($styles as $style) {
            foreach ($style as $key => $val) {
                if ($val !== null && $val !== '') {
                    $result[$key] = $val;
                }
            }
        }

        return $result;
    }

    private static function styleObjectToCss(array $style, bool $important): string
    {
        $parts = [];
        foreach ($style as $key => $val) {
            if ($val === null || $val === '') {
                continue;
            }
            $kebab = strtolower((string) preg_replace('/([A-Z])/', '-$1', (string) $key));
            $suffix = $important ? ' !important' : '';
            $parts[] = "{$kebab}: {$val}{$suffix};";
        }

        return implode(' ', $parts);
    }

    private static function contentForTextStyle(string $content, array $style): string
    {
        if (($style['fontWeight'] ?? '') === 'normal') {
            return (string) preg_replace('/<\/?(?:b|strong)\b[^>]*>/i', '', $content);
        }

        return $content;
    }

    private static function scopedBlockTextStyleCss(string $selector, array $style, array $overrides): string
    {
        $configured = [];
        foreach (self::BLOCK_TEXT_STYLE_KEYS as $key) {
            if (! empty($overrides[$key]) && isset($style[$key]) && $style[$key] !== '') {
                $configured[$key] = $style[$key];
            }
        }
        $css = self::styleObjectToCss($configured, true);

        return $css !== '' ? "{$selector}, {$selector} * { {$css} }" : '';
    }

    /**
     * Mirrors `TemplateEditorModal.vue::normalizeBlock` grouping fallback order:
     * `groups` -> `grouping` -> legacy `groupBy` / `subgroupBy` / `subsubgroupBy`.
     */
    private static function normalizeTableGroups(array $block): array
    {
        $legacyGroups = [];
        foreach ([
            ['field' => $block['groupBy'] ?? '', 'header' => $block['groupHeader'] ?? '', 'enabledBy' => $block['groupEnabledBy'] ?? ''],
            ['field' => $block['subgroupBy'] ?? '', 'header' => $block['subgroupHeader'] ?? ''],
            ['field' => $block['subsubgroupBy'] ?? '', 'header' => $block['subsubgroupHeader'] ?? ''],
        ] as $lg) {
            if (! empty($lg['field'])) {
                $legacyGroups[] = $lg;
            }
        }

        if (! empty($block['groups']) && is_array($block['groups'])) {
            $source = $block['groups'];
        } elseif (! empty($block['grouping']) && is_array($block['grouping'])) {
            $source = $block['grouping'];
        } else {
            $source = $legacyGroups;
        }

        $normalized = [];
        foreach ($source as $index => $group) {
            if (! is_array($group) || empty($group['field'])) {
                continue;
            }
            $parsed = self::parseGroupHeaderHtml((string) ($group['header'] ?? ''));
            $sort = strtoupper((string) ($group['sort'] ?? 'ASC'));
            if ($sort !== 'DESC' && ! ($sort === 'SOURCE' && ($block['allowSourceGroupOrder'] ?? false) === true)) {
                $sort = 'ASC';
            }
            $normalized[] = array_merge($group, [
                'id' => $group['id'] ?? 'group_' . ($index + 1),
                'field' => (string) $group['field'],
                'label' => $group['label'] ?? $parsed['content'] ?? ('Nhóm: {{row.' . $group['field'] . '}}'),
                'className' => $group['className'] ?? $parsed['className'] ?? '',
                'enabledBy' => (string) ($group['enabledBy'] ?? ''),
                'sort' => $sort,
            ]);
        }

        return $normalized;
    }

    private static function parseGroupHeaderHtml(string $header): array
    {
        if (trim($header) === '') {
            return ['className' => null, 'content' => null];
        }
        $className = null;
        if (preg_match('/class="([^"]+)"/i', $header, $m)) {
            $className = $m[1];
        }
        $content = trim((string) preg_replace('/^<td\b[^>]*>|<\/td>$/is', '', trim($header)));

        return ['className' => $className, 'content' => $content];
    }

    private static function isStaticCellCovered(array $rows, int $rowIndex, int $colIndex): bool
    {
        for ($r = 0; $r <= $rowIndex; $r++) {
            $cells = is_array($rows[$r]['cells'] ?? null) ? $rows[$r]['cells'] : [];
            foreach ($cells as $c => $cell) {
                if (! is_array($cell) || ($r === $rowIndex && (int) $c >= $colIndex)) {
                    continue;
                }
                $cSpan = max(1, (int) ($cell['colspan'] ?? 1));
                $rSpan = max(1, (int) ($cell['rowspan'] ?? 1));
                if ($r <= $rowIndex && $rowIndex < $r + $rSpan && (int) $c <= $colIndex && $colIndex < (int) $c + $cSpan) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function renderDataAttrs(mixed $attrs): string
    {
        if (! is_array($attrs) || $attrs === []) {
            return '';
        }
        $parts = [];
        foreach ($attrs as $name => $value) {
            $key = trim((string) $name);
            if ($key === '' || ! preg_match('/^[a-zA-Z][a-zA-Z0-9_-]*$/', $key)) {
                continue;
            }
            if ($value === false || $value === null) {
                continue;
            }
            if ($value === true) {
                $parts[] = $key;
            } else {
                $escaped = htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $parts[] = "{$key}=\"{$escaped}\"";
            }
        }

        return $parts !== [] ? ' ' . implode(' ', $parts) : '';
    }
}
