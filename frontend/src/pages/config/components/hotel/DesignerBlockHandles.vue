<script setup>
import { computed } from 'vue'
import { blockResizeAxes } from '@/utils/report-designer-direct-edit'

const props = defineProps({ block: { type: Object, required: true } })
defineEmits(['resize', 'reset'])

const axes = computed(() => blockResizeAxes(props.block))
const titles = {
  e: 'Kéo để đổi độ rộng, nhấp đúp để về tự động',
  s: 'Kéo để đổi chiều cao',
  se: 'Kéo để đổi cỡ ảnh, nhấp đúp để về tự động'
}
</script>

<template>
  <span v-for="axis in axes" :key="axis" class="designer-handle" :class="`designer-handle-${axis}`" :title="titles[axis]"
    @mousedown.prevent.stop @pointerdown="$emit('resize', $event, axis)" @dblclick.stop="$emit('reset', axis)" @click.stop></span>
</template>

<style scoped>
.designer-handle {
  position: absolute;
  z-index: 15;
  border-radius: 4px;
  background: var(--pms-custom-theme, #006bdb);
  opacity: 0;
  touch-action: none;
  transition: opacity 0.12s;
}
/* Chỉ hiện của khối đang rê chuột, không hiện của khối con bên trong. */
:hover > .designer-handle { opacity: 0.45; }
.designer-handle:hover { opacity: 1; }
.designer-handle-e { top: 50%; right: -4px; width: 7px; height: 26px; transform: translateY(-50%); cursor: ew-resize; }
.designer-handle-s { left: 50%; bottom: -4px; width: 32px; height: 7px; transform: translateX(-50%); cursor: ns-resize; }
.designer-handle-se { right: -5px; bottom: -5px; width: 12px; height: 12px; cursor: nwse-resize; }
</style>
