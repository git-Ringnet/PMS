<script setup>
import { computed, nextTick, ref, watch } from 'vue'
import { PX_PER_MM } from '@/utils/report-designer-page'
import { clampFrame, freeHeight, freeImageHeight, freeItems, hitsOther, snapFrame } from '@/utils/report-designer-free-layout'

const props = defineProps({
  block: { type: Object, required: true },
  selectedId: { type: [String, Number], default: null },
  printView: { type: Boolean, default: false },
  startDrag: { type: Function, required: true },
  // Hàm hiển thị sẵn có của trình thiết kế (kiểu chữ, dữ liệu mẫu, logo)
  render: { type: Object, required: true }
})
const emit = defineEmits(['select', 'commit', 'input', 'add', 'pick-image', 'edit-focus'])

const root = ref(null)
const draft = ref(null) // { id, frame, bad } trong lúc kéo; thả chuột mới ghi vào mẫu
const guides = ref({ x: null, y: null })
const draftHeight = ref(null)
const editingId = ref(null)
const editingHtml = ref('')

const items = computed(() => freeItems(props.block))
const frameOf = item => (draft.value?.id === item.id ? draft.value.frame : clampFrame(item.frame))
const height = computed(() => draftHeight.value ?? freeHeight(props.block, items.value.map(frameOf)))
const active = computed(() => props.selectedId === props.block.id || items.value.some(item => item.id === props.selectedId))

watch(() => props.selectedId, id => { if (id !== editingId.value) editingId.value = null })

// Tỉ lệ thu phóng của trang: tọa độ chuột -> tọa độ trong khung.
const metrics = () => {
  const rect = root.value.getBoundingClientRect()
  return { width: rect.width || 1, scale: rect.width / (root.value.offsetWidth || 1) || 1 }
}
const millimetres = px => Math.round((px / PX_PER_MM) * 10) / 10

const startItemDrag = (event, item, edges) => {
  if (event.button !== 0 || editingId.value === item.id) return
  // Kéo chặn việc chuyển con trỏ nên phải tự kết thúc ô chữ đang sửa.
  if (editingId.value !== null) document.activeElement?.blur()
  emit('select', item)
  if (item.locked || props.block.locked) return
  const start = clampFrame(item.frame)
  const others = items.value.filter(other => other.id !== item.id).map(other => clampFrame(other.frame))
  const { width, scale } = metrics()
  props.startDrag(event, {
    cursor: edges === 'move' ? 'move' : edges === 'e' ? 'ew-resize' : edges === 's' ? 'ns-resize' : 'nwse-resize',
    onMove(dx, dy) {
      const px = (dx / width) * 100
      const py = dy / scale
      const wanted = { ...start }
      if (edges === 'move') {
        wanted.x += px
        wanted.y += py
      } else {
        if (edges.includes('e')) wanted.w = Math.min(100 - start.x, start.w + px)
        if (edges.includes('s')) wanted.h += py
      }
      const snapped = snapFrame(wanted, others, { edges, toleranceX: (5 / width) * 100, toleranceY: 5 / scale, height: Number(props.block.height) || 0 })
      guides.value = snapped.guides
      draft.value = { id: item.id, frame: snapped.frame, bad: hitsOther(snapped.frame, others) }
      const full = root.value.offsetWidth
      const { x, y, w, h } = snapped.frame
      const text = edges === 'move'
        ? `${millimetres((x / 100) * full)} × ${millimetres(y)} mm`
        : `${millimetres((w / 100) * full)} × ${millimetres(h)} mm`
      return { text, warning: draft.value.bad ? 'overlap' : '' }
    },
    onReset() {
      const result = draft.value
      draft.value = null
      guides.value = { x: null, y: null }
      return result
    },
    onDrop(result) {
      // Đè lên phần khác thì trả về chỗ cũ, vì khi in hai phần không thể chồng nhau.
      if (!result || result.bad) return
      item.frame = result.frame
      props.block.height = freeHeight(props.block)
      emit('commit')
    }
  })
}

const startHeightDrag = event => {
  const start = height.value
  const lowest = Math.max(20, ...items.value.map(item => frameOf(item).y + frameOf(item).h))
  const { scale } = metrics()
  props.startDrag(event, {
    cursor: 'ns-resize',
    onMove(dx, dy) {
      draftHeight.value = Math.max(lowest, Math.round(start + dy / scale))
      return { text: `${millimetres(draftHeight.value)} mm` }
    },
    onReset() {
      const result = draftHeight.value
      draftHeight.value = null
      return result
    },
    onDrop(result) {
      if (result === null) return
      props.block.height = result
      emit('commit')
    }
  })
}

