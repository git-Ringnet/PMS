<?php

namespace Tests\Unit\Reports;

use App\Models\Template;
use App\Services\Reports\ReportSpreadsheetExportService;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as XlsxReader;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as XlsxWriter;
use Tests\TestCase;

class ReportDisplayParity169Test extends TestCase
{
    public function test_saved_sheet_retains_detail_groups_totals_and_visible_precision(): void
    {
        $html = <<<'HTML'
<html><body><table>
<thead><tr><th>Mã ĐK</th><th>Số Lượng</th><th>Giá Phòng</th><th>Tỷ Lệ</th></tr></thead>
<tbody><tr><td colspan="4">Nhóm thử</td></tr>
<tr><td>0012</td><td data-pms-value-type="number">2</td><td>750,000.12345</td><td>58.333%</td></tr>
<tr><td><span data-pms-booking="145">145</span></td><td data-pms-value-type="number">1</td><td>-50,000.12345</td><td>41.667%</td></tr>
</tbody><tfoot><tr><th>Tổng</th><th data-pms-value-type="number">3</th>
<th data-pms-value-type="number">700,000</th><th data-pms-value-type="percent">100.00%</th></tr></tfoot>
</table></body></html>
HTML;
        $template = new Template(['name' => 'UAT 169', 'page_size' => 'A4']);
        $book = app(ReportSpreadsheetExportService::class)->build($template, $html);
        $file = tempnam(sys_get_temp_dir(), 'pms169-');
        try {
            (new XlsxWriter($book))->save($file);
            $sheet = (new XlsxReader)->load($file)->getActiveSheet();
            $this->assertSame('Mã ĐK', $sheet->getCell('A1')->getValue());
            $this->assertContains('A2:D2', $sheet->getMergeCells());
            $this->assertSame('Nhóm thử', $sheet->getCell('A2')->getValue());
            $this->assertSame('0012', $sheet->getCell('A3')->getValue());
            $this->assertSame('145', $sheet->getCell('A4')->getValue());
            foreach (['B3', 'B4', 'C3', 'C4', 'D3', 'D4', 'B5', 'C5', 'D5'] as $cell) {
                $this->assertSame(DataType::TYPE_NUMERIC, $sheet->getCell($cell)->getDataType(), $cell);
            }
            $this->assertSame('750,000.12345', $sheet->getCell('C3')->getFormattedValue());
            $this->assertSame('58.333%', $sheet->getCell('D3')->getFormattedValue());
            $this->assertSame('100.00%', $sheet->getCell('D5')->getFormattedValue());
            $sheet->setCellValue('C6', '=SUM(C3:C4)');
            $this->assertEqualsWithDelta(700000, $sheet->getCell('C6')->getCalculatedValue(), 0.00001);
        } finally {
            unlink($file);
        }
    }
}
