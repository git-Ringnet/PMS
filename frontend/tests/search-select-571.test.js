import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { filterSearchOptions, searchOptionLabel } from '../src/utils/search-select.js'

const gates = [
  { value: 'SBQTCR', label: 'SBQT Cam Ranh' },
  { value: 'SBQTTSN', label: 'SBQT Tân Sơn Nhất' },
  { value: 'CKMB', label: 'Cửa khẩu Mộc Bài' },
]

test('Task 571: gõ "cam" ra SBQT Cam Ranh', () => {
  assert.deepEqual(filterSearchOptions(gates, 'cam').map(o => o.value), ['SBQTCR'])
})

test('Task 571: gõ "cam" -> SBQT Cam Ranh đứng đầu (khớp đúng dấu xếp trước Cảng Cẩm Phả)', () => {
  const list = [{ value: 'CCP', label: 'Cảng Cẩm Phả' }, ...gates]
  assert.deepEqual(filterSearchOptions(list, 'cam').map(o => o.value), ['SBQTCR', 'CCP'])
})

test('Task 571: tìm không dấu vẫn ra tên có dấu, tìm theo mã cũng được', () => {
  assert.deepEqual(filterSearchOptions(gates, 'tan son').map(o => o.value), ['SBQTTSN'])
  assert.deepEqual(filterSearchOptions(gates, 'moc bai').map(o => o.value), ['CKMB'])
  assert.deepEqual(filterSearchOptions([{ value: 'VNM', label: 'VNM - Vietnam ( Việt Nam )' }, { value: 'AFG', label: 'AFG - Afganistan' }], 'vnm').map(o => o.value), ['VNM'])
})

test('Task 571: khớp đầu chuỗi xếp trước khớp giữa chuỗi; ô trống hiện cả danh sách', () => {
  const nations = [{ value: 'AUS', label: 'AUS - Australia' }, { value: 'USA', label: 'USA - United States' }]
  assert.deepEqual(filterSearchOptions(nations, 'us').map(o => o.value), ['USA', 'AUS'])
  assert.equal(filterSearchOptions(nations, '').length, 2)
})

test('Task 571: giá trị cũ không còn trong danh mục vẫn hiện', () => {
  assert.equal(searchOptionLabel(gates, 'SBQTCR'), 'SBQT Cam Ranh')
  assert.equal(searchOptionLabel(gates, 'OLD'), 'OLD')
  assert.equal(searchOptionLabel(gates, ''), '')
})

test('Task 571: 4 cột ở Thông tin khách dùng ô chọn có tìm kiếm (cả khách lớn và trẻ em)', () => {
  const src = readFileSync(new URL('../src/pages/reservation/components/GuestInfoModal.vue', import.meta.url), 'utf8')
  for (const field of ['nationality_code', 'entry_purpose', 'border_gate', 'ward']) {
    for (const row of ['guest', 'child']) {
      assert.ok(src.includes(`<SearchSelect v-model="${row}.${field}"`), `${row}.${field}`)
      assert.ok(!src.includes(`<select v-model="${row}.${field}"`), `${row}.${field} vẫn là select thường`)
    }
  }
})
