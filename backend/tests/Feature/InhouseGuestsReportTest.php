<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InhouseGuestsReportTest extends TestCase
{
    use RefreshDatabase;

    private function migration(): string
    {
        return file_get_contents(database_path('migrations/2026_09_05_190000_create_inhouse_guests_report.php'));
    }

    public function test_procedure_preserves_sp285_and_func054_room_night_rules(): void
    {
        $migration = $this->migration();

        foreach ([
            "sb.ServiceId = 'RM'",
            'rnb.is_room_night = 1',
            'sb.Edit = 0',
            'prn.stay_date < v_system_date',
            'br.status IN (1, 2, 100)',
            'br.status = 1',
            "br.room_number NOT LIKE '0%'",
            'DATE(br.CheckoutDate) = v_system_date',
            'DATE_SUB(v_system_date, INTERVAL 1 DAY)',
            'rs.is_availability = 1',
        ] as $rule) {
            $this->assertStringContainsString($rule, $migration);
        }

        $this->assertStringNotContainsString('br.status = 4', $migration);
        $this->assertStringNotContainsString('br.status = 0', $migration);
    }

    public function test_report_is_registered_without_changing_business_schema(): void
    {
        $migration = $this->migration();

        $this->assertStringContainsString('CREATE PROCEDURE rpt_inhouse_guests', $migration);
        $this->assertStringContainsString("private const SOURCE = 'INHOUSE_GUESTS'", $migration);
        $this->assertStringContainsString("private const TEMPLATE = 'INHOUSE_GUESTS_STANDARD'", $migration);
        $this->assertStringContainsString("'menu_locations' => json_encode(['reservation', 'frontdesk'])", $migration);
        $this->assertStringNotContainsString('Schema::create', $migration);
        $this->assertStringNotContainsString('Schema::table', $migration);
    }

    public function test_sidebar_matches_legacy_controls(): void
    {
        $migration = $this->migration();

        foreach ([
            'Xem theo nhóm',
            'Xem bởi đại lý du lịch',
            "'control' => 'date-range'",
            "'options_source' => 'bookings'",
            'Hiển thị đăng ký',
            'Hiển thị ghi chú',
        ] as $control) {
            $this->assertStringContainsString($control, $migration);
        }
    }

    public function test_template_matches_legacy_detail_and_summary_columns(): void
    {
        $template = require database_path('report_templates/inhouse_guests_reference.php');
        $htmlMethod = new \ReflectionMethod($template, 'html');
        $html = $htmlMethod->invoke($template);

        foreach ([
            'BÁO CÁO DANH SÁCH KHÁCH Ở',
            'Mã ĐK',
            'Dạng<br>Phòng',
            'Tên ĐK',
            'Tên Khách',
            'Số<br>Đêm',
            'Quốc Tịch',
            'Ghi Chú',
            'Phần Trăm Theo<br>Đếm Khách (%)',
            'Nam',
            'Nữ',
            'Khác',
        ] as $label) {
            $this->assertStringContainsString($label, $html);
        }

        $this->assertStringContainsString('data-group-field="StayDateGroup"', $html);
        $this->assertStringContainsString('data-group-enabled-by="parameters.p_view_agency"', $html);
        $this->assertStringContainsString('data-group-enabled-by="parameters.p_show_booking"', $html);
    }

    public function test_template_renders_detail_totals_and_one_row_per_nationality(): void
    {
        $template = require database_path('report_templates/inhouse_guests_reference.php');
        $htmlMethod = new \ReflectionMethod($template, 'html');
        $cssMethod = new \ReflectionMethod($template, 'css');

        $rows = [
            $this->row(['CustomerId' => 'G1', 'Guest' => 'Mr. Guest 1', 'Gender' => 'M', 'GenderMale' => 1, 'GenderFemale' => 0]),
            $this->row(['CustomerId' => 'G2', 'Guest' => 'Ms. Guest 2', 'Gender' => 'F', 'GenderMale' => 0, 'GenderFemale' => 1]),
        ];

        $rendered = app(\App\Services\TemplateRendererService::class)->render(
            $htmlMethod->invoke($template),
            $cssMethod->invoke($template),
            [
                'hotel' => ['address' => 'Nha Trang', 'logo' => ''],
                'report' => ['generated_by' => 'tester', 'generated_at' => '08/09/2026'],
                'parameters' => [
                    'p_from_date' => '08/09/2026',
                    'p_to_date' => '08/09/2026',
                    'p_view_agency' => 0,
                    'p_show_booking' => 0,
                ],
                'rows' => $rows,
            ]
        );

        $this->assertStringContainsString('GAL101', $rendered);
        $this->assertStringContainsString('Mr. Guest 1', $rendered);
        $this->assertStringContainsString('<b>2</b>', $rendered);
        $this->assertSame(1, substr_count($rendered, '<td>Vietnam</td><td>2</td><td>1</td><td>100.00%</td>'));
        $this->assertStringContainsString('<td><b>100.00%</b></td>', $rendered);
        $this->assertStringNotContainsString('{{row.', $rendered);
        $this->assertStringNotContainsString('{{aggregate.', $rendered);
    }

    public function test_nationality_percent_total_sums_displayed_group_cells_and_handles_empty_rows(): void
    {
        $template = require database_path('report_templates/inhouse_guests_reference.php');
        $html = (new \ReflectionMethod($template, 'html'))->invoke($template);
        $css = (new \ReflectionMethod($template, 'css'))->invoke($template);
        $renderer = app(\App\Services\TemplateRendererService::class);
        $baseData = [
            'hotel' => ['address' => 'Nha Trang', 'logo' => ''],
            'report' => ['generated_by' => 'tester', 'generated_at' => '08/09/2026'],
            'parameters' => [
                'p_from_date' => '08/09/2026',
                'p_to_date' => '08/09/2026',
                'p_view_agency' => 0,
                'p_show_booking' => 0,
            ],
        ];

        // 0 rows -> 0.00% (not hardcoded 100.00%)
        $emptyRendered = $renderer->render($html, $css, $baseData + ['rows' => []]);
        $this->assertStringContainsString('<td><b>0.00%</b></td>', $emptyRendered);
        $this->assertStringNotContainsString('100.00%', $emptyRendered);

        // 2 VN guests (66.67% each) + 1 US guest (33.33%) -> sums once per NationalityName = 100.00%
        $twoNatRendered = $renderer->render($html, $css, $baseData + [
            'rows' => [
                $this->row(['CustomerId' => 'G1', 'NationalityName' => 'Vietnam', 'NationalityPercent' => '66.67']),
                $this->row(['CustomerId' => 'G2', 'NationalityName' => 'Vietnam', 'NationalityPercent' => '66.67']),
                $this->row(['CustomerId' => 'G3', 'NationalityName' => 'USA', 'NationalityPercent' => '33.33']),
            ],
        ]);
        $this->assertStringContainsString('<td><b>100.00%</b></td>', $twoNatRendered);

        // 3 equal nationalities (33.33% each) -> literal column sum = 99.99%
        $threeNatRendered = $renderer->render($html, $css, $baseData + [
            'rows' => [
                $this->row(['CustomerId' => 'G1', 'NationalityName' => 'Vietnam', 'NationalityPercent' => '33.33']),
                $this->row(['CustomerId' => 'G2', 'NationalityName' => 'USA', 'NationalityPercent' => '33.33']),
                $this->row(['CustomerId' => 'G3', 'NationalityName' => 'Japan', 'NationalityPercent' => '33.33']),
            ],
        ]);
        $this->assertStringContainsString('<td><b>99.99%</b></td>', $threeNatRendered);
    }

    public function test_group_count_and_distinct_modifiers_and_blocks_html_token_parity(): void
    {
        $template = require database_path('report_templates/inhouse_guests_reference.php');
        $blocks = (new \ReflectionMethod($template, 'blocks'))->invoke($template);
        $html = (new \ReflectionMethod($template, 'html'))->invoke($template);
        $css = (new \ReflectionMethod($template, 'css'))->invoke($template);
        $compiled = \App\Services\Reports\DesignerTemplateCompiler::compile($blocks);

        // Verify zero token drift between blocks() and html() so Designer save does not warn on |number
        preg_match_all('/\{\{[a-zA-Z0-9_\.|]+\}\}/', $html, $mh);
        preg_match_all('/\{\{[a-zA-Z0-9_\.|]+\}\}/', $compiled, $mc);
        $ch = array_count_values($mh[0]);
        $cc = array_count_values($mc[0]);
        ksort($ch);
        ksort($cc);
        $this->assertSame($ch, $cc);

        // Verify {{group.count|number}} and {{group.distinct.<field>|number}} render values instead of blank
        $renderer = app(\App\Services\TemplateRendererService::class);
        $rows = [
            $this->row(['CustomerId' => 'G1', 'Room' => '201', 'DayRoomCount' => 1]),
            $this->row(['CustomerId' => 'G2', 'Room' => '201', 'DayRoomCount' => 0]),
            $this->row(['CustomerId' => 'G3', 'Room' => '202', 'DayRoomCount' => 1]),
        ];
        $rendered = $renderer->render($compiled, $css, [
            'hotel' => ['address' => 'Nha Trang', 'logo' => ''],
            'report' => ['generated_by' => 'tester', 'generated_at' => '31/12/2026'],
            'parameters' => ['p_from_date' => '31/12/2026', 'p_to_date' => '31/12/2026', 'p_view_agency' => 0, 'p_show_booking' => 0],
            'rows' => $rows,
        ]);
        $this->assertMatchesRegularExpression('/Tổng ngày \(08-09-2026\).*?>2<.*?Số khách.*?>3</is', $rendered);
        $this->assertMatchesRegularExpression('/Tổng số phòng.*?>2<.*?Tổng số Khách.*?>3</is', $rendered);

        // Verify {{group.distinct.<field>|number}}
        $distinctOut = $renderer->render(
            '<table><tbody class="pms-grouped-rows" data-source="rows" data-group-configured="1" data-group-by="StayDateGroup">'
            . '<tr class="pms-group-header" data-group-level="0" data-group-field="StayDateGroup"><td>{{row.StayDateGroup}}</td></tr>'
            . '<tr class="pms-group-custom-row" data-group-level="0"><td id="cnt">{{group.count|number}}</td><td id="dist">{{group.distinct.Room|number}}</td></tr>'
            . '</tbody></table>',
            '',
            ['rows' => $rows]
        );
        $this->assertStringContainsString('<td id="cnt">3</td>', $distinctOut);
        $this->assertStringContainsString('<td id="dist">2</td>', $distinctOut);
    }

    public function test_designer_definition_contains_legacy_report_bands(): void
    {
        $template = require database_path('report_templates/inhouse_guests_reference.php');
        $blocksMethod = new \ReflectionMethod($template, 'blocks');
        $blocks = $blocksMethod->invoke($template);

        $this->assertSame('columns', $blocks['header'][0]['type']);
        $this->assertSame('hotel.logo', $blocks['header'][0]['columns'][0]['blocks'][0]['content']);
        $this->assertCount(10, $blocks['detail'][0]['columns']);
        $this->assertSame('StayDateGroup', $blocks['detail'][0]['groups'][0]['field']);
        $this->assertSame('parameters.p_view_agency', $blocks['detail'][0]['groups'][1]['enabledBy']);
        $this->assertSame('parameters.p_show_booking', $blocks['detail'][0]['groups'][2]['enabledBy']);
        $this->assertSame('inhouse-guests-table', $blocks['detail'][0]['tableClassName']);
        $this->assertTrue($blocks['detail'][0]['allowSourceGroupOrder']);
        $this->assertCount(7, $blocks['footer'][0]['columns']);
        $this->assertSame('nationality-summary', $blocks['footer'][0]['tableClassName']);
        $this->assertTrue($blocks['footer'][0]['hideDetailRow']);
        $this->assertTrue($blocks['footer'][0]['keepTogether']);

        $compiledHtml = \App\Services\Reports\DesignerTemplateCompiler::compile($blocks);
        $this->assertStringContainsString('class="inhouse-guests-table"', $compiledHtml);
        $this->assertStringContainsString('class="nationality-summary"', $compiledHtml);
        $this->assertStringContainsString('data-pms-keep-together="1"', $compiledHtml);
        $this->assertStringContainsString('Tổng ngày ({{row.StayDateGroup}})', $compiledHtml);
        $this->assertStringContainsString('Tổng cộng', $compiledHtml);
        $this->assertSame(1, substr_count($compiledHtml, 'pms-detail-row'));

        $visibilityCompiled = \App\Services\Reports\DesignerTemplateCompiler::compile([
            'header' => [],
            'detail' => [[
                'id' => 'cond_arr_test',
                'type' => 'text',
                'content' => 'CONDITIONAL',
                'visibleWhen' => ['parameter' => 'p_show_room_info', 'equals' => false],
                'keepTogether' => true,
            ]],
            'footer' => [],
        ]);
        $this->assertStringContainsString('data-visible-by="parameters.p_show_room_info"', $visibilityCompiled);
        $this->assertStringContainsString('data-visible-when="falsy"', $visibilityCompiled);
        $this->assertStringContainsString('data-pms-keep-together="1"', $visibilityCompiled);
    }

    private function row(array $overrides = []): array
    {
        return array_merge([
            'StayDate' => '2026-09-08',
            'StayDateGroup' => '08-09-2026',
            'BookingId' => 'GAL101',
            'BookingGroupKey' => '101:Walkin Guest',
            'BookingName' => 'Walkin Guest',
            'RentalRoomId' => 'R101',
            'CustomerId' => 'G1',
            'Room' => '201',
            'RoomKind' => 'Double',
            'RoomType' => 'DLX',
            'Guest' => 'Mr. Guest 1',
            'ArrivalDate' => '07-09-2026',
            'DepartureDate' => '09-09-2026',
            'NumOfDays' => 2,
            'NationalityName' => 'Vietnam',
            'NationalityGuestCount' => 2,
            'NationalityRoomCount' => 1,
            'NationalityPercent' => '100.00',
            'NationalityMaleCount' => 1,
            'NationalityFemaleCount' => 1,
            'NationalityOtherCount' => 0,
            'Gender' => 'M',
            'GenderMale' => 1,
            'GenderFemale' => 0,
            'GenderOther' => 0,
            'AgencyGroupKey' => 'ALL',
            'AgencyLabel' => '',
            'Note' => '',
        ], $overrides);
    }
}
