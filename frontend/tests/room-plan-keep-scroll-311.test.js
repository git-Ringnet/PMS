import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

// Dòng 311 (note 03/12): Kế hoạch phòng nằm trong Sơ đồ phòng được KeepAlive giữ lại. Chuyển qua Trả phòng,
// Tìm kiếm chung, Sang ngày, Báo cáo rồi quay lại: trang không mount lại, trình duyệt đã đưa vùng cuộn về 0
// khi trang bị tách khỏi DOM -> phải trả lại vị trí cuộn khi trang được kích hoạt lại.
const source = readFileSync(new URL('../src/pages/reservation/RoomPlanPage.vue', import.meta.url), 'utf8')

test('row 311: the room plan restores its scroll position when the kept-alive page is activated again', () => {
  assert.match(source, /import \{[^}]*\bonActivated\b[^}]*\} from 'vue'/)
  assert.match(source, /onActivated\(\(\) => \{[\s\S]{0,200}restoreRoomPlanScrollPosition\(\)/)
})

test('row 311: the room plan saves its scroll position and ignores the reset to 0 while it is hidden', () => {
  assert.match(source, /import \{[^}]*\bonDeactivated\b[^}]*\} from 'vue'/)
  assert.match(source, /onDeactivated\(\(\) => \{[\s\S]{0,400}sessionStorage\.setItem\(ROOM_PLAN_SCROLL_TOP_KEY[\s\S]{0,300}isRestoringPlanScroll = true/)
})
