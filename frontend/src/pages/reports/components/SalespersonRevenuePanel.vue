<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import {
  ChevronsDownUp,
  ChevronsUpDown,
  Download,
  LoaderCircle,
  Minus,
  Play,
  Plus,
  Printer,
} from '@lucide/vue'
import ReportDateRangePicker from '@/components/ReportDateRangePicker.vue'

const props = defineProps({
  tab: { type: Object, required: true },
  report: { type: Object, default: null },
  systemDate: { type: String, default: '' },
  salespersons: { type: Array, default: () => [] },
  loading: { type: Boolean, default: false },
  exporting: { type: Boolean, default: false },
})

const emit = defineEmits(['execute', 'export-excel', 'open-booking', 'switch-print-view'])

const panelRoot = ref(null)
const salespersonSearch = ref('')
const expandedMap = reactive({})

const integerFormatter = new Intl.NumberFormat('en-US', {
  minimumFractionDigits: 0,
  maximumFractionDigits: 0,
})

const percentFormatter = new Intl.NumberFormat('en-US', {
  minimumFractionDigits: 2,
  maximumFractionDigits: 2,
})

const toNumber = (value) => {
  const num = Number(value)
  return Number.isFinite(num) ? num : 0
}

const formatInteger = (value) => integerFormatter.format(Math.round(toNumber(value)))

const formatPercent = (value) => `${percentFormatter.format(toNumber(value))}%`

const formatDateDmy = (value) => {
  const raw = String(value ?? '').trim()
  if (!raw) return ''
  if (/^\d{2}\/\d{2}\/\d{4}$/.test(raw)) return raw
  const isoMatch = raw.match(/^(\d{4})-(\d{2})-(\d{2})/)
  if (isoMatch) return `${isoMatch[3]}/${isoMatch[2]}/${isoMatch[1]}`
  return raw
}

const normalizeSalespersonKey = (value) => String(value ?? '').trim().toLowerCase()

const normalizeSearchText = (value) => String(value ?? '')
  .normalize('NFD')
  .replace(/[\u0300-\u036f]/g, '')
  .replace(/đ/g, 'd')
  .replace(/Đ/g, 'D')
  .toLowerCase()
  .trim()

const fromDate = computed({
  get: () => props.tab?.parameters?.p_from_date || '',
  set: (value) => {
    if (props.tab?.parameters) props.tab.parameters.p_from_date = value
  },
})

const toDate = computed({
  get: () => props.tab?.parameters?.p_to_date || '',
  set: (value) => {
    if (props.tab?.parameters) props.tab.parameters.p_to_date = value
  },
})

const filterMode = computed({
  get: () => {
    const raw = String(props.tab?.parameters?.p_filter_mode ?? '1')
    return raw === '2' ? '2' : '1'
  },
  set: (value) => {
    if (props.tab?.parameters) props.tab.parameters.p_filter_mode = String(value === '2' ? '2' : '1')
  },
})

const selectedSalesperson = computed({
  get: () => String(props.tab?.parameters?.p_sales_person ?? ''),
  set: (value) => {
    if (props.tab?.parameters) props.tab.parameters.p_sales_person = String(value ?? '')
  },
})

const isDateRequired = computed(() => {
  const schema = props.report?.parameter_ui_schema || props.tab?.report?.parameter_ui_schema || []
  const dateField = schema.find(item => item.name === 'p_from_date')
  return dateField ? Boolean(dateField.required) : true
})

const salespersonOptions = computed(() => {
  const raw = Array.isArray(props.salespersons) ? props.salespersons : []
  const seen = new Set()
  const items = []
  for (const option of raw) {
    const value = option && typeof option === 'object'
      ? String(option.value ?? option.username ?? option.code ?? '').trim()
      : String(option ?? '').trim()
    const label = option && typeof option === 'object'
      ? String(option.label ?? option.name ?? value).trim()
      : value
    if (!value || seen.has(value)) continue
    seen.add(value)
    items.push({ value, label: label || value })
  }
  return items
})

const filteredSalespersons = computed(() => {
  const query = normalizeSearchText(salespersonSearch.value)
  if (!query) return salespersonOptions.value
  return salespersonOptions.value.filter(option => (
    normalizeSearchText(option.label).includes(query)
    || normalizeSearchText(option.value).includes(query)
  ))
})

