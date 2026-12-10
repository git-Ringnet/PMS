<script setup>
// Phân quyền màn hình 08/12 (góp ý lần 3): "+ Thêm màn hình" cạnh từng phân hệ. Chọn màn hình có sẵn trong danh sách
// (không gõ đường dẫn như hệ thống cũ) -> có dòng quyền riêng trong phân hệ và hiện lên menu của phân hệ.
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { createModuleScreen } from '@/services/company-service'
import { useUiStore } from '@/stores/ui-store'
import { BORROWABLE_SCREENS } from '@/utils/menu-screens.js'

const props = defineProps({ section: { type: Object, required: true } })
const emit = defineEmits(['close', 'changed'])
const uiStore = useUiStore()

const options = computed(() => (props.section.borrowable || []).map(tab => ({ tab, label: BORROWABLE_SCREENS[tab]?.[0] || tab })))
const tab = ref(options.value[0]?.tab || '')
const label = ref(options.value[0]?.label || '')
const accessMode = ref('full')
const saving = ref(false)

function choose(value) {
  tab.value = value
  label.value = options.value.find(item => item.tab === value)?.label || ''
}

async function save() {
  if (!tab.value) {
    uiStore.showToast('Vui lòng chọn màn hình.', 'warning')
    return
  }
  saving.value = true
  try {
    await createModuleScreen({ module_route: props.section.route, tab: tab.value, label: label.value, access_mode: accessMode.value })
    uiStore.showToast(`Đã thêm "${label.value}" vào ${props.section.label}. Tích quyền cho vai trò rồi bấm Lưu.`, 'success')
    emit('changed')
    emit('close')
  } catch (error) {
    uiStore.showToast(error.response?.data?.message || 'Không thể thêm màn hình', 'error')
  } finally {
    saving.value = false
  }
}

const onKey = (event) => { if (event.key === 'Escape') emit('close') }
onMounted(() => window.addEventListener('keydown', onKey))
onBeforeUnmount(() => window.removeEventListener('keydown', onKey))
</script>

<template>
  <div class="fixed inset-0 z-[100] bg-black/50 grid place-items-center p-4" data-testid="add-module-screen-modal">
    <div class="bg-white w-[420px] rounded-xl shadow-2xl overflow-hidden border border-slate-200 text-xs">
      <header class="px-4 py-3 text-white font-semibold flex items-center justify-between" :style="{ background: 'var(--pms-custom-theme, #006bdb)' }">
        <span>Thêm màn hình – {{ section.label }}</span>
        <button class="text-white bg-transparent border-none cursor-pointer text-lg leading-none" @click="emit('close')">✕</button>
      </header>
      <div class="p-4 space-y-3">
        <p v-if="!options.length" class="text-slate-500">Phân hệ này đã có đủ các màn hình có thể thêm.</p>
        <template v-else>
          <div>
            <label class="font-semibold text-[#000000D9] block mb-1">Màn hình <span class="text-red-500">*</span></label>
            <select
              :value="tab"
              data-testid="add-module-screen-select"
              class="w-full h-8 border border-[#F1DD8A] bg-[#FFF8DB] rounded-md px-2 text-xs text-[#000000D9]"
              @change="choose($event.target.value)"
            >
              <option v-for="item in options" :key="item.tab" :value="item.tab">{{ item.label }}</option>
            </select>
          </div>
          <div>
            <label class="font-semibold text-[#000000D9] block mb-1">Tên hiển thị trên menu</label>
            <input v-model="label" data-testid="add-module-screen-label" class="w-full h-8 border border-slate-300 rounded-md px-2 text-xs text-[#000000D9]" />
          </div>
          <div>
            <label class="font-semibold text-[#000000D9] block mb-1">Chế độ</label>
            <select v-model="accessMode" data-testid="add-module-screen-mode" class="w-full h-8 border border-slate-300 rounded-md px-2 text-xs text-[#000000D9] bg-white">
              <option value="full">Đầy đủ</option>
              <option value="view_only">Chỉ xem (chặn mọi thao tác thay đổi dữ liệu)</option>
            </select>
          </div>
          <p class="text-slate-500">Màn hình hiện lên menu {{ section.label }} và có dòng quyền riêng (chưa cấp cho vai trò nào).</p>
        </template>
      </div>
      <footer class="px-4 py-3 bg-slate-50 border-t border-slate-200 flex justify-end">
        <button class="btn-pms-primary h-8 px-4" data-testid="add-module-screen-save" :disabled="saving || !options.length" @click="save">Lưu</button>
      </footer>
    </div>
  </div>
</template>
