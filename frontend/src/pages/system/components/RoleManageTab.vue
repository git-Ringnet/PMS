<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import {
  fetchRoles, fetchModules, fetchSystemBranchesList, createRole, updateRole, deleteRole,
  fetchBranchRoleMatrix, syncBranchRoleMatrix, copyRole,
  fetchModuleMenuItems, createModuleMenuItem, updateModuleMenuItem, deletePermissionScreen,
} from '@/services/company-service'
import { useUiStore } from '@/stores/ui-store'
import { useAuthStore } from '@/stores/auth-store'
import { splitFrontOfficeModules } from '@/utils/screen-permissions'
import PermissionMatrix from './PermissionMatrix.vue'
import PermissionScreensModal from './PermissionScreensModal.vue'
import AddModuleScreenModal from './AddModuleScreenModal.vue'

const uiStore = useUiStore()
const authStore = useAuthStore()
// Cấu hình menu phân hệ (task 575 gộp vào đây): chế độ Đầy đủ / Chỉ xem của màn mở ở phân hệ khác
const menuItems = ref([])
const roles = ref([])
const branches = ref([])
const applications = ref([])
const selectedRole = ref(null)
const selectedBranchId = ref('')
const applicationCode = ref('PMS')
const groups = ref({})
const loading = ref(false)
const createModal = ref(false)
const editingRoleId = ref(null)
const copyModal = ref(false)
const screensListModal = ref(false)
// Phân quyền màn hình 08/12 (góp ý lần 3): phân hệ đang mở hộp "+ Thêm màn hình".
const addScreenSection = ref(null)
const savedSnapshot = ref('')
const roleForm = ref({ code: '', name: '', level: 3, department_scope: '', description: '', allow_historical_date_actions: false })
const copyForm = ref({ code: '', name: '', description: '' })

const allPermissions = () => Object.values(groups.value).flat()
const grantedSnapshot = () => allPermissions().filter(item => item.granted).map(item => item.id).sort().join(',')
const selectedCount = computed(() => allPermissions().filter(item => item.granted).length)
// Có ô đã đổi mà chưa bấm Lưu
// Super Admin luôn có toàn quyền (bỏ qua các ô tick) để không ai tự khóa mình ra khỏi hệ thống.
const isSuperAdminRole = computed(() => selectedRole.value?.code === 'super_admin')
const dirty = computed(() => Boolean(selectedRole.value) && grantedSnapshot() !== savedSnapshot.value)
async function loadBase() {
  loading.value = true
  try {
    const [roleRes, branchRes, moduleRes] = await Promise.all([fetchRoles(), fetchSystemBranchesList(), fetchModules()])
    roles.value = roleRes.data.data || []
    branches.value = branchRes.data.data || []
    applications.value = moduleRes.data.data || []
    selectedBranchId.value ||= branches.value[0]?.id || ''
    selectedRole.value = roles.value.find(item => item.id === selectedRole.value?.id) || roles.value[0] || null
    await loadMatrix()
  } finally { loading.value = false }
}
// Task 471 (dòng 298): chỉ nhận kết quả của lần nạp mới nhất. Nếu không, kết quả chậm của vai trò/chi nhánh
// chọn trước đó ghi đè ma trận hiện tại và nút Lưu sẽ lưu nhầm quyền vào vai trò đang chọn.
let matrixRequestId = 0
async function loadMatrix() {
  const requestId = ++matrixRequestId
  if (!selectedRole.value || !selectedBranchId.value) { groups.value = {}; return }
  const response = await fetchBranchRoleMatrix(selectedRole.value.id, {
    system_branch_id: selectedBranchId.value, application_code: applicationCode.value,
  })
  if (requestId !== matrixRequestId) return
  groups.value = splitFrontOfficeModules(response.data.data.permissions || {})
  savedSnapshot.value = grantedSnapshot()
}
onMounted(() => { loadBase(); loadMenuItems() })
watch([selectedBranchId, applicationCode], loadMatrix)

