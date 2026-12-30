<script setup>
import { cancelMirrorIds } from '@/utils/service-cancel-selection'
import { checkoutStayStatusLabel } from '@/utils/checkout-stay-status'
import { checkoutServiceDescription } from '@/utils/checkout-service-description'
import { ref, computed, onMounted, onUnmounted, onActivated, onDeactivated, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { frontdeskModulePath } from '@/utils/module-route'
import {
  Plus,
  PlusSquare,
  Scissors,
  Layers,
  Printer,
  FileText,
  FileX,
  Trash2,
  RotateCcw,
  CreditCard,
  Filter,
  LogOut,
  Search,
  Calendar,
  ChevronDown,
  ChevronLeft,
  ChevronRight,
  RefreshCw,
  Inbox,
  ArrowRightLeft,
  X
} from '@lucide/vue'
import { fetchBookings, transferBookingRoomServicesFolio, splitBookingRoomServicesFolio, fetchQuickTransferCandidates, quickTransferBookingRoomServices, cancelBookingRoomServices, transferPaymentFolio, splitPayment, transferPayments, fetchSystemDate, deleteBookingPayment, updatePayment, updateBookingNoPost, updateBookingRoomNoPost, checkoutRoom, checkoutChild, previewCheckoutRooms, checkoutBooking, restoreRoomCheckout, restoreGuestCheckout, restoreBookingCheckout, postRoomCharge, fetchServiceBillDetails } from '@/services/booking-service'
import http from '@/services/http'
import { isCheckedOutRecord } from '@/utils/checkout-status'
import { billBelongsToCurrentRoom, isMasterBillRecord, isMasterOwnedBill, serviceBillCurrentGuestId, serviceBillMovedOffRoom } from '@/utils/service-bill-ownership'
import { deletedServiceBills, filterDeletedPayments, filterServiceItems, normalizeServiceDate } from '@/utils/service-filter'
import { clearCheckoutSelection, loadCheckoutSelection, saveCheckoutSelection } from '@/utils/checkout-selection-storage'
import { isFromOtherTab } from '@/utils/broadcast-origin'
import LoadingOverlay from '@/components/LoadingOverlay.vue'
import AdjustRoomRateModal from './components/AdjustRoomRateModal.vue'
import SingleDatePicker from '@/components/SingleDatePicker.vue'
import echo from '@/services/echo'
import { useUiStore } from '@/stores/ui-store'
import { useAuthStore } from '@/stores/auth-store'
import { usePermission } from '@/composables/usePermission'
import { createInvoiceGuard } from '@/utils/screen-features'

const uiStore = useUiStore()
const authStore = useAuthStore()
const { can } = usePermission()
// Phân quyền màn hình 08/12: nút không có quyền chức năng thì tô xám, không bấm được.
const { allowed: invoiceCan, lockTitle: invoiceLockTitle } = createInvoiceGuard(can)
const route = useRoute()
const router = useRouter()
// Route context only restricts the shared Sale view. It never grants API access.
const checkoutInvoiceMutationAllowed = ref(false)
const isSaleInvoiceReadOnly = computed(() => (
  checkoutInvoiceMutationAllowed.value !== true
  || String(route.path || '').replace(/\/$/u, '') === '/reservation'
  || String(route.query.module || '').toLowerCase() === 'sale'
  || ['1', 'true'].includes(String(route.query.readOnly || '').toLowerCase())
))
// Dòng 448: module Quản lý cho chọn bộ phận thanh toán FO hoặc AC (mặc định FO); Lễ tân chỉ có FO.
const paymentDepartmentOptions = computed(() => (
  String(route.path || '').startsWith('/reports') ? ['FO', 'AC'] : ['FO']
))
const loadCheckoutInvoiceCapability = async () => {
  checkoutInvoiceMutationAllowed.value = false
  try {
    const response = await http.get('/bookings/init-dropdowns')
    checkoutInvoiceMutationAllowed.value = response.data?.data?.booking_capabilities?.checkout_invoice_mutation_allowed === true
  } catch (error) {
    checkoutInvoiceMutationAllowed.value = false
  }
}
const denySaleInvoiceMutation = () => {
  if (!isSaleInvoiceReadOnly.value) return false
  uiStore.showToast('Hóa đơn trong màn hình Sale chỉ được xem.', 'warning')
  return true
}
const canAdjustRoomRate = ref(false)
const canModifyRateBillService = ref(false)

const loadCheckoutRolePermissions = async () => {
  try {
    const response = await http.get('/hotel-configs', { params: { name: 'RoleUserAdjustRoomRate' } })
    const roleConfig = String(response.data?.data?.[0]?.value ?? '')
    const allowedRoles = roleConfig.split(/[,;|]+/).map(role => role.trim().toLowerCase()).filter(role => role && role !== '0')
    const userRoles = [
      ...(authStore.roles || []).flatMap(role => [role.role_code, role.role_name]),
      authStore.user?.job_title_code,
      authStore.user?.job_title,
      authStore.user?.department_code,
      authStore.user?.department,
    ].map(role => String(role || '').trim().toLowerCase()).filter(Boolean)

    canAdjustRoomRate.value = allowedRoles.some(role => userRoles.includes(role))
  } catch (error) {
    canAdjustRoomRate.value = false
  }
}

const onCheckoutRoleConfigUpdated = event => {
  if (event?.detail?.name === 'RoleUserAdjustRoomRate') loadCheckoutRolePermissions()
  if (event?.detail?.name === 'RuleUserModifyRateBillService') loadServiceBillAdjustmentPermission()
}

const loadServiceBillAdjustmentPermission = async () => {
  try {
    const response = await http.get('/hotel-configs', { params: { name: 'RuleUserModifyRateBillService' } })
    const allowedRoles = String(response.data?.data?.[0]?.value ?? '')
      .split(/[,;|]+/)
      .map(role => role.trim().toLowerCase())
      .filter(role => role && role !== '0')
    const userRoles = [
      ...(authStore.roles || []).flatMap(role => [role.role_code, role.role_name]),
      authStore.user?.job_title_code,
      authStore.user?.job_title,
      authStore.user?.department_code,
      authStore.user?.department,
    ].map(role => String(role || '').trim().toLowerCase()).filter(Boolean)

    canModifyRateBillService.value = allowedRoles.some(role => userRoles.includes(role))
  } catch (error) {
    canModifyRateBillService.value = false
  }
}

const stripTrailingQuantitySuffix = value => String(value || '').replace(/\s+\(\d+\)$/u, '').trim()

const getServiceRoomFlag = service => {
  const value = service?.is_room ?? service?.isRoom
  if (value === undefined || value === null || value === '') return 1
  return Number(value) === 1 ? 1 : 0
}

// Sidebar collapse state
const isSidebarCollapsed = ref(false)
const toggleSidebar = () => {
  isSidebarCollapsed.value = !isSidebarCollapsed.value
}

// UI State
const systemDate = ref(authStore.systemDate || localStorage.getItem('pms_system_date') || '')
const searchQuery = ref('')
const registerFilter = ref('current')
const showRegisterFilterDropdown = ref(false)
const filterDateScope = ref('today')
const filterDepartureChecked = ref(false)
const filterDateFrom = ref('')
const filterDateTo = ref('')
const appliedCheckoutFilter = ref({
  register: 'current',
  departureEnabled: false,
  dateFrom: '',
  dateTo: '',
})
const showAllGuestsInRoom = ref(false)
const serviceFilter = ref(null)

function localDateInput(value = new Date()) {
  const d = value instanceof Date ? value : new Date(value)
  if (Number.isNaN(d.getTime())) return ''
  const y = d.getFullYear()
  const m = String(d.getMonth() + 1).padStart(2, '0')
  const day = String(d.getDate()).padStart(2, '0')
  return `${y}-${m}-${day}`
}

function shiftDate(dateInput, days) {
  const date = new Date(`${dateInput}T00:00:00`)
  if (Number.isNaN(date.getTime())) return dateInput
  date.setDate(date.getDate() + days)
  return localDateInput(date)
}

function isPostedBookingService(service) {
  return Number(service?.is_posted ?? service?.isPosted) === 1
    || Boolean(service?.service_bill_id || service?.serviceBillId)
}
function setFilterDatesForScope(scope = filterDateScope.value) {
  const base = localDateInput(systemDate.value || new Date())
  if (scope === 'today') {
    filterDateFrom.value = base
    filterDateTo.value = base
  } else if (scope === 'yesterday') {
    const yesterday = shiftDate(base, -1)
    filterDateFrom.value = yesterday
    filterDateTo.value = yesterday
  } else if (scope === 'this_week') {
    const d = new Date(`${base}T00:00:00`)
    const mondayOffset = (d.getDay() + 6) % 7
    filterDateFrom.value = shiftDate(base, -mondayOffset)
    filterDateTo.value = shiftDate(filterDateFrom.value, 6)
  } else if (scope === 'this_month') {
    const d = new Date(`${base}T00:00:00`)
    const first = new Date(d.getFullYear(), d.getMonth(), 1)
    const last = new Date(d.getFullYear(), d.getMonth() + 1, 0)
    filterDateFrom.value = localDateInput(first)
    filterDateTo.value = localDateInput(last)
  }
}

function dateOnly(value) {
  if (!value) return ''
  const text = String(value)
  const iso = text.match(/^(\d{4}-\d{2}-\d{2})/)
  if (iso) return iso[1]
  const vn = text.match(/^(\d{2})\/(\d{2})\/(\d{4})$/)
  return vn ? `${vn[3]}-${vn[2]}-${vn[1]}` : localDateInput(value)
}

function isDateInRange(value, from, to) {
  const date = dateOnly(value)
  if (!date || !from || !to) return true
  return date >= from && date <= to
}

function isVirtualBooking(booking) {
  return Boolean(
    booking.rawBooking?.is_virtual ||
    booking.roomItems?.some(room => room.isVirtual)
  )
}

async function applyCheckoutFilters() {
  appliedCheckoutFilter.value = {
    register: registerFilter.value,
    departureEnabled: filterDepartureChecked.value,
    dateFrom: filterDepartureChecked.value ? filterDateFrom.value : '',
    dateTo: filterDepartureChecked.value ? filterDateTo.value : '',
  }
  showRegisterFilterDropdown.value = false
  clearCheckoutPanels()
  await loadCheckoutBookings()
}

function resetCheckoutFilterDraft() {
  registerFilter.value = appliedCheckoutFilter.value.register
  filterDepartureChecked.value = appliedCheckoutFilter.value.departureEnabled
  filterDateFrom.value = appliedCheckoutFilter.value.dateFrom
  filterDateTo.value = appliedCheckoutFilter.value.dateTo
  showRegisterFilterDropdown.value = false
}

function copyFilterDate(source) {
  if (source === 'from' && filterDateFrom.value) {
    filterDateTo.value = filterDateFrom.value
  } else if (source === 'to' && filterDateTo.value) {
    filterDateFrom.value = filterDateTo.value
  }
  filterDateScope.value = 'custom'
}
function openDatePicker(event) {
  const input = event.currentTarget?.querySelector('input')
  if (!input || input.disabled) return
  try {
    if (typeof input.showPicker === 'function') input.showPicker()
    else input.focus()
  } catch (_) {
    input.focus()
  }
}
function handleFilterScopeChange() {
  if (filterDepartureChecked.value && filterDateScope.value !== 'custom') setFilterDatesForScope(filterDateScope.value)
}

watch(filterDepartureChecked, checked => {
  if (!checked) {
    filterDateScope.value = 'today'
    filterDateFrom.value = ''
    filterDateTo.value = ''
  } else if (!filterDateFrom.value || !filterDateTo.value) {
    setFilterDatesForScope(filterDateScope.value)
  }
})

const isNoPost = ref(false)
const noPostSaving = ref(false)

const selectedGuest = ref('Guest 1')
const selectedGuestId = ref(null)
const roomNumber = ref('')
const noteText = ref('')
const activeFolioTab = ref('A')

const showCheckoutModal = ref(false)
const checkoutGuestIds = ref([])
const checkoutError = ref('')
const checkoutUnpaidRooms = ref([])
const earlyCheckoutData = ref(null)
const checkoutPreview = ref(null)
// Bill chưa thanh toán của khách đã check out: không chặn trả phòng, chỉ cảnh báo trên form xác nhận.
const checkedOutGuestUnpaidWarnings = computed(() => (checkoutPreview.value?.rooms || []).flatMap(room =>
  (room.checked_out_guest_unpaid_bills || []).map(bill => ({ ...bill, room_id: room.room_id, room_number: room.room_number || room.room_id }))
))
const showEarlyChargeModal = ref(false)
const earlyChargeDateOptions = ref([])
const earlyChargeDates = ref([])
const earlyChargePercent = ref(100)

const mergeServiceBills = (...groups) => {
  const seen = new Set()
  return groups.flat().filter(bill => {
    const key = bill?.Ma ?? bill?.id
    if (key === undefined || key === null) return true
    if (seen.has(String(key))) return false
    seen.add(String(key))
    return true
  })
}

// A transferred bill keeps its original Master IDs for audit; only the current owner decides visibility here.
const hasCurrentBillOwner = value => value !== undefined && value !== null && String(value) !== '' && String(value) !== '0'
const isCheckoutMasterBill = (bill, booking) => (
  !hasCurrentBillOwner(bill?.RentalRoomId2)
  && !hasCurrentBillOwner(bill?.CustomerId2)
  && isMasterOwnedBill(bill, booking)
)

// Modal states
import AddServiceModal from './components/AddServiceModal.vue'
import AddHousekeepingServiceModal from './components/AddHousekeepingServiceModal.vue'
import QuickTransferBillModal from './components/QuickTransferBillModal.vue'
import PrepaymentModal from './components/PrepaymentModal.vue'
import PaymentModal from './components/PaymentModal.vue'
import FilterServiceModal from './components/FilterServiceModal.vue'
import TransferServiceModal from './components/TransferServiceModal.vue'
import CheckoutColumnFilter from './components/CheckoutColumnFilter.vue'
import CheckoutColumnSettings from './components/CheckoutColumnSettings.vue'
import { applyColumnFilters, columnFilterOptions, hasActiveColumnFilter, mergeColumnLayout, savedColumnLayout } from '@/utils/checkout-column-filters'
import TransferPaymentModal from './components/TransferPaymentModal.vue'
import SplitServiceModal from './components/SplitServiceModal.vue'
import PrintPreviewModal from './components/PrintPreviewModal.vue'
import { renderPrintSlot } from '@/utils/print-slot'
import { PRINT_SLOTS, buildInvoiceTemplateData } from '@/utils/print-slot-data'
import CheckoutInvoicePaper from './components/CheckoutInvoicePaper.vue'
import CancelServiceModal from './components/CancelServiceModal.vue'
import SplitDepositModal from './components/SplitDepositModal.vue'
import DeletePaymentModal from './components/DeletePaymentModal.vue'
import DebtSettlementModal from './components/DebtSettlementModal.vue'
const showAddServiceModal = ref(false)
const showAdjustRoomRateModal = ref(false)
const showHousekeepingServiceModal = ref(false)
const showQuickTransferBillModal = ref(false)
const quickTransferCandidates = ref([])
const quickTransferLoadingText = ref('')
const showPrepaymentModal = ref(false)
const showPaymentModal = ref(false)
const showFilterServiceModal = ref(false)
const showTransferServiceModal = ref(false)
const transferServiceError = ref('')
const showTransferPaymentModal = ref(false)
const showDeletePaymentModal = ref(false)
const showDebtSettlementModal = ref(false)
const transferPaymentError = ref('')
const showSplitServiceModal = ref(false)
const showCancelServiceModal = ref(false)
const showSplitDepositModal = ref(false)
const roomAdjustment = ref(null)
const housekeepingAdjustment = ref(null)

// Phòng late check-in: ngày đến ban đầu là ngày late check-in sớm nhất (ngày đến bị dời sau đó).
const selectedRoomOriginalArrivalDate = computed(() => {
  // Giữ nguyên chuỗi datetime; AddServiceModal tự đổi về ngày theo múi giờ.
  const lateDates = (selectedRoomItem.value?.rawRoom?.late_checkins || [])
    .map(item => item.late_checkin_date)
    .filter(Boolean)
    .sort((a, b) => new Date(a) - new Date(b))
  return lateDates[0] ? String(lateDates[0]) : ''
})
// Đứng tại phòng: hiển thị đúng giai đoạn ở và hạng của phòng; đứng tại Master: ngày của booking, Phòng/Hạng để trống.
const registrationStayLabel = computed(() => {
  if (!selectedBooking.value) return '--'
  const rawRoom = selectedRoomItem.value?.rawRoom
  const arrival = rawRoom ? rawRoom.arrival_date : selectedBooking.value.arrivalDate
  const departure = rawRoom ? rawRoom.departure_date : selectedBooking.value.departureDate
  return `${formatDate(arrival)} - ${formatDate(departure)}`
})
// Note 1/11: Trạng thái ở Thông tin đăng ký. Master xét bookings.status + ngày đến/đi của booking;
// đứng tại phòng xét booking_rooms.status + ngày đến/đi của phòng, so với ngày hệ thống.
// 0: ngày đến = ngày hệ thống -> Due In, khác -> Reservation; 1: ngày đi = ngày hệ thống -> Due Out, khác -> Inhouse;
// 2: Check out; 4: Noshow.
const REGISTRATION_STATUS_CLASS = {
  'Reservation': 'text-sky-600',
  'Due In': 'text-amber-600',
  'Inhouse': 'text-emerald-600',
  'Due Out': 'text-orange-600',
  'Check out': 'text-rose-600',
  'Noshow': 'text-slate-500',
}
const registrationStatus = computed(() => {
  if (!selectedBooking.value) return { label: '--', className: 'text-slate-500' }
  const rawRoom = selectedRoomItem.value?.rawRoom
  const source = rawRoom || selectedBooking.value.rawBooking || {}
  const status = Number(source.status)
  const arrival = rawRoom ? rawRoom.arrival_date : selectedBooking.value.arrivalDate
  const departure = rawRoom ? rawRoom.departure_date : selectedBooking.value.departureDate
  // So ngày qua formatDate để cùng cách đổi múi giờ (ngày dạng UTC từ API).
  const label = checkoutStayStatusLabel({
    status,
    arrival: arrival ? formatDate(arrival) : '',
    departure: departure ? formatDate(departure) : '',
    systemDate: formatDate(systemDate.value || authStore.systemDate),
  })
  return { label, className: REGISTRATION_STATUS_CLASS[label] || 'text-slate-500' }
})
const registrationRoomLabel = computed(() => {
  if (!selectedRoomItem.value) return ''
  const roomClass = selectedRoomItem.value.rawRoom?.room_class
  return [roomNumber.value || selectedRoomItem.value.roomNumber, roomClass?.code || roomClass?.name].filter(Boolean).join(' - ')
})

const checkoutGuests = computed(() => selectedRoomItem.value?.allGuests?.filter(g => g?.id) || [])
// Note 27/11: dòng khách đã check out lẻ (Đăng ký cũ, phòng còn khách ở) -> khôi phục từng khách.
const isGuestRestoreCheckout = computed(() => Boolean(selectedRoomItem.value?.isPartialCheckoutView))
const isRestoreCheckout = computed(() => {
  if (isGuestRestoreCheckout.value) return true
  if (selectedRoomItem.value) return Number(selectedRoomItem.value.rawRoom?.status ?? selectedRoomItem.value.status) === 2
  return Number(selectedBooking.value?.rawBooking?.status ?? selectedBooking.value?.status) === 2
})
const openCheckoutModal = async () => {
  if (denySaleInvoiceMutation()) return
  const checkedRooms = selectedCheckoutRooms.value
  if (!selectedBooking.value && checkedRooms.length === 0) return
  if (checkedRooms.length > 0) {
    if (checkedRooms.some(({ room }) => room.isVirtual)) {
      uiStore.showToast('Folio phòng ảo chỉ dùng cho dịch vụ, không thể chọn checkout.', 'warning')
      return
    }
    selectedBooking.value = checkedRooms[0].booking
    selectedRoomItem.value = checkedRooms.length === 1 ? checkedRooms[0].room : null
  } else {
    // Đăng ký cũ: phòng đã checkout (hoặc dòng khách checkout lẻ) được tick chọn là dòng cần khôi phục, không lấy phòng đang đứng xem.
    const checkedOutRooms = allBookingsList.value.flatMap(booking => (
      (booking.roomItems || [])
        .filter(room => room.checked && !room.isVirtual && (room.isPartialCheckoutView || Number(room.rawRoom?.status ?? room.status) === 2))
        .map(room => ({ booking, room }))
    ))
    if (checkedOutRooms.length > 1) {
      uiStore.showToast('Chỉ khôi phục checkout từng phòng, vui lòng chọn một phòng.', 'warning')
      return
    }
    if (checkedOutRooms.length === 1) await selectRoomItemRow(checkedOutRooms[0].booking, checkedOutRooms[0].room)
  }
  if (selectedRoomItem.value?.isVirtual) {
    uiStore.showToast('Folio phòng ảo chỉ dùng cho dịch vụ, không thể checkout.', 'warning')
    return
  }
  checkoutError.value = ''
  checkoutUnpaidRooms.value = []
  earlyCheckoutData.value = null
  checkoutPreview.value = null

  if (isRestoreCheckout.value) {
    // Khôi phục khách checkout lẻ: mặc định chọn sẵn các khách đã checkout của dòng đang xem.
    checkoutGuestIds.value = isGuestRestoreCheckout.value ? activeCheckoutGuests(selectedRoomItem.value).map(guest => guest.id) : []
    showCheckoutModal.value = true
    return
  }

  // Thu thập danh sách ID phòng cần checkout
  let targetRoomIds = []
  if (checkedRooms.length > 0) {
    targetRoomIds = checkedRooms.map(({ room }) => room.roomId || room.id)
  } else if (selectedRoomItem.value) {
    targetRoomIds = [selectedRoomItem.value.roomId || selectedRoomItem.value.id]
  } else if (selectedBooking.value) {
    // Master checkout: check all rooms in this booking
    targetRoomIds = (selectedBooking.value.roomItems || [])
      .filter(r => !r.isVirtual && !r.isCheckedOut)
      .map(r => r.roomId || r.id)
  }

  // Kiểm tra trước điều kiện thanh toán
  if (selectedBooking.value && targetRoomIds.length > 0) {
    isServiceOperationLoading.value = true
    try {
      const response = await previewCheckoutRooms(selectedBooking.value.bookingId, targetRoomIds)
      checkoutPreview.value = response.data?.data || null
      const previewRooms = response.data?.data?.rooms || []
      const unpaidRooms = []
      previewRooms.forEach(fr => {
        if (!fr.eligible && ['unpaid_bills', 'unpaid_bill', 'unpaid_debt', 'unpaid_master'].includes(fr.code)) {
          const matched = (selectedBooking.value.roomItems || []).find(ri => String(ri.roomId || ri.id) === String(fr.room_id))
          unpaidRooms.push({
            room_id: fr.room_id,
            room_number: fr.room_number || matched?.roomNumber || fr.room_id,
            guest_name: matched?.guestName || 'Guest'
          })
        }
      })

      // Dòng 547: phòng có nhiều khách thì vẫn mở form chọn khách để check out lẻ khách không còn nợ;
      // server kiểm tra bill chưa thanh toán theo đúng khách được chọn (out cả phòng vẫn xét cả phòng).
      const singleRoom = checkedRooms.length === 1 ? checkedRooms[0].room : (checkedRooms.length === 0 ? selectedRoomItem.value : null)
      const canCheckoutSingleGuest = Boolean(singleRoom) && checkoutGuestOptions(singleRoom).length > 1
      // Nếu có phòng chưa thanh toán -> mở trực tiếp form Thông Báo (ảnh 4), KHÔNG mở form Xác Nhận (ảnh 3)
      if (unpaidRooms.length > 0 && !canCheckoutSingleGuest) {
        checkoutUnpaidRooms.value = unpaidRooms
        showCheckoutModal.value = true
        return
      }
    } catch (err) {
      if (Array.isArray(err?.response?.data?.data?.unpaid_rooms) && err.response.data.data.unpaid_rooms.length > 0) {
        checkoutUnpaidRooms.value = err.response.data.data.unpaid_rooms
        showCheckoutModal.value = true
        return
      }
    } finally {
      isServiceOperationLoading.value = false
    }
  }

  checkoutGuestSelections.value = Object.fromEntries(
    checkedRooms.map(({ room }) => [room.id, activeCheckoutGuests(room).map(guest => guest.id)])
  )
  checkoutGuestIds.value = checkedRooms.length === 1
    ? checkoutGuestOptions(checkedRooms[0].room).map(guest => guest.id)
    : (selectedRoomItem.value ? checkoutGuestOptions(selectedRoomItem.value).map(guest => guest.id) : [])
  showCheckoutModal.value = true
  if (checkedRooms.length > 1) loadCheckoutPreview(checkedRooms)
}
const loadCheckoutPreview = async (checkedRooms) => {
  isServiceOperationLoading.value = true
  try {
    const response = await previewCheckoutRooms(selectedBooking.value.bookingId, checkedRooms.map(({ room }) => room.roomId || room.id))
    checkoutPreview.value = response.data?.data || null
    const failed = (checkoutPreview.value?.rooms || []).filter(room => !room.eligible)
    checkoutError.value = failed.length ? `${failed.length} phòng chưa đủ điều kiện checkout, chỉ các phòng hợp lệ được trả phòng.` : ''
  } catch (err) {
    checkoutPreview.value = null
    checkoutError.value = err?.response?.data?.message || 'Không kiểm tra được điều kiện checkout.'
  } finally { isServiceOperationLoading.value = false }
}
// Sau khi trả phòng vẫn giữ Master đang xem, chỉ bỏ các lựa chọn checkout.
const resetCheckoutSelection = () => {
  allBookingsList.value.forEach(booking => {
    ;(booking.roomItems || []).forEach(room => { room.checked = false })
  })
  checkoutGuestSelections.value = {}
  checkoutGuestIds.value = []
  checkoutPreview.value = null
}
const submitCheckout = async () => {
  if (denySaleInvoiceMutation()) return
  checkoutError.value = ''
  checkoutUnpaidRooms.value = []
  if (selectedRoomItem.value?.isVirtual || selectedCheckoutRooms.value.some(({ room }) => room.isVirtual)) {
    checkoutError.value = 'Folio phòng ảo chỉ dùng cho dịch vụ, không thể checkout.'
    return
  }
  if ((!isRestoreCheckout.value || isGuestRestoreCheckout.value) && selectedRoomItem.value && checkoutGuestIds.value.length === 0) { checkoutError.value = 'Phải chọn tối thiểu một khách.'; return }
  isServiceOperationLoading.value = true
  try {
    if (isGuestRestoreCheckout.value) {
      const roomId = selectedRoomItem.value.roomId || selectedRoomItem.value.id
      for (const guestId of checkoutGuestIds.value) await restoreGuestCheckout(roomId, guestId)
      showCheckoutModal.value = false
      resetCheckoutSelection()
      await refreshCheckoutData()
      uiStore.showToast('Khôi phục checkout khách thành công.', 'success')
      return
    }
    if (isRestoreCheckout.value) {
      if (selectedRoomItem.value) await restoreRoomCheckout(selectedRoomItem.value.roomId || selectedRoomItem.value.id)
      else await restoreBookingCheckout(selectedBooking.value.bookingId)
      showCheckoutModal.value = false
      await refreshCheckoutData()
      uiStore.showToast(selectedRoomItem.value ? 'Khôi phục checkout phòng thành công.' : 'Khôi phục checkout Master thành công.', 'success')
      return
    }
    const checkedRooms = selectedCheckoutRooms.value
    if (checkedRooms.length > 1) {
      if (!checkoutPreview.value) {
        const response = await previewCheckoutRooms(selectedBooking.value.bookingId, checkedRooms.map(({ room }) => room.roomId || room.id))
        checkoutPreview.value = response.data?.data || null
      }
      // Checkout phòng không checkout Master, nên công nợ Master chỉ là thông tin, không chặn trả phòng.
      const successfulRooms = []
      const failedRooms = []
      const eligibleRoomIds = new Set((checkoutPreview.value.rooms || []).filter(room => room.eligible).map(room => String(room.room_id)))
      if (eligibleRoomIds.size === 0) {
        const reasons = (checkoutPreview.value.rooms || []).map(room => `Phòng ${room.room_number || room.room_id}: ${room.message || 'Không đủ điều kiện checkout'}`)
        checkoutError.value = `Không có phòng nào đủ điều kiện checkout. ${reasons.join('; ')}`
        return
      }
      for (const { room } of checkedRooms.filter(({ room }) => eligibleRoomIds.has(String(room.roomId || room.id)))) {
        try {
          const guestIds = (checkoutGuestSelections.value[room.id] || []).filter(guestId => activeCheckoutGuests(room).some(guest => String(guest.id) === String(guestId)))
          if (guestIds.length === 0) throw new Error(`Phòng ${room.roomNumber || room.roomId} chưa có khách hợp lệ.`)
          await checkoutRoom(room.roomId || room.id, guestIds)
          successfulRooms.push(room.roomNumber || room.roomId)
        } catch (err) {
          failedRooms.push(`${room.roomNumber || room.roomId}: ${err?.response?.data?.message || err.message || 'Không đủ điều kiện checkout'}`)
        }
      }
      if (failedRooms.length > 0) {
        await refreshCheckoutData()
        checkoutError.value = `${successfulRooms.length ? `Đã checkout ${successfulRooms.length} phòng. ` : ''}Còn ${failedRooms.length} phòng chưa checkout được.`
        uiStore.showToast('Một số phòng chưa đủ điều kiện checkout.', 'warning')
        return
      }
    } else if (checkedRooms.length === 1 || selectedRoomItem.value) {
      const room = checkedRooms.length === 1 ? checkedRooms[0].room : selectedRoomItem.value
      await checkoutSelectedGuests(room, checkoutGuestIds.value)
    } else await checkoutBooking(selectedBooking.value.bookingId)
    showCheckoutModal.value = false
    // Checkout phòng: giữ Master đang xem (phòng đã out rời bộ lọc thì quay về dòng Master).
    // Checkout Master: booking rời bộ lọc hiện tại nên refresh tự xóa panel.
    resetCheckoutSelection()
    await refreshCheckoutData()
    uiStore.showToast('Checkout thành công.', 'success')
  } catch (err) {
    console.error('Checkout API error:', { status: err?.response?.status, code: err?.response?.data?.code })
    earlyCheckoutData.value = ['early_checkout', 'early_checkout_master'].includes(err?.response?.data?.code)
      ? err.response.data.data
      : null
    checkoutError.value = err?.response?.data?.message || (isRestoreCheckout.value ? 'Không thể khôi phục checkout.' : 'Không thể checkout.')
    if (!isRestoreCheckout.value && !selectedRoomItem.value && selectedCheckoutRooms.value.length === 0) {
      checkoutUnpaidRooms.value = Array.isArray(err?.response?.data?.data?.unpaid_rooms)
        ? err.response.data.data.unpaid_rooms
        : []
    }
  } finally { isServiceOperationLoading.value = false }
}
const chargeEarlyCheckout = async () => {
  if (denySaleInvoiceMutation()) return
  if (selectedRoomItem.value?.isVirtual) {
    checkoutError.value = 'Folio phòng ảo không phát sinh tiền phòng RM.'
    return
  }
  if (earlyChargeNoPost.value) {
    checkoutError.value = 'Phòng hoặc booking đang bật No Post — không thể post tiền phòng.'
    return
  }
  if (!earlyCheckoutData.value || earlyChargeDates.value.length === 0) { checkoutError.value = 'Chọn ít nhất một ngày để charge tiền phòng.'; return }
  isServiceOperationLoading.value = true
  try {
    // Task 459: không gửi mô tả riêng; server ghi mô tả chuẩn như tiền phòng thường (vd "Dịch vụ phòng nghỉ 108").
    for (const date of earlyChargeDates.value) {
      await postRoomCharge({ booking_room_id: earlyCheckoutData.value.room_id, date_from: date, date_to: date, mode: 'auto', folio: 1, charge_percent: earlyChargePercent.value, currency: 'VND' })
    }
    await refreshCheckoutData()
    showEarlyChargeModal.value = false
    earlyCheckoutData.value = null
    checkoutError.value = 'Đã charge tiền phòng các đêm còn lại. Vui lòng bấm Checkout lại.'
  } catch (err) { checkoutError.value = err?.response?.data?.message || 'Không thể charge tiền phòng.' }
  finally { isServiceOperationLoading.value = false }
}

const openEarlyChargeModal = () => {
  if (denySaleInvoiceMutation()) return
  if (!earlyCheckoutData.value) return
  if (earlyChargeNoPost.value) {
    uiStore.showToast('Phòng hoặc booking đang bật No Post — không thể post tiền phòng.', 'warning')
    return
  }
  const dates = Array.isArray(earlyCheckoutData.value.remaining_dates)
    ? earlyCheckoutData.value.remaining_dates
    : (() => {
        const range = []
        for (let date = new Date(`${earlyCheckoutData.value.remaining_from}T00:00:00`); date <= new Date(`${earlyCheckoutData.value.remaining_to}T00:00:00`); date.setDate(date.getDate() + 1)) range.push(localDateInput(date))
        return range
      })()
  earlyChargeDateOptions.value = dates
  earlyChargeDates.value = [...dates]
  earlyChargePercent.value = 100
  showEarlyChargeModal.value = true
}

const checkoutEarlyWithoutCharge = async () => {
  if (denySaleInvoiceMutation()) return
  if (!selectedRoomItem.value) return
  if (selectedRoomItem.value.isVirtual) {
    checkoutError.value = 'Folio phòng ảo chỉ dùng cho dịch vụ, không thể checkout.'
    return
  }
  isServiceOperationLoading.value = true
  try {
    await checkoutSelectedGuests(selectedRoomItem.value, checkoutGuestIds.value, { skip_remaining_room_charge: true })
    showCheckoutModal.value = false
    resetCheckoutSelection()
    await refreshCheckoutData()
    uiStore.showToast('Checkout sớm thành công.', 'success')
  } catch (err) { checkoutError.value = err?.response?.data?.message || 'Không thể checkout sớm.' }
  finally { isServiceOperationLoading.value = false }
}


const openAddHousekeepingService = () => {
  if (denySaleInvoiceMutation()) return
  // Dòng master chỉ đại diện booking; dịch vụ BP luôn hạch toán cho một phòng cụ thể.
  if (!selectedRoomItem.value) return
  // Note 27/11: phòng ảo vẫn cho phép tạo bill buồng phòng.
  if (isSelectedPostBlocked.value) {
    uiStore.showToast(noPostBlockMessage.value, 'warning')
    return
  }
  showHousekeepingServiceModal.value = true
}

// State dữ liệu thực từ CSDL
const allBookingsList = ref([])
const displayedBookingsList = ref([])
const virtualFolioLoadingRoomNumbers = ref(new Set())

const selectedCheckoutRooms = computed(() => allBookingsList.value.flatMap(booking => (
  (booking.roomItems || [])
    // Dòng xem khách đã checkout lẻ ở Đăng ký cũ không dùng để trả phòng (khách còn ở trả tại Đăng ký hiện tại).
    .filter(room => room.checked && !room.isPartialCheckoutView && Number(room.rawRoom?.status ?? room.status) === 1)
    .map(room => ({ booking, room }))
)))
const checkoutGuestSelections = ref({})
const activeCheckoutGuests = room => (room.allGuests || []).filter(guest => guest?.id)
// Trẻ em còn ở trong phòng (trẻ đã checkout không còn là lựa chọn checkout).
const activeCheckoutChildren = room => (room?.rawRoom?.children || []).filter(child => Number(child.child_status) !== 2)
// Khóa lựa chọn của trẻ em có tiền tố riêng để không trùng id khách người lớn (hai bảng khác nhau).
const CHILD_OPTION_PREFIX = 'child:'
const checkoutGuestOptions = room => [
  ...activeCheckoutGuests(room),
  ...(activeCheckoutChildren(room).map(child => ({
    id: `${CHILD_OPTION_PREFIX}${child.id}`,
    childId: child.id,
    name: child.full_name || child.name || 'Trẻ em',
    isChild: true
  })))
]
/**
 * Checkout các khách đã chọn của một phòng.
 * - Out cả phòng (chọn đủ người lớn đang ở): chỉ gọi checkout phòng, backend tự out luôn trẻ em.
 *   Không out trẻ em trước, vì nếu phòng bị chặn (vd checkout sớm cần charge) thì trẻ em đã bị out dở
 *   và lần bấm lại (charge xong / không tính phí) sẽ lỗi "Trẻ em đã checkout".
 * - Out lẻ: out trẻ em đã chọn trước (khi còn người lớn trong phòng), rồi out người lớn đã chọn.
 */
const checkoutSelectedGuests = async (room, selectedIds, options = {}) => {
  const roomId = room.roomId || room.id
  const selected = (selectedIds || []).map(id => String(id))
  const childIds = activeCheckoutChildren(room)
    .filter(child => selected.includes(`${CHILD_OPTION_PREFIX}${child.id}`))
    .map(child => child.id)
  const adultIds = activeCheckoutGuests(room)
    .filter(guest => selected.includes(String(guest.id)))
    .map(guest => guest.id)
  if (adultIds.length === 0 && childIds.length === 0) throw new Error('Phải chọn tối thiểu một khách.')
  const isFullRoom = adultIds.length > 0 && adultIds.length === activeCheckoutGuests(room).length
  if (!isFullRoom) {
    for (const childId of childIds) await checkoutChild(roomId, childId)
  }
  if (adultIds.length > 0) await checkoutRoom(roomId, adultIds, options)
}
const isCheckoutGuestSelected = (roomId, guestId) => (checkoutGuestSelections.value[roomId] || []).some(id => String(id) === String(guestId))
const toggleCheckoutGuest = (roomId, guestId, checked) => {
  const current = checkoutGuestSelections.value[roomId] || []
  checkoutGuestSelections.value = {
    ...checkoutGuestSelections.value,
    [roomId]: checked
      ? [...new Set([...current, guestId])]
      : current.filter(id => String(id) !== String(guestId))
  }
}
const selectedBooking = ref(null)
const selectedRoomItem = ref(null)
const isNoPostEnabled = value => value === true || value === 1 || ['1', 'true', 'yes'].includes(String(value ?? '').trim().toLowerCase())
const selectedBookingNoPost = computed(() => isNoPostEnabled(selectedBooking.value?.rawBooking?.no_post ?? selectedBooking.value?.no_post))
const selectedRoomNoPost = computed(() => isNoPostEnabled(selectedRoomItem.value?.rawRoom?.no_post ?? selectedRoomItem.value?.no_post))
const isSelectedPostBlocked = computed(() => selectedBookingNoPost.value || selectedRoomNoPost.value)
const isRoomChargeNoPostBlocked = computed(() => isSelectedPostBlocked.value)
const noPostBlockMessage = computed(() => selectedBookingNoPost.value
  ? 'Booking đang bật No Post — không thể post dịch vụ.'
  : 'Phòng đang bật No Post — không thể post dịch vụ.')
const findCheckoutRoomTarget = roomId => {
  const bookings = [selectedBooking.value, ...allBookingsList.value].filter(Boolean)
  for (const booking of bookings) {
    const room = (booking.roomItems || []).find(item => String(item.roomId || item.id || item.rawRoom?.id) === String(roomId))
    if (room) return { booking, room }
  }
  return null
}
const earlyChargeNoPost = computed(() => {
  const target = earlyCheckoutData.value?.room_id ? findCheckoutRoomTarget(earlyCheckoutData.value.room_id) : null
  return isNoPostEnabled(target?.booking?.rawBooking?.no_post ?? target?.booking?.no_post)
    || isNoPostEnabled(target?.room?.rawRoom?.no_post ?? target?.room?.no_post)
})

const openAddServiceModal = () => {
  if (denySaleInvoiceMutation()) return
  if (isSelectedPostBlocked.value) {
    uiStore.showToast(noPostBlockMessage.value, 'warning')
    return
  }
  showAddServiceModal.value = true
}

const clearCheckoutPanels = () => {
  allBookingsList.value.forEach(booking => {
    ;(booking.roomItems || []).forEach(room => { room.checked = false })
  })
  displayedBookingsList.value = []
  selectedBooking.value = null
  selectedRoomItem.value = null
  selectedGuest.value = 'Guest 1'
  selectedGuestId.value = null
  roomNumber.value = ''
  noteText.value = ''
  isNoPost.value = false
  activeFolioTab.value = 'A'
  selectedServiceIds.value = []
  selectedPaymentIds.value = []
  serviceFilter.value = null
  checkoutGuestSelections.value = {}
  checkoutGuestIds.value = []
  checkoutPreview.value = null
  checkoutError.value = ''
  checkoutUnpaidRooms.value = []
  clearCheckoutSessionStorage()
}

function checkoutSelectionContext() {
  return {
    branchId: authStore.activeBranch?.id || localStorage.getItem('selected_branch_id') || '',
    userId: authStore.user?.id || '',
  }
}

function saveCheckoutSessionStorage(bookingId, roomId = null, guestId = null) {
  saveCheckoutSelection(sessionStorage, {
    bookingId,
    roomId,
    guestId,
    registerScope: appliedCheckoutFilter.value.register,
  }, checkoutSelectionContext())
}

function clearCheckoutSessionStorage() {
  clearCheckoutSelection(sessionStorage)
}

const addServiceBookingInfo = computed(() => {
  if (selectedRoomItem.value) {
    const guest = selectedGuest.value || selectedRoomItem.value.guestName || (selectedBooking.value ? selectedBooking.value.name : '')
    const roomNo = selectedRoomItem.value.roomNumber ? selectedRoomItem.value.roomNumber : ''
    return roomNo ? `${guest} - ${roomNo}` : `${selectedBooking.value?.code || ''} - ${guest}`
  }
  if (selectedBooking.value) {
    return `${selectedBooking.value.code} - ${selectedBooking.value.name}`
  }
  return ''
})
const selectedServiceGroup = ref(null)
const serviceInvoiceDetails = ref([])
const isServiceInvoiceDetailsLoading = ref(false)
const selectedServiceIds = ref([])
const selectedPaymentIds = ref([])
const draggedServiceGroup = ref(null)
const draggedPayment = ref(null)
const draggedOverFolio = ref(null)
const draggedOverRoom = ref(null)
const editingDescription = ref(null)
const descriptionDraft = ref('')
const isDescriptionSaving = ref(false)
const isLoading = ref(true)
const isServiceOperationLoading = ref(false)
const showSearchDropdown = ref(false)
const showPanelGuestDropdown = ref(false)
const searchContainerRef = ref(null)
const filterContainerRef = ref(null)

function formatDate(dateStr) {
  if (!dateStr) return '--/--/----'
  const text = String(dateStr).trim()
  // Ngày dạng UTC (vd. "2026-09-01T17:00:00.000000Z" = 02/09 giờ VN) phải đổi sang giờ địa phương,
  // cắt chuỗi sẽ lùi 1 ngày khi server chạy múi giờ Asia/Ho_Chi_Minh.
  const isUtcTimestamp = /^\d{4}-\d{2}-\d{2}T.*(Z|[+-]\d{2}:?\d{2})$/.test(text)
  const ymd = !isUtcTimestamp && text.match(/^(\d{4})-(\d{2})-(\d{2})/)
  if (ymd) return `${ymd[3]}/${ymd[2]}/${ymd[1]}`
  const dmy = text.match(/^(\d{1,2})\/(\d{1,2})\/(\d{4})/)
  if (dmy) return `${String(dmy[1]).padStart(2, '0')}/${String(dmy[2]).padStart(2, '0')}/${dmy[3]}`

  const d = new Date(dateStr)
  if (isNaN(d.getTime())) return text
  const day = String(d.getDate()).padStart(2, '0')
  const month = String(d.getMonth() + 1).padStart(2, '0')
  const year = d.getFullYear()
  return `${day}/${month}/${year}`
}

function formatTime(value) {
  if (!value) return ''
  const text = String(value).trim()
  const directTime = text.match(/^(\d{1,2}):(\d{2})/)
  if (directTime) return `${String(directTime[1]).padStart(2, '0')}:${directTime[2]}`

  const sixDigitTime = text.match(/^(\d{2})(\d{2})(?:\d{2})?$/)
  if (sixDigitTime) return `${sixDigitTime[1]}:${sixDigitTime[2]}`

  const dateTime = text.match(/[T\s](\d{1,2}):(\d{2})/)
  if (dateTime) return `${String(dateTime[1]).padStart(2, '0')}:${dateTime[2]}`

  const date = new Date(value)
  if (isNaN(date.getTime())) return ''
  return `${String(date.getHours()).padStart(2, '0')}:${String(date.getMinutes()).padStart(2, '0')}`
}

function formatServiceDateTime(serviceDate, createdAt, openTime = null) {
  const date = formatDate(serviceDate || createdAt)
  const time = formatTime(openTime) || formatTime(createdAt)
  return time ? `${date} ${time}` : date
}

function formatMoney(num) {
  const value = Number(num)
  if (!Number.isFinite(value)) return '0'
  return new Intl.NumberFormat('en-US', {
    maximumFractionDigits: 2
  }).format(value)
}

function formatSummaryMoney(num) {
  const value = Number(num)
  if (!Number.isFinite(value)) return '0'
  // Keep decimal amounts visible in summary cells; this only changes display
  // formatting and never changes the value used by the checkout calculations.
  return formatMoney(value)
}

function formatInvoiceMoney(num) {
  const value = Number(num) || 0
  const hasFraction = Math.abs(value % 1) > 0.000001
  return new Intl.NumberFormat('en-US', {
    minimumFractionDigits: hasFraction ? 2 : 0,
    maximumFractionDigits: 2
  }).format(value)
}

function formatInvoiceQuantity(num) {
  const value = Number(num) || 0
  return new Intl.NumberFormat('en-US', {
    maximumFractionDigits: 6
  }).format(value)
}

const loadSystemDate = async () => {
  try {
    const res = await fetchSystemDate()
    if (res.data?.data?.system_date) {
      systemDate.value = res.data.data.system_date
      authStore.setSystemDate(res.data.data.system_date)
      if (filterDateScope.value !== 'custom') setFilterDatesForScope(filterDateScope.value)
    }
  } catch (err) {
    console.error('Lỗi khi tải ngày hệ thống:', err)
  }
}

const openAdjustRoomRateModal = async () => {
  if (denySaleInvoiceMutation()) return
  if (!canAdjustRoomRate.value) {
    uiStore.showToast('Tài khoản không có quyền điều chỉnh tiền phòng.', 'warning')
    return
  }
  if (selectedBookingNoPost.value) {
    uiStore.showToast('Booking đang bật No Post — không thể điều chỉnh tiền phòng.', 'warning')
    return
  }
  await loadSystemDate()
  showAdjustRoomRateModal.value = true
}

// Master chờ checkout: booking còn Đang ở (status=1) nhưng các phòng lưu trú đều đã checkout.
const isPendingMasterCheckout = booking => {
  if (Number(booking?.status) !== 1) return false
  const stayRooms = (booking.booking_rooms || []).filter(room => ![3, 100].includes(Number(room.status)))
  return stayRooms.length > 0 && stayRooms.every(room => isCheckedOutRecord(room))
}

// register: nạp theo nhóm khác bộ lọc đang xem (vd danh sách nơi nhận khi chuyển bill);
// assign = false chỉ trả về danh sách, không thay đổi màn hình đang xem.
const loadCheckoutBookings = async ({ register = null, assign = true, silent = false } = {}) => {
  // Task 608: silent = cập nhật ngầm (máy khác lưu booking không liên quan), không che màn hình bằng vòng quay.
  const showLoading = assign && !silent
  if (showLoading) isLoading.value = true
  try {
    const activeFilter = register
      ? { ...appliedCheckoutFilter.value, register, departureEnabled: false }
      : appliedCheckoutFilter.value
    const params = {}
    if (activeFilter.register === 'old') {
      // Đăng ký cũ gồm Master checkout, Booking còn hiệu lực có phòng checkout, booking Noshow và Hủy (status in 0, 1, 2, 3, 4).
      params.status = '0,1,2,3,4'
    } else {
      params.status = '0,1,4'
    }
    if (activeFilter.departureEnabled && activeFilter.dateFrom && activeFilter.dateTo) {
      params.from_date = activeFilter.dateFrom
      params.to_date = activeFilter.dateTo
      params.date_type = 'departure'
    }

    params.with_billing = true
    if (activeFilter.register !== 'virtual') params.stay_only = true

    // Phòng ảo không có booking: lấy folio phòng ảo theo cấu trúc giống booking để dùng lại cách hiển thị.
    const res = activeFilter.register === 'virtual'
      ? await http.get('/virtual-room-folios')
      : await fetchBookings(params)
    const list = res.data?.data || res.data || []

    const formatted = []
    list.forEach(b => {
      const code = b.booking_code || b.code || `GAL${b.id}`
      const mainGuestName = (
        (b.booking_name && b.booking_name.trim()) ||
        (b.guest_name && b.guest_name.trim()) ||
        (b.contact_name && b.contact_name.trim()) ||
        (b.customer?.full_name && b.customer.full_name.trim()) ||
        (b.customer?.name && b.customer.name.trim()) ||
        (b.company?.name && b.company.name.trim()) ||
        (b.booker?.full_name && b.booker.full_name.trim()) ||
        'Khách lẻ'
      )

      const roomItems = []
      const bookingIsCheckedOut = isCheckedOutRecord(b)
      const bookingIsVirtual = Boolean(b.is_service_only || b.is_virtual || b.is_internal || (b.booking_rooms || []).some(room => (
        room.is_virtual || room.is_internal || room.room?.is_virtual || room.room?.is_internal || String(room.room_number || '').startsWith('0')
      )))

      if (b.booking_rooms && b.booking_rooms.length > 0) {
        b.booking_rooms.forEach(r => {
          const roomNo = r.room_number || r.room || (r.room && r.room.room_number) || ''
          const isVirtualRoom = Boolean(b.is_service_only || r.is_virtual || r.is_internal || r.room?.is_virtual || r.room?.is_internal || String(r.room_number || roomNo).startsWith('0'))
          const roomIsCheckedOut = isCheckedOutRecord(r)
          // Phòng còn khách ở nhưng đã có khách checkout lẻ: Đăng ký cũ hiển thị riêng các khách đã checkout.
          const isPartialCheckoutView = activeFilter.register === 'old' && Number(r.status) === 1 && !roomIsCheckedOut
            && (r.guests || []).some(g => Number(g.status) === 2)
          // Đăng ký cũ chỉ gồm phòng đã checkout / Hủy (hoặc khách checkout lẻ). Phòng Noshow (status 4) không hiển thị,
          // tiền charge noshow nằm ở Master của booking.
          // Phòng còn ở trạng thái Đăng ký (status 0) chưa checkout nên không hiển thị, dù đã có giao dịch.
          const includeRoom = activeFilter.register === 'old'
            ? roomIsCheckedOut || Number(r.status) === 3 || isPartialCheckoutView
            : activeFilter.register === 'virtual'
              ? isVirtualRoom && [0, 1].includes(Number(r.status)) && !roomIsCheckedOut
              : Number(r.status) === 1 && !roomIsCheckedOut
          if ((!roomNo && !isVirtualRoom) || !includeRoom) return
          const displayRoomNo = roomNo || 'PM'
          
          const roomGuests = []
          if (r.guests && Array.isArray(r.guests) && r.guests.length > 0) {
            r.guests.forEach(g => {
              if ([3, 100].includes(Number(g.status)) || (Number(g.status) === 2 && activeFilter.register !== 'old')) return
              // Phòng còn khách ở: khách đang ở thuộc Đăng ký hiện tại, Đăng ký cũ chỉ hiện khách đã checkout.
              if (isPartialCheckoutView && Number(g.status) !== 2) return
              const gName = g.guest?.full_name || g.full_name || (g.first_name ? `${g.first_name} ${g.last_name || ''}`.trim() : '')
              // Mỗi liên kết khách-phòng phải hiện thành một lựa chọn riêng.
              // Không loại trùng theo tên vì hai khách có thể cùng tên.
              const guestId = g.guest_id || g.guest?.id || g.id || null
              if (gName && guestId) {
                roomGuests.push({ id: guestId, name: gName, isPrimary: Boolean(g.is_primary) })
              }
            })
          }
          // Chỉ dùng guest_name legacy khi API không trả danh sách khách hợp lệ;
          // tránh hiển thị lại khách đã checkout trong r.guest_name.
          if (roomGuests.length === 0 && r.guest_name && r.guest_name.trim()) {
            roomGuests.push({ id: null, name: r.guest_name.trim(), isPrimary: true })
          }
          if (roomGuests.length === 0) {
            roomGuests.push({ id: null, name: mainGuestName, isPrimary: true })
          }
          // Luôn đưa khách chính hiện hữu của phòng lên đầu danh sách.
          roomGuests.sort((a, b) => Number(b.isPrimary) - Number(a.isPrimary))

          // 1. Lấy từ master_service_bills / service_bills của booking nếu bill đó gắn với phòng này
          const roomBills = mergeServiceBills(r.service_bills || r.serviceBills || [], r.current_service_bills || r.currentServiceBills || [])
          const allBookingBills = mergeServiceBills(b.master_service_bills || [], b.service_bills || [], roomBills)
          // Dịch vụ phòng có bill đã về Master (đêm noshow) / phòng khác thì không tính cho phòng này nữa.
          const roomServices = (r.services || []).filter(s => !serviceBillMovedOffRoom(s, allBookingBills, r))

          let extraSvc = 0
          if (roomServices.length > 0) {
            extraSvc = roomServices
              .filter(s => getServiceRoomFlag(s) === 1 && !isRoomCharge(s) && isPostedBookingService(s))
              .reduce((acc, s) => {
                const itemTotal = Number(s.total_amount) || (Number(s.quantity || 1) * (Number(s.rate) || Number(s.price) || Number(s.amount) || 0))
                return acc + itemTotal
              }, 0)
          }

          let postedRoomCharge = 0
          let unpaidRoomCharge = 0
          const processedBillIdsInRoom = new Set()

          allBookingBills.forEach(sb => {
            if (Number(sb.Edit) === 1) return
            if (!isRoomCharge(sb)) return
              if (isMasterOwnedBill(sb, b) && !roomBills.some(roomBill => String(roomBill.Ma ?? roomBill.id) === String(sb.Ma ?? sb.id))) return
            if (billBelongsToCurrentRoom(sb, r)) {
              if (sb.Ma) processedBillIdsInRoom.add(String(sb.Ma))
              const amt = Number(sb.Amount) || 0
              postedRoomCharge += amt
              const isPaid = Number(sb.Status) === 2 || Boolean(sb.PaymentID || sb.PaymentId)
              if (!isPaid) {
                unpaidRoomCharge += amt
              }
            }
          })

          // 2. Lấy thêm dịch vụ phòng từ r.services nếu chưa có trong service_bills
          if (roomServices.length > 0) {
            roomServices.forEach(s => {
              if (getServiceRoomFlag(s) !== 1) return
              if (isRoomCharge(s) && isPostedBookingService(s)) {
                if (s.service_bill_id && processedBillIdsInRoom.has(String(s.service_bill_id))) return
                if (!s.service_bill_id && processedBillIdsInRoom.size > 0) return
                const itemTotal = Number(s.total_amount) || (Number(s.quantity || 1) * Number(s.rate || 0))
                postedRoomCharge += itemTotal
                const isPaid = Number(s.status) === 2 || Boolean(s.payment_id || s.payment_code)
                if (!isPaid) {
                  unpaidRoomCharge += itemTotal
                }
              }
            })
          }

          const masterUnpaidRoomChargeTotal = 0
          const masterRoomChargeTotal = 0
          const roomChargeTotal = postedRoomCharge
          const unpaidRoomChargeTotal = unpaidRoomCharge
          const roomSvc = extraSvc + roomChargeTotal
          const roomDepositTotal = (b.payments || [])
            .filter(payment => (
              payment.pack2 === 'DPR'
              && Number(payment.edit_flag) === 0
              && !payment.deleted_at
              && String(payment.booking_room_id) === String(r.id)
            ))
            .reduce((total, payment) => total + (Number(payment.amount) || 0), 0)

          // Tính tổng cọc/thanh toán riêng cho từng phòng
          const roomPaidAmount = (b.payments || [])
            .filter(p => (!p.edit_flag || Number(p.edit_flag) === 0) && !p.deleted_at && String(p.booking_room_id) === String(r.id))
            .reduce((sum, p) => sum + Number(p.amount || 0), 0)

          const primaryGuestId = roomGuests.find(guest => guest.isPrimary)?.id || roomGuests[0].id
          roomGuests.forEach(guest => {
            let guestSvcTotal = 0
            const processedBillIds = new Set()

            if (roomServices.length > 0) {
              roomServices.forEach(s => {
                if (!isPostedBookingService(s)) return
                if (getServiceRoomFlag(s) !== 1) return
                const sGuestId = s.guest_id || s.guestId || s.CustomerId1 || s.customerId1 || s.customer_id_1 || null
                const belongsToThisGuest = sGuestId ? (String(sGuestId) === String(guest.id)) : (String(guest.id) === String(primaryGuestId))
                
                if (belongsToThisGuest) {
                  if (s.service_bill_id) processedBillIds.add(String(s.service_bill_id))
                  const itemTotal = Number(s.total_amount) || (Number(s.quantity || 1) * (Number(s.rate) || Number(s.price) || Number(s.amount) || 0))
                  guestSvcTotal += itemTotal
                }
              })
            }

            allBookingBills.forEach(sb => {
              if (Number(sb.Edit) === 1) return
              if (isMasterOwnedBill(sb, b) && !roomBills.some(roomBill => String(roomBill.Ma ?? roomBill.id) === String(sb.Ma ?? sb.id))) return
              if (sb.Ma && processedBillIds.has(String(sb.Ma))) return
              if (billBelongsToCurrentRoom(sb, r)) {
                const billGuestId = serviceBillCurrentGuestId(sb)
                const belongsToThisGuest = billGuestId ? (String(billGuestId) === String(guest.id)) : (String(guest.id) === String(primaryGuestId))
                if (belongsToThisGuest) {
                  guestSvcTotal += Number(sb.Amount) || 0
                }
              }
            })

            guest.serviceAmount = guestSvcTotal

            const guestPaidTotal = (b.payments || [])
              .filter(p => {
                if (p.edit_flag && Number(p.edit_flag) !== 0) return false
                if (p.deleted_at) return false
                if (String(p.booking_room_id) !== String(r.id)) return false
                const pGuestId = p.guest_id || p.guestId || p.customer_id || null
                if (!pGuestId) return String(guest.id) === String(primaryGuestId)
                return String(pGuestId) === String(guest.id)
              })
              .reduce((sum, p) => sum + Number(p.amount || 0), 0)
            guest.paidAmount = guestPaidTotal
          })

          roomItems.push({
            id: `R${r.id || b.id}`,
            roomId: r.id,
            code: code,
            roomNumber: displayRoomNo,
            isVirtual: isVirtualRoom,
            isCheckedOut: roomIsCheckedOut,
            isPartialCheckoutView,
            guestName: roomGuests[0].name,
            allGuests: roomGuests,
            primaryGuestId: primaryGuestId,
            serviceAmount: roomSvc,
            extraServiceAmount: extraSvc,
            roomChargeAmount: roomChargeTotal,
            unpaidRoomChargeAmount: unpaidRoomChargeTotal,
            masterUnpaidRoomChargeAmount: masterUnpaidRoomChargeTotal,
            masterRoomChargeAmount: masterRoomChargeTotal,
            paidAmount: roomPaidAmount,
            checked: false,
            rawRoom: r
          })
        })
      }

      const allBills = mergeServiceBills(b.master_service_bills || [], b.service_bills || [])

      const masterBillsForSum = allBills.filter(sb => (
        Number(sb.Edit) !== 1
        && ![3, 4].includes(Number(sb.Status))
        && isCheckoutMasterBill(sb, b)
      ))

      // Tổng Master phải khớp với các dòng RM đang hiển thị trên bảng dịch vụ.
      // Một số bill cũ chỉ còn liên kết ở booking_room.services nên cần bổ sung
      // theo service_bill_id, đồng thời khử trùng bill đã cộng từ master_service_bills.
      const countedMasterBillIds = new Set(masterBillsForSum.map(sb => String(sb.Ma)))
      let masterServiceTotal = masterBillsForSum.reduce((sum, sb) => sum + (Number(sb.Amount) || 0), 0)
      if (b.booking_rooms) {
        b.booking_rooms.forEach(r => {
          ;(r.services || []).forEach(service => {
            if (!isRoomCharge(service)) return
            if (getServiceRoomFlag(service) !== 0) return
            // Tiền phòng set up (chưa post, chưa có bill) chỉ là dự kiến, không cộng vào Tổng DV.
            if (!isPostedBookingService(service)) return
            const linkedBillId = service.service_bill_id ? String(service.service_bill_id) : null
            if (linkedBillId && countedMasterBillIds.has(linkedBillId)) return
            if (linkedBillId) {
              const linkedBill = allBills.find(sb => String(sb.Ma) === linkedBillId)
              if (linkedBill) {
                if (Number(linkedBill.Edit) !== 1 && ![3, 4].includes(Number(linkedBill.Status)) && isCheckoutMasterBill(linkedBill, b)) {
                  masterServiceTotal += Number(linkedBill.Amount) || 0
                  countedMasterBillIds.add(linkedBillId)
                }
                // A transferred or cancelled bill cannot be restored by the legacy service fallback.
                return
              }
            }
            masterServiceTotal += Number(service.total_amount) || (Number(service.quantity || 1) * Number(service.rate || 0))
          })
        })
      }

      const masterDepositTotal = (b.payments || [])
        .filter(payment => payment.pack2 === 'DPR' && Number(payment.edit_flag) === 0 && !payment.deleted_at && !payment.booking_room_id)
        .reduce((total, payment) => total + (Number(payment.amount) || 0), 0)

      // Master Header: Chỉ tính cọc chung (không có booking_room_id)
      const masterPaidAmount = (b.payments || [])
        .filter(p => (!p.edit_flag || Number(p.edit_flag) === 0) && !p.deleted_at && !p.booking_room_id)
        .reduce((sum, p) => sum + Number(p.amount || 0), 0)

      const includeBooking = activeFilter.register === 'old'
        ? bookingIsCheckedOut || [2, 3, 4].includes(Number(b.status)) || roomItems.length > 0
        : activeFilter.register === 'virtual'
          ? bookingIsVirtual
          : true
      if (!includeBooking) return

      formatted.push({
        // Folio phòng ảo không có booking: khóa theo phòng, bookingId = null.
        id: b.virtual_folio ? `VF-${b.virtual_room_id}` : `B${b.id}`,
        bookingId: b.id,
        virtualRoomId: b.virtual_folio ? b.virtual_room_id : null,
        code: code,
        name: mainGuestName, // Tên nhóm / Tên booking
        // Master Header đại diện cho Folio Master: Tổng dịch vụ = masterServiceTotal
        totalService: masterServiceTotal,
        paidAmount: masterPaidAmount,
        arrivalDate: b.arrival_date || '',
        departureDate: b.departure_date || '',
        isVirtual: bookingIsVirtual,
        isCheckedOut: bookingIsCheckedOut,
        isPendingMasterCheckout: isPendingMasterCheckout(b),
        note: b.note || '',
        checked: false,
        roomItems: roomItems,
        rawBooking: b
      })
    })

    if (activeFilter.register === 'virtual') {
      const roomsResponse = await http.get('/rooms', {
        params: { virtual_only: true, include_inactive: true }
      })
      const virtualRooms = roomsResponse.data?.data || []
      const displayedVirtualRoomNumbers = new Set(
        formatted.flatMap(booking => booking.roomItems || [])
          .filter(room => room.isVirtual)
          .map(room => String(room.roomNumber || '').trim())
          .filter(Boolean)
      )

      virtualRooms.forEach(room => {
        const roomNumber = String(room.room_number || '').trim()
        if (!roomNumber || displayedVirtualRoomNumbers.has(roomNumber)) return

        const hasExplicitInternalFlag = Boolean(room.is_internal)
        const followsLegacyVirtualNumber = roomNumber.startsWith('0')
        const canProvisionServiceFolio = hasExplicitInternalFlag && followsLegacyVirtualNumber
        const roomItem = {
          id: `VROOM-${roomNumber}`,
          roomId: null,
          roomNumber,
          isVirtual: true,
          requiresFolio: canProvisionServiceFolio,
          configurationRequired: !canProvisionServiceFolio,
          guestName: canProvisionServiceFolio ? 'Chưa khởi tạo folio dịch vụ' : 'Cần xác minh cấu hình phòng ảo',
          allGuests: [],
          serviceAmount: 0,
          paidAmount: 0,
          checked: false,
          rawRoom: room
        }

        formatted.push({
          id: `VROOM-BOOKING-${roomNumber}`,
          bookingId: null,
          code: roomNumber,
          name: `PHÒNG ẢO ${roomNumber}`,
          totalService: 0,
          paidAmount: 0,
          arrivalDate: '',
          departureDate: '',
          isVirtual: true,
          requiresFolio: canProvisionServiceFolio,
          configurationRequired: !canProvisionServiceFolio,
          checked: false,
          roomItems: [roomItem],
          rawBooking: {
            booking_name: `PHÒNG ẢO ${roomNumber}`,
            is_service_only: true,
            virtual_room_without_folio: true,
            no_post: false
          }
        })
      })
    }

    if (!assign) return formatted
    // Lưu toàn bộ danh sách cho ô Tìm kiếm Popup
    allBookingsList.value = formatted
    // Tab Phòng ảo là danh sách chuyên biệt; hiển thị các folio phù hợp ngay,
    // còn các tab Checkout thông thường tiếp tục chờ người dùng chọn kết quả tìm kiếm.
    displayedBookingsList.value = activeFilter.register === 'virtual' ? formatted : []
  } catch (err) {
    console.error('Lỗi khi nạp danh sách booking cho Checkout:', err)
    if (!assign) return []
  } finally {
    if (showLoading) isLoading.value = false
  }
}

// notifyOthers=false khi làm mới do nhận tin từ tab/màn khác: không phát lại để các tab Hóa đơn không đẩy tin qua lại vô hạn.
const refreshCheckoutData = async ({ notifyOthers = true, silent = false } = {}) => {
  const previousDisplayedKeys = displayedBookingsList.value.map(booking => booking.id)

  await loadCheckoutBookings({ silent })

  // Dòng 509: lấy dòng đang chọn SAU khi tải xong. Người dùng có thể đã bấm sang dòng khác (vd Master)
  // trong lúc chờ tải; không được kéo lựa chọn về phòng cũ (thao tác tiếp theo sẽ lưu nhầm phòng).
  // So khớp theo khóa dòng (B<id> hoặc VF-<phòng> của folio phòng ảo không có booking).
  const currentEntryKey = selectedBooking.value ? selectedBooking.value.id : null
  const currentBookingId = selectedBooking.value ? selectedBooking.value.bookingId : null
  const currentRoomId = selectedRoomItem.value ? selectedRoomItem.value.roomId : null
  const currentGuestId = selectedGuestId.value
  const currentGuestName = selectedGuest.value

  // Giữ đúng các dòng đang hiển thị trước khi làm mới (vd. chỉ phòng ảo 001), không bung ra toàn bộ danh sách.
  if (previousDisplayedKeys.length > 0) {
    const freshByKey = new Map(allBookingsList.value.map(booking => [booking.id, booking]))
    const keptBookings = previousDisplayedKeys.map(key => freshByKey.get(key)).filter(Boolean)
    if (keptBookings.length > 0) displayedBookingsList.value = keptBookings
  }

  if (currentEntryKey) {
    const freshB = allBookingsList.value.find(b => b.id === currentEntryKey)
    if (freshB) {
      // Cập nhật lại trong displayedBookingsList nếu nó đang chứa booking này
      const displayedIdx = displayedBookingsList.value.findIndex(b => b.id === currentEntryKey)
      if (displayedIdx !== -1) {
        displayedBookingsList.value[displayedIdx] = freshB
      } else {
        displayedBookingsList.value = [freshB]
      }
      selectedBooking.value = freshB
      if (currentRoomId) {
        const freshR = freshB.roomItems.find(r => r.roomId === currentRoomId)
        if (freshR) {
          selectedRoomItem.value = freshR
          roomNumber.value = freshR.roomNumber
          const freshGuest = freshR.allGuests.find(guest => (
            currentGuestId && String(guest.id) === String(currentGuestId)
          )) || freshR.allGuests.find(guest => guest.name === currentGuestName)
            || freshR.allGuests.find(guest => String(guest.id) === String(freshR.primaryGuestId))
            || freshR.allGuests[0]
          selectedGuest.value = freshGuest?.name || freshR.guestName
          selectedGuestId.value = currentGuestId ? (freshGuest?.id || null) : null
        } else {
          // Phòng đã rời bộ lọc (vd. vừa khôi phục checkout) -> quay về dòng Master.
          selectedRoomItem.value = null
          roomNumber.value = ''
          selectedGuestId.value = null
        }
      }
    } else {
      // Booking không còn thuộc bộ lọc hiện tại -> xóa panel để không hiển thị dữ liệu cũ.
      clearCheckoutPanels()
    }
  }

  if (notifyOthers) notifyCheckoutDataChanged(currentBookingId)
}

// Báo cho màn khác trong tab (CustomEvent) và các tab khác (BroadcastChannel) rằng dữ liệu hóa đơn vừa đổi
// (post/xóa/chuyển/kéo bill, thanh toán...). source: 'checkout' để chính màn Hóa đơn của tab này bỏ qua tin của mình;
// Hóa đơn ở tab khác vẫn nhận (phân biệt bằng originTabId).
const notifyCheckoutDataChanged = (bookingId) => {
  const message = bookingId
    ? { type: 'booking-updated', bookingId, source: 'checkout' }
    : { type: 'rooms-updated', source: 'checkout' }
  if (bookingId) window.dispatchEvent(new CustomEvent('booking-updated', { detail: message }))
  if (typeof BroadcastChannel === 'undefined') return
  let bc = null
  try {
    bc = new BroadcastChannel('pms-room-updates')
    bc.postMessage(message)
  } catch (err) {
    console.warn('notifyCheckoutDataChanged broadcast error:', err)
  } finally {
    try { bc?.close() } catch { /* bỏ qua */ }
  }
}

const handleServiceAdded = async (data, options = {}) => {
  showAddServiceModal.value = false
  showHousekeepingServiceModal.value = false
  selectedPaymentIds.value = []

  await refreshCheckoutData()

  if (options.showToast !== false) {
    if (data?.skipped_no_post_rooms?.length) {
      uiStore.showToast(data.message || 'Một số phòng đang bật No Post nên đã được bỏ qua.', 'warning')
    } else {
      uiStore.showToast('Đã thêm dịch vụ thành công!', 'success')
    }
  }
}

const handlePrepaymentSuccess = async () => {
  await refreshCheckoutData()
  uiStore.showToast('Thanh toán trước thành công!', 'success')
}

// Tick chọn phòng thì chuyển luôn sang xem phòng đó, để phòng đang xem và phòng thao tác (checkout / khôi phục checkout) luôn thống nhất.
const onRoomCheckChange = (b, r, guest = null) => {
  if (r.checked) selectRoomItemRow(b, r, guest)
}

const toggleBookingCheck = (b) => {
  if (appliedCheckoutFilter.value.register === 'virtual') {
    b.checked = false
    return
  }
  if (b.roomItems) {
    b.roomItems.forEach(r => {
      r.checked = !r.isVirtual && b.checked
    })
  }
}

const servicesList = computed(() => {
  if (!selectedBooking.value) return []

  const services = []

  const withServiceBillTime = (room, service) => {
    const bills = mergeServiceBills(
      room?.service_bills || room?.serviceBills || [],
      room?.current_service_bills || room?.currentServiceBills || []
    )
    const bill = bills.find(candidate => String(candidate.Ma || candidate.id) === String(service.service_bill_id))
    return bill ? { ...service, openTime: service.open_time || service.openTime || bill.OpenTime || bill.CreatedHour } : service
  }

  const findLinkedBill = (s, roomNo = '', roomId = '') => {
    if (!selectedBooking.value?.rawBooking) return null
    const rawB = selectedBooking.value.rawBooking
    const roomBills = mergeServiceBills(
      selectedRoomItem.value?.rawRoom?.service_bills || selectedRoomItem.value?.rawRoom?.serviceBills || [],
      selectedRoomItem.value?.rawRoom?.current_service_bills || selectedRoomItem.value?.rawRoom?.currentServiceBills || []
    )
    const allBills = [
      ...(rawB.master_service_bills || []),
      ...(rawB.service_bills || []),
      ...roomBills
    ]

    if (s.service_bill_id || s.serviceBillId) {
      const targetId = String(s.service_bill_id || s.serviceBillId)
      const found = allBills.find(sb => String(sb.Ma) === targetId)
      if (found) return found
    }

    const codeVal = String(s.service_code || s.serviceCode || '').toUpperCase()
    const folioVal = String(s.folio || 1)
    const roomStr = String(roomNo || s.room_number || '').trim()

    let found = allBills.find(sb => {
      const sbFolio = String(sb.Folio || 1)
      const sbCode = String(sb.ServiceId || '').toUpperCase()
      const codeMatches = (codeVal === 'RM' && (sbCode === 'RM' || sbCode === 'ER')) ||
                          (codeVal === sbCode) ||
                          (s.department && sb.DepartmentId && String(s.department).toUpperCase() === String(sb.DepartmentId).toUpperCase())
      const folioMatches = sbFolio === folioVal || String(sb.Folio) === '3' || String(sb.Folio) === String(s.folio)
      const sbRoom = String(sb.RentalRoomId2 || sb.RentalRoomId1 || '')
      const roomMatches = (roomId && sbRoom === String(roomId)) ||
                          (roomStr && (String(sb.DescriptionServive || '').includes(roomStr) || sbRoom === roomStr))
      return codeMatches && folioMatches && roomMatches
    })

    if (found) return found

    return allBills.find(sb => {
      const sbFolio = String(sb.Folio || 1)
      const sbCode = String(sb.ServiceId || '').toUpperCase()
      const codeMatches = (codeVal === 'RM' && (sbCode === 'RM' || sbCode === 'ER')) ||
                          (codeVal === sbCode) ||
                          (s.department && sb.DepartmentId && String(s.department).toUpperCase() === String(sb.DepartmentId).toUpperCase())
      const folioMatches = sbFolio === folioVal || String(sb.Folio) === '3' || String(sb.Folio) === String(s.folio)
      return codeMatches && folioMatches
    })
  }

  const billOperatorName = (bill) => (
    bill?.employee_operator?.name
    || bill?.employeeOperator?.name
    || bill?.username_operator?.name
    || bill?.usernameOperator?.name
    || bill?.CreatedUser
    || bill?.Username
    || ''
  )

  const processServiceItem = (s, idx, defaultDesc, roomNo = '') => {
    const rateVal = Number(s.rate) || Number(s.price) || Number(s.amount) || 0
    const qtyVal = Number(s.quantity) || Number(s.qty) || 1
    const totalVal = Number(s.total_amount) || (rateVal * qtyVal)
    const codeVal = s.service_code || (s.hotel_service && s.hotel_service.code) || (s.service_name === 'Tiền phòng' ? 'RM' : 'DV')
    const isHousekeepingService = Boolean(s.housekeeping_service_bill_id || s.housekeepingServiceBillId)
    const serviceNote = String(s.note || '')
    const linkedBill = findLinkedBill(s, roomNo, s.booking_room_id || s.roomId)

    // Dòng 543 (note 30/11): dịch vụ đã post hiện đúng mô tả của bill (vd "Extrabed/Thêm Giường 306"),
    // không hiện chữ mặc định "Phòng 306"; chưa post thì "tên dịch vụ + số phòng".
    const descVal = checkoutServiceDescription({ service: s, linkedBill, roomNo }) || defaultDesc

    const rawPayCode = s.payment_id || s.payment_code || s.PaymentID || s.PaymentId || s.service_bill?.PaymentID || s.service_bill?.PaymentId || s.serviceBill?.PaymentID || s.serviceBill?.PaymentId || linkedBill?.PaymentID || linkedBill?.PaymentId || linkedBill?.payment_id || ''
    const isItemPaid = Number(s.status || linkedBill?.Status || 1) === 2 || Boolean(rawPayCode)
    const statusVal = isItemPaid ? 2 : Number(s.status || linkedBill?.Status || 1)
    const payCode = isItemPaid ? rawPayCode : ''
    const invCode = s.invoice_code || s.service_bill?.InvoiceId || s.serviceBill?.InvoiceId || s.service_bill?.InvoiceID || s.serviceBill?.InvoiceID || linkedBill?.InvoiceId || linkedBill?.invoice_id || linkedBill?.InvoiceID || ''
    const effectiveFolio = linkedBill?.Folio ? Number(linkedBill.Folio) : Number(s.folio || 1)
    const hasItemTaxProfile = isHousekeepingService

    return {
      id: s.id || `S${idx}`,
      bookingRoomServiceId: s.id ? Number(s.id) : null,
      serviceDate: s.service_date || s.created_at || null,
      serviceTime: s.open_time || s.openTime || s.service_bill?.OpenTime || s.serviceBill?.OpenTime || linkedBill?.OpenTime || linkedBill?.CreatedHour || null,
      serviceBillDetailNo: s.service_bill_detail_no || s.serviceBillDetailNo || null,
      createdAt: s.created_at || null,
      dateTime: formatServiceDateTime(s.service_date, s.created_at, s.open_time || s.openTime || s.service_bill?.OpenTime || s.serviceBill?.OpenTime || linkedBill?.OpenTime),
      serviceCode: codeVal,
      serviceBillId: s.service_bill_id || linkedBill?.Ma || null,
      serviceName: stripTrailingQuantitySuffix(s.service_name || s.name || (s.hotel_service && s.hotel_service.name) || 'Dịch vụ buồng phòng'),
      serviceTypeName: s.hotel_service?.name || s.hotelService?.name || linkedBill?.hotel_service?.name || linkedBill?.hotelService?.name || '',
      description: descVal,
      note: serviceNote,
      department: s.department || '',
      amount: rateVal,
      quantity: qtyVal,
      totalAmount: totalVal,
      unit: s.unit || (codeVal === 'RM' ? 'Đêm' : 'Cái'),
      status: statusVal,
      isPaid: isItemPaid,
      paymentCode: payCode ? String(payCode) : '',
      folio: effectiveFolio,
      tax: hasItemTaxProfile ? (Number(s.tax) || 0) : (linkedBill ? (Number(linkedBill.Tax) || 0) : (Number(s.tax) || 0)),
      serviceCharge: hasItemTaxProfile ? (Number(s.service_charge) || 0) : (linkedBill ? (Number(linkedBill.ServiceCharge) || 0) : (Number(s.service_charge) || 0)),
      invoiceCode: invCode ? String(invCode) : '',
      vatNo: s.vat_no || linkedBill?.VATNumber || '',
      vatId: linkedBill?.VatId || null,
      accounting: s.accounting || 'Đã ghi',
      userName: billOperatorName(linkedBill) || s.created_by || s.user_name || '',
      guestId: (s.guest_id || s.guestId || s.CustomerId1 || s.customerId1 || s.customer_id_1) ? String(s.guest_id || s.guestId || s.CustomerId1 || s.customerId1 || s.customer_id_1) : null,
    }
  }

  const processServiceBillRecord = (sb, idx) => {
    const qtyVal = Number(sb.Quantity) || 1
    const totalVal = Number(sb.Amount) || 0
    const rateVal = qtyVal > 0 ? totalVal / qtyVal : totalVal
    const codeVal = sb.ServiceId || 'DV'
    const descVal = stripTrailingQuantitySuffix(sb.DescriptionServive || sb.ServiceId || 'Dịch vụ FO')
    const rawPayCode = sb.PaymentID || sb.PaymentId || sb.payment_id || sb.payment_code || ''
    const isBillPaid = Number(sb.Status) === 2 || Boolean(rawPayCode)
    const payCode = isBillPaid ? rawPayCode : ''
    const invCode = sb.InvoiceId || sb.invoice_id || sb.InvoiceID || ''

    return {
      id: Number(sb.Ma || idx),
      bookingRoomServiceId: null,
      serviceBillId: sb.Ma || null,
      serviceDate: sb.Date || sb.CreatedDate || null,
      serviceTime: sb.OpenTime || sb.CreatedHour || null,
      createdAt: sb.CreatedDate || sb.created_at || null,
      dateTime: formatServiceDateTime(sb.Date || sb.CreatedDate, sb.CreatedDate, sb.OpenTime || sb.CreatedHour),
      serviceCode: codeVal,
      serviceName: descVal,
      serviceTypeName: sb.hotel_service?.name || sb.hotelService?.name || '',
      description: descVal,
      department: sb.DepartmentId || '',
      amount: rateVal,
      quantity: qtyVal,
      totalAmount: totalVal,
      unit: 'Lần',
      status: isBillPaid ? 2 : Number(sb.Status || 1),
      isPaid: isBillPaid,
      paymentCode: payCode ? String(payCode) : '',
      folio: Number(sb.Folio || 1),
      tax: Number(sb.Tax) || 0,
      serviceCharge: Number(sb.ServiceCharge) || 0,
      invoiceCode: invCode ? String(invCode) : '',
      vatNo: sb.VATNumber || '',
      vatId: sb.VatId || null,
      accounting: 'Đã ghi',
      userName: billOperatorName(sb),
      guestId: serviceBillCurrentGuestId(sb)
    }
  }

  // Nếu chọn phòng lẻ: chỉ hiển thị dịch vụ của đúng phòng lẻ đó
  if (selectedRoomItem.value) {
    const room = selectedRoomItem.value
    const rawB = selectedBooking.value?.rawBooking
    const guestId = selectedGuestId.value
    const filterByGuest = Boolean(guestId)
    const processedBillIds = new Set()

    const isPrimary = String(guestId) === String(room.primaryGuestId)
    const bookingBills = previewBookingBills(selectedBooking.value)

    ;(room.rawRoom?.services || []).forEach((service, idx) => {
      // Bill đã về Master (đêm noshow) / phòng khác: chỉ hiện ở nơi đang giữ bill, không tính trùng cho phòng.
      if (serviceBillMovedOffRoom(service, bookingBills, room)) return
      const roomCharge = isRoomCharge(service)
      const linkedBill = findLinkedBill(service, room.roomNumber, room.roomId)
      if (!isPostedBookingService(service)) return
      const isPaid = Number(service.status || linkedBill?.Status || 1) === 2 || Boolean(service.payment_id || service.payment_code || linkedBill?.PaymentID || linkedBill?.PaymentId)
      const serviceGuestId = service.guest_id || service.guestId || service.CustomerId1 || service.customerId1 || null
      const belongsToGuest = !filterByGuest || (serviceGuestId
        ? String(serviceGuestId) === String(guestId)
        : isPrimary)
      // Dịch vụ setup dùng is_room để xác định Folio đích:
      // 0 = GIT/Master, 1 = FIT/phòng. Không chỉ RM/ER mới được gom Master.
      const shouldSendToMaster = getServiceRoomFlag(service) === 0

      if (!shouldSendToMaster && belongsToGuest) {
        if (service.service_bill_id) processedBillIds.add(String(service.service_bill_id))
        services.push(processServiceItem(withServiceBillTime(room.rawRoom, service), `${room.id}-${idx}`, `Phòng ${room.roomNumber}`, room.roomNumber))
      }
    })

    // Lấy thêm các bill ServiceBill thuộc về phòng này
    if (rawB) {
      const roomBills = mergeServiceBills(room.rawRoom?.service_bills || room.rawRoom?.serviceBills || [], room.rawRoom?.current_service_bills || room.rawRoom?.currentServiceBills || [])
      const allBills = mergeServiceBills(rawB.master_service_bills || [], rawB.service_bills || [], roomBills)
      allBills.forEach((sb, idx) => {
        if (Number(sb.Edit) === 1) return
        if (isMasterOwnedBill(sb, rawB) && !roomBills.some(roomBill => String(roomBill.Ma ?? roomBill.id) === String(sb.Ma ?? sb.id))) return
        if (sb.Ma && processedBillIds.has(String(sb.Ma))) return

        const isPaid = Number(sb.Status) === 2 || Boolean(sb.PaymentID || sb.PaymentId)
        const isCurrentRoomOwner = billBelongsToCurrentRoom(sb, room)
        const billGuestId = serviceBillCurrentGuestId(sb)
        const belongsToSelectedGuest = !filterByGuest || (billGuestId
          ? String(billGuestId) === String(guestId)
          : isPrimary)
        if (isCurrentRoomOwner && belongsToSelectedGuest) {
          services.push(processServiceBillRecord(sb, `room-sb-${idx}`))
        }
      })
    }

    return services
  }

  // Khi chọn Phiếu Tổng (GAL1 / Master Booking): chỉ gom các dịch vụ/tiền phòng chưa thanh toán chuyển lên phiếu tổng
  if (selectedBooking.value) {
    const rawB = selectedBooking.value.rawBooking
    // 1. Dịch vụ thuộc Master, bao gồm cả bill đã thanh toán để giữ lịch sử
    // trên bảng dịch vụ; tổng tiền phải thanh toán vẫn chỉ tính bill chưa trả.
    const allBillsSource = mergeServiceBills(rawB?.master_service_bills || [], rawB?.service_bills || [])
    const linkedBillsSource = mergeServiceBills(
      allBillsSource,
      ...(rawB?.booking_rooms || []).map(room => [
        ...(room.service_bills || room.serviceBills || []),
        ...(room.current_service_bills || room.currentServiceBills || [])
      ])
    )

    const masterBills = allBillsSource.filter(sb => (
      Number(sb.Edit) !== 1
      && ![3, 4].includes(Number(sb.Status))
      && isCheckoutMasterBill(sb, rawB)
    ))

    const masterBillIds = new Set(masterBills.map(sb => String(sb.Ma)))

    masterBills.forEach((sb, idx) => {
      services.push(processServiceBillRecord(sb, `master-${idx}`))
    })

    if (selectedBooking.value.roomItems) {
      selectedBooking.value.roomItems.forEach(rItem => {
        const rawR = rItem.rawRoom
        const roomNo = rItem.roomNumber
        if (rawR && rawR.services && Array.isArray(rawR.services)) {
          rawR.services.forEach((s, idx) => {
            if (getServiceRoomFlag(s) !== 0) return
            if (!isPostedBookingService(s)) return
            if (s.service_bill_id && masterBillIds.has(String(s.service_bill_id))) return
            const linkedBillId = s.service_bill_id || s.serviceBillId
            const linkedBill = linkedBillId
              ? linkedBillsSource.find(bill => String(bill.Ma ?? bill.id) === String(linkedBillId))
              : null
            if (linkedBill && (Number(linkedBill.Edit) === 1 || [3, 4].includes(Number(linkedBill.Status)) || !isCheckoutMasterBill(linkedBill, rawB))) return
            services.push(processServiceItem(withServiceBillTime(rawR, s), `${rItem.id}-${idx}`, `Phòng ${roomNo}`, roomNo))
          })
        }
      })
    }
  }

  return services
})

const serviceGroupMeta = {
  RM: { code: 'RM', name: 'Tiền phòng' },
  MINIBAR: { code: 'MB', name: 'Minibar/Phí Minibar' },
  GIATUI: { code: 'LA', name: 'Laundry/Giặt ủi' },
  DENGBU: { code: 'BR', name: 'Broken/Phí hư hỏng' },
}

const getServiceGroup = (service) => {
  const serviceCode = String(service.serviceCode || '').toUpperCase()
  const prefix = serviceCode.split('_')[0]
  if (serviceCode === 'RM' || service.serviceName === 'Tiền phòng') return { key: 'RM', ...serviceGroupMeta.RM }
  const matchedKey = Object.keys(serviceGroupMeta).find(key => prefix === key)
  if (matchedKey) return { key: matchedKey, ...serviceGroupMeta[matchedKey] }
  return { key: prefix || serviceCode || 'DV', code: prefix || serviceCode || 'DV', name: service.serviceName || 'Dịch vụ khác' }
}

// Bill đã xóa (Edit=1, Status=3) của phòng/Master đang chọn, chỉ dùng cho bộ lọc "Đã xoá" (chỉ xem).
const deletedServicesList = computed(() => {
  const rawB = selectedBooking.value?.rawBooking
  if (!rawB) return []
  const room = selectedRoomItem.value
  const roomBills = (rawB.booking_rooms || []).flatMap(r => [
    ...(r.service_bills || r.serviceBills || []),
    ...(r.current_service_bills || r.currentServiceBills || []),
  ])
  const allBills = mergeServiceBills(rawB.master_service_bills || [], rawB.service_bills || [], roomBills)
  const guestId = room ? selectedGuestId.value : null
  const isPrimaryGuest = room && String(guestId) === String(room.primaryGuestId)

  return deletedServiceBills(allBills).filter(sb => {
    if (room) {
      if (!billBelongsToCurrentRoom(sb, room)) return false
      if (!guestId) return true
      const billGuestId = serviceBillCurrentGuestId(sb)
      return billGuestId ? String(billGuestId) === String(guestId) : isPrimaryGuest
    }
    return isMasterBillRecord({ ...sb, Edit: 0 }, rawB)
  }).map(sb => {
    const quantity = Number(sb.Quantity) || 1
    const total = Number(sb.Amount) || 0
    const description = stripTrailingQuantitySuffix(sb.DescriptionServive || sb.ServiceId || 'Dịch vụ FO')
    return {
      id: `deleted-${sb.Ma}`,
      bookingRoomServiceId: null,
      serviceBillId: sb.Ma || null,
      serviceDate: sb.Date || sb.CreatedDate || null,
      serviceTime: sb.OpenTime || sb.CreatedHour || null,
      createdAt: sb.CreatedDate || sb.created_at || null,
      dateTime: formatServiceDateTime(sb.Date || sb.CreatedDate, sb.CreatedDate, sb.OpenTime || sb.CreatedHour),
      serviceCode: sb.ServiceId || 'DV',
      serviceName: description,
      serviceTypeName: sb.hotel_service?.name || sb.hotelService?.name || '',
      description,
      department: sb.DepartmentId || '',
      amount: quantity > 0 ? total / quantity : total,
      quantity,
      totalAmount: total,
      unit: 'Lần',
      status: 3,
      isPaid: false,
      isDeleted: true,
      paymentCode: '',
      folio: Number(sb.Folio || 1),
      tax: Number(sb.Tax) || 0,
      serviceCharge: Number(sb.ServiceCharge) || 0,
      invoiceCode: '',
      vatNo: '',
      accounting: 'Đã ghi',
      userName: sb.Username || sb.CreatedUser || '',
      guestId: serviceBillCurrentGuestId(sb),
    }
  })
})

const serviceFilterOptions = computed(() => {
  const options = new Map()
  ;[...servicesList.value, ...deletedServicesList.value].forEach(service => {
    const code = String(service.serviceCode || '').trim()
    if (!code) return
    const key = code.toUpperCase()
    const name = service.serviceTypeName || getServiceGroup(service).name || service.serviceName || code
    if (!options.has(key) || (!options.get(key).hasTypeName && service.serviceTypeName)) {
      options.set(key, { code, name, hasTypeName: Boolean(service.serviceTypeName) })
    }
  })
  return [...options.values()]
    .map(({ code, name }) => ({ code, name }))
    .sort((a, b) => a.code.localeCompare(b.code))
})
const serviceDepartmentOptions = computed(() => [...new Set([...servicesList.value, ...deletedServicesList.value].map(service => service.department).filter(Boolean))].sort())
const serviceFolioOptions = computed(() => [...new Set([...servicesList.value, ...deletedServicesList.value].map(service => Number(service.folio)).filter(Number.isFinite))].sort((a, b) => a - b))

const compareServiceDateTime = (left, right) => {
  const leftDate = normalizeServiceDate(left.serviceDate || left.createdAt) || '9999-12-31'
  const rightDate = normalizeServiceDate(right.serviceDate || right.createdAt) || '9999-12-31'
  const dateOrder = leftDate.localeCompare(rightDate)
  if (dateOrder !== 0) return dateOrder

  const leftTime = formatTime(left.serviceTime) || formatTime(left.createdAt) || '00:00'
  const rightTime = formatTime(right.serviceTime) || formatTime(right.createdAt) || '00:00'
  const timeOrder = leftTime.localeCompare(rightTime)
  if (timeOrder !== 0) return timeOrder

  return String(left.serviceBillId || left.id || '').localeCompare(
    String(right.serviceBillId || right.id || ''),
    undefined,
    { numeric: true }
  )
}

const serviceDisplayFilterLabels = {
  unpaid: 'Dịch vụ chưa thanh toán',
  vat: 'In VAT',
  unprinted_vat: 'Hoá đơn chưa in VAT',
  paid: 'Đã thanh toán',
  deleted: 'Đã xoá',
}
const serviceFilterLabel = computed(() => {
  const filter = serviceFilter.value
  if (!filter) return ''
  const formatDate = value => (value ? value.split('-').reverse().join('/') : '')
  const parts = [serviceDisplayFilterLabels[filter.displayFilter] || '']
  if (filter.startDate || filter.endDate) parts.push(`${formatDate(filter.startDate) || '...'} - ${formatDate(filter.endDate) || '...'}`)
  if (filter.services?.length) parts.push(filter.services.map(rule => (rule.folio ? `${rule.code} (Folio ${rule.folio})` : rule.code)).join(', '))
  if (filter.departments?.length) parts.push(filter.departments.join(', '))
  return parts.filter(Boolean).join(' · ')
})

const applyServiceFilter = (filter) => {
  serviceFilter.value = filter
  selectedServiceIds.value = []
  selectedPaymentIds.value = []
}

const resetServiceFilter = () => {
  serviceFilter.value = null
  selectedServiceIds.value = []
  selectedPaymentIds.value = []
}

const filteredServiceItems = computed(() => {
  const filter = serviceFilter.value
  const source = filter?.displayFilter === 'deleted' ? deletedServicesList.value : servicesList.value
  const services = filterServiceItems(source, filter)
  return [...services].sort(compareServiceDateTime)
})

const visibleServices = computed(() => {
  const services = filteredServiceItems.value
  if (activeFolioTab.value === 'A') return services
  return services.filter(service => String(service.folio) === activeFolioTab.value)
})

const folioPaidTotal = (folio) => {
  const validPayments = paymentsList.value.filter(payment => (
    Number(payment.editFlag) === 0 && !payment.isDeleted
  ))
  if (String(folio) === 'A') {
    return validPayments.reduce((total, payment) => total + (Number(payment.amount) || 0), 0)
  }
  return validPayments
    .filter(payment => String(payment.folio) === String(folio))
    .reduce((total, payment) => total + (Number(payment.amount) || 0), 0)
}

const folioTotal = (folio) => {
  if (String(folio) === 'A') return [1, 2, 3].reduce((total, currentFolio) => total + folioTotal(currentFolio), 0)
  const serviceTotal = filteredServiceItems.value
    .filter(service => !service.isDeleted && String(service.folio) === String(folio))
    .reduce((total, service) => total + (Number(service.totalAmount) || 0), 0)
  const paidTotal = folioPaidTotal(folio)
  return serviceTotal - paidTotal
}

const serviceGroups = computed(() => {
  const groups = new Map()
  visibleServices.value.forEach(service => {
    const meta = getServiceGroup(service)
    // Mỗi bill ServiceBill hoặc dịch vụ lẻ có định danh duy nhất (serviceBillId / id)
    // để mỗi bill đêm phòng đứng riêng 1 dòng độc lập và hiển thị chuẩn xác ngày/giờ tương ứng.
    const sourceKey = service.serviceBillId ? `sb-${service.serviceBillId}` : `svc-${service.id || service.createdAt}`
    const key = [meta.key, sourceKey, service.folio || 'A', service.department || ''].join('|')
    if (!groups.has(key)) {
      groups.set(key, { id: key, ...meta, serviceBillId: service.serviceBillId || null, name: service.description || meta.name, dateTime: service.dateTime, department: service.department, folio: service.folio || 'A', paymentCode: service.paymentCode || '', invoiceCode: service.invoiceCode || '', totalAmount: 0, quantity: 0, tax: 0, serviceCharge: 0, items: [] })
    }
    const group = groups.get(key)
    group.items.push(service)
    if (!group.paymentCode && service.paymentCode) {
      group.paymentCode = service.paymentCode
    }
    if (!group.invoiceCode && service.invoiceCode) {
      group.invoiceCode = service.invoiceCode
    }
    group.totalAmount += Number(service.totalAmount) || 0
    group.quantity += Number(service.quantity) || 0
    const tax = Number(service.tax) || 0
    const serviceCharge = Number(service.serviceCharge) || 0
    if (group.items.length === 1) {
      group.tax = tax
      group.serviceCharge = serviceCharge
    } else {
      if (group.tax !== tax) group.tax = 0
      if (group.serviceCharge !== serviceCharge) group.serviceCharge = 0
    }
  })
  return Array.from(groups.values())
})

// Dòng 456/536: chi tiết hóa đơn gồm STT, Sản phẩm, SL, Giá (đơn giá sản phẩm, không phải giá trước thuế),
// Thành tiền (= giá x SL), Giảm giá/Phụ thu (= Số tiền - Thành tiền, âm là giảm giá), Số tiền (số tiền thanh toán).
const invoiceItems = computed(() => {
  if (serviceInvoiceDetails.value.length) {
    return serviceInvoiceDetails.value.map((detail, index) => {
      const quantity = (() => {
        const linked = selectedServiceGroup.value?.items?.find(item => Number(item.serviceBillDetailNo) === Number(detail.Ma))
        if (linked?.quantity !== undefined && linked?.quantity !== null) return Number(linked.quantity)
        if (detail.Quantity !== undefined && detail.Quantity !== null && detail.Quantity !== '') return Number(detail.Quantity)
        // OriginalRate là đơn giá chưa thuế phí nên số lượng = tiền chưa thuế / đơn giá.
        const rate = Number(detail.OriginalRate ?? detail.Amount)
        const net = Number(detail.OriginalAmount ?? detail.DetailBillOriginalAmount ?? detail.Amount) || 0
        return rate ? Math.round((net / rate) * 100) / 100 : 1
      })()
      const totalAmount = Number(detail.Amount) || 0
      const hasValue = value => value !== undefined && value !== null && value !== ''
      // Sản phẩm buồng phòng (MB, LA...): đơn giá trên bill (giá lúc post), thiếu thì giá sản phẩm;
      // dịch vụ khác: số tiền / số lượng.
      const productPrice = hasValue(detail.product_unit_price) ? detail.product_unit_price : detail.product_original_price
      const unitPrice = hasValue(productPrice)
        ? Number(productPrice)
        : (quantity ? totalAmount / quantity : totalAmount)
      const lineAmount = Math.round(unitPrice * (quantity || 0) * 100) / 100
      // Giảm giá/Phụ thu đã ghi trên bill: phụ thu dương, giảm giá âm (không lấy chênh lệch vì Số tiền có thể gồm thuế phí).
      const adjustmentAmount = (Number(detail.IncreaseAmount) || 0) - (Number(detail.DiscountAmount) || 0)
      return {
        id: `${detail.BillServiceId}-${detail.Ma || index}`,
        serviceName: stripTrailingQuantitySuffix(detail.DescriptionServive || detail.ServiceId || 'Dịch vụ'),
        quantity,
        amount: unitPrice,
        lineAmount,
        adjustmentAmount: Math.round(adjustmentAmount * 100) / 100,
        totalAmount
      }
    })
  }

  return (selectedServiceGroup.value?.items || []).map(item => ({
    ...item,
    lineAmount: item.lineAmount ?? item.totalAmount,
    adjustmentAmount: item.adjustmentAmount ?? 0,
  }))
})
const invoiceNote = computed(() => {
  const notes = (selectedServiceGroup.value?.items || [])
    .map(item => String(item.note || '').trim())
    .filter(Boolean)

  return [...new Set(notes)].join(' | ')
})
const invoiceTotalAmount = computed(() => invoiceItems.value.reduce((total, item) => total + (Number(item.totalAmount) || 0), 0))

const openServiceInvoice = async (group) => {
  selectedServiceGroup.value = group
  serviceInvoiceDetails.value = []
  if (!group?.serviceBillId) return

  isServiceInvoiceDetailsLoading.value = true
  try {
    const response = await fetchServiceBillDetails(group.serviceBillId)
    if (selectedServiceGroup.value?.id === group.id) {
      serviceInvoiceDetails.value = response.data?.data || []
    }
  } catch (error) {
    console.error('KhÃ´ng táº£i Ä‘Æ°á»£c chi tiáº¿t hÃ³a Ä‘Æ¡n:', error)
  } finally {
    isServiceInvoiceDetailsLoading.value = false
  }
}
const closeServiceInvoice = () => {
  selectedServiceGroup.value = null
  serviceInvoiceDetails.value = []
}
const formatInvoiceProductName = (name) => String(name || '').replace(/^\[[^\]]+\]\s*/, '')

