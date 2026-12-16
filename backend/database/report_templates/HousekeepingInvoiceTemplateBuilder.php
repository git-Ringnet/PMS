<?php

namespace Database\ReportTemplates;

use App\Services\Reports\DesignerTemplateCompiler;
use App\Services\Reports\HousekeepingInvoiceDataAdapter;
use App\Services\TemplateRendererService;

/**
 * Shared Designer JSON + CSS builders for the 9 Housekeeping invoice/product reports.
 *
 * Ensures Minibar, Laundry, and Breakage reports (Tasks 562, 563, 566) share a single
 * Designer-backed definition where every column, group, total, and detail toggle compiles
 * deterministically from `content_json` -> `content_html`.
 */
final class HousekeepingInvoiceTemplateBuilder
{
    public const OUTLET_TITLES = [
        'MB' => 'MINIBAR',
        'LA' => 'GIẶT ỦI',
        'BR' => 'HÀNG BỂ VỠ',
    ];

    public static function invoiceDefinition(string $outlet, bool $isFreeReport): array
    {
        $titleOutlet = self::OUTLET_TITLES[$outlet] ?? 'MINIBAR';
        $slug = match ($outlet) {
            'LA' => 'laundry',
            'BR' => 'breakage',
            default => 'minibar',
        };
        $suffix = $isFreeReport ? '_free_invoices' : '_invoices';
        $prefix = $slug.$suffix;
        $title = $isFreeReport
            ? "BÁO CÁO HÓA ĐƠN {$titleOutlet} MIỄN PHÍ"
            : "BÁO CÁO HÓA ĐƠN {$titleOutlet}";
        $reportName = match ([$outlet, $isFreeReport]) {
            ['MB', false] => 'Báo cáo hóa đơn minibar - Mẫu tham chiếu',
            ['LA', false] => 'Báo cáo hóa đơn giặt ủi - Mẫu tham chiếu',
            ['BR', false] => 'Báo cáo hóa đơn hàng bể vỡ - Mẫu tham chiếu',
            ['MB', true] => 'Báo cáo hóa đơn minibar miễn phí - Mẫu tham chiếu',
            ['LA', true] => 'Báo cáo hóa đơn giặt ủi miễn phí - Mẫu tham chiếu',
            ['BR', true] => 'Báo cáo hóa đơn hàng bể vỡ miễn phí - Mẫu tham chiếu',
        };

        $blocks = self::invoiceBlocks($prefix, $title, $isFreeReport);
        $html = DesignerTemplateCompiler::compile($blocks);

        return [
            'report' => strtoupper($prefix).'_REFERENCE',
            'name' => $reportName,
            'page_size' => 'A4',
            'page_orientation' => 'portrait',
            'margin_top' => 6,
            'margin_bottom' => 6,
            'margin_left' => 5,
            'margin_right' => 5,
            'version' => '2.0',
            'content_html' => $html,
            'content_json' => $blocks,
            'css' => self::invoiceCss(),
        ];
    }

    public static function productDefinition(string $outlet): array
    {
        $titleOutlet = self::OUTLET_TITLES[$outlet] ?? 'MINIBAR';
        $prefix = match ($outlet) {
            'LA' => 'laundry_product',
            'BR' => 'breakage_product',
            default => 'minibar_product',
        };
        $reportCode = match ($outlet) {
            'LA' => 'LAUNDRY_INVOICES_BY_PRODUCT_REFERENCE',
            'BR' => 'BREAKAGE_INVOICES_BY_PRODUCT_REFERENCE',
            default => 'MINIBAR_INVOICES_BY_PRODUCT_REFERENCE',
        };
        $reportName = match ($outlet) {
            'LA' => 'Báo cáo hóa đơn giặt ủi theo sản phẩm - Mẫu tham chiếu',
            'BR' => 'Báo cáo hóa đơn hàng bể vỡ theo sản phẩm - Mẫu tham chiếu',
            default => 'Báo cáo hóa đơn minibar theo sản phẩm - Mẫu tham chiếu',
        };

        $blocks = self::productBlocks($prefix, $titleOutlet);
        $html = DesignerTemplateCompiler::compile($blocks);

        return [
            'report' => $reportCode,
            'name' => $reportName,
            'page_size' => 'A4',
            'page_orientation' => 'portrait',
            'margin_top' => 6,
            'margin_bottom' => 6,
            'margin_left' => 5,
            'margin_right' => 5,
            'version' => '2.0',
            'content_html' => $html,
            'content_json' => $blocks,
            'css' => self::productCss(),
        ];
    }

