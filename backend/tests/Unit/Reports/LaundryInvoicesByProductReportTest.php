<?php

namespace Tests\Unit\Reports;

use App\Models\Template;
use App\Services\Reports\ReportExportService;
use App\Services\Reports\ReportSpreadsheetExportService;
use Tests\TestCase;

class LaundryInvoicesByProductReportTest extends TestCase
{
    public function test_product_type_and_optional_date_groups_have_separate_subtotals(): void
    {
        $template = require database_path('report_templates/laundry_invoices_by_product_reference.php');
        $rows = [
            ['MaProduct' => 1, 'ProductTypeId' => 9, 'ProductType' => 'Ủi', 'DateGroup' => '20/08/2026', 'Product' => 'Áo', 'Currency' => 'Cái', 'Rate' => 10000, 'Quantity' => 1, 'Amount' => 10000, 'Total' => 10000],
            ['MaProduct' => 2, 'ProductTypeId' => 9, 'ProductType' => 'Ủi', 'DateGroup' => '21/08/2026', 'Product' => 'Váy', 'Currency' => 'Cái', 'Rate' => 20000, 'Quantity' => 1, 'Amount' => 20000, 'Total' => 20000],
            ['MaProduct' => 3, 'ProductTypeId' => 10, 'ProductType' => 'Giặt ủi', 'DateGroup' => '20/08/2026', 'Product' => 'Quần', 'Currency' => 'Cái', 'Rate' => 30000, 'Quantity' => 1, 'Amount' => 30000, 'Total' => 30000],
        ];
        $data = ['parameters' => ['p_freeitem' => 0, 'p_group_by_date' => 1], 'rows' => $rows];
        $grouped = $template->render($data);
        $this->assertSame(2, substr_count($grouped, 'Loại &nbsp;'));
        $this->assertSame(3, substr_count($grouped, 'Ngày &nbsp;'));
        $this->assertSame(6, substr_count($grouped, '<td colspan="7">Tổng Tiền</td>'));
        $this->assertStringContainsString('<td colspan="7">Tổng Tiền</td><td>60.000</td>', $grouped);

        $data['parameters']['p_group_by_date'] = 0;
        $withoutDates = $template->render($data);
        $this->assertSame(2, substr_count($withoutDates, 'Loại &nbsp;'));
        $this->assertSame(0, substr_count($withoutDates, 'Ngày &nbsp;'));
        $this->assertSame(3, substr_count($withoutDates, '<td colspan="7">Tổng Tiền</td>'));
    }

    public function test_migration_has_isolated_registration_and_legacy_sp206_product_contract(): void
    {
        $migration = file_get_contents(database_path('migrations/2026_09_11_140000_create_laundry_invoice_product_report.php'));
        foreach (['LAUNDRY_INVOICES_BY_PRODUCT','rpt_laundry_invoices_by_product','LAUNDRY_INVOICES_BY_PRODUCT_STANDARD','sp_206','freeitem','p_group_by_date',"h.Outlet='LA'",'SUM(d.Quantity)','GROUP BY CASE WHEN','d.Deleted=0','h.FOCType'] as $fragment) $this->assertStringContainsString($fragment, $migration);
        $this->assertStringNotContainsString('ReportsPage.vue', $migration);
    }

