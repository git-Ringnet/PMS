import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

// Dòng 558 (note 01/12): HK chọn màn khác (tab của cùng trang Sơ đồ phòng) thì bảng thông tin phòng
// đang rê chuột phải tắt, không được dính lại trên màn mới.
const source = readFileSync(new URL('../src/pages/reservation/RoomMapPage.vue', import.meta.url), 'utf8')

test('row 558: switching away from the room-map tab hides the hover tooltip', () => {
  const watcher = source.match(/watch\(currentTab, \(\) => \{[\s\S]*?\n\}\)/)?.[0] || ''
  assert.match(watcher, /hideRoomTooltipNow\(\)/)
})

test('row 558: the tooltip never opens outside the room-map tab', () => {
  const fn = source.match(/function showTooltip\(event, room\) \{[\s\S]*?\n\}/)?.[0] || ''
  assert.match(fn, /currentTab\.value !== 'room-map'/)
  assert.match(source, /v-if="hoverTooltip\.show && hoverTooltip\.room && !contextMenu\.show && currentTab === 'room-map'"/)
})
