<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'

// Chọn nhiều giá trị, v-model là chuỗi phân tách bằng dấu phẩy ("arrival,inhouse"); rỗng = tất cả.
const props = defineProps({
  modelValue: { type: String, default: '' },
  options: { type: Array, default: () => [] },
  placeholder: { type: String, default: 'Tất cả' }
})
const emit = defineEmits(['update:modelValue'])

const open = ref(false)
const root = ref(null)
const selected = computed(() => String(props.modelValue || '').split(',').filter(Boolean))
const items = computed(() => props.options.filter(o => o.value !== ''))
const summary = computed(() => {
  if (!selected.value.length) return props.placeholder
  return items.value.filter(o => selected.value.includes(o.value)).map(o => o.shortLabel || o.label).join(', ')
})

function toggle(value) {
  const next = selected.value.includes(value) ? selected.value.filter(v => v !== value) : [...selected.value, value]
  emit('update:modelValue', items.value.filter(o => next.includes(o.value)).map(o => o.value).join(','))
}
function onDocClick(event) {
  if (root.value && !root.value.contains(event.target)) open.value = false
}
onMounted(() => document.addEventListener('mousedown', onDocClick))
onBeforeUnmount(() => document.removeEventListener('mousedown', onDocClick))
</script>

<template>
  <div ref="root" class="mcs">
    <button type="button" class="mcs-btn" :title="summary" @click="open = !open">
      <span class="mcs-text" :class="{ placeholder: !selected.length }">{{ summary }}</span>
      <span class="mcs-caret">▾</span>
    </button>
    <div v-if="open" class="mcs-menu">
      <label v-for="opt in items" :key="opt.value" class="mcs-item">
        <input type="checkbox" :checked="selected.includes(opt.value)" @change="toggle(opt.value)">
        <span>{{ opt.label }}</span>
      </label>
      <button v-if="selected.length" type="button" class="mcs-clear" @click="emit('update:modelValue', '')">Bỏ chọn</button>
    </div>
  </div>
</template>

<style scoped>
.mcs { position: relative; width: 100%; }
.mcs-btn { width: 100%; display: flex; align-items: center; justify-content: space-between; gap: 6px; height: 30px; padding: 0 10px; border: 1px solid #d1d5db; border-radius: 6px; background: #fff; font-size: 13px; cursor: pointer; text-align: left; }
.mcs-text { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: #111827; }
.mcs-text.placeholder { color: #6b7280; }
.mcs-menu { position: absolute; z-index: 50; top: calc(100% + 4px); left: 0; min-width: 100%; width: max-content; max-width: 320px; background: #fff; border: 1px solid #d1d5db; border-radius: 6px; box-shadow: 0 6px 18px rgba(0, 0, 0, .12); padding: 4px; }
.mcs-item { display: flex; align-items: center; gap: 8px; padding: 6px 8px; font-size: 13px; cursor: pointer; border-radius: 4px; }
.mcs-item:hover { background: #f3f4f6; }
.mcs-clear { width: 100%; margin-top: 2px; padding: 6px; border: 0; border-top: 1px solid #e5e7eb; background: transparent; font-size: 12px; color: #2563eb; cursor: pointer; }
</style>
