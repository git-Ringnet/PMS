// Task 569 (note 03/12): đổi Hàng/Cột ở Định nghĩa phòng thì Sơ đồ phòng phải đổi theo
// -> "Vị trí chính xác" bật mặc định. Cài đặt "tắt" lưu trước khi đổi mặc định (chưa có phiên bản)
// được chuyển sang bật một lần; sau đó người dùng tự tắt thì giữ tắt.
export const EXACT_POSITION_VERSION = 2

export function resolveExactPosition(source) {
  if (!source || Number(source.exactPositionVersion) < EXACT_POSITION_VERSION || source.exactPositionVersion === undefined) return true
  return source.exactPosition === true || source.exactPosition === 'true'
}

export function hasGridPosition(room) {
  return Number.isInteger(Number(room?.grid_row)) && Number(room.grid_row) > 0
    && Number.isInteger(Number(room?.grid_column)) && Number(room.grid_column) > 0
}

// Khách sạn chưa nhập Hàng/Cột cho phòng nào thì vẫn xếp theo tầng.
export function useExactLayout(enabled, rooms) {
  return Boolean(enabled) && (rooms || []).some(hasGridPosition)
}
