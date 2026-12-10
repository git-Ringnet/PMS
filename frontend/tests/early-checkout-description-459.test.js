import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

const src = readFileSync(new URL('../src/pages/frontdesk/CheckoutPage.vue', import.meta.url), 'utf8')

test('Task 459: charge tiền phòng khi check out sớm không gửi mô tả riêng (dùng mô tả chuẩn của server)', () => {
  assert.ok(!src.includes('Tiền phòng các đêm còn lại khi checkout sớm'))
  assert.match(src, /postRoomCharge\(\{ booking_room_id: earlyCheckoutData\.value\.room_id, [^}]*currency: 'VND' \}\)/)
})
