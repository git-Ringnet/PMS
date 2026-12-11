<?php

/**
 * Mẫu in mặc định cho các vị trí ở Định nghĩa khách sạn › Mẫu in.
 * Dựng lại đúng tờ in có sẵn của phần mềm, tên / logo lấy theo từng khách sạn.
 */
$template = static fn (string $code, string $slot, string $group, string $name, string $html, string $css, array $margins): array => [
    'slot' => $slot,
    'attributes' => [
        'group' => $group,
        'name' => $name,
        'report' => $code,
        'page_size' => 'A4',
        'page_orientation' => 'portrait',
        'margin_top' => $margins[0],
        'margin_right' => $margins[1],
        'margin_bottom' => $margins[2],
        'margin_left' => $margins[3],
        'content_json' => ['header' => [], 'detail' => [['id' => strtolower($code), 'type' => 'text', 'content' => $html, 'style' => null]], 'footer' => []],
        'content_html' => '<div class="report-detail-band"><div id="' . strtolower($code) . '">' . $html . '</div></div>',
        'css' => $css,
        'version' => '1.0',
    ],
];

$invoiceHtml = <<<'HTML'
<div class="ckinv">
<table class="ckinv-hotel"><tbody><tr><td class="ckinv-logo">{{hotel.logo}}</td><td><div>{{hotel.name}}</div><div>Địa chỉ: {{hotel.address}}</div><div>Email: {{hotel.email}}</div><div>SĐT: {{hotel.phone}}</div></td></tr></tbody></table>
<div class="ckinv-title">HÓA ĐƠN THANH TOÁN</div>
<table class="ckinv-info"><tbody>
<tr><td style="width:14%">Tên khách:</td><td style="width:22%">{{customer.name}}</td><td style="width:12%">Ngày đến:</td><td style="width:18%">{{booking.checkin_date}}</td><td style="width:12%">Folio:</td><td style="width:22%" class="ckinv-right">{{invoice.folio_label}}</td></tr>
<tr><td>Địa chỉ:</td><td>{{customer.address}}</td><td>Ngày đi:</td><td>{{booking.checkout_date}}</td><td>Phòng:</td><td class="ckinv-right">{{booking.room}}</td></tr>
<tr><td>TA/Công ty:</td><td colspan="5">{{booking.ta_com}}</td></tr>
</tbody></table>
<div class="ckinv-section">DỊCH VỤ</div>
<table class="ckinv-table"><thead><tr><th style="width:17%">Ngày</th><th>Mô tả</th><th style="width:15%">Phòng</th><th style="width:18%">Số tiền</th></tr></thead><tbody>
<tr class="pms-detail-row" data-source="booking.services"><td class="ckinv-center">{{service.date}}</td><td>{{service.name}}</td><td class="ckinv-center">{{service.room}}</td><td class="ckinv-right">{{service.amount}}</td></tr>
</tbody></table>
<table class="ckinv-totals"><tbody><tr><td class="ckinv-words"><div>Bằng chữ:</div><div>{{payment.amount_in_words}}</div></td><td style="width:42%"><table class="ckinv-sum"><tbody>
<tr><td>Tổng tiền trước thuế phí:</td><td class="ckinv-right">{{invoice.net}}</td></tr>
<tr><td>Phí:</td><td class="ckinv-right">{{invoice.service_charge}}</td></tr>
<tr><td>Thuế:</td><td class="ckinv-right">{{invoice.tax}}</td></tr>
<tr class="ckinv-strong"><td>TỔNG TIỀN:</td><td class="ckinv-right">{{payment.total}}</td></tr>
</tbody></table></td></tr></tbody></table>
<div class="ckinv-section">THANH TOÁN</div>
<table class="ckinv-table"><thead><tr><th style="width:17%">Ngày</th><th>Mô tả</th><th style="width:18%">Số tiền</th></tr></thead><tbody>
<tr class="pms-detail-row" data-source="booking.payments"><td class="ckinv-center">{{payment.date}}</td><td>{{payment.description}}</td><td class="ckinv-right">{{payment.amount}}</td></tr>
</tbody></table>
<table class="ckinv-totals"><tbody><tr><td></td><td style="width:42%"><table class="ckinv-sum"><tbody>
<tr class="ckinv-strong"><td>THANH TOÁN:</td><td class="ckinv-right">{{payment.paid}}</td></tr>
<tr class="ckinv-strong"><td>SỐ DƯ:</td><td class="ckinv-right">{{payment.balance}}</td></tr>
</tbody></table></td></tr></tbody></table>
<table class="ckinv-sign"><tbody><tr><td><div>&nbsp;</div><div>Chữ ký của Khách</div></td><td><div>...., ngày {{invoice.day}} tháng {{invoice.month}} năm {{invoice.year}}</div><div>Chữ ký của Thu ngân</div><div class="ckinv-cashier">{{invoice.cashier}}</div></td></tr></tbody></table>
</div>
HTML;

