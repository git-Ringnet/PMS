<script setup>
// Dòng 476/479: nút lọc nhanh trên đầu cột bảng Dịch vụ / Thanh toán (màn Hóa đơn).
// mode = 'list': chọn giá trị (modelValue là mảng); mode = 'search': ô tìm kiếm (modelValue là chuỗi).
import { computed, onBeforeUnmount, ref } from 'vue'
import { Filter, Search, X } from '@lucide/vue'

const props = defineProps({
  label: { type: String, required: true },
  mode: { type: String, default: 'list' },
  options: { type: Array, default: () => [] },
  modelValue: { type: [Array, String], default: () => [] },
})
const emit = defineEmits(['update:modelValue'])

const open = ref(false)
const position = ref({ top: 0, left: 0 })
const optionQuery = ref('')
const buttonRef = ref(null)
const panelRef = ref(null)

const isActive = computed(() => (props.mode === 'search'
  ? String(props.modelValue || '').trim() !== ''
  : Array.isArray(props.modelValue) && props.modelValue.length > 0))
const selected = computed(() => (Array.isArray(props.modelValue) ? props.modelValue : []))
const visibleOptions = computed(() => {
  const q = optionQuery.value.trim().toLowerCase()
  return q ? props.options.filter(option => String(option).toLowerCase().includes(q)) : props.options
})

const handleOutside = (event) => {
  if (panelRef.value?.contains(event.target) || buttonRef.value?.contains(event.target)) return
  close()
}
const close = () => {
  open.value = false
  document.removeEventListener('mousedown', handleOutside)
  window.removeEventListener('scroll', close, true)
}
const toggle = () => {
  if (open.value) return close()
  const rect = buttonRef.value.getBoundingClientRect()
  const width = 220
  position.value = { top: rect.bottom + 4, left: Math.max(8, Math.min(rect.left, window.innerWidth - width - 8)) }
  optionQuery.value = ''
  open.value = true
  document.addEventListener('mousedown', handleOutside)
  window.addEventListener('scroll', close, true)
}
const toggleOption = (option, checked) => {
  const next = checked ? [...new Set([...selected.value, option])] : selected.value.filter(value => value !== option)
  emit('update:modelValue', next)
}
const clear = () => emit('update:modelValue', props.mode === 'search' ? '' : [])
onBeforeUnmount(close)
</script>

<template>
  <span class="inline-flex items-center justify-center gap-1">
    <span>{{ label }}</span>
    <button
      ref="buttonRef"
      type="button"
      :title="mode === 'search' ? `Tìm kiếm ${label}` : `Lọc ${label}`"
      :class="['inline-flex h-4 w-4 items-center justify-center rounded transition-colors', isActive ? 'bg-sky-600 text-white' : 'text-slate-400 hover:bg-slate-200 hover:text-slate-700']"
      @click.stop="toggle"
    >
      <Search v-if="mode === 'search'" class="h-3 w-3" />
      <Filter v-else class="h-3 w-3" />
    </button>
    <Teleport to="body">
      <div
        v-if="open"
        ref="panelRef"
        class="fixed z-[80] w-[220px] rounded-md border border-gray-200 bg-white p-2 text-xs font-normal text-[#000000D9] shadow-xl"
        :style="{ top: `${position.top}px`, left: `${position.left}px` }"
        @click.stop
      >
        <template v-if="mode === 'search'">
          <div class="relative">
            <input
              :value="modelValue"
              type="text"
              :placeholder="`Nhập ${label.toLowerCase()} cần tìm...`"
              class="h-7 w-full rounded border border-gray-300 px-2 pr-6 text-xs outline-none focus:border-sky-500"
              @input="emit('update:modelValue', $event.target.value)"
              @keydown.enter="close"
              @keydown.esc="close"
            />
            <button v-if="isActive" type="button" title="Xóa" class="absolute right-1.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-red-500" @click="clear"><X class="h-3 w-3" /></button>
          </div>
        </template>
        <template v-else>
          <input
            v-if="options.length > 6"
            v-model="optionQuery"
            type="text"
            placeholder="Tìm giá trị..."
            class="mb-1.5 h-7 w-full rounded border border-gray-300 px-2 text-xs outline-none focus:border-sky-500"
          />
          <div class="max-h-56 overflow-y-auto">
            <label v-for="option in visibleOptions" :key="option" class="flex cursor-pointer items-center gap-2 rounded px-1.5 py-1 hover:bg-sky-50">
              <input type="checkbox" class="rounded border-gray-300" :checked="selected.includes(option)" @change="toggleOption(option, $event.target.checked)" />
              <span class="truncate">{{ option === '' ? '(Trống)' : option }}</span>
            </label>
            <div v-if="visibleOptions.length === 0" class="px-1.5 py-2 text-center text-gray-400">Không có giá trị</div>
          </div>
        </template>
        <div class="mt-2 flex justify-end gap-1.5 border-t border-gray-100 pt-2">
          <button type="button" class="rounded px-2 py-1 text-xs text-slate-600 hover:bg-slate-100 disabled:opacity-40" :disabled="!isActive" @click="clear">Bỏ lọc</button>
          <button type="button" class="rounded bg-sky-600 px-2 py-1 text-xs font-semibold text-white hover:bg-sky-700" @click="close">Đóng</button>
        </div>
      </div>
    </Teleport>
  </span>
</template>
