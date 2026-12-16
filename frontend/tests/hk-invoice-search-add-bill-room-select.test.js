import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

const source = readFileSync(new URL('../src/pages/housekeeping/components/PostBillHousekeepingTab.vue', import.meta.url), 'utf8')
const match = source.match(/const canSelectRoom = computed\(\(\) => (.+)\)\n/)
assert.ok(match, 'không tìm thấy canSelectRoom')
const canSelectRoom = props => new Function('props', `return ${match[1]}`)(props)

test('Tìm kiếm hóa đơn HK > Thêm bill: modal không truyền phòng vẫn chọn được phòng/khách', () => {
  assert.equal(Boolean(canSelectRoom({ isModal: true, initialRoomId: '' })), true)
})

test('Modal mở từ phòng cụ thể (Lễ tân/Sơ đồ phòng) vẫn khóa phòng', () => {
  assert.equal(Boolean(canSelectRoom({ isModal: true, initialRoomId: 25 })), false)
})

test('Màn hình Thêm dịch vụ HK (không phải modal) vẫn chọn được phòng', () => {
  assert.equal(Boolean(canSelectRoom({ isModal: false, initialRoomId: '' })), true)
})

test('SearchInvoiceTab mở modal Thêm bill không truyền phòng', () => {
  const searchTab = readFileSync(new URL('../src/pages/housekeeping/components/SearchInvoiceTab.vue', import.meta.url), 'utf8')
  const block = searchTab.match(/<PostBillHousekeepingTab[\s\S]*?\/>/)[0]
  assert.doesNotMatch(block, /initial-?room-?id/i)
})
