<?php

namespace Tests\Unit\Reports;

use Tests\TestCase;

class BreakageInvoicesByProductReportTest extends TestCase
{
    public function test_migration_has_isolated_registration_and_legacy_sp206_product_contract(): void
    {
        $migration = file_get_contents(database_path('migrations/2026_09_11_170000_create_breakage_invoice_product_report.php'));
        foreach (['BREAKAGE_INVOICES_BY_PRODUCT','rpt_breakage_invoices_by_product','BREAKAGE_INVOICES_BY_PRODUCT_STANDARD','sp_206','freeitem','p_group_by_date',"h.Outlet='BR'",'SUM(d.Quantity)','GROUP BY CASE WHEN','d.Deleted=0','h.FOCType'] as $fragment) $this->assertStringContainsString($fragment, $migration);
        $this->assertStringNotContainsString('ReportsPage.vue', $migration);
    }

    public function test_reference_template_matches_product_summary_layout(): void
    {
        $template = require database_path('report_templates/breakage_invoices_by_product_reference.php');
        $d = $template->definition();
        $this->assertSame('BREAKAGE_INVOICES_BY_PRODUCT_REFERENCE', $d['report']);
        $this->assertSame(8, count($d['content_json']['detail'][0]['columns']));
        $this->assertSame(['ID','Sản Phẩm','Đơn Vị','Đơn Giá','Số Lượng','Thành Tiền','Giảm Giá','Tổng Tiền'], array_column($d['content_json']['detail'][0]['columns'],'header'));
        $this->assertSame('ProductTypeId', $d['content_json']['detail'][0]['grouping'][0]['field']);
        $this->assertSame('parameters.p_group_by_date', $d['content_json']['detail'][0]['grouping'][1]['enabledBy']);
        $this->assertSame(100.0, array_sum(array_map(fn($c)=>(float)rtrim($c['width'],'%'),$d['content_json']['detail'][0]['columns'])));
        $html = $template->render(['hotel'=>['address'=>'Hotel','logo'=>''],'report'=>['generated_by'=>'User','generated_at'=>'2026-09-11'],'parameters'=>['p_from_date'=>'11/09/2026','p_to_date'=>'11/09/2026'],'rows'=>[['MaProduct'=>1,'Product'=>'Áo','ProductTypeId'=>9,'ProductType'=>'Ủi','Currency'=>'VND','Rate'=>10000,'Quantity'=>2,'Amount'=>20000,'Total'=>20000,'DiscountAmount'=>0]],'totals'=>['Amount'=>20000,'Total'=>20000,'DiscountAmount'=>0]]);
        $this->assertStringContainsString('BÁO CÁO HÓA ĐƠN HÀNG BỂ VỠ (THEO SẢN PHẨM)', $html);
        $this->assertStringContainsString('<td>Áo</td>', $html);
        $this->assertStringContainsString('20.000', $html);
        $this->assertStringContainsString('Loại &nbsp; Ủi', $html);
        $this->assertStringContainsString('<td colspan="7">Tổng Tiền</td><td>20.000</td>', $html);
        $this->assertStringNotContainsString('{{', $html);
    }
}


