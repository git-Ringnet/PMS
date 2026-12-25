<script setup>
import { ref, computed, onMounted, onActivated, watch, onBeforeUnmount, onDeactivated, nextTick } from 'vue'
import { toPng } from 'html-to-image'
import { useRouter, useRoute } from 'vue-router'
import { useRoomStore } from '@/stores/room-store'
import { ROOM_STATUSES, ROOM_STATUS_CODES, ROOM_STATUS_ICON_MAP, roomService } from '@/services/room-service'
import http from '@/services/http'
import { housekeepingStatistics, isLockedRoom as isHousekeepingLocked } from '@/pages/reservation/room-map-housekeeping-stats'
import { useUiStore } from '@/stores/ui-store'
import { useAuthStore } from '@/stores/auth-store'
import { usePermission } from '@/composables/usePermission'
import { lockRoomMove as apiLockRoomMove, unlockRoomMove as apiUnlockRoomMove, fetchSystemDate, checkInRoomWithConfirmations, undoCheckInRoom, fetchBooking, fetchPaymentMethods, fetchCurrencies, fetchHotelSettings } from '@/services/booking-service'
import { t } from '@/utils/i18n'
import { TEXT_THEME } from '@/utils/theme'
import BookingDetailModal from '@/components/BookingDetailModal.vue'
import RoomMoveModal from '@/components/RoomMoveModal.vue'
import RoomIcon from '@/components/RoomIcon.vue'
import SingleDatePicker from '@/components/SingleDatePicker.vue'
import DepositModal from './components/DepositModal.vue'
import AvailableRoomsPage from './AvailableRoomsPage.vue'
import RoomManagementPage from '@/pages/room-management/RoomManagementPage.vue'
import RoomPlanPage from './RoomPlanPage.vue'
import ShiftWorkPage from './ShiftWorkPage.vue'
import LockRoomPage from './LockRoomPage.vue'
import CompanySettingsPage from '@/pages/config/company/CompanySettingsPage.vue'
import LostAndFound from '@/pages/housekeeping/components/LostAndFound.vue'
import CreateRegistrationPage from './CreateRegistrationPage.vue'
import CheckInPage from './CheckInPage.vue'
import ResidenceDeclarationPage from './ResidenceDeclarationPage.vue'
import BreakfastPage from '@/pages/frontdesk/BreakfastPage.vue'
import QuickAssignModal from './components/QuickAssignModal.vue'
import { isTomorrowOnlyRoom, isBookedNotCheckedInMenu, isVacantRoomMenu } from '@/utils/room-map-tomorrow'
import HelpGuidePopover from '@/components/HelpGuidePopover.vue'
import LoadingOverlay from '@/components/LoadingOverlay.vue'
import echo from '@/services/echo'
import ReportsPage from '@/pages/reports/ReportsPage.vue'
import GeneralSearchPage from '@/pages/frontdesk/GeneralSearchPage.vue'
import CheckoutPage from '@/pages/frontdesk/CheckoutPage.vue'
import ActivityLogTab from '@/pages/system/components/ActivityLogTab.vue'
import { frontdeskModulePath, isRoomMapRouteOwned, moduleContextFromPath, resolveModulePath } from '@/utils/module-route'
import { useHkStore } from '@/stores/hk-store'
import { compareRooms, matchesRoomStatusFilter } from '@/utils/hk-room-status'
import { EXACT_POSITION_VERSION, resolveExactPosition, useExactLayout } from '@/utils/room-map-exact'
import { applyHousekeepingFlags } from '@/utils/room-housekeeping-flags'
import { renderPrintSlot, writeSlotPreview } from '@/utils/print-slot'
import { PRINT_SLOTS, buildWorksheetTemplatePages } from '@/utils/print-slot-data'
import { hkPrintRoomFromRoomMap, getEnglishShiftName, buildWorksheetLegend, legendGridHtml, openHkPrintPreview, worksheetPagesHtml, supervisorChecklistHtml, WORKSHEET_PRINT_STYLE, SUPERVISOR_PRINT_STYLE } from '@/utils/hk-print-templates'

const roomStore = useRoomStore()
const uiStore = useUiStore()
const hkStore = useHkStore()
const authStore = useAuthStore()
const { can } = usePermission()
const route = useRoute()
const router = useRouter()

const getQueryParam = (name) => {
  if (typeof window === 'undefined') return null
  const params = new URLSearchParams(window.location.search)
  return params.get(name)
}

// Dòng 502: trang này được KeepAlive giữ lại ở nhiều module. Bản đang ẩn không được đọc
// route của module khác, nếu không sẽ dựng thêm Tạo đăng ký/Hóa đơn/Tìm kiếm ẩn chạy song song.
// Trang cha truyền module: trang có thể được dựng lúc đang ẩn, khi đó route là của module khác
// và sơ đồ phòng nhận nhầm module, bấm menu không đổi màn (phải F5).
const props = defineProps({ modulePath: { type: String, default: '' } })
const ownerModulePath = props.modulePath || resolveModulePath(route.path)
// Dòng 448: ở module Quản lý (/reports) trang này chỉ dùng cho Tạo đăng ký; không có tab = Tổng quan.
const routeTab = () => {
  const tab = route.query.tab || getQueryParam('tab')
  if (ownerModulePath === '/reports') return tab || 'overview'
  return tab || 'room-map'
}
const currentTab = ref(routeTab())
// Dòng 404 & R581: các tab giữ lại khi chuyển tab (KeepAlive), quay lại không tải lại
const KEPT_TABS = { history: ActivityLogTab, search: GeneralSearchPage, 'lock-room': LockRoomPage, reports: ReportsPage }
const keptTabComponent = computed(() => KEPT_TABS[currentTab.value] || null)
watch(() => [route.path, routeTab()], ([path, tab]) => {
  if (isRoomMapRouteOwned(ownerModulePath, path, tab)) currentTab.value = tab
})
const moduleContext = computed(() => moduleContextFromPath(ownerModulePath))
const canChangeRoomStatus = ref(false)
const canCancelCheckIn = ref(false)
const systemDate = ref(authStore.systemDate || localStorage.getItem('pms_system_date') || '')
const hotelSettings = ref({})
const showRoomLockModal = ref(false)
const roomLockForm = ref({ room: null, lockType: 'OOO', startDate: '', endDate: '', reason: '' })
const lockEndDateInput = ref(null)
const roomLockModalPos = ref({ x: 0, y: 0 })
let roomLockDragOffset = { x: 0, y: 0 }

const createRegRef = ref(null)
const showDetailModal = ref(false)
const showBookingDetailModal = ref(false)
const selectedBookingRoom = ref(null)
const showRoomMoveModal = ref(false)
const roomMoveBookingId = ref('')
const roomMoveBookingRoomId = ref('')
const showDepositModal = ref(false)
const depositBooking = ref({ id: null, name: '', code: '', rooms: [], deposits: [] })
const depositPaymentMethods = ref([])
const depositCurrencies = ref([])
const showStatsModal = ref(false)
const popupStats = ref(null)
const popupStatsError = ref(false)
let popupStatsRequest = 0
const showRoomMapPrintMenu = ref(false)
const isLoaded = ref(false)
const isInitialLoad = ref(true)
let pollingInterval = null
const isRoomPlanLoading = ref(false)
const checkInDisplayMode = ref('')

watch(currentTab, (newTab) => {
  if (newTab === 'room-plan') {
    isRoomPlanLoading.value = true
  } else {
    isRoomPlanLoading.value = false
  }
}, { immediate: true })

function handleMetricClick(metric) {
  filterByStatus(metric)
  checkInDisplayMode.value = metric === 'arrival'
    ? 'arrivals'
    : metric === 'departure'
      ? 'departures'
      : metric === 'inhouse'
        ? 'occupied'
        : ''
  isGridMode.value = false
}

function handleCurrentClick() {
  resetAllFilters()
  checkInDisplayMode.value = ''
  isGridMode.value = true
}

const showSearch = ref(false)
async function loadRoomStatusPermission() {
  if (moduleContext.value === 'reservation') {
    canChangeRoomStatus.value = false
    canCancelCheckIn.value = false
    return
  }

  try {
    const response = await roomService.getRoomStatusPermission(moduleContext.value)
    canChangeRoomStatus.value = response?.data?.can_change_room_status === true
    canCancelCheckIn.value = response?.data?.can_cancel_checkin === true
  } catch (error) {
    canChangeRoomStatus.value = moduleContext.value === 'housekeeping'
    canCancelCheckIn.value = false
    console.error('Khong the tai quyen doi trang thai phong:', error)
  }
}

watch(moduleContext, loadRoomStatusPermission, { immediate: true })

const showFilters = ref(false)
const showSettings = ref(false)
const selectedRoomIds = ref([])
const bulkRoomStatus = ref('')
const isBulkUpdating = ref(false)
const showBulkStatusMenu = ref(false)
const bulkStatusOptions = [
  { code: 'vacant_ready', label: 'Sẵn sàng', icon: 'double-check', iconClass: 'text-[#38bdf8]' },
  { code: 'vacant_dirty', label: 'Phòng bẩn', icon: 'dirty', iconClass: 'text-sky-500' },
  { code: 'turndown', label: 'Lau dọn', icon: 'checkout', iconClass: 'text-sky-500' },
  { code: 'ooo', label: 'Phòng OOO', icon: 'ooo', iconClass: 'text-amber-500' },
  { code: 'oos', label: 'Phòng OOS', icon: 'oos', iconClass: 'text-sky-500' },
  { code: 'is_housekeeping_service', label: 'Dịch vụ dọn phòng', icon: 'housekeeping-service', iconClass: 'text-sky-500', isHousekeepingFlag: true },
  { code: 'is_priority_cleaning', label: 'Phòng ưu tiên dọn', icon: 'priority', iconClass: 'text-sky-500', isHousekeepingFlag: true },
  { code: 'is_do_not_disturb', label: 'Phòng không làm phiền', icon: 'dnd', iconClass: 'text-sky-500', isHousekeepingFlag: true },
]

const settings = ref({
  iconSizes: {
    group1: 20,
    group2: 20,
    group3: 10,
    group4: 16,
    group5: 20,
  },
  textSizes: {
    roomNumber: 18,
    roomType: 10,
    guestName: 11,
  },
  exactPosition: true,
  floorOrientation: 'Ngang',
  roomWidth: 200,
  roomHeight: 110
})

const getRoomMapStorageKey = () => {
  const uid = authStore.user?.id || 'default'
  return `pms_room_map_custom_settings_${uid}`
}

// Auto scale / zoom layout state
const autoScale = ref(true)
const manualScale = ref(1.0)
const scaleFactor = ref(1.0)

function calculateScale() {
  if (autoScale.value) {
    const width = typeof window !== 'undefined' ? window.innerWidth : 1440
    if (width < 1440) {
      scaleFactor.value = Math.max(0.78, width / 1440)
    } else {
      scaleFactor.value = 1.0
    }
  } else {
    scaleFactor.value = manualScale.value
  }
}

function applyRoomMapSettings(source) {
  if (!source) return
  if (source.iconSizes) {
    settings.value.iconSizes = {
      group1: parseInt(source.iconSizes?.group1 ?? 20),
      group2: parseInt(source.iconSizes?.group2 ?? 20),
      group3: parseInt(source.iconSizes?.group3 ?? 10),
      group4: parseInt(source.iconSizes?.group4 ?? 16),
      group5: parseInt(source.iconSizes?.group5 ?? 20),
    }
  }
  if (source.textSizes) {
    settings.value.textSizes = {
      roomNumber: parseInt(source.textSizes?.roomNumber ?? 18),
      roomType: parseInt(source.textSizes?.roomType ?? 10),
      guestName: parseInt(source.textSizes?.guestName ?? 11),
    }
  }
  // Task 569 (note 03/12): mặc định bật Vị trí chính xác (cài đặt cũ chưa có phiên bản -> bật)
  settings.value.exactPosition = resolveExactPosition(source)
  if (source.floorOrientation) {
    settings.value.floorOrientation = source.floorOrientation
  }
  if (source.roomWidth !== undefined) {
    settings.value.roomWidth = parseInt(source.roomWidth)
  }
  if (source.roomHeight !== undefined) {
    settings.value.roomHeight = parseInt(source.roomHeight)
  }
  if (source.autoScale !== undefined) {
    autoScale.value = source.autoScale !== false && source.autoScale !== 'false'
  }
  if (source.scale !== undefined) {
    manualScale.value = parseFloat(source.scale ?? 1.0)
  }
  calculateScale()
}

function loadPersistedSettings() {
  let localSaved = null
  try {
    const raw = localStorage.getItem(getRoomMapStorageKey())
    if (raw) localSaved = JSON.parse(raw)
  } catch (_) {}

  const source = authStore.settings?.room_map || localSaved
  if (source) {
    applyRoomMapSettings(source)
  }
}

watch(() => authStore.settings?.room_map, (newRoomMapSettings) => {
  if (newRoomMapSettings) {
    applyRoomMapSettings(newRoomMapSettings)
    try {
      localStorage.setItem(getRoomMapStorageKey(), JSON.stringify(newRoomMapSettings))
    } catch (_) {}
  }
}, { immediate: true, deep: true })

const cardScale = computed(() => {
  const widthScale = settings.value.roomWidth / 200
  const heightScale = settings.value.roomHeight / 110
  return Math.min(widthScale, heightScale)
})

function saveSettings() {
  const payload = {
    iconSizes: {
      group1: settings.value.iconSizes.group1,
      group2: settings.value.iconSizes.group2,
      group3: settings.value.iconSizes.group3,
      group4: settings.value.iconSizes.group4,
      group5: settings.value.iconSizes.group5,
    },
    textSizes: {
      roomNumber: settings.value.textSizes.roomNumber,
      roomType: settings.value.textSizes.roomType,
      guestName: settings.value.textSizes.guestName,
    },
    exactPosition: settings.value.exactPosition,
    exactPositionVersion: EXACT_POSITION_VERSION,
    floorOrientation: settings.value.floorOrientation,
    roomWidth: settings.value.roomWidth,
    roomHeight: settings.value.roomHeight,
    autoScale: autoScale.value,
    scale: manualScale.value
  }

  try {
    localStorage.setItem(getRoomMapStorageKey(), JSON.stringify(payload))
  } catch (_) {}

  authStore.updateUserSettings({
    room_map: payload
  })
  showSettings.value = false
  uiStore.showToast('Cài đặt hiển thị đã được lưu thành công!', 'success')
}

function handleEditBookingFromPlan({ code, id }) {
  // Đảm bảo tab không nằm trong danh sách đóng (closed list) trong localStorage
  const closedKey = 'pms_closed_tabs'
  const closedStr = localStorage.getItem(closedKey)
  let closedList = []
  if (closedStr !== null) {
    try {
      closedList = JSON.parse(closedStr) || []
    } catch (e) {
      closedList = []
    }
  }
  // Loại bỏ id booking này khỏi closed list và lưu lại
  const updatedClosed = closedList.filter(x => String(x) !== String(id) && String(x) !== String(code))
  localStorage.setItem(closedKey, JSON.stringify(updatedClosed))

  router.push({ query: { ...route.query, tab: 'create-res', bookingCode: code } })

  if (createRegRef.value && typeof createRegRef.value.openBookingModalByCode === 'function') {
    createRegRef.value.openBookingModalByCode(code)
  }
}

function resetToDefaultSettings() {
  const defaultRoomMap = {
    iconSizes: { group1: 20, group2: 20, group3: 10, group4: 16, group5: 20 },
    textSizes: { roomNumber: 18, roomType: 10, guestName: 11 },
    exactPosition: true,
    floorOrientation: 'Ngang',
    roomWidth: 200,
    roomHeight: 110
  }
  settings.value = JSON.parse(JSON.stringify(defaultRoomMap))
  authStore.updateUserSettings({ room_map: defaultRoomMap })
  calculateScale()
  uiStore.showToast('Đã khôi phục cài đặt hiển thị mặc định!', 'success')
}

function handleClickOutsideSettings(event) {
  const settingsBtn = document.querySelector('.settings-btn-trigger')
  const settingsPopover = document.querySelector('.settings-popover-panel')
  if (showSettings.value && settingsPopover && !settingsPopover.contains(event.target) && settingsBtn && !settingsBtn.contains(event.target)) {
    showSettings.value = false
  }
  if (showBulkStatusMenu.value && !event.target.closest('.bulk-status-container')) {
    showBulkStatusMenu.value = false
  }
  if (showRoomMapPrintMenu.value && !event.target.closest('.room-map-print-container')) {
    showRoomMapPrintMenu.value = false
  }
  if (activeColFilter.value && !event.target.closest('.col-filter-container')) {
    activeColFilter.value = null
  }
}

// Top toggle state: isFuture (false = Hiện tại, true = Tương Lai)
const isFuture = ref(false)
const rawDate = ref(authStore.systemDate || localStorage.getItem('pms_system_date') || new Date().toISOString().split('T')[0])
const roomGridRef = ref(null)
const exportingImage = ref(false)

const currentSystemDate = () => String(systemDate.value || authStore.systemDate || localStorage.getItem('pms_system_date') || new Date().toISOString()).slice(0, 10)
const addDaysToIsoDate = (isoDate, days) => {
  const [year, month, day] = String(isoDate).slice(0, 10).split('-').map(Number)
  return new Date(Date.UTC(year, month - 1, day + days)).toISOString().slice(0, 10)
}
const futureMinDate = computed(() => addDaysToIsoDate(currentSystemDate(), 1))
// Xem tương lai: ngày đang xem sau ngày hệ thống → room map chỉ để xem, khóa mọi thao tác.
const isFutureView = computed(() => String(rawDate.value || '').slice(0, 10) > currentSystemDate())

// Bottom toggle state: isGridMode (true = Bảng, false = Lưới)
const isGridMode = ref(true)

watch(isGridMode, () => {
  showBulkStatusMenu.value = false
})

watch(moduleContext, () => {
  resetAllFilters()
  checkInDisplayMode.value = ''
  isGridMode.value = true
}, { immediate: true })

function toggleAutoScale() {
  autoScale.value = !autoScale.value
  const payload = {
    ...(authStore.settings?.room_map || {}),
    autoScale: autoScale.value,
    scale: manualScale.value,
    roomWidth: settings.value.roomWidth,
    roomHeight: settings.value.roomHeight
  }
  try {
    localStorage.setItem(getRoomMapStorageKey(), JSON.stringify(payload))
  } catch (_) {}
  authStore.updateUserSettings({
    room_map: payload
  })
  calculateScale()
}

function adjustManualScale(direction) {
  if (direction === 'in') {
    manualScale.value = Math.min(1.2, manualScale.value + 0.05)
  } else if (direction === 'out') {
    manualScale.value = Math.max(0.7, manualScale.value - 0.05)
  } else {
    manualScale.value = 1.0
  }
  autoScale.value = false
  const payload = {
    ...(authStore.settings?.room_map || {}),
    autoScale: false,
    scale: manualScale.value,
    roomWidth: settings.value.roomWidth,
    roomHeight: settings.value.roomHeight
  }
  try {
    localStorage.setItem(getRoomMapStorageKey(), JSON.stringify(payload))
  } catch (_) {}
  authStore.updateUserSettings({
    room_map: payload
  })
  calculateScale()
}

function formatDate(date) {
  const d = new Date(date)
  return `${String(d.getDate()).padStart(2, '0')}/${String(d.getMonth() + 1).padStart(2, '0')}/${d.getFullYear()}`
}

const selectedDate = computed(() => {
  return formatDate(new Date(rawDate.value))
})

watch(isFuture, (newVal) => {
  if (newVal) {
    if (!isFutureView.value) rawDate.value = futureMinDate.value
    closeContextMenu()
    selectedRoomIds.value = []
    return
  }
  rawDate.value = systemDate.value || authStore.systemDate || localStorage.getItem('pms_system_date') || new Date().toISOString().split('T')[0]
})

// Chọn ngày tương lai ở bộ lọc cũng bật chế độ tương lai (và ngược lại).
watch(isFutureView, (future) => {
  if (isFuture.value !== future) isFuture.value = future
})

async function exportRoomMapImage() {
  const node = roomGridRef.value
  if (!node || exportingImage.value) return
  exportingImage.value = true
  closeContextMenu()
  hoverTooltip.value.show = false
  try {
    const width = node.scrollWidth
    const height = node.scrollHeight
    const dataUrl = await toPng(node, {
      width,
      height,
      pixelRatio: 2,
      backgroundColor: '#ffffff',
      style: { overflow: 'visible', width: `${width}px`, height: `${height}px`, maxHeight: 'none', animation: 'none' },
    })
    const anchor = document.createElement('a')
    anchor.href = dataUrl
    anchor.download = `room-map_${String(rawDate.value).slice(0, 10)}.png`
    anchor.click()
  } catch (error) {
    console.error('exportRoomMapImage error:', error)
    uiStore.showToast('Không thể xuất ảnh room map.', 'error')
  } finally {
    exportingImage.value = false
  }
}

watch(rawDate, async () => {
  if (isInitialLoad.value || currentTab.value === 'room-plan') return

  if (showStatsModal.value) popupStats.value = null
  await Promise.all([
    roomStore.fetchRooms({ date: rawDate.value, silent: true }),
    roomStore.fetchStats(rawDate.value),
    ...(showStatsModal.value ? [fetchPopupStats(rawDate.value)] : []),
  ])
})

// Fetch 1 lần khi chuyển vào tab Room Map → dữ liệu luôn mới sau khi giao phòng
watch(currentTab, async (newTab) => {
  if (newTab === 'room-map') {
    await Promise.all([
      roomStore.fetchRooms({ date: rawDate.value, silent: true }),
      roomStore.fetchStats(rawDate.value)
    ])
  }
})

// Chỉ dùng thống kê của đúng ngày đang xem; số còn lưu từ ngày/lần tải khác không hiển thị.
const currentDateStats = computed(() => (
  roomStore.stats && roomStore.statsDate === String(rawDate.value || '').slice(0, 10) ? roomStore.stats : null
))

const checkinStats = computed(() => {
  const stats = currentDateStats.value
  if (stats?.arrivals_total === undefined) return '-'
  // Dòng 151 (note 01/12): xem tương lai chưa có phòng nào đã đến -> số đầu là số đã đến (0), không phải số đã gán phòng.
  return `${stats.arrivals_checked_in}/${stats.arrivals_total}`
})

const checkoutStats = computed(() => {
  const stats = currentDateStats.value
  if (stats?.departures_total === undefined) return '-'
  // Dòng 151 (note 01/12): xem tương lai chưa có phòng nào đã đi -> số đầu là số đã đi (0).
  return `${stats.departures_checked_out}/${stats.departures_total}`
})

const occupiedStats = computed(() => {
  const stats = currentDateStats.value
  if (stats?.occupied_current === undefined) return '-'
  // Tương lai cũng hiện "đang ở / dự kiến cuối ngày" để số đầu khớp ô phòng và danh sách Đang ở.
  return `${stats.occupied_current}/${stats.occupied_projected}`
})

const currentOccupancyRate = computed(() => Number(currentDateStats.value?.occupancy_rate) || 0)

const occupancyRateStats = computed(() => {
  return currentDateStats.value?.occupancy_rate !== undefined ? `${formatOccupancyRate(currentOccupancyRate.value)}%` : '-'
})

function forecastRowPercent(rooms) {
  const base = Number(roomMapStatistics.value?.occupancyBaseRooms) || 0
  return base > 0 ? formatOccupancyRate((Number(rooms) || 0) / base * 100) : formatOccupancyRate(0)
}

function formatOccupancyRate(value) {
  return (Number(value) || 0).toFixed(2)
}

const roomMapStatistics = computed(() => {
  const stats = popupStats.value
  const physicalRooms = new Set((stats?.physical_room_numbers || []).map(String))
  const rooms = (roomStore.rooms || []).filter(room => physicalRooms.has(String(room.room_number)))
  const isLocked = isHousekeepingLocked
  const isOccupied = (room) => room.booking_status === 'occupied'
  const isCheckout = (room) => room.booking_status === 'checkout'
  const isArrival = (room) => room.booking_status === 'reserved'
  const pax = (room) => Number(room.guest_count ?? room.adults ?? 0) || 0
  const rate = (room) => Number(room.rate) || 0
  const hasRateCode = (room, pattern) => pattern.test(String(room.rate_code || ''))
  const currentStay = rooms.filter(room => isOccupied(room) || isCheckout(room))
  const endOfDayStay = rooms.filter(room => isOccupied(room) || isArrival(room))
  const saleable = rooms.filter(room => !isLocked(room))
  const occupied = rooms.filter(isOccupied)
  const checkout = rooms.filter(isCheckout)
  const arrivals = rooms.filter(isArrival)
  // Các chỉ tiêu dự báo theo dòng 501 của popup Công suất.
  const huRooms = endOfDayStay.filter(room => hasRateCode(room, /(^|[^a-z])hu([^a-z]|$)|house\s*use/i))
  const compRooms = endOfDayStay.filter(room => room.rate != null && rate(room) === 0 && hasRateCode(room, /^\s*FOC\s*$/i))
  const internalRooms = huRooms
  const chargeableRooms = endOfDayStay.filter(room => !huRooms.includes(room) && !compRooms.includes(room))
  const groupRooms = chargeableRooms.filter(room => Boolean(room.is_git))
  const retailRooms = chargeableRooms.filter(room => !room.is_git)
  const projectedRevenue = chargeableRooms.reduce((sum, room) => sum + rate(room), 0)
  const apiStat = (key, fallback = 0) => {
    const value = stats?.[key]
    return value === undefined || value === null ? fallback : (Number(value) || 0)
  }
  const occupiedPax = (list) => list.reduce((sum, room) => sum + pax(room), 0)

  return {
    totalRooms: apiStat('total_rooms', rooms.length),
    ooo: apiStat('ooo'),
    oos: apiStat('oos'),
    saleableRooms: apiStat('saleable_rooms', saleable.length),
    ...housekeepingStatistics(rooms),
    pendingCheckoutRooms: apiStat('departures_pending', checkout.length),
    pendingCheckoutPax: apiStat('departures_pending_pax', occupiedPax(checkout)),
    checkedOutRooms: apiStat('departures_checked_out'),
    checkedOutPax: apiStat('departures_checked_out_pax'),
    // Dòng 150 (note 27/11): Phòng đến = tổng phòng sẽ đến - tổng phòng đã đến (phòng còn chờ đến).
    arrivalsRooms: apiStat('arrivals_pending', arrivals.length),
    arrivalsPax: apiStat('arrivals_pending_pax', occupiedPax(arrivals)),
    assignedArrivalRooms: apiStat('arrivals_assigned', arrivals.length),
    assignedArrivalPax: apiStat('arrivals_assigned_pax', occupiedPax(arrivals)),
    checkedInRooms: apiStat('arrivals_checked_in', occupied.length),
    checkedInPax: apiStat('arrivals_checked_in_pax', occupiedPax(occupied)),
    occupiedRooms: apiStat('occupied_current', currentStay.length),
    occupiedPax: apiStat('occupied_current_pax', occupiedPax(currentStay)),
    extendedStayRooms: apiStat('extended_stays'),
    extendedStayPax: apiStat('extended_stays_pax'),
    earlyCheckoutRooms: apiStat('early_departures'),
    earlyCheckoutPax: apiStat('early_departures_pax'),
    hourlyRooms: apiStat('day_rooms'),
    hourlyPax: apiStat('day_rooms_pax'),
    sameDayBookings: apiStat('same_day_reservations'),
    sameDayPax: apiStat('same_day_reservations_pax'),
    walkInRooms: apiStat('walk_in_rooms'),
    walkInPax: apiStat('walk_in_pax'),
    // API phân khách lẻ/đoàn theo cờ legacy, fallback về GIT cho booking PMS.
    retailRooms: apiStat('forecast_retail_rooms', retailRooms.length),
    retailPax: apiStat('forecast_retail_pax', occupiedPax(retailRooms)),
    groupRooms: apiStat('forecast_group_rooms', groupRooms.length),
    groupPax: apiStat('forecast_group_pax', occupiedPax(groupRooms)),
    // Dự báo cuối ngày theo mã giá: lấy từ API (cùng tập phòng dự kiến cuối ngày với "Phòng ở").
    chargeableRooms: apiStat('forecast_chargeable_rooms', chargeableRooms.length),
    chargeablePax: apiStat('forecast_chargeable_pax', occupiedPax(chargeableRooms)),
    chargeableRate: apiStat('forecast_chargeable_rate'),
    compRooms: apiStat('forecast_comp_rooms', compRooms.length),
    compPax: apiStat('forecast_comp_pax', occupiedPax(compRooms)),
    withoutHuRooms: apiStat('forecast_without_hu_rooms', chargeableRooms.length + compRooms.length),
    withoutHuPax: apiStat('forecast_without_hu_pax', occupiedPax(chargeableRooms) + occupiedPax(compRooms)),
    withoutHuRate: apiStat('forecast_without_hu_rate'),
    huRooms: apiStat('forecast_hu_rooms', huRooms.length),
    huPax: apiStat('forecast_hu_pax', occupiedPax(huRooms)),
    internalRooms: apiStat('forecast_internal_rooms', internalRooms.length),
    internalPax: apiStat('forecast_internal_pax', occupiedPax(internalRooms)),
    endOfDayRooms: apiStat('occupied_projected', endOfDayStay.length),
    endOfDayPax: apiStat('occupied_projected_pax', occupiedPax(endOfDayStay)),
    vacantRooms: apiStat('vacant_projected', Math.max(0, saleable.length - endOfDayStay.length)),
    occupancyRate: apiStat('occupancy_rate'),
    // Note 23/11: % của từng dòng Dự báo cuối ngày = Room của dòng / phòng làm mẫu số công suất (tổng - OOO).
    occupancyBaseRooms: apiStat('occupancy_base_rooms', saleable.length),
    projectedRevenue: apiStat('forecast_revenue', projectedRevenue),
    averageRate: apiStat('forecast_average_rate', chargeableRooms.length ? Math.round(projectedRevenue / chargeableRooms.length) : 0),
    // Tiền dự báo lấy từ rpt_room_forecast qua API (cùng Báo cáo dự đoán bán phòng / Dashboard).
    revenuePerSaleableRoom: apiStat('forecast_revpar', apiStat('saleable_rooms', saleable.length) ? Math.round(apiStat('forecast_revenue', projectedRevenue) / apiStat('saleable_rooms', saleable.length)) : 0),
  }
})

function formatVnd(value) {
  return `${new Intl.NumberFormat('vi-VN').format(Number(value) || 0)} đ`
}

// Sorted Floors list
const sortedFloors = computed(() => {
  const floors = Object.keys(roomStore.roomsByFloor)
    .sort((a, b) => String(a).localeCompare(String(b), 'vi', { numeric: true, sensitivity: 'base' }))
  return floors
})

const activeFilter = computed(() => roomStore.filters.status)

// Quick Check-In state
const showQuickCheckinModal = ref(false)
const quickCheckinRoom = ref(null)
const quickCheckinLoading = ref(false)

const showQuickAssignModal = ref(false)
const quickAssignTargetRoom = ref(null)

async function onQuickAssignSuccess() {
  await roomStore.fetchRooms({ silent: true })
  await roomStore.fetchStats()
}

// Methods
function handleRoomClick(room) {
  if (!room) return
  lastFocusedRoom.value = room
}

async function handleQuickCheckIn() {
  if (!quickCheckinRoom.value) return
  const room = quickCheckinRoom.value
  quickCheckinLoading.value = true
  try {
    const res = await checkInRoomWithConfirmations(room.booking_id, room.booking_room_id, {
      roomNumber: room.room_number,
      confirm: options => uiStore.confirm(options),
    })
    if (!res) return

    if (res?.data && res.data.success !== false && !res.data.needs_confirmation) {
      uiStore.showToast(`Nhận phòng nhanh ${room.room_number} thành công!`, 'success')
      showQuickCheckinModal.value = false
      quickCheckinRoom.value = null
      await roomStore.fetchRooms({ date: rawDate.value, silent: true })
      await roomStore.fetchStats(rawDate.value)
    } else {
      const msg = res.data?.message || 'Không thể nhận phòng.'
      uiStore.showToast(msg, 'error')
    }
  } catch (err) {
    const msg = err.response?.data?.message || 'Lỗi kết nối máy chủ'
    uiStore.showToast(msg, 'error')
  } finally {
    quickCheckinLoading.value = false
  }
}

function closeQuickCheckinModal() {
  showQuickCheckinModal.value = false
  quickCheckinRoom.value = null
}

function handleQuickCheckinFromMenu() {
  if (!contextMenu.value.room) return
  quickCheckinRoom.value = contextMenu.value.room
  showQuickCheckinModal.value = true
  closeContextMenu()
}

function isRoomNumberRed(room) {
  // Nếu RoomMap_ColorRoomNumberByRoomClass=1: không đổi màu đỏ (màu theo room_class)
  if (String(hotelSettings.value?.RoomMap_ColorRoomNumberByRoomClass) === '1') return false

  if (!room) return false
  const isOccupied = room.status === ROOM_STATUSES.OCCUPIED || room.booking_status === 'occupied' || room.status === 1
  if (!isOccupied) return false

  const checkinDate = room.actual_arrival_date || room.arrival_date || room.check_in || room.booking_arrival_date || room.booking?.arrival_date
  if (!checkinDate) return false

  const checkinStr = String(checkinDate).split('T')[0].split(' ')[0].trim()
  const sysDateStr = String(systemDate.value || rawDate.value || '').split('T')[0].split(' ')[0].trim()

  return checkinStr === sysDateStr
}

// Trả về style màu cho số phòng dựa theo thông số RoomMap_ColorRoomNumberByRoomClass
function getRoomNumberStyle(room) {
  if (String(hotelSettings.value?.RoomMap_ColorRoomNumberByRoomClass) === '1') {
    const rawColor = room?.room_class_color || room?.room_class?.color || room?.roomClass?.color || ''
    const color = String(rawColor).trim().toLowerCase().replace(/\s+/g, '')
    const isWhite = !color || ['#ffffff', '#fff', 'white', '#f8fafc', 'rgb(255,255,255)', 'rgba(255,255,255,1)', 'transparent'].includes(color)
    if (!isWhite) {
      return { color: rawColor }
    }
    // Mặc định màu đen bình thường nếu loại phòng chưa set màu hoặc đang để màu trắng mặc định
    return { color: '#000000' }
  }
  return {}
}

function canShowUndoCheckinForRoom(room) {
  if (!room) return false
  if (moduleContext.value !== 'frontdesk') return false
  if (room.is_transferred) return false

  const checkinDate = room.actual_arrival_date || room.arrival_date || room.check_in || room.booking_arrival_date || room.booking?.arrival_date
  if (!checkinDate) return false

  const checkinStr = String(checkinDate).split('T')[0].split(' ')[0].trim()
  const sysDateStr = String(systemDate.value || rawDate.value || '').split('T')[0].split(' ')[0].trim()

  if (!checkinStr || !sysDateStr) return false

  return checkinStr === sysDateStr
}

function isArrivingTomorrow(room) {
  if (!room) return false
  if (room.is_arriving_tomorrow === true) return true

  const arrivalDate = room.arrival_date || room.check_in || room.booking_arrival_date || room.tomorrow_booking?.arrival_date
  if (!arrivalDate) return false

  const arrStr = String(arrivalDate).split('T')[0]
  const curr = new Date(rawDate.value)
  curr.setDate(curr.getDate() + 1)
  const tomorrowStr = curr.toISOString().split('T')[0]

  return arrStr === tomorrowStr
}

// Undo Check-in Modal State (3-button: Đóng / Dơ / Có)
const showUndoCheckinModal = ref(false)
const undoCheckinRoomTarget = ref(null)
const undoCheckinLoading = ref(false)

function handleUndoCheckinFromMenu() {
  if (!contextMenu.value.room) return
  if (contextMenu.value.room.is_transferred) {
    uiStore.showToast('Phòng đã được chuyển từ phòng khác, không thể hủy nhận phòng.', 'warning')
    closeContextMenu()
    return
  }
  undoCheckinRoomTarget.value = contextMenu.value.room
  showUndoCheckinModal.value = true
  closeContextMenu()
}

function closeUndoCheckinModal() {
  showUndoCheckinModal.value = false
  undoCheckinRoomTarget.value = null
}

async function executeUndoCheckin(mode = 'clean') {
  if (!undoCheckinRoomTarget.value) return
  const room = undoCheckinRoomTarget.value
  if (room.is_transferred) {
    uiStore.showToast('Phòng đã được chuyển từ phòng khác, không thể hủy nhận phòng.', 'warning')
    closeUndoCheckinModal()
    return
  }
  undoCheckinLoading.value = true

  try {
    const bookingId = room.booking_id || room.booking?.id
    const roomId = room.booking_room_id || room.id
    const res = await undoCheckInRoom(bookingId, roomId, {
      current_module: 'frontdesk',
      room_status_code: mode === 'dirty' ? ROOM_STATUS_CODES.VACANT_DIRTY : ROOM_STATUS_CODES.VACANT_CLEAN,
    })
    if (res.data && res.data.success !== false) {
      if (mode === 'dirty') {
        // Chuyển tình trạng phòng bẩn (VACANT_DIRTY)
        await roomStore.updateRoomStatus(room.id, ROOM_STATUS_CODES.VACANT_DIRTY, moduleContext.value)
        uiStore.showToast(`Hủy nhận phòng ${room.room_number} và chuyển sang phòng Dơ thành công!`, 'success')
      } else {
        await roomStore.updateRoomStatus(room.id, ROOM_STATUS_CODES.VACANT_CLEAN, moduleContext.value)
        uiStore.showToast(`Hủy nhận phòng ${room.room_number} và chuyển sang phòng Chờ kiểm tra thành công!`, 'success')
      }
      closeUndoCheckinModal()
      await roomStore.fetchRooms({ date: rawDate.value, silent: true })
      await roomStore.fetchStats(rawDate.value)
    } else {
      const msg = res.data?.message || 'Không thể hủy nhận phòng.'
      uiStore.showToast(msg, 'error')
    }
  } catch (err) {
    const msg = err.response?.data?.message || 'Lỗi kết nối máy chủ'
    uiStore.showToast(msg, 'error')
  } finally {
    undoCheckinLoading.value = false
  }
}

const hoverTooltip = ref({
  show: false,
  x: 0,
  y: 0,
  isBelow: false,
  pointerOffset: 0,
  maxHeight: null,
  room: null,
})
const hoverTooltipRef = ref(null)

let tooltipTimeout = null
let tooltipTargetElement = null

function isLockedRoom(room) {
  if (!room) return false
  const hasLock = room.room_status_code === 'ooo' || room.room_status_code === 'oos' || !!room.lock_type
  const hasBooking = room.booking_status === 'occupied' || room.booking_status === 'reserved' || room.booking_status === 'checkout'
  return hasLock && !hasBooking
}

