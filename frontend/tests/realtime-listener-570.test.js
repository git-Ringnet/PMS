import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync, readdirSync } from 'node:fs'
import { fileURLToPath } from 'node:url'
import { join } from 'node:path'

const srcDir = fileURLToPath(new URL('../src', import.meta.url))
const sources = readdirSync(srcDir, { recursive: true })
  .filter(file => String(file).endsWith('.vue'))
  .map(file => [String(file), readFileSync(join(srcDir, String(file)), 'utf8')])

// stopListening không kèm hàm xử lý sẽ gỡ listener của MỌI màn đang dùng chung kênh pms-channel
// (vd rời Kế hoạch phòng làm Hóa đơn đang được giữ ẩn mất realtime giữa 2 máy).
test('Task 570: rời một màn hình không được gỡ listener phòng/đăng ký của màn khác', () => {
  for (const [file, src] of sources) {
    assert.doesNotMatch(src, /stopListening\('\.(room\.status|reservation)\.updated'\)/, file)
  }
})

test('Task 570: mỗi màn gỡ đúng hàm đã đăng ký', () => {
  for (const name of ['CheckoutPage.vue', 'DayClosePage.vue', 'AvailableRoomsPage.vue', 'RoomPlanPage.vue']) {
    const [, src] = sources.find(([file]) => file.endsWith(name))
    for (const event of ['room.status.updated', 'reservation.updated']) {
      const on = src.match(new RegExp(`\\.listen\\('\\.${event}', (\\w+)\\)`))
      const off = src.match(new RegExp(`stopListening\\('\\.${event}', (\\w+)\\)`))
      assert.ok(on && off, `${name} ${event}`)
      assert.equal(on[1], off[1], `${name} ${event}`)
    }
  }
})

test('Task 570: Hóa đơn nhận tin từ máy khác dùng chung luồng tải lại (gộp tin, màn ẩn thì tải khi hiện lại)', () => {
  const [, src] = sources.find(([file]) => file.endsWith('CheckoutPage.vue'))
  assert.match(src, /const onEchoCheckoutChanged = event => handleExternalBookingUpdate\(\{ type: 'rooms-updated', bookingId: event\?\.reservationId \}\)/)
})
