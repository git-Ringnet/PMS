// Dòng 576: các ô AV / OCC / ALM / OOO / OOS / EB / BBC của màn Phòng trống.
// Lựa chọn lưu theo người dùng trên máy chủ (user settings) để không tự bật lại khi cập nhật bản mới
// hoặc hết phiên (lúc đó trình duyệt bị xóa thiết lập pms_*). Bản trên máy chỉ để mở nhanh.
export const AVAILABILITY_STATUS_CODES = ['AV', 'OCC', 'ALM', 'OOO', 'OOS', 'EB', 'BBC']

const keepKnown = list => AVAILABILITY_STATUS_CODES.filter(code => list.includes(code))

// Lưu dạng bảng đủ 7 ô (true / false): máy chủ gộp cấu hình bằng array_replace_recursive,
// lưu dạng danh sách thì ô vừa tắt vẫn còn lại trong bản cũ.
export function statusListToMap(list) {
  const selected = Array.isArray(list) ? list : []
  return Object.fromEntries(AVAILABILITY_STATUS_CODES.map(code => [code, selected.includes(code)]))
}

export function statusMapToList(map) {
  if (!map || typeof map !== 'object' || Array.isArray(map)) return []
  return AVAILABILITY_STATUS_CODES.filter(code => map[code] === true)
}

function parseLocal(raw) {
  if (!raw) return []
  try {
    const parsed = JSON.parse(raw)
    return Array.isArray(parsed) ? keepKnown(parsed) : []
  } catch {
    return []
  }
}

// Thứ tự ưu tiên: đã lưu trên máy chủ -> đã lưu trên máy -> bật hết.
export function resolveAvailabilityStatuses(serverMap, localRaw) {
  const fromServer = statusMapToList(serverMap)
  if (fromServer.length) return fromServer
  const fromLocal = parseLocal(localRaw)
  if (fromLocal.length) return fromLocal
  return [...AVAILABILITY_STATUS_CODES]
}
