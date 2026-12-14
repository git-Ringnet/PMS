<script setup>
import { ref, computed, onMounted, watch, onBeforeUnmount, nextTick, onActivated, onDeactivated } from 'vue'
import { useRoute } from 'vue-router'
import { ROOM_STATUS_ICON_MAP, roomService } from '@/services/room-service'
import { useUiStore } from '@/stores/ui-store'
import { useRoomStore } from '@/stores/room-store'
import RoomIcon from '@/components/RoomIcon.vue'
import { fetchBookings, fetchBookingInitDropdowns, checkInRoomWithConfirmations, unassignRoom, fetchRoomRateCodes, cancelBookingRoom, fetchSystemDate, fetchUserSettings, updateUserSettings, fetchHotelSettings, updateBookingRoom, splitBookingRoom, createBooking, lockRoomMove, unlockRoomMove, checkAvailability } from '@/services/booking-service'
import { fetchCompanies, fetchMarkets, fetchCustomerSources } from '@/services/company-service'
import { bulkUpdateRoomPlanBookingRoomStays, updateRoomPlanBookingRoomStay } from '@/services/room-plan-service'
import CancelReasonModal from './components/CancelReasonModal.vue'
import { useAuthStore } from '@/stores/auth-store'
import { featureAllowed, lockMessage } from '@/utils/screen-features'
import http from '@/services/http'
import echo from '@/services/echo'
import { calculateRoomPlanBookingAmounts, calculateRoomPlanPaymentAmounts, calculateRoomPlanRoomAmounts, resolveRoomPlanBookingNote } from '@/utils/room-plan-amounts.js'
import { resolveRoomPlanStatusIcon } from '@/utils/room-plan-room-status.js'
import { resolveRateCodePrice } from '@/utils/rate-code-pricing.js'
import SingleDatePicker from '@/components/SingleDatePicker.vue'
import { getRoomPlanDateRange, setRoomPlanDateRange } from './room-plan-view-state.js'
import { roomPlanStayRange, markRoomPlanConflicts } from '@/utils/room-plan-conflicts.js'
import { resolveRoomPlanDayUseLayout, arrangeRoomPlanRowItems } from '@/utils/room-plan-day-use-layout.js'
import { resolveRoomPlanNights } from '@/utils/room-plan-nights.js'
import { isRoomPlanVirtualRoomVisible } from '@/utils/room-plan-virtual-room-visibility.js'
import { buildRoomPlanSelectionRectangle } from '@/utils/room-plan-selection.js'
import { normalizeRoomPlanQuickBookingRateCode, resolveRoomPlanQuickBookingBreakfast, resolveRoomPlanQuickBookingRateMode, resolveRoomPlanQuickBookingSelectedRateCode, resolveRoomPlanQuickBookingUnitPrice } from '@/utils/room-plan-quick-booking-pricing.js'
import { standardCheckInTime, standardCheckOutTime, applyStandardStayTimes } from '@/utils/standard-stay-times'
import { statusesSelectableForRoomAssignment } from '@/utils/registration-status'
import { readScreenCache, writeScreenCache } from '@/utils/screen-cache'

const uiStore = useUiStore()
const roomStore = useRoomStore()
const authStore = useAuthStore()
const route = useRoute()

const currentBookingModule = computed(() => {
  if (route.path === '/frontdesk') return 'FO'
  if (route.path === '/housekeeping') return 'HK'
  return 'SALE'
})
const isHousekeepingModule = computed(() => currentBookingModule.value === 'HK')
// Dòng 565 (note 02/12): module Sale không cho phép giao phòng (check in)
const isSaleModule = computed(() => currentBookingModule.value === 'SALE')
const housekeepingAllowedRoomPlanActions = new Set([
  'Khóa phòng OOO',
  'Khóa phòng OOS',
  'Mở khóa phòng'
])

function getRoomPlanBookingRenderKey(booking) {
  const isLock = booking.code === 'LOCK' || booking.isLockRoom
  const id = booking.lockId ?? booking.bookingRoomId ?? booking.code
  return `${isLock ? 'lock' : 'booking-room'}-${id}`
}

const isAdmin = computed(() => {
  const u = authStore.user
  if (!u) return false
  return u.username === 'admin' || u.job_title_code === 'RL001' || u.department_code === 'MGMT'
})

const legendConfigKeys = {
  'Reservation': 'RoomPlan_ColorRoomReservation',
  'Guaranteed': 'RoomPlan_ColorRoomReservation',
  'InHouse': 'RoomPlan_ColorRoomInhouse',
  'Late Checkout': 'RoomPlan_ColorRoomLateCheckout',
  'OOO': 'RoomPlan_ColorOOO',
  'OOS': 'RoomPlan_ColorOOS'
}

const presetColors = [
  '#E3E8C4', '#4a90e2', '#FCF55F', '#107eeb',
  '#97D5FF', '#2ECC71', '#E74C3C', '#F1C40F',
  '#9B59B6', '#1ABC9C', '#34495E', '#FFFFFF'
]

const systemDate = ref(authStore.systemDate || localStorage.getItem('pms_system_date') || '')

// Hsv/Rgb/Hex Helpers
function hsvToRgb(h, s, v) {
  s = s / 100
  v = v / 100
  let r, g, b
  const i = Math.floor(h / 60) % 6
  const f = h / 60 - i
  const p = v * (1 - s)
  const q = v * (1 - f * s)
  const t = v * (1 - (1 - f) * s)
  switch (i) {
    case 0: r = v; g = t; b = p; break
    case 1: r = q; g = v; b = p; break
    case 2: r = p; g = v; b = t; break
    case 3: r = p; g = q; b = v; break
    case 4: r = t; g = p; b = v; break
    case 5: r = v; g = p; b = q; break
  }
  return {
    r: Math.round(r * 255),
    g: Math.round(g * 255),
    b: Math.round(b * 255)
  }
}

function rgbToHsv(r, g, b) {
  r /= 255; g /= 255; b /= 255
  const max = Math.max(r, g, b), min = Math.min(r, g, b)
  let h, s, v = max
  const d = max - min
  s = max === 0 ? 0 : d / max
  if (max === min) {
    h = 0
  } else {
    switch (max) {
      case r: h = (g - b) / d + (g < b ? 6 : 0); break
      case g: h = (b - r) / d + 2; break
      case b: h = (r - g) / d + 4; break
    }
    h /= 6
  }
  return {
    h: Math.round(h * 360),
    s: Math.round(s * 100),
    v: Math.round(v * 100)
  }
}

function hexToRgb(hex) {
  hex = hex.replace(/^#/, '')
  if (hex.length === 3) {
    hex = hex.split('').map(c => c + c).join('')
  }
  const num = parseInt(hex, 16)
  return {
    r: (num >> 16) & 255,
    g: (num >> 8) & 255,
    b: num & 255
  }
}

function rgbToHex(r, g, b) {
  const toHex = (c) => {
    const h = Math.max(0, Math.min(255, c)).toString(16)
    return h.length === 1 ? '0' + h : h
  }
  return '#' + toHex(r) + toHex(g) + toHex(b)
}

function toLocalDateStr(dateVal) {
  if (!dateVal) return ''
  if (typeof dateVal === 'string' && !dateVal.includes('T') && !dateVal.includes('Z') && !dateVal.includes('+')) {
    return dateVal.substring(0, 10)
  }
  const d = new Date(dateVal)
  if (isNaN(d.getTime())) return ''
  const year = d.getFullYear()
  const month = String(d.getMonth() + 1).padStart(2, '0')
  const day = String(d.getDate()).padStart(2, '0')
  return `${year}-${month}-${day}`
}

const showColorPicker = ref(false)
const pickerPosition = ref({ top: 0, left: 0 })
const selectedLegendForColor = ref(null)
const tempColorValue = ref('#ffffff')
const savingColor = ref(false)
const colorPickerRef = ref(null)
const colorAreaRef = ref(null)

const hue = ref(0)
const saturation = ref(100)
const value = ref(100)
const alpha = ref(100)

const computedRgb = computed(() => hsvToRgb(hue.value, saturation.value, value.value))
const computedHex = computed(() => rgbToHex(computedRgb.value.r, computedRgb.value.g, computedRgb.value.b))

const pickerPresets = [
  '#D32F2F', '#F57C00', '#FBC02D', '#5D4037', '#7CB342', '#388E3C', '#8E24AA', '#5E35B1',
  '#1E88E5', '#00ACC1', '#00897B', '#000000', '#424242', '#9E9E9E', '#E0E0E0', '#FFFFFF'
]

const emit = defineEmits(['loading', 'edit-booking'])

const getInitialDates = () => {
  const targetSysDate = authStore.systemDate || localStorage.getItem('pms_system_date')
  let start
  if (targetSysDate) {
    const parts = String(targetSysDate).split('-')
    if (parts.length === 3) {
      start = new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]))
    } else {
      start = new Date()
    }
  } else {
    start = new Date()
  }

  // Khôi phục giai đoạn đang xem từ bộ nhớ RAM khi chuyển đổi giữa các tab SPA (theo Dòng 8)
  const savedState = getRoomPlanDateRange()
  let end
  if (savedState) {
    const sParts = savedState.startDate.split('-')
    const eParts = savedState.endDate.split('-')
    start = new Date(Number(sParts[0]), Number(sParts[1]) - 1, Number(sParts[2]))
    end = new Date(Number(eParts[0]), Number(eParts[1]) - 1, Number(eParts[2]))
  } else {
    end = new Date(start)
    end.setDate(start.getDate() + 29)
  }
  
  const format = (d) => {
    const y = d.getFullYear()
    const m = String(d.getMonth() + 1).padStart(2, '0')
    const dd = String(d.getDate()).padStart(2, '0')
    return `${y}-${m}-${dd}`
  }
  
  const formatDMY = (d) => {
    const y = d.getFullYear()
    const m = String(d.getMonth() + 1).padStart(2, '0')
    const dd = String(d.getDate()).padStart(2, '0')
    return `${dd}/${m}/${y}`
  }
  
  return {
    start,
    end,
    startStr: format(start),
    endStr: format(end),
    rangeText: `${formatDMY(start)} ~ ${formatDMY(end)}`
  }
}

const initDates = getInitialDates()

// Filter states
const dateRangeText = ref(initDates.rangeText)
const selectedRoomTypes = ref([])
const tempSelectedRoomTypes = ref([])
const showRoomTypePopover = ref(false)
const roomTypeSearchQuery = ref('')

// Date selection popover states
const endDate = ref(initDates.end)
const showDatePickerPopover = ref(false)
const tempStartDateStr = ref(initDates.startStr)
const tempEndDateStr = ref(initDates.endStr)

// Search & filter states
const showFilterDrawer = ref(false)
const selectedStatuses = ref([])
const selectedCompanies = ref([])
const tempSelectedStatuses = ref([])
const tempSelectedCompanies = ref([])
const showCompanyFilterDropdown = ref(false)
const companySearchQuery = ref('')
const allCompanies = ref([])

// Quick booking modal states
const showQuickBookingModal = ref(false)
const quickBookingModalPosition = ref(null)
const quickBookingDragState = ref(null)
let quickBookingDragFrame = null
const rateCodes = ref([])
const standardRates = ref([])
const allMarkets = ref([])
const allCustomerSources = ref([])
const registrationStatuses = ref([])
const quickBookingCompanySearch = ref('')
const showQuickBookingCompanyDropdown = ref(false)
const quickBookingDefaultCompanyId = ref(null)
const quickBookingUseConfiguredPricePerRoom = ref(false)
const quickBookingRateSource = ref('standard')
const quickBookingHasManualRate = ref(false)
const quickBookingRateInput = ref('')
const quickBookingForm = ref({
  company: '',
  companyId: null,
  marketId: null,
  customerSourceId: null,
  marketSegment: 'Free Individual Traveler',
  sourceCode: 'Free Individual Traveler',
  bookingName: 'Walkin Guest',
  registrationStatusId: null,
  rateCode: '',
  rate: '890000'
})
const selectedQuickBookingRateCode = computed(() => {
  const rateCode = resolveRoomPlanQuickBookingSelectedRateCode({
    rateCode: quickBookingForm.value.rateCode,
    rateCodes: rateCodes.value,
  })
  if (!rateCode) return null
  return rateCodes.value.find(item => normalizeRoomPlanQuickBookingRateCode(item.Ma ?? item.code) === rateCode) || null
})
const selectedQuickBookingRateCodeValue = computed(() => {
  const selected = selectedQuickBookingRateCode.value
  return selected ? normalizeRoomPlanQuickBookingRateCode(selected.Ma ?? selected.code) : null
})

const isQuickBookingDailyRate = computed(() => Boolean(selectedQuickBookingRateCode.value?.IsDaily))
const isQuickBookingRateEditable = computed(() => !selectedQuickBookingRateCode.value)
const quickBookingRateLabel = computed(() =>
  isQuickBookingDailyRate.value ? 'Rate (đêm đầu / 1 phòng)' : 'Rate (1 đêm / 1 phòng)'
)
const isQuickBookingRateCodeEmpty = computed(() => {
  return !selectedQuickBookingRateCode.value
})

function clearQuickBookingRateCode() {
  quickBookingForm.value.rateCode = ''
  calculateQuickBookingPrice()
}

function formatQuickBookingRate(val) {
  if (val === '' || val === null || val === undefined) return ''
  return Number(val || 0).toLocaleString('en-US', { maximumFractionDigits: 2 })
}

function normalizeQuickBookingRate(value) {
  const raw = String(value || '').replace(/,/g, '').replace(/[^0-9.]/g, '')
  const [integerPart = '', ...decimalParts] = raw.split('.')
  const decimalPart = decimalParts.join('').slice(0, 2)
  return decimalParts.length > 0 ? `${integerPart}.${decimalPart}` : integerPart
}

function formatQuickBookingRateInput(value) {
  if (value === '' || value === '.') return value
  const [rawInteger = '', decimalPart] = value.split('.')
  const integerPart = rawInteger.replace(/^0+(?=\d)/, '') || '0'
  const formattedInteger = integerPart.replace(/\B(?=(\d{3})+(?!\d))/g, ',')
  return decimalPart === undefined ? formattedInteger : `${formattedInteger}.${decimalPart}`
}

function rateInputCaretIndex(formattedValue, meaningfulChars) {
  if (meaningfulChars <= 0) return 0
  let seen = 0
  for (let index = 0; index < formattedValue.length; index++) {
    if (/\d|\./.test(formattedValue[index])) seen++
    if (seen >= meaningfulChars) return index + 1
  }
  return formattedValue.length
}

function setQuickBookingRate(value) {
  quickBookingForm.value.rate = Number(value) || 0
  quickBookingRateInput.value = formatQuickBookingRate(quickBookingForm.value.rate)
}

function handleQuickBookingRateInput(event) {
  const sourceValue = String(event.target.value || '')
  const meaningfulChars = normalizeQuickBookingRate(sourceValue.slice(0, event.target.selectionStart ?? sourceValue.length)).length
  const normalized = normalizeQuickBookingRate(sourceValue)
  const formatted = formatQuickBookingRateInput(normalized)
  quickBookingRateSource.value = 'manual'
  quickBookingHasManualRate.value = normalized !== '' && normalized !== '.'
  quickBookingUseConfiguredPricePerRoom.value = false
  quickBookingRateInput.value = formatted
  quickBookingForm.value.rate = normalized === '' || normalized === '.' ? 0 : Number(normalized)
  nextTick(() => {
    event.target.setSelectionRange(rateInputCaretIndex(formatted, meaningfulChars), rateInputCaretIndex(formatted, meaningfulChars))
  })
}

function focusQuickBookingRate(event) {
  event.target.select()
}

function blurQuickBookingRate() {
  setQuickBookingRate(quickBookingForm.value.rate)
}

function clearQuickBookingManualRate() {
  quickBookingHasManualRate.value = false
  calculateQuickBookingPrice()
}

const quickBookingModalStyle = computed(() => {
  const position = quickBookingModalPosition.value || { x: 0, y: 0 }
  return {
    left: '50%',
    top: '50%',
    transform: `translate(calc(-50% + ${position.x}px), calc(-50% + ${position.y}px))`
  }
})

function startQuickBookingDrag(event) {
  if (event.button !== 0) return
  const modal = event.currentTarget?.parentElement
  if (!modal) return

  const rect = modal.getBoundingClientRect()
  const baseLeft = (window.innerWidth - rect.width) / 2
  const baseTop = (window.innerHeight - rect.height) / 2
  const currentPosition = quickBookingModalPosition.value || { x: 0, y: 0 }
  quickBookingDragState.value = {
    modal,
    offsetX: event.clientX - (baseLeft + currentPosition.x),
    offsetY: event.clientY - (baseTop + currentPosition.y),
    baseLeft,
    baseTop,
    width: rect.width,
    height: rect.height,
    clientX: event.clientX,
    clientY: event.clientY,
    nextPosition: currentPosition
  }
  modal.style.willChange = 'transform'
  event.preventDefault()
  window.addEventListener('mousemove', moveQuickBookingDrag)
  window.addEventListener('mouseup', stopQuickBookingDrag)
}

function moveQuickBookingDrag(event) {
  if (!quickBookingDragState.value) return
  const state = quickBookingDragState.value
  state.clientX = event.clientX
  state.clientY = event.clientY

  if (quickBookingDragFrame) return
  quickBookingDragFrame = requestAnimationFrame(() => {
    const nextX = state.clientX - state.offsetX
    const nextY = state.clientY - state.offsetY
    const maxLeft = Math.max(0, window.innerWidth - state.width)
    const maxTop = Math.max(0, window.innerHeight - state.height)
    const clampedLeft = Math.min(Math.max(0, nextX), maxLeft)
    const clampedTop = Math.min(Math.max(0, nextY), maxTop)
    state.nextPosition = {
      x: clampedLeft - state.baseLeft,
      y: clampedTop - state.baseTop
    }
    state.modal.style.transform = `translate(calc(-50% + ${state.nextPosition.x}px), calc(-50% + ${state.nextPosition.y}px))`
    quickBookingDragFrame = null
  })
}

function stopQuickBookingDrag() {
  if (quickBookingDragState.value?.nextPosition) {
    quickBookingModalPosition.value = quickBookingDragState.value.nextPosition
    quickBookingDragState.value.modal.style.willChange = ''
  }
  quickBookingDragState.value = null
  if (quickBookingDragFrame) {
    cancelAnimationFrame(quickBookingDragFrame)
    quickBookingDragFrame = null
  }
  window.removeEventListener('mousemove', moveQuickBookingDrag)
  window.removeEventListener('mouseup', stopQuickBookingDrag)
}

// Lock room modal states
const showLockRoomModal = ref(false)
const lockRoomType = ref('OOO') // 'OOO' | 'OOS'
const lockRoomForm = ref({
  note: ''
})
const lockRoomModalPosition = ref(null)
const lockRoomDragState = ref(null)
let lockRoomDragFrame = null

const lockRoomModalStyle = computed(() => {
  const position = lockRoomModalPosition.value || { x: 0, y: 0 }
  return {
    left: '50%',
    top: '50%',
    transform: `translate(calc(-50% + ${position.x}px), calc(-50% + ${position.y}px))`
  }
})

function startLockRoomDrag(event) {
  if (event.button !== 0) return
  const modal = event.currentTarget?.parentElement
  if (!modal) return

  const rect = modal.getBoundingClientRect()
  const baseLeft = (window.innerWidth - rect.width) / 2
  const baseTop = (window.innerHeight - rect.height) / 2
  const currentPosition = lockRoomModalPosition.value || { x: 0, y: 0 }
  lockRoomDragState.value = {
    modal,
    offsetX: event.clientX - (baseLeft + currentPosition.x),
    offsetY: event.clientY - (baseTop + currentPosition.y),
    baseLeft,
    baseTop,
    width: rect.width,
    height: rect.height,
    clientX: event.clientX,
    clientY: event.clientY,
    nextPosition: currentPosition
  }
  modal.style.willChange = 'transform'
  event.preventDefault()
  window.addEventListener('mousemove', moveLockRoomDrag)
  window.addEventListener('mouseup', stopLockRoomDrag)
}

function moveLockRoomDrag(event) {
  if (!lockRoomDragState.value) return
  const state = lockRoomDragState.value
  state.clientX = event.clientX
  state.clientY = event.clientY

  if (lockRoomDragFrame) return
  lockRoomDragFrame = requestAnimationFrame(() => {
    const nextX = state.clientX - state.offsetX
    const nextY = state.clientY - state.offsetY
    const maxLeft = Math.max(0, window.innerWidth - state.width)
    const maxTop = Math.max(0, window.innerHeight - state.height)
    const clampedLeft = Math.min(Math.max(0, nextX), maxLeft)
    const clampedTop = Math.min(Math.max(0, nextY), maxTop)
    state.nextPosition = {
      x: clampedLeft - state.baseLeft,
      y: clampedTop - state.baseTop
    }
    state.modal.style.transform = `translate(calc(-50% + ${state.nextPosition.x}px), calc(-50% + ${state.nextPosition.y}px))`
    lockRoomDragFrame = null
  })
}

function stopLockRoomDrag() {
  if (lockRoomDragState.value?.nextPosition) {
    lockRoomModalPosition.value = lockRoomDragState.value.nextPosition
    lockRoomDragState.value.modal.style.willChange = ''
  }
  lockRoomDragState.value = null
  if (lockRoomDragFrame) {
    cancelAnimationFrame(lockRoomDragFrame)
    lockRoomDragFrame = null
  }
  window.removeEventListener('mousemove', moveLockRoomDrag)
  window.removeEventListener('mouseup', stopLockRoomDrag)
}

// Cell selections state
const selectedCells = ref([])
const isDragSelecting = ref(false)
const dragSelectionStart = ref(null) // { roomIdx, dayIdx, roomNo }
const initialSelectedCells = ref([])
const selectionDragMoved = ref(false)
const selectionDragBlockedMessage = ref('')
let selectionGroupCounter = 0
const selectionResizeState = ref(null)

// Resize state
const resizeState = ref(null)
const batchResizeState = ref(null)
const selectedBookingRoomIds = ref([])
let suppressBookingClick = false

// Drag and drop & Splitting Room states
const draggedBooking = ref(null)
const draggedBookingRect = ref(null)
const dragGhostY = ref(0)
const dragSourceStartIdx = ref(null)
const dragSourceEndIdx = ref(null)
const dragSourceRoom = ref(null)
const roomPlanScrollContainer = ref(null)
const dragTopZoneHeight = ref(0)

let dragBoundsCache = null
let lastGhostCellKey = null
let lastGhostTop = null
let dragGhostElement = null
let isPointerDraggingBooking = false
let bookingPointerPending = null
const splittingBooking = ref(null)
const splitIndex = ref(-1)

function saveRoomTypeSelection() {
  selectedRoomTypes.value = [...tempSelectedRoomTypes.value]
  showRoomTypePopover.value = false
}

function closeRoomTypePopover() {
  showRoomTypePopover.value = false
}

const ROOM_PLAN_SCROLL_TOP_KEY = 'pms_roomplan_scroll_top'
const ROOM_PLAN_SCROLL_LEFT_KEY = 'pms_roomplan_scroll_left'
const ROOM_PLAN_START_DATE_KEY = 'pms_roomplan_start_date'
const ROOM_PLAN_END_DATE_KEY = 'pms_roomplan_end_date'

let isRestoringPlanScroll = true
let planScrollRestoreAttempts = 0
const MAX_PLAN_SCROLL_ATTEMPTS = 30
let roomPlanScrollSaveTimeout = null
// Dòng 311: vị trí cuộn mới nhất do người dùng cuộn (ghi ngay, không chờ debounce) để lưu lúc rời trang.
let lastPlanScroll = null

function handleRoomPlanScroll(event) {
  hideTooltip()
  if (isRestoringPlanScroll) return
  const target = event?.target
  if (target && typeof target.scrollTop === 'number' && target.isConnected) {
    lastPlanScroll = { top: target.scrollTop, left: target.scrollLeft }
  }
  clearTimeout(roomPlanScrollSaveTimeout)
  roomPlanScrollSaveTimeout = setTimeout(() => {
    if (roomPlanScrollContainer.value && !isRestoringPlanScroll) {
      sessionStorage.setItem(ROOM_PLAN_SCROLL_TOP_KEY, String(roomPlanScrollContainer.value.scrollTop))
      sessionStorage.setItem(ROOM_PLAN_SCROLL_LEFT_KEY, String(roomPlanScrollContainer.value.scrollLeft))
    }
  }, 100)
}

function restoreRoomPlanScrollPosition() {
  const savedTopRaw = sessionStorage.getItem(ROOM_PLAN_SCROLL_TOP_KEY)
  const savedLeftRaw = sessionStorage.getItem(ROOM_PLAN_SCROLL_LEFT_KEY)
  if (savedTopRaw === null && savedLeftRaw === null) {
    isRestoringPlanScroll = false
    return
  }
  const targetTop = savedTopRaw !== null ? Math.max(0, Number(savedTopRaw)) : 0
  const targetLeft = savedLeftRaw !== null ? Math.max(0, Number(savedLeftRaw)) : 0

  isRestoringPlanScroll = true
  planScrollRestoreAttempts = 0

  const attemptApply = () => {
    const el = roomPlanScrollContainer.value
    if (!el) {
      if (planScrollRestoreAttempts < MAX_PLAN_SCROLL_ATTEMPTS) {
        planScrollRestoreAttempts++
        setTimeout(attemptApply, 60)
      } else {
        isRestoringPlanScroll = false
      }
      return
    }

    const maxScrollY = Math.max(0, el.scrollHeight - el.clientHeight)
    const maxScrollX = Math.max(0, el.scrollWidth - el.clientWidth)

    // Nếu targetTop > 0 mà chiều cao thực tế chưa nở đủ (maxScrollY chưa đến targetTop) và chưa hết số lần thử
    if (targetTop > 0 && maxScrollY < Math.min(targetTop, 50) && planScrollRestoreAttempts < MAX_PLAN_SCROLL_ATTEMPTS) {
      planScrollRestoreAttempts++
      setTimeout(attemptApply, 80)
      return
    }

    if (savedTopRaw !== null) el.scrollTop = targetTop
    if (savedLeftRaw !== null) el.scrollLeft = targetLeft

    requestAnimationFrame(() => {
      if (el) {
        if (savedTopRaw !== null) el.scrollTop = targetTop
        if (savedLeftRaw !== null) el.scrollLeft = targetLeft
      }
      setTimeout(() => {
        isRestoringPlanScroll = false
      }, 150)
    })
  }

  nextTick(attemptApply)
}

// Dòng 311 (note 03/12): Kế hoạch phòng nằm trong Sơ đồ phòng được KeepAlive giữ lại. Chuyển qua Trả phòng,
// Tìm kiếm chung, Sang ngày, Báo cáo... trang bị tách khỏi DOM, trình duyệt đưa vùng cuộn về 0 và khi quay lại
// trang không mount lại. Lúc onDeactivated chạy trang đã bị tách (scrollTop = 0) nên lưu vị trí người dùng
// cuộn gần nhất, bỏ qua sự kiện cuộn về 0 lúc trang ẩn, trả lại khi quay lại.
onDeactivated(() => {
  clearTimeout(roomPlanScrollSaveTimeout)
  if (lastPlanScroll && !isRestoringPlanScroll) {
    sessionStorage.setItem(ROOM_PLAN_SCROLL_TOP_KEY, String(lastPlanScroll.top))
    sessionStorage.setItem(ROOM_PLAN_SCROLL_LEFT_KEY, String(lastPlanScroll.left))
  }
  isRestoringPlanScroll = true
})

onActivated(() => {
  restoreRoomPlanScrollPosition()
})

function saveDateRange() {
  const startParts = String(tempStartDateStr.value).split('-')
  const endParts = String(tempEndDateStr.value).split('-')
  let start, end
  if (startParts.length === 3 && endParts.length === 3) {
    start = new Date(Number(startParts[0]), Number(startParts[1]) - 1, Number(startParts[2]))
    end = new Date(Number(endParts[0]), Number(endParts[1]) - 1, Number(endParts[2]))
  } else {
    start = new Date(tempStartDateStr.value)
    end = new Date(tempEndDateStr.value)
  }
  if (isNaN(start.getTime()) || isNaN(end.getTime())) {
    uiStore.showToast('Định dạng ngày không hợp lệ', 'error')
    return
  }
  if (start.getTime() > end.getTime()) {
    uiStore.showToast('Ngày bắt đầu không được lớn hơn ngày kết thúc', 'warning')
    return
  }
  startDate.value = start
  endDate.value = end
  dateRangeText.value = `${formatDateToDMY(formatDateStr(start))} ~ ${formatDateToDMY(formatDateStr(end))}`
  // Lưu vào in-memory view-state (giữ nguyên khi chuyển màn hình; reload F5 tự động về mặc định theo Dòng 8)
  setRoomPlanDateRange(formatDateStr(start), formatDateStr(end))
  sessionStorage.removeItem(ROOM_PLAN_START_DATE_KEY)
  sessionStorage.removeItem(ROOM_PLAN_END_DATE_KEY)
  showDatePickerPopover.value = false
}

async function loadCompanies() {
  try {
    const res = await fetchCompanies({ limit: 1000 })
    if (res && res.data && res.data.success && res.data.data) {
      allCompanies.value = res.data.data
    }
  } catch (err) {
    console.error('Failed to load companies:', err)
  }
}

async function loadRateCodes() {
  try {
    const res = await fetchRoomRateCodes()
    if (res && res.data && res.data.data) {
      rateCodes.value = res.data.data
    } else if (res && res.data) {
      rateCodes.value = res.data
    }
  } catch (err) {
    console.error('Failed to load rate codes:', err)
  }
}

function openFilterDrawer() {
  tempSelectedStatuses.value = [...selectedStatuses.value]
  tempSelectedCompanies.value = [...selectedCompanies.value]
  tempSelectedRoomTypes.value = [...selectedRoomTypes.value]
  showFilterDrawer.value = true
}

function applyFilters() {
  hideTooltip()
  selectedStatuses.value = [...tempSelectedStatuses.value]
  selectedCompanies.value = [...tempSelectedCompanies.value]
  selectedRoomTypes.value = [...tempSelectedRoomTypes.value]
  showFilterDrawer.value = false
}

function clearFilters() {
  hideTooltip()
  tempSelectedStatuses.value = []
  tempSelectedCompanies.value = []
  tempSelectedRoomTypes.value = []
  selectedStatuses.value = []
  selectedCompanies.value = []
  selectedRoomTypes.value = []
}

const companyFilterData = computed(() => {
  const list = []
  
  allCompanies.value.forEach(c => {
    const name = c.name || c.company_name || c.trading_name || c.code
    if (name && !list.includes(name)) {
      list.push(name)
    }
  })

  // Fallback from loaded bookings
  if (bookings.value) {
    bookings.value.forEach(b => {
      if (b.company && !list.includes(b.company)) {
        list.push(b.company)
      }
    })
  }

  const sortedList = list.sort((a, b) => a.localeCompare(b))

  const query = removeVietnameseTones(companySearchQuery.value.toLowerCase().trim())
  const matched = sortedList.filter(name => {
    return removeVietnameseTones(name.toLowerCase()).includes(query)
  })

  // Display selected ones first, then limit others matching the query to 20 items
  const finalSet = new Set()
  tempSelectedCompanies.value.forEach(name => {
    finalSet.add(name)
  })

  let addedCount = 0
  const LIMIT = 20
  for (const name of matched) {
    if (!finalSet.has(name)) {
      if (addedCount < LIMIT) {
        finalSet.add(name)
        addedCount++
      }
    }
  }

  return {
    items: Array.from(finalSet),
    totalMatched: matched.length,
    hasMore: matched.length > LIMIT
  }
})

const displayCompanies = computed(() => companyFilterData.value.items)

const quickBookingCompanyNames = computed(() => {
  const seen = new Set()
  return (allCompanies.value || [])
    .filter(isQuickBookingCompanyActive)
    .map(company => company.name || company.company_name || company.trading_name || company.code)
    .filter(Boolean)
    .filter(name => {
      const key = String(name).toLocaleLowerCase()
      if (seen.has(key)) return false
      seen.add(key)
      return true
    })
})

const filteredQuickBookingCompanies = computed(() => {
  const query = removeVietnameseTones(quickBookingCompanySearch.value.toLowerCase().trim())
  
  if (!query) {
    return quickBookingCompanyNames.value
  }
  
  return quickBookingCompanyNames.value.filter(cName => removeVietnameseTones(String(cName).toLowerCase()).includes(query))
})

function selectQuickBookingCompany(cName) {
  showQuickBookingCompanyDropdown.value = false

  const co = allCompanies.value.find(c => {
    const name = c.name || c.company_name || c.trading_name || c.code
    return isQuickBookingCompanyActive(c)
      && name && String(name).toLowerCase() === String(cName).toLowerCase()
  })

  if (co) {
    applyQuickBookingCompany(co)
  }
}

function applyQuickBookingCompany(company) {
  const companyName = company.name || company.company_name || company.trading_name || company.code || ''
  quickBookingForm.value.company = companyName
  quickBookingCompanySearch.value = companyName
  quickBookingForm.value.companyId = company.id

  if (company.market_id) quickBookingForm.value.marketId = company.market_id
  else if (company.market?.id) quickBookingForm.value.marketId = company.market.id

  if (company.customer_source_id) quickBookingForm.value.customerSourceId = company.customer_source_id
  else if (company.customer_source?.id) quickBookingForm.value.customerSourceId = company.customer_source.id

  if (quickBookingRateSource.value !== 'manual') {
    quickBookingForm.value.rateCode = resolveRoomPlanQuickBookingSelectedRateCode({
      rateCode: company.rate_code,
      rateCodes: rateCodes.value,
    }) || ''
    calculateQuickBookingPrice()
  }
}

function getConfiguredQuickBookingCompany() {
  const companyId = Number(quickBookingDefaultCompanyId.value)
  if (!Number.isInteger(companyId) || companyId < 1) return null

  return allCompanies.value.find(company =>
    Number(company.id) === companyId && isQuickBookingCompanyActive(company)
  ) || null
}

function isQuickBookingCompanyActive(company) {
  return company?.is_active === true || Number(company?.is_active) === 1
}

function handleQuickBookingCompanyInput() {
  showQuickBookingCompanyDropdown.value = true
  quickBookingForm.value.company = quickBookingCompanySearch.value
  const query = quickBookingCompanySearch.value.trim().toLowerCase()
  if (!query) {
    quickBookingForm.value.companyId = null
    return
  }

  const co = allCompanies.value.find(c => {
    const name = c.name || c.company_name || c.trading_name || c.code
    return isQuickBookingCompanyActive(c)
      && name && String(name).toLowerCase() === query
  })

  if (co) {
    applyQuickBookingCompany(co)
  } else {
    quickBookingForm.value.companyId = null
  }
}

