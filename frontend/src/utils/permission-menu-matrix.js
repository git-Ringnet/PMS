// Phân quyền màn hình 08/12 (góp ý lần 3, theo khung hệ thống cũ): mỗi phân hệ (Lễ tân / Đặt phòng / Buồng phòng)
// có danh sách màn hình riêng; mỗi màn: Xem / Thêm / Sửa / Xóa + "Chức năng khác" (các nút riêng trong màn).
// Màn trùng tên ở 2 phân hệ dùng bản quyền riêng (alias) -> tích bên này không ảnh hưởng bên kia.
import { PERMISSION_MODULES, BORROWABLE_SCREENS } from './menu-screens.js'
import { PERMISSION_MODULE_LABELS } from './screen-permissions.js'
import { buildScreenRows, STANDARD_ACTIONS } from './permission-matrix.js'

export const MATRIX_ACTIONS = ['view', 'add', 'edit', 'delete']

// Chức năng trùng nghĩa với ô Thêm / Sửa / Xóa: không hiện riêng, tích ô chuẩn là tích luôn chức năng.
export const DUPLICATE_FEATURES = {
  'fo.booking': { add: 'new_booking', edit: 'edit_booking', delete: 'delete_booking' },
}

const fold = (value) => String(value || '').normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/đ/g, 'd').replace(/Đ/g, 'D').toLowerCase().trim()
const MENU_MODULE_CODES = ['FO', 'FO_SALES', 'HK']

/** [phạm vi|màn hình gốc] -> màn hình riêng, dựng từ các quyền alias trong ma trận. */
function aliasScreens(all) {
  const byCode = new Map(all.map(permission => [permission.code, permission]))
  const map = new Map()
  for (const permission of all) {
    if (!permission.alias_scope) continue
    const base = byCode.get(permission.alias_of)
    const baseScreen = base?.screen_code || permission.alias_of
    map.set(`${permission.alias_scope}|${baseScreen}`, permission.screen_code)
  }
  return map
}

function makeRow(key, label, screenRow, baseScreen, tab = null) {
  const duplicates = DUPLICATE_FEATURES[baseScreen] || {}
  const hidden = new Set(Object.values(duplicates))
  return {
    key,
    label,
    tab,
    screen: screenRow,
    actions: Object.fromEntries(MATRIX_ACTIONS.map(action => [action, screenRow.actions[action] || null])),
    links: Object.fromEntries(Object.entries(duplicates).map(([action, feature]) => [action, screenRow.actions[feature] || null])),
    features: screenRow.features.filter(permission => !hidden.has(permission.action)),
    // Màn thêm bằng "+ Thêm màn hình": gỡ được khỏi phân hệ (task 574)
    added: Object.values(screenRow.actions).some(permission => permission.is_custom),
  }
}

/**
 * Màn "mượn" từ phân hệ khác (Sơ đồ / Kế hoạch / Phòng trống / Tìm kiếm / Lịch sử) mới chọn được Đầy đủ / Chỉ xem (task 575):
 * ở Buồng phòng (mượn từ Lễ tân / Sales) hoặc màn được thêm bằng "+ Thêm màn hình". Màn gốc của Sales / Lễ tân luôn đầy đủ.
 */
export const hasAccessMode = (section, row) => Boolean(
  section.route && section.scope !== 'FO' && row.tab && BORROWABLE_SCREENS[row.tab]
  && (section.scope === 'HK' || row.added))

/**
 * Dựng bảng: [{ key, label, route, scope, access: permission|null, rows, borrowable: [tab] }].
 * Phân hệ khác (Cấu hình, Hệ thống, Báo cáo...) xếp theo module như cũ, cùng kiểu dòng.
 */
