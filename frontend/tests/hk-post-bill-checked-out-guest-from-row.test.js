import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { postableRoomGuests } from '../src/utils/hk-product-search.js'

// Phản hồi khách (NV18/705, phòng 405): mở Thêm DV buồng phòng từ dòng khách đã check out thì bill phải vào
// đúng khách đó, không tự chuyển sang khách đang ở trong phòng.
const guests = [
  { guest_id: 'G1', status: 1, is_primary: 1 },
  { guest_id: 'G2', status: 2 },
  { guest_id: 'G3', status: 2 },
]

test('giữ khách đã out khi mở từ đúng dòng khách đó; khách đã out khác vẫn ẩn', () => {
  assert.deepEqual(postableRoomGuests(guests, { keepGuestId: 'G2' }).map(g => g.guest_id), ['G1', 'G2'])
})

test('không mở từ khách cụ thể thì vẫn ẩn khách đã out (task 613)', () => {
  assert.deepEqual(postableRoomGuests(guests).map(g => g.guest_id), ['G1'])
  assert.deepEqual(postableRoomGuests(guests, { keepGuestId: '' }).map(g => g.guest_id), ['G1'])
})

test('khách đã chuyển phòng / hủy / noshow không được giữ dù trùng mã', () => {
  const moved = [{ guest_id: 'G1', status: 1 }, { guest_id: 'G4', status: 100 }]
  assert.deepEqual(postableRoomGuests(moved, { keepGuestId: 'G4' }).map(g => g.guest_id), ['G1'])
})

test('ô chọn phòng/khách truyền khách đang mở cho phòng đang mở', () => {
  const source = readFileSync(new URL('../src/pages/housekeeping/components/PostBillHousekeepingTab.vue', import.meta.url), 'utf8')
  assert.match(source, /keepGuestId: String\(r\.id \?\? ''\) === String\(props\.initialRoomId\) \? props\.initialGuestId : null/)
})