    public static function prepareInvoiceData(string $outlet, array $data): array
    {
        $normalized = self::normalizeReportContext($data);
        $adapted = (new HousekeepingInvoiceDataAdapter())->adapt($outlet, $normalized);

        // HousekeepingInvoiceDataAdapter already escapes `rows` and `product_summary`.
        foreach ($adapted as $key => $val) {
            if ($key === 'rows' || $key === 'product_summary') {
                continue;
            }
            $adapted[$key] = self::sanitizeValue($val, (string) $key);
        }

        return $adapted;
    }

    public static function prepareProductData(array $data): array
    {
        $normalized = self::normalizeReportContext($data);
        if (is_array($normalized['rows'] ?? null)) {
            foreach ($normalized['rows'] as $idx => $row) {
                if (is_array($row) && ! array_key_exists('ID', $row) && array_key_exists('MaProduct', $row)) {
                    $normalized['rows'][$idx]['ID'] = $row['MaProduct'];
                }
            }
        }

        return self::sanitizeValue($normalized);
    }

    public static function renderWithAdapter(string $outlet, array $definition, array $data, ?TemplateRendererService $renderer = null, bool $isProductReport = false): string
    {
        $renderer ??= new TemplateRendererService();
        $pageOptions = array_intersect_key($definition, array_flip([
            'page_size', 'page_orientation', 'margin_top', 'margin_bottom', 'margin_left', 'margin_right',
        ]));

        $prepared = $isProductReport
            ? self::prepareProductData($data)
            : self::prepareInvoiceData($outlet, $data);

        return $renderer->render($definition['content_html'], $definition['css'], $prepared, $pageOptions);
    }

    private static function normalizeReportContext(array $data): array
    {
        $data['report'] = is_array($data['report'] ?? null) ? $data['report'] : [];
        if (empty($data['report']['generated_at']) && ! empty($data['report']['generated_date'])) {
            $data['report']['generated_at'] = $data['report']['generated_date'];
        }

        return $data;
    }

    private static function sanitizeValue(mixed $value, string $path = ''): mixed
    {
        if (is_array($value)) {
            $sanitized = [];
            foreach ($value as $key => $nestedValue) {
                $nestedPath = $path === '' ? (string) $key : $path.'.'.$key;
                $sanitized[$key] = self::sanitizeValue($nestedValue, $nestedPath);
            }

            return $sanitized;
        }

        if (! is_string($value) || $path === 'hotel.logo') {
            return $value;
        }

        $escaped = htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        // Encode braces so caller-supplied strings cannot smuggle second-pass placeholders.
        return str_replace(['{', '}'], ['&#123;', '&#125;'], $escaped);
    }

    private static function headerBlocks(string $prefix, string $titleHtml, ?string $freeTitleHtml = null): array
    {
        $header = [
            [
                'id' => "{$prefix}_hotel_header",
                'type' => 'text',
                'content' => '<div class="hotel-header"><div class="hotel-logo">{{hotel.logo}}</div><div class="hotel-information"><div><b>Địa chỉ:</b> {{hotel.address}}</div><div><b>Người Dùng:</b> {{report.generated_by}} <b class="date-label">Ngày:</b> {{report.generated_at}}</div></div></div>',
                'style' => ['marginBottom' => '4px'],
            ],
            [
                'id' => "{$prefix}_divider",
                'type' => 'divider',
                'content' => '<hr class="header-divider">',
                'style' => ['marginBottom' => '6px'],
            ],
        ];

        if ($freeTitleHtml !== null) {
            $header[] = [
                'id' => "{$prefix}_title",
                'type' => 'text',
                'visibleWhen' => 'parameters.p_freeitem',
                'visibleWhenMode' => 'falsy',
                'content' => $titleHtml,
                'style' => ['textAlign' => 'center'],
            ];
            $header[] = [
                'id' => "{$prefix}_title_free",
                'type' => 'text',
                'visibleWhen' => 'parameters.p_freeitem',
                'visibleWhenMode' => 'truthy',
                'content' => $freeTitleHtml,
                'style' => ['textAlign' => 'center'],
            ];
        } else {
            $header[] = [
                'id' => "{$prefix}_title",
                'type' => 'text',
                'content' => $titleHtml,
                'style' => ['textAlign' => 'center'],
            ];
        }

        $header[] = [
            'id' => "{$prefix}_period",
            'type' => 'text',
            'content' => '<p class="report-period"><b>Ngày:</b> {{parameters.p_from_date}} &nbsp; ~ &nbsp; {{parameters.p_to_date}}</p>',
            'style' => ['textAlign' => 'center', 'marginBottom' => '10px'],
        ];

        return $header;
    }

