// Dòng 499: chuột phải vào mục trên thanh menu -> "Mở tab mới". Trả về địa chỉ (router location) của mục,
// cùng cách điều hướng như khi bấm chuột trái (navigateTo / handleSubMenuClick / handleDropdownClick trong MainLayout).
// Mục là thao tác (vd Sang ngày chạy chức năng) hoặc chỉ là nhóm menu thì trả về null (giữ menu chuột phải mặc định).
export function menuNewTabLocation(kind, item, currentPath = '') {
  if (!item) return null
  if (kind === 'main') return item.route || null
  if (kind === 'sub') {
    if (item.action || !item.tab) return null
    return { path: currentPath, query: { tab: item.tab } }
  }
  // dropdown
  if (item.children?.length || item.route === '#') return null
  if (item.route) return item.route
  if (item.tab) {
    const basePath = String(currentPath).startsWith('/frontdesk') ? '/frontdesk' : '/reservation'
    const query = { tab: item.tab }
    if (item.action) query.action = item.action
    if (item.modal) query.modal = item.modal
    return { path: basePath, query }
  }
  return null
}

// Task 499 (note 03/12): menu báo cáo mở bằng hover (lớp `invisible` + group-hover). Khi hiện nút "Mở tab mới",
// giữ nguyên các menu đang mở chứa mục vừa bấm chuột phải (kể cả menu con) để menu không bị tắt.
// Trả về hàm trả lại trạng thái cũ.
export function pinHoverMenus(target, getStyle = (el) => getComputedStyle(el)) {
  const pinned = []
  for (let el = target; el && el.classList; el = el.parentElement) {
    if (!el.classList.contains('invisible')) continue
    const current = getStyle(el)
    pinned.push({ el, style: { visibility: el.style.visibility, opacity: el.style.opacity, translate: el.style.translate, transform: el.style.transform } })
    el.style.visibility = 'visible'
    el.style.opacity = '1'
    if (current.translate) el.style.translate = current.translate
    if (current.transform) el.style.transform = current.transform
  }
  return () => {
    for (const { el, style } of pinned) Object.assign(el.style, style)
  }
}