const startEditing = async (event, item) => {
  if (item.type !== 'text' || item.locked || props.block.locked) return
  const element = event.currentTarget
  editingHtml.value = item.content || ''
  editingId.value = item.id
  await nextTick()
  element.querySelector('[contenteditable]')?.focus()
}
const onEditInput = (event, item) => {
  item.content = event.target.innerHTML
  emit('input')
}
const stopEditing = (event, item) => {
  // Chữ dài hơn khung thì nới khung theo, để không trùm lên phần bên dưới.
  const natural = event.target.offsetHeight
  const frame = clampFrame(item.frame)
  if (natural > frame.h) {
    item.frame = { ...frame, h: natural }
    props.block.height = freeHeight(props.block)
  }
  editingId.value = null
  emit('commit')
}

const isLogo = item => item.type === 'image' && !item.imageUrl && item.content
</script>

<template>
  <div>
    <div ref="root" data-designer-free class="free-root" :class="{ 'free-print': printView, 'free-active': active }" :style="{ height: `${height}px` }">
      <div v-for="item in items" :key="item.id" class="free-item" :data-free-item="item.id"
        :class="{ 'is-selected': item.id === selectedId, 'is-bad': draft?.id === item.id && draft.bad, 'is-hidden': item.visible === false, 'is-locked': item.locked }"
        :style="{ left: `${frameOf(item).x}%`, top: `${frameOf(item).y}px`, width: `${frameOf(item).w}%`, minHeight: `${frameOf(item).h}px` }"
        @pointerdown="startItemDrag($event, item, 'move')" @mousedown.stop @dragstart.prevent @click.stop="$emit('select', item)" @dblclick.stop="startEditing($event, item)">
        <div v-if="item.type === 'text' && editingId === item.id" contenteditable="true" class="free-editor" :class="render.scopeClass(item)" :style="render.style(item)" v-html="editingHtml"
          @pointerdown.stop @input="onEditInput($event, item)" @focus="$emit('edit-focus', $event)" @blur="stopEditing($event, item)"></div>
        <div v-else-if="item.type === 'text'" :class="render.scopeClass(item)" :style="render.style(item)" v-html="render.sampled(item.content) || '&nbsp;'"></div>
        <div v-else-if="item.type === 'divider'" v-html="item.content" class="free-line"></div>
        <div v-else-if="item.type === 'shape'" :style="{ ...render.style(item), height: `${frameOf(item).h}px` }"></div>
        <template v-else-if="item.type === 'image'">
          <div v-if="item.imageUrl" :style="render.style(item)"><img :src="item.imageUrl" alt="" draggable="false" :style="{ height: `${freeImageHeight(item, frameOf(item).h)}px` }" /></div>
          <div v-else-if="isLogo(item) && render.imageHtml(item, freeImageHeight(item, frameOf(item).h))" :class="render.scopeClass(item)" :style="render.style(item)" v-html="render.imageHtml(item, freeImageHeight(item, frameOf(item).h))"></div>
          <button v-else type="button" class="free-image-empty" :style="{ height: `${frameOf(item).h}px` }" @dblclick.stop="$emit('pick-image', item)">
            <span v-if="item.content" data-no-translate>{{ item.content }}</span>
            <span v-else>Nhấp đúp để chọn ảnh</span>
          </button>
        </template>
        <template v-if="!item.locked && !block.locked && editingId !== item.id">
          <span class="free-handle free-handle-e" data-free-handle="e" title="Kéo để đổi độ rộng" @pointerdown.stop="startItemDrag($event, item, 'e')"></span>
          <span class="free-handle free-handle-s" data-free-handle="s" title="Kéo để đổi chiều cao" @pointerdown.stop="startItemDrag($event, item, 's')"></span>
          <span class="free-handle free-handle-se" data-free-handle="se" title="Kéo để đổi kích thước" @pointerdown.stop="startItemDrag($event, item, 'es')"></span>
        </template>
      </div>
      <span v-if="guides.x !== null" class="free-guide" :style="{ left: `${guides.x}%`, top: 0, bottom: 0, borderLeftWidth: '1px' }"></span>
      <span v-if="guides.y !== null" class="free-guide" :style="{ top: `${guides.y}px`, left: 0, right: 0, borderTopWidth: '1px' }"></span>
      <p v-if="!items.length && !printView" class="free-empty">Khung trống. Bấm nút bên dưới hoặc kéo trường dữ liệu vào đây.</p>
      <span v-if="!block.locked" class="free-height-handle" data-free-height title="Kéo để đổi chiều cao khung" @mousedown.prevent.stop @pointerdown="startHeightDrag" @click.stop></span>
    </div>
    <div v-if="active && !block.locked" class="free-tools" :class="{ 'free-tools-float': printView }" @click.stop @mousedown.stop>
      <button type="button" data-free-add="text" @click="$emit('add', 'text')">+ Chữ</button>
      <button type="button" data-free-add="image" @click="$emit('add', 'image')">+ Ảnh</button>
      <button type="button" data-free-add="divider" @click="$emit('add', 'divider')">+ Đường kẻ</button>
      <button type="button" data-free-add="shape" @click="$emit('add', 'shape')">+ Khung viền</button>
    </div>
  </div>
