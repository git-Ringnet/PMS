import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { readScreenCache, writeScreenCache, clearScreenCache, dropScreenCacheOnChanges } from '../src/utils/screen-cache.js'

const auth = (branch, user) => ({ activeBranch: { id: branch }, user: { id: user } })
const read = path => readFileSync(new URL(path, import.meta.url), 'utf8')

test('608: nhớ theo chi nhánh và người dùng, trả bản sao', () => {
  writeScreenCache(auth(1, 5), 'room-plan', { bookings: [{ id: 1 }] })
  const first = readScreenCache(auth(1, 5), 'room-plan')
  first.bookings.push({ id: 2 })
  assert.deepEqual(readScreenCache(auth(1, 5), 'room-plan'), { bookings: [{ id: 1 }] })
  assert.equal(readScreenCache(auth(2, 5), 'room-plan'), null)
  assert.equal(readScreenCache(auth(1, 6), 'room-plan'), null)
})

test('608: có thao tác ghi hoặc máy khác lưu đăng ký thì bỏ bản nhớ của màn Đăng ký, giữ màn khác', () => {
  let onRequest, onReservation
  dropScreenCacheOnChanges('registration:',
    { interceptors: { request: { use: fn => { onRequest = fn } } } },
    { channel: () => ({ listen: (_, fn) => { onReservation = fn } }) })
  const fill = () => {
    writeScreenCache(auth(1, 5), 'registration:bookings', [1])
    writeScreenCache(auth(1, 5), 'available-rooms', { a: 1 })
  }

  fill()
  onRequest({ method: 'get' })
  assert.deepEqual(readScreenCache(auth(1, 5), 'registration:bookings'), [1])
  onRequest({ method: 'put' })
  assert.equal(readScreenCache(auth(1, 5), 'registration:bookings'), null)
  assert.deepEqual(readScreenCache(auth(1, 5), 'available-rooms'), { a: 1 })

  fill()
  onReservation({ reservationId: 9 })
  assert.equal(readScreenCache(auth(1, 5), 'registration:bookings'), null)
  clearScreenCache()
  assert.equal(readScreenCache(auth(1, 5), 'available-rooms'), null)
})

test('608: bốn màn dùng bản nhớ để không che vòng quay khi quay lại', () => {
  assert.match(read('../src/pages/reservation/AvailableRoomsPage.vue'), /\{ silent: Boolean\(cached\) \}/)
  assert.match(read('../src/pages/reservation/ShiftWorkPage.vue'), /isLoading\.value = !cached/)
  assert.match(read('../src/pages/reservation/RoomPlanPage.vue'), /loadBookings\(\{ silent: restored \}\)/)
  const registration = read('../src/pages/reservation/CreateRegistrationPage.vue')
  assert.match(registration, /isLoading\.value = !fromCache/)
  // Đang sửa / đang mở form thì không thay dữ liệu bằng bản tải ngầm
  assert.match(registration, /if \(isEditing\.value \|\| isModalOpen\.value \|\| tabs\.value\.some\(tab => !tab\.dbId\)\) return/)
})

test('568: kéo bảng màu chỉ xem trước, thả ra mới lưu', () => {
  const layout = read('../src/layouts/MainLayout.vue')
  assert.doesNotMatch(layout, /@input="updateCustom(Solid|Gradient)"/)
  assert.match(layout, /@input="previewCustomSolid" @change="updateCustomSolid"/)
  assert.match(layout, /@input="previewCustomGradient" @change="updateCustomGradient"/)
})

test('606: bộ lọc nhanh lịch sử thao tác theo ngày thực tế, không theo ngày hệ thống', () => {
  const log = read('../src/pages/system/components/ActivityLogTab.vue')
  assert.doesNotMatch(log, /system-date|pmsSystemDate/)
})
