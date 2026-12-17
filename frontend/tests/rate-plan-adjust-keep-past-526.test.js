import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

import { resolveRateCodePrice } from '../src/utils/rate-code-pricing.js'

// Dòng 526 (note 04/12): sửa giá loại giá CT chỉ áp dụng từ ngày điều chỉnh;
// ngày trước đó giữ giá cũ đã lưu trên lịch giá theo ngày (mapping.Period).
const rateCodes = [{
  Ma: 'ROH',
  IsDaily: true,
  rate_plans: [
    { Code: 'TT', Period: { TT_SUPT_Twin: 540000 } },
    { Code: 'CT', Period: { CT_SUPT_Twin: 750000 } },
  ],
  daily_mappings: [
    { Date: '2026-09-05', Code: 'CT', Period: { CT_SUPT_Twin: 800000 } },
    { Date: '2026-09-12', Code: 'CT', Period: null },
  ],
}]

test('row 526 note 04/12: dates before the adjustment keep the old plan price', () => {
  const price = date => resolveRateCodePrice(rateCodes, { rateCode: 'ROH', roomClassCode: 'SUPT', roomForm: 'Twin', date })
  assert.equal(price('2026-09-05'), 800000)
  assert.equal(price('2026-09-12'), 750000)
})

test('row 526 note 04/12: rate setup grid reads the kept price of each date', () => {
  const source = readFileSync(new URL('../src/pages/config/components/RateSetup.vue', import.meta.url), 'utf8')
  assert.match(source, /dailyMappingCellPrice\(mapping, rateMatrix, dailySnapshotMatrices, rt\.code, occ\)/)
  assert.match(source, /dailyMappingsList\.value = JSON\.parse\(JSON\.stringify\(updatedCode\.daily_mappings/)
})

test('row 526: rate setup waits for the business date and room data before loading rate codes', async () => {
  const source = readFileSync(new URL('../src/pages/config/components/RateSetup.vue', import.meta.url), 'utf8')
  const body = source.match(/onMounted\(async \(\) => \{([\s\S]*?)\n\}\)/)?.[1]
  assert.ok(body)
  const mount = new Function(
    'window', 'handleKeyDown', 'fetchRoomData', 'fetchSystemDate', 'fetchRateCodes', 'fetchServicePackages', 'fetchHotelServices',
    `return (async () => {${body}})()`,
  )
  let roomDataReady
  let systemDateReady
  const roomData = new Promise(resolve => { roomDataReady = resolve })
  const systemDate = new Promise(resolve => { systemDateReady = resolve })
  let rateLoads = 0
  const pending = mount({ addEventListener() {} }, () => {}, () => roomData, () => systemDate,
    () => { rateLoads++ }, () => {}, () => {})

  roomDataReady()
  await roomData
  assert.equal(rateLoads, 0)
  systemDateReady()
  await pending
  assert.equal(rateLoads, 1)
})
