// Dữ liệu thật đưa vào mẫu đã chọn ở Định nghĩa khách sạn › Mẫu in (không gọi API để test được bằng node).
import { printLogoHtml } from './booking-confirmation-template.js'
import { worksheetParts } from './hk-print-templates.js'

export const PRINT_SLOTS = {
  invoice: 'INVOICE',
  worksheet: 'ROOM_MORNING_WORKSHEET',
  breakfast: 'BREAKFAST_TICKET',
  registrationCard: 'REGISTRATION_CARD',
}

export function escapeHtml(value) {
  return String(value ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]))
}

const number = (value, digits = 0) => (Number(value) || 0).toLocaleString('en-US', { maximumFractionDigits: digits })

function hotelData(hotel = {}) {
  return {
    name: escapeHtml(hotel.name || hotel.hotel_name),
    address: escapeHtml(hotel.address),
    phone: escapeHtml(hotel.phone),
    email: escapeHtml(hotel.email),
    website: escapeHtml(hotel.website),
    logo: printLogoHtml(hotel.logo_url),
  }
}

/** Hóa đơn thanh toán: data là kết quả của /checkout/invoice-print. */
export function buildInvoiceTemplateData(data = {}, showPrice = true) {
  const header = data?.header || {}
  const summary = data?.summary || {}
  const money = value => (showPrice ? number(value) : '')
  const [year = '', month = '', day = ''] = String(data?.printed_date || '').split('-')
  const services = (data?.services || []).map(line => ({
    date: escapeHtml(line.date),
    name: [escapeHtml(line.description), ...(line.items || []).map(item => `- ${escapeHtml(item.name)} (${number(item.quantity, 2)})`)].join('<br>'),
    room: escapeHtml(line.room_number),
    quantity: '1',
    price: money(line.amount),
    amount: money(line.amount),
  }))
  const payments = (data?.payments || []).map(payment => ({
    date: escapeHtml(payment.date),
    time: '',
    ref: '',
    method: escapeHtml(payment.description),
    description: escapeHtml(payment.description),
    amount: money(payment.amount),
  }))
  const code = escapeHtml(header.booking_code)
  // Danh sách trống vẫn in một dòng trắng như tờ có sẵn.
  const blankRow = { date: '&nbsp;' }
  return {
    hotel: hotelData(data?.hotel),
    customer: { name: escapeHtml(header.guest_name), address: escapeHtml(header.address) },
    booking: {
      code,
      ta_com: escapeHtml(header.company_name),
      room: escapeHtml(header.room_number),
      checkin_date: header.arrival_date || '',
      checkout_date: header.departure_date || '',
      services: services.length ? services : [blankRow],
      payments: payments.length ? payments : [blankRow],
    },
    payment: {
      total: money(summary.total),
      paid: money(summary.paid),
      balance: money(summary.balance),
      amount_in_words: showPrice ? escapeHtml(summary.amount_in_words) : '',
    },
    invoice: {
      folio_label: header.folio ? `${code} - ${escapeHtml(header.folio)}` : code,
      net: money(summary.net),
      service_charge: money(summary.service_charge),
      tax: money(summary.tax),
      day: String(Number(day) || ''),
      month: String(Number(month) || ''),
      year,
      cashier: escapeHtml(data?.cashier),
    },
  }
}

/** Phiếu làm phòng: mỗi nhóm phân công là một tờ. */
export function buildWorksheetTemplatePages({ sheets, cols, engShiftName, dateStr, legendHtml }) {
  return worksheetParts({ sheets, cols }).map(part => ({
    worksheet: {
      shift: escapeHtml(engShiftName),
      date: dateStr,
      staff: part.staffHtml,
      total_rooms: String(part.totalRooms),
      table: part.tableHtml,
      legend: legendHtml,
    },
  }))
}

/** Phiếu ăn sáng: mỗi phiếu là một ô. */
export function buildBreakfastTemplatePages({ coupons, hotel = {}, formatDate = d => d }) {
  const hotelInfo = hotelData(hotel)
  // Chưa có logo thì in tên khách sạn ở góc phiếu như tờ có sẵn.
  if (!hotelInfo.logo) hotelInfo.logo = hotelInfo.name
  return (coupons || []).map(c => ({
    hotel: hotelInfo,
    breakfast: {
      booking_info: escapeHtml(c.booking_info),
      room_number: escapeHtml(c.room_number),
      date: escapeHtml(formatDate(c.date)),
      guest_name: escapeHtml(c.guest_name),
    },
  }))
}

