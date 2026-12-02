<script setup>
// Dòng 476: ẩn hiện / sắp xếp cột bảng Dịch vụ, Thanh toán (màn Hóa đơn).
// modelValue = [{ key, visible }] theo thứ tự hiển thị; labels = { key: tên cột }.
import { onBeforeUnmount, ref } from 'vue'
import { ArrowDown, ArrowUp, Columns3 } from '@lucide/vue'
import { moveColumn } from '@/utils/checkout-column-filters'

const props = defineProps({
  modelValue: { type: Array, required: true },
  labels: { type: Object, required: true },
})
const emit = defineEmits(['update:modelValue', 'reset'])

const open = ref(false)
const position = ref({ top: 0, left: 0 })
const buttonRef = ref(null)
const panelRef = ref(null)

const handleOutside = (event) => {
  if (panelRef.value?.contains(event.target) || buttonRef.value?.contains(event.target)) return
  close()
}
const close = () => {
  open.value = false
  document.removeEventListener('mousedown', handleOutside)
}
const toggle = () => {
  if (open.value) return close()
  const rect = buttonRef.value.getBoundingClientRect()
  const width = 230
  position.value = { top: rect.bottom + 4, left: Math.max(8, Math.min(rect.right - width, window.innerWidth - width - 8)) }
  open.value = true
  document.addEventListener('mousedown', handleOutside)
}
const setVisible = (key, visible) => {
  // Luôn giữ ít nhất một cột đang hiện.
  if (!visible && props.modelValue.filter(item => item.visible).length <= 1) return
  emit('update:modelValue', props.modelValue.map(item => (item.key === key ? { ...item, visible } : item)))
}
const move = (key, offset) => emit('update:modelValue', moveColumn(props.modelValue, key, offset))
onBeforeUnmount(close)
</script>

<template>
  <span class="inline-flex">
    <button
      ref="buttonRef"
      type="button"
      title="Ẩn hiện / sắp xếp cột"
      class="inline-flex items-center gap-1 rounded border border-slate-300 bg-white px-1.5 py-0.5 text-[11px] font-semibold text-slate-600 hover:bg-slate-100"
      @click.stop="toggle"
    >
      <Columns3 class="h-3 w-3" />
      <span>Cột</span>
    </button>
    <Teleport to="body">
      <div
        v-if="open"
        ref="panelRef"
        class="fixed z-[80] w-[230px] rounded-md border border-gray-200 bg-white p-2 text-xs text-[#000000D9] shadow-xl"
        :style="{ top: `${position.top}px`, left: `${position.left}px` }"
        @click.stop
      >
        <div class="mb-1 px-1 font-semibold text-slate-700">Ẩn hiện / sắp xếp cột</div>
        <div class="max-h-72 overflow-y-auto">
          <div v-for="(item, index) in modelValue" :key="item.key" class="flex items-center gap-1.5 rounded px-1 py-0.5 hover:bg-slate-50">
            <label class="flex min-w-0 flex-1 cursor-pointer items-center gap-2 py-0.5">
              <input type="checkbox" class="rounded border-gray-300" :checked="item.visible" @change="setVisible(item.key, $event.target.checked)" />
              <span class="truncate">{{ labels[item.key] || item.key }}</span>
            </label>
            <button type="button" title="Lên" class="rounded p-0.5 text-slate-400 hover:bg-slate-200 hover:text-slate-700 disabled:opacity-30" :disabled="index === 0" @click="move(item.key, -1)"><ArrowUp class="h-3 w-3" /></button>
            <button type="button" title="Xuống" class="rounded p-0.5 text-slate-400 hover:bg-slate-200 hover:text-slate-700 disabled:opacity-30" :disabled="index === modelValue.length - 1" @click="move(item.key, 1)"><ArrowDown class="h-3 w-3" /></button>
          </div>
        </div>
        <div class="mt-2 flex justify-end gap-1.5 border-t border-gray-100 pt-2">
          <button type="button" class="rounded px-2 py-1 text-xs text-slate-600 hover:bg-slate-100" @click="emit('reset')">Mặc định</button>
          <button type="button" class="rounded bg-sky-600 px-2 py-1 text-xs font-semibold text-white hover:bg-sky-700" @click="close">Đóng</button>
        </div>
      </div>
    </Teleport>
  </span>
</template>
