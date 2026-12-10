import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

const src = readFileSync(new URL('../src/pages/frontdesk/components/SplitServiceModal.vue', import.meta.url), 'utf8')

test('Tách dịch vụ: nhập số tiền bằng/vượt tổng đã chọn thì báo lỗi dưới ô, không im lặng', () => {
  assert.ok(src.includes('Số tiền tách phải nhỏ hơn tổng đã chọn (${amountLabel.value} đ).'))
  assert.ok(src.includes('numericAmount >= props.totalAmount'))
  assert.ok(src.includes('v-if="amountError"'))
  assert.ok(src.includes('|| !!amountError"'), 'nút Tách bị khóa khi số tiền không hợp lệ')
})