const serviceSelectionKey = value => String(value ?? '')
const isServiceGroupSelected = (group) => group.items.every(item => (
  selectedServiceIds.value.some(id => serviceSelectionKey(id) === serviceSelectionKey(item.id))
))

const toggleServiceGroupSelection = (group, checked) => {
  if (checked && !canMoveServiceGroupFolio(group)) return
  const ids = group.items.map(item => item.id).filter(id => serviceSelectionKey(id) !== '')
  selectedServiceIds.value = checked
    ? [...new Set([...selectedServiceIds.value, ...ids])]
    : selectedServiceIds.value.filter(id => !ids.some(itemId => serviceSelectionKey(itemId) === serviceSelectionKey(id)))
  if (checked) selectedPaymentIds.value = []
}

const serviceSelectionIds = computed(() => displayedServiceGroups.value
  .filter(canMoveServiceGroupFolio)
  .flatMap(group => group.items)
  .map(item => item.id)
  .filter(id => serviceSelectionKey(id) !== ''))
const areAllServicesSelected = computed(() => (
  serviceSelectionIds.value.length > 0
  && serviceSelectionIds.value.every(id => selectedServiceIds.value.some(selectedId => serviceSelectionKey(selectedId) === serviceSelectionKey(id)))
))
const toggleAllServiceSelection = (checked) => {
  selectedServiceIds.value = checked ? [...new Set(serviceSelectionIds.value)] : []
  if (checked) selectedPaymentIds.value = []
}

