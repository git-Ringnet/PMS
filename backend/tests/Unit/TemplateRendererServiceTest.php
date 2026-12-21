<?php

namespace Tests\Unit;

use App\Services\TemplateRendererService;
use Tests\TestCase;

class TemplateRendererServiceTest extends TestCase
{
    public function test_legacy_comma_number_marker_is_scoped_to_the_current_render(): void
    {
        $renderer = app(TemplateRendererService::class);
        $html = '<p>{{totals.Amount|number}}</p><table><tbody class="pms-grouped-rows" data-source="rows" data-group-configured="1" data-group-by="ProductType"><tr class="pms-group-header" data-group-field="ProductType"><td>{{row.ProductType}}</td></tr><tr class="pms-detail-row"><td>{{row.Amount|number}}</td></tr><tr class="pms-group-footer"><td>{{group.sum.Amount|number}}</td></tr></tbody></table>';
        $data = ['totals' => ['Amount' => 1800000], 'rows' => [['ProductType' => 'Ủi', 'Amount' => 1800000]]];

        $legacy = $renderer->render($html, '/* pms-number-format:legacy-comma */', $data);
        $regular = $renderer->render($html, '', $data);

        $this->assertSame(3, substr_count($legacy, '1,800,000'));
        $this->assertSame(3, substr_count($regular, '1,800,000'));

        $fourDecData = ['totals' => ['Amount' => 1.1255], 'rows' => [['ProductType' => 'Ủi', 'Amount' => 1.1255]]];
        $enUsFour = $renderer->render($html, '/* pms-number-format:en-us-decimal */', $fourDecData);
        $defaultTwo = $renderer->render($html, '', $fourDecData);
        $this->assertSame(3, substr_count($enUsFour, '1.1255'));
        $this->assertSame(3, substr_count($defaultTwo, '1.13'));
    }

    public function test_it_renders_opt_in_conditional_designer_blocks(): void
    {
        $html = '<section class="pms-conditional-block" data-condition-id="deposit" data-visible-by="parameters.show_deposit" data-visible-when="truthy"><div>Tiền đặt cọc</div></section><!--pms-condition-end:deposit-->';

        $hidden = app(TemplateRendererService::class)->render($html, '', [
            'parameters' => ['show_deposit' => 0],
        ]);
        $visible = app(TemplateRendererService::class)->render($html, '', [
            'parameters' => ['show_deposit' => 1],
        ]);

        $this->assertStringNotContainsString('Tiền đặt cọc', $hidden);
        $this->assertStringContainsString('<div>Tiền đặt cọc</div>', $visible);
        $this->assertStringNotContainsString('pms-conditional-block', $visible);
    }

    public function test_it_supports_falsy_and_nested_conditional_designer_blocks(): void
    {
        $html = '<section class="pms-conditional-block" data-condition-id="outer" data-visible-by="parameters.outer" data-visible-when="truthy"><div>A<section class="pms-conditional-block" data-condition-id="inner" data-visible-by="parameters.inner" data-visible-when="falsy"><span>B</span></section><!--pms-condition-end:inner--></div></section><!--pms-condition-end:outer-->';

        $rendered = app(TemplateRendererService::class)->render($html, '', [
            'parameters' => ['outer' => true, 'inner' => false],
        ]);

        $this->assertStringContainsString('<div>A<span>B</span></div>', $rendered);
        $this->assertStringNotContainsString('pms-conditional-block', $rendered);
    }

    public function test_it_keeps_saved_page_settings_authoritative_over_custom_css(): void
    {
        $rendered = app(TemplateRendererService::class)->render(
            '<p>Báo cáo</p>',
            'body { max-width: 210mm; } @media print { @page { size: A4 portrait; margin: 99mm; } }',
            [],
            [
                'page_size' => 'A4',
                'page_orientation' => 'landscape',
                'margin_top' => 0,
                'margin_right' => 5,
                'margin_bottom' => 8,
                'margin_left' => 0,
            ]
        );

        $this->assertStringContainsString('size: A4 landscape;', $rendered);
        $this->assertStringContainsString('margin: 0mm 5mm 8mm 0mm;', $rendered);
        $this->assertStringContainsString('padding-top: 0mm !important;', $rendered);
        $this->assertStringContainsString('padding-right: 5mm !important;', $rendered);
        $this->assertStringContainsString('padding-bottom: 8mm !important;', $rendered);
        $this->assertStringContainsString('padding-left: 0mm !important;', $rendered);
        $this->assertStringContainsString('box-sizing: border-box !important;', $rendered);
        $this->assertGreaterThan(
            strpos($rendered, 'max-width: 210mm;'),
            strrpos($rendered, 'max-width: none !important;')
        );
        $this->assertGreaterThan(
            strpos($rendered, 'size: A4 portrait;'),
            strrpos($rendered, 'size: A4 landscape;')
        );
    }

