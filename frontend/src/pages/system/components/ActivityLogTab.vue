<script setup>
import { ref, computed, nextTick, onActivated, onDeactivated, onMounted, onUnmounted, watch } from 'vue'
import { useRoute } from 'vue-router'
import { exportActivityLogsExcel, fetchActivityLogs, fetchActivityLogStats } from '@/services/activity-log-service'
import { useUiStore } from '@/stores/ui-store'
import { useAuthStore } from '@/stores/auth-store'
import LoadingOverlay from '@/components/LoadingOverlay.vue'
import { useKeepAliveScroll } from '@/composables/useKeepAliveScroll'
import SingleDatePicker from '@/components/SingleDatePicker.vue'
import { ACTIVITY_LOG_SETTINGS_KEY, buildActivityLogColumns, buildActivityLogTable, moveActivityLogColumn, visibleActivityLogColumns } from '@/utils/activity-log-columns'
import { serializeRoomColumns } from '@/utils/booking-room-columns'

const uiStore = useUiStore()
const authStore = useAuthStore()
const route = useRoute()

// Theme Background from Topbar settings
const themeBg = computed(() => authStore.themeColor || '#006bdb')

// ==================== Dòng 542: sắp xếp, ẩn/hiện cột lưu theo user ====================
const logColumns = ref([])
const isColumnSelectorOpen = ref(false)
const draggedColKey = ref(null)
let saveLogColumnsTimer = null
let isApplyingLogColumns = false
let isSavingLogColumns = false

function loadSavedLogColumns() {
  const uid = authStore.user?.id || 'default'
  let localOrder = null
  let localVisible = null
  try {
    localOrder = JSON.parse(localStorage.getItem(`pms_col_order_${ACTIVITY_LOG_SETTINGS_KEY}_${uid}`) || 'null')
    localVisible = JSON.parse(localStorage.getItem(`pms_vis_cols_${ACTIVITY_LOG_SETTINGS_KEY}_${uid}`) || 'null')
  } catch (_) { /* không có localStorage */ }
  return {
    order: authStore.settings?.column_order?.[ACTIVITY_LOG_SETTINGS_KEY] || localOrder,
    visible: authStore.settings?.visible_columns?.[ACTIVITY_LOG_SETTINGS_KEY] || localVisible,
  }
}

logColumns.value = (() => {
  const saved = loadSavedLogColumns()
  return buildActivityLogColumns(saved.order, saved.visible)
})()

const visibleLogColumns = computed(() => visibleActivityLogColumns(logColumns.value))

function saveLogColumns() {
  if (isApplyingLogColumns) return
  const { order, visible } = serializeRoomColumns(logColumns.value)
  const uid = authStore.user?.id || 'default'
  try {
    localStorage.setItem(`pms_col_order_${ACTIVITY_LOG_SETTINGS_KEY}_${uid}`, JSON.stringify(order))
    localStorage.setItem(`pms_vis_cols_${ACTIVITY_LOG_SETTINGS_KEY}_${uid}`, JSON.stringify(visible))
  } catch (_) { /* không có localStorage */ }

  if (saveLogColumnsTimer) clearTimeout(saveLogColumnsTimer)
  saveLogColumnsTimer = setTimeout(async () => {
    try {
      isSavingLogColumns = true
      await authStore.updateUserSettings({
        column_order: { [ACTIVITY_LOG_SETTINGS_KEY]: order },
        visible_columns: { [ACTIVITY_LOG_SETTINGS_KEY]: visible },
      })
    } catch (e) {
      console.error('Lỗi khi lưu cấu hình cột lịch sử thao tác:', e)
    } finally {
      nextTick(() => { isSavingLogColumns = false })
    }
  }, 500)
}

watch(logColumns, saveLogColumns, { deep: true })

// Cài đặt user tải muộn hoặc đổi từ máy khác: áp lại nếu khác bảng hiện tại.
watch(
  () => [authStore.settings?.column_order?.[ACTIVITY_LOG_SETTINGS_KEY], authStore.settings?.visible_columns?.[ACTIVITY_LOG_SETTINGS_KEY]],
  ([order, visible]) => {
    if (isSavingLogColumns || !order) return
    const next = buildActivityLogColumns(order, visible)
    if (JSON.stringify(serializeRoomColumns(next)) === JSON.stringify(serializeRoomColumns(logColumns.value))) return
    isApplyingLogColumns = true
    logColumns.value = next
    nextTick(() => { isApplyingLogColumns = false })
  },
  { deep: true },
)

function onColDragStart(key) {
  draggedColKey.value = key
}

function onColDrop(targetKey) {
  if (!draggedColKey.value || draggedColKey.value === targetKey) return
  logColumns.value = moveActivityLogColumn(logColumns.value, draggedColKey.value, targetKey)
  draggedColKey.value = null
}

// State data
const logs = ref([])
const loading = ref(false)

// Dropdowns lists (retrieved from stats)
const usersList = ref([])
const componentsList = ref([])

// Pagination
const currentPage = ref(1)
const perPage = ref(30)
const totalItems = ref(0)
const lastPage = ref(1)

import http from '@/services/http'

const pmsSystemDate = ref('')

// Ngày gốc cho bộ lọc = ngày hệ thống (YYYY-MM-DD), tạo Date theo giờ địa phương để không lệch múi giờ
const systemBaseDate = () => {
  const m = String(pmsSystemDate.value || '').match(/^(\d{4})-(\d{2})-(\d{2})/)
  return m ? new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3])) : new Date()
}

const getTodayString = (offsetDays = 0) => {
  const base = systemBaseDate()
  if (offsetDays !== 0) {
    base.setDate(base.getDate() + offsetDays)
  }
  const year = base.getFullYear()
  const month = String(base.getMonth() + 1).padStart(2, '0')
  const day = String(base.getDate()).padStart(2, '0')
  return `${year}-${month}-${day}`
}

const getMonthStartString = () => {
  const base = systemBaseDate()
  const year = base.getFullYear()
  const month = String(base.getMonth() + 1).padStart(2, '0')
  return `${year}-${month}-01`
}

// Quick filter chips (Mặc định chọn Tất cả để thấy ngay mọi log)
const quickDateFilter = ref('all')
const quickFilters = [
  { label: 'Tất cả', value: 'all', icon: '📋' },
  { label: 'Hôm nay', value: 'today', icon: '📅' },
  { label: 'Hôm qua', value: 'yesterday', icon: '⏮️' },
  { label: '7 ngày qua', value: 'last7days', icon: '📆' },
  { label: 'Tháng này', value: 'this_month', icon: '📊' },
]

// Filters input states
const filterDateFrom = ref('')
const filterDateTo = ref('')
const filterRegCode = ref('')
const filterRoomCode = ref('')
const filterUserId = ref('')
const filterAction = ref('')
const filterComponent = ref('')
const filterSearch = ref('')

// Header column search popovers
const activeSearchCol = ref(null)
const toggleSearchCol = (col) => {
  activeSearchCol.value = activeSearchCol.value === col ? null : col
}

const handleTableKeydown = (e) => {
  if (e.key === 'Escape') {
    if (activeSearchCol.value) {
      activeSearchCol.value = null
    } else if (isModalOpen.value) {
      isModalOpen.value = false
    }
  }
}

