<script>
export default {
  name: 'ReportsPage',
}
</script>

<script setup>
import { computed, onActivated, onBeforeUnmount, onDeactivated, onMounted, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { frontdeskModulePath, resolveModulePath } from '@/utils/module-route'
import { canOpenScreen } from '@/utils/screen-permissions'
import { useAuthStore } from '@/stores/auth-store'
import { useReportStore } from '@/stores/report-store'
import http from '@/services/http'
import { useUiStore } from '@/stores/ui-store'
import { dictionaryRevision, dictionaryVersion } from '@/utils/i18n-dictionary'
import { isEditMode } from '@/utils/translator'
import { ChevronDown, ChevronLeft, ChevronRight, Download, FileText, Image as ImageIcon, LoaderCircle, Play, Table2 } from '@lucide/vue'
import SingleDatePicker from '@/components/SingleDatePicker.vue'
import ReportDateRangePicker from '@/components/ReportDateRangePicker.vue'
import LoadingOverlay from '@/components/LoadingOverlay.vue'
import HousekeepingInvoiceFilters from '@/pages/reports/components/HousekeepingInvoiceFilters.vue'
import ReportViewer from '@/pages/reports/components/ReportViewer.vue'
import SalespersonRevenuePanel from '@/pages/reports/components/SalespersonRevenuePanel.vue'
import DashboardOverview from '@/pages/reports/components/DashboardOverview.vue'
import RoomManagementPage from '@/pages/room-management/RoomManagementPage.vue'

const router = useRouter()
const route = useRoute()
const authStore = useAuthStore()
const reportStore = useReportStore()
const uiStore = useUiStore()
const loading = ref(false)
const systemDate = ref(authStore.systemDate || localStorage.getItem('pms_system_date') || '')
const reports = ref([])
const activeTabId = ref(null)
const openTabs = ref([])
const reportTabs = ref(null)
const reportWorkspace = ref(null)
const exportMenuOpen = ref(false)
const sidebarStorageKey = computed(() => `pms_report_sidebar_collapsed:${authStore.user?.id || authStore.user?.username || 'anon'}`)
const readSidebarCollapsed = () => {
  if (typeof authStore.settings?.report_sidebar_collapsed === 'boolean') {
    return authStore.settings.report_sidebar_collapsed
  }
  try {
    return localStorage.getItem(sidebarStorageKey.value) === '1'
  } catch {
    return false
  }
}
const sidebarCollapsed = ref(readSidebarCollapsed())
let sidebarSaveTimer = null
const toggleSidebarCollapsed = () => {
  const next = !sidebarCollapsed.value
  sidebarCollapsed.value = next
  try {
    localStorage.setItem(sidebarStorageKey.value, next ? '1' : '0')
  } catch {
    // ignore storage errors
  }
  if (sidebarSaveTimer) window.clearTimeout(sidebarSaveTimer)
  sidebarSaveTimer = window.setTimeout(async () => {
    sidebarSaveTimer = null
    if (typeof authStore.updateUserSettings !== 'function') return
    try {
      await authStore.updateUserSettings({ report_sidebar_collapsed: next })
    } catch {
      // keep local state if server sync fails
    }
  }, 300)
}
const temporaryReportCode = 'EXPECTED_ROOM_REVENUE_NIGHT_AUDIT'
const customDatePickerReportCodes = new Set(['REVENUE_ARMY', temporaryReportCode])
let workspaceSaveTimer = null
// Chỉ workspace đã khôi phục xong mới được ghi; tab rỗng lúc chuyển chi nhánh
// không thuộc workspace đích, kể cả khi pagehide xảy ra trước khi tải xong.
let workspaceOwnerKey = null
let workspaceLoadGeneration = 0
let workspaceHydrated = false
let skipNextTemplateRenderTabId = null
// Trang còn được gắn (kể cả khi nhúng trong /reservation, /frontdesk, /housekeeping); chỉ tắt khi rời trang để không router.replace muộn.
let pageActive = true
// Tab "Tổng Quan" của module Báo cáo quản lý: hiện dashboard khi chưa chọn báo cáo nào trên URL.
const showDashboard = computed(() => route.path.startsWith('/reports')
  && !route.query.report
  && (!route.query.tab || route.query.tab === 'overview'))

const pmsWorkspaceKey = computed(() => [
  authStore.user?.id || authStore.user?.username || 'anonymous',
  authStore.activeBranch?.id
    || authStore.activeBranch?.code
    || localStorage.getItem('selected_branch_id')
    || localStorage.getItem('selected_branch_code')
    || 'default',
  route.path.startsWith('/reports') ? route.path : '/reports',
].join(':'))

const cloneWorkspaceValue = value => {
  if (value === undefined) return undefined
  return JSON.parse(JSON.stringify(value))
}

const saveWorkspace = (key = workspaceOwnerKey) => {
  if (!key || key !== workspaceOwnerKey) return
  reportStore.savePmsWorkspace(key, {
    activeTabId: activeTabId.value,
    openTabs: openTabs.value.map(tab => ({
      reportId: tab.report?.id || tab.id,
      code: tab.code,
      parameters: cloneWorkspaceValue(tab.parameters),
      parameterOptions: cloneWorkspaceValue(tab.parameterOptions),
      selectedTemplateId: tab.selectedTemplateId,
      templateSelections: cloneWorkspaceValue(tab.templateSelections),
      dataset: cloneWorkspaceValue(tab.dataset),
      renderedHtml: tab.renderedHtml,
      renderedLang: tab.renderedLang,
      executionReportCode: tab.executionReportCode,
      viewerState: cloneWorkspaceValue(tab.viewerState),
      viewStyle: tab.viewStyle || 'interactive',
      savedSystemDate: tab.savedSystemDate || systemDate.value || '',
      ...(tab.code === 'SERVICE_REVENUE_DETAIL' ? {
        serviceDetailLookup: tab.report.parameter_ui_schema?.find(field => field.name === 'p_services')?.options_source,
      } : {}),
    })),
  })
}

const queueWorkspaceSave = () => {
  if (workspaceSaveTimer) window.clearTimeout(workspaceSaveTimer)
  workspaceSaveTimer = null
  const key = workspaceOwnerKey
  if (!key) return
  workspaceSaveTimer = window.setTimeout(() => {
    workspaceSaveTimer = null
    saveWorkspace(key)
  }, 150)
}

const flushWorkspaceSave = () => {
  if (workspaceSaveTimer) {
    window.clearTimeout(workspaceSaveTimer)
    workspaceSaveTimer = null
  }
  saveWorkspace()
}

const handleReportTabsWheel = (event) => {
  const container = reportTabs.value
  if (!container || container.scrollWidth <= container.clientWidth || !event.deltaY) return
  event.preventDefault()
  container.scrollLeft += event.deltaY
}

const activeTab = computed(() => openTabs.value.find(t => t.id === activeTabId.value) || null)
const isWeeklyRoomReport = tab => tab?.code === 'WEEKLY_ROOM_REPORT'
const isTruthy = value => value === true || value === 1 || value === '1' || value === 'true'
const parameterMatchesCondition = (tab, condition) => {
  if (!condition) return true
  const actual = tab?.parameters?.[condition.parameter]
  if (Array.isArray(condition.equals)) return condition.equals.some(value => String(value) === String(actual))
  if (Object.prototype.hasOwnProperty.call(condition, 'equals')) return String(condition.equals) === String(actual)
  if (condition.truthy === true) return isTruthy(actual)
  if (condition.truthy === false) return !isTruthy(actual)
  return true
}
const parameterMatchesVisibility = (tab, parameter) => parameterMatchesCondition(tab, parameter?.visible_when)
const isParameterDisabled = (tab, parameter) => Boolean(parameter?.disabled_when && parameterMatchesCondition(tab, parameter.disabled_when))
const isVisibleReportParameter = (tab, parameter) => (
  parameter.control !== 'hidden'
  && parameterMatchesVisibility(tab, parameter)
  && (!parameter.requires_multiple_branches || (authStore.branches || []).length > 1)
  && (!isWeeklyRoomReport(tab) || parameter.name !== 'p_from_date' || tab.parameters.p_week_preset === 'custom')
)

// Layout stays metadata-driven: reports that do not declare a layout keep the
// original one-field-per-row presentation.
const reportParameterGroups = (tab) => {
  const groups = []
  const grouped = new Map()

  ;(tab?.report?.parameter_ui_schema || [])
    .filter(parameter => isVisibleReportParameter(tab, parameter))
    .forEach(parameter => {
      const layout = parameter.layout || {}
      const groupName = layout.group
      if (!groupName) {
        groups.push({ key: parameter.name, type: 'stack', parameters: [parameter] })
        return
      }

      let group = grouped.get(groupName)
      if (!group) {
        group = {
          key: `layout-${groupName}`,
          type: layout.type === 'two-column' ? 'two-column' : 'stack',
          parameters: [],
        }
        grouped.set(groupName, group)
        groups.push(group)
      }
      group.parameters.push(parameter)
    })

  return groups
}

const parameterGroupClass = group => group.type === 'two-column'
  ? 'mb-3 grid grid-cols-2 gap-x-2 gap-y-1'
  : ''

const parameterItemClass = group => group.type === 'two-column'
  ? 'min-w-0 text-xs font-semibold text-[#000000D9]'
  : 'mb-3 block text-xs font-semibold text-[#000000D9]'

const parameterItemStyle = (parameter, group) => {
  if (group.type !== 'two-column') return undefined

  const row = Number(parameter.layout?.row)
  const column = Number(parameter.layout?.column)
  const span = Math.min(2, Math.max(1, Number(parameter.layout?.column_span) || 1))
  const style = {}
  if (Number.isInteger(row) && row > 0) style.gridRow = String(row)
  if (Number.isInteger(column) && column >= 1 && column <= 2) style.gridColumn = `${column} / span ${span}`
  return style
}

const viewModeParameter = tab => (tab?.report?.parameter_ui_schema || [])
  .find(parameter => parameter.ui_only && parameter.view_mode && parameter.linked_report_code)

// A view-mode can depend on a mapped runtime value (for example, a detail view
// only when no grouping switch is enabled). Keeping this generic means report
// definitions, rather than this page, own the routing rule.
const mappedParameterValue = (tab, target) => {
  const definitions = (tab?.report?.parameter_ui_schema || [])
    .filter(parameter => parameter.maps_to?.parameter === target)
    .filter(parameter => parameterMatchesVisibility(tab, parameter))
    .sort((left, right) => Number(right.maps_to?.priority || 0) - Number(left.maps_to?.priority || 0))
  if (!definitions.length) return tab?.parameters?.[target]

  const activeNames = new Set(definitions
    .filter(parameter => isTruthy(tab?.parameters?.[parameter.name]))
    .map(parameter => parameter.name))
  const candidates = definitions.flatMap(parameter => {
    if (!activeNames.has(parameter.name)) return []
    return [
      { value: parameter.maps_to.value, priority: Number(parameter.maps_to.priority || 0) },
      ...(parameter.maps_to.combinations || [])
        .filter(combination => (combination.with || []).every(name => activeNames.has(name)))
        .map(combination => ({ value: combination.value, priority: Number(combination.priority ?? parameter.maps_to.priority ?? 0) })),
    ]
  }).filter(candidate => candidate.value !== undefined && candidate.value !== null)
    .sort((left, right) => right.priority - left.priority)

  return candidates[0]?.value ?? definitions[0]?.maps_to?.empty_value ?? tab?.parameters?.[target]
}

const viewModeMatches = (tab, mode) => {
  const condition = mode?.view_mode_when
  if (!condition) return true
  // The mapped runtime value is the primary rule.  Keep a metadata-defined
  // guard for UI-only switches as well: it prevents stale/restored workspace
  // state from selecting a linked detail report while a grouping switch is on.
  if (Array.isArray(condition.unless_truthy)
    && condition.unless_truthy.some(name => isTruthy(tab?.parameters?.[name]))) return false
  const actual = mappedParameterValue(tab, condition.parameter)
  if (Array.isArray(condition.equals)) return condition.equals.some(value => String(value) === String(actual))
  if (Object.prototype.hasOwnProperty.call(condition, 'equals')) return String(condition.equals) === String(actual)
  if (condition.truthy === true) return isTruthy(actual)
  if (condition.truthy === false) return !isTruthy(actual)
  return true
}

const linkedReportForTab = tab => {
  const mode = viewModeParameter(tab)
  if (!mode?.linked_report_code) return null
  return reports.value.find(report => report.code === mode.linked_report_code) || null
}

const effectiveReportForTab = tab => {
  const mode = viewModeParameter(tab)
  if (!mode || !isTruthy(tab?.parameters?.[mode.name]) || !viewModeMatches(tab, mode)) return tab?.report || null
  return reports.value.find(report => report.code === mode.linked_report_code) || tab?.report || null
}

const effectiveTemplateIdForTab = tab => {
  const report = effectiveReportForTab(tab)
  if (!report) return null
  const configured = tab?.templateSelections?.[report.code]
  if (configured && report.templates.some(template => Number(template.id) === Number(configured))) return configured
  if (report.code === tab?.report?.code && tab?.selectedTemplateId && report.templates.some(template => Number(template.id) === Number(tab.selectedTemplateId))) {
    return tab.selectedTemplateId
  }
  return report.templates.find(template => template.is_default)?.id || report.templates[0]?.id || null
}

const executedReportForTab = tab => reports.value.find(report => report.code === tab?.executionReportCode)
  || effectiveReportForTab(tab)
const showDatasetDimensions = computed(() => executedReportForTab(activeTab.value)?.code !== 'CANCELLED_ROOMS')

const reportParameterNames = report => (report?.report_data_source?.parameter_schema || []).map(parameter => parameter.name)

const housekeepingInvoiceCodes = new Set([
  'LAUNDRY_INVOICES',
  'BREAKAGE_INVOICES',
  'MINIBAR_INVOICES',
  'LAUNDRY_INVOICES_BY_PRODUCT',
  'LAUNDRY_FREE_INVOICES',
  'BREAKAGE_INVOICES_BY_PRODUCT',
  'BREAKAGE_FREE_INVOICES',
  'MINIBAR_INVOICES_BY_PRODUCT',
  'MINIBAR_FREE_INVOICES',
])
const isHousekeepingInvoiceReport = (tab) => housekeepingInvoiceCodes.has(tab?.code)
const isSalespersonInteractiveTab = (tab) => tab?.code === 'SALESPERSON_REVENUE_SUMMARY' && tab?.viewStyle !== 'print'
const usesCustomDatePicker = (tab) => customDatePickerReportCodes.has(tab?.code)
const parameterOptions = (tab, name) => tab?.parameterOptions?.[name]
  || tab?.report?.parameter_ui_schema?.find(parameter => parameter.name === name)?.options
  || []
const submitHousekeepingInvoice = (tab, parameters) => {
  Object.assign(tab.parameters, parameters)
  executeTab(tab)
}

const activeTemplate = computed(() => {
  const tab = activeTab.value
  const report = effectiveReportForTab(tab)
  const templateId = effectiveTemplateIdForTab(tab)
  if (!report || !templateId) return null
  return report.templates.find(template => Number(template.id) === Number(templateId)) || null
})

const reportViewer = ref(null)

const localToday = () => {
  const date = new Date()
  const offset = date.getTimezoneOffset() * 60000
  return new Date(date.getTime() - offset).toISOString().slice(0, 10)
}

const fetchSystemDate = async () => {
  try {
    const response = await http.get('/system-date')
    const sysDate = response.data?.data?.system_date || localToday()
    systemDate.value = sysDate
    authStore.setSystemDate(sysDate)
  } catch {
    systemDate.value = authStore.systemDate || localToday()
  }
}

let lookupCacheWorkspaceKey = null
const lookupDataCache = new Map()
const lookupInflight = new Map()

const resetLookupCacheIfNeeded = (workspaceKey) => {
  if (lookupCacheWorkspaceKey === workspaceKey) return
  lookupCacheWorkspaceKey = workspaceKey
  lookupDataCache.clear()
  lookupInflight.clear()
}

const fetchLookupOptionsCached = async (source) => {
  if (lookupDataCache.has(source)) {
    return lookupDataCache.get(source)
  }
  if (lookupInflight.has(source)) {
    return lookupInflight.get(source)
  }
  const request = http.get(`/report-lookups/${source}`)
    .then(response => {
      const items = response.data.data || []
      lookupDataCache.set(source, items)
      return items
    })
    .finally(() => {
      lookupInflight.delete(source)
    })
  lookupInflight.set(source, request)
  return request
}

const loadParameterOptionsForTab = async (tab) => {
  if (!tab?.report) return
  const dynamic = (tab.report.parameter_ui_schema || []).filter(parameter => parameter.options_source)
  await Promise.all(dynamic.map(async parameter => {
    if (Array.isArray(tab.parameterOptions[parameter.name]) && tab.parameterOptions[parameter.name].length > 0) {
      return
    }
    try {
      tab.parameterOptions[parameter.name] = await fetchLookupOptionsCached(parameter.options_source)
    } catch (error) {
      if (Number(tab.id) === Number(activeTabId.value)) {
        uiStore.showToast(`Không thể tải danh mục cho “${parameter.label}”`, 'warning')
      }
    }
  }))
}

const loadReports = async ({ restore = true } = {}) => {
  if (!pageActive || !workspaceHydrated) return
  const workspaceKey = pmsWorkspaceKey.value
  const generation = ++workspaceLoadGeneration
  const isCurrentLoad = () => pageActive
    && generation === workspaceLoadGeneration
    && workspaceKey === pmsWorkspaceKey.value
  workspaceOwnerKey = null
  let workspaceLoaded = false
  loading.value = true
  resetLookupCacheIfNeeded(workspaceKey)
  try {
    const response = await http.get('/report-definitions', { params: { active_only: 1 } })
    if (!isCurrentLoad()) return
    const availableReports = response.data.data || []
    const hasReportPermission = authStore.isSuperAdmin
      || authStore.permissions.includes('mgmt.report.view')
    const isTemporaryReportEntry = route.query.report === temporaryReportCode && !hasReportPermission
    reports.value = isTemporaryReportEntry
      ? availableReports.filter(item => item.code === temporaryReportCode)
      : availableReports

    const restored = restoreWorkspace(restore ? reportStore.getPmsWorkspace(workspaceKey) : null)
    workspaceLoaded = true

    // Check initial report code from URL
    const requestedCode = route.query.report
    if (requestedCode) {
      const report = reports.value.find(item => item.code === requestedCode)
      if (report) {
        openReportInTab(report)
        return
      }
    }

    // Đang ở Tổng Quan: giữ các báo cáo đã mở trên thanh tab nhưng không tự mở báo cáo nào.
    if (showDashboard.value) return

    if (restored) {
      const tab = openTabs.value.find(item => Number(item.id) === Number(activeTabId.value))
      if (tab && route.query.report !== tab.code && pageActive) {
        router.replace({ path: route.path, query: { ...route.query, report: tab.code } })
      }
      return
    }

    // Default: Open the first report in dynamic menu if any
    if (reports.value.length > 0) {
      openReportInTab(reports.value[0])
    }
  } catch (error) {
    if (isCurrentLoad()) uiStore.showToast(error.response?.data?.message || 'Không thể tải danh mục báo cáo', 'error')
  } finally {
    if (isCurrentLoad()) {
      workspaceOwnerKey = workspaceLoaded ? workspaceKey : null
      loading.value = false
    }
  }
}

const resolveDefault = (value) => {
  const baseDate = new Date(`${systemDate.value || localToday()}T00:00:00`)
  const localDate = (date) => {
    const offset = date.getTimezoneOffset() * 60000
    return new Date(date.getTime() - offset).toISOString().slice(0, 10)
  }
  if (value === '$today' || value === 'current_date') return localDate(baseDate)
  if (value === '$yesterday') return localDate(new Date(baseDate.getFullYear(), baseDate.getMonth(), baseDate.getDate() - 1))
  if (value === '$month_start') return localDate(new Date(baseDate.getFullYear(), baseDate.getMonth(), 1))
  if (value === '$month_end') return localDate(new Date(baseDate.getFullYear(), baseDate.getMonth() + 1, 0))
  return value ?? ''
}

const parseIsoDate = (value) => {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(String(value || ''))) return null
  const [year, month, day] = String(value).split('-').map(Number)
  return new Date(Date.UTC(year, month - 1, day))
}

