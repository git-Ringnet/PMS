const DAY_MS = 24 * 60 * 60 * 1000

const utcDay = value => {
  const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(value || ''))
  return match ? Date.UTC(Number(match[1]), Number(match[2]) - 1, Number(match[3])) : null
}

const isoDay = time => new Date(time).toISOString().slice(0, 10)

/** Dòng 508: tiền tự động = giá đã thiết lập của từng ngày được chọn, ngày chưa có giá lấy giá phòng. */
export function noshowAutoAmount(dateFrom, dateTo, roomRate, dailyPrices) {
  const rate = Number(roomRate) || 0
  const nights = noshowChargeNights(dateFrom, dateTo)
  if (nights === 0) return rate
  const start = utcDay(dateFrom)
  let total = 0
  for (let index = 0; index < nights; index++) {
    const price = dailyPrices?.[isoDay(start + index * DAY_MS)]
    total += price !== undefined && price !== null && (Number(price) > 0 || rate > 0) ? Number(price) : rate
  }
  return total
}

/** Dòng 508 (note 26/11): ô "Tiền phòng tự động" là tiền 1 đêm (giá thiết lập của đêm đầu khoảng chọn, chưa có thì giá phòng). */
export function noshowNightlyRate(dateFrom, roomRate, dailyPrices) {
  return noshowAutoAmount(dateFrom, dateFrom, roomRate, dailyPrices)
}

/** Dòng 508 (note 26/11): tổng tiền = tổng tiền từng đêm của tất cả phòng được charge. */
export function noshowRoomsTotal(rooms, dateFrom, dateTo) {
  return (Array.isArray(rooms) ? rooms : [])
    .reduce((sum, room) => sum + noshowAutoAmount(dateFrom, dateTo, room?.roomRate, room?.dailyRoomPrices), 0)
}

/** Dòng 540/543: mô tả bill noshow = "<tên dịch vụ> noshow <số phòng>", vd "Dịch vụ phòng nghỉ noshow 102". */
export function noshowDescription(roomNumber, serviceName = 'Dịch vụ phòng nghỉ') {
  return `${serviceName || 'Dịch vụ phòng nghỉ'} noshow ${roomNumber || ''}`.trim()
}

/** Dòng 508 (note 22/11): chọn từ ngày đến ngày là các ngày được charge, tính cả hai đầu. */
export function noshowChargeNights(dateFrom, dateTo) {
  const from = utcDay(dateFrom)
  const to = utcDay(dateTo)
  if (from === null || to === null || to < from) return 0
  return Math.round((to - from) / DAY_MS) + 1
}

const moneyVi = value => Math.round(Number(value) || 0).toLocaleString('vi-VN')
const ddmm = time => { const d = new Date(time); return `${String(d.getUTCDate()).padStart(2, '0')}/${String(d.getUTCMonth() + 1).padStart(2, '0')}` }

/** Giá từng đêm của 1 phòng trong khoảng chọn: [{ day: 'dd/mm', rate }] */
function noshowNightRates(room, dateFrom, dateTo) {
  const nights = Math.max(1, noshowChargeNights(dateFrom, dateTo))
  const start = utcDay(dateFrom)
  if (start === null) return [{ day: '', rate: Number(room?.roomRate) || 0 }]
  return Array.from({ length: nights }, (_, index) => {
    const day = isoDay(start + index * DAY_MS)
    return { day: ddmm(start + index * DAY_MS), rate: noshowAutoAmount(day, day, room?.roomRate, room?.dailyRoomPrices) }
  })
}

/**
 * Dòng 508 (note 30/11): ô "Tổng tiền" hiển thị giá theo từng đêm của phòng (không cộng tổng các đêm).
 * Cùng một giá -> "850.000"; giá từng đêm khác nhau -> "21/09: 540.000 · 22/09: 610.000"; nhiều phòng khác giá -> theo phòng.
 */
export function noshowNightlyBreakdownText(rooms, dateFrom, dateTo) {
  const list = (Array.isArray(rooms) ? rooms : []).map(room => ({ roomNumber: room?.roomNumber || '', nights: noshowNightRates(room, dateFrom, dateTo) }))
  if (!list.length) return '0'
  const roomText = item => (new Set(item.nights.map(n => n.rate)).size <= 1
    ? moneyVi(item.nights[0]?.rate)
    : item.nights.map(n => `${n.day}: ${moneyVi(n.rate)}`).join(list.length > 1 ? ', ' : ' · '))
  const all = new Set(list.flatMap(item => item.nights.map(n => n.rate)))
  if (all.size <= 1) return moneyVi([...all][0])
  if (list.length === 1) return roomText(list[0])
  return list.map(item => `${item.roomNumber}: ${roomText(item)}`).join(' · ')
}

/** Dòng 508 (note 30/11): tự nhập = tiền 1 đêm; gửi tổng = tiền 1 đêm × số đêm (backend chia đều -> mỗi bill đúng số đã nhập). */
export function noshowManualTotal(nightlyRate, dateFrom, dateTo) {
  return Math.round(Number(nightlyRate) || 0) * Math.max(1, noshowChargeNights(dateFrom, dateTo))
}
