import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { resolveRateCodePrice } from '../src/utils/rate-code-pricing.js'

// Dòng 526: giá gợi ý khi nâng hạng / chuyển phòng theo đúng mã giá (mã giá theo ngày lấy theo lịch TT/CT).
const read = path => readFileSync(new URL(path, import.meta.url), 'utf8').replace(/\r\n/g, '\n')
const fn = (source, name) => source.match(new RegExp(`function ${name}\\([\\s\\S]*?\\n}\\n`))[0]

const rateCodes = [{
  Ma: 'ROH', IsDaily: true,
  rate_plans: [{ Code: 'TT', Period: { TT_SUPD_Double: 540000 } }, { Code: 'CT', Period: { CT_SUPD_Double: 750000 } }],
  daily_mappings: [{ Date: '2026-09-04', Code: 'TT' }, { Date: '2026-09-05', Code: 'CT' }],
}]

test('row 526: upgrade suggests the price of the rate code on the arrival date', () => {
  const source = fn(read('../src/pages/reservation/components/UpgradeModal.vue'), 'getRateCodePrice')
  const price = checkIn => new Function('props', 'upgradeTargetFormId', 'resolveRateCodePrice', `${source}; return getRateCodePrice('ROH', 7)`)(
    { roomRateCodes: rateCodes, roomClasses: [{ id: 7, code: 'SUPD' }], roomForms: [{ id: 2, name: 'Double' }], targetRooms: [{ checkIn }] },
    { value: 2 }, resolveRateCodePrice,
  )
  assert.equal(price('2026-09-04'), 540000)
  assert.equal(price('2026-09-05'), 750000)
})

test('row 526: room move suggests the price of the rate code on the move date', () => {
  const source = fn(read('../src/components/RoomMoveModal.vue'), 'applyRateCodePrice')
  const price = moveDate => {
    const newRate = { value: 0 }
    new Function('isChangeRate', 'populateStandardExtraBedRate', 'selectedRateCode', 'selectedTargetRoomObj', 'currentRoom', 'roomClasses', 'rateCodes', 'standardRates', 'newRate', 'resolveRateCodePrice', `${source}; applyRateCodePrice()`)(
      { value: true }, () => {}, { value: 'ROH' }, { value: { room_class_id: 7, room_form_name: 'Double' } }, { value: { move_date: moveDate } },
      { value: [{ id: 7, code: 'SUPD' }] }, { value: rateCodes }, { value: [] }, newRate, resolveRateCodePrice,
    )
    return newRate.value
  }
  assert.equal(price('2026-09-04'), 540000)
  assert.equal(price('2026-09-05'), 750000)
})