const formatIsoDate = date => date.toISOString().slice(0, 10)
const addDays = (date, amount) => new Date(date.getTime() + amount * 86400000)
const mondayOf = date => addDays(date, date.getUTCDay() === 0 ? -6 : 1 - date.getUTCDay())

const vietnamToday = () => {
  const parts = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'Asia/Ho_Chi_Minh',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit'
  }).formatToParts(new Date())
  const values = Object.fromEntries(parts.filter(part => part.type !== 'literal').map(part => [part.type, part.value]))
  return [values.year, values.month, values.day].join('-')
}

const applyWeeklyDateRange = (tab) => {
  if (!isWeeklyRoomReport(tab)) return
  const preset = tab.parameters.p_week_preset || 'this_week'
  if (preset === 'custom') return
  const anchor = parseIsoDate(systemDate.value || vietnamToday()) || parseIsoDate(vietnamToday())
  let start = mondayOf(anchor)
  if (preset === 'last_week') start = addDays(start, -7)
  if (preset === 'next_week') start = addDays(start, 7)
  tab.parameters.p_from_date = formatIsoDate(start)
  tab.parameters.p_to_date = formatIsoDate(addDays(start, 6))
}

const handleReportParameterChange = async (tab, parameter) => {
  if (isWeeklyRoomReport(tab) && parameter.name === 'p_week_preset') applyWeeklyDateRange(tab)
  if (parameter?.cascade_shift_times) {
    const { from, to, default_from: defaultFrom, default_to: defaultTo } = parameter.cascade_shift_times
    const selectedShift = String(tab.parameters[parameter.name] ?? '')
    if (!selectedShift) {
      tab.parameters[from] = defaultFrom
      tab.parameters[to] = defaultTo
    } else {
      try {
        const depositOptions = tab.code === 'DEPOSITS_SALE' && parameter.options_source === 'sale-deposit-shifts'
        const shifts = depositOptions
          ? tab.parameterOptions[parameter.name] || []
          : (await http.get('/shifts')).data?.data || []
        const shift = depositOptions
          ? shifts.find(item => String(item.value) === selectedShift)
          : shifts.find(item => String(item.name) === selectedShift) || shifts.find(item => String(item.id) === selectedShift)
        if (shift && String(tab.parameters[parameter.name] ?? '') === selectedShift) {
          tab.parameters[from] = String(shift.start_time || '').slice(0, 5)
          tab.parameters[to] = String(shift.end_time || '').slice(0, 5)
        }
      } catch {
        uiStore.showToast('Không thể tải giờ ca làm việc', 'error')
      }
    }
  }
  if (parameter?.view_mode || parameter?.maps_to?.parameter) {
    applyUiParameterMappings(tab)
    const report = effectiveReportForTab(tab)
    const templateId = effectiveTemplateIdForTab(tab)
    if (report && templateId) {
      tab.templateSelections[report.code] = templateId
      tab.selectedTemplateId = templateId
    }
    tab.dataset = null
    tab.renderedHtml = ''
    tab.executionReportCode = null
  }
}

