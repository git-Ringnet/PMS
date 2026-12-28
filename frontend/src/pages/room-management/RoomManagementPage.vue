<script setup>
import { ref, computed, onMounted } from 'vue'
import DateRangePicker from '@/components/DateRangePicker.vue'
import LoadingOverlay from '@/components/LoadingOverlay.vue'
import { fetchSystemDate } from '@/services/booking-service'
import { fetchRoomManagementReport, exportRoomManagementReport } from '@/services/room-management-service'
import { useAuthStore } from '@/stores/auth-store'
import { useUiStore } from '@/stores/ui-store'

const authStore = useAuthStore()
const uiStore = useUiStore()

const mode = ref('statistics') // statistics | revenue
const today = () => new Date().toISOString().slice(0, 10)
const systemDate = ref(authStore.systemDate || today())
const fromDate = ref(systemDate.value)
const toDate = ref(systemDate.value)
const notTax = ref(false)
const useCompare = ref(false)
const cmpFrom = ref('')
const cmpTo = ref('')

const loading = ref(false)
const data = ref(null)
const errorMessage = ref('')

const isRevenue = computed(() => data.value?.mode === 'revenue')
const WEEKDAYS = ['CN', 'T2', 'T3', 'T4', 'T5', 'T6', 'T7']

const dayHeader = (ymd) => {
  const [y, m, d] = ymd.split('-').map(Number)
  return { week: WEEKDAYS[new Date(y, m - 1, d).getDay()], dm: `${String(d).padStart(2, '0')}/${String(m).padStart(2, '0')}` }
}
const dmy = (ymd) => (ymd ? ymd.split('-').reverse().join('/') : '')

const number = (value, format) => {
  if (format === 'pair') return value ?? '0/0'
  const n = Number(value) || 0
  if (format === 'pct') return `${n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}%`
  return Math.round(n).toLocaleString('en-US')
}

const compareTitle = computed(() => (data.value?.compare ? `${dmy(data.value.compare.from)} ~ ${dmy(data.value.compare.to)}` : ''))

function rowClass(row) {
  return { 'rm-bold': row.style === 'bold', 'rm-red': row.style === 'red' }
}

function params() {
  const p = { mode: mode.value, from: fromDate.value, to: toDate.value }
  if (mode.value === 'revenue') {
    p.not_tax = notTax.value ? 1 : 0
    if (useCompare.value && cmpFrom.value && cmpTo.value) {
      p.cmp_from = cmpFrom.value
      p.cmp_to = cmpTo.value
    }
  }
  return p
}

async function load() {
  if (mode.value === 'revenue' && useCompare.value && (!cmpFrom.value || !cmpTo.value)) {
    uiStore.showToast('Vui lòng chọn khoảng thời gian để so sánh', 'warning')
    return
  }
  loading.value = true
  errorMessage.value = ''
  try {
    const res = await fetchRoomManagementReport(params())
    data.value = res.data.data
  } catch (e) {
    data.value = null
    errorMessage.value = e.response?.data?.message || 'Không tải được dữ liệu'
  } finally {
    loading.value = false
  }
}

