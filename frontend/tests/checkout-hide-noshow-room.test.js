import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { isCheckedOutRecord } from '../src/utils/checkout-status.js'

// Chạy đúng biểu thức lọc phòng của màn Hóa đơn.
const source = readFileSync(new URL('../src/pages/frontdesk/CheckoutPage.vue', import.meta.url), 'utf8')
const expression = source.match(/const includeRoom = ([\s\S]*?)\n\s+if \(\(!roomNo/)[1]
const includeRoom = (register, status, { isPartialCheckoutView = false, isVirtualRoom = false } = {}) => {
  const r = { status }
  return new Function('activeFilter', 'r', 'roomIsCheckedOut', 'isPartialCheckoutView', 'isVirtualRoom', `return ${expression}`)(
    { register }, r, isCheckedOutRecord(r), isPartialCheckoutView, isVirtualRoom,
  )
}

test('Hóa đơn: phòng noshow (status 4) không hiển thị ở mọi nhóm đăng ký', () => {
  for (const register of ['old', 'current', 'virtual']) {
    assert.equal(includeRoom(register, 4), false)
    assert.equal(includeRoom(register, 4, { isVirtualRoom: true }), false)
  }
})

test('Hóa đơn: Đăng ký cũ vẫn hiển thị phòng đã check out, hủy và khách check out lẻ', () => {
  assert.equal(includeRoom('old', 2), true)
  assert.equal(includeRoom('old', 3), true)
  assert.equal(includeRoom('old', 1, { isPartialCheckoutView: true }), true)
  assert.equal(includeRoom('old', 0), false)
  assert.equal(includeRoom('current', 1), true)
})
