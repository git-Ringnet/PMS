import test from 'node:test'
import assert from 'node:assert/strict'
import { canOpenScreen, filterMenuByPermission } from '../src/utils/screen-permissions.js'

// Task 473 (note 4/12): user không check View "Hóa đơn phòng" thì không hiển thị màn Hóa đơn,
// dù có quyền thanh toán hoặc Trả phòng.
const user = (permissions) => ({ isSuperAdmin: false, isAdmin: false, permissions })
const fos = user(['fo.frontdesk.view', 'fo.payment.view', 'fo.payment.create'])
const fosWithBill = user(['fo.frontdesk.view', 'fo.bill.view', 'fo.payment.view', 'fo.payment.create'])
const checkoutOnly = user(['fo.frontdesk.view', 'fo.checkout'])

test('row 473: FOS có quyền thanh toán nhưng không có View Hóa đơn thì không mở được tab Hóa đơn', () => {
  assert.equal(canOpenScreen(fos, '/frontdesk', { tab: 'checkout' }), false)
  assert.equal(canOpenScreen(fos, '/reservation', { tab: 'checkout' }), false)
})

test('row 473: chỉ có quyền Trả phòng (không View Hóa đơn) cũng không mở được tab Hóa đơn', () => {
  assert.equal(canOpenScreen(checkoutOnly, '/frontdesk', { tab: 'checkout' }), false)
})

test('row 473: có View Hóa đơn thì mở được tab Hóa đơn', () => {
  assert.equal(canOpenScreen(fosWithBill, '/frontdesk', { tab: 'checkout' }), true)
})

test('row 473: menu Quản Lý Hóa Đơn ẩn khi không có View Hóa đơn', () => {
  const menu = [{ name: 'Quản Lý Hóa Đơn', route: '/frontdesk?tab=checkout' }, { name: 'Sang Ngày', route: '/frontdesk?tab=day-close' }]
  assert.deepEqual(filterMenuByPermission(menu, fos).map(item => item.name), [])
  assert.deepEqual(filterMenuByPermission(menu, fosWithBill).map(item => item.name), ['Quản Lý Hóa Đơn'])
})