const canTransferServiceGroup = (group) => {
  if (!group || !group.items || group.items.length === 0) return false
  return group.items.every(item => !item.isPaid && !item.isDeleted && Number(item.status) !== 2)
}
// Dòng 476 (note 28/11): tick/kéo đổi folio (chia folio để in bill) cho cả dòng đã thanh toán; chỉ chặn dòng đã xóa.
// Chuyển sang phòng/booking khác, tách, xóa vẫn theo canTransferServiceGroup (chưa thanh toán).
const canMoveServiceGroupFolio = (group) => {
  if (!invoiceCan('transfer')) return false
  if (!group || !group.items || group.items.length === 0) return false
  return group.items.every(item => !item.isDeleted && Number(item.status) !== 3)
}

const selectedServiceItems = computed(() => visibleServices.value.filter(service => (
  selectedServiceIds.value.some(id => serviceSelectionKey(id) === serviceSelectionKey(service.id))
)))
const selectedServiceGroups = computed(() => serviceGroups.value.filter(group => isServiceGroupSelected(group)))
const canTransferSelectedServices = computed(() => (
  Boolean(selectedBooking.value)
  && selectedServiceItems.value.length > 0
  && selectedServiceItems.value.every(service => !service.isPaid && !service.isDeleted && Number(service.status) !== 2)
))
const canSplitSelectedServices = computed(() => {
  if (!canTransferSelectedServices.value || selectedServiceItems.value.some(service => service.serviceCode === 'RM')) return false
  const billIds = selectedServiceItems.value.map(service => service.serviceBillId).filter(Boolean)
  return billIds.length === selectedServiceItems.value.length && new Set(billIds).size === 1
})
const selectedPaymentItems = computed(() => paymentsList.value.filter(payment => selectedPaymentIds.value.includes(Number(payment.id))))

// Dòng "In hóa đơn": mọi bản in mở màn xem trước (giống trang Báo cáo); bấm icon máy in mới in.
const printPreview = ref({ show: false, kind: '', title: '', loading: false, html: '', invoice: null, showPrice: true })
const closePrintPreview = () => {
  printPreview.value = { show: false, kind: '', title: '', loading: false, html: '', invoice: null, showPrice: true }
}

const printReceiptForPayments = async (paymentIds, showPrice = true) => {
  printPreview.value = { show: true, kind: 'receipt', title: 'Phiếu thu', loading: true, html: '', invoice: null, showPrice: true }
  try {
    const response = await http.post('/print-template-slots/payment-receipt', { payment_ids: paymentIds, show_price: showPrice })
    if (printPreview.value.kind === 'receipt') printPreview.value.html = response.data.html
  } catch (error) {
    closePrintPreview()
    const errors = error?.response?.data?.errors
    uiStore.showToast((errors && Object.values(errors).flat()[0]) || error?.response?.data?.message || 'Không thể in phiếu thu.', 'error')
  } finally {
    printPreview.value.loading = false
  }
}

// In Bill = phiếu thu (biên nhận thu tiền) theo mẫu gán cho vị trí PAYMENT_RECEIPT.
// In các dòng thanh toán đang chọn; chưa chọn thì in toàn bộ thanh toán của folio đang xem.
const printPaymentReceipt = async (showPrice = true) => {
  // @click="printPaymentReceipt" truyền sự kiện chuột, chỉ coi là "ẩn giá" khi truyền đúng false
  showPrice = showPrice !== false
  const payments = selectedPaymentItems.value.length ? selectedPaymentItems.value : visiblePaymentsList.value.filter(payment => !payment.isDeleted)
  const paymentIds = payments.map(payment => Number(payment.id)).filter(Number.isInteger)
  if (paymentIds.length === 0) {
    uiStore.showToast('Chưa có dòng thanh toán để in phiếu thu.', 'warning')
    return
  }
  await printReceiptForPayments(paymentIds, showPrice)
}

const isMasterRowSelected = computed(() => Number(selectedBooking.value?.bookingId) > 0 && !selectedRoomItem.value)

// Thanh bên: gộp các nút in thành một mục "In hóa đơn", rê chuột hiện danh sách lựa chọn.
// Thanh bên có overflow nên menu con nổi bằng position fixed, mở sang trái nút.
const printMenu = ref({ open: false, top: 0, right: 0 })
let printMenuCloseTimer = null
const printMenuOptions = computed(() => [
  { key: 'folio', label: 'In Hóa Đơn Folio', run: () => openCheckoutInvoice({ showPrice: true }) },
  { key: 'folio-no-price', label: 'In Không Hiện Giá', run: () => openCheckoutInvoice({ showPrice: false }) },
  ...(isMasterRowSelected.value ? [{ key: 'total', label: 'In Tổng', run: () => openCheckoutInvoice({ showPrice: true, total: true }) }] : []),
  { key: 'receipt', label: 'In Bill', testId: 'receipt-show-price-btn', run: () => printPaymentReceipt() },
  { key: 'receipt-no-price', label: 'In Bill Không Hiện Giá', testId: 'receipt-hide-price-btn', run: () => printPaymentReceipt(false) },
])
const openPrintMenu = (event) => {
  clearTimeout(printMenuCloseTimer)
  const rect = event.currentTarget.getBoundingClientRect()
  printMenu.value = { open: true, top: rect.top, right: window.innerWidth - rect.left + 4 }
}
const keepPrintMenuOpen = () => clearTimeout(printMenuCloseTimer)
const closePrintMenuSoon = () => {
  clearTimeout(printMenuCloseTimer)
  printMenuCloseTimer = setTimeout(() => { printMenu.value.open = false }, 150)
}
const runPrintMenuOption = (option) => {
  clearTimeout(printMenuCloseTimer)
  printMenu.value.open = false
  option.run()
}

// Hóa đơn folio: đúng các bill/thanh toán đang hiển thị ở folio đang xem.
// In tổng (chỉ ở dòng Master): toàn bộ bill và thanh toán của mọi phòng và Master trong đăng ký.
const openCheckoutInvoice = async ({ showPrice = true, total = false } = {}) => {
  if (!selectedBooking.value) {
    uiStore.showToast('Vui lòng chọn đăng ký hoặc phòng cần in hóa đơn.', 'warning')
    return
  }
  const bookingIdValue = Number(selectedBooking.value.bookingId)
  const bookingId = Number.isInteger(bookingIdValue) && bookingIdValue > 0 ? bookingIdValue : null
  if (total && !bookingId) {
    uiStore.showToast('Không xác định được đăng ký để in tổng.', 'warning')
    return
  }
  const roomId = selectedRoomItem.value?.roomId
  const guestId = selectedGuestId.value
  const payload = total
    ? { scope: 'total', booking_id: bookingId }
    : {
        scope: 'selection',
        booking_id: bookingId,
        room_id: roomId ? String(roomId) : null,
        guest_id: guestId ? String(guestId) : null,
        folio: activeFolioTab.value,
        service_bill_ids: [...new Set(serviceGroups.value.map(group => Number(group.serviceBillId)).filter(Number.isInteger))],
        payment_ids: visiblePaymentsList.value.filter(payment => !payment.isDeleted).map(payment => Number(payment.id)).filter(Number.isInteger),
      }

  printPreview.value = { show: true, kind: 'invoice', title: total ? 'In tổng' : 'Hóa đơn thanh toán', loading: true, html: '', invoice: null, showPrice }
  try {
    const response = await http.post('/checkout/invoice-print', payload)
    if (printPreview.value.kind === 'invoice') {
      printPreview.value.invoice = response.data.data
      await renderInvoiceSlot()
    }
  } catch (error) {
    closePrintPreview()
    uiStore.showToast(error?.response?.data?.message || 'Không thể tải dữ liệu hóa đơn.', 'error')
  } finally {
    printPreview.value.loading = false
  }
}

// Note 11/12: in theo mẫu đã chọn ở Định nghĩa khách sạn › Mẫu in; chưa có mẫu thì hiện tờ hóa đơn có sẵn.
let invoiceSlotRequestId = 0
const renderInvoiceSlot = async () => {
  const requestId = ++invoiceSlotRequestId
  const { invoice, showPrice } = printPreview.value
  const slot = await renderPrintSlot(PRINT_SLOTS.invoice, { data: buildInvoiceTemplateData(invoice, showPrice) })
  if (requestId !== invoiceSlotRequestId || printPreview.value.invoice !== invoice) return
  printPreview.value.html = slot?.html || ''
}
watch(() => printPreview.value.showPrice, () => {
  if (printPreview.value.kind === 'invoice' && printPreview.value.invoice) renderInvoiceSlot()
})