    private static function invoiceBlocks(string $prefix, string $title, bool $isFreeReport): array
    {
        $summaryGroups = [
            [
                'id' => "{$prefix}_date_group",
                'field' => 'DateGroup',
                'label' => 'Ngày: {{row.DateGroup}}',
                'className' => 'date-group',
                'enabledBy' => '',
                'sort' => 'SOURCE',
                'headerCells' => [[
                    'id' => "{$prefix}_date_group_cell",
                    'type' => 'text',
                    'content' => 'Ngày &nbsp;&nbsp; {{row.DateGroup}}',
                    'colspan' => 13,
                    'autoColspan' => true,
                    'align' => 'left',
                    'className' => 'date-group-cell',
                    'style' => ['color' => '#b91c1c', 'fontWeight' => 'bold', 'textAlign' => 'left', 'backgroundColor' => '#ffffff'],
                ]],
            ],
        ];

        $summaryCustomRows = [
            [
                'id' => "{$prefix}_totals",
                'enabledBy' => '',
                'scope' => 'table',
                'level' => 0,
                'className' => 'invoice-total-row',
                'cells' => self::summaryTotalCells($prefix.'_total', 'totals.TotalAmount', 'totals.DiscountAmount', 'totals.NetAmount', '#e2e8f0'),
            ],
        ];

        if (! $isFreeReport) {
            array_unshift($summaryGroups, [
                'id' => "{$prefix}_status_group",
                'field' => 'Status',
                'label' => 'Tình Trạng: {{row.Status}}',
                'className' => 'status-group',
                'enabledBy' => 'parameters.p_group_by_status',
                'sort' => 'ASC',
                'headerCells' => [[
                    'id' => "{$prefix}_status_group_cell",
                    'type' => 'text',
                    'content' => 'Tình Trạng &nbsp;&nbsp; {{row.Status}}',
                    'colspan' => 13,
                    'autoColspan' => true,
                    'align' => 'left',
                    'className' => 'status-group-cell',
                    'style' => ['color' => '#0f172a', 'fontWeight' => 'bold', 'textAlign' => 'left', 'backgroundColor' => '#f8fafc'],
                ]],
            ]);
            array_unshift($summaryCustomRows, [
                'id' => "{$prefix}_status_subtotals",
                'enabledBy' => 'parameters.p_group_by_status',
                'scope' => 'group',
                'level' => 0,
                'className' => 'status-subtotal-row',
                'cells' => self::summaryTotalCells($prefix.'_status_sub', 'group.sum.TotalAmount', 'group.sum.DiscountAmount', 'group.sum.NetAmount', '#f1f5f9'),
            ]);
        }

        $detailGroups = [
            [
                'id' => "{$prefix}_detail_date_group",
                'field' => 'DateGroup',
                'label' => 'Ngày: {{row.DateGroup}}',
                'className' => 'date-group',
                'enabledBy' => '',
                'sort' => 'SOURCE',
                'headerCells' => [[
                    'id' => "{$prefix}_detail_date_cell",
                    'type' => 'text',
                    'content' => 'Ngày &nbsp;&nbsp; {{row.DateGroup}}',
                    'colspan' => 7,
                    'align' => 'left',
                    'className' => 'date-group-cell',
                    'style' => ['color' => '#0f172a', 'fontWeight' => 'bold', 'textAlign' => 'left', 'backgroundColor' => '#ffffff'],
                ]],
            ],
            [
                'id' => "{$prefix}_detail_bill_group",
                'field' => 'BillGroupKey',
                'label' => 'BookingID: {{row.BookingId}}',
                'className' => 'hk-bill-bar-row',
                'enabledBy' => '',
                'sort' => 'SOURCE',
                'headerCells' => [[
                    'id' => "{$prefix}_detail_bill_cell",
                    'type' => 'text',
                    'content' => '<div class="hk-bill-bar">'
                        .'<span class="hk-bill-item"><b>BookingID:</b> <span>{{row.BookingId}}</span>&nbsp;&nbsp;</span>'
                        .'<span class="hk-bill-item hk-bill-guest"><b>Guest Name :</b> <span>{{row.Guest}}</span>&nbsp;&nbsp;</span>'
                        .'<span class="hk-bill-item hk-bill-reason"><span>{{row.CorrectReason}}</span>&nbsp;&nbsp;</span>'
                        .'<span class="hk-bill-item hk-bill-room"><b>Room :</b> <span>{{row.Room}}</span>&nbsp;&nbsp;</span>'
                        .'<span class="hk-bill-item hk-bill-user"><b>User :</b> <span>{{row.Username}}</span>&nbsp;&nbsp;</span>'
                        .'<span class="hk-bill-item hk-bill-time"><b>Time :</b> <span>{{row.OpenTime}}</span></span>'
                        .'</div>',
                    'colspan' => 7,
                    'align' => 'left',
                    'className' => 'hk-bill-bar-cell',
                    'style' => ['fontWeight' => 'normal', 'textAlign' => 'left', 'backgroundColor' => '#ffffff'],
                ]],
            ],
        ];

        $detailBillLevel = $isFreeReport ? 1 : 2;
        $detailCustomRows = [
            [
                'id' => "{$prefix}_detail_bill_subtotal",
                'enabledBy' => '',
                'scope' => 'group',
                'level' => $detailBillLevel,
                'className' => 'invoice-subtotal-row',
                'cells' => self::detailTotalCells($prefix.'_bill_sub', 'Total', 'group.sum.ItemAmount', 'group.sum.ItemDiscount', 'group.sum.ItemTotal', '#e2e8f0'),
            ],
            [
                'id' => "{$prefix}_detail_totals",
                'enabledBy' => '',
                'scope' => 'table',
                'level' => 0,
                'className' => 'invoice-total-row',
                'cells' => self::detailTotalCells($prefix.'_detail_grand', 'Total', 'totals.TotalAmount', 'totals.DiscountAmount', 'totals.NetAmount', '#cbd5e1'),
            ],
        ];

        if (! $isFreeReport) {
            array_unshift($detailGroups, [
                'id' => "{$prefix}_detail_status_group",
                'field' => 'Status',
                'label' => 'Tình Trạng: {{row.Status}}',
                'className' => 'status-group',
                'enabledBy' => 'parameters.p_group_by_status',
                'sort' => 'ASC',
                'headerCells' => [[
                    'id' => "{$prefix}_detail_status_cell",
                    'type' => 'text',
                    'content' => 'Tình Trạng &nbsp;&nbsp; {{row.Status}}',
                    'colspan' => 7,
                    'align' => 'left',
                    'className' => 'status-group-cell',
                    'style' => ['color' => '#0f172a', 'fontWeight' => 'bold', 'textAlign' => 'left', 'backgroundColor' => '#f8fafc'],
                ]],
            ]);
            array_unshift($detailCustomRows, [
                'id' => "{$prefix}_detail_status_subtotal",
                'enabledBy' => 'parameters.p_group_by_status',
                'scope' => 'group',
                'level' => 0,
                'className' => 'status-subtotal-row',
                'cells' => self::detailTotalCells($prefix.'_detail_status_sub', 'Total', 'group.sum.ItemAmount', 'group.sum.ItemDiscount', 'group.sum.ItemTotal', '#f1f5f9'),
            ]);
        }

        return [
            'header' => self::headerBlocks($prefix, "<h1>{$title}</h1>"),
            'detail' => [
                [
                    'id' => "{$prefix}_summary_table",
                    'type' => 'table',
                    'tableClassName' => 'hk-invoices-summary-table',
                    'dataSource' => 'rows',
                    'tableType' => 'dynamic',
                    'tableStyle' => 'grid',
                    'visibleWhen' => 'parameters.p_show_details',
                    'visibleWhenMode' => 'falsy',
                    'groups' => $summaryGroups,
                    'columns' => self::summaryColumns($isFreeReport),
                    'customRows' => $summaryCustomRows,
                ],
                [
                    'id' => "{$prefix}_detail_table",
                    'type' => 'table',
                    'tableClassName' => 'hk-invoices-detail-table',
                    'dataSource' => 'rows',
                    'tableType' => 'dynamic',
                    'tableStyle' => 'grid',
                    'visibleWhen' => 'parameters.p_show_details',
                    'visibleWhenMode' => 'truthy',
                    'groups' => $detailGroups,
                    'columns' => self::detailColumns(),
                    'customRows' => $detailCustomRows,
                ],
                [
                    'id' => "{$prefix}_product_summary_title",
                    'type' => 'text',
                    'content' => '<h2 class="product-summary-title">BẢNG KÊ THEO SẢN PHẨM</h2>',
                    'style' => ['marginTop' => '14px', 'marginBottom' => '6px', 'textAlign' => 'center'],
                ],
                [
                    'id' => "{$prefix}_product_summary_table",
                    'type' => 'table',
                    'tableClassName' => 'hk-product-summary-table',
                    'dataSource' => 'product_summary',
                    'tableType' => 'dynamic',
                    'tableStyle' => 'grid',
                    'columns' => [
                        ['id' => 'ps_product', 'header' => 'Sản Phẩm', 'value' => 'item.Product', 'width' => '60%', 'align' => 'left', 'headerStyle' => ['backgroundColor' => '#e2e8f0', 'textAlign' => 'center']],
                        ['id' => 'ps_qty', 'header' => 'Số Lượng', 'value' => 'item.Quantity', 'width' => '20%', 'align' => 'center', 'format' => 'number', 'headerStyle' => ['backgroundColor' => '#e2e8f0', 'textAlign' => 'center']],
                        ['id' => 'ps_total', 'header' => 'Tổng Tiền', 'value' => 'item.TotalAmount', 'width' => '20%', 'align' => 'right', 'format' => 'number', 'headerStyle' => ['backgroundColor' => '#e2e8f0', 'textAlign' => 'center']],
                    ],
                ],
            ],
            'footer' => [],
        ];
    }

