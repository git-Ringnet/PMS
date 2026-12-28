import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

const read = (path) => readFileSync(new URL(path, import.meta.url), 'utf8').replace(/\r\n/g, '\n')
const employee = read('../src/pages/system/components/EmployeeTab.vue')

// Lấy nguyên khối khai báo cấp ngoài cùng trong <script setup> để chạy thật
const block = (name) => {
  const start = employee.search(new RegExp(`^(const|let) ${name} = `, 'm'))
  assert.ok(start >= 0, `không thấy khai báo ${name}`)
  const rest = employee.slice(start)
  const isBlock = rest.slice(0, rest.indexOf('\n')).endsWith('{')
  return rest.slice(0, rest.indexOf(isBlock ? '\n}\n' : '\n\n') + (isBlock ? 3 : 1))
}

const ref = (value) => ({ value })

const setup = (assignmentsByUser) => {
  const saved = []
  const delays = {}
  const state = {
    organization: ref([{}]), allBranches: ref([{ id: 1 }]), userPermData: ref(null),
    selectedBranches: ref([]), selectedWarehouses: ref([]), selectedWarehouseBranchId: ref(null),
    permLoading: ref(false), loading: ref(false), currentId: ref(null), isEditMode: ref(true),
    isModalOpen: ref(true), activeModalTab: ref('info'), tempSignatureFile: ref(null),
    form: ref({ name: 'A', username: 'a', email: 'a@x.vn' }),
  }
  const deps = {
    ...state,
    uiStore: { showToast: () => {} },
    fetchOrganization: async () => ({ data: { data: [] } }),
    fetchSystemBranchesList: async () => ({ data: { data: [] } }),
    fetchUserOrganization: async (id) => {
      await new Promise((resolve) => setTimeout(resolve, delays[id] || 0))
      return { data: { data: { primary_branch_id: 1, assignments: assignmentsByUser[id] || [] } } }
    },
    loadWarehousesForBranch: async () => {},
    updateUser: async () => ({}),
    uploadSignatureDirectly: async () => {},
    savePermissions: async (id) => {
      saved.push({ id, branches: state.selectedBranches.value.map((item) => ({ ...item })) })
      return true
    },
    createUser: async () => ({}),
    uploadUserSignature: async () => {},
    loadData: () => {},
  }
  const code = [
    block('loadPermissionData'), block('permissionRequest'), block('ensurePermissionData'),
    block('hasValidPermissionSelection'), block('saveItem'),
  ].join('\n')
  const api = new Function(...Object.keys(deps), `${code}\nreturn { ensurePermissionData, saveItem }`)(...Object.values(deps))
  return { ...api, state, saved, delays }
}

const assignment = (branch, position) => ({ system_branch_id: branch, position_id: position })

test('TC_HT_05: sửa nhân viên rồi bấm Lưu ngay, không mở tab Phân quyền, vẫn lưu đúng phân quyền', async () => {
  const { saveItem, state, saved } = setup({ 7: [assignment(1, 3)] })
  state.currentId.value = 7

  await saveItem()

  assert.deepEqual(saved, [{ id: 7, branches: [{ branch_id: 1, position_id: 3, is_primary: true }] }])
})

test('TC_HT_05: chuyển lại tab Phân quyền không tải đè lên thay đổi chưa lưu', async () => {
  const { ensurePermissionData, state } = setup({ 7: [assignment(1, 3)] })
  state.currentId.value = 7
  await ensurePermissionData(7)
  state.selectedBranches.value[0].position_id = 9

  await ensurePermissionData(7)

  assert.equal(state.selectedBranches.value[0].position_id, 9)
})

test('TC_HT_05: phân quyền của nhân viên mở trước về trễ không đè lên người đang sửa', async () => {
  const { ensurePermissionData, state, delays } = setup({ 7: [assignment(1, 3)], 8: [assignment(2, 4)] })
  delays[7] = 30
  state.currentId.value = 7
  const slow = ensurePermissionData(7)
  state.currentId.value = 8
  await ensurePermissionData(8)

  assert.equal(await slow, false)
  assert.equal(state.selectedBranches.value[0].branch_id, 2)
})

test('TC_HT_05: mở cửa sổ sửa thì bỏ lựa chọn của nhân viên trước và tải lại phân quyền', () => {
  const open = block('openEditModal')
  assert.match(open, /selectedBranches\.value = \[\]/)
  assert.match(open, /selectedWarehouses\.value = \[\]/)
  assert.match(open, /permissionRequest = null/)
  assert.match(open, /ensurePermissionData\(item\.id\)/)
})

test('TC_HT_02: tạo chi nhánh được chờ đủ lâu để dựng database', () => {
  const service = read('../src/services/company-service.js')
  assert.match(service, /createSystemBranch = \(data\) => http\.post\('\/system-branches', data, \{ timeout: 300000 \}\)/)
})

test('TC_HT_02: thêm nhanh chi nhánh ở Thông tin công ty có vòng chờ và chặn bấm Lưu hai lần', () => {
  const company = read('../src/pages/system/components/CompanyInfoTab.vue')
  assert.match(company, /if \(creatingBranch\.value\) return/)
  assert.match(company, /<LoadingOverlay :show="creatingBranch" \/>/)
})
