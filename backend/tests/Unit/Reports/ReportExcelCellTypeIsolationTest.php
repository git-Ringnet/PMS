<?php

namespace Tests\Unit\Reports;

use App\Models\Template;
use App\Services\Reports\ReportSpreadsheetExportService;
use App\Services\TemplateRendererService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use Tests\TestCase;

class ReportExcelCellTypeIsolationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('report_definitions', function (Blueprint $table): void {
            $table->id();
            $table->string('code');
        });
        Schema::create('templates', function (Blueprint $table): void {
            $table->id();
            $table->string('report');
            $table->json('content_json');
            $table->text('content_html');
            $table->text('css');
            $table->timestamps();
        });
        Schema::create('report_definition_template', function (Blueprint $table): void {
            $table->foreignId('report_definition_id');
            $table->foreignId('template_id');
        });
    }

    public function test_two_period_invoice_codes_are_text_without_changing_amounts_or_other_templates(): void
    {
        $reference = (require database_path('report_templates/two_period_revenue_reference.php'))->definition();
        $blocks = $reference['content_json'];
        $blocks['detail'][0]['columns'][1]['format'] = 'number';
        $html = str_replace('data-pms-value-type="text">{{row.Ma}}', 'data-pms-value-type="number">{{row.Ma|number}}', $reference['content_html']);
        $css = '/* pms-number-format:legacy-comma */'.$reference['css'];
        $template = $this->createTemplate('TWO_PERIOD_REVENUE', 'TWO_PERIOD_REVENUE_REFERENCE', $blocks, $html, $css);
        $other = $this->createTemplate('OTHER_REPORT', 'OTHER_TEMPLATE', $blocks, $html, $css);
        $migration = require database_path('migrations/2026_12_08_011000_preserve_two_period_revenue_invoice_codes_as_text.php');
        $migration->up();

        $saved = DB::table('templates')->find($template);
        $this->assertNull(json_decode($saved->content_json, true)['detail'][0]['columns'][1]['format']);
        $this->assertSame($html, DB::table('templates')->find($other)->content_html);
        $rows = [
            ['Ma' => '000123', 'Outlet' => 'FO', 'FirstNameService' => 'Test', 'Amount' => 12500],
            ['Ma' => '1234567', 'Outlet' => 'FO', 'FirstNameService' => 'Test', 'Amount' => 13500],
        ];
        $types = $this->cellTypes($saved->content_html, $saved->css, $rows);
        $this->assertNotSame(DataType::TYPE_NUMERIC, $types['000123']);
        $this->assertNotSame(DataType::TYPE_NUMERIC, $types['1234567']);
        $this->assertSame(DataType::TYPE_NUMERIC, $types[12500]);
        $this->assertSame(DataType::TYPE_NUMERIC, $types[13500]);

        $migration->up();
        $this->assertEquals($saved, DB::table('templates')->find($template));
        $migration->down();
        $this->assertSame($html, DB::table('templates')->find($template)->content_html);
    }

    public function test_housekeeping_migration_marks_only_designer_configured_numeric_detail_fields(): void
    {
        $blocks = ['detail' => [['type' => 'table', 'columns' => [
            ['value' => 'row.BookingId', 'format' => 'number'],
            ['value' => 'row.TotalAmount', 'format' => 'number'],
        ]]]];
        $html = '<table><tr class="pms-detail-row" data-source="rows"><td>{{row.BookingId}}</td><td>{{row.TotalAmount|number}}</td></tr></table>';
        $css = '/* pms-number-format:legacy-comma */';
        $template = $this->createTemplate('LAUNDRY_INVOICES', 'LAUNDRY_INVOICES_STANDARD', $blocks, $html, $css);
        $other = $this->createTemplate('MINIBAR_INVOICES_BY_PRODUCT', 'MINIBAR_INVOICES_BY_PRODUCT_STANDARD', $blocks, $html, $css);
        $migration = require database_path('migrations/2026_12_08_012000_mark_housekeeping_invoice_excel_amounts_as_numbers.php');
        $migration->up();

        $saved = DB::table('templates')->find($template);
        $this->assertSame($blocks, json_decode($saved->content_json, true));
        $this->assertSame($html, DB::table('templates')->find($other)->content_html);
        $types = $this->cellTypes($saved->content_html, $saved->css, [['BookingId' => '00120', 'TotalAmount' => 99000]]);
        $this->assertNotSame(DataType::TYPE_NUMERIC, $types['00120']);
        $this->assertSame(DataType::TYPE_NUMERIC, $types[99000]);

        $migration->down();
        $this->assertSame($html, DB::table('templates')->find($template)->content_html);
    }

    private function createTemplate(string $reportCode, string $templateCode, array $blocks, string $html, string $css): int
    {
        $reportId = DB::table('report_definitions')->insertGetId(['code' => $reportCode]);
        $templateId = DB::table('templates')->insertGetId([
            'report' => $templateCode,
            'content_json' => json_encode($blocks, JSON_UNESCAPED_UNICODE),
            'content_html' => $html,
            'css' => $css,
        ]);
        DB::table('report_definition_template')->insert(['report_definition_id' => $reportId, 'template_id' => $templateId]);

        return $templateId;
    }

    private function cellTypes(string $html, string $css, array $rows): array
    {
        $rendered = app(TemplateRendererService::class)->render($html, $css, ['rows' => $rows]);
        $book = app(ReportSpreadsheetExportService::class)->build(new Template(['name' => 'Test', 'css' => $css]), $rendered);
        $sheet = $book->getActiveSheet();
        $types = [];
        foreach ($sheet->getCellCollection()->getCoordinates() as $coordinate) {
            $cell = $sheet->getCell($coordinate);
            $types[(string) $cell->getValue()] = $cell->getDataType();
        }
        $book->disconnectWorksheets();

        return $types;
    }
}
