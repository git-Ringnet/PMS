import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { matchesRoomStatusFilter } from '../src/utils/hk-room-status.js'

const ready = { room_number: '001', room_status_code: 'vacant_ready' }
const star = { room_number: '205', room_status_code: 'vacant_clean' }
const dirtyCheckoutToday = { room_number: '108', room_status_code: 'occupied_dirty', booking_status: 'checkout' }
const dirtyVacant = { room_number: '103', room_status_code: 'vacant_dirty' }
const occupiedReady = { room_number: '106', room_status_code: 'occupied_ready', booking_status: 'occupied' }

test('Sẵn sàng: phòng không icon, không lẫn phòng ngôi sao', () => {
  assert.equal(matchesRoomStatusFilter(ready, 'ready'), true)
  assert.equal(matchesRoomStatusFilter(occupiedReady, 'ready'), true)
  assert.equal(matchesRoomStatusFilter(star, 'ready'), false)
  assert.equal(matchesRoomStatusFilter(dirtyVacant, 'ready'), false)
})

test('Lau dọn: phòng ngôi sao, không lấy phòng bẩn của khách trả hôm nay', () => {
  assert.equal(matchesRoomStatusFilter(star, 'cleaning'), true)
  assert.equal(matchesRoomStatusFilter(dirtyCheckoutToday, 'cleaning'), false)
  assert.equal(matchesRoomStatusFilter(dirtyVacant, 'cleaning'), false)
  assert.equal(matchesRoomStatusFilter(ready, 'cleaning'), false)
})

test('Bẩn: chỉ phòng bẩn', () => {
  assert.equal(matchesRoomStatusFilter(dirtyCheckoutToday, 'dirty'), true)
  assert.equal(matchesRoomStatusFilter(dirtyVacant, 'dirty'), true)
  assert.equal(matchesRoomStatusFilter(star, 'dirty'), false)
})

test('giá trị lọc cũ clean/checkout đã lưu được hiểu là Lau dọn', () => {
  assert.equal(matchesRoomStatusFilter(star, 'clean'), true)
  assert.equal(matchesRoomStatusFilter(dirtyCheckoutToday, 'checkout'), false)
})

test('giá trị khác (OOO, OOS, Ưu tiên, DND) để nơi gọi tự xử lý', () => {
  assert.equal(matchesRoomStatusFilter(star, 'ooo'), null)
  assert.equal(matchesRoomStatusFilter(star, 'dnd'), null)
})

test('danh sách lọc có Sẵn sàng, không còn mục Sạch, Lau dọn không khớp booking checkout', () => {
  const src = readFileSync(new URL('../src/pages/reservation/RoomMapPage.vue', import.meta.url), 'utf8')
  assert.match(src, /value: 'ready', label: 'Sẵn sàng'/)
  assert.doesNotMatch(src, /label: 'Sạch' \}/)
  assert.doesNotMatch(src, /val === 'checkout'\) return icon === 'checkout' \|\| r\.booking_status === 'checkout'/)
  assert.match(src, /matchesRoomStatusFilter\(r, val\)/)
})