function clearQuickBookingCompany() {
  quickBookingCompanySearch.value = ''
  quickBookingForm.value.company = ''
  quickBookingForm.value.companyId = null
  showQuickBookingCompanyDropdown.value = false
}

watch(showRoomTypePopover, (isOpen) => {
  if (isOpen) {
    tempSelectedRoomTypes.value = [...selectedRoomTypes.value]
    roomTypeSearchQuery.value = ''
  }
})

const isAllSelected = computed({
  get: () => {
    if (roomTypes.value.length === 0) return false
    return roomTypes.value.every(t => tempSelectedRoomTypes.value.includes(t.code))
  },
  set: (val) => {
    if (val) {
      tempSelectedRoomTypes.value = roomTypes.value.map(t => t.code)
    } else {
      tempSelectedRoomTypes.value = []
    }
  }
})

const filteredRoomTypesList = computed(() => {
  const query = removeVietnameseTones(roomTypeSearchQuery.value.toLowerCase().trim())
  if (!query) return roomTypes.value
  return roomTypes.value.filter(t => {
    const nameClean = removeVietnameseTones(t.name).toLowerCase()
    const codeClean = removeVietnameseTones(t.code).toLowerCase()
    return nameClean.includes(query) || codeClean.includes(query)
  })
})

const showNights = ref(true)
const showNotes = ref(true)
const startDate = ref(initDates.start)
const activeGroupSetting = ref('Phòng') // 'Loại phòng' | 'Dạng phòng' | 'Tầng' | 'Phòng'
const settingsLoaded = ref(false) // Tránh auto-save khi đang load settings lần đầu
const hotelSettings = ref(null)
// Giờ nhận/trả phòng tiêu chuẩn theo cấu hình khách sạn (dùng khi phòng chưa có giờ).
watch(hotelSettings, settings => applyStandardStayTimes(settings || {}), { flush: 'sync' })
const showPlanSettings = ref(false)
const showWaitingList = ref(false)
const searchInput = ref('')
const activeSearchQuery = ref('')

function handleSearchTrigger() {
  activeSearchQuery.value = searchInput.value
}

function handleClearSearch() {
  searchInput.value = ''
  activeSearchQuery.value = ''
}

function removeVietnameseTones(str) {
  if (!str) return ''
  return str
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .replace(/đ/g, 'd')
    .replace(/Đ/g, 'D')
}

function isBookingMatched(bk) {
  if (!activeSearchQuery.value) return true
  const query = removeVietnameseTones(activeSearchQuery.value.toLowerCase().trim())
  
  const nameClean = removeVietnameseTones(bk.name || '').toLowerCase()
  const codeClean = removeVietnameseTones(bk.code || '').toLowerCase()
  const guestClean = removeVietnameseTones(bk.guestName || '').toLowerCase()
  const companyClean = removeVietnameseTones(bk.company || '').toLowerCase()
  
  return nameClean.includes(query) || 
         codeClean.includes(query) || 
         guestClean.includes(query) ||
         companyClean.includes(query)
}

function formatDateStr(d) {
  const yyyy = d.getFullYear()
  const mm = String(d.getMonth() + 1).padStart(2, '0')
  const dd = String(d.getDate()).padStart(2, '0')
  return `${yyyy}-${mm}-${dd}`
}

function formatDateToDMY(dateStr) {
  if (!dateStr) return ''
  const localDate = toLocalDateStr(dateStr)
  if (!localDate) return dateStr
  const parts = localDate.split('-')
  if (parts.length === 3) {
    return `${parts[2]}/${parts[1]}/${parts[0]}`
  }
  return dateStr
}

const waitlistStartDate = ref(new Date())
const waitlistEndDate = ref(new Date())

watch(showWaitingList, (newVal) => {
  if (newVal) {
    if (startDate.value) waitlistStartDate.value = new Date(startDate.value)
    if (endDate.value) waitlistEndDate.value = new Date(endDate.value)
  }
})

watch([startDate, endDate], ([newStart, newEnd]) => {
  if (newStart) waitlistStartDate.value = new Date(newStart)
  if (newEnd) waitlistEndDate.value = new Date(newEnd)
}, { immediate: true })

const showWaitlistDatePickerPopover = ref(false)
const tempWaitlistStartDateStr = ref('')
const tempWaitlistEndDateStr = ref('')

const waitlistDateRangeText = computed(() => {
  const start = formatDateToDMY(formatDateStr(waitlistStartDate.value))
  const end = formatDateToDMY(formatDateStr(waitlistEndDate.value))
  return `${start} ~ ${end}`
})

function toggleWaitlistDatePickerPopover() {
  showWaitlistDatePickerPopover.value = !showWaitlistDatePickerPopover.value
  if (showWaitlistDatePickerPopover.value) {
    tempWaitlistStartDateStr.value = formatDateStr(waitlistStartDate.value)
    tempWaitlistEndDateStr.value = formatDateStr(waitlistEndDate.value)
  }
}

function closeWaitlistDatePickerPopover() {
  showWaitlistDatePickerPopover.value = false
}

function saveWaitlistDateRange() {
  if (tempWaitlistStartDateStr.value) {
    waitlistStartDate.value = new Date(tempWaitlistStartDateStr.value)
  }
  if (tempWaitlistEndDateStr.value) {
    waitlistEndDate.value = new Date(tempWaitlistEndDateStr.value)
  }
  showWaitlistDatePickerPopover.value = false
}

const waitingListItems = computed(() => {
  if (!waitlistStartDate.value || !waitlistEndDate.value) return []
  const startStr = formatDateStr(waitlistStartDate.value)
  const endStr = formatDateStr(waitlistEndDate.value)

  return bookings.value.filter(b => {
    if (b.code === 'LOCK') return false
    const isUnassigned = b.isVirtual || !b.room || b.room === 'PM' || b.room === 'Chưa gán' || (typeof b.room === 'number' && b.room < 0)
    const regName = (b.registrationStatusName || '').toLowerCase()
    const isWaitingStatus = regName.includes('wait') || regName.includes('chờ')

    if (!isUnassigned && !isWaitingStatus) return false
    if (!b.checkIn) return false

    const inDateStr = b.checkIn.split(' ')[0]
    return inDateStr >= startStr && inDateStr <= endStr
  }).map(b => {
    const inDate = b.checkIn ? b.checkIn.split(' ')[0] : ''
    const outDate = b.checkOut ? b.checkOut.split(' ')[0] : ''
    return {
      guestName: b.guestName || b.name || 'Mr. Guest',
      checkIn: inDate ? formatDateToDMY(inDate) : '',
      checkOut: outDate ? formatDateToDMY(outDate) : '',
      type: b.typeClass || 'DLXT'
    }
  })
})

// Vietnamese weekdays mapping
const weekDays = ['CN', 'T2', 'T3', 'T4', 'T5', 'T6', 'T7']

// Legend items
const legends = [
  { name: 'OOO', class: 'bg-[repeating-linear-gradient(-45deg,#3b82f6,#3b82f6_5px,#60a5fa_5px,#60a5fa_10px)] text-black border-blue-400' },
  { name: 'OOS', class: 'bg-[repeating-linear-gradient(-45deg,#94a3b8,#94a3b8_5px,#cbd5e1_5px,#cbd5e1_10px)] text-black border-slate-400' },
  { name: 'InHouse', class: '' },
  { name: 'Reservation', class: '' },
  { name: 'Late Checkout', class: '' },
  { name: 'Guaranteed', class: '' },
  { name: 'Waiting', class: '' },
  { name: 'Allotment', class: '' }
]

const roomStatusLegends = [
  { name: 'OOO', label: 'OOO', class: 'bg-[repeating-linear-gradient(-45deg,#3b82f6,#3b82f6_5px,#60a5fa_5px,#60a5fa_10px)] text-black border-blue-400' },
  { name: 'OOS', label: 'OOS', class: 'bg-[repeating-linear-gradient(-45deg,#94a3b8,#94a3b8_5px,#cbd5e1_5px,#cbd5e1_10px)] text-black border-slate-400' },
  { name: 'InHouse', label: 'InHouse', class: '' },
  { name: 'Reservation', label: 'Reservation', class: '' },
  { name: 'Late Checkout', label: 'Late Checkout', class: '' }
]

const registrationStatusLegends = [
  { name: 'Guaranteed', label: 'Guaranteed' },
  { name: 'Waiting', label: 'Waiting' },
  { name: 'Allotment', label: 'Allotment' }
]

// Generate columns for the timeline based on startDate -> endDate range
const days = computed(() => {
  const list = []
  const start = new Date(startDate.value)
  const end = new Date(endDate.value)
  const diffTime = end.getTime() - start.getTime()
  const totalDays = Math.max(Math.ceil(diffTime / (1000 * 60 * 60 * 24)) + 1, 1)
  for (let i = 0; i < totalDays; i++) {
    const current = new Date(start)
    current.setDate(start.getDate() + i)
    const dayOfWeek = current.getDay()
    const key = formatDateStr(current)
    
    list.push({
      key,
      dateStr: `${String(current.getDate()).padStart(2, '0')}/${String(current.getMonth() + 1).padStart(2, '0')}`,
      dow: weekDays[dayOfWeek],
      isWeekend: dayOfWeek === 0 || dayOfWeek === 6,
      isSunday: dayOfWeek === 0,
      fullDate: current
    })
  }
  return list
})

function isCheckedOutDayUseBooking(booking) {
  if (Number(booking?.status) !== 2 || !booking?.isDayUse) return false

  const arrival = parseDateTime(booking.checkIn)
  const departure = parseDateTime(booking.checkOut)
  if (Number.isNaN(arrival.getTime()) || Number.isNaN(departure.getTime())) return false

  return formatDateStr(arrival) === formatDateStr(departure)
}

function matchesRoomPlanBookingFilters(booking) {
  if (selectedStatuses.value.length > 0 && !matchesSelectedStatus(booking)) return false
  if (selectedCompanies.value.length > 0 && !selectedCompanies.value.includes(booking.company)) return false
  return true
}

// Mock Rooms (Fallback if store is empty)
const mockRoomsList = [
  { room: '401', type: 'DLXD Double', hasBroom: false },
  { room: '402', type: 'DLXTB Twin', hasBroom: true },
  { room: '403', type: 'DLXTB Twin', hasBroom: true },
  { room: '404', type: 'SUPT Twin', hasBroom: true },
  { room: '405', type: 'FAM Family', hasBroom: false },
  { room: '406', type: 'SUPT Twin', hasBroom: false },
  { room: '407', type: 'SUPTR Triple', hasBroom: true },
  { room: '408', type: 'SUPD Double', hasBroom: false },
  { room: '409', type: 'SUPTR Triple', hasBroom: true },
  { room: '410', type: 'SUPT Twin', hasBroom: false },
  { room: '411', type: 'DLXDB Double', hasBroom: false },
  { room: '412', type: 'DLXDB Double', hasBroom: false },
  { room: '501', type: 'DLXD Double', hasBroom: false },
  { room: '502', type: 'DLXTB Twin', hasBroom: false },
  { room: '503', type: 'DLXTB Twin', hasBroom: false },
  { room: '504', type: 'SUPT Twin', hasBroom: false },
  { room: '505', type: 'FAM Family', hasBroom: false },
  { room: '506', type: 'SUPT Twin', hasBroom: false }
]

// Computed dbRooms - queries roomStore, falls back to mock list if empty
const dbRooms = computed(() => {
  const currentLocks = roomLocks.value
  let list = []
  if (!roomStore.rooms || roomStore.rooms.length === 0) {
    // Only fall back to mock list if store has finished loading and is still empty
    if (!roomStore.loading) {
      list = mockRoomsList.map(r => {
        const type = r.type ? r.type.split(' ')[0] : ''
        let shape = 'Family'
        if (r.type && (r.type.includes('Double') || r.type.includes('D'))) shape = 'Double'
        else if (r.type && (r.type.includes('Twin') || r.type.includes('TB'))) shape = 'Twin'
        else if (r.type && (r.type.includes('Triple') || r.type.includes('TR'))) shape = 'Triple'

        const hasBroom = r.hasBroom
        const hasSparkles = !r.hasBroom && (r.room === '411' || r.room === '412' || r.room === '401')

        return {
          room: r.room,
          type,
          floor: r.room.substring(0, r.room.length - 2) || '1',
          shape,
          hasBroom,
          hasSparkles,
          isVirtual: false,
          excludeFromStatistics: false,
          active_locks: [],
          orders: 0,
          classOrders: 0
        }
      })
    } else {
      list = []
    }
  } else {
    list = roomStore.rooms.map(r => {
      const type = r.room_class?.code || r.room_type || ''
      let shape = r.room_form?.name || r.room_form?.code || ''
      if (!shape) {
        const tLower = (type + ' ' + (r.room_class?.name || '')).toLowerCase()
        if (tLower.includes('double') || tLower.includes('d')) shape = 'Double'
        else if (tLower.includes('twin') || tLower.includes('tb')) shape = 'Twin'
        else if (tLower.includes('triple') || tLower.includes('tr')) shape = 'Triple'
        else shape = 'Family'
      }

      return {
        room: r.room_number,
        type,
        floor: r.floor || r.room_number.substring(0, r.room_number.length - 2) || '1',
        shape,
        status: r.status,
        room_status_code: r.room_status_code,
        booking_status: r.booking_status,
        is_clean: r.is_clean !== undefined ? r.is_clean : true,
        lock_type: r.lock_type || null,
        hasBroom: r.status === 'dirty' || !r.is_clean,
        hasSparkles: !!r.is_clean && r.status === 'available' && !r.booking_status,
        isVirtual: false,
        excludeFromStatistics: String(r.room_number || '').trim().startsWith('0'),
        active_locks: r.active_locks ? [...r.active_locks] : [],
        orders: r.orders || 0,
        classOrders: r.room_class?.orders || 0,
        classId: r.room_class_id
      }
    })
  }

  // Combine native locks and local locks
  list.forEach(room => {
    if (!room.active_locks) room.active_locks = []
    const matchingLocalLocks = currentLocks.filter(l => String(l.room) === String(room.room))
    matchingLocalLocks.forEach(l => {
      if (!room.active_locks.some(exist => exist.lock_start_date === l.lock_start_date && exist.lock_end_date === l.lock_end_date)) {
        room.active_locks.push({
          lock_start_date: l.lock_start_date,
          lock_end_date: l.lock_end_date,
          lock_type: l.lock_type,
          lock_reason: l.lock_reason
        })
      }
    })
  })

  // 2. Append virtual rooms from active bookings
  const virtualRooms = new Set()
  const visibleStart = days.value.length > 0 ? new Date(days.value[0].fullDate) : null
  const visibleEnd = days.value.length > 0 ? new Date(days.value[days.value.length - 1].fullDate) : null
  if (visibleStart) visibleStart.setHours(0, 0, 0, 0)
  if (visibleEnd) visibleEnd.setHours(23, 59, 59, 999)
  const visibleStartDateStr = visibleStart ? formatDateStr(visibleStart) : ''
  const visibleEndDateStr = visibleEnd ? formatDateStr(visibleEnd) : ''

  bookings.value.forEach(bk => {
    if (!bk.isVirtual || !visibleStart || !visibleEnd) return
    if (isCheckedOutDayUseBooking(bk)) return

    const checkInDate = parseDateTime(bk.checkIn)
    const checkOutDate = parseDateTime(bk.checkOut)
    if (Number.isNaN(checkInDate.getTime()) || Number.isNaN(checkOutDate.getTime())) return

    const checkInDateStr = formatDateStr(checkInDate)
    const checkOutDateStr = formatDateStr(checkOutDate)
    const isDayUse = Boolean(bk.isDayUse || checkInDateStr === checkOutDateStr)

    // Do not create an unassigned-room row for bookings outside the visible period.
    if (isDayUse) {
      if (checkInDateStr < visibleStartDateStr || checkInDateStr > visibleEndDateStr) return
    } else {
      if (checkOutDateStr <= visibleStartDateStr || checkInDateStr > visibleEndDateStr) return
    }
    virtualRooms.add(bk.room)
  })

  virtualRooms.forEach(vRoom => {
    if (!list.some(r => r.room === vRoom)) {
      const bk = bookings.value.find(b => b.room === vRoom)
      const type = bk ? bk.typeClass || 'DLXD' : 'DLXD'
      
      const foundRoom = roomStore.rooms ? roomStore.rooms.find(r => (r.room_class?.code || r.room_type) === type) : null
      const classId = foundRoom ? foundRoom.room_class_id : null
      const classOrders = foundRoom ? (foundRoom.room_class?.orders || 0) : 0

      const physicalMatch = list.find(r => r.type === type && !r.isVirtual)
      let shape = physicalMatch ? physicalMatch.shape : (foundRoom?.room_form?.name || foundRoom?.room_form?.code || '')
      if (!shape) {
        const tLower = type.toLowerCase()
        if (tLower.includes('double') || tLower.includes('d')) shape = 'Double'
        else if (tLower.includes('twin') || tLower.includes('tb')) shape = 'Twin'
        else if (tLower.includes('triple') || tLower.includes('tr')) shape = 'Triple'
        else shape = 'Family'
      }

      list.push({
        room: vRoom,
        type,
        floor: '99',
        shape,
        hasBroom: false,
        hasSparkles: false,
        isVirtual: true,
        active_locks: [],
        orders: 999999,
        classOrders,
        classId
      })
    }
  })

  // Dòng 340: chỉ ẩn dòng phòng chưa gán trên lưới; dữ liệu booking và thống kê OCC/AV giữ nguyên.
  if (!isRoomPlanVirtualRoomVisible(hotelSettings.value?.ShowVirtualRoom)) {
    list = list.filter(room => !room.isVirtual)
  }

  // Filter by selected room type
  if (selectedRoomTypes.value && selectedRoomTypes.value.length > 0) {
    list = list.filter(r => selectedRoomTypes.value.includes(r.type))
  }

  // Helper for sorting rooms by orders ASC, then room number
  const compareByRoomOrders = (rA, rB) => {
    const ordA = rA.orders !== undefined ? Number(rA.orders) : 0
    const ordB = rB.orders !== undefined ? Number(rB.orders) : 0
    if (ordA !== ordB) {
      return ordA - ordB
    }
    const numA = parseInt(rA.room)
    const numB = parseInt(rB.room)
    if (!isNaN(numA) && !isNaN(numB)) {
      return numA - numB
    }
    return rA.room.localeCompare(rB.room)
  }

  // Sort and group according to activeGroupSetting
  return [...list].sort((a, b) => {
    if (activeGroupSetting.value === 'Loại phòng') {
      // 1. Group by Room Class orders (or type code)
      const oA = a.classOrders !== undefined ? Number(a.classOrders) : 0
      const oB = b.classOrders !== undefined ? Number(b.classOrders) : 0
      if (oA !== oB) return oA - oB

      const typeComp = (a.type || '').localeCompare(b.type || '')
      if (typeComp !== 0) return typeComp

      // 2. Within the same Room Class group: Physical rooms first, then Virtual rooms
      if (a.isVirtual !== b.isVirtual) {
        return a.isVirtual ? 1 : -1
      }

      // 3. If both physical, sort by room orders ASC
      if (!a.isVirtual && !b.isVirtual) {
        return compareByRoomOrders(a, b)
      }

      // 4. If both virtual, sort by room / booking code
      return a.room.localeCompare(b.room)

    } else if (activeGroupSetting.value === 'Loại giường' || activeGroupSetting.value === 'Dạng phòng') {
      // 1. Group by Shape / Bed Type name
      const sA = a.shape || ''
      const sB = b.shape || ''
      const comp = sA.localeCompare(sB)
      if (comp !== 0) return comp

      // 2. Within the same Bed Type group: Physical rooms first, then Virtual rooms
      if (a.isVirtual !== b.isVirtual) {
        return a.isVirtual ? 1 : -1
      }

      // 3. If both physical, sort by room orders ASC
      if (!a.isVirtual && !b.isVirtual) {
        return compareByRoomOrders(a, b)
      }

      // 4. If both virtual, sort by room / booking code
      return a.room.localeCompare(b.room)

    } else if (activeGroupSetting.value === 'Tầng') {
      // Virtual rooms always go to the bottom for Floor grouping
      if (a.isVirtual !== b.isVirtual) {
        return a.isVirtual ? 1 : -1
      }
      if (a.isVirtual && b.isVirtual) {
        return a.room.localeCompare(b.room)
      }
      const fA = parseInt(a.floor) || 0
      const fB = parseInt(b.floor) || 0
      if (fA !== fB) return fA - fB
      return compareByRoomOrders(a, b)

    } else {
      // Default ('Phòng'): Virtual rooms always go to the bottom
      if (a.isVirtual !== b.isVirtual) {
        return a.isVirtual ? 1 : -1
      }
      if (a.isVirtual && b.isVirtual) {
        return a.room.localeCompare(b.room)
      }
      return compareByRoomOrders(a, b)
    }
  })
})

// Dynamic room types list for dropdown
const roomTypes = computed(() => {
  const typesMap = new Map()
  if (roomStore.rooms && roomStore.rooms.length > 0) {
    roomStore.rooms.forEach(r => {
      const code = r.room_class?.code || r.room_type
      const name = r.room_type_name || r.room_class?.name || code
      const order = r.room_class?.orders !== undefined ? Number(r.room_class.orders) : 9999
      if (code) {
        typesMap.set(code, { name, order })
      }
    })
  } else if (!roomStore.loading) {
    mockRoomsList.forEach((r, idx) => {
      if (r.type) {
        const code = r.type.split(' ')[0]
        typesMap.set(code, { name: r.type, order: idx })
      }
    })
  }
  return [...typesMap.entries()].map(([code, data]) => ({
    code,
    name: data.name,
    order: data.order
  })).sort((a, b) => {
    if (a.order !== b.order) {
      return a.order - b.order
    }
    return a.name.localeCompare(b.name)
  })
})

// Mock bookings as initial/fallback data
const fallbackBookings = [
  // Room 402
  {
    room: '402',
    checkIn: '2026-07-10 14:00',
    checkOut: '2026-07-15 12:00',
    type: 'InHouse',
    code: 'GAL5333',
    name: 'TRAVEL CONCIERGE - 2637449 (COMMITMENT)',
    company: 'TRAVEL CONCIERGE',
    guestName: 'Mr. Group Guest',
    nights: 5,
    checkoutHour: '12:00',
    adults: 2,
    children: 1,
    extraBed: 0,
    specialRequest: 'Commitment booking',
    price: '890,000',
    label: 'CIERGE - (COMMITME...'
  },
  // Room 403
  {
    room: '403',
    checkIn: '2026-07-15 14:00',
    checkOut: '2026-07-24 12:00',
    type: 'Guaranteed',
    code: 'GAL5169',
    name: 'ANEX TOUR - 112418515',
    company: 'ANEX TOUR',
    guestName: 'Mr. Guest 1',
    nights: 9,
    checkoutHour: '12:00',
    adults: 2,
    children: 0,
    extraBed: 0,
    specialRequest: '',
    price: '890,000',
    label: 'GAL 5169 - ANEX TOUR - 112418515 - ANEX TOUR -      890,000đ'
  },
  // Room 404
  {
    room: '404',
    checkIn: '2026-07-10 14:00',
    checkOut: '2026-07-15 12:00',
    type: 'Guaranteed',
    code: 'GAL4616',
    name: 'THIÊN LÂM',
    company: 'THIÊN LÂM',
    guestName: 'Mr. Guest 4616',
    nights: 5,
    checkoutHour: '12:00',
    adults: 1,
    children: 0,
    extraBed: 0,
    specialRequest: '',
    price: '750,000',
    label: 'GAL 4616 - THIÊN L...'
  },
  {
    room: '404',
    checkIn: '2026-07-24 14:00',
    checkOut: '2026-07-29 12:00',
    type: 'Guaranteed',
    code: 'GAL4822',
    name: 'ANEX TOUR',
    company: 'ANEX TOUR',
    guestName: 'Mr. Guest 4822',
    nights: 5,
    checkoutHour: '12:00',
    adults: 2,
    children: 0,
    extraBed: 0,
    specialRequest: '',
    price: '890,000',
    label: 'GAL 4822 - ANEX TOUR...'
  },
  // Room 405
  {
    room: '405',
    checkIn: '2026-07-10 14:00',
    checkOut: '2026-07-15 12:00',
    type: 'Guaranteed',
    code: 'GAL1669',
    name: 'TRIP.COM - 16691081',
    company: 'TRIP.COM',
    guestName: 'Mr. Trip Guest',
    nights: 5,
    checkoutHour: '12:00',
    adults: 2,
    children: 0,
    extraBed: 0,
    specialRequest: '',
    price: '890,000',
    label: '- TRIP.COM - 16691081...'
  },
  {
    room: '405',
    checkIn: '2026-07-24 14:00',
    checkOut: '2026-07-29 12:00',
    type: 'Guaranteed',
    code: 'GAL4822',
    name: 'ANEX TOUR',
    company: 'ANEX TOUR',
    guestName: 'Mr. Guest 4822',
    nights: 5,
    checkoutHour: '12:00',
    adults: 2,
    children: 0,
    extraBed: 0,
    specialRequest: '',
    price: '890,000',
    label: 'GAL 4822 - ANEX TOUR...'
  },
  // Room 406
  {
    room: '406',
    checkIn: '2026-07-10 14:00',
    checkOut: '2026-07-15 12:00',
    type: 'Guaranteed',
    code: 'GAL4616',
    name: 'THIÊN LÂM',
    company: 'THIÊN LÂM',
    guestName: 'Mr. Guest 4616',
    nights: 5,
    checkoutHour: '12:00',
    adults: 1,
    children: 0,
    extraBed: 0,
    specialRequest: '',
    price: '750,000',
    label: 'GAL 4616 - THIÊN L...'
  },
  {
    room: '406',
    checkIn: '2026-07-24 14:00',
    checkOut: '2026-07-29 12:00',
    type: 'Guaranteed',
    code: 'GAL4822',
    name: 'ANEX TOUR',
    company: 'ANEX TOUR',
    guestName: 'Mr. Guest 4822',
    nights: 5,
    checkoutHour: '12:00',
    adults: 2,
    children: 0,
    extraBed: 0,
    specialRequest: '',
    price: '890,000',
    label: 'GAL 4822 - ANEX TOUR...'
  },
  // Room 407
  {
    room: '407',
    checkIn: '2026-07-18 14:00',
    checkOut: '2026-07-24 12:00',
    type: 'Reservation',
    code: 'GAL5549',
    name: 'ANEX TOUR - 112418515',
    company: 'ANEX TOUR',
    guestName: 'Mr. Guest 5549',
    nights: 6,
    checkoutHour: '12:00',
    adults: 2,
    children: 0,
    extraBed: 0,
    specialRequest: '',
    price: '890,000',
    label: 'GAL 5549 - ANEX TOUR - 112...'
  },
  // Room 408
  {
    room: '408',
    checkIn: '2026-07-10 14:00',
    checkOut: '2026-07-18 12:00',
    type: 'InHouse',
    code: 'GAL_IN_408',
    name: 'TRAVEL CONCIERGE - 2639638 (COMMITMENT)',
    company: 'TRAVEL CONCIERGE',
    guestName: 'Mr. Travel Guest',
    nights: 8,
    checkoutHour: '12:00',
    adults: 2,
    children: 0,
    extraBed: 0,
    specialRequest: '',
    price: '890,000',
    label: 'TRAVEL CONCIERGE - (COMMITMENT)...'
  },
  {
    room: '408',
    checkIn: '2026-07-20 14:00',
    checkOut: '2026-07-24 12:00',
    type: 'Guaranteed',
    code: 'GAL5853',
    name: 'ANEX TOUR',
    company: 'ANEX TOUR',
    guestName: 'Mr. Guest 5853',
    nights: 4,
    checkoutHour: '12:00',
    adults: 2,
    children: 0,
    extraBed: 0,
    specialRequest: '',
    price: '890,000',
    label: 'GAL 5853 - ANEX TOUR...'
  },
  // Room 409
  {
    room: '409',
    checkIn: '2026-07-10 14:00',
    checkOut: '2026-07-15 12:00',
    type: 'Guaranteed',
    code: 'GAL4616',
    name: 'THIÊN LÂM',
    company: 'THIÊN LÂM',
    guestName: 'Mr. Guest 4616',
    nights: 5,
    checkoutHour: '12:00',
    adults: 1,
    children: 0,
    extraBed: 0,
    specialRequest: '',
    price: '750,000',
    label: 'GAL 4616 - THIÊN L...'
  },
  {
    room: '409',
    checkIn: '2026-07-24 14:00',
    checkOut: '2026-07-29 12:00',
    type: 'Guaranteed',
    code: 'GAL4822',
    name: 'ANEX TOUR',
    company: 'ANEX TOUR',
    guestName: 'Mr. Guest 4822',
    nights: 5,
    checkoutHour: '12:00',
    adults: 2,
    children: 0,
    extraBed: 0,
    specialRequest: '',
    price: '890,000',
    label: 'GAL 4822 - ANEX TOUR...'
  }
]

// State to store real bookings (initially empty to prevent mock flash)
const bookings = ref([])
const roomLocks = ref([])
const loadingBookings = ref(false)
let loadBookingsRequestId = 0

const ROOM_PLAN_CACHE = 'room-plan'

// Task 608: quay lại Kế hoạch phòng thì dựng ngay lưới của lần xem trước (cùng giai đoạn)
function restoreRoomPlanSnapshot() {
  const snapshot = readScreenCache(authStore, ROOM_PLAN_CACHE)
  if (!snapshot) return false
  // Người dùng đã tự chọn giai đoạn khác thì bản nhớ không còn đúng; chưa chọn thì bản nhớ là giai đoạn mặc định.
  const saved = getRoomPlanDateRange()
  if (saved && (snapshot.start !== saved.startDate || snapshot.end !== saved.endDate)) return false
  const range = { startDate: snapshot.start, endDate: snapshot.end }

  const toDate = ymd => {
    const [year, month, day] = ymd.split('-').map(Number)
    return new Date(year, month - 1, day)
  }
  systemDate.value = snapshot.systemDate
  hotelSettings.value = snapshot.hotelSettings
  activeGroupSetting.value = snapshot.groupSetting
  showNights.value = snapshot.showNights
  showNotes.value = snapshot.showNotes
  suppressDateRangeReload = true
  startDate.value = toDate(range.startDate)
  endDate.value = toDate(range.endDate)
  bookings.value = snapshot.bookings
  emit('loading', false)
  return true
}

// Function to fetch actual bookings from backend
async function loadBookings(options) {
  const requestId = ++loadBookingsRequestId
  hideTooltip()

  try {
    // Task 608: vừa mở lại màn đã có dữ liệu cũ thì tải ngầm
    if (options?.silent !== true) {
      loadingBookings.value = true
      emit('loading', true)
    }
    
    const formatDateStr = (d) => {
      const year = d.getFullYear()
      const month = String(d.getMonth() + 1).padStart(2, '0')
      const day = String(d.getDate()).padStart(2, '0')
      return `${year}-${month}-${day}`
    }

    const startRange = new Date(startDate.value)
    startRange.setDate(startRange.getDate() - 15) // fetch older bookings that overlap
    const endRange = new Date(endDate.value)
    endRange.setDate(endRange.getDate() + 15) // fetch future bookings

    const res = await fetchBookings({
      from_date: formatDateStr(startRange),
      to_date: formatDateStr(endRange),
      with_billing: true,
      stay_only: true
    })

    if (requestId !== loadBookingsRequestId) return

    if (res && res.data && res.data.success && res.data.data && res.data.data.length > 0) {
      const apiBookings = []
      
      res.data.data.forEach(b => {
        if (Number(b.status) === 3) return
        if (!b.booking_rooms) return

        const bookingAmounts = calculateRoomPlanBookingAmounts(b)
        const bookingTotalAmount = bookingAmounts.roomCharge + bookingAmounts.serviceCharge
        const paymentAmounts = calculateRoomPlanPaymentAmounts(b)
        const depositAmount = paymentAmounts.depositAmount
        const paidAmount = paymentAmounts.paidAmount
        const bookingBalance = Math.max(0, bookingTotalAmount - depositAmount - paidAmount)

        b.booking_rooms.forEach(br => {
          // A moved source segment only contributes history before the transfer day.
          if (![0, 1, 2, 100].includes(Number(br.status))) return
          const isMoveHistory = Number(br.status) === 100
          const isVirtual = !br.room_number
          const roomVal = br.room_number || br.id
          if (!roomVal) return
          const roomAmounts = calculateRoomPlanRoomAmounts(br, b)
          const typeClass = br.room_class?.code || br.room_type || 'DLXD'
          let registrationStatus = b.registration_status || null
          if (!registrationStatus && b.registration_status_id != null) {
            registrationStatus = (registrationStatuses.value || []).find(s => 
              s.booking_status_id === b.registration_status_id || s.id === b.registration_status_id
            ) || null
          }
          const registrationStatusName = registrationStatus?.name || (b.registration_status_id != null ? String(b.registration_status_id) : '')
          const registrationStatusColor = registrationStatus?.color || registrationStatus?.booking_status_color || getLegendLineColor(registrationStatusName) || ''

          // Map status values to matching UI classes (Tình trạng phòng: Reservation, InHouse, CheckedOut)
          let type = 'Reservation'
          if (Number(br.status) === 1) {
            type = 'InHouse'
          } else if (Number(br.status) === 2) {
            type = 'CheckedOut'
          } else if (Number(br.status) === 0) {
            type = 'Reservation'
          } else if (isMoveHistory) {
            type = 'Moved'
          } else {
            type = 'Reservation'
          }

          let guestName = b.contact_name || b.booking_name || 'Guest'
          if (br.guests && br.guests.length > 0 && br.guests[0].guest) {
            guestName = br.guests[0].guest.full_name || guestName
          }

          const priceVal = br.rate ? Number(br.rate) : 0
          const priceStr = priceVal > 0 ? priceVal.toLocaleString() : '0'
          const companyName = b.company?.name || b.company?.company_name || b.company?.trading_name || 'Khách lẻ'
          const label = `${b.booking_code} - ${b.booking_name} - ${companyName} - ${priceStr}đ`

          const arrivalStr = br.arrival_date ? toLocalDateStr(br.arrival_date) : (b.arrival_date ? toLocalDateStr(b.arrival_date) : '')
          const departureStr = br.departure_date ? toLocalDateStr(br.departure_date) : (b.departure_date ? toLocalDateStr(b.departure_date) : '')
          const arrivalTime = br.arrival_time || standardCheckInTime.value
          const isDayUse = Boolean(br.is_day_use ?? b.is_day_use)
          const isCheckedOutSameDay = Number(br.status) === 2 && Boolean(arrivalStr) && arrivalStr === departureStr
          const isCheckedOutDayUse = isDayUse && isCheckedOutSameDay
          const departureTime = (isCheckedOutDayUse && br.CheckoutTime)
            ? br.CheckoutTime
            : (br.departure_time || standardCheckOutTime.value)

          // Dòng 474 (note 26/11): phòng đang ở chỉ liệt kê khách còn ở (bỏ khách đã check out/hủy/đã chuyển).
          const roomGuests = br.guests || []
          const stayingGuests = roomGuests.filter(g => ![2, 3, 100].includes(Number(g.status)))
          const tooltipGuests = Number(br.status) !== 2 && stayingGuests.length > 0 ? stayingGuests : roomGuests
          const guestDetails = tooltipGuests.map(g => g.guest?.full_name || g.full_name).filter(Boolean)
          if (guestDetails.length === 0 && guestName && guestName !== 'Guest') {
            guestDetails.push(guestName)
          }

          apiBookings.push({
            room: roomVal,
            checkIn: `${arrivalStr} ${arrivalTime}`,
            checkOut: `${departureStr} ${departureTime}`,
            arrival_date: arrivalStr,
            departure_date: departureStr,
            arrival_time: arrivalTime,
            departure_time: departureTime,
            room_type_name: br.room_class?.name || br.room_type || typeClass,
            roomClassId: br.room_class_id ?? br.room_class?.id ?? null,
            status: Number(br.status),
            type,
            typeClass,
            code: b.booking_code,
            name: b.booking_name,
            company: b.company?.name || b.company?.company_name || b.company?.trading_name || 'Khách lẻ',
            guestName,
            guest_details: guestDetails,
            booking_color: b.color || br.color || '',
            note: resolveRoomPlanBookingNote(b, br),
            registrationStatusId: registrationStatus?.booking_status_id ?? b.registration_status_id ?? null,
            registrationStatusName,
            registrationStatusColor,
            // The source segment and checked-out Day Use stays are display-only
            // history on the timeline and must not alter OCC/AV.
            isAvailability: (isMoveHistory || isCheckedOutDayUse)
              ? false
              : (registrationStatus.is_availability === undefined
                ? true
                : Boolean(registrationStatus.is_availability)),
            // Dòng 540 (note 26/11): đăng ký có tình trạng không ảnh hưởng phòng (is_availability = 0) không được kéo xếp phòng
            isWithoutAvailability: registrationStatus?.is_availability !== undefined
              && registrationStatus?.is_availability !== null
              && !Boolean(Number(registrationStatus.is_availability)),
            isMoveHistory,
            isDayUse,
            nights: resolveRoomPlanNights({
              arrivalDate: arrivalStr,
              departureDate: departureStr,
              isDayUse,
            }),
            isDoNotMove: !!br.is_do_not_move,
            checkoutHour: departureTime,
            adults: br.adults || 2,
            children: br.children ? br.children.filter(c => c.age_group === 'child').length : 0,
            babies: br.children ? br.children.filter(c => c.age_group === 'baby').length : 0,
            extraBed: br.extra_bed_qty || 0,
            specialRequest: resolveRoomPlanBookingNote(b, br),
            price: priceStr,
            rawRate: priceVal,
            label,
            isVirtual,
            bookingId: b.id,
            bookingRoomId: br.id,
            phone: b.contact_phone || '',
            roomChargeDue: roomAmounts.roomCharge,
            serviceChargeDue: roomAmounts.serviceCharge,
            totalAmount: roomAmounts.roomCharge + roomAmounts.serviceCharge,
            depositAmount,
            paidAmount,
            bookingTotalAmount,
            bookingBalance
          })
        })
      })

      if (apiBookings.length > 0) {
        bookings.value = apiBookings
      } else {
        bookings.value = []
      }
      writeScreenCache(authStore, ROOM_PLAN_CACHE, {
        bookings: bookings.value,
        start: formatDateStr(startDate.value),
        end: formatDateStr(endDate.value),
        systemDate: systemDate.value,
        hotelSettings: hotelSettings.value,
        groupSetting: activeGroupSetting.value,
        showNights: showNights.value,
        showNotes: showNotes.value,
      })
    } else {
      bookings.value = []
    }
  } catch (err) {
    if (requestId === loadBookingsRequestId) {
      console.error('Failed to load real bookings, keeping fallbacks:', err)
    }
  } finally {
    if (requestId === loadBookingsRequestId) {
      loadingBookings.value = false
      emit('loading', false)
      nextTick(() => {
        restoreRoomPlanScrollPosition()
      })
    }
  }
}