    private static function summaryColumns(bool $isFreeReport): array
    {
        $hBg = ['backgroundColor' => '#e2e8f0', 'textAlign' => 'center'];
        $columns = [
            ['id' => 'col_stt', 'header' => 'STT', 'value' => 'row.STT', 'width' => '3%', 'align' => 'center', 'headerStyle' => $hBg],
            ['id' => 'col_booking', 'header' => 'Mã ĐK', 'value' => 'row.BookingId', 'width' => '7%', 'align' => 'center', 'headerStyle' => $hBg],
            ['id' => 'col_room', 'header' => 'Phòng', 'value' => 'row.Room', 'width' => '5%', 'align' => 'center', 'headerStyle' => $hBg],
            ['id' => 'col_guest', 'header' => 'Tên Khách', 'value' => 'row.Guest', 'width' => '13%', 'align' => 'left', 'headerStyle' => $hBg],
            ['id' => 'col_desc', 'header' => 'Mô Tả', 'value' => 'row.DescriptionServive', 'width' => '13%', 'align' => 'left', 'headerStyle' => $hBg],
            ['id' => 'col_product', 'header' => 'Sản phẩm', 'value' => 'row.Product', 'width' => '11%', 'align' => 'left', 'headerStyle' => $hBg],
            ['id' => 'col_total', 'header' => 'Tổng tiền', 'value' => 'row.TotalAmount', 'width' => '8%', 'align' => 'right', 'format' => 'number', 'headerStyle' => $hBg],
            ['id' => 'col_discount', 'header' => 'Giảm Giá', 'value' => 'row.DiscountAmount', 'width' => '8%', 'align' => 'right', 'format' => 'number', 'headerStyle' => $hBg],
            ['id' => 'col_net', 'header' => 'Thành Tiền', 'value' => 'row.NetAmount', 'width' => '8%', 'align' => 'right', 'format' => 'number', 'headerStyle' => $hBg],
            ['id' => 'col_payment', 'header' => $isFreeReport ? 'Mã Thanh Toán' : 'Mã TT', 'value' => 'row.PaymentID', 'width' => '7%', 'align' => 'center', 'headerStyle' => $hBg],
            ['id' => 'col_note', 'header' => 'Ghi Chú', 'value' => 'row.BillNote', 'width' => '8%', 'align' => 'left', 'headerStyle' => $hBg],
            ['id' => 'col_user', 'header' => 'Người Dùng', 'value' => 'row.Username', 'width' => '5%', 'align' => 'left', 'headerStyle' => $hBg],
        ];

        if ($isFreeReport) {
            $columns[] = ['id' => 'col_httt', 'header' => 'HTTT', 'value' => 'row.HTTT', 'width' => '4%', 'align' => 'center', 'headerStyle' => $hBg];
        } else {
            $columns[] = ['id' => 'col_ca', 'header' => 'Ca', 'value' => 'row.Ca', 'width' => '4%', 'align' => 'center', 'visibleWhen' => 'parameters.p_is_free_view', 'visibleWhenMode' => 'falsy', 'headerStyle' => $hBg];
            $columns[] = ['id' => 'col_httt', 'header' => 'HTTT', 'value' => 'row.HTTT', 'width' => '4%', 'align' => 'center', 'visibleWhen' => 'parameters.p_is_free_view', 'visibleWhenMode' => 'truthy', 'headerStyle' => $hBg];
        }

        return $columns;
    }

