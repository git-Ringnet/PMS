import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { buildRateCodeDailyPrices } from '../src/utils/rate-code-pricing.js'

// Dòng 526: booking đã tạo rồi mới sửa bảng giá; đổi ngày ở thì đêm đã chốt giữ giá cũ, chỉ đêm mới thêm lấy giá hiện tại.
const source = readFileSync(new URL('../src/pages/reservation/CreateRegistrationPage.vue', import.meta.url), 'utf8').replace(/\r\n/g, '\n')

function functionSource(name) {
  const match = source.match(new RegExp(`(?:async )?function ${name}\\([\\s\\S]*?\\n}\\n`))
  assert.ok(match, `không tìm thấy hàm ${name}`)
  return match[0]
}

const rateCodes = [{
  Ma: 'STANDARD', IsDaily: false, AllowChangeRate: true,
  rate_plans: [{ Code: 'DEFAULT', Period: { DEFAULT_DLX_Twin: 1200000 } }],
}, {
  Ma: 'DAILY', IsDaily: true,
  rate_plans: [{ Code: 'CT', Period: { CT_DLX_Twin: 1200000 } }],
  daily_mappings: ['2026-09-02', '2026-09-03', '2026-09-04'].map(date => ({ Date: date, Code: 'CT' })),
}]

function recalculate(room) {
  const run = new Function(
    'buildRateCodeDailyPrices', 'roomRateCodes', 'roomClasses', 'resolveRoomFormName', 'cleanDateStr', 'isServiceRateEditable', 'calculateRoomTotal', 'hasBookingRoomId', 'room',
    `${functionSource('applyRateCodeDailyPricesToRoom')}\n${functionSource('applyRatesAfterStayDateChange')}\nreturn applyRatesAfterStayDateChange(room)`,
  )
  run(
    buildRateCodeDailyPrices, { value: rateCodes }, { value: [{ id: 1, code: 'DLX' }] },
    () => 'Twin', value => String(value).slice(0, 10), date => date >= '2026-09-02', () => 0, item => Boolean(item.bookingRoomId), room,
  )
  return room
}

const savedRoom = (extra = {}) => ({
  bookingRoomId: 'G0000001', roomClassId: 1, roomClassCode: 'DLX', rateCode: 'STANDARD', price: 1100000,
  checkIn: '2026-09-02', checkOut: '2026-09-05',
  savedStay: { checkIn: '2026-09-02', checkOut: '2026-09-04' },
  dailyRoomPrices: { '2026-09-02': 1100000, '2026-09-03': 1100000 },
  services: ['2026-09-02', '2026-09-03'].map(date => ({ service_code: 'RM', service_date: date, rate: 1100000, quantity: 1 })),
  ...extra,
})

test('row 526: extending a saved stay keeps the agreed nights, only the new night takes the current price', () => {
  const room = recalculate(savedRoom())
  assert.deepEqual(room.dailyRoomPrices, { '2026-09-02': 1100000, '2026-09-03': 1100000, '2026-09-04': 1200000 })
  assert.equal(room.price, 1100000)
  assert.deepEqual(room.services.map(service => service.rate), [1100000, 1100000])
})

test('row 526: a night price edited before the date change is kept', () => {
  const room = recalculate(savedRoom({ dailyRoomPrices: { '2026-09-02': 1100000, '2026-09-03': 990000 } }))
  assert.equal(room.dailyRoomPrices['2026-09-03'], 990000)
})

for (const rateCode of ['STANDARD', 'DAILY']) {
  test(`row 526: ${rateCode} keeps the agreed rate for a missing RM inside the original stay`, () => {
    const room = recalculate(savedRoom({
      rateCode, dailyRoomPrices: { '2026-09-02': 900000 },
      services: [{ service_code: 'RM', service_date: '2026-09-02', rate: 900000, quantity: 1 }],
    }))
    assert.deepEqual(room.dailyRoomPrices, { '2026-09-02': 900000, '2026-09-03': 1100000, '2026-09-04': 1200000 })
    assert.equal(room.price, 1100000)
  })

  test(`row 526: ${rateCode} keeps zero for old nights without RM and prices a new night normally`, () => {
    const room = recalculate(savedRoom({ rateCode, price: 0, dailyRoomPrices: null, services: [] }))
    assert.deepEqual(room.dailyRoomPrices, { '2026-09-02': 0, '2026-09-03': 0, '2026-09-04': 1200000 })
    assert.equal(room.price, 0)
  })
}

test('row 526: a room that is not saved yet still follows the current price table', () => {
  const room = recalculate(savedRoom({ bookingRoomId: null, dailyRoomPrices: null, services: [] }))
  assert.deepEqual(room.dailyRoomPrices, { '2026-09-02': 1200000, '2026-09-03': 1200000, '2026-09-04': 1200000 })
  assert.equal(room.price, 1200000)
})

test('row 526: explicitly choosing a different rate code clears the previous agreed-rate override', async () => {
  const room = savedRoom({ rateCode: 'OLD', price: 0, _preserveAgreedRate: true, _manualRate: true })
  const bindings = {
    nextRateCodeRequestVersion: () => 1,
    hasBookingRoomId: () => true,
    isRoomAllocationCandidate: () => true,
    refreshRoomRateCodes: async () => {},
    isLatestRateCodeRequest: () => true,
    roomRateCodes: { value: rateCodes },
    modalForm: { value: {} },
    applyRateCodeDailyPricesToRoom: selectedRoom => {
      assert.equal(selectedRoom._preserveAgreedRate, false)
      assert.equal(selectedRoom._manualRate, false)
      selectedRoom.price = 1200000
      return true
    },
  }
  const changeRate = new Function(...Object.keys(bindings), `${functionSource('handleRoomRateCodeChange')}
    return handleRoomRateCodeChange`)(...Object.values(bindings))
  await changeRate(room, 'STANDARD')
  assert.equal(room.price, 1200000)
})

test('row 526: no stay-date handler of the grid reprices saved rooms any more', () => {
  const calls = source.match(/applyRatesAfterStayDateChange\(/g) || []
  assert.equal(calls.length, 5) // 1 khai báo + 4 chỗ đổi ngày (2 ở đầu đăng ký, 2 ở dòng phòng)
})
