import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { employeeDeleteToast } from '../src/utils/employee-delete.js'

test('Task 573: nhân viên đã có phát sinh thì báo không xóa được (cảnh báo), không báo xóa thành công', () => {
  const toast = employeeDeleteToast({ deleted: false, message: "Nhân viên 'A' đã có phát sinh thao tác trên hệ thống nên không xóa được, đã chuyển sang ngừng sử dụng." })
  assert.equal(toast.type, 'warning')
  assert.match(toast.message, /không xóa được/)
})

test('Task 573: nhân viên chưa có phát sinh thì báo đã xóa', () => {
  assert.deepEqual(employeeDeleteToast({ deleted: true, message: 'Đã xóa nhân viên.' }), { message: 'Đã xóa nhân viên.', type: 'success' })
})

test('Task 573: màn Nhân viên dùng kết quả API để báo, không ghi cứng "Xóa nhân viên thành công"', () => {
  const src = readFileSync(new URL('../src/pages/system/components/EmployeeTab.vue', import.meta.url), 'utf8')
  assert.ok(!src.includes("showToast('Xóa nhân viên thành công!'"))
  assert.ok(src.includes('employeeDeleteToast('))
})