function hasBookingForRoom(room) {
  if (!room) return false
  return room.booking_status === 'occupied'
    || room.booking_status === 'reserved'
    || room.booking_status === 'checkout'
    || Boolean(room.booking_code || room.booking_id)
}

async function positionTooltip(rect, room) {
  await nextTick()
  if (!hoverTooltip.value.show || hoverTooltip.value.room !== room || !hoverTooltipRef.value) return

  const tooltipWidth = 320
  const halfWidth = tooltipWidth / 2
  const margin = 12
  const gap = 8
  const viewportWidth = window.visualViewport?.width || window.innerWidth
  const viewportHeight = window.visualViewport?.height || window.innerHeight
  const tooltipHeight = hoverTooltipRef.value.getBoundingClientRect().height
  const targetX = rect.left + rect.width / 2
  const minX = Math.min(halfWidth + margin, viewportWidth / 2)
  const maxX = Math.max(minX, viewportWidth - halfWidth - margin)
  const x = Math.max(minX, Math.min(maxX, targetX))
  const pointerOffset = Math.max(-halfWidth + 24, Math.min(halfWidth - 24, targetX - x))
  const spaceAbove = Math.max(0, rect.top - margin - gap)
  const spaceBelow = Math.max(0, viewportHeight - rect.bottom - margin - gap)
  const isBelow = spaceBelow >= tooltipHeight || spaceBelow >= spaceAbove
  const availableHeight = isBelow ? spaceBelow : spaceAbove
  const maxHeight = tooltipHeight > availableHeight ? Math.max(1, Math.floor(availableHeight)) : null
  const displayedHeight = Math.min(tooltipHeight, maxHeight ?? tooltipHeight)

  hoverTooltip.value = {
    ...hoverTooltip.value,
    x,
    y: isBelow ? rect.bottom + gap : Math.max(margin, rect.top - gap - displayedHeight),
    isBelow,
    pointerOffset,
    maxHeight,
  }
}

function showTooltip(event, room) {
  if (contextMenu.value?.show) return
  // Dòng 558: chỉ hiện bảng thông tin phòng khi đang ở màn Sơ đồ phòng
  if (currentTab.value !== 'room-map') return
  const isBooking = room && (room.booking_status === 'occupied' || room.booking_status === 'reserved' || room.booking_status === 'checkout' || isArrivingTomorrow(room) || room.booking_code)
  const isLocked = isLockedRoom(room)
  if (!room || (!isBooking && !isLocked)) return

  if (hoverTooltip.value.show && hoverTooltip.value.room === room && tooltipTargetElement === event.currentTarget) return

  if (tooltipTimeout) {
    clearTimeout(tooltipTimeout)
    tooltipTimeout = null
  }

  const rect = event.currentTarget.getBoundingClientRect()
  tooltipTargetElement = event.currentTarget
  const tooltipWidth = 320
  const halfWidth = tooltipWidth / 2
  const margin = 12

  const targetX = rect.left + rect.width / 2
  const clampedX = Math.max(halfWidth + margin, Math.min(window.innerWidth - halfWidth - margin, targetX))
  const pointerOffset = Math.max(-halfWidth + 24, Math.min(halfWidth - 24, targetX - clampedX))

  hoverTooltip.value = {
    show: true,
    x: clampedX,
    y: rect.bottom + 8,
    isBelow: true,
    pointerOffset: pointerOffset,
    maxHeight: null,
    room: room
  }
  positionTooltip(rect, room)
}

function hideTooltip() {
  if (tooltipTimeout) clearTimeout(tooltipTimeout)
  tooltipTimeout = setTimeout(() => {
    hoverTooltip.value.show = false
    tooltipTargetElement = null
  }, 250)
}

function hideRoomTooltipNow() {
  if (tooltipTimeout) {
    clearTimeout(tooltipTimeout)
    tooltipTimeout = null
  }
  hoverTooltip.value.show = false
  tooltipTargetElement = null
}

function cancelHide() {
  if (tooltipTimeout) {
    clearTimeout(tooltipTimeout)
    tooltipTimeout = null
  }
}

function closeTooltipOnViewportChange() {
  if (tooltipTimeout) {
    clearTimeout(tooltipTimeout)
    tooltipTimeout = null
  }
  hoverTooltip.value.show = false
  tooltipTargetElement = null
}

function formatLockTooltipDateTime(dateStr) {
  if (!dateStr) return ''
  const d = new Date(dateStr)
  if (isNaN(d.getTime())) return dateStr
  const dd = String(d.getDate()).padStart(2, '0')
  const mm = String(d.getMonth() + 1).padStart(2, '0')
  const yyyy = d.getFullYear()
  const hh = String(d.getHours()).padStart(2, '0')
  const min = String(d.getMinutes()).padStart(2, '0')
  return `${dd}/${mm}/${yyyy} ${hh}:${min}`
}

function formatTooltipDate(dateStr) {
  if (!dateStr) return ''
  const parts = dateStr.split('-')
  if (parts.length === 3) {
    return `${parts[2]}/${parts[1]}`
  }
  return dateStr
}

function formatTooltipPrice(price) {
  const num = Math.round(Number(price) || 0)
  return num.toLocaleString('en-US') + 'đ'
}

function closeModal() {
  showDetailModal.value = false
  roomStore.clearSelectedRoom()
}

function closeBookingDetailModal() {
  showBookingDetailModal.value = false
  selectedBookingRoom.value = null
}

async function refreshRoomMapAfterGuestChange() {
  const selectedBookingRoomId = selectedBookingRoom.value?.booking_room_id
  const selectedPhysicalRoomId = selectedBookingRoom.value?.id
  await roomStore.fetchRooms({ date: rawDate.value, silent: true })
  const refreshedRoom = roomStore.rooms.find(room =>
    (selectedBookingRoomId && String(room.booking_room_id) === String(selectedBookingRoomId))
    || (!selectedBookingRoomId && selectedPhysicalRoomId && String(room.id) === String(selectedPhysicalRoomId))
  )
  if (refreshedRoom) selectedBookingRoom.value = refreshedRoom
}

// Checkbox helper for filters
function toggleStatusFilter(status) {
  if (roomStore.filters.status === status) {
    roomStore.setFilter('status', null)
  } else {
    roomStore.setFilter('status', status)
  }
}

function filterByStatus(status) {
  if (roomStore.filters.status === status) {
    roomStore.setFilter('status', null)
  } else {
    roomStore.setFilter('status', status)
  }
}

function resetAllFilters() {
  roomStore.resetFilters()
}

const tableColumnFilters = ref({
  ttdk: [],
  lateCheckin: [],
  planMove: [],
  roomStatus: [],
  extraBed: [],
  specialRequests: [],
  roomType: [],
  roomShape: [],
  roomNumber: '',
  guestName: '',
  regId: '',
  regName: '',
  arrivalDate: '',
  departureDate: '',
  company: [],
  floor: [],
})

const activeColFilter = ref(null)

const tempCheckboxFilters = ref({
  ttdk: [],
  lateCheckin: [],
  planMove: [],
  roomStatus: [],
  extraBed: [],
  specialRequests: [],
  roomType: [],
  roomShape: [],
  company: [],
  floor: [],
})

const tempSearchFilters = ref({
  roomNumber: '',
  guestName: '',
  regId: '',
  regName: '',
  arrivalDate: '',
  departureDate: '',
})

const ttdkOptions = [
  { value: 'walkin', label: 'Khách lẻ' },
  { value: 'occupied', label: 'Phòng ở' },
  { value: 'arrival', label: 'Phòng đến' },
  { value: 'departure', label: 'Phòng đi' },
]

const yesNoOptions = [
  { value: 'yes', label: 'Có' },
  { value: 'no', label: 'Không' },
]

const roomStatusFilterOptions = [
  { value: 'ready', label: 'Sẵn sàng' },
  { value: 'cleaning', label: 'Lau dọn' },
  { value: 'dirty', label: 'Bẩn' },
  { value: 'ooo', label: 'OOO' },
  { value: 'oos', label: 'OOS' },
  { value: 'priority', label: 'Ưu tiên' },
  { value: 'dnd', label: 'DND' },
]

const dynamicRoomTypeOptions = computed(() => {
  const set = new Set()
  ;(roomStore.rooms || []).forEach(r => {
    const t = r.room_type || r.room_class?.code
    if (t) set.add(t)
  })
  return Array.from(set).sort().map(t => ({ value: t, label: t }))
})

const dynamicRoomShapeOptions = computed(() => {
  const set = new Set()
  ;(roomStore.rooms || []).forEach(r => {
    const s = getRoomTypeShape(r)
    if (s && s !== '-') set.add(s)
  })
  return Array.from(set).sort().map(s => ({ value: s, label: s }))
})

const dynamicCompanyOptions = computed(() => {
  const set = new Set()
  ;(roomStore.rooms || []).forEach(r => {
    const c = getMockCompany(r)
    if (c && c !== '-') set.add(c)
  })
  return Array.from(set).sort().map(c => ({ value: c, label: c }))
})

const dynamicFloorOptions = computed(() => {
  const set = new Set()
  ;(roomStore.rooms || []).forEach(r => {
    if (r.floor !== undefined && r.floor !== null && r.floor !== '') {
      set.add(String(r.floor))
    }
  })
  return Array.from(set).sort((a, b) => Number(a) - Number(b)).map(f => ({ value: f, label: `Tầng ${f}` }))
})

function toggleColFilter(colKey) {
  if (activeColFilter.value === colKey) {
    activeColFilter.value = null
    return
  }
  activeColFilter.value = colKey
  if (tempCheckboxFilters.value.hasOwnProperty(colKey)) {
    tempCheckboxFilters.value[colKey] = [...(tableColumnFilters.value[colKey] || [])]
  } else if (tempSearchFilters.value.hasOwnProperty(colKey)) {
    tempSearchFilters.value[colKey] = tableColumnFilters.value[colKey] || ''
  }
}

function applyCheckboxFilter(colKey) {
  tableColumnFilters.value[colKey] = [...(tempCheckboxFilters.value[colKey] || [])]
  activeColFilter.value = null
}

function resetCheckboxFilter(colKey) {
  tempCheckboxFilters.value[colKey] = []
  tableColumnFilters.value[colKey] = []
  activeColFilter.value = null
}

function applySearchFilter(colKey) {
  tableColumnFilters.value[colKey] = (tempSearchFilters.value[colKey] || '').trim()
  activeColFilter.value = null
}

function resetSearchFilter(colKey) {
  tempSearchFilters.value[colKey] = ''
  tableColumnFilters.value[colKey] = ''
  activeColFilter.value = null
}

function isColFilterActive(colKey) {
  const val = tableColumnFilters.value[colKey]
  if (Array.isArray(val)) return val.length > 0
  return Boolean(val && String(val).trim() !== '')
}

const hasActiveTableFilters = computed(() => {
  return Object.keys(tableColumnFilters.value).some(k => isColFilterActive(k))
})

function clearTableFilters() {
  Object.keys(tableColumnFilters.value).forEach(k => {
    if (Array.isArray(tableColumnFilters.value[k])) {
      tableColumnFilters.value[k] = []
    } else {
      tableColumnFilters.value[k] = ''
    }
  })
  activeColFilter.value = null
}

const displayedTableRooms = computed(() => {
  let list = roomStore.filteredRooms || []
  const filters = tableColumnFilters.value

  // 1. TTĐK
  if (filters.ttdk && filters.ttdk.length > 0) {
    list = list.filter(r => {
      return filters.ttdk.some(val => {
        if (val === 'walkin') return !r.is_git && (!r.company_id || r.company_id === '' || !getMockCompany(r) || getMockCompany(r) === '-')
        if (val === 'occupied') return r.status === 1 || r.booking_status === 'occupied' || isRoomCheckedIn(r)
        if (val === 'arrival') return hasArrivalToday(r)
        if (val === 'departure') return hasDepartureToday(r)
        return false
      })
    })
  }

  // 2. Nhận phòng trễ
  if (filters.lateCheckin && filters.lateCheckin.length > 0) {
    list = list.filter(r => {
      const isLate = getListLateCheckin(r) === 'Có'
      return filters.lateCheckin.some(val => (val === 'yes' ? isLate : !isLate))
    })
  }

  // 3. Chuyển phòng kế hoạch
  if (filters.planMove && filters.planMove.length > 0) {
    list = list.filter(r => {
      const hasPlan = Boolean(r.plan_move || r.is_plan_move)
      return filters.planMove.some(val => (val === 'yes' ? hasPlan : !hasPlan))
    })
  }

  // 4. TT Phòng
  if (filters.roomStatus && filters.roomStatus.length > 0) {
    list = list.filter(r => {
      const icon = getRoomStatusIconName(r, false)
      const code = r.room_status_code
      return filters.roomStatus.some(val => {
        const hkMatch = matchesRoomStatusFilter(r, val)
        if (hkMatch !== null) return hkMatch
        if (val === 'ooo') return icon === 'ooo' || code === 'ooo' || code === 'occupied_ooo'
        if (val === 'oos') return icon === 'oos' || code === 'oos'
        if (val === 'priority') return r.is_priority_cleaning || code === 'vacant_priority'
        if (val === 'dnd') return r.is_do_not_disturb || code === 'dnd'
        return icon === val || code === val
      })
    })
  }

  // 5. Thêm giường
  if (filters.extraBed && filters.extraBed.length > 0) {
    list = list.filter(r => {
      const hasBed = Number(r.extra_bed_qty || 0) > 0
      return filters.extraBed.some(val => (val === 'yes' ? hasBed : !hasBed))
    })
  }

  // 6. Yêu cầu ĐB
  if (filters.specialRequests && filters.specialRequests.length > 0) {
    list = list.filter(r => {
      const hasReq = Boolean(getListSpecialRequests(r) && getListSpecialRequests(r) !== '-')
      return filters.specialRequests.some(val => (val === 'yes' ? hasReq : !hasReq))
    })
  }

  // 7. Loại phòng
  if (filters.roomType && filters.roomType.length > 0) {
    list = list.filter(r => {
      const type = r.room_type || r.room_class?.code
      return filters.roomType.includes(type)
    })
  }

  // 8. Dạng phòng
  if (filters.roomShape && filters.roomShape.length > 0) {
    list = list.filter(r => {
      const shape = getRoomTypeShape(r)
      return filters.roomShape.includes(shape)
    })
  }

  // 9. Phòng (search)
  if (filters.roomNumber) {
    const q = String(filters.roomNumber).trim().toLowerCase()
    list = list.filter(r => String(r.room_number || '').toLowerCase().includes(q))
  }

  // 10. Tên khách (search)
  if (filters.guestName) {
    const q = String(filters.guestName).trim().toLowerCase()
    list = list.filter(r => getMockGuestName(r).toLowerCase().includes(q))
  }

  // 11. Mã ĐK (search)
  if (filters.regId) {
    const q = String(filters.regId).trim().toLowerCase()
    list = list.filter(r => String(getMockRegId(r) || '').toLowerCase().includes(q))
  }

  // 12. Tên ĐK (search)
  if (filters.regName) {
    const q = String(filters.regName).trim().toLowerCase()
    list = list.filter(r => getMockRegName(r).toLowerCase().includes(q))
  }

  // 13. Ngày đến (search)
  if (filters.arrivalDate) {
    const q = String(filters.arrivalDate).trim().toLowerCase()
    list = list.filter(r => {
      const d = formatDateShort(r.arrival_date || r.actual_arrival_date || r.check_in)
      return d.toLowerCase().includes(q)
    })
  }

  // 14. Ngày đi (search)
  if (filters.departureDate) {
    const q = String(filters.departureDate).trim().toLowerCase()
    list = list.filter(r => {
      const d = formatDateShort(r.departure_date || r.actual_departure_date || r.check_out)
      return d.toLowerCase().includes(q)
    })
  }

  // 15. Công ty (checkbox)
  if (filters.company && filters.company.length > 0) {
    list = list.filter(r => {
      const comp = getMockCompany(r)
      return filters.company.includes(comp)
    })
  }

  // 16. Tầng (checkbox)
  if (filters.floor && filters.floor.length > 0) {
    list = list.filter(r => {
      return filters.floor.map(String).includes(String(r.floor))
    })
  }

  return list
})

const visibleGridRooms = computed(() => sortedFloors.value.flatMap(floor => roomStore.roomsByFloor[floor] || []))
const visibleTableRooms = computed(() => isGridMode.value ? visibleGridRooms.value : displayedTableRooms.value)
const allVisibleRoomsSelected = computed(() => visibleTableRooms.value.length > 0 && visibleTableRooms.value.every(room => selectedRoomIds.value.includes(room.id)))

function toggleRoomSelection(room) {
  selectedRoomIds.value = selectedRoomIds.value.includes(room.id)
    ? selectedRoomIds.value.filter(id => id !== room.id)
    : [...selectedRoomIds.value, room.id]
}

function toggleSelectVisibleRooms() {
  if (allVisibleRoomsSelected.value) {
    const visibleIds = new Set(visibleTableRooms.value.map(room => room.id))
    selectedRoomIds.value = selectedRoomIds.value.filter(id => !visibleIds.has(id))
  } else {
    selectedRoomIds.value = [...new Set([...selectedRoomIds.value, ...visibleTableRooms.value.map(room => room.id)])]
  }
}

function clearRoomSelection() {
  selectedRoomIds.value = []
}

function toggleBulkStatusMenu() {
  if (!canChangeRoomStatus.value) {
    uiStore.showToast('Bạn không có quyền thay đổi trạng thái phòng.', 'warning')
    return
  }
  if (!selectedRoomIds.value.length) {
    uiStore.showToast('Vui lòng chọn phòng cần cập nhật.', 'warning')
    return
  }
  showBulkStatusMenu.value = !showBulkStatusMenu.value
}

async function applyBulkStatusFromMenu(status) {
  showBulkStatusMenu.value = false
  bulkRoomStatus.value = status
  await bulkUpdateRoomStatus()
}

async function bulkUpdateRoomStatus() {
  if (!bulkRoomStatus.value || selectedRoomIds.value.length === 0 || !canChangeRoomStatus.value) return
  isBulkUpdating.value = true
  try {
    const selectedRooms = roomStore.rooms.filter(room => selectedRoomIds.value.includes(room.id))
    const isHousekeepingFlag = ['is_housekeeping_service', 'is_priority_cleaning', 'is_do_not_disturb'].includes(bulkRoomStatus.value)
    if (isHousekeepingFlag) {
      const enabled = !selectedRooms.every(room => Boolean(room[bulkRoomStatus.value]))
      await roomService.bulkUpdateRoomHousekeepingFlags(
        selectedRooms.map(room => room.id),
        { [bulkRoomStatus.value]: enabled },
        moduleContext.value,
      )
      // Task 363: cập nhật cờ tại chỗ rồi tải lại ngầm, không xóa trắng sơ đồ trong lúc chờ
      selectedRooms.forEach(room => applyHousekeepingFlags(room, { [bulkRoomStatus.value]: enabled }))
      await roomStore.fetchRooms({ date: rawDate.value, silent: true })
      await roomStore.fetchStats(rawDate.value)
    } else if (['ooo', 'oos'].includes(bulkRoomStatus.value)) {
      const now = new Date()
      const date = String(rawDate.value || new Date().toISOString()).substring(0, 10)
      const time = now.toTimeString().substring(0, 8)
      await roomService.bulkLockRooms({
        room_numbers: selectedRooms.map(room => room.room_number),
        start_date: `${date} ${time}`,
        end_date: `${date} 23:59:59`,
        lock_type: bulkRoomStatus.value.toUpperCase(),
        reason: 'Cập nhật trạng thái phòng hàng loạt từ sơ đồ phòng',
        force: false,
        current_module: moduleContext.value,
      })
      await roomStore.fetchRooms({ date: rawDate.value })
      await roomStore.fetchStats(rawDate.value)
    } else {
      await roomService.bulkUpdateRoomStatus(
        selectedRooms.map(room => room.id),
        bulkRoomStatus.value,
        moduleContext.value,
      )
      await roomStore.fetchRooms({ date: rawDate.value })
      await roomStore.fetchStats(rawDate.value)
    }
    uiStore.showToast(`Đã cập nhật ${selectedRooms.length} phòng.`, 'success')
    clearRoomSelection()
  } catch (err) {
    uiStore.showToast(err.response?.data?.message || 'Không thể cập nhật trạng thái phòng hàng loạt.', 'error')
  } finally {
    isBulkUpdating.value = false
  }
}

function getSelectedRoomsForPrint() {
  return roomStore.rooms
    .filter(room => selectedRoomIds.value.includes(room.id))
    .sort((left, right) => String(left.room_number || '').localeCompare(String(right.room_number || ''), 'vi', { numeric: true }))
}

// Dòng 515 (note 01/12): in nhanh từ Room map dùng đúng mẫu in của màn Phân công phòng
// (mẫu nhân viên = Room Attendant Worksheet, mẫu Sup = FL/Supervisor Check List);
// tình trạng phòng theo thực tế trên Room map, nhân viên phân công để trống.
async function openRoomMapPrintPreview(template) {
  showRoomMapPrintMenu.value = false
  const rooms = getSelectedRoomsForPrint()
  if (!rooms.length) {
    uiStore.showToast('Vui lòng chọn phòng cần in.', 'warning')
    return
  }
  if (!hkStore.activeWorksheetCols.length || !hkStore.activeSupervisorCols.length) await hkStore.loadHkConfig()

  const workDate = String(rawDate.value || systemDate.value || '').split('T')[0].split(' ')[0]
  const printRooms = rooms
    .map(room => hkPrintRoomFromRoomMap(room, workDate, hkStore.activeSymbols))
    .sort(compareRooms)
  const engShiftName = getEnglishShiftName(null)
  const dateStr = workDate.split('-').reverse().join('/')
  const legendHtml = legendGridHtml(buildWorksheetLegend(hkStore.activeSymbols))

  const win = window.open('', '_blank')
  if (!win) {
    uiStore.showToast('Trình duyệt đang chặn mở tab mới. Vui lòng cho phép pop-up để xem bản in.', 'warning')
    return
  }
  if (template === 'supervisor') {
    openHkPrintPreview('FL/Supervisor Check List', supervisorChecklistHtml({
      rooms: printRooms, cols: hkStore.activeSupervisorCols, engShiftName, dateStr, legendHtml,
    }), SUPERVISOR_PRINT_STYLE, win)
    return
  }
  // Note 11/12: in theo mẫu đã chọn ở Định nghĩa khách sạn › Mẫu in; chưa có mẫu thì in tờ có sẵn
  const args = { sheets: [{ staffNames: '', rooms: printRooms }], cols: hkStore.activeWorksheetCols, engShiftName, dateStr, legendHtml }
  const slot = await renderPrintSlot(PRINT_SLOTS.worksheet, { pages: buildWorksheetTemplatePages(args) })
  if (slot) writeSlotPreview(win, 'Worksheet', slot.html)
  else openHkPrintPreview('Worksheet', worksheetPagesHtml(args).join(''), WORKSHEET_PRINT_STYLE, win)
}

// Show Warning toast for features under development
function showDevelopmentToast(featureName) {
  const isEn = t('roomMap.filterTitle') === 'Filters'
  const msg = isEn ? `Feature "${featureName}" is under development!` : `Tính năng "${featureName}" đang được phát triển!`
  uiStore.showToast(msg, 'warning')
}

function isRoomCheckedIn(room) {
  if (!room) return false
  return room.booking_status === 'occupied' || room.booking_status === 'checkout' || room.status === ROOM_STATUSES.OCCUPIED || room.status === 1
}

// Logic for status dots (Top Left - Green / Top Right - Red)
function hasArrivalToday(room) {
  if (!room || isLockedRoom(room)) return false
  if (room.is_arriving_tomorrow && !room.booking_status && !room.has_arrival_today) return false
  if (room.has_arrival_today !== undefined && room.has_arrival_today !== null) {
    return Boolean(room.has_arrival_today)
  }
  // Nếu là phòng back to back (đang ở nhưng hôm nay có khách mới đến) -> cho phép hiện icon xanh
  if (room.is_back_to_back) return true
  // Phòng đã nhận phòng -> Tuyệt đối không hiển thị chấm xanh (phòng có khách đến)
  if (isRoomCheckedIn(room)) return false

  const hasBooking = room.booking_status === 'reserved' || Boolean(room.booking_id || room.booking_code || room.booking)
  if (!hasBooking && !room.booking_status) return false

  const targetDate = String(rawDate.value || systemDate.value || '').split('T')[0].split(' ')[0].trim()
  const arrDate = room.actual_arrival_date || room.arrival_date || room.check_in || room.booking_arrival_date || room.booking?.arrival_date
  if (arrDate) {
    return String(arrDate).split('T')[0].split(' ')[0].trim() === targetDate
  }
  return room.booking_status === 'reserved'
}

function hasDepartureToday(room) {
  if (!room || isLockedRoom(room)) return false
  if (room.has_departure_today !== undefined && room.has_departure_today !== null) {
    return Boolean(room.has_departure_today)
  }
  if (room.is_arriving_tomorrow && !room.booking_status) return false
  // Phòng chưa nhận phòng -> Tuyệt đối không hiển thị chấm đỏ (phòng đi)
  if (!isRoomCheckedIn(room)) return false
  const targetDate = String(rawDate.value || systemDate.value || '').split('T')[0].split(' ')[0].trim()
  const depDate = room.actual_departure_date || room.departure_date || room.check_out || room.booking_departure_date || room.booking?.departure_date
  if (depDate) {
    return String(depDate).split('T')[0].split(' ')[0].trim() === targetDate
  }
  return room.booking_status === 'checkout'
}

function getGuestCount(room) {
  if (room.booking_status === 'occupied' || room.booking_status === 'checkout') {
    return Number(room.guest_count)
      || Number(room.adults || 0) + Number(room.children || 0) + Number(room.babies || 0)
      || Number(room.max_guests || 0)
  }
  return 0
}

function handleRoomDoubleClick(room) {
  if (moduleContext.value === 'housekeeping') return
  const bookingCode = room?.booking_code || room?.booking?.booking_code
  if (!bookingCode) return

  if (tooltipTimeout) {
    clearTimeout(tooltipTimeout)
    tooltipTimeout = null
  }
  hoverTooltip.value.show = false
  closeContextMenu()

  router.push({
    path: moduleContext.value === 'frontdesk' ? frontdeskModulePath(ownerModulePath) : '/reservation',
    query: {
      ...route.query,
      tab: 'create-res',
      bookingCode,
    },
  })

  nextTick(() => {
    if (createRegRef.value && typeof createRegRef.value.openBookingModalByCode === 'function') {
      createRegRef.value.openBookingModalByCode(bookingCode)
    }
  })
}

function hasExtraBed(room) {
  return Number(room.extra_bed_qty || 0) > 0
}

function hasSpecialRequest(room, codes) {
  const requestedCodes = Array.isArray(room.special_request_types)
    ? room.special_request_types.map(item => String(item.code || '').toLowerCase())
    : []
  const normalizedCodes = codes.map(code => code.toLowerCase())
  return requestedCodes.some(code => normalizedCodes.includes(code))
}

function shouldShowBirthday(room) {
  return Boolean(room.has_birthday_today) || hasSpecialRequest(room, ['BD', 'birthday'])
}

function shouldShowHoneymoon(room) {
  return hasSpecialRequest(room, ['HM', 'honeymoon', 'honey_moon'])
}

// Show Broom icon for dirty rooms
function shouldShowBroom(room) {
  if (!room) return false
  return room.status === ROOM_STATUSES.DIRTY || room.status === ROOM_STATUSES.CHECKOUT || room.is_clean === false
}

// Show Sparkles icon for clean vacant rooms
function shouldShowSparkles(room) {
  const hasBooking = !!room.guest_name || !!room.booking_code || !!room.booking_status
  return !!room.is_clean && (room.status === ROOM_STATUSES.AVAILABLE || !room.status) && !hasBooking
}


// Dòng 363: Các chỉ báo buồng phòng độc lập với tình trạng phòng thực tế.
function getTopRightSpecialIcons(room) {
  if (!room) return []

  const code = room.room_status_code
  return [
    (room.is_housekeeping_service || code === 'housekeeping') && 'housekeeping-service',
    (room.is_priority_cleaning || code === 'vacant_priority') && 'priority',
    (room.is_do_not_disturb || code === 'dnd') && 'dnd',
  ].filter(Boolean)
}

function getTopRightSpecialIconTitle(iconName) {
  if (iconName === 'housekeeping-service') return 'Dịch vụ dọn phòng'
  if (iconName === 'priority') return 'Phòng ưu tiên dọn'
  if (iconName === 'dnd') return 'Phòng không làm phiền (DND)'
  return ''
}

function getTopRightSpecialIconSize() {
  const base = Number(settings.value?.iconSizes?.group5 ?? 20)
  return Math.max(12, Math.round(base * cardScale.value))
}

function getRoomStatusIconName(room, forCardBottom = true) {
  if (!room) return null

  // Dùng room_status_code từ API (nguồn duy nhất, không đoán mò)
  const code = room.room_status_code
  if (code && Object.prototype.hasOwnProperty.call(ROOM_STATUS_ICON_MAP, code)) {
    // Các mã cũ vẫn chỉ hiển thị tại góc phải để tương thích dữ liệu chưa được sửa trạng thái thực tế.
    if (forCardBottom && ['housekeeping', 'dnd', 'vacant_priority'].includes(code)) return null
    return ROOM_STATUS_ICON_MAP[code]   // null = không hiển thị icon
  }

  // Fallback: nếu API chưa trả room_status_code (dữ liệu cũ)
  if (room.lock_type === 'OOS') return 'oos'
  if (room.lock_type === 'OOO') return 'ooo'
  if (room.status === 'dirty') return 'dirty'
  if (room.status === 'checkout') return 'checkout'
  if (room.status === 'reserved') return forCardBottom ? null : 'priority'
  if (room.status === 'dnd') return forCardBottom ? null : 'dnd'
  if (room.status === 'maintenance') return 'housekeeping-service'

  return null
}

function getRoomStatusIconClass(room, forCardBottom = true) {
  const iconName = getRoomStatusIconName(room, forCardBottom)
  if (iconName === 'ooo') return 'text-[#d97706]'
  if (iconName === 'oos') return 'text-[#059669]'
  if (iconName === 'dirty') return 'text-[#d97706]'
  if (iconName === 'clean') return 'text-slate-700'
  if (iconName === 'checkout') return 'text-[#059669]'
  if (iconName === 'housekeeping-service') return 'text-[#2563eb]'
  if (iconName === 'dnd') return 'text-red-600'
  if (iconName === 'priority') return 'text-amber-600'
  return 'text-slate-600'
}

function getRoomMapStatusIcons(room) {
  const statusIcon = getRoomStatusIconName(room)
  return [...new Set([statusIcon, ...getTopRightSpecialIcons(room)].filter(Boolean))]
}


function getStatusIconSize(room) {
  let size = 20
  if (room.status === ROOM_STATUSES.MAINTENANCE) {
    size = settings.value.iconSizes.group1
  } else if (room.status === ROOM_STATUSES.DIRTY || room.status === ROOM_STATUSES.CHECKOUT || !room.is_clean) {
    size = settings.value.iconSizes.group2
  } else if (shouldShowSparkles(room)) {
    size = settings.value.iconSizes.group2
  } else if (room.status === ROOM_STATUSES.AVAILABLE) {
    size = settings.value.iconSizes.group2
  } else if (getTopRightSpecialIcons(room).length > 0) {
    size = settings.value.iconSizes.group5
  } else if (room.status === ROOM_STATUSES.OCCUPIED) {
    size = settings.value.iconSizes.group2
  }
  return Math.max(12, Math.round(size * cardScale.value))
}

function isLightColor(color) {
  if (!color) return true
  const hex = color.replace('#', '')
  if (hex.length < 6) return true
  const r = parseInt(hex.substring(0, 2), 16)
  const g = parseInt(hex.substring(2, 4), 16)
  const b = parseInt(hex.substring(4, 6), 16)
  const brightness = (r * 299 + g * 587 + b * 114) / 1000
  return brightness > 155
}

function getRoomCardStyle(room, floorIdx, roomIdx) {
  const isOccupiedOrCheckout = room.booking_status === 'occupied' || room.booking_status === 'checkout'
  const hasBkColor = isOccupiedOrCheckout && room.booking_color && room.booking_color !== ''
  const hasBridge = room && room.floor && roomStore.roomsByFloor[room.floor]
    ? hasConnectingDoorWithNext(room, roomStore.roomsByFloor[room.floor], roomIdx)
    : false

  const baseStyle = {
    animationDelay: `${(floorIdx * 80) + (roomIdx * 20)}ms`,
    width: settings.value.roomWidth + 'px',
    height: settings.value.roomHeight + 'px',
    minHeight: settings.value.roomHeight + 'px',
    maxHeight: settings.value.roomHeight + 'px',
    ...(hasBridge ? { zIndex: 25 } : {})
  }

  if (exactLayout.value && hasValidGridPosition(room)) {
    if (isExactVertical()) {
      // Dọc: Hàng (grid_row) là cột tầng, Cột (grid_column) là ô thứ mấy từ trên xuống; hàng 1 dành cho nhãn tầng.
      baseStyle.gridColumn = String(room.grid_row)
      baseStyle.gridRow = String(Number(room.grid_column) + 1)
    } else {
      baseStyle.gridRow = String(room.grid_row)
      // Hai cột đầu dành cho nhãn tầng và khoảng cách chuẩn với thẻ phòng.
      baseStyle.gridColumn = String(Number(room.grid_column) + 2)
    }
  }

  if (hasBkColor) {
    const textColor = '#1e293b'
    return {
      ...baseStyle,
      background: room.booking_color,
      backgroundImage: 'none',
      borderColor: room.booking_color,
      color: textColor
    }
  }

  return baseStyle
}

// Task 569: xếp theo Hàng/Cột khi bật Vị trí chính xác và có phòng đã nhập Hàng/Cột
const exactLayout = computed(() => useExactLayout(settings.value.exactPosition, roomStore.filteredRooms))

function hasValidGridPosition(room) {
  return Number.isInteger(Number(room?.grid_row)) && Number(room.grid_row) > 0
    && Number.isInteger(Number(room?.grid_column)) && Number(room.grid_column) > 0
}

// Vị trí chính xác theo Hàng/Cột của Định nghĩa phòng, giữ đúng chiều xếp tầng Ngang/Dọc đang chọn.
function isExactVertical() {
  return settings.value.floorOrientation === 'Dọc'
}

function getExactRoomMapStyle() {
  const positionedRooms = roomStore.filteredRooms.filter(hasValidGridPosition)
  const maxColumn = Math.max(1, ...positionedRooms.map(room => Number(room.grid_column)))
  if (isExactVertical()) {
    const maxRow = Math.max(1, ...positionedRooms.map(room => Number(room.grid_row)))
    return {
      gridTemplateColumns: `repeat(${maxRow}, ${settings.value.roomWidth}px)`,
      gridTemplateRows: `auto repeat(${maxColumn}, ${settings.value.roomHeight}px)`,
      columnGap: '12px',
      rowGap: '6px',
      paddingTop: '16px',
      paddingLeft: '12px',
    }
  }
  return {
    // Giữ nguyên tỷ lệ chế độ ngang thường: nhãn tầng 96px, cách thẻ đầu 16px,
    // các thẻ phòng cách nhau 6px.
    gridTemplateColumns: `96px 10px repeat(${maxColumn}, ${settings.value.roomWidth}px)`,
    gridAutoRows: `${settings.value.roomHeight}px`,
    columnGap: '6px',
    rowGap: '4px',
  }
}

function getExactFloorPillStyle(floor) {
  const positionedRooms = (roomStore.roomsByFloor[floor] || []).filter(hasValidGridPosition)
  const gridRow = positionedRooms.length
    ? Math.min(...positionedRooms.map(room => Number(room.grid_row)))
    : 1

  if (isExactVertical()) {
    return { ...getFloorPillStyle(), gridRow: '1', gridColumn: String(gridRow) }
  }

  return {
    height: settings.value.roomHeight + 'px',
    minHeight: settings.value.roomHeight + 'px',
    maxHeight: settings.value.roomHeight + 'px',
    width: '96px',
    boxSizing: 'border-box',
    gridRow: String(gridRow),
    gridColumn: '1',
    padding: '8px',
    justifyContent: 'center',
    transition: 'none',
  }
}

function getConnectingRoomNumber(room) {
  if (!room) return null
  if (room.connecting_room && String(room.connecting_room).trim() !== '') {
    return String(room.connecting_room).trim()
  }
  const currentNum = String(room.room_number || '').trim()
  if (!currentNum) return null
  const allRooms = roomStore.rooms || []
  const partner = allRooms.find(r => r.connecting_room && String(r.connecting_room).trim() === currentNum)
  return partner ? String(partner.room_number).trim() : null
}

function hasConnectingDoorWithNext(room, floorRooms, roomIdx) {
  if (!floorRooms || roomIdx >= floorRooms.length - 1) return false
  const nextRoom = floorRooms[roomIdx + 1]
  if (!nextRoom) return false

  const r1Num = String(room.room_number || '').trim()
  const r2Num = String(nextRoom.room_number || '').trim()
  const r1Conn = String(room.connecting_room || '').trim()
  const r2Conn = String(nextRoom.connecting_room || '').trim()

  const isConnected = (r1Conn !== '' && r1Conn === r2Num) || (r2Conn !== '' && r2Conn === r1Num)
  if (!isConnected || !exactLayout.value) return isConnected

  if (!hasValidGridPosition(room) || !hasValidGridPosition(nextRoom)) return false
  const rowDistance = Math.abs(Number(room.grid_row) - Number(nextRoom.grid_row))
  const columnDistance = Math.abs(Number(room.grid_column) - Number(nextRoom.grid_column))
  return (rowDistance === 0 && columnDistance === 1) || (rowDistance === 1 && columnDistance === 0)
}

function isIsolatedConnectingRoom(room, floorRooms, roomIdx) {
  const connNum = getConnectingRoomNumber(room)
  if (!connNum) return false

  // If connected with next room, it is handled by bridge
  if (hasConnectingDoorWithNext(room, floorRooms, roomIdx)) return false

  // If connected with previous room, it is handled by previous room's bridge
  if (roomIdx > 0 && floorRooms) {
    const prevRoom = floorRooms[roomIdx - 1]
    if (prevRoom && hasConnectingDoorWithNext(prevRoom, floorRooms, roomIdx - 1)) {
      return false
    }
  }

  return true
}