// DisablePrintBillAfterPayment: 1 = tự động in hóa đơn folio sau khi thanh toán thành công, 0 = không in.
const shouldAutoPrintAfterPayment = async () => {
  try {
    const response = await http.get('/hotel-configs', { params: { name: 'DisablePrintBillAfterPayment' } })
    return String(response.data?.data?.[0]?.value ?? '').trim() === '1'
  } catch (error) {
    return false
  }
}
const selectedDeletePaymentGroup = computed(() => {
  const selected = selectedPaymentItems.value[0]
  if (!selected) return []

  const raw = selected.rawPayment || {}
  const paymentId = String(raw.payment_id || selected.paymentId || selected.paymentCode || '')
  const invoiceId = String(raw.invoice_id || selected.invoiceCode || '')
  if (!paymentId && !invoiceId) return [selected]

  const group = (selectedBooking.value?.rawBooking?.payments || [])
    .filter(payment => !payment.deleted_at && Number(payment.edit_flag || 0) === 0)
    .filter(payment => (
      (paymentId && String(payment.payment_id || '') === paymentId)
      || (invoiceId && String(payment.invoice_id || '') === invoiceId)
    ))
    .map(payment => ({
      id: payment.id,
      paymentMethod: payment.payment_method?.name || payment.payment_method_name || payment.payment_method_id || '',
      amount: Number(payment.amount) || 0,
      isDepositOrAdvance: String(payment.pack2 || '').toUpperCase() === 'DPR' || String(payment.pack4 || '').toUpperCase() === 'AP',
    }))

  return group.length ? group : [selected]
})
const selectedPaymentsSpanMultipleSettlements = computed(() => {
  const selectedItems = selectedPaymentItems.value
  if (selectedItems.length < 2) return false

  const first = selectedItems[0]
  const raw = first.rawPayment || {}
  const paymentId = String(raw.payment_id || first.paymentId || first.paymentCode || '')
  const invoiceId = String(raw.invoice_id || first.invoiceCode || '')
  if (!paymentId && !invoiceId) return true

  const memberIds = new Set((selectedBooking.value?.rawBooking?.payments || [])
    .filter(payment => !payment.deleted_at && Number(payment.edit_flag || 0) === 0)
    .filter(payment => (
      (paymentId && String(payment.payment_id || '') === paymentId)
      || (invoiceId && String(payment.invoice_id || '') === invoiceId)
    ))
    .map(payment => String(payment.id)))

  return selectedItems.some(payment => !memberIds.has(String(payment.id)))
})
const canSplitSelectedDeposit = computed(() => selectedPaymentItems.value.length === 1 && canTransferPayment(selectedPaymentItems.value[0]))
const canTransferSelectedDeposit = computed(() => selectedPaymentItems.value.length > 0 && selectedPaymentItems.value.every(canTransferPayment))
const hasSelectedDeposit = computed(() => selectedPaymentItems.value.length > 0)
const isDebtPayment = (payment) => {
  if (!payment) return false
  const code = String(payment.paymentMethodCode || payment.paymentMethod || payment.rawPayment?.payment_method_id || '').toUpperCase()
  const name = String(payment.paymentMethod || payment.rawPayment?.payment_method?.name || '').toLowerCase()
  return code === 'AC' || code.includes('AC') || name.includes('công nợ') || name.includes('cong no')
}
const canOpenDebtSettlement = computed(() => {
  if (selectedPaymentItems.value.length !== 1) return false
  return isDebtPayment(selectedPaymentItems.value[0])
})
const canCancelSelectedServices = computed(() => (
  Boolean(selectedBooking.value)
  && selectedServiceItems.value.length > 0
  && selectedServiceItems.value.every(service => service.serviceBillId)
  && selectedServiceItems.value.every(service => !service.isPaid && !service.isDeleted && Number(service.status) !== 2)
))
const selectedServicesTotal = computed(() => selectedServiceItems.value.reduce((sum, service) => sum + (Number(service.totalAmount) || 0), 0))
const firstPreviewValue = (...values) => values.find(value => value !== undefined && value !== null && value !== '')
const toTransferPreviewService = (service) => {
  const rate = Number(firstPreviewValue(service.rate, service.price, service.amount, service.OriginalRate)) || 0
  const quantity = Number(firstPreviewValue(service.quantity, service.qty, service.Quantity)) || 1
  const totalAmount = Number(firstPreviewValue(service.total_amount, service.totalAmount, service.Amount))
  const status = Number(firstPreviewValue(service.status, service.Status)) || 1
  const paymentId = firstPreviewValue(service.payment_id, service.payment_code, service.PaymentID, service.PaymentId)
  return {
    id: firstPreviewValue(service.id, service.Ma),
    dateTime: formatServiceDateTime(firstPreviewValue(service.service_date, service.serviceDate, service.Date, service.date), firstPreviewValue(service.created_at, service.CreatedDate), firstPreviewValue(service.open_time, service.openTime, service.OpenTime, service.CreatedHour)),
    department: firstPreviewValue(service.department, service.DepartmentId) || '',
    serviceCode: firstPreviewValue(service.service_code, service.serviceCode, service.ServiceId, service.ServiceID) || 'DV',
    description: stripTrailingQuantitySuffix(String(service.note || service.description || '').replace(/^Post bill\s+/i, '')),
    serviceName: stripTrailingQuantitySuffix(service.service_name || service.name || 'Dịch vụ'),
    totalAmount: Number.isFinite(totalAmount) ? totalAmount : (rate * quantity),
    unit: firstPreviewValue(service.unit, service.currency, service.Currency) || 'VND',
    folio: firstPreviewValue(service.folio, service.Folio) || 1,
    tax: firstPreviewValue(service.tax, service.Tax) || 0,
    serviceCharge: firstPreviewValue(service.service_charge, service.serviceCharge, service.ServiceCharge) || 0,
    userName: firstPreviewValue(service.created_by, service.user_name, service.CreatedUser, service.Username) || '',
    isPaid: Boolean(service.isPaid || status === 2 || paymentId)
  }
}

const toTransferPreviewBill = (bill) => toTransferPreviewService({
  id: `bill-${bill.Ma}`,
  service_date: bill.Date || bill.CreatedDate,
  created_at: bill.CreatedDate,
  open_time: bill.OpenTime || bill.CreatedHour,
  department: bill.DepartmentId,
  service_code: bill.ServiceId,
  description: stripTrailingQuantitySuffix(bill.DescriptionServive),
  service_name: stripTrailingQuantitySuffix(bill.DescriptionServive || bill.ServiceId),
  total_amount: bill.Amount,
  unit: 'Láº§n',
  folio: bill.Folio,
  tax: bill.Tax,
  service_charge: bill.ServiceCharge,
  created_by: bill.CreatedUser || bill.Username,
  status: bill.Status,
  payment_id: bill.PaymentID || bill.PaymentId,
  unit: bill.Currency || bill.currency || 'VND'
})

const previewBookingBills = (booking) => mergeServiceBills(
  booking.rawBooking?.master_service_bills || [],
  booking.rawBooking?.service_bills || [],
  booking.roomItems.flatMap(room => room.rawRoom?.service_bills || []),
  booking.roomItems.flatMap(room => room.rawRoom?.current_service_bills || [])
)

const isRoomCharge = (service) => {
  const code = String(service.service_code || service.serviceCode || service.ServiceId || '').toUpperCase()
  const name = String(service.service_name || service.serviceName || service.DescriptionServive || '')
  return code === 'RM' || code === 'ER' || name.includes('Tiền phòng')
}

const groupTransferPreviewServices = (services) => {
  const groups = new Map()
  services.forEach((service, index) => {
    const preview = service.dateTime && service.serviceCode
      ? service
      : toTransferPreviewService(service)
    const meta = getServiceGroup({
      serviceCode: preview.serviceCode,
      serviceName: preview.serviceName
    })
    const key = service.service_bill_id || [meta.key, service.created_at || service.id || index, preview.folio, preview.department].join('|')
    if (!groups.has(key)) {
      groups.set(key, {
        id: `preview-${key}`,
        dateTime: preview.dateTime,
        department: preview.department,
        serviceCode: meta.code,
        serviceName: preview.description || preview.serviceName,
        totalAmount: 0,
        unit: preview.unit,
        folio: preview.folio,
        tax: 0,
        serviceCharge: 0,
        userName: preview.userName,
        isPaid: false,
        itemCount: 0
      })
    }
    const group = groups.get(key)
    group.totalAmount += preview.totalAmount
    group.tax += preview.tax
    group.serviceCharge += preview.serviceCharge
    group.isPaid = group.isPaid || preview.isPaid
    group.itemCount += 1
  })
  return Array.from(groups.values()).map(group => ({
    ...group,
    serviceName: stripTrailingQuantitySuffix(group.serviceName)
  }))
}

const roomTransferPreviewServices = (booking, room, targetGuestId = null) => {
  const guestId = targetGuestId || room.primaryGuestId
  const isPrimary = String(guestId) === String(room.primaryGuestId)

  const bookingBills = previewBookingBills(booking)
  const roomServices = (room.rawRoom?.services || []).filter(service => {
    if (!isPostedBookingService(service)) return false
    if (serviceBillMovedOffRoom(service, bookingBills, room)) return false
    const belongsToGuest = service.guest_id
      ? String(service.guest_id) === String(guestId)
      : isPrimary
    return getServiceRoomFlag(service) === 1 && belongsToGuest
  })
  const linkedBillIds = new Set(roomServices.map(service => service.service_bill_id || service.serviceBillId).filter(Boolean).map(String))
  const currentRoomBills = previewBookingBills(booking).filter(bill => {
    if (Number(bill.Edit) === 1 || [3, 4].includes(Number(bill.Status))) return false
    if (linkedBillIds.has(String(bill.Ma))) return false
    if (!billBelongsToCurrentRoom(bill, room)) return false
    const billGuestId = bill.CustomerId2 || bill.CustomerId1
    return billGuestId ? String(billGuestId) === String(guestId) : isPrimary
  })

  return groupTransferPreviewServices([...roomServices, ...currentRoomBills.map(toTransferPreviewBill)])
}

const guestRoomServiceAmount = (booking, room, guestId) => {
  const targetGuestId = guestId || room.primaryGuestId
  const isPrimary = String(targetGuestId) === String(room.primaryGuestId)

  let total = 0
  const processedBillIds = new Set()
  const bookingBills = previewBookingBills(booking)

  ;(room.rawRoom?.services || []).forEach(service => {
    if (!isPostedBookingService(service)) return
    if (getServiceRoomFlag(service) !== 1) return
    if (serviceBillMovedOffRoom(service, bookingBills, room)) return
    const belongsToGuest = service.guest_id
      ? String(service.guest_id) === String(targetGuestId)
      : isPrimary
    if (belongsToGuest) {
      if (service.service_bill_id) processedBillIds.add(String(service.service_bill_id))
      total += Number(service.total_amount) || (Number(service.quantity || 1) * Number(service.rate || service.price || service.amount || 0))
    }
  })

  const roomBills = mergeServiceBills(room.rawRoom?.service_bills || room.rawRoom?.serviceBills || [], room.rawRoom?.current_service_bills || room.rawRoom?.currentServiceBills || [])
  const allBookingBills = mergeServiceBills(booking.rawBooking?.master_service_bills || [], booking.rawBooking?.service_bills || [], roomBills)
  allBookingBills.forEach(sb => {
    if (Number(sb.Edit) === 1) return
    if (isMasterOwnedBill(sb, booking.rawBooking) && !roomBills.some(roomBill => String(roomBill.Ma ?? roomBill.id) === String(sb.Ma ?? sb.id))) return
    if (sb.Ma && processedBillIds.has(String(sb.Ma))) return

    if (billBelongsToCurrentRoom(sb, room)) {
      const billGuestId = serviceBillCurrentGuestId(sb)
      const belongsToGuest = billGuestId ? String(billGuestId) === String(targetGuestId) : isPrimary
      if (belongsToGuest) {
        total += Number(sb.Amount) || 0
      }
    }
  })

  return total
}

const guestRoomPaidAmount = (booking, room, guestId) => {
  const targetGuestId = guestId || room.primaryGuestId
  const isPrimary = String(targetGuestId) === String(room.primaryGuestId)
  return (booking.rawBooking?.payments || [])
    .filter(payment => (
      (!payment.edit_flag || Number(payment.edit_flag) === 0)
      && !payment.deleted_at
      && String(payment.booking_room_id) === String(room.roomId)
      && (payment.guest_id || payment.customer_id
        ? (String(payment.guest_id) === String(targetGuestId) || String(payment.customer_id) === String(targetGuestId))
        : isPrimary)
    ))
    .reduce((total, payment) => total + (Number(payment.amount) || 0), 0)
}

const getGuestsToDisplay = (b, r) => {
  if (!r || !r.allGuests || r.allGuests.length === 0) return []
  if (showAllGuestsInRoom.value) return r.allGuests

  const primaryGuest = r.allGuests[0]
  const list = [primaryGuest]
  const rawR = r.rawRoom
  const rawB = b.rawBooking
  const roomBills = mergeServiceBills(rawR?.service_bills || [], rawR?.current_service_bills || [])
  const allBills = mergeServiceBills(rawB?.service_bills || [], rawB?.master_service_bills || [], roomBills)

  r.allGuests.slice(1).forEach(g => {
    if (!g.id) return
    const hasService = (rawR?.services || []).some(s => String(s.guest_id) === String(g.id))
    const hasBill = allBills.some(bill => (
      Number(bill.Edit) !== 1
      && billBelongsToCurrentRoom(bill, r)
      && String(serviceBillCurrentGuestId(bill)) === String(g.id)
    ))
    const hasPayment = (rawB?.payments || []).some(p => (
      (!p.edit_flag || Number(p.edit_flag) === 0)
      && !p.deleted_at
      && String(p.booking_room_id) === String(r.roomId)
      && (String(p.guest_id) === String(g.id) || String(p.customer_id) === String(g.id))
    ))
    if (hasService || hasBill || hasPayment) {
      list.push(g)
    }
  })

  return list
}
const masterTransferPreviewServices = (booking) => {
  const masterBills = previewBookingBills(booking).filter(bill => (
    ![3, 4].includes(Number(bill.Status))
    && isMasterBillRecord(bill, booking.rawBooking)
  ))
  const billIds = new Set(masterBills.map(bill => String(bill.Ma)))
  const unlinkedMasterServices = booking.roomItems.flatMap(room => (
    (room.rawRoom?.services || []).filter(service => {
      const linkedBillId = service.service_bill_id || service.serviceBillId
      return isPostedBookingService(service)
        && getServiceRoomFlag(service) === 0
        && (!linkedBillId || !billIds.has(String(linkedBillId)))
    })
  ))

  return groupTransferPreviewServices([...masterBills.map(toTransferPreviewBill), ...unlinkedMasterServices])
}

const transferPreviewPayments = (booking, room = null, targetGuestId = null) => {
  const targetId = targetGuestId || room?.primaryGuestId
  const isPrimary = String(targetId) === String(room?.primaryGuestId)

  return (booking.rawBooking?.payments || [])
    .filter(payment => {
      if (payment.pack2 !== 'DPR' || Number(payment.edit_flag) !== 0 || payment.deleted_at) return false

      if (room) {
        if (String(payment.booking_room_id) !== String(room.roomId)) return false
        return payment.guest_id || payment.customer_id
          ? (String(payment.guest_id) === String(targetId) || String(payment.customer_id) === String(targetId))
          : isPrimary
      }

      return !payment.booking_room_id
    })
    .map((payment, index) => ({
      id: payment.id || `payment-${index}`,
      dateTime: formatServiceDateTime(payment.date || payment.created_at, payment.created_at, payment.open_time || payment.openTime),
      department: payment.department_id || '',
      description: payment.description || 'Thanh toán đặt cọc / Tiền phòng',
      paymentMethod: payment.payment_method_id || '',
      amount: Number(payment.amount) || 0,
      unit: payment.currency || 'VND',
      folio: Number(payment.folio_id) || 1,
      paymentCode: payment.payment_id || '',
      userName: payment.user_name || payment.created_by || 'Admin'
    }))
}

const isTransferEligibleRoom = (room) => [0, 1].includes(Number(room.rawRoom?.status))
const isTransferEligibleBooking = (booking) => [0, 1].includes(Number(booking.rawBooking?.status))
const resolveQuickTransferTargetId = (destination) => {
  if (destination?.roomId) return destination.roomId
  const bookingId = Number(destination?.bookingId)
  return Number.isInteger(bookingId) && bookingId > 0 ? `master-${bookingId}` : null
}

const buildTransferDestinations = bookings => bookings.filter(isTransferEligibleBooking).flatMap(booking => {
  const roomDestinations = booking.roomItems.filter(isTransferEligibleRoom).flatMap(room => {
    const guests = room.allGuests && room.allGuests.length > 0
      ? room.allGuests
      : [{ id: room.primaryGuestId || null, name: room.guestName }]

    return guests.map((g, idx) => {
      const gId = g.id || room.primaryGuestId || null
      const isPrimary = Boolean(
        g.isPrimary ||
        g.is_primary ||
        (room.primaryGuestId && String(gId) === String(room.primaryGuestId)) ||
        (!room.primaryGuestId && idx === 0)
      )
      return {
        key: `room-${room.roomId}-guest-${gId || 'primary'}`,
        bookingId: booking.bookingId,
        groupKey: booking.id,
        roomId: room.roomId,
        guestId: gId,
        isPrimary,
        kind: 'room',
        bookingCode: booking.code,
        bookingName: booking.name,
        roomNumber: room.roomNumber,
        guestName: g.name,
        label: `Phòng ${room.roomNumber} - ${g.name} (${booking.code})`,
        services: roomTransferPreviewServices(booking, room, gId),
        payments: transferPreviewPayments(booking, room, gId)
      }
    })
  })
  return [
    {
      key: `booking-${booking.bookingId ?? booking.id}`,
      bookingId: booking.bookingId,
      groupKey: booking.id,
      roomId: null,
      guestId: null,
      kind: 'booking',
      bookingCode: booking.code,
      bookingName: booking.name,
      label: `BK ${booking.code} - ${booking.name}`,
      services: masterTransferPreviewServices(booking),
      payments: transferPreviewPayments(booking)
    },
    ...roomDestinations
  ]
})
const transferDestinations = computed(() => buildTransferDestinations(allBookingsList.value))

// Note 27/11 (phòng ảo): chuyển bill qua lại giữa phòng ảo và phòng khách ở -> nơi nhận gồm cả nhóm còn lại
// (đang xem Phòng ảo thì thêm phòng khách ở; đang xem Đăng ký hiện tại/cũ thì thêm phòng ảo).
const extraServiceTransferBookings = ref([])
const loadExtraServiceTransferBookings = async () => {
  const otherRegister = appliedCheckoutFilter.value.register === 'virtual' ? 'current' : 'virtual'
  extraServiceTransferBookings.value = await loadCheckoutBookings({ register: otherRegister, assign: false }) || []
}
const serviceTransferDestinations = computed(() => {
  const shownKeys = new Set(allBookingsList.value.map(booking => booking.id))
  const extra = extraServiceTransferBookings.value.filter(booking => !shownKeys.has(booking.id))
  return buildTransferDestinations([...allBookingsList.value, ...extra])
})

const openSplitServiceModal = () => {
  if (denySaleInvoiceMutation()) return
  if (canSplitSelectedServices.value) showSplitServiceModal.value = true
}

const openSplitAction = () => {
  if (denySaleInvoiceMutation()) return
  if (canSplitSelectedDeposit.value) {
    showSplitDepositModal.value = true
    return
  }
  openSplitServiceModal()
}

const isPaymentSelected = payment => selectedPaymentIds.value.includes(Number(payment.id))
const togglePaymentSelection = (payment, checked) => {
  const paymentId = Number(payment.id)
  selectedPaymentIds.value = checked
    ? [...new Set([...selectedPaymentIds.value, paymentId])]
    : selectedPaymentIds.value.filter(id => id !== paymentId)
  if (checked) selectedServiceIds.value = []
}
const paymentSelectionIds = computed(() => displayedPayments.value
  .filter(payment => !payment.isDeleted)
  .map(payment => Number(payment.id))
  .filter(id => Number.isInteger(id) && id > 0))
const areAllPaymentsSelected = computed(() => (
  paymentSelectionIds.value.length > 0
  && paymentSelectionIds.value.every(id => selectedPaymentIds.value.includes(id))
))
const isRoomRateService = (service) => {
  const code = String(service?.serviceCode || service?.service_code || service?.ServiceId || '').toUpperCase()
  const name = String(service?.serviceName || service?.service_name || service?.description || service?.DescriptionServive || '')
  return code === 'RM' || code === 'ER' || name.includes('Tiền phòng')
}

const canAdjustSelectedService = computed(() => (
  Boolean(selectedRoomItem.value)
  && selectedServiceGroups.value.length === 1
  && selectedServiceGroups.value[0].items.every(item => !isRoomRateService(item))
))
const canAdjustSelectedServicePrice = computed(() => canAdjustSelectedService.value && canModifyRateBillService.value)
const canOpenCancelServiceModal = computed(() => canCancelSelectedServices.value || canAdjustSelectedServicePrice.value)
const toggleAllPaymentSelection = (checked) => {
  selectedPaymentIds.value = checked ? [...new Set(paymentSelectionIds.value)] : []
  if (checked) selectedServiceIds.value = []
}

const openCancelServiceModal = async () => {
  if (denySaleInvoiceMutation()) return
  if (canOpenCancelServiceModal.value) {
    const authorized = await uiStore.requestAuthorization()
    if (!authorized) return
    showCancelServiceModal.value = true
  }
}

const openServiceAdjustment = async () => {
  if (denySaleInvoiceMutation()) return
  if (!canAdjustSelectedServicePrice.value) return
  if (isSelectedPostBlocked.value) {
    uiStore.showToast('Booking hoặc phòng đang bật No Post — không thể điều chỉnh dịch vụ.', 'warning')
    return
  }
  const group = selectedServiceGroups.value[0]
  const item = group.items[0]
  showCancelServiceModal.value = false
  const targetBillId = item?.serviceBillId || group?.serviceBillId || (group?.id && String(group.id).startsWith('sb-') ? Number(String(group.id).replace('sb-', '')) : null)

  if (isRoomRateService(item) || group.code === 'RM' || group.code === 'ER') {
    roomAdjustment.value = {
      serviceBillId: targetBillId,
      serviceDate: item.serviceDate || group.dateTime,
      folio: item.folio || group.folio || 1,
      amount: item.totalAmount || group.totalAmount,
      description: item.description || group.name
    }
    showAddServiceModal.value = true
    return
  }

  let adjustmentItems = group.items
  let isFree = false
  if (targetBillId) {
    try {
      const response = await fetchServiceBillDetails(targetBillId)
      const details = response.data?.data || []
      if (details.length) {
        adjustmentItems = details.map((detail, index) => {
          const matchingService = group.items.find(item => Number(item.serviceBillDetailNo) === Number(detail.Ma)) || group.items[index]
          const originalRate = Number(detail.OriginalRate ?? matchingService?.amount ?? 0)
          const storedQuantity = Number(detail.Quantity)
          const quantity = storedQuantity > 0
            ? storedQuantity
            : (originalRate > 0 ? Number(detail.DetailBillOriginalAmount || detail.Amount || 0) / originalRate : (matchingService?.quantity || 1))
          return {
            ...matchingService,
            id: matchingService?.id || `detail-${detail.Ma || index}`,
            serviceCode: detail.ServiceId || matchingService?.serviceCode,
      serviceName: stripTrailingQuantitySuffix(detail.DescriptionServive || matchingService?.serviceName),
            quantity,
            amount: originalRate || (quantity ? Number(detail.DetailBillOriginalAmount || detail.Amount || 0) / quantity : detail.Amount),
            totalAmount: detail.Amount ?? matchingService?.totalAmount
          }
        })
      }
      isFree = Boolean(response.data?.is_free)
    } catch (error) {
      uiStore.showToast('KhÃ´ng táº£i Ä‘Æ°á»£c chi tiáº¿t bill; Ä‘ang dÃ¹ng dá»¯ liá»‡u hiá»‡n cÃ³.', 'warning')
    }
  }

  housekeepingAdjustment.value = {
    serviceBillId: targetBillId,
    serviceDate: item.serviceDate,
    folio: item.folio || group.folio || 1,
    note: item.note || '',
    isFree,
    items: adjustmentItems
  }
  showHousekeepingServiceModal.value = true
}

const cancelSelectedServices = async (reason) => {
  if (denySaleInvoiceMutation()) return
  if (!canCancelSelectedServices.value) return
  isServiceOperationLoading.value = true
  try {
    const isMaster = !selectedRoomItem.value
    const sourceId = selectedRoomItem.value?.roomId || `master-${selectedBooking.value.bookingId}`
    const billIds = [...new Set(selectedServiceItems.value.map(service => Number(service.serviceBillId)).filter(id => Number.isInteger(id) && id > 0))]
    const payload = { service_bill_ids: billIds, reason }
    if (!isMaster) {
      const mirrorIds = cancelMirrorIds(selectedServiceItems.value, visibleServices.value)
      if (mirrorIds.length) payload.service_ids = mirrorIds
    }
    const response = await cancelBookingRoomServices(sourceId, payload)
    showCancelServiceModal.value = false
    await refreshAfterServiceOperation()
    uiStore.showToast(response.data?.message || 'Đã xóa dịch vụ thành công!', 'success')
  } catch (error) {
    uiStore.showToast(error.response?.data?.message || 'Không thể xóa dịch vụ.', 'error')
  } finally {
    isServiceOperationLoading.value = false
  }
}

const openTransferServiceModal = async () => {
  if (denySaleInvoiceMutation()) return
  if (canTransferSelectedServices.value) {
    transferServiceError.value = ''
    extraServiceTransferBookings.value = []
    showTransferServiceModal.value = true
    await loadExtraServiceTransferBookings()
  }
}

const openTransferPaymentModal = () => {
  if (denySaleInvoiceMutation()) return
  if (canTransferSelectedDeposit.value) {
    transferPaymentError.value = ''
    showTransferPaymentModal.value = true
  }
}

const openDebtSettlementModal = async () => {
  if (denySaleInvoiceMutation()) return
  if (canOpenDebtSettlement.value) {
    const authorized = await uiStore.requestAuthorization()
    if (!authorized) return
    showDebtSettlementModal.value = true
  }
}

const handleDebtSettlementSuccess = async (message) => {
  await refreshCheckoutData()
  uiStore.showToast(message || 'Đã cập nhật giải trừ công nợ thành công!', 'success')
}

const openQuickTransferBillModal = async () => {
  if (denySaleInvoiceMutation()) return
  if (!hasQuickTransferTarget.value) {
    uiStore.showToast('Vui lòng chọn phòng nhận dịch vụ.', 'warning')
    return
  }
  showQuickTransferBillModal.value = true
  quickTransferLoadingText.value = 'Đang tải danh sách dịch vụ...'
  isServiceOperationLoading.value = true
  try {
    const targetId = selectedRoomItem.value?.roomId || `master-${selectedBooking.value.bookingId}`
    const response = await fetchQuickTransferCandidates(targetId, selectedRoomItem.value && selectedGuestId.value
      ? { target_guest_id: selectedGuestId.value }
      : {})
    quickTransferCandidates.value = response.data?.data || []
  } catch (error) {
    quickTransferCandidates.value = []
    uiStore.showToast(error.response?.data?.message || 'Không thể tải danh sách dịch vụ.', 'error')
  } finally {
    isServiceOperationLoading.value = false
    quickTransferLoadingText.value = ''
  }
}

const submitQuickTransferBills = async (billIds) => {
  if (denySaleInvoiceMutation()) return
  if (!hasQuickTransferTarget.value || !billIds.length) return
  quickTransferLoadingText.value = 'Đang chuyển bill nhanh...'
  isServiceOperationLoading.value = true
  try {
    const targetId = selectedRoomItem.value?.roomId || `master-${selectedBooking.value.bookingId}`
    const payload = { bill_ids: billIds }
    if (selectedRoomItem.value && selectedGuestId.value) payload.target_guest_id = selectedGuestId.value
    const response = await quickTransferBookingRoomServices(targetId, payload)
    showQuickTransferBillModal.value = false
    await refreshAfterServiceOperation(1)
    uiStore.showToast(response.data?.message || 'Đã tập hợp dịch vụ thành công!', 'success')
  } catch (error) {
    uiStore.showToast(error.response?.data?.message || 'Không thể tập hợp dịch vụ.', 'error')
  } finally {
    isServiceOperationLoading.value = false
    quickTransferLoadingText.value = ''
  }
}

const refreshAfterServiceOperation = async (folio = null) => {
  selectedServiceIds.value = []
  if (folio) activeFolioTab.value = String(folio)
  await handleServiceAdded(null, { showToast: false })
}

const splitSelectedServices = async (payload) => {
  if (denySaleInvoiceMutation()) return
  if (!canSplitSelectedServices.value) return
  isServiceOperationLoading.value = true
  try {
    const isMaster = !selectedRoomItem.value
    const sourceId = selectedRoomItem.value?.roomId || `master-${selectedBooking.value.bookingId}`
    // Bill gắn thẳng vào phòng (không có dòng dịch vụ phòng) tách theo mã bill, không gửi như mã dịch vụ.
    const isDirectRoomBill = !isMaster && selectedServiceItems.value.every(service => !service.bookingRoomServiceId)
    const target = isMaster
      ? { bill_ids: selectedServiceIds.value.map(Number) }
      : isDirectRoomBill
        ? { bill_ids: [...new Set(selectedServiceItems.value.map(service => Number(service.serviceBillId)))] }
        : { service_ids: selectedServiceIds.value.map(Number) }
    await splitBookingRoomServicesFolio(sourceId, { ...target, ...payload })
    showSplitServiceModal.value = false
    // Về tab Tất cả để thấy ngay cả phần còn lại lẫn phần vừa tách (trước đây nhảy sang folio đích, chỉ thấy 1 phần).
    await refreshAfterServiceOperation('A')
    uiStore.showToast('Tách dịch vụ thành công!', 'success')
  } catch (error) {
    console.error('Không thể tách dịch vụ:', error)
    uiStore.showToast(error.response?.data?.message || 'Không thể tách dịch vụ.', 'error')
  } finally {
    isServiceOperationLoading.value = false
  }
}

const splitSelectedDeposit = async ({ amount, folio }) => {
  if (denySaleInvoiceMutation()) return
  if (!canSplitSelectedDeposit.value) return
  const payment = selectedPaymentItems.value[0]
  const targetAmount = Number(amount)
  const sourceAmount = Number(((Number(payment.amount) || 0) - targetAmount).toFixed(2))
  if (!(targetAmount > 0) || !(sourceAmount > 0)) return
  isServiceOperationLoading.value = true
  try {
    const response = await splitPayment(payment.id, {
      amounts: [sourceAmount, targetAmount],
      folio_id: Number(folio)
    })
    showSplitDepositModal.value = false
    selectedPaymentIds.value = []
    activeFolioTab.value = String(folio)
    await handleServiceAdded(null, { showToast: false })
    uiStore.showToast(response.data?.message || 'Đã tách cọc thành công!', 'success')
  } catch (error) {
    uiStore.showToast(error.response?.data?.message || 'Không thể tách cọc.', 'error')
  } finally {
    isServiceOperationLoading.value = false
  }
}

const transferSelectedServices = async (destination) => {
  if (denySaleInvoiceMutation()) return
  if (!canTransferSelectedServices.value) return
  const isMaster = !selectedRoomItem.value
  const quickTransferTargetId = isMaster ? resolveQuickTransferTargetId(destination) : null
  if (isMaster && !quickTransferTargetId) {
    transferServiceError.value = 'Không xác định được nơi nhận dịch vụ.'
    uiStore.showToast(transferServiceError.value, 'error')
    return
  }
  isServiceOperationLoading.value = true
  try {
    const sourceId = selectedRoomItem.value?.roomId || `master-${selectedBooking.value.bookingId}`
    const billIds = [...new Set(selectedServiceItems.value.map(service => Number(service.serviceBillId)).filter(id => Number.isInteger(id) && id > 0))]
    const mirrorIds = [...new Set(selectedServiceItems.value.map(service => service.bookingRoomServiceId).filter(Number.isInteger))]
    const isCrossBooking = String(destination.bookingId) !== String(selectedBooking.value?.bookingId)
    const response = isMaster
      ? isCrossBooking
        ? await transferBookingRoomServicesFolio(sourceId, {
            service_bill_ids: billIds,
            target_booking_id: destination.bookingId,
            target_room_id: destination.roomId,
            target_guest_id: destination.guestId,
          })
        : await quickTransferBookingRoomServices(quickTransferTargetId, {
          bill_ids: billIds,
          target_guest_id: destination.guestId
        })
      : await transferBookingRoomServicesFolio(sourceId, {
          service_bill_ids: billIds,
          ...(mirrorIds.length ? { service_ids: mirrorIds } : {}),
          target_booking_id: destination.bookingId,
          target_room_id: destination.roomId,
          target_guest_id: destination.guestId
        })
    showTransferServiceModal.value = false
    await refreshAfterServiceOperation()
    uiStore.showToast(response.data?.message || 'Chuyển dịch vụ thành công!', 'success')
  } catch (error) {
    transferServiceError.value = error.response?.data?.message || 'Không thể chuyển dịch vụ. Vui lòng kiểm tra lại bill và nơi nhận.'
    console.error('Không thể chuyển dịch vụ:', error)
    uiStore.showToast(transferServiceError.value, 'error')
  } finally {
    isServiceOperationLoading.value = false
  }
}

const transferSelectedPayment = async (destination) => {
  if (denySaleInvoiceMutation()) return
  if (!canTransferSelectedDeposit.value) return
  isServiceOperationLoading.value = true
  try {
    const response = await transferPayments({
      payment_ids: selectedPaymentItems.value.map(payment => Number(payment.id)),
      target_booking_id: destination.bookingId,
      target_room_id: destination.roomId,
      target_guest_id: destination.guestId
    })
    showTransferPaymentModal.value = false
    selectedPaymentIds.value = []
    await handleServiceAdded(null, { showToast: false })
    uiStore.showToast(response.data?.message || 'Chuyển cọc thành công!', 'success')
  } catch (error) {
    transferPaymentError.value = error.response?.data?.message || 'Không thể chuyển cọc. Vui lòng kiểm tra lại cọc và nơi nhận.'
    uiStore.showToast(transferPaymentError.value, 'error')
  } finally {
    isServiceOperationLoading.value = false
  }
}


const handleServiceDragStart = (group, event) => {
  if (!canMoveServiceGroupFolio(group)) {
    event.preventDefault()
    return
  }
  draggedServiceGroup.value = group
  event.dataTransfer.effectAllowed = 'move'
  event.dataTransfer.setData('text/plain', group.id)
}

const handleServiceDragEnd = () => {
  draggedServiceGroup.value = null
  draggedPayment.value = null
  draggedOverFolio.value = null
  draggedOverRoom.value = null
}

const isDepositOrAdvancePayment = (payment) => {
  const rawPayment = payment?.rawPayment
  if (!rawPayment) return false
  const pack2 = String(rawPayment.pack2 || '').toUpperCase()
  const pack4 = String(rawPayment.pack4 || '').toUpperCase()
  return pack4 === 'AP' || (pack2 === 'DPR' && pack4 !== 'PY')
}

const canTransferPayment = (payment) => (
  isDepositOrAdvancePayment(payment)
  && !payment.paymentId
  && payment.status === 1
  && payment.editFlag === 0
)
// Dòng 476 (note 28/11): đổi folio (chia folio để in bill) cho cả dòng đã thanh toán; chỉ chặn dòng đã xóa/đã chuyển.
// Chuyển sang phòng/booking khác vẫn theo canTransferPayment (cọc chưa dùng).
const canMovePaymentFolio = (payment) => Boolean(payment)
  && invoiceCan('transfer')
  && Number(payment.editFlag ?? 0) === 0
  && ![3, 4].includes(Number(payment.status))

const roomDropKey = (booking, room, guest = null) => [
  booking?.bookingId,
  room?.roomId,
  guest?.id || room?.primaryGuestId || '',
].join(':')

const startDescriptionEdit = (type, item) => {
  if (denySaleInvoiceMutation()) return
  if (!invoiceCan('desc_edit')) {
    uiStore.showToast(invoiceLockTitle('desc_edit'), 'warning')
    return
  }
  const id = type === 'payment' ? item?.id : item?.serviceBillId
  if (!id || String(id).startsWith('P-fallback')) return
  if (type === 'payment' && item?.isDeleted) return
  if (type === 'service' && (item?.items || []).some(service => service.isDeleted)) return
  if (isDescriptionEditing(type, id)) return
  const original = type === 'payment' ? String(item.description || '') : String(item.name || '')
  editingDescription.value = { type, id: String(id), original }
  descriptionDraft.value = original
}

// Ô sửa mô tả tự nhận focus để bấm ra ngoài (blur) là lưu được.
const vAutofocus = { mounted: el => el.focus() }

const isDescriptionEditing = (type, id) => (
  editingDescription.value?.type === type
  && String(editingDescription.value.id) === String(id)
)

const cancelDescriptionEdit = () => {
  editingDescription.value = null
  descriptionDraft.value = ''
}

// Dòng 230: Enter hoặc bấm ra ngoài (blur) đều lưu; mô tả không đổi thì chỉ đóng ô sửa.
const saveDescriptionEdit = async ({ fromBlur = false } = {}) => {
  if (denySaleInvoiceMutation()) return
  if (!editingDescription.value || isDescriptionSaving.value) return
  const editing = editingDescription.value
  const { type, id } = editing
  const description = descriptionDraft.value.trim()
  if (!description) {
    if (fromBlur) {
      cancelDescriptionEdit()
      return
    }
    uiStore.showToast('Mô tả không được để trống.', 'warning')
    return
  }
  if (description === String(editing.original || '').trim()) {
    cancelDescriptionEdit()
    return
  }

  isDescriptionSaving.value = true
  try {
    if (type === 'payment') {
      await updatePayment(id, { description })
    } else {
      await http.patch(`/service-bills/${id}/description`, { description })
    }
    // Người dùng có thể đã bấm sang ô mô tả khác trong lúc đang lưu: không đóng ô mới đó.
    if (editingDescription.value === editing) cancelDescriptionEdit()
    await refreshCheckoutData()
    uiStore.showToast('Đã cập nhật mô tả.', 'success')
  } catch (error) {
    uiStore.showToast(error.response?.data?.message || 'Không thể cập nhật mô tả.', 'error')
  } finally {
    isDescriptionSaving.value = false
  }
}

const handlePaymentDragStart = (payment, event) => {
  if (!canMovePaymentFolio(payment)) {
    event.preventDefault()
    return
  }
  draggedPayment.value = payment
  event.dataTransfer.effectAllowed = 'move'
  event.dataTransfer.setData('text/plain', String(payment.id))
}

