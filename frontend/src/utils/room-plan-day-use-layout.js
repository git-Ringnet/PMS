export function parseRoomPlanTimeToMinutes(value) {
  const match = String(value || '').trim().match(/^(\d{1,2}):(\d{2})(?::\d{2})?$/)
  if (!match) return null

  const hours = Number(match[1])
  const minutes = Number(match[2])
  if (!Number.isInteger(hours) || !Number.isInteger(minutes) || hours < 0 || hours > 24 || minutes < 0 || minutes > 59) {
    return null
  }

  if (hours === 24) return minutes === 0 ? 1440 : null

  return hours * 60 + minutes
}

export function resolveRoomPlanDayUseLayout({
  isDayUse = false,
  status = null,
  showNights = false,
  arrivalTime,
  departureTime,
} = {}) {
  // Chỉ thu gọn thành line theo giờ khi phòng Day Use đã checkout (status = 2).
  // Khi chưa ở (0) hoặc đang ở (1), phòng hiển thị đầy đủ 1 ô như booking thường.
  if (!isDayUse) return null
  if (status !== undefined && status !== null && Number(status) !== 2) return null

  // Dòng 322 (note 28/10): Xem đêm - phòng đến và đi trong ngày luôn hiển thị nửa ô;
  // chỉ Xem ngày mới vẽ line theo số giờ lưu trú.
  if (showNights) {
    return { leftRatio: 0, widthRatio: 0.5, isFallback: false }
  }

  const arrivalMinutes = parseRoomPlanTimeToMinutes(arrivalTime)
  const departureMinutes = parseRoomPlanTimeToMinutes(departureTime)
  if (arrivalMinutes === null || departureMinutes === null || departureMinutes <= arrivalMinutes) {
    return {
      leftRatio: 0.5,
      widthRatio: 0.5,
      isFallback: true,
    }
  }

  return {
    leftRatio: arrivalMinutes / 1440,
    widthRatio: (departureMinutes - arrivalMinutes) / 1440,
    isFallback: false,
  }
}

/** Thanh chỉ còn là lịch sử trong ngày: đã chuyển phòng (100) hoặc đã check out, đến = đi. */
export function isRoomPlanHistoryStay(item) {
  if (!item || !item.arrival_date || item.arrival_date !== item.departure_date) return false
  return Boolean(item.isMoveHistory) || Number(item.status) === 2
}

function isLockBar(item) {
  return item.code === 'LOCK' || item.type === 'OOO' || item.type === 'OOS'
}

function holdsDay(item, day) {
  return item.arrival_date === day || (item.arrival_date < day && day < item.departure_date)
}

/**
 * Các thanh của MỘT dòng phòng trước khi vẽ:
 * - Dòng 531: bỏ thanh lịch sử trong ngày khi cùng số phòng đã có đăng ký khác giữ ngày đó,
 *   để không che thông tin đăng ký mới.
 * - Dòng 322: Xem đêm có nhiều lượt trong cùng ngày thì chia nhau nửa ô.
 */
export function arrangeRoomPlanRowItems(items, { showNights = false } = {}) {
  const list = (items || []).filter(Boolean)
  const visible = list.filter(item => !isRoomPlanHistoryStay(item) || !list.some(other => (
    other !== item && !isLockBar(other) && !isRoomPlanHistoryStay(other) && holdsDay(other, item.arrival_date)
  )))

  if (showNights) {
    const byDay = new Map()
    for (const item of visible) {
      if (!item.isDayUseLayout) continue
      byDay.set(item.startIndex, [...(byDay.get(item.startIndex) || []), item])
    }
    for (const group of byDay.values()) {
      if (group.length < 2) continue
      group
        .sort((a, b) => String(a.arrival_time || '').localeCompare(String(b.arrival_time || '')))
        .forEach((item, i) => {
          item.leftRatio = (i * 0.5) / group.length
          item.span = 0.5 / group.length
        })
    }
  }

  return visible
}
