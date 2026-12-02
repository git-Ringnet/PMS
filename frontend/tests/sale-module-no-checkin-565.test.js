import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

// Dòng 565 (note 02/12): module Sale không cho phép giao phòng (check in).
const read = rel => readFileSync(new URL(rel, import.meta.url), 'utf8')
const registration = read('../src/pages/reservation/CreateRegistrationPage.vue')
const roomPlan = read('../src/pages/reservation/RoomPlanPage.vue')

test('row 565: the Check-in dock button of the registration page is hidden in the Sale module', () => {
  const group = registration.slice(registration.indexOf('<div class="dock-group-label">Giao phòng</div>') - 120, registration.indexOf('<div class="dock-group-label">Giao phòng</div>'))
  assert.match(group, /v-if="currentBookingModule !== 'SALE'"/)
})

test('row 565: the GIAO PHÒNG action refuses to run in the Sale module', () => {
  const action = registration.slice(registration.indexOf("actionName === 'GIAO PHÒNG'"), registration.indexOf("actionName === 'GIAO PHÒNG'") + 500)
  assert.match(action, /currentBookingModule\.value === 'SALE'/)
})

test('row 565: the Room Plan "Giao phòng" menu is hidden in the Sale module', () => {
  assert.match(roomPlan, /const isSaleModule = computed\(\(\) => currentBookingModule\.value === 'SALE'\)/)
  assert.match(roomPlan, /v-if="canCheckInBooking\(contextMenu\.booking\) && !isSaleModule"/)
})
