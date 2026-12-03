import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { savedColumnLayout } from '../src/utils/checkout-column-filters.js'

// Dòng 476 (note 03/12): ẩn hiện / sắp xếp cột màn Hóa đơn lưu xong, đăng xuất đăng nhập lại phải giữ.
// localStorage bị xóa hết khóa pms_* khi phiên trả 401 (http.js), nên cấu hình lưu theo user trên server.
const DEFAULTS = [{ key: 'date' }, { key: 'service' }, { key: 'amount' }]

test('row 476: the server user setting wins over the browser copy', () => {
  const settings = { checkout_columns: { service: [{ key: 'amount', visible: true }, { key: 'date', visible: false }] } }
  assert.deepEqual(savedColumnLayout(settings, 'service', null, DEFAULTS), [
    { key: 'amount', visible: true }, { key: 'date', visible: false }, { key: 'service', visible: true },
  ])
})

test('row 476: without a server setting the browser copy is used, then the defaults', () => {
  const local = JSON.stringify([{ key: 'service', visible: false }])
  assert.deepEqual(savedColumnLayout({}, 'service', local, DEFAULTS)[0], { key: 'service', visible: false })
  assert.deepEqual(savedColumnLayout(null, 'payment', 'not json', DEFAULTS), DEFAULTS.map(c => ({ key: c.key, visible: true })))
})

test('row 476: the invoice page saves the column layout to the user settings on the server', () => {
  const source = readFileSync(new URL('../src/pages/frontdesk/CheckoutPage.vue', import.meta.url), 'utf8')
  assert.match(source, /authStore\.updateUserSettings\(\{ checkout_columns:/)
  assert.match(source, /savedColumnLayout\(authStore\.settings, 'service'/)
  assert.match(source, /savedColumnLayout\(authStore\.settings, 'payment'/)
})

test('row 476 (tắt bật nhiều cột liên tiếp): the server reply of a save never overwrites columns the user is editing', () => {
  const source = readFileSync(new URL('../src/pages/frontdesk/CheckoutPage.vue', import.meta.url), 'utf8')
  assert.match(source, /watch\(\(\) => authStore\.settings\?\.checkout_columns, \(saved\) => \{\s*if \(columnLayoutTouched \|\| !saved\) return/)
  assert.match(source, /columnLayoutTouched = true/)
})
