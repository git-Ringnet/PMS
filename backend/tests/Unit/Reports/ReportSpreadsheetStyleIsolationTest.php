<?php

namespace Tests\Unit\Reports;

use App\Models\Template;
use App\Services\Reports\ReportSpreadsheetExportService;
use PhpOffice\PhpSpreadsheet\Style\Border;
use Tests\TestCase;

class ReportSpreadsheetStyleIsolationTest extends TestCase
{
    public function test_identical_cell_classes_preserve_ancestor_position_inline_and_important_styles(): void
    {
        $html = <<<'HTML'
<html><style>
body{font-family:Arial;font-size:12px}
.first .cell{color:#ff0000;background:#ffefef;border:1px solid #123456}
.second .cell{color:#0000ff}
td:first-child{font-weight:bold}td:nth-child(2){font-style:italic}
#special{color:#009900!important}
.edge{border-top:3px solid #abcdef;border-bottom-style:solid;border-bottom-width:2px;border-bottom-color:#112233}
</style><body>
<table class="first"><tr><td rowspan="2" class="cell">001</td><td class="cell" style="color:#333333;text-align:right">1,234</td><td class="edge">X</td></tr><tr><td colspan="2" class="cell" id="special" style="color:#000000">Y</td></tr></table>
<table class="second"><tr><td class="cell">Second</td><td class="cell">Z</td><td>Third</td></tr></table>
</body></html>
HTML;
        $book = app(ReportSpreadsheetExportService::class)->build(new Template(['name' => 'Styles']), $html);
        $sheet = $book->getActiveSheet();
        $found = [];
        foreach ($sheet->getCellCollection()->getCoordinates() as $coordinate) {
            $cell = $sheet->getCell($coordinate);
            $found[(string) $cell->getFormattedValue()] = $coordinate;
        }
        $this->assertSame('001', $sheet->getCell($found['001'])->getValue());
        $this->assertSame('FF0000', $sheet->getStyle($found['001'])->getFont()->getColor()->getRGB());
        $this->assertTrue($sheet->getStyle($found['001'])->getFont()->getBold());
        $this->assertSame(1234.0, $sheet->getCell($found['1,234'])->getValue());
        $this->assertSame('333333', $sheet->getStyle($found['1,234'])->getFont()->getColor()->getRGB());
        $this->assertTrue($sheet->getStyle($found['1,234'])->getFont()->getItalic());
        $this->assertSame('009900', $sheet->getStyle($found['Y'])->getFont()->getColor()->getRGB());
        $this->assertSame('0000FF', $sheet->getStyle($found['Second'])->getFont()->getColor()->getRGB());
        $this->assertSame('0000FF', $sheet->getStyle($found['Z'])->getFont()->getColor()->getRGB());
        $this->assertSame(Border::BORDER_MEDIUM, $sheet->getStyle($found['X'])->getBorders()->getTop()->getBorderStyle());
        $this->assertSame('ABCDEF', $sheet->getStyle($found['X'])->getBorders()->getTop()->getColor()->getRGB());
        $this->assertSame('112233', $sheet->getStyle($found['X'])->getBorders()->getBottom()->getColor()->getRGB());
        $this->assertContains('A1:A2', $sheet->getMergeCells());
        $this->assertContains('B2:C2', $sheet->getMergeCells());
        $book->disconnectWorksheets();
    }

    public function test_reused_exporter_does_not_reuse_styles_or_numeric_mode_from_another_report(): void
    {
        $exporter = app(ReportSpreadsheetExportService::class);
        $first = $exporter->build(new Template(['name' => 'First', 'css' => 'pms-number-format:legacy-comma']), '<html><style>td{color:#ff0000;font-weight:bold}</style><body><table><tr><td class="cell" data-format="number">1,234</td></tr></table></body></html>');
        $this->assertSame('FF0000', $first->getActiveSheet()->getStyle('A1')->getFont()->getColor()->getRGB());
        $first->disconnectWorksheets();
        $second = $exporter->build(new Template(['name' => 'Second']), '<html><style>td{color:#222222;font-weight:normal}</style><body><table><tr><td class="cell">001</td></tr></table></body></html>');
        $sheet = $second->getActiveSheet();
        $this->assertSame('001', $sheet->getCell('A1')->getValue());
        $this->assertSame('222222', $sheet->getStyle('A1')->getFont()->getColor()->getRGB());
        $this->assertFalse($sheet->getStyle('A1')->getFont()->getBold());
        $second->disconnectWorksheets();
    }
}