function getConnectingDoorStyle(room, nextRoom) {
  if (exactLayout.value && hasValidGridPosition(room) && hasValidGridPosition(nextRoom)) {
    const dataRowDelta = Number(nextRoom.grid_row) - Number(room.grid_row)
    const dataColumnDelta = Number(nextRoom.grid_column) - Number(room.grid_column)
    // Chiều Dọc đổi trục: Hàng dữ liệu là cột trên màn hình, Cột dữ liệu là hàng trên màn hình.
    const rowDelta = isExactVertical() ? dataColumnDelta : dataRowDelta
    const columnDelta = isExactVertical() ? dataRowDelta : dataColumnDelta
    const iconW = Math.max(14, Math.round(16 * cardScale.value))
    const iconH = Math.max(21, Math.round(25 * cardScale.value))

    if (columnDelta === 1) return { right: `${-(3 + Math.round(iconW / 2))}px`, top: '42%', transform: 'translateY(-50%)', width: `${iconW}px`, height: `${iconH}px` }
    if (columnDelta === -1) return { left: `${-(3 + Math.round(iconW / 2))}px`, top: '42%', transform: 'translateY(-50%)', width: `${iconW}px`, height: `${iconH}px` }
    if (rowDelta === 1) return { bottom: `${-(3 + Math.round(iconH / 2))}px`, left: '50%', transform: 'translateX(-50%)', width: `${iconW}px`, height: `${iconH}px` }
    if (rowDelta === -1) return { top: `${-(3 + Math.round(iconH / 2))}px`, left: '50%', transform: 'translateX(-50%)', width: `${iconW}px`, height: `${iconH}px` }
  }

  const isHorizontal = settings.value.floorOrientation === 'Ngang'
  const iconW = Math.max(14, Math.round(16 * cardScale.value))
  const iconH = Math.max(21, Math.round(25 * cardScale.value))
  // The gap between room cards in flex is 6px (gap-1.5)
  // Distance from edge of card to center in the 6px gap: -(3 + iconW / 2)
  const offsetH = -(3 + Math.round(iconW / 2))
  const offsetV = -(3 + Math.round(iconH / 2))

  if (isHorizontal) {
    return {
      right: `${offsetH}px`,
      top: '42%',
      transform: 'translateY(-50%)',
      width: `${iconW}px`,
      height: `${iconH}px`,
    }
  }

  return {
    bottom: `${offsetV}px`,
    left: '50%',
    transform: 'translateX(-50%)',
    width: `${iconW}px`,
    height: `${iconH}px`,
  }
}

function getFloorPillStyle() {
  if (settings.value.floorOrientation === 'Dọc') {
    return {
      width: settings.value.roomWidth + 'px',
      height: 'auto',
      minHeight: '36px',
      position: 'static',
      padding: '6px 8px',
      flexDirection: 'row',
      gap: '6px',
      transition: 'none'
    }
  }

  const h = settings.value.roomHeight
  const isCompact = h < 65
  const isUltraCompact = h < 52

  return {
    height: h + 'px',
    minHeight: h + 'px',
    maxHeight: h + 'px',
    boxSizing: 'border-box',
    padding: isUltraCompact ? '2px 4px' : (isCompact ? '4px 6px' : '8px 8px'),
    borderRadius: Math.min(14, Math.max(6, Math.round(h * 0.16))) + 'px',
    justifyContent: 'center',
    gap: isCompact ? '0px' : '2px',
    transition: 'none'
  }
}

function getFloorTitleStyle() {
  if (settings.value.floorOrientation === 'Dọc') {
    return {}
  }
  const h = settings.value.roomHeight
  const fontSize = Math.max(10, Math.min(13, Math.round(h * 0.22)))
  return {
    fontSize: fontSize + 'px',
    lineHeight: '1.15'
  }
}

function getFloorCountStyle() {
  if (settings.value.floorOrientation === 'Dọc') {
    return { marginTop: '0px' }
  }
  const h = settings.value.roomHeight
  const fontSize = Math.max(8.5, Math.min(11, Math.round(h * 0.18)))
  return {
    fontSize: fontSize + 'px',
    lineHeight: '1.15',
    marginTop: h < 60 ? '1px' : '3px'
  }
}

// Guest names list matching image 2
function getMockGuestName(room) {
  return room.guest_name || room.primary_guest_name || room.guest_details?.[0] || ''
}

// Booking ID generator
function getMockRegId(room) {
  return room.booking_code || ''
}

// Booking details/registration name matching image 2
function getMockRegName(room) {
  return room.booking_name || ''
}

function getListSpecialRequests(room) {
  if (room.special_requests) return room.special_requests
  return Array.isArray(room.special_request_types) ? room.special_request_types.map(item => item.name || item.code).filter(Boolean).join(', ') : ''
}

function getListLateCheckin(room) {
  return room.late_checkin || room.is_late_checkin || room.late_arrival ? 'Có' : '-'
}

function getListRowStyle(room) {
  if (isRoomCheckedIn(room)) {
    const color = room.booking_color || room.registration_status_color || room.color || '#97D5FF'
    return { backgroundColor: color, color: '#1e293b' }
  }
  return { backgroundColor: '#ffffff' }
}

// Company list matching image 2
function getMockCompany(room) {
  return room.company_name || ''
}

// Room shape description
function getRoomTypeShape(room) {
  const type = room.room_type || room.room_class?.code || '';
  if (type.includes('D') || type.includes('Double')) return 'Double'
  if (type.includes('TB') || type.includes('Twin')) return 'Twin'
  if (type.includes('TR') || type.includes('Triple')) return 'Triple'
  return 'Family'
}

// Date formatter for columns (dd-MM-yyyy)
function formatDateShort(dateStr) {
  if (!dateStr) return ''
  const clean = String(dateStr).split('T')[0].split(' ')[0].trim()
  const parts = clean.split('-')
  if (parts.length === 3) {
    return `${parts[2].padStart(2, '0')}-${parts[1].padStart(2, '0')}-${parts[0]}`
  }
  const d = new Date(dateStr)
  if (isNaN(d.getTime())) return String(dateStr)
  return `${String(d.getDate()).padStart(2, '0')}-${String(d.getMonth() + 1).padStart(2, '0')}-${d.getFullYear()}`
}

// Context Menu State
const contextMenu = ref({
  show: false,
  x: 0,
  y: 0,
  room: null,
  isLeft: false,
  isSubmenuLeft: false,
  submenuUp: false,
})
const contextMenuRef = ref(null)
// Phòng được chọn gần nhất làm đích cho các phím tắt Room Map.
const lastFocusedRoom = ref(null)

const statusItems = [
  { key: ROOM_STATUSES.AVAILABLE, label: 'Sẵn sàng' },
  { key: ROOM_STATUSES.DIRTY, label: 'Phòng bẩn' },
  { key: ROOM_STATUSES.CHECKOUT, label: 'Lau dọn' },
  { key: ROOM_STATUSES.MAINTENANCE, label: 'Dịch vụ dọn phòng' },
  { key: ROOM_STATUSES.RESERVED, label: 'Phòng ưu tiên' },
  { key: ROOM_STATUSES.OCCUPIED, label: 'Phòng không làm phiền' },
]

function handleContextMenu(event, room) {
  event.preventDefault()
  if (isFutureView.value) {
    closeContextMenu()
    return
  }
  lastFocusedRoom.value = room
  if (tooltipTimeout) clearTimeout(tooltipTimeout)
  hoverTooltip.value.show = false

  if (moduleContext.value === 'reservation' && !room?.booking_code) {
    closeContextMenu()
    return
  }

  const menuWidth = 220
  const submenuWidth = 240
  const margin = 8
  const targetRect = event.currentTarget?.getBoundingClientRect?.()
  const anchor = targetRect
    ? {
        top: targetRect.top,
        right: targetRect.right,
        bottom: targetRect.bottom,
        left: targetRect.left,
      }
    : {
        top: event.clientY,
        right: event.clientX,
        bottom: event.clientY,
        left: event.clientX,
      }
  const canOpenRight = anchor.right + menuWidth + submenuWidth + margin <= window.innerWidth
  const canOpenLeft = anchor.left - menuWidth - submenuWidth - margin >= margin
  const isLeft = !canOpenRight && canOpenLeft
  const initialX = isLeft ? anchor.left - menuWidth - margin : anchor.right + margin
  const initialY = anchor.top
  const clampedInitialX = Math.min(Math.max(initialX, margin), window.innerWidth - menuWidth - margin)

  contextMenu.value = {
    show: true,
    x: clampedInitialX,
    y: Math.max(initialY, margin),
    room: room,
    isLeft: isLeft,
    isSubmenuLeft: isLeft || (clampedInitialX + menuWidth + submenuWidth + margin > window.innerWidth),
    submenuUp: anchor.top + 260 + margin > window.innerHeight,
  }

  nextTick(() => {
    const menu = contextMenuRef.value
    if (!menu) return

    const rect = menu.getBoundingClientRect()
    const maxX = Math.max(margin, window.innerWidth - rect.width - margin)
    const maxY = Math.max(margin, window.innerHeight - rect.height - margin)
    const canPlaceRight = anchor.right + rect.width + margin <= window.innerWidth
    const canPlaceLeft = anchor.left - rect.width - margin >= margin
    const placeLeft = !canPlaceRight && canPlaceLeft
    const x = placeLeft
      ? anchor.left - rect.width - margin
      : canPlaceRight
        ? anchor.right + margin
        : Math.min(Math.max(anchor.left, margin), maxX)
    const y = anchor.top + rect.height + margin <= window.innerHeight
      ? anchor.top
      : anchor.bottom - rect.height

    const finalX = Math.min(Math.max(x, margin), maxX)
    contextMenu.value.x = finalX
    contextMenu.value.y = Math.min(Math.max(y, margin), maxY)
    contextMenu.value.isLeft = placeLeft
    contextMenu.value.isSubmenuLeft = placeLeft || (finalX + rect.width + submenuWidth + margin > window.innerWidth)
    contextMenu.value.submenuUp = anchor.top + 260 + margin > window.innerHeight
  })
}

function closeContextMenu() {
  contextMenu.value.show = false
}
function openRoomShortcutScreen(room) {
  if (!room) return
  router.push({
    query: room.booking_code
      ? { ...route.query, tab: 'create-res', bookingCode: room.booking_code }
      : {
          ...route.query,
          tab: 'create-res',
          action: 'new',
          roomNumber: room.room_number,
          roomTypeId: room.room_type_id || room.room_class_id || '',
        },
  })
  nextTick(() => {
    if (!room.booking_code && createRegRef.value && typeof createRegRef.value.handleAddTabClick === 'function') {
      createRegRef.value.handleAddTabClick()
    }
  })
  closeContextMenu()
}

function handleRoomMapShortcut(event) {
  if (event.key === 'Escape') {
    if (showRoomLockModal.value) {
      showRoomLockModal.value = false
      event.preventDefault()
      return
    }
    if (showSettings.value) {
      showSettings.value = false
      event.preventDefault()
      return
    }
    if (showStatsModal.value) {
      showStatsModal.value = false
      event.preventDefault()
      return
    }
  }

  if (!roomMapReady) return

  const target = event.target
  if (target && (target.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName))) return
  if (currentTab.value !== 'room-map') return

  // Không cho phép bấm phím tắt khi đang mở bất kỳ modal nào (Thông tin, Chuyển phòng, Đặt cọc, Khóa phòng,...)
  if (
    showSettings.value ||
    showBookingDetailModal.value ||
    showRoomMoveModal.value ||
    showDetailModal.value ||
    showRoomLockModal.value ||
    showDepositModal.value ||
    showStatsModal.value ||
    showQuickCheckinModal.value ||
    showQuickAssignModal.value ||
    showUndoCheckinModal.value ||
    Boolean(document.querySelector('.fixed.inset-0:not(.pointer-events-none), [role="dialog"]'))
  ) {
    return
  }

  if (isFutureView.value) return
  const key = String(event.key || '').toLowerCase()
  if (!['b', 'g', 'c', 'i', '1', '2', '3'].includes(key)) return

  const room = lastFocusedRoom.value || contextMenu.value.room
  if (!room) return
  event.preventDefault()

  if (key === '1') return changeRoomStatus(room, ROOM_STATUS_CODES.VACANT_READY)
  if (key === '2') return changeRoomStatus(room, ROOM_STATUS_CODES.VACANT_CLEAN)
  if (key === '3') return changeRoomStatus(room, ROOM_STATUS_CODES.VACANT_DIRTY)
  if (key === 'i') {
    if (moduleContext.value === 'frontdesk') showRoomInfo(room)
    return
  }
  // B/G/C mở màn hình đăng ký của phòng đang chọn theo luồng context menu hiện tại.
  openRoomShortcutScreen(room)
}

// Show room info modal
function showRoomInfo(room) {
  if (room.booking_code) {
    selectedBookingRoom.value = room
    showBookingDetailModal.value = true
  }
  closeContextMenu()
}

function handleRoomMoveClick(room) {
  closeContextMenu()
  if (!room || (!room.booking_id && !room.id) || (!room.booking_room_id && !room.id)) {
    uiStore.showToast('Phòng chưa có khách lưu trú để thực hiện chuyển phòng!', 'warning')
    return
  }
  const bId = room.booking_id
  const brId = room.booking_room_id || room.id

  if (!bId || !brId) {
    uiStore.showToast('Không tìm thấy thông tin lượt phòng (Booking Room ID)!', 'warning')
    return
  }

  if (room.is_do_not_move) {
    uiStore.showToast(`Phòng ${room.room_number} đang bị Khóa di chuyển (Do Not Move). Vui lòng mở khóa trước!`, 'warning')
    return
  }

  roomMoveBookingId.value = bId
  roomMoveBookingRoomId.value = brId
  showRoomMoveModal.value = true
}

async function handleRoomMoveSuccess() {
  showRoomMoveModal.value = false
  await roomStore.fetchRooms({ date: rawDate.value, silent: true })
}

async function openDepositForRoom(room) {
  if (!room?.booking_id) {
    uiStore.showToast('Không tìm thấy booking của phòng để mở đặt cọc.', 'warning')
    return
  }

  try {
    const [bookingResponse, paymentResponse, currencyResponse] = await Promise.all([
      fetchBooking(room.booking_id),
      fetchPaymentMethods(),
      fetchCurrencies(),
    ])
    const booking = bookingResponse.data?.data || bookingResponse.data
    const bookingRooms = (booking?.booking_rooms || []).map((bookingRoom) => ({
      id: bookingRoom.id,
      booking_room_id: bookingRoom.id,
      room_number: bookingRoom.room?.room_number || bookingRoom.room_number || '',
    }))
    const deposits = (booking?.payments || []).map((payment) => ({
      id: payment.id,
      date: payment.date ? String(payment.date).slice(0, 10).split('-').reverse().join('/') : '',
      time: payment.open_time ? String(payment.open_time).slice(0, 5) : '',
      paymentMethodId: payment.payment_method_id,
      note: payment.description || '',
      amount: Number(payment.amount) || 0,
      currency: payment.currency || 'VND',
      recipient: payment.created_by || 'Admin',
      images: payment.image_url || payment.image_path ? [payment.image_url || payment.image_path] : [],
      status: payment.status,
      edit_flag: payment.edit_flag,
      pack2: payment.pack2,
      pack4: payment.pack4,
      reversal_ref: payment.reversal_ref,
      debit_account: payment.debit_account,
      bankAccountId: payment.bank_account_id || payment.bank_account?.id || null,
      bankAccount: payment.bank_account || null,
      departmentId: payment.department_id || null,
      outlet: payment.outlet || null,
      bookingRoomId: payment.booking_room_id || null,
    }))

    depositBooking.value = {
      id: Number(booking.id),
      name: booking.booking_name || room.booking_name || '',
      code: booking.booking_code || room.booking_code || '',
      rooms: bookingRooms.length > 0 ? bookingRooms : [room],
      deposits,
    }
    depositPaymentMethods.value = paymentResponse.data?.data || paymentResponse.data || []
    depositCurrencies.value = currencyResponse.data?.data || currencyResponse.data || []
    showDepositModal.value = true
  } catch (error) {
    uiStore.showToast(error.response?.data?.message || 'Không thể tải thông tin booking để đặt cọc.', 'error')
  }
}

// Trigger context menu action and link pages/features
function triggerMenuItem(actionName) {
  if (actionName?.toLowerCase().includes('đặt cọc')) {
    openDepositForRoom(contextMenu.value.room)
    closeContextMenu()
    return
  }

  if (actionName === 'Thêm dịch vụ buồng phòng') {
    const room = contextMenu.value.room
    router.push({
      path: '/housekeeping',
      query: {
        tab: 'add-service',
        bookingRoomId: room?.booking_room_id || room?.id || ''
      }
    })
    closeContextMenu()
    return
  }

  if (actionName === 'Chuyển Phòng') {
    handleRoomMoveClick(contextMenu.value.room)
    return
  }

  if (actionName === 'Giao phòng nhanh') {
    quickAssignTargetRoom.value = contextMenu.value.room
    showQuickAssignModal.value = true
    closeContextMenu()
    return
  }

  if (actionName === 'Thông báo') {
    const room = contextMenu.value.room
    if (!room?.booking_code) {
      uiStore.showToast('Phòng này chưa có đăng ký để tạo thông báo.', 'warning')
      closeContextMenu()
      return
    }
    router.push({
      path: frontdeskModulePath(ownerModulePath),
      query: { tab: 'create-res', bookingCode: room.booking_code, notification: 'true' }
    })
    closeContextMenu()
    return
  }

  if (actionName === 'In phiếu ăn sáng') {
    const room = contextMenu.value.room
    const fromDate = room?.arrival_date || room?.booking_arrival_date || room?.booking?.arrival_date || room?.actual_arrival_date || room?.check_in || ''
    const toDate = room?.departure_date || room?.booking_departure_date || room?.booking?.departure_date || room?.actual_departure_date || room?.check_out || ''
    const printRoute = router.resolve({
      path: '/frontdesk',
      query: {
        tab: 'print-breakfast',
        roomNumber: room?.room_number || '',
        data: room?.booking_room_id || room?.booking_code || room?.booking_id || '',
        fromDate: String(fromDate).substring(0, 10),
        toDate: String(toDate).substring(0, 10),
      }
    })
    window.open(printRoute.href, '_blank', 'noopener,noreferrer')
    closeContextMenu()
    return
  }

  if (actionName === 'Hóa đơn') {
    const room = contextMenu.value.room
    if (room && room.booking_code) {
      router.push({
        path: frontdeskModulePath(ownerModulePath),
        query: {
          tab: 'checkout',
          bookingCode: room.booking_code,
          roomId: room.booking_room_id || room.room_number || room.id
        }
      })
      uiStore.showToast(`Chuyển đến Hóa đơn phòng ${room.room_number} (Đăng ký ${room.booking_code})`, 'success')
      closeContextMenu()
      return
    } else {
      uiStore.showToast('Phòng trống chưa có hóa đơn!', 'warning')
      closeContextMenu()
      return
    }
  }

  if (actionName === 'Nhóm hóa đơn') {
    const room = contextMenu.value.room
    if (room && room.booking_code) {
      router.push({
        path: frontdeskModulePath(ownerModulePath),
        query: {
          tab: 'checkout',
          bookingCode: room.booking_code
        }
      })
      uiStore.showToast(`Chuyển đến Nhóm hóa đơn của Đăng ký ${room.booking_code}`, 'success')
      closeContextMenu()
      return
    } else {
      uiStore.showToast('Phòng trống chưa có thông tin đăng ký!', 'warning')
      closeContextMenu()
      return
    }
  }

  if (['Đăng ký', 'In mẫu đăng ký'].includes(actionName)) {
    const room = contextMenu.value.room
    if (room && room.booking_code) {
      router.push({
        query: {
          ...route.query,
          tab: 'create-res',
          bookingCode: room.booking_code
        }
      })
      uiStore.showToast(`Chuyển đến Phiếu Đăng ký ${room.booking_code} để thực hiện "${actionName}"`, 'success')
      closeContextMenu()
      return
    } else {
      // Phòng trống chưa có mã đăng ký -> Chuyển sang trang Đăng Ký VÀ MỞ CỬA SỔ TẠO BOOKING MỚI LUÔN
      const roomNum = room ? room.room_number : ''
      router.push({
        query: {
          ...route.query,
          tab: 'create-res',
          action: 'new',
          roomNumber: roomNum,
          roomTypeId: room ? (room.room_type_id || room.room_class_id) : ''
        }
      })
      nextTick(() => {
        if (createRegRef.value && typeof createRegRef.value.handleAddTabClick === 'function') {
          createRegRef.value.handleAddTabClick()
        }
      })
      uiStore.showToast(`Mở cửa sổ Tạo Đăng ký mới cho phòng ${roomNum}`, 'success')
      closeContextMenu()
      return
    }
  }

  const isEn = t('roomMap.filterTitle') === 'Filters'
  const msg = isEn ? `Feature "${actionName}" is under development!` : `Tính năng "${actionName}" đang được phát triển!`
  uiStore.showToast(msg, 'warning')
  closeContextMenu()
}

async function lockRoomMove(room) {
  closeContextMenu()
  if (!room || !room.booking_code || !room.booking_room_id || !room.booking_id) {
    uiStore.showToast('Phòng chưa được gán hoặc không tìm thấy mã đặt phòng!', 'warning')
    return
  }

  const confirmed = await uiStore.confirm({
    title: 'Khóa chuyển phòng',
    message: `Bạn có chắc chắn muốn khóa chuyển phòng ${room.room_number}?`,
    confirmText: 'Đồng ý',
    cancelText: 'Hủy bỏ'
  })

  if (confirmed) {
    try {
      await apiLockRoomMove(room.booking_id, room.booking_room_id)
      uiStore.showToast(`Đã khóa chuyển phòng ${room.room_number} thành công!`, 'success')
  await roomStore.fetchRooms({ date: rawDate.value, silent: true })
    } catch (err) {
      const msg = err.response?.data?.message || 'Không thể khóa chuyển phòng.'
      uiStore.showToast(msg, 'error')
    }
  }
}

async function unlockRoomMove(room) {
  closeContextMenu()
  if (!room || !room.booking_code || !room.booking_room_id || !room.booking_id) {
    uiStore.showToast('Phòng chưa được gán hoặc không tìm thấy mã đặt phòng!', 'warning')
    return
  }

  const confirmed = await uiStore.confirm({
    title: 'Mở khóa chuyển phòng',
    message: `Bạn có chắc chắn muốn mở khóa chuyển phòng ${room.room_number}?`,
    confirmText: 'Đồng ý',
    cancelText: 'Hủy bỏ'
  })

  if (confirmed) {
    try {
      await apiUnlockRoomMove(room.booking_id, room.booking_room_id)
      uiStore.showToast(`Đã mở khóa chuyển phòng ${room.room_number} thành công!`, 'success')
      await roomStore.fetchRooms({ date: rawDate.value, silent: true })
    } catch (err) {
      const msg = err.response?.data?.message || 'Không thể mở khóa chuyển phòng.'
      uiStore.showToast(msg, 'error')
    }
  }
}

// Change room status directly from context menu
// roomStatusCode: giá trị từ ROOM_STATUS_CODES (vacant_ready, dirty, ooo, ...)
function startRoomLockDrag(event) {
  if (event.button !== 0) return
  roomLockDragOffset = { x: event.clientX - roomLockModalPos.value.x, y: event.clientY - roomLockModalPos.value.y }
  document.addEventListener('mousemove', onRoomLockDrag)
  document.addEventListener('mouseup', stopRoomLockDrag, { once: true })
}

function onRoomLockDrag(event) {
  roomLockModalPos.value = { x: event.clientX - roomLockDragOffset.x, y: event.clientY - roomLockDragOffset.y }
}

function stopRoomLockDrag() {
  document.removeEventListener('mousemove', onRoomLockDrag)
}

function openLockEndDatePicker() {
  const input = lockEndDateInput.value
  if (!input) return
  input.focus()
  if (typeof input.showPicker === 'function') input.showPicker()
}

function openRoomLockModal(room, lockType) {
  const startDate = String(rawDate.value || systemDate.value || new Date().toISOString()).substring(0, 10)
  roomLockForm.value = { room, lockType, startDate, endDate: startDate, reason: '' }
  showRoomLockModal.value = true
}

async function submitRoomLock(force = false) {
  const form = roomLockForm.value
  if (!form.room || !form.reason.trim()) { uiStore.showToast('Vui lòng nhập ghi chú khi khóa phòng.', 'error'); return }
  if (!form.endDate || form.endDate < form.startDate) { uiStore.showToast('Ngày kết thúc không được nhỏ hơn ngày bắt đầu.', 'error'); return }
  try {
    await roomService.bulkLockRooms({ room_numbers: [form.room.room_number], start_date: `${form.startDate} 00:00:00`, end_date: `${form.endDate} 23:59:59`, lock_type: form.lockType, reason: form.reason.trim(), force, current_module: moduleContext.value })
    showRoomLockModal.value = false
    await roomStore.fetchRooms({ date: rawDate.value })
    await roomStore.fetchStats(rawDate.value)
    uiStore.showToast(`Đã khóa phòng ${form.room.room_number} thành công.`, 'success')
  } catch (err) {
    const resData = err.response?.data
    if (resData?.require_confirm) {
      const proceed = await uiStore.confirm({ title: 'Cảnh báo', message: resData.message, confirmText: 'Tiếp tục', cancelText: 'Hủy' })
      if (proceed) await submitRoomLock(true)
    } else { uiStore.showToast(resData?.message || 'Không thể khóa phòng.', 'error') }
  }
}

async function toggleHousekeepingFlag(room, flag) {
  if (!canChangeRoomStatus.value) {
    uiStore.showToast('User không có quyền đổi trạng thái phòng tại module này.', 'warning')
    return
  }

  const labels = {
    is_housekeeping_service: 'Dịch vụ dọn phòng',
    is_priority_cleaning: 'Phòng ưu tiên dọn',
    is_do_not_disturb: 'Phòng không làm phiền',
  }
  const enabled = !Boolean(room?.[flag])
  const label = labels[flag]
  if (!room || !label) return

  closeContextMenu()
  const confirmed = await uiStore.confirm({
    title: enabled ? 'Bật chỉ báo buồng phòng' : 'Tắt chỉ báo buồng phòng',
    message: `${enabled ? 'Bật' : 'Tắt'} “${label}” cho phòng ${room.room_number}?`,
    confirmText: t('roomMap.filterTitle') === 'Filters' ? 'Agree' : 'Đồng ý',
    cancelText: t('roomMap.filterTitle') === 'Filters' ? 'Cancel' : 'Hủy bỏ',
  })

  if (!confirmed) return

  try {
    await roomStore.updateRoomHousekeepingFlags(room.id, { [flag]: enabled }, moduleContext.value)
    uiStore.showToast(`${enabled ? 'Đã bật' : 'Đã tắt'} ${label} cho phòng ${room.room_number}.`, 'success')
  } catch (err) {
    uiStore.showToast(err.response?.data?.message || 'Không thể cập nhật chỉ báo buồng phòng.', 'error')
  }
}

async function changeRoomStatus(room, roomStatusCode) {
  if (!canChangeRoomStatus.value) {
    uiStore.showToast('User không có quyền đổi trạng thái phòng tại module này.', 'warning')
    return
  }

  if (!room || roomStatusCode === room.room_status_code) return

  // Lấy tên tình trạng để hiển thị confirm
  const labelMap = {
    'vacant_ready': 'Sẵn sàng',
    'vacant_dirty': 'Phòng bẩn',
    'vacant_clean': 'Phòng sạch',
    'ooo': 'Phòng OOO',
    'oos': 'Phòng OOS',
    'turndown': 'Lau dọn',
    'housekeeping': 'Dịch vụ dọn phòng',
    'dnd': 'Không làm phiền',
    'vacant_priority': 'Phòng ưu tiên',
    'occupied_dirty': 'Chiếm dụng bẩn',
    'occupied_clean': 'Chiếm dụng sạch',
    'occupied_ooo': 'Chiếm dụng OOO',
  }
  const statusLabel = labelMap[roomStatusCode] || roomStatusCode

  // Đóng context menu TRƯỚC khi hiện confirm
  closeContextMenu()

  if (roomStatusCode === 'ooo' || roomStatusCode === 'oos') {
    openRoomLockModal(room, roomStatusCode === 'oos' ? 'OOS' : 'OOO' )
    return
    }

  const confirmed = await uiStore.confirm({
    title: t('roomMap.changeStatusTitle'),
    message: t('roomMap.changeStatusConfirm', { room: room.room_number, status: statusLabel }),
    confirmText: t('roomMap.filterTitle') === 'Filters' ? 'Agree' : 'Đồng ý',
    cancelText: t('roomMap.filterTitle') === 'Filters' ? 'Cancel' : 'Hủy bỏ'
  })

  if (confirmed) {
    try {
      await roomStore.updateRoomStatus(room.id, roomStatusCode, moduleContext.value)
      uiStore.showToast(t('roomMap.changeStatusSuccess', { room: room.room_number, status: statusLabel }), 'success')
    } catch (err) {
      uiStore.showToast(err.response?.data?.message || t('roomMap.changeStatusError'), 'error')
    }
  }
}

let roomMapSyncTimer = null
let roomMapBc = null
let roomMapKeyboardAttached = false
let roomMapInstanceActive = false
let roomMapReady = false
let roomMapSyncActive = false
let roomMapWasDeactivated = false

function syncRoomMapShortcutListener() {
  const shouldAttach = roomMapInstanceActive && currentTab.value === 'room-map'

  if (shouldAttach && !roomMapKeyboardAttached) {
    window.addEventListener('keydown', handleRoomMapShortcut)
    roomMapKeyboardAttached = true
  } else if (!shouldAttach && roomMapKeyboardAttached) {
    window.removeEventListener('keydown', handleRoomMapShortcut)
    roomMapKeyboardAttached = false
  }
}

async function refreshRoomMapSnapshot() {
  if (currentTab.value !== 'room-map') return
  const date = rawDate.value
  await Promise.allSettled([
    roomStore.fetchRooms({ date, silent: true }),
    roomStore.fetchStats(date),
    ...(showStatsModal.value ? [fetchPopupStats(date)] : []),
  ])
}

async function fetchPopupStats(date = rawDate.value) {
  const request = ++popupStatsRequest
  popupStatsError.value = false
  try {
    const response = await http.get('/rooms/stats', { params: { date, view: 'room_map_popup', _ts: Date.now() } })
    if (request !== popupStatsRequest || !showStatsModal.value || date !== rawDate.value) return
    const stats = response.data?.data
    if (!Array.isArray(stats?.physical_room_numbers)) {
      popupStatsError.value = true
      return
    }
    popupStats.value = stats
  } catch {
    if (request === popupStatsRequest && showStatsModal.value && date === rawDate.value) {
      popupStatsError.value = true
    }
  }
}

async function openStatsModal() {
  popupStats.value = null
  showStatsModal.value = true
  const date = rawDate.value
  await Promise.allSettled([
    roomStore.fetchRooms({ date, silent: true }),
    fetchPopupStats(date),
  ])
}

function refreshWhenVisible() {
  if (!document.hidden) refreshRoomMapSnapshot()
}

function handleRoomMapBroadcast(event) {
  if (event?.data?.type === 'hotel-config-updated') {
    loadRoomStatusPermission()
  }
  refreshRoomMapSnapshot()
}

function startRoomMapSync() {
  if (roomMapSyncActive) return
  roomMapSyncActive = true

  if (echo) {
    echo.channel('pms-channel')
      .listen('.room.status.updated', refreshRoomMapSnapshot)
      .listen('.reservation.updated', refreshRoomMapSnapshot)
  }

  if (typeof BroadcastChannel !== 'undefined' && !roomMapBc) {
    roomMapBc = new BroadcastChannel('pms-room-updates')
    roomMapBc.addEventListener('message', handleRoomMapBroadcast)
  }

  window.addEventListener('hotel-config-updated', loadRoomStatusPermission)
  document.addEventListener('visibilitychange', refreshWhenVisible)
  // Tab trình duyệt đang ẩn thì không tải lại định kỳ; hiện lại là refreshWhenVisible tải ngay.
  roomMapSyncTimer = window.setInterval(() => { if (!document.hidden) refreshRoomMapSnapshot() }, 15000)
}

function stopRoomMapSync() {
  if (!roomMapSyncActive) return
  roomMapSyncActive = false

  if (roomMapSyncTimer) {
    window.clearInterval(roomMapSyncTimer)
    roomMapSyncTimer = null
  }
  document.removeEventListener('visibilitychange', refreshWhenVisible)
  window.removeEventListener('hotel-config-updated', loadRoomStatusPermission)

  if (roomMapBc) {
    roomMapBc.removeEventListener('message', handleRoomMapBroadcast)
    roomMapBc.close()
    roomMapBc = null
  }

  if (echo) {
    echo.channel('pms-channel').stopListening('.room.status.updated', refreshRoomMapSnapshot)
    echo.channel('pms-channel').stopListening('.reservation.updated', refreshRoomMapSnapshot)
  }
}

onMounted(async () => {
  roomMapInstanceActive = true
  syncRoomMapShortcutListener()

  // Fetch system date and set rawDate
  try {
    const dateRes = await fetchSystemDate()
    if (dateRes?.data?.success && dateRes?.data?.data?.system_date) {
      systemDate.value = dateRes.data.data.system_date
      authStore.setSystemDate(dateRes.data.data.system_date)
      rawDate.value = systemDate.value
    }
  } catch (err) {
    console.error('Lỗi khi tải ngày hệ thống cho sơ đồ phòng:', err)
  }

  // Fetch hotel settings (thông số cấu hình: RoomMap_ColorRoomNumberByRoomClass,...)
  try {
    const settingsRes = await fetchHotelSettings()
    hotelSettings.value = settingsRes?.data?.data || settingsRes?.data || {}
  } catch (err) {
    console.error('Lỗi khi tải cấu hình khách sạn:', err)
  }

  // Khôi phục kích thước và tỉ lệ hiển thị sơ đồ phòng đã cài sẵn của user
  loadPersistedSettings()

  // Room Plan tự tải dữ liệu cần thiết; tránh gọi trùng /rooms và /rooms/stats từ component cha.
  if (currentTab.value !== 'room-plan') {
    await Promise.all([
      roomStore.fetchRooms({ date: rawDate.value }),
      roomStore.fetchStats(rawDate.value)
    ])
  }
  isLoaded.value = true
  isInitialLoad.value = false
  roomMapReady = true

  window.addEventListener('click', closeContextMenu)
  syncRoomMapShortcutListener()
  window.addEventListener('click', handleClickOutsideSettings)

  calculateScale()
  window.addEventListener('resize', calculateScale)
  window.addEventListener('resize', closeTooltipOnViewportChange)
  window.addEventListener('scroll', closeTooltipOnViewportChange, true)

  if (roomMapInstanceActive) startRoomMapSync()
})

onActivated(() => {
  roomMapInstanceActive = true
  syncRoomMapShortcutListener()
  startRoomMapSync()
  if (roomMapWasDeactivated && roomMapReady) {
    refreshRoomMapSnapshot()
  }
  roomMapWasDeactivated = false
})

onBeforeUnmount(() => {
  roomMapInstanceActive = false
  syncRoomMapShortcutListener()
  window.removeEventListener('click', closeContextMenu)
  window.removeEventListener('click', handleClickOutsideSettings)
  window.removeEventListener('resize', calculateScale)
  window.removeEventListener('resize', closeTooltipOnViewportChange)
  window.removeEventListener('scroll', closeTooltipOnViewportChange, true)
  stopRoomMapSync()
})

onDeactivated(() => {
  roomMapInstanceActive = false
  roomMapWasDeactivated = true
  syncRoomMapShortcutListener()
  stopRoomMapSync()
  if (tooltipTimeout) {
    clearTimeout(tooltipTimeout)
    tooltipTimeout = null
  }
  hoverTooltip.value.show = false
  tooltipTargetElement = null
  closeContextMenu()
})

watch(currentTab, () => {
  syncRoomMapShortcutListener()
  // Dòng 558 (note 01/12): đổi sang màn khác (tab) thì tắt bảng thông tin phòng đang rê chuột
  hideRoomTooltipNow()
})

watch(() => contextMenu.value.show, (newVal) => {
  if (newVal) {
    window.addEventListener('scroll', closeContextMenu, { passive: true })
  } else {
    window.removeEventListener('scroll', closeContextMenu)
  }
})

const uniqueRoomTypes = computed(() => {
  const types = new Set(roomStore.rooms.map(r => r.room_type || r.room_class?.code).filter(Boolean))
  return [...types].sort()
})

const uniqueFloors = computed(() => {
  const floors = new Set(roomStore.rooms.map(r => r.floor).filter(Boolean))
  return [...floors].sort((a, b) => a - b)
})

const uniqueRegistrationStatuses = computed(() => [...new Set(roomStore.rooms.map(room => room.registration_status).filter(Boolean))].sort())
</script>

