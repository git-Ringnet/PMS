import assert from 'node:assert/strict'
import test from 'node:test'
import { readFileSync } from 'node:fs'

const source = readFileSync(new URL('../src/pages/frontdesk/components/AdjustRoomRateModal.vue', import.meta.url), 'utf8')

test('Điều chỉnh tiền phòng: ô ngày dùng SingleDatePicker (DD/MM/YYYY, icon lịch bấm được)', () => {
  assert.match(source, /import SingleDatePicker from '@\/components\/SingleDatePicker\.vue'/)
  assert.match(source, /<SingleDatePicker v-model="dateFrom"/)
  assert.match(source, /<SingleDatePicker v-model="dateTo"/)
  assert.doesNotMatch(source, /MM\/DD\/YYYY/)
  assert.doesNotMatch(source, /type="date"/)
})

test('Điều chỉnh tiền phòng: danh sách đêm hiển thị DD/MM/YYYY', () => {
  assert.match(source, /return `\$\{parts\[2\]\}\/\$\{parts\[1\]\}\/\$\{parts\[0\]\}`/)
})

test('Điều chỉnh tiền phòng: vẫn chọn được nhiều phòng và gửi một request', () => {
  assert.match(source, /v-model="selectedRoomIds"/)
  assert.match(source, /booking_room_ids: targetRooms\.value\.map\(roomKey\)/)
})
