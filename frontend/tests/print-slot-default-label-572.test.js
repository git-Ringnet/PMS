import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

const src = readFileSync(new URL('../src/pages/config/components/hotel/TemplateTab.vue', import.meta.url), 'utf8')

test('Task 572 (note 11/12): màn Mẫu in ghi rõ vị trí chưa chọn thiết kế đang dùng mẫu mặc định', () => {
  assert.match(src, /-- Đang dùng mẫu mặc định của hệ thống --/)
})

test('Task 572: 3 vị trí chưa in theo thiết kế có dòng ghi chú', () => {
  for (const code of ['INVOICE', 'ROOM_MORNING_WORKSHEET', 'BREAKFAST_TICKET']) {
    assert.match(src, new RegExp(`'${code}'`))
  }
  assert.match(src, /v-if="SYSTEM_DEFAULT_ONLY_SLOTS\.includes\(slot\.code\)"/)
})

test('Task 572: ô Deposit ghi rõ chưa có chức năng in phiếu cọc', () => {
  assert.match(src, /const NO_PRINT_SLOTS = \['DEPOSIT_RECEIPT'\]/)
  assert.match(src, /Chưa có chức năng in phiếu cọc\./)
  assert.doesNotMatch(src, /SYSTEM_DEFAULT_ONLY_SLOTS = \[[^\]]*'DEPOSIT_RECEIPT'/)
})
