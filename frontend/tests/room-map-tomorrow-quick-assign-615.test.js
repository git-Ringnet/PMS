import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import {
  isTomorrowOnlyRoom, isBookedNotCheckedInMenu, isVacantRoomMenu, quickAssignConflictMessage,
} from '../src/utils/room-map-tomorrow.js'

const tomorrowOnly = { room_number: '304', booking_code: 'GAL9', is_arriving_tomorrow: true, booking_status: null, has_arrival_today: false }
const bookedToday = { room_number: '305', booking_code: 'GAL8', booking_status: 'reserved', has_arrival_today: true }
const vacant = { room_number: '306' }

test('phòng chỉ có khách đến ngày mai được xem như phòng trống để giao phòng nhanh', () => {
  assert.equal(isTomorrowOnlyRoom(tomorrowOnly), true)
  assert.equal(isVacantRoomMenu(tomorrowOnly), true)
  assert.equal(isBookedNotCheckedInMenu(tomorrowOnly), false)
})

test('phòng có đăng ký hôm nay vẫn dùng menu Đăng ký/Nhận phòng', () => {
  assert.equal(isTomorrowOnlyRoom(bookedToday), false)
  assert.equal(isBookedNotCheckedInMenu(bookedToday), true)
  assert.equal(isVacantRoomMenu(bookedToday), false)
})

test('phòng trống bình thường vẫn là phòng trống', () => {
  assert.equal(isVacantRoomMenu(vacant), true)
  assert.equal(isBookedNotCheckedInMenu(vacant), false)
})

test('phòng back-to-back hoặc đang ở có booking_status không bị coi là chỉ có booking ngày mai', () => {
  assert.equal(isTomorrowOnlyRoom({ ...tomorrowOnly, booking_status: 'occupied' }), false)
  assert.equal(isTomorrowOnlyRoom({ ...tomorrowOnly, has_arrival_today: true }), false)
})

test('trùng giai đoạn thì báo đúng câu khách yêu cầu', () => {
  assert.equal(
    quickAssignConflictMessage('304', 'Số phòng 304 (GAL9) đã được gán cho lượt đăng ký khác trong giai đoạn này.'),
    'Phòng 304 đã được đặt bởi đăng ký khác hoặc đang bị khóa, không thể cập nhật thông tin',
  )
  assert.equal(quickAssignConflictMessage('304', 'Lỗi khác'), 'Lỗi khác')
})

test('menu chuột phải và Giao phòng nhanh dùng các hàm trên', () => {
  const map = readFileSync(new URL('../src/pages/reservation/RoomMapPage.vue', import.meta.url), 'utf8')
  assert.match(map, /isBookedNotCheckedInMenu\(contextMenu\.room\)/)
  assert.match(map, /isVacantRoomMenu\(contextMenu\.room\)/)
  const modal = readFileSync(new URL('../src/pages/reservation/components/QuickAssignModal.vue', import.meta.url), 'utf8')
  assert.match(modal, /quickAssignConflictMessage\(/)
  assert.match(modal, /checkRoomConflict\(\{/)
})
