<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { useUiStore } from '@/stores/ui-store'
import { useAuthStore } from '@/stores/auth-store'
import { readScreenCache, writeScreenCache } from '@/utils/screen-cache'
import { fetchSystemDate } from '@/services/booking-service'
import {
  fetchArrivals,
  fetchDepartures,
  fetchPending,
  updatePendingNote,
  fetchShuttle,
  fetchNoshow,
  fetchBirthdays,
  exportArrivalsDepartures
} from '@/services/shift-work-service'
import {
  maskDateInput,
  resolveDateInputSegmentSelection,
  parseDmyInput
} from './components/room-info-date-utils'

const router = useRouter()
const route = useRoute()
const emit = defineEmits(['edit-booking'])
const uiStore = useUiStore()
const authStore = useAuthStore()

// Sub-tabs list
const tabs = [
  { key: 'arrivals', name: 'Phòng đến' },
  { key: 'departures', name: 'Phòng đi' },
  { key: 'pending', name: 'Đăng ký chờ xác nhận' },
  { key: 'shuttle', name: 'Đón tiễn khách' },
  { key: 'noshow', name: 'Phòng không đến (Noshow)' },
  { key: 'birthdays', name: 'Sinh nhật khách' }
]

const activeTab = ref('arrivals')
const isLoading = ref(false)

// Dates state
const searchDate = ref('') // Single date for arrivals, departures, shuttle
const searchDateFrom = ref('') // Range from for pending, noshow, birthdays
const searchDateTo = ref('') // Range to

const searchDateText = ref('')
const searchDateFromText = ref('')
const searchDateToText = ref('')

const dateInputRef = ref(null)
const dateFromInputRef = ref(null)
const dateToInputRef = ref(null)

// Filters
const arrivalsStatus = ref('not_checked_in') // 'not_checked_in' (mặc định), 'checked_in', 'all'
const departuresStatus = ref('not_checked_out') // 'not_checked_out' (mặc định), 'checked_out', 'all'
const noshowFilter = ref('all') // 'all', 'charged', 'foc'
const shuttleType = ref('all') // 'all', 'arrival', 'departure'
const searchTerm = ref('')

// Data lists
const arrivalsData = ref([])
const departuresData = ref([])
const pendingConfirmationData = ref([])
const shuttleData = ref([])
const noshowData = ref([])
const birthdaysData = ref([])

// Sorting state for Arrivals & Departures
const sortKey = ref('') // 'id', 'room', 'bookingName', 'arrivalDate', 'departureDate'
const sortDir = ref('asc') // 'asc' | 'desc'

function toggleSort(key) {
  if (sortKey.value === key) {
    if (sortDir.value === 'asc') {
      sortDir.value = 'desc'
    } else {
      sortKey.value = ''
      sortDir.value = 'asc'
    }
  } else {
    sortKey.value = key
    sortDir.value = 'asc'
  }
}

function parseDMY(dateStr) {
  if (!dateStr) return 0
  const clean = String(dateStr).split(' ')[0]
  const parts = clean.split('/')
  if (parts.length === 3) {
    return new Date(parseInt(parts[2], 10), parseInt(parts[1], 10) - 1, parseInt(parts[0], 10)).getTime() || 0
  }
  const isoParts = clean.split('-')
  if (isoParts.length === 3) {
    return new Date(clean).getTime() || 0
  }
  return 0
}

function getBookingPrimaryRoom(booking) {
  if (!booking?.rooms || !booking.rooms.length) return ''
  return String(booking.rooms[0].roomNumber || '')
}

const sortedArrivalsData = computed(() => {
  if (!arrivalsData.value || !arrivalsData.value.length) return []
  const list = arrivalsData.value.map(bk => {
    if (sortKey.value === 'room' && bk.rooms && bk.rooms.length > 1) {
      const sortedRooms = [...bk.rooms].sort((ra, rb) => {
        const numA = String(ra.roomNumber || '')
        const numB = String(rb.roomNumber || '')
        const cmp = numA.localeCompare(numB, undefined, { numeric: true, sensitivity: 'base' })
        return sortDir.value === 'asc' ? cmp : -cmp
      })
      return { ...bk, rooms: sortedRooms }
    }
    return bk
  })

  if (!sortKey.value) return list

  return list.sort((a, b) => {
    let diff = 0
    if (sortKey.value === 'id') {
      const idA = a.bookingId || parseInt(String(a.id || '').replace(/\D/g, ''), 10) || 0
      const idB = b.bookingId || parseInt(String(b.id || '').replace(/\D/g, ''), 10) || 0
      if (idA && idB && idA !== idB) {
        diff = idA - idB
      } else {
        diff = String(a.id || '').localeCompare(String(b.id || ''), undefined, { numeric: true })
      }
    } else if (sortKey.value === 'room') {
      const rA = getBookingPrimaryRoom(a)
      const rB = getBookingPrimaryRoom(b)
      diff = rA.localeCompare(rB, undefined, { numeric: true, sensitivity: 'base' })
    } else if (sortKey.value === 'bookingName') {
      diff = (a.bookingName || '').localeCompare(b.bookingName || '', 'vi', { sensitivity: 'base' })
    } else if (sortKey.value === 'arrivalDate') {
      diff = parseDMY(a.arrivalDate) - parseDMY(b.arrivalDate)
    } else if (sortKey.value === 'departureDate') {
      diff = parseDMY(a.departureDate) - parseDMY(b.departureDate)
    }
    return sortDir.value === 'asc' ? diff : -diff
  })
})

const sortedDeparturesData = computed(() => {
  if (!departuresData.value || !departuresData.value.length) return []
  const list = departuresData.value.map(bk => {
    if (sortKey.value === 'room' && bk.rooms && bk.rooms.length > 1) {
      const sortedRooms = [...bk.rooms].sort((ra, rb) => {
        const numA = String(ra.roomNumber || '')
        const numB = String(rb.roomNumber || '')
        const cmp = numA.localeCompare(numB, undefined, { numeric: true, sensitivity: 'base' })
        return sortDir.value === 'asc' ? cmp : -cmp
      })
      return { ...bk, rooms: sortedRooms }
    }
    return bk
  })

  if (!sortKey.value) return list

  return list.sort((a, b) => {
    let diff = 0
    if (sortKey.value === 'id') {
      const idA = a.bookingId || parseInt(String(a.id || '').replace(/\D/g, ''), 10) || 0
      const idB = b.bookingId || parseInt(String(b.id || '').replace(/\D/g, ''), 10) || 0
      if (idA && idB && idA !== idB) {
        diff = idA - idB
      } else {
        diff = String(a.id || '').localeCompare(String(b.id || ''), undefined, { numeric: true })
      }
    } else if (sortKey.value === 'room') {
      const rA = getBookingPrimaryRoom(a)
      const rB = getBookingPrimaryRoom(b)
      diff = rA.localeCompare(rB, undefined, { numeric: true, sensitivity: 'base' })
    } else if (sortKey.value === 'bookingName') {
      diff = (a.bookingName || '').localeCompare(b.bookingName || '', 'vi', { sensitivity: 'base' })
    } else if (sortKey.value === 'arrivalDate') {
      diff = parseDMY(a.arrivalDate) - parseDMY(b.arrivalDate)
    } else if (sortKey.value === 'departureDate') {
      diff = parseDMY(a.departureDate) - parseDMY(b.departureDate)
    }
    return sortDir.value === 'asc' ? diff : -diff
  })
})

// Expand/Collapse state: map of booking ID or group key -> boolean (true if collapsed)
const collapsedBookings = ref({})
const collapsedGroups = ref({})

function toggleCollapse(bookingId) {
  collapsedBookings.value[bookingId] = !collapsedBookings.value[bookingId]
}

function toggleGroupCollapse(groupKey) {
  collapsedGroups.value[groupKey] = !collapsedGroups.value[groupKey]
}

function isGroupCollapsed(groupKey) {
  return !!collapsedGroups.value[groupKey]
}

const isRangeTab = computed(() => {
  return ['pending', 'noshow', 'birthdays'].includes(activeTab.value)
})

// Date format helpers
function formatDateInput(dateStr) {
  if (!dateStr) return ''
  const clean = String(dateStr).split('T')[0].split(' ')[0]
  const parts = clean.split('-')
  if (parts.length !== 3) return dateStr
  const yyyy = parts[0].length === 2 ? (parseInt(parts[0], 10) >= 50 ? '19' + parts[0] : '20' + parts[0]) : parts[0]
  return `${parts[2]}/${parts[1]}/${yyyy}`
}

function getCleanNote(notes) {
  if (!notes) return ''
  return String(notes).replace(/^Ghi chú:\s*/i, '').trim()
}