const handleTableClickOutside = (e) => {
  if (activeSearchCol.value && !e.target.closest('th')) {
    activeSearchCol.value = null
  }
}

// Active filter states used for queries
const queryParams = ref({
  date_from: '',
  date_to: '',
  registration_code: '',
  room_code: '',
  user_id: '',
  action: '',
  component: '',
  search: '',
  sort_by: 'created_at',
  sort_dir: 'desc',
  page: 1,
  per_page: 30
})

// Modal Detail state
const isModalOpen = ref(false)
const selectedLog = ref(null)

// Debounce timer
let searchTimeout = null
let activityLogListenersActive = false
let activityLogWasDeactivated = false
let activityLogInstanceActive = false
let activityLogReady = false

function startActivityLogListeners() {
  if (activityLogListenersActive) return
  activityLogListenersActive = true
  window.addEventListener('keydown', handleTableKeydown)
  window.addEventListener('click', handleTableClickOutside)
}

function stopActivityLogListeners() {
  if (!activityLogListenersActive) return
  activityLogListenersActive = false
  window.removeEventListener('keydown', handleTableKeydown)
  window.removeEventListener('click', handleTableClickOutside)
}

// Dòng 493: mở từ nút "Lịch sử booking" -> lọc theo mã đăng ký trên đường dẫn, xem toàn bộ thời gian.
function applyRouteRegistrationFilter() {
  const code = route.query.registration_code
  if (!code) return false
  filterRegCode.value = String(code)
  quickDateFilter.value = 'all'
  filterDateFrom.value = ''
  filterDateTo.value = ''
  return true
}

watch(() => route.query.registration_code, (code) => {
  if (code && applyRouteRegistrationFilter() && activityLogReady) handleSearch()
})

onMounted(async () => {
  applyRouteRegistrationFilter()
  activityLogInstanceActive = true
  startActivityLogListeners()
  try {
    const res = await http.get('/system-date')
    if (res.data?.data?.system_date) {
      pmsSystemDate.value = res.data.data.system_date
    }
  } catch (e) {
    // fallback
  }
  activityLogReady = true
  if (activityLogInstanceActive) {
    activityLogWasDeactivated = false
    loadStats()
    handleSearch()
  }
})

useKeepAliveScroll()

onUnmounted(() => {
  activityLogInstanceActive = false
  stopActivityLogListeners()
})

onActivated(() => {
  activityLogInstanceActive = true
  startActivityLogListeners()
  if (activityLogWasDeactivated && activityLogReady) {
    activityLogWasDeactivated = false
    loadStats()
    // Dòng 404: giữ bộ lọc, trang đang xem và vị trí cuộn; chỉ làm mới dữ liệu ngầm
    loadLogs({ silent: true })
  }
})

onDeactivated(() => {
  activityLogInstanceActive = false
  activityLogWasDeactivated = true
  clearTimeout(searchTimeout)
  activeSearchCol.value = null
  stopActivityLogListeners()
})

// Set quick date preset
const setQuickDate = (val) => {
  quickDateFilter.value = val
  if (val === 'today') {
    filterDateFrom.value = getTodayString()
    filterDateTo.value = getTodayString()
  } else if (val === 'yesterday') {
    filterDateFrom.value = getTodayString(-1)
    filterDateTo.value = getTodayString(-1)
  } else if (val === 'last7days') {
    // 7 ngày tính cả ngày hệ thống hiện tại
    filterDateFrom.value = getTodayString(-6)
    filterDateTo.value = getTodayString()
  } else if (val === 'this_month') {
    filterDateFrom.value = getMonthStartString()
    filterDateTo.value = getTodayString()
  } else if (val === 'all') {
    filterDateFrom.value = ''
    filterDateTo.value = ''
  }
  handleSearch()
}

// Load metadata lists for filters
const loadStats = async () => {
  try {
    const res = await fetchActivityLogStats()
    if (res.data && res.data.success) {
      usersList.value = res.data.data.users_list || []
      componentsList.value = res.data.data.components_list || []
    }
  } catch (err) {
    console.error('Không thể tải thống kê logs', err)
  }
}

// Fetch logs from API
const loadLogs = async ({ silent = false } = {}) => {
  // Dòng 404: quay lại màn thì làm mới ngầm, không hiện vòng quay che bảng
  if (!silent) loading.value = true
  try {
    const res = await fetchActivityLogs(queryParams.value)
    if (res.data && res.data.success) {
      logs.value = res.data.data || []
      const meta = res.data.meta || {}
      currentPage.value = meta.current_page || 1
      lastPage.value = meta.last_page || 1
      totalItems.value = meta.total || 0
    }
  } catch (err) {
    console.error(err)
    if (!silent) uiStore.showToast('Không thể tải lịch sử thao tác', 'error')
  } finally {
    if (!silent) loading.value = false
  }
}

watch(filterDateFrom, (newVal) => {
  if (newVal && filterDateTo.value && newVal > filterDateTo.value) {
    filterDateTo.value = newVal
  }
})

// Người dùng tự chọn Từ ngày / Đến ngày: bỏ đánh dấu nút lọc nhanh không còn đúng
const handleManualDateChange = () => {
  const from = filterDateFrom.value
  const to = filterDateTo.value
  if (!from && !to) quickDateFilter.value = 'all'
  else if (from === getTodayString() && to === getTodayString()) quickDateFilter.value = 'today'
  else if (from === getTodayString(-1) && to === getTodayString(-1)) quickDateFilter.value = 'yesterday'
  else if (from === getTodayString(-6) && to === getTodayString()) quickDateFilter.value = 'last7days'
  else if (from === getMonthStartString() && to === getTodayString()) quickDateFilter.value = 'this_month'
  else quickDateFilter.value = ''
  handleSearch()
}

// Handle apply filters
const handleSearch = () => {
  if (filterDateFrom.value && filterDateTo.value && filterDateFrom.value > filterDateTo.value) {
    filterDateTo.value = filterDateFrom.value
  }
  queryParams.value.date_from = filterDateFrom.value
  queryParams.value.date_to = filterDateTo.value
  queryParams.value.registration_code = filterRegCode.value
  queryParams.value.room_code = filterRoomCode.value
  queryParams.value.user_id = filterUserId.value
  queryParams.value.action = filterAction.value
  queryParams.value.component = filterComponent.value
  queryParams.value.search = filterSearch.value
  queryParams.value.page = 1
  
  loadLogs()
}

const onDebouncedSearch = () => {
  clearTimeout(searchTimeout)
  searchTimeout = setTimeout(() => {
    handleSearch()
  }, 400)
}

// Clear all filter values
const handleResetFilters = () => {
  // Xóa bộ lọc: quay về xem tất cả
  quickDateFilter.value = 'all'
  filterDateFrom.value = ''
  filterDateTo.value = ''
  filterRegCode.value = ''
  filterRoomCode.value = ''
  filterUserId.value = ''
  filterAction.value = ''
  filterComponent.value = ''
  filterSearch.value = ''
  
  handleSearch()
}

