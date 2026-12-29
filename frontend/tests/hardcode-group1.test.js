import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

const read = path => readFileSync(new URL(`../src/${path}`, import.meta.url), 'utf8')

// Nạp room-service với http giả, lỗi trả về do từng ca test quyết định
async function loadRoomService(error) {
  globalThis.__roomHttp = { get: async () => { throw error }, put: async () => { throw error }, post: async () => { throw error } }
  const source = read('services/room-service.js')
    .replace("import http from './http'", 'const http = globalThis.__roomHttp')
  const url = `data:text/javascript;base64,${Buffer.from(source).toString('base64')}#${Math.random()}`
  return (await import(url)).roomService
}

test('Đăng nhập không điền sẵn tài khoản và mật khẩu', () => {
  const page = read('pages/LoginPage.vue')
  assert.match(page, /const username = ref\(''\)/)
  assert.match(page, /const password = ref\(''\)/)
})

test('Sơ đồ phòng: server lỗi thì báo lỗi, không trả phòng giả', async () => {
  const serverError = Object.assign(new Error('500'), { response: { status: 500 } })
  const service = await loadRoomService(serverError)
  await assert.rejects(service.getRooms(), serverError)
  await assert.rejects(service.getRoomDetail(401), serverError)
})

test('Đổi trạng thái phòng khi mất kết nối không được báo thành công', async () => {
  const networkError = new Error('Network Error')
  const service = await loadRoomService(networkError)
  await assert.rejects(service.updateRoomStatus(401, 'vacant_dirty'), networkError)
})

test('Kế hoạch phòng không có danh sách phòng giả và có báo lỗi kèm nút thử lại', () => {
  const page = read('pages/reservation/RoomPlanPage.vue')
  assert.doesNotMatch(page, /mockRoomsList/)
  assert.match(page, /v-if="roomStore\.error && !roomStore\.rooms\?\.length"/)
})
