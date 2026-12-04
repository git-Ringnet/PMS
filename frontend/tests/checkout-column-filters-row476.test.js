import test from 'node:test'
import assert from 'node:assert/strict'

import {
  applyColumnFilters,
  columnFilterOptions,
  hasActiveColumnFilter,
  mergeColumnLayout,
  moveColumn,
} from '../src/utils/checkout-column-filters.js'

const columns = [
  { key: 'date', value: row => row.dateTime.slice(0, 10) },
  { key: 'code' },
  { key: 'name' },
  { key: 'folio' },
]
const rows = [
  { dateTime: '03/09/2026 01:04', code: 'MB', name: 'Minibar', folio: 3 },
  { dateTime: '04/09/2026 08:50', code: 'MB', name: 'Minibar 7Up', folio: 1 },
  { dateTime: '04/09/2026 09:00', code: 'EB', name: 'Phụ thu thêm giường', folio: 3 },
]

test('Dòng 476/479: lọc theo giá trị đã chọn trên cột (Ngày, Dịch vụ, Folio)', () => {
  assert.deepEqual(applyColumnFilters(rows, columns, { code: ['MB'] }).map(r => r.name), ['Minibar', 'Minibar 7Up'])
  assert.deepEqual(applyColumnFilters(rows, columns, { date: ['04/09/2026'], folio: ['3'] }).map(r => r.code), ['EB'])
})

test('Dòng 476/479: tìm kiếm cột Mô tả không phân biệt hoa thường', () => {
  assert.deepEqual(applyColumnFilters(rows, columns, { name: '  7UP ' }).map(r => r.dateTime), ['04/09/2026 08:50'])
})

test('Không chọn gì thì không lọc; danh sách giá trị khác nhau theo cột', () => {
  assert.equal(applyColumnFilters(rows, columns, { code: [], name: '' }).length, 3)
  assert.equal(hasActiveColumnFilter({ code: [], name: '' }), false)
  assert.equal(hasActiveColumnFilter({ code: ['MB'] }), true)
  assert.deepEqual(columnFilterOptions(rows, columns[0]), ['03/09/2026', '04/09/2026'])
})

test('Ẩn hiện / sắp xếp cột: giữ cấu hình đã lưu, thêm cột mới, đổi thứ tự', () => {
  const defaults = [{ key: 'date' }, { key: 'code' }, { key: 'name' }]
  const layout = mergeColumnLayout(defaults, [{ key: 'name', visible: false }, { key: 'gone', visible: true }, { key: 'date', visible: true }])
  assert.deepEqual(layout, [{ key: 'name', visible: false }, { key: 'date', visible: true }, { key: 'code', visible: true }])
  assert.deepEqual(moveColumn(layout, 'code', -1).map(c => c.key), ['name', 'code', 'date'])
  assert.deepEqual(moveColumn(layout, 'name', -1).map(c => c.key), ['name', 'date', 'code'])
})
