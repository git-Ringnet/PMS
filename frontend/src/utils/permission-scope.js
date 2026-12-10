// Phân quyền màn hình 08/12 (góp ý lần 3): mỗi phân hệ có bộ quyền riêng cho từng màn hình.
// Backend trả permission_aliases = { 'SALE': { mã gốc: mã riêng }, 'HK:minibar': {...} }. Đang ở phân hệ nào thì
// kiểm tra quyền theo bản riêng của phân hệ / màn hình đó (vd Booking ở Sales xét sales.fo.booking.*).
const MODULE_BY_ROUTE = { '/reservation': 'SALE', '/frontdesk': 'FO', '/housekeeping': 'HK' }

export const moduleOfPath = (path = '') => MODULE_BY_ROUTE['/' + String(path).split('?')[0].split('/').filter(Boolean)[0]] || null

/** Mã quyền thật cần kiểm tra cho màn hình path + tab (không có tab = Sơ đồ phòng như backend). */
export function scopedCode(aliases, code, path, tab) {
  const module = moduleOfPath(path)
  if (!module || !aliases || typeof code !== 'string') return code
  const screen = tab || 'room-map'
  return aliases[`${module}:${screen}`]?.[code] || aliases[module]?.[code] || code
}

export const scopedCodes = (aliases, codes, path, tab) => (codes || []).map(code => scopedCode(aliases, code, path, tab))

/** Theo trang đang mở (window.location). */
export function locationScopedCode(aliases, code) {
  try {
    const tab = new URLSearchParams(window.location.search).get('tab')
    return scopedCode(aliases, code, window.location.pathname, tab)
  } catch (_) {
    return code
  }
}
