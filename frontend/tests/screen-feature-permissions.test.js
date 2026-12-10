import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { SCREEN_FEATURES, createInvoiceGuard, createFeatureGuard, lockMessage, featureAllowed } from '../src/utils/screen-features.js'
import { buildScreenRows, filterScreenRows, togglePermissionAction, featureState, toggleAllFeatures } from '../src/utils/permission-matrix.js'
import { PERMISSION_MODULE_LABELS, canOpenScreen } from '../src/utils/screen-permissions.js'
import { scopedCode, moduleOfPath } from '../src/utils/permission-scope.js'

// Phân quyền màn hình (call khách 08/12): mỗi màn hình 1 dòng (Xem/Thêm/Sửa/Xóa + chức năng trong màn), nút không có quyền
// tô xám, "Thêm màn hình" chọn từ menu, danh mục màn hình chỉ đổi tên + "Đang dùng".
const read = (path) => readFileSync(new URL(path, import.meta.url), 'utf8').replace(/\r\n/g, '\n')
const p = (code, action, name, extra = {}) => ({ id: code, code, screen_code: 'fo.bill', screen_name: 'Hóa đơn phòng', action, name, module: 'FO', granted: false, ...extra })

test('08/12: chức năng từng màn hình ở frontend khớp backend ScreenFeatures', () => {
  const php = read('../../backend/app/Support/ScreenFeatures.php')
  const backend = [...php.matchAll(/'([a-z_]+)' => \['([^']+)', (?:\[\[|self::)/g)].map(m => `${m[1]}=${m[2]}`).sort()
  const frontend = Object.values(SCREEN_FEATURES).flatMap(features => Object.entries(features).map(([key, label]) => `${key}=${label}`)).sort()
  assert.deepEqual(frontend, backend)
  for (const screen of Object.keys(SCREEN_FEATURES)) assert.match(php, new RegExp(`'${screen.replace('.', '\\.')}' => \\[`), screen)
})

test('08/12: không có quyền chức năng thì nút bị khóa và có lời nhắc', () => {
  const guard = createInvoiceGuard(code => code === 'fo.bill.pay')
  assert.equal(guard.allowed('pay'), true)
  assert.equal(guard.allowed('hk_service'), false)
  assert.equal(guard.lockTitle('pay', 'Thanh toán'), 'Thanh toán')
  assert.equal(guard.lockTitle('hk_service', 'x'), 'Bạn không có quyền: Thêm dịch vụ buồng phòng')
  assert.equal(createFeatureGuard('fo.room_map', () => false).lockTitle('room_move'), 'Bạn không có quyền: Chuyển phòng')
  assert.equal(lockMessage('config.rooms.delete', 'Xóa phòng'), 'Bạn không có quyền: Xóa phòng')
})

test('08/12: tích chức năng tự tích Xem, bỏ Xem bỏ hết chức năng, "Tất cả" chọn hết', () => {
  const [row] = buildScreenRows([
    p('fo.bill.view', 'view', 'Xem hóa đơn'),
    p('fo.bill.create', 'add', 'Tạo hóa đơn'),
    p('fo.bill.hk_service', 'hk_service', 'Thêm dịch vụ buồng phòng'),
    p('fo.bill.pay', 'pay', 'Thanh toán'),
  ])
  assert.deepEqual(row.features.map(item => item.action), ['hk_service', 'pay'])
  togglePermissionAction(row, 'hk_service', true)
  assert.equal(row.actions.view.granted, true)
  assert.equal(featureState(row), 'some')
  toggleAllFeatures(row, true)
  assert.equal(featureState(row), 'all')
  togglePermissionAction(row, 'view', false)
  assert.equal(featureState(row), 'none')
})

test('08/12: màn hình bỏ "Đang dùng" không hiện trong bảng phân quyền nhưng vẫn giữ quyền đã cấp', () => {
  const rows = buildScreenRows([
    p('fo.bill.view', 'view', 'Xem hóa đơn', { granted: true }),
    { id: 'x', code: 'fo.demo.view', screen_code: 'fo.demo', screen_name: 'Demo', action: 'view', name: 'Xem demo', is_hidden: true, granted: true },
  ])
  assert.deepEqual(filterScreenRows(rows, '').map(row => row.key), ['fo.bill'])
  assert.equal(rows.find(row => row.key === 'fo.demo').actions.view.granted, true)
})

test('08/12 v3: mã quyền đổi theo phân hệ đang mở (Sales / Buồng phòng có quyền riêng)', () => {
  const aliases = { SALE: { 'fo.booking.create': 'sales.fo.booking.create' }, 'HK:minibar': { 'hk.service.post_bill': 'hk.minibar.post_bill' } }
  assert.equal(moduleOfPath('/reservation'), 'SALE')
  assert.equal(scopedCode(aliases, 'fo.booking.create', '/reservation', 'create-res'), 'sales.fo.booking.create')
  assert.equal(scopedCode(aliases, 'fo.booking.create', '/frontdesk', 'create-res'), 'fo.booking.create')
  assert.equal(scopedCode(aliases, 'hk.service.post_bill', '/housekeeping', 'minibar'), 'hk.minibar.post_bill')
  assert.equal(scopedCode(aliases, 'hk.service.post_bill', '/housekeeping', 'add-service'), 'hk.service.post_bill')
  assert.match(PERMISSION_MODULE_LABELS.MGMT, /Báo cáo quản lý/)
})

test('08/12: màn hình thêm từ menu xét đúng quyền Xem của màn đó khi vào menu', () => {
  const auth = { permissions: ['hk.view', 'hk.service.view'], screenPaths: { '/housekeeping?tab=minibar': 'hk.menu_housekeeping_minibar.view' } }
  assert.equal(canOpenScreen(auth, '/housekeeping', { tab: 'minibar' }), false)
  assert.equal(canOpenScreen(auth, '/housekeeping', { tab: 'laundry' }), true)
  assert.equal(canOpenScreen({ ...auth, permissions: [...auth.permissions, 'hk.menu_housekeeping_minibar.view'] }, '/housekeeping', { tab: 'minibar' }), true)
})

test('08/12: các màn khóa nút theo quyền chức năng (tô xám, không ẩn)', () => {
  const checkout = read('../src/pages/frontdesk/CheckoutPage.vue')
  for (const feature of Object.keys(SCREEN_FEATURES['fo.bill'])) assert.match(checkout, new RegExp(`invoiceCan\\('${feature}'\\)`), feature)

  const used = (path, screen) => {
    const source = read(path)
    return Object.keys(SCREEN_FEATURES[screen]).filter(key => source.includes(`'${screen}.${key}'`) || source.includes(`: '${key}'`))
  }
  assert.deepEqual(used('../src/pages/reservation/RoomMapPage.vue', 'fo.room_map').sort(), Object.keys(SCREEN_FEATURES['fo.room_map']).sort())
  assert.deepEqual(used('../src/pages/reservation/CreateRegistrationPage.vue', 'fo.booking').sort(), Object.keys(SCREEN_FEATURES['fo.booking']).sort())
  assert.deepEqual(used('../src/pages/housekeeping/components/PrintTasksTab.vue', 'hk.assign').sort(), Object.keys(SCREEN_FEATURES['hk.assign']).sort())
  assert.deepEqual(used('../src/pages/housekeeping/components/InventoryTab.vue', 'hk.warehouse').sort(), Object.keys(SCREEN_FEATURES['hk.warehouse']).sort())

  const lost = read('../src/pages/housekeeping/components/LostAndFound.vue')
  assert.doesNotMatch(lost, /<button v-if="can(Create|Manage|Delete)"/)
  const rooms = read('../src/pages/config/components/room/RoomTab.vue')
  assert.match(rooms, /v-feature="\['config\.rooms\.delete', 'Xóa phòng'\]"/)
})

test('08/12: directive v-feature tô xám + chặn bấm; quyền system.setting cũ vẫn ghi được cấu hình', () => {
  const source = read('../src/directives/feature.js')
  assert.match(source, /stopImmediatePropagation/)
  assert.match(read('../src/main.js'), /app\.directive\('feature', featureDirective\)/)
  const auth = (codes, isAdmin = false) => ({ isAdmin, hasPermission: code => codes.includes(code) })
  assert.equal(featureAllowed(auth(['system.setting']), 'config.rooms.delete'), true)
  assert.equal(featureAllowed(auth([], true), 'config.rooms.delete'), true)
  assert.equal(featureAllowed(auth(['system.setting']), 'fo.booking.delete_booking'), false)
  assert.equal(featureAllowed(auth(['fo.booking.delete_booking']), 'fo.booking.delete_booking'), true)
})
