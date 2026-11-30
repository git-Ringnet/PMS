import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { keepGroupExpanded, roomChargeProgressText } from '../src/utils/day-close-options.js'

const page = readFileSync(new URL('../src/pages/frontdesk/DayClosePage.vue', import.meta.url), 'utf8')

test('dòng 401 (note 27/11): post tiền phòng không ẩn bảng, không bật màn xoay toàn trang', () => {
  const fn = page.slice(page.indexOf('async function handlePostRoomCharge'), page.indexOf('function handleUpdateArrivalDate'))
  assert.doesNotMatch(fn, /isLoading\.value = true/)
  assert.match(fn, /roomChargeProgress\.value = \{ done: 0, total: selected\.length \}/)
  assert.match(fn, /fetchRealData\(\{ silent: true \}\)/)
  assert.match(page, /:disabled="!!roomChargeProgress"/)
})

test('dòng 401: tải lại ngầm không bật isLoading', () => {
  assert.match(page, /const fetchRealData = async \(\{ silent = false \} = \{\}\) =>/)
  assert.match(page, /if \(!silent\) isLoading\.value = true/)
})

test('dòng 401: tải lại giữ trạng thái thu gọn của từng nhóm', () => {
  const old = [{ companyName: 'Khách lẻ', expanded: false }, { companyName: 'Công ty: A', expanded: true }]
  const fresh = [{ companyName: 'Khách lẻ', expanded: true }, { companyName: 'Công ty: B', expanded: true }]
  assert.deepEqual(keepGroupExpanded(old, fresh).map(g => g.expanded), [false, true])
  assert.match(page, /keepGroupExpanded\(groupData\.value, Object\.values\(groupsMap\)\)/)
})

test('dòng 401: chữ tiến độ trên nút Tiền phòng', () => {
  assert.equal(roomChargeProgressText(null), 'Tiền phòng')
  assert.equal(roomChargeProgressText({ done: 5, total: 26 }), 'Đang post 5/26...')
})
