import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

// Dòng 565 (note 02/12): module Sale không cho phép giao phòng (check in) -> nút vẫn hiện nhưng xám, không bấm được.
const read = rel => readFileSync(new URL(rel, import.meta.url), 'utf8')
const registration = read('../src/pages/reservation/CreateRegistrationPage.vue')
const roomPlan = read('../src/pages/reservation/RoomPlanPage.vue')

test('row 565: the Check-in dock button of the registration page is greyed out (not hidden) in the Sale module', () => {
  const label = '<div class="dock-group-label">Giao phòng</div>'
  const at = registration.indexOf(label)
  assert.doesNotMatch(registration.slice(at - 120, at), /v-if="currentBookingModule !== 'SALE'"/)
  const button = registration.slice(at, at + 900)
  assert.match(button, /opacity-50 pointer-events-none cursor-not-allowed': isCheckInDisabled \|\| currentBookingModule === 'SALE'/)
  assert.match(button, /@click="!isCheckInDisabled && currentBookingModule !== 'SALE' && triggerAction\('GIAO PHÒNG'\)"/)
})

test('row 565: the GIAO PHÒNG action still refuses to run in the Sale module', () => {
  const action = registration.slice(registration.indexOf("actionName === 'GIAO PHÒNG'"), registration.indexOf("actionName === 'GIAO PHÒNG'") + 500)
  assert.match(action, /currentBookingModule\.value === 'SALE'/)
})

test('row 565: the Room Plan "Giao phòng" menu item is disabled in the Sale module', () => {
  assert.match(roomPlan, /const isSaleModule = computed\(\(\) => currentBookingModule\.value === 'SALE'\)/)
  const at = roomPlan.indexOf('v-if="canCheckInBooking(contextMenu.booking)"')
  const item = roomPlan.slice(at, at + 500)
  assert.match(item, /:disabled="isSaleModule"/)
  assert.match(item, /@click="!isSaleModule && triggerMenuAction\('Giao phòng'\)"/)
})
