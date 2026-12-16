import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

import { buildRateCodeDailyPrices } from '../src/utils/rate-code-pricing.js'

// Dòng 526 (note 03/12): đổi bảng giá của mã giá, mở lại booking đã tạo trước đó phải giữ giá cũ
// (cả giá từng đêm và giá phòng), với mọi loại mã giá (có / không giá theo ngày).
const source = readFileSync(new URL('../src/pages/reservation/CreateRegistrationPage.vue', import.meta.url), 'utf8').replace(/\r\n/g, '\n')
const rateSetupSource = readFileSync(new URL('../src/pages/config/components/RateSetup.vue', import.meta.url), 'utf8').replace(/\r\n/g, '\n')
const upgradeModalSource = readFileSync(new URL('../src/pages/reservation/components/UpgradeModal.vue', import.meta.url), 'utf8').replace(/\r\n/g, '\n')
const roomMoveModalSource = readFileSync(new URL('../src/components/RoomMoveModal.vue', import.meta.url), 'utf8').replace(/\r\n/g, '\n')
const start = source.indexOf('function applyRateCodeDailyPricesToRoom(')
const bodyEnd = source.indexOf('\n}\n', start)
const body = source.slice(start, bodyEnd > start ? bodyEnd + 2 : undefined)

function makeApplyRateCodeFn({ rateCodes, classes, editableFrom = '2026-08-09' }) {
  return new Function(
    'roomRateCodes', 'roomClasses', 'buildRateCodeDailyPrices', 'resolveRoomFormName',
    'cleanDateStr', 'isServiceRateEditable', 'calculateRoomTotal', 'room', 'opts',
    `return (${body})(room, opts)`,
  ).bind(
    null,
    { value: rateCodes },
    { value: classes },
    buildRateCodeDailyPrices,
    () => 'Standard Form',
    v => String(v || '').slice(0, 10),
    date => date >= editableFrom,
    r => Object.values(r.dailyRoomPrices || {}).reduce((s, v) => s + Number(v || 0), 0) || r.price,
  )
}

test('row 526: loading a saved booking keeps saved night rates for every kind of rate code', () => {
  assert.ok(start > 0)
  assert.match(body, /const keepSaved = keepSavedRates\s*\n/)
  assert.doesNotMatch(body, /rateCodeKeepsSavedNightRates/)
})

test('row 526: loading a saved booking keeps the saved room price instead of the new rate table price', () => {
  const apply = makeApplyRateCodeFn({
    rateCodes: [{
      Ma: 'FIX', IsDaily: false,
      rate_plans: [{ Code: 'DEFAULT', Period: { 'DEFAULT_SUP_Standard Form': 540000 } }],
    }],
    classes: [{ id: 2, code: 'SUP' }],
  })
  const room = {
    bookingRoomId: 101, roomClassId: 2, rateCode: 'FIX', checkIn: '2026-08-09', checkOut: '2026-08-10',
    price: 0, services: [], dailyRoomPrices: { '2026-08-09': 100000 },
  }
  apply(room, { keepSavedRates: true })
  assert.equal(room.price, 0)
  assert.equal(room.dailyRoomPrices['2026-08-09'], 100000)
})

test('row 526: changing the room class without picking the rate code again sends keepAgreedRate so the agreed price is kept', () => {
  assert.match(source, /keepAgreedRate: !!r\._preserveAgreedRate,/)
  assert.match(source, /keepAgreedRate: !!room\._preserveAgreedRate,/)
  assert.match(source, /room\.roomNumber = '' \/\/ reset số phòng cũ\s*\n\s*room\._preserveAgreedRate = true/)
})

