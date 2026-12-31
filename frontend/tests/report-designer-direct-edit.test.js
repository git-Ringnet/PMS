import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import {
  blockResizeAxes, columnPercents, dropIndexAt, equalizeColumns, fitColumns, insertStaticColumn, insertStaticRow,
  insertTableColumn, nextShownColumn, removeStaticColumn, removeStaticRow, tradePercent, widthPercent
} from '../src/utils/report-designer-direct-edit.js'

const widths = columns => columns.map(column => column.width)
const editor = readFileSync(new URL('../src/pages/config/components/hotel/TemplateEditorModal.vue', import.meta.url), 'utf8')

test('kéo vạch cột: tổng hai cột không đổi và không hẹp hơn mức tối thiểu', () => {
  assert.deepEqual(tradePercent(20, 30, 5), [25, 25])
  assert.deepEqual(tradePercent(20, 30, -50), [1, 49])
  assert.deepEqual(tradePercent(20, 30, 50, 1, 6), [44, 6])
  // Mẫu cũ đang hẹp hơn mức tối thiểu thì không bị tự nới khi vừa chạm vào.
  assert.deepEqual(tradePercent(20, 4, 10, 1, 6), [20, 4])
})

test('bảng đã đặt % giữ đúng số đang có, bảng auto/px quy đổi theo độ rộng đo được', () => {
  assert.deepEqual(columnPercents([{ width: '60%' }, { width: '48%' }], [10, 90]), [60, 48])
  assert.deepEqual(columnPercents([{ width: 'auto' }, { width: '120px' }], [150, 50]), [75, 25])
  assert.equal(nextShownColumn([{}, { visible: false }, {}], 0), 2)
  assert.equal(nextShownColumn([{}, { visible: false }], 0), -1)
})

test('chia đều và vừa khổ giấy luôn đủ 100%, bỏ qua cột ẩn', () => {
  const columns = [{ width: '10%' }, { width: '5%', visible: false }, { width: '20%' }, { width: '30%' }]
  fitColumns(columns)
  assert.deepEqual(widths(columns), ['16.67%', '5%', '33.33%', '50%'])
  equalizeColumns(columns)
  assert.deepEqual(widths(columns), ['33.33%', '5%', '33.33%', '33.34%'])
})

test('chèn cột giữa ô gộp thì nới ô gộp, đúng ranh giới thì thêm ô trống', () => {
  const make = () => ({
    columns: ['A', 'B', 'C', 'D'].map(id => ({ id, width: '25%' })),
    topHeader: ['1', '2', '3', '4'].map(content => ({ content, colspan: 1 })),
    customRows: [{ cells: [{ content: 'Tổng', colspan: 3 }, { content: '9', colspan: 1 }] }],
    groups: [{ headerCells: [{ colspan: 4 }] }, { headerCells: [{ colspan: 1, autoColspan: true }] }]
  })
  const inside = make()
  insertTableColumn(inside, { id: 'N', width: 'auto' }, 2)
  assert.deepEqual(inside.columns.map(c => c.id), ['A', 'B', 'N', 'C', 'D'])
  assert.deepEqual(widths(inside.columns), ['20%', '20%', '20%', '20%', '20%'])
  assert.deepEqual(inside.topHeader.map(c => c.content), ['1', '2', '3', '4', '5'])
  assert.deepEqual(inside.customRows[0].cells.map(c => c.colspan), [4, 1])
  assert.equal(inside.groups[0].headerCells[0].colspan, 5)
  assert.equal(inside.groups[1].headerCells.length, 1)

  const edge = make()
  insertTableColumn(edge, { id: 'N', width: 'auto' }, 3)
  assert.deepEqual(edge.customRows[0].cells.map(c => [c.content, c.colspan]), [['Tổng', 3], ['', 1], ['9', 1]])
})

test('bảng tự nhập: chèn, xóa cột và hàng giữ đúng ô gộp', () => {
  const cell = content => ({ content, colspan: 1, rowspan: 1 })
  const block = { columns: [{ width: '50%' }, { width: '50%' }], rows: [{ cells: [cell('a'), cell('b')] }, { cells: [cell('c'), cell('d')] }] }
  block.rows[0].cells[0].colspan = 2
  insertStaticColumn(block, 1, () => cell(''))
  assert.equal(block.rows[0].cells[0].colspan, 3)
  removeStaticColumn(block, 0)
  assert.deepEqual([block.rows[0].cells[0].content, block.rows[0].cells[0].colspan, block.columns.length], ['a', 2, 2])

  block.rows[0].cells[0].rowspan = 2
  insertStaticRow(block, 1, () => ({ cells: [cell(''), cell('')] }))
  assert.equal(block.rows[0].cells[0].rowspan, 3)
  removeStaticRow(block, 0)
  assert.deepEqual([block.rows[0].cells[0].content, block.rows[0].cells[0].rowspan], ['a', 2])
  assert.ok(block.rows.every(row => row.cells.length === 2))
})

test('khối: độ rộng theo %, khối khóa không kéo được, vị trí thả cột', () => {
  assert.equal(widthPercent(300, 600), 50)
  assert.equal(widthPercent(597, 600), 100)
  assert.deepEqual(blockResizeAxes({ type: 'image' }), ['e', 'se'])
  assert.deepEqual(blockResizeAxes({ type: 'image', locked: true }), [])
  const rects = [{ left: 0, right: 100 }, { left: 100, right: 200 }]
  assert.deepEqual([10, 60, 160].map(x => dropIndexAt(rects, x)), [0, 1, 2])
})

test('ảnh chưa chỉnh cỡ vẫn sinh HTML như trước', () => {
  assert.match(editor, /b\.imageHeight \? `height: \$\{b\.imageHeight\}px; width: auto; object-fit: contain;` : 'max-height: 80px;'/)
})