const handleFolioDrop = async (folio) => {
  if (denySaleInvoiceMutation()) {
    handleServiceDragEnd()
    return
  }
  const group = draggedServiceGroup.value
  const payment = draggedPayment.value
  const targetFolio = Number(folio)
  draggedOverFolio.value = null
  if (payment) {
    if (!canMovePaymentFolio(payment)) {
      handleServiceDragEnd()
      return
    }
    const selectedTransferablePayments = selectedPaymentItems.value.filter(canMovePaymentFolio)
    const paymentIdsToTransfer = [...new Set([
      ...selectedTransferablePayments.map(item => Number(item.id)),
      Number(payment.id),
    ])].filter(id => Number.isInteger(id) && id > 0)
    const movablePaymentIds = paymentIdsToTransfer.filter(id => {
      const item = paymentsList.value.find(candidate => Number(candidate.id) === id)
      return item && Number(item.folio) !== targetFolio
    })
    if (movablePaymentIds.length === 0) {
      handleServiceDragEnd()
      return
    }
    isServiceOperationLoading.value = true
    try {
      const response = await transferPaymentFolio(payment.id, {
        folio_id: targetFolio,
        payment_ids: movablePaymentIds,
      })
      selectedPaymentIds.value = []
      activeFolioTab.value = String(targetFolio)
      await handleServiceAdded(null, { showToast: false })
      uiStore.showToast(response.data?.message || `Đã chuyển ${movablePaymentIds.length} cọc sang Folio mới.`, 'success')
    } catch (error) {
      uiStore.showToast(error.response?.data?.message || 'Không thể chuyển Folio cọc.', 'error')
    } finally {
      isServiceOperationLoading.value = false
      handleServiceDragEnd()
    }
    return
  }

  if (!group || !canMoveServiceGroupFolio(group) || Number(group.folio) === targetFolio) {
    handleServiceDragEnd()
    return
  }

  const isMaster = !selectedRoomItem.value
  // Khi có dòng được tick, kéo thả chuyển tất cả dòng chưa thanh toán đã chọn.
  // Bảng dịch vụ trộn 2 loại dòng: dòng booking_room_services (gửi service_ids)
  // và bill thuần ServiceBill (id = Ma, gửi service_bill_ids). Master chỉ nhận mã bill.
  const serviceIdSet = new Set()
  const billIdSet = new Set()
  const positiveInt = value => (Number.isInteger(Number(value)) && Number(value) > 0 ? Number(value) : null)
  const collectIds = (items) => {
    items.forEach(item => {
      // Dòng 476: đổi folio cho cả dòng đã thanh toán; chỉ bỏ dòng đã xóa.
      if (item.isDeleted || Number(item.status) === 3) return
      const serviceId = positiveInt(item.bookingRoomServiceId)
      const billId = positiveInt(item.serviceBillId)
      if (isMaster) {
        const masterBillId = billId ?? (serviceId ? null : positiveInt(item.id))
        if (masterBillId) billIdSet.add(masterBillId)
      } else if (billId) {
        // Ưu tiên mã bill (luôn thuộc phòng đang xem): dòng mirror của bill đã chuyển qua lại có thể còn gắn phòng khác
        // -> lỗi "Có dịch vụ không thuộc phòng đang chọn". Backend tự đồng bộ folio dòng mirror cùng bill.
        billIdSet.add(billId)
      } else if (serviceId) {
        serviceIdSet.add(serviceId)
      }
    })
  }

  collectIds(selectedServiceItems.value)
  collectIds(group.items)
  const transferCount = serviceIdSet.size + billIdSet.size

  if (transferCount === 0) {
    handleServiceDragEnd()
    return
  }

  isServiceOperationLoading.value = true
  try {
    const targetRoomId = selectedRoomItem.value?.roomId || `master-${selectedBooking.value?.bookingId}`
    const payload = { folio: targetFolio }
    if (serviceIdSet.size > 0) payload.service_ids = [...serviceIdSet]
    if (billIdSet.size > 0) payload.service_bill_ids = [...billIdSet]
    await transferBookingRoomServicesFolio(targetRoomId, payload)
    selectedServiceIds.value = []
    activeFolioTab.value = String(targetFolio)
    await handleServiceAdded(null, { showToast: false })
    uiStore.showToast(`Đã chuyển ${transferCount} dịch vụ sang Folio ${targetFolio}!`, 'success')
  } catch (error) {
    console.error('Không thể chuyển Folio dịch vụ:', error)
    uiStore.showToast(error.response?.data?.message || 'Không thể chuyển Folio dịch vụ.', 'error')
  } finally {
    isServiceOperationLoading.value = false
    handleServiceDragEnd()
  }
}

const handleRoomDragOver = (booking, room, guest = null) => {
  draggedOverRoom.value = roomDropKey(booking, room, guest)
}

const handleRoomDrop = async (booking, room, guest = null) => {
  if (denySaleInvoiceMutation()) {
    handleServiceDragEnd()
    return
  }
  const group = draggedServiceGroup.value
  const payment = draggedPayment.value
  const destination = {
    bookingId: booking?.bookingId,
    roomId: room?.roomId || null,
    guestId: guest?.id || room?.primaryGuestId || null,
  }
  draggedOverRoom.value = null

  // Kéo chuyển bill / cọc / thanh toán trước được sang khách khác trong cùng phòng;
  // chỉ bỏ qua khi thả lại đúng khách đang xem.
  const sourceGuestId = selectedGuestId.value || selectedRoomItem.value?.primaryGuestId || null
  const isSameRoomGuest = room
    && String(destination.roomId) === String(selectedRoomItem.value?.roomId || '')
    && String(destination.guestId || '') === String(sourceGuestId || '')

  // Folio phòng ảo không có booking: chỉ nhận thả vào đúng dòng phòng (không có Master).
  const isVirtualFolioTarget = Boolean(booking?.virtualRoomId)
  if ((!destination.bookingId && !(isVirtualFolioTarget && destination.roomId))
    || (room && !destination.roomId)
    || (!room && isVirtualFolioTarget)
    || isSameRoomGuest
    || (!room && !selectedRoomItem.value && String(destination.bookingId) === String(selectedBooking.value?.bookingId))) {
    handleServiceDragEnd()
    return
  }

  if (payment) {
    if (!canTransferPayment(payment)) {
      handleServiceDragEnd()
      return
    }
    const selectedTransferablePayments = selectedPaymentItems.value.filter(canTransferPayment)
    const paymentIdsToTransfer = [...new Set([
      ...selectedTransferablePayments.map(item => Number(item.id)),
      Number(payment.id),
    ])].filter(id => Number.isInteger(id) && id > 0)

    isServiceOperationLoading.value = true
    try {
      const response = await transferPayments({
        payment_ids: paymentIdsToTransfer,
        target_booking_id: destination.bookingId,
        target_room_id: destination.roomId,
        target_guest_id: destination.guestId,
      })
      selectedPaymentIds.value = []
      await refreshCheckoutData()
      uiStore.showToast(response.data?.message || `Đã chuyển ${paymentIdsToTransfer.length} khoản thanh toán.`, 'success')
    } catch (error) {
      uiStore.showToast(error.response?.data?.message || 'Không thể chuyển khoản thanh toán.', 'error')
    } finally {
      isServiceOperationLoading.value = false
      handleServiceDragEnd()
    }
    return
  }

  if (!group || !canTransferServiceGroup(group)) {
    handleServiceDragEnd()
    return
  }

  const isMaster = !selectedRoomItem.value
  const quickTransferTargetId = isMaster ? resolveQuickTransferTargetId(destination) : null
  if (isMaster && !quickTransferTargetId) {
    uiStore.showToast('Không xác định được nơi nhận dịch vụ.', 'error')
    handleServiceDragEnd()
    return
  }
  const sourceId = selectedRoomItem.value?.roomId || `master-${selectedBooking.value?.bookingId}`
  const selectedItems = selectedServiceItems.value.filter(service => !service.isPaid && Number(service.status) !== 2)
  const draggedItems = group.items.filter(service => !service.isPaid && Number(service.status) !== 2)
  const transferItemKey = item => {
    const mirrorId = Number(item.bookingRoomServiceId)
    if (Number.isInteger(mirrorId) && mirrorId > 0) return `mirror-${mirrorId}`
    const billId = Number(item.serviceBillId)
    if (Number.isInteger(billId) && billId > 0) return `bill-${billId}`
    return `item-${String(item.id)}`
  }
  const itemsToTransfer = selectedItems.length > 0
    ? [...new Map([...selectedItems, ...draggedItems].map(item => [transferItemKey(item), item])).values()]
    : draggedItems

  if (itemsToTransfer.length === 0) {
    handleServiceDragEnd()
    return
  }

  isServiceOperationLoading.value = true
  try {
    const serviceBillIds = [...new Set(itemsToTransfer
      .map(item => Number(item.serviceBillId))
      .filter(id => Number.isInteger(id) && id > 0))]
    const mirrorServiceIds = [...new Set(itemsToTransfer
      .map(item => Number(item.bookingRoomServiceId))
      .filter(id => Number.isInteger(id) && id > 0))]
    const masterBillIds = [...new Set(itemsToTransfer
      .map(item => Number(item.serviceBillId || item.id))
      .filter(id => Number.isInteger(id) && id > 0))]
    if (!isMaster && serviceBillIds.length > 0 && itemsToTransfer.some(item => {
      const billId = Number(item.serviceBillId)
      return !Number.isInteger(billId) || billId <= 0
    })) {
      uiStore.showToast('Có dịch vụ chưa liên kết với hóa đơn nên không thể chuyển cùng lúc.', 'error')
      return
    }

    const isCrossBooking = String(destination.bookingId) !== String(selectedBooking.value?.bookingId)
    const response = isMaster
      ? isCrossBooking
        ? await transferBookingRoomServicesFolio(sourceId, {
            service_bill_ids: masterBillIds,
            ...(mirrorServiceIds.length > 0 ? { service_ids: mirrorServiceIds } : {}),
            target_booking_id: destination.bookingId,
            target_room_id: destination.roomId,
            target_guest_id: destination.guestId,
          })
        : await quickTransferBookingRoomServices(quickTransferTargetId, {
            bill_ids: masterBillIds,
            target_guest_id: destination.guestId,
          })
      : await transferBookingRoomServicesFolio(sourceId, {
          ...(serviceBillIds.length > 0
            ? { service_bill_ids: serviceBillIds, ...(mirrorServiceIds.length > 0 ? { service_ids: mirrorServiceIds } : {}) }
            : { service_ids: mirrorServiceIds }),
          target_booking_id: destination.bookingId,
          target_room_id: destination.roomId,
          target_guest_id: destination.guestId,
        })
    selectedServiceIds.value = []
    await refreshCheckoutData()
    uiStore.showToast(response.data?.message || 'Đã chuyển bill sang phòng mới.', 'success')
  } catch (error) {
    uiStore.showToast(error.response?.data?.message || 'Không thể chuyển bill sang phòng mới.', 'error')
  } finally {
    isServiceOperationLoading.value = false
    handleServiceDragEnd()
  }
}

const totalServiceAmount = computed(() => {
  return visibleServices.value.reduce((acc, s) => acc + (s.totalAmount || (s.amount * s.quantity)), 0)
})

// Giải trừ CN chỉ áp dụng cho thanh toán công nợ AC: so tổng payment_debt_settlements với số tiền dòng thanh toán.
const debtSettlementLabel = (pmCode, payment) => {
  if (pmCode !== 'AC') return ''
  const settled = Number(payment.settled_amount) || 0
  if (settled <= 0) return ''
  return Math.round((Number(payment.amount) - settled) * 100) <= 0 ? 'Đã thu' : 'Còn thiếu'
}

// Thanh toán thuộc Phiếu Tổng / phòng / khách đang chọn.
const paymentBelongsToSelection = (p) => {
  const room = selectedRoomItem.value
  const currentRoomId = room?.roomId || room?.rawRoom?.id || null
  const currentGuestId = selectedGuestId.value || room?.primaryGuestId
  const isPrimaryGuest = room ? (String(currentGuestId) === String(room.primaryGuestId)) : false
  // Nếu chọn dòng Phiếu Tổng (Master Header): chỉ hiển thị cọc của Master (không có booking_room_id)
  if (!currentRoomId) return !p.booking_room_id

  // Chọn phòng lẻ: chỉ hiển thị cọc thuộc đúng phòng đó
  if (!p.booking_room_id || String(p.booking_room_id) !== String(currentRoomId)) return false

  const pGuestId = p.guest_id || p.customer_id || p.guestId || null
  // Khoản chung của phòng chỉ thuộc khách đại diện.
  if (!pGuestId) return isPrimaryGuest
  return currentGuestId && String(pGuestId) === String(currentGuestId)
}

const processPaymentRecord = (p, idx) => {
  const pmCode = String(p.payment_method_id || p.payment_method?.code || p.paymentMethod || '').toUpperCase()
  const pmName = p.payment_method?.name || p.payment_method_name || (pmCode === 'AC' ? 'Công nợ' : p.payment_method_id) || ''
  return {
    id: p.id || `P${idx}`,
    dateTime: formatServiceDateTime(p.date || p.payment_date || p.created_at || new Date(), p.created_at, p.open_time || p.openTime),
    department: p.department_id || '',
    description: p.description || p.note || 'Thanh toán đặt cọc / Tiền phòng',
    paymentMethod: pmName,
    paymentMethodCode: pmCode,
    amount: Number(p.amount) || 0,
    unit: p.currency || 'VND',
    folio: Number(p.folio_id) || 1,
    paymentCode: p.payment_id || '',
    paymentId: p.payment_id || null,
    status: Number(p.status),
    editFlag: Number(p.edit_flag),
    isDeleted: p.deleted_at ? 'Có' : '',
    vatNo: p.vat_no || '',
    accounting: debtSettlementLabel(pmCode, p),
    userName: p.user?.name || p.user?.username || p.user_name || p.created_by || p.username || 'Admin',
    rawPayment: p
  }
}

const paymentsList = computed(() => {
  if (!selectedBooking.value) return []

  const payments = []
  const rawB = selectedBooking.value.rawBooking

  if (rawB && rawB.payments && Array.isArray(rawB.payments) && rawB.payments.length > 0) {
    rawB.payments
      .filter(p => p && !p.deleted_at && !(p.edit_flag !== undefined && Number(p.edit_flag) !== 0) && paymentBelongsToSelection(p))
      .forEach((p, idx) => payments.push(processPaymentRecord(p, idx)))
  } else if (!selectedRoomItem.value && selectedBooking.value.paidAmount > 0) {
    payments.push({
      id: `P-fallback`,
      dateTime: formatDate(selectedBooking.value.arrivalDate),
      department: 'Lễ tân',
      description: 'Thanh toán đặt cọc phòng',
      paymentMethod: 'Chuyển khoản',
      amount: selectedBooking.value.paidAmount,
      unit: 'VND',
      folio: 1,
      paymentCode: '',
      paymentId: null,
      status: 1,
      editFlag: 0,
      isDeleted: '',
      vatNo: '',
      accounting: '',
      userName: 'Admin'
    })
  }

  return payments
})

// Dòng 494 (note 21/12): lọc "Đã xoá" thì bảng Thanh toán cũng chỉ hiện thanh toán đã xóa (chỉ xem).
const isDeletedFilterActive = computed(() => serviceFilter.value?.displayFilter === 'deleted')
const deletedPaymentsList = computed(() => (selectedBooking.value?.rawBooking?.deleted_payments || [])
  .filter(paymentBelongsToSelection)
  .map(processPaymentRecord))

const visiblePaymentsList = computed(() => {
  const payments = isDeletedFilterActive.value
    ? filterDeletedPayments(deletedPaymentsList.value, serviceFilter.value)
    : paymentsList.value
  return activeFolioTab.value === 'A'
    ? payments
    : payments.filter(payment => String(payment.folio) === String(activeFolioTab.value))
})

// ===== Dòng 476/479: lọc nhanh trên đầu cột + ẩn hiện / sắp xếp cột bảng Dịch vụ, Thanh toán =====
const dayPart = value => String(value || '').slice(0, 10)
const SERVICE_COLUMNS = [
  { key: 'date', label: 'Ngày/Giờ', filter: 'list', value: group => dayPart(group.dateTime) },
  { key: 'code', label: 'Dịch Vụ', filter: 'list', value: group => group.code },
  { key: 'name', label: 'Mô Tả', filter: 'search', value: group => group.name },
  { key: 'department', label: 'Bộ Phận', filter: 'list', value: group => group.department },
  { key: 'amount', label: 'Số Tiền', filter: 'list', value: group => formatSummaryMoney(group.totalAmount) },
  { key: 'quantity', label: 'SL' },
  { key: 'paymentCode', label: 'Mã TT' },
  { key: 'folio', label: 'Folio', filter: 'list', value: group => group.folio },
  { key: 'tax', label: 'Tax' },
  { key: 'serviceCharge', label: 'Phí Phục Vụ' },
  { key: 'vatNo', label: 'Số VAT' },
  { key: 'userName', label: 'Người Dùng' },
]
const PAYMENT_COLUMNS = [
  { key: 'date', label: 'Ngày/Giờ', filter: 'list', value: payment => dayPart(payment.dateTime) },
  { key: 'department', label: 'Bộ Phận', filter: 'list', value: payment => payment.department },
  { key: 'description', label: 'Mô Tả', filter: 'search', value: payment => payment.description },
  { key: 'method', label: 'HTTT' },
  { key: 'amount', label: 'Số Tiền', filter: 'list', value: payment => formatMoney(payment.amount) },
  { key: 'folio', label: 'Folio', filter: 'list', value: payment => payment.folio },
  { key: 'paymentCode', label: 'Mã Thanh Toán' },
  { key: 'vatNo', label: 'Số VAT' },
  { key: 'accounting', label: 'Giải Trừ CN' },
  { key: 'userName', label: 'Người Dùng' },
]
const SERVICE_LAYOUT_KEY = 'pms_checkout_service_columns'
const PAYMENT_LAYOUT_KEY = 'pms_checkout_payment_columns'
// Dòng 476 (note 03/12): cấu hình cột lưu theo user trên server (settings.checkout_columns) để đăng xuất /
// đăng nhập lại vẫn giữ; localStorage chỉ là bản dự phòng (bị xóa hết khóa pms_* khi phiên trả 401).
const readLocalColumnLayout = (storageKey) => {
  try { return localStorage.getItem(storageKey) } catch { return null }
}
const serviceColumnLayout = ref(savedColumnLayout(authStore.settings, 'service', readLocalColumnLayout(SERVICE_LAYOUT_KEY), SERVICE_COLUMNS))
const paymentColumnLayout = ref(savedColumnLayout(authStore.settings, 'payment', readLocalColumnLayout(PAYMENT_LAYOUT_KEY), PAYMENT_COLUMNS))
const sameColumnLayout = (a, b) => JSON.stringify(a || null) === JSON.stringify(b || null)
let columnLayoutSaveTimer = null
// Người dùng đã chỉnh cột trên trang này: không lấy cấu hình server đè lại (phản hồi lưu về chậm
// mang bản cũ sẽ làm cột vừa tắt tự bật lại khi tắt / bật liên tiếp nhiều cột).
let columnLayoutTouched = false
let applyingServerColumnLayout = false
watch([serviceColumnLayout, paymentColumnLayout], ([service, payment]) => {
  if (applyingServerColumnLayout) {
    applyingServerColumnLayout = false
    return
  }
  columnLayoutTouched = true
  try {
    localStorage.setItem(SERVICE_LAYOUT_KEY, JSON.stringify(service))
    localStorage.setItem(PAYMENT_LAYOUT_KEY, JSON.stringify(payment))
  } catch { /* bỏ qua */ }
  clearTimeout(columnLayoutSaveTimer)
  columnLayoutSaveTimer = setTimeout(() => {
    const saved = authStore.settings?.checkout_columns || {}
    if (sameColumnLayout(saved.service, service) && sameColumnLayout(saved.payment, payment)) return
    authStore.updateUserSettings({ checkout_columns: { service, payment } }).catch(() => { /* giữ bản trên máy */ })
  }, 400)
}, { deep: true })
// Thiết lập user có thể nạp xong sau khi trang đã mở: áp dụng cấu hình cột đã lưu trên server
// (chỉ khi người dùng chưa chỉnh cột trên trang này).
watch(() => authStore.settings?.checkout_columns, (saved) => {
  if (columnLayoutTouched || !saved) return
  const service = saved.service ? savedColumnLayout(authStore.settings, 'service', null, SERVICE_COLUMNS) : serviceColumnLayout.value
  const payment = saved.payment ? savedColumnLayout(authStore.settings, 'payment', null, PAYMENT_COLUMNS) : paymentColumnLayout.value
  if (sameColumnLayout(service, serviceColumnLayout.value) && sameColumnLayout(payment, paymentColumnLayout.value)) return
  applyingServerColumnLayout = true
  serviceColumnLayout.value = service
  paymentColumnLayout.value = payment
}, { deep: true })
const columnLabels = columns => Object.fromEntries(columns.map(column => [column.key, column.label]))
const serviceColumnLabels = columnLabels(SERVICE_COLUMNS)
const paymentColumnLabels = columnLabels(PAYMENT_COLUMNS)
const visibleColumnsOf = (layout, columns) => layout
  .filter(item => item.visible)
  .map(item => columns.find(column => column.key === item.key))
  .filter(Boolean)
const serviceVisibleColumns = computed(() => visibleColumnsOf(serviceColumnLayout.value, SERVICE_COLUMNS))
const paymentVisibleColumns = computed(() => visibleColumnsOf(paymentColumnLayout.value, PAYMENT_COLUMNS))

const serviceColumnFilters = ref({})
const paymentColumnFilters = ref({})
const setServiceColumnFilter = (key, value) => { serviceColumnFilters.value = { ...serviceColumnFilters.value, [key]: value } }
const setPaymentColumnFilter = (key, value) => { paymentColumnFilters.value = { ...paymentColumnFilters.value, [key]: value } }
const clearServiceColumnFilters = () => { serviceColumnFilters.value = {} }
const clearPaymentColumnFilters = () => { paymentColumnFilters.value = {} }
const hasServiceColumnFilter = computed(() => hasActiveColumnFilter(serviceColumnFilters.value))
const hasPaymentColumnFilter = computed(() => hasActiveColumnFilter(paymentColumnFilters.value))
const displayedServiceGroups = computed(() => applyColumnFilters(serviceGroups.value, SERVICE_COLUMNS, serviceColumnFilters.value))
const displayedPayments = computed(() => applyColumnFilters(visiblePaymentsList.value, PAYMENT_COLUMNS, paymentColumnFilters.value))
const serviceColumnOptions = column => columnFilterOptions(serviceGroups.value, column)
const paymentColumnOptions = column => columnFilterOptions(visiblePaymentsList.value, column)
// Chuyển sang đăng ký / phòng khác thì bỏ lọc cột để không ẩn nhầm dữ liệu của dòng mới.
watch(() => [selectedBooking.value?.id, selectedRoomItem.value?.roomId], () => {
  clearServiceColumnFilters()
  clearPaymentColumnFilters()
})

const frontDeskPrepayments = computed(() => {
  const payments = selectedBooking.value?.rawBooking?.payments || []
  const selectedRoomId = selectedRoomItem.value?.roomId || null
  const selectedGuestIdValue = selectedGuestId.value || null
  return payments.filter(payment => (
    payment
    && String(payment.pack4 || '').toUpperCase() === 'AP'
    && (selectedRoomId
      ? String(payment.booking_room_id || '') === String(selectedRoomId)
      : !payment.booking_room_id)
    && (!selectedGuestIdValue || !payment.guest_id || String(payment.guest_id) === String(selectedGuestIdValue))
    && Number(payment.edit_flag || 0) === 0
    && !payment.deleted_at
  ))
})

const folioDepositTotal = (folio) => {
  const unusedPayments = paymentsList.value.filter(payment => (
    isDepositOrAdvancePayment(payment)
    && !payment.paymentCode
    && Number(payment.status) !== 2
    && Number(payment.editFlag) === 0
    && !payment.isDeleted
  ))
  if (String(folio) === 'A') {
    return unusedPayments.reduce((total, payment) => total + (Number(payment.amount) || 0), 0)
  }
  return unusedPayments
    .filter(payment => String(payment.folio) === String(folio))
    .reduce((total, payment) => total + (Number(payment.amount) || 0), 0)
}

const totalPaymentAmount = computed(() => {
  return visiblePaymentsList.value.reduce((acc, p) => acc + p.amount, 0)
})

const currentFolioUnpaidServices = computed(() => {
  return visibleServices.value.filter(s => !s.paymentCode && String(s.status) !== '2')
})

const currentFolioUnpaidServiceTotal = computed(() => {
  return currentFolioUnpaidServices.value.reduce((sum, s) => sum + (Number(s.totalAmount) || 0), 0)
})

const currentFolioUnpaidServiceBillIds = computed(() => [...new Set(
  currentFolioUnpaidServices.value
    .map(service => service.serviceBillId)
    .filter(id => id !== null && id !== undefined && id !== '')
    .map(id => Number(id))
    .filter(Number.isInteger)
)])

const currentFolioDepositTotal = computed(() => {
  return folioDepositTotal(activeFolioTab.value)
})

const openPaymentModal = async () => {
  if (denySaleInvoiceMutation()) return
  if (!selectedBooking.value) {
    uiStore.showToast('Vui lòng chọn Booking hoặc phòng cần thanh toán.', 'warning')
    return
  }

  // Physical room payments must identify a guest. Service-only virtual folios
  // intentionally have no guest, so settle the selected folio without one.
  if (selectedRoomItem.value && !selectedRoomItem.value.isVirtual && !selectedGuestId.value) {
    uiStore.showToast('Không xác định được khách của dòng đang chọn. Vui lòng chọn đúng khách trước khi thanh toán.', 'warning')
    return
  }

  const authorized = await uiStore.requestAuthorization()
  if (!authorized) return

  showPaymentModal.value = true
}

const openPrepaymentModal = () => {
  if (denySaleInvoiceMutation()) return
  // Thanh toán trước/đặt cọc gắn với booking; folio phòng ảo chỉ post bill và thanh toán trực tiếp.
  if (selectedBooking.value?.virtualRoomId) {
    uiStore.showToast('Phòng ảo không dùng thanh toán trước/đặt cọc. Vui lòng post bill rồi thanh toán.', 'warning')
    return
  }
  showPrepaymentModal.value = true
}

const handlePaymentSuccess = async (data) => {
  // Folio vừa thanh toán (popup thanh toán dùng folio đang xem) để in đúng hóa đơn của folio đó.
  const paidFolio = activeFolioTab.value
  const paidSelectionKey = `${selectedBooking.value?.id || ''}|${selectedRoomItem.value?.roomId || ''}`
  showPaymentModal.value = false
  // Dòng 509: báo thành công ngay, không đợi tải lại dữ liệu.
  uiStore.showToast('Đã thực hiện thanh toán thành công!', 'success')
  await refreshCheckoutData()
  selectedServiceIds.value = []
  selectedPaymentIds.value = []
  const paymentIds = (data?.payment_ids || []).map(Number).filter(Number.isInteger)
  // Note 28/11: DisablePrintBillAfterPayment = 1 -> in mẫu hóa đơn folio (như "In Hóa Đơn Folio"), không in mẫu bill phiếu thu.
  if (paymentIds.length && await shouldAutoPrintAfterPayment()) {
    // Người dùng đã chuyển sang dòng khác trong lúc chờ (dòng 509): không tự in để tránh in nhầm hóa đơn.
    if (`${selectedBooking.value?.id || ''}|${selectedRoomItem.value?.roomId || ''}` !== paidSelectionKey) {
      uiStore.showToast('Đã chuyển sang dòng khác nên không tự in hóa đơn. Vui lòng chọn lại phòng vừa thanh toán để in.', 'info')
      return
    }
    activeFolioTab.value = paidFolio
    await openCheckoutInvoice({ showPrice: true })
  }
}

const openDeletePaymentModal = async () => {
  if (denySaleInvoiceMutation()) return
  if (selectedPaymentItems.value.length === 0) {
    uiStore.showToast('Vui lòng chọn bản ghi thanh toán/cọc cần xóa.', 'warning')
    return
  }

  const payment = selectedPaymentItems.value[0]
  if (!payment || !payment.id || String(payment.id).startsWith('P-fallback')) {
    uiStore.showToast('Bản ghi thanh toán không hợp lệ.', 'warning')
    return
  }

  if (selectedPaymentsSpanMultipleSettlements.value) {
    uiStore.showToast('Mỗi lần chỉ được hủy một lần thanh toán hoàn chỉnh.', 'warning')
    return
  }

  const authorized = await uiStore.requestAuthorization()
  if (!authorized) return

  showDeletePaymentModal.value = true
}

const deleteSelectedPayment = async (reason) => {
  if (denySaleInvoiceMutation()) return
  const payment = selectedPaymentItems.value[0]
  if (!payment?.id) return
  isServiceOperationLoading.value = true
  try {
    const res = await deleteBookingPayment(payment.id, { reason })
    showDeletePaymentModal.value = false
    selectedPaymentIds.value = []
    await handleServiceAdded(null, { showToast: false })
    uiStore.showToast('Xóa thanh toán thành công!', 'success')
  } catch (err) {
    uiStore.showToast(err.response?.data?.message || 'Không thể xóa thanh toán.', 'error')
  } finally {
    isServiceOperationLoading.value = false
  }
}

const selectedRoomGuests = computed(() => selectedRoomItem.value?.allGuests || [])
const hasCurrentSelectedRoom = computed(() => {
  const roomId = selectedRoomItem.value?.roomId
  const bookingId = selectedBooking.value?.bookingId
  return Boolean(roomId && bookingId && displayedBookingsList.value.some(booking => (
    booking.bookingId === bookingId
    && booking.roomItems?.some(room => room.roomId === roomId)
  )))
})

const hasQuickTransferTarget = computed(() => {
  if (hasCurrentSelectedRoom.value) return true
  const bookingId = selectedBooking.value?.bookingId
  return Boolean(bookingId && !selectedRoomItem.value && displayedBookingsList.value.some(booking => booking.bookingId === bookingId))
})

const handlePanelGuestChange = () => {
  if (!selectedBooking.value || !selectedRoomItem.value) return

  const guest = selectedRoomGuests.value.find(item => String(item.id) === String(selectedGuestId.value))
  if (guest) {
    selectRoomItemRow(selectedBooking.value, selectedRoomItem.value, guest)
  }
}

const selectPanelGuest = (guest) => {
  selectedGuest.value = guest.name
  selectedGuestId.value = guest.id
  showPanelGuestDropdown.value = false
  handlePanelGuestChange()
}

// Phòng ảo không có booking/Master thao tác được: ẩn dòng BK, chỉ giữ một dòng phòng.
const isVirtualFolioGroup = b => appliedCheckoutFilter.value.register === 'virtual' || Boolean(b?.virtualRoomId)

const selectBookingHeader = (b) => {
  // Folio phòng ảo không có booking nên không có Master: luôn thao tác trên dòng phòng.
  if ((b.requiresFolio || b.virtualRoomId) && b.roomItems?.[0]) {
    selectRoomItemRow(b, b.roomItems[0])
    return
  }
  if (b.configurationRequired) {
    uiStore.showToast('Chỉ tự tạo folio cho phòng có số bắt đầu bằng 0 và cờ nội bộ; cần xác minh cấu hình phòng.', 'warning')
    return
  }

  selectedBooking.value = b
  selectedRoomItem.value = null
  saveCheckoutSessionStorage(b.bookingId || b.id, null, null)
  // Chọn Master luôn checkout toàn bộ phòng đang In-House của booking;
  // không để checkbox phòng cũ làm lệch phạm vi thao tác sang checkout riêng phòng.
  ;(b.roomItems || []).forEach(room => { room.checked = false })
  serviceFilter.value = null
  selectedServiceIds.value = []
  selectedPaymentIds.value = []
  activeFolioTab.value = 'A'
  noteText.value = b.note || ''
  roomNumber.value = ''
  selectedGuest.value = b.name
  selectedGuestId.value = null
  isNoPost.value = isNoPostEnabled(b.rawBooking?.no_post ?? b.no_post)
}

const selectRoomItemRow = async (b, r, specificGuest = null) => {
  if (r.configurationRequired) {
    uiStore.showToast('Chỉ tự tạo folio cho phòng có số bắt đầu bằng 0 và cờ nội bộ; cần xác minh cấu hình phòng.', 'warning')
    return
  }

  if (r.requiresFolio) {
    // Opening a Sale invoice must not initialize a virtual folio as a side effect.
    if (denySaleInvoiceMutation()) return
    const roomNumberKey = String(r.roomNumber || '')
    if (!roomNumberKey || virtualFolioLoadingRoomNumbers.value.has(roomNumberKey)) return

    const loadingRooms = new Set(virtualFolioLoadingRoomNumbers.value)
    loadingRooms.add(roomNumberKey)
    virtualFolioLoadingRoomNumbers.value = loadingRooms

    try {
      const response = await http.post(`/rooms/${encodeURIComponent(roomNumberKey)}/service-folio`)
      const createdFolio = response.data?.data
      await loadCheckoutBookings()

      // Folio phòng ảo không có booking: tìm theo phòng vừa khởi tạo.
      const freshBooking = allBookingsList.value.find(booking => (
        booking.roomItems?.some(room => String(room.roomId) === String(createdFolio?.booking_room_id))
      ))
      const freshRoom = freshBooking?.roomItems?.find(room => (
        String(room.roomId) === String(createdFolio?.booking_room_id)
      ))

      if (!freshBooking || !freshRoom) {
        uiStore.showToast('Folio đã sẵn sàng nhưng chưa tải được dữ liệu; hãy làm mới danh sách phòng ảo.', 'warning')
        return
      }

      return selectRoomItemRow(freshBooking, freshRoom, specificGuest)
    } catch (error) {
      uiStore.showToast(error.response?.data?.message || 'Không thể khởi tạo folio dịch vụ cho phòng ảo.', 'error')
      return
    } finally {
      const updatedRooms = new Set(virtualFolioLoadingRoomNumbers.value)
      updatedRooms.delete(roomNumberKey)
      virtualFolioLoadingRoomNumbers.value = updatedRooms
    }
  }

  selectedBooking.value = b
  selectedRoomItem.value = r
  serviceFilter.value = null
  selectedServiceIds.value = []
  selectedPaymentIds.value = []
  activeFolioTab.value = 'A'
  noteText.value = b.note || ''
  roomNumber.value = r.roomNumber
  const guests = Array.isArray(r.allGuests) ? r.allGuests : []
  const guest = specificGuest || guests.find(item => item?.isPrimary) || guests[0] || null
  saveCheckoutSessionStorage(b.bookingId || b.id, r.roomId || r.id, guest?.id || null)
  selectedGuest.value = guest?.name || r.guestName
  selectedGuestId.value = guest?.id || null
  isNoPost.value = selectedBookingNoPost.value || isNoPostEnabled(r.rawRoom?.no_post ?? r.no_post)
}

const handleNoPostChange = async (event) => {
  if (denySaleInvoiceMutation()) {
    event.target.checked = isNoPost.value
    return
  }
  if (!selectedBooking.value || noPostSaving.value) return

  const noPost = event.target.checked
  noPostSaving.value = true

  try {
    if (selectedRoomItem.value) {
      await updateBookingRoomNoPost(selectedRoomItem.value.roomId, noPost)
      selectedRoomItem.value.rawRoom.no_post = noPost
      selectedRoomItem.value.no_post = noPost
    } else {
      await updateBookingNoPost(selectedBooking.value.bookingId, noPost)
      selectedBooking.value.rawBooking.no_post = noPost
    }

    isNoPost.value = noPost
    uiStore.showToast(noPost ? 'Đã bật No Post.' : 'Đã tắt No Post.', 'success')
  } catch (error) {
    const currentNoPost = selectedRoomItem.value
      ? selectedBookingNoPost.value || isNoPostEnabled(selectedRoomItem.value.rawRoom?.no_post ?? selectedRoomItem.value.no_post)
      : isNoPostEnabled(selectedBooking.value.rawBooking?.no_post ?? selectedBooking.value.no_post)
    isNoPost.value = currentNoPost
    uiStore.showToast(error.response?.data?.message || 'Không thể cập nhật No Post.', 'error')
  } finally {
    noPostSaving.value = false
  }
}

const filteredSearchBookings = computed(() => {
  const q = String(searchQuery.value || '').trim().toLowerCase()
  const source = allBookingsList.value
  if (!q) return source
  return source.filter(b => {
    const matchCode = b.code && b.code.toLowerCase().includes(q)
    const matchName = b.name && b.name.toLowerCase().includes(q)
    const matchRoom = b.roomItems.some(r => {
      const matchNo = r.roomNumber && r.roomNumber.toLowerCase().includes(q)
      const matchGuests = r.allGuests && r.allGuests.some(g => String(g?.name || g || '').toLowerCase().includes(q))
      return matchNo || matchGuests
    })
    return matchCode || matchName || matchRoom
  })
})

const selectBookingFromSearch = (b, r = null, specificGuest = null) => {
  // Đổ dữ liệu booking được chọn vào Bảng 1 (Top-Left Table)
  displayedBookingsList.value = [b]

  if (r) {
    selectRoomItemRow(b, r, specificGuest)
  } else {
    selectBookingHeader(b)
  }
  // The selected booking remains in the detail table while the search box is
  // reset for the next lookup. The search watcher must not clear the detail.
  searchQuery.value = ''
  showSearchDropdown.value = false
}

// Viewing the registration is navigation only, so it stays allowed in the read-only Sale invoice.
const openRegistrationFromCheckout = () => {
  if (!selectedBooking.value?.code) {
    uiStore.showToast('Vui lòng chọn đăng ký trước.', 'warning')
    return
  }
  const isSaleContext = String(route.path || '').startsWith('/reservation')
    || String(route.query.module || '').toLowerCase() === 'sale'
  router.push({
    path: isSaleContext ? '/reservation' : frontdeskModulePath(route.path),
    query: { tab: 'create-res', bookingCode: selectedBooking.value.code }
  })
}

