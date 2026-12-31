<script setup>
// Dòng 327: cấu hình menu báo cáo theo từng module.
// Bên trái: toàn bộ báo cáo hệ thống. Bên phải: cây danh mục và báo cáo.
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import http from '@/services/http'
import { useAuthStore } from '@/stores/auth-store'
import { useUiStore } from '@/stores/ui-store'
import { FolderPlus, Plus, RefreshCw, Save, Search, ShieldCheck, X } from '@lucide/vue'
import ReportRoleAccessModal from './ReportRoleAccessModal.vue'
import ReportMenuTreeEditor, { endReportMenuDrag, readReportMenuDrag, reportDragState, startReportMenuDrag } from './ReportMenuTreeEditor.vue'
import {
  addGroup, addReports, cloneTree, groupReportIds, insertReport, insertReportBefore, moveNode, moveNodeBefore, moveSibling, placedReportIds, removeNode, renameGroup, reportGroupPaths, toPayload, validateTree
} from '@/utils/report-menu-tree.js'

const props = defineProps({ isOpen: { type: Boolean, default: false } })
const emit = defineEmits(['close', 'changed', 'open-report-definition'])
const authStore = useAuthStore()
const uiStore = useUiStore()
const themeColor = computed(() => authStore.themeColor || 'var(--pms-custom-theme, #006bdb)')

const MODULE_SHORT = { reservation: 'ĐK', frontdesk: 'LT', housekeeping: 'BP', management: 'QL' }

const loading = ref(false)
const saving = ref(false)
const locations = ref([])
const reports = ref([])
const trees = ref({})
const savedTrees = ref({})
const activeLocation = ref('reservation')
const search = ref('')
const onlyUnplaced = ref(false)
const selectedGroup = ref([])
const collapsed = ref(new Set())
const roleAccessReport = ref(null)
const reportPickerPath = ref(null)
const reportPickerSearch = ref('')
const reportPickerIds = ref([])
const reportPickerOpen = ref(false)

const tree = computed(() => trees.value[activeLocation.value] || [])
const placed = computed(() => placedReportIds(tree.value))
const selectedGroupReportIds = computed(() => groupReportIds(tree.value, selectedGroup.value))
const isDirty = (location) => JSON.stringify(toPayload(trees.value[location])) !== JSON.stringify(toPayload(savedTrees.value[location]))
const dirty = computed(() => isDirty(activeLocation.value))
const anyDirty = computed(() => locations.value.some(item => isDirty(item.code)))
const activeLabel = computed(() => locations.value.find(item => item.code === activeLocation.value)?.label || '')
const selectedGroupLabel = computed(() => {
  let items = tree.value
  const names = []
  for (const index of selectedGroup.value) {
    const item = items?.[index]
    if (!item || item.type !== 'group') return 'Gốc menu'
    names.push(item.name)
    items = item.children || []
  }
  return names.length ? names.join(' › ') : 'Gốc menu'
})

const normalize = text => String(text || '').normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/đ/gi, 'd').toLowerCase()
const filteredReports = computed(() => {
  const keyword = normalize(search.value.trim())
  return reports.value.filter(report => (!keyword || normalize(`${report.name} ${report.code}`).includes(keyword))
    && (!onlyUnplaced.value || !placed.value.has(report.id)))
})
const targetGroupReportIds = computed(() => groupReportIds(tree.value, reportPickerPath.value || []))
// Gợi ý: toàn bộ báo cáo hệ thống, lọc theo tên / mã khi gõ
const pickerSuggestions = computed(() => {
  const keyword = normalize(reportPickerSearch.value.trim())
  return reports.value.filter(report => !keyword || normalize(`${report.name} ${report.code}`).includes(keyword))
})
const pickerSelectedReports = computed(() => reportPickerIds.value
  .map(id => reports.value.find(report => report.id === id))
  .filter(Boolean))
