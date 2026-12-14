import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { postableRoomGuests } from '../src/utils/hk-product-search.js'

const guests = [
  { guest_id: 'A', status: 1 },
  { guest_id: 'B', status: 2 },
  { guest_id: 'C', status: '2' },
  { guest_id: 'D', status: 0 },
]

test('Task 613: khách đã check out (status 2) không còn chọn để post bill', () => {
  assert.deepEqual(postableRoomGuests(guests).map(g => g.guest_id), ['A', 'D'])
})

test('Task 613: phòng đã trả mở từ màn Hóa đơn vẫn lấy được khách của phòng', () => {
  assert.deepEqual(postableRoomGuests(guests, { includeCheckedOut: true }).map(g => g.guest_id), ['A', 'B', 'C', 'D'])
})

test('Task 613: ô chọn phòng / khách chỉ giữ khách đã out khi chính phòng đó đã trả', () => {
  const source = readFileSync(new URL('../src/pages/housekeeping/components/PostBillHousekeepingTab.vue', import.meta.url), 'utf8')
  assert.match(source, /postableRoomGuests\(r\.guests, \{ includeCheckedOut: Number\(r\.status\) === 2 \}\)/)
})
