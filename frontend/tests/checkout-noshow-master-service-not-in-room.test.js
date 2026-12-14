import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { serviceBillMovedOffRoom } from '../src/utils/service-bill-ownership.js'

// NV10 / phòng 303: Dinner 01/09 (đêm noshow) đã post về Master, Dinner 02/09 vẫn ở phòng.
const ROOM = { id: 'R303', roomId: 'G0303', roomNumber: '303', rawRoom: { room_number: '303' } }
const bills = [
  { Ma: 101, ServiceId: 'DN', Amount: 200000, RegisterID2: 10, RentalRoomId1: 'G0303', RentalRoomId2: null },
  { Ma: 102, ServiceId: 'DN', Amount: 200000, RegisterID2: 10, RentalRoomId1: 'G0303', RentalRoomId2: 'G0303' },
  { Ma: 103, ServiceId: 'DN', Amount: 200000, RegisterID2: 10, RentalRoomId1: 'G0303', RentalRoomId2: 'G0302' },
]

test('Dịch vụ phòng có bill đã về Master (đêm noshow) không còn tính cho phòng', () => {
  assert.equal(serviceBillMovedOffRoom({ service_bill_id: 101 }, bills, ROOM), true)
})

test('Dịch vụ phòng có bill còn ở phòng vẫn tính cho phòng', () => {
  assert.equal(serviceBillMovedOffRoom({ service_bill_id: 102 }, bills, ROOM), false)
})

test('Bill đã chuyển sang phòng khác không tính cho phòng gốc', () => {
  assert.equal(serviceBillMovedOffRoom({ service_bill_id: 103 }, bills, ROOM), true)
})

test('Dịch vụ chưa post bill / không tìm thấy bill giữ nguyên như cũ', () => {
  assert.equal(serviceBillMovedOffRoom({ service_bill_id: null }, bills, ROOM), false)
  assert.equal(serviceBillMovedOffRoom({ service_bill_id: 999 }, bills, ROOM), false)
})

test('Màn Hóa đơn bỏ dịch vụ đã rời phòng ở bảng Dịch vụ, tổng DV danh sách, tổng DV theo khách, xem trước chuyển phòng', () => {
  const source = readFileSync(new URL('../src/pages/frontdesk/CheckoutPage.vue', import.meta.url), 'utf8')
  const calls = source.match(/serviceBillMovedOffRoom\(/g) || []
  assert.ok(calls.length >= 4, `chỉ thấy ${calls.length} chỗ gọi`)
  assert.match(source, /const roomServices = \(r\.services \|\| \[\]\)\.filter\(s => !serviceBillMovedOffRoom\(s, allBookingBills, r\)\)/)
  assert.match(source, /if \(serviceBillMovedOffRoom\(service, bookingBills, room\)\) return\n\s+const roomCharge = isRoomCharge\(service\)/)
})