// Sorting logic
const toggleSort = (field) => {
  if (queryParams.value.sort_by === field) {
    queryParams.value.sort_dir = queryParams.value.sort_dir === 'asc' ? 'desc' : 'asc'
  } else {
    queryParams.value.sort_by = field
    queryParams.value.sort_dir = 'desc'
  }
  queryParams.value.page = 1
  loadLogs()
}

// Pagination logic
const changePage = (page) => {
  if (page < 1 || page > lastPage.value) return
  queryParams.value.page = page
  loadLogs()
}

const handlePerPageChange = () => {
  queryParams.value.per_page = Number(perPage.value) || 30
  queryParams.value.page = 1
  loadLogs()
}

const jumpPageInput = ref('')
const handleJumpPage = () => {
  if (!jumpPageInput.value) return
  const p = Number(jumpPageInput.value)
  if (p && p >= 1 && p <= lastPage.value) {
    changePage(p)
  } else {
    uiStore.showToast(`Vui lòng nhập trang từ 1 đến ${lastPage.value}`, 'warning')
  }
  jumpPageInput.value = ''
}

// Chỉ hiển thị tối đa 3 số trang, phần còn lại dành cho ô ...
const visiblePages = computed(() => {
  const current = currentPage.value
  const total = lastPage.value
  if (total <= 3) {
    return Array.from({ length: total }, (_, i) => i + 1)
  }

  let start = current
  if (start + 2 > total) {
    start = Math.max(1, total - 2)
  }

  const pages = []
  for (let i = start; i <= Math.min(total, start + 2); i++) {
    pages.push(i)
  }
  return pages
})

// Action label translation matching HKT
const getActionLabel = (action) => {
  const map = {
    'Add': 'Add',
    'Modify': 'Modify',
    'Cancel': 'Cancel',
    'New': 'Add',
    'create': 'Add',
    'update': 'Modify',
    'delete': 'Cancel',
    'CheckIn': 'CheckIn',
    'CheckOut': 'CheckOut',
    'Payment': 'Payment',
    'Refund': 'Refund',
    'Lock': 'Lock',
    'Unlock': 'Unlock',
    'NoShow': 'NoShow',
    'DayClose': 'DayClose',
    'Inventory': 'Inventory',
    'login': 'Login',
    'logout': 'Logout',
    'login_failed': 'Login Failed',
  }
  return map[action] || action
}

// Action label styling
const getActionClass = (action) => {
  const base = 'px-2 py-0.5 rounded-full text-xs font-semibold inline-block text-center border whitespace-nowrap '
  const map = {
    'Add': 'bg-emerald-50 text-emerald-700 border-emerald-300',
    'Modify': 'bg-blue-50 text-blue-700 border-blue-300',
    'Cancel': 'bg-rose-50 text-rose-700 border-rose-300',
    'New': 'bg-emerald-50 text-emerald-700 border-emerald-300',
    'create': 'bg-emerald-50 text-emerald-700 border-emerald-300',
    'update': 'bg-blue-50 text-blue-700 border-blue-300',
    'delete': 'bg-rose-50 text-rose-700 border-rose-300',
    'CheckIn': 'bg-indigo-50 text-indigo-700 border-indigo-300',
    'CheckOut': 'bg-purple-50 text-purple-700 border-purple-300',
    'NoShow': 'bg-orange-50 text-orange-700 border-orange-300',
    'Lock': 'bg-amber-50 text-amber-800 border-amber-300',
    'Unlock': 'bg-teal-50 text-teal-700 border-teal-300',
    'Payment': 'bg-emerald-50 text-emerald-800 border-emerald-300',
    'Refund': 'bg-pink-50 text-pink-700 border-pink-300',
    'AddService': 'bg-cyan-50 text-cyan-700 border-cyan-300',
    'DeleteService': 'bg-rose-50 text-rose-700 border-rose-300',
    'DayClose': 'bg-violet-50 text-violet-700 border-violet-300',
    'Inventory': 'bg-amber-50 text-amber-700 border-amber-300',
    'login': 'bg-green-50 text-green-700 border-green-300',
    'logout': 'bg-slate-50 text-slate-700 border-slate-300',
    'login_failed': 'bg-red-50 text-red-700 border-red-300',
  }
  return base + (map[action] || 'bg-slate-50 text-slate-600 border-slate-300')
}

// Date formatter (Formats explicitly to Asia/Ho_Chi_Minh timezone)
const formatDateTime = (dateStr) => {
  if (!dateStr) return '-'
  try {
    const d = new Date(dateStr)
    if (isNaN(d.getTime())) return dateStr
    
    const formatter = new Intl.DateTimeFormat('en-US', {
      timeZone: 'Asia/Ho_Chi_Minh',
      year: 'numeric',
      month: '2-digit',
      day: '2-digit',
      hour: 'numeric',
      minute: '2-digit',
      second: '2-digit',
      hour12: false
    })
    
    const parts = formatter.formatToParts(d)
    const month = parts.find(p => p.type === 'month').value
    const day = parts.find(p => p.type === 'day').value
    const year = parts.find(p => p.type === 'year').value
    let hour = parts.find(p => p.type === 'hour').value
    const minute = parts.find(p => p.type === 'minute').value
    const second = parts.find(p => p.type === 'second').value
    
    if (hour.length === 1) hour = '0' + hour
    
    return `${day}/${month}/${year} ${hour}:${minute}:${second}`
  } catch (e) {
    return dateStr
  }
}

// Time only formatter (HH:mm)
const formatTimeOnly = (dateStr) => {
  if (!dateStr) return '-'
  try {
    const d = new Date(dateStr)
    if (isNaN(d.getTime())) return dateStr
    const h = String(d.getHours()).padStart(2, '0')
    const m = String(d.getMinutes()).padStart(2, '0')
    return `${h}:${m}`
  } catch (e) {
    return dateStr
  }
}

// Date only formatter (dd/mm/yyyy)
const formatDateOnly = (dateStr) => {
  if (!dateStr) return '-'
  try {
    const d = new Date(dateStr)
    if (isNaN(d.getTime())) return dateStr
    const day = String(d.getDate()).padStart(2, '0')
    const month = String(d.getMonth() + 1).padStart(2, '0')
    const year = d.getFullYear()
    return `${day}/${month}/${year}`
  } catch (e) {
    return dateStr
  }
}

// Details modal opener
const viewDetails = (log) => {
  selectedLog.value = log
  isModalOpen.value = true
}

// Parse user agent to simpler device format
const parseUserAgent = (ua) => {
  if (!ua) return 'Không rõ'
  if (ua.includes('Mobi') || ua.includes('Android') || ua.includes('iPhone')) {
    return 'Di động'
  }
  if (ua.includes('Windows')) {
    return 'PC (Windows)'
  }
  if (ua.includes('Macintosh')) {
    return 'PC (macOS)'
  }
  if (ua.includes('Linux')) {
    return 'PC (Linux)'
  }
  return 'Desktop/Browser'
}

