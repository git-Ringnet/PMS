<?php

namespace App\Services\Reports;

use App\Models\Template;
use App\Models\HotelSetting;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Color;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\MemoryDrawing;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Converts the already rendered report HTML to a printable XLSX worksheet.
 *
 * This deliberately consumes rendered HTML rather than report fields so the
 * exported workbook follows the same title, grouped rows, totals and static
 * tables that the Report Viewer displays.
 */
class ReportSpreadsheetExportService
{
    /** @var array<int, array{selector: string, declarations: array<string, string>, order: int}> */
    private array $cssRules = [];

    /** @var array<int, array<int, bool>> */
    private array $occupiedCells = [];

    /** @var \SplObjectStorage<DOMElement, array<int, array<string, string>>> */
    private \SplObjectStorage $directStyleCache;

    /** @var \SplObjectStorage<DOMElement, array<string, string>> */
    private \SplObjectStorage $computedStyleCache;

    /** @var \SplObjectStorage<DOMElement, int> */
    private \SplObjectStorage $elementPositionCache;

    /** @var \SplObjectStorage<DOMElement, array<int, string>> */
    private \SplObjectStorage $elementClassCache;

    private array $selectorPartsCache = [];

    private array $simpleSelectorCache = [];

    /** @var array<string, int> Style indexes belong only to the current workbook. */
    private array $cellStyleIndexes = [];

    private bool $numericCellsEnabled = false;

    private bool $enUsDecimalNumbers = false;