const matchesRouteBookingKey = (candidate, bookingKey) => {
  if (!candidate || !bookingKey) return false
  const cleanNum = (/^[A-Za-z]+(\d+)$/.exec(bookingKey)?.[1]) || (/^\d+$/.test(bookingKey) ? bookingKey : '')
  return String(candidate.code) === bookingKey
    || String(candidate.booking_code) === bookingKey
    || String(candidate.bookingId) === bookingKey
    || String(candidate.id) === bookingKey
    || `GAL${candidate.id}` === bookingKey
    || `B${candidate.id}` === bookingKey
    || (cleanNum !== '' && String(candidate.rawBooking?.id ?? candidate.id) === cleanNum)
}

const findCheckoutRoomInBooking = (booking, roomId) => {
  if (!booking || !roomId) return null
  return (booking.roomItems || []).find(item => (
    String(item.roomId) === roomId
    || String(item.id) === roomId
    || String(item.id) === `R${roomId}`
    || String(item.roomNumber) === roomId
    || String(item.rawRoom?.id) === roomId
    || String(item.rawRoom?.booking_room_id) === roomId
  )) || null
}

const syncCheckoutFilterFromRoute = () => {
  const queryRegister = String(route.query.register || '').trim()
  const routeBookingKey = String(route.query.bookingCode || route.query.booking_code || route.query.booking_id || route.query.edit_id || '').trim()
  let changed = false
  if (['old', 'current', 'virtual'].includes(queryRegister) && appliedCheckoutFilter.value.register !== queryRegister) {
    registerFilter.value = queryRegister
    appliedCheckoutFilter.value.register = queryRegister
    changed = true
  } else if (routeBookingKey && appliedCheckoutFilter.value.register === 'virtual') {
    registerFilter.value = 'current'
    appliedCheckoutFilter.value.register = 'current'
    changed = true
  }
  if (routeBookingKey && appliedCheckoutFilter.value.departureEnabled) {
    appliedCheckoutFilter.value.departureEnabled = false
    filterDepartureChecked.value = false
    changed = true
  }
  return changed
}

const selectCheckoutBookingFromRoute = async () => {
  const bookingKey = String(route.query.bookingCode || route.query.booking_code || route.query.booking_id || route.query.edit_id || '').trim()
  if (!bookingKey) return
  const roomId = String(route.query.roomId || route.query.room_id || route.query.booking_room_id || '').trim()
  let booking = allBookingsList.value.find(item => matchesRouteBookingKey(item, bookingKey))
  let room = findCheckoutRoomInBooking(booking, roomId)

  if (!booking || (roomId && !room)) {
    try {
      const res = await fetchBookings({ search: bookingKey, status: '0,1,2,3,4', with_billing: true, stay_only: true })
      const list = res.data?.data || res.data || []
      const rawTarget = list.find(b => matchesRouteBookingKey(b, bookingKey)) || list[0]

      if (rawTarget) {
        const rawTargetRoom = roomId
          ? (rawTarget.booking_rooms || []).find(r => (
              String(r.id) === roomId || String(r.booking_room_id) === roomId || String(r.room_number) === roomId
            ))
          : null
        const isTargetCheckedOut = isCheckedOutRecord(rawTarget)
          || [2, 3, 4].includes(Number(rawTarget.status))
          || Number(rawTargetRoom?.status) === 2
        const targetRegister = isTargetCheckedOut ? 'old' : 'current'
        if (appliedCheckoutFilter.value.register !== targetRegister) {
          registerFilter.value = targetRegister
          appliedCheckoutFilter.value.register = targetRegister
          await loadCheckoutBookings()
          booking = allBookingsList.value.find(item => matchesRouteBookingKey(item, bookingKey))
          room = findCheckoutRoomInBooking(booking, roomId)
        }
      }
    } catch (err) {
      console.error('Lỗi khi tra cứu booking theo route query:', err)
    }
  }

  if (booking) {
    selectBookingFromSearch(booking, room)
  }
}

const restoreCheckoutBookingFromSession = async () => {
  const savedSelection = loadCheckoutSelection(sessionStorage, checkoutSelectionContext())
  if (!savedSelection) return
  const { bookingId: savedBookingId, roomId: savedRoomId, guestId: savedGuestId } = savedSelection
  let booking = allBookingsList.value.find(item => (
    String(item.bookingId) === savedBookingId || String(item.id) === savedBookingId || String(item.code) === savedBookingId || String(item.id) === `B${savedBookingId}`
  ))

  if (!booking) {
    try {
      const res = await fetchBookings({ search: savedBookingId, status: '0,1,2,3,4', with_billing: true, stay_only: true })
      const list = res.data?.data || res.data || []
      const rawTarget = list.find(b => (
        String(b.booking_code) === savedBookingId ||
        String(b.id) === savedBookingId ||
        `GAL${b.id}` === savedBookingId ||
        `B${b.id}` === savedBookingId
      )) || list[0]

      if (rawTarget) {
        const isTargetCheckedOut = isCheckedOutRecord(rawTarget) || [2, 3, 4].includes(Number(rawTarget.status))
        if (isTargetCheckedOut && appliedCheckoutFilter.value.register !== 'old') {
          registerFilter.value = 'old'
          appliedCheckoutFilter.value.register = 'old'
          await loadCheckoutBookings()
          booking = allBookingsList.value.find(item => (
            String(item.code) === savedBookingId || String(item.bookingId) === savedBookingId || String(item.id) === savedBookingId || String(item.id) === `B${savedBookingId}`
          ))
        }
      }
    } catch (err) {
      console.error('Lỗi khi khôi phục booking checkout từ session:', err)
    }
  }

  if (booking) {
    const room = savedRoomId
      ? booking.roomItems.find(item => (
          String(item.roomId) === savedRoomId || 
          String(item.id) === savedRoomId || 
          String(item.id) === `R${savedRoomId}` || 
          String(item.roomNumber) === savedRoomId ||
          String(item.rawRoom?.id) === savedRoomId ||
          String(item.rawRoom?.booking_room_id) === savedRoomId
        ))
      : null
    const guest = (room && savedGuestId)
      ? (room.allGuests || []).find(g => String(g?.id) === String(savedGuestId))
      : null
    selectBookingFromSearch(booking, room, guest)
  } else {
    clearCheckoutSessionStorage()
  }
}

const restoreCheckoutRegisterScopeFromSession = () => {
  const routeBookingKey = String(route.query.bookingCode || route.query.booking_code || route.query.booking_id || route.query.edit_id || '').trim()
  if (routeBookingKey) return
  if (String(route.query.register || '').trim()) return
  const savedSelection = loadCheckoutSelection(sessionStorage, checkoutSelectionContext())
  if (!savedSelection || !['old', 'current', 'virtual'].includes(savedSelection.registerScope)) return
  registerFilter.value = savedSelection.registerScope
  appliedCheckoutFilter.value.register = savedSelection.registerScope
}

const handleClickOutside = (e) => {
  if (searchContainerRef.value && !searchContainerRef.value.contains(e.target)) {
    showSearchDropdown.value = false
  }
  if (filterContainerRef.value && !filterContainerRef.value.contains(e.target)) {
    showRegisterFilterDropdown.value = false
  }
}

const handleCheckoutModalEsc = (e) => {
  if (e.key === 'Escape') {
    if (showEarlyChargeModal.value) {
      showEarlyChargeModal.value = false
    } else if (showCheckoutModal.value) {
      showCheckoutModal.value = false
    }
  }
}

onMounted(async () => {
  await loadSystemDate()
  await loadCheckoutInvoiceCapability()
  await loadCheckoutRolePermissions()
  await loadServiceBillAdjustmentPermission()
  syncCheckoutFilterFromRoute()
  restoreCheckoutRegisterScopeFromSession()
  await loadCheckoutBookings()
  const routeBookingKey = String(route.query.bookingCode || route.query.booking_code || route.query.booking_id || route.query.edit_id || '').trim()
  if (routeBookingKey) {
    await selectCheckoutBookingFromRoute()
  } else {
    await restoreCheckoutBookingFromSession()
  }
  document.addEventListener('click', handleClickOutside)
  window.addEventListener('hotel-config-updated', onCheckoutRoleConfigUpdated)
  window.addEventListener('keydown', handleCheckoutModalEsc)
})

// Dòng 502: bản Hóa đơn nằm trong sơ đồ phòng được KeepAlive giữ ẩn khi chuyển màn hình/module;
// lúc ẩn không tải theo route của màn hình khác, khi hiện lại mới đồng bộ theo route hiện tại.
let checkoutPageActive = true
let checkoutRouteChangedWhileHidden = false
const applyCheckoutRoute = async () => {
  syncCheckoutFilterFromRoute()
  await loadCheckoutBookings()
  await selectCheckoutBookingFromRoute()
}
// Sửa đăng ký/phòng ở màn khác (vd đổi ngày đi phòng ở màn Đăng ký) thì Hóa đơn tải lại để Thông tin đăng ký
// (ngày đến ~ ngày đi, trạng thái) không giữ dữ liệu cũ. Màn đang ẩn thì đánh dấu và tải lại khi hiện lại.
let checkoutDataStale = false
let externalRefreshTimer = null
// Task 608: chỉ hiện vòng quay khi máy/màn khác vừa lưu đúng đăng ký đang mở; đăng ký khác thì cập nhật ngầm.
let externalRefreshTouchesOpenBooking = false
const isOpenCheckoutBooking = bookingId => Boolean(bookingId)
  && String(bookingId) === String(selectedBooking.value?.bookingId ?? '')
const handleExternalBookingUpdate = (payload) => {
  if (!payload || typeof payload !== 'object') return
  // Tin do chính màn Hóa đơn của tab này phát thì bỏ qua; tin từ Hóa đơn ở tab khác vẫn phải tải lại.
  if (payload.source === 'checkout' && !isFromOtherTab(payload)) return
  if (!['booking-updated', 'rooms-updated', undefined].includes(payload.type)) return
  if (!checkoutPageActive) {
    checkoutDataStale = true
    return
  }
  // Một lần lưu phát nhiều tin: chỉ cần một tin thuộc đăng ký đang mở là hiện vòng quay.
  if (isOpenCheckoutBooking(payload.bookingId)) externalRefreshTouchesOpenBooking = true
  clearTimeout(externalRefreshTimer)
  externalRefreshTimer = setTimeout(() => {
    const silent = !externalRefreshTouchesOpenBooking
    externalRefreshTouchesOpenBooking = false
    refreshCheckoutData({ notifyOthers: false, silent })
  }, 300)
}
const onWindowBookingUpdated = event => handleExternalBookingUpdate(event?.detail || {})
const onRoomUpdatesBroadcast = event => handleExternalBookingUpdate(
  event?.data === 'rooms-updated' ? { type: 'rooms-updated' } : event?.data
)
// Task 570: kênh pms-channel dùng chung nhiều màn; phải gỡ đúng hàm của màn này, nếu không sẽ gỡ luôn listener của màn khác.
const onEchoCheckoutChanged = event => handleExternalBookingUpdate({ type: 'rooms-updated', bookingId: event?.reservationId })
let checkoutUpdatesChannel = null
onMounted(() => {
  window.addEventListener('booking-updated', onWindowBookingUpdated)
  // Tin realtime từ máy khác (Laravel Echo)
  if (echo) {
    echo.channel('pms-channel')
      .listen('.room.status.updated', onEchoCheckoutChanged)
      .listen('.reservation.updated', onEchoCheckoutChanged)
  }
  if (typeof BroadcastChannel !== 'undefined') {
    checkoutUpdatesChannel = new BroadcastChannel('pms-room-updates')
    checkoutUpdatesChannel.addEventListener('message', onRoomUpdatesBroadcast)
  }
})
onUnmounted(() => {
  clearTimeout(externalRefreshTimer)
  window.removeEventListener('booking-updated', onWindowBookingUpdated)
  checkoutUpdatesChannel?.close()
})

onDeactivated(() => { checkoutPageActive = false })
onActivated(() => {
  if (checkoutPageActive) return
  checkoutPageActive = true
  if (checkoutRouteChangedWhileHidden) {
    checkoutRouteChangedWhileHidden = false
    checkoutDataStale = false
    applyCheckoutRoute()
  } else if (checkoutDataStale) {
    checkoutDataStale = false
    refreshCheckoutData({ notifyOthers: false, silent: true })
  }
})

watch(() => [route.query.bookingCode, route.query.booking_code, route.query.booking_id, route.query.roomId, route.query.room_id, route.query.booking_room_id, route.query.register], async () => {
  if (!checkoutPageActive) {
    checkoutRouteChangedWhileHidden = true
    return
  }
  await applyCheckoutRoute()
})

watch(() => [authStore.activeBranch?.id, authStore.roles], () => {
  loadCheckoutInvoiceCapability()
  canAdjustRoomRate.value = false
  loadCheckoutRolePermissions()
  canModifyRateBillService.value = false
  loadServiceBillAdjustmentPermission()
})

watch(searchQuery, (newVal) => {
  const q = String(newVal || '').trim()
  if (!q) {
    // Clearing the input only clears the query/dropdown. Keep the selected
    // booking and its room/guest context visible until another row is chosen.
    showSearchDropdown.value = false
  }
})

const clearSearch = () => {
  searchQuery.value = ''
  showSearchDropdown.value = false
}

onUnmounted(() => {
  clearTimeout(printMenuCloseTimer)
  document.removeEventListener('click', handleClickOutside)
  window.removeEventListener('hotel-config-updated', onCheckoutRoleConfigUpdated)
  window.removeEventListener('keydown', handleCheckoutModalEsc)
    // Hủy lắng nghe sự kiện realtime qua Laravel Echo
  if (echo) {
    echo.channel('pms-channel').stopListening('.room.status.updated', onEchoCheckoutChanged)
    echo.channel('pms-channel').stopListening('.reservation.updated', onEchoCheckoutChanged)
  }
})
</script>