function togglePlanSettings(event) {
  event.stopPropagation()
  showPlanSettings.value = !showPlanSettings.value
}

function closePlanSettings() {
  showPlanSettings.value = false
}

function closeDatePickerPopover() {
  showDatePickerPopover.value = false
}

function toggleCompanyFilterDropdown(event) {
  event.stopPropagation()
  showCompanyFilterDropdown.value = !showCompanyFilterDropdown.value
}

function handleWindowClick(event) {
  const container = document.querySelector('#quick-booking-company-container')
  if (container && !container.contains(event.target)) {
    showQuickBookingCompanyDropdown.value = false
  }
  
  const compDropdownContainer = document.querySelector('#filter-company-dropdown-container')
  if (compDropdownContainer && !compDropdownContainer.contains(event.target)) {
    showCompanyFilterDropdown.value = false
  }

  if (showColorPicker.value && colorPickerRef.value && !colorPickerRef.value.contains(event.target)) {
    const isPill = event.target.closest('.px-2.py-0.5.border.rounded')
    if (!isPill) {
      showColorPicker.value = false
    }
  }
}

let bc = null
let suppressDateRangeReload = false

function refreshRoomPlanRooms({ silent = false } = {}) {
  const date = toLocalDateStr(systemDate.value)
  return roomStore.fetchRooms({
    ...(date ? { date } : {}),
    ...(silent ? { silent: true } : {}),
  })
}

function notifyRoomUpdates() {
  if (!bc) return
  try {
    bc.postMessage('rooms-updated')
  } catch (error) {
    if (error?.name === 'InvalidStateError') bc = null
    else throw error
  }
}

// Task 570: kênh pms-channel dùng chung nhiều màn; phải gỡ đúng hàm của màn này, nếu không sẽ gỡ luôn listener của màn khác.
const onEchoRoomPlanChanged = () => {
  refreshRoomPlanRooms({ silent: true })
  loadBookings()
}

onMounted(async () => {
  const restored = restoreRoomPlanSnapshot()
  // 1. Fetch system date, user settings, and hotel settings in parallel
  let sysDateStr = null
  try {
    const [sysDateRes, userSettingsRes, hotelSettingsRes] = await Promise.allSettled([
      fetchSystemDate(),
      fetchUserSettings(),
      fetchHotelSettings()
    ])

    // Apply system date
    if (sysDateRes.status === 'fulfilled' && sysDateRes.value?.data?.data?.system_date) {
      sysDateStr = sysDateRes.value.data.data.system_date
      authStore.setSystemDate(sysDateStr)
    }
    systemDate.value = sysDateStr || authStore.systemDate || localStorage.getItem('pms_system_date') || formatDateStr(new Date())

    // Apply user settings
    if (userSettingsRes.status === 'fulfilled' && userSettingsRes.value?.data?.data) {
      const s = userSettingsRes.value.data.data
      if (s.sort_option) activeGroupSetting.value = s.sort_option
      if (typeof s.night_view === 'boolean') showNights.value = s.night_view
      if (typeof s.show_notes === 'boolean') showNotes.value = s.show_notes
    }

    // Apply hotel settings (custom colors)
    if (hotelSettingsRes.status === 'fulfilled' && hotelSettingsRes.value?.data?.data) {
      hotelSettings.value = hotelSettingsRes.value.data.data
    }
  } catch (err) {
    console.error('Failed to load initial settings:', err)
  }

  // 2. Initialize date range: Khôi phục giai đoạn khi chuyển giữa các màn hình trong SPA; khi F5 reload quay về mặc định hệ thống ~ +30 ngày (Dòng 8)
  const savedDateRange = getRoomPlanDateRange()
  let baseDate
  let endDateVal

  if (savedDateRange) {
    const sParts = savedDateRange.startDate.split('-')
    const eParts = savedDateRange.endDate.split('-')
    baseDate = new Date(Number(sParts[0]), Number(sParts[1]) - 1, Number(sParts[2]))
    endDateVal = new Date(Number(eParts[0]), Number(eParts[1]) - 1, Number(eParts[2]))
  } else {
    // Mặc định từ ngày hệ thống đến ngày hệ thống + 29 ngày (30 ngày)
    const targetSys = sysDateStr || authStore.systemDate || localStorage.getItem('pms_system_date')
    if (targetSys) {
      const parts = String(targetSys).split('-')
      baseDate = new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]))
    } else {
      baseDate = new Date()
    }
    endDateVal = new Date(baseDate)
    endDateVal.setDate(baseDate.getDate() + 29)
    sessionStorage.removeItem(ROOM_PLAN_START_DATE_KEY)
    sessionStorage.removeItem(ROOM_PLAN_END_DATE_KEY)
  }

  suppressDateRangeReload = true
  startDate.value = baseDate
  endDate.value = endDateVal
  tempStartDateStr.value = formatDateStr(baseDate)
  tempEndDateStr.value = formatDateStr(endDateVal)
  dateRangeText.value = `${formatDateToDMY(formatDateStr(baseDate))} ~ ${formatDateToDMY(formatDateStr(endDateVal))}`
  await nextTick()
  suppressDateRangeReload = false

  // 3. Mark settings loaded so watchers can start auto-saving
  settingsLoaded.value = true

  // 4. Load data
  refreshRoomPlanRooms({ silent: restored })
  loadBookings({ silent: restored })
  loadCompanies()
  loadRateCodes()
  restoreRoomPlanScrollPosition()
  
  window.addEventListener('click', closeContextMenu)
  window.addEventListener('click', closePlanSettings)
  window.addEventListener('click', closeDatePickerPopover)
  window.addEventListener('click', closeWaitlistDatePickerPopover)
  window.addEventListener('click', handleWindowClick)

  if (typeof BroadcastChannel !== 'undefined') {
    bc = new BroadcastChannel('pms-room-updates')
    bc.onmessage = (event) => {
      if (event.data === 'rooms-updated') {
        refreshRoomPlanRooms({ silent: true })
        loadBookings()
      } else if (event.data === 'settings-updated') {
        fetchHotelSettings().then(res => {
          if (res?.data?.data) {
            hotelSettings.value = res.data.data
          }
        })
      }
    }
  }

  // Lắng nghe sự kiện realtime qua Laravel Echo
  if (echo) {
    echo.channel('pms-channel')
      .listen('.room.status.updated', onEchoRoomPlanChanged)
      .listen('.reservation.updated', onEchoRoomPlanChanged)
  }

  window.addEventListener('keydown', handleKeyDown)
})

function handleKeyDown(e) {
  if (e.key === 'Escape') {
    if (showQuickBookingModal.value) {
      showQuickBookingModal.value = false
    } else if (showLockRoomModal.value) {
      showLockRoomModal.value = false
    } else if (contextMenu.value?.visible) {
      closeContextMenu()
    } else if (showColorPicker.value) {
      showColorPicker.value = false
    } else if (showDatePickerPopover.value) {
      showDatePickerPopover.value = false
    } else if (showWaitlistDatePickerPopover.value) {
      showWaitlistDatePickerPopover.value = false
    } else if (showPlanSettings.value) {
      showPlanSettings.value = false
    }
  }
}

onBeforeUnmount(() => {
  stopQuickBookingDrag()
  stopLockRoomDrag()
  stopBookingPointerDrag()
  stopSelectionResize()
  window.removeEventListener('keydown', handleKeyDown)
  if (roomPlanScrollContainer.value && !isRestoringPlanScroll) {
    sessionStorage.setItem(ROOM_PLAN_SCROLL_TOP_KEY, String(roomPlanScrollContainer.value.scrollTop))
    sessionStorage.setItem(ROOM_PLAN_SCROLL_LEFT_KEY, String(roomPlanScrollContainer.value.scrollLeft))
  }
  window.removeEventListener('click', closeContextMenu)
  window.removeEventListener('click', closePlanSettings)
  window.removeEventListener('click', closeDatePickerPopover)
  window.removeEventListener('click', closeWaitlistDatePickerPopover)
  window.removeEventListener('click', handleWindowClick)
  if (bc) {
    bc.close()
    bc = null
  }

  // Hủy lắng nghe sự kiện realtime qua Laravel Echo
  if (echo) {
    echo.channel('pms-channel').stopListening('.room.status.updated', onEchoRoomPlanChanged)
    echo.channel('pms-channel').stopListening('.reservation.updated', onEchoRoomPlanChanged)
  }
})

// Listen to date changes to reload data
watch([startDate, endDate], () => {
  if (suppressDateRangeReload) return
  loadBookings()
})

let isInitialPlanScrollRestored = false
watch(dbRooms, (newVal) => {
  if (newVal && newVal.length > 0) {
    nextTick(() => {
      restoreRoomPlanScrollPosition()
    })
    isInitialPlanScrollRestored = true
  }
})

// Auto-save user settings on change (debounced)
let settingsSaveTimer = null
watch([activeGroupSetting, showNights, showNotes], () => {
  if (!settingsLoaded.value) return
  clearTimeout(settingsSaveTimer)
  settingsSaveTimer = setTimeout(async () => {
    try {
      await updateUserSettings({
        sort_option: activeGroupSetting.value,
        night_view: showNights.value,
        show_notes: showNotes.value,
      })
    } catch (err) {
      console.error('Failed to save user settings:', err)
    }
  }, 500)
})

// Helper to parse "YYYY-MM-DD HH:MM" strings as local Dates to avoid timezone shifts
const parseDateTime = (str) => {
  if (!str) return new Date()
  const parts = str.split(' ')
  const dateParts = parts[0].split('-').map(Number)
  const timeStr = parts[1] || '00:00'
  const timeParts = timeStr.split(':').map(Number)
  // Month is 0-indexed in JS Date constructor
  return new Date(
    dateParts[0],
    dateParts[1] - 1,
    dateParts[2],
    timeParts[0] || 0,
    timeParts[1] || 0,
    timeParts[2] || 0
  )
}

const formatMoney = (val) => {
  const num = Number(val)
  if (isNaN(num)) return '0'
  return num.toLocaleString('vi-VN')
}


function matchesSelectedStatus(bk) {
  if (selectedStatuses.value.length === 0) return true
  const mapped = []
  if (bk.type === 'Reservation' || bk.type === 'Guaranteed' || bk.type === 'Allotment' || bk.type === 'None Guaranteed') {
    mapped.push('Đã đặt')
  }
  if (bk.type === 'InHouse') {
    mapped.push('Đang ở')
  }
  if (bk.type === 'Late Checkout' || bk.type === 'CheckedOut') {
    mapped.push('Đã trả')
  }
  return mapped.some(s => selectedStatuses.value.includes(s))
}

const visibleLegends = computed(() => {
  return legends
})

function getLegendDotClass(name) {
  if (name === 'OOO') return 'bg-blue-500'
  if (name === 'OOS') return 'bg-slate-400'
  if (name === 'InHouse') return 'bg-sky-400'
  if (name === 'Reservation') return 'bg-amber-400'
  if (name === 'Late Checkout') return 'bg-yellow-400'
  if (name === 'Guaranteed') return 'bg-emerald-500'
  return 'bg-slate-400'
}

function isCellOccupied(roomNo, date) {
  const rKey = String(roomNo)
  const roomBookings = processedBookings.value[rKey] || processedBookings.value[roomNo] || []
  if (!roomBookings || roomBookings.length === 0) return false

  const targetDateStr = typeof date === 'string'
    ? date.substring(0, 10)
    : formatDateStr(date)

  return roomBookings.some(bk => {
    if (bk.isMoveHistory || isCheckedOutDayUseBooking(bk)) return false
    const checkInDateStr = formatDateStr(parseDateTime(bk.checkIn))
    const checkOutDateStr = formatDateStr(parseDateTime(bk.checkOut))

    const isLockItem = bk.code === 'LOCK' || bk.type === 'OOO' || bk.type === 'OOS'
    if (isLockItem) {
      return targetDateStr >= checkInDateStr && targetDateStr <= checkOutDateStr
    } else {
      if (checkInDateStr === checkOutDateStr) {
        return targetDateStr === checkInDateStr
      }
      return targetDateStr >= checkInDateStr && targetDateStr < checkOutDateStr
    }
  })
}

function isCellSelected(roomNo, date) {
  const dateStr = formatDateStr(date)
  return selectedCells.value.some(c => c.room === roomNo && c.date === dateStr)
}

function isSelectionGroupStart(roomNo, date) {
  const dateStr = formatDateStr(date)
  const current = selectedCells.value.find(c => c.room === roomNo && c.date === dateStr)
  if (!current) return false

  const currentDayIdx = days.value.findIndex(day => formatDateStr(day.fullDate) === dateStr)
  if (currentDayIdx <= 0) return false

  const previousDate = formatDateStr(days.value[currentDayIdx - 1]?.fullDate)
  const previous = selectedCells.value.find(c => c.room === roomNo && c.date === previousDate)
  if (!previous) return false

  return (previous.selectionGroup ?? previous.date) !== (current.selectionGroup ?? current.date)
}

function isSelectionGroupTop(roomNo, date) {
  const dateStr = formatDateStr(date)
  const current = selectedCells.value.find(c => c.room === roomNo && c.date === dateStr)
  if (!current) return false

  const roomIdx = dbRooms.value.findIndex(room => room.room === roomNo)
  if (roomIdx <= 0) return false

  const previousRoom = dbRooms.value[roomIdx - 1]
  const previous = selectedCells.value.find(c => c.room === previousRoom?.room && c.date === dateStr)
  if (!previous) return false

  return (previous.selectionGroup ?? previous.date) !== (current.selectionGroup ?? current.date)
}

function isSelectionGroupEnd(roomNo, date) {
  const dateStr = formatDateStr(date)
  const current = selectedCells.value.find(c => c.room === roomNo && c.date === dateStr)
  if (!current) return false

  const currentDayIdx = days.value.findIndex(day => formatDateStr(day.fullDate) === dateStr)
  if (currentDayIdx < 0 || currentDayIdx >= days.value.length - 1) return true

  const nextDate = formatDateStr(days.value[currentDayIdx + 1]?.fullDate)
  const next = selectedCells.value.find(c => c.room === roomNo && c.date === nextDate)
  return !next || selectionGroupId(next) !== selectionGroupId(current)
}

function selectionGroupId(cell) {
  return cell?.selectionGroup ?? cell?.date
}

function roomPlanDayKeys() {
  return days.value.map(day => formatDateStr(day.fullDate))
}

function selectionRange(roomNo, selectionGroup) {
  const dayIndexes = selectedCells.value
    .filter(cell => cell.room === roomNo && selectionGroupId(cell) === selectionGroup)
    .map(cell => Number.isInteger(cell.dayIdx) ? cell.dayIdx : roomPlanDayKeys().indexOf(cell.date))
    .filter(dayIndex => dayIndex >= 0)
  if (dayIndexes.length === 0) return null

  return {
    room: roomNo,
    selectionGroup,
    startDayIndex: Math.min(...dayIndexes),
    endDayIndex: Math.max(...dayIndexes),
  }
}

function allSelectionRanges() {
  const ranges = new Map()
  selectedCells.value.forEach(cell => {
    const selectionGroup = selectionGroupId(cell)
    const key = `${cell.room}:${selectionGroup}`
    if (!ranges.has(key)) {
      const range = selectionRange(cell.room, selectionGroup)
      if (range) ranges.set(key, range)
    }
  })
  return [...ranges.values()]
}

function selectionRangeKey(range) {
  return `${range.room}:${range.selectionGroup}`
}

function mergeContiguousSelectionRanges(ranges) {
  const merged = []
  const rangesByRoom = new Map()
  ranges.forEach(range => {
    if (!rangesByRoom.has(range.room)) rangesByRoom.set(range.room, [])
    rangesByRoom.get(range.room).push(range)
  })

  rangesByRoom.forEach(roomRanges => {
    roomRanges
      .sort((left, right) => left.startDayIndex - right.startDayIndex || left.endDayIndex - right.endDayIndex)
      .forEach(range => {
        const previous = merged[merged.length - 1]
        if (previous?.room === range.room && range.startDayIndex <= previous.endDayIndex + 1) {
          previous.endDayIndex = Math.max(previous.endDayIndex, range.endDayIndex)
          return
        }
        merged.push({ ...range })
      })
  })

  return merged
}

function isSelectionResizeEdge(roomNo, date, edge) {
  const dateStr = formatDateStr(date)
  const cell = selectedCells.value.find(item => item.room === roomNo && item.date === dateStr)
  const range = cell ? selectionRange(roomNo, selectionGroupId(cell)) : null
  if (!range) return false

  const dayIndex = roomPlanDayKeys().indexOf(dateStr)
  return edge === 'start'
    ? dayIndex === range.startDayIndex
    : dayIndex === range.endDayIndex
}

function getRoomPlanCellAtPoint(event) {
  const target = document.elementFromPoint(event.clientX, event.clientY)
  const cell = target?.closest?.('[data-room-plan-cell]')
  if (!cell) return null

  const dayIndex = Number(cell.dataset.dayIndex)
  return Number.isInteger(dayIndex) ? { dayIndex } : null
}

function startSelectionResize(roomItem, dayItem, edge, event) {
  if (event.button !== 0 || isHousekeepingModule.value) return

  const dateStr = formatDateStr(dayItem.fullDate)
  const cell = selectedCells.value.find(item => item.room === roomItem.room && item.date === dateStr)
  const selectionGroup = selectionGroupId(cell)
  const sourceRange = selectionRange(roomItem.room, selectionGroup)
  if (!sourceRange) return

  event.preventDefault()
  event.stopPropagation()
  selectionResizeState.value = {
    edge,
    // Legacy behavior: right edge aligns the departure of every Ctrl-selected
    // draft room; left edge only changes the draft room being dragged.
    ranges: edge === 'end' ? allSelectionRanges() : [sourceRange],
    allRanges: allSelectionRanges(),
    initialSelectedCells: [...selectedCells.value],
    blockedMessage: '',
  }
  window.addEventListener('mousemove', handleSelectionResizeMouseMove)
  window.addEventListener('mouseup', stopSelectionResize)
}

function handleSelectionResizeMouseMove(event) {
  const state = selectionResizeState.value
  const pointerCell = getRoomPlanCellAtPoint(event)
  if (!state || !pointerCell) return

  const resizedByKey = new Map(state.ranges.map(range => [selectionRangeKey(range), {
    ...range,
    startDayIndex: state.edge === 'start' ? pointerCell.dayIndex : range.startDayIndex,
    endDayIndex: state.edge === 'end' ? pointerCell.dayIndex : range.endDayIndex,
  }]))
  const resizedRanges = state.allRanges.map(range => resizedByKey.get(selectionRangeKey(range)) ?? range)
  // When the common right edge is pulled before a draft range begins, legacy
  // Room Plan removes that exhausted draft instead of blocking every resize.
  const remainingRanges = state.edge === 'end'
    ? resizedRanges.filter(range => range.endDayIndex >= range.startDayIndex)
    : resizedRanges
  if (remainingRanges.some(range => range.startDayIndex > range.endDayIndex)) return

  const nextSelection = []
  // Only the common right-edge resize may merge draft ranges. A left-edge
  // resize must leave every other selected draft exactly as it was.
  const drawableRanges = state.edge === 'end'
    ? mergeContiguousSelectionRanges(remainingRanges)
    : remainingRanges
  for (const range of drawableRanges) {
    const roomIndex = dbRooms.value.findIndex(room => room.room === range.room)
    const rectangle = buildRoomPlanSelectionRectangle({
      rooms: dbRooms.value,
      dayKeys: roomPlanDayKeys(),
      startRoomIndex: roomIndex,
      endRoomIndex: roomIndex,
      startDayIndex: range.startDayIndex,
      endDayIndex: range.endDayIndex,
      selectionGroup: range.selectionGroup,
      isSelectable: (room, date) => !isCellOccupied(room.room, date),
    })
    if (!rectangle.valid) {
      state.blockedMessage = 'Không thể đổi giai đoạn cùng lúc vì có phòng không trống, đang khóa hoặc đã được chọn ở vùng khác.'
      return
    }
    nextSelection.push(...rectangle.cells)
  }

  state.blockedMessage = ''
  selectedCells.value = nextSelection
}

function stopSelectionResize() {
  const blockedMessage = selectionResizeState.value?.blockedMessage
  selectionResizeState.value = null
  window.removeEventListener('mousemove', handleSelectionResizeMouseMove)
  window.removeEventListener('mouseup', stopSelectionResize)
  if (blockedMessage) uiStore.showToast(blockedMessage, 'warning')
}

function isBookingSegmented(bk) {
  const roomBookings = processedBookings.value[bk.room] || []
  return roomBookings.some(other => (
    other.bookingId === bk.bookingId
    && other.bookingRoomId !== bk.bookingRoomId
    && (other.endIndex === bk.startIndex || other.startIndex === bk.endIndex)
  ))
}

function handleCellMouseDown(roomItem, dayItem, dayIdx, roomIdx, event) {
  if (event.button !== 0) return // Left click only
  if (!event.ctrlKey && !event.metaKey) return
  if (roomItem.isVirtual || isCellOccupied(roomItem.room, dayItem.fullDate)) return

  event.preventDefault()
  isDragSelecting.value = true
  selectionDragMoved.value = false
  selectionDragBlockedMessage.value = ''
  const startDate = formatDateStr(dayItem.fullDate)
  const existingCell = selectedCells.value.find(c => c.room === roomItem.room && c.date === startDate)
  dragSelectionStart.value = {
    roomIdx,
    dayIdx,
    roomNo: roomItem.room,
    groupId: ++selectionGroupCounter,
    previousGroupId: existingCell?.selectionGroup
  }

  // Save current selection snapshot before this drag operation
  initialSelectedCells.value = [...selectedCells.value]

  window.addEventListener('mouseup', handleGlobalCellMouseUp)
}

function handleCellMouseEnter(roomItem, dayItem, dayIdx, roomIdx, event) {
  if (!isDragSelecting.value || !dragSelectionStart.value) return
  if (roomItem.isVirtual) {
    selectionDragBlockedMessage.value = 'Không thể chọn nhiều phòng vì vùng chọn có phòng ảo.'
    return
  }
  if (!event.ctrlKey && !event.metaKey) return
  if (roomIdx === dragSelectionStart.value.roomIdx && dayIdx === dragSelectionStart.value.dayIdx) return

  const updated = updateDragSelection(roomIdx, dayIdx)
  selectionDragMoved.value = selectionDragMoved.value || updated
  selectionDragBlockedMessage.value = updated
    ? ''
    : 'Không thể chọn nhiều phòng vì vùng chọn có phòng không trống hoặc đang khóa.'
}

function updateDragSelection(currentRoomIdx, currentDayIdx) {
  const start = dragSelectionStart.value
  if (!start) return

  const minDayIdx = Math.min(start.dayIdx, currentDayIdx)
  const maxDayIdx = Math.max(start.dayIdx, currentDayIdx)

  // Replace the previous group only after the pointer actually moves.
  const baseSelection = start.previousGroupId !== undefined
    ? initialSelectedCells.value.filter(c => c.selectionGroup !== start.previousGroupId)
    : initialSelectedCells.value.filter(c => !(c.room === start.roomNo && c.date === formatDateStr(days.value[start.dayIdx]?.fullDate)))
  const newSelection = baseSelection.filter(c => c.selectionGroup !== start.groupId)
  const rectangle = buildRoomPlanSelectionRectangle({
    rooms: dbRooms.value,
    dayKeys: roomPlanDayKeys(),
    startRoomIndex: start.roomIdx,
    endRoomIndex: currentRoomIdx,
    startDayIndex: minDayIdx,
    endDayIndex: maxDayIdx,
    selectionGroup: start.groupId,
    isSelectable: (room, date) => !isCellOccupied(room.room, date),
  })
  if (!rectangle.valid) return false

  rectangle.cells.forEach(cell => {
    if (!newSelection.some(item => item.room === cell.room && item.date === cell.date)) {
      newSelection.push(cell)
    }
  })
  selectedCells.value = newSelection
  return true
}

function handleGlobalCellMouseUp() {
  if (isDragSelecting.value) {
    isDragSelecting.value = false
    dragSelectionStart.value = null
    initialSelectedCells.value = []
    if (selectionDragBlockedMessage.value) {
      uiStore.showToast(selectionDragBlockedMessage.value, 'warning')
    }
    selectionDragBlockedMessage.value = ''
  }
  window.removeEventListener('mouseup', handleGlobalCellMouseUp)
}

function handleCellClick(roomItem, dayItem, dayIdx, event) {
  if (roomItem.isVirtual || isCellOccupied(roomItem.room, dayItem.fullDate)) {
    return
  }

  if (event.ctrlKey || event.metaKey) {
    if (!selectionDragMoved.value) {
      const dateStr = formatDateStr(dayItem.fullDate)
      const alreadySelected = selectedCells.value.some(c => c.room === roomItem.room && c.date === dateStr)
      if (!alreadySelected) {
        selectedCells.value.push({
          room: roomItem.room,
          date: dateStr,
          dayIdx,
          selectionGroup: ++selectionGroupCounter
        })
      }
    }
    selectionDragMoved.value = false
    return
  }

  if (!event.ctrlKey && !event.metaKey) {
    selectedCells.value = []
  }
}

const selectedRoomsRanges = computed(() => {
  if (selectedCells.value.length === 0) return []

  const groups = {}
  selectedCells.value.forEach(cell => {
    const groupKey = `${cell.room}:${cell.selectionGroup ?? cell.date}`
    if (!groups[groupKey]) groups[groupKey] = { room: cell.room, dates: [] }
    groups[groupKey].dates.push(cell.date)
  })

  const ranges = []
  Object.values(groups).forEach(group => {
    const dates = [...new Set(group.dates)].sort()
    if (dates.length === 0) return

    let blockStart = dates[0]
    let previous = dates[0]

    const pushBlock = (start, last) => {
      const nextDay = new Date(last)
      nextDay.setDate(nextDay.getDate() + 1)
      ranges.push({
        room: group.room,
        checkIn: start,
        checkOut: formatDateStr(nextDay),
        lastDate: last,
        nights: Math.max(1, Math.round((nextDay - new Date(start)) / (1000 * 60 * 60 * 24)))
      })
    }

    for (let i = 1; i < dates.length; i++) {
      const current = new Date(dates[i])
      const previousDate = new Date(previous)
      const diffDays = Math.round((current - previousDate) / (1000 * 60 * 60 * 24))
      if (diffDays !== 1) {
        pushBlock(blockStart, previous)
        blockStart = dates[i]
      }
      previous = dates[i]
    }

    pushBlock(blockStart, previous)
  })

  return ranges.sort((a, b) => a.room.localeCompare(b.room) || a.checkIn.localeCompare(b.checkIn))
})

const selectedDateRange = computed(() => {
  const ranges = selectedRoomsRanges.value
  return ranges.length > 0 ? ranges[0] : null
})

