import { MODULE_MENU_SCREENS, findModuleMenuItem, isBorrowOnlyScreen } from './module-menu.js'
import { scopedCodes } from './permission-scope.js'

// Dòng 406: nguồn duy nhất ánh xạ module / tab / màn hình cấu hình -> mã quyền.
// Router guard, menu trên cùng, menu phụ và các trang chủ module đều đọc từ đây
// để user không có quyền thì không thấy và không vào được màn hình.
// Mỗi giá trị là danh sách mã quyền, chỉ cần có 1 mã là được. 'admin' = vai trò quản trị.

// Mã cũ 'system.setting' vẫn được vào mọi màn hình cấu hình để không mất quyền đã cấp trước đây.
const withSetting = (codes) => [...codes, 'system.setting']

export const CONFIG_VIEW_PERMISSIONS = {
  hotel: withSetting(['config.hotel.view', 'config.shifts.view', 'config.services.view', 'config.markets.view']),
  room: withSetting(['config.room_classes.view', 'config.rooms.view']),
  system: withSetting(['config.system.view']),
  rate: withSetting(['config.rates.view']),
  'housekeeping-menu': withSetting(['config.housekeeping.view']),
  'design-template': withSetting(['config.template.view']),
  // Sao lưu & khôi phục database: chỉ tài khoản quản trị
  'database-backup': ['admin'],
  // Task 575: Cấu hình menu module - chỉ quản trị
  'module-menu': ['admin', 'system.setting'],
}

export const CONFIG_ACCESS = [...new Set(Object.values(CONFIG_VIEW_PERMISSIONS).flat())]

export const FNB_OTHER_TAB_PERMISSIONS = {
  log: ['fb.view'],
  inventory: ['fb.menu.view', 'fb.menu.manage', 'hk.warehouse.view'],
  vat: ['fb.payment', 'fb.payment.view'],
  settings: ['fb.menu.manage', 'fb.overview.edit'],
}

export const FNB_OTHER_ACCESS = [...new Set(Object.values(FNB_OTHER_TAB_PERMISSIONS).flat())]

export const ROUTE_PERMISSIONS = {
  // 08/12: vào phân hệ Đặt phòng (Sales) có quyền riêng, không đi theo quyền xem Booking
  '/reservation': ['fo.reservation.view'],
  '/frontdesk': ['fo.frontdesk.view'],
  '/housekeeping': ['hk.view'],
  '/reports': ['mgmt.report.view'],
  '/config': CONFIG_ACCESS,
  '/system': ['system.user.view'],
  '/fnb/restaurant': ['fb.view'],
  '/fnb/party': ['fb.party.view', 'fb.party.manage'],
  '/fnb/search': ['fb.order.view'],
  '/fnb/other': FNB_OTHER_ACCESS,
  '/fnb/report': ['mgmt.report.view'],
}

const PMS_MODULE_ROUTES = ['/reservation', '/frontdesk', '/housekeeping', '/reports', '/config']
const FNB_MODULE_ROUTES = ['/fnb/restaurant', '/fnb/party', '/fnb/search', '/fnb/report', '/fnb/other']
const unionOf = (paths) => [...new Set(paths.flatMap(p => ROUTE_PERMISSIONS[p]))]

ROUTE_PERMISSIONS['/pms'] = unionOf(PMS_MODULE_ROUTES)
ROUTE_PERMISSIONS['/fnb'] = unionOf(FNB_MODULE_ROUTES)

// Tab dùng chung của Đặt phòng / Lễ tân (cùng RoomMapPage). Tab không khai báo dùng quyền của module.
const FO_TAB_PERMISSIONS = {
  // Task 574 / 579: các màn hình chính có quyền riêng để vai trò bỏ tích thì không vào được.
  'room-map': ['fo.room_map.view'],
  available: ['fo.room_availability.view'],
  'room-plan': ['fo.room_plan.view'],
  'manage-rooms': ['fo.room_manage.view'],
  'shift-work': ['fo.shift_work.view'],
  'create-res': ['fo.booking.view'],
  allotment: ['fo.allotment.view'],
  'allotment-detail': ['fo.allotment.view'],
  'allotment-report': ['fo.allotment.view'],
  'lock-room': ['fo.room_lock.view'],
  company: ['fo.company.view'],
  search: ['fo.general_search.view'],
  customers: ['fo.guest.view'],
  'residence-declaration': ['fo.guest.view'],
  checkin: ['fo.checkin'],
  // Task 473 (note 4/12): màn Hóa đơn chỉ hiện khi vai trò được check View "Hóa đơn phòng"; quyền thanh toán / trả phòng không thay thế.
  checkout: ['fo.bill.view'],
  'day-close': ['fo.night_audit'],
  // 08/12: các mục menu này có quyền riêng (backend ModuleScreens) - mã gốc được đổi theo phân hệ / tab
  'print-breakfast': ['fo.print_breakfast.view'],
  'split-old-services': ['fo.night_audit'],
  history: ['mgmt.activity_log'],
}

