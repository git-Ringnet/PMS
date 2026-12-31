import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import {
  buildSampleProbe, clampMargin, fillSample, pageEndPositions, printCellBase, rulerTicks, tokensIn
} from '../src/utils/report-designer-page.js'

const editor = readFileSync(new URL('../src/pages/config/components/hotel/TemplateEditorModal.vue', import.meta.url), 'utf8')

test('lề kéo trên thước: số nguyên mm, không âm và luôn chừa vùng in', () => {
  assert.equal(clampMargin(12.6, 210, 5), 13)
  assert.equal(clampMargin(-4, 210, 5), 0)
  assert.equal(clampMargin(500, 210, 5), 175)
  assert.equal(clampMargin(20, 215.9, 0), 20)
})

test('thước: thu nhỏ thì bớt vạch, bớt số', () => {
  const full = rulerTicks(210, 1)
  assert.equal(full.length, 211)
  assert.deepEqual(full.filter(tick => tick.label).slice(0, 3).map(tick => tick.label), ['10', '20', '30'])
  const small = rulerTicks(210, 0.4)
  assert.equal(small.length, 43)
  assert.equal(small.find(tick => tick.label).label, '20')
})

test('vạch hết trang: chỉ hiện khi nội dung dài hơn một trang', () => {
  assert.deepEqual(pageEndPositions(297, 297, 10, 10), [])
  assert.deepEqual(pageEndPositions(600, 297, 10, 10), [287, 564])
  assert.deepEqual(pageEndPositions(600, 20, 10, 10), [])
})

test('dữ liệu mẫu: chỉ hỏi các trường đang dùng, tách trường đơn và trường theo dòng', () => {
  const html = '{{hotel.name}} {{hotel.name}} {{row.Total|number}} {{group.sum.Total}} {{aggregate.rows.count}}'
  assert.deepEqual(tokensIn(html), ['hotel.name', 'row.Total|number', 'group.sum.Total', 'aggregate.rows.count'])
  const probe = buildSampleProbe(html, [
    { type: 'columns', columns: [{ blocks: [{ type: 'table', dataSource: 'summary', columns: [] }] }] },
    { type: 'table', dataSource: 'rows', columns: [] },
  ])
  assert.deepEqual(probe.single, ['hotel.name', 'aggregate.rows.count'])
  assert.deepEqual(probe.sources, ['summary', 'rows'])
  assert.match(probe.html, /class="pms-detail-row" data-source="rows"><td data-sample-row="0">\{\{row\.Total\|number\}\}/)
})

test('điền dữ liệu mẫu: trường không có giá trị giữ nguyên tên, giá trị rỗng thì để trống', () => {
  const sample = { values: { 'hotel.name': 'A', 'hotel.phone': '' }, rows: { rows: [{ 'row.X': '1' }, { 'row.X': '2' }] } }
  assert.equal(fillSample('{{hotel.name}}-{{hotel.phone}}-{{group.x}}', sample), 'A--{{group.x}}')
  assert.equal(fillSample('{{row.X}}', sample, 'rows', 1), '2')
  assert.equal(fillSample('{{row.X}}', sample, 'rows', 9), '{{row.X}}')
  assert.equal(fillSample('{{row.X}}', null), '{{row.X}}')
})

test('kiểu ô của khung giống bản in trùng với phần dựng bảng khi in', () => {
  // Đọc đúng chuỗi trong compileBlockToHtml để hai bên không lệch nhau khi có người sửa một phía.
  const body = editor.slice(editor.indexOf('const compileBlockToHtml'), editor.indexOf('const tableClass = b.tableClassName'))
  const build = new Function('b', `${body.slice(body.indexOf("const tableStyle = b.tableStyle || 'grid'"))}; return [thStyle, tdStyle]`)
  const cases = [{}, { tableStyle: 'horizontal' }, { tableStyle: 'none' }, { tableClassName: 'x' }]
  cases.forEach(block => {
    const [head, cell] = build(block)
    assert.equal(printCellBase(block, true), head)
    assert.equal(printCellBase(block, false), cell)
  })
})
