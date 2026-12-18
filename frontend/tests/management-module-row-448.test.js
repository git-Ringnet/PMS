import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import {
  bookingModuleCode,
  frontdeskModulePath,
  isRoomMapRouteOwned,
  moduleContextFromPath,
  resolveModulePath,
} from '../src/utils/module-route.js'
import { canOpenScreen } from '../src/utils/screen-permissions.js'

// Dòng 448: module Báo cáo quản lý (/reports) có đủ màn hình trên thanh menu,
// nghiệp vụ giống Lễ tân nhưng booking tạo ở đây lưu module = MANAGE.
const read = (path) => readFileSync(new URL(path, import.meta.url), 'utf8')
const user = (permissions) => ({ isSuperAdmin: false, isAdmin: false, permissions })

test('row 448: /reports là module riêng, nghiệp vụ chạy như Lễ tân', () => {
  assert.equal(resolveModulePath('/reports'), '/reports')
  assert.equal(moduleContextFromPath('/reports'), 'frontdesk')
  assert.equal(frontdeskModulePath('/reports'), '/reports')
  assert.equal(frontdeskModulePath('/frontdesk'), '/frontdesk')
  assert.equal(frontdeskModulePath('/reservation'), '/frontdesk')
})

test('row 448: mã module lưu vào booking theo đường dẫn', () => {
  assert.equal(bookingModuleCode('/reports'), 'MANAGE')
  assert.equal(bookingModuleCode('/frontdesk'), 'FO')
  assert.equal(bookingModuleCode('/housekeeping'), 'HK')
  assert.equal(bookingModuleCode('/reservation'), 'SALE')
})

test('row 448: sơ đồ phòng của module Quản lý không nhận tab do ManagementPage tự hiển thị', () => {
  assert.equal(isRoomMapRouteOwned('/reports', '/reports', 'create-res'), true)
  assert.equal(isRoomMapRouteOwned('/reports', '/reports', 'room-map'), true)
  for (const tab of ['overview', 'manage-rooms', 'checkout', 'reports', 'history', undefined]) {
    assert.equal(isRoomMapRouteOwned('/reports', '/reports', tab), false, String(tab))
  }
  // Sơ đồ phòng của Lễ tân không phản ứng với route /reports và ngược lại
  assert.equal(isRoomMapRouteOwned('/frontdesk', '/reports', 'create-res'), false)
  assert.equal(isRoomMapRouteOwned('/reports', '/frontdesk', 'create-res'), false)
})

test('row 448: route /reports hiển thị ManagementPage với đủ các màn hình', () => {
  const router = read('../src/router/index.js')
  assert.match(router, /path: '\/reports',[\s\S]*?ManagementPage\.vue/)
  const page = read('../src/pages/reports/ManagementPage.vue')
  assert.match(page, /'checkout'\) return CheckoutPage/)
  assert.match(page, /'history'\) return ActivityLogTab/)
  assert.match(page, /currentTab\.value === 'create-res'\) return RoomMapPage/)
  // Quản lý phòng không đổi (người khác đang xử lý)
  assert.doesNotMatch(page, /'manage-rooms'/)
  assert.match(page, /modulePath: '\/reports'/)
})

test('row 448: màn hình nghiệp vụ trong module Quản lý cần quyền sẵn có của Lễ tân', () => {
  const managerOnly = user(['mgmt.report.view'])
  assert.equal(canOpenScreen(managerOnly, '/reports', { tab: 'overview' }), true)
  assert.equal(canOpenScreen(managerOnly, '/reports', { tab: 'reports' }), true)
  assert.equal(canOpenScreen(managerOnly, '/reports', { tab: 'create-res' }), false)
  assert.equal(canOpenScreen(managerOnly, '/reports', { tab: 'checkout' }), false)
  // Quản lý phòng giữ như cũ: chỉ cần quyền vào module
  assert.equal(canOpenScreen(managerOnly, '/reports', { tab: 'manage-rooms' }), true)
  const full = user(['mgmt.report.view', 'fo.booking.view', 'fo.bill.view', 'mgmt.activity_log'])
  for (const tab of ['create-res', 'checkout', 'history']) {
    assert.equal(canOpenScreen(full, '/reports', { tab }), true, tab)
  }
})

