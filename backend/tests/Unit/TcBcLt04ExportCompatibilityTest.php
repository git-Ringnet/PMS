<?php

namespace Tests\Unit;

use App\Models\Template;
use App\Services\Reports\ReportExportService;
use App\Services\Reports\ReportSpreadsheetExportService;
use App\Services\TemplateRendererService;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use Tests\TestCase;

class TcBcLt04ExportCompatibilityTest extends TestCase
{
    public function test_a3_landscape_is_used_by_pdf_and_xlsx(): void
    {
        $template = new Template(['name' => 'Doanh thu', 'page_size' => 'A3', 'page_orientation' => 'landscape']);
        $pdf = app(ReportExportService::class)
            ->download('pdf', $template, [], '<html><body>Báo cáo doanh thu</body></html>', 'REVENUE_ARMY')
            ->getContent();

        $this->assertMatchesRegularExpression('/\/MediaBox\s*\[0\.000 0\.000 1190\.550 841\.890\]/', $pdf);

        $sheet = app(ReportSpreadsheetExportService::class)
            ->build($template, '<html><body><table><tr><td>Doanh thu</td></tr></table></body></html>')
            ->getActiveSheet();

        $this->assertSame(PageSetup::PAPERSIZE_A3, $sheet->getPageSetup()->getPaperSize());
        $this->assertSame(PageSetup::ORIENTATION_LANDSCAPE, $sheet->getPageSetup()->getOrientation());

        $html = app(TemplateRendererService::class)->render('<p>Doanh thu</p>', '', [], [
            'page_size' => 'A3',
            'page_orientation' => 'landscape',
        ]);
        $this->assertStringContainsString('size: A3 landscape;', $html);
    }

    public function test_numeric_cells_are_enabled_by_default_and_keep_codes_as_text(): void
    {
        $html = <<<'HTML'
<html><body><table>
  <tr><th>Mã ĐK</th><th>Tiền</th><th>Số Lượng</th><th>Tỷ Lệ</th></tr>
  <tr><td style="text-align:right">0012</td><td style="text-align:right">7,550,000</td><td style="text-align:right">3</td><td style="text-align:right">0.05</td></tr>
  <tr><td style="text-align:right">0013</td><td style="text-align:right">7.550.000</td><td style="text-align:right">2</td><td style="text-align:right">1.250,50</td></tr>
  <tr><td data-pms-value-type="text">0014</td><td data-pms-value-type="number" style="text-align:left">1,250</td><td>0</td><td>0</td></tr>
</table></body></html>
HTML;

        $template = new Template(['name' => 'Doanh thu', 'page_size' => 'A4', 'css' => '/* pms-number-format:legacy-comma */']);
        $sheet = app(ReportSpreadsheetExportService::class)->build($template, $html)->getActiveSheet();

        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('A2')->getDataType());
        $this->assertSame('0012', $sheet->getCell('A2')->getValue());
        $this->assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('B2')->getDataType());
        $this->assertEquals(7550000, $sheet->getCell('B2')->getValue());
        $this->assertSame('#,##0', $sheet->getStyle('B2')->getNumberFormat()->getFormatCode());
        $this->assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('C2')->getDataType());
        $this->assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('D2')->getDataType());
        $this->assertSame('#,##0.00', $sheet->getStyle('D2')->getNumberFormat()->getFormatCode());
        $this->assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('B3')->getDataType());
        $this->assertEquals(7550000, $sheet->getCell('B3')->getValue());
        $this->assertEquals(1250.5, $sheet->getCell('D3')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('A4')->getDataType());
        $this->assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('B4')->getDataType());
        $this->assertEquals(1250, $sheet->getCell('B4')->getValue());

        $unmarked = new Template(['name' => 'Khác', 'page_size' => 'A4']);
        $unmarkedSheet = app(ReportSpreadsheetExportService::class)->build($unmarked, $html)->getActiveSheet();
        $this->assertSame(DataType::TYPE_NUMERIC, $unmarkedSheet->getCell('B2')->getDataType());
        $this->assertSame('7,550,000', $unmarkedSheet->getCell('B2')->getFormattedValue());
        $this->assertSame('0012', $unmarkedSheet->getCell('A2')->getValue());
        $unmarked->css = '/* pms-excel-numeric:off */';
        $optOut = app(ReportSpreadsheetExportService::class)->build($unmarked, $html)->getActiveSheet();
        $this->assertSame(DataType::TYPE_STRING, $optOut->getCell('B2')->getDataType());
        $this->assertSame('7,550,000', $optOut->getCell('B2')->getValue());
    }

    public function test_fallback_xlsx_preserves_native_numeric_values_and_text_codes(): void
    {
        $template = new Template(['name' => 'Doanh thu', 'page_size' => 'A3']);
        $data = [
            'fields' => [['name' => 'BookingCode', 'type' => 'string'], ['name' => 'Amount', 'type' => 'decimal']],
            'rows' => [
                ['BookingCode' => '0012', 'Amount' => 7550000],
                ['BookingCode' => '0013', 'Amount' => '7550000.00'],
            ],
        ];
        $response = app(ReportExportService::class)->download('xlsx', $template, $data, '', 'REVENUE_ARMY');
        ob_start();
        $response->sendContent();
        $content = ob_get_clean();
        $path = tempnam(sys_get_temp_dir(), 'pms-a3-export-');
        file_put_contents($path, $content);

        try {
            $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet();
            $this->assertSame(PageSetup::PAPERSIZE_A3, $sheet->getPageSetup()->getPaperSize());
            $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('A4')->getDataType());
            $this->assertSame('0012', $sheet->getCell('A4')->getValue());
            $this->assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('B4')->getDataType());
            $this->assertEquals(7550000, $sheet->getCell('B4')->getValue());
            $this->assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('B5')->getDataType());
            $this->assertEquals(7550000, $sheet->getCell('B5')->getValue());
            $this->assertSame('#,##0.00', $sheet->getStyle('B5')->getNumberFormat()->getFormatCode());
        } finally {
            @unlink($path);
        }
    }
}
