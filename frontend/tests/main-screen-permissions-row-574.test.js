import test from 'node:test'
import assert from 'node:assert/strict'
import { canOpenScreen, filterMenuByPermission } from '../src/utils/screen-permissions.js'

// Task 574 / 579: các màn hình chính (sơ đồ phòng, phòng trống, kế hoạch phòng, tìm kiếm chung...) có quyền riêng,
// role không check thì không vào được dù vẫn vào được module Lễ tân / Đặt phòng.
const user = (permissions) => ({ isSuperAdmin: false, isAdmin: false, permissions })
// 08/12 v3: Đặt phòng (Sales) có quyền vào phân hệ riêng fo.reservation.view
const base = ['fo.frontdesk.view', 'fo.booking.view', 'fo.reservation.view']

const TABS = {
  'room-map': 'fo.room_map.view',
  available: 'fo.room_availability.view',
  'room-plan': 'fo.room_plan.view',
  search: 'fo.general_search.view',
  'manage-rooms': 'fo.room_manage.view',
  'shift-work': 'fo.shift_work.view',
}

for (const [tab, code] of Object.entries(TABS)) {
  test(`row 574: tab ${tab} cần quyền ${code}`, () => {
    for (const path of ['/frontdesk', '/reservation']) {
      assert.equal(canOpenScreen(user(base), path, { tab }), false, `${path} thiếu ${code}`)
      assert.equal(canOpenScreen(user([...base, code]), path, { tab }), true, `${path} có ${code}`)
    }
  })
}

test('row 574: vào module không chọn tab thì mặc định là Sơ đồ phòng và cần quyền Sơ đồ phòng', () => {
  assert.equal(canOpenScreen(user(base), '/frontdesk'), false)
  assert.equal(canOpenScreen(user([...base, 'fo.room_map.view']), '/frontdesk'), true)
  assert.equal(canOpenScreen(user(base), '/housekeeping'), false) // thiếu hk.view
})

test('row 579: role bỏ quyền Phòng trống / Kế hoạch phòng thì menu Lễ tân không còn các mục đó', () => {
  const menu = [
    { name: 'Kiểm Tra Phòng Trống', route: '/frontdesk?tab=available' },
    { name: 'Kế Hoạch Phòng', route: '/frontdesk?tab=room-plan' },
    { name: 'Sơ Đồ Phòng', route: '/frontdesk?tab=room-map' },
  ]
  const onlyMap = user([...base, 'fo.room_map.view'])
  assert.deepEqual(filterMenuByPermission(menu, onlyMap).map(item => item.name), ['Sơ Đồ Phòng'])
})

test('row 574: Thông tin khách hàng vẫn theo quyền fo.guest.view, không lẫn với Tìm kiếm chung', () => {
  assert.equal(canOpenScreen(user([...base, 'fo.room_map.view', 'fo.general_search.view']), '/frontdesk', { tab: 'customers' }), false)
  assert.equal(canOpenScreen(user([...base, 'fo.room_map.view', 'fo.guest.view']), '/frontdesk', { tab: 'customers' }), true)
})

import { readFileSync } from 'node:fs'
const read = (path) => readFileSync(new URL(path, import.meta.url), 'utf8').replace(/\r\n/g, '\n')

test('row 574: Vai trò & Phân quyền có nút Quản lý màn hình để xem / sửa / xóa màn hình', () => {
  const role = read('../src/pages/system/components/RoleManageTab.vue')
  assert.match(role, /data-testid="manage-screens-btn"/)
  assert.match(role, /<PermissionScreensModal/)
  const modal = read('../src/pages/system/components/PermissionScreensModal.vue')
  assert.match(modal, /fetchPermissionScreens/)
  assert.match(modal, /updatePermissionScreen/)
  assert.match(modal, /deletePermissionScreen/)
  const service = read('../src/services/company-service.js')
  assert.match(service, /export const deletePermissionScreen/)
})
