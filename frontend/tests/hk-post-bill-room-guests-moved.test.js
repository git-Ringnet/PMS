import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { postableRoomGuests } from '../src/utils/hk-product-search.js'

// Phát hiện khi nghiệm thu 559/553: ô chọn phòng ở màn Thêm DV buồng phòng hiện cả khách đã chuyển phòng
// (booking_room_guests.status = 100) nên cùng một khách xuất hiện ở 2 phòng.
const source = readFileSync(new URL('../src/pages/housekeeping/components/PostBillHousekeepingTab.vue', import.meta.url), 'utf8')

test('post bill: guests moved to another room (100), cancelled (3) or no-show (4) are not offered', () => {
  const guests = [
    { guest_id: 'A', status: 1 },
    { guest_id: 'B', status: 100 },
    { guest_id: 'C', status: 3 },
    { guest_id: 'D', status: 4 },
    { guest_id: 'E', status: 0 },
    { guest_id: 'F', status: 2 },
    { guest_id: 'G' },
  ]
  assert.deepEqual(postableRoomGuests(guests).map(g => g.guest_id), ['A', 'E', 'F', 'G'])
  assert.deepEqual(postableRoomGuests(null), [])
})

test('post bill: the room/guest dropdown uses postableRoomGuests', () => {
  assert.match(source, /postableRoomGuests\(r\.guests\)/)
})
