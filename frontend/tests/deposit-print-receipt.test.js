import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

const read = path => readFileSync(new URL(path, import.meta.url), 'utf8').replace(/\r\n/g, '\n')
const source = read('../src/pages/reservation/components/DepositModal.vue')

test('Đặt cọc: nút In in phiếu thu các dòng cọc đang chọn', () => {
  assert.match(source, /data-testid="deposit-print-btn" @click="printDeposits"/)
  assert.match(source, /http\.post\('\/print-template-slots\/payment-receipt', \{ payment_ids: selectedDepositIds\.value\.map\(Number\) \}\)/)
  assert.match(source, /if \(receiptPreview\.value\.show\) closeReceiptPreview\(\)/)
})

test('Đặt cọc: xem trước phiếu thu nằm trên modal Đặt cọc', () => {
  assert.match(source, /z-class="z-\[100001\]"/)
  const preview = read('../src/pages/frontdesk/components/PrintPreviewModal.vue')
  assert.match(preview, /:class="zClass"/)
  assert.match(preview, /default: 'z-\[60\]'/)
})
