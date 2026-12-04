// Task 363 (note 1/11): 3 chỉ báo buồng phòng (Dịch vụ dọn phòng, Ưu tiên dọn, Không làm phiền) độc lập với tình trạng phòng.
// Khi đổi chỉ cập nhật đúng các cờ này trên ô phòng; không chép đè dữ liệu phòng từ API (API không kèm thông tin khách,
// chép đè làm ô phòng bị trắng tên khách / mã đăng ký cho tới khi tải lại xong).
export const HOUSEKEEPING_FLAG_KEYS = ['is_housekeeping_service', 'is_priority_cleaning', 'is_do_not_disturb']

export function applyHousekeepingFlags(room, flags) {
  if (!room || !flags) return room
  for (const key of HOUSEKEEPING_FLAG_KEYS) {
    if (Object.prototype.hasOwnProperty.call(flags, key)) room[key] = Boolean(flags[key])
  }
  return room
}