    private static function detailColumns(): array
    {
        $hBg = ['backgroundColor' => '#e2e8f0', 'textAlign' => 'center'];

        return [
            ['id' => 'dcol_stt', 'header' => 'STT', 'value' => 'row.DetailSTT', 'width' => '6%', 'align' => 'center', 'headerStyle' => $hBg],
            ['id' => 'dcol_product', 'header' => 'Sản phẩm', 'value' => 'row.ItemName', 'width' => '24%', 'align' => 'left', 'headerStyle' => $hBg],
            ['id' => 'dcol_qty', 'header' => 'Số lượng', 'value' => 'row.ItemQuantity', 'width' => '10%', 'align' => 'center', 'format' => 'number', 'headerStyle' => $hBg],
            ['id' => 'dcol_rate', 'header' => 'Đơn Giá', 'value' => 'row.ItemRate', 'width' => '14%', 'align' => 'right', 'format' => 'number', 'headerStyle' => $hBg],
            ['id' => 'dcol_amount', 'header' => 'Số tiền', 'value' => 'row.ItemAmount', 'width' => '16%', 'align' => 'right', 'format' => 'number', 'headerStyle' => $hBg],
            ['id' => 'dcol_discount', 'header' => 'Giảm giá/ Phụ phí', 'value' => 'row.ItemDiscount', 'width' => '15%', 'align' => 'right', 'format' => 'number', 'headerStyle' => $hBg],
            ['id' => 'dcol_total', 'header' => 'Tổng tiền', 'value' => 'row.ItemTotal', 'width' => '15%', 'align' => 'right', 'format' => 'number', 'headerStyle' => $hBg],
        ];
    }

