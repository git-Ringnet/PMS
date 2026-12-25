import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { rememberScrollPosition, restoreScrollPositions } from '../src/composables/useKeepAliveScroll.js'

const src = p => readFileSync(new URL(`../src/${p}`, import.meta.url), 'utf8')
const activityLog = src('pages/system/components/ActivityLogTab.vue')
const generalSearch = src('pages/frontdesk/GeneralSearchPage.vue')
const lockRoom = src('pages/reservation/LockRoomPage.vue')
const printTasks = src('pages/housekeeping/components/PrintTasksTab.vue')
const roomMap = src('pages/reservation/RoomMapPage.vue')
const hkStore = src('stores/hk-store.js')

test('dòng 404: nhớ và trả lại vị trí cuộn của từng vùng cuộn khi quay lại màn', () => {
  const positions = new Map()
  const table = { scrollTop: 600, scrollLeft: 40, isConnected: true }
  const panel = { scrollTop: 0, scrollLeft: 0, isConnected: true }
  rememberScrollPosition(positions, table)
  rememberScrollPosition(positions, panel)
  // Màn bị giữ ẩn: trình duyệt đưa vị trí cuộn về 0
  table.scrollTop = 0; table.scrollLeft = 0
  restoreScrollPositions(positions)
  assert.equal(table.scrollTop, 600)
  assert.equal(table.scrollLeft, 40)
  assert.equal(panel.scrollTop, 0)
  // Vùng đã bị gỡ khỏi trang thì bỏ đi
  table.isConnected = false
  restoreScrollPositions(positions)
  assert.equal(positions.has(table), false)
})

test('dòng 404: các màn được giữ lại dùng chung bộ nhớ vị trí cuộn', () => {
  for (const s of [activityLog, generalSearch, lockRoom, printTasks]) {
    assert.match(s, /useKeepAliveScroll\(/)
  }
})

test('dòng 404: quay lại Lịch sử thao tác không hiện vòng quay, giữ trang đang xem', () => {
  const activated = activityLog.slice(activityLog.indexOf('onActivated('), activityLog.indexOf('onDeactivated('))
  assert.match(activated, /loadLogs\(\{ silent: true \}\)/)
  assert.doesNotMatch(activated, /handleSearch\(\)/)
  assert.match(activityLog, /const loadLogs = async \(\{ silent = false \} = \{\}\) =>/)
})

test('dòng 404: quay lại Tìm kiếm chung làm mới ngầm', () => {
  const activated = generalSearch.slice(generalSearch.indexOf('onActivated('), generalSearch.indexOf('onDeactivated('))
  assert.match(activated, /search\(meta\.value\.current_page \|\| 1, \{ silent: true \}\)/)
  assert.match(generalSearch, /async function search\(page = 1, \{ silent = false \} = \{\}\)/)
})

test('dòng 404: quay lại In phân công phòng làm mới ngầm', () => {
  assert.match(printTasks, /hkStore\.loadAssignment\(workDate\.value, selectedShiftId\.value, \{ silent: true \}\)/)
  assert.match(hkStore, /async function loadAssignment\(date, shiftId, \{ silent = false \} = \{\}\)/)
})

test('dòng 404: module Đặt phòng giữ lại tab Lịch sử thao tác, Tìm kiếm chung, Khóa phòng', () => {
  assert.match(roomMap, /<KeepAlive :include="\['ActivityLogTab', 'GeneralSearchPage', 'LockRoomPage', 'ReportsPage'\]" :max="4">/)
  assert.doesNotMatch(roomMap, /v-else-if="currentTab === 'lock-room'"/)
  assert.doesNotMatch(roomMap, /<div v-if="currentTab === 'history'"/)
})

test('dòng 404: module Buồng phòng giữ lại tab Tìm kiếm chung', () => {
  const hk = src('pages/housekeeping/HousekeepingPage.vue')
  assert.match(hk, /<KeepAlive :include="\[[^\]]*'GeneralSearchPage'[^\]]*\]"/)
})
