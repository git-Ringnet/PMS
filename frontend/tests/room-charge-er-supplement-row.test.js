import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { findStoredRoomCharge, isRoomChargeCode } from '../src/utils/room-charge-rows.js'

test('phụ thu ER không phải tiền phòng RM', () => {
  assert.equal(isRoomChargeCode('RM'), true)
  assert.equal(isRoomChargeCode('ROOM_CHARGE'), true)
  assert.equal(isRoomChargeCode('ER'), false)
})

test('đêm có dòng ER nhưng chưa có RM: không lấy ER làm tiền phòng', () => {
  const services = [{ id: 1, service_code: 'ER', service_date: '2026-09-04', rate: 250000 }]
  assert.equal(findStoredRoomCharge(services, '2026-09-04'), undefined)
})

test('đêm có cả ER và RM: lấy đúng dòng RM dù ER đứng trước', () => {
  const services = [
    { id: 1, service_code: 'ER', service_date: '2026-09-04', rate: 250000 },
    { id: 2, service_code: 'RM', service_date: '2026-09-04', rate: 750000 },
  ]
  assert.equal(findStoredRoomCharge(services, '2026-09-04').id, 2)
})

test('màn đăng ký không coi ER là tiền phòng và vẫn liệt kê ER như dịch vụ bổ sung', () => {
  const src = readFileSync(new URL('../src/pages/reservation/CreateRegistrationPage.vue', import.meta.url), 'utf8')
  assert.match(src, /findStoredRoomCharge\(room\.services, dStr, cleanDateStr\)/)
  assert.doesNotMatch(src, /code === 'ROOM_CHARGE' \|\| code === 'ER'/)
  assert.doesNotMatch(src, /\['RM', 'ROOM_CHARGE', 'ER', 'EB'\]/)
})
