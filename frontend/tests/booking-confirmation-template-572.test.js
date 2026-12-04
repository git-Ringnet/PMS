import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { buildBookingConfirmationTemplateData, usesBookingConfirmationSlot } from '../src/utils/booking-confirmation-template.js'

const printData = {
  hotel: { name: 'NAVY HOTEL', phone: '0258.3599.088', logo_url: 'uploads/hotel/logo.png' },
  booking: { booking_code: 'NV21', booking_name: 'TEST CHARGE NOSHOW', booker_name: 'Trần Thị B', booker_phone: '0912345678',
    company_name: 'Công ty Cổ phần Vietravel', confirm_date: '03/09/2026', notes: 'Ghi chú 572', payment_method: 'Chuyển khoản' },
  rooms: [{ adults: 2, children: 1 }],
  room_lines: [{ checkin: '03/09/2026', checkout: '04/09/2026', service: 'Superior Double', room_number: '201', quantity: 1, nights: 1, guests: 3, unit_price: 540000, amount: 540000 }],
  services: [
    { id: 'r1', is_room: true, amount: 540000 },
    { id: 's1', is_room: false, date: '03/09/2026', name: 'Breakfast Child', quantity: 1, unit_price: 90000, amount: 90000 },
  ],
  summary: { deposit: 100000 },
}

test('Task 572: dữ liệu thật của đăng ký vào đúng biến mẫu (không dùng dữ liệu mẫu giả)', () => {
  const data = buildBookingConfirmationTemplateData({ printData })
  assert.equal(data.booking.code, 'NV21')
  assert.equal(data.customer.name, 'Trần Thị B')
  assert.equal(data.confirmation.company, 'Công ty Cổ phần Vietravel')
  assert.equal(data.booking.lines.length, 2)
  assert.deepEqual(data.booking.lines[0], { checkin: '03/09/2026', checkout: '04/09/2026', service: 'Superior Double', room_number: '201',
    quantity: '1', nights: '1', guests: '3', unit_price: '540,000', amount: '540,000' })
  assert.equal(data.booking.lines[1].service, 'Breakfast Child')
  assert.equal(data.payment.total, '630,000')
  assert.equal(data.payment.balance, '530,000')
  assert.equal(data.hotel.logo, '<img src="/uploads/hotel/logo.png" style="height: 70px;" alt="Logo">')
})

test('Task 572: ẩn giá thì các ô tiền hiện ---', () => {
  const data = buildBookingConfirmationTemplateData({ printData, showPrice: false })
  assert.equal(data.booking.lines[0].amount, '---')
  assert.equal(data.payment.total, '---')
})

test('Task 572: chỉ 2 mẫu xác nhận đặt phòng dùng mẫu đã chọn ở Định nghĩa khách sạn', () => {
  assert.ok(usesBookingConfirmationSlot('confirmation_vn'))
  assert.ok(usesBookingConfirmationSlot('confirmation_eng'))
  assert.ok(!usesBookingConfirmationSlot('registration_card'))
})

test('Task 572: màn xem trước in đăng ký gọi mẫu đã chọn (BOOKING_CONFIRMATION)', () => {
  const src = readFileSync(new URL('../src/pages/reservation/components/BookingPrintPreviewModal.vue', import.meta.url), 'utf8')
  assert.ok(src.includes('buildBookingConfirmationTemplateData('))
  assert.ok(src.includes('/print-template-slots/${BOOKING_CONFIRMATION_SLOT}/render'))
})