const selectedSalespersonLabel = computed(() => {
  const current = selectedSalesperson.value
  if (!current) return 'Tất cả'
  const match = salespersonOptions.value.find(item => item.value === current)
  return match ? match.label : current
})

const chooseSalesperson = (value, event) => {
  selectedSalesperson.value = value
  salespersonSearch.value = ''
  const details = event?.target?.closest?.('details[data-salesperson-dropdown]')
  if (details) details.open = false
}

const clearSalesperson = () => {
  selectedSalesperson.value = ''
  salespersonSearch.value = ''
}

const closeSalespersonDropdown = (event) => {
  if (event.type === 'keydown' && event.key !== 'Escape') return
  for (const details of panelRoot.value?.querySelectorAll('details[data-salesperson-dropdown][open]') ?? []) {
    if (event.type === 'keydown' || !details.contains(event.target)) {
      details.open = false
      salespersonSearch.value = ''
    }
  }
}

const summaryRows = computed(() => (
  Array.isArray(props.tab?.dataset?.rows) ? props.tab.dataset.rows : []
))

const allDetailRows = computed(() => (
  Array.isArray(props.tab?.dataset?.detail_rows) ? props.tab.dataset.detail_rows : []
))

const hasDataset = computed(() => Boolean(props.tab?.dataset))

const rowKey = (row) => normalizeSalespersonKey(row?.SalesPersonCode ?? row?.SalesPersonName ?? '')

const salespersonDisplayName = (row) => (
  String(row?.SalesPersonName || row?.SalesPersonCode || '').trim() || 'Chưa phân công'
)

const detailsBySalesperson = computed(() => {
  const grouped = new Map()
  for (const detail of allDetailRows.value) {
    const key = normalizeSalespersonKey(detail?.SalesPersonCode ?? detail?.SalesPersonName ?? '')
    if (!grouped.has(key)) grouped.set(key, [])
    grouped.get(key).push(detail)
  }
  return grouped
})

const detailsForRow = (row) => detailsBySalesperson.value.get(rowKey(row)) || []

const isExpanded = (key) => Boolean(expandedMap[key])

const toggleExpand = (key) => {
  expandedMap[key] = !expandedMap[key]
}

const allExpanded = computed(() => (
  summaryRows.value.length > 0 && summaryRows.value.every(row => Boolean(expandedMap[rowKey(row)]))
))

const toggleExpandAll = () => {
  const next = !allExpanded.value
  for (const row of summaryRows.value) {
    expandedMap[rowKey(row)] = next
  }
}

const detailSubtotalForRow = (row) => {
  const details = detailsForRow(row)
  let roomNights = 0
  let focRoomNights = 0
  let huRoomNights = 0
  let originalAmount = 0
  let roomRevenue = 0
  let fbRevenue = 0
  let otherRevenue = 0
  let totalRevenue = 0
  let adults = 0
  let children = 0

  for (const item of details) {
    const rn = toNumber(item.RoomNights)
    const foc = toNumber(item.FocRoomNights)
    const hu = toNumber(item.HuRoomNights)
    const itemRoomRev = toNumber(item.RoomRevenue)
    const paid = Math.max(0, rn - foc - hu)
    const itemOriginal = item.OriginalAmount !== undefined && item.OriginalAmount !== null
      ? toNumber(item.OriginalAmount)
      : (toNumber(item.RackADR ?? item.ArrOriginal) * paid)

    roomNights += rn
    focRoomNights += foc
    huRoomNights += hu
    originalAmount += itemOriginal
    roomRevenue += itemRoomRev
    fbRevenue += toNumber(item.FbRevenue)
    otherRevenue += toNumber(item.OtherRevenue)
    totalRevenue += toNumber(item.TotalRevenue)
    adults += toNumber(item.Adults ?? item.AdultQty)
    children += toNumber(item.Children ?? item.ChildQty)
  }

  const paidNights = Math.max(0, roomNights - focRoomNights - huRoomNights)
  const actualAdr = roomNights > 0
    ? Math.round(roomRevenue / roomNights)
    : toNumber(row?.ActualADR ?? row?.Arr)
  const rackAdr = paidNights > 0 && originalAmount > 0
    ? Math.round(originalAmount / paidNights)
    : toNumber(row?.RackADR ?? row?.ArrOriginal)

  return {
    count: details.length,
    roomNights,
    rackAdr,
    actualAdr,
    roomRevenue,
    fbRevenue,
    otherRevenue,
    totalRevenue,
    adults,
    children,
  }
}