const reportPlacementLabel = (report, moveHint = false) => {
  const paths = reportGroupPaths(tree.value, report.id)
  if (!paths.length) return 'Chưa xếp'
  const text = paths.map(path => path.length ? path.join(' › ') : 'Gốc menu').join('; ')
  return moveHint ? `Sẽ chuyển từ: ${text}` : `Đang ở: ${text}`
}

const setTree = (next) => { trees.value = { ...trees.value, [activeLocation.value]: next } }
const revealSelectedGroup = async (path) => {
  await nextTick()
  document.querySelector(`[data-report-menu-path="${path.join('.')}"]`)?.scrollIntoView({ behavior: 'smooth', block: 'center' })
}

const groupAtPath = (path) => {
  let items = tree.value
  let item = null
  for (const index of path) {
    item = items?.[index]
    items = item?.children || []
  }
  return item
}

const load = async () => {
  loading.value = true
  try {
    const response = await http.get('/report-menu')
    const data = response.data.data
    locations.value = data.locations || []
    reports.value = data.reports || []
    trees.value = Object.fromEntries(Object.entries(data.trees || {}).map(([code, items]) => [code, cloneTree(items)]))
    savedTrees.value = Object.fromEntries(Object.entries(data.trees || {}).map(([code, items]) => [code, cloneTree(items)]))
    selectedGroup.value = []
  } catch (error) {
    uiStore.showToast(error.response?.data?.message || 'Không thể tải cấu hình menu báo cáo', 'error')
  } finally {
    loading.value = false
  }
}

watch(() => props.isOpen, open => {
  if (open) {
    activeLocation.value = 'reservation'
    search.value = ''
    load()
  }
}, { immediate: true })

const confirmDiscard = async (message) => {
  const dirtyLocations = locations.value.filter(item => isDirty(item.code))
  if (!dirtyLocations.length) return true
  return uiStore.confirm({
    title: 'Chưa lưu cấu hình',
    message: `${message} Thay đổi ở ${dirtyLocations.map(item => item.label).join(', ')} sẽ bị bỏ.`,
    confirmText: 'Bỏ thay đổi',
    cancelText: 'Ở lại'
  })
}

const close = async () => {
  if (await confirmDiscard('Đóng màn cấu hình?')) emit('close')
}

const refresh = async () => {
  if (await confirmDiscard('Tải lại dữ liệu?')) load()
}

const switchLocation = (code) => {
  activeLocation.value = code
  selectedGroup.value = []
}

// ---- Thao tác nhóm / báo cáo ----
const addMenuGroup = (parentPath = []) => {
  const next = addGroup(tree.value, parentPath)
  const parentItems = parentPath.reduce((items, index) => items[index]?.children || [], next)
  const index = parentItems.length - 1
  const path = [...parentPath, index]
  setTree(next)
  selectedGroup.value = path
  revealSelectedGroup(path)
  uiStore.showToast('Đã thêm danh mục mới. Chọn dấu … để đổi tên.', 'success')
}

const startRenameGroup = async (path) => {
  const name = window.prompt('Tên danh mục báo cáo', groupAtPath(path)?.name || '')
  if (name === null) return
  setTree(renameGroup(tree.value, path, name))
}

const deleteNode = async (path) => {
  const parent = path.slice(0, -1).reduce((items, index) => items[index].children, tree.value)
  const item = parent[path.at(-1)]
  if (item?.type === 'group' && item.children?.length) {
    const ok = await uiStore.confirm({
      title: 'Xóa danh mục báo cáo',
      message: `Xóa danh mục "${item.name}"? Các mục con sẽ được chuyển lên cấp cha.`,
      confirmText: 'Xóa danh mục',
      cancelText: 'Hủy'
    })
    if (!ok) return
  }
  setTree(removeNode(tree.value, path))
  selectedGroup.value = []
}

// R481: thêm báo cáo vào danh mục đích sẽ tự chuyển khỏi danh mục cũ trong cùng phân hệ
const addReport = (report) => {
  if (selectedGroupReportIds.value.has(report.id)) return
  const movedFrom = reportGroupPaths(tree.value, report.id).length > 0
  setTreeKeepingSelection(insertReport(tree.value, report, selectedGroup.value))
  uiStore.showToast(
    movedFrom
      ? `Đã chuyển báo cáo sang ${selectedGroupLabel.value}.`
      : `Đã thêm báo cáo vào ${selectedGroupLabel.value}.`,
    'success'
  )
}

