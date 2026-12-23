import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

import {
  AVAILABILITY_STATUS_CODES,
  statusListToMap,
  statusMapToList,
  resolveAvailabilityStatuses,
} from '../src/utils/available-rooms-statuses.js'

const read = path => readFileSync(new URL(path, import.meta.url), 'utf8')

test('dòng 576: lưu lên máy chủ dạng bảng cố định từng ô (không mất ô đã tắt khi gộp cấu hình)', () => {
  assert.deepEqual(statusListToMap(['AV', 'OOO']), { AV: true, OCC: false, ALM: false, OOO: true, OOS: false, EB: false, BBC: false })
  assert.deepEqual(Object.keys(statusListToMap([])), AVAILABILITY_STATUS_CODES)
  assert.deepEqual(statusMapToList({ AV: true, OCC: false, ALM: false, OOO: true, OOS: false, EB: false, BBC: false }), ['AV', 'OOO'])
})

test('dòng 576: ưu tiên lựa chọn đã lưu theo người dùng trên máy chủ, sau đó tới máy, cuối cùng mới bật hết', () => {
  const all = [...AVAILABILITY_STATUS_CODES]
  // Bản build mới / hết phiên: trình duyệt bị xóa thiết lập nhưng máy chủ vẫn còn -> không tự bật lại.
  assert.deepEqual(resolveAvailabilityStatuses({ AV: true, OCC: true, ALM: false, OOO: false, OOS: false, EB: false, BBC: false }, null), ['AV', 'OCC'])
  assert.deepEqual(resolveAvailabilityStatuses(null, '["AV","EB"]'), ['AV', 'EB'])
  assert.deepEqual(resolveAvailabilityStatuses(null, null), all)
  // Dữ liệu hỏng hoặc kiểu cũ (Guaranteed...) thì về mặc định; bỏ mã lạ, giữ đúng thứ tự cột.
  assert.deepEqual(resolveAvailabilityStatuses(null, '["Guaranteed"]'), all)
  assert.deepEqual(resolveAvailabilityStatuses(null, '{hỏng'), all)
  assert.deepEqual(resolveAvailabilityStatuses(null, '["EB","XX","AV"]'), ['AV', 'EB'])
  // Luôn còn ít nhất 1 ô.
  assert.deepEqual(resolveAvailabilityStatuses({ AV: false, OCC: false, ALM: false, OOO: false, OOS: false, EB: false, BBC: false }, null), all)
})

test('dòng 576: màn Phòng trống lưu lựa chọn theo người dùng trên máy chủ', () => {
  const page = read('../src/pages/reservation/AvailableRoomsPage.vue')
  assert.match(page, /resolveAvailabilityStatuses\(/)
  assert.match(page, /updateUserSettings\(\{\s*available_rooms_statuses:/)
  assert.match(page, /authStore\.settings\?\.available_rooms_statuses/)
})