// Format rich description with styled tags and highlights
const formatDescriptionHtml = (text) => {
  if (!text) return '-'
  
  // Escape basic HTML
  let escaped = text
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')

  // Replace arrow -> with bold colored arrow
  escaped = escaped.replace(/(-&gt;|➜|->)/g, '<span class="font-bold text-sky-600 mx-1">➜</span>')

  // Highlight bold prefix lines: * ... :
  escaped = escaped.replace(/^(\*\s*[^:\n]+:?)/gm, '<span class="font-bold text-slate-900">$1</span>')

  // Highlight bullet points: • ... :
  escaped = escaped.replace(/(•\s*[^:\n]+:)/g, '<span class="font-semibold text-slate-800">$1</span>')

  // Format line breaks
  escaped = escaped.replace(/\n/g, '<br/>')

  return escaped
}

// Checklist TC_HT_06 dòng 37: xuất file Excel .xlsx thật (mỗi cột 1 ô, tiêu đề đậm, mô tả xuống dòng).
// Lấy hết các trang theo bộ lọc hiện tại (API giới hạn 500 dòng/trang).
const EXPORT_PAGE_SIZE = 500
const EXPORT_MAX_ROWS = 20000
const handleExport = async () => {
  try {
    uiStore.showToast('Bắt đầu xuất dữ liệu...', 'info')
    const data = []
    let page = 1
    let lastPage = 1
    do {
      const res = await fetchActivityLogs({ ...queryParams.value, per_page: EXPORT_PAGE_SIZE, page })
      if (!res.data?.success) break
      data.push(...(res.data.data || []))
      lastPage = Number(res.data.meta?.last_page || 1)
      page += 1
    } while (page <= lastPage && data.length < EXPORT_MAX_ROWS)

    if (!data.length) {
      uiStore.showToast('Không có dữ liệu phù hợp để xuất', 'warning')
      return
    }
    // Dòng 542: xuất theo đúng các cột đang hiện và thứ tự user đã chọn.
    const table = buildActivityLogTable(data.slice(0, EXPORT_MAX_ROWS), logColumns.value, {
      time: log => log.created_time || formatTimeOnly(log.created_at),
      date: log => log.created_date || formatDateOnly(log.created_at),
      action: log => getActionLabel(log.action),
    })
    const res = await exportActivityLogsExcel(table)
    const blob = new Blob([res.data], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' })
    const link = document.createElement('a')
    const url = URL.createObjectURL(blob)
    link.setAttribute('href', url)
    link.setAttribute('download', `Lich_su_thao_tac_${getTodayString()}.xlsx`)
    link.style.visibility = 'hidden'
    document.body.appendChild(link)
    link.click()
    document.body.removeChild(link)
    URL.revokeObjectURL(url)
    uiStore.showToast('Xuất file thành công!', 'success')
  } catch (err) {
    console.error('Lỗi khi xuất Excel:', err)
    uiStore.showToast('Không thể xuất lịch sử thao tác', 'error')
  }
}
</script>

<template>
  <div class="relative p-4 bg-slate-50 h-full flex-1 flex flex-col overflow-y-auto overflow-x-hidden text-xs font-sans min-h-0">
    <LoadingOverlay :show="loading && logs.length === 0" />
    
    <!-- Quick Filter Chips Bar -->
    <div class="flex items-center gap-2 mb-3 flex-wrap shrink-0">
      <span class="text-xs font-semibold text-slate-500 uppercase tracking-wider mr-1">Lọc nhanh thời gian:</span>
      <button 
        v-for="chip in quickFilters" 
        :key="chip.value"
        @click="setQuickDate(chip.value)"
        class="px-3 py-1 rounded-full text-xs font-semibold transition-all duration-200 flex items-center gap-1.5 border cursor-pointer select-none"
        :class="quickDateFilter === chip.value 
          ? 'bg-sky-100 text-sky-800 border-sky-400 shadow-xs font-bold scale-[1.02]' 
          : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-100'"
      >
        <span>{{ chip.icon }}</span>
        <span>{{ chip.label }}</span>
      </button>
    </div>

    <!-- Filters Layout -->
    <div class="bg-white border border-slate-200 rounded-xl p-3.5 mb-3.5 shadow-2xs shrink-0">
      <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 lg:grid-cols-8 gap-2.5">
        <!-- Date From -->
        <div class="flex flex-col gap-1">
          <label class="font-semibold text-[#000000D9] text-xs">Từ ngày</label>
          <SingleDatePicker
            v-model="filterDateFrom"
            :start-date="pmsSystemDate"
            input-class="h-8 !border-slate-300"
            @change="handleManualDateChange"
          />
        </div>

        <!-- Date To -->
        <div class="flex flex-col gap-1">
          <label class="font-semibold text-[#000000D9] text-xs">Đến ngày</label>
          <SingleDatePicker
            v-model="filterDateTo"
            :start-date="pmsSystemDate"
            :min-date="filterDateFrom || null"
            input-class="h-8 !border-slate-300"
            @change="handleManualDateChange"
          />
        </div>

        <!-- Registration Code -->
        <div class="flex flex-col gap-1">
          <label class="font-semibold text-[#000000D9] text-xs">Mã đăng ký</label>
          <input 
            v-model="filterRegCode" 
            type="text" 
            placeholder="Mã đăng ký..."
            @input="onDebouncedSearch"
            class="border border-slate-300 rounded-lg px-2.5 py-1 h-8 focus:outline-none focus:ring-1 focus:ring-sky-400 font-normal text-[#000000D9] placeholder:text-[#A8B0BF] bg-white text-xs"
            @keyup.enter="handleSearch"
          />
        </div>

        <!-- Room Code -->
        <div class="flex flex-col gap-1">
          <label class="font-semibold text-[#000000D9] text-xs">Mã phòng</label>
          <input 
            v-model="filterRoomCode" 
            type="text" 
            placeholder="Mã phòng..."
            @input="onDebouncedSearch"
            class="border border-slate-300 rounded-lg px-2.5 py-1 h-8 focus:outline-none focus:ring-1 focus:ring-sky-400 font-normal text-[#000000D9] placeholder:text-[#A8B0BF] bg-white text-xs"
            @keyup.enter="handleSearch"
          />
        </div>

        <!-- Action Selection Dropdown -->
        <div class="flex flex-col gap-1">
          <label class="font-semibold text-[#000000D9] text-xs">Hành động</label>
          <select 
            v-model="filterAction"
            @change="handleSearch"
            class="border border-slate-300 rounded-lg px-2 py-1 h-8 focus:outline-none focus:ring-1 focus:ring-sky-400 font-normal text-[#000000D9] bg-white text-xs cursor-pointer"
          >
            <option value="">-- Tất cả hành động --</option>
            <option value="Add">Tạo mới (Add)</option>
            <option value="Modify">Cập nhật (Modify)</option>
            <option value="CheckIn">Nhận phòng (CheckIn)</option>
            <option value="CheckOut">Trả phòng (CheckOut)</option>
            <option value="Cancel">Hủy / Xóa (Cancel)</option>
            <option value="NoShow">Không đến (NoShow)</option>
            <option value="Lock">Khóa phòng (Lock)</option>
            <option value="Unlock">Mở khóa (Unlock)</option>
            <option value="Payment">Thanh toán (Payment)</option>
            <option value="Refund">Hoàn tiền (Refund)</option>
            <option value="DayClose">Sang ngày (DayClose)</option>
            <option value="Inventory">Kho bãi (Inventory)</option>
            <option value="Report">Xem báo cáo (Report)</option>
            <option value="Restore">Khôi phục (Restore)</option>
            <option value="login">Đăng nhập (Login)</option>
            <option value="logout">Đăng xuất (Logout)</option>
          </select>
        </div>

        <!-- User Selection Dropdown -->
        <div class="flex flex-col gap-1">
          <label class="font-semibold text-[#000000D9] text-xs">Người dùng</label>
          <select 
            v-model="filterUserId"
            @change="handleSearch"
            class="border border-slate-300 rounded-lg px-2 py-1 h-8 focus:outline-none focus:ring-1 focus:ring-sky-400 font-normal text-[#000000D9] bg-white text-xs cursor-pointer"
          >
            <option value="">-- Tất cả --</option>
            <option v-for="u in usersList" :key="u.user_id" :value="u.user_id">
              {{ u.user_name || 'User' }} ({{ u.employee_code || 'N/A' }})
            </option>
          </select>
        </div>

        <!-- Screen (Component) Selection Dropdown -->
        <div class="flex flex-col gap-1">
          <label class="font-semibold text-[#000000D9] text-xs">Phân hệ / Màn hình</label>
          <select 
            v-model="filterComponent"
            @change="handleSearch"
            class="border border-slate-300 rounded-lg px-2 py-1 h-8 focus:outline-none focus:ring-1 focus:ring-sky-400 font-normal text-[#000000D9] bg-white text-xs cursor-pointer"
          >
            <option value="">-- Tất cả --</option>
            <option v-for="c in componentsList" :key="c" :value="c">
              {{ c }}
            </option>
          </select>
        </div>

        <!-- Global Search -->
        <div class="flex flex-col gap-1">
          <label class="font-semibold text-[#000000D9] text-xs">Tìm kiếm chung</label>
          <input 
            v-model="filterSearch" 
            type="text" 
            placeholder="Nội dung bất kỳ..."
            @input="onDebouncedSearch"
            class="border border-slate-300 rounded-lg px-2.5 py-1 h-8 focus:outline-none focus:ring-1 focus:ring-sky-400 font-normal text-[#000000D9] placeholder:text-[#A8B0BF] bg-white text-xs"
            @keyup.enter="handleSearch"
          />
        </div>
      </div>

      <!-- Action buttons -->
      <div class="flex items-center justify-between gap-2 mt-3 pt-2.5 border-t border-slate-100">
        <div class="text-xs text-[#000000D9] font-semibold flex items-center gap-1.5">
          <span>📊 Tổng cộng: <strong class="text-sky-700 font-semibold">{{ totalItems }}</strong> thao tác</span>
        </div>
        <div class="flex items-center gap-2">
          <button 
            @click="handleResetFilters"
            class="btn-pms-secondary h-8 px-3 text-xs"
          >
            🔄 Hủy Lọc
          </button>
          <button 
            @click="handleSearch"
            :style="{ background: themeBg }"
            class="btn-pms-primary h-8 px-4 text-xs"
          >
            🔍 Tìm Kiếm
          </button>
          <div class="relative">
            <button
              type="button"
              @click.stop="isColumnSelectorOpen = !isColumnSelectorOpen"
              class="btn-pms-secondary h-8 px-3 text-xs"
              title="Sắp xếp và ẩn/hiện cột"
              data-testid="activity-log-column-button"
            >
              ⚙️ Cột
            </button>
            <div v-if="isColumnSelectorOpen" class="fixed inset-0 z-40 cursor-default" @click="isColumnSelectorOpen = false"></div>
            <div
              v-if="isColumnSelectorOpen"
              class="absolute right-0 top-full mt-1.5 w-60 bg-white border border-slate-200 rounded-lg shadow-xl z-50 py-1.5 max-h-80 overflow-y-auto"
              data-testid="activity-log-column-menu"
            >
              <div class="text-xs font-semibold text-slate-500 mb-1 px-3 border-b pb-1 select-none">Ẩn/Hiện và kéo thả đổi vị trí cột</div>
              <div
                v-for="col in logColumns"
                :key="col.key"
                class="px-3.5 py-1.5 hover:bg-slate-50 flex items-center gap-2 text-xs font-semibold text-slate-700 select-none cursor-grab active:cursor-grabbing"
                draggable="true"
                :data-column-key="col.key"
                @dragstart="onColDragStart(col.key)"
                @dragover.prevent
                @drop="onColDrop(col.key)"
              >
                <span class="text-slate-400 font-semibold cursor-grab text-xs leading-none">⋮⋮</span>
                <input type="checkbox" v-model="col.visible" class="rounded w-3.5 h-3.5 cursor-pointer" />
                <span class="flex-1 cursor-pointer" @click="col.visible = !col.visible">{{ col.label }}</span>
              </div>
            </div>
          </div>
          <button
            v-feature="['mgmt.activity_log.export', 'Xuất lịch sử thao tác']"
            @click="handleExport"
            class="btn-pms-secondary h-8 px-3.5 text-xs text-emerald-700 hover:text-emerald-800"
          >
            📥 Xuất Excel
          </button>
        </div>
      </div>
    </div>

    <!-- Data Table Container -->
    <div class="activity-table-scroll overflow-auto border border-slate-200 rounded-xl shadow-xs flex-1 min-h-[200px] max-h-full bg-white relative">
      <!-- Loading Overlay -->
      <div v-if="loading" class="absolute inset-0 bg-white/70 flex items-center justify-center z-10">
        <div class="flex flex-col items-center gap-2 bg-white p-4 rounded-xl shadow-lg border border-slate-100">
          <div class="w-8 h-8 rounded-full border-3 border-slate-200 border-t-sky-500 animate-spin"></div>
          <span class="font-semibold text-sky-700 text-xs">Đang tải lịch sử thao tác...</span>
        </div>
      </div>

      <table class="w-full text-left border-collapse text-xs">
        <thead>
          <tr class="bg-slate-100 border-b border-slate-200 text-[#000000D9] font-semibold select-none h-9 sticky top-0 z-20 shadow-2xs">
            <template v-for="col in visibleLogColumns" :key="col.key">
            <th v-if="col.key === 'id'" draggable="true" @dragstart="onColDragStart(col.key)" @dragover.prevent @drop="onColDrop(col.key)" title="Kéo để đổi vị trí cột" @click="toggleSort('id')" class="p-2 border border-slate-200 w-14 cursor-pointer hover:bg-slate-200 text-center align-middle whitespace-nowrap font-semibold text-[#000000D9]">
              ID <span v-if="queryParams.sort_by === 'id'" class="text-xs text-sky-600">{{ queryParams.sort_dir === 'asc' ? '▲' : '▼' }}</span>
            </th>
            <th v-if="col.key === 'time'" draggable="true" @dragstart="onColDragStart(col.key)" @dragover.prevent @drop="onColDrop(col.key)" title="Kéo để đổi vị trí cột" @click="toggleSort('created_at')" class="p-2 border border-slate-200 w-24 cursor-pointer hover:bg-slate-200 text-center align-middle whitespace-nowrap font-semibold text-[#000000D9]">
              Thời Gian <span v-if="queryParams.sort_by === 'created_at'" class="text-xs text-sky-600">{{ queryParams.sort_dir === 'asc' ? '▲' : '▼' }}</span>
            </th>
            <th v-if="col.key === 'userAgent'" draggable="true" @dragstart="onColDragStart(col.key)" @dragover.prevent @drop="onColDrop(col.key)" title="Kéo để đổi vị trí cột" class="p-2 border border-slate-200 w-44 text-center align-middle whitespace-nowrap font-semibold text-[#000000D9]">Trình Duyệt</th>
            <th v-if="col.key === 'screen'" draggable="true" @dragstart="onColDragStart(col.key)" @dragover.prevent @drop="onColDrop(col.key)" title="Kéo để đổi vị trí cột" class="p-2 border border-slate-200 w-28 text-center align-middle whitespace-nowrap font-semibold text-[#000000D9]">Màn Hình</th>
            <th v-if="col.key === 'user'" draggable="true" @dragstart="onColDragStart(col.key)" @dragover.prevent @drop="onColDrop(col.key)" title="Kéo để đổi vị trí cột" class="p-2 border border-slate-200 w-28 text-center align-middle whitespace-nowrap font-semibold text-[#000000D9]">Người Dùng</th>
            <th v-if="col.key === 'date'" draggable="true" @dragstart="onColDragStart(col.key)" @dragover.prevent @drop="onColDrop(col.key)" title="Kéo để đổi vị trí cột" class="p-2 border border-slate-200 w-24 text-center align-middle whitespace-nowrap font-semibold text-[#000000D9]">Ngày Thao Tác</th>
            <th v-if="col.key === 'action'" draggable="true" @dragstart="onColDragStart(col.key)" @dragover.prevent @drop="onColDrop(col.key)" title="Kéo để đổi vị trí cột" @click="toggleSort('action')" class="p-2 border border-slate-200 w-24 cursor-pointer hover:bg-slate-200 text-center align-middle whitespace-nowrap font-semibold text-[#000000D9]">
              Hành Động <span v-if="queryParams.sort_by === 'action'" class="text-xs text-sky-600">{{ queryParams.sort_dir === 'asc' ? '▲' : '▼' }}</span>
            </th>

            <!-- Cột Mã Đăng Ký kèm icon tìm kiếm -->
            <th v-if="col.key === 'regCode'" draggable="true" @dragstart="onColDragStart(col.key)" @dragover.prevent @drop="onColDrop(col.key)" title="Kéo để đổi vị trí cột" class="p-2 border border-slate-200 w-32 text-center align-middle whitespace-nowrap relative font-semibold text-[#000000D9]">
              <div class="flex items-center justify-center gap-1.5">
                <span>Mã Đăng Ký</span>
                <button 
                  type="button" 
                  @click.stop="toggleSearchCol('regCode')" 
                  class="p-0.5 rounded transition-colors cursor-pointer"
                  :class="filterRegCode ? 'text-sky-600 bg-sky-100' : 'text-slate-400 hover:text-slate-600'"
                  title="Tìm Mã Đăng Ký"
                >
                  <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" /></svg>
                </button>
              </div>
              <div v-if="activeSearchCol === 'regCode'" class="absolute left-1/2 -translate-x-1/2 top-full mt-1 z-30 bg-white border border-slate-300 rounded-lg shadow-lg p-1.5 w-44 text-left">
                <div class="flex items-center gap-1">
                  <input 
                    v-model="filterRegCode" 
                    placeholder="Tìm mã ĐK..." 
                    @input="onDebouncedSearch"
                    @keyup.enter="handleSearch"
                    class="w-full text-xs px-2 py-1 border border-slate-200 rounded focus:border-sky-500 outline-none font-normal text-[#000000D9] placeholder:text-[#A8B0BF]"
                    autofocus
                  />
                  <button v-if="filterRegCode" @click="filterRegCode = ''; handleSearch()" class="text-slate-400 hover:text-slate-600 px-1 text-xs">✕</button>
                </div>
              </div>
            </th>

            <!-- Cột Mã Phòng kèm icon tìm kiếm -->
            <th v-if="col.key === 'roomCode'" draggable="true" @dragstart="onColDragStart(col.key)" @dragover.prevent @drop="onColDrop(col.key)" title="Kéo để đổi vị trí cột" class="p-2 border border-slate-200 w-32 text-center align-middle whitespace-nowrap relative font-semibold text-[#000000D9]">
              <div class="flex items-center justify-center gap-1.5">
                <span>Mã Phòng</span>
                <button 
                  type="button" 
                  @click.stop="toggleSearchCol('roomCode')" 
                  class="p-0.5 rounded transition-colors cursor-pointer"
                  :class="filterRoomCode ? 'text-sky-600 bg-sky-100' : 'text-slate-400 hover:text-slate-600'"
                  title="Tìm Mã Phòng"
                >
                  <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" /></svg>
                </button>
              </div>
              <div v-if="activeSearchCol === 'roomCode'" class="absolute left-1/2 -translate-x-1/2 top-full mt-1 z-30 bg-white border border-slate-300 rounded-lg shadow-lg p-1.5 w-44 text-left">
                <div class="flex items-center gap-1">
                  <input 
                    v-model="filterRoomCode" 
                    placeholder="Tìm mã phòng..." 
                    @input="onDebouncedSearch"
                    @keyup.enter="handleSearch"
                    class="w-full text-xs px-2 py-1 border border-slate-200 rounded focus:border-sky-500 outline-none font-normal text-[#000000D9] placeholder:text-[#A8B0BF]"
                    autofocus
                  />
                  <button v-if="filterRoomCode" @click="filterRoomCode = ''; handleSearch()" class="text-slate-400 hover:text-slate-600 px-1 text-xs">✕</button>
                </div>
              </div>
            </th>

            <!-- Cột Mô Tả kèm icon tìm kiếm -->
            <th v-if="col.key === 'description'" draggable="true" @dragstart="onColDragStart(col.key)" @dragover.prevent @drop="onColDrop(col.key)" title="Kéo để đổi vị trí cột" class="p-2 border border-slate-200 min-w-[360px] text-center align-middle relative font-semibold text-[#000000D9]">
              <div class="flex items-center justify-center gap-1.5">
                <span>Mô Tả</span>
                <button 
                  type="button" 
                  @click.stop="toggleSearchCol('description')" 
                  class="p-0.5 rounded transition-colors cursor-pointer"
                  :class="filterSearch ? 'text-sky-600 bg-sky-100' : 'text-slate-400 hover:text-slate-600'"
                  title="Tìm Mô Tả"
                >
                  <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" /></svg>
                </button>
              </div>
              <div v-if="activeSearchCol === 'description'" class="absolute left-1/2 -translate-x-1/2 top-full mt-1 z-30 bg-white border border-slate-300 rounded-lg shadow-lg p-1.5 w-64 text-left">
                <div class="flex items-center gap-1">
                  <input 
                    v-model="filterSearch" 
                    placeholder="Tìm nội dung mô tả..." 
                    @input="onDebouncedSearch"
                    @keyup.enter="handleSearch"
                    class="w-full text-xs px-2 py-1 border border-slate-200 rounded focus:border-sky-500 outline-none font-normal text-[#000000D9] placeholder:text-[#A8B0BF]"
                    autofocus
                  />
                  <button v-if="filterSearch" @click="filterSearch = ''; handleSearch()" class="text-slate-400 hover:text-slate-600 px-1 text-xs">✕</button>
                </div>
              </div>
            </th>

            <th v-if="col.key === 'detail'" draggable="true" @dragstart="onColDragStart(col.key)" @dragover.prevent @drop="onColDrop(col.key)" title="Kéo để đổi vị trí cột" class="p-2 border border-slate-200 text-center align-middle w-20 whitespace-nowrap font-semibold text-[#000000D9]">Chi Tiết</th>
            </template>
          </tr>
        </thead>
        <tbody>
          <tr 
            v-for="log in logs" 
            :key="log.id" 
            class="border-b border-slate-200 hover:bg-sky-50/50 transition-colors font-normal text-[#000000D9]"
          >
            <template v-for="col in visibleLogColumns" :key="col.key">
            <td v-if="col.key === 'id'" class="p-2.5 text-center font-mono text-slate-500">{{ log.id }}</td>
            <td v-if="col.key === 'time'" class="p-2.5 text-center whitespace-nowrap font-mono text-[#000000D9]">
              {{ log.created_time || formatTimeOnly(log.created_at) }}
            </td>
            <td v-if="col.key === 'userAgent'" class="p-2.5 text-left text-xs break-words max-w-[200px]" :title="log.user_agent">
              <span class="line-clamp-3 select-all hover:line-clamp-none transition-all font-mono leading-tight text-slate-500">{{ log.user_agent || '-' }}</span>
            </td>
            <td v-if="col.key === 'screen'" class="p-2.5 text-center whitespace-nowrap text-[#000000D9]">
              {{ log.component || '-' }}
            </td>
            <td v-if="col.key === 'user'" class="p-2.5 text-center whitespace-nowrap text-[#000000D9]">
              {{ log.employee_code || log.user_name || 'admin' }}
            </td>
            <td v-if="col.key === 'date'" class="p-2.5 text-center whitespace-nowrap font-mono text-[#000000D9]">
              {{ log.created_date || formatDateOnly(log.created_at) }}
            </td>
            <td v-if="col.key === 'action'" class="p-2.5 text-center whitespace-nowrap">
              <span :class="getActionClass(log.action)">{{ getActionLabel(log.action) }}</span>
            </td>
            <td v-if="col.key === 'regCode'" class="p-2.5 font-mono text-center whitespace-nowrap text-[#000000D9]">
              {{ log.booking_code || '-' }}
            </td>
            <td v-if="col.key === 'roomCode'" class="p-2.5 font-mono text-center whitespace-normal break-words [overflow-wrap:anywhere] min-w-[110px] max-w-[220px] text-[#000000D9]" data-testid="activity-log-room-code">
              {{ log.room_number || '-' }}
            </td>
            <td v-if="col.key === 'description'" class="p-2.5 text-[#000000D9] whitespace-pre-wrap leading-relaxed text-xs">
              <div v-html="formatDescriptionHtml(log.description)"></div>
            </td>
            <td v-if="col.key === 'detail'" class="p-2.5 text-center whitespace-nowrap">
              <button 
                v-if="log.old_values || log.new_values"
                @click="viewDetails(log)"
                :style="{ background: themeBg }"
                class="px-2.5 py-1 text-white rounded-md text-xs font-semibold border-none cursor-pointer transition-all shadow-2xs hover:brightness-110"
              >
                Chi tiết
              </button>
              <span v-else class="text-slate-400 font-normal">-</span>
            </td>
            </template>
          </tr>

          <tr v-if="logs.length === 0 && !loading">
            <td :colspan="visibleLogColumns.length" class="p-16 text-center text-slate-400 text-xs font-normal">
              Không tìm thấy lịch sử thao tác nào phù hợp với bộ lọc.
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <!-- Pagination Footer -->
    <div v-if="totalItems > 0" class="flex flex-wrap items-center justify-between mt-3 gap-3 select-none shrink-0 border-t border-slate-200 pt-3">
      <!-- Left: Records info & Per page selector -->
      <div class="flex items-center gap-3 text-xs text-[#000000D9] font-semibold">
        <div>
          Hiển thị <span class="font-semibold text-[#000000D9]">{{ logs.length }}</span> / <span class="font-semibold text-[#000000D9]">{{ totalItems }}</span> bản ghi
          <span v-if="lastPage > 1"> (Trang <span class="font-semibold text-sky-700">{{ currentPage }}</span> / {{ lastPage }})</span>
        </div>
        <div class="h-3.5 w-[1px] bg-slate-300"></div>
        <div class="flex items-center gap-1.5">
          <label class="text-slate-500 font-normal">Hiển thị:</label>
          <select 
            v-model="perPage" 
            @change="handlePerPageChange" 
            class="border border-slate-300 rounded-md px-2 py-0.5 text-xs font-semibold text-[#000000D9] bg-white focus:outline-none focus:ring-1 focus:ring-sky-500 cursor-pointer shadow-2xs"
          >
            <option :value="30">30 dòng / trang</option>
            <option :value="50">50 dòng / trang</option>
            <option :value="100">100 dòng / trang</option>
            <option :value="200">200 dòng / trang</option>
          </select>
        </div>
      </div>

      <!-- Right: Pagination Buttons & Jump to page -->
      <div v-if="lastPage > 1" class="flex items-center gap-1.5">
        <!-- Đầu trang << -->
        <button 
          @click="changePage(1)" 
          :disabled="currentPage === 1"
          class="h-7 min-w-[28px] px-1.5 border border-slate-300 rounded-md text-xs font-semibold text-slate-600 bg-white hover:bg-slate-50 cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed transition-colors"
          title="Về trang đầu (1)"
        >
          &laquo;
        </button>

        <!-- Trước < -->
        <button 
          @click="changePage(currentPage - 1)" 
          :disabled="currentPage === 1"
          class="h-7 min-w-[28px] px-1.5 border border-slate-300 rounded-md text-xs font-semibold text-slate-600 bg-white hover:bg-slate-50 cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed transition-colors"
          title="Trang trước"
        >
          &lsaquo;
        </button>

        <!-- Các số trang (tối đa 3 trang) -->
        <button 
          v-for="page in visiblePages" 
          :key="page"
          @click="changePage(page)"
          class="h-7 min-w-[28px] px-2 border rounded-md text-xs font-semibold cursor-pointer transition-all"
          :class="currentPage === page ? 'border-sky-500 text-white font-bold shadow-xs' : 'border-slate-300 text-slate-600 bg-white hover:bg-slate-50'"
          :style="currentPage === page ? { background: themeBg } : {}"
        >
          {{ page }}
        </button>

        <!-- Ô ... nhập số trang tự động fill nhảy trang -->
        <input 
          v-if="lastPage > 3"
          type="number" 
          v-model="jumpPageInput" 
          :min="1" 
          :max="lastPage"
          @keyup.enter="handleJumpPage"
          @change="handleJumpPage"
          placeholder="..."
          class="h-7 w-9 text-center border border-slate-300 rounded-md text-xs font-semibold text-[#000000D9] bg-white hover:border-sky-400 focus:outline-none focus:ring-1 focus:ring-sky-500 shadow-2xs"
          :title="`Nhập số trang muốn đến (1 - ${lastPage}) rồi Enter`"
        />

        <!-- Sau > -->
        <button 
          @click="changePage(currentPage + 1)" 
          :disabled="currentPage === lastPage"
          class="h-7 min-w-[28px] px-1.5 border border-slate-300 rounded-md text-xs font-semibold text-slate-600 bg-white hover:bg-slate-50 cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed transition-colors"
          title="Trang sau"
        >
          &rsaquo;
        </button>

        <!-- Cuối trang >> -->
        <button 
          @click="changePage(lastPage)" 
          :disabled="currentPage === lastPage"
          class="h-7 min-w-[28px] px-1.5 border border-slate-300 rounded-md text-xs font-semibold text-slate-600 bg-white hover:bg-slate-50 cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed transition-colors"
          :title="`Đến trang cuối (${lastPage})`"
        >
          &raquo;
        </button>
      </div>
    </div>

    <!-- Modals: View Changes JSON Diff -->
    <div 
      v-if="isModalOpen" 
      class="fixed inset-0 z-[1000] flex items-center justify-center bg-black/60 backdrop-blur-xs p-4"
    >
      <div class="bg-white rounded-xl w-full max-w-4xl shadow-2xl overflow-hidden border border-slate-200 animate-in max-h-[90vh] flex flex-col">
        <!-- Modal Header -->
        <div :style="{ background: themeBg }" class="px-5 py-3.5 flex items-center justify-between text-white shrink-0 shadow-xs">
          <div class="flex items-center gap-2.5">
            <span class="px-2.5 py-0.5 bg-white/20 text-white rounded-md text-xs font-semibold uppercase">Log #{{ selectedLog?.id }}</span>
            <h2 class="text-xs font-semibold tracking-wide">Chi Tiết Thay Đổi Dữ Liệu</h2>
          </div>
          <button @click="isModalOpen = false" class="text-white/80 hover:text-white bg-transparent border-none cursor-pointer text-lg font-bold leading-none">✕</button>
        </div>

        <!-- Modal Info Bar -->
        <div class="bg-slate-50 border-b border-slate-200 p-4 grid grid-cols-2 sm:grid-cols-6 gap-3 text-xs font-normal text-[#000000D9] shrink-0">
          <div>
            <span class="text-slate-400 block text-xs uppercase font-semibold">Thời gian</span>
            <strong class="font-semibold text-[#000000D9]">{{ formatDateTime(selectedLog?.created_at) }}</strong>
          </div>
          <div>
            <span class="text-slate-400 block text-xs uppercase font-semibold">Người thực hiện</span>
            <strong class="font-semibold text-[#000000D9]">{{ selectedLog?.user_name }}</strong>
            <div class="text-xs text-slate-500 font-normal">Mã NV: {{ selectedLog?.employee_code || 'N/A' }}</div>
          </div>
          <div>
            <span class="text-slate-400 block text-xs uppercase font-semibold">Hành động</span>
            <span :class="getActionClass(selectedLog?.action)">{{ getActionLabel(selectedLog?.action) }}</span>
          </div>
          <div>
            <span class="text-slate-400 block text-xs uppercase font-semibold">Màn hình</span>
            <strong class="font-semibold text-[#000000D9]">{{ selectedLog?.component || selectedLog?.module_label || selectedLog?.module }}</strong>
          </div>
          <div>
            <span class="text-slate-400 block text-xs uppercase font-semibold">Mã đăng ký</span>
            <strong class="font-mono font-semibold text-[#000000D9]">{{ selectedLog?.booking_code || '-' }}</strong>
          </div>
          <div>
            <span class="text-slate-400 block text-xs uppercase font-semibold">Mã phòng</span>
            <strong class="font-mono font-semibold text-[#000000D9]">{{ selectedLog?.room_number || '-' }}</strong>
          </div>
        </div>

        <!-- Modal Body: Mô tả & Diff Values -->
        <div class="p-4 overflow-y-auto flex-1 flex flex-col gap-4 text-xs">
          <!-- Mô tả đầy đủ -->
          <div class="bg-sky-50/50 border border-sky-100 rounded-lg p-3.5">
            <span class="text-sky-900 font-semibold block mb-1">Mô tả nghiệp vụ:</span>
            <div class="text-[#000000D9] whitespace-pre-wrap leading-relaxed font-normal text-xs" v-html="formatDescriptionHtml(selectedLog?.description)"></div>
          </div>

          <!-- Checklist TC_HT_06 dòng 36: bảng thay đổi dễ đọc (chỉ các trường thay đổi), không hiện JSON kỹ thuật -->
          <div class="border border-slate-200 rounded-lg overflow-hidden">
            <table class="w-full border-collapse text-xs" data-testid="activity-log-changes">
              <thead>
                <tr class="bg-slate-100 text-[#000000D9] font-semibold">
                  <th class="p-2 border border-slate-200 text-left w-1/4">Thông tin</th>
                  <th class="p-2 border border-slate-200 text-left">Giá trị trước</th>
                  <th class="p-2 border border-slate-200 text-left">Giá trị sau</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in (selectedLog?.changes || [])" :key="row.field" class="align-top">
                  <td class="p-2 border border-slate-200 font-semibold text-[#000000D9]">{{ row.label }}</td>
                  <td class="p-2 border border-slate-200 text-rose-700 whitespace-pre-wrap break-words" data-no-translate>{{ row.before || '—' }}</td>
                  <td class="p-2 border border-slate-200 text-emerald-700 whitespace-pre-wrap break-words" data-no-translate>{{ row.after || '—' }}</td>
                </tr>
                <tr v-if="!(selectedLog?.changes || []).length">
                  <td colspan="3" class="p-3 text-center text-[#A8B0BF] border border-slate-200">Không có thay đổi dữ liệu cần hiển thị</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- Modal Footer -->
        <div class="bg-slate-50 border-t border-slate-200 px-5 py-3 flex justify-end shrink-0">
          <button 
            @click="isModalOpen = false"
            class="btn-pms-close text-xs"
          >
            Đóng
          </button>
        </div>
      </div>
    </div>

  </div>
</template>

<style scoped>
pre {
  white-space: pre-wrap;
  word-break: break-word;
}

/* Thanh cuộn luôn hiển thị (không bị ẩn kiểu overlay trên một số máy/trình duyệt) */
.activity-table-scroll {
  scrollbar-gutter: stable;
}
.activity-table-scroll::-webkit-scrollbar {
  width: 12px;
  height: 12px;
}
.activity-table-scroll::-webkit-scrollbar-track {
  background: #f1f5f9;
  border-left: 1px solid #e2e8f0;
}
.activity-table-scroll::-webkit-scrollbar-thumb {
  background: #94a3b8;
  border-radius: 6px;
  border: 2px solid #f1f5f9;
}
.activity-table-scroll::-webkit-scrollbar-thumb:hover {
  background: #64748b;
}
@supports not selector(::-webkit-scrollbar) {
  .activity-table-scroll {
    scrollbar-width: auto;
    scrollbar-color: #94a3b8 #f1f5f9;
  }
}
</style>
