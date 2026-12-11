import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { runInNewContext } from 'node:vm'
import { parse } from '@babel/parser'
import { parse as parseSfc } from 'vue/compiler-sfc'
import { computed, ref } from 'vue'
import { resolveRoomPlanDayUseLayout, arrangeRoomPlanRowItems } from '../src/utils/room-plan-day-use-layout.js'
import { markRoomPlanConflicts, roomPlanStayRange } from '../src/utils/room-plan-conflicts.js'

const day = '2026-08-30'
const component = readFileSync(new URL('../src/pages/reservation/RoomPlanPage.vue', import.meta.url), 'utf8')
const script = parseSfc(component).descriptor.scriptSetup.content
const declarations = parse(script, { sourceType: 'module' }).program.body
const bindings = [
  'formatDateStr', 'parseDateTime', 'matchesSelectedStatus',
  'isCheckedOutDayUseBooking', 'matchesRoomPlanBookingFilters', 'processedBookings',
  'isCellOccupied',
].map(name => {
  const node = declarations.find(node => node.id?.name === name ||
    node.declarations?.some(declaration => declaration.id.name === name))
  assert.ok(node, name)
  return script.slice(node.start, node.end)
}).join(';\n')

function roomPlan(items, { nightView = true, dates = [new Date(2026, 7, 30), new Date(2026, 7, 31)] } = {}) {
  const bookings = ref(items)
  const plan = runInNewContext(`${bindings};\n({ processedBookings, isCellOccupied })`, {
    computed,
    bookings,
    days: ref(dates.map(fullDate => ({ fullDate }))),
    dbRooms: ref([{ room: '106' }]),
    showNights: ref(nightView),
    selectedStatuses: ref([]),
    selectedCompanies: ref([]),
    batchResizeState: ref(null),
    resizeState: ref(null),
    hotelSettings: ref({}),
    resolveRoomPlanDayUseLayout,
    arrangeRoomPlanRowItems,
    markRoomPlanConflicts,
    roomPlanStayRange,
  })
  return { ...plan, bookings }
}

const source = {
  room: '106', code: 'OLD', bookingId: 3, bookingRoomId: 'R3', status: 100, type: 'Moved',
  checkIn: `${day} 16:02:48`, checkOut: `${day} 16:03:24`,
  arrival_time: '16:02:48', departure_time: '16:03:24',
  isMoveHistory: true, isAvailability: false, isDayUse: false,
}
const newStay = {
  room: '106', code: 'NEW', bookingId: 4, bookingRoomId: 'R4', status: 1, type: 'InHouse',
  checkIn: `${day} 16:03:35`, checkOut: '2026-08-31 12:00:00',
  arrival_time: '16:03:35', departure_time: '12:00:00',
  isAvailability: true, isDayUse: false,
}
const multiDaySource = {
  ...source, room: '103', code: 'GAL3', bookingRoomId: 'R3-103',
  checkIn: '2026-08-30 16:12:35', checkOut: '2026-08-31 16:16:30',
  arrival_time: '16:12:35', departure_time: '16:16:30',
}
const multiDayDestination = {
  ...newStay, room: '102', code: 'GAL3', bookingId: 3, bookingRoomId: 'R3-102',
  checkIn: '2026-08-31 16:16:30', checkOut: '2026-09-02 12:00:00', arrival_time: '16:16:30',
}

test('Task 531: phòng nguồn mất thanh ngay khi dữ liệu chuyển phòng được cập nhật', () => {
  const currentSource = { ...source, status: 1, type: 'InHouse', isMoveHistory: false, isAvailability: true }
  const destination = { ...currentSource, room: '102', bookingRoomId: 'R3-next', checkOut: '2026-09-02 12:00:00' }
  const plan = roomPlan([currentSource])
  assert.equal(plan.processedBookings.value['106'][0].bookingRoomId, 'R3')
  plan.bookings.value = [source, destination]
  assert.equal(plan.processedBookings.value['106'], undefined)
  assert.equal(plan.isCellOccupied('106', day), false)
  assert.equal(plan.processedBookings.value['102'][0].bookingRoomId, 'R3-next')
  assert.equal(plan.isCellOccupied('102', day), true)
})

