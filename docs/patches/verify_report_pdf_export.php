<?php

// Render masked evidence using the actual service. No tenant DB reads/writes.
$root = dirname(__DIR__, 2);
require $root.'/backend/vendor/autoload.php';
$app = require $root.'/backend/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'database.connections.sqlite.url' => null]);
$paths = glob($root.'/.codex/docs/reports/evidence/gemini_32_reports_addendum_v2_20261130_145223/reports/RECEPTION_REVENUE_ARMY/cases/C_NAVY*/rendered.html');
if ($paths === []) {
    throw new RuntimeException('Masked RECEPTION_REVENUE_ARMY evidence is missing.');
}
usort($paths, fn ($a, $b) => filesize($b) <=> filesize($a));
$html = file_get_contents($paths[0]);
$chunked = (new App\Services\Reports\ReportPdfTableChunker())->split($html);
$fingerprint = static function (string $html): array {
    $document = new DOMDocument();
    @$document->loadHTML('<?xml encoding="UTF-8">'.$html);
    $rows = [];
    foreach ((new DOMXPath($document))->query('//tbody/tr|//tfoot/tr') as $row) {
        $cells = [];
        foreach ($row->childNodes as $cell) {
            if ($cell instanceof DOMElement) {
                $cells[] = $cell->textContent;
            }
        }
        $rows[] = $cells;
    }
    return [
        'body_and_footer_rows' => count($rows),
        'content_sha256' => hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR)),
        'tables' => $document->getElementsByTagName('table')->length,
        'thead' => $document->getElementsByTagName('thead')->length,
    ];
};
$before = $fingerprint($html);
$after = $fingerprint($chunked);
if ($before['content_sha256'] !== $after['content_sha256']) {
    throw new RuntimeException('Chunking changed report row content.');
}
$start = hrtime(true);
$response = app(App\Services\Reports\ReportExportService::class)->download(
    'pdf', new App\Models\Template(['page_size' => 'A4', 'page_orientation' => 'landscape']), [], $html, 'RECEPTION_REVENUE_ARMY'
);
$pdf = $response->getContent();
$valid = str_starts_with($pdf, '%PDF');
echo json_encode([
    'case' => 'RECEPTION_REVENUE_ARMY/'.basename(dirname($paths[0])),
    'html_sha256' => hash('sha256', $html), 'before' => $before, 'after' => $after,
    'preserved' => true, 'pdf_bytes' => strlen($pdf), 'valid_pdf' => $valid,
    'elapsed_ms' => round((hrtime(true) - $start) / 1e6, 2),
    'peak_memory_mb' => round(memory_get_peak_usage(true) / 1048576, 2),
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
exit($valid ? 0 : 1);
