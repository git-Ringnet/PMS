import test from 'node:test'
import assert from 'node:assert/strict'

import {
  normalizeRoomPlanQuickBookingRateCode,
  resolveRoomPlanQuickBookingRateMode,
  resolveRoomPlanQuickBookingSelectedRateCode,
  resolveRoomPlanQuickBookingUnitPrice,
} from '../src/utils/room-plan-quick-booking-pricing.js'

test('Kế hoạch phòng: nhiều giá chuẩn hiển thị 0 nhưng giữ giá từng phòng khi chưa nhập tay', () => {
  assert.deepEqual(resolveRoomPlanQuickBookingRateMode({
    unitRates: [850000, 1150000],
    rateCode: '',
  }), { formRate: 0, useConfiguredPricePerRoom: false })

  assert.equal(resolveRoomPlanQuickBookingUnitPrice({
    configuredRoomPrice: 850000,
    formRate: 0,
  }), 850000)
  assert.equal(resolveRoomPlanQuickBookingUnitPrice({
    configuredRoomPrice: 1150000,
    formRate: 0,
  }), 1150000)
  assert.equal(resolveRoomPlanQuickBookingUnitPrice({
    configuredRoomPrice: 850000,
    formRate: 720000,
    hasManualRate: true,
  }), 720000)
  assert.equal(resolveRoomPlanQuickBookingUnitPrice({
    configuredRoomPrice: 650000,
    formRate: 5000000,
    hasManualRate: true,
  }), 5000000)
})

test('Kế hoạch phòng: Rate Code luôn lấy giá theo từng phòng và khóa giá nhập', () => {
  assert.deepEqual(resolveRoomPlanQuickBookingRateMode({
    unitRates: [950000, 1050000],
    rateCode: 'BAR',
  }), { formRate: 0, useConfiguredPricePerRoom: true })

  assert.equal(resolveRoomPlanQuickBookingUnitPrice({
    configuredRoomPrice: 950000,
    rateCode: 'BAR',
    formRate: 720000,
    hasManualRate: true,
  }), 950000)
})

test('Kế hoạch phòng: giá chuẩn 0 là giá hợp lệ, không fallback giá cứng', () => {
  assert.equal(resolveRoomPlanQuickBookingUnitPrice({
    configuredRoomPrice: 890000,
    formRate: 0,
  }), 890000)
  assert.equal(resolveRoomPlanQuickBookingUnitPrice({
    configuredRoomPrice: 0,
    formRate: 720000,
  }), 0)
})

test('Kế hoạch phòng: Rate Code chỉ có khoảng trắng được coi là chưa chọn', () => {
  assert.equal(normalizeRoomPlanQuickBookingRateCode('   '), null)
  assert.equal(normalizeRoomPlanQuickBookingRateCode(' BAR '), 'BAR')
  assert.equal(resolveRoomPlanQuickBookingUnitPrice({
    configuredRoomPrice: 650000,
    rateCode: '   ',
    formRate: 100000,
    hasManualRate: true,
  }), 100000)
})

test('Kế hoạch phòng: chỉ mã giá có trong dropdown mới được gửi khi lưu', () => {
  const rateCodes = [{ Ma: 'BAR' }]
  assert.equal(resolveRoomPlanQuickBookingSelectedRateCode({ rateCode: 'FIT', rateCodes }), null)
  assert.equal(resolveRoomPlanQuickBookingSelectedRateCode({ rateCode: ' BAR ', rateCodes }), 'BAR')
})

test('Task 578: tạo đăng ký từ Kế hoạch phòng lấy ăn sáng theo DefaultBreakfast, có mã giá thì theo mã giá', async () => {
  const { resolveRoomPlanQuickBookingBreakfast } = await import('../src/utils/room-plan-quick-booking-pricing.js')
  assert.equal(resolveRoomPlanQuickBookingBreakfast({ settings: { DefaultBreakfast: 0 } }), false)
  assert.equal(resolveRoomPlanQuickBookingBreakfast({ settings: { DefaultBreakfast: 1 } }), true)
  assert.equal(resolveRoomPlanQuickBookingBreakfast({ rateCode: { IncludeBF: true }, settings: { DefaultBreakfast: 0 } }), true)
  assert.equal(resolveRoomPlanQuickBookingBreakfast({ rateCode: { IncludeBF: false }, settings: { DefaultBreakfast: 1 } }), false)

  const { readFileSync } = await import('node:fs')
  const page = readFileSync(new URL('../src/pages/reservation/RoomPlanPage.vue', import.meta.url), 'utf8')
  assert.doesNotMatch(page, /breakfastIncluded: true/)
})