// Process bookings placement dynamically relative to the days grid
const processedBookings = computed(() => {
  const map = {}
  if (days.value.length === 0) return map

  const visibleStart = new Date(days.value[0].fullDate)
  visibleStart.setHours(0, 0, 0, 0)
  const visibleEnd = new Date(days.value[days.value.length - 1].fullDate)
  visibleEnd.setHours(23, 59, 59, 999)
  const visibleStartDateStr = formatDateStr(visibleStart)
  const visibleEndDateStr = formatDateStr(visibleEnd)

  const combinedList = [...bookings.value]
  dbRooms.value.forEach(room => {
    if (room.isVirtual) return
    if (room.active_locks && room.active_locks.length > 0) {
      room.active_locks.forEach(lock => {
        if (lock.is_active === 2 || lock.lock_status === 'Done') return
        combinedList.push({
          room: String(room.room),
          checkIn: lock.lock_start_date,
          checkOut: lock.lock_end_date,
          type: lock.lock_type?.toUpperCase() === 'OOS' ? 'OOS' : 'OOO',
          typeClass: room.type || 'DLXD',
          code: 'LOCK',
          name: lock.lock_reason || 'Bảo trì phòng',
          company: lock.lock_type?.toUpperCase() === 'OOS' ? 'Khóa OOS' : 'Khóa OOO',
          guestName: 'LOCK',
          nights: 1,
          checkoutHour: '12:00',
          adults: 0,
          children: 0,
          babies: 0,
          extraBed: 0,
          specialRequest: lock.lock_reason || '',
          lockUsername: lock.lock_username || lock.username || lock.created_by_user?.username || lock.created_by_user?.name || lock.created_by || '',
          price: '0',
          label: `${lock.lock_type?.toUpperCase() === 'OOS' ? 'OOS' : 'OOO'} - ${lock.lock_reason || 'Bảo trì'}`,
          isVirtual: false,
          bookingRoomId: lock.id || lock.lock_id,
          lockId: lock.id || lock.lock_id,
          phone: '',
          roomChargeDue: 0,
          serviceChargeDue: 0,
          totalAmount: 0,
          depositAmount: 0,
          paidAmount: 0,
          balance: 0
        })
      })
    }
  })

  combinedList.forEach(bk => {
    if (bk.bookingId && !matchesRoomPlanBookingFilters(bk)) return

    let checkInDate = parseDateTime(bk.checkIn)
    let checkOutDate = parseDateTime(bk.checkOut)

    const batchStay = batchResizeState.value?.stays.find(stay => (
      String(stay.booking.bookingRoomId) === String(bk.bookingRoomId)
    ))
    if (batchStay) {
      checkInDate = batchStay.tempCheckIn
      checkOutDate = batchStay.tempCheckOut
    } else if (resizeState.value && resizeState.value.booking.bookingRoomId === bk.bookingRoomId) {
      checkInDate = resizeState.value.tempCheckIn
      checkOutDate = resizeState.value.tempCheckOut
    }
    
    const checkInDateStr = formatDateStr(checkInDate)
    const checkOutDateStr = formatDateStr(checkOutDate)
    if (bk.isMoveHistory && checkInDateStr >= checkOutDateStr) return
    const isPersistedDayUse = Boolean(bk.isDayUse) && checkInDateStr === checkOutDateStr
    const isDayUse = Boolean(isPersistedDayUse || checkInDateStr === checkOutDateStr)
    const isLockItem = bk.code === 'LOCK' || bk.type === 'OOO' || bk.type === 'OOS'

    // Check if there is overlap with visible grid range
    if (isLockItem) {
      if (checkOutDate < visibleStart || checkInDate > visibleEnd) {
        return
      }
    } else if (isDayUse) {
      if (checkInDateStr < visibleStartDateStr || checkInDateStr > visibleEndDateStr) {
        return
      }
    } else {
      // Booking lưu trú qua đêm: kết thúc vào hoặc trước ngày bắt đầu hiển thị của lưới
      // (đã check-out trưa ngày visibleStartDateStr, không ở đêm đó) thì bỏ qua, tránh đè lên booking đến ngày đó.
      if (checkOutDateStr <= visibleStartDateStr || checkInDateStr > visibleEndDateStr) {
        return
      }
    }

    // Find start index
    let startIdx = 0
    let isCheckInVisible = true
    if (checkInDateStr >= visibleStartDateStr && checkInDateStr <= visibleEndDateStr) {
      startIdx = days.value.findIndex(d => {
        const dDate = new Date(d.fullDate)
        return dDate.getDate() === checkInDate.getDate() && 
               dDate.getMonth() === checkInDate.getMonth() && 
               dDate.getFullYear() === checkInDate.getFullYear()
      })
      if (startIdx === -1) {
        startIdx = 0
        isCheckInVisible = false
      }
    } else {
      isCheckInVisible = false
    }

    // Find end index
    let endIdx = days.value.length - 1
    let isCheckOutVisible = true
    if (checkOutDateStr >= visibleStartDateStr && checkOutDateStr <= visibleEndDateStr) {
      endIdx = days.value.findIndex(d => {
        const dDate = new Date(d.fullDate)
        return dDate.getDate() === checkOutDate.getDate() && 
               dDate.getMonth() === checkOutDate.getMonth() && 
               dDate.getFullYear() === checkOutDate.getFullYear()
      })
      if (endIdx === -1) {
        endIdx = days.value.length - 1
        isCheckOutVisible = false
      }
    } else {
      isCheckOutVisible = false
    }

    // Left offset ratio (0% to start at the left boundary of the first day cell if check-in was in the past)
    let leftRatio = showNights.value ? 0 : 0.5
    if (!isCheckInVisible) {
      leftRatio = 0
    }

    const checkOutHourMin = `${String(checkOutDate.getHours()).padStart(2, '0')}:${String(checkOutDate.getMinutes()).padStart(2, '0')}`
    const defineLockTime = hotelSettings.value?.FrmOOO_DefineLockByTime || '12:00'
    const cutoffTime = defineLockTime.length >= 5 ? defineLockTime.slice(0, 5) : '12:00'
    const isLockEndedEarly = isLockItem && (checkInDateStr !== checkOutDateStr) && (checkOutHourMin < cutoffTime)

    // Total columns spanned (occupy full cells or half cells)
    let baseSpan = endIdx - startIdx
    if (!isLockItem) {
      if (!showNights.value) {
        if (!isCheckInVisible && isCheckOutVisible) {
          baseSpan += 0.5
        } else if (isCheckInVisible && !isCheckOutVisible) {
          baseSpan += 0.5
        } else if (!isCheckInVisible && !isCheckOutVisible) {
          baseSpan += 1.0
        }
      }
    } else {
      baseSpan = isLockEndedEarly ? (endIdx - startIdx) : (endIdx - startIdx + 1)
    }
    let span = Math.max(1, baseSpan)
    if (bk.isMoveHistory) {
      // Dừng thanh trước ô ngày chuyển để phòng nguồn hiển thị được lượt mới.
      const endBoundary = isCheckOutVisible ? endIdx : days.value.length
      span = endBoundary - startIdx - leftRatio
    }
    // Dòng 322: đến và đi trong ngày thì vẽ kiểu trong ngày, có bật "Ở theo giờ" hay không.
    const isSameDayStay = !isLockItem && checkInDateStr === checkOutDateStr
    const dayUseLayout = resolveRoomPlanDayUseLayout({
      isDayUse: isSameDayStay,
      status: isPersistedDayUse ? bk.status : null,
      showNights: showNights.value,
      arrivalTime: bk.arrival_time,
      departureTime: bk.departure_time,
    })
    if (dayUseLayout) {
      leftRatio = dayUseLayout.leftRatio
      span = dayUseLayout.widthRatio
    }
    const showCheckOutIndicator = !showNights.value && isCheckOutVisible && !isSameDayStay && !bk.isMoveHistory

    // Calculate past days offset for text shift (Phương án 1: Trượt tự nhiên theo timeline quá khứ)
    const checkInMid = new Date(checkInDate)
    checkInMid.setHours(0, 0, 0, 0)
    const visibleStartMid = new Date(visibleStart)
    visibleStartMid.setHours(0, 0, 0, 0)

    let pastDaysOffset = 0
    if (!isCheckInVisible) {
      const diffDays = Math.max(0, Math.round((visibleStartMid.getTime() - checkInMid.getTime()) / (1000 * 60 * 60 * 24)))
      pastDaysOffset = isLockItem ? diffDays : Math.max(0, diffDays - (showNights.value ? 0 : 0.5))
    }

    // Formatting for tooltip display
    const checkInFormatted = `${String(checkInDate.getDate()).padStart(2, '0')}/${String(checkInDate.getMonth() + 1).padStart(2, '0')}`
    const checkOutFormatted = `${String(checkOutDate.getDate()).padStart(2, '0')}/${String(checkOutDate.getMonth() + 1).padStart(2, '0')}`
    const checkInTimeStr = `${String(checkInDate.getHours()).padStart(2, '0')}:${String(checkInDate.getMinutes()).padStart(2, '0')}`
    const checkOutTimeStr = `${String(checkOutDate.getHours()).padStart(2, '0')}:${String(checkOutDate.getMinutes()).padStart(2, '0')}`

    const formatFullDateTime = (d) => {
      const dd = String(d.getDate()).padStart(2, '0')
      const mm = String(d.getMonth() + 1).padStart(2, '0')
      const yyyy = d.getFullYear()
      const hh = String(d.getHours()).padStart(2, '0')
      const min = String(d.getMinutes()).padStart(2, '0')
      return `${dd}/${mm}/${yyyy} ${hh}:${min}`
    }

    const checkInFull = formatFullDateTime(checkInDate)
    const checkOutFull = formatFullDateTime(checkOutDate)

    const isCheckedOutDayUse = isCheckedOutDayUseBooking(bk)
    const item = {
      ...bk,
      startIndex: startIdx,
      endIndex: endIdx,
      leftRatio,
      span,
      pastDaysOffset,
      checkInDateStr: checkInFormatted,
      checkInTimeStr,
      checkOutDateStr: checkOutFormatted,
      checkOutTimeStr,
      checkInFull,
      checkOutFull,
      isCheckInVisible,
      isCheckOutVisible,
      showCheckOutIndicator,
      isDayUseLayout: Boolean(dayUseLayout),
      dayUseLayoutFallback: Boolean(dayUseLayout?.isFallback),
      isCheckedOutDayUse,
      isAvailability: isCheckedOutDayUse ? false : bk.isAvailability,
      // Dòng 395: giai đoạn giữ phòng để phát hiện trùng số phòng.
      _range: (bk.isMoveHistory || isCheckedOutDayUse) ? null : roomPlanStayRange({
        start: checkInDateStr,
        end: checkOutDateStr,
        isLock: isLockItem,
        isDayUse: Boolean(bk.isDayUse),
        lockEndedEarly: isLockEndedEarly
      })
    }

    if (!map[bk.room]) {
      map[bk.room] = []
    }
    map[bk.room].push(item)
  })

  // Dòng 395: các thanh trùng giai đoạn trên cùng số phòng được đánh dấu và
  // xếp thành nhiều làn để không che nhau.
  Object.keys(map).forEach(room => {
    map[room] = arrangeRoomPlanRowItems(map[room], { showNights: showNights.value })
    markRoomPlanConflicts(map[room])
  })

  return map
})

const dynamicStats = computed(() => {
  const numDays = days.value.length
  if (numDays === 0) {
    return {
      occ: [],
      av: [],
      ooo: [],
      occRooms: [],
      avRooms: [],
      oooRooms: [],
      allPeriodAvRooms: [],
      allPeriodOccRooms: [],
      allPeriodOooRooms: [],
      totalRooms: 0,
      sellable: [],
      totalOccSum: 0,
      totalAvSum: 0,
      totalOooSum: 0,
      totalOccPercent: '0.00'
    }
  }

  const physicalRooms = dbRooms.value.filter(r => !r.isVirtual && !r.is_internal && !r.excludeFromStatistics)
  const totalRooms = physicalRooms.length

  const occCounts = Array(numDays).fill(0)
  const oooCounts = Array(numDays).fill(0)
  const sellableCounts = Array(numDays).fill(0)
  const avCounts = Array(numDays).fill(0)

  const occRooms = Array(numDays).fill(null).map(() => [])
  const oooRooms = Array(numDays).fill(null).map(() => [])
  const avRooms = Array(numDays).fill(null).map(() => [])

  // Include booking rooms that do not have a physical room number in OCC.
  // Keep them out of the room grid, but subtract them from AV like the legacy availability rule.
  const unassignedOccByDay = Array(numDays).fill(null).map(() => [])
  bookings.value.forEach(item => {
    if (!item.isVirtual || !item.isAvailability || isCheckedOutDayUseBooking(item) || item.type === 'OOO' || item.type === 'OOS') return
    if (!matchesRoomPlanBookingFilters(item)) return
    if (selectedRoomTypes.value.length > 0 && !selectedRoomTypes.value.includes(item.typeClass)) return

    const itemCheckIn = parseDateTime(item.checkIn)
    const itemCheckOut = parseDateTime(item.checkOut)
    itemCheckIn.setHours(0, 0, 0, 0)
    itemCheckOut.setHours(0, 0, 0, 0)

    for (let idx = 0; idx < numDays; idx++) {
      const dayDate = new Date(days.value[idx].fullDate)
      dayDate.setHours(0, 0, 0, 0)
      const isDayUse = item.isDayUse && formatDateStr(itemCheckIn) === formatDateStr(itemCheckOut)
      if (isDayUse ? dayDate.getTime() === itemCheckIn.getTime() : (dayDate >= itemCheckIn && dayDate < itemCheckOut)) {
        unassignedOccByDay[idx].push(item.code || `BookingRoom ${item.bookingRoomId}`)
      }
    }
  })

  for (let idx = 0; idx < numDays; idx++) {
    let occ = 0
    let ooo = 0

    physicalRooms.forEach(room => {
      const roomNo = room.room
      const items = processedBookings.value[roomNo] || []
      
      const hasGuest = items.some(item => {
        if (!item.isAvailability || isCheckedOutDayUseBooking(item) || item.type === 'OOO' || item.type === 'OOS') return false
        return item.isDayUse
          ? idx === item.startIndex
          : idx >= item.startIndex && idx < item.endIndex
      })

      const hasLock = items.some(item => {
        if (item.type !== 'OOO' && item.type !== 'OOS') return false
        if (idx < item.startIndex || idx > item.endIndex) return false
        // Nếu ngày đang xét là ngày kết thúc và khác ngày bắt đầu:
        if (idx === item.endIndex && item.startIndex !== item.endIndex) {
          const defineLockTime = hotelSettings.value?.FrmOOO_DefineLockByTime || '12:00'
          const cutoffTime = defineLockTime.length >= 5 ? defineLockTime.slice(0, 5) : '12:00'
          const lockEndTime = item.checkOutTimeStr || '12:00'
          if (lockEndTime < cutoffTime) {
            return false // Mở khóa trước giờ quy định => ngày kết thúc không tính là phòng khóa
          }
        }
        return true
      })

      if (hasGuest) {
        occ++
        occRooms[idx].push(roomNo)
      } else if (hasLock) {
        ooo++
        oooRooms[idx].push(roomNo)
      } else {
        avRooms[idx].push(roomNo)
      }
    })

    occCounts[idx] = occ + unassignedOccByDay[idx].length
    occRooms[idx].push(...unassignedOccByDay[idx].map(code => `${code} (chưa gán)`))
    oooCounts[idx] = ooo
    sellableCounts[idx] = Math.max(0, totalRooms - ooo)
    avCounts[idx] = Math.max(0, sellableCounts[idx] - occCounts[idx])
  }

  const totalOccSum = occCounts.reduce((a, b) => a + b, 0)
  const totalAvSum = avCounts.reduce((a, b) => a + b, 0)
  const totalOooSum = oooCounts.reduce((a, b) => a + b, 0)
  const totalSellable = sellableCounts.reduce((a, b) => a + b, 0)
  const totalOccPercent = totalSellable > 0 ? ((totalOccSum / totalSellable) * 100).toFixed(2) : '0.00'

  const allPeriodAvRooms = physicalRooms.map(r => r.room).filter(roomNo => {
    for (let idx = 0; idx < numDays; idx++) {
      if (!avRooms[idx].includes(roomNo)) return false
    }
    return true
  }).sort((a, b) => a.localeCompare(b))

  const allPeriodOccRooms = physicalRooms.map(r => r.room).filter(roomNo => {
    for (let idx = 0; idx < numDays; idx++) {
      if (occRooms[idx].includes(roomNo)) return true
    }
    return false
  }).sort((a, b) => a.localeCompare(b))

  const allPeriodOooRooms = physicalRooms.map(r => r.room).filter(roomNo => {
    for (let idx = 0; idx < numDays; idx++) {
      if (oooRooms[idx].includes(roomNo)) return true
    }
    return false
  }).sort((a, b) => a.localeCompare(b))

  return {
    occ: occCounts,
    av: avCounts,
    ooo: oooCounts,
    sellable: sellableCounts,
    occRooms,
    avRooms,
    oooRooms,
    allPeriodAvRooms,
    allPeriodOccRooms,
    allPeriodOooRooms,
    totalRooms,
    totalOccSum,
    totalAvSum,
    totalOooSum,
    totalOccPercent
  }
})

// Tooltip positioning & hover states
const hoveredBooking = ref(null)
const tooltipX = ref(0)
const tooltipY = ref(0)
const tooltipBelow = ref(false)

watch(showNotes, (newVal) => {
  if (!newVal) {
    hoveredBooking.value = null
  }
})

function showTooltip(booking, event) {
  if (!showNotes.value || draggedBooking.value) return
  hoveredBooking.value = booking
  updateTooltipPosition(event)
}


function updateTooltipPosition(event) {
  if (draggedBooking.value) return
  const tooltipWidth = 360
  const tooltipHeight = 420
  const minTop = 65 // Không bị khuất dưới thanh tabbar ở trên
  const padding = 10

  let rect = null
  if (event && event.currentTarget && event.currentTarget.getBoundingClientRect) {
    rect = event.currentTarget.getBoundingClientRect()
  }

  let left = 0
  let top = 0

  if (rect) {
    // Hiển thị bên PHẢI thẻ booking
    left = rect.right + 12
    if (left + tooltipWidth > window.innerWidth - padding) {
      // Nếu tràn mép phải màn hình thì chuyển sang bên TRÁI thẻ booking
      left = rect.left - tooltipWidth - 12
    }
    top = rect.top
  } else {
    left = event.clientX + 15
    if (left + tooltipWidth > window.innerWidth - padding) {
      left = event.clientX - tooltipWidth - 15
    }
    top = event.clientY
  }

  // Đảm bảo không tràn lề ngang màn hình
  if (left < padding) left = padding
  if (left + tooltipWidth > window.innerWidth - padding) {
    left = window.innerWidth - tooltipWidth - padding
  }

  // Khống chế không bị khuất dưới tabbar top (minTop) và không vượt quá đáy màn hình
  if (top + tooltipHeight > window.innerHeight - padding) {
    top = window.innerHeight - tooltipHeight - padding
  }
  if (top < minTop) {
    top = minTop
  }

  tooltipX.value = left
  tooltipY.value = top
}

function hideTooltip() {
  hoveredBooking.value = null
}

// Map legend colors to Tailwind classes
function getBookingClass(type) {
  if (type === 'InHouse') return 'bg-[#c9eeff] text-black border-[#7dd3fc]'
  if (type === 'Reservation') return 'bg-[#fef3c7] text-black border-[#fde68a]'
  if (type === 'Late Checkout') return 'bg-[#fef9c3] text-black border-[#fef08a]'
  if (type === 'CheckedOut') return 'bg-slate-200 text-black border-slate-300'
  if (type === 'Moved') return 'bg-slate-200 text-black border-slate-300'
  if (type === 'Guaranteed') return 'bg-[#dcfce7] text-black border-[#bbf7d0]'
  if (type === 'Allotment') return 'bg-[#ffedd5] text-black border-[#fed7aa]'
  if (type === 'Waiting') return 'bg-[#fee2e2] text-black border-[#fca5a5]'
  if (type === 'OOO') return 'bg-[repeating-linear-gradient(-45deg,#3b82f6,#3b82f6_5px,#60a5fa_5px,#60a5fa_10px)] text-black border-blue-400'
  if (type === 'OOS') return 'bg-[repeating-linear-gradient(-45deg,#94a3b8,#94a3b8_5px,#cbd5e1_5px,#cbd5e1_10px)] text-black border-slate-400'
  return 'bg-[#1e293b] text-black border-slate-700'
}

// Dòng 395: thanh trùng phòng chia đôi (hoặc nhiều làn) chiều cao ô.
function conflictBarStyle(bk) {
  const laneCount = Math.max(1, Number(bk.conflictLaneCount) || 1)
  const laneHeight = 33 / laneCount
  return {
    top: `${2 + (Number(bk.conflictLane) || 0) * laneHeight}px`,
    height: `${Math.max(8, laneHeight - 1)}px`,
    zIndex: 15
  }
}

function getBookingStyle(type, registrationColor = '') {
  if (type === 'OOO') {
    const oooVal = hotelSettings.value?.RoomPlan_ColorOOO
    const color = (oooVal && oooVal !== '#107eeb') ? oooVal : '#3b82f6'
    const stripe = color === '#3b82f6' ? '#60a5fa' : 'rgba(255, 255, 255, 0.45)'
    return {
      background: `repeating-linear-gradient(-45deg, ${color}, ${color} 5px, ${stripe} 5px, ${stripe} 10px)`,
      borderColor: color,
      color: '#000000'
    }
  }
  if (type === 'OOS') {
    const oosVal = hotelSettings.value?.RoomPlan_ColorOOS
    const color = (oosVal && oosVal !== '#107eeb') ? oosVal : '#94a3b8'
    const stripe = color === '#94a3b8' ? '#cbd5e1' : 'rgba(255, 255, 255, 0.45)'
    return {
      background: `repeating-linear-gradient(-45deg, ${color}, ${color} 5px, ${stripe} 5px, ${stripe} 10px)`,
      borderColor: color,
      color: '#000000'
    }
  }
  if (type === 'CheckedOut') {
    return { backgroundColor: '#cbd5e1', borderColor: '#94a3b8', color: '#000000' }
  }
  if (type === 'Moved') {
    return { backgroundColor: '#cbd5e1', borderColor: '#94a3b8', color: '#000000' }
  }
  if (type === 'InHouse') {
    const color = hotelSettings.value?.RoomPlan_ColorRoomInhouse || '#4a90e2'
    return { backgroundColor: color, borderColor: color, color: '#000000' }
  }
  if (type === 'Late Checkout') {
    const color = hotelSettings.value?.RoomPlan_ColorRoomLateCheckout || '#FCF55F'
    return { backgroundColor: color, borderColor: color, color: '#000000' }
  }
  if (type === 'Reservation' || type === 'Guaranteed') {
    const color = hotelSettings.value?.RoomPlan_ColorRoomReservation || '#E3E8C4'
    return { backgroundColor: color, borderColor: color, color: '#000000' }
  }
  if (type === 'Waiting') {
    return { backgroundColor: '#FEE2E2', borderColor: '#FCA5A5', color: '#000000' }
  }
  if (type === 'Allotment') {
    return { backgroundColor: '#FFEDD5', borderColor: '#FED7AA', color: '#000000' }
  }
  if (registrationColor) {
    return { backgroundColor: registrationColor, borderColor: registrationColor, color: '#000000' }
  }
  return { color: '#000000' }
}

function getBookingStatusColor(booking) {
  if (booking?.type === 'OOO') return '#3b82f6'
  if (booking?.type === 'OOS') return '#94a3b8'
  const style = getBookingStyle(booking?.type, booking?.registrationStatusColor)
  return style.backgroundColor || style.borderColor || '#94a3b8'
}

function getLegendStyle(name) {
  return getBookingStyle(name)
}

function getLegendLineColor(name) {
  const match = (registrationStatuses.value || []).find(s => 
    s.name?.toLowerCase() === name.toLowerCase() ||
    s.code?.toLowerCase() === name.toLowerCase()
  )
  if (match && (match.color || match.booking_status_color)) {
    return match.color || match.booking_status_color
  }
  if (name === 'Guaranteed') return '#4ce410'
  if (name === 'Waiting') return '#ef4444'
  if (name === 'Allotment') return '#f97316'
  if (name === 'None Guaranteed' || name === 'Reservation') return '#c7d9e0'
  const style = getBookingStyle(name)
  return style.backgroundColor || style.borderColor || '#3b82f6'
}

// Sum stats at bottom
const occStats = [108, 111, 90, 92, 105, 96, 87, 88, 99, 88, 84, 85, 66, 63, 83, 80, 48, 67, 61, 35, 47]
const avStats = [23, 20, 41, 39, 26, 35, 44, 43, 32, 43, 47, 46, 65, 68, 48, 51, 83, 64, 70, 96, 84]

async function handleViewClick() {
  try {
    const [settingsRes] = await Promise.allSettled([
      fetchHotelSettings(),
      loadBookings()
    ])
    if (settingsRes.status === 'fulfilled' && settingsRes.value?.data?.data) {
      hotelSettings.value = settingsRes.value.data.data
    }
  } catch (err) {
    await loadBookings()
  }
  uiStore.showToast('Đã tải lại kế hoạch phòng!', 'success')
}

// Context Menu State
const contextMenu = ref({
  show: false,
  x: 0,
  y: 0,
  type: null, // 'cell' | 'green-booking' | 'blue-booking'
  booking: null,
  room: null,
  day: null
})

function handleCellContextMenu(roomItem, dayItem, event) {
  event.preventDefault()
  
  if (isCellOccupied(roomItem.room, dayItem.fullDate)) {
    return
  }

  const dateStr = formatDateStr(dayItem.fullDate)

  // Giữ nguyên vùng đang chọn để thao tác Tạo áp dụng cho toàn bộ các phòng đã chọn.
  // Chỉ tự chọn ô được bấm khi người dùng chưa chọn ô nào trước đó.
  if (selectedCells.value.length === 0) {
    selectedCells.value = [{
      room: roomItem.room,
      date: dateStr,
      dayIdx: days.value.findIndex(d => formatDateStr(d.fullDate) === dateStr)
    }]
  }

  const menuType = 'cell-actions'

  let x = event.clientX
  let y = event.clientY
  const menuWidth = 180
  const menuHeight = menuType === 'cell-actions' ? 120 : 50

  if (x + menuWidth > window.innerWidth) {
    x = window.innerWidth - menuWidth - 8
  }
  if (y + menuHeight > window.innerHeight) {
    y = window.innerHeight - menuHeight - 8
  }

  contextMenu.value = {
    show: true,
    x: x,
    y: y,
    type: menuType,
    booking: null,
    room: roomItem,
    day: dayItem
  }
}

function handleBookingDblClick(booking) {
  if (isHousekeepingModule.value || booking.code === 'LOCK' || booking.isMoveHistory) return
  emit('edit-booking', { code: booking.code, id: booking.bookingId })
}

const selectedRoomPlanBookings = computed(() => {
  const selectedIds = new Set(selectedBookingRoomIds.value.map(id => String(id)))
  if (selectedIds.size === 0) return []

  const bookingsById = new Map()
  Object.values(processedBookings.value).flat().forEach(booking => {
    const roomId = String(booking.bookingRoomId ?? '')
    if (selectedIds.has(roomId) && !bookingsById.has(roomId)) bookingsById.set(roomId, booking)
  })
  return [...bookingsById.values()]
})

function isRoomPlanBatchEligible(booking) {
  return !isHousekeepingModule.value
    && booking.code !== 'LOCK'
    && !booking.isDayUse
    && !booking.isDoNotMove
    && ['Reservation', 'Guaranteed', 'Tentative', 'Allotment'].includes(booking.type)
}

function isRoomPlanBatchSelected(booking) {
  return selectedBookingRoomIds.value.some(id => String(id) === String(booking.bookingRoomId))
}

function handleBookingClick(booking, event) {
  if (suppressBookingClick) {
    suppressBookingClick = false
    return
  }

  if (!event.ctrlKey && !event.metaKey) {
    selectedBookingRoomIds.value = []
    return
  }

  if (booking.isMoveHistory) return

  if (!isRoomPlanBatchEligible(booking)) {
    uiStore.showToast('Chỉ chọn cùng lúc các phòng đặt trước, không phải phòng ở theo giờ hoặc khóa chuyển phòng.', 'warning')
    return
  }

  const roomId = String(booking.bookingRoomId)
  if (isRoomPlanBatchSelected(booking)) {
    selectedBookingRoomIds.value = selectedBookingRoomIds.value.filter(id => String(id) !== roomId)
    return
  }

  const selected = selectedRoomPlanBookings.value
  if (selected.length > 0 && selected.some(item => String(item.bookingId) !== String(booking.bookingId))) {
    uiStore.showToast('Chỉ được thay đổi giai đoạn cùng lúc cho các phòng thuộc cùng một đăng ký.', 'warning')
    return
  }

  selectedBookingRoomIds.value = [...selectedBookingRoomIds.value, roomId]
}

function startBatchResize(bookings, type, event, sourceBooking) {
  const stays = bookings.map(booking => {
    const originalCheckIn = parseDateTime(booking.checkIn)
    const originalCheckOut = parseDateTime(booking.checkOut)
    return {
      booking,
      originalCheckIn,
      originalCheckOut,
      tempCheckIn: new Date(originalCheckIn),
      tempCheckOut: new Date(originalCheckOut),
    }
  })
  if (stays.length < 2) return
  const sourceStay = stays.find(stay => String(stay.booking.bookingRoomId) === String(sourceBooking.bookingRoomId))
  if (!sourceStay) return

  event.preventDefault()
  event.stopPropagation()
  const td = event.target.closest('td')
  batchResizeState.value = {
    type,
    initialX: event.clientX,
    cellWidth: td ? td.getBoundingClientRect().width : 100,
    sourceOriginalCheckOut: sourceStay.originalCheckOut,
    stays,
  }
  window.addEventListener('mousemove', handleBatchResizeMouseMove)
  window.addEventListener('mouseup', handleBatchResizeMouseUp)
}

function handleBatchResizeMouseMove(event) {
  const state = batchResizeState.value
  if (!state || isHousekeepingModule.value) return
  const cellDelta = Math.round((event.clientX - state.initialX) / state.cellWidth)
  const targetDeparture = new Date(state.sourceOriginalCheckOut)
  targetDeparture.setDate(targetDeparture.getDate() + cellDelta)
  const proposed = state.stays.map(stay => {
    const tempCheckIn = new Date(stay.originalCheckIn)
    const tempCheckOut = new Date(stay.originalCheckOut)
    if (state.type === 'start') tempCheckIn.setDate(tempCheckIn.getDate() + cellDelta)
    else tempCheckOut.setTime(targetDeparture.getTime())
    return { ...stay, tempCheckIn, tempCheckOut }
  })

  const isValid = proposed.every(stay => state.type === 'start'
    ? stay.tempCheckIn < stay.originalCheckOut
    : stay.tempCheckOut > stay.originalCheckIn)
  if (isValid) batchResizeState.value.stays = proposed
}

async function handleBatchResizeMouseUp() {
  window.removeEventListener('mousemove', handleBatchResizeMouseMove)
  window.removeEventListener('mouseup', handleBatchResizeMouseUp)

  const state = batchResizeState.value
  batchResizeState.value = null
  if (!state || isHousekeepingModule.value) return

  const stays = state.stays.map(stay => ({
    room_id: stay.booking.bookingRoomId,
    arrival_date: formatDateStr(stay.tempCheckIn),
    departure_date: formatDateStr(stay.tempCheckOut),
  }))
  const changed = stays.some((stay, index) => (
    stay.arrival_date !== formatDateStr(state.stays[index].originalCheckIn)
    || stay.departure_date !== formatDateStr(state.stays[index].originalCheckOut)
  ))
  if (!changed) return

  const bookingId = state.stays[0].booking.bookingId
  const payload = { stays }
  try {
    emit('loading', true)
    let response
    try {
      response = await bulkUpdateRoomPlanBookingRoomStays(bookingId, payload)
    } catch (resizeError) {
      const errorData = resizeError.response?.data
      if (errorData?.code !== 'overbooking_confirmation_required') throw resizeError
      const confirmed = await uiStore.confirm({
        title: 'Cảnh báo overbooking',
        message: errorData.message || 'Loại phòng đang bị over, bạn có muốn tiếp tục?',
        confirmText: 'Tiếp tục',
        cancelText: 'Hủy',
      })
      if (!confirmed) return
      response = await bulkUpdateRoomPlanBookingRoomStays(bookingId, { ...payload, confirm_overbooking: true })
    }

    if (!response?.data?.success) {
      uiStore.showToast(response?.data?.message || 'Không thể cập nhật ngày lưu trú.', 'error')
      return
    }
    selectedBookingRoomIds.value = []
    uiStore.showToast(response.data.warning || 'Cập nhật ngày lưu trú thành công!', response.data.warning ? 'warning' : 'success')
  } catch (err) {
    console.error(err)
    uiStore.showToast(err.response?.data?.message || 'Không thể cập nhật ngày lưu trú.', 'error')
  } finally {
    await loadBookings()
    emit('loading', false)
  }
}

function startResize(bk, type, event) {
  if (isHousekeepingModule.value) return
  if (bk.code === 'LOCK' || bk.isMoveHistory) return

  if (bk.type === 'InHouse') {
    uiStore.showToast('Phòng đang In-house không được phép thay đổi ngày trên Room Plan.', 'warning')
    return
  }
  if (bk.type === 'CheckedOut') {
    uiStore.showToast('Phòng đã Check-out không được phép thay đổi ngày trên Room Plan.', 'warning')
    return
  }

  // Only allow resizing for reservation types
  const allowedResizeTypes = ['Reservation', 'Guaranteed', 'Tentative', 'Allotment']
  if (!allowedResizeTypes.includes(bk.type)) {
    uiStore.showToast('Chỉ cho phép thay đổi ngày đối với phòng trạng thái Đặt trước (Reservation).', 'warning')
    return
  }

  // Check permission for left handle (start / arrival date change)
  if (type === 'start') {
    const isAllowChangeArrival = Number(hotelSettings.value?.RoomPlan_AllowChangeArrivalDate) === 1
    if (!isAllowChangeArrival) {
      uiStore.showToast('Không cho phép thay đổi ngày đến trên Room Plan (Cấu hình RoomPlan_AllowChangeArrivalDate đang tắt)', 'warning')
      return
    }
  }

  const selectedBatch = selectedRoomPlanBookings.value
  // Legacy Room Plan only shares the right-edge (departure) resize. Dragging
  // a left edge remains a single-room arrival-date change.
  if (type === 'end' && selectedBatch.length > 1 && selectedBatch.some(item => String(item.bookingRoomId) === String(bk.bookingRoomId))) {
    startBatchResize(selectedBatch, type, event, bk)
    return
  }

  event.preventDefault()
  event.stopPropagation()

  const td = event.target.closest('td')
  const cellWidth = td ? td.getBoundingClientRect().width : 100

  const checkInDate = parseDateTime(bk.checkIn)
  const checkOutDate = parseDateTime(bk.checkOut)

  resizeState.value = {
    booking: bk,
    type,
    initialX: event.clientX,
    cellWidth,
    originalCheckIn: checkInDate,
    originalCheckOut: checkOutDate,
    tempCheckIn: new Date(checkInDate),
    tempCheckOut: new Date(checkOutDate)
  }

  window.addEventListener('mousemove', handleResizeMouseMove)
  window.addEventListener('mouseup', handleResizeMouseUp)
}

function handleResizeMouseMove(event) {
  if (isHousekeepingModule.value) {
    resizeState.value = null
    return
  }
  if (!resizeState.value) return

  const { type, initialX, cellWidth, originalCheckIn, originalCheckOut } = resizeState.value
  const deltaX = event.clientX - initialX
  const cellDelta = Math.round(deltaX / cellWidth)

  if (type === 'start') {
    const newCheckIn = new Date(originalCheckIn)
    newCheckIn.setDate(originalCheckIn.getDate() + cellDelta)
    
    // Validate: cannot exceed or meet checkout (must be at least 1 day before checkout)
    const checkOutLimit = new Date(originalCheckOut)
    checkOutLimit.setDate(originalCheckOut.getDate() - 1)
    
    const newCheckInDay = new Date(newCheckIn).setHours(0, 0, 0, 0)
    const checkOutLimitDay = new Date(checkOutLimit).setHours(0, 0, 0, 0)

    if (newCheckInDay <= checkOutLimitDay) {
      resizeState.value.tempCheckIn = newCheckIn
    }
  } else {
    const newCheckOut = new Date(originalCheckOut)
    newCheckOut.setDate(originalCheckOut.getDate() + cellDelta)
    
    // Validate: cannot be equal to or before checkin (must be at least 1 day after checkin)
    const checkInLimit = new Date(originalCheckIn)
    checkInLimit.setDate(originalCheckIn.getDate() + 1)
    
    const newCheckOutDay = new Date(newCheckOut).setHours(0, 0, 0, 0)
    const checkInLimitDay = new Date(checkInLimit).setHours(0, 0, 0, 0)

    if (newCheckOutDay >= checkInLimitDay) {
      resizeState.value.tempCheckOut = newCheckOut
    }
  }
}

async function handleResizeMouseUp(event) {
  window.removeEventListener('mousemove', handleResizeMouseMove)
  window.removeEventListener('mouseup', handleResizeMouseUp)

  if (!resizeState.value) return
  const state = resizeState.value
  resizeState.value = null
  if (isHousekeepingModule.value) return

  const checkInStr = formatDateStr(state.tempCheckIn)
  const checkOutStr = formatDateStr(state.tempCheckOut)

  const originalCheckInStr = formatDateStr(state.originalCheckIn)
  const originalCheckOutStr = formatDateStr(state.originalCheckOut)

  if (checkInStr !== originalCheckInStr || checkOutStr !== originalCheckOutStr) {
    try {
      emit('loading', true)
      
      const payload = {
        arrival_date: checkInStr,
        departure_date: checkOutStr
      }

      let res
      try {
        res = await updateRoomPlanBookingRoomStay(state.booking.bookingId, state.booking.bookingRoomId, payload)
      } catch (resizeError) {
        const errorData = resizeError.response?.data
        if (errorData?.code !== 'overbooking_confirmation_required') throw resizeError

        const confirmed = await uiStore.confirm({
          title: 'Cảnh báo overbooking',
          message: errorData.message || 'Loại phòng đang bị over, bạn có muốn tiếp tục?',
          confirmText: 'Tiếp tục',
          cancelText: 'Hủy'
        })
        if (!confirmed) {
          await loadBookings()
          return
        }

        res = await updateRoomPlanBookingRoomStay(state.booking.bookingId, state.booking.bookingRoomId, {
          ...payload,
          confirm_overbooking: true
        })
      }

      if (res && res.data && res.data.success) {
        if (res.data.warning) {
          uiStore.showToast(res.data.warning, 'warning')
        } else {
          uiStore.showToast('Cập nhật ngày lưu trú thành công!', 'success')
        }
      } else {
        uiStore.showToast(res?.data?.message || 'Không thể cập nhật ngày lưu trú.', 'error')
      }
      await loadBookings()
    } catch (err) {
      console.error(err)
      uiStore.showToast(err.response?.data?.message || 'Không thể cập nhật ngày lưu trú.', 'error')
      await loadBookings()
    } finally {
      emit('loading', false)
    }
  }
}

