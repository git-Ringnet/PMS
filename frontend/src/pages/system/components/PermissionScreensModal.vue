<script setup>
// Task 574 (note 3/12): xem lại danh sách màn hình phân quyền.
// Phân quyền màn hình 08/12: chỉ đổi tên hiển thị và bật/tắt "Đang dùng" (ẩn khỏi bảng phân quyền thay cho xóa);
// chỉ màn hình do người dùng tự thêm trước đây mới xóa được.
import { computed, onMounted, onBeforeUnmount, ref } from 'vue'
import { fetchPermissionScreens, updatePermissionScreen, deletePermissionScreen } from '@/services/company-service'
import { useUiStore } from '@/stores/ui-store'
import { PERMISSION_MODULE_LABELS } from '@/utils/screen-permissions'

const props = defineProps({ applicationCode: { type: String, default: 'PMS' } })
const emit = defineEmits(['close', 'changed'])
const uiStore = useUiStore()

const screens = ref([])
const loading = ref(false)
const query = ref('')
const editing = ref(null)

const ACTION_LABELS = { view: 'Xem', add: 'Thêm', edit: 'Sửa', delete: 'Xóa' }
const filtered = computed(() => {
  const keyword = query.value.trim().toLowerCase()
  if (!keyword) return screens.value
  return screens.value.filter(item => `${item.screen_code} ${item.screen_name} ${item.module} ${item.path || ''}`.toLowerCase().includes(keyword))
})

async function load() {
  loading.value = true
  try {
    const response = await fetchPermissionScreens({ application_code: props.applicationCode })
    screens.value = response.data?.data || []
  } catch (error) {
    uiStore.showToast(error.response?.data?.message || 'Không thể tải danh sách màn hình', 'error')
  } finally { loading.value = false }
}

function startEdit(item) { editing.value = { screen_code: item.screen_code, screen_name: item.screen_name } }

const actionText = (item) => {
  const standard = item.actions.filter(action => ACTION_LABELS[action]).map(action => ACTION_LABELS[action]).join(', ')
  return item.features?.length ? `${standard} + ${item.features.length} chức năng` : standard
}

async function toggleVisible(item, visible) {
  try {
    await updatePermissionScreen(item.screen_code, { is_hidden: !visible })
    item.is_hidden = !visible
    emit('changed')
    uiStore.showToast(visible ? 'Đã hiện màn hình trong bảng phân quyền' : 'Đã ẩn màn hình khỏi bảng phân quyền', 'success')
  } catch (error) { uiStore.showToast(error.response?.data?.message || 'Không thể cập nhật màn hình', 'error') }
}

async function saveEdit() {
  if (!String(editing.value.screen_name || '').trim()) {
    uiStore.showToast('Vui lòng nhập Tên màn hình.', 'warning')
    return
  }
  try {
    await updatePermissionScreen(editing.value.screen_code, { screen_name: editing.value.screen_name })
    editing.value = null
    await load()
    emit('changed')
    uiStore.showToast('Đã cập nhật màn hình', 'success')
  } catch (error) { uiStore.showToast(error.response?.data?.message || 'Không thể cập nhật màn hình', 'error') }
}

async function removeScreen(item) {
  const first = await uiStore.confirm({ title: 'Xác nhận xóa', message: `Xóa màn hình "${item.screen_name}"?`, confirmText: 'Xóa', cancelText: 'Hủy' })
  if (!first) return
  try {
    await deletePermissionScreen(item.screen_code)
  } catch (error) {
    const data = error.response?.data
    if (error.response?.status === 422 && data?.role_count) {
      const again = await uiStore.confirm({ title: 'Màn hình đang được cấp quyền', message: data.message, confirmText: 'Vẫn xóa', cancelText: 'Hủy' })
      if (!again) return
      try { await deletePermissionScreen(item.screen_code, { force: 1 }) } catch (inner) {
        uiStore.showToast(inner.response?.data?.message || 'Không thể xóa màn hình', 'error'); return
      }
    } else {
      uiStore.showToast(data?.message || 'Không thể xóa màn hình', 'error'); return
    }
  }
  await load()
  emit('changed')
  uiStore.showToast('Đã xóa màn hình', 'success')
}

function onKey(event) { if (event.key === 'Escape') { if (editing.value) editing.value = null; else emit('close') } }
onMounted(() => { load(); window.addEventListener('keydown', onKey) })
onBeforeUnmount(() => window.removeEventListener('keydown', onKey))
</script>