<template>
  <div class="checkout-shell flex h-full flex-1 min-h-0 bg-[#f1f5f9] text-xs text-slate-700 select-none overflow-hidden font-sans relative">
    <LoadingOverlay :show="isLoading || isServiceOperationLoading" />

    <!-- LEFTSIDE TOOLBAR (Cột nút chức năng dọc bên trái - Hỗ trợ Thu gọn/Mở rộng) -->
    <aside v-if="!isSaleInvoiceReadOnly"
      :class="[
        isSidebarCollapsed ? 'w-12' : 'w-[170px]',
        'checkout-actions order-last border-l border-white/20 flex flex-col justify-between py-2 px-2 transition-all duration-200 shrink-0 shadow-sm relative text-white overflow-x-hidden overflow-y-auto'
      ]"
      style="background: var(--pms-custom-theme, #006bdb)"
    >
      <!-- Collapse / Expand Toggle Button -->
      <button 
        @click="toggleSidebar"
        class="absolute -left-3 top-2 border border-white/30 rounded-full p-0.5 shadow hover:brightness-90 z-30 text-white"
        style="background: var(--pms-custom-theme, #006bdb)"
        :title="isSidebarCollapsed ? 'Mở rộng menu' : 'Thu gọn menu'"
      >
        <ChevronRight v-if="isSidebarCollapsed" class="w-3.5 h-3.5" />
        <ChevronLeft v-else class="w-3.5 h-3.5" />
      </button>

      <div class="flex-1 overflow-y-auto overflow-x-hidden pt-3 checkout-action-menu flex flex-col gap-0">

        <!-- NHÓM: Dịch Vụ & Phí -->
        <div class="pb-2 mb-1 border-b border-[#334155]">
          <div v-if="!isSidebarCollapsed" class="px-2 py-1 text-xs font-semibold uppercase tracking-wide text-white/80 whitespace-nowrap">Dịch Vụ & Phí</div>

          <!-- Thêm dịch vụ (tạo bill dịch vụ): cùng điều kiện quyền với API post-fo-service-bill (fo.service.add/edit + fo.bill.create) -->
          <button 
            data-testid="checkout-add-service-btn"
            @click="openAddServiceModal"
            :disabled="isSelectedPostBlocked || !invoiceCan('service_add')"
            class="w-full flex items-center gap-1.5 px-2 py-[5px] rounded text-[#cbd5e1] hover:bg-[#334155] hover:text-white transition-colors text-xs disabled:cursor-not-allowed disabled:opacity-40"
            :title="invoiceLockTitle('service_add', isSidebarCollapsed ? (isSelectedPostBlocked ? noPostBlockMessage : 'Thêm dịch vụ') : (isSelectedPostBlocked ? noPostBlockMessage : ''))"
          >
            <Plus class="w-3.5 h-3.5 text-white shrink-0" />
            <span v-if="!isSidebarCollapsed" class="truncate">Thêm Dịch Vụ</span>
          </button>

          <!-- Thêm dịch vụ BP -->
          <button 
            data-testid="checkout-add-hk-service-btn"
            @click="openAddHousekeepingService"
            :disabled="!selectedRoomItem || isSelectedPostBlocked || !invoiceCan('hk_service')"
            class="w-full flex items-center gap-1.5 px-2 py-[5px] rounded transition-colors text-xs"
            :class="[selectedRoomItem && !isSelectedPostBlocked && invoiceCan('hk_service') ? 'text-[#cbd5e1] hover:bg-[#334155] hover:text-white cursor-pointer' : 'opacity-40 cursor-not-allowed text-[#64748b]']"
            :title="invoiceLockTitle('hk_service', isSidebarCollapsed ? (isSelectedPostBlocked ? noPostBlockMessage : 'Thêm dịch vụ BP') : (isSelectedPostBlocked ? noPostBlockMessage : ''))"
          >
            <PlusSquare class="w-3.5 h-3.5 text-white shrink-0" />
            <span v-if="!isSidebarCollapsed" class="truncate">Thêm DV Buồng Phòng</span>
          </button>

          <!-- Tách dịch vụ -->
          <button 
            data-testid="checkout-split-btn"
            @click="openSplitAction"
            :disabled="!(canSplitSelectedServices || canSplitSelectedDeposit) || !invoiceCan('split')"
            class="w-full flex items-center gap-1.5 px-2 py-[5px] rounded text-xs transition-colors"
            :class="(canSplitSelectedServices || canSplitSelectedDeposit) && invoiceCan('split') ? 'text-[#cbd5e1] hover:bg-[#334155] hover:text-white cursor-pointer' : 'opacity-40 cursor-not-allowed text-[#64748b]'"
            :title="invoiceLockTitle('split', isSidebarCollapsed ? (hasSelectedDeposit ? 'Tách cọc' : 'Tách dịch vụ') : '')"
          >
            <Scissors class="w-3.5 h-3.5 text-white shrink-0" />
            <span v-if="!isSidebarCollapsed" class="truncate">{{ hasSelectedDeposit ? 'Tách Cọc' : 'Tách Dịch Vụ' }}</span>
          </button>

          <!-- Chuyển dịch vụ / cọc -->
          <button
            data-testid="checkout-transfer-btn"
            @click="hasSelectedDeposit ? openTransferPaymentModal() : openTransferServiceModal()"
            :disabled="(hasSelectedDeposit ? !canTransferSelectedDeposit : !canTransferSelectedServices) || !invoiceCan('transfer')"
            class="w-full flex items-center gap-1.5 px-2 py-[5px] rounded text-xs transition-colors"
            :class="(hasSelectedDeposit ? canTransferSelectedDeposit : canTransferSelectedServices) && invoiceCan('transfer') ? 'text-[#cbd5e1] hover:bg-[#334155] hover:text-white cursor-pointer' : 'opacity-40 cursor-not-allowed text-[#64748b]'"
            :title="invoiceLockTitle('transfer', isSidebarCollapsed ? (hasSelectedDeposit ? 'Chuyển cọc' : 'Chuyển dịch vụ') : '')"
          >
            <ArrowRightLeft class="w-3.5 h-3.5 text-white shrink-0" />
            <span v-if="!isSidebarCollapsed" class="truncate">{{ hasSelectedDeposit ? 'Chuyển Cọc' : 'Chuyển Dịch Vụ' }}</span>
          </button>

          <!-- Tập hợp DV -->
          <button 
            data-testid="checkout-merge-btn"
            @click="openQuickTransferBillModal"
            :disabled="!hasQuickTransferTarget || isServiceOperationLoading || !invoiceCan('merge')"
            class="w-full flex items-center gap-1.5 px-2 py-[5px] rounded text-xs transition-colors"
            :class="hasQuickTransferTarget && !isServiceOperationLoading && invoiceCan('merge') ? 'text-[#cbd5e1] hover:bg-[#334155] hover:text-white cursor-pointer' : 'text-[#64748b] opacity-50 cursor-not-allowed'"
            :title="invoiceLockTitle('merge', isSidebarCollapsed ? 'Tập hợp DV' : '')"
          >
            <Layers class="w-3.5 h-3.5 text-white shrink-0" />
            <span v-if="!isSidebarCollapsed" class="truncate">Tập Hợp Dịch Vụ</span>
          </button>

          <!-- Xóa dịch vụ -->
          <button 
            data-testid="checkout-delete-service-btn"
            @click="openCancelServiceModal"
            :disabled="!canOpenCancelServiceModal || isServiceOperationLoading || !invoiceCan('service_del')"
            class="w-full flex items-center gap-1.5 px-2 py-[5px] rounded text-xs transition-colors"
            :class="canOpenCancelServiceModal && !isServiceOperationLoading && invoiceCan('service_del') ? 'text-[#cbd5e1] hover:bg-[#334155] hover:text-white cursor-pointer' : 'text-[#64748b] cursor-not-allowed opacity-60'"
            :title="invoiceLockTitle('service_del', isSidebarCollapsed ? 'Xóa dịch vụ' : '')"
          >
            <Trash2 class="w-3.5 h-3.5 text-white shrink-0" />
            <span v-if="!isSidebarCollapsed" class="truncate">Xóa Dịch Vụ</span>
          </button>
        </div>

        <!-- NHÓM: Thanh Toán & Cọc -->
        <div class="pb-2 mb-1 border-b border-[#334155]">
          <div v-if="!isSidebarCollapsed" class="px-2 py-1 text-xs font-semibold uppercase tracking-wide text-white/80 whitespace-nowrap">Thanh Toán & Cọc</div>

          <!-- Thêm đặt cọc -->
          <button 
            data-testid="checkout-prepay-btn"
            @click="openPrepaymentModal"
            :disabled="!invoiceCan('prepay')"
            class="w-full flex items-center gap-1.5 px-2 py-[5px] rounded text-[#cbd5e1] hover:bg-[#334155] hover:text-white transition-colors text-xs cursor-pointer disabled:cursor-not-allowed disabled:opacity-40"
            :title="invoiceLockTitle('prepay', isSidebarCollapsed ? 'Thanh toán trước' : '')"
          >
            <CreditCard class="w-3.5 h-3.5 text-white shrink-0" />
            <span v-if="!isSidebarCollapsed" class="truncate">Thanh Toán Trước</span>
          </button>

          <!-- Thanh toán (tạo hóa đơn): cần quyền thanh toán + tạo hóa đơn, cùng điều kiện với API settle-payment -->
          <button 
            data-testid="checkout-pay-btn"
            @click="openPaymentModal"
            :disabled="!invoiceCan('pay')"
            class="w-full flex items-center gap-1.5 px-2 py-[5px] rounded text-[#cbd5e1] hover:bg-[#334155] hover:text-white transition-colors text-xs cursor-pointer disabled:cursor-not-allowed disabled:opacity-40"
            :title="invoiceLockTitle('pay', isSidebarCollapsed ? 'Thanh toán' : '')"
          >
            <CreditCard class="w-3.5 h-3.5 text-white shrink-0" />
            <span v-if="!isSidebarCollapsed" class="truncate">Thanh Toán</span>
          </button>

          <!-- Xóa thanh toán -->
          <button 
            data-testid="checkout-delete-payment-btn"
            @click="openDeletePaymentModal"
            :disabled="selectedPaymentItems.length === 0 || isServiceOperationLoading || !invoiceCan('pay_delete')"
            class="w-full flex items-center gap-1.5 px-2 py-[5px] rounded text-xs transition-colors"
            :class="selectedPaymentItems.length > 0 && !isServiceOperationLoading && invoiceCan('pay_delete') ? 'text-[#cbd5e1] hover:bg-[#334155] hover:text-white cursor-pointer' : 'text-[#64748b] cursor-not-allowed opacity-60'"
            :title="invoiceLockTitle('pay_delete', isSidebarCollapsed ? 'Xóa thanh toán' : '')"
          >
            <RotateCcw class="w-3.5 h-3.5 text-white shrink-0" />
            <span v-if="!isSidebarCollapsed" class="truncate">Xóa Thanh Toán</span>
          </button>
        </div>

        <!-- NHÓM: In & Hóa Đơn VAT -->
        <div class="pb-2 mb-1 border-b border-[#334155]">
          <div v-if="!isSidebarCollapsed" class="px-2 py-1 text-xs font-semibold uppercase tracking-wide text-white/80 whitespace-nowrap">In & Hóa Đơn VAT</div>

          <!-- In hóa đơn: gộp thành một mục, rê chuột (hoặc bấm) hiện các lựa chọn in.
               In Hóa Đơn Folio = in có hiện giá; In tổng chỉ có khi đứng ở dòng Master;
               In Bill = biên nhận thu tiền (dòng 350). -->
          <button
            type="button"
            data-testid="print-invoice-menu-btn"
            :disabled="!invoiceCan('print')"
            @mouseenter="invoiceCan('print') && openPrintMenu($event)"
            @mouseleave="closePrintMenuSoon"
            @click="invoiceCan('print') && openPrintMenu($event)"
            :class="['w-full flex items-center gap-1.5 px-2 py-[5px] rounded transition-colors text-xs', !invoiceCan('print') ? 'opacity-40 cursor-not-allowed text-[#64748b]' : printMenu.open ? 'bg-[#334155] text-white' : 'text-[#cbd5e1] hover:bg-[#334155] hover:text-white']"
            :title="invoiceLockTitle('print', isSidebarCollapsed ? 'In hóa đơn' : '')"
          >
            <Printer class="w-3.5 h-3.5 text-white shrink-0" />
            <span v-if="!isSidebarCollapsed" class="truncate flex-1 text-left">In hóa đơn</span>
            <ChevronLeft v-if="!isSidebarCollapsed" class="w-3.5 h-3.5 shrink-0" />
          </button>
          <Teleport to="body">
            <div
              v-if="printMenu.open"
              data-testid="print-invoice-menu"
              class="fixed z-[60] min-w-[190px] rounded-md border border-gray-200 bg-white py-1 shadow-xl"
              :style="{ top: `${printMenu.top}px`, right: `${printMenu.right}px` }"
              @mouseenter="keepPrintMenuOpen"
              @mouseleave="closePrintMenuSoon"
            >
              <button
                v-for="option in printMenuOptions"
                :key="option.key"
                type="button"
                :data-testid="option.testId"
                @click="runPrintMenuOption(option)"
                class="flex w-full items-center gap-2 px-3 py-1.5 text-left text-xs text-[#000000D9] transition-colors hover:bg-sky-50 hover:text-sky-700"
              >
                <Printer class="w-3.5 h-3.5 shrink-0 text-slate-500" />
                <span>{{ option.label }}</span>
              </button>
            </div>
          </Teleport>

          <!-- In VAT -->
          <button 
            data-testid="checkout-vat-print-btn"
            :disabled="!invoiceCan('vat_print')"
            class="w-full flex items-center gap-1.5 px-2 py-[5px] rounded text-[#cbd5e1] hover:bg-[#334155] hover:text-white transition-colors text-xs disabled:cursor-not-allowed disabled:opacity-40"
            :title="invoiceLockTitle('vat_print', isSidebarCollapsed ? 'In VAT' : '')"
          >
            <FileText class="w-3.5 h-3.5 text-white shrink-0" />
            <span v-if="!isSidebarCollapsed" class="truncate">In VAT</span>
          </button>

          <!-- Hủy VAT -->
          <button 
            data-testid="checkout-vat-cancel-btn"
            :disabled="!invoiceCan('vat_cancel')"
            class="w-full flex items-center gap-1.5 px-2 py-[5px] rounded text-[#f87171] hover:bg-[#334155] transition-colors text-xs disabled:cursor-not-allowed disabled:opacity-40"
            :title="invoiceLockTitle('vat_cancel', isSidebarCollapsed ? 'Hủy VAT' : '')"
          >
            <FileX class="w-3.5 h-3.5 text-[#f87171] shrink-0" />
            <span v-if="!isSidebarCollapsed" class="truncate">Hủy VAT</span>
          </button>
        </div>

        <!-- NHÓM: Tiện ích -->
        <div class="pb-1">
          <button v-if="!selectedRoomItem && canAdjustRoomRate" @click="openAdjustRoomRateModal" :disabled="!selectedBooking || selectedBookingNoPost"
            class="w-full flex items-center gap-1.5 px-2 py-[5px] rounded text-xs transition-colors"
            :class="selectedBooking && !selectedBookingNoPost ? 'text-[#cbd5e1] hover:bg-[#334155] hover:text-white' : 'opacity-40 cursor-not-allowed text-[#64748b]'"
            :title="isSidebarCollapsed ? (selectedBookingNoPost ? 'Booking đang bật No Post' : 'Điều chỉnh tiền phòng') : ''">
            <RefreshCw class="w-3.5 h-3.5 text-white shrink-0" />
            <span v-if="!isSidebarCollapsed" class="truncate">Điều Chỉnh Tiền Phòng</span>
          </button>

          <!-- Lọc -->
          <button 
            @click="showFilterServiceModal = true"
            class="w-full flex items-center gap-1.5 px-2 py-[5px] rounded text-[#cbd5e1] hover:bg-[#334155] hover:text-white transition-colors text-xs"
            :title="isSidebarCollapsed ? 'Lọc' : ''"
          >
            <Filter class="w-3.5 h-3.5 text-white shrink-0" />
            <span v-if="!isSidebarCollapsed" class="truncate">Lọc</span>
          </button>

          <!-- Thanh toán công nợ -->
          <button
            v-if="canOpenDebtSettlement"
            data-testid="checkout-debt-btn"
            @click="openDebtSettlementModal"
            :disabled="!invoiceCan('debt')"
            class="w-full flex items-center gap-1.5 px-2 py-[5px] rounded text-[#cbd5e1] hover:bg-[#334155] hover:text-white transition-colors text-xs disabled:cursor-not-allowed disabled:opacity-40"
            :title="invoiceLockTitle('debt', isSidebarCollapsed ? 'Thanh toán công nợ' : '')"
          >
            <CreditCard class="w-3.5 h-3.5 text-white shrink-0" />
            <span v-if="!isSidebarCollapsed" class="truncate">Thanh toán công nợ</span>
          </button>
        </div>

      </div>

      <!-- Bottom Button: Trả phòng -->
      <div class="pt-2 border-t border-[#475569] shrink-0">
        <button 
          data-testid="checkout-checkout-btn"
          @click="openCheckoutModal"
          :disabled="!selectedBooking || isServiceOperationLoading || !invoiceCan('checkout')"
          class="w-full flex items-center justify-center gap-1.5 px-2 py-2 bg-blue-600 hover:bg-blue-500 text-white rounded font-semibold shadow-sm transition-colors text-xs disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-blue-600"
          :title="invoiceLockTitle('checkout', isSidebarCollapsed ? (isRestoreCheckout ? 'Khôi phục checkout' : 'Trả phòng') : '')"
        >
          <LogOut class="w-3.5 h-3.5 rotate-180 shrink-0" />
          <span v-if="!isSidebarCollapsed" class="truncate">{{ isRestoreCheckout ? 'Khôi phục checkout' : 'Trả phòng' }}</span>
        </button>
      </div>
    </aside>

    <!-- RIGHT MAIN SECTION -->
    <main class="checkout-main flex-1 grid min-w-0 grid-cols-[minmax(340px,420px)_minmax(0,1fr)] grid-rows-[45px_minmax(0,1fr)] gap-0 bg-[#f1f5f9] overflow-hidden">

      <!-- TOP CONTROL BAR (Nằm trên cùng toàn chiều rộng, không thuộc panel nào) -->
      <div class="checkout-header col-span-2 flex items-center justify-between gap-2 px-4 py-1.5 bg-white border-b border-slate-300 text-xs">
        <div class="flex items-center gap-2 flex-1 max-w-xl">
          <!-- Search Input with Popup Dropdown (Khớp 100% Ảnh 1 & 2) -->
          <div ref="searchContainerRef" class="relative flex-1">
            <Search class="w-3.5 h-3.5 absolute left-2 top-1/2 -translate-y-1/2 text-gray-400 z-10" />
            <input 
              v-model="searchQuery" 
              @focus="showSearchDropdown = true"
              @input="showSearchDropdown = true"
              type="text" 
              placeholder="Nh&#7853;p s&#7889; ph&#242;ng, t&#234;n kh&#225;ch, m&#227; Booking..." 
              class="w-full pl-7 pr-7 py-1 bg-white border border-slate-300 rounded text-xs focus:outline-none focus:border-blue-500" 
            />
            <button 
              v-if="searchQuery" 
              @click="clearSearch"
              type="button"
              class="absolute right-2 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600 z-10"
              title="Xóa tìm kiếm"
            >
              <X class="w-3.5 h-3.5" />
            </button>

            <!-- Floating Search Dropdown Popup List (Khớp chính xác Ảnh 1) -->
            <div 
              v-if="showSearchDropdown" 
              class="absolute left-0 top-full mt-1 w-[420px] max-w-[calc(100vw-24px)] bg-white border border-gray-300 rounded-md shadow-2xl z-50 max-h-72 overflow-y-auto divide-y divide-gray-100"
            >
              <div 
                v-for="b in filteredSearchBookings" 
                :key="b.id"
                class="border-b border-gray-100 last:border-b-0 py-0.5 text-xs"
              >
                <!-- Line 1: BKK:  <mã booking>    <tên đoàn / tên booking> -->
                <div v-if="!isVirtualFolioGroup(b)" class="grid min-w-0 cursor-pointer grid-cols-[50px_75px_minmax(0,1fr)] items-center gap-x-3 px-3 py-1.5 bg-slate-50 font-bold transition-colors hover:bg-sky-100/70" @click="selectBookingFromSearch(b)">
                  <span :class="b.isPendingMasterCheckout ? 'w-fit rounded bg-rose-100 px-1 font-bold text-rose-600' : 'font-bold text-gray-900'" :title="b.isPendingMasterCheckout ? 'Master chờ check-out' : ''">BKK:</span>
                  <span class="font-bold text-blue-700">{{ b.code }}</span>
                  <span class="min-w-0 truncate font-semibold text-gray-800" :title="b.name">{{ b.name }}</span>
                </div>
                <!-- Sublines for each room in booking (Khớp chính xác Ảnh 1) -->
                <template v-for="r in b.roomItems" :key="r.id">
                  <template v-if="showAllGuestsInRoom && Array.isArray(r.allGuests) && r.allGuests.length > 1">
                    <div 
                      v-for="(guest, gIdx) in r.allGuests"
                      :key="gIdx"
                      @click.stop="selectBookingFromSearch(b, r, guest)"
                      class="grid min-w-0 cursor-pointer grid-cols-[50px_75px_minmax(0,1fr)] items-center gap-x-3 py-1.5 pl-7 pr-3 text-gray-700 transition-colors hover:bg-sky-50"
                    >
                      <span aria-hidden="true" class="text-right text-slate-300">↳</span>
                      <span class="text-slate-900 font-semibold shrink-0">{{ r.roomNumber }}</span>
                      <span class="min-w-0 truncate text-gray-800 font-normal" :title="guest.name">{{ guest.name }}</span>
                    </div>
                  </template>
                  <template v-else>
                    <div 
                      @click.stop="selectBookingFromSearch(b, r)"
                      :class="[isVirtualFolioGroup(b) ? 'px-3' : 'pl-7 pr-3', 'grid min-w-0 cursor-pointer grid-cols-[50px_75px_minmax(0,1fr)] items-center gap-x-3 py-1.5 text-gray-700 transition-colors hover:bg-sky-50']"
                    >
                      <span aria-hidden="true" class="text-right text-slate-300">{{ isVirtualFolioGroup(b) ? '' : '↳' }}</span>
                      <span class="text-slate-900 font-semibold shrink-0">{{ r.roomNumber }}</span>
                      <span class="min-w-0 truncate text-gray-800 font-normal" :title="r.guestName">{{ r.guestName }}</span>
                    </div>
                  </template>
                </template>
              </div>
              <div v-if="filteredSearchBookings.length === 0" class="p-3 text-center text-gray-400 italic">
                Không tìm thấy dữ liệu đăng ký nào
              </div>
              <div v-if="filteredSearchBookings.some(b => b.isPendingMasterCheckout)" class="sticky bottom-0 flex items-center gap-2 bg-slate-50 px-3 py-1.5 text-[11px] text-slate-500">
                <span class="rounded bg-rose-100 px-1 font-bold text-rose-600">BKK:</span>
                <span>Master chờ check-out (các phòng đã check-out, master chưa check-out)</span>
              </div>
            </div>
          </div>                    <div ref="filterContainerRef" class="checkout-register-filter relative">
            <button type="button" @click.stop="showRegisterFilterDropdown = !showRegisterFilterDropdown" class="checkout-filter-button flex items-center gap-1 px-2 py-1 text-xs font-semibold text-white bg-blue-600 border border-blue-600 rounded">
              <Filter class="w-3.5 h-3.5" />
              <span>{{ appliedCheckoutFilter.register === 'current' ? 'Đăng ký hiện tại' : appliedCheckoutFilter.register === 'virtual' ? 'Phòng ảo' : 'Đăng ký cũ' }}</span>
              <ChevronDown class="w-3 h-3" />
            </button>
            <div v-if="showRegisterFilterDropdown" class="checkout-filter-dropdown" @click.stop>
              <div class="checkout-filter-tabs">
                <button type="button" @click="registerFilter = 'current'" :class="['checkout-filter-tab', registerFilter === 'current' ? 'active' : '']">Đăng ký hiện tại</button>
                <button type="button" @click="registerFilter = 'old'" :class="['checkout-filter-tab', registerFilter === 'old' ? 'active' : '']">Đăng ký cũ</button>
                <button type="button" @click="registerFilter = 'virtual'" :class="['checkout-filter-tab', registerFilter === 'virtual' ? 'active' : '']">Phòng ảo</button>
              </div>
              <div class="checkout-filter-box">
                <div class="checkout-filter-box-title">Phạm vi ngày</div>
                                <select v-model="filterDateScope" @change="handleFilterScopeChange" :disabled="!filterDepartureChecked" class="checkout-filter-scope">
                  <option value="today">Hôm nay</option>
                  <option value="yesterday">Hôm qua</option>
                  <option value="this_week">Tuần này</option>
                  <option value="this_month">Tháng này</option>
                  <option value="custom">Tùy chọn</option>
                </select>
                <div class="checkout-filter-date-row">
                  <label class="checkout-filter-date-label"><input type="checkbox" v-model="filterDepartureChecked" class="rounded border-gray-300 text-blue-600" /> Ngày đi ĐK</label>
                  <div class="checkout-filter-date-inputs flex items-center gap-1">
                    <SingleDatePicker
                      v-model="filterDateFrom"
                      @change="filterDateScope = 'custom'"
                      :disabled="!filterDepartureChecked"
                      :start-date="filterDateFrom || systemDate || authStore.systemDate"
                      placeholder="dd/mm/yyyy"
                      four-digit-year
                      class="w-[110px]"
                    />
                    <button type="button" @click.stop="copyFilterDate('from')" title="Chép ngày sang ô bên phải" class="p-1 text-slate-400 hover:text-sky-600 bg-transparent border-none cursor-pointer">
                      <i class="fa-regular fa-copy text-xs"></i>
                    </button>
                    <SingleDatePicker
                      v-model="filterDateTo"
                      @change="filterDateScope = 'custom'"
                      :disabled="!filterDepartureChecked"
                      :start-date="filterDateTo || filterDateFrom || systemDate || authStore.systemDate"
                      placeholder="dd/mm/yyyy"
                      four-digit-year
                      class="w-[110px]"
                    />
                    <button type="button" @click.stop="copyFilterDate('to')" title="Chép ngày sang ô bên trái" class="p-1 text-slate-400 hover:text-sky-600 bg-transparent border-none cursor-pointer">
                      <i class="fa-regular fa-copy text-xs"></i>
                    </button>
                  </div>
                </div>
              </div>
              <div class="checkout-filter-actions">
                <button type="button" @click="resetCheckoutFilterDraft"><i class="fa-solid fa-circle-xmark"></i> Đóng</button>
                <button type="button" @click="applyCheckoutFilters()"><i class="fa-solid fa-circle-check"></i> Áp dụng</button>
              </div>
            </div>
          </div>
        </div>

        <div class="flex items-center gap-3">
          <!-- Checkbox Xem tất cả khách trong phòng -->
          <label class="flex items-center gap-1.5 cursor-pointer text-gray-700 hover:text-gray-900 whitespace-nowrap text-xs">
            <input type="checkbox" v-model="showAllGuestsInRoom" class="rounded border-gray-300 text-sky-600 focus:ring-sky-500" />
            <span>Xem tất cả khách trong phòng</span>
          </label>          <button @click="openRegistrationFromCheckout" :disabled="!selectedBooking" class="checkout-registration-button inline-flex items-center gap-1 px-2 py-1 text-xs text-blue-600 bg-white border border-blue-500 rounded hover:bg-blue-50 disabled:opacity-40 disabled:cursor-not-allowed">
            <i class="fa-solid fa-address-card text-xs"></i>
            <span>Xem đăng ký</span>
          </button>
        </div>
      </div>

      <!-- TOP SPLIT SECTION (Bảng Đăng ký + Panel Thông tin) -->
      <div class="checkout-left-pane col-start-1 row-start-2 flex min-h-0 flex-col gap-0 border-r border-slate-300">

        <!-- TOP LEFT: Bảng Danh sách Đăng ký (7 cols) -->
        <div class="checkout-bookings-panel flex-1 bg-white rounded-none border-0 border-b border-slate-300 flex flex-col min-h-0 shadow-none">
          <!-- Table Danh sách Phòng / Khách (Khớp chính xác Ảnh 2) -->
          <div class="flex-1 overflow-auto">
            <table class="w-full min-w-0 table-fixed border-collapse text-left text-xs">
              <colgroup>
                <col class="w-[25px]" />
                <col class="w-[72px]" />
                <col />
                <col class="w-[92px]" />
                <col class="w-[92px]" />
              </colgroup>
              <thead class="bg-[#f0f2ea] sticky top-0 border-b border-gray-300 text-[#000000D9] font-semibold">
                <tr>
                  <th class="p-1 w-[25px] text-center align-middle border-r border-slate-200 border"></th>
                  <th class="p-1 text-center align-middle border-r border-slate-200 border">ĐK / Phòng</th>
                  <th class="p-1 text-center align-middle border-r border-slate-200 border">Tên Khách</th>
                  <th class="p-1 text-center align-middle border-r border-slate-200 border">Tổng DV</th>
                  <th class="p-1 text-center align-middle border-r border-slate-200 border">Đã TT</th>
                </tr>
              </thead>
                            <tbody class="divide-y divide-gray-200">
                <template v-for="b in displayedBookingsList" :key="b.id">
                  <tr
                    v-if="!isVirtualFolioGroup(b)"
                    @click="selectBookingHeader(b)"
                    @dragover.prevent="(draggedServiceGroup || draggedPayment) && handleRoomDragOver(b, null)"
                    @dragleave="draggedOverRoom = null"
                    @drop.prevent.stop="(draggedServiceGroup || draggedPayment) ? handleRoomDrop(b, null) : handleServiceDragEnd()"
                    :class="[
                      selectedBooking && selectedBooking.id === b.id && !selectedRoomItem
                        ? 'checkout-selected-row bg-sky-100 border-l-4 border-blue-600 text-[#000000D9]'
                        : (b.isCheckedOut ? 'bg-[#fee2e2] hover:bg-[#fed7d7] border-l-4 border-rose-400 text-[#000000D9]' : 'bg-white hover:bg-slate-100/70 border-l-4 border-transparent text-[#000000D9]'),
                      b.isPendingMasterCheckout ? 'outline outline-2 -outline-offset-2 outline-rose-400' : '',
                      draggedOverRoom === roomDropKey(b, null) ? 'ring-2 ring-inset ring-sky-500 bg-sky-50' : '',
                      'cursor-pointer transition-colors'
                    ]"
                  >
                    <td class="p-1 w-[25px] text-center border-slate-200">
                    <input type="checkbox" v-model="b.checked" :disabled="appliedCheckoutFilter.register === 'virtual' || Boolean(b.rawBooking?.is_service_only)" @change="toggleBookingCheck(b)" @click.stop class="rounded border-gray-300 text-sky-600 disabled:cursor-not-allowed disabled:opacity-40" />
                    </td>
                    <td class="min-w-0 p-1 font-bold text-slate-900 border-slate-200">
                      <div class="flex min-w-0 items-center gap-1 overflow-hidden">
                        <i class="fa-solid fa-layer-group text-xs text-indigo-500"></i>
                        <span class="shrink-0 rounded bg-slate-200 px-1 text-xs font-semibold">{{ b.code }}</span>
                      </div>
                    </td>
                    <td class="min-w-0 p-1 font-bold text-slate-900 border-slate-200">
                      <span class="block w-full min-w-0 truncate" :title="b.rawBooking?.note ? `${b.name} (${b.rawBooking.note})` : b.name">{{ b.name }}</span>
                    </td>
                    <td class="p-1 text-right tabular-nums text-slate-900 border-slate-200">{{ formatSummaryMoney(b.totalService) }}</td>
                    <td class="p-1 text-right tabular-nums text-slate-900 border-slate-200">{{ formatMoney(b.paidAmount) }}</td>
                  </tr>

                  <template v-for="r in b.roomItems" :key="r.id">
                    <template v-if="getGuestsToDisplay(b, r).length > 1">
                      <tr
                        v-for="(guest, gIdx) in getGuestsToDisplay(b, r)"
                        :key="`${r.id}-${guest.id || gIdx}`"
                        @click="selectRoomItemRow(b, r, guest)"
                        @dragover.prevent="handleRoomDragOver(b, r, guest)"
                        @dragleave="draggedOverRoom = null"
                        @drop.prevent="handleRoomDrop(b, r, guest)"
                        :class="[
                          selectedRoomItem && selectedRoomItem.id === r.id && String(selectedGuestId) === String(guest.id)
                            ? 'checkout-selected-row bg-sky-100 border-l-4 border-blue-600 text-[#000000D9]'
                            : (r.isCheckedOut ? 'bg-[#fee2e2] hover:bg-[#fed7d7] border-l-4 border-rose-300 text-[#000000D9]' : 'hover:bg-slate-100/70 border-l-4 border-transparent text-[#000000D9]'),
                          draggedOverRoom === roomDropKey(b, r, guest) ? 'ring-2 ring-inset ring-sky-500 bg-sky-50' : '',
                          'cursor-pointer transition-colors text-slate-900'
                        ]"
                      >
                        <td class="p-1 w-[25px] text-center border-slate-200">
                          <input type="checkbox" v-model="r.checked" :disabled="r.isVirtual" @click.stop @change="onRoomCheckChange(b, r, guest)" class="rounded border-gray-300 text-sky-600 disabled:cursor-not-allowed disabled:opacity-40" />
                        </td>
                        <td :class="[isVirtualFolioGroup(b) ? '' : 'pl-10', 'p-1 text-slate-900 text-center border-slate-200']">{{ r.roomNumber }}</td>
                        <td class="min-w-0 p-1 truncate text-slate-700 border-slate-200" :title="guest.name">{{ guest.name }}</td>
                        <td class="p-1 text-right tabular-nums border-slate-200">{{ formatSummaryMoney(guestRoomServiceAmount(b, r, guest.id)) }}</td>
                        <td class="p-1 text-right tabular-nums border-slate-200">{{ formatMoney(guestRoomPaidAmount(b, r, guest.id)) }}</td>
                      </tr>
                    </template>
                    <template v-else>
                      <tr
                        @click="selectRoomItemRow(b, r)"
                        @dragover.prevent="handleRoomDragOver(b, r)"
                        @dragleave="draggedOverRoom = null"
                        @drop.prevent="handleRoomDrop(b, r)"
                        :class="[
                          selectedRoomItem && selectedRoomItem.id === r.id
                            ? 'checkout-selected-row bg-sky-100 border-l-4 border-blue-600 text-[#000000D9]'
                            : (r.isCheckedOut ? 'bg-[#fee2e2] hover:bg-[#fed7d7] border-l-4 border-rose-300 text-[#000000D9]' : 'hover:bg-slate-100/70 border-l-4 border-transparent text-[#000000D9]'),
                          draggedOverRoom === roomDropKey(b, r) ? 'ring-2 ring-inset ring-sky-500 bg-sky-50' : '',
                          'cursor-pointer transition-colors text-slate-900'
                        ]"
                      >
                        <td class="p-1 w-[25px] text-center border-slate-200">
                          <input type="checkbox" v-model="r.checked" :disabled="r.isVirtual" @click.stop @change="onRoomCheckChange(b, r)" class="rounded border-gray-300 text-sky-600 disabled:cursor-not-allowed disabled:opacity-40" />
                        </td>
                        <td :class="[isVirtualFolioGroup(b) ? '' : 'pl-10', 'p-1 text-slate-900 text-center border-slate-200']">{{ r.roomNumber }}</td>
                        <td class="min-w-0 p-1 truncate text-slate-700 border-slate-200" :title="r.guestName">{{ r.guestName }}</td>
                        <td class="p-1 text-right tabular-nums border-slate-200">{{ formatSummaryMoney(guestRoomServiceAmount(b, r, r.primaryGuestId)) }}</td>
                        <td class="p-1 text-right tabular-nums border-slate-200">{{ formatMoney(guestRoomPaidAmount(b, r, r.primaryGuestId)) }}</td>
                      </tr>
                    </template>
                  </template>
                </template>
              </tbody>
            </table>
          </div>
        </div>

        <!-- BOOKING INFORMATION + FOLIO (reference layout) -->
        <div class="checkout-info-panel bg-white rounded-none border-0 flex flex-col shrink-0 shadow-none overflow-hidden">
          <div class="checkout-info-heading flex items-center justify-between border-b border-slate-300 px-2 py-1">
            <span class="checkout-info-title"><i class="fa-solid fa-bed"></i> Thông Tin Đăng Ký</span>
            <label class="flex items-center gap-1 text-xs font-semibold text-red-600">
              <input type="checkbox" v-model="isNoPost" :disabled="isSaleInvoiceReadOnly || !selectedBooking || noPostSaving || (selectedRoomItem && selectedBookingNoPost)" @change="handleNoPostChange" class="rounded border-gray-300 text-sky-600" />
              No post
            </label>
          </div>
          <div class="grid grid-cols-2 gap-x-3 gap-y-1.5 px-2.5 py-1.5 text-xs leading-normal">
            <div class="col-span-2"><label class="block text-slate-500 font-semibold text-xs">Tên đăng ký</label><span class="font-semibold text-[#000000D9] truncate block" :title="selectedBooking ? `${selectedBooking.code}-${selectedBooking.name}` : ''">{{ selectedBooking ? `${selectedBooking.code}-${selectedBooking.name}` : '--' }}</span></div>
            <div><label class="block text-slate-500 font-semibold text-xs">Tên khách</label><span class="font-semibold text-[#000000D9] truncate block" :title="selectedGuest">{{ selectedGuest || '--' }}</span></div>
            <div><label class="block text-slate-500 font-semibold text-xs">Ngày đến ~ Ngày đi</label><span class="font-semibold text-[#000000D9]">{{ registrationStayLabel }}</span></div>
            <div><label class="block text-slate-500 font-semibold text-xs">Phòng / Hạng</label><span class="font-semibold text-[#000000D9]">{{ registrationRoomLabel || '--' }}</span></div>
            <div><label class="block text-slate-500 font-semibold text-xs">Trạng thái</label><span data-testid="registration-status" :class="['font-semibold', registrationStatus.className]">{{ registrationStatus.label }}</span></div>
            <div class="col-span-2"><label class="block text-slate-500 font-semibold text-xs"><i class="fa-regular fa-note-sticky"></i> Ghi chú:</label><textarea :value="noteText" :title="noteText" readonly class="w-full min-h-[32px] max-h-[50px] px-2 py-1 bg-white border border-slate-300 rounded text-xs resize-none text-[#000000D9] focus:outline-none"></textarea></div>
          </div>
          <div class="checkout-folio-section border-t border-slate-300 px-2 py-1">
            <div class="checkout-folio-title"><i class="fa-solid fa-wallet"></i> Folio</div>
            <div class="grid grid-cols-2 gap-1">
              <button @click="activeFolioTab = 'A'" :class="[String(activeFolioTab) === 'A' ? 'active border-slate-600 bg-slate-300' : 'border-slate-300 bg-white', 'checkout-folio-card border rounded px-1.5 py-0.5 text-left']"><div class="font-semibold text-xs">Folio A</div><div class="text-right text-[15px] leading-none font-bold text-red-500">{{ formatSummaryMoney(folioTotal('A')) }}</div></button>
              <button @click="activeFolioTab = '1'" @dragover.prevent="draggedOverFolio = 1" @dragleave="draggedOverFolio = null" @drop.prevent="handleFolioDrop(1)" :class="[String(activeFolioTab) === '1' ? 'active border-slate-600 bg-slate-300' : 'border-slate-300 bg-white', 'checkout-folio-card border rounded px-1.5 py-0.5 text-left']"><div class="font-semibold text-xs">Folio 1</div><div class="text-right text-[15px] leading-none font-bold text-blue-600">{{ formatSummaryMoney(folioTotal(1)) }}</div></button>
              <button @click="activeFolioTab = '2'" @dragover.prevent="draggedOverFolio = 2" @dragleave="draggedOverFolio = null" @drop.prevent="handleFolioDrop(2)" :class="[String(activeFolioTab) === '2' ? 'active border-slate-600 bg-slate-300' : 'border-slate-300 bg-white', 'checkout-folio-card border rounded px-1.5 py-0.5 text-left']"><div class="font-semibold text-xs">Folio 2</div><div class="text-right text-[15px] leading-none font-bold text-blue-600">{{ formatSummaryMoney(folioTotal(2)) }}</div></button>
              <button @click="activeFolioTab = '3'" @dragover.prevent="draggedOverFolio = 3" @dragleave="draggedOverFolio = null" @drop.prevent="handleFolioDrop(3)" :class="[String(activeFolioTab) === '3' ? 'active border-slate-600 bg-slate-300' : 'border-slate-300 bg-white', 'checkout-folio-card border rounded px-1.5 py-0.5 text-left']"><div class="font-semibold text-xs">Folio 3</div><div class="text-right text-[15px] leading-none font-bold text-blue-600">{{ formatSummaryMoney(folioTotal(3)) }}</div></button>
            </div>
          </div>
        </div>
      </div>

      <!-- BOTTOM SPLIT SECTION (2 Bảng dữ liệu song song) -->
      <div class="checkout-billing-pane col-start-2 row-start-2 flex min-h-0 flex-col gap-0">

        <!-- BOTTOM LEFT: Bảng Chi tiết Dịch vụ / Phát sinh (6 cols) -->
        <div class="checkout-services-panel flex-[1.7] bg-white rounded-none border-0 border-b border-slate-300 flex flex-col min-h-0 shadow-none overflow-hidden">
          <div class="checkout-service-title flex items-center gap-2 border-b border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-bold text-slate-700">
            <i class="fa-solid fa-list-check text-slate-900 text-[12px]"></i>
            <span class="text-slate-900">Dịch Vụ</span>
            <span
              v-if="serviceFilter"
              class="ml-2 inline-flex items-center gap-1.5 rounded-full border border-amber-300 bg-amber-50 px-2 py-0.5 text-[11px] font-semibold text-amber-800"
            >
              <Filter class="h-3 w-3" />
              <span>Đang lọc: {{ serviceFilterLabel }}</span>
              <button type="button" class="ml-1 text-amber-700 underline hover:text-amber-900" @click="resetServiceFilter">Bỏ lọc</button>
            </span>
            <button v-if="hasServiceColumnFilter" type="button" class="ml-2 text-[11px] font-semibold text-sky-700 underline hover:text-sky-900" @click="clearServiceColumnFilters">Bỏ lọc cột</button>
            <span class="ml-auto">
              <CheckoutColumnSettings v-model="serviceColumnLayout" :labels="serviceColumnLabels" @reset="serviceColumnLayout = mergeColumnLayout(SERVICE_COLUMNS, null)" />
            </span>
          </div>
          <!-- Table Container -->
          <div class="flex-1 overflow-auto relative">
            <table class="w-full border-collapse text-left whitespace-nowrap text-xs">
              <thead class="bg-[#f0f2ea] sticky top-0 border-b border-gray-300 text-[#000000D9] font-semibold">
                <tr>
                  <th class="px-2 py-1.5 w-8 text-center align-middle border-r border-slate-200 border">
                    <input
                      type="checkbox"
                      :checked="areAllServicesSelected"
                      :disabled="serviceSelectionIds.length === 0"
                      @change="toggleAllServiceSelection($event.target.checked)"
                      class="rounded border-gray-300 disabled:cursor-not-allowed disabled:opacity-50"
                    />
                  </th>
                  <!-- Dòng 476/479: cột theo cấu hình ẩn hiện / sắp xếp, lọc nhanh trên đầu cột -->
                  <th v-for="column in serviceVisibleColumns" :key="column.key" class="px-2.5 py-1.5 text-center align-middle border-r border-slate-200 border">
                    <CheckoutColumnFilter
                      v-if="column.filter"
                      :label="column.label"
                      :mode="column.filter"
                      :options="column.filter === 'list' ? serviceColumnOptions(column) : []"
                      :model-value="serviceColumnFilters[column.key] ?? (column.filter === 'search' ? '' : [])"
                      @update:model-value="setServiceColumnFilter(column.key, $event)"
                    />
                    <template v-else>{{ column.label }}</template>
                  </th>
                </tr>
              </thead>
              <tbody>
                <tr
                  v-for="group in displayedServiceGroups"
                  :key="group.id"
                  :draggable="canMoveServiceGroupFolio(group)"
                  @click="openServiceInvoice(group)"
                  @dragstart="handleServiceDragStart(group, $event)"
                  @dragend="handleServiceDragEnd"
                  :class="[
                    'border-b border-gray-200 transition-colors',
                    group.paymentCode ? 'bg-[#fee2e2] text-[#000000D9] font-normal hover:bg-rose-100' : 'hover:bg-slate-100/70 text-[#000000D9] cursor-pointer',
                    canMoveServiceGroupFolio(group) ? 'cursor-grab active:cursor-grabbing' : ''
                  ]"
                  :title="canMoveServiceGroupFolio(group) ? 'Kéo sang Folio khác' : 'Xem chi tiết hóa đơn'"
                >
                  <td class="px-2 py-1.5 text-center border-slate-200">
                    <input
                      type="checkbox"
                      :checked="isServiceGroupSelected(group)"
                      :disabled="!canMoveServiceGroupFolio(group)"
                      @click.stop
                      @change="toggleServiceGroupSelection(group, $event.target.checked)"
                      class="rounded border-gray-300 disabled:cursor-not-allowed disabled:opacity-50"
                    />
                  </td>
                  <template v-for="column in serviceVisibleColumns" :key="column.key">
                    <td v-if="column.key === 'date'" class="px-2.5 py-1.5 tabular-nums border-slate-200">{{ group.dateTime }}</td>
                    <td v-else-if="column.key === 'code'" class="px-2.5 py-1.5 font-bold text-slate-900 border-slate-200">{{ group.code }}</td>
                    <td v-else-if="column.key === 'name'" class="px-2.5 py-1.5 border-slate-200" @click.stop="startDescriptionEdit('service', group)">
                      <input
                        v-if="isDescriptionEditing('service', group.serviceBillId)"
                        v-autofocus
                        v-model="descriptionDraft"
                        maxlength="950"
                        class="w-full min-w-[120px] rounded border border-sky-400 px-1.5 py-0.5 text-xs focus:outline-none focus:ring-1 focus:ring-sky-500"
                        :disabled="isDescriptionSaving"
                        @keydown.enter.prevent="saveDescriptionEdit()"
                        @blur="saveDescriptionEdit({ fromBlur: true })"
                        @keydown.esc.prevent="cancelDescriptionEdit"
                        @click.stop
                      />
                      <span v-else class="cursor-text" title="Click để chỉnh sửa mô tả">{{ group.name }}</span>
                    </td>
                    <td v-else-if="column.key === 'department'" class="px-2.5 py-1.5 border-slate-200">{{ group.department }}</td>
                    <td v-else-if="column.key === 'amount'" class="px-2.5 py-1.5 text-right tabular-nums font-bold border-slate-200">{{ formatSummaryMoney(group.totalAmount) }}</td>
                    <td v-else-if="column.key === 'quantity'" class="px-2.5 py-1.5 text-center tabular-nums border-slate-200">{{ group.quantity }}</td>
                    <td v-else-if="column.key === 'paymentCode'" class="px-2.5 py-1.5 tabular-nums font-bold text-red-600 border-slate-200">{{ group.paymentCode }}</td>
                    <td v-else-if="column.key === 'folio'" class="px-2.5 py-1.5 text-center font-bold border-slate-200">
                      <span class="px-2 py-0.5 text-xs font-bold inline-block">{{ group.folio }}</span>
                    </td>
                    <td v-else-if="column.key === 'tax'" class="px-2.5 py-1.5 text-right tabular-nums border-slate-200">{{ group.tax ? formatMoney(group.tax) : '' }}</td>
                    <td v-else-if="column.key === 'serviceCharge'" class="px-2.5 py-1.5 text-right tabular-nums border-slate-200">{{ group.serviceCharge ? formatMoney(group.serviceCharge) : '' }}</td>
                    <td v-else-if="column.key === 'vatNo'" class="px-2.5 py-1.5 border-slate-200">{{ group.items[0]?.vatNo }}</td>
                    <td v-else-if="column.key === 'userName'" class="px-2.5 py-1.5 border-slate-200">{{ group.items[0]?.userName }}</td>
                  </template>
                </tr>
              </tbody>
            </table>

            <!-- Empty Data Placeholder -->
            <div v-if="displayedServiceGroups.length === 0" class="absolute inset-0 flex flex-col items-center justify-center text-gray-400 pt-6">
              <Inbox class="w-9 h-9 stroke-1 mb-1 text-gray-300" />
              <span v-if="(serviceFilter || hasServiceColumnFilter) && servicesList.length > 0" class="text-xs text-gray-500">Không có dịch vụ phù hợp bộ lọc</span>
              <span v-else class="text-xs text-gray-400">No data</span>
            </div>
          </div>

          <!-- Table Footer Total -->
          <div class="px-3 py-1.5 bg-[#f4f5f0] border-t border-gray-300 flex items-center justify-between font-bold text-gray-800 text-xs">
            <div class="flex items-center gap-1.5">
              <input
                type="checkbox"
                :checked="areAllServicesSelected"
                :disabled="serviceSelectionIds.length === 0"
                @change="toggleAllServiceSelection($event.target.checked)"
                class="rounded border-gray-300 disabled:cursor-not-allowed disabled:opacity-50"
              />
              <span class="uppercase text-xs font-semibold text-[#000000D9] tracking-wide">Tổng Dịch Vụ:</span>
            </div>
            <span class="tabular-nums pr-2 text-[#155DFC] font-semibold text-sm">{{ formatSummaryMoney(totalServiceAmount) }}</span>
          </div>
        </div>

        <!-- BOTTOM RIGHT: Bảng Chi tiết Thanh toán (6 cols) -->
        <div class="checkout-payments-panel flex-1 bg-white rounded-none border-0 flex flex-col min-h-0 shadow-none overflow-hidden">
          <div class="checkout-payment-title flex items-center gap-2 border-b border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-bold text-slate-700">
            <i class="fa-solid fa-money-bill-transfer text-slate-900 text-[12px]"></i>
            <span class="text-slate-900">Thanh Toán</span>
            <button v-if="hasPaymentColumnFilter" type="button" class="ml-2 text-[11px] font-semibold text-sky-700 underline hover:text-sky-900" @click="clearPaymentColumnFilters">Bỏ lọc cột</button>
            <span class="ml-auto">
              <CheckoutColumnSettings v-model="paymentColumnLayout" :labels="paymentColumnLabels" @reset="paymentColumnLayout = mergeColumnLayout(PAYMENT_COLUMNS, null)" />
            </span>
          </div>
          <!-- Table Container -->
          <div class="flex-1 overflow-auto relative">
            <table class="checkout-payment-table w-full border-collapse text-left whitespace-nowrap text-xs">
              <thead class="bg-[#f0f2ea] sticky top-0 border-b border-gray-300 text-[#000000D9] font-semibold">
                <tr>
                  <th class="px-2 py-1.5 w-8 text-center align-middle border-r border-slate-200 border"><input type="checkbox" :checked="areAllPaymentsSelected" :disabled="paymentSelectionIds.length === 0" @change="toggleAllPaymentSelection($event.target.checked)" class="rounded border-gray-300 disabled:cursor-not-allowed disabled:opacity-50" /></th>
                  <!-- Dòng 476/479: cột theo cấu hình ẩn hiện / sắp xếp, lọc nhanh trên đầu cột -->
                  <th v-for="column in paymentVisibleColumns" :key="column.key" class="px-2.5 py-1.5 text-center align-middle border-r border-slate-200 border">
                    <CheckoutColumnFilter
                      v-if="column.filter"
                      :label="column.label"
                      :mode="column.filter"
                      :options="column.filter === 'list' ? paymentColumnOptions(column) : []"
                      :model-value="paymentColumnFilters[column.key] ?? (column.filter === 'search' ? '' : [])"
                      @update:model-value="setPaymentColumnFilter(column.key, $event)"
                    />
                    <template v-else>{{ column.label }}</template>
                  </th>
                </tr>
              </thead>
              <tbody>
                <tr
                  v-for="p in displayedPayments"
                  :key="p.id"
                  :draggable="canMovePaymentFolio(p)"
                  @dragstart="handlePaymentDragStart(p, $event)"
                  @dragend="handleServiceDragEnd"
                  :class="[
                    'border-b border-gray-200 transition-colors',
                    p.paymentCode ? 'bg-[#fee2e2] text-[#000000D9] font-normal hover:bg-rose-100' : 'hover:bg-slate-100/70 text-[#000000D9]',
                    canMovePaymentFolio(p) ? 'cursor-grab active:cursor-grabbing' : ''
                  ]"
                  :title="canMovePaymentFolio(p) ? 'Kéo sang Folio khác' : 'Thanh toán đã xóa/đã chuyển không thể chuyển Folio'"
                >
                  <td class="px-2 py-1.5 text-center border-slate-200">
                    <input
                      type="checkbox"
                      :checked="isPaymentSelected(p)"
                      :disabled="Boolean(p.isDeleted)"
                      @click.stop
                      @change="togglePaymentSelection(p, $event.target.checked)"
                      class="rounded border-gray-300"
                    />
                  </td>
                  <template v-for="column in paymentVisibleColumns" :key="column.key">
                    <td v-if="column.key === 'date'" class="px-2.5 py-1.5 tabular-nums border-slate-200">{{ p.dateTime }}</td>
                    <td v-else-if="column.key === 'department'" class="px-2.5 py-1.5 border-slate-200">{{ p.department }}</td>
                    <td v-else-if="column.key === 'description'" class="px-2.5 py-1.5 border-slate-200" :class="p.paymentCode ? 'text-red-600 font-medium' : 'text-gray-800'" @click.stop="startDescriptionEdit('payment', p)">
                      <input
                        v-if="isDescriptionEditing('payment', p.id)"
                        v-autofocus
                        v-model="descriptionDraft"
                        maxlength="255"
                        class="w-full min-w-[120px] rounded border border-sky-400 px-1.5 py-0.5 text-xs text-gray-800 focus:outline-none focus:ring-1 focus:ring-sky-500"
                        :disabled="isDescriptionSaving"
                        @keydown.enter.prevent="saveDescriptionEdit()"
                        @blur="saveDescriptionEdit({ fromBlur: true })"
                        @keydown.esc.prevent="cancelDescriptionEdit"
                        @click.stop
                      />
                      <span v-else class="cursor-text" title="Click để chỉnh sửa mô tả">{{ p.description }}</span>
                    </td>
                    <td v-else-if="column.key === 'method'" class="px-2.5 py-1.5 font-medium text-emerald-600 border-slate-200">{{ p.paymentMethod }}</td>
                    <td v-else-if="column.key === 'amount'" class="px-2.5 py-1.5 text-right tabular-nums font-bold text-slate-900 border-slate-200">{{ formatMoney(p.amount) }}</td>
                    <td v-else-if="column.key === 'folio'" class="px-2.5 py-1.5 text-center font-bold border-slate-200"><span class="inline-block px-2 py-0.5 text-xs">{{ p.folio }}</span></td>
                    <td v-else-if="column.key === 'paymentCode'" class="px-2.5 py-1.5 tabular-nums font-bold text-red-600 border-slate-200">{{ p.paymentCode }}</td>
                    <td v-else-if="column.key === 'vatNo'" class="px-2.5 py-1.5 border-slate-200">{{ p.vatNo }}</td>
                    <td v-else-if="column.key === 'accounting'" class="px-2.5 py-1.5 border-slate-200">{{ p.accounting }}</td>
                    <td v-else-if="column.key === 'userName'" class="px-2.5 py-1.5 border-slate-200">{{ p.userName }}</td>
                  </template>
                </tr>
              </tbody>
            </table>

            <!-- Empty Data Placeholder -->
            <div v-if="displayedPayments.length === 0" class="absolute inset-0 flex flex-col items-center justify-center text-gray-400 pt-6">
              <Inbox class="w-9 h-9 stroke-1 mb-1 text-gray-300" />
              <span v-if="isDeletedFilterActive || (hasPaymentColumnFilter && visiblePaymentsList.length > 0)" class="text-xs text-gray-500">Không có thanh toán phù hợp bộ lọc</span>
              <span v-else class="text-xs text-gray-400">No data</span>
            </div>
          </div>

          <!-- Table Footer Total -->
          <div class="checkout-payment-footer px-3 py-1.5 bg-[#f8fafc] border-t border-slate-300 flex items-center justify-between font-bold text-gray-800 text-xs">
            <div class="flex items-center gap-1.5">
              <input
                type="checkbox"
                :checked="areAllPaymentsSelected"
                :disabled="paymentSelectionIds.length === 0"
                @change="toggleAllPaymentSelection($event.target.checked)"
                class="rounded border-gray-300 disabled:cursor-not-allowed disabled:opacity-50"
              />
              <span class="uppercase text-xs font-semibold text-[#000000D9] tracking-wide">Tổng Thanh Toán:</span>
            </div>
            <span class="tabular-nums pr-2 text-[#155DFC] font-semibold text-sm">{{ formatMoney(totalPaymentAmount) }}</span>
          </div>
        </div>

      </div>

    </main>

    <Transition
      enter-active-class="transition-opacity duration-200"
      leave-active-class="transition-opacity duration-200"
      enter-from-class="opacity-0"
      leave-to-class="opacity-0"
    >
      <div v-if="selectedServiceGroup" class="fixed inset-0 z-[60]">
        <div class="absolute inset-0 bg-slate-900/25" @click="closeServiceInvoice"></div>
        <Transition
          enter-active-class="transition-transform duration-300 ease-out"
          leave-active-class="transition-transform duration-200 ease-in"
          enter-from-class="translate-x-full"
          leave-to-class="translate-x-full"
        >
          <aside v-if="selectedServiceGroup" class="absolute right-0 top-0 h-full w-full max-w-[650px] bg-white shadow-2xl flex flex-col">
            <header class="flex items-center justify-between px-5 py-4 border-b border-gray-200">
              <div>
                <h2 class="text-base font-semibold text-gray-900">Hóa Đơn</h2>
                <p class="mt-1 text-xs text-gray-500">{{ selectedServiceGroup.name }} · {{ selectedServiceGroup.dateTime }}</p>
              </div>
              <button @click="closeServiceInvoice" class="w-8 h-8 rounded hover:bg-gray-100 text-xl text-gray-500" aria-label="Đóng">×</button>
            </header>

            <section class="grid grid-cols-2 gap-x-8 gap-y-3 px-5 py-4 border-b border-gray-100 text-xs text-gray-700">
              <div><span class="font-semibold">Mã:</span> {{ selectedBooking?.code || '--' }}</div>
              <div><span class="font-semibold">Phòng:</span> {{ roomNumber || selectedRoomItem?.roomNumber || '--' }}</div>
              <div><span class="font-semibold">Khu vực:</span> {{ selectedServiceGroup.code }}</div>
              <div><span class="font-semibold">Folio:</span> {{ selectedServiceGroup.folio }}</div>
              <div v-if="invoiceNote" class="col-span-2 break-words">
                <span class="font-semibold">Ghi chú:</span> {{ invoiceNote }}
              </div>
            </section>

            <div class="flex-1 overflow-auto p-5">
              <table class="w-full border-collapse text-xs">
                <thead class="bg-gray-50 text-[#000000D9] font-semibold">
                  <tr>
                    <th class="border border-gray-200 px-3 py-2 text-center w-12 align-middle">STT</th>
                    <th class="border border-gray-200 px-3 py-2 text-center align-middle">Sản Phẩm</th>
                    <th class="border border-gray-200 px-3 py-2 text-center w-16 align-middle">SL</th>
                    <th class="border border-gray-200 px-3 py-2 text-center w-24 align-middle">Giá</th>
                    <th class="border border-gray-200 px-3 py-2 text-center w-28 align-middle">Thành Tiền</th>
                    <th class="border border-gray-200 px-3 py-2 text-center w-28 align-middle">Giảm Giá/ Phụ Thu</th>
                    <th class="border border-gray-200 px-3 py-2 text-center w-28 align-middle">Số Tiền</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-if="isServiceInvoiceDetailsLoading">
                    <td colspan="7" class="border border-gray-200 px-3 py-5 text-center text-gray-500">Đang tải chi tiết hóa đơn...</td>
                  </tr>
                  <tr v-else v-for="(item, index) in invoiceItems" :key="item.id" class="text-gray-800">
                    <td class="border border-gray-200 px-3 py-2 text-center">{{ index + 1 }}</td>
                    <td class="border border-gray-200 px-3 py-2">{{ formatInvoiceProductName(item.serviceName) }}</td>
                    <td class="border border-gray-200 px-3 py-2 text-center">{{ formatInvoiceQuantity(item.quantity) }}</td>
                    <td class="border border-gray-200 px-3 py-2 text-right tabular-nums">{{ formatInvoiceMoney(item.amount) }}</td>
                    <td class="border border-gray-200 px-3 py-2 text-right tabular-nums">{{ formatInvoiceMoney(item.lineAmount) }}</td>
                    <td class="border border-gray-200 px-3 py-2 text-right tabular-nums">{{ formatInvoiceMoney(item.adjustmentAmount) }}</td>
                    <td class="border border-gray-200 px-3 py-2 text-right tabular-nums font-semibold">{{ formatInvoiceMoney(item.totalAmount) }}</td>
                  </tr>
                </tbody>
                <tfoot>
                  <tr class="font-semibold text-gray-900">
                    <td colspan="6" class="border border-gray-200 px-3 py-3 text-right">Tổng tiền</td>
                    <td class="border border-gray-200 px-3 py-3 text-right tabular-nums">{{ formatInvoiceMoney(invoiceTotalAmount) }}</td>
                  </tr>
                </tfoot>
              </table>
            </div>
          </aside>
        </Transition>
      </div>
    </Transition>

    <!-- Tạm nối API trả phòng cho frontend mới -->
    <div v-if="showCheckoutModal" class="fixed inset-0 z-[70] flex items-center justify-center bg-black/50 p-4">
      <div 
        class="w-full max-w-md rounded-xl bg-white shadow-2xl overflow-hidden border"
        :style="{ borderColor: checkoutUnpaidRooms.length ? 'var(--pms-custom-theme, #006bdb)' : '#cbd5e1' }"
      >
        <div class="flex items-center justify-between px-4 py-3 text-white" :style="{ background: 'var(--pms-custom-theme, #006bdb)' }">
          <span class="font-semibold text-xs">{{ checkoutUnpaidRooms.length ? 'Thông Báo' : 'Xác Nhận' }}</span>
          <button @click="showCheckoutModal = false" class="text-xl leading-none cursor-pointer hover:opacity-80" title="Đóng (Esc)">×</button>
        </div>
        <div class="space-y-2 p-5 text-xs text-[#000000D9]">
          <!-- Khi còn phòng chưa thanh toán: CHỈ hiển thị nội dung thông báo, không nút Có, không nút Đóng -->
          <div v-if="checkoutUnpaidRooms.length" class="rounded-lg border p-3.5 space-y-2 text-xs" :style="{ borderColor: 'var(--pms-custom-theme, #006bdb)', background: 'rgba(0, 107, 219, 0.04)' }">
            <div class="font-semibold text-rose-600 flex items-center gap-1.5">
              <svg class="w-4 h-4 text-rose-500 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
              <span>Còn phòng chưa thanh toán, vui lòng kiểm tra thanh toán:</span>
            </div>
            <ul class="max-h-40 space-y-1 overflow-y-auto pl-5 list-disc text-slate-800 font-medium">
              <li v-for="room in checkoutUnpaidRooms" :key="room.room_id">Phòng {{ room.room_number }} - {{ room.guest_name }}</li>
            </ul>
          </div>

          <!-- Khi không có phòng chưa thanh toán: hiển thị form xác nhận bình thường -->
          <template v-else>
            <!-- Khách đã check out còn bill chưa thanh toán: không chặn trả phòng, chỉ nhắc để không bị sót. -->
            <div v-if="!isRestoreCheckout && checkedOutGuestUnpaidWarnings.length" class="space-y-1 rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800">
              <p class="font-semibold">Khách đã check out còn bill chưa thanh toán (xem ở Đăng ký cũ):</p>
              <ul class="max-h-32 list-disc space-y-0.5 overflow-y-auto pl-5">
                <li v-for="bill in checkedOutGuestUnpaidWarnings" :key="`${bill.room_id}-${bill.id}`">Phòng {{ bill.room_number }} - {{ bill.guest_name }}: {{ bill.service }} {{ formatMoney(bill.amount) }}</li>
              </ul>
              <p>Bạn vẫn muốn trả phòng?</p>
            </div>
            <template v-if="isGuestRestoreCheckout">
              <p class="py-2 text-center text-xs text-slate-700">Chọn khách cần khôi phục checkout - phòng {{ selectedRoomItem.roomNumber || '' }}:</p>
              <label v-for="guest in activeCheckoutGuests(selectedRoomItem)" :key="guest.id" class="flex items-center justify-between rounded-lg border px-3 py-2 text-xs"><span>{{ guest.name }}</span><input v-model="checkoutGuestIds" :value="guest.id" type="checkbox" class="h-4 w-4 accent-sky-500" /></label>
            </template>
            <template v-else-if="isRestoreCheckout">
              <p class="py-3 text-center text-xs text-slate-700">Bạn có chắc chắn khôi phục checkout {{ selectedRoomItem ? `phòng ${selectedRoomItem.roomNumber || ''}` : 'Master' }} không?</p>
            </template>
            <template v-else-if="selectedCheckoutRooms.length > 1">
              <div v-if="checkoutPreview" class="space-y-1 rounded border border-slate-200 bg-slate-50 p-2 text-xs">
                <p v-for="room in checkoutPreview.rooms" :key="room.room_id" :class="room.eligible ? 'text-emerald-700' : 'text-rose-700'">{{ room.eligible ? '✓' : '✕' }} Phòng {{ room.room_number || room.room_id }}</p>
                <p v-for="room in checkoutPreview.rooms.filter(item => !item.eligible && item.message)" :key="`reason-${room.room_id}`" class="pl-4 text-rose-600">Phòng {{ room.room_number || room.room_id }}: {{ room.message }}</p>
                <p v-if="checkoutPreview.master_unpaid" class="mt-2 rounded border border-amber-200 bg-amber-50 p-2 text-amber-800">Master còn công nợ nhóm — checkout phòng vẫn giữ Master chưa check-out.</p>
              </div>
              <p class="py-2 text-center text-xs text-slate-700">Đã chọn {{ selectedCheckoutRooms.length }} phòng để checkout.</p>
              <div class="max-h-[320px] space-y-1 overflow-y-auto pr-1">
                <div v-for="selection in selectedCheckoutRooms" :key="selection.room.id" class="rounded border px-3 py-2 text-xs text-slate-700">
                  <div class="mb-1 font-semibold">- Phòng {{ selection.room.roomNumber || 'ảo' }}</div>
                  <label v-for="guest in checkoutGuestOptions(selection.room)" :key="`${selection.room.id}-${guest.id}`" class="mb-1 flex items-center justify-between rounded border px-2 py-1.5 last:mb-0">
                    <span>{{ guest.name }}</span>
                    <input type="checkbox" :checked="guest.isChild || isCheckoutGuestSelected(selection.room.id, guest.id)" @change="toggleCheckoutGuest(selection.room.id, guest.id, $event.target.checked)" class="h-4 w-4 accent-sky-500" />
                  </label>
                </div>
              </div>
            </template>
            <template v-else-if="selectedRoomItem">
              <label v-for="guest in checkoutGuestOptions(selectedRoomItem)" :key="guest.id" class="flex items-center justify-between rounded-lg border px-3 py-2 text-xs"><span>{{ guest.name }}</span><input v-model="checkoutGuestIds" :value="guest.id" type="checkbox" class="h-4 w-4 accent-sky-500" /></label>
              <p v-if="checkoutGuestOptions(selectedRoomItem).length === 0" class="text-xs text-rose-600">Phòng chưa có khách hợp lệ để checkout.</p>
            </template>
            <p v-else class="py-3 text-center text-xs text-slate-700">Bạn có chắc chắn muốn trả phòng không?</p>
            <p v-if="checkoutError" class="rounded border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-700">{{ checkoutError }}</p>

            <div v-if="earlyCheckoutData" class="flex justify-end gap-2">
              <button @click="showCheckoutModal = false" :disabled="isServiceOperationLoading" class="btn-pms-close">Đóng</button>
              <button @click="checkoutEarlyWithoutCharge" :disabled="isServiceOperationLoading" class="btn-pms-primary">Trả phòng</button>
              <button @click="openEarlyChargeModal" :disabled="isServiceOperationLoading || earlyChargeNoPost" class="btn-pms-primary">Tiền phòng</button>
            </div>
          </template>
        </div>
        <div v-if="!earlyCheckoutData && !checkoutUnpaidRooms.length" class="flex justify-end gap-2 border-t px-4 py-3">
          <button @click="submitCheckout" :disabled="isServiceOperationLoading" class="btn-pms-primary">{{ isRestoreCheckout ? 'Khôi phục checkout' : (!selectedRoomItem && selectedCheckoutRooms.length === 0 ? 'Có' : 'Checkout') }}</button>
        </div>
      </div>
    </div>

    <div v-if="showEarlyChargeModal" class="fixed inset-0 z-[80] flex items-center justify-center bg-black/50 p-4">
      <div class="w-full max-w-sm overflow-hidden rounded-xl bg-white shadow-2xl">
        <div class="flex items-center justify-between px-4 py-3 text-sm font-semibold text-white" :style="{ background: 'var(--pms-custom-theme, #006bdb)' }"><span>Xác Nhận</span><button @click="showEarlyChargeModal = false" class="text-2xl leading-none">×</button></div>
        <div class="space-y-4 p-5 text-xs text-slate-700">
          <div><p class="mb-2 font-semibold">Chọn ngày</p><label v-for="date in earlyChargeDateOptions" :key="date" class="mb-1 flex items-center gap-2"><input v-model="earlyChargeDates" :value="date" type="checkbox" class="h-4 w-4 accent-sky-500" />{{ date.split('-').reverse().join('-') }}</label></div>
          <label class="flex items-center gap-4"><span>% Charge</span><input v-model.number="earlyChargePercent" type="number" min="0" max="100" step="1" class="w-32 rounded border border-slate-300 px-2 py-1.5 text-right" /></label>
        </div>
        <div class="flex justify-end gap-2 border-t px-4 py-3"><button @click="showEarlyChargeModal = false" class="btn-pms-close">Không</button><button @click="chargeEarlyCheckout" :disabled="isServiceOperationLoading || earlyChargeNoPost" class="btn-pms-primary">Tiền phòng</button></div>
      </div>
    </div>

    <!-- Modals -->
    <AddServiceModal 
      :show="showAddServiceModal" 
      :bookingInfo="addServiceBookingInfo"
      :bookingRoomId="selectedRoomItem ? (selectedRoomItem.roomId || selectedRoomItem.id) : ''"
      :guestId="selectedRoomItem ? selectedGuestId : null"
      :bookingId="selectedBooking ? selectedBooking.bookingId : ''"
      :arrivalDate="selectedRoomItem?.rawRoom?.arrival_date || selectedBooking?.arrivalDate || ''"
      :originalArrivalDate="selectedRoomOriginalArrivalDate"
      :departureDate="selectedRoomItem?.rawRoom?.departure_date || selectedBooking?.departureDate || ''"
      :isDayUse="Boolean(selectedRoomItem?.rawRoom?.is_day_use || selectedRoomItem?.is_day_use || selectedBooking?.rawBooking?.is_day_use || selectedBooking?.is_day_use || (selectedRoomItem?.rawRoom?.arrival_date && selectedRoomItem?.rawRoom?.departure_date && String(selectedRoomItem.rawRoom.arrival_date).slice(0, 10) === String(selectedRoomItem.rawRoom.departure_date).slice(0, 10)))"
      :roomRate="Number(selectedRoomItem ? (selectedRoomItem.rate ?? selectedRoomItem.roomRate ?? selectedRoomItem.rawRoom?.rate ?? selectedRoomItem.rawRoom?.room_rate ?? 0) : (selectedBooking?.roomItems?.[0]?.rate ?? selectedBooking?.roomItems?.[0]?.roomRate ?? selectedBooking?.roomItems?.[0]?.rawRoom?.rate ?? selectedBooking?.roomItems?.[0]?.rawRoom?.room_rate ?? 0))"
      :roomAdjustment="roomAdjustment"
      :systemDate="systemDate"
      :isNoPost="isSelectedPostBlocked"
      :roomChargeNoPost="isRoomChargeNoPostBlocked"
      @close="showAddServiceModal = false; roomAdjustment = null" 
      @success="handleServiceAdded"
    />

    <AddHousekeepingServiceModal 
      :show="showHousekeepingServiceModal" 
      :bookingInfo="addServiceBookingInfo"
      :roomId="selectedRoomItem ? (selectedRoomItem.roomId || selectedRoomItem.id) : ''"
      :includeInitialCheckedOutRoom="true"
      :guestId="selectedGuestId"
      :initialAdjustment="housekeepingAdjustment"
      :folioId="activeFolioTab === 'A' ? 1 : (Number(activeFolioTab) || 1)"
      @close="showHousekeepingServiceModal = false; housekeepingAdjustment = null" 
      @submit="handleServiceAdded"
    />

    <AdjustRoomRateModal :show="showAdjustRoomRateModal" :booking="selectedBooking" :systemDate="systemDate"
      @close="showAdjustRoomRateModal = false" @success="showAdjustRoomRateModal = false; handleServiceAdded()" />

    <QuickTransferBillModal 
      :show="showQuickTransferBillModal" 
      :target-label="selectedRoomItem ? `${selectedGuest || ''} - ${roomNumber || ''}` : `Master - ${selectedBooking?.code || ''}`"
      :candidates="quickTransferCandidates"
      :loading="isServiceOperationLoading"
      :loading-text="quickTransferLoadingText"
      @close="showQuickTransferBillModal = false" 
      @submit="submitQuickTransferBills"
    />

    <CancelServiceModal
      :show="showCancelServiceModal"
      :loading="isServiceOperationLoading"
      :count="selectedServiceItems.length"
      :canDelete="canCancelSelectedServices"
      :canAdjust="canAdjustSelectedServicePrice"
      @close="showCancelServiceModal = false"
      @submit="cancelSelectedServices"
      @adjust="openServiceAdjustment"
    />

    <PrepaymentModal 
      :show="showPrepaymentModal" 
      :bookingId="selectedBooking?.bookingId"
      :bookingCode="selectedBooking?.code"
      :bookingName="selectedBooking?.name"
      :companyAllowsDebt="Boolean(selectedBooking?.rawBooking?.company?.sync_acc)"
      :selectedRoomId="selectedRoomItem?.roomId || null"
      :selectedRoomNumber="selectedRoomItem?.roomNumber || ''"
      :selectedGuestId="selectedGuestId"
      :folioId="activeFolioTab === 'A' ? 1 : (Number(activeFolioTab) || 1)"
      :systemDate="systemDate"
      :roomOptions="selectedBooking?.roomItems || []"
      :deposits="frontDeskPrepayments"
      @close="showPrepaymentModal = false" 
      @success="handlePrepaymentSuccess"
    />

    <PaymentModal
      :show="showPaymentModal"
      :bookingId="selectedBooking?.bookingId"
      :virtualRoomId="selectedBooking?.virtualRoomId || null"
      :bookingCode="selectedBooking?.code"
      :bookingName="selectedBooking?.name"
      :companyName="selectedBooking?.rawBooking?.company?.name || 'KHÁCH LẺ'"
      :companyAllowsDebt="Boolean(selectedBooking?.rawBooking?.company?.sync_acc)"
      :arrivalDate="selectedRoomItem?.rawRoom?.arrival_date || selectedBooking?.arrivalDate || ''"
      :departureDate="selectedRoomItem?.rawRoom?.departure_date || selectedBooking?.departureDate || ''"
      :selectedRoomId="selectedRoomItem?.roomId || null"
      :selectedGuestId="selectedGuestId"
      :folioId="activeFolioTab"
      :totalServiceAmount="currentFolioUnpaidServiceTotal"
      :totalDepositAmount="currentFolioDepositTotal"
      :serviceBillIds="currentFolioUnpaidServiceBillIds"
      :systemDate="systemDate"
      :departmentOptions="paymentDepartmentOptions"
      @close="showPaymentModal = false" 
      @success="handlePaymentSuccess"
    />

    <FilterServiceModal 
      :show="showFilterServiceModal" 
      :serviceOptions="serviceFilterOptions"
      :departmentOptions="serviceDepartmentOptions"
      :folioOptions="serviceFolioOptions"
      @close="showFilterServiceModal = false" 
      @filter="applyServiceFilter"
      @reset="resetServiceFilter"
    />

    <TransferServiceModal
      :show="showTransferServiceModal"
      :fromGuest="selectedGuest"
      :destinations="serviceTransferDestinations"
      :error="transferServiceError"
      :loading="isServiceOperationLoading"
      @close="showTransferServiceModal = false; transferServiceError = ''"
      @transfer="transferSelectedServices"
    />

    <TransferPaymentModal
      :show="showTransferPaymentModal"
      :payment="selectedPaymentItems[0] || null"
      :from-label="selectedRoomItem ? `${selectedGuest || ''} - ${roomNumber || ''}` : `Master - ${selectedBooking?.code || ''}`"
      :destinations="transferDestinations"
      :error="transferPaymentError"
      :loading="isServiceOperationLoading"
      @close="showTransferPaymentModal = false; transferPaymentError = ''"
      @transfer="transferSelectedPayment"
    />

    <PrintPreviewModal
      :show="printPreview.show"
      :title="printPreview.title"
      :loading="printPreview.loading"
      :html="printPreview.html"
      :show-price-toggle="printPreview.kind === 'invoice'"
      v-model:show-price="printPreview.showPrice"
      @close="closePrintPreview"
    >
      <CheckoutInvoicePaper v-if="printPreview.invoice" :data="printPreview.invoice" :show-price="printPreview.showPrice" />
    </PrintPreviewModal>

    <SplitServiceModal
      :show="showSplitServiceModal"
      :selectedCount="selectedServiceItems.length"
      :totalAmount="selectedServicesTotal"
      :loading="isServiceOperationLoading"
      @close="showSplitServiceModal = false"
      @split="splitSelectedServices"
    />

    <SplitDepositModal
      :show="showSplitDepositModal"
      :loading="isServiceOperationLoading"
      :totalAmount="selectedPaymentItems[0]?.amount || 0"
      :folio="selectedPaymentItems[0]?.folio || 1"
      @close="showSplitDepositModal = false"
      @split="splitSelectedDeposit"
    />

    <DeletePaymentModal
      :show="showDeletePaymentModal"
      :loading="isServiceOperationLoading"
      :payment="selectedPaymentItems[0] || null"
      :payment-group="selectedDeletePaymentGroup"
      @close="showDeletePaymentModal = false"
      @submit="deleteSelectedPayment"
    />

    <DebtSettlementModal
      :show="showDebtSettlementModal"
      :payment="selectedPaymentItems[0] || null"
      :systemDate="systemDate"
      @close="showDebtSettlementModal = false"
      @success="handleDebtSettlementSuccess"
    />
  </div>
