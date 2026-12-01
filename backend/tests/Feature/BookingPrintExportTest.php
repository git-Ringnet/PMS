<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Dòng 444: mẫu in của đăng ký xuất file theo các định dạng như báo cáo,
 * tên file = tên mẫu + BK + số BK (không kèm tên đơn vị).
 */
class BookingPrintExportTest extends TestCase
{
    use RefreshDatabase;

    private const HTML = '<div><h1 style="text-align:center;font-weight:bold">XÁC NHẬN ĐẶT PHÒNG</h1>'
        .'<table style="border-collapse:collapse;width:100%"><tbody>'
        .'<tr><td style="border:1px solid #000;font-weight:bold">Mã đặt phòng</td><td style="border:1px solid #000">GAL18</td></tr>'
        .'<tr><td style="border:1px solid #000;font-weight:bold">Tên khách</td><td style="border:1px solid #000">Nguyễn Văn An</td></tr>'
        .'</tbody></table></div>';

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(User::factory()->withRole('branch_admin')->create());
    }

    private function export(string $format, string $fileName = 'Xac_nhan_dat_phong_VN_BK_GAL18')
    {
        return $this->post('/api/booking-print-exports', [
            'html' => self::HTML,
            'format' => $format,
            'file_name' => $fileName,
            'template_name' => 'In xác nhận đặt phòng VN',
        ]);
    }

    public function test_row_444_export_print_template_to_pdf_with_template_and_booking_file_name(): void
    {
        $response = $this->export('pdf');

        $response->assertOk();
        $this->assertStringContainsString('application/pdf', $response->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF', $response->streamedContent());
        $this->assertStringContainsString('Xac_nhan_dat_phong_VN_BK_GAL18.pdf', $response->headers->get('content-disposition'));
    }

    public function test_row_444_export_print_template_to_excel_keeps_table_content(): void
    {
        $response = $this->export('xlsx');

        $response->assertOk();
        $this->assertStringContainsString('Xac_nhan_dat_phong_VN_BK_GAL18.xlsx', $response->headers->get('content-disposition'));
        $path = tempnam(sys_get_temp_dir(), 'bk444');
        file_put_contents($path, $response->streamedContent());
        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet();
        $values = collect($sheet->toArray())->flatten()->filter()->implode('|');
        @unlink($path);
        $this->assertStringContainsString('GAL18', $values);
        $this->assertStringContainsString('Nguyễn Văn An', $values);
    }

    public function test_row_444_export_print_template_to_word(): void
    {
        $response = $this->export('docx');

        $response->assertOk();
        $this->assertStringContainsString('Xac_nhan_dat_phong_VN_BK_GAL18.docx', $response->headers->get('content-disposition'));
        $content = $response->streamedContent();
        $this->assertStringStartsWith('PK', $content);
        $path = tempnam(sys_get_temp_dir(), 'bk444');
        file_put_contents($path, $content);
        $zip = new \ZipArchive();
        $zip->open($path);
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        @unlink($path);
        $this->assertStringContainsString('Nguyễn Văn An', $xml);
    }

    public function test_row_444_file_name_is_sanitized_and_format_is_validated(): void
    {
        $response = $this->export('pdf', '../Xác nhận/"BK"GAL18');
        $response->assertOk();
        $disposition = $response->headers->get('content-disposition');
        $this->assertStringNotContainsString('/', str_replace('attachment; filename=', '', $disposition));
        $this->assertStringNotContainsString('..', $disposition);

        $this->export('exe')->assertStatus(422);
        $this->postJson('/api/booking-print-exports', ['format' => 'pdf', 'html' => ''])->assertStatus(422);
    }
}