test('Task 531: lượt còn khách và lượt mới vẫn giữ ô phòng', () => {
  const roomWithGuests = { ...source, status: 1, type: 'InHouse', isMoveHistory: false, isAvailability: true }
  assert.equal(roomPlan([roomWithGuests]).isCellOccupied('106', day), true)
  const plan = roomPlan([source, newStay])
  assert.equal(plan.processedBookings.value['106'].length, 1)
  assert.equal(plan.processedBookings.value['106'][0].bookingRoomId, 'R4')
  assert.equal(plan.isCellOccupied('106', day), true)
})

test('Task 531: GAL3 giữ đoạn đã ở 103 nhưng thanh dừng trước ô ngày chuyển', () => {
  const nextStay = {
    ...newStay, room: '103', checkIn: '2026-08-31 17:30:00', checkOut: '2026-09-01 12:00:00',
  }
  for (const nightView of [true, false]) {
    const plan = roomPlan([nextStay, multiDayDestination, multiDaySource], { nightView })
    const history = plan.processedBookings.value['103'].find(booking => booking.isMoveHistory)
    const newBooking = plan.processedBookings.value['103'].find(booking => !booking.isMoveHistory)
    assert.ok(history, 'GAL3 phải hiện trong phòng 103 vào ngày 30/08')
    assert.equal(history.startIndex + history.leftRatio + history.span, 1)
    assert.equal(newBooking.startIndex, 1)
    assert.equal(newBooking.hasConflict, false)
    assert.equal(plan.processedBookings.value['102'][0].startIndex, 1)
    assert.equal(roomPlan([multiDaySource], { nightView }).isCellOccupied('103', '2026-08-31'), false)
  }
})

test('Task 531: đoạn nguồn đi qua cuối kỳ hiển thị hết ô cuối, còn lưới bắt đầu ngày chuyển thì ẩn', () => {
  for (const nightView of [true, false]) {
    const source = { ...multiDaySource, checkIn: '2026-08-29 16:12:35', checkOut: '2026-09-01 16:16:30' }
    const plan = roomPlan([source], { nightView })
    const history = plan.processedBookings.value['103'][0]
    assert.equal(history.startIndex + history.leftRatio + history.span, 2)
  }
  const plan = roomPlan([multiDaySource, multiDayDestination], { dates: [new Date(2026, 7, 31)] })
  assert.equal(plan.processedBookings.value['103'], undefined)
  assert.equal(plan.processedBookings.value['102'][0].startIndex, 0)
})

test('Task 531: lịch sử Day Use không tạo cảnh báo, hai lượt thật giao giờ vẫn tạo cảnh báo', () => {
  const dayUse = {
    ...newStay, checkIn: `${day} 15:00`, checkOut: `${day} 17:00`,
    arrival_time: '15:00', departure_time: '17:00', isDayUse: true,
  }
  const history = { ...source, isDayUse: true }
  const movedPlan = roomPlan([dayUse, history])
  assert.equal(movedPlan.processedBookings.value['106'].length, 1)
  assert.ok(movedPlan.processedBookings.value['106'].every(booking => !booking.hasConflict))
  const secondStay = { ...history, status: 1, isAvailability: true, isMoveHistory: false, type: 'InHouse' }
  assert.ok(roomPlan([dayUse, secondStay]).processedBookings.value['106'].every(booking => booking.hasConflict))
})

test('Task 531: lượt checkout qua đêm và khóa phòng giữ cách hiển thị hiện có', () => {
  const checkout = { ...newStay, status: 2, type: 'CheckedOut' }
  const lock = {
    room: '106', code: 'LOCK', type: 'OOO',
    checkIn: `${day} 00:00:00`, checkOut: `${day} 23:59:00`,
  }
  assert.equal(roomPlan([checkout]).processedBookings.value['106'][0].type, 'CheckedOut')
  const lockedPlan = roomPlan([source, lock])
  assert.equal(lockedPlan.processedBookings.value['106'].length, 1)
  assert.equal(lockedPlan.processedBookings.value['106'][0].code, 'LOCK')
  assert.equal(lockedPlan.isCellOccupied('106', day), true)
})
