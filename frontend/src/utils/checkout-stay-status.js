/**
 * Trạng thái ở "Thông tin đăng ký" màn Hóa đơn (note 1/11).
 * Master xét bookings.status + ngày đến/đi của booking; phòng xét booking_rooms.status + ngày đến/đi của phòng.
 * Các ngày truyền vào đã chuẩn hóa cùng một định dạng (vd dd/mm/yyyy).
 *   0: ngày đến = ngày hệ thống -> Due In, khác -> Reservation
 *   1: ngày đi = ngày hệ thống -> Due Out, khác -> Inhouse
 *   2: Check out
 *   4: Noshow
 * Trạng thái khác không có trong mô tả -> '--'.
 */
export function checkoutStayStatusLabel({ status, arrival, departure, systemDate }) {
  const value = Number(status)
  if (value === 0) return arrival && arrival === systemDate ? 'Due In' : 'Reservation'
  if (value === 1) return departure && departure === systemDate ? 'Due Out' : 'Inhouse'
  if (value === 2) return 'Check out'
  if (value === 4) return 'Noshow'
  return '--'
}
