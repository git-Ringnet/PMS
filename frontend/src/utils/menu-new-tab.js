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
