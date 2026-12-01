<?php

namespace Tests\Unit\Reports;

use App\Services\Reports\ReportPdfTableChunker;
use DOMDocument;
use DOMXPath;
use Tests\TestCase;

class ReportPdfTableChunkerTest extends TestCase
{
    private function document(string $html): DOMDocument
    {
        $document = new DOMDocument();
        @$document->loadHTML('<?xml encoding="UTF-8">'.$html);
        return $document;
    }

    public function test_large_html_preserves_all_rows_sections_and_a_single_footer(): void
    {
        $rows = '';
        for ($i = 1; $i <= 400; ++$i) {
            $rows .= '<tr><td>'.$i.'</td><td>'.str_repeat('Synthetic ', 300).'</td></tr>';
        }
        $html = '<html><head><style>.report td{color:#123456}</style></head><body><p id="before">Before</p><table class="report"><caption>Title</caption><colgroup><col width="20%"><col width="80%"></colgroup><thead><tr><th>No</th><th>Value</th></tr></thead><tbody class="grouped">'.$rows.'</tbody><tfoot><tr><td colspan="2">Total</td></tr></tfoot></table><p id="after">After</p></body></html>';
        $this->assertGreaterThan(1000000, strlen($html));
        $document = $this->document((new ReportPdfTableChunker())->split($html, 50));
        $xpath = new DOMXPath($document);
        $this->assertSame(8, $document->getElementsByTagName('table')->length);
        $this->assertSame(8, $document->getElementsByTagName('thead')->length);
        $this->assertSame(8, $document->getElementsByTagName('colgroup')->length);
        $this->assertSame(8, $xpath->query('//tbody[@class="grouped"]')->length);
        $this->assertSame(1, $document->getElementsByTagName('tfoot')->length);
        $this->assertSame(1, $document->getElementsByTagName('caption')->length);
        $this->assertSame(1, $xpath->query('//*[@id="before"]')->length);
        $this->assertSame(1, $xpath->query('//*[@id="after"]')->length);
        $actual = [];
        foreach ($xpath->query('//tbody/tr/td[1]') as $cell) {
            $actual[] = (int) $cell->textContent;
        }
        $this->assertSame(range(1, 400), $actual);
    }

    public function test_chunks_keep_rowspans_intact_and_preserve_multiple_bodies(): void
    {
        $html = '<table><tbody class="first"><tr data-row="1"><td rowspan="3">Group</td><td>A</td></tr><tr data-row="2"><td>B</td></tr><tr data-row="3"><td>C</td></tr></tbody><tbody class="second">';
        for ($i = 4; $i <= 8; ++$i) {
            $html .= '<tr data-row="'.$i.'"><td>Test</td><td>Value</td></tr>';
        }
        $html .= '</tbody></table>';
        $document = $this->document((new ReportPdfTableChunker())->split($html, 2));
        $xpath = new DOMXPath($document);
        $this->assertSame(3, $xpath->query('(//table)[1]/tbody/tr')->length);
        $actual = [];
        foreach ($xpath->query('//tr[@data-row]') as $row) {
            $actual[] = (int) $row->getAttribute('data-row');
        }
        $this->assertSame(range(1, 8), $actual);
        $this->assertSame(1, $xpath->query('//td[@rowspan="3"]')->length);
    }

    public function test_small_html_is_returned_byte_for_byte_and_outer_nested_rows_are_not_split(): void
    {
        $html = '<table id="outer"><tbody><tr><td><table><tbody><tr><td>Nested</td></tr></tbody></table></td></tr></tbody></table>';
        $this->assertSame($html, (new ReportPdfTableChunker())->split($html, 2));
    }
}