const openReportPicker = (path) => {
  reportPickerPath.value = path
  reportPickerSearch.value = ''
  reportPickerIds.value = []
  reportPickerOpen.value = true
}

const pickReport = (report) => {
  if (targetGroupReportIds.value.has(report.id) || reportPickerIds.value.includes(report.id)) return
  reportPickerIds.value = [...reportPickerIds.value, report.id]
  reportPickerSearch.value = ''
}

const closePickerSuggestions = () => setTimeout(() => { reportPickerOpen.value = false }, 150)

const unpickReport = (reportId) => {
  reportPickerIds.value = reportPickerIds.value.filter(id => id !== reportId)
}

const confirmReportPicker = () => {
  if (!reportPickerPath.value || !reportPickerIds.value.length) return
  const targetPath = reportPickerPath.value
  const targetNames = []
  let items = tree.value
  for (const index of targetPath) {
    targetNames.push(items?.[index]?.name)
    items = items?.[index]?.children || []
  }
  const next = addReports(tree.value, pickerSelectedReports.value, targetPath)
  setTree(next)
  const resolvedPath = []
  items = next
  for (const name of targetNames) {
    const index = (items || []).findIndex(item => item.type === 'group' && item.name === name)
    if (index < 0) break
    resolvedPath.push(index)
    items = items[index].children || []
  }
  selectedGroup.value = resolvedPath.length === targetNames.length ? resolvedPath : []
  uiStore.showToast(`Đã thêm ${pickerSelectedReports.value.length} báo cáo vào danh mục.`, 'success')
  reportPickerPath.value = null
}

const warnAlreadyInGroup = () => uiStore.showToast('Báo cáo đã có trong danh mục này.', 'warning')

// Thả kéo làm lệch chỉ số các mục cùng cấp: nhớ danh mục đang chọn theo tên rồi tìm lại sau khi đổi cây
const setTreeKeepingSelection = (next) => {
  const names = []
  let items = tree.value
  for (const index of selectedGroup.value) {
    names.push(items?.[index]?.name)
    items = items?.[index]?.children || []
  }
  setTree(next)
  const path = []
  items = next
  for (const name of names) {
    const index = (items || []).findIndex(item => item.type === 'group' && item.name === name)
    if (index < 0) {
      selectedGroup.value = []
      return
    }
    path.push(index)
    items = items[index].children || []
  }
  selectedGroup.value = path
}

// Kéo từ danh sách bên trái hoặc trong cây: chuyển vào danh mục đích (mỗi phân hệ chỉ có 1 bản sao)
const dropInto = ({ reportId, sourcePath }, targetPath) => {
  const report = reports.value.find(item => item.id === reportId)
  if (!report) return
  if (sourcePath && sourcePath.slice(0, -1).join('.') === targetPath.join('.')) return
  if (groupReportIds(tree.value, targetPath).has(reportId)) return warnAlreadyInGroup()
  if (sourcePath) setTreeKeepingSelection(moveNode(tree.value, sourcePath, targetPath))
  else {
    const targetNames = []
    let items = tree.value
    for (const index of targetPath) {
      targetNames.push(items?.[index]?.name)
      items = items?.[index]?.children || []
    }
    const next = insertReport(tree.value, report, targetPath)
    setTree(next)
    const resolvedPath = []
    items = next
    for (const name of targetNames) {
      const index = (items || []).findIndex(item => item.type === 'group' && item.name === name)
      if (index < 0) break
      resolvedPath.push(index)
      items = items[index].children || []
    }
    selectedGroup.value = resolvedPath.length === targetNames.length ? resolvedPath : []
  }
}

