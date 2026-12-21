<script setup>
import { ref, computed, onMounted, onBeforeUnmount, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { frontdeskModulePath } from '@/utils/module-route'
import { fetchBookings, checkInRoomWithConfirmations, undoCheckInRoom, cancelBookingRoom, fetchSystemDate } from '@/services/booking-service'
import { isArrivedRoom, isPendingDepartureRoom } from './departure-rooms'
import { ROOM_STATUS_ICON_MAP, roomService } from '@/services/room-service'
import { useUiStore } from '@/stores/ui-store'
import { useRoomStore } from '@/stores/room-store'
import { useAuthStore } from '@/stores/auth-store'
import { t } from '@/utils/i18n'
import LoadingOverlay from '@/components/LoadingOverlay.vue'
import RoomIcon from '@/components/RoomIcon.vue'
import SingleDatePicker from '@/components/SingleDatePicker.vue'

const uiStore = useUiStore()
const roomStore = useRoomStore()
const authStore = useAuthStore()

let pmsBc = null
if (typeof BroadcastChannel !== 'undefined') {
  pmsBc = new BroadcastChannel('pms-room-updates')
}

const props = defineProps({
  initialDate: {
    type: String,
    default: ''
  },
  currentModule: {
    type: String,
    default: 'reservation'
  },
  displayMode: {
    type: String,
    default: 'arrivals'
  }
})

const route = useRoute()
const router = useRouter()
const isFrontDesk = computed(() => props.currentModule === 'frontdesk' || (typeof route?.path === 'string' && route.path.startsWith('/frontdesk')))
const isReservation = computed(() => !isFrontDesk.value && (props.currentModule === 'reservation' || (typeof route?.path === 'string' && route.path.startsWith('/reservation'))))
const isFutureView = computed(() => {
  const selected = normalizeDate(searchDate.value)
  const current = normalizeDate(systemDate.value || authStore.systemDate || '')
  return Boolean(selected && current && selected > current)
})
const isReadOnlyModule = computed(() => isReservation.value || props.currentModule === 'housekeeping' || isFutureView.value)
const isArrivalMode = computed(() => props.displayMode === 'arrivals' || !props.displayMode)
const isDepartureMode = computed(() => props.displayMode === 'departures')
const isOccupiedMode = computed(() => props.displayMode === 'occupied')
const systemDate = ref('')
const canCancelCheckIn = ref(false)
const canUndoForDate = computed(() => {
  const isToday = !systemDate.value || !searchDate.value || normalizeDate(searchDate.value) === normalizeDate(systemDate.value)
  return isArrivalMode.value && isFrontDesk.value && canCancelCheckIn.value && isToday
})

// State
const bookings = ref([])
const loading = ref(false)
const searchQuery = ref('')
const searchDate = ref(props.initialDate || authStore.systemDate || localStorage.getItem('pms_system_date') || '')
const dateInputRef = ref(null)

watch(() => props.initialDate, (newVal) => {
  if (newVal) {
    searchDate.value = newVal
  }
}, { immediate: true })

const selectedRooms = ref([]) // Holds ids of selected rooms
const collapsedBookings = ref({}) // Booking ID -> collapsed status

const normalizeDate = (value) => {
  if (!value) return ''
  const valueString = String(value)
  if (/^\d{4}-\d{2}-\d{2}$/.test(valueString)) return valueString

  const parsed = new Date(value)
  if (!Number.isNaN(parsed.getTime())) {
    const pmsDate = /Z$/i.test(valueString)
      ? new Date(parsed.getTime() + (7 * 60 * 60 * 1000))
      : parsed
    const year = /Z$/i.test(valueString) ? pmsDate.getUTCFullYear() : pmsDate.getFullYear()
    const monthValue = /Z$/i.test(valueString) ? pmsDate.getUTCMonth() + 1 : pmsDate.getMonth() + 1
    const dayValue = /Z$/i.test(valueString) ? pmsDate.getUTCDate() : pmsDate.getDate()
    const month = String(monthValue).padStart(2, '0')
    const day = String(dayValue).padStart(2, '0')
    return `${year}-${month}-${day}`
  }

  const match = valueString.match(/\d{4}-\d{2}-\d{2}/)
  return match ? match[0] : ''
}

const isRoomInhouseOnDate = (room, date) => {
  const selected = normalizeDate(date)
  const arrival = normalizeDate(room?.arrival_date)
  const departure = normalizeDate(room?.departure_date)
  const isOvernightStay = selected && arrival && departure && arrival <= selected && departure > selected
  // Day-use chỉ được coi là đang ở trong chính ngày đến/đi và chỉ khi chưa checkout.
  const isActiveDayUse = Number(room?.status) === 1
    && Boolean(room?.is_day_use)
    && selected === arrival
    && selected === departure
  return Boolean(isOvernightStay || isActiveDayUse)
}

// Fetch system date on mount if initialDate not provided
const fetchSysDate = async () => {
  try {
    const res = await fetchSystemDate()
    const resolvedDate = res.data?.data?.system_date || res.data?.system_date || ''
    if (resolvedDate) {
      systemDate.value = resolvedDate
      authStore.setSystemDate(resolvedDate)
    }
    if (props.initialDate) {
      searchDate.value = props.initialDate
    } else if (resolvedDate) {
      searchDate.value = resolvedDate
    }
  } catch (err) {
    console.error('fetchSysDate error:', err)
  }
}


// Fetch bookings from database
const loadBookings = async () => {
  loading.value = true
  selectedRooms.value = [] // Reset selection on reload
  try {
    const res = await fetchBookings({
      arrival_date: searchDate.value,
      // Dòng 392: phòng đi gồm cả phòng chưa nhận có ngày đến = ngày đi (status 0)
      status: isDepartureMode.value ? '0,1,2' : isOccupiedMode.value ? (isFutureView.value ? '0,1' : '1') : '0,1,2',
      ...(isDepartureMode.value ? { list_mode: 'departures' } : isOccupiedMode.value ? { list_mode: 'inhouse' } : {}),
      ...(isFutureView.value ? { projected: true } : {}),
      with_billing: true,
      stay_only: true,
      // Dòng 540 (note 26/11): loại đăng ký có tình trạng không ảnh hưởng phòng (is_availability = 0)
      affects_availability: true
    })
    if (res.data && res.data.success !== false) {
      bookings.value = res.data.data || []
    } else {
      bookings.value = []
    }
  } catch (err) {
    console.error('loadBookings error:', err)
    uiStore.showToast('Không thể tải danh sách đặt phòng.', 'error')
    bookings.value = []
  } finally {
    loading.value = false
  }
}

// Format date display in local timezone
function formatDateDisplay(dateInput) {
  if (!dateInput) return ''
  if (typeof dateInput === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(dateInput)) {
    const parts = dateInput.split('-')
    return `${parts[2]}/${parts[1]}/${parts[0]}`
  }
  const d = new Date(dateInput)
  if (isNaN(d.getTime())) return dateInput
  const day = String(d.getDate()).padStart(2, '0')
  const month = String(d.getMonth() + 1).padStart(2, '0')
  const year = d.getFullYear()
  return `${day}/${month}/${year}`
}

function triggerDatePicker() {
  if (dateInputRef.value) {
    if (typeof dateInputRef.value.showPicker === 'function') {
      dateInputRef.value.showPicker()
    } else {
      dateInputRef.value.click()
    }
  }
}

// Search and filtering
const filteredBookings = computed(() => {
  if (!searchQuery.value) return bookings.value
  const q = searchQuery.value.toLowerCase().trim()
  return bookings.value.filter(booking => {
    const matchesCode = (booking.booking_code || '').toLowerCase().includes(q)
    const matchesName = (booking.booking_name || '').toLowerCase().includes(q)
    const matchesContact = (booking.contact_name || '').toLowerCase().includes(q)
    const matchesCompany = (booking.company?.name || '').toLowerCase().includes(q)
    const matchesRoom = booking.booking_rooms?.some(room => 
      (room.room_number || '').toLowerCase().includes(q) ||
      room.guests?.some(g => {
        const guestObj = g.guest || g
        const name = guestObj.full_name || `${guestObj.first_name || ''} ${guestObj.last_name || ''}`
        return name.toLowerCase().includes(q)
      })
    )
    return matchesCode || matchesName || matchesContact || matchesCompany || matchesRoom
  })
})

// Section 1: PHÒNG CHƯA ĐẾN (booking_room status === 0)
const chuaDenBookings = computed(() => {
  return filteredBookings.value.map(booking => {
    const pendingRooms = (booking.booking_rooms || []).filter(room => {
      if (isDepartureMode.value) {
        if (isFutureView.value) {
          // Xem tương lai: phòng dự kiến đi là phòng có ngày đi đúng ngày xem, gồm cả phòng
          // đang ở hiện tại (đã check-in) lẫn phòng đặt trước chưa check-in.
          return [0, 1].includes(Number(room.status))
            && normalizeDate(room.departure_date) === normalizeDate(searchDate.value)
        }
        return isPendingDepartureRoom(room, searchDate.value, normalizeDate)
      }
      if (!isArrivalMode.value) return false
      const roomArrival = normalizeDate(room.arrival_date || room.actual_arrival_date)
      return Number(room.status) === 0 && roomArrival === normalizeDate(searchDate.value)
    })
    if (pendingRooms.length === 0) return null
    return {
      ...booking,
      booking_rooms: pendingRooms
    }
  }).filter(b => b !== null)
})

const chuaDenRoomsCount = computed(() => {
  return chuaDenBookings.value.reduce((sum, b) => sum + b.booking_rooms.length, 0)
})

// Section 2: PHÒNG ĐÃ ĐẾN (booking_room status === 1)
// Chỉ hiển thị phòng có arrival_date = ngày đang xem (không hiển thị phòng check-in từ ngày trước)
const daDenBookings = computed(() => {
  return filteredBookings.value.map(booking => {
    const checkedInRooms = (booking.booking_rooms || []).filter(room => {
      if (isDepartureMode.value) {
        // “Đã trả” thuộc ngày trả thực tế; dữ liệu cũ chưa lưu CheckoutDate
        // giữ tương thích bằng ngày đi kế hoạch.
        const checkoutDate = normalizeDate(room.CheckoutDate || room.checkout_date || room.departure_date)
        return Number(room.status) === 2 && checkoutDate === normalizeDate(searchDate.value)
      }
      if (isOccupiedMode.value) {
        if (isFutureView.value) {
          // Xem tương lai: dự kiến ở gồm phòng đặt trước chưa check-in và phòng đang ở hiện tại
          // còn ở qua ngày xem (note 30/10: trước đây thiếu phòng đang ở).
          return [0, 1].includes(Number(room.status)) && isRoomInhouseOnDate(room, searchDate.value)
        }
        // Như legacy sp_178 (ngày xem nằm trong khoảng ngày đến - ngày đi) và thẻ Đang ở:
        // phòng đi hôm nay nhưng chưa check out vẫn đang lưu trú.
        if (Number(room.status) !== 1) return false
        const viewDate = normalizeDate(searchDate.value)
        const departsToday = normalizeDate(room.departure_date) === viewDate
          && normalizeDate(room.arrival_date || room.actual_arrival_date) <= viewDate
        return departsToday || isRoomInhouseOnDate(room, searchDate.value)
      }
      return isArrivedRoom(room, searchDate.value, normalizeDate)
    })
    if (checkedInRooms.length === 0) return null
    return {
      ...booking,
      booking_rooms: checkedInRooms
    }
  }).filter(b => b !== null)
})

const daDenRoomsCount = computed(() => {
  return daDenBookings.value.reduce((sum, b) => sum + b.booking_rooms.length, 0)
})

const pendingInvoiceSelectionCount = computed(() => chuaDenBookings.value.reduce((sum, booking) => (
  sum + booking.booking_rooms.filter(room => selectedRooms.value.includes(room.id)).length
), 0))

// Collapsible logic
function toggleCollapse(bookingId) {
  collapsedBookings.value[bookingId] = !collapsedBookings.value[bookingId]
}

// Checkbox selection helper functions
function isRoomSelected(roomId) {
  return selectedRooms.value.includes(roomId)
}

function toggleSelectRoom(roomId) {
  if (isRoomSelected(roomId)) {
    selectedRooms.value = selectedRooms.value.filter(id => id !== roomId)
  } else {
    selectedRooms.value.push(roomId)
  }
}

function isBookingAllSelected(booking, sectionList) {
  const list = sectionList.find(b => b.id === booking.id)
  if (!list || !list.booking_rooms.length) return false
  return list.booking_rooms.every(r => selectedRooms.value.includes(r.id))
}

function isBookingPartiallySelected(booking, sectionList) {
  const list = sectionList.find(b => b.id === booking.id)
  if (!list || !list.booking_rooms.length) return false
  const selectedCount = list.booking_rooms.filter(r => selectedRooms.value.includes(r.id)).length
  return selectedCount > 0 && selectedCount < list.booking_rooms.length
}

function toggleSelectBooking(booking, sectionList) {
  const list = sectionList.find(b => b.id === booking.id)
  if (!list) return

  const allSelected = isBookingAllSelected(booking, sectionList)
  if (allSelected) {
    // Deselect all rooms of this booking in this section
    const roomIds = list.booking_rooms.map(r => r.id)
    selectedRooms.value = selectedRooms.value.filter(id => !roomIds.includes(id))
  } else {
    // Select all rooms of this booking in this section
    list.booking_rooms.forEach(r => {
      if (!selectedRooms.value.includes(r.id)) {
        selectedRooms.value.push(r.id)
      }
    })
  }
}

function isSectionAllSelected(sectionList) {
  if (!sectionList.length) return false
  return sectionList.every(b => b.booking_rooms.every(r => selectedRooms.value.includes(r.id)))
}

function toggleSelectSection(sectionList) {
  const allSelected = isSectionAllSelected(sectionList)
  sectionList.forEach(b => {
    b.booking_rooms.forEach(r => {
      if (allSelected) {
        selectedRooms.value = selectedRooms.value.filter(id => id !== r.id)
      } else {
        if (!selectedRooms.value.includes(r.id)) {
          selectedRooms.value.push(r.id)
        }
      }
    })
  })
}

// Active room checkin-specific selections count
const pendingSelectedCount = computed(() => {
  let count = 0
  chuaDenBookings.value.forEach(b => {
    b.booking_rooms.forEach(r => {
      if (selectedRooms.value.includes(r.id)) count++
    })
  })
  return count
})

// Phòng đã trả vẫn hiện ở "Phòng đã đến" nhưng không còn hủy nhận phòng được.
const isCheckedOutArrival = (room) => isArrivalMode.value && Number(room.status) === 2

const checkedInSelectedCount = computed(() => {
  let count = 0
  daDenBookings.value.forEach(b => {
    b.booking_rooms.forEach(r => {
      if (selectedRooms.value.includes(r.id) && !isCheckedOutArrival(r)) count++
    })
  })
  return count
})

// Check-in action (Nhận phòng)
const handleCheckIn = async () => {
  if (!isFrontDesk.value) return
  if (pendingSelectedCount.value === 0) return

  const selectedRoomsToProcess = []
  chuaDenBookings.value.forEach(b => {
    b.booking_rooms.forEach(r => {
      if (selectedRooms.value.includes(r.id)) {
        selectedRoomsToProcess.push({ bookingId: b.id, roomId: r.id, roomNumber: r.room_number })
      }
    })
  })

  const unassigned = selectedRoomsToProcess.filter(item => !item.roomNumber)
  if (unassigned.length > 0) {
    uiStore.showToast('Có phòng chưa được gán số phòng. Vui lòng gán số phòng trước khi giao phòng!', 'warning')
    return
  }

  const confirmed = await uiStore.confirm({
    title: 'Xác nhận nhận phòng',
    message: `Bạn có chắc chắn muốn nhận phòng cho ${selectedRoomsToProcess.length} phòng đã chọn không?`,
    confirmText: 'Nhận phòng',
    cancelText: 'Hủy'
  })
  if (!confirmed) return

  loading.value = true
  let successCount = 0
  const errorGroups = new Map()
  const escapeRegExp = value => String(value || '').replace(/[.*+?^${}()|[\]\\]/g, '\\$&')
  const addCheckinError = (item, message) => {
    const roomNumber = String(item.roomNumber || 'chưa gán').trim()
    let normalized = String(message || 'Lỗi không xác định').trim()
    if (roomNumber !== 'chưa gán') {
      const roomPattern = escapeRegExp(roomNumber)
      // API messages already contain the room number. Remove an old client
      // prefix and replace the number with a group marker so equal warnings
      // across selected rooms become one concise toast.
      normalized = normalized
        .replace(new RegExp(`^Phòng\\s+${roomPattern}\\s*:\\s*`, 'iu'), '')
        .replace(new RegExp(`^Phòng\\s+${roomPattern}(?=\\s|$)`, 'iu'), 'Phòng {rooms}')
    }
    if (!normalized.includes('{rooms}')) normalized = `Phòng {rooms}: ${normalized}`

    const group = errorGroups.get(normalized) || { rooms: [], template: normalized }
    if (!group.rooms.includes(roomNumber)) group.rooms.push(roomNumber)
    errorGroups.set(normalized, group)
  }

  for (const item of selectedRoomsToProcess) {
    try {
      const res = await checkInRoomWithConfirmations(item.bookingId, item.roomId, {
        roomNumber: item.roomNumber,
        confirm: options => uiStore.confirm(options),
      })
      if (!res) continue
      if (res?.data && res.data.success !== false && !res.data.needs_confirmation) {
        successCount++
      } else {
        addCheckinError(item, res.data?.message)
      }
    } catch (err) {
      console.error(err)
      const msg = err.response?.data?.message || 'Lỗi kết nối máy chủ'
      addCheckinError(item, msg)
    }
  }

  // Reload room status, stats & bookings
  await roomStore.fetchRooms({ silent: true })
  await roomStore.fetchStats(searchDate.value)
  await loadBookings()
  if (pmsBc) pmsBc.postMessage('rooms-updated')

  if (successCount > 0) {
    uiStore.showToast(`Đã nhận phòng thành công cho ${successCount} phòng!`, 'success')
  }
  if (errorGroups.size > 0) {
    errorGroups.forEach(group => {
      uiStore.showToast(group.template.replace('{rooms}', group.rooms.join(', ')), 'error')
    })
  }
}

// Undo Check-in Modal State (3 Nút: Đóng / Dơ / Có) đồng bộ với Sơ đồ phòng
const showUndoCheckinModal = ref(false)
const undoCheckinLoading = ref(false)
const selectedUndoRooms = ref([])

const handleUndoCheckIn = () => {
  if (!canUndoForDate.value) return
  if (checkedInSelectedCount.value === 0) return

  const selectedRoomsToProcess = []
  daDenBookings.value.forEach(b => {
    b.booking_rooms.forEach(r => {
      if (selectedRooms.value.includes(r.id) && !isCheckedOutArrival(r)) {
        selectedRoomsToProcess.push({ bookingId: b.id, roomId: r.id, roomNumber: r.room_number })
      }
    })
  })

  if (selectedRoomsToProcess.length === 0) return

  selectedUndoRooms.value = selectedRoomsToProcess
  showUndoCheckinModal.value = true
}

const closeUndoCheckinModal = () => {
  if (undoCheckinLoading.value) return
  showUndoCheckinModal.value = false
  selectedUndoRooms.value = []
}

const executeUndoCheckIn = async (mode = 'clean') => {
  if (selectedUndoRooms.value.length === 0) return
  undoCheckinLoading.value = true

  let successCount = 0
  let errorMessages = []
  const statusCode = mode === 'dirty' ? 'vacant_dirty' : 'vacant_clean'

  for (const item of selectedUndoRooms.value) {
    try {
      const res = await undoCheckInRoom(item.bookingId, item.roomId, {
        current_module: 'frontdesk',
        room_status_code: statusCode,
      })
      if (res.data && res.data.success !== false) {
        successCount++
      } else {
        errorMessages.push(`Phòng ${item.roomNumber || 'chưa gán'}: ${res.data?.message || 'Lỗi không xác định'}`)
      }
    } catch (err) {
      console.error(err)
      const msg = err.response?.data?.message || 'Lỗi kết nối máy chủ'
      errorMessages.push(`Phòng ${item.roomNumber || 'chưa gán'}: ${msg}`)
    }
  }

  undoCheckinLoading.value = false
  closeUndoCheckinModal()
  selectedRooms.value = []

  // Reload room status, stats & bookings
  await roomStore.fetchRooms({ silent: true })
  await roomStore.fetchStats(searchDate.value)
  await loadBookings()
  if (pmsBc) pmsBc.postMessage('rooms-updated')

  if (successCount > 0) {
    if (mode === 'dirty') {
      uiStore.showToast(`Hủy nhận phòng và chuyển sang phòng Dơ cho ${successCount} phòng thành công!`, 'success')
    } else {
      uiStore.showToast(`Hủy nhận phòng và chuyển sang phòng Chờ kiểm tra cho ${successCount} phòng thành công!`, 'success')
    }
  }
  if (errorMessages.length > 0) {
    errorMessages.forEach(msg => {
      uiStore.showToast(msg, 'error')
    })
  }
}

// Cancel Selected Rooms action (Hủy đặt phòng hàng loạt)
const handleCancelSelected = async () => {
  if (pendingSelectedCount.value === 0) return

  const selectedRoomsToProcess = []
  chuaDenBookings.value.forEach(b => {
    b.booking_rooms.forEach(r => {
      if (selectedRooms.value.includes(r.id)) {
        selectedRoomsToProcess.push({ bookingId: b.id, roomId: r.id, roomNumber: r.room_number })
      }
    })
  })

  const confirmed = await uiStore.confirm({
    title: 'Xác nhận hủy đặt phòng',
    message: `Bạn có chắc chắn muốn hủy đặt phòng cho ${selectedRoomsToProcess.length} phòng đã chọn?`,
    confirmText: 'Hủy đặt phòng',
    cancelText: 'Hủy'
  })
  if (!confirmed) return

  loading.value = true
  let successCount = 0
  let errorMessages = []

  for (const item of selectedRoomsToProcess) {
    try {
      const res = await cancelBookingRoom(item.bookingId, item.roomId, { current_module: 'reservation' })
      if (res.data && res.data.success !== false) {
        successCount++
      } else {
        errorMessages.push(`Phòng ${item.roomNumber || 'chưa gán'}: ${res.data?.message || 'Lỗi khi hủy phòng'}`)
      }
    } catch (err) {
      console.error(err)
      const msg = err.response?.data?.message || 'Lỗi kết nối máy chủ'
      errorMessages.push(`Phòng ${item.roomNumber || 'chưa gán'}: ${msg}`)
    }
  }

  await roomStore.fetchRooms({ silent: true })
  await roomStore.fetchStats(searchDate.value)
  await loadBookings()

  if (successCount > 0) {
    uiStore.showToast(`Đã hủy đặt phòng thành công cho ${successCount} phòng!`, 'success')
  }
  if (errorMessages.length > 0) {
    errorMessages.forEach(msg => uiStore.showToast(msg, 'error'))
  }
}

// Get room status icon name for assigned rooms
function getRoomStatusIcon(room) {
  if (!room || !room.room_number || room.room_number === '--') return null
  const physRoom = roomStore.rooms.find(r => String(r.room_number) === String(room.room_number)) || room.room
  if (!physRoom) return null
  const code = physRoom.room_status_code
  if (code && Object.prototype.hasOwnProperty.call(ROOM_STATUS_ICON_MAP, code)) {
    return ROOM_STATUS_ICON_MAP[code]
  }
  if (physRoom.status === 'dirty' || code?.includes('dirty') || physRoom.clean_status === 'dirty') return 'dirty'
  if (physRoom.status === 'checkout' || code === 'turndown') return 'checkout'
  if (physRoom.status === 'maintenance' || code === 'housekeeping') return 'housekeeping-service'
  if (physRoom.status === 'reserved' || code === 'vacant_priority') return 'priority'
  if (physRoom.status === 'dnd' || code === 'dnd') return 'dnd'
  if (physRoom.status === 'clean' || code === 'vacant_clean') return 'clean'
  if (code === 'ooo' || code === 'occupied_ooo') return 'ooo'
  if (code === 'oos') return 'oos'
  return null
}

function getRoomStatusIconClass(room) {
  const iconName = getRoomStatusIcon(room)
  if (iconName === 'ooo') return 'text-[#d97706]'
  if (iconName === 'oos') return 'text-[#059669]'
  if (iconName === 'dirty') return 'text-[#d97706]'
  if (iconName === 'clean') return 'text-slate-700'
  if (iconName === 'priority') return 'text-slate-600'
  if (iconName === 'dnd') return 'text-sky-500'
  return 'text-slate-600'
}

function getRoomStatusTooltip(room) {
  if (!room || !room.room_number || room.room_number === '--') return ''
  const physRoom = roomStore.rooms.find(r => String(r.room_number) === String(room.room_number)) || room.room
  if (!physRoom) return ''
  const statusLabels = {
    'vacant_ready': 'Sẵn sàng',
    'vacant_clean': 'Chờ kiểm tra (Sạch)',
    'vacant_dirty': 'Chưa dọn (Bẩn)',
    'turndown': 'Chưa dọn',
    'occupied_ready': 'Đang ở (Sẵn sàng)',
    'occupied_clean': 'Đang ở (Sạch)',
    'occupied_dirty': 'Đang ở (Bẩn)',
    'occupied_ooo': 'Phòng đang có khách & sửa chữa',
    'ooo': 'Phòng sửa chữa (OOO)',
    'oos': 'Phòng dịch vụ (OOS)',
    'housekeeping': 'Dịch vụ dọn phòng',
    'dnd': 'Không làm phiền (DND)',
    'vacant_priority': 'Phòng ưu tiên dọn',
  }
  return statusLabels[physRoom.room_status_code] || physRoom.status_label || physRoom.room_status_code || ''
}

// Get single primary guest name for display
function getRoomGuestName(room, booking) {
  if (room.guests && room.guests.length > 0) {
    const primaryGuestObj = room.guests.find(g => 
      g.is_primary === 1 || g.is_primary === true || 
      g.pivot?.is_primary === 1 || g.pivot?.is_primary === true
    )
    const target = primaryGuestObj ? (primaryGuestObj.guest || primaryGuestObj) : (room.guests[0].guest || room.guests[0])
    if (target.full_name && target.full_name.trim()) return target.full_name.trim()
    const fn = `${target.first_name || ''} ${target.last_name || ''}`.trim()
    if (fn) return fn
  }
  if (room.primary_guest_name && room.primary_guest_name.trim()) return room.primary_guest_name.trim()
  if (room.guest_name && room.guest_name.trim()) return room.guest_name.trim()
  return '-'
}

// Get occupancy counts (NL/EB/TE: Người lớn / Em bé / Trẻ em)
function getRoomOccupancyCounts(room) {
  if (!room) return { adults: 0, children: 0, babies: 0 }
  const toCount = value => Math.max(0, Number.parseInt(value, 10) || 0)
  const adults = (room.adults !== undefined && room.adults !== null && room.adults !== '')
    ? toCount(room.adults)
    : (room.guests?.length ? room.guests.filter(guest => Number(guest.status) !== 100).length : 1)

  // Chi tiết trẻ/em bé đang hoạt động là nguồn chuẩn khi đã có. Nếu chưa phát
  // sinh chi tiết, dùng số lượng đã đặt theo từng trường riêng của booking_room.
  // Tuyệt đối không dùng extra_bed_qty cho nhóm EB (em bé).
  const activeChildren = Array.isArray(room.children) && room.children.length > 0
    ? room.children.filter(child => Number(child.child_status) !== 100)
    : null
  const children = activeChildren !== null
    ? activeChildren.filter(child => child.age_group !== 'baby').length
    : (room.children_qty !== undefined && room.children_qty !== null && room.children_qty !== ''
        ? toCount(room.children_qty)
        : toCount(room.children))
  const babies = activeChildren !== null
    ? activeChildren.filter(child => child.age_group === 'baby').length
    : toCount(room.babies)

  return { adults, children, babies }
}

function getRoomOccupancyText(room) {
  if (!room) return '-'
  const { adults, children, babies } = getRoomOccupancyCounts(room)
  return `${adults}/${babies}/${children}`
}

function getBookingOccupancyText(booking) {
  if (!booking?.booking_rooms || booking.booking_rooms.length === 0) return '-'
  const totals = booking.booking_rooms.reduce((acc, r) => {
    const counts = getRoomOccupancyCounts(r)
    acc.adults += counts.adults
    acc.children += counts.children
    acc.babies += counts.babies
    return acc
  }, { adults: 0, children: 0, babies: 0 })
  return `${totals.adults}/${totals.babies}/${totals.children}`
}

// Get special requests text
function getRoomSpecialRequestsText(room) {
  if (!room) return '-'
  if (typeof room.special_requests === 'string' && room.special_requests.trim()) {
    return room.special_requests.trim()
  }
  const reqList = room.special_requests || room.specialRequests || room.special_request_types || []
  if (Array.isArray(reqList) && reqList.length > 0) {
    const names = reqList.map(r => r.special_request?.name || r.specialRequest?.name || r.name || r.note || '').filter(Boolean)
    if (names.length > 0) return names.join(', ')
  }
  return '-'
}

function getBookingSpecialRequestsText(booking) {
  if (!booking) return '-'
  if (typeof booking.special_requests === 'string' && booking.special_requests.trim()) {
    return booking.special_requests.trim()
  }
  if (Array.isArray(booking.special_requests) && booking.special_requests.length > 0) {
    const names = booking.special_requests.map(r => r.special_request?.name || r.specialRequest?.name || r.name || r.note || '').filter(Boolean)
    if (names.length > 0) return names.join(', ')
  }
  const roomReqs = (booking.booking_rooms || [])
    .map(r => getRoomSpecialRequestsText(r))
    .filter(t => t && t !== '-')
  if (roomReqs.length > 0) {
    return [...new Set(roomReqs)].join('; ')
  }
  return '-'
}

const activeBill = bill => Number(bill?.Edit ?? bill?.edit) !== 1 && ![3, 4].includes(Number(bill?.Status ?? bill?.status))

const billBelongsToFinancialRoom = (bill, roomId) => {
  const targetRoomId = bill?.RentalRoomId2 ?? bill?.rental_room_id2
  const hasTargetRoom = targetRoomId !== undefined
    && targetRoomId !== null
    && String(targetRoomId) !== ''
    && String(targetRoomId) !== '0'

  if (hasTargetRoom) return String(targetRoomId) === String(roomId)

  const sourceRoomId = bill?.RentalRoomId1 ?? bill?.rental_room_id1
  return sourceRoomId !== undefined
    && sourceRoomId !== null
    && String(sourceRoomId) !== ''
    && String(sourceRoomId) !== '0'
    && String(sourceRoomId) === String(roomId)
}

const roomFinancialSummary = (booking, room) => {
  const roomId = String(room?.id || '')
  const roomBills = [
    ...(room?.service_bills || room?.serviceBills || []),
    ...(room?.current_service_bills || room?.currentServiceBills || []),
    ...(booking?.master_service_bills || []).filter(bill => billBelongsToFinancialRoom(bill, roomId))
  ].filter((bill, index, bills) => (
    activeBill(bill)
    && billBelongsToFinancialRoom(bill, roomId)
    && !isMasterOwnedFinancialBill(bill, booking)
    && bills.findIndex(item => String(item.Ma || item.id) === String(bill.Ma || bill.id)) === index
  ))

  const linkedBillIds = new Set(roomBills.map(bill => String(bill.Ma || bill.id)))
  const postedServices = (room?.services || []).filter(service => (
    Number(service.is_posted ?? service.isPosted) === 1
    && (!service.service_bill_id || !linkedBillIds.has(String(service.service_bill_id)))
  ))
  const total = roomBills.reduce((sum, bill) => sum + (Number(bill.Amount ?? bill.amount) || 0), 0)
    + postedServices.reduce((sum, service) => sum + (Number(service.total_amount ?? service.totalAmount) || (Number(service.quantity || 1) * Number(service.rate || 0))), 0)
  const roomPayments = (booking?.payments || []).filter(payment => (
    Number(payment.edit_flag) === 0
    && !payment.deleted_at
    && String(payment.booking_room_id || '') === roomId
  ))
  const paidByPayments = roomPayments.reduce((sum, payment) => sum + (Number(payment.amount) || 0), 0)
  const paidByBills = roomBills.filter(bill => Number(bill.Status ?? bill.status) === 2 || bill.PaymentID || bill.PaymentId || bill.payment_id)
    .reduce((sum, bill) => sum + (Number(bill.Amount ?? bill.amount) || 0), 0)
  const paid = Math.min(total, Math.max(paidByPayments, paidByBills))
  return { total, paid, unpaid: Math.max(0, total - paid) }
}

const bookingFinancialSummary = booking => {
  const masterBills = [
    ...(booking?.master_service_bills || []),
    ...(booking?.service_bills || [])
  ].filter((bill, index, bills) => (
    activeBill(bill)
    && isMasterOwnedFinancialBill(bill, booking)
    && bills.findIndex(item => String(item.Ma || item.id) === String(bill.Ma || bill.id)) === index
  ))
  const masterTotal = masterBills.reduce((sum, bill) => sum + (Number(bill.Amount ?? bill.amount) || 0), 0)
  const masterPaidByBills = masterBills
    .filter(bill => Number(bill.Status ?? bill.status) === 2 || bill.PaymentID || bill.PaymentId || bill.payment_id)
    .reduce((sum, bill) => sum + (Number(bill.Amount ?? bill.amount) || 0), 0)
  const masterPaidByPayments = (booking?.payments || [])
    .filter(payment => (
      Number(payment.edit_flag) === 0
      && !payment.deleted_at
      && !payment.booking_room_id
    ))
    .reduce((sum, payment) => sum + (Number(payment.amount) || 0), 0)
  const masterPaid = Math.min(masterTotal, Math.max(masterPaidByPayments, masterPaidByBills))

  return {
    total: masterTotal,
    paid: masterPaid,
    unpaid: Math.max(0, masterTotal - masterPaid),
  }
}

const formatMoney = value => new Intl.NumberFormat('vi-VN').format(Math.round(Number(value) || 0))

const isMasterOwnedFinancialBill = (bill, booking) => {
  const billId = bill?.Ma ?? bill?.id
  const hasCurrentRoomFolio = bill?.RentalRoomId2 !== undefined
    && bill?.RentalRoomId2 !== null
    && String(bill.RentalRoomId2) !== ''
    && String(bill.RentalRoomId2) !== '0'
  const masterBills = booking?.master_service_bills || []
  const existsInMasterFolio = billId !== undefined
    && billId !== null
    && masterBills.some(masterBill => String(masterBill?.Ma ?? masterBill?.id) === String(billId))

  if (existsInMasterFolio && !hasCurrentRoomFolio) return true

  return !hasCurrentRoomFolio
    && booking?.id !== undefined
    && booking?.id !== null
    && String(bill?.RegisterID2 ?? bill?.RegisterId2 ?? '') === String(booking.id)
}

function openBooking(booking) {
  if (!booking?.booking_code || props.currentModule === 'housekeeping') return
  router.push({
    path: props.currentModule === 'frontdesk' ? frontdeskModulePath(route.path) : '/reservation',
    query: { tab: 'create-res', bookingCode: booking.booking_code }
  })
}

function openInvoiceFromPending() {
  if (!isFrontDesk.value || !isDepartureMode.value || pendingInvoiceSelectionCount.value === 0) return

  const selectedBooking = chuaDenBookings.value.find(booking => (
    booking.booking_rooms.some(room => selectedRooms.value.includes(room.id))
  ))
  if (!selectedBooking?.booking_code) return

  const selectedRoomsInBooking = selectedBooking.booking_rooms.filter(room => selectedRooms.value.includes(room.id))
  const isWholeBookingSelected = selectedRoomsInBooking.length === selectedBooking.booking_rooms.length
  router.push({
    path: frontdeskModulePath(route.path),
    query: {
      tab: 'checkout',
      bookingCode: selectedBooking.booking_code,
      ...(isWholeBookingSelected ? {} : { roomId: selectedRoomsInBooking[0]?.id })
    }
  })
}

function handleGlobalKeydown(e) {
  if (e.key === 'Escape' || e.key === 'Esc') {
    if (showUndoCheckinModal.value) {
      closeUndoCheckinModal()
    }
  }
}

// Lifecycle hooks
onMounted(async () => {
  window.addEventListener('keydown', handleGlobalKeydown)
  await fetchSysDate()
  await loadPermissions()
  if (roomStore.rooms.length === 0) {
    await roomStore.fetchRooms({ silent: true })
  }
  await roomStore.fetchStats(searchDate.value)
  await loadBookings()
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', handleGlobalKeydown)
})

async function loadPermissions() {
  if (!isFrontDesk.value) {
    canCancelCheckIn.value = false
    return
  }
  try {
    const response = await roomService.getRoomStatusPermission('frontdesk')
    canCancelCheckIn.value = response?.data?.can_cancel_checkin === true
  } catch {
    canCancelCheckIn.value = false
  }
}

watch([() => props.currentModule, isFrontDesk], loadPermissions)

watch(searchDate, async () => {
  await roomStore.fetchStats(searchDate.value)
  await loadBookings()
})

watch(() => props.displayMode, async () => {
  await loadBookings()
})
</script>

<template>
  <div class="bg-[#f8fafc] flex flex-col h-full relative select-none">
    <LoadingOverlay :show="loading" />

    <!-- Top Action & Search Bar -->
    <div class="bg-white border-b border-slate-200 px-6 py-3 flex items-center justify-between gap-4 shrink-0 shadow-xs">
      <!-- Left: Date Picker -->
      <div class="flex items-center gap-3">
        <div class="w-[145px]">
          <SingleDatePicker
            v-model="searchDate"
            :start-date="systemDate || searchDate"
            placeholder="dd/mm/yyyy"
            four-digit-year
            input-class="!h-8"
          />
        </div>
        <span class="text-xs text-slate-400 font-semibold">Ngày hệ thống hiện tại</span>
      </div>

      <!-- Right: Search Bar -->
      <div class="relative w-80">
        <span class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
          <svg class="h-4.5 w-4.5 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
            <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
          </svg>
        </span>
        <input
          v-model="searchQuery"
          type="text"
          placeholder="Tìm tên khách, mã ĐK, phòng..."
          class="block w-full pl-9 pr-8 h-8 border border-slate-200 rounded-lg bg-white text-xs font-normal text-[#000000D9] placeholder:text-[#A8B0BF] focus:outline-none focus:ring-1 focus:ring-sky-500 transition-all"
        />
        <button
          v-if="searchQuery"
          @click="searchQuery = ''"
          class="absolute inset-y-0 right-0 pr-2.5 flex items-center text-slate-400 hover:text-slate-600 bg-transparent border-none cursor-pointer"
        >
          <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
          </svg>
        </button>
      </div>
    </div>

    <!-- Main Lists Containers -->
    <div class="flex-1 p-6 overflow-y-auto flex flex-col gap-6">
      
      <!-- SECTION 1: PHÒNG CHƯA ĐẾN -->
      <div v-if="isArrivalMode || isDepartureMode" class="flex flex-col gap-3">
        <div class="flex items-center justify-between">
          <div class="flex items-center gap-2">
            <h2 class="text-xs font-semibold text-[#000000D9] tracking-wide uppercase">
              {{ isDepartureMode ? 'Phòng chưa trả' : 'Phòng chưa đến' }}
            </h2>
            <span class="bg-amber-100 text-amber-800 rounded px-2 py-0.5 text-xs font-semibold leading-none shadow-2xs">
              {{ chuaDenRoomsCount }} PHÒNG
            </span>
          </div>
          <div class="flex items-center gap-2">
            <button v-if="isFrontDesk && isArrivalMode"
              v-feature="'fo.room_map.quick_checkin'"
              @click="handleCheckIn"
              :disabled="pendingSelectedCount === 0"
              class="btn-pms-primary h-8 px-3"
              :class="{ 'opacity-50 cursor-not-allowed': pendingSelectedCount === 0 }"
            >
              <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
              </svg>
              <span>Nhận phòng</span>
            </button>
            <button v-if="isFrontDesk && isDepartureMode"
              @click="openInvoiceFromPending"
              :disabled="pendingInvoiceSelectionCount === 0"
              class="btn-pms-primary h-8 px-3"
              :class="{ 'opacity-50 cursor-not-allowed': pendingInvoiceSelectionCount === 0 }"
            >
              <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6 2h12v20H6zM9 6h6M9 10h6M9 14h4" />
              </svg>
              <span>Hóa đơn</span>
            </button>
          </div>
        </div>

        <!-- Table 1 -->
        <div class="bg-white border border-slate-200 rounded-xl shadow-xs overflow-hidden">
          <table class="w-full text-left border-collapse text-xs table-fixed">
            <thead>
              <tr class="bg-slate-50 border-b border-slate-200 text-[#000000D9] font-semibold select-none h-9 text-xs">
                <th class="p-2.5 text-center w-10 align-middle border-r border-slate-200 border">
                  <input
                    v-if="!isReadOnlyModule"
                    type="checkbox"
                    :checked="isSectionAllSelected(chuaDenBookings)"
                    @change="toggleSelectSection(chuaDenBookings)"
                    class="rounded border-slate-300 text-sky-600 focus:ring-sky-500 w-3.5 h-3.5"
                  />
                </th>
                <th class="p-2.5 w-[130px] text-center align-middle border-r border-slate-200 border">Mã DK</th>
                <th class="p-2.5 w-[140px] text-center align-middle border-r border-slate-200 border">Mã Tham Chiếu</th>
                <th class="p-2.5 w-[250px] text-center align-middle border-r border-slate-200 border">Tên BK / Khách</th>
                <th class="p-2.5 w-[180px] text-center align-middle border-r border-slate-200 border">Công Ty</th>
                <th class="p-2.5 text-center w-[120px] align-middle border-r border-slate-200 border">Trạng Thái</th>
                <th class="p-2.5 text-center w-[100px] align-middle border-r border-slate-200 border">Ngày Đến</th>
                <th class="p-2.5 text-center w-[100px] align-middle border-r border-slate-200 border">Ngày Đi</th>
                <th class="p-2.5 text-center w-[80px] align-middle border-r border-slate-200 border">Phòng</th>
                <th class="p-2.5 text-center w-[90px] align-middle border-r border-slate-200 border" title="Người lớn / Em bé / Trẻ em">NL/EB/TE</th>
                <th class="p-2.5 w-[160px] text-center align-middle border-r border-slate-200 border">Yêu Cầu ĐB</th>
                <th v-if="isDepartureMode" class="p-2.5 text-center w-[120px] align-middle border-r border-slate-200 border">Tổng Cộng</th>
                <th v-if="isDepartureMode" class="p-2.5 text-center w-[120px] align-middle border-r border-slate-200 border">Đã Thanh Toán</th>
                <th v-if="isDepartureMode" class="p-2.5 text-center w-[120px] align-middle border-r border-slate-200 border">Chưa Thanh Toán</th>
                <th class="p-2.5 pl-4 text-center align-middle border-r border-slate-200 border">Ghi Chú</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-200">
              <template v-if="chuaDenBookings.length === 0">
                <tr>
                  <td :colspan="isDepartureMode ? 15 : 12" class="p-8 text-center text-slate-400 font-medium bg-slate-50/30 border-slate-200">
                    Không có phòng nào chưa đến trong ngày hôm nay.
                  </td>
                </tr>
              </template>
              
              <template v-else v-for="booking in chuaDenBookings" :key="booking.id">
                <!-- Parent Row -->
                <tr class="hover:bg-slate-50/50 transition-colors h-10 bg-slate-50/20 text-[#000000D9]">
                  <td class="p-2.5 text-center border-slate-200">
                    <input
                      v-if="!isReadOnlyModule"
                      type="checkbox"
                      :checked="isBookingAllSelected(booking, chuaDenBookings)"
                      :indeterminate="isBookingPartiallySelected(booking, chuaDenBookings)"
                      @change="toggleSelectBooking(booking, chuaDenBookings)"
                      class="rounded border-slate-300 text-sky-600 focus:ring-sky-500 w-3.5 h-3.5"
                    />
                  </td>
                  <td class="p-2.5 font-semibold text-[#000000D9] flex items-center gap-1.5 h-10 border-slate-200">
                    <button
                      @click="toggleCollapse(booking.id)"
                      class="w-4 h-4 flex items-center justify-center text-slate-400 hover:text-slate-600 bg-transparent border-none cursor-pointer p-0"
                    >
                      <span class="text-xs transform transition-transform" :class="collapsedBookings[booking.id] ? '-rotate-90' : ''">▼</span>
                    </button>
                    <span v-if="props.currentModule !== 'housekeeping'" class="cursor-pointer hover:text-sky-700" title="Double-click để mở booking" @dblclick.stop="openBooking(booking)">{{ booking.booking_code }}</span>
                    <span v-else>{{ booking.booking_code }}</span>
                  </td>
                  <td class="p-2.5 text-[#000000D9] font-normal border-slate-200">{{ booking.external_booking_code || '-' }}</td>
                  <td class="p-2.5 text-[#000000D9] font-normal uppercase truncate border-slate-200">{{ booking.booking_name }}</td>
                  <td class="p-2.5 text-[#000000D9] font-normal truncate border-slate-200">{{ booking.company?.name || 'KHÁCH LẺ' }}</td>
                  <td class="p-2.5 text-center border-slate-200">
                    <span class="px-2 py-0.5 rounded text-xs font-semibold border bg-emerald-50 text-emerald-600 border-emerald-100">
                      {{ booking.registration_status?.name || 'Guaranteed' }}
                    </span>
                  </td>
                  <td class="p-2.5 text-center text-[#000000D9] font-normal border-slate-200">{{ formatDateDisplay(booking.booking_rooms?.[0]?.arrival_date || booking.arrival_date) }}</td>
                  <td class="p-2.5 text-center text-[#000000D9] font-normal border-slate-200">{{ formatDateDisplay(booking.booking_rooms?.[0]?.departure_date || booking.departure_date) }}</td>
                  <td class="p-2.5 text-center font-normal text-[#000000D9] border-slate-200">{{ booking.booking_rooms.length }}</td>
                  <td class="p-2.5 text-center font-normal tabular-nums text-[#000000D9] border-slate-200">{{ getBookingOccupancyText(booking) }}</td>
                  <td class="p-2.5 text-[#000000D9] font-normal truncate max-w-[160px] border-slate-200" :title="getBookingSpecialRequestsText(booking)">{{ getBookingSpecialRequestsText(booking) }}</td>
                  <td v-if="isDepartureMode" class="p-2.5 text-right tabular-nums text-xs font-normal text-[#000000D9] border-slate-200">{{ formatMoney(bookingFinancialSummary(booking).total) }}</td>
                  <td v-if="isDepartureMode" class="p-2.5 text-right tabular-nums text-xs font-semibold text-emerald-600 border-slate-200">{{ formatMoney(bookingFinancialSummary(booking).paid) }}</td>
                  <td v-if="isDepartureMode" class="p-2.5 text-right tabular-nums text-xs font-semibold text-rose-600 border-slate-200">{{ formatMoney(bookingFinancialSummary(booking).unpaid) }}</td>
                  <td class="p-2.5 pl-4 text-[#000000D9] font-normal italic truncate max-w-[200px] border-slate-200" :title="booking.note">{{ booking.note || '-' }}</td>
                </tr>

                <!-- Child Rows -->
                <tr 
                  v-if="!collapsedBookings[booking.id]"
                  v-for="room in booking.booking_rooms" 
                  :key="room.id"
                  class="border-b border-slate-100 hover:bg-slate-50/30 transition-colors h-9 text-xs text-[#000000D9]"
                >
                  <td class="p-2.5 text-center bg-slate-50/5 border-slate-200">
                    <input
                      v-if="!isReadOnlyModule"
                      type="checkbox"
                      :checked="isRoomSelected(room.id)"
                      @change="toggleSelectRoom(room.id)"
                      class="rounded border-slate-300 text-sky-600 focus:ring-sky-500 w-3.5 h-3.5"
                    />
                  </td>
                  <td class="p-2.5 pl-6 font-normal text-[#000000D9] flex items-center gap-1.5 h-9 border-slate-200">
                    <span>{{ room.room_number || '--' }}</span>
                    <RoomIcon
                      v-if="getRoomStatusIcon(room)"
                      :name="getRoomStatusIcon(room)"
                      :monochrome="false"
                      :class="getRoomStatusIconClass(room)"
                      class="w-4 h-4 shrink-0"
                      :title="getRoomStatusTooltip(room)"
                    />
                  </td>
                  <td class="p-2.5 border-slate-200"></td>
                  <td class="p-2.5 text-[#000000D9] font-normal truncate pl-6 flex items-center gap-1.5 h-9 border-slate-200">
                    <span class="w-1.5 h-1.5 rounded-full bg-slate-300 shrink-0"></span>
                    <span>{{ getRoomGuestName(room, booking) }}</span>
                  </td>
                  <td class="p-2.5 border-slate-200"></td>
                  <td class="p-2.5 text-center border-slate-200"></td>
                  <td class="p-2.5 text-center text-[#000000D9] font-normal border-slate-200">{{ formatDateDisplay(room.arrival_date) }}</td>
                  <td class="p-2.5 text-center text-[#000000D9] font-normal border-slate-200">{{ formatDateDisplay(room.departure_date) }}</td>
                  <td class="p-2.5 text-center border-slate-200"></td>
                  <td class="p-2.5 text-center font-normal tabular-nums text-[#000000D9] border-slate-200">{{ getRoomOccupancyText(room) }}</td>
                  <td class="p-2.5 text-[#000000D9] font-normal truncate max-w-[160px] border-slate-200" :title="getRoomSpecialRequestsText(room)">{{ getRoomSpecialRequestsText(room) }}</td>
                  <td v-if="isDepartureMode" class="p-2.5 text-right tabular-nums text-xs font-normal text-[#000000D9] border-slate-200">{{ formatMoney(roomFinancialSummary(booking, room).total) }}</td>
                  <td v-if="isDepartureMode" class="p-2.5 text-right tabular-nums text-xs font-normal text-emerald-600 border-slate-200">{{ formatMoney(roomFinancialSummary(booking, room).paid) }}</td>
                  <td v-if="isDepartureMode" class="p-2.5 text-right tabular-nums text-xs font-normal text-rose-600 border-slate-200">{{ formatMoney(roomFinancialSummary(booking, room).unpaid) }}</td>
                  <td class="p-2.5 pl-4 text-[#000000D9] font-normal text-xs truncate border-slate-200">{{ room.note || '-' }}</td>
                </tr>
              </template>
            </tbody>
          </table>
        </div>
      </div>

      <!-- SECTION 2: PHÒNG ĐÃ ĐẾN -->
      <div class="flex flex-col gap-3">
        <div class="flex items-center justify-between">
          <div class="flex items-center gap-2">
            <h2 class="text-xs font-semibold text-[#000000D9] tracking-wide uppercase">
              {{ isDepartureMode ? 'Phòng đã trả' : isOccupiedMode ? 'Phòng đang ở' : 'Phòng đã đến' }}
            </h2>
            <span class="bg-emerald-100 text-emerald-800 rounded px-2 py-0.5 text-xs font-semibold leading-none shadow-2xs">
              {{ daDenRoomsCount }} PHÒNG
            </span>
          </div>
          <button v-if="canUndoForDate"
            @click="handleUndoCheckIn"
            :disabled="checkedInSelectedCount === 0"
            class="btn-pms-danger h-8 px-3"
            :class="{ 'opacity-50 cursor-not-allowed': checkedInSelectedCount === 0 }"
          >
            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
            </svg>
            <span>Hủy nhận phòng</span>
          </button>
        </div>

        <!-- Table 2 -->
        <div class="bg-white border border-slate-200 rounded-xl shadow-xs overflow-hidden">
          <table class="w-full text-left border-collapse text-xs table-fixed">
            <thead>
              <tr class="bg-slate-50 border-b border-slate-200 text-[#000000D9] font-semibold select-none h-9 text-xs">
                <th class="p-2.5 text-center w-10 align-middle border-r border-slate-200 border">
                  <input
                    v-if="!isReadOnlyModule"
                    type="checkbox"
                    :checked="isSectionAllSelected(daDenBookings)"
                    @change="toggleSelectSection(daDenBookings)"
                    class="rounded border-slate-300 text-sky-600 focus:ring-sky-500 w-3.5 h-3.5"
                  />
                </th>
                <th class="p-2.5 w-[130px] text-center align-middle border-r border-slate-200 border">Mã DK</th>
                <th class="p-2.5 w-[140px] text-center align-middle border-r border-slate-200 border">Mã Tham Chiếu</th>
                <th class="p-2.5 w-[250px] text-center align-middle border-r border-slate-200 border">Tên BK / Khách</th>
                <th class="p-2.5 w-[180px] text-center align-middle border-r border-slate-200 border">Công Ty</th>
                <th class="p-2.5 text-center w-[120px] align-middle border-r border-slate-200 border">Trạng Thái</th>
                <th class="p-2.5 text-center w-[100px] align-middle border-r border-slate-200 border">Ngày Đến</th>
                <th class="p-2.5 text-center w-[100px] align-middle border-r border-slate-200 border">Ngày Đi</th>
                <th class="p-2.5 text-center w-[80px] align-middle border-r border-slate-200 border">Phòng</th>
                <th class="p-2.5 text-center w-[90px] align-middle border-r border-slate-200 border" title="Người lớn / Em bé / Trẻ em">NL/EB/TE</th>
                <th class="p-2.5 w-[160px] text-center align-middle border-r border-slate-200 border">Yêu Cầu ĐB</th>
                <th v-if="isDepartureMode" class="p-2.5 text-center w-[120px] align-middle border-r border-slate-200 border">Tổng Cộng</th>
                <th v-if="isDepartureMode" class="p-2.5 text-center w-[120px] align-middle border-r border-slate-200 border">Đã Thanh Toán</th>
                <th v-if="isDepartureMode" class="p-2.5 text-center w-[120px] align-middle border-r border-slate-200 border">Chưa Thanh Toán</th>
                <th class="p-2.5 pl-4 text-center align-middle border-r border-slate-200 border">Ghi Chú</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-200">
              <template v-if="daDenBookings.length === 0">
                <tr>
                  <td :colspan="isDepartureMode ? 15 : 12" class="p-8 text-center text-slate-400 font-medium bg-slate-50/30 border-slate-200">
                    Không có phòng nào đã đến trong ngày hôm nay.
                  </td>
                </tr>
              </template>
              
              <template v-else v-for="booking in daDenBookings" :key="booking.id">
                <!-- Parent Row -->
                <tr class="hover:bg-slate-50/50 transition-colors h-10 bg-slate-50/20 text-[#000000D9]">
                  <td class="p-2.5 text-center border-slate-200">
                    <input
                      v-if="!isReadOnlyModule && !booking.booking_rooms.every(isCheckedOutArrival)"
                      type="checkbox"
                      :checked="isBookingAllSelected(booking, daDenBookings)"
                      :indeterminate="isBookingPartiallySelected(booking, daDenBookings)"
                      @change="toggleSelectBooking(booking, daDenBookings)"
                      class="rounded border-slate-300 text-sky-600 focus:ring-sky-500 w-3.5 h-3.5"
                    />
                  </td>
                  <td class="p-2.5 font-semibold text-[#000000D9] flex items-center gap-1.5 h-10 border-slate-200">
                    <button
                      @click="toggleCollapse(booking.id)"
                      class="w-4 h-4 flex items-center justify-center text-slate-400 hover:text-slate-600 bg-transparent border-none cursor-pointer p-0"
                    >
                      <span class="text-xs transform transition-transform" :class="collapsedBookings[booking.id] ? '-rotate-90' : ''">▼</span>
                    </button>
                    <span v-if="props.currentModule !== 'housekeeping'" class="cursor-pointer hover:text-sky-700" title="Double-click để mở booking" @dblclick.stop="openBooking(booking)">{{ booking.booking_code }}</span>
                    <span v-else>{{ booking.booking_code }}</span>
                  </td>
                  <td class="p-2.5 text-[#000000D9] font-normal border-slate-200">{{ booking.external_booking_code || '-' }}</td>
                  <td class="p-2.5 text-[#000000D9] font-normal uppercase truncate border-slate-200">{{ booking.booking_name }}</td>
                  <td class="p-2.5 text-[#000000D9] font-normal truncate border-slate-200">{{ booking.company?.name || 'KHÁCH LẺ' }}</td>
                  <td class="p-2.5 text-center border-slate-200">
                    <span class="px-2 py-0.5 rounded text-xs font-semibold border bg-emerald-50 text-emerald-600 border-emerald-100">
                      {{ booking.registration_status?.name || 'Guaranteed' }}
                    </span>
                  </td>
                  <td class="p-2.5 text-center text-[#000000D9] font-normal border-slate-200">{{ formatDateDisplay(booking.booking_rooms?.[0]?.arrival_date || booking.arrival_date) }}</td>
                  <td class="p-2.5 text-center text-[#000000D9] font-normal border-slate-200">{{ formatDateDisplay(booking.booking_rooms?.[0]?.departure_date || booking.departure_date) }}</td>
                  <td class="p-2.5 text-center font-normal text-[#000000D9] border-slate-200">{{ booking.booking_rooms.length }}</td>
                  <td class="p-2.5 text-center font-normal tabular-nums text-[#000000D9] border-slate-200">{{ getBookingOccupancyText(booking) }}</td>
                  <td class="p-2.5 text-[#000000D9] font-normal truncate max-w-[160px] border-slate-200" :title="getBookingSpecialRequestsText(booking)">{{ getBookingSpecialRequestsText(booking) }}</td>
                  <td v-if="isDepartureMode" class="p-2.5 text-right tabular-nums text-xs font-normal text-[#000000D9] border-slate-200">{{ formatMoney(bookingFinancialSummary(booking).total) }}</td>
                  <td v-if="isDepartureMode" class="p-2.5 text-right tabular-nums text-xs font-semibold text-emerald-600 border-slate-200">{{ formatMoney(bookingFinancialSummary(booking).paid) }}</td>
                  <td v-if="isDepartureMode" class="p-2.5 text-right tabular-nums text-xs font-semibold text-rose-600 border-slate-200">{{ formatMoney(bookingFinancialSummary(booking).unpaid) }}</td>
                  <td class="p-2.5 pl-4 text-[#000000D9] font-normal italic truncate max-w-[200px] border-slate-200" :title="booking.note">{{ booking.note || '-' }}</td>
                </tr>

                <!-- Child Rows -->
                <tr 
                  v-if="!collapsedBookings[booking.id]"
                  v-for="room in booking.booking_rooms" 
                  :key="room.id"
                  class="border-b border-slate-100 hover:bg-slate-50/30 transition-colors h-9 text-xs text-[#000000D9]"
                >
                  <td class="p-2.5 text-center bg-slate-50/5 border-slate-200">
                    <input
                      v-if="!isReadOnlyModule && !isCheckedOutArrival(room)"
                      type="checkbox"
                      :checked="isRoomSelected(room.id)"
                      @change="toggleSelectRoom(room.id)"
                      class="rounded border-slate-300 text-sky-600 focus:ring-sky-500 w-3.5 h-3.5"
                    />
                  </td>
                  <td class="p-2.5 pl-6 font-normal text-[#000000D9] flex items-center gap-1.5 h-9 border-slate-200">
                    <span>{{ room.room_number || '--' }}</span>
                    <RoomIcon
                      v-if="getRoomStatusIcon(room)"
                      :name="getRoomStatusIcon(room)"
                      :monochrome="false"
                      :class="getRoomStatusIconClass(room)"
                      class="w-4 h-4 shrink-0"
                      :title="getRoomStatusTooltip(room)"
                    />
                  </td>
                  <td class="p-2.5 border-slate-200"></td>
                  <td class="p-2.5 text-[#000000D9] font-normal truncate pl-6 flex items-center gap-1.5 h-9 border-slate-200">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 shrink-0"></span>
                    <span>{{ getRoomGuestName(room, booking) }}</span>
                  </td>
                  <td class="p-2.5 border-slate-200"></td>
                  <td class="p-2.5 text-center border-slate-200"></td>
                  <td class="p-2.5 text-center text-[#000000D9] font-normal border-slate-200">{{ formatDateDisplay(room.arrival_date) }}</td>
                  <td class="p-2.5 text-center text-[#000000D9] font-normal border-slate-200">{{ formatDateDisplay(room.departure_date) }}</td>
                  <td class="p-2.5 text-center border-slate-200"></td>
                  <td class="p-2.5 text-center font-normal tabular-nums text-[#000000D9] border-slate-200">{{ getRoomOccupancyText(room) }}</td>
                  <td class="p-2.5 text-[#000000D9] font-normal truncate max-w-[160px] border-slate-200" :title="getRoomSpecialRequestsText(room)">{{ getRoomSpecialRequestsText(room) }}</td>
                  <td v-if="isDepartureMode" class="p-2.5 text-right tabular-nums text-xs font-normal text-[#000000D9] border-slate-200">{{ formatMoney(roomFinancialSummary(booking, room).total) }}</td>
                  <td v-if="isDepartureMode" class="p-2.5 text-right tabular-nums text-xs font-normal text-emerald-600 border-slate-200">{{ formatMoney(roomFinancialSummary(booking, room).paid) }}</td>
                  <td v-if="isDepartureMode" class="p-2.5 text-right tabular-nums text-xs font-normal text-rose-600 border-slate-200">{{ formatMoney(roomFinancialSummary(booking, room).unpaid) }}</td>
                  <td class="p-2.5 pl-4 text-[#000000D9] font-normal text-xs truncate border-slate-200">{{ room.note || '-' }}</td>
                </tr>
              </template>
            </tbody>
          </table>
        </div>
      </div>

    </div>

    <!-- Modal Xác nhận Hủy nhận phòng (3 Nút: Đóng / Dơ / Có) -->
    <Teleport to="body">
      <Transition
        enter-active-class="transition duration-200 ease-out"
        enter-from-class="opacity-0 scale-95"
        enter-to-class="opacity-100 scale-100"
        leave-active-class="transition duration-150 ease-in"
        leave-from-class="opacity-100 scale-100"
        leave-to-class="opacity-0 scale-95"
      >
        <div
          v-if="showUndoCheckinModal"
          class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/40 backdrop-blur-xs"
          @click.self="closeUndoCheckinModal"
        >
          <div
            class="bg-white rounded-xl shadow-2xl w-full max-w-sm overflow-hidden border border-slate-200 animate-modal-slide"
          >
            <!-- Header -->
            <div
              class="px-4 py-2.5 flex items-center justify-between text-white rounded-t-xl"
              :style="{ background: 'var(--pms-custom-theme, #006bdb)', color: 'var(--pms-custom-theme-text, #ffffff)' }"
            >
              <h3 class="text-xs font-semibold text-white tracking-wide">Xác nhận</h3>
              <button
                @click="closeUndoCheckinModal"
                class="w-6 h-6 rounded-md bg-white/20 hover:bg-white/30 flex items-center justify-center transition-colors border-none cursor-pointer text-white"
                title="Đóng (Esc)"
              >
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
              </button>
            </div>

            <!-- Body -->
            <div class="px-5 py-4 text-center">
              <p class="text-xs font-normal text-[#000000D9] leading-relaxed">
                Vui lòng chọn tình trạng phòng sau khi thực hiện "Hủy nhận phòng":
              </p>
            </div>

            <!-- Action Buttons (2 Nút: Dơ / Chờ kiểm tra) -->
            <div class="px-5 pb-4 flex items-center justify-center gap-2.5 rounded-b-xl">
              <button
                @click="executeUndoCheckIn('dirty')"
                :disabled="undoCheckinLoading"
                class="flex-1 h-8 text-white font-semibold rounded-lg text-xs transition-all border-none cursor-pointer disabled:opacity-50 shadow-xs flex items-center justify-center gap-1.5"
                :style="{ background: 'var(--pms-custom-theme, #006bdb)' }"
              >
                Dơ
              </button>
              <button
                @click="executeUndoCheckIn('clean')"
                :disabled="undoCheckinLoading"
                class="flex-1 h-8 text-white font-semibold rounded-lg text-xs transition-all border-none cursor-pointer disabled:opacity-50 shadow-xs flex items-center justify-center gap-1.5"
                :style="{ background: 'var(--pms-custom-theme, #006bdb)' }"
              >
                <svg v-if="undoCheckinLoading" class="w-3.5 h-3.5 animate-spin" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                  <path
                    class="opacity-75"
                    fill="currentColor"
                    d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"
                  ></path>
                </svg>
                <span>{{ undoCheckinLoading ? 'Đang...' : 'Chờ kiểm tra' }}</span>
              </button>
            </div>
          </div>
        </div>
      </Transition>
    </Teleport>
  </div>
</template>

<style scoped>
.shadow-xs {
  box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
}
.shadow-2xs {
  box-shadow: 0 1px 1px 0 rgba(0, 0, 0, 0.03);
}

@keyframes modalSlide {
  from {
    opacity: 0;
    transform: scale(0.95) translateY(-10px);
  }
  to {
    opacity: 1;
    transform: scale(1) translateY(0);
  }
}

.animate-modal-slide {
  animation: modalSlide 0.28s cubic-bezier(0.34, 1.56, 0.64, 1) both;
}
</style>