export function buildModuleMatrix(groups = {}) {
  const all = Object.values(groups || {}).flat()
  const visible = all.filter(permission => !permission.is_hidden)
  const rows = buildScreenRows(visible)
  const rowByKey = new Map(rows.map(row => [row.key, row]))
  const byCode = new Map(visible.map(permission => [permission.code, permission]))
  const aliases = aliasScreens(all)
  const used = new Set()
  const sections = []

  for (const module of PERMISSION_MODULES) {
    const sectionRows = []
    const seen = new Set()
    for (const [tab, label, baseScreen] of module.items) {
      const screen = (tab && aliases.get(`${module.scope}:${tab}|${baseScreen}`)) || aliases.get(`${module.scope}|${baseScreen}`) || baseScreen
      const screenRow = rowByKey.get(screen)
      if (!screenRow || seen.has(screen)) continue
      seen.add(screen)
      Object.values(screenRow.actions).forEach(permission => used.add(permission))
      sectionRows.push(makeRow(`${module.route}:${tab || baseScreen}`, label, screenRow, baseScreen, tab))
    }
    // Màn hình đã "+ Thêm màn hình" vào phân hệ (bản riêng của phân hệ, không nằm trong danh sách có sẵn).
    const borrowable = []
    for (const [tab, [label, baseScreen]] of Object.entries(BORROWABLE_SCREENS)) {
      const screen = aliases.get(`${module.scope}|${baseScreen}`)
      const native = module.items.some(item => item[2] === baseScreen)
      if (screen && !seen.has(screen) && rowByKey.get(screen)) {
        seen.add(screen)
        const screenRow = rowByKey.get(screen)
        Object.values(screenRow.actions).forEach(permission => used.add(permission))
        sectionRows.push(makeRow(`${module.route}:${tab}`, screenRow.name || label, screenRow, baseScreen, tab))
      } else if (!screen && !native && module.scope !== 'FO') {
        borrowable.push(tab)
      }
    }
    const access = byCode.get(module.access) || null
    if (access) used.add(access)
    if (sectionRows.length || access) {
      sections.push({ key: module.route, label: module.label, route: module.route, scope: module.scope, access, rows: sectionRows, borrowable })
    }
  }

  // Quyền còn lại: phân hệ không có menu riêng (Cấu hình, Hệ thống, Báo cáo...) và quyền chưa gắn màn nào.
  const rest = new Map()
  for (const [module, permissions] of Object.entries(groups || {})) {
    const left = permissions.filter(permission => !permission.is_hidden && !used.has(permission))
    if (!left.length) continue
    const key = MENU_MODULE_CODES.includes(module) ? 'OTHER' : module
    rest.set(key, [...(rest.get(key) || []), ...left])
  }
  const LABELS = { REPORT: 'Báo cáo (theo Danh mục báo cáo)', OTHER: 'Quyền khác', ...PERMISSION_MODULE_LABELS }
  for (const [key, permissions] of [...rest.entries()].sort(([a], [b]) => (a === 'OTHER') - (b === 'OTHER'))) {
    const sectionRows = buildScreenRows(permissions).map(screenRow => makeRow(screenRow.key, screenRow.name, screenRow, screenRow.key))
    sections.push({ key, label: LABELS[key] || key, route: null, scope: null, access: null, rows: sectionRows, borrowable: [] })
  }
  return sections
}

/** Tích Thêm/Sửa/Xóa/chức năng tự tích Xem và cho vào phân hệ; bỏ Xem thì bỏ hết quyền của màn hình. */
export function toggleCell(section, row, permission, checked) {
  if (!permission) return
  permission.granted = checked
  const action = Object.keys(row.actions).find(key => row.actions[key] === permission)
  if (action && row.links[action]) row.links[action].granted = checked
  if (checked) {
    if (row.actions.view) row.actions.view.granted = true
    if (section.access) section.access.granted = true
    return
  }
  if (permission === row.actions.view) {
    Object.values(row.screen.actions).forEach(item => { item.granted = false })
  }
}

export function featureState(row) {
  const granted = row.features.filter(permission => permission.granted).length
  if (!row.features.length || granted === 0) return 'none'
  return granted === row.features.length ? 'all' : 'some'
}

export function toggleAllFeatures(section, row, checked) {
  row.features.forEach(permission => { permission.granted = checked })
  if (checked) toggleCell(section, row, row.actions.view, true)
}

/** Ô đầu phân hệ: phân hệ có menu = được vào phân hệ; nhóm khác = chọn Xem tất cả màn hình. */
export function sectionState(section) {
  if (section.access) return section.access.granted ? 'all' : 'none'
  const views = section.rows.map(row => row.actions.view).filter(Boolean)
  const granted = views.filter(permission => permission.granted).length
  if (!views.length || granted === 0) return 'none'
  return granted === views.length ? 'all' : 'some'
}

export function setSectionState(section, checked) {
  if (section.access) {
    section.access.granted = checked
    return
  }
  section.rows.forEach(row => {
    if (checked) { if (row.actions.view) row.actions.view.granted = true } else Object.values(row.screen.actions).forEach(item => { item.granted = false })
  })
}

export function filterModuleMatrix(sections, query) {
  const keyword = fold(query)
  if (!keyword) return sections
  return sections
    .map(section => ({
      ...section,
      rows: section.rows.filter(row => fold(`${section.label} ${row.label} ${Object.values(row.screen.actions).map(item => item.name).join(' ')}`).includes(keyword)),
    }))
    .filter(section => section.rows.length)
}

export { STANDARD_ACTIONS }