function handleBookingContextMenu(booking, event) {
  if (booking.isMoveHistory || isCheckedOutDayUseBooking(booking)) return

  event.preventDefault()
  event.stopPropagation()

  const isRoomLock = booking.code === 'LOCK' || booking.type === 'OOO' || booking.type === 'OOS' || booking.isLockRoom
  if (isHousekeepingModule.value && !isRoomLock) return
  
  let x = event.clientX
  let y = event.clientY
  const menuWidth = 180
  
  let type = 'green-booking'
  if (booking.code === 'LOCK' || booking.type === 'OOO' || booking.type === 'OOS' || booking.isLockRoom) {
    type = 'lock-actions'
  } else if (booking.type === 'InHouse') {
    type = 'blue-booking'
  } else if (booking.type === 'Guaranteed') {
    type = 'green-booking'
  } else {
    type = 'green-booking'
  }

  const menuHeight = type === 'lock-actions' ? 50 : (type === 'green-booking' ? 150 : 50)

  if (x + menuWidth > window.innerWidth) {
    x = window.innerWidth - menuWidth - 8
  }
  if (y + menuHeight > window.innerHeight) {
    y = window.innerHeight - menuHeight - 8
  }

  contextMenu.value = {
    show: true,
    x: x,
    y: y,
    type: type,
    booking: booking,
    room: null,
    day: null
  }
}

function closeContextMenu() {
  contextMenu.value.show = false
}

async function loadDropdownsAndPrices() {
  try {
    const promises = []
    if (allCompanies.value.length === 0) promises.push(fetchCompanies().catch(() => ({ data: [] })))
    else promises.push(Promise.resolve({ data: allCompanies.value }))

    if (rateCodes.value.length === 0) promises.push(fetchRoomRateCodes().catch(() => ({ data: [] })))
    else promises.push(Promise.resolve({ data: rateCodes.value }))

    if (standardRates.value.length === 0) promises.push(http.get('/standard-rates').catch(() => ({ data: { data: [] } })))
    else promises.push(Promise.resolve({ data: standardRates.value }))

    if (allMarkets.value.length === 0) promises.push(fetchMarkets().catch(() => ({ data: [] })))
    else promises.push(Promise.resolve({ data: allMarkets.value }))

    if (allCustomerSources.value.length === 0) promises.push(fetchCustomerSources().catch(() => ({ data: [] })))
    else promises.push(Promise.resolve({ data: allCustomerSources.value }))

    promises.push(fetchBookingInitDropdowns().catch(() => ({ data: {} })))

    const [compRes, rcRes, srRes, mktRes, srcRes, initRes] = await Promise.all(promises)
    
    if (compRes?.data) allCompanies.value = compRes.data.data || compRes.data || []
    if (rcRes?.data) rateCodes.value = rcRes.data.data || rcRes.data || []
    if (srRes?.data) standardRates.value = srRes.data.data || srRes.data || []
    if (mktRes?.data) allMarkets.value = mktRes.data.data || mktRes.data || []
    if (srcRes?.data) allCustomerSources.value = srcRes.data.data || srcRes.data || []
    registrationStatuses.value = initRes?.data?.data?.registration_statuses || []
    quickBookingDefaultCompanyId.value = initRes?.data?.data?.hotel_settings?.CompanyDefault ?? null

    const configuredCompany = getConfiguredQuickBookingCompany()
    if (configuredCompany) {
      applyQuickBookingCompany(configuredCompany)
    } else {
      quickBookingForm.value.companyId = null
      quickBookingForm.value.company = ''
      quickBookingCompanySearch.value = ''
    }
    // Fallback if not set
    if (!quickBookingForm.value.marketId && allMarkets.value.length > 0) {
      quickBookingForm.value.marketId = allMarkets.value[0].id
    }
    if (!quickBookingForm.value.customerSourceId && allCustomerSources.value.length > 0) {
      quickBookingForm.value.customerSourceId = allCustomerSources.value[0].id
    }
  } catch (err) {
    console.error('Error loading quick booking data:', err)
  }
}

loadDropdownsAndPrices()

function getRoomUnitPrice(roomNo, rateCodeMa, stayDate = null) {
  const roomObj = roomStore.rooms ? roomStore.rooms.find(r => String(r.room_number) === String(roomNo)) : null
  const roomClassId = roomObj ? roomObj.room_class_id : null
  const roomFormId = roomObj ? roomObj.room_form_id : null

  const rateCode = normalizeRoomPlanQuickBookingRateCode(rateCodeMa)
  if (rateCode) {
    const rateCodePrice = resolveRateCodePrice(rateCodes.value, {
      rateCode,
      roomClassCode: roomObj?.room_class?.code || roomObj?.roomClass?.Ma || roomObj?.room_class_code || roomObj?.roomClass?.code || '',
      roomForm: roomObj?.room_form?.name || roomObj?.roomForm?.name || roomObj?.room_form_name || '',
      date: stayDate,
      roomClassId,
    })
    if (rateCodePrice !== null) return Number(rateCodePrice)
  }

  // Không chọn Rate Code: chỉ lấy giá phòng chuẩn; giá 0 là hợp lệ.
  if (standardRates.value && standardRates.value.length > 0 && roomClassId) {
    const matchedSr = standardRates.value.find(sr =>
      Number(sr.room_class_id) === Number(roomClassId) &&
      (!roomFormId || Number(sr.room_form_id) === Number(roomFormId))
    )
    if (matchedSr) return Number(matchedSr.room_price) || 0
  }

  return 0
}

function calculateQuickBookingPrice() {
  const ranges = selectedRoomsRanges.value
  if (!ranges || ranges.length === 0) {
    quickBookingUseConfiguredPricePerRoom.value = false
    return 0
  }

  // Rate trên form tạo nhanh là đơn giá cho 1 đêm / 1 phòng, không phải tổng tiền booking.
  // Nếu các phòng được chọn có giá chuẩn khác nhau, để 0 để người dùng chủ động nhập giá chung.
  const rateCode = selectedQuickBookingRateCodeValue.value
  const unitRates = ranges.map(range => getRoomUnitPrice(range.room, rateCode, range.checkIn))
  const rateMode = resolveRoomPlanQuickBookingRateMode({
    unitRates,
    rateCode,
  })
  quickBookingUseConfiguredPricePerRoom.value = rateMode.useConfiguredPricePerRoom
  quickBookingRateSource.value = rateCode ? 'rate-code' : 'standard'
  setQuickBookingRate(rateMode.formRate)
  return quickBookingForm.value.rate
}

async function triggerMenuAction(actionName) {
  if (isHousekeepingModule.value && !housekeepingAllowedRoomPlanActions.has(actionName)) {
    closeContextMenu()
    return
  }
  closeContextMenu()
  
  if (actionName === 'Tạo') {
    showQuickBookingModal.value = true
    quickBookingCompanySearch.value = ''
    quickBookingRateSource.value = 'standard'
    quickBookingHasManualRate.value = false
    quickBookingRateInput.value = ''
    quickBookingForm.value = {
      company: '',
      companyId: null,
      marketId: null,
      customerSourceId: null,
      marketSegment: 'Free Individual Traveler',
      sourceCode: 'Free Individual Traveler',
      bookingName: 'Walkin Guest',
      registrationStatusId: null,
      rateCode: '',
      rate: '0'
    }
    await loadDropdownsAndPrices()
    calculateQuickBookingPrice()
  } else if (actionName === 'Khóa phòng OOO') {
    lockRoomType.value = 'OOO'
    lockRoomForm.value.note = ''
    lockRoomModalPosition.value = null
    showLockRoomModal.value = true
  } else if (actionName === 'Khóa phòng OOS') {
    lockRoomType.value = 'OOS'
    lockRoomForm.value.note = ''
    lockRoomModalPosition.value = null
    showLockRoomModal.value = true
  } else if (actionName === 'Danh sách chờ') {
    showWaitingList.value = true
  } else if (actionName === 'Gỡ số phòng') {
    const booking = contextMenu.value.booking
    if (booking && booking.bookingId && booking.bookingRoomId) {
      try {
        loadingBookings.value = true
        emit('loading', true)
        const res = await unassignRoom(booking.bookingId, booking.bookingRoomId)
        if (res && res.data && res.data.success) {
          uiStore.showToast('Đã gỡ số phòng thành công!', 'success')
          await loadBookings()
        } else {
          uiStore.showToast(res?.data?.message || 'Có lỗi xảy ra khi gỡ số phòng.', 'error')
        }
      } catch (err) {
        console.error(err)
        uiStore.showToast('Không thể kết nối đến máy chủ.', 'error')
      } finally {
        loadingBookings.value = false
        emit('loading', false)
      }
    } else {
      uiStore.showToast('Không tìm thấy thông tin đăng ký.', 'error')
    }
  } else if (actionName === 'Mở khóa phòng') {
    const booking = contextMenu.value.booking
    const lockId = booking?.lockId || booking?.bookingRoomId
    if (booking && lockId) {
      uiStore.confirm({
        title: 'Xác nhận mở khóa phòng',
        message: 'Bạn có chắc chắn muốn mở khóa phòng này không?',
        confirmText: 'Đồng ý',
        cancelText: 'Hủy'
      }).then(async (confirmUnlock) => {
        if (!confirmUnlock) return
        try {
          loadingBookings.value = true
          emit('loading', true)
          const res = await roomService.deleteRoomLock(lockId)
          if (res && (res.success || res.data?.success)) {
            uiStore.showToast('Đã mở khóa phòng thành công!', 'success')
            await refreshRoomPlanRooms()
            await loadBookings()
            notifyRoomUpdates()
          } else {
            uiStore.showToast(res?.message || res?.data?.message || 'Có lỗi xảy ra khi mở khóa phòng.', 'error')
          }
        } catch (err) {
          console.error(err)
          uiStore.showToast(err.response?.data?.message || 'Không thể mở khóa phòng.', 'error')
        } finally {
          loadingBookings.value = false
          emit('loading', false)
        }
      })
    } else {
      uiStore.showToast('Không tìm thấy thông tin khóa phòng.', 'error')
    }
  } else if (actionName === 'Hủy phòng') {
    const booking = contextMenu.value.booking
    if (booking) {
      if (booking.bookingId && booking.bookingRoomId && typeof booking.bookingId === 'number' && booking.bookingId < 1e12) {
        pendingCancelBooking.value = booking
        isCancelReasonModalOpen.value = true
      } else {
        bookings.value = bookings.value.filter(b => b.bookingRoomId !== booking.bookingRoomId)
        uiStore.showToast('Đã hủy phòng thành công!', 'success')
      }
    } else {
      uiStore.showToast('Không tìm thấy thông tin đăng ký.', 'error')
    }
  } else if (actionName === 'Tách Phòng') {
    const booking = contextMenu.value.booking
    if (booking) {
      if (booking.nights && booking.nights > 1) {
        splittingBooking.value = booking
        splitIndex.value = booking.startIndex + 1
        uiStore.showToast('Chế độ tách phòng: Giữ phím Ctrl và kéo thanh màu trắng để chọn vị trí cắt, sau đó bấm Split.', 'info')
      } else {
        uiStore.showToast('Không thể tách đăng ký phòng có thời hạn 1 đêm.', 'warning')
      }
    }
  } else if (actionName === 'Khóa Di Chuyển Phòng') {
    const booking = contextMenu.value.booking
    if (booking) {
      try {
        loadingBookings.value = true
        emit('loading', true)
        const res = await lockRoomMove(booking.bookingId, booking.bookingRoomId, { note: 'Khóa di chuyển từ sơ đồ phòng' })
        if (res && res.data && res.data.success) {
          uiStore.showToast('Đã khóa di chuyển phòng thành công!', 'success')
          await loadBookings()
        } else {
          uiStore.showToast(res?.data?.message || 'Có lỗi xảy ra khi khóa di chuyển.', 'error')
        }
      } catch (err) {
        console.error(err)
        uiStore.showToast(err.response?.data?.message || 'Không thể khóa di chuyển.', 'error')
      } finally {
        loadingBookings.value = false
        emit('loading', false)
      }
    }
  } else if (actionName === 'Mở Khóa Di Chuyển Phòng') {
    const booking = contextMenu.value.booking
    if (booking) {
      try {
        loadingBookings.value = true
        emit('loading', true)
        const res = await unlockRoomMove(booking.bookingId, booking.bookingRoomId)
        if (res && res.data && res.data.success) {
          uiStore.showToast('Đã mở khóa di chuyển phòng thành công!', 'success')
          await loadBookings()
        } else {
          uiStore.showToast(res?.data?.message || 'Có lỗi xảy ra khi mở khóa di chuyển.', 'error')
        }
      } catch (err) {
        console.error(err)
        uiStore.showToast(err.response?.data?.message || 'Không thể mở khóa di chuyển.', 'error')
      } finally {
        loadingBookings.value = false
        emit('loading', false)
      }
    }
  } else if (actionName === 'Giao phòng') {
    const booking = contextMenu.value.booking
    if (booking && booking.bookingId && booking.bookingRoomId) {
      if (!canCheckInBooking(booking)) {
        uiStore.showToast('Phòng không đủ điều kiện giao phòng (Ngày đến phải bằng ngày hệ thống)!', 'warning')
        return
      }
      uiStore.confirm({
        title: 'Xác nhận giao phòng',
        message: `Bạn có chắc chắn muốn giao phòng ${booking.room} cho đăng ký ${booking.code}?`,
        confirmText: 'Đồng ý',
        cancelText: 'Hủy'
      }).then(async (confirmed) => {
        if (!confirmed) return
        try {
          loadingBookings.value = true
          emit('loading', true)
          const res = await checkInRoomWithConfirmations(booking.bookingId, booking.bookingRoomId, {
            roomNumber: booking.room,
            confirm: options => uiStore.confirm(options),
          })
          if (!res) return

          if (res && res.data && res.data.success !== false && !res.data.needs_confirmation) {
            uiStore.showToast(`Giao phòng ${booking.room} thành công!`, 'success')
            await refreshRoomPlanRooms()
            await loadBookings()
            notifyRoomUpdates()
          } else {
            uiStore.showToast(res?.data?.message || 'Giao phòng thất bại.', 'error')
          }
        } catch (err) {
          console.error(err)
          const msg = err.response?.data?.message || 'Có lỗi xảy ra khi giao phòng.'
          uiStore.showToast(msg, 'error')
        } finally {
          loadingBookings.value = false
          emit('loading', false)
        }
      })
    } else {
      uiStore.showToast('Không tìm thấy thông tin đăng ký phòng.', 'error')
    }
  } else {
    const bookingCode = contextMenu.value.booking ? contextMenu.value.booking.code : ''
    uiStore.showToast(`Đã thực hiện: "${actionName}"` + (bookingCode ? ` cho đăng ký ${bookingCode}` : ''), 'success')
  }
}

function canCheckInBooking(bk) {
  if (!bk || bk.code === 'LOCK' || bk.isVirtual || !bk.bookingId || !bk.bookingRoomId) return false
  if (bk.type === 'InHouse' || bk.type === 'CheckedOut' || bk.status === 1) return false
  if (!bk.room) return false

  const arrivalDateStr = bk.checkIn ? bk.checkIn.split(' ')[0] : (bk.arrival_date || '')
  const sysDateStr = systemDate.value || formatDateStr(new Date())

  return arrivalDateStr === sysDateStr
}

// Dòng 540 (note 26/11)
const ROOM_PLAN_NO_AVAILABILITY_DRAG_MESSAGE = 'Đăng ký có tình trạng không ảnh hưởng phòng (không giữ phòng), không được kéo xếp phòng trên Kế hoạch phòng.'

function handleDragStart(bk, event) {
  if (isHousekeepingModule.value) {
    event.preventDefault()
    return
  }
  if (bk.isWithoutAvailability) {
    uiStore.showToast(ROOM_PLAN_NO_AVAILABILITY_DRAG_MESSAGE, 'warning')
    event.preventDefault()
    return
  }
  if (bk.type === 'InHouse') {
    uiStore.showToast('Phòng đang In-house không được phép kéo chuyển phòng trên Room Plan.', 'warning')
    event.preventDefault()
    return
  }
  if (bk.type === 'CheckedOut') {
    uiStore.showToast('Phòng đã Check-out không được phép kéo chuyển phòng trên Room Plan.', 'warning')
    event.preventDefault()
    return
  }
  if (bk.isDoNotMove) {
    uiStore.showToast('Phòng đang bị khóa di chuyển (Do Not Move). Không thể kéo thả.', 'warning')
    event.preventDefault()
    return
  }
  if (splittingBooking.value) {
    event.preventDefault()
    return
  }
  hideTooltip()
  draggedBooking.value = bk
  dragSourceStartIdx.value = bk.startIndex
  dragSourceEndIdx.value = bk.endIndex
  dragSourceRoom.value = bk.room
  lastGhostCellKey = null
  lastGhostTop = null
  dragBoundsCache = null
  requestAnimationFrame(() => {
    // Keep the drag helper limited to the sticky header.  It must never cover
    // the first rows of the grid, otherwise `elementFromPoint` cannot resolve
    // a room cell while a booking is being dragged upward.
    dragTopZoneHeight.value = getDragVerticalBounds(true).headerBottom
  })

  if (event && event.currentTarget) {
    const el = event.currentTarget
    const rect = el.getBoundingClientRect()
    draggedBookingRect.value = {
      left: rect.left,
      width: rect.width
    }
    dragGhostY.value = rect.top + 2
    requestAnimationFrame(() => {
      dragGhostElement = document.querySelector('[data-room-plan-ghost]')
      if (dragGhostElement) dragGhostElement.style.top = `${dragGhostY.value}px`
    })

    try {
      const transparentImg = new Image()
      transparentImg.src = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'
      event.dataTransfer.setDragImage(transparentImg, 0, 0)
    } catch (e) {
      // Fallback if setDragImage not supported
    }
  }

  event.dataTransfer.setData('text/plain', bk.bookingRoomId)
  event.dataTransfer.effectAllowed = 'move'

  window.addEventListener('wheel', handleDragWheel, { passive: true })
  window.addEventListener('dragenter', handleWindowDragOver)
  window.addEventListener('dragover', handleWindowDragOver)
  document.addEventListener('dragenter', handleWindowDragOver, true)
  document.addEventListener('dragover', handleWindowDragOver, true)
}

function handleBookingPointerDown(bk, event) {
  if (isHousekeepingModule.value) return
  if (bk.isMoveHistory || isCheckedOutDayUseBooking(bk)) return
  if (event.ctrlKey || event.metaKey) return
  if (event.button !== 0) return
  if (event.target.closest('[data-room-plan-resize-handle], [data-room-plan-split-handle]')) return
  if (splittingBooking.value) return

  bookingPointerPending = {
    booking: bk,
    pointerId: event.pointerId,
    startX: event.clientX,
    startY: event.clientY,
    element: event.currentTarget
  }
  window.addEventListener('pointermove', handleBookingPointerMove)
  window.addEventListener('pointerup', handleBookingPointerUp)
  window.addEventListener('pointercancel', handleBookingPointerCancel)
}

function startBookingPointerDrag(bk, event, element) {
  if (isHousekeepingModule.value) {
    event.preventDefault()
    return
  }
  event.preventDefault()
  hideTooltip()
  isPointerDraggingBooking = true
  draggedBooking.value = bk
  dragSourceStartIdx.value = bk.startIndex
  dragSourceEndIdx.value = bk.endIndex
  dragSourceRoom.value = bk.room
  lastGhostCellKey = null
  lastGhostTop = null
  dragBoundsCache = null

  const rect = (element || event.currentTarget).getBoundingClientRect()
  draggedBookingRect.value = { left: rect.left, width: rect.width }
  dragGhostY.value = rect.top + 2
  requestAnimationFrame(() => {
    dragTopZoneHeight.value = getDragVerticalBounds(true).headerBottom
    dragGhostElement = document.querySelector('[data-room-plan-ghost]')
    if (dragGhostElement) dragGhostElement.style.top = `${dragGhostY.value}px`
  })

  window.addEventListener('pointermove', handleBookingPointerMove)
  window.addEventListener('pointerup', handleBookingPointerUp)
  window.addEventListener('pointercancel', handleBookingPointerCancel)
}

function handleBookingPointerMove(event) {
  if (isHousekeepingModule.value) {
    bookingPointerPending = null
    stopBookingPointerDrag()
    return
  }
  if (!isPointerDraggingBooking || !draggedBooking.value) {
    const pending = bookingPointerPending
    if (!pending || pending.pointerId !== event.pointerId) return

    const deltaX = event.clientX - pending.startX
    const deltaY = event.clientY - pending.startY
    if (Math.hypot(deltaX, deltaY) < 5) return

    const bk = pending.booking
    bookingPointerPending = null

    if (!featureAllowed(authStore, 'fo.room_plan.room_move')) {
      uiStore.showToast(lockMessage('fo.room_plan.room_move'), 'warning')
      stopBookingPointerDrag()
      return
    }
    if (bk.isWithoutAvailability) {
      uiStore.showToast(ROOM_PLAN_NO_AVAILABILITY_DRAG_MESSAGE, 'warning')
      stopBookingPointerDrag()
      return
    }
    if (bk.type === 'InHouse') {
      uiStore.showToast('Phòng đang In-house không được phép kéo chuyển phòng trên Room Plan.', 'warning')
      stopBookingPointerDrag()
      return
    }
    if (bk.type === 'CheckedOut') {
      uiStore.showToast('Phòng đã Check-out không được phép kéo chuyển phòng trên Room Plan.', 'warning')
      stopBookingPointerDrag()
      return
    }
    if (bk.isDoNotMove) {
      uiStore.showToast('Phòng đang bị khóa di chuyển (Do Not Move). Không thể kéo thả.', 'warning')
      stopBookingPointerDrag()
      return
    }

    startBookingPointerDrag(bk, event, pending.element)
  }

  const targetCell = document.elementFromPoint(event.clientX, event.clientY)?.closest?.('[data-room-plan-cell]')
  updateDragPosition(targetCell, event.clientY)
}

function handleBookingPointerUp(event) {
  if (!isPointerDraggingBooking) {
    bookingPointerPending = null
    stopBookingPointerDrag()
    return
  }
  const targetCell = document.elementFromPoint(event.clientX, event.clientY)?.closest?.('[data-room-plan-cell]')
  const roomNo = targetCell?.dataset.room
  const dayIdx = Number(targetCell?.dataset.dayIndex)
  const targetRoom = dbRooms.value.find(item => String(item.room) === String(roomNo))
  const targetDay = Number.isInteger(dayIdx) ? days.value[dayIdx] : null
  suppressBookingClick = true
  stopBookingPointerDrag()

  if (targetRoom && targetDay) {
    handleDrop(targetRoom, targetDay, { preventDefault() {} })
  } else {
    handleDragEnd()
  }
}

function handleBookingPointerCancel() {
  bookingPointerPending = null
  stopBookingPointerDrag()
  handleDragEnd()
}

function stopBookingPointerDrag() {
  isPointerDraggingBooking = false
  window.removeEventListener('pointermove', handleBookingPointerMove)
  window.removeEventListener('pointerup', handleBookingPointerUp)
  window.removeEventListener('pointercancel', handleBookingPointerCancel)
}

let scrollAnimationFrame = null
let currentScrollX = 0
let currentScrollY = 0
let scrollContainer = null

function getDragVerticalBounds(force = false) {
  if (!force && dragBoundsCache) return dragBoundsCache
  if (!scrollContainer) {
    scrollContainer = roomPlanScrollContainer.value || document.querySelector('.overflow-auto') || document.querySelector('.overflow-y-auto')
  }
  if (!scrollContainer) {
    dragBoundsCache = { minTop: 0, maxTop: window.innerHeight - 35, headerBottom: 0, occTop: window.innerHeight }
    return dragBoundsCache
  }

  const containerRect = scrollContainer.getBoundingClientRect()
  const theadEl = scrollContainer.querySelector('thead')
  const tfootEl = scrollContainer.querySelector('tfoot')

  // The <thead> itself scrolls with the table; only its <th class="text-center align-middle border border-slate-200"> cells are sticky.
  // Reading the thead rect therefore gives an off-screen/negative position
  // after scrolling down and prevents upward auto-scroll from ever starting.
  const stickyHeaderCells = theadEl ? Array.from(theadEl.querySelectorAll('th')) : []
  const headerBottom = stickyHeaderCells.length
    ? Math.max(...stickyHeaderCells.map(cell => cell.getBoundingClientRect().bottom))
    : containerRect.top + 40
  const occTop = tfootEl ? tfootEl.getBoundingClientRect().top : containerRect.bottom - 40

  const minTop = Math.max(headerBottom + 2, containerRect.top + 42)
  const maxTop = Math.min(occTop - 35, containerRect.bottom - 40)

  dragBoundsCache = { minTop, maxTop, headerBottom, occTop, containerRect }
  return dragBoundsCache
}

function handleDragWheel(e) {
  if (!draggedBooking.value) return
  if (!scrollContainer) {
    scrollContainer = roomPlanScrollContainer.value || document.querySelector('.overflow-auto') || document.querySelector('.overflow-y-auto')
  }
  if (scrollContainer) {
    scrollContainer.scrollTop += e.deltaY
  }
}

function setDragGhostTop(top) {
  if (lastGhostTop === top) return
  lastGhostTop = top
  if (dragGhostElement) {
    dragGhostElement.style.top = `${top}px`
  } else {
    dragGhostY.value = top
  }
}

function handleGlobalDragOver(event) {
  if (isHousekeepingModule.value) return
  if (!draggedBooking.value) return
  if (event.__roomPlanDragHandled) return
  event.__roomPlanDragHandled = true
  event.preventDefault()

  const targetCell = event.target?.closest?.('[data-room-plan-cell]')
  updateDragPosition(targetCell, event.clientY)
}

function updateDragPosition(targetCell, clientY) {
  if (!draggedBooking.value) return
  if (targetCell) {
    const cellKey = `${targetCell.dataset.room}:${targetCell.dataset.dayIndex}`
    if (lastGhostCellKey !== cellKey) {
      lastGhostCellKey = cellKey
      const cellRect = targetCell.getBoundingClientRect()
      const bounds = getDragVerticalBounds()
      const targetY = Math.max(bounds.minTop, Math.min(cellRect.top + 2, bounds.maxTop))
      setDragGhostTop(targetY)
    }
  }

  const { minTop, maxTop, headerBottom, occTop } = getDragVerticalBounds()
  // Start scrolling only when the pointer reaches the sticky header (plus a
  // small buffer).  The previous 120px buffer made the preview look frozen
  // long before the pointer reached the header.
  const topScrollBoundary = headerBottom + 24
  // Keep the preview below the sticky header while scrolling upward.
  if (clientY <= topScrollBoundary) {
    setDragGhostTop(minTop)
  } else if (clientY >= occTop) {
    setDragGhostTop(maxTop)
  }

  let scrollY = 0

  // Scroll upward only when the pointer reaches the top edge of the grid.
  if (clientY < topScrollBoundary) {
    const overflow = Math.max(0, topScrollBoundary - clientY)
    // Smooth speed: Starts at 2px/frame, gradually speeds up to 12px/frame as the pointer moves further up.
    const speed = Math.min(12, Math.round(2 + (overflow / 10) * 2))
    scrollY = -speed
  } 
  // Trigger auto-scroll DOWN as soon as mouse reaches within 25px of OCC top
  else if (clientY > occTop - 25) {
    const overflow = Math.max(0, clientY - (occTop - 25))
    // Smooth speed: Starts at 2px/frame, gradually speeds up to 12px/frame as mouse moves further down
    const speed = Math.min(12, Math.round(2 + (overflow / 10) * 2))
    scrollY = speed
  }

  currentScrollX = 0
  currentScrollY = scrollY

  if (scrollY !== 0) {
    startAutoScrollLoop()
  } else {
    stopAutoScrollLoop()
  }
}

function handleWindowDragOver(event) {
  if (isHousekeepingModule.value) return
  if (!draggedBooking.value) return
  event.preventDefault()
  if (!scrollContainer) getDragVerticalBounds()
  handleGlobalDragOver(event)
}

function allowRoomPlanDrop(event) {
  event.preventDefault()
}

function handleTopDragOver(event) {
  if (isHousekeepingModule.value) return
  if (!draggedBooking.value) return
  event.preventDefault()
  if (event.dataTransfer) event.dataTransfer.dropEffect = 'move'
  handleGlobalDragOver(event)
}

function stopAutoScrollLoop() {
  if (scrollAnimationFrame) {
    cancelAnimationFrame(scrollAnimationFrame)
    scrollAnimationFrame = null
  }
  currentScrollX = 0
  currentScrollY = 0
}

function stopDragAutoScroll() {
  stopAutoScrollLoop()
  scrollContainer = null
  dragBoundsCache = null
  window.removeEventListener('wheel', handleDragWheel)
  window.removeEventListener('dragenter', handleWindowDragOver)
  window.removeEventListener('dragover', handleWindowDragOver)
  document.removeEventListener('dragenter', handleWindowDragOver, true)
  document.removeEventListener('dragover', handleWindowDragOver, true)
}

function startAutoScrollLoop() {
  if (scrollAnimationFrame) return
  const loop = () => {
    if (scrollContainer && currentScrollY !== 0) {
      scrollContainer.scrollTop += currentScrollY
      const { minTop, maxTop } = getDragVerticalBounds(true)
      if (draggedBooking.value) {
        const currentTop = dragGhostElement
          ? parseFloat(dragGhostElement.style.top || `${dragGhostY.value}`)
          : dragGhostY.value
        const clampedTop = Math.max(minTop, Math.min(currentTop, maxTop))
        setDragGhostTop(clampedTop)
      }
      scrollAnimationFrame = requestAnimationFrame(loop)
    } else {
      scrollAnimationFrame = null
    }
  }
  scrollAnimationFrame = requestAnimationFrame(loop)
}

function handleDragEnd() {
  stopBookingPointerDrag()
  draggedBooking.value = null
  draggedBookingRect.value = null
  dragSourceStartIdx.value = null
  dragSourceEndIdx.value = null
  dragSourceRoom.value = null
  dragTopZoneHeight.value = 0
  lastGhostCellKey = null
  lastGhostTop = null
  dragGhostElement = null
  stopDragAutoScroll()
}

async function handleDrop(targetRoom, targetDay, event) {
  if (isHousekeepingModule.value) {
    event.preventDefault()
    handleDragEnd()
    return
  }
  event.preventDefault()
  dragSourceStartIdx.value = null
  dragSourceEndIdx.value = null
  dragSourceRoom.value = null
  dragTopZoneHeight.value = 0
  lastGhostCellKey = null
  lastGhostTop = null
  dragGhostElement = null
  stopDragAutoScroll()

  let bk = draggedBooking.value
  if (!bk && event.dataTransfer) {
    const brId = event.dataTransfer.getData('text/plain')
    if (brId) {
      bk = bookings.value.find(b => String(b.bookingRoomId) === String(brId))
    }
  }
  if (!bk) return
  draggedBooking.value = null

  if (targetRoom.isVirtual) {
    uiStore.showToast('Di chuyển phòng không thành công', 'error')
    return
  }

  if (bk.code === 'LOCK') {
    uiStore.showToast('Không thể kéo thả ô bảo trì phòng.', 'error')
    return
  }

  const targetRoomNumber = targetRoom.isVirtual ? null : targetRoom.room
  const targetRoomClass = targetRoom.type
  const originalRoomClass = bk.typeClass
  const originalRoomClassId = Number(bk.roomClassId)
  const targetRoomClassId = Number(targetRoom.classId)
  const hasStableRoomClassIds = Number.isInteger(originalRoomClassId) && originalRoomClassId > 0
    && Number.isInteger(targetRoomClassId) && targetRoomClassId > 0
  const isDifferentRoomClass = hasStableRoomClassIds
    ? originalRoomClassId !== targetRoomClassId
    : originalRoomClass !== targetRoomClass

  // Keep original check-in and check-out dates (only change room)
  const originalCheckIn = parseDateTime(bk.checkIn)
  const originalCheckOut = parseDateTime(bk.checkOut)
  const arrivalStr = formatDateStr(originalCheckIn)
  const departureStr = formatDateStr(originalCheckOut)

  // Check if target room is currently locked (OOO/OOS) or occupied
  if (targetRoomNumber) {
    const dStart = new Date(arrivalStr)
    const dEnd = new Date(departureStr)
    for (let d = new Date(dStart); d < dEnd; d.setDate(d.getDate() + 1)) {
      const dateStr = formatDateStr(d)
      const rKey = String(targetRoomNumber)
      const roomBookings = processedBookings.value[rKey] || processedBookings.value[targetRoomNumber] || []

      const isLockedOrOccupied = roomBookings.some(b => {
        if (b.isMoveHistory || isCheckedOutDayUseBooking(b) || b.bookingRoomId === bk.bookingRoomId) return false
        const startStr = formatDateStr(parseDateTime(b.checkIn))
        const endStr = formatDateStr(parseDateTime(b.checkOut))
        const isLockItem = b.code === 'LOCK' || b.type === 'OOO' || b.type === 'OOS'
        if (isLockItem) {
          return dateStr >= startStr && dateStr <= endStr
        }
        return dateStr >= startStr && dateStr < endStr
      })

      if (isLockedOrOccupied) {
        uiStore.showToast(`Phòng ${targetRoomNumber} đang bị khóa (OOO/OOS) hoặc đã có khách trong khoảng thời gian này. Không thể kéo chuyển phòng!`, 'error')
        return
      }
    }
  }

  const sourceBooking = bookings.value.find(item => String(item.bookingRoomId) === String(bk.bookingRoomId))
  const previousRoom = sourceBooking?.room

  // Giữ booking tại phòng đích ngay khi thả để người dùng biết thao tác đang chờ xác nhận/lưu.
  if (sourceBooking) sourceBooking.room = targetRoomNumber

  const revertPreviewMove = () => {
    if (sourceBooking) sourceBooking.room = previousRoom
  }

  const proceedMove = async (differentClass = false) => {
    try {
      loadingBookings.value = true
      emit('loading', true)

      const payload = {
        room_number: targetRoomNumber,
        arrival_date: arrivalStr,
        departure_date: departureStr
      }
      if (differentClass && targetRoomClassId > 0) {
        payload.room_class_id = targetRoomClassId
      }

      let res
      try {
        res = await updateBookingRoom(bk.bookingId, bk.bookingRoomId, payload)
      } catch (requestError) {
        const errorData = requestError.response?.data
        if (errorData?.code !== 'overbooking_confirmation_required') {
          throw requestError
        }

        const confirmed = await uiStore.confirm({
          title: 'Cảnh báo overbooking',
          message: errorData.message || 'Loại phòng đích đã hết phòng trống. Bạn có muốn tiếp tục?',
          confirmText: 'Tiếp tục',
          cancelText: 'Hủy'
        })
        if (!confirmed) {
          revertPreviewMove()
          return
        }

        res = await updateBookingRoom(bk.bookingId, bk.bookingRoomId, {
          ...payload,
          confirm_overbooking: true
        })
      }

      if (res && res.data && res.data.success) {
        if (res.data.warning) {
          uiStore.showToast(res.data.warning, 'warning')
        } else {
          uiStore.showToast('Chuyển phòng thành công!', 'success')
        }
        await loadBookings()
      } else {
        revertPreviewMove()
        uiStore.showToast(res?.data?.message || 'Có lỗi xảy ra khi chuyển phòng.', 'error')
      }
    } catch (err) {
      console.error(err)
      revertPreviewMove()
      uiStore.showToast(err.response?.data?.message || 'Không thể chuyển phòng.', 'error')
    } finally {
      loadingBookings.value = false
      emit('loading', false)
    }
  }

  if (isDifferentRoomClass) {
    uiStore.confirm({
      title: 'Xác nhận chuyển phòng khác loại',
      message: `Chuyển phòng ${previousRoom} sang ${targetRoomNumber} (${originalRoomClass} → ${targetRoomClass}). Bạn có muốn xác nhận thay đổi này?`,
      confirmText: 'Đồng ý',
      cancelText: 'Hủy'
    }).then(async (confirmed) => {
      if (confirmed) {
        await proceedMove(true)
      } else {
        revertPreviewMove()
      }
    })
  } else {
    await proceedMove(false)
  }
}

