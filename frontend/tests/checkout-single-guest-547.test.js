import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

const src = readFileSync(new URL('../src/pages/frontdesk/CheckoutPage.vue', import.meta.url), 'utf8')

test('Dòng 547: phòng nhiều khách còn nợ vẫn mở form chọn khách để check out lẻ khách không có bill', () => {
  assert.ok(src.includes('const canCheckoutSingleGuest = Boolean(singleRoom) && checkoutGuestOptions(singleRoom).length > 1'))
  assert.ok(src.includes('if (unpaidRooms.length > 0 && !canCheckoutSingleGuest) {'))
})
