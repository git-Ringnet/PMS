/**
 * Task 572 (note 03/12): màn Đăng ký in "Xác nhận đặt phòng" theo mẫu đã chọn ở
 * Định nghĩa khách sạn › Mẫu in (vị trí BOOKING_CONFIRMATION), không dùng mẫu viết cứng.
 * Hàm này ráp dữ liệu thật của đăng ký (cùng nguồn với mẫu cũ) vào đúng tên biến mẫu thiết kế dùng
 * (hotel.*, customer.*, booking.lines[] -> item.*, payment.*, confirmation.*).
 */
export const BOOKING_CONFIRMATION_SLOT = 'BOOKING_CONFIRMATION'
export const SLOT_TEMPLATE_TYPES = ['confirmation_vn', 'confirmation_eng']

export function usesBookingConfirmationSlot(type) {
  return SLOT_TEMPLATE_TYPES.includes(type)
}

const pad = (n) => String(n).padStart(2, '0')
const WEEKDAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday']

export function printedAtLabel(now = new Date()) {
  const h = now.getHours()
  const h12 = h % 12 === 0 ? 12 : h % 12
  return `${WEEKDAYS[now.getDay()]}, ${pad(now.getDate())}/${pad(now.getMonth() + 1)}/${now.getFullYear()} ${pad(h12)}:${pad(now.getMinutes())}:${pad(now.getSeconds())} ${h < 12 ? 'AM' : 'PM'}`
}

export function printLogoHtml(path) {
  const value = String(path || '')
  if (!value) return ''
  const src = /^(https?:|blob:|data:|\/)/.test(value) ? value : `/${value}`
  return `<img src="${src}" style="height: 70px;" alt="Logo">`
}

export function buildBookingConfirmationTemplateData({ printData = {}, services = null, showPrice = true, now = new Date() } = {}) {
  const hotel = printData.hotel || {}
  const booking = printData.booking || {}
  const summary = printData.summary || {}
  const rooms = printData.rooms || []
  const shownServices = Array.isArray(services) ? services : (printData.services || [])
  const money = (value) => (showPrice ? (Number(value) || 0).toLocaleString('en-US') : '---')

  const roomLines = (printData.room_lines || []).map(line => ({
    checkin: line.checkin || '',
    checkout: line.checkout || '',
    service: line.service || '',
    room_number: line.room_number || '',
    quantity: String(line.quantity ?? ''),
    nights: String(line.nights ?? ''),
    guests: String(line.guests ?? ''),
    unit_price: money(line.unit_price),
    amount: money(line.amount),
  }))
  // Dịch vụ bổ sung được chọn in (giống mẫu cũ: chỉ các dòng không phải tiền phòng)
  const serviceLines = shownServices.filter(s => !s.is_room).map(s => ({
    checkin: s.date || '',
    checkout: '',
    service: s.name || '',
    room_number: s.room_number || '',
    quantity: String(s.quantity ?? ''),
    nights: '1',
    guests: '',
    unit_price: money(s.unit_price),
    amount: money(s.amount),
  }))

  const total = shownServices.reduce((sum, s) => sum + (Number(s.amount) || 0), 0)
  const deposit = Number(summary.deposit) || 0

  return {
    hotel: {
      name: hotel.name || '',
      address: hotel.address || '',
      phone: hotel.phone || '',
      fax: '',
      email: hotel.email || '',
      website: hotel.website || '',
      logo: printLogoHtml(hotel.logo_url),
    },
    customer: {
      name: booking.booker_name || booking.booking_name || '',
      phone: booking.booker_phone || '',
      fax: '',
      email: booking.booker_email || '',
      id_card: '',
    },
    booking: {
      code: booking.booking_code || '',
      date: booking.confirm_date || '',
      checkin_date: booking.arrival_date || '',
      checkout_date: booking.departure_date || '',
      nights: booking.nights ?? '',
      adults: rooms.reduce((sum, r) => sum + (Number(r.adults) || 0), 0),
      children: rooms.reduce((sum, r) => sum + (Number(r.children) || 0), 0),
      lines: [...roomLines, ...serviceLines],
    },
    payment: {
      total: money(total),
      deposit: money(deposit),
      balance: money(Math.max(0, total - deposit)),
      method: booking.payment_method || '',
    },
    confirmation: {
      from: booking.confirmed_by || '',
      company: booking.company_name || '',
      printed_at: printedAtLabel(now),
      payment_method: booking.payment_method || '',
      guarantee_status: '',
      notes: booking.notes || '',
      room_note: booking.special_requests || '',
      tour_code: booking.tour_code || '',
      confirmed_by: booking.confirmed_by || '',
      contact_person: booking.booker_name || '',
      contact_phone: booking.booker_phone || '',
      contact_email: booking.booker_email || '',
      invoice_company: booking.company_name || '',
      invoice_tax_code: booking.company_tax_code || '',
      invoice_address: booking.company_address || '',
      invoice_email: booking.company_email || '',
      bank_account_name: hotel.bank_account_name || '',
      bank_account_number: hotel.bank_account_number || '',
      bank_name: hotel.bank_name || '',
      transfer_content: booking.booking_code ? `${booking.booking_code} ${booking.booking_name || ''}`.trim() : '',
      breakfast_yes_box: '☐',
      breakfast_no_box: '☐',
      vat_yes_box: '☐',
      vat_no_box: '☐',
    },
  }
}