function cancelSplit() {
  splittingBooking.value = null
  splitIndex.value = -1
}

async function executeSplit() {
  if (isHousekeepingModule.value) return
  const bk = splittingBooking.value
  if (!bk) return

  const splitDateObj = new Date(days.value[splitIndex.value].fullDate)
  const splitDateStr = formatDateStr(splitDateObj)

  try {
    loadingBookings.value = true
    emit('loading', true)

    const res = await splitBookingRoom(bk.bookingId, bk.bookingRoomId, {
      split_date: splitDateStr
    })

    if (res && res.data && res.data.success) {
      uiStore.showToast('Tách phòng thành công!', 'success')
      splittingBooking.value = null
      splitIndex.value = -1
      await loadBookings()
    } else {
      uiStore.showToast(res?.data?.message || 'Có lỗi xảy ra khi tách phòng.', 'error')
    }
  } catch (err) {
    console.error(err)
    uiStore.showToast(err.response?.data?.message || 'Không thể tách phòng.', 'error')
  } finally {
    loadingBookings.value = false
    emit('loading', false)
  }
}

function startDragSplitBar(event) {
  if (isHousekeepingModule.value) return
  event.preventDefault()
  const startX = event.clientX
  const initialSplitIndex = splitIndex.value
  
  // Measure exact cell width dynamically from the rendered table grid column
  const tableEl = event.target.closest('table')
  const cellEl = tableEl ? tableEl.querySelector('tbody td.border-r') : null
  const cellWidth = cellEl ? cellEl.getBoundingClientRect().width : 62
  
  const handleMouseMove = (moveEvent) => {
    const deltaX = moveEvent.clientX - startX
    const deltaDays = Math.round(deltaX / cellWidth)
    let newIdx = initialSplitIndex + deltaDays
    
    // splitIndex must be strictly between startIndex and endIndex
    const minIdx = splittingBooking.value.startIndex + 1
    const maxIdx = splittingBooking.value.endIndex
    
    if (newIdx < minIdx) newIdx = minIdx
    if (newIdx > maxIdx) newIdx = maxIdx
    
    splitIndex.value = newIdx
  }
  
  const handleMouseUp = () => {
    window.removeEventListener('mousemove', handleMouseMove)
    window.removeEventListener('mouseup', handleMouseUp)
  }
  
  window.addEventListener('mousemove', handleMouseMove)
  window.addEventListener('mouseup', handleMouseUp)
}

async function saveQuickBooking() {
  if (isHousekeepingModule.value) return
  const ranges = selectedRoomsRanges.value
  if (ranges.length === 0) return

  try {
    loadingBookings.value = true
    emit('loading', true)

    const configuredCompany = getConfiguredQuickBookingCompany()
    if (!configuredCompany) {
      uiStore.showToast('Vui lòng cấu hình CompanyDefault là công ty đang hoạt động trước khi tạo Booking nhanh.', 'error')
      return
    }

    const companyId = quickBookingForm.value.companyId
    const selectedCompany = allCompanies.value.find(company =>
      Number(company.id) === Number(companyId) && isQuickBookingCompanyActive(company)
    )
    if (!selectedCompany) {
      uiStore.showToast('Vui lòng chọn công ty đang hoạt động.', 'error')
      return
    }

    // 2. Xác định ngày đến sớm nhất và ngày đi muộn nhất
    let overallArrival = ranges[0].checkIn
    let overallDeparture = ranges[0].checkOut

    ranges.forEach(r => {
      if (r.checkIn < overallArrival) overallArrival = r.checkIn
      if (r.checkOut > overallDeparture) overallDeparture = r.checkOut
    })

    const overallNights = Math.round((new Date(overallDeparture) - new Date(overallArrival)) / (1000 * 60 * 60 * 24)) || 1
    const selectedRateCode = selectedQuickBookingRateCodeValue.value
    const useManualQuickBookingRate = !selectedRateCode && quickBookingHasManualRate.value

    if (!quickBookingForm.value.registrationStatusId) {
      uiStore.showToast('Vui lòng chọn Tình trạng đăng ký.', 'error')
      return
    }

    // 3. Gom nhóm phòng theo roomClassId, checkIn, checkOut cho room_allocations
    const allocationsMap = {}

    ranges.forEach(range => {
      const roomObj = roomStore.rooms ? roomStore.rooms.find(r => String(r.room_number) === String(range.room)) : null
      const roomClassId = roomObj ? roomObj.room_class_id : 1
      const configuredRoomPrice = getRoomUnitPrice(range.room, selectedRateCode, range.checkIn)
      const unitPrice = resolveRoomPlanQuickBookingUnitPrice({
        configuredRoomPrice,
        rateCode: selectedRateCode,
        formRate: quickBookingForm.value.rate,
        hasManualRate: useManualQuickBookingRate,
      })

      const groupKey = `${roomClassId}_${range.checkIn}_${range.checkOut}`

      if (!allocationsMap[groupKey]) {
        allocationsMap[groupKey] = {
          quantity: 0,
          roomClassId: roomClassId,
          arrivalDate: range.checkIn,
          departureDate: range.checkOut,
          price: unitPrice,
          rateCode: selectedRateCode,
          manualRateOverride: false,
          breakfastIncluded: resolveRoomPlanQuickBookingBreakfast({ rateCode: selectedQuickBookingRateCode.value, settings: hotelSettings.value }),
          rooms: []
        }
      }

      allocationsMap[groupKey].quantity += 1
      const roomDetail = {
        roomNumber: range.room,
        guestName: 'Guest 1',
        arrivalDate: range.checkIn,
        departureDate: range.checkOut,
        nights: range.nights || 1,
        adults: 2,
        children: 0,
        babies: 0
      }

      // Chỉ giá được người dùng nhập tay mới ghi đè giá theo từng phòng.
      // Rate chưa nhập hoặc đã xóa tiếp tục dùng payload giá hiện có.
      if (useManualQuickBookingRate) {
        roomDetail.price = unitPrice
        roomDetail.basePrice = unitPrice
      }

      allocationsMap[groupKey].rooms.push(roomDetail)
    })

    const room_allocations = Object.values(allocationsMap)

    const sysDateStr = systemDate.value || formatDateStr(new Date())
    if (overallArrival < sysDateStr) {
      uiStore.showToast(`Ngày đến không được nhỏ hơn ngày hệ thống (${sysDateStr})!`, 'error')
      return
    }

    // 4. Gọi 1 request duy nhất tạo 1 phiếu Booking
    const payload = {
      booking_name: quickBookingForm.value.bookingName || 'Walkin Guest',
      arrival_date: overallArrival,
      departure_date: overallDeparture,
      num_of_days: overallNights,
      registration_status_id: quickBookingForm.value.registrationStatusId,
      company_id: companyId,
      market_id: quickBookingForm.value.marketId || 1,
      customer_source_id: quickBookingForm.value.customerSourceId || 1,
      contact_name: quickBookingForm.value.bookingName || 'Walkin Guest',
      contact_phone: '',
      note: '',
      room_allocations: room_allocations,
      module: currentBookingModule.value,
      created_module: currentBookingModule.value
    }

    // Kiểm tra cấu hình AllowInputOverAV
    const allowInputOverAV = String(hotelSettings.value?.AllowInputOverAV ?? hotelSettings.value?.allow_input_over_av ?? '0') === '1'
    if (!allowInputOverAV) {
      for (const alloc of room_allocations) {
        try {
          const avRes = await checkAvailability({
            room_class_id: alloc.roomClassId,
            arrival_date: alloc.arrivalDate,
            departure_date: alloc.departureDate
          })
          const av = Number(avRes.data?.av) || 0
          if (av <= 0 || alloc.quantity > av) {
            const rcObj = roomStore.rooms ? roomStore.rooms.find(r => r.room_class_id === alloc.roomClassId || r.room_class?.id === alloc.roomClassId) : null
            const rcName = rcObj?.room_class?.name || rcObj?.type || `ID ${alloc.roomClassId}`
            uiStore.showToast(`Loại phòng ${rcName} không đủ phòng trống (Trống: ${av}). Không thể tạo đặt phòng nhanh khi AllowInputOverAV = 0!`, 'error')
            return
          }
        } catch (avErr) {
          console.warn('Check availability error in saveQuickBooking:', avErr)
        }
      }
    }

    await createBooking(payload)

    uiStore.showToast('Đã tạo phiếu đăng ký nhanh thành công!', 'success')
    showQuickBookingModal.value = false
    selectedCells.value = []
    hideTooltip()
    
    await refreshRoomPlanRooms()
    await loadBookings()
    notifyRoomUpdates()
  } catch (err) {
    console.error(err)
    uiStore.showToast(err.response?.data?.message || 'Có lỗi xảy ra khi tạo đăng ký nhanh.', 'error')
  } finally {
    loadingBookings.value = false
    emit('loading', false)
  }
}

async function saveLockRoom() {
  const ranges = selectedRoomsRanges.value
  if (ranges.length === 0) return

  const note = lockRoomForm.value.note ? lockRoomForm.value.note.trim() : ''
  if (!note) {
    uiStore.showToast('Vui lòng nhập ghi chú (Note) cho khóa phòng.', 'warning')
    return
  }

  try {
    loadingBookings.value = true
    emit('loading', true)

    // Verify no selected cell is occupied
    for (const range of ranges) {
      const dStart = new Date(range.checkIn)
      const dEnd = new Date(range.lastDate || range.checkIn)
      for (let d = new Date(dStart); d <= dEnd; d.setDate(d.getDate() + 1)) {
        if (isCellOccupied(range.room, d)) {
          uiStore.showToast(`Phòng ${range.room} ngày ${formatDateStr(d)} đã có lịch đặt/khóa phòng, không thể thực hiện khóa.`, 'error')
          loadingBookings.value = false
          emit('loading', false)
          return
        }
      }
    }

    const sysDateStr = systemDate.value || formatDateStr(new Date())
    const endTimeConfig = hotelSettings.value?.FrmOOO_DefineLockByTime || '23:59:59'
    const formattedEndTime = endTimeConfig.includes(':') && endTimeConfig.split(':').length === 2 ? `${endTimeConfig}:59` : endTimeConfig

    const locksPayload = ranges.map(range => {
      const lockStartDate = range.checkIn
      const lockEndDate = range.lastDate || range.checkIn

      let startTimeStr = '00:00:00'
      if (lockStartDate <= sysDateStr) {
        const now = new Date()
        const hh = String(now.getHours()).padStart(2, '0')
        const mm = String(now.getMinutes()).padStart(2, '0')
        const ss = String(now.getSeconds()).padStart(2, '0')
        startTimeStr = `${hh}:${mm}:${ss}`
      }

      return {
        room_number: range.room,
        start_date: `${lockStartDate} ${startTimeStr}`,
        end_date: `${lockEndDate} ${formattedEndTime}`,
        lock_type: lockRoomType.value,
        reason: note
      }
    })

    const bulkLockObj = {
      locks: locksPayload,
      lock_type: lockRoomType.value,
      reason: note,
      force: false,
      ...(isHousekeepingModule.value ? { current_module: 'HK' } : {})
    }

    try {
      await roomService.bulkLockRooms(bulkLockObj)
    } catch (err) {
      const resData = err.response?.data
      if (resData && resData.require_confirm) {
        const proceed = await uiStore.confirm({
          title: 'Cảnh báo',
          message: resData.message || 'Phòng âm. Bạn có muốn tiếp tục thao tác?',
          confirmText: 'Tiếp tục',
          cancelText: 'Hủy'
        })
        if (proceed) {
          bulkLockObj.force = true
          await roomService.bulkLockRooms(bulkLockObj)
        } else {
          return
        }
      } else {
        throw err
      }
    }

    // Close the form only after the lock request has succeeded.
    showLockRoomModal.value = false
    selectedCells.value = []

    await refreshRoomPlanRooms()
    await loadBookings()
    notifyRoomUpdates()
    
    uiStore.showToast(`Đã khóa các phòng thành công!`, 'success')
  } catch (err) {
    console.error(err)
    uiStore.showToast(err.response?.data?.message || 'Có lỗi xảy ra khi khóa phòng.', 'error')
  } finally {
    loadingBookings.value = false
    emit('loading', false)
  }
}

function parseColorToHsv(colorStr) {
  if (!colorStr) colorStr = '#ffffff'
  const rgb = hexToRgb(colorStr)
  const hsv = rgbToHsv(rgb.r, rgb.g, rgb.b)
  hue.value = hsv.h
  saturation.value = hsv.s
  value.value = hsv.v
  alpha.value = 100
}

function handleLegendClick(legName, event) {
  if (!isAdmin.value) return
  const configKey = legendConfigKeys[legName]
  if (!configKey) return
  
  let curColor = '#ffffff'
  if (legName === 'Reservation' || legName === 'Guaranteed') {
    curColor = hotelSettings.value?.RoomPlan_ColorRoomReservation || '#E3E8C4'
  }
  else if (legName === 'InHouse') curColor = hotelSettings.value?.RoomPlan_ColorRoomInhouse || '#4a90e2'
  else if (legName === 'Late Checkout') curColor = hotelSettings.value?.RoomPlan_ColorRoomLateCheckout || '#FCF55F'
  else if (legName === 'OOO') curColor = hotelSettings.value?.RoomPlan_ColorOOO || '#3b82f6'
  else if (legName === 'OOS') curColor = (hotelSettings.value?.RoomPlan_ColorOOS && hotelSettings.value.RoomPlan_ColorOOS !== '#107eeb') ? hotelSettings.value.RoomPlan_ColorOOS : '#94a3b8'
  
  selectedLegendForColor.value = { name: legName, configKey }
  parseColorToHsv(curColor)
  
  const rect = event.target.getBoundingClientRect()
  pickerPosition.value = {
    top: rect.bottom + window.scrollY + 8,
    left: Math.min(rect.left + window.scrollX, window.innerWidth - 280)
  }
  showColorPicker.value = true
}

async function saveLegendColor() {
  if (!selectedLegendForColor.value) return
  savingColor.value = true
  try {
    const key = selectedLegendForColor.value.configKey
    const color = computedHex.value
    await http.put('/hotel-settings', {
      hotel_name: hotelSettings.value?.hotel_name || 'Galliot Hotel Nha Trang',
      [key]: color
    })
    if (hotelSettings.value) {
      hotelSettings.value[key] = color
    }
    if (typeof BroadcastChannel !== 'undefined') {
      const bcNotify = new BroadcastChannel('pms-room-updates')
      bcNotify.postMessage('settings-updated')
      bcNotify.close()
    }
    uiStore.showToast('Cập nhật màu sắc thành công!', 'success')
    showColorPicker.value = false
  } catch (err) {
    console.error(err)
    const msg = err.response?.data?.message || 'Không thể lưu màu sắc'
    uiStore.showToast(msg, 'error')
  } finally {
    savingColor.value = false
  }
}

// ==================== HỦY PHÒNG REASON MODAL ====================
const isCancelReasonModalOpen = ref(false)
const pendingCancelBooking = ref(null)

async function handleConfirmCancelRoomPlan(payload) {
  if (isHousekeepingModule.value) return
  const booking = pendingCancelBooking.value
  if (!booking || !booking.bookingId || !booking.bookingRoomId) return

  try {
    loadingBookings.value = true
    emit('loading', true)
    const res = await cancelBookingRoom(booking.bookingId, booking.bookingRoomId, {
      cancel_reason_id: payload.cancel_reason_id,
      note: payload.note,
      current_module: currentBookingModule.value
    })
    if (res && res.data && res.data.success) {
      uiStore.showToast('Đã hủy phòng thành công!', 'success')
      await loadBookings()
    } else {
      uiStore.showToast(res?.data?.message || 'Có lỗi xảy ra khi hủy phòng.', 'error')
    }
  } catch (err) {
    console.error(err)
    const msg = err.response?.data?.message || 'Không thể kết nối đến máy chủ.'
    uiStore.showToast(msg, 'error')
  } finally {
    loadingBookings.value = false
    emit('loading', false)
  }
}

// Drag & Drop handlers for custom color picker
function startDragColorArea(e) {
  handleColorAreaDrag(e)
  window.addEventListener('mousemove', handleColorAreaDrag)
  window.addEventListener('mouseup', stopDragColorArea)
}

function handleColorAreaDrag(e) {
  if (!colorAreaRef.value) return
  const rect = colorAreaRef.value.getBoundingClientRect()
  let x = e.clientX - rect.left
  let y = e.clientY - rect.top
  x = Math.max(0, Math.min(x, rect.width))
  y = Math.max(0, Math.min(y, rect.height))
  
  saturation.value = Math.round((x / rect.width) * 100)
  value.value = Math.round((1 - y / rect.height) * 100)
}

function stopDragColorArea() {
  window.removeEventListener('mousemove', handleColorAreaDrag)
  window.removeEventListener('mouseup', stopDragColorArea)
}

function startDragHue(e) {
  handleHueDrag(e)
  window.addEventListener('mousemove', handleHueDrag)
  window.addEventListener('mouseup', stopDragHue)
}

function handleHueDrag(e) {
  const slider = e.target.closest('.relative')
  if (!slider) return
  const rect = slider.getBoundingClientRect()
  let x = e.clientX - rect.left
  x = Math.max(0, Math.min(x, rect.width))
  hue.value = Math.round((x / rect.width) * 360)
}

function stopDragHue() {
  window.removeEventListener('mousemove', handleHueDrag)
  window.removeEventListener('mouseup', stopDragHue)
}

function startDragAlpha(e) {
  handleAlphaDrag(e)
  window.addEventListener('mousemove', handleAlphaDrag)
  window.addEventListener('mouseup', stopDragAlpha)
}

function handleAlphaDrag(e) {
  const slider = e.target.closest('.relative')
  if (!slider) return
  const rect = slider.getBoundingClientRect()
  let x = e.clientX - rect.left
  x = Math.max(0, Math.min(x, rect.width))
  alpha.value = Math.round((x / rect.width) * 100)
}

function stopDragAlpha() {
  window.removeEventListener('mousemove', handleAlphaDrag)
  window.removeEventListener('mouseup', stopDragAlpha)
}

function handleHexInputChange(e) {
  let val = e.target.value
  if (!val.startsWith('#')) val = '#' + val
  const rgb = hexToRgb(val)
  if (rgb) {
    const hsv = rgbToHsv(rgb.r, rgb.g, rgb.b)
    hue.value = hsv.h
    saturation.value = hsv.s
    value.value = hsv.v
  }
}

function handleRgbInput(channel, val) {
  const num = parseInt(val) || 0
  const rgb = { ...computedRgb.value }
  rgb[channel] = Math.max(0, Math.min(255, num))
  const hsv = rgbToHsv(rgb.r, rgb.g, rgb.b)
  hue.value = hsv.h
  saturation.value = hsv.s
  value.value = hsv.v
}

function selectPresetColor(color) {
  parseColorToHsv(color)
}

function isTodayDate(dateVal) {
  if (!dateVal) return false
  const dStr = toLocalDateStr(dateVal)
  const sysDateVal = systemDate.value ? toLocalDateStr(systemDate.value) : ''
  return dStr === sysDateVal
}

function getRoomStatusIconName(item) {
  return resolveRoomPlanStatusIcon(item, ROOM_STATUS_ICON_MAP)
}
</script>

