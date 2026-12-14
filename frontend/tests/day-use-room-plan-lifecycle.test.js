import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { runInNewContext } from 'node:vm'
import { parse } from '@babel/parser'
import { parse as parseSfc } from 'vue/compiler-sfc'
import { computed, ref } from 'vue'
import { arrangeRoomPlanRowItems, resolveRoomPlanDayUseLayout } from '../src/utils/room-plan-day-use-layout.js'
import { markRoomPlanConflicts, roomPlanStayRange } from '../src/utils/room-plan-conflicts.js'

const day = '2026-09-30'
const nextDay = '2026-10-01'
const closeTo = (actual, expected) => {
  assert.ok(Math.abs(actual - expected) < 0.000001, `Expected ${actual} to equal ${expected}`)
}

const component = readFileSync(new URL('../src/pages/reservation/RoomPlanPage.vue', import.meta.url), 'utf8')
const script = parseSfc(component).descriptor.scriptSetup.content
const declarations = parse(script, { sourceType: 'module' }).program.body
const bindings = [
  'formatDateStr',
  'parseDateTime',
  'matchesSelectedStatus',
  'isCheckedOutDayUseBooking',
  'matchesRoomPlanBookingFilters',
  'processedBookings',
  'dynamicStats',
  'isCellOccupied',
].map(name => {
  const node = declarations.find(item => item.id?.name === name ||
    item.declarations?.some(declaration => declaration.id.name === name))
  assert.ok(node, name)
  return script.slice(node.start, node.end)
}).join(';\n')