const grandTotals = computed(() => {
  const provided = props.tab?.dataset?.totals
  let roomNights = 0
  let focRoomNights = 0
  let huRoomNights = 0
  let occupancyRate = 0
  let roomAvailable = 0
  let hasRoomAvailable = false
  let roomRevenue = 0
  let originalAmount = 0
  let totalRevenue = 0
  let revWithoutTax = 0

  for (const row of summaryRows.value) {
    const rn = toNumber(row.RoomNights)
    const foc = toNumber(row.FocRoomNights)
    const hu = toNumber(row.HuRoomNights)
    const paid = Math.max(0, rn - foc - hu)
    const rowRoomRev = row.RoomRevenue !== undefined && row.RoomRevenue !== null
      ? toNumber(row.RoomRevenue)
      : toNumber(row.ActualADR ?? row.Arr) * rn
    const rowOriginal = row.OriginalAmount !== undefined && row.OriginalAmount !== null
      ? toNumber(row.OriginalAmount)
      : toNumber(row.RackADR ?? row.ArrOriginal) * paid

    if (row.RoomAvailable !== undefined && row.RoomAvailable !== null && toNumber(row.RoomAvailable) > 0) {
      hasRoomAvailable = true
      roomAvailable = Math.max(roomAvailable, toNumber(row.RoomAvailable))
    }

    roomNights += rn
    focRoomNights += foc
    huRoomNights += hu
    occupancyRate += toNumber(row.OccupancyRate)
    roomRevenue += rowRoomRev
    originalAmount += rowOriginal
    totalRevenue += toNumber(row.TotalRevenue)
    revWithoutTax += toNumber(row.RevWithoutTax ?? row.TotalRevenueWithoutTax ?? row.TotalRevenue)
  }

  const paidNights = Math.max(0, roomNights - focRoomNights - huRoomNights)
  const fallbackActualAdr = roomNights > 0 ? Math.round(roomRevenue / roomNights) : 0
  const fallbackRackAdr = paidNights > 0 ? Math.round(originalAmount / paidNights) : 0
  const computedOccupancyRate = hasRoomAvailable && roomAvailable > 0
    ? Number(((roomNights * 100) / roomAvailable).toFixed(2))
    : Number(occupancyRate.toFixed(2))

  return {
    RoomNights: provided?.RoomNights ?? roomNights,
    FocRoomNights: provided?.FocRoomNights ?? focRoomNights,
    OccupancyRate: provided?.OccupancyRate ?? computedOccupancyRate,
    RackADR: provided?.RackADR ?? fallbackRackAdr,
    ActualADR: provided?.ActualADR ?? fallbackActualAdr,
    TotalRevenue: provided?.TotalRevenue ?? totalRevenue,
    RevWithoutTax: provided?.RevWithoutTax ?? revWithoutTax,
  }
})

const handleBookingDblClick = (bookingCode, event) => {
  const code = String(bookingCode || '').trim()
  if (!code) return
  if (event?.ctrlKey || event?.metaKey) {
    emit('open-booking', { bookingCode: code, openInNewTab: true })
    return
  }
  emit('open-booking', code)
}

watch(() => props.tab?.dataset, () => {
  const validKeys = new Set(summaryRows.value.map(row => rowKey(row)))
  for (const key of Object.keys(expandedMap)) {
    if (!validKeys.has(key)) delete expandedMap[key]
  }
})

onMounted(() => {
  window.addEventListener('pointerdown', closeSalespersonDropdown, true)
  window.addEventListener('keydown', closeSalespersonDropdown)
})

onBeforeUnmount(() => {
  window.removeEventListener('pointerdown', closeSalespersonDropdown, true)
  window.removeEventListener('keydown', closeSalespersonDropdown)
})
</script>