<template>
  <div class="h-full flex flex-col">
    <div class="flex-1 bg-white rounded-xl shadow-sm border border-slate-200 p-4 flex flex-col gap-4 overflow-hidden h-full">
    <!-- Top Filters & Controls -->
    <div class="flex items-center justify-between shrink-0">
      <!-- Left side controls -->
      <div class="flex items-center gap-3">
        <!-- Date Selector Display & Popover Picker -->
        <div class="relative select-none flex items-center">
          <button 
            @click.stop="showDatePickerPopover = !showDatePickerPopover; if (showDatePickerPopover) { tempStartDateStr = formatDateStr(startDate); tempEndDateStr = formatDateStr(endDate); }" 
            class="flex items-center gap-1.5 border border-slate-200 rounded-lg bg-slate-50 px-3 py-1.5 shadow-sm text-xs font-semibold text-slate-700 hover:bg-slate-100 transition-colors cursor-pointer h-8"
          >
            <span>{{ dateRangeText }}</span>
            <svg class="w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
            </svg>
          </button>

          <!-- Date Picker Popover -->
          <div 
            v-if="showDatePickerPopover" 
            class="absolute left-0 top-[36px] bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg shadow-xl z-50 p-3.5 flex flex-col gap-3 w-[280px]"
            @click.stop
          >
            <h4 class="text-xs font-extrabold text-slate-800 dark:text-slate-100 m-0">Chọn khoảng thời gian</h4>
            <div class="flex flex-col gap-2">
              <div class="flex flex-col gap-1">
                <span class="text-xs font-semibold text-slate-600 dark:text-slate-400 uppercase">Từ ngày</span>
                <SingleDatePicker 
                  v-model="tempStartDateStr"
                  :start-date="systemDate"
                  input-class="dark:bg-slate-800 dark:text-slate-100 dark:border-slate-700"
                  placeholder="dd/mm/yyyy"
                />
              </div>
              <div class="flex flex-col gap-1">
                <span class="text-xs font-semibold text-slate-600 dark:text-slate-400 uppercase">Đến ngày</span>
                <SingleDatePicker 
                  v-model="tempEndDateStr"
                  :start-date="systemDate"
                  input-class="dark:bg-slate-800 dark:text-slate-100 dark:border-slate-700"
                  placeholder="dd/mm/yyyy"
                />
              </div>
            </div>
            <div class="flex items-center justify-between border-t border-slate-100 pt-2 mt-1">
              <button 
                @click="showDatePickerPopover = false"
                class="btn-pms-close"
              >
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
                <span>Đóng</span>
              </button>
              <button 
                @click="saveDateRange"
                class="btn-pms-primary"
              >
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                  <path d="M19 21H5a2 2 0 01-2-2V5a2 2 0 012-2h11l5 5v11a2 2 0 01-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/>
                </svg>
                <span>Lưu</span>
              </button>
            </div>
          </div>
        </div>

        <!-- View Button -->
        <button 
          @click="handleViewClick"
          class="px-4 py-1.5 bg-[#0088ff] hover:bg-[#0077e6] text-white rounded-lg text-xs font-semibold border-none shadow-sm transition-colors cursor-pointer h-8"
        >
          View
        </button>

        <!-- Sort Select Dropdown -->
        <div class="relative select-none flex items-center">
          <button 
            @click.stop="showPlanSettings = !showPlanSettings"
            class="flex items-center gap-1.5 border border-slate-200 rounded-lg bg-white px-3 py-1.5 text-xs font-normal text-[#000000D9] hover:bg-slate-50 cursor-pointer h-8 transition-colors"
          >
            <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" d="M3 4h13M3 8h9m-9 4h6m4 0l4-4m0 0l4 4m-4-4v12" />
            </svg>
            <span>Sắp xếp: {{ activeGroupSetting === 'Phòng' ? 'Số phòng' : activeGroupSetting }}</span>
            <svg class="w-3 h-3 text-slate-400 transition-transform duration-200" :class="{ 'rotate-180': showPlanSettings }" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
            </svg>
          </button>
          
          <div 
            v-if="showPlanSettings" 
            class="absolute left-0 top-[36px] bg-white border border-slate-200 rounded-lg shadow-xl z-50 py-1 min-w-[120px]"
          >
            <button 
              v-for="opt in [
                { value: 'Phòng', label: 'Số phòng' },
                { value: 'Loại phòng', label: 'Loại phòng' },
                { value: 'Loại giường', label: 'Loại giường' },
                { value: 'Tầng', label: 'Tầng' }
              ]" 
              :key="opt.value"
              @click="activeGroupSetting = opt.value; showPlanSettings = false"
              class="w-full text-left px-3 py-2 text-xs font-normal hover:bg-slate-50 transition-colors border-none bg-transparent cursor-pointer"
              :class="activeGroupSetting === opt.value ? 'text-blue-600 bg-blue-50/50' : 'text-[#000000D9]'"
            >
              {{ opt.label }}
            </button>
          </div>
        </div>

        <!-- Switch Xem đêm -->
        <div class="flex items-center gap-1.5 select-none ml-1">
          <span class="text-xs text-[#000000D9] font-normal uppercase">{{ showNights ? 'Xem đêm' : 'Xem ngày' }}</span>
          <label class="relative inline-flex items-center cursor-pointer">
            <input type="checkbox" v-model="showNights" class="sr-only peer">
            <div class="w-8 h-4.5 bg-slate-200 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-3.5 after:w-3.5 after:transition-all peer-checked:bg-blue-500"></div>
          </label>
        </div>

        <!-- Switch Ghi chú -->
        <div class="flex items-center gap-1.5 select-none">
          <span class="text-xs text-[#000000D9] font-normal uppercase">Ghi chú</span>
          <label class="relative inline-flex items-center cursor-pointer">
            <input type="checkbox" v-model="showNotes" class="sr-only peer">
            <div class="w-8 h-4.5 bg-slate-200 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-3.5 after:w-3.5 after:transition-all peer-checked:bg-blue-500"></div>
          </label>
        </div>
      </div>

      <!-- Right side controls (Search & Filter) -->
      <div class="flex items-center gap-2">
        <!-- Dynamic Active Legends Bar -->
        <div class="flex items-center gap-1.5 select-none shrink-0 mr-1.5">
          <!-- Room Status Badges (Khối màu bo góc như Ảnh 1) -->
          <div 
            v-for="leg in roomStatusLegends" 
            :key="leg.name" 
            class="px-2 py-0.5 border rounded text-xs font-normal whitespace-nowrap shadow-2xs leading-tight select-none cursor-pointer" 
            :class="[
              leg.class,
              (isAdmin && legendConfigKeys[leg.name]) ? 'hover:scale-105 transition-transform duration-150' : ''
            ]"
            :style="getLegendStyle(leg.name)"
            @click="handleLegendClick(leg.name, $event)"
          >
            {{ leg.label || leg.name }}
          </div>

          <!-- Registration Status Lines (Line màu cho tình trạng đăng ký theo Note 9/10) -->
          <div 
            v-for="leg in registrationStatusLegends" 
            :key="leg.name" 
            class="flex flex-col items-center gap-0.5 select-none cursor-pointer ml-1" 
            :class="[
              (isAdmin && legendConfigKeys[leg.name]) ? 'hover:scale-105 transition-transform duration-150' : ''
            ]"
            @click="handleLegendClick(leg.name, $event)"
          >
            <span class="text-xs font-normal text-[#000000D9] leading-tight select-none">
              {{ leg.label || leg.name }}
            </span>
            <div 
              class="h-[3px] w-full min-w-[28px] rounded-full shadow-2xs" 
              :style="{ backgroundColor: getLegendLineColor(leg.name) }"
            ></div>
          </div>
        </div>

        <!-- Search Input Group -->
        <div class="relative flex items-center border border-slate-200 rounded-lg bg-white shadow-sm overflow-hidden select-none h-8 pr-2.5">
          <input 
            type="text" 
            v-model="searchInput" 
            @change="handleSearchTrigger"
            @keyup.enter="handleSearchTrigger"
            placeholder="Tìm kiếm khách hàng, mã đặt"
            class="search-input-reset text-slate-700 text-xs w-[210px] pl-3.5 pr-8"
            style="border: none !important; outline: none !important; box-shadow: none !important; background-color: transparent !important; height: auto !important; border-radius: 0 !important;"
          />
          <button 
            v-if="searchInput" 
            @click="handleClearSearch"
            class="absolute right-[28px] p-0.5 hover:bg-slate-100 rounded-full text-slate-400 hover:text-slate-600 bg-transparent border-none cursor-pointer flex items-center justify-center z-10"
          >
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
            </svg>
          </button>
          <svg class="w-3.5 h-3.5 text-slate-400 shrink-0 select-none pointer-events-none" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
          </svg>
        </div>

        <!-- Filter Drawer Trigger Button -->
        <button 
          @click="openFilterDrawer"
          class="flex items-center gap-1.5 px-3 py-1.5 border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 rounded-lg text-xs font-semibold shadow-sm transition-colors cursor-pointer h-8"
        >
          <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3c2.755 0 5.455.232 8.083.678.533.09.917.556.917 1.096v3.022a1.2 1.2 0 01-.328.814l-4.747 4.748a1.2 1.2 0 00-.328.814v3.169a1.2 1.2 0 01-.694 1.086l-2.851 1.426c-.843.421-1.85-.192-1.85-1.137v-4.544a1.2 1.2 0 00-.328-.814L5.34 8.572A1.2 1.2 0 015.012 7.76V4.774c0-.54.384-1.006.917-1.096A48.32 48.32 0 0112 3z" />
          </svg>
          <span>Bộ lọc</span>
        </button>
      </div>
    </div>

    <!-- Timeline Grid Matrix -->
    <div ref="roomPlanScrollContainer" class="flex-1 overflow-auto border border-slate-200 rounded-lg relative" @scroll.passive="handleRoomPlanScroll" @dragenter="handleGlobalDragOver($event)" @dragover="handleGlobalDragOver($event)">
      <table class="w-full text-xs border-collapse table-fixed select-none">
        <colgroup>
          <col class="w-[120px] sticky left-0 z-30" />
          <col v-for="day in days" :key="day.key" class="w-[62px]" />
        </colgroup>

        <!-- Header -->
        <thead @dragenter="handleGlobalDragOver($event)" @dragover="handleGlobalDragOver($event)">
          <tr class="border-b border-slate-200 text-[#000000D9] select-none h-10">
            <th class="p-2 border-r border-slate-200 text-center sticky left-0 top-0 z-40 bg-slate-100 shadow-[inset_-1px_0_0_#e2e8f0] border"></th>
            <th 
              v-for="(day, idx) in days" 
              :key="day.key" 
              class="p-1 border-r border-slate-200 text-center sticky top-0 z-30 shadow-[inset_0_-1px_0_#e2e8f0] align-middle border"
              :class="[
                dragSourceStartIdx !== null && idx >= dragSourceStartIdx && idx < dragSourceEndIdx
                  ? 'bg-[#fff7cc] text-amber-900 border-[#facc15] shadow-[inset_0_-2px_0_#facc15]'
                  : (isTodayDate(day.fullDate) ? 'bg-[#ff7043] text-white border-[#ff7043]' : (day.isWeekend ? 'bg-[#72b5f7] text-[#000000D9] border-[#72b5f7]' : 'bg-slate-100 text-[#000000D9]'))
              ]"
              @dragenter.prevent="handleGlobalDragOver($event)"
              @dragover.prevent="handleGlobalDragOver($event)"
            >
              <div class="flex flex-col items-center justify-center leading-tight py-0.5">
                <span class="text-xs font-semibold uppercase">{{ day.dow }}</span>
                <span class="text-xs font-normal">{{ day.dateStr }}</span>
              </div>
            </th>
          </tr>
        </thead>

        <!-- Body Grid -->
        <tbody>
          <!-- Timeline Rows -->
          <template v-for="(item, idx) in dbRooms" :key="item.room">
            <!-- Group Header Row for Room Type, Bed Type (Loại giường), or Floor -->
            <tr 
              v-if="(activeGroupSetting === 'Loại phòng' && (idx === 0 || dbRooms[idx - 1].type !== item.type)) ||
                    ((activeGroupSetting === 'Loại giường' || activeGroupSetting === 'Dạng phòng') && (idx === 0 || dbRooms[idx - 1].shape !== item.shape)) ||
                    (activeGroupSetting === 'Tầng' && (item.isVirtual ? (idx === 0 || !dbRooms[idx - 1].isVirtual) : (idx === 0 || dbRooms[idx - 1].floor !== item.floor))) ||
                    (activeGroupSetting === 'Phòng' && item.isVirtual && (idx === 0 || !dbRooms[idx - 1].isVirtual))"
              class="border-b border-slate-200 select-none h-6 bg-slate-100"
            >
              <td 
                :colspan="days.length + 1" 
                class="p-1 pl-3 font-semibold text-[#000000D9] bg-slate-100 border-slate-200 sticky left-0 z-20 text-xs shadow-[inset_-1px_0_0_#e2e8f0] text-left uppercase"
              >
                {{ 
                  (activeGroupSetting === 'Phòng' || activeGroupSetting === 'Tầng') && item.isVirtual 
                    ? 'CHƯA GÁN PHÒNG' 
                    : (activeGroupSetting === 'Tầng' ? `TẦNG ${item.floor}` : ((activeGroupSetting === 'Loại giường' || activeGroupSetting === 'Dạng phòng') ? item.shape : item.type)) 
                }}
              </td>
            </tr>

            <tr 
              class="border-b border-slate-300 h-[38px] hover:bg-slate-50 relative"
              :class="item.isVirtual ? 'bg-[#fdf6e2]' : ''"
            >
              <!-- Room Info (Sticky Left) -->
              <td 
                class="p-0.5 px-1 border-slate-300 sticky left-0 z-20 shadow-[inset_-1px_0_0_#cbd5e1] h-[37px] overflow-hidden transition-colors"
                :class="[ dragSourceRoom === item.room ? '!bg-[#fff7cc] !text-amber-900 shadow-[inset_-1px_0_0_#facc15]' : (item.isVirtual ? 'bg-[#fdf6e2]' : 'bg-white') ]"
              >
                <div class="flex items-center justify-between h-full w-full gap-0.5">
                  <!-- Room Number (Left side) -->
                  <span 
                    class="font-normal text-[#000000D9] select-none truncate text-xs"
                    :class="item.isVirtual ? 'max-w-[72px]' : ''"
                    :title="item.room"
                  >
                    {{ item.room }}
                  </span>
                  
                  <!-- Details & Status (Right side) -->
                  <div class="flex items-center gap-1 select-none shrink-0">
                    <div class="flex flex-col items-end text-xs leading-tight font-normal text-[#000000D9]">
                      <span class="font-normal text-[#000000D9] uppercase text-xs">{{ item.type }}</span>
                      <span class="text-[#000000D9] font-normal text-xs">{{ item.shape }}</span>
                    </div>

                    <!-- Status Icon (Synchronized with RoomMapPage) -->
                    <div v-if="getRoomStatusIconName(item)" class="w-4 h-4 flex items-center justify-center shrink-0">
                      <RoomIcon 
                        :name="getRoomStatusIconName(item)" 
                        :monochrome="getRoomStatusIconName(item) === 'ooo'"
                        class="w-4 h-4 text-[#000000D9]" 
                      />
                    </div>
                  </div>
                </div>
              </td>

              <!-- Grid Cells -->
              <td 
                v-for="(day, dayIdx) in days" 
                :key="day.key" 
                data-room-plan-cell
                :data-room="item.room"
                :data-day-index="dayIdx"
                class="border-r border-slate-300 h-full p-0 relative transition-colors duration-75"
                :class="[
                  dragSourceStartIdx !== null && dayIdx >= dragSourceStartIdx && dayIdx < dragSourceEndIdx
                        ? 'bg-[#fff7cc]/80 shadow-xs'
                        : (item.isVirtual
                            ? (isTodayDate(day.fullDate) ? 'bg-[#ff7043]/15' : (day.isWeekend ? 'bg-[#72b5f7]/20' : 'bg-[#fdf6e2]'))
                            : (isTodayDate(day.fullDate) ? 'bg-[#ff7043]/20' : (day.isWeekend ? 'bg-[#72b5f7]/30' : 'bg-white')))
                ]"
                @mousedown="handleCellMouseDown(item, day, dayIdx, idx, $event)"
                @mouseenter="handleCellMouseEnter(item, day, dayIdx, idx, $event)"
                @click="handleCellClick(item, day, dayIdx, $event)"
                @contextmenu.prevent="handleCellContextMenu(item, day, $event)"
                @dragenter.prevent="handleGlobalDragOver"
                @dragover.prevent="handleGlobalDragOver"
                @drop="handleDrop(item, day, $event)"
              >
                <div
                  v-if="isCellSelected(item.room, day.fullDate)"
                  class="absolute inset-y-[3px] inset-x-0 z-10 bg-[#7fc5ed] pointer-events-none"
                  :class="[
                    isSelectionGroupStart(item.room, day.fullDate) ? 'ml-0.5 rounded-l-md' : '',
                    isSelectionGroupEnd(item.room, day.fullDate) ? 'mr-0.5 rounded-r-md' : ''
                  ]"
                ></div>
                <div
                  v-if="isSelectionResizeEdge(item.room, day.fullDate, 'start')"
                  data-room-plan-selection-resize-handle
                  class="absolute inset-y-0 left-0 z-30 w-2 cursor-w-resize select-none bg-transparent"
                  title="Kéo để đổi ngày đến cho các phòng đang chọn"
                  @mousedown.stop="startSelectionResize(item, day, 'start', $event)"
                  @click.stop
                ></div>
                <div
                  v-if="isSelectionResizeEdge(item.room, day.fullDate, 'end')"
                  data-room-plan-selection-resize-handle
                  class="absolute inset-y-0 right-0 z-30 w-2 cursor-e-resize select-none bg-transparent"
                  title="Kéo để đổi ngày đi cho các phòng đang chọn"
                  @mousedown.stop="startSelectionResize(item, day, 'end', $event)"
                  @click.stop
                ></div>
                <!-- Render bookings starting at this cell -->
                <template v-if="processedBookings[item.room]">
                  <div
                    v-for="bk in processedBookings[item.room].filter(b => b.startIndex === dayIdx)"
                    :key="getRoomPlanBookingRenderKey(bk)"
                    @mouseenter="showTooltip(bk, $event)"
                    @mousemove="updateTooltipPosition($event)"
                    @mouseleave="hideTooltip"
                    @click="(!bk.isMoveHistory && !bk.isCheckedOutDayUse) && $event.stopPropagation()"
                    @dblclick.prevent.stop="handleBookingDblClick(bk)"
                    @contextmenu="handleBookingContextMenu(bk, $event)"
                    draggable="false"
                    @pointerdown="handleBookingPointerDown(bk, $event)"
                    class="absolute top-[2px] h-[33px] border-t border-b flex items-center text-xs font-normal leading-tight select-none shadow-xs hover:brightness-95 hover:shadow-md transition-[filter,box-shadow] duration-150"
                    :class="[
                      (bk.isMoveHistory || bk.isCheckedOutDayUse) ? 'z-[1]' : 'z-10',
                      isBookingMatched(bk) ? getBookingClass(bk.type) : 'bg-slate-100 text-slate-400 border-slate-200 opacity-60',
                      splittingBooking?.bookingRoomId === bk.bookingRoomId ? 'z-30 overflow-visible' : 'overflow-hidden',
                      draggedBooking?.bookingRoomId === bk.bookingRoomId ? 'opacity-0' : '',
                      (isHousekeepingModule || bk.isMoveHistory) ? 'cursor-default' : 'cursor-pointer',
                      bk.isCheckInVisible ? 'pl-1 rounded-l border-l' : 'pl-0 rounded-l-none border-l-0',
                      bk.isCheckOutVisible ? 'pr-1.5 rounded-r border-r' : 'pr-0 rounded-r-none border-r-0',
                      bk.hasConflict ? 'ring-2 ring-inset ring-red-500' : ''
                    ]"
                    :style="{
                      left: bk.isDayUseLayout
                        ? `${bk.leftRatio * 100}%`
                        : !bk.isCheckInVisible
                        ? '0%' 
                        : (isBookingSegmented(bk) ? `calc(${bk.leftRatio * 100}% + 2px)` : `${bk.leftRatio * 100}%`),
                      width: bk.isDayUseLayout
                        ? `${bk.span * 100}%`
                        : !bk.isCheckInVisible
                        ? (isBookingSegmented(bk) ? `calc(${bk.span * 100}% - 4px)` : `calc(${bk.span * 100}% - 1px)`)
                        : (isBookingSegmented(bk) ? `calc(${bk.span * 100}% - 6px)` : `calc(${bk.span * 100}% - 1px)`),
                      borderLeftStyle: !bk.isCheckInVisible ? 'none' : undefined,
                      borderRightStyle: !bk.isCheckOutVisible ? 'none' : undefined,
                      ...(isBookingMatched(bk) ? getBookingStyle(bk.type, bk.registrationStatusColor) : {}),
                      ...(bk.hasConflict ? conflictBarStyle(bk) : {})
                    }"
                  >
                    <!-- Dòng 395: cảnh báo trùng số phòng -->
                    <i
                      v-if="bk.hasConflict"
                      class="fa-solid fa-triangle-exclamation text-red-600 text-[10px] absolute right-1 top-0.5 z-20 pointer-events-none"
                    ></i>
                    <!-- Left resize handle -->
                    <div 
                      v-if="!isHousekeepingModule && !bk.isMoveHistory && !bk.isCheckedOutDayUse && bk.code !== 'LOCK' && bk.isCheckInVisible"
                      data-room-plan-resize-handle
                      class="absolute top-0 bottom-0 left-0 w-2 z-20 select-none"
                      :style="{ cursor: Number(hotelSettings?.RoomPlan_AllowChangeArrivalDate) === 1 ? 'w-resize' : 'not-allowed' }"
                      @mousedown.stop="startResize(bk, 'start', $event)"
                    ></div>

                    <!-- Right resize handle -->
                    <div 
                      v-if="!isHousekeepingModule && !bk.isMoveHistory && !bk.isCheckedOutDayUse && bk.code !== 'LOCK' && bk.isCheckOutVisible"
                      data-room-plan-resize-handle
                      class="absolute top-0 bottom-0 right-0 w-2 z-20 select-none"
                      style="cursor: e-resize;"
                      @mousedown.stop="startResize(bk, 'end', $event)"
                    ></div>

                    <!-- Booking labels follow their natural timeline and restore the original 11px inset when clipped. -->
                    <div 
                      class="flex items-center gap-1 pb-1.5 pr-1 transition-none"
                      :class="bk.pastDaysOffset > 0 ? 'min-w-max' : 'w-full overflow-hidden'"
                      :style="bk.pastDaysOffset > 0 ? {
                        transform: bk.code === 'LOCK' ? undefined : 'translateX(11px)',
                        marginLeft: bk.code === 'LOCK'
                          ? `calc(-${bk.pastDaysOffset} * (100% / ${bk.span}))`
                          : `calc(-${bk.pastDaysOffset} * 62px)`
                      } : {}"
                    >
                      <svg 
                        v-if="bk.isDoNotMove"
                        class="w-3 h-3 text-slate-700 shrink-0" 
                        fill="currentColor" 
                        viewBox="0 0 20 20"
                      >
                        <path fill-rule="evenodd" d="M5 9V7a5 5 0 0110 0v2a2 2 0 012 2v5a2 2 0 01-2 2H5a2 2 0 01-2-2v-5a2 2 0 012-2zm8-2v2H7V7a3 3 0 016 0z" clip-rule="evenodd" />
                      </svg>
                      <span :class="bk.pastDaysOffset > 0 ? 'whitespace-nowrap' : 'truncate flex-1 min-w-[4ch]'">{{ bk.label }}</span>
                      <i
                        v-if="bk.depositAmount > 0"
                        class="fa-solid fa-check mr-[-5px] shrink-0 text-[10px] text-emerald-700"
                        :title="`Đặt cọc: ${formatMoney(bk.depositAmount)} ₫`"
                      ></i>
                    </div>

                    <!-- Bottom Status Indicator: Tình trạng đăng ký (Line màu) & Phòng đi (Vạch đỏ) -->
                    <template v-if="bk.type !== 'OOO' && bk.type !== 'OOS'">
                      <!-- 1. Vạch màu Tình trạng đăng ký (Guaranteed, Waiting, Allotment...) - Hiển thị cho cả phòng đang ở, đặt trước và phòng đã Checkout -->
                      <div 
                        class="absolute bottom-0 left-0 h-[4px]"
                        :class="[
                          bk.isCheckInVisible ? 'rounded-bl' : 'rounded-bl-none',
                          (!bk.showCheckOutIndicator || bk.type === 'CheckedOut' || bk.status === 2) && bk.isCheckOutVisible ? 'rounded-br' : ''
                        ]"
                        :style="{
                          backgroundColor: (isBookingMatched(bk) && bk.registrationStatusColor) ? bk.registrationStatusColor : (bk.registrationStatusColor || '#4ce410'),
                          right: (bk.type !== 'CheckedOut' && bk.status !== 2 && bk.showCheckOutIndicator) ? `${(0.5 / bk.span) * 100}%` : '0px'
                        }"
                        :title="`Tình trạng đăng ký: ${bk.registrationStatusName || 'Đảm bảo'}`"
                      ></div>

                      <!-- 2. Vạch đỏ (Phòng đi 🔴) - Chỉ cho phòng chưa checkout -->
                      <div 
                        v-if="bk.type !== 'CheckedOut' && bk.status !== 2 && bk.showCheckOutIndicator"
                        class="absolute bottom-0 right-0 h-[4px]"
                        :class="[
                          isBookingMatched(bk) ? 'bg-[#ef4444]' : 'bg-slate-300',
                          bk.isCheckOutVisible ? 'rounded-br' : ''
                        ]"
                        :style="{
                          width: `${(0.5 / bk.span) * 100}%`
                        }"
                        title="Trạng thái: Phòng đi"
                      ></div>
                    </template>

                    <!-- Split Handle / Control -->
                    <div 
                      v-if="!isHousekeepingModule && splittingBooking?.bookingRoomId === bk.bookingRoomId && bk.type !== 'OOO' && bk.type !== 'OOS' && bk.code !== 'LOCK'"
                      data-room-plan-split-handle
                      class="absolute top-0 bottom-0 w-[4px] bg-white cursor-ew-resize z-40 shadow-[0_0_4px_rgba(0,0,0,0.5)]"
                      :style="{ left: `calc(${((splitIndex - bk.startIndex) / bk.span) * 100}% - 2px)` }"
                      @mousedown.prevent.stop="startDragSplitBar($event)"
                    ></div>

                    <!-- Split Buttons Overlay -->
                    <div 
                      v-if="!isHousekeepingModule && splittingBooking?.bookingRoomId === bk.bookingRoomId && bk.type !== 'OOO' && bk.type !== 'OOS' && bk.code !== 'LOCK'"
                      class="absolute bottom-[-24px] flex gap-1 z-50 select-none bg-white border border-slate-200 shadow-lg rounded p-0.5 whitespace-nowrap"
                      :style="{
                        left: `${((splitIndex - bk.startIndex) / bk.span) * 100}%`,
                        transform: 'translateX(-50%)'
                      }"
                    >
                      <button 
                        @click.stop="cancelSplit" 
                        class="bg-rose-500 hover:bg-rose-600 text-white text-xs font-semibold px-2 py-0.5 rounded border-none cursor-pointer shadow-xs"
                      >
                        Close
                      </button>
                      <button 
                        @click.stop="executeSplit" 
                        class="bg-sky-500 hover:bg-sky-600 text-white text-xs font-semibold px-2 py-0.5 rounded border-none cursor-pointer shadow-xs"
                      >
                        Split
                      </button>
                    </div>
                  </div>
                </template>
              </td>
            </tr>
          </template>
        </tbody>
        <!-- Summary Footers wrapped inside tfoot for gapless sticky bottom rendering -->
        <tfoot class="sticky bottom-0 z-30 bg-white shadow-[0_-2px_4px_rgba(0,0,0,0.05)] border-t border-slate-200">
          <!-- Summary OCC Footer Row -->
          <tr class="h-[38px] text-slate-800">
            <td 
              class="p-1 sticky left-0 bg-[#93c5fd] shadow-[inset_-1px_-1px_0_#60a5fa] font-semibold text-xs px-1 select-none leading-tight z-40 cursor-help h-[38px] box-border whitespace-nowrap overflow-hidden border-slate-200"
              :title="'Danh sách phòng bận ít nhất một ngày trong giai đoạn này:\n' + (dynamicStats.allPeriodOccRooms?.join(', ') || 'Không có')"
            >
              <div class="flex items-center justify-between w-full text-slate-900 text-xs font-semibold gap-0.5">
                <span>OCC</span>
                <span class="truncate">{{ dynamicStats.totalOccSum }} ({{ dynamicStats.totalOccPercent }}%)</span>
              </div>
            </td>
            <td 
              v-for="(day, idx) in days" 
              :key="day.key" 
              class="p-1 text-center text-xs font-normal text-[#000000D9] shadow-[inset_-1px_-1px_0_#93c5fd] cursor-help h-[38px] box-border whitespace-nowrap overflow-hidden leading-tight border-r border-slate-200"
              :class="[
                dragSourceStartIdx !== null && idx >= dragSourceStartIdx && idx < dragSourceEndIdx
                  ? 'bg-[#fff7cc] shadow-[inset_-1px_-1px_0_#facc15]'
                  : (isTodayDate(day.fullDate) ? 'bg-[#ff7043]/30 shadow-[inset_-1px_-1px_0_#ff8a65]' : 'bg-[#e0f2fe]')
              ]"
              :title="'Danh sách phòng bận ngày ' + day.dateStr + ':\n' + (dynamicStats.occRooms[idx]?.join(', ') || 'Không có')"
            >
              {{ dynamicStats.occ[idx] }} ({{ dynamicStats.sellable[idx] > 0 ? ((dynamicStats.occ[idx] / dynamicStats.sellable[idx]) * 100).toFixed(2) : '0.00' }}%)
            </td>
          </tr>

          <!-- Summary AV Footer Row -->
          <tr class="bg-white h-[38px] text-slate-800">
            <td 
              class="p-1 sticky left-0 bg-[#bae6fd] shadow-[inset_-1px_-1px_0_#7dd3fc] font-semibold text-xs px-1 select-none leading-tight z-40 cursor-help h-[38px] box-border whitespace-nowrap overflow-hidden border-slate-200"
              :title="'Danh sách phòng trống suốt giai đoạn này:\n' + (dynamicStats.allPeriodAvRooms?.join(', ') || 'Không có')"
            >
              <div class="flex items-center justify-between w-full text-slate-900 text-xs font-semibold gap-0.5">
                <span>AV</span>
                <span>{{ dynamicStats.totalAvSum }}</span>
              </div>
            </td>
            <td 
              v-for="(day, idx) in days" 
              :key="day.key" 
              class="p-1 text-center text-xs font-normal text-[#000000D9] shadow-[inset_-1px_-1px_0_#e2e8f0] cursor-help h-[38px] box-border whitespace-nowrap overflow-hidden leading-tight border-r border-slate-200"
              :class="[ isTodayDate(day.fullDate) ? 'bg-[#ff7043]/20' : (day.isWeekend ? 'bg-[#72b5f7]/30' : 'bg-white') ]"
              :title="'Danh sách phòng trống ngày ' + day.dateStr + ':\n' + (dynamicStats.avRooms[idx]?.join(', ') || 'Không có')"
            >
              {{ dynamicStats.av[idx] }}
            </td>
          </tr>

          <!-- Summary OOO Footer Row -->
          <tr class="bg-white h-[38px] text-slate-800">
            <td 
              class="p-1 sticky left-0 bg-[#bae6fd] shadow-[inset_-1px_-1px_0_#7dd3fc] font-semibold text-xs px-1 select-none leading-tight z-40 cursor-help h-[38px] box-border whitespace-nowrap overflow-hidden border-slate-200"
              :title="'Danh sách phòng khóa bảo trì ít nhất một ngày trong giai đoạn này:\n' + (dynamicStats.allPeriodOooRooms?.join(', ') || 'Không có')"
            >
              <div class="flex items-center justify-between w-full text-slate-900 text-xs font-semibold gap-0.5">
                <span>OOO</span>
                <span>{{ dynamicStats.totalOooSum }}</span>
              </div>
            </td>
            <td 
              v-for="(day, idx) in days" 
              :key="day.key" 
              class="p-1 text-center text-xs font-normal text-[#000000D9] shadow-[inset_-1px_-1px_0_#e2e8f0] cursor-help h-[38px] box-border whitespace-nowrap overflow-hidden leading-tight border-r border-slate-200"
              :class="[ isTodayDate(day.fullDate) ? 'bg-[#ff7043]/20' : (day.isWeekend ? 'bg-[#72b5f7]/30' : 'bg-white') ]"
              :title="'Danh sách phòng khóa bảo trì ngày ' + day.dateStr + ':\n' + (dynamicStats.oooRooms[idx]?.join(', ') || 'Không có')"
            >
              {{ dynamicStats.ooo[idx] }}
            </td>
          </tr>
        </tfoot>
      </table>
    </div>

    <!-- Custom Tooltip -->
    <div 
      v-if="hoveredBooking" 
      class="fixed z-[9999] bg-white text-[#000000D9] text-xs rounded-xl border border-slate-200/80 p-4 shadow-2xl pointer-events-none w-[360px] max-h-[calc(100vh-80px)] overflow-y-auto font-sans"
      :style="{
        left: `${tooltipX}px`,
        top: `${tooltipY}px`
      }"
    >
      <!-- Dòng 395: cảnh báo trùng số phòng -->
      <div
        v-if="hoveredBooking.hasConflict"
        class="mb-2 px-2 py-1.5 rounded-md bg-red-50 border border-red-200 text-red-700 font-semibold flex items-start gap-1.5"
      >
        <i class="fa-solid fa-triangle-exclamation mt-0.5"></i>
        <span>Trùng phòng với: {{ hoveredBooking.conflictWith.join(', ') }}</span>
      </div>
      <!-- Mode 1: OOO / OOS Locks -->
      <template v-if="hoveredBooking.code === 'LOCK' || hoveredBooking.type === 'OOO' || hoveredBooking.type === 'OOS'">
        <div class="flex items-center justify-between font-bold text-xs pb-2 border-b border-slate-100 mb-2">
          <div class="flex items-center gap-1.5">
            <span :class="hoveredBooking.type === 'OOS' ? 'text-slate-500' : 'text-blue-500'">●</span>
            <span class="font-normal text-[#000000D9]">{{ hoveredBooking.checkInFull }}</span>
            <span class="mx-1 text-slate-400">~</span>
            <span class="font-normal text-[#000000D9]">{{ hoveredBooking.checkOutFull }}</span>
          </div>
          <div class="text-slate-500 font-extrabold uppercase">
            {{ hoveredBooking.type || 'OOO' }}
          </div>
        </div>
        <div class="flex flex-col gap-1.5 text-[#000000D9]">
          <div><span class="font-semibold text-[#000000D9]">Ghi chú:</span> <span class="font-normal text-[#000000D9] whitespace-pre-wrap">{{ hoveredBooking.specialRequest || '-' }}</span></div>
          <div><span class="font-semibold text-[#000000D9]">Người khóa:</span> <span class="font-normal text-[#000000D9]">{{ hoveredBooking.lockUsername || '-' }}</span></div>
        </div>
      </template>

      <!-- Mode 2: Regular Bookings -->
      <template v-else>
        <div class="flex flex-col gap-1.5">
          <!-- Row 1: Mã ĐK -->
          <div class="flex justify-between items-center border-b border-slate-100 pb-1.5">
            <span class="text-xs"><span class="font-semibold text-[#000000D9]">Mã ĐK:</span> <span class="font-normal text-[#000000D9]">{{ hoveredBooking.code }}</span></span>
            <span
              class="text-xs font-semibold uppercase"
              :style="{ color: getBookingStatusColor(hoveredBooking) }"
            >{{ hoveredBooking.registrationStatusName || hoveredBooking.type }}</span>
          </div>

          <!-- Row 2: Ngày đến ~ Ngày đi -->
          <div class="text-[#000000D9]">
            <span class="font-semibold text-[#000000D9]">Ngày đến:</span> <span class="font-normal text-[#000000D9]">{{ hoveredBooking.checkInFull }}</span> <span class="font-normal text-slate-400 mx-1">~</span> <span class="font-semibold text-[#000000D9]">Ngày đi:</span> <span class="font-normal text-[#000000D9]">{{ hoveredBooking.checkOutFull }}</span>
          </div>

          <!-- Row 3: Tên ĐK -->
          <div class="text-[#000000D9]">
            <span class="font-semibold text-[#000000D9]">Tên ĐK:</span> <span class="font-normal text-[#000000D9]">{{ hoveredBooking.name }}{{ hoveredBooking.company && hoveredBooking.company !== 'Khách lẻ' ? `/${hoveredBooking.company}` : '' }}{{ hoveredBooking.phone ? `-${hoveredBooking.phone}` : '' }}</span>
          </div>

          <!-- Row 4: Công ty -->
          <div class="text-[#000000D9]">
            <span class="font-semibold text-[#000000D9]">Công ty:</span> <span class="font-normal text-[#000000D9]">{{ hoveredBooking.company }}</span>
          </div>

          <!-- Row 5: Số phòng, Đêm, Giá phòng -->
          <div class="grid grid-cols-3 gap-2 border-t border-slate-100 pt-2 text-[#000000D9]">
            <div><span class="font-semibold text-[#000000D9]">Số phòng:</span> <span class="font-normal text-[#000000D9]">{{ hoveredBooking.room }}</span></div>
            <div><span class="font-semibold text-[#000000D9]">Đêm:</span> <span class="font-normal text-[#000000D9]">{{ hoveredBooking.nights }}</span></div>
            <div class="text-right"><span class="font-semibold text-[#000000D9]">Giá phòng:</span> <span class="font-normal text-[#000000D9]">{{ hoveredBooking.price }}</span></div>
          </div>

          <!-- Row 6: Số khách & Thêm giường -->
          <div class="flex justify-between items-center text-[#000000D9] pb-2 border-b border-slate-100">
            <div class="flex items-center gap-1">
              <span class="font-semibold text-[#000000D9]">Số khách:</span>
              <span class="flex items-center gap-2.5 ml-1.5 font-normal text-[#000000D9]">
                <span class="flex items-center gap-0.5" title="Người lớn"><i class="fa-solid fa-user text-slate-400 text-xs"></i> {{ hoveredBooking.adults }}</span>
                <span class="flex items-center gap-0.5" title="Trẻ em"><i class="fa-solid fa-child text-slate-400 text-xs"></i> {{ hoveredBooking.children }}</span>
                <span class="flex items-center gap-0.5" title="Em bé"><i class="fa-solid fa-baby text-slate-400 text-xs"></i> {{ hoveredBooking.babies }}</span>
              </span>
            </div>
            <div><span class="font-semibold text-[#000000D9]">Thêm giường:</span> <span class="font-normal text-[#000000D9]">{{ hoveredBooking.extraBed }}</span></div>
          </div>

          <!-- Billing Info box -->
          <div class="bg-blue-50/50 rounded-lg p-2.5 my-1 border border-blue-100/60 flex justify-between items-stretch">
            <!-- Left Side: Breakdown -->
            <div class="flex-1 flex flex-col gap-1 pr-3 border-r border-slate-200/50 justify-center">
              <div class="flex justify-between items-center text-xs">
                <span class="font-semibold text-[#000000D9]">Tiền phòng cần TT :</span>
                <span class="font-normal text-[#000000D9] ml-2">{{ formatMoney(hoveredBooking.roomChargeDue) }} ₫</span>
              </div>
              <div class="flex justify-between items-center text-xs">
                <span class="font-semibold text-[#000000D9]">Tiền DV cần TT :</span>
                <span class="font-normal text-[#000000D9] ml-2">{{ formatMoney(hoveredBooking.serviceChargeDue) }} ₫</span>
              </div>
            </div>

            <!-- Right Side: Total -->
            <div class="pl-3 flex flex-col justify-center items-center shrink-0 min-w-[90px]">
              <span class="text-xs font-semibold text-[#000000D9] uppercase mb-0.5">Tổng cộng</span>
              <span class="text-xs text-[#155DFC] font-bold">{{ formatMoney(hoveredBooking.totalAmount) }} ₫</span>
            </div>
          </div>

          <!-- Payment Info -->
          <div class="flex flex-col gap-1 text-[#000000D9] pt-1">
            <div class="flex justify-between items-center text-xs">
              <span class="font-semibold text-[#000000D9]">Tổng tiền BK:</span>
              <span class="font-normal text-[#000000D9]">{{ formatMoney(hoveredBooking.bookingTotalAmount) }} ₫</span>
            </div>
            <div class="flex justify-between items-center text-xs">
              <span class="font-semibold text-[#000000D9]">Đã đặt cọc:</span>
              <span class="font-normal text-[#000000D9]">{{ formatMoney(hoveredBooking.depositAmount) }} ₫</span>
            </div>
            <div class="flex justify-between items-center text-xs">
              <span class="font-semibold text-[#000000D9]">Đã thanh toán:</span>
              <span class="font-normal text-[#000000D9]">{{ formatMoney(hoveredBooking.paidAmount) }} ₫</span>
            </div>
            <div class="flex justify-between items-center pt-1.5 border-t border-slate-100 text-xs">
              <span class="font-semibold text-[#000000D9]">Còn lại:</span>
              <span class="text-[#dc2626] font-bold">{{ formatMoney(hoveredBooking.bookingBalance) }} ₫</span>
            </div>
          </div>

          <!-- Notes -->
          <div class="border-t border-slate-100 pt-1.5 mt-1 text-left">
            <span class="font-semibold text-[#000000D9]">Ghi chú: </span>
            <span class="font-normal text-[#000000D9] whitespace-pre-wrap">{{ hoveredBooking.specialRequest || '—' }}</span>
          </div>
        </div>
      </template>
    </div>

    <!-- Context Menu -->
    <div 
      v-if="contextMenu.show" 
      class="fixed z-50 bg-white rounded-lg border border-slate-200 shadow-lg py-1 select-none min-w-[160px] font-sans"
      :style="{
        left: `${contextMenu.x}px`,
        top: `${contextMenu.y}px`
      }"
    >
      <!-- Option for Cell Actions -->
      <template v-if="contextMenu.type === 'cell-actions'">
        <button 
          v-if="!isHousekeepingModule"
          v-feature="'fo.room_plan.create_booking'"
          @click="triggerMenuAction('Tạo')"
          class="w-full text-left px-4 py-2.5 text-xs font-normal text-[#000000D9] hover:bg-slate-50 border-none bg-transparent cursor-pointer transition-colors"
        >
          Tạo
        </button>
        <button 
          v-feature="['fo.room_lock.create', 'Khóa phòng']"
          @click="triggerMenuAction('Khóa phòng OOO')"
          class="w-full text-left px-4 py-2.5 text-xs font-normal text-[#000000D9] hover:bg-slate-50 border-none bg-transparent cursor-pointer transition-colors"
        >
          Khóa phòng OOO
        </button>
        <button 
          v-feature="['fo.room_lock.create', 'Khóa phòng']"
          @click="triggerMenuAction('Khóa phòng OOS')"
          class="w-full text-left px-4 py-2.5 text-xs font-normal text-[#000000D9] hover:bg-slate-50 border-none bg-transparent cursor-pointer transition-colors"
        >
          Khóa phòng OOS
        </button>
      </template>

      <!-- Option for Cell Waitlist -->
      <template v-else-if="contextMenu.type === 'cell-waitlist' && !isHousekeepingModule">
        <button 
          @click="triggerMenuAction('Danh sách chờ')"
          class="w-full text-left px-4 py-2.5 text-xs font-normal text-[#000000D9] hover:bg-slate-50 border-none bg-transparent cursor-pointer transition-colors"
        >
          Danh sách chờ
        </button>
      </template>

      <!-- Options for Green Booking -->
      <template v-else-if="contextMenu.type === 'green-booking' && !isHousekeepingModule">
        <button 
          v-if="canCheckInBooking(contextMenu.booking)"
          :disabled="isSaleModule"
          :title="isSaleModule ? 'Module Sale không cho phép giao phòng (check in)' : ''"
          v-feature="'fo.room_plan.checkin'"
          @click="!isSaleModule && triggerMenuAction('Giao phòng')"
          :class="isSaleModule ? 'text-slate-400 opacity-50 cursor-not-allowed' : 'text-emerald-600 hover:bg-emerald-50 cursor-pointer'"
          class="w-full text-left px-4 py-2.5 text-xs font-normal border-none bg-transparent transition-colors"
        >
          Giao phòng
        </button>
        <button 
          v-if="!contextMenu.booking?.isVirtual"
          v-feature="'fo.room_plan.split'"
          @click="triggerMenuAction('Tách Phòng')"
          class="w-full text-left px-4 py-2.5 text-xs font-normal text-[#000000D9] hover:bg-slate-50 border-none bg-transparent cursor-pointer transition-colors"
        >
          Tách Phòng
        </button>
        <button 
          v-if="!contextMenu.booking?.isDoNotMove"
          v-feature="'fo.room_plan.lock_move'"
          @click="triggerMenuAction('Khóa Di Chuyển Phòng')"
          class="w-full text-left px-4 py-2.5 text-xs font-normal text-[#000000D9] hover:bg-slate-50 border-none bg-transparent cursor-pointer transition-colors"
        >
          Khóa Di Chuyển Phòng
        </button>
        <button 
          v-else
          v-feature="'fo.room_plan.lock_move'"
          @click="triggerMenuAction('Mở Khóa Di Chuyển Phòng')"
          class="w-full text-left px-4 py-2.5 text-xs font-normal text-[#000000D9] hover:bg-slate-50 border-none bg-transparent cursor-pointer transition-colors"
        >
          Mở Khóa Di Chuyển Phòng
        </button>
        <button 
          v-feature="'fo.room_plan.unassign'"
          @click="triggerMenuAction('Gỡ số phòng')"
          class="w-full text-left px-4 py-2.5 text-xs font-normal text-[#000000D9] hover:bg-slate-50 border-none bg-transparent cursor-pointer transition-colors"
        >
          Gỡ số phòng
        </button>
        <button 
          v-feature="'fo.room_plan.cancel_room'"
          @click="triggerMenuAction('Hủy phòng')"
          class="w-full text-left px-4 py-2.5 text-xs font-normal text-rose-600 hover:bg-rose-50 border-none bg-transparent cursor-pointer transition-colors"
        >
          Hủy phòng
        </button>
      </template>

      <!-- Options for Blue Booking -->
      <template v-else-if="contextMenu.type === 'blue-booking' && !isHousekeepingModule">
        <button 
          v-if="!contextMenu.booking?.isDoNotMove"
          v-feature="'fo.room_plan.lock_move'"
          @click="triggerMenuAction('Khóa Di Chuyển Phòng')"
          class="w-full text-left px-4 py-2.5 text-xs font-normal text-[#000000D9] hover:bg-slate-50 border-none bg-transparent cursor-pointer transition-colors"
        >
          Khóa Di Chuyển Phòng
        </button>
        <button 
          v-else
          v-feature="'fo.room_plan.lock_move'"
          @click="triggerMenuAction('Mở Khóa Di Chuyển Phòng')"
          class="w-full text-left px-4 py-2.5 text-xs font-normal text-[#000000D9] hover:bg-slate-50 border-none bg-transparent cursor-pointer transition-colors"
        >
          Mở Khóa Di Chuyển Phòng
        </button>
      </template>

      <!-- Options for Room Lock -->
      <template v-else-if="contextMenu.type === 'lock-actions'">
        <button 
          v-feature="['fo.room_lock.delete', 'Mở khóa phòng']"
          @click="triggerMenuAction('Mở khóa phòng')"
          class="w-full text-left px-4 py-2.5 text-xs font-normal text-rose-600 hover:bg-rose-50 border-none bg-transparent cursor-pointer transition-colors"
        >
          Mở khóa phòng
        </button>
      </template>
    </div>

    <!-- Filter side drawer -->
    <transition name="slide">
      <div v-if="showFilterDrawer" class="fixed right-4 top-20 bottom-4 w-[380px] max-w-[95vw] bg-white shadow-2xl rounded-xl border border-slate-200 flex flex-col z-[100] overflow-hidden">
        <!-- Header -->
        <div class="h-[44px] bg-slate-100 flex items-center justify-between px-4 select-none shrink-0 border-b border-slate-200">
          <span class="font-semibold text-[#000000D9] text-xs uppercase tracking-wide">Bộ Lọc</span>
          <button @click="showFilterDrawer = false" class="text-slate-400 hover:text-slate-600 bg-transparent border-none cursor-pointer flex items-center justify-center p-1 rounded-full hover:bg-slate-200 transition-colors">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
            </svg>
          </button>
        </div>

        <!-- Content Body -->
        <div class="flex-1 p-4 flex flex-col overflow-y-auto gap-4 bg-white text-xs select-none">
          <!-- 1. Lọc Công ty -->
          <div class="flex flex-col gap-2 relative shrink-0" id="filter-company-dropdown-container">
            <span class="font-semibold text-[#000000D9] text-xs">Công Ty ({{ tempSelectedCompanies.length }})</span>
            
            <!-- Custom Selector Box -->
            <div 
              @click="toggleCompanyFilterDropdown"
              class="w-full border border-slate-200 rounded-lg px-3 py-2 text-[#000000D9] bg-white hover:border-slate-300 focus:outline-none focus:ring-1 focus:ring-blue-500 font-normal cursor-pointer flex items-center justify-between text-xs min-h-[32px] shadow-2xs"
            >
              <div class="truncate max-w-[280px]">
                <span v-if="tempSelectedCompanies.length === 0" class="text-slate-400">Chọn công ty...</span>
                <span v-else class="text-[#000000D9] font-normal text-xs">
                  {{ tempSelectedCompanies.join(', ') }}
                </span>
              </div>
              <span class="text-slate-400 shrink-0 ml-1">
                <svg class="w-3.5 h-3.5 transition-transform duration-200" :class="showCompanyFilterDropdown ? 'rotate-180' : ''" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                </svg>
              </span>
            </div>

            <!-- Floating Searchable List Popover -->
            <div 
              v-if="showCompanyFilterDropdown" 
              class="absolute left-0 right-0 top-[calc(100%+4px)] z-50 bg-white border border-slate-200 rounded-lg shadow-xl flex flex-col gap-2 p-2 max-h-[340px] overflow-hidden"
            >
              <!-- Search box inside dropdown -->
              <div class="relative flex items-center border border-slate-200 rounded bg-slate-50 px-2 py-1 h-[28px] shrink-0">
                <input 
                  type="text" 
                  v-model="companySearchQuery" 
                  placeholder="Tìm công ty..."
                  class="search-input-reset text-[#000000D9] font-normal text-xs w-full pr-5"
                  style="border: none !important; outline: none !important; box-shadow: none !important; background-color: transparent !important; height: auto !important; padding: 0 !important; border-radius: 0 !important;"
                />
                <svg class="w-3.5 h-3.5 text-slate-400 absolute right-2 pointer-events-none" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                </svg>
              </div>

              <!-- List of companies -->
              <div class="overflow-y-auto flex flex-col gap-1 pr-0.5">
                <span v-if="displayCompanies.length === 0" class="text-slate-400 text-center py-2 text-xs">Không tìm thấy công ty</span>
                <label 
                  v-else
                  v-for="cName in displayCompanies" 
                  :key="cName" 
                  class="flex items-start gap-2.5 cursor-pointer hover:bg-slate-100 py-2 px-2.5 rounded select-none text-xs text-[#000000D9] font-normal transition-colors"
                  :title="cName"
                >
                  <input 
                    type="checkbox" 
                    :value="cName" 
                    v-model="tempSelectedCompanies" 
                    class="rounded border-slate-300 text-blue-500 focus:ring-blue-500 w-3.5 h-3.5 cursor-pointer shrink-0 mt-0.5"
                  />
                  <span class="text-[#000000D9] font-normal text-xs leading-normal break-words">{{ cName }}</span>
                </label>
              </div>

              <!-- More matches indicator -->
              <div v-if="companyFilterData.hasMore" class="text-slate-400 text-center py-1.5 text-xs italic border-t border-slate-100 mt-1 select-none pointer-events-none shrink-0 leading-tight">
                Chỉ hiển thị 20 kết quả đầu tiên.<br/>Nhập thêm ký tự để thu hẹp tìm kiếm...
              </div>
            </div>
          </div>

          <!-- 2. Lọc Loại phòng -->
          <div class="flex-1 flex flex-col gap-2 min-h-0">
            <span class="font-semibold text-[#000000D9] text-xs">Loại Phòng ({{ tempSelectedRoomTypes.length }})</span>
            <div class="border border-slate-200 rounded-md p-1.5 bg-slate-50/50 flex-1 min-h-[300px] max-h-[520px] overflow-y-auto flex flex-col gap-1 shadow-inner">
              <label 
                v-for="t in roomTypes" 
                :key="t.code" 
                class="flex items-center gap-2 cursor-pointer hover:bg-slate-100/80 py-1.5 px-2 rounded select-none text-xs text-[#000000D9] font-normal"
                :title="t.name"
              >
                <input 
                  type="checkbox" 
                  :value="t.code" 
                  v-model="tempSelectedRoomTypes" 
                  class="rounded border-slate-300 text-blue-500 focus:ring-blue-500 w-3.5 h-3.5 cursor-pointer shrink-0"
                />
                <span class="text-[#000000D9] font-normal text-xs leading-normal break-words">{{ t.name }}</span>
              </label>
            </div>
          </div>
        </div>

        <!-- Footer Actions -->
        <div class="h-[55px] border-t border-slate-200 bg-slate-50 p-3 flex items-center justify-between shrink-0">
          <button 
            @click="clearFilters"
            class="btn-pms-secondary"
          >
            <span>Xóa lọc</span>
          </button>
          <button 
            @click="applyFilters"
            class="btn-pms-primary"
          >
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
              <polyline points="20 6 9 17 4 12" />
            </svg>
            <span>Áp dụng</span>
          </button>
        </div>
      </div>
    </transition>

    <!-- Waiting List side drawer -->
    <transition name="slide">
      <div v-if="showWaitingList" class="fixed right-4 top-20 bottom-4 w-[650px] max-w-[92vw] bg-white shadow-2xl rounded-2xl border border-slate-200 flex flex-col z-[100] overflow-hidden">
        <!-- Header -->
        <div class="h-[50px] bg-[#7dd3fc] flex items-center justify-between px-4 select-none shrink-0 relative">
          <div class="flex-1 flex justify-center">
            <span class="font-extrabold text-white text-[15px] tracking-wide">Danh sách chờ</span>
          </div>
          <!-- Close button -->
          <button @click="showWaitingList = false" class="absolute right-4 text-white hover:text-slate-100 bg-transparent border-none cursor-pointer flex items-center justify-center p-1 rounded-full hover:bg-white/10 transition-colors">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
            </svg>
          </button>
        </div>

        <!-- Content Body -->
        <div class="flex-1 p-4 flex flex-col overflow-hidden bg-slate-50/50">
          <!-- Date Range Control (Identical to Kế Hoạch Phòng topbar) -->
          <div class="flex items-center gap-2 mb-4 select-none shrink-0">
            <div class="relative">
              <button 
                @click.stop="toggleWaitlistDatePickerPopover"
                class="flex items-center gap-2 border border-slate-200 rounded-lg bg-white px-3 py-1.5 shadow-sm text-xs font-semibold text-slate-700 hover:bg-slate-50 transition-colors cursor-pointer h-[32px]"
              >
                <span>{{ waitlistDateRangeText }}</span>
                <svg class="w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                </svg>
              </button>

              <!-- Date Picker Popover for Waitlist -->
              <div 
                v-if="showWaitlistDatePickerPopover" 
                class="absolute left-0 top-[36px] bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg shadow-xl z-[150] p-3.5 flex flex-col gap-3 w-[280px]"
                @click.stop
              >
                <h4 class="text-xs font-extrabold text-slate-800 dark:text-slate-100 m-0">Chọn khoảng thời gian</h4>
                <div class="flex flex-col gap-2">
                  <div class="flex flex-col gap-1">
                    <span class="text-xs font-semibold text-slate-600 dark:text-slate-400 uppercase">Từ ngày</span>
                    <SingleDatePicker 
                      v-model="tempWaitlistStartDateStr"
                      :start-date="systemDate"
                      input-class="dark:bg-slate-800 dark:text-slate-100 dark:border-slate-700"
                      placeholder="Chọn ngày bắt đầu"
                    />
                  </div>
                  <div class="flex flex-col gap-1">
                    <span class="text-xs font-semibold text-slate-600 dark:text-slate-400 uppercase">Đến ngày</span>
                    <SingleDatePicker 
                      v-model="tempWaitlistEndDateStr"
                      :start-date="systemDate"
                      input-class="dark:bg-slate-800 dark:text-slate-100 dark:border-slate-700"
                      placeholder="Chọn ngày kết thúc"
                    />
                  </div>
                </div>
                <div class="flex items-center justify-between border-t border-slate-100 pt-2 mt-1">
                  <button 
                    @click="showWaitlistDatePickerPopover = false"
                    class="btn-pms-close !h-7 !px-2.5 !text-xs"
                  >
                    Đóng
                  </button>
                  <button 
                    @click="saveWaitlistDateRange"
                    class="btn-pms-primary !h-7 !px-3 !text-xs"
                  >
                    Lưu
                  </button>
                </div>
              </div>
            </div>

            <!-- View Button -->
            <button 
              @click="saveWaitlistDateRange"
              class="px-4 py-1.5 bg-[#0088ff] hover:bg-[#0077e6] text-white rounded-lg text-xs font-semibold border-none shadow-sm transition-colors cursor-pointer h-8"
            >
              View
            </button>
          </div>

          <!-- Waiting List Table Container -->
          <div class="flex-1 overflow-auto border border-slate-200 rounded-lg bg-white shadow-xs">
            <table class="w-full text-xs text-left border-collapse table-fixed select-none">
              <colgroup>
                <col class="w-[200px]" />
                <col class="w-[140px]" />
                <col class="w-[140px]" />
                <col class="w-[120px]" />
              </colgroup>
              <thead class="sticky top-0 z-10 bg-slate-100 text-slate-600 font-bold border-b border-slate-200 h-9">
                <tr>
                  <th class="px-3 py-2 font-semibold text-slate-700 text-xs text-center align-middle border-r border-slate-200 border">Tên Khách</th>
                  <th class="px-2 py-2 text-center font-semibold text-slate-700 text-xs align-middle border-r border-slate-200 border">
                    <span class="w-2.5 h-2.5 inline-block rounded-full bg-emerald-500 mr-1"></span>
                    Ngày Đến
                  </th>
                  <th class="px-2 py-2 text-center font-semibold text-slate-700 text-xs align-middle border-r border-slate-200 border">
                    <span class="w-2.5 h-2.5 inline-block rounded-full bg-rose-500 mr-1"></span>
                    Ngày Đi
                  </th>
                  <th class="px-3 py-2 text-center font-semibold text-slate-700 text-xs align-middle border-r border-slate-200 border">Loại Phòng</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100 font-normal text-slate-600">
                <tr v-if="waitingListItems.length === 0" class="h-20 bg-white">
                  <td colspan="4" class="text-center text-slate-400 py-6 select-none font-medium text-xs border-slate-200">
                    Không có đăng ký nào trong danh sách chờ
                  </td>
                </tr>
                <tr v-else v-for="(item, idx) in waitingListItems" :key="idx" class="hover:bg-slate-50/50 h-[38px]">
                  <td class="px-3 py-2 truncate text-slate-800 font-medium text-xs border-slate-200">{{ item.guestName }}</td>
                  <td class="px-2 py-2 text-center text-xs text-slate-600 font-normal border-slate-200">{{ item.checkIn }}</td>
                  <td class="px-2 py-2 text-center text-xs text-slate-600 font-normal border-slate-200">{{ item.checkOut }}</td>
                  <td class="px-3 py-2 text-right font-semibold text-slate-700 text-xs border-slate-200">{{ item.type }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </transition>

    <!-- Quick Booking Modal -->
    <div v-if="showQuickBookingModal" class="fixed inset-0 z-[200] flex items-center justify-center bg-black/50 select-none">
      <div :style="quickBookingModalStyle" class="absolute bg-white rounded-xl shadow-2xl border border-slate-200 w-[450px] overflow-hidden flex flex-col font-sans">
        <!-- Header -->
        <div @mousedown="startQuickBookingDrag" :style="{ background: 'var(--pms-custom-theme, #006bdb)', color: 'var(--pms-custom-theme-text, #ffffff)' }" class="h-[50px] flex items-center justify-between px-4 text-white shrink-0 cursor-move rounded-t-xl">
          <span class="font-bold text-sm tracking-wide">Booking</span>
          <button @click="showQuickBookingModal = false" class="text-white hover:text-slate-200 bg-transparent border-none cursor-pointer flex items-center justify-center p-1 rounded-full hover:bg-white/10 transition-colors">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
            </svg>
          </button>
        </div>

        <!-- Form Body -->
        <div class="p-5 flex flex-col gap-4 text-xs text-left">
          <!-- Searchable Company Dropdown -->
          <div class="flex flex-col gap-1.5 relative" id="quick-booking-company-container">
            <label class="font-semibold text-[#000000D9] text-left w-full block">Company:</label>
            <div class="relative flex items-center">
              <input 
                type="text" 
                v-model="quickBookingCompanySearch" 
                @focus="showQuickBookingCompanyDropdown = true" 
                @input="handleQuickBookingCompanyInput" 
                placeholder="Tìm kiếm công ty..." 
                class="w-full border border-slate-200 rounded-lg px-3 py-2 text-[#000000D9] focus:outline-none focus:ring-1 focus:ring-blue-500 font-normal cursor-pointer"
                :class="quickBookingCompanySearch ? 'pr-14' : 'pr-8'"
              />
              <button 
                v-if="quickBookingCompanySearch" 
                type="button" 
                @click.stop="clearQuickBookingCompany" 
                class="absolute right-7 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 bg-transparent border-none cursor-pointer p-0.5 flex items-center justify-center z-10 select-none"
                title="Xóa"
              >
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
              </button>
              <span class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                </svg>
              </span>
            </div>
            
            <!-- Floating dropdown list -->
            <div 
              v-if="showQuickBookingCompanyDropdown" 
              class="absolute left-0 right-0 top-[calc(100%+4px)] z-50 bg-white border border-slate-200 rounded-lg shadow-lg max-h-[180px] overflow-y-auto py-1 font-sans text-xs"
            >
              <div 
                v-if="filteredQuickBookingCompanies.length === 0" 
                class="px-3 py-2 text-slate-400 italic text-center"
              >
                Không tìm thấy công ty nào
              </div>
              <div 
                v-else
                v-for="cName in filteredQuickBookingCompanies" 
                :key="cName" 
                @click="selectQuickBookingCompany(cName)" 
                class="px-3 py-2 hover:bg-blue-50 text-[#000000D9] font-normal cursor-pointer transition-colors truncate"
                :class="quickBookingForm.company === cName ? 'bg-blue-50/50 text-blue-600 font-semibold' : ''"
              >
                {{ cName }}
              </div>
            </div>
          </div>

          <!-- Market Segment & Source Code -->
          <div class="grid grid-cols-2 gap-4">
            <div class="flex flex-col gap-1.5">
              <label class="font-semibold text-[#000000D9] text-left w-full block">Market Segment <span class="text-red-500">*</span></label>
              <select 
                v-model="quickBookingForm.marketId" 
                class="w-full border border-[#F1DD8A] rounded-lg bg-[#FFF8DB] px-3 py-2 font-normal cursor-pointer focus:outline-none focus:ring-1 focus:ring-amber-400"
                :class="quickBookingForm.marketId === null ? 'text-[#A8B0BF]' : 'text-[#000000D9]'"
              >
                <option :value="null" disabled class="text-[#A8B0BF]">— Chọn thị trường —</option>
                <option v-for="m in allMarkets" :key="m.id" :value="m.id" class="text-[#000000D9]">
                  {{ m.name }}
                </option>
              </select>
            </div>
            <div class="flex flex-col gap-1.5">
              <label class="font-semibold text-[#000000D9] text-left w-full block">Source Code <span class="text-red-500">*</span></label>
              <select 
                v-model="quickBookingForm.customerSourceId" 
                class="w-full border border-[#F1DD8A] rounded-lg bg-[#FFF8DB] px-3 py-2 font-normal cursor-pointer focus:outline-none focus:ring-1 focus:ring-amber-400"
                :class="quickBookingForm.customerSourceId === null ? 'text-[#A8B0BF]' : 'text-[#000000D9]'"
              >
                <option :value="null" disabled class="text-[#A8B0BF]">— Chọn nguồn khách —</option>
                <option v-for="s in allCustomerSources" :key="s.id" :value="s.id" class="text-[#000000D9]">
                  {{ s.name }}
                </option>
              </select>
            </div>
          </div>

          <!-- Booking name -->
          <div class="flex flex-col gap-1.5">
            <label class="font-semibold text-[#000000D9] text-left w-full block">Booking name <span class="text-red-500">*</span></label>
            <div class="relative flex items-center">
              <input 
                type="text" 
                v-model="quickBookingForm.bookingName" 
                placeholder="Nhập tên đăng ký..."
                class="w-full border border-[#F1DD8A] bg-[#FFF8DB] rounded-lg px-3 py-2 pr-8 text-[#000000D9] focus:outline-none focus:ring-1 focus:ring-amber-400 font-normal" 
              />
              <button 
                v-if="quickBookingForm.bookingName" 
                type="button" 
                @click.stop="quickBookingForm.bookingName = ''" 
                class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 bg-transparent border-none cursor-pointer p-0.5 flex items-center justify-center z-10 select-none"
                title="Xóa"
              >
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
              </button>
            </div>
          </div>

          <!-- Registration status -->
          <div class="flex flex-col gap-1.5">
            <label class="font-semibold text-[#000000D9] text-left w-full block">Tình trạng đăng ký <span class="text-red-500">*</span></label>
            <div class="relative flex items-center">
              <select 
                v-model="quickBookingForm.registrationStatusId" 
                class="w-full border border-[#F1DD8A] rounded-lg bg-[#FFF8DB] px-3 py-2 font-normal cursor-pointer focus:outline-none focus:ring-1 focus:ring-amber-400"
                :class="quickBookingForm.registrationStatusId === null ? 'text-[#A8B0BF] pr-8' : 'text-[#000000D9] pr-8'"
              >
                <option :value="null" disabled class="text-[#A8B0BF]">Vui lòng chọn tình trạng đăng ký</option>
                <option v-for="status in statusesSelectableForRoomAssignment(registrationStatuses)" :key="status.id" :value="status.booking_status_id" class="text-[#000000D9]">
                  {{ status.name }}
                </option>
              </select>
              <button 
                v-if="quickBookingForm.registrationStatusId !== null" 
                type="button" 
                @click.stop="quickBookingForm.registrationStatusId = null" 
                class="absolute right-7 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 bg-transparent border-none cursor-pointer p-0.5 flex items-center justify-center z-10 select-none"
                title="Xóa"
              >
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
              </button>
            </div>
          </div>

          <!-- Rate Code -->
          <div class="flex flex-col gap-1.5">
            <label class="font-semibold text-[#000000D9] text-left w-full block">Rate Code:</label>
            <div class="relative flex items-center">
              <select 
                v-model="quickBookingForm.rateCode" 
                @change="calculateQuickBookingPrice" 
                class="w-full border border-slate-200 rounded-lg bg-white px-3 py-2 font-normal cursor-pointer focus:outline-none focus:ring-1 focus:ring-blue-500"
                :class="isQuickBookingRateCodeEmpty ? 'text-[#A8B0BF] pr-8' : 'text-[#000000D9] pr-8'"
                :style="{ color: isQuickBookingRateCodeEmpty ? '#A8B0BF' : '#000000D9' }"
              >
                <option value="" class="text-[#A8B0BF]" :style="{ color: '#A8B0BF' }">Vui lòng chọn giá phòng</option>
                <option v-for="rc in rateCodes" :key="rc.Ma" :value="rc.Ma" class="text-[#000000D9]" :style="{ color: '#000000D9' }">
                  {{ rc.Ma }} - {{ rc.Description || 'Không có mô tả' }}
                </option>
              </select>
              <button 
                v-if="!isQuickBookingRateCodeEmpty" 
                type="button" 
                @click.stop="clearQuickBookingRateCode" 
                class="absolute right-7 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 bg-transparent border-none cursor-pointer p-0.5 flex items-center justify-center z-10 select-none"
                title="Xóa"
              >
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
              </button>
            </div>
          </div>

          <!-- Rate -->
          <div class="flex flex-col gap-1.5">
            <label class="font-semibold text-[#000000D9] text-left w-full block">{{ quickBookingRateLabel }}:</label>
            <div class="relative flex items-center">
              <input 
                type="text" 
                inputmode="numeric"
                :value="quickBookingRateInput"
                @input="handleQuickBookingRateInput"
                @focus="focusQuickBookingRate"
                @blur="blurQuickBookingRate"
                :disabled="!isQuickBookingRateEditable"
                placeholder="0"
                class="w-full border border-slate-200 rounded-lg bg-white px-3 py-2 text-[#000000D9] focus:outline-none focus:ring-1 focus:ring-blue-500 font-normal disabled:bg-slate-100 disabled:text-slate-500 disabled:cursor-not-allowed"
                :class="isQuickBookingRateEditable && Number(quickBookingForm.rate || 0) > 0 ? 'pr-8' : ''"
              />
              <button 
                v-if="isQuickBookingRateEditable && Number(quickBookingForm.rate || 0) > 0"
                type="button" 
                @click.stop="clearQuickBookingManualRate"
                class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 bg-transparent border-none cursor-pointer p-0.5 flex items-center justify-center z-10 select-none"
                title="Xóa"
              >
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
              </button>
            </div>
          </div>
        </div>

        <!-- Footer Actions -->
        <div class="p-4 border-t border-slate-100 flex items-center justify-end gap-2 shrink-0 rounded-b-xl">
          <button 
            @click="saveQuickBooking"
            class="btn-pms-primary"
          >
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
              <path d="M19 21H5a2 2 0 01-2-2V5a2 2 0 012-2h11l5 5v11a2 2 0 01-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/>
            </svg>
            <span>Lưu</span>
          </button>
        </div>
      </div>
    </div>

    <!-- Lock Room Modal -->
    <div v-if="showLockRoomModal" class="fixed inset-0 z-[200] flex items-center justify-center bg-black/50 select-none">
      <div :style="lockRoomModalStyle" class="absolute bg-white rounded-xl shadow-2xl border border-slate-200 w-[360px] overflow-hidden flex flex-col font-sans">
        <!-- Header -->
        <div @mousedown="startLockRoomDrag" :style="{ background: 'var(--pms-custom-theme, #006bdb)', color: 'var(--pms-custom-theme-text, #ffffff)' }" class="h-[50px] flex items-center justify-between px-4 text-white shrink-0 rounded-t-xl cursor-move">
          <span class="font-bold text-sm tracking-wide">Lock Room {{ lockRoomType }}</span>
          <button @click="showLockRoomModal = false" class="text-white hover:text-slate-200 bg-transparent border-none cursor-pointer flex items-center justify-center p-1 rounded-full hover:bg-white/10 transition-colors">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
            </svg>
          </button>
        </div>

        <!-- Form Body -->
        <div class="p-5 flex flex-col gap-2.5 text-xs text-left">
          <label class="font-semibold text-[#000000D9] text-xs text-left w-full block">Note <span class="text-red-500">*</span></label>
          <div class="relative flex items-center">
            <input 
              type="text" 
              v-model="lockRoomForm.note" 
              class="w-full border border-[#F1DD8A] bg-[#FFF8DB] rounded-lg px-3 py-2 pr-8 text-[#000000D9] focus:outline-none focus:ring-1 focus:ring-amber-400 font-normal text-xs" 
              placeholder="Nhập ghi chú khóa phòng..." 
            />
            <button 
              v-if="lockRoomForm.note" 
              type="button" 
              @click.stop="lockRoomForm.note = ''" 
              class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 bg-transparent border-none cursor-pointer p-0.5 flex items-center justify-center z-10 select-none"
              title="Xóa"
            >
              <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
              </svg>
            </button>
          </div>
        </div>

        <!-- Footer Actions -->
        <div class="p-4 border-t border-slate-100 flex items-center justify-end gap-2 shrink-0 rounded-b-xl">
          <button 
            @click="saveLockRoom"
            class="btn-pms-primary"
          >
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
              <path d="M19 21H5a2 2 0 01-2-2V5a2 2 0 012-2h11l5 5v11a2 2 0 01-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/>
            </svg>
            <span>Lưu</span>
          </button>
        </div>
      </div>
    </div>

    <!-- Legend Color Picker Popover -->
    <div 
      v-if="showColorPicker && selectedLegendForColor"
      ref="colorPickerRef"
      class="fixed z-50 bg-white rounded-xl shadow-2xl border border-slate-200 p-3 w-[260px] flex flex-col gap-3 select-none text-left"
      :style="{ top: `${pickerPosition.top}px`, left: `${pickerPosition.left}px`, boxShadow: '0 10px 25px -5px rgba(0,0,0,0.1), 0 8px 10px -6px rgba(0,0,0,0.1)' }"
    >
      <!-- Color saturation/value gradient block -->
      <div 
        ref="colorAreaRef"
        class="h-32 rounded-lg relative overflow-hidden cursor-crosshair border border-slate-200"
        :style="{ backgroundColor: `hsl(${hue}, 100%, 50%)` }"
        @mousedown="startDragColorArea"
      >
        <!-- White saturation gradient overlay -->
        <div class="absolute inset-0" style="background: linear-gradient(to right, #fff, transparent);"></div>
        <!-- Black value gradient overlay -->
        <div class="absolute inset-0" style="background: linear-gradient(to top, #000, transparent);"></div>
        
        <!-- White pointer circle -->
        <div 
          class="absolute w-3 h-3 rounded-full border-2 border-white -translate-x-1.5 -translate-y-1.5 shadow-sm pointer-events-none"
          :style="{ left: `${saturation}%`, top: `${100 - value}%` }"
        ></div>
      </div>

      <!-- Hue & Alpha Sliders row next to Preview box -->
      <div class="flex items-center gap-3">
        <!-- Sliders stacked -->
        <div class="flex-1 flex flex-col gap-2">
          <!-- Hue Rainbow Slider -->
          <div 
            class="h-2.5 rounded relative cursor-pointer" 
            style="background: linear-gradient(to right, #f00 0%, #ff0 17%, #0f0 33%, #0ff 50%, #00f 67%, #f0f 83%, #f00 100%);"
            @mousedown="startDragHue"
          >
            <div 
              class="absolute top-[-2px] bottom-[-2px] w-1.5 bg-white border border-slate-400 rounded cursor-pointer shadow-sm translate-x-[-50%]"
              :style="{ left: `${(hue / 360) * 100}%` }"
            ></div>
          </div>

          <!-- Alpha Opacity Slider -->
          <div 
            class="h-2.5 rounded relative cursor-pointer overflow-hidden border border-slate-100" 
            style="background-image: linear-gradient(45deg, #ccc 25%, transparent 25%), linear-gradient(-45deg, #ccc 25%, transparent 25%), linear-gradient(45deg, transparent 75%, #ccc 75%), linear-gradient(-45deg, transparent 75%, #ccc 75%); background-size: 8px 8px; background-position: 0 0, 0 4px, 4px -4px, -4px 0;"
            @mousedown="startDragAlpha"
          >
            <!-- Overlay showing opacity to current solid color -->
            <div 
              class="absolute inset-0"
              :style="{ background: `linear-gradient(to right, transparent, ${computedHex})` }"
            ></div>
            <div 
              class="absolute top-[-2px] bottom-[-2px] w-1.5 bg-white border border-slate-400 rounded cursor-pointer shadow-sm translate-x-[-50%]"
              :style="{ left: `${alpha}%` }"
            ></div>
          </div>
        </div>

        <!-- Solid/Current Color Preview Block -->
        <div 
          class="w-8 h-8 rounded border border-slate-300 shadow-3xs shrink-0" 
          :style="{ backgroundColor: computedHex }"
        ></div>
      </div>

      <!-- Hex & RGB Inputs Row -->
      <div class="grid grid-cols-5 gap-1.5 text-xs text-slate-400 font-bold uppercase">
        <div class="flex flex-col items-center gap-0.5">
          <input 
            type="text" 
            :value="computedHex.replace('#', '').toUpperCase()"
            @change="handleHexInputChange"
            class="w-full text-center border border-slate-200 rounded px-1 py-1 font-mono text-xs uppercase text-slate-700 focus:outline-sky-400 h-6 leading-none"
          />
          <span class="text-xs font-semibold text-slate-400">Hex</span>
        </div>
        <div class="flex flex-col items-center gap-0.5">
          <input 
            type="number" 
            :value="computedRgb.r"
            @input="handleRgbInput('r', $event.target.value)"
            class="w-full text-center border border-slate-200 rounded px-1 py-1 font-mono text-xs text-slate-700 focus:outline-sky-400 h-6 leading-none"
          />
          <span class="text-xs font-semibold text-slate-400">R</span>
        </div>
        <div class="flex flex-col items-center gap-0.5">
          <input 
            type="number" 
            :value="computedRgb.g"
            @input="handleRgbInput('g', $event.target.value)"
            class="w-full text-center border border-slate-200 rounded px-1 py-1 font-mono text-xs text-slate-700 focus:outline-sky-400 h-6 leading-none"
          />
          <span class="text-xs font-semibold text-slate-400">G</span>
        </div>
        <div class="flex flex-col items-center gap-0.5">
          <input 
            type="number" 
            :value="computedRgb.b"
            @input="handleRgbInput('b', $event.target.value)"
            class="w-full text-center border border-slate-200 rounded px-1 py-1 font-mono text-xs text-slate-700 focus:outline-sky-400 h-6 leading-none"
          />
          <span class="text-xs font-semibold text-slate-400">B</span>
        </div>
        <div class="flex flex-col items-center gap-0.5">
          <input 
            type="number" 
            v-model="alpha"
            min="0"
            max="100"
            class="w-full text-center border border-slate-200 rounded px-1 py-1 font-mono text-xs text-slate-700 focus:outline-sky-400 h-6 leading-none"
          />
          <span class="text-xs font-semibold text-slate-400">A</span>
        </div>
      </div>

      <!-- Preset Grid -->
      <div class="grid grid-cols-8 gap-1.5 pt-1.5 border-t border-slate-100 justify-items-center">
        <button 
          v-for="color in pickerPresets" 
          :key="color"
          @click="selectPresetColor(color)"
          class="w-4 h-4 rounded-full border border-slate-200/50 cursor-pointer shadow-3xs hover:scale-115 transition-transform duration-100 p-0"
          :style="{ backgroundColor: color }"
        ></button>
      </div>

      <!-- Actions (Blue Save Button at bottom) -->
      <div class="flex items-center gap-1.5 border-t border-slate-100 pt-2 shrink-0">
        <button 
          @click="saveLegendColor" 
          :disabled="savingColor"
          class="w-full py-1.5 bg-[#72b5f7] hover:bg-[#5da3e5] text-white rounded-lg font-bold text-xs border-none cursor-pointer shadow-md transition-colors disabled:opacity-50 disabled:cursor-not-allowed flex items-center justify-center gap-1"
        >
          <span v-if="savingColor" class="w-3.5 h-3.5 border-2 border-white/50 border-t-white rounded-full animate-spin"></span>
          Save
        </button>
      </div>
    </div>
  </div>

  <!-- HỦY PHÒNG REASON MODAL -->
  <Teleport to="body">
    <CancelReasonModal
      v-model:show="isCancelReasonModalOpen"
      title="Xác nhận hủy phòng"
      subTitle="Vui lòng chọn lý do hủy phòng bên dưới. Nội dung sẽ được ghi log vào hệ thống."
      @confirm="handleConfirmCancelRoomPlan"
    />
  </Teleport>

  <!-- CUSTOM VERTICAL DRAG GHOST -->
  <Teleport to="body">
    <div
      v-if="draggedBooking && dragTopZoneHeight"
      class="fixed inset-x-0 top-0 z-[9998] pointer-events-none bg-transparent"
      :style="{ height: `${dragTopZoneHeight}px` }"
      @dragenter.prevent="handleTopDragOver"
      @dragover.prevent="handleTopDragOver"
    ></div>
    <div 
      v-if="draggedBooking && draggedBookingRect"
      data-room-plan-ghost
      class="fixed z-[9999] pointer-events-none border rounded flex items-center px-2.5 text-xs font-normal leading-tight select-none shadow-2xl opacity-90 transition-none"
      :class="[
        isBookingMatched(draggedBooking) ? getBookingClass(draggedBooking.type) : 'bg-slate-100 text-slate-400 border-slate-200'
      ]"
      :style="{
        left: `${draggedBookingRect.left}px`,
        width: `${draggedBookingRect.width}px`,
        top: `${dragGhostY}px`,
        height: '33px',
        transition: 'none',
        ...(isBookingMatched(draggedBooking) ? getBookingStyle(draggedBooking.type, draggedBooking.registrationStatusColor) : {})
      }"
    >
      <div class="flex items-center gap-1 truncate block w-full pr-1 pb-1.5">
        <svg 
          v-if="draggedBooking.isDoNotMove"
          class="w-3 h-3 text-slate-700 shrink-0" 
          fill="currentColor" 
          viewBox="0 0 20 20"
        >
          <path fill-rule="evenodd" d="M5 9V7a5 5 0 0110 0v2a2 2 0 012 2v5a2 2 0 01-2 2H5a2 2 0 01-2-2v-5a2 2 0 012-2zm8-2v2H7V7a3 3 0 016 0z" clip-rule="evenodd" />
        </svg>
        <span class="truncate">{{ draggedBooking.label }}</span>
      </div>
    </div>
  </Teleport>
  </div>
</template>

<style scoped>
.slide-enter-active, .slide-leave-active {
  transition: transform 0.35s cubic-bezier(0.16, 1, 0.3, 1), opacity 0.3s ease;
}
.slide-enter-from, .slide-leave-to {
  transform: translateX(100%);
  opacity: 0;
}

input.search-input-reset {
  border: none !important;
  outline: none !important;
  box-shadow: none !important;
  background: transparent !important;
  background-color: transparent !important;
  margin: 0 !important;
  border-radius: 0 !important;
  height: auto !important;
}
input.search-input-reset:focus {
  border: none !important;
  outline: none !important;
  box-shadow: none !important;
  background: transparent !important;
  background-color: transparent !important;
}
</style>
