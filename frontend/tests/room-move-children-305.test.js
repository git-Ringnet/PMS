import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { roomChildCounts, summarizeRoomTotals } from '../src/utils/booking-room-totals.js'

const pageSource = readFileSync(new URL('../src/pages/reservation/CreateRegistrationPage.vue', import.meta.url), 'utf8')

test('dòng 305 (note 19/11): phòng cũ sau khi chuyển vẫn hiển thị số trẻ em / em bé đã ở', () => {
  // Trẻ em và em bé đã chuyển sang phòng mới nên danh sách trẻ của phòng cũ rỗng; số lượng lấy theo booking_rooms
  assert.deepEqual(roomChildCounts({ status: 100, children: [], children_qty: 1, babies: 1 }), { children: 1, babies: 1 })
  assert.deepEqual(roomChildCounts({ status: '100', children_qty: 2, babies: 0 }), { children: 2, babies: 0 })
})

test('dòng 305: phòng đang ở / đặt trước vẫn đếm theo danh sách trẻ như cũ', () => {
  const kids = [{ age_group: 'child' }, { age_group: 'baby' }, { age_group: 'child' }]
  assert.deepEqual(roomChildCounts({ status: 1, children: kids, children_qty: 9, babies: 9 }), { children: 2, babies: 1 })
  assert.deepEqual(roomChildCounts({ status: 0, children: [], children_qty: 1, babies: 1 }), { children: 0, babies: 0 })
  // Phòng chuyển mà vẫn còn danh sách trẻ thì đếm theo danh sách
  assert.deepEqual(roomChildCounts({ status: 100, children: kids, children_qty: 0, babies: 0 }), { children: 2, babies: 1 })
})

test('dòng 305: tổng của đăng ký không đếm trùng trẻ em của phòng đã chuyển', () => {
  const fn = { chargeTotal: () => 0, extraBedQty: () => 0, extraBedTotal: () => 0, roomTotal: () => 0 }
  const summary = summarizeRoomTotals([
    { bookingRoomStatus: 100, adults: 2, children: 1, babies: 1 },
    { bookingRoomStatus: 1, adults: 2, children: 1, babies: 1 },
  ], fn)
  assert.equal(summary.children, 1)
  assert.equal(summary.babies, 1)
})

test('dòng 305: màn đăng ký dùng roomChildCounts cho từng dòng phòng', () => {
  assert.match(pageSource, /roomChildCounts\(br\)/)
})
