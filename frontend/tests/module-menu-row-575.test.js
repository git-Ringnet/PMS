import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { canOpenScreen, filterMenuByPermission } from '../src/utils/screen-permissions.js'
import { findModuleMenuItem, viewOnlyForLocation, extraModuleMenuEntries } from '../src/utils/module-menu.js'

// Task 575: cấu hình menu cho module - mở thêm màn hình sang module khác, chỉ cho xem.
const read = (path) => readFileSync(new URL(path, import.meta.url), 'utf8').replace(/\r\n/g, '\n')
const item = (extra = {}) => ({ module_route: '/housekeeping', tab: 'available', label: null, access_mode: 'view_only', is_active: true, sort_order: 1, ...extra })
const hk = (permissions, items = []) => ({ isSuperAdmin: false, isAdmin: false, permissions: ['hk.view', ...permissions], moduleMenuItems: items })

test('row 575: màn hình chưa được cấu hình sang Buồng phòng thì không mở được', () => {
  assert.equal(canOpenScreen(hk(['fo.room_availability.view']), '/housekeeping', { tab: 'available' }), false)
  assert.equal(canOpenScreen(hk(['fo.room_availability.view']), '/housekeeping', { tab: 'search' }), false)
})

test('row 575: màn hình được cấu hình sang Buồng phòng mở được khi user có quyền Xem của màn hình đó', () => {
  const items = [item()]
  assert.equal(canOpenScreen(hk(['fo.room_availability.view'], items), '/housekeeping', { tab: 'available' }), true)
  assert.equal(canOpenScreen(hk([], items), '/housekeeping', { tab: 'available' }), false)
  assert.equal(canOpenScreen({ permissions: ['fo.room_availability.view'], moduleMenuItems: items }, '/housekeeping', { tab: 'available' }), false) // thiếu hk.view
})

test('row 575: dòng cấu hình bị tắt thì coi như chưa cấu hình', () => {
  assert.equal(canOpenScreen(hk(['fo.room_availability.view'], [item({ is_active: false })]), '/housekeeping', { tab: 'available' }), false)
})

// 08/12 v3: Sơ đồ / Kế hoạch phòng ở Buồng phòng có quyền riêng (hkm.*, cấp sẵn cho vai trò đang có hk.view)
test('row 575: màn hình có sẵn của module (Kế hoạch phòng ở Buồng phòng) mở theo quyền màn, không cần cấu hình', () => {
  assert.equal(canOpenScreen(hk(['fo.room_plan.view']), '/housekeeping', { tab: 'room-plan' }), true)
  assert.equal(canOpenScreen(hk(['fo.room_map.view']), '/housekeeping', { tab: 'room-map' }), true)
  assert.equal(canOpenScreen(hk([]), '/housekeeping', { tab: 'room-plan' }), false)
})

test('row 575: Kế hoạch phòng ở Buồng phòng cấu hình chỉ xem thì cần quyền Xem Kế hoạch phòng', () => {
  const items = [item({ tab: 'room-plan' })]
  assert.equal(canOpenScreen(hk([], items), '/housekeeping', { tab: 'room-plan' }), false)
  assert.equal(canOpenScreen(hk(['fo.room_plan.view'], items), '/housekeeping', { tab: 'room-plan' }), true)
})

test('row 575: tìm cấu hình theo module + màn hình', () => {
  const items = [item(), item({ module_route: '/frontdesk', tab: 'room-plan', access_mode: 'full' })]
  assert.equal(findModuleMenuItem(items, '/housekeeping', 'available').access_mode, 'view_only')
  assert.equal(findModuleMenuItem(items, '/frontdesk', 'room-plan').access_mode, 'full')
  assert.equal(findModuleMenuItem(items, '/frontdesk', 'available'), null)
})

test('row 575: nhận biết đang đứng ở màn hình chỉ xem theo đường dẫn + ?tab=', () => {
  const items = [item(), item({ tab: 'room-plan', access_mode: 'full' })]
  assert.equal(viewOnlyForLocation(items, '/housekeeping', '?tab=available'), true)
  assert.equal(viewOnlyForLocation(items, '/housekeeping', '?tab=room-plan'), false)
  assert.equal(viewOnlyForLocation(items, '/housekeeping', '?tab=print-tasks'), false)
  assert.equal(viewOnlyForLocation(items, '/frontdesk', '?tab=available'), false)
  assert.equal(viewOnlyForLocation([item({ tab: 'room-map' })], '/housekeeping', ''), true) // không có tab = Sơ đồ phòng
  assert.equal(viewOnlyForLocation([item({ is_active: false })], '/housekeeping', '?tab=available'), false)
})

test('row 575: mục menu thêm vào module chỉ gồm màn hình mượn (chưa có sẵn) và đang bật', () => {
  const items = [item(), item({ tab: 'room-plan' }), item({ tab: 'search', label: 'Tra cứu', sort_order: 0 }), item({ tab: 'history', is_active: false })]
  const entries = extraModuleMenuEntries(items, '/housekeeping', ['room-map', 'room-plan', 'history'])
  assert.deepEqual(entries.map(entry => [entry.tab, entry.name]), [['search', 'Tra cứu'], ['available', 'Phòng trống']])
})

test('row 575: menu phụ ẩn mục mượn khi user không có quyền Xem của màn hình đó', () => {
  const menu = [{ name: 'Phòng trống', tab: 'available' }]
  const items = [item()]
  assert.deepEqual(filterMenuByPermission(menu, hk([], items), '/housekeeping'), [])
  assert.equal(filterMenuByPermission(menu, hk(['fo.room_availability.view'], items), '/housekeeping').length, 1)
})

test('row 575: mọi request gửi header chỉ xem và hiện thông báo khi API từ chối', () => {
  const http = read('../src/services/http.js')
  assert.match(http, /X-Screen-Mode/)
  assert.match(http, /VIEW_ONLY_SCREEN/)
})

// 09/12: Cấu hình menu gộp vào Vai trò & Phân quyền ("+ Thêm màn hình" có chọn Đầy đủ / Chỉ xem)
test('row 575: chế độ Chỉ xem chọn ở Vai trò & Phân quyền; các nơi dùng cấu hình', () => {
  assert.doesNotMatch(read('../src/pages/config/ConfigPage.vue'), /ModuleMenuConfig/)
  assert.match(read('../src/pages/system/components/AddModuleScreenModal.vue'), /add-module-screen-mode/)
  assert.match(read('../src/pages/system/components/PermissionMatrix.vue'), /screen-access-mode/)
  assert.match(read('../src/pages/housekeeping/HousekeepingPage.vue'), /extraTabs|moduleMenuItems/)
  assert.match(read('../src/layouts/MainLayout.vue'), /extraModuleMenuEntries/)
})