const HK_TAB_PERMISSIONS = {
  'room-map': ['fo.room_map.view'],
  'room-plan': ['fo.room_plan.view'],
  'lock-room': ['fo.room_lock.view', 'hk.room.status'],
  'print-tasks': ['hk.assign.view', 'hk.assign'],
  'add-service': ['hk.service.view', 'hk.service.bill'],
  minibar: ['hk.service.view', 'hk.service.bill'],
  laundry: ['hk.service.view', 'hk.service.bill'],
  compensation: ['hk.service.view', 'hk.service.bill'],
  'invoice-search': ['hk.service.view', 'hk.service.bill'],
  inventory: ['hk.warehouse.view'],
  'create-menu': ['hk.create_menu.view', 'hk.create_menu.add', 'hk.create_menu.create', 'hk.create_menu.edit', 'hk.create_menu.delete'],
  'lost-found': ['hk.lost_found.view', 'hk.lost_found.create', 'hk.lost_found.manage', 'hk.lost_found.delete'],
  history: ['mgmt.activity_log'],
  reports: ['hk.report.view', 'mgmt.report.view'],
}

// Dòng 448: màn hình nghiệp vụ trong module Quản lý dùng quyền sẵn có của Lễ tân (không tạo quyền mới).
const MANAGEMENT_TAB_PERMISSIONS = {
  'create-res': FO_TAB_PERMISSIONS['create-res'],
  checkout: FO_TAB_PERMISSIONS.checkout,
  history: FO_TAB_PERMISSIONS.history,
}

export const TAB_PERMISSIONS = {
  '/reservation': FO_TAB_PERMISSIONS,
  '/reports': MANAGEMENT_TAB_PERMISSIONS,
  '/frontdesk': FO_TAB_PERMISSIONS,
  '/housekeeping': HK_TAB_PERMISSIONS,
  '/fnb/other': FNB_OTHER_TAB_PERMISSIONS,
}

/** Danh sách quyền cần cho 1 màn hình (path + tab/view). Trả về [] nếu màn hình không giới hạn. */
// Vào module không chọn tab thì hiển thị tab mặc định (Sơ đồ phòng) nên cũng cần quyền của tab đó.
const DEFAULT_TABS = { '/reservation': 'room-map', '/frontdesk': 'room-map' }

export function screenPermissions(path, query = {}) {
  const codes = [...(ROUTE_PERMISSIONS[path] || [])]
  const tabCodes = TAB_PERMISSIONS[path]?.[query.tab || DEFAULT_TABS[path]]
  if (path === '/config' && query.view && CONFIG_VIEW_PERMISSIONS[query.view]) {
    return { route: codes, screen: CONFIG_VIEW_PERMISSIONS[query.view] }
  }
  return { route: codes, screen: tabCodes || [] }
}

// Task 471: ứng dụng (mã trong bảng modules) cần có để vào từng nhóm màn hình. Không khai báo = không giới hạn theo ứng dụng.
export function requiredApplication(path = '') {
  if (path === '/pms' || ['/reservation', '/frontdesk', '/housekeeping', '/reports'].includes(path)) return 'PMS'
  if (path === '/fnb' || path.startsWith('/fnb/')) return 'POS'
  return null
}

/**
 * auth: { applications } - applications null = user cũ chưa gán vị trí, không giới hạn.
 * Task 471 (note 4/12): Super Admin đã gán vị trí cũng chỉ vào ứng dụng được gán (backend trả đủ ứng dụng cho Super Admin chưa gán vị trí).
 */
export function hasApplication(auth, code) {
  if (!code) return true
  if (!Array.isArray(auth.applications)) return true
  return auth.applications.map(item => String(item).toUpperCase()).includes(String(code).toUpperCase())
}

/** auth: { isSuperAdmin, isAdmin, permissions } (authStore). */
export function hasAccess(auth, codes) {
  const list = Array.isArray(codes) ? codes : (codes ? [codes] : [])
  if (!list.length) return true
  if (auth.isSuperAdmin) return true
  if (list.includes('admin') && auth.isAdmin) return true
  const granted = auth.permissions || []
  return list.some(code => granted.includes(code))
}

