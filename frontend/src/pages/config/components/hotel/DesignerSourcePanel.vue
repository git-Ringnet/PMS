<script setup>
import { computed } from 'vue'
import { sourceRowFields } from '@/utils/report-designer-source'

// Thông số của phần đang chọn, đọc từ chính báo cáo đang hiện trên trang.
const props = defineProps({
  block: { type: Object, required: true },
  editor: { type: Object, required: true },
  rowFields: { type: Array, default: () => [] } // [{ name, format }] của nguồn dữ liệu Store
})

const { look, scope, cellInfo, index, columnField } = props.editor
// Trường của Store; bảng lấy nguồn khác thì liệt kê các trường bảng đang dùng.
const fieldOptions = computed(() => {
  if (!columnField.value) return []
  const used = sourceRowFields(props.block.html, cellInfo.value.table)
  const store = used.length && !used.some(field => field.startsWith('row.')) ? [] : props.rowFields.map(field => `row.${field.name}`)
  return [...new Set([...store, ...used])]
})
const defaultFormat = field => props.rowFields.find(item => `row.${item.name}` === field)?.format || ''
const chooseField = field => props.editor.setColumnField(field, defaultFormat(field), field.replace(/^\w+\./, ''))
const active = computed(() => props.editor.block.value?.id === props.block.id && look.value)
const kindLabel = computed(() => ({
  head: 'Tiêu đề cột', detail: 'Ô dữ liệu', cell: 'Ô trong bảng', line: 'Đường kẻ', image: 'Hình ảnh', text: 'Đoạn chữ'
})[look.value?.kind])
const scopes = [
  { value: 'part', label: 'Ô này' },
  { value: 'column', label: 'Cả cột' },
  { value: 'row', label: 'Cả hàng' },
  { value: 'table', label: 'Cả bảng' }
]
const aligns = [{ value: 'left', label: 'Trái' }, { value: 'center', label: 'Giữa' }, { value: 'right', label: 'Phải' }, { value: 'justify', label: 'Đều' }]
const set = styles => props.editor.setStyle(styles)
const setNumber = (event, name) => {
  const value = Number(event.target.value)
  if (event.target.value !== '' && value > 0) set({ [name]: `${value}px` })
}
</script>

