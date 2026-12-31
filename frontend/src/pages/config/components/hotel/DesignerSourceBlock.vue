<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { PX_PER_MM } from '@/utils/report-designer-page'
import { dropIndexAt } from '@/utils/report-designer-direct-edit'
import { SOURCE_ATTRIBUTE, annotateSource, parseSource, tableGrid } from '@/utils/report-designer-source'

// Khối gốc: hiện chính HTML đang dùng của báo cáo và cho chỉnh ngay trên đó.
const props = defineProps({
  block: { type: Object, required: true },
  editor: { type: Object, required: true },
  sampled: { type: Function, default: null }, // có khi đang bật Dữ liệu mẫu
  extraRows: { type: Function, default: () => 0 },
  zoom: { type: Number, default: 1 },
  startDrag: { type: Function, required: true }
})
const emit = defineEmits(['select', 'menu'])

const root = ref(null)
const view = ref(null)
const tables = ref([]) // các vạch cột đo từ trang đang hiện
const marks = ref([]) // khung bao phần đang chọn
const hovered = ref(null) // { table, col }
const moveX = ref(null) // vạch theo chuột lúc đổi độ rộng

const { version, index, targets, editing } = props.editor
const active = computed(() => props.editor.block.value?.id === props.block.id)
const markup = computed(() => annotateSource(props.block.html, props.sampled, props.extraRows))

const local = rect => {
  const base = root.value.getBoundingClientRect()
  return { left: (rect.left - base.left) / props.zoom, top: (rect.top - base.top) / props.zoom, width: rect.width / props.zoom, height: rect.height / props.zoom }
}
const measure = () => {
  if (!root.value) return
  tables.value = (parseSource(props.block.html)?.nodes || []).filter(node => node.tag === 'table').flatMap(node => {
    const grid = tableGrid(props.block.html, node.i)
    if (grid.columns < 2) return []
    const rects = props.editor.columnRects(props.block, node.i)
    if (!rects.every(rect => rect?.width)) return []
    const headRow = root.value.querySelector(`[${SOURCE_ATTRIBUTE}="${grid.rows[Math.max(0, grid.head)].node.i}"]`)
    const table = root.value.querySelector(`[${SOURCE_ATTRIBUTE}="${node.i}"]`)
    if (!headRow || !table) return []
    return [{ index: node.i, head: local(headRow.getBoundingClientRect()), box: local(table.getBoundingClientRect()), columns: rects.map(local) }]
  })
  marks.value = !active.value || index.value === null ? [] : targets.value.map(i => root.value.querySelector(`[${SOURCE_ATTRIBUTE}="${i}"]`)?.getBoundingClientRect()).filter(Boolean).map(local)
}
const refresh = () => nextTick(measure)
watch([markup, version, active, index, targets, () => props.zoom], refresh)

let observer = null
onMounted(() => {
  measure()
  observer = new ResizeObserver(measure)
  observer.observe(root.value)
})
onBeforeUnmount(() => observer?.disconnect())

const onClick = event => {
  if (editing.value) return
  emit('select')
  props.editor.pick(props.block, event)
}
const onDoubleClick = event => {
  if (props.editor.pick(props.block, event)) props.editor.editText(props.block, index.value)
}
const onContextMenu = event => {
  emit('select')
  if (props.editor.pick(props.block, event)) emit('menu', event)
}
const onMove = event => {
  if (props.block.locked || moveX.value !== null) return
  const x = (event.clientX - root.value.getBoundingClientRect().left) / props.zoom
  const y = (event.clientY - root.value.getBoundingClientRect().top) / props.zoom
  const table = tables.value.find(item => y >= item.head.top - 1 && y <= item.head.top + item.head.height + 1 && x >= item.box.left - 4 && x <= item.box.left + item.box.width + 10)
  const col = table ? table.columns.findIndex(rect => x < rect.left + rect.width) : -1
  hovered.value = table ? { table, col: col === -1 ? table.columns.length - 1 : col } : null
}

