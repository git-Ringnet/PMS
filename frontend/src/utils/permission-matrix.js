// Task 473 (note 4/12): dùng chung cho bảng phân quyền ở "Vai trò & Phân quyền" và "Sửa ứng dụng".
// Phân quyền màn hình 08/12: bảng dạng cây Màn hình -> Chức năng (nút trong màn, vd các nút của màn Hóa đơn).
export const STANDARD_ACTIONS = ['view', 'add', 'delete', 'edit']
const ACTION_ORDER = STANDARD_ACTIONS
const ACTION_LABELS = { add: 'Thêm', delete: 'Xóa', edit: 'Sửa' }

const fold = (value) => String(value || '').normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/đ/g, 'd').replace(/Đ/g, 'D').toLowerCase().trim()

/**
 * Gom danh sách quyền (của 1 phân hệ) thành từng dòng màn hình:
 * { key, name, path, hidden, actions: { view, add, delete, edit, ...chức năng }, features: [permission] }.
 */
export function buildScreenRows(permissions) {
  const map = new Map()
  for (const permission of permissions || []) {
    const key = permission.screen_code || permission.code
    if (!map.has(key)) map.set(key, { key, name: permission.screen_name || permission.name, path: permission.path, hidden: true, actions: {}, features: [] })
    const row = map.get(key)
    const action = permission.action || 'view'
    row.actions[action] = permission
    if (!permission.is_hidden) row.hidden = false
    if (!STANDARD_ACTIONS.includes(action)) row.features.push(permission)
  }
  return [...map.values()]
}

/** Dòng mô tả ngắn cho biết các ô Thêm / Xóa / Sửa của màn hình thật sự là quyền gì (vd "Thêm: Check-in · Xóa: Trả phòng"). */
export function actionCaption(row) {
  return ACTION_ORDER.filter(action => action !== 'view' && row.actions[action]?.name)
    .map(action => `${ACTION_LABELS[action]}: ${row.actions[action].name}`)
    .join(' · ')
}

/** Lọc dòng màn hình theo tên màn hình, tên quyền hoặc tên chức năng; bỏ màn hình đang ẩn ("Đang dùng" bị tắt). */
export function filterScreenRows(rows, query) {
  const visible = rows.filter(row => !row.hidden)
  const keyword = fold(query)
  if (!keyword) return visible
  return visible.filter(row => fold(`${row.name} ${row.path || ''} ${Object.values(row.actions).map(item => item.name).join(' ')}`).includes(keyword))
}

/** Tích Thêm/Sửa/Xóa/chức năng tự tích Xem cùng màn hình; bỏ Xem thì bỏ toàn bộ quyền và chức năng của màn hình. */
export function togglePermissionAction(row, action, checked) {
  const permission = row.actions[action]
  if (!permission) return
  permission.granted = checked
  if (checked && action !== 'view' && row.actions.view) row.actions.view.granted = true
  if (!checked && action === 'view') Object.values(row.actions).forEach(item => { item.granted = false })
}

/** Ô "Tất cả chức năng" của một màn hình: 'all' | 'some' | 'none'. */
export function featureState(row) {
  const granted = row.features.filter(item => item.granted).length
  if (!row.features.length || granted === 0) return 'none'
  return granted === row.features.length ? 'all' : 'some'
}

export function toggleAllFeatures(row, checked) {
  row.features.forEach(item => { item.granted = checked })
  if (checked && row.actions.view) row.actions.view.granted = true
}