function createRoomPlan(items, { nightView = true, rooms = [{ room: '101' }, { room: '102' }], dates = [new Date(2026, 8, 30), new Date(2026, 9, 1), new Date(2026, 9, 2)] } = {}) {
  const bookings = ref(items)
  const plan = runInNewContext(`${bindings};\n({ processedBookings, dynamicStats, isCellOccupied })`, {
    computed,
    bookings,
    days: ref(dates.map(fullDate => ({ fullDate, dateStr: formatDateStrLocal(fullDate) }))),
    dbRooms: ref(rooms),
    showNights: ref(nightView),
    selectedStatuses: ref([]),
    selectedCompanies: ref([]),
    selectedRoomTypes: ref([]),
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

function formatDateStrLocal(d) {
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

const baseDayUse = {
  room: '101',
  code: 'GAL-DU1',
  bookingId: 10,
  bookingRoomId: 'DU-101',
  checkIn: `${day} 14:00:00`,
  checkOut: `${day} 18:00:00`,
  arrival_date: day,
  departure_date: day,
  arrival_time: '14:00:00',
  departure_time: '18:00:00',
  isDayUse: true,
  isAvailability: true,
}

test('Day Use chưa ở (0) và đang ở (1) hiện đầy đủ 1 ô và giữ đúng chiều dịch Xem đêm / Xem ngày', () => {
  for (const [status, type] of [[0, 'Reservation'], [1, 'InHouse']]) {
    const stay = { ...baseDayUse, status, type }

    const nightPlan = createRoomPlan([stay], { nightView: true })
    const nightBar = nightPlan.processedBookings.value['101'][0]
    assert.equal(nightBar.isDayUseLayout, false)
    assert.equal(nightBar.leftRatio, 0)
    assert.equal(nightBar.span, 1)
    assert.equal(nightPlan.dynamicStats.value.occ[0], 1)
    assert.equal(nightPlan.dynamicStats.value.av[0], 1)
    assert.equal(nightPlan.isCellOccupied('101', day), true)

    const dayPlan = createRoomPlan([stay], { nightView: false })
    const dayBar = dayPlan.processedBookings.value['101'][0]
    assert.equal(dayBar.isDayUseLayout, false)
    assert.equal(dayBar.leftRatio, 0.5)
    assert.equal(dayBar.span, 1)
  }
})

test('Day Use đã out (2) vẫn hiện trạng thái CheckedOut theo line giờ ở nhưng OCC = 0 và không chiếm ô', () => {
  const checkedOut = { ...baseDayUse, status: 2, type: 'CheckedOut' }

  const dayPlan = createRoomPlan([checkedOut], { nightView: false })
  assert.equal(dayPlan.processedBookings.value['101'].length, 1)
  const dayBar = dayPlan.processedBookings.value['101'][0]
  assert.equal(dayBar.type, 'CheckedOut')
  assert.equal(dayBar.isDayUseLayout, true)
  assert.equal(dayBar.isCheckedOutDayUse, true)
  closeTo(dayBar.leftRatio, 14 / 24)
  closeTo(dayBar.span, 4 / 24)
  assert.equal(dayPlan.dynamicStats.value.occ[0], 0)
  assert.equal(dayPlan.dynamicStats.value.av[0], 2)
  assert.equal(dayPlan.isCellOccupied('101', day), false)

  const nightPlan = createRoomPlan([checkedOut], { nightView: true })
  const nightBar = nightPlan.processedBookings.value['101'][0]
  assert.equal(nightBar.isDayUseLayout, true)
  closeTo(nightBar.leftRatio, 0)
  closeTo(nightBar.span, 0.5)
  assert.equal(nightPlan.dynamicStats.value.occ[0], 0)
  assert.equal(nightPlan.dynamicStats.value.av[0], 2)
  assert.equal(nightPlan.isCellOccupied('101', day), false)
})

test('Day Use đã out không che lượt mới cùng phòng và OCC chỉ đếm lượt mới', () => {
  const checkedOut = { ...baseDayUse, status: 2, type: 'CheckedOut' }
  const nextStay = {
    room: '101',
    code: 'GAL-NEW',
    bookingId: 11,
    bookingRoomId: 'NEW-101',
    status: 0,
    type: 'Reservation',
    checkIn: `${day} 19:00:00`,
    checkOut: `${nextDay} 12:00:00`,
    arrival_date: day,
    departure_date: nextDay,
    arrival_time: '19:00:00',
    departure_time: '12:00:00',
    isDayUse: false,
    isAvailability: true,
  }

  const plan = createRoomPlan([nextStay, checkedOut], { nightView: false })
  const bars = plan.processedBookings.value['101']
  assert.equal(bars.length, 1)
  assert.equal(bars[0].bookingRoomId, 'NEW-101')
  assert.ok(bars.every(bar => !bar.hasConflict))
  assert.equal(plan.dynamicStats.value.occ[0], 1)
  assert.equal(plan.dynamicStats.value.av[0], 1)
})

test('Booking dài ngày không bị ảnh hưởng khi chuyển Xem đêm / Xem ngày', () => {
  const longStay = {
    room: '102',
    code: 'GAL-LONG',
    bookingId: 12,
    bookingRoomId: 'LONG-102',
    status: 1,
    type: 'InHouse',
    checkIn: `${day} 14:00:00`,
    checkOut: '2026-10-02 12:00:00',
    arrival_time: '14:00:00',
    departure_time: '12:00:00',
    isDayUse: false,
    isAvailability: true,
  }

  const nightBar = createRoomPlan([longStay], { nightView: true }).processedBookings.value['102'][0]
  const dayBar = createRoomPlan([longStay], { nightView: false }).processedBookings.value['102'][0]
  assert.equal(nightBar.leftRatio, 0)
  assert.equal(nightBar.span, 2)
  assert.equal(dayBar.leftRatio, 0.5)
  assert.equal(dayBar.span, 2)
})

test('RoomPlanPage ưu tiên CheckoutTime cho Day Use đã checkout và cho phép thao tác ô trống bên dưới', () => {
  assert.match(component, /isCheckedOutDayUse && br\.CheckoutTime/)
  assert.match(component, /if \(booking\.isMoveHistory \|\| isCheckedOutDayUseBooking\(booking\)\) return/)
  assert.match(component, /if \(b\.isMoveHistory \|\| isCheckedOutDayUseBooking\(b\) \|\| b\.bookingRoomId === bk\.bookingRoomId\) return false/)
  assert.match(component, /\(bk\.isMoveHistory \|\| bk\.isCheckedOutDayUse\) \? 'z-\[1\]' : 'z-10'/)
})