test('row 448: Tạo đăng ký lưu module theo đường dẫn, cọc ở module Quản lý là bộ phận FO', () => {
  const page = read('../src/pages/reservation/CreateRegistrationPage.vue')
  assert.match(page, /const currentBookingModule = computed\(\(\) => bookingModuleCode\(route\.path\)\)/)
  assert.match(page, /:department-id="isFrontdeskLikeModule \? 'FO' : 'MR'"/)
})

test('row 448: thanh toán ở module Quản lý chọn được bộ phận FO hoặc AC, mặc định FO; Lễ tân chỉ FO', () => {
  const checkout = read('../src/pages/frontdesk/CheckoutPage.vue')
  assert.match(checkout, /startsWith\('\/reports'\) \? \['FO', 'AC'\] : \['FO'\]/)
  assert.match(checkout, /:departmentOptions="paymentDepartmentOptions"/)
  const modal = read('../src/pages/frontdesk/components/PaymentModal.vue')
  assert.match(modal, /default: \(\) => \['FO'\]/)
  assert.match(modal, /department\.value = 'FO'/)
  assert.match(modal, /department_id: props\.departmentOptions\.includes\(department\.value\) \? department\.value : 'FO'/)
  assert.doesNotMatch(modal, /department_id: 'FO',/)
})

test('row 448: báo cáo của module Quản lý mở trong tab Báo Cáo như /manage/report cũ', () => {
  const layout = read('../src/layouts/MainLayout.vue')
  assert.match(layout, /`\/reports\?tab=reports&report=\$\{encodeURIComponent\(code\)\}`/)
  assert.match(layout, /\? '\/reports\?tab=reports'/)
})

test('row 448: menu báo cáo module Quản lý xếp 4 danh mục theo thứ tự hệ thống cũ', () => {
  const migration = read('../../backend/database/migrations/2026_12_16_120000_arrange_management_report_menu_row_448.php')
  const groups = [...migration.matchAll(/^ {8}'([^']+)' => \[$/gm)].map(match => match[1])
  assert.deepEqual(groups, ['Báo cáo doanh thu', 'Báo cáo thống kê', 'Báo cáo hủy/xóa', 'Quản lý'])
  const revenue = migration.slice(migration.indexOf("'Báo cáo doanh thu' => ["), migration.indexOf("'Báo cáo thống kê' => ["))
  assert.deepEqual([...revenue.matchAll(/'([A-Z_]+)',/g)].map(match => match[1]), [
    'REVENUE_BY_DEPARTURE_DATE', 'TOTAL_REVENUE', 'SERVICE_REVENUE_DETAIL', 'COMPANY_DEBT',
    'SALES_INVOICES', 'TWO_PERIOD_REVENUE', 'UNPAID_SERVICE_BILLS',
  ])
})

test('row 448: module Quản lý hiện mỗi danh mục cấp 1 thành một menu trên cùng như hệ thống cũ', () => {
  const layout = read('../src/layouts/MainLayout.vue')
  assert.match(layout, /if \(context === 'management'\) normalized\.push\(\.\.\.buildManagementReportMenus\(\)\)/)
  assert.match(layout, /:key="item\.key \|\| item\.route"/)
  const migration = read('../../backend/database/migrations/2026_12_16_120000_arrange_management_report_menu_row_448.php')
  const cancel = migration.slice(migration.indexOf("'Báo cáo hủy/xóa' => ["), migration.indexOf("'Quản lý' => ["))
  assert.deepEqual([...cancel.matchAll(/'([A-Z_]+)',/g)].map(match => match[1]), [
    'NO_SHOW', 'NO_SHOW_BY_DAY', 'CANCELLED_ROOMS', 'CANCELLED_INVOICES_PAYMENTS',
  ])
})