const dropBefore = ({ reportId, sourcePath }, targetPath) => {
  const report = reports.value.find(item => item.id === reportId)
  if (!report || (sourcePath && sourcePath.join('.') === targetPath.join('.'))) return
  const sameGroup = sourcePath && sourcePath.slice(0, -1).join('.') === targetPath.slice(0, -1).join('.')
  if (!sameGroup && groupReportIds(tree.value, targetPath.slice(0, -1)).has(reportId)) return warnAlreadyInGroup()
  setTreeKeepingSelection(sourcePath
    ? moveNodeBefore(tree.value, sourcePath, targetPath)
    : insertReportBefore(tree.value, report, targetPath))
}

const dropOnRoot = (event) => {
  const payload = readReportMenuDrag(event)
  endReportMenuDrag()
  if (payload) dropInto(payload, [])
}

const toggleCollapse = (path) => {
  const key = path.join('.')
  const next = new Set(collapsed.value)
  next.has(key) ? next.delete(key) : next.add(key)
  collapsed.value = next
}

// ---- Lưu ----
const save = async () => {
  const error = validateTree(tree.value)
  if (error) {
    uiStore.showToast(error, 'warning')
    return
  }
  // Lưu tất cả phân hệ có thay đổi (trước đây chỉ lưu tab đang mở nên tab khác mất khi tải lại trang)
  const dirtyLocations = locations.value.filter(item => isDirty(item.code))
  for (const location of dirtyLocations) {
    const message = validateTree(trees.value[location.code])
    if (message) {
      activeLocation.value = location.code
      uiStore.showToast(`${location.label}: ${message}`, 'warning')
      return
    }
  }
  saving.value = true
  const active = activeLocation.value
  const saved = []
  try {
    for (const location of dirtyLocations) {
      await http.put(`/report-menu/${location.code}`, { tree: toPayload(trees.value[location.code]) })
      saved.push(location.code)
    }
    uiStore.showToast(`Đã lưu cấu hình menu báo cáo: ${dirtyLocations.map(item => item.label).join(', ')}.`, 'success')
  } catch (error) {
    const errors = error.response?.data?.errors
    uiStore.showToast(errors ? Object.values(errors).flat()[0] : (error.response?.data?.message || 'Không thể lưu cấu hình'), 'error')
  } finally {
    if (saved.length) {
      // Giữ lại thay đổi của các phân hệ chưa lưu được
      const unsaved = Object.fromEntries(dirtyLocations
        .filter(item => !saved.includes(item.code))
        .map(item => [item.code, cloneTree(trees.value[item.code])]))
      await load()
      trees.value = { ...trees.value, ...unsaved }
      activeLocation.value = active
      emit('changed')
      window.dispatchEvent(new CustomEvent('report-menu-updated'))
    }
    saving.value = false
  }
}

const handleKeydown = (event) => {
  if (event.key !== 'Escape') return
  if (reportPickerPath.value) {
    if (reportPickerOpen.value) reportPickerOpen.value = false
    else reportPickerPath.value = null
    return
  }
  if (props.isOpen) close()
}

// Cảnh báo khi tải lại / rời trang mà còn thay đổi chưa lưu
const handleBeforeUnload = (event) => {
  if (!props.isOpen || !anyDirty.value) return
  event.preventDefault()
  event.returnValue = ''
}

onMounted(() => {
  window.addEventListener('keydown', handleKeydown)
  window.addEventListener('beforeunload', handleBeforeUnload)
})
onBeforeUnmount(() => {
  window.removeEventListener('keydown', handleKeydown)
  window.removeEventListener('beforeunload', handleBeforeUnload)
})
</script>

