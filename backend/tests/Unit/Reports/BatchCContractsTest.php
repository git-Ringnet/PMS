<?php

namespace Tests\Unit\Reports;

use App\Models\Template;
use App\Services\Reports\ReportSpreadsheetExportService;
use App\Services\TemplateRendererService;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use Tests\TestCase;

class BatchCContractsTest extends TestCase
{
    public function test_vip_guests_reference_renders_guest_type_group_and_numeric_rate(): void
    {
        $def = (require database_path('report_templates/vip_guests_reference.php'))->definition(false, true);
        $css = "/* pms-number-format:legacy-comma */\n" . str_replace('font-size: 11px;', 'font-size: 12px;', $def['css']);

        $renderer = app(TemplateRendererService::class);
        $exporter = app(ReportSpreadsheetExportService::class);

        $data = [
            'hotel' => ['name' => 'Hotel', 'address' => 'Address', 'logo' => ''],
            'report' => ['generated_by' => 'Admin', 'generated_at' => '08/12/2026'],
            'parameters' => ['p_from_date' => '2026-09-01', 'p_to_date' => '2026-09-11'],
            'rows' => [[
                'GuestName' => 'NGUYEN VAN VIP',
                'Status' => 2,
                'StatusVi' => 'Đã trả',
                'BookingId' => 'BK10',
                'Room' => '1401',
                'GuestType' => 'VIP 1',
                'GuestTypeId' => '1',
                'ArrivalDate' => '02-06-2026',
                'DepartureDate' => '03-06-2026',
                'Rate' => 1500000,
                'Adult' => 2,
                'Child' => 0,
                'AdultChild' => '2/0',
                'Company' => 'KHÁCH LẺ',
                'Note' => '',
            ]],
        ];

        $html = $renderer->render($def['content_html'], $css, $data);
        $this->assertStringContainsString('LOẠI KHÁCH:', $html);
        $this->assertStringContainsString('VIP 1', $html);

        $tpl = new Template(['name' => 'VIP', 'report' => 'VIP_GUESTS_STANDARD', 'content_html' => $def['content_html'], 'css' => $css]);
        $sheet = $exporter->build($tpl, $html)->getActiveSheet();

        $rateNumeric = false;
        foreach ($sheet->getRowIterator() as $row) {
            foreach ($row->getCellIterator() as $cell) {
                if ($cell->getDataType() === DataType::TYPE_NUMERIC && abs((float) $cell->getValue() - 1500000.0) < 0.01) {
                    $rateNumeric = true;
                }
            }
        }
        $this->assertTrue($rateNumeric, 'VIP Rate cell should export as numeric.');
    }

    public function test_batch_c_migrations_preserve_post_015500_template_and_procedure_contracts(): void
    {
        $mig190 = (string) file_get_contents(database_path('migrations/2026_12_08_019000_fix_remaining_frontdesk_room_guest_procedures.php'));
        $mig195 = (string) file_get_contents(database_path('migrations/2026_12_08_019500_fix_hk_by_product_sales_cashier_and_deposits_procedures.php'));
        $mig200 = (string) file_get_contents(database_path('migrations/2026_12_08_020000_fix_vip_guest_group_and_remaining_template_layouts.php'));

        $this->assertStringContainsString('WITH pay_by_pid AS', $mig190);
        $this->assertStringContainsString('pay.payment_id = sb.PaymentId', $mig190);
        $this->assertStringContainsString('ON 1 = 0', $mig195);
        $this->assertStringContainsString('DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, br.NumOfDays) DAY)', $mig195);
        $this->assertStringContainsString('p.invoice_id = bh.id', $mig195);
        $this->assertStringContainsString('product-subtotal-row', $mig200);
        $this->assertStringContainsString('data-pms-value-type="string" data-pms-xl-mig="015500">{{row.BookingId}}', $mig200);
        $this->assertStringContainsString('data-group-level="0" data-group-field="BookingId"', $mig200);
        $this->assertStringContainsString('data-group-level="1" data-group-field="BookingNote"', $mig200);
    }
}
