import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { noshowNightlyBreakdownText, noshowManualTotal } from '../src/utils/noshow-charge.js'

const modal = readFileSync(new URL('../src/pages/reservation/components/ChargeNoshowModal.vue', import.meta.url), 'utf8')

test('dòng 508 (note 30/11): ô Tổng tiền hiển thị giá theo từng đêm của phòng, không cộng tổng các đêm', () => {
  const one = [{ roomNumber: '106', roomRate: 850000, dailyRoomPrices: null }]
  // 3 đêm cùng giá: hiện 1 giá / đêm, không phải 2.550.000
  assert.equal(noshowNightlyBreakdownText(one, '2026-09-05', '2026-09-07'), '850.000')
  // Giá từng đêm khác nhau: liệt kê theo ngày
  const varied = [{ roomNumber: '1105', roomRate: 540000, dailyRoomPrices: { '2026-09-22': 610000 } }]
  assert.equal(noshowNightlyBreakdownText(varied, '2026-09-21', '2026-09-22'), '21/09: 540.000 · 22/09: 610.000')
  // Nhiều phòng khác giá: liệt kê theo phòng
  const rooms = [{ roomNumber: '105', roomRate: 540000 }, ...varied]
  assert.equal(noshowNightlyBreakdownText(rooms, '2026-09-22', '2026-09-22'), '105: 540.000 · 1105: 610.000')
  assert.equal(noshowNightlyBreakdownText(rooms, '2026-09-21', '2026-09-22'), '105: 540.000 · 1105: 21/09: 540.000, 22/09: 610.000')
})

test('dòng 508 (note 30/11): tự nhập tiền phòng là tiền 1 đêm, mỗi đêm 1 bill đúng số đã nhập', () => {
  // Gửi tổng = tiền 1 đêm × số đêm để backend chia đều ra mỗi đêm đúng số đã nhập
  assert.equal(noshowManualTotal(700000, '2026-09-05', '2026-09-07'), 2100000)
  assert.equal(noshowManualTotal(700000, '2026-09-05', '2026-09-05'), 700000)
  assert.equal(noshowManualTotal('', '2026-09-05', '2026-09-06'), 0)
})

test('dòng 508 (note 30/11): nút Tự nhập tiền phòng bấm được cả khi chọn nhiều phòng', () => {
  assert.doesNotMatch(modal, /:disabled="isMultiRoom"/)
  assert.doesNotMatch(modal, /if \(isMultiRoom\.value\) return/)
  assert.match(modal, /noshowManualTotal\(customRate\.value, dateFrom\.value, dateTo\.value\)/)
})

test('dòng 508 (note 30/11): bỏ ô Mô tả và câu ghi chú "Hệ thống post ... bill"', () => {
  assert.doesNotMatch(modal, /noshow-split-hint/)
  assert.doesNotMatch(modal, /Hệ thống post/)
  assert.doesNotMatch(modal, />Mô tả</)
  // Mô tả bill vẫn tự ghi theo từng phòng
  assert.match(modal, /description: noshowDescription\(room\.roomNumber\)/)
})