</template>

<style scoped>
.checkout-action-menu :deep(button) {
  color: #e2e8f0;
  border-color: transparent;
  padding-top: 0.38rem;
  padding-bottom: 0.38rem;
}

.checkout-action-menu :deep(button:hover) {
  color: #ffffff;
  background: #334155;
  border-color: #475569;
}

.checkout-action-menu :deep(svg) {
  color: #cbd5e1;
}

.checkout-action-menu :deep(.border-t) {
  border-color: #334155;
  margin-top: 0.5rem;
  margin-bottom: 0.5rem;
}

/* Invoice layout aligned with the customer-provided reference screen. */
.checkout-shell {
  --checkout-header-height: 45px;
  --checkout-bottom-height: 285px;
  min-width: 1024px;
}
.checkout-main { min-width: 0; }
.checkout-header { min-height: var(--checkout-header-height); }
.checkout-header select { height: 28px; border-color: #cbd5e1; background: #fff; }
.checkout-left-pane, .checkout-billing-pane { min-height: 0; }
.checkout-bookings-panel { min-height: 180px; }
.checkout-billing-pane { padding: 8px 8px 8px 8px; background: #f1f5f9; }
.checkout-services-panel { min-height: 0; }
.checkout-payments-panel { flex: 0 0 var(--checkout-bottom-height); }
.checkout-actions { width: 170px; min-width: 170px; }
.checkout-actions button { font-size: 12px; }
.checkout-actions .checkout-action-menu { padding-top: 0.5rem; }
.checkout-actions .checkout-action-menu > div { border-color: #334155; }
.checkout-actions .checkout-action-menu > div:last-child { margin-top: 0; }
.checkout-services-panel table thead th,
.checkout-payments-panel table thead th { background: #f8fafc; color: #64748b; }
@media (max-height: 768px) {
  .checkout-shell { --checkout-bottom-height: 275px; }
}
.checkout-bookings-heading { height: 24px; flex: 0 0 24px; }
.checkout-info-panel { font-size: 12px; flex: 0 0 auto; }
.checkout-info-heading { height: 24px; flex: 0 0 24px; }
.checkout-folio-section { flex: 0 0 auto; }
.checkout-folio-card { height: 36px; }
.checkout-header > div:first-child { max-width: 430px; }
.checkout-header select { background: #2563eb; color: #fff; border-color: #2563eb; font-weight: 700; min-width: 108px; }
.checkout-header select option { background: #fff; color: #0f172a; }
.checkout-left-pane { width: 100%; }
.checkout-bookings-panel { flex: 1 1 auto; min-height: 0; }
.checkout-billing-pane { flex: 1 1 auto; }
.checkout-services-panel { flex: 1 1 auto; }
.checkout-payments-panel { flex: 0 0 285px; }
/* Match the reference invoice cards and payment footer exactly. */
.checkout-billing-pane { gap: 8px; padding: 8px; background: #f1f5f9; }
.checkout-services-panel,
.checkout-payments-panel { border: 1px solid #cbd5e1; border-radius: 6px; box-shadow: 0 1px 3px rgba(15, 23, 42, .06); }
.checkout-services-panel > div:first-child,
.checkout-payments-panel > div:first-child { background: #f8fafc; padding: 6px 10px; min-height: 29px; }
.checkout-services-panel table th,
.checkout-payments-panel table th { padding: 5px 8px; font-size: 12px; font-weight: 600; color: #64748b; background: #f8fafc; }
.checkout-services-panel table td,
.checkout-payments-panel table td { padding: 5px 8px; font-size: 12px; }
.checkout-services-panel > div:last-child,
.checkout-payments-panel > div:last-child { justify-content: flex-end; padding: 5px 12px; background: #f8fafc; }
.checkout-services-panel > div:last-child input,
.checkout-payments-panel > div:last-child input { display: none; }
.checkout-payments-panel > div:first-child svg { color: #0f172a; }
.checkout-payments-panel > div:last-child span:last-child { color: #2563eb; }
/* The reference HTML uses intrinsic table widths (no per-column min-widths). */
.checkout-payment-table { table-layout: auto; width: 100%; }
.checkout-payment-table th,
.checkout-payment-table td { min-width: 0 !important; white-space: nowrap; }
.checkout-payment-table th:first-child,
.checkout-payment-table td:first-child { width: 25px; }
.checkout-payment-title { padding: 6px 10px !important; min-height: 29px; }
.checkout-payment-title svg { color: #0f172a !important; }
.checkout-payment-footer { padding: 5px 12px !important; min-height: 29px; }
.checkout-payment-footer > div { gap: 0; }
.checkout-payment-footer > div > span:first-of-type { margin-right: 12px; color: #64748b; font-size: 12px; text-transform: uppercase; }
.checkout-payment-footer > span:last-child { color: #2563eb !important; font-size: 12px; }
/* Fallback selectors for the existing payment markup. */
.checkout-payments-panel > div:nth-child(2) > table { table-layout: auto; width: 100%; }
.checkout-payments-panel > div:nth-child(2) > table th,
.checkout-payments-panel > div:nth-child(2) > table td { min-width: 0 !important; white-space: nowrap; padding: 5px 8px; font-size: 12px; }
.checkout-payments-panel > div:nth-child(2) > table th:first-child,
.checkout-payments-panel > div:nth-child(2) > table td:first-child { width: 25px; }
.checkout-payments-panel > div:first-child { padding: 6px 10px; min-height: 29px; background: #f8fafc; }
.checkout-payments-panel > div:first-child svg { color: #0f172a !important; }
.checkout-payments-panel > div:last-child { justify-content: flex-end; padding: 5px 12px; min-height: 29px; background: #f8fafc; }
.checkout-payments-panel > div:last-child input { display: none; }
.checkout-payments-panel > div:last-child > span:last-child { color: #2563eb !important; font-size: 12px; }
/* Service table: exact 13-column structure from MÀN HÌNH HÓA ĐƠN.html. */
.checkout-services-panel table { table-layout: auto; width: 100%; }
.checkout-services-panel table th,
.checkout-services-panel table td { min-width: 0 !important; white-space: nowrap; padding: 5px 8px; font-size: 12px; }
.checkout-services-panel table th:first-child,
.checkout-services-panel table td:first-child { width: 25px !important; }
.checkout-service-title { padding: 6px 10px !important; min-height: 29px; }
.checkout-service-title svg,
.checkout-service-title i { color: #0f172a; }
/* Booking list: exact 5-column layout from the reference HTML. */
.checkout-bookings-heading { height: 29px; flex: 0 0 29px; padding: 6px 10px !important; background: #f8fafc; color: #000000D9; font-size: 12px; font-weight: 600; text-transform: none; }
.checkout-bookings-panel table { table-layout: fixed !important; width: 100%; border-collapse: collapse; }
.checkout-bookings-panel table th { padding: 6px 6px; background: #f8fafc; color: #000000D9 !important; font-size: 12px; font-weight: 600; text-transform: none; white-space: nowrap; }
.checkout-bookings-panel table td { padding: 6px 6px; font-size: 12px; border-bottom: 1px solid #cbd5e1; white-space: nowrap; overflow: hidden; }
.checkout-bookings-panel table td:nth-child(3),
.checkout-bookings-panel table td:nth-child(3) > span { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.checkout-bookings-panel table th:first-child,
.checkout-bookings-panel table td:first-child { width: 25px !important; }
.checkout-bookings-panel table tr:hover { background: #f1f5f9; }
/* Header: same 380px search/filter cluster and right actions as the reference. */
.checkout-header { height: 45px; padding: 8px 16px !important; }
.checkout-header > div:first-child { flex: 0 0 390px; width: 390px; max-width: 390px; }
.checkout-header > div:first-child > div:first-child { flex: 0 0 282px; width: 282px; }
.checkout-register-filter select { width: 108px; height: 28px; }
.checkout-header > div:last-child { gap: 12px; }
.checkout-header > div:last-child label { font-size: 12px; font-weight: 600; }
.checkout-registration-button { height: 28px; min-width: 107px; font-weight: 600; }
/* Reference layout: header is a separate full-width row; action sidebar starts below it. */
.checkout-shell { display: block !important; position: relative; }
.checkout-main { width: calc(100% - 170px); height: 100%; margin-right: 170px; }
.checkout-header { width: calc(100% + 170px); position: relative; z-index: 20; }
.checkout-actions { position: absolute !important; top: 45px; right: 0; bottom: 0; width: 170px !important; min-width: 170px; height: auto; z-index: 30; border-radius: 0 !important; }
.checkout-actions > button:first-child { display: none; }
/* Final header/sidebar dimensions copied from the reference HTML tokens. */
.checkout-header { height: 45px !important; min-height: 45px !important; padding: 8px 16px !important; background: #ffffff; border-bottom: 1px solid #cbd5e1; }
.checkout-header input[type="text"] { height: 28px; padding: 5px 10px 5px 30px; border: 1px solid #cbd5e1; border-radius: 4px; font-size: 12px; }
.checkout-filter-select { height: 28px !important; padding-top: 5px !important; padding-bottom: 5px !important; border-radius: 4px !important; }
.checkout-registration-button { height: 28px !important; padding: 5px 10px !important; border-radius: 4px !important; font-size: 12px; }
.checkout-actions { top: 48px !important; right: 2px !important; bottom: 0 !important; width: 170px !important; min-width: 170px !important; padding: 8px !important; background: #1e293b !important; border: 1px solid #475569 !important; border-radius: 6px !important; box-shadow: -2px 0 8px rgba(0,0,0,.15); overflow-x: hidden; overflow-y: auto; }
.checkout-actions .checkout-action-menu { padding-top: 0 !important; gap: 8px !important; }
.checkout-actions .checkout-action-menu > div { padding: 2px 0; border-bottom: 1px solid #334155; }
.checkout-actions .checkout-action-menu > div:last-child { border-bottom: 0; }
.checkout-actions .menu-title { font-size: 12px; color: #94a3b8; padding: 4px 8px 2px; }
.checkout-actions button { border-radius: 4px; }
/* Correct 3-column grid: header spans all columns, sidebar occupies column 3 below it. */
.checkout-shell { display: grid !important; grid-template-columns: minmax(410px, 430px) minmax(0, 1fr) 170px; grid-template-rows: 45px minmax(0, 1fr); width: 100%; height: calc(100vh - 48px); min-width: 1024px; }
.checkout-main { display: contents !important; width: auto !important; height: auto !important; margin: 0 !important; }
.checkout-header { grid-column: 1 / 4; grid-row: 1; width: auto !important; height: 45px !important; min-width: 0; }
.checkout-left-pane { grid-column: 1; grid-row: 2; min-width: 0; }
.checkout-billing-pane { grid-column: 2; grid-row: 2; min-width: 0; }
.checkout-actions { position: static !important; grid-column: 3; grid-row: 2; align-self: stretch; width: auto !important; min-width: 0 !important; height: calc(100% - 3px); margin: 3px 2px 0 0; }
/* Registration/Folio panels copied from the reference sidebar-detail sections. */
.checkout-info-panel { background: #f8fafc !important; font-size: 12px; }
.checkout-services-panel tbody td:nth-child(9) span,
.checkout-payments-panel tbody td:nth-child(7) span { background: transparent !important; color: inherit !important; border-radius: 0 !important; }
.checkout-services-panel tbody td:nth-child(9) span,
.checkout-payments-panel tbody td:nth-child(7) span { background: transparent !important; color: inherit !important; border-radius: 0 !important; }
.checkout-actions [data-action="add-deposit"] span { font-size: 0; }
.checkout-actions [data-action="add-deposit"] span::after { content: 'Thanh Toán Trước'; font-size: 12px; }
.checkout-info-heading { height: auto; min-height: 24px; padding: 4px 8px !important; border-bottom: 0 !important; color: #000000D9; }
.checkout-info-title,
.checkout-folio-title { display: flex; align-items: center; gap: 5px; font-size: 12px; font-weight: 600; color: #000000D9; text-transform: none; }
.checkout-info-title i,
.checkout-folio-title i { color: #000000D9; }
.checkout-info-panel > div:nth-child(2) { padding: 5px 8px !important; gap: 3px 6px; }
.checkout-info-panel > div:nth-child(2) label { font-size: 12px; color: #64748b; display: block; }
.checkout-info-panel > div:nth-child(2) span { font-size: 12px; font-weight: 600; color: #0f172a; }
.checkout-info-panel > div:nth-child(2) textarea { min-height: 32px; height: 36px; padding: 3px 6px; font-size: 12px; border: 1px solid #cbd5e1; border-radius: 4px; }
.checkout-info-panel > div:nth-child(2) label i { margin-right: 3px; }
.checkout-folio-section { padding: 4px 8px !important; background: #f8fafc; border-top: 1px solid #cbd5e1; }
.checkout-folio-title { margin-bottom: 2px; }
.checkout-folio-section > div:last-child { gap: 4px; }
.checkout-folio-card { height: 38px !important; padding: 3px 6px !important; background: #ffffff; border: 1px solid #cbd5e1; border-radius: 4px; }
.checkout-folio-card.active { background: #cbd5e1 !important; border-color: #475569 !important; }
.checkout-folio-card div:first-child { font-size: 12px; font-weight: 700; color: #0f172a; }
.checkout-folio-card div:last-child { font-size: 15px; font-weight: 700; line-height: 1; text-align: right; color: #2563eb; }
.checkout-folio-card:first-child div:last-child { color: #ef4444; }
/* Filter popup matching .filter-dropdown in MÀN HÌNH HÓA ĐƠN.html. */
.checkout-register-filter { position: relative !important; }
.checkout-filter-dropdown { position: absolute; top: 40px; left: 0; width: 380px; padding: 10px; background: #fff; border: 1px solid #cbd5e1; border-radius: 8px; box-shadow: 0 10px 25px rgba(0,0,0,.15); z-index: 1000; }
.checkout-filter-tabs { display: flex; border: 1px solid #cbd5e1; border-radius: 6px; overflow: hidden; margin-bottom: 10px; background: #f8fafc; }
.checkout-filter-tab { flex: 1; padding: 5px 0; border: 0; border-right: 1px solid #cbd5e1; background: transparent; color: #0f172a; font-size: 12px; font-weight: 600; }
.checkout-filter-tab:last-child { border-right: 0; }
.checkout-filter-tab.active { background: #2563eb; color: #fff; }
.checkout-filter-box { padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 6px; margin-bottom: 10px; }
.checkout-filter-box-title { margin-bottom: 4px; color: #0f172a; font-size: 12px; font-weight: 700; }
.checkout-filter-scope { width: 100%; height: 29px; margin-bottom: 8px; padding: 4px 8px; border: 1px solid #cbd5e1; border-radius: 4px; background: #fff; font-size: 12px; }
.checkout-filter-scope:disabled { opacity: .55; cursor: not-allowed; }
.checkout-filter-date-row { display: flex; flex-direction: column; gap: 6px; }
.checkout-filter-date-label { display: flex; align-items: center; gap: 6px; font-size: 12px; font-weight: 600; white-space: nowrap; }
.checkout-filter-date-inputs { display: flex; gap: 4px; }
.checkout-filter-date-wrap { display: flex; align-items: center; flex: 1; min-width: 0; padding: 3px 4px; border: 1px solid #cbd5e1; border-radius: 4px; background: #fff; }
.checkout-filter-date-wrap input { width: 100%; min-width: 0; height: 22px !important; padding: 0 !important; border: 0 !important; border-radius: 0 !important; font-size: 12px !important; }
.checkout-filter-date-wrap i { margin-left: 2px; color: #10b981; font-size: 12px; }
.checkout-filter-actions { display: flex; justify-content: flex-end; gap: 6px; padding-top: 8px; border-top: 1px solid #f1f5f9; }
.checkout-filter-actions button { padding: 4px 12px; border: 0; border-radius: 4px; background: #0088ff; color: #fff; font-size: 12px; font-weight: 600; cursor: pointer; transition: background-color 0.15s; }
.checkout-filter-actions button:hover { background: #0077e6; }
/* Match the sample: filter popup is anchored to the whole search-bar, not the button. */
.checkout-header > div:first-child { position: relative; }
.checkout-register-filter { position: static !important; }
.checkout-filter-dropdown { top: 40px; left: 0; width: 380px; }
.checkout-filter-button { height: 28px; min-width: 108px; justify-content: center; }
.checkout-filter-tabs { height: 34px; }
.checkout-filter-tab { height: 32px; }
/* Final pixel alignment with the supplied MÀN HÌNH HÓA ĐƠN.html search-bar. */
.checkout-header > div:first-child { flex: 0 0 380px !important; width: 380px !important; max-width: 380px !important; position: relative !important; }
.checkout-header > div:first-child > div:first-child { flex: 1 1 auto !important; width: auto !important; min-width: 0 !important; }
.checkout-header > div:first-child > div:first-child > input { height: 28px !important; padding: 5px 10px 5px 30px !important; font-size: 12px !important; }
.checkout-filter-button { flex: 0 0 auto !important; height: 28px !important; padding: 5px 10px !important; border-radius: 4px !important; font-size: 12px !important; }
.checkout-filter-dropdown { top: 40px !important; left: 0 !important; width: 380px !important; padding: 10px !important; border-radius: 8px !important; }
.checkout-filter-tabs { height: auto !important; margin-bottom: 10px !important; }
.checkout-filter-tab { height: auto !important; min-height: 32px !important; padding: 5px 0 !important; font-size: 12px !important; }
.checkout-filter-box { padding: 8px 10px !important; margin-bottom: 10px !important; }
.checkout-filter-scope { height: auto !important; padding: 4px 8px !important; margin-bottom: 8px !important; }
.checkout-filter-date-wrap input { height: auto !important; padding: 0 !important; font-size: 12px !important; }
.checkout-filter-date-wrap input:disabled { background: #f1f5f9; color: #94a3b8; cursor: not-allowed; }
.checkout-filter-date-wrap i:last-child { color: #64748b !important; font-size: 12px !important; }
.checkout-filter-actions button { padding: 4px 10px !important; font-size: 12px !important; }
/* Native date controls and the compact blue scope selector from the reference popup. */
.checkout-filter-scope { width: 136px !important; background: #2563eb !important; color: #fff !important; border-color: #2563eb !important; font-weight: 700; cursor: pointer; }
.checkout-filter-scope option { background: #fff; color: #0f172a; font-weight: 400; }
.checkout-filter-date-wrap { cursor: pointer; }
.checkout-filter-date-wrap input { cursor: pointer; color: #0f172a; }
/* Keep the reference green calendar/copy icons and hide the duplicate native date icon. */
.checkout-filter-date-wrap input[type="date"]::-webkit-calendar-picker-indicator { opacity: 0 !important; width: 0 !important; margin: 0 !important; padding: 0 !important; }
.checkout-filter-date-wrap input[type="date"] { appearance: none; -webkit-appearance: none; }
.checkout-filter-date-wrap i.fa-copy { cursor: pointer; }
.checkout-selected-row {
  background-color: #e0f2fe !important;
}
.checkout-selected-row,
.checkout-selected-row * {
  color: #000000D9 !important;
}
.checkout-shell,
.checkout-shell input,
.checkout-shell select,
.checkout-shell textarea,
.checkout-shell button,
.checkout-shell table { font-family: Roboto, Arial, sans-serif; }
</style>