    public function test_it_emits_the_standard_minibar_header_band_style_for_all_report_headers(): void
    {
        $rendered = app(TemplateRendererService::class)->render(
            '<div class="report-header-band"><div class="hotel-header"><div class="hotel-logo">Logo</div><div class="hotel-meta">Thông tin</div></div><hr><h1>Báo cáo</h1><p>Ngày</p></div>',
            '',
            []
        );

        $this->assertStringContainsString('.report-header-band .hotel-header', $rendered);
        $this->assertStringContainsString('.report-header-band .hotel-meta', $rendered);
        $this->assertStringContainsString('font-size: 10.5px !important;', $rendered);
        $this->assertStringContainsString('font-size: 18px !important;', $rendered);
        $this->assertStringContainsString('margin: 4px 0 14px !important;', $rendered);
    }

    public function test_it_renders_store_rows_with_row_bindings(): void
    {
        $html = <<<'HTML'
<table><tbody><tr class="pms-detail-row" data-source="rows"><td>{{row.GuestName}}</td><td>{{row.RoomNumber}}</td></tr></tbody></table>
HTML;

        $rendered = app(TemplateRendererService::class)->render($html, '', [
            'rows' => [
                ['GuestName' => 'Nguyễn Văn A', 'RoomNumber' => '506'],
                ['GuestName' => 'Trần Thị B', 'RoomNumber' => '707'],
            ],
        ]);

        $this->assertStringContainsString('<td>Nguyễn Văn A</td><td>506</td>', $rendered);
        $this->assertStringContainsString('<td>Trần Thị B</td><td>707</td>', $rendered);
        $this->assertStringNotContainsString('{{row.', $rendered);
    }

    public function test_it_formats_numbers_in_ordinary_detail_rows(): void
    {
        $html = <<<'HTML'
<table><tbody><tr class="pms-detail-row" data-source="rows"><td>{{row.Rate|number}}</td></tr></tbody></table>
HTML;

        $rendered = app(TemplateRendererService::class)->render($html, '', [
            'rows' => [['Rate' => 1234567.89]],
        ]);

        $this->assertStringContainsString('<td>1,234,567.89</td>', $rendered);
        $this->assertStringNotContainsString('{{row.Rate|number}}', $rendered);
    }

    public function test_it_renders_grouped_report_rows_and_totals(): void
    {
        $html = <<<'HTML'
<table><tbody class="pms-grouped-rows" data-source="rows" data-group-by="CompanyId" data-subgroup-by="RentalRoomId">
<tr class="pms-group-header"><td>Company: {{row.Company|Khách lẻ}}</td></tr>
<tr class="pms-subgroup-header"><td>Booking: {{row.Booking}}</td></tr>
<tr class="pms-detail-row"><td>{{row.GuestName}}</td><td>{{row.Rate|number}}</td></tr>
<tr class="pms-group-footer"><td>Rooms: {{group.distinct.RentalRoomId}} / Adults: {{group.sum.Adult}}</td></tr>
</tbody></table>
HTML;

        $rendered = app(TemplateRendererService::class)->render($html, '', [
            'rows' => [
                ['CompanyId' => 1, 'Company' => 'AB TOUR', 'RentalRoomId' => 'R1', 'Booking' => '1001 - AB TOUR', 'GuestName' => 'Guest A', 'Rate' => 470000, 'Adult' => 2],
                ['CompanyId' => 1, 'Company' => 'AB TOUR', 'RentalRoomId' => 'R1', 'Booking' => '1001 - AB TOUR', 'GuestName' => 'Guest B', 'Rate' => null, 'Adult' => null],
                ['CompanyId' => 1, 'Company' => 'AB TOUR', 'RentalRoomId' => 'R2', 'Booking' => '1002 - AB TOUR', 'GuestName' => 'Guest C', 'Rate' => 650000, 'Adult' => 1],
            ],
        ]);

        $this->assertSame(1, substr_count($rendered, 'Company: AB TOUR'));
        $this->assertSame(2, substr_count($rendered, 'Booking:'));
        $this->assertStringContainsString('470,000', $rendered);
        $this->assertStringContainsString('Rooms: 2 / Adults: 3', $rendered);
    }

