import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { applyHousekeepingFlags } from '../src/utils/room-housekeeping-flags.js'

test('Task 363 (note 1/11): đổi 3 tình trạng buồng phòng không xóa thông tin khách trên ô phòng', () => {
  const room = { id: 12, room_number: '112', guest_name: 'Nguyen Van A', booking_code: 'GAL18', guest_count: 2, room_status_code: 'occupied_dirty', is_do_not_disturb: false }
  applyHousekeepingFlags(room, { is_do_not_disturb: true })
  assert.equal(room.is_do_not_disturb, true)
  assert.equal(room.guest_name, 'Nguyen Van A')
  assert.equal(room.booking_code, 'GAL18')
  assert.equal(room.guest_count, 2)
  assert.equal(room.room_status_code, 'occupied_dirty')
})

test('Task 363: chỉ nhận 3 cờ buồng phòng, bỏ qua trường khác', () => {
  const room = { guest_name: 'B', is_priority_cleaning: true }
  applyHousekeepingFlags(room, { is_priority_cleaning: false, guest_name: '', is_housekeeping_service: 1 })
  assert.deepEqual(room, { guest_name: 'B', is_priority_cleaning: false, is_housekeeping_service: true })
})

test('Task 363: store và đổi hàng loạt không chép đè dữ liệu phòng, tải lại ngầm', () => {
  const store = readFileSync(new URL('../src/stores/room-store.js', import.meta.url), 'utf8')
  const fn = store.slice(store.indexOf('async function updateRoomHousekeepingFlags'), store.indexOf('async function fetchStats'))
  assert.ok(!fn.includes('Object.assign(room, response.data)'), 'còn chép đè toàn bộ dữ liệu phòng')
  assert.match(fn, /applyHousekeepingFlags\(/)
  const page = readFileSync(new URL('../src/pages/reservation/RoomMapPage.vue', import.meta.url), 'utf8')
  const bulk = page.slice(page.indexOf('if (isHousekeepingFlag) {'), page.indexOf("} else if (['ooo', 'oos']"))
  assert.match(bulk, /applyHousekeepingFlags\(/)
  assert.match(bulk, /silent: true/)
})