<template>
  <div ref="panelRoot" class="flex min-h-0 min-w-0 flex-1 flex-col bg-white text-xs text-[#000000D9]">
    <!-- Horizontal Filter & Action Toolbar (matches H632, no time filter) -->
    <div class="flex shrink-0 flex-wrap items-center justify-between gap-2 border-b border-slate-200 bg-slate-50 px-4 py-2">
      <div class="flex flex-wrap items-center gap-3">
        <div class="flex items-center gap-2">
          <span class="whitespace-nowrap text-xs font-semibold text-[#000000D9]">
            Chọn ngày <span v-if="isDateRequired" class="text-red-500">*</span>
          </span>
          <div class="min-w-[210px] [&>div]:mt-0 [&_button]:h-8 [&_button]:py-0">
            <ReportDateRangePicker
              v-model:start-date="fromDate"
              v-model:end-date="toDate"
              :system-date="systemDate"
              :required-highlight="isDateRequired"
            />
          </div>
        </div>

        <label class="flex items-center gap-2 text-xs font-semibold text-[#000000D9]">
          <span class="whitespace-nowrap">Chế độ lọc</span>
          <select
            v-model="filterMode"
            class="h-8 min-w-[160px] rounded-lg border border-slate-200 bg-white px-2.5 text-xs font-normal text-[#000000D9] focus:outline-none focus:ring-1 focus:ring-blue-500"
          >
            <option value="1">Theo ngày đến</option>
            <option value="2">Theo đêm phòng ở</option>
          </select>
        </label>

        <div class="flex items-center gap-2">
          <span class="whitespace-nowrap text-xs font-semibold text-[#000000D9]">Người bán</span>
          <details
            data-salesperson-dropdown
            class="relative min-w-[190px] font-normal"
          >
            <summary class="flex h-8 cursor-pointer list-none items-center justify-between gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 text-xs text-[#000000D9]">
              <span
                class="min-w-0 flex-1 truncate"
                :class="!selectedSalesperson ? 'text-[#A8B0BF]' : ''"
                :data-no-translate="selectedSalesperson ? '' : null"
              >
                {{ selectedSalespersonLabel }}
              </span>
              <span class="flex shrink-0 items-center gap-1">
                <button
                  v-if="selectedSalesperson"
                  type="button"
                  title="Xóa lựa chọn"
                  aria-label="Xóa lựa chọn"
                  class="inline-flex h-4 w-4 items-center justify-center rounded text-slate-400 hover:bg-slate-100 hover:text-slate-700"
                  @click.stop.prevent="clearSalesperson"
                >
                  ×
                </button>
                <span class="text-slate-400">▾</span>
              </span>
            </summary>
            <div class="absolute left-0 z-30 mt-1 max-h-72 w-60 overflow-y-auto rounded-lg border border-slate-200 bg-white p-2 shadow-lg">
              <input
                v-model="salespersonSearch"
                type="text"
                placeholder="Tìm kiếm..."
                class="mb-1.5 h-8 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-xs font-normal text-[#000000D9] placeholder:text-[#A8B0BF] outline-none focus:border-sky-400"
                @click.stop
              />
              <button
                type="button"
                class="flex w-full items-center rounded px-2 py-1.5 text-left text-xs text-[#000000D9] hover:bg-slate-50"
                :class="!selectedSalesperson ? 'bg-sky-50 font-semibold text-sky-700' : ''"
                @click="chooseSalesperson('', $event)"
              >
                Tất cả
              </button>
              <button
                v-for="option in filteredSalespersons"
                :key="option.value"
                type="button"
                class="flex w-full items-center rounded px-2 py-1.5 text-left text-xs text-[#000000D9] hover:bg-slate-50"
                :class="selectedSalesperson === option.value ? 'bg-sky-50 font-semibold text-sky-700' : ''"
                @click="chooseSalesperson(option.value, $event)"
              >
                <span class="truncate" data-no-translate>{{ option.label }}</span>
              </button>
              <div v-if="!filteredSalespersons.length" class="px-2 py-1 text-xs text-slate-400">
                Không tìm thấy dữ liệu
              </div>
            </div>
          </details>
        </div>

        <button
          type="button"
          class="btn-pms-primary h-8"
          :disabled="loading"
          @click="emit('execute')"
        >
          <LoaderCircle v-if="loading" class="h-3.5 w-3.5 animate-spin" />
          <Play v-else class="h-3.5 w-3.5" />
          <span>Xem</span>
        </button>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <button
          type="button"
          class="btn-pms-secondary h-8"
          :disabled="!hasDataset || exporting"
          @click="emit('export-excel')"
        >
          <Download class="h-3.5 w-3.5" />
          <span>Xuất Excel</span>
        </button>

        <button
          type="button"
          class="btn-pms-secondary h-8"
          :disabled="!summaryRows.length"
          @click="toggleExpandAll"
        >
          <ChevronsDownUp v-if="allExpanded" class="h-3.5 w-3.5" />
          <ChevronsUpDown v-else class="h-3.5 w-3.5" />
          <span>{{ allExpanded ? 'Thu gọn tất cả' : 'Mở rộng tất cả' }}</span>
        </button>

        <button
          type="button"
          class="btn-pms-secondary h-8"
          @click="emit('switch-print-view')"
        >
          <Printer class="h-3.5 w-3.5" />
          <span>Xem mẫu in</span>
        </button>
      </div>
    </div>

    <!-- Master-Detail Data Area -->
    <div class="min-h-0 flex-1 overflow-auto p-3">
      <div
        v-if="!hasDataset"
        class="flex h-full min-h-72 items-center justify-center rounded-lg border border-dashed border-slate-200 bg-slate-50/50 p-6 text-center text-xs text-slate-500"
      >
        <div>
          <p class="font-semibold text-[#000000D9]">Chọn điều kiện và bấm “Xem” để tải dữ liệu doanh thu theo người bán.</p>
          <p class="mt-1 text-xs text-slate-400">Nhấn dấu cộng ở từng dòng người bán để xem chi tiết đăng ký tương ứng.</p>
        </div>
      </div>

      <div
        v-else-if="!summaryRows.length"
        class="flex h-full min-h-72 items-center justify-center rounded-lg border border-slate-200 bg-white p-6 text-center text-xs text-slate-500"
      >
        Không có dữ liệu phù hợp trong khoảng thời gian đã chọn.
      </div>

      <div v-else class="overflow-x-auto rounded-lg border border-slate-200 bg-white shadow-xs">
        <table class="w-full min-w-[980px] border-collapse text-xs text-[#000000D9]">
          <thead class="sticky top-0 z-10">
            <tr class="bg-slate-100">
              <th class="w-10 border border-slate-200 px-2 py-2 text-center align-middle text-xs font-semibold text-[#000000D9]"></th>
              <th class="min-w-[180px] border border-slate-200 px-2.5 py-2 text-center align-middle text-xs font-semibold text-[#000000D9]">Người Bán</th>
              <th class="w-24 border border-slate-200 px-2.5 py-2 text-center align-middle text-xs font-semibold text-[#000000D9]">Đêm Phòng</th>
              <th class="w-28 border border-slate-200 px-2.5 py-2 text-center align-middle text-xs font-semibold text-[#000000D9]">Phòng Miễn Phí</th>
              <th class="w-28 border border-slate-200 px-2.5 py-2 text-center align-middle text-xs font-semibold text-[#000000D9]">Công Suất (%)</th>
              <th class="min-w-[170px] border border-slate-200 px-2.5 py-2 text-center align-middle text-xs font-semibold text-[#000000D9]">Giá Phòng Trung Bình (Không FOC Và Giảm Giá)</th>
              <th class="min-w-[130px] border border-slate-200 px-2.5 py-2 text-center align-middle text-xs font-semibold text-[#000000D9]">Giá Phòng Trung Bình</th>
              <th class="min-w-[130px] border border-slate-200 px-2.5 py-2 text-center align-middle text-xs font-semibold text-[#000000D9]">Doanh Thu</th>
              <th class="min-w-[155px] border border-slate-200 px-2.5 py-2 text-center align-middle text-xs font-semibold text-[#000000D9]">Doanh Thu Không Bao Gồm Thuế</th>
            </tr>
          </thead>
          <tbody>
            <template v-for="row in summaryRows" :key="rowKey(row)">
              <tr
                class="transition-colors hover:bg-sky-50/50"
                :class="isExpanded(rowKey(row)) ? 'bg-sky-50/70' : 'bg-white'"
              >
                <td class="border-b border-slate-200 px-2 py-1.5 text-center align-middle">
                  <button
                    type="button"
                    class="inline-flex h-6 w-6 cursor-pointer items-center justify-center rounded border border-slate-300 bg-white text-slate-700 hover:border-sky-400 hover:bg-sky-50 hover:text-sky-700"
                    :title="isExpanded(rowKey(row)) ? 'Thu gọn chi tiết' : 'Mở rộng chi tiết'"
                    :aria-label="isExpanded(rowKey(row)) ? 'Thu gọn chi tiết' : 'Mở rộng chi tiết'"
                    :aria-expanded="String(isExpanded(rowKey(row)))"
                    @click="toggleExpand(rowKey(row))"
                  >
                    <Minus v-if="isExpanded(rowKey(row))" class="h-3.5 w-3.5" />
                    <Plus v-else class="h-3.5 w-3.5" />
                  </button>
                </td>
                <td class="border-b border-slate-200 px-2.5 py-1.5 text-left align-middle font-semibold text-[#000000D9]">
                  <span data-no-translate>{{ salespersonDisplayName(row) }}</span>
                </td>
                <td class="border-b border-slate-200 px-2.5 py-1.5 text-right align-middle font-normal tabular-nums text-[#000000D9]">
                  {{ formatInteger(row.RoomNights) }}
                </td>
                <td class="border-b border-slate-200 px-2.5 py-1.5 text-right align-middle font-normal tabular-nums text-[#000000D9]">
                  {{ formatInteger(row.FocRoomNights) }}
                </td>
                <td class="border-b border-slate-200 px-2.5 py-1.5 text-right align-middle font-normal tabular-nums text-[#000000D9]">
                  {{ formatPercent(row.OccupancyRate) }}
                </td>
                <td class="border-b border-slate-200 px-2.5 py-1.5 text-right align-middle font-normal tabular-nums text-[#000000D9]">
                  {{ formatInteger(row.RackADR ?? row.ArrOriginal ?? 0) }}
                </td>
                <td class="border-b border-slate-200 px-2.5 py-1.5 text-right align-middle font-normal tabular-nums text-[#000000D9]">
                  {{ formatInteger(row.ActualADR ?? row.Arr ?? 0) }}
                </td>
                <td class="border-b border-slate-200 px-2.5 py-1.5 text-right align-middle font-normal tabular-nums text-[#000000D9]">
                  {{ formatInteger(row.TotalRevenue) }}
                </td>
                <td class="border-b border-slate-200 px-2.5 py-1.5 text-right align-middle font-normal tabular-nums text-[#000000D9]">
                  {{ formatInteger(row.RevWithoutTax ?? row.TotalRevenueWithoutTax ?? row.TotalRevenue) }}
                </td>
              </tr>

              <!-- Inline Expanded Detail Sub-Table (16 columns, NO Spa, NO Showroom) -->
              <tr v-if="isExpanded(rowKey(row))">
                <td colspan="9" class="border-b border-slate-200 bg-slate-50/90 px-4 py-3">
                  <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white">
                    <table class="w-full min-w-[1480px] border-collapse text-xs text-[#000000D9]">
                      <thead>
                        <tr class="bg-slate-100">
                          <th class="w-24 border border-slate-200 px-2 py-1.5 text-center align-middle text-xs font-semibold text-[#000000D9]">Mã ĐK</th>
                          <th class="min-w-[150px] border border-slate-200 px-2 py-1.5 text-center align-middle text-xs font-semibold text-[#000000D9]">Tên Đăng Ký</th>
                          <th class="min-w-[150px] border border-slate-200 px-2 py-1.5 text-center align-middle text-xs font-semibold text-[#000000D9]">Công Ty</th>
                          <th class="min-w-[115px] border border-slate-200 px-2 py-1.5 text-center align-middle text-xs font-semibold text-[#000000D9]">Phân Loại Khách</th>
                          <th class="w-24 border border-slate-200 px-2 py-1.5 text-center align-middle text-xs font-semibold text-[#000000D9]">Ngày Đến</th>
                          <th class="w-24 border border-slate-200 px-2 py-1.5 text-center align-middle text-xs font-semibold text-[#000000D9]">Ngày Đi</th>
                          <th class="w-20 border border-slate-200 px-2 py-1.5 text-center align-middle text-xs font-semibold text-[#000000D9]">Đêm Phòng</th>
                          <th class="min-w-[115px] border border-slate-200 px-2 py-1.5 text-center align-middle text-xs font-semibold text-[#000000D9]">Người Tạo</th>
                          <th class="min-w-[145px] border border-slate-200 px-2 py-1.5 text-center align-middle text-xs font-semibold text-[#000000D9]">Giá Phòng Trung Bình (Không FOC Và Giảm Giá)</th>
                          <th class="min-w-[115px] border border-slate-200 px-2 py-1.5 text-center align-middle text-xs font-semibold text-[#000000D9]">Giá Phòng Trung Bình</th>
                          <th class="min-w-[110px] border border-slate-200 px-2 py-1.5 text-center align-middle text-xs font-semibold text-[#000000D9]">Doanh Thu Phòng</th>
                          <th class="min-w-[100px] border border-slate-200 px-2 py-1.5 text-center align-middle text-xs font-semibold text-[#000000D9]">Doanh Thu F&amp;B</th>
                          <th class="min-w-[100px] border border-slate-200 px-2 py-1.5 text-center align-middle text-xs font-semibold text-[#000000D9]">Doanh Thu Khác</th>
                          <th class="min-w-[110px] border border-slate-200 px-2 py-1.5 text-center align-middle text-xs font-semibold text-[#000000D9]">Doanh Thu</th>
                          <th class="w-20 border border-slate-200 px-2 py-1.5 text-center align-middle text-xs font-semibold text-[#000000D9]">Người Lớn</th>
                          <th class="w-20 border border-slate-200 px-2 py-1.5 text-center align-middle text-xs font-semibold text-[#000000D9]">Trẻ Em</th>
                        </tr>
                      </thead>
                      <tbody>
                        <tr v-if="!detailsForRow(row).length">
                          <td colspan="16" class="border-b border-slate-200 px-3 py-3 text-center text-xs text-slate-400">
                            Không có đăng ký chi tiết cho người bán này.
                          </td>
                        </tr>
                        <tr
                          v-for="(detail, index) in detailsForRow(row)"
                          :key="`${rowKey(row)}-${detail.BookingCode || detail.BookingId || index}`"
                          class="hover:bg-slate-50"
                        >
                          <td class="border-b border-slate-200 px-2 py-1.5 text-center align-middle">
                            <span
                              class="cursor-pointer font-semibold text-emerald-700 hover:underline"
                              title="Nhấp đúp để mở đăng ký"
                              data-no-translate
                              @dblclick="handleBookingDblClick(detail.BookingCode, $event)"
                            >
                              {{ detail.BookingCode }}
                            </span>
                          </td>
                          <td class="border-b border-slate-200 px-2 py-1.5 text-left align-middle font-normal text-[#000000D9]">
                            <span data-no-translate>{{ detail.BookingName }}</span>
                          </td>
                          <td class="border-b border-slate-200 px-2 py-1.5 text-left align-middle font-normal text-[#000000D9]">
                            <span data-no-translate>{{ detail.CompanyName }}</span>
                          </td>
                          <td class="border-b border-slate-200 px-2 py-1.5 text-left align-middle font-normal text-[#000000D9]">
                            <span data-no-translate>{{ detail.MarketSegment ?? detail.GuestType ?? detail.MarketName ?? '' }}</span>
                          </td>
                          <td class="border-b border-slate-200 px-2 py-1.5 text-center align-middle font-normal tabular-nums text-[#000000D9]">
                            {{ formatDateDmy(detail.ArrivalDate) }}
                          </td>
                          <td class="border-b border-slate-200 px-2 py-1.5 text-center align-middle font-normal tabular-nums text-[#000000D9]">
                            {{ formatDateDmy(detail.DepartureDate) }}
                          </td>
                          <td class="border-b border-slate-200 px-2 py-1.5 text-right align-middle font-normal tabular-nums text-[#000000D9]">
                            {{ formatInteger(detail.RoomNights) }}
                          </td>
                          <td class="border-b border-slate-200 px-2 py-1.5 text-left align-middle font-normal text-[#000000D9]">
                            <span data-no-translate>{{ detail.UserCreatedName || detail.UserCreated || '' }}</span>
                          </td>
                          <td class="border-b border-slate-200 px-2 py-1.5 text-right align-middle font-normal tabular-nums text-[#000000D9]">
                            {{ formatInteger(detail.RackADR ?? detail.ArrOriginal ?? 0) }}
                          </td>
                          <td class="border-b border-slate-200 px-2 py-1.5 text-right align-middle font-normal tabular-nums text-[#000000D9]">
                            {{ formatInteger(detail.ActualADR ?? detail.Arr ?? 0) }}
                          </td>
                          <td class="border-b border-slate-200 px-2 py-1.5 text-right align-middle font-normal tabular-nums text-[#000000D9]">
                            {{ formatInteger(detail.RoomRevenue) }}
                          </td>
                          <td class="border-b border-slate-200 px-2 py-1.5 text-right align-middle font-normal tabular-nums text-[#000000D9]">
                            {{ formatInteger(detail.FbRevenue) }}
                          </td>
                          <td class="border-b border-slate-200 px-2 py-1.5 text-right align-middle font-normal tabular-nums text-[#000000D9]">
                            {{ formatInteger(detail.OtherRevenue) }}
                          </td>
                          <td class="border-b border-slate-200 px-2 py-1.5 text-right align-middle font-normal tabular-nums text-[#000000D9]">
                            {{ formatInteger(detail.TotalRevenue) }}
                          </td>
                          <td class="border-b border-slate-200 px-2 py-1.5 text-right align-middle font-normal tabular-nums text-[#000000D9]">
                            {{ formatInteger(detail.Adults ?? detail.AdultQty ?? 0) }}
                          </td>
                          <td class="border-b border-slate-200 px-2 py-1.5 text-right align-middle font-normal tabular-nums text-[#000000D9]">
                            {{ formatInteger(detail.Children ?? detail.ChildQty ?? 0) }}
                          </td>
                        </tr>
                      </tbody>
                      <tfoot v-if="detailsForRow(row).length">
                        <tr class="bg-slate-100/90 font-semibold text-[#000000D9]">
                          <td colspan="6" class="px-2 py-1.5 text-right align-middle">
                            Tổng nhóm ({{ detailSubtotalForRow(row).count }} đăng ký)
                          </td>
                          <td class="px-2 py-1.5 text-right align-middle tabular-nums">
                            {{ formatInteger(detailSubtotalForRow(row).roomNights) }}
                          </td>
                          <td class="px-2 py-1.5"></td>
                          <td class="px-2 py-1.5 text-right align-middle tabular-nums">
                            {{ formatInteger(detailSubtotalForRow(row).rackAdr) }}
                          </td>
                          <td class="px-2 py-1.5 text-right align-middle tabular-nums">
                            {{ formatInteger(detailSubtotalForRow(row).actualAdr) }}
                          </td>
                          <td class="px-2 py-1.5 text-right align-middle tabular-nums">
                            {{ formatInteger(detailSubtotalForRow(row).roomRevenue) }}
                          </td>
                          <td class="px-2 py-1.5 text-right align-middle tabular-nums">
                            {{ formatInteger(detailSubtotalForRow(row).fbRevenue) }}
                          </td>
                          <td class="px-2 py-1.5 text-right align-middle tabular-nums">
                            {{ formatInteger(detailSubtotalForRow(row).otherRevenue) }}
                          </td>
                          <td class="px-2 py-1.5 text-right align-middle tabular-nums text-[#155DFC]">
                            {{ formatInteger(detailSubtotalForRow(row).totalRevenue) }}
                          </td>
                          <td class="px-2 py-1.5 text-right align-middle tabular-nums">
                            {{ formatInteger(detailSubtotalForRow(row).adults) }}
                          </td>
                          <td class="px-2 py-1.5 text-right align-middle tabular-nums">
                            {{ formatInteger(detailSubtotalForRow(row).children) }}
                          </td>
                        </tr>
                      </tfoot>
                    </table>
                  </div>
                </td>
              </tr>
            </template>
          </tbody>
          <tfoot>
            <tr class="bg-slate-100 font-semibold text-[#000000D9]">
              <td colspan="2" class="border-t border-slate-300 px-2.5 py-2 text-right align-middle">
                Tổng Cộng
              </td>
              <td class="border-t border-slate-300 px-2.5 py-2 text-right align-middle tabular-nums">
                {{ formatInteger(grandTotals.RoomNights) }}
              </td>
              <td class="border-t border-slate-300 px-2.5 py-2 text-right align-middle tabular-nums">
                {{ formatInteger(grandTotals.FocRoomNights) }}
              </td>
              <td class="border-t border-slate-300 px-2.5 py-2 text-right align-middle tabular-nums">
                {{ formatPercent(grandTotals.OccupancyRate) }}
              </td>
              <td class="border-t border-slate-300 px-2.5 py-2 text-right align-middle tabular-nums">
                {{ formatInteger(grandTotals.RackADR) }}
              </td>
              <td class="border-t border-slate-300 px-2.5 py-2 text-right align-middle tabular-nums">
                {{ formatInteger(grandTotals.ActualADR) }}
              </td>
              <td class="border-t border-slate-300 px-2.5 py-2 text-right align-middle tabular-nums text-[#155DFC]">
                {{ formatInteger(grandTotals.TotalRevenue) }}
              </td>
              <td class="border-t border-slate-300 px-2.5 py-2 text-right align-middle tabular-nums">
                {{ formatInteger(grandTotals.RevWithoutTax) }}
              </td>
            </tr>
          </tfoot>
        </table>
      </div>
    </div>
  </div>
</template>
