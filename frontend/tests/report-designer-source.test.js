import assert from 'node:assert/strict'
import test from 'node:test'
import {
  annotateSource, deleteSourceColumn, insertSourceColumn, joinSource, moveSourceColumn, parseSource,
  setSourceColumnField, setSourceContent, setSourceStyles, sourceColumnField, sourceKind, sourceSummary, splitSource, tableGrid,
} from '../src/utils/report-designer-source.js'

const table = '<table class="t"><thead><tr><th>A</th><th style="color: red">B</th><th>C</th></tr></thead>'
  + '<tbody><tr class="pms-detail-row" data-source="rows"><td>{{row.A}}</td><td data-pms-value-type="number">{{row.B|number}}</td><td>{{row.C}}</td></tr></tbody></table>'
const html = `<!-- đầu --><div class="report-header-band">\n<h1>Tiêu đề</h1>\n<p>{{hotel.name}}</p></div>\n<div class="report-detail-band">${table}</div><div class="report-footer-band">Ghi chú</div>\n`
const cells = value => parseSource(value).nodes.filter(node => ['td', 'th'].includes(node.tag)).map(node => value.slice(node.open, node.close))

test('tách rồi ghép lại đúng từng ký tự, chữ đứng ngoài thẻ cũng thành khối', () => {
  const parts = splitSource(html)
  assert.equal(joinSource(parts.frame, parts.blocks), html)
  assert.equal(parts.blocks.header.length, 2)
  assert.deepEqual(parts.blocks.footer, ['Ghi chú'])
})

test('HTML không đóng mở đúng cặp thì không tách để khỏi sửa nhầm', () => {
  assert.equal(splitSource('<div><p>a</div></p>'), null)
})

test('đổi kiểu chỉ chèn đúng thẻ được chọn', () => {
  const index = parseSource(table).nodes.find(node => node.attrs.includes('value-type')).i
  const next = setSourceStyles(table, new Map([[index, { 'font-size': '14px' }]]))
  assert.equal(next.replace(/ style="font-size: 14px;?"/, ''), table)
})

test('sửa chữ chỉ thay phần chữ', () => {
  assert.equal(setSourceContent(table, parseSource(table).nodes.find(node => node.tag === 'th').i, 'X'), table.replace('>A<', '>X<'))
})

test('thêm, xóa, chuyển cột giữ nguyên dữ liệu và thuộc tính của các cột khác', () => {
  const added = insertSourceColumn(table, 0, 1, { header: 'Mới', value: 'row.New' })
  assert.deepEqual(cells(added), ['A', 'Mới', 'B', 'C', '{{row.A}}', '{{row.New}}', '{{row.B|number}}', '{{row.C}}'])
  assert.equal(tableGrid(added, 0).columns, 4)
  assert.deepEqual(cells(deleteSourceColumn(added, 0, 1)), cells(table))
  const moved = moveSourceColumn(table, 0, 1, 2)
  assert.deepEqual(cells(moved), ['A', 'C', 'B', '{{row.A}}', '{{row.C}}', '{{row.B|number}}'])
  assert.match(moved, /<td data-pms-value-type="number">\{\{row\.B\|number\}\}<\/td>/)
})

test('số thứ tự gắn để hiển thị bỏ đi thì còn đúng HTML gốc; trường trong ô hiện tên gọn', () => {
  const shown = annotateSource(html).replace(/ data-source-index="\d+"/g, '')
  assert.match(shown, />B<\/span><\/td>/)
  assert.equal(shown.replace(/<span class="source-token" title="([^"]*)">[^<]*<\/span>/g, '$1'), html)
})

test('chọn trường cho cột mới và đổi định dạng', () => {
  const added = insertSourceColumn(table, 0, 3, { header: 'Mới' })
  assert.deepEqual([sourceColumnField(added, 0, 3).field, sourceColumnField(added, 0, 3).editable], ['', true])
  const chosen = setSourceColumnField(added, 0, 3, 'row.D', 'number')
  assert.match(chosen, /<td data-pms-value-type="number">\{\{row\.D\|number\}\}<\/td><\/tr>/)
  assert.match(setSourceColumnField(chosen, 0, 3, 'row.E'), /<td data-pms-value-type="string">\{\{row\.E\}\}<\/td><\/tr>/)
  const mixed = table.replace('{{row.A}}', '{{row.A}} - {{row.C}}')
  assert.equal(setSourceColumnField(mixed, 0, 0, 'row.D'), mixed)
})

test('gọi tên khối theo nội dung', () => {
  assert.equal(sourceKind(table), 'data')
  assert.equal(sourceKind('<hr>'), 'line')
  assert.equal(sourceKind('<div><img src="a.png"></div>'), 'image')
  assert.equal(sourceSummary('<p><b>Ngày:</b> {{report.date}}</p>'), 'Ngày:')
  assert.equal(sourceSummary('<div>{{hotel.logo}}</div>'), 'hotel.logo')
})
