<?php

return new class
{
    public function definition(): array
    {
        $blocks = $this->blocks();

        return [
            'report' => 'SALESPERSON_REVENUE_SUMMARY_REFERENCE',
            'name' => 'Báo cáo doanh thu theo người bán',
            'page_size' => 'A4', 'page_orientation' => 'landscape',
            'margin_top' => 6, 'margin_right' => 4, 'margin_bottom' => 6, 'margin_left' => 4,
            'version' => '2.0', 'content_json' => $blocks, 'content_html' => $this->compileBlocks($blocks), 'css' => $this->css(),
        ];
    }

    private function columns(): array
    {
        $definitions = [
            ['SalesPersonCode', 'Mã NV', '6%', 'left', 'text'],
            ['SalesPersonName', 'Người Bán', '13%', 'left', 'text'],
            ['OccupancyRate', 'Công Suất', '6%', 'right', 'percent'],
            ['RoomNights', 'Đêm Phòng', '6%', 'right', 'number'],
            ['FocRoomNights', 'Phòng Miễn Phí', '6%', 'right', 'number'],
            ['GuestQty', 'SL Khách', '6%', 'right', 'number'],
            ['ActualADR', 'Giá Phòng TB', '8%', 'right', 'number'],
            ['RackADR', 'Giá Phòng TB Không FOC', '9%', 'right', 'number'],
            ['RoomRevenue', 'Doanh Thu Phòng', '9%', 'right', 'number'],
            ['FbRevenue', 'Doanh Thu F&B', '7%', 'right', 'number'],
            ['OtherRevenue', 'Doanh Thu Khác', '7%', 'right', 'number'],
            ['RevWithoutTax', 'DT Không Gồm Thuế', '8%', 'right', 'number'],
            ['TotalRevenue', 'Tổng Doanh Thu', '9%', 'right', 'number'],
        ];

        return array_map(static function (array $column, int $index): array {
            [$field, $header, $width, $align, $format] = $column;

            return [
                'id' => 'salesperson_summary_'.$index, 'field' => $field, 'header' => $header,
                'value' => 'row.'.$field, 'width' => $width, 'align' => $align, 'format' => $format,
                'headerStyle' => ['backgroundColor' => '#d9deea', 'border' => '1px solid #aeb5c0', 'textAlign' => 'center', 'fontWeight' => 'bold'],
                'cellStyle' => ['border' => '1px solid #aeb5c0', 'textAlign' => $align, 'padding' => '3px 2px'],
            ];
        }, $definitions, array_keys($definitions));
    }

    private function blocks(): array
    {
        return [
            'header' => [
                ['id' => 'salesperson_summary_hotel', 'type' => 'text', 'content' => '<div class="report-header"><div class="hotel-logo">{{hotel.logo}}</div><div class="hotel-information">Địa chỉ: {{hotel.address}}<br>Người dùng: {{report.generated_by}}<br>Ngày: {{report.generated_at}}</div></div>'],
                ['id' => 'salesperson_summary_title', 'type' => 'text', 'content' => '<h1>BÁO CÁO DOANH THU THEO NGƯỜI BÁN</h1>'],
                ['id' => 'salesperson_summary_period', 'type' => 'text', 'content' => '<p class="period">Từ ngày {{parameters.p_from_date}} đến ngày {{parameters.p_to_date}}</p>'],
            ],
            'detail' => [[
                'id' => 'salesperson_summary_table', 'type' => 'table', 'dataSource' => 'rows', 'tableType' => 'dynamic',
                'tableStyle' => 'grid', 'tableClassName' => 'salesperson-summary-table',
                'columns' => $this->columns(),
                'customRows' => [['scope' => 'table', 'position' => 'footer', 'cells' => $this->totalCells()]],
            ]],
            'footer' => [['id' => 'salesperson_summary_signatures', 'type' => 'text', 'content' => '<div class="signatures"><span>Người lập biểu</span><span>Giám đốc khách sạn</span></div>']],
        ];
    }

    private function totalCells(): array
    {
        return [
            ['type' => 'text', 'content' => 'Tổng Cộng', 'colspan' => 2, 'align' => 'right'],
            ['type' => 'binding', 'binding' => 'totals.OccupancyRate', 'format' => 'percent', 'align' => 'right'],
            ['type' => 'binding', 'binding' => 'totals.RoomNights', 'format' => 'number', 'align' => 'right'],
            ['type' => 'binding', 'binding' => 'totals.FocRoomNights', 'format' => 'number', 'align' => 'right'],
            ['type' => 'binding', 'binding' => 'totals.GuestQty', 'format' => 'number', 'align' => 'right'],
            ['type' => 'binding', 'binding' => 'totals.ActualADR', 'format' => 'number', 'align' => 'right'],
            ['type' => 'binding', 'binding' => 'totals.RackADR', 'format' => 'number', 'align' => 'right'],
            ['type' => 'binding', 'binding' => 'totals.RoomRevenue', 'format' => 'number', 'align' => 'right'],
            ['type' => 'binding', 'binding' => 'totals.FbRevenue', 'format' => 'number', 'align' => 'right'],
            ['type' => 'binding', 'binding' => 'totals.OtherRevenue', 'format' => 'number', 'align' => 'right'],
            ['type' => 'binding', 'binding' => 'totals.RevWithoutTax', 'format' => 'number', 'align' => 'right'],
            ['type' => 'binding', 'binding' => 'totals.TotalRevenue', 'format' => 'number', 'align' => 'right'],
        ];
    }

    public function html(): string
    {
        return $this->compileBlocks($this->blocks());
    }

    private function compileBlocks(array $bands): string
    {
        $html = '';
        foreach (['header', 'detail', 'footer'] as $band) {
            $html .= '<div class="report-'.$band.'-band">';
            foreach ($bands[$band] ?? [] as $block) {
                if (($block['type'] ?? '') === 'text') {
                    $html .= (string) ($block['content'] ?? '');
                }
                if (($block['type'] ?? '') === 'table') {
                    $html .= $this->compileTable($block);
                }
            }
            $html .= '</div>';
        }

        return $html;
    }

    private function compileTable(array $block): string
    {
        $columns = $block['columns'] ?? [];
        $html = '<table class="'.htmlspecialchars((string) ($block['tableClassName'] ?? 'report-table'), ENT_QUOTES, 'UTF-8').'"><colgroup>';
        foreach ($columns as $column) {
            $html .= '<col style="width:'.htmlspecialchars((string) ($column['width'] ?? 'auto'), ENT_QUOTES, 'UTF-8').'">';
        }
        $html .= '</colgroup><thead><tr>';
        foreach ($columns as $column) {
            $html .= '<th>'.($column['header'] ?? '').'</th>';
        }
        $html .= '</tr></thead><tbody><tr class="pms-detail-row" data-source="'.($block['dataSource'] ?? 'rows').'">';
        foreach ($columns as $column) {
            $format = (string) ($column['format'] ?? '');
            $value = (string) ($column['value'] ?? '');
            if ($format === 'number') {
                $value .= '|number';
            } elseif ($format === 'percent') {
                $value .= '|percent';
            }
            $numAttr = in_array($format, ['number', 'percent'], true) ? ' data-pms-value-type="number"' : '';
            $noTranslate = ($column['field'] ?? '') === 'SalesPersonName' ? ' data-no-translate' : '';
            $drillAttr = ($column['field'] ?? '') === 'SalesPersonName' ? ' data-pms-drill="{{row.DrillPayload}}" style="cursor:pointer;color:#0369a1;text-decoration:underline"' : '';
            $html .= '<td class="'.htmlspecialchars((string) ($column['align'] ?? 'left'), ENT_QUOTES, 'UTF-8').'"'.$numAttr.$noTranslate.$drillAttr.'>{{'.$value.'}}</td>';
        }
        $html .= '</tr></tbody>';
        foreach ($block['customRows'] ?? [] as $row) {
            $html .= '<tfoot><tr class="total">';
            foreach ($row['cells'] ?? [] as $cell) {
                $format = (string) ($cell['format'] ?? '');
                $numAttr = in_array($format, ['number', 'percent'], true) ? ' data-pms-value-type="number"' : '';
                $align = htmlspecialchars((string) ($cell['align'] ?? 'right'), ENT_QUOTES, 'UTF-8');
                $content = ($cell['type'] ?? '') === 'binding'
                    ? '{{'.($cell['binding'] ?? '').($format !== '' ? '|'.$format : '').'}}'
                    : (string) ($cell['content'] ?? '');
                $html .= '<td class="'.$align.'" colspan="'.max(1, (int) ($cell['colspan'] ?? 1)).'"'.$numAttr.'>'.$content.'</td>';
            }
            $html .= '</tr></tfoot>';
        }

        return $html.'</table>';
    }

    public function css(): string
    {
        return 'body{font-family:Roboto,"DejaVu Sans",Arial,sans-serif}.report-header{display:flex;justify-content:space-between;min-height:50px}.hotel-logo img{max-width:120px;max-height:45px;object-fit:contain}.hotel-information{text-align:right;font-size:10.5px;line-height:1.5}h1{text-align:center;font-size:16px;margin:8px 0 3px}.period{text-align:center;font-style:italic;font-size:11px}.salesperson-summary-table{width:100%;table-layout:fixed;border-collapse:collapse;font-size:9.5px}.salesperson-summary-table th,.salesperson-summary-table td{border:1px solid #aeb5c0;padding:3px 2px;vertical-align:middle;word-break:break-word}.salesperson-summary-table thead th{background:#d9deea;text-align:center;vertical-align:middle;font-weight:bold}.salesperson-summary-table td.right{text-align:right}.salesperson-summary-table td.left{text-align:left}.salesperson-summary-table tfoot td{background:#d9deea;font-weight:bold}.signatures{display:flex;justify-content:space-around;margin-top:24px;font-size:10px;font-weight:bold}@media print{thead{display:table-header-group}tr{break-inside:avoid}}';
    }
};