    private static function summaryTotalCells(string $idPrefix, string $totalBind, string $discountBind, string $netBind, string $bg): array
    {
        $style = ['fontWeight' => 'bold', 'backgroundColor' => $bg];

        return [
            ['id' => "{$idPrefix}_label", 'type' => 'text', 'content' => 'Tổng tiền', 'colspan' => 6, 'align' => 'center', 'style' => $style + ['textAlign' => 'center']],
            ['id' => "{$idPrefix}_amount", 'type' => 'binding', 'binding' => $totalBind, 'colspan' => 1, 'align' => 'right', 'format' => 'number', 'style' => $style + ['textAlign' => 'right']],
            ['id' => "{$idPrefix}_discount", 'type' => 'binding', 'binding' => $discountBind, 'colspan' => 1, 'align' => 'right', 'format' => 'number', 'style' => $style + ['textAlign' => 'right']],
            ['id' => "{$idPrefix}_net", 'type' => 'binding', 'binding' => $netBind, 'colspan' => 1, 'align' => 'right', 'format' => 'number', 'style' => $style + ['textAlign' => 'right']],
            ['id' => "{$idPrefix}_spacer", 'type' => 'text', 'content' => '', 'colspan' => 4, 'align' => 'left', 'style' => $style],
        ];
    }

    private static function detailTotalCells(string $idPrefix, string $label, string $amountBind, string $discountBind, string $netBind, string $bg): array
    {
        $style = ['fontWeight' => 'bold', 'backgroundColor' => $bg];

        return [
            ['id' => "{$idPrefix}_label", 'type' => 'text', 'content' => $label, 'colspan' => 4, 'align' => 'right', 'style' => $style + ['textAlign' => 'right']],
            ['id' => "{$idPrefix}_amount", 'type' => 'binding', 'binding' => $amountBind, 'colspan' => 1, 'align' => 'right', 'format' => 'number', 'style' => $style + ['textAlign' => 'right']],
            ['id' => "{$idPrefix}_discount", 'type' => 'binding', 'binding' => $discountBind, 'colspan' => 1, 'align' => 'right', 'format' => 'number', 'style' => $style + ['textAlign' => 'right']],
            ['id' => "{$idPrefix}_net", 'type' => 'binding', 'binding' => $netBind, 'colspan' => 1, 'align' => 'right', 'format' => 'number', 'style' => $style + ['textAlign' => 'right']],
        ];
    }

    private static function productBlocks(string $prefix, string $titleOutlet): array
    {
        return [
            'header' => self::headerBlocks(
                $prefix,
                "<h1>BÁO CÁO HÓA ĐƠN {$titleOutlet} (THEO SẢN PHẨM)</h1>",
                "<h1>BÁO CÁO HÓA ĐƠN {$titleOutlet} (THEO SẢN PHẨM) - FREE</h1>"
            ),
            'detail' => [
                self::productTableBlock("{$prefix}_sale", 'falsy', 'row.Rate', 'minibar_product_subtotals', 'minibar_product_totals', 'minibar_product_date_subtotal', 'date_subtotal_label'),
                self::productTableBlock("{$prefix}_free", 'truthy', 'row.StandardRate', "{$prefix}_free_type_subtotal", "{$prefix}_free_totals", "{$prefix}_free_date_subtotal", "{$prefix}_free_date_subtotal_label"),
            ],
            'footer' => [],
        ];
    }

