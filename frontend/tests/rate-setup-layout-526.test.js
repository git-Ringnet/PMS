import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

// Dòng 526 (note 03/12): màn Thiết lập giá - phần chi tiết giá thấp xuống, tăng độ cao hai phần trên
// (danh sách mã giá, chi tiết thiết lập giá) để hiện đủ thông tin, không cần thanh lăn.
const source = readFileSync(new URL('../src/pages/config/components/RateSetup.vue', import.meta.url), 'utf8')

test('row 526: the two top panels of the rate setup are tall enough to show the whole form', () => {
  assert.match(source, /<div class="flex flex-col lg:flex-row gap-2\.5 h-\[305px\] shrink-0">/)
  assert.doesNotMatch(source, /lg:flex-row gap-2\.5 h-\[225px\]/)
})