const toggleCheckboxParameter = (tab, parameter) => {
  const nextValue = !isTruthy(tab.parameters[parameter.name])
  tab.parameters[parameter.name] = nextValue

  const selectionGroupKey = String(parameter.selection_group?.key || '').trim()
  const isSingleSelection = parameter.selection_group?.mode === 'single' && selectionGroupKey !== ''

  // This rule is defined in the report metadata, so Designer can make any
  // set of checkbox/radio controls mutually exclusive without viewer code.
  if (nextValue && isSingleSelection) {
    ;(tab.report.parameter_ui_schema || [])
      .filter(candidate => candidate.name !== parameter.name)
      .filter(candidate => candidate.selection_group?.mode === 'single')
      .filter(candidate => String(candidate.selection_group?.key || '').trim() === selectionGroupKey)
      .forEach(candidate => {
        tab.parameters[candidate.name] = false
      })
  } else if (nextValue && Array.isArray(parameter.maps_to?.exclusive_with)) {
    // Backward compatibility for report metadata created before selection_group.
    parameter.maps_to.exclusive_with.forEach((name) => {
      tab.parameters[name] = false
    })
  }
  if (nextValue && parameter?.cascade_default_times) {
    const { from, to, default_from: defaultFrom, default_to: defaultTo, always } = parameter.cascade_default_times
    if (always || !tab.parameters[from]) tab.parameters[from] = defaultFrom
    if (always || !tab.parameters[to]) tab.parameters[to] = defaultTo
  }
  handleReportParameterChange(tab, parameter)
}

const isToggleParameter = (parameter) => ['checkbox', 'pill-toggle'].includes(parameter?.control)

const toggleParameter = (tab, parameter) => {
  toggleCheckboxParameter(tab, parameter)
}

const defaultParametersForReport = (report, selectedTemplate = null) => {
  const defaultParams = {}
  const activeTpl = (selectedTemplate && typeof selectedTemplate === 'object')
    ? selectedTemplate
    : (selectedTemplate !== null && selectedTemplate !== undefined
      ? (report.templates || []).find(item => Number(item.id) === Number(selectedTemplate))
      : null)
    || (report.templates || []).find(item => item.is_default)
    || (report.templates || [])[0]
    || null
  const tplDefaults = activeTpl?.parameter_defaults && typeof activeTpl.parameter_defaults === 'object'
    ? activeTpl.parameter_defaults
    : null

  for (const definition of report.parameter_ui_schema || []) {
    let rawDefault = definition.default
    const isDynamicDate = typeof rawDefault === 'string' && rawDefault.startsWith('$')
    if (tplDefaults && Object.prototype.hasOwnProperty.call(tplDefaults, definition.name) && !isDynamicDate) {
      const tplVal = tplDefaults[definition.name]
      if (isToggleParameter(definition)) {
        rawDefault = isTruthy(tplVal)
      } else if (definition.control !== 'date' && definition.control !== 'date-range' && tplVal !== null && tplVal !== undefined) {
        rawDefault = tplVal
      }
    }
    const resolved = resolveDefault(rawDefault)
    const options = definition.options || []
    const firstOption = options[0]
    const legacyDefault = definition.name === 'p_sort_by'
      ? 'Room'
      : definition.name === 'p_order_by'
        ? 'ASC'
        : ''
    defaultParams[definition.name] = definition.control === 'multi-select'
      ? (Array.isArray(resolved) ? resolved : (resolved ? String(resolved).split(',').map(value => value.trim()).filter(Boolean) : []))
      : isToggleParameter(definition)
        ? Boolean(resolved)
        : resolved || (
          ['select', 'radio'].includes(definition.control) && firstOption !== undefined
            ? (firstOption.value ?? firstOption)
            : legacyDefault || resolved
        )
  }
  if (report.code === 'DEPOSITS_SALE' && route.path.startsWith('/reservation') && !defaultParams.p_department?.length) {
    const department = report.parameter_ui_schema?.find(field => field.name === 'p_department')
    if (department) defaultParams.p_department = department.control === 'multi-select' ? ['MR'] : 'MR'
  }
  return defaultParams
}

// Tab lưu từ phiên trước chỉ dùng lại khi tham số khớp cấu hình hiện tại; báo cáo đổi tham số
// (vd. dựng lại Store) thì lấy giá trị mặc định cho tham số mới và bỏ kết quả cũ đã dựng.
const snapshotMatchesReport = (report, snapshot) => {
  const saved = snapshot?.parameters
  if (!saved) return false
  const fields = report.parameter_ui_schema || []
  const names = fields.map(item => item.name)
  const newServiceLookup = fields.some(field => field.options_source === 'revenue-detail-services')
  if (report.code === 'SERVICE_REVENUE_DETAIL' && newServiceLookup && snapshot.serviceDetailLookup !== 'revenue-detail-services') return false
  return names.every(name => Object.hasOwn(saved, name)) && Object.keys(saved).every(name => names.includes(name))
    && !fields.some(field => field.default === '$today' && saved[field.name] === 'current_date')
}

const restoredParameters = (report, snapshot) => {
  const defaults = defaultParametersForReport(report)
  const saved = snapshot?.parameters || {}
  const fields = report.parameter_ui_schema || []
  return Object.fromEntries(fields.map(field => {
    const { name } = field
    const needsDateRepair = field.default === '$today' && saved[name] === 'current_date'
    const outdatedFreeDefault = report.code === 'SERVICE_REVENUE_DETAIL' && name === 'p_view_free'
      && field.default === true && snapshot?.serviceDetailLookup !== 'revenue-detail-services'
    const clearedLegacyZero = report.code === 'BOOKING_LOG_BY_TIME'
      && ['p_source_code', 'p_market_segment', 'p_booking_status'].includes(name)
      && field.control === 'select' && String(saved[name] ?? '') === '0'
    return [name, Object.hasOwn(saved, name) && !needsDateRepair && !outdatedFreeDefault && !clearedLegacyZero
      ? saved[name]
      : defaults[name]]
  }))
}

const defaultTemplateForModule = (report) => {
  const templates = report?.templates || []
  if (report?.code === 'ROOM_FORECAST' && route.path.startsWith('/housekeeping')) {
    const hkTemplate = templates.find(item => item.report === 'ROOM_FORECAST_HOUSEKEEPING_13')
    if (hkTemplate) return hkTemplate
  }
  return templates.find(item => item.is_default) || templates[0] || null
}

const createReportTab = (report, snapshot = null) => {
  const usable = snapshotMatchesReport(report, snapshot)
  const isStaleSystemDate = Boolean(
    usable
    && snapshot?.savedSystemDate
    && systemDate.value
    && String(snapshot.savedSystemDate).slice(0, 10) !== String(systemDate.value).slice(0, 10),
  )
  const freshUsable = usable && !isStaleSystemDate
  const moduleDefault = defaultTemplateForModule(report)
  const initialTemplateId = report.templates.some(item => Number(item.id) === Number(snapshot?.selectedTemplateId))
    && !(report.code === 'ROOM_FORECAST' && route.path.startsWith('/housekeeping') && !snapshot?.selectedTemplateId)
    ? snapshot.selectedTemplateId
    : moduleDefault?.id || null
  return reactive({
  id: report.id,
  code: report.code,
  name: report.name,
  report,
  parameters: restoredParameters(report, snapshot),
  parameterOptions: {
    ...Object.fromEntries((report.parameter_ui_schema || []).map(parameter => [parameter.name, parameter.options || []])),
    ...(usable ? snapshot.parameterOptions : {}),
  },
  selectedTemplateId: initialTemplateId,
  templateSelections: freshUsable && snapshot?.templateSelections
    ? snapshot.templateSelections
    : {
        [report.code]: initialTemplateId,
      },
  dataset: freshUsable ? snapshot.dataset || null : null,
  renderedHtml: freshUsable ? snapshot.renderedHtml || '' : '',
  // Bản lưu cũ chưa ghi ngôn ngữ thì coi là tiếng Việt.
  renderedLang: snapshot?.renderedLang || 'vi',
  savedSystemDate: freshUsable ? snapshot?.savedSystemDate || systemDate.value || '' : (systemDate.value || ''),
  executionReportCode: freshUsable ? snapshot?.executionReportCode || null : null,
  viewerState: freshUsable && snapshot?.viewerState
    ? { ...snapshot.viewerState }
    : { scrollTop: 0, scrollLeft: 0, currentPage: 1, viewMode: 'continuous' },
  renderVersion: 0,
  viewStyle: snapshot?.viewStyle === 'print' ? 'print' : 'interactive',
  executing: false,
  rendering: false,
  exporting: false,
  })
}

const restoreWorkspace = (workspace) => {
  if (!workspace?.openTabs?.length) return false
  const restoredTabs = workspace.openTabs.map(snapshot => {
    const report = reports.value.find(item => Number(item.id) === Number(snapshot.reportId))
    return report ? createReportTab(report, snapshot) : null
  }).filter(Boolean)
  if (!restoredTabs.length) return false

  openTabs.value = restoredTabs
  activeTabId.value = restoredTabs.some(tab => Number(tab.id) === Number(workspace.activeTabId))
    ? workspace.activeTabId
    : restoredTabs[0].id
  const currentTab = restoredTabs.find(tab => Number(tab.id) === Number(activeTabId.value)) || restoredTabs[0]
  if (currentTab) {
    loadParameterOptionsForTab(currentTab)
  }
  return true
}

const openReportInTab = (report) => {
  let tab = openTabs.value.find(t => t.id === report.id)
  if (!tab) {
    tab = createReportTab(report)

    openTabs.value.push(tab)
    loadParameterOptionsForTab(tab)
  }

  activeTabId.value = report.id
  if (route.query.report !== report.code && pageActive) {
    router.replace({ path: route.path, query: { ...route.query, report: report.code } })
  }
}

const selectTab = (tabId) => {
  const tab = openTabs.value.find(t => t.id === tabId)
  if (tab) {
    activeTabId.value = tabId
    loadParameterOptionsForTab(tab)
    if (pageActive) {
      router.replace({ path: route.path, query: { ...route.query, report: tab.code } })
    }
  }
}

