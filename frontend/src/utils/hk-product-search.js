// Dòng 551 (note 01/12): danh sách gợi ý khi tìm sản phẩm ở màn Thêm DV buồng phòng
// hiển thị theo nhóm sản phẩm (giữ thứ tự nhóm của menu) để phân biệt sản phẩm trùng tên khác nhóm.
export function groupProductSuggestions(categories) {
  return (Array.isArray(categories) ? categories : [])
    .filter(category => Array.isArray(category?.items) && category.items.length > 0)
    .map(category => ({ id: category.id, name: category.name, items: category.items }))
}

// Ô chọn phòng / khách ở màn Thêm DV buồng phòng: bỏ khách đã chuyển phòng (booking_room_guests.status = 100),
// đã hủy (3) hoặc noshow (4) để một khách không hiện ở nhiều phòng.
// Task 613: bỏ cả khách đã check out (2); chỉ giữ khi chính phòng đó đã trả và được mở để post bill bổ sung.
// Phản hồi khách (NV18): mở từ đúng dòng khách đã check out (keepGuestId) thì vẫn giữ khách đó để bill vào đúng khách,
// không tự chuyển sang khách đang ở.
export function postableRoomGuests(guests, { includeCheckedOut = false, keepGuestId = null } = {}) {
  const excluded = includeCheckedOut ? [100, 3, 4] : [100, 3, 4, 2]
  const keepId = keepGuestId === null || keepGuestId === undefined ? '' : String(keepGuestId)
  return (Array.isArray(guests) ? guests : []).filter(guest => {
    const status = Number(guest?.status)
    if (!excluded.includes(status)) return true
    const id = String(guest?.guest_id ?? guest?.guest?.id ?? guest?.id ?? '')
    return status === 2 && keepId !== '' && id === keepId
  })
}
