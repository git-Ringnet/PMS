// Dòng 615: phòng hôm nay trống nhưng có khách đến ngày mai. Backend gắn booking_code của booking ngày mai vào
// phòng (để hiện tooltip) nên menu chuột phải không được coi đó là "phòng đã đăng ký hôm nay".
export function isTomorrowOnlyRoom(room) {
  return !!room
    && room.is_arriving_tomorrow === true
    && !room.booking_status
    && !room.has_arrival_today
}

/** Menu chuột phải nhánh "đã đăng ký chưa nhận phòng" (Đăng ký / Nhận phòng / In...). */
export function isBookedNotCheckedInMenu(room) {
  return !!room?.booking_code
    && !isTomorrowOnlyRoom(room)
    && room.booking_status !== 'occupied'
    && room.booking_status !== 'checkout'
}

/** Menu chuột phải nhánh phòng trống (có Giao phòng nhanh): phòng không booking, hoặc chỉ có booking ngày mai. */
export function isVacantRoomMenu(room) {
  return !room?.booking_code || isTomorrowOnlyRoom(room)
}

/** Giao phòng nhanh không được phủ lên booking khác (kể cả booking ngày mai): thông báo khi backend báo trùng số phòng. */
export function roomConflictMessage(roomNumber) {
  return `Phòng ${roomNumber} đã được đặt bởi đăng ký khác hoặc đang bị khóa, không thể cập nhật thông tin`
}

export function quickAssignConflictMessage(roomNumber, serverMessage) {
  const text = String(serverMessage || '')
  if (/đã được gán cho lượt đăng ký khác|đã được đặt bởi đăng ký khác|đang bị khóa/i.test(text)) {
    return roomConflictMessage(roomNumber)
  }
  return text
}
