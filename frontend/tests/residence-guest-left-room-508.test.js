import test from 'node:test'
import assert from 'node:assert/strict'
import { guestStayInRoom, isResidenceRowVisible } from '../src/utils/residence-room-visibility.js'

const day = d => new Date(2026, 8, d).getTime()
// Phòng 508 còn đang ở (khách khác ở lại), đến 04/09, dự kiến đi 07/09.
const room = { status: 1, departureDate: '2026-09-07' }
const visible = (pivot, target, filters) => {
  const stay = guestStayInRoom(room, pivot)
  return isResidenceRowVisible({ status: stay.status, arrTime: day(4), depTime: day(Number(stay.departureDate.slice(8, 10))) }, day(target), filters)
}

test('note 21/12: khách đã chuyển phòng không còn là khách đang ở của phòng cũ', () => {
  const moved = { status: 100, actual_checkout_date: '2026-09-05 00:00:00' }
  assert.equal(guestStayInRoom(room, moved).departureDate, '2026-09-05 00:00:00')
  assert.equal(visible(moved, 4, {}), true)
  assert.equal(visible(moved, 5, { inHouse: true }), false)
  assert.equal(visible(moved, 6, { inHouse: true }), false)
})

test('note 21/12: khách đã trả lẻ không còn là khách đang ở từ ngày trả', () => {
  const left = { status: 2, actual_checkout_date: '2026-09-05' }
  assert.equal(visible(left, 4, {}), true)
  assert.equal(visible(left, 5, { inHouse: true }), false)
})

test('khách còn ở giữ nguyên theo phòng, không lấy ngày checkout dự kiến trên khách', () => {
  const staying = { status: 1, actual_checkout_date: '2026-09-05' }
  assert.deepEqual(guestStayInRoom(room, staying), { status: 1, departureDate: '2026-09-07' })
  assert.equal(visible(staying, 5, { inHouse: true }), true)
})

test('ngày dạng UTC của API không bị cắt chuỗi làm lùi một ngày', () => {
  const stay = guestStayInRoom({ status: 1, departureDate: '2026-09-06T17:00:00.000000Z' }, { status: 1 })
  assert.equal(stay.departureDate, '2026-09-06T17:00:00.000000Z')
})
