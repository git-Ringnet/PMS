<?php

use App\Services\TemplateRendererService;

/** Reference layout for legacy sp_206 (freeitem=0), product summary. */
return new class
{
    public function definition(): array
    {
        return [
            'report' => 'LAUNDRY_INVOICES_BY_PRODUCT_REFERENCE',
            'name' => 'Báo cáo hóa đơn giặt ủi theo sản phẩm - Mẫu tham chiếu',
            'page_size' => 'A4', 'page_orientation' => 'portrait',
            'margin_top' => 6, 'margin_bottom' => 6, 'margin_left' => 5, 'margin_right' => 5,
            'version' => '1.0', 'content_html' => $this->html(),
            'content_json' => $this->blocks(), 'css' => $this->css(),
        ];
    }

    public function html(): string
    {
        $html = <<<'HTML'
<div class="report-header"><div class="hotel-header"><div class="hotel-logo">{{hotel.logo}}</div><div class="hotel-information"><div><b>Địa chỉ:</b> {{hotel.address}}</div><div><b>Người dùng:</b> {{report.generated_by}} <b>Ngày:</b> {{report.generated_at}}</div></div></div><hr>
<section class="pms-conditional-block" data-condition-id="laundry-sale-title" data-visible-by="parameters.p_freeitem" data-visible-when="falsy"><h1>BÁO CÁO HÓA ĐƠN GIẶT ỦI (THEO SẢN PHẨM)</h1></section><!--pms-condition-end:laundry-sale-title-->
<section class="pms-conditional-block" data-condition-id="laundry-free-title" data-visible-by="parameters.p_freeitem"><h1>BÁO CÁO HÓA ĐƠN GIẶT ỦI (THEO SẢN PHẨM) - FREE</h1></section><!--pms-condition-end:laundry-free-title-->
<p class="period"><b>Ngày:</b> {{parameters.p_from_date}} &nbsp; ~ &nbsp; {{parameters.p_to_date}}</p></div>
<section class="pms-conditional-block" data-condition-id="laundry-sale-table" data-visible-by="parameters.p_freeitem" data-visible-when="falsy">
<table class="product-report"><colgroup><col style="width:6%"><col style="width:30%"><col style="width:9%"><col style="width:11%"><col style="width:9%"><col style="width:11%"><col style="width:11%"><col style="width:13%"></colgroup><thead><tr><th>ID</th><th>Sản Phẩm</th><th>Đơn Vị</th><th>Đơn Giá</th><th>Số Lượng</th><th>Thành Tiền</th><th>Giảm Giá</th><th>Tổng Tiền</th></tr></thead><tbody class="pms-grouped-rows" data-source="rows" data-group-configured="1" data-group-by="ProductTypeId"><tr class="pms-group-header" data-group-level="0" data-group-field="ProductTypeId"><td colspan="8" class="type-group">Loại &nbsp; {{row.ProductType}}</td></tr><tr class="pms-group-header" data-group-level="1" data-group-field="DateGroup" data-group-enabled-by="parameters.p_group_by_date"><td colspan="8" class="date-group">Ngày &nbsp; {{row.DateGroup}}</td></tr><tr class="pms-detail-row"><td>{{row.MaProduct}}</td><td>{{row.Product}}</td><td>{{row.Currency}}</td><td>{{row.Rate|number}}</td><td>{{row.Quantity|number}}</td><td>{{row.Amount|number}}</td><td>{{row.DiscountAmount|number}}</td><td>{{row.Total|number}}</td></tr><tr class="pms-group-custom-row" data-group-level="1"><td colspan="7">Tổng Tiền</td><td>{{group.sum.Total|number}}</td></tr><tr class="pms-group-footer"><td colspan="7">Tổng Tiền</td><td>{{group.sum.Total|number}}</td></tr></tbody><tfoot><tr><td colspan="7">Tổng Tiền</td><td>{{aggregate.rows.sum.Total|number}}</td></tr></tfoot></table>
</section><!--pms-condition-end:laundry-sale-table-->
<section class="pms-conditional-block" data-condition-id="laundry-free-table" data-visible-by="parameters.p_freeitem">
<table class="product-report"><colgroup><col style="width:6%"><col style="width:27%"><col style="width:10%"><col style="width:10%"><col style="width:15%"><col style="width:16%"><col style="width:16%"></colgroup><thead><tr><th>ID</th><th>Sản Phẩm</th><th>Đơn Vị</th><th>Số Lượng</th><th>Tổng</th><th>Tỉ Lệ Tiêu Chuẩn</th><th>Tổng Tiền</th></tr></thead><tbody class="pms-grouped-rows" data-source="rows" data-group-configured="1" data-group-by="ProductTypeId"><tr class="pms-group-header" data-group-level="0" data-group-field="ProductTypeId"><td colspan="7" class="type-group">Loại &nbsp; {{row.ProductType}}</td></tr><tr class="pms-group-header" data-group-level="1" data-group-field="DateGroup" data-group-enabled-by="parameters.p_group_by_date"><td colspan="7" class="date-group">Ngày &nbsp; {{row.DateGroup}}</td></tr><tr class="pms-detail-row"><td>{{row.MaProduct}}</td><td>{{row.Product}}</td><td>{{row.Currency}}</td><td>{{row.Quantity|number}}</td><td>{{row.Rate|number}}</td><td>{{row.StandardRate|number}}</td><td>{{row.Total|number}}</td></tr><tr class="pms-group-custom-row" data-group-level="1"><td colspan="6">Tổng Tiền</td><td>{{group.sum.Total|number}}</td></tr><tr class="pms-group-footer"><td colspan="6">Tổng Tiền</td><td>{{group.sum.Total|number}}</td></tr></tbody><tfoot><tr><td colspan="6">Tổng Tiền</td><td>{{aggregate.rows.sum.Total|number}}</td></tr></tfoot></table>
</section><!--pms-condition-end:laundry-free-table-->
HTML;
        if (! preg_match('/<section class="pms-conditional-block" data-condition-id="laundry-sale-table"[^>]*>(.*?)<\/section><!--pms-condition-end:laundry-sale-table-->/s', $html, $sale)) {
            throw new RuntimeException('Không tìm thấy bảng hàng bán giặt ủi.');
        }

        $freeOpen = '<section class="pms-conditional-block" data-condition-id="laundry-free-table" data-visible-by="parameters.p_freeitem">';
        $freeClose = '</section><!--pms-condition-end:laundry-free-table-->';
        $freeNoDate = '<section class="pms-conditional-block" data-condition-id="laundry-free-no-date" data-visible-by="parameters.p_group_by_date" data-visible-when="falsy">'
            .$sale[1].'</section><!--pms-condition-end:laundry-free-no-date-->';
        $freeByDateOpen = '<section class="pms-conditional-block" data-condition-id="laundry-free-by-date" data-visible-by="parameters.p_group_by_date">';
        $freeByDateClose = '</section><!--pms-condition-end:laundry-free-by-date-->';
        if (substr_count($html, $freeOpen) !== 1 || substr_count($html, $freeClose) !== 1) {
            throw new RuntimeException('Không tìm thấy bảng hàng miễn phí giặt ủi.');
        }

        $html = str_replace($freeOpen, $freeOpen.$freeNoDate.$freeByDateOpen, $html);
        $html = str_replace($freeClose, $freeByDateClose.$freeClose, $html);

        return $html;
    }

    public function blocks(): array
    {
        $blocks = [
            'header' => [
                ['id' => 'laundry_product_hotel_header', 'type' => 'text', 'content' => '<div class="hotel-header"><div class="hotel-logo">{{hotel.logo}}</div><div class="hotel-information"><div><b>Địa chỉ:</b> {{hotel.address}}</div><div><b>Người dùng:</b> {{report.generated_by}} <b>Ngày:</b> {{report.generated_at}}</div></div></div>'],
                ['id' => 'laundry_product_divider', 'type' => 'divider', 'content' => '<hr>'],
                ['id' => 'laundry_product_title', 'type' => 'text', 'content' => '<h1>BÁO CÁO HÓA ĐƠN GIẶT ỦI (THEO SẢN PHẨM)</h1>', 'visibleWhen' => 'parameters.p_freeitem', 'visibleWhenMode' => 'falsy', 'style' => ['textAlign' => 'center']],
                ['id' => 'laundry_product_free_title', 'type' => 'text', 'content' => '<h1>BÁO CÁO HÓA ĐƠN GIẶT ỦI (THEO SẢN PHẨM) - FREE</h1>', 'visibleWhen' => 'parameters.p_freeitem', 'style' => ['textAlign' => 'center']],
                ['id' => 'laundry_product_period', 'type' => 'text', 'content' => '<p class="period"><b>Ngày:</b> {{parameters.p_from_date}} &nbsp; ~ &nbsp; {{parameters.p_to_date}}</p>', 'style' => ['textAlign' => 'center']],
            ],
            'detail' => [[
                'id' => 'laundry_product_table', 'type' => 'table', 'dataSource' => 'rows', 'tableType' => 'dynamic', 'tableStyle' => 'grid',
                'visibleWhen' => 'parameters.p_freeitem', 'visibleWhenMode' => 'falsy',
                'grouping' => [
                    ['id' => 'laundry_product_type_group', 'field' => 'ProductTypeId', 'label' => 'Loại &nbsp; {{row.ProductType}}', 'className' => 'type-group', 'sort' => 'ASC'],
                    ['id' => 'laundry_product_date_group', 'field' => 'DateGroup', 'label' => 'Ngày &nbsp; {{row.DateGroup}}', 'className' => 'date-group', 'sort' => 'ASC', 'enabledBy' => 'parameters.p_group_by_date'],
                ],
                'columns' => [
                    ['header' => 'ID', 'value' => 'row.MaProduct', 'width' => '6%', 'align' => 'center'],
                    ['header' => 'Sản Phẩm', 'value' => 'row.Product', 'width' => '30%', 'align' => 'left'],
                    ['header' => 'Đơn Vị', 'value' => 'row.Currency', 'width' => '9%', 'align' => 'center'],
                    ['header' => 'Đơn Giá', 'value' => 'row.Rate', 'width' => '11%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'Số Lượng', 'value' => 'row.Quantity', 'width' => '9%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'Thành Tiền', 'value' => 'row.Amount', 'width' => '11%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'Giảm Giá', 'value' => 'row.DiscountAmount', 'width' => '11%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'Tổng Tiền', 'value' => 'row.Total', 'width' => '13%', 'align' => 'right', 'format' => 'number'],
                ],
                'customRows' => [[
                    'id' => 'laundry_product_date_subtotal', 'scope' => 'group', 'level' => 1,
                    'cells' => [['type' => 'text', 'content' => 'Tổng Tiền', 'colspan' => 7, 'align' => 'right'], ['type' => 'binding', 'binding' => 'group.sum.Total', 'format' => 'number']],
                ], [
                    'id' => 'laundry_product_type_subtotal', 'scope' => 'group', 'level' => 0,
                    'cells' => [['type' => 'text', 'content' => 'Tổng Tiền', 'colspan' => 7, 'align' => 'right'], ['type' => 'binding', 'binding' => 'group.sum.Total', 'format' => 'number']],
                ], [
                    'id' => 'laundry_product_totals', 'scope' => 'table', 'className' => 'product-total-row',
                    'cells' => [
                        ['type' => 'text', 'content' => 'Tổng Tiền', 'colspan' => 7, 'align' => 'right'],
                        ['type' => 'binding', 'binding' => 'aggregate.rows.sum.Total', 'colspan' => 1, 'align' => 'right', 'format' => 'number'],
                    ],
                ]],
            ], [
                'id' => 'laundry_product_free_table', 'type' => 'table', 'dataSource' => 'rows', 'tableType' => 'dynamic', 'tableStyle' => 'grid',
                'visibleWhen' => 'parameters.p_freeitem',
                'grouping' => [
                    ['id' => 'laundry_free_product_type_group', 'field' => 'ProductTypeId', 'label' => 'Loại &nbsp; {{row.ProductType}}', 'className' => 'type-group', 'sort' => 'ASC'],
                    ['id' => 'laundry_free_product_date_group', 'field' => 'DateGroup', 'label' => 'Ngày &nbsp; {{row.DateGroup}}', 'className' => 'date-group', 'sort' => 'ASC', 'enabledBy' => 'parameters.p_group_by_date'],
                ],
                'columns' => [
                    ['header' => 'ID', 'value' => 'row.MaProduct', 'width' => '6%', 'align' => 'center'],
                    ['header' => 'Sản Phẩm', 'value' => 'row.Product', 'width' => '27%', 'align' => 'left'],
                    ['header' => 'Đơn Vị', 'value' => 'row.Currency', 'width' => '10%', 'align' => 'center'],
                    ['header' => 'Số Lượng', 'value' => 'row.Quantity', 'width' => '10%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'Tổng', 'value' => 'row.Amount', 'width' => '15%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'Tỉ Lệ Tiêu Chuẩn', 'value' => 'row.StandardRate', 'width' => '16%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'Tổng Tiền', 'value' => 'row.Total', 'width' => '16%', 'align' => 'right', 'format' => 'number'],
                ],
                'customRows' => [[
                    'id' => 'laundry_free_product_date_subtotal', 'scope' => 'group', 'level' => 1,
                    'cells' => [['type' => 'text', 'content' => 'Tổng Tiền', 'colspan' => 6, 'align' => 'right'], ['type' => 'binding', 'binding' => 'group.sum.Total', 'format' => 'number']],
                ], [
                    'id' => 'laundry_free_product_type_subtotal', 'scope' => 'group', 'level' => 0,
                    'cells' => [['type' => 'text', 'content' => 'Tổng Tiền', 'colspan' => 6, 'align' => 'right'], ['type' => 'binding', 'binding' => 'group.sum.Total', 'format' => 'number']],
                ], [
                    'id' => 'laundry_free_product_totals', 'scope' => 'table', 'className' => 'product-total-row',
                    'cells' => [
                        ['type' => 'text', 'content' => 'Tổng Tiền', 'colspan' => 6, 'align' => 'right'],
                        ['type' => 'binding', 'binding' => 'aggregate.rows.sum.Total', 'colspan' => 1, 'align' => 'right', 'format' => 'number'],
                    ],
                ]],
            ]], 'footer' => [],
        ];

        if (! preg_match('/<section class="pms-conditional-block" data-condition-id="laundry-free-table"[^>]*>(.*?)<\/section><!--pms-condition-end:laundry-free-table-->/s', $this->html(), $free)) {
            throw new RuntimeException('Không tìm thấy layout hàng miễn phí giặt ủi.');
        }
        $blocks['detail'][1] = [
            'id' => 'laundry_product_free_layouts',
            'type' => 'text',
            'visibleWhen' => 'parameters.p_freeitem',
            'content' => $free[1],
        ];

        return $blocks;
    }

    public function css(): string
    {
        return 'body{color:#0f172a;font-family:Roboto,Arial,sans-serif;font-size:12px;margin:0 auto}.hotel-header{display:grid;grid-template-columns:175px 1fr;align-items:center;min-height:65px}.hotel-logo{display:flex;align-items:center;min-height:55px}.hotel-logo img{max-width:120px;max-height:55px;object-fit:contain}.hotel-information{line-height:1.8}hr{margin:0 0 10px;border:0;border-top:1px solid #cbd5e1}h1{margin:0;text-align:center;font-size:18px}.period{margin:8px 0 12px;text-align:center}.product-report{width:100%;border-collapse:collapse;table-layout:fixed}.product-report th,.product-report td{border:1px solid #cbd5e1;padding:4px 3px;line-height:1.15;vertical-align:middle;overflow-wrap:anywhere}.product-report th{background:#e2e8f0;color:#334155;text-align:center}.product-report .date-group{background:#fef3c7;color:#b45309;font-weight:bold;text-align:left}.product-report td:nth-child(1),.product-report td:nth-child(3){text-align:center}.product-report td:nth-child(n+4){text-align:right;white-space:nowrap}.product-report tfoot td{background:#e2e8f0;font-weight:bold}@media print{thead{display:table-header-group}tr{break-inside:avoid}}';
    }

    public function prepareData(array $data): array { return $this->sanitize($data); }
    public function render(array $data, ?TemplateRendererService $renderer = null): string
    {
        $renderer ??= new TemplateRendererService();
        $d = $this->definition();
        return $renderer->render($this->html(), $this->css(), $this->prepareData($data), array_intersect_key($d, array_flip(['page_size','page_orientation','margin_top','margin_bottom','margin_left','margin_right'])));
    }
    private function sanitize(mixed $value): mixed
    {
        if (is_array($value)) return array_map(fn ($item) => $this->sanitize($item), $value);
        if (!is_string($value)) return $value;
        return str_replace(['{','}'], ['&#123;','&#125;'], htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    }
};