const closeTab = (tabId) => {
  const index = openTabs.value.findIndex(t => t.id === tabId)
  if (index !== -1) {
    openTabs.value.splice(index, 1)

    if (activeTabId.value === tabId) {
      if (openTabs.value.length > 0) {
        const newActiveTab = openTabs.value[Math.min(index, openTabs.value.length - 1)]
        activeTabId.value = newActiveTab.id
        if (pageActive) {
          router.replace({ path: route.path, query: { ...route.query, report: newActiveTab.code } })
        }
      } else {
        activeTabId.value = null
        const newQuery = { ...route.query }
        delete newQuery.report
        if (pageActive) {
          router.replace({ path: route.path, query: newQuery })
        }
      }
    }
  }
}

const normalizeReportParameters = (tab) => {
  for (const definition of tab.report.parameter_ui_schema || []) {
    if (definition.required) continue
    if (tab.parameters[definition.name] !== '' && tab.parameters[definition.name] !== null && tab.parameters[definition.name] !== undefined) continue

    const firstOption = (definition.options || [])[0]
    const legacyDefault = definition.name === 'p_sort_by'
      ? 'Room'
      : definition.name === 'p_order_by'
        ? 'ASC'
        : ''

    if (firstOption !== undefined) {
      tab.parameters[definition.name] = firstOption.value ?? firstOption
    } else if (legacyDefault) {
      tab.parameters[definition.name] = legacyDefault
    }
  }
}

const applyUiParameterMappings = (tab) => {
  const definitions = (tab.report.parameter_ui_schema || [])
    .filter(parameter => parameter.maps_to?.parameter)
    .filter(parameter => isVisibleReportParameter(tab, parameter))
    .sort((left, right) => Number(right.maps_to?.priority || 0) - Number(left.maps_to?.priority || 0))
  const targets = new Set(definitions.map(parameter => parameter.maps_to.parameter))

  for (const target of targets) {
    const targetDefinitions = definitions.filter(parameter => parameter.maps_to.parameter === target)
    const activeNames = new Set(targetDefinitions
      .filter(parameter => isTruthy(tab.parameters[parameter.name]))
      .map(parameter => parameter.name))
    const candidates = targetDefinitions.flatMap((parameter) => {
      if (!activeNames.has(parameter.name)) return []

      const direct = [{
        value: parameter.maps_to.value,
        priority: Number(parameter.maps_to.priority || 0),
      }]
      const combinations = (parameter.maps_to.combinations || [])
        .filter(combination => (combination.with || []).every(name => activeNames.has(name)))
        .map(combination => ({
          value: combination.value,
          priority: Number(combination.priority ?? parameter.maps_to.priority ?? 0),
        }))

      return [...direct, ...combinations]
    }).filter(candidate => candidate.value !== undefined && candidate.value !== null)
      .sort((left, right) => right.priority - left.priority)

    tab.parameters[target] = candidates[0]?.value
      ?? targetDefinitions[0]?.maps_to.empty_value
      ?? tab.parameters[target]
  }
}

const reportParametersPayload = (tab, report = tab.report) => {
  applyUiParameterMappings(tab)
  const definitions = report.parameter_ui_schema || []
  const parameterNames = [...new Set([
    ...reportParameterNames(report),
    ...definitions
      .filter(definition => !definition.ui_only || definition.name === 'p_show_detail' || definition.name === 'p_group_by_night')
      .map(definition => definition.name)
      .filter(Boolean),
  ])]
  return Object.fromEntries(
    parameterNames.map(name => {
      const value = tab.parameters[name]
      const definition = definitions.find(item => item.name === name)
      const normalized = definition?.control === 'multi-select' && Array.isArray(value) ? value.join(',') : value
      // A linked report can have an optional parameter that the source tab does
      // not render (for example p_source_code). Send an explicit empty value so
      // the procedure contract remains complete.
      return [name, normalized === undefined ? '' : normalized]
    })
  )
}

const hasEmptySelectOption = (tab, parameter) => (
  tab.parameterOptions[parameter.name] || parameter.options || []
).some(option => (option?.value ?? option) === '')

const selectOptions = (tab, parameter) => tab.parameterOptions[parameter.name] || parameter.options || []

const multiSelectOptions = (tab, parameter) => tab.parameterOptions[parameter.name] || parameter.options || []

const dropdownSearch = reactive({})

const dropdownKey = (tab, parameter) => `${tab?.id ?? 'x'}:${parameter?.name ?? ''}`

const normalizeSearchText = (value) => String(value ?? '')
  .normalize('NFD')
  .replace(/[\u0300-\u036f]/g, '')
  .replace(/đ/g, 'd')
  .replace(/Đ/g, 'D')
  .toLowerCase()
  .trim()

const filteredParameterOptions = (tab, parameter) => {
  const options = selectOptions(tab, parameter)
  const query = normalizeSearchText(dropdownSearch[dropdownKey(tab, parameter)] || '')
  if (!query) return options
  return options.filter(option => {
    const label = normalizeSearchText(option?.label ?? option)
    const value = normalizeSearchText(option?.value ?? option)
    return label.includes(query) || value.includes(query)
  })
}

const isSearchableSelect = (tab, parameter) => parameter?.control === 'select'
  && (Boolean(parameter?.options_source) || selectOptions(tab, parameter).length > 6)

const selectedSelectLabel = (tab, parameter) => {
  const current = tab?.parameters?.[parameter.name]
  const options = selectOptions(tab, parameter)
  const match = options.find(option => String(option?.value ?? option) === String(current ?? ''))
  if (match) return match?.label ?? match
  if (current === '' || current === null || current === undefined) {
    return parameter.empty_label || '-- Chọn --'
  }
  if (String(current) === '0' && !options.some(option => String(option?.value ?? option) === '0')) {
    return parameter.empty_label || '-- Chọn --'
  }
  return String(current)
}

const defaultEmptySelectOption = (tab, parameter) => selectOptions(tab, parameter).find(option => {
  const value = option?.value ?? option
  if (value === '') return true
  if (String(value) === '0' && String(parameter.default ?? '') === '0') return true
  return String(value) === '0' && /tất cả|all/i.test(String(option?.label ?? ''))
})

const isSelectEmpty = (tab, parameter) => {
  const current = tab?.parameters?.[parameter.name]
  if (current === '' || current === null || current === undefined) return true
  const options = selectOptions(tab, parameter)
  if (String(current) === '0' && !options.some(option => String(option?.value ?? option) === '0')) return true
  const fallback = defaultEmptySelectOption(tab, parameter)
  return Boolean(fallback) && String(current) === String(fallback?.value ?? fallback)
}

const chooseSelectOption = (tab, parameter, value, event) => {
  if (isParameterDisabled(tab, parameter)) return
  tab.parameters[parameter.name] = value
  dropdownSearch[dropdownKey(tab, parameter)] = ''
  handleReportParameterChange(tab, parameter)
  const details = event?.target?.closest?.('details[data-report-dropdown]')
  if (details) details.open = false
}

const clearSelectValue = (tab, parameter) => {
  if (isParameterDisabled(tab, parameter)) return
  const emptyOption = defaultEmptySelectOption(tab, parameter)
  tab.parameters[parameter.name] = emptyOption ? (emptyOption?.value ?? '') : ''
  dropdownSearch[dropdownKey(tab, parameter)] = ''
  handleReportParameterChange(tab, parameter)
}

const clearMultiSelect = (tab, parameter) => {
  tab.parameters[parameter.name] = []
}

const isCashierFilter = (tab, parameter) => tab?.code === 'RECEPTION_CASHIER_SHIFT'
  && ['p_department', 'p_user'].includes(parameter.name)

const multiSelectAllValues = (tab, parameter) => multiSelectOptions(tab, parameter)
  .map(option => option.value ?? option)
  .filter(value => value !== '' && value != null)

const closeReportDropdowns = (event) => {
  if (event.type === 'keydown' && event.key !== 'Escape') return

  if (exportMenuOpen.value) {
    const menuEl = reportWorkspace.value?.querySelector?.('[data-report-export-menu]')
    if (event.type === 'keydown' || !menuEl?.contains?.(event.target)) {
      exportMenuOpen.value = false
    }
  }

  for (const details of reportWorkspace.value?.querySelectorAll('details[data-report-dropdown][open]') ?? []) {
    if (event.type === 'keydown' || !details.contains(event.target)) {
      details.open = false
      const key = details.getAttribute('data-dropdown-key')
      if (key) dropdownSearch[key] = ''
    }
  }
}

const handleDropdownToggle = (tab, parameter, event) => {
  if (!event?.target?.open) {
    dropdownSearch[dropdownKey(tab, parameter)] = ''
  }
}

const multiSelectLabel = (tab, parameter) => {
  const selected = Array.isArray(tab.parameters[parameter.name]) ? tab.parameters[parameter.name] : []
  if (!selected.length && isCashierFilter(tab, parameter)) {
    return parameter.name === 'p_department' ? 'Chọn bộ phận' : 'Chọn người dùng'
  }
  if (!selected.length) return parameter.empty_label || '-- Tất cả --'
  const options = multiSelectOptions(tab, parameter)
  const labels = selected.map(value => options.find(option => (option?.value ?? option) === value)?.label ?? value)
  return labels.length > 2 ? `${labels.slice(0, 2).join(', ')} (+${labels.length - 2})` : labels.join(', ')
}

const syncTemplateSummary = (tab, summary, report = tab?.report) => {
  if (!tab || !summary?.id) return
  const template = (report?.templates || []).find(item => Number(item.id) === Number(summary.id))
  if (template) Object.assign(template, summary)
}

// Nhãn trên báo cáo do backend dịch lúc render (theo header X-Language), nên HTML đã lưu gắn với
// ngôn ngữ + phiên bản bản dịch; Chế độ dịch thì HTML có thêm dấu để bấm sửa từng nhãn.
const currentReportLang = () => [
  localStorage.getItem('pms_lang') || 'vi',
  dictionaryVersion(),
  isEditMode.value ? 'edit' : '',
].filter(Boolean).join('|')
const reportRenderHeaders = () => (isEditMode.value ? { 'X-Translation-Edit': '1' } : {})

const executeTab = async (tab) => {
  applyUiParameterMappings(tab)
  const report = effectiveReportForTab(tab)
  const templateId = effectiveTemplateIdForTab(tab)
  if (!tab || !report || !templateId) return
  normalizeReportParameters(tab)
  applyWeeklyDateRange(tab)
  const sourceNames = new Set(reportParameterNames(report))
  const missing = (report.parameter_ui_schema || [])
    .filter(item => sourceNames.has(item.name))
    .filter(item => item.required && (tab.parameters[item.name] === '' || tab.parameters[item.name] === undefined || (item.control === 'multi-select' && (!Array.isArray(tab.parameters[item.name]) || tab.parameters[item.name].length === 0))))
  if (missing.length) {
    uiStore.showToast(`Vui lòng nhập: ${missing.map(item => item.label).join(', ')}`, 'warning')
    return
  }
  tab.templateSelections[report.code] = templateId
  tab.selectedTemplateId = templateId
  tab.executing = true
  const lang = currentReportLang()
  try {
    const response = await http.post(`/report-definitions/${report.id}/execute`, {
      parameters: reportParametersPayload(tab, report), template_id: templateId
    }, { timeout: 120000, headers: reportRenderHeaders() })
    syncTemplateSummary(tab, response.data.template, report)
    tab.dataset = response.data.data
    tab.renderedHtml = response.data.html
    tab.renderedLang = lang
    tab.executionReportCode = report.code
    tab.renderVersion = (Number(tab.renderVersion) || 0) + 1
    uiStore.showToast(`Đã tải ${tab.dataset.summary?.row_count || 0} dòng dữ liệu từ Store`, 'success')
  } catch (error) {
    // Lỗi không có message từ API (mạng, quá thời gian, lỗi JS khi nhận kết quả) chỉ hiện câu chung; ghi console để tra cứu.
    console.error('[report] execute failed', tab.code, error)
    tab.dataset = null
    tab.renderedHtml = ''
    uiStore.showToast(error.response?.data?.message || 'Không thể chạy báo cáo. Kiểm tra Store và tham số.', 'error')
  } finally {
    tab.executing = false
  }
}

