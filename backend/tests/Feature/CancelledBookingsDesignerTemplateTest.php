<?php

namespace Tests\Feature;

use App\Models\Template;
use App\Services\Reports\ReportSpreadsheetExportService;
use App\Services\TemplateRendererService;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CancelledBookingsDesignerTemplateTest extends TestCase
{
    public function test_compiled_template_keeps_the_two_modes_and_their_totals(): void
    {
        $summary = [
            ['BookingCode' => 'BK20', 'BookingName' => 'Booking A', 'RoomCount' => 2],
            ['BookingCode' => 'BK3', 'BookingName' => 'Booking B', 'RoomCount' => 5],
        ];
        $summaryHtml = $this->render(false, $summary);
        $summaryPage = $this->page($summaryHtml);
        $this->assertSame(11, $summaryPage->query('//table/thead/tr/th')->length);
        $this->assertSame(2, $summaryPage->query('//table/tbody/tr')->length);
        $this->assertSame('2', $summaryPage->evaluate('normalize-space(//tfoot/tr/td[2])'));
        $this->assertSame('7', $summaryPage->evaluate('normalize-space(//tfoot/tr/td[last()])'));
        $this->assertStringNotContainsString('class="cancel-room-table"', $summaryHtml);

        $rooms = [
            ['BookingId' => 20, 'BookingCode' => 'BK20', 'BookingName' => 'Booking A', 'CancellationGroup' => '20:first', 'RoomId' => '1', 'Room' => '001', 'Rate' => 770000],
            ['BookingId' => 20, 'BookingCode' => 'BK20', 'BookingName' => 'Booking A', 'CancellationGroup' => '20:first', 'RoomId' => '2', 'Room' => '002', 'Rate' => 0],
            ['BookingId' => 3, 'BookingCode' => 'BK3', 'BookingName' => 'Booking B', 'CancellationGroup' => '3:last', 'RoomId' => '3', 'Room' => '003', 'Rate' => 1250000],
        ];
        $detailHtml = $this->render(true, $rooms);
        $detailPage = $this->page($detailHtml);
        $this->assertSame(5, $detailPage->query('//table/thead/tr/th')->length);
        $this->assertSame(2, $detailPage->query('//td[@class="booking-group-cell"]')->length);
        $this->assertSame(3, $detailPage->query('//tbody/tr[count(td)=5]')->length);
        $this->assertSame('2', $detailPage->evaluate('normalize-space(//tfoot/tr/td[2])'));
        $this->assertSame('3', $detailPage->evaluate('normalize-space(//tfoot/tr/td[last()])'));
        $this->assertSame('770.000', $detailPage->evaluate('normalize-space(//tbody/tr[2]/td[5])'));
        $this->assertSame('0', $detailPage->evaluate('normalize-space(//tbody/tr[3]/td[5])'));
        $this->assertStringNotContainsString('class="cancel-summary-table"', $detailHtml);
        $this->assertLessThan(strpos($detailHtml, 'BK3'), strpos($detailHtml, 'BK20'));
        $this->assertLessThan(strpos($detailHtml, '>002<'), strpos($detailHtml, '>001<'));

        $emptyPage = $this->page($this->render(true, []));
        $this->assertSame(0, $emptyPage->query('//tbody/tr | //tfoot/tr')->length);

        $sheet = app(ReportSpreadsheetExportService::class)->build(new Template(['page_orientation' => 'landscape']), $detailHtml)->getActiveSheet();
        $cells = array_merge(...$sheet->toArray());
        $this->assertContains('770.000', $cells);
        $this->assertContains('Tổng BK', $cells);
        $this->assertContains('Tổng phòng', $cells);
    }

    public function test_only_the_standard_default_for_this_report_is_promoted_and_rollback_preserves_templates(): void
    {
        $this->prepareTables();
        [$report, $standard] = $this->seedReports();
        $migration = require database_path('migrations/2026_12_03_140000_add_cancelled_bookings_designer_template.php');

        $source = (array) DB::table('report_data_sources')->first();
        $otherLinks = DB::table('report_definition_template')->where('report_definition_id', '!=', $report)->get()->all();
        $original = (array) DB::table('templates')->find($standard);
        $migration->up();
        $migration->up();

        $v2 = DB::table('templates')->where('report', 'CANCELLED_BOOKINGS_DESIGNER_V2')->sole();
        $this->assertSame($v2->id, $this->defaultTemplate($report));
        $this->assertSame($original, (array) DB::table('templates')->find($standard));
        $this->assertEquals($otherLinks, DB::table('report_definition_template')->where('report_definition_id', '!=', $report)->get()->all());
        $this->assertSame($source, (array) DB::table('report_data_sources')->first());
        $this->assertSame($original['parameter_defaults'], $v2->parameter_defaults);
        $this->assertSame($original['css'], $v2->css);

        DB::table('templates')->where('id', $v2->id)->update(['name' => 'Mẫu đã lưu trong Designer']);
        $migration->down();
        $this->assertSame($standard, $this->defaultTemplate($report));
        $this->assertSame('Mẫu đã lưu trong Designer', DB::table('templates')->where('id', $v2->id)->value('name'));
    }

    public function test_a_customized_default_is_left_untouched(): void
    {
        $this->prepareTables();
        [$report, $standard] = $this->seedReports();
        DB::table('templates')->where('id', $standard)->update(['content_html' => '<p>Mẫu đã tùy chỉnh</p>']);

        (require database_path('migrations/2026_12_03_140000_add_cancelled_bookings_designer_template.php'))->up();

        $this->assertSame($standard, $this->defaultTemplate($report));
        $this->assertSame('<p>Mẫu đã tùy chỉnh</p>', DB::table('templates')->where('id', $standard)->value('content_html'));
        $this->assertFalse(DB::table('templates')->where('report', 'CANCELLED_BOOKINGS_DESIGNER_V2')->exists());
    }

    private function render(bool $detail, array $rows): string
    {
        $asset = file_get_contents(database_path('report_templates/cancelled_bookings_designer_v2.html'));

        return app(TemplateRendererService::class)->render($asset, '', [
            'parameters' => ['p_show_room_info' => $detail],
            'rows' => $rows,
        ]);
    }

    private function page(string $html): DOMXPath
    {
        $page = new DOMDocument;
        $page->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($page);
    }

    private function prepareTables(): void
    {
        foreach ([
            '2026_06_11_031122_create_templates_table.php',
            '2026_06_23_025815_create_template_versions_table.php',
            '2026_08_25_160000_create_report_data_sources_table.php',
            '2026_08_25_170000_create_report_definitions_table.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
    }

    private function seedReports(): array
    {
        $source = DB::table('report_data_sources')->insertGetId([
            'code' => 'CANCELLED_BOOKINGS',
            'name' => 'Booking cancellation report',
            'schema_name' => 'test',
            'object_name' => 'rpt_cancelled_bookings',
        ]);
        $report = DB::table('report_definitions')->insertGetId(['code' => 'CANCELLED_BOOKINGS', 'name' => 'Hủy đăng ký', 'report_data_source_id' => $source]);
        $other = DB::table('report_definitions')->insertGetId(['code' => 'UNRELATED', 'name' => 'Báo cáo khác', 'report_data_source_id' => $source]);
        $reference = require database_path('report_templates/cancelled_bookings_reference.php');
        $standard = DB::table('templates')->insertGetId([
            'report' => 'CANCELLED_BOOKINGS_STANDARD',
            'report_data_source_id' => $source,
            'parameter_defaults' => json_encode(['p_show_room_info' => false]),
            'content_json' => json_encode((new \ReflectionMethod($reference, 'blocks'))->invoke($reference), JSON_UNESCAPED_UNICODE),
            'content_html' => (new \ReflectionMethod($reference, 'html'))->invoke($reference),
            'css' => (new \ReflectionMethod($reference, 'css'))->invoke($reference),
        ]);
        foreach ([$report, $other] as $id) {
            DB::table('report_definition_template')->insert(['report_definition_id' => $id, 'template_id' => $standard, 'is_default' => true]);
        }

        return [$report, $standard];
    }

    private function defaultTemplate(int $report): int
    {
        return (int) DB::table('report_definition_template')->where('report_definition_id', $report)->where('is_default', true)->sole()->template_id;
    }
}
