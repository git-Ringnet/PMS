<?php

use App\Services\TemplateRendererService;

/**
 * Pure reference provider for the Expected Breakfast Detail Report (legacy sp_032).
 */
return new class
{
    public function definition(): array
    {
        return [
            'report' => 'EXPECTED_BREAKFAST_2_REFERENCE',
            'name' => 'Báo cáo dự kiến khách ăn sáng - Chi tiết',
            'page_size' => 'A4',
            'page_orientation' => 'portrait',
            'margin_top' => 6,
            'margin_bottom' => 6,
            'margin_left' => 8,
            'margin_right' => 8,
            'version' => '1.0',
            'content_html' => $this->html(),
            'content_json' => $this->blocks(),
            'css' => $this->css(),
        ];
    }

    public function html(): string
    {
        $headerProvider = require database_path('report_templates/minibar_invoices_by_product_reference.php');
        $headerHtml = $headerProvider->compileHeader($this->blocks()['header']);

        return $headerHtml.<<<'HTML'
<table class="breakfast-detail-table">
  <colgroup><col style="width:8%"><col style="width:7%"><col style="width:10%"><col style="width:5%"><col style="width:5%"><col style="width:14%"><col style="width:6%"><col style="width:12%"><col style="width:10%"><col style="width:12%"><col style="width:11%"></colgroup>
  <thead><tr><th style="width:8%">Mã ĐK</th><th style="width:7%">Phòng</th><th style="width:10%">Công Ty</th><th style="width:5%">NL</th><th style="width:5%">TE</th><th style="width:14%">Tên Khách</th><th style="width:6%">Trẻ Em</th><th style="width:12%">Ngày Sinh</th><th style="width:10%">Quốc Gia</th><th style="width:12%">Ngày Đến / Đi</th><th style="width:11%">Trạng Thái</th></tr></thead>
  <tbody class="pms-grouped-rows" data-source="rows" data-group-configured="1" data-group-by="DateGroup" data-group-sort="SOURCE" data-subgroup-by="RoomType">
    <tr class="pms-group-header" data-group-level="0" data-group-field="DateGroup" data-group-sort="SOURCE"><td colspan="11" class="date-header-cell">Ngày: {{row.DateGroup}}</td></tr>
    <tr class="pms-group-header" data-group-level="1" data-group-field="RoomType"><td colspan="11" class="room-type-cell">{{row.RoomType}}</td></tr>
    <tr class="pms-detail-row">
      <td>{{row.RegistrationDisplay}}</td>
      <td>{{row.RoomDisplay}}</td>
      <td>{{row.CompanyDisplay}}</td>
      <td>{{row.AdultDisplay}}</td>
      <td>{{row.ChildDisplay}}</td>
      <td>{{row.GuestName}}</td>
      <td>{{row.ChildMark}}</td>
      <td>{{row.BirthDate}}</td>
      <td>{{row.Nationality}}</td>
      <td>{{row.ArrivalDate}}<br>{{row.DepartureDate}}</td>
      <td>{{row.GuestState}}</td>
    </tr>
    <tr class="pms-group-custom-row" data-group-level="0"><td colspan="2">Tổng ngày</td><td colspan="2">Phòng</td><td>{{group.sum.RoomCount}}</td><td colspan="2">Người lớn</td><td>{{group.sum.AdultCount}}</td><td colspan="2">Trẻ em</td><td>{{group.sum.ChildCount}}</td></tr>
  </tbody>
  <tfoot><tr><td colspan="2">Tổng</td><td colspan="2">Phòng</td><td>{{aggregate.rows.sum.RoomCount}}</td><td colspan="2">Người lớn</td><td>{{aggregate.rows.sum.AdultCount}}</td><td colspan="2">Trẻ em</td><td>{{aggregate.rows.sum.ChildCount}}</td></tr>
  </tfoot>
</table>
<h2 class="country-summary-title">THỐNG KÊ KHÁCH THEO QUỐC GIA</h2>
<table class="country-summary-table">
  <colgroup>
    <col style="width:40%">
    <col style="width:30%">
    <col style="width:30%">
  </colgroup>
  <thead>
    <tr>
      <th>Quốc Gia</th>
      <th>Số Lượng</th>
      <th>Tỉ lệ (%)</th>
    </tr>
  </thead>
  <tbody>
    <tr class="pms-detail-row" data-source="country_summary">
      <td style="text-align:left;">{{item.Nationality}}</td>
      <td style="text-align:center;">{{item.Quantity|number}}</td>
      <td style="text-align:center;">{{item.Percentage}}</td>
    </tr>
  </tbody>
  <tfoot>
    <tr class="country-total-row">
      <td style="font-weight:bold; text-align:center;">Tổng</td>
      <td style="font-weight:bold; text-align:center;">{{totals.CountryTotalPax|number}}</td>
      <td style="font-weight:bold; text-align:center;">100.00%</td>
    </tr>
  </tfoot>
</table>

<div class="footer-signatures" style="margin-top: 35px; display: grid; grid-template-columns: 1fr 1fr;">
  <div style="text-align: center; font-weight: bold; font-size: 12px;">Bộ Phận FO</div>
  <div style="text-align: center; font-weight: bold; font-size: 12px;">Bộ Phận F&B</div>
</div>
HTML;
    }

    public function blocks(): array
    {
        $headerProvider = require database_path('report_templates/minibar_invoices_by_product_reference.php');
        $header = $headerProvider->headerBlocks(
            'expected_breakfast_detail',
            '<h1>BÁO CÁO DỰ KIẾN KHÁCH ĂN SÁNG</h1>',
            '<p class="report-period"><b>Ngày :</b> {{parameters.p_from_date}} &nbsp; ~ &nbsp; {{parameters.p_to_date}}</p>'
        );

        $summary = (require database_path('report_templates/expected_breakfast_summary_reference.php'))->blocks();
        $totals = [];
        foreach (['group' => 'Tổng ngày', 'table' => 'Tổng'] as $scope => $label) {
            $prefix = $scope === 'group' ? 'group' : 'aggregate.rows';
            $cells = [['type' => 'text', 'content' => $label, 'colspan' => 2]];
            foreach (['RoomCount' => 'Phòng', 'AdultCount' => 'Người lớn', 'ChildCount' => 'Trẻ em'] as $key => $caption) {
                $cells[] = ['type' => 'text', 'content' => $caption, 'colspan' => 2];
                $cells[] = ['type' => 'binding', 'binding' => $prefix.'.sum.'.$key, 'colspan' => 1];
            }
            $totals[] = ['id' => 'breakfast_'.$scope, 'scope' => $scope, 'level' => 0, 'cells' => $cells];
        }

        return [
            'header' => $header,
            'detail' => [[
                'id' => 'expected_breakfast_detail_table', 'type' => 'table', 'tableType' => 'dynamic',
                'dataSource' => 'rows', 'tableStyle' => 'grid', 'tableClassName' => 'breakfast-detail-table',
                'columns' => [
                    ['header' => 'Mã ĐK', 'value' => 'row.RegistrationDisplay', 'width' => '8%', 'align' => 'center'],
                    ['header' => 'Phòng', 'value' => 'row.RoomDisplay', 'width' => '7%', 'align' => 'center'],
                    ['header' => 'Công Ty', 'value' => 'row.CompanyDisplay', 'width' => '10%', 'align' => 'center'],
                    ['header' => 'NL', 'value' => 'row.AdultDisplay', 'width' => '5%', 'align' => 'center'],
                    ['header' => 'TE', 'value' => 'row.ChildDisplay', 'width' => '5%', 'align' => 'center'],
                    ['header' => 'Tên Khách', 'value' => 'row.GuestName', 'width' => '14%', 'align' => 'center'],
                    ['header' => 'Trẻ Em', 'value' => 'row.ChildMark', 'width' => '6%', 'align' => 'center'],
                    ['header' => 'Ngày Sinh', 'value' => 'row.BirthDate', 'width' => '12%', 'align' => 'center'],
                    ['header' => 'Quốc Gia', 'value' => 'row.Nationality', 'width' => '10%', 'align' => 'center'],
                    ['header' => 'Ngày Đến / Đi', 'value' => 'row.ArrivalDate', 'width' => '12%', 'align' => 'center'],
                    ['header' => 'Trạng Thái', 'value' => 'row.GuestState', 'width' => '11%', 'align' => 'center'],
                ],
                'groups' => [
                    ['id' => 'breakfast_date', 'field' => 'DateGroup', 'label' => 'Ngày: {{row.DateGroup}}'],
                    ['id' => 'breakfast_type', 'field' => 'RoomType', 'label' => '{{row.RoomType}}'],
                ],
                'customRows' => $totals,
            ], ...array_slice($summary['detail'], 1)],
            'footer' => $summary['footer'],
        ];
    }

    public function css(): string
    {
        return <<<'CSS'
body { color: #0f172a; font-family: Arial, Helvetica, sans-serif; font-size: 12px; max-width: 210mm; margin: 0 auto; }
.hotel-header { display: grid; grid-template-columns: 175px 1fr; align-items: center; min-height: 65px; }
.hotel-logo { display: flex; align-items: center; min-height: 55px; }
.hotel-logo img { max-width: 120px; max-height: 55px; object-fit: contain; }
.hotel-information { line-height: 1.8; }
.header-divider { margin: 6px 0 10px; border: 0; border-top: 1px solid #000000; }
h1 { margin: 0; text-align: center; font-size: 18px; font-weight: bold; color: #000000; }
.report-period { margin: 4px 0 12px; text-align: center; font-size: 12px; }
.breakfast-detail-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
.breakfast-detail-table th, .breakfast-detail-table td { border: 1px solid #cbd5e1; padding: 4px 2px; overflow-wrap: anywhere; line-height: 1.25; vertical-align: middle; }
.breakfast-detail-table th { background: #dee2ed; color: #0f172a; font-weight: bold; text-align: center; vertical-align: middle; padding: 5px 4px; }
.breakfast-detail-table tfoot .report-total-row td { background: #f1f5f9; font-weight: bold; }
.date-header-cell { background: #ffffff; color: #000000; font-weight: bold; text-align: left !important; padding: 4px 6px; }
.date-header-cell .date-label { color: #b82c2c; }
.room-type-cell { background: #ffffff; color: #1976d2; font-weight: bold; font-size: 12px; text-align: left !important; text-transform: uppercase; padding: 4px 6px; }
.detail-room-cell { background: #ffffff; color: #1976d2; font-weight: bold; font-size: 12px; text-align: left !important; padding: 4px 6px; }
.footer-signatures { margin-top: 35px; }
@media print {
  thead { display: table-header-group; }
  tr { break-inside: avoid; }
}
.country-summary-table { width: 65%; border-collapse: collapse; }
.country-summary-table td, .country-summary-table th { border: 1px solid #cbd5e1; padding: 4px; }
CSS;
    }

    public function render(array $data, ?TemplateRendererService $renderer = null): string
    {
        $renderer ??= new TemplateRendererService();
        $d = $this->definition();

        return $renderer->render(
            $this->html(),
            $this->css(),
            $this->prepareData($data),
            array_intersect_key($d, array_flip(['page_size', 'page_orientation', 'margin_top', 'margin_bottom', 'margin_left', 'margin_right']))
        );
    }

    public function prepareData(array $data): array
    {
        return $this->sanitize($data);
    }

    private function sanitize(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map(fn ($item) => $this->sanitize($item), $value);
        }
        if (! is_string($value)) {
            return $value;
        }

        return str_replace(['{', '}'], ['&#123;', '&#125;'], htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    }
};