<template>
  <div class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white p-3 text-xs" data-source-panel>
    <p v-if="!active" class="m-0 text-slate-600">Bấm vào chữ hoặc ô trên trang để xem và chỉnh thông số. Nhấp đúp để sửa chữ, bấm chuột phải để thêm hoặc xóa cột, hàng.</p>
    <template v-else>
      <div class="flex items-center justify-between gap-2">
        <span class="font-semibold text-[#000000D9]">{{ kindLabel }}</span>
        <button v-if="!['line', 'image'].includes(look.kind)" type="button" class="btn-pms-secondary h-8" :disabled="block.locked" @click="editor.editText(block, index)">Sửa chữ</button>
      </div>
      <div v-if="columnField" class="flex flex-col gap-2 rounded-lg border border-sky-200 bg-sky-50 p-2">
        <label class="flex flex-col gap-1 font-semibold text-[#000000D9]">Cột này hiện dữ liệu
          <select data-source-field="field" :disabled="block.locked || !columnField.editable" :value="columnField.field" class="source-input w-full" @change="chooseField($event.target.value)">
            <option value="">Chưa chọn trường</option>
            <option v-for="field in fieldOptions" :key="field" :value="field" data-no-translate>{{ field.replace(/^\w+\./, '') }}</option>
          </select>
        </label>
        <label v-if="columnField.field" class="flex items-center justify-between text-slate-600">Định dạng
          <select data-source-field="format" :disabled="block.locked" :value="['number', 'percent'].includes(columnField.format) ? columnField.format : ''" class="source-input w-32" @change="editor.setColumnField(columnField.field, $event.target.value)">
            <option value="">Giữ nguyên</option><option value="number">Số, tiền</option><option value="percent">Phần trăm</option>
          </select>
        </label>
        <span v-if="!columnField.editable" class="text-slate-600">Ô này ghép nhiều trường, hãy nhấp đúp vào ô để sửa</span>
      </div>
      <div v-if="cellInfo" class="grid grid-cols-4 gap-1" data-source-scope>
        <button v-for="item in scopes" :key="item.value" type="button" :data-scope="item.value" @click="editor.setScope(item.value)"
          class="h-8 rounded border text-xs cursor-pointer" :class="scope === item.value ? 'border-sky-500 bg-sky-50 font-semibold text-sky-700' : 'border-slate-200 bg-white text-slate-600'">{{ item.label }}</button>
      </div>
      <button v-if="['column', 'row'].includes(editor.deleteKind(block))" type="button" data-source-delete class="btn-pms-secondary h-8 self-start" :disabled="block.locked" @click="editor.deletePart(block)">{{ editor.deleteKind(block) === 'column' ? 'Xóa cột' : 'Xóa hàng' }}</button>
      <template v-if="look.kind !== 'image'">
        <div v-if="look.kind !== 'line'" class="flex items-center gap-1">
          <button type="button" data-source-bold class="source-toggle font-bold" :class="{ on: look.bold }" title="In đậm" @click="set({ 'font-weight': look.bold ? 'normal' : 'bold' })">B</button>
          <button type="button" class="source-toggle italic" :class="{ on: look.italic }" title="In nghiêng" @click="set({ 'font-style': look.italic ? 'normal' : 'italic' })">I</button>
          <button type="button" class="source-toggle underline" :class="{ on: look.underline }" title="Gạch chân" @click="set({ 'text-decoration-line': look.underline ? 'none' : 'underline' })">U</button>
          <label class="ml-auto flex items-center gap-1 text-slate-600">Cỡ chữ
            <input type="number" min="1" step="0.5" data-source-field="size" :value="look.fontSize" class="source-input w-16" @change="setNumber($event, 'font-size')" />
          </label>
        </div>
        <div v-if="look.kind !== 'line'" class="grid grid-cols-4 gap-1">
          <button v-for="item in aligns" :key="item.value" type="button" :data-align="item.value" class="source-toggle w-full" :class="{ on: look.align === item.value }" @click="set({ 'text-align': item.value })">{{ item.label }}</button>
        </div>
        <label v-if="cellInfo" class="flex items-center justify-between text-slate-600">Căn dọc
          <select :value="['top', 'middle', 'bottom'].includes(look.valign) ? look.valign : 'middle'" class="source-input w-24" @change="set({ 'vertical-align': $event.target.value })">
            <option value="top">Trên</option><option value="middle">Giữa</option><option value="bottom">Dưới</option>
          </select>
        </label>
        <div v-if="look.kind !== 'line'" class="grid grid-cols-2 gap-2">
          <label class="flex items-center justify-between text-slate-600">Màu chữ
            <input type="color" data-source-field="color" :value="look.color" class="h-8 w-10 cursor-pointer border-0 bg-transparent p-0" @change="set({ color: $event.target.value })" />
          </label>
          <label class="flex items-center justify-between text-slate-600">Màu nền
            <input type="color" data-source-field="background" :value="look.background || '#ffffff'" class="h-8 w-10 cursor-pointer border-0 bg-transparent p-0" @change="set({ 'background-color': $event.target.value })" />
          </label>
        </div>
        <button v-if="look.background" type="button" class="btn-pms-secondary h-8 self-start" @click="set({ 'background-color': 'transparent' })">Bỏ màu nền</button>
        <div v-if="look.kind !== 'line'" class="grid grid-cols-2 gap-2">
          <label class="flex items-center justify-between text-slate-600">Đệm ngang (px)
            <input type="number" min="0" step="1" :value="look.paddingX" class="source-input w-14" @change="editor.setPadding('x', $event.target.value)" />
          </label>
          <label class="flex items-center justify-between text-slate-600">Đệm dọc (px)
            <input type="number" min="0" step="1" :value="look.paddingY" class="source-input w-14" @change="editor.setPadding('y', $event.target.value)" />
          </label>
        </div>
        <label v-if="look.columnMm !== null" class="flex items-center justify-between text-slate-600">Độ rộng cột (mm)
          <input type="number" min="1" step="0.5" data-source-field="width" :value="look.columnMm" class="source-input w-20" @change="editor.setColumnMm($event.target.value)" />
        </label>
      </template>
      <button v-if="!cellInfo" type="button" class="btn-pms-secondary h-8 self-start" :disabled="block.locked" @click="editor.clearContent()">Xóa phần này</button>
    </template>
  </div>
</template>

<style scoped>
.source-toggle { min-width: 32px; height: 32px; border: 1px solid #e2e8f0; border-radius: 4px; background: #fff; color: #000000d9; font-size: 12px; cursor: pointer; }
.source-toggle.on { border-color: #0ea5e9; background: #f0f9ff; color: #0369a1; }
.source-input { height: 32px; padding: 0 6px; border: 1px solid #e2e8f0; border-radius: 4px; background: #fff; font-size: 12px; }
</style>
