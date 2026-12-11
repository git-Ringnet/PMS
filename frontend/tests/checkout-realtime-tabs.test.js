import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { withOrigin, isFromOtherTab } from '../src/utils/broadcast-origin.js'

const read = path => readFileSync(new URL(path, import.meta.url), 'utf8')
const checkout = read('../src/pages/frontdesk/CheckoutPage.vue')
const hkPostBill = read('../src/pages/housekeeping/components/PostBillHousekeepingTab.vue')

test('Hóa đơn realtime: tin source=checkout từ tab khác phải được tải lại, tin của chính tab thì bỏ qua', () => {
  assert.match(checkout, /payload\.source === 'checkout' && !isFromOtherTab\(payload\)\) return/)
  assert.doesNotMatch(checkout, /typeof payload !== 'object' \|\| payload\.source === 'checkout'\) return/)
  const own = withOrigin({ type: 'booking-updated', bookingId: 1, source: 'checkout' }, 'tab-a')
  assert.equal(isFromOtherTab(own, 'tab-a'), false)
  assert.equal(isFromOtherTab(own, 'tab-b'), true)
})

test('Hóa đơn realtime: làm mới do nhận tin từ ngoài không phát lại (tránh 2 tab đẩy tin qua lại vô hạn)', () => {
  assert.match(checkout, /setTimeout\(\(\) => \{ refreshCheckoutData\(\{ notifyOthers: false \}\) \}, 300\)/)
  // Task 570: tin từ máy khác (Echo) đi qua handleExternalBookingUpdate ở trên nên cũng không phát lại.
  assert.equal((checkout.match(/\.listen\('[^']+', onEchoCheckoutChanged\)/g) || []).length, 2)
  assert.match(checkout, /if \(notifyOthers\) notifyCheckoutDataChanged\(currentBookingId\)/)
})

test('Post bill HK báo Hóa đơn ở tab khác tải lại', () => {
  assert.match(hkPostBill, /notifyBookingsUpdated\(selectedOption\.value\?\.bookingId\)/)
})
