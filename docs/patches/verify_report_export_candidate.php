<?php

// Read-only workbook comparison. Uses an in-memory SQLite connection, never a tenant DB.
$root = dirname(__DIR__, 2);
require $root.'/backend/vendor/autoload.php';
$app = require $root.'/backend/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$app['config']->set('database.default', 'sqlite');
$app['config']->set('database.connections.sqlite.database', ':memory:');
$app['config']->set('database.connections.sqlite.url', null);
$app['config']->set('database.connections.sqlite.foreign_key_constraints', true);
Illuminate\Support\Facades\DB::purge('sqlite');
// Reconstruct the exact pre-change exporter from the reviewed diff, in memory.
// Refuse to compare if the current source no longer matches that diff.
$current = str_replace("\r\n", "\n", file_get_contents($root.'/backend/app/Services/Reports/ReportSpreadsheetExportService.php'));
$sourceLines = explode("\n", $current);
$patchLines = explode("\n", str_replace("\r\n", "\n", file_get_contents(__DIR__.'/report_spreadsheet_performance_20261130.patch')));
$baselineLines = [];
$cursor = 0;
for ($i = 2; $i < count($patchLines); ++$i) {
    if ($patchLines[$i] === '' && $i === count($patchLines) - 1) {
        break;
    }
    if (! preg_match('/^@@ -\d+(?:,\d+)? \+(\d+)(?:,\d+)? @@/', $patchLines[$i], $header)) {
        throw new RuntimeException('Invalid review diff.');
    }
    $start = (int) $header[1] - 1;
    array_push($baselineLines, ...array_slice($sourceLines, $cursor, $start - $cursor));
    $cursor = $start;
    while ($i + 1 < count($patchLines) && ! str_starts_with($patchLines[$i + 1], '@@ ') && $patchLines[$i + 1] !== '') {
        $line = $patchLines[++$i];
        if (in_array($line[0], [' ', '+'], true)) {
            if (($sourceLines[$cursor] ?? null) !== substr($line, 1)) {
                throw new RuntimeException('Exporter has changed since the review diff.');
            }
            ++$cursor;
        }
        if (in_array($line[0], [' ', '-'], true)) {
            $baselineLines[] = substr($line, 1);
        }
    }
}
array_push($baselineLines, ...array_slice($sourceLines, $cursor));
$baselineSource = str_replace('class ReportSpreadsheetExportService', 'class ReportSpreadsheetExportBaseline', implode("\n", $baselineLines));
$baselinePath = tempnam(sys_get_temp_dir(), 'pms-export-baseline-');
try {
    file_put_contents($baselinePath, $baselineSource);
    require $baselinePath;
} finally {
    unlink($baselinePath);
}

function snapshot(PhpOffice\PhpSpreadsheet\Spreadsheet $book): array
{
    $sheet = $book->getActiveSheet();
    $cells = [];
    foreach ($sheet->getCellCollection()->getCoordinates() as $coordinate) {
        $cell = $sheet->getCell($coordinate);
        $cells[$coordinate] = [
            'value' => $cell->getValue() instanceof PhpOffice\PhpSpreadsheet\RichText\RichText
                ? $cell->getValue()->getPlainText() : $cell->getValue(),
            'type' => $cell->getDataType(),
            'style' => $sheet->getStyle($coordinate)->exportArray(),
        ];
    }
    $rows = [];
    foreach ($sheet->getRowDimensions() as $key => $dimension) {
        $rows[$key] = $dimension->getRowHeight();
    }
    $columns = [];
    foreach ($sheet->getColumnDimensions() as $key => $dimension) {
        $columns[$key] = $dimension->getWidth();
    }
    return [
        'cells' => $cells, 'rows' => $rows, 'columns' => $columns,
        'merges' => $sheet->getMergeCells(),
        'paper' => $sheet->getPageSetup()->getPaperSize(),
        'orientation' => $sheet->getPageSetup()->getOrientation(),
        'printArea' => $sheet->getPageSetup()->getPrintArea(),
        'margins' => [
            $sheet->getPageMargins()->getTop(), $sheet->getPageMargins()->getBottom(),
            $sheet->getPageMargins()->getLeft(), $sheet->getPageMargins()->getRight(),
        ],
    ];
}

