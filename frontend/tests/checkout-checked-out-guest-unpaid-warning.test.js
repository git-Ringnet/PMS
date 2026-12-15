import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

// Phản hồi khách (NV18/705): trả phòng chỉ xét khách đang ở; bill chưa thanh toán của khách đã out không chặn
// nhưng phải cảnh báo trên form xác nhận để lễ tân không quên thu.
const source = readFileSync(new URL('../src/pages/frontdesk/CheckoutPage.vue', import.meta.url), 'utf8')

test('lấy danh sách cảnh báo từ checkout-preview của từng phòng', () => {
  assert.match(source, /const checkedOutGuestUnpaidWarnings = computed\(/)
  assert.match(source, /room\.checked_out_guest_unpaid_bills/)
})

test('form xác nhận hiện cảnh báo và vẫn cho trả phòng', () => {
  assert.match(source, /v-if="!isRestoreCheckout && checkedOutGuestUnpaidWarnings\.length"/)
  assert.match(source, /Khách đã check out còn bill chưa thanh toán \(xem ở Đăng ký cũ\):/)
  assert.match(source, /Bạn vẫn muốn trả phòng\?/)
})

test('cảnh báo không làm bật form chặn "Còn phòng chưa thanh toán"', () => {
  const block = source.slice(source.indexOf('const unpaidRooms = []'), source.indexOf('// Dòng 547'))
  assert.doesNotMatch(block, /checked_out_guest_unpaid_bills/)
})