async function exportFile() {
  try {
    const res = await exportRoomManagementReport(params())
    const url = URL.createObjectURL(new Blob([res.data], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' }))
    const a = document.createElement('a')
    a.href = url
    a.download = `${mode.value === 'revenue' ? 'doanh-thu' : 'thong-ke-phong'}_${fromDate.value}_${toDate.value}.xlsx`
    document.body.appendChild(a)
    a.click()
    document.body.removeChild(a)
    URL.revokeObjectURL(url)
  } catch (e) {
    uiStore.showToast('Không thể xuất file', 'error')
  }
}

function switchMode() {
  mode.value = mode.value === 'statistics' ? 'revenue' : 'statistics'
  load()
}

// Khoảng so sánh mặc định là cùng kỳ năm trước và đi theo khoảng chính, cho đến khi người dùng tự chọn.
const cmpCustom = ref(false)

function previousYear(ymd) {
  const [y, m, d] = ymd.split('-').map(Number)
  const lastDay = new Date(y - 1, m, 0).getDate() // 29/02 lùi về 28/02
  return `${y - 1}-${String(m).padStart(2, '0')}-${String(Math.min(d, lastDay)).padStart(2, '0')}`
}

function syncCompare() {
  if (cmpCustom.value) return
  cmpFrom.value = previousYear(fromDate.value)
  cmpTo.value = previousYear(toDate.value)
}

function onRangeChange() {
  syncCompare()
  load()
}

function onCompareChange() {
  cmpCustom.value = true
  load()
}

function toggleCompare() {
  if (useCompare.value) syncCompare()
}

onMounted(async () => {
  try {
    const res = await fetchSystemDate()
    const sd = res.data?.data?.system_date
    if (res.data?.success && sd) {
      systemDate.value = String(sd).slice(0, 10)
      authStore.setSystemDate(systemDate.value)
      fromDate.value = systemDate.value
      toDate.value = systemDate.value
    }
  } catch (e) {
    /* dùng ngày máy */
  }
  load()
})
</script>

<template>
  <div class="rm-page h-full flex flex-col bg-white overflow-hidden relative">
    <LoadingOverlay :show="loading" />

    <div class="rm-toolbar">
      <button type="button" class="rm-switch" :class="mode" data-testid="rm-mode-switch" @click="switchMode">
        <span class="rm-knob"></span>
        <span class="rm-switch-label">{{ mode === 'statistics' ? 'Thống kê phòng' : 'Doanh thu' }}</span>
      </button>

      <DateRangePicker v-model:startDate="fromDate" v-model:endDate="toDate" :system-date="systemDate" apply-label="Xem" @change="onRangeChange" />

      <label class="rm-check" :class="{ 'rm-disabled': mode === 'statistics' }" :title="mode === 'statistics' ? 'Chỉ dùng khi xem Doanh thu' : ''">
        <input v-model="notTax" type="checkbox" :disabled="mode === 'statistics'" @change="load" />
        <span>DT không gồm thuế</span>
      </label>

      <button type="button" class="btn-pms-primary rm-theme-btn" data-testid="rm-export" @click="exportFile">Xuất file</button>

      <template v-if="mode === 'revenue'">
        <label class="rm-check">
          <input v-model="useCompare" type="checkbox" data-testid="rm-compare" @change="toggleCompare(); load()" />
          <span>Khoảng thời gian</span>
        </label>
        <DateRangePicker v-if="useCompare" v-model:startDate="cmpFrom" v-model:endDate="cmpTo" :system-date="systemDate" apply-label="Xem" @change="onCompareChange" />
      </template>
    </div>

    <div v-if="errorMessage" class="p-4 text-red-600 text-sm">{{ errorMessage }}</div>

    <div v-else-if="data" class="rm-scroll">
      <table class="rm-table" data-testid="rm-table">
        <thead>
          <tr>
            <th class="rm-first"></th>
            <th v-for="d in data.days" :key="d" :class="{ 'rm-today': d === systemDate }">
              <div>{{ dayHeader(d).week }}</div>
              <div>{{ dayHeader(d).dm }}</div>
            </th>
            <template v-if="isRevenue">
              <th class="rm-sum">Total</th>
              <th class="rm-sum">MTD</th>
              <th class="rm-sum">YTD</th>
              <th v-if="data.compare" class="rm-sum rm-cmp">{{ compareTitle }}</th>
            </template>
            <th v-else class="rm-sum">Tổng cộng</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="row in data.rows" :key="row.key" :class="rowClass(row)">
            <td class="rm-first">{{ row.label }}</td>
            <td v-for="d in data.days" :key="d">{{ number(row.values[d], row.format) }}</td>
            <template v-if="isRevenue">
              <td class="rm-sum">{{ number(row.total) }}</td>
              <td class="rm-sum">{{ number(row.mtd) }}</td>
              <td class="rm-sum">{{ number(row.ytd) }}</td>
              <td v-if="data.compare" class="rm-sum rm-cmp">{{ number(row.compare) }}</td>
            </template>
            <td v-else class="rm-sum">{{ number(row.total, row.format) }}</td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</template>

<style scoped>
.rm-toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; padding: 12px 16px; }
.rm-switch { display: inline-flex; align-items: center; gap: 8px; height: 32px; min-width: 150px; padding: 0 14px 0 4px; border-radius: 16px; background: #d1d5db; color: #fff; font-size: 12px; font-weight: 600; cursor: pointer; }
.rm-switch.revenue { background: var(--pms-custom-theme, #006bdb); color: var(--pms-custom-theme-text, #ffffff); flex-direction: row-reverse; padding: 0 4px 0 14px; }
.rm-knob { width: 24px; height: 24px; border-radius: 50%; background: #fff; }
.rm-toolbar :deep(.btn-pms-primary), .rm-toolbar .rm-theme-btn { background: var(--pms-custom-theme, #006bdb); color: var(--pms-custom-theme-text, #ffffff); border-color: var(--pms-custom-theme-border, transparent); box-shadow: none; }
.rm-toolbar :deep(.btn-pms-primary:hover:not(:disabled)) { filter: brightness(0.92); background: var(--pms-custom-theme, #006bdb); border-color: var(--pms-custom-theme-border, transparent); }
.rm-check { display: inline-flex; align-items: center; gap: 6px; font-size: 12px; color: #000000d9; }
.rm-disabled { color: #9ca3af; }
.rm-scroll { flex: 1; min-height: 0; overflow: auto; padding: 0 16px 16px; }
.rm-table { border-collapse: collapse; font-size: 12px; color: #000000d9; }
.rm-table th, .rm-table td { border: 1px solid #e5e7eb; padding: 6px 8px; text-align: left; white-space: nowrap; min-width: 80px; }
.rm-table thead th { font-weight: 600; background: #f3f4f6; text-align: center; position: sticky; top: 0; z-index: 2; }
.rm-first { position: sticky; left: 0; z-index: 1; background: #fff; min-width: 280px !important; }
.rm-table thead .rm-first { z-index: 3; background: #f3f4f6; }
.rm-today { color: #3b82f6; }
.rm-sum { background: #f9fafb; font-weight: 600; }
.rm-cmp { background: #fff7ed; }
.rm-bold td { font-weight: 700; }
.rm-red td { font-weight: 700; color: #ef4444; }
</style>
