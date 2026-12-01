// Dòng 551 (note 01/12): danh sách gợi ý khi tìm sản phẩm ở màn Thêm DV buồng phòng
// hiển thị theo nhóm sản phẩm (giữ thứ tự nhóm của menu) để phân biệt sản phẩm trùng tên khác nhóm.
export function groupProductSuggestions(categories) {
  return (Array.isArray(categories) ? categories : [])
    .filter(category => Array.isArray(category?.items) && category.items.length > 0)
    .map(category => ({ id: category.id, name: category.name, items: category.items }))
}
