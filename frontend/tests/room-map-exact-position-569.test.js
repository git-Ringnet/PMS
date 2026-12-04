import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { EXACT_POSITION_VERSION, resolveExactPosition, useExactLayout } from '../src/utils/room-map-exact.js'

test('Task 569: chưa lưu cài đặt -> mặc định bật Vị trí chính xác', () => {
  assert.equal(resolveExactPosition(null), true)
  assert.equal(resolveExactPosition({}), true)
})

test('Task 569: cài đặt "tắt" lưu từ trước (chưa có phiên bản) -> chuyển sang bật một lần', () => {
  assert.equal(resolveExactPosition({ exactPosition: false }), true)
  assert.equal(resolveExactPosition({ exactPosition: 'false' }), true)
})

test('Task 569: người dùng tự tắt sau khi đổi mặc định -> giữ tắt', () => {
  assert.equal(resolveExactPosition({ exactPosition: false, exactPositionVersion: EXACT_POSITION_VERSION }), false)
  assert.equal(resolveExactPosition({ exactPosition: true, exactPositionVersion: EXACT_POSITION_VERSION }), true)
})

test('Task 569: chỉ xếp theo Hàng/Cột khi có phòng đã nhập Hàng/Cột', () => {
  assert.equal(useExactLayout(true, [{ grid_row: 2, grid_column: 14 }]), true)
  assert.equal(useExactLayout(true, [{ grid_row: 0, grid_column: 0 }, { grid_row: null }]), false)
  assert.equal(useExactLayout(false, [{ grid_row: 2, grid_column: 14 }]), false)
})

test('Task 569: Sơ đồ phòng dùng mặc định mới và lưu kèm phiên bản', () => {
  const src = readFileSync(new URL('../src/pages/reservation/RoomMapPage.vue', import.meta.url), 'utf8')
  assert.match(src, /resolveExactPosition\(source\)/)
  assert.match(src, /exactPositionVersion: EXACT_POSITION_VERSION/)
  assert.ok(!src.includes('exactPosition: false'), 'mặc định vẫn là tắt')
})