    public function test_it_renders_a_secondary_summary_data_source(): void
    {
        $html = <<<'HTML'
<table><tbody>
<tr class="pms-detail-row" data-source="room_type_summary"><td>{{item.room_type_code}}</td><td>{{item.qty}}</td><td>{{item.percentage}}</td></tr>
<tr><td>Tổng</td><td>{{room_type_summary_total.qty}}</td><td>{{room_type_summary_total.percentage}}</td></tr>
</tbody></table>
HTML;

        $rendered = app(TemplateRendererService::class)->render($html, '', [
            'room_type_summary' => [
                ['room_type_code' => 'SUPD', 'qty' => 2, 'percentage' => '66.67%'],
                ['room_type_code' => 'SUPT', 'qty' => 1, 'percentage' => '33.33%'],
            ],
            'room_type_summary_total' => ['qty' => 3, 'percentage' => '100%'],
        ]);

        $this->assertStringContainsString('<td>SUPD</td><td>2</td><td>66.67%</td>', $rendered);
        $this->assertStringContainsString('<td>SUPT</td><td>1</td><td>33.33%</td>', $rendered);
        $this->assertStringContainsString('<td>Tổng</td><td>3</td><td>100%</td>', $rendered);
    }

    public function test_it_renders_dynamic_group_levels_from_template_configuration(): void
    {
        $html = <<<'HTML'
<table><tbody class="pms-grouped-rows" data-source="rows" data-group-configured="1" data-group-by="Reason">
<tr class="pms-group-header" data-group-level="0" data-group-field="Reason" data-group-sort="ASC" data-group-enabled-by="parameters.group_reason"><td>Lý do: {{row.Reason}}</td></tr>
<tr class="pms-group-header" data-group-level="1" data-group-field="BookingCode" data-group-sort="DESC"><td>Mã ĐK: {{row.BookingCode}}</td></tr>
<tr class="pms-detail-row"><td>{{row.Room}}</td></tr>
</tbody></table>
HTML;
        $data = [
            'parameters' => ['group_reason' => false],
            'rows' => [
                ['Reason' => 'Khách đổi lịch', 'BookingCode' => 'GAL1', 'Room' => '101'],
                ['Reason' => 'Khách đổi lịch', 'BookingCode' => 'GAL2', 'Room' => '102'],
            ],
        ];

        $withoutReason = app(TemplateRendererService::class)->render($html, '', $data);
        $this->assertStringNotContainsString('Lý do:', $withoutReason);
        $this->assertSame(2, substr_count($withoutReason, 'Mã ĐK:'));
        $this->assertLessThan(strpos($withoutReason, 'Mã ĐK: GAL1'), strpos($withoutReason, 'Mã ĐK: GAL2'));

        $data['parameters']['group_reason'] = true;
        $withReason = app(TemplateRendererService::class)->render($html, '', $data);
        $this->assertSame(1, substr_count($withReason, 'Lý do: Khách đổi lịch'));
        $this->assertSame(2, substr_count($withReason, 'Mã ĐK:'));
    }

    public function test_it_renders_custom_table_row_aggregates_and_visibility(): void
    {
        $html = <<<'HTML'
<table><tfoot>
<tr class="pms-custom-row"><td>{{aggregate.rows.count}}</td><td>{{aggregate.rows.sum.Total|number}}</td><td>{{aggregate.rows.distinct_count.BookingId}}</td></tr>
<tr class="pms-custom-row" data-visible-by="parameters.show_note"><td>Ghi chú</td></tr>
</tfoot></table>
HTML;
        $data = [
            'parameters' => ['show_note' => false],
            'rows' => [
                ['BookingId' => 1, 'Total' => 100000, 'SettlementDetails' => [['Amount' => 100000]]],
                ['BookingId' => 1, 'Total' => 200000, 'SettlementDetails' => [['Amount' => 200000]]],
                ['BookingId' => 2, 'Total' => 300000],
            ],
        ];

        $rendered = app(TemplateRendererService::class)->render($html, '', $data);
        $this->assertStringContainsString('<td>3</td><td>600,000</td><td>2</td>', $rendered);
        $this->assertStringNotContainsString('Ghi chú', $rendered);

        $data['parameters']['show_note'] = true;
        $visible = app(TemplateRendererService::class)->render($html, '', $data);
        $this->assertStringContainsString('Ghi chú', $visible);
    }

