const toDate = value => String(value || '').slice(0, 10)

/**
 * Phòng thuộc danh sách "Phòng chưa trả" của ngày `date`:
 * - phòng đang ở có ngày đi <= ngày đang xét;
 * - dòng 392: phòng chưa nhận có ngày đến = ngày đi = ngày đang xét (dù có tick Day Use hay không).
 */
export function isPendingDepartureRoom(room, date, normalize = toDate) {
  const day = normalize(date)
  const status = Number(room?.status)
  const departure = normalize(room?.departure_date)

  if (status === 1) return departure <= day
  if (status === 0) return normalize(room?.arrival_date) === day && departure === day
  return false
}

/**
 * Phòng thuộc danh sách "Phòng đã đến" của ngày `date`: đã nhận phòng trong ngày đó, kể cả đã trả (task 591: day use).
 * Phòng chuyển giữ ngày đến gốc ở actual_arrival_date nên không tính là phòng đến của ngày chuyển.
 */
export function isArrivedRoom(room, date, normalize = toDate) {
  if (![1, 2].includes(Number(room?.status))) return false
  const arrivals = [room.arrival_date, room.actual_arrival_date].map(value => normalize(value)).filter(Boolean).sort()
  return arrivals[0] === normalize(date)
}