    public function download(Template $template, string $html, string $fileBase): StreamedResponse
    {
        $spreadsheet = $this->build($template, $html);

        return response()->streamDownload(function () use ($spreadsheet): void {
            (new Xlsx($spreadsheet))->save('php://output');
        }, $fileBase.'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public function build(Template $template, string $html): Spreadsheet
    {
        $document = $this->loadDocument($html);
        $this->directStyleCache = new \SplObjectStorage();
        $this->computedStyleCache = new \SplObjectStorage();
        $this->elementPositionCache = new \SplObjectStorage();
        $this->elementClassCache = new \SplObjectStorage();
        $this->selectorPartsCache = [];
        $this->simpleSelectorCache = [];
        $this->cellStyleIndexes = [];
        $this->cssRules = $this->parseCss($document);
        $this->occupiedCells = [];
        $numberFormatSource = (string) $template->css.$html;
        $this->enUsDecimalNumbers = str_contains($numberFormatSource, 'pms-number-format:en-us-decimal');
        $this->numericCellsEnabled = ! str_contains($numberFormatSource, 'pms-excel-numeric:off');

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle($this->sheetTitle($document, $template));
        $sheet->setShowGridlines(false);
        $sheet->setPrintGridlines(false);
        $this->applyPageSetup($sheet, $template);

        $columnCount = max(1, $this->maximumTableColumns($document));
        $this->applyPrimaryTableColumnWidths($sheet, $document, $columnCount);
        $row = 1;
        $body = $document->getElementsByTagName('body')->item(0);

        if ($body instanceof DOMElement) {
            $this->addVerticalSpacing($sheet, $this->computedStyleFor($body), 'padding-top', $row);
            foreach ($this->childElements($body) as $element) {
                $this->writeElement($sheet, $element, $row, $columnCount);
            }
        }

        if ($row === 1) {
            $sheet->setCellValue('A1', $template->name);
        }

        $lastColumn = Coordinate::stringFromColumnIndex($columnCount);
        $lastRow = max(1, $row - 1);
        $sheet->getPageSetup()->setPrintArea("A1:{$lastColumn}{$lastRow}");
        $sheet->getPageSetup()->setFitToWidth(1)->setFitToHeight(0);
        $sheet->getSheetView()->setZoomScale(100);

        return $spreadsheet;
    }

    private function loadDocument(string $html): DOMDocument
    {
        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);

        try {
            $loaded = $document->loadHTML(
                '<?xml encoding="UTF-8">'.$html,
                LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING
            );
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        if (! $loaded) {
            throw new \RuntimeException('Không thể đọc bố cục HTML của báo cáo để xuất Excel.');
        }

        return $document;
    }

    /** @return array<int, array{selector: string, declarations: array<string, string>, order: int}> */
    private function parseCss(DOMDocument $document): array
    {
        $rules = [];
        $order = 0;
        $css = '';
        foreach ($document->getElementsByTagName('style') as $style) {
            $css .= "\n".$style->textContent;
        }

        $css = preg_replace('~/\*.*?\*/~s', '', $css) ?? '';
        $css = preg_replace('~@media[^\{]*\{(?:[^{}]|\{[^{}]*\})*\}~s', '', $css) ?? '';
        preg_match_all('~([^{}@]+)\{([^{}]*)\}~s', $css, $matches, PREG_SET_ORDER);

        foreach ($matches as $match) {
            $declarations = $this->parseDeclarations($match[2]);
            if ($declarations === []) {
                continue;
            }
            foreach (explode(',', $match[1]) as $selector) {
                $selector = trim($selector);
                if ($selector === '') {
                    continue;
                }
                $rules[] = ['selector' => $selector, 'declarations' => $declarations, 'order' => $order++];
            }
        }

        return $rules;
    }

    /** @return array<string, string> */
    private function parseDeclarations(string $declarations): array
    {
        $result = [];
        foreach (explode(';', $declarations) as $declaration) {
            [$name, $value] = array_pad(explode(':', $declaration, 2), 2, null);
            $name = strtolower(trim((string) $name));
            $value = trim((string) $value);
            if ($name === '' || $value === '') {
                continue;
            }
            $result[$name] = $value;
        }

        return $result;
    }

    private function maximumTableColumns(DOMDocument $document): int
    {
        $maximum = 1;
        foreach ($document->getElementsByTagName('table') as $table) {
            if ($table instanceof DOMElement) {
                $maximum = max($maximum, $this->tableColumnCount($table));
            }
        }

        return $maximum;
    }

    private function tableColumnCount(DOMElement $table): int
    {
        $maximum = 0;
        foreach ($this->tableRows($table) as $row) {
            $count = 0;
            foreach ($this->tableCells($row) as $cell) {
                $count += max(1, (int) $cell->getAttribute('colspan'));
            }
            $maximum = max($maximum, $count);
        }

        return $maximum;
    }

    private function writeElement(Worksheet $sheet, DOMElement $element, int &$row, int $columnCount, array $containerStyle = []): void
    {
        $tag = strtolower($element->tagName);
        if (in_array($tag, ['style', 'script', 'title', 'meta', 'head'], true)) {
            return;
        }
        if ($tag === 'table') {
            $this->writeTable($sheet, $element, $row, $columnCount, $containerStyle);

            return;
        }
        if ($tag === 'hr') {
            $this->writeDivider($sheet, $row, $columnCount, $containerStyle);

            return;
        }
        if ($this->isHotelHeaderContainer($element)) {
            $this->writeHotelHeader($sheet, $element, $row, $columnCount, $containerStyle);

            return;
        }
        if ($tag === 'img' || ($tag === 'svg' && str_contains($element->getAttribute('class'), 'total-revenue-pie'))) {
            $this->writeStandaloneVisual($sheet, $element, $row);

            return;
        }
        if (in_array($tag, ['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p'], true) || $this->isTextBlock($element)) {
            $this->writeTextBlock($sheet, $element, $row, $columnCount, $containerStyle);

            return;
        }
        if ($this->isDesignerBlockContainer($element)) {
            $blockStyle = array_replace($containerStyle, $this->styleFor($element));
            $this->addVerticalSpacing($sheet, $blockStyle, 'margin-top', $row);
            $this->addVerticalSpacing($sheet, $blockStyle, 'padding-top', $row);
            foreach ($this->childElements($element) as $child) {
                $this->writeElement($sheet, $child, $row, $columnCount, $blockStyle);
            }
            $this->addVerticalSpacing($sheet, $blockStyle, 'padding-bottom', $row);
            $this->addVerticalSpacing($sheet, $blockStyle, 'margin-bottom', $row);

            return;
        }
        foreach ($this->childElements($element) as $child) {
            $this->writeElement($sheet, $child, $row, $columnCount, $containerStyle);
        }
    }

    private function writeHotelHeader(Worksheet $sheet, DOMElement $header, int &$row, int $columnCount, array $containerStyle = []): void
    {
        $logoColumns = $this->hotelLogoColumnCount($sheet, $header, $columnCount);
        $logoEnd = Coordinate::stringFromColumnIndex($logoColumns);
        $infoStart = min($columnCount, $logoColumns + 1);
        $infoColumn = Coordinate::stringFromColumnIndex($infoStart);
        $lastColumn = Coordinate::stringFromColumnIndex($columnCount);
        $height = 2;

        if ($logoColumns > 1) {
            $sheet->mergeCells("A{$row}:{$logoEnd}".($row + $height - 1));
        }
        $this->writeLogo($sheet, $header, "A{$row}");

        $information = $this->firstByClass($header, 'hotel-information')
            ?? $this->firstByClass($header, 'srd-meta')
            ?? $this->firstByClass($header, 'tr-meta');
        $lines = [];
        if ($information instanceof DOMElement) {
            if (strtolower($information->tagName) === 'table') {
                foreach ($this->tableRows($information) as $tr) {
                    $line = $header->ownerDocument->createElement('div');
                    $parts = [];
                    foreach ($this->tableCells($tr) as $cell) {
                        $txt = $this->nodeText($cell);
                        if ($txt !== '') {
                            $parts[] = $txt;
                        }
                    }
                    if ($parts !== []) {
                        $line->appendChild($header->ownerDocument->createTextNode(implode(' ', $parts)));
                        $lines[] = $line;
                    }
                }
            } else {
                $lines = $this->childElements($information, 'div');
            }
        }
        $lineStyle = static fn (DOMElement $line): array => [];
        if ($lines === [] && $information instanceof DOMElement) {
            // `<b>Tên</b><br>Địa chỉ`: mỗi đoạn giữa các <br> là một dòng, dùng style của khối thông tin.
            $lines = $this->splitByLineBreaks($information);
            $informationStyle = $this->computedStyleFor($information);
            $lineStyle = static fn (DOMElement $line): array => $informationStyle;
        }
        if ($lines === []) {
            $lines = [$header];
        }
        $rightStyle = $information instanceof DOMElement && strtolower($information->tagName) === 'table'
            ? ['text-align' => 'right']
            : [];
        $height = max($height, count($lines));
        foreach ($lines as $index => $line) {
            $current = $row + $index;
            if ($infoStart < $columnCount) {
                $sheet->mergeCells("{$infoColumn}{$current}:{$lastColumn}{$current}");
            }
            $cell = "{$infoColumn}{$current}";
            $this->setNodeValue($sheet, $cell, $line);
            $style = $line->parentNode === null ? $lineStyle($line) : $this->computedStyleFor($line);
            $this->applyStyle($sheet, $cell, array_replace($rightStyle, $containerStyle, $style));
            $sheet->getRowDimension($current)->setRowHeight(16);
        }
        if ($logoColumns > 1 && $height > 2) {
            $sheet->unmergeCells("A{$row}:{$logoEnd}".($row + 1));
            $sheet->mergeCells("A{$row}:{$logoEnd}".($row + $height - 1));
        }

        $row += $height;
    }

    /** @return array<int, DOMElement> detached elements, one per non-empty line */
    private function splitByLineBreaks(DOMElement $element): array
    {
        $lines = [];
        $current = $element->ownerDocument->createElement('div');
        $flush = function () use (&$lines, &$current, $element): void {
            if ($this->nodeText($current) !== '') {
                $lines[] = $current;
            }
            $current = $element->ownerDocument->createElement('div');
        };
        foreach ($element->childNodes as $child) {
            if ($child instanceof DOMElement && strtolower($child->tagName) === 'br') {
                $flush();
                continue;
            }
            $current->appendChild($child->cloneNode(true));
        }
        $flush();

        return $lines;
    }

    private function hotelLogoColumnCount(Worksheet $sheet, DOMElement $header, int $columnCount): int
    {
        $grid = $this->computedStyleFor($header)['grid-template-columns'] ?? '';
        if (preg_match('/^\s*([\d.]+)px\b/', $grid, $matches)) {
            $targetWidth = (float) $matches[1] / 7;
            $width = 0.0;
            for ($column = 1; $column < $columnCount; ++$column) {
                $width += (float) $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($column))->getWidth();
                if ($width >= $targetWidth) {
                    return $column;
                }
            }
        }

        return min(max(1, (int) round($columnCount * 0.3)), max(1, $columnCount - 1));
    }

    private function writeLogo(Worksheet $sheet, DOMElement $header, string $cell): void
    {
        $image = $this->firstImage($header);
        if ($image instanceof DOMElement) {
            $this->writeImage($sheet, $image, $cell, $this->computedStyleFor($image));

            return;
        }
        $path = $this->configuredLogoPath();
        if ($path !== null && $this->addDrawing($sheet, $path, $cell, 52)) {
            return;
        }

        $sheet->setCellValue($cell, 'Logo');
        $sheet->getStyle($cell)->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
    }

    private function writeImage(Worksheet $sheet, DOMElement $image, string $cell, array $style = []): void
    {
        $source = (string) $image->getAttribute('src');
        $height = max(20, $this->pixels((string) ($style['height'] ?? $style['max-height'] ?? $style['min-height'] ?? '52px')) ?: 52);

        $binary = $this->decodeImageBinary($source);
        if ($binary !== null && $this->addMemoryDrawing($sheet, $binary, $cell, $height)) {
            return;
        }

        $path = $this->localImagePath($source) ?? $this->configuredLogoPath();
        if ($path === null) {
            return;
        }

        $this->addDrawing($sheet, $path, $cell, $height);
    }

    private function writeStandaloneVisual(Worksheet $sheet, DOMElement $element, int &$row): void
    {
        $tag = strtolower($element->tagName);
        $cell = "A{$row}";
        $height = 180;
        $drawn = false;

        if ($tag === 'svg') {
            $svg = $element->ownerDocument?->saveHTML($element) ?: '';
            $png = $svg !== '' ? TotalRevenuePieRasterizer::renderPieSvgToPng($svg) : null;
            if ($png !== null) {
                $drawn = $this->addMemoryDrawing($sheet, $png, $cell, $height);
            }
        } else {
            $source = (string) $element->getAttribute('src');
            $style = $this->computedStyleFor($element);
            $defaultHeight = str_contains($element->getAttribute('class'), 'total-revenue-pie') ? 180 : 52;
            $height = max(20, $this->pixels((string) ($element->getAttribute('height') ?: $style['height'] ?? $style['max-height'] ?? $defaultHeight)) ?: $defaultHeight);
            $binary = $this->decodeImageBinary($source);
            if ($binary !== null) {
                $drawn = $this->addMemoryDrawing($sheet, $binary, $cell, $height);
            } else {
                $path = $this->localImagePath($source);
                if ($path !== null) {
                    $drawn = $this->addDrawing($sheet, $path, $cell, $height);
                }
            }
        }

        if ($drawn) {
            $rowsNeeded = max(3, (int) ceil(($height * 0.75) / 15));
            for ($i = 0; $i < $rowsNeeded; ++$i) {
                $sheet->getRowDimension($row + $i)->setRowHeight(15);
            }
            $row += $rowsNeeded;
        }
    }

    private function decodeImageBinary(string $source): ?string
    {
        $trimmed = trim($source);
        if (preg_match('/^data:image\/svg\+xml;base64,([A-Za-z0-9+\/=\s]+)$/i', $trimmed, $matches)) {
            $svg = base64_decode(preg_replace('/\s+/', '', $matches[1]) ?? '', true);

            return is_string($svg) ? TotalRevenuePieRasterizer::renderPieSvgToPng($svg) : null;
        }
        if (preg_match('/^data:image\/(?:png|jpeg|jpg|gif);base64,([A-Za-z0-9+\/=\s]+)$/i', $trimmed, $matches)) {
            $binary = base64_decode(preg_replace('/\s+/', '', $matches[1]) ?? '', true);

            return is_string($binary) && $binary !== '' ? $binary : null;
        }

        return null;
    }

    private function addMemoryDrawing(Worksheet $sheet, string $binary, string $cell, float $height): bool
    {
        if (! function_exists('imagecreatefromstring')) {
            return false;
        }

        $resource = @imagecreatefromstring($binary);
        if ($resource === false) {
            return false;
        }

        try {
            @imagealphablending($resource, true);
            @imagesavealpha($resource, true);
            $drawing = new MemoryDrawing();
            $drawing->setImageResource($resource);
            $drawing->setRenderingFunction(MemoryDrawing::RENDERING_PNG);
            $drawing->setMimeType(MemoryDrawing::MIMETYPE_PNG);
            $drawing->setHeight((int) round($height));
            $drawing->setCoordinates($cell);
            $drawing->setWorksheet($sheet);

            return true;
        } catch (\Throwable $exception) {
            report($exception);
            @imagedestroy($resource);

            return false;
        }
    }

    private function isHotelHeaderContainer(DOMElement $element): bool
    {
        if ($this->hasClass($element, 'hotel-header')
            || $this->hasClass($element, 'report-header-grid')
            || $this->hasClass($element, 'srd-header')
            || $this->hasClass($element, 'tr-header')) {
            return true;
        }

        if (strtolower($element->tagName) !== 'div') {
            return false;
        }

        $children = $this->childElements($element);
        if (count($children) !== 2) {
            return false;
        }

        $hasLogo = $this->hasClass($children[0], 'hotel-logo') || $this->firstByClass($children[0], 'hotel-logo') !== null;
        $hasInfo = $this->hasClass($children[1], 'hotel-information')
            || $this->firstByClass($children[1], 'hotel-information') !== null
            || $this->hasClass($children[1], 'srd-meta')
            || $this->firstByClass($children[1], 'srd-meta') !== null
            || $this->hasClass($children[1], 'tr-meta')
            || $this->firstByClass($children[1], 'tr-meta') !== null;

        return $hasLogo && $hasInfo;
    }

    /**
     * An unreadable or unsupported logo (svg, webp, ...) must not abort the
     * whole layout export and drop the user back to the raw-column fallback.
     */
    private function addDrawing(Worksheet $sheet, string $path, string $cell, float $height): bool
    {
        try {
            $drawing = new Drawing();
            $drawing->setPath($path);
            $drawing->setHeight((int) round($height));
            $drawing->setCoordinates($cell);
            $drawing->setWorksheet($sheet);

            return true;
        } catch (\Throwable $exception) {
            report($exception);

            return false;
        }
    }

    private function firstImage(DOMElement $element): ?DOMElement
    {
        $images = $element->getElementsByTagName('img');
        $image = $images->item(0);

        return $image instanceof DOMElement ? $image : null;
    }

    /** @return array<string, string> */
    private function contentStyleForCell(DOMElement $cell, array $tableStyle): array
    {
        $style = array_replace($tableStyle, $this->computedStyleFor($cell));
        $current = $cell;
        while (($child = $this->firstChildElement($current)) instanceof DOMElement) {
            $current = $child;
            $style = array_replace($style, $this->styleFor($current));
            if (in_array(strtolower($current->tagName), ['p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6'], true)) {
                break;
            }
        }

        return $style;
    }

    private function firstChildElement(DOMElement $element): ?DOMElement
    {
        foreach ($element->childNodes as $child) {
            if ($child instanceof DOMElement) {
                return $child;
            }
        }

        return null;
    }

    private function isDesignerBlockContainer(DOMElement $element): bool
    {
        foreach (preg_split('/\s+/', trim($element->getAttribute('class'))) ?: [] as $class) {
            if (str_starts_with($class, 'pms-template-block-')) {
                return true;
            }
        }

        return false;
    }

    private function configuredLogoPath(): ?string
    {
        try {
            $source = HotelSetting::query()->value('logo_url') ?: HotelSetting::query()->value('logo');
        } catch (\Throwable) {
            return null;
        }

        return is_string($source) ? $this->localImagePath($source) : null;
    }

    private function localImagePath(string $source): ?string
    {
        $path = parse_url($source, PHP_URL_PATH) ?: $source;
        if (! is_string($path) || $path === '' || str_starts_with($path, 'data:')) {
            return null;
        }
        $candidate = public_path(ltrim(str_replace('\\', '/', $path), '/'));

        return is_file($candidate) ? $candidate : null;
    }

    private function writeDivider(Worksheet $sheet, int &$row, int $columnCount, array $containerStyle = []): void
    {
        $lastColumn = Coordinate::stringFromColumnIndex($columnCount);
        $range = "A{$row}:{$lastColumn}{$row}";
        $sheet->getStyle($range)->getBorders()->getBottom()
            ->setBorderStyle(Border::BORDER_THIN)
            ->setColor(new Color($this->rgb($containerStyle['border-top-color'] ?? null) ?? Color::COLOR_BLACK));
        $sheet->getRowDimension($row)->setRowHeight(5);
        ++$row;
    }

    private function writeTextBlock(Worksheet $sheet, DOMElement $element, int &$row, int $columnCount, array $containerStyle = []): void
    {
        $text = $this->nodeText($element);
        if ($text === '') {
            return;
        }
        $lastColumn = Coordinate::stringFromColumnIndex($columnCount);
        $style = array_replace($containerStyle, $this->computedStyleFor($element));
        $tag = strtolower($element->tagName);
        if ($tag === 'h1') {
            $style = array_replace(['font-size' => '20px', 'font-weight' => '700', 'text-align' => 'center'], $style);
        } elseif ($tag === 'h2') {
            $style = array_replace(['font-size' => '15px', 'font-weight' => '700', 'text-align' => 'center'], $style);
        }
        if ($containerStyle === []) {
            $this->addVerticalSpacing($sheet, $style, 'margin-top', $row);
            $this->addVerticalSpacing($sheet, $style, 'padding-top', $row);
        }
        $cell = "A{$row}";
        if ($columnCount > 1) {
            $sheet->mergeCells("{$cell}:{$lastColumn}{$row}");
        }
        $this->setNodeValue($sheet, $cell, $element);
        $this->applyStyle($sheet, $cell, $style);
        $sheet->getRowDimension($row)->setRowHeight($this->specifiedRowHeight($this->textRowHeight($text, $style), $style));
        ++$row;
        if ($containerStyle === []) {
            $this->addVerticalSpacing($sheet, $style, 'padding-bottom', $row);
            $this->addVerticalSpacing($sheet, $style, 'margin-bottom', $row);
        }
    }

    private function writeTable(Worksheet $sheet, DOMElement $table, int &$row, int $columnCount, array $containerStyle = []): void
    {
        $rows = $this->tableRows($table);
        if ($rows === []) {
            return;
        }
        $tableColumns = max(1, $this->tableColumnCount($table));
        $tableStyle = array_replace($containerStyle, $this->computedStyleFor($table));
        [$tableStart, $tableEnd] = $this->tableGridBounds($sheet, $table, $columnCount);
        $tableGridColumns = $tableEnd - $tableStart + 1;
        if ($containerStyle === []) {
            $this->addVerticalSpacing($sheet, $tableStyle, 'margin-top', $row);
            $this->addVerticalSpacing($sheet, $tableStyle, 'padding-top', $row);
        }
        $columnWidths = $this->tableColumnWidths($table, $tableColumns);

        foreach ($rows as $tr) {
            $logicalColumn = 1;
            $rowHeight = 14.5;
            foreach ($this->tableCells($tr) as $cellElement) {
                $column = $tableStart + $this->gridColumnStartForWidths($logicalColumn, $columnWidths, $tableGridColumns) - 1;
                while (($this->occupiedCells[$row][$column] ?? false) === true) {
                    ++$logicalColumn;
                    $column = $tableStart + $this->gridColumnStartForWidths($logicalColumn, $columnWidths, $tableGridColumns) - 1;
                }
                $colspan = max(1, (int) ($cellElement->getAttribute('colspan') ?: 1));
                $rowspan = max(1, (int) ($cellElement->getAttribute('rowspan') ?: 1));
                $endColumn = $tableStart + $this->gridColumnEndForWidths($logicalColumn + $colspan - 1, $columnWidths, $tableGridColumns) - 1;
                $startCoordinate = Coordinate::stringFromColumnIndex($column).$row;
                $endCoordinate = Coordinate::stringFromColumnIndex($endColumn).($row + $rowspan - 1);
                $range = $startCoordinate.':'.$endCoordinate;
                $cellStyle = $this->contentStyleForCell($cellElement, $tableStyle);
                $text = $this->nodeText($cellElement);
                $image = $this->firstImage($cellElement);
                if ($image instanceof DOMElement) {
                    $this->writeImage($sheet, $image, $startCoordinate, $cellStyle);
                } else {
                    $this->setNodeValue($sheet, $startCoordinate, $cellElement);
                }
                if ($rowspan > 1 || $endColumn > $column) {
                    $sheet->mergeCells($range);
                    for ($coveredRow = $row; $coveredRow < $row + $rowspan; ++$coveredRow) {
                        for ($coveredColumn = $column; $coveredColumn <= $endColumn; ++$coveredColumn) {
                            if ($coveredRow !== $row || $coveredColumn !== $column) {
                                $this->occupiedCells[$coveredRow][$coveredColumn] = true;
                            }
                        }
                    }
                }
                if (strtolower($cellElement->tagName) === 'th') {
                    $cellStyle['font-weight'] = '700';
                }
                $this->applyStyle($sheet, $range, $cellStyle);
                $rowHeight = max($rowHeight, $this->specifiedRowHeight($this->tableTextRowHeight($sheet, $text, $cellStyle, $column, $endColumn), $cellStyle));
                $logicalColumn += $colspan;
            }
            $sheet->getRowDimension($row)->setRowHeight($rowHeight);
            ++$row;
        }
        if ($containerStyle === []) {
            $this->addVerticalSpacing($sheet, $tableStyle, 'padding-bottom', $row);
            $this->addVerticalSpacing($sheet, $tableStyle, 'margin-bottom', $row);
        }
    }

    /** @return array{int, int} */
    private function tableGridBounds(Worksheet $sheet, DOMElement $table, int $gridColumnCount): array
    {
        $width = $this->computedStyleFor($table)['width'] ?? '100%';
        if (! is_string($width) || ! preg_match('/^\s*([\d.]+)%\s*$/', $width, $matches) || (float) $matches[1] >= 99.5) {
            return [1, $gridColumnCount];
        }

        $widths = [0 => 0.0];
        for ($column = 1; $column <= $gridColumnCount; ++$column) {
            $widths[$column] = (float) $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($column))->getWidth();
        }
        $prefix = [0 => 0.0];
        for ($column = 1; $column <= $gridColumnCount; ++$column) {
            $prefix[$column] = $prefix[$column - 1] + $widths[$column];
        }
        $total = $prefix[$gridColumnCount];
        $target = $total * ((float) $matches[1] / 100);
        $best = [1, $gridColumnCount, INF];
        for ($start = 1; $start <= $gridColumnCount; ++$start) {
            $current = 0.0;
            for ($end = $start; $end <= $gridColumnCount; ++$end) {
                $current += $widths[$end];
                $centerOffset = abs(($prefix[$start - 1] + ($current / 2)) - ($total / 2));
                $score = abs($current - $target) + ($centerOffset * 0.2);
                if ($score < $best[2]) {
                    $best = [$start, $end, $score];
                }
            }
        }

        return [$best[0], $best[1]];
    }

