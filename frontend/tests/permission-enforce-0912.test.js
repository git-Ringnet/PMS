import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { PERMISSION_MODULES } from '../src/utils/menu-screens.js'
import { canOpenScreen } from '../src/utils/screen-permissions.js'

// 09/12: màn chỉ tích Xem thì nút Thêm / Sửa / Xóa tô xám (không bấm được) và quyền tự nạp lại khi admin đổi phân quyền.
const read = (path) => readFileSync(new URL(path, import.meta.url), 'utf8').replace(/\r\n/g, '\n')

test('09/12: Khóa phòng - nút khóa / sửa / mở khóa xét đúng ô Thêm / Sửa / Xóa', () => {
  const lock = read('../src/pages/reservation/LockRoomPage.vue')
  assert.equal((lock.match(/v-feature="\['fo\.room_lock\.create'/g) || []).length, 4)
  assert.equal((lock.match(/v-feature="\['fo\.room_lock\.edit'/g) || []).length, 2)
  assert.equal((lock.match(/v-feature="\['fo\.room_lock\.delete'/g) || []).length, 2)
  const plan = read('../src/pages/reservation/RoomPlanPage.vue')
  assert.match(plan, /v-feature="\['fo\.room_lock\.create', 'Khóa phòng'\]"\n\s+@click="triggerMenuAction\('Khóa phòng OOO'\)"/)
  assert.match(plan, /v-feature="\['fo\.room_lock\.delete', 'Mở khóa phòng'\]"\n\s+@click="triggerMenuAction\('Mở khóa phòng'\)"/)
  const map = read('../src/pages/reservation/RoomMapPage.vue')
  assert.match(map, /v-feature="\['fo\.room_lock\.create', 'Khóa phòng'\]" @click="submitRoomLock\(\)"/)
  // Lễ tân có dòng Khóa phòng riêng (khóa trên sơ đồ / kế hoạch phòng), Sales dùng bản riêng của Sales
  const fo = PERMISSION_MODULES.find(module => module.scope === 'FO')
  assert.ok(fo.items.some(item => item[2] === 'fo.room_lock'))
})

test('09/12: quyền tự nạp lại (quay lại tab / máy chủ báo không có quyền), nút v-feature đổi theo', () => {
  assert.match(read('../src/stores/auth-store.js'), /async refreshPermissions\(/)
  assert.match(read('../src/services/http.js'), /refreshPermissions\(\{ minInterval: 3000 \}\)/)
  assert.match(read('../src/main.js'), /visibilitychange', refreshOwnPermissions/)
  const directive = read('../src/directives/feature.js')
  assert.match(directive, /watchEffect\(\(\) => apply\(el, el\.__featureBinding\.value\)\)/)
  assert.match(directive, /el\.disabled = Boolean\(el\.__featureOwnDisabled\)/)
})

test('09/12: Tạo menu, Công ty/đại lý, Xuất lịch sử, Xuất báo cáo buồng phòng xét đúng ô quyền', () => {
  const menu = read('../src/pages/housekeeping/components/CreateMenuTab.vue')
  assert.equal((menu.match(/v-feature="\['hk\.create_menu\.add\|hk\.create_menu\.create'/g) || []).length, 4)
  assert.match(menu, /v-feature="\['hk\.create_menu\.edit'[^"]*" @click="toggleActiveSelected"/)
  assert.match(menu, /v-feature="\['hk\.create_menu\.delete'[^"]*" @click="deleteSelected"/)
  assert.match(menu, /v-feature="\['hk\.create_menu\.delete'[^"]*" @click="deleteGroup/)
  assert.match(menu, /\[newProduct\.id \? 'hk\.create_menu\.edit' : 'hk\.create_menu\.add\|hk\.create_menu\.create'/)
  assert.match(menu, /hasMenuPermission\('hk\.create_menu\.edit'/)
  const target = { tab: 'create-menu' }
  for (const code of ['hk.create_menu.add', 'hk.create_menu.create']) {
    assert.equal(canOpenScreen({ permissions: ['hk.view', code] }, '/housekeeping', target), true)
  }
  assert.equal(canOpenScreen({ permissions: ['hk.view'] }, '/housekeeping', target), false)
  const company = read('../src/pages/config/company/CompanyTab.vue')
  assert.match(company, /\[isEditMode \? 'fo\.company\.edit' : 'fo\.company\.create'/)
  assert.match(company, /v-feature="\['fo\.company\.create', 'Nhập công ty/)
  assert.match(read('../src/pages/system/components/ActivityLogTab.vue'), /v-feature="\['mgmt\.activity_log\.export'/)
  assert.match(read('../src/pages/reports/ReportsPage.vue'), /\['hk\.report\.create', 'Xuất báo cáo buồng phòng'\]/)
})

test('09/12: bảng phân quyền tự lưu khi rê chuột ra ngoài hoặc chuyển vai trò', () => {
  const role = read('../src/pages/system/components/RoleManageTab.vue')
  assert.match(role, /data-testid="matrix-area" @mouseleave="autoSave"/)
  assert.match(role, /async function chooseRole[\s\S]*?await autoSave\(\)/)
})

test('09/12: vai trò Super Admin luôn toàn quyền -> bảng quyền khóa lại và có thông báo, không tự lưu', () => {
  const role = read('../src/pages/system/components/RoleManageTab.vue')
  assert.match(role, /selectedRole\.value\?\.code === 'super_admin'/)
  assert.match(role, /data-testid="super-admin-note"/)
  assert.match(role, /isSuperAdminRole\.value \|\| !dirty\.value/)
})
