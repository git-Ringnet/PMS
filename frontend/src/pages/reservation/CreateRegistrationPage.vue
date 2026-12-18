<script setup>
import { findStoredRoomCharge } from '../../utils/room-charge-rows'
import { ref, computed, onMounted, onBeforeUnmount, onActivated, onDeactivated, watch, nextTick } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { bookingModuleCode, frontdeskModulePath } from '@/utils/module-route'
import { useUiStore } from '@/stores/ui-store'
import { lockMessage } from '@/utils/screen-features'
import http from '@/services/http'
import { buildRateCodeDailyPrices, resolveRateCodePrice } from '@/utils/rate-code-pricing'
import { rateCodeAllowsNightEdit, nightRateLockMessage } from '@/utils/rate-code-night-edit'
import {
  allocationCandidateRooms,
  countAllocatableRooms,
  countProtectedAllocationRooms,
  hasBookingRoomId,
  isEditableAllocationRoom,
  isNoshowRoom,
  buildNoshowRoomEdits,
  isRoomAllocationCandidate,
  normalizeAllocationQuantity,
  sameRoomClass,
} from '@/utils/booking-room-allocations'
import { standardCheckInTime, standardCheckOutTime, applyStandardStayTimes } from '@/utils/standard-stay-times'
import {
  calculateChargeableServiceTotals,
  isMoveHistoryBillReference,
  mergeMoveHistoryBillReferences, findMovedRoomChildBreakfastBills } from '@/utils/booking-room-move-history'
import { summarizeRoomTotals, roomChildCounts } from '@/utils/booking-room-totals'
import { collectRoomOwnedBills, distributeServicesByBillOrigin, excludeBillsBeforeMoveIn, mergeRoomServices, transferredBillIds } from '@/utils/booking-bill-origin'
import { extraBedBillRow, findExtraBedBillsOutsideStay, findMoveHistoryExtraBedBill } from '@/utils/booking-room-extra-bed-bills'
import { displayNightCount } from '@/utils/day-use-nights'
import { isRegistrationStatusWithoutAvailability, roomNumbersClearedByStatusChange } from '@/utils/registration-status'
import { applySavedRoomColumns, serializeRoomColumns } from '@/utils/booking-room-columns'
import { normalizeShuttleInfo, buildBookingHistoryLocation } from '@/utils/booking-shuttle-history'
import {
  childBreakfastServiceDates,
  isChildBreakfastCode,
  isServiceDateInStay,
  keepSavedDailyRoomPrices,
  normalizeChildBreakfastConfig,
} from '@/utils/booking-room-services'
import LoadingOverlay from '@/components/LoadingOverlay.vue'
import TimePicker24h from '@/components/TimePicker24h.vue'
import SingleDatePicker from '@/components/SingleDatePicker.vue'
import CopyModal from './components/CopyModal.vue'
import UpgradeModal from './components/UpgradeModal.vue'
import DepositModal from './components/DepositModal.vue'
import ServicesModal from './components/ServicesModal.vue'
import DeleteServiceModal from './components/DeleteServiceModal.vue'
import ExtraBedModal from './components/ExtraBedModal.vue'
import SystemSearchModal from './components/SystemSearchModal.vue'
import ChildBreakfastModal from './components/ChildBreakfastModal.vue'
import SpecialRequestsModal from './components/SpecialRequestsModal.vue'
import GuestInfoModal from './components/GuestInfoModal.vue'
import CancelReasonModal from './components/CancelReasonModal.vue'
import RestoreCancelledRoomsModal from './components/RestoreCancelledRoomsModal.vue'
import ChargeNoshowModal from './components/ChargeNoshowModal.vue'
import QuickUpdateModal from './components/QuickUpdateModal.vue'
import { bookingPeriodAfterQuickUpdate, isRegistrationReadonly } from '@/utils/booking-quick-update.js'
import { createVacantRoomsLoader, vacantRoomsKey } from '@/utils/vacant-rooms-cache.js'
import { roomPeriodsOverlap } from '@/utils/day-use-time-overlap.js'
import { isHeaderDayUseTransition, synchronizeHeaderDayUseRooms } from '@/utils/booking-header-day-use.js'
import echo from '@/services/echo'
import { isFromOtherTab } from '@/utils/broadcast-origin.js'
import BookingNotificationsModal from './components/BookingNotificationsModal.vue'
import BookingPrintPreviewModal from './components/BookingPrintPreviewModal.vue'
import PrintServiceSelectModal from './components/PrintServiceSelectModal.vue'
import BookerQuickAddModal from './components/BookerQuickAddModal.vue'
import { applyBookerToContact, upsertBooker } from '@/utils/booker-contact'
import { resolvePostedServicePlan } from './extraServiceRows.js'
import {
  fetchMarkets,
  fetchCustomerSources,
  fetchBookers,
  fetchCompanies,
  fetchUsers,
} from '@/services/company-service'
import {
  fetchBookings,
  fetchBooking,
  createBooking,
  addBookingRooms,
  updateBooking,
  deleteBooking,
  copyBooking,
  fetchPaymentMethods,
  fetchRegistrationStatuses,
  fetchBookingInitDropdowns,
  fetchRoomClasses,
  fetchHotelSettings,
  fetchSystemTime,
  fetchSystemDate,
  fetchPayments,
  createPayment,
  updatePayment,
  deletePayment,
  splitPayment,
  transferPayment,
  fetchCurrencies,
  fetchAvailability,
  checkAvailability,
  fetchVacantRooms,
  autoAssignRoom,
  checkInRoomWithConfirmations,
  upgradeRoom,
  unassignRoom,
  cancelBookingRoom,
  fetchHotelServices,
  fetchBookingRoomServices,
  createBookingRoomService,
  deleteBookingRoomServicesBulk,
  lockRoomMove,
  unlockRoomMove,
  restoreBooking,
  fetchCancelledBookingRooms,
  fetchBookingChildren,
  updateChildBreakfastDetail,
  revertBookingNoshow,
  revertRoomNoshow,
  chargeRoomNoshow,
  fetchActiveBookingNotifications
} from '@/services/booking-service'

const route = useRoute()
// Dòng 502: false khi trang đang bị KeepAlive giữ ẩn (xem onDeactivated bên dưới).
let pageActive = true
const router = useRouter()
// Dòng 448: tạo ở module Quản lý (/reports) lưu bookings.module = MANAGE, nghiệp vụ giống Lễ tân.
const currentBookingModule = computed(() => bookingModuleCode(route.path))
const isFrontdeskLikeModule = computed(() => currentBookingModule.value === 'FO' || currentBookingModule.value === 'MANAGE')
const uiStore = useUiStore()
import { useAuthStore } from '@/stores/auth-store'
import { useRoomStore } from '@/stores/room-store'
import { saveWithOverConfirm } from '@/utils/booking-over-confirm'
import { bookingCodePlaceholder } from '@/utils/booking-prefix'
import { readScreenCache, writeScreenCache, dropScreenCacheOnChanges } from '@/utils/screen-cache'
const authStore = useAuthStore()
const roomStore = useRoomStore()
// Task 608: nhớ danh mục và danh sách đăng ký để mở lại màn không phải chờ; ai lưu gì thì bỏ bản nhớ.
const DROPDOWNS_CACHE = 'registration:dropdowns'
const BOOKINGS_CACHE = 'registration:bookings'
dropScreenCacheOnChanges('registration:', http, echo)

let pmsBc = null
function getPmsBroadcastChannel() {
  if (typeof BroadcastChannel === 'undefined') return null
  if (!pmsBc) {
    pmsBc = new BroadcastChannel('pms-room-updates')
  }
  return pmsBc
}

function notifyRoomUpdates(bookingId = null) {
  roomStore.fetchRooms({ silent: true })
  roomStore.fetchStats()
  const bId = bookingId || activeTab.value?.dbId || activeTab.value?.id
  const payload = { type: 'booking-updated', bookingId: bId, timestamp: Date.now() }
  try {
    const bc = getPmsBroadcastChannel()
    if (bc) {
      bc.postMessage(payload)
      bc.postMessage('rooms-updated')
    }
    if (typeof BroadcastChannel !== 'undefined') {
      const bc2 = new BroadcastChannel('pms-channel')
      bc2.postMessage(payload)
      bc2.postMessage('rooms-updated')
      bc2.close()
    }
  } catch (err) {
    console.warn('notifyRoomUpdates broadcast error:', err)
  }
  window.dispatchEvent(new CustomEvent('booking-updated', { detail: payload }))
}

// ==================== CONFIG & SYSTEM ====================
function formatLocalYYYYMMDD(dVal) {
  if (!dVal) return ''
  const d = new Date(dVal)
  if (isNaN(d.getTime())) return ''
  const year = d.getFullYear()
  const month = String(d.getMonth() + 1).padStart(2, '0')
  const day = String(d.getDate()).padStart(2, '0')
  return `${year}-${month}-${day}`
}

const systemDate = ref(authStore.systemDate || localStorage.getItem('pms_system_date') || formatLocalYYYYMMDD(new Date()))
const hotelSettings = ref({})
// Giờ nhận/trả phòng tiêu chuẩn lấy từ cấu hình khách sạn (init-dropdowns trả kèm hotel_configs).
watch(hotelSettings, settings => applyStandardStayTimes(settings || {}), { immediate: true, flush: 'sync' })
const isSyncRoomDateEnabled = computed(() => {
  const val = hotelSettings.value?.SyncRoomDateByBookingDate ?? hotelSettings.value?.sync_room_date_by_booking_date
  return Number(val) === 1
})
const allowInputOverAV = computed(() => {
  const val = hotelSettings.value?.AllowInputOverAV ?? hotelSettings.value?.allow_input_over_av
  return String(val ?? '0') === '1'
})
const isWaitingBooking = computed(() => {
  const regId = modalForm.value?.registrationStatusId
  if (!regId) return false
  const st = registrationStatuses.value.find(rs => Number(rs.booking_status_id) === Number(regId) || Number(rs.id) === Number(regId))
  return st ? (st.is_availability === false || Number(st.is_availability) === 0) : false
})
// Dòng 540: đăng ký có tình trạng không giữ phòng (is_availability = 0) thì khóa cột Số phòng khi sửa.
const isActiveTabWithoutAvailability = computed(() =>
  isRegistrationStatusWithoutAvailability(registrationStatuses.value, activeTab.value?.registrationStatusId)
)
const currenciesList = ref([])
const activeCurrency = computed(() => {
  return currenciesList.value.find(c => c.is_main) || { code: 'VND', decimals_to_round: 0 }
})

// ==================== DROPDOWN DATA (từ API) ====================
const markets = ref([])
const customerSources = ref([])
const bookers = ref([])
const companies = ref([])
const paymentMethods = ref([])
const registrationStatuses = ref([])
const users = ref([])
const roomClasses = ref([])
const roomForms = ref([])
const roomRateCodes = ref([])
const servicePackages = ref([])
const activeRoomRateCodes = computed(() => {
  return (roomRateCodes.value || []).filter(rc => !rc.Disable)
})
const hotelServicesList = ref([])
const getHotelService = (code) => hotelServicesList.value.find(service => String(service.code).toUpperCase() === String(code).toUpperCase())
const getHotelServiceCode = (code) => getHotelService(code)?.code || code
const getHotelServiceName = (code, fallback = '') => getHotelService(code)?.name || fallback
// Booking_BFChildSetServiceId: detail mode = booking_child_breakfast_details is
// the projected source; service mode = booking_room_services takes priority.
const childBreakfastConfig = ref({ service_code: 'BD', service_name: '', detail_mode: true })
const childBreakfastCode = computed(() => normalizeChildBreakfastConfig(childBreakfastConfig.value).serviceCode)
const childBreakfastServiceName = () => childBreakfastConfig.value?.service_name
  || getHotelServiceName(childBreakfastCode.value, 'Phụ thu ăn sáng trẻ em')
const selectedServiceFilter = ref('all')
const diagnosticErrors = ref([])
const bookingCapabilities = ref({})

// ==================== TAB MANAGEMENT ====================
const tabs = ref([])
const activeTabId = ref(null)
const isLoadingBookings = ref(false)
const isLoading = ref(true)

// --- Persistent closed tabs (localStorage) ---
const CLOSED_TABS_KEY = 'pms_closed_tabs'
function getClosedTabIds() {
  try { return JSON.parse(localStorage.getItem(CLOSED_TABS_KEY) || '[]') } catch { return [] }
}
function addClosedTabId(dbId) {
  if (!dbId) return
  const ids = getClosedTabIds()
  if (!ids.includes(String(dbId))) {
    ids.push(String(dbId))
    localStorage.setItem(CLOSED_TABS_KEY, JSON.stringify(ids))
  }
}
function removeClosedTabId(dbId) {
  if (!dbId) return
  const ids = getClosedTabIds().filter(id => id !== String(dbId))
  localStorage.setItem(CLOSED_TABS_KEY, JSON.stringify(ids))
}

const LAST_ACTIVE_BOOKING_KEY = 'pms_last_active_booking_id'
function getLastActiveBookingId() {
  return sessionStorage.getItem(LAST_ACTIVE_BOOKING_KEY)
}
function setLastActiveBookingId(id) {
  if (id) {
    sessionStorage.setItem(LAST_ACTIVE_BOOKING_KEY, String(id))
  } else {
    sessionStorage.removeItem(LAST_ACTIVE_BOOKING_KEY)
  }
}

// ==================== MODAL STATES ====================
const isModalOpen = ref(false)
const isEditModal = ref(false)
const isSavingModal = ref(false)
const modalSubTab = ref('info')
const isQuickUpdateModalOpen = ref(false)
const isBookingNotificationsModalOpen = ref(false)
const activeBookingNotifications = ref([])
const isActiveBookingNotificationsOpen = ref(false)
let activeBookingNotificationsTimers = []

// ==================== DRAGGABLE MODAL POSITION ====================
const modalPos = ref({ x: 0, y: 0 })
const isDraggingModal = ref(false)
let dragStart = { x: 0, y: 0 }
let rafId = null

function startDragModal(e) {
  const ignoreTags = ['BUTTON', 'INPUT', 'SELECT', 'TEXTAREA', 'A', 'LABEL']
  if (ignoreTags.includes(e.target.tagName) || e.target.closest('button, input, select, textarea, a, label')) return
  
  isDraggingModal.value = true
  dragStart.x = e.clientX - modalPos.value.x
  dragStart.y = e.clientY - modalPos.value.y
  
  document.addEventListener('mousemove', dragModal)
  document.addEventListener('mouseup', stopDragModal)
}

function dragModal(e) {
  if (!isDraggingModal.value) return
  if (rafId) return
  
  rafId = requestAnimationFrame(() => {
    modalPos.value.x = e.clientX - dragStart.x
    modalPos.value.y = e.clientY - dragStart.y
    rafId = null
  })
}

function stopDragModal() {
  isDraggingModal.value = false
  if (rafId) {
    cancelAnimationFrame(rafId)
    rafId = null
  }
  document.removeEventListener('mousemove', dragModal)
  document.removeEventListener('mouseup', stopDragModal)
}

// Dòng 493: nút "Lịch sử booking" chuyển sang màn hình Lịch sử thao tác, lọc theo đăng ký đang xem.
function openBookingHistory() {
  const location = buildBookingHistoryLocation(route.path, modalForm.value?.dbId)
  if (!location) {
    uiStore.showToast('Vui lòng lưu đăng ký trước khi xem lịch sử booking.', 'warning')
    return
  }
  closeModal()
  router.push(location)
}

function closeModal() {
  isModalOpen.value = false
  // Closing or cancelling discards unsaved add-room drafts. Successful saves
  // also call this after the server refetch.
  roomAddDraft.value = []
}

// ==================== UI STATES ====================
const showChucNangMenu = ref(false)
function handleBlurChucNang() {
  setTimeout(() => {
    showChucNangMenu.value = false
  }, 200)
}
const selectedRoomAction = ref('0')

// ==================== REDESIGN GLOBAL SEARCH & DOCK ====================
const isGlobalSearchOpen = ref(false)
const globalSearchQuery = ref('')
const globalSearchBtnRef = ref(null)
const globalSearchModalPosition = ref({ top: 120, right: 16 })
const isSubListOpen = ref(false)
const isPrintPrice = ref(true)

// ==================== PRINTING STATE & ACTIONS (Row 346, 347, 348) ====================
const isInvoiceSubListOpen = ref(false)
const isTopPrintMenuOpen = ref(false)
const isPrintPreviewModalOpen = ref(false)
const isPrintServiceSelectModalOpen = ref(false)
const printPreviewModalType = ref('confirmation_vn')
const printPreviewModalShowPrice = ref(true)
const printBookingModalData = ref(null)
const selectedPrintServices = ref([])
const selectedPrintRooms = ref([])

async function loadBookingPrintData(targetRooms = null) {
  const tab = activeTab.value
  if (!tab || !tab.dbId) {
    uiStore.showToast('Vui lòng chọn hoặc lưu thông tin đăng ký trước khi in!', 'warning')
    return null
  }
  try {
    const params = {}
    if (targetRooms && targetRooms.length > 0) {
      params.room_ids = targetRooms.map(r => r.id || r.bookingRoomId).filter(Boolean).join(',')
    }
    const res = await http.get(`/bookings/${tab.dbId}/print-data`, { params })
    if (res.data?.success) {
      printBookingModalData.value = res.data.data
      return res.data.data
    } else {
      uiStore.showToast(res.data?.message || 'Không thể tải dữ liệu in!', 'error')
      return null
    }
  } catch (err) {
    console.error('Error loading print data:', err)
    uiStore.showToast('Lỗi khi tải dữ liệu mẫu in từ hệ thống!', 'error')
    return null
  }
}

async function openBookingConfirmationPrint(lang = 'vn', showPrice = true) {
  isTopPrintMenuOpen.value = false
  const data = await loadBookingPrintData()
  if (!data) return
  printPreviewModalType.value = lang === 'eng' ? 'confirmation_eng' : 'confirmation_vn'
  printPreviewModalShowPrice.value = showPrice
  selectedPrintServices.value = data.services || []
  selectedPrintRooms.value = data.rooms || []
  isPrintPreviewModalOpen.value = true
}

async function openBookingConfirmationCustomServices(lang = 'vn', showPrice = true) {
  isTopPrintMenuOpen.value = false
  const data = await loadBookingPrintData()
  if (!data) return
  printPreviewModalType.value = lang === 'eng' ? 'confirmation_eng' : 'confirmation_vn'
  printPreviewModalShowPrice.value = showPrice
  selectedPrintServices.value = data.services || []
  selectedPrintRooms.value = data.rooms || []
  isPrintServiceSelectModalOpen.value = true
}

async function openRegistrationCardPrint(showPrice = true) {
  isSubListOpen.value = false
  const tab = activeTab.value
  const selected = tab?.rooms?.filter(r => selectedRows.value.includes(r.id)) || []
  const data = await loadBookingPrintData(selected.length > 0 ? selected : null)
  if (!data) return
  printPreviewModalType.value = 'registration_card'
  printPreviewModalShowPrice.value = showPrice
  selectedPrintServices.value = data.services || []
  selectedPrintRooms.value = selected.length > 0 ? selected : data.rooms
  isPrintPreviewModalOpen.value = true
}

function openBreakfastVoucherPrint() {
  const tab = activeTab.value
  if (!tab?.dbId) {
    uiStore.showToast('Vui lòng lưu thông tin đăng ký trước khi in phiếu ăn sáng!', 'warning')
    return
  }

  const selected = (tab.rooms || []).filter(room => selectedRows.value.includes(room.id))
  if (selected.length !== 1) {
    uiStore.showToast('Vui lòng chọn đúng 1 phòng để in phiếu ăn sáng!', 'warning')
    return
  }

  const room = selected[0]
  if (!room.roomNumber) {
    uiStore.showToast('Vui lòng gán số phòng trước khi in phiếu ăn sáng!', 'warning')
    return
  }

  const fromDate = parseApiDate(room.checkIn || tab.checkIn)
  const toDate = parseApiDate(room.checkOut || tab.checkOut)
  if (!fromDate || !toDate) {
    uiStore.showToast('Không xác định được thời gian lưu trú để in phiếu ăn sáng!', 'warning')
    return
  }

  const printRoute = router.resolve({
    path: '/frontdesk',
    query: {
      tab: 'print-breakfast',
      roomNumber: room.roomNumber,
      data: room.bookingRoomId || room.id || tab.dbId,
      fromDate,
      toDate,
    },
  })
  window.open(printRoute.href, '_blank', 'noopener,noreferrer')
}

async function openProformaInvoicePrint(mode = 'all') {
  isInvoiceSubListOpen.value = false
  const tab = activeTab.value
  const selected = tab?.rooms?.filter(r => selectedRows.value.includes(r.id)) || []
  const data = await loadBookingPrintData(selected.length > 0 ? selected : null)
  if (!data) return

  printPreviewModalType.value = 'proforma_invoice'
  // Dòng 349: hóa đơn tạm luôn hiện tiền, không thừa hưởng lựa chọn Hiện/Không hiện giá của phiếu đăng ký khách
  printPreviewModalShowPrice.value = true
  selectedPrintRooms.value = selected.length > 0 ? selected : data.rooms

  if (mode === 'all') {
    selectedPrintServices.value = data.services || []
    isPrintPreviewModalOpen.value = true
  } else if (mode === 'room') {
    selectedPrintServices.value = (data.services || []).filter(s => s.is_room)
    isPrintPreviewModalOpen.value = true
  } else if (mode === 'service') {
    selectedPrintServices.value = (data.services || []).filter(s => !s.is_room)
    isPrintPreviewModalOpen.value = true
  } else if (mode === 'select') {
    selectedPrintServices.value = data.services || []
    isPrintServiceSelectModalOpen.value = true
  }
}

function handleConfirmSelectedPrintServices(selectedServices) {
  selectedPrintServices.value = selectedServices
  isPrintServiceSelectModalOpen.value = false
  isPrintPreviewModalOpen.value = true
}

const tableWrapRef = ref(null)
const footerScrollRef = ref(null)

function handleTableScroll() {
  if (tableWrapRef.value && footerScrollRef.value) {
    footerScrollRef.value.scrollLeft = tableWrapRef.value.scrollLeft
  }
}

function handleGlobalSearchResultClick(booking) {
  // Khi mở lại booking, xóa khỏi danh sách tab đã đóng để F5 hiện lại
  removeClosedTabId(booking.id)
  replaceBookingTab(booking)
}

function openGlobalSearch() {
  isGlobalSearchOpen.value = true
  nextTick(() => {
    const anchor = globalSearchBtnRef.value
    if (!anchor) return
    const rect = anchor.getBoundingClientRect()
    globalSearchModalPosition.value = {
      top: Math.round(rect.bottom + 8),
      right: 6
    }
  })
}

async function openGlobalSearchFromQuery() {
  if (route.query.openBookingSearch !== 'true') return

  await nextTick()
  openGlobalSearch()

  const { openBookingSearch, ...query } = route.query
  await router.replace({ query })
}

function getColWidthPx(col) {
  if (!col || !col.width) return 'auto'
  const match = col.width.match(/w-\[(\d+)px\]/)
  return match ? `${match[1]}px` : 'auto'
}

// ==================== MODAL FORM ====================
const emptyForm = () => ({
  dbId: null,
  bookingCode: '',
  bookingName: '',
  color: hotelSettings.value?.ColorDefaultBookingRoomMap || '#97D5FF',
  checkIn: systemDate.value || new Date().toISOString().split('T')[0],
  checkOut: '',
  nights: 1,
  registrationStatusId: null,
  confirmDate: systemDate.value || parseApiDate(new Date()),
  expiredDate: '',
  companyId: null,
  paymentMethodId: null,
  paymentValue: 0,
  externalBookingCode: '',
  salesPerson: '',
  isGit: true,
  isMasterRoomRate: true,
  servicePackageId: null,
  hasVat: false,
  marketId: null,
  customerSourceId: null,
  bookerId: null,
  contactName: '',
  contactEmail: '',
  contactPhone: '',
  note: '',
  specialRequests: '',
  shuttleInfo: [],
  roomAllocations: [],
  deposits: [],
  createdBy: '',
  createdAt: '',
})

const modalForm = ref(emptyForm())
// The "Lấy phòng" tab is an append-only draft. It is deliberately separate
// from modalForm.rooms and the active booking tab so editing this form cannot
// mutate persisted room details before the add-only save succeeds.
const roomAddDraft = ref([])
const isColorChanged = ref(false)
const isColorPickerOpen = ref(false)
const initialModalSnapshot = ref('')
const initialBookingSnapshot = ref('')
const initialRoomsSnapshot = ref('')

// A rate-code request can finish after a newer selection. Keep the latest
// choice authoritative so an old response cannot overwrite the quantity or
// pricing state that the user just selected.
const rateCodeRequestVersions = new WeakMap()
let roomRateCodesRefreshVersion = 0

function nextRateCodeRequestVersion(target) {
  const version = (rateCodeRequestVersions.get(target) || 0) + 1
  rateCodeRequestVersions.set(target, version)
  return version
}

function isLatestRateCodeRequest(target, version, selectedValue) {
  return rateCodeRequestVersions.get(target) === version
    && String(target?.rateCode || '').trim() === String(selectedValue || '').trim()
}

function getModalBookingSnapshot() {
  if (!modalForm.value) return ''
  return JSON.stringify({
    bookingName: modalForm.value.bookingName || '',
    color: modalForm.value.color || '',
    checkIn: modalForm.value.checkIn || '',
    checkOut: modalForm.value.checkOut || '',
    nights: Number(modalForm.value.nights) >= 0 ? Number(modalForm.value.nights) : 0,
    registrationStatusId: modalForm.value.registrationStatusId,
    confirmDate: modalForm.value.confirmDate || '',
    companyId: modalForm.value.companyId,
    paymentMethodId: modalForm.value.paymentMethodId,
    externalBookingCode: modalForm.value.externalBookingCode || '',
    salesPerson: modalForm.value.salesPerson || '',
    marketId: modalForm.value.marketId,
    customerSourceId: modalForm.value.customerSourceId,
    bookerId: modalForm.value.bookerId,
    contactName: modalForm.value.contactName || '',
    contactEmail: modalForm.value.contactEmail || '',
    contactPhone: modalForm.value.contactPhone || '',
    note: modalForm.value.note || '',
    specialRequests: modalForm.value.specialRequests || '',
    isMasterRoomRate: modalForm.value.isMasterRoomRate,
    servicePackageId: modalForm.value.servicePackageId || null,
    shuttleInfo: modalForm.value.shuttleInfo || [],
  })
}

function getModalRoomsSnapshot() {
  return JSON.stringify((roomAddDraft.value || []).map(a => ({
    roomClassId: a.roomClassId,
    quantity: a.quantity,
    price: a.price,
    rateCode: a.rateCode,
    adults: a.adults,
    children: a.children,
    babies: a.babies,
    breakfastIncluded: a.breakfastIncluded,
    upgradeClassId: a.upgradeClassId,
    rooms: (a.rooms || []).map(r => ({
      roomClassId: r.roomClassId,
      roomNumber: r.roomNumber,
      price: r.price,
      rateCode: r.rateCode,
      arrivalDate: r.arrivalDate,
      departureDate: r.departureDate,
      adults: r.adults,
      children: r.children,
      babies: r.babies,
      breakfast: r.breakfast,
    })),
  })))
}

function getModalFormSnapshot() {
  if (!modalForm.value) return ''
  return JSON.stringify({
    booking: getModalBookingSnapshot(),
    rooms: getModalRoomsSnapshot(),
  })
}

const isModalFormDirty = computed(() => {
  if (!modalForm.value || !modalForm.value.dbId) return true
  return getModalFormSnapshot() !== initialModalSnapshot.value
})

const isBookingInfoDirty = computed(() => {
  if (!modalForm.value || !modalForm.value.dbId) return true
  return getModalBookingSnapshot() !== initialBookingSnapshot.value
})

const hasRoomsToAdd = computed(() => {
  if (!roomAddDraft.value || !roomAddDraft.value.length) return false
  return roomAddDraft.value.reduce((sum, a) => sum + (Number(a.quantity) || 0), 0) > 0
})

const bkColorList = [
  { hex: '#C00000', order: 1 },
  { hex: '#FF0000', order: 2 },
  { hex: '#FFC000', order: 3 },
  { hex: '#FFFF00', order: 4 },
  { hex: '#92D050', order: 5 },
  { hex: '#00B050', order: 6 },
  { hex: '#00B0F0', order: 7 },
  { hex: '#0070C0', order: 8 },
  { hex: '#002060', order: 9 },
  { hex: '#6A5ACD', order: 10 },
  { hex: '#800000', order: 11 },
  { hex: '#DC143C', order: 13 },
  { hex: '#CD5C5C', order: 14 },
  { hex: '#D2691E', order: 16 },
  { hex: '#FF4500', order: 17 },
  { hex: '#FF6347', order: 18 },
  { hex: '#FFA500', order: 19 },
  { hex: '#FFD700', order: 20 },
  { hex: '#FFDEAD', order: 21 },
  { hex: '#F0E68C', order: 23 },
  { hex: '#00FF00', order: 24 },
  { hex: '#00FF7F', order: 25 },
  { hex: '#228B22', order: 26 },
  { hex: '#008B8B', order: 27 },
  { hex: '#008080', order: 28 },
  { hex: '#00CED1', order: 29 },
  { hex: '#48D1CC', order: 30 },
  { hex: '#7FFFD4', order: 31 },
  { hex: '#00FFFF', order: 32 },
  { hex: '#97D5FF', order: 33 },
  { hex: '#0000FF', order: 35 },
  { hex: '#800080', order: 38 },
  { hex: '#FF1493', order: 39 },
  { hex: '#FF69B4', order: 40 },
  { hex: '#808080', order: 41 },
  { hex: '#D3D3D3', order: 42 },
]

const currentColorRgb = computed(() => {
  const hex = (modalForm.value?.color || '#97D5FF').replace('#', '')
  let clean = hex
  if (clean.length === 3) clean = clean.split('').map(c => c + c).join('')
  const num = parseInt(clean, 16) || 0
  return {
    r: (num >> 16) & 255,
    g: (num >> 8) & 255,
    b: num & 255
  }
})

function selectBkColor(hex) {
  modalForm.value.color = hex
  isColorChanged.value = true
  isColorPickerOpen.value = false
}

const topbarThemeBg = computed(() => {
  return authStore.themeColor || 'var(--pms-custom-theme, #006bdb)'
})

const isTopBarThemeDark = computed(() => {
  const bg = authStore.themeColor
  if (!bg) return true
  if (bg.includes('linear-gradient')) return true
  if (bg.startsWith('#')) {
    const hex = bg.substring(1)
    const rgb = parseInt(hex.length === 3 ? hex.split('').map(c => c + c).join('') : hex, 16)
    if (isNaN(rgb)) return true
    const r = (rgb >> 16) & 0xff
    const g = (rgb >> 8) & 0xff
    const b = (rgb >> 0) & 0xff
    const brightness = (r * 299 + g * 587 + b * 114) / 1000
    return brightness < 185
  }
  return true
})

const activeDepositsList = computed(() => {
  if (!modalForm.value || !modalForm.value.deposits) return []
  return modalForm.value.deposits.filter(d =>
    Number(d.edit_flag ?? 0) === 0
      && !d.deleted_at
      && String(d.pack2 || '').toUpperCase() === 'DPR'
      && String(d.pack4 || '').toUpperCase() !== 'PY'
  )
})

const hasActiveDeposits = computed(() => {
  return activeDepositsList.value.length > 0 && modalForm.value.paymentValue > 0
})

const activeDepositRows = computed(() => {
  return [...activeDepositsList.value].sort((a, b) => {
    const dateKey = value => {
      const raw = String(value || '')
      return raw.includes('/') ? raw.split('/').reverse().join('-') : raw
    }
    const dateCompare = dateKey(a.date).localeCompare(dateKey(b.date))
    return dateCompare || Number(a.id || 0) - Number(b.id || 0)
  })
})

const activeDepositTotal = computed(() => {
  return activeDepositRows.value.reduce((sum, deposit) => sum + Number(deposit.amount || 0), 0)
})

const firstDepositDate = computed(() => {
  if (activeDepositsList.value.length > 0) {
    return activeDepositsList.value[0].date
  }
  return ''
})

const firstDepositNote = computed(() => {
  if (activeDepositsList.value.length > 0) {
    return activeDepositsList.value[0].note || 'Ghi nhận cọc'
  }
  return 'Ghi nhận cọc'
})

const firstDepositMethodName = computed(() => {
  if (activeDepositsList.value.length > 0) {
    const pmId = activeDepositsList.value[0].paymentMethodId
    const pm = paymentMethods.value.find(x => x.id === pmId)
    return pm ? pm.name : 'Đặt cọc'
  }
  return ''
})

// ==================== NHÂN BẢN BOOKING MODAL ====================
const isCopyModalOpen = ref(false)
const copyModalArrivalDate = ref('')
const copyModalDepartureDate = ref('')

// ==================== UPGRADE ROOM MODAL ====================
const isUpgradeModalOpen = ref(false)

// ==================== GUEST INFO MODAL ====================
const isGuestInfoModalOpen = ref(false)

function openGuestInfoModal() {
  const tab = activeTab.value
  if (!tab || !tab.dbId) {
    uiStore.showToast('Vui lòng lưu thông tin đăng ký trước khi xem thông tin khách!', 'warning')
    return
  }
  isGuestInfoModalOpen.value = true
}

// ==================== CHILD BREAKFAST MODAL STATE ====================
const isChildBreakfastModalOpen = ref(false)
const selectedRoomForBreakfast = ref(null)

function openChildBreakfastModal(room) {
  const tab = activeTab.value
  if (!tab || !tab.dbId) {
    uiStore.showToast('Vui lòng lưu thông tin đăng ký trước khi xem chi tiết ăn sáng!', 'warning')
    return
  }
  selectedRoomForBreakfast.value = room
  isChildBreakfastModalOpen.value = true
}

async function onChildBreakfastSaved() {
  await loadBookings()
}

// ==================== DEPOSIT MODAL STATE & ACTIONS ====================
const isDepositModalOpen = ref(false)

function parseApiDate(dateStr) {
  if (!dateStr) return ''
  const s = String(dateStr).trim()
  if (/^\d{4}-\d{2}-\d{2}$/.test(s)) return s
  if (s.includes('T') || s.endsWith('Z') || /[+-]\d{2}:\d{2}$/.test(s)) {
    const d = new Date(s)
    if (!isNaN(d.getTime())) {
      const year = d.getFullYear()
      const month = String(d.getMonth() + 1).padStart(2, '0')
      const day = String(d.getDate()).padStart(2, '0')
      return `${year}-${month}-${day}`
    }
  }
  return s.substring(0, 10)
}

function openDepositModal() {
  if (!modalForm.value.dbId) {
    uiStore.showToast('Vui lòng lưu phiếu đăng ký trước khi đặt cọc!', 'warning')
    return
  }
  isDepositModalOpen.value = true
}

const depositModalRooms = computed(() => {
  if (Array.isArray(modalForm.value?.rooms) && modalForm.value.rooms.length > 0) {
    return modalForm.value.rooms
  }
  if (Array.isArray(activeTab.value?.rooms) && activeTab.value.rooms.length > 0) {
    return activeTab.value.rooms
  }
  return []
})

async function openDepositFromQuery() {
  if (route.query.action !== 'deposit' || !activeTab.value) return

  await nextTick()
  await openEditModal()
  await nextTick()
  openDepositModal()

  const { action, ...query } = route.query
  await router.replace({ query })
}

async function openNotificationFromQuery() {
  if (route.query.notification !== 'true' || !activeTab.value?.dbId) return
  isBookingNotificationsModalOpen.value = true
  const { notification, ...query } = route.query
  await router.replace({ query })
}

// ==================== TABLE UI STATES ====================
const isEditing = ref(false)
const searchQuery = ref('')
const selectedRows = ref([])
const collapsedSections = ref({
  registrationStatus: false,
  superiorTriple: false,
  deluxeDouble: false
})

const defaultColumns = {
  roomType: true,
  dates: true,
  occupancy: false, // Chiếm dụng
  availability: true, // Phòng trống
  quantity: true, // Số lượng
  price: true, // Giá phòng
  rateCode: true, // Mã giá phòng/Gói
  discount: true, // Tăng/Giảm giá
  upgrade: true, // Nâng hạng phòng
  adults: true, // Người lớn
  babies: true, // Em bé
  children: true, // Trẻ em
  childBreakfastRate: true, // Giá ăn sáng trẻ em
  breakfast: true, // Ăn sáng
}

const ROOMS_COLUMN_META = {
  roomType: { key: 'roomType', label: 'Loại/Dạng', minWidth: '70px', align: 'center', thClass: 'w-[5%]' },
  dates: { key: 'dates', label: 'Ngày Đến ~ Ngày Đi', minWidth: '290px', align: 'center', thClass: 'min-w-[290px] w-[20%]' },
  occupancy: { key: 'occupancy', label: 'Chiếm Dụng', minWidth: '55px', align: 'center', thClass: 'w-[4%]' },
  availability: { key: 'availability', label: 'Trống', minWidth: '50px', align: 'center', thClass: 'w-[4%]' },
  quantity: { key: 'quantity', label: 'Số Lượng', minWidth: '55px', align: 'center', thClass: 'w-[5%] bg-slate-100/50' },
  price: { key: 'price', label: 'Giá Phòng', minWidth: '100px', align: 'center', thClass: 'w-[9%]' },
  rateCode: { key: 'rateCode', label: 'Mã Giá Phòng', minWidth: '130px', align: 'center', thClass: 'w-[11%]' },
  discount: { key: 'discount', label: 'Tăng/Giảm', minWidth: '95px', align: 'center', thClass: 'w-[8%]' },
  upgrade: { key: 'upgrade', label: 'Nâng Hạng', minWidth: '90px', align: 'center', thClass: 'w-[8%]' },
  adults: { key: 'adults', label: 'Người Lớn', minWidth: '50px', align: 'center', thClass: 'w-[4%]' },
  babies: { key: 'babies', label: 'Em Bé', minWidth: '50px', align: 'center', thClass: 'w-[4%]' },
  children: { key: 'children', label: 'Trẻ Em', minWidth: '50px', align: 'center', thClass: 'w-[4%]' },
  childBreakfastRate: { key: 'childBreakfastRate', label: 'Giá Ăn Sáng Trẻ Em', minWidth: '110px', align: 'center', thClass: 'w-[9%]' },
  breakfast: { key: 'breakfast', label: 'Ăn Sáng', minWidth: '45px', align: 'center', thClass: 'w-[3%]' }
}

const defaultRoomsColumnOrder = [
  'roomType',
  'dates',
  'occupancy',
  'availability',
  'quantity',
  'price',
  'rateCode',
  'discount',
  'upgrade',
  'adults',
  'babies',
  'children',
  'childBreakfastRate',
  'breakfast'
]

const visibleColumns = ref({ ...defaultColumns })
const roomsColumnOrder = ref([...defaultRoomsColumnOrder])

// Khởi tạo thứ tự và hiển thị cột từ authStore hoặc localStorage
const getSavedColumnOrder = () => {
  const uid = authStore.user?.id || 'default'
  const saved = authStore.settings?.column_order?.create_registration_rooms
    || JSON.parse(localStorage.getItem(`pms_col_order_rooms_${uid}`) || 'null')
  if (Array.isArray(saved) && saved.length > 0) {
    const valid = saved.filter(k => defaultRoomsColumnOrder.includes(k))
    const missing = defaultRoomsColumnOrder.filter(k => !valid.includes(k))
    return [...valid, ...missing]
  }
  return [...defaultRoomsColumnOrder]
}

const getSavedVisibleColumns = () => {
  const uid = authStore.user?.id || 'default'
  const saved = authStore.settings?.visible_columns?.create_registration
    || JSON.parse(localStorage.getItem(`pms_vis_cols_rooms_${uid}`) || 'null')
  if (saved && typeof saved === 'object') {
    return { ...defaultColumns, ...saved }
  }
  return { ...defaultColumns }
}

visibleColumns.value = getSavedVisibleColumns()
roomsColumnOrder.value = getSavedColumnOrder()

let saveColumnsTimer = null
let isSyncingFromStore = false
let isSavingToStore = false

// Hàm lưu đồng bộ cả thứ tự và hiển thị cột vào backend và localStorage
function saveRoomsColumnSettings() {
  const uid = authStore.user?.id || 'default'
  try {
    localStorage.setItem(`pms_col_order_rooms_${uid}`, JSON.stringify(roomsColumnOrder.value))
    localStorage.setItem(`pms_vis_cols_rooms_${uid}`, JSON.stringify(visibleColumns.value))
  } catch (_) {}

  if (saveColumnsTimer) clearTimeout(saveColumnsTimer)
  saveColumnsTimer = setTimeout(async () => {
    try {
      isSavingToStore = true
      await authStore.updateUserSettings({
        visible_columns: {
          create_registration: JSON.parse(JSON.stringify(visibleColumns.value))
        },
        column_order: {
          create_registration_rooms: JSON.parse(JSON.stringify(roomsColumnOrder.value))
        }
      })
    } catch (e) {
      console.error('Lỗi khi lưu cấu hình hiển thị cột:', e)
    } finally {
      nextTick(() => {
        isSavingToStore = false
      })
    }
  }, 500)
}

function moveRoomsColumn(index, direction) {
  const targetIndex = index + direction
  if (targetIndex < 0 || targetIndex >= roomsColumnOrder.value.length) return
  const item = roomsColumnOrder.value[index]
  roomsColumnOrder.value.splice(index, 1)
  roomsColumnOrder.value.splice(targetIndex, 0, item)
  saveRoomsColumnSettings()
}

function resetRoomsColumns() {
  roomsColumnOrder.value = [...defaultRoomsColumnOrder]
  visibleColumns.value = { ...defaultColumns }
  saveRoomsColumnSettings()
}

// Đồng bộ từ store khi dữ liệu user settings được tải lần đầu từ API /me (nếu chưa có khi mount)
watch(() => [authStore.settings?.visible_columns?.create_registration, authStore.settings?.column_order?.create_registration_rooms], ([newCols, newOrder]) => {
  if (isSavingToStore) return

  if (newCols) {
    const keys = Object.keys(defaultColumns)
    const isDifferent = keys.some(k => newCols[k] !== undefined && newCols[k] !== visibleColumns.value[k])
    if (isDifferent) {
      isSyncingFromStore = true
      visibleColumns.value = { ...defaultColumns, ...newCols }
      nextTick(() => {
        isSyncingFromStore = false
      })
    }
  }

  if (Array.isArray(newOrder) && newOrder.length > 0) {
    const valid = newOrder.filter(k => defaultRoomsColumnOrder.includes(k))
    const missing = defaultRoomsColumnOrder.filter(k => !valid.includes(k))
    const fullOrder = [...valid, ...missing]
    if (JSON.stringify(fullOrder) !== JSON.stringify(roomsColumnOrder.value)) {
      roomsColumnOrder.value = fullOrder
    }
  }
}, { deep: true })

// Lưu thiết lập khi người dùng chủ động tích chọn cột
watch(visibleColumns, () => {
  if (isSyncingFromStore) return
  saveRoomsColumnSettings()
}, { deep: true })
const showColumnSelector = ref(false)

const columns = ref([
  { key: 'type', label: 'Loại Phòng', visible: true, width: 'w-[160px]' },
  { key: 'shape', label: 'Dạng Phòng', visible: true, width: 'w-[105px]', center: true },
  { key: 'roomNumber', label: 'Số Phòng', visible: true, width: 'w-[80px]', center: true },
  { key: 'checkIn', label: 'Ngày Đến', visible: true, width: 'w-[115px]', center: true },
  { key: 'checkOut', label: 'Ngày Đi', visible: true, width: 'w-[115px]', center: true },
  { key: 'nights', label: 'Đêm', visible: true, width: 'w-[50px]', center: true },
  { key: 'price', label: 'Giá', visible: true, width: 'w-[95px]', right: true },
  { key: 'rateCode', label: 'Mã Giá Phòng', visible: true, width: 'auto' },
  { key: 'adjustment', label: 'Giảm/Tăng Giá', visible: true, width: 'w-[80px]', right: true },
  { key: 'guestName', label: 'Tên Khách', visible: true, width: 'auto' },
  { key: 'adults', label: 'N.Lớn', visible: true, width: 'w-[65px]', center: true },
  { key: 'babies', label: 'Em Bé', visible: true, width: 'w-[65px]', center: true },
  { key: 'children', label: 'Trẻ Em', visible: true, width: 'w-[65px]', center: true },
  { key: 'childBreakfast', label: 'Chi Tiết Ăn Sáng Trẻ', visible: true, width: 'w-[130px]', center: true },
  { key: 'breakfast', label: 'Ăn Sáng', visible: true, width: 'w-[75px]', center: true },
  { key: 'extraBed', label: 'Thêm Giường', visible: true, width: 'w-[90px]', center: true },
  { key: 'extraBedPrice', label: 'Giá Thêm Giường', visible: true, width: 'w-[115px]', right: true },
  { key: 'hourly', label: 'Ở Theo Giờ', visible: true, width: 'w-[85px]', center: true },
  { key: 'specialRequests', label: 'Yêu Cầu Đặc Biệt', visible: true, width: 'w-[125px]', center: true },
  { key: 'arrivalTime', label: 'Giờ Đến', visible: true, width: 'w-[90px]', center: true },
  { key: 'hoursOut', label: 'Giờ Đi', visible: true, width: 'w-[90px]', center: true },
  { key: 'isPreassigned', label: 'Đặt Trước', visible: false, width: 'w-[80px]', center: true },
  { key: 'initialRoomClass', label: 'LP Khởi Tạo', visible: true, width: 'w-[105px]' },
  { key: 'transferredFrom', label: 'Phòng Chuyển', visible: true, width: 'w-[100px]', center: true },
  { key: 'allotmentCode', label: 'Mã ALM', visible: true, width: 'w-[100px]' },
  { key: 'roomCode', label: 'Mã Phòng', visible: true, width: 'w-[100px]' },
])

// Dòng 98 (FIX FE task 109): thứ tự + ẩn/hiện cột bảng "Chi tiết phòng booking" lưu theo user trên server
// (user-settings) nên không mất khi tải lại trang hay đăng nhập máy khác; localStorage chỉ là bản dự phòng.
const defaultBookingRoomColumns = columns.value.map(col => ({ ...col }))

function loadSavedBookingRoomColumns() {
  const uid = authStore.user?.id || 'default'
  let localOrder = null
  let localVisible = null
  try {
    localOrder = JSON.parse(localStorage.getItem(`pms_col_order_booking_rooms_${uid}`) || 'null')
    localVisible = JSON.parse(localStorage.getItem(`pms_vis_cols_booking_rooms_${uid}`) || 'null')
  } catch (_) {}
  return {
    order: authStore.settings?.column_order?.create_registration_detail || localOrder,
    visible: authStore.settings?.visible_columns?.create_registration_detail || localVisible,
  }
}

columns.value = (() => {
  const saved = loadSavedBookingRoomColumns()
  return applySavedRoomColumns(defaultBookingRoomColumns, saved.order, saved.visible)
})()

let saveBookingRoomColumnsTimer = null
let isApplyingBookingRoomColumns = false
let isSavingBookingRoomColumns = false

function saveBookingRoomColumns() {
  if (isApplyingBookingRoomColumns) return
  const { order, visible } = serializeRoomColumns(columns.value)
  const uid = authStore.user?.id || 'default'
  try {
    localStorage.setItem(`pms_col_order_booking_rooms_${uid}`, JSON.stringify(order))
    localStorage.setItem(`pms_vis_cols_booking_rooms_${uid}`, JSON.stringify(visible))
  } catch (_) {}

  if (saveBookingRoomColumnsTimer) clearTimeout(saveBookingRoomColumnsTimer)
  saveBookingRoomColumnsTimer = setTimeout(async () => {
    try {
      isSavingBookingRoomColumns = true
      await authStore.updateUserSettings({
        column_order: { create_registration_detail: order },
        visible_columns: { create_registration_detail: visible },
      })
    } catch (e) {
      console.error('Lỗi khi lưu cấu hình cột chi tiết phòng booking:', e)
    } finally {
      nextTick(() => { isSavingBookingRoomColumns = false })
    }
  }, 500)
}

// Kéo thả đổi thứ tự (handleDrop) và tích ẩn/hiện (v-model col.visible) đều đổi `columns` nên chỉ cần theo dõi ở đây.
watch(columns, saveBookingRoomColumns, { deep: true })

// Cài đặt user được tải muộn (sau khi trang đã mount) hoặc đổi từ máy khác: áp lại nếu khác bảng hiện tại.
watch(
  () => [authStore.settings?.column_order?.create_registration_detail, authStore.settings?.visible_columns?.create_registration_detail],
  ([order, visible]) => {
    if (isSavingBookingRoomColumns || !order) return
    const next = applySavedRoomColumns(defaultBookingRoomColumns, order, visible)
    if (JSON.stringify(serializeRoomColumns(next)) === JSON.stringify(serializeRoomColumns(columns.value))) return
    isApplyingBookingRoomColumns = true
    columns.value = next
    nextTick(() => { isApplyingBookingRoomColumns = false })
  },
  { deep: true },
)

const tableWidth = computed(() => {
  let total = 35 + 50 + 45 + 120 // base columns: toggle (35), checkbox (50), STT (45), Tổng cộng (120)
  columns.value.forEach(col => {
    if (col.visible) {
      if (col.width && col.width.startsWith('w-[')) {
        const match = col.width.match(/w-\[(\d+)px\]/)
        total += match ? Number(match[1]) : 100
      } else {
        // Fallback widths for auto-growing columns
        if (col.key === 'roomNumber') total += 110
        else if (col.key === 'rateCode') total += 180
        else if (col.key === 'guestName') total += 180
        else total += 100
      }
    }
  })
  return `${total}px`
})

const time24hOptions = [
  '00:00', '00:30', '01:00', '01:30', '02:00', '02:30', '03:00', '03:30',
  '04:00', '04:30', '05:00', '05:30', '06:00', '06:30', '07:00', '07:30',
  '08:00', '08:30', '09:00', '09:30', '10:00', '10:30', '11:00', '11:30',
  '12:00', '12:30', '13:00', '13:30', '14:00', '14:30', '15:00', '15:30',
  '16:00', '16:30', '17:00', '17:30', '18:00', '18:30', '19:00', '19:30',
  '20:00', '20:30', '21:00', '21:30', '22:00', '22:30', '23:00', '23:30', '23:59'
]

const showTableColumnSelector = ref(false)
const draggedColKey = ref(null)
const expandedRooms = ref([])

async function toggleRoomExpand(room) {
  const roomId = room.id
  const index = expandedRooms.value.indexOf(roomId)
  if (index === -1) {
    if (room.bookingRoomId) {
      try {
        const res = await fetchBookingRoomServices(room.bookingRoomId)
        const list = res.data?.data || []
        room.services = mergeRoomServices(room, list.map(s => ({
          ...s,
          service_date: cleanDateStr(s.service_date)
        })))
        room.serviceBills = mergeMoveHistoryBillReferences(
          room.serviceBills,
          res.data?.move_history_bills || [],
          room.checkIn,
          room.checkOut,
        )
      } catch (err) {
        console.error('Lỗi khi tải dịch vụ bổ sung:', err)
      }
    }
    expandedRooms.value.push(roomId)
  } else {
    expandedRooms.value.splice(index, 1)
  }
}

function cleanDateStr(rawDate) {
  if (!rawDate) return ''
  return parseApiDate(String(rawDate))
}

function isServiceRateEditable(serviceDate) {
  if (!serviceDate) return true
  const sysDate = systemDate.value ? parseApiDate(systemDate.value) : ''
  if (!sysDate) return true
  const cleanSvcDate = parseApiDate(serviceDate)
  return cleanSvcDate >= sysDate
}

function isServiceDisplayEditable(service) {
  if (service?.is_child_breakfast && service?.from_bill) return false
  return !isMoveHistoryBillReference(service) && isServiceRateEditable(service?.service_date)
}

// Dòng 533/535: mã giá theo ngày / không cho đổi giá thì khóa sửa giá từng đêm của tiền phòng.
function nightRateLockedByRateCode(room, svc) {
  if (!isRoomChargeService(svc) || isChildBreakfastService(svc)) return false
  const code = String(room?.rateCode || '').trim()
  if (!code || code === 'Vui lòng chọn giá phòng') return false
  const rateCode = roomRateCodes.value.find(rc => String(rc.Ma || '').trim() === code)
  return !rateCodeAllowsNightEdit(rateCode)
}

function isNightRateEditable(room, svc) {
  return isServiceDisplayEditable(svc) && !nightRateLockedByRateCode(room, svc)
}

function nightRateLockTitle(room, svc) {
  return nightRateLockedByRateCode(room, svc) ? nightRateLockMessage(String(room.rateCode).trim()) : ''
}

function handleServiceRateChange(room, svc, newRate) {
  if (isMoveHistoryBillReference(svc)) return
  const cleanDate = cleanDateStr(svc.service_date)
  svc.rate = newRate
  svc.service_date = cleanDate

  const isRoomCharge = isRoomChargeService(svc)

  if (isRoomCharge) {
    if (!room.dailyRoomPrices) room.dailyRoomPrices = {}
    // Sửa giá MỘT đêm chỉ đổi giá của đêm đó. Không điền giá cho các đêm khác
    // và không đổi giá phòng (booking_rooms.rate) để các đêm khác giữ nguyên.
    room.dailyRoomPrices[cleanDate] = newRate
  }

  if (svc.svc_ref) {
    svc.svc_ref.rate = newRate
    svc.svc_ref.service_date = cleanDate
    const refQty = svc.svc_ref.quantity !== undefined && svc.svc_ref.quantity !== null ? Number(svc.svc_ref.quantity) : 1
    svc.svc_ref.total = refQty * newRate
    if (svc.service_code === 'BD') {
      svc.svc_ref.amount = newRate
    }
  }

  if (room.services && Array.isArray(room.services)) {
    const target = room.services.find(s => 
      s.id === svc.id || 
      ((s.service_code === svc.service_code || (isRoomCharge && (s.service_code === 'RM' || s.service_code === 'ROOM_CHARGE'))) && cleanDateStr(s.service_date) === cleanDate)
    )
    if (target) {
      target.service_date = cleanDate
      target.rate = newRate
      const targetQty = target.quantity !== undefined && target.quantity !== null ? Number(target.quantity) : 1
      target.total = targetQty * newRate
    }
  }

  if (svc.service_code === 'EB') {
    // Sửa giá EB MỘT đêm chỉ đổi đêm đó; giá EB của phòng là giá mặc định
    // cho các đêm gia hạn nên không bị ghi đè (dòng 366).
    if (!room.dailyExtraBeds) room.dailyExtraBeds = []
    const existing = room.dailyExtraBeds.find(d => cleanDateStr(d.dateStr || d.date) === cleanDate)
    const currentQty = svc.quantity !== undefined && svc.quantity !== null ? Number(svc.quantity) : 1
    if (existing) {
      existing.dateStr = cleanDate
      existing.date = cleanDate
      existing.rate = newRate
      const existQty = existing.quantity !== undefined && existing.quantity !== null ? Number(existing.quantity) : 1
      existing.total = existQty * newRate
    } else {
      room.dailyExtraBeds.push({
        dateStr: cleanDate,
        date: cleanDate,
        quantity: currentQty,
        rate: newRate,
        total: currentQty * newRate,
        isRoom: svc.is_room !== false
      })
    }
  }
  room.total = calculateRoomTotal(room)
  
  // Đồng bộ với roomAllocations & activeTab
  const tab = activeTab.value
  if (tab) {
    if (tab.roomAllocations) {
      const alloc = tab.roomAllocations.find(a => a.roomClassId === room.roomClassId)
      if (alloc) {
        alloc.price = room.price
      }
    }
  }
}

// Sửa giá/xóa dòng phụ thu ăn sáng trẻ theo đêm: chỉ cập nhật chi tiết ăn sáng của trẻ, ngày đó.
async function saveChildBreakfastDetailRow(room, svc, payload, successMessage) {
  const detail = svc.svc_ref
  const previous = detail ? { ...detail } : null
  if (detail) Object.assign(detail, payload)
  room.total = calculateRoomTotal(room)
  try {
    const res = await updateChildBreakfastDetail(svc.child_id, svc.child_breakfast_detail_id, payload)
    if (detail && res.data?.data) Object.assign(detail, res.data.data)
    room.total = calculateRoomTotal(room)
    uiStore.showToast(successMessage, 'success')
    notifyRoomUpdates(activeTab.value?.dbId)
  } catch (err) {
    console.error(err)
    if (detail && previous) Object.assign(detail, previous)
    room.total = calculateRoomTotal(room)
    uiStore.showToast(err.response?.data?.message || 'Không thể cập nhật phụ thu ăn sáng trẻ em!', 'error')
  }
}

async function handleInlineServiceRateChange(room, svc, newRate) {
  if (isMoveHistoryBillReference(svc)) return
  if (isChildBreakfastDetailRow(svc)) {
    svc.rate = newRate
    await saveChildBreakfastDetailRow(room, svc, { amount: newRate }, 'Cập nhật giá phụ thu ăn sáng trẻ em thành công!')
    return
  }
  const cleanDate = cleanDateStr(svc.service_date)
  const isRoomCharge = svc.service_code === 'ROOM_CHARGE' || svc.service_code === 'RM'

  // Cập nhật local
  svc.rate = newRate
  if (svc.svc_ref) {
    svc.svc_ref.rate = newRate
    svc.svc_ref.total = (svc.svc_ref.quantity || 1) * newRate
  }
  if (svc.bill_ref) {
    svc.bill_ref.Amount = newRate * (svc.bill_ref.Quantity || 1)
    svc.bill_ref.rate = newRate
  }
  // Dòng 351: bill đã chạy ở màn hình hóa đơn không đổi theo giá chỉnh ở đây;
  // giá mới chỉ lưu vào booking_room_services.

  if (isRoomCharge) {
    if (!room.dailyRoomPrices) room.dailyRoomPrices = {}
    // Sửa giá MỘT đêm chỉ đổi giá của đêm đó. Không điền giá cho các đêm khác
    // và không đổi giá phòng (booking_rooms.rate) để các đêm khác giữ nguyên.
    room.dailyRoomPrices[cleanDate] = newRate

  }

  // Đồng bộ Extra Bed (EB): chỉ đêm được sửa, không đổi giá EB của phòng
  if (svc.service_code === 'EB') {
    if (!room.dailyExtraBeds) room.dailyExtraBeds = []
    const existing = room.dailyExtraBeds.find(d => cleanDateStr(d.dateStr || d.date) === cleanDate)
    if (existing) {
      existing.rate = newRate
      existing.total = (existing.quantity || 1) * newRate
    } else {
      room.dailyExtraBeds.push({
        dateStr: cleanDate,
        date: cleanDate,
        quantity: svc.quantity !== undefined && svc.quantity !== null ? Number(svc.quantity) : 1,
        rate: newRate,
        total: (svc.quantity !== undefined && svc.quantity !== null ? Number(svc.quantity) : 1) * newRate,
        isRoom: svc.is_room !== false
      })
    }
  }

  room.total = calculateRoomTotal(room)

  // Gọi API cập nhật ngay lập tức nếu phòng đã lưu ở Database
  if (room.bookingRoomId && !String(room.bookingRoomId).startsWith('temp-')) {
    try {
      const payload = {
        booking_room_id: room.bookingRoomId,
        service_code: isRoomCharge ? 'RM' : svc.service_code,
        service_name: svc.service_name,
        guest_id: svc.guest_id || null,
        service_date: cleanDate,
        quantity: svc.quantity || 1,
        rate: newRate,
        is_room: isRoomCharge ? 1 : (svc.is_room ?? svc.isRoom ?? 1)
      }
      const res = await createBookingRoomService(room.bookingRoomId, payload)
      if (res.data?.success) {
        uiStore.showToast('Cập nhật đơn giá dịch vụ thành công!', 'success')
        if (res.data?.service_bill && room.serviceBills && Array.isArray(room.serviceBills)) {
          const updatedBill = res.data.service_bill
          const idx = room.serviceBills.findIndex(b => String(b.Ma) === String(updatedBill.Ma))
          if (idx !== -1) {
            room.serviceBills[idx] = { ...room.serviceBills[idx], ...updatedBill }
          }
        }
        const freshRes = await fetchBookingRoomServices(room.bookingRoomId)
        room.services = mergeRoomServices(room, (freshRes.data?.data || []).map(s => ({
          ...s,
          service_date: cleanDateStr(s.service_date)
        })))
        room.total = calculateRoomTotal(room)
        notifyRoomUpdates(activeTab.value?.dbId)
      }
    } catch (err) {
      console.error(err)
      uiStore.showToast('Không thể cập nhật đơn giá vào hệ thống!', 'error')
    }
  }
}

async function handleInlineServiceQtyChange(room, svc, newQty) {
  if (isMoveHistoryBillReference(svc)) return
  const cleanDate = cleanDateStr(svc.service_date)
  const isRoomCharge = svc.service_code === 'ROOM_CHARGE' || svc.service_code === 'RM'

  if (isRoomCharge || isChildBreakfastService(svc)) return

  svc.quantity = newQty
  if (svc.svc_ref) {
    svc.svc_ref.quantity = newQty
    svc.svc_ref.total = newQty * (svc.svc_ref.rate || 0)
  }

  // Đồng bộ Extra Bed (EB)
  const isEb = svc.service_code === 'EB'
    || svc.service_code === 'EXTRA_BED'
    || svc.service_code === getHotelServiceCode('EB')
    || /extra\s*bed|giường\s*phụ|thêm\s*giường/i.test(svc.service_name || '')
  if (isEb) {
    if (!room.dailyExtraBeds) room.dailyExtraBeds = []
    const existing = room.dailyExtraBeds.find(d => cleanDateStr(d.dateStr || d.date) === cleanDate)
    if (existing) {
      existing.quantity = newQty
      existing.total = newQty * (existing.rate || 0)
    } else {
      room.dailyExtraBeds.push({
        dateStr: cleanDate,
        date: cleanDate,
        quantity: newQty,
        rate: (svc.rate !== undefined && svc.rate !== null && svc.rate !== '') ? Number(svc.rate) : ((room.extraBedPrice !== undefined && room.extraBedPrice !== null && room.extraBedPrice !== '') ? Number(room.extraBedPrice) : 300000),
        total: newQty * ((svc.rate !== undefined && svc.rate !== null && svc.rate !== '') ? Number(svc.rate) : 300000),
        isRoom: svc.is_room !== 0
      })
    }
    const activeDeb = room.dailyExtraBeds.filter(d => Number(d.quantity) > 0)
    room.extraBedQty = activeDeb.length > 0 ? Math.max(...activeDeb.map(d => Number(d.quantity) || 0)) : 0
  }

  room.total = calculateRoomTotal(room)

  // Gọi API cập nhật ngay lập tức nếu phòng đã lưu ở Database
  if (room.bookingRoomId && !String(room.bookingRoomId).startsWith('temp-')) {
    try {
      const payload = {
        booking_room_id: room.bookingRoomId,
        service_code: svc.service_code,
        service_name: svc.service_name,
        guest_id: svc.guest_id || null,
        service_date: cleanDate,
        quantity: newQty,
        rate: svc.rate || 0,
        is_room: svc.is_room ?? svc.isRoom ?? 1
      }
      const res = await createBookingRoomService(room.bookingRoomId, payload)
      if (res.data?.success) {
        uiStore.showToast('Cập nhật số lượng dịch vụ thành công!', 'success')
        const freshRes = await fetchBookingRoomServices(room.bookingRoomId)
        room.services = mergeRoomServices(room, (freshRes.data?.data || []).map(s => ({
          ...s,
          service_date: cleanDateStr(s.service_date)
        })))
        room.total = calculateRoomTotal(room)
        notifyRoomUpdates(activeTab.value?.dbId)
      }
    } catch (err) {
      console.error(err)
      uiStore.showToast('Không thể cập nhật số lượng vào hệ thống!', 'error')
    }
  }
}

async function handleServiceIsRoomToggle(room, svc, isChecked) {
  if (isMoveHistoryBillReference(svc)) return
  if (isInlineEditLocked.value && room.bookingRoomId) {
    uiStore.showToast('Booking đang ở hoặc có phòng đã ở/đã trả/chuyển/hủy, không được phép chỉnh sửa.', 'warning')
    return
  }

  const isRoomVal = isChecked ? 1 : 0
  svc.is_room = isRoomVal

  // 1. Cập nhật đối tượng tham chiếu svc_ref nếu có
  if (svc.svc_ref) {
    svc.svc_ref.is_room = isRoomVal
    if (svc.svc_ref.isRoom !== undefined) {
      svc.svc_ref.isRoom = isChecked
    }
  }

  // 2. Dòng phụ thu ăn sáng trẻ em
  if (isChildBreakfastDetailRow(svc)) {
    await saveChildBreakfastDetailRow(room, svc, { is_room: isRoomVal }, 'Cập nhật trạng thái GIT/FIT thành công!')
    return
  }

  const cleanDate = cleanDateStr(svc.service_date)
  const isEb = svc.service_code === 'EB'
    || svc.service_code === 'EXTRA_BED'
    || svc.service_code === getHotelServiceCode('EB')
    || /extra\s*bed|giường\s*phụ|thêm\s*giường/i.test(svc.service_name || '')

  // 3. Đồng bộ Extra Bed (EB)
  if (isEb) {
    if (!room.dailyExtraBeds) room.dailyExtraBeds = []
    const existing = room.dailyExtraBeds.find(d => cleanDateStr(d.dateStr || d.date) === cleanDate)
    if (existing) {
      existing.isRoom = isChecked
      existing.is_room = isRoomVal
    } else {
      room.dailyExtraBeds.push({
        dateStr: cleanDate,
        date: cleanDate,
        quantity: svc.quantity !== undefined && svc.quantity !== null ? Number(svc.quantity) : 1,
        rate: svc.rate || 0,
        total: (svc.quantity !== undefined && svc.quantity !== null ? Number(svc.quantity) : 1) * (svc.rate || 0),
        isRoom: isChecked,
        is_room: isRoomVal
      })
    }
  }

  // 4. Cập nhật trong room.services
  if (room.services && Array.isArray(room.services)) {
    const targetInServices = room.services.find(s => 
      (svc.id && s.id === svc.id) ||
      (cleanDateStr(s.service_date) === cleanDate && s.service_code === svc.service_code)
    )
    if (targetInServices) {
      targetInServices.is_room = isRoomVal
    }
  }

  // 5. Nếu phòng đã lưu trong DB, gọi API cập nhật ngay
  const isRoomCharge = isRoomChargeService(svc)
  if (room.bookingRoomId && !String(room.bookingRoomId).startsWith('temp-')) {
    try {
      const payload = {
        booking_room_id: room.bookingRoomId,
        service_code: isRoomCharge ? 'RM' : svc.service_code,
        service_name: svc.service_name,
        guest_id: svc.guest_id || null,
        service_date: cleanDate,
        quantity: svc.quantity !== undefined && svc.quantity !== null ? Number(svc.quantity) : 1,
        rate: svc.rate || 0,
        is_room: isRoomVal
      }
      const res = await createBookingRoomService(room.bookingRoomId, payload)
      if (res.data?.success) {
        uiStore.showToast('Cập nhật trạng thái GIT/FIT thành công!', 'success')
        const freshRes = await fetchBookingRoomServices(room.bookingRoomId)
        room.services = mergeRoomServices(room, (freshRes.data?.data || []).map(s => ({
          ...s,
          service_date: cleanDateStr(s.service_date)
        })))
        notifyRoomUpdates(activeTab.value?.dbId)
      }
    } catch (err) {
      console.error('Lỗi lưu GIT/FIT dịch vụ phòng:', err)
      uiStore.showToast('Không thể cập nhật trạng thái GIT/FIT vào hệ thống!', 'error')
    }
  }
}

// Dòng 488: dòng tiền phòng hiển thị FIT/GIT theo thông tin đăng ký (Tiền phòng gửi Master = GIT).
function isRoomRateAtRoom() {
  return !modalForm.value?.isMasterRoomRate
}

function isRoomChargeService(svc) {
  if (!svc) return false
  const code = String(svc.service_code || svc.ServiceId || '').toUpperCase()
  return code === 'RM' || code === 'ROOM_CHARGE'
}

function isChildBreakfastService(svc) {
  if (svc?.is_child_breakfast) return true
  const serviceName = String(svc?.service_name || '').toLowerCase()
  const note = String(svc?.note || '').toLowerCase()
  return svc?.service_code === 'BD'
    || isChildBreakfastCode(svc?.service_code, childBreakfastConfig.value)
    || serviceName.startsWith('phụ thu ăn sáng trẻ em')
    || note.startsWith('phụ thu ăn sáng trẻ em')
}

// Dòng phụ thu ăn sáng trẻ lấy từ booking_child_breakfast_details (chế độ detail).
function isChildBreakfastDetailRow(svc) {
  return !!svc?.is_child_breakfast && !!svc?.child_breakfast_detail_id
}

function getChildBreakfastDisplayName(svc) {
  const name = svc?.service_name || getServiceNameFromCode(svc?.service_code)
  return isChildBreakfastService(svc) ? name.replace(':', ' -') : name
}

function handleInlineExtraBedQtyChange(room) {
  const qty = Number(room.extraBedQty) || 0
  
  if (qty > 0) {
    // Tự động điền giá thêm giường mặc định nếu chưa điền hoặc bằng 0
    if (!room.extraBedPrice || Number(room.extraBedPrice) === 0) {
      const rc = roomClasses.value.find(c => c.id === room.roomClassId)
      room.extraBedPrice = rc?.extra_bed_price !== undefined ? Number(rc.extra_bed_price) : (Number(hotelSettings.value?.extra_bed_rate) || 300000)
    }
  } else {
    // Nếu số lượng về 0 hoặc trống -> đưa giá về lại 0
    room.extraBedPrice = 0
  }
  
  const rate = Number(room.extraBedPrice) || 0

  // 1. Cập nhật local dailyExtraBeds
  const checkIn = room.checkIn
  const isSameDay = !!checkIn && !!room.checkOut && (cleanDateStr(checkIn) === cleanDateStr(room.checkOut))
  const nights = isSameDay ? (room.hourly ? 1 : 0) : (Number(room.nights) || 1)
  const dailyRates = []
  if (checkIn) {
    for (let i = 0; i < nights; i++) {
      const parts = checkIn.split('-')
      let curr = new Date()
      if (parts.length === 3) {
        curr = new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]))
      } else {
        curr = new Date(checkIn)
      }
      curr.setDate(curr.getDate() + i)
      const yyyy = curr.getFullYear()
      const mm = String(curr.getMonth() + 1).padStart(2, '0')
      const dd = String(curr.getDate()).padStart(2, '0')
      const dStr = `${yyyy}-${mm}-${dd}`
      
      dailyRates.push({
        dateStr: dStr,
        date: dStr,
        quantity: qty,
        rate: rate,
        total: qty * rate,
        isRoom: false
      })
    }
  }
  room.dailyExtraBeds = dailyRates

  // Đồng bộ mảng room.services cho EB trong memory
  if (room.services && Array.isArray(room.services)) {
    if (qty <= 0) {
      room.services = room.services.filter(s => s.service_code !== 'EB')
    } else {
      room.services.forEach(s => {
        if (s.service_code === 'EB') {
          s.quantity = qty
          s.rate = rate
        }
      })
    }
  }

  room.total = calculateRoomTotal(room)
}

function handleInlineExtraBedRateChange(room) {
  const qty = Number(room.extraBedQty) || 0
  const rate = Number(room.extraBedPrice) || 0

  // 1. Cập nhật local dailyExtraBeds
  const checkIn = room.checkIn
  const isSameDay = !!checkIn && !!room.checkOut && (cleanDateStr(checkIn) === cleanDateStr(room.checkOut))
  const nights = isSameDay ? (room.hourly ? 1 : 0) : (Number(room.nights) || 1)
  const dailyRates = []
  if (checkIn) {
    for (let i = 0; i < nights; i++) {
      const parts = checkIn.split('-')
      let curr = new Date()
      if (parts.length === 3) {
        curr = new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]))
      } else {
        curr = new Date(checkIn)
      }
      curr.setDate(curr.getDate() + i)
      const yyyy = curr.getFullYear()
      const mm = String(curr.getMonth() + 1).padStart(2, '0')
      const dd = String(curr.getDate()).padStart(2, '0')
      const dStr = `${yyyy}-${mm}-${dd}`
      
      dailyRates.push({
        dateStr: dStr,
        date: dStr,
        quantity: qty,
        rate: rate,
        total: qty * rate,
        isRoom: false
      })
    }
  }
  room.dailyExtraBeds = dailyRates

  if (room.services && Array.isArray(room.services)) {
    room.services.forEach(s => {
      if (s.service_code === 'EB') {
        s.rate = rate
      }
    })
  }

  room.total = calculateRoomTotal(room)
}

function stepExtraBedQty(room, delta) {
  const current = Number(room.extraBedQty) || 0
  const next = Math.max(0, current + delta)
  room.extraBedQty = next
  handleInlineExtraBedQtyChange(room)
}

function stepExtraBedPrice(room, delta) {
  const current = Number(room.extraBedPrice) || 0
  const next = Math.max(0, current + delta)
  room.extraBedPrice = next
  if (next > 0 && (!room.extraBedQty || Number(room.extraBedQty) === 0)) {
    room.extraBedQty = 1
  }
  handleInlineExtraBedRateChange(room)
}

async function handleInlineServiceDelete(room, svc) {
  if (isMoveHistoryBillReference(svc)) return
  const isRoomCharge = svc.service_code === 'ROOM_CHARGE' || svc.service_code === 'RM'
  if (isRoomCharge) return

  const confirmed = await uiStore.confirm({
    title: 'Xác nhận xóa dịch vụ',
    message: `Bạn có chắc chắn muốn xóa dịch vụ "${svc.service_name}" vào ngày ${formatDateVi(svc.service_date)}?`
  })
  if (!confirmed) return

  if (isChildBreakfastDetailRow(svc)) {
    // Bỏ phụ thu ngày này trong chi tiết ăn sáng trẻ (không có dòng booking_room_services để xóa).
    await saveChildBreakfastDetailRow(room, svc, { is_extra_charge: false }, `Đã bỏ phụ thu ăn sáng trẻ em ngày ${formatDateVi(svc.service_date)}.`)
    return
  }

  const cleanDate = cleanDateStr(svc.service_date)

  const isEb = svc.service_code === 'EB'
    || svc.service_code === 'EXTRA_BED'
    || svc.service_code === getHotelServiceCode('EB')
    || /extra\s*bed|giường\s*phụ|thêm\s*giường/i.test(svc.service_name || '')

  if (isEb) {
    // 1. Cập nhật dailyExtraBeds: đặt quantity = 0 cho ngày này
    if (!room.dailyExtraBeds) room.dailyExtraBeds = []
    const existingDeb = room.dailyExtraBeds.find(d => cleanDateStr(d.dateStr || d.date) === cleanDate)
    if (existingDeb) {
      existingDeb.quantity = 0
      existingDeb.total = 0
    } else {
      room.dailyExtraBeds.push({
        dateStr: cleanDate,
        date: cleanDate,
        quantity: 0,
        rate: (svc.rate !== undefined && svc.rate !== null && svc.rate !== '') ? Number(svc.rate) : ((room.extraBedPrice !== undefined && room.extraBedPrice !== null && room.extraBedPrice !== '') ? Number(room.extraBedPrice) : 300000),
        total: 0,
        isRoom: svc.is_room !== 0
      })
    }

    // 2. Cập nhật room.services: loại bỏ dòng dịch vụ EB của ngày này khỏi bảng hiển thị
    const isThisEbSvc = s => (s.service_code === 'EB' || s.service_code === 'EXTRA_BED' || s.service_code === getHotelServiceCode('EB') || /extra\s*bed|giường\s*phụ|thêm\s*giường/i.test(s.service_name || ''))
    room.services = (room.services || []).filter(s => !(isThisEbSvc(s) && cleanDateStr(s.service_date) === cleanDate))

    // 3. Tính lại extraBedQty & extraBedPrice của phòng
    const activeDeb = room.dailyExtraBeds.filter(d => Number(d.quantity) > 0)
    if (activeDeb.length === 0) {
      room.extraBedQty = 0
      room.extraBedPrice = 0
    } else {
      room.extraBedQty = Math.max(...activeDeb.map(d => Number(d.quantity) || 0))
      room.extraBedPrice = (activeDeb[0]?.rate !== undefined && activeDeb[0]?.rate !== null && activeDeb[0]?.rate !== '') ? Number(activeDeb[0].rate) : ((room.extraBedPrice !== undefined && room.extraBedPrice !== null && room.extraBedPrice !== '') ? Number(room.extraBedPrice) : 300000)
    }

    room.total = calculateRoomTotal(room)

    // 4. Nếu là phòng đã lưu trong DB (có bookingRoomId), đồng bộ qua API để cập nhật EB về 0
    if (activeTab.value?.dbId && room.bookingRoomId && !String(room.bookingRoomId).startsWith('temp-')) {
      try {
        await http.put(`/bookings/${activeTab.value.dbId}/rooms/${room.bookingRoomId}`, {
          extra_bed_qty: room.extraBedQty,
          extra_bed_rate: room.extraBedPrice
        })

        await http.post(`/booking-rooms/${room.bookingRoomId}/services`, {
          service_code: getHotelServiceCode('EB'),
          service_name: getHotelServiceName('EB', 'Extra Bed'),
          service_date: cleanDate,
          quantity: 0,
          rate: Number(svc.rate) || 0
          // Dòng 368: không gửi is_room, server giữ nguyên cờ phòng/master của ngày này.
        })

        notifyRoomUpdates(activeTab.value?.dbId)
      } catch (err) {
        console.error('Lỗi khi đồng bộ xóa Extra Bed:', err)
      }
    }

    uiStore.showToast(`Đã xóa Extra Bed ngày ${formatDateVi(svc.service_date)}.`, 'success')
    return
  }

  if (room.bookingRoomId && !String(room.bookingRoomId).startsWith('temp-') && svc.id && !String(svc.id).startsWith('room-charge-')) {
    try {
      const res = await deleteBookingRoomServicesBulk(room.bookingRoomId, {
        service_ids: [svc.id]
      })
      if (res.data?.success) {
        uiStore.showToast('Xóa dịch vụ thành công!', 'success')
        room.services = (room.services || []).filter(s => s.id !== svc.id)
        room.total = calculateRoomTotal(room)
        notifyRoomUpdates(activeTab.value?.dbId)
      }
    } catch (err) {
      console.error(err)
      uiStore.showToast('Không thể xóa dịch vụ khỏi hệ thống!', 'error')
    }
  } else {
    room.services = (room.services || []).filter(s => s.id !== svc.id && !(s.service_code === svc.service_code && cleanDateStr(s.service_date) === cleanDate))
    room.total = calculateRoomTotal(room)
    uiStore.showToast('Đã xóa dịch vụ tạm thời.', 'info')
  }
}

function isRoomChargeBillRecord(sb) {
  if (!sb) return false
  if (Number(sb.Edit) === 1 || [3, 4].includes(Number(sb.Status))) return false
  const code = String(sb.ServiceId || sb.service_code || '').toUpperCase()
  const name = String(sb.DescriptionServive || sb.service_name || '')
  return code === 'RM' || name.includes('Tiền phòng') || name.includes('Room Charge')
}

function getBillRecordDateStr(sb) {
  if (!sb) return ''
  const raw = sb.Date || sb.date || (sb.Year && sb.Month && sb.Day ? `${sb.Year}-${String(sb.Month).padStart(2, '0')}-${String(sb.Day).padStart(2, '0')}` : '')
  return cleanDateStr(raw)
}

function getRoomDisplayServices(room) {
  const list = []
  const sysDate = systemDate.value ? parseApiDate(systemDate.value) : ''
  const handledBillIds = new Set()

  // 1. Dịch vụ phòng nghỉ (Room Charge):
  // - Đối với đêm quá khứ (< systemDate): Bắt buộc lấy theo hóa đơn service_bills hợp lệ. Nếu đã xóa bill -> không tự bù tiền, tiền = 0.
  // - Đối với đêm hôm nay/tương lai (>= systemDate): Nếu đã có bill thì lấy theo bill; nếu chưa có thì lấy theo giá kế hoạch booking.
  const checkIn = room.checkIn
  const isSameDay = !!checkIn && !!room.checkOut && (cleanDateStr(checkIn) === cleanDateStr(room.checkOut))
  const isDayUse = !!room.hourly && isSameDay
  // Dòng 358: phòng late check-in có charge bật Ở theo giờ không hiện thêm đêm day-use.
  const nights = displayNightCount(room)

  if (checkIn) {
    for (let i = 0; i < nights; i++) {
      const parts = checkIn.split('-')
      let curr = new Date()
      if (parts.length === 3) {
        curr = new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]))
      } else {
        curr = new Date(checkIn)
      }
      curr.setDate(curr.getDate() + i)
      const yyyy = curr.getFullYear()
      const mm = String(curr.getMonth() + 1).padStart(2, '0')
      const dd = String(curr.getDate()).padStart(2, '0')
      const dStr = `${yyyy}-${mm}-${dd}`

      const isPastNight = sysDate ? (dStr < sysDate) : false

      // Tìm các hóa đơn tiền phòng hợp lệ trong room.serviceBills cho ngày dStr
      const matchingBills = (room.serviceBills || []).filter(sb => 
        isRoomChargeBillRecord(sb) && getBillRecordDateStr(sb) === dStr
      )

      if (matchingBills.length > 0) {
        // Có hóa đơn từ service_bills (quá khứ hoặc đã post trước) -> LẤY 100% THEO HÓA ĐƠN
        // Dòng 351: giá chỉnh sau khi bill đã chạy chỉ lưu ở booking_room_services (dòng
        // chưa post). Hiện giá đó ở ô đơn giá, kèm số tiền bill đã chạy để không bị
        // tưởng là mất sau khi tải lại trang.
        const pendingPlan = isPastNight ? null : (room.services || []).find(svc =>
          isRoomChargeService(svc)
          && cleanDateStr(svc.service_date) === dStr
          && Number(svc.is_posted) !== 1
          && !svc.service_bill_id
        )
        matchingBills.forEach((sb, bIdx) => {
          const bId = String(sb.Ma || sb.id || `bill-${dStr}-${bIdx}`)
          handledBillIds.add(bId)
          const qty = Number(sb.Quantity) || 1
          const amt = Number(sb.Amount) || 0
          const billedRate = qty > 0 ? amt / qty : amt
          const hasPending = !!pendingPlan && matchingBills.length === 1
          list.push({
            id: `service-bill-${bId}`,
            service_date: dStr,
            service_name: getHotelServiceName(sb.ServiceId || 'RM', sb.DescriptionServive || 'Dịch vụ phòng nghỉ'),
            service_code: sb.ServiceId || 'RM',
            quantity: qty,
            rate: hasPending ? (Number(pendingPlan.rate) || 0) : billedRate,
            billed_rate: billedRate,
            pending_rate: hasPending ? (Number(pendingPlan.rate) || 0) : null,
            is_room: isRoomRateAtRoom(),
            from_bill: true,
            from_move_history: !!sb.from_move_history,
            bill_ref: sb
          })
        })
      } else if (isPastNight) {
        // Đêm QUÁ KHỨ nhưng KHÔNG CÓ hóa đơn hợp lệ trong service_bills (đã bị xóa ở màn hình bill)
        // -> KHÔNG tự động bù dòng tiền phòng 500k; tiền phòng đêm này = 0
      } else {
        // Đêm HÔM NAY HOẶC TƯƠNG LAI: chưa có hóa đơn, lấy theo dịch vụ phòng đã lưu hoặc giá kế hoạch
        const dbCharge = findStoredRoomCharge(room.services, dStr, cleanDateStr)

        const customRate = (room.dailyRoomPrices && room.dailyRoomPrices[dStr] !== undefined)
          ? room.dailyRoomPrices[dStr]
          : (dbCharge ? (Number(dbCharge.rate) || 0) : (Number(room.price) || 0))

        if (dbCharge) {
          list.push({
            id: dbCharge.id,
            service_date: dStr,
            service_name: getHotelServiceName(dbCharge.service_code || 'RM', dbCharge.service_name || 'Dịch vụ phòng nghỉ'),
            service_code: dbCharge.service_code || 'RM',
            quantity: dbCharge.quantity || 1,
            rate: customRate,
            is_room: isRoomRateAtRoom(),
            svc_ref: dbCharge
          })
        } else {
          list.push({
            id: `room-charge-${room.id}-${i}`,
            service_date: dStr,
            service_name: getHotelServiceName('RM', 'Dịch vụ phòng nghỉ'),
            service_code: getHotelServiceCode('RM'),
            quantity: 1,
            rate: customRate,
            is_room: isRoomRateAtRoom()
          })
        }
      }
    }
  } else {
    const todayStr = sysDate || formatLocalYYYYMMDD(new Date())
    const matchingBills = (room.serviceBills || []).filter(sb => 
      isRoomChargeBillRecord(sb) && getBillRecordDateStr(sb) === todayStr
    )
    if (matchingBills.length > 0) {
      matchingBills.forEach((sb, bIdx) => {
        const bId = String(sb.Ma || sb.id || `bill-${todayStr}-${bIdx}`)
        handledBillIds.add(bId)
        const qty = Number(sb.Quantity) || 1
        const amt = Number(sb.Amount) || 0
        list.push({
          id: `service-bill-${bId}`,
          service_date: todayStr,
          service_name: getHotelServiceName(sb.ServiceId || 'RM', sb.DescriptionServive || 'Dịch vụ phòng nghỉ'),
          service_code: sb.ServiceId || 'RM',
          quantity: qty,
          rate: qty > 0 ? amt / qty : amt,
          is_room: isRoomRateAtRoom(),
          from_bill: true,
          from_move_history: !!sb.from_move_history,
          bill_ref: sb
        })
      })
    } else {
      const customRate = (room.dailyRoomPrices && room.dailyRoomPrices[todayStr] !== undefined)
        ? room.dailyRoomPrices[todayStr]
        : room.price
      list.push({
        id: `room-charge-${room.id}`,
        service_date: todayStr,
        service_name: getHotelServiceName('RM', 'Dịch vụ phòng nghỉ'),
        service_code: getHotelServiceCode('RM'),
        quantity: 1,
        rate: customRate,
        is_room: isRoomRateAtRoom()
      })
    }
  }

  // Quét các hóa đơn tiền phòng phát sinh ngoài dải ngày lưu trú (nếu có)
  ;(room.serviceBills || []).forEach(sb => {
    if (isRoomChargeBillRecord(sb)) {
      const bId = String(sb.Ma || sb.id)
      if (bId && !handledBillIds.has(bId)) {
        handledBillIds.add(bId)
        const bDate = getBillRecordDateStr(sb) || cleanDateStr(room.checkIn)
        const qty = Number(sb.Quantity) || 1
        const amt = Number(sb.Amount) || 0
        list.push({
          id: `service-bill-${bId}`,
          service_date: bDate,
          service_name: getHotelServiceName(sb.ServiceId || 'RM', sb.DescriptionServive || 'Dịch vụ phòng nghỉ'),
          service_code: sb.ServiceId || 'RM',
          quantity: qty,
          rate: qty > 0 ? amt / qty : amt,
          is_room: isRoomRateAtRoom(),
          from_bill: true,
          from_move_history: !!sb.from_move_history,
          bill_ref: sb
        })
      }
    }
  })

  // 2. Extra Bed (EB) theo chuẩn fun_052:
  // - Nếu phòng có cấu hình EB (extraBedQty > 0, dailyExtraBeds, hoặc services có mã EB):
  //   + Ngày quá khứ (< sysDate): Chỉ lấy từ service_bills (SP3000) có mã EB hợp lệ. Không có bill trong SP3000 -> = 0.
  //   + Ngày hiện tại/tương lai (>= sysDate): Lấy theo cài đặt dự kiến trong BK (dailyExtraBeds hoặc services hoặc extraBedQty * extraBedPrice).
  const ebStayNights = new Set()
  if (checkIn) {
    for (let i = 0; i < nights; i++) {
      const parts = checkIn.split('-')
      let curr = new Date()
      if (parts.length === 3) {
        curr = new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]))
      } else {
        curr = new Date(checkIn)
      }
      curr.setDate(curr.getDate() + i)
      const yyyy = curr.getFullYear()
      const mm = String(curr.getMonth() + 1).padStart(2, '0')
      const dd = String(curr.getDate()).padStart(2, '0')
      const dStr = `${yyyy}-${mm}-${dd}`
      const isPastNight = sysDate ? (dStr < sysDate) : false
      ebStayNights.add(dStr)

      // Dòng 306: đêm đã post EB ở phòng trước khi chuyển phòng -> hiện bill đó (tham chiếu lịch sử, không tính tổng lần nữa)
      // thay vì dòng EB kế hoạch; đêm này sang ngày tiền phòng cũng không post lại.
      const historyEbBill = findMoveHistoryExtraBedBill(room.serviceBills, dStr, getBillRecordDateStr, handledBillIds)
      if (historyEbBill) {
        handledBillIds.add(String(historyEbBill.Ma || historyEbBill.id))
        list.push(extraBedBillRow(historyEbBill, dStr, getHotelServiceName('EB')))
        continue
      }

      // Kiểm tra xem phòng có cấu hình EB theo từng ngày (dailyExtraBeds hoặc services có EB) hay không
      const hasDailyEbConfig = (room.dailyExtraBeds && room.dailyExtraBeds.length > 0) ||
        (room.services && room.services.some(s => s.service_code === 'EB'))

      let hasEbConfig = false
      if (hasDailyEbConfig) {
        // Đã cấu hình theo từng ngày: Hiển thị dòng Giường phụ cho tất cả các đêm của chu kỳ lưu trú
        hasEbConfig = true
      } else {
        // Chưa cấu hình theo từng ngày: Dùng cấu hình chung của phòng cho tất cả các đêm
        hasEbConfig = Number(room.extraBedQty) > 0 && Number(room.extraBedPrice) > 0
      }

      if (!hasEbConfig) continue

      if (isPastNight) {
        // Quá khứ: Chỉ lấy từ hóa đơn service_bills (SP3000)
        const ebBill = (room.serviceBills || []).find(sb => 
          String(sb.ServiceId || '').toUpperCase() === 'EB' &&
          getBillRecordDateStr(sb) === dStr &&
          Number(sb.Edit) !== 1 && ![3, 4].includes(Number(sb.Status)) &&
          !handledBillIds.has(String(sb.Ma || sb.id))
        )
        if (ebBill) {
          const bId = String(ebBill.Ma || ebBill.id)
          handledBillIds.add(bId)
          const qty = Number(ebBill.Quantity) || 1
          const amt = Number(ebBill.Amount) || 0
          list.push({
            id: `service-bill-eb-${bId}`,
            service_date: dStr,
            service_name: getHotelServiceName('EB', ebBill.DescriptionServive || 'Giường phụ (Extra Bed)'),
            service_code: 'EB',
            quantity: qty,
            rate: qty > 0 ? amt / qty : amt,
            is_room: true,
            from_bill: true,
            from_move_history: !!ebBill.from_move_history,
            bill_ref: ebBill
          })
        }
      } else {
        // Hôm nay & Tương lai: Lấy theo dự kiến đã cài trong BK
        const daily = (room.dailyExtraBeds || []).find(d => cleanDateStr(d.dateStr || d.date) === dStr)
        const ebSvc = (room.services || []).find(s => s.service_code === 'EB' && cleanDateStr(s.service_date) === dStr)
        const defaultEbPrice = (room.extraBedPrice !== undefined && room.extraBedPrice !== null && room.extraBedPrice !== '') ? Number(room.extraBedPrice) : 300000
        // Đêm không đặt thêm giường (số lượng 0) thì không hiện dòng EB trong chi tiết.
        if (daily && (Number(daily.quantity) || 0) > 0) {
          list.push({
            id: `daily-eb-${room.id}-${dStr}`,
            service_date: dStr,
            service_name: getHotelServiceName('EB', 'Giường phụ (Extra Bed)'),
            service_code: 'EB',
            quantity: Number(daily.quantity) || 0,
            rate: (daily.rate !== undefined && daily.rate !== null && daily.rate !== '') ? Number(daily.rate) : defaultEbPrice,
            is_room: daily.isRoom !== false,
            svc_ref: daily
          })
        } else if (!daily && ebSvc && (Number(ebSvc.quantity) || 0) > 0) {
          list.push({
            id: ebSvc.id,
            service_date: dStr,
            service_name: getHotelServiceName('EB', ebSvc.service_name || 'Giường phụ (Extra Bed)'),
            service_code: 'EB',
            quantity: Number(ebSvc.quantity) || 0,
            rate: (ebSvc.rate !== undefined && ebSvc.rate !== null && ebSvc.rate !== '') ? Number(ebSvc.rate) : defaultEbPrice,
            is_room: ebSvc.is_room !== 0,
            svc_ref: ebSvc
          })
        } else if (!hasDailyEbConfig && Number(room.extraBedQty) > 0) {
          list.push({
            id: `room-eb-${room.id}-${dStr}`,
            service_date: dStr,
            service_name: getHotelServiceName('EB', 'Giường phụ (Extra Bed)'),
            service_code: 'EB',
            quantity: Number(room.extraBedQty),
            rate: defaultEbPrice,
            is_room: true
          })
        }
      }
    }
  }

  // Dòng 306: bill EB đã post nằm ngoài các đêm lưu trú (phòng đã chuyển chỉ còn 0 đêm sau ngày chuyển) vẫn phải hiện,
  // giống cách đang quét bill tiền phòng ngoài dải ngày ở trên.
  findExtraBedBillsOutsideStay(room.serviceBills, ebStayNights, getBillRecordDateStr, handledBillIds).forEach(ebBill => {
    handledBillIds.add(String(ebBill.Ma || ebBill.id))
    list.push(extraBedBillRow(ebBill, getBillRecordDateStr(ebBill) || cleanDateStr(room.checkIn), getHotelServiceName('EB')))
  })

  // 3. Phụ thu ăn sáng trẻ em theo Booking_BFChildSetServiceId:
  // - Chế độ detail: lấy dự kiến từ booking_child_breakfast_details (kể cả khi phòng chưa check-in).
  // - Chế độ service: ngày nào có dòng booking_room_services cùng mã thì ưu tiên dòng đó (mục 4).
  // - Ngày quá khứ: chỉ lấy theo service_bills có mã phụ thu ăn sáng trẻ của chính trẻ.
  const bfCode = childBreakfastCode.value
  const bfName = childBreakfastServiceName()
  const isStayDayUse = isDayUse
  const servicePriorityDates = childBreakfastServiceDates(room.services, childBreakfastConfig.value)
  const isChildBreakfastBill = sb =>
    String(sb.ServiceId || '').toUpperCase() === String(bfCode).toUpperCase()
    || String(sb.ServiceId || '').toUpperCase() === 'BD'
    || String(sb.DescriptionServive || '').toLowerCase().includes('ăn sáng trẻ em')
  const childList = room.childRecords || []
  // Ngày có phụ thu ăn sáng trẻ trong chi tiết ăn sáng (chế độ detail sở hữu các ngày này).
  const detailChargeDates = new Set()
  if (childList && Array.isArray(childList)) {
    childList.forEach(child => {
      const details = child.breakfast_details || child.breakfastDetails || []
      details.forEach(d => {
        const amt = Number(d.amount) || 0
        const dStr = parseApiDate(d.service_date || '')
        if (!d.breakfast || !d.is_extra_charge || d.is_free || amt <= 0 || !dStr) return
        if (servicePriorityDates.has(dStr)) return
        detailChargeDates.add(dStr)

        const isPastNight = sysDate ? (dStr < sysDate) : false
        let bfBill = null
        if (isPastNight) {
          const candidates = (room.serviceBills || []).filter(sb =>
            isChildBreakfastBill(sb) &&
            getBillRecordDateStr(sb) === dStr &&
            Number(sb.Edit) !== 1 && ![3, 4].includes(Number(sb.Status)) &&
            !handledBillIds.has(String(sb.Ma || sb.id))
          )
          bfBill = candidates.find(sb => String(sb.CustomerId1 || '') === String(child.id)) || candidates[0] || null
        } else if (!isServiceDateInStay(dStr, room.checkIn, room.checkOut, isStayDayUse)) {
          return
        }

        if (bfBill) {
          const bId = String(bfBill.Ma || bfBill.id)
          handledBillIds.add(bId)
          const qty = Number(bfBill.Quantity) || 1
          const bAmt = Number(bfBill.Amount) || 0
          list.push({
            id: `child-bf-bill-${bId}`,
            service_date: dStr,
            service_name: getHotelServiceName(bfBill.ServiceId || bfCode, bfName),
            service_code: bfBill.ServiceId || bfCode,
            quantity: qty,
            rate: qty > 0 ? bAmt / qty : bAmt,
            // Dòng 488: bill ăn sáng trẻ em gửi Master (không có phòng đích) hiển thị GIT.
            is_room: !!(bfBill.RentalRoomId2 ?? bfBill.rentalRoomId2),
            is_child_breakfast: true,
            from_bill: true,
            bill_ref: bfBill
          })
        } else if (!isPastNight) {
          list.push({
            id: `child-bf-${d.id}`,
            service_date: dStr,
            service_name: bfName,
            service_code: bfCode,
            quantity: 1,
            rate: amt,
            is_room: d.is_room !== false && d.is_room !== 0,
            is_child_breakfast: true,
            child_breakfast_detail_id: d.id,
            child_id: d.booking_child_id || child.id,
            child_name: child.full_name || '',
            svc_ref: d
          })
        }
      })
    })
  }

  // 4. Các dịch vụ bổ sung tự động theo BK (khác RM, EB) theo chuẩn fun_052:
  // - Chỉ duyệt qua các dịch vụ đã được setup trong BK (room.services).
  // - Ngày quá khứ (< sysDate): Chỉ lấy từ hóa đơn service_bills (SP3000) có mã dịch vụ khớp với mã dịch vụ đã setup trong BK (INNER JOIN SP2102).
  // - Ngày hiện tại/tương lai (>= sysDate): Lấy theo dự kiến từ room.services, chỉ trong giai đoạn ở
  //   [ngày đến, ngày đi). Dòng ngoài giai đoạn vẫn giữ trong DB để gia hạn lại (SP2102).
  // - Chế độ detail: mã phụ thu ăn sáng trẻ chỉ hiển thị theo chi tiết ăn sáng (mục 3).
  // - TUYỆT ĐỐI KHÔNG LẤY các dịch vụ tự post tay tại hóa đơn (minibar, giặt là,...) không có trong setup BK.
  const isDetailBreakfastMode = normalizeChildBreakfastConfig(childBreakfastConfig.value).detailMode
  const setupServices = (room.services || []).filter(svc => {
    const code = String(svc.service_code || '').toUpperCase()
    if (['RM', 'ROOM_CHARGE', 'EB'].includes(code)) return false
    // Chế độ detail: dòng phụ thu cũ trong booking_room_services chỉ còn hiện ở ngày
    // không có chi tiết ăn sáng (khớp với bill sẽ post), ngày có chi tiết thì bỏ qua.
    if (isChildBreakfastCode(code, childBreakfastConfig.value) || code === 'BD') {
      return !isDetailBreakfastMode || !detailChargeDates.has(parseApiDate(svc.service_date || ''))
    }
    return true
  })

  if (setupServices.length > 0) {
    setupServices.forEach(svc => {
      const dStr = parseApiDate(svc.service_date || '')
      if (!dStr) return
      const isPastNight = sysDate ? (dStr < sysDate) : false
      const isPostedSetup = Number(svc.is_posted) === 1 || !!svc.service_bill_id
      const serviceName = getHotelServiceName(svc.service_code, getChildBreakfastDisplayName(svc))
      const isBreakfastSetup = isChildBreakfastCode(svc.service_code, childBreakfastConfig.value)

      if (isPastNight) {
        // Quá khứ: Chỉ lấy khi có hóa đơn trong service_bills (SP3000) khớp mã dịch vụ
        const matchingBill = (room.serviceBills || []).find(sb =>
          (String(sb.ServiceId || '').toUpperCase() === String(svc.service_code || '').toUpperCase() ||
           (svc.service_bill_id && String(sb.Ma || sb.id) === String(svc.service_bill_id))) &&
          getBillRecordDateStr(sb) === dStr &&
          Number(sb.Edit) !== 1 && ![3, 4].includes(Number(sb.Status)) &&
          !handledBillIds.has(String(sb.Ma || sb.id))
        )
        if (matchingBill) {
          const bId = String(matchingBill.Ma || matchingBill.id)
          handledBillIds.add(bId)
          const qty = Number(matchingBill.Quantity) || 1
          const amt = Number(matchingBill.Amount) || 0
          list.push({
            id: `service-bill-${bId}`,
            service_date: dStr,
            service_name: getHotelServiceName(matchingBill.ServiceId || svc.service_code, serviceName),
            service_code: svc.service_code,
            quantity: qty,
            rate: qty > 0 ? amt / qty : amt,
            is_room: svc.is_room !== 0,
            is_child_breakfast: isBreakfastSetup,
            from_bill: true,
            bill_ref: matchingBill
          })
        }
      } else {
        // Hôm nay & Tương lai: Lấy theo dự kiến đã setup trong BK (trong giai đoạn ở)
        if (!isPostedSetup && !isServiceDateInStay(dStr, room.checkIn, room.checkOut, isStayDayUse)) return
        // Dòng 351: giá sửa sau khi dịch vụ đã post nằm ở dòng kế hoạch chưa post cùng mã/ngày.
        // Gộp vào dòng đã post: hiện giá mới kèm số tiền bill đã chạy, không cộng hai lần.
        const { hidden, pendingPlan } = resolvePostedServicePlan(svc, setupServices, s => parseApiDate(s.service_date || ''))
        if (hidden) return
        list.push({
          id: svc.id,
          service_date: dStr,
          service_name: serviceName,
          service_code: svc.service_code,
          quantity: svc.quantity ?? 1,
          rate: pendingPlan ? (Number(pendingPlan.rate) || 0) : (svc.rate || 0),
          billed_rate: pendingPlan ? (Number(svc.rate) || 0) : undefined,
          pending_rate: pendingPlan ? (Number(pendingPlan.rate) || 0) : null,
          is_room: svc.is_room !== 0,
          is_child_breakfast: isBreakfastSetup,
          svc_ref: pendingPlan || svc
        })
      }
    })
  }

  // Dòng 307: phòng đã chuyển đi vẫn hiện bill phụ thu ăn sáng trẻ của các đêm đã ở.
  if (room.bookingRoomStatus === 100) {
    findMovedRoomChildBreakfastBills(room.serviceBills, isChildBreakfastBill, handledBillIds).forEach(bfBill => {
      const bId = String(bfBill.Ma ?? bfBill.id)
      handledBillIds.add(bId)
      const qty = Number(bfBill.Quantity) || 1
      const amount = Number(bfBill.Amount) || 0
      list.push({
        id: `child-bf-bill-${bId}`,
        service_date: getBillRecordDateStr(bfBill),
        service_name: getHotelServiceName(bfBill.ServiceId || bfCode, bfName),
        service_code: bfBill.ServiceId || bfCode,
        quantity: qty,
        rate: qty > 0 ? amount / qty : amount,
        is_room: !!(bfBill.RentalRoomId2 ?? bfBill.rentalRoomId2),
        is_child_breakfast: true,
        from_bill: true,
        bill_ref: bfBill,
      })
    })
  }

  // SẮP XẾP THEO NGÀY (ASC). Cùng ngày: ROOM_CHARGE/RM/ER -> EB -> Ăn sáng trẻ -> Dịch vụ khác
  list.sort((a, b) => {
    const dateA = a.service_date || ''
    const dateB = b.service_date || ''
    if (dateA !== dateB) {
      return dateA.localeCompare(dateB)
    }
    const orderPriority = (row) => {
      const code = row.service_code
      if (code === 'ROOM_CHARGE' || code === 'RM' || code === 'ER') return 1
      if (code === 'EB') return 2
      if (row.is_child_breakfast || code === 'BD') return 3
      return 4
    }
    return orderPriority(a) - orderPriority(b)
  })

  return list
}

function getRoomChargeTotal(room) {
  if (!room) return 0
  return calculateChargeableServiceTotals(getRoomDisplayServices(room)).roomCharge
}

function getRoomExtraBedTotal(room) {
  if (!room) return 0
  return calculateChargeableServiceTotals(getRoomDisplayServices(room)).extraBed
}

function getServicesTotal(room) {
  if (!room) return 0
  return calculateChargeableServiceTotals(getRoomDisplayServices(room)).services
}
function getRoomExtraBedQty(room) {
  if (!room) return 0
  if (room.extraBedQty !== undefined && room.extraBedQty !== null && room.extraBedQty !== '') {
    return Number(room.extraBedQty) || 0
  }
  if (room.dailyExtraBeds && Array.isArray(room.dailyExtraBeds) && room.dailyExtraBeds.length > 0) {
    const maxQty = Math.max(...room.dailyExtraBeds.map(d => Number(d.quantity) || 0))
    if (maxQty > 0) return maxQty
  }
  if (room.services && Array.isArray(room.services)) {
    const ebServices = room.services.filter(s => s.service_code === 'EB')
    if (ebServices.length > 0) {
      const maxQty = Math.max(...ebServices.map(s => Number(s.quantity) || 0))
      if (maxQty > 0) return maxQty
    }
  }
  return 0
}

function calculateRoomTotal(room) {
  if (!room) return 0
  return calculateChargeableServiceTotals(getRoomDisplayServices(room)).total
}


function handleDragStart(key) {
  draggedColKey.value = key
}

function handleDrop(targetKey) {
  if (!draggedColKey.value || draggedColKey.value === targetKey) return
  const fromIdx = columns.value.findIndex(c => c.key === draggedColKey.value)
  const toIdx = columns.value.findIndex(c => c.key === targetKey)
  if (fromIdx !== -1 && toIdx !== -1) {
    const [moved] = columns.value.splice(fromIdx, 1)
    columns.value.splice(toIdx, 0, moved)
  }
  draggedColKey.value = null
}

// ==================== COMPUTEDS ====================
const activeTab = computed(() => tabs.value.find(t => t.id === activeTabId.value))
// Dòng 336: đăng ký đã checkout vẫn sửa trên modal thông tin đăng ký thường (không còn màn hình riêng).
const isCheckedOutEdit = computed(() => isEditModal.value && Number(activeTab.value?.status) === 2)
// Dòng 433: đăng ký đã hủy vẫn xem được thông tin nhưng không cho chỉnh sửa.
const isModalReadonly = computed(() => isEditModal.value && isRegistrationReadonly(activeTab.value?.status))

const isCancelledBooking = computed(() => {
  const tab = activeTab.value
  if (!tab) return false
  const rooms = tab.rooms || []
  return Number(tab.status) === 3 || (rooms.length > 0 && rooms.every(room => Number(room.bookingRoomStatus) === 3))
})

const isInlineEditLocked = computed(() => {
  const tab = activeTab.value
  if (!tab) return false
  if (isCancelledBooking.value) return true
  if (Number(tab.status) !== 1) return false

  const rooms = tab.rooms || []
  const hasEditableRoom = rooms.some(room => Number(room.bookingRoomStatus) === 0)
  return rooms.length > 0 && !hasEditableRoom
})

function isRoomEditLocked(room) {
  // Checked-in, checked-out, cancelled and moved rows are persisted history or
  // current stay records. No-show rows stay clickable so the restore/charge
  // actions can still target them; their mutation handlers remain guarded.
  return isEditing.value && [1, 2, 3, 100].includes(Number(room?.bookingRoomStatus))
}

watch(isInlineEditLocked, (locked) => {
  if (locked && isEditing.value) {
    const tab = activeTab.value
    isEditing.value = false
    restoreTabFromBackup(tab)
  }
})

const isCheckInDisabled = computed(() => {
  const tab = activeTab.value
  if (!tab || !tab.rooms || tab.rooms.length === 0) return true

  const selected = tab.rooms.filter(r => selectedRows.value.includes(r.id))
  if (selected.length > 0) {
    return selected.every(r => r.bookingRoomStatus === 1)
  }
  
  const targetList = tab.rooms.filter(r => r.roomNumber)
  if (targetList.length === 0) return true
  
  return targetList.every(r => r.bookingRoomStatus === 1)
})

const hasNoshowRoomSelected = computed(() => {
  const tab = activeTab.value
  if (!tab || !tab.rooms || tab.rooms.length === 0) return false

  const selected = tab.rooms.filter(r => selectedRows.value.includes(r.id))
  return selected.length > 0 && selected.every(r => Number(r.bookingRoomStatus) === 4)
})

const bookingContext = computed(() => {
  // The main registration tab must remain on the last saved snapshot while
  // the edit modal is open. Modal-only state is read directly from modalForm.
  return activeTab.value
})

const isAllRoomsNoshow = computed(() => {
  const tab = bookingContext.value
  if (!tab || !tab.rooms || tab.rooms.length === 0) return false
  return tab.rooms.every(r => Number(r.bookingRoomStatus) === 4)
})

const filteredActiveRooms = computed(() => {
  const tab = bookingContext.value
  if (!tab || !tab.rooms) return []
  let list = tab.rooms

  // Section 15: Trường hợp booking đang active (status in 0, 1, 2, 4) thì ẩn các phòng hủy (status 3).
  // Chỉ khi nào booking tình trạng 3 đã hủy, thì mới show hết các phòng đã hủy của booking lên hệ thống.
  const bookingStatus = Number(tab.status ?? 0)
  if (bookingStatus !== 3) {
    list = list.filter(r => Number(r.bookingRoomStatus) !== 3)
  }

  if (selectedServiceFilter.value && selectedServiceFilter.value !== 'all') {
    list = list.filter(r => r.services && r.services.some(s => s.service_code === selectedServiceFilter.value))
  }

  if (searchQuery.value) {
    const q = searchQuery.value.toLowerCase()
    list = list.filter(r =>
      r.type.toLowerCase().includes(q) ||
      r.guestName.toLowerCase().includes(q) ||
      (r.roomNumber && r.roomNumber.toLowerCase().includes(q))
    )
  }

  return list
})

const selectRangeVal = computed({
  get() {
    const tab = bookingContext.value
    if (!tab) return 0
    return tab.rooms.filter(r => selectedRows.value.includes(r.id)).length
  },
  set(val) {
    const tab = bookingContext.value
    if (!tab) return
    const rooms = tab.rooms
    const countToSelect = Math.min(Number(val), rooms.length)
    const newSelected = []
    for (let i = 0; i < countToSelect; i++) newSelected.push(rooms[i].id)
    selectedRows.value = newSelected
  }
})

const roomsTotalSummary = computed(() => {
  const tab = bookingContext.value
  if (!tab) return { count: 0, priceSum: 0, adults: 0, babies: 0, children: 0, extraBedQty: 0, extraBed: 0, total: 0 }
  // Dòng 482: phòng chuyển (100) vẫn cộng tiền đã ở vào tổng nhưng không đếm phòng/khách; phòng hủy (3) bỏ qua.
  return summarizeRoomTotals(filteredActiveRooms.value, {
    chargeTotal: getRoomChargeTotal,
    extraBedQty: getRoomExtraBedQty,
    extraBedTotal: getRoomExtraBedTotal,
    roomTotal: calculateRoomTotal,
  })
})

const activeTabStatusName = computed(() => {
  const tab = bookingContext.value
  if (!tab) return '—'
  if (tab.registrationStatusId) {
    const s = registrationStatuses.value.find(rs => Number(rs.booking_status_id) === Number(tab.registrationStatusId))
    if (s) return s.name
  }
  return tab.statusLabel || '—'
})

const allocationsSummary = computed(() => {
  let availSum = 0
  let qtySum = 0
  let adultSum = 0
  let babySum = 0
  let childSum = 0
  
  if (roomAddDraft.value) {
    roomAddDraft.value.forEach(row => {
      availSum += Number(row.availableRooms) || 0
      qtySum += Number(row.quantity) || 0
      adultSum += Number(row.adults) || 0
      babySum += Number(row.babies) || 0
      childSum += Number(row.children) || 0
    })
  }

  return {
    count: roomAddDraft.value?.length || 0,
    availableRooms: availSum,
    quantity: qtySum,
    adults: adultSum,
    babies: babySum,
    children: childSum
  }
})

function getRoomStatusGroupName(status) {
  const s = Number(status)
  if (s === 1) return 'Đang ở'
  if (s === 2) return 'Đã trả phòng'
  if (s === 3) return 'Hủy phòng'
  if (s === 4) return 'No Show'
  if (s === 100) return 'Phòng chuyển'
  return 'Đăng ký'
}

function getStatusOrderAndName(status) {
  const s = Number(status)
  if (s === 0)   return { order: 0, name: 'Đăng ký' }
  if (s === 1)   return { order: 1, name: 'Đang ở' }
  if (s === 2)   return { order: 2, name: 'Phòng đi' }
  if (s === 3)   return { order: 3, name: 'Hủy' }
  if (s === 100) return { order: 4, name: 'Phòng chuyển' }
  if (s === 4)   return { order: 5, name: 'Khách không đến' }
  return { order: 6, name: 'Khác' }
}

const roomSortField = ref(null)
const roomSortOrder = ref('asc')

function handleSortRoomColumn(colKey) {
  if (!['checkIn', 'checkOut', 'roomNumber'].includes(colKey)) return
  if (roomSortField.value === colKey) {
    if (roomSortOrder.value === 'asc') {
      roomSortOrder.value = 'desc'
    } else {
      roomSortField.value = null
      roomSortOrder.value = 'asc'
    }
  } else {
    roomSortField.value = colKey
    roomSortOrder.value = 'asc'
  }
}

function sortRoomList(rooms) {
  if (!roomSortField.value) {
    return rooms.sort((a, b) => {
      const idA = String(a.bookingRoomId || a.id || '')
      const idB = String(b.bookingRoomId || b.id || '')
      return idA.localeCompare(idB, undefined, { numeric: true, sensitivity: 'base' })
    })
  }
  const field = roomSortField.value
  const factor = roomSortOrder.value === 'asc' ? 1 : -1
  return rooms.sort((a, b) => {
    let valA = a[field] ?? ''
    let valB = b[field] ?? ''
    if (field === 'roomNumber') {
      if (!valA && valB) return 1
      if (valA && !valB) return -1
      if (!valA && !valB) return 0
      return factor * String(valA).localeCompare(String(valB), undefined, { numeric: true, sensitivity: 'base' })
    }
    if (field === 'checkIn' || field === 'checkOut') {
      const dateA = String(valA).split('T')[0]
      const dateB = String(valB).split('T')[0]
      return factor * dateA.localeCompare(dateB)
    }
    return factor * String(valA).localeCompare(String(valB), undefined, { numeric: true, sensitivity: 'base' })
  })
}

function formatTimeHHmm(val) {
  if (!val) return ''
  const s = String(val).trim()
  return s.length >= 5 ? s.slice(0, 5) : s
}

// Grouped by room type (always) - Returns sorted array
const groupedRooms = computed(() => {
  const tab = bookingContext.value
  if (!tab || !tab.rooms) return []
  const groupsMap = {}
  filteredActiveRooms.value.forEach(room => {
    const key = (isEditing.value ? room.initialType : null) || room.type || 'Khác'
    if (!groupsMap[key]) groupsMap[key] = []
    groupsMap[key].push(room)
  })

  const groupsList = Object.keys(groupsMap).map(typeName => {
    const rooms = groupsMap[typeName]
    sortRoomList(rooms)

    const firstRoom = rooms[0]
    const classId = firstRoom ? ((isEditing.value ? firstRoom.initialRoomClassId : null) || firstRoom.roomClassId) : null
    const rc = roomClasses.value.find(c => c.id === classId || c.name === typeName || c.code === typeName)
    const order = rc ? (rc.orders !== undefined ? Number(rc.orders) : 0) : 9999

    return {
      typeName,
      order,
      rooms
    }
  })

  if (roomSortField.value) {
    const factor = roomSortOrder.value === 'asc' ? 1 : -1
    groupsList.sort((a, b) => {
      const roomA = a.rooms[0]
      const roomB = b.rooms[0]
      if (!roomA && !roomB) return 0
      if (!roomA) return 1
      if (!roomB) return -1
      let valA = roomA[roomSortField.value] ?? ''
      let valB = roomB[roomSortField.value] ?? ''
      if (roomSortField.value === 'roomNumber') {
        if (!valA && valB) return 1
        if (valA && !valB) return -1
        if (!valA && !valB) return 0
        return factor * String(valA).localeCompare(String(valB), undefined, { numeric: true, sensitivity: 'base' })
      }
      if (roomSortField.value === 'checkIn' || roomSortField.value === 'checkOut') {
        const dateA = String(valA).split('T')[0]
        const dateB = String(valB).split('T')[0]
        return factor * dateA.localeCompare(dateB)
      }
      return factor * String(valA).localeCompare(String(valB), undefined, { numeric: true, sensitivity: 'base' })
    })
  } else {
    groupsList.sort((a, b) => a.order - b.order || a.typeName.localeCompare(b.typeName))
  }
  return groupsList
})

// Whether any room status headers are shown (Always show status headers)
const hasStatusGroups = computed(() => true)

// Build nested: Returns sorted array of status groups, each containing typeGroups sorted by room class order
const groupedRoomsNested = computed(() => {
  const tab = bookingContext.value
  if (!tab || !tab.rooms) return []
  
  const statusGroupsMap = {}
  filteredActiveRooms.value.forEach(room => {
    const { order: statusOrder, name: statusName } = getStatusOrderAndName(room.bookingRoomStatus)
    if (!statusGroupsMap[statusOrder]) {
      statusGroupsMap[statusOrder] = {
        statusOrder,
        statusName,
        typeGroupsMap: {}
      }
    }
    const typeKey = (isEditing.value ? room.initialType : null) || room.type || 'Khác'
    if (!statusGroupsMap[statusOrder].typeGroupsMap[typeKey]) {
      statusGroupsMap[statusOrder].typeGroupsMap[typeKey] = []
    }
    statusGroupsMap[statusOrder].typeGroupsMap[typeKey].push(room)
  })

  const sortedStatusGroups = Object.values(statusGroupsMap).map(statusGroup => {
    const typeGroupsList = Object.keys(statusGroup.typeGroupsMap).map(typeName => {
      const rooms = statusGroup.typeGroupsMap[typeName]
      sortRoomList(rooms)

      const firstRoom = rooms[0]
      const classId = firstRoom ? ((isEditing.value ? firstRoom.initialRoomClassId : null) || firstRoom.roomClassId) : null
      const rc = roomClasses.value.find(c => c.id === classId || c.name === typeName || c.code === typeName)
      const order = rc ? (rc.orders !== undefined ? Number(rc.orders) : 0) : 9999

      return {
        typeName,
        order,
        rooms
      }
    })

    // Sort type groups
    if (roomSortField.value) {
      const factor = roomSortOrder.value === 'asc' ? 1 : -1
      typeGroupsList.sort((a, b) => {
        const roomA = a.rooms[0]
        const roomB = b.rooms[0]
        if (!roomA && !roomB) return 0
        if (!roomA) return 1
        if (!roomB) return -1
        let valA = roomA[roomSortField.value] ?? ''
        let valB = roomB[roomSortField.value] ?? ''
        if (roomSortField.value === 'roomNumber') {
          if (!valA && valB) return 1
          if (valA && !valB) return -1
          if (!valA && !valB) return 0
          return factor * String(valA).localeCompare(String(valB), undefined, { numeric: true, sensitivity: 'base' })
        }
        if (roomSortField.value === 'checkIn' || roomSortField.value === 'checkOut') {
          const dateA = String(valA).split('T')[0]
          const dateB = String(valB).split('T')[0]
          return factor * dateA.localeCompare(dateB)
        }
        return factor * String(valA).localeCompare(String(valB), undefined, { numeric: true, sensitivity: 'base' })
      })
    } else {
      typeGroupsList.sort((a, b) => a.order - b.order || a.typeName.localeCompare(b.typeName))
    }

    return {
      statusOrder: statusGroup.statusOrder,
      statusName: statusGroup.statusName,
      typeGroups: typeGroupsList
    }
  })

  // Sort status groups by statusOrder ascending (0 -> 1 -> 2 -> 3 -> 4)
  sortedStatusGroups.sort((a, b) => a.statusOrder - b.statusOrder)
  return sortedStatusGroups
})

function toggleGroupCollapse(typeName) {
  if (collapsedSections.value[typeName] === undefined) {
    collapsedSections.value[typeName] = true
  } else {
    collapsedSections.value[typeName] = !collapsedSections.value[typeName]
  }
}

function syncRoomsToAllocations(tab) {
  if (!tab.roomAllocations || !tab.rooms) return tab.roomAllocations
  return tab.roomAllocations.map(alloc => {
    // Quantity is the target number of current rooms. Cancelled, no-show and
    // moved rows stay in the tab for history but are never sent as demand.
    const matchingRooms = allocationCandidateRooms(tab.rooms, alloc.roomClassId)
    const roomsDetail = matchingRooms.map(r => ({
      roomClassId: r.roomClassId,
      roomNumber: r.roomNumber || '',
      rateCode: (r.rateCode && r.rateCode !== 'Vui lòng chọn giá phòng') ? r.rateCode : null,
      guestName: r.guestName || '',
      adults: Number(r.adults) || 2,
      babies: Number(r.babies) || 0,
      children: Number(r.children) || 0,
      breakfast: r.breakfast !== undefined ? !!r.breakfast : true,
      extraBedPrice: Number(r.extraBedQty) > 0 ? (Number(r.extraBedPrice) || 0) : 0,
      extraBedQty: Number(r.extraBedQty) || 0,
      hourly: !!r.hourly && (r.checkIn === r.checkOut),
      is_day_use: !!r.hourly && (r.checkIn === r.checkOut),
      arrivalTime: r.arrivalTime || standardCheckInTime.value,
      hoursOut: r.hoursOut || standardCheckOutTime.value,
      isPreassigned: !!r.isPreassigned,
      initialRoomClass: r.initialRoomClass || '',
      transferredFrom: r.transferredFrom || '',
      roomStatus: r.roomStatus || 'Sạch',
      allotmentCode: r.allotmentCode || '',
      roomCode: r.roomCode || '',
      bookingRoomId: r.bookingRoomId || null,
      // Dòng 497: nâng hạng chọn theo từng phòng ở lưới phòng
      upgradeClassId: r.upgradeClassId || null,
      total: Number(r.total) || 0,
      price: r.price ?? alloc.price ?? 0,
      basePrice: r.basePrice ?? alloc.basePrice ?? alloc.price ?? 0,
      discountType: r.discountType || alloc.discountType || 'down',
      discountValue: r.discountValue !== undefined ? r.discountValue : (alloc.discountValue || 0),
      discountUnit: r.discountUnit || alloc.discountUnit || 'percent',
      arrivalDate: r.checkIn || tab.checkIn,
      departureDate: r.checkOut || tab.checkOut,
      nights: (Number.isFinite(Number(r.nights)) && Number(r.nights) >= 0) ? Number(r.nights) : 1,
      dailyRoomPrices: r.dailyRoomPrices || null,
      // Dòng 397: giá sửa tay ở dòng phòng được giữ, không tính lại theo mã giá.
      manualRateOverride: !!r._manualRate,
      // Dòng 526 (note 03/12): đổi loại phòng mà chưa chọn lại mã giá -> giữ mã giá và giá đã chốt.
      keepAgreedRate: !!r._preserveAgreedRate,
      dailyExtraBeds: (r.dailyExtraBeds || []).map(d => ({
        ...d,
        dateStr: parseApiDate(d.dateStr || d.date || ''),
        date: parseApiDate(d.dateStr || d.date || ''),
      })),
      services: (r.services || []).map(s => ({
        ...s,
        service_date: parseApiDate(s.service_date || '')
      })),
    }))
    return {
      ...alloc,
      quantity: matchingRooms.length,
      rooms: roomsDetail,
    }
  })
}

// ==================== LIFECYCLE ====================
onMounted(async () => {
  document.addEventListener('click', handleGlobalClick)
  window.addEventListener('booking-updated', handleBookingUpdatedEvent)
  window.addEventListener('deposit-updated', loadBookings)
  window.addEventListener('hotel-config-updated', handleHotelConfigUpdated)
  const bc = getPmsBroadcastChannel()
  if (bc) bc.addEventListener('message', handleBookingUpdatedBroadcast)
  // Dòng 400: máy khác gán số phòng thì danh sách phòng trống cũng phải tải lại.
  if (echo) echo.channel('pms-channel').listen('.reservation.updated', handleReservationUpdatedEcho)
  const cachedDropdowns = readScreenCache(authStore, DROPDOWNS_CACHE)
  const cachedBookings = readScreenCache(authStore, BOOKINGS_CACHE)
  const fromCache = Boolean(cachedDropdowns && cachedBookings)
  try {
    isLoading.value = !fromCache
    await Promise.all(fromCache
      ? [loadDropdowns({ cached: cachedDropdowns }), loadBookings({ cached: cachedBookings })]
      : [loadDropdowns(), loadBookings()])
    hydrateLoadedRateCodePrices()
    
    const initialCode = route.query.bookingCode || route.query.edit_id || route.query.booking_code || route.query.booking_id || route.query.edit_code
    if (initialCode) {
      await openBookingModalByCode(initialCode)
      syncUrlBookingCode(initialCode)
      await openDepositFromQuery()
      await openNotificationFromQuery()
    } else if (route.query.action === 'new' || route.query.newBooking === 'true' || route.query.roomNumber) {
      await handleAddTabClick()
    }
    await openGlobalSearchFromQuery()
  } catch (err) {
    console.error('Lỗi khi khởi tạo dữ liệu trang:', err)
  } finally {
    isLoading.value = false
  }
  if (fromCache) refreshCachedRegistration().catch(console.error)
})

// Sau khi dựng màn từ bản nhớ thì tải mới ngầm; đang sửa hoặc đang mở form thì không thay dữ liệu dưới tay người dùng.
async function refreshCachedRegistration() {
  await loadDropdowns()
  if (isEditing.value || isModalOpen.value || tabs.value.some(tab => !tab.dbId)) return
  await loadBookings()
  hydrateLoadedRateCodePrices()
}

function handleTabsWheel(e) {
  if (e.deltaY) {
    e.currentTarget.scrollLeft += e.deltaY
  }
}

const lastNotifiedBookingDbId = ref(null)

async function loadActiveBookingNotifications(tab = activeTab.value, force = false) {
  if (!tab?.dbId) {
    activeBookingNotificationsTimers.forEach(clearTimeout)
    activeBookingNotificationsTimers = []
    activeBookingNotifications.value = []
    isActiveBookingNotificationsOpen.value = false
    lastNotifiedBookingDbId.value = null
    return
  }

  // Nếu không force và vẫn đang ở cùng 1 booking (đã hiển thị thông báo rồi), không trigger lại
  if (!force && lastNotifiedBookingDbId.value === tab.dbId && isActiveBookingNotificationsOpen.value === false) {
    return
  }

  activeBookingNotificationsTimers.forEach(clearTimeout)
  activeBookingNotificationsTimers = []
  lastNotifiedBookingDbId.value = tab.dbId

  try {
    const res = await fetchActiveBookingNotifications(tab.dbId, systemDate.value)
    activeBookingNotifications.value = res.data?.data || []
    isActiveBookingNotificationsOpen.value = activeBookingNotifications.value.length > 0
    activeBookingNotifications.value.forEach((notice, index) => {
      activeBookingNotificationsTimers.push(setTimeout(() => dismissActiveBookingNotification(notice.id), 12000 + index * 500))
    })
  } catch (err) {
    // Không chặn việc mở booking nếu API thông báo tạm thời không khả dụng.
    console.warn('Không thể tải thông báo booking:', err)
  }
}

function dismissActiveBookingNotification(notificationId) {
  activeBookingNotifications.value = activeBookingNotifications.value.filter(notice => notice.id !== notificationId)
  isActiveBookingNotificationsOpen.value = activeBookingNotifications.value.length > 0
}

function notificationRoomLabel(notification) {
  if (notification.scope_type === 'booking') return `Booking ${activeTab.value?.id || ''}`
  const ids = notification.booking_room_ids || []
  const numbers = ids.map(id => activeTab.value?.rooms?.find(room => String(room.bookingRoomId || room.id) === String(id))?.roomNumber || id)
  return `Phòng: ${numbers.join(', ')}`
}

onBeforeUnmount(() => {
  if (saveColumnsTimer) {
    clearTimeout(saveColumnsTimer)
    authStore.updateUserSettings({
      visible_columns: {
        create_registration: JSON.parse(JSON.stringify(visibleColumns.value))
      },
      column_order: {
        create_registration_rooms: JSON.parse(JSON.stringify(roomsColumnOrder.value))
      }
    }).catch(() => {})
  }
  activeBookingNotificationsTimers.forEach(clearTimeout)
  document.removeEventListener('click', handleGlobalClick)
  window.removeEventListener('booking-updated', handleBookingUpdatedEvent)
  if (echo) echo.channel('pms-channel').stopListening('.reservation.updated', handleReservationUpdatedEcho)
  clearTimeout(reservationEchoTimer)
  clearTimeout(vacantRoomsRefreshTimer)
  window.removeEventListener('deposit-updated', loadBookings)
  window.removeEventListener('hotel-config-updated', handleHotelConfigUpdated)
  if (pmsBc) {
    pmsBc.removeEventListener('message', handleBookingUpdatedBroadcast)
    pmsBc.close()
    pmsBc = null
  }
})

// Dòng 502: trang nằm trong sơ đồ phòng được KeepAlive giữ lại. Khi đang ẩn (đã chuyển màn hình/module)
// không được mở booking theo route hay tự sửa URL, tránh trang đang hiển thị bị tải lại 2 lần hoặc mất mã đăng ký.
onDeactivated(() => {
  pageActive = false
  // Dòng 527: modal tìm kiếm BK được Teleport ra body nên không tự ẩn theo trang bị KeepAlive giữ ẩn;
  // phải đóng khi rời màn hình, nếu không nó nằm đè lên giao diện module/Portal.
  isGlobalSearchOpen.value = false
})
onActivated(() => {
  if (pageActive) return
  pageActive = true
  handleRouteQuery(route.query)
})

watch(() => route.query, (newQuery) => {
  if (!pageActive) return
  return handleRouteQuery(newQuery)
}, { deep: true })

async function handleRouteQuery(newQuery) {
  const targetCode = newQuery.bookingCode || newQuery.edit_id || newQuery.booking_code || newQuery.booking_id || newQuery.edit_code
  if (targetCode) {
    const isAlreadyActive = activeTab.value && (
      String(activeTab.value.id) === String(targetCode) ||
      String(activeTab.value.bookingCode) === String(targetCode) ||
      String(activeTab.value.dbId) === String(targetCode)
    )
    if (!isAlreadyActive) {
      await openBookingModalByCode(targetCode)
    }
    if (newQuery.edit_id || newQuery.booking_code || newQuery.booking_id || newQuery.edit_code) {
      syncUrlBookingCode(targetCode)
    }
    await openDepositFromQuery()
    await openNotificationFromQuery()
    nextTick(() => {
      loadActiveBookingNotifications()
    })
  } else if (newQuery.action === 'new' || newQuery.newBooking === 'true' || newQuery.roomNumber) {
    await handleAddTabClick()
  }
  await openGlobalSearchFromQuery()
}

watch(activeTabId, (newId, oldId) => {
  if (newId !== oldId) {
    selectedRows.value = []
    // Dòng 537: đổi sang đăng ký khác thì đóng chi tiết phòng đang xổ.
    expandedRooms.value = []
    loadActiveBookingNotifications()
    if (activeTab.value?.dbId) {
      setLastActiveBookingId(activeTab.value.dbId)
      syncUrlBookingCode(activeTab.value.bookingCode || activeTab.value.id)
    } else if (activeTab.value?.id === 'NEW_BOOKING') {
      setLastActiveBookingId('NEW_BOOKING')
      syncUrlBookingCode(null)
    } else if (!activeTab.value) {
      syncUrlBookingCode(null)
    }
  }
})

async function loadDropdowns(options) {
  try {
    diagnosticErrors.value = []
    const data = options?.cached || (await fetchBookingInitDropdowns()).data?.data || {}
    if (!options?.cached && data.room_classes?.length) writeScreenCache(authStore, DROPDOWNS_CACHE, data)

    markets.value              = data.markets || []
    customerSources.value      = data.customer_sources || []
    bookers.value              = data.bookers || []
    companies.value            = (data.companies || []).filter(c => c.is_active || c.is_active === undefined)
    paymentMethods.value       = data.payment_methods || []
    // The booking stores the business status code. A catalogue row without a
    // code cannot be selected or resolved safely after the status cutover.
    registrationStatuses.value = (data.registration_statuses || []).filter(status =>
      status.booking_status_id !== null
      && status.booking_status_id !== undefined
      && status.booking_status_id !== ''
    )
    users.value                = (data.users || []).filter(u => u.is_active_user !== false && u.is_active_user !== 0)
    roomClasses.value          = (data.room_classes || []).filter(c => c.is_active !== false)
    roomForms.value            = data.room_forms || []
    roomRateCodes.value        = data.room_rate_codes || []
    servicePackages.value       = data.service_packages || []
    currenciesList.value       = data.currencies || []
    hotelServicesList.value    = data.hotel_services || []
    if (data.child_breakfast) childBreakfastConfig.value = data.child_breakfast
    bookingCapabilities.value = data.booking_capabilities || {}
    hotelSettings.value        = data.hotel_settings || {}

    if (data.system_date && data.system_date.system_date) {
      systemDate.value = parseApiDate(data.system_date.system_date)
      authStore.setSystemDate(systemDate.value)
    } else if (data.system_time) {
      systemDate.value = parseApiDate(data.system_time)
      authStore.setSystemDate(systemDate.value)
    } else {
      systemDate.value = ''
    }

    // Empty list checks
    if (roomClasses.value.length === 0) {
      diagnosticErrors.value.push("Room Classes API returned 0 active room classes.")
    }
    if (users.value.length === 0) {
      diagnosticErrors.value.push("Users API returned 0 users.")
    }
    if (registrationStatuses.value.length === 0) {
      diagnosticErrors.value.push("Registration Statuses API returned 0 statuses.")
    }
  } catch (err) {
    console.error('Error loading dropdowns:', err)
    diagnosticErrors.value.push(`Uncaught loadDropdowns error: ${err.message}`)
  }
}

async function refreshRoomRateCodes() {
  const refreshVersion = ++roomRateCodesRefreshVersion
  try {
    const res = await http.get('/room-rate-codes', {
      params: { _refresh: Date.now() },
    })
    // Several room-level and allocation-level selectors can refresh this list
    // concurrently. Only the newest response may replace the shared options.
    if (refreshVersion === roomRateCodesRefreshVersion) {
      roomRateCodes.value = res.data?.data || res.data || []
    }
    return true
  } catch (err) {
    console.error('Không thể tải lại Rate Code:', err)
    if (refreshVersion === roomRateCodesRefreshVersion) {
      uiStore.showToast('Không thể tải lại dữ liệu Mã giá phòng.', 'error')
    }
    return false
  }
}

function externalBookingId(value) {
  if (value === undefined || value === null || value === '') return null
  return String(value)
}

// Dòng 400: tab đang sửa BK mà tab khác vừa lưu chính BK đó thì dữ liệu đang
// sửa đã cũ (vd dòng hiện "Chọn phòng" nhưng thực tế đã gán 307). Không tự ghi
// đè thay đổi chưa lưu, nhưng hỏi người dùng có tải lại không.
let isStaleEditPromptOpen = false
async function promptReloadIfEditingBookingChanged(bookingId) {
  const tab = activeTab.value
  const targetId = externalBookingId(bookingId)
  if (!isEditing.value || !tab?.dbId || !targetId || isStaleEditPromptOpen) return
  if (externalBookingId(tab.dbId) !== targetId && String(tab.bookingCode || '') !== targetId) return

  isStaleEditPromptOpen = true
  try {
    const confirmed = await uiStore.confirm({
      title: 'Đăng ký đã thay đổi',
      message: `Đăng ký "${tab.bookingName || tab.bookingCode || ''}" vừa được cập nhật ở tab khác. Tải lại dữ liệu mới nhất? Các thay đổi chưa lưu ở tab này sẽ bị bỏ.`,
      confirmText: 'Tải lại',
      cancelText: 'Tiếp tục sửa'
    })
    if (!confirmed || !isEditing.value || activeTab.value !== tab) return
    isEditing.value = false
    restoreTabFromBackup(tab)
    await refreshMatchingBooking(tab.dbId)
  } finally {
    isStaleEditPromptOpen = false
  }
}

async function refreshMatchingBooking(bookingId = null) {
  // A background update must never replace a form containing local edits or drafts.
  if (isEditing.value || (isModalOpen.value && isModalFormDirty.value)) return

  roomStore.fetchRooms({ silent: true })
  roomStore.fetchStats()

  const targetId = externalBookingId(bookingId)
  if (targetId) {
    const matchingTab = tabs.value.find(tab => 
      externalBookingId(tab.dbId) === targetId || 
      externalBookingId(tab.id) === targetId ||
      String(tab.id || '').trim().toLowerCase() === targetId.trim().toLowerCase() ||
      String(tab.bookingCode || '').trim().toLowerCase() === targetId.trim().toLowerCase()
    )
    if (matchingTab) {
      try {
        const res = await fetchBooking(matchingTab.dbId || targetId)
        const updatedBooking = res.data?.data || res.data
        if (updatedBooking) {
          const newTabObj = bookingToTab(updatedBooking)
          newTabObj.rooms.forEach(room => {
            if (room.rateCode && room.rateCode !== 'Vui lòng chọn giá phòng') {
              applyRateCodeDailyPricesToRoom(room, { keepSavedRates: true })
            }
          })
          const idx = tabs.value.findIndex(t => t.id === matchingTab.id || t.dbId === matchingTab.dbId)
          if (idx !== -1) {
            newTabObj.id = tabs.value[idx].id
            tabs.value.splice(idx, 1, newTabObj)
            if (activeTabId.value === matchingTab.id || activeTabId.value === newTabObj.id) {
              activeTabId.value = newTabObj.id
              if (isModalOpen.value && String(modalForm.value.dbId) === String(newTabObj.dbId)) {
                fillModalForm(newTabObj)
              }
              await loadActiveBookingNotifications(newTabObj)
            }
          }
          return
        }
      } catch (err) {
        console.warn('Lỗi tải lại booking theo ID:', err)
      }
    }
  }

  // Fallback: Tải lại các tab đang mở có dbId
  for (let i = 0; i < tabs.value.length; i++) {
    const tab = tabs.value[i]
    if (tab.dbId && (!targetId || String(tab.dbId) === targetId || String(tab.id).toLowerCase() === targetId.toLowerCase() || String(tab.bookingCode || '').toLowerCase() === targetId.toLowerCase())) {
      try {
        const res = await fetchBooking(tab.dbId)
        const updatedBooking = res.data?.data || res.data
        if (updatedBooking) {
          const newTabObj = bookingToTab(updatedBooking)
          newTabObj.rooms.forEach(room => {
            if (room.rateCode && room.rateCode !== 'Vui lòng chọn giá phòng') {
              applyRateCodeDailyPricesToRoom(room, { keepSavedRates: true })
            }
          })
          newTabObj.id = tab.id
          tabs.value.splice(i, 1, newTabObj)
          if (activeTabId.value === tab.id || activeTabId.value === newTabObj.id) {
            activeTabId.value = newTabObj.id
            if (isModalOpen.value && String(modalForm.value.dbId) === String(newTabObj.dbId)) {
              fillModalForm(newTabObj)
            }
            await loadActiveBookingNotifications(newTabObj)
          }
        }
      } catch (e) {
        console.warn('Lỗi tải lại tab booking:', e)
      }
    }
  }
}

function handleBookingUpdatedEvent(event) {
  invalidateVacantRooms()
  return refreshMatchingBooking(event?.detail?.bookingId)
}

function handleHotelConfigUpdated(event) {
  const detail = event?.detail
  if (detail?.name && detail?.value !== undefined) {
    hotelSettings.value = {
      ...hotelSettings.value,
      [detail.name]: detail.value
    }
  }
  loadDropdowns().catch(console.error)
}

function handleBookingUpdatedBroadcast(event) {
  const data = event?.data
  if (data === 'settings-updated' || data?.type === 'hotel-config-updated' || data?.type === 'settings-updated') {
    if (data?.name && data?.value !== undefined) {
      hotelSettings.value = {
        ...hotelSettings.value,
        [data.name]: data.value
      }
    }
    loadDropdowns().catch(console.error)
    return
  }
  invalidateVacantRooms()
  let bookingId = null
  if (typeof data === 'string') {
    bookingId = null
  } else if (data && typeof data === 'object') {
    if (data.type === 'booking-updated' || data.type === 'rooms-updated') {
      bookingId = data.bookingId
    }
  }
  // Chỉ hỏi khi BK được lưu ở tab khác; modal trong chính tab này cũng gửi tin
  // lên kênh này nhưng đó là thay đổi của người đang sửa.
  if (isFromOtherTab(data)) promptReloadIfEditingBookingChanged(bookingId)
  return refreshMatchingBooking(bookingId)
}

async function loadBookings(options) {
  isLoadingBookings.value = true
  try {
    let allList = options?.cached
    if (!allList) {
      const res = await fetchBookings({ status: '0,1', stay_only: true })
      allList = res.data?.data || res.data || []
      writeScreenCache(authStore, BOOKINGS_CACHE, allList)
    }

    // Kiểm tra lần đầu vào trang: closedIds chưa có trong localStorage
    const isFirstLoad = localStorage.getItem(CLOSED_TABS_KEY) === null
    const queryBookingKey = String(route.query.bookingCode || route.query.edit_id || route.query.booking_code || route.query.booking_id || route.query.edit_code || '').trim()
    const savedActiveId = queryBookingKey || getLastActiveBookingId()

    // Helper tra cứu riêng booking khi không có trong allList (do status in (2, 3, 4): checkout, hủy, noshow)
    const fetchSpecificBookingFallback = async (bookingKey) => {
      if (!bookingKey || bookingKey === 'NEW_BOOKING') return null
      try {
        const singleRes = await fetchBooking(bookingKey)
        const b = singleRes.data?.data || singleRes.data
        if (b && (b.id || b.booking_code)) return b
      } catch (e) {
        // Fallback tra cứu qua fetchBookings search
      }
      try {
        const searchRes = await fetchBookings({ search: bookingKey, stay_only: true })
        const sList = searchRes.data?.data || searchRes.data || []
        return sList.find(b => String(b.id) === String(bookingKey) || String(b.booking_code) === String(bookingKey)) || sList[0] || null
      } catch (errSearch) {
        return null
      }
    }

    if (isFirstLoad && allList.length > 0) {
      // Lần đầu: mở 1 booking (ưu tiên booking đã lưu từ session trước hoặc mới nhất)
      let targetBooking = (savedActiveId && allList.find(b => String(b.id) === String(savedActiveId) || String(b.booking_code) === String(savedActiveId)))
      if (!targetBooking && savedActiveId && savedActiveId !== 'NEW_BOOKING') {
        targetBooking = await fetchSpecificBookingFallback(savedActiveId)
      }
      if (!targetBooking) {
        targetBooking = allList.reduce((max, b) => b.id > max.id ? b : max, allList[0])
      }
      // Khởi tạo localStorage với mảng rỗng (không đánh dấu ai là closed)
      localStorage.setItem(CLOSED_TABS_KEY, JSON.stringify([]))
      replaceBookingTab(targetBooking)
      hydrateLoadedRateCodePrices()
      nextTick(() => {
        loadActiveBookingNotifications()
      })
    } else {
      // Các lần sau: lọc theo closedIds đã lưu
      const closedIds = getClosedTabIds()
      const list = allList.filter(b => !closedIds.includes(String(b.id)))
      const currentTab = tabs.value[0]
      let currentBooking = currentTab?.dbId
        ? list.find(b => String(b.id) === String(currentTab.dbId))
        : null
      let savedBooking = (!currentBooking && savedActiveId && !closedIds.includes(String(savedActiveId)))
        ? list.find(b => String(b.id) === String(savedActiveId) || String(b.booking_code) === String(savedActiveId))
        : null

      // Nếu đang ở tab hoặc session lưu booking thuộc status in (2, 3, 4) (đã checkout, hủy, noshow) không có trong list
      const targetFallbackId = (!currentBooking && currentTab?.dbId && !closedIds.includes(String(currentTab.dbId)))
        ? currentTab.dbId
        : (!currentBooking && !savedBooking && savedActiveId && savedActiveId !== 'NEW_BOOKING' && !closedIds.includes(String(savedActiveId)) ? savedActiveId : null)

      if (targetFallbackId) {
        const fallbackBooking = await fetchSpecificBookingFallback(targetFallbackId)
        if (fallbackBooking) {
          if (currentTab?.dbId && String(currentTab.dbId) === String(fallbackBooking.id)) {
            currentBooking = fallbackBooking
          } else {
            savedBooking = fallbackBooking
          }
        }
      }

      const nextBooking = currentBooking || savedBooking || (currentTab?.id === 'NEW_BOOKING' || savedActiveId === 'NEW_BOOKING'
        ? null
        : list.reduce((max, b) => !max || b.id > max.id ? b : max, null))

      if (nextBooking) {
        replaceBookingTab(nextBooking)
        hydrateLoadedRateCodePrices()
        nextTick(() => {
          loadActiveBookingNotifications()
        })
      } else if (currentTab?.id === 'NEW_BOOKING' || savedActiveId === 'NEW_BOOKING') {
        const blankTab = currentTab || makeBlankTab()
        tabs.value = [blankTab]
        activeTabId.value = blankTab.id
      } else {
        // Không còn tab nào → empty state, KHÔNG tạo blank tab
        tabs.value = []
        activeTabId.value = null
      }
    }
  } catch (err) {
    console.error('Lỗi khi tải bookings:', err)
  } finally {
    isLoadingBookings.value = false
  }
}

function bookingToTab(b) {
  const rooms = []
  let idCounter = 1

  // Nếu API trả về booking_rooms (dữ liệu mới)
  if (b.booking_rooms && b.booking_rooms.length > 0) {
    // Dòng 458: bill/dịch vụ đã chuyển sang phòng khác (hoặc master) vẫn hiển thị ở PHÒNG GỐC phát sinh, không đổ về phòng nhận.
    const bookingRoomIds = new Set(b.booking_rooms.map(room => String(room.id)))
    const allBookingBills = [
      ...(b.service_bills || b.serviceBills || []),
      ...b.booking_rooms.flatMap(room => [
        ...(room.service_bills || room.serviceBills || []),
        ...(room.current_service_bills || room.currentServiceBills || []),
      ]),
    ]
    const servicesByRoom = distributeServicesByBillOrigin(b.booking_rooms, allBookingBills)
    const transferredIds = transferredBillIds(allBookingBills)
    b.booking_rooms.forEach(br => {
      const originSlot = servicesByRoom.get(String(br.id))
      const ownServices = originSlot?.services || br.services || []
      const rc = br.room_class || {}
      const physicalRoom = br.room || {}
      
      let nightsCount = 1
      const ci = new Date(br.arrival_date || b.arrival_date)
      const co = new Date(br.departure_date || b.departure_date)
      if (!isNaN(ci) && !isNaN(co)) {
        const diff = Math.ceil((co - ci) / 86400000)
        nightsCount = diff >= 0 ? diff : 0
      }
      const priceNum = Number(br.rate) || 0
      const servicesList = ownServices
      const servicesTotal = servicesList.filter(svc => svc.service_code !== 'EB' && svc.service_code !== 'RM' && svc.service_code !== 'ROOM_CHARGE').reduce((sum, svc) => sum + (Number(svc.rate) * (svc.quantity !== undefined && svc.quantity !== null ? Number(svc.quantity) : 1)), 0)
      const roomChargeTotal = servicesList.filter(svc => svc.service_code === 'RM' || svc.service_code === 'ROOM_CHARGE').reduce((sum, svc) => sum + (Number(svc.rate) * (svc.quantity !== undefined && svc.quantity !== null ? Number(svc.quantity) : 1)), 0)
      const extraBedDetailTotal = servicesList.filter(svc => svc.service_code === 'EB').reduce((sum, svc) => sum + (Number(svc.rate) * (svc.quantity !== undefined && svc.quantity !== null ? Number(svc.quantity) : 1)), 0)
      const totalNum = (roomChargeTotal || (priceNum * nightsCount)) + extraBedDetailTotal + servicesTotal

      const primaryGuestPivot = br.guests ? br.guests.find(g => g.is_primary) || br.guests[0] : null
      const guestName = primaryGuestPivot && primaryGuestPivot.guest ? primaryGuestPivot.guest.full_name : ''
      // Dòng 305: phòng đã chuyển vẫn hiển thị số trẻ em / em bé đã ở (trẻ đã sang phòng mới)
      const { children: childrenCount, babies: babiesCount } = roomChildCounts(br)

      const dailyRoomPrices = {}
      servicesList.filter(s => s.service_code === 'RM' || s.service_code === 'ROOM_CHARGE').forEach(s => {
        const dStr = parseApiDate(s.service_date)
        if (dStr) dailyRoomPrices[dStr] = Number(s.rate) || 0
      })

      const ebServicesList = servicesList.filter(s => s.service_code === 'EB')
      const defaultEbRate = (br.extra_bed_rate !== undefined && br.extra_bed_rate !== null && br.extra_bed_rate !== '') ? Number(br.extra_bed_rate) : 300000
      let dailyExtraBeds = []
      if (ebServicesList.length > 0) {
        const ebMap = {}
        ebServicesList.forEach(s => {
          const dStr = parseApiDate(s.service_date)
          if (dStr) ebMap[dStr] = s
        })
        const checkInClean = parseApiDate(br.arrival_date || b.arrival_date)
        const checkOutClean = parseApiDate(br.departure_date || b.departure_date)
        if (checkInClean && checkOutClean) {
          const pIn = checkInClean.split('-')
          const pOut = checkOutClean.split('-')
          let c = pIn.length === 3 ? new Date(Number(pIn[0]), Number(pIn[1]) - 1, Number(pIn[2])) : new Date(checkInClean)
          const e = pOut.length === 3 ? new Date(Number(pOut[0]), Number(pOut[1]) - 1, Number(pOut[2])) : new Date(checkOutClean)
          while (c < e) {
            const dStr = `${c.getFullYear()}-${String(c.getMonth() + 1).padStart(2, '0')}-${String(c.getDate()).padStart(2, '0')}`
            const s = ebMap[dStr]
            const q = s ? (Number(s.quantity) || 0) : 0
            const r = (s && s.rate !== undefined && s.rate !== null && s.rate !== '') ? Number(s.rate) : defaultEbRate
            dailyExtraBeds.push({
              dateStr: dStr,
              date: dStr,
              quantity: q,
              rate: r,
              total: q * r,
              isRoom: s ? (s.is_room !== 0) : false
            })
            c.setDate(c.getDate() + 1)
          }
        } else {
          dailyExtraBeds = ebServicesList.map(s => {
            const dStr = parseApiDate(s.service_date)
            const q = Number(s.quantity) || 0
            const r = (s.rate !== undefined && s.rate !== null && s.rate !== '') ? Number(s.rate) : defaultEbRate
            return {
              dateStr: dStr,
              date: dStr,
              quantity: q,
              rate: r,
              total: q * r,
              isRoom: s.is_room !== 0
            }
          })
        }
      }

      const rawBills = [
        ...(br.service_bills || br.serviceBills || []),
        ...(br.current_service_bills || br.currentServiceBills || []),
        ...((b.service_bills || b.serviceBills || []).filter(sb => String(sb.RentalRoomId1) === String(br.id) || String(sb.RentalRoomId2) === String(br.id)))
      ]
      // Dòng 458: chỉ giữ bill mà phòng này là phòng gốc (bill chuyển đi nơi khác vẫn tính ở phòng gốc, không tính thêm ở phòng nhận).
      const roomBills = excludeBillsBeforeMoveIn(
        collectRoomOwnedBills(rawBills, br.id, bookingRoomIds, transferredIds),
        br.id,
        parseApiDate(br.arrival_date || b.arrival_date),
        bookingRoomIds,
        transferredIds,
        getBillRecordDateStr,
      )

      const checkIn = parseApiDate(br.arrival_date || b.arrival_date)
      const checkOut = parseApiDate(br.departure_date || b.departure_date)
      const hourly = !!br.is_day_use && checkIn === checkOut
      const roomObj = {
        id: idCounter++,
        bookingRoomId: br.id, // lưu lại id để edit nếu cần
        isDoNotMove: br.is_do_not_move !== undefined ? !!br.is_do_not_move : false,
        type: rc.name || 'Unknown Class',
        initialType: rc.name || 'Unknown Class',
        initialRoomClassId: br.room_class_id,
        roomClassCode: rc.code || '',
        shape: (() => {
          // Dòng 414: dạng phòng lấy theo booking_rooms.RoomKind đã lưu lúc tạo phòng,
          // đổi dạng phòng trong giá phòng chuẩn không làm đổi booking đã tạo.
          const savedForm = br.RoomKind ? roomForms.value.find(f => Number(f.id) === Number(br.RoomKind)) : null
          if (savedForm?.name) return savedForm.name
          const matched = roomClasses.value.find(c => c.id === br.room_class_id)
          return matched ? (matched.room_form_name || matched.code) : (rc.code || '')
        })(),
        roomNumber: physicalRoom.room_number || '',
        checkIn,
        checkOut,
        savedStay: { checkIn, checkOut, hourly },
        nights: nightsCount,
        price: priceNum,
        rateCode: br.rate_code || 'Vui lòng chọn giá phòng',
        guestName: guestName,
        adults: br.adults || 2,
        babies: babiesCount,
        children: childrenCount,
        breakfast: br.breakfast !== undefined ? !!br.breakfast : true,
        extraBedPrice: (br.extra_bed_rate !== undefined && br.extra_bed_rate !== null && br.extra_bed_rate !== '') ? Number(br.extra_bed_rate) : (dailyExtraBeds.length ? (dailyExtraBeds.find(d => d.rate !== undefined)?.rate ?? 0) : 0),
        extraBedQty: Number(br.extra_bed_qty) || (dailyExtraBeds.length ? Math.max(...dailyExtraBeds.map(d => d.quantity || 0)) : 0),
        hourly,
        arrivalTime: br.arrival_time || standardCheckInTime.value,
        hoursOut: br.departure_time || standardCheckOutTime.value,
        // Dòng 398: phòng đã checkout hiển thị giờ checkout thực tế (chỉ để xem).
        checkoutTime: Number(br.status) === 2 ? (br.CheckoutTime || null) : null,
        isPreassigned: !!physicalRoom.room_number,
        initialRoomClass: rc.code || '',
        transferredFrom: (() => {
          if (br.move_room) {
            const movedTo = (b.booking_rooms || []).find(other => Number(other.id) === Number(br.move_room))
            return movedTo?.room?.room_number || movedTo?.room_number || br.moved_to_room?.room?.room_number || br.movedToRoom?.room?.room_number || ''
          }
          const movedFrom = (b.booking_rooms || []).find(other => Number(other.move_room) === Number(br.id))
          if (movedFrom) {
            return movedFrom?.room?.room_number || movedFrom?.room_number || ''
          }
          return ''
        })(),
        roomStatus: (br.status === 1 || physicalRoom.status === 'dirty') ? 'Bẩn' : (physicalRoom.status === 'cleaning' ? 'Đang dọn' : (physicalRoom.status === 'inspecting' ? 'Kiểm tra' : 'Sạch')),
        allotmentCode: '',
        roomCode: br.id || '',
        total: 0,
        roomClassId: br.room_class_id,
        services: ownServices,
        originExtraServices: originSlot?.extras || [],
        foreignServiceBillIds: originSlot?.foreignBillIds || new Set(),
        serviceBills: roomBills,
        childRecords: br.children || [],
        // Dòng 358: late check-in có charge (đêm cũ đã post bill).
        lateCheckinCharged: (br.late_checkins || br.lateCheckins || []).some(item => /Charge Room/i.test(String(item?.reason || ''))),
        dailyRoomPrices: Object.keys(dailyRoomPrices).length ? dailyRoomPrices : null,
        dailyExtraBeds: dailyExtraBeds.length ? dailyExtraBeds : null,
        specialRequests: br.special_requests || [],
        bookingRoomStatus: br.status !== undefined ? Number(br.status) : 0,
        upgradeClassId: null,
        discount: br.discount,
        discountType: br.discount_type || 'down',
        discountValue: br.discount_value !== undefined ? Number(br.discount_value) : 0,
        discountUnit: br.discount_unit || 'percent',
        basePrice: br.base_price !== undefined ? Number(br.base_price) : priceNum,
      }
      roomObj.total = calculateRoomTotal(roomObj)
      rooms.push(roomObj)
    })
  } else {
    // Dữ liệu cũ (nếu còn)
    const roomAllocations = b.room_allocations || []
    roomAllocations.forEach(alloc => {
      const qty = Number(alloc.quantity) || 0
      if (qty <= 0) return

      let nightsCount = 1
      const ci = new Date(alloc.arrivalDate || b.arrival_date)
      const co = new Date(alloc.departureDate || b.departure_date)
      if (!isNaN(ci) && !isNaN(co)) {
        const diff = Math.ceil((co - ci) / 86400000)
        nightsCount = diff >= 0 ? diff : 0
      }

      const priceNum = Number(alloc.price) || 0
      const totalNum = priceNum * nightsCount

      const rc = roomClasses.value.find(c => c.id === alloc.roomClassId || c.code === alloc.roomClassCode)
      const typeName = alloc.roomClassName || (rc ? rc.name : (alloc.roomClassCode || 'Unknown Class'))
      const shapeName = rc ? (rc.room_form_name || rc.code) : (alloc.roomClassCode || '')

      const roomsInAlloc = alloc.rooms || alloc.roomsDetail || []
      for (let i = 0; i < qty; i++) {
        const roomDetail = roomsInAlloc[i] || {}
        rooms.push({
          id: idCounter++,
          type: typeName,
          initialType: typeName,
          initialRoomClassId: alloc.roomClassId,
          roomClassCode: alloc.roomClassCode || rc?.code || '',
          shape: shapeName,
          roomNumber: roomDetail.roomNumber || '',
          checkIn: parseApiDate(alloc.arrivalDate || b.arrival_date),
          checkOut: parseApiDate(alloc.departureDate || b.departure_date),
          nights: nightsCount,
          price: priceNum,
          rateCode: roomDetail.rateCode || alloc.rateCode || alloc.ratePlanCode || 'Vui lòng chọn giá phòng',
          guestName: roomDetail.guestName || '',
          adults: Number(roomDetail.adults || alloc.adults) || (rc?.code?.toLowerCase().includes('tr') || rc?.code?.toLowerCase().includes('t') ? 3 : 2),
          babies: Number(roomDetail.babies || alloc.babies) || 0,
          children: Number(roomDetail.children || alloc.children) || 0,
          breakfast: roomDetail.breakfast !== undefined ? !!roomDetail.breakfast : !!alloc.breakfastIncluded,
          extraBedPrice: Number(roomDetail.extraBedPrice) || 0,
          hourly: (alloc.arrivalDate === alloc.departureDate) && (!!roomDetail.hourly || !!roomDetail.is_day_use),
          arrivalTime: roomDetail.arrivalTime || standardCheckInTime.value,
          hoursOut: roomDetail.hoursOut || standardCheckOutTime.value,
          isPreassigned: roomDetail.isPreassigned !== undefined ? !!roomDetail.isPreassigned : false,
          initialRoomClass: roomDetail.initialRoomClass || shapeName,
          transferredFrom: roomDetail.transferredFrom || '',
          roomStatus: roomDetail.roomStatus || 'Sạch',
          allotmentCode: roomDetail.allotmentCode || '',
          roomCode: roomDetail.roomCode || '',
          total: Number(roomDetail.total) || totalNum,
          roomClassId: alloc.roomClassId,
          bookingRoomStatus: 0,
          upgradeClassId: alloc.upgradeRoomClassId || null,
        })
      }
    })
  }

  const roomAllocations = []
  if (b.booking_rooms && b.booking_rooms.length > 0) {
    const grouped = {}
    b.booking_rooms.forEach(br => {
      const classId = br.room_class_id
      if (!grouped[classId]) {
        const rc = roomClasses.value.find(c => c.id === classId)
        const isBfChecked = hotelSettings.value?.DefaultBreakfast !== undefined 
          ? (Number(hotelSettings.value.DefaultBreakfast) === 1) 
          : true
        grouped[classId] = {
          roomClassId: classId,
          roomClassCode: br.room_class?.code || '',
          roomClassName: br.room_class?.name || '',
          arrivalDate: parseApiDate(br.arrival_date),
          departureDate: parseApiDate(br.departure_date),
          quantity: 0,
          price: Number(br.rate) || 0,
          rateCode: br.rate_code || '',
          discount: br.discount || 'Tăng/Giảm giá',
          discountType: br.discount_type || 'down',
          discountValue: br.discount_value !== undefined ? Number(br.discount_value) : 0,
          discountUnit: br.discount_unit || 'percent',
          basePrice: br.base_price !== undefined ? Number(br.base_price) : (Number(br.rate) || 0),
          upgradeClassId: br.upgrade_class_id || null,
          extraBedPrice: br.extra_bed_rate !== undefined ? Number(br.extra_bed_rate) : (rc?.extra_bed_price !== undefined ? Number(rc.extra_bed_price) : (Number(hotelSettings.value?.extra_bed_rate) || 300000)),
          adults: br.adults || rc?.max_adults || 2,
          babies: 0,
          children: 0,
          childBreakfastRate: hotelSettings.value?.breakfast_child_rate || 90000,
          breakfastIncluded: br.breakfast !== undefined ? !!br.breakfast : isBfChecked,
        }
      }
      if (isRoomAllocationCandidate({
        bookingRoomId: br.id,
        bookingRoomStatus: br.status,
      })) {
        grouped[classId].quantity++
      }
      const childCount = br.children ? br.children.filter(c => c.age_group === 'child').length : 0
      const babyCount = br.children ? br.children.filter(c => c.age_group === 'baby').length : 0
      grouped[classId].children = Math.max(grouped[classId].children || 0, childCount)
      grouped[classId].babies = Math.max(grouped[classId].babies || 0, babyCount)
    })
    Object.values(grouped).forEach(g => {
      roomAllocations.push(g)
    })
  } else {
    const dbAlloc = b.room_allocations || []
    dbAlloc.forEach(alloc => {
      const isBfChecked = hotelSettings.value?.DefaultBreakfast !== undefined 
        ? (Number(hotelSettings.value.DefaultBreakfast) === 1) 
        : true
      const rc = roomClasses.value.find(c => c.id === alloc.roomClassId || c.code === alloc.roomClassCode)
      roomAllocations.push({
        roomClassId: alloc.roomClassId,
        roomClassCode: alloc.roomClassCode,
        roomClassName: alloc.roomClassName,
        arrivalDate: alloc.arrivalDate,
        departureDate: alloc.departureDate,
        quantity: Number(alloc.quantity) || 0,
        price: Number(alloc.price) || 0,
        rateCode: alloc.rateCode || alloc.ratePlanCode || '',
        discount: alloc.discount || 'Tăng/Giảm giá',
        discountType: alloc.discountType || 'down',
        discountValue: alloc.discountValue !== undefined ? Number(alloc.discountValue) : 0,
        discountUnit: alloc.discountUnit || 'percent',
        basePrice: alloc.basePrice !== undefined ? Number(alloc.basePrice) : (Number(alloc.price) || 0),
        upgradeClassId: alloc.upgradeClassId || alloc.upgradeRoomClassId || null,
        extraBedPrice: alloc.extraBedPrice !== undefined ? Number(alloc.extraBedPrice) : (rc?.extra_bed_price !== undefined ? Number(rc.extra_bed_price) : (Number(hotelSettings.value?.extra_bed_rate) || 300000)),
        adults: Number(alloc.adults) || 2,
        babies: Number(alloc.babies) || 0,
        children: Number(alloc.children) || 0,
        childBreakfastRate: Number(alloc.childBreakfastRate) || hotelSettings.value?.breakfast_child_rate || 90000,
        breakfastIncluded: alloc.breakfastIncluded !== undefined ? !!alloc.breakfastIncluded : isBfChecked,
      })
    })
  }

  const activePayments = b.payments
    ? b.payments.filter(p => Number(p.edit_flag ?? 0) === 0 && String(p.pack2 || '').toUpperCase() === 'DPR' && !p.deleted_at)
    : []
  const totalDeposit = b.active_deposit_total !== undefined && b.active_deposit_total !== null
    ? Number(b.active_deposit_total)
    : activePayments.reduce((sum, p) => sum + Number(p.amount || 0), 0)

  return {
    id: b.booking_code,
    dbId: b.id,
    status: Number(b.status),
    bookingCode: b.booking_code,
    title: `Booking ${b.booking_code}`,
    bookingName: b.booking_name,
    statusLabel: b.registration_status?.name || '—',
    registrationStatusId: b.registration_status_id,
    checkIn: parseApiDate(b.arrival_date),
    checkOut: parseApiDate(b.departure_date),
    nights: (b.num_of_days !== undefined && b.num_of_days !== null)
      ? Number(b.num_of_days)
      : (() => {
          if (!b.arrival_date || !b.departure_date) return 0
          const diff = Math.round((new Date(b.departure_date) - new Date(b.arrival_date)) / 86400000)
          return diff >= 0 ? diff : 0
        })(),
    deposit: totalDeposit,
    company: b.company?.name || '—',
    companyId: b.company_id,
    confirmDate: parseApiDate(b.confirm_date),
    expiredDate: parseApiDate(b.expired_date),
    color: b.color || '#000000',
    marketId: b.market_id,
    market: b.market?.name || '—',
    customerSourceId: b.customer_source_id,
    customerSource: b.customer_source?.name || '—',
    bookerId: b.booker_id,
    contactName: b.contact_name || '',
    contactEmail: b.contact_email || '',
    contactPhone: b.contact_phone || '',
    paymentMethodId: b.payment_method_id,
    paymentValue: totalDeposit,
    externalBookingCode: b.external_booking_code || '',
    salesPerson: b.sales_person || '',
    isGit: b.is_git || false,
    isMasterRoomRate: b.is_master_room_rate !== undefined ? Boolean(b.is_master_room_rate) : true,
    servicePackageId: b.service_package_id || null,
    hasVat: b.has_vat || false,
    note: b.note || '',
    specialRequests: b.special_requests || '',
    shuttleInfo: b.shuttle_info || [],
    roomAllocations: roomAllocations,
    deposits: b.payments ? b.payments.map(p => ({
      id: p.id,
      date: p.date ? parseApiDate(p.date).split('-').reverse().join('/') : '',
      time: p.open_time ? p.open_time.substring(0, 5) : '',
      paymentMethodId: p.payment_method_id,
      note: p.description || '',
      amount: Number(p.amount) || 0,
      currency: p.currency || activeCurrency.value.code || 'VND',
      recipient: p.created_by || 'Admin',
      images: p.image_url || p.image_path ? [p.image_url || p.image_path] : [],
      status: p.status,
      edit_flag: p.edit_flag,
      deleted_at: p.deleted_at || null,
      reversal_ref: p.reversal_ref,
      debit_account: p.debit_account,
      bankAccountId: p.bank_account_id || p.bank_account?.id || null,
      bankAccount: p.bank_account || null,
      departmentId: p.department_id || null,
      outlet: p.outlet || null,
      pack2: p.pack2,
      pack4: p.pack4
    })) : [],
    rooms: rooms,
    createdBy: b.created_by || '',
    createdAt: b.created_at || '',
    status: b.status !== undefined ? Number(b.status) : 0,
  }
}

function makeBlankTab() {
  const today = systemDate.value || new Date().toISOString().split('T')[0]
  const tomorrowDate = new Date(today); tomorrowDate.setDate(tomorrowDate.getDate() + 1)
  const tomorrow = tomorrowDate.toISOString().split('T')[0]
  return {
    id: 'NEW_BOOKING', dbId: null, title: 'Đăng ký mới', bookingName: 'Chưa có thông tin',
    statusLabel: 'Mới', registrationStatusId: null,
    checkIn: today, checkOut: tomorrow, nights: 1, deposit: 0,
    company: '—', companyId: null, confirmDate: today,
    marketId: null, market: '—', customerSourceId: null, customerSource: '—',
    bookerId: null, contactName: '', contactEmail: '', contactPhone: '',
    paymentMethodId: null, paymentValue: 0, externalBookingCode: '',
    salesPerson: '', isGit: false, isMasterRoomRate: true, servicePackageId: null, hasVat: false, note: '', specialRequests: '',
    rooms: [],
    createdBy: '',
    createdAt: '',
  }
}

// ==================== TAB HANDLERS ====================
function syncUrlBookingCode(bookingCode) {
  if (!pageActive) return
  const currentQueryCode = route.query.bookingCode
  const hasLegacyParams = !!(route.query.edit_id || route.query.booking_code || route.query.booking_id || route.query.edit_code)
  const nextQuery = { ...route.query }
  delete nextQuery.edit_id
  delete nextQuery.booking_code
  delete nextQuery.booking_id
  delete nextQuery.edit_code

  if (bookingCode) {
    nextQuery.tab = nextQuery.tab || 'create-res'
    nextQuery.bookingCode = String(bookingCode)
    if (String(currentQueryCode || '') !== String(bookingCode) || hasLegacyParams) {
      router.replace({ query: nextQuery }).catch(() => {})
    }
  } else {
    delete nextQuery.bookingCode
    if (currentQueryCode || hasLegacyParams) {
      router.replace({ query: nextQuery }).catch(() => {})
    }
  }
}

function handleTabClick(tabId) {
  activeTabId.value = tabId
  const currentTab = tabs.value.find(t => t.id === tabId)
  if (currentTab?.dbId) {
    syncUrlBookingCode(currentTab.bookingCode || currentTab.id)
  } else {
    syncUrlBookingCode(null)
  }
}

function replaceBookingTab(booking) {
  const nextTab = { ...bookingToTab(booking) }
  tabs.value = [nextTab]
  activeTabId.value = nextTab.id
  if (nextTab.dbId) {
    setLastActiveBookingId(nextTab.dbId)
  }
  syncUrlBookingCode(nextTab.bookingCode || nextTab.id)
  return nextTab
}

function handleCloseTab(tabId, event) {
  event.stopPropagation()
  const index = tabs.value.findIndex(t => t.id === tabId)
  const closedTab = tabs.value.find(t => t.id === tabId)
  // Lưu dbId vào localStorage để F5 không hiện lại
  if (closedTab?.dbId) addClosedTabId(closedTab.dbId)
  tabs.value = tabs.value.filter(t => t.id !== tabId)
  if (activeTabId.value === tabId) {
    if (tabs.value.length > 0) {
      const nextTab = tabs.value[Math.max(0, index - 1)]
      activeTabId.value = nextTab.id
      setLastActiveBookingId(nextTab.dbId || null)
      if (nextTab.dbId) {
        syncUrlBookingCode(nextTab.bookingCode || nextTab.id)
      } else {
        syncUrlBookingCode(null)
      }
    } else {
      // Đóng tab cuối → empty state, KHÔNG tạo blank tab
      activeTabId.value = null
      setLastActiveBookingId(null)
      syncUrlBookingCode(null)
    }
  }
}

function getDefaultBreakfastSetting() {
  const bfVal = hotelSettings.value?.DefaultBreakfast ?? hotelSettings.value?.default_breakfast
  if (bfVal !== undefined && bfVal !== null) {
    return Number(bfVal) === 1 || bfVal === '1' || bfVal === true
  }
  return true
}

function resolveRoomFormName(roomClassId, fallback = '') {
  const fallbackValue = String(fallback || '').trim()
  const matchedFallback = fallbackValue
    ? roomForms.value.find(form =>
      String(form.name || '').toLowerCase() === fallbackValue.toLowerCase()
      || (form.code && String(form.code).toLowerCase() === fallbackValue.toLowerCase())
    )
    : null
  if (matchedFallback?.name) return matchedFallback.name

  const roomClass = roomClasses.value.find(item => Number(item.id) === Number(roomClassId))
  if (!roomClass) return fallbackValue

  const matchedForm = roomForms.value.find(form => Number(form.id) === Number(roomClass.room_form_id))
  return roomClass.room_form_name || matchedForm?.name || fallbackValue
}

function initRoomAllocations(existing = [], checkInDate, checkOutDate) {
  const isBreakfastChecked = getDefaultBreakfastSetting()

  return roomClasses.value.map(rc => {
    const found = existing.find(e => e.roomClassId === rc.id || e.roomClassCode === rc.code)
    
    // Default available room count
    let defaultAvail = 3
    if (rc.code === 'SUPD') defaultAvail = 0
    else if (rc.code === 'SUPTR' || rc.code === 'DLXDB') defaultAvail = 9
    else if (rc.code === 'DLXTB') defaultAvail = 8
    else if (rc.code === 'DLXT') defaultAvail = 4
    else if (rc.code === 'JST') defaultAvail = 1

    if (found) {
      return {
        roomClassId: rc.id,
        roomClassCode: rc.code,
        roomClassName: rc.name,
        shape: resolveRoomFormName(rc.id, found.shape),
        arrivalDate: found.arrivalDate || checkInDate,
        departureDate: found.departureDate || checkOutDate,
        availableRooms: found.availableRooms !== undefined ? found.availableRooms : defaultAvail,
        quantity: found.quantity !== undefined ? Number(found.quantity) : 0,
        price: found.price !== undefined ? Number(found.price) : (rc.room_price !== undefined ? Number(rc.room_price) : 0),
        rateCode: found.rateCode || found.ratePlanCode || '',
        discount: found.discount || 'Tăng/Giảm giá',
        discountType: found.discountType || 'down',
        discountValue: found.discountValue !== undefined ? Number(found.discountValue) : 0,
        discountUnit: found.discountUnit || 'percent',
        basePrice: found.basePrice !== undefined ? Number(found.basePrice) : (found.price !== undefined ? Number(found.price) : (rc.room_price !== undefined ? Number(rc.room_price) : 0)),
        upgradeClassId: found.upgradeClassId || found.upgradeRoomClassId || null,
        adults: found.adults !== undefined ? Number(found.adults) : (rc.max_adults || 2),
        babies: 0,
        children: 0,
        childBreakfastRate: found.childBreakfastRate !== undefined ? Number(found.childBreakfastRate) : (hotelSettings.value?.breakfast_child_rate || 90000),
        breakfastIncluded: found.breakfastIncluded !== undefined ? !!found.breakfastIncluded : isBreakfastChecked,
        extraBedPrice: found.extraBedPrice !== undefined ? Number(found.extraBedPrice) : (rc.extra_bed_price !== undefined ? Number(rc.extra_bed_price) : (Number(hotelSettings.value?.extra_bed_rate) || 300000)),
      }
    }

    return {
      roomClassId: rc.id,
      roomClassCode: rc.code,
      roomClassName: rc.name,
      shape: resolveRoomFormName(rc.id),
      arrivalDate: checkInDate,
      departureDate: checkOutDate,
      availableRooms: defaultAvail,
      quantity: 0,
      price: rc.room_price !== undefined ? Number(rc.room_price) : 0,
      rateCode: '',
      discount: 'Tăng/Giảm giá',
      discountType: 'down',
      discountValue: 0,
      discountUnit: 'percent',
      basePrice: rc.room_price !== undefined ? Number(rc.room_price) : 0,
      upgradeClassId: null,
      adults: rc.max_adults || 2,
      babies: 0,
      children: 0,
      childBreakfastRate: hotelSettings.value?.breakfast_child_rate || 90000,
      breakfastIncluded: isBreakfastChecked,
      extraBedPrice: rc.extra_bed_price !== undefined ? Number(rc.extra_bed_price) : (Number(hotelSettings.value?.extra_bed_rate) || 300000),
    }
  })
}

function createRoomAddDraftRow(rc, checkInDate, checkOutDate) {
  const price = rc.room_price !== undefined
    ? Number(rc.room_price)
    : Number(rc.price ?? rc.standard_rate ?? 0)

  return {
    roomClassId: rc.id,
    roomClassCode: rc.code,
    roomClassName: rc.name,
    shape: resolveRoomFormName(rc.id),
    arrivalDate: checkInDate,
    departureDate: checkOutDate,
    nights: Math.max(1, Math.ceil((new Date(checkOutDate) - new Date(checkInDate)) / 86400000) || 1),
    availableRooms: 0,
    // This quantity is always the number of additional rooms in this draft.
    quantity: 0,
    price,
    rateCode: '',
    discount: 'Tăng/Giảm giá',
    discountType: 'down',
    discountValue: 0,
    discountUnit: 'percent',
    basePrice: price,
    upgradeClassId: null,
    adults: rc.max_adults || 2,
    babies: 0,
    children: 0,
    childBreakfastRate: Number(hotelSettings.value?.breakfast_child_rate) || 90000,
    breakfastIncluded: getDefaultBreakfastSetting(),
    extraBedPrice: rc.extra_bed_price !== undefined
      ? Number(rc.extra_bed_price)
      : (Number(hotelSettings.value?.extra_bed_rate) || 300000),
    rooms: [],
  }
}

function initRoomAddDraft(checkInDate, checkOutDate) {
  return roomClasses.value.map(rc => createRoomAddDraftRow(rc, checkInDate, checkOutDate))
}

function resetRoomAddDraft(checkInDate = modalForm.value?.checkIn, checkOutDate = modalForm.value?.checkOut) {
  roomAddDraft.value = initRoomAddDraft(checkInDate, checkOutDate)
}

function serializeRoomAddDraft() {
  return (roomAddDraft.value || [])
    .map(row => {
      const quantity = normalizeAllocationQuantity(row.quantity)
      if (quantity <= 0) return null

      const rooms = (row.rooms || []).slice(0, quantity).map(room => ({
        roomClassId: row.roomClassId,
        roomNumber: room.roomNumber || '',
        rateCode: room.rateCode || (row.rateCode || null),
        guestName: room.guestName || '',
        adults: Number(room.adults ?? row.adults) || 2,
        babies: Number(room.babies ?? row.babies) || 0,
        children: Number(room.children ?? row.children) || 0,
        breakfast: room.breakfast !== undefined ? !!room.breakfast : !!row.breakfastIncluded,
        extraBedPrice: Number(room.extraBedPrice ?? row.extraBedPrice) || 0,
        extraBedQty: Number(room.extraBedQty) || 0,
        arrivalTime: room.arrivalTime || standardCheckInTime.value,
        hoursOut: room.hoursOut || standardCheckOutTime.value,
        arrivalDate: room.checkIn || row.arrivalDate,
        departureDate: room.checkOut || row.departureDate,
        price: Number(room.price ?? row.price) || 0,
        basePrice: Number(room.basePrice ?? row.basePrice ?? row.price) || 0,
        discount: room.discount ?? row.discount ?? null,
        discountType: room.discountType ?? row.discountType ?? 'down',
        discountValue: Number(room.discountValue ?? row.discountValue) || 0,
        discountUnit: room.discountUnit ?? row.discountUnit ?? 'percent',
        dailyRoomPrices: room.dailyRoomPrices || null,
        manualRateOverride: !!room._manualRate,
        keepAgreedRate: !!room._preserveAgreedRate,
        dailyExtraBeds: room.dailyExtraBeds || null,
      }))

      return {
        roomClassId: row.roomClassId,
        roomClassCode: row.roomClassCode,
        roomClassName: row.roomClassName,
        quantity,
        price: Number(row.price) || 0,
        basePrice: Number(row.basePrice ?? row.price) || 0,
        rateCode: row.rateCode || null,
        discount: row.discount || null,
        discountType: row.discountType || 'down',
        discountValue: Number(row.discountValue) || 0,
        discountUnit: row.discountUnit || 'percent',
        upgradeClassId: row.upgradeClassId || null,
        adults: Number(row.adults) || 2,
        babies: Number(row.babies) || 0,
        children: Number(row.children) || 0,
        breakfastIncluded: !!row.breakfastIncluded,
        arrivalDate: row.arrivalDate,
        departureDate: row.departureDate,
        rooms,
      }
    })
    .filter(Boolean)
}

function roomAddDraftRooms() {
  return (roomAddDraft.value || []).flatMap(row => row.rooms || [])
}

function syncAllocationToRooms(row, { forceRate = false } = {}) {
  if (!row) return
  ;(row.rooms || []).forEach(r => {
    const matchesAllocation = sameRoomClass(r, row.roomClassId)
      || r.type === row.roomClassName
      || r.shape === row.roomClassCode
    if (matchesAllocation && isEditableAllocationRoom(r)) {
      if (forceRate || !r._preserveAgreedRate) {
        r.price = Number(row.price) || 0
        r.basePrice = Number(row.basePrice ?? row.price) || 0
        r.rateCode = row.rateCode || 'Vui lòng chọn giá phòng'
        applyRoomRowPrice(r)
      }
      r.adults = Number(row.adults) || 2
      r.babies = Number(row.babies) || 0
      r.children = Number(row.children) || 0
      r.breakfast = !!row.breakfastIncluded
      r.upgradeClassId = row.upgradeClassId || null
      r.total = calculateRoomTotal(r)
    }
  })
}

function syncRoomToAllocation(room) {
  const tab = activeTab.value
  if (tab && tab.roomAllocations) {
    const alloc = tab.roomAllocations.find(a => a.roomClassId === room.roomClassId)
    if (alloc) {
      alloc.adults = Number(room.adults) || 2
      alloc.babies = Number(room.babies) || 0
      alloc.children = Number(room.children) || 0
      alloc.breakfastIncluded = !!room.breakfast
    }
  }
}

async function handleRateCodeChange(row, selectedValue = row?.rateCode) {
  if (!row) return
  const requestVersion = nextRateCodeRequestVersion(row)
  const selectedRateCode = String(selectedValue || '').trim()
  row.rateCode = selectedRateCode
  if (selectedRateCode) {
    await refreshRoomRateCodes()
    if (!isLatestRateCodeRequest(row, requestVersion, selectedRateCode)) return
    row.rateCode = selectedRateCode
    row.shape = resolveRoomFormName(row.roomClassId, row.shape)
    const rcObj = roomRateCodes.value.find(rc => String(rc.Ma || '').trim() === selectedRateCode)
    if (rcObj) {
      // 1. Check expiration dates
      if (rcObj.BeginDate || rcObj.EndDate) {
        const arr = new Date(row.arrivalDate)
        const dep = new Date(row.departureDate)
        const begin = rcObj.BeginDate ? new Date(rcObj.BeginDate) : null
        const end = rcObj.EndDate ? new Date(rcObj.EndDate) : null
        
        arr.setHours(0,0,0,0)
        dep.setHours(0,0,0,0)
        if (begin) begin.setHours(0,0,0,0)
        if (end) end.setHours(0,0,0,0)

        if ((begin && arr < begin) || (end && dep > end)) {
          uiStore.showToast(`Mã giá phòng ${row.rateCode} đã hết hạn hoặc không áp dụng trong thời gian lưu trú này!`, 'error')
          row.rateCode = ''
          syncAllocationToRooms(row, { forceRate: true })
          return
        }
      }

      row.breakfastIncluded = !!rcObj.IncludeBF
      
      const price = resolveRateCodePrice([rcObj], {
        rateCode: selectedRateCode,
        roomClassCode: row.roomClassCode,
        roomForm: row.shape,
        date: row.arrivalDate,
        roomClassId: row.roomClassId,
      })
      if (price !== null) {
        row.price = price
        row.basePrice = price
      }
    }
  } else {
    // Người dùng chọn lại "— Chọn giá phòng —" (rỗng): Lấy giá mặc định của loại phòng và breakfast theo DefaultBreakfast
    const matchedClass = roomClasses.value?.find(c => c.id === Number(row.roomClassId) || c.code === row.roomClassCode)
    if (matchedClass) {
      const defaultPrice = Number(matchedClass.price ?? matchedClass.room_price ?? matchedClass.standard_rate ?? 0)
      row.price = defaultPrice
      row.basePrice = defaultPrice
    }
    row.breakfastIncluded = getDefaultBreakfastSetting()
  }
  syncAllocationToRooms(row, { forceRate: true })
  if (row.rateCode) {
    applyAllocationRateCodeDailyPrices(row)
  }
}

async function handleRoomRateCodeChange(room, selectedValue = room?.rateCode) {
  if (!room) return
  const previousRateCode = room.rateCode
  const requestVersion = nextRateCodeRequestVersion(room)
  const selectedRateCode = String(selectedValue || '').trim()

  // Historical rows are immutable in this editor. Keep their visible rate
  // and prevent a late selector response from changing them.
  if (hasBookingRoomId(room) && !isRoomAllocationCandidate(room)) {
    room.rateCode = previousRateCode
    return
  }

  room.rateCode = selectedRateCode
  if (room.rateCode && room.rateCode !== 'Vui lòng chọn giá phòng') {
    await refreshRoomRateCodes()
    if (!isLatestRateCodeRequest(room, requestVersion, selectedRateCode)) return
    const rcObj = roomRateCodes.value.find(rc => String(rc.Ma || '').trim() === selectedRateCode)
    if (rcObj) {
      // Check expiration dates
      if (rcObj.BeginDate || rcObj.EndDate) {
        const arr = new Date(room.checkIn)
        const dep = new Date(room.checkOut)
        const begin = rcObj.BeginDate ? new Date(rcObj.BeginDate) : null
        const end = rcObj.EndDate ? new Date(rcObj.EndDate) : null
        
        arr.setHours(0,0,0,0)
        dep.setHours(0,0,0,0)
        if (begin) begin.setHours(0,0,0,0)
        if (end) end.setHours(0,0,0,0)

        if ((begin && arr < begin) || (end && dep > end)) {
          uiStore.showToast(`Mã giá phòng ${room.rateCode} đã hết hạn hoặc không áp dụng trong thời gian lưu trú này!`, 'error')
          room.rateCode = 'Vui lòng chọn giá phòng'
          return
        }
      }
      
      room.breakfast = !!rcObj.IncludeBF
      room._preserveAgreedRate = false
      room._manualRate = false
      
      const appliedDailyPrices = applyRateCodeDailyPricesToRoom(room)
      if (!appliedDailyPrices) {
        const roomClass = roomClasses.value.find(item => item.id === Number(room.roomClassId))
        const price = getRateCodePrice(
          room.rateCode,
          room.roomClassCode || roomClass?.code,
          room.checkIn,
          room.roomClassId,
          resolveRoomFormName(room.roomClassId, room.shape)
        )
        if (price !== null) {
          room.price = price
          room.basePrice = price
          room.total = calculateRoomTotal(room)
        }
      }

      // Sync back to allocation row
      if (modalForm.value.roomAllocations && isEditableAllocationRoom(room)) {
        const alloc = modalForm.value.roomAllocations.find(a => a.roomClassId === room.roomClassId)
        if (alloc) {
          alloc.rateCode = room.rateCode
          alloc.price = room.price
          alloc.basePrice = room.price
          alloc.breakfastIncluded = room.breakfast
        }
      }
    }
  } else {
    const matchedClass = roomClasses.value.find(item =>
      item.id === Number(room.roomClassId) || item.code === room.roomClassCode
    )
    const defaultPrice = Number(
      matchedClass?.price
      ?? matchedClass?.room_price
      ?? matchedClass?.standard_rate
      ?? 0
    )

    room.rateCode = ''
    room.price = defaultPrice
    room.basePrice = defaultPrice
    room.breakfast = getDefaultBreakfastSetting()
    room._preserveAgreedRate = false
    room._manualRate = false

    const existingDailyPrices = room.dailyRoomPrices && Object.keys(room.dailyRoomPrices).length > 0
    const hasRoomChargeServices = Array.isArray(room.services) && room.services.some(service =>
      service.service_code === 'RM' || service.service_code === 'ROOM_CHARGE'
    )
    if (existingDailyPrices || hasRoomChargeServices) {
      const dailyPrices = {}
      const isSameDay = !!room.checkIn && !!room.checkOut && (cleanDateStr(room.checkIn) === cleanDateStr(room.checkOut))
      const nights = isSameDay ? (room.hourly ? 1 : 0) : Math.max(Number(room.nights) || 0, 1)
      const arrival = new Date(`${room.checkIn}T00:00:00`)
      if (!Number.isNaN(arrival.getTime())) {
        for (let offset = 0; offset < nights; offset++) {
          const date = new Date(arrival)
          date.setDate(arrival.getDate() + offset)
          const year = date.getFullYear()
          const month = String(date.getMonth() + 1).padStart(2, '0')
          const day = String(date.getDate()).padStart(2, '0')
          dailyPrices[`${year}-${month}-${day}`] = defaultPrice
        }
      }
      room.dailyRoomPrices = Object.keys(dailyPrices).length ? dailyPrices : null

      if (Array.isArray(room.services)) {
        room.services.forEach(service => {
          const isRoomCharge = service.service_code === 'RM' || service.service_code === 'ROOM_CHARGE'
          const serviceDate = cleanDateStr(service.service_date)
          if (isRoomCharge && !service.is_posted && dailyPrices[serviceDate] !== undefined && isServiceRateEditable(serviceDate)) {
            service.rate = defaultPrice
            service.total = defaultPrice * Number(service.quantity || 1)
          }
        })
      }
    } else {
      room.dailyRoomPrices = null
    }
    room.total = calculateRoomTotal(room)

    if (modalForm.value.roomAllocations && isEditableAllocationRoom(room)) {
      const alloc = modalForm.value.roomAllocations.find(a => a.roomClassId === room.roomClassId)
      const siblingsWithRateCode = (modalForm.value.rooms || []).some(other =>
        other !== room
        && sameRoomClass(other, room.roomClassId)
        && isRoomAllocationCandidate(other)
        && other.rateCode
        && other.rateCode !== 'Vui lòng chọn giá phòng'
      )
      if (alloc && !siblingsWithRateCode) {
        alloc.rateCode = ''
        alloc.price = defaultPrice
        alloc.basePrice = defaultPrice
        alloc.breakfastIncluded = room.breakfast
      }
    }
  }
}

function isPriceDisabled(row) {
  if (!row.rateCode) return false
  const rcObj = roomRateCodes.value.find(rc => rc.Ma === row.rateCode)
  if (rcObj) {
    return !rcObj.AllowChangeRate
  }
  return false
}

function isRoomPriceDisabled(room) {
  if (!room.rateCode || room.rateCode === 'Vui lòng chọn giá phòng') return false
  const rcObj = roomRateCodes.value.find(rc => rc.Ma === room.rateCode)
  if (rcObj) {
    return !rcObj.AllowChangeRate
  }
  return false
}

const activeDiscountRowId = ref(null)

function toggleDiscountPopover(row) {
  if (activeDiscountRowId.value === row.roomClassId) {
    activeDiscountRowId.value = null
  } else {
    activeDiscountRowId.value = row.roomClassId
  }
}

const activeRoomDiscountId = ref(null)

function toggleRoomDiscountPopover(room) {
  if (activeRoomDiscountId.value === room.id) {
    activeRoomDiscountId.value = null
  } else {
    activeRoomDiscountId.value = room.id
  }
}

// Dòng 397: sửa giá ở dòng phòng chỉ đổi rate/base_price của phòng, không
// ghi giá từng ngày (dailyRoomPrices -> booking_room_services). Đêm đã có giá
// theo ngày lưu trong DB giữ nguyên; các đêm còn lại hiển thị theo giá phòng.
function applyRoomRowPrice(room) {
  if (!room) return
  room.dailyRoomPrices = keepSavedDailyRoomPrices(room.dailyRoomPrices, room.services)
  room.total = calculateRoomTotal(room)
}

function handleRoomPriceChange(room, newPrice) {
  const priceVal = cleanCurrencyValue(newPrice)
  room.price = priceVal
  room.basePrice = priceVal
  room._manualRate = true
  applyRoomRowPrice(room)
}

function calculateRoomAdjustedPrice(room) {
  if (room.basePrice === undefined || room.basePrice === null || isNaN(room.basePrice) || Number(room.basePrice) === 0) {
    room.basePrice = cleanCurrencyValue(room.price)
  }
  
  let val = Number(room.discountValue) || 0
  if (isNaN(val)) val = 0
  
  let adjusted = Number(room.basePrice) || 0
  if (isNaN(adjusted)) adjusted = 0
  
  if (room.discountUnit === 'percent') {
    const adjustAmount = Math.round(adjusted * (val / 100))
    if (room.discountType === 'up') {
      adjusted = adjusted + adjustAmount
    } else {
      adjusted = Math.max(0, adjusted - adjustAmount)
    }
  } else {
    if (room.discountType === 'up') {
      adjusted = adjusted + val
    } else {
      adjusted = Math.max(0, adjusted - val)
    }
  }
  
  room.price = adjusted
  room._manualRate = true
  applyRoomRowPrice(room)
  
  // Sync back to allocation row
  const parentObj = (modalForm.value && isModalOpen.value) ? modalForm.value : activeTab.value
  if (parentObj && parentObj.roomAllocations) {
    const alloc = parentObj.roomAllocations.find(a => a.roomClassId === room.roomClassId)
    if (alloc) {
      alloc.price = room.price
      alloc.basePrice = room.basePrice
      alloc.discountType = room.discountType
      alloc.discountValue = room.discountValue
      alloc.discountUnit = room.discountUnit
    }
  }
}

const activeServiceDiscountKey = ref(null)
const activeDiscountContext = ref(null)

function toggleServiceDiscountPopover(room, svc) {
  if (isMoveHistoryBillReference(svc)) return
  const cleanDate = cleanDateStr(svc.service_date)
  const key = `${room.id}_${svc.id || cleanDate}`
  if (activeServiceDiscountKey.value === key) {
    closeDiscountPopover(room, svc)
  } else {
    if (activeServiceDiscountKey.value && activeDiscountContext.value) {
      closeDiscountPopover(activeDiscountContext.value.room, activeDiscountContext.value.svc)
    }
    activeServiceDiscountKey.value = key
    activeDiscountContext.value = { room, svc }
    activeRoomDiscountId.value = null
    activeDiscountRowId.value = null
  }
}

function getServiceDiscountObj(room, svc) {
  const cleanDate = cleanDateStr(svc.service_date)
  if (!room.dailyRoomDiscounts) room.dailyRoomDiscounts = {}
  if (!room.dailyRoomDiscounts[cleanDate]) {
    const roomBase = Number(room.basePrice) > 0 ? Number(room.basePrice) : (Number(room.price) || 0)
    const currentRate = Number(svc.rate) > 0 ? Number(svc.rate) : roomBase
    room.dailyRoomDiscounts[cleanDate] = {
      discountType: 'down',
      discountValue: 0,
      discountUnit: 'percent',
      baseRate: currentRate
    }
  }
  return room.dailyRoomDiscounts[cleanDate]
}

function getServiceDiscountLabel(room, svc) {
  const isRoomCharge = isRoomChargeService(svc)
  if (!isRoomCharge) return '—'
  const cleanDate = cleanDateStr(svc.service_date)
  const disc = room.dailyRoomDiscounts?.[cleanDate]
  if (!disc || !disc.discountValue) return 'Tăng/Giảm giá'
  const sign = disc.discountType === 'up' ? '+' : '-'
  const unit = disc.discountUnit === 'percent' ? '%' : ''
  const formattedVal = disc.discountUnit === 'percent' ? disc.discountValue : formatCurrencyInput(disc.discountValue)
  return `${sign}${formattedVal}${unit}`
}

function getNightAdjustedPrice(room, svc) {
  const disc = getServiceDiscountObj(room, svc)
  let base = Number(disc.baseRate) || 0
  if (base === 0) {
    base = Number(room.basePrice) || Number(room.price) || Number(svc.rate) || 0
    disc.baseRate = base
  }
  let val = Number(disc.discountValue) || 0
  if (disc.discountUnit === 'percent') {
    const adjustAmount = Math.round(base * (val / 100))
    return disc.discountType === 'up' ? base + adjustAmount : Math.max(0, base - adjustAmount)
  } else {
    return disc.discountType === 'up' ? base + val : Math.max(0, base - val)
  }
}

function calculateNightAdjustedPrice(room, svc) {
  const adjusted = getNightAdjustedPrice(room, svc)
  // Cập nhật giá trị local tức thời - KHÔNG gọi API và reload services liên tục khi gõ phím
  handleServiceRateChange(room, svc, adjusted)
}

async function closeDiscountPopover(room, svc) {
  if (!room && activeDiscountContext.value) {
    room = activeDiscountContext.value.room
    svc = activeDiscountContext.value.svc
  }
  activeDiscountContext.value = null
  activeDiscountRowId.value = null
  activeRoomDiscountId.value = null
  activeServiceDiscountKey.value = null

  if (room && svc && room.bookingRoomId && !String(room.bookingRoomId).startsWith('temp-')) {
    const cleanDate = cleanDateStr(svc.service_date)
    const newRate = (room.dailyRoomPrices && room.dailyRoomPrices[cleanDate] !== undefined)
      ? room.dailyRoomPrices[cleanDate]
      : (Number(svc.rate) || 0)

    if (svc.bill_ref) {
      svc.bill_ref.Amount = newRate * (svc.bill_ref.Quantity || 1)
      svc.bill_ref.rate = newRate
    }
    if (room.serviceBills && Array.isArray(room.serviceBills)) {
      const matchedBill = room.serviceBills.find(sb => {
        const sbDate = getBillRecordDateStr(sb)
        return (sb.Ma && svc.bill_ref && String(sb.Ma) === String(svc.bill_ref.Ma)) ||
               (sbDate === cleanDate && isRoomChargeBillRecord(sb))
      })
      if (matchedBill) {
        matchedBill.Amount = newRate * (matchedBill.Quantity || 1)
        matchedBill.rate = newRate
      }
    }

    try {
      const payload = {
        booking_room_id: room.bookingRoomId,
        service_code: 'RM',
        service_name: svc.service_name || getHotelServiceName('RM', 'Dịch vụ phòng nghỉ'),
        guest_id: svc.guest_id || null,
        service_date: cleanDate,
        quantity: svc.quantity || 1,
        rate: newRate,
        is_room: 1
      }
      const res = await createBookingRoomService(room.bookingRoomId, payload)
      if (res?.data?.success) {
        uiStore.showToast('Cập nhật đơn giá phòng thành công!', 'success')
        if (res.data?.service_bill && room.serviceBills && Array.isArray(room.serviceBills)) {
          const updatedBill = res.data.service_bill
          const idx = room.serviceBills.findIndex(b => String(b.Ma) === String(updatedBill.Ma))
          if (idx !== -1) {
            room.serviceBills[idx] = { ...room.serviceBills[idx], ...updatedBill }
          }
        }
        const freshRes = await fetchBookingRoomServices(room.bookingRoomId)
        room.services = mergeRoomServices(room, (freshRes.data?.data || []).map(s => ({
          ...s,
          service_date: cleanDateStr(s.service_date)
        })))
        room.total = calculateRoomTotal(room)
      }
    } catch (err) {
      console.error('Lỗi lưu dịch vụ phòng khi đóng popover giảm giá:', err)
    }
  }
}

function handleGlobalClick(event) {
  isColorPickerOpen.value = false
  closeDiscountPopover()
  const toggleBtn = document.getElementById('column-selector-toggle')
  const selectorContainer = document.getElementById('column-selector-container')
  if (toggleBtn && selectorContainer) {
    if (!toggleBtn.contains(event.target) && !selectorContainer.contains(event.target)) {
      showColumnSelector.value = false
    }
  }
}

function calculateAdjustedPrice(row) {
  if (row.basePrice === undefined || row.basePrice === null || isNaN(row.basePrice)) {
    row.basePrice = cleanCurrencyValue(row.price)
  }
  
  let val = Number(row.discountValue) || 0
  if (isNaN(val)) val = 0
  
  let adjusted = Number(row.basePrice) || 0
  if (isNaN(adjusted)) adjusted = 0
  
  if (row.discountUnit === 'percent') {
    const adjustAmount = Math.round(adjusted * (val / 100))
    if (row.discountType === 'up') {
      adjusted = adjusted + adjustAmount
    } else {
      adjusted = Math.max(0, adjusted - adjustAmount)
    }
  } else {
    if (row.discountType === 'up') {
      adjusted = adjusted + val
    } else {
      adjusted = Math.max(0, adjusted - val)
    }
  }
  
  row.price = adjusted
  
  // Also update the formatted discount string to save to database or display
  row.discount = getDiscountLabel(row)
  
  syncAllocationToRooms(row)
}

function getDiscountLabel(row) {
  if (!row.discountValue) return 'Tăng/Giảm giá'
  const sign = row.discountType === 'up' ? '+' : '-'
  const unit = row.discountUnit === 'percent' ? '%' : ''
  const formattedVal = row.discountUnit === 'percent' ? row.discountValue : formatCurrencyInput(row.discountValue)
  return `${sign}${formattedVal}${unit}`
}

function getOccupancyCount(row) {
  return (row?.rooms || []).length
}

function getRateCodePrice(rateCodeMa, roomClassCode, dateStr, roomClassId, roomForm = '') {
  return resolveRateCodePrice(roomRateCodes.value, {
    rateCode: rateCodeMa,
    roomClassCode,
    roomForm,
    date: dateStr,
    roomClassId,
  })
}

// Dòng 526: giá phòng đã chốt bù cho đêm thuộc kỳ lưu trú đã lưu nhưng thiếu dòng RM.
// Đêm mới thêm lấy bảng giá hiện tại, trừ trường hợp đang giữ giá thỏa thuận khi đổi loại phòng.
function applyRateCodeDailyPricesToRoom(room, { keepSavedRates = false } = {}) {
  if (!room?.rateCode || room.rateCode === 'Vui lòng chọn giá phòng') return false
  const keepSaved = keepSavedRates
  const preserveAgreed = keepSaved || !!room._preserveAgreedRate
  const roomPrice = Number(room.price)
  const savedRoomPrice = room.price != null && room.price !== '' && Number.isFinite(roomPrice) ? roomPrice : null
  const previousDailyPrices = room.dailyRoomPrices && typeof room.dailyRoomPrices === 'object'
    ? room.dailyRoomPrices
    : {}
  const savedStay = keepSaved ? room.savedStay : null

  const roomClass = roomClasses.value.find(item => item.id === Number(room.roomClassId))
  const configuredPrices = buildRateCodeDailyPrices(roomRateCodes.value, {
    rateCode: room.rateCode,
    roomClassCode: room.roomClassCode || roomClass?.code,
    roomForm: resolveRoomFormName(room.roomClassId, room.shape),
    roomClassId: room.roomClassId,
    arrivalDate: room.checkIn,
    departureDate: room.checkOut,
  })
  const dates = Object.keys(configuredPrices).sort()
  if (dates.length === 0) return false

  const dailyPrices = {}
  dates.forEach(date => {
    const existingRoomCharge = (room.services || []).find(service =>
      (service.service_code === 'RM' || service.service_code === 'ROOM_CHARGE')
      && cleanDateStr(service.service_date) === date
    )
    const isLocked = existingRoomCharge?.is_posted || !isServiceRateEditable(date)

    if (isLocked) {
      dailyPrices[date] = room.dailyRoomPrices?.[date]
        ?? (existingRoomCharge ? Number(existingRoomCharge.rate) || 0 : Number(room.price) || 0)
      return
    }

    if (preserveAgreed && existingRoomCharge) {
      dailyPrices[date] = Number(previousDailyPrices[date] ?? existingRoomCharge.rate) || 0
      return
    }

    if (preserveAgreed && previousDailyPrices[date] !== undefined) {
      dailyPrices[date] = Number(previousDailyPrices[date]) || 0
      return
    }

    const isSavedNight = savedStay && date >= savedStay.checkIn
      && (date < savedStay.checkOut || (savedStay.hourly && date === savedStay.checkIn))
    if ((room._preserveAgreedRate || isSavedNight) && savedRoomPrice !== null) {
      dailyPrices[date] = savedRoomPrice
      return
    }

    dailyPrices[date] = configuredPrices[date]
    if (existingRoomCharge) {
      existingRoomCharge.rate = configuredPrices[date]
      existingRoomCharge.total = configuredPrices[date] * Number(existingRoomCharge.quantity || 1)
    }
  })

  room.dailyRoomPrices = dailyPrices
  const representativeDate = dates.find(date => isServiceRateEditable(date)) || dates[0]
  // Nạp booking: giữ giá phòng đã lưu (dòng 526). Giá phòng không theo giá sửa tay của một đêm (dòng 397).
  room.price = preserveAgreed && savedRoomPrice !== null
    ? savedRoomPrice
    : Number(dailyPrices[representativeDate]) || 0
  room.basePrice = room.price
  room.total = calculateRoomTotal(room)
  return true
}

// Dòng 526: đổi ngày ở của phòng đã lưu thì đêm đã chốt và giá phòng giữ nguyên, chỉ đêm mới thêm lấy
// bảng giá hiện tại. Phòng chưa lưu vẫn tính lại theo bảng giá.
function applyRatesAfterStayDateChange(room) {
  return applyRateCodeDailyPricesToRoom(room, { keepSavedRates: hasBookingRoomId(room) })
}

function applyAllocationRateCodeDailyPrices(row) {
  if (!row) return

  ;(row.rooms || []).forEach(room => {
    const matchesAllocation = sameRoomClass(room, row.roomClassId)
      || room.type === row.roomClassName
      || room.shape === row.roomClassCode
    if (!matchesAllocation || !isEditableAllocationRoom(room)) return

    room.rateCode = row.rateCode
    applyRateCodeDailyPricesToRoom(room)
  })
}

function hydrateLoadedRateCodePrices() {
  tabs.value.forEach(tab => {
    const rooms = tab.rooms || []
    rooms.forEach(room => {
      if (room.rateCode && room.rateCode !== 'Vui lòng chọn giá phòng') {
        applyRateCodeDailyPricesToRoom(room, { keepSavedRates: true })
      }
    })
  })
}

async function handleAddTabClick() {
  await refreshRoomRateCodes()
  isEditModal.value = false
  modalPos.value = { x: 0, y: 0 }
  isColorChanged.value = false
  const today = systemDate.value || new Date().toISOString().split('T')[0]
  const tomorrowDate = new Date(today); tomorrowDate.setDate(tomorrowDate.getDate() + 1)
  const tomorrow = tomorrowDate.toISOString().split('T')[0]

  modalForm.value = {
    ...emptyForm(),
    checkIn: today,
    checkOut: tomorrow,
    nights: 1,
    registrationStatusId: registrationStatuses.value.find(s =>
      !s.is_hidden
      && s.booking_status_id !== null
      && s.booking_status_id !== undefined
      && s.booking_status_id !== ''
    )?.booking_status_id || null,
    paymentMethodId: null,
    marketId: null,
    customerSourceId: null,
    color: hotelSettings.value?.ColorDefaultBookingRoomMap || '#97D5FF',
    isGit: true,
    isMasterRoomRate: true,
    servicePackageId: null,
    // Dòng 492: đăng ký mới mặc định thông tin đưa đón để trống.
    shuttleInfo: [],
    roomAllocations: [],
  }
  roomAddDraft.value = initRoomAddDraft(today, tomorrow)
  await updateRoomAvailability()
  modalSubTab.value = 'info'
  isModalOpen.value = true
  nextTick(() => {
    autoResizeTextarea()
    initialModalSnapshot.value = getModalFormSnapshot()
    initialBookingSnapshot.value = getModalBookingSnapshot()
    initialRoomsSnapshot.value = getModalRoomsSnapshot()
  })
}

function fillModalForm(tab) {
  if (!tab) return
  modalForm.value = {
    dbId: tab.dbId,
    bookingCode: tab.id || tab.bookingCode,
    bookingName: tab.bookingName,
    color: tab.color || '#000000',
    checkIn: tab.checkIn,
    checkOut: tab.checkOut,
    nights: tab.nights,
    registrationStatusId: tab.registrationStatusId,
    confirmDate: tab.confirmDate || '',
    expiredDate: tab.expiredDate || '',
    companyId: tab.companyId,
    paymentMethodId: tab.paymentMethodId,
    paymentValue: tab.paymentValue || 0,
    externalBookingCode: tab.externalBookingCode || '',
    salesPerson: tab.salesPerson || '',
    isGit: tab.isGit !== undefined ? tab.isGit : true,
    isMasterRoomRate: tab.isMasterRoomRate !== undefined ? Boolean(tab.isMasterRoomRate) : true,
    servicePackageId: tab.servicePackageId || null,
    hasVat: tab.hasVat || false,
    marketId: tab.marketId,
    customerSourceId: tab.customerSourceId,
    bookerId: tab.bookerId,
    contactName: tab.contactName || '',
    contactEmail: tab.contactEmail || '',
    contactPhone: tab.contactPhone || '',
    note: tab.note || '',
    specialRequests: tab.specialRequests || '',
    // Dòng 492: không tự thêm dòng đưa đón mặc định; đã xóa hết thì mở lại vẫn trống.
    shuttleInfo: normalizeShuttleInfo(tab.shuttleInfo),
    roomAllocations: [],
    deposits: JSON.parse(JSON.stringify(tab.deposits || [])),
    rooms: [],
    createdBy: tab.createdBy || '',
    createdAt: tab.createdAt || '',
  }
  nextTick(() => {
    autoResizeTextarea()
    initialModalSnapshot.value = getModalFormSnapshot()
    initialBookingSnapshot.value = getModalBookingSnapshot()
    initialRoomsSnapshot.value = getModalRoomsSnapshot()
  })
}

async function openEditModal() {
  const tab = activeTab.value
  if (!tab) return
  const isCheckedOut = Number(tab.status) === 2
  const isCancelled = isRegistrationReadonly(tab.status)
  if (isCheckedOut && !bookingCapabilities.value.can_update_checkout_booking) {
    uiStore.showToast('Bạn không có quyền chỉnh sửa thông tin đăng ký đã checkout.', 'error')
    return
  }
  if (!isCheckedOut && !isCancelled) await refreshRoomRateCodes()
  modalPos.value = { x: 0, y: 0 }
  isEditModal.value = true
  isColorChanged.value = false
  fillModalForm(tab)
  if (!isCheckedOut && !isCancelled) {
    roomAddDraft.value = initRoomAddDraft(tab.checkIn, tab.checkOut)
    await updateRoomAvailability()
  } else {
    roomAddDraft.value = []
  }
  modalSubTab.value = 'info'
  isModalOpen.value = true
}
// Task 580 (07/12): icon cạnh ô Người đặt phòng -> thêm mới người đặt, lưu xong tự chọn và điền thông tin liên hệ.
const showBookerQuickAdd = ref(false)
const selectedBooker = computed(() => bookers.value.find(b => b.id === Number(modalForm.value.bookerId)) || null)
function handleBookerQuickAdded(booker) {
  showBookerQuickAdd.value = false
  if (!booker || booker.id == null) return
  bookers.value = upsertBooker(bookers.value, booker)
  applyBookerToContact(modalForm.value, booker)
}

function handleBookerChange() {
  const selected = bookers.value.find(b => b.id === Number(modalForm.value.bookerId))
  if (selected) {
    modalForm.value.contactName  = selected.name
    modalForm.value.contactEmail = selected.email || ''
    modalForm.value.contactPhone = selected.phone || ''
  }
}

function handleCompanyChange() {
  const co = companies.value.find(c => c.id === Number(modalForm.value.companyId))
  if (!co) return

  // Auto-fill thông tin liên hệ từ booker của công ty (nếu chưa có)
  if (co.booker_id) {
    const booker = bookers.value.find(bk => bk.id === co.booker_id)
    if (booker) {
      if (!modalForm.value.bookerId) modalForm.value.bookerId = booker.id
      if (!modalForm.value.contactName)  modalForm.value.contactName  = booker.name  || ''
      if (!modalForm.value.contactEmail) modalForm.value.contactEmail = booker.email || ''
      if (!modalForm.value.contactPhone) modalForm.value.contactPhone = booker.phone || ''
    }
  }

  // Auto-fill người bán từ công ty (nếu chưa chọn)
  if (!modalForm.value.salesPerson && co.sales_person) {
    modalForm.value.salesPerson = co.sales_person.username || co.sales_person.name || ''
  }

  // Auto-fill thị trường từ công ty
  if (co.market_id) {
    modalForm.value.marketId = co.market_id
  }

  // Auto-fill nguồn khách từ công ty
  if (co.customer_source_id) {
    modalForm.value.customerSourceId = co.customer_source_id
  }
}

watch(() => modalForm.value.registrationStatusId, (newId) => {
  if (newId) {
    const st = registrationStatuses.value.find(rs => Number(rs.booking_status_id) === Number(newId))
    if (st && st.is_availability === false) {
      uiStore.showToast('Chú ý: Tình trạng đăng ký này không giữ phòng trống (is_availability = 0)', 'info')
    }
  }
  // Chỉ tự tính cho đăng ký mới; đăng ký đã lưu tính lại khi người dùng đổi trạng thái (@change) - tránh ghi đè ngày xác nhận khi mở booking (dòng 495)
  handleConfirmDateCalculation(false)
})

watch(() => modalForm.value.checkIn, () => {
  if (!modalForm.value.dbId) {
    handleConfirmDateCalculation(false)
  }
})

function addDaysToDateStr(dateStr, days) {
  if (!dateStr) return ''
  const parts = dateStr.split('-')
  if (parts.length !== 3) return dateStr
  const y = parseInt(parts[0], 10)
  const m = parseInt(parts[1], 10) - 1
  const d = parseInt(parts[2], 10)
  const date = new Date(y, m, d)
  date.setDate(date.getDate() + days)
  const newY = date.getFullYear()
  const newM = String(date.getMonth() + 1).padStart(2, '0')
  const newD = String(date.getDate()).padStart(2, '0')
  return `${newY}-${newM}-${newD}`
}

function handleConfirmDateCalculation(isUserStatusChange = false) {
  // Dòng 539: đăng ký đã tạo thì ngày xác nhận giữ nguyên, kể cả khi đổi tình trạng đăng ký.
  // Chỉ đăng ký mới (chưa lưu) mới tự tính theo tình trạng; người dùng vẫn tự sửa tay được.
  if (modalForm.value.dbId) return

  const statusId = modalForm.value.registrationStatusId
  if (!statusId) return
  const status = registrationStatuses.value.find(s => Number(s.booking_status_id) === Number(statusId))
  if (!status) return

  const sysDate = systemDate.value || parseApiDate(new Date())
  const cutOff = Number(status.confirmation_days ?? status.cut_off_day ?? 0)

  if (modalForm.value.checkIn) {
    const calcDate = addDaysToDateStr(modalForm.value.checkIn, -cutOff)
    if (calcDate < sysDate) {
      modalForm.value.confirmDate = sysDate
    } else if (calcDate > modalForm.value.checkIn) {
      modalForm.value.confirmDate = modalForm.value.checkIn
    } else {
      modalForm.value.confirmDate = calcDate
    }
  }
}

async function incrementNights() {
  modalForm.value.nights++
  await handleNightsChange()
}

async function decrementNights() {
  if (modalForm.value.nights > 0) {
    modalForm.value.nights--
    await handleNightsChange()
  }
}

function autoResizeTextarea() {
  nextTick(() => {
    const el = document.getElementById('booking-note-textarea')
    if (el) {
      el.style.height = 'auto'
      el.style.height = el.scrollHeight + 'px'
    }
  })
}

function formatDateTime(val) {
  if (!val) return ''
  const d = new Date(val)
  if (isNaN(d.getTime())) return val
  const day = String(d.getDate()).padStart(2, '0')
  const month = String(d.getMonth() + 1).padStart(2, '0')
  const year = d.getFullYear()
  const hours = String(d.getHours()).padStart(2, '0')
  const minutes = String(d.getMinutes()).padStart(2, '0')
  const seconds = String(d.getSeconds()).padStart(2, '0')
  return `${day}/${month}/${year} ${hours}:${minutes}:${seconds}`
}

async function updateRoomAvailability() {
  if (!modalForm.value.checkIn || !modalForm.value.checkOut) return

  if (modalForm.value.checkIn > modalForm.value.checkOut) {
    if (roomAddDraft.value) {
      roomAddDraft.value.forEach(alloc => {
        alloc.availableRooms = 0
      })
    }
    return
  }

  try {
    const res = await fetchAvailability({
      start_date: modalForm.value.checkIn,
      end_date: modalForm.value.checkOut
    })
    const grid = res.data?.data?.grid || res.data?.grid || {}

    const dates = []
    if (modalForm.value.checkIn === modalForm.value.checkOut) {
      dates.push(modalForm.value.checkIn)
    } else {
      let curr = new Date(modalForm.value.checkIn)
      const end = new Date(modalForm.value.checkOut)
      while (curr < end) {
        dates.push(curr.toISOString().split('T')[0])
        curr.setDate(curr.getDate() + 1)
      }
    }

    if (roomAddDraft.value) {
      roomAddDraft.value.forEach(alloc => {
        const classCode = alloc.roomClassCode
        const dayData = grid[classCode] || {}
        
        let minAv = 999
        dates.forEach(dStr => {
          const av = dayData[dStr]?.av !== undefined ? Number(dayData[dStr].av) : null
          if (av !== null && av < minAv) {
            minAv = av
          }
        })

        if (minAv === 999) {
          minAv = 0
        }
        


        alloc.availableRooms = minAv
        if (!allowInputOverAV.value && !isWaitingBooking.value) {
          if (minAv <= 0 && (Number(alloc.quantity) || 0) > 0) {
            alloc.quantity = 0
            updateAllocatedRooms(alloc)
          } else if (minAv > 0 && (Number(alloc.quantity) || 0) > minAv) {
            alloc.quantity = minAv
            updateAllocatedRooms(alloc)
          }
        }
      })
    }
  } catch (err) {
    console.error('Lỗi khi tải tình trạng phòng trống:', err)
  }
}

function updateAllocatedRooms(row) {
  row.quantity = normalizeAllocationQuantity(row.quantity)
  validateRoomQuantity(row)

  if (!Array.isArray(row.rooms)) row.rooms = []
  const diff = row.quantity - row.rooms.length

  if (diff > 0) {
    for (let i = 0; i < diff; i++) {
      row.rooms.push({
        id: Date.now() + Math.random(),
        roomClassId: row.roomClassId,
        initialRoomClassId: row.roomClassId,
        roomClassCode: row.roomClassCode,
        roomClassName: row.roomClassName,
        type: row.roomClassName,
        initialType: row.roomClassName,
        shape: resolveRoomFormName(row.roomClassId, row.shape),
        roomNumber: '',
        checkIn: row.arrivalDate || modalForm.value.checkIn,
        checkOut: row.departureDate || modalForm.value.checkOut,
        nights: row.nights || modalForm.value.nights,
        price: row.price || 0,
        rateCode: row.rateCode || row.ratePlanCode || 'Vui lòng chọn giá phòng',
        guestName: '',
        adults: row.adults || 2,
        babies: row.babies || 0,
        children: row.children || 0,
        breakfast: row.breakfastIncluded !== undefined ? !!row.breakfastIncluded : getDefaultBreakfastSetting(),
        extraBedPrice: row.extraBedPrice !== undefined ? Number(row.extraBedPrice) : (Number(hotelSettings.value?.extra_bed_rate) || 300000),
        hourly: (row.arrivalDate || modalForm.value.checkIn) === (row.departureDate || modalForm.value.checkOut),
        arrivalTime: standardCheckInTime.value,
        hoursOut: standardCheckOutTime.value,
        isPreassigned: false,
        initialRoomClass: row.roomClassCode,
        transferredFrom: '',
        roomStatus: 'Sạch',
        allotmentCode: '',
        roomCode: '',
        total: Number(row.price || 0) * (Number(row.nights || modalForm.value.nights) || 1) + getServicesTotal(row),
        discount: null,
        discountType: 'down',
        discountValue: 0,
        discountUnit: 'percent',
        basePrice: row.price || 0,
        bookingRoomStatus: 0,
      })
    }
  } else if (diff < 0) {
    row.rooms.splice(row.quantity)
  }

  if (row.rateCode) {
    applyAllocationRateCodeDailyPrices(row)
  }
}

function isQuantityDisabled(row) {
  if (isWaitingBooking.value || allowInputOverAV.value) return false
  return (Number(row.availableRooms) || 0) <= 0
}

function handleQuantityInput(row) {
  if (!isWaitingBooking.value && !allowInputOverAV.value) {
    const avail = Number(row.availableRooms) || 0
    if (avail <= 0) {
      row.quantity = 0
      uiStore.showToast('Loại phòng đã hết phòng trống. Không được phép nhập số lượng khi AllowInputOverAV = 0!', 'error')
    } else if (Number(row.quantity) > avail) {
      row.quantity = avail
      uiStore.showToast(`Số lượng phòng không được vượt quá số phòng trống (${avail})!`, 'error')
    }
  }
  updateAllocatedRooms(row)
}

function handleIncreaseQuantity(row) {
  if (isQuantityDisabled(row)) return
  const current = Number(row.quantity) || 0
  const avail = Number(row.availableRooms) || 0
  if (!isWaitingBooking.value && !allowInputOverAV.value && current >= avail) {
    uiStore.showToast(`Số lượng phòng không được vượt quá số phòng trống (${avail})!`, 'error')
    return
  }
  row.quantity = current + 1
  updateAllocatedRooms(row)
}

function handleDecreaseQuantity(row) {
  if (isQuantityDisabled(row)) return
  const current = Number(row.quantity) || 0
  if (current > 0) {
    row.quantity = current - 1
    updateAllocatedRooms(row)
  }
}

function validateRoomQuantity(alloc) {
  if (isWaitingBooking.value) return

  if (!allowInputOverAV.value) {
    const avail = Number(alloc.availableRooms) || 0
    if (avail <= 0 && (Number(alloc.quantity) || 0) > 0) {
      alloc.quantity = 0
      uiStore.showToast('Loại phòng đã hết phòng trống. Không được phép nhập số lượng khi AllowInputOverAV = 0!', 'error')
    } else if (avail > 0 && (Number(alloc.quantity) || 0) > avail) {
      alloc.quantity = avail
      uiStore.showToast(`Số lượng phòng không được vượt quá số phòng trống (${avail})!`, 'error')
    }
  } else if (hotelSettings.value?.allow_over_room_type === 0 || hotelSettings.value?.allow_over_room_type === false) {
    if (alloc.quantity > alloc.availableRooms) {
      uiStore.showToast('Cảnh báo: Đã vượt quá số lượng phòng trống cho phép!', 'error')
    }
  }
}

async function handleCheckInChange() {
  await handleDateChange()
}

function warnSyncRoomDateDisabled() {
  uiStore.showToast('Thông số cấu hình SyncRoomDateByBookingDate = 0: Không cho phép chỉnh sửa ngày đến/đi và số đêm trực tiếp trên thanh tiêu đề.', 'warning')
}

async function handleMainCheckInChange() {
  if (!isSyncRoomDateEnabled.value) {
    warnSyncRoomDateDisabled()
    return
  }
  await handleMainDateChange()
}

async function handleDateChange() {
  const ci = new Date(modalForm.value.checkIn)
  let co = new Date(modalForm.value.checkOut)
  if (!isNaN(ci) && !isNaN(co)) {
    if (co < ci) {
      co = new Date(ci)
      co.setDate(ci.getDate() + 1)
      modalForm.value.checkOut = co.toISOString().split('T')[0]
    }
    const diff = Math.ceil((co - ci) / 86400000)
    modalForm.value.nights = diff >= 0 ? diff : 0
    
    // The add-room draft owns its dates; persisted booking rooms are not part
    // of this form and are intentionally untouched.
    if (roomAddDraft.value) {
      roomAddDraft.value.forEach(alloc => {
        alloc.arrivalDate = modalForm.value.checkIn
        alloc.departureDate = modalForm.value.checkOut
        alloc.nights = modalForm.value.nights
      })
    }
    roomAddDraft.value.forEach(alloc => {
      ;(alloc.rooms || []).forEach(r => {
        r.checkIn = modalForm.value.checkIn
        r.checkOut = modalForm.value.checkOut
        r.nights = modalForm.value.nights
        r.total = (r.price || 0) * (r.nights || 1)

        if (r.dailyRoomPrices) {
          Object.keys(r.dailyRoomPrices).forEach(dStr => {
            if (dStr >= modalForm.value.checkOut) {
              delete r.dailyRoomPrices[dStr]
            }
          })
        }
        if (r.services) {
          r.services = r.services.filter(s => {
            if (!s.service_date) return true
            return s.service_date < modalForm.value.checkOut
          })
        }
        applyRateCodeDailyPricesToRoom(r)
      })
    })
    
    if (!modalForm.value.dbId) {
      handleConfirmDateCalculation(false)
    }
    await updateRoomAvailability()
  }
}

async function handleMainDateChange() {
  if (!isSyncRoomDateEnabled.value) {
    warnSyncRoomDateDisabled()
    return
  }
  const tab = activeTab.value
  if (!tab) return
  const ci = new Date(tab.checkIn)
  let co = new Date(tab.checkOut)
  if (!isNaN(ci) && !isNaN(co)) {
    if (co < ci) {
      co = new Date(ci)
      co.setDate(ci.getDate() + 1)
      tab.checkOut = co.toISOString().split('T')[0]
    }
    const diff = Math.ceil((co - ci) / 86400000)
    tab.nights = diff >= 0 ? diff : 0
    
    // Row 275: preserve past arrival dates, but still sync reserved departures.
    const sysDate = systemDate.value || parseApiDate(new Date())
    const canSyncArrival = !tab.checkIn || tab.checkIn >= sysDate
    const canSyncToRooms = isSyncRoomDateEnabled.value

    if (canSyncToRooms) {
      // Sync dates to allocations & rooms in tab
      if (tab.roomAllocations) {
        tab.roomAllocations.forEach(alloc => {
          if (canSyncArrival) alloc.arrivalDate = tab.checkIn
          alloc.departureDate = tab.checkOut
          alloc.nights = Math.max(0, Math.ceil((new Date(alloc.departureDate) - new Date(alloc.arrivalDate)) / 86400000))
        })
      }
      if (tab.rooms) {
        tab.rooms.forEach(r => {
          if (!isEditableAllocationRoom(r) || Number(r.bookingRoomStatus) !== 0) return
          if (canSyncArrival) r.checkIn = tab.checkIn
          r.checkOut = tab.checkOut
          r.nights = Math.max(0, Math.ceil((new Date(r.checkOut) - new Date(r.checkIn)) / 86400000))
          r.total = (r.price || 0) * (r.nights || 1)

          if (r.dailyRoomPrices) {
            Object.keys(r.dailyRoomPrices).forEach(dStr => {
              if (dStr >= tab.checkOut) {
                delete r.dailyRoomPrices[dStr]
              }
            })
          }
          if (r.services) {
            r.services = r.services.filter(s => {
              if (!s.service_date) return true
              return s.service_date < tab.checkOut
            })
          }
          applyRatesAfterStayDateChange(r)
        })
      }
    }
    await updateRoomAvailability()
  }
}

async function handleMainNightsChange() {
  if (!isSyncRoomDateEnabled.value) {
    warnSyncRoomDateDisabled()
    return
  }
  const tab = activeTab.value
  if (!tab) return
  const ci = new Date(tab.checkIn)
  if (!isNaN(ci) && Number(tab.nights) >= 0) {
    const co = new Date(ci)
    co.setDate(ci.getDate() + Number(tab.nights))
    tab.checkOut = co.toISOString().split('T')[0]
    
    // Row 275: changing header nights changes departure, not room arrival.
    const canSyncToRooms = isSyncRoomDateEnabled.value

    if (canSyncToRooms) {
      // Sync to rooms and allocations in tab
      if (tab.roomAllocations) {
        tab.roomAllocations.forEach(alloc => {
          alloc.departureDate = tab.checkOut
          alloc.nights = Math.max(0, Math.ceil((new Date(alloc.departureDate) - new Date(alloc.arrivalDate)) / 86400000))
        })
      }
      if (tab.rooms) {
        // Chỉ thao tác "Số đêm" ở header mới có nghĩa đổi booking 1 đêm về
        // Day-use. Không áp dụng quy tắc này cho ô số đêm của từng phòng,
        // nơi legacy vẫn cho phép phòng cùng ngày không bật Day-use.
        const isHeaderDayUse = isHeaderDayUseTransition({
          nights: tab.nights,
          checkIn: tab.checkIn,
          checkOut: tab.checkOut,
        })
        synchronizeHeaderDayUseRooms(
          tab.rooms,
          isHeaderDayUse,
          room => isEditableAllocationRoom(room) && Number(room.bookingRoomStatus) === 0,
        )
        tab.rooms.forEach(r => {
          if (!isEditableAllocationRoom(r) || Number(r.bookingRoomStatus) !== 0) return
          r.checkOut = tab.checkOut
          r.nights = Math.max(0, Math.ceil((new Date(r.checkOut) - new Date(r.checkIn)) / 86400000))
          r.total = (r.price || 0) * (r.nights || 1)

          if (r.dailyRoomPrices) {
            Object.keys(r.dailyRoomPrices).forEach(dStr => {
              if (dStr >= tab.checkOut) {
                delete r.dailyRoomPrices[dStr]
              }
            })
          }
          if (r.services) {
            r.services = r.services.filter(s => {
              if (!s.service_date) return true
              return s.service_date < tab.checkOut
            })
          }
          applyRatesAfterStayDateChange(r)
        })
      }
    }
    await updateRoomAvailability()
  }
}

async function handleRowDateChange(row) {
  const ci = new Date(row.arrivalDate)
  const co = new Date(row.departureDate)
  if (!isNaN(ci) && !isNaN(co)) {
    const diff = Math.ceil((co - ci) / 86400000)
    row.nights = diff >= 0 ? diff : 0
    
    if (row.rateCode) {
      const price = getRateCodePrice(row.rateCode, row.roomClassCode, row.arrivalDate, row.roomClassId, resolveRoomFormName(row.roomClassId, row.shape))
      if (price !== null) {
        row.price = price
        row.basePrice = price
      }
    }

    ;(row.rooms || []).forEach(r => {
        if (sameRoomClass(r, row.roomClassId) && isEditableAllocationRoom(r)) {
          r.checkIn = row.arrivalDate
          r.checkOut = row.departureDate
          r.nights = row.nights
          r.total = (r.price || 0) * (r.nights || 1)
        }
      })
    syncAllocationToRooms(row)
    if (row.rateCode) {
      applyAllocationRateCodeDailyPrices(row)
    }

    try {
      const res = await checkAvailability({
        room_class_id: row.roomClassId,
        arrival_date: row.arrivalDate,
        departure_date: row.departureDate,
        exclude_booking_room_id: undefined
      })
      row.availableRooms = res.data?.av !== undefined ? Number(res.data.av) : 0
      if (!allowInputOverAV.value && !isWaitingBooking.value) {
        if (row.availableRooms <= 0 && (Number(row.quantity) || 0) > 0) {
          row.quantity = 0
          updateAllocatedRooms(row)
        } else if (row.availableRooms > 0 && (Number(row.quantity) || 0) > row.availableRooms) {
          row.quantity = row.availableRooms
          updateAllocatedRooms(row)
        }
      }
    } catch(e) {
      console.error(e)
    }
  }
}

async function handleRowDateChangeInline(room) {
  // Dòng 514: phòng noshow chỉ tính lại số đêm/tiền, không đụng phân bổ hay phòng trống.
  if (isNoshowRoom(room) && room.checkIn && room.checkOut) {
    if (room.checkOut < room.checkIn) room.checkOut = room.checkIn
    const nights = Math.round((new Date(room.checkOut) - new Date(room.checkIn)) / 86400000)
    room.nights = nights >= 0 ? nights : 0
    room.total = calculateRoomTotal(room)
    return
  }
  if (!isEditableAllocationRoom(room)) return
  if (room.checkIn && room.checkOut) {
    const ci = new Date(room.checkIn)
    const co = new Date(room.checkOut)
    if (!isNaN(ci) && !isNaN(co)) {
      if (room.hourly) {
        room.checkOut = room.checkIn
      } else if (co < ci) {
        const nextDay = new Date(ci)
        nextDay.setDate(ci.getDate() + 1)
        room.checkOut = nextDay.toISOString().split('T')[0]
      }
      
      const sysDate = systemDate.value || parseApiDate(systemDateNormalized.value) || parseApiDate(new Date())
      if (room.checkIn && sysDate && room.checkIn < sysDate && room.hourly) {
        room.hourly = false
      }
      
      // Nếu check-out khác check-in thì tắt hourly
      if (room.checkOut !== room.checkIn) {
        room.hourly = false
      }
      
      const diffTime = new Date(room.checkOut).getTime() - new Date(room.checkIn).getTime()
      const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24))
      room.nights = diffDays >= 0 ? diffDays : 0
      applyRatesAfterStayDateChange(room)
      room.total = calculateRoomTotal(room)

      // Đồng bộ ngược lại allocation của tab hiện tại để khi lưu sẽ update đúng
      const tab = activeTab.value
      if (tab && tab.roomAllocations) {
        const alloc = tab.roomAllocations.find(a => a.roomClassId === room.roomClassId)
        if (alloc) {
          alloc.arrivalDate = room.checkIn
          alloc.departureDate = room.checkOut
          alloc.nights = room.nights
        }
      }
      updateRoomAvailability()
    }
  }
}

async function handleRowNightsChangeInline(room) {
  if (!isEditableAllocationRoom(room)) return
  if (room.checkIn && Number(room.nights) >= 0) {
    const ci = new Date(room.checkIn)
    if (!isNaN(ci)) {
      const requestedNights = Number(room.nights)
      if (requestedNights === 0) {
        // 0 đêm = ngày đi bằng ngày đến. Không tự bật ở theo giờ: phòng
        // cùng ngày không bật day use thì không trừ AV và không có tiền.
        room.checkOut = room.checkIn
      } else {
        room.hourly = false
        const co = new Date(ci)
        co.setDate(ci.getDate() + requestedNights)
        room.checkOut = co.toISOString().split('T')[0]
      }
      applyRatesAfterStayDateChange(room)
      room.total = calculateRoomTotal(room)

      // Đồng bộ ngược lại allocation của tab hiện tại
      const tab = activeTab.value
      if (tab && tab.roomAllocations) {
        const alloc = tab.roomAllocations.find(a => a.roomClassId === room.roomClassId)
        if (alloc) {
          alloc.departureDate = room.checkOut
          alloc.nights = Number(room.nights)
        }
      }
      updateRoomAvailability()
    }
  }
}

function isHourlyDisabled(room) {
  if (!isEditing.value) return true
  if (!isEditableAllocationRoom(room)) return true
  const sysDate = systemDate.value || parseApiDate(systemDateNormalized.value) || parseApiDate(new Date())
  const roomCheckIn = room?.checkIn || activeTab.value?.checkIn
  if (roomCheckIn && sysDate && roomCheckIn < sysDate) return true
  if (activeTab.value?.checkIn && sysDate && activeTab.value.checkIn < sysDate) return true
  return false
}

async function handleHourlyToggle(room) {
  if (!isEditableAllocationRoom(room)) return
  if (isHourlyDisabled(room)) {
    room.hourly = false
    uiStore.showToast('Không thể bật ở theo giờ khi ngày đến nhỏ hơn ngày hệ thống.', 'warning')
    return
  }
  if (room.hourly) {
    room.checkOut = room.checkIn
    room.nights = 0
  } else {
    // Tắt ở theo giờ: giữ nguyên ngày đi đang chọn và mở lại ô ngày đi để
    // người dùng tự đổi. Ngày đến = ngày đi lúc này là phòng 0 đêm, không tiền.
    const diffDays = Math.round((new Date(room.checkOut).getTime() - new Date(room.checkIn).getTime()) / 86400000)
    room.nights = Number.isFinite(diffDays) && diffDays > 0 ? diffDays : 0
  }
  room.total = calculateRoomTotal(room)

  // Đồng bộ ngược lại allocation của tab hiện tại
  const tab = activeTab.value
  if (tab && tab.roomAllocations) {
    const alloc = tab.roomAllocations.find(a => a.roomClassId === room.roomClassId)
    if (alloc) {
      alloc.arrivalDate = room.checkIn
      alloc.departureDate = room.checkOut
      alloc.nights = room.nights
    }
  }
  updateRoomAvailability()
}



function getNormalizedCategory(rc, forms) {
  if (!rc || !rc.name) return ''
  let categoryName = rc.name
  if (forms && forms.length > 0) {
    forms.forEach(rf => {
      const regex = new RegExp('\\b' + rf.name + '\\b', 'gi')
      categoryName = categoryName.replace(regex, '')
    })
  }
  return categoryName.replace(/\s+/g, ' ').trim().toLowerCase()
}

function getAvailableFormsForRoom(room) {
  const currentClass = roomClasses.value.find(c => c.id === room.roomClassId)
  if (!currentClass) return []
  const category = getNormalizedCategory(currentClass, roomForms.value)
  const siblingClasses = roomClasses.value.filter(c => getNormalizedCategory(c, roomForms.value) === category)
  const formIds = siblingClasses.map(c => c.room_form_id).filter(id => id !== undefined && id !== null)
  return roomForms.value.filter(f => formIds.includes(f.id))
}

function getRoomFormId(room) {
  const currentClass = roomClasses.value.find(c => c.id === room.roomClassId)
  return currentClass ? currentClass.room_form_id : ''
}

function handleRoomFormChange(room, formId) {
  if (!isEditableAllocationRoom(room)) return
  const currentClass = roomClasses.value.find(c => c.id === room.roomClassId)
  if (!currentClass) return
  
  const category = getNormalizedCategory(currentClass, roomForms.value)
  const targetClass = roomClasses.value.find(c => {
    return getNormalizedCategory(c, roomForms.value) === category && c.room_form_id === Number(formId)
  })
  
  if (targetClass) {
    const oldClassId = room.roomClassId
    room.roomClassId = targetClass.id
    handleRoomClassChange(room, oldClassId)
  }
}

function handleRoomClassChange(room, oldClassId) {
  if (!isEditableAllocationRoom(room)) {
    if (oldClassId !== undefined && oldClassId !== null) {
      room.roomClassId = oldClassId
    }
    return
  }
  const newClass = roomClasses.value.find(c => c.id === Number(room.roomClassId))
  if (newClass) {
    room.type = newClass.name
    room.roomClassName = newClass.name
    room.roomClassCode = newClass.code
    room.shape = resolveRoomFormName(newClass.id, newClass.room_form_name || newClass.code)
    room.roomNumber = '' // reset số phòng cũ
    room._preserveAgreedRate = true
  }
  
  const tab = activeTab.value
  if (!tab || !tab.roomAllocations) return
  
  // 1. Tăng quantity ở allocation mới (hoặc tạo mới nếu chưa có)
  let newAlloc = tab.roomAllocations.find(a => a.roomClassId === Number(room.roomClassId))
  if (!newAlloc && newClass) {
    newAlloc = {
      roomClassId: newClass.id,
      roomClassCode: newClass.code,
      roomClassName: newClass.name,
      shape: resolveRoomFormName(newClass.id, newClass.room_form_name),
      arrivalDate: room.checkIn || tab.checkIn,
      departureDate: room.checkOut || tab.checkOut,
      quantity: 0,
      price: Number(room.price) || 0,
      rateCode: room.rateCode === 'Vui lòng chọn giá phòng' ? '' : (room.rateCode || ''),
      discount: 'Tăng/Giảm giá',
      discountType: 'down',
      discountValue: 0,
      discountUnit: 'percent',
      basePrice: Number(room.basePrice ?? room.price) || 0,
      upgradeClassId: null,
      adults: newClass.max_adults || 2,
      babies: 0,
      children: 0,
      breakfastIncluded: getDefaultBreakfastSetting(),
      rooms: []
    }
    tab.roomAllocations.push(newAlloc)
  }
  if (newAlloc) {
    newAlloc.quantity = (Number(newAlloc.quantity) || 0) + 1
  }
  
  // 2. Giảm quantity ở allocation cũ
  if (oldClassId !== undefined && oldClassId !== null) {
    const oldAlloc = tab.roomAllocations.find(a => a.roomClassId === Number(oldClassId))
    if (oldAlloc) {
      oldAlloc.quantity = Math.max(0, (Number(oldAlloc.quantity) || 0) - 1)
      if (oldAlloc.quantity === 0) {
        tab.roomAllocations = tab.roomAllocations.filter(a => a.roomClassId !== Number(oldClassId))
      }
    }
  }
}

async function handleNightsChange() {
  const ci = new Date(modalForm.value.checkIn)
  if (!isNaN(ci) && Number(modalForm.value.nights) >= 0) {
    const co = new Date(ci)
    co.setDate(ci.getDate() + Number(modalForm.value.nights))
    modalForm.value.checkOut = co.toISOString().split('T')[0]
    
    // Keep only the isolated add-room draft in sync with the modal dates.
    if (roomAddDraft.value) {
      roomAddDraft.value.forEach(alloc => {
        alloc.arrivalDate = modalForm.value.checkIn
        alloc.departureDate = modalForm.value.checkOut
        alloc.nights = Number(modalForm.value.nights)
      })
    }
    roomAddDraft.value.forEach(alloc => {
      ;(alloc.rooms || []).forEach(r => {
        r.checkIn = modalForm.value.checkIn
        r.checkOut = modalForm.value.checkOut
        r.nights = Number(modalForm.value.nights)
        r.total = (r.price || 0) * (r.nights || 1)

        if (r.dailyRoomPrices) {
          Object.keys(r.dailyRoomPrices).forEach(dStr => {
            if (dStr >= modalForm.value.checkOut) {
              delete r.dailyRoomPrices[dStr]
            }
          })
        }
        if (r.services) {
          r.services = r.services.filter(s => {
            if (!s.service_date) return true
            return s.service_date < modalForm.value.checkOut
          })
        }
        applyRateCodeDailyPricesToRoom(r)
      })
    })
    
    await updateRoomAvailability()
  }
}

function addShuttleRow() {
  modalForm.value.shuttleInfo.push({
    id: Date.now() + Math.random(),
    type: 'Đón',
    vehicle: '7 Seater car',
    code: '',
    date: modalForm.value.checkIn,
    time: '12:00',
    price: 0,
    location: '',
    note: ''
  })
}

function removeShuttleRow(index) {
  modalForm.value.shuttleInfo.splice(index, 1)
}

function copyConfirmDate() {
  if (modalForm.value.confirmDate) {
    navigator.clipboard.writeText(modalForm.value.confirmDate)
    uiStore.showToast('Đã sao chép ngày xác nhận!', 'info')
  }
}

async function handleSaveNewBooking() {
  if (isModalReadonly.value) return
  if (!modalForm.value.bookingName.trim()) { uiStore.showToast('Vui lòng nhập tên đăng ký!', 'warning'); return }
  if (!modalForm.value.checkIn || !modalForm.value.checkOut) { uiStore.showToast('Vui lòng chọn ngày đến và ngày đi!', 'warning'); return }
  if (!modalForm.value.registrationStatusId) { uiStore.showToast('Vui lòng chọn Tình trạng đăng ký!', 'warning'); return }
  if (!modalForm.value.companyId)        { uiStore.showToast('Vui lòng chọn Công ty!', 'warning'); return }
  if (!modalForm.value.marketId)         { uiStore.showToast('Vui lòng chọn Thị trường!', 'warning'); return }
  if (!modalForm.value.customerSourceId) { uiStore.showToast('Vui lòng chọn Nguồn khách!', 'warning'); return }

  const sysDateStr = systemDate.value || parseApiDate(new Date())
  const isCheckInChanged = isEditModal.value && activeTab.value && modalForm.value.checkIn !== activeTab.value.checkIn
  if (!isCheckedOutEdit.value && (!isEditModal.value || isCheckInChanged) && modalForm.value.checkIn < sysDateStr) {
    uiStore.showToast(`Ngày đến không được nhỏ hơn ngày hệ thống (${sysDateStr})!`, 'warning')
    return
  }

  const allocations = serializeRoomAddDraft()
  const totalAddQty = allocations.reduce((sum, a) => sum + (Number(a.quantity) || 0), 0)
  const hasRoomsToAddNow = totalAddQty > 0
  const isBookingInfoChanged = isBookingInfoDirty.value

  const pastAllocation = allocations
    .filter(allocation => Number(allocation.quantity) > 0)
    .flatMap(allocation => allocation.rooms || [])
    .find(room => room.arrivalDate && room.arrivalDate < sysDateStr)
  if (pastAllocation) {
    uiStore.showToast('Ngày đến của phòng nhỏ hơn ngày hệ thống, vui lòng kiểm tra lại thông tin.', 'warning')
    return
  }

  if (hasRoomsToAddNow) {
    const dupError = validateRoomsDuplication(roomAddDraftRooms())
    if (dupError) {
      uiStore.showToast(dupError, 'error')
      return
    }
  }

  if (isEditModal.value && modalForm.value.dbId) {
    if (!hasRoomsToAddNow && !isBookingInfoChanged) {
      uiStore.showToast('Không có thay đổi nào để lưu!', 'info')
      return
    }
    if (modalSubTab.value === 'rooms' && !hasRoomsToAddNow && !isBookingInfoChanged) {
      uiStore.showToast('Vui lòng chọn số lượng phòng cần thêm!', 'warning')
      return
    }
  }

  let confirmTitle = 'Xác nhận tạo mới đăng ký'
  let confirmMessage = `Bạn có chắc chắn muốn tạo đơn đặt phòng mới ${modalForm.value.bookingName} với ${modalForm.value.nights} đêm?`
  let confirmText = 'Tạo mới'

  if (isEditModal.value) {
    if (hasRoomsToAddNow && isBookingInfoChanged) {
      confirmTitle = 'Xác nhận cập nhật thông tin & thêm phòng'
      confirmMessage = `Bạn có chắc chắn muốn cập nhật thông tin đăng ký ${modalForm.value.bookingCode} và thêm ${totalAddQty} phòng mới?`
      confirmText = 'Lưu tất cả'
    } else if (hasRoomsToAddNow) {
      confirmTitle = 'Xác nhận thêm phòng mới'
      confirmMessage = `Bạn có chắc chắn muốn thêm ${totalAddQty} phòng mới vào đơn đặt phòng ${modalForm.value.bookingCode}?`
      confirmText = 'Thêm phòng'
    } else {
      confirmTitle = 'Xác nhận cập nhật đăng ký'
      confirmMessage = `Bạn có chắc chắn muốn cập nhật đơn đặt phòng ${modalForm.value.bookingCode} với ${modalForm.value.nights} đêm?`
      confirmText = 'Cập nhật'
    }
    // Dòng 540 (note 26/11): chuyển sang tình trạng không giữ phòng thì số phòng đã gán sẽ bị xóa
    const savedTab = tabs.value.find(t => t.dbId === modalForm.value.dbId)
    const clearedRoomNumbers = roomNumbersClearedByStatusChange(
      registrationStatuses.value,
      savedTab?.registrationStatusId,
      modalForm.value.registrationStatusId,
      savedTab?.rooms,
    )
    if (clearedRoomNumbers.length > 0) {
      const clearRoomNote = `Tình trạng đăng ký mới không giữ phòng nên hệ thống sẽ xóa số phòng đã gán: ${clearedRoomNumbers.join(', ')}.`
      confirmMessage = `${confirmMessage} ${clearRoomNote}`
    }
  }

  const confirmed = await uiStore.confirm({
    title: confirmTitle,
    message: confirmMessage,
    confirmText: confirmText,
    cancelText: 'Hủy'
  })
  if (!confirmed) return

  isSavingModal.value = true
  try {
    const payload = {
      booking_name:           modalForm.value.bookingName,
      color:                  (isColorChanged.value || modalForm.value.color !== '#000000') ? modalForm.value.color : null,
      arrival_date:           modalForm.value.checkIn,
      departure_date:         modalForm.value.checkOut,
      num_of_days:            modalForm.value.nights,
      is_day_use:             (modalForm.value.checkIn === modalForm.value.checkOut) ? 1 : 0,
      registration_status_id: modalForm.value.registrationStatusId || null,
      confirm_date:           modalForm.value.confirmDate || null,
      expired_date:           modalForm.value.expiredDate || null,
      company_id:             modalForm.value.companyId || null,
      market_id:              modalForm.value.marketId || null,
      customer_source_id:     modalForm.value.customerSourceId || null,
      booker_id:              modalForm.value.bookerId || null,
      contact_name:           modalForm.value.contactName || null,
      contact_email:          modalForm.value.contactEmail || null,
      contact_phone:          modalForm.value.contactPhone || null,
      payment_method_id:      modalForm.value.paymentMethodId || null,
      payment_value:          modalForm.value.paymentValue || 0,
      external_booking_code:  modalForm.value.externalBookingCode || null,
      sales_person:           modalForm.value.salesPerson || null,
      is_git:                 modalForm.value.isGit ? 1 : 0,
      is_master_room_rate:    modalForm.value.isMasterRoomRate ? 1 : 0,
      service_package_id:     modalForm.value.servicePackageId || null,
      has_vat:                modalForm.value.hasVat ? 1 : 0,
      note:                   modalForm.value.note || null,
      special_requests:       modalForm.value.specialRequests || null,
      shuttle_info:           modalForm.value.shuttleInfo || [],
      deposit_details:        modalForm.value.deposits || [],
      module:                 currentBookingModule.value,
      created_module:         currentBookingModule.value,
    }
    if (!allowInputOverAV.value && !isWaitingBooking.value) {
      const overAlloc = (roomAddDraft.value || []).find(r => {
        const qty = Number(r.quantity) || 0
        const av = Number(r.availableRooms) || 0
        return qty > 0 && (av <= 0 || qty > av)
      })
      if (overAlloc) {
        uiStore.showToast(`Loại phòng ${overAlloc.roomClassName || overAlloc.roomClassCode} không đủ phòng trống (Trống: ${overAlloc.availableRooms})!`, 'error')
        isSavingModal.value = false
        return
      }
    }

    if (isEditModal.value && modalForm.value.dbId) {
      if (hasRoomsToAddNow && isBookingInfoChanged) {
        const res = await updateBookingWithOverConfirm(modalForm.value.dbId, payload)
        const updated = res.data?.data || res.data
        await addBookingRooms(modalForm.value.dbId, {
          intent: 'add_only',
          room_allocations: allocations,
        })
        await loadBookings()
        const idx = tabs.value.findIndex(t => t.dbId === modalForm.value.dbId)
        if (idx !== -1) { activeTabId.value = tabs.value[idx].id }
        notifyRoomUpdates(modalForm.value.dbId)
        resetRoomAddDraft(modalForm.value.checkIn, modalForm.value.checkOut)
        uiStore.showToast(`Cập nhật đăng ký ${updated.booking_code || modalForm.value.bookingCode} và thêm ${totalAddQty} phòng thành công!`, 'success')
      } else if (hasRoomsToAddNow) {
        await addBookingRooms(modalForm.value.dbId, {
          intent: 'add_only',
          room_allocations: allocations,
        })
        await loadBookings()
        const idx = tabs.value.findIndex(t => t.dbId === modalForm.value.dbId)
        if (idx !== -1) { activeTabId.value = tabs.value[idx].id }
        notifyRoomUpdates(modalForm.value.dbId)
        resetRoomAddDraft(modalForm.value.checkIn, modalForm.value.checkOut)
        uiStore.showToast(`Thêm ${totalAddQty} phòng mới vào đăng ký thành công!`, 'success')
      } else {
        const res = await updateBookingWithOverConfirm(modalForm.value.dbId, payload)
        const updated = res.data?.data || res.data
        await loadBookings()
        const idx = tabs.value.findIndex(t => t.dbId === modalForm.value.dbId)
        if (idx !== -1) { activeTabId.value = tabs.value[idx].id }
        notifyRoomUpdates(modalForm.value.dbId)
        uiStore.showToast(`Cập nhật đăng ký ${updated.booking_code} thành công!`, 'success')
      }
    } else {
      payload.room_allocations = serializeRoomAddDraft()
      const res = await createBooking(payload)
      const created = res.data?.data || res.data
      await loadBookings()
      notifyRoomUpdates(created.id)
      await openBookingModalByCode(created.booking_code || created.id)
      uiStore.showToast(`Tạo đăng ký ${created.booking_code} thành công!`, 'success')
    }
    closeModal()
  } catch (err) {
    // Dòng 446: chọn "Không" ở cảnh báo over -> đưa tình trạng đăng ký về giá trị đang lưu.
    if (err.overCancelled) {
      const savedTab = tabs.value.find(t => t.dbId === modalForm.value.dbId)
      if (savedTab) modalForm.value.registrationStatusId = savedTab.registrationStatusId
    }
    const errors = err.response?.data?.errors
    const msg = errors ? Object.values(errors)[0]?.[0] : (err.response?.data?.message || 'Đã xảy ra lỗi!')
    uiStore.showToast(msg, err.overCancelled ? 'info' : 'error')
  } finally {
    isSavingModal.value = false
  }
}

// Dòng 446: đổi tình trạng đăng ký gây over phòng -> hỏi xác nhận rồi lưu lại với force_over.
function updateBookingWithOverConfirm(bookingId, payload) {
  return saveWithOverConfirm(
    extra => updateBooking(bookingId, { ...payload, ...extra }),
    message => uiStore.confirm({ title: 'Cảnh báo Over phòng', message, confirmText: 'Có', cancelText: 'Không' }),
  )
}

async function handleGuestInfoSaved() {
  await loadBookings()
  notifyRoomUpdates(activeTab.value?.dbId)
}

function areRoomPeriodsOverlapping(r1, r2) {
  if (!r1.checkIn || !r1.checkOut || !r2.checkIn || !r2.checkOut) return false

  const d1In = parseDateVi(r1.checkIn)
  const d1Out = parseDateVi(r1.checkOut)
  const d2In = parseDateVi(r2.checkIn)
  const d2Out = parseDateVi(r2.checkOut)

  return roomPeriodsOverlap(
    {
      arrivalDate: d1In,
      departureDate: d1Out,
      isDayUse: d1In === d1Out || !!r1.hourly,
      arrivalTime: r1.arrivalTime,
      departureTime: r1.hoursOut,
    },
    {
      arrivalDate: d2In,
      departureDate: d2Out,
      isDayUse: d2In === d2Out || !!r2.hourly,
      arrivalTime: r2.arrivalTime,
      departureTime: r2.hoursOut,
    },
  )
}

function parseDateVi(dateStr) {
  if (!dateStr) return ''
  const parts = dateStr.split('/')
  if (parts.length === 3) return `${parts[2]}-${parts[1]}-${parts[0]}`
  return dateStr
}

function formatDateVi(dateStr) {
  if (!dateStr) return ''
  const str = String(dateStr).split('T')[0].split(' ')[0].trim()
  const parts = str.split(/[-\/]/)
  if (parts.length === 3) {
    if (parts[0].length === 4) {
      return `${parts[2].padStart(2, '0')}/${parts[1].padStart(2, '0')}/${parts[0]}`
    } else if (parts[2].length === 4) {
      return `${parts[0].padStart(2, '0')}/${parts[1].padStart(2, '0')}/${parts[2]}`
    } else if (parts[2].length === 2) {
      const yy = parseInt(parts[2], 10)
      const fullYear = yy >= 50 ? 1900 + yy : 2000 + yy
      return `${parts[0].padStart(2, '0')}/${parts[1].padStart(2, '0')}/${fullYear}`
    }
  }
  const d = new Date(str)
  if (isNaN(d.getTime())) return str
  return `${String(d.getDate()).padStart(2, '0')}/${String(d.getMonth() + 1).padStart(2, '0')}/${d.getFullYear()}`
}

const vacantRoomsMap = ref({})
const vacantRoomsLoader = createVacantRoomsLoader(vacantRoomsMap, async (params) => {
  const res = await fetchVacantRooms(params)
  return res.data?.data || res.data || []
})

// Gộp các sự kiện cập nhật dồn dập thành một lần tải lại.
let vacantRoomsRefreshTimer = null
// Dòng 543: booking bị thay đổi ở màn/máy khác (vd Sang ngày noshow, late check-in) -> tải lại booking đang mở.
// Gom các sự kiện liên tiếp của cùng thao tác (mỗi bảng con đều phát sự kiện) rồi tải lại một lần.
const reservationEchoIds = new Set()
let reservationEchoTimer = null
function handleReservationUpdatedEcho(event) {
  invalidateVacantRooms()
  if (event?.reservationId) reservationEchoIds.add(String(event.reservationId))
  clearTimeout(reservationEchoTimer)
  reservationEchoTimer = setTimeout(() => {
    const ids = [...reservationEchoIds]
    reservationEchoIds.clear()
    ids.forEach(id => { refreshMatchingBooking(id).catch(console.error) })
  }, 400)
}

function invalidateVacantRooms() {
  clearTimeout(vacantRoomsRefreshTimer)
  vacantRoomsRefreshTimer = setTimeout(() => vacantRoomsLoader.refresh(), 300)
}

function getVacantRoomsKey(room) {
  return vacantRoomsKey({
    roomClassId: room.roomClassId,
    checkIn: parseDateVi(room.checkIn),
    checkOut: parseDateVi(room.checkOut),
    arrivalTime: room.arrivalTime,
    departureTime: room.hoursOut,
    bookingRoomId: room.bookingRoomId,
  })
}

async function loadVacantRoomsForRoom(room) {
  const roomClassId = room.roomClassId
  const ci = parseDateVi(room.checkIn)
  const co = parseDateVi(room.checkOut)
  if (!roomClassId || !ci || !co) return

  // Dòng 400: luôn tải lại khi mở danh sách để không hiện số phòng vừa được
  // BK khác gán; danh sách cũ vẫn hiển thị trong lúc chờ.
  try {
    await vacantRoomsLoader.load(getVacantRoomsKey(room), {
      room_class_id: roomClassId,
      arrival_date: ci,
      departure_date: co,
      arrival_time: room.arrivalTime || undefined,
      departure_time: room.hoursOut || undefined,
      exclude_booking_room_id: room.bookingRoomId || undefined
    })
  } catch (err) {
    console.error('Không thể tải danh sách phòng trống:', err)
  }
}

function getVacantRoomsList(room) {
  const list = vacantRoomsMap.value[getVacantRoomsKey(room)] || []
  
  const parentObj = (isModalOpen.value && modalForm.value) ? modalForm.value : activeTab.value
  const assignedRoomNumbers = (parentObj?.rooms || [])
    .filter(r => r.id !== room.id && r.roomNumber && areRoomPeriodsOverlapping(r, room))
    .map(r => r.roomNumber)

  return list.filter(r => r.room_number !== room.roomNumber && !assignedRoomNumbers.includes(r.room_number))
}

function validateRoomsDuplication(rooms) {
  if (!rooms) return null
  const roomsWithNumber = rooms
    .filter(isRoomAllocationCandidate)
    .filter(r => r.roomNumber && String(r.roomNumber).trim() !== '')
  for (let i = 0; i < roomsWithNumber.length; i++) {
    for (let j = i + 1; j < roomsWithNumber.length; j++) {
      const r1 = roomsWithNumber[i]
      const r2 = roomsWithNumber[j]
      if (r1.roomNumber === r2.roomNumber) {
        if (areRoomPeriodsOverlapping(r1, r2)) {
          return `Số phòng ${r1.roomNumber} bị trùng lặp trong giai đoạn ở trùng nhau (${formatDateVi(r1.checkIn)} - ${formatDateVi(r1.checkOut)} và ${formatDateVi(r2.checkIn)} - ${formatDateVi(r2.checkOut)})!`
        }
      }
    }
  }
  return null
}

// Định dạng dấu phẩy ngăn cách hàng nghìn ngay khi gõ, giữ vị trí con trỏ
// theo số chữ số đứng trước nó.
function formatCurrencyLive(e) {
  const el = e?.target
  if (!el) return
  const caret = el.selectionStart ?? el.value.length
  const digitsBefore = el.value.slice(0, caret).replace(/[^\d]/g, '').length
  // Ô đang trống (người dùng xoá hết) thì để trống, không tự hiện "0".
  if (!/\d/.test(el.value)) return
  const formatted = formatCurrencyInput(cleanCurrencyValue(el.value))
  if (formatted === el.value) return
  el.value = formatted
  let pos = 0
  let seen = 0
  while (pos < formatted.length && seen < digitsBefore) {
    if (/\d/.test(formatted[pos])) seen++
    pos++
  }
  try { el.setSelectionRange(pos, pos) } catch (err) { /* input không hỗ trợ selection */ }
}

function formatCurrencyInput(val) {
  if (val === null || val === undefined || val === '') return '';
  let str = String(val).replace(/[^\d.-]/g, '');
  if (!str) return '';
  
  let parts = str.split('.');
  if (parts.length > 2) parts = [parts[0], parts.slice(1).join('')];
  parts[0] = Number(parts[0]).toLocaleString('en-US');
  
  if (parts.length > 1) {
    const decimalPart = parts[1];
    if (decimalPart === '' || /^0+$/.test(decimalPart)) {
      return parts[0];
    }
    return parts.join('.');
  }
  return parts[0];
}

function cleanCurrencyValue(val) {
  if (val === null || val === undefined || val === '') return 0;
  const cleanStr = String(val).replace(/,/g, '');
  return Number(cleanStr) || 0;
}

function handleRowSelectAll(event) {
  selectedRows.value = event.target.checked ? activeTab.value.rooms.map(r => r.id) : []
}

function handleRowSelect(roomId) {
  if (selectedRows.value.includes(roomId)) selectedRows.value = selectedRows.value.filter(id => id !== roomId)
  else selectedRows.value.push(roomId)
}

function handleSelectAllInGroup(rooms, checked) {
  const ids = rooms.map(r => r.id)
  if (checked) {
    ids.forEach(id => {
      if (!selectedRows.value.includes(id)) {
        selectedRows.value.push(id)
      }
    })
  } else {
    selectedRows.value = selectedRows.value.filter(id => !ids.includes(id))
  }
}

function restoreTabFromBackup(tab) {
  if (!tab?._backup) return false
  const restored = JSON.parse(JSON.stringify(tab._backup))
  delete restored._backup
  Object.assign(tab, restored)
  delete tab._backup
  return true
}

function validateRoomDatesAgainstBooking(tab) {
  if (!tab) return null
  const bookingArrival = parseApiDate(tab.checkIn)
  const bookingDeparture = parseApiDate(tab.checkOut)
  if (!bookingArrival || !bookingDeparture || bookingArrival > bookingDeparture) {
    return 'Ngày đến/ngày đi của đăng ký không hợp lệ.'
  }

  const invalidRoom = (tab.rooms || []).filter(isEditableAllocationRoom).find(room => {
    const roomArrival = parseApiDate(room.checkIn)
    const roomDeparture = parseApiDate(room.checkOut)
    return !roomArrival || !roomDeparture || roomArrival < bookingArrival || roomDeparture > bookingDeparture || roomArrival > roomDeparture
  })

  return invalidRoom
    ? `Ngày của phòng phải nằm trong giai đoạn của đăng ký (${formatDateVi(bookingArrival)} đến ${formatDateVi(bookingDeparture)}).`
    : null
}


async function exportRegistrationRoomsExcel() {
  const tab = activeTab.value
  if (!tab) {
    uiStore.showToast('Vui lòng chọn đăng ký để xuất Excel!', 'warning')
    return
  }

  const rooms = tab.rooms || []
  if (rooms.length === 0) {
    uiStore.showToast('Không có danh sách phòng để xuất Excel!', 'warning')
    return
  }

  const bookingCode = tab.bookingCode || 'Dang_Ky'
  const todayStr = new Date().toISOString().slice(0, 10).split('-').reverse().join('-')
  const fileName = `Dang_Ky_${bookingCode}_${todayStr}.xlsx`

  uiStore.showToast('Đang tạo và tải xuống tệp Excel (.xlsx)...', 'info')

  const payload = {
    bookingCode: tab.bookingCode || '',
    bookingName: tab.bookingName || '',
    statusLabel: tab.statusLabel || '',
    checkIn: formatDateVi(tab.checkIn) || '',
    checkOut: formatDateVi(tab.checkOut) || '',
    nights: tab.nights ?? 0,
    contactName: tab.contactName || '',
    contactPhone: tab.contactPhone || '',
    company: tab.company || '',
    customerSource: tab.customerSource || '',
    market: tab.market || '',
    deposit: Number(tab.deposit) || 0,
    note: tab.note || '',
    rooms: rooms.map(r => {
      const ebQty = getRoomExtraBedQty(r)
      const rateCodeDisplay = (r.rateCode && r.rateCode !== 'Vui lòng chọn giá phòng') ? r.rateCode : '—'
      const discountDisplay = r.discountValue ? getDiscountLabel(r) : '—'
      const specialReqDisplay = getRoomSpecialRequestsText(r) !== 'Yêu Cầu Đặc Biệt' && getRoomSpecialRequestsText(r) !== 'Yêu cầu đặc biệt' ? getRoomSpecialRequestsText(r) : '—'
      const statusObj = getStatusOrderAndName(r.bookingRoomStatus)
      const statusName = statusObj?.name || 'Đăng ký'
      const childBfDisplay = r.children > 0
        ? ((r.services && r.services.filter(s => s.service_code === 'BD').length > 0) ? `Có (${r.children} trẻ)` : `${r.children} trẻ`)
        : '—'

      return {
        status: statusName,
        type: r.type || '—',
        shape: r.shape || '—',
        roomNumber: r.roomNumber || '-',
        checkIn: formatDateVi(r.checkIn) || '—',
        checkOut: formatDateVi(r.checkOut) || '—',
        nights: Number(r.nights) || 0,
        price: Number(r.price) || 0,
        rateCode: rateCodeDisplay,
        adjustment: discountDisplay,
        guestName: r.guestName || '—',
        adults: Number(r.adults) || 0,
        babies: Number(r.babies) || 0,
        children: Number(r.children) || 0,
        childBreakfast: childBfDisplay,
        breakfast: !!r.breakfast,
        extraBedQty: ebQty,
        extraBedPrice: Number(r.extraBedPrice) || 0,
        hourly: !!r.hourly,
        specialRequests: specialReqDisplay,
        arrivalTime: r.arrivalTime || standardCheckInTime.value,
        hoursOut: r.checkoutTime || r.hoursOut || standardCheckOutTime.value,
        isPreassigned: !!r.isPreassigned,
        initialRoomClass: r.initialRoomClass || r.shape || '—',
        transferredFrom: r.transferredFrom || '—',
        roomStatus: r.roomStatus || 'Sạch',
        allotmentCode: r.allotmentCode || '—',
        roomCode: r.roomCode || (r.bookingRoomId ? String(r.bookingRoomId) : '—'),
        total: Number(r.total) || 0,
      }
    })
  }

  try {
    const res = await http.post('/bookings/export-registration-xlsx', payload, {
      responseType: 'blob'
    })
    const blob = new Blob([res.data], {
      type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
    })
    const url = window.URL.createObjectURL(blob)
    const a = document.createElement('a')
    a.href = url
    a.download = fileName
    document.body.appendChild(a)
    a.click()
    document.body.removeChild(a)
    window.URL.revokeObjectURL(url)
    uiStore.showToast('Xuất tệp Excel (.xlsx) thành công!', 'success')
  } catch (err) {
    console.error('Lỗi xuất Excel đăng ký:', err)
    uiStore.showToast('Có lỗi xảy ra khi xuất tệp Excel (.xlsx)!', 'error')
  }
}

// Phân quyền màn hình 08/12: thao tác trên màn đăng ký -> quyền chức năng fo.booking.<chức năng>.
const BOOKING_ACTION_FEATURES = {
  'Sửa': 'edit_booking',
  'Lưu': 'edit_booking',
  'Cập nhật': 'edit_booking',
  'Nhân bản': 'copy_booking',
  'Khôi phục BK': 'restore_booking',
  'Xóa': 'delete_booking',
  'Thông báo': 'notice',
  'Hóa đơn': 'open_bill',
  'Tự động gán phòng': 'assign_room',
  'Gỡ số phòng': 'assign_room',
  'Nâng hạng phòng': 'upgrade_room',
  'Khôi phục phòng hủy': 'restore_booking',
  'Khôi phục phòng noshow': 'noshow_charge',
  'Charge noshow': 'noshow_charge',
  'Dịch vụ bổ sung': 'extra_service',
  'Xóa dịch vụ bổ sung': 'extra_service',
  'Hủy phòng': 'cancel_room',
  'Khóa chuyển phòng': 'lock_move',
  'Mở chuyển phòng': 'lock_move',
  'Xuất Excel': 'export_excel',
}

async function triggerAction(actionName) {
  // Phân quyền màn hình 08/12: thao tác không được cấp quyền chức năng thì không thực hiện.
  const featureKey = BOOKING_ACTION_FEATURES[actionName]
  if (featureKey && !authStore.hasPermission(`fo.booking.${featureKey}`)) {
    uiStore.showToast(lockMessage(`fo.booking.${featureKey}`), 'warning')
    return
  }
  if (actionName === 'Sửa') {
    if (isInlineEditLocked.value) {
      uiStore.showToast('Booking đang ở hoặc có phòng đã ở/đã trả/chuyển/hủy, không được phép chỉnh sửa.', 'warning')
      return
    }
    loadDropdowns().catch(console.error)
    // Dòng 537: bấm Sửa thì đóng chi tiết từng đêm của các phòng.
    expandedRooms.value = []
    isEditing.value = true
    const tab = activeTab.value
    if (tab) {
      tab._backup = JSON.parse(JSON.stringify(tab))
      if (tab.rooms) {
        tab.rooms.forEach(r => {
          if (r.checkIn) {
            let ci = String(r.checkIn).trim();
            if (ci.includes('/')) ci = parseDateVi(ci);
            r.checkIn = parseApiDate(ci);
          }
          if (r.checkOut) {
            let co = String(r.checkOut).trim();
            if (co.includes('/')) co = parseDateVi(co);
            r.checkOut = parseApiDate(co);
          }
        })
      }
    }
    uiStore.showToast('Bạn có thể trực tiếp chỉnh sửa tên khách hàng hoặc mã giá phòng!', 'info')
  } else if (actionName === 'Quay lại') {
    isEditing.value = false
    const tab = activeTab.value
    restoreTabFromBackup(tab)
  } else if (actionName === 'Lưu') {
    const tab = activeTab.value
    if (tab) {
      const dupError = validateRoomsDuplication(tab.rooms)
      if (dupError) {
        uiStore.showToast(dupError, 'error')
        return
      }
    }
    const dateError = validateRoomDatesAgainstBooking(tab)
    if (dateError) {
      uiStore.showToast(dateError, 'error')
      return
    }
    // Dòng 540 (note 26/11): chuyển sang tình trạng không giữ phòng thì số phòng đã gán sẽ bị xóa
    const clearedRoomNumbers = roomNumbersClearedByStatusChange(
      registrationStatuses.value,
      tab?._backup?.registrationStatusId,
      tab?.registrationStatusId,
      tab?._backup?.rooms || tab?.rooms,
    )
    const saveConfirmMessage = `Bạn có chắc chắn muốn lưu các thông tin thay đổi cho đăng ký "${tab?.bookingName || ''}"?`
    const clearRoomNote = clearedRoomNumbers.length > 0
      ? `Tình trạng đăng ký mới không giữ phòng nên hệ thống sẽ xóa số phòng đã gán: ${clearedRoomNumbers.join(', ')}.`
      : ''
    uiStore.confirm({
      title: 'Xác nhận lưu đăng ký',
      message: clearRoomNote ? `${saveConfirmMessage} ${clearRoomNote}` : saveConfirmMessage,
      confirmText: 'Lưu',
      cancelText: 'Hủy'
    }).then(async (confirmed) => {
      if (!confirmed) return
      const backup = tab?._backup
      isEditing.value = false
      if (tab && tab.dbId) {
        try {
          const anyHourly = (tab.rooms || []).some(r => !!r.hourly && (r.checkIn === r.checkOut))
          const isDayUse = (tab.checkIn === tab.checkOut) && (anyHourly || (tab.rooms || []).length === 0)
          const payload = {
            booking_name:           tab.bookingName,
            arrival_date:           tab.checkIn,
            departure_date:         tab.checkOut,
            num_of_days:            tab.nights,
            is_day_use:             isDayUse ? 1 : 0,
            registration_status_id: tab.registrationStatusId,
            confirm_date:           tab.confirmDate || null,
            company_id:             tab.companyId || null,
            market_id:              tab.marketId || null,
            customer_source_id:     tab.customerSourceId || null,
            booker_id:              tab.bookerId || null,
            contact_name:           tab.contactName || null,
            contact_email:          tab.contactEmail || null,
            contact_phone:          tab.contactPhone || null,
            payment_method_id:      tab.paymentMethodId || null,
            payment_value:          tab.paymentValue || 0,
            external_booking_code:  tab.externalBookingCode || null,
            sales_person:           tab.salesPerson || null,
            is_git:                 tab.isGit ? 1 : 0,
            is_master_room_rate:    tab.isMasterRoomRate ? 1 : 0,
            has_vat:                tab.hasVat ? 1 : 0,
            note:                   tab.note || null,
            special_requests:       tab.specialRequests || null,
            shuttle_info:           tab.shuttleInfo || [],
            room_allocations:       syncRoomsToAllocations(tab),
            // Dòng 514: phòng noshow vẫn được lưu thông tin (ngày đến/đi, số phòng, giá...).
            noshow_rooms:           buildNoshowRoomEdits(tab.rooms),
          }
          const res = await updateBookingWithOverConfirm(tab.dbId, payload)
          await loadBookings()
          notifyRoomUpdates()
          if (tab) delete tab._backup
          uiStore.showToast('Lưu thông tin đăng ký thành công!', 'success')
        } catch (err) {
          console.error(err)
          if (tab && backup) tab._backup = backup
          restoreTabFromBackup(tab)
          const errMsg = err.response?.data?.message || 'Không thể lưu thông tin đăng ký!'
          uiStore.showToast(errMsg, 'error')
        }
      } else {
        uiStore.showToast('Lưu thông tin đăng ký thành công!', 'success')
      }
    })
  } else if (actionName === 'Cập nhật') {
    const tab = activeTab.value
    if (!tab || !selectedRows.value || selectedRows.value.length === 0) {
      uiStore.showToast('Vui lòng chọn phòng để cập nhật.', 'warning')
      return
    }
    const selectedRooms = tab.rooms.filter(r => selectedRows.value.includes(r.id))
    if (selectedRooms.length === 0) {
      uiStore.showToast('Vui lòng chọn phòng để cập nhật.', 'warning')
      return
    }
    const validRooms = selectedRooms.filter(r => r.status !== 2 && r.status !== 3 && r.status !== 'Checked Out' && r.status !== 'Cancelled')
    if (validRooms.length === 0) {
      uiStore.showToast('Chỉ cho phép cập nhật nhanh các phòng ở trạng thái Đăng ký hoặc Đang ở!', 'warning')
      return
    }
    isQuickUpdateModalOpen.value = true
  } else if (actionName === 'Thông tin đăng ký') {
    openEditModal()
  } else if (actionName === 'Thông báo') {
    if (!activeTab.value?.dbId) {
      uiStore.showToast('Vui lòng lưu đăng ký trước khi tạo thông báo.', 'warning')
      return
    }
    isBookingNotificationsModalOpen.value = true
  } else if (actionName === 'Thông tin khách hàng') {
    openGuestInfoModal()
  } else if (actionName === 'Hóa đơn' || actionName === 'Hoá đơn') {
    const tab = activeTab.value
    if (!tab?.dbId) {
      uiStore.showToast('Vui lòng lưu đăng ký trước khi mở hóa đơn.', 'warning')
      return
    }
    const isOldBooking = Number(tab.status) === 2 || (
      Array.isArray(tab.rooms) && tab.rooms.length > 0 && tab.rooms.every(r => Number(r.bookingRoomStatus ?? r.status) === 2)
    )
    const isSaleInvoiceView = currentBookingModule.value === 'SALE'
    router.push({
      path: isSaleInvoiceView ? '/reservation' : frontdeskModulePath(route.path),
      query: {
        tab: 'checkout',
        bookingCode: tab.id || tab.bookingCode,
        ...(isSaleInvoiceView ? { module: 'sale', readOnly: 'true' } : {}),
        ...(isOldBooking ? { register: 'old' } : {})
      }
    })
  } else if (actionName === 'Nhân bản') {
    openCopyModal()
  } else if (actionName === 'GIAO PHÒNG') {
    if (currentBookingModule.value === 'SALE') {
      uiStore.showToast('Module Sale không cho phép giao phòng (check in). Vui lòng thực hiện tại module Lễ tân.', 'warning')
      return
    }
    if (isCheckInDisabled.value) {
      uiStore.showToast('Tất cả phòng được chọn đã được giao phòng!', 'warning')
      return
    }
    const tab = activeTab.value
    if (!tab || !tab.dbId) {
      uiStore.showToast('Vui lòng lưu thông tin đăng ký trước khi giao phòng!', 'warning')
      return
    }
    if (!tab.rooms || tab.rooms.length === 0) {
      uiStore.showToast('Không có phòng nào để giao!', 'info')
      return
    }

    const selected = tab.rooms.filter(r => selectedRows.value.includes(r.id))
    if (selected.length === 0) {
      uiStore.showToast('Vui lòng tích chọn phòng cần giao phòng!', 'warning')
      return
    }
    const targetList = selected

    if (targetList.some(r => !r.roomNumber)) {
      uiStore.showToast('Có phòng chưa được gán số phòng. Vui lòng gán số phòng trước khi giao phòng!', 'warning')
      return
    }

    uiStore.confirm({
      title: 'Xác nhận giao phòng',
      message: `Bạn có chắc chắn muốn giao phòng cho ${targetList.length} phòng đã chọn?`,
      confirmText: 'Đồng ý', cancelText: 'Hủy'
    }).then(async (confirmed) => {
      if (confirmed) {
        uiStore.showToast('Đang tiến hành giao phòng cho khách...', 'info')
        let successCount = 0
        let failCount = 0
        const failMap = new Map()

        try {
          for (const r of targetList) {
            if (!r.bookingRoomId) continue
            try {
              const res = await checkInRoomWithConfirmations(tab.dbId, r.bookingRoomId, {
                roomNumber: r.roomNumber || r.roomCode,
                confirm: options => uiStore.confirm(options),
              })
              if (res?.data?.success && !res.data.needs_confirmation) {
                successCount++
                r.roomStatus = 'Bẩn'
              } else if (!res) {
                continue
              } else {
                failCount++
                let rawMsg = res.data?.message || 'Không thể thực hiện nhận phòng.'
                rawMsg = rawMsg.replace(/thông số hệ thống\s*\[?[^\]:]+\]?\s*=?\s*\d*/gi, '').trim()
                const roomNum = r.roomNumber || r.roomCode || '---'
                let cleanReason = rawMsg.replace(new RegExp(`^Phòng\\s+${roomNum}\\s*[:,-]?\\s*`, 'i'), '').trim()
                if (!cleanReason) cleanReason = rawMsg
                if (!failMap.has(cleanReason)) {
                  failMap.set(cleanReason, new Set())
                }
                failMap.get(cleanReason).add(roomNum)
              }
            } catch (err) {
              console.error(err)
              failCount++
              let rawMsg = err.response?.data?.message || 'Không thể thực hiện nhận phòng.'
              rawMsg = rawMsg.replace(/thông số hệ thống\s*\[?[^\]:]+\]?\s*=?\s*\d*/gi, '').trim()
              const roomNum = r.roomNumber || r.roomCode || '---'
              let cleanReason = rawMsg.replace(new RegExp(`^Phòng\\s+${roomNum}\\s*[:,-]?\\s*`, 'i'), '').trim()
              if (!cleanReason) cleanReason = rawMsg
              if (!failMap.has(cleanReason)) {
                failMap.set(cleanReason, new Set())
              }
              failMap.get(cleanReason).add(roomNum)
            }
          }

          await loadBookings()
          notifyRoomUpdates(tab.dbId)
          selectedRows.value = []

          const formattedFailures = []
          failMap.forEach((rooms, reason) => {
            formattedFailures.push(`Phòng ${Array.from(rooms).join(', ')}: ${reason}`)
          })

          if (successCount > 0) {
            uiStore.showToast(`Giao phòng thành công ${successCount} phòng!${failCount > 0 ? ` (Thất bại ${failCount} phòng: ${formattedFailures.join('; ')})` : ''}`, 'success')
          } else {
            uiStore.showToast(`Giao phòng thất bại: ${formattedFailures.join('; ')}`, 'error')
          }
        } catch(err) {
          console.error(err)
          uiStore.showToast('Có lỗi xảy ra khi giao phòng!', 'error')
        }
      }
    })
  } else if (actionName === 'Nâng hạng phòng') {
    openUpgradeModal()
  } else if (actionName === 'Tự động gán phòng') {
    const tab = activeTab.value
    if (!tab || !tab.dbId) {
      uiStore.showToast('Vui lòng lưu thông tin đăng ký trước khi gán số phòng!', 'warning')
      return
    }
    if (!tab.rooms || tab.rooms.length === 0) {
      uiStore.showToast('Không có phòng nào để gán!', 'info')
      return
    }

    const selected = tab.rooms.filter(r => selectedRows.value.includes(r.id))
    if (selected.length === 0) {
      uiStore.showToast('Vui lòng tích chọn phòng cần tự động gán phòng!', 'warning')
      return
    }
    const targetList = selected

    uiStore.confirm({
      title: 'Tự động gán số phòng',
      message: `Bạn có chắc chắn muốn tự động gán số phòng cho ${targetList.length} phòng đã chọn?`,
      confirmText: 'Đồng ý', cancelText: 'Hủy'
    }).then(async (confirmed) => {
      if (!confirmed) return
      uiStore.showToast('Đang tiến hành tự động gán số phòng...', 'info')
      let successCount = 0
      let failCount = 0

      // Gom các phòng của một lần thao tác vào một dòng lịch sử thao tác
      const logBatch = `${Date.now().toString(36)}${Math.random().toString(36).slice(2, 8)}`
      try {
        for (const r of targetList) {
          if (!r.bookingRoomId) continue
          try {
            const res = await autoAssignRoom(tab.dbId, r.bookingRoomId, {
              arrival_date: r.checkIn,
              departure_date: r.checkOut,
              log_batch: logBatch
            })
            if (res.data?.success) {
              r.roomNumber = res.data.room_number || ''
              r.isPreassigned = true
              successCount++
            } else {
              failCount++
            }
          } catch (err) {
            console.error(err)
            failCount++
          }
        }

        await loadBookings()
        notifyRoomUpdates(tab.dbId)
        selectedRows.value = []

        if (successCount > 0) {
          uiStore.showToast(`Tự động gán thành công ${successCount} phòng!${failCount > 0 ? ` (Thất bại ${failCount} phòng)` : ''}`, 'success')
        } else {
          uiStore.showToast('Không tìm thấy số phòng trống phù hợp cho các phòng đã chọn!', 'error')
        }
      } catch(err) {
        console.error(err)
        uiStore.showToast('Có lỗi xảy ra khi tự động gán phòng!', 'error')
      }
    })
  } else if (actionName === 'Gỡ số phòng') {
    const tab = activeTab.value
    if (tab && tab.rooms) {
      const selected = tab.rooms.filter(r => selectedRows.value.includes(r.id))
      if (selected.length === 0) {
        uiStore.showToast('Vui lòng tích chọn phòng cần gỡ số phòng!', 'warning')
        return
      }
      const targetList = selected

      uiStore.confirm({
        title: 'Xác nhận gỡ số phòng',
        message: `Bạn có chắc chắn muốn gỡ số phòng cho ${targetList.length} phòng đã chọn?`,
        confirmText: 'Đồng ý', cancelText: 'Hủy'
      }).then(async (confirmed) => {
        if (confirmed) {
          if (tab.dbId) {
            uiStore.showToast('Đang tiến hành gỡ số phòng...', 'info')
            try {
              for (const r of targetList) {
                if (!r.bookingRoomId) continue
                await unassignRoom(tab.dbId, r.bookingRoomId)
                r.roomNumber = ''
                r.isPreassigned = false
              }
              await loadBookings()
              notifyRoomUpdates(tab.dbId)
              uiStore.showToast('Đã gỡ số phòng thành công!', 'success')
            } catch(err) {
              console.error(err)
              uiStore.showToast('Lỗi khi gỡ số phòng trên hệ thống!', 'error')
            }
          } else {
            targetList.forEach(r => {
              r.roomNumber = ''
              r.isPreassigned = false
            })
            uiStore.showToast('Đã gỡ số phòng thành công!', 'success')
          }
          selectedRows.value = []
        }
      })
    }
  } else if (actionName === 'Hủy phòng') {
    const tab = activeTab.value
    if (!tab || !tab.dbId) {
      uiStore.showToast('Vui lòng lưu thông tin đăng ký trước khi hủy phòng!', 'warning')
      return
    }
    const selected = tab.rooms.filter(r => selectedRows.value.includes(r.id))
    if (selected.length === 0) {
      uiStore.showToast('Vui lòng tích chọn phòng cần hủy!', 'warning')
      return
    }
    const targetList = selected

    cancelPendingTarget.value = { type: 'rooms', tab, rooms: targetList }
    cancelModalTitle.value = `Hủy ${targetList.length} phòng đã chọn`
    cancelModalSubTitle.value = `Vui lòng chọn lý do hủy cho ${targetList.length} phòng đã chọn.`
    isCancelReasonModalOpen.value = true
  } else if (actionName === 'Dịch vụ bổ sung') {
    const tab = activeTab.value
    if (!tab || !tab.rooms || tab.rooms.length === 0) return
    const selected = tab.rooms.filter(r => selectedRows.value.includes(r.id))
    if (selected.length === 0) {
      uiStore.showToast('Vui lòng tích chọn phòng cần thêm dịch vụ bổ sung!', 'warning')
      return
    }
    openServicesModal(selected[0])
  } else if (actionName === 'Xóa dịch vụ bổ sung') {
    const tab = activeTab.value
    if (!tab || !tab.rooms || tab.rooms.length === 0) return
    const selected = tab.rooms.filter(r => selectedRows.value.includes(r.id))
    let validRooms = selected.filter(r => r.bookingRoomId)
    // Ngoại lệ: Nếu không tích chọn phòng trước, lấy toàn bộ phòng đã lưu trong booking
    if (validRooms.length === 0) {
      validRooms = tab.rooms.filter(r => r.bookingRoomId)
    }
    if (validRooms.length === 0) {
      uiStore.showToast('Không có phòng nào đã lưu để xóa dịch vụ bổ sung!', 'warning')
      return
    }
    deleteServiceModalRoom.value = validRooms[0]
    deleteServiceModalTargetRooms.value = validRooms
    isDeleteServiceModalOpen.value = true
  } else if (actionName === 'Khóa chuyển phòng') {
    const tab = activeTab.value
    if (!tab || !tab.dbId) {
      uiStore.showToast('Vui lòng lưu thông tin đăng ký trước khi khóa chuyển phòng!', 'warning')
      return
    }
    const selected = tab.rooms.filter(r => selectedRows.value.includes(r.id))
    const targetList = selected.length > 0 ? selected : []
    if (targetList.length === 0) {
      uiStore.showToast('Vui lòng tích chọn phòng muốn khóa chuyển phòng!', 'warning')
      return
    }

    if (targetList.some(r => !r.roomNumber)) {
      uiStore.showToast('Có phòng chưa được gán số phòng. Vui lòng gán số phòng trước khi khóa chuyển phòng!', 'warning')
      return
    }

    if (targetList.some(r => !r.bookingRoomId)) {
      uiStore.showToast('Có phòng chưa được lưu. Vui lòng lưu thông tin đăng ký trước!', 'warning')
      return
    }

    uiStore.confirm({
      title: 'Khóa chuyển phòng',
      message: `Bạn có chắc chắn muốn khóa chuyển phòng cho ${targetList.length} phòng đã chọn?`,
      confirmText: 'Đồng ý', cancelText: 'Hủy'
    }).then(async (confirmed) => {
      if (confirmed) {
        uiStore.showToast('Đang tiến hành khóa chuyển phòng...', 'info')
        let successCount = 0
        let failCount = 0
        let failMessages = []

        try {
          for (const r of targetList) {
            try {
              const res = await lockRoomMove(tab.dbId, r.bookingRoomId)
              if (res.data?.success) {
                successCount++
                r.isDoNotMove = true
              } else {
                failCount++
                failMessages.push(res.data?.message || `Phòng ${r.roomNumber} thất bại.`)
              }
            } catch (err) {
              console.error(err)
              failCount++
              failMessages.push(err.response?.data?.message || `Phòng ${r.roomNumber} thất bại.`)
            }
          }
          await loadBookings()
          notifyRoomUpdates(tab.dbId)
          selectedRows.value = []

          if (successCount > 0) {
            uiStore.showToast(`Khóa chuyển phòng thành công ${successCount} phòng!${failCount > 0 ? ` (Thất bại ${failCount} phòng: ${failMessages.join(', ')})` : ''}`, 'success')
          } else {
            uiStore.showToast(`Khóa chuyển phòng thất bại: ${failMessages.join(', ')}`, 'error')
          }
        } catch (err) {
          console.error(err)
          uiStore.showToast('Có lỗi xảy ra khi khóa chuyển phòng!', 'error')
        }
      }
    })
  } else if (actionName === 'Mở chuyển phòng') {
    const tab = activeTab.value
    if (!tab || !tab.dbId) {
      uiStore.showToast('Vui lòng lưu thông tin đăng ký trước khi mở khóa chuyển phòng!', 'warning')
      return
    }
    const selected = tab.rooms.filter(r => selectedRows.value.includes(r.id))
    const targetList = selected.length > 0 ? selected : []
    if (targetList.length === 0) {
      uiStore.showToast('Vui lòng tích chọn phòng muốn mở khóa chuyển phòng!', 'warning')
      return
    }

    if (targetList.some(r => !r.roomNumber)) {
      uiStore.showToast('Có phòng chưa được gán số phòng. Vui lòng gán số phòng trước khi mở khóa chuyển phòng!', 'warning')
      return
    }

    if (targetList.some(r => !r.bookingRoomId)) {
      uiStore.showToast('Có phòng chưa được lưu. Vui lòng lưu thông tin đăng ký trước!', 'warning')
      return
    }

    uiStore.confirm({
      title: 'Mở khóa chuyển phòng',
      message: `Bạn có chắc chắn muốn mở khóa chuyển phòng cho ${targetList.length} phòng đã chọn?`,
      confirmText: 'Đồng ý', cancelText: 'Hủy'
    }).then(async (confirmed) => {
      if (confirmed) {
        uiStore.showToast('Đang tiến hành mở khóa chuyển phòng...', 'info')
        let successCount = 0
        let failCount = 0
        let failMessages = []

        try {
          for (const r of targetList) {
            try {
              const res = await unlockRoomMove(tab.dbId, r.bookingRoomId)
              if (res.data?.success) {
                successCount++
                r.isDoNotMove = false
              } else {
                failCount++
                failMessages.push(res.data?.message || `Phòng ${r.roomNumber} thất bại.`)
              }
            } catch (err) {
              console.error(err)
              failCount++
              failMessages.push(err.response?.data?.message || `Phòng ${r.roomNumber} thất bại.`)
            }
          }
          await loadBookings()
          notifyRoomUpdates(tab.dbId)
          selectedRows.value = []

          if (successCount > 0) {
            uiStore.showToast(`Mở khóa chuyển phòng thành công ${successCount} phòng!${failCount > 0 ? ` (Thất bại ${failCount} phòng: ${failMessages.join(', ')})` : ''}`, 'success')
          } else {
            uiStore.showToast(`Mở khóa chuyển phòng thất bại: ${failMessages.join(', ')}`, 'error')
          }
        } catch (err) {
          console.error(err)
          uiStore.showToast('Có lỗi xảy ra khi mở khóa chuyển phòng!', 'error')
        }
      }
    })
  } else if (actionName === 'Xuất Excel') {
    exportRegistrationRoomsExcel()
  } else if (actionName === 'In') {
    isTopPrintMenuOpen.value = !isTopPrintMenuOpen.value
  } else if (actionName === 'In phiếu đăng ký khách') {
    openRegistrationCardPrint(isPrintPrice.value)
  } else if (actionName === 'In hoá đơn tạm') {
    isInvoiceSubListOpen.value = !isInvoiceSubListOpen.value
  } else if (actionName === 'Khôi phục phòng hủy') {
    const tab = activeTab.value
    if (!tab || !tab.dbId) {
      uiStore.showToast('Vui lòng chọn đăng ký đã lưu!', 'warning')
      return
    }
    isRestoreRoomsModalOpen.value = true
  } else if (actionName === 'Khôi phục BK') {
    const tab = activeTab.value
    if (!tab || !tab.dbId) return

    // Section 9: booking đã hủy có phòng → chọn phòng cần khôi phục.
    if (isCancelledBooking.value && (tab.rooms || []).length > 0) {
      isRestoreRoomsModalOpen.value = true
      return
    }

    const confirmMsg = isCancelledBooking.value
      ? 'Bạn có chắc chắn muốn khôi phục booking này về hoạt động?'
      : 'Bạn có chắc chắn muốn khôi phục booking noshow này về hoạt động?'

    uiStore.confirm({
      title: 'Xác nhận khôi phục booking',
      message: confirmMsg,
      confirmText: 'Đồng ý', cancelText: 'Hủy'
    }).then(async (confirmed) => {
      if (!confirmed) return

      try {
        let clearDuplicates = false
        uiStore.showToast('Đang khôi phục booking...', 'info')
        let res = isCancelledBooking.value
          ? await restoreBooking(tab.dbId)
          : await revertBookingNoshow(tab.dbId)

        // 1. Kiểm tra trùng số phòng (với booking khác hoặc đang bị khóa OOO/OOS)
        if (res.data?.needs_duplicate_confirm) {
          const confirmedClear = await uiStore.confirm({
            title: 'Cảnh báo trùng số phòng',
            message: res.data.message,
            confirmText: 'Có',
            cancelText: 'Không'
          })

          if (!confirmedClear) {
            uiStore.showToast('Đã hủy khôi phục booking.', 'info')
            return
          }

          clearDuplicates = true
          uiStore.showToast('Đang khôi phục booking...', 'info')
          try {
            // Dòng 504: BK noshow phải gọi revert-noshow (trước đây luôn gọi restore của booking hủy).
            res = isCancelledBooking.value
              ? await restoreBooking(tab.dbId, { clear_duplicate_rooms: true })
              : await revertBookingNoshow(tab.dbId, { clear_duplicate_rooms: true })
          } catch (errDup) {
            uiStore.showToast(errDup.response?.data?.message || 'Khôi phục booking thất bại!', 'error')
            return
          }
        }

        // 2. Kiểm tra over loại phòng
        if (res.data?.needs_over_confirm || res.data?.needs_confirm) {
          const confirmedOver = await uiStore.confirm({
            title: 'Cảnh báo Over phòng',
            message: res.data.message || 'Loại phòng đang bị over bạn có muốn tiếp tục',
            confirmText: 'Có',
            cancelText: 'Không'
          })

          if (!confirmedOver) {
            uiStore.showToast('Đã hủy khôi phục booking.', 'info')
            return
          }

          uiStore.showToast('Đang khôi phục booking...', 'info')
          try {
            const forcePayload = {
              force: true,
              force_over: true,
              clear_duplicate_rooms: clearDuplicates,
            }
            res = isCancelledBooking.value
              ? await restoreBooking(tab.dbId, forcePayload)
              : await revertBookingNoshow(tab.dbId, forcePayload)
          } catch (errOver) {
            uiStore.showToast(errOver.response?.data?.message || 'Khôi phục booking thất bại!', 'error')
            return
          }
        }

        if (res.data?.success) {
          removeClosedTabId(tab.dbId)
          uiStore.showToast(res.data?.message || 'Khôi phục booking thành công!', 'success')
          await loadBookings()
        } else {
          uiStore.showToast(res.data?.message || 'Khôi phục booking thất bại!', 'error')
        }
      } catch (err) {
        console.error(err)
        uiStore.showToast(err.response?.data?.message || 'Khôi phục booking thất bại!', 'error')
      }
    })
  } else if (actionName === 'Khôi phục phòng noshow') {
    const tab = activeTab.value
    if (!tab || !tab.dbId) return
    const selected = tab.rooms.filter(r => selectedRows.value.includes(r.id))
    if (selected.length === 0) return

    uiStore.confirm({
      title: 'Xác nhận khôi phục phòng',
      message: `Bạn có chắc chắn muốn khôi phục ${selected.length} phòng noshow đã chọn?`,
      confirmText: 'Đồng ý', cancelText: 'Hủy'
    }).then(async (confirmed) => {
      if (confirmed) {
        try {
          uiStore.showToast('Đang khôi phục phòng...', 'info')
          let successCount = 0
          let overBookingNeeded = []

          for (const r of selected) {
            try {
              let clearDuplicates = false
              let res = await revertRoomNoshow(tab.dbId, r.bookingRoomId)

              // Dòng 504: trùng số phòng với đăng ký khác / phòng khóa -> hỏi, chọn Có thì xóa số phòng bị trùng
              if (res.data?.needs_duplicate_confirm) {
                const confirmedClear = await uiStore.confirm({
                  title: 'Cảnh báo trùng số phòng',
                  message: res.data.message,
                  confirmText: 'Có',
                  cancelText: 'Không'
                })
                if (!confirmedClear) continue
                clearDuplicates = true
                res = await revertRoomNoshow(tab.dbId, r.bookingRoomId, { clear_duplicate_rooms: true })
              }

              if (res.data?.success) {
                successCount++
              } else if (res.data?.needs_confirm) {
                overBookingNeeded.push({ room: r, clearDuplicates })
              } else {
                uiStore.showToast(res.data?.message || `Khôi phục phòng ${r.roomNumber || ''} thất bại!`, 'error')
              }
            } catch (err) {
              uiStore.showToast(err.response?.data?.message || `Khôi phục phòng ${r.roomNumber || ''} thất bại!`, 'error')
            }
          }

          if (overBookingNeeded.length > 0) {
            uiStore.confirm({
              title: 'Cảnh báo Over booking',
              message: `Khôi phục các phòng còn lại dẫn đến âm phòng. Bạn có muốn tiếp tục thao tác?`,
              confirmText: 'Tiếp tục', cancelText: 'Hủy'
            }).then(async (confirmedOver) => {
              if (confirmedOver) {
                for (const { room: r, clearDuplicates } of overBookingNeeded) {
                  try {
                    let resForce = await revertRoomNoshow(tab.dbId, r.bookingRoomId, { force: true, clear_duplicate_rooms: clearDuplicates })
                    if (resForce.data?.success) {
                      successCount++
                    } else {
                      uiStore.showToast(resForce.data?.message || `Khôi phục phòng ${r.roomNumber || ''} thất bại!`, 'error')
                    }
                  } catch (err) {
                    uiStore.showToast(err.response?.data?.message || `Khôi phục phòng ${r.roomNumber || ''} thất bại!`, 'error')
                  }
                }
                await loadBookings()
                selectedRows.value = []
                if (successCount > 0) {
                  uiStore.showToast(`Khôi phục thành công ${successCount} phòng!`, 'success')
                }
              }
            })
          } else {
            await loadBookings()
            selectedRows.value = []
            if (successCount > 0) {
              uiStore.showToast(`Khôi phục thành công ${successCount} phòng!`, 'success')
            }
          }
        } catch (err) {
          console.error(err)
          uiStore.showToast('Lỗi khi khôi phục phòng noshow!', 'error')
        }
      }
    })
  } else if (actionName === 'Charge noshow') {
    const tab = activeTab.value
    if (!tab) return
    const selected = tab.rooms.filter(r => selectedRows.value.includes(r.id))
    if (selected.length === 0) {
      uiStore.showToast('Vui lòng chọn một phòng noshow!', 'warning')
      return
    }
    const targetRoom = selected[0]
    chargeNoshowBookingId.value = tab.dbId
    chargeNoshowBookingName.value = tab.name || tab.id || 'Đăng ký phòng'
    chargeNoshowGuestName.value = targetRoom.guestName || ''
    chargeNoshowRoomId.value = targetRoom.bookingRoomId
    chargeNoshowRoomNumber.value = targetRoom.roomNumber
    chargeNoshowArrivalDate.value = targetRoom.checkIn
    chargeNoshowDepartureDate.value = targetRoom.checkOut
    chargeNoshowRoomRate.value = Number(targetRoom.price) || 0
    chargeNoshowDailyPrices.value = targetRoom.dailyRoomPrices || null
    // Dòng 508 (note 26/11): chọn nhiều phòng thì charge một lúc cho tất cả phòng đã chọn
    chargeNoshowRooms.value = selected.map(r => ({
      roomId: r.bookingRoomId,
      roomNumber: r.roomNumber,
      guestName: r.guestName || '',
      roomRate: Number(r.price) || 0,
      dailyRoomPrices: r.dailyRoomPrices || null,
    }))
    isChargeNoshowModalOpen.value = true
  } else if (actionName === 'Xóa') {
    const tab = activeTab.value
    if (!tab) return
    if (!tab.dbId) {
      const idx = tabs.value.findIndex(t => t.id === activeTabId.value)
      if (idx !== -1) tabs.value.splice(idx, 1)
      if (tabs.value.length > 0) activeTabId.value = tabs.value[tabs.value.length - 1].id
      else {
        tabs.value = []
        activeTabId.value = null
      }
      return
    }
    cancelPendingTarget.value = { type: 'booking', tab }
    cancelModalTitle.value = `Hủy toàn bộ đăng ký ${tab.id}`
    cancelModalSubTitle.value = `Bạn có chắc chắn muốn hủy toàn bộ đăng ký ${tab.id}? Thao tác này sẽ ghi log hủy cho toàn bộ phòng.`
    isCancelReasonModalOpen.value = true
  } else {
    uiStore.showToast(`Tính năng "${actionName}" đang được thực hiện!`, 'info')
  }
}

// ==================== CHARGE NOSHOW MODAL ====================
const isChargeNoshowModalOpen = ref(false)
const chargeNoshowDailyPrices = ref(null)
const chargeNoshowBookingId = ref(null)
const chargeNoshowBookingName = ref('')
const chargeNoshowGuestName = ref('')
const chargeNoshowRoomId = ref(null)
const chargeNoshowRoomNumber = ref('')
const chargeNoshowArrivalDate = ref('')
const chargeNoshowDepartureDate = ref('')
const chargeNoshowRoomRate = ref(0)
const chargeNoshowRooms = ref([])

async function handleChargeNoshowSaved() {
  await loadBookings()
}

// Tải lại đúng một booking (kể cả đã hủy) vào tab đang mở.
async function reloadBookingTab(bookingId) {
  if (!bookingId) return
  try {
    const res = await fetchBooking(bookingId)
    const booking = res.data?.data || res.data
    if (booking && (booking.id || booking.booking_code)) {
      removeClosedTabId(booking.id)
      replaceBookingTab(booking)
      ;(activeTab.value?.rooms || []).forEach(room => {
        if (room.rateCode && room.rateCode !== 'Vui lòng chọn giá phòng') {
          applyRateCodeDailyPricesToRoom(room, { keepSavedRates: true })
        }
      })
      selectedRows.value = []
      return
    }
  } catch (err) {
    console.error('Không tải lại được booking:', err)
  }
  await loadBookings()
}

// ==================== HỦY ĐĂNG KÝ / HỦY PHÒNG REASON MODAL ====================
const isCancelReasonModalOpen = ref(false)
const cancelModalTitle = ref('Xác nhận hủy đặt phòng')
const cancelModalSubTitle = ref('')
const cancelPendingTarget = ref(null)
const isCancellingRooms = ref(false)

// ==================== KHÔI PHỤC PHÒNG ĐÃ HỦY (Section 9) ====================
const isRestoreRoomsModalOpen = ref(false)

async function handleCancelledRoomsRestored() {
  const tab = activeTab.value
  if (!tab?.dbId) return
  removeClosedTabId(tab.dbId)
  await reloadBookingTab(tab.dbId)
  notifyRoomUpdates(tab.dbId)
}

async function handleConfirmCancelReason(payload) {
  const target = cancelPendingTarget.value
  if (!target) return

  if (target.type === 'booking') {
    const authorized = await uiStore.requestAuthorization()
    if (!authorized) return

    const tab = target.tab
    try {
      uiStore.showToast('Đang tiến hành hủy đăng ký...', 'info')
      const res = await deleteBooking(tab.dbId, {
        cancel_reason_id: payload.cancel_reason_id,
        note: payload.note,
        current_module: currentBookingModule.value
      })
      if (res.data?.success) {
        // Giữ lại màn hình của chính booking vừa hủy (trạng thái Đã hủy).
        await reloadBookingTab(tab.dbId)
        uiStore.showToast('Đã hủy và xóa đăng ký thành công!', 'success')
        notifyRoomUpdates(tab.dbId)
      } else {
        uiStore.showToast(res.data?.message || 'Không thể xóa đăng ký!', 'error')
      }
    } catch (err) {
      console.error(err)
      uiStore.showToast(err.response?.data?.message || 'Không thể xóa đăng ký!', 'error')
    }
  } else if (target.type === 'rooms') {
    if (isCancellingRooms.value) return
    isCancellingRooms.value = true
    cancelPendingTarget.value = null
    const { tab, rooms } = target
    let successCount = 0
    let failCount = 0
    let failMessages = []
    const seenRoomIds = new Set()

    uiStore.showToast('Đang tiến hành hủy phòng...', 'info')
    try {
      for (const r of rooms) {
        if (!r.bookingRoomId || seenRoomIds.has(String(r.bookingRoomId))) continue
        seenRoomIds.add(String(r.bookingRoomId))
        try {
          const res = await cancelBookingRoom(tab.dbId, r.bookingRoomId, {
            cancel_reason_id: payload.cancel_reason_id,
            note: payload.note,
            current_module: currentBookingModule.value
          })
          if (res.data?.success) {
            successCount++
          } else {
            failCount++
            failMessages.push(res.data?.message || `Phòng ${r.roomNumber || r.type} thất bại.`)
          }
        } catch (err) {
          console.error(err)
          failCount++
          failMessages.push(err.response?.data?.message || `Phòng ${r.roomNumber || r.type} thất bại.`)
        }
      }

      await loadBookings()
      notifyRoomUpdates(tab.dbId)
      selectedRows.value = []

      if (successCount > 0) {
        uiStore.showToast(`Đã hủy thành công ${successCount} phòng!${failCount > 0 ? ` (Thất bại ${failCount} phòng: ${failMessages.join(', ')})` : ''}`, 'success')
      } else {
        uiStore.showToast(`Hủy phòng thất bại: ${failMessages.join(', ')}`, 'error')
      }
    } catch (err) {
      console.error(err)
      uiStore.showToast('Có lỗi xảy ra khi hủy phòng!', 'error')
    } finally {
      isCancellingRooms.value = false
    }
  }
}

// ==================== NHÂN BẢN BOOKING MODAL ====================
async function openCopyModal() {
  const tab = activeTab.value
  if (!tab || !tab.dbId) {
    uiStore.showToast('Vui lòng lưu thông tin đăng ký trước khi nhân bản!', 'warning')
    return
  }
  
  let defaultArrival = tab.checkIn
  let defaultDeparture = tab.checkOut
  
  if (defaultArrival && defaultArrival.includes('/')) {
    defaultArrival = parseDateVi(defaultArrival)
  }
  if (defaultDeparture && defaultDeparture.includes('/')) {
    defaultDeparture = parseDateVi(defaultDeparture)
  }
  
  const sysDateStr = systemDate.value || new Date().toISOString().split('T')[0]
  if (defaultArrival < sysDateStr) {
    defaultArrival = sysDateStr
    const nights = tab.nights || 1
    const depDate = new Date(sysDateStr)
    depDate.setDate(depDate.getDate() + nights)
    defaultDeparture = depDate.toISOString().split('T')[0]
  }
  
  copyModalArrivalDate.value = defaultArrival
  copyModalDepartureDate.value = defaultDeparture
  isCopyModalOpen.value = true
}

function handleCopied(newBooking) {
  if (newBooking) {
    // Xóa khỏi closed list nếu trước đây đã bị đóng
    removeClosedTabId(newBooking.id)
    replaceBookingTab(newBooking)
    notifyRoomUpdates(newBooking.id)
  }
  loadBookings()
}

// ==================== NÂNG HẠNG PHÒNG MODAL ====================
function openUpgradeModal() {
  const tab = activeTab.value
  if (!tab || !tab.dbId) {
    uiStore.showToast('Vui lòng lưu thông tin đăng ký trước khi nâng hạng phòng!', 'warning')
    return
  }
  if (!tab.rooms || tab.rooms.length === 0) {
    uiStore.showToast('Không có phòng nào để nâng hạng!', 'info')
    return
  }

  const selected = tab.rooms.filter(r => selectedRows.value.includes(r.id))
  if (selected.length === 0) {
    uiStore.showToast('Vui lòng tích chọn phòng muốn nâng hạng!', 'warning')
    return
  }

  isUpgradeModalOpen.value = true
}

function handleUpgraded(payload) {
  loadBookings()
  notifyRoomUpdates(activeTab.value?.dbId)
  selectedRows.value = []
  if (payload) {
    const { successCount, failCount, failMessages } = payload
    if (successCount > 0) {
      uiStore.showToast(`Nâng hạng phòng thành công cho ${successCount} phòng!${failCount > 0 ? ` (Thất bại ${failCount} phòng: ${failMessages.join(', ')})` : ''}`, 'success')
    }
  } else {
    uiStore.showToast('Nâng hạng phòng thành công!', 'success')
  }
}

function handleQuickUpdateSaved(payload) {
  if (activeTab.value?.rooms && payload?.room_ids) {
    activeTab.value.rooms.forEach(r => {
      if (payload.room_ids.includes(String(r.bookingRoomId))) {
        if (payload.arrival_date !== undefined) r.checkIn = payload.arrival_date
        if (payload.arrival_time !== undefined) r.arrivalTime = payload.arrival_time
        if (payload.departure_date !== undefined) r.checkOut = payload.departure_date
        if (payload.departure_time !== undefined) r.hoursOut = payload.departure_time
        if (payload.rate !== undefined) {
          r.price = payload.rate
          r.basePrice = payload.rate
        }
        if (payload.adults !== undefined) r.adults = payload.adults
        if (payload.children_qty !== undefined) {
          r.children = payload.children_qty
        }
        if (payload.extra_bed_qty !== undefined) r.extraBedQty = payload.extra_bed_qty
        if (payload.extra_bed_rate !== undefined) r.extraBedPrice = payload.extra_bed_rate

        // Cập nhật lại số đêm của phòng
        if (r.checkIn && r.checkOut) {
          const dIn = new Date(parseDateVi(r.checkIn))
          const dOut = new Date(parseDateVi(r.checkOut))
          if (!isNaN(dIn) && !isNaN(dOut)) {
            const diff = Math.round((dOut - dIn) / 86400000)
            r.nights = diff >= 0 ? diff : 0
          }
        }
      }
    })

    // Giai đoạn đăng ký giữ nguyên khi phòng vẫn nằm trong giai đoạn; chỉ mở
    // rộng khi phòng ra ngoài. Số đêm luôn tính lại theo giai đoạn cuối cùng.
    // Dòng 432: cập nhật ngày đi thì ngày đi BK = ngày đi lớn nhất của các
    // phòng trên BK (không xét tình trạng 3).
    if (activeTab.value && activeTab.value.rooms && activeTab.value.rooms.length > 0) {
      const period = bookingPeriodAfterQuickUpdate({
        headerIn: parseDateVi(activeTab.value.checkIn),
        headerOut: parseDateVi(activeTab.value.checkOut),
        rooms: activeTab.value.rooms.map(r => ({
          checkIn: parseDateVi(r.checkIn),
          checkOut: parseDateVi(r.checkOut),
          status: r.bookingRoomStatus,
        })),
        departureEdited: payload.departure_date !== undefined,
      })
      if (period) {
        activeTab.value.checkIn = period.checkIn
        activeTab.value.checkOut = period.checkOut
        if (period.nights !== null) activeTab.value.nights = period.nights
      }
    }
  }
  selectedRows.value = []
  notifyRoomUpdates()
  loadBookings()
}

// ==================== XÓA DỊCH VỤ BỔ SUNG MODAL ====================
const isDeleteServiceModalOpen = ref(false)
const deleteServiceModalRoom = ref(null)
const deleteServiceModalTargetRooms = ref([])

function handleServiceDeleted() {
  expandedRooms.value = []
  loadBookings()
  notifyRoomUpdates(activeTab.value?.dbId)
  selectedRows.value = []
}

// ==================== THÊM GIƯỜNG MODAL ====================
const isExtraBedModalOpen = ref(false)
const extraBedModalRoom = ref(null)

function openExtraBedModal(room) {
  if (!room.extraBedPrice || Number(room.extraBedPrice) === 0) {
    const rc = roomClasses.value.find(c => c.id === room.roomClassId)
    room.extraBedPrice = rc?.extra_bed_price !== undefined ? Number(rc.extra_bed_price) : 300000
  }
  extraBedModalRoom.value = room
  isExtraBedModalOpen.value = true
}

async function handleExtraBedSaved({ quantity, rate, totalExtraBedPrice, dailyRates }) {
  if (!extraBedModalRoom.value) return
  const room = extraBedModalRoom.value
  room.extraBedQty = quantity
  room.extraBedPrice = rate
  if (totalExtraBedPrice !== undefined) {
    room.extraBedTotalSum = totalExtraBedPrice
  }
  if (dailyRates) {
    room.dailyExtraBeds = dailyRates
    if (!room.services) room.services = []
    dailyRates.forEach(d => {
      const dDate = cleanDateStr(d.dateStr || d.date)
      const existingIdx = room.services.findIndex(s => s.service_code === 'EB' && cleanDateStr(s.service_date) === dDate)
      const qty = Number(d.quantity) || 0
      if (qty > 0) {
        if (existingIdx !== -1) {
          room.services[existingIdx].quantity = qty
          room.services[existingIdx].rate = Number(d.rate) || 0
          room.services[existingIdx].is_room = d.isRoom ? 1 : 0
        } else {
          room.services.push({
            id: `local-eb-${room.id}-${dDate}`,
            service_code: 'EB',
            service_name: 'Giường phụ (Extra Bed)',
            service_date: dDate,
            quantity: qty,
            rate: Number(d.rate) || 0,
            is_room: d.isRoom ? 1 : 0
          })
        }
      } else {
        if (existingIdx !== -1) {
          room.services[existingIdx].quantity = 0
          room.services[existingIdx].rate = (d.rate !== undefined && d.rate !== null && d.rate !== '') ? Number(d.rate) : ((room.extraBedPrice !== undefined && room.extraBedPrice !== null && room.extraBedPrice !== '') ? Number(room.extraBedPrice) : 300000)
          room.services[existingIdx].is_room = d.isRoom ? 1 : 0
        } else {
          room.services.push({
            id: `local-eb-${room.id}-${dDate}`,
            service_code: 'EB',
            service_name: 'Giường phụ (Extra Bed)',
            service_date: dDate,
            quantity: 0,
            rate: (d.rate !== undefined && d.rate !== null && d.rate !== '') ? Number(d.rate) : ((room.extraBedPrice !== undefined && room.extraBedPrice !== null && room.extraBedPrice !== '') ? Number(room.extraBedPrice) : 300000),
            is_room: d.isRoom ? 1 : 0
          })
        }
      }
    })
  }
  room.total = calculateRoomTotal(room)

  // Nếu là booking đã lưu dưới database (có bookingRoomId), tự động đồng bộ API Dịch vụ EB & DB booking_rooms
  if (activeTab.value?.dbId && room.bookingRoomId) {
    try {
      uiStore.showToast('Đang lưu thông tin Thêm giường...', 'info')

      // 1. Cập nhật trực tiếp số lượng và đơn giá extra bed vào bảng booking_rooms
      await http.put(`/bookings/${activeTab.value.dbId}/rooms/${room.bookingRoomId}`, {
        extra_bed_qty: quantity,
        extra_bed_rate: rate
      })

      // 2. Cập nhật chi tiết từng đêm vào dịch vụ booking_room_services (gửi cả quantity = 0 để xóa)
      if (dailyRates && dailyRates.length > 0) {
        for (const d of dailyRates) {
          if (d.isPast) continue // Không lưu/sửa đêm quá khứ
          await http.post(`/booking-rooms/${room.bookingRoomId}/services`, {
            service_code: getHotelServiceCode('EB'),
            service_name: getHotelServiceName('EB', 'Extra Bed'),
            service_date: d.dateStr,
            quantity: d.quantity || 0,
            rate: d.rate || 0,
            is_room: d.isRoom ? 1 : 0
          })
        }
      }

      await loadBookings()
      notifyRoomUpdates(activeTab.value?.dbId)
      uiStore.showToast('Cập nhật Thêm giường vào Database thành công!', 'success')
    } catch (err) {
      console.error('Lỗi khi lưu Extra Bed:', err)
      const detailMsg = err.response?.data?.message || err.message || ''
      uiStore.showToast(`Lỗi khi lưu Thêm giường: ${detailMsg}`, 'error')
    }
  }
}

// ==================== YÊU CẦU ĐẶC BIỆT MODAL ====================
const isSpecialRequestsModalOpen = ref(false)
const specialRequestsModalRoom = ref(null)

function openSpecialRequestsModal(room) {
  specialRequestsModalRoom.value = room
  isSpecialRequestsModalOpen.value = true
}

function handleSpecialRequestsSaved(updatedRequests) {
  if (!specialRequestsModalRoom.value) return
  specialRequestsModalRoom.value.specialRequests = updatedRequests
}

function getRoomSpecialRequestsText(room) {
  if (!room.specialRequests || room.specialRequests.length === 0) return 'Yêu cầu đặc biệt'
  return room.specialRequests
    .map(r => r.special_request?.name || r.specialRequest?.name || r.name || 'Yêu cầu')
    .join(', ')
}

// ==================== DỊCH VỤ BỔ SUNG MODAL ====================
const isServicesModalOpen = ref(false)
const servicesModalRoom = ref(null)
const servicesTargetRooms = computed(() => {
  const tab = activeTab.value
  if (!tab || !tab.rooms) return []
  const selected = tab.rooms.filter(r => selectedRows.value.includes(r.id))
  return selected.length > 0 ? selected : (servicesModalRoom.value ? [servicesModalRoom.value] : [])
})

function openServicesModal(room) {
  if (!room || !room.bookingRoomId) {
    uiStore.showToast('Vui lòng lưu thông tin đăng ký trước khi thêm dịch vụ bổ sung!', 'warning')
    return
  }
  servicesModalRoom.value = room
  isServicesModalOpen.value = true
}

async function handleServicesSaved() {
  expandedRooms.value = [] // Force re-fetch on next expand
  if (isEditing.value || isModalOpen.value) {
    const tab = activeTab.value
    for (const room of servicesTargetRooms.value) {
      const roomId = room?.bookingRoomId
      if (!roomId) continue
      try {
        const res = await fetchBookingRoomServices(roomId)
        room.services = res.data?.data || []
        // Phụ thu ăn sáng trẻ (chế độ detail) nằm ở chi tiết ăn sáng của trẻ.
        if (tab?.dbId) {
          const childRes = await fetchBookingChildren(tab.dbId, { booking_room_id: roomId })
          room.childRecords = childRes.data?.data || room.childRecords
        }
        room.total = calculateRoomTotal(room)
      } catch (err) {
        console.error('Lỗi khi tải lại dịch vụ phòng:', err)
      }
    }
  } else {
    await loadBookings()
  }
  notifyRoomUpdates(activeTab.value?.dbId)
  selectedRows.value = []
}

async function openBookingModalByCode(bookingCode, forceReload = false) {
  if (!bookingCode) return
  await refreshRoomRateCodes()
  let foundTab = tabs.value.find(t => String(t.id) === String(bookingCode) || String(t.dbId) === String(bookingCode))
  
  if (foundTab && !forceReload) {
    removeClosedTabId(foundTab.dbId)
    activeTabId.value = foundTab.id
    syncUrlBookingCode(foundTab.bookingCode || foundTab.id)
    await loadActiveBookingNotifications(foundTab)
  } else {
    try {
      const res = await fetchBookings({ search: bookingCode, stay_only: true })
      const list = res.data?.data || res.data || []
      if (list.length > 0) {
        const bItem = list.find(b => String(b.booking_code) === String(bookingCode) || String(b.id) === String(bookingCode)) || list[0]
        removeClosedTabId(bItem.id)
        replaceBookingTab(bItem)
        hydrateLoadedRateCodePrices()
        await nextTick()
        await loadActiveBookingNotifications(activeTab.value)
      } else {
        const singleRes = await fetchBooking(bookingCode)
        const bItem = singleRes.data?.data || singleRes.data
        if (bItem && (bItem.id || bItem.booking_code)) {
          removeClosedTabId(bItem.id)
          replaceBookingTab(bItem)
          hydrateLoadedRateCodePrices()
          await nextTick()
          await loadActiveBookingNotifications(activeTab.value)
        }
      }
    } catch (err) {
      console.error('Lỗi khi mở booking theo mã:', err)
    }
  }
}

defineExpose({
  openBookingModalByCode,
  handleAddTabClick
})
</script>

<template>
  <div class="h-full flex flex-col bg-slate-50 text-slate-800 animate-in select-none">
    
    <!-- DIAGNOSTIC WARNINGS BANNER -->
    <div v-if="diagnosticErrors.length" class="bg-rose-600 text-white text-xs px-4 py-2 font-bold flex flex-col gap-1 z-[99999] shrink-0 border-b border-rose-700 shadow-sm">
      <div class="flex items-center gap-1.5 font-black text-sm">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" width="16" height="16"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
        Cảnh báo hệ thống: Lỗi tải dữ liệu từ server
      </div>
      <ul class="list-disc list-inside mt-1 font-semibold pl-1 text-[11px] opacity-95">
        <li v-for="err in diagnosticErrors" :key="err" class="mt-0.5">{{ err }}</li>
      </ul>
    </div>
    
    <!-- DYNAMIC TABS HEADER BAR (Redesigned Top Bar) -->
    <div class="topbar shrink-0 flex items-center justify-between gap-3">
      <!-- Tabs list -->
      <div class="flex items-center gap-1.5 overflow-x-auto flex-1 min-w-0 scrollbar-none" @wheel.passive="handleTabsWheel">
        <button
          v-for="tab in tabs"
          :key="tab.id"
          @click="handleTabClick(tab.id)"
          class="booking-tab cursor-pointer whitespace-nowrap shrink-0"
          :style="tab.id === activeTabId ? 'background: var(--navy-3); border: 1px solid rgba(255,255,255,0.15)' : 'background: rgba(255,255,255,0.06)'"
        >
          <span>{{ tab.title }}</span>
          <span
            v-if="tabs.length > 1"
            @click.stop="handleCloseTab(tab.id, $event)"
            class="x hover:text-white ml-1.5 transition-colors font-bold"
          >
            ✕
          </span>
        </button>

        <!-- ADD TAB BUTTON -->
        <button
          v-feature="'fo.booking.new_booking'" @click="handleAddTabClick"
          class="add-booking-btn shrink-0"
          title="Tạo đăng ký mới"
        >
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 5v14M5 12h14"/></svg>
          <span>Booking mới</span>
        </button>
      </div>

      <!-- Action Buttons -->
      <div v-if="activeTab" class="flex items-center gap-2 shrink-0 ml-auto">
        <button class="btn" @click="triggerAction('Thông tin đăng ký')">
          <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M12 8v4M12 16h.01"/></svg>
          Thông tin đăng ký
        </button>
        
        <button
          v-if="!isEditing"
          class="btn"
          v-feature="'fo.booking.edit_booking'" @click="triggerAction('Sửa')"
          :disabled="isInlineEditLocked"
          :title="isInlineEditLocked ? 'Booking/phòng đã phát sinh, không được chỉnh sửa' : 'Sửa booking'"
          :class="{ 'opacity-50 cursor-not-allowed': isInlineEditLocked }"
        >
          <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 013 3L7 19l-4 1 1-4z"/></svg>
          Sửa
        </button>
        <button v-else class="btn" @click="triggerAction('Quay lại')">
          <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 15L3 9m0 0l6-6M3 9h12a6 6 0 010 12h-3"/></svg>
          Quay lại
        </button>

        <button 
          class="btn blue" 
          v-feature="'fo.booking.edit_booking'" @click="triggerAction('Lưu')"
          :disabled="!isEditing"
          :class="{ 'opacity-50 cursor-not-allowed': !isEditing }"
        >
          <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 21H5a2 2 0 01-2-2V5a2 2 0 012-2h11l5 5v11a2 2 0 01-2 2z"/><path d="M17 21v-8H7v8M7 3v5h8"/></svg>
          Lưu
        </button>

        <button class="btn" v-feature="'fo.booking.copy_booking'" @click="triggerAction('Nhân bản')">
          <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 01-2-2V4a2 2 0 012-2h9a2 2 0 012 2v1"/></svg>
          Nhân bản
        </button>

        <button 
          v-if="activeTab && activeTab.dbId && (isCancelledBooking || Number(activeTab.status) === 4 || isAllRoomsNoshow)"
          class="btn blue" 
          v-feature="'fo.booking.restore_booking'" @click="triggerAction('Khôi phục BK')"
        >
          <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/>
            <path d="M3 3v5h5"/>
          </svg>
          Khôi phục
        </button>

        <button 
          v-if="activeTab && !isCancelledBooking && ![4].includes(Number(activeTab.status)) && !isAllRoomsNoshow"
          class="btn red" 
          v-feature="'fo.booking.delete_booking'" @click="triggerAction('Xóa')"
        >
          <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 6h18M8 6V4a2 2 0 012-2h4a2 2 0 012 2v2m3 0l-1 14a2 2 0 01-2 2H7a2 2 0 01-2-2L4 6"/></svg>
          Xoá
        </button>

        <!-- IN DROPDOWN BUTTON (Row 346) -->
        <div class="relative inline-block text-left">
          <button 
            type="button" 
            class="btn flex items-center gap-1.5" 
            @click.stop="isTopPrintMenuOpen = !isTopPrintMenuOpen"
            title="In phiếu xác nhận đặt phòng / Mẫu in"
          >
            <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 9V2h12v7"/><rect x="6" y="14" width="12" height="8"/><path d="M6 14H4a2 2 0 01-2-2v-3a2 2 0 012-2h16a2 2 0 012 2v3a2 2 0 01-2 2h-2"/></svg>
            <span>In</span>
            <span class="text-[9px] opacity-75">▼</span>
          </button>

          <!-- Backdrop to close dropdown -->
          <div 
            v-if="isTopPrintMenuOpen" 
            class="fixed inset-0 z-45 cursor-default" 
            @click="isTopPrintMenuOpen = false"
          ></div>

          <!-- Dropdown Menu -->
          <div 
            v-if="isTopPrintMenuOpen" 
            class="absolute right-0 mt-1.5 w-52 bg-white border border-slate-200 rounded-lg shadow-xl z-50 py-1 text-xs select-none text-slate-800"
          >
            <!-- Hiện giá -> Submenu cấp 2 -->
            <div class="relative group/showprice">
              <div class="px-3.5 py-2 hover:bg-slate-100 flex items-center justify-between font-semibold text-slate-800 cursor-pointer">
                <span>Hiện giá</span>
                <span class="text-slate-400 font-bold">›</span>
              </div>
              <div class="hidden group-hover/showprice:block absolute right-full top-0 mr-1 w-56 bg-white border border-slate-200 rounded-lg shadow-xl py-1 z-55">
                <button 
                  type="button" 
                  @click.stop="openBookingConfirmationPrint('eng', true)" 
                  class="w-full text-left px-3.5 py-2 hover:bg-sky-50 text-slate-700 font-medium cursor-pointer"
                >
                  In xác nhận đặt phòng ENG
                </button>
                <button 
                  type="button" 
                  @click.stop="openBookingConfirmationPrint('vn', true)" 
                  class="w-full text-left px-3.5 py-2 hover:bg-sky-50 text-slate-700 font-medium cursor-pointer"
                >
                  In xác nhận đặt phòng VN
                </button>
              </div>
            </div>

            <!-- Không hiện giá -> Submenu cấp 2 -->
            <div class="relative group/hideprice">
              <div class="px-3.5 py-2 hover:bg-slate-100 flex items-center justify-between font-semibold text-slate-800 cursor-pointer">
                <span>Không hiện giá</span>
                <span class="text-slate-400 font-bold">›</span>
              </div>
              <div class="hidden group-hover/hideprice:block absolute right-full top-0 mr-1 w-56 bg-white border border-slate-200 rounded-lg shadow-xl py-1 z-55">
                <button 
                  type="button" 
                  @click.stop="openBookingConfirmationPrint('eng', false)" 
                  class="w-full text-left px-3.5 py-2 hover:bg-sky-50 text-slate-700 font-medium cursor-pointer"
                >
                  In xác nhận đặt phòng ENG
                </button>
                <button 
                  type="button" 
                  @click.stop="openBookingConfirmationPrint('vn', false)" 
                  class="w-full text-left px-3.5 py-2 hover:bg-sky-50 text-slate-700 font-medium cursor-pointer"
                >
                  In xác nhận đặt phòng VN
                </button>
              </div>
            </div>

            <div class="border-t border-slate-100 my-1"></div>

            <!-- Mẫu xác nhận đăng ký -->
            <button 
              type="button" 
              @click.stop="openBookingConfirmationPrint('vn', isPrintPrice)" 
              class="w-full text-left px-3.5 py-2 hover:bg-sky-50 text-slate-700 font-semibold cursor-pointer"
            >
              Mẫu xác nhận đăng ký
            </button>

            <!-- Tùy chọn in tổng dịch vụ sử dụng (Sale chọn dịch vụ - kèm cả Lễ tân post) -->
            <button 
              type="button" 
              @click.stop="openBookingConfirmationCustomServices('vn', isPrintPrice)" 
              class="w-full text-left px-3.5 py-2 hover:bg-amber-50 text-amber-900 font-bold flex items-center gap-1.5 border-t border-slate-100 cursor-pointer"
              title="Mở bảng chọn dịch vụ để Sale in đủ tổng công nợ ngoài tiền phòng (kèm dịch vụ Lễ tân post)"
            >
              <svg class="w-3.5 h-3.5 text-amber-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/></svg>
              <span>Chọn dịch vụ in (kèm DV Lễ tân)</span>
            </button>
          </div>
        </div>

        <button class="btn" v-feature="'fo.booking.notice'" @click="triggerAction('Thông báo')">
          <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 8a6 6 0 00-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 01-3.4 0"/></svg>
          Thông báo
        </button>
      </div>

      <div class="topbar-divider"></div>

      <div ref="globalSearchBtnRef" class="global-search-btn bg-white h-8" title="Tìm kiếm toàn hệ thống">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4-4"/></svg>
        <input
          v-model="globalSearchQuery"
          type="text"
          placeholder="Tìm kiếm toàn hệ thống"
          class="bg-white text-xs"
          @focus="openGlobalSearch"
          @input="openGlobalSearch"
          @click.stop
        />
      </div>

      <!-- Hotel Service Filter + Column Selector in Top Bar -->
      <div v-if="activeTab" class="flex items-center gap-1.5 ml-2.5 text-white/90 text-xs font-bold shrink-0">

        <!-- Column Selector in Top Bar -->
        <div class="relative inline-block text-left">
          <button 
            @click="showTableColumnSelector = !showTableColumnSelector" 
            class="flex items-center justify-center p-1.5 rounded hover:bg-white/10 transition-colors h-7 w-7 text-white/70 hover:text-white" 
            title="Tùy chọn cột hiển thị"
          >
            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4" />
            </svg>
          </button>
          
          <div 
            v-if="showTableColumnSelector" 
            class="fixed inset-0 z-45 cursor-default" 
            @click="showTableColumnSelector = false"
          ></div>
          
          <div 
            v-if="showTableColumnSelector" 
            class="absolute right-0 mt-1.5 w-60 bg-white border border-slate-200 rounded-lg shadow-xl z-50 py-1.5 max-h-80 overflow-y-auto"
          >
            <div class="text-[11px] font-bold text-slate-500 mb-1 px-3 border-b pb-1 select-none">Ẩn/Hiện Cột Bảng</div>
            <div 
              v-for="col in columns" 
              :key="col.key" 
              class="px-3.5 py-1.5 hover:bg-slate-50 flex items-center gap-2 text-xs font-semibold text-slate-700 select-none cursor-grab active:cursor-grabbing"
              draggable="true"
              @dragstart="handleDragStart(col.key)"
              @dragover.prevent
              @drop="handleDrop(col.key)"
            >
              <span class="text-slate-400 font-bold cursor-grab active:cursor-grabbing text-xs leading-none">⋮⋮</span>
              <input 
                type="checkbox" 
                v-model="col.visible" 
                class="rounded text-[#006bdb] focus:ring-[#006bdb] w-3.5 h-3.5 cursor-pointer"
              />
              <span class="flex-1 cursor-pointer" @click="col.visible = !col.visible">{{ col.label }}</span>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- EMPTY STATE: Không còn tab nào -->
    <div v-if="tabs.length === 0 && !isLoading" class="flex-1 flex flex-col items-center justify-center gap-4" style="background: var(--bg-page, #f0f4f8);">
      <svg width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="1.2">
        <path d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2"/>
        <rect x="9" y="3" width="6" height="4" rx="1"/>
        <path d="M9 12h6M9 16h4"/>
      </svg>
      <div class="text-slate-400 text-sm font-medium">Chưa có đăng ký nào đang mở</div>
      <button
        v-feature="'fo.booking.new_booking'" @click="handleAddTabClick"
        class="flex items-center gap-2 px-5 py-2.5 rounded-lg text-sm font-semibold text-white transition-all cursor-pointer hover:brightness-110 hover:shadow-lg hover:-translate-y-0.5 active:translate-y-0 active:scale-95 duration-200"
        style="background: linear-gradient(135deg, #006bdb, #0050a8); box-shadow: 0 2px 8px rgba(0,107,219,0.3);"
      >
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M12 5v14M5 12h14"/></svg>
        Tạo đăng ký mới
      </button>
    </div>

    <!-- MAIN TAB CONTENT PANEL -->
    <div v-if="activeTab" class="flex-1 flex flex-col overflow-hidden">
      
      <!-- SUMMARY BAR Redesigned -->
      <div 
        class="summary-bar shrink-0 cursor-pointer" 
        @click="isEditing ? null : openEditModal"
        :title="isEditing ? '' : `Chi tiết phiếu đăng ký: ${activeTab.bookingName || 'Trống'}\nTrạng thái: ${activeTabStatusName || 'Trống'}\nNgày đến/đi: ${formatDateVi(activeTab.checkIn)} ~ ${formatDateVi(activeTab.checkOut)}\nĐặt cọc: ${(activeTab.deposit || 0).toLocaleString('en-US')} VND\nCông ty: ${activeTab.company || '---'}\nXác nhận: ${formatDateVi(activeTab.confirmDate) || '---'}\n\n-> Click để mở chi tiết thông tin đăng ký (Edit Modal)`"
      >
        <div>
          <span class="label">Tên đăng ký:</span>
          <b class="font-semibold text-[#000000D9]">{{ activeTab.bookingName || 'Trống' }}</b>
        </div>
        <div><span class="label">Trạng thái:</span><span class="status-pill select-none">{{ activeTabStatusName || 'Trống' }}</span></div>
        <div class="flex items-center gap-1.5">
          <span class="label">Ngày đến/đi:</span>
          <div v-if="isEditing" class="inline-flex items-center space-x-1.5" @click.stop>
            <div class="relative w-[142px]">
              <SingleDatePicker
                v-model="activeTab.checkIn"
                :disabled="!isSyncRoomDateEnabled"
                @change="handleMainCheckInChange"
                placeholder="dd/mm/yyyy"
                four-digit-year
                input-class="!py-0.5 !px-2 !text-xs !h-[26px] !rounded !border-slate-300 font-normal text-[#000000D9]"
              />
              <div 
                v-if="!isSyncRoomDateEnabled" 
                class="absolute inset-0 cursor-not-allowed z-10" 
                @click.stop="warnSyncRoomDateDisabled"
              ></div>
            </div>
            <span class="text-slate-400 font-bold">~</span>
            <div class="relative w-[142px]">
              <SingleDatePicker
                v-model="activeTab.checkOut"
                :disabled="!isSyncRoomDateEnabled"
                @change="handleMainDateChange"
                placeholder="dd/mm/yyyy"
                four-digit-year
                input-class="!py-0.5 !px-2 !text-xs !h-[26px] !rounded !border-slate-300 font-normal text-[#000000D9]"
              />
              <div 
                v-if="!isSyncRoomDateEnabled" 
                class="absolute inset-0 cursor-not-allowed z-10" 
                @click.stop="warnSyncRoomDateDisabled"
              ></div>
            </div>
          </div>
          <b v-else class="font-normal text-[#000000D9]">{{ formatDateVi(activeTab.checkIn) }} – {{ formatDateVi(activeTab.checkOut) }}</b>
        </div>
        <div class="flex items-center gap-1">
          <span class="label">Số đêm:</span>
          <div v-if="isEditing" class="relative inline-flex items-center" @click.stop>
            <input 
              type="number" 
              v-model.number="activeTab.nights" 
              @input="handleMainNightsChange" 
              :disabled="!isSyncRoomDateEnabled"
              :class="[!isSyncRoomDateEnabled ? 'bg-slate-100 text-slate-500 cursor-not-allowed border-slate-200' : 'bg-white text-slate-800 border-slate-300 hover:border-sky-400 focus:border-sky-500']"
              min="0" 
              class="border rounded px-2 py-0.5 text-xs font-normal text-[#000000D9] focus:outline-none w-14 text-center h-[26px] shadow-2xs transition-colors" 
            />
            <div 
              v-if="!isSyncRoomDateEnabled" 
              class="absolute inset-0 cursor-not-allowed z-10" 
              @click.stop="warnSyncRoomDateDisabled"
            ></div>
          </div>
          <b v-else class="font-normal text-[#000000D9]">{{ activeTab.nights || 0 }}</b>
        </div>
        <div><span class="label">Đặt cọc:</span><b class="font-normal text-[#000000D9]">{{ (activeTab.deposit || 0).toLocaleString('en-US') }}</b></div>
        <div><span class="label">Công ty:</span><b class="font-semibold text-[#000000D9]">{{ activeTab.company || '---' }}</b></div>
        <div><span class="label">Xác nhận:</span><b class="font-normal text-[#000000D9]">{{ formatDateVi(activeTab.confirmDate) || '---' }}</b></div>
        
        <div class="flex items-center gap-2" style="margin-left:auto;">
          <button class="chip-plain primary font-black" style="border-radius: 20px; padding: 7px 16px; background: var(--teal) !important; color: #fff !important;" v-feature="'fo.booking.open_bill'" @click.stop="triggerAction('Hóa đơn')">Hoá đơn</button>
        </div>
      </div>



      <!-- MAIN LAYOUT -->
      <div class="main-layout flex-1 flex min-h-0 relative bg-[#eef1f5]">
        <!-- COLUMN WRAPPER FOR TABLE AND FOOTER (Aligns with tableWrap ref) -->
        <div class="flex-1 flex flex-col min-w-0 min-h-0 relative">
          <!-- ROOMS DATA TABLE LIST -->
          <div class="table-wrap flex-1 min-h-[300px]" id="tableWrap" ref="tableWrapRef" @scroll="handleTableScroll">
          <table :style="{ width: tableWidth }" class="text-left border-collapse text-xs table-auto">
            <colgroup>
              <col style="width: 30px" />
              <col style="width: 30px" />
              <col style="width: 30px" />
              <col style="width: 30px" />
              <col style="width: 40px" />
              <col v-for="col in columns.filter(c => c.visible)" :key="col.key" :style="{ width: getColWidthPx(col) }" />
              <col style="width: 120px" />
            </colgroup>
            <thead>
              <tr class="bg-slate-50 border-b border-slate-200 text-[#000000D9] font-semibold select-none whitespace-nowrap h-9 text-xs">
                <th class="p-0 border-r border-slate-200 text-center align-middle border" colspan="4">
                  <div class="flex items-center justify-start h-full">
                    <div class="w-[30px] shrink-0"></div>
                    <div class="w-[30px] shrink-0 flex items-center justify-center">
                      <input type="checkbox" @change="handleRowSelectAll" :checked="selectedRows.length === activeTab.rooms.length && activeTab.rooms.length > 0" />
                    </div>
                  </div>
                </th>
                <th class="p-2 border-r border-slate-200 text-center w-[40px] align-middle border text-xs font-semibold text-[#000000D9]">STT</th>
                <th v-for="col in columns.filter(c => c.visible)" 
                    :key="col.key"
                    @dragover.prevent
                    @drop="handleDrop(col.key)"
                    @click="handleSortRoomColumn(col.key)"
                    class="p-1 border-r border-slate-200 select-none hover:bg-slate-100 transition-colors group/hdr text-center align-middle border"
                    :class="[
                      col.width, 
                      col.center ? 'text-center' : '', 
                      col.right ? 'text-center' : '',
                      ['checkIn', 'checkOut', 'roomNumber'].includes(col.key) ? 'cursor-pointer' : ''
                    ]"
                >
                  <div class="flex items-center justify-center gap-0.5 w-full relative">
                    <span class="text-xs font-semibold text-[#000000D9] tracking-wider text-center leading-tight whitespace-normal break-words">{{ col.label }}</span>
                    <span v-if="['checkIn', 'checkOut', 'roomNumber'].includes(col.key)" class="inline-flex items-center ml-0.5" title="Sắp xếp tăng/giảm">
                      <svg v-if="roomSortField === col.key && roomSortOrder === 'asc'" class="w-3.5 h-3.5 text-blue-600 shrink-0 font-bold" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 15l7-7 7 7" />
                      </svg>
                      <svg v-else-if="roomSortField === col.key && roomSortOrder === 'desc'" class="w-3.5 h-3.5 text-blue-600 shrink-0 font-bold" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                      </svg>
                      <svg v-else class="w-3 h-3 text-slate-400 group-hover/hdr:text-slate-600 transition-colors shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M8 9l4-4 4 4m0 6l-4 4-4-4" />
                      </svg>
                    </span>
                    <span 
                      draggable="true" 
                      @dragstart.stop="handleDragStart(col.key)" 
                      class="text-slate-300 text-[8px] font-black cursor-grab select-none shrink-0 opacity-40 group-hover/hdr:opacity-100 transition-opacity ml-0.5"
                      title="Kéo để đổi vị trí cột"
                    >⋮</span>
                  </div>
                </th>
                <th class="p-2 text-center w-[120px] bg-slate-100 text-[#000000D9] font-semibold sticky-shadow-left z-20 align-middle border-r border-slate-200 border text-xs">Tổng Cộng</th>
              </tr>
            </thead>
            <tbody class="font-semibold text-[#000000D9] select-text">
              <!-- Nested Rows of Rooms -->
              <template v-if="true">
                <!-- ===== MODE A: No checked-in rooms → flat group by room type ===== -->
                <template v-if="!hasStatusGroups">
                  <template v-for="group in groupedRooms" :key="group.typeName">
                    <!-- Type Group Header Row -->
                    <tr 
                      class="bg-slate-50/70 border-b border-slate-200 font-bold h-8 text-[#000000D9] cursor-pointer select-none"
                      @click="toggleGroupCollapse(group.typeName)"
                    >
                      <td class="p-2 border-slate-200 text-center bg-slate-100/10"></td>
                      <td class="p-2 border-slate-200 text-center" @click.stop>
                        <button 
                          @click="toggleGroupCollapse(group.typeName)" 
                          class="w-5 h-5 flex items-center justify-center rounded bg-[#8cc3f3] hover:bg-[#6baae6] text-white font-bold select-none cursor-pointer border-none"
                          style="font-size: 13px; line-height: 1;"
                        >
                          {{ collapsedSections[group.typeName] ? '+' : '−' }}
                        </button>
                      </td>
                      <td class="p-2 border-slate-200 text-center" @click.stop>
                        <input 
                          type="checkbox" 
                          :checked="group.rooms.length > 0 && group.rooms.every(r => selectedRows.includes(r.id))" 
                          @change="e => handleSelectAllInGroup(group.rooms, e.target.checked)" 
                        />
                      </td>
                      <td :colspan="columns.filter(c => c.visible).length + 2" class="p-2 text-[#000000D9] font-semibold text-xs uppercase tracking-wider pl-4 border-r border-slate-200">
                        {{ group.typeName }} ({{ group.rooms.length }})
                      </td>
                      <td class="bg-[#e2e8f0] sticky-shadow-left z-10 border-slate-200"></td>
                    </tr>

                  <!-- Rooms in Group -->
                  <template v-if="!collapsedSections[group.typeName]">
                    <template v-for="(room, idx) in group.rooms" :key="room.id">
                      <tr 
                        class="border-b border-slate-200 hover:bg-sky-50/30 transition-colors h-9 group cursor-pointer"
                        :class="[
                          selectedRows.includes(room.id) ? 'bg-sky-50/60 ring-1 ring-inset ring-sky-200' : '',
                          isRoomEditLocked(room) ? 'pointer-events-none opacity-60' : ''
                        ]"
                        :title="isRoomEditLocked(room) ? 'Phòng đã phát sinh, không được chỉnh sửa' : ''"
                        @click="handleRowSelect(room.id)"
                      >
                        <td class="p-2 border-slate-200 text-center bg-slate-100/10"></td>
                        <td class="p-2 border-slate-200 text-center bg-slate-100/10"></td>
                        <td class="p-2 border-slate-200 text-center" @click.stop>
                          <button 
                            @click="toggleRoomExpand(room)"
                            class="w-5 h-5 flex items-center justify-center rounded transition-colors text-white font-bold select-none cursor-pointer"
                            :class="expandedRooms.includes(room.id) ? 'bg-[#ff9e3b] hover:bg-[#e08422]' : 'bg-[#8cc3f3] hover:bg-[#6baae6]'"
                            style="font-size: 13px; line-height: 1;"
                          >
                            {{ expandedRooms.includes(room.id) ? '−' : '+' }}
                          </button>
                        </td>
                        <td class="p-2 border-slate-200 text-center" @click.stop>
                          <input type="checkbox" :checked="selectedRows.includes(room.id)" @change="handleRowSelect(room.id)" />
                        </td>
                        <td class="p-2 border-slate-200 text-center text-gray-500 font-semibold bg-slate-50/30">{{ idx + 1 }}</td>
                        <td v-for="col in columns.filter(c => c.visible)" 
                            :key="col.key" 
                            class="p-2 border-r border-slate-200" 
                            :class="[
                              col.center ? 'text-center' : '', 
                              col.right ? 'text-right' : '', 
                              col.key === 'adjustment' ? 'overflow-visible' : 'overflow-hidden'
                            ]"
                        >
                        <template v-if="col.key === 'type'">
                          <select 
                            v-if="isEditing" 
                            v-model="room.roomClassId" 
                            @focus="room._oldClassId = room.roomClassId"
                            @change="handleRoomClassChange(room, room._oldClassId)"
                            class="bg-white border border-slate-300 rounded px-1 py-0.5 text-xs w-full font-normal focus:outline-none cursor-pointer"
                          >
                            <option v-for="rc in roomClasses" :key="rc.id" :value="rc.id">{{ rc.name }}</option>
                          </select>
                          <span v-else class="text-[#000000D9] font-normal truncate block w-full text-xs" :title="room.type">{{ room.type }}</span>
                        </template>
                        <template v-else-if="col.key === 'shape'">
                          <select 
                            v-if="isEditing" 
                            :value="getRoomFormId(room)" 
                            @change="handleRoomFormChange(room, $event.target.value)" 
                            class="bg-white border border-slate-300 rounded px-1 py-0.5 text-xs w-full font-normal focus:outline-none cursor-pointer text-center"
                          >
                            <option v-for="rf in getAvailableFormsForRoom(room)" :key="rf.id" :value="rf.id">{{ rf.name }}</option>
                          </select>
                          <span v-else class="text-[#000000D9] font-normal text-xs">{{ room.shape }}</span>
                        </template>
                        <template v-else-if="col.key === 'roomNumber'">
                          <div v-if="room.isDoNotMove" class="flex items-center justify-center gap-1.5 text-xs font-normal text-[#000000D9] bg-slate-100 border border-slate-200 rounded px-1.5 py-0.5 max-w-[95px] mx-auto select-none" title="Khóa chuyển phòng (Do Not Move)">
                            <span>{{ room.roomNumber || '-' }}</span>
                            <svg class="w-3 h-3 text-red-500 fill-current" viewBox="0 0 24 24">
                              <rect x="3" y="11" width="18" height="11" rx="2" ry="2" fill="none" stroke="currentColor" stroke-width="2.5"></rect>
                              <path d="M7 11V7a5 5 0 0 1 10 0v4" fill="none" stroke="currentColor" stroke-width="2.5"></path>
                            </svg>
                          </div>
                          <div
                            v-else-if="isEditing && isActiveTabWithoutAvailability"
                            class="flex items-center justify-center text-xs font-normal text-slate-400 bg-slate-100 border border-slate-200 rounded w-full h-[32px] cursor-not-allowed select-none"
                            title="Tình trạng đăng ký không giữ phòng nên không gán số phòng"
                            data-testid="room-number-locked"
                          >
                            {{ room.roomNumber || '-' }}
                          </div>
                          <select 
                            v-else-if="isEditing" 
                            v-model="room.roomNumber" 
                            @focus="loadVacantRoomsForRoom(room)"
                            class="bg-white border border-slate-300 rounded px-1 text-xs w-full font-normal focus:outline-none text-center cursor-pointer h-[32px]"
                          >
                            <option value="">Chọn phòng</option>
                            <option v-if="room.roomNumber" :value="room.roomNumber">{{ room.roomNumber }}</option>
                            <option 
                              v-for="vRoom in getVacantRoomsList(room)" 
                              :key="vRoom.room_number" 
                              :value="vRoom.room_number"
                            >
                              {{ vRoom.room_number }}
                            </option>
                          </select>
                          <span v-else class="text-[#000000D9] font-semibold text-xs">{{ room.roomNumber || '-' }}</span>
                        </template>
                        <template v-else-if="col.key === 'checkIn'">
                          <div v-if="isEditing" class="w-[115px] mx-auto" @click.stop>
                            <SingleDatePicker
                              v-model="room.checkIn"
                              :min-date="activeTab?.checkIn || ''"
                              :max-date="activeTab?.checkOut || ''"
                              :start-date="room.checkIn || activeTab?.checkIn || systemDate"
                              @change="handleRowDateChangeInline(room)"
                              placeholder="dd/mm/yyyy"
                              four-digit-year
                              input-class="!h-[32px] !px-1.5 !text-xs !rounded !border-slate-300 font-normal text-[#000000D9] bg-white text-center"
                            />
                          </div>
                          <span v-else class="text-[#000000D9] font-normal text-xs">{{ formatDateVi(room.checkIn) }}</span>
                        </template>
                        <template v-else-if="col.key === 'checkOut'">
                          <div v-if="isEditing" class="w-[115px] mx-auto" @click.stop :title="room.hourly ? 'Phòng đang bật ở theo giờ: ngày đi luôn bằng ngày đến' : ''">
                            <SingleDatePicker
                              v-model="room.checkOut"
                              :min-date="room.checkIn || activeTab?.checkIn || ''"
                              :max-date="activeTab?.checkOut || ''"
                              :start-date="room.checkOut || activeTab?.checkOut || systemDate"
                              :disabled="!!room.hourly"
                              @change="handleRowDateChangeInline(room)"
                              placeholder="dd/mm/yyyy"
                              four-digit-year
                              input-class="!h-[32px] !px-1.5 !text-xs !rounded !border-slate-300 font-normal text-[#000000D9] bg-white text-center"
                            />
                          </div>
                          <span v-else class="text-[#000000D9] font-normal text-xs">{{ formatDateVi(room.checkOut) }}</span>
                        </template>
                        <template v-else-if="col.key === 'nights'">
                          <input 
                            v-if="isEditing" 
                            type="number" 
                            v-model.number="room.nights" 
                            min="0"
                            :disabled="!!room.hourly"
                            @input="handleRowNightsChangeInline(room)"
                            @click.stop
                            class="border border-slate-300 rounded px-1 text-xs w-[50px] font-normal focus:outline-none text-center bg-white mx-auto block h-[32px]" 
                          />
                          <span v-else class="text-[#000000D9] font-normal text-xs">{{ room.nights }}</span>
                        </template>
                        <template v-else-if="col.key === 'price'">
                          <input 
                            v-if="isEditing" 
                            type="text" 
                            :value="formatCurrencyInput(room.price)" 
                            :disabled="isRoomPriceDisabled(room)"
                            @input="e => handleRoomPriceChange(room, e.target.value)"
                            @focus="e => e.target.select()"
                            class="border rounded px-1.5 text-xs w-full font-normal focus:outline-none text-right h-[32px]" 
                            :class="isRoomPriceDisabled(room) ? 'bg-slate-100 cursor-not-allowed text-slate-400 border-slate-200' : 'bg-white border-slate-300 text-[#000000D9]'"
                          />
                          <span v-else class="text-[#000000D9] font-normal text-xs">{{ formatCurrencyInput(room.price) }}</span>
                        </template>
                        <template v-else-if="col.key === 'rateCode'">
                          <select 
                            v-if="isEditing" 
                            v-model="room.rateCode" 
                            @change="handleRoomRateCodeChange(room, $event.target.value)"
                            class="bg-white border border-slate-300 rounded px-1.5 text-xs w-full focus:outline-none truncate h-[32px]"
                            :class="room.rateCode ? 'font-normal text-[#000000D9]' : 'font-normal text-[#A8B0BF]'"
                          >
                            <option value="">Chọn giá phòng</option>
                            <option v-for="rc in activeRoomRateCodes" :key="rc.id" :value="rc.Ma">{{ rc.Ma }}</option>
                          </select>
                          <span v-else :class="room.rateCode && room.rateCode !== 'Vui lòng chọn giá phòng' ? 'text-[#000000D9] font-normal' : 'text-[#A8B0BF] font-normal'" class="truncate block w-full text-xs" :title="room.rateCode">
                            {{ room.rateCode === 'Vui lòng chọn giá phòng' || !room.rateCode ? 'Chưa chọn giá' : room.rateCode }}
                          </span>
                        </template>
                        <template v-else-if="col.key === 'adjustment'">
                          <div v-if="isEditing" class="relative">
                            <div 
                              @click.stop="toggleRoomDiscountPopover(room)"
                              class="w-full border border-slate-300 rounded px-1 py-0.5 text-slate-700 shadow-sm text-xs flex items-center justify-between cursor-pointer bg-white overflow-hidden"
                              :title="getDiscountLabel(room)"
                            >
                              <span class="text-xs truncate min-w-0" :class="room.discountValue ? 'font-semibold text-sky-600' : 'font-normal text-[#A8B0BF]'">{{ getDiscountLabel(room) }}</span>
                              <i class="fa-solid fa-calculator text-slate-400 text-[10px] shrink-0 ml-0.5"></i>
                            </div>
                            
                            <!-- Popover UI for Room -->
                            <div 
                              v-if="activeRoomDiscountId === room.id" 
                              @click.stop
                              class="absolute left-1/2 -translate-x-1/2 z-[9999] bg-white border border-slate-200 rounded-lg p-2.5 shadow-xl flex flex-col gap-2 w-[185px] pointer-events-auto"
                              :class="idx < 2 ? 'top-full mt-1.5' : 'bottom-full mb-1.5'"
                            >
                              <!-- Toggle Tăng/Giảm -->
                              <div class="flex items-center gap-1.5 select-none">
                                <button 
                                  type="button"
                                  @click.stop="room.discountType = 'up'; calculateRoomAdjustedPrice(room)"
                                  class="flex-1 py-1 rounded text-[10px] font-extrabold cursor-pointer border transition-colors flex items-center justify-center gap-1"
                                  :style="{ minHeight: '26px' }"
                                  :class="room.discountType === 'up' ? 'bg-sky-100 text-sky-700 border-sky-300' : 'bg-slate-50 text-slate-400 border-slate-200 hover:bg-slate-100'"
                                >
                                  <i class="fa-solid fa-angles-up text-emerald-500"></i>
                                  <span>Tăng</span>
                                </button>
                                <button 
                                  type="button"
                                  @click.stop="room.discountType = 'down'; calculateRoomAdjustedPrice(room)"
                                  class="flex-1 py-1 rounded text-[10px] font-extrabold cursor-pointer border transition-colors flex items-center justify-center gap-1"
                                  :style="{ minHeight: '26px' }"
                                  :class="room.discountType === 'down' ? 'bg-sky-100 text-sky-700 border-sky-300' : 'bg-slate-50 text-slate-400 border-slate-200 hover:bg-slate-100'"
                                >
                                  <i class="fa-solid fa-angles-down text-rose-500"></i>
                                  <span>Giảm</span>
                                </button>
                              </div>
                              
                              <!-- Input and unit toggle -->
                              <div class="flex items-center gap-1.5">
                                <div class="relative flex-1 border border-slate-300 rounded bg-white shadow-sm flex items-center h-[26px]">
                                  <input 
                                    type="text"
                                    :value="room.discountUnit === 'percent' ? room.discountValue : formatCurrencyInput(room.discountValue)"
                                    @input="e => { room.discountValue = room.discountUnit === 'percent' ? Number(e.target.value.replace(/[^\d]/g, '')) || 0 : cleanCurrencyValue(e.target.value); calculateRoomAdjustedPrice(room) }"
                                    @focus="e => e.target.select()"
                                    class="w-full text-right px-1.5 focus:outline-none text-xs bg-transparent border-none outline-none font-normal text-[#000000D9]"
                                  />
                                </div>
                                <label class="relative inline-flex items-center cursor-pointer select-none">
                                  <input 
                                    type="checkbox" 
                                    :checked="room.discountUnit === 'percent'" 
                                    @change="e => { room.discountUnit = e.target.checked ? 'percent' : 'amount'; calculateRoomAdjustedPrice(room) }"
                                    class="sr-only peer"
                                  />
                                  <div class="w-11 h-[20px] bg-slate-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-[20px] after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-[16px] after:w-[16px] after:transition-all peer-checked:bg-sky-500"></div>
                                  <span 
                                    class="absolute text-[8px] font-black pointer-events-none select-none transition-all"
                                    :class="room.discountUnit === 'percent' ? 'left-[6px] text-white' : 'right-[7px] text-slate-500'"
                                  >
                                    {{ room.discountUnit === 'percent' ? '%' : 'VND' }}
                                  </span>
                                </label>
                              </div>
                              
                              <!-- Price summary preview -->
                              <div class="text-[10px] text-slate-500 border-t border-slate-100 pt-1.5 mt-0.5 flex flex-col gap-0.5 select-none">
                                <div class="flex justify-between"><span>Giá gốc:</span><span class="font-bold">{{ formatCurrencyInput(room.basePrice) }}đ</span></div>
                                <div class="flex justify-between"><span>Giá mới:</span><span class="font-bold text-sky-600">{{ formatCurrencyInput(room.price) }}đ</span></div>
                              </div>
                            </div>
                          </div>
                          <span v-else class="text-xs" :class="room.discountValue ? 'font-semibold text-sky-600' : 'font-normal text-[#A8B0BF]'">{{ getDiscountLabel(room) }}</span>
                        </template>
                        <template v-else-if="col.key === 'guestName'">
                          <input 
                            v-if="isEditing" 
                            type="text" 
                            v-model="room.guestName" 
                            class="bg-white border border-slate-300 rounded px-1.5 text-xs w-full font-normal text-[#000000D9] focus:outline-none h-[32px]" 
                          />
                          <span v-else class="text-[#000000D9] font-normal text-xs">{{ room.guestName }}</span>
                        </template>
                        <template v-else-if="col.key === 'adults'">
                          <div v-if="isEditing" class="relative w-full min-w-[35px] max-w-[50px] mx-auto border border-slate-300 rounded-md h-[32px] bg-white shadow-sm flex items-center" @click.stop>
                            <input 
                              type="number" 
                              v-model.number="room.adults" 
                              min="1" 
                              @input="syncRoomToAllocation(room)" 
                              @focus="$event.target.select()" 
                              class="w-full text-center pr-3 focus:outline-none text-xs bg-transparent border-none outline-none [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none"
                            />
                            <div class="flex flex-col text-slate-800 absolute right-1 top-0 bottom-0 justify-center items-center w-3 select-none">
                              <button @click.prevent="room.adults++; syncRoomToAllocation(room)" class="hover:text-black leading-[0.6] outline-none border-none bg-transparent cursor-pointer p-0"><i class="fa-solid fa-caret-up text-[9px]"></i></button>
                              <button @click.prevent="room.adults > 1 ? (room.adults--, syncRoomToAllocation(room)) : null" class="hover:text-black leading-[0.6] outline-none border-none bg-transparent cursor-pointer p-0"><i class="fa-solid fa-caret-down text-[9px]"></i></button>
                            </div>
                          </div>
                          <span v-else>{{ room.adults }}</span>
                        </template>
                        <template v-else-if="col.key === 'babies'">
                          <div v-if="isEditing" class="relative w-full min-w-[35px] max-w-[50px] mx-auto border border-slate-300 rounded-md h-[32px] bg-white shadow-sm flex items-center" @click.stop>
                            <input 
                              type="number" 
                              v-model.number="room.babies" 
                              min="0" 
                              @input="syncRoomToAllocation(room)" 
                              @focus="$event.target.select()" 
                              class="w-full text-center pr-3 focus:outline-none text-xs bg-transparent border-none outline-none [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none"
                            />
                            <div class="flex flex-col text-slate-800 absolute right-1 top-0 bottom-0 justify-center items-center w-3 select-none">
                              <button @click.prevent="room.babies++; syncRoomToAllocation(room)" class="hover:text-black leading-[0.6] outline-none border-none bg-transparent cursor-pointer p-0"><i class="fa-solid fa-caret-up text-[9px]"></i></button>
                              <button @click.prevent="room.babies > 0 ? (room.babies--, syncRoomToAllocation(room)) : null" class="hover:text-black leading-[0.6] outline-none border-none bg-transparent cursor-pointer p-0"><i class="fa-solid fa-caret-down text-[9px]"></i></button>
                            </div>
                          </div>
                          <span v-else>{{ room.babies }}</span>
                        </template>
                        <template v-else-if="col.key === 'children'">
                          <div v-if="isEditing" class="relative w-full min-w-[35px] max-w-[50px] mx-auto border border-slate-300 rounded-md h-[32px] bg-white shadow-sm flex items-center" @click.stop>
                            <input 
                              type="number" 
                              v-model.number="room.children" 
                              min="0" 
                              @input="syncRoomToAllocation(room)" 
                              @focus="$event.target.select()" 
                              class="w-full text-center pr-3 focus:outline-none text-xs bg-transparent border-none outline-none [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none"
                            />
                            <div class="flex flex-col text-slate-800 absolute right-1 top-0 bottom-0 justify-center items-center w-3 select-none">
                              <button @click.prevent="room.children++; syncRoomToAllocation(room)" class="hover:text-black leading-[0.6] outline-none border-none bg-transparent cursor-pointer p-0"><i class="fa-solid fa-caret-up text-[9px]"></i></button>
                              <button @click.prevent="room.children > 0 ? (room.children--, syncRoomToAllocation(room)) : null" class="hover:text-black leading-[0.6] outline-none border-none bg-transparent cursor-pointer p-0"><i class="fa-solid fa-caret-down text-[9px]"></i></button>
                            </div>
                          </div>
                          <span v-else>{{ room.children }}</span>
                        </template>
                        <template v-else-if="col.key === 'childBreakfast'">
                          <button v-if="!isEditing" @click.stop="openChildBreakfastModal(room)" class="h-7 px-3 border border-sky-200 hover:border-sky-300 bg-sky-50 text-sky-700 rounded text-xs font-semibold cursor-pointer inline-flex items-center justify-center">Chi tiết</button>
                        </template>
                        <template v-else-if="col.key === 'breakfast'">
                          <label class="relative inline-flex items-center cursor-pointer scale-75" @click.stop>
                            <input type="checkbox" v-model="room.breakfast" class="sr-only peer" :disabled="!isEditing" @change="syncRoomToAllocation(room)">
                            <div class="w-8 h-4 bg-slate-300 border border-slate-400/80 rounded-full peer peer-checked:bg-blue-500 peer-checked:border-blue-600 after:content-[''] after:absolute after:top-[1px] after:left-[1px] after:bg-white after:rounded-full after:h-3 after:w-3 after:transition-all peer-checked:after:translate-x-4"></div>
                          </label>
                        </template>
                        <template v-else-if="col.key === 'upgrade'">
                          <select v-model="room.upgradeClassId" @click.stop class="w-full border border-slate-300 rounded-md h-[32px] pl-1.5 pr-4 appearance-none focus:outline-none text-slate-700 bg-white shadow-sm cursor-pointer text-xs">
                            <option :value="null" disabled>Chọn hạng</option>
                            <option v-for="rc in roomClasses" :key="rc.id" :value="rc.id">{{ rc.code }}</option>
                          </select>
                        </template>
                        <template v-else-if="col.key === 'extraBed'">
                          <div v-if="isEditing" class="relative w-full min-w-[45px] max-w-[55px] mx-auto border border-slate-300 rounded-md h-[32px] bg-white shadow-sm flex items-center" @click.stop>
                            <input 
                              type="number" 
                              v-model.number="room.extraBedQty" 
                              min="0"
                              max="10"
                              @input="handleInlineExtraBedQtyChange(room)"
                              @focus="$event.target.select()"
                              class="w-full text-center pr-3 focus:outline-none text-xs font-semibold text-slate-800 bg-transparent border-none outline-none [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none"
                            />
                            <div class="flex flex-col text-slate-800 absolute right-1 top-0 bottom-0 justify-center items-center w-3 select-none">
                              <button @click.prevent="stepExtraBedQty(room, 1)" class="hover:text-black leading-[0.6] outline-none border-none bg-transparent cursor-pointer p-0" title="Tăng số lượng"><i class="fa-solid fa-caret-up text-[9px]"></i></button>
                              <button @click.prevent="stepExtraBedQty(room, -1)" class="hover:text-black leading-[0.6] outline-none border-none bg-transparent cursor-pointer p-0" title="Giảm số lượng"><i class="fa-solid fa-caret-down text-[9px]"></i></button>
                            </div>
                          </div>
                          <div v-else class="flex items-center justify-center gap-1">
                            <span class="font-bold text-slate-700 text-xs">{{ getRoomExtraBedQty(room) }}</span>
                            <button @click.stop="openExtraBedModal(room)" class="h-7 px-3 border border-sky-200 hover:border-sky-300 bg-sky-50 text-sky-700 rounded text-xs font-semibold cursor-pointer shadow-2xs inline-flex items-center justify-center">
                              <span>Chi tiết</span>
                            </button>
                          </div>
                        </template>
                        <template v-else-if="col.key === 'extraBedPrice'">
                          <div v-if="isEditing" class="relative w-full border border-slate-300 rounded-md h-[32px] bg-white shadow-sm flex items-center" @click.stop>
                            <input 
                              type="text" 
                              :value="formatCurrencyInput(room.extraBedPrice)"
                              @input="e => { room.extraBedPrice = cleanCurrencyValue(e.target.value); handleInlineExtraBedRateChange(room) }"
                              @focus="e => e.target.select()"
                              class="w-full h-full text-right pr-4 pl-1 text-xs font-normal text-[#000000D9] bg-transparent border-none outline-none focus:outline-none"
                            />
                            <div class="flex flex-col text-slate-800 absolute right-1 top-0 bottom-0 justify-center items-center w-3 select-none">
                              <button @click.prevent="stepExtraBedPrice(room, 50000)" class="hover:text-black leading-[0.6] outline-none border-none bg-transparent cursor-pointer p-0" title="+50,000"><i class="fa-solid fa-caret-up text-[9px]"></i></button>
                              <button @click.prevent="stepExtraBedPrice(room, -50000)" class="hover:text-black leading-[0.6] outline-none border-none bg-transparent cursor-pointer p-0" title="-50,000"><i class="fa-solid fa-caret-down text-[9px]"></i></button>
                            </div>
                          </div>
                          <span v-else class="text-[#000000D9] font-normal text-xs" :title="`Tổng thêm giường: ${formatCurrencyInput(getRoomExtraBedTotal(room))}`">{{ getRoomExtraBedQty(room) > 0 ? formatCurrencyInput(room.extraBedPrice) : '' }}</span>
                        </template>
                        <template v-else-if="col.key === 'hourly'">
                          <label class="relative inline-flex items-center scale-75" :class="isHourlyDisabled(room) ? 'cursor-not-allowed opacity-50' : 'cursor-pointer'">
                            <input type="checkbox" v-model="room.hourly" class="sr-only peer" :disabled="isHourlyDisabled(room)" @change="handleHourlyToggle(room)">
                            <div class="w-8 h-4 bg-slate-300 border border-slate-400/80 rounded-full peer peer-checked:bg-blue-500 peer-checked:border-blue-600 after:content-[''] after:absolute after:top-[1px] after:left-[1px] after:bg-white after:rounded-full after:h-3 after:w-3 after:transition-all peer-checked:after:translate-x-4"></div>
                          </label>
                        </template>
                        <template v-else-if="col.key === 'specialRequests'">
                          <button 
                            @click.stop="openSpecialRequestsModal(room)" 
                            class="px-1.5 py-0.5 border border-sky-200 hover:border-sky-300 bg-sky-50 text-sky-700 rounded text-[9px] font-semibold cursor-pointer max-w-[120px] truncate"
                            :title="getRoomSpecialRequestsText(room)"
                          >
                            {{ getRoomSpecialRequestsText(room) }}
                          </button>
                        </template>
                        <template v-else-if="col.key === 'arrivalTime'">
                          <TimePicker24h 
                            v-if="isEditing" 
                            v-model="room.arrivalTime" 
                            :default-time="standardCheckInTime"
                            :disabled="!isEditing" 
                          />
                          <span v-else class="text-xs font-normal text-[#000000D9]">{{ formatTimeHHmm(room.arrivalTime) || standardCheckInTime }}</span>
                        </template>
                        <template v-else-if="col.key === 'hoursOut'">
                          <TimePicker24h 
                            v-if="isEditing" 
                            v-model="room.hoursOut" 
                            :default-time="standardCheckOutTime"
                            :disabled="!isEditing" 
                          />
                          <span v-else class="text-xs font-normal text-[#000000D9]">{{ formatTimeHHmm(room.checkoutTime || room.hoursOut) || standardCheckOutTime }}</span>
                        </template>
                        <template v-else-if="col.key === 'isPreassigned'">
                          <input 
                            type="checkbox" 
                            v-model="room.isPreassigned" 
                            :disabled="!isEditing"
                            class="rounded text-sky-500 focus:ring-sky-500 w-3.5 h-3.5 cursor-pointer inline-block"
                          />
                        </template>
                        <template v-else-if="col.key === 'initialRoomClass'">
                          <input 
                            v-if="isEditing" 
                            type="text" 
                            v-model="room.initialRoomClass" 
                            class="bg-white border border-slate-300 rounded px-1.5 h-[32px] text-xs w-full font-semibold focus:outline-none text-center" 
                          />
                          <span v-else>{{ room.initialRoomClass || room.shape || '-' }}</span>
                        </template>
                        <template v-else-if="col.key === 'transferredFrom'">
                          <span class="text-[#000000D9] font-normal text-xs">{{ room.transferredFrom || '-' }}</span>
                        </template>
                        <template v-else-if="col.key === 'roomStatus'">
                          <select 
                            v-if="isEditing" 
                            v-model="room.roomStatus" 
                            class="bg-white border border-slate-300 rounded px-1.5 text-xs w-full font-semibold focus:outline-none text-center h-[32px]"
                          >
                            <option value="Sạch">Sạch</option>
                            <option value="Bẩn">Bẩn</option>
                            <option value="Đang dọn">Đang dọn</option>
                            <option value="Kiểm tra">Kiểm tra</option>
                          </select>
                          <span v-else 
                                :class="{
                                  'text-green-600': room.roomStatus === 'Sạch',
                                  'text-rose-600': room.roomStatus === 'Bẩn',
                                  'text-amber-600': room.roomStatus === 'Đang dọn',
                                  'text-sky-600': room.roomStatus === 'Kiểm tra'
                                }">
                            {{ room.roomStatus || 'Sạch' }}
                          </span>
                        </template>
                        <template v-else-if="col.key === 'allotmentCode'">
                          <span class="text-[#000000D9] font-normal text-xs">{{ room.allotmentCode || '-' }}</span>
                        </template>
                        <template v-else-if="col.key === 'roomCode'">
                          <span class="text-[#000000D9] font-normal text-xs">{{ room.roomCode || '-' }}</span>
                        </template>
                        </td>
                        <td class="p-2 text-right text-[#000000D9] font-semibold bg-[#f1f5f9] group-hover:bg-[#e2e8f0] sticky-shadow-left z-10 border-slate-200" @click.stop>{{ (Number(room.total) || 0).toLocaleString('en-US') }}</td>
                      </tr>

                      <!-- Expanded Services Row -->
                      <tr v-if="expandedRooms.includes(room.id)" :key="`services-${room.id}`" class="bg-slate-50/30">
                        <td class="p-0 border-b border-slate-200 bg-slate-50/10"></td>
                        <td class="p-0 border-b border-slate-200 bg-slate-50/10"></td>
                        <td class="p-0 border-b border-slate-200 bg-slate-50/10"></td>
                        <td class="p-0 border-b border-slate-200 bg-slate-50/10"></td>
                        <td class="p-0 border-b border-slate-200 bg-slate-50/10"></td>
                        <td :colspan="columns.filter(c => c.visible).length + 1" class="p-3 border-b border-slate-200 bg-slate-50/20 text-left pl-6 border-r">
                          <div class="max-w-[850px] border border-slate-200 rounded shadow-xs overflow-visible bg-white my-1" @click.stop>
                            <table class="w-full text-left border-collapse text-xs table-fixed">
                              <colgroup>
                                <col style="width: 100px;" />
                                <col style="width: 200px;" />
                                <col style="width: 110px;" />
                                <col style="width: 110px;" />
                                <col style="width: 70px;" />
                                <col style="width: 100px;" />
                                <col style="width: 110px;" />
                                <col style="width: 80px;" />
                              </colgroup>
                              <thead>
                                <tr class="bg-slate-100 text-[#000000D9] font-semibold text-xs border-b border-slate-200 select-none">
                                  <th class="p-2 border-r border-slate-200 text-center align-middle border">Ngày</th>
                                  <th class="p-2 border-r border-slate-200 text-center align-middle border">Dịch Vụ</th>
                                  <th class="p-2 border-r border-slate-200 text-center align-middle border">Mã Giá Phòng</th>
                                  <th class="p-2 border-r border-slate-200 text-center align-middle border">Tăng/Giảm Giá</th>
                                  <th class="p-2 border-r border-slate-200 text-center align-middle border">Số Lượng</th>
                                  <th class="p-2 border-r border-slate-200 text-center align-middle border">Đơn Giá</th>
                                  <th class="p-2 border-r border-slate-200 text-center align-middle border">Thành Tiền</th>
                                  <th class="p-2 text-center align-middle border-r border-slate-200 border">GIT/FIT</th>
                                </tr>
                              </thead>
                              <tbody>
                                <tr 
                                  v-for="svc in getRoomDisplayServices(room)" 
                                  :key="svc.id" 
                                  class="border-b border-slate-100 hover:bg-slate-50/80 text-[#000000D9] font-normal text-xs"
                                >
                                  <td class="p-2 border-slate-100">{{ formatDateVi(svc.service_date) }}</td>
                                  <td class="p-2 border-slate-100 text-[#000000D9] font-normal">{{ svc.service_name }}</td>
                                  <td class="p-2 border-slate-100 text-slate-400 italic">—</td>
                                  <td class="p-2 border-slate-100 text-center relative">
                                    <template v-if="isRoomChargeService(svc) && !isChildBreakfastService(svc)">
                                      <div 
                                        v-if="isEditing && isNightRateEditable(room, svc)"
                                        @click.stop="toggleServiceDiscountPopover(room, svc)"
                                        class="border border-slate-300 rounded px-1.5 py-0.5 text-slate-700 shadow-2xs text-[11px] flex items-center justify-between cursor-pointer bg-white mx-auto max-w-[95px] select-none hover:border-sky-400"
                                        :title="getServiceDiscountLabel(room, svc)"
                                      >
                                        <span class="font-bold text-[10px] truncate min-w-0" :class="getServiceDiscountObj(room, svc).discountValue ? 'text-sky-600' : 'text-slate-500'">
                                          {{ getServiceDiscountLabel(room, svc) }}
                                        </span>
                                        <i class="fa-solid fa-calculator text-slate-400 text-[10px] shrink-0 ml-1"></i>
                                      </div>
                                      <span v-else class="text-[10px] font-bold" :class="getServiceDiscountObj(room, svc).discountValue ? 'text-sky-600' : 'text-slate-500'">
                                        {{ getServiceDiscountLabel(room, svc) }}
                                      </span>

                                      <!-- Popover UI for Service/Night -->
                                      <div 
                                        v-if="activeServiceDiscountKey === `${room.id}_${svc.id || cleanDateStr(svc.service_date)}`" 
                                        @click.stop
                                        class="absolute left-1/2 -translate-x-1/2 bottom-full mb-1.5 z-[9999] bg-white border border-slate-200 rounded-lg p-2.5 shadow-xl flex flex-col gap-2 w-[185px] pointer-events-auto text-left"
                                      >
                                        <!-- Toggle Tăng/Giảm -->
                                        <div class="flex items-center gap-1.5 select-none">
                                          <button 
                                            type="button"
                                            @click.stop="getServiceDiscountObj(room, svc).discountType = 'up'; calculateNightAdjustedPrice(room, svc)"
                                            class="flex-1 py-1 rounded text-[10px] font-extrabold cursor-pointer border transition-colors flex items-center justify-center gap-1"
                                            :style="{ minHeight: '26px' }"
                                            :class="getServiceDiscountObj(room, svc).discountType === 'up' ? 'bg-sky-100 text-sky-700 border-sky-300' : 'bg-slate-50 text-slate-400 border-slate-200 hover:bg-slate-100'"
                                          >
                                            <i class="fa-solid fa-angles-up text-emerald-500"></i>
                                            <span>Tăng</span>
                                          </button>
                                          <button 
                                            type="button"
                                            @click.stop="getServiceDiscountObj(room, svc).discountType = 'down'; calculateNightAdjustedPrice(room, svc)"
                                            class="flex-1 py-1 rounded text-[10px] font-extrabold cursor-pointer border transition-colors flex items-center justify-center gap-1"
                                            :style="{ minHeight: '26px' }"
                                            :class="getServiceDiscountObj(room, svc).discountType === 'down' ? 'bg-sky-100 text-sky-700 border-sky-300' : 'bg-slate-50 text-slate-400 border-slate-200 hover:bg-slate-100'"
                                          >
                                            <i class="fa-solid fa-angles-down text-rose-500"></i>
                                            <span>Giảm</span>
                                          </button>
                                        </div>
                                        
                                        <!-- Input and unit toggle -->
                                        <div class="flex items-center gap-1.5">
                                          <div class="relative flex-1 border border-slate-300 rounded bg-white shadow-sm flex items-center h-[26px]">
                                            <input 
                                              type="text"
                                              :value="getServiceDiscountObj(room, svc).discountUnit === 'percent' ? getServiceDiscountObj(room, svc).discountValue : formatCurrencyInput(getServiceDiscountObj(room, svc).discountValue)"
                                              @input="e => { 
                                                const disc = getServiceDiscountObj(room, svc); 
                                                disc.discountValue = disc.discountUnit === 'percent' ? Number(e.target.value.replace(/[^\d]/g, '')) || 0 : cleanCurrencyValue(e.target.value); 
                                                calculateNightAdjustedPrice(room, svc) 
                                              }"
                                              @focus="e => e.target.select()"
                                              class="w-full text-right px-1.5 focus:outline-none text-xs bg-transparent border-none outline-none font-normal text-[#000000D9]"
                                            />
                                          </div>
                                          <label class="relative inline-flex items-center cursor-pointer select-none">
                                            <input 
                                              type="checkbox" 
                                              :checked="getServiceDiscountObj(room, svc).discountUnit === 'percent'" 
                                              @change="e => { 
                                                const disc = getServiceDiscountObj(room, svc); 
                                                disc.discountUnit = e.target.checked ? 'percent' : 'amount'; 
                                                calculateNightAdjustedPrice(room, svc) 
                                              }"
                                              class="sr-only peer"
                                            />
                                            <div class="w-11 h-[20px] bg-slate-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-[20px] after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-[16px] after:w-[16px] after:transition-all peer-checked:bg-sky-500"></div>
                                            <span 
                                              class="absolute text-[8px] font-black pointer-events-none select-none transition-all"
                                              :class="getServiceDiscountObj(room, svc).discountUnit === 'percent' ? 'left-[6px] text-white' : 'right-[7px] text-slate-500'"
                                            >
                                              {{ getServiceDiscountObj(room, svc).discountUnit === 'percent' ? '%' : 'VND' }}
                                            </span>
                                          </label>
                                        </div>
                                        
                                        <!-- Price summary preview -->
                                        <div class="text-[10px] text-slate-500 border-t border-slate-100 pt-1.5 mt-0.5 flex flex-col gap-0.5 select-none">
                                          <div class="flex justify-between"><span>Giá gốc:</span><span class="font-bold">{{ formatCurrencyInput(getServiceDiscountObj(room, svc).baseRate) }}đ</span></div>
                                          <div class="flex justify-between"><span>Giá mới:</span><span class="font-bold text-sky-600">{{ formatCurrencyInput(getNightAdjustedPrice(room, svc)) }}đ</span></div>
                                        </div>
                                        <button 
                                          type="button" 
                                          @click.stop="closeDiscountPopover(room, svc)" 
                                          class="w-full mt-1 py-1 rounded bg-sky-600 hover:bg-sky-700 text-white text-[11px] font-bold text-center cursor-pointer transition-colors shadow-2xs"
                                        >
                                          Xong
                                        </button>
                                      </div>
                                    </template>
                                    <span v-else class="text-slate-400 italic">—</span>
                                  </td>
                                  <td class="p-2 border-slate-100 text-center text-[#000000D9] font-normal text-xs">{{ svc.quantity !== undefined && svc.quantity !== null ? Number(svc.quantity) : 1 }}</td>
                                  <td class="p-2 border-slate-100 text-right">
                                    <input 
                                      v-if="isEditing && isNightRateEditable(room, svc)"
                                      type="text"
                                      :value="formatCurrencyInput(svc.rate)"
                                      @input="e => { formatCurrencyLive(e); if (!isChildBreakfastDetailRow(svc)) handleServiceRateChange(room, svc, cleanCurrencyValue(e.target.value)) }"
                                      @change="e => { if (isChildBreakfastDetailRow(svc)) handleInlineServiceRateChange(room, svc, cleanCurrencyValue(e.target.value)) }"
                                      @blur="e => { e.target.value = formatCurrencyInput(svc.rate) }"
                                      @focus="e => { if (cleanCurrencyValue(e.target.value) === 0) e.target.value = ''; e.target.select() }"
                                      class="w-full text-right font-normal text-[#000000D9] bg-white border border-slate-300 rounded px-1.5 py-0.5 text-xs focus:outline-none focus:ring-1 focus:ring-sky-500 shadow-2xs"
                                    />
                                    <span v-else class="font-normal text-[#000000D9] text-xs" :title="nightRateLockTitle(room, svc)" data-testid="night-rate-locked">
                                      {{ (Number(svc.rate) || 0).toLocaleString('en-US') }}
                                    </span>
                                  </td>
                                  <td class="p-2 border-slate-100 text-right text-[#000000D9] font-normal text-xs">{{ (Number(svc.quantity !== undefined && svc.quantity !== null ? svc.quantity : 1) * Number(svc.rate || 0)).toLocaleString('en-US') }}<div v-if="svc.pending_rate != null && Number(svc.pending_rate) !== Number(svc.billed_rate)" class="text-[10px] leading-tight text-amber-600" title="Giá mới chỉ áp dụng khi xóa bill ở màn hình hóa đơn và post lại">Bill đã chạy: {{ (Number(svc.quantity !== undefined && svc.quantity !== null ? svc.quantity : 1) * Number(svc.billed_rate || 0)).toLocaleString('en-US') }}</div></td>
                                  <td class="p-2 text-center border-slate-200">
                                    <div class="relative inline-flex items-center justify-center">
                                      <label class="relative inline-flex items-center cursor-pointer select-none gap-1.5 justify-center" :class="{ 'opacity-40 pointer-events-none': !isServiceDisplayEditable(svc) || (isInlineEditLocked && room.bookingRoomId) }" title="Bật/Tắt Gửi HĐ về Master (GIT) hoặc Phòng (FIT)">
                                        <input
                                          type="checkbox"
                                          :checked="!(Number(svc.is_room) === 1 || svc.is_room === true)"
                                          @change="e => handleServiceIsRoomToggle(room, svc, !e.target.checked)"
                                          :disabled="!isServiceDisplayEditable(svc) || (isInlineEditLocked && !!room.bookingRoomId)"
                                          class="sr-only peer"
                                        />
                                        <div class="w-8 h-4 bg-slate-300 rounded-full peer peer-checked:bg-sky-500 after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-3 after:w-3 after:transition-all peer-checked:after:translate-x-4 shadow-2xs"></div>
                                        <span class="text-xs font-semibold uppercase min-w-[32px] text-left" :class="(Number(svc.is_room) === 1 || svc.is_room === true) ? 'text-slate-500' : 'text-sky-600'">
                                          {{ (Number(svc.is_room) === 1 || svc.is_room === true) ? 'FIT' : 'GIT' }}
                                        </span>
                                      </label>
                                    </div>
                                  </td>
                                </tr>
                              </tbody>
                            </table>
                          </div>
                        </td>
                      </tr>
                    </template>
                  </template>
                </template><!-- end v-for typeName -->
                </template><!-- end v-if="!hasStatusGroups" MODE A -->

                <!-- ===== MODE B: Mixed check-in/booked → status group → room type sub-group ===== -->
                <template v-else>
                  <template v-for="statusGroup in groupedRoomsNested" :key="statusGroup.statusName">
                    <!-- Status Section Header (e.g. "Đang ở", "Đã đặt") -->
                    <tr 
                      class="border-b font-bold h-8 cursor-pointer select-none"
                      :class="statusGroup.statusOrder === 3 ? 'bg-[#fbd9ee] border-pink-300 text-pink-900 font-extrabold' : statusGroup.statusOrder === 1 ? 'bg-blue-200 border-blue-300 text-blue-950' : [2, 4].includes(statusGroup.statusOrder) ? 'bg-[#d8dee8] border-slate-300 text-slate-800' : 'bg-[#dbeafe]/60 border-blue-200 text-blue-900'"
                      @click="toggleGroupCollapse('status_' + statusGroup.statusName)"
                    >
                      <td class="p-2 text-center" :class="statusGroup.statusOrder === 3 ? 'bg-[#fbd9ee] border-pink-300' : statusGroup.statusOrder === 1 ? 'bg-blue-200 border-blue-300' : [2, 4].includes(statusGroup.statusOrder) ? 'bg-[#d8dee8] border-slate-300' : 'bg-[#dbeafe]/60 border-blue-200'" @click.stop>
                        <button 
                          @click="toggleGroupCollapse('status_' + statusGroup.statusName)" 
                          class="w-5 h-5 flex items-center justify-center rounded text-white font-bold select-none cursor-pointer border-none"
                          :class="statusGroup.statusOrder === 3 ? 'bg-pink-600 hover:bg-pink-700' : [2, 4].includes(statusGroup.statusOrder) ? 'bg-slate-500 hover:bg-slate-600' : 'bg-blue-400 hover:bg-blue-500'"
                          style="font-size: 13px; line-height: 1;"
                        >
                          {{ collapsedSections['status_' + statusGroup.statusName] ? '+' : '−' }}
                        </button>
                      </td>
                      <td class="p-2 text-center" :class="statusGroup.statusOrder === 3 ? 'bg-[#fbd9ee] border-pink-300' : statusGroup.statusOrder === 1 ? 'bg-blue-200 border-blue-300' : [2, 4].includes(statusGroup.statusOrder) ? 'bg-[#d8dee8] border-slate-300' : 'bg-[#dbeafe]/60 border-blue-200'" @click.stop>
                        <input 
                          type="checkbox" 
                          :checked="statusGroup.typeGroups.flatMap(g => g.rooms).length > 0 && statusGroup.typeGroups.flatMap(g => g.rooms).every(r => selectedRows.includes(r.id))" 
                          @change="e => handleSelectAllInGroup(statusGroup.typeGroups.flatMap(g => g.rooms), e.target.checked)" 
                        />
                      </td>
                      <td :colspan="columns.filter(c => c.visible).length + 3" class="p-2 font-bold text-xs uppercase tracking-wider" :class="statusGroup.statusOrder === 3 ? 'bg-[#fbd9ee] text-pink-900 font-black' : statusGroup.statusOrder === 1 ? 'bg-blue-200 text-blue-950' : [2, 4].includes(statusGroup.statusOrder) ? 'bg-[#d8dee8] text-slate-800' : 'bg-[#dbeafe]/60 text-blue-900'">
                        Tình trạng: {{ statusGroup.statusName }} ({{ statusGroup.typeGroups.reduce((acc, curr) => acc + curr.rooms.length, 0) }})
                      </td>
                      <td class="sticky-shadow-left z-10" :class="statusGroup.statusOrder === 3 ? 'bg-[#f7c9e4]' : statusGroup.statusOrder === 1 ? 'bg-blue-300' : [2, 4].includes(statusGroup.statusOrder) ? 'bg-[#cfd6e0]' : 'bg-[#bfdbfe]'"></td>
                    </tr>

                    <!-- Room-type sub-groups within this status section -->
                    <template v-if="!collapsedSections['status_' + statusGroup.statusName]">
                      <template v-for="group in statusGroup.typeGroups" :key="group.typeName">
                        <!-- Sub-group Header (Room Type) -->
                        <tr 
                          class="bg-slate-50/70 border-b border-slate-200 font-bold h-8 text-[#000000D9] cursor-pointer select-none"
                          @click="toggleGroupCollapse(statusGroup.statusName + '_' + group.typeName)"
                        >
                          <td class="p-2 border-slate-200 text-center bg-slate-100/10"></td>
                          <td class="p-2 border-slate-200 text-center" @click.stop>
                            <button 
                              @click="toggleGroupCollapse(statusGroup.statusName + '_' + group.typeName)" 
                              class="w-5 h-5 flex items-center justify-center rounded bg-[#8cc3f3] hover:bg-[#6baae6] text-white font-bold select-none cursor-pointer border-none"
                              style="font-size: 13px; line-height: 1;"
                            >
                              {{ collapsedSections[statusGroup.statusName + '_' + group.typeName] ? '+' : '−' }}
                            </button>
                          </td>
                          <td class="p-2 border-slate-200 text-center" @click.stop>
                            <input 
                              type="checkbox" 
                              :checked="group.rooms.length > 0 && group.rooms.every(r => selectedRows.includes(r.id))" 
                              @change="e => handleSelectAllInGroup(group.rooms, e.target.checked)" 
                            />
                          </td>
                          <td :colspan="columns.filter(c => c.visible).length + 2" class="p-2 text-gray-700 font-bold text-xs uppercase tracking-wider pl-4">
                            {{ group.typeName }} ({{ group.rooms.length }})
                          </td>
                          <td class="bg-[#e2e8f0] sticky-shadow-left z-10"></td>
                        </tr>

                        <!-- Rooms within this sub-group -->
                        <template v-if="!collapsedSections[statusGroup.statusName + '_' + group.typeName]">
                          <template v-for="(room, idx) in group.rooms" :key="room.id">
                            <tr 
                              class="border-b border-slate-200 hover:bg-sky-50/30 transition-colors h-9 group cursor-pointer text-[#000000D9]"
                              :class="[
                                selectedRows.includes(room.id) ? 'bg-sky-50/60 ring-1 ring-inset ring-sky-200' : '',
                                (Number(room.bookingRoomStatus) === 3 || Number(room.bookingRoomStatus) === 100) ? 'cancelled-room text-red-700 bg-red-50/40 font-medium' : '',
                                isRoomEditLocked(room) ? 'pointer-events-none opacity-60' : ''
                              ]"
                              :title="isRoomEditLocked(room) ? 'Phòng đã phát sinh, không được chỉnh sửa' : ''"
                              @click="handleRowSelect(room.id)"
                            >
                              <td class="p-2 border-slate-200 text-center bg-slate-100/10"></td>
                              <td class="p-2 border-slate-200 text-center bg-slate-100/10"></td>
                              <td class="p-2 border-slate-200 text-center" @click.stop>
                                <button 
                                  @click="toggleRoomExpand(room)"
                                  class="w-5 h-5 flex items-center justify-center rounded transition-colors text-white font-bold select-none cursor-pointer"
                                  :class="expandedRooms.includes(room.id) ? 'bg-[#ff9e3b] hover:bg-[#e08422]' : 'bg-[#8cc3f3] hover:bg-[#6baae6]'"
                                  style="font-size: 13px; line-height: 1;"
                                >
                                  {{ expandedRooms.includes(room.id) ? '−' : '+' }}
                                </button>
                              </td>
                              <td class="p-2 border-slate-200 text-center" @click.stop>
                                <input type="checkbox" :checked="selectedRows.includes(room.id)" @change="handleRowSelect(room.id)" />
                              </td>
                              <td class="p-2 border-slate-200 text-center text-gray-500 font-semibold bg-slate-50/30">{{ idx + 1 }}</td>
                              <td v-for="col in columns.filter(c => c.visible)" 
                                  :key="col.key" 
                                  class="p-2 border-r border-slate-200" 
                                  :class="[col.center ? 'text-center' : '', col.right ? 'text-right' : '']"
                              >
                                <template v-if="col.key === 'type'">
                                  <select 
                                    v-if="isEditing" 
                                    v-model="room.roomClassId" 
                                    @focus="room._oldClassId = room.roomClassId" 
                                    @change="handleRoomClassChange(room, room._oldClassId)" 
                                    class="bg-white border border-slate-300 rounded px-1 py-0.5 text-xs w-full font-normal text-[#000000D9] focus:outline-none cursor-pointer"
                                  >
                                    <option v-for="rc in roomClasses" :key="rc.id" :value="rc.id">{{ rc.name }}</option>
                                  </select>
                                  <span v-else class="text-[#000000D9] font-normal text-xs truncate block w-full" :title="room.type">{{ room.type }}</span>
                                </template>
                                <template v-else-if="col.key === 'shape'">
                                  <select 
                                    v-if="isEditing" 
                                    :value="getRoomFormId(room)" 
                                    @change="handleRoomFormChange(room, $event.target.value)" 
                                    class="bg-white border border-slate-300 rounded px-1 py-0.5 text-xs w-full font-normal text-[#000000D9] focus:outline-none cursor-pointer text-center"
                                  >
                                    <option v-for="rf in getAvailableFormsForRoom(room)" :key="rf.id" :value="rf.id">{{ rf.name }}</option>
                                  </select>
                                  <span v-else class="text-[#000000D9] font-normal text-xs">{{ room.shape }}</span>
                                </template>
                                <template v-else-if="col.key === 'roomNumber'">
                                  <div v-if="room.isDoNotMove" class="flex items-center justify-center gap-1.5 text-xs font-normal text-[#000000D9] bg-slate-100 border border-slate-200 rounded px-1.5 py-0.5 max-w-[95px] mx-auto select-none" title="Khóa chuyển phòng (Do Not Move)">
                                    <span>{{ room.roomNumber || '-' }}</span>
                                    <svg class="w-3 h-3 text-red-500 fill-current" viewBox="0 0 24 24">
                                      <rect x="3" y="11" width="18" height="11" rx="2" ry="2" fill="none" stroke="currentColor" stroke-width="2.5"></rect>
                                      <path d="M7 11V7a5 5 0 0 1 10 0v4" fill="none" stroke="currentColor" stroke-width="2.5"></path>
                                    </svg>
                                  </div>
                                  <div
                                    v-else-if="isEditing && isActiveTabWithoutAvailability"
                                    class="flex items-center justify-center text-xs font-normal text-slate-400 bg-slate-100 border border-slate-200 rounded w-full h-[32px] cursor-not-allowed select-none"
                                    title="Tình trạng đăng ký không giữ phòng nên không gán số phòng"
                                    data-testid="room-number-locked"
                                  >
                                    {{ room.roomNumber || '-' }}
                                  </div>
                                  <select 
                                    v-else-if="isEditing" 
                                    v-model="room.roomNumber" 
                                    @focus="loadVacantRoomsForRoom(room)"
                                    class="bg-white border border-slate-300 rounded px-1 text-xs w-full font-normal focus:outline-none text-center cursor-pointer h-[32px]"
                                  >
                                    <option value="">Chọn phòng</option>
                                    <option v-if="room.roomNumber" :value="room.roomNumber">{{ room.roomNumber }}</option>
                                    <option 
                                      v-for="vRoom in getVacantRoomsList(room)" 
                                      :key="vRoom.room_number" 
                                      :value="vRoom.room_number"
                                    >
                                      {{ vRoom.room_number }}
                                    </option>
                                  </select>
                                  <span v-else class="text-[#000000D9] font-semibold text-xs">{{ room.roomNumber || '-' }}</span>
                                </template>
                                <template v-else-if="col.key === 'checkIn'">
                                  <div v-if="isEditing" class="w-[115px] mx-auto" @click.stop>
                                    <SingleDatePicker
                                      v-model="room.checkIn"
                                      :min-date="activeTab?.checkIn || ''"
                                      :max-date="activeTab?.checkOut || ''"
                                      :start-date="room.checkIn || activeTab?.checkIn || systemDate"
                                      @change="handleRowDateChangeInline(room)"
                                      placeholder="dd/mm/yyyy"
                                      four-digit-year
                                      input-class="!h-[32px] !px-1.5 !text-xs !rounded !border-slate-300 font-normal text-[#000000D9] bg-white text-center"
                                    />
                                  </div>
                                  <span v-else class="text-[#000000D9] font-normal text-xs">{{ formatDateVi(room.checkIn) }}</span>
                                </template>
                                <template v-else-if="col.key === 'checkOut'">
                                  <div v-if="isEditing" class="w-[115px] mx-auto" @click.stop :title="room.hourly ? 'Phòng đang bật ở theo giờ: ngày đi luôn bằng ngày đến' : ''">
                                    <SingleDatePicker
                                      v-model="room.checkOut"
                                      :min-date="room.checkIn || activeTab?.checkIn || ''"
                                      :max-date="activeTab?.checkOut || ''"
                                      :start-date="room.checkOut || activeTab?.checkOut || systemDate"
                                      :disabled="!!room.hourly"
                                      @change="handleRowDateChangeInline(room)"
                                      placeholder="dd/mm/yyyy"
                                      four-digit-year
                                      input-class="!h-[32px] !px-1.5 !text-xs !rounded !border-slate-300 font-normal text-[#000000D9] bg-white text-center"
                                    />
                                  </div>
                                  <span v-else class="text-[#000000D9] font-normal text-xs">{{ formatDateVi(room.checkOut) }}</span>
                                </template>
                                <template v-else-if="col.key === 'nights'">
                                  <input 
                                    v-if="isEditing" 
                                    type="number" 
                                    v-model.number="room.nights" 
                                    min="0"
                                    :disabled="!!room.hourly"
                                    @input="handleRowNightsChangeInline(room)"
                                    @click.stop
                                    class="border border-slate-300 rounded px-1 text-xs w-[50px] font-normal focus:outline-none text-center bg-white mx-auto block h-[32px]" 
                                  />
                                  <span v-else class="text-[#000000D9] font-normal text-xs">{{ room.nights }}</span>
                                </template>
                                <template v-else-if="col.key === 'price'">
                                  <input 
                                    v-if="isEditing" 
                                    type="text" 
                                    :value="formatCurrencyInput(room.price)" 
                                    :disabled="isRoomPriceDisabled(room)"
                                    @input="e => handleRoomPriceChange(room, e.target.value)"
                                    @focus="e => e.target.select()"
                                    class="border rounded px-1.5 text-xs w-full font-normal focus:outline-none text-right h-[32px]" 
                                    :class="isRoomPriceDisabled(room) ? 'bg-slate-100 cursor-not-allowed text-slate-400 border-slate-200' : 'bg-white border-slate-300 text-[#000000D9]'"
                                  />
                                  <span v-else class="text-[#000000D9] font-normal text-xs">{{ formatCurrencyInput(room.price) }}</span>
                                </template>
                                <template v-else-if="col.key === 'rateCode'">
                                  <select 
                                    v-if="isEditing" 
                                    v-model="room.rateCode" 
                                    @change="handleRoomRateCodeChange(room, $event.target.value)"
                                    class="bg-white border border-slate-300 rounded px-1.5 text-xs w-full focus:outline-none truncate h-[32px]"
                                    :class="room.rateCode ? 'font-normal text-[#000000D9]' : 'font-normal text-[#A8B0BF]'"
                                  >
                                    <option value="">Chọn giá phòng</option>
                                    <option v-for="rc in activeRoomRateCodes" :key="rc.id" :value="rc.Ma">{{ rc.Ma }}</option>
                                  </select>
                                  <span v-else :class="room.rateCode && room.rateCode !== 'Vui lòng chọn giá phòng' ? 'text-[#000000D9] font-normal' : 'text-[#A8B0BF] font-normal'" class="truncate block w-full text-xs" :title="room.rateCode">
                                    {{ room.rateCode === 'Vui lòng chọn giá phòng' || !room.rateCode ? 'Chưa chọn giá' : room.rateCode }}
                                  </span>
                                </template>
                                <template v-else-if="col.key === 'adjustment'">
                                  <div v-if="isEditing" class="relative">
                                    <div 
                                      @click.stop="toggleRoomDiscountPopover(room)"
                                      class="w-full border border-slate-300 rounded px-1 py-0.5 text-slate-700 shadow-sm text-xs flex items-center justify-between cursor-pointer bg-white overflow-hidden"
                                      :title="getDiscountLabel(room)"
                                    >
                                      <span class="text-xs truncate min-w-0" :class="room.discountValue ? 'font-semibold text-sky-600' : 'font-normal text-[#A8B0BF]'">{{ getDiscountLabel(room) }}</span>
                                      <i class="fa-solid fa-calculator text-slate-400 text-[10px] shrink-0 ml-0.5"></i>
                                    </div>
                                    
                                    <!-- Popover UI for Room -->
                                    <div 
                                      v-if="activeRoomDiscountId === room.id" 
                                      @click.stop
                                      class="absolute left-1/2 -translate-x-1/2 z-[9999] bg-white border border-slate-200 rounded-lg p-2.5 shadow-xl flex flex-col gap-2 w-[185px] pointer-events-auto"
                                      :class="idx < 2 ? 'top-full mt-1.5' : 'bottom-full mb-1.5'"
                                    >
                                      <!-- Toggle Tăng/Giảm -->
                                      <div class="flex items-center gap-1.5 select-none">
                                        <button 
                                          type="button"
                                          @click.stop="room.discountType = 'up'; calculateRoomAdjustedPrice(room)"
                                          class="flex-1 py-1 rounded text-[10px] font-extrabold cursor-pointer border transition-colors flex items-center justify-center gap-1"
                                          :style="{ minHeight: '26px' }"
                                          :class="room.discountType === 'up' ? 'bg-sky-100 text-sky-700 border-sky-300' : 'bg-slate-50 text-slate-400 border-slate-200 hover:bg-slate-100'"
                                        >
                                          <i class="fa-solid fa-angles-up text-emerald-500"></i>
                                          <span>Tăng</span>
                                        </button>
                                        <button 
                                          type="button"
                                          @click.stop="room.discountType = 'down'; calculateRoomAdjustedPrice(room)"
                                          class="flex-1 py-1 rounded text-[10px] font-extrabold cursor-pointer border transition-colors flex items-center justify-center gap-1"
                                          :style="{ minHeight: '26px' }"
                                          :class="room.discountType === 'down' ? 'bg-sky-100 text-sky-700 border-sky-300' : 'bg-slate-50 text-slate-400 border-slate-200 hover:bg-slate-100'"
                                        >
                                          <i class="fa-solid fa-angles-down text-rose-500"></i>
                                          <span>Giảm</span>
                                        </button>
                                      </div>
                                      
                                      <!-- Input and unit toggle -->
                                      <div class="flex items-center gap-1.5">
                                        <div class="relative flex-1 border border-slate-300 rounded bg-white shadow-sm flex items-center h-[26px]">
                                          <input 
                                            type="text"
                                            :value="room.discountUnit === 'percent' ? room.discountValue : formatCurrencyInput(room.discountValue)"
                                            @input="e => { room.discountValue = room.discountUnit === 'percent' ? Number(e.target.value.replace(/[^\d]/g, '')) || 0 : cleanCurrencyValue(e.target.value); calculateRoomAdjustedPrice(room) }"
                                            @focus="e => e.target.select()"
                                            class="w-full text-right px-1.5 focus:outline-none text-xs bg-transparent border-none outline-none font-normal text-[#000000D9]"
                                          />
                                        </div>
                                        <label class="relative inline-flex items-center cursor-pointer select-none">
                                          <input 
                                            type="checkbox" 
                                            :checked="room.discountUnit === 'percent'" 
                                            @change="e => { room.discountUnit = e.target.checked ? 'percent' : 'amount'; calculateRoomAdjustedPrice(room) }"
                                            class="sr-only peer"
                                          />
                                          <div class="w-11 h-[20px] bg-slate-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-[20px] after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-[16px] after:w-[16px] after:transition-all peer-checked:bg-sky-500"></div>
                                          <span 
                                            class="absolute text-[8px] font-black pointer-events-none select-none transition-all"
                                            :class="room.discountUnit === 'percent' ? 'left-[6px] text-white' : 'right-[7px] text-slate-500'"
                                          >
                                            {{ room.discountUnit === 'percent' ? '%' : 'VND' }}
                                          </span>
                                        </label>
                                      </div>
                                      
                                      <!-- Price summary preview -->
                                      <div class="text-[10px] text-slate-500 border-t border-slate-100 pt-1.5 mt-0.5 flex flex-col gap-0.5 select-none">
                                        <div class="flex justify-between"><span>Giá gốc:</span><span class="font-bold">{{ formatCurrencyInput(room.basePrice) }}đ</span></div>
                                        <div class="flex justify-between"><span>Giá mới:</span><span class="font-bold text-sky-600">{{ formatCurrencyInput(room.price) }}đ</span></div>
                                      </div>
                                    </div>
                                  </div>
                                  <span v-else class="text-xs" :class="room.discountValue ? 'font-semibold text-sky-600' : 'font-normal text-[#A8B0BF]'">{{ getDiscountLabel(room) }}</span>
                                </template>
                                <template v-else-if="col.key === 'guestName'">
                                  <input 
                                    v-if="isEditing" 
                                    type="text" 
                                    v-model="room.guestName" 
                                    class="bg-white border border-slate-300 rounded px-1.5 h-[32px] text-xs w-full font-normal text-[#000000D9] focus:outline-none" 
                                  />
                                  <span v-else class="text-[#000000D9] font-normal text-xs">{{ room.guestName }}</span>
                                </template>
                                <template v-else-if="col.key === 'adults'">
                                  <div v-if="isEditing" class="relative w-full min-w-[35px] max-w-[50px] mx-auto border border-slate-300 rounded-md h-[32px] bg-white shadow-sm flex items-center" @click.stop>
                                    <input 
                                      type="number" 
                                      v-model.number="room.adults" 
                                      min="1" 
                                      @input="syncRoomToAllocation(room)" 
                                      @focus="$event.target.select()" 
                                      class="w-full text-center pr-3 focus:outline-none text-xs text-[#000000D9] bg-transparent border-none outline-none [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none"
                                    />
                                    <div class="flex flex-col text-slate-800 absolute right-1 top-0 bottom-0 justify-center items-center w-3 select-none">
                                      <button @click.prevent="room.adults++; syncRoomToAllocation(room)" class="hover:text-black leading-[0.6] outline-none border-none bg-transparent cursor-pointer p-0"><i class="fa-solid fa-caret-up text-[9px]"></i></button>
                                      <button @click.prevent="room.adults > 1 ? (room.adults--, syncRoomToAllocation(room)) : null" class="hover:text-black leading-[0.6] outline-none border-none bg-transparent cursor-pointer p-0"><i class="fa-solid fa-caret-down text-[9px]"></i></button>
                                    </div>
                                  </div>
                                  <span v-else class="text-[#000000D9] font-normal text-xs">{{ room.adults }}</span>
                                </template>
                                <template v-else-if="col.key === 'babies'">
                                  <div v-if="isEditing" class="relative w-full min-w-[35px] max-w-[50px] mx-auto border border-slate-300 rounded-md h-[32px] bg-white shadow-sm flex items-center" @click.stop>
                                    <input 
                                      type="number" 
                                      v-model.number="room.babies" 
                                      min="0" 
                                      @input="syncRoomToAllocation(room)" 
                                      @focus="$event.target.select()" 
                                      class="w-full text-center pr-3 focus:outline-none text-xs text-[#000000D9] bg-transparent border-none outline-none [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none"
                                    />
                                    <div class="flex flex-col text-slate-800 absolute right-1 top-0 bottom-0 justify-center items-center w-3 select-none">
                                      <button @click.prevent="room.babies++; syncRoomToAllocation(room)" class="hover:text-black leading-[0.6] outline-none border-none bg-transparent cursor-pointer p-0"><i class="fa-solid fa-caret-up text-[9px]"></i></button>
                                      <button @click.prevent="room.babies > 0 ? (room.babies--, syncRoomToAllocation(room)) : null" class="hover:text-black leading-[0.6] outline-none border-none bg-transparent cursor-pointer p-0"><i class="fa-solid fa-caret-down text-[9px]"></i></button>
                                    </div>
                                  </div>
                                  <span v-else class="text-[#000000D9] font-normal text-xs">{{ room.babies }}</span>
                                </template>
                                <template v-else-if="col.key === 'children'">
                                  <div v-if="isEditing" class="relative w-full min-w-[35px] max-w-[50px] mx-auto border border-slate-300 rounded-md h-[32px] bg-white shadow-sm flex items-center" @click.stop>
                                    <input 
                                      type="number" 
                                      v-model.number="room.children" 
                                      min="0" 
                                      @input="syncRoomToAllocation(room)" 
                                      @focus="$event.target.select()" 
                                      class="w-full text-center pr-3 focus:outline-none text-xs text-[#000000D9] bg-transparent border-none outline-none [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none"
                                    />
                                    <div class="flex flex-col text-slate-800 absolute right-1 top-0 bottom-0 justify-center items-center w-3 select-none">
                                      <button @click.prevent="room.children++; syncRoomToAllocation(room)" class="hover:text-black leading-[0.6] outline-none border-none bg-transparent cursor-pointer p-0"><i class="fa-solid fa-caret-up text-[9px]"></i></button>
                                      <button @click.prevent="room.children > 0 ? (room.children--, syncRoomToAllocation(room)) : null" class="hover:text-black leading-[0.6] outline-none border-none bg-transparent cursor-pointer p-0"><i class="fa-solid fa-caret-down text-[9px]"></i></button>
                                    </div>
                                  </div>
                                  <span v-else class="text-[#000000D9] font-normal text-xs">{{ room.children }}</span>
                                </template>
                                <template v-else-if="col.key === 'childBreakfast'">
                                  <button v-if="!isEditing" @click.stop="openChildBreakfastModal(room)" class="h-7 px-3 border border-sky-200 hover:border-sky-300 bg-sky-50 text-sky-700 rounded text-xs font-semibold cursor-pointer shadow-2xs inline-flex items-center justify-center">Chi tiết</button>
                                </template>
                                <template v-else-if="col.key === 'breakfast'">
                                  <label class="relative inline-flex items-center cursor-pointer scale-75" @click.stop>
                                    <input type="checkbox" v-model="room.breakfast" class="sr-only peer" :disabled="!isEditing" @change="syncRoomToAllocation(room)">
                                    <div class="w-8 h-4 bg-slate-300 border border-slate-400/80 rounded-full peer peer-checked:bg-blue-500 peer-checked:border-blue-600 after:content-[''] after:absolute after:top-[1px] after:left-[1px] after:bg-white after:rounded-full after:h-3 after:w-3 after:transition-all peer-checked:after:translate-x-4"></div>
                                  </label>
                                </template>
                                <template v-else-if="col.key === 'upgrade'">
                                  <select v-model="room.upgradeClassId" @click.stop class="w-full border border-slate-300 rounded-md h-[32px] pl-1.5 pr-4 appearance-none focus:outline-none text-[#000000D9] bg-white shadow-sm cursor-pointer text-xs">
                                    <option :value="null" disabled>Chọn hạng</option>
                                    <option v-for="rc in roomClasses" :key="rc.id" :value="rc.id">{{ rc.code }}</option>
                                  </select>
                                </template>
                                <template v-else-if="col.key === 'extraBed'">
                                  <div v-if="isEditing" class="relative w-full min-w-[45px] max-w-[55px] mx-auto border border-slate-300 rounded-md h-[32px] bg-white shadow-sm flex items-center" @click.stop>
                                    <input 
                                      type="number" 
                                      v-model.number="room.extraBedQty" 
                                      min="0"
                                      max="10"
                                      @input="handleInlineExtraBedQtyChange(room)"
                                      @focus="$event.target.select()"
                                      class="w-full text-center pr-3 focus:outline-none text-xs font-semibold text-[#000000D9] bg-transparent border-none outline-none [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none"
                                    />
                                    <div class="flex flex-col text-slate-800 absolute right-1 top-0 bottom-0 justify-center items-center w-3 select-none">
                                      <button @click.prevent="stepExtraBedQty(room, 1)" class="hover:text-black leading-[0.6] outline-none border-none bg-transparent cursor-pointer p-0" title="Tăng số lượng"><i class="fa-solid fa-caret-up text-[9px]"></i></button>
                                      <button @click.prevent="stepExtraBedQty(room, -1)" class="hover:text-black leading-[0.6] outline-none border-none bg-transparent cursor-pointer p-0" title="Giảm số lượng"><i class="fa-solid fa-caret-down text-[9px]"></i></button>
                                    </div>
                                  </div>
                                  <div v-else class="flex items-center justify-center gap-1">
                                    <span class="font-bold text-[#000000D9] text-xs">{{ getRoomExtraBedQty(room) }}</span>
                                    <button @click.stop="openExtraBedModal(room)" class="h-7 px-3 border border-sky-200 hover:border-sky-300 bg-sky-50 text-sky-700 rounded text-xs font-semibold cursor-pointer shadow-2xs inline-flex items-center justify-center">
                                      <span>Chi tiết</span>
                                    </button>
                                  </div>
                                </template>
                                <template v-else-if="col.key === 'extraBedPrice'">
                                  <div v-if="isEditing" class="relative w-full border border-slate-300 rounded-md h-[32px] bg-white shadow-sm flex items-center" @click.stop>
                                    <input 
                                      type="text" 
                                      :value="formatCurrencyInput(room.extraBedPrice)"
                                      @input="e => { room.extraBedPrice = cleanCurrencyValue(e.target.value); handleInlineExtraBedRateChange(room) }"
                                      @focus="e => e.target.select()"
                                      class="w-full h-full text-right pr-4 pl-1 text-xs font-normal text-[#000000D9] bg-transparent border-none outline-none focus:outline-none"
                                    />
                                    <div class="flex flex-col text-slate-800 absolute right-1 top-0 bottom-0 justify-center items-center w-3 select-none">
                                      <button @click.prevent="stepExtraBedPrice(room, 50000)" class="hover:text-black leading-[0.6] outline-none border-none bg-transparent cursor-pointer p-0" title="+50,000"><i class="fa-solid fa-caret-up text-[9px]"></i></button>
                                      <button @click.prevent="stepExtraBedPrice(room, -50000)" class="hover:text-black leading-[0.6] outline-none border-none bg-transparent cursor-pointer p-0" title="-50,000"><i class="fa-solid fa-caret-down text-[9px]"></i></button>
                                    </div>
                                  </div>
                                  <span v-else class="text-[#000000D9] font-normal text-xs" :title="`Tổng thêm giường: ${formatCurrencyInput(getRoomExtraBedTotal(room))}`">{{ getRoomExtraBedQty(room) > 0 ? formatCurrencyInput(room.extraBedPrice) : '' }}</span>
                                </template>
                                <template v-else-if="col.key === 'hourly'">
                                  <label class="relative inline-flex items-center scale-75" :class="isHourlyDisabled(room) ? 'cursor-not-allowed opacity-50' : 'cursor-pointer'">
                                    <input type="checkbox" v-model="room.hourly" class="sr-only peer" :disabled="isHourlyDisabled(room)" @change="handleHourlyToggle(room)">
                                    <div class="w-8 h-4 bg-slate-300 border border-slate-400/80 rounded-full peer peer-checked:bg-blue-500 peer-checked:border-blue-600 after:content-[''] after:absolute after:top-[1px] after:left-[1px] after:bg-white after:rounded-full after:h-3 after:w-3 after:transition-all peer-checked:after:translate-x-4"></div>
                                  </label>
                                </template>
                                <template v-else-if="col.key === 'specialRequests'">
                                  <button 
                                    @click.stop="openSpecialRequestsModal(room)" 
                                    class="px-2.5 py-1 border border-sky-200 hover:border-sky-300 bg-sky-50 text-sky-700 rounded text-xs font-semibold cursor-pointer max-w-[120px] truncate"
                                    :title="getRoomSpecialRequestsText(room)"
                                  >
                                    {{ getRoomSpecialRequestsText(room) }}
                                  </button>
                                </template>
                                <template v-else-if="col.key === 'arrivalTime'">
                                  <TimePicker24h 
                                    v-if="isEditing" 
                                    v-model="room.arrivalTime" 
                                    :default-time="standardCheckInTime"
                                    :disabled="!isEditing" 
                                  />
                                  <span v-else class="text-xs font-normal text-[#000000D9]">{{ formatTimeHHmm(room.arrivalTime) || standardCheckInTime }}</span>
                                </template>
                                <template v-else-if="col.key === 'hoursOut'">
                                  <TimePicker24h 
                                    v-if="isEditing" 
                                    v-model="room.hoursOut" 
                                    :default-time="standardCheckOutTime"
                                    :disabled="!isEditing" 
                                  />
                                  <span v-else class="text-xs font-normal text-[#000000D9]">{{ formatTimeHHmm(room.checkoutTime || room.hoursOut) || standardCheckOutTime }}</span>
                                </template>
                                <template v-else-if="col.key === 'isPreassigned'">
                                  <input 
                                    type="checkbox" 
                                    v-model="room.isPreassigned" 
                                    :disabled="!isEditing"
                                    class="rounded text-sky-500 focus:ring-sky-500 w-3.5 h-3.5 cursor-pointer inline-block"
                                  />
                                </template>
                                <template v-else-if="col.key === 'initialRoomClass'">
                                  <span class="text-[#000000D9] font-normal text-xs">{{ room.initialRoomClass || room.shape || '-' }}</span>
                                </template>
                                <template v-else-if="col.key === 'transferredFrom'">
                                  <span class="text-[#000000D9] font-normal text-xs">{{ room.transferredFrom || '-' }}</span>
                                </template>
                                <template v-else-if="col.key === 'roomStatus'">
                                  <select 
                                    v-if="isEditing" 
                                    v-model="room.roomStatus" 
                                    class="bg-white border border-slate-300 rounded px-1.5 h-[32px] text-xs w-full font-semibold focus:outline-none text-center"
                                  >
                                    <option value="Sạch">Sạch</option>
                                    <option value="Bẩn">Bẩn</option>
                                    <option value="Đang dọn">Đang dọn</option>
                                    <option value="Kiểm tra">Kiểm tra</option>
                                  </select>
                                  <span v-else 
                                        :class="{
                                          'text-green-600': room.roomStatus === 'Sạch',
                                          'text-rose-600': room.roomStatus === 'Bẩn',
                                          'text-amber-600': room.roomStatus === 'Đang dọn',
                                          'text-sky-600': room.roomStatus === 'Kiểm tra'
                                        }">
                                    {{ room.roomStatus || 'Sạch' }}
                                  </span>
                                </template>
                                <template v-else-if="col.key === 'allotmentCode'">
                                  <span class="text-[#000000D9] font-normal text-xs">{{ room.allotmentCode || '-' }}</span>
                                </template>
                                <template v-else-if="col.key === 'roomCode'">
                                  <span class="text-[#000000D9] font-normal text-xs">{{ room.roomCode || '-' }}</span>
                                </template>
                              </td>
                              <td class="p-2 text-right text-[#000000D9] font-semibold bg-[#f1f5f9] group-hover:bg-[#e2e8f0] sticky-shadow-left z-10" @click.stop>{{ (Number(room.total) || 0).toLocaleString('en-US') }}</td>
                            </tr>

                            <!-- Expanded Services Row (read-only for checked-in) -->
                            <tr v-if="expandedRooms.includes(room.id)" :key="`services-b-${room.id}`" class="bg-slate-50/30">
                              <td class="p-0 border-b border-slate-200 bg-slate-50/10"></td>
                              <td class="p-0 border-b border-slate-200 bg-slate-50/10"></td>
                              <td class="p-0 border-b border-slate-200 bg-slate-50/10"></td>
                              <td class="p-0 border-b border-slate-200 bg-slate-50/10"></td>
                              <td class="p-0 border-b border-slate-200 bg-slate-50/10"></td>
                              <td :colspan="columns.filter(c => c.visible).length + 1" class="p-3 border-b border-slate-200 bg-slate-50/20 text-left pl-6">
                                <div class="max-w-[850px] border border-slate-200 rounded shadow-xs overflow-visible bg-white my-1" @click.stop>
                                  <table class="w-full text-left border-collapse text-xs table-fixed">
                                     <colgroup>
                                       <col style="width: 95px;" />
                                       <col style="width: 180px;" />
                                       <col style="width: 110px;" />
                                       <col style="width: 70px;" />
                                       <col style="width: 105px;" />
                                       <col style="width: 110px;" />
                                       <col style="width: 80px;" />
                                     </colgroup>
                                     <thead>
                                       <tr class="bg-slate-100 text-[#000000D9] font-semibold text-xs border-b border-slate-200">
                                         <th class="p-2 border-r border-slate-200 text-center align-middle border">Ngày</th>
                                         <th class="p-2 border-r border-slate-200 text-center align-middle border">Dịch Vụ</th>
                                         <th class="p-2 border-r border-slate-200 text-center align-middle border">Tăng/Giảm Giá</th>
                                         <th class="p-2 border-r border-slate-200 text-center align-middle border">Số Lượng</th>
                                         <th class="p-2 border-r border-slate-200 text-center align-middle border">Đơn Giá</th>
                                         <th class="p-2 border-r border-slate-200 text-center align-middle border">Thành Tiền</th>
                                         <th class="p-2 text-center align-middle border-r border-slate-200 border">GIT/FIT</th>
                                       </tr>
                                     </thead>
                                    <tbody>
                                      <tr 
                                        v-for="svc in getRoomDisplayServices(room)" 
                                        :key="svc.id" 
                                        class="border-b border-slate-100 hover:bg-slate-50/80 text-[#000000D9] font-normal text-xs group"
                                      >
                                        <td class="p-2 border-slate-100">{{ formatDateVi(svc.service_date) }}</td>
                                        <td class="p-2 border-slate-100 text-[#000000D9] font-normal">{{ svc.service_name }}</td>
                                         <td class="p-2 border-slate-100 text-center relative">
                                           <template v-if="isRoomChargeService(svc) && !isChildBreakfastService(svc)">
                                             <div 
                                               v-if="isNightRateEditable(room, svc)"
                                               @click.stop="toggleServiceDiscountPopover(room, svc)"
                                               class="border border-slate-300 rounded px-1.5 py-0.5 text-slate-700 shadow-2xs text-[11px] flex items-center justify-between cursor-pointer bg-white mx-auto max-w-[95px] select-none hover:border-sky-400"
                                               :title="getServiceDiscountLabel(room, svc)"
                                             >
                                               <span class="font-bold text-[10px] truncate min-w-0" :class="getServiceDiscountObj(room, svc).discountValue ? 'text-sky-600' : 'text-slate-500'">
                                                 {{ getServiceDiscountLabel(room, svc) }}
                                               </span>
                                               <i class="fa-solid fa-calculator text-slate-400 text-[10px] shrink-0 ml-1"></i>
                                             </div>
                                             <span v-else class="text-[10px] font-bold" :class="getServiceDiscountObj(room, svc).discountValue ? 'text-sky-600' : 'text-slate-500'">
                                               {{ getServiceDiscountLabel(room, svc) }}
                                             </span>

                                             <!-- Popover UI for Service/Night -->
                                             <div 
                                               v-if="activeServiceDiscountKey === `${room.id}_${svc.id || cleanDateStr(svc.service_date)}`" 
                                               @click.stop
                                               class="absolute left-1/2 -translate-x-1/2 bottom-full mb-1.5 z-[9999] bg-white border border-slate-200 rounded-lg p-2.5 shadow-xl flex flex-col gap-2 w-[185px] pointer-events-auto text-left"
                                             >
                                               <!-- Toggle Tăng/Giảm -->
                                               <div class="flex items-center gap-1.5 select-none">
                                                 <button 
                                                   type="button"
                                                   @click.stop="getServiceDiscountObj(room, svc).discountType = 'up'; calculateNightAdjustedPrice(room, svc)"
                                                   class="flex-1 py-1 rounded text-[10px] font-extrabold cursor-pointer border transition-colors flex items-center justify-center gap-1"
                                                   :style="{ minHeight: '26px' }"
                                                   :class="getServiceDiscountObj(room, svc).discountType === 'up' ? 'bg-sky-100 text-sky-700 border-sky-300' : 'bg-slate-50 text-slate-400 border-slate-200 hover:bg-slate-100'"
                                                 >
                                                   <i class="fa-solid fa-angles-up text-emerald-500"></i>
                                                   <span>Tăng</span>
                                                 </button>
                                                 <button 
                                                   type="button"
                                                   @click.stop="getServiceDiscountObj(room, svc).discountType = 'down'; calculateNightAdjustedPrice(room, svc)"
                                                   class="flex-1 py-1 rounded text-[10px] font-extrabold cursor-pointer border transition-colors flex items-center justify-center gap-1"
                                                   :style="{ minHeight: '26px' }"
                                                   :class="getServiceDiscountObj(room, svc).discountType === 'down' ? 'bg-sky-100 text-sky-700 border-sky-300' : 'bg-slate-50 text-slate-400 border-slate-200 hover:bg-slate-100'"
                                                 >
                                                   <i class="fa-solid fa-angles-down text-rose-500"></i>
                                                   <span>Giảm</span>
                                                 </button>
                                               </div>
                                               
                                               <!-- Input and unit toggle -->
                                               <div class="flex items-center gap-1.5">
                                                 <div class="relative flex-1 border border-slate-300 rounded bg-white shadow-sm flex items-center h-[26px]">
                                                   <input 
                                                     type="text"
                                                     :value="getServiceDiscountObj(room, svc).discountUnit === 'percent' ? getServiceDiscountObj(room, svc).discountValue : formatCurrencyInput(getServiceDiscountObj(room, svc).discountValue)"
                                                     @input="e => { 
                                                       const disc = getServiceDiscountObj(room, svc); 
                                                       disc.discountValue = disc.discountUnit === 'percent' ? Number(e.target.value.replace(/[^\d]/g, '')) || 0 : cleanCurrencyValue(e.target.value); 
                                                       calculateNightAdjustedPrice(room, svc) 
                                                     }"
                                                     @focus="e => e.target.select()"
                                                     class="w-full text-right px-1.5 focus:outline-none text-xs bg-transparent border-none outline-none font-normal text-[#000000D9]"
                                                   />
                                                 </div>
                                                 <label class="relative inline-flex items-center cursor-pointer select-none">
                                                   <input 
                                                     type="checkbox" 
                                                     :checked="getServiceDiscountObj(room, svc).discountUnit === 'percent'" 
                                                     @change="e => { 
                                                       const disc = getServiceDiscountObj(room, svc); 
                                                       disc.discountUnit = e.target.checked ? 'percent' : 'amount'; 
                                                       calculateNightAdjustedPrice(room, svc) 
                                                     }"
                                                     class="sr-only peer"
                                                   />
                                                   <div class="w-11 h-[20px] bg-slate-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-[20px] after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-[16px] after:w-[16px] after:transition-all peer-checked:bg-sky-500"></div>
                                                   <span 
                                                     class="absolute text-[8px] font-black pointer-events-none select-none transition-all"
                                                     :class="getServiceDiscountObj(room, svc).discountUnit === 'percent' ? 'left-[6px] text-white' : 'right-[7px] text-slate-500'"
                                                   >
                                                     {{ getServiceDiscountObj(room, svc).discountUnit === 'percent' ? '%' : 'VND' }}
                                                   </span>
                                                 </label>
                                               </div>
                                               
                                               <!-- Price summary preview -->
                                               <div class="text-[10px] text-slate-500 border-t border-slate-100 pt-1.5 mt-0.5 flex flex-col gap-0.5 select-none">
                                                 <div class="flex justify-between"><span>Giá gốc:</span><span class="font-bold">{{ formatCurrencyInput(getServiceDiscountObj(room, svc).baseRate) }}đ</span></div>
                                                 <div class="flex justify-between"><span>Giá mới:</span><span class="font-bold text-sky-600">{{ formatCurrencyInput(getNightAdjustedPrice(room, svc)) }}đ</span></div>
                                               </div>
                                               <button 
                                                 type="button" 
                                                 @click.stop="closeDiscountPopover(room, svc)"
                                                 class="w-full mt-1 py-1 rounded bg-sky-600 hover:bg-sky-700 text-white text-[11px] font-bold text-center cursor-pointer transition-colors shadow-2xs"
                                               >
                                                 Xong
                                               </button>
                                             </div>
                                           </template>
                                           <span v-else class="text-slate-400 italic">—</span>
                                         </td>
                                        <td class="p-2 border-slate-100 text-center text-[#000000D9] font-normal text-xs">
                                          <input 
                                            v-if="isServiceDisplayEditable(svc) && !isRoomChargeService(svc) && !isChildBreakfastService(svc)"
                                            type="number"
                                            :value="svc.quantity !== undefined && svc.quantity !== null ? parseFloat(svc.quantity) : 1"
                                            min="0"
                                            @change="e => handleInlineServiceQtyChange(room, svc, Number(e.target.value) || 0)"
                                            class="w-14 text-center font-normal text-[#000000D9] bg-white border border-slate-300 rounded px-1 py-0.5 text-xs focus:outline-none focus:ring-1 focus:ring-sky-500 shadow-2xs"
                                          />
                                          <span v-else class="text-[#000000D9] font-normal text-xs">{{ svc.quantity !== undefined && svc.quantity !== null ? Number(svc.quantity) : 1 }}</span>
                                        </td>
                                        <td class="p-2 border-slate-100 text-right">
                                          <input 
                                            v-if="isNightRateEditable(room, svc)"
                                            type="text"
                                            :value="formatCurrencyInput(svc.rate)"
                                            @input="formatCurrencyLive"
                                            @change="e => handleInlineServiceRateChange(room, svc, cleanCurrencyValue(e.target.value))"
                                            @blur="e => { e.target.value = formatCurrencyInput(svc.rate) }"
                                            @focus="e => { if (cleanCurrencyValue(e.target.value) === 0) e.target.value = ''; e.target.select() }"
                                            class="w-full text-right font-normal text-[#000000D9] bg-white border border-slate-300 rounded px-1.5 py-0.5 text-xs focus:outline-none focus:ring-1 focus:ring-sky-500 shadow-2xs"
                                          />
                                          <span v-else class="font-normal text-[#000000D9] text-xs" :title="nightRateLockTitle(room, svc)" data-testid="night-rate-locked">
                                            {{ (Number(svc.rate) || 0).toLocaleString('en-US') }}
                                          </span>
                                        </td>
                                        <td class="p-2 text-right text-[#000000D9] font-normal text-xs border-slate-200">
                                          <div class="flex items-center justify-end space-x-2">
                                            <span>{{ (Number(svc.quantity !== undefined && svc.quantity !== null ? svc.quantity : 1) * Number(svc.rate || 0)).toLocaleString('en-US') }}</span>
                                            <button 
                                              v-if="isServiceDisplayEditable(svc) && !isRoomChargeService(svc)"
                                              @click.stop="handleInlineServiceDelete(room, svc)"
                                              class="text-rose-500 hover:text-rose-700 opacity-0 group-hover:opacity-100 transition-opacity duration-150 cursor-pointer w-3 flex justify-center shrink-0"
                                              title="Xóa dịch vụ"
                                            >
                                              <i class="fa-solid fa-trash-can text-xs"></i>
                                            </button>
                                            <div v-else class="w-3 shrink-0"></div>
                                          </div>
                                        </td>
                                        <td class="p-2 text-center border-slate-200">
                                          <div class="relative inline-flex items-center justify-center">
                                            <label class="relative inline-flex items-center cursor-pointer select-none gap-1.5 justify-center" :class="{ 'opacity-40 pointer-events-none': !isServiceDisplayEditable(svc) || (isInlineEditLocked && room.bookingRoomId) }" title="Bật/Tắt Gửi HĐ về Master (GIT) hoặc Phòng (FIT)">
                                              <input
                                                type="checkbox"
                                                :checked="!(Number(svc.is_room) === 1 || svc.is_room === true)"
                                                @change="e => handleServiceIsRoomToggle(room, svc, !e.target.checked)"
                                                :disabled="!isServiceDisplayEditable(svc) || (isInlineEditLocked && !!room.bookingRoomId)"
                                                class="sr-only peer"
                                              />
                                              <div class="w-8 h-4 bg-slate-300 rounded-full peer peer-checked:bg-sky-500 after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-3 after:w-3 after:transition-all peer-checked:after:translate-x-4 shadow-2xs"></div>
                                              <span class="text-xs font-semibold uppercase min-w-[32px] text-left" :class="(Number(svc.is_room) === 1 || svc.is_room === true) ? 'text-slate-500' : 'text-sky-600'">
                                                {{ (Number(svc.is_room) === 1 || svc.is_room === true) ? 'FIT' : 'GIT' }}
                                              </span>
                                            </label>
                                          </div>
                                        </td>
                                      </tr>
                                    </tbody>
                                  </table>
                                </div>
                              </td>
                            </tr>
                          </template>
                        </template>
                      </template>
                    </template>
                  </template>
                </template><!-- end MODE B -->
              </template><!-- end v-if="!collapsedSections.registrationStatus" -->
            </tbody>
          </table>
        </div>

        <!-- PAGE FOOTER (Redesigned with Synchronized Horizontal Scroll) -->
        <div class="page-footer shrink-0">
          <div class="footer-scroll" id="footerScroll" ref="footerScrollRef">
            <table class="footer-table" :style="{ width: tableWidth }" style="table-layout: fixed;">
              <colgroup>
                <col style="width: 35px" />
                <col style="width: 50px" />
                <col style="width: 45px" />
                <col v-for="col in columns.filter(c => c.visible)" :key="col.key" :style="{ width: getColWidthPx(col) }" />
                <col style="width: 120px" />
              </colgroup>
              <tfoot>
              <tr class="h-9">
                <td class="p-2 border-[#cbd5e1] text-center w-[35px]"></td>
                <td class="p-2 border-[#cbd5e1] text-center w-[50px]"></td>
                <td class="p-2 border-[#cbd5e1] text-center w-[45px]"></td>
                <td v-for="col in columns.filter(c => c.visible)" 
                    :key="col.key" 
                    class="p-2 border-r border-[#cbd5e1] font-bold" 
                    :class="[col.center ? 'text-center' : '', col.right ? 'text-right' : '']"
                >
                  <template v-if="col.key === 'type'">
                    Tổng cộng: {{ roomsTotalSummary.count }}
                  </template>
                  <template v-else-if="col.key === 'price'">
                    {{ formatCurrencyInput(roomsTotalSummary.total) }}
                  </template>
                  <template v-else-if="col.key === 'adults'">
                    {{ roomsTotalSummary.adults }}
                  </template>
                  <template v-else-if="col.key === 'babies'">
                    {{ roomsTotalSummary.babies }}
                  </template>
                  <template v-else-if="col.key === 'children'">
                    {{ roomsTotalSummary.children }}
                  </template>
                  <template v-else-if="col.key === 'extraBed'">
                    {{ roomsTotalSummary.extraBedQty > 0 ? roomsTotalSummary.extraBedQty : '-' }}
                  </template>
                  <template v-else-if="col.key === 'extraBedPrice'">
                    {{ roomsTotalSummary.extraBed > 0 ? formatCurrencyInput(roomsTotalSummary.extraBed) : '-' }}
                  </template>
                  <template v-else>
                    -
                  </template>
                </td>
                <td class="p-2 text-right text-sky-800 font-extrabold text-sm sticky right-0 bg-[#cbd5e1] border-l border-[#cbd5e1] z-10 w-[120px] shadow-[-4px_0_8px_rgba(15,23,42,0.12)]">
                  {{ formatCurrencyInput(roomsTotalSummary.total) }}
                </td>
              </tr>
              </tfoot>
            </table>
          </div>
        </div>
      </div>

        <!-- ACTION DOCK (Redesigned Sidebar Dock) -->
        <aside class="dock shrink-0" id="dock" :class="{ 'opacity-50 pointer-events-none': isEditing }">
          <div class="dock-head"><span class="dot"></span>Chức năng</div>
          <div class="dock-body">

          <div class="dock-group">
            <div class="dock-group-label">Cập nhật đăng ký</div>
            <div class="dock-item" v-feature="'fo.booking.edit_booking'" @click="triggerAction('Cập nhật')">
              <span class="di">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="17" height="17"><path d="M21 12a9 9 0 11-3-6.7"/><path d="M21 3v6h-6"/></svg>
              </span>
              <span class="lbl">Cập nhật</span>
            </div>
            <div class="dock-item" v-feature="'fo.booking.assign_room'" @click="triggerAction('Tự động gán phòng')">
              <span class="di">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="17" height="17"><rect x="4" y="4" width="16" height="16" rx="2"/><path d="M9 9h.01M15 9h.01M9 15h6"/></svg>
              </span>
              <span class="lbl">Tự động gán phòng</span>
            </div>
            <div class="dock-item" v-feature="'fo.booking.upgrade_room'" @click="triggerAction('Nâng hạng phòng')">
              <span class="di">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="17" height="17"><path d="M12 19V5"/><path d="M5 12l7-7 7 7"/></svg>
              </span>
              <span class="lbl">Nâng hạng phòng</span>
            </div>
            <div class="dock-item" @click="triggerAction('Thông tin khách hàng')">
              <span class="di">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="17" height="17"><circle cx="12" cy="8" r="4"/><path d="M4 21v-1a7 7 0 0114 0v1"/></svg>
              </span>
              <span class="lbl">Thông tin khách hàng</span>
            </div>
          </div>

          <!-- Dòng 565 (note 02/12): module Sale không cho phép giao phòng (check in) -> nút xám, không bấm được -->
          <div class="dock-group">
            <div class="dock-group-label">Giao phòng</div>
            <div
              class="dock-item"
              :class="{ 'opacity-50 pointer-events-none cursor-not-allowed': isCheckInDisabled || currentBookingModule === 'SALE' }"
              :title="currentBookingModule === 'SALE' ? 'Module Sale không cho phép giao phòng (check in)' : ''"
              :aria-disabled="isCheckInDisabled || currentBookingModule === 'SALE'"
              v-feature="'fo.booking.checkin'" @click="!isCheckInDisabled && currentBookingModule !== 'SALE' && triggerAction('GIAO PHÒNG')"
            >
              <span class="di">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="17" height="17"><rect x="5" y="11" width="14" height="9" rx="1"/><path d="M8 11V7a4 4 0 118 0v4"/></svg>
              </span>
              <span class="lbl">Giao phòng (Check-in)</span>
            </div>
          </div>

          <div v-if="hasNoshowRoomSelected" class="dock-group">
            <div class="dock-group-label">Khôi phục phòng</div>
            <div class="dock-item" v-feature="'fo.booking.restore_booking'" @click="triggerAction('Khôi phục phòng hủy')">
              <span class="di">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="17" height="17">
                  <path d="M3 12a9 9 0 109-9 9.75 9.75 0 00-6.74 2.74L3 8"/>
                  <path d="M3 3v5h5"/>
                </svg>
              </span>
              <span class="lbl">Khôi phục phòng hủy</span>
            </div>
            <div class="dock-item" v-feature="'fo.booking.noshow_charge'" @click="triggerAction('Khôi phục phòng noshow')">
              <span class="di">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="17" height="17">
                  <path d="M3 12a9 9 0 109-9 9.75 9.75 0 00-6.74 2.74L3 8"/>
                  <path d="M3 3v5h5"/>
                </svg>
              </span>
              <span class="lbl">Khôi phục phòng noshow</span>
            </div>
            <div class="dock-item" v-feature="'fo.booking.noshow_charge'" @click="triggerAction('Charge noshow')">
              <span class="di">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="17" height="17">
                  <path d="M12 2v20M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/>
                </svg>
              </span>
              <span class="lbl">Charge noshow</span>
            </div>
          </div>

          <div class="dock-group">
            <div class="dock-group-label">Dịch vụ bổ sung</div>
            <div class="dock-item" v-feature="'fo.booking.extra_service'" @click="triggerAction('Dịch vụ bổ sung')">
              <span class="di">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="17" height="17"><circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/></svg>
              </span>
              <span class="lbl">Thêm dịch vụ bổ sung</span>
            </div>
            <div class="dock-item danger" v-feature="'fo.booking.extra_service'" @click="triggerAction('Xóa dịch vụ bổ sung')">
              <span class="di">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="17" height="17"><path d="M3 6h18M8 6V4a2 2 0 012-2h4a2 2 0 012 2v2m3 0l-1 14a2 2 0 01-2 2H7a2 2 0 01-2-2L4 6"/></svg>
              </span>
              <span class="lbl">Xóa dịch vụ bổ sung</span>
            </div>
          </div>

          <div class="dock-group">
            <div class="dock-group-label">Tác vụ phòng</div>
            <div class="dock-item" v-feature="'fo.booking.assign_room'" @click="triggerAction('Gỡ số phòng')">
              <span class="di">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="17" height="17"><path d="M18 6L6 18M6 6l12 12"/></svg>
              </span>
              <span class="lbl">Gỡ số phòng</span>
            </div>
            <div class="dock-item danger" v-feature="'fo.booking.cancel_room'" @click="triggerAction('Hủy phòng')">
              <span class="di">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="17" height="17"><circle cx="12" cy="12" r="9"/><path d="M9 15l6-6M9 9l6 6"/></svg>
              </span>
              <span class="lbl">Hủy phòng</span>
            </div>
          </div>

          <div class="dock-group">
            <div class="dock-group-label">Chuyển phòng</div>
            <div class="dock-item" v-feature="'fo.booking.lock_move'" @click="triggerAction('Khóa chuyển phòng')">
              <span class="di">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="17" height="17"><rect x="5" y="11" width="14" height="9" rx="1"/><path d="M8 11V7a4 4 0 118 0v4"/></svg>
              </span>
              <span class="lbl">Khóa chuyển phòng</span>
            </div>
            <div class="dock-item" v-feature="'fo.booking.lock_move'" @click="triggerAction('Mở chuyển phòng')">
              <span class="di">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="17" height="17"><rect x="5" y="11" width="14" height="9" rx="1"/><path d="M8 11V9a4 4 0 018 0"/></svg>
              </span>
              <span class="lbl">Mở chuyển phòng</span>
            </div>
          </div>

          <div class="dock-group">
            <div class="dock-group-label">Xuất / In ấn</div>
            <div class="dock-item" v-feature="'fo.booking.export_excel'" @click="triggerAction('Xuất Excel')">
              <span class="di">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="17" height="17"><path d="M8 3H4v18h16V9l-6-6H8z"/><path d="M8 13l2 2 4-4"/></svg>
              </span>
              <span class="lbl">Xuất Excel</span>
            </div>
            <div v-if="isFrontdeskLikeModule" class="dock-item" @click="openBreakfastVoucherPrint">
              <span class="di">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="17" height="17"><path d="M6 9V2h12v7"/><rect x="6" y="14" width="12" height="8"/><path d="M6 14H4a2 2 0 01-2-2v-3a2 2 0 012-2h16a2 2 0 012 2v3a2 2 0 01-2 2h-2"/><path d="M9 18h6"/></svg>
              </span>
              <span class="lbl">In phiếu ăn sáng</span>
            </div>
            <div class="dock-item expandable" @click="isSubListOpen = !isSubListOpen">
              <span class="di">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="17" height="17"><path d="M6 9V2h12v7"/><rect x="6" y="14" width="12" height="8"/><path d="M6 14H4a2 2 0 01-2-2v-3a2 2 0 012-2h16a2 2 0 012 2v3a2 2 0 01-2 2h-2"/></svg>
              </span>
              <span class="lbl">In phiếu đăng ký khách<br><span class="sub-current">Đang chọn: {{ isPrintPrice ? 'Hiện giá' : 'Không hiện giá' }}</span></span>
              <span class="chevron" :class="{ open: isSubListOpen }">›</span>
            </div>
            <div class="sub-list" :class="{ open: isSubListOpen }">
              <div class="sub-item" :class="{ selected: isPrintPrice }" @click.stop="isPrintPrice = true; openRegistrationCardPrint(true)"><span class="sub-dot"></span>Hiện giá</div>
              <div class="sub-item" :class="{ selected: !isPrintPrice }" @click.stop="isPrintPrice = false; openRegistrationCardPrint(false)"><span class="sub-dot"></span>Không hiện giá</div>
            </div>
            <div class="dock-item expandable" @click="isInvoiceSubListOpen = !isInvoiceSubListOpen">
              <span class="di">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="17" height="17"><path d="M6 9V2h12v7"/><rect x="6" y="14" width="12" height="8"/><path d="M6 14H4a2 2 0 01-2-2v-3a2 2 0 012-2h16a2 2 0 012 2v3a2 2 0 01-2 2h-2"/></svg>
              </span>
              <span class="lbl">In hoá đơn tạm</span>
              <span class="chevron" :class="{ open: isInvoiceSubListOpen }">›</span>
            </div>
            <div class="sub-list" :class="{ open: isInvoiceSubListOpen }">
              <div class="sub-item" @click.stop="openProformaInvoicePrint('all')"><span class="sub-dot"></span>In tất cả</div>
              <div class="sub-item" @click.stop="openProformaInvoicePrint('room')"><span class="sub-dot"></span>In tiền phòng</div>
              <div class="sub-item" @click.stop="openProformaInvoicePrint('service')"><span class="sub-dot"></span>In dịch vụ</div>
              <div class="sub-item" @click.stop="openProformaInvoicePrint('select')"><span class="sub-dot"></span>Chọn dịch vụ in</div>
            </div>
          </div>
          </div>
        </aside>
      </div>



    </div>

    <!-- GLOBAL SYSTEM SEARCH OVERLAY -->
    <Teleport to="body">
      <SystemSearchModal 
        v-model:show="isGlobalSearchOpen" 
        v-model:query="globalSearchQuery"
        :position="globalSearchModalPosition"
        :registrationStatuses="registrationStatuses" 
        :activeTab="activeTab" 
        :systemDate="systemDate"
        @select-booking="handleGlobalSearchResultClick" 
      />
    </Teleport>

    <!-- Task 580: thêm nhanh người đặt phòng -->
    <BookerQuickAddModal :show="showBookerQuickAdd" :booker="selectedBooker" @close="showBookerQuickAdd = false" @saved="handleBookerQuickAdded" />

    <!-- MOCKUP CREATE REGISTRATION MODAL (Image 2 Match) -->
    <Teleport to="body">
      <div 
        v-if="isModalOpen"
        class="fixed inset-0 bg-black/20 z-[9999] flex items-center justify-center p-1 sm:p-3 animate-in"
      >
        <div 
          class="bg-white rounded-xl shadow-2xl overflow-hidden border border-gray-300 flex flex-col max-h-[94vh] transition-all duration-200"
          :class="modalSubTab === 'rooms' ? 'w-[99vw] max-w-[1900px]' : 'w-[98vw] max-w-[1760px]'"
          :style="{ transform: `translate(${modalPos.x}px, ${modalPos.y}px)` }"
        >
          
          <!-- MODAL HEADER (Follow System Topbar Custom Background) -->
          <div 
            class="flex justify-between items-center px-4 py-2 shrink-0 cursor-move select-none transition-all duration-300 rounded-t-xl"
            :style="{ background: topbarThemeBg }"
            :class="isTopBarThemeDark ? 'text-white' : 'text-slate-900'"
            @mousedown="startDragModal"
          >
            <div class="flex items-center space-x-2 font-semibold text-sm">
                <i class="fa-solid fa-file-lines" :class="isTopBarThemeDark ? 'text-blue-200' : 'text-slate-800'"></i>
                <span>{{ isEditModal ? 'THÔNG TIN ĐĂNG KÝ' : 'TẠO ĐĂNG KÝ' }}</span>
                <span v-if="isModalReadonly" class="ml-1 px-2 py-0.5 rounded-full bg-red-500/90 text-white text-[10px] font-bold">ĐÃ HỦY · CHỈ XEM</span>
            </div>
            <div class="flex items-center space-x-3">
                <div v-if="!isModalReadonly" class="relative">
                    <button 
                      type="button"
                      @click.stop="isColorPickerOpen = !isColorPickerOpen"
                      class="flex items-center space-x-1.5 rounded-lg h-[26px] px-2 shadow-inner cursor-pointer select-none transition"
                      :class="isTopBarThemeDark ? 'bg-white/10 hover:bg-white/20 border border-white/20 text-gray-200' : 'bg-black/10 hover:bg-black/20 border border-black/20 text-slate-900'"
                    >
                        <span class="text-xs font-medium" :class="isTopBarThemeDark ? 'text-gray-200' : 'text-slate-900'">Màu BK</span>
                        <span class="w-3.5 h-3.5 rounded-full inline-block border border-white/40 shadow-xs" :style="{ backgroundColor: modalForm.color || '#97D5FF' }"></span>
                    </button>

                    <!-- COLOR PICKER POPOVER (Match Image 1) -->
                    <div 
                      v-if="isColorPickerOpen" 
                      class="absolute left-0 top-full mt-1.5 bg-white border border-gray-200 rounded-lg shadow-2xl p-2.5 z-[99999] w-[232px] select-none text-gray-800 animate-in"
                      @click.stop
                    >
                        <div class="grid grid-cols-9 gap-1 mb-2">
                            <button
                              v-for="c in bkColorList"
                              :key="c.hex"
                              type="button"
                              @click="selectBkColor(c.hex)"
                              class="w-5 h-5 rounded-xs relative flex items-center justify-center cursor-pointer border border-black/10 hover:scale-110 transition-transform p-0"
                              :style="{ backgroundColor: c.hex }"
                              :title="c.hex"
                            >
                                <span v-if="modalForm.color && modalForm.color.toUpperCase() === c.hex.toUpperCase()" class="w-1.5 h-1.5 rounded-full bg-black/80 inline-block"></span>
                            </button>
                        </div>

                        <!-- FOOTER: HEX + RGB -->
                        <div class="flex items-center justify-between pt-1.5 border-t border-gray-200 text-[11px] font-sans text-gray-600">
                            <div class="flex items-center space-x-1">
                                <span class="w-3 h-3 rounded-xs border border-gray-300 inline-block" :style="{ backgroundColor: modalForm.color || '#97D5FF' }"></span>
                                <span class="font-bold text-gray-800 text-[10px]">{{ (modalForm.color || '#97D5FF').toUpperCase() }}</span>
                            </div>
                            <div class="text-[10px] font-medium text-gray-500 flex space-x-1">
                                <span>R <span class="font-bold text-gray-800">{{ currentColorRgb.r }}</span></span>
                                <span>G <span class="font-bold text-gray-800">{{ currentColorRgb.g }}</span></span>
                                <span>B <span class="font-bold text-gray-800">{{ currentColorRgb.b }}</span></span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="flex items-center space-x-1.5">
                    <span class="text-xs font-medium" :class="isTopBarThemeDark ? 'text-gray-300' : 'text-slate-800'">Tiền phòng gửi Master</span>
                    <label class="relative inline-flex items-center cursor-pointer select-none gap-1.5 justify-center" title="Bật/Tắt Gửi HĐ về Master hoặc Phòng">
                        <input type="checkbox" v-model="modalForm.isMasterRoomRate" id="master-room-rate-toggle" class="sr-only peer"/>
                        <div class="w-8 h-4 bg-slate-300 rounded-full peer peer-checked:bg-sky-500 after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-3 after:w-3 after:transition-all peer-checked:after:translate-x-4 shadow-2xs"></div>
                        <span class="text-xs font-semibold uppercase min-w-[32px] text-left" :class="modalForm.isMasterRoomRate ? (isTopBarThemeDark ? 'text-sky-300 font-bold' : 'text-sky-600 font-bold') : (isTopBarThemeDark ? 'text-slate-300' : 'text-slate-500')">
                            {{ modalForm.isMasterRoomRate ? 'GIT' : 'FIT' }}
                        </span>
                    </label>
                </div>
                <div class="flex items-center space-x-2" :class="isTopBarThemeDark ? 'text-gray-300' : 'text-slate-800'">
                    <button type="button" @click="openBookingHistory" class="flex items-center space-x-1 text-xs px-2 py-0.5 rounded-md transition font-medium shadow-sm cursor-pointer border-none" :class="isTopBarThemeDark ? 'bg-white/10 hover:bg-white/20 text-gray-200 hover:text-white' : 'bg-black/10 hover:bg-black/20 text-slate-900'">
                        <i class="fa-solid fa-clock-rotate-left"></i>
                        <span>Lịch sử booking</span>
                    </button>
                    <button class="cursor-pointer border-none bg-transparent" :class="isTopBarThemeDark ? 'hover:text-white' : 'text-slate-700 hover:text-black'"><i class="fa-solid fa-ellipsis-vertical"></i></button>
                    <button @click="closeModal" class="ml-1 px-1.5 py-0.5 rounded-md cursor-pointer border-none transition" :class="isTopBarThemeDark ? 'bg-red-500/20 hover:bg-red-500/30 text-red-400' : 'bg-red-500/20 hover:bg-red-500/30 text-red-700'"><i class="fa-solid fa-xmark"></i></button>
                </div>
            </div>
          </div>

          <!-- SECOND ACTION STRIP (GENERAL DETAILS) -->
          <div class="px-4 py-2.5 border-b border-slate-200 bg-slate-50/80 shrink-0" :inert="isModalReadonly || null">
            <div class="flex flex-wrap items-end gap-2.5">
              <!-- Mã booking (Read-only Badge) -->
              <div class="flex flex-col">
                <span class="text-xs font-semibold text-[#000000D9] mb-1">Mã booking</span>
                <div class="h-[34px] px-3 bg-slate-100 border border-slate-200 rounded-lg flex items-center font-bold text-xs text-slate-700 tracking-wide select-all cursor-default shadow-2xs" title="Mã booking hệ thống">
                  <span class="w-1.5 h-1.5 rounded-full bg-slate-400 mr-1.5"></span>
                  {{ modalForm.bookingCode || bookingCodePlaceholder(hotelSettings) }}
                </div>
              </div>

              <!-- Tên đăng ký (Editable) -->
              <div class="flex flex-col flex-1 min-w-[200px]">
                <span class="text-xs font-semibold text-[#000000D9] mb-1">Tên đăng ký <span class="text-red-500">*</span></span>
                <div class="relative flex items-center">
                  <i class="fa-solid fa-pen text-slate-400 text-xs absolute left-3 pointer-events-none"></i>
                  <input 
                    type="text" 
                    v-model="modalForm.bookingName" 
                    required
                    placeholder="Nhập tên đăng ký..."
                    class="font-normal text-xs text-[#000000D9] border rounded-lg pl-8 pr-3 h-[34px] bg-[#FFF8DB] border-[#F1DD8A] w-full outline-none focus:border-amber-400 focus:ring-2 focus:ring-amber-200 transition-all shadow-2xs"
                  />
                </div>
              </div>

              <!-- Mã tham chiếu -->
              <div class="flex flex-col w-[120px]">
                <span class="text-xs font-semibold text-[#000000D9] mb-1">Mã tham chiếu</span>
                <input 
                  type="text" 
                  v-model="modalForm.externalBookingCode" 
                  placeholder="Mã tham chiếu" 
                  class="border border-slate-300 rounded-lg px-2.5 text-xs text-slate-800 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100 h-[34px] font-semibold bg-white transition-all shadow-2xs"
                />
              </div>

              <div class="flex flex-col min-w-[180px]">
                <span class="text-xs font-semibold text-[#000000D9] mb-1">Gói dịch vụ</span>
                <div class="relative w-full flex items-center group">
                  <select v-model="modalForm.servicePackageId" class="w-full bg-white border border-slate-300 rounded-lg pl-2.5 pr-8 text-xs focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100 appearance-none h-[34px] shadow-2xs cursor-pointer transition-all" :class="modalForm.servicePackageId ? 'font-normal text-[#000000D9]' : 'font-normal text-[#A8B0BF]'">
                    <option :value="null">Chưa chọn</option>
                    <option v-for="pkg in servicePackages.filter(item => !item.is_inactive || Number(item.id) === Number(modalForm.servicePackageId))" :key="pkg.id" :value="pkg.id">{{ pkg.code }}{{ pkg.description ? ` - ${pkg.description}` : '' }}</option>
                  </select>
                  <span class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none group-hover:opacity-0 transition-opacity"><i class="fa-solid fa-chevron-down text-[10px]"></i></span>
                  <button v-if="modalForm.servicePackageId" type="button" @click.stop="modalForm.servicePackageId = null" class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-red-500 bg-transparent border-none p-0 cursor-pointer text-xs opacity-0 group-hover:opacity-100 transition-opacity" title="Xóa chọn"><i class="fa-solid fa-xmark"></i></button>
                </div>
              </div>

              <!-- Ngày lưu trú -->
              <div class="flex flex-col shrink-0 w-[314px]">
                <span class="text-xs font-semibold text-[#000000D9] mb-1">Ngày lưu trú</span>
                <div class="flex items-center space-x-1">
                  <div class="w-[148px]">
                    <SingleDatePicker
                      v-model="modalForm.checkIn"
                      :min-date="systemDate"
                      :start-date="systemDate || modalForm.checkIn"
                      @change="handleCheckInChange"
                      placeholder="dd/mm/yyyy"
                      four-digit-year
                      input-class="!h-[34px] !px-2"
                      text-input-class="!text-xs font-semibold"
                    />
                  </div>
                  <span class="text-slate-400 font-bold text-xs">~</span>
                  <div class="w-[148px]">
                    <SingleDatePicker
                      v-model="modalForm.checkOut"
                      :min-date="modalForm.checkIn"
                      :start-date="modalForm.checkIn || systemDate"
                      @change="handleDateChange"
                      placeholder="dd/mm/yyyy"
                      four-digit-year
                      input-class="!h-[34px] !px-2"
                      text-input-class="!text-xs font-semibold"
                    />
                  </div>
                </div>
              </div>

              <!-- Số đêm (Read-only Calculated field) -->
              <div class="flex flex-col w-[85px]">
                <span class="text-xs font-semibold text-[#000000D9] mb-1">Số đêm</span>
                <div class="font-bold text-xs text-slate-800 border border-slate-200 rounded-lg h-[34px] flex items-center justify-between px-2 bg-slate-100 shadow-2xs relative select-none cursor-default" title="Tự động tính từ ngày lưu trú">
                  <span class="text-xs font-bold text-slate-700 pl-0.5">{{ Number(modalForm.nights) >= 0 ? modalForm.nights : 0 }} đêm</span>
                  <div class="flex flex-col select-none">
                    <button type="button" @click="incrementNights" class="text-slate-400 hover:text-blue-600 text-[8px] leading-none px-0.5 border-none bg-transparent cursor-pointer" title="Tăng 1 đêm"><i class="fa-solid fa-chevron-up"></i></button>
                    <button type="button" @click="decrementNights" class="text-slate-400 hover:text-blue-600 text-[8px] leading-none px-0.5 border-none bg-transparent cursor-pointer" title="Giảm 1 đêm"><i class="fa-solid fa-chevron-down"></i></button>
                  </div>
                </div>
              </div>

              <!-- Tình trạng đăng ký -->
              <div class="flex flex-col min-w-[150px]">
                <span class="text-xs font-semibold text-[#000000D9] mb-1">Tình trạng đăng ký <span class="text-red-500">*</span></span>
                <div class="relative w-full flex items-center group">
                  <select 
                    v-model="modalForm.registrationStatusId"
                    required
                    @change="handleConfirmDateCalculation(true)"
                    class="w-full bg-[#FFF8DB] border border-[#F1DD8A] rounded-lg pl-2.5 pr-8 text-xs focus:outline-none focus:border-amber-400 focus:ring-2 focus:ring-amber-200 appearance-none h-[34px] shadow-2xs cursor-pointer transition-all"
                    :class="modalForm.registrationStatusId ? 'font-normal text-[#000000D9]' : 'font-normal text-[#A8B0BF]'"
                  >
                    <option :value="null" disabled>Tình trạng đăng ký</option>
                    <option v-for="rs in registrationStatuses.filter(s => s.booking_status_id !== null && s.booking_status_id !== undefined && s.booking_status_id !== '' && (!s.is_hidden || Number(s.booking_status_id) === Number(modalForm.registrationStatusId)))" :key="rs.id" :value="rs.booking_status_id">{{ rs.name }}</option>
                  </select>
                  <span class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none group-hover:opacity-0 transition-opacity">
                    <i class="fa-solid fa-chevron-down text-[10px]"></i>
                  </span>
                  <button 
                    v-if="modalForm.registrationStatusId"
                    type="button" 
                    @click.stop="modalForm.registrationStatusId = null; handleConfirmDateCalculation(true)"
                    class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-red-500 bg-transparent border-none p-0 cursor-pointer text-xs select-none opacity-0 group-hover:opacity-100 transition-opacity"
                    style="z-index: 10;"
                    title="Xóa chọn"
                  >
                    <i class="fa-solid fa-xmark"></i>
                  </button>
                </div>
              </div>

              <!-- Ngày xác nhận -->
              <div class="flex flex-col shrink-0 w-[187px]">
                <span class="text-xs font-semibold text-[#000000D9] mb-1">Ngày xác nhận</span>
                <div class="flex items-center space-x-1">
                  <div class="flex-1">
                    <SingleDatePicker
                      v-model="modalForm.confirmDate"
                      :start-date="systemDate || modalForm.confirmDate"
                      placeholder="dd/mm/yyyy"
                      four-digit-year
                      input-class="!h-[34px] !px-2"
                      text-input-class="!text-xs font-semibold"
                    />
                  </div>
                  <button @click="copyConfirmDate" type="button" class="text-slate-400 hover:text-blue-600 cursor-pointer border border-slate-200 bg-white p-2 rounded-lg shrink-0 flex items-center justify-center h-[34px]" title="Sao chép ngày check-in">
                    <i class="fa-regular fa-copy text-xs"></i>
                  </button>
                </div>
              </div>
            </div>
          </div>

          <!-- TABS STRIP -->
          <div class="flex px-4 border-b border-gray-200 bg-white shrink-0">
              <button 
                @click="modalSubTab = 'info'"
                class="px-3 py-2 font-bold border-b-2 flex items-center space-x-1.5 text-xs cursor-pointer border-none bg-transparent transition-colors"
                :style="modalSubTab === 'info' ? { color: isTopBarThemeDark ? '#0284c7' : '#006bdb', borderColor: 'var(--pms-custom-theme, #006bdb)' } : {}"
                :class="modalSubTab !== 'info' ? 'text-gray-500 hover:text-gray-700 border-transparent' : ''"
              >
                  <i class="fa-solid fa-address-card"></i>
                  <span>Thông Tin Chung</span>
              </button>
              <button 
                @click="modalSubTab = 'shuttle'"
                class="px-3 py-2 font-bold border-b-2 flex items-center space-x-1.5 text-xs cursor-pointer border-none bg-transparent transition-colors"
                :style="modalSubTab === 'shuttle' ? { color: isTopBarThemeDark ? '#0284c7' : '#006bdb', borderColor: 'var(--pms-custom-theme, #006bdb)' } : {}"
                :class="modalSubTab !== 'shuttle' ? 'text-gray-500 hover:text-gray-700 border-transparent' : ''"
              >
                  <i class="fa-solid fa-van-shuttle"></i>
                  <span>Thông Tin Đưa Đón</span>
              </button>
              <button 
                v-if="!isCheckedOutEdit"
                @click="modalSubTab = 'rooms'"
                class="px-3 py-2 font-bold border-b-2 flex items-center space-x-1.5 text-xs cursor-pointer border-none bg-transparent transition-colors"
                :style="modalSubTab === 'rooms' ? { color: isTopBarThemeDark ? '#0284c7' : '#006bdb', borderColor: 'var(--pms-custom-theme, #006bdb)' } : {}"
                :class="modalSubTab !== 'rooms' ? 'text-gray-500 hover:text-gray-700 border-transparent' : ''"
              >
                  <i class="fa-solid fa-bed"></i>
                  <span>Lấy Phòng</span>
              </button>
          </div>

          <!-- MODAL CONTENT SCROLL -->
          <div class="flex-1 p-3.5 overflow-y-auto flex flex-col gap-3 bg-slate-50/60">
            <!-- Dòng 433: BK đã hủy chỉ xem; khóa toàn bộ input nhưng vẫn cuộn được -->
            <div class="contents" :inert="isModalReadonly || null">
            
            <!-- Tab 1: Thông tin chung (Bento 2-Column Grid Layout) -->
            <div v-if="modalSubTab === 'info'" class="grid grid-cols-1 lg:grid-cols-12 gap-3 w-full">
              
              <!-- CỘT TRÁI (7 CỘT): ĐƠN VỊ & NGƯỜI LIÊN HỆ -->
              <div class="lg:col-span-7 flex flex-col gap-3">
                
                <!-- Section 1: Công ty & Kênh bán (Fill theo Topbar Theme) -->
                <div class="bg-white p-3.5 rounded-xl border border-slate-200 shadow-xs flex flex-col">
                  <div class="flex items-center justify-between pb-2 mb-2.5 border-b border-slate-100">
                    <div class="flex items-center gap-2">
                      <div class="w-1.5 h-3.5 rounded-full transition-all duration-300" :style="{ background: topbarThemeBg }"></div>
                      <h3 class="font-bold text-slate-800 text-xs tracking-wider">Thông Tin Công Ty & Kênh Bán</h3>
                    </div>
                  </div>

                  <div class="flex flex-col gap-2.5">
                    <!-- Hàng 1: Công ty & Phương thức thanh toán -->
                    <div class="grid grid-cols-1 sm:grid-cols-12 gap-2.5">
                      <div class="sm:col-span-7 flex flex-col gap-1">
                        <label class="block text-[11px] text-slate-600 font-bold">
                          <i class="fa-solid fa-building text-slate-400 mr-1"></i>Công ty <span class="text-red-500">*</span>
                        </label>
                        <div class="relative w-full flex items-center group">
                          <select 
                            v-model="modalForm.companyId"
                            required
                            @change="handleCompanyChange"
                            class="w-full bg-[#FFF8DB] border border-[#F1DD8A] rounded-lg pl-2.5 pr-8 py-1 focus:outline-none focus:border-amber-400 focus:ring-2 focus:ring-amber-200 text-xs h-[34px] cursor-pointer appearance-none transition-all"
                            :class="modalForm.companyId ? 'font-normal text-[#000000D9]' : 'font-normal text-[#A8B0BF]'"
                          >
                            <option :value="null" disabled>Công ty</option>
                            <option v-for="c in companies" :key="c.id" :value="c.id">[{{ c.code }}] {{ c.name }}</option>
                          </select>
                          <span class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none group-hover:opacity-0 transition-opacity">
                            <i class="fa-solid fa-chevron-down text-[10px]"></i>
                          </span>
                          <button 
                            v-if="modalForm.companyId"
                            type="button"
                            @click.stop="modalForm.companyId = null; handleCompanyChange()"
                            class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-red-500 bg-transparent border-none p-0 cursor-pointer text-xs select-none opacity-0 group-hover:opacity-100 transition-opacity"
                            style="z-index: 10;"
                            title="Xóa chọn"
                          >
                            <i class="fa-solid fa-xmark"></i>
                          </button>
                        </div>
                      </div>

                      <div class="sm:col-span-5 flex flex-col gap-1">
                        <label class="block text-[11px] text-slate-600 font-bold">
                          <i class="fa-regular fa-credit-card text-slate-400 mr-1"></i>Phương thức thanh toán
                        </label>
                        <div class="relative w-full flex items-center group">
                          <select 
                            v-model="modalForm.paymentMethodId"
                            class="w-full border border-slate-300 rounded-lg pl-2.5 pr-8 py-1 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100 text-xs bg-white h-[34px] appearance-none cursor-pointer transition-all"
                            :class="modalForm.paymentMethodId ? 'font-normal text-[#000000D9]' : 'font-normal text-[#A8B0BF]'"
                          >
                            <option :value="null" disabled>Phương thức thanh toán</option>
                            <option v-for="pm in paymentMethods" :key="pm.id" :value="pm.id">{{ pm.name }}</option>
                          </select>
                          <span class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none group-hover:opacity-0 transition-opacity">
                            <i class="fa-solid fa-chevron-down text-[10px]"></i>
                          </span>
                          <button 
                            v-if="modalForm.paymentMethodId"
                            type="button"
                            @click.stop="modalForm.paymentMethodId = null"
                            class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-red-500 bg-transparent border-none p-0 cursor-pointer text-xs select-none opacity-0 group-hover:opacity-100 transition-opacity"
                            style="z-index: 10;"
                            title="Xóa chọn"
                          >
                            <i class="fa-solid fa-xmark"></i>
                          </button>
                        </div>
                      </div>
                    </div>

                    <!-- Hàng 2: Thị trường, Nguồn khách, Người bán -->
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                      <div class="flex flex-col gap-1">
                        <label class="block text-xs text-[#000000D9] font-semibold">
                          <i class="fa-solid fa-globe text-slate-400 mr-1"></i>Thị trường <span class="text-red-500">*</span>
                        </label>
                        <div class="relative w-full flex items-center group">
                          <select 
                            v-model="modalForm.marketId"
                            required
                            aria-required="true"
                            class="input-required w-full border rounded-lg pl-2.5 pr-8 py-1 focus:outline-none focus:border-[#eab308] focus:ring-2 focus:ring-amber-100 text-xs h-[34px] cursor-pointer appearance-none transition-all"
                            :class="modalForm.marketId ? 'font-normal text-[#000000D9]' : 'font-normal text-[#A8B0BF]'"
                          >
                            <option :value="null" disabled>Thị trường</option>
                            <option v-for="m in markets" :key="m.id" :value="m.id">{{ m.name }}</option>
                          </select>
                          <span class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none group-hover:opacity-0 transition-opacity">
                            <i class="fa-solid fa-chevron-down text-[10px]"></i>
                          </span>
                          <button 
                            v-if="modalForm.marketId"
                            type="button"
                            @click.stop="modalForm.marketId = null"
                            class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-red-500 bg-transparent border-none p-0 cursor-pointer text-xs select-none opacity-0 group-hover:opacity-100 transition-opacity"
                            style="z-index: 10;"
                            title="Xóa chọn"
                          >
                            <i class="fa-solid fa-xmark"></i>
                          </button>
                        </div>
                      </div>

                      <div class="flex flex-col gap-1">
                        <label class="block text-xs text-[#000000D9] font-semibold">
                          <i class="fa-solid fa-tags text-slate-400 mr-1"></i>Nguồn khách <span class="text-red-500">*</span>
                        </label>
                        <div class="relative w-full flex items-center group">
                          <select 
                            v-model="modalForm.customerSourceId"
                            required
                            aria-required="true"
                            class="input-required w-full border rounded-lg pl-2.5 pr-8 py-1 focus:outline-none focus:border-[#eab308] focus:ring-2 focus:ring-amber-100 text-xs h-[34px] cursor-pointer appearance-none transition-all"
                            :class="modalForm.customerSourceId ? 'font-normal text-[#000000D9]' : 'font-normal text-[#A8B0BF]'"
                          >
                            <option :value="null" disabled>Nguồn khách</option>
                            <option v-for="s in customerSources" :key="s.id" :value="s.id">{{ s.name }}</option>
                          </select>
                          <span class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none group-hover:opacity-0 transition-opacity">
                            <i class="fa-solid fa-chevron-down text-[10px]"></i>
                          </span>
                          <button 
                            v-if="modalForm.customerSourceId"
                            type="button"
                            @click.stop="modalForm.customerSourceId = null"
                            class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-red-500 bg-transparent border-none p-0 cursor-pointer text-xs select-none opacity-0 group-hover:opacity-100 transition-opacity"
                            style="z-index: 10;"
                            title="Xóa chọn"
                          >
                            <i class="fa-solid fa-xmark"></i>
                          </button>
                        </div>
                      </div>

                      <div class="flex flex-col gap-1">
                        <label class="block text-[11px] text-slate-600 font-bold">
                          <i class="fa-solid fa-user-tie text-slate-400 mr-1"></i>Người bán
                        </label>
                        <div class="relative w-full flex items-center group">
                          <select 
                            v-model="modalForm.salesPerson"
                            class="w-full border border-slate-300 rounded-lg pl-2.5 pr-8 py-1 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100 text-xs bg-white h-[34px] appearance-none cursor-pointer transition-all"
                            :class="modalForm.salesPerson ? 'font-normal text-[#000000D9]' : 'font-normal text-[#A8B0BF]'"
                          >
                            <option value="" disabled>Người bán</option>
                            <option v-for="u in users" :key="u.id" :value="u.username || u.name">{{ u.name || u.username }}</option>
                          </select>
                          <span class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none group-hover:opacity-0 transition-opacity">
                            <i class="fa-solid fa-chevron-down text-[10px]"></i>
                          </span>
                          <button 
                            v-if="modalForm.salesPerson"
                            type="button"
                            @click.stop="modalForm.salesPerson = ''"
                            class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-red-500 bg-transparent border-none p-0 cursor-pointer text-xs select-none opacity-0 group-hover:opacity-100 transition-opacity"
                            style="z-index: 10;"
                            title="Xóa chọn"
                          >
                            <i class="fa-solid fa-xmark"></i>
                          </button>
                        </div>
                      </div>
                    </div>
                  </div>
                </div>

                <!-- Section 2: Người liên hệ (Fill theo Topbar Theme) -->
                <div class="bg-white p-3.5 rounded-xl border border-slate-200 shadow-xs flex flex-col">
                  <div class="flex items-center justify-between pb-2 mb-2.5 border-b border-slate-100">
                    <div class="flex items-center gap-2">
                      <div class="w-1.5 h-3.5 rounded-full transition-all duration-300" :style="{ background: topbarThemeBg }"></div>
                      <h3 class="font-bold text-slate-800 text-xs tracking-wider">Thông Tin Người Liên Hệ</h3>
                    </div>
                  </div>

                  <div class="grid grid-cols-1 sm:grid-cols-12 gap-2.5">
                    <!-- Người đặt phòng -->
                    <div class="sm:col-span-12 flex flex-col gap-1">
                      <label class="block text-[11px] text-slate-600 font-bold">
                        <i class="fa-solid fa-user text-slate-400 mr-1"></i>Người đặt phòng
                      </label>
                      <div class="flex space-x-2 h-[34px]">
                        <div class="relative flex-1 flex items-center group">
                          <select 
                            v-model="modalForm.bookerId"
                            @change="handleBookerChange"
                            class="w-full border border-slate-300 rounded-lg pl-2.5 pr-8 py-1 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100 text-xs bg-white h-[34px] cursor-pointer appearance-none transition-all"
                            :class="modalForm.bookerId ? 'font-normal text-[#000000D9]' : 'font-normal text-[#A8B0BF]'"
                          >
                            <option :value="null" disabled>Người đặt phòng</option>
                            <option v-for="b in bookers" :key="b.id" :value="b.id">{{ b.name }}</option>
                          </select>
                          <span class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none group-hover:opacity-0 transition-opacity">
                            <i class="fa-solid fa-chevron-down text-[10px]"></i>
                          </span>
                          <button 
                            v-if="modalForm.bookerId"
                            type="button" 
                            @click.stop="modalForm.bookerId = null; handleBookerChange()"
                            class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-red-500 bg-transparent border-none p-0 cursor-pointer text-xs select-none opacity-0 group-hover:opacity-100 transition-opacity"
                            style="z-index: 10;"
                            title="Xóa chọn"
                          >
                            <i class="fa-solid fa-xmark"></i>
                          </button>
                        </div>
                        <button type="button" @click="showBookerQuickAdd = true" data-testid="booker-quick-add-btn" class="bg-slate-100 border border-slate-300 px-3 rounded-lg text-slate-600 hover:bg-slate-200 transition cursor-pointer flex-shrink-0 flex items-center gap-1 text-xs font-bold shadow-2xs" title="Thêm / xem thông tin người đặt">
                          <i class="fa-solid fa-user-plus text-xs"></i>
                        </button>
                      </div>
                    </div>

                    <!-- Số điện thoại & Email -->
                    <div class="sm:col-span-6 flex flex-col gap-1">
                      <label class="block text-[11px] text-slate-600 font-bold">
                        <i class="fa-solid fa-phone text-slate-400 mr-1"></i>Số điện thoại
                      </label>
                      <div class="relative flex items-center">
                        <input 
                          type="text" 
                          v-model="modalForm.contactPhone"
                          placeholder="Số điện thoại liên hệ" 
                          class="w-full border border-slate-300 rounded-lg px-3 py-1 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100 text-xs h-[34px] font-bold transition-all shadow-2xs bg-white text-slate-800"
                        >
                      </div>
                    </div>

                    <div class="sm:col-span-6 flex flex-col gap-1">
                      <label class="block text-[11px] text-slate-600 font-bold">
                        <i class="fa-solid fa-envelope text-slate-400 mr-1"></i>Email
                      </label>
                      <div class="relative flex items-center">
                        <input 
                          type="email" 
                          v-model="modalForm.contactEmail"
                          placeholder="Địa chỉ email" 
                          class="w-full border border-slate-300 rounded-lg px-3 py-1 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100 text-xs h-[34px] font-bold transition-all shadow-2xs bg-white text-slate-800"
                        >
                      </div>
                    </div>
                  </div>
                </div>

              </div>

              <!-- CỘT PHẢI (5 CỘT): ĐẶT CỌC & GHI CHÚ -->
              <div class="lg:col-span-5 flex flex-col gap-3">
                
                <!-- Section 3: Đặt cọc & Thanh toán (Fill theo Topbar Theme) -->
                <div class="bg-white p-3.5 rounded-xl border border-slate-200 shadow-xs flex flex-col">
                  <div class="flex justify-between items-center pb-2 mb-2.5 border-b border-slate-100">
                    <div class="flex items-center gap-2">
                      <div class="w-1.5 h-3.5 rounded-full transition-all duration-300" :style="{ background: topbarThemeBg }"></div>
                      <h3 class="font-bold text-slate-800 text-xs tracking-wider">Đặt Cọc</h3>
                    </div>
                    <button 
                      v-if="authStore.hasPermission('fo.deposit.view') || authStore.hasPermission('fo.deposit.create')"
                      v-feature="'fo.booking.deposit'" @click="openDepositModal" 
                      :disabled="!modalForm.dbId"
                      type="button" 
                      class="btn-pms-primary h-7 px-2.5 text-xs font-semibold flex items-center gap-1.5"
                      :class="!modalForm.dbId ? 'opacity-50 cursor-not-allowed' : ''"
                    >
                      <i class="fa-solid fa-plus text-[10px]"></i> Thêm cọc
                    </button>
                  </div>

                  <!-- Tổng và từng dòng cọc theo cùng định nghĩa active DPR -->
                  <div class="bg-slate-50 border border-slate-200 rounded-xl p-3 flex items-center justify-between shadow-2xs">
                    <div class="flex flex-col">
                      <span class="text-[11px] font-semibold text-slate-500 tracking-wider">Tổng Tiền Đặt Cọc</span>
                      <div class="text-base font-semibold text-[#000000D9] tracking-tight mt-0.5">
                        {{ formatCurrencyInput(activeDepositTotal) }} <span class="text-xs font-normal text-slate-500">{{ activeCurrency.code || 'VND' }}</span>
                      </div>
                    </div>
                    <div class="w-8 h-8 rounded-lg bg-slate-200/70 text-slate-500 flex items-center justify-center text-sm shrink-0">
                      <i class="fa-solid fa-money-bill-wave"></i>
                    </div>
                  </div>

                  <div v-if="activeDepositRows.length > 0" class="mt-2 max-h-[130px] overflow-y-auto border border-slate-200 rounded-lg">
                    <div class="px-2 py-1.5 bg-slate-100 text-[10px] font-semibold tracking-wider text-slate-500">
                      Chi Tiết Đặt Cọc
                    </div>
                    <div
                      v-for="deposit in activeDepositRows"
                      :key="deposit.id"
                      class="grid grid-cols-[minmax(76px,auto)_auto_minmax(0,1fr)_auto_auto] gap-2 items-center px-2 py-1.5 border-t border-slate-100 text-xs"
                    >
                      <span class="font-normal text-slate-600 whitespace-nowrap">{{ formatDateVi(deposit.date) || deposit.date || '—' }}</span>
                      <span class="text-slate-300">|</span>
                      <span class="truncate text-slate-700 font-normal">
                        {{ paymentMethods.find(method => method.code === deposit.paymentMethodId || String(method.id) === String(deposit.paymentMethodId))?.name || deposit.paymentMethodId || '—' }}
                      </span>
                      <span class="text-slate-300">|</span>
                      <span class="font-normal text-[#000000D9] whitespace-nowrap">
                        {{ formatCurrencyInput(deposit.amount) }} {{ deposit.currency || activeCurrency.code || 'VND' }}
                      </span>
                    </div>
                  </div>
                </div>

                <!-- Section 4: Ghi chú (Fill theo Topbar Theme) -->
                <div class="bg-white p-3.5 rounded-xl border border-slate-200 shadow-xs flex flex-col flex-1">
                  <div class="flex items-center justify-between pb-2 mb-2.5 border-b border-slate-100">
                    <div class="flex items-center gap-2">
                      <div class="w-1.5 h-3.5 rounded-full transition-all duration-300" :style="{ background: topbarThemeBg }"></div>
                      <h3 class="font-bold text-slate-800 text-xs tracking-wider">Ghi Chú Booking</h3>
                    </div>
                  </div>
                  <textarea 
                    id="booking-note-textarea"
                    v-model="modalForm.note"
                    @input="autoResizeTextarea"
                    placeholder="" 
                    class="w-full border border-slate-300 rounded-xl p-2.5 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100 text-xs resize-none flex-1 min-h-[135px] shadow-2xs bg-white font-normal text-[#000000D9] transition-all"
                  ></textarea>
                </div>

              </div>

            </div>

            <!-- Tab 2: Thông tin đưa đón -->
            <div v-else-if="modalSubTab === 'shuttle'" class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm flex flex-col gap-4 animate-in">
              <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs table-auto">
                  <thead class="bg-slate-50 text-slate-500 font-semibold border-y border-slate-200">
                    <tr>
                      <th class="py-2 px-2 text-center w-[8%] font-semibold text-[11px] align-middle border-r border-slate-200 border">Đón/Đưa</th>
                      <th class="py-2 px-2 text-center w-[12%] font-semibold text-[11px] align-middle border-r border-slate-200 border">Phương Tiện</th>
                      <th class="py-2 px-2 text-center w-[11%] font-semibold text-[11px] align-middle border-r border-slate-200 border">Mã Hiệu / Biển Số</th>
                      <th class="py-2 px-2 text-center min-w-[170px] w-[14%] font-semibold text-[11px] align-middle border-r border-slate-200 border">Ngày Đón/Đưa</th>
                      <th class="py-2 px-2 text-center w-[8%] font-semibold text-[11px] align-middle border-r border-slate-200 border">Giờ</th>
                      <th class="py-2 px-2 text-center w-[10%] font-semibold text-[11px] align-middle border-r border-slate-200 border">Hiện Giá</th>
                      <th class="py-2 px-2 text-center w-[15%] font-semibold text-[11px] align-middle border-r border-slate-200 border">Địa Điểm</th>
                      <th class="py-2 px-2 text-center w-[18%] font-semibold text-[11px] align-middle border-r border-slate-200 border">Ghi Chú</th>
                      <th class="py-2 px-2 w-[6%] text-center font-semibold text-[11px] align-middle border-r border-slate-200 border">Hành Động</th>
                    </tr>
                  </thead>
                  <tbody class="text-[11px] text-slate-700 font-medium">
                    <tr v-for="(row, idx) in modalForm.shuttleInfo" :key="row.id" class="border-b border-slate-200 hover:bg-slate-50/50 transition-colors">
                      
                      <!-- Đón/Đưa -->
                      <td class="py-2 px-2 border-slate-200">
                        <select v-model="row.type" class="w-full border border-slate-300 rounded-md h-[30px] px-2 text-slate-700 focus:outline-none bg-white cursor-pointer shadow-sm text-[11px] font-bold">
                          <option value="Đón">Đón</option>
                          <option value="Đưa">Đưa</option>
                        </select>
                      </td>

                      <!-- Phương tiện -->
                      <td class="py-2 px-2 border-slate-200">
                        <select v-model="row.vehicle" class="w-full border border-slate-300 rounded-md h-[30px] px-2 text-slate-700 focus:outline-none bg-white cursor-pointer shadow-sm text-[11px]">
                          <option value="Select Value" disabled>— Chọn xe —</option>
                          <option value="4 Seater car">4 Seater car</option>
                          <option value="7 Seater car">7 Seater car</option>
                          <option value="16 Seater car">16 Seater car</option>
                          <option value="Bus">Bus</option>
                          <option value="Khác">Khác</option>
                        </select>
                      </td>

                      <!-- Mã hiệu / Biển số -->
                      <td class="py-2 px-2 border-slate-200">
                        <input type="text" v-model="row.code" placeholder="Mã hiệu / Biển số" class="w-full border border-slate-300 rounded-md h-[30px] px-2 text-slate-700 focus:outline-none bg-white shadow-sm text-[11px] font-bold" />
                      </td>

                      <!-- Ngày -->
                      <td class="py-2 px-2 border-slate-200">
                        <div class="flex items-center space-x-1 min-w-[177px]">
                          <div class="flex-1 min-w-[142px]">
                            <SingleDatePicker
                              v-model="row.date"
                              :start-date="modalForm.checkIn || systemDate"
                              placeholder="dd/mm/yyyy"
                              four-digit-year
                              input-class="!h-[30px] !px-1.5"
                              text-input-class="!text-xs !font-bold"
                            />
                          </div>
                          <button @click.prevent="row.date = modalForm.checkIn" type="button" class="p-1 hover:bg-slate-100 rounded text-slate-400 border border-slate-200 bg-white cursor-pointer shrink-0 h-[30px] flex items-center justify-center" title="Sao chép ngày check-in">
                            <i class="fa-regular fa-calendar-days text-[11px]"></i>
                          </button>
                        </div>
                      </td>

                      <!-- Giờ -->
                      <td class="py-2 px-2 border-slate-200">
                        <input type="time" v-model="row.time" class="border border-slate-300 rounded-md px-2 text-[11px] font-bold text-slate-700 w-full focus:outline-none bg-white cursor-pointer shadow-sm h-[30px]" />
                      </td>

                      <!-- Hiện giá -->
                      <td class="py-2 px-2 border-slate-200">
                        <div class="relative w-full border border-slate-300 rounded-md h-[30px] bg-white shadow-sm flex items-center">
                          <input type="text" :value="formatCurrencyInput(row.price)" @input="e => row.price = cleanCurrencyValue(e.target.value)" @focus="e => { if (cleanCurrencyValue(e.target.value) === 0) e.target.value = ''; e.target.select() }" class="w-full text-right pl-2 pr-5 focus:outline-none text-[11px] bg-transparent border-none outline-none font-bold text-slate-800">
                          <div class="flex flex-col text-slate-800 absolute right-1.5 top-0 bottom-0 justify-center items-center w-3 select-none">
                            <button @click.prevent="row.price = (Number(row.price) || 0) + 10000" class="hover:text-black leading-[0.6] outline-none border-none bg-transparent cursor-pointer p-0"><i class="fa-solid fa-caret-up text-[9px]"></i></button>
                            <button @click.prevent="row.price >= 10000 ? row.price = (Number(row.price) || 0) - 10000 : null" class="hover:text-black leading-[0.6] outline-none border-none bg-transparent cursor-pointer p-0"><i class="fa-solid fa-caret-down text-[9px]"></i></button>
                          </div>
                        </div>
                      </td>

                      <!-- Địa điểm -->
                      <td class="py-2 px-2 border-slate-200">
                        <select v-model="row.location" class="w-full border border-slate-300 rounded-md h-[30px] px-2 text-slate-700 focus:outline-none bg-white cursor-pointer shadow-sm text-[11px]">
                          <option value="" disabled>— Chọn địa điểm —</option>
                          <option value="Sân bay Cam Ranh">Sân bay Cam Ranh</option>
                          <option value="Ga Nha Trang">Ga Nha Trang</option>
                          <option value="Bến xe Nha Trang">Bến xe Nha Trang</option>
                          <option value="Khách sạn">Khách sạn</option>
                          <option value="Khác">Khác</option>
                        </select>
                      </td>

                      <!-- Ghi chú -->
                      <td class="py-2 px-2 border-slate-200">
                        <input type="text" v-model="row.note" placeholder="Nhập ghi chú..." class="w-full border border-slate-300 rounded-md h-[30px] px-2 text-slate-700 focus:outline-none bg-white shadow-sm text-[11px]" />
                      </td>

                      <!-- Hành động (Xóa) -->
                      <td class="py-2 px-2 text-center border-slate-200">
                        <button @click.prevent="removeShuttleRow(idx)" class="text-rose-500 hover:text-rose-700 hover:underline border-none bg-transparent cursor-pointer font-bold text-xs">
                          <i class="fa-regular fa-trash-can mr-1"></i>Xóa
                        </button>
                      </td>
                    </tr>
                    <tr v-if="modalForm.shuttleInfo.length === 0">
                      <td colspan="9" class="py-8 text-center text-slate-400 font-bold text-xs bg-slate-50/10 border-slate-200">
                        Chưa có lịch đưa đón nào được thêm. Bấm nút (+) bên dưới để thêm mới.
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>

              <!-- Add Row Button -->
              <div class="flex">
                <button
                  @click.prevent="addShuttleRow"
                  class="w-7 h-7 bg-[#006bdb]/10 hover:bg-[#006bdb]/20 text-[#006bdb] rounded-full flex items-center justify-center cursor-pointer border-none transition-all active:scale-90"
                  title="Thêm dòng mới"
                >
                  <span class="font-black text-base">+</span>
                </button>
              </div>
            </div>

            <!-- Tab 3: Lấy phòng -->
            <div v-else-if="modalSubTab === 'rooms'" class="bg-white rounded-xl border border-slate-200 p-3 shadow-sm flex flex-col gap-3 relative animate-in">
            
              
              <!-- Column Selector Icon at Top Right -->
              <div class="flex justify-end items-center relative z-20 shrink-0">
                <!-- Click outside backdrop -->
                <div v-if="showColumnSelector" class="fixed inset-0 z-20" @click="showColumnSelector = false"></div>

                <button
                  id="column-selector-toggle"
                  @click="showColumnSelector = !showColumnSelector"
                  class="p-1.5 rounded-lg hover:bg-slate-100 text-slate-500 border border-slate-200 bg-white shadow-xs cursor-pointer transition-colors relative z-30"
                  title="Cấu hình hiển thị cột"
                >
                  <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 6h9.75M10.5 6a1.5 1.5 0 11-3 0m3 0a1.5 1.5 0 10-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-9.75 0h9.75" />
                  </svg>
                </button>

                <!-- Column Toggle Dropdown with Reorder & Visibility -->
                <div v-if="showColumnSelector" id="column-selector-container" class="absolute right-0 top-10 bg-white border border-slate-200 rounded-lg shadow-xl p-3 pb-3.5 w-72 flex flex-col gap-1.5 z-30 select-none animate-in text-xs">
                  <div class="flex items-center justify-between border-b border-slate-100 pb-1.5 mb-0.5">
                    <span class="font-semibold text-slate-500 tracking-wider text-[11px]">Cột Hiển Thị & Thứ Tự</span>
                    <button type="button" @click="resetRoomsColumns" class="text-[11px] text-sky-600 hover:text-sky-700 font-semibold cursor-pointer border-none bg-transparent" title="Khôi phục thứ tự và hiển thị mặc định">
                      Mặc định
                    </button>
                  </div>
                  
                  <div class="flex flex-col gap-0.5 overflow-y-auto max-h-72 text-xs font-normal text-[#000000D9] pr-1">
                    <div 
                      v-for="(colKey, index) in roomsColumnOrder" 
                      :key="colKey"
                      class="flex items-center justify-between hover:bg-slate-50 py-1 px-1.5 rounded transition-colors group"
                    >
                      <label class="flex items-center gap-2 cursor-pointer flex-1 min-w-0">
                        <input 
                          type="checkbox" 
                          v-model="visibleColumns[colKey]" 
                          @change="saveRoomsColumnSettings"
                          class="rounded text-sky-500 focus:ring-sky-500 w-3.5 h-3.5 shrink-0" 
                        />
                        <span class="text-xs text-[#000000D9] truncate" :class="visibleColumns[colKey] ? 'font-medium' : 'text-slate-400 line-through'">
                          {{ ROOMS_COLUMN_META[colKey]?.label || colKey }}
                        </span>
                      </label>

                      <div class="flex items-center gap-0.5 shrink-0 ml-1">
                        <button
                          type="button"
                          @click.stop="moveRoomsColumn(index, -1)"
                          :disabled="index === 0"
                          class="w-5 h-5 flex items-center justify-center rounded text-slate-400 hover:text-slate-700 hover:bg-slate-200/70 disabled:opacity-20 disabled:cursor-not-allowed border-none bg-transparent cursor-pointer transition-colors"
                          title="Di chuyển lên trước"
                        >
                          <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                            <polyline points="18 15 12 9 6 15" />
                          </svg>
                        </button>
                        <button
                          type="button"
                          @click.stop="moveRoomsColumn(index, 1)"
                          :disabled="index === roomsColumnOrder.length - 1"
                          class="w-5 h-5 flex items-center justify-center rounded text-slate-400 hover:text-slate-700 hover:bg-slate-200/70 disabled:opacity-20 disabled:cursor-not-allowed border-none bg-transparent cursor-pointer transition-colors"
                          title="Di chuyển xuống sau"
                        >
                          <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                            <polyline points="6 9 12 15 18 9" />
                          </svg>
                        </button>
                      </div>
                    </div>
                  </div>
                </div>
              </div>

              <!-- Grid rooms table allocations -->
              <div class="w-full px-0 pb-2 overflow-x-auto">
                <table class="w-full min-w-full border-collapse text-left text-xs table-auto">
                  <thead class="bg-slate-50 text-slate-500 font-semibold border-y border-slate-200">
                    <tr>
                      <template v-for="colKey in roomsColumnOrder" :key="colKey">
                        <th 
                          v-if="visibleColumns[colKey]" 
                          class="py-2 px-1 text-center font-semibold text-[11px] align-middle border-r border-slate-200 border"
                          :class="[
                            ROOMS_COLUMN_META[colKey]?.thClass || '',
                            colKey === 'roomType' ? 'sticky left-0 z-20 bg-slate-50 shadow-[1px_0_0_0_#e2e8f0]' : ''
                          ]"
                        >
                          {{ ROOMS_COLUMN_META[colKey]?.label }}
                        </th>
                      </template>
                    </tr>
                  </thead>
                  
                  <tbody class="text-[11px] text-slate-700 font-medium select-none">
                    <tr 
                      v-for="(row, idx) in roomAddDraft" 
                      :key="row.roomClassId" 
                      class="border-b border-slate-200 transition-colors"
                      :class="Number(row.quantity) > 0 ? 'bg-sky-50/80 hover:bg-sky-100/70' : 'hover:bg-slate-50/50'"
                    >
                      <template v-for="colKey in roomsColumnOrder" :key="colKey">
                        <!-- Loại/Dạng -->
                        <td 
                          v-if="colKey === 'roomType' && visibleColumns.roomType" 
                          class="py-2 px-2 font-bold border-slate-200 sticky left-0 z-10 transition-colors shadow-[1px_0_0_0_#e2e8f0]"
                          :class="Number(row.quantity) > 0 ? 'bg-sky-50 text-sky-950 font-black' : 'bg-white text-slate-900'"
                        >
                          {{ row.roomClassCode }}
                        </td>
                        
                        <!-- Ngày đến ~ Ngày đi -->
                        <td v-else-if="colKey === 'dates' && visibleColumns.dates" class="py-2 px-2 border-slate-200">
                          <div class="flex items-center justify-center space-x-1 whitespace-nowrap">
                            <div class="w-[140px]">
                              <SingleDatePicker
                                v-model="row.arrivalDate"
                                :min-date="systemDate"
                                :start-date="systemDate || row.arrivalDate"
                                @change="handleRowDateChange(row)"
                                placeholder="dd/mm/yyyy"
                                four-digit-year
                                input-class="!h-[30px] !px-1.5"
                                text-input-class="!text-xs !font-bold"
                              />
                            </div>
                            <span class="text-slate-400 font-bold text-xs">~</span>
                            <div class="w-[140px]">
                              <SingleDatePicker
                                v-model="row.departureDate"
                                :min-date="row.arrivalDate"
                                :start-date="row.arrivalDate || systemDate"
                                @change="handleRowDateChange(row)"
                                placeholder="dd/mm/yyyy"
                                four-digit-year
                                input-class="!h-[30px] !px-1.5"
                                text-input-class="!text-xs !font-bold"
                              />
                            </div>
                          </div>
                        </td>
                        
                        <!-- Chiếm dụng -->
                        <td v-else-if="colKey === 'occupancy' && visibleColumns.occupancy" class="py-2 px-1 text-center font-semibold text-slate-600 border-slate-200">
                          {{ getOccupancyCount(row) }}
                        </td>
                        
                        <!-- Phòng trống -->
                        <td v-else-if="colKey === 'availability' && visibleColumns.availability" class="py-2 px-1 text-center font-bold border-slate-200" :class="row.availableRooms <= 0 ? 'text-rose-600' : 'text-slate-800'">
                          {{ row.availableRooms }}
                        </td>
                        
                        <!-- Số lượng -->
                        <td v-else-if="colKey === 'quantity' && visibleColumns.quantity" class="py-2 px-1 border-slate-200" :class="Number(row.quantity) > 0 ? 'bg-sky-100/50' : 'bg-slate-50/30'">
                          <div class="relative w-full min-w-[40px] max-w-[60px] mx-auto border border-slate-300 rounded-md h-[30px] shadow-sm flex items-center" :class="isQuantityDisabled(row) ? 'bg-slate-100 cursor-not-allowed text-slate-400' : 'bg-white text-slate-800'">
                            <input type="number" v-model.number="row.quantity" min="0" :disabled="isQuantityDisabled(row)" @input="handleQuantityInput(row)" @focus="$event.target.select()" class="w-full text-center focus:outline-none text-[11px] bg-transparent border-none outline-none [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none font-bold" :class="isQuantityDisabled(row) ? 'cursor-not-allowed text-slate-400' : 'pr-4 text-slate-800'">
                            <div v-if="!isQuantityDisabled(row)" class="flex flex-col text-slate-800 absolute right-1.5 top-0 bottom-0 justify-center items-center w-3 select-none">
                              <button @click.prevent="handleIncreaseQuantity(row)" class="hover:text-black leading-[0.6] outline-none border-none bg-transparent cursor-pointer p-0"><i class="fa-solid fa-caret-up text-[9px]"></i></button>
                              <button @click.prevent="handleDecreaseQuantity(row)" class="hover:text-black leading-[0.6] outline-none border-none bg-transparent cursor-pointer p-0"><i class="fa-solid fa-caret-down text-[9px]"></i></button>
                            </div>
                          </div>
                        </td>

                        <!-- Giá phòng -->
                        <td v-else-if="colKey === 'price' && visibleColumns.price" class="py-2 px-1 border-slate-200">
                          <div class="relative w-full min-w-[70px] mx-auto border border-slate-300 rounded-md h-[30px] shadow-sm flex items-center" :class="isPriceDisabled(row) ? 'bg-slate-100 cursor-not-allowed' : 'bg-white'">
                            <input type="text" :value="formatCurrencyInput(row.price)" :disabled="isPriceDisabled(row)" @input="e => { row.price = cleanCurrencyValue(e.target.value); row.basePrice = row.price; syncAllocationToRooms(row) }" @focus="e => { if (cleanCurrencyValue(e.target.value) === 0) e.target.value = ''; e.target.select() }" class="w-full text-right pl-2 pr-5 focus:outline-none text-[11px] bg-transparent border-none outline-none font-bold" :class="isPriceDisabled(row) ? 'text-slate-400 cursor-not-allowed' : 'text-slate-800'">
                            <div v-if="!isPriceDisabled(row)" class="flex flex-col text-slate-800 absolute right-1.5 top-0 bottom-0 justify-center items-center w-3 select-none">
                              <button @click.prevent="row.price = (Number(row.price) || 0) + 50000; row.basePrice = row.price; syncAllocationToRooms(row)" class="hover:text-black leading-[0.6] outline-none border-none bg-transparent cursor-pointer p-0"><i class="fa-solid fa-caret-up text-[9px]"></i></button>
                              <button @click.prevent="row.price >= 50000 ? (row.price = (Number(row.price) || 0) - 50000, row.basePrice = row.price, syncAllocationToRooms(row)) : null" class="hover:text-black leading-[0.6] outline-none border-none bg-transparent cursor-pointer p-0"><i class="fa-solid fa-caret-down text-[9px]"></i></button>
                            </div>
                          </div>
                        </td>

                        <!-- Mã giá phòng -->
                        <td v-else-if="colKey === 'rateCode' && visibleColumns.rateCode" class="py-2 px-2 border-slate-200">
                          <select 
                            v-model="row.rateCode" 
                            @change="handleRateCodeChange(row, $event.target.value)"
                            class="w-full border border-slate-300 rounded-md h-[30px] px-2 text-slate-700 focus:outline-none shadow-sm bg-white text-[11px]"
                          >
                            <option value="">— Chọn giá phòng —</option>
                            <option v-for="rc in activeRoomRateCodes" :key="rc.id" :value="rc.Ma">{{ rc.Ma }}</option>
                          </select>
                        </td>

                        <!-- Tăng/Giảm -->
                        <td v-else-if="colKey === 'discount' && visibleColumns.discount" class="py-2 px-2 relative border-slate-200">
                          <div 
                            @click.stop="toggleDiscountPopover(row)"
                            class="w-full border border-slate-300 rounded-md h-[30px] px-2 text-slate-700 shadow-sm text-[11px] flex items-center justify-between cursor-pointer bg-white"
                          >
                            <span class="font-bold" :class="row.discountValue ? 'text-sky-600' : 'text-slate-500'">{{ getDiscountLabel(row) }}</span>
                            <i class="fa-solid fa-calculator text-slate-400 text-[10px]"></i>
                          </div>
                          
                          <!-- Popover UI -->
                          <div 
                            v-if="activeDiscountRowId === row.roomClassId" 
                            @click.stop
                            class="absolute left-1/2 -translate-x-1/2 z-[9999] bg-white border border-slate-200 rounded-lg p-2.5 shadow-xl flex flex-col gap-2 w-[185px] pointer-events-auto"
                            :class="idx < 2 ? 'top-full mt-1.5' : 'bottom-full mb-1.5'"
                          >
                            <!-- Toggle Tăng/Giảm -->
                            <div class="flex items-center gap-1.5 select-none">
                              <button 
                                type="button"
                                @click.stop="row.discountType = 'up'; calculateAdjustedPrice(row)"
                                class="flex-1 py-1 rounded text-[10px] font-extrabold cursor-pointer border transition-colors flex items-center justify-center gap-1"
                                :style="{ minHeight: '26px' }"
                                :class="row.discountType === 'up' ? 'bg-sky-100 text-sky-700 border-sky-300' : 'bg-slate-50 text-slate-400 border-slate-200 hover:bg-slate-100'"
                              >
                                <i class="fa-solid fa-angles-up text-emerald-500"></i>
                                <span>Tăng</span>
                              </button>
                              <button 
                                type="button"
                                @click.stop="row.discountType = 'down'; calculateAdjustedPrice(row)"
                                class="flex-1 py-1 rounded text-[10px] font-extrabold cursor-pointer border transition-colors flex items-center justify-center gap-1"
                                :style="{ minHeight: '26px' }"
                                :class="row.discountType === 'down' ? 'bg-sky-100 text-sky-700 border-sky-300' : 'bg-slate-50 text-slate-400 border-slate-200 hover:bg-slate-100'"
                              >
                                <i class="fa-solid fa-angles-down text-rose-500"></i>
                                <span>Giảm</span>
                              </button>
                            </div>
                            
                            <!-- Input and unit toggle -->
                            <div class="flex items-center gap-1.5">
                              <div class="relative flex-1 border border-slate-300 rounded bg-white shadow-sm flex items-center h-[26px]">
                                <input 
                                  type="text"
                                  :value="row.discountUnit === 'percent' ? row.discountValue : formatCurrencyInput(row.discountValue)"
                                  @input="e => { row.discountValue = row.discountUnit === 'percent' ? Number(e.target.value.replace(/[^\d]/g, '')) || 0 : cleanCurrencyValue(e.target.value); calculateAdjustedPrice(row) }"
                                  @focus="e => { if (cleanCurrencyValue(e.target.value) === 0) e.target.value = ''; e.target.select() }"
                                  class="w-full text-right px-1.5 focus:outline-none text-[11px] bg-transparent border-none outline-none font-bold text-slate-800"
                                />
                              </div>
                              
                              <label class="relative inline-flex items-center cursor-pointer select-none">
                                <input 
                                  type="checkbox" 
                                  :checked="row.discountUnit === 'percent'" 
                                  @change="e => { row.discountUnit = e.target.checked ? 'percent' : 'amount'; calculateAdjustedPrice(row) }"
                                  class="sr-only peer"
                                />
                                <div class="w-11 h-[20px] bg-slate-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-[20px] after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-[16px] after:w-[16px] after:transition-all peer-checked:bg-sky-500"></div>
                                <span 
                                  class="absolute text-[8px] font-black pointer-events-none select-none transition-all"
                                  :class="row.discountUnit === 'percent' ? 'left-[6px] text-white' : 'right-[7px] text-slate-500'"
                                >
                                  {{ row.discountUnit === 'percent' ? '%' : 'đ' }}
                                </span>
                              </label>
                            </div>
                            
                            <!-- Price summary preview -->
                            <div class="text-[10px] text-slate-500 border-t border-slate-100 pt-1.5 mt-0.5 flex flex-col gap-0.5 select-none">
                              <div class="flex justify-between">
                                <span>Giá gốc:</span>
                                <span class="font-bold text-slate-700">{{ formatCurrencyInput(row.basePrice || 0) }}</span>
                              </div>
                              <div class="flex justify-between">
                                <span>Giá mới:</span>
                                <span class="font-bold text-sky-600">{{ formatCurrencyInput(row.price || 0) }}</span>
                              </div>
                            </div>
                          </div>
                        </td>

                        <!-- Nâng hạng -->
                        <td v-else-if="colKey === 'upgrade' && visibleColumns.upgrade" class="py-2 px-2 border-slate-200">
                          <div class="relative">
                            <select v-model="row.upgradeClassId" @change="syncAllocationToRooms(row)" class="w-full border border-slate-300 rounded-md h-[30px] pl-2 pr-5 appearance-none focus:outline-none text-slate-700 bg-white shadow-sm cursor-pointer text-[11px]">
                              <option :value="null">Gốc</option>
                              <option v-for="rc in roomClasses" :key="rc.id" :value="rc.id">{{ rc.code }}</option>
                            </select>
                            <i class="fa-solid fa-chevron-down absolute right-2.5 top-2.5 text-slate-400 text-[10px] pointer-events-none"></i>
                          </div>
                        </td>

                        <!-- Người lớn -->
                        <td v-else-if="colKey === 'adults' && visibleColumns.adults" class="py-2 px-1 border-slate-200">
                          <div class="relative w-full min-w-[35px] max-w-[50px] mx-auto border border-slate-300 rounded-md h-[30px] bg-white shadow-sm flex items-center">
                            <input type="number" v-model.number="row.adults" min="1" @input="syncAllocationToRooms(row)" @focus="$event.target.select()" class="w-full text-center pr-4 focus:outline-none text-[11px] bg-transparent border-none outline-none [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none font-bold">
                            <div class="flex flex-col text-slate-800 absolute right-1.5 top-0 bottom-0 justify-center items-center w-3 select-none">
                              <button @click.prevent="row.adults++; syncAllocationToRooms(row)" class="hover:text-black leading-[0.6] outline-none border-none bg-transparent cursor-pointer p-0"><i class="fa-solid fa-caret-up text-[9px]"></i></button>
                              <button @click.prevent="row.adults > 1 ? (row.adults--, syncAllocationToRooms(row)) : null" class="hover:text-black leading-[0.6] outline-none border-none bg-transparent cursor-pointer p-0"><i class="fa-solid fa-caret-down text-[9px]"></i></button>
                            </div>
                          </div>
                        </td>

                        <!-- Em bé -->
                        <td v-else-if="colKey === 'babies' && visibleColumns.babies" class="py-2 px-1 border-slate-200">
                          <div class="relative w-full min-w-[35px] max-w-[50px] mx-auto border border-slate-300 rounded-md h-[30px] bg-white shadow-sm flex items-center">
                            <input type="number" v-model.number="row.babies" min="0" @input="syncAllocationToRooms(row)" @focus="$event.target.select()" class="w-full text-center pr-4 focus:outline-none text-[11px] bg-transparent border-none outline-none [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none font-bold">
                            <div class="flex flex-col text-slate-800 absolute right-1.5 top-0 bottom-0 justify-center items-center w-3 select-none">
                              <button @click.prevent="row.babies++; syncAllocationToRooms(row)" class="hover:text-black leading-[0.6] outline-none border-none bg-transparent cursor-pointer p-0"><i class="fa-solid fa-caret-up text-[9px]"></i></button>
                              <button @click.prevent="row.babies > 0 ? (row.babies--, syncAllocationToRooms(row)) : null" class="hover:text-black leading-[0.6] outline-none border-none bg-transparent cursor-pointer p-0"><i class="fa-solid fa-caret-down text-[9px]"></i></button>
                            </div>
                          </div>
                        </td>

                        <!-- Trẻ em -->
                        <td v-else-if="colKey === 'children' && visibleColumns.children" class="py-2 px-1 border-slate-200">
                          <div class="relative w-full min-w-[35px] max-w-[50px] mx-auto border border-slate-300 rounded-md h-[30px] bg-white shadow-sm flex items-center">
                            <input type="number" v-model.number="row.children" min="0" @input="syncAllocationToRooms(row)" @focus="$event.target.select()" class="w-full text-center pr-4 focus:outline-none text-[11px] bg-transparent border-none outline-none [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none font-bold">
                            <div class="flex flex-col text-slate-800 absolute right-1.5 top-0 bottom-0 justify-center items-center w-3 select-none">
                              <button @click.prevent="row.children++; syncAllocationToRooms(row)" class="hover:text-black leading-[0.6] outline-none border-none bg-transparent cursor-pointer p-0"><i class="fa-solid fa-caret-up text-[9px]"></i></button>
                              <button @click.prevent="row.children > 0 ? (row.children--, syncAllocationToRooms(row)) : null" class="hover:text-black leading-[0.6] outline-none border-none bg-transparent cursor-pointer p-0"><i class="fa-solid fa-caret-down text-[9px]"></i></button>
                            </div>
                          </div>
                        </td>

                        <!-- Giá ăn sáng trẻ em -->
                        <td v-else-if="colKey === 'childBreakfastRate' && visibleColumns.childBreakfastRate" class="py-2 px-1 border-slate-200">
                          <div class="relative w-full min-w-[90px] mx-auto border border-slate-300 rounded-md h-[30px] bg-white shadow-sm flex items-center">
                            <input type="text" :value="formatCurrencyInput(row.childBreakfastRate)" @input="e => { row.childBreakfastRate = cleanCurrencyValue(e.target.value); syncAllocationToRooms(row) }" @focus="e => { if (cleanCurrencyValue(e.target.value) === 0) e.target.value = ''; e.target.select() }" class="w-full text-right pl-2 pr-5 focus:outline-none text-[11px] bg-transparent border-none outline-none font-bold text-slate-800">
                            <div class="flex flex-col text-slate-800 absolute right-1.5 top-0 bottom-0 justify-center items-center w-3 select-none">
                              <button @click.prevent="row.childBreakfastRate = (Number(row.childBreakfastRate) || 0) + 5000; syncAllocationToRooms(row)" class="hover:text-black leading-[0.6] outline-none border-none bg-transparent cursor-pointer p-0"><i class="fa-solid fa-caret-up text-[9px]"></i></button>
                              <button @click.prevent="row.childBreakfastRate >= 5000 ? (row.childBreakfastRate = (Number(row.childBreakfastRate) || 0) - 5000, syncAllocationToRooms(row)) : null" class="hover:text-black leading-[0.6] outline-none border-none bg-transparent cursor-pointer p-0"><i class="fa-solid fa-caret-down text-[9px]"></i></button>
                            </div>
                          </div>
                        </td>

                        <!-- Ăn sáng -->
                        <td v-else-if="colKey === 'breakfast' && visibleColumns.breakfast" class="py-2 px-1 text-center border-slate-200">
                          <input type="checkbox" v-model="row.breakfastIncluded" @change="syncAllocationToRooms(row)" class="w-4 h-4 accent-blue-500 cursor-pointer rounded border-slate-300">
                        </td>
                      </template>
                    </tr>
                  </tbody>
                  
                  <tfoot class="bg-white font-bold text-slate-900 border-t border-slate-300 text-[11px]">
                    <tr>
                      <template v-for="colKey in roomsColumnOrder" :key="colKey">
                        <td v-if="colKey === 'roomType' && visibleColumns.roomType" class="py-2.5 px-2 text-left text-slate-800 border-slate-200 sticky left-0 bg-white z-10 shadow-[1px_0_0_0_#e2e8f0]">Tổng</td>
                        <td v-else-if="colKey === 'dates' && visibleColumns.dates" class="py-2.5 px-2 border-slate-200"></td>
                        <td v-else-if="colKey === 'occupancy' && visibleColumns.occupancy" class="py-2.5 px-1 text-center border-slate-200"></td>
                        <td v-else-if="colKey === 'availability' && visibleColumns.availability" class="py-2.5 px-1 text-center text-[11px] font-semibold border-slate-200">{{ allocationsSummary.availableRooms }}</td>
                        <td v-else-if="colKey === 'quantity' && visibleColumns.quantity" class="py-2.5 px-1 text-center text-[11px] font-semibold text-sky-600 bg-slate-100/30 border-slate-200">{{ allocationsSummary.quantity }}</td>
                        <td v-else-if="colKey === 'price' && visibleColumns.price" class="py-2.5 px-1 border-slate-200"></td>
                        <td v-else-if="colKey === 'rateCode' && visibleColumns.rateCode" class="py-2.5 px-2 border-slate-200"></td>
                        <td v-else-if="colKey === 'discount' && visibleColumns.discount" class="py-2.5 px-2 border-slate-200"></td>
                        <td v-else-if="colKey === 'upgrade' && visibleColumns.upgrade" class="py-2.5 px-2 border-slate-200"></td>
                        <td v-else-if="colKey === 'adults' && visibleColumns.adults" class="py-2.5 px-1 text-center text-[11px] font-semibold text-slate-800 border-slate-200">{{ allocationsSummary.adults }}</td>
                        <td v-else-if="colKey === 'babies' && visibleColumns.babies" class="py-2.5 px-1 text-center text-[11px] font-semibold text-slate-800 border-slate-200">{{ allocationsSummary.babies }}</td>
                        <td v-else-if="colKey === 'children' && visibleColumns.children" class="py-2.5 px-1 text-center text-[11px] font-semibold text-slate-800 border-slate-200">{{ allocationsSummary.children }}</td>
                        <td v-else-if="colKey === 'childBreakfastRate' && visibleColumns.childBreakfastRate" class="py-2.5 px-1 border-slate-200"></td>
                        <td v-else-if="colKey === 'breakfast' && visibleColumns.breakfast" class="py-2.5 px-1 border-slate-200"></td>
                      </template>
                    </tr>
                  </tfoot>
                </table>
              </div>
            </div>
            </div>

          </div>

          <!-- MODAL FOOTER -->
          <div class="bg-white border-t border-slate-200 px-4 py-2.5 flex flex-col sm:flex-row justify-between items-center gap-2 shrink-0 rounded-b-xl">
              <!-- Left metadata with higher contrast and dirty indicator -->
              <div class="text-xs text-slate-600 flex flex-wrap items-center gap-2 w-full sm:w-auto justify-center sm:justify-start">
                  <div class="flex items-center space-x-1.5 font-medium">
                      <i class="fa-solid fa-user-pen text-slate-400 text-xs"></i>
                      <span><strong class="text-slate-800 font-bold">{{ modalForm.createdBy || authStore.user?.username || 'system' }}</strong></span>
                  </div>
                  <div v-if="modalForm.createdAt" class="flex items-center space-x-1.5 font-medium">
                      <span class="text-slate-300">•</span>
                      <i class="fa-regular fa-clock text-slate-400 text-xs"></i>
                      <span class="text-slate-700 font-semibold">{{ formatDateTime(modalForm.createdAt) }}</span>
                  </div>
                  <div v-if="isModalFormDirty && modalForm.dbId" class="ml-2 flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-amber-50 border border-amber-200 text-amber-700 text-[11px] font-bold">
                      <span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse"></span>
                      <span>Có thay đổi chưa lưu</span>
                  </div>
              </div>

              <!-- Right action buttons with dirty tracking -->
              <div class="flex items-center space-x-2 w-full sm:w-auto justify-center sm:justify-end">
                  <button 
                    @click="closeModal"
                    :disabled="isSavingModal"
                    class="px-4 py-1.5 border border-slate-300 text-slate-700 font-bold rounded-xl hover:bg-slate-50 transition text-xs cursor-pointer bg-white disabled:opacity-50 disabled:cursor-not-allowed shadow-2xs"
                  >
                      {{ isModalReadonly ? 'Đóng' : 'Hủy bỏ' }}
                  </button>
                  <button 
                    v-if="!isModalReadonly"
                    v-feature="'fo.booking.new_booking'" @click="handleSaveNewBooking"
                    :disabled="isSavingModal || (!!modalForm.dbId && !isModalFormDirty)"
                    class="px-4 py-1.5 font-bold rounded-xl transition flex items-center space-x-1.5 text-xs border-none"
                    :class="(modalForm.dbId && !isModalFormDirty)
                      ? 'bg-slate-200 text-slate-400 border border-slate-300 cursor-not-allowed shadow-none' 
                      : [isTopBarThemeDark ? 'text-white font-bold shadow-md' : 'text-slate-900 font-extrabold shadow-md', 'hover:brightness-110 active:scale-95 cursor-pointer']"
                    :style="(!modalForm.dbId || isModalFormDirty) ? { background: topbarThemeBg } : {}"
                  >
                      <i v-if="isSavingModal" class="fa-solid fa-circle-notch animate-spin"></i>
                      <i v-else class="fa-regular fa-floppy-disk"></i>
                      <span>{{ isSavingModal ? 'Đang lưu...' : (modalForm.dbId ? (hasRoomsToAdd && isBookingInfoDirty ? 'Lưu thay đổi & Thêm phòng' : (modalSubTab === 'rooms' ? 'Thêm phòng' : 'Cập nhật Booking')) : 'Lưu Booking') }}</span>
                  </button>
              </div>
          </div>

        </div>
      </div>
    </Teleport>

    <!-- THÔNG BÁO THEO BOOKING / PHÒNG -->
    <BookingNotificationsModal
      v-model:show="isBookingNotificationsModalOpen"
      :booking="activeTab"
      :system-date="systemDate"
      :user-name="authStore.user?.name || authStore.user?.username || '—'"
      @saved="loadActiveBookingNotifications(activeTab, true)"
    />

    <Teleport to="body">
      <div v-if="isActiveBookingNotificationsOpen" class="pointer-events-none fixed left-1/2 top-2 z-[99997] w-[min(28rem,calc(100vw-2rem))] -translate-x-1/2 space-y-2">
        <TransitionGroup name="booking-notice">
          <article v-for="(notice, index) in activeBookingNotifications" :key="notice.id" class="pointer-events-auto relative rounded-lg border border-blue-200 border-l-4 border-l-blue-500 bg-blue-50 px-4 py-3 shadow-xl" :style="{ transitionDelay: `${index * 120}ms` }">
            <button class="absolute right-2 top-1 text-xl font-light text-blue-400 hover:text-blue-700" aria-label="Đóng thông báo" @click="dismissActiveBookingNotification(notice.id)">×</button>
            <p class="pr-6 text-base font-bold text-blue-600">{{ notificationRoomLabel(notice) }}</p>
            <p class="mt-0.5 whitespace-pre-wrap text-sm text-slate-700">{{ notice.description }}</p>
          </article>
        </TransitionGroup>
      </div>
    </Teleport>

    <!-- DEPOSIT MODAL MATCHING ĐẶT CỌC.html -->
    <Teleport to="body">
      <DepositModal 
        v-model:show="isDepositModalOpen" 
        :bookingId="modalForm?.dbId" 
        :bookingName="modalForm?.bookingName" 
        :bookingCode="modalForm?.bookingCode" 
        :paymentMethods="paymentMethods" 
        :currenciesList="currenciesList" 
        :department-id="isFrontdeskLikeModule ? 'FO' : 'MR'"
        :rooms="depositModalRooms"
        v-model:deposits="modalForm.deposits" 
        @update:paymentValue="modalForm.paymentValue = $event"
      />
    </Teleport>

    <!-- DỊCH VỤ BỔ SUNG MODAL (Screenshot 4 Match) -->
    <Teleport to="body">
      <ServicesModal 
        v-model:show="isServicesModalOpen" 
        :room="servicesModalRoom" 
        :targetRooms="servicesTargetRooms" 
        :hotelServicesList="hotelServicesList" 
        :systemDate="systemDate"
        :child-breakfast-config="childBreakfastConfig"
        @saved="handleServicesSaved" 
      />
    </Teleport>

    <!-- NHÂN BẢN BOOKING MODAL -->
    <Teleport to="body">
      <CopyModal 
        v-model:show="isCopyModalOpen" 
        :bookingId="activeTab?.dbId" 
        :defaultArrival="copyModalArrivalDate" 
        :defaultDeparture="copyModalDepartureDate" 
        @copied="handleCopied" 
      />
    </Teleport>

    <!-- NÂNG HẠNG PHÒNG MODAL -->
    <Teleport to="body">
      <UpgradeModal 
        v-model:show="isUpgradeModalOpen" 
        :bookingId="activeTab?.dbId" 
        :targetRooms="activeTab?.rooms ? activeTab.rooms.filter(r => selectedRows.includes(r.id)) : []" 
        :roomClasses="roomClasses" 
        :roomForms="roomForms"
        :roomRateCodes="roomRateCodes"
        @upgraded="handleUpgraded" 
      />
    </Teleport>

    <!-- QUICK UPDATE MODAL -->
    <Teleport to="body">
      <QuickUpdateModal
        v-model:show="isQuickUpdateModalOpen"
        :bookingId="activeTab?.dbId"
        :targetRooms="activeTab?.rooms ? activeTab.rooms.filter(r => selectedRows.includes(r.id) && r.status !== 2 && r.status !== 3 && r.status !== 'Checked Out' && r.status !== 'Cancelled') : []"
        :system-date="systemDate"
        :current-module="currentBookingModule"
        :allow-sale-inhouse-rate-departure="String(hotelSettings?.AllowReserUpdateRate_DeptDateRoomInhouse ?? '0') === '1'"
        @saved="handleQuickUpdateSaved"
      />
    </Teleport>

    <!-- THÔNG TIN KHÁCH MODAL -->
    <GuestInfoModal
      :show="isGuestInfoModalOpen"
      :bookingId="activeTab?.dbId"
      @close="isGuestInfoModalOpen = false"
      @saved="handleGuestInfoSaved"
    />

    <!-- XÓA DỊCH VỤ BỔ SUNG MODAL -->
    <Teleport to="body">
      <DeleteServiceModal
        v-model:show="isDeleteServiceModalOpen"
        :room="deleteServiceModalRoom"
        :targetRooms="deleteServiceModalTargetRooms"
        :systemDate="systemDate"
        @deleted="handleServiceDeleted"
      />
    </Teleport>

    <!-- THÊM GIƯỜNG MODAL -->
    <Teleport to="body">
      <ExtraBedModal
        v-model:show="isExtraBedModalOpen"
        :room="extraBedModalRoom"
        :systemDate="systemDate"
        @saved="handleExtraBedSaved"
      />
    </Teleport>

    <!-- CHI TIẾT ĂN SÁNG TRẺ EM MODAL -->
    <Teleport to="body">
      <ChildBreakfastModal
        v-model:show="isChildBreakfastModalOpen"
        :room="selectedRoomForBreakfast"
        :bookingId="activeTab?.dbId"
        @saved="onChildBreakfastSaved"
      />
    </Teleport>

    <!-- YÊU CẦU ĐẶC BIỆT MODAL -->
    <Teleport to="body">
      <SpecialRequestsModal
        v-model:show="isSpecialRequestsModalOpen"
        :room="specialRequestsModalRoom"
        @saved="handleSpecialRequestsSaved"
      />
    </Teleport>

    <!-- HỦY PHÒNG / HỦY ĐẶC ĐĂNG KÝ MODAL -->
    <Teleport to="body">
      <CancelReasonModal
        v-model:show="isCancelReasonModalOpen"
        :title="cancelModalTitle"
        :subTitle="cancelModalSubTitle"
        @confirm="handleConfirmCancelReason"
      />
      <RestoreCancelledRoomsModal
        v-model:show="isRestoreRoomsModalOpen"
        :booking-id="activeTab?.dbId"
        :booking-code="activeTab?.bookingCode || activeTab?.id"
        :booking-name="activeTab?.bookingName"
        @restored="handleCancelledRoomsRestored"
      />
    </Teleport>

    <!-- CHARGE NOSHOW MODAL -->
    <Teleport to="body">
      <ChargeNoshowModal
        v-model:show="isChargeNoshowModalOpen"
        :daily-room-prices="chargeNoshowDailyPrices"
        :bookingId="chargeNoshowBookingId"
        :bookingName="chargeNoshowBookingName"
        :guestName="chargeNoshowGuestName"
        :roomId="chargeNoshowRoomId"
        :roomNumber="chargeNoshowRoomNumber"
        :arrivalDate="chargeNoshowArrivalDate"
        :departureDate="chargeNoshowDepartureDate"
        :roomRate="chargeNoshowRoomRate"
        :rooms="chargeNoshowRooms"
        @saved="handleChargeNoshowSaved"
      />
    </Teleport>

    <!-- MODAL XEM TRƯỚC VÀ IN ẤN (DÒNG 346, 347, 348) -->
    <BookingPrintPreviewModal
      :isOpen="isPrintPreviewModalOpen"
      :initialType="printPreviewModalType"
      :initialShowPrice="printPreviewModalShowPrice"
      :printData="printBookingModalData"
      :selectedServices="selectedPrintServices"
      :selectedRooms="selectedPrintRooms"
      @close="isPrintPreviewModalOpen = false"
      @openServiceSelect="isPrintServiceSelectModalOpen = true"
    />

    <!-- MODAL CHỌN DỊCH VỤ IN (CHO SALES & LỄ TÂN) -->
    <PrintServiceSelectModal
      :isOpen="isPrintServiceSelectModalOpen"
      :services="printBookingModalData?.services || []"
      :initialSelectedIds="(selectedPrintServices || []).map(s => s.id)"
      @close="isPrintServiceSelectModalOpen = false"
      @confirm="handleConfirmSelectedPrintServices"
    />

    <!-- Global Loading Overlay -->
    <LoadingOverlay :show="isLoading" />
  </div>
</template>

<style src="./CreateRegistrationPage.css"></style>

<style>
.booking-notice-enter-active,
.booking-notice-leave-active { transition: opacity .25s ease, transform .25s ease; }
.booking-notice-enter-from,
.booking-notice-leave-to { opacity: 0; transform: translateY(-12px) scale(.97); }
.cancelled-room,
.cancelled-room span,
.cancelled-room td {
  color: #b91c1c !important;
}
</style>
