import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

const source = readFileSync(new URL('../src/pages/system/components/ActivityLogTab.vue', import.meta.url), 'utf8')

test('Lịch sử thao tác: trả lời của lần lọc cũ không được đè lên lần lọc mới', () => {
  const load = source.slice(source.indexOf('const loadLogs'), source.indexOf('watch(filterDateFrom'))
  assert.match(load, /const seq = \+\+loadSequence/)
  assert.ok((load.match(/seq !== loadSequence/g) || []).length >= 2, 'bỏ qua cả dữ liệu lẫn lỗi cũ')
})

test('Lịch sử thao tác: nhãn Login / Logout / Login Failed có màu riêng', () => {
  const styles = source.slice(source.indexOf('const getActionClass'), source.indexOf('const formatDateTime'))
  for (const action of ["'Login'", "'Logout'", "'Login Failed'"]) assert.ok(styles.includes(`${action}:`), action)
})
