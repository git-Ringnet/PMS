import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { buildModuleMatrix, hasAccessMode, toggleCell, toggleAllFeatures, filterModuleMatrix, setSectionState, sectionState } from '../src/utils/permission-menu-matrix.js'
import { SCREEN_FEATURES } from '../src/utils/screen-features.js'
import { splitFrontOfficeModules } from '../src/utils/screen-permissions.js'

// Phân quyền màn hình 08/12 (góp ý lần 3, theo khung hệ thống cũ): mỗi phân hệ có màn hình + quyền riêng;
// mỗi màn: Xem / Thêm / Sửa / Xóa + "Chức năng khác"; "+ Thêm màn hình" chọn từ danh sách.
const read = (path) => readFileSync(new URL(path, import.meta.url), 'utf8').replace(/\r\n/g, '\n')
let seq = 0
const perm = (module, screen_code, screen_name, action, code, name, extra = {}) => ({ id: ++seq, module, screen_code, screen_name, action, code, name, granted: false, ...extra })
// Bản quyền riêng của phân hệ (backend ModuleScreens): cùng action, mã có tiền tố, alias_of = mã gốc.
const alias = (scope, target, item) => perm(item.module, target, item.screen_name, item.action,
  item.code === item.screen_code ? target : target + item.code.slice(item.screen_code.length), item.name,
  { screen_type: item.screen_type, alias_of: item.code, alias_scope: scope })

function fixture() {
  const booking = [
    perm('FO', 'fo.booking', 'Đặt phòng (Booking)', 'view', 'fo.booking.view', 'Xem danh sách đặt phòng'),
    perm('FO', 'fo.booking', 'Đặt phòng (Booking)', 'add', 'fo.booking.create', 'Tạo đặt phòng mới'),
    perm('FO', 'fo.booking', 'Đặt phòng (Booking)', 'edit', 'fo.booking.edit', 'Sửa thông tin đặt phòng'),
    perm('FO', 'fo.booking', 'Đặt phòng (Booking)', 'delete', 'fo.booking.cancel', 'Hủy đặt phòng'),
    ...Object.entries(SCREEN_FEATURES['fo.booking']).map(([key, name]) => perm('FO', 'fo.booking', 'Đặt phòng (Booking)', key, `fo.booking.${key}`, name, { screen_type: 'feature' })),
  ]
  const roomMap = [perm('FO', 'fo.room_map', 'Sơ đồ phòng', 'view', 'fo.room_map.view', 'Xem sơ đồ phòng')]
  const service = [
    perm('HK', 'hk.service', 'Hóa đơn dịch vụ HK', 'view', 'hk.service.view', 'Xem hóa đơn dịch vụ HK'),
    perm('HK', 'hk.service', 'Hóa đơn dịch vụ HK', 'add', 'hk.service.bill', 'Lập hóa đơn'),
    ...Object.entries(SCREEN_FEATURES['hk.service']).map(([key, name]) => perm('HK', 'hk.service', 'Hóa đơn dịch vụ HK', key, `hk.service.${key}`, name, { screen_type: 'feature' })),
  ]
  const fo = [
    perm('FO', 'fo.frontdesk', 'Lễ tân - vào module', 'view', 'fo.frontdesk.view', 'Vào Lễ tân'),
    perm('FO', 'fo.reservation', 'Đặt phòng - vào module', 'view', 'fo.reservation.view', 'Vào Đặt phòng'),
    ...roomMap, ...booking,
    ...roomMap.map(item => alias('SALE', 'sales.fo.room_map', item)),
    ...booking.map(item => alias('SALE', 'sales.fo.booking', item)),
    perm('FO', 'fo.payment', 'Thanh toán', 'view', 'fo.payment.view', 'Xem thanh toán'),
  ]
  const hk = [
    perm('HK', 'hk.view', 'Tổng quan buồng phòng', 'view', 'hk.view', 'Vào Buồng phòng'),
    ...service,
    ...service.map(item => alias('HK:minibar', 'hk.minibar', item)),
  ]
  const config = [
    perm('CONFIG', 'config.shifts', 'Ca làm việc', 'view', 'config.shifts.view', 'Xem ca'),
    perm('CONFIG', 'config.shifts', 'Ca làm việc', 'add', 'config.shifts.create', 'Thêm ca làm việc'),
    perm('CONFIG', 'config.demo', 'Màn đã ẩn', 'view', 'config.demo.view', 'Xem demo', { is_hidden: true }),
  ]
  return splitFrontOfficeModules({ FO: fo, HK: hk, CONFIG: config })
}

const section = (sections, label) => sections.find(item => item.label === label)
const row = (sec, label) => sec.rows.find(item => item.label === label)
const codes = (groups) => Object.values(groups).flat().filter(item => item.granted).map(item => item.code).sort()

test('08/12 v3: Lễ tân và Sales mỗi bên một dòng Booking với quyền riêng; Thêm/Sửa/Xóa không lặp ở chức năng khác', () => {
  const sections = buildModuleMatrix(fixture())
  assert.deepEqual(sections.slice(0, 3).map(item => item.label), ['Lễ tân', 'Đặt phòng (Sales)', 'Buồng phòng'])
  const reception = row(section(sections, 'Lễ tân'), 'Booking')
  const sales = row(section(sections, 'Đặt phòng (Sales)'), 'Booking')
  assert.equal(reception.actions.view.code, 'fo.booking.view')
  assert.equal(sales.actions.view.code, 'sales.fo.booking.view')
  assert.equal(sales.actions.delete.code, 'sales.fo.booking.cancel')
  assert.ok(!reception.features.some(item => ['new_booking', 'edit_booking', 'delete_booking'].includes(item.action)))
  assert.ok(reception.features.length > 0)
})

