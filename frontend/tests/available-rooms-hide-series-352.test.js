import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

// Dòng 352 (note 03/12): hệ thống chưa có Series nên ẩn dòng Series ở bảng Thống kê màn Phòng trống.
const source = readFileSync(new URL('../src/pages/reservation/AvailableRoomsPage.vue', import.meta.url), 'utf8')

test('row 352: the statistics table of the availability page no longer shows the Series row', () => {
  assert.doesNotMatch(source, />Series</)
  assert.doesNotMatch(source, /statistics\[day\.fullDateStr\]\?\.series/)
})