    private static function productTableBlock(
        string $tablePrefix,
        string $freeMode,
        string $rateField,
        string $typeSubId,
        string $grandTotalId,
        string $dateSubId,
        string $dateLabelId
    ): array {
        $hBg = ['backgroundColor' => '#e2e8f0', 'textAlign' => 'center'];

        return [
            'id' => "{$tablePrefix}_table",
            'type' => 'table',
            'tableClassName' => 'hk-product-report-table',
            'dataSource' => 'rows',
            'tableType' => 'dynamic',
            'tableStyle' => 'grid',
            'visibleWhen' => 'parameters.p_freeitem',
            'visibleWhenMode' => $freeMode,
            'groups' => [
                [
                    'id' => "{$tablePrefix}_type_group",
                    'field' => 'ProductTypeId',
                    'label' => 'Loại &nbsp; {{row.ProductType}}',
                    'className' => 'type-group',
                    'sort' => 'SOURCE',
                    'headerCells' => [[
                        'id' => "{$tablePrefix}_type_cell",
                        'type' => 'text',
                        'content' => 'Loại &nbsp; {{row.ProductType}}',
                        'colspan' => 8,
                        'align' => 'left',
                        'className' => 'type-group-cell',
                        'style' => ['color' => '#dc2626', 'fontWeight' => 'bold', 'textAlign' => 'left', 'backgroundColor' => '#ffffff'],
                    ]],
                ],
                [
                    'id' => "{$tablePrefix}_date_group",
                    'field' => 'DateGroup',
                    'label' => 'Ngày: {{row.DateGroup}}',
                    'className' => 'date-group',
                    'enabledBy' => 'parameters.p_group_by_date',
                    'sort' => 'SOURCE',
                    'headerCells' => [[
                        'id' => "{$tablePrefix}_date_cell",
                        'type' => 'text',
                        'content' => 'Ngày: {{row.DateGroup}}',
                        'colspan' => 8,
                        'align' => 'left',
                        'className' => 'date-group-cell',
                        'style' => ['color' => '#1e293b', 'fontWeight' => 'bold', 'textAlign' => 'left', 'backgroundColor' => '#f1f5f9'],
                    ]],
                ],
            ],
            'columns' => [
                ['id' => "{$tablePrefix}_col_id", 'header' => 'ID', 'value' => 'row.ID', 'width' => '6%', 'align' => 'center', 'headerStyle' => $hBg],
                ['id' => "{$tablePrefix}_col_product", 'header' => 'Sản phẩm', 'value' => 'row.Product', 'width' => '29%', 'align' => 'left', 'headerStyle' => $hBg],
                ['id' => "{$tablePrefix}_col_unit", 'header' => 'Đơn vị', 'value' => 'row.Currency', 'width' => '9%', 'align' => 'center', 'headerStyle' => $hBg],
                ['id' => "{$tablePrefix}_col_rate", 'header' => 'Đơn Giá', 'value' => $rateField, 'width' => '11%', 'align' => 'right', 'format' => 'number', 'headerStyle' => $hBg],
                ['id' => "{$tablePrefix}_col_qty", 'header' => 'Số lượng', 'value' => 'row.Quantity', 'width' => '9%', 'align' => 'right', 'format' => 'number', 'headerStyle' => $hBg],
                ['id' => "{$tablePrefix}_col_amount", 'header' => 'Thành tiền', 'value' => 'row.Amount', 'width' => '12%', 'align' => 'right', 'format' => 'number', 'headerStyle' => $hBg],
                ['id' => "{$tablePrefix}_col_discount", 'header' => 'Giảm Giá', 'value' => 'row.DiscountAmount', 'width' => '11%', 'align' => 'right', 'format' => 'number', 'headerStyle' => $hBg],
                ['id' => "{$tablePrefix}_col_total", 'header' => 'Tổng tiền', 'value' => 'row.Total', 'width' => '13%', 'align' => 'right', 'format' => 'number', 'headerStyle' => $hBg],
            ],
            'customRows' => [
                [
                    'id' => $typeSubId,
                    'scope' => 'group',
                    'level' => 0,
                    'className' => 'product-subtotal-row',
                    'cells' => self::productTotalCells("{$tablePrefix}_type_sub", 'group.sum', '#f8fafc'),
                ],
                [
                    'id' => $grandTotalId,
                    'scope' => 'table',
                    'level' => 0,
                    'className' => 'product-total-row',
                    'cells' => self::productTotalCells("{$tablePrefix}_grand", 'aggregate.rows.sum', '#e2e8f0'),
                ],
                [
                    'id' => $dateSubId,
                    'scope' => 'group',
                    'level' => 1,
                    'enabledBy' => 'parameters.p_group_by_date',
                    'className' => 'product-subtotal-row',
                    'cells' => self::productTotalCells($dateLabelId, 'group.sum', '#f8fafc', preserveLabelId: true),
                ],
            ],
        ];
    }

    private static function productTotalCells(string $idPrefix, string $aggPrefix, string $bg, bool $preserveLabelId = false): array
    {
        $style = ['fontWeight' => 'bold', 'textAlign' => 'right', 'backgroundColor' => $bg, 'whiteSpace' => 'nowrap'];
        $labelId = $preserveLabelId ? $idPrefix : "{$idPrefix}_label";

        return [
            ['id' => $labelId, 'type' => 'text', 'content' => 'Tổng tiền', 'colspan' => 5, 'align' => 'right', 'className' => 'subtotal-label', 'style' => $style],
            ['id' => "{$idPrefix}_amount", 'type' => 'binding', 'binding' => "{$aggPrefix}.Amount", 'colspan' => 1, 'align' => 'right', 'format' => 'number', 'className' => 'subtotal-amount', 'style' => $style],
            ['id' => "{$idPrefix}_discount", 'type' => 'binding', 'binding' => "{$aggPrefix}.DiscountAmount", 'colspan' => 1, 'align' => 'right', 'format' => 'number', 'className' => 'subtotal-discount', 'style' => $style],
            ['id' => "{$idPrefix}_total", 'type' => 'binding', 'binding' => "{$aggPrefix}.Total", 'colspan' => 1, 'align' => 'right', 'format' => 'number', 'className' => 'subtotal-value', 'style' => $style],
        ];
    }

