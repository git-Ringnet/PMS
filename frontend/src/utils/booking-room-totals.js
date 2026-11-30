/**
 * Dòng 482: tổng tiền đăng ký.
 * - Phòng hủy (3): chỉ để truy vết, không tính tiền, không đếm.
 * - Phòng chuyển (100): đã ở một phần giai đoạn trước khi chuyển nên TIỀN vẫn phải cộng vào tổng
 *   (nếu không tổng thiếu tiền phòng chuyển); nhưng không đếm phòng/khách/giường vì khách đã sang phòng mới.
 *
 * @param {Array<object>} rooms
 * @param {{ chargeTotal: Function, extraBedQty: Function, extraBedTotal: Function, roomTotal: Function }} fn
 */
export function summarizeRoomTotals(rooms, fn) {
  const summary = { count: 0, priceSum: 0, adults: 0, babies: 0, children: 0, extraBedQty: 0, extraBed: 0, total: 0 }

  for (const room of Array.isArray(rooms) ? rooms : []) {
    const status = Number(room?.bookingRoomStatus)
    if (status === 3) continue

    summary.priceSum += fn.chargeTotal(room)
    summary.extraBed += fn.extraBedTotal(room)
    summary.total += fn.roomTotal(room)

    if (status === 100) continue
    summary.count += 1
    summary.adults += Number(room.adults) || 0
    summary.babies += Number(room.babies) || 0
    summary.children += Number(room.children) || 0
    summary.extraBedQty += fn.extraBedQty(room)
  }

  return summary
}

/**
 * Dòng 305 (note 19/11): số trẻ em / em bé của một dòng phòng trên màn đăng ký.
 * Đếm theo danh sách trẻ của phòng. Riêng phòng đã chuyển (100): trẻ đã sang phòng mới nên danh sách rỗng,
 * khi đó lấy số lượng lưu ở booking_rooms (children_qty, babies) để phòng cũ vẫn hiển thị đúng số trẻ đã ở.
 */
export function roomChildCounts(br) {
  const list = Array.isArray(br?.children) ? br.children : []
  if (Number(br?.status) === 100 && list.length === 0) {
    return { children: Number(br?.children_qty) || 0, babies: Number(br?.babies) || 0 }
  }
  return {
    children: list.filter(c => c?.age_group === 'child').length,
    babies: list.filter(c => c?.age_group === 'baby').length,
  }
}
