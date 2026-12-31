import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { appendTableColumn, moveTableColumn } from '../src/utils/report-table-columns.js'

const editorSource = readFileSync(resolve(import.meta.dirname, '../src/pages/config/components/hotel/TemplateEditorModal.vue'), 'utf8')

const makeBlock = () => ({
  columns: ['A', 'B', 'C', 'D'].map(key => ({ id: `col_${key}`, header: key, value: `row.${key}` })),
  topHeader: ['A', 'B', 'C', 'D'].map((key, i) => ({ id: `top_${key}`, columnId: `col_${key}`, content: String(i + 1), colspan: 1 })),
  customRows: [{
    id: 'total',
    cells: [
      { id: 'label', content: 'Tổng', colspan: 2, columnId: 'col_A' },
      { id: 'sumC', content: '{{sum.C}}', colspan: 1, columnId: 'col_C' },
      { id: 'sumD', content: '{{sum.D}}', colspan: 1, columnId: 'col_D' }
    ]
  }],
  groups: [{ id: 'g1', headerCells: [{ id: 'gAll', content: 'Nhóm', colspan: 4, autoColspan: true }] }]
})

test('đổi chỗ cột kéo theo hàng đánh số và ô hàng Tổng', () => {
  const block = makeBlock()
  const result = moveTableColumn(block, 3, 2)
  assert.deepEqual(result, { moved: true, skippedRows: [] })
  assert.deepEqual(block.columns.map(c => c.header), ['A', 'B', 'D', 'C'])
  assert.deepEqual(block.topHeader.map(c => c.id), ['top_A', 'top_B', 'top_D', 'top_C'])
  assert.deepEqual(block.customRows[0].cells.map(c => c.id), ['label', 'sumD', 'sumC'])
  assert.equal(block.groups[0].headerCells[0].colspan, 4)
})

test('ô gộp bị cắt ngang thì giữ nguyên hàng đó và báo cần kiểm tra', () => {
  const block = makeBlock()
  const result = moveTableColumn(block, 1, 2)
  assert.equal(result.moved, true)
  assert.deepEqual(block.columns.map(c => c.header), ['A', 'C', 'B', 'D'])
  assert.deepEqual(result.skippedRows, ['Hàng tùy chỉnh 1'])
  assert.deepEqual(block.customRows[0].cells.map(c => c.id), ['label', 'sumC', 'sumD'])
})

test('cột mới thêm ở cuối (hàng Tổng còn thiếu ô) dời sang trái thì chèn ô trống giữ đúng vị trí', () => {
  const block = makeBlock()
  block.columns.push({ id: 'col_E', header: 'E', value: 'row.E' })
  const result = moveTableColumn(block, 4, 2)
  assert.deepEqual(result.skippedRows, [])
  assert.deepEqual(block.columns.map(c => c.header), ['A', 'B', 'E', 'C', 'D'])
  const cells = block.customRows[0].cells
  assert.deepEqual(cells.map(c => c.id).filter(id => !id.startsWith('custom_cell_')), ['label', 'sumC', 'sumD'])
  assert.equal(cells[1].content, '')
  assert.equal(cells[1].columnId, 'col_E')
})

test('không đổi khi vượt biên', () => {
  const block = makeBlock()
  assert.equal(moveTableColumn(block, 0, -1).moved, false)
  assert.equal(moveTableColumn(block, 3, 4).moved, false)
  assert.deepEqual(block.columns.map(c => c.header), ['A', 'B', 'C', 'D'])
})

test('trình thiết kế có nút chuyển cột trái/phải ở tiêu đề cột và bảng thuộc tính', () => {
  assert.match(editorSource, /import \{ appendTableColumn, moveTableColumn \} from '@\/utils\/report-table-columns'/)
  assert.equal((editorSource.match(/directEdit\.startColumnMove\(\$event, b, colIdx\)/g) || []).length, 3)
  assert.match(editorSource, /label: 'Chuyển cột sang trái'[^\n]*shiftTableColumn\(block, index, -1\)/)
  assert.match(editorSource, /shiftTableColumn\(selectedBlock, cIdx, 1\)/)
})

test('thêm cột khi tổng độ rộng đã 100%: cột mới có độ rộng, các cột cũ thu theo tỉ lệ', () => {
  const block = makeBlock()
  block.columns.forEach(col => { col.width = '25%' })
  block.groups[0].headerCells = [
    { id: 'gCompany', content: 'Công ty', colspan: 2 },
    { id: 'gDebt', content: 'Công nợ tối đa', colspan: 2 }
  ]
  appendTableColumn(block, { id: 'col_E', header: 'Cột mới', value: 'row.E', width: 'auto' })
  assert.deepEqual(block.columns.map(c => c.width), ['20%', '20%', '20%', '20%', '20%'])
  const totalCells = block.customRows[0].cells
  assert.equal(totalCells.length, 4)
  assert.equal(totalCells[3].columnId, 'col_E')
  assert.equal(totalCells[3].content, '')
  assert.deepEqual(block.groups[0].headerCells.map(c => c.colspan), [2, 3])
})

test('thêm cột khi các cột để auto thì giữ auto, ô tự gộp không bị sửa', () => {
  const block = makeBlock()
  appendTableColumn(block, { id: 'col_E', header: 'Cột mới', value: 'row.E', width: 'auto' })
  assert.equal(block.columns[4].width, 'auto')
  assert.equal(block.groups[0].headerCells[0].colspan, 4)
})

test('ô dữ liệu đang chọn chọn trường bằng danh sách, panel trái có trường của dòng Store', () => {
  assert.match(editorSource, /rowFields: normalizeSchemaFields\(selectedDataSource\.value\.field_schema\)/)
  assert.match(editorSource, /key === 'rowFields' \? 'Trường Dữ Liệu Của Dòng \(Store\)'/)
  assert.match(editorSource, /if \(assignVariableToSelectedTableCell\(value\)\) return/)
  assert.match(editorSource, /<select :value="selectedDetailCellTargets\[0\]\.col\.value" @change="updateDetailContent\(\$event\.target\.value\)"/)
  assert.doesNotMatch(editorSource, /<input type="text" :value="selectedDetailCellTargets\[0\]\.col\.value"/)
})
