import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

const src = readFileSync(new URL('../src/pages/housekeeping/components/PostBillHousekeepingTab.vue', import.meta.url), 'utf8')

test('Dòng 545: post bill buồng phòng tick Miễn phí thì ô % Giảm từng dòng hiện 100', () => {
  assert.ok(src.includes(':value="form.isFree ? 100 : item.discPct"'))
  // Bill gửi đi vẫn giảm 100% và tiền giảm bằng giá gốc khi miễn phí
  assert.ok(src.includes('discount_pct: form.value.isFree ? 100'))
  assert.ok(src.includes('return { base, discAmt: base, net: 0 }'))
})
