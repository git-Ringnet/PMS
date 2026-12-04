// Dòng 551 (note 01/12): danh sách gợi ý khi tìm sản phẩm ở màn Thêm DV buồng phòng
// hiển thị theo nhóm sản phẩm (giữ thứ tự nhóm của menu) để phân biệt sản phẩm trùng tên khác nhóm.
export function groupProductSuggestions(categories) {
  return (Array.isArray(categories) ? categories : [])
    .filter(category => Array.isArray(category?.items) && category.items.length > 0)
    .map(category => ({ id: category.id, name: category.name, items: category.items }))
}

// Ô chọn phòng / khách ở màn Thêm DV buồng phòng: bỏ khách đã chuyển phòng (booking_room_guests.status = 100),
// đã hủy (3) hoặc noshow (4) để một khách không hiện ở nhiều phòng.
export function postableRoomGuests(guests) {
  return (Array.isArray(guests) ? guests : []).filter(guest => ![100, 3, 4].includes(Number(guest?.status)))
}