async function chooseRole(role) {
  if (role.id === selectedRole.value?.id) return
  await autoSave()
  if (dirty.value && !(await uiStore.confirm({ title: 'Chưa lưu', message: 'Phân quyền đang sửa chưa được lưu. Bỏ thay đổi và chuyển vai trò?', confirmText: 'Bỏ thay đổi', cancelText: 'Ở lại' }))) return
  selectedRole.value = role
  loadMatrix()
}
// Tự lưu (sau khi tick, khi rê chuột ra khỏi bảng quyền hoặc khi chuyển vai trò) để không bị quên bấm Lưu.
let autoSaving = false
let autoSaveFailed = false
async function autoSave() {
  if (autoSaving || isSuperAdminRole.value || !dirty.value || !selectedRole.value || !selectedBranchId.value) return
  autoSaving = true
  try {
    await saveMatrix('Đã tự động lưu phân quyền')
    autoSaveFailed = false
  } catch (error) {
    autoSaveFailed = true
    uiStore.showToast(error.response?.data?.message || 'Không thể tự động lưu phân quyền, vui lòng bấm Lưu.', 'error')
  } finally {
    autoSaving = false
    // Có ô tick thêm trong lúc đang lưu -> lưu tiếp
    if (dirty.value && !autoSaveFailed) autoSaveTimer = setTimeout(autoSave, 700)
  }
}
// Tick xong là lưu (đợi 0,7 giây để gom nhiều ô tick liên tiếp thành một lần lưu).
let autoSaveTimer = null
watch(() => grantedSnapshot(), () => {
  clearTimeout(autoSaveTimer)
  autoSaveFailed = false
  if (dirty.value) autoSaveTimer = setTimeout(autoSave, 700)
})
onBeforeUnmount(() => clearTimeout(autoSaveTimer))
async function saveMatrix(message = 'Đã lưu phân quyền theo chi nhánh') {
  // Chụp trạng thái lúc gửi: ô tick thêm trong lúc đang lưu vẫn tính là "chưa lưu" và được lưu ở lần sau.
  const sentSnapshot = grantedSnapshot()
  await syncBranchRoleMatrix(selectedRole.value.id, {
    system_branch_id: Number(selectedBranchId.value),
    application_code: applicationCode.value,
    permission_ids: allPermissions().filter(item => item.granted).map(item => item.id),
  })
  savedSnapshot.value = sentSnapshot
  uiStore.showToast(message, 'success')
}

// "+ Thêm màn hình" cạnh phân hệ: lưu phân quyền đang sửa trước, để nạp lại ma trận không làm mất ô đã tích.
async function loadMenuItems() {
  try {
    const response = await fetchModuleMenuItems({ all: 1 })
    menuItems.value = response.data?.data || []
  } catch (_) { menuItems.value = [] }
}
// Thêm / gỡ màn hình: nạp lại ma trận, menu phân hệ và bảng quyền riêng của phiên đang dùng (không cần đăng nhập lại)
async function screenChanged() {
  await Promise.all([loadMatrix(), loadMenuItems(), authStore.loadModuleMenu(), authStore.initialize()])
}

// Task 575: Đầy đủ / Chỉ xem áp dụng cho mọi vai trò (chặn cả API thay đổi dữ liệu từ màn đó)
async function setScreenMode(section, row, mode) {
  const item = menuItems.value.find(entry => entry.module_route === section.route && entry.tab === row.tab)
  try {
    if (item) await updateModuleMenuItem(item.id, { access_mode: mode })
    else await createModuleMenuItem({ module_route: section.route, tab: row.tab, access_mode: mode, label: null })
    await Promise.all([loadMenuItems(), authStore.loadModuleMenu()])
    uiStore.showToast(`"${row.label}" ở ${section.label}: ${mode === 'view_only' ? 'Chỉ xem' : 'Đầy đủ'}`, 'success')
  } catch (error) {
    const errors = error.response?.data?.errors
    uiStore.showToast(errors ? Object.values(errors).flat()[0] : (error.response?.data?.message || 'Không thể đổi chế độ'), 'error')
  }
}

// Task 574: gỡ màn đã thêm khỏi phân hệ (xóa dòng quyền, gỡ khỏi menu)
async function removeScreen(section, row) {
  if (dirty.value) {
    uiStore.showToast('Vui lòng bấm Lưu phân quyền đang sửa trước khi gỡ màn hình.', 'warning')
    return
  }
  const ok = await uiStore.confirm({
    title: 'Gỡ màn hình', message: `Gỡ "${row.label}" khỏi ${section.label}? Màn hình biến mất khỏi menu và quyền của màn này bị xóa khỏi mọi vai trò.`,
    confirmText: 'Gỡ', cancelText: 'Hủy',
  })
  if (!ok) return
  try {
    await deletePermissionScreen(row.screen.key, { force: 1 })
    await screenChanged()
    uiStore.showToast(`Đã gỡ "${row.label}" khỏi ${section.label}`, 'success')
  } catch (error) { uiStore.showToast(error.response?.data?.message || 'Không thể gỡ màn hình', 'error') }
}

