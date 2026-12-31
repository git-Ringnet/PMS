import test from 'node:test'
import assert from 'node:assert/strict'
import { findLostLines, printedLines, withoutEmptyValues } from '../src/utils/report-designer-save-check.js'

test('đọc dòng in ra: bỏ style, thẻ định dạng, lệnh điều kiện; giữ trường dữ liệu', () => {
  assert.deepEqual(printedLines('<style>.a{color:red}</style><td><b>Tổng</b>&nbsp;phòng: {{ group.count }}</td>{{#if x}}<td>-</td>{{/if}}'), ['Tổng phòng: {{group.count}}'])
})

test('báo dòng tổng bị mất, kể cả khi chữ đó còn ở chỗ khác', () => {
  const saved = '<div>Số phòng</div><tr><td>Số phòng</td><td>{{aggregate.rows.count}}</td></tr>'
  assert.deepEqual(findLostLines(saved, '<div>Số phòng</div>'), ['Số phòng', '{{aggregate.rows.count}}'])
})

test('đổi thẻ, style hoặc cách chia dòng thì không báo', () => {
  assert.deepEqual(findLostLines('<div>Ngày: {{a}}</div>', '<td style="x">Ngày:</td><td><i>{{ a }}</i></td>'), [])
})

test('đổi định dạng số của trường thì có báo', () => {
  assert.deepEqual(findLostLines('<td>{{row.x|number}}</td>', '<td>{{row.x}}</td>'), ['{{row.x|number}}'])
})

test('thuộc tính rỗng thêm vào khi chọn ô không tính là đã sửa', () => {
  assert.deepEqual(withoutEmptyValues({ b: 0, a: { x: '', y: null }, c: ['', 'k'], d: false }), { b: 0, c: [null, 'k'], d: false })
})