<template>
  <div class="fixed inset-0 z-[100] bg-black/50 grid place-items-center p-4">
    <div class="bg-white w-full max-w-5xl h-[80vh] rounded-xl shadow-2xl flex flex-col overflow-hidden border border-slate-200" data-testid="permission-screens-modal">
      <header class="px-5 py-3 bg-[#72c6e6] text-white font-bold text-sm flex items-center justify-between">
        <span>Danh mục màn hình phân quyền</span>
        <button @click="emit('close')" class="text-white hover:text-slate-100 bg-transparent border-none cursor-pointer text-lg font-light leading-none">✕</button>
      </header>
      <div class="px-5 py-2 border-b border-slate-200 flex items-center gap-3">
        <input v-model="query" type="text" placeholder="Tìm màn hình..." class="w-72 border border-slate-300 rounded-md px-2 py-1.5 text-xs bg-white focus:outline-sky-500" />
        <span class="text-slate-500 text-xs">{{ filtered.length }} màn hình</span>
      </div>
      <div class="flex-1 overflow-auto">
        <div v-if="loading" class="p-10 text-center text-slate-400">Đang tải...</div>
        <table v-else class="w-full border-collapse text-xs">
          <thead class="sticky top-0 bg-slate-50">
            <tr class="text-slate-600 font-bold border-b border-slate-200">
              <th class="p-2.5 text-center w-20" title="Bỏ tích: ẩn màn hình khỏi bảng phân quyền (không mất dữ liệu, tích lại để hiện)">Đang dùng</th>
              <th class="p-2.5 text-left">Phân hệ</th>
              <th class="p-2.5 text-left">Tên màn hình</th>
              <th class="p-2.5 text-left">Quyền</th>
              <th class="p-2.5 text-center">Số vai trò đang dùng</th>
              <th class="p-2.5 text-center w-40">Thao tác</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-for="item in filtered" :key="item.screen_code" class="hover:bg-slate-50/80" :class="item.is_hidden ? 'text-slate-400' : ''" data-testid="permission-screen-row">
              <td class="p-2.5 text-center">
                <input type="checkbox" data-testid="permission-screen-visible" class="w-4 h-4 accent-sky-500 cursor-pointer" :checked="!item.is_hidden" @change="toggleVisible(item, $event.target.checked)" />
              </td>
              <td class="p-2.5 font-semibold" :title="PERMISSION_MODULE_LABELS[item.module] || item.module">{{ item.module }}</td>
              <td class="p-2.5">
                <span class="font-semibold" :class="item.is_hidden ? '' : 'text-slate-800'">{{ item.screen_name }}</span>
                <span v-if="item.is_hidden" class="ml-1 text-[10px] text-slate-400">(đang ẩn)</span>
                <span v-if="item.features?.length" class="block text-slate-500" :title="item.features.join(', ')">Chức năng: {{ item.features.join(', ') }}</span>
              </td>
              <td class="p-2.5">{{ actionText(item) }}</td>
              <td class="p-2.5 text-center">{{ item.role_count }}</td>
              <td class="p-2.5 text-center">
                <button class="px-3 py-1 mr-1 border border-slate-300 rounded-md bg-white hover:bg-slate-100 text-slate-700 font-semibold cursor-pointer" @click="startEdit(item)">Đổi tên</button>
                <button
                  v-if="item.is_custom"
                  class="px-3 py-1 border rounded-md font-semibold border-red-300 text-red-600 bg-white hover:bg-red-50 cursor-pointer"
                  title="Xóa màn hình tự thêm"
                  @click="removeScreen(item)"
                >Xóa</button>
              </td>
            </tr>
            <tr v-if="!filtered.length"><td colspan="6" class="p-8 text-center text-slate-400 italic">Không có màn hình nào</td></tr>
          </tbody>
        </table>
      </div>
    </div>

    <div v-if="editing" class="fixed inset-0 z-[110] bg-black/40 grid place-items-center p-4">
      <div class="bg-white w-[480px] rounded-xl shadow-2xl overflow-hidden border border-slate-200">
        <header class="px-5 py-3 bg-[#72c6e6] text-white font-bold text-sm flex items-center justify-between">
          <span>Đổi tên màn hình</span>
          <button @click="editing = null" class="text-white bg-transparent border-none cursor-pointer text-lg font-light leading-none">✕</button>
        </header>
        <div class="p-5 space-y-3 text-xs">
          <div>
            <label class="font-bold text-slate-700 block mb-1">Tên màn hình <span class="text-red-500">*</span></label>
            <input v-model="editing.screen_name" data-testid="edit-screen-name" class="w-full border rounded-md p-2 bg-[#FFF8DB] border-[#F1DD8A] focus:outline-sky-500" />
            <p class="mt-1.5 text-slate-500">Tên hiển thị trong bảng phân quyền. Mã kỹ thuật do hệ thống quản lý nên không cần nhập.</p>
          </div>
        </div>
        <footer class="px-5 py-3 bg-slate-50 border-t border-slate-200 flex justify-end gap-2.5">
          <button class="btn-pms-primary" data-testid="edit-screen-save" @click="saveEdit">Lưu</button>
        </footer>
      </div>
    </div>
  </div>
</template>
