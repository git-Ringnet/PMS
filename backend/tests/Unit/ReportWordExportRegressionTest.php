<?php

namespace Tests\Unit;

use App\Models\Template;
use App\Services\Reports\ReportExportService;
use PhpOffice\PhpWord\Settings;
use Tests\TestCase;

class ReportWordExportRegressionTest extends TestCase
{
    public function test_word_preserves_special_text_and_column_keys_and_restores_escaping(): void
    {
        $initialEscaping = Settings::isOutputEscapingEnabled();
        $initialLibxml = libxml_use_internal_errors(true);
        $template = new Template(['name' => 'Mẫu', 'page_size' => 'A4', 'page_orientation' => 'portrait']);
        $data = [
            'report' => ['name' => "Kiểm thử & <Word>\x01", 'generated_at' => "02/12/2026\x02"],
            'fields' => [
                ['name' => 'note', 'label' => "Ghi chú & tên\x03"],
                'code',
                ['name' => 'fallback', 'label' => null],
            ],
            'rows' => [[
                'note' => "A & B <C> \"D\" — Tiếng Việt\tDòng\nA &amp; B\x00\x0B\x1F",
                'code' => '00123',
                'fallback' => '0',
            ]],
        ];

        try {
            foreach ([false, true] as $previousEscaping) {
                Settings::setOutputEscapingEnabled($previousEscaping);
                $response = app(ReportExportService::class)->download('docx', $template, $data, '', 'SYNTHETIC');
                $this->assertSame($previousEscaping, Settings::isOutputEscapingEnabled());
                ob_start();
                try {
                    $response->sendContent();
                    $content = ob_get_contents();
                } finally {
                    ob_end_clean();
                }
                $this->assertSame($previousEscaping, Settings::isOutputEscapingEnabled());

                $path = tempnam(sys_get_temp_dir(), 'pms-word-xml-');
                file_put_contents($path, $content);
                $archive = new \ZipArchive();
                try {
                    $this->assertTrue($archive->open($path) === true);
                    for ($index = 0; $index < $archive->numFiles; $index++) {
                        $name = $archive->getNameIndex($index);
                        if (str_ends_with($name, '.xml') || str_ends_with($name, '.rels')) {
                            libxml_clear_errors();
                            $this->assertTrue((new \DOMDocument())->loadXML($archive->getFromIndex($index)), $name);
                            $this->assertSame([], libxml_get_errors(), $name);
                        }
                    }
                    $document = new \DOMDocument();
                    $this->assertTrue($document->loadXML($archive->getFromName('word/document.xml')));
                    $xpath = new \DOMXPath($document);
                    $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
                    $text = array_map(fn ($node) => $node->textContent, iterator_to_array($xpath->query('//w:t')));
                    $this->assertContains('Kiểm thử & <Word>', $text);
                    $this->assertContains('Ghi chú & tên', $text);
                    $this->assertContains('code', $text);
                    $this->assertContains('fallback', $text);
                    $this->assertNotContains('note', $text);
                    $this->assertContains('00123', $text);
                    $this->assertContains('0', $text);
                    $this->assertStringContainsString('A & B <C> "D" — Tiếng Việt', implode('', $text));
                    $this->assertStringContainsString('A &amp; B', implode('', $text), 'Literal entity text must not be decoded or double-escaped.');
                } finally {
                    $archive->close();
                    @unlink($path);
                }
            }
        } finally {
            Settings::setOutputEscapingEnabled($initialEscaping);
            libxml_clear_errors();
            libxml_use_internal_errors($initialLibxml);
        }
    }
}