const startResize = (event, table, col) => {
  const start = table.columns[col].left + table.columns[col].width
  const least = 12 - table.columns[col].width
  const most = table.columns[col + 1].width - 12
  let delta = 0
  props.startDrag(event, {
    cursor: 'col-resize',
    onMove(dx) {
      delta = Math.max(least, Math.min(most, dx / props.zoom))
      moveX.value = { left: start + delta, top: table.box.top, height: table.box.height }
      const mm = px => Math.round((px / PX_PER_MM) * 10) / 10
      return { text: `${mm(table.columns[col].width + delta)} | ${mm(table.columns[col + 1].width - delta)} mm` }
    },
    onReset() { moveX.value = null; return delta },
    onDrop(result) { if (result) props.editor.resizeColumn(props.block, table.index, col, result) }
  })
}
const startMove = (event, table, col) => {
  let target = col
  props.startDrag(event, {
    cursor: 'grabbing',
    onMove(dx, dy, e) {
      const rects = props.editor.columnRects(props.block, table.index)
      const slot = dropIndexAt(rects, e.clientX)
      target = slot > col ? slot - 1 : slot
      moveX.value = { left: slot < rects.length ? table.columns[slot].left : table.columns[slot - 1].left + table.columns[slot - 1].width, top: table.box.top, height: table.box.height }
      return { text: `${col + 1} → ${target + 1}` }
    },
    onReset() { moveX.value = null; return target },
    onDrop(result) { if (result !== col) props.editor.moveColumn(props.block, table.index, col, result) }
  })
}
</script>

<template>
  <div ref="root" class="source-root" :data-source-block="block.id" @click="onClick" @dblclick.stop="onDoubleClick" @contextmenu.prevent.stop="onContextMenu"
    @mousemove="onMove" @mouseleave="hovered = null">
    <div ref="view" :key="version" class="source-view" v-html="markup"></div>
    <template v-if="!editing">
      <span v-for="(mark, i) in marks" :key="`m${i}`" class="source-mark" :style="{ left: `${mark.left}px`, top: `${mark.top}px`, width: `${mark.width}px`, height: `${mark.height}px` }"></span>
    </template>
    <template v-if="!block.locked && !editing">
      <template v-for="table in tables" :key="table.index">
        <span v-for="(rect, col) in table.columns.slice(0, -1)" :key="col" class="source-resizer" :data-source-resizer="`${table.index}:${col}`" title="Kéo để đổi độ rộng cột"
          :style="{ left: `${rect.left + rect.width - 3}px`, top: `${table.head.top}px`, height: `${table.box.top + table.box.height - table.head.top}px` }"
          @mousedown.prevent.stop @pointerdown="startResize($event, table, col)" @click.stop @dblclick.stop></span>
      </template>
      <template v-if="hovered">
        <span class="source-grip" data-source-grip title="Kéo để đổi vị trí cột" :style="{ left: `${hovered.table.columns[hovered.col].left + hovered.table.columns[hovered.col].width / 2 - 14}px`, top: `${hovered.table.head.top}px` }"
          @mousedown.prevent.stop @pointerdown="startMove($event, hovered.table, hovered.col)" @click.stop></span>
        <button type="button" class="source-add" data-source-add title="Chèn cột bên phải"
          :style="{ left: `${hovered.table.columns[hovered.col].left + hovered.table.columns[hovered.col].width - 8}px`, top: `${hovered.table.head.top + hovered.table.head.height - 17}px` }"
          @click.stop="emit('select'); editor.insertColumn(block, hovered.table.index, hovered.col + 1)">+</button>
      </template>
    </template>
    <span v-if="moveX" class="source-line" :style="{ left: `${moveX.left - 1}px`, top: `${moveX.top}px`, height: `${moveX.height}px` }"></span>
  </div>
</template>

<style scoped>
.source-root { position: relative; }
.source-mark { position: absolute; z-index: 8; border: 2px solid var(--pms-custom-theme, #006bdb); background: rgb(0 107 219 / 6%); pointer-events: none; box-sizing: border-box; }
.source-resizer { position: absolute; z-index: 12; width: 6px; cursor: col-resize; touch-action: none; }
.source-resizer:hover { background: linear-gradient(90deg, transparent 2px, var(--pms-custom-theme, #006bdb) 2px 4px, transparent 4px); }
.source-grip { position: absolute; z-index: 11; width: 28px; height: 7px; border-radius: 0 0 4px 4px; background: var(--pms-custom-theme, #006bdb); opacity: 0.6; cursor: grab; touch-action: none; }
.source-grip:hover { opacity: 1; }
.source-add { position: absolute; z-index: 13; display: flex; width: 16px; height: 16px; align-items: center; justify-content: center; padding: 0; border: none; border-radius: 50%; background: var(--pms-custom-theme, #006bdb); color: #fff; font-family: Roboto, sans-serif; font-size: 13px; font-weight: 700; line-height: 1; cursor: pointer; }
.source-line { position: absolute; z-index: 14; width: 2px; background: var(--pms-custom-theme, #006bdb); pointer-events: none; }
.source-root :deep([contenteditable='true']) { outline: 2px solid var(--pms-custom-theme, #006bdb); background: #fff; cursor: text; }
</style>