    private function applyPrimaryTableColumnWidths(Worksheet $sheet, DOMDocument $document, int $gridColumnCount): void
    {
        $primaryTable = null;
        $primaryColumnCount = 0;
        foreach ($document->getElementsByTagName('table') as $table) {
            if (! $table instanceof DOMElement) {
                continue;
            }
            $tableColumns = $this->tableColumnCount($table);
            if ($tableColumns > $primaryColumnCount) {
                $primaryTable = $table;
                $primaryColumnCount = $tableColumns;
            }
        }
        if (! $primaryTable instanceof DOMElement) {
            return;
        }

        $widths = $this->tableColumnWidths($primaryTable, $primaryColumnCount);
        if (array_filter($widths, static fn ($width): bool => $width !== null) === []) {
            foreach ($this->tableRows($primaryTable) as $tr) {
                $column = 1;
                foreach ($this->tableCells($tr) as $cell) {
                    $span = max(1, (int) ($cell->getAttribute('colspan') ?: 1));
                    $style = $this->computedStyleFor($cell);
                    $width = $style['width'] ?? $cell->getAttribute('width');
                    if (is_string($width) && $width !== '') {
                        $widths[$column] ??= $width;
                    }
                    $column += $span;
                }
                if (array_filter($widths, static fn ($width): bool => $width !== null) !== []) {
                    break;
                }
            }
        }
        foreach ($widths as $index => $width) {
            $start = $this->gridColumnStart($index, $primaryColumnCount, $gridColumnCount);
            $end = $this->gridColumnEnd($index, $primaryColumnCount, $gridColumnCount);
            $widthPerGridColumn = $this->excelColumnWidth($width, $primaryColumnCount) / ($end - $start + 1);
            for ($gridColumn = $start; $gridColumn <= $end; ++$gridColumn) {
                $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($gridColumn))->setWidth($widthPerGridColumn);
            }
        }
    }

    /** @return array<int, string|null> */
    private function tableColumnWidths(DOMElement $table, int $columnCount): array
    {
        $widths = array_fill(1, $columnCount, null);
        $column = 1;
        foreach ($table->getElementsByTagName('col') as $col) {
            if (! $col instanceof DOMElement || $this->closestTable($col) !== $table) {
                continue;
            }
            $span = max(1, (int) ($col->getAttribute('span') ?: 1));
            $style = $this->computedStyleFor($col);
            $width = $style['width'] ?? $col->getAttribute('width');
            for ($offset = 0; $offset < $span && $column <= $columnCount; ++$offset, ++$column) {
                if (is_string($width) && $width !== '') {
                    $widths[$column] = $width;
                }
            }
        }

        if (array_filter($widths, static fn ($width): bool => $width !== null) !== []) {
            return $widths;
        }

        foreach ($this->tableRows($table) as $row) {
            $column = 1;
            foreach ($this->tableCells($row) as $cell) {
                $span = max(1, (int) ($cell->getAttribute('colspan') ?: 1));
                $width = $this->computedStyleFor($cell)['width'] ?? $cell->getAttribute('width');
                if (is_string($width) && $width !== '') {
                    for ($offset = 0; $offset < $span && $column + $offset <= $columnCount; ++$offset) {
                        $widths[$column + $offset] = $span === 1 ? $width : $this->splitWidth($width, $span);
                    }
                }
                $column += $span;
            }
            if (array_filter($widths, static fn ($width): bool => $width !== null) !== []) {
                break;
            }
        }

        return $widths;
    }

    private function splitWidth(string $width, int $span): string
    {
        if (preg_match('/^\s*([\d.]+)%\s*$/', $width, $matches)) {
            return ((float) $matches[1] / max(1, $span)).'%';
        }

        if (preg_match('/^\s*([\d.]+)px\s*$/', $width, $matches)) {
            return ((float) $matches[1] / max(1, $span)).'px';
        }

        return $width;
    }

    private function gridColumnStart(int $logicalColumn, int $tableColumns, int $gridColumnCount): int
    {
        return max(1, (int) floor(($logicalColumn - 1) * $gridColumnCount / $tableColumns) + 1);
    }

    private function gridColumnEnd(int $logicalColumn, int $tableColumns, int $gridColumnCount): int
    {
        return min($gridColumnCount, max(1, (int) floor($logicalColumn * $gridColumnCount / $tableColumns)));
    }

    /** @param array<int, string|null> $widths */
    private function gridColumnStartForWidths(int $logicalColumn, array $widths, int $gridColumnCount): int
    {
        return $this->gridColumnBoundaryForWidths($logicalColumn - 1, $widths, $gridColumnCount) + 1;
    }

    /** @param array<int, string|null> $widths */
    private function gridColumnEndForWidths(int $logicalColumn, array $widths, int $gridColumnCount): int
    {
        return max(1, $this->gridColumnBoundaryForWidths($logicalColumn, $widths, $gridColumnCount));
    }

    /** @param array<int, string|null> $widths */
    private function gridColumnBoundaryForWidths(int $logicalBoundary, array $widths, int $gridColumnCount): int
    {
        $columnCount = count($widths);
        if ($logicalBoundary <= 0) {
            return 0;
        }
        if ($logicalBoundary >= $columnCount) {
            return $gridColumnCount;
        }

        $weights = [];
        foreach ($widths as $width) {
            $weights[] = $this->widthWeight($width);
        }
        if (array_sum($weights) <= 0) {
            return (int) floor($logicalBoundary * $gridColumnCount / max(1, $columnCount));
        }

        $target = array_sum(array_slice($weights, 0, $logicalBoundary)) / array_sum($weights);

        // Each logical table column must retain at least one Excel column.
        // Without these bounds, a narrow column can be rounded to the same
        // boundary as its neighbour, resulting in a zero-width range and an
        // artificially tall wrapped row.
        $minimum = $logicalBoundary;
        $maximum = $gridColumnCount - ($columnCount - $logicalBoundary);

        return min($maximum, max($minimum, (int) round($target * $gridColumnCount)));
    }

    private function widthWeight(?string $width): float
    {
        if ($width !== null && preg_match('/^\s*([\d.]+)%\s*$/', $width, $matches)) {
            return (float) $matches[1];
        }
        if ($width !== null && preg_match('/^\s*([\d.]+)px\s*$/', $width, $matches)) {
            return (float) $matches[1];
        }

        return 1.0;
    }

    private function excelColumnWidth(mixed $width, int $columnCount): float
    {
        if (is_string($width) && preg_match('/^([\d.]+)%$/', trim($width), $matches)) {
            return max(4.0, (float) $matches[1] * 1.15);
        }
        if (is_string($width) && preg_match('/^([\d.]+)px$/', trim($width), $matches)) {
            return max(4.0, (float) $matches[1] / 7.0);
        }
        if (is_numeric($width)) {
            return max(4.0, (float) $width);
        }

        return max(8.0, 110 / max(1, $columnCount));
    }

    /** @return array<int, DOMElement> */
    private function tableRows(DOMElement $table): array
    {
        $rows = [];
        foreach ($table->getElementsByTagName('tr') as $row) {
            if ($row instanceof DOMElement && $this->closestTable($row) === $table) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /** @return array<int, DOMElement> */
    private function tableCells(DOMElement $row): array
    {
        $cells = [];
        foreach ($this->childElements($row) as $child) {
            if (in_array(strtolower($child->tagName), ['td', 'th'], true)) {
                $cells[] = $child;
            }
        }

        return $cells;
    }

    private function closestTable(DOMElement $element): ?DOMElement
    {
        for ($node = $element->parentNode; $node instanceof DOMElement; $node = $node->parentNode) {
            if (strtolower($node->tagName) === 'table') {
                return $node;
            }
        }

        return null;
    }

    private function applyPageSetup(Worksheet $sheet, Template $template): void
    {
        $sheet->getPageSetup()
            ->setOrientation($template->page_orientation === 'landscape' ? PageSetup::ORIENTATION_LANDSCAPE : PageSetup::ORIENTATION_PORTRAIT)
            ->setPaperSize(match (strtoupper((string) $template->page_size)) {
                'A3' => PageSetup::PAPERSIZE_A3,
                'A5' => PageSetup::PAPERSIZE_A5,
                'LETTER' => PageSetup::PAPERSIZE_LETTER,
                'LEGAL' => PageSetup::PAPERSIZE_LEGAL,
                default => PageSetup::PAPERSIZE_A4,
            });
        $sheet->getPageMargins()
            ->setTop(($template->margin_top ?? 10) / 25.4)
            ->setBottom(($template->margin_bottom ?? 10) / 25.4)
            ->setLeft(($template->margin_left ?? 10) / 25.4)
            ->setRight(($template->margin_right ?? 10) / 25.4);
    }

    /** @return array<string, string> */
    private function styleFor(DOMElement $element, bool $includeInline = true): array
    {
        $cacheKey = (int) $includeInline;
        $cached = $this->directStyleCache[$element] ?? [];
        if (array_key_exists($cacheKey, $cached)) {
            return $cached[$cacheKey];
        }
        $style = [];
        $important = [];
        $apply = static function (string $name, string $value) use (&$style, &$important): void {
            $isImportant = preg_match('/\s*!important\s*$/i', $value) === 1;
            if (($important[$name] ?? false) && ! $isImportant) {
                return;
            }
            $style[$name] = trim(preg_replace('/\s*!important\s*$/i', '', $value) ?? $value);
            $important[$name] = $isImportant;
        };
        foreach ($this->cssRules as $rule) {
            if ($this->matchesSelector($element, $rule['selector'])) {
                foreach ($rule['declarations'] as $name => $value) {
                    $apply($name, $value);
                    if ($name === 'background') {
                        $apply('background-color', $value);
                    }
                }
            }
        }
        if ($includeInline) {
            foreach ($this->parseDeclarations($element->getAttribute('style')) as $name => $value) {
                $apply($name, $value);
                if ($name === 'background') {
                    $apply('background-color', $value);
                }
            }
        }

        $cached[$cacheKey] = $style;
        $this->directStyleCache[$element] = $cached;

        return $style;
    }

    /**
     * CSS font and text properties are inherited by descendants in the report
     * viewer. Recreate that limited inheritance without leaking layout rules
     * such as a parent's margin, border or background into a child cell.
     *
     * @return array<string, string>
     */
    private function computedStyleFor(DOMElement $element): array
    {
        if ($this->computedStyleCache->contains($element)) {
            return $this->computedStyleCache[$element];
        }
        $ancestors = [];
        for ($node = $element->parentNode; $node instanceof DOMElement; $node = $node->parentNode) {
            $ancestors[] = $node;
        }

        $style = [];
        $inheritable = array_flip([
            'color', 'font-family', 'font-size', 'font-style', 'font-weight',
            'line-height', 'text-align', 'vertical-align', 'white-space',
        ]);
        foreach (array_reverse($ancestors) as $ancestor) {
            $style = array_replace($style, array_intersect_key($this->styleFor($ancestor), $inheritable));
        }

        $style = array_replace($style, $this->styleFor($element));
        $this->computedStyleCache[$element] = $style;

        return $style;
    }

    private function matchesSelector(DOMElement $element, string $selector): bool
    {
        if (! array_key_exists($selector, $this->selectorPartsCache)) {
            $normalized = trim(preg_replace('/\s*>\s*/', ' ', $selector) ?? '');
            $this->selectorPartsCache[$selector] = $normalized === '' || str_contains($normalized, ':hover') || str_contains($normalized, ':focus')
                ? []
                : (preg_split('/\s+/', $normalized, -1, PREG_SPLIT_NO_EMPTY) ?: []);
        }
        $parts = $this->selectorPartsCache[$selector];
        if ($parts === []) {
            return false;
        }
        $current = $element;
        for ($index = count($parts) - 1; $index >= 0; --$index) {
            $part = $parts[$index];
            if ($index === count($parts) - 1) {
                if (! $this->matchesSimpleSelector($current, $part)) {
                    return false;
                }
                continue;
            }
            $matched = false;
            for ($node = $current->parentNode; $node instanceof DOMElement; $node = $node->parentNode) {
                if ($this->matchesSimpleSelector($node, $part)) {
                    $current = $node;
                    $matched = true;
                    break;
                }
            }
            if (! $matched) {
                return false;
            }
        }

        return true;
    }

    private function matchesSimpleSelector(DOMElement $element, string $selector): bool
    {
        if (! isset($this->simpleSelectorCache[$selector])) {
            $this->simpleSelectorCache[$selector] = $this->parseSimpleSelector($selector);
        }
        $parsed = $this->simpleSelectorCache[$selector];
        if ($parsed['any']) {
            return true;
        }
        if ($parsed['tag'] !== null && strtolower($element->tagName) !== $parsed['tag']) {
            return false;
        }
        if ($parsed['id'] !== null && $element->getAttribute('id') !== $parsed['id']) {
            return false;
        }
        if ($parsed['nth'] !== null && $this->elementPosition($element) !== $parsed['nth']) {
            return false;
        }
        if ($parsed['first'] && $this->elementPosition($element) !== 1) {
            return false;
        }
        foreach ($parsed['classes'] as $class) {
            if (! $this->hasClass($element, $class)) {
                return false;
            }
        }

        return true;
    }

    /** @return array{any: bool, nth: int|null, first: bool, id: string|null, tag: string|null, classes: array<int, string>} */
    private function parseSimpleSelector(string $selector): array
    {
        $selector = trim($selector);
        $any = $selector === '*' || $selector === '';
        $nth = null;
        if (preg_match('/:nth-child\((\d+)\)/', $selector, $matches)) {
            $nth = (int) $matches[1];
            $selector = str_replace($matches[0], '', $selector);
        }
        $first = str_contains($selector, ':first-child');
        $selector = str_replace(':first-child', '', $selector);
        $id = preg_match('/#([A-Za-z0-9_-]+)/', $selector, $matches) ? $matches[1] : null;
        $tag = preg_match('/^([A-Za-z][A-Za-z0-9_-]*)/', $selector, $matches) ? strtolower($matches[1]) : null;
        $classes = preg_match_all('/\.([A-Za-z0-9_-]+)/', $selector, $matches) ? $matches[1] : [];

        return compact('any', 'nth', 'first', 'id', 'tag', 'classes');
    }

    private function elementPosition(DOMElement $element): int
    {
        if ($this->elementPositionCache->contains($element)) {
            return $this->elementPositionCache[$element];
        }
        $position = 0;
        // The DOM is immutable during styling. Index the sibling list once;
        // rescanning it for each nth-child rule is quadratic for long reports.
        for ($node = $element->parentNode?->firstChild; $node !== null; $node = $node->nextSibling) {
            if ($node instanceof DOMElement) {
                $this->elementPositionCache[$node] = ++$position;
            }
        }

        return $this->elementPositionCache[$element] ?? 1;
    }

    private function applyStyle(Worksheet $sheet, string $range, array $style): void
    {
        $font = [];
        if (isset($style['font-family'])) {
            $font['name'] = trim(explode(',', $style['font-family'])[0], " '\"");
        }
        if (isset($style['font-size'])) {
            $font['size'] = $this->points($style['font-size'], 9);
        }
        if (isset($style['font-weight'])) {
            $font['bold'] = in_array(strtolower($style['font-weight']), ['bold', 'bolder', '600', '700', '800', '900'], true);
        }
        if (isset($style['font-style'])) {
            $font['italic'] = strtolower($style['font-style']) === 'italic';
        }
        if (isset($style['text-decoration'])) {
            $decoration = strtolower($style['text-decoration']);
            $font['underline'] = str_contains($decoration, 'underline') ? \PhpOffice\PhpSpreadsheet\Style\Font::UNDERLINE_SINGLE : \PhpOffice\PhpSpreadsheet\Style\Font::UNDERLINE_NONE;
            $font['strikethrough'] = str_contains($decoration, 'line-through');
        }
        if (($color = $this->rgb($style['color'] ?? null)) !== null) {
            $font['color'] = ['rgb' => $color];
        }
        $properties = ['font' => $font];
        if (($background = $this->rgb($style['background-color'] ?? $style['background'] ?? null)) !== null) {
            $properties['fill'] = ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $background]];
        }
        $properties['alignment'] = [
            'horizontal' => match (strtolower($style['text-align'] ?? 'left')) {
                'center' => Alignment::HORIZONTAL_CENTER,
                'right' => Alignment::HORIZONTAL_RIGHT,
                'justify' => Alignment::HORIZONTAL_JUSTIFY,
                default => Alignment::HORIZONTAL_LEFT,
            },
            'vertical' => match (strtolower($style['vertical-align'] ?? 'middle')) {
                'top' => Alignment::VERTICAL_TOP,
                'bottom' => Alignment::VERTICAL_BOTTOM,
                default => Alignment::VERTICAL_CENTER,
            },
            'wrapText' => ! in_array(strtolower($style['white-space'] ?? ''), ['nowrap', 'pre'], true),
        ];
        if (($style['text-align'] ?? 'left') === 'left') {
            $properties['alignment']['indent'] = $this->paddingIndent($style);
        }
        $borderMap = ['border' => 'allBorders', 'border-top' => 'top', 'border-right' => 'right', 'border-bottom' => 'bottom', 'border-left' => 'left'];
        foreach ($borderMap as $property => $target) {
            if (isset($style[$property]) && ($definition = $this->borderDefinition($style[$property])) !== null) {
                $properties['borders'][$target] = ['borderStyle' => $definition['style'], 'color' => ['argb' => $definition['color']]];
            }
        }
        foreach (['top', 'right', 'bottom', 'left'] as $side) {
            if (! isset($style["border-{$side}-style"])) {
                continue;
            }
            $definition = $this->borderDefinitionFromParts(
                $style["border-{$side}-style"],
                $style["border-{$side}-width"] ?? '1px',
                $style["border-{$side}-color"] ?? '#B7B7B7',
            );
            if ($definition !== null) {
                $properties['borders'][$side] = ['borderStyle' => $definition['style'], 'color' => ['argb' => $definition['color']]];
            }
        }
        // Reuse only an exact single-cell transition, including its existing
        // style (number format, borders, etc.). Merged/range edges are distinct.
        $coordinates = explode(':', $range);
        $singleCell = count($coordinates) === 1 || $coordinates[0] === $coordinates[1];
        $cell = $singleCell ? $sheet->getCell($coordinates[0]) : null;
        $cacheKey = $cell === null ? null : $cell->getXfIndex().':'.serialize($properties);
        if ($cacheKey !== null && isset($this->cellStyleIndexes[$cacheKey])) {
            $cell->setXfIndex($this->cellStyleIndexes[$cacheKey]);
            return;
        }

        // Apply one style array instead of cloning the cell style for every setter.
        $sheet->getStyle($range)->applyFromArray($properties);
        if ($cacheKey !== null) {
            $this->cellStyleIndexes[$cacheKey] = $cell->getXfIndex();
        }
    }

    /** @return array{style: string, color: string}|null */
    private function borderDefinition(string $value): ?array
    {
        if (str_contains(strtolower($value), 'none')) {
            return null;
        }
        $color = $this->rgb($value) ?? 'B7B7B7';
        $style = str_contains($value, '2px') || str_contains($value, '3px') ? Border::BORDER_MEDIUM : Border::BORDER_THIN;

        return ['style' => $style, 'color' => $color];
    }

    /** @return array{style: string, color: string}|null */
    private function borderDefinitionFromParts(string $style, string $width, string $color): ?array
    {
        if (in_array(strtolower(trim($style)), ['', 'none', 'hidden'], true)) {
            return null;
        }

        return [
            'style' => str_contains($width, '2px') || str_contains($width, '3px') || str_contains($width, '4px') ? Border::BORDER_MEDIUM : Border::BORDER_THIN,
            'color' => $this->rgb($color) ?? 'B7B7B7',
        ];
    }

    private function borderGetter(string $side): string
    {
        return 'get'.ucfirst($side);
    }

    private function points(string $value, float $fallback): float
    {
        if (preg_match('/([\d.]+)px/', $value, $matches)) {
            return max(1, (float) $matches[1] * 0.75);
        }
        if (preg_match('/([\d.]+)pt/', $value, $matches)) {
            return max(1, (float) $matches[1]);
        }
        if (is_numeric($value)) {
            return (float) $value;
        }

        return $fallback;
    }

    private function tableTextRowHeight(Worksheet $sheet, string $text, array $style, int $startColumn, int $endColumn): float
    {
        $width = 0.0;
        for ($column = $startColumn; $column <= $endColumn; ++$column) {
            $width += (float) $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($column))->getWidth();
        }

        return $this->textRowHeight($text, $style, $width);
    }

    private function textRowHeight(string $text, array $style, ?float $availableWidth = null): float
    {
        $fontSize = $this->points((string) ($style['font-size'] ?? '9px'), 9);
        $lines = max(1, substr_count($text, "\n") + 1);
        if ($availableWidth !== null && ! in_array(strtolower($style['white-space'] ?? ''), ['nowrap', 'pre'], true)) {
            $lines = 0;
            foreach (explode("\n", $text) as $line) {
                $length = function_exists('mb_strwidth') ? mb_strwidth($line, 'UTF-8') : strlen($line);
                $lines += max(1, (int) ceil($length / max(1.0, $availableWidth)));
            }
        }
        $padding = $this->lengthToPoints($this->boxSideValue((string) ($style['padding'] ?? ''), 'padding-top'))
            + $this->lengthToPoints($this->boxSideValue((string) ($style['padding'] ?? ''), 'padding-bottom'))
            + $this->lengthToPoints((string) ($style['padding-top'] ?? '0'))
            + $this->lengthToPoints((string) ($style['padding-bottom'] ?? '0'));
        $lineHeight = $this->lineHeightPoints($style, $fontSize);

        return max(14.5, $lineHeight * $lines + $padding);
    }

    private function paddingIndent(array $style): int
    {
        $padding = $this->pixels((string) ($style['padding-left'] ?? $style['padding'] ?? '0'))
            + $this->pixels((string) ($style['margin-left'] ?? '0'));

        return $padding >= 3 ? 1 : 0;
    }

    private function pixels(string $value): float
    {
        return preg_match('/([\d.]+)px/', $value, $matches) ? (float) $matches[1] : 0.0;
    }

    private function addVerticalSpacing(Worksheet $sheet, array $style, string $side, int &$row): void
    {
        $value = $style[$side] ?? $this->boxSideValue((string) ($style[str_starts_with($side, 'padding') ? 'padding' : 'margin'] ?? ''), $side);
        $points = $this->lengthToPoints((string) $value);
        if ($points > 0) {
            $sheet->getRowDimension($row)->setRowHeight($points);
            ++$row;
        }
    }

    private function boxSideValue(string $value, string $side): string
    {
        $parts = preg_split('/\s+/', trim($value), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($parts === []) {
            return '0';
        }
        $index = match ($side) {
            'margin-top', 'padding-top' => 0,
            'margin-right', 'padding-right' => count($parts) === 1 ? 0 : 1,
            'margin-bottom', 'padding-bottom' => count($parts) < 3 ? 0 : 2,
            default => count($parts) === 1 ? 0 : (count($parts) === 2 ? 1 : 3),
        };

        return $parts[$index] ?? '0';
    }

    private function lengthToPoints(string $value): float
    {
        if (preg_match('/([\d.]+)mm/', $value, $matches)) {
            return (float) $matches[1] * 2.83465;
        }
        if (preg_match('/([\d.]+)px/', $value, $matches)) {
            return (float) $matches[1] * 0.75;
        }
        if (preg_match('/([\d.]+)pt/', $value, $matches)) {
            return (float) $matches[1];
        }

        return 0.0;
    }

    private function lineHeightPoints(array $style, float $fontSize): float
    {
        $lineHeight = trim((string) ($style['line-height'] ?? ''));
        if ($lineHeight === '') {
            return $fontSize * 1.45;
        }
        if (is_numeric($lineHeight)) {
            return max($fontSize, $fontSize * (float) $lineHeight);
        }

        return max($fontSize, $this->lengthToPoints($lineHeight));
    }

    private function specifiedRowHeight(float $computedHeight, array $style): float
    {
        $height = max(
            $this->lengthToPoints((string) ($style['height'] ?? '0')),
            $this->lengthToPoints((string) ($style['min-height'] ?? '0')),
        );

        return max($computedHeight, $height);
    }

    private function rgb(?string $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }
        if (preg_match('/#([0-9a-f]{3}|[0-9a-f]{6})\b/i', $value, $matches)) {
            $hex = strtoupper($matches[1]);

            return strlen($hex) === 3 ? $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2] : $hex;
        }
        if (preg_match('/rgb\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)\s*\)/i', $value, $matches)) {
            return sprintf('%02X%02X%02X', $matches[1], $matches[2], $matches[3]);
        }
        $named = ['black' => '000000', 'white' => 'FFFFFF', 'red' => 'FF0000', 'green' => '008000', 'blue' => '0000FF', 'transparent' => null];

        return $named[strtolower(trim($value))] ?? null;
    }

    private function nodeText(DOMNode $node): string
    {
        $text = $this->nodeTextRecursive($node, $this->preservesLineBreaks($node));
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[ \t]+/', ' ', $text) ?? $text;
        $text = preg_replace('/ *\n */', "\n", $text) ?? $text;

        return trim($text);
    }

    /** Report notes use `white-space: pre-wrap`; keep their typed line breaks. */
    private function preservesLineBreaks(DOMNode $node): bool
    {
        $element = $node instanceof DOMElement ? $node : $node->parentNode;
        if (! $element instanceof DOMElement) {
            return false;
        }

        return in_array(strtolower(trim($this->computedStyleFor($element)['white-space'] ?? '')), ['pre', 'pre-wrap', 'pre-line', 'break-spaces'], true);
    }

    private function isBlockElement(?DOMNode $node): bool
    {
        return $node instanceof DOMElement
            && in_array(strtolower($node->tagName), ['div', 'p', 'li', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'section'], true);
    }

    private function collapseText(string $text, bool $preserveLineBreaks): string
    {
        if (! $preserveLineBreaks) {
            return preg_replace('/\s+/u', ' ', $text) ?? '';
        }

        return preg_replace('/[^\S\n]+/u', ' ', str_replace(["\r\n", "\r"], "\n", $text)) ?? '';
    }

    private function setNodeValue(Worksheet $sheet, string $cell, DOMNode $node): void
    {
        // A subtotal in a TH can explicitly declare its numeric binding. Keep
        // plain header labels (years, dates, room codes) as text.
        if ($this->numericCellsEnabled && $node instanceof DOMElement && (
            strtolower($node->tagName) === 'td'
            || (strtolower($node->tagName) === 'th'
                && in_array(strtolower(trim($node->getAttribute('data-pms-value-type'))), ['number', 'percent'], true))
        )) {
            $value = $this->numericCellValue($node);
            if ($value !== null) {
                [$number, $format] = $value;
                $sheet->setCellValueExplicit($cell, $number, DataType::TYPE_NUMERIC);
                $sheet->getStyle($cell)->getNumberFormat()->setFormatCode($format);

                return;
            }
        }

        if (! $this->hasInlineFormatting($node)) {
            $sheet->setCellValueExplicit($cell, $this->nodeText($node), DataType::TYPE_STRING);

            return;
        }

        $richText = new RichText();
        $this->appendRichText($richText, $node, false, false, $this->preservesLineBreaks($node));
        $this->trimRichText($richText);
        $sheet->setCellValue($cell, $richText);
    }

    /** @return array{float, string}|null */
    private function numericCellValue(DOMElement $node): ?array
    {
        $valueType = strtolower(trim($node->getAttribute('data-pms-value-type')));
        if (in_array($valueType, ['text', 'string'], true)
            || $node->hasAttribute('data-pms-booking')
            || $node->hasAttribute('data-pms-invoice')) {
            return null;
        }

        foreach ($node->getElementsByTagName('*') as $child) {
            if ($child->hasAttribute('data-pms-booking') || $child->hasAttribute('data-pms-invoice')) {
                return null;
            }
        }

        $text = $this->nodeText($node);
        if ($text === '') {
            return null;
        }

        // Support percentage strings (including centered / right-aligned / percent-typed cells).
        $percentText = $text;
        if (! $this->enUsDecimalNumbers
            && preg_match('/^-?(?:0|[1-9][0-9]*|[1-9][0-9]{0,2}(?:\.[0-9]{3})+),([0-9]{1,4})\s*%$/', $percentText)) {
            $percentText = str_replace(',', '.', str_replace('.', '', $percentText));
        }
        if (preg_match('/^(-?(?:0|[1-9][0-9]*|[1-9][0-9]{0,2}(?:,[0-9]{3})+)(?:\.([0-9]{1,4}))?)\s*%$/', $percentText, $pctMatches)) {
            $numPart = $pctMatches[1];
            $digits = preg_replace('/[^0-9]/', '', $numPart) ?? '';
            if (strlen($digits) > 15) {
                return null;
            }
            $decimals = strlen($pctMatches[2] ?? '');
            $val = (float) str_replace(',', '', $numPart) / 100.0;
            if ($val == 0.0) {
                $val = 0.0;
            }
            $format = $decimals > 0 ? '0.'.str_repeat('0', $decimals).'%' : '0%';

            return [$val, $format];
        }

        $style = $this->computedStyleFor($node);
        $textAlign = strtolower(trim($style['text-align'] ?? ''));

        $normalized = $text;
        // Older report HTML uses dots for thousands and commas for decimals.
        $isLegacyDotFormatted = ! $this->enUsDecimalNumbers
            && preg_match('/^-?[1-9][0-9]{0,2}(?:\.[0-9]{3})+(?:,[0-9]+)?$/', $normalized) === 1;
        if ($isLegacyDotFormatted) {
            $normalized = str_replace(',', '.', str_replace('.', '', $normalized));
        }

        $isExplicitOrRight = $valueType === 'number' || $textAlign === 'right';
        $isFormattedNumber = $isLegacyDotFormatted
            || preg_match('/^-?[1-9][0-9]{0,2}(?:,[0-9]{3})+(?:\.[0-9]+)?$/', $text) === 1
            || preg_match('/^-?(?:0|[1-9][0-9]*)\.[0-9]+$/', $text) === 1;

        if (! $isExplicitOrRight && ! $isFormattedNumber) {
            return null;
        }

        if (! preg_match('/^-?(?:0|[1-9][0-9]*|[1-9][0-9]{0,2}(?:,[0-9]{3})+)(?:\.([0-9]+))?$/', $normalized, $matches)) {
            return null;
        }

        $digits = preg_replace('/[^0-9]/', '', $normalized) ?? '';
        if (strlen($digits) > 15) {
            return null;
        }

        $decimals = strlen($matches[1] ?? '');
        if ($decimals > 8) {
            return null;
        }

        $val = (float) str_replace(',', '', $normalized);
        if ($val == 0.0) {
            $val = 0.0;
        }

        return [$val, '#,##0'.($decimals > 0 ? '.'.str_repeat('0', $decimals) : '')];
    }

    /** Drops whitespace runs left at the edges by template indentation. */
    private function trimRichText(RichText $richText): void
    {
        $elements = $richText->getRichTextElements();
        while ($elements !== [] && trim($elements[0]->getText()) === '') {
            array_shift($elements);
        }
        while ($elements !== [] && trim($elements[count($elements) - 1]->getText()) === '') {
            array_pop($elements);
        }
        if ($elements !== []) {
            $elements[0]->setText(ltrim($elements[0]->getText()));
            $elements[count($elements) - 1]->setText(rtrim($elements[count($elements) - 1]->getText()));
        }
        $richText->setRichTextElements($elements);
    }

    private function appendRichText(RichText $richText, DOMNode $node, bool $bold = false, bool $italic = false, bool $preserveLineBreaks = false): void
    {
        if ($node->nodeType === XML_TEXT_NODE) {
            $text = $this->collapseText($node->nodeValue ?? '', $preserveLineBreaks);
            if ($text !== '') {
                $run = $richText->createTextRun($text);
                $run->getFont()->setBold($bold)->setItalic($italic);
            }

            return;
        }
        if ($node instanceof DOMElement && strtolower($node->tagName) === 'br') {
            $richText->createText("\n");

            return;
        }
        $tag = $node instanceof DOMElement ? strtolower($node->tagName) : '';
        $bold = $bold || in_array($tag, ['b', 'strong'], true);
        $italic = $italic || in_array($tag, ['i', 'em'], true);
        $previous = null;
        foreach ($node->childNodes as $child) {
            if (($this->isBlockElement($child) || $this->isBlockElement($previous)) && trim($richText->getPlainText()) !== '' && trim($child->textContent) !== '') {
                $richText->createText("\n");
            }
            $this->appendRichText($richText, $child, $bold, $italic, $preserveLineBreaks);
            if ($child->nodeType !== XML_TEXT_NODE || trim((string) $child->nodeValue) !== '') {
                $previous = $child;
            }
        }
    }

    private function hasInlineFormatting(DOMNode $node): bool
    {
        if ($node instanceof DOMElement && in_array(strtolower($node->tagName), ['b', 'strong', 'i', 'em'], true)) {
            return true;
        }
        foreach ($node->childNodes as $child) {
            if ($this->hasInlineFormatting($child)) {
                return true;
            }
        }

        return false;
    }

    private function nodeTextRecursive(DOMNode $node, bool $preserveLineBreaks = false): string
    {
        if ($node->nodeType === XML_TEXT_NODE) {
            return $this->collapseText($node->nodeValue ?? '', $preserveLineBreaks);
        }
        $result = '';
        $previous = null;
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMElement && strtolower($child->tagName) === 'br') {
                $result .= "\n";
                $previous = $child;
                continue;
            }
            $text = $this->nodeTextRecursive($child, $preserveLineBreaks);
            if ($this->needsInlineSpace($previous, $child, $result, $text)) {
                $result .= ' ';
            } elseif (($this->isBlockElement($child) || $this->isBlockElement($previous)) && trim($result) !== '' && trim($text) !== '') {
                $result .= "\n";
            }
            $result .= $text;
            if ($child->nodeType !== XML_TEXT_NODE || trim((string) $child->nodeValue) !== '') {
                $previous = $child;
            }
        }

        return $result;
    }

    private function needsInlineSpace(?DOMNode $previous, DOMNode $current, string $result, string $text): bool
    {
        if (! $previous instanceof DOMElement || ! $current instanceof DOMElement || $result === '' || $text === '') {
            return false;
        }
        $inline = ['b', 'strong', 'span', 'i', 'em'];
        if (! in_array(strtolower($previous->nodeName), $inline, true) || ! in_array(strtolower($current->nodeName), $inline, true)) {
            return false;
        }

        return ! preg_match('/\s$/u', $result) && ! preg_match('/^[,.;:%)]/u', $text);
    }

    private function hasBoldText(DOMElement $element): bool
    {
        if (in_array(strtolower($element->tagName), ['b', 'strong'], true)) {
            return true;
        }

        return $element->getElementsByTagName('b')->length > 0 || $element->getElementsByTagName('strong')->length > 0;
    }

    private function isTextBlock(DOMElement $element): bool
    {
        $tag = strtolower($element->tagName);
        if (! in_array($tag, ['div', 'span', 'section'], true)) {
            return false;
        }
        $allowed = ['span', 'b', 'strong', 'i', 'em', 'br', 'img'];
        foreach ($this->childElements($element) as $child) {
            if (! in_array(strtolower($child->tagName), $allowed, true)) {
                return false;
            }
        }

        return $this->nodeText($element) !== '';
    }

    /** @return array<int, DOMElement> */
    private function childElements(DOMElement $element, ?string $tagName = null): array
    {
        $children = [];
        foreach ($element->childNodes as $child) {
            if (! $child instanceof DOMElement) {
                continue;
            }
            if ($tagName === null || strtolower($child->tagName) === strtolower($tagName)) {
                $children[] = $child;
            }
        }

        return $children;
    }

    private function hasClass(DOMElement $element, string $class): bool
    {
        if (! $this->elementClassCache->contains($element)) {
            $this->elementClassCache[$element] = preg_split('/\s+/', trim($element->getAttribute('class'))) ?: [];
        }

        return in_array($class, $this->elementClassCache[$element], true);
    }

    private function firstByClass(DOMElement $element, string $class): ?DOMElement
    {
        $xpath = new DOMXPath($element->ownerDocument);
        $nodes = $xpath->query('.//*[contains(concat(" ", normalize-space(@class), " "), " '.$class.' ")]', $element);
        $node = $nodes?->item(0);

        return $node instanceof DOMElement ? $node : null;
    }

    private function sheetTitle(DOMDocument $document, Template $template): string
    {
        foreach (['h1', 'h2'] as $tag) {
            $heading = $document->getElementsByTagName($tag)->item(0);
            if ($heading instanceof DOMElement && $this->nodeText($heading) !== '') {
                return $this->safeSheetTitle($this->nodeText($heading));
            }
        }

        return $this->safeSheetTitle($template->name ?: 'Report');
    }

    private function safeSheetTitle(string $title): string
    {
        $title = preg_replace('/[\\\\\[\]\*\?:\/]/', ' ', $title) ?? 'Report';
        $title = trim(Str::limit($title, 31, ''));

        return $title !== '' ? $title : 'Report';
    }
}
