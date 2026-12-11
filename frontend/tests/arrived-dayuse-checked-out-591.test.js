import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { isArrivedRoom } from '../src/pages/reservation/departure-rooms.js'

const day = '2026-09-02'
const source = readFileSync(new URL('../src/pages/reservation/CheckInPage.vue', import.meta.url), 'utf8')

test('Task 591: phòng day use đã check out vẫn thuộc danh sách phòng đã đến', () => {
  assert.equal(isArrivedRoom({ status: 2, arrival_date: day, departure_date: day }, day), true)
  assert.equal(isArrivedRoom({ status: 1, arrival_date: day }, day), true)
})

test('Task 591: phòng chưa đến, đã hủy, đã chuyển đi hoặc đến từ ngày trước không tính', () => {
  for (const status of [0, 3, 4, 100]) assert.equal(isArrivedRoom({ status, arrival_date: day }, day), false)
  assert.equal(isArrivedRoom({ status: 2, arrival_date: '2026-09-01' }, day), false)
  // phòng chuyển giữ ngày đến gốc ở actual_arrival_date
  assert.equal(isArrivedRoom({ status: 1, arrival_date: day, actual_arrival_date: '2026-09-01' }, day), false)
})

test('Task 591: màn phòng đến tải cả phòng đã trả và không cho hủy nhận phòng phòng đã trả', () => {
  assert.match(source, /: '0,1,2',\r?\n\s+\.\.\.\(isDepartureMode/)
  assert.match(source, /isArrivedRoom\(room, searchDate\.value, normalizeDate\)/)
  assert.match(source, /v-if="!isReadOnlyModule && !isCheckedOutArrival\(room\)"/)
  assert.match(source, /!isCheckedOutArrival\(r\)/)
})