$cases = [
    'selector_context_merge_and_border' => <<<'HTML'
<html><head><style>
body{font-family:Arial;font-size:12px;color:#111111}
.a td{color:#ff0000;background:#ffefef;border:1px solid #123456}
.b td{color:#0000ff}td:first-child{font-weight:bold}td:nth-child(2){font-style:italic}
#special{color:#009900!important}.a .inline{color:#555555}
.edge{border-top:3px solid #abcdef;border-bottom-style:solid;border-bottom-width:2px;border-bottom-color:#112233}
</style></head><body><table class="a"><tr><td rowspan="2">001</td><td class="inline" style="color:#333333;text-align:right">1,234</td><td class="edge">X</td></tr><tr><td colspan="2" id="special" style="color:#000000">Y</td></tr></table>
<table class="b"><tr><td>Second table</td><td style="text-decoration:underline line-through;white-space:nowrap;padding-left:8px">Z</td></tr></table></body></html>
HTML,
    'reset_between_builds' => '<html><style>td{color:#222222;background:#ffffff}</style><body><table><tr><td>Reset</td></tr></table></body></html>',
];
$currentOnly = in_array('--current-only', $argv, true);
$writeXlsx = in_array('--write-xlsx', $argv, true);
foreach (array_filter(array_slice($argv, 1), fn ($arg) => ! in_array($arg, ['--current-only', '--write-xlsx'], true)) as $path) {
    $resolved = realpath($path);
    if ($resolved === false || ! str_starts_with(strtolower($resolved), strtolower($root.DIRECTORY_SEPARATOR))) {
        throw new RuntimeException('Evidence must be an existing workspace file.');
    }
    $cases['evidence_'.count($cases)] = file_get_contents($resolved);
}
$old = new App\Services\Reports\ReportSpreadsheetExportBaseline();
$candidate = new App\Services\Reports\ReportSpreadsheetExportService();
$template = new App\Models\Template([
    'name' => 'Export comparison', 'page_size' => 'A3', 'page_orientation' => 'landscape',
    'css' => 'pms-number-format:legacy-comma',
    'margin_top' => 6, 'margin_bottom' => 6, 'margin_left' => 5, 'margin_right' => 5,
]);
$results = [];
foreach ($cases as $name => $html) {
    $oldMs = null;
    $expected = null;
    if (! $currentOnly) {
        $before = hrtime(true);
        $book = $old->build($template, $html);
        $oldMs = (hrtime(true) - $before) / 1e6;
        $expected = snapshot($book);
        $book->disconnectWorksheets();
        unset($book);
        gc_collect_cycles();
    }
    set_time_limit(90);
    $before = hrtime(true);
    $book = $candidate->build($template, $html);
    $candidateMs = (hrtime(true) - $before) / 1e6;
    $actual = snapshot($book);
    $writerMs = null;
    $fileBytes = null;
    $validArchive = null;
    if ($writeXlsx) {
        $outputPath = tempnam(sys_get_temp_dir(), 'pms-export-check-');
        try {
            $before = hrtime(true);
            (new PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($outputPath);
            $writerMs = (hrtime(true) - $before) / 1e6;
            $fileBytes = filesize($outputPath);
            $archive = new ZipArchive();
            if ($archive->open($outputPath) !== true) {
                throw new RuntimeException('Generated XLSX is not a readable ZIP archive.');
            }
            $validArchive = $archive->locateName('xl/workbook.xml') !== false && $archive->locateName('xl/worksheets/sheet1.xml') !== false;
            $archive->close();
            if (! $validArchive) {
                throw new RuntimeException('Generated XLSX is missing workbook content.');
            }
        } finally {
            unlink($outputPath);
        }
    }
    $book->disconnectWorksheets();
    unset($book);
    $differences = [];
    foreach ($expected ?? [] as $key => $value) {
        if ($value != $actual[$key]) {
            if ($key === 'cells') {
                foreach (array_unique(array_merge(array_keys($value), array_keys($actual[$key]))) as $coordinate) {
                    if (($value[$coordinate] ?? null) != ($actual[$key][$coordinate] ?? null)) {
                        $differences[] = 'cell:'.$coordinate;
                    }
                }
            } else {
                $differences[] = $key;
            }
        }
    }
    $results[] = [
        'case' => $name, 'html_sha256' => hash('sha256', $html),
        'cells' => count($actual['cells']), 'baseline_ms' => $oldMs === null ? null : round($oldMs, 2),
        'candidate_ms' => round($candidateMs, 2), 'equivalent' => $currentOnly ? null : $differences === [],
        'writer_ms' => $writerMs === null ? null : round($writerMs, 2), 'xlsx_bytes' => $fileBytes, 'valid_xlsx_archive' => $validArchive,
        'differences' => array_slice($differences, 0, 20),
    ];
    echo json_encode(end($results), JSON_UNESCAPED_SLASHES).PHP_EOL;
}
exit(count(array_filter($results, fn ($row) => $row['equivalent'] === false)) > 0 ? 1 : 0);
