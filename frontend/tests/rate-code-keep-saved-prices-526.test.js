import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

// Dòng 526 (note 03/12): đổi bảng giá của mã giá, mở lại booking đã tạo trước đó phải giữ giá cũ
// (cả giá từng đêm và giá phòng), với mọi loại mã giá (có / không giá theo ngày).
const source = readFileSync(new URL('../src/pages/reservation/CreateRegistrationPage.vue', import.meta.url), 'utf8')
const start = source.indexOf('function applyRateCodeDailyPricesToRoom(')
const body = source.slice(start, source.indexOf('\n}\n', start))

test('row 526: loading a saved booking keeps saved night rates for every kind of rate code', () => {
  assert.ok(start > 0)
  assert.match(body, /const keepSaved = keepSavedRates\s*\n/)
  assert.doesNotMatch(body, /rateCodeKeepsSavedNightRates/)
})

test('row 526: loading a saved booking keeps the saved room price instead of the new rate table price', () => {
  assert.match(body, /const savedRoomPrice = Number\(room\.price\) \|\| 0/)
  assert.match(body, /room\.price = keepSaved && savedRoomPrice > 0\s*\?\s*savedRoomPrice/)
  assert.doesNotMatch(body, /keepSaved \? configuredPrices : dailyPrices/)
})

test('row 526: changing the room class without picking the rate code again sends keepAgreedRate so the agreed price is kept', () => {
  assert.match(source, /keepAgreedRate: !!r\._preserveAgreedRate,/)
  assert.match(source, /room\.roomNumber = '' \/\/ reset số phòng cũ\s*\n\s*room\._preserveAgreedRate = true/)
})
