import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

const page = readFileSync(new URL('../src/pages/reservation/CreateRegistrationPage.vue', import.meta.url), 'utf8')

test('row 660: tiêu đề cột của bảng phòng không tự in hoa', () => {
  assert.match(page, /class="table-wrap reg-room-table /)
  assert.match(page, /\.table-wrap\.reg-room-table thead th \{[^}]*text-transform: none;/)
})

test('row 660: dòng phòng và chi tiết phòng chữ thường, màu #000000D9', () => {
  const rule = page.match(/\.table-wrap\.reg-room-table tr\.reg-room-row td,[^{]*\{([^}]*)\}/)
  assert.ok(rule, 'thiếu quy tắc cho dòng phòng')
  assert.match(rule[1], /font-weight: 400 !important;/)
  assert.match(page, /html:not\(\.dark\) \.table-wrap\.reg-room-table tbody[^{]*\{[^}]*color: #000000D9 !important;/)
})

test('row 660: thu nhỏ các cột khách yêu cầu', () => {
  const widths = { checkIn: 100, checkOut: 100, nights: 40, adults: 48, babies: 48, children: 48, childBreakfast: 80, breakfast: 55 }
  for (const [key, width] of Object.entries(widths)) {
    assert.match(page, new RegExp(`key: '${key}',[^\\n]*width: 'w-\\[${width}px\\]'`), key)
  }
})