</template>

<style scoped>
.free-root { position: relative; text-align: left; background-image: radial-gradient(#cbd5e1 1px, transparent 1px); background-size: 10px 10px; }
.free-print { background-image: none; }
.free-item { position: absolute; box-sizing: border-box; cursor: move; outline: 1px dashed #cbd5e1; touch-action: none; }
.free-print .free-item { outline-color: transparent; }
.free-print.free-active .free-item { outline-color: #bae6fd; }
.free-item:hover { outline-color: #38bdf8; }
.free-item.is-selected { z-index: 3; outline: 2px solid var(--pms-custom-theme, #006bdb); }
.free-item.is-bad { z-index: 4; outline: 2px solid #f43f5e; background: rgb(244 63 94 / 12%); }
.free-item.is-hidden { opacity: 0.4; }
.free-item.is-locked { cursor: default; }
.free-item img { display: inline; width: auto; max-width: 100%; object-fit: contain; }
.free-editor { min-height: 100%; cursor: text; outline: none; background: rgb(255 255 255 / 90%); }
.free-line { font-size: 0; line-height: 0; }
.free-line :deep(hr) { margin: 0 !important; }
.free-image-empty { display: flex; width: 100%; align-items: center; justify-content: center; overflow: hidden; border: 1px dashed #7dd3fc; background: #f0f9ff; color: #0369a1; font-size: 12px; cursor: inherit; }
.free-handle { position: absolute; z-index: 2; border-radius: 4px; background: var(--pms-custom-theme, #006bdb); opacity: 0; touch-action: none; }
.free-item:hover > .free-handle, .free-item.is-selected > .free-handle { opacity: 0.6; }
.free-handle:hover { opacity: 1 !important; }
.free-handle-e { top: 50%; right: -4px; width: 7px; height: min(18px, 100%); transform: translateY(-50%); cursor: ew-resize; }
.free-handle-s { left: 50%; bottom: -4px; width: 24px; height: 7px; transform: translateX(-50%); cursor: ns-resize; }
.free-handle-se { right: -5px; bottom: -5px; width: 10px; height: 10px; cursor: nwse-resize; }
.free-guide { position: absolute; z-index: 5; border: 0 dashed #f43f5e; pointer-events: none; }
.free-empty { padding: 12px; color: #64748b; font-size: 12px; text-align: center; }
.free-height-handle { position: absolute; bottom: -5px; left: calc(50% - 30px); z-index: 1; width: 60px; height: 8px; border-radius: 4px; background: #94a3b8; opacity: 0; cursor: ns-resize; touch-action: none; }
.free-root:hover > .free-height-handle, .free-active > .free-height-handle { opacity: 0.6; }
.free-tools { display: flex; gap: 4px; margin-top: 8px; font-size: 12px; line-height: 1.5; }
.free-tools-float { position: absolute; top: 100%; left: 0; z-index: 25; margin-top: 6px; }
.free-tools button { height: 26px; padding: 0 8px; border: 1px solid #cbd5e1; border-radius: 6px; background: #fff; color: #000000d9; font-size: 12px; cursor: pointer; }
.free-tools button:hover { border-color: #38bdf8; background: #f0f9ff; }
</style>
