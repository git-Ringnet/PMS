import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { buildScreenRows, actionCaption, filterScreenRows, togglePermissionAction } from '../src/utils/permission-matrix.js'
import { splitFrontOfficeModules } from '../src/utils/screen-permissions.js'

const read = (path) => readFileSync(new URL(path, import.meta.url), 'utf8').replace(/\r\n/g, '\n')
const p = (code, screen_code, screen_name, action, name, extra = {}) => ({ id: code, code, screen_code, screen_name, action, name, module: 'FO', granted: false, ...extra })
const checkin = [
  p('fo.checkin_checkout.view', 'fo.checkin_checkout', 'Giao nhận phòng', 'view', 'Xem giao nhận phòng'),
  p('fo.checkin', 'fo.checkin_checkout', 'Giao nhận phòng', 'add', 'Check-in'),
  p('fo.checkout', 'fo.checkin_checkout', 'Giao nhận phòng', 'delete', 'Trả phòng'),
]

test('row 473: gom quyền theo màn hình, mỗi màn một dòng View/Add/Delete/Edit', () => {
  const rows = buildScreenRows(checkin)
  assert.equal(rows.length, 1)
  assert.equal(rows[0].name, 'Giao nhận phòng')
  assert.deepEqual(Object.keys(rows[0].actions).sort(), ['add', 'delete', 'view'])
})

test('row 473: dòng mô tả cho biết rõ ô Thêm/Xóa/Sửa là quyền gì để khách đỡ rối', () => {
  const [row] = buildScreenRows(checkin)
  assert.equal(actionCaption(row), 'Thêm: Check-in · Xóa: Trả phòng')
})

test('row 473: ô tìm kiếm lọc theo tên màn hình và tên quyền, không phân biệt dấu/hoa thường', () => {
  const rows = [...buildScreenRows(checkin), ...buildScreenRows([p('fo.bill.view', 'fo.bill', 'Hóa đơn phòng', 'view', 'Xem hóa đơn phòng')])]
  assert.deepEqual(filterScreenRows(rows, 'hoa don').map(r => r.name), ['Hóa đơn phòng'])
  assert.deepEqual(filterScreenRows(rows, 'tra phong').map(r => r.name), ['Giao nhận phòng'])
  assert.equal(filterScreenRows(rows, '').length, 2)
})

test('row 473: tích Add/Edit/Delete tự tích View; bỏ View thì bỏ hết quyền của màn hình', () => {
  const [row] = buildScreenRows(checkin)
  togglePermissionAction(row, 'delete', true)
  assert.equal(row.actions.view.granted, true)
  togglePermissionAction(row, 'view', false)
  assert.ok(Object.values(row.actions).every(item => !item.granted))
})

test('row 473: màn Sửa ứng dụng và màn Vai trò & Phân quyền dùng chung một bảng ma trận (tách Lễ tân / Đặt phòng)', () => {
  const org = read('../src/pages/system/components/OrgStructureTab.vue')
  const role = read('../src/pages/system/components/RoleManageTab.vue')
  assert.match(org, /<PermissionMatrix/)
  assert.match(role, /<PermissionMatrix/)
  assert.match(org, /splitFrontOfficeModules\(response\.data\.data\.permissions/)
  const matrix = read('../src/pages/system/components/PermissionMatrix.vue')
  assert.match(read('../src/utils/permission-menu-matrix.js'), /PERMISSION_MODULE_LABELS/)
  assert.match(matrix, /module-access-toggle/)
})

test('row 473: tách nhóm hiển thị không làm đổi dữ liệu lưu', () => {
  const groups = { FO: [p('fo.booking.view', 'fo.booking', 'Đặt phòng', 'view', 'Xem'), p('fo.frontdesk.view', 'fo.frontdesk', 'Sơ đồ', 'view', 'Xem')] }
  const split = splitFrontOfficeModules(groups)
  assert.equal(Object.values(split).flat().length, 2)
})
