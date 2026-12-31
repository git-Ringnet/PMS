import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

const page = readFileSync(new URL('../src/pages/frontdesk/GeneralSearchPage.vue', import.meta.url), 'utf8')
const between = (from, to) => page.slice(page.indexOf(from), page.indexOf(to, page.indexOf(from)))

test('row 659: mỗi tab giữ bộ lọc riêng', () => {
  assert.match(page, /const filtersByTab = ref\(/)
  assert.match(page, /const draftsByTab = ref\(/)
  assert.match(page, /const layouts = ref\(/)
})

test('row 659: tab Phòng có Số phòng, tab Khách có các điều kiện thông tin khách', () => {
  const tabFields = between('const TAB_FIELDS', 'const DEFAULT_QUICK_IDS')
  for (const field of ['room_number', 'guest_name', 'guest_id_number', 'guest_phone', 'guest_email', 'guest_nationality', 'guest_province', 'guest_dob']) {
    assert.ok(page.includes(`field: '${field}'`), field)
  }
  assert.match(tabFields, /booking: BOOKING_FIELDS/)
})

test('row 659: Cột hiển thị nằm cùng dòng nút, không còn dòng tổng riêng', () => {
  const actions = between('<div class="tabs-actions">', '<!-- FILTER BAR -->')
  assert.ok(actions.includes('Cột hiển thị'))
  assert.ok(actions.indexOf('Thao tác') < actions.indexOf('Cột hiển thị'), 'đặt cuối dòng')
  assert.ok(!page.includes('class="toolbar"'))
})

test('row 659: tổng nằm góc trái, số dòng mỗi trang góc phải', () => {
  const left = between('<div class="pager-left">', '<div class="pager-center">')
  const right = between('<div class="pager-right">', '<!-- THÔNG TIN KHÁCH MODAL -->')
  assert.ok(left.includes('meta.total') && left.includes('meta.room_total'))
  assert.ok(!left.includes('per-page-select'))
  assert.ok(right.includes('per-page-select') && !right.includes('meta.total'))
})