const changeTemplateForTab = async (tab) => {
  const report = executedReportForTab(tab)
  const templateId = effectiveTemplateIdForTab(tab)
  if (!tab || !tab.dataset || tab.executing || !report || !templateId) return
  tab.rendering = true
  const lang = currentReportLang()
  try {
    const response = await http.post(`/report-definitions/${report.id}/render`, {
      template_id: templateId,
      data: tab.dataset
    }, { headers: reportRenderHeaders() })
    syncTemplateSummary(tab, response.data.template, report)
    tab.renderedHtml = response.data.html
    tab.renderedLang = lang
    tab.renderVersion = (Number(tab.renderVersion) || 0) + 1
  } catch (error) {
    uiStore.showToast(error.response?.data?.message || 'Không thể đổi mẫu đầu ra', 'error')
  } finally {
    tab.rendering = false
  }
}

const printReportForTab = (tab) => {
  if (!tab || !tab.renderedHtml) return
  reportViewer.value?.printAll()
}

const handleViewerStateUpdate = (tab, payload) => {
  if (!payload) return
  const targetTab = payload.tabKey !== undefined && payload.tabKey !== ''
    ? openTabs.value.find(item => String(item.id) === String(payload.tabKey)) || tab
    : tab
  if (!targetTab) return
  targetTab.viewerState = {
    scrollTop: Math.max(0, Number(payload.scrollTop) || 0),
    scrollLeft: Math.max(0, Number(payload.scrollLeft) || 0),
    currentPage: Math.max(1, Number(payload.currentPage) || 1),
    viewMode: payload.viewMode === 'single' ? 'single' : 'continuous',
  }
}

const isMultiPageReport = () => Number(reportViewer.value?.getPageCount?.() || 1) > 1

const exportImageForTab = async (tab, mode = 'all', format = 'png') => {
  if (!tab || !tab.renderedHtml || tab.exporting) return
  exportMenuOpen.value = false
  tab.exporting = true
  try {
    const fileBase = `${String(tab.report?.code || 'report').toLowerCase()}_${new Date().toISOString().slice(0, 10)}`
    const ok = await reportViewer.value?.exportAsImage?.(fileBase, mode, format)
    if (!ok) uiStore.showToast('Không thể xuất hình ảnh báo cáo.', 'error')
  } catch (error) {
    console.error('[report] image export failed', tab.code, error)
    uiStore.showToast('Không thể xuất hình ảnh báo cáo.', 'error')
  } finally {
    tab.exporting = false
  }
}

const handleExportMenuAction = (tab, action) => {
  exportMenuOpen.value = false
  if (action === 'xlsx' || action === 'pdf' || action === 'docx') {
    exportReportForTab(tab, action)
    return
  }
  if (action === 'png-all') {
    exportImageForTab(tab, 'all', 'png')
    return
  }
  if (action === 'png-current') {
    exportImageForTab(tab, 'current', 'png')
    return
  }
  if (action === 'jpg-all') {
    exportImageForTab(tab, 'all', 'jpg')
    return
  }
  if (action === 'jpg-current') {
    exportImageForTab(tab, 'current', 'jpg')
  }
}

const navigateFromReport = (location, openInNewTab = false) => {
  if (openInNewTab) {
    const resolved = router.resolve(location)
    window.open(resolved.href, '_blank', 'noopener')
    return
  }
  router.push(location)
}

// R581: Nhấp đúp mã BK trong báo cáo mở trên CÙNG tab trình duyệt và giữ nguyên phân hệ đang đứng
// (Ctrl/Cmd + nhấp đúp vẫn mở tab mới nếu người dùng chủ động muốn).
const openBookingFromReport = (payload) => {
  const isObject = payload && typeof payload === 'object'
  const bookingCode = isObject ? String(payload.bookingCode || '').trim() : String(payload || '').trim()
  if (!bookingCode) return
  const openInNewTab = Boolean(isObject && payload.openInNewTab)
  const currentModule = resolveModulePath(route.path)

  if (isObject && payload.target === 'checkout') {
    const query = { tab: 'checkout', bookingCode }
    if (payload.roomId) query.roomId = payload.roomId

    if (currentModule === '/reports' || currentModule === '/frontdesk') {
      if (!canOpenScreen(authStore, currentModule, { tab: 'checkout' })) {
        uiStore.showToast('Bạn không có quyền xem hóa đơn phòng.', 'warning')
        return
      }
      navigateFromReport({ path: currentModule, query }, openInNewTab)
      return
    }

    if (currentModule === '/reservation') {
      if (canOpenScreen(authStore, '/reservation', { tab: 'checkout' })) {
        navigateFromReport({ path: '/reservation', query }, openInNewTab)
        return
      }
      uiStore.showToast('Bạn không có quyền xem hóa đơn phòng.', 'warning')
      return
    }

    // /housekeeping không có tab checkout riêng -> chuyển /frontdesk nếu có quyền
    if (canOpenScreen(authStore, '/frontdesk', { tab: 'checkout' })) {
      navigateFromReport({ path: '/frontdesk', query }, openInNewTab)
      return
    }
    uiStore.showToast('Bạn không có quyền xem hóa đơn phòng.', 'warning')
    return
  }

  const bookingQuery = { tab: 'create-res', bookingCode }
  if (currentModule === '/reports' || currentModule === '/frontdesk' || currentModule === '/reservation') {
    if (!canOpenScreen(authStore, currentModule, { tab: 'create-res' })) {
      uiStore.showToast('Bạn không có quyền xem thông tin đăng ký.', 'warning')
      return
    }
    navigateFromReport({ path: currentModule, query: bookingQuery }, openInNewTab)
    return
  }

  if (canOpenScreen(authStore, '/frontdesk', { tab: 'create-res' })) {
    navigateFromReport({ path: '/frontdesk', query: bookingQuery }, openInNewTab)
    return
  }
  if (canOpenScreen(authStore, '/reservation', { tab: 'create-res' })) {
    navigateFromReport({ path: '/reservation', query: bookingQuery }, openInNewTab)
    return
  }
  uiStore.showToast('Bạn không có quyền xem thông tin đăng ký.', 'warning')
}

// Nhấp đúp ô số liệu có data-pms-drill (vd. Báo cáo tổng doanh thu): mở báo cáo đích với đúng tham số rồi chạy luôn.
const openReportFromDrill = async ({ report: code, parameters = {} }) => {
  const report = reports.value.find(item => item.code === code)
  if (!report) {
    uiStore.showToast('Bạn chưa có quyền xem báo cáo chi tiết hoặc báo cáo chưa được bật.', 'warning')
    return
  }
  openReportInTab(report)
  const tab = openTabs.value.find(item => item.id === report.id)
  if (!tab) return
  const nextParameters = { ...defaultParametersForReport(report) }
  for (const [name, value] of Object.entries(parameters)) {
    const definition = (report.parameter_ui_schema || []).find(item => item.name === name)
    if (!definition) continue
    if (definition.control === 'multi-select') {
      nextParameters[name] = String(value ?? '').split(',').map(item => item.trim()).filter(Boolean)
    } else if (isToggleParameter(definition)) {
      nextParameters[name] = Boolean(Number(value))
    } else {
      nextParameters[name] = value
    }
  }
  tab.parameters = nextParameters
  await executeTab(tab)
}

const exportReportForTab = async (tab, format) => {
  const report = executedReportForTab(tab)
  const templateId = effectiveTemplateIdForTab(tab)
  if (!tab?.dataset || !report || !templateId || tab.exporting) return
  tab.exporting = true
  try {
    const response = await http.post(`/report-definitions/${report.id}/exports`, {
      parameters: reportParametersPayload(tab, report),
      template_id: templateId,
      format
    }, { responseType: 'arraybuffer', timeout: 120000 })
    const extension = format === 'xlsx' ? 'xlsx' : format
    const mimeTypes = {
      pdf: 'application/pdf',
      xlsx: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
      docx: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
    }
    const disposition = response.headers['content-disposition'] || ''
    const match = disposition.match(/filename="?([^";]+)"?/i)
    const url = URL.createObjectURL(new Blob([response.data], {
      type: response.headers['content-type'] || mimeTypes[format]
    }))
    const anchor = document.createElement('a')
    anchor.href = url
    anchor.download = match?.[1] || `${tab.report.code}_${new Date().toISOString().slice(0, 10)}.${extension}`
    document.body.appendChild(anchor)
    anchor.click()
    anchor.remove()
    window.setTimeout(() => URL.revokeObjectURL(url), 1000)
  } catch (error) {
    uiStore.showToast(error.response?.data?.message || `Không thể xuất ${format.toUpperCase()}`, 'error')
  } finally {
    tab.exporting = false
  }
}

const csvCell = (value) => `"${String(value ?? '').replaceAll('"', '""')}"`
const downloadCsvForTab = (tab) => {
  if (!tab) return
  const rows = tab.dataset?.rows || []
  const fields = tab.dataset?.fields?.map(item => item.name) || Object.keys(rows[0] || {})
  if (!fields.length) {
    uiStore.showToast('Báo cáo không có dữ liệu để xuất CSV', 'warning')
    return
  }
  const content = [fields.map(csvCell).join(','), ...rows.map(row => fields.map(field => csvCell(row[field])).join(','))].join('\r\n')
  const blob = new Blob([`\ufeff${content}`], { type: 'text/csv;charset=utf-8' })
  const url = URL.createObjectURL(blob)
  const anchor = document.createElement('a')
  anchor.href = url
  anchor.download = `${tab.report.code}_${new Date().toISOString().slice(0, 10)}.csv`
  anchor.click()
  URL.revokeObjectURL(url)
}

const syncTabTemplateSelectionForReport = (tab, report) => {
  const templates = report?.templates || []
  const currentId = tab.templateSelections?.[report.code]
    ?? (report.code === tab.report?.code ? tab.selectedTemplateId : null)
  const matched = templates.find(item => Number(item.id) === Number(currentId))
  const resolvedId = matched?.id
    || templates.find(item => item.is_default)?.id
    || templates[0]?.id
    || null
  tab.templateSelections[report.code] = resolvedId
  return resolvedId
}

const refreshReportDefinition = async (reportId) => {
  const response = await http.get(`/report-definitions/${reportId}`)
  const report = response.data.data
  const reportIndex = reports.value.findIndex(item => Number(item.id) === Number(report.id))
  if (reportIndex !== -1) reports.value[reportIndex] = report
  return report
}

