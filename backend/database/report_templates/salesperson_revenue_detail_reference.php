<?php

return new class
{
    public function definition(): array
    {
        $blocks = $this->blocks();

        return [
            'report' => 'SALESPERSON_REVENUE_DETAIL_REFERENCE',
            'name' => 'Báo cáo chi tiết doanh thu theo người bán',
            'page_size' => 'A4', 'page_orientation' => 'landscape',
            'margin_top' => 6, 'margin_right' => 4, 'margin_bottom' => 6, 'margin_left' => 4,
            'version' => '2.0', 'content_json' => $blocks, 'content_html' => $this->compileBlocks($blocks), 'css' => $this->css(),
        ];
    }

    private function columns(): array
    {
        $definitions = [
            ['BookingCode', 'Mã ĐK', '5%', 'center', 'text'],
            ['BookingName', 'Tên Đăng Ký', '9%', 'left', 'text'],
            ['ArrivalDate', 'Ngày Đến', '5%', 'center', 'text'],
            ['DepartureDate', 'Ngày Đi', '5%', 'center', 'text'],
            ['RoomNights', 'Đêm Phòng', '4%', 'right', 'number'],
            ['FocRoomNights', 'FOC', '3%', 'right', 'number'],
            ['Adults', 'NL', '3%', 'right', 'number'],
            ['Children', 'TE', '3%', 'right', 'number'],
            ['CompanyName', 'Công Ty', '9%', 'left', 'text'],
            ['MarketSegment', 'Thị Trường', '6%', 'center', 'text'],
            ['ArrOriginal', 'Giá TB Không FOC', '7%', 'right', 'number'],
            ['Arr', 'Giá Phòng TB', '7%', 'right', 'number'],
            ['RoomRevenue', 'DT Phòng', '7%', 'right', 'number'],
            ['FbRevenue', 'DT F&B', '6%', 'right', 'number'],
            ['OtherRevenue', 'DT Khác', '6%', 'right', 'number'],
            ['TotalRevenue', 'Tổng Doanh Thu', '8%', 'right', 'number'],
            ['UserCreatedName', 'Người Tạo', '7%', 'left', 'text'],
        ];

        return array_map(static function (array $column, int $index): array {
            [$field, $header, $width, $align, $format] = $column;

            return [
                'id' => 'salesperson_detail_'.$index, 'field' => $field, 'header' => $header,
                'value' => 'row.'.$field, 'width' => $width, 'align' => $align, 'format' => $format,
                'headerStyle' => ['backgroundColor' => '#d9deea', 'border' => '1px solid #aeb5c0', 'textAlign' => 'center', 'fontWeight' => 'bold'],
                'cellStyle' => ['border' => '1px solid #aeb5c0', 'textAlign' => $align, 'padding' => '2px 2px'],
            ];
        }, $definitions, array_keys($definitions));
    }

    private function blocks(): array
    {
        return [
            'header' => [
                ['id' => 'salesperson_detail_hotel', 'type' => 'text', 'content' => '<div class="report-header"><div class="hotel-logo">{{hotel.logo}}</div><div class="hotel-information">Địa chỉ: {{hotel.address}}<br>Người dùng: {{report.generated_by}}<br>Ngày: {{report.generated_at}}</div></div>'],
                ['id' => 'salesperson_detail_title', 'type' => 'text', 'content' => '<h1>BÁO CÁO CHI TIẾT DOANH THU THEO NGƯỜI BÁN</h1>'],
                ['id' => 'salesperson_detail_period', 'type' => 'text', 'content' => '<p class="period">Từ ngày {{parameters.p_from_date}} đến ngày {{parameters.p_to_date}}</p>'],
            ],
            'detail' => [[
                'id' => 'salesperson_detail_table', 'type' => 'table', 'dataSource' => 'rows', 'tableType' => 'dynamic',
                'tableStyle' => 'grid', 'tableClassName' => 'salesperson-detail-table',
                'groups' => [
                    ['id' => 'salesperson_group', 'field' => 'SalesPersonName', 'label' => 'Người bán: {{row.SalesPersonName}}', 'sort' => 'ASC'],
                ],
                'columns' => $this->columns(),
                'customRows' => [
                    [
                        'scope' => 'group', 'level' => 0, 'className' => 'salesperson-subtotal-row',
                        'cells' => [
                            ['type' => 'text', 'content' => 'Tổng nhóm ({{row.SalesPersonName}}):', 'colspan' => 4, 'align' => 'right'],
                            ['type' => 'binding', 'binding' => 'group.sum.RoomNights', 'format' => 'number', 'align' => 'right'],
                            ['type' => 'binding', 'binding' => 'group.sum.FocRoomNights', 'format' => 'number', 'align' => 'right'],
                            ['type' => 'binding', 'binding' => 'group.sum.Adults', 'format' => 'number', 'align' => 'right'],
                            ['type' => 'binding', 'binding' => 'group.sum.Children', 'format' => 'number', 'align' => 'right'],
                            ['type' => 'text', 'content' => '', 'colspan' => 4, 'align' => 'center'],
                            ['type' => 'binding', 'binding' => 'group.sum.RoomRevenue', 'format' => 'number', 'align' => 'right'],
                            ['type' => 'binding', 'binding' => 'group.sum.FbRevenue', 'format' => 'number', 'align' => 'right'],
                            ['type' => 'binding', 'binding' => 'group.sum.OtherRevenue', 'format' => 'number', 'align' => 'right'],
                            ['type' => 'binding', 'binding' => 'group.sum.TotalRevenue', 'format' => 'number', 'align' => 'right'],
                            ['type' => 'text', 'content' => '', 'align' => 'left'],
                        ],
                    ],
                    [
                        'scope' => 'table', 'position' => 'footer',
                        'cells' => [
                            ['type' => 'text', 'content' => 'Tổng Cộng ({{aggregate.rows.count}} booking):', 'colspan' => 4, 'align' => 'right'],
                            ['type' => 'binding', 'binding' => 'aggregate.rows.sum.RoomNights', 'format' => 'number', 'align' => 'right'],
                            ['type' => 'binding', 'binding' => 'aggregate.rows.sum.FocRoomNights', 'format' => 'number', 'align' => 'right'],
                            ['type' => 'binding', 'binding' => 'aggregate.rows.sum.Adults', 'format' => 'number', 'align' => 'right'],
                            ['type' => 'binding', 'binding' => 'aggregate.rows.sum.Children', 'format' => 'number', 'align' => 'right'],
                            ['type' => 'text', 'content' => '', 'colspan' => 4, 'align' => 'center'],
                            ['type' => 'binding', 'binding' => 'aggregate.rows.sum.RoomRevenue', 'format' => 'number', 'align' => 'right'],
                            ['type' => 'binding', 'binding' => 'aggregate.rows.sum.FbRevenue', 'format' => 'number', 'align' => 'right'],
                            ['type' => 'binding', 'binding' => 'aggregate.rows.sum.OtherRevenue', 'format' => 'number', 'align' => 'right'],
                            ['type' => 'binding', 'binding' => 'aggregate.rows.sum.TotalRevenue', 'format' => 'number', 'align' => 'right'],
                            ['type' => 'text', 'content' => '', 'align' => 'left'],
                        ],
                    ],
                ],
            ]],
            'footer' => [['id' => 'salesperson_detail_signatures', 'type' => 'text', 'content' => '<div class="signatures"><span>Người lập biểu</span><span>Giám đốc khách sạn</span></div>']],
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
        $groups = $block['groups'] ?? [];
        $html = '<table class="'.htmlspecialchars((string) ($block['tableClassName'] ?? 'report-table'), ENT_QUOTES, 'UTF-8').'"><colgroup>';
        foreach ($columns as $column) {
            $html .= '<col style="width:'.htmlspecialchars((string) ($column['width'] ?? 'auto'), ENT_QUOTES, 'UTF-8').'">';
        }
        $html .= '</colgroup><thead><tr>';
        foreach ($columns as $column) {
            $html .= '<th>'.($column['header'] ?? '').'</th>';
        }
        $html .= '</tr></thead>';
        $source = htmlspecialchars((string) ($block['dataSource'] ?? 'rows'), ENT_QUOTES, 'UTF-8');
        $html .= '<tbody class="pms-grouped-rows" data-source="'.$source.'" data-group-configured="1">';
        foreach ($groups as $level => $group) {
            $field = htmlspecialchars((string) ($group['field'] ?? ''), ENT_QUOTES, 'UTF-8');
            $sort = htmlspecialchars((string) ($group['sort'] ?? 'ASC'), ENT_QUOTES, 'UTF-8');
            $html .= '<tr class="pms-group-header" data-group-level="'.$level.'" data-group-field="'.$field.'" data-group-sort="'.$sort.'"><td colspan="'.count($columns).'">'.($group['label'] ?? '').'</td></tr>';
        }
        $html .= '<tr class="pms-detail-row">';
        foreach ($columns as $column) {
            $format = (string) ($column['format'] ?? '');
            $value = (string) ($column['value'] ?? '');
            if ($format === 'number') {
                $value .= '|number';
            }
            $field = (string) ($column['field'] ?? '');
            $numAttr = $format === 'number' ? ' data-pms-value-type="number"' : ($field === 'BookingCode' ? ' data-pms-value-type="text"' : '');
            $noTranslate = in_array($field, ['BookingName', 'CompanyName', 'UserCreatedName'], true) ? ' data-no-translate' : '';
            $html .= '<td class="'.htmlspecialchars((string) ($column['align'] ?? 'left'), ENT_QUOTES, 'UTF-8').'"'.$numAttr.$noTranslate.'>{{'.$value.'}}</td>';
        }
        $html .= '</tr>';
        foreach ($block['customRows'] ?? [] as $row) {
            if (($row['scope'] ?? 'table') !== 'group') {
                continue;
            }
            $level = max(0, (int) ($row['level'] ?? 0));
            $html .= '<tr class="pms-group-custom-row '.htmlspecialchars((string) ($row['className'] ?? ''), ENT_QUOTES, 'UTF-8').'" data-group-level="'.$level.'">';
            foreach ($row['cells'] ?? [] as $cell) {
                $format = (string) ($cell['format'] ?? '');
                $numAttr = $format === 'number' ? ' data-pms-value-type="number"' : '';
                $align = htmlspecialchars((string) ($cell['align'] ?? 'right'), ENT_QUOTES, 'UTF-8');
                $content = ($cell['type'] ?? '') === 'binding'
                    ? '{{'.($cell['binding'] ?? '').($format !== '' ? '|'.$format : '').'}}'
                    : (string) ($cell['content'] ?? '');
                $html .= '<td class="'.$align.'" colspan="'.max(1, (int) ($cell['colspan'] ?? 1)).'"'.$numAttr.'>'.$content.'</td>';
            }
            $html .= '</tr>';
        }
        $html .= '</tbody>';
        foreach ($block['customRows'] ?? [] as $row) {
            if (($row['scope'] ?? 'table') !== 'table') {
                continue;
            }
            $html .= '<tfoot><tr class="total">';
            foreach ($row['cells'] ?? [] as $cell) {
                $format = (string) ($cell['format'] ?? '');
                $numAttr = $format === 'number' ? ' data-pms-value-type="number"' : '';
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
        return 'body{font-family:Roboto,"DejaVu Sans",Arial,sans-serif}.report-header{display:flex;justify-content:space-between;min-height:50px}.hotel-logo img{max-width:120px;max-height:45px;object-fit:contain}.hotel-information{text-align:right;font-size:10.5px;line-height:1.5}h1{text-align:center;font-size:16px;margin:8px 0 3px}.period{text-align:center;font-style:italic;font-size:11px}.salesperson-detail-table{width:100%;table-layout:fixed;border-collapse:collapse;font-size:9.5px;line-height:1.15}.salesperson-detail-table th,.salesperson-detail-table td{border:1px solid #aeb5c0;padding:2px 2px;vertical-align:middle;overflow-wrap:anywhere}.salesperson-detail-table th{background:#d9deea;text-align:center;vertical-align:middle;font-weight:bold}.salesperson-detail-table .pms-group-header td{background:#f1f5f9;font-weight:bold;text-align:left;color:#0f172a}.salesperson-detail-table .pms-group-custom-row td{background:#eef2f7;font-weight:bold}.salesperson-detail-table td.right{text-align:right}.salesperson-detail-table td.center{text-align:center}.salesperson-detail-table td.left{text-align:left}.salesperson-detail-table tfoot td{background:#d9deea;font-weight:bold}.signatures{display:flex;justify-content:space-around;margin-top:24px;font-size:10px;font-weight:bold}@media print{thead{display:table-header-group}tr{break-inside:avoid}}';
    }
};
