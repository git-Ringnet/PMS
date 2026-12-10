import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

const src = readFileSync(new URL('../src/pages/config/components/SystemDefinition.vue', import.meta.url), 'utf8')

test('Dòng 548: màn Hình thức thanh toán có cột và ô nhập Thứ Tự, gửi kèm khi lưu', () => {
  assert.ok(src.includes('>Thứ Tự</th>'))
  assert.ok(src.includes(':value="paymentForm.order ?? \'\'"'))
  assert.ok(src.includes('order: item.order ?? null,'))
})