    public function test_reference_template_matches_product_summary_layout(): void
    {
        $template = require database_path('report_templates/laundry_invoices_by_product_reference.php');
        $d = $template->definition();
        $this->assertSame('LAUNDRY_INVOICES_BY_PRODUCT_REFERENCE', $d['report']);
        $this->assertSame(8, count($d['content_json']['detail'][0]['columns']));
        $this->assertSame(['ID','Sản Phẩm','Đơn Vị','Đơn Giá','Số Lượng','Thành Tiền','Giảm Giá','Tổng Tiền'], array_column($d['content_json']['detail'][0]['columns'],'header'));
        $this->assertSame('text', $d['content_json']['detail'][1]['type']);
        $this->assertStringContainsString('laundry-free-no-date', $d['content_json']['detail'][1]['content']);
        $this->assertStringContainsString('laundry-free-by-date', $d['content_json']['detail'][1]['content']);
        $this->assertSame('ProductTypeId', $d['content_json']['detail'][0]['grouping'][0]['field']);
        $this->assertSame('parameters.p_group_by_date', $d['content_json']['detail'][0]['grouping'][1]['enabledBy']);
        $this->assertSame(100.0, array_sum(array_map(fn($c)=>(float)rtrim($c['width'],'%'),$d['content_json']['detail'][0]['columns'])));
        $data = ['hotel'=>['address'=>'Hotel','logo'=>''],'report'=>['generated_by'=>'User','generated_at'=>'2026-09-11'],'parameters'=>['p_from_date'=>'11/09/2026','p_to_date'=>'11/09/2026','p_freeitem'=>0],'rows'=>[['MaProduct'=>1,'Product'=>'Áo','ProductTypeId'=>9,'ProductType'=>'Ủi','Currency'=>'VND','Rate'=>10000,'Quantity'=>2,'Amount'=>20000,'StandardRate'=>10000,'Total'=>20000,'DiscountAmount'=>0]]];
        $html = $template->render($data);
        $this->assertStringContainsString('BÁO CÁO HÓA ĐƠN GIẶT ỦI (THEO SẢN PHẨM)', $html);
        $this->assertStringContainsString('<td>Áo</td>', $html);
        $this->assertStringContainsString('20.000', $html);
        $this->assertStringContainsString('<th>Tổng Tiền</th>', $html);
        $this->assertStringContainsString('Loại &nbsp; Ủi', $html);
        $this->assertSame(3, substr_count($html, '<td>20.000</td></tr>'));
        $this->assertStringContainsString('<td colspan="7">Tổng Tiền</td><td>20.000</td>', $html);
        $this->assertStringNotContainsString('Tỉ Lệ Tiêu Chuẩn', $html);
        $this->assertStringNotContainsString('{{', $html);

        $data['parameters']['p_freeitem'] = 1;
        $freeHtml = $template->render($data);
        $this->assertStringContainsString('(THEO SẢN PHẨM) - FREE', $freeHtml);
        $this->assertStringContainsString('<th>Giảm Giá</th>', $freeHtml);
        $this->assertStringNotContainsString('<th>Tỉ Lệ Tiêu Chuẩn</th>', $freeHtml);
        $this->assertStringContainsString('<td colspan="7">Tổng Tiền</td><td>20.000</td>', $freeHtml);

        $data['parameters']['p_group_by_date'] = 1;
        $data['rows'][0]['DateGroup'] = '11/09/2026';
        $data['rows'][0]['Rate'] = 66666.67;
        $data['rows'][0]['StandardRate'] = 100000;
        $data['rows'][0]['Quantity'] = 3;
        $data['rows'][0]['Total'] = 200000;
        $freeByDateHtml = $template->render($data);
        $this->assertStringContainsString('<th>Tỉ Lệ Tiêu Chuẩn</th>', $freeByDateHtml);
        $this->assertStringNotContainsString('<th>Giảm Giá</th>', $freeByDateHtml);
        $this->assertStringContainsString('<td>66.667</td><td>100.000</td><td>200.000</td>', $freeByDateHtml);

        $exporter = new ReportSpreadsheetExportService();
        $templateModel = new Template(['name' => 'Giặt ủi theo sản phẩm', 'page_size' => 'A4', 'page_orientation' => 'portrait']);
        $this->assertSame('H', $exporter->build($templateModel, $html)->getActiveSheet()->getHighestColumn());
        $this->assertSame('H', $exporter->build($templateModel, $freeHtml)->getActiveSheet()->getHighestColumn());
        $this->assertSame('G', $exporter->build($templateModel, $freeByDateHtml)->getActiveSheet()->getHighestColumn());

        $pdfExporter = new ReportExportService($exporter);
        foreach ([$freeHtml, $freeByDateHtml] as $variant) {
            $pdf = $pdfExporter->download('pdf', $templateModel, $data, $variant, 'LAUNDRY_INVOICES_BY_PRODUCT');
            $this->assertSame(200, $pdf->getStatusCode());
            $this->assertStringStartsWith('%PDF', $pdf->getContent());
        }
    }
}