const handleTemplateSaved = async (event) => {
  const templateId = Number(event.detail?.templateId)
  if (!templateId) return

  const affectedReportIds = new Set()
  for (const report of reports.value) {
    if ((report.templates || []).some(template => Number(template.id) === templateId)) {
      affectedReportIds.add(Number(report.id))
    }
  }
  for (const tab of openTabs.value) {
    if ((tab.report?.templates || []).some(template => Number(template.id) === templateId)) {
      affectedReportIds.add(Number(tab.report.id))
    }
    const linked = linkedReportForTab(tab)
    if (linked && (linked.templates || []).some(template => Number(template.id) === templateId)) {
      affectedReportIds.add(Number(linked.id))
    }
  }
  if (!affectedReportIds.size) return

  try {
    const refreshedEntries = await Promise.all(
      [...affectedReportIds].map(async reportId => [reportId, await refreshReportDefinition(reportId)]),
    )
    const refreshedById = new Map(refreshedEntries)

    const tabsToRerender = []
    for (const tab of openTabs.value) {
      let touched = false
      const freshPrimary = refreshedById.get(Number(tab.report?.id))
      if (freshPrimary) {
        tab.report = freshPrimary
        syncTabTemplateSelectionForReport(tab, freshPrimary)
        touched = true
      }

      const linked = linkedReportForTab(tab)
      const freshLinked = linked ? refreshedById.get(Number(linked.id)) : null
      if (freshLinked) {
        syncTabTemplateSelectionForReport(tab, freshLinked)
        touched = true
      }

      if (!touched) continue

      const nextSelectedId = effectiveTemplateIdForTab(tab)
      if (tab.selectedTemplateId !== nextSelectedId) {
        if (Number(tab.id) === Number(activeTabId.value)) {
          skipNextTemplateRenderTabId = tab.id
        }
        tab.selectedTemplateId = nextSelectedId
      }

      const executedReport = executedReportForTab(tab)
      if (tab.dataset && executedReport && refreshedById.has(Number(executedReport.id)) && effectiveTemplateIdForTab(tab)) {
        tabsToRerender.push(tab)
      }
    }

    await Promise.all(tabsToRerender.map(tab => changeTemplateForTab(tab)))
  } catch (error) {
    uiStore.showToast(error.response?.data?.message || 'Không thể cập nhật mẫu báo cáo vừa lưu', 'warning')
  }
}

// Đổi ngôn ngữ, sửa bản dịch hoặc bật/tắt Chế độ dịch: dựng lại HTML từ dữ liệu đã có, không chạy lại Store.
watch(() => [activeTab.value, isEditMode.value, dictionaryRevision.value], ([tab]) => {
  if (tab?.dataset && tab.renderedHtml && tab.renderedLang !== currentReportLang()) changeTemplateForTab(tab)
})

// Watch active tab template change (guard tab switches so switching tabs does not spuriously re-render)
watch(
  () => [activeTab.value?.id ?? null, activeTab.value?.selectedTemplateId ?? null],
  ([tabId, val], [oldTabId, oldVal]) => {
    if (!tabId || tabId !== oldTabId) {
      skipNextTemplateRenderTabId = null
      return
    }
    if (skipNextTemplateRenderTabId === tabId) {
      skipNextTemplateRenderTabId = null
      return
    }
    if (val && oldVal && val !== oldVal && activeTab.value) {
      const report = effectiveReportForTab(activeTab.value)
      if (report) activeTab.value.templateSelections[report.code] = val
      changeTemplateForTab(activeTab.value)
    }
  },
)

// Watch p_show_room_details for EXPECTED_BREAKFAST to auto switch templates without racing executeTab
watch(
  () => [activeTab.value?.id ?? null, activeTab.value?.parameters?.p_show_room_details],
  ([tabId, showDetails], [oldTabId, oldShowDetails]) => {
    if (!tabId || tabId !== oldTabId || showDetails === oldShowDetails) return
    const tab = activeTab.value
    if (!['EXPECTED_BREAKFAST', 'EXPECTED_BREAKFAST_1', 'EXPECTED_BREAKFAST_2'].includes(tab?.code)) return
    const templates = tab.report?.templates || []
    if (templates.length <= 1) return

    const target = templates.find(t =>
      showDetails
        ? (t.report?.includes('DETAIL') || t.name?.includes('Chi tiết'))
        : (t.report?.includes('SUMMARY') || t.report?.includes('_1_') || t.name?.includes('Tổng hợp'))
    )
    if (target && target.id !== tab.selectedTemplateId) {
      tab.templateSelections[tab.report.code] = target.id
      if (tab.dataset) {
        skipNextTemplateRenderTabId = tab.id
        tab.selectedTemplateId = target.id
        executeTab(tab)
      } else {
        tab.selectedTemplateId = target.id
      }
    }
  },
)

// Watch route parameter change
watch(() => route.query.report, code => {
  if (!pageActive) return
  if (code) {
    const report = reports.value.find(item => item.code === code)
    if (report && report.id !== activeTabId.value) {
      openReportInTab(report)
    }
  } else {
    if (activeTab.value && !showDashboard.value) {
      router.replace({ path: route.path, query: { ...route.query, report: activeTab.value.code } })
    }
  }
})

watch(openTabs, queueWorkspaceSave, { deep: true })

watch(pmsWorkspaceKey, async (nextKey, previousKey) => {
  if (!pageActive) return
  if (!previousKey || nextKey === previousKey) return
  flushWorkspaceSave()
  workspaceOwnerKey = null
  workspaceLoadGeneration += 1
  reports.value = []
  openTabs.value = []
  activeTabId.value = null
  await loadReports({ restore: true })
}, { flush: 'sync' })

const handleNightAuditCompleted = async () => {
  if (!pageActive) return
  await fetchSystemDate()
  const activeDate = systemDate.value || ''
  for (const tab of openTabs.value) {
    if (!tab) continue
    tab.savedSystemDate = ''
    if (tab.dataset && !tab.executing) {
      await executeTab(tab)
      tab.savedSystemDate = activeDate
    } else {
      tab.dataset = null
      tab.renderedHtml = ''
    }
  }
  flushWorkspaceSave()
}

onMounted(async () => {
  window.addEventListener('pms:report-template-saved', handleTemplateSaved)
  window.addEventListener('pms:night-audit-completed', handleNightAuditCompleted)
  window.addEventListener('pagehide', flushWorkspaceSave)
  window.addEventListener('pointerdown', closeReportDropdowns, true)
  window.addEventListener('keydown', closeReportDropdowns)
  await reportStore.hydratePmsWorkspaces()
  if (!pageActive) return
  await fetchSystemDate()
  if (!pageActive) return
  workspaceHydrated = true
  await loadReports()
})

watch(() => authStore.settings?.report_sidebar_collapsed, (val) => {
  if (typeof val === 'boolean' && !sidebarSaveTimer) {
    sidebarCollapsed.value = val
  }
})

onActivated(() => {
  pageActive = true
  const code = route.query.report
  if (code) {
    const report = reports.value.find(item => item.code === code)
    if (report && report.id !== activeTabId.value) {
      openReportInTab(report)
    }
  }
})

onDeactivated(() => {
  pageActive = false
  exportMenuOpen.value = false
  flushWorkspaceSave()
})

onBeforeUnmount(() => {
  pageActive = false
  if (sidebarSaveTimer) window.clearTimeout(sidebarSaveTimer)
  flushWorkspaceSave()
  workspaceOwnerKey = null
  workspaceLoadGeneration += 1
  window.removeEventListener('pms:report-template-saved', handleTemplateSaved)
  window.removeEventListener('pms:night-audit-completed', handleNightAuditCompleted)
  window.removeEventListener('pagehide', flushWorkspaceSave)
  window.removeEventListener('pointerdown', closeReportDropdowns, true)
  window.removeEventListener('keydown', closeReportDropdowns)
})
</script>