<template>
  <CheckoutPage v-if="currentTab === 'checkout'" />
  <div v-else class="h-full w-full">
    <div class="flex h-full w-full overflow-hidden bg-white">
      <!-- Main Content Area Wrapper -->
      <div class="flex-1 flex flex-col min-h-0 min-w-0 bg-white" :style="{ zoom: scaleFactor }">

        <!-- TOP HORIZONTAL METRICS BAR (Only displayed for Room Map tab) -->
        <div v-if="currentTab === 'room-map'"
          class="relative bg-white border-b border-slate-200 px-3 xl:px-5 py-1 xl:py-1.5 compact-low-h-metrics shrink-0 flex items-center justify-between gap-2.5 xl:gap-3.5 select-none">
          <div class="flex min-w-0 flex-1 items-center gap-2 xl:gap-2.5 overflow-x-auto px-1 py-0.5 scrollbar-thin">
            <!-- Date card -->
            <button @click="handleCurrentClick"
              class="bg-white border hover:border-slate-300 rounded-lg px-3 py-1.5 flex items-center gap-2.5 shadow-xs shrink-0 cursor-pointer text-left transition-all hover:shadow-md hover:-translate-y-0.5 transform-gpu border-slate-200/80">
              <div
                class="w-7 h-7 rounded-md bg-indigo-50 border border-indigo-100 flex items-center justify-center text-indigo-500 shrink-0">
                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                  <rect x="3" y="6" width="18" height="15" rx="2" fill="#F8FAFC" stroke="#6366F1" stroke-width="2" />
                  <path d="M3 6C3 4.89543 3.89543 4 5 4H19C20.1046 4 21 4.89543 21 6V9H3V6Z" fill="#EE4444" />
                  <path d="M8 2V5" stroke="#475569" stroke-width="2" stroke-linecap="round" />
                  <path d="M16 2V5" stroke="#475569" stroke-width="2" stroke-linecap="round" />
                  <circle cx="7" cy="13" r="1" fill="#6366F1" />
                  <circle cx="12" cy="13" r="1" fill="#6366F1" />
                  <circle cx="17" cy="13" r="1" fill="#6366F1" />
                  <circle cx="7" cy="17" r="1" fill="#6366F1" />
                  <circle cx="12" cy="17" r="1" fill="#6366F1" />
                  <circle cx="17" cy="17" r="1" fill="#6366F1" />
                </svg>
              </div>
              <div class="flex flex-col">
                <span class="text-[12px] leading-tight" :class="TEXT_THEME.statsValue">{{ selectedDate }}</span>
                <span v-if="isFutureView" class="text-[9.5px] uppercase mt-0.5 text-amber-600 font-semibold">Tương lai</span>
                <span v-else class="text-[9.5px] uppercase mt-0.5" :class="TEXT_THEME.statsLabel">{{ t('roomMap.current')
                  }}</span>
              </div>
            </button>

            <!-- Xem room map tương lai: mặc định ngày hệ thống + 1, chỉ xem -->
            <div class="flex items-center gap-2 shrink-0 rounded-lg border bg-white px-2.5 py-1.5 shadow-xs"
              :class="isFuture ? 'border-amber-300 bg-amber-50/60' : 'border-slate-200/80'">
              <label class="flex items-center gap-1.5 cursor-pointer select-none text-xs font-semibold text-[#000000D9]">
                <button type="button" role="switch" :aria-checked="isFuture" title="Xem room map tương lai"
                  class="relative inline-flex h-5 w-9 shrink-0 items-center rounded-full border-none cursor-pointer transition-colors"
                  :class="isFuture ? 'bg-amber-500' : 'bg-slate-300'" @click="isFuture = !isFuture">
                  <span class="inline-block h-3.5 w-3.5 transform rounded-full bg-white shadow-sm transition-transform"
                    :class="isFuture ? 'translate-x-[18px]' : 'translate-x-1'"></span>
                </button>
                Tương lai
              </label>
              <SingleDatePicker v-if="isFuture" v-model="rawDate" :min-date="futureMinDate" :start-date="rawDate"
                placeholder="dd/mm/yyyy" four-digit-year input-class="h-7 w-[118px] bg-white border-slate-200" />
            </div>

            <!-- Đã đến card -->
            <button @click="handleMetricClick('arrival')"
              class="min-w-[112px] bg-white border hover:border-slate-300 rounded-lg px-3 py-1.5 flex items-center gap-2.5 shadow-xs shrink-0 cursor-pointer text-left transition-all hover:shadow-md hover:-translate-y-0.5 transform-gpu"
              :class="activeFilter === 'arrival' ? 'ring-2 ring-inset ring-[#97d5ff] border-[#97d5ff] bg-[#97d5ff]/5' : 'border-slate-200/80'">
              <div
                class="w-7 h-7 rounded-md bg-gradient-to-br from-emerald-50 to-emerald-100/60 border border-emerald-200/50 flex items-center justify-center text-emerald-600 shadow-xs shrink-0">
                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                  <path
                    d="M19 21H5C3.89543 21 3 20.1046 3 19V5C3 3.89543 3.89543 3 5 3H19C20.1046 3 21 3.89543 21 5V19C21 20.1046 20.1046 21 19 21Z"
                    fill="#F0FDF4" stroke="#22C55E" stroke-width="2" />
                  <path d="M10 17H6V7H10" stroke="#16A34A" stroke-width="2" stroke-linecap="round"
                    stroke-linejoin="round" />
                  <path d="M18 12H9" stroke="#16A34A" stroke-width="2" stroke-linecap="round" />
                  <path d="M12 9L9 12L12 15" stroke="#16A34A" stroke-width="2" stroke-linecap="round"
                    stroke-linejoin="round" />
                </svg>
              </div>
              <div class="flex flex-col">
                <span class="text-[9.5px] uppercase leading-tight whitespace-nowrap" :class="TEXT_THEME.statsLabel">{{
                  isFutureView ? 'Dự kiến đến' : t('roomMap.arrivals')
                  }}</span>
                <span class="text-[12px] mt-0.5" :class="TEXT_THEME.statsValue">{{ checkinStats }}</span>
              </div>
            </button>

            <!-- Đã đi card -->
            <button @click="handleMetricClick('departure')"
              class="min-w-[112px] bg-white border hover:border-slate-300 rounded-lg px-3 py-1.5 flex items-center gap-2.5 shadow-xs shrink-0 cursor-pointer text-left transition-all hover:shadow-md hover:-translate-y-0.5 transform-gpu"
              :class="activeFilter === 'departure' ? 'ring-2 ring-inset ring-[#97d5ff] border-[#97d5ff] bg-[#97d5ff]/5' : 'border-slate-200/80'">
              <div
                class="w-7 h-7 rounded-md bg-gradient-to-br from-rose-50 to-rose-100/60 border border-rose-200/50 flex items-center justify-center text-rose-500 shadow-xs shrink-0">
                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                  <path
                    d="M19 21H5C3.89543 21 3 20.1046 3 19V5C3 3.89543 3.89543 3 5 3H19C20.1046 3 21 3.89543 21 5V19C21 20.1046 20.1046 21 19 21Z"
                    fill="#FEF2F2" stroke="#EF4444" stroke-width="2" />
                  <path d="M6 17H10V7H6" stroke="#DC2626" stroke-width="2" stroke-linecap="round"
                    stroke-linejoin="round" />
                  <path d="M11 12H20" stroke="#DC2626" stroke-width="2" stroke-linecap="round" />
                  <path d="M17 9L20 12L17 15" stroke="#DC2626" stroke-width="2" stroke-linecap="round"
                    stroke-linejoin="round" />
                </svg>
              </div>
              <div class="flex flex-col">
                <span class="text-[9.5px] uppercase leading-tight whitespace-nowrap" :class="TEXT_THEME.statsLabel">{{
                  isFutureView ? 'Dự kiến đi' : t('roomMap.departures') }}</span>
                <span class="text-[12px] mt-0.5" :class="TEXT_THEME.statsValue">{{ checkoutStats }}</span>
              </div>
            </button>

            <!-- Đang ở card -->
            <button @click="handleMetricClick('inhouse')"
              class="min-w-[112px] bg-white border hover:border-slate-300 rounded-lg px-3 py-1.5 flex items-center gap-2.5 shadow-xs shrink-0 cursor-pointer text-left transition-all hover:shadow-md hover:-translate-y-0.5 transform-gpu"
              :class="activeFilter === 'inhouse' ? 'ring-2 ring-inset ring-[#97d5ff] border-[#97d5ff] bg-[#97d5ff]/5' : 'border-slate-200/80'">
              <div
                class="w-7 h-7 rounded-md bg-gradient-to-br from-sky-50 to-sky-100/80 border border-sky-200/50 flex items-center justify-center text-sky-600 shadow-xs shrink-0">
                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                  <path d="M2 20V5H4V14H20V5H22V20H20V17H4V20H2C2 20 2 20 2 20Z" fill="#3B82F6" />
                  <rect x="5" y="10" width="14" height="4" rx="1" fill="#93C5FD" />
                  <rect x="6" y="7" width="4" height="2.5" rx="0.5" fill="#1D4ED8" />
                  <rect x="14" y="7" width="4" height="2.5" rx="0.5" fill="#1D4ED8" />
                </svg>
              </div>
              <div class="flex flex-col">
                <span class="text-[9.5px] uppercase leading-tight whitespace-nowrap" :class="TEXT_THEME.statsLabel">{{
                  isFutureView ? 'Dự kiến ở' : t('roomMap.occupied')
                  }}</span>
                <span class="text-[12px] mt-0.5" :class="TEXT_THEME.statsValue">{{ occupiedStats }}</span>
              </div>
            </button>

            <!-- Khóa OOO card -->
            <button @click="handleMetricClick('OOO')"
              class="min-w-[112px] bg-white border hover:border-slate-300 rounded-lg px-3 py-1.5 flex items-center gap-2.5 shadow-xs shrink-0 cursor-pointer text-left transition-all hover:shadow-md hover:-translate-y-0.5 transform-gpu"
              :class="activeFilter === 'OOO' ? 'ring-2 ring-inset ring-[#97d5ff] border-[#97d5ff] bg-[#97d5ff]/5' : 'border-slate-200/80'">
              <div
                class="w-7 h-7 rounded-md bg-gradient-to-br from-amber-50 to-amber-100/60 border border-amber-200/50 flex items-center justify-center shadow-xs shrink-0">
                <RoomIcon name="ooo" class="w-4 h-4" />
              </div>
              <div class="flex flex-col">
                <span class="text-[9.5px] uppercase leading-tight whitespace-nowrap" :class="TEXT_THEME.statsLabel">{{ t('roomMap.lockOoo')
                  }}</span>
                <span class="text-[12px] mt-0.5" :class="TEXT_THEME.statsValue">{{roomStore.rooms.filter(r => r.room_status_code === 'ooo' || r.room_status_code === 'occupied_ooo' || (r.lock_type === 'OOO' && r.room_status_code !== 'housekeeping')).length }}</span>
              </div>
            </button>

            <!-- Khóa OOS card -->
            <button @click="handleMetricClick('OOS')"
              class="min-w-[112px] bg-white border hover:border-slate-300 rounded-lg px-3 py-1.5 flex items-center gap-2.5 shadow-xs shrink-0 cursor-pointer text-left transition-all hover:shadow-md hover:-translate-y-0.5 transform-gpu"
              :class="activeFilter === 'OOS' ? 'ring-2 ring-inset ring-[#97d5ff] border-[#97d5ff] bg-[#97d5ff]/5' : 'border-slate-200/80'">
              <div
                class="w-7 h-7 rounded-md bg-gradient-to-br from-emerald-50 to-emerald-100/60 border border-emerald-200/40 flex items-center justify-center text-emerald-600 shadow-xs shrink-0">
                <RoomIcon name="oos" class="w-4 h-4 text-emerald-600" />
              </div>
              <div class="flex flex-col">
                <span class="text-[9.5px] uppercase leading-tight whitespace-nowrap" :class="TEXT_THEME.statsLabel">{{ t('roomMap.lockOos')
                  }}</span>
                <span class="text-[12px] mt-0.5" :class="TEXT_THEME.statsValue">{{roomStore.rooms.filter(r => r.room_status_code === 'oos' || (r.lock_type === 'OOS' && r.room_status_code !== 'housekeeping')).length }}</span>
              </div>
            </button>

            <!-- Công suất card -->
            <button @click="openStatsModal"
              class="min-w-[112px] bg-white border hover:border-slate-300 rounded-lg px-3 py-1.5 flex items-center gap-2.5 shadow-xs shrink-0 cursor-pointer text-left transition-all hover:shadow-md hover:-translate-y-0.5 transform-gpu"
              :class="showStatsModal ? 'ring-2 ring-inset ring-[#97d5ff] border-[#97d5ff] bg-[#97d5ff]/5' : 'border-slate-200/80'">
              <div
                class="w-7 h-7 rounded-full flex items-center justify-center text-slate-800 font-extrabold text-[9.5px] shrink-0 relative">
                <svg class="absolute inset-0 w-full h-full transform -rotate-90" viewBox="0 0 36 36">
                  <path class="text-slate-100" stroke="currentColor" stroke-width="4.5" fill="none"
                    d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831" />
                  <path class="text-amber-500 transition-all duration-1000 ease-out progress-ring-path"
                    :stroke-dasharray="`${currentOccupancyRate}, 100`" stroke-width="4.5" stroke-linecap="round"
                    fill="none" stroke="currentColor"
                    d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831" />
                </svg>
                <span class="relative z-10 text-[8.5px] leading-none" :class="TEXT_THEME.statsValue">
                  {{ occupancyRateStats }}
                </span>
              </div>
              <div class="flex flex-col">
                <span class="text-[9.5px] uppercase leading-tight whitespace-nowrap" :class="TEXT_THEME.statsLabel">{{
                  t('roomMap.occupancy')
                  }}</span>
                <span class="text-[12px] mt-0.5" :class="TEXT_THEME.statsValue">{{ occupancyRateStats }}</span>
              </div>
            </button>
          </div>

          <!-- View Mode & Zoom switchers -->
          <div class="flex items-center gap-2 xl:gap-2.5 shrink-0">
            <div v-if="moduleContext === 'housekeeping' && !isGridMode && !isFutureView" class="bulk-status-container room-map-print-container relative flex items-center gap-1">
              <button
                type="button"
                class="flex h-8 w-8 items-center justify-center rounded-lg border text-white shadow-xs transition cursor-pointer"
                :class="selectedRoomIds.length && canChangeRoomStatus && !isBulkUpdating ? 'border-emerald-700 bg-emerald-600 hover:bg-emerald-700' : 'border-slate-300 bg-slate-200 text-slate-400 hover:bg-slate-300'"
                :disabled="isBulkUpdating"
                title="Cập nhật tình trạng phòng"
                @click.stop="toggleBulkStatusMenu"
              >
                <svg v-if="isBulkUpdating" class="h-4 w-4 animate-spin" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                  <circle class="opacity-25" cx="12" cy="12" r="9" stroke="currentColor" stroke-width="3" />
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8v3a5 5 0 0 0-5 5H4Z" />
                </svg>
                <svg v-else class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M20 11a8.1 8.1 0 0 0-14.8-4M4 5V2m0 3h3M4 13a8.1 8.1 0 0 0 14.8 4M20 19v3m0-3h-3" />
                </svg>
              </button>
              <div v-if="showBulkStatusMenu" class="bulk-status-menu absolute right-0 top-full z-50 mt-2 w-60 rounded-xl border border-slate-300 bg-slate-100 p-1.5 shadow-lg" @click.stop>
                <button v-for="option in bulkStatusOptions" :key="option.code" type="button" class="flex w-full items-center gap-3 rounded-lg px-2.5 py-2 text-left text-xs text-slate-700 hover:bg-white transition-colors cursor-pointer" v-feature="['ooo', 'oos'].includes(option.code) ? ['fo.room_lock.create', 'Khóa phòng'] : null" @click="applyBulkStatusFromMenu(option.code)">
                  <RoomIcon :name="option.icon" :monochrome="false" :class="option.iconClass" class="h-5 w-5" />
                  <span>{{ option.label }}</span>
                </button>
              </div>
              <button
                type="button"
                class="flex h-8 w-8 items-center justify-center rounded-lg border text-white shadow-xs transition cursor-pointer"
                :class="selectedRoomIds.length ? 'border-sky-400 bg-sky-400 hover:bg-sky-500' : 'border-slate-300 bg-slate-200 text-slate-400 hover:bg-slate-300'"
                v-feature="moduleContext === 'housekeeping' ? ['hk.assign.print_assign', 'In phiếu phân công'] : null"
                :disabled="isBulkUpdating"
                title="In Room Map"
                @click.stop="showRoomMapPrintMenu = !showRoomMapPrintMenu"
              >
                <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M6 9V4h12v5M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2-2h-2M6 14h12v6H6z" />
                </svg>
              </button>
              <div v-if="showRoomMapPrintMenu" class="absolute right-0 top-full z-50 mt-2 w-48 rounded-xl border border-slate-300 bg-white p-1.5 shadow-lg" @click.stop>
                <button type="button" class="flex h-8 w-full items-center rounded-lg px-2.5 text-left text-xs font-semibold text-slate-700 hover:bg-slate-50" @click="openRoomMapPrintPreview('attendant')">In mẫu nhân viên</button>
                <button type="button" class="flex h-8 w-full items-center rounded-lg px-2.5 text-left text-xs font-semibold text-slate-700 hover:bg-slate-50" @click="openRoomMapPrintPreview('supervisor')">In mẫu Sup</button>
              </div>
            </div>
            <!-- Xuất ảnh sơ đồ phòng đang hiển thị -->
            <button type="button" @click="exportRoomMapImage" :disabled="!isGridMode || exportingImage"
              class="h-8 w-8 flex items-center justify-center border rounded-lg cursor-pointer transition-colors bg-white border-slate-200 text-slate-500 hover:bg-slate-50 disabled:opacity-40 disabled:cursor-not-allowed"
              title="Xuất ảnh room map">
              <svg v-if="exportingImage" class="h-4 w-4 animate-spin" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                <circle class="opacity-25" cx="12" cy="12" r="9" stroke="currentColor" stroke-width="3" />
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8v3a5 5 0 0 0-5 5H4Z" />
              </svg>
              <svg v-else class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                <rect x="3" y="5" width="18" height="14" rx="2" />
                <circle cx="8.5" cy="10" r="1.5" />
                <path stroke-linecap="round" stroke-linejoin="round" d="m21 16-5-5-8 8" />
              </svg>
            </button>

            <!-- Help / Guide Trigger -->
            <HelpGuidePopover />

            <!-- Zoom Layout Controls -->
            <div
              class="flex items-center gap-1 bg-slate-50 border border-slate-200/80 rounded-lg p-0.5 select-none shrink-0 font-semibold text-[11px] text-slate-700 h-8">
              <!-- Auto Scale Toggle Button -->
              <button @click="toggleAutoScale"
                class="px-2 py-0.5 rounded-md cursor-pointer transition-all duration-200 text-[10.5px] border-none h-7 flex items-center"
                :class="autoScale ? 'bg-sky-500 text-white font-bold shadow-xs' : 'bg-transparent text-slate-500 hover:bg-slate-100'"
                title="Tự động thu phóng để vừa khít màn hình">
                Auto Fit
              </button>

              <!-- Manual Zoom Controls (Disabled if Auto Scale is enabled) -->
              <div class="flex items-center gap-0.5 pl-1 pr-0.5 h-7"
                :class="autoScale ? 'opacity-40 pointer-events-none' : ''">
                <button @click="adjustManualScale('out')"
                  class="w-5 h-5 rounded hover:bg-slate-200 flex items-center justify-center cursor-pointer font-extrabold border-none text-slate-600 active:scale-90 transition-transform"
                  title="Thu nhỏ">
                  -
                </button>
                <span class="w-8 text-center font-bold text-slate-800 text-[10px] tabular-nums">
                  {{ Math.round(scaleFactor * 100) }}%
                </span>
                <button @click="adjustManualScale('in')"
                  class="w-5 h-5 rounded hover:bg-slate-200 flex items-center justify-center cursor-pointer font-extrabold border-none text-slate-600 active:scale-90 transition-transform"
                  title="Phóng to">
                  +
                </button>
              </div>
            </div>

            <div class="flex items-center gap-1">
              <button @click="isGridMode = false" class="h-8 w-8 flex items-center justify-center border rounded-lg cursor-pointer transition-colors"
                :class="!isGridMode ? 'bg-[#97d5ff]/20 border-[#97d5ff] text-sky-700' : 'bg-white border-slate-200 text-slate-400 hover:bg-slate-50'"
                :title="t('roomMap.listView')">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round"
                    d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" />
                </svg>
              </button>
              <button @click="isGridMode = true" class="h-8 w-8 flex items-center justify-center border rounded-lg cursor-pointer transition-colors"
                :class="isGridMode ? 'bg-[#97d5ff]/20 border-[#97d5ff] text-sky-700' : 'bg-white border-slate-200 text-slate-400 hover:bg-slate-50'"
                :title="t('roomMap.gridView')">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round"
                    d="M3.75 6A2.25 2.25 0 0 1 6 3.75h2.25A2.25 2.25 0 0 1 10.5 6v2.25a2.25 2.25 0 0 1-2.25 2.25H6a2.25 2.25 0 0 1-2.25-2.25V6ZM3.75 15.75A2.25 2.25 0 0 1 6 13.5h2.25a2.25 2.25 0 0 1 2.25 2.25V18a2.25 2.25 0 0 1-2.25 2.25H6A2.25 2.25 0 0 1 3.75 18v-2.25ZM13.5 6a2.25 2.25 0 0 1 2.25-2.25H18A2.25 2.25 0 0 1 20.25 6v2.25A2.25 2.25 0 0 1 18 10.5h-2.25a2.25 2.25 0 0 1-2.25-2.25V6ZM13.5 15.75a2.25 2.25 0 0 1 2.25-2.25H18a2.25 2.25 0 0 1 2.25 2.25V18A2.25 2.25 0 0 1 18 20.25h-2.25A2.25 2.25 0 0 1 13.5 18v-2.25Z" />
                </svg>
              </button>
              <button @click="showFilters = !showFilters" class="h-8 w-8 flex items-center justify-center border rounded-lg cursor-pointer transition-colors"
                :class="showFilters ? 'bg-[#97d5ff]/20 border-[#97d5ff] text-sky-700' : 'bg-white border-slate-200 text-slate-400 hover:bg-slate-50'"
                :title="t('roomMap.toggleFilter')">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round"
                    d="M3 4a1 1 0 0 1 1-1h16a1 1 0 0 1 1 1v2.586a1 1 0 0 1-.293.707l-6.414 6.414a1 1 0 0 0-.293.707V17l-4 4v-6.586a1 1 0 0 0-.293-.707L3.293 7.293A1 1 0 0 1 3 6.586V4z" />
                </svg>
              </button>
              <button @click="showSettings = !showSettings"
                class="h-8 w-8 flex items-center justify-center border rounded-lg cursor-pointer transition-colors settings-btn-trigger"
                :class="showSettings ? 'bg-[#97d5ff]/20 border-[#97d5ff] text-sky-700' : 'bg-white border-slate-200 text-slate-400 hover:bg-slate-50'"
                title="Cài đặt hiển thị">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round"
                    d="M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.324.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 011.37.49l1.296 2.247a1.125 1.125 0 01-.26 1.43l-1.003.828c-.293.241-.438.613-.43.992a7.723 7.723 0 010 .255c-.008.378.137.75.43.991l1.004.827c.424.35.534.954.26 1.43l-1.298 2.247a1.125 1.125 0 01-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.47 6.47 0 01-.22.128c-.331.183-.581.495-.644.869l-.213 1.281c-.09.543-.56.94-1.11.94h-2.594c-.55 0-1.019-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 01-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 01-1.369-.49l-1.297-2.247a1.125 1.125 0 01.26-1.43l1.004-.827c.292-.24.437-.613.43-.991a6.932 6.932 0 010-.255c.007-.38-.138-.751-.43-.992l-1.004-.827a1.125 1.125 0 01-.26-1.43l1.297-2.247a1.125 1.125 0 011.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.086.22-.128.332-.183.582-.495.645-.869L9.594 3.94z" />
                  <circle cx="12" cy="12" r="3" />
                </svg>
              </button>
            </div>

            <!-- Settings Dropdown Popover -->
            <div v-if="showSettings"
              class="absolute right-4 xl:right-6 top-[calc(100%+4px)] w-[350px] max-h-[calc(100vh-5.5rem)] bg-white rounded-xl shadow-2xl border border-slate-200/80 p-3 z-[50] flex flex-col font-sans select-none animate-[fadeIn_0.15s_ease-out] settings-popover-panel text-slate-800">

              <!-- Fixed Header -->
              <div class="shrink-0 flex items-center justify-between border-b border-slate-100 pb-1.5 mb-1.5">
                <h3 class="text-xs font-semibold uppercase tracking-wider text-slate-800">Cài đặt hiển thị</h3>
                <button type="button" @click="showSettings = false"
                  class="p-1 hover:bg-slate-100 rounded text-slate-400 hover:text-slate-600 bg-transparent border-none cursor-pointer flex items-center justify-center transition-colors"
                  title="Đóng (Esc)">
                  <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                  </svg>
                </button>
              </div>

              <!-- Body (Scrollable on small screens, expanded without scrollbar on large screens) -->
              <div class="settings-popover-body flex-1 min-h-0 overflow-y-auto pr-1 flex flex-col gap-2 scrollbar-thin">
                <!-- Icon Sizing section -->
                <div class="flex flex-col gap-2">
                  <span class="text-xs font-semibold uppercase text-slate-500 tracking-wider text-left">Icon</span>

                  <!-- Group 1: Lock, Birthday, Honeymoon, Extra Bed -->
                  <div class="flex flex-col gap-0.5">
                    <div class="flex items-center justify-between text-slate-700">
                      <div class="flex items-center gap-2">
                        <RoomIcon name="ooo" class="w-5 h-5 text-amber-500" />
                        <RoomIcon name="birthday" class="w-5 h-5 text-pink-500" />
                        <RoomIcon name="honeymoon" class="w-5 h-5 text-red-500" />
                        <RoomIcon name="extra-bed" class="w-5 h-5 text-slate-600" />
                      </div>
                      <span class="text-xs text-slate-500 font-medium">{{ settings.iconSizes.group1 }}px</span>
                    </div>
                    <input type="range" min="12" max="50" v-model.number="settings.iconSizes.group1"
                      class="w-full h-1 rounded-lg appearance-none cursor-pointer accent-sky-500"
                      :style="{ background: 'linear-gradient(to right, #0ea5e9 0%, #0ea5e9 ' + ((settings.iconSizes.group1 - 12) / (50 - 12) * 100) + '%, #e2e8f0 ' + ((settings.iconSizes.group1 - 12) / (50 - 12) * 100) + '%, #e2e8f0 100%)' }" />
                  </div>

                  <!-- Group 2: Clean, Double check, Dirty -->
                  <div class="flex flex-col gap-0.5">
                    <div class="flex items-center justify-between text-slate-700">
                      <div class="flex items-center gap-2">
                        <RoomIcon name="clean" class="w-5 h-5 text-emerald-500" />
                        <RoomIcon name="double-check" class="w-5 h-5 text-blue-500" />
                        <RoomIcon name="dirty" class="w-5 h-5 text-amber-600" />
                      </div>
                      <span class="text-xs text-slate-500 font-medium">{{ settings.iconSizes.group2 }}px</span>
                    </div>
                    <input type="range" min="12" max="50" v-model.number="settings.iconSizes.group2"
                      class="w-full h-1 rounded-lg appearance-none cursor-pointer accent-sky-500"
                      :style="{ background: 'linear-gradient(to right, #0ea5e9 0%, #0ea5e9 ' + ((settings.iconSizes.group2 - 12) / (50 - 12) * 100) + '%, #e2e8f0 ' + ((settings.iconSizes.group2 - 12) / (50 - 12) * 100) + '%, #e2e8f0 100%)' }" />
                  </div>

                  <!-- Group 3: Green status dot, Red status dot, Split dot -->
                  <div class="flex flex-col gap-0.5">
                    <div class="flex items-center justify-between">
                      <div class="flex items-center gap-2">
                        <span class="w-2.5 h-2.5 rounded-full bg-emerald-500 border border-white/20 shadow-xs"></span>
                        <span class="w-2.5 h-2.5 rounded-full bg-red-500 border border-white/20 shadow-xs"></span>
                        <span
                          class="w-2.5 h-2.5 rounded-full border border-white/20 shadow-xs bg-gradient-to-r from-emerald-500 from-50% to-red-500 to-50%"></span>
                      </div>
                      <span class="text-xs text-slate-500 font-medium">{{ settings.iconSizes.group3 }}px</span>
                    </div>
                    <input type="range" min="6" max="50" v-model.number="settings.iconSizes.group3"
                      class="w-full h-1 rounded-lg appearance-none cursor-pointer accent-sky-500"
                      :style="{ background: 'linear-gradient(to right, #0ea5e9 0%, #0ea5e9 ' + ((settings.iconSizes.group3 - 6) / (50 - 6) * 100) + '%, #e2e8f0 ' + ((settings.iconSizes.group3 - 6) / (50 - 6) * 100) + '%, #e2e8f0 100%)' }" />
                  </div>

                  <!-- Group 4: Walkin -->
                  <div class="flex flex-col gap-0.5">
                    <div class="flex items-center justify-between text-slate-700">
                      <div class="flex items-center gap-2">
                        <RoomIcon name="walkin" class="w-5 h-5 text-slate-600" />
                      </div>
                      <span class="text-xs text-slate-500 font-medium">{{ settings.iconSizes.group4 }}px</span>
                    </div>
                    <input type="range" min="12" max="50" v-model.number="settings.iconSizes.group4"
                      class="w-full h-1 rounded-lg appearance-none cursor-pointer accent-sky-500"
                      :style="{ background: 'linear-gradient(to right, #0ea5e9 0%, #0ea5e9 ' + ((settings.iconSizes.group4 - 12) / (50 - 12) * 100) + '%, #e2e8f0 ' + ((settings.iconSizes.group4 - 12) / (50 - 12) * 100) + '%, #e2e8f0 100%)' }" />
                  </div>

                  <!-- Group 5: Priority, DND -->
                  <div class="flex flex-col gap-0.5">
                    <div class="flex items-center justify-between text-slate-700">
                      <div class="flex items-center gap-2">
                        <RoomIcon name="priority" class="w-5 h-5 text-sky-500" />
                        <RoomIcon name="dnd" class="w-5 h-5 text-slate-500" />
                      </div>
                      <span class="text-xs text-slate-500 font-medium">{{ settings.iconSizes.group5 }}px</span>
                    </div>
                    <input type="range" min="12" max="50" v-model.number="settings.iconSizes.group5"
                      class="w-full h-1 rounded-lg appearance-none cursor-pointer accent-sky-500"
                      :style="{ background: 'linear-gradient(to right, #0ea5e9 0%, #0ea5e9 ' + ((settings.iconSizes.group5 - 12) / (50 - 12) * 100) + '%, #e2e8f0 ' + ((settings.iconSizes.group5 - 12) / (50 - 12) * 100) + '%, #e2e8f0 100%)' }" />
                  </div>
                </div>

                <hr class="border-slate-100" />

                <!-- Room text sizing -->
                <div class="flex flex-col gap-1.5">
                  <span class="text-xs font-semibold uppercase text-slate-500 tracking-wider text-left">Kích thước chữ</span>
                  <label class="flex items-center justify-between gap-3 text-xs font-medium text-slate-700">
                    <span class="whitespace-nowrap shrink-0 w-20 text-left">Số phòng</span>
                    <input type="range" min="10" max="24" v-model.number="settings.textSizes.roomNumber" class="flex-1 accent-sky-500" />
                    <span class="w-10 text-right text-slate-500">{{ settings.textSizes.roomNumber }}px</span>
                  </label>
                  <label class="flex items-center justify-between gap-3 text-xs font-medium text-slate-700">
                    <span class="whitespace-nowrap shrink-0 w-20 text-left">Loại phòng</span>
                    <input type="range" min="8" max="16" v-model.number="settings.textSizes.roomType" class="flex-1 accent-sky-500" />
                    <span class="w-10 text-right text-slate-500">{{ settings.textSizes.roomType }}px</span>
                  </label>
                  <label class="flex items-center justify-between gap-3 text-xs font-medium text-slate-700">
                    <span class="whitespace-nowrap shrink-0 w-20 text-left">Tên khách</span>
                    <input type="range" min="8" max="16" v-model.number="settings.textSizes.guestName" class="flex-1 accent-sky-500" />
                    <span class="w-10 text-right text-slate-500">{{ settings.textSizes.guestName }}px</span>
                  </label>
                </div>

                <hr class="border-slate-100" />

                <!-- Exact Position Toggle -->
                <div class="flex items-center justify-between">
                  <span class="text-xs font-medium text-slate-700">Vị trí chính xác</span>
                  <label class="relative inline-flex items-center cursor-pointer">
                    <input type="checkbox" v-model="settings.exactPosition" class="sr-only peer" />
                    <div
                      class="w-9 h-5 bg-slate-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-sky-500">
                    </div>
                  </label>
                </div>

                <!-- Floor Orientation Toggle -->
                <div class="flex items-center justify-between">
                  <span class="text-xs font-medium text-slate-700">Hướng của tầng</span>
                  <div
                    class="flex items-center bg-slate-100 rounded-lg p-0.5 border border-slate-200 text-xs font-medium">
                    <button type="button" @click="settings.floorOrientation = 'Ngang'"
                      class="px-2.5 py-1 rounded-md transition-all border-none cursor-pointer"
                      :class="settings.floorOrientation === 'Ngang' ? 'bg-sky-500 text-white shadow-xs' : 'text-slate-500 bg-transparent hover:bg-slate-200'">
                      Ngang
                    </button>
                    <button type="button" @click="settings.floorOrientation = 'Dọc'"
                      class="px-2.5 py-1 rounded-md transition-all border-none cursor-pointer"
                      :class="settings.floorOrientation === 'Dọc' ? 'bg-sky-500 text-white shadow-xs' : 'text-slate-500 bg-transparent hover:bg-slate-200'">
                      Dọc
                    </button>
                  </div>
                </div>

                <hr class="border-slate-100" />

                <!-- Room Width Slider -->
                <div class="flex flex-col gap-0.5 text-xs font-medium text-slate-700">
                  <div class="flex justify-between">
                    <span class="text-left">Chiều dài phòng</span>
                    <span class="text-slate-500">{{ settings.roomWidth }}px</span>
                  </div>
                  <input type="range" min="80" max="300" v-model.number="settings.roomWidth"
                    class="w-full h-1 rounded-lg appearance-none cursor-pointer accent-sky-500"
                    :style="{ background: 'linear-gradient(to right, #0ea5e9 0%, #0ea5e9 ' + ((settings.roomWidth - 80) / (300 - 80) * 100) + '%, #e2e8f0 ' + ((settings.roomWidth - 80) / (300 - 80) * 100) + '%, #e2e8f0 100%)' }" />
                </div>

                <!-- Room Height Slider -->
                <div class="flex flex-col gap-0.5 text-xs font-medium text-slate-700">
                  <div class="flex justify-between">
                    <span class="text-left">Chiều cao phòng</span>
                    <span class="text-slate-500">{{ settings.roomHeight }}px</span>
                  </div>
                  <input type="range" min="40" max="200" v-model.number="settings.roomHeight"
                    class="w-full h-1 rounded-lg appearance-none cursor-pointer accent-sky-500"
                    :style="{ background: 'linear-gradient(to right, #0ea5e9 0%, #0ea5e9 ' + ((settings.roomHeight - 40) / (200 - 40) * 100) + '%, #e2e8f0 ' + ((settings.roomHeight - 40) / (200 - 40) * 100) + '%, #e2e8f0 100%)' }" />
                </div>
              </div>

              <!-- Fixed Footer -->
              <div class="shrink-0 pt-2 mt-1.5 border-t border-slate-100 flex gap-2">
                <button type="button" @click="resetToDefaultSettings"
                  class="flex-1 h-8 bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold rounded-md text-xs transition-colors shadow-xs border border-slate-200 cursor-pointer flex items-center justify-center gap-1.5">
                  Mặc định
                </button>
                <button type="button" @click="saveSettings"
                  class="btn-pms-primary flex-1 h-8">
                  <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round"
                      d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                  </svg>
                  Lưu
                </button>
              </div>
            </div>
          </div>
        </div>

        <!-- Main Layout Body (Grid or list or subpages) -->
        <div class="flex-1 flex min-h-0 min-w-0 overflow-hidden relative">

          <!-- Global Loading Overlay -->
          <LoadingOverlay :show="!isLoaded || (currentTab === 'room-plan' && isRoomPlanLoading)" />

          <template v-if="isLoaded">
            <!-- Left/Center content container -->
            <div class="flex-1 min-w-0 overflow-hidden bg-white flex flex-col gap-4">

              <!-- Dòng 404 & R581: Lịch sử thao tác, Tìm kiếm chung, Khóa phòng, Báo cáo được giữ lại khi chuyển tab: quay lại không tải lại, giữ bộ lọc và vị trí cuộn -->
              <div v-show="keptTabComponent" class="h-full overflow-hidden">
                <KeepAlive :include="['ActivityLogTab', 'GeneralSearchPage', 'LockRoomPage', 'ReportsPage']" :max="4">
                  <component :is="keptTabComponent" v-if="keptTabComponent" :key="currentTab" />
                </KeepAlive>
              </div>

              <template v-if="!keptTabComponent">
              <!-- Tab 1: Phòng Trống AvailableRoomsPage -->
              <div v-if="currentTab === 'available'" class="h-full overflow-hidden">
                <AvailableRoomsPage />
              </div>

              <!-- Tab 2: Kế hoạch phòng RoomPlanPage -->
              <div v-else-if="currentTab === 'room-plan'" class="h-full overflow-hidden">
                <RoomPlanPage @loading="val => isRoomPlanLoading = val" @edit-booking="handleEditBookingFromPlan" />
              </div>

              <!-- Tab 3: D.S Công Việc ShiftWorkPage -->
              <div v-else-if="currentTab === 'shift-work'" class="h-full overflow-hidden">
                <ShiftWorkPage @edit-booking="handleEditBookingFromPlan" />
              </div>

              <!-- Tab 4: Công Ty CompanySettingsPage -->
              <div v-else-if="currentTab === 'company'" class="h-full overflow-hidden">
                <CompanySettingsPage />
              </div>

              <!-- Tab 6: Quản Lý Đồ Thất Lạc LostAndFound -->
              <div v-else-if="currentTab === 'lost-found'" class="h-full overflow-hidden">
                <LostAndFound />
              </div>

              <!-- Quản lý phòng: Thống kê phòng / Doanh thu -->
              <div v-else-if="currentTab === 'manage-rooms'" class="h-full overflow-hidden">
                <RoomManagementPage />
              </div>

              <!-- Tab 7: Tạo Đăng Ký CreateRegistrationPage -->
              <div v-else-if="currentTab === 'create-res'" class="h-full overflow-hidden">
                <CreateRegistrationPage ref="createRegRef" />
              </div>

              <!-- Tab Checkin: Nhận phòng (Đến / Đã đến) -->
              <div v-else-if="currentTab === 'checkin'" class="h-full overflow-hidden">
                <CheckInPage :initial-date="rawDate" :current-module="moduleContext" />
              </div>

              <!-- Tab Khai báo lưu trú ResidenceDeclarationPage -->
              <div v-else-if="currentTab === 'residence-declaration' || currentTab === 'customers'"
                class="h-full overflow-y-auto">
                <ResidenceDeclarationPage />
              </div>

              <!-- Tab In phiếu ăn sáng BreakfastPage -->
              <div v-else-if="currentTab === 'print-breakfast' || currentTab === 'breakfast'"
                class="h-full overflow-y-auto">
                <BreakfastPage />
              </div>

              <!-- Tab 8: ALLOTMENT Tab -->
              <div v-else-if="currentTab === 'allotment'"
                class="bg-white rounded-xl shadow-xs border border-slate-200 p-5 flex flex-col gap-5 text-slate-800">
                <div class="flex justify-between items-center pb-4 border-b border-slate-100">
                  <div>
                    <h2 class="text-base font-black tracking-wide uppercase text-slate-800">{{
                      t('roomMap.allotmentConfigTitle') }}</h2>
                    <p class="text-xs text-slate-400 font-bold mt-1">{{ t('roomMap.allotmentConfigDesc') }}</p>
                  </div>
                  <button @click="showDevelopmentToast(t('roomMap.createNewAllotment'))"
                    class="px-3.5 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-xs font-black shadow-sm transition-all border-none cursor-pointer">
                    {{ t('roomMap.createNewAllotment') }}
                  </button>
                </div>

                <table class="w-full text-left border-collapse text-xs">
                  <thead>
                    <tr class="bg-slate-50 border-b border-slate-200 text-slate-600 font-bold select-none h-9">
                      <th class="p-2.5 text-center align-middle border-r border-slate-200 border">{{ t('roomMap.partnerOta') }}</th>
                      <th class="p-2.5 text-center align-middle border-r border-slate-200 border">{{ t('roomMap.allotmentRoomType') }}</th>
                      <th class="p-2.5 text-center align-middle border-r border-slate-200 border">{{ t('roomMap.allotmentQty') }}</th>
                      <th class="p-2.5 text-center align-middle border-r border-slate-200 border">{{ t('roomMap.allotmentSold') }}</th>
                      <th class="p-2.5 text-center align-middle border-r border-slate-200 border">{{ t('roomMap.allotmentRemaining') }}</th>
                      <th class="p-2.5 text-center align-middle border-r border-slate-200 border">{{ t('roomMap.allotmentStatus') }}</th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-slate-100 font-bold text-slate-700">
                    <tr v-for="item in [
                      { partner: 'Agoda.com', type: 'Deluxe Double', allocated: 10, sold: 6, status: 'Đang mở' },
                      { partner: 'Booking.com', type: 'Executive Suite', allocated: 5, sold: 3, status: 'Đang mở' },
                      { partner: 'Travel Concierge', type: 'Standard Twin', allocated: 8, sold: 8, status: 'Đã hết' },
                      { partner: 'Trip.com', type: 'Standard Double', allocated: 6, sold: 1, status: 'Đang mở' }
                    ]" :key="item.partner" class="hover:bg-slate-50 h-10">
                      <td class="p-2.5 text-slate-900 font-black border-slate-200">{{ item.partner }}</td>
                      <td class="p-2.5 border-slate-200">{{ item.type }}</td>
                      <td class="p-2.5 text-center text-slate-900 border-slate-200">{{ item.allocated }} {{
                        t('roomMap.allotmentRoomsUnit')
                        }}</td>
                      <td class="p-2.5 text-center text-sky-600 border-slate-200">{{ item.sold }}</td>
                      <td class="p-2.5 text-center text-slate-500 border-slate-200">{{ item.allocated - item.sold }}</td>
                      <td class="p-2.5 text-center border-slate-200">
                        <span class="px-2 py-0.5 rounded text-[10px] font-black border"
                          :class="item.status === 'Đang mở' ? 'bg-emerald-50 text-emerald-600 border-emerald-100' : 'bg-red-50 text-red-500 border-red-100'">
                          {{ item.status === 'Đang mở' ? t('roomMap.allotmentOpen') : t('roomMap.allotmentSoldOut') }}
                        </span>
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>

              <!-- Tab 9: CHI TIẾT ALLOTMENT Tab -->
              <div v-else-if="currentTab === 'allotment-detail'"
                class="bg-white rounded-xl shadow-xs border border-slate-200 p-5 flex flex-col gap-5 text-slate-800">
                <div class="pb-4 border-b border-slate-100">
                  <h2 class="text-base font-black tracking-wide uppercase text-slate-800">{{
                    t('roomMap.allotmentDetailTitle') }}</h2>
                  <p class="text-xs text-slate-400 font-bold mt-1">{{ t('roomMap.allotmentDetailDesc') }}</p>
                </div>

                <table class="w-full text-left border-collapse text-xs">
                  <thead>
                    <tr class="bg-slate-50 border-b border-slate-200 text-slate-600 font-bold select-none h-9">
                      <th class="p-2.5 text-center align-middle border-r border-slate-200 border">{{ t('roomMap.allotmentIdCode') }}</th>
                      <th class="p-2.5 text-center align-middle border-r border-slate-200 border">{{ t('roomMap.allotmentPartner') }}</th>
                      <th class="p-2.5 text-center align-middle border-r border-slate-200 border">{{ t('roomMap.allotmentRoomNo') }}</th>
                      <th class="p-2.5 text-center align-middle border-r border-slate-200 border">{{ t('roomMap.allotmentStartDate') }}</th>
                      <th class="p-2.5 text-center align-middle border-r border-slate-200 border">{{ t('roomMap.allotmentEndDate') }}</th>
                      <th class="p-2.5 text-center align-middle border-r border-slate-200 border">{{ t('roomMap.allotmentUnlock') }}</th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-slate-100 font-bold text-slate-700">
                    <tr v-for="item in [
                      { id: 'AL-1009', partner: 'Agoda.com', room: '202', start: '10-06-2026', end: '20-06-2026', active: true },
                      { id: 'AL-1012', partner: 'Booking.com', room: '304', start: '12-06-2026', end: '22-06-2026', active: true },
                      { id: 'AL-1015', partner: 'Travel Concierge', room: '104', start: '15-06-2026', end: '25-06-2026', active: false }
                    ]" :key="item.id" class="hover:bg-slate-50 h-10">
                      <td class="p-2.5 text-slate-900 font-black border-slate-200">{{ item.id }}</td>
                      <td class="p-2.5 text-slate-900 border-slate-200">{{ item.partner }}</td>
                      <td class="p-2.5 text-center font-black border-slate-200">{{ item.room }}</td>
                      <td class="p-2.5 text-center text-slate-500 border-slate-200">{{ item.start }}</td>
                      <td class="p-2.5 text-center text-slate-500 border-slate-200">{{ item.end }}</td>
                      <td class="p-2.5 text-center border-slate-200">
                        <span class="px-2 py-0.5 rounded text-[10px] font-black border"
                          :class="item.active ? 'bg-sky-50 text-sky-600 border-sky-100' : 'bg-slate-100 text-slate-500 border-slate-200'">
                          {{ item.active ? t('roomMap.allotmentOpen') : t('roomMap.allotmentLocked') }}
                        </span>
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>

              <!-- Tab 10: BÁO CÁO PHÂN BỔ PHÒNG ALLOTMENT -->
              <div v-else-if="currentTab === 'allotment-report'"
                class="bg-white rounded-xl shadow-xs border border-slate-200 p-5 flex flex-col gap-6 text-slate-800">
                <div class="pb-4 border-b border-slate-100">
                  <h2 class="text-base font-black tracking-wide uppercase text-slate-800">{{
                    t('roomMap.allotmentReportTitle') }}</h2>
                  <p class="text-xs text-slate-400 font-bold mt-1">{{ t('roomMap.allotmentReportDesc') }}</p>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                  <div v-for="item in [
                    { title: t('roomMap.allotmentTotalRooms'), value: '45 ' + t('roomMap.allotmentRoomsUnit'), color: 'text-blue-600', desc: t('roomMap.allotmentAllocatedMonth') },
                    { title: t('roomMap.allotmentOccupiedRooms'), value: '29 ' + t('roomMap.allotmentRoomsUnit'), color: 'text-emerald-600', desc: t('roomMap.allotmentOccupiedDesc') },
                    { title: t('roomMap.allotmentRevenueVal'), value: '38.250.000 đ', color: 'text-indigo-600', desc: t('roomMap.allotmentRevenueDesc') }
                  ]" :key="item.title" class="bg-slate-50 rounded-xl p-4 border border-slate-100">
                    <span class="text-[11px] font-black uppercase text-slate-400 tracking-wide block mb-1">{{ item.title
                      }}</span>
                    <span class="text-xl font-black block" :class="item.color">{{ item.value }}</span>
                    <span class="text-[10px] text-slate-500 block mt-1.5 font-bold">{{ item.desc }}</span>
                  </div>
                </div>

                <div class="flex flex-col gap-3.5 mt-2">
                  <span class="text-xs font-black uppercase text-slate-600 tracking-wider">{{
                    t('roomMap.allotmentChannelPerf') }}</span>
                  <div v-for="k in [
                    { name: 'Agoda.com', percent: '80%', sold: `16/20 ${t('roomMap.allotmentRoomsUnit')}` },
                    { name: 'Booking.com', percent: '60%', sold: `9/15 ${t('roomMap.allotmentRoomsUnit')}` },
                    { name: 'Travel Concierge', percent: '40%', sold: `4/10 ${t('roomMap.allotmentRoomsUnit')}` }
                  ]" :key="k.name" class="flex flex-col gap-1.5">
                    <div class="flex justify-between text-xs font-bold text-slate-700">
                      <span>{{ k.name }}</span>
                      <span>{{ k.sold }} ({{ k.percent }})</span>
                    </div>
                    <div class="w-full h-2 bg-slate-100 rounded-full overflow-hidden">
                      <div class="h-full bg-blue-500 rounded-full" :style="{ width: k.percent }"></div>
                    </div>
                  </div>
                </div>
              </div>

              <!-- Tab 11: BÁO CÁO ĐĂNG KÝ Tab -->
              <div v-else-if="currentTab === 'report-reg'"
                class="bg-white rounded-xl shadow-xs border border-slate-200 p-5 flex flex-col gap-5 text-slate-800">
                <div class="pb-4 border-b border-slate-100">
                  <h2 class="text-base font-black tracking-wide uppercase text-slate-800">{{ t('roomMap.regReportTitle')
                    }}</h2>
                  <p class="text-xs text-slate-400 font-bold mt-1">{{ t('roomMap.regReportDesc') }}</p>
                </div>

                <table class="w-full text-left border-collapse text-xs">
                  <thead>
                    <tr class="bg-slate-50 border-b border-slate-200 text-slate-600 font-bold select-none h-9">
                      <th class="p-2.5 text-center align-middle border-r border-slate-200 border">{{ t('roomMap.regIdCode') }}</th>
                      <th class="p-2.5 text-center align-middle border-r border-slate-200 border">{{ t('roomMap.regCustomer') }}</th>
                      <th class="p-2.5 text-center align-middle border-r border-slate-200 border">{{ t('roomMap.regRoomNo') }}</th>
                      <th class="p-2.5 text-center align-middle border-r border-slate-200 border">{{ t('roomMap.regCheckIn') }}</th>
                      <th class="p-2.5 text-center align-middle border-r border-slate-200 border">{{ t('roomMap.regCheckOut') }}</th>
                      <th class="p-2.5 text-center align-middle border-r border-slate-200 border">{{ t('roomMap.regStatus') }}</th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-slate-100 font-bold text-slate-700">
                    <tr v-for="item in [
                      { id: 'REG-552', guest: 'Ms. Ivanova Daria', room: '102', in: '12-06-2026', out: '16-06-2026', status: 'Hoạt động' },
                      { id: 'REG-553', guest: 'Mr. Rachid Boufarki', room: '204', in: '14-06-2026', out: '18-06-2026', status: 'Hoạt động' },
                      { id: 'REG-554', guest: 'Walkin Guest', room: '302', in: '15-06-2026', out: '16-06-2026', status: 'Hoàn thành' }
                    ]" :key="item.id" class="hover:bg-slate-50 h-10">
                      <td class="p-2.5 text-slate-900 font-black text-sm border-slate-200">{{ item.id }}</td>
                      <td class="p-2.5 text-slate-900 border-slate-200">{{ item.guest }}</td>
                      <td class="p-2.5 text-center font-black border-slate-200">{{ item.room }}</td>
                      <td class="p-2.5 text-center text-slate-500 border-slate-200">{{ item.in }}</td>
                      <td class="p-2.5 text-center text-slate-500 border-slate-200">{{ item.out }}</td>
                      <td class="p-2.5 text-center border-slate-200">
                        <span class="px-2 py-0.5 rounded text-[10px] font-black border"
                          :class="item.status === 'Hoạt động' ? 'bg-sky-50 text-sky-600 border-sky-100' : 'bg-slate-100 text-slate-500 border-slate-200'">
                          {{ item.status === 'Hoạt động' ? t('roomMap.regActive') : t('roomMap.regCompleted') }}
                        </span>
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>

              <!-- Tab 12: BÁO CÁO THỐNG KÊ Tab -->
              <div v-else-if="currentTab === 'report-stats'"
                class="bg-white rounded-xl shadow-xs border border-slate-200 p-5 flex flex-col gap-5 text-slate-800">
                <div class="pb-4 border-b border-slate-100">
                  <h2 class="text-base font-black tracking-wide uppercase text-slate-800">{{
                    t('roomMap.statReportTitle')
                    }}</h2>
                  <p class="text-xs text-slate-400 font-bold mt-1">{{ t('roomMap.statReportDesc') }}</p>
                </div>

                <div class="grid grid-cols-2 gap-4">
                  <div class="bg-slate-50 rounded-xl p-4 border border-slate-100 flex flex-col justify-center">
                    <span class="text-[10px] font-black text-slate-400 uppercase tracking-wide">{{
                      t('roomMap.statAverageOccupancy') }}</span>
                    <span class="text-3xl font-black text-blue-600 tracking-tight mt-1">72.8%</span>
                  </div>
                  <div class="bg-slate-50 rounded-xl p-4 border border-slate-100 flex flex-col justify-center">
                    <span class="text-[10px] font-black text-slate-400 uppercase tracking-wide">{{
                      t('roomMap.statAverageStay') }}</span>
                    <span class="text-3xl font-black text-emerald-600 tracking-tight mt-1">2.4 {{
                      t('roomMap.statDaysUnit') }}</span>
                  </div>
                </div>

                <table class="w-full text-left border-collapse text-xs mt-2">
                  <thead>
                    <tr class="bg-slate-50 border-b border-slate-200 text-slate-600 font-bold select-none h-9">
                      <th class="p-2.5 text-center align-middle border-r border-slate-200 border">{{ t('roomMap.statRoomCategory') }}</th>
                      <th class="p-2.5 text-center align-middle border-r border-slate-200 border">{{ t('roomMap.statTotalRooms') }}</th>
                      <th class="p-2.5 text-center align-middle border-r border-slate-200 border">{{ t('roomMap.statOccupiedRooms') }}</th>
                      <th class="p-2.5 text-center align-middle border-r border-slate-200 border">{{ t('roomMap.statRepairRooms') }}</th>
                      <th class="p-2.5 text-center align-middle border-r border-slate-200 border">{{ t('roomMap.statEfficiency') }}</th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-slate-100 font-bold text-slate-700">
                    <tr v-for="item in [
                      { name: 'Standard Double', total: 30, occ: 22, repair: 1, rate: '73.3%' },
                      { name: 'Deluxe Twin', total: 25, occ: 20, repair: 0, rate: '80.0%' },
                      { name: 'Executive Suite', total: 12, occ: 7, repair: 2, rate: '58.3%' }
                    ]" :key="item.name" class="hover:bg-slate-50 h-10">
                      <td class="p-2.5 text-slate-900 font-black border-slate-200">{{ item.name }}</td>
                      <td class="p-2.5 text-center text-slate-800 border-slate-200">{{ item.total }}</td>
                      <td class="p-2.5 text-center text-sky-600 border-slate-200">{{ item.occ }}</td>
                      <td class="p-2.5 text-center text-rose-500 border-slate-200">{{ item.repair }}</td>
                      <td class="p-2.5 text-center text-slate-900 border-slate-200">{{ item.rate }}</td>
                    </tr>
                  </tbody>
                </table>
              </div>

              <!-- Tab 13: BÁO CÁO PHÒNG Tab -->
              <div v-else-if="currentTab === 'report-rooms'"
                class="bg-white rounded-xl shadow-xs border border-slate-200 p-5 flex flex-col gap-5 text-slate-800">
                <div class="pb-4 border-b border-slate-100">
                  <h2 class="text-base font-black tracking-wide uppercase text-slate-800">{{
                    t('roomMap.roomsReportTitle')
                    }}</h2>
                  <p class="text-xs text-slate-400 font-bold mt-1">{{ t('roomMap.roomsReportDesc') }}</p>
                </div>

                <table class="w-full text-left border-collapse text-xs">
                  <thead>
                    <tr class="bg-slate-50 border-b border-slate-200 text-slate-600 font-bold select-none h-9">
                      <th class="p-2.5 text-center align-middle border-r border-slate-200 border">{{ t('roomMap.roomsReportStatus') }}</th>
                      <th class="p-2.5 text-center align-middle border-r border-slate-200 border">{{ t('roomMap.roomsReportQty') }}</th>
                      <th class="p-2.5 text-center align-middle border-r border-slate-200 border">{{ t('roomMap.roomsReportPct') }}</th>
                      <th class="p-2.5 text-center align-middle border-r border-slate-200 border">{{ t('roomMap.roomsReportNotes') }}</th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-slate-100 font-bold text-slate-700">
                    <tr v-for="item in [
                      { key: 'roomsCleanVacant', count: 42, pct: '39.3%' },
                      { key: 'roomsOccupied', count: 45, pct: '42.1%' },
                      { key: 'roomsDirtyVacant', count: 15, pct: '14.0%' },
                      { key: 'roomsMaintenance', count: 5, pct: '4.6%' }
                    ]" :key="item.key" class="hover:bg-slate-50 h-10">
                      <td class="p-2.5 text-slate-900 font-black border-slate-200">{{ t('roomMap.' + item.key) }}</td>
                      <td class="p-2.5 text-center font-black text-slate-800 border-slate-200">{{ item.count }} {{
                        t('roomMap.allotmentRoomsUnit') }}</td>
                      <td class="p-2.5 text-center text-sky-600 border-slate-200">{{ item.pct }}</td>
                      <td class="p-2.5 text-slate-500 font-medium border-slate-200">{{ t('roomMap.' + item.key + 'Desc') }}</td>
                    </tr>
                  </tbody>
                </table>
              </div>

              <!-- Tab 14: BÁO CÁO HỦY PHÒNG Tab -->
              <div v-else-if="currentTab === 'report-cancel'"
                class="bg-white rounded-xl shadow-xs border border-slate-200 p-5 flex flex-col gap-5 text-slate-800">
                <div class="pb-4 border-b border-slate-100">
                  <h2 class="text-base font-black tracking-wide uppercase text-slate-800">{{
                    t('roomMap.cancelReportTitle') }}</h2>
                  <p class="text-xs text-slate-400 font-bold mt-1">{{ t('roomMap.cancelReportDesc') }}</p>
                </div>

                <table class="w-full text-left border-collapse text-xs">
                  <thead>
                    <tr class="bg-slate-50 border-b border-slate-200 text-slate-600 font-bold select-none h-9">
                      <th class="p-2.5 text-center align-middle border-r border-slate-200 border">{{ t('roomMap.cancelIdCode') }}</th>
                      <th class="p-2.5 text-center align-middle border-r border-slate-200 border">{{ t('roomMap.cancelGuestName') }}</th>
                      <th class="p-2.5 text-center align-middle border-r border-slate-200 border">{{ t('roomMap.cancelDate') }}</th>
                      <th class="p-2.5 text-center align-middle border-r border-slate-200 border">{{ t('roomMap.cancelValue') }}</th>
                      <th class="p-2.5 text-center align-middle border-r border-slate-200 border">{{ t('roomMap.cancelReason') }}</th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-slate-100 font-bold text-slate-700">
                    <tr v-for="item in [
                      { id: 'CN-201', guest: 'Mr. David Lee', date: '08-06-2026', val: '2.500.000', reasonKey: 'cancelReason1' },
                      { id: 'CN-202', guest: 'Ms. Nguyen Kim Chi', date: '10-06-2026', val: '3.600.000', reasonKey: 'cancelReason2' },
                      { id: 'CN-203', guest: 'Mr. Park Jung Woo', date: '12-06-2026', val: '1.200.000', reasonKey: 'cancelReason3' }
                    ]" :key="item.id" class="hover:bg-slate-50 h-10">
                      <td class="p-2.5 text-rose-600 font-black text-sm border-slate-200">{{ item.id }}</td>
                      <td class="p-2.5 text-slate-900 border-slate-200">{{ item.guest }}</td>
                      <td class="p-2.5 text-center text-slate-500 border-slate-200">{{ item.date }}</td>
                      <td class="p-2.5 text-right text-slate-800 font-black border-slate-200">{{ item.val }} đ</td>
                      <td class="p-2.5 text-slate-500 font-medium truncate max-w-[300px] border-slate-200">{{ t('roomMap.' +
                        item.reasonKey) }}</td>
                    </tr>
                  </tbody>
                </table>
              </div>

              <!-- Tab 15: CHANNEL MANAGER Tab -->
              <div v-else-if="currentTab === 'channel-manager'"
                class="bg-white rounded-xl shadow-xs border border-slate-200 p-5 flex flex-col gap-5 text-slate-800">
                <div class="flex justify-between items-center pb-4 border-b border-slate-100">
                  <div>
                    <h2 class="text-base font-black tracking-wide uppercase text-slate-800">{{
                      t('roomMap.channelManagerTitle') }}</h2>
                    <p class="text-xs text-slate-400 font-bold mt-1">{{ t('roomMap.channelManagerDesc') }}</p>
                  </div>
                  <button @click="showDevelopmentToast(t('roomMap.channelManagerSyncNow'))"
                    class="px-3.5 py-2 bg-sky-600 hover:bg-sky-700 text-white rounded-lg text-xs font-black shadow-sm transition-all border-none cursor-pointer">
                    {{ t('roomMap.channelManagerSyncNow') }}
                  </button>
                </div>

                <table class="w-full text-left border-collapse text-xs">
                  <thead>
                    <tr class="bg-slate-50 border-b border-slate-200 text-slate-600 font-bold select-none h-9">
                      <th class="p-2.5 text-center align-middle border-r border-slate-200 border">{{ t('roomMap.channelManagerOtaLink') }}</th>
                      <th class="p-2.5 text-center align-middle border-r border-slate-200 border">{{ t('roomMap.channelManagerAvailRooms') }}</th>
                      <th class="p-2.5 text-center align-middle border-r border-slate-200 border">{{ t('roomMap.channelManagerSyncRates') }}</th>
                      <th class="p-2.5 text-center align-middle border-r border-slate-200 border">{{ t('roomMap.channelManagerLastSync') }}</th>
                      <th class="p-2.5 text-center align-middle border-r border-slate-200 border">{{ t('roomMap.channelManagerConnStatus') }}</th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-slate-100 font-bold text-slate-700">
                    <tr v-for="item in [
                      { channel: 'Agoda API Connection', rooms: 15, rate: '650.000 đ', timeKey: 'channelManagerMinsAgo', timeVal: 10, status: 'active' },
                      { channel: 'Booking.com XML Sync', rooms: 12, rate: '680.000 đ', timeKey: 'channelManagerMinsAgo', timeVal: 5, status: 'active' },
                      { channel: 'Expedia.com OTA link', rooms: 8, rate: '720.000 đ', timeKey: 'channelManagerHourAgo', timeVal: 1, status: 'reconnecting' }
                    ]" :key="item.channel" class="hover:bg-slate-50 h-10">
                      <td class="p-2.5 text-slate-900 font-black border-slate-200">{{ item.channel }}</td>
                      <td class="p-2.5 text-center font-black text-slate-800 border-slate-200">{{ item.rooms }} {{
                        t('roomMap.allotmentRoomsUnit') }}</td>
                      <td class="p-2.5 text-right text-emerald-600 font-black border-slate-200">{{ item.rate }}</td>
                      <td class="p-2.5 text-center text-slate-400 border-slate-200">{{ t('roomMap.' + item.timeKey, { n: item.timeVal })
                        }}
                      </td>
                      <td class="p-2.5 text-center border-slate-200">
                        <span class="px-2 py-0.5 rounded text-[10px] font-black border"
                          :class="item.status === 'active' ? 'bg-emerald-50 text-emerald-600 border-emerald-100' : 'bg-amber-50 text-amber-600 border-amber-100'">
                          {{ item.status === 'active' ? t('roomMap.regActive') : t('roomMap.channelManagerReconnecting')
                          }}
                        </span>
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>

              <!-- THE DEFAULT ROOM MAP VIEW -->
              <div v-else class="flex-1 flex flex-col gap-4 min-h-0">

                <!-- Check-in Page view when filtering by RESERVED (Đã đến) -->
                <div v-if="checkInDisplayMode" class="flex-1 flex flex-col min-h-0">
                  <CheckInPage :initial-date="rawDate" :current-module="moduleContext" :display-mode="checkInDisplayMode" />
                </div>

                <!-- Loading State -->
                <div v-else-if="roomStore.loading"
                  class="flex items-center justify-center flex-1 relative min-h-[250px]">
                  <LoadingOverlay :show="roomStore.loading" />
                </div>

                <!-- Error State -->
                <div v-else-if="roomStore.error" class="flex items-center justify-center flex-1">
                  <div class="text-center p-8 bg-white rounded-xl shadow-sm max-w-md border border-slate-200">
                    <svg class="w-12 h-12 text-red-400 mx-auto mb-3" fill="none" stroke="currentColor"
                      stroke-width="1.5" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round"
                        d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L4.082 16.5c-.77.833.192 2.5 1.732 2.5z" />
                    </svg>
                    <p class="text-slate-700 font-medium mb-2">{{ roomStore.error }}</p>
                    <button @click="roomStore.fetchRooms({ date: rawDate })"
                      class="px-4 py-2 bg-blue-500 text-white rounded-lg text-sm font-semibold hover:bg-blue-600 transition-colors cursor-pointer border-none shadow-sm">
                      Thử lại
                    </button>
                  </div>
                </div>

                <!-- Room Grid view (Lưới sơ đồ) -->
                <!-- Room Grid view (Lưới sơ đồ) -->
                <div v-else-if="isGridMode" ref="roomGridRef"
                   class="flex-1 overflow-auto pt-2.5 pr-2.5 pb-4 scrollbar-thin animate-room-grid"
                   :class="exactLayout ? 'grid gap-1.5 items-start' : (settings.floorOrientation === 'Ngang' ? 'flex flex-col gap-1' : 'flex flex-row gap-3 items-start')"
                   :style="exactLayout ? getExactRoomMapStyle() : (settings.floorOrientation === 'Dọc' ? { paddingTop: '16px', paddingLeft: '12px' } : {})">
                  <div v-for="(floor, floorIdx) in sortedFloors" :key="floor" :class="[
                    exactLayout ? 'contents' : (settings.floorOrientation === 'Ngang' ? 'flex gap-4 items-center' : 'flex flex-col gap-2'),
                    isInitialLoad ? 'floor-row-animate' : ''
                  ]" :style="isInitialLoad ? { animationDelay: `${floorIdx * 65}ms` } : {}">
                    <!-- Vertical Floor Pill shape on the left - Sticky to keep floor numbers visible -->
                    <div class="floor-pill cursor-pointer" :style="exactLayout ? getExactFloorPillStyle(floor) : getFloorPillStyle()">
                      <span :style="getFloorTitleStyle()">{{ floor }}</span>
                    </div>

                    <!-- Rooms horizontal/vertical flex container inside this floor -->
                    <div :class="exactLayout ? 'contents' : (settings.floorOrientation === 'Ngang' ? 'flex gap-1.5' : 'flex flex-col gap-1.5')">
                      <div v-for="(room, roomIdx) in roomStore.roomsByFloor[floor]" :key="room.id" class="room-card"
                        :class="[
                          isInitialLoad ? 'room-card-animate' : '',
                          (room.booking_status === 'occupied' || room.booking_status === 'checkout') ? 'occupied-room' : '',
                          lastFocusedRoom?.id === room.id ? 'room-card-selected' : '',
                          hasConnectingDoorWithNext(room, roomStore.roomsByFloor[floor], roomIdx) ? 'z-25' : ''
                      ]" :style="getRoomCardStyle(room, floorIdx, roomIdx)" @click="handleRoomClick(room)" @dblclick.stop="handleRoomDoubleClick(room)"
                       @contextmenu.prevent="handleContextMenu($event, room)" @mouseenter="showTooltip($event, room)"
                        @mousemove="showTooltip($event, room)" @mouseleave="hideTooltip">
                        <!-- Status Indicator Dot (Top Left - Check-in Today) -->
                        <div v-if="hasArrivalToday(room)" class="absolute top-2.5 left-2.5 z-10" title="Phòng đến">
                          <span class="rounded-full block border border-white/20 shadow-sm bg-emerald-500 relative"
                            :style="{ width: Math.max(8, (settings.iconSizes?.group3 ?? 10) * cardScale) + 'px', height: Math.max(8, (settings.iconSizes?.group3 ?? 10) * cardScale) + 'px' }"></span>
                        </div>

                        <!-- Status Indicator Dot (Top Right - Check-out Today: cùng hàng ngang với chấm xanh) -->
                        <div v-if="hasDepartureToday(room)"
                          class="absolute top-2.5 z-10 pointer-events-none transition-all"
                          :style="{
                            right: getTopRightSpecialIcons(room).length
                              ? (getTopRightSpecialIcons(room).length * (getTopRightSpecialIconSize() + 4) + 12) + 'px'
                              : '10px'
                          }"
                          title="Phòng đi">
                          <span class="rounded-full block border border-white/20 shadow-sm bg-red-500 relative"
                            :style="{ width: Math.max(8, (settings.iconSizes?.group3 ?? 10) * cardScale) + 'px', height: Math.max(8, (settings.iconSizes?.group3 ?? 10) * cardScale) + 'px' }"></span>
                        </div>

                        <!-- Dòng 363: Chỉ báo buồng phòng độc lập, nằm trước chấm check-out. -->
                        <div v-if="getTopRightSpecialIcons(room).length"
                          class="absolute top-2 right-2 z-10 flex items-center gap-1 text-slate-600 pointer-events-none">
                          <div v-for="iconName in getTopRightSpecialIcons(room)" :key="iconName"
                            class="flex items-center justify-center shrink-0"
                            :title="getTopRightSpecialIconTitle(iconName)"
                            :style="{
                              width: getTopRightSpecialIconSize() + 'px',
                              height: getTopRightSpecialIconSize() + 'px'
                            }">
                            <RoomIcon :name="iconName" :monochrome="false" class="w-full h-full" />
                          </div>
                        </div>

                        <!-- Connecting Door Bridge (Icon cánh cửa giữa 2 phòng thông nhau) -->
                        <div v-if="hasConnectingDoorWithNext(room, roomStore.roomsByFloor[floor], roomIdx)"
                          class="absolute z-50 pointer-events-auto flex items-center justify-center cursor-help transition-transform hover:scale-125"
                          :style="getConnectingDoorStyle(room, roomStore.roomsByFloor[floor][roomIdx + 1])"
                          :title="`Cửa thông phòng: ${room.room_number} ↔ ${roomStore.roomsByFloor[floor][roomIdx + 1]?.room_number}`"
                          @click.stop>
                          <RoomIcon name="connecting-door" class="text-black w-full h-full drop-shadow-xs" />
                        </div>

                        <!-- Fallback Badge cửa thông nhau (khi phòng đối tác không nằm liền kề trong danh sách) -->
                        <div v-else-if="isIsolatedConnectingRoom(room, roomStore.roomsByFloor[floor], roomIdx)"
                          class="absolute top-2.5 z-10 pointer-events-auto flex items-center justify-center cursor-help transition-transform hover:scale-110"
                          :class="hasArrivalToday(room) ? 'left-7' : 'left-2.5'"
                          :style="{ width: Math.max(13, Math.round(15 * cardScale)) + 'px', height: Math.max(17, Math.round(20 * cardScale)) + 'px' }"
                          :title="`Phòng thông với: ${getConnectingRoomNumber(room)}`"
                          @click.stop>
                          <RoomIcon name="connecting-door" class="text-black w-full h-full drop-shadow-xs" />
                        </div>

                        <!-- Room Content (Centered, shifted slightly up to leave safe space for bottom icons) -->
                        <div class="absolute inset-x-1 flex flex-col items-center justify-center overflow-hidden text-center pointer-events-none -translate-y-1/2"
                          :class="settings.roomHeight < 75 ? 'top-[33%]' : (settings.roomHeight < 90 || cardScale < 0.85 ? 'top-[36%]' : 'top-[42%]')"
                          :style="{
                            maxHeight: (settings.roomHeight < 80 ? 'calc(100% - 16px)' : 'calc(100% - 10px)'),
                            ...(hasBookingForRoom(room) ? { marginTop: '4px' } : {})
                          }">
                          <!-- Room Number -->
                          <div
                            class="font-bold leading-tight text-center w-full flex items-center justify-center gap-1"
                            :style="{ fontSize: Math.max(10, settings.textSizes.roomNumber * cardScale) + 'px' }">
                            <span
                              class="inline-block"
                              :class="[
                                isRoomNumberRed(room) ? 'text-red-600 font-black' : (room.booking_color ? 'text-inherit' : 'text-[#000000D9]'),
                                isArrivingTomorrow(room) ? 'border-b border-[#000000D9] pb-0 leading-[0.88]' : ''
                              ]"
                              :style="getRoomNumberStyle(room)">
                              {{ room.room_number }}
                            </span>
                          </div>

                          <!-- Room Type (e.g. SUPT) -->
                          <div class="font-bold uppercase text-center w-full leading-none text-[#000000D9]"
                            :class="settings.roomHeight < 80 ? 'mt-1' : 'mt-1.5'"
                            :style="{ fontSize: Math.max(8, settings.textSizes.roomType * cardScale) + 'px' }">
                            {{ room.room_type || room.room_class?.code }}
                          </div>

                          <!-- Guest Name (if occupied or reserved) -->
                          <div
                            v-if="room.booking_status === 'occupied' || room.booking_status === 'reserved' || room.booking_status === 'checkout'"
                            class="font-bold leading-tight text-center truncate px-2 max-w-[calc(100%-20px)] mx-auto"
                            :style="{ fontSize: Math.max(7.5, (settings.textSizes.guestName - 0.5) * cardScale) + 'px' }"
                            :class="[
                              room.booking_color ? 'text-inherit' : 'text-gray-900',
                              settings.roomHeight < 75 ? 'mt-0' : 'mt-0.5'
                            ]">
                            {{ getMockGuestName(room) }}
                          </div>
                        </div>

                        <!-- Bottom row: Icons (Absolute Positioned to allow overflow boundaries) -->
                        <!-- Bottom Left Corner: Guest Count, Birthday, Honeymoon, Extra Bed (All in single row) -->
                        <div class="absolute flex items-center gap-0.5 pointer-events-none overflow-visible shrink-0 z-10"
                          :style="{
                            left: '5px',
                            bottom: (settings.roomHeight < 75 ? '1px' : '2px')
                          }" :class="room.booking_color ? 'text-inherit opacity-85' : 'text-slate-500'">
                          <template v-if="getGuestCount(room) > 0">
                            <span class="flex items-center gap-0.5 font-bold leading-none shrink-0"
                              :style="{ fontSize: Math.max(9, 10 * cardScale) + 'px' }"
                              :class="room.booking_color ? 'text-inherit' : 'text-gray-900'">
                              <RoomIcon :name="getGuestCount(room) > 2 ? 'more-than-2-guests' : 'walkin'"
                                :class="room.booking_color ? 'text-inherit' : 'text-gray-600'"
                                :style="{ width: Math.max(10, settings.iconSizes.group4 * cardScale) + 'px', height: Math.max(10, settings.iconSizes.group4 * cardScale) + 'px' }" />
                              {{ getGuestCount(room) }}
                            </span>
                          </template>
                          <RoomIcon v-if="shouldShowBirthday(room)" name="birthday" class="text-pink-500 shrink-0"
                            :style="{ width: Math.max(10, (settings.iconSizes.group1 || 16) * cardScale * 0.9) + 'px', height: Math.max(10, (settings.iconSizes.group1 || 16) * cardScale * 0.9) + 'px' }" />
                          <RoomIcon v-if="shouldShowHoneymoon(room)" name="honeymoon" class="text-red-500 shrink-0"
                            :style="{ width: Math.max(10, (settings.iconSizes.group1 || 16) * cardScale * 0.9) + 'px', height: Math.max(10, (settings.iconSizes.group1 || 16) * cardScale * 0.9) + 'px' }" />
                          <RoomIcon v-if="hasExtraBed(room)" name="extra-bed" class="text-slate-600 shrink-0"
                            :style="{ width: Math.max(10, (settings.iconSizes.group1 || 16) * cardScale * 0.9) + 'px', height: Math.max(10, (settings.iconSizes.group1 || 16) * cardScale * 0.9) + 'px' }" />
                        </div>

                        <!-- Bottom Right Corner: Status Icon -->
                        <div v-if="getRoomStatusIconName(room)"
                          class="absolute pointer-events-none overflow-visible shrink-0 flex items-center justify-center z-10" :style="{
                            right: Math.max(7, Math.round(9 * cardScale)) + 'px',
                            bottom: Math.max(5, Math.round(7 * cardScale)) + 'px'
                          }">
                          <RoomIcon :name="getRoomStatusIconName(room)" :monochrome="false"
                            :class="getRoomStatusIconClass(room)"
                            :style="{ width: getStatusIconSize(room) + 'px', height: getStatusIconSize(room) + 'px' }" />
                        </div>
                      </div>
                    </div>
                  </div>
                </div>

                <!-- Room List Table view (Bảng danh sách) -->
                <div v-else
                  class="room-list-table-container relative bg-white rounded-xl shadow-xs border border-slate-200 overflow-x-auto overflow-y-auto flex-1 min-h-[300px] max-h-[calc(100vh-140px)] ml-1">
                  <LoadingOverlay :show="isBulkUpdating" />
                  <div class="sticky top-0 z-30 flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 bg-white px-3 h-[38px] min-h-[38px]">
                    <div class="flex items-center gap-3">
                      <label class="flex items-center gap-2 text-xs font-semibold text-slate-700">
                        <input type="checkbox" :checked="allVisibleRoomsSelected" @change="toggleSelectVisibleRooms" class="rounded border-slate-300 text-sky-500 focus:ring-sky-400" />
                        Chọn danh sách đang hiển thị ({{ displayedTableRooms.length }} phòng)
                      </label>
                      <span class="text-xs text-slate-500">Đã chọn: {{ selectedRoomIds.length }}</span>
                      <button type="button" v-if="selectedRoomIds.length" @click="clearRoomSelection" class="rounded border border-slate-300 px-2.5 py-1 text-xs text-slate-600 hover:bg-slate-50">Bỏ chọn</button>
                    </div>
                    <div v-if="hasActiveTableFilters" class="flex items-center gap-2">
                      <span class="text-xs text-amber-600 font-medium">Đang áp dụng bộ lọc cột</span>
                      <button type="button" @click="clearTableFilters" class="rounded bg-slate-100 hover:bg-slate-200 text-slate-700 px-2.5 py-1 text-xs font-medium transition-colors">
                        Xóa tất cả lọc
                      </button>
                    </div>
                  </div>
                  <table class="w-full text-left border-collapse text-xs table-fixed min-w-[2350px]">
                    <thead>
                      <tr class="bg-slate-50 border-b border-slate-200 select-none whitespace-nowrap text-slate-700 font-semibold" :class="TEXT_THEME.tableHeader">
                        <!-- 1. Checkbox / STT -->
                        <th class="p-2 border-r border-slate-200 text-center w-[55px] align-middle border">
                          <div class="flex items-center justify-center">
                            <input type="checkbox" :checked="allVisibleRoomsSelected" @change="toggleSelectVisibleRooms" class="rounded border-slate-300 text-sky-500 focus:ring-sky-400" />
                          </div>
                        </th>

                        <!-- 2. TTĐK [▾] -->
                        <th class="p-2 border-r border-slate-200 relative col-filter-container w-[90px] text-center align-middle border" title="Tình trạng đăng ký (TTĐK)">
                          <div class="flex items-center justify-between gap-1 w-full">
                            <span class="truncate" title="Tình trạng đăng ký (TTĐK)">TTĐK</span>
                            <button type="button" @click.stop="toggleColFilter('ttdk')" class="p-1 rounded hover:bg-slate-200 transition-colors" :class="isColFilterActive('ttdk') ? 'text-sky-600 font-bold' : 'text-slate-400'" title="Lọc TTĐK">
                              <svg class="w-2.5 h-2.5 fill-current" viewBox="0 0 10 10"><path d="M0 1h10L6 5.5v3.5l-2-1V5.5L0 1z"/></svg>
                            </button>
                          </div>
                          <!-- Popover -->
                          <div v-if="activeColFilter === 'ttdk'" class="col-filter-popover absolute top-full mt-1 left-0 z-50 bg-white border border-slate-200 rounded shadow-xl p-2.5 min-w-[150px] text-xs font-normal normal-case text-slate-800 text-left" @click.stop>
                            <div class="space-y-1 mb-2">
                              <label v-for="opt in ttdkOptions" :key="opt.value" class="flex items-center gap-2 py-1 px-1.5 hover:bg-slate-50 rounded cursor-pointer select-none text-slate-700">
                                <input type="checkbox" :value="opt.value" v-model="tempCheckboxFilters.ttdk" class="rounded border-slate-300 text-sky-500 focus:ring-sky-400" />
                                <span class="truncate">{{ opt.label }}</span>
                              </label>
                            </div>
                            <div class="flex items-center justify-between pt-2 border-t border-slate-100">
                              <button type="button" @click.stop="resetCheckboxFilter('ttdk')" class="text-xs text-sky-500 hover:text-sky-700 font-medium px-1 py-0.5">Reset</button>
                              <button type="button" @click.stop="applyCheckboxFilter('ttdk')" class="text-xs bg-[#7ec1e8] hover:bg-[#68b2dc] text-white font-medium px-3 py-1 rounded shadow-xs">OK</button>
                            </div>
                          </div>
                        </th>

                        <!-- 3. TT Phòng [▾] -->
                        <th class="p-2 border-r border-slate-200 relative col-filter-container w-[120px] text-center align-middle border" title="Tình trạng phòng">
                          <div class="flex items-center justify-between gap-1 w-full">
                            <span class="truncate" title="Tình trạng phòng">TT Phòng</span>
                            <button type="button" @click.stop="toggleColFilter('roomStatus')" class="p-1 rounded hover:bg-slate-200 transition-colors" :class="isColFilterActive('roomStatus') ? 'text-sky-600 font-bold' : 'text-slate-400'" title="Lọc TT Phòng">
                              <svg class="w-2.5 h-2.5 fill-current" viewBox="0 0 10 10"><path d="M0 1h10L6 5.5v3.5l-2-1V5.5L0 1z"/></svg>
                            </button>
                          </div>
                          <!-- Popover -->
                          <div v-if="activeColFilter === 'roomStatus'" class="col-filter-popover absolute top-full mt-1 left-0 z-50 bg-white border border-slate-200 rounded shadow-xl p-2.5 min-w-[150px] text-xs font-normal normal-case text-slate-800 text-left" @click.stop>
                            <div class="space-y-1 mb-2 max-h-48 overflow-y-auto pr-1">
                              <label v-for="opt in roomStatusFilterOptions" :key="opt.value" class="flex items-center gap-2 py-1 px-1.5 hover:bg-slate-50 rounded cursor-pointer select-none text-slate-700">
                                <input type="checkbox" :value="opt.value" v-model="tempCheckboxFilters.roomStatus" class="rounded border-slate-300 text-sky-500 focus:ring-sky-400" />
                                <span class="truncate">{{ opt.label }}</span>
                              </label>
                            </div>
                            <div class="flex items-center justify-between pt-2 border-t border-slate-100">
                              <button type="button" @click.stop="resetCheckboxFilter('roomStatus')" class="text-xs text-sky-500 hover:text-sky-700 font-medium px-1 py-0.5">Reset</button>
                              <button type="button" @click.stop="applyCheckboxFilter('roomStatus')" class="text-xs bg-[#7ec1e8] hover:bg-[#68b2dc] text-white font-medium px-3 py-1 rounded shadow-xs">OK</button>
                            </div>
                          </div>
                        </th>

                        <!-- 4. Tầng [▾] -->
                        <th class="p-2 border-r border-slate-200 relative col-filter-container w-[70px] text-center align-middle border" title="Tầng">
                          <div class="flex items-center justify-between gap-1 w-full">
                            <span class="truncate" title="Tầng">Tầng</span>
                            <button type="button" @click.stop="toggleColFilter('floor')" class="p-1 rounded hover:bg-slate-200 transition-colors" :class="isColFilterActive('floor') ? 'text-sky-600 font-bold' : 'text-slate-400'" title="Lọc tầng">
                              <svg class="w-2.5 h-2.5 fill-current" viewBox="0 0 10 10"><path d="M0 1h10L6 5.5v3.5l-2-1V5.5L0 1z"/></svg>
                            </button>
                          </div>
                          <!-- Popover -->
                          <div v-if="activeColFilter === 'floor'" class="col-filter-popover absolute top-full mt-1 left-0 z-50 bg-white border border-slate-200 rounded shadow-xl p-2.5 min-w-[140px] text-xs font-normal normal-case text-slate-800 text-left" @click.stop>
                            <div class="space-y-1 mb-2 max-h-48 overflow-y-auto pr-1">
                              <label v-for="opt in dynamicFloorOptions" :key="opt.value" class="flex items-center gap-2 py-1 px-1.5 hover:bg-slate-50 rounded cursor-pointer select-none text-slate-700">
                                <input type="checkbox" :value="opt.value" v-model="tempCheckboxFilters.floor" class="rounded border-slate-300 text-sky-500 focus:ring-sky-400" />
                                <span class="truncate">{{ opt.label }}</span>
                              </label>
                            </div>
                            <div class="flex items-center justify-between pt-2 border-t border-slate-100">
                              <button type="button" @click.stop="resetCheckboxFilter('floor')" class="text-xs text-sky-500 hover:text-sky-700 font-medium px-1 py-0.5">Reset</button>
                              <button type="button" @click.stop="applyCheckboxFilter('floor')" class="text-xs bg-[#7ec1e8] hover:bg-[#68b2dc] text-white font-medium px-3 py-1 rounded shadow-xs">OK</button>
                            </div>
                          </div>
                        </th>

                        <!-- 5. Phòng [🔍] -->
                        <th class="p-2 border-r border-slate-200 relative col-filter-container w-[80px] text-center align-middle border" title="Số phòng">
                          <div class="flex items-center justify-between gap-1 w-full">
                            <span class="truncate" title="Số phòng">Phòng</span>
                            <button type="button" @click.stop="toggleColFilter('roomNumber')" class="p-1 rounded hover:bg-slate-200 transition-colors" :class="isColFilterActive('roomNumber') ? 'text-sky-600 font-bold' : 'text-slate-400'" title="Tìm số phòng">
                              <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                            </button>
                          </div>
                          <!-- Search Popover -->
                          <div v-if="activeColFilter === 'roomNumber'" class="col-filter-popover absolute top-full mt-1 left-0 z-50 bg-white border border-slate-200 rounded shadow-xl p-2.5 w-[200px] text-xs font-normal normal-case text-slate-800 text-left" @click.stop>
                            <input type="text" v-model="tempSearchFilters.roomNumber" placeholder="Tìm số phòng..." @keyup.enter="applySearchFilter('roomNumber')" class="w-full px-2.5 py-1.5 text-xs border border-sky-400 rounded focus:outline-none focus:ring-1 focus:ring-sky-400 placeholder:text-slate-400" autofocus />
                            <div class="flex items-center justify-between gap-2 mt-2">
                              <button type="button" @click.stop="applySearchFilter('roomNumber')" class="flex-1 flex items-center justify-center gap-1 text-xs bg-[#7ec1e8] hover:bg-[#68b2dc] text-white font-medium py-1 px-2 rounded shadow-xs">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg> Search
                              </button>
                              <button type="button" @click.stop="resetSearchFilter('roomNumber')" class="flex-1 text-xs border border-slate-300 hover:bg-slate-50 text-slate-700 font-medium py-1 px-2 rounded">Reset</button>
                            </div>
                          </div>
                        </th>

                        <!-- 6. Loại phòng [▾] -->
                        <th class="p-2 border-r border-slate-200 relative col-filter-container w-[125px] text-center align-middle border" title="Loại phòng">
                          <div class="flex items-center justify-between gap-1 w-full">
                            <span class="truncate" title="Loại phòng">Loại Phòng</span>
                            <button type="button" @click.stop="toggleColFilter('roomType')" class="p-1 rounded hover:bg-slate-200 transition-colors" :class="isColFilterActive('roomType') ? 'text-sky-600 font-bold' : 'text-slate-400'" title="Lọc loại phòng">
                              <svg class="w-2.5 h-2.5 fill-current" viewBox="0 0 10 10"><path d="M0 1h10L6 5.5v3.5l-2-1V5.5L0 1z"/></svg>
                            </button>
                          </div>
                          <!-- Popover -->
                          <div v-if="activeColFilter === 'roomType'" class="col-filter-popover absolute top-full mt-1 left-0 z-50 bg-white border border-slate-200 rounded shadow-xl p-2.5 min-w-[160px] text-xs font-normal normal-case text-slate-800 text-left" @click.stop>
                            <div class="space-y-1 mb-2 max-h-48 overflow-y-auto pr-1">
                              <div v-if="dynamicRoomTypeOptions.length === 0" class="text-slate-400 text-[11px] py-1">Không Có Loại Phòng</div>
                              <label v-for="opt in dynamicRoomTypeOptions" :key="opt.value" class="flex items-center gap-2 py-1 px-1.5 hover:bg-slate-50 rounded cursor-pointer select-none text-slate-700">
                                <input type="checkbox" :value="opt.value" v-model="tempCheckboxFilters.roomType" class="rounded border-slate-300 text-sky-500 focus:ring-sky-400" />
                                <span class="truncate">{{ opt.label }}</span>
                              </label>
                            </div>
                            <div class="flex items-center justify-between pt-2 border-t border-slate-100">
                              <button type="button" @click.stop="resetCheckboxFilter('roomType')" class="text-xs text-sky-500 hover:text-sky-700 font-medium px-1 py-0.5">Reset</button>
                              <button type="button" @click.stop="applyCheckboxFilter('roomType')" class="text-xs bg-[#7ec1e8] hover:bg-[#68b2dc] text-white font-medium px-3 py-1 rounded shadow-xs">OK</button>
                            </div>
                          </div>
                        </th>

                        <!-- 7. Dạng phòng [▾] -->
                        <th class="p-2 border-r border-slate-200 relative col-filter-container w-[125px] text-center align-middle border" title="Dạng phòng">
                          <div class="flex items-center justify-between gap-1 w-full">
                            <span class="truncate" title="Dạng phòng">Dạng Phòng</span>
                            <button type="button" @click.stop="toggleColFilter('roomShape')" class="p-1 rounded hover:bg-slate-200 transition-colors" :class="isColFilterActive('roomShape') ? 'text-sky-600 font-bold' : 'text-slate-400'" title="Lọc dạng phòng">
                              <svg class="w-2.5 h-2.5 fill-current" viewBox="0 0 10 10"><path d="M0 1h10L6 5.5v3.5l-2-1V5.5L0 1z"/></svg>
                            </button>
                          </div>
                          <!-- Popover -->
                          <div v-if="activeColFilter === 'roomShape'" class="col-filter-popover absolute top-full mt-1 left-0 z-50 bg-white border border-slate-200 rounded shadow-xl p-2.5 min-w-[150px] text-xs font-normal normal-case text-slate-800 text-left" @click.stop>
                            <div class="space-y-1 mb-2 max-h-48 overflow-y-auto pr-1">
                              <div v-if="dynamicRoomShapeOptions.length === 0" class="text-slate-400 text-[11px] py-1">Không Có Dạng Phòng</div>
                              <label v-for="opt in dynamicRoomShapeOptions" :key="opt.value" class="flex items-center gap-2 py-1 px-1.5 hover:bg-slate-50 rounded cursor-pointer select-none text-slate-700">
                                <input type="checkbox" :value="opt.value" v-model="tempCheckboxFilters.roomShape" class="rounded border-slate-300 text-sky-500 focus:ring-sky-400" />
                                <span class="truncate">{{ opt.label }}</span>
                              </label>
                            </div>
                            <div class="flex items-center justify-between pt-2 border-t border-slate-100">
                              <button type="button" @click.stop="resetCheckboxFilter('roomShape')" class="text-xs text-sky-500 hover:text-sky-700 font-medium px-1 py-0.5">Reset</button>
                              <button type="button" @click.stop="applyCheckboxFilter('roomShape')" class="text-xs bg-[#7ec1e8] hover:bg-[#68b2dc] text-white font-medium px-3 py-1 rounded shadow-xs">OK</button>
                            </div>
                          </div>
                        </th>

                        <!-- 8. Tên khách [🔍] -->
                        <th class="p-2 border-r border-slate-200 relative col-filter-container w-[180px] text-center align-middle border" title="Tên khách">
                          <div class="flex items-center justify-between gap-1 w-full">
                            <span class="truncate" title="Tên khách">Tên Khách</span>
                            <button type="button" @click.stop="toggleColFilter('guestName')" class="p-1 rounded hover:bg-slate-200 transition-colors" :class="isColFilterActive('guestName') ? 'text-sky-600 font-bold' : 'text-slate-400'" title="Tìm tên khách">
                              <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                            </button>
                          </div>
                          <!-- Search Popover -->
                          <div v-if="activeColFilter === 'guestName'" class="col-filter-popover absolute top-full mt-1 left-0 z-50 bg-white border border-slate-200 rounded shadow-xl p-2.5 w-[210px] text-xs font-normal normal-case text-slate-800 text-left" @click.stop>
                            <input type="text" v-model="tempSearchFilters.guestName" placeholder="Search guest name" @keyup.enter="applySearchFilter('guestName')" class="w-full px-2.5 py-1.5 text-xs border border-sky-400 rounded focus:outline-none focus:ring-1 focus:ring-sky-400 placeholder:text-slate-400" autofocus />
                            <div class="flex items-center justify-between gap-2 mt-2">
                              <button type="button" @click.stop="applySearchFilter('guestName')" class="flex-1 flex items-center justify-center gap-1 text-xs bg-[#7ec1e8] hover:bg-[#68b2dc] text-white font-medium py-1 px-2 rounded shadow-xs">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg> Search
                              </button>
                              <button type="button" @click.stop="resetSearchFilter('guestName')" class="flex-1 text-xs border border-slate-300 hover:bg-slate-50 text-slate-700 font-medium py-1 px-2 rounded">Reset</button>
                            </div>
                          </div>
                        </th>

                        <!-- 9. Mã ĐK [▾] -->
                        <th class="p-2 border-r border-slate-200 relative col-filter-container w-[90px] text-center align-middle border" title="Mã đăng ký (Mã ĐK)">
                          <div class="flex items-center justify-between gap-1 w-full">
                            <span class="truncate" title="Mã đăng ký (Mã ĐK)">Mã ĐK</span>
                            <button type="button" @click.stop="toggleColFilter('regId')" class="p-1 rounded hover:bg-slate-200 transition-colors" :class="isColFilterActive('regId') ? 'text-sky-600 font-bold' : 'text-slate-400'" title="Lọc mã đăng ký">
                              <svg class="w-2.5 h-2.5 fill-current" viewBox="0 0 10 10"><path d="M0 1h10L6 5.5v3.5l-2-1V5.5L0 1z"/></svg>
                            </button>
                          </div>
                          <!-- Search Popover -->
                          <div v-if="activeColFilter === 'regId'" class="col-filter-popover absolute top-full mt-1 left-0 z-50 bg-white border border-slate-200 rounded shadow-xl p-2.5 w-[190px] text-xs font-normal normal-case text-slate-800 text-left" @click.stop>
                            <input type="text" v-model="tempSearchFilters.regId" placeholder="Tìm mã ĐK..." @keyup.enter="applySearchFilter('regId')" class="w-full px-2.5 py-1.5 text-xs border border-sky-400 rounded focus:outline-none focus:ring-1 focus:ring-sky-400 placeholder:text-slate-400" autofocus />
                            <div class="flex items-center justify-between gap-2 mt-2">
                              <button type="button" @click.stop="applySearchFilter('regId')" class="flex-1 flex items-center justify-center gap-1 text-xs bg-[#7ec1e8] hover:bg-[#68b2dc] text-white font-medium py-1 px-2 rounded shadow-xs">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg> Search
                              </button>
                              <button type="button" @click.stop="resetSearchFilter('regId')" class="flex-1 text-xs border border-slate-300 hover:bg-slate-50 text-slate-700 font-medium py-1 px-2 rounded">Reset</button>
                            </div>
                          </div>
                        </th>

                        <!-- 10. Tên đăng ký [▾] -->
                        <th class="p-2 border-r border-slate-200 relative col-filter-container w-[220px] text-center align-middle border" title="Tên đăng ký">
                          <div class="flex items-center justify-between gap-1 w-full">
                            <span class="truncate" title="Tên đăng ký">Tên Đăng Ký</span>
                            <button type="button" @click.stop="toggleColFilter('regName')" class="p-1 rounded hover:bg-slate-200 transition-colors" :class="isColFilterActive('regName') ? 'text-sky-600 font-bold' : 'text-slate-400'" title="Lọc tên đăng ký">
                              <svg class="w-2.5 h-2.5 fill-current" viewBox="0 0 10 10"><path d="M0 1h10L6 5.5v3.5l-2-1V5.5L0 1z"/></svg>
                            </button>
                          </div>
                          <!-- Search Popover -->
                          <div v-if="activeColFilter === 'regName'" class="col-filter-popover absolute top-full mt-1 left-0 z-50 bg-white border border-slate-200 rounded shadow-xl p-2.5 w-[220px] text-xs font-normal normal-case text-slate-800 text-left" @click.stop>
                            <input type="text" v-model="tempSearchFilters.regName" placeholder="Tìm tên đăng ký..." @keyup.enter="applySearchFilter('regName')" class="w-full px-2.5 py-1.5 text-xs border border-sky-400 rounded focus:outline-none focus:ring-1 focus:ring-sky-400 placeholder:text-slate-400" autofocus />
                            <div class="flex items-center justify-between gap-2 mt-2">
                              <button type="button" @click.stop="applySearchFilter('regName')" class="flex-1 flex items-center justify-center gap-1 text-xs bg-[#7ec1e8] hover:bg-[#68b2dc] text-white font-medium py-1 px-2 rounded shadow-xs">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg> Search
                              </button>
                              <button type="button" @click.stop="resetSearchFilter('regName')" class="flex-1 text-xs border border-slate-300 hover:bg-slate-50 text-slate-700 font-medium py-1 px-2 rounded">Reset</button>
                            </div>
                          </div>
                        </th>

                        <!-- 11. Ngày đến -->
                        <th class="p-2 border-r border-slate-200 relative col-filter-container w-[100px] text-center align-middle border" title="Ngày đến">
                          <div class="flex items-center justify-between gap-1 w-full">
                            <span class="truncate" title="Ngày đến">Ngày Đến</span>
                            <button type="button" @click.stop="toggleColFilter('arrivalDate')" class="p-1 rounded hover:bg-slate-200 transition-colors" :class="isColFilterActive('arrivalDate') ? 'text-sky-600 font-bold' : 'text-slate-400'" title="Lọc ngày đến">
                              <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                            </button>
                          </div>
                          <!-- Search Popover -->
                          <div v-if="activeColFilter === 'arrivalDate'" class="col-filter-popover absolute top-full mt-1 left-0 z-50 bg-white border border-slate-200 rounded shadow-xl p-2.5 w-[200px] text-xs font-normal normal-case text-slate-800 text-left" @click.stop>
                            <input type="text" v-model="tempSearchFilters.arrivalDate" placeholder="dd-mm-yyyy..." @keyup.enter="applySearchFilter('arrivalDate')" class="w-full px-2.5 py-1.5 text-xs border border-sky-400 rounded focus:outline-none focus:ring-1 focus:ring-sky-400 placeholder:text-slate-400" autofocus />
                            <div class="flex items-center justify-between gap-2 mt-2">
                              <button type="button" @click.stop="applySearchFilter('arrivalDate')" class="flex-1 flex items-center justify-center gap-1 text-xs bg-[#7ec1e8] hover:bg-[#68b2dc] text-white font-medium py-1 px-2 rounded shadow-xs">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg> Search
                              </button>
                              <button type="button" @click.stop="resetSearchFilter('arrivalDate')" class="flex-1 text-xs border border-slate-300 hover:bg-slate-50 text-slate-700 font-medium py-1 px-2 rounded">Reset</button>
                            </div>
                          </div>
                        </th>

                        <!-- 12. Ngày đi -->
                        <th class="p-2 border-r border-slate-200 relative col-filter-container w-[100px] text-center align-middle border" title="Ngày đi">
                          <div class="flex items-center justify-between gap-1 w-full">
                            <span class="truncate" title="Ngày đi">Ngày Đi</span>
                            <button type="button" @click.stop="toggleColFilter('departureDate')" class="p-1 rounded hover:bg-slate-200 transition-colors" :class="isColFilterActive('departureDate') ? 'text-sky-600 font-bold' : 'text-slate-400'" title="Lọc ngày đi">
                              <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                            </button>
                          </div>
                          <!-- Search Popover -->
                          <div v-if="activeColFilter === 'departureDate'" class="col-filter-popover absolute top-full mt-1 left-0 z-50 bg-white border border-slate-200 rounded shadow-xl p-2.5 w-[200px] text-xs font-normal normal-case text-slate-800 text-left" @click.stop>
                            <input type="text" v-model="tempSearchFilters.departureDate" placeholder="dd-mm-yyyy..." @keyup.enter="applySearchFilter('departureDate')" class="w-full px-2.5 py-1.5 text-xs border border-sky-400 rounded focus:outline-none focus:ring-1 focus:ring-sky-400 placeholder:text-slate-400" autofocus />
                            <div class="flex items-center justify-between gap-2 mt-2">
                              <button type="button" @click.stop="applySearchFilter('departureDate')" class="flex-1 flex items-center justify-center gap-1 text-xs bg-[#7ec1e8] hover:bg-[#68b2dc] text-white font-medium py-1 px-2 rounded shadow-xs">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg> Search
                              </button>
                              <button type="button" @click.stop="resetSearchFilter('departureDate')" class="flex-1 text-xs border border-slate-300 hover:bg-slate-50 text-slate-700 font-medium py-1 px-2 rounded">Reset</button>
                            </div>
                          </div>
                        </th>

                        <!-- 13. Công ty [▾] -->
                        <th class="p-2 border-r border-slate-200 relative col-filter-container w-[200px] text-center align-middle border" title="Công ty / Đại lý">
                          <div class="flex items-center justify-between gap-1 w-full">
                            <span class="truncate" title="Công ty / Đại lý">Công Ty</span>
                            <button type="button" @click.stop="toggleColFilter('company')" class="p-1 rounded hover:bg-slate-200 transition-colors" :class="isColFilterActive('company') ? 'text-sky-600 font-bold' : 'text-slate-400'" title="Lọc công ty">
                              <svg class="w-2.5 h-2.5 fill-current" viewBox="0 0 10 10"><path d="M0 1h10L6 5.5v3.5l-2-1V5.5L0 1z"/></svg>
                            </button>
                          </div>
                          <!-- Popover (aligned right) -->
                          <div v-if="activeColFilter === 'company'" class="col-filter-popover absolute top-full mt-1 right-0 z-50 bg-white border border-slate-200 rounded shadow-xl p-2.5 min-w-[220px] max-w-[300px] text-xs font-normal normal-case text-slate-800 text-left" @click.stop>
                            <div class="space-y-1 mb-2 max-h-48 overflow-y-auto pr-1">
                              <div v-if="dynamicCompanyOptions.length === 0" class="text-slate-400 text-[11px] py-1">Không Có Dữ Liệu Công Ty</div>
                              <label v-for="opt in dynamicCompanyOptions" :key="opt.value" class="flex items-center gap-2 py-1 px-1.5 hover:bg-slate-50 rounded cursor-pointer select-none text-slate-700">
                                <input type="checkbox" :value="opt.value" v-model="tempCheckboxFilters.company" class="rounded border-slate-300 text-sky-500 focus:ring-sky-400" />
                                <span class="truncate" :title="opt.label">{{ opt.label }}</span>
                              </label>
                            </div>
                            <div class="flex items-center justify-between pt-2 border-t border-slate-100">
                              <button type="button" @click.stop="resetCheckboxFilter('company')" class="text-xs text-sky-500 hover:text-sky-700 font-medium px-1 py-0.5">Reset</button>
                              <button type="button" @click.stop="applyCheckboxFilter('company')" class="text-xs bg-[#7ec1e8] hover:bg-[#68b2dc] text-white font-medium px-3 py-1 rounded shadow-xs">OK</button>
                            </div>
                          </div>
                        </th>

                        <!-- 14. Thêm giường [▾] -->
                        <th class="p-2 border-r border-slate-200 relative col-filter-container w-[125px] text-center align-middle border" title="Thêm giường (Extra bed)">
                          <div class="flex items-center justify-between gap-1 w-full">
                            <span class="truncate" title="Thêm giường (Extra bed)">Thêm Giường</span>
                            <button type="button" @click.stop="toggleColFilter('extraBed')" class="p-1 rounded hover:bg-slate-200 transition-colors" :class="isColFilterActive('extraBed') ? 'text-sky-600 font-bold' : 'text-slate-400'" title="Lọc thêm giường">
                              <svg class="w-2.5 h-2.5 fill-current" viewBox="0 0 10 10"><path d="M0 1h10L6 5.5v3.5l-2-1V5.5L0 1z"/></svg>
                            </button>
                          </div>
                          <!-- Popover -->
                          <div v-if="activeColFilter === 'extraBed'" class="col-filter-popover absolute top-full mt-1 right-0 z-50 bg-white border border-slate-200 rounded shadow-xl p-2.5 min-w-[140px] text-xs font-normal normal-case text-slate-800 text-left" @click.stop>
                            <div class="space-y-1 mb-2">
                              <label v-for="opt in yesNoOptions" :key="opt.value" class="flex items-center gap-2 py-1 px-1.5 hover:bg-slate-50 rounded cursor-pointer select-none text-slate-700">
                                <input type="checkbox" :value="opt.value" v-model="tempCheckboxFilters.extraBed" class="rounded border-slate-300 text-sky-500 focus:ring-sky-400" />
                                <span class="truncate">{{ opt.label }}</span>
                              </label>
                            </div>
                            <div class="flex items-center justify-between pt-2 border-t border-slate-100">
                              <button type="button" @click.stop="resetCheckboxFilter('extraBed')" class="text-xs text-sky-500 hover:text-sky-700 font-medium px-1 py-0.5">Reset</button>
                              <button type="button" @click.stop="applyCheckboxFilter('extraBed')" class="text-xs bg-[#7ec1e8] hover:bg-[#68b2dc] text-white font-medium px-3 py-1 rounded shadow-xs">OK</button>
                            </div>
                          </div>
                        </th>

                        <!-- 15. Yêu cầu ĐB [▾] -->
                        <th class="p-2 border-r border-slate-200 relative col-filter-container w-[145px] text-center align-middle border" title="Yêu cầu đặc biệt (YCĐB)">
                          <div class="flex items-center justify-between gap-1 w-full">
                            <span class="truncate" title="Yêu cầu đặc biệt (YCĐB)">Yêu Cầu ĐB</span>
                            <button type="button" @click.stop="toggleColFilter('specialRequests')" class="p-1 rounded hover:bg-slate-200 transition-colors" :class="isColFilterActive('specialRequests') ? 'text-sky-600 font-bold' : 'text-slate-400'" title="Lọc yêu cầu đặc biệt">
                              <svg class="w-2.5 h-2.5 fill-current" viewBox="0 0 10 10"><path d="M0 1h10L6 5.5v3.5l-2-1V5.5L0 1z"/></svg>
                            </button>
                          </div>
                          <!-- Popover -->
                          <div v-if="activeColFilter === 'specialRequests'" class="col-filter-popover absolute top-full mt-1 right-0 z-50 bg-white border border-slate-200 rounded shadow-xl p-2.5 min-w-[140px] text-xs font-normal normal-case text-slate-800 text-left" @click.stop>
                            <div class="space-y-1 mb-2">
                              <label v-for="opt in yesNoOptions" :key="opt.value" class="flex items-center gap-2 py-1 px-1.5 hover:bg-slate-50 rounded cursor-pointer select-none text-slate-700">
                                <input type="checkbox" :value="opt.value" v-model="tempCheckboxFilters.specialRequests" class="rounded border-slate-300 text-sky-500 focus:ring-sky-400" />
                                <span class="truncate">{{ opt.label }}</span>
                              </label>
                            </div>
                            <div class="flex items-center justify-between pt-2 border-t border-slate-100">
                              <button type="button" @click.stop="resetCheckboxFilter('specialRequests')" class="text-xs text-sky-500 hover:text-sky-700 font-medium px-1 py-0.5">Reset</button>
                              <button type="button" @click.stop="applyCheckboxFilter('specialRequests')" class="text-xs bg-[#7ec1e8] hover:bg-[#68b2dc] text-white font-medium px-3 py-1 rounded shadow-xs">OK</button>
                            </div>
                          </div>
                        </th>

                        <!-- 16. Nhận phòng trễ [▾] -->
                        <th class="p-2 border-r border-slate-200 relative col-filter-container w-[145px] text-center align-middle border" title="Nhận phòng trễ (Late check-in)">
                          <div class="flex items-center justify-between gap-1 w-full">
                            <span class="truncate" title="Nhận phòng trễ (Late check-in)">Nhận Phòng Trễ</span>
                            <button type="button" @click.stop="toggleColFilter('lateCheckin')" class="p-1 rounded hover:bg-slate-200 transition-colors" :class="isColFilterActive('lateCheckin') ? 'text-sky-600 font-bold' : 'text-slate-400'" title="Lọc nhận phòng trễ">
                              <svg class="w-2.5 h-2.5 fill-current" viewBox="0 0 10 10"><path d="M0 1h10L6 5.5v3.5l-2-1V5.5L0 1z"/></svg>
                            </button>
                          </div>
                          <!-- Popover -->
                          <div v-if="activeColFilter === 'lateCheckin'" class="col-filter-popover absolute top-full mt-1 right-0 z-50 bg-white border border-slate-200 rounded shadow-xl p-2.5 min-w-[140px] text-xs font-normal normal-case text-slate-800 text-left" @click.stop>
                            <div class="space-y-1 mb-2">
                              <label v-for="opt in yesNoOptions" :key="opt.value" class="flex items-center gap-2 py-1 px-1.5 hover:bg-slate-50 rounded cursor-pointer select-none text-slate-700">
                                <input type="checkbox" :value="opt.value" v-model="tempCheckboxFilters.lateCheckin" class="rounded border-slate-300 text-sky-500 focus:ring-sky-400" />
                                <span class="truncate">{{ opt.label }}</span>
                              </label>
                            </div>
                            <div class="flex items-center justify-between pt-2 border-t border-slate-100">
                              <button type="button" @click.stop="resetCheckboxFilter('lateCheckin')" class="text-xs text-sky-500 hover:text-sky-700 font-medium px-1 py-0.5">Reset</button>
                              <button type="button" @click.stop="applyCheckboxFilter('lateCheckin')" class="text-xs bg-[#7ec1e8] hover:bg-[#68b2dc] text-white font-medium px-3 py-1 rounded shadow-xs">OK</button>
                            </div>
                          </div>
                        </th>

                        <!-- 17. Chuyển phòng kế hoạch [▾] -->
                        <th class="p-2 relative col-filter-container w-[190px] text-center align-middle border-r border-slate-200 border" title="Chuyển phòng kế hoạch">
                          <div class="flex items-center justify-between gap-1 w-full">
                            <span class="truncate" title="Chuyển phòng kế hoạch">Chuyển Phòng Kế Hoạch</span>
                            <button type="button" @click.stop="toggleColFilter('planMove')" class="p-1 rounded hover:bg-slate-200 transition-colors" :class="isColFilterActive('planMove') ? 'text-sky-600 font-bold' : 'text-slate-400'" title="Lọc chuyển phòng">
                              <svg class="w-2.5 h-2.5 fill-current" viewBox="0 0 10 10"><path d="M0 1h10L6 5.5v3.5l-2-1V5.5L0 1z"/></svg>
                            </button>
                          </div>
                          <!-- Popover -->
                          <div v-if="activeColFilter === 'planMove'" class="col-filter-popover absolute top-full mt-1 right-0 z-50 bg-white border border-slate-200 rounded shadow-xl p-2.5 min-w-[140px] text-xs font-normal normal-case text-slate-800 text-left" @click.stop>
                            <div class="space-y-1 mb-2">
                              <label v-for="opt in yesNoOptions" :key="opt.value" class="flex items-center gap-2 py-1 px-1.5 hover:bg-slate-50 rounded cursor-pointer select-none text-slate-700">
                                <input type="checkbox" :value="opt.value" v-model="tempCheckboxFilters.planMove" class="rounded border-slate-300 text-sky-500 focus:ring-sky-400" />
                                <span class="truncate">{{ opt.label }}</span>
                              </label>
                            </div>
                            <div class="flex items-center justify-between pt-2 border-t border-slate-100">
                              <button type="button" @click.stop="resetCheckboxFilter('planMove')" class="text-xs text-sky-500 hover:text-sky-700 font-medium px-1 py-0.5">Reset</button>
                              <button type="button" @click.stop="applyCheckboxFilter('planMove')" class="text-xs bg-[#7ec1e8] hover:bg-[#68b2dc] text-white font-medium px-3 py-1 rounded shadow-xs">OK</button>
                            </div>
                          </div>
                        </th>
                      </tr>
                    </thead>

                    <tbody>
                      <tr v-if="displayedTableRooms.length === 0">
                        <td colspan="17" class="text-center py-10 text-slate-400 text-xs border-slate-200">
                          Không có phòng nào khớp với điều kiện lọc
                        </td>
                      </tr>
                      <tr
                        v-for="(room, idx) in displayedTableRooms"
                        :key="`list-${room.id}`"
                        class="border-b border-slate-200 hover:brightness-95 transition-colors cursor-pointer select-none h-9 text-slate-800"
                        :class="lastFocusedRoom?.id === room.id ? 'room-row-selected' : ''"
                        :style="getListRowStyle(room)"
                        @click="handleRoomClick(room)"
                        @dblclick.stop="handleRoomDoubleClick(room)"
                        @contextmenu.prevent="handleContextMenu($event, room)"
                      >
                        <!-- 1. STT + Checkbox -->
                        <td class="p-2 border-slate-200 text-center select-none" @click.stop>
                          <div class="flex items-center justify-center gap-1.5">
                            <input type="checkbox" :checked="selectedRoomIds.includes(room.id)" @change="toggleRoomSelection(room)" class="rounded border-slate-300 text-sky-500 focus:ring-sky-400" aria-label="Chọn phòng" />
                            <span class="text-[11px] text-slate-600 font-medium">{{ idx + 1 }}</span>
                          </div>
                        </td>

                        <!-- 2. TTĐK (Arrival / Departure dots) -->
                        <td class="p-2 border-slate-200 text-center">
                          <div class="flex items-center justify-center gap-1">
                            <span v-if="hasArrivalToday(room)" class="w-2.5 h-2.5 rounded-full block bg-emerald-500 shadow-xs" title="Phòng đến (Xanh lá)"></span>
                            <span v-if="hasDepartureToday(room)" class="w-2.5 h-2.5 rounded-full block bg-red-500 shadow-xs" title="Phòng đi (Đỏ)"></span>
                            <span v-if="!hasArrivalToday(room) && !hasDepartureToday(room)" class="text-slate-400">-</span>
                          </div>
                        </td>

                        <!-- 3. TT Phòng -->
                        <td class="p-2 border-slate-200 text-center">
                          <div class="flex items-center justify-center gap-1">
                            <RoomIcon v-for="iconName in getRoomMapStatusIcons(room)" :key="iconName" :name="iconName" :monochrome="false" :class="getRoomStatusIconClass({ ...room, room_status_code: iconName === 'housekeeping-service' ? 'housekeeping' : iconName === 'priority' ? 'vacant_priority' : iconName === 'dnd' ? 'dnd' : room.room_status_code }, false)" class="w-5 h-5" />
                            <span v-if="getRoomMapStatusIcons(room).length === 0" class="text-slate-400">-</span>
                          </div>
                        </td>

                        <!-- 4. Tầng -->
                        <td class="p-2 border-slate-200 text-center text-[11px] font-medium">
                          {{ room.floor }}
                        </td>

                        <!-- 5. Phòng -->
                        <td class="p-2 border-slate-200 text-center font-bold text-[13px]">
                          <span
                            :class="[
                              isRoomNumberRed(room) ? 'text-red-600 font-black' : ''
                            ]"
                            :style="getRoomNumberStyle(room)"
                            class="inline-flex items-center justify-center gap-1">
                            <span :class="isArrivingTomorrow(room) ? 'border-b border-[#000000D9] pb-0 leading-[0.88] inline-block' : ''">
                              {{ room.room_number }}
                            </span>
                            <span v-if="getConnectingRoomNumber(room)" class="inline-flex items-center text-slate-700 ml-0.5" :title="`Phòng thông nhau với: ${getConnectingRoomNumber(room)}`">
                              <RoomIcon name="connecting-door" class="w-3.5 h-3.5" />
                            </span>
                            <span v-if="room.is_do_not_move" class="inline-flex items-center text-red-500" title="Khóa chuyển phòng (Do Not Move)">
                              <svg class="w-3.5 h-3.5 fill-current" viewBox="0 0 24 24">
                                <rect x="3" y="11" width="18" height="11" rx="2" ry="2" fill="none" stroke="currentColor" stroke-width="2.5"></rect>
                                <path d="M7 11V7a5 5 0 0 1 10 0v4" fill="none" stroke="currentColor" stroke-width="2.5"></path>
                              </svg>
                            </span>
                          </span>
                        </td>

                        <!-- 6. Loại phòng -->
                        <td class="p-2 border-slate-200 text-center font-normal text-[#000000D9]">
                          {{ room.room_type || room.room_class?.code || '-' }}
                        </td>

                        <!-- 7. Dạng phòng -->
                        <td class="p-2 border-slate-200 text-center text-[11px]">
                          {{ getRoomTypeShape(room) || '-' }}
                        </td>

                        <!-- 8. Tên khách -->
                        <td class="p-2 border-slate-200 truncate font-medium" :title="getMockGuestName(room)">
                          {{ getMockGuestName(room) || '-' }}
                        </td>

                        <!-- 9. Mã ĐK -->
                        <td class="p-2 border-slate-200 text-center text-[11px]">
                          {{ getMockRegId(room) || '-' }}
                        </td>

                        <!-- 10. Tên đăng ký -->
                        <td class="p-2 border-slate-200 truncate text-[11px]" :title="getMockRegName(room)">
                          {{ getMockRegName(room) || '-' }}
                        </td>

                        <!-- 11. Ngày đến -->
                        <td class="p-2 border-slate-200 text-center text-[11px]">
                          {{ formatDateShort(room.arrival_date || room.actual_arrival_date || room.check_in) || '-' }}
                        </td>

                        <!-- 12. Ngày đi -->
                        <td class="p-2 border-slate-200 text-center text-[11px]">
                          {{ formatDateShort(room.departure_date || room.actual_departure_date || room.check_out) || '-' }}
                        </td>

                        <!-- 13. Công ty -->
                        <td class="p-2 border-slate-200 truncate text-[11px]" :title="getMockCompany(room)">
                          {{ getMockCompany(room) || '-' }}
                        </td>

                        <!-- 14. Thêm giường -->
                        <td class="p-2 border-slate-200 text-center">
                          {{ room.extra_bed_qty || '-' }}
                        </td>

                        <!-- 15. Yêu cầu ĐB -->
                        <td class="p-2 border-slate-200 text-center truncate" :title="getListSpecialRequests(room)">
                          {{ getListSpecialRequests(room) || '-' }}
                        </td>

                        <!-- 16. Nhận phòng trễ -->
                        <td class="p-2 border-slate-200 text-center">
                          {{ getListLateCheckin(room) }}
                        </td>

                        <!-- 17. Chuyển phòng kế hoạch -->
                        <td class="p-2 text-center border-slate-200">
                          <span v-if="room.plan_move || room.is_plan_move" class="text-amber-600 font-medium">Có</span>
                          <span v-else class="text-slate-400">-</span>
                        </td>
                      </tr>
                    </tbody>
                  </table>
                </div>

              </div>
              </template>
            </div>

            <!-- RIGHT FILTER PANEL (BỘ LỌC) (Only displayed for Room Map tab) -->
            <div v-if="currentTab === 'room-map'"
              class="filter-panel-wrapper overflow-hidden flex shrink-0 bg-white h-full"
              :class="showFilters ? 'border-l border-slate-200' : 'border-l-0'"
              :style="{ width: showFilters ? '320px' : '0px' }">
              <aside class="w-80 bg-white p-5 flex flex-col gap-4 overflow-y-auto h-full select-none">
                <div class="flex items-center justify-between border-b border-slate-100 pb-2">
                  <h3 class="text-sm uppercase tracking-wider" :class="TEXT_THEME.menuTitle">{{ t('roomMap.filterTitle')
                    }}</h3>
                  <div class="flex items-center gap-2.5">
                    <button @click="resetAllFilters"
                      class="text-xs text-blue-500 hover:underline bg-transparent border-none cursor-pointer font-normal">
                      {{ t('roomMap.clearFilter') }}
                    </button>
                    <button @click="showFilters = false"
                      class="p-1.5 hover:bg-slate-100 rounded-lg text-slate-400 hover:text-slate-600 bg-transparent border-none cursor-pointer flex items-center justify-center transition-colors"
                      :title="t('roomMap.all') === 'All' ? 'Close' : 'Đóng'">
                      <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                      </svg>
                    </button>
                  </div>
                </div>

                <div class="flex flex-col gap-3.5 text-xs">
                  <!-- Ngày filter -->
                  <div class="flex flex-col gap-1.5">
                    <span :class="TEXT_THEME.sidebarLabel">{{ t('roomMap.date') }}</span>
                    <SingleDatePicker
                      v-model="rawDate"
                      :min-date="isFuture ? futureMinDate : undefined"
                      :start-date="systemDate || rawDate"
                      placeholder="dd/mm/yyyy"
                      four-digit-year
                      input-class="h-9 bg-white border-slate-200"
                    />
                  </div>

                  <!-- Tầng filter -->
                  <div class="flex flex-col gap-1.5">
                    <span :class="TEXT_THEME.sidebarLabel">{{ t('roomMap.floorLabel') }}</span>
                    <select v-model="roomStore.filters.floor"
                      class="border border-slate-200 rounded-lg p-2.5 focus:outline-none focus:ring-2 focus:ring-[#97d5ff] bg-white"
                      :class="TEXT_THEME.sidebarLabel">
                      <option :value="null">{{ t('roomMap.all') }}</option>
                      <option v-for="floor in uniqueFloors" :key="floor" :value="floor">{{ t('roomMap.floor', { floor })
                        }}</option>
                    </select>
                  </div>

                  <!-- Loại phòng filter -->
                  <div class="flex flex-col gap-1.5">
                    <span :class="TEXT_THEME.sidebarLabel">{{ t('roomMap.roomTypeLabel') }}</span>
                    <select v-model="roomStore.filters.roomType"
                      class="border border-slate-200 rounded-lg p-2.5 focus:outline-none focus:ring-2 focus:ring-[#97d5ff] bg-white"
                      :class="TEXT_THEME.sidebarLabel">
                      <option :value="null">{{ t('roomMap.all') }}</option>
                      <option v-for="type in uniqueRoomTypes" :key="type" :value="type">{{ type }}</option>
                    </select>
                  </div>

                  <div class="flex flex-col gap-1.5">
                    <span :class="TEXT_THEME.sidebarLabel">Mã đăng ký</span>
                    <input v-model.trim="roomStore.filters.bookingCode" type="text" placeholder="Nhập mã đăng ký" class="border border-slate-200 rounded-lg p-2.5 focus:outline-none focus:ring-2 focus:ring-[#97d5ff] bg-white" />
                  </div>

                  <div class="flex flex-col gap-1.5">
                    <span :class="TEXT_THEME.sidebarLabel">Tên khách</span>
                    <input v-model.trim="roomStore.filters.guestName" type="text" placeholder="Nhập tên khách" class="border border-slate-200 rounded-lg p-2.5 focus:outline-none focus:ring-2 focus:ring-[#97d5ff] bg-white" />
                  </div>

                  <div class="flex flex-col gap-1.5">
                    <span :class="TEXT_THEME.sidebarLabel">Trạng thái đăng ký</span>
                    <select v-model="roomStore.filters.registrationStatus" class="border border-slate-200 rounded-lg p-2.5 focus:outline-none focus:ring-2 focus:ring-[#97d5ff] bg-white">
                      <option :value="null">{{ t('roomMap.all') }}</option>
                      <option v-for="status in uniqueRegistrationStatuses" :key="status" :value="status">{{ status }}</option>
                    </select>
                  </div>

                  <!-- Trạng thái lưu trú checkboxes -->
                  <div class="flex flex-col gap-2 pt-2">
                    <span :class="TEXT_THEME.sidebarLabel">{{ t('roomMap.statusLabel') }}</span>
                    <div class="flex flex-col gap-2">
                      <label v-for="st in [
                        { key: ROOM_STATUSES.AVAILABLE, labelKey: 'filterVacant' },
                        { key: ROOM_STATUSES.OCCUPIED, labelKey: 'filterOccupied' },
                        { key: ROOM_STATUSES.RESERVED, labelKey: 'filterArrival' },
                        { key: ROOM_STATUSES.CHECKOUT, labelKey: 'filterDeparture' },
                        { key: ROOM_STATUSES.MAINTENANCE, labelKey: 'filterLocked' }
                      ]" :key="st.key" class="flex items-center gap-2 cursor-pointer" :class="TEXT_THEME.sidebarLabel">
                        <input type="checkbox" :checked="roomStore.filters.status === st.key"
                          @change="toggleStatusFilter(st.key)"
                          class="rounded border-slate-300 text-sky-600 focus:ring-[#97d5ff] h-4.5 w-4.5" />
                        <span>{{ t('roomMap.' + st.labelKey) }}</span>
                      </label>
                    </div>
                  </div>

                  <!-- Trạng thái buồng phòng -->
                  <div class="flex flex-col gap-1.5 pt-2">
                    <span :class="TEXT_THEME.sidebarLabel">{{ t('roomMap.housekeepingStatus') }}</span>
                    <select
                      class="border border-slate-200 rounded-lg p-2.5 focus:outline-none focus:ring-2 focus:ring-[#97d5ff] bg-white cursor-not-allowed opacity-60"
                      :class="TEXT_THEME.sidebarLabel" disabled>
                      <option value="all">{{ t('roomMap.all') }}</option>
                    </select>
                  </div>
                </div>

                <button @click="resetAllFilters"
                  class="mt-auto w-full py-3 bg-[#97d5ff] hover:bg-[#7bc4ff] text-black rounded-xl text-xs tracking-wider uppercase transition-colors shadow-xs border-none cursor-pointer font-normal">
                  {{ t('roomMap.applyFilters') }}
                </button>
              </aside>
            </div>

          </template>
        </div>
      </div>


      <!-- Booking Detail Modal -->
      <BookingDetailModal v-if="showBookingDetailModal && selectedBookingRoom" :room="selectedBookingRoom"
        @close="closeBookingDetailModal" @refresh="refreshRoomMapAfterGuestChange" />

      <!-- Quick Assign / Check-In Modal -->
      <QuickAssignModal
        v-if="showQuickAssignModal"
        :show="showQuickAssignModal"
        :room="quickAssignTargetRoom"
        :initial-date="rawDate"
        :hotel-settings="hotelSettings"
        @close="showQuickAssignModal = false"
        @success="onQuickAssignSuccess"
      />

      <!-- Hover Tooltip -->
      <Teleport to="body">
        <Transition name="tooltip-fade">
          <div v-if="hoverTooltip.show && hoverTooltip.room && !contextMenu.show && currentTab === 'room-map'"
            ref="hoverTooltipRef"
            class="fixed z-[9990] pointer-events-none w-[320px] text-[11px] leading-relaxed -translate-x-1/2"
            :style="{ top: hoverTooltip.y + 'px', left: hoverTooltip.x + 'px' }" @mouseenter="cancelHide"
            @mouseleave="hideTooltip">
            <div
              class="rounded-xl shadow-2xl p-3.5 overflow-y-auto"
              :class="isLockedRoom(hoverTooltip.room)
                ? 'bg-[#2e2e2e] text-[#f1f5f9] border border-neutral-700/60'
                : 'bg-white text-[#000000D9] text-xs border border-slate-300'"
              :style="hoverTooltip.maxHeight ? { maxHeight: hoverTooltip.maxHeight + 'px' } : undefined">
            <!-- Mode 1: Khóa phòng (OOO / OOS) - Giữ nguyên 100% -->
            <template v-if="isLockedRoom(hoverTooltip.room)">
              <div
                class="flex items-center justify-between font-bold border-b border-neutral-700/60 pb-1.5 mb-2 text-[12px] text-white">
                <div class="flex items-center gap-1.5">
                  <span :class="(hoverTooltip.room.lock_type || hoverTooltip.room.active_locks?.[0]?.lock_type)?.toUpperCase() === 'OOS' ? 'text-slate-400' : 'text-blue-400'">●</span>
                  <span>{{ formatLockTooltipDateTime(hoverTooltip.room.lock_start_date || hoverTooltip.room.active_locks?.[0]?.lock_start_date) }}</span>
                  <span class="mx-1 text-neutral-400">~</span>
                  <span>{{ formatLockTooltipDateTime(hoverTooltip.room.lock_end_date || hoverTooltip.room.active_locks?.[0]?.lock_end_date) }}</span>
                </div>
                <div class="text-neutral-400 font-extrabold uppercase">
                  {{ (hoverTooltip.room.lock_type || hoverTooltip.room.active_locks?.[0]?.lock_type || 'OOO').toUpperCase() }}
                </div>
              </div>
              <div class="flex flex-col gap-1.5 font-semibold text-neutral-300">
                <div>Ghi chú: <span class="text-white font-normal">{{ hoverTooltip.room.lock_reason || hoverTooltip.room.active_locks?.[0]?.lock_reason || '-' }}</span></div>
                <div>Người khóa: <span class="text-white font-normal">{{ hoverTooltip.room.lock_username || hoverTooltip.room.active_locks?.[0]?.lock_username || '-' }}</span></div>
              </div>
            </template>

            <!-- Mode 2: Booking thông thường - nền trắng, xuống dòng, bỏ tóm tắt loại phòng/giá, thêm yêu cầu đặc biệt.
                 Dòng 293 (note 27/10): thứ tự Công ty -> YCĐB -> Ghi chú; màu chữ theo chuẩn FE
                 (tiêu đề semi-bold #000000D9, nội dung regular #000000D9, 12px). -->
            <template v-else>
              <!-- Header: Dates and Booking Code -->
              <div
                class="flex items-center justify-between font-semibold border-b border-slate-200 pb-1.5 mb-2">
                <div class="flex items-center gap-1.5">
                  <span class="text-xs">🟢</span>
                  <span>{{ formatTooltipDate(hoverTooltip.room.arrival_date) }}</span>
                  <span class="font-normal">-</span>
                  <span class="text-xs">🔴</span>
                  <span>{{ formatTooltipDate(hoverTooltip.room.departure_date) }}</span>
                </div>
                <div>
                  <span>Mã ĐK:</span>
                  <span class="ml-1 font-normal">{{ hoverTooltip.room.booking_code }}</span>
                </div>
              </div>

              <!-- Details list -->
              <ul class="space-y-1 pl-0 list-none m-0">
                <li class="flex items-start gap-1 break-words whitespace-normal">
                  <span class="text-slate-400">•</span>
                  <span><span class="font-semibold">Tên ĐK:</span> {{ hoverTooltip.room.booking_name }}</span>
                </li>
                <li class="flex items-start gap-1 break-words whitespace-normal">
                  <span class="text-slate-400">•</span>
                  <span><span class="font-semibold">Tên:</span> {{ hoverTooltip.room.guest_name }}</span>
                </li>
                <li class="flex items-start gap-1 break-words whitespace-normal">
                  <span class="text-slate-400">•</span>
                  <span>{{ hoverTooltip.room.room_type_name }} (Phòng {{ hoverTooltip.room.room_number }})</span>
                </li>
                <li v-if="getConnectingRoomNumber(hoverTooltip.room)" class="flex items-start gap-1">
                  <span class="text-slate-400">•</span>
                  <span class="inline-flex items-center gap-1">
                    <RoomIcon name="connecting-door" class="w-3.5 h-3.5 text-sky-400 shrink-0" />
                    <span><span class="font-semibold">Phòng thông nhau:</span> {{ getConnectingRoomNumber(hoverTooltip.room) }}</span>
                  </span>
                </li>
                <li class="flex items-start gap-1">
                  <span class="text-slate-400">•</span>
                  <span><span class="font-semibold">Đêm:</span> {{ hoverTooltip.room.nights }}</span>
                </li>
                <li class="flex items-center gap-2">
                  <span class="text-slate-400">•</span>
                  <span class="flex items-center gap-1">
                    {{ hoverTooltip.room.adults }} 🧑
                    {{ hoverTooltip.room.children }} 🧒
                    {{ hoverTooltip.room.babies }} 👶
                  </span>
                </li>
                <li class="flex items-center justify-between">
                  <span class="flex items-center gap-1">
                    <span class="text-slate-400">•</span>
                    <span><span class="font-semibold">Thời gian đến:</span> {{ hoverTooltip.room.arrival_time }}</span>
                  </span>
                  <span class="font-semibold">{{ formatTooltipPrice(hoverTooltip.room.rate) }}</span>
                </li>
              </ul>

              <!-- Divider -->
              <div class="h-px bg-slate-200 my-2"></div>

              <!-- Lower Section: Tên công ty, Yêu cầu đặc biệt, Ghi chú -->
              <div class="space-y-1">
                <div v-if="hoverTooltip.room.company_name" class="break-words whitespace-normal">
                  <span class="font-semibold">Công ty:</span>
                  <span class="ml-1 uppercase">{{ hoverTooltip.room.company_name }}</span>
                </div>
                <div v-if="getListSpecialRequests(hoverTooltip.room)" class="break-words whitespace-normal">
                  <span class="font-semibold">Yêu cầu đặc biệt:</span>
                  <span class="ml-1">{{ getListSpecialRequests(hoverTooltip.room) }}</span>
                </div>
                <div v-if="hoverTooltip.room.booking_note" class="break-words whitespace-normal">
                  <span class="font-semibold">Ghi chú:</span>
                  <span class="ml-1">{{ hoverTooltip.room.booking_note }}</span>
                </div>

                <div class="h-px bg-slate-200 my-1.5"
                  v-if="hoverTooltip.room.guest_details && hoverTooltip.room.guest_details.length > 0"></div>

                <template v-if="hoverTooltip.room.guest_details && hoverTooltip.room.guest_details.length > 0">
                  <div class="font-semibold mb-0.5">Tên khách:</div>
                  <div v-for="(gName, idx) in hoverTooltip.room.guest_details" :key="idx"
                    class="uppercase pl-1 break-words whitespace-normal">
                    • {{ gName }}
                  </div>
                </template>

                <!-- Back-to-back notification -->
                <div v-if="hoverTooltip.room.is_back_to_back" class="mt-2.5 pt-2 border-t border-emerald-500/40 bg-emerald-50 p-2 rounded text-[10px]">
                  <div class="text-emerald-700 font-bold flex items-center gap-1.5">
                    <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                    Phòng Back-to-Back (Khách mới đến hôm nay)
                  </div>
                  <div v-if="hoverTooltip.room.arriving_booking" class="text-slate-700 mt-1">
                    Mã: <span class="text-sky-600 font-medium">{{ hoverTooltip.room.arriving_booking.booking_code }}</span>
                    <span v-if="hoverTooltip.room.arriving_booking.guest_name"> | Khách: <span class="text-slate-900 font-medium">{{ hoverTooltip.room.arriving_booking.guest_name }}</span></span>
                  </div>
                </div>
              </div>
            </template>
            </div>

            <!-- Triangle Pointer - canh theo pointerOffset và đồng bộ màu nền -->
            <div
              class="absolute -translate-x-1/2 w-0 h-0 border-l-[6px] border-l-transparent border-r-[6px] border-r-transparent"
              :style="{ left: 'calc(50% + ' + (hoverTooltip.pointerOffset || 0) + 'px)' }"
              :class="[
                hoverTooltip.isBelow ? 'top-0 -translate-y-full border-b-[6px] border-t-0' : 'bottom-0 translate-y-full border-t-[6px] border-b-0',
                isLockedRoom(hoverTooltip.room)
                  ? (hoverTooltip.isBelow ? 'border-b-[#2e2e2e]' : 'border-t-[#2e2e2e]')
                  : (hoverTooltip.isBelow ? 'border-b-white' : 'border-t-white')
              ]"></div>
          </div>
        </Transition>
      </Teleport>

      <!-- Teleported Context Menu -->
      <Teleport to="body">
        <div v-if="contextMenu.show && contextMenu.room"
          class="fixed z-[99999] bg-[#eaeaea] border border-slate-300 rounded-xl shadow-2xl py-1.5 w-[220px] select-none animate-[fadeIn_0.15s_ease-out]"
          :class="['room-map-context-menu', TEXT_THEME.menuItem]" :style="{ top: contextMenu.y + 'px', left: contextMenu.x + 'px' }" ref="contextMenuRef" @click.stop>
          <!-- CASE 1: PHÒNG ĐÃ ĐĂNG KÝ NHƯNG CHƯA NHẬN PHÒNG (Ảnh 2 trong hình đính kèm) -->
          <template v-if="isBookedNotCheckedInMenu(contextMenu.room)">
            <!-- Đăng ký -->
            <button v-if="moduleContext !== 'housekeeping'" v-feature="'fo.room_map.open_booking'" @click="triggerMenuItem('Đăng ký')"
              class="w-full flex items-center gap-2.5 px-3 py-2 text-xs hover:bg-slate-200 transition-colors text-left bg-transparent border-none cursor-pointer text-slate-800">
              <svg class="w-4.5 h-4.5 text-[#38bdf8]" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />
                <circle cx="9" cy="7" r="4" />
                <line x1="19" y1="8" x2="19" y2="14" />
                <line x1="16" y1="11" x2="22" y2="11" />
              </svg>
              <span>Đăng ký</span>
            </button>

            <div class="h-px bg-slate-300 my-1"></div>

            <!-- Nhận phòng -->
            <button v-if="moduleContext === 'frontdesk' && can('fo.checkin')" v-feature="'fo.room_map.quick_checkin'" @click="handleQuickCheckinFromMenu()"
              class="w-full flex items-center gap-2.5 px-3 py-2 text-xs hover:bg-slate-200 transition-colors text-left bg-transparent border-none cursor-pointer text-slate-800">
              <svg class="w-4.5 h-4.5 text-[#38bdf8]" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M22 2L11 13M22 2l-7 20-4-9-9-4 20-7z" />
              </svg>
              <span>Nhận phòng</span>
            </button>

            <!-- In phiếu ăn sáng -->
            <button v-if="moduleContext === 'frontdesk'" v-feature="'fo.room_map.print'" @click="triggerMenuItem('In phiếu ăn sáng')"
              class="w-full flex items-center gap-2.5 px-3 py-2 text-xs hover:bg-slate-200 transition-colors text-left bg-transparent border-none cursor-pointer text-slate-800">
              <svg class="w-4.5 h-4.5 text-[#38bdf8]" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M17 8h1a4 4 0 1 1 0 8h-1" />
                <path d="M3 8h14v9a4 4 0 0 1-4 4H7a4 4 0 0 1-4-4Z" />
                <line x1="6" y1="2" x2="6" y2="4" />
                <line x1="10" y1="2" x2="10" y2="4" />
                <line x1="14" y1="2" x2="14" y2="4" />
              </svg>
              <span>In phiếu ăn sáng</span>
            </button>

            <!-- In mẫu đăng ký -->
            <button v-if="moduleContext === 'frontdesk'" v-feature="'fo.room_map.print'" @click="triggerMenuItem('In mẫu đăng ký')"
              class="w-full flex items-center gap-2.5 px-3 py-2 text-xs hover:bg-slate-200 transition-colors text-left bg-transparent border-none cursor-pointer text-slate-800">
              <svg class="w-4.5 h-4.5 text-[#38bdf8]" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <polyline points="6 9 6 2 18 2 18 9" />
                <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2" />
                <rect x="6" y="14" width="12" height="8" />
              </svg>
              <span>In mẫu đăng ký</span>
            </button>

            <!-- Chuyển tình trạng phòng (Button dạng pill xanh lam ở dưới cùng - Ảnh 2) -->
            <div v-if="canChangeRoomStatus" v-feature="'fo.room_map.room_status'" class="relative group mt-1 px-1.5 pb-1">
              <div
                class="flex items-center justify-between px-3 py-2 text-xs font-bold transition-colors cursor-pointer select-none text-white rounded-xl shadow-xs"
                :style="{ background: 'var(--pms-custom-theme, #7bc4ff)' }">
                <span>Chuyển tình trạng phòng</span>
                <svg class="w-3.5 h-3.5 text-white" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                  stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                  <polyline points="9 18 15 12 9 6" />
                </svg>
              </div>

              <!-- Submenu Panel (Ảnh 2: 5 mục: Sẵn sàng, Phòng bẩn, Lau dọn, Phòng ưu tiên, Phòng không làm phiền) -->
              <div
                class="absolute hidden group-hover:block bg-[#eaeaea] border border-slate-300 rounded-xl shadow-2xl py-1.5 w-60 z-[99999] before:content-[''] before:absolute before:top-0 before:bottom-0 before:w-6"
                :class="[
                  (contextMenu.isSubmenuLeft ?? contextMenu.isLeft) ? 'right-[96%] before:-right-4' : 'left-[96%] before:-left-4',
                  contextMenu.submenuUp ? 'bottom-0' : 'top-0'
                ]">
                <button @click="changeRoomStatus(contextMenu.room, ROOM_STATUS_CODES.VACANT_READY)"
                  class="w-full flex items-center gap-3 px-4 py-2 text-xs hover:bg-slate-200 transition-colors text-left bg-transparent border-none cursor-pointer text-slate-800">
                  <RoomIcon name="double-check" class="w-4.5 h-4.5 text-[#38bdf8]" />
                  <span>Sẵn sàng</span>
                </button>
                <button @click="changeRoomStatus(contextMenu.room, ROOM_STATUS_CODES.VACANT_DIRTY)"
                  class="w-full flex items-center gap-3 px-4 py-2 text-xs hover:bg-slate-200 transition-colors text-left bg-transparent border-none cursor-pointer text-slate-800">
                  <RoomIcon name="dirty" class="w-4.5 h-4.5 text-[#38bdf8]" />
                  <span>Phòng bẩn</span>
                </button>
                <button @click="changeRoomStatus(contextMenu.room, ROOM_STATUS_CODES.VACANT_CLEAN)"
                  class="w-full flex items-center gap-3 px-4 py-2 text-xs hover:bg-slate-200 transition-colors text-left bg-transparent border-none cursor-pointer text-slate-800">
                  <RoomIcon name="clean" class="w-4.5 h-4.5 text-[#38bdf8]" />
                  <span>Lau dọn</span>
                </button>
                <button @click="toggleHousekeepingFlag(contextMenu.room, 'is_priority_cleaning')"
                  class="w-full flex items-center gap-3 px-4 py-2 text-xs hover:bg-slate-200 transition-colors text-left bg-transparent border-none cursor-pointer text-slate-800">
                  <RoomIcon name="priority" class="w-4.5 h-4.5 text-[#38bdf8]" />
                  <span>Phòng ưu tiên dọn</span>
                </button>
                <button @click="toggleHousekeepingFlag(contextMenu.room, 'is_do_not_disturb')"
                  class="w-full flex items-center gap-3 px-4 py-2 text-xs hover:bg-slate-200 transition-colors text-left bg-transparent border-none cursor-pointer text-slate-800">
                  <RoomIcon name="dnd" class="w-4.5 h-4.5 text-[#38bdf8]" />
                  <span>Phòng không làm phiền</span>
                </button>
              </div>
            </div>
          </template>

          <!-- CASE 2: PHÒNG TRỐNG KHÔNG CÓ GÌ CẢ (Ảnh 1 trong hình đính kèm) -->
          <template v-else-if="isVacantRoomMenu(contextMenu.room)">
            <!-- Dòng 615: phòng chỉ có khách đến ngày mai vẫn mở được đăng ký của booking đó -->
            <button v-if="isTomorrowOnlyRoom(contextMenu.room) && moduleContext !== 'housekeeping'" v-feature="'fo.room_map.open_booking'" @click="triggerMenuItem('Đăng ký')"
              class="w-full flex items-center gap-2.5 px-3 py-2 text-xs hover:bg-slate-200 transition-colors text-left bg-transparent border-none cursor-pointer text-slate-800">
              <svg class="w-4.5 h-4.5 text-[#38bdf8]" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />
                <circle cx="9" cy="7" r="4" />
                <line x1="19" y1="8" x2="19" y2="14" />
                <line x1="16" y1="11" x2="22" y2="11" />
              </svg>
              <span>Đăng ký</span>
            </button>
            <!-- Giao phòng nhanh -->
            <button v-if="moduleContext === 'frontdesk'" v-feature="'fo.room_map.quick_checkin'" @click="triggerMenuItem('Giao phòng nhanh')"
              class="w-full flex items-center gap-2.5 px-3 py-2 text-xs hover:bg-slate-200 transition-colors text-left bg-transparent border-none cursor-pointer text-slate-800">
              <svg class="w-4.5 h-4.5 text-[#38bdf8]" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <rect x="3" y="4" width="18" height="18" rx="2" ry="2" />
                <line x1="16" y1="2" x2="16" y2="6" />
                <line x1="8" y1="2" x2="8" y2="6" />
                <line x1="3" y1="10" x2="21" y2="10" />
                <path d="M12 14v4M10 16l2 2 2-2" />
              </svg>
              <span>Giao phòng nhanh</span>
            </button>

            <!-- Chuyển tình trạng phòng (Button dạng pill xanh lam) -->
            <div v-if="canChangeRoomStatus" v-feature="'fo.room_map.room_status'" class="relative group mt-1 px-1.5 pb-1">
              <div
                class="flex items-center justify-between px-3 py-2 text-xs font-bold transition-colors cursor-pointer select-none text-white rounded-xl shadow-xs"
                :style="{ background: 'var(--pms-custom-theme, #7bc4ff)' }">
                <span>Chuyển tình trạng phòng</span>
                <svg class="w-3.5 h-3.5 text-white" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                  stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                  <polyline points="9 18 15 12 9 6" />
                </svg>
              </div>

              <!-- Submenu Panel (Ảnh 1: 7 mục: Sẵn sàng, Phòng bẩn, Lau dọn, Phòng OOO, Phòng OOS, Phòng ưu tiên, Phòng không làm phiền) -->
              <div
                class="absolute hidden group-hover:block bg-[#eaeaea] border border-slate-300 rounded-xl shadow-2xl py-1.5 w-60 z-[99999] before:content-[''] before:absolute before:top-0 before:bottom-0 before:w-6"
                :class="[
                  (contextMenu.isSubmenuLeft ?? contextMenu.isLeft) ? 'right-[96%] before:-right-4' : 'left-[96%] before:-left-4',
                  contextMenu.submenuUp ? 'bottom-0' : 'top-0'
                ]">
                <button @click="changeRoomStatus(contextMenu.room, ROOM_STATUS_CODES.VACANT_READY)"
                  class="w-full flex items-center gap-3 px-4 py-2 text-xs hover:bg-slate-200 transition-colors text-left bg-transparent border-none cursor-pointer text-slate-800">
                  <RoomIcon name="double-check" class="w-4.5 h-4.5 text-[#38bdf8]" />
                  <span>Sẵn sàng</span>
                </button>
                <button @click="changeRoomStatus(contextMenu.room, ROOM_STATUS_CODES.VACANT_DIRTY)"
                  class="w-full flex items-center gap-3 px-4 py-2 text-xs hover:bg-slate-200 transition-colors text-left bg-transparent border-none cursor-pointer text-slate-800">
                  <RoomIcon name="dirty" class="w-4.5 h-4.5 text-[#38bdf8]" />
                  <span>Phòng bẩn</span>
                </button>
                <button @click="changeRoomStatus(contextMenu.room, ROOM_STATUS_CODES.VACANT_CLEAN)"
                  class="w-full flex items-center gap-3 px-4 py-2 text-xs hover:bg-slate-200 transition-colors text-left bg-transparent border-none cursor-pointer text-slate-800">
                  <RoomIcon name="clean" class="w-4.5 h-4.5 text-[#38bdf8]" />
                  <span>Lau dọn</span>
                </button>
                <button @click="changeRoomStatus(contextMenu.room, ROOM_STATUS_CODES.OOO)"
                  class="w-full flex items-center gap-3 px-4 py-2 text-xs hover:bg-slate-200 transition-colors text-left bg-transparent border-none cursor-pointer text-slate-800">
                  <RoomIcon name="ooo" class="w-4.5 h-4.5 text-[#38bdf8]" />
                  <span>Phòng OOO</span>
                </button>
                <button @click="changeRoomStatus(contextMenu.room, ROOM_STATUS_CODES.OOS)"
                  class="w-full flex items-center gap-3 px-4 py-2 text-xs hover:bg-slate-200 transition-colors text-left bg-transparent border-none cursor-pointer text-slate-800">
                  <RoomIcon name="oos" class="w-4.5 h-4.5 text-[#4caf50]" />
                  <span>Phòng OOS</span>
                </button>
                <button @click="toggleHousekeepingFlag(contextMenu.room, 'is_priority_cleaning')"
                  class="w-full flex items-center gap-3 px-4 py-2 text-xs hover:bg-slate-200 transition-colors text-left bg-transparent border-none cursor-pointer text-slate-800">
                  <RoomIcon name="priority" class="w-4.5 h-4.5 text-[#38bdf8]" />
                  <span>Phòng ưu tiên dọn</span>
                </button>
                <button @click="toggleHousekeepingFlag(contextMenu.room, 'is_do_not_disturb')"
                  class="w-full flex items-center gap-3 px-4 py-2 text-xs hover:bg-slate-200 transition-colors text-left bg-transparent border-none cursor-pointer text-slate-800">
                  <RoomIcon name="dnd" class="w-4.5 h-4.5 text-[#38bdf8]" />
                  <span>Phòng không làm phiền</span>
                </button>
              </div>
            </div>
          </template>

          <!-- CASE 3: PHÒNG ĐÃ NHẬN / IN-HOUSE (Ảnh 3) -->
          <template v-else>
            <!-- Thông tin -->
            <button v-if="moduleContext === 'frontdesk'" v-feature="'fo.room_map.room_info'" @click="showRoomInfo(contextMenu.room)"
              class="w-full flex items-center gap-2.5 px-3 py-2 text-xs hover:bg-slate-200 transition-colors text-left bg-transparent border-none cursor-pointer text-slate-800">
              <svg class="w-4.5 h-4.5 text-[#38bdf8]" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="10" />
                <line x1="12" y1="16" x2="12" y2="12" />
                <line x1="12" y1="8" x2="12.01" y2="8" />
              </svg>
              <span>Thông tin</span>
            </button>

            <!-- Đăng ký -->
            <button v-if="moduleContext !== 'housekeeping'" v-feature="'fo.room_map.open_booking'" @click="triggerMenuItem('Đăng ký')"
              class="w-full flex items-center gap-2.5 px-3 py-2 text-xs hover:bg-slate-200 transition-colors text-left bg-transparent border-none cursor-pointer text-slate-800">
              <svg class="w-4.5 h-4.5 text-[#38bdf8]" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />
                <circle cx="9" cy="7" r="4" />
                <line x1="19" y1="8" x2="19" y2="14" />
                <line x1="16" y1="11" x2="22" y2="11" />
              </svg>
              <span>Đăng ký</span>
            </button>

            <button v-if="moduleContext === 'reservation'" v-feature="'fo.room_map.deposit'" @click="triggerMenuItem('Đặt cọc')"
              class="w-full flex items-center gap-2.5 px-3 py-2 text-xs hover:bg-slate-200 transition-colors text-left bg-transparent border-none cursor-pointer text-slate-800">
              <svg class="w-4.5 h-4.5 text-[#38bdf8]" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M3 7h18M5 4h14a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Z" />
                <path d="M7 12h4M7 16h7" />
              </svg>
              <span>Đặt cọc</span>
            </button>

            <!-- Hóa đơn -->
            <button v-if="moduleContext === 'frontdesk'" v-feature="'fo.room_map.open_bill'" @click="triggerMenuItem('Hóa đơn')"
              class="w-full flex items-center gap-2.5 px-3 py-2 text-xs hover:bg-slate-200 transition-colors text-left bg-transparent border-none cursor-pointer text-slate-800">
              <svg class="w-4.5 h-4.5 text-[#38bdf8]" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
                <polyline points="14 2 14 8 20 8" />
                <line x1="16" y1="13" x2="8" y2="13" />
                <line x1="16" y1="17" x2="8" y2="17" />
              </svg>
              <span>Hóa đơn</span>
            </button>

            <!-- Nhóm hóa đơn -->
            <button v-if="moduleContext === 'frontdesk'" v-feature="'fo.room_map.open_bill'" @click="triggerMenuItem('Nhóm hóa đơn')"
              class="w-full flex items-center gap-2.5 px-3 py-2 text-xs hover:bg-slate-200 transition-colors text-left bg-transparent border-none cursor-pointer text-slate-800">
              <svg class="w-4.5 h-4.5 text-[#38bdf8]" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <ellipse cx="12" cy="5" rx="9" ry="3" />
                <path d="M3 5v6c0 1.66 4 3 9 3s9-1.34 9-3V5" />
                <path d="M3 11v6c0 1.66 4 3 9 3s9-1.34 9-3v-6" />
              </svg>
              <span>Nhóm hóa đơn</span>
            </button>

            <div class="h-px bg-slate-300 my-1"></div>

            <!-- Thêm dịch vụ buồng phòng: chỉ hiển thị khi Room Map được mở từ Housekeeping -->
            <button v-if="route.path === '/housekeeping'" v-feature="'fo.room_map.hk_service'" @click="triggerMenuItem('Thêm dịch vụ buồng phòng')"
              class="w-full flex items-center gap-2.5 px-3 py-2 text-xs hover:bg-slate-200 transition-colors text-left bg-transparent border-none cursor-pointer text-slate-800">
              <svg class="w-4.5 h-4.5 text-[#38bdf8]" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M12 5v14M5 12h14" />
                <rect x="4" y="4" width="16" height="16" rx="2" />
              </svg>
              <span>Tạo hóa đơn HK</span>
            </button>

            <!-- Chuyển Phòng -->
            <button v-if="moduleContext === 'frontdesk'" v-feature="'fo.room_map.room_move'" @click="triggerMenuItem('Chuyển Phòng')"
              class="w-full flex items-center gap-2.5 px-3 py-2 text-xs hover:bg-slate-200 transition-colors text-left bg-transparent border-none cursor-pointer text-slate-800">
              <svg class="w-4.5 h-4.5 text-[#38bdf8]" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M21.5 2v6h-6M21.34 15.57a10 10 0 1 1-.57-8.38l5.67-5.67" />
              </svg>
              <span>Chuyển Phòng</span>
            </button>

            <!-- Thông báo -->
            <button v-if="moduleContext === 'frontdesk'" v-feature="'fo.room_map.notice'" @click="triggerMenuItem('Thông báo')"
              class="w-full flex items-center gap-2.5 px-3 py-2 text-xs hover:bg-slate-200 transition-colors text-left bg-transparent border-none cursor-pointer text-slate-800">
              <svg class="w-4.5 h-4.5 text-[#38bdf8]" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9" />
                <path d="M10.3 21a1.94 1.94 0 0 0 3.4 0" />
              </svg>
              <span>Thông báo</span>
            </button>

            <!-- Hủy nhận phòng (chỉ hiển thị khi phòng đang ở có ngày đến = ngày hệ thống) -->
            <button v-if="moduleContext === 'frontdesk' && canShowUndoCheckinForRoom(contextMenu.room)"
              v-feature="'fo.room_map.undo_checkin'" @click="handleUndoCheckinFromMenu()"
              class="w-full flex items-center gap-2.5 px-3 py-2 text-xs hover:bg-slate-200 transition-colors text-left bg-transparent border-none cursor-pointer text-slate-800">
              <svg class="w-4.5 h-4.5 text-[#38bdf8]" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M22 2L11 13" />
                <path d="M22 2l-7 20-4-9-9-4 20-7z" />
                <circle cx="7" cy="17" r="3.5" fill="#ef4444" stroke="white" stroke-width="1.2" />
                <line x1="5.2" y1="15.2" x2="8.8" y2="18.8" stroke="white" stroke-width="1.5" />
                <line x1="8.8" y1="15.2" x2="5.2" y2="18.8" stroke="white" stroke-width="1.5" />
              </svg>
              <span>Hủy nhận phòng</span>
            </button>

            <!-- In phiếu ăn sáng -->
            <button v-if="moduleContext === 'frontdesk'" v-feature="'fo.room_map.print'" @click="triggerMenuItem('In phiếu ăn sáng')"
              class="w-full flex items-center gap-2.5 px-3 py-2 text-xs hover:bg-slate-200 transition-colors text-left bg-transparent border-none cursor-pointer text-slate-800">
              <svg class="w-4.5 h-4.5 text-[#38bdf8]" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M17 8h1a4 4 0 1 1 0 8h-1" />
                <path d="M3 8h14v9a4 4 0 0 1-4 4H7a4 4 0 0 1-4-4Z" />
                <line x1="6" y1="2" x2="6" y2="4" />
                <line x1="10" y1="2" x2="10" y2="4" />
                <line x1="14" y1="2" x2="14" y2="4" />
              </svg>
              <span>In phiếu ăn sáng</span>
            </button>

            <!-- In mẫu đăng ký -->
            <button v-if="moduleContext === 'frontdesk'" v-feature="'fo.room_map.print'" @click="triggerMenuItem('In mẫu đăng ký')"
              class="w-full flex items-center gap-2.5 px-3 py-2 text-xs hover:bg-slate-200 transition-colors text-left bg-transparent border-none cursor-pointer text-slate-800">
              <svg class="w-4.5 h-4.5 text-[#38bdf8]" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <polyline points="6 9 6 2 18 2 18 9" />
                <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2" />
                <rect x="6" y="14" width="12" height="8" />
              </svg>
              <span>In mẫu đăng ký</span>
            </button>

            <!-- Chuyển tình trạng phòng (Button dạng pill xanh lam Ảnh 3) -->
            <div v-if="canChangeRoomStatus" v-feature="'fo.room_map.room_status'" class="relative group mt-1 px-1.5 pb-1">
              <div
                class="flex items-center justify-between px-3 py-2 text-xs font-bold transition-colors cursor-pointer select-none text-white rounded-xl shadow-xs"
                :style="{ background: 'var(--pms-custom-theme, #7bc4ff)' }">
                <span>Chuyển tình trạng phòng</span>
                <svg class="w-3.5 h-3.5 text-white" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                  stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                  <polyline points="9 18 15 12 9 6" />
                </svg>
              </div>

              <!-- Submenu Panel Case 3 (Occupied in-house) -->
              <div
                class="absolute hidden group-hover:block bg-[#eaeaea] border border-slate-300 rounded-xl shadow-2xl py-1.5 w-60 z-[99999] before:content-[''] before:absolute before:top-0 before:bottom-0 before:w-6"
                :class="[
                  (contextMenu.isSubmenuLeft ?? contextMenu.isLeft) ? 'right-[96%] before:-right-4' : 'left-[96%] before:-left-4',
                  contextMenu.submenuUp ? 'bottom-0' : 'top-0'
                ]">
                <button @click="changeRoomStatus(contextMenu.room, ROOM_STATUS_CODES.VACANT_READY)"
                  class="w-full flex items-center gap-3 px-4 py-2 text-xs hover:bg-slate-200 transition-colors text-left bg-transparent border-none cursor-pointer text-slate-800">
                  <RoomIcon name="double-check" class="w-4.5 h-4.5 text-[#38bdf8]" />
                  <span>Sẵn sàng</span>
                </button>
                <button @click="changeRoomStatus(contextMenu.room, ROOM_STATUS_CODES.OCCUPIED_DIRTY)"
                  class="w-full flex items-center gap-3 px-4 py-2 text-xs hover:bg-slate-200 transition-colors text-left bg-transparent border-none cursor-pointer text-slate-800">
                  <RoomIcon name="dirty" class="w-4.5 h-4.5 text-[#38bdf8]" />
                  <span>Phòng bẩn</span>
                </button>
                <button @click="changeRoomStatus(contextMenu.room, ROOM_STATUS_CODES.VACANT_CLEAN)"
                  class="w-full flex items-center gap-3 px-4 py-2 text-xs hover:bg-slate-200 transition-colors text-left bg-transparent border-none cursor-pointer text-slate-800">
                  <RoomIcon name="clean" class="w-4.5 h-4.5 text-[#38bdf8]" />
                  <span>Lau dọn</span>
                </button>
                <button @click="toggleHousekeepingFlag(contextMenu.room, 'is_housekeeping_service')"
                  class="w-full flex items-center gap-3 px-4 py-2 text-xs hover:bg-slate-200 transition-colors text-left bg-transparent border-none cursor-pointer text-slate-800">
                  <RoomIcon name="housekeeping-service" class="w-4.5 h-4.5 text-[#38bdf8]" />
                  <span>Dịch vụ dọn phòng</span>
                </button>
                <button @click="toggleHousekeepingFlag(contextMenu.room, 'is_priority_cleaning')"
                  class="w-full flex items-center gap-3 px-4 py-2 text-xs hover:bg-slate-200 transition-colors text-left bg-transparent border-none cursor-pointer text-slate-800">
                  <RoomIcon name="priority" class="w-4.5 h-4.5 text-[#38bdf8]" />
                  <span>Phòng ưu tiên dọn</span>
                </button>
                <button @click="toggleHousekeepingFlag(contextMenu.room, 'is_do_not_disturb')"
                  class="w-full flex items-center gap-3 px-4 py-2 text-xs hover:bg-slate-200 transition-colors text-left bg-transparent border-none cursor-pointer text-slate-800">
                  <RoomIcon name="dnd" class="w-4.5 h-4.5 text-[#38bdf8]" />
                  <span>Phòng không làm phiền</span>
                </button>
              </div>
            </div>
          </template>
        </div>
      </Teleport>

      <!-- Thống kê Modal (Popup) -->
      <div v-if="showStatsModal"
        class="fixed inset-0 z-[99999] flex items-center justify-center bg-black/55 backdrop-blur-[2px] p-4 select-none">
        <div
          class="bg-white rounded-xl shadow-2xl w-full max-w-4xl overflow-hidden border border-slate-200 flex flex-col max-h-[90vh] animate-[fadeIn_0.2s_ease-out]">
          <!-- Header -->
          <div 
            class="px-5 py-3 flex items-center justify-between text-white rounded-t-xl"
            :style="{ background: 'var(--pms-custom-theme, #006bdb)', color: 'var(--pms-custom-theme-text, #ffffff)' }"
          >
            <h3 class="text-xs font-semibold tracking-wide uppercase text-white">Thống kê</h3>
            <button
              @click="showStatsModal = false"
              class="w-6 h-6 rounded-md bg-white/20 hover:bg-white/30 flex items-center justify-center transition-colors border-none cursor-pointer text-white"
              title="Đóng (Esc)"
            >
              <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
              </svg>
            </button>
          </div>

          <!-- Scrollable content -->
          <div v-if="popupStatsError" class="p-5 flex items-center gap-3 text-xs text-[#000000D9]" role="alert">
            <span>Không tải được số liệu thống kê.</span>
            <button type="button" class="btn-pms-secondary h-8" @click="fetchPopupStats()">Tải lại</button>
          </div>
          <div v-else-if="!popupStats" class="p-5 text-xs text-[#000000D9]" role="status">Đang tải số liệu thống kê…</div>
          <div v-else class="p-6 overflow-y-auto grid grid-cols-1 md:grid-cols-2 gap-5 bg-slate-50 flex-1">
            <!-- 1. Tổng quan Card -->
            <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-xs">
              <h4 class="text-sm font-semibold text-[#000000D9] mb-3 pb-1.5 border-b border-slate-100 uppercase tracking-wide">Tổng quan</h4>
              <div class="flex flex-col gap-2.5 text-xs text-[#000000D9]">
                <div class="flex items-center justify-between">
                  <span class="font-normal text-[#000000D9]">Tổng phòng</span>
                  <span
                    class="px-2 py-0.5 bg-slate-100 border border-slate-200 rounded font-normal text-[#000000D9] text-center min-w-[50px] inline-block tabular-nums">{{
                      roomMapStatistics.totalRooms }}</span>
                </div>
                <div class="flex items-center justify-between">
                  <span class="font-normal text-amber-700">OOO</span>
                  <span
                    class="px-2 py-0.5 bg-amber-50 border border-amber-200 rounded font-normal text-amber-800 text-center min-w-[50px] inline-block tabular-nums">{{
                      roomMapStatistics.ooo
                    }}</span>
                </div>
                <div class="flex items-center justify-between">
                  <span class="font-normal text-emerald-700">OOS</span>
                  <span
                    class="px-2 py-0.5 bg-emerald-50 border border-emerald-200 rounded font-normal text-emerald-800 text-center min-w-[50px] inline-block tabular-nums">{{
                      roomMapStatistics.oos
                    }}</span>
                </div>
                <div
                  class="flex items-center justify-between pt-1 border-t border-dashed border-slate-200 font-semibold text-[#000000D9]">
                  <span>Tổng phòng có thể bán</span>
                  <span
                    class="px-2 py-0.5 bg-blue-50 border border-blue-200 rounded text-blue-700 font-normal text-center min-w-[50px] inline-block tabular-nums">{{
                      roomMapStatistics.saleableRooms
                    }}</span>
                </div>
              </div>
            </div>

            <!-- 2. Buồng phòng Card -->
            <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-xs">
              <h4 class="text-sm font-semibold text-[#000000D9] mb-3 pb-1.5 border-b border-slate-100 uppercase tracking-wide">Buồng phòng</h4>
              <table class="w-full text-xs border-collapse">
                <thead>
                  <tr class="text-[#000000D9] font-semibold border-b border-slate-100">
                    <th class="pb-1.5 text-center font-semibold align-middle border-r border-slate-200 border">Trạng Thái</th>
                    <th class="pb-1.5 text-center w-16 font-semibold text-xs text-red-500 align-middle border-r border-slate-200 border">Occ</th>
                    <th class="pb-1.5 text-center w-16 font-semibold text-xs text-emerald-500 align-middle border-r border-slate-200 border">Vac</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-[#000000D9]">
                  <tr class="h-8">
                    <td class="font-normal text-[#000000D9] border-slate-200">Phòng sẵn sàng</td>
                    <td class="text-center font-normal tabular-nums border-slate-200">{{ roomMapStatistics.occupiedReady }}</td>
                    <td class="text-center font-normal tabular-nums border-slate-200">{{ roomMapStatistics.vacantReady }}</td>
                  </tr>
                  <tr class="h-8">
                    <td class="font-normal text-[#000000D9] border-slate-200">Phòng sạch</td>
                    <td class="text-center font-normal tabular-nums border-slate-200">{{ roomMapStatistics.occupiedClean }}</td>
                    <td class="text-center font-normal text-[#000000D9] tabular-nums border-slate-200">{{ roomMapStatistics.vacantClean }}</td>
                  </tr>
                  <tr class="h-8">
                    <td class="font-normal text-[#000000D9] border-slate-200">Phòng dơ</td>
                    <td class="text-center font-normal text-red-600 tabular-nums border-slate-200">{{ roomMapStatistics.occupiedDirty }}</td>
                    <td class="text-center font-normal text-red-600 tabular-nums border-slate-200">{{ roomMapStatistics.vacantDirty }}</td>
                  </tr>
                </tbody>
              </table>
            </div>

            <!-- 3. Trạng thái phòng Card -->
            <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-xs md:col-span-1">
              <h4 class="text-sm font-semibold text-[#000000D9] mb-3 pb-1.5 border-b border-slate-100 uppercase tracking-wide">Trạng thái phòng</h4>
              <table class="w-full text-xs border-collapse">
                <thead>
                  <tr class="text-[#000000D9] font-semibold border-b border-slate-100">
                    <th class="pb-1.5 text-center font-semibold align-middle border-r border-slate-200 border">Trạng Thái</th>
                    <th class="pb-1.5 text-center w-16 font-semibold text-xs align-middle border-r border-slate-200 border">Room</th>
                    <th class="pb-1.5 text-center w-16 font-semibold text-xs align-middle border-r border-slate-200 border">Pax</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-[#000000D9]">
                  <tr class="h-7.5">
                    <td class="font-normal text-[#000000D9] border-slate-200">Phòng chưa trả</td>
                    <td class="text-center font-normal text-[#000000D9] tabular-nums border-slate-200">{{ roomMapStatistics.pendingCheckoutRooms }}</td>
                    <td class="text-center font-normal text-[#000000D9] tabular-nums border-slate-200">{{ roomMapStatistics.pendingCheckoutPax }}</td>
                  </tr>
                  <tr class="h-7.5">
                    <td class="font-normal text-[#000000D9] border-slate-200">Phòng đã trả</td>
                    <td class="text-center font-normal text-red-500 tabular-nums border-slate-200">{{ roomMapStatistics.checkedOutRooms }}</td>
                    <td class="text-center font-normal text-[#000000D9] tabular-nums border-slate-200">{{ roomMapStatistics.checkedOutPax }}</td>
                  </tr>
                  <tr class="h-7.5">
                    <td class="font-normal text-[#000000D9] border-slate-200">Phòng đến</td>
                    <td class="text-center font-normal text-emerald-600 tabular-nums border-slate-200">{{ roomMapStatistics.arrivalsRooms }}</td>
                    <td class="text-center font-normal text-emerald-600 tabular-nums border-slate-200">{{ roomMapStatistics.arrivalsPax }}</td>
                  </tr>
                  <tr class="h-7.5">
                    <td class="font-normal text-[#000000D9] border-slate-200">Phòng đến đã gán phòng</td>
                    <td class="text-center font-normal text-emerald-600 tabular-nums border-slate-200">{{ roomMapStatistics.assignedArrivalRooms }}</td>
                    <td class="text-center font-normal text-emerald-600 tabular-nums border-slate-200">{{ roomMapStatistics.assignedArrivalPax }}</td>
                  </tr>
                  <tr class="h-7.5">
                    <td class="font-normal text-[#000000D9] border-slate-200">Phòng đã đến</td>
                    <td class="text-center font-normal text-[#000000D9] tabular-nums border-slate-200">{{ roomMapStatistics.checkedInRooms }}</td>
                    <td class="text-center font-normal text-[#000000D9] tabular-nums border-slate-200">{{ roomMapStatistics.checkedInPax }}</td>
                  </tr>
                  <tr class="h-7.5">
                    <td class="font-normal text-sky-700 border-slate-200">Phòng đang ở</td>
                    <td class="text-center font-normal text-sky-700 tabular-nums border-slate-200">{{ roomMapStatistics.occupiedRooms }}</td>
                    <td class="text-center font-normal text-sky-700 tabular-nums border-slate-200">{{ roomMapStatistics.occupiedPax }}</td>
                  </tr>
                  <tr class="h-7.5">
                    <td class="font-normal text-[#000000D9] border-slate-200">Gia hạn lưu trú</td>
                    <td class="text-center font-normal text-[#000000D9] tabular-nums border-slate-200">{{ roomMapStatistics.extendedStayRooms }}</td>
                    <td class="text-center font-normal text-[#000000D9] tabular-nums border-slate-200">{{ roomMapStatistics.extendedStayPax }}</td>
                  </tr>
                  <tr class="h-7.5">
                    <td class="font-normal text-[#000000D9] border-slate-200">Trả phòng sớm</td>
                    <td class="text-center font-normal text-[#000000D9] tabular-nums border-slate-200">{{ roomMapStatistics.earlyCheckoutRooms }}</td>
                    <td class="text-center font-normal text-[#000000D9] tabular-nums border-slate-200">{{ roomMapStatistics.earlyCheckoutPax }}</td>
                  </tr>
                  <tr class="h-7.5">
                    <td class="font-normal text-[#000000D9] border-slate-200">Phòng ở theo giờ</td>
                    <td class="text-center font-normal text-[#000000D9] tabular-nums border-slate-200">{{ roomMapStatistics.hourlyRooms }}</td>
                    <td class="text-center font-normal text-[#000000D9] tabular-nums border-slate-200">{{ roomMapStatistics.hourlyPax }}</td>
                  </tr>
                  <tr class="h-7.5">
                    <td class="font-normal text-[#000000D9] border-slate-200">Đặt phòng trong ngày</td>
                    <td class="text-center font-normal text-[#000000D9] tabular-nums border-slate-200">{{ roomMapStatistics.sameDayBookings }}</td>
                    <td class="text-center font-normal text-[#000000D9] tabular-nums border-slate-200">{{ roomMapStatistics.sameDayPax }}</td>
                  </tr>
                  <tr class="h-7.5">
                    <td class="font-normal text-[#000000D9] border-slate-200">Khách vãng lai</td>
                    <td class="text-center font-normal text-[#000000D9] tabular-nums border-slate-200">{{ roomMapStatistics.walkInRooms }}</td>
                    <td class="text-center font-normal text-[#000000D9] tabular-nums border-slate-200">{{ roomMapStatistics.walkInPax }}</td>
                  </tr>
                </tbody>
              </table>
            </div>

            <!-- 4. Dự báo cuối ngày Card -->
            <div
              class="bg-white rounded-xl border border-slate-200 p-4 shadow-xs md:col-span-1 flex flex-col justify-between">
              <div>
                <h4 class="text-sm font-semibold text-[#000000D9] mb-3 pb-1.5 border-b border-slate-100 uppercase tracking-wide">Dự báo cuối ngày</h4>
                <table class="w-full text-xs border-collapse">
                  <thead>
                    <tr class="text-[#000000D9] font-semibold border-b border-slate-100">
                      <th class="pb-1.5 text-center font-semibold align-middle border-r border-slate-200 border">Dự Báo</th>
                      <th class="pb-1.5 text-center w-14 font-semibold text-xs align-middle border-r border-slate-200 border">Room</th>
                      <th class="pb-1.5 text-center w-14 font-semibold text-xs align-middle border-r border-slate-200 border">Pax</th>
                      <th class="pb-1.5 text-center w-16 font-semibold text-xs align-middle border-r border-slate-200 border">%</th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-slate-100 text-[#000000D9]">
                    <tr class="h-7">
                      <td class="font-normal text-[#000000D9] border-slate-200">Khách lẻ</td>
                      <td class="text-center font-normal tabular-nums border-slate-200">{{ roomMapStatistics.retailRooms }}</td>
                      <td class="text-center font-normal tabular-nums border-slate-200">{{ roomMapStatistics.retailPax }}</td>
                      <td class="text-center font-normal text-slate-400 border-slate-200">{{ forecastRowPercent(roomMapStatistics.retailRooms) }}%</td>
                    </tr>
                    <tr class="h-7">
                      <td class="font-normal text-[#000000D9] border-slate-200">Khách đoàn</td>
                      <td class="text-center font-normal text-[#000000D9] tabular-nums border-slate-200">{{ roomMapStatistics.groupRooms }}</td>
                      <td class="text-center font-normal text-[#000000D9] tabular-nums border-slate-200">{{ roomMapStatistics.groupPax }}</td>
                      <td class="text-center font-normal text-slate-400 border-slate-200">{{ forecastRowPercent(roomMapStatistics.groupRooms) }}%</td>
                    </tr>
                    <tr class="h-7">
                      <td class="font-normal text-[#000000D9] border-slate-200">Phòng ở (ko b/g COMP.HU)</td>
                      <td class="text-center font-normal tabular-nums border-slate-200">{{ roomMapStatistics.chargeableRooms }}</td>
                      <td class="text-center font-normal tabular-nums border-slate-200">{{ roomMapStatistics.chargeablePax }}</td>
                      <td class="text-center font-normal text-sky-600 tabular-nums border-slate-200">{{ forecastRowPercent(roomMapStatistics.chargeableRooms) }}%</td>
                    </tr>
                    <tr class="h-7">
                      <td class="font-normal text-[#000000D9] border-slate-200">Phòng COMP</td>
                      <td class="text-center font-normal text-slate-400 tabular-nums border-slate-200">{{ roomMapStatistics.compRooms }}</td>
                      <td class="text-center font-normal text-slate-400 tabular-nums border-slate-200">{{ roomMapStatistics.compPax }}</td>
                      <td class="text-center font-normal text-slate-400 border-slate-200">{{ forecastRowPercent(roomMapStatistics.compRooms) }}%</td>
                    </tr>
                    <tr class="h-7">
                      <td class="font-normal text-[#000000D9] border-slate-200">Phòng ở (ko b/g HU)</td>
                      <td class="text-center font-normal tabular-nums border-slate-200">{{ roomMapStatistics.withoutHuRooms }}</td>
                      <td class="text-center font-normal tabular-nums border-slate-200">{{ roomMapStatistics.withoutHuPax }}</td>
                      <td class="text-center font-normal text-sky-600 tabular-nums border-slate-200">{{ forecastRowPercent(roomMapStatistics.withoutHuRooms) }}%</td>
                    </tr>
                    <tr class="h-7">
                      <td class="font-normal text-[#000000D9] border-slate-200">Phòng nội bộ</td>
                      <td class="text-center font-normal text-slate-400 tabular-nums border-slate-200">{{ roomMapStatistics.internalRooms }}</td>
                      <td class="text-center font-normal text-slate-400 tabular-nums border-slate-200">{{ roomMapStatistics.internalPax }}</td>
                      <td class="text-center font-normal text-slate-400 border-slate-200">{{ forecastRowPercent(roomMapStatistics.internalRooms) }}%</td>
                    </tr>
                    <tr class="h-7">
                      <td class="font-normal text-blue-700 border-slate-200">Phòng ở</td>
                      <td class="text-center font-normal text-blue-700 tabular-nums border-slate-200">{{ roomMapStatistics.endOfDayRooms }}</td>
                      <td class="text-center font-normal text-blue-700 tabular-nums border-slate-200">{{ roomMapStatistics.endOfDayPax }}</td>
                      <td class="text-center font-normal text-blue-700 tabular-nums border-slate-200">{{ forecastRowPercent(roomMapStatistics.endOfDayRooms) }}%</td>
                    </tr>
                    <tr class="h-7">
                      <td class="font-normal text-red-500 border-slate-200">Phòng trống</td>
                      <td class="text-center font-normal text-red-500 tabular-nums border-slate-200">{{ roomMapStatistics.vacantRooms }}</td>
                      <td class="text-center font-normal text-slate-400 tabular-nums border-slate-200">-</td>
                      <td class="text-center font-normal text-slate-400 border-slate-200">{{ forecastRowPercent(roomMapStatistics.vacantRooms) }}%</td>
                    </tr>
                  </tbody>
                </table>
              </div>

              <!-- Forecast Sub-section -->
              <div
                class="mt-4 pt-3.5 border-t border-slate-200 text-xs text-[#000000D9] flex flex-col gap-2 bg-slate-50 p-3 rounded-lg border">
                <h5 class="text-[13px] font-semibold text-[#000000D9] mb-1.5 select-none">Dự báo</h5>
                <div class="flex items-center justify-between">
                  <span class="font-normal text-[#000000D9]">Doanh thu</span>
                  <span class="w-[120px] text-center font-normal text-emerald-600">{{ formatVnd(roomMapStatistics.projectedRevenue) }}</span>
                </div>
                <div class="flex items-center justify-between">
                  <span class="font-normal text-[#000000D9]">Giá phòng trung bình (ko b/g HU)</span>
                  <span class="w-[120px] text-center font-normal text-[#000000D9]">{{ formatVnd(roomMapStatistics.averageRate) }}</span>
                </div>
                <div class="flex items-center justify-between">
                  <span class="font-normal text-[#000000D9]">DT bình quân/ Tổng phòng có thể bán</span>
                  <span class="w-[120px] text-center font-normal text-[#000000D9]">{{ formatVnd(roomMapStatistics.revenuePerSaleableRoom) }}</span>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- ============================================================ -->
    <!-- QUICK CHECK-IN MODAL (Nhận phòng nhanh từ Room Map) -->
    <!-- ============================================================ -->
    <Teleport to="body">
      <Transition name="modal-fade">
        <div v-if="showQuickCheckinModal"
          class="fixed inset-0 z-[999999] flex items-center justify-center p-4 bg-black/40 backdrop-blur-[1px]"
          @click.self="closeQuickCheckinModal">
          <!-- Modal Card -->
          <div
            class="bg-white rounded-2xl shadow-2xl w-full max-w-sm overflow-hidden border border-slate-200 animate-modal-slide">
            <!-- Header -->
            <div class="px-6 py-4 flex items-center justify-between text-white"
              :style="{ background: 'var(--pms-custom-theme, linear-gradient(to right, #0ea5e9, #2563eb))' }">
              <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-xl bg-white/20 flex items-center justify-center">
                  <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" stroke-width="2.5"
                    viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round"
                      d="M8 11V7a4 4 0 118 0m-4 8v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2z" />
                  </svg>
                </div>
                <div>
                  <p class="text-white font-black text-sm tracking-wide">Xác nhận</p>
                </div>
              </div>
              <button @click="closeQuickCheckinModal"
                class="w-7 h-7 rounded-lg bg-white/20 hover:bg-white/30 flex items-center justify-center transition-colors border-none cursor-pointer">
                <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" stroke-width="2.5"
                  viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
              </button>
            </div>

            <!-- Body -->
            <div class="px-6 py-5">
              <!-- Room info -->
              <div class="flex items-center gap-4 mb-5">
                <div
                  class="w-16 h-16 rounded-xl bg-sky-50 border-2 border-sky-100 flex flex-col items-center justify-center shrink-0">
                  <span class="text-2xl font-black text-sky-600 leading-none">{{ quickCheckinRoom?.room_number }}</span>
                  <span class="text-[10px] font-bold text-sky-400 uppercase mt-0.5">{{ quickCheckinRoom?.room_type
                    }}</span>
                </div>
                <div class="flex-1 min-w-0">
                  <p class="text-[14px] font-bold text-slate-800 truncate">
                    {{ quickCheckinRoom?.booking_code ? `${quickCheckinRoom.booking_code} - ` :
                      (quickCheckinRoom?.room_type
                        ? `${quickCheckinRoom.room_type} - ` : '') }}{{ quickCheckinRoom?.guest_name ||
                      quickCheckinRoom?.booking_name || '(Khách trực tiếp)' }}
                  </p>
                  <p class="text-[12px] font-medium text-slate-600 mt-1 truncate">
                    {{ quickCheckinRoom?.arrival_date ? quickCheckinRoom.arrival_date.split('-').reverse().join('/') :
                    '' }}
                    - {{ quickCheckinRoom?.departure_date ?
                      quickCheckinRoom.departure_date.split('-').reverse().join('/') :
                    '' }}
                  </p>
                </div>
              </div>

              <!-- Confirm message -->
              <div class="mb-6">
                <p class="text-[13px] font-medium text-slate-800 leading-relaxed">
                  Bạn có chắc chắn muốn thực hiện nhận phòng <span class="font-bold text-slate-900">{{
                    quickCheckinRoom?.room_number }}</span> không ?
                </p>
              </div>

              <!-- Action buttons -->
              <div class="flex justify-end">
                <button @click="handleQuickCheckIn" :disabled="quickCheckinLoading"
                  class="px-5 py-2.5 text-white font-bold rounded-xl text-[13px] transition-all shadow-sm border-none cursor-pointer disabled:opacity-50 flex items-center justify-center gap-2"
                  :style="{ background: 'var(--pms-custom-theme, linear-gradient(to right, #0ea5e9, #2563eb))' }">
                  <svg v-if="quickCheckinLoading" class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor"
                      d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                    </path>
                  </svg>
                  <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round"
                      d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                  </svg>
                  {{ quickCheckinLoading ? 'Đang xử lý...' : 'Nhận phòng' }}
                </button>
              </div>
            </div>
          </div>
        </div>
      </Transition>
    </Teleport>

    <!-- Modal Xác nhận Hủy nhận phòng (3 nút: Đóng / Dơ / Có) -->
    <Teleport to="body">
      <Transition name="modal-fade">
        <div v-if="showUndoCheckinModal"
          class="fixed inset-0 z-[999999] flex items-center justify-center p-4 bg-black/40 backdrop-blur-[1px]"
          @click.self="closeUndoCheckinModal">
          <div
            class="bg-white rounded-2xl shadow-2xl w-full max-w-sm overflow-hidden border border-slate-200 animate-modal-slide">
            <!-- Header -->
            <div class="px-5 py-3.5 flex items-center justify-between text-white"
              :style="{ background: 'var(--pms-custom-theme, #85c2ea)' }">
              <h3 class="text-base font-extrabold text-white tracking-wide">Xác nhận</h3>
              <button @click="closeUndoCheckinModal"
                class="w-7 h-7 rounded-lg bg-white/20 hover:bg-white/30 flex items-center justify-center transition-colors border-none cursor-pointer text-white">
                <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
              </button>
            </div>

            <!-- Body -->
            <div class="px-6 py-6 text-center">
              <p class="text-sm font-bold text-slate-800 leading-relaxed">
                Vui lòng chọn tình trạng phòng sau khi thực hiện "Hủy nhận phòng"
              </p>
            </div>

            <!-- Action Buttons (2 Nút: Dơ / Chờ kiểm tra) -->
            <div class="px-6 pb-6 flex items-center justify-center gap-3">
              <button @click="executeUndoCheckin('dirty')" :disabled="undoCheckinLoading"
                class="flex-1 py-2.5 text-white font-extrabold rounded-xl text-xs transition-all border-none cursor-pointer disabled:opacity-50 shadow-xs"
                :style="{ background: 'var(--pms-custom-theme, #85c2ea)' }">
                Dơ
              </button>
              <button @click="executeUndoCheckin('clean')" :disabled="undoCheckinLoading"
                class="flex-1 py-2.5 text-white font-extrabold rounded-xl text-xs transition-all border-none cursor-pointer disabled:opacity-50 shadow-xs flex items-center justify-center gap-1.5"
                :style="{ background: 'var(--pms-custom-theme, #85c2ea)' }">
                <svg v-if="undoCheckinLoading" class="w-3.5 h-3.5 animate-spin" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                  <path class="opacity-75" fill="currentColor"
                    d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                  </path>
                </svg>
                {{ undoCheckinLoading ? 'Đang...' : 'Chờ kiểm tra' }}
              </button>
            </div>
          </div>
        </div>
      </Transition>
    </Teleport>
    <Teleport to="body">
      <DepositModal
        v-model:show="showDepositModal"
        :booking-id="depositBooking.id"
        :booking-name="depositBooking.name"
        :booking-code="depositBooking.code"
        :payment-methods="depositPaymentMethods"
        :currencies-list="depositCurrencies"
        :department-id="moduleContext === 'frontdesk' ? 'FO' : 'MR'"
        :rooms="depositBooking.rooms"
        v-model:deposits="depositBooking.deposits"
      />
    </Teleport>
    <!-- Room Lock Modal -->
    <Teleport to="body">
      <div v-if="showRoomLockModal" class="fixed inset-0 z-[1000000] flex items-center justify-center bg-slate-900/40 p-4" @click.self="showRoomLockModal = false">
        <div class="w-full max-w-2xl overflow-hidden rounded-xl border border-slate-200 bg-white shadow-2xl animate-modal-slide" :style="{ transform: `translate(${roomLockModalPos.x}px, ${roomLockModalPos.y}px)` }">
          <div class="flex cursor-move select-none items-center justify-between px-4 py-2.5 text-white rounded-t-xl" @mousedown="startRoomLockDrag" :style="{ background: 'var(--pms-custom-theme, #006bdb)', color: 'var(--pms-custom-theme-text, #ffffff)' }">
            <h3 class="text-xs font-semibold uppercase tracking-wide">Thêm khóa {{ roomLockForm.lockType }}</h3>
            <button
              type="button"
              class="w-6 h-6 rounded-md bg-white/20 hover:bg-white/30 flex items-center justify-center transition-colors border-none cursor-pointer text-white"
              title="Đóng (Esc)"
              @click="showRoomLockModal = false"
            >
              <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
              </svg>
            </button>
          </div>
          <div class="grid grid-cols-1 gap-5 p-5 md:grid-cols-2">
            <div class="space-y-4">
              <div>
                <span class="block text-xs font-semibold text-[#000000D9] mb-1">Bắt đầu</span>
                <SingleDatePicker
                  v-model="roomLockForm.startDate"
                  disabled
                  four-digit-year
                  placeholder="dd/mm/yyyy"
                  input-class="!h-8 !bg-slate-100"
                  text-input-class="!font-normal !text-slate-500"
                />
              </div>
              <div>
                <span class="block text-xs font-semibold text-[#000000D9] mb-1">Kết thúc <span class="text-rose-500">*</span></span>
                <SingleDatePicker
                  v-model="roomLockForm.endDate"
                  :min-date="roomLockForm.startDate"
                  :start-date="roomLockForm.startDate || systemDate"
                  four-digit-year
                  placeholder="dd/mm/yyyy"
                  input-class="!h-8 !border-[#F1DD8A] !bg-[#FFF8DB]"
                  text-input-class="!font-semibold !text-[#000000D9]"
                />
              </div>
              <label class="block text-xs font-semibold text-[#000000D9]">Phòng
                <input :value="roomLockForm.room?.room_number || ''" disabled class="mt-1 w-full h-8 cursor-not-allowed rounded-lg border border-slate-200 bg-slate-100 px-3 text-xs font-normal text-slate-500" />
              </label>
            </div>
            <label class="block text-xs font-semibold text-[#000000D9]">Ghi chú <span class="text-rose-500">*</span>
              <textarea v-model="roomLockForm.reason" rows="6" required placeholder="Nhập ghi chú hoặc lý do bảo trì..." class="mt-1 w-full resize-none rounded-lg border border-[#F1DD8A] bg-[#FFF8DB] px-3 py-2 text-xs font-normal text-[#000000D9] placeholder-[#A8B0BF] focus:outline-none focus:ring-1 focus:ring-amber-400"></textarea>
            </label>
          </div>
          <div class="flex justify-end gap-2 border-t bg-slate-50 px-5 py-3 rounded-b-xl">
            <button type="button" class="btn-pms-close h-8 px-4 text-xs font-semibold rounded-lg flex items-center gap-1.5 cursor-pointer" @click="showRoomLockModal = false">
              <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
              </svg>
              Đóng
            </button>
            <button type="button" class="btn-pms-primary h-8 px-4 text-xs font-semibold rounded-lg flex items-center gap-1.5 cursor-pointer" v-feature="['fo.room_lock.create', 'Khóa phòng']" @click="submitRoomLock()">
              <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
              </svg>
              Khóa phòng
            </button>
          </div>
        </div>
      </div>
    </Teleport>    <!-- Room Move Modal -->
    <RoomMoveModal v-if="showRoomMoveModal" :show="showRoomMoveModal" :booking-id="roomMoveBookingId"
      :room-id="roomMoveBookingRoomId" @close="showRoomMoveModal = false" @success="handleRoomMoveSuccess" />

  </div>
</template>

<style scoped>
.room-map-context-menu button:hover {
  background: #dbeafe !important;
  color: #0369a1 !important;
}

.room-map-context-menu .group:hover > div:first-child {
  background: #38bdf8 !important;
  color: #ffffff !important;
}

@keyframes fadeIn {
  from {
    opacity: 0;
    transform: scale(0.97);
  }

  to {
    opacity: 1;
    transform: scale(1);
  }
}

/* Quick Check-In Modal animations */
@keyframes modalSlide {
  from {
    opacity: 0;
    transform: scale(0.93) translateY(20px);
  }

  to {
    opacity: 1;
    transform: scale(1) translateY(0);
  }
}

.animate-modal-slide {
  animation: modalSlide 0.28s cubic-bezier(0.34, 1.56, 0.64, 1) both;
}

.modal-fade-enter-active,
.modal-fade-leave-active {
  transition: opacity 0.2s ease;
}

.modal-fade-enter-from,
.modal-fade-leave-to {
  opacity: 0;
}

@keyframes slideUp {
  from {
    opacity: 0;
    transform: translateY(16px);
  }

  to {
    opacity: 1;
    transform: translateY(0);
  }
}

@keyframes cardEntrance {
  from {
    opacity: 0;
    transform: scale(0.92) translateY(12px);
  }

  to {
    opacity: 1;
    transform: scale(1) translateY(0);
  }
}

.floor-row-animate {
  animation: slideUp 0.6s cubic-bezier(0.16, 1, 0.3, 1) both;
}

.room-card-animate {
  animation: cardEntrance 0.5s cubic-bezier(0.34, 1.56, 0.64, 1) both;
}

.pulse-dot-ring {
  position: relative;
}

.scrollbar-thin::-webkit-scrollbar {
  height: 6px;
  width: 6px;
}

.scrollbar-thin {
  scrollbar-width: thin;
}

.scrollbar-thin::-webkit-scrollbar {
  width: 4px;
}

.scrollbar-thin::-webkit-scrollbar-track {
  background: transparent;
}

.scrollbar-thin::-webkit-scrollbar-thumb {
  background: #97d5ff;
  border-radius: 4px;
}

.scrollbar-thin::-webkit-scrollbar-thumb:hover {
  background: #7bc4ff;
}

/* Popover Cài đặt hiển thị: Trên màn hình lớn (chiều cao >= 650px) hiển thị trọn vẹn không hiện thanh cuộn */
@media (min-height: 650px) {
  .settings-popover-panel {
    max-height: none !important;
  }
  .settings-popover-panel .settings-popover-body {
    overflow-y: visible !important;
    padding-right: 0 !important;
  }
}

.filter-panel-wrapper {
  transition: width 0.45s cubic-bezier(0.16, 1, 0.3, 1), border-color 0.45s ease;
  will-change: width;
}

/* Tooltip Fade-in / Fade-out Transition */
.tooltip-fade-enter-active,
.tooltip-fade-leave-active {
  transition: opacity 0.18s cubic-bezier(0.16, 1, 0.3, 1), transform 0.18s cubic-bezier(0.16, 1, 0.3, 1);
}

.tooltip-fade-enter-from,
.tooltip-fade-leave-to {
  opacity: 0;
  transform: translate(-50%, -96%) scale(0.97) !important;
}

.tooltip-fade-enter-from.translate-y-0,
.tooltip-fade-leave-to.translate-y-0 {
  opacity: 0;
  transform: translate(-50%, 4px) scale(0.97) !important;
}
.room-card-selected {
  /* Keep the operational room colour visible; selection is a light tint + border only. */
  box-shadow: inset 0 0 0 2px #64748b, inset 0 0 0 999px rgba(71, 85, 105, 0.13), 0 2px 8px rgba(71, 85, 105, 0.18);
}

.room-row-selected,
.room-row-selected:hover {
  outline: 2px solid #0284c7 !important;
  outline-offset: -2px;
  box-shadow: inset 0 0 0 999px rgba(2, 132, 199, 0.08) !important;
  position: relative;
  z-index: 5;
}

.room-list-table-container thead th {
  position: sticky !important;
  top: 38px !important;
  z-index: 20 !important;
  background-color: #f8fafc !important;
  box-shadow: inset 0 -1px 0 #cbd5e1, inset 0 1px 0 #cbd5e1 !important;
}
</style>