$invoiceCss = <<<'CSS'
.ckinv{font-family:'Times New Roman',Times,serif;color:#000;font-size:13px;line-height:1.35}
.ckinv table{width:100%;border-collapse:collapse;margin:0}
.ckinv th,.ckinv td{border:0;padding:3px 4px;vertical-align:top;background:none;color:#000;text-align:left}
.ckinv .ckinv-logo{width:112px;padding:0}
.ckinv .ckinv-logo img{width:96px!important;height:80px!important;object-fit:contain}
.ckinv .ckinv-hotel td{line-height:1.6}
.ckinv .ckinv-title{text-align:center;font-size:24px;font-weight:700;margin:18px 0 22px}
.ckinv .ckinv-info{margin-bottom:14px}
.ckinv .ckinv-section{font-weight:700;font-size:14px;margin:6px 0 8px}
.ckinv .ckinv-table th,.ckinv .ckinv-table td{border:1px solid #000;padding:3px 5px;vertical-align:middle}
.ckinv .ckinv-table th{font-weight:700;text-align:center}
.ckinv td.ckinv-center{text-align:center}
.ckinv td.ckinv-right{text-align:right;white-space:nowrap}
.ckinv .ckinv-totals{margin:12px 0 8px}
.ckinv td.ckinv-words{padding-top:24px;font-size:12px;line-height:2.2}
.ckinv .ckinv-sum td{padding:3px 2px;font-size:12px}
.ckinv .ckinv-strong td{font-weight:700;font-size:13px}
.ckinv .ckinv-sign{margin-top:18px}
.ckinv .ckinv-sign td{width:50%;text-align:center}
.ckinv .ckinv-cashier{margin-top:80px}
CSS;

$worksheetHtml = <<<'HTML'
<div class="hkws">
<table class="hkws-head"><tbody><tr><td><div class="hkws-title">ROOM ATTENDANT {{worksheet.shift}} WORKSHEET</div><div class="hkws-sub">PMS HOTEL HOUSEKEEPING SYSTEM</div></td><td class="hkws-meta"><div>DATE: <strong>{{worksheet.date}}</strong></div><div>SHIFT: <strong class="hkws-shift">{{worksheet.shift}}</strong></div></td></tr></tbody></table>
<table class="hkws-box"><tbody><tr><td>HOUSEKEEPING ATTENDANT: {{worksheet.staff}}</td><td class="hkws-meta">TOTAL ROOMS: <strong>{{worksheet.total_rooms}}</strong></td></tr></tbody></table>
<div class="hkws-table">{{worksheet.table}}</div>
<div class="hkws-legend"><div class="hkws-legend-title">BẢNG GIẢI THÍCH KÝ HIỆU / STATUS LEGEND:</div><div class="hkws-legend-grid">{{worksheet.legend}}</div></div>
</div>
HTML;

$worksheetCss = <<<'CSS'
.hkws{font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#0f172a;line-height:1.3}
.hkws table{margin:0}
.hkws th{color:#0f172a;background:#f1f5f9}
.hkws .hkws-head td{border:0;padding:0 0 8px;vertical-align:bottom}
.hkws .hkws-head{border-bottom:2px solid #0f172a;margin-bottom:12px}
.hkws .hkws-title{font-size:15px;font-weight:800;text-transform:uppercase;letter-spacing:.5px}
.hkws .hkws-sub{font-size:9px;color:#475569;margin-top:2px}
.hkws td.hkws-meta{text-align:right;font-size:10px}
.hkws .hkws-shift{color:#0284c7}
.hkws .hkws-box{border:1px solid #e2e8f0;background:#f8fafc;margin-bottom:12px}
.hkws .hkws-box td{border:0;padding:8px 12px;font-size:11px}
.hkws .hkws-legend{margin-top:15px;border-top:1px dashed #cbd5e1;padding-top:10px}
.hkws .hkws-legend-title{font-size:9px;font-weight:700;color:#475569;margin-bottom:6px;text-transform:uppercase}
.hkws .hkws-legend-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:6px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;padding:8px 12px}
CSS;

$breakfastHtml = <<<'HTML'
<div class="bfc">
<table class="bfc-head"><tbody><tr><td class="bfc-logo">{{hotel.logo}}</td><td class="bfc-title"><div class="bfc-vi">PHIẾU ĂN SÁNG</div><div class="bfc-en">BREAKFAST COUPON</div></td></tr></tbody></table>
<div class="bfc-body"><div class="bfc-line">{{breakfast.booking_info}}</div><div><span class="bfc-label">Phòng / Room:</span><span class="bfc-room">{{breakfast.room_number}}</span></div><div class="bfc-line"><span class="bfc-label">Ngày / Date:</span><span class="bfc-date">{{breakfast.date}}</span></div></div>
<div class="bfc-foot"><div>• Áp dụng cho khách lưu trú tại khách sạn / Applied to guest in-house only</div><div>• Mỗi khách hàng sử dụng 01 phiếu trong 01 ngày / One coupon per guest per day</div><div>• Chúc quý khách ngon miệng / Enjoy your meal</div></div>
</div>
HTML;

$breakfastCss = <<<'CSS'
.bfc{height:220px;border:2px solid #000;padding:10px;box-sizing:border-box;display:flex;flex-direction:column;justify-content:space-between;background:#fff;color:#000;font-family:Roboto,-apple-system,sans-serif;line-height:1.3}
.bfc table{margin:0;border-bottom:2px solid #000}
.bfc td{border:0;padding:0 0 6px;vertical-align:middle}
.bfc .bfc-logo{width:110px;font-weight:900;font-size:11px;text-transform:uppercase}
.bfc .bfc-logo img{height:32px!important;max-width:100px;object-fit:contain}
.bfc td.bfc-title{text-align:right}
.bfc .bfc-vi{font-weight:900;font-size:13px}
.bfc .bfc-en{font-weight:800;font-size:10px;color:#555;margin-top:2px}
.bfc .bfc-body{flex:1;display:flex;flex-direction:column;justify-content:center;gap:6px;text-align:center;padding:8px 0}
.bfc .bfc-line{border-bottom:1px dotted #888;padding-bottom:3px;font-size:11px;font-weight:600}
.bfc .bfc-label{font-size:10px;font-weight:400;color:#666;text-transform:uppercase;margin-right:4px}
.bfc .bfc-room{font-weight:900;font-size:20px;letter-spacing:1px}
.bfc .bfc-date{font-weight:900;font-size:13px}
.bfc .bfc-foot{font-size:8.5px;color:#555;font-style:italic;border-top:1px solid #ccc;padding-top:4px}
CSS;

$registrationHtml = <<<'HTML'
<div class="regc">
<table class="regc-plain"><tbody><tr><td class="regc-logo">{{hotel.logo}}</td><td class="regc-contact"><div>📞 {{hotel.phone}}</div><div>🌐 {{hotel.website}}</div></td></tr></tbody></table>
<div class="regc-title">PHIẾU ĐĂNG KÝ LƯU TRÚ</div><div class="regc-title-en">GUEST REGISTRATION CARD</div>
<table class="regc-line"><tbody><tr><td class="regc-label">Số Đặt Phòng/ Booking Code:</td><td class="regc-fill"><strong>{{registration.confirmation_no}}</strong></td><td class="regc-label">Công ty/ TA/Com:</td><td class="regc-fill">{{registration.company}}</td></tr></tbody></table>
<table class="regc-line"><tbody><tr><td class="regc-label">Tên Khách / Guest Name :</td><td class="regc-fill"><strong>{{registration.guest_name}}</strong></td></tr></tbody></table>
<table class="regc-line"><tbody><tr><td class="regc-label">Số điện thoại/ Contact No.:</td><td class="regc-fill">{{registration.phone}}</td><td class="regc-label">Email Address:</td><td class="regc-fill">{{registration.email}}</td></tr></tbody></table>
<table class="regc-line"><tbody><tr><td class="regc-label">Yêu Cầu đặc biệt/ Special Request:</td><td class="regc-fill"><em>{{registration.special_requests}}</em></td></tr></tbody></table>
<table class="regc-grid"><thead>
<tr><th rowspan="2" style="width:24%">Loại Phòng<br><em>Room Type</em></th><th rowspan="2" style="width:14%">Số Phòng<br><em>Room No.</em></th><th rowspan="2" style="width:14%">Ngày Đến<br><em>Arrival</em></th><th rowspan="2" style="width:14%">Ngày Đi<br><em>Departure</em></th><th colspan="2" style="width:16%">Số Khách<br><em>No. of Guest</em></th><th rowspan="2" style="width:18%">{{registration.rate_label}}<br><em>{{registration.rate_label_en}}</em></th></tr>
<tr><th>Adult</th><th>Child</th></tr></thead><tbody>
<tr class="pms-detail-row" data-source="registration.rooms"><td class="regc-left"><strong>{{room.room_type}}</strong></td><td><strong class="regc-room">{{room.room_number}}</strong></td><td>{{room.arrival_date}}</td><td>{{room.departure_date}}</td><td>{{room.adults}}</td><td>{{room.children}}</td><td><strong>{{room.rate}}</strong></td></tr>
<tr><td rowspan="2" class="regc-left"><strong>Hình thức thanh toán/</strong><br><em>Payment Method</em></td><td colspan="3" class="regc-left">☐ Tiền mặt / Cash</td><td colspan="3" class="regc-left">☐ Thẻ / Credit Card</td></tr>
<tr><td colspan="3" class="regc-left">☑ Chuyển khoản / Bank Transfer</td><td colspan="3" class="regc-left">☐ Khác / Others</td></tr>
<tr><td class="regc-left"><strong>Đặt cọc/</strong><br><em>Deposited</em></td><td colspan="6" class="regc-left"><strong>{{registration.deposit}}</strong></td></tr>
<tr><td class="regc-left"><strong>Số lượng CCCD</strong><br><em>No.of ID/Passport</em></td><td colspan="6"></td></tr>
<tr class="regc-tall"><td class="regc-left"><strong>Trả CCCD/ Passport</strong><br><em>Returned ID/Passport</em></td><td colspan="2"></td><td><strong>Chữ ký khách hàng</strong><br><em>Guest's signature</em></td><td colspan="2"></td><td><strong>Nhân viên / Staff</strong><br><em>Staff signature</em></td></tr>
</tbody></table>
<div class="regc-terms">
<p><strong>Tiếng Việt:</strong> Khách sạn không chịu trách nhiệm về tài sản có giá trị và tiền bạc trong khu vực công cộng và trong phòng ở. Quý khách vui lòng tự bảo quản tài sản có giá trị và tiền bạc trong két sắt an toàn đã được trang bị trong phòng. Cá nhân, tổ chức ký xác nhận trên Mẫu Đăng Ký này đồng ý tuân theo mọi quy định của Khách sạn và tự chịu trách nhiệm nếu không tuân thủ các quy định nói trên. Khách sạn có quyền từ chối làm thủ tục nhận khách không tuân thủ các quy định.</p>
<p><em><strong>English:</strong> The signing person, company or association of this Registration Card agrees that the Hotel will not be held responsible for any valuables or money left in public areas of the hotel, or in guest rooms. Guests are advised to utilize the in-room electronic safe, located in each guest room for the safe-keeping of such items. The signing person, company or association agrees to abide by the Hotel rules and regulations, and understands that failure to abide by said regulations will result in the voiding of this contract.</em></p>
<p><strong>Русский:</strong> Лицо, компания или организация, подписавшие настоящую Регистрационную карточку, соглашаются с тем, что отель не несёт ответственности за любые ценные вещи или денежные средства, оставленные в общественных зонах отеля либо в номерах гостей. Гостям рекомендуется использовать электронный сейф, установленный в каждом номере, для безопасного хранения таких предметов. Подписавшее лицо, компания или организация также обязуются соблюдать правила и положения отеля.</p>
</div>
<table class="regc-sign"><tbody><tr><td><strong>Chữ ký nhân viên</strong><br><em>Staff's signature</em><div class="regc-space"></div>{{registration.staff}}</td><td><strong>Chữ ký giám sát</strong><br><em>Supervisor's signature</em><div class="regc-space"></div></td><td><strong>Chữ ký khách hàng</strong><br><em>Guest's signature</em><div class="regc-space"></div>{{registration.signer}}</td></tr></tbody></table>
</div>
HTML;

$registrationCss = <<<'CSS'
.regc{font-family:Arial,'Times New Roman',Roboto,sans-serif;font-size:11px;line-height:1.4;color:#000}
.regc table{margin:0;width:100%;border-collapse:collapse}
.regc th,.regc td{border:0;background:none;color:#000;padding:0}
.regc .regc-logo img{max-height:55px!important;object-fit:contain}
.regc .regc-logo{font-size:16px;font-weight:900;color:#1e3a8a}
.regc td.regc-contact{text-align:right;color:#1e3a8a;font-weight:700}
.regc .regc-title,.regc .regc-title-en{text-align:center;font-weight:700;text-transform:uppercase;font-size:18px;margin-top:10px}
.regc .regc-title-en{font-size:16px;color:#334155;margin:2px 0 12px}
.regc .regc-line{margin-bottom:8px}
.regc td.regc-label{width:1%;white-space:nowrap;font-weight:700;padding-right:8px;vertical-align:bottom}
.regc td.regc-fill{border-bottom:1px solid #000;padding:0 4px 2px}
.regc td.regc-fill + td.regc-label{padding-left:20px}
.regc .regc-grid{margin:12px 0}
.regc .regc-grid th,.regc .regc-grid td{border:1px solid #000;padding:6px;text-align:center}
.regc .regc-grid th{background:#f8fafc;font-weight:700}
.regc .regc-grid th em,.regc .regc-grid td em{font-weight:400;font-size:9.5px}
.regc .regc-grid td.regc-left{text-align:left}
.regc .regc-room{font-size:15px}
.regc .regc-tall td{height:64px;vertical-align:top}
.regc .regc-terms{font-size:9px;line-height:1.55;text-align:justify;color:#1e293b}
.regc .regc-terms p{margin:0 0 6px}
.regc .regc-sign{border-top:1px solid #000}
.regc .regc-sign td{width:33.33%;text-align:center;padding-top:10px;font-size:12px;vertical-align:top}
.regc .regc-space{height:64px}
CSS;

return [
    $template('PRINT_SLOT_DEFAULT_INVOICE', 'INVOICE', 'Invoice', 'Hóa đơn thanh toán (mặc định)', $invoiceHtml, $invoiceCss, [14, 14, 12, 14]),
    $template('PRINT_SLOT_DEFAULT_WORKSHEET', 'ROOM_MORNING_WORKSHEET', 'Room Morning Worksheet', 'Phiếu làm phòng (mặc định)', $worksheetHtml, $worksheetCss, [10, 10, 10, 10]),
    $template('PRINT_SLOT_DEFAULT_BREAKFAST', 'BREAKFAST_TICKET', 'Breakfast Ticket', 'Phiếu ăn sáng (mặc định)', $breakfastHtml, $breakfastCss, [8, 8, 8, 8]),
    $template('PRINT_SLOT_DEFAULT_REGISTRATION_CARD', 'REGISTRATION_CARD', 'Registration Card', 'Phiếu đăng ký lưu trú (mặc định)', $registrationHtml, $registrationCss, [10, 10, 10, 10]),
];