<template>
  <RoomManagementPage v-if="route.query.tab === 'manage-rooms'" />
  <div v-else ref="reportWorkspace" class="relative flex h-full min-h-0 bg-slate-100 text-[#000000D9]">
    <LoadingOverlay :show="loading || activeTab?.executing || activeTab?.rendering" />
    <main class="flex min-w-0 flex-1 flex-col">
      <!-- Tabs Bar -->
      <div v-if="openTabs.length > 0" class="h-11 shrink-0 border-b border-slate-200 bg-slate-50">
        <div ref="reportTabs" @wheel="handleReportTabsWheel" class="report-tabs flex h-full min-w-0 items-end gap-1 overflow-x-auto overflow-y-hidden px-4">
        <div v-for="tab in openTabs" :key="tab.id"
          @click="selectTab(tab.id)"
          class="-mb-px flex h-[36px] shrink-0 cursor-pointer items-center gap-2 rounded-t-lg border-x border-t border-b-transparent px-3 py-2 text-[12px] font-semibold transition-all"
          :class="activeTabId === tab.id && !showDashboard
            ? 'bg-white border-slate-200 text-[#000000D9] shadow-xs relative z-10'
            : 'bg-slate-100/60 border-transparent text-[#000000D9] hover:bg-slate-100'"
        >
          <span class="whitespace-nowrap">{{ tab.name }}</span>
          <button @click.stop="closeTab(tab.id)" class="flex cursor-pointer items-center justify-center rounded-full border-none bg-transparent p-0.5 text-[#000000D9] hover:bg-slate-200">
            <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
            </svg>
          </button>
        </div>
        </div>
      </div>

      <DashboardOverview v-if="showDashboard" class="min-h-0 flex-1" @open-booking="openBookingFromReport" />
      <!-- Tab Content Workspace -->
      <template v-else-if="activeTab">
        <SalespersonRevenuePanel
          v-if="isSalespersonInteractiveTab(activeTab)"
          :tab="activeTab"
          :report="activeTab.report"
          :system-date="systemDate"
          :salespersons="parameterOptions(activeTab, 'p_sales_person')"
          :loading="activeTab.executing"
          :exporting="activeTab.exporting"
          @execute="executeTab(activeTab)"
          @export-excel="exportReportForTab(activeTab, 'xlsx')"
          @open-booking="openBookingFromReport"
          @switch-print-view="activeTab.viewStyle = 'print'"
        />

        <div v-else class="flex min-h-0 flex-1">
          <!-- Report parameters sidebar with collapse/expand divider toggle (R525) -->
          <div class="relative flex shrink-0">
            <aside
              class="shrink-0 overflow-y-auto border-r border-slate-200 bg-white transition-all duration-200"
              :class="sidebarCollapsed ? 'w-0 overflow-hidden border-r-0 p-0 opacity-0 pointer-events-none' : 'w-[300px] p-4'"
            >
            <h3 class="mb-4 text-xs font-semibold uppercase tracking-wider text-[#000000D9]">Điều kiện báo cáo</h3>
            <label
              v-if="(effectiveReportForTab(activeTab)?.templates || []).length > 1"
              class="mb-4 flex flex-col gap-1.5 text-xs font-semibold text-[#000000D9]"
            >
              <span>Mẫu đầu ra</span>
              <select
                v-model="activeTab.selectedTemplateId"
                class="h-8 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-xs font-normal text-[#000000D9]"
              >
                <option
                  v-for="template in effectiveReportForTab(activeTab)?.templates || []"
                  :key="template.id"
                  :value="template.id"
                >
                  {{ template.name }}{{ template.is_default ? ' (Mặc định)' : '' }}
                </option>
              </select>
            </label>
            <HousekeepingInvoiceFilters
              v-if="isHousekeepingInvoiceReport(activeTab)"
              v-model="activeTab.parameters"
              :parameter-schema="activeTab.report.parameter_ui_schema || []"
              :system-date="systemDate"
              :shifts="parameterOptions(activeTab, 'p_shift')"
              :departments="parameterOptions(activeTab, 'p_department')"
              :users="parameterOptions(activeTab, 'p_user')"
              :sort-options="parameterOptions(activeTab, 'p_order_by')"
              :loading="activeTab.executing"
              :disabled="!activeTab.selectedTemplateId"
              @submit="submitHousekeepingInvoice(activeTab, $event)"
            />

            <template v-else>
              <div v-if="!(activeTab.report.parameter_ui_schema || []).filter(item => item.control !== 'hidden').length" class="mb-4 rounded-lg bg-slate-50 p-3 text-xs text-slate-400">
                Báo cáo này không cần tham số.
              </div>

              <div v-for="group in reportParameterGroups(activeTab)" :key="group.key" :class="parameterGroupClass(group)">
              <div v-for="parameter in group.parameters" :key="parameter.name" :class="parameterItemClass(group)" :style="parameterItemStyle(parameter, group)">
              <template v-if="parameter.control === 'checkbox'">
                <div class="flex h-8 items-center gap-2">
                  <button type="button" :disabled="isParameterDisabled(activeTab, parameter)" @click="toggleCheckboxParameter(activeTab, parameter)" class="relative inline-flex h-5 w-9 shrink-0 items-center rounded-full transition-colors focus:outline-none focus:ring-2 focus:ring-sky-500 focus:ring-offset-1 disabled:cursor-not-allowed disabled:opacity-50" :class="isTruthy(activeTab.parameters[parameter.name]) ? 'bg-sky-500' : 'bg-slate-300'">
                    <span class="inline-block h-3.5 w-3.5 transform rounded-full bg-white shadow-sm transition-transform" :class="isTruthy(activeTab.parameters[parameter.name]) ? 'translate-x-[18px]' : 'translate-x-1'"></span>
                  </button>
                  <span>{{ parameter.label }} <span v-if="parameter.required" class="text-red-500">*</span></span>
                </div>
              </template>

              <template v-else-if="parameter.control === 'pill-toggle'">
                <button
                  type="button"
                  :disabled="isParameterDisabled(activeTab, parameter)"
                  @click="toggleParameter(activeTab, parameter)"
                  class="mt-1 inline-flex h-8 min-w-28 items-center justify-center rounded-lg border px-3 text-xs font-semibold transition-colors focus:outline-none focus:ring-2 focus:ring-sky-500 focus:ring-offset-1 disabled:cursor-not-allowed disabled:opacity-50"
                  :class="isTruthy(activeTab.parameters[parameter.name]) ? 'border-sky-600 bg-sky-600 text-white' : 'border-slate-300 bg-white text-[#000000D9]'"
                >
                  {{ isTruthy(activeTab.parameters[parameter.name]) ? (parameter.active_label || parameter.label) : (parameter.inactive_label || parameter.label) }}
                </button>
              </template>

              <template v-else>
                {{ parameter.label }} <em v-if="parameter.required" class="not-italic text-red-500">*</em>
              </template>

              <div v-if="parameter.control === 'radio'" class="mt-1 flex flex-wrap items-center gap-4 text-xs font-normal text-[#000000D9]">
                <label v-for="option in activeTab.parameterOptions[parameter.name] || parameter.options || []" :key="option.value ?? option" class="inline-flex cursor-pointer items-center gap-1.5 whitespace-nowrap">
                  <input v-model="activeTab.parameters[parameter.name]" type="radio" :disabled="isParameterDisabled(activeTab, parameter)" :name="`${activeTab.id}-${parameter.name}`" :value="option.value ?? option" class="h-4 w-4 border-sky-500 text-sky-600 focus:ring-sky-500 disabled:cursor-not-allowed disabled:opacity-50" />
                  <span>{{ option.label ?? option }}</span>
                  <span v-if="option.tooltip" :title="option.tooltip" class="inline-flex h-4 w-4 items-center justify-center rounded-full border border-slate-300 text-xs font-semibold text-slate-500" aria-label="Thông tin">i</span>
                </label>
              </div>

              <details
                v-else-if="parameter.control === 'multi-select'"
                data-report-dropdown="multi-select"
                :data-dropdown-key="dropdownKey(activeTab, parameter)"
                :data-cashier-filter="isCashierFilter(activeTab, parameter) ? parameter.name : null"
                @toggle="handleDropdownToggle(activeTab, parameter, $event)"
                class="relative mt-1 font-normal"
              >
                <summary class="flex h-8 cursor-pointer list-none items-center justify-between gap-1.5 rounded-lg border border-slate-200 bg-white px-3 text-xs text-[#000000D9]" :class="parameter.required ? 'input-required' : ''">
                  <span class="min-w-0 flex-1 truncate" :class="!activeTab.parameters[parameter.name]?.length ? 'text-[#A8B0BF]' : ''" :data-no-translate="parameter.options_source && activeTab.parameters[parameter.name]?.length ? '' : null">{{ multiSelectLabel(activeTab, parameter) }}</span>
                  <span class="flex shrink-0 items-center gap-1.5">
                    <button
                      v-if="activeTab.parameters[parameter.name]?.length"
                      type="button"
                      title="Xóa lựa chọn"
                      aria-label="Xóa lựa chọn"
                      class="inline-flex h-4 w-4 items-center justify-center rounded text-slate-400 hover:bg-slate-100 hover:text-slate-700"
                      @click.stop.prevent="clearMultiSelect(activeTab, parameter)"
                    >
                      ×
                    </button>
                    <span class="text-slate-400">▾</span>
                  </span>
                </summary>
                <div class="absolute z-30 mt-1 max-h-72 w-full overflow-y-auto rounded-lg border border-slate-200 bg-white p-2 shadow-lg">
                  <input
                    v-if="multiSelectOptions(activeTab, parameter).length > 5"
                    v-model="dropdownSearch[dropdownKey(activeTab, parameter)]"
                    type="text"
                    placeholder="Tìm kiếm..."
                    class="mb-1.5 h-8 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-xs font-normal text-[#000000D9] placeholder:text-[#A8B0BF] outline-none focus:border-sky-400"
                    @click.stop
                  />
                  <div class="mb-1.5 flex flex-wrap gap-1">
                    <button
                      type="button"
                      class="btn-pms-secondary h-8"
                      :disabled="!multiSelectAllValues(activeTab, parameter).length"
                      @click="activeTab.parameters[parameter.name] = multiSelectAllValues(activeTab, parameter)"
                    >
                      Chọn tất cả
                    </button>
                    <button
                      type="button"
                      class="btn-pms-secondary h-8"
                      :disabled="!activeTab.parameters[parameter.name]?.length"
                      @click="activeTab.parameters[parameter.name] = []"
                    >
                      Bỏ chọn tất cả
                    </button>
                  </div>
                  <label v-for="option in filteredParameterOptions(activeTab, parameter)" :key="option.value ?? option" class="flex cursor-pointer items-center gap-2 rounded px-2 py-1.5 text-xs text-[#000000D9] hover:bg-slate-50">
                    <input v-model="activeTab.parameters[parameter.name]" type="checkbox" :value="option.value ?? option" class="h-3.5 w-3.5 rounded border-slate-300 text-sky-600 focus:ring-sky-500" />
                    <span :data-no-translate="parameter.options_source ? '' : null">{{ option.label ?? option }}</span>
                  </label>
                  <div v-if="!filteredParameterOptions(activeTab, parameter).length" class="px-2 py-1 text-xs text-slate-400">Không tìm thấy dữ liệu</div>
                </div>
              </details>

              <details
                v-else-if="isSearchableSelect(activeTab, parameter)"
                data-report-dropdown="select"
                :data-dropdown-key="dropdownKey(activeTab, parameter)"
                @toggle="handleDropdownToggle(activeTab, parameter, $event)"
                class="relative mt-1 font-normal"
                :class="isParameterDisabled(activeTab, parameter) ? 'pointer-events-none opacity-60' : ''"
              >
                <summary
                  class="flex h-8 cursor-pointer list-none items-center justify-between gap-1.5 rounded-lg border border-slate-200 bg-white px-3 text-xs text-[#000000D9]"
                  :class="[
                    parameter.required ? 'input-required' : '',
                    isParameterDisabled(activeTab, parameter) ? 'cursor-not-allowed bg-slate-100 text-slate-400' : '',
                  ]"
                >
                  <span class="min-w-0 flex-1 truncate" :class="isSelectEmpty(activeTab, parameter) ? 'text-[#A8B0BF]' : ''" :data-no-translate="parameter.options_source && !isSelectEmpty(activeTab, parameter) ? '' : null">{{ selectedSelectLabel(activeTab, parameter) }}</span>
                  <span class="flex shrink-0 items-center gap-1.5">
                    <button
                      v-if="!isSelectEmpty(activeTab, parameter) && !isParameterDisabled(activeTab, parameter) && (!parameter.required || hasEmptySelectOption(activeTab, parameter))"
                      type="button"
                      title="Xóa lựa chọn"
                      aria-label="Xóa lựa chọn"
                      class="inline-flex h-4 w-4 items-center justify-center rounded text-slate-400 hover:bg-slate-100 hover:text-slate-700"
                      @click.stop.prevent="clearSelectValue(activeTab, parameter)"
                    >
                      ×
                    </button>
                    <span class="text-slate-400">▾</span>
                  </span>
                </summary>
                <div class="absolute z-30 mt-1 max-h-72 w-full overflow-y-auto rounded-lg border border-slate-200 bg-white p-2 shadow-lg">
                  <input
                    v-model="dropdownSearch[dropdownKey(activeTab, parameter)]"
                    type="text"
                    placeholder="Tìm kiếm..."
                    class="mb-1.5 h-8 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-xs font-normal text-[#000000D9] placeholder:text-[#A8B0BF] outline-none focus:border-sky-400"
                    @click.stop
                  />
                  <button
                    v-if="!hasEmptySelectOption(activeTab, parameter) && !dropdownSearch[dropdownKey(activeTab, parameter)]"
                    type="button"
                    class="flex w-full items-center rounded px-2 py-1.5 text-left text-xs text-[#000000D9] hover:bg-slate-50"
                    :class="isSelectEmpty(activeTab, parameter) ? 'bg-sky-50 font-semibold text-sky-700' : ''"
                    @click="chooseSelectOption(activeTab, parameter, '', $event)"
                  >
                    -- Chọn --
                  </button>
                  <button
                    v-for="option in filteredParameterOptions(activeTab, parameter)"
                    :key="option.value ?? option"
                    type="button"
                    class="flex w-full items-center rounded px-2 py-1.5 text-left text-xs text-[#000000D9] hover:bg-slate-50"
                    :class="String(activeTab.parameters[parameter.name] ?? '') === String(option.value ?? option) ? 'bg-sky-50 font-semibold text-sky-700' : ''"
                    @click="chooseSelectOption(activeTab, parameter, option.value ?? option, $event)"
                  >
                    <span class="truncate" :data-no-translate="parameter.options_source ? '' : null">{{ option.label ?? option }}</span>
                  </button>
                  <div v-if="!filteredParameterOptions(activeTab, parameter).length" class="px-2 py-1 text-xs text-slate-400">Không tìm thấy dữ liệu</div>
                </div>
              </details>

              <select v-else-if="parameter.control === 'select'" v-model="activeTab.parameters[parameter.name]" :disabled="isParameterDisabled(activeTab, parameter)" @change="handleReportParameterChange(activeTab, parameter)" class="mt-1 h-8 w-full rounded-lg border border-slate-200 bg-white px-3 text-xs disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-400" :class="parameter.required ? 'input-required' : ''">
                <option v-if="!hasEmptySelectOption(activeTab, parameter)" value="">-- Chọn --</option>
                <option v-for="option in selectOptions(activeTab, parameter)" :key="option.value ?? option" :value="option.value ?? option">
                  {{ option.label ?? option }}
                </option>
              </select>

              <select v-else-if="parameter.control === 'branch-context'" disabled class="mt-1 w-full cursor-not-allowed rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-normal text-[#000000D9]">
                <option>{{ authStore.activeBranch?.name || authStore.activeBranch?.code || 'Chi nhánh hiện tại' }}</option>
              </select>

              <ReportDateRangePicker
                v-else-if="parameter.control === 'date-range'"
                v-model:start-date="activeTab.parameters[parameter.name]"
                v-model:end-date="activeTab.parameters[parameter.range_end_parameter]"
                :system-date="systemDate"
                :required-highlight="parameter.required"
              />

              <SingleDatePicker
                v-else-if="parameter.control === 'date'"
                v-model="activeTab.parameters[parameter.name]"
                :start-date="activeTab.parameters[parameter.name] || systemDate"
                :input-class="parameter.required ? 'input-required' : ''"
                placeholder="dd/mm/yyyy"
                four-digit-year
              />
              <input v-else-if="!isToggleParameter(parameter)" v-model="activeTab.parameters[parameter.name]" :disabled="isParameterDisabled(activeTab, parameter)" :type="parameter.control || 'text'" class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-xs outline-none focus:border-sky-400 disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-400" :class="parameter.required ? 'input-required' : ''" />
              </div>
              </div>

              <button :disabled="activeTab.executing || !activeTab.selectedTemplateId" @click="executeTab(activeTab)" class="mt-2 flex w-full items-center justify-center gap-2 rounded-lg border-none bg-sky-600 px-4 py-2.5 text-xs font-black text-white shadow-sm disabled:opacity-50">
                <LoaderCircle v-if="activeTab.executing" class="h-4 w-4 animate-spin" /><Play v-else class="h-4 w-4" />
                {{ activeTab.executing ? 'Đang tải dữ liệu...' : 'Hiển thị báo cáo' }}
              </button>
            </template>

            <div v-if="activeTab.dataset && (showDatasetDimensions || activeTab.dataset.summary?.truncated)" class="mt-4 rounded-lg border border-emerald-100 bg-emerald-50 p-3 text-xs font-semibold text-emerald-700">
              <span v-if="showDatasetDimensions">{{ activeTab.dataset.summary?.row_count || 0 }} dòng · {{ activeTab.dataset.fields?.length || 0 }} cột</span>
              <span v-if="activeTab.dataset.summary?.truncated" class="block text-amber-600">Dữ liệu đã bị giới hạn theo cấu hình Store.</span>
            </div>
            </aside>
            <button
              type="button"
              data-sidebar-toggle
              :title="sidebarCollapsed ? 'Mở rộng điều kiện báo cáo' : 'Thu gọn điều kiện báo cáo'"
              :aria-label="sidebarCollapsed ? 'Mở rộng điều kiện báo cáo' : 'Thu gọn điều kiện báo cáo'"
              @click="toggleSidebarCollapsed"
              class="absolute -right-3 top-1/2 z-20 flex h-10 w-6 -translate-y-1/2 cursor-pointer items-center justify-center rounded-r-lg border border-slate-300 bg-white text-slate-600 shadow-xs hover:bg-sky-50 hover:text-sky-700"
            >
              <ChevronRight v-if="sidebarCollapsed" class="h-4 w-4" />
              <ChevronLeft v-else class="h-4 w-4" />
            </button>
          </div>

          <!-- Report viewer -->
          <section class="relative flex min-w-0 flex-1 flex-col overflow-hidden bg-slate-200">
            <div v-if="activeTab.rendering" class="absolute inset-0 z-20 flex items-center justify-center bg-white/60">
              <LoaderCircle class="h-7 w-7 animate-spin text-sky-600" />
            </div>

            <div v-if="!activeTab.renderedHtml" class="flex h-full min-h-96 items-center justify-center p-6">
              <div class="text-center text-slate-400">
                <FileText class="mx-auto mb-3 h-12 w-12 opacity-30" />
                <p class="text-sm font-bold">Chọn điều kiện và bấm “Hiển thị báo cáo”</p>
                <p class="mt-1 text-xs">Store sẽ được chạy trên database của chi nhánh hiện tại.</p>
              </div>
            </div>

            <ReportViewer
              v-else
              ref="reportViewer"
              :html="activeTab.renderedHtml"
              :template="activeTemplate"
              :tab-key="activeTab.id"
              :render-version="activeTab.renderVersion"
              :initial-state="activeTab.viewerState"
              @open-booking="openBookingFromReport"
              @open-report="openReportFromDrill"
              @update:view-state="handleViewerStateUpdate(activeTab, $event)"
            >
              <template #toolbar-left>
                <button
                  v-if="activeTab.code === 'SALESPERSON_REVENUE_SUMMARY' && activeTab.viewStyle === 'print'"
                  type="button"
                  class="btn-pms-secondary h-8 shrink-0"
                  @click="activeTab.viewStyle = 'interactive'"
                >
                  <Table2 class="h-4 w-4" /> Bảng tương tác
                </button>
              </template>
              <template #toolbar-actions>
                <div class="relative" data-report-export-menu>
                  <button
                    v-feature="route.path.startsWith('/housekeeping') ? ['hk.report.create', 'Xuất báo cáo buồng phòng'] : null"
                    type="button"
                    :disabled="!activeTab.renderedHtml || activeTab.exporting"
                    class="btn-pms-secondary h-8"
                    @click="exportMenuOpen = !exportMenuOpen"
                  >
                    <Download class="h-4 w-4" />
                    <span>Xuất file</span>
                    <ChevronDown class="h-3.5 w-3.5" />
                  </button>
                  <div
                    v-if="exportMenuOpen"
                    class="absolute right-0 z-30 mt-1 w-48 rounded-lg border border-slate-200 bg-white p-1 shadow-lg"
                  >
                    <button
                      type="button"
                      :disabled="!activeTab.dataset || activeTab.exporting"
                      class="flex w-full items-center gap-2 rounded px-2.5 py-1.5 text-left text-xs font-normal text-[#000000D9] hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                      @click="handleExportMenuAction(activeTab, 'xlsx')"
                    >
                      <Download class="h-3.5 w-3.5" /> Excel (.xlsx)
                    </button>
                    <button
                      type="button"
                      :disabled="!activeTab.dataset || activeTab.exporting"
                      class="flex w-full items-center gap-2 rounded px-2.5 py-1.5 text-left text-xs font-normal text-[#000000D9] hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                      @click="handleExportMenuAction(activeTab, 'pdf')"
                    >
                      <FileText class="h-3.5 w-3.5" /> PDF (.pdf)
                    </button>
                    <template v-if="isMultiPageReport()">
                      <button
                        type="button"
                        :disabled="!activeTab.renderedHtml || activeTab.exporting"
                        class="flex w-full items-center gap-2 rounded px-2.5 py-1.5 text-left text-xs font-normal text-[#000000D9] hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                        @click="handleExportMenuAction(activeTab, 'png-all')"
                      >
                        <ImageIcon class="h-3.5 w-3.5" /> Tất cả trang (PNG)
                      </button>
                      <button
                        type="button"
                        :disabled="!activeTab.renderedHtml || activeTab.exporting"
                        class="flex w-full items-center gap-2 rounded px-2.5 py-1.5 text-left text-xs font-normal text-[#000000D9] hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                        @click="handleExportMenuAction(activeTab, 'png-current')"
                      >
                        <ImageIcon class="h-3.5 w-3.5" /> Trang hiện tại (PNG)
                      </button>
                      <button
                        type="button"
                        :disabled="!activeTab.renderedHtml || activeTab.exporting"
                        class="flex w-full items-center gap-2 rounded px-2.5 py-1.5 text-left text-xs font-normal text-[#000000D9] hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                        @click="handleExportMenuAction(activeTab, 'jpg-all')"
                      >
                        <ImageIcon class="h-3.5 w-3.5" /> Tất cả trang (JPG)
                      </button>
                      <button
                        type="button"
                        :disabled="!activeTab.renderedHtml || activeTab.exporting"
                        class="flex w-full items-center gap-2 rounded px-2.5 py-1.5 text-left text-xs font-normal text-[#000000D9] hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                        @click="handleExportMenuAction(activeTab, 'jpg-current')"
                      >
                        <ImageIcon class="h-3.5 w-3.5" /> Trang hiện tại (JPG)
                      </button>
                    </template>
                    <template v-else>
                      <button
                        type="button"
                        :disabled="!activeTab.renderedHtml || activeTab.exporting"
                        class="flex w-full items-center gap-2 rounded px-2.5 py-1.5 text-left text-xs font-normal text-[#000000D9] hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                        @click="handleExportMenuAction(activeTab, 'png-all')"
                      >
                        <ImageIcon class="h-3.5 w-3.5" /> Hình ảnh (PNG)
                      </button>
                      <button
                        type="button"
                        :disabled="!activeTab.renderedHtml || activeTab.exporting"
                        class="flex w-full items-center gap-2 rounded px-2.5 py-1.5 text-left text-xs font-normal text-[#000000D9] hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                        @click="handleExportMenuAction(activeTab, 'jpg-all')"
                      >
                        <ImageIcon class="h-3.5 w-3.5" /> Hình ảnh (JPG)
                      </button>
                    </template>
                    <button
                      type="button"
                      :disabled="!activeTab.dataset || activeTab.exporting"
                      class="flex w-full items-center gap-2 rounded px-2.5 py-1.5 text-left text-xs font-normal text-[#000000D9] hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                      @click="handleExportMenuAction(activeTab, 'docx')"
                    >
                      <FileText class="h-3.5 w-3.5" /> Word (.docx)
                    </button>
                  </div>
                </div>
              </template>
            </ReportViewer>
          </section>
        </div>
      </template>
      <div v-else class="flex flex-1 items-center justify-center text-sm text-slate-400">
        Chưa có báo cáo nào được mở. Vui lòng chọn báo cáo từ menu hệ thống.
      </div>
    </main>
  </div>
</template>

<style scoped>
.report-tabs {
  scrollbar-color: #94a3b8 transparent;
  scrollbar-width: thin;
}

.report-tabs::-webkit-scrollbar {
  height: 6px;
}

.report-tabs::-webkit-scrollbar-thumb {
  background: #94a3b8;
  border-radius: 9999px;
}

.report-tabs::-webkit-scrollbar-track {
  background: transparent;
}
</style>
