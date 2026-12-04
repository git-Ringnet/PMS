import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { menuNewTabLocation, pinHoverMenus } from '../src/utils/menu-new-tab.js'

const layout = readFileSync(new URL('../src/layouts/MainLayout.vue', import.meta.url), 'utf8')

test('dòng 499: menu module mở tab mới theo route của module', () => {
  assert.deepEqual(menuNewTabLocation('main', { route: '/frontdesk' }, '/reservation'), '/frontdesk')
})

test('dòng 499: tab con mở tab mới đúng module đang đứng và đúng tab', () => {
  assert.deepEqual(menuNewTabLocation('sub', { tab: 'room-plan' }, '/reservation'), { path: '/reservation', query: { tab: 'room-plan' } })
  // Mục là thao tác (Sang ngày chạy chức năng) thì không mở tab mới
  assert.equal(menuNewTabLocation('sub', { tab: 'day-close', action: 'dayClose' }, '/frontdesk'), null)
})

test('dòng 499: mục trong dropdown mở tab mới theo route hoặc tab của mục', () => {
  assert.equal(menuNewTabLocation('dropdown', { route: '/reports?code=A' }, '/frontdesk'), '/reports?code=A')
  assert.deepEqual(menuNewTabLocation('dropdown', { tab: 'checkout', action: 'x', modal: 'y' }, '/frontdesk/abc'), { path: '/frontdesk', query: { tab: 'checkout', action: 'x', modal: 'y' } })
  assert.deepEqual(menuNewTabLocation('dropdown', { tab: 'search' }, '/housekeeping'), { path: '/reservation', query: { tab: 'search' } })
  assert.equal(menuNewTabLocation('dropdown', { route: '#' }, '/frontdesk'), null)
  assert.equal(menuNewTabLocation('dropdown', { children: [{}] }, '/frontdesk'), null)
})

test('dòng 499: thanh menu bắt chuột phải và hiện nút Mở tab mới', () => {
  assert.match(layout, /@contextmenu="openMenuNewTab\(\$event, 'main', item\)"/)
  assert.match(layout, /@contextmenu="openMenuNewTab\(\$event, 'sub', item\)"/)
  assert.match(layout, /@contextmenu="openMenuNewTab\(\$event, 'dropdown', sub\)"/)
  assert.match(layout, /@contextmenu="openMenuNewTab\(\$event, 'dropdown', child\)"/)
  assert.match(layout, /data-testid="menu-open-new-tab"/)
  assert.match(layout, /window\.open\(menuNewTab\.value\.href, '_blank'/)
})

function fakeEl(classes, parent = null) {
  return { classList: { contains: (c) => classes.includes(c) }, parentElement: parent, style: { visibility: '', opacity: '', translate: '', transform: '' } }
}

test('Task 499 note 03/12: chuột phải vào báo cáo -> các menu đang mở (cả menu con) được giữ lại, đóng nút thì trả lại', () => {
  const dropdown = fakeEl(['absolute', 'invisible'])
  const middle = fakeEl(['pms-report-menu'], dropdown)
  const submenu = fakeEl(['invisible', 'absolute'], middle)
  const item = fakeEl(['pms-report-menu-item'], submenu)
  const restore = pinHoverMenus(item, () => ({ translate: '0px 0px', transform: 'none' }))
  assert.equal(dropdown.style.visibility, 'visible')
  assert.equal(submenu.style.opacity, '1')
  assert.equal(middle.style.visibility, '')
  restore()
  assert.equal(dropdown.style.visibility, '')
  assert.equal(submenu.style.opacity, '')
})

test('Task 499 note 03/12: không còn lớp phủ toàn màn hình che menu khi hiện nút Mở tab mới', () => {
  assert.ok(!layout.includes('class="fixed inset-0 z-[9998]" @click="closeMenuNewTab"'))
  assert.match(layout, /pinHoverMenus\(/)
})