function openAddScreen(section) {
  if (dirty.value) {
    uiStore.showToast('Vui lòng bấm Lưu phân quyền đang sửa trước khi thêm màn hình.', 'warning')
    return
  }
  addScreenSection.value = section
}

function openCreate() {
  editingRoleId.value = null
  roleForm.value = { code: '', name: '', level: 3, department_scope: '', description: '', allow_historical_date_actions: false }
  createModal.value = true
}
// Task 473: sửa vai trò - chỉ sửa tên/mô tả/phạm vi, không sửa mã
function openEdit() {
  if (!selectedRole.value) return
  editingRoleId.value = selectedRole.value.id
  roleForm.value = {
    code: selectedRole.value.code, name: selectedRole.value.name, level: selectedRole.value.level || 3,
    department_scope: selectedRole.value.department_scope || '', description: selectedRole.value.description || '',
    allow_historical_date_actions: Boolean(selectedRole.value.allow_historical_date_actions),
  }
  createModal.value = true
}
async function saveRole() {
  if (!String(roleForm.value.code || '').trim() || !String(roleForm.value.name || '').trim()) {
    uiStore.showToast('Vui lòng nhập Mã vai trò và Tên vai trò.', 'warning')
    return
  }
  if (editingRoleId.value) {
    try {
      await updateRole(editingRoleId.value, {
        name: roleForm.value.name, description: roleForm.value.description || null,
        department_scope: roleForm.value.department_scope || null,
        allow_historical_date_actions: Boolean(roleForm.value.allow_historical_date_actions),
      })
      createModal.value = false
      editingRoleId.value = null
      await loadBase()
      uiStore.showToast('Đã cập nhật vai trò', 'success')
    } catch (error) { uiStore.showToast(error.response?.data?.message || 'Không thể cập nhật vai trò', 'error') }
    return
  }
  try {
    const response = await createRole({ ...roleForm.value, department_scope: roleForm.value.department_scope || null })
    createModal.value = false
    roleForm.value = { code: '', name: '', level: 3, department_scope: '', description: '', allow_historical_date_actions: false }
    const created = response?.data?.data
    if (created?.id) selectedRole.value = created
    await loadBase()
    uiStore.showToast('Đã tạo vai trò', 'success')
  } catch (error) { uiStore.showToast(error.response?.data?.message || 'Không thể tạo vai trò', 'error') }
}
async function removeRole(role) {
  const confirmed = await uiStore.confirm({
    title: 'Xác nhận xóa',
    message: `Xóa vai trò "${role.name}"?`,
    confirmText: 'Xóa',
    cancelText: 'Hủy'
  })
  if (!confirmed) return
  try { await deleteRole(role.id); await loadBase(); uiStore.showToast('Đã xóa vai trò', 'success') }
  catch (error) { uiStore.showToast(error.response?.data?.message || 'Không thể xóa vai trò', 'error') }
}
function openCopy() {
  copyForm.value = { code: '', name: selectedRole.value ? `${selectedRole.value.name} (bản sao)` : '', description: selectedRole.value?.description || '' }
  copyModal.value = true
}
async function saveCopy() {
  if (!String(copyForm.value.code || '').trim() || !String(copyForm.value.name || '').trim()) {
    uiStore.showToast('Vui lòng nhập Mã quyền mới và Tên quyền mới.', 'warning')
    return
  }
  if (!selectedRole.value) {
    uiStore.showToast('Vui lòng chọn vai trò cần sao chép.', 'warning')
    return
  }
  // Checklist TC_HT_04 dòng 24: lỗi (mã trùng, quá dài...) phải báo ra, giữ nguyên form để sửa; trước đây màn hình im lặng.
  let created
  try {
    const response = await copyRole(selectedRole.value.id, {
      ...copyForm.value, system_branch_id: Number(selectedBranchId.value), application_code: applicationCode.value,
    })
    created = response.data?.data
  } catch (error) {
    uiStore.showToast(error.response?.data?.message || 'Không thể copy phân quyền', 'error')
    return
  }
  copyModal.value = false
  if (created?.id) selectedRole.value = created
  await loadBase()
  uiStore.showToast('Đã copy vai trò và quyền tại chi nhánh đang chọn', 'success')
}
</script>