    public function test_it_hides_a_configured_table_column_everywhere_and_recalculates_group_colspan(): void
    {
        $html = <<<'HTML'
<table>
<thead><tr><th data-pms-column-id="code">Mã</th><th data-pms-column-id="detail" data-visible-by="parameters.show_detail">Chi tiết</th></tr><tr><th data-pms-column-id="code">1</th><th data-pms-column-id="detail" data-visible-by="parameters.show_detail">2</th></tr></thead>
<tbody class="pms-grouped-rows" data-source="rows" data-group-configured="1" data-group-by="Group"><tr class="pms-group-header" data-group-level="0" data-group-field="Group"><td data-pms-auto-colspan="1" colspan="2">{{row.Group}}</td></tr><tr class="pms-detail-row"><td data-pms-column-id="code">{{row.Code}}</td><td data-pms-column-id="detail" data-visible-by="parameters.show_detail">{{row.Detail}}</td></tr></tbody>
<tfoot><tr class="pms-custom-row"><td data-pms-column-id="code">Tổng</td><td data-pms-column-id="detail" data-visible-by="parameters.show_detail">{{aggregate.rows.sum.Detail}}</td></tr></tfoot>
</table>
HTML;
        $data = ['parameters' => ['show_detail' => false], 'rows' => [['Group' => 'A', 'Code' => 'C01', 'Detail' => 5]]];

        $compact = app(TemplateRendererService::class)->render($html, '', $data);
        $this->assertStringNotContainsString('Chi tiết', $compact);
        $this->assertStringNotContainsString('<td>5</td>', $compact);
        $this->assertStringContainsString('colspan="1"', $compact);
        $this->assertStringNotContainsString('data-pms-column-id', $compact);

        $data['parameters']['show_detail'] = true;
        $detailed = app(TemplateRendererService::class)->render($html, '', $data);
        $this->assertStringContainsString('Chi tiết', $detailed);
        $this->assertStringContainsString('<td>C01</td><td>5</td>', $detailed);
        $this->assertStringContainsString('colspan="2"', $detailed);
    }

    public function test_it_renders_detail_custom_rows_without_grouping(): void
    {
        $html = <<<'HTML'
<table><tbody class="pms-grouped-rows" data-source="rows" data-group-configured="1">
<tr class="pms-detail-row"><td>{{row.Room}}</td></tr>
<tr class="pms-detail-custom-row"><td>Đăng Ký:</td><td>{{row.BookingId}}</td></tr>
<tr class="pms-detail-custom-row"><td>Ghi Chú:</td><td>{{row.BookingNote}}</td></tr>
</tbody></table>
HTML;
        $data = [
            'rows' => [
                ['BookingId' => 'GAL1', 'BookingNote' => 'Ghi chú 1', 'Room' => '101'],
                ['BookingId' => 'GAL2', 'BookingNote' => 'Ghi chú 2', 'Room' => '102'],
            ],
        ];

        $rendered = app(TemplateRendererService::class)->render($html, '', $data);

        $this->assertSame(2, substr_count($rendered, 'Đăng Ký:'));
        $this->assertSame(2, substr_count($rendered, 'Ghi Chú:'));
        $this->assertStringContainsString('GAL1', $rendered);
        $this->assertStringContainsString('Ghi chú 2', $rendered);
    }

    public function test_it_formats_group_sum_aggregates_with_number_modifier(): void
    {
        $html = <<<'HTML'
<table>
<tbody class="pms-grouped-rows" data-source="rows" data-group-configured="1" data-group-by="Category">
<tr class="pms-group-header" data-group-level="0" data-group-field="Category"><td>{{row.Category}}</td></tr>
<tr class="pms-detail-row"><td>{{row.Item}}</td><td>{{row.Total|number}}</td></tr>
<tr class="pms-group-custom-row" data-group-level="0"><td>Tổng nhóm</td><td>{{group.sum.Total|number}}</td></tr>
</tbody>
</table>
HTML;
        $data = [
            'rows' => [
                ['Category' => 'Minibar', 'Item' => 'Aqua', 'Total' => 175000],
                ['Category' => 'Minibar', 'Item' => 'Sting', 'Total' => 87900],
            ],
        ];

        $rendered = app(TemplateRendererService::class)->render($html, '', $data);
        $this->assertStringContainsString('<td>Tổng nhóm</td><td>262,900</td>', $rendered);
    }
}
