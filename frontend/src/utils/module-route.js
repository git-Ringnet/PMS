// Dòng 502: xác định module (bộ phận) của màn hình để điều hướng giữ đúng module
// và để các trang được KeepAlive giữ lại không phản ứng với route của module khác.

// Các tab ở /frontdesk do FrontDeskPage tự hiển thị, không đi qua RoomMapPage.
export const FRONTDESK_STANDALONE_TABS = Object.freeze(['checkout', 'day-close', 'reports', 'history', 'search'])

// Dòng 448: các tab ở /reports do ManagementPage tự hiển thị, không đi qua RoomMapPage.
export const MANAGEMENT_STANDALONE_TABS = Object.freeze(['overview', 'manage-rooms', 'checkout', 'reports', 'history'])

export function resolveModulePath(path) {
  const value = String(path || '')
  if (value.startsWith('/frontdesk')) return '/frontdesk'
  if (value.startsWith('/housekeeping')) return '/housekeeping'
  if (value.startsWith('/reports')) return '/reports'
  return '/reservation'
}

/** Module quy định nghiệp vụ: module Quản lý (/reports) thao tác giống hệt Lễ tân (dòng 448). */
export function moduleContextFromPath(path) {
  const modulePath = resolveModulePath(path)
  return modulePath === '/reports' ? 'frontdesk' : modulePath.slice(1)
}

/** Module chạy nghiệp vụ Lễ tân (Lễ tân hoặc Quản lý)? */
export function isFrontdeskLikePath(path) {
  return moduleContextFromPath(path) === 'frontdesk'
}

/** Đường dẫn để mở màn hình nghiệp vụ Lễ tân mà vẫn ở lại module hiện tại (Quản lý giữ /reports). */
export function frontdeskModulePath(path) {
  return resolveModulePath(path) === '/reports' ? '/reports' : '/frontdesk'
}

/** Mã module lưu vào bookings.module theo đường dẫn: FO / HK / MANAGE / SALE. */
export function bookingModuleCode(path) {
  const modulePath = resolveModulePath(path)
  if (modulePath === '/frontdesk') return 'FO'
  if (modulePath === '/housekeeping') return 'HK'
  if (modulePath === '/reports') return 'MANAGE'
  return 'SALE'
}

// Sơ đồ phòng chỉ nhận tab từ route khi route đang hiển thị chính nó.
// Bản đang ẩn trong cache (module khác, hoặc tab FrontDeskPage tự hiển thị) giữ nguyên tab cũ.
export function isRoomMapRouteOwned(ownerPath, routePath, tab) {
  if (resolveModulePath(routePath) !== ownerPath) return false
  if (ownerPath === '/frontdesk' && FRONTDESK_STANDALONE_TABS.includes(String(tab || ''))) return false
  if (ownerPath === '/reports' && (!tab || MANAGEMENT_STANDALONE_TABS.includes(String(tab)))) return false
  return true
}
