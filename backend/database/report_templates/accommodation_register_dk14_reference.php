<?php

use App\Services\TemplateRendererService;

return new class
{
    public function definition(): array
    {
        return [
            'report' => 'ACCOMMODATION_REGISTER_DK14_REFERENCE',
            'name' => 'Sổ đăng ký lưu trú (ĐK 14) - Mẫu chuẩn',
            'page_size' => 'A4',
            'page_orientation' => 'landscape',
            'margin_top' => 6,
            'margin_bottom' => 6,
            'margin_left' => 5,
            'margin_right' => 5,
            'version' => '1.0',
            'content_html' => $this->html(),
            'content_json' => $this->blocks(),
            'css' => $this->css(),
        ];
    }

    public function html(): string
    {
        return <<<'HTML'
<div class="report-header">
  <div class="hotel-header">
    <div class="hotel-logo">{{hotel.logo}}</div>
    <div class="hotel-information">
      <div><b>Địa Chỉ:</b> {{hotel.address}}</div>
      <div><b>Người Dùng:</b> {{report.generated_by}} &nbsp;&nbsp; <b>Ngày In:</b> {{report.generated_at}}</div>
    </div>
  </div>
  <hr class="header-divider">
  <h1>SỔ ĐĂNG KÝ LƯU TRÚ (MẪU ĐK 14)</h1>
  <p class="period"><b>Từ Ngày Đến:</b> {{parameters.p_from_date}} &nbsp; ~ &nbsp; <b>Đến Ngày:</b> {{parameters.p_to_date}}</p>
</div>
<table class="dk14-table">
  <colgroup>
    <col style="width:3%"><col style="width:6%"><col style="width:4%"><col style="width:12%"><col style="width:4%">
    <col style="width:7%"><col style="width:8%"><col style="width:7%"><col style="width:9%"><col style="width:7%">
    <col style="width:7%"><col style="width:7%"><col style="width:11%"><col style="width:8%">
  </colgroup>
  <thead>
    <tr>
      <th>STT</th>
      <th>Mã ĐK</th>
      <th>Phòng</th>
      <th>Họ Và Tên</th>
      <th>Giới Tính</th>
      <th>Ngày Sinh</th>
      <th>Loại Giấy Tờ</th>
      <th>Số Giấy Tờ</th>
      <th>Quốc Tịch</th>
      <th>Ngày Đến</th>
      <th>Ngày Đi</th>
      <th>Số Đêm</th>
      <th>Địa Chỉ / Tỉnh Thành</th>
      <th>Mục Đích / Visa</th>
    </tr>
  </thead>
  <tbody>
    <tr class="pms-detail-row" data-source="rows">
      <td class="center" data-pms-value-type="number">{{row.STT}}</td>
      <td class="center" data-pms-value-type="string">{{row.BookingCode}}</td>
      <td class="center" data-pms-value-type="string">{{row.NumOfRoom}}</td>
      <td class="left" data-pms-value-type="string">{{row.FullName}}</td>
      <td class="center" data-pms-value-type="string">{{row.Gender}}</td>
      <td class="center" data-pms-value-type="string">{{row.Birthday}}</td>
      <td class="center" data-pms-value-type="string">{{row.KindOfPaper}}</td>
      <td class="center" data-pms-value-type="string">{{row.PassPort}}</td>
      <td class="left" data-pms-value-type="string">{{row.NationalityCode}}</td>
      <td class="center" data-pms-value-type="string">{{row.ArrivalDate}}</td>
      <td class="center" data-pms-value-type="string">{{row.DepartureDate}}</td>
      <td class="num" data-pms-value-type="number">{{row.ActualNumOfDays|number}}</td>
      <td class="left" data-pms-value-type="string">{{row.Address}}</td>
      <td class="center" data-pms-value-type="string">{{row.lydoluutru}}</td>
    </tr>
  </tbody>
  <tfoot>
    <tr class="report-total-row">
      <td colspan="11" class="right">Tổng Số Khách Đăng Ký</td>
      <td class="num" data-pms-value-type="number">{{summary.row_count}}</td>
      <td colspan="2"></td>
    </tr>
  </tfoot>
</table>
HTML;
    }

    public function blocks(): array
    {
        return [
            'header' => [
                ['id' => 'dk14_header', 'type' => 'text', 'content' => '<div class="hotel-header"><div class="hotel-logo">{{hotel.logo}}</div><div class="hotel-information"><div><b>Địa Chỉ:</b> {{hotel.address}}</div><div><b>Người Dùng:</b> {{report.generated_by}} &nbsp;&nbsp; <b>Ngày In:</b> {{report.generated_at}}</div></div></div>'],
                ['id' => 'dk14_div', 'type' => 'divider', 'content' => '<hr class="header-divider">'],
                ['id' => 'dk14_title', 'type' => 'text', 'content' => '<h1>SỔ ĐĂNG KÝ LƯU TRÚ (MẪU ĐK 14)</h1>', 'style' => ['textAlign' => 'center']],
                ['id' => 'dk14_period', 'type' => 'text', 'content' => '<p class="period"><b>Từ Ngày Đến:</b> {{parameters.p_from_date}} &nbsp; ~ &nbsp; <b>Đến Ngày:</b> {{parameters.p_to_date}}</p>', 'style' => ['textAlign' => 'center']],
            ],
            'detail' => [[
                'id' => 'dk14_table', 'type' => 'table', 'dataSource' => 'rows', 'tableType' => 'dynamic', 'tableStyle' => 'grid',
                'columns' => [
                    ['header' => 'STT', 'value' => 'row.STT', 'width' => '3%', 'align' => 'center'],
                    ['header' => 'Mã ĐK', 'value' => 'row.BookingCode', 'width' => '6%', 'align' => 'center'],
                    ['header' => 'Phòng', 'value' => 'row.NumOfRoom', 'width' => '4%', 'align' => 'center'],
                    ['header' => 'Họ Và Tên', 'value' => 'row.FullName', 'width' => '12%', 'align' => 'left'],
                    ['header' => 'Giới Tính', 'value' => 'row.Gender', 'width' => '4%', 'align' => 'center'],
                    ['header' => 'Ngày Sinh', 'value' => 'row.Birthday', 'width' => '7%', 'align' => 'center'],
                    ['header' => 'Loại Giấy Tờ', 'value' => 'row.KindOfPaper', 'width' => '8%', 'align' => 'center'],
                    ['header' => 'Số Giấy Tờ', 'value' => 'row.PassPort', 'width' => '7%', 'align' => 'center'],
                    ['header' => 'Quốc Tịch', 'value' => 'row.NationalityCode', 'width' => '9%', 'align' => 'left'],
                    ['header' => 'Ngày Đến', 'value' => 'row.ArrivalDate', 'width' => '7%', 'align' => 'center'],
                    ['header' => 'Ngày Đi', 'value' => 'row.DepartureDate', 'width' => '7%', 'align' => 'center'],
                    ['header' => 'Số Đêm', 'value' => 'row.ActualNumOfDays', 'width' => '7%', 'align' => 'right', 'format' => 'number'],
                    ['header' => 'Địa Chỉ / Tỉnh Thành', 'value' => 'row.Address', 'width' => '11%', 'align' => 'left'],
                    ['header' => 'Mục Đích / Visa', 'value' => 'row.lydoluutru', 'width' => '8%', 'align' => 'center'],
                ],
            ]],
            'footer' => [],
        ];
    }

    public function registrationTableHtml(): string
    {
        $columns = $this->registrationTableBlock()['columns'];
        $html = '<table class="dk14-table"><colgroup>';
        foreach ($columns as $column) {
            $html .= '<col style="width:'.$column['width'].'">';
        }
        $html .= <<<'HTML'
</colgroup><thead>
<tr>
  <th rowspan="2">STT</th><th rowspan="2">Họ Và Tên Khách Lưu Trú</th>
  <th colspan="2">Ngày, Tháng, Năm Sinh</th><th rowspan="2">Quốc Tịch</th>
  <th rowspan="2">CC/CCCD/HC<br>Số, Ngày Cấp, Nơi Cấp</th><th rowspan="2">Nơi Thường Trú</th>
  <th colspan="2">Thời Gian Lưu Trú</th><th rowspan="2">Số Buồng/Phòng</th>
  <th rowspan="2">Người Thông Báo Và Thời Gian</th><th rowspan="2">Cán Bộ Tiếp Nhận</th><th rowspan="2">Ghi Chú</th>
</tr>
<tr><th>Nam</th><th>Nữ</th><th>Đến</th><th>Đi</th></tr>
</thead><tbody><tr class="pms-detail-row" data-source="rows">
HTML;
        foreach ($columns as $column) {
            $type = $column['value'] === 'row.STT' ? 'number' : 'string';
            $html .= '<td class="'.$column['align'].'" data-pms-value-type="'.$type.'">{{'.$column['value'].'}}</td>';
        }

        return $html.'</tr></tbody><tfoot><tr class="report-total-row">'
            .'<td colspan="12" class="right">Tổng Số Khách Đăng Ký</td>'
            .'<td class="num" data-pms-value-type="number">{{summary.row_count}}</td>'
            .'</tr></tfoot></table>';
    }

    public function registrationTableBlock(): array
    {
        $fields = [
            ['STT', 'STT', '3%', 'center'],
            ['Họ Và Tên Khách Lưu Trú', 'FullName', '12%', 'left'],
            ['Nam', 'MaleBirthday', '7%', 'center'],
            ['Nữ', 'FemaleBirthday', '7%', 'center'],
            ['Quốc Tịch', 'FirstNameNationality', '7%', 'left'],
            ['CC/CCCD/HC', 'IdentityDocument', '9%', 'left'],
            ['Nơi Thường Trú', 'Address', '9%', 'left'],
            ['Đến', 'ArrivalStamp', '8%', 'center'],
            ['Đi', 'DepartureStamp', '8%', 'center'],
            ['Số Buồng/Phòng', 'NumOfRoom', '6%', 'center'],
            ['Người Thông Báo Và Thời Gian', 'NotificationContact', '10%', 'left'],
            ['Cán Bộ Tiếp Nhận', 'NotificationRecipient', '9%', 'left'],
            ['Ghi Chú', 'RegistrationRemarks', '5%', 'left'],
        ];
        $columns = array_map(static fn ($field) => [
            'header' => $field[0], 'value' => 'row.'.$field[1], 'width' => $field[2], 'align' => $field[3],
            'headerStyle' => ['textAlign' => 'center'],
        ], $fields);

        return [
            'id' => 'dk14_table', 'type' => 'table', 'dataSource' => 'rows', 'tableType' => 'dynamic', 'tableStyle' => 'grid',
            'tableClassName' => 'dk14-table', 'hasTwoTierHeader' => true,
            'topHeader' => [
                ['label' => '', 'colspan' => 2, 'align' => 'center'],
                ['label' => 'Ngày, Tháng, Năm Sinh', 'colspan' => 2, 'align' => 'center'],
                ['label' => '', 'colspan' => 3, 'align' => 'center'],
                ['label' => 'Thời Gian Lưu Trú', 'colspan' => 2, 'align' => 'center'],
                ['label' => '', 'colspan' => 4, 'align' => 'center'],
            ],
            'columns' => $columns,
            'customRows' => [[
                'id' => 'dk14_total', 'scope' => 'table',
                'cells' => [
                    ['type' => 'text', 'content' => 'Tổng Số Khách Đăng Ký', 'colspan' => 12, 'align' => 'right'],
                    ['type' => 'binding', 'binding' => 'summary.row_count', 'format' => 'number', 'align' => 'right'],
                ],
            ]],
        ];
    }

    public function css(): string
    {
        return <<<'CSS'
/* pms-number-format:legacy-comma */
body { font-family: Roboto, Arial, sans-serif; font-size: 12px; color: #0f172a; margin: 0; }
.hotel-header { display: grid; grid-template-columns: 175px 1fr; align-items: center; min-height: 55px; }
.hotel-logo img { max-width: 120px; max-height: 50px; object-fit: contain; }
.hotel-information { text-align: right; line-height: 1.5; }
.header-divider { margin: 4px 0 8px; border: 0; border-top: 1px solid #cbd5e1; }
h1 { margin: 0; text-align: center; font-size: 16px; font-weight: 700; }
.period { margin: 6px 0 10px; text-align: center; }
.dk14-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
.dk14-table th, .dk14-table td { border: 1px solid #cbd5e1; padding: 4px 3px; vertical-align: middle; overflow-wrap: anywhere; }
.dk14-table th { background: #e2e8f0; color: #1e293b; text-align: center; font-weight: 600; }
.dk14-table td.center { text-align: center; }
.dk14-table td.left { text-align: left; }
.dk14-table td.right { text-align: right; font-weight: 600; }
.dk14-table td.num { text-align: right; white-space: nowrap; }
.dk14-table tfoot td { background: #f8fafc; font-weight: 600; }
@media print { thead { display: table-header-group; } tr { break-inside: avoid; } }
CSS;
    }

    public function render(array $data, ?TemplateRendererService $renderer = null): string
    {
        $renderer ??= new TemplateRendererService();
        $d = $this->definition();
        return $renderer->render($this->html(), $this->css(), $data, array_intersect_key($d, array_flip(['page_size', 'page_orientation', 'margin_top', 'margin_bottom', 'margin_left', 'margin_right'])));
    }
};
