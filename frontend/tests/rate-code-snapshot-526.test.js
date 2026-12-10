import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { resolveRateCodePrice } from '../src/utils/rate-code-pricing.js'
import { buildSnapshotMatrices, dailyMappingCellPrice } from '../src/utils/rate-matrix.js'

// ROH: TT ngày thường, CT T7/CN. Đã sửa CT SUPT 800k -> 750k vào ngày hệ thống 03/09: 29-30/08 giữ giá chụp 800k.
const roh = {
  Ma: 'ROH', IsDaily: 1,
  rate_plans: [
    { Code: 'TT', Period: { TT_SUPT_Twin: 540000 } },
    { Code: 'CT', Period: { CT_SUPT_Twin: 750000 } },
  ],
  daily_mappings: [
    { Date: '2026-08-29', Code: 'CT', Period: { CT_SUPT_Twin: 800000 } },
    { Date: '2026-08-31', Code: 'TT', Period: null },
    { Date: '2026-09-05', Code: 'CT', Period: null },
  ],
}
const price = (date) => resolveRateCodePrice([roh], { rateCode: 'ROH', roomClassCode: 'SUPT', roomForm: 'Twin', date })

test('Task 526 (note 4/12): ngày trước lần điều chỉnh dùng giá đã chụp, ngày sau dùng giá mới', () => {
  assert.equal(price('2026-08-29'), 800000)
  assert.equal(price('2026-09-05'), 750000)
  assert.equal(price('2026-08-31'), 540000)
})

test('Task 526 (note 4/12): lưới thiết lập giá đọc giá đã chụp của ngày, ngày khác đọc bảng giá hiện tại', () => {
  const rateMatrix = { TT_SUPT_Twin: 540000, CT_SUPT_Twin: 750000 }
  const snapshots = buildSnapshotMatrices(roh.daily_mappings, [{ code: 'SUPT' }], ['Twin'])
  assert.equal(dailyMappingCellPrice(roh.daily_mappings[0], rateMatrix, snapshots, 'SUPT', 'Twin'), 800000)
  assert.equal(dailyMappingCellPrice(roh.daily_mappings[2], rateMatrix, snapshots, 'SUPT', 'Twin'), 750000)
  assert.equal(dailyMappingCellPrice({ Date: '2026-09-09', Code: '-' }, rateMatrix, snapshots, 'SUPT', 'Twin'), null)
  // Giá chụp dạng chuỗi JSON (dữ liệu cũ) cũng đọc được.
  const s2 = buildSnapshotMatrices([{ Date: '2026-08-30', Code: 'CT', Period: '{"CT_SUPT_Twin":800000}' }], [{ code: 'SUPT' }], ['Twin'])
  assert.equal(dailyMappingCellPrice({ Date: '2026-08-30', Code: 'CT' }, rateMatrix, s2, 'SUPT', 'Twin'), 800000)
})

test('Task 526 (note 4/12): RateSetup dùng giá đã chụp và nạp lại lịch ngày sau khi lưu loại giá', () => {
  const src = readFileSync(new URL('../src/pages/config/components/RateSetup.vue', import.meta.url), 'utf8')
  assert.match(src, /dailyMappingCellPrice\(mapping, rateMatrix, dailySnapshotMatrices, rt\.code, occ\)/)
  assert.match(src, /dailyMappingsList\.value = JSON\.parse\(JSON\.stringify\(updatedCode\.daily_mappings \|\| \[\]\)\)/)
})