test('row 526: saved room missing RM rows and room-class swap keep agreed price across date edits', () => {
  const apply = makeApplyRateCodeFn({
    rateCodes: [{
      Ma: 'STDNEW', IsDaily: false,
      rate_plans: [{ Code: 'DEFAULT', Period: { DEFAULT_SUP_StandardForm: 540000, 'DEFAULT_SUP_Standard Form': 540000, 'DEFAULT_FAM_Standard Form': 950000 } }],
    }],
    classes: [
      { id: 1, code: 'FAM', name: 'Family' },
      { id: 2, code: 'SUP', name: 'Superior' },
    ],
  })

  // Saved booking missing RM rows keeps saved 1,200,000 instead of jumping to 540,000
  const savedMissingRm = {
    bookingRoomId: 101, roomClassId: 2, roomClassCode: 'SUP', shape: 'Standard Form',
    rateCode: 'STDNEW', checkIn: '2026-08-09', checkOut: '2026-08-11',
    savedStay: { checkIn: '2026-08-09', checkOut: '2026-08-11' },
    price: 1200000, services: [], dailyRoomPrices: null,
  }
  apply(savedMissingRm, { keepSavedRates: true })
  assert.equal(savedMissingRm.price, 1200000)
  assert.deepEqual(savedMissingRm.dailyRoomPrices, { '2026-08-09': 1200000, '2026-08-10': 1200000 })

  // Unsaved room whose class switched FAM -> SUP keeps 950,000 even if stay nights extend
  const swappedRoom = {
    bookingRoomId: null, roomClassId: 2, roomClassCode: 'SUP', shape: 'Standard Form',
    rateCode: 'STDNEW', checkIn: '2026-08-09', checkOut: '2026-08-12',
    price: 950000, _preserveAgreedRate: true, services: [],
    dailyRoomPrices: { '2026-08-09': 950000, '2026-08-10': 950000 },
  }
  apply(swappedRoom, { keepSavedRates: !!(swappedRoom.bookingRoomId || swappedRoom._preserveAgreedRate) })
  assert.equal(swappedRoom.price, 950000)
  assert.deepEqual(swappedRoom.dailyRoomPrices, { '2026-08-09': 950000, '2026-08-10': 950000, '2026-08-11': 950000 })
})

test('row 526: date/nights handlers, loadBookings, and openBookingModalByCode preserve saved or agreed rates', () => {
  assert.equal((source.match(/applyRatesAfterStayDateChange\(r\)/g) || []).length, 2)
  assert.equal((source.match(/applyRatesAfterStayDateChange\(room\)/g) || []).length, 3)
  assert.match(source, /return applyRateCodeDailyPricesToRoom\(room, \{ keepSavedRates: hasBookingRoomId\(room\) \}\)/)
  assert.match(source, /const preserveAgreed = keepSaved \|\| !!room\._preserveAgreedRate/)
  const loadBookingsBlock = source.slice(source.indexOf('async function loadBookings('), source.indexOf('function bookingToTab('))
  assert.ok((loadBookingsBlock.match(/hydrateLoadedRateCodePrices\(\)/g) || []).length >= 2)
  const openByCodeBlock = source.slice(source.indexOf('async function openBookingModalByCode('), source.indexOf('async function openBookingModalByCode(') + 1800)
  assert.ok((openByCodeBlock.match(/replaceBookingTab\(bItem\)\s*\n\s*hydrateLoadedRateCodePrices\(\)/g) || []).length >= 2)
})

test('row 526: RateSetup resets matrix dirty snapshot, normalizes batch dates, enforces v-feature on save, and locks past dates on grid', () => {
  assert.match(rateSetupSource, /initialRateStateString\.value = JSON\.stringify\(\{ form: rateFormState, matrix: rateMatrix, daily: dailyMappingsList\.value \}\)/)
  assert.match(rateSetupSource, /normalizeRateDate\(plan\?\.BeginDate\)/)
  assert.match(rateSetupSource, /if \(normalizeRateDate\(dateStr\) < sysDateStr\)/)
  assert.match(rateSetupSource, /:disabled="isSavingDailyMappings \|\| normalizeRateDate\(mapping\.Date\) < getTodayString\(\)"/)
  assert.match(rateSetupSource, /v-feature="isEditing \? \['config\.rates\.edit', 'Cập nhật chính sách giá'\] : \['config\.rates\.create', 'Tạo bảng giá \/ giá chuẩn'\]"/)
  assert.match(rateSetupSource, /v-feature="isModalEditing \? \['config\.rates\.edit', 'Cập nhật chính sách giá'\] : \['config\.rates\.create', 'Tạo bảng giá \/ giá chuẩn'\]"/)
})

test('row 526: UpgradeModal and RoomMoveModal resolve rate codes via resolveRateCodePrice and keep price when unchanged', () => {
  assert.match(upgradeModalSource, /resolveRateCodePrice\(\[matchedRc\]/)
  assert.match(upgradeModalSource, /data\.rate_code = upgradeTargetRateCode\.value \|\| null/)
  assert.doesNotMatch(upgradeModalSource, /else if \(matchedClass\) \{\s*r\.price = Number\(matchedClass\.room_price/)
  assert.match(roomMoveModalSource, /resolveRateCodePrice\(\[matchedRc\]/)
})