function syncDateTexts() {
  searchDateText.value = formatDateInput(searchDate.value)
  searchDateFromText.value = formatDateInput(searchDateFrom.value)
  searchDateToText.value = formatDateInput(searchDateTo.value)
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

function triggerDateFromPicker() {
  if (dateFromInputRef.value) {
    if (typeof dateFromInputRef.value.showPicker === 'function') {
      dateFromInputRef.value.showPicker()
    } else {
      dateFromInputRef.value.click()
    }
  }
}

function triggerDateToPicker() {
  if (dateToInputRef.value) {
    if (typeof dateToInputRef.value.showPicker === 'function') {
      dateToInputRef.value.showPicker()
    } else {
      dateToInputRef.value.click()
    }
  }
}

function applyDateSegmentSelection(event, value) {
  const selection = resolveDateInputSegmentSelection(
    value,
    event?.target?.selectionStart,
    Boolean(event?.inputType?.startsWith('delete'))
  )
  if (!selection || !event?.target) return

  requestAnimationFrame(() => {
    if (document.activeElement === event.target) {
      event.target.setSelectionRange(selection.start, selection.end)
    }
  })
}

// Single Date typing handlers
function onSearchDateInput(e) {
  searchDateText.value = maskDateInput(e.target.value)
  applyDateSegmentSelection(e, searchDateText.value)
  const digits = searchDateText.value.replace(/\D/g, '')
  if (digits.length === 8) {
    const parsed = parseDmyInput(searchDateText.value)
    if (parsed) {
      searchDate.value = parsed
      loadTabData()
    }
  }
}

function onSearchDateBlur() {
  if (!searchDateText.value.trim()) {
    clearDate()
    return
  }
  const parsed = parseDmyInput(searchDateText.value)
  if (parsed) {
    searchDate.value = parsed
    searchDateText.value = formatDateInput(parsed)
    loadTabData()
  } else {
    searchDateText.value = formatDateInput(searchDate.value)
  }
}

function onSearchDateEnter() {
  onSearchDateBlur()
}

function clearDate() {
  searchDate.value = ''
  searchDateText.value = ''
  loadTabData()
}

function onPickerDateChange() {
  searchDateText.value = formatDateInput(searchDate.value)
  loadTabData()
}

// Range From handlers
function onDateFromInput(e) {
  searchDateFromText.value = maskDateInput(e.target.value)
  applyDateSegmentSelection(e, searchDateFromText.value)
  const digits = searchDateFromText.value.replace(/\D/g, '')
  if (digits.length === 8) {
    const parsed = parseDmyInput(searchDateFromText.value)
    if (parsed) {
      searchDateFrom.value = parsed
      loadTabData()
    }
  }
}

function onDateFromBlur() {
  if (!searchDateFromText.value.trim()) {
    clearDateFrom()
    return
  }
  const parsed = parseDmyInput(searchDateFromText.value)
  if (parsed) {
    searchDateFrom.value = parsed
    searchDateFromText.value = formatDateInput(parsed)
    loadTabData()
  } else {
    searchDateFromText.value = formatDateInput(searchDateFrom.value)
  }
}

function onDateFromEnter() {
  onDateFromBlur()
}

function clearDateFrom() {
  searchDateFrom.value = ''
  searchDateFromText.value = ''
  loadTabData()
}

function onPickerDateFromChange() {
  searchDateFromText.value = formatDateInput(searchDateFrom.value)
  loadTabData()
}

// Range To handlers
function onDateToInput(e) {
  searchDateToText.value = maskDateInput(e.target.value)
  applyDateSegmentSelection(e, searchDateToText.value)
  const digits = searchDateToText.value.replace(/\D/g, '')
  if (digits.length === 8) {
    const parsed = parseDmyInput(searchDateToText.value)
    if (parsed) {
      searchDateTo.value = parsed
      loadTabData()
    }
  }
}

function onDateToBlur() {
  if (!searchDateToText.value.trim()) {
    clearDateTo()
    return
  }
  const parsed = parseDmyInput(searchDateToText.value)
  if (parsed) {
    searchDateTo.value = parsed
    searchDateToText.value = formatDateInput(parsed)
    loadTabData()
  } else {
    searchDateToText.value = formatDateInput(searchDateTo.value)
  }
}

function onDateToEnter() {
  onDateToBlur()
}

function clearDateTo() {
  searchDateTo.value = ''
  searchDateToText.value = ''
  loadTabData()
}

function onPickerDateToChange() {
  searchDateToText.value = formatDateInput(searchDateTo.value)
  loadTabData()
}

const currentSystemDate = ref(authStore.systemDate || localStorage.getItem('pms_system_date') || '')

function setDateToday() {
  const today = currentSystemDate.value || new Date().toISOString().slice(0, 10)
  if (isRangeTab.value) {
    searchDateFrom.value = today
    searchDateTo.value = today
    searchDateFromText.value = formatDateInput(today)
    searchDateToText.value = formatDateInput(today)
  } else {
    searchDate.value = today
    searchDateText.value = formatDateInput(today)
  }
  loadTabData()
}

function setDateTomorrow() {
  const base = currentSystemDate.value ? new Date(currentSystemDate.value) : new Date()
  base.setDate(base.getDate() + 1)
  const tomorrow = base.toISOString().slice(0, 10)
  if (isRangeTab.value) {
    searchDateFrom.value = tomorrow
    searchDateTo.value = tomorrow
    searchDateFromText.value = formatDateInput(tomorrow)
    searchDateToText.value = formatDateInput(tomorrow)
  } else {
    searchDate.value = tomorrow
    searchDateText.value = formatDateInput(tomorrow)
  }
  loadTabData()
}

function handleCopyDate() {
  const formatted = formatDateInput(searchDate.value)
  navigator.clipboard.writeText(formatted)
    .then(() => uiStore.showToast(`Đã sao chép ngày "${formatted}"!`, 'success'))
    .catch(() => uiStore.showToast('Không thể sao chép ngày!', 'error'))
}

function handleCopyDateFrom() {
  const formatted = formatDateInput(searchDateFrom.value)
  navigator.clipboard.writeText(formatted)
    .then(() => uiStore.showToast(`Đã sao chép ngày bắt đầu "${formatted}"!`, 'success'))
    .catch(() => uiStore.showToast('Không thể sao chép ngày!', 'error'))
}

function handleCopyDateTo() {
  const formatted = formatDateInput(searchDateTo.value)
  navigator.clipboard.writeText(formatted)
    .then(() => uiStore.showToast(`Đã sao chép ngày kết thúc "${formatted}"!`, 'success'))
    .catch(() => uiStore.showToast('Không thể sao chép ngày!', 'error'))
}

function handleOpenBooking(bookingId, bookingCode) {
  const code = bookingCode || bookingId
  const id = bookingId || bookingCode
  if (!code && !id) return

  // Loại bỏ khỏi danh sách đóng tab nếu có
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
  const updatedClosed = closedList.filter(x => String(x) !== String(id) && String(x) !== String(code))
  localStorage.setItem(closedKey, JSON.stringify(updatedClosed))

  emit('edit-booking', { code, id })
  router.push({ query: { ...route.query, tab: 'create-res', bookingCode: code } })
}

// Initialization & Data Loading
onMounted(async () => {
  await initDates()
  await loadTabData()
})

watch(activeTab, () => {
  searchTerm.value = ''
  sortKey.value = ''
  sortDir.value = 'asc'
  loadTabData()
})

async function initDates() {
  let today = authStore.systemDate || localStorage.getItem('pms_system_date') || new Date().toISOString().slice(0, 10)
  try {
    const res = await fetchSystemDate()
    const rawDate = res.data?.data?.system_date || res.data?.system_date
    if (rawDate) {
      today = String(rawDate).split('T')[0].split(' ')[0]
      authStore.setSystemDate(today)
    }
  } catch (err) {
    console.warn('Cannot fetch system date:', err)
  }
  currentSystemDate.value = today
  searchDate.value = today
  searchDateFrom.value = today

  // Plus 3 days for range
  const dTo = new Date(today)
  dTo.setDate(dTo.getDate() + 3)
  searchDateTo.value = dTo.toISOString().slice(0, 10)

  syncDateTexts()
}

async function handleExportExcel() {
  const isDepartures = activeTab.value === 'departures'
  try {
    const res = await exportArrivalsDepartures({
      type: isDepartures ? 'departures' : 'arrivals',
      date: searchDate.value,
      status: isDepartures ? departuresStatus.value : arrivalsStatus.value,
      search: searchTerm.value
    })
    const url = window.URL.createObjectURL(new Blob([res.data]))
    const link = document.createElement('a')
    link.href = url
    link.download = `${isDepartures ? 'phong_di' : 'phong_den'}_${searchDate.value || 'ngay'}.xlsx`
    link.click()
    window.URL.revokeObjectURL(url)
  } catch (error) {
    console.error('Lỗi xuất Excel danh sách phòng:', error)
  }
}

async function loadTabData() {
  // Task 608: đã xem đúng danh sách này thì hiện ngay bản cũ, tải mới ngầm không che vòng quay
  const tab = activeTab.value
  const target = {
    arrivals: arrivalsData, departures: departuresData, pending: pendingConfirmationData,
    shuttle: shuttleData, noshow: noshowData, birthdays: birthdaysData,
  }[tab]
  const cacheName = `shift-work:${[tab, searchDate.value, searchDateFrom.value, searchDateTo.value, arrivalsStatus.value, departuresStatus.value, shuttleType.value, searchTerm.value].join('|')}`
  const cached = target ? readScreenCache(authStore, cacheName) : null
  if (cached) target.value = cached
  isLoading.value = !cached
  try {
    if (activeTab.value === 'arrivals') {
      const res = await fetchArrivals({
        date: searchDate.value,
        status: arrivalsStatus.value,
        search: searchTerm.value
      })
      arrivalsData.value = res.data?.data || []
    } else if (activeTab.value === 'departures') {
      const res = await fetchDepartures({
        date: searchDate.value,
        status: departuresStatus.value,
        search: searchTerm.value
      })
      departuresData.value = res.data?.data || []
    } else if (activeTab.value === 'pending') {
      const res = await fetchPending({
        from_date: searchDateFrom.value,
        to_date: searchDateTo.value,
        search: searchTerm.value
      })
      pendingConfirmationData.value = res.data?.data || []
    } else if (activeTab.value === 'shuttle') {
      const res = await fetchShuttle({
        date: searchDate.value,
        type: shuttleType.value,
        search: searchTerm.value
      })
      shuttleData.value = res.data?.data || []
    } else if (activeTab.value === 'noshow') {
      const res = await fetchNoshow({
        from_date: searchDateFrom.value,
        to_date: searchDateTo.value,
        search: searchTerm.value
      })
      noshowData.value = res.data?.data || []
    } else if (activeTab.value === 'birthdays') {
      const res = await fetchBirthdays({
        from_date: searchDateFrom.value,
        to_date: searchDateTo.value,
        search: searchTerm.value
      })
      birthdaysData.value = res.data?.data || []
    }
    if (target) writeScreenCache(authStore, cacheName, target.value)
  } catch (err) {
    console.error('Lỗi tải dữ liệu ca làm việc:', err)
    uiStore.showToast('Không thể tải dữ liệu ca làm việc: ' + (err.message || ''), 'error')
  } finally {
    isLoading.value = false
  }
}

let searchDebounceTimer = null

function handleSearchInput() {
  clearTimeout(searchDebounceTimer)
  searchDebounceTimer = setTimeout(() => {
    loadTabData()
  }, 250)
}

function clearSearch() {
  searchTerm.value = ''
  clearTimeout(searchDebounceTimer)
  loadTabData()
}

function handleSearch() {
  clearTimeout(searchDebounceTimer)
  loadTabData()
}

// Arrivals Calculations
const arrivalsTotalRegistrations = computed(() => arrivalsData.value.length)
const arrivalsTotalRooms = computed(() => {
  return arrivalsData.value.reduce((acc, curr) => acc + (curr.roomsCount || curr.rooms?.length || 0), 0)
})

// Departures Calculations
const departuresTotalRegistrations = computed(() => departuresData.value.length)
const departuresTotalRooms = computed(() => {
  return departuresData.value.reduce((acc, curr) => acc + (curr.roomsCount || curr.rooms?.length || 0), 0)
})

// Noshow Filter
const filteredNoshowData = computed(() => {
  if (noshowFilter.value === 'charged') {
    return noshowData.value.filter(item => item.isCharged)
  }
  if (noshowFilter.value === 'foc') {
    return noshowData.value.filter(item => !item.isCharged)
  }
  return noshowData.value
})

// Nhóm: noshow by stage (late check-in) và phòng không đến (noshow)
const noshowGroups = computed(() => {
  const groups = [
    { key: 'late_checkin', title: 'Noshow by stage (Late check-in)', items: [] },
    { key: 'noshow', title: 'Phòng không đến (Noshow)', items: [] }
  ]
  filteredNoshowData.value.forEach(item => {
    const group = groups.find(g => g.key === item.type) || groups[1]
    group.items.push(item)
  })
  return groups.filter(g => g.items.length > 0)
})

// Shuttle Groups
const shuttleGroups = computed(() => {
  const groups = {}
  shuttleData.value.forEach(item => {
    const d = item.date || 'Khác'
    if (!groups[d]) groups[d] = []
    groups[d].push(item)
  })
  return groups
})

const sortedShuttleDates = computed(() => {
  return Object.keys(shuttleGroups.value)
})

// Birthday Groups
const birthdayGroups = computed(() => {
  const groups = {}
  birthdaysData.value.forEach(item => {
    let d = item.birthdayDate
    if (!d && item.birthday) {
      const parts = item.birthday.split('/')
      if (parts.length >= 2) {
        const fromYear = searchDateFrom.value ? searchDateFrom.value.slice(0, 4) : new Date().getFullYear()
        d = `${parts[0]}/${parts[1]}/${fromYear}`
      } else {
        d = item.birthday
      }
    }
    d = d || 'Khác'
    if (!groups[d]) groups[d] = []
    groups[d].push(item)
  })
  return groups
})

const sortedBirthdayDates = computed(() => {
  return Object.keys(birthdayGroups.value).sort((a, b) => {
    if (a === 'Khác') return 1
    if (b === 'Khác') return -1
    const pA = a.split('/')
    const pB = b.split('/')
    if (pA.length === 3 && pB.length === 3) {
      const timeA = new Date(Number(pA[2]), Number(pA[1]) - 1, Number(pA[0])).getTime()
      const timeB = new Date(Number(pB[2]), Number(pB[1]) - 1, Number(pB[0])).getTime()
      return timeA - timeB
    }
    return a.localeCompare(b)
  })
})

// Pending Groups
const pendingGroups = computed(() => {
  const groups = {}
  pendingConfirmationData.value.forEach(item => {
    const d = item.confirmDate || item.arrivalDate || 'Chờ xác nhận'
    if (!groups[d]) groups[d] = []
    groups[d].push(item)
  })
  return groups
})

const canEditPendingNote = computed(() => authStore.hasPermission('fo.booking.edit'))

const sortedPendingDates = computed(() => {
  return Object.keys(pendingGroups.value)
})

// Footer statistics
const footerStats = computed(() => {
  if (activeTab.value === 'arrivals') {
    return {
      label1: 'Tổng đăng ký:',
      val1: arrivalsTotalRegistrations.value,
      label2: 'Tổng phòng:',
      val2: arrivalsTotalRooms.value
    }
  } else if (activeTab.value === 'departures') {
    return {
      label1: 'Tổng đăng ký:',
      val1: departuresTotalRegistrations.value,
      label2: 'Tổng phòng:',
      val2: departuresTotalRooms.value
    }
  } else if (activeTab.value === 'pending') {
    const totalNights = pendingConfirmationData.value.reduce((sum, item) => sum + (item.nights || 0), 0)
    return {
      label1: 'Tổng đăng ký:',
      val1: pendingConfirmationData.value.length,
      label2: 'Đêm phòng:',
      val2: totalNights
    }
  } else if (activeTab.value === 'shuttle') {
    return {
      label1: 'Tổng lượt:',
      val1: shuttleData.value.length,
      label2: 'Tổng lượt:',
      val2: shuttleData.value.length
    }
  } else if (activeTab.value === 'noshow') {
    const totalNights = filteredNoshowData.value.reduce((sum, item) => sum + (item.nights || 0), 0)
    return {
      label1: 'Tổng số phòng:',
      val1: filteredNoshowData.value.length,
      label2: 'Tổng đêm vắng:',
      val2: totalNights
    }
  } else if (activeTab.value === 'birthdays') {
    return {
      label1: 'Tổng khách:',
      val1: birthdaysData.value.length,
      label2: 'Phòng:',
      val2: birthdaysData.value.filter(item => item.roomNumber).length
    }
  }
  return { label1: 'Tổng:', val1: 0, label2: 'Phòng:', val2: 0 }
})

const editingNotes = ref({})

function toggleEditNote(itemId) {
  if (!canEditPendingNote.value) return
  editingNotes.value[itemId] = !editingNotes.value[itemId]
}

async function saveNote(item) {
  if (!canEditPendingNote.value) return
  try {
    await updatePendingNote(item.bookingId || item.id, item.notes)
    editingNotes.value[item.id] = false
    uiStore.showToast(`Đã lưu ghi chú cho đăng ký ${item.id} thành công!`, 'success')
  } catch (err) {
    uiStore.showToast('Lỗi lưu ghi chú: ' + (err.message || ''), 'error')
  }
}

function formatMoney(num) {
  if (num === undefined || num === null) return '0'
  return Math.round(num).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ",")
}
</script>

