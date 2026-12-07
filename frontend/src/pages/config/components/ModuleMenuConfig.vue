<script setup>
// Task 575 (note 3/12): cấu hình menu cho các module - mở thêm màn hình sang module khác, chọn đầy đủ hoặc chỉ xem.
import { computed, onMounted, ref } from 'vue'
import { fetchModuleMenuItems, createModuleMenuItem, updateModuleMenuItem, deleteModuleMenuItem } from '@/services/company-service'
import { useUiStore } from '@/stores/ui-store'
import { useAuthStore } from '@/stores/auth-store'
import { MODULE_MENU_MODULES, MODULE_MENU_SCREENS } from '@/utils/module-menu'

const uiStore = useUiStore()
const authStore = useAuthStore()
const items = ref([])
const loading = ref(false)
const form = ref({ module_route: '/housekeeping', tab: 'available', label: '', access_mode: 'view_only' })

const moduleLabel = (route) => MODULE_MENU_MODULES.find(item => item.route === route)?.label || route
const screenLabel = (tab) => MODULE_MENU_SCREENS[tab]?.label || tab
const MODES = [{ value: 'view_only', label: 'Chỉ xem' }, { value: 'full', label: 'Đầy đủ' }]
const screenOptions = computed(() => Object.entries(MODULE_MENU_SCREENS).map(([value, item]) => ({ value, label: item.label })))
const grouped = computed(() => MODULE_MENU_MODULES
  .map(module => ({ ...module, rows: items.value.filter(item => item.module_route === module.route) }))
  .filter(group => group.rows.length))

async function load() {
  loading.value = true
  try {
    const response = await fetchModuleMenuItems({ all: 1 })
    items.value = response.data?.data || []
  } catch (error) {
    uiStore.showToast(error.response?.data?.message || 'Không thể tải cấu hình menu', 'error')
  } finally { loading.value = false }
}

// Sau mỗi thay đổi tải lại cấu hình dùng cho menu của chính người đang thao tác
async function refreshAll() {
  await load()
  await authStore.loadModuleMenu()
}

async function addItem() {
  try {
    await createModuleMenuItem({ ...form.value, label: form.value.label || null })
    form.value.label = ''
    await refreshAll()
    uiStore.showToast('Đã thêm màn hình vào module', 'success')
  } catch (error) {
    const errors = error.response?.data?.errors
    uiStore.showToast(errors ? Object.values(errors).flat()[0] : (error.response?.data?.message || 'Không thể thêm màn hình'), 'error')
  }
}

async function patch(item, data) {
  try {
    await updateModuleMenuItem(item.id, data)
    await refreshAll()
  } catch (error) { uiStore.showToast(error.response?.data?.message || 'Không thể cập nhật', 'error') }
}

async function remove(item) {
  const ok = await uiStore.confirm({
    title: 'Xác nhận xóa', message: `Gỡ màn hình "${item.label || screenLabel(item.tab)}" khỏi module ${moduleLabel(item.module_route)}?`, confirmText: 'Xóa', cancelText: 'Hủy',
  })
  if (!ok) return
  try {
    await deleteModuleMenuItem(item.id)
    await refreshAll()
    uiStore.showToast('Đã gỡ màn hình khỏi module', 'success')
  } catch (error) { uiStore.showToast(error.response?.data?.message || 'Không thể xóa', 'error') }
}

onMounted(load)
</script>

<template>
  <div class="p-4 text-xs text-[#000000D9] space-y-4 overflow-auto" data-testid="module-menu-config">
    <p class="m-0 text-slate-600">
      Mở thêm màn hình cho một module (ví dụ mở Phòng trống ở Buồng phòng). Chế độ "Chỉ xem": xem được dữ liệu nhưng mọi thao tác thay đổi dữ liệu từ màn hình đó đều bị chặn ở máy chủ.
      Người dùng cần có quyền Xem của màn hình đó (Vai trò &amp; Phân quyền) mới thấy mục menu.
    </p>

    <div class="flex flex-wrap items-end gap-3 p-3 border border-slate-200 rounded-lg bg-slate-50">
      <div>
        <label class="font-semibold block mb-1">Module</label>
        <select v-model="form.module_route" data-testid="mm-module" class="border border-slate-300 rounded-md p-1.5 bg-white min-w-36">
          <option v-for="module in MODULE_MENU_MODULES" :key="module.route" :value="module.route">{{ module.label }}</option>
        </select>
      </div>
      <div>
        <label class="font-semibold block mb-1">Màn hình</label>
        <select v-model="form.tab" data-testid="mm-screen" class="border border-slate-300 rounded-md p-1.5 bg-white min-w-44">
          <option v-for="screen in screenOptions" :key="screen.value" :value="screen.value">{{ screen.label }}</option>
        </select>
      </div>
      <div>
        <label class="font-semibold block mb-1">Tên hiển thị (tùy chọn)</label>
        <input v-model="form.label" class="border border-slate-300 rounded-md p-1.5 bg-white w-48" placeholder="Mặc định theo màn hình" />
      </div>
      <div>
        <label class="font-semibold block mb-1">Chế độ</label>
        <select v-model="form.access_mode" data-testid="mm-mode" class="border border-slate-300 rounded-md p-1.5 bg-white min-w-28">
          <option v-for="mode in MODES" :key="mode.value" :value="mode.value">{{ mode.label }}</option>
        </select>
      </div>
      <button class="btn-pms-primary" data-testid="mm-add" @click="addItem">Thêm</button>
    </div>

    <div v-if="loading" class="text-slate-400">Đang tải...</div>
    <div v-else-if="!grouped.length" class="p-8 text-center text-slate-400 italic border border-dashed border-slate-300 rounded-lg">Chưa có cấu hình nào. Mỗi module vẫn dùng menu mặc định.</div>

    <section v-for="group in grouped" :key="group.route" class="border border-slate-200 rounded-lg overflow-hidden bg-white">
      <div class="px-3 py-2 bg-slate-100 font-bold uppercase tracking-wide">{{ group.label }}</div>
      <table class="w-full border-collapse">
        <thead>
          <tr class="bg-slate-50 text-slate-600 font-bold border-b border-slate-200">
            <th class="p-2.5 text-left">Màn hình</th>
            <th class="p-2.5 text-left">Tên hiển thị</th>
            <th class="p-2.5 text-left w-40">Chế độ</th>
            <th class="p-2.5 text-center w-24">Đang bật</th>
            <th class="p-2.5 text-center w-24">Thao tác</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <tr v-for="item in group.rows" :key="item.id" data-testid="mm-row">
            <td class="p-2.5 font-semibold">{{ screenLabel(item.tab) }}</td>
            <td class="p-2.5">{{ item.label || '—' }}</td>
            <td class="p-2.5">
              <select :value="item.access_mode" class="border border-slate-300 rounded-md p-1 bg-white" @change="patch(item, { access_mode: $event.target.value })">
                <option v-for="mode in MODES" :key="mode.value" :value="mode.value">{{ mode.label }}</option>
              </select>
            </td>
            <td class="p-2.5 text-center">
              <input type="checkbox" class="w-4 h-4 accent-sky-500 cursor-pointer" :checked="item.is_active" @change="patch(item, { is_active: $event.target.checked })" />
            </td>
            <td class="p-2.5 text-center">
              <button class="px-3 py-1 border border-red-300 text-red-600 bg-white hover:bg-red-50 rounded-md font-semibold cursor-pointer" @click="remove(item)">Xóa</button>
            </td>
          </tr>
        </tbody>
      </table>
    </section>
  </div>
</template>
