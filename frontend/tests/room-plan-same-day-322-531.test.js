import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { resolveRoomPlanDayUseLayout, arrangeRoomPlanRowItems, isRoomPlanHistoryStay } from '../src/utils/room-plan-day-use-layout.js'

const bar = (o) => ({ bookingRoomId: o.id, status: 0, arrival_date: '2026-08-31', departure_date: '2026-08-31', startIndex: 0, isDayUseLayout: true, leftRatio: 0, span: 0.5, arrival_time: '08:00', ...o })

test('322: Xem đêm - phòng đi/đến trong ngày luôn chiếm nửa ô, bất kể số giờ', () => {
  for (const [arrivalTime, departureTime] of [['08:00', '09:00'], ['14:00', '23:00'], ['00:00', '24:00']]) {
    const l = resolveRoomPlanDayUseLayout({ isDayUse: true, showNights: true, arrivalTime, departureTime })
    assert.equal(l.leftRatio, 0)
    assert.equal(l.widthRatio, 0.5)
  }
})

test('322: nhiều lượt trong cùng ngày ở Xem đêm chia nhau nửa ô, không đè nhau', () => {
  const out = arrangeRoomPlanRowItems([bar({ id: 'b', arrival_time: '14:00' }), bar({ id: 'a', arrival_time: '08:00' })], { showNights: true })
  const byId = Object.fromEntries(out.map(i => [i.bookingRoomId, i]))
  assert.deepEqual([byId.a.leftRatio, byId.a.span], [0, 0.25])
  assert.deepEqual([byId.b.leftRatio, byId.b.span], [0.25, 0.25])
})

test('322: phòng day use đã check out vẫn nằm trên lưới khi không có booking khác', () => {
  const out = arrangeRoomPlanRowItems([bar({ id: 'out', status: 2 })], { showNights: true })
  assert.equal(out.length, 1)
  assert.equal(isRoomPlanHistoryStay(out[0]), true)
})

test('531: thanh phòng đã chuyển trong ngày không đè booking mới gán vào số phòng đó', () => {
  const moved = bar({ id: 'old', status: 100, isMoveHistory: true })
  const fresh = bar({ id: 'new', status: 0, departure_date: '2026-09-01', isDayUseLayout: false, span: 1 })
  assert.deepEqual(arrangeRoomPlanRowItems([moved, fresh], { showNights: true }).map(i => i.bookingRoomId), ['new'])
})

test('531: phòng đã chuyển qua đêm (đã ở thật) vẫn giữ lịch sử', () => {
  const moved = bar({ id: 'old', status: 100, isMoveHistory: true, arrival_date: '2026-08-29' })
  const fresh = bar({ id: 'new', departure_date: '2026-09-01', isDayUseLayout: false })
  assert.equal(arrangeRoomPlanRowItems([moved, fresh], { showNights: true }).length, 2)
})

test('322/531: khóa phòng hoặc booking ngày khác không làm ẩn lịch sử', () => {
  const out = bar({ id: 'out', status: 2 })
  const lock = bar({ id: 'lock', code: 'LOCK', type: 'OOO', departure_date: '2026-09-01', isDayUseLayout: false })
  const later = bar({ id: 'later', arrival_date: '2026-09-02', departure_date: '2026-09-03', startIndex: 2, isDayUseLayout: false })
  assert.equal(arrangeRoomPlanRowItems([out, lock, later], { showNights: true }).length, 3)
})

test('322: trang Kế hoạch phòng dùng bố cục mới, đã check out không đếm OCC và không bị ẩn', () => {
  const src = readFileSync(new URL('../src/pages/reservation/RoomPlanPage.vue', import.meta.url), 'utf8')
  assert.match(src, /arrangeRoomPlanRowItems\(/)
  assert.match(src, /isDayUse: isSameDayStay,/)
  assert.doesNotMatch(src, /if \(isCheckedOutDayUseBooking\(booking\)\) return false\n\s*if \(selectedStatuses/)
})