<template>
  <div class="h-full flex bg-white text-xs select-none">
    <!-- Left Column: Role List (matching image3.png) -->
    <aside class="w-64 border-r border-slate-200 flex flex-col bg-white">
      <!-- Top button and Header -->
      <div class="p-3 border-b border-slate-200 flex flex-col gap-2 bg-slate-50/50">
        <div class="flex items-center justify-between">
          <span class="font-bold text-slate-800 text-xs uppercase tracking-wide">Role</span>
          <button
            class="px-3 py-1 bg-[#0ea5e9] hover:bg-[#0284c7] text-white rounded font-bold text-xs border-none cursor-pointer shadow-2xs transition-colors inline-flex items-center gap-1"
            @click="openCreate"
          >
            + Thêm
          </button>
        </div>
      </div>

      <!-- Roles list -->
      <div class="flex-1 overflow-y-auto divide-y divide-slate-100">
        <button
          v-for="role in roles"
          :key="role.id"
          class="w-full text-left px-4 py-2.5 transition-colors cursor-pointer border-none border-l-4 text-xs block"
          :class="selectedRole?.id === role.id
            ? 'bg-sky-50/70 border-l-[#0ea5e9] text-[#0ea5e9] font-bold shadow-2xs'
            : 'border-l-transparent text-slate-700 hover:bg-slate-50 font-normal'"
          @click="chooseRole(role)"
        >
          <div class="truncate text-xs">{{ role.name }}</div>
          <small class="block text-slate-400 text-[10.5px] mt-0.5 truncate">{{ role.code }}</small>
        </button>
      </div>
    </aside>

    <!-- Right Column: Permission Matrix (matching image3.png) -->
    <main class="flex-1 min-w-0 flex flex-col bg-white">
      <!-- Top Header & Filter Controls -->
      <header class="p-3 border-b border-slate-200 flex items-center gap-3 bg-slate-50/90 flex-wrap">
        <!-- Ứng dụng & Chi nhánh -->
        <div class="flex items-center gap-1.5">
          <span class="text-slate-500 font-bold text-[11px]">Ứng dụng:</span>
          <select v-model="applicationCode" class="border border-slate-300 rounded-md px-2 py-1 text-xs font-semibold text-slate-800 bg-white focus:outline-sky-500">
            <option v-for="app in applications" :key="app.code" :value="app.code">{{ app.name }}</option>
          </select>
        </div>

        <div class="flex items-center gap-1.5">
          <span class="text-slate-500 font-bold text-[11px]">Chi nhánh:</span>
          <select v-model="selectedBranchId" class="border border-slate-300 rounded-md px-2 py-1 text-xs font-semibold text-slate-800 bg-white min-w-44 focus:outline-sky-500">
            <option v-for="branch in branches" :key="branch.id" :value="branch.id">{{ branch.name }}</option>
          </select>
        </div>

        <span
          v-if="selectedRole?.allow_historical_date_actions"
          class="px-2.5 py-0.5 rounded-full bg-amber-50 border border-amber-200 text-amber-700 font-semibold text-[11px]"
        >
          Cho phép thao tác ngày cũ
        </span>

        <!-- Right actions -->
        <div class="ml-auto flex items-center gap-2">
          <button
            class="px-3 py-1.5 border border-slate-300 hover:bg-slate-100 text-slate-700 rounded-md text-xs font-semibold cursor-pointer bg-white transition-colors"
            :disabled="!selectedRole"
            data-testid="role-edit-btn"
            @click="openEdit"
          >
            Sửa vai trò
          </button>
          <button
            class="px-3 py-1.5 border border-red-300 hover:bg-red-50 text-red-600 rounded-md text-xs font-semibold cursor-pointer bg-white transition-colors"
            :disabled="!selectedRole"
            data-testid="role-delete-btn"
            @click="removeRole(selectedRole)"
          >
            Xóa vai trò
          </button>
          <button
            class="px-3 py-1.5 border border-slate-300 hover:bg-slate-100 text-slate-700 rounded-md text-xs font-semibold cursor-pointer bg-white transition-colors"
            :disabled="!selectedRole"
            @click="openCopy"
          >
            Copy phân quyền
          </button>
          <button
            class="px-3 py-1.5 border border-slate-300 hover:bg-slate-100 text-slate-700 rounded-md text-xs font-semibold cursor-pointer bg-white transition-colors"
            data-testid="manage-screens-btn"
            @click="screensListModal = true"
          >
            Danh mục màn hình
          </button>
          <span v-if="dirty" class="text-amber-600 font-semibold text-[11px]" data-testid="matrix-dirty">Chưa lưu</span>
          <button
            class="px-5 py-1.5 bg-[#72c6e6] hover:bg-[#5db3d4] text-white rounded-md font-bold text-xs border-none cursor-pointer shadow-xs transition-colors"
            :disabled="!selectedRole"
            @click="saveMatrix()"
          >
            Lưu
          </button>
        </div>
      </header>

      <!-- Sub-bar matching image3.png: "Màn hình" -->
      <div class="px-5 py-2 bg-white border-b border-slate-200 flex items-center justify-between">
        <span class="text-[#0ea5e9] font-extrabold text-xs">Màn hình</span>
        <span class="text-slate-400 text-[11px] font-medium">{{ selectedCount }} quyền được cấp cho vai trò này</span>
      </div>

      <!-- Body / Matrix Table -->
      <div v-if="loading" class="flex-1 grid place-items-center text-slate-400 font-medium">
        Đang tải ma trận quyền...
      </div>
      <div v-else class="flex-1 overflow-auto p-4 space-y-4" data-testid="matrix-area" @mouseleave="autoSave">
        <div v-if="isSuperAdminRole" class="rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-xs text-amber-800 font-semibold" data-testid="super-admin-note">
          Vai trò Super Admin luôn có toàn quyền trên mọi màn hình và chức năng, các ô tick bên dưới không có tác dụng. Muốn kiểm tra phân quyền, hãy đăng nhập bằng tài khoản thuộc vai trò khác.
        </div>
        <PermissionMatrix :class="{ 'pointer-events-none opacity-60 select-none': isSuperAdminRole }" :groups="groups" :menu-items="menuItems" :can-add-screen="!isSuperAdminRole" @add-screen="openAddScreen" @set-mode="setScreenMode" @remove-screen="removeScreen" />
      </div>
    </main>

    <Teleport to="body">
      <AddModuleScreenModal v-if="addScreenSection" :section="addScreenSection" @close="addScreenSection = null" @changed="screenChanged" />
      <!-- Modal: Thêm vai trò -->
      <div v-if="createModal" class="fixed inset-0 z-[100] bg-black/50 grid place-items-center p-4">
        <div class="bg-white w-[480px] rounded-lg shadow-2xl overflow-hidden border border-slate-200 animate-in">
          <header class="px-5 py-3 bg-[#72c6e6] text-white font-bold text-sm flex items-center justify-between">
            <span>{{ editingRoleId ? 'Sửa vai trò' : 'Thêm vai trò' }}</span>
            <button @click="createModal = false" class="text-white hover:text-slate-100 bg-transparent border-none cursor-pointer text-lg font-light leading-none">✕</button>
          </header>
          <div class="p-5 space-y-3.5">
            <div>
              <label class="font-bold text-slate-700 text-xs block mb-1">Mã vai trò (Role Code) *</label>
              <input v-model="roleForm.code" :disabled="!!editingRoleId" data-testid="role-code-input" required class="w-full disabled:bg-slate-100 disabled:text-slate-500 border border-slate-300 rounded-md p-2 text-xs font-semibold focus:outline-sky-500 bg-[#fffbeb]" placeholder="Ví dụ: FOM, HKM, FO..." />
            </div>
            <div>
              <label class="font-bold text-slate-700 text-xs block mb-1">Tên vai trò *</label>
              <input v-model="roleForm.name" required class="w-full border border-slate-300 rounded-md p-2 text-xs font-semibold focus:outline-sky-500 bg-white" placeholder="Ví dụ: Trưởng Bộ Phận Lễ Tân..." />
            </div>
            <div>
              <label class="font-bold text-slate-700 text-xs block mb-1">Mã bộ phận (tùy chọn)</label>
              <input v-model="roleForm.department_scope" class="w-full border border-slate-300 rounded-md p-2 text-xs font-semibold focus:outline-sky-500 bg-white" placeholder="Ví dụ: FO, HK..." />
            </div>
            <div>
              <label class="font-bold text-slate-700 text-xs block mb-1">Mô tả</label>
              <textarea v-model="roleForm.description" rows="2" class="w-full border border-slate-300 rounded-md p-2 text-xs font-semibold focus:outline-sky-500 bg-white" placeholder="Mô tả chức năng vai trò..."></textarea>
            </div>
            <label class="flex items-center gap-2 text-xs font-bold text-slate-700 cursor-pointer select-none">
              <input v-model="roleForm.allow_historical_date_actions" type="checkbox" class="w-4 h-4 rounded border-slate-300 text-sky-500 accent-sky-500 cursor-pointer" />
              <span>Cho phép xóa / post bill / thanh toán chọn ngày cũ</span>
            </label>
          </div>
          <footer class="px-5 py-3 bg-slate-50 border-t border-slate-200 flex justify-end gap-2.5">
            <button class="px-4 py-1.5 bg-slate-200 hover:bg-slate-300 text-slate-700 rounded-md font-bold text-xs border-none cursor-pointer" @click="createModal = false">Cancel</button>
            <button class="px-5 py-1.5 bg-[#72c6e6] hover:bg-[#5db3d4] text-white rounded-md font-bold text-xs border-none cursor-pointer shadow-xs" @click="saveRole">{{ editingRoleId ? 'Lưu' : 'Tạo' }}</button>
          </footer>
        </div>
      </div>

      <!-- Modal: Copy phân quyền -->
      <div v-if="copyModal" class="fixed inset-0 z-[100] bg-black/50 grid place-items-center p-4">
        <div class="bg-white w-[460px] rounded-lg shadow-2xl overflow-hidden border border-slate-200 animate-in">
          <header class="px-5 py-3 bg-[#72c6e6] text-white font-bold text-sm flex items-center justify-between">
            <span>Copy phân quyền</span>
            <button @click="copyModal = false" class="text-white hover:text-slate-100 bg-transparent border-none cursor-pointer text-lg font-light leading-none">✕</button>
          </header>
          <div class="p-5 space-y-3.5">
            <p class="text-slate-500 text-xs leading-relaxed">
              Sao chép toàn bộ ma trận quyền của <b class="text-slate-800">{{ selectedRole?.name }}</b> tại chi nhánh và ứng dụng đang chọn để tạo thành một vai trò mới.
            </p>
            <div>
              <label class="font-bold text-slate-700 text-xs block mb-1">Mã quyền mới *</label>
              <input v-model="copyForm.code" required class="w-full border border-slate-300 rounded-md p-2 text-xs font-semibold focus:outline-sky-500 bg-[#fffbeb]" placeholder="Ví dụ: FOM_COPY, FO_NIGHT..." />
            </div>
            <div>
              <label class="font-bold text-slate-700 text-xs block mb-1">Tên quyền mới *</label>
              <input v-model="copyForm.name" required class="w-full border border-slate-300 rounded-md p-2 text-xs font-semibold focus:outline-sky-500 bg-white" placeholder="Tên vai trò mới..." />
            </div>
            <div>
              <label class="font-bold text-slate-700 text-xs block mb-1">Mô tả</label>
              <textarea v-model="copyForm.description" rows="2" class="w-full border border-slate-300 rounded-md p-2 text-xs font-semibold focus:outline-sky-500 bg-white" placeholder="Mô tả..."></textarea>
            </div>
          </div>
          <footer class="px-5 py-3 bg-slate-50 border-t border-slate-200 flex justify-end gap-2.5">
            <button class="px-4 py-1.5 bg-slate-200 hover:bg-slate-300 text-slate-700 rounded-md font-bold text-xs border-none cursor-pointer" @click="copyModal = false">Cancel</button>
            <button class="px-5 py-1.5 bg-[#72c6e6] hover:bg-[#5db3d4] text-white rounded-md font-bold text-xs border-none cursor-pointer shadow-xs" @click="saveCopy">Tạo phân quyền</button>
          </footer>
        </div>
      </div>

      <PermissionScreensModal v-if="screensListModal" :application-code="applicationCode" @close="screensListModal = false" @changed="screenChanged" />
    </Teleport>
  </div>
</template>

<style scoped>
.animate-in {
  animation: modalFadeIn 0.2s ease-out forwards;
}
@keyframes modalFadeIn {
  from { opacity: 0; transform: scale(0.97); }
  to { opacity: 1; transform: scale(1); }
}
</style>