<template>
  <div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden flex flex-col h-full">
    <!-- Sub tabs header (3rd Level Menu) -->
    <div class="flex items-center border-b border-slate-200 px-4 bg-slate-50/50 shrink-0 overflow-x-auto scrollbar-none">
      <button
        v-for="tab in tabs"
        :key="tab.key"
        @click="activeTab = tab.key"
        class="py-3 px-4 text-xs font-bold transition-all relative border-b-2 whitespace-nowrap cursor-pointer"
        :class="activeTab === tab.key
          ? 'border-sky-500 text-sky-600'
          : 'border-transparent text-[#000000D9] hover:text-black hover:border-slate-300'"
      >
        {{ tab.name }}
      </button>
    </div>

    <!-- Custom Date Selector & Filters Toolbar -->
    <div class="p-3 border-b border-slate-100 flex items-center gap-2 bg-white shrink-0 flex-wrap">
      <!-- Case 1: Single Date Picker for arrivals / departures / shuttle -->
      <div v-if="!isRangeTab" class="flex items-center gap-2 flex-wrap">
        <span class="text-xs font-semibold text-[#000000D9]">
          {{ activeTab === 'arrivals' ? 'Ngày đến:' : (activeTab === 'departures' ? 'Ngày đi:' : 'Ngày:') }}
        </span>
        <div class="flex items-center border border-slate-200 rounded-lg bg-white shadow-sm hover:border-slate-300 transition-colors h-8 px-1.5 gap-1 focus-within:border-sky-500 focus-within:ring-1 focus-within:ring-sky-200">
          <input
            type="text"
            v-model="searchDateText"
            @input="onSearchDateInput"
            @blur="onSearchDateBlur"
            @keyup.enter="onSearchDateEnter"
            placeholder="dd/mm/yyyy"
            class="w-[95px] text-xs font-normal text-[#000000D9] bg-transparent border-none outline-none text-center"
          />
          <input
            ref="dateInputRef"
            type="date"
            v-model="searchDate"
            @change="onPickerDateChange"
            class="sr-only"
          />
          <!-- Clear Button (x) -->
          <button
            v-if="searchDate || searchDateText"
            @click="clearDate"
            type="button"
            class="text-slate-400 hover:text-rose-500 p-0.5 rounded cursor-pointer border-none bg-transparent flex items-center justify-center transition-colors"
            title="Xóa ngày"
          >
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
            </svg>
          </button>
          <!-- Date Picker Button -->
          <button
            @click="triggerDatePicker"
            type="button"
            class="p-1 hover:bg-slate-100 rounded text-[#10b981] bg-transparent border-none cursor-pointer flex items-center justify-center transition-colors"
            title="Chọn ngày từ lịch"
          >
            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
              <rect x="3" y="4" width="18" height="18" rx="2" ry="2" />
              <line x1="16" y1="2" x2="16" y2="6" />
              <line x1="8" y1="2" x2="8" y2="6" />
              <line x1="3" y1="10" x2="21" y2="10" />
            </svg>
          </button>
          <!-- Copy Button -->
          <button
            @click="handleCopyDate"
            type="button"
            class="p-1 hover:bg-slate-100 rounded text-slate-400 hover:text-slate-600 bg-transparent border-none cursor-pointer flex items-center justify-center transition-colors border-l border-slate-100"
            title="Sao chép ngày"
          >
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
              <rect x="9" y="9" width="13" height="13" rx="2" ry="2" />
              <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1" />
            </svg>
          </button>
        </div>

        <!-- Quick date buttons -->
        <div class="flex items-center gap-1">
          <button
            @click="setDateToday"
            type="button"
            class="px-2.5 h-8 text-xs font-normal rounded-lg border border-slate-200 hover:bg-slate-50 text-[#000000D9] cursor-pointer transition-colors"
          >
            Hôm nay
          </button>
          <button
            @click="setDateTomorrow"
            type="button"
            class="px-2.5 h-8 text-xs font-normal rounded-lg border border-slate-200 hover:bg-slate-50 text-[#000000D9] cursor-pointer transition-colors"
          >
            Ngày mai
          </button>
        </div>

        <!-- Status Filter for Arrivals -->
        <div v-if="activeTab === 'arrivals'" class="flex items-center gap-1.5 ml-2">
          <span class="text-xs font-semibold text-[#000000D9]">Trạng thái:</span>
          <select
            v-model="arrivalsStatus"
            @change="loadTabData"
            class="text-xs font-normal border border-slate-200 rounded-lg px-2.5 h-8 bg-white text-[#000000D9] focus:outline-none focus:border-sky-500 shadow-sm"
          >
            <option value="not_checked_in">Chưa nhận phòng</option>
            <option value="checked_in">Đã nhận phòng</option>
            <option value="all">Tất cả</option>
          </select>
        </div>

        <!-- Status Filter for Departures -->
        <div v-if="activeTab === 'departures'" class="flex items-center gap-1.5 ml-2">
          <span class="text-xs font-semibold text-[#000000D9]">Trạng thái:</span>
          <select
            v-model="departuresStatus"
            @change="loadTabData"
            class="text-xs font-normal border border-slate-200 rounded-lg px-2.5 h-8 bg-white text-[#000000D9] focus:outline-none focus:border-sky-500 shadow-sm"
          >
            <option value="not_checked_out">Chưa trả</option>
            <option value="checked_out">Đã trả phòng</option>
            <option value="all">Tất cả</option>
          </select>
        </div>

        <!-- Type Filter for Shuttle -->
        <div v-if="activeTab === 'shuttle'" class="flex items-center gap-1.5 ml-2">
          <span class="text-xs font-semibold text-[#000000D9]">Loại:</span>
          <select
            v-model="shuttleType"
            @change="loadTabData"
            class="text-xs font-normal border border-slate-200 rounded-lg px-2.5 h-8 bg-white text-[#000000D9] focus:outline-none focus:border-sky-500 shadow-sm"
          >
            <option value="all">Tất cả</option>
            <option value="arrival">Đón sân bay</option>
            <option value="departure">Tiễn sân bay</option>
          </select>
        </div>
      </div>

      <!-- Case 2: Date Range Picker for range-based tabs (pending, noshow, birthdays) -->
      <div v-else class="flex items-center gap-1.5 flex-wrap">
        <span class="text-xs font-semibold text-[#000000D9]">Từ ngày:</span>
        <div class="flex items-center border border-slate-200 rounded-lg bg-white shadow-sm hover:border-slate-300 transition-colors h-8 px-1.5 gap-1 focus-within:border-sky-500 focus-within:ring-1 focus-within:ring-sky-200">
          <input
            type="text"
            v-model="searchDateFromText"
            @input="onDateFromInput"
            @blur="onDateFromBlur"
            @keyup.enter="onDateFromEnter"
            placeholder="dd/mm/yyyy"
            class="w-[95px] text-xs font-normal text-[#000000D9] bg-transparent border-none outline-none text-center"
          />
          <input
            ref="dateFromInputRef"
            type="date"
            v-model="searchDateFrom"
            @change="onPickerDateFromChange"
            class="sr-only"
          />
          <!-- Clear Button (x) -->
          <button
            v-if="searchDateFrom || searchDateFromText"
            @click="clearDateFrom"
            type="button"
            class="text-slate-400 hover:text-rose-500 p-0.5 rounded cursor-pointer border-none bg-transparent flex items-center justify-center transition-colors"
            title="Xóa ngày bắt đầu"
          >
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
            </svg>
          </button>
          <!-- Date Picker Button -->
          <button
            @click="triggerDateFromPicker"
            type="button"
            class="p-1 hover:bg-slate-100 rounded text-[#10b981] bg-transparent border-none cursor-pointer flex items-center justify-center transition-colors"
            title="Chọn ngày bắt đầu từ lịch"
          >
            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
              <rect x="3" y="4" width="18" height="18" rx="2" ry="2" />
              <line x1="16" y1="2" x2="16" y2="6" />
              <line x1="8" y1="2" x2="8" y2="6" />
              <line x1="3" y1="10" x2="21" y2="10" />
            </svg>
          </button>
          <!-- Copy Button -->
          <button
            @click="handleCopyDateFrom"
            type="button"
            class="p-1 hover:bg-slate-100 rounded text-slate-400 hover:text-slate-600 bg-transparent border-none cursor-pointer flex items-center justify-center transition-colors border-l border-slate-100"
            title="Sao chép ngày bắt đầu"
          >
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
              <rect x="9" y="9" width="13" height="13" rx="2" ry="2" />
              <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1" />
            </svg>
          </button>
        </div>

        <span class="text-xs font-semibold text-[#000000D9] mx-1">~ Đến ngày:</span>

        <!-- Date To Picker -->
        <div class="flex items-center border border-slate-200 rounded-lg bg-white shadow-sm hover:border-slate-300 transition-colors h-8 px-1.5 gap-1 focus-within:border-sky-500 focus-within:ring-1 focus-within:ring-sky-200">
          <input
            type="text"
            v-model="searchDateToText"
            @input="onDateToInput"
            @blur="onDateToBlur"
            @keyup.enter="onDateToEnter"
            placeholder="dd/mm/yyyy"
            class="w-[95px] text-xs font-normal text-[#000000D9] bg-transparent border-none outline-none text-center"
          />
          <input
            ref="dateToInputRef"
            type="date"
            v-model="searchDateTo"
            @change="onPickerDateToChange"
            class="sr-only"
          />
          <!-- Clear Button (x) -->
          <button
            v-if="searchDateTo || searchDateToText"
            @click="clearDateTo"
            type="button"
            class="text-slate-400 hover:text-rose-500 p-0.5 rounded cursor-pointer border-none bg-transparent flex items-center justify-center transition-colors"
            title="Xóa ngày kết thúc"
          >
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
            </svg>
          </button>
          <!-- Date Picker Button -->
          <button
            @click="triggerDateToPicker"
            type="button"
            class="p-1 hover:bg-slate-100 rounded text-[#10b981] bg-transparent border-none cursor-pointer flex items-center justify-center transition-colors"
            title="Chọn ngày kết thúc từ lịch"
          >
            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
              <rect x="3" y="4" width="18" height="18" rx="2" ry="2" />
              <line x1="16" y1="2" x2="16" y2="6" />
              <line x1="8" y1="2" x2="8" y2="6" />
              <line x1="3" y1="10" x2="21" y2="10" />
            </svg>
          </button>
          <!-- Copy Button -->
          <button
            @click="handleCopyDateTo"
            type="button"
            class="p-1 hover:bg-slate-100 rounded text-slate-400 hover:text-slate-600 bg-transparent border-none cursor-pointer flex items-center justify-center transition-colors border-l border-slate-100"
            title="Sao chép ngày kết thúc"
          >
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
              <rect x="9" y="9" width="13" height="13" rx="2" ry="2" />
              <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1" />
            </svg>
          </button>
        </div>

        <!-- Quick date buttons for Range -->
        <div class="flex items-center gap-1 ml-1">
          <button
            @click="setDateToday"
            type="button"
            class="px-2.5 h-8 text-xs font-normal rounded-lg border border-slate-200 hover:bg-slate-50 text-[#000000D9] cursor-pointer transition-colors"
          >
            Hôm nay
          </button>
          <button
            @click="setDateTomorrow"
            type="button"
            class="px-2.5 h-8 text-xs font-normal rounded-lg border border-slate-200 hover:bg-slate-50 text-[#000000D9] cursor-pointer transition-colors"
          >
            Ngày mai
          </button>
        </div>

        <!-- Noshow Radio Group Filter -->
        <div v-if="activeTab === 'noshow'" class="flex items-center gap-3 ml-3 border-l border-slate-200 pl-4 text-xs font-semibold text-[#000000D9]">
          <label class="flex items-center gap-1.5 cursor-pointer">
            <input type="radio" value="all" v-model="noshowFilter" class="accent-sky-500" />
            Tất cả
          </label>
          <label class="flex items-center gap-1.5 cursor-pointer">
            <input type="radio" value="charged" v-model="noshowFilter" class="accent-sky-500" />
            Tính phí
          </label>
          <label class="flex items-center gap-1.5 cursor-pointer">
            <input type="radio" value="foc" v-model="noshowFilter" class="accent-sky-500" />
            Không tính phí
          </label>
        </div>
      </div>

      <!-- Quick Search Box (Live Search with Clear X Button) -->
      <div class="flex items-center ml-auto">
        <button
          v-if="['arrivals', 'departures'].includes(activeTab)"
          @click="handleExportExcel"
          type="button"
          class="btn-pms-secondary mr-2 h-8 px-3 text-xs flex items-center gap-1.5"
        >
          <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
          </svg>
          Xuất Excel
        </button>
        <div class="relative flex items-center">
          <input
            v-model="searchTerm"
            @input="handleSearchInput"
            @keyup.enter="handleSearch"
            type="text"
            placeholder="Tìm mã BK, tên, phòng, cty..."
            class="pl-8 pr-8 h-8 text-xs font-normal border border-slate-200 rounded-lg w-60 focus:w-72 transition-all focus:outline-none focus:border-sky-500 focus:ring-1 focus:ring-sky-200 shadow-sm bg-white text-[#000000D9] placeholder:text-[#A8B0BF]"
          />
          <svg class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
          </svg>

          <!-- Clear Icon 'X' -->
          <button
            v-if="searchTerm"
            @click="clearSearch"
            type="button"
            class="absolute right-2 text-slate-400 hover:text-slate-600 p-0.5 rounded-full hover:bg-slate-100 transition-colors cursor-pointer border-none flex items-center justify-center"
            title="Xóa tìm kiếm"
          >
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
            </svg>
          </button>
        </div>
      </div>
    </div>

    <!-- Main List/Table Content -->
    <div class="flex-1 overflow-hidden bg-slate-50/40 flex flex-col relative">
      <!-- Loading Overlay -->
      <div v-if="isLoading" class="absolute inset-0 bg-white/60 backdrop-blur-[1px] z-30 flex items-center justify-center">
        <div class="flex flex-col items-center gap-2">
          <div class="w-8 h-8 border-3 border-sky-500 border-t-transparent rounded-full animate-spin"></div>
          <span class="text-xs font-bold text-[#000000D9]">Đang tải dữ liệu thực tế...</span>
        </div>
      </div>

      <!-- Tab 1: Arrivals Page ("Phòng đến") -->
      <div v-if="activeTab === 'arrivals'" class="p-3 flex-1 flex flex-col overflow-hidden">
        <div class="bg-white rounded-lg border border-slate-200 shadow-sm overflow-auto flex-1 max-h-full">
          <table class="w-full text-left border-collapse text-xs min-w-[1600px] table-fixed">
            <thead>
              <tr class="bg-slate-100 border-b border-slate-200 text-[#000000D9] font-semibold select-none h-9 text-xs">
                <th
                  @click="toggleSort('id')"
                  class="py-2 px-2 text-center w-[115px] sticky top-0 bg-slate-100 z-10 border-r border-slate-200 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border cursor-pointer select-none hover:bg-slate-200/70 transition-colors group whitespace-nowrap"
                  :title="sortKey === 'id' ? (sortDir === 'asc' ? 'Đang xếp tăng dần - Nhấp để xếp giảm dần' : 'Đang xếp giảm dần - Nhấp để hủy sắp xếp') : 'Nhấp để sắp xếp theo Mã Đăng Ký'"
                >
                  <div class="inline-flex items-center justify-center gap-1">
                    <span>Mã Đăng Ký</span>
                    <span
                      class="inline-flex items-center justify-center shrink-0 transition-colors ml-0.5"
                      :class="sortKey === 'id'
                        ? 'text-[#006bdb]'
                        : 'text-slate-400 group-hover:text-slate-600'"
                    >
                      <svg v-if="sortKey !== 'id'" class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M7 16V4m0 0L3 8m4-4l4 4m6 4v12m0 0l4-4m-4 4l-4-4" />
                      </svg>
                      <svg v-else-if="sortDir === 'asc'" class="w-3.5 h-3.5 stroke-[2.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 19V5m0 0l-5 5m5-5l5 5" />
                      </svg>
                      <svg v-else class="w-3.5 h-3.5 stroke-[2.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m0 0l-5-5m5 5l5-5" />
                      </svg>
                    </span>
                  </div>
                </th>
                <th
                  @click="toggleSort('room')"
                  class="py-2 px-2 text-center w-[80px] sticky top-0 bg-slate-100 z-10 border-r border-slate-200 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border cursor-pointer select-none hover:bg-slate-200/70 transition-colors group whitespace-nowrap"
                  :title="sortKey === 'room' ? (sortDir === 'asc' ? 'Đang xếp tăng dần - Nhấp để xếp giảm dần' : 'Đang xếp giảm dần - Nhấp để hủy sắp xếp') : 'Nhấp để sắp xếp theo Phòng'"
                >
                  <div class="inline-flex items-center justify-center gap-1">
                    <span>Phòng</span>
                    <span
                      class="inline-flex items-center justify-center shrink-0 transition-colors ml-0.5"
                      :class="sortKey === 'room'
                        ? 'text-[#006bdb]'
                        : 'text-slate-400 group-hover:text-slate-600'"
                    >
                      <svg v-if="sortKey !== 'room'" class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M7 16V4m0 0L3 8m4-4l4 4m6 4v12m0 0l4-4m-4 4l-4-4" />
                      </svg>
                      <svg v-else-if="sortDir === 'asc'" class="w-3.5 h-3.5 stroke-[2.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 19V5m0 0l-5 5m5-5l5 5" />
                      </svg>
                      <svg v-else class="w-3.5 h-3.5 stroke-[2.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m0 0l-5-5m5 5l5-5" />
                      </svg>
                    </span>
                  </div>
                </th>
                <th class="py-2 px-2 text-center w-[100px] sticky top-0 bg-slate-100 z-10 border-r border-slate-200 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Giá Phòng</th>
                <th
                  @click="toggleSort('bookingName')"
                  class="py-2 px-2 text-center w-[220px] sticky top-0 bg-slate-100 z-10 border-r border-slate-200 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border cursor-pointer select-none hover:bg-slate-200/70 transition-colors group whitespace-nowrap"
                  :title="sortKey === 'bookingName' ? (sortDir === 'asc' ? 'Đang xếp tăng dần - Nhấp để xếp giảm dần' : 'Đang xếp giảm dần - Nhấp để hủy sắp xếp') : 'Nhấp để sắp xếp theo Tên Đăng Ký'"
                >
                  <div class="inline-flex items-center justify-center gap-1">
                    <span>Tên Đăng Ký</span>
                    <span
                      class="inline-flex items-center justify-center shrink-0 transition-colors ml-0.5"
                      :class="sortKey === 'bookingName'
                        ? 'text-[#006bdb]'
                        : 'text-slate-400 group-hover:text-slate-600'"
                    >
                      <svg v-if="sortKey !== 'bookingName'" class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M7 16V4m0 0L3 8m4-4l4 4m6 4v12m0 0l4-4m-4 4l-4-4" />
                      </svg>
                      <svg v-else-if="sortDir === 'asc'" class="w-3.5 h-3.5 stroke-[2.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 19V5m0 0l-5 5m5-5l5 5" />
                      </svg>
                      <svg v-else class="w-3.5 h-3.5 stroke-[2.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m0 0l-5-5m5 5l5-5" />
                      </svg>
                    </span>
                  </div>
                </th>
                <th class="py-2 px-2 text-center w-[130px] sticky top-0 bg-slate-100 z-10 border-r border-slate-200 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Tình Trạng Đăng Ký</th>
                <th class="py-2 px-2 text-center w-[130px] sticky top-0 bg-slate-100 z-10 border-r border-slate-200 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Loại Phòng</th>
                <th
                  @click="toggleSort('arrivalDate')"
                  class="py-2 px-2 text-center w-[100px] sticky top-0 bg-slate-100 z-10 border-r border-slate-200 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border cursor-pointer select-none hover:bg-slate-200/70 transition-colors group whitespace-nowrap"
                  :title="sortKey === 'arrivalDate' ? (sortDir === 'asc' ? 'Đang xếp tăng dần - Nhấp để xếp giảm dần' : 'Đang xếp giảm dần - Nhấp để hủy sắp xếp') : 'Nhấp để sắp xếp theo Ngày Đến'"
                >
                  <div class="inline-flex items-center justify-center gap-1">
                    <span>Ngày Đến</span>
                    <span
                      class="inline-flex items-center justify-center shrink-0 transition-colors ml-0.5"
                      :class="sortKey === 'arrivalDate'
                        ? 'text-[#006bdb]'
                        : 'text-slate-400 group-hover:text-slate-600'"
                    >
                      <svg v-if="sortKey !== 'arrivalDate'" class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M7 16V4m0 0L3 8m4-4l4 4m6 4v12m0 0l4-4m-4 4l-4-4" />
                      </svg>
                      <svg v-else-if="sortDir === 'asc'" class="w-3.5 h-3.5 stroke-[2.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 19V5m0 0l-5 5m5-5l5 5" />
                      </svg>
                      <svg v-else class="w-3.5 h-3.5 stroke-[2.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m0 0l-5-5m5 5l5-5" />
                      </svg>
                    </span>
                  </div>
                </th>
                <th
                  @click="toggleSort('departureDate')"
                  class="py-2 px-2 text-center w-[100px] sticky top-0 bg-slate-100 z-10 border-r border-slate-200 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border cursor-pointer select-none hover:bg-slate-200/70 transition-colors group whitespace-nowrap"
                  :title="sortKey === 'departureDate' ? (sortDir === 'asc' ? 'Đang xếp tăng dần - Nhấp để xếp giảm dần' : 'Đang xếp giảm dần - Nhấp để hủy sắp xếp') : 'Nhấp để sắp xếp theo Ngày Đi'"
                >
                  <div class="inline-flex items-center justify-center gap-1">
                    <span>Ngày Đi</span>
                    <span
                      class="inline-flex items-center justify-center shrink-0 transition-colors ml-0.5"
                      :class="sortKey === 'departureDate'
                        ? 'text-[#006bdb]'
                        : 'text-slate-400 group-hover:text-slate-600'"
                    >
                      <svg v-if="sortKey !== 'departureDate'" class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M7 16V4m0 0L3 8m4-4l4 4m6 4v12m0 0l4-4m-4 4l-4-4" />
                      </svg>
                      <svg v-else-if="sortDir === 'asc'" class="w-3.5 h-3.5 stroke-[2.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 19V5m0 0l-5 5m5-5l5 5" />
                      </svg>
                      <svg v-else class="w-3.5 h-3.5 stroke-[2.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m0 0l-5-5m5 5l5-5" />
                      </svg>
                    </span>
                  </div>
                </th>
                <th class="py-2 px-2 text-center w-[75px] sticky top-0 bg-slate-100 z-10 border-r border-slate-200 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Đêm Phòng</th>
                <th class="py-2 px-2 text-center w-[65px] sticky top-0 bg-slate-100 z-10 border-r border-slate-200 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Người Lớn</th>
                <th class="py-2 px-2 text-center w-[65px] sticky top-0 bg-slate-100 z-10 border-r border-slate-200 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Trẻ Em</th>
                <th class="py-2 px-2 text-center w-[90px] sticky top-0 bg-slate-100 z-10 border-r border-slate-200 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Mã Giá Phòng</th>
                <th class="py-2 px-2 text-center w-[110px] sticky top-0 bg-slate-100 z-10 border-r border-slate-200 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Tổng Phòng</th>
                <th class="py-2 px-2 text-center w-[180px] sticky top-0 bg-slate-100 z-10 border-r border-slate-200 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Yêu Cầu ĐB</th>
                <th class="py-2 px-2 text-center w-[170px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border-r border-slate-200 border">Công Ty</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="sortedArrivalsData.length === 0 && !isLoading">
                <td colspan="15" class="p-8 text-center text-[#A8B0BF] font-normal border-slate-200">
                  Không có danh sách phòng đến trong ngày này.
                </td>
              </tr>
              <template v-for="booking in sortedArrivalsData" :key="booking.id">
                <!-- Group Header Banner Row (Layout theo Dòng 49 & Dòng 51) -->
                <tr class="border-b border-t border-slate-200 bg-[#edf5fc]">
                  <td colspan="15" class="py-2 px-3 border-slate-200">
                    <div class="flex items-start gap-2 text-xs">
                      <!-- Nút thu gọn / mở rộng +/- -->
                      <button
                        @click="toggleCollapse(booking.id)"
                        type="button"
                        class="w-4 h-4 mt-0.5 rounded bg-[#c9eeff] hover:bg-[#8ecefa] text-[#0369a1] font-bold flex items-center justify-center select-none cursor-pointer border-none transition-colors shrink-0 text-xs"
                      >
                        {{ collapsedBookings[booking.id] ? '+' : '-' }}
                      </button>
                      
                      <div class="flex flex-col gap-1 min-w-0 flex-1 text-xs leading-relaxed text-[#000000D9]">
                        <!-- Dòng 1: Thông tin booking + Cụm Đặt cọc & Tổng tiền ở giữa (bỏ khung ngoài) -->
                        <div class="flex items-center justify-between gap-4 flex-wrap">
                          <div class="flex items-baseline flex-wrap gap-x-2 text-xs">
                            <span class="font-normal text-[#000000D9]">
                              Booking
                              <span
                                @dblclick="handleOpenBooking(booking.id, booking.bookingCode)"
                                class="font-semibold text-sky-700 cursor-pointer hover:underline"
                                title="Nhấp đúp để mở Tạo đăng ký"
                              >
                                {{ booking.id }}
                              </span>:
                              <strong class="font-semibold text-[#000000D9] uppercase ml-1">{{ booking.bookingName }}</strong>
                            </span>
                            <span class="text-[#000000D9]">
                              {{ booking.arrivalDate }}~{{ booking.departureDate }} _ Room Night: {{ booking.roomNight }} _ Phòng: {{ booking.roomsCount }}
                            </span>
                          </div>

                          <!-- Đặt cọc & Tổng tiền: Bỏ khung ngoài, đưa vào giữa thanh booking -->
                          <div class="flex items-center gap-6 text-xs font-semibold whitespace-nowrap mx-auto text-[#000000D9]">
                            <span>Đặt cọc: <span class="font-bold text-amber-700 tabular-nums">{{ formatMoney(booking.deposit) }}</span></span>
                            <span>Tổng tiền: <span class="font-bold text-emerald-700 tabular-nums">{{ formatMoney(booking.totalAmount) }}</span></span>
                          </div>
                        </div>

                        <!-- Dòng 2: Ghi chú booking: Xuống dòng rõ ràng, break-words -->
                        <div v-if="booking.notes" class="text-[#000000D9] font-normal whitespace-pre-wrap break-words text-xs mt-0.5">
                          <span class="font-semibold text-[#000000D9]">Ghi chú:</span> {{ getCleanNote(booking.notes) }}
                        </div>
                      </div>
                    </div>
                  </td>
                </tr>

                <!-- Child Room Rows: Cột Phòng ở vị trí số 2 ngay sau Mã ĐK -->
                <tr
                  v-if="!collapsedBookings[booking.id]"
                  v-for="(room, rIdx) in booking.rooms"
                  :key="`${booking.id}-room-${rIdx}`"
                  class="border-b border-slate-100 h-8 hover:bg-slate-50 transition-colors text-xs font-normal"
                >
                  <td
                    class="py-1.5 px-2.5 text-sky-700 text-center cursor-pointer hover:underline select-none border-slate-200"
                    @dblclick="handleOpenBooking(booking.id, booking.bookingCode)"
                    title="Nhấp đúp để mở Tạo đăng ký"
                  >
                    {{ booking.id }}
                  </td>
                  <td class="py-1.5 px-2 text-center text-[#000000D9] border-slate-200 font-semibold">
                    {{ room.roomNumber }}
                  </td>
                  <td class="py-1.5 px-2 text-right text-[#000000D9] border-slate-200 tabular-nums">
                    {{ formatMoney(room.price) }}
                  </td>
                  <td class="py-1.5 px-2.5 text-[#000000D9] break-words whitespace-normal leading-tight border-slate-200">
                    {{ booking.bookingName }}
                  </td>
                  <td class="py-1.5 px-2 text-center text-[#000000D9] border-slate-200">
                    {{ room.status }}
                  </td>
                  <td class="py-1.5 px-2 text-[#000000D9] truncate border-slate-200">
                    {{ room.roomType }}
                  </td>
                  <td class="py-1.5 px-2 text-center text-[#000000D9] border-slate-200">
                    {{ room.arrivalDate }}
                  </td>
                  <td class="py-1.5 px-2 text-center text-[#000000D9] border-slate-200">
                    {{ room.departureDate }}
                  </td>
                  <td class="py-1.5 px-2 text-center text-[#000000D9] border-slate-200">
                    {{ room.nights }}
                  </td>
                  <td class="py-1.5 px-2 text-center text-[#000000D9] border-slate-200">
                    {{ room.adults }}
                  </td>
                  <td class="py-1.5 px-2 text-center text-[#000000D9] border-slate-200" :class="{ 'text-sky-600 font-medium': room.children > 0 }">
                    {{ room.children }}
                  </td>
                  <td class="py-1.5 px-2 text-center text-[#000000D9] border-slate-200">
                    {{ room.rateCode }}
                  </td>
                  <td class="py-1.5 px-2 text-right text-[#000000D9] border-slate-200 tabular-nums">
                    {{ formatMoney(room.roomTotal) }}
                  </td>
                  <td class="py-1.5 px-2.5 text-[#000000D9] truncate border-slate-200" :title="room.specialRequest">
                    {{ room.specialRequest }}
                  </td>
                  <td class="py-1.5 px-2.5 text-[#000000D9] break-words whitespace-normal leading-tight border-slate-200">
                    {{ room.company }}
                  </td>
                </tr>
              </template>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Tab 2: Departures Page ("Phòng đi") -->
      <div v-else-if="activeTab === 'departures'" class="p-3 flex-1 flex flex-col overflow-hidden">
        <div class="bg-white rounded-lg border border-slate-200 shadow-sm overflow-auto flex-1 max-h-full">
          <table class="w-full text-left border-collapse text-xs min-w-[1600px] table-fixed">
            <thead>
              <tr class="bg-slate-100 border-b border-slate-200 text-[#000000D9] font-semibold select-none h-9 text-xs">
                <th
                  @click="toggleSort('id')"
                  class="py-2 px-2 text-center w-[115px] sticky top-0 bg-slate-100 z-10 border-r border-slate-200 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border cursor-pointer select-none hover:bg-slate-200/70 transition-colors group whitespace-nowrap"
                  :title="sortKey === 'id' ? (sortDir === 'asc' ? 'Đang xếp tăng dần - Nhấp để xếp giảm dần' : 'Đang xếp giảm dần - Nhấp để hủy sắp xếp') : 'Nhấp để sắp xếp theo Mã Đăng Ký'"
                >
                  <div class="inline-flex items-center justify-center gap-1">
                    <span>Mã Đăng Ký</span>
                    <span
                      class="inline-flex items-center justify-center shrink-0 transition-colors ml-0.5"
                      :class="sortKey === 'id'
                        ? 'text-[#006bdb]'
                        : 'text-slate-400 group-hover:text-slate-600'"
                    >
                      <svg v-if="sortKey !== 'id'" class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M7 16V4m0 0L3 8m4-4l4 4m6 4v12m0 0l4-4m-4 4l-4-4" />
                      </svg>
                      <svg v-else-if="sortDir === 'asc'" class="w-3.5 h-3.5 stroke-[2.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 19V5m0 0l-5 5m5-5l5 5" />
                      </svg>
                      <svg v-else class="w-3.5 h-3.5 stroke-[2.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m0 0l-5-5m5 5l5-5" />
                      </svg>
                    </span>
                  </div>
                </th>
                <th
                  @click="toggleSort('room')"
                  class="py-2 px-2 text-center w-[80px] sticky top-0 bg-slate-100 z-10 border-r border-slate-200 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border cursor-pointer select-none hover:bg-slate-200/70 transition-colors group whitespace-nowrap"
                  :title="sortKey === 'room' ? (sortDir === 'asc' ? 'Đang xếp tăng dần - Nhấp để xếp giảm dần' : 'Đang xếp giảm dần - Nhấp để hủy sắp xếp') : 'Nhấp để sắp xếp theo Phòng'"
                >
                  <div class="inline-flex items-center justify-center gap-1">
                    <span>Phòng</span>
                    <span
                      class="inline-flex items-center justify-center shrink-0 transition-colors ml-0.5"
                      :class="sortKey === 'room'
                        ? 'text-[#006bdb]'
                        : 'text-slate-400 group-hover:text-slate-600'"
                    >
                      <svg v-if="sortKey !== 'room'" class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M7 16V4m0 0L3 8m4-4l4 4m6 4v12m0 0l4-4m-4 4l-4-4" />
                      </svg>
                      <svg v-else-if="sortDir === 'asc'" class="w-3.5 h-3.5 stroke-[2.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 19V5m0 0l-5 5m5-5l5 5" />
                      </svg>
                      <svg v-else class="w-3.5 h-3.5 stroke-[2.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m0 0l-5-5m5 5l5-5" />
                      </svg>
                    </span>
                  </div>
                </th>
                <th class="py-2 px-2 text-center w-[100px] sticky top-0 bg-slate-100 z-10 border-r border-slate-200 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Giá Phòng</th>
                <th
                  @click="toggleSort('bookingName')"
                  class="py-2 px-2 text-center w-[220px] sticky top-0 bg-slate-100 z-10 border-r border-slate-200 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border cursor-pointer select-none hover:bg-slate-200/70 transition-colors group whitespace-nowrap"
                  :title="sortKey === 'bookingName' ? (sortDir === 'asc' ? 'Đang xếp tăng dần - Nhấp để xếp giảm dần' : 'Đang xếp giảm dần - Nhấp để hủy sắp xếp') : 'Nhấp để sắp xếp theo Tên Đăng Ký'"
                >
                  <div class="inline-flex items-center justify-center gap-1">
                    <span>Tên Đăng Ký</span>
                    <span
                      class="inline-flex items-center justify-center shrink-0 transition-colors ml-0.5"
                      :class="sortKey === 'bookingName'
                        ? 'text-[#006bdb]'
                        : 'text-slate-400 group-hover:text-slate-600'"
                    >
                      <svg v-if="sortKey !== 'bookingName'" class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M7 16V4m0 0L3 8m4-4l4 4m6 4v12m0 0l4-4m-4 4l-4-4" />
                      </svg>
                      <svg v-else-if="sortDir === 'asc'" class="w-3.5 h-3.5 stroke-[2.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 19V5m0 0l-5 5m5-5l5 5" />
                      </svg>
                      <svg v-else class="w-3.5 h-3.5 stroke-[2.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m0 0l-5-5m5 5l5-5" />
                      </svg>
                    </span>
                  </div>
                </th>
                <th class="py-2 px-2 text-center w-[130px] sticky top-0 bg-slate-100 z-10 border-r border-slate-200 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Tình Trạng Đăng Ký</th>
                <th class="py-2 px-2 text-center w-[130px] sticky top-0 bg-slate-100 z-10 border-r border-slate-200 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Loại Phòng</th>
                <th
                  @click="toggleSort('arrivalDate')"
                  class="py-2 px-2 text-center w-[100px] sticky top-0 bg-slate-100 z-10 border-r border-slate-200 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border cursor-pointer select-none hover:bg-slate-200/70 transition-colors group whitespace-nowrap"
                  :title="sortKey === 'arrivalDate' ? (sortDir === 'asc' ? 'Đang xếp tăng dần - Nhấp để xếp giảm dần' : 'Đang xếp giảm dần - Nhấp để hủy sắp xếp') : 'Nhấp để sắp xếp theo Ngày Đến'"
                >
                  <div class="inline-flex items-center justify-center gap-1">
                    <span>Ngày Đến</span>
                    <span
                      class="inline-flex items-center justify-center shrink-0 transition-colors ml-0.5"
                      :class="sortKey === 'arrivalDate'
                        ? 'text-[#006bdb]'
                        : 'text-slate-400 group-hover:text-slate-600'"
                    >
                      <svg v-if="sortKey !== 'arrivalDate'" class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M7 16V4m0 0L3 8m4-4l4 4m6 4v12m0 0l4-4m-4 4l-4-4" />
                      </svg>
                      <svg v-else-if="sortDir === 'asc'" class="w-3.5 h-3.5 stroke-[2.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 19V5m0 0l-5 5m5-5l5 5" />
                      </svg>
                      <svg v-else class="w-3.5 h-3.5 stroke-[2.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m0 0l-5-5m5 5l5-5" />
                      </svg>
                    </span>
                  </div>
                </th>
                <th
                  @click="toggleSort('departureDate')"
                  class="py-2 px-2 text-center w-[100px] sticky top-0 bg-slate-100 z-10 border-r border-slate-200 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border cursor-pointer select-none hover:bg-slate-200/70 transition-colors group whitespace-nowrap"
                  :title="sortKey === 'departureDate' ? (sortDir === 'asc' ? 'Đang xếp tăng dần - Nhấp để xếp giảm dần' : 'Đang xếp giảm dần - Nhấp để hủy sắp xếp') : 'Nhấp để sắp xếp theo Ngày Đi'"
                >
                  <div class="inline-flex items-center justify-center gap-1">
                    <span>Ngày Đi</span>
                    <span
                      class="inline-flex items-center justify-center shrink-0 transition-colors ml-0.5"
                      :class="sortKey === 'departureDate'
                        ? 'text-[#006bdb]'
                        : 'text-slate-400 group-hover:text-slate-600'"
                    >
                      <svg v-if="sortKey !== 'departureDate'" class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M7 16V4m0 0L3 8m4-4l4 4m6 4v12m0 0l4-4m-4 4l-4-4" />
                      </svg>
                      <svg v-else-if="sortDir === 'asc'" class="w-3.5 h-3.5 stroke-[2.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 19V5m0 0l-5 5m5-5l5 5" />
                      </svg>
                      <svg v-else class="w-3.5 h-3.5 stroke-[2.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m0 0l-5-5m5 5l5-5" />
                      </svg>
                    </span>
                  </div>
                </th>
                <th class="py-2 px-2 text-center w-[75px] sticky top-0 bg-slate-100 z-10 border-r border-slate-200 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Đêm Phòng</th>
                <th class="py-2 px-2 text-center w-[65px] sticky top-0 bg-slate-100 z-10 border-r border-slate-200 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Người Lớn</th>
                <th class="py-2 px-2 text-center w-[65px] sticky top-0 bg-slate-100 z-10 border-r border-slate-200 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Trẻ Em</th>
                <th class="py-2 px-2 text-center w-[90px] sticky top-0 bg-slate-100 z-10 border-r border-slate-200 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Mã Giá Phòng</th>
                <th class="py-2 px-2 text-center w-[105px] sticky top-0 bg-slate-100 z-10 border-r border-slate-200 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Tổng DV</th>
                <th class="py-2 px-2 text-center w-[105px] sticky top-0 bg-slate-100 z-10 border-r border-slate-200 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Tổng TT</th>
                <th class="py-2 px-2 text-center w-[180px] sticky top-0 bg-slate-100 z-10 border-r border-slate-200 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Yêu Cầu ĐB</th>
                <th class="py-2 px-2 text-center w-[170px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border-r border-slate-200 border">Công Ty</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="sortedDeparturesData.length === 0 && !isLoading">
                <td colspan="16" class="p-8 text-center text-[#A8B0BF] font-normal border-slate-200">
                  Không có danh sách phòng đi trong ngày này.
                </td>
              </tr>
              <template v-for="booking in sortedDeparturesData" :key="booking.id">
                <!-- Group Header Banner Row (Layout theo Dòng 49 & Dòng 51) -->
                <tr class="border-b border-t border-slate-200 bg-[#edf5fc]">
                  <td colspan="12" class="py-2 px-3 border-slate-200">
                    <div class="flex items-start justify-between gap-4 text-xs">
                      <!-- Left Info String -->
                      <div class="flex items-start gap-2 min-w-0 flex-1">
                        <button
                          @click="toggleCollapse(booking.id)"
                          type="button"
                          class="w-4 h-4 mt-0.5 rounded bg-[#c9eeff] hover:bg-[#8ecefa] text-[#0369a1] font-bold flex items-center justify-center select-none cursor-pointer border-none transition-colors shrink-0 text-xs"
                        >
                          {{ collapsedBookings[booking.id] ? '+' : '-' }}
                        </button>
                        
                        <div class="flex flex-col gap-0.5 min-w-0 flex-1 text-xs leading-relaxed text-[#000000D9]">
                          <div class="flex items-baseline flex-wrap gap-x-2 text-xs">
                            <span class="font-normal text-[#000000D9]">
                              Booking
                              <span
                                @dblclick="handleOpenBooking(booking.id, booking.bookingCode)"
                                class="font-semibold text-sky-700 cursor-pointer hover:underline"
                                title="Nhấp đúp để mở Tạo đăng ký"
                              >
                                {{ booking.id }}
                              </span>:
                              <strong class="font-semibold text-[#000000D9] uppercase ml-1">{{ booking.bookingName }}</strong>
                            </span>
                            <span class="text-[#000000D9]">
                              {{ booking.arrivalDate }}~{{ booking.departureDate }} _ Room Night: {{ booking.roomNight }} _ Phòng: {{ booking.roomsCount }}
                            </span>
                          </div>
                          <!-- Ghi chú booking: Xuống dòng rõ ràng, break-words -->
                          <div v-if="booking.notes" class="text-[#000000D9] font-normal whitespace-pre-wrap break-words text-xs mt-1">
                            <span class="font-semibold text-[#000000D9]">Ghi chú:</span> {{ getCleanNote(booking.notes) }}
                          </div>
                        </div>
                      </div>
                    </div>
                  </td>
                  <!-- Tổng DV / Tổng TT nằm ngay dưới cột Tổng DV, Tổng TT để không phải kéo ngang -->
                  <td class="py-2 px-2 text-right align-top text-xs font-semibold text-[#000000D9] border-slate-200 tabular-nums">
                    {{ formatMoney(booking.totalServices) }}
                  </td>
                  <td class="py-2 px-2 text-right align-top text-xs font-semibold text-emerald-700 border-slate-200 tabular-nums">
                    {{ formatMoney(booking.totalPayment) }}
                  </td>
                  <td colspan="2" class="border-slate-200"></td>
                </tr>

                <!-- Child Room Rows: Cột Phòng ở vị trí số 2 ngay sau Mã ĐK -->
                <tr
                  v-if="!collapsedBookings[booking.id]"
                  v-for="(room, rIdx) in booking.rooms"
                  :key="`${booking.id}-room-${rIdx}`"
                  class="border-b border-slate-100 h-8 hover:bg-slate-50 transition-colors text-xs font-normal"
                >
                  <td
                    class="py-1.5 px-2.5 text-sky-700 text-center cursor-pointer hover:underline select-none border-slate-200"
                    @dblclick="handleOpenBooking(booking.id, booking.bookingCode)"
                    title="Nhấp đúp để mở Tạo đăng ký"
                  >
                    {{ booking.id }}
                  </td>
                  <td class="py-1.5 px-2 text-center text-[#000000D9] border-slate-200 font-semibold">
                    {{ room.roomNumber }}
                  </td>
                  <td class="py-1.5 px-2 text-right text-[#000000D9] border-slate-200 tabular-nums">
                    {{ formatMoney(room.price) }}
                  </td>
                  <td class="py-1.5 px-2.5 text-[#000000D9] break-words whitespace-normal leading-tight border-slate-200">
                    {{ booking.bookingName }}
                  </td>
                  <td class="py-1.5 px-2 text-center text-[#000000D9] border-slate-200">
                    {{ room.status }}
                  </td>
                  <td class="py-1.5 px-2 text-[#000000D9] truncate border-slate-200">
                    {{ room.roomType }}
                  </td>
                  <td class="py-1.5 px-2 text-center text-[#000000D9] border-slate-200">
                    {{ room.arrivalDate }}
                  </td>
                  <td class="py-1.5 px-2 text-center text-[#000000D9] border-slate-200">
                    {{ room.departureDate }}
                  </td>
                  <td class="py-1.5 px-2 text-center text-[#000000D9] border-slate-200">
                    {{ room.nights }}
                  </td>
                  <td class="py-1.5 px-2 text-center text-[#000000D9] border-slate-200">
                    {{ room.adults }}
                  </td>
                  <td class="py-1.5 px-2 text-center text-[#000000D9] border-slate-200" :class="{ 'text-sky-600 font-medium': room.children > 0 }">
                    {{ room.children }}
                  </td>
                  <td class="py-1.5 px-2 text-center text-[#000000D9] border-slate-200">
                    {{ room.rateCode }}
                  </td>
                  <td class="py-1.5 px-2 text-right text-[#000000D9] border-slate-200 tabular-nums">
                    {{ formatMoney(room.totalServices) }}
                  </td>
                  <td class="py-1.5 px-2 text-right text-emerald-700 border-slate-200 tabular-nums">
                    {{ formatMoney(room.totalPayment) }}
                  </td>
                  <td class="py-1.5 px-2.5 text-[#000000D9] truncate border-slate-200" :title="room.specialRequest">
                    {{ room.specialRequest }}
                  </td>
                  <td class="py-1.5 px-2.5 text-[#000000D9] break-words whitespace-normal leading-tight border-slate-200">
                    {{ room.company }}
                  </td>
                </tr>
              </template>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Tab 3: Pending Registration / Confirmation Page -->
      <div v-else-if="activeTab === 'pending'" class="p-3 flex-1 flex flex-col overflow-hidden">
        <div class="bg-white rounded-lg border border-slate-200 shadow-sm overflow-auto flex-1 max-h-full">
          <table class="w-full text-left border-collapse text-xs min-w-[1600px] table-fixed">
            <thead>
              <tr class="bg-slate-100 border-b border-slate-200 text-[#000000D9] font-semibold select-none h-9 text-xs">
                <th class="p-2 border-r border-slate-200 text-center w-[50px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">STT</th>
                <th class="p-2 border-r border-slate-200 text-center w-[120px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Mã ĐK</th>
                <th class="p-2 border-r border-slate-200 text-center w-[200px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Tên Đăng Ký</th>
                <th class="p-2 border-r border-slate-200 text-center w-[140px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Tình Trạng Đăng Ký</th>
                <th class="p-2 border-r border-slate-200 text-center w-[180px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Công Ty</th>
                <th class="p-2 border-r border-slate-200 text-center w-[110px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Ngày Xác Nhận</th>
                <th class="p-2 border-r border-slate-200 text-center w-[100px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Ngày Đến</th>
                <th class="p-2 border-r border-slate-200 text-center w-[100px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Ngày Đi</th>
                <th class="p-2 border-r border-slate-200 text-center w-[70px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Đêm</th>
                <th class="p-2 border-r border-slate-200 text-center w-[160px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Loại Phòng</th>
                <th class="p-2 border-r border-slate-200 text-center w-[110px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Đặt Cọc</th>
                <th class="p-2 border-r border-slate-200 text-center w-[150px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Liên Hệ</th>
                <th class="p-2 text-center w-[250px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border-r border-slate-200 border">Ghi Chú (Sale)</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="pendingConfirmationData.length === 0 && !isLoading">
                <td colspan="13" class="p-8 text-center text-[#A8B0BF] font-normal border-slate-200">
                  Không có đăng ký nào chờ xác nhận trong giai đoạn này.
                </td>
              </tr>
              <template v-for="dateGroup in sortedPendingDates" :key="dateGroup">
                <!-- Group Header Row (Date group) -->
                <tr class="group border-b border-slate-200 h-9 bg-slate-50/80">
                  <td class="p-2 border-slate-200 text-center bg-white group-hover:bg-[#bdecfe]/40 transition-colors">
                    <button
                      @click="toggleGroupCollapse('pending-' + dateGroup)"
                      type="button"
                      class="w-4 h-4 rounded bg-[#c9eeff] hover:bg-[#8ecefa] text-[#0369a1] font-bold flex items-center justify-center select-none cursor-pointer border-none transition-colors shrink-0 text-xs mx-auto"
                    >
                      {{ isGroupCollapsed('pending-' + dateGroup) ? '+' : '-' }}
                    </button>
                  </td>
                  <td colspan="12" class="p-2.5 text-left font-semibold text-[#000000D9] bg-white group-hover:bg-[#bdecfe]/40 transition-colors border-slate-200">
                    {{ formatDateInput(dateGroup) }}
                  </td>
                </tr>

                <!-- Child Rows -->
                <tr
                  v-if="!isGroupCollapsed('pending-' + dateGroup)"
                  v-for="(item, idx) in pendingGroups[dateGroup]"
                  :key="item.id"
                  class="group border-b border-slate-200 h-8 hover:bg-[#bdecfe]/30 transition-colors text-xs font-normal"
                >
                  <td class="p-2 border-slate-200 text-center text-[#000000D9]">
                    {{ idx + 1 }}
                  </td>
                  <td
                    class="p-2 border-slate-200 text-center text-sky-700 cursor-pointer hover:underline select-none"
                    @dblclick="handleOpenBooking(item.id, item.bookingCode)"
                    title="Nhấp đúp để mở Tạo đăng ký"
                  >
                    {{ item.id }}
                  </td>
                  <td class="p-2 border-slate-200 text-[#000000D9] break-words whitespace-normal leading-tight">
                    {{ item.bookingName }}
                  </td>
                  <td class="p-2 border-slate-200 text-center text-[#000000D9]">
                    {{ item.status }}
                  </td>
                  <td class="p-2 border-slate-200 text-[#000000D9] break-words whitespace-normal leading-tight">
                    {{ item.company }}
                  </td>
                  <td class="p-2 border-slate-200 text-center text-[#000000D9]">
                    {{ formatDateInput(item.confirmDate) }}
                  </td>
                  <td class="p-2 border-slate-200 text-center text-[#000000D9]">
                    {{ formatDateInput(item.arrivalDate) }}
                  </td>
                  <td class="p-2 border-slate-200 text-center text-[#000000D9]">
                    {{ formatDateInput(item.departureDate) }}
                  </td>
                  <td class="p-2 border-slate-200 text-center text-[#000000D9]">
                    {{ item.nights }}
                  </td>
                  <td class="p-2 border-slate-200 text-[#000000D9] truncate" :title="item.roomTypes">
                    {{ item.roomTypes }}
                  </td>
                  <td class="p-2 border-slate-200 text-right text-[#000000D9] tabular-nums">
                    {{ formatMoney(item.deposit) }}
                  </td>
                  <td class="p-2 border-slate-200 text-[#000000D9] truncate" :title="item.contact">
                    {{ item.contact }}
                  </td>
                  <td class="p-1 border-slate-200">
                    <div class="flex items-center gap-1 w-full">
                      <input
                        type="text"
                        v-model="item.notes"
                        :disabled="!canEditPendingNote || !editingNotes[item.id]"
                        placeholder="Ghi chú xác nhận"
                        class="flex-1 min-w-0 border rounded px-2 py-0.5 text-xs transition-all h-7 shadow-sm font-normal"
                        :class="[canEditPendingNote && editingNotes[item.id] ? 'bg-white border-sky-400 text-[#000000D9] focus:outline-none focus:ring-1 focus:ring-sky-500' : 'bg-slate-50 border-slate-200 text-slate-500 cursor-not-allowed select-none']"
                      />
                      
                      <!-- Save Button: Xanh đồng bộ theme, nổi bật khi cho thao tác -->
                      <button
                        v-if="canEditPendingNote"
                        v-feature="['fo.booking.edit', 'Sửa ghi chú công việc']"
                        @click="saveNote(item)"
                        :disabled="!editingNotes[item.id]"
                        type="button"
                        class="w-7 h-7 rounded flex items-center justify-center border-none transition-all shadow-sm shrink-0"
                        :class="[
                          editingNotes[item.id]
                            ? 'bg-[#006bdb] hover:bg-[#0056b3] text-white cursor-pointer shadow ring-2 ring-blue-300'
                            : 'bg-slate-200 text-slate-400 cursor-not-allowed opacity-60'
                        ]"
                        title="Lưu ghi chú"
                      >
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                          <path stroke-linecap="round" stroke-linejoin="round" d="M19 21H5a2 2 0 01-2-2V5a2 2 0 012-2h11l5 5v11a2 2 0 01-2 2z" />
                          <path stroke-linecap="round" stroke-linejoin="round" d="M17 21v-8H7v8" />
                          <path stroke-linecap="round" stroke-linejoin="round" d="M7 3v5h8" />
                        </svg>
                      </button>
                      
                      <!-- Edit Button: Sắc nét, dễ bấm -->
                      <button
                        v-if="canEditPendingNote"
                        v-feature="['fo.booking.edit', 'Sửa ghi chú công việc']"
                        @click="toggleEditNote(item.id)"
                        type="button"
                        class="w-7 h-7 rounded flex items-center justify-center border-none transition-all shadow-sm shrink-0 bg-sky-500 hover:bg-sky-600 text-white cursor-pointer"
                        title="Chỉnh sửa ghi chú"
                      >
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                          <path stroke-linecap="round" stroke-linejoin="round" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                        </svg>
                      </button>
                    </div>
                  </td>
                </tr>
              </template>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Tab 4: Shuttle Service Page (Đón tiễn khách) -->
      <div v-else-if="activeTab === 'shuttle'" class="p-3 flex-1 flex flex-col overflow-hidden">
        <div class="bg-white rounded-lg border border-slate-200 shadow-sm overflow-auto flex-1 max-h-full">
          <table class="w-full text-left border-collapse text-xs min-w-[1300px] table-fixed">
            <thead>
              <tr class="bg-slate-100 border-b border-slate-200 text-[#000000D9] font-semibold select-none h-9 text-xs">
                <th class="p-2 border-r border-slate-200 text-center w-[50px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">STT</th>
                <th class="p-2 border-r border-slate-200 text-center w-[120px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Mã ĐK</th>
                <th class="p-2 border-r border-slate-200 text-center w-[180px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Tên Đăng Ký</th>
                <th class="p-2 border-r border-slate-200 text-center w-[90px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Phòng</th>
                <th class="p-2 border-r border-slate-200 text-center w-[160px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Khách Hàng</th>
                <th class="p-2 border-r border-slate-200 text-center w-[120px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Loại Đưa Đón</th>
                <th class="p-2 border-r border-slate-200 text-center w-[110px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Chuyến Bay</th>
                <th class="p-2 border-r border-slate-200 text-center w-[80px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Giờ</th>
                <th class="p-2 border-r border-slate-200 text-center w-[60px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Pax</th>
                <th class="p-2 border-r border-slate-200 text-center w-[180px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Phương Tiện</th>
                <th class="p-2 border-r border-slate-200 text-center w-[160px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Ghi Chú</th>
                <th class="p-2 text-center w-[100px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border-r border-slate-200 border">Trạng Thái</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="shuttleData.length === 0 && !isLoading">
                <td colspan="12" class="p-8 text-center text-[#A8B0BF] font-normal border-slate-200">
                  Không có thông tin đón tiễn khách trong ngày này.
                </td>
              </tr>
              <template v-for="dateGroup in sortedShuttleDates" :key="dateGroup">
                <!-- Group Header Row -->
                <tr class="group border-b border-slate-200 h-9 bg-slate-50/80">
                  <td class="p-2 border-slate-200 text-center bg-white group-hover:bg-[#bdecfe]/40 transition-colors">
                    <button
                      @click="toggleGroupCollapse('shuttle-' + dateGroup)"
                      type="button"
                      class="w-4 h-4 rounded bg-[#c9eeff] hover:bg-[#8ecefa] text-[#0369a1] font-bold flex items-center justify-center select-none cursor-pointer border-none transition-colors shrink-0 text-xs mx-auto"
                    >
                      {{ isGroupCollapsed('shuttle-' + dateGroup) ? '+' : '-' }}
                    </button>
                  </td>
                  <td colspan="11" class="p-2 border-slate-200 text-left font-semibold text-[#000000D9] bg-white group-hover:bg-[#bdecfe]/40 transition-colors">
                    {{ dateGroup }}
                  </td>
                </tr>

                <!-- Child Rows -->
                <tr
                  v-if="!isGroupCollapsed('shuttle-' + dateGroup)"
                  v-for="(item, sIdx) in shuttleGroups[dateGroup]"
                  :key="item.id + '-' + sIdx"
                  class="group border-b border-slate-200 h-8 hover:bg-[#bdecfe]/30 transition-colors text-xs font-normal"
                >
                  <td class="p-2 border-slate-200 text-center text-[#000000D9]">
                    {{ sIdx + 1 }}
                  </td>
                  <td
                    class="p-2 border-slate-200 text-center text-sky-700 cursor-pointer hover:underline select-none"
                    @dblclick="handleOpenBooking(item.id, item.bookingCode)"
                    title="Nhấp đúp để mở Tạo đăng ký"
                  >
                    {{ item.id }}
                  </td>
                  <td class="p-2 border-slate-200 text-[#000000D9] break-words whitespace-normal leading-tight">
                    {{ item.bookingName }}
                  </td>
                  <td class="p-2 border-slate-200 text-center text-[#000000D9] font-medium">
                    {{ item.roomNumber }}
                  </td>
                  <td class="p-2 border-slate-200 text-[#000000D9]">
                    {{ item.guestName }}
                  </td>
                  <td class="p-2 border-slate-200 text-center text-sky-700">
                    {{ item.shuttleType }}
                  </td>
                  <td class="p-2 border-slate-200 text-center text-[#000000D9]">
                    {{ item.flightCode }}
                  </td>
                  <td class="p-2 border-slate-200 text-center text-[#000000D9]">
                    {{ item.flightTime }}
                  </td>
                  <td class="p-2 border-slate-200 text-center text-[#000000D9]">
                    {{ item.pax }}
                  </td>
                  <td class="p-2 border-slate-200 text-[#000000D9] truncate">
                    {{ item.vehicle }}
                  </td>
                  <td class="p-2 border-slate-200 text-[#000000D9] truncate" :title="item.notes">
                    {{ item.notes }}
                  </td>
                  <td class="p-2 text-center text-[#000000D9] border-slate-200">
                    {{ item.status }}
                  </td>
                </tr>
              </template>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Tab 5: Noshow Rooms Page (Phòng không đến) -->
      <div v-else-if="activeTab === 'noshow'" class="p-3 flex-1 flex flex-col overflow-hidden">
        <div class="bg-white rounded-lg border border-slate-200 shadow-sm overflow-auto flex-1 max-h-full">
          <table class="w-full text-left border-collapse text-xs min-w-[1500px] table-fixed">
            <thead>
              <tr class="bg-slate-100 border-b border-slate-200 text-[#000000D9] font-semibold select-none h-9 text-xs">
                <th class="p-2 border-r border-slate-200 text-center w-[50px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">STT</th>
                <th class="p-2 border-r border-slate-200 text-center w-[80px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Phòng</th>
                <th class="p-2 border-r border-slate-200 text-center w-[120px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Mã BK</th>
                <th class="p-2 border-r border-slate-200 text-center w-[200px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Tên Nhóm</th>
                <th class="p-2 border-r border-slate-200 text-center w-[140px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Loại Phòng</th>
                <th class="p-2 border-r border-slate-200 text-center w-[100px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Ngày Đến</th>
                <th class="p-2 border-r border-slate-200 text-center w-[70px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Số Đêm</th>
                <th class="p-2 border-r border-slate-200 text-center w-[100px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Ngày Vắng</th>
                <th class="p-2 border-r border-slate-200 text-center w-[70px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Giờ</th>
                <th class="p-2 border-r border-slate-200 text-center w-[110px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Tổng Tiền</th>
                <th class="p-2 border-r border-slate-200 text-center w-[100px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Người Dùng</th>
                <th class="p-2 border-r border-slate-200 text-center w-[60px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Ca</th>
                <th class="p-2 border-r border-slate-200 text-center w-[200px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Lý Do</th>
                <th class="p-2 text-center w-[140px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border-r border-slate-200 border">Công Ty</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="filteredNoshowData.length === 0 && !isLoading">
                <td colspan="14" class="p-8 text-center text-[#A8B0BF] font-normal border-slate-200">
                  Không có dữ liệu phòng không đến.
                </td>
              </tr>
              <template v-for="group in noshowGroups" :key="group.key">
                <tr class="bg-sky-50 border-b border-slate-200 h-8 text-xs font-semibold text-[#000000D9]">
                  <td colspan="14" class="p-2">{{ group.title }} ({{ group.items.length }})</td>
                </tr>
              <tr
                v-for="(item, nIdx) in group.items"
                :key="item.type + item.id + '-' + nIdx"
                class="group border-b border-slate-200 h-8 hover:bg-[#bdecfe]/30 transition-colors text-xs font-normal"
              >
                <td class="p-2 border-slate-200 text-center text-[#000000D9]">
                  {{ nIdx + 1 }}
                </td>
                <td
                  class="p-2 border-slate-200 text-center text-[#000000D9] font-medium"
                  :class="[item.roomNumber ? 'bg-[#c9eeff]/60' : 'bg-white']"
                >
                  {{ item.roomNumber }}
                </td>
                <td
                  class="p-2 border-slate-200 text-center text-sky-700 cursor-pointer hover:underline select-none"
                  @dblclick="handleOpenBooking(item.id, item.bookingCode)"
                  title="Nhấp đúp để mở Tạo đăng ký"
                >
                  {{ item.id }}
                </td>
                <td class="p-2 border-slate-200 text-[#000000D9] break-words whitespace-normal leading-tight">
                  {{ item.bookingName }}
                </td>
                <td class="p-2 border-slate-200 text-[#000000D9] truncate">
                  {{ item.roomType }}
                </td>
                <td class="p-2 border-slate-200 text-center text-[#000000D9]">
                  {{ item.arrivalDate }}
                </td>
                <td class="p-2 border-slate-200 text-center text-[#000000D9]">
                  {{ item.nights }}
                </td>
                <td class="p-2 border-slate-200 text-center text-[#000000D9]">
                  {{ item.noshowDate }}
                </td>
                <td class="p-2 border-slate-200 text-center text-[#000000D9]">
                  {{ item.noshowTime }}
                </td>
                <td class="p-2 border-slate-200 text-right text-[#000000D9] tabular-nums">
                  {{ formatMoney(item.totalAmount) }}
                </td>
                <td class="p-2 border-slate-200 text-center text-[#000000D9]">
                  {{ item.username }}
                </td>
                <td class="p-2 border-slate-200 text-center text-[#000000D9]">
                  {{ item.shift }}
                </td>
                <td class="p-2 border-slate-200 text-[#000000D9] truncate" :title="item.reason">
                  {{ item.reason }}
                </td>
                <td class="p-2 text-[#000000D9] truncate border-slate-200">
                  {{ item.company }}
                </td>
              </tr>
              </template>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Tab 6: Guest Birthdays Page (Sinh nhật khách) -->
      <div v-else-if="activeTab === 'birthdays'" class="p-3 flex-1 flex flex-col overflow-hidden">
        <div class="bg-white rounded-lg border border-slate-200 shadow-sm overflow-auto flex-1 max-h-full">
          <table class="w-full text-left border-collapse text-xs min-w-[1700px] table-fixed">
            <thead>
              <tr class="bg-slate-100 border-b border-slate-200 text-[#000000D9] font-semibold select-none h-9 text-xs">
                <th class="p-2 border-r border-slate-200 text-center w-[50px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">STT</th>
                <th class="p-2 border-r border-slate-200 text-center w-[120px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Mã ĐK</th>
                <th class="p-2 border-r border-slate-200 text-center w-[80px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Phòng</th>
                <th class="p-2 border-r border-slate-200 text-center w-[180px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Tên Khách</th>
                <th class="p-2 border-r border-slate-200 text-center w-[100px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Sinh Nhật</th>
                <th class="p-2 border-r border-slate-200 text-center w-[60px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Tuổi</th>
                <th class="p-2 border-r border-slate-200 text-center w-[110px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Loại Giấy Tờ</th>
                <th class="p-2 border-r border-slate-200 text-center w-[120px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Số Giấy Tờ</th>
                <th class="p-2 border-r border-slate-200 text-center w-[100px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Quốc Tịch</th>
                <th class="p-2 border-r border-slate-200 text-center w-[120px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Điện Thoại</th>
                <th class="p-2 border-r border-slate-200 text-center w-[160px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Email</th>
                <th class="p-2 border-r border-slate-200 text-center w-[100px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Ngày Đến</th>
                <th class="p-2 border-r border-slate-200 text-center w-[100px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border">Ngày Đi</th>
                <th class="p-2 text-center w-[160px] sticky top-0 bg-slate-100 z-10 shadow-[0_1px_0_0_rgba(226,232,240,1)] align-middle border-r border-slate-200 border">Công Ty</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="birthdaysData.length === 0 && !isLoading">
                <td colspan="14" class="p-8 text-center text-[#A8B0BF] font-normal border-slate-200">
                  Không có khách sinh nhật trong giai đoạn này.
                </td>
              </tr>
              <template v-for="dateGroup in sortedBirthdayDates" :key="dateGroup">
                <!-- Group Header Row -->
                <tr class="group border-b border-slate-200 h-9 bg-slate-50/80">
                  <td class="p-2 border-slate-200 text-center bg-white group-hover:bg-[#bdecfe]/40 transition-colors">
                    <button
                      @click="toggleGroupCollapse('birthdays-' + dateGroup)"
                      type="button"
                      class="w-4 h-4 rounded bg-[#c9eeff] hover:bg-[#8ecefa] text-[#0369a1] font-bold flex items-center justify-center select-none cursor-pointer border-none transition-colors shrink-0 text-xs mx-auto"
                    >
                      {{ isGroupCollapsed('birthdays-' + dateGroup) ? '+' : '-' }}
                    </button>
                  </td>
                  <td colspan="13" class="p-2 border-slate-200 text-left font-semibold text-[#000000D9] bg-white group-hover:bg-[#bdecfe]/40 transition-colors">
                    {{ dateGroup }}
                  </td>
                </tr>

                <!-- Child Rows -->
                <tr
                  v-if="!isGroupCollapsed('birthdays-' + dateGroup)"
                  v-for="(item, bIdx) in birthdayGroups[dateGroup]"
                  :key="item.bookingCode + '-' + bIdx"
                  class="group border-b border-slate-200 h-8 hover:bg-[#bdecfe]/30 transition-colors text-xs font-normal"
                >
                  <td class="p-2 border-slate-200 text-center text-[#000000D9]">
                    {{ bIdx + 1 }}
                  </td>
                  <td
                    class="p-2 border-slate-200 text-center text-sky-700 cursor-pointer hover:underline select-none"
                    @dblclick="handleOpenBooking(item.bookingCode, item.bookingCode)"
                    title="Nhấp đúp để mở Tạo đăng ký"
                  >
                    {{ item.bookingCode }}
                  </td>
                  <td
                    class="p-2 border-slate-200 text-center text-[#000000D9] font-medium"
                    :class="[item.roomNumber ? 'bg-[#c9eeff]/60' : 'bg-white']"
                  >
                    {{ item.roomNumber }}
                  </td>
                  <td class="p-2 border-slate-200 text-[#000000D9] break-words whitespace-normal leading-tight">
                    {{ item.guestName }}
                  </td>
                  <td class="p-2 border-slate-200 text-center text-[#000000D9]">
                    {{ item.birthday }}
                  </td>
                  <td class="p-2 border-slate-200 text-center text-[#000000D9]">
                    {{ item.age }}
                  </td>
                  <td class="p-2 border-slate-200 text-center text-[#000000D9]">
                    {{ item.idType }}
                  </td>
                  <td class="p-2 border-slate-200 text-center text-[#000000D9]">
                    {{ item.idNumber }}
                  </td>
                  <td class="p-2 border-slate-200 text-center text-[#000000D9]">
                    {{ item.nationality }}
                  </td>
                  <td class="p-2 border-slate-200 text-[#000000D9] truncate">
                    {{ item.phone }}
                  </td>
                  <td class="p-2 border-slate-200 text-[#000000D9] truncate">
                    {{ item.email }}
                  </td>
                  <td class="p-2 border-slate-200 text-center text-[#000000D9]">
                    {{ item.arrivalDate }}
                  </td>
                  <td class="p-2 border-slate-200 text-center text-[#000000D9]">
                    {{ item.departureDate }}
                  </td>
                  <td class="p-2 text-[#000000D9] break-words whitespace-normal leading-tight border-slate-200">
                    {{ item.company }}
                  </td>
                </tr>
              </template>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- Sticky footer info bar -->
    <div class="px-4 py-2 border-t border-slate-200 bg-slate-50/50 flex items-center gap-6 shrink-0 text-xs font-semibold text-[#000000D9] select-none">
      <div class="flex items-center gap-1.5">
        <span class="text-[#000000D9] uppercase tracking-wide text-xs">{{ footerStats.label1 }}</span>
        <span class="text-[#000000D9] text-xs font-bold">{{ footerStats.val1 }}</span>
      </div>
      <div class="flex items-center gap-1.5 border-l border-slate-200 pl-6">
        <span class="text-[#000000D9] uppercase tracking-wide text-xs">{{ footerStats.label2 }}</span>
        <span class="text-[#000000D9] text-xs font-bold">{{ footerStats.val2 }}</span>
      </div>
    </div>
  </div>
</template>

<style scoped>
.scrollbar-none::-webkit-scrollbar {
  display: none;
}
.scrollbar-none {
  -ms-overflow-style: none;
  scrollbar-width: none;
}
</style>
