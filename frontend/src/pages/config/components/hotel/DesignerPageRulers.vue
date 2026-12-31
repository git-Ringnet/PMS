<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { PX_PER_MM, pageEndPositions, rulerTicks } from '@/utils/report-designer-page'

const props = defineProps({
  page: { type: Object, required: true }, // { widthMm, heightMm }
  margins: { type: Object, required: true }, // { top, bottom, left, right } (mm)
  zoom: { type: Number, required: true },
  canvas: { type: Object, default: null },
  showRulers: { type: Boolean, default: true },
  showPageEnds: { type: Boolean, default: false }
})
defineEmits(['drag-margin'])

const canvasHeight = ref(0)
let observer = null
watch(() => props.canvas, element => {
  observer?.disconnect()
  if (!element) return
  observer = new ResizeObserver(() => { canvasHeight.value = element.offsetHeight })
  observer.observe(element)
}, { immediate: true })
onBeforeUnmount(() => observer?.disconnect())

const scale = computed(() => PX_PER_MM * props.zoom)
const width = computed(() => props.page.widthMm * scale.value)
const heightMm = computed(() => Math.max(props.page.heightMm, canvasHeight.value / PX_PER_MM))
const height = computed(() => heightMm.value * scale.value)
const topTicks = computed(() => rulerTicks(props.page.widthMm, props.zoom))
const leftTicks = computed(() => rulerTicks(heightMm.value, props.zoom))
const pageEnds = computed(() => pageEndPositions(heightMm.value, props.page.heightMm, props.margins.top, props.margins.bottom))
const bottomEdge = computed(() => (props.page.heightMm - props.margins.bottom) * scale.value)
</script>

<template>
  <template v-if="showRulers">
    <!-- Thước ngang bám mép trên khi cuộn trang dài -->
    <div class="designer-ruler-sticky">
      <div class="designer-ruler" data-no-translate :style="{ left: 0, top: '-20px', width: `${width}px`, height: '18px' }">
        <svg :width="width" height="18" class="block">
          <rect x="0" y="0" :width="margins.left * scale" height="18" class="ruler-margin" />
          <rect :x="width - margins.right * scale" y="0" :width="margins.right * scale" height="18" class="ruler-margin" />
          <template v-for="tick in topTicks" :key="tick.mm">
            <line :x1="tick.mm * scale" :x2="tick.mm * scale" :y1="18 - tick.size" y2="18" class="ruler-tick" />
            <text v-if="tick.label" :x="tick.mm * scale" y="8" text-anchor="middle" class="ruler-label">{{ tick.label }}</text>
          </template>
        </svg>
        <span class="ruler-handle ruler-handle-x" data-margin="left" title="Kéo để đổi lề trái" :style="{ left: `${margins.left * scale}px` }" @pointerdown="$emit('drag-margin', $event, 'left')"></span>
        <span class="ruler-handle ruler-handle-x" data-margin="right" title="Kéo để đổi lề phải" :style="{ left: `${width - margins.right * scale}px` }" @pointerdown="$emit('drag-margin', $event, 'right')"></span>
      </div>
    </div>
    <div class="designer-ruler" data-no-translate :style="{ left: '-20px', top: 0, width: '18px', height: `${height}px` }">
      <svg width="18" :height="height" class="block">
        <rect x="0" y="0" width="18" :height="margins.top * scale" class="ruler-margin" />
        <rect x="0" :y="bottomEdge" width="18" :height="margins.bottom * scale" class="ruler-margin" />
        <template v-for="tick in leftTicks" :key="tick.mm">
          <line :x1="18 - tick.size" x2="18" :y1="tick.mm * scale" :y2="tick.mm * scale" class="ruler-tick" />
          <text v-if="tick.label" :transform="`translate(8 ${tick.mm * scale}) rotate(-90)`" text-anchor="middle" class="ruler-label">{{ tick.label }}</text>
        </template>
      </svg>
      <span class="ruler-handle ruler-handle-y" data-margin="top" title="Kéo để đổi lề trên" :style="{ top: `${margins.top * scale}px` }" @pointerdown="$emit('drag-margin', $event, 'top')"></span>
      <span class="ruler-handle ruler-handle-y" data-margin="bottom" title="Kéo để đổi lề dưới" :style="{ top: `${bottomEdge}px` }" @pointerdown="$emit('drag-margin', $event, 'bottom')"></span>
    </div>
    <!-- Đường lề mờ trên trang -->
    <div class="page-guide border-l" :style="{ left: `${margins.left * scale}px`, top: 0, height: `${height}px` }"></div>
    <div class="page-guide border-l" :style="{ left: `${width - margins.right * scale}px`, top: 0, height: `${height}px` }"></div>
    <div class="page-guide border-t" :style="{ top: `${margins.top * scale}px`, left: 0, width: `${width}px` }"></div>
    <div v-if="!pageEnds.length" class="page-guide border-t" :style="{ top: `${bottomEdge}px`, left: 0, width: `${width}px` }"></div>
  </template>
  <template v-if="showPageEnds">
    <div v-for="(end, index) in pageEnds" :key="index" class="page-end" :style="{ top: `${end * scale}px`, width: `${width}px` }">
      <span>{{ `Hết trang ${index + 1}` }}</span>
    </div>
  </template>
</template>

<style scoped>
.designer-ruler-sticky { position: sticky; top: -4px; z-index: 20; height: 0; } /* khung cuộn có đệm 24px */
.designer-ruler { position: absolute; background: #fff; border: 1px solid #cbd5e1; box-sizing: content-box; user-select: none; }
.ruler-margin { fill: #e2e8f0; }
.ruler-tick { stroke: #94a3b8; stroke-width: 1; }
.ruler-label { fill: #475569; font-size: 9px; }
.ruler-handle { position: absolute; z-index: 1; background: var(--pms-custom-theme, #006bdb); border-radius: 3px; touch-action: none; }
.ruler-handle::after { content: ''; position: absolute; inset: -3px; }
.ruler-handle:hover { box-shadow: 0 0 0 2px rgb(0 107 219 / 25%); }
.ruler-handle-x { top: 1px; bottom: 1px; width: 5px; transform: translateX(-50%); cursor: ew-resize; }
.ruler-handle-y { left: 1px; right: 1px; height: 5px; transform: translateY(-50%); cursor: ns-resize; }
.page-guide { position: absolute; z-index: 5; pointer-events: none; border-color: rgb(0 107 219 / 30%); border-style: dashed; border-width: 0; }
.page-guide.border-l { border-left-width: 1px; }
.page-guide.border-t { border-top-width: 1px; }
.page-end { position: absolute; left: 0; z-index: 6; pointer-events: none; border-top: 2px dashed #f43f5e; }
.page-end span { position: absolute; right: 4px; top: 2px; padding: 1px 6px; border-radius: 4px; background: #f43f5e; color: #fff; font-size: 12px; font-weight: 600; }
</style>
