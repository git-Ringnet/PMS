// Task 575: cấu hình menu cho module. Mỗi dòng cấu hình: { module_route, tab, label, access_mode: 'view_only' | 'full', is_active, sort_order }.
// Dòng bật = màn hình (tab) được mở trong module đó (mượn từ module khác nếu module chưa có sẵn), ở chế độ đầy đủ hoặc chỉ xem.

/** Màn hình cho phép mở sang module khác: tên mặc định, biểu tượng menu phụ và quyền Xem của chính màn hình đó. */
export const MODULE_MENU_SCREENS = {
  'room-map': { label: 'Sơ đồ phòng', icon: 'grid', permissions: ['fo.room_map.view'] },
  'room-plan': { label: 'Kế hoạch phòng', icon: 'calendar-range', permissions: ['fo.room_plan.view'] },
  available: { label: 'Phòng trống', icon: 'check-circle', permissions: ['fo.room_availability.view'] },
  search: { label: 'Tìm kiếm chung', icon: 'search', permissions: ['fo.general_search.view'] },
  history: { label: 'Lịch sử thao tác', icon: 'clock', permissions: ['mgmt.activity_log'] },
}

export const MODULE_MENU_MODULES = [
  { route: '/reservation', label: 'Đặt phòng' },
  { route: '/frontdesk', label: 'Lễ tân' },
  { route: '/housekeeping', label: 'Buồng phòng' },
]

// Màn hình không có sẵn trong module: chỉ mở được khi đã cấu hình.
const BORROW_ONLY = { '/housekeeping': ['available', 'search'] }

export const isBorrowOnlyScreen = (path, tab) => (BORROW_ONLY[path] || []).includes(tab)

export function findModuleMenuItem(items, path, tab) {
  if (!Array.isArray(items) || !tab) return null
  return items.find(item => item.is_active !== false && item.module_route === path && item.tab === tab) || null
}

/** Đang đứng ở màn hình cấu hình chỉ xem? Không có ?tab= thì là Sơ đồ phòng (tab mặc định). */
export function viewOnlyForLocation(items, pathname, search = '') {
  const path = '/' + String(pathname || '').split('/').filter(Boolean)[0]
  const tab = new URLSearchParams(search).get('tab') || 'room-map'
  return findModuleMenuItem(items, path, tab)?.access_mode === 'view_only'
}

/** Mục menu phụ thêm vào module: các màn hình đang bật mà module chưa có sẵn. */
export function extraModuleMenuEntries(items, path, nativeTabs = []) {
  return (items || [])
    .filter(item => item.is_active !== false && item.module_route === path && !nativeTabs.includes(item.tab) && MODULE_MENU_SCREENS[item.tab])
    .sort((a, b) => (a.sort_order - b.sort_order) || ((a.id || 0) - (b.id || 0)))
    .map(item => ({ tab: item.tab, name: item.label || MODULE_MENU_SCREENS[item.tab].label, icon: MODULE_MENU_SCREENS[item.tab].icon, accessMode: item.access_mode }))
}

// Cấu hình hiện hành cho lớp HTTP (không có quyền truy cập store): header X-Screen-Mode gửi theo màn hình đang mở.
let currentItems = (() => {
  try { return JSON.parse(localStorage.getItem('pms_module_menu') || '[]') } catch (_) { return [] }
})()
export const setModuleMenuItems = (items) => { currentItems = Array.isArray(items) ? items : [] }
export function currentScreenIsViewOnly() {
  try { return viewOnlyForLocation(currentItems, window.location.pathname, window.location.search) } catch (_) { return false }
}