    private static function commonHeaderCss(): string
    {
        return <<<'CSS'
/* pms-number-format:legacy-comma */
body { color: #0f172a; font-family: Roboto, "DejaVu Sans", Arial, Helvetica, sans-serif; font-size: 9px; margin: 0 auto; }
.hotel-header, .report-header-band .hotel-header { display: table !important; width: 100% !important; table-layout: fixed !important; min-height: 64px; }
.hotel-logo, .report-header-band .hotel-logo { display: table-cell !important; width: 165px !important; vertical-align: middle !important; }
.hotel-logo img, .hotel-logo-image { max-width: 115px; max-height: 54px; object-fit: contain; }
.hotel-information, .report-header-band .hotel-information { display: table-cell !important; width: auto !important; vertical-align: middle !important; line-height: 1.8; font-size: 9.5px; text-align: right !important; }
.hotel-information .date-label { margin-left: 16px; }
.header-divider { margin: 0 0 6px; border: 0; border-top: 1px solid #475569; }
h1 { margin: 0; text-align: center; font-size: 16px; line-height: 1.3; font-weight: 700; }
.report-period { margin: 4px 0 8px; text-align: center; font-size: 9.5px; }
CSS;
    }

    private static function invoiceCss(): string
    {
        return self::commonHeaderCss()."\n".<<<'CSS'
.hk-invoices-summary-table, .hk-invoices-detail-table, .hk-product-summary-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
.hk-invoices-summary-table th, .hk-invoices-summary-table td, .hk-invoices-detail-table th, .hk-invoices-detail-table td, .hk-product-summary-table th, .hk-product-summary-table td { border: 1px solid #94a3b8 !important; padding: 3px 4px; font-size: 8.5px; line-height: 1.25; vertical-align: middle; overflow-wrap: anywhere; }
.hk-invoices-summary-table th, .hk-invoices-detail-table th, .hk-product-summary-table th { background: #e2e8f0; color: #0f172a; font-weight: 700; text-align: center; }
.hk-invoices-detail-table th, .hk-invoices-detail-table td { font-size: 9px; padding: 4px 5px; }
.hk-bill-bar-row td, .hk-bill-bar-cell { background: #ffffff !important; border-top: 1.5px solid #475569 !important; padding: 4px 6px !important; }
.hk-bill-bar { display: table; width: 100%; table-layout: fixed; font-size: 9px; }
.hk-bill-bar .hk-bill-item { display: table-cell; vertical-align: middle; width: 16%; }
.hk-bill-bar .hk-bill-guest { width: 27%; }
.hk-bill-bar .hk-bill-reason { width: 17%; color: #334155; }
.hk-bill-bar .hk-bill-room { width: 11%; }
.hk-bill-bar .hk-bill-user { width: 15%; }
.hk-bill-bar .hk-bill-time { width: 14%; text-align: right; }
.status-group-cell { background: #f8fafc !important; color: #0f172a !important; font-weight: 700; text-align: left !important; }
.date-group-cell { font-weight: 700; text-align: left !important; }
.invoice-subtotal-row td { background: #e2e8f0 !important; font-weight: 700; }
.status-subtotal-row td { background: #f1f5f9 !important; font-weight: 700; }
.invoice-total-row td { background: #cbd5e1 !important; font-weight: 700; }
.product-summary-title { margin: 14px 0 6px; text-align: center; font-size: 13px; font-weight: 700; }
.hk-product-summary-table { width: 62%; margin: 0 auto; }
.hk-invoices-summary-table td:nth-child(6) { white-space: pre-line; }
@media print { thead { display: table-header-group; } tr { break-inside: avoid; } }
CSS;
    }

    private static function productCss(): string
    {
        return self::commonHeaderCss()."\n".<<<'CSS'
.hk-product-report-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
.hk-product-report-table th, .hk-product-report-table td { border: 1px solid #94a3b8 !important; padding: 4px 5px; font-size: 9px; line-height: 1.25; vertical-align: middle; overflow-wrap: anywhere; }
.hk-product-report-table th { background: #e2e8f0; color: #0f172a; font-weight: 700; text-align: center; }
.type-group-cell { color: #dc2626 !important; background: #ffffff !important; font-weight: 700; text-align: left !important; }
.date-group-cell { color: #1e293b !important; background: #f1f5f9 !important; font-weight: 700; text-align: left !important; }
.product-subtotal-row td { background: #f8fafc !important; font-weight: 700; }
.product-total-row td { background: #e2e8f0 !important; font-weight: 700; }
@media print { thead { display: table-header-group; } tr { break-inside: avoid; } }
CSS;
    }
}
