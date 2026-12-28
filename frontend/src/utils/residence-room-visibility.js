// Dòng 498 (Khai báo lưu trú): quy tắc hiển thị một dòng khách theo ngày xem và tick "Phòng chuyển".
// Hàm thuần để test được; mọi thời gian là timestamp 0h của ngày (hoặc null).
//
// status: 0 đăng ký, 1 đang ở, 2 đã trả, 100 phòng cũ đã chuyển đi.
// isSameDayMoved: phòng mới được chuyển tới cùng ngày với ngày đến của phòng đầu tiên (vừa check in rồi chuyển) — hiện ở danh sách chính.
// isStayedThenMoved: phòng mới được chuyển tới sau khi khách đã ở ít nhất 1 đêm ở các phòng trước đó.
// Note 21/12: phòng còn đang ở nhưng một khách đã chuyển đi (100) hoặc đã trả lẻ (2) thì khách đó tính theo ngày rời
// phòng của chính mình; khách còn ở vẫn theo phòng (actual_checkout_date của họ chỉ là ngày đi dự kiến).
export function guestStayInRoom(room, pivot) {
  const guestStatus = Number(pivot?.status)
  const left = guestStatus === 100 || guestStatus === 2
  // Giữ nguyên chuỗi ngày của API (dạng UTC): cắt chuỗi sẽ lùi một ngày theo giờ Việt Nam.
  const departureDate = (left && pivot.actual_checkout_date) || room.departureDate
  return { status: guestStatus === 100 ? 100 : Number(room.status), departureDate }
}

// Dòng 650: phòng nhận khách đầu tiên của chuỗi chuyển phòng (603 -> 703 -> 803 trả về 603). Phòng không do chuyển tới thì
// trả về chính nó. Phải lần về đầu chuỗi: chỉ xét phòng liền trước thì 703 -> 803 cùng ngày bị coi là vừa check in.
export function stayStartRoom(rooms, room) {
  const seen = new Set()
  let current = room
  while (current && !seen.has(String(current.id))) {
    seen.add(String(current.id))
    const id = String(current.id)
    const previous = rooms.find(item => String(item.move_room) === id) || current.moved_from_room || current.movedFromRoom
    if (!previous) break
    current = previous
  }
  return current
}

export function isResidenceRowVisible(row, targetTime, filters = {}) {
  const status = Number(row.status)
  const { arrTime, depTime } = row
  const inRange = arrTime != null && depTime != null && arrTime < targetTime && targetTime < depTime

  // Phòng cũ đã chuyển đi: là phòng check in từ đầu nên hiển thị ở danh sách chính của ngày đến (không cần tick
  // Phòng chuyển) và các ngày đang ở trước ngày chuyển. Chuyển ngay trong ngày đến (0 đêm) thì không hiển thị.
  if (status === 100) {
    if (arrTime == null || arrTime === depTime) return false
    // Dòng 650: phòng giữa chuỗi chuyển phòng vẫn là phòng chuyển tới.
    if (arrTime === targetTime) return row.isStayedThenMoved ? !!filters.roomMove : true
    return inRange ? !!filters.inHouse : false
  }

  // Phòng có ngày đến = ngày đi: chỉ hiển thị đúng ngày đó, kể cả khi đã trả phòng trong ngày.
  // Nếu đó là phòng vừa chuyển tới (chuyển rồi trả trong ngày) thì vẫn chỉ hiện khi tick "Phòng chuyển".
  if (status === 2 && arrTime != null && arrTime === depTime) {
    if (arrTime !== targetTime) return false
    // Note 20/11: phòng vừa check in rồi chuyển ngay trong ngày là phòng lưu trú chính, hiện không cần tick.
    return row.isStayedThenMoved ? !!filters.roomMove : true
  }

  if (status === 1) {
    // Phòng chuyển tới sau khi đã ở phòng cũ ít nhất 1 đêm: ngày chuyển chỉ hiển thị khi tick "Phòng chuyển".
    // Note 20/11: phòng vừa check in rồi chuyển ngay trong ngày (isSameDayMoved) thay cho phòng cũ (0 đêm, bị ẩn),
    // nên hiển thị ở danh sách chính không cần tick, kèm ghi chú "From Room ..., old arrival date: ...".
    if (row.isStayedThenMoved) {
      if (arrTime === targetTime) return !!filters.roomMove
      return inRange ? !!filters.inHouse : false
    }
    if (arrTime === targetTime) return true
    return inRange ? !!filters.inHouse : false
  }

  return false
}

// Dòng 498: thông số Immigration_ExportExelChangeToRegistered = 1.
// Bật switch "Khách đã đăng ký" chỉ hiển thị khách đã xuất; tắt chỉ hiển thị khách chưa xuất (không hiển thị chung).
export function matchesDeclarationFilter(isDeclared, showDeclared) {
  return showDeclared ? !!isDeclared : !isDeclared
}