<template>
  <div v-if="isOpen" class="fixed inset-0 z-60 flex items-center justify-center bg-slate-900/60 p-4 backdrop-blur-xs">
    <div class="flex h-[92vh] w-[96vw] max-w-[1800px] flex-col overflow-hidden rounded-xl bg-white shadow-2xl">
      <header class="flex items-center justify-between gap-4 px-5 py-3 text-white" :style="{ background: themeColor }">
        <div>
          <h3 class="text-sm font-semibold">CẤU HÌNH MENU BÁO CÁO</h3>
          <p class="mt-0.5 text-xs text-white/80">Sắp xếp danh mục và báo cáo hiển thị trên menu Báo cáo của từng module.</p>
        </div>
        <button class="rounded-lg border border-white/30 bg-white/15 p-2 text-white hover:bg-white/25" @click="close"><X class="h-4 w-4" /></button>
      </header>

      <div class="flex min-h-0 flex-1">
        <!-- Bên trái: danh mục báo cáo hệ thống -->
        <aside class="flex w-80 shrink-0 flex-col border-r border-slate-200 bg-slate-50">
          <div class="space-y-2 border-b border-slate-200 p-3">
            <div class="flex items-center justify-between">
              <span class="text-xs font-black text-slate-700">Tất cả báo cáo ({{ reports.length }})</span>
              <label class="flex items-center gap-1 text-xs font-semibold text-slate-500">
                <input v-model="onlyUnplaced" type="checkbox" class="accent-sky-500" /> Chưa có ở {{ activeLabel }}
              </label>
            </div>
            <div class="relative">
              <Search class="absolute left-2 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400" />
              <input v-model="search" placeholder="Tìm báo cáo theo tên / mã" class="h-8 w-full rounded-lg border border-slate-200 bg-white pl-7 pr-2 text-xs" />
            </div>
            <p class="text-xs text-slate-400">
              Kéo báo cáo thả vào danh mục bên phải, hoặc bấm + để thêm vào danh mục đích đang chọn. Mỗi báo cáo chỉ thuộc một danh mục trong một phân hệ; thêm vào nơi khác sẽ tự chuyển từ danh mục cũ.
            </p>
          </div>
          <div class="flex-1 overflow-y-auto p-2">
            <div v-for="report in filteredReports" :key="report.id"
              draggable="true"
              @dragstart="startReportMenuDrag($event, report.id)"
              @dragend="endReportMenuDrag"
              class="group mb-1 flex cursor-grab items-center gap-2 rounded-lg border border-slate-200 bg-white px-2 py-1.5 hover:border-sky-300">
              <div class="min-w-0 flex-1">
                <div class="truncate text-xs font-semibold text-slate-700" :title="report.name">{{ report.name }}</div>
                <div class="flex items-center gap-1 text-xs text-slate-400">
                  <span class="truncate font-mono">{{ report.code }}</span>
                  <span v-for="code in report.locations" :key="code"
                    class="rounded px-1 font-bold"
                    :class="code === activeLocation ? 'bg-sky-100 text-sky-700' : 'bg-slate-100 text-slate-500'">{{ MODULE_SHORT[code] }}</span>
                  <span v-if="!report.is_active" class="rounded bg-amber-50 px-1 font-bold text-amber-600">Ngừng</span>
                </div>
              </div>
              <button class="rounded border-none bg-transparent p-1 text-slate-400 hover:bg-emerald-50 hover:text-emerald-600" title="Quyền xem báo cáo theo vai trò" @click="roleAccessReport = report">
                <ShieldCheck class="h-3.5 w-3.5" />
              </button>
              <span v-if="placed.has(report.id)" class="px-1 text-xs font-semibold text-sky-600" :title="reportPlacementLabel(report)">Đã xếp</span>
              <button class="rounded border-none bg-transparent p-1 text-slate-400 hover:bg-sky-50 hover:text-sky-600 disabled:cursor-default disabled:opacity-30"
                :disabled="selectedGroupReportIds.has(report.id)"
                :title="selectedGroupReportIds.has(report.id) ? 'Đã có trong danh mục đích' : `Thêm vào: ${selectedGroupLabel}`" @click="addReport(report)">
                <Plus class="h-3.5 w-3.5" />
              </button>
            </div>
            <p v-if="!filteredReports.length" class="py-6 text-center text-xs italic text-slate-400">Không có báo cáo phù hợp</p>
          </div>
        </aside>

        <!-- Bên phải: cấu hình nhóm và báo cáo con theo module -->
        <main class="flex min-w-0 flex-1 flex-col">
          <div class="flex flex-wrap items-center gap-2 border-b border-slate-200 px-4 py-2">
            <div class="flex rounded-lg bg-slate-100 p-0.5">
              <button v-for="location in locations" :key="location.code" @click="switchLocation(location.code)"
                class="rounded-md border-none px-3 py-1.5 text-xs font-bold"
                :class="activeLocation === location.code ? 'bg-white text-slate-800 shadow-xs' : 'bg-transparent text-slate-500'">
                {{ location.label }}<span v-if="isDirty(location.code)" class="ml-1 text-amber-500">●</span>
              </button>
            </div>
            <span v-if="dirty" class="text-xs font-semibold text-amber-600">Có thay đổi chưa lưu</span>
            <div class="ml-auto flex gap-2">
              <button class="btn-pms-secondary flex items-center gap-1" @click="addMenuGroup(selectedGroup)">
                <FolderPlus class="h-3.5 w-3.5" /> Thêm danh mục
              </button>
              <button class="btn-pms-secondary flex items-center gap-1" @click="refresh">
                <RefreshCw class="h-3.5 w-3.5" /> Làm mới
              </button>
              <button :disabled="!anyDirty || saving" class="btn-pms-primary flex items-center gap-1 disabled:opacity-40" @click="save">
                <Save class="h-3.5 w-3.5" /> Lưu cấu hình
              </button>
            </div>
          </div>

          <div class="flex-1 overflow-y-auto bg-slate-50/50 p-4">
            <div v-if="loading" class="py-16 text-center text-xs text-slate-400">Đang tải cấu hình...</div>
            <template v-else>
              <div class="mb-3 flex items-center justify-between gap-3 rounded-lg border border-sky-200 bg-sky-50 px-3 py-2">
                <div class="min-w-0">
                  <div class="text-xs font-semibold text-[#000000D9]">Đích Thêm Báo Cáo</div>
                  <div class="truncate text-xs text-sky-700">{{ selectedGroupLabel }}</div>
                </div>
                <button type="button" class="btn-pms-secondary shrink-0" @click="selectedGroup = []">Chọn Gốc Menu</button>
              </div>
              <div v-if="tree.length" class="rounded-lg border border-slate-200 bg-white p-3" @click.self="selectedGroup = []">
                <ReportMenuTreeEditor
                  :items="tree"
                  :selected-path="selectedGroup"
                  :collapsed="collapsed"
                  @add-group="addMenuGroup"
                  @drop-into="dropInto"
                  @drop-before="dropBefore"
                  @open-report-definition="reportId => emit('open-report-definition', reportId)"
                  @open-report-picker="openReportPicker"
                  @select-target="path => selectedGroup = path"
                  @rename-group="startRenameGroup"
                  @remove-node="deleteNode"
                  @move-sibling="(path, step) => setTree(moveSibling(tree, path, step))"
                  @toggle-collapse="toggleCollapse"
                />
              </div>
              <div v-if="!tree.length || reportDragState.active"
                class="mt-2 rounded-lg border-2 border-dashed py-6 text-center text-xs"
                :class="reportDragState.over === 'root' ? 'border-sky-500 bg-sky-100 text-sky-700' : 'border-slate-200 text-slate-400'"
                @dragover.prevent="reportDragState.over = 'root'"
                @drop.prevent="dropOnRoot">
                {{ tree.length ? 'Kéo thả vào đây để đặt báo cáo ở gốc menu' : `Menu Báo cáo của ${activeLabel} đang trống. Bấm “Thêm danh mục” hoặc kéo báo cáo từ bên trái vào đây.` }}
              </div>
            </template>
          </div>
        </main>
      </div>
    </div>

    <div v-if="reportPickerPath" class="fixed inset-0 z-[70] flex items-center justify-center bg-slate-900/50 p-4" @mousedown.self="reportPickerPath = null">
      <div class="flex max-h-[80vh] w-full max-w-2xl flex-col overflow-hidden rounded-xl bg-white shadow-2xl">
        <header class="flex items-center justify-between gap-3 px-4 py-3 text-white" :style="{ background: themeColor }">
          <div>
            <h4 class="text-xs font-semibold">Thêm Báo Cáo Vào Danh Mục</h4>
            <p class="mt-0.5 text-xs text-white/80"><span data-no-translate>{{ groupAtPath(reportPickerPath)?.name }}</span> · <span>Mỗi báo cáo chỉ thuộc một danh mục trong phân hệ này; chọn báo cáo đang ở danh mục khác sẽ chuyển sang đây</span></p>
          </div>
          <button type="button" class="rounded-lg border border-white/30 bg-white/15 p-2 text-white hover:bg-white/25" @click="reportPickerPath = null"><X class="h-4 w-4" /></button>
        </header>
        <div class="min-h-0 flex-1 p-4">
          <div class="relative">
            <Search class="absolute left-2.5 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400" />
            <input v-model="reportPickerSearch" class="h-8 w-full rounded-lg border border-slate-200 pl-8 pr-3 text-xs" placeholder="Gõ tên hoặc mã báo cáo để tìm"
              @focus="reportPickerOpen = true" @click="reportPickerOpen = true" @input="reportPickerOpen = true"
              @blur="closePickerSuggestions"
              @keydown.enter.prevent="pickerSuggestions[0] && pickReport(pickerSuggestions[0])" />
            <div v-if="reportPickerOpen" class="absolute left-0 right-0 top-9 z-10 max-h-[40vh] overflow-y-auto rounded-lg border border-slate-200 bg-white p-1 shadow-lg">
              <button v-for="report in pickerSuggestions" :key="report.id" type="button"
                class="flex w-full items-center gap-2 rounded-md border-none bg-transparent px-2 py-1.5 text-left text-xs hover:bg-sky-50 disabled:cursor-default disabled:opacity-50 disabled:hover:bg-transparent"
                :disabled="targetGroupReportIds.has(report.id) || reportPickerIds.includes(report.id)"
                @mousedown.prevent="pickReport(report)">
                <span class="min-w-0 flex-1 truncate font-normal text-[#000000D9]">{{ report.name }}</span>
                <span class="font-mono text-slate-400">{{ report.code }}</span>
                <span class="max-w-56 truncate text-slate-400">{{ targetGroupReportIds.has(report.id) ? 'Đã có trong danh mục' : (reportPickerIds.includes(report.id) ? 'Đã chọn' : reportPlacementLabel(report, true)) }}</span>
              </button>
              <p v-if="!pickerSuggestions.length" class="py-6 text-center text-xs text-slate-400">Không tìm thấy báo cáo.</p>
            </div>
          </div>
          <div class="mt-3 max-h-[40vh] space-y-1 overflow-y-auto pr-1">
            <div v-for="report in pickerSelectedReports" :key="report.id" class="flex items-center gap-2 rounded-lg border border-sky-200 bg-sky-50 px-3 py-2 text-xs">
              <span class="min-w-0 flex-1 truncate font-normal text-[#000000D9]">{{ report.name }}</span>
              <span class="font-mono text-slate-400">{{ report.code }}</span>
              <button type="button" class="rounded border-none bg-transparent p-1 text-slate-400 hover:bg-white hover:text-red-600" title="Bỏ chọn" @click="unpickReport(report.id)"><X class="h-3.5 w-3.5" /></button>
            </div>
            <p v-if="!pickerSelectedReports.length" class="py-6 text-center text-xs text-slate-400">Chưa chọn báo cáo nào. Bấm vào ô tìm kiếm để xem toàn bộ báo cáo hệ thống.</p>
          </div>
        </div>
        <footer class="flex items-center justify-end border-t border-slate-200 p-3">
          <button type="button" class="btn-pms-primary" :disabled="!reportPickerIds.length" @click="confirmReportPicker">Thêm {{ reportPickerIds.length || '' }} Báo Cáo</button>
        </footer>
      </div>
    </div>

    <ReportRoleAccessModal :report="roleAccessReport" @close="roleAccessReport = null" />
  </div>
</template>
