import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

const checkout = readFileSync(new URL('../src/pages/frontdesk/CheckoutPage.vue', import.meta.url), 'utf8')

test('Kéo chuyển bill / cọc: thả vào khách khác cùng phòng không bị bỏ qua, chỉ bỏ qua khi đúng khách đang xem', () => {
  assert.match(checkout, /const sourceGuestId = selectedGuestId\.value \|\| selectedRoomItem\.value\?\.primaryGuestId \|\| null/)
  assert.match(checkout, /String\(destination\.guestId \|\| ''\) === String\(sourceGuestId \|\| ''\)/)
  assert.match(checkout, /\|\| isSameRoomGuest/)
  assert.doesNotMatch(checkout, /\|\| \(room && String\(destination\.roomId\) === String\(selectedRoomItem\.value\?\.roomId \|\| ''\)\)\n/)
})