export function canOpenScreen(auth, path, query = {}) {
  // Task 575: màn hình được cấu hình mở trong module -> cần quyền vào module + quyền Xem của chính màn hình đó.
  const tab = query.tab || DEFAULT_TABS[path]
  // 08/12: quyền xét theo bộ quyền riêng của phân hệ đích (Sales / Lễ tân / Buồng phòng), không theo trang đang đứng.
  const scope = (codes) => scopedCodes(auth.permissionAliases, codes, path, tab)
  if (findModuleMenuItem(auth.moduleMenuItems, path, tab)) {
    return hasAccess(auth, scope(ROUTE_PERMISSIONS[path])) && hasAccess(auth, scope(MODULE_MENU_SCREENS[tab]?.permissions))
  }
  if (isBorrowOnlyScreen(path, tab)) return false
  // Phân quyền màn hình 08/12: màn hình được thêm vào danh mục từ menu -> xét quyền Xem của chính màn hình đó.
  const customCode = customScreenCode(auth, path, query)
  if (customCode) return hasAccess(auth, scope(ROUTE_PERMISSIONS[path])) && hasAccess(auth, [customCode])
  const { route, screen } = screenPermissions(path, query)
  return hasAccess(auth, scope(route)) && hasAccess(auth, scope(screen))
}

/** Đường dẫn của một mục menu trong danh mục màn hình, vd "/housekeeping?tab=minibar". */
export const menuScreenPath = (path, tab) => (tab ? `${path}?tab=${tab}` : path)

export function customScreenCode(auth, path, query = {}) {
  const paths = auth?.screenPaths || {}
  return paths[menuScreenPath(path, query.tab || DEFAULT_TABS[path])] || null
}

function splitRoute(target, fallbackPath) {
  if (!target || target === '#') return { path: fallbackPath, query: {} }
  const [path, search = ''] = String(target).split('?')
  return { path: path || fallbackPath, query: Object.fromEntries(new URLSearchParams(search)) }
}

/**
 * Lọc menu (kể cả dropdown/children lồng nhau) theo quyền.
 * Mục con kế thừa đường dẫn của mục cha khi chỉ khai báo `tab`.
 * Mục cha có dropdown mà không còn mục con nào thì ẩn luôn.
 */
export function filterMenuByPermission(items, auth, parentPath = '') {
  return (items || []).reduce((result, item) => {
    // Menu báo cáo động đã được lọc theo quyền từng báo cáo ở backend;
    // user không được xem báo cáo nào thì ẩn luôn menu Báo cáo
    if (item.reportSlot) {
      if (item.dropdown?.length) result.push(item)
      return result
    }

    const { path, query } = splitRoute(item.route, parentPath)
    const screenQuery = { ...query, ...(item.tab ? { tab: item.tab } : {}) }
    const allowed = item.permission
      ? hasAccess(auth, scopedCodes(auth.permissionAliases, [].concat(item.permission), path, screenQuery.tab))
      : canOpenScreen(auth, path, screenQuery)
    if (!allowed) return result

    const next = { ...item }
    for (const key of ['dropdown', 'children']) {
      if (!Array.isArray(item[key])) continue
      next[key] = filterMenuByPermission(item[key], auth, path)
      if (!next[key].length) return result
    }
    result.push(next)
    return result
  }, [])
}

// Task 471/473 (TC_LT_22 dòng 296): màn Vai trò & Phân quyền tách khối FO thành 2 module riêng
// "Đặt phòng (Sales)" và "Lễ tân". Chỉ là cách nhóm hiển thị: mã quyền và dữ liệu lưu không đổi.
export const FO_SALES_MODULE = 'FO_SALES'
export const FO_SALES_SCREENS = ['fo.booking', 'fo.deposit', 'fo.company', 'fo.allotment', 'fo.room_lock']
export const PERMISSION_MODULE_LABELS = {
  [FO_SALES_MODULE]: 'FO - Đặt phòng (Sales)',
  FO: 'FO - Lễ tân (Front Desk)',
  HK: 'HK - Buồng phòng',
  MGMT: 'MGMT - Báo cáo quản lý',
  CONFIG: 'CONFIG - Cấu hình hệ thống',
  PMS: 'PMS - Chức năng chung',
  SYSTEM: 'SYSTEM - Hệ thống (người dùng, vai trò, chi nhánh)',
  FB: 'FB - Nhà hàng (F&B)',
}

export function splitFrontOfficeModules(groups = {}) {
  const frontOffice = groups.FO
  if (!Array.isArray(frontOffice)) return groups

  const sales = frontOffice
    .filter(permission => FO_SALES_SCREENS.includes(permission.screen_code))
    .map(permission => ({ ...permission, module: FO_SALES_MODULE }))
  const reception = frontOffice.filter(permission => !FO_SALES_SCREENS.includes(permission.screen_code))
  if (!sales.length) return groups

  const result = {}
  for (const [module, permissions] of Object.entries(groups)) {
    if (module === 'FO') {
      result[FO_SALES_MODULE] = sales
      result.FO = reception
    } else {
      result[module] = permissions
    }
  }
  return result
}
