import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

const src = readFileSync(new URL('../src/pages/frontdesk/CheckoutPage.vue', import.meta.url), 'utf8')

test('Task 572 (note 11/12): nút In hóa đơn truyền sự kiện chuột để mở được menu in', () => {
  assert.match(src, /@mouseenter="invoiceCan\('print'\) && openPrintMenu\(\$event\)"/)
  assert.match(src, /@click="invoiceCan\('print'\) && openPrintMenu\(\$event\)"/)
  assert.doesNotMatch(src, /openPrintMenu\(\)/)
})
