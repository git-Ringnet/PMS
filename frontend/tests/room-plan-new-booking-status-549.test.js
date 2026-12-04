import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { statusesSelectableForRoomAssignment } from '../src/utils/registration-status.js'

// Dòng 549 (note 30/11): tạo booking mới trên Kế hoạch phòng (có gán phòng) không được hiện các tình trạng
// đăng ký không ảnh hưởng phòng (registration_statuses.is_availability = 0).
const roomPlan = readFileSync(new URL('../src/pages/reservation/RoomPlanPage.vue', import.meta.url), 'utf8')

const statuses = [
  { id: 1, booking_status_id: 1, name: 'Guaranteed', is_availability: 1 },
  { id: 2, booking_status_id: 20, name: 'None Guaranteed', is_availability: true },
  { id: 3, booking_status_id: 25, name: 'Noshow', is_availability: 0 },
  { id: 4, booking_status_id: 24, name: 'Cancelled', is_availability: '0' },
  { id: 5, booking_status_id: 30, name: 'Waiting', is_availability: false },
  { id: 6, booking_status_id: 31, name: 'Ẩn', is_availability: 1, is_hidden: true },
  { id: 7, booking_status_id: null, name: 'Không mã', is_availability: 1 },
  { id: 8, booking_status_id: 40, name: 'Chưa cấu hình', is_availability: null },
]

test('row 549: only statuses that hold a room (is_availability = 1) are selectable when creating a booking with a room', () => {
  assert.deepEqual(statusesSelectableForRoomAssignment(statuses).map(s => s.name), ['Guaranteed', 'None Guaranteed', 'Chưa cấu hình'])
  assert.deepEqual(statusesSelectableForRoomAssignment(null), [])
})

test('row 549: the Room Plan quick booking dropdown uses that filter', () => {
  const select = roomPlan.slice(roomPlan.indexOf('v-model="quickBookingForm.registrationStatusId"'), roomPlan.indexOf('v-model="quickBookingForm.registrationStatusId"') + 900)
  assert.match(select, /statusesSelectableForRoomAssignment\(registrationStatuses\)/)
  assert.match(roomPlan, /import \{[^}]*statusesSelectableForRoomAssignment[^}]*\} from '@\/utils\/registration-status'/)
})
