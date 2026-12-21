<script setup>
// Task 571 (note 03/12): ô chọn cho gõ để tìm trong danh sách (thay cho <select> thường).
// options: [{ value, label }]. Danh sách hiện nổi (Teleport) để không bị cắt trong bảng có thanh cuộn.
import { ref, computed, watch, nextTick, onBeforeUnmount } from 'vue'
import { filterSearchOptions, searchOptionLabel } from '@/utils/search-select'

const props = defineProps({
  modelValue: { type: [String, Number], default: '' },
  options: { type: Array, default: () => [] },
  placeholder: { type: String, default: '-- Chọn --' },
  disabled: { type: Boolean, default: false },
  // Task 638: kiểu ô của form (cao 34px, bo 8px); required = nền vàng nhạt; emptyValue = giá trị khi bấm xóa nhanh.
  variant: { type: String, default: 'table' },
  required: { type: Boolean, default: false },
  emptyValue: { type: [String, Number], default: '' },
})
const emit = defineEmits(['update:modelValue', 'change'])

const inputRef = ref(null)
const listRef = ref(null)
const open = ref(false)
const query = ref('')
const activeIndex = ref(0)
const listStyle = ref({})

const selectedLabel = computed(() => searchOptionLabel(props.options, props.modelValue))
const filtered = computed(() => filterSearchOptions(props.options, query.value))
const inputText = computed(() => (open.value ? query.value : selectedLabel.value))

function place() {
  const el = inputRef.value
  if (!el) return
  const r = el.getBoundingClientRect()
  const below = window.innerHeight - r.bottom
  const height = 240
  const top = below < height && r.top > below ? Math.max(4, r.top - height - 2) : r.bottom + 2
  listStyle.value = { left: `${r.left}px`, top: `${top}px`, minWidth: `${Math.max(r.width, 220)}px` }
}

function openList() {
  if (props.disabled || open.value) return
  query.value = ''
  activeIndex.value = Math.max(0, filtered.value.findIndex(o => String(o.value) === String(props.modelValue)))
  open.value = true
  place()
  window.addEventListener('scroll', onViewportChange, true)
  window.addEventListener('resize', onViewportChange)
  document.addEventListener('mousedown', onOutside, true)
  nextTick(scrollActiveIntoView)
}
function closeList() {
  if (!open.value) return
  open.value = false
  query.value = ''
  window.removeEventListener('scroll', onViewportChange, true)
  window.removeEventListener('resize', onViewportChange)
  document.removeEventListener('mousedown', onOutside, true)
}
function onViewportChange(event) {
  if (listRef.value && event?.target instanceof Node && listRef.value.contains(event.target)) return
  place()
}
function onOutside(event) {
  if (inputRef.value?.contains(event.target) || listRef.value?.contains(event.target)) return
  closeList()
}
function choose(option) {
  const value = option ? option.value : props.emptyValue
  if (String(value ?? '') !== String(props.modelValue ?? '')) {
    emit('update:modelValue', value)
    emit('change', value)
  }
  closeList()
}
function onInput(event) {
  if (!open.value) openList()
  query.value = event.target.value
  activeIndex.value = 0
}
function scrollActiveIntoView() {
  listRef.value?.querySelector('[data-active="true"]')?.scrollIntoView({ block: 'nearest' })
}
function onKeydown(event) {
  if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
    event.preventDefault()
    if (!open.value) { openList(); return }
    const max = filtered.value.length - 1
    activeIndex.value = event.key === 'ArrowDown' ? Math.min(max, activeIndex.value + 1) : Math.max(0, activeIndex.value - 1)
    nextTick(scrollActiveIntoView)
  } else if (event.key === 'Enter') {
    if (!open.value) return
    event.preventDefault()
    if (filtered.value[activeIndex.value]) choose(filtered.value[activeIndex.value])
  } else if (event.key === 'Escape') {
    if (open.value) { event.stopPropagation(); closeList() }
  } else if (event.key === 'Tab') {
    closeList()
  }
}

watch(() => props.disabled, (value) => { if (value) closeList() })
onBeforeUnmount(closeList)
</script>

<template>
  <div class="relative flex items-center w-full">
    <input
      ref="inputRef"
      type="text"
      class="table-input search-select-input"
      :class="[modelValue ? 'has-clear' : '', variant === 'form' ? 'is-form' : '', required ? 'is-required' : '']"
      :value="inputText"
      :placeholder="open ? 'Gõ để tìm...' : placeholder"
      :disabled="disabled"
      :title="selectedLabel"
      autocomplete="off"
      @focus="openList"
      @click="openList"
      @input="onInput"
      @keydown="onKeydown"
    />
    <button v-if="modelValue && !disabled" type="button" @mousedown.prevent @click.stop="choose(null)"
      class="absolute right-4 text-slate-400 hover:text-slate-600 cursor-pointer p-0.5 border-none bg-transparent z-10 flex items-center justify-center w-4 h-4" title="Xóa nhanh">
      <i class="fa-solid fa-xmark text-[10px]"></i>
    </button>
    <i class="fa-solid fa-chevron-down absolute right-1.5 text-[9px] text-slate-400 pointer-events-none"></i>
    <Teleport to="body">
      <div v-if="open" ref="listRef" data-testid="search-select-list"
        class="fixed z-[10000] max-h-60 overflow-auto rounded-md border border-slate-200 bg-white py-1 shadow-lg text-xs text-[#000000D9]"
        :style="listStyle">
        <div v-if="filtered.length === 0" class="px-3 py-1.5 text-[#A8B0BF]">Không tìm thấy</div>
        <div
          v-for="(option, index) in filtered"
          :key="option.value"
          :data-active="index === activeIndex"
          class="px-3 py-1.5 cursor-pointer whitespace-nowrap"
          :class="[index === activeIndex ? 'bg-sky-50 text-sky-700' : 'hover:bg-slate-50', String(option.value) === String(modelValue) ? 'font-semibold' : '']"
          @mousedown.prevent
          @mouseenter="activeIndex = index"
          @click="choose(option)"
        >{{ option.label }}</div>
      </div>
    </Teleport>
  </div>
</template>

<style scoped>
.search-select-input {
  width: 100%;
  border: 1px solid #cbd5e1;
  border-radius: 4px;
  padding: 2px 20px 2px 6px;
  font-size: 12px;
  background-color: #ffffff;
  color: #1e293b;
  min-height: 25px;
  height: 25px;
  box-sizing: border-box;
  cursor: text;
}
.search-select-input:focus { outline: none; border-color: #2F6FED; box-shadow: 0 0 0 2px rgba(47, 111, 237, 0.15); }
.search-select-input.has-clear { padding-right: 36px; }
.search-select-input.is-form { height: 34px; min-height: 34px; border-radius: 8px; padding-left: 10px; }
.search-select-input.is-form::placeholder { color: #A8B0BF; }
.search-select-input.is-required { background-color: #FFF8DB; border-color: #F1DD8A; }
.search-select-input.is-required:focus { border-color: #eab308; box-shadow: 0 0 0 2px rgba(251, 191, 36, 0.25); }
.search-select-input:disabled { background-color: #f1f5f9; cursor: not-allowed; }
</style>
