/**
 * Dòng 540: tình trạng đăng ký không ảnh hưởng phòng (registration_statuses.is_availability = 0, vd Waiting)
 * không chiếm phòng nên màn đăng ký khóa cột Số phòng khi sửa.
 * `registrationStatusId` là mã nghiệp vụ (booking_status_id); nếu không khớp thì thử theo id.
 */
export function isRegistrationStatusWithoutAvailability(statuses, registrationStatusId) {
  if (!registrationStatusId || !Array.isArray(statuses)) return false
  const wanted = Number(registrationStatusId)
  const status = statuses.find(item => Number(item.booking_status_id) === wanted)
    || statuses.find(item => Number(item.id) === wanted)
  if (!status) return false
  return status.is_availability === false || Number(status.is_availability) === 0
}

/**
 * Dòng 540 (note 26/11): sửa đăng ký từ tình trạng giữ phòng (hoặc chưa có tình trạng) sang tình trạng
 * is_availability = 0 thì backend xóa số phòng đã gán. Trả về các số phòng sẽ bị xóa để báo trong thông báo xác nhận.
 */
export function roomNumbersClearedByStatusChange(statuses, oldStatusId, newStatusId, rooms) {
  if (!newStatusId || Number(oldStatusId) === Number(newStatusId)) return []
  if (!isRegistrationStatusWithoutAvailability(statuses, newStatusId)) return []
  if (oldStatusId && isRegistrationStatusWithoutAvailability(statuses, oldStatusId)) return []
  const numbers = (Array.isArray(rooms) ? rooms : [])
    .map(room => String(room?.roomNumber ?? '').trim())
    .filter(Boolean)
  return [...new Set(numbers)]
}

/**
 * Dòng 549 (note 30/11): tạo booking mới trên Kế hoạch phòng có gán số phòng nên chỉ cho chọn các tình trạng
 * đăng ký giữ phòng; tình trạng không ảnh hưởng phòng (is_availability = 0: Noshow, Cancelled, Waiting...)
 * không cho gán phòng nên không hiển thị. Bỏ luôn tình trạng bị ẩn hoặc chưa có mã nghiệp vụ.
 */
export function statusesSelectableForRoomAssignment(statuses) {
  const holdsNoRoom = flag => flag === false || (flag !== null && flag !== undefined && flag !== '' && Number(flag) === 0)
  return (Array.isArray(statuses) ? statuses : []).filter(status => (
    !status.is_hidden && status.booking_status_id != null && !holdsNoRoom(status.is_availability)
  ))
}
