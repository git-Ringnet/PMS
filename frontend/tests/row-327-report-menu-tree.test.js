import test from 'node:test'
import assert from 'node:assert/strict'
import { addGroup, addReports, groupReportIds, insertReport, insertReportBefore, moveNode, moveNodeBefore, moveSibling, placedReportIds, removeNode, removeReportById, reportGroupPaths, toPayload, validateTree } from '../src/utils/report-menu-tree.js'

const r = (id, name = `R${id}`) => ({ type: 'report', report_id: id, code: `C${id}`, name })
const g = (name, children = []) => ({ type: 'group', name, children })
const report = id => ({ id, code: `C${id}`, name: `R${id}` })
const shape = tree => tree.map(item => item.type === 'group' ? { [item.name]: shape(item.children) } : item.report_id)

const base = () => [r(1), g('Khách', [r(2), r(3)]), g('Doanh thu', [r(4)])]

test('supports nested categories and sibling ordering', () => {
  const nested = addGroup(base(), [1], 'Theo ngày')
  assert.deepEqual(shape(nested), [1, { Khách: [2, 3, { 'Theo ngày': [] }] }, { 'Doanh thu': [4] }])
  assert.deepEqual(shape(moveSibling(nested, [1, 2], -1)), [1, { Khách: [2, { 'Theo ngày': [] }, 3] }, { 'Doanh thu': [4] }])
})

test('R481: adding a report to a new category moves it from the old category without duplicates', () => {
  const moved = insertReport(base(), report(2), [2])
  assert.deepEqual(shape(moved), [1, { Khách: [3] }, { 'Doanh thu': [4, 2] }])
  assert.deepEqual(reportGroupPaths(moved, 2), [['Doanh thu']])
  assert.deepEqual([...groupReportIds(moved, [2])], [4, 2])
  assert.deepEqual(shape(removeReportById(moved, 2)), [1, { Khách: [3] }, { 'Doanh thu': [4] }])
})

test('R481: a report is never duplicated anywhere in the same module tree', () => {
  assert.deepEqual(shape(insertReport(base(), report(2), [1])), shape(base()))
  assert.deepEqual(shape(addReports(base(), [report(2), report(5), report(5)], [1])), [1, { Khách: [2, 3, 5] }, { 'Doanh thu': [4] }])
  // Moving multiple reports from earlier siblings into a later group preserves target index cleanly
  assert.deepEqual(shape(addReports([r(1), g('Doanh thu', [r(4)])], [report(1), report(5)], [1])), [{ 'Doanh thu': [4, 1, 5] }])
  assert.deepEqual(shape(insertReportBefore(base(), report(3), [1, 0])), shape(base()))
})

test('R481: inserts a report before a selected report and removes its old copy', () => {
  assert.deepEqual(shape(insertReportBefore(base(), report(4), [1, 0])), [1, { Khách: [4, 2, 3] }, { 'Doanh thu': [] }])
})

test('dragging a placed report moves only that node', () => {
  const moved = moveNode(base(), [1, 0], [])
  assert.deepEqual(shape(moved), [1, { Khách: [3] }, { 'Doanh thu': [4] }, 2])
  // Kéo vào chính danh mục đang chứa nó thì chuyển xuống cuối danh mục đó (không nhân bản)
  assert.deepEqual(shape(moveNode(base(), [1, 0], [1])), [1, { Khách: [3, 2] }, { 'Doanh thu': [4] }])
})

test('moving supports nested targets and reordering before another node', () => {
  const nested = addGroup(base(), [1], 'Theo ngày')
  assert.deepEqual(shape(moveNode(nested, [2, 0], [1, 2])), [1, { Khách: [2, 3, { 'Theo ngày': [4] }] }, { 'Doanh thu': [] }])
  assert.deepEqual(shape(moveNodeBefore(base(), [1, 1], [1, 0])), [1, { Khách: [3, 2] }, { 'Doanh thu': [4] }])
  assert.deepEqual(shape(moveNodeBefore(base(), [2, 0], [1, 1])), [1, { Khách: [2, 4, 3] }, { 'Doanh thu': [] }])
  assert.deepEqual(shape(moveNode(base(), [1], [1])), shape(base()))
})

test('removing a category promotes children without duplicates', () => {
  const tree = [r(2), g('Khách', [r(2), r(3)])]
  assert.deepEqual(shape(removeNode(tree, [1])), [2, 3])
  assert.deepEqual([...placedReportIds(base())].sort(), [1, 2, 3, 4])
})

test('payload and validation', () => {
  assert.deepEqual(toPayload([r(1), g(' Khách ', [g('Theo ngày', [r(2)])])]), [
    { type: 'report', report_id: 1 },
    { type: 'group', name: 'Khách', children: [{ type: 'group', name: 'Theo ngày', children: [{ type: 'report', report_id: 2 }] }] }
  ])
  assert.equal(validateTree([g('  ')]), 'Tên danh mục báo cáo không được để trống.')
  assert.match(validateTree([g('Khách'), g('khách')]), /trùng/)
  assert.match(validateTree([g('Khách', [r(2)]), g('Doanh thu', [r(2)])]), /cùng một phân hệ/)
  assert.match(validateTree([g('Khách', [r(2), r(2)])]), /cùng một phân hệ/)
  assert.equal(validateTree(base()), '')
})
