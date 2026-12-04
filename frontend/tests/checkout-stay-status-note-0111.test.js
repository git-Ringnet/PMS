import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

import { checkoutStayStatusLabel } from '../src/utils/checkout-stay-status.js'

const today = '03/09/2026'
const label = (status, arrival, departure) => checkoutStayStatusLabel({ status, arrival, departure, systemDate: today })

test('Note 1/11: status 0 -> Due In khi ngày đến = ngày hệ thống, khác -> Reservation', () => {
  assert.equal(label(0, '03/09/2026', '05/09/2026'), 'Due In')
  assert.equal(label(0, '04/09/2026', '05/09/2026'), 'Reservation')
})

test('Note 1/11: status 1 -> Due Out khi ngày đi = ngày hệ thống, khác -> Inhouse', () => {
  assert.equal(label(1, '01/09/2026', '03/09/2026'), 'Due Out')
  assert.equal(label(1, '01/09/2026', '05/09/2026'), 'Inhouse')
})

test('Note 1/11: status 2 -> Check out, 4 -> Noshow', () => {
  assert.equal(label(2, '01/09/2026', '03/09/2026'), 'Check out')
  assert.equal(label(4, '03/09/2026', '04/09/2026'), 'Noshow')
})

test('Thông tin đăng ký không còn ghi cứng In-House; đứng tại phòng lấy ngày của phòng', () => {
  const src = readFileSync(new URL('../src/pages/frontdesk/CheckoutPage.vue', import.meta.url), 'utf8')
  assert.doesNotMatch(src, /<span class="font-semibold text-emerald-600">In-House<\/span>/)
  assert.match(src, /data-testid="registration-status"[^>]*>\{\{ registrationStatus\.label \}\}/)
  assert.match(src, /const departure = rawRoom \? rawRoom\.departure_date : selectedBooking\.value\.departureDate/)
})

test('Hóa đơn tải lại khi màn khác báo booking đã cập nhật, bỏ qua tin của chính nó', () => {
  const src = readFileSync(new URL('../src/pages/frontdesk/CheckoutPage.vue', import.meta.url), 'utf8')
  assert.match(src, /checkoutUpdatesChannel = new BroadcastChannel\('pms-room-updates'\)/)
  // Chỉ bỏ qua tin của Hóa đơn trong chính tab này; Hóa đơn ở tab khác vẫn tải lại (load realtime 2 tab).
  assert.match(src, /payload\.source === 'checkout' && !isFromOtherTab\(payload\)\) return/)
  assert.match(src, /\{ type: 'booking-updated', bookingId, source: 'checkout' \}/)
})
