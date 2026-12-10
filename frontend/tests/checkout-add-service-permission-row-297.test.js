import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

const source = readFileSync(new URL('../src/pages/frontdesk/CheckoutPage.vue', import.meta.url), 'utf8').replace(/\r\n/g, '\n')
const buttonOf = testId => source.match(new RegExp(`<button[^>]*data-testid="${testId}"[^>]*>`))

// Phân quyền màn hình 08/12: nút trong màn Hóa đơn theo quyền chức năng fo.bill.<chức năng>, không có quyền thì tô xám.
test('TC_LT_22 dòng 297 (task 473, 08/12): nút Thêm Dịch Vụ theo quyền chức năng Thêm dịch vụ, không có quyền thì tô xám', () => {
  const button = buttonOf('checkout-add-service-btn')
  assert.ok(button, 'nút Thêm Dịch Vụ phải có data-testid="checkout-add-service-btn"')
  assert.match(button[0], /:disabled="[^"]*!invoiceCan\('service_add'\)"/)
  assert.match(button[0], /@click="openAddServiceModal"/)
})

test('TC_LT_22 dòng 297 (task 473, 08/12): nút Thanh Toán theo quyền chức năng Thanh toán, không có quyền thì tô xám', () => {
  const button = buttonOf('checkout-pay-btn')
  assert.ok(button, 'nút Thanh Toán phải có data-testid="checkout-pay-btn"')
  assert.match(button[0], /:disabled="!invoiceCan\('pay'\)"/)
  assert.match(button[0], /@click="openPaymentModal"/)
})