/** Phiếu đăng ký lưu trú: cùng nguồn dữ liệu với tờ có sẵn ở màn Đăng ký. */
export function buildRegistrationCardTemplateData({ printData = {}, rooms = null, showPrice = true } = {}) {
  const booking = printData.booking || {}
  const shownRooms = rooms || printData.rooms || []
  const first = shownRooms[0] || {}
  const hotel = hotelData(printData.hotel)
  if (!hotel.logo) hotel.logo = hotel.name
  const join = field => escapeHtml([...new Set(shownRooms.map(r => r[field]).filter(Boolean))].join(', '))
  const sum = field => shownRooms.reduce((total, r) => total + (Number(r[field]) || 0), 0)
  return {
    hotel,
    booking: { code: escapeHtml(booking.booking_code), adults: sum('adults'), children: sum('children') },
    registration: {
      confirmation_no: escapeHtml(booking.booking_code),
      company: escapeHtml(booking.company_name || 'Khách lẻ / FIT'),
      guest_name: escapeHtml(first.customer_name || booking.booking_name),
      phone: escapeHtml(first.phone || booking.booker_phone || '---'),
      email: escapeHtml(first.email || booking.booker_email || '---'),
      special_requests: escapeHtml(booking.special_requests || 'Không có yêu cầu đặc biệt'),
      room_type: join('room_class_name'),
      room_no: join('room_number'),
      arrival_date: escapeHtml(first.arrival_date || booking.arrival_date),
      departure_date: escapeHtml(first.departure_date || booking.departure_date),
      rate_label: showPrice ? 'Giá phòng/đêm' : 'Ăn sáng',
      rate_label_en: showPrice ? 'Room Rate' : 'Breakfast',
      deposit: showPrice ? `${number(printData.summary?.deposit)} VND` : '---',
      staff: escapeHtml(booking.confirmed_by),
      signer: escapeHtml(booking.booking_name),
      rooms: shownRooms.map(r => ({
        room_type: escapeHtml(r.room_class_name),
        room_number: escapeHtml(r.room_number || 'Chưa gán'),
        arrival_date: escapeHtml(r.arrival_date),
        departure_date: escapeHtml(r.departure_date),
        adults: String(r.adults ?? ''),
        children: String(r.children ?? ''),
        rate: showPrice ? `${number(r.rate)} VND` : 'Bao gồm',
      })),
    },
  }
}

/** Nội dung tab xem trước: thanh công cụ + tờ in nằm trong iframe để CSS của mẫu không ảnh hưởng thanh công cụ. */
export function slotPreviewTabHtml(title, html) {
  const width = /size:\s*\w+\s+landscape/.test(html) ? '297mm' : '210mm'
  return `<!DOCTYPE html><html><head><meta charset="utf-8"><title>${escapeHtml(title)}</title>
<style>
  body { margin:0; background:#e2e8f0; }
  .toolbar { position:sticky; top:0; z-index:10; display:flex; align-items:center; justify-content:space-between; padding:8px 16px; background:#1e293b; color:#fff; font:600 13px Roboto,Arial,sans-serif; }
  .toolbar button { padding:6px 14px; border:0; border-radius:6px; background:#0ea5e9; color:#fff; font:600 13px Roboto,Arial,sans-serif; cursor:pointer; }
  iframe { display:block; width:${width}; min-height:297mm; margin:12px auto; border:0; background:#fff; box-shadow:0 1px 4px rgba(15,23,42,.15); }
</style></head><body>
<div class="toolbar"><span>${escapeHtml(title)}</span><button type="button" onclick="var w=document.getElementById('sheet').contentWindow;w.focus();w.print()">In</button></div>
<iframe id="sheet" srcdoc="${escapeHtml(html)}" onload="this.style.height=this.contentDocument.documentElement.scrollHeight+'px'"></iframe>
</body></html>`
}
