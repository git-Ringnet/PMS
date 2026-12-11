import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { PERMISSION_MODULES } from '../src/utils/menu-screens.js'

const read = (path) => readFileSync(new URL(path, import.meta.url), 'utf8')

test('597-603: bảng phân quyền bỏ các dòng trùng, vẫn giữ quyền vào Lễ tân', () => {
  const labels = PERMISSION_MODULES.flatMap(module => module.items.map(item => item[1]))
  for (const label of ['Nhận phòng / trả phòng', 'Thao tác nhanh trên sơ đồ', 'Thanh toán & thu tiền', 'Chuyển phòng', 'Xử lý No-show', 'Trạng thái phòng']) {
    assert.ok(!labels.includes(label), label)
  }
  assert.equal(PERMISSION_MODULES.find(module => module.scope === 'FO').access, 'fo.frontdesk.view')
})

test('597: nút No-show ở Sang ngày theo ô quyền', () => {
  const page = read('../src/pages/frontdesk/DayClosePage.vue')
  assert.equal((page.match(/v-feature="'fo\.night_audit\.noshow'"/g) || []).length, 3)
})

test('598: mỗi thao tác trên Kế hoạch phòng có ô quyền riêng, kéo chuyển phòng cũng bị chặn', () => {
  const page = read('../src/pages/reservation/RoomPlanPage.vue')
  for (const key of ['create_booking', 'checkin', 'split', 'lock_move', 'unassign', 'cancel_room']) {
    assert.match(page, new RegExp(`v-feature="'fo\\.room_plan\\.${key}'"`), key)
  }
  assert.match(page, /featureAllowed\(authStore, 'fo\.room_plan\.room_move'\)/)
})

test('602 + 603: nút Nhận phòng ở danh sách chưa đến và nút In sơ đồ Buồng phòng theo ô quyền', () => {
  assert.match(read('../src/pages/reservation/CheckInPage.vue'), /v-feature="'fo\.room_map\.quick_checkin'"\s+@click="handleCheckIn"/)
  assert.match(read('../src/pages/reservation/RoomMapPage.vue'), /moduleContext === 'housekeeping' \? \['hk\.assign\.print_assign'/)
})
