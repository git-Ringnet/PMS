import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import {
  buildInvoiceTemplateData, buildWorksheetTemplatePages, buildBreakfastTemplatePages,
  buildRegistrationCardTemplateData, slotPreviewTabHtml,
} from '../src/utils/print-slot-data.js'

const read = path => readFileSync(new URL(`../src/${path}`, import.meta.url), 'utf8')

test('Note 11/12: hóa đơn - đủ dòng dịch vụ, thanh toán và ẩn giá', () => {
  const invoice = {
    hotel: { name: 'A & B' }, printed_date: '2026-12-11', cashier: 'LT',
    header: { guest_name: 'Khách <1>', booking_code: 'GAL22', folio: '2' },
    services: [{ date: '11/12/2026', description: 'Minibar', items: [{ name: 'Coca', quantity: 2 }], amount: 90000 }],
    payments: [], summary: { total: 90000, paid: 0, balance: 90000, amount_in_words: 'Chín mươi ngàn' },
  }
  const data = buildInvoiceTemplateData(invoice)
  assert.equal(data.customer.name, 'Khách &lt;1&gt;')
  assert.equal(data.booking.services[0].name, 'Minibar<br>- Coca (2)')
  assert.equal(data.booking.services[0].amount, '90,000')
  assert.equal(data.booking.payments.length, 1)
  assert.equal(data.invoice.folio_label, 'GAL22 - 2')
  const hidden = buildInvoiceTemplateData(invoice, false)
  assert.equal(hidden.booking.services[0].amount, '')
  assert.equal(hidden.payment.total, '')
})

test('Note 11/12: phiếu làm phòng - mỗi nhóm một tờ', () => {
  const pages = buildWorksheetTemplatePages({
    sheets: [{ staffNames: 'An', rooms: [{ room_number: '305', room_type: 'DLX', floor: 3, status: 'OD' }] }, { staffNames: '', rooms: [] }],
    cols: [{ label: 'PHÒNG', is_fixed: true }], engShiftName: 'MORNING', dateStr: '11/12/2026', legendHtml: '',
  })
  assert.equal(pages.length, 2)
  assert.match(pages[0].worksheet.table, /^<table[\s\S]*305[\s\S]*<\/table>$/)
  assert.match(pages[0].worksheet.staff, /An/)
  assert.equal(pages[1].worksheet.total_rooms, '0')
})

test('Note 11/12: phiếu ăn sáng - mỗi phiếu một ô, chưa có logo thì hiện tên khách sạn', () => {
  const pages = buildBreakfastTemplatePages({ coupons: [{ room_number: '101', date: 'x' }, { room_number: '102', date: 'y' }], hotel: { hotel_name: 'KS' }, formatDate: d => d.toUpperCase() })
  assert.deepEqual(pages.map(p => p.breakfast.room_number), ['101', '102'])
  assert.equal(pages[0].breakfast.date, 'X')
  assert.equal(pages[0].hotel.logo, 'KS')
})

test('Note 11/12: phiếu đăng ký - ẩn giá thì không lộ tiền', () => {
  const printData = { booking: { booking_code: 'GAL1' }, rooms: [{ room_number: '101', rate: 500000, adults: 2 }, { room_number: '102', rate: 1, adults: 1 }], summary: { deposit: 700000 } }
  const shown = buildRegistrationCardTemplateData({ printData })
  assert.equal(shown.registration.rooms[0].rate, '500,000 VND')
  assert.equal(shown.registration.room_no, '101, 102')
  assert.equal(shown.booking.adults, 3)
  const hidden = JSON.stringify(buildRegistrationCardTemplateData({ printData, showPrice: false }))
  assert.doesNotMatch(hidden, /500,000|700,000/)
})

test('Note 11/12: các màn in gọi mẫu đã chọn và vẫn giữ tờ có sẵn để dự phòng', () => {
  const checks = [
    ['pages/frontdesk/CheckoutPage.vue', 'PRINT_SLOTS.invoice', '<CheckoutInvoicePaper'],
    ['pages/frontdesk/BreakfastPage.vue', 'PRINT_SLOTS.breakfast', 'buildCouponPreviewHtml('],
    ['pages/housekeeping/components/PrintTasksTab.vue', 'PRINT_SLOTS.worksheet', 'worksheetPagesHtml('],
    ['pages/reservation/RoomMapPage.vue', 'PRINT_SLOTS.worksheet', 'worksheetPagesHtml('],
    ['pages/reservation/components/BookingPrintPreviewModal.vue', 'PRINT_SLOTS.registrationCard', 'template-registration-card'],
  ]
  for (const [path, slot, fallback] of checks) {
    const source = read(path)
    assert.ok(source.includes(slot), path)
    assert.ok(source.includes(fallback), path)
  }
})

test('Note 11/12: tab xem trước theo khổ giấy của mẫu', () => {
  assert.match(slotPreviewTabHtml('T', '<p class="a">size: A4 landscape</p>'), /width:297mm/)
  assert.match(slotPreviewTabHtml('T', '<p class="a">x</p>'), /srcdoc="&lt;p class=&quot;a&quot;&gt;/)
})