test('08/12 v3: nhân viên lễ tân chỉ được xem + tạo booking: tích Thêm tự tích Xem, vào phân hệ và chức năng trùng nghĩa', () => {
  const groups = fixture()
  const sections = buildModuleMatrix(groups)
  const reception = section(sections, 'Lễ tân')
  const booking = row(reception, 'Booking')
  toggleCell(reception, booking, booking.actions.add, true)
  assert.deepEqual(codes(groups), ['fo.booking.create', 'fo.booking.new_booking', 'fo.booking.view', 'fo.frontdesk.view'])
  // Bên Sales không bị ảnh hưởng
  assert.equal(row(section(sections, 'Đặt phòng (Sales)'), 'Booking').actions.view.granted, false)
  toggleCell(reception, booking, booking.actions.view, false)
  assert.deepEqual(codes(groups), ['fo.frontdesk.view'])
})

test('08/12 v3: Minibar có dòng quyền riêng; "Tất cả" chức năng khác chỉ tích của Minibar', () => {
  const groups = fixture()
  const sections = buildModuleMatrix(groups)
  const hk = section(sections, 'Buồng phòng')
  const minibar = row(hk, 'Minibar')
  assert.equal(minibar.actions.view.code, 'hk.minibar.view')
  toggleAllFeatures(hk, minibar, true)
  const granted = codes(groups)
  assert.ok(granted.includes('hk.minibar.post_bill'))
  assert.ok(!granted.includes('hk.service.post_bill'))
  assert.ok(granted.includes('hk.view'))
})

test('08/12 v3: phân hệ có "+ Thêm màn hình" chọn từ danh sách; màn hình ẩn không hiện; quyền thừa vào "Quyền khác"', () => {
  const sections = buildModuleMatrix(fixture())
  assert.ok(section(sections, 'Buồng phòng').borrowable.includes('available'))
  assert.ok(!section(sections, 'Buồng phòng').borrowable.includes('room-map'))
  assert.deepEqual(section(sections, 'Lễ tân').borrowable, [])
  const shown = new Set(sections.flatMap(sec => [sec.access, ...sec.rows.flatMap(item => Object.values(item.screen.actions))]).filter(Boolean).map(item => item.code))
  assert.ok(!shown.has('config.demo.view'))
  assert.ok(shown.has('config.shifts.create'))
})

test('08/12 v3: ô đầu phân hệ = vào phân hệ; tìm không dấu', () => {
  const groups = fixture()
  const sections = buildModuleMatrix(groups)
  const sales = section(sections, 'Đặt phòng (Sales)')
  setSectionState(sales, true)
  assert.equal(sectionState(sales), 'all')
  assert.deepEqual(codes(groups), ['fo.reservation.view'])
  const found = filterModuleMatrix(sections, 'minibar')
  assert.deepEqual(found.map(item => item.label), ['Buồng phòng'])
})

test('08/12 v3: màn Vai trò có "+ Thêm màn hình" theo phân hệ, không còn "Phân quyền riêng" và mẫu vai trò', () => {
  const role = read('../src/pages/system/components/RoleManageTab.vue')
  assert.doesNotMatch(role, /apply-template-btn|role-template-select|ROLE_TEMPLATES|splitScreen/)
  assert.match(role, /data-testid="matrix-dirty"/)
  assert.match(role, /@add-screen="openAddScreen"/)
  const matrix = read('../src/pages/system/components/PermissionMatrix.vue')
  assert.match(matrix, /data-testid="add-module-screen-btn"/)
  assert.match(matrix, /Chức năng khác/)
  assert.doesNotMatch(matrix, /Phân quyền riêng|Đang theo/)
  const modal = read('../src/pages/system/components/AddModuleScreenModal.vue')
  assert.match(modal, /createModuleScreen/)
  assert.match(modal, /Escape/)
})

test('09/12 task 574/575: màn đã thêm có nút Gỡ; màn mở ở phân hệ khác chọn được Đầy đủ / Chỉ xem', () => {
  const groups = fixture()
  const viewAvail = perm('FO', 'fo.room_availability', 'Phòng trống', 'view', 'fo.room_availability.view', 'Xem phòng trống')
  groups.FO = [...(groups.FO || []), viewAvail]
  groups.HK = [...groups.HK, alias('HK', 'hkm.fo.room_availability', viewAvail)].map(item => (item.code === 'hkm.fo.room_availability.view' ? { ...item, is_custom: true } : item))
  const sections = buildModuleMatrix(groups)
  const hk = section(sections, 'Buồng phòng')
  const added = row(hk, 'Phòng trống')
  assert.equal(added.added, true)
  assert.equal(hasAccessMode(hk, added), true)
  assert.equal(row(hk, 'Minibar').added, false)
  assert.equal(hasAccessMode(hk, row(hk, 'Minibar')), false)
  assert.equal(hasAccessMode(section(sections, 'Lễ tân'), row(section(sections, 'Lễ tân'), 'Sơ đồ phòng')), false)
  // Sales: Sơ đồ phòng là màn gốc → không có ô Đầy đủ / Chỉ xem
  assert.equal(hasAccessMode(section(sections, 'Đặt phòng (Sales)'), row(section(sections, 'Đặt phòng (Sales)'), 'Sơ đồ phòng')), false)
  const role = read('../src/pages/system/components/RoleManageTab.vue')
  assert.match(role, /@remove-screen="removeScreen"/)
  assert.match(role, /@set-mode="setScreenMode"/)
})
