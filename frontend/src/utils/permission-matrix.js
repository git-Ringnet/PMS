// Task 473 (note 4/12): dùng chung cho bảng phân quyền ở "Vai trò & Phân quyền" và "Sửa ứng dụng".
const ACTION_ORDER = ['view', 'add', 'delete', 'edit']
const ACTION_LABELS = { add: 'Thêm', delete: 'Xóa', edit: 'Sửa' }

const fold = (value) => String(value || '').normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/đ/g, 'd').replace(/Đ/g, 'D').toLowerCase().trim()

/** Gom danh sách quyền (của 1 phân hệ) thành từng dòng màn hình: { key, name, path, actions: { view, add, delete, edit } }. */
export function buildScreenRows(permissions) {
  const map = new Map()
  for (const permission of permissions || []) {
    const key = permission.screen_code || permission.code
    if (!map.has(key)) map.set(key, { key, name: permission.screen_name || permission.name, path: permission.path, actions: {} })
    map.get(key).actions[permission.action || 'view'] = permission
  }
  return [...map.values()]
}

/** Dòng mô tả ngắn cho biết các ô Thêm / Xóa / Sửa của màn hình thật sự là quyền gì (vd "Thêm: Check-in · Xóa: Trả phòng"). */
export function actionCaption(row) {
  return ACTION_ORDER.filter(action => action !== 'view' && row.actions[action]?.name)
    .map(action => `${ACTION_LABELS[action]}: ${row.actions[action].name}`)
    .join(' · ')
}

/** Lọc dòng màn hình theo tên màn hình hoặc tên quyền (bỏ dấu, không phân biệt hoa thường). */
export function filterScreenRows(rows, query) {
  const keyword = fold(query)
  if (!keyword) return rows
  return rows.filter(row => fold(`${row.name} ${row.path || ''} ${Object.values(row.actions).map(item => item.name).join(' ')}`).includes(keyword))
}

/** Tích Add/Edit/Delete tự tích View cùng màn hình; bỏ View thì bỏ toàn bộ quyền của màn hình. */
export function togglePermissionAction(row, action, checked) {
  const permission = row.actions[action]
  if (!permission) return
  permission.granted = checked
  if (checked && action !== 'view' && row.actions.view) row.actions.view.granted = true
  if (!checked && action === 'view') Object.values(row.actions).forEach(item => { item.granted = false })
}
