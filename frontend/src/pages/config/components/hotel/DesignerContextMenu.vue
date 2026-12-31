<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue'

// items: [{ label, action, disabled, danger }] hoặc { separator: true }
const props = defineProps({
  x: { type: Number, required: true },
  y: { type: Number, required: true },
  items: { type: Array, required: true }
})
const emit = defineEmits(['close'])

const root = ref(null)
const position = ref({ left: `${props.x}px`, top: `${props.y}px` })

const run = item => {
  emit('close')
  item.action()
}
const onOutside = event => { if (!root.value?.contains(event.target)) emit('close') }
// Esc chỉ đóng menu, không đóng cả trình thiết kế.
const onKey = event => {
  if (event.key !== 'Escape') return
  event.preventDefault()
  event.stopImmediatePropagation()
  emit('close')
}

onMounted(async () => {
  window.addEventListener('pointerdown', onOutside, true)
  window.addEventListener('wheel', onOutside, true)
  window.addEventListener('keydown', onKey, true)
  await nextTick()
  const rect = root.value.getBoundingClientRect()
  position.value = {
    left: `${Math.max(4, Math.min(props.x, window.innerWidth - rect.width - 4))}px`,
    top: `${Math.max(4, Math.min(props.y, window.innerHeight - rect.height - 4))}px`
  }
})
onBeforeUnmount(() => {
  window.removeEventListener('pointerdown', onOutside, true)
  window.removeEventListener('wheel', onOutside, true)
  window.removeEventListener('keydown', onKey, true)
})
</script>

<template>
  <Teleport to="body">
    <div ref="root" class="fixed w-56 rounded-lg border border-slate-200 bg-white p-1 text-xs shadow-xl" style="z-index: 9999" :style="position" @contextmenu.prevent>
      <template v-for="(item, index) in items" :key="index">
        <div v-if="item.separator" class="my-1 border-t border-slate-100"></div>
        <button v-else type="button" :disabled="item.disabled" @click="run(item)"
          class="block w-full rounded border-none bg-transparent px-3 py-1.5 text-left text-xs cursor-pointer disabled:cursor-not-allowed disabled:opacity-40"
          :class="item.danger ? 'text-red-600 hover:bg-red-50' : 'text-[#000000D9] hover:bg-sky-50'">{{ item.label }}</button>
      </template>
    </div>
  </Teleport>
</template>
