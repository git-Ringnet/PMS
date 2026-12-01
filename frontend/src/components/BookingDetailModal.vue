<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount, nextTick } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { useUiStore } from '@/stores/ui-store'
import { useAuthStore } from '@/stores/auth-store'
import http from '@/services/http'
import {
  fetchRoomGuests,
  addRoomGuest,
  addBookingChild,
  fetchBookingChildren,
  updateBookingRoomGuest,
  updateBookingChild,
  removeRoomGuest,
  setPrimaryRoomGuest,
  removeBookingChild,
  fetchRoomRateCodes,
  fetchSystemDate,
  uploadGuestAvatar,
  fetchNationalities,
  searchGuests,
  fetchBookingRoomSpecialRequests,
  syncBookingRoomSpecialRequests,
  fetchGuestDefinitions,
  fetchBookingRoomServices,
} from '@/services/booking-service'

import SpecialRequestsModal from '@/pages/reservation/components/SpecialRequestsModal.vue'
import ChildBreakfastModal from '@/pages/reservation/components/ChildBreakfastModal.vue'
import ExtraBedModal from '@/pages/reservation/components/ExtraBedModal.vue'
import RoomInfoDatePicker from '@/pages/reservation/components/RoomInfoDatePicker.vue'
import TimePicker24h from '@/components/TimePicker24h.vue'
import { resolveRateCodePrice } from '@/utils/rate-code-pricing.js'
import { isCheckedOutPerson } from '@/utils/guest-info'
import { standardCheckInTime, standardCheckOutTime, loadStandardStayTimes } from '@/utils/standard-stay-times'
import { nationalityLabel, guestTitleOptions, defaultGuestTitle, idTypeOptions, moveHighlight } from '@/utils/guest-catalog'

const props = defineProps({
  room: { type: Object, required: true },
})
const emit = defineEmits(['close', 'refresh'])

function notifyChanges() {
  emit('refresh')
  try {
    const bId = props.bookingId || props.room?.booking_id || props.room?.bookingId
    if (typeof BroadcastChannel !== 'undefined') {
      const bc = new BroadcastChannel('pms-room-updates')
      bc.postMessage({ type: 'booking-updated', bookingId: bId, timestamp: Date.now() })
      bc.postMessage('rooms-updated')
      bc.close()
    }
  } catch (e) {}
}

const router = useRouter()
const route = useRoute()
const uiStore = useUiStore()
const authStore = useAuthStore()

const topbarThemeBg = computed(() => {
  return authStore.themeColor || 'var(--pms-custom-theme, #006bdb)'
})

const isInHouse = computed(() => {
  const s = props.room?.booking_room_status ?? props.room?.bookingRoomStatus ?? props.room?.status
  return s === 1 || s === '1' || s === 'Checked In' || s === 'occupied' || s === 'checked_in'
})

const isDayUseDisabled = computed(() => {
  if (!isEditingMode.value) return true
  const arr = formatDateForInput(stayInfo.value.arrival_date || props.room?.arrival_date)
  const sys = formatDateForInput(systemDate.value)
  if (arr && sys && arr < sys) {
    return true
  }
  return false
})

function onHourlyToggle() {
  if (isDayUseDisabled.value) {
    stayInfo.value.hourly = false
    return
  }
  if (stayInfo.value.hourly) {
    stayInfo.value.departure_date = stayInfo.value.arrival_date
    stayInfo.value.nights = 0
  } else {
    if (stayInfo.value.arrival_date === stayInfo.value.departure_date) {
      const d = new Date(stayInfo.value.arrival_date)
      d.setDate(d.getDate() + 1)
      stayInfo.value.departure_date = d.toISOString().split('T')[0]
      stayInfo.value.nights = 1
    }
  }
}


// ── Dropdowns Catalog ──────────────────────────────
// Dòng 301 (note 27/10), 302: danh xưng theo bảng guest_titles (người lớn is_adult=1, trẻ em is_adult=0),
// loại giấy tờ theo bảng id_types, đồng bộ với màn Thông tin khách.
const guestTitlesCatalog = ref([])
const idTypesCatalog = ref([])
const titleOptions = computed(() => guestTitleOptions(guestTitlesCatalog.value, !selectedChild.value, formGuest.value.title))
const idTypeSelectOptions = computed(() => idTypeOptions(idTypesCatalog.value, formGuest.value.id_type))

const nationalitiesList = ref([])
const nationalitySearch = ref('')
const showNationalitySuggestions = ref(false)
const nationalityHighlight = ref(-1)
const nationalityDropdownRef = ref(null)

const filteredNationalities = computed(() => {
  const q = (nationalitySearch.value || '').trim().toLowerCase()
  if (!q) return nationalitiesList.value
  return nationalitiesList.value.filter(n =>
    n.code.toLowerCase().includes(q) ||
    (n.asm_code && n.asm_code.toLowerCase().includes(q)) ||
    n.label.toLowerCase().includes(q)
  )
})

function syncNationalityDisplay() {
  const code = (formGuest.value.nationality || '').trim().toUpperCase()
  if (!code) {
    nationalitySearch.value = ''
    return
  }
  const found = nationalitiesList.value.find(n =>
    n.code.toUpperCase() === code ||
    (n.asm_code && n.asm_code.toUpperCase() === code) ||
    (n.nationality_id && n.nationality_id.toUpperCase() === code)
  )
  nationalitySearch.value = found ? found.label : code
}

function onNationalityInput(e) {
  nationalitySearch.value = e.target.value
  showNationalitySuggestions.value = true
  nationalityHighlight.value = 0
  const q = e.target.value.trim().toUpperCase()
  const match = nationalitiesList.value.find(n =>
    n.code.toUpperCase() === q ||
    (n.asm_code && n.asm_code.toUpperCase() === q) ||
    (n.nationality_id && n.nationality_id.toUpperCase() === q)
  )
  if (match) {
    formGuest.value.nationality = match.code
  }
}

function onNationalityFocus() {
  if (!isEditingMode.value) return
  showNationalitySuggestions.value = true
}

function onNationalityBlur() {
  setTimeout(() => {
    showNationalitySuggestions.value = false
    syncNationalityDisplay()
  }, 200)
}

function selectNationality(n) {
  formGuest.value.nationality = n.code
  nationalitySearch.value = n.label
  showNationalitySuggestions.value = false
  nationalityHighlight.value = -1
}

// Dòng 302: gõ mã (vd VNM) → mũi tên lên/xuống để chọn → Enter chọn quốc tịch → Tab sang ô tiếp theo.
function onNationalityKeydown(e) {
  const list = filteredNationalities.value
  if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
    e.preventDefault()
    showNationalitySuggestions.value = true
    nationalityHighlight.value = moveHighlight(nationalityHighlight.value, e.key === 'ArrowDown' ? 1 : -1, list.length)
    nextTick(() => {
      nationalityDropdownRef.value?.querySelector('.suggestion-item.highlighted')?.scrollIntoView({ block: 'nearest' })
    })
    return
  }
  if (e.key === 'Enter') {
    if (showNationalitySuggestions.value && list.length > 0) {
      e.preventDefault()
      selectNationality(list[Math.max(nationalityHighlight.value, 0)])
    }
    return
  }
  if (e.key === 'Tab') {
    // Tab giữ hành vi mặc định (sang ô tiếp theo); nếu đang chọn dở một dòng thì chọn luôn dòng đó.
    if (showNationalitySuggestions.value && nationalityHighlight.value >= 0 && list[nationalityHighlight.value]) {
      selectNationality(list[nationalityHighlight.value])
    } else {
      showNationalitySuggestions.value = false
    }
    return
  }
  if (e.key === 'Escape' && showNationalitySuggestions.value) {
    e.stopPropagation()
    showNationalitySuggestions.value = false
  }
}

async function loadNationalities() {
  if (nationalitiesList.value.length > 0) {
    syncNationalityDisplay()
    return
  }
  try {
    const res = await fetchNationalities()
    if (res.data?.success) {
      const list = res.data.data || []
      nationalitiesList.value = list.map(item => ({
        code: item.nationality_id || item.asm_code || '',
        asm_code: item.asm_code || '',
        nationality_id: item.nationality_id || '',
        label: nationalityLabel(item)
      })).filter(item => item.code !== '')
      syncNationalityDisplay()
    }
  } catch (err) {
    console.error('Lỗi tải danh sách quốc tịch:', err)
  }
}

// ── Residence Types Catalog (Thường trú / Tạm trú) ───
const residenceTypesList = ref([
  { id: 1, name: 'Địa chỉ thường trú', name_new_form: 'Thường trú' },
  { id: 2, name: 'Địa chỉ tạm trú', name_new_form: 'Tạm trú' },
  { id: 3, name: 'Địa chỉ khác', name_new_form: 'Khác' },
])

async function loadResidenceTypes() {
  try {
    const res = await fetchGuestDefinitions()
    if (res.data?.success && res.data.data?.residence_types?.length > 0) {
      residenceTypesList.value = res.data.data.residence_types
    }
    if (res.data?.success) {
      guestTitlesCatalog.value = res.data.data?.titles || []
      idTypesCatalog.value = res.data.data?.id_types || []
    }
  } catch (err) {
    console.error('loadResidenceTypes error:', err)
  }
}

// ── Booking Room Services & Extra Bed State ─────────
const roomServices = ref([])

async function loadRoomServices() {
  const brId = bookingRoomId.value
  if (!brId) return
  try {
    const res = await fetchBookingRoomServices(brId)
    if (res.data?.success) {
      roomServices.value = res.data.data || []
      const ebList = roomServices.value.filter(s => s.service_code === 'EB')
      if (ebList.length > 0 && (props.room?.extra_bed_qty === undefined || props.room?.extra_bed_qty === null)) {
        const maxQty = Math.max(...ebList.map(s => Number(s.quantity) || 0))
        const activeEB = ebList.find(s => Number(s.rate) > 0)
        if (maxQty > 0) {
          pricingInfo.value.extra_bed_qty = maxQty
          if (activeEB) {
            pricingInfo.value.extra_bed_price = formatNumber(activeEB.rate)
          }
        }
      }
    }
  } catch (err) {
    console.error('loadRoomServices error:', err)
  }
}

// ── Data ──────────────────────────────────────────
const adults   = ref([])
const children = ref([])
const babies   = ref([])
const loading  = ref(false)
const submitting = ref(false)

// Active selection
const selectedGuest = ref(null)
const selectedChild = ref(null)

// Sub-modals state
const showSpecialRequestsModal = ref(false)
const showChildBreakfastModal  = ref(false)
const showExtraBedModal        = ref(false)

// Custom 24h TimePicker state
const showTimePicker = ref(false)
const timePickerRef  = ref(null)

// Edit mode state (Readonly / Vùng xám when false)
const isEditingMode = ref(false)
const backupFormGuest = ref(null)

// Draft guest state
const draftGuest = ref(null)

// Room special requests state (Section 2)
const roomSpecialRequests = ref([])

// Guest autocomplete suggestions state (Section 1)
const nameSuggestions = ref([])
const showNameSuggestions = ref(false)
const searchQueryName = ref('')
const idNumberSuggestions = ref([])
const showIdNumberSuggestions = ref(false)
const searchQueryIdNumber = ref('')
let searchNameTimeout = null
let searchIdTimeout = null

// Add-form inline states
const addingAdult  = ref(false)
const addingChild  = ref(false)
const addingBaby   = ref(false)
const newAdultName = ref('')
const newChildName = ref('')
const newBabyName  = ref('')

// Form fields state
const formGuest = ref({
  title: 'Mr.',
  name: '',
  nationality: 'VN',
  dob: '',
  email: '',
  phone: '',
  stay_count: 1,
  id_type: 'CCCD',
  id_number: '',
  passport_number: '',
  id_issue_date: '',
  residence_type: 'Thường trú',
  address: '',
  avatar: '',
})

const stayInfo = ref({
  arrival_date: '',
  arrival_time: standardCheckInTime.value,
  departure_date: '',
  departure_time: standardCheckOutTime.value,
  nights: 1,
  occupants_str: '1 / 0 / 0',
  breakfast: true,
  hourly: false,
  notes: '',
})

const pricingInfo = ref({
  rate: '0',
  rate_code: '',
  discount_type: 'Tăng/Giảm giá',
  extra_bed: 'Không thêm',
  extra_bed_price: '0',
})

// ── Computed ───────────────────────────────────────
const bookingRoomId = computed(() => props.room.booking_room_id || props.room.id)
const bookingId     = computed(() => props.room.booking_id)

const rateCodes = ref([])
// Dòng 214: lấy sẵn ngày hệ thống của phiên đăng nhập, không dùng ngày thật. Trước khi API trả về,
// "Chi tiết thêm giường" từng coi các đêm là quá khứ và bỏ qua không lưu nhưng vẫn báo thành công.
const systemDate = ref(String(authStore.systemDate || '').slice(0, 10) || new Date().toISOString().split('T')[0])

async function loadSystemDate() {
  try {
    const res = await fetchSystemDate()
    if (res.data && res.data.success && res.data.data) {
      systemDate.value = res.data.data.system_date
    }
  } catch (err) {
    console.error('loadSystemDate error:', err)
  }
}

async function loadRateCodes() {
  try {
    const res = await fetchRoomRateCodes()
    const list = res.data?.data || res.data || []
    rateCodes.value = list
  } catch (e) {
    console.error('Failed to load rate codes in BookingDetailModal', e)
  }
}

function onRateCodeChange(selectedValue = pricingInfo.value.rate_code) {
  pricingInfo.value.rate_code = String(selectedValue || '')
  const selectedCode = pricingInfo.value.rate_code
  if (!selectedCode) {
    const standardRate = Number(props.room.standard_rate || 0)
    const roomClassRate = Number(props.room.room_class?.room_price || 0)
    if (standardRate > 0 || roomClassRate > 0) {
      pricingInfo.value.rate = formatNumber(standardRate > 0 ? standardRate : roomClassRate)
    }
    return
  }

  const found = rateCodes.value.find(rc => (rc.code || rc.Ma) === selectedCode)
  if (found) {
    const arrivalDate = formatDateForInput(props.room.arrival_date || props.room.arrivalDate)
    const date = systemDate.value && systemDate.value > arrivalDate ? systemDate.value : arrivalDate
    const newPrice = resolveRateCodePrice([found], {
      rateCode: selectedCode,
      date,
      roomClassId: props.room.room_class_id || props.room.roomClassId,
      roomClassCode: props.room.room_class?.code || props.room.room_type || props.room.room_type_code,
      roomForm: props.room.room_form?.name || props.room.room_class?.room_form_name || props.room.shape,
    })
    if (newPrice !== null) {
      pricingInfo.value.rate = formatNumber(newPrice)
    }
  }
}

function clearRateCode() {
  if (!isEditingMode.value) return
  pricingInfo.value.rate_code = ''
  onRateCodeChange('')
}

async function onExtraBedSaved(data) {
  if (data) {
    if (data.quantity !== undefined) {
      pricingInfo.value.extra_bed_qty = data.quantity
      if (props.room) {
        props.room.extra_bed_qty = data.quantity
        props.room.extraBedQty = data.quantity
      }
    }
    if (data.rate !== undefined) {
      pricingInfo.value.extra_bed_price = formatNumber(data.rate)
      if (props.room) {
        props.room.extra_bed_rate = data.rate
        props.room.extraBedPrice = data.rate
      }
    }
    if (data.dailyRates && Array.isArray(data.dailyRates)) {
      data.dailyRates.forEach(d => {
        const dDate = formatDateForInput(d.dateStr || d.date || '')
        const existingIdx = roomServices.value.findIndex(s => s.service_code === 'EB' && formatDateForInput(s.service_date) === dDate)
        const qty = Number(d.quantity) || 0
        if (qty > 0) {
          if (existingIdx !== -1) {
            roomServices.value[existingIdx].quantity = qty
            roomServices.value[existingIdx].rate = Number(d.rate) || 0
            roomServices.value[existingIdx].is_room = d.isRoom ? 1 : 0
          } else {
            roomServices.value.push({
              id: `local-eb-${dDate}`,
              service_code: 'EB',
              service_name: 'Extra Bed',
              service_date: dDate,
              quantity: qty,
              rate: Number(d.rate) || 0,
              is_room: d.isRoom ? 1 : 0
            })
          }
        } else {
          if (existingIdx !== -1) {
            roomServices.value.splice(existingIdx, 1)
          }
        }
      })
    }
    if (bookingRoomId.value) {
      try {
        uiStore.showToast('Đang lưu thông tin Thêm giường...', 'info')
        if (bookingId.value) {
          await http.put(`/bookings/${bookingId.value}/rooms/${bookingRoomId.value}`, {
            extra_bed_qty: data.quantity,
            extra_bed_rate: data.rate
          })
        }
        // Dòng 214: ngày nào lưu lỗi phải báo cho người dùng, không báo thành công chung
        const failedNights = []
        if (data.dailyRates && data.dailyRates.length > 0) {
          for (const d of data.dailyRates) {
            if (d.isLocked || d.isPast) continue
            try {
              await http.post(`/booking-rooms/${bookingRoomId.value}/services`, {
                service_code: 'EB',
                service_name: 'Extra Bed',
                service_date: d.dateStr,
                quantity: d.quantity || 0,
                rate: d.rate || 0,
                is_room: d.isRoom ? 1 : 0
              })
            } catch (svcErr) {
              failedNights.push(`${d.displayDate || d.dateStr}: ${svcErr.response?.data?.message || svcErr.message}`)
            }
          }
        }
        await loadRoomServices()
        pricingInfo.value.extra_bed_qty = data.quantity
        pricingInfo.value.extra_bed_price = formatNumber(data.rate)
        if (failedNights.length) {
          uiStore.showToast(`Không lưu được thêm giường ${failedNights.join('; ')}`, 'error', 8000)
          notifyChanges()
          return
        }
        uiStore.showToast('Đã lưu thông tin Thêm giường thành công!', 'success')
        notifyChanges()
      } catch (err) {
        console.error('Lỗi khi lưu extra bed:', err)
        uiStore.showToast('Lỗi khi lưu thêm giường: ' + (err.response?.data?.message || err.message), 'error')
      }
    }
  }
}

async function loadRoomSpecialRequests() {
  // 1. Khởi tạo ngay từ props.room để hiển thị tức thì không bị giật
  if (Array.isArray(props.room?.special_request_types) && props.room.special_request_types.length > 0) {
    roomSpecialRequests.value = props.room.special_request_types.map((item, idx) => ({
      id: item.id || item.code || idx,
      code: item.code || '',
      name: item.name || item.code || '',
    }))
  } else if (typeof props.room?.special_requests === 'string' && props.room.special_requests.trim()) {
    roomSpecialRequests.value = props.room.special_requests.split(',')
      .map(s => s.trim())
      .filter(Boolean)
      .map((s, idx) => ({ id: idx, code: '', name: s }))
  }

  // 2. Tải dữ liệu mới nhất từ CSDL qua API
  const brId = bookingRoomId.value
  if (!brId) return

  try {
    const res = await fetchBookingRoomSpecialRequests(brId)
    if (res.data?.success) {
      const list = res.data.data || []
      if (list.length > 0) {
        roomSpecialRequests.value = list.map(item => {
          const sr = item.special_request || item.specialRequest || {}
          return {
            id: item.special_request_id || sr.id || item.id,
            code: sr.code || item.code || '',
            name: sr.name || item.name || sr.code || item.code || '',
          }
        }).filter(item => item.name || item.code)
      } else if (!Array.isArray(props.room?.special_request_types) || props.room.special_request_types.length === 0) {
        roomSpecialRequests.value = []
      }
    }
  } catch (err) {
    console.error('Failed to load room special requests', err)
  }
}

async function onSpecialRequestsSaved(data) {
  if (Array.isArray(data) && data.length > 0) {
    roomSpecialRequests.value = data.map(item => {
      const sr = item.special_request || item.specialRequest || {}
      return {
        id: item.special_request_id || sr.id || item.id,
        code: sr.code || item.code || '',
        name: sr.name || item.name || sr.code || item.code || '',
      }
    }).filter(item => item.name || item.code)
  }
  await loadRoomSpecialRequests()
  notifyChanges()
}

async function quickRemoveSpecialRequest(req) {
  if (!isEditingMode.value) return
  const remainingRequests = roomSpecialRequests.value.filter(r => String(r.id) !== String(req.id))
  roomSpecialRequests.value = remainingRequests

  if (bookingRoomId.value) {
    try {
      const remainingIds = remainingRequests.map(r => r.id).filter(Boolean)
      await syncBookingRoomSpecialRequests(bookingRoomId.value, {
        special_request_ids: remainingIds,
      })
      uiStore.showToast(`Đã gỡ yêu cầu: ${req.name || req.code}`, 'success')
      notifyChanges()
    } catch (e) {
      console.error('Quick remove special request error', e)
      await loadRoomSpecialRequests()
    }
  }
}

// ── Autocomplete Functions (Section 1) ─────────────────
function onNameInput(val) {
  if (!isEditingMode.value) return
  searchQueryName.value = val || ''
  clearTimeout(searchNameTimeout)
  if (!val || val.trim().length < 1) {
    nameSuggestions.value = []
    showNameSuggestions.value = false
    return
  }
  searchNameTimeout = setTimeout(async () => {
    try {
      const res = await searchGuests(val.trim())
      if (res.data?.success) {
        nameSuggestions.value = res.data.data || []
        showNameSuggestions.value = nameSuggestions.value.length > 0
      }
    } catch (e) {
      console.error('searchGuests error', e)
    }
  }, 250)
}

function onNameFocus() {
  if (!isEditingMode.value) return
  if (nameSuggestions.value.length > 0 && formGuest.value.name?.length >= 1) {
    showNameSuggestions.value = true
  }
}

function onIdNumberInput(val) {
  if (!isEditingMode.value) return
  searchQueryIdNumber.value = val || ''
  clearTimeout(searchIdTimeout)
  if (!val || val.trim().length < 1) {
    idNumberSuggestions.value = []
    showIdNumberSuggestions.value = false
    return
  }
  searchIdTimeout = setTimeout(async () => {
    try {
      const res = await searchGuests(val.trim())
      if (res.data?.success) {
        idNumberSuggestions.value = res.data.data || []
        showIdNumberSuggestions.value = idNumberSuggestions.value.length > 0
      }
    } catch (e) {
      console.error('searchGuests error', e)
    }
  }, 250)
}

function onIdNumberFocus() {
  if (!isEditingMode.value) return
  if (idNumberSuggestions.value.length > 0 && formGuest.value.id_number?.length >= 1) {
    showIdNumberSuggestions.value = true
  }
}

function selectSuggestion(guest) {
  if (!guest) return
  // Kế thừa thông tin khách cũ vào form hiện tại (không thay đổi ID slot khách của phòng)
  formGuest.value.name = guest.full_name || formGuest.value.name
  if (guest.title) formGuest.value.title = guest.title
  if (guest.dob) formGuest.value.dob = guest.dob
  if (guest.nationality_code) {
    formGuest.value.nationality = guest.nationality_code === 'VNM' ? 'VN' : guest.nationality_code
  }
  if (guest.phone) formGuest.value.phone = guest.phone
  if (guest.email) formGuest.value.email = guest.email
  if (guest.id_type) formGuest.value.id_type = guest.id_type
  if (guest.id_number) formGuest.value.id_number = guest.id_number
  if (guest.passport_number) formGuest.value.passport_number = guest.passport_number
  if (guest.id_issue_date) formGuest.value.id_issue_date = guest.id_issue_date
  if (guest.residence_type) formGuest.value.residence_type = guest.residence_type
  if (guest.address) formGuest.value.address = guest.address
  if (guest.avatar) formGuest.value.avatar = guest.avatar
  if (guest.stay_count) formGuest.value.stay_count = guest.stay_count

  syncNationalityDisplay()
  showNameSuggestions.value = false
  showIdNumberSuggestions.value = false
  uiStore.showToast(`Đã kế thừa thông tin khách "${guest.full_name}".`, 'info')
}

function highlightMatch(text, query) {
  if (!text || !query) return text || ''
  const q = String(query).trim()
  if (!q) return text
  const escaped = q.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')
  const regex = new RegExp(`(${escaped})`, 'gi')
  return text.replace(regex, '<span class="text-orange-600 font-extrabold">$1</span>')
}

function highlightGuestSuggestion(g, query) {
  const parts = []
  parts.push(highlightMatch(g.full_name || 'Khách', query))
  if (g.dob) {
    const dParts = g.dob.split('-')
    if (dParts.length === 3) {
      parts.push(`${dParts[2]}/${dParts[1]}/${dParts[0]}`)
    } else {
      parts.push(g.dob)
    }
  }
  if (g.id_number) {
    parts.push(highlightMatch(g.id_number, query))
  }
  const bkCount = g.stay_count || 1
  parts.push(`${bkCount} BK`)
  // Dòng 282: hiển thị giá phòng hiện tại của lần lưu trú gần nhất
  if (g.last_room_rate && g.last_room_rate > 0) {
    parts.push(`${formatNumber(g.last_room_rate)} VND`)
  }
  return parts.join(' - ')
}

const formattedRoomForModals = computed(() => {
  const currentServices = roomServices.value.length > 0 ? roomServices.value : (props.room?.services || [])
  const ebServices = currentServices.filter(s => s.service_code === 'EB')
  const dailyExtraBeds = ebServices.map(s => {
    const rawDate = s.service_date || s.dateStr || s.date || ''
    const cleanDate = formatDateForInput(rawDate)
    return {
      id: s.id,
      dateStr: cleanDate,
      date: cleanDate,
      quantity: Number(s.quantity) || 0,
      rate: Number(s.rate) || 0,
      isRoom: s.is_room !== 0,
      isPosted: Boolean(s.is_posted)
    }
  })

  return {
    ...props.room,
    bookingRoomId: bookingRoomId.value,
    booking_room_id: bookingRoomId.value,
    bookingId: bookingId.value,
    booking_id: bookingId.value,
    roomNumber: props.room?.room_number || props.room?.roomNumber || '',
    type: props.room?.room_type_name || props.room?.room_type || '',
    arrival_date: stayInfo.value.arrival_date || props.room?.arrival_date,
    departure_date: stayInfo.value.departure_date || props.room?.departure_date,
    arrivalDate: stayInfo.value.arrival_date || props.room?.arrival_date,
    departureDate: stayInfo.value.departure_date || props.room?.departure_date,
    extraBedQty: Number(pricingInfo.value.extra_bed_qty || 0),
    extraBedPrice: parseNumber(pricingInfo.value.extra_bed_price) || 300000,
    rate: props.room?.rate,
    services: currentServices,
    dailyExtraBeds: dailyExtraBeds.length > 0 ? dailyExtraBeds : null,
    specialRequests: Array.isArray(props.room?.specialRequests)
      ? props.room.specialRequests
      : (Array.isArray(props.room?.special_requests) ? props.room.special_requests : []),
  }
})

// Custom 24h TimePicker Computed & Functions
const currentHour = computed(() => {
  if (!stayInfo.value.departure_time) return 12
  const parts = stayInfo.value.departure_time.split(':')
  return parseInt(parts[0], 10) || 0
})

const currentMinute = computed(() => {
  if (!stayInfo.value.departure_time) return 0
  const parts = stayInfo.value.departure_time.split(':')
  return parseInt(parts[1], 10) || 0
})

function selectHour(h) {
  const hh = String(h).padStart(2, '0')
  const mm = String(currentMinute.value).padStart(2, '0')
  stayInfo.value.departure_time = `${hh}:${mm}`
}

function selectMinute(m) {
  const hh = String(currentHour.value).padStart(2, '0')
  const mm = String(m).padStart(2, '0')
  stayInfo.value.departure_time = `${hh}:${mm}`
  showTimePicker.value = false
}

// Click outside to close dropdowns / 24h TimePicker (Use Capture Phase true to bypass @click.stop)
function handleGlobalClick(e) {
  if (!e.target.closest('.suggestion-container')) {
    showNameSuggestions.value = false
    showIdNumberSuggestions.value = false
  }
  if (!e.target.closest('.nationality-container')) {
    showNationalitySuggestions.value = false
  }
  if (!showTimePicker.value) return
  const el = timePickerRef.value || document.querySelector('.time-picker-rel')
  if (el && !el.contains(e.target)) {
    showTimePicker.value = false
  }
}

onMounted(() => {
  loadStandardStayTimes()
  window.addEventListener('click', handleGlobalClick, true)
  window.addEventListener('keydown', handleKeyDown)
  loadRateCodes()
  loadSystemDate()
  loadResidenceTypes()
  loadRoomServices()
})

onBeforeUnmount(() => {
  window.removeEventListener('click', handleGlobalClick, true)
  window.removeEventListener('keydown', handleKeyDown)
})

// Helper: Calculate next incremental default name (Guest 1, Guest 2, Child 1...)
function getNextDefaultName(type) {
  let list = []
  let prefix = 'Guest'
  if (type === 'adult') {
    list = adults.value
    prefix = 'Guest'
  } else if (type === 'child') {
    list = children.value
    prefix = 'Child'
  } else if (type === 'baby') {
    list = babies.value
    prefix = 'Baby'
  }

  let maxNum = 0
  const regex = new RegExp(`^${prefix}\\s+(\\d+)$`, 'i')
  list.forEach(item => {
    const match = item.name.match(regex)
    if (match) {
      const num = parseInt(match[1], 10)
      if (num > maxNum) maxNum = num
    }
  })
  return `${prefix} ${maxNum + 1}`
}

// ── Fetch Guests ───────────────────────────────────
// Dòng 474: số khách thực tế trong phòng không tính khách/trẻ em đã trả phòng.
const activeAdults = computed(() => adults.value.filter(a => !isCheckedOutPerson(a)))
const activeChildren = computed(() => children.value.filter(c => !isCheckedOutPerson(c)))
const activeBabies = computed(() => babies.value.filter(b => !isCheckedOutPerson(b)))
const sortedAdults = computed(() => [...adults.value].sort((a, b) => Number(isCheckedOutPerson(a)) - Number(isCheckedOutPerson(b))))
const sortedChildren = computed(() => [...children.value].sort((a, b) => Number(isCheckedOutPerson(a)) - Number(isCheckedOutPerson(b))))
const sortedBabies = computed(() => [...babies.value].sort((a, b) => Number(isCheckedOutPerson(a)) - Number(isCheckedOutPerson(b))))
const selectedCheckedOut = computed(() => isCheckedOutPerson(selectedGuest.value || selectedChild.value))

function activeOccupantsStr() {
  return `${activeAdults.value.length} / ${activeChildren.value.length} / ${activeBabies.value.length}`
}

function warnCheckedOutLocked() {
  uiStore.showToast('Khách đã check out, không được sửa hoặc xóa thông tin.', 'warning')
}

async function loadGuests(autoSelectId = null) {
  if (!bookingRoomId.value) return
  loading.value = true
  try {
    const [gRes, cRes] = await Promise.all([
      fetchRoomGuests(bookingRoomId.value),
      bookingId.value
        ? fetchBookingChildren(bookingId.value, { booking_room_id: bookingRoomId.value })
        : Promise.resolve({ data: { data: [] } }),
    ])

    const pivots = gRes.data?.data ?? []
    adults.value = pivots.map(p => ({
      id:            p.guest_id,
      name:          p.guest?.full_name ?? 'Khách',
      is_primary:    p.is_primary,
      pivot_id:      p.id,
      title:         p.guest?.title ?? 'Mr.',
      nationality:   p.guest?.nationality_code ?? 'VN',
      dob:           formatDateForInput(p.guest?.dob) || '',
      phone:         p.guest?.phone ?? '',
      email:         p.guest?.email ?? '',
      id_type:       p.guest?.id_type ?? 'CCCD',
      id_number:     p.guest?.id_number || p.guest?.passport_number || '',
      passport_number:p.guest?.passport_number || '',
      id_issue_date: formatDateForInput(p.guest?.id_issue_date) || '',
      residence_type:p.guest?.residence_type ?? 'Thường trú',
      address:       p.guest?.address ?? '',
      avatar:        p.guest?.avatar ?? '',
      stay_count:    p.guest?.booking_room_guests_count || 1,
      actual_checkout_time: p.actual_checkout_time ? formatTime24h(p.actual_checkout_time) : null,
      actual_arrival_time:  p.actual_arrival_time ? formatTime24h(p.actual_arrival_time) : null,
      actual_checkout_date: p.actual_checkout_date ? formatDateForInput(p.actual_checkout_date) : null,
      actual_arrival_date:  p.actual_arrival_date ? formatDateForInput(p.actual_arrival_date) : null,
      stay_status:   Number(p.status ?? 0),
    }))

    const rawChildren = cRes.data?.data ?? []
    const roomChildren = rawChildren.filter(c =>
      !c.booking_room_id || String(c.booking_room_id) === String(bookingRoomId.value)
    )

    children.value = roomChildren
      .filter(c => c.age_group === 'child')
      .map(c => ({
        id: c.id,
        name: c.full_name || 'Child',
        title: c.title || '',
        dob: formatDateForInput(c.dob) || '',
        nationality: c.nationality_code || 'VN',
        age_group: 'child',
        child_status: Number(c.child_status ?? 0),
        phone: c.phone || '',
        email: c.email || '',
        id_type: c.id_type || 'CCCD',
        id_number: c.id_number || '',
        passport_number: c.passport_number || '',
        id_issue_date: formatDateForInput(c.id_issue_date) || '',
        residence_type: c.residence_type || 'Thường trú',
        address: c.address || '',
      }))

    babies.value = roomChildren
      .filter(c => c.age_group === 'baby')
      .map(c => ({
        id: c.id,
        name: c.full_name || 'Baby',
        title: c.title || '',
        dob: formatDateForInput(c.dob) || '',
        nationality: c.nationality_code || 'VN',
        age_group: 'baby',
        child_status: Number(c.child_status ?? 0),
        phone: c.phone || '',
        email: c.email || '',
        id_type: c.id_type || 'CCCD',
        id_number: c.id_number || '',
        passport_number: c.passport_number || '',
        id_issue_date: formatDateForInput(c.id_issue_date) || '',
        residence_type: c.residence_type || 'Thường trú',
        address: c.address || '',
      }))

    // Dynamically update occupants count string
    stayInfo.value.occupants_str = activeOccupantsStr()

    // Handle Selection
    if (autoSelectId) {
      const foundAdult = adults.value.find(a => String(a.id) === String(autoSelectId))
      if (foundAdult) {
        selectGuest(foundAdult)
      } else {
        const foundChild = [...children.value, ...babies.value].find(c => String(c.id) === String(autoSelectId))
        if (foundChild) selectChild(foundChild)
      }
    } else if (!selectedGuest.value && !selectedChild.value && adults.value.length) {
      selectGuest(adults.value.find(a => a.is_primary) ?? adults.value[0])
    }
  } catch (e) {
    console.error('loadGuests error', e)
  } finally {
    loading.value = false
  }
}

watch(() => props.room, (newRoom) => {
  if (newRoom) {
    const isHourlyRoom = !!(newRoom.is_day_use || newRoom.is_hourly || newRoom.hourly)
    stayInfo.value = {
      arrival_date: formatDateForInput(newRoom.arrival_date) || '',
      // Dòng 398: giờ đến/giờ đi thật của phòng; thiếu dữ liệu mới dùng giờ nhận/trả phòng tiêu chuẩn.
      arrival_time: formatTime24h(newRoom.arrival_time ?? newRoom.check_in_time) || standardCheckInTime.value,
      departure_date: formatDateForInput(newRoom.departure_date) || '',
      departure_time: formatTime24h(newRoom.departure_time ?? newRoom.check_out_time) || standardCheckOutTime.value,
      // Dòng 183: phòng chuyển cùng ngày có 0 đêm, không được đổi 0 thành 1
      nights: isHourlyRoom ? 0 : firstNightCount(newRoom.nights, newRoom.ActutalNumOfDays, 1),
      occupants_str: activeOccupantsStr(),
      // Dòng 214: API trả breakfast dạng 0/1; chỉ khi chưa có dữ liệu mới mặc định có ăn sáng
      breakfast: newRoom.breakfast === undefined || newRoom.breakfast === null || newRoom.breakfast === ''
        ? true
        : !['0', 'false'].includes(String(newRoom.breakfast).toLowerCase()),
      hourly: isHourlyRoom,
      notes: newRoom.note || newRoom.room_note || '',
    }

    pricingInfo.value = {
      rate: formatNumber(newRoom.rate) || '0',
      rate_code: newRoom.rate_code || '',
      discount_type: 'Tăng/Giảm giá',
      extra_bed_qty: Number(newRoom.extra_bed_qty || 0),
      extra_bed_price: formatNumber(newRoom.extra_bed_rate || newRoom.extra_bed_price || 0),
    }
  }
  loadGuests()
  loadNationalities()
  loadResidenceTypes()
  loadRoomServices()
  loadRoomSpecialRequests()
}, { immediate: true })

watch(() => [stayInfo.value.arrival_date, stayInfo.value.departure_date], ([arr, dep]) => {
  if (arr && dep) {
    if (stayInfo.value.hourly || arr === dep) {
      stayInfo.value.nights = 0
    } else {
      const dArr = new Date(arr)
      const dDep = new Date(dep)
      const diffTime = dDep.getTime() - dArr.getTime()
      const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24))
      stayInfo.value.nights = diffDays > 0 ? diffDays : 1
    }
  }
})

const UNIT_EXTRA_BED_PRICE = 300000

function handleExtraBedQtyChange(delta) {
  let qty = Number(pricingInfo.value.extra_bed_qty || 0) + delta
  if (qty < 0) qty = 0
  pricingInfo.value.extra_bed_qty = qty
  if (qty === 0) {
    pricingInfo.value.extra_bed_price = '0'
  } else {
    pricingInfo.value.extra_bed_price = formatNumber(qty * UNIT_EXTRA_BED_PRICE)
  }
}

function onExtraBedQtyInput(e) {
  let qty = parseInt(e.target.value, 10)
  if (isNaN(qty) || qty < 0) qty = 0
  pricingInfo.value.extra_bed_qty = qty
  if (qty === 0) {
    pricingInfo.value.extra_bed_price = '0'
  } else {
    pricingInfo.value.extra_bed_price = formatNumber(qty * UNIT_EXTRA_BED_PRICE)
  }
}

function handleExtraBedPriceChange(delta) {
  let current = parseNumber(pricingInfo.value.extra_bed_price) || 0
  current += delta
  if (current < 0) current = 0
  pricingInfo.value.extra_bed_price = formatNumber(current)
}

function onExtraBedPriceInput(e) {
  const raw = e.target.value
  if (!raw || raw.trim() === '') {
    pricingInfo.value.extra_bed_price = ''
    return
  }
  let num = parseNumber(raw) || 0
  pricingInfo.value.extra_bed_price = formatNumber(num)
}

function onExtraBedPriceFocus(e) {
  if (parseNumber(pricingInfo.value.extra_bed_price) === 0) {
    pricingInfo.value.extra_bed_price = ''
    e.target.value = ''
  } else {
    e.target.select()
  }
}

function onExtraBedPriceBlur(e) {
  if (!pricingInfo.value.extra_bed_price || String(pricingInfo.value.extra_bed_price).trim() === '') {
    pricingInfo.value.extra_bed_price = '0'
  } else {
    pricingInfo.value.extra_bed_price = formatNumber(parseNumber(pricingInfo.value.extra_bed_price))
  }
}

function onRateInput(e) {
  const raw = e.target.value
  if (!raw || raw.trim() === '') {
    pricingInfo.value.rate = ''
    return
  }
  const num = parseNumber(raw)
  pricingInfo.value.rate = formatNumber(num)
}

function onRateFocus(e) {
  if (parseNumber(pricingInfo.value.rate) === 0) {
    pricingInfo.value.rate = ''
    e.target.value = ''
  } else {
    e.target.select()
  }
}

function onRateBlur(e) {
  if (!pricingInfo.value.rate || String(pricingInfo.value.rate).trim() === '') {
    pricingInfo.value.rate = '0'
  } else {
    pricingInfo.value.rate = formatNumber(parseNumber(pricingInfo.value.rate))
  }
}

// Dòng 303: bấm sao để đặt người lớn làm khách chính (trẻ em/em bé không có thao tác này).
async function makePrimaryGuest(g) {
  if (!g || g.is_primary || g.isDraft || !bookingRoomId.value || submitting.value) return
  if (isCheckedOutPerson(g)) { warnCheckedOutLocked(); return }
  if (isEditingMode.value || draftGuest.value) {
    uiStore.showToast('Vui lòng lưu hoặc hủy thay đổi trước khi đổi khách chính.', 'warning')
    return
  }

  const confirmed = await uiStore.confirm({
    title: 'Xác nhận đổi khách chính',
    message: `Bạn có muốn cập nhật khách "${g.name}" làm khách chính trong phòng không?`,
    confirmText: 'Đồng ý',
    cancelText: 'Hủy',
  })
  if (!confirmed) return

  submitting.value = true
  try {
    await setPrimaryRoomGuest(bookingRoomId.value, g.id)
    uiStore.showToast('Đã cập nhật khách chính của phòng.', 'success')
    await loadGuests(g.id)
    notifyChanges()
  } catch (e) {
    uiStore.showToast(e.response?.data?.message || 'Lỗi khi cập nhật khách chính.', 'error')
  } finally {
    submitting.value = false
  }
}

// Dòng 302: đang Sửa (hoặc đang thêm khách mới) thì không cho bấm sang khách khác để tránh mất dữ liệu đang nhập.
function onGuestItemClick(person, kind) {
  const current = selectedGuest.value || selectedChild.value
  if (isEditingMode.value && person?.id !== current?.id) {
    uiStore.showToast('Đang sửa thông tin khách. Vui lòng bấm Lưu hoặc Quay lại trước khi chọn khách khác.', 'warning')
    return
  }
  if (kind === 'adult') selectGuest(person)
  else selectChild(person)
}

function selectGuest(g) {
  if (draftGuest.value && g.id !== draftGuest.value.id) {
    adults.value = adults.value.filter(a => !a.isDraft)
    children.value = children.value.filter(c => !c.isDraft)
    babies.value = babies.value.filter(b => !b.isDraft)
    draftGuest.value = null
    isEditingMode.value = false
  }
  selectedGuest.value = g
  selectedChild.value = null
  if (isCheckedOutPerson(g)) isEditingMode.value = false
  showNameSuggestions.value = false
  showIdNumberSuggestions.value = false
  if (g) {
    formGuest.value = {
      title: g.title || defaultGuestTitle(guestTitlesCatalog.value, 'adult'),
      name: g.name || '',
      nationality: g.nationality || 'VN',
      dob: formatDateForInput(g.dob) || '',
      email: g.email || '',
      phone: g.phone || '',
      stay_count: Number(g.stay_count || 1),
      id_type: g.id_type || 'CCCD',
      id_number: g.id_number || '',
      passport_number: g.passport_number || '',
      id_issue_date: formatDateForInput(g.id_issue_date) || '',
      residence_type: g.residence_type || 'Thường trú',
      address: g.address || '',
      avatar: g.avatar || '',
    }
    syncNationalityDisplay()
  }
}

function selectChild(c) {
  if (draftGuest.value && c.id !== draftGuest.value.id) {
    adults.value = adults.value.filter(a => !a.isDraft)
    children.value = children.value.filter(c => !c.isDraft)
    babies.value = babies.value.filter(b => !b.isDraft)
    draftGuest.value = null
    isEditingMode.value = false
  }
  selectedChild.value = c
  selectedGuest.value = null
  if (isCheckedOutPerson(c)) isEditingMode.value = false
  showNameSuggestions.value = false
  showIdNumberSuggestions.value = false
  formGuest.value = {
    title: c.title || defaultGuestTitle(guestTitlesCatalog.value, c.age_group === 'baby' || c.type === 'baby' ? 'baby' : 'child'),
    name: c.name || '',
    nationality: c.nationality || 'VN',
    dob: formatDateForInput(c.dob) || '',
    email: c.email || '',
    phone: c.phone || '',
    stay_count: 1,
    id_type: c.id_type || 'CCCD',
    id_number: c.id_number || '',
    passport_number: c.passport_number || '',
    id_issue_date: formatDateForInput(c.id_issue_date) || '',
    residence_type: c.residence_type || 'Thường trú',
    address: c.address || '',
    avatar: '',
  }
  syncNationalityDisplay()
}

function isPassportType(value) {
  const normalized = String(value || '').trim().toLowerCase()
  return normalized.includes('passport') || normalized.includes('hộ chiếu')
}

const avatarInput = ref(null)

function triggerAvatarUpload() {
  if (selectedCheckedOut.value) { warnCheckedOutLocked(); return }
  if (!isEditingMode.value) {
    isEditingMode.value = true
    backupFormGuest.value = JSON.parse(JSON.stringify(formGuest.value))
  }
  avatarInput.value?.click()
}

async function handleAvatarFileChange(event) {
  const file = event.target.files?.[0]
  if (!file) return

  if (!selectedGuest.value || !selectedGuest.value.id) {
    uiStore.showToast('Vui lòng chọn khách hàng để tải ảnh đại diện!', 'warning')
    return
  }

  const formData = new FormData()
  formData.append('avatar', file)

  try {
    uiStore.showToast('Đang tải ảnh lên...', 'info')
    const res = await uploadGuestAvatar(selectedGuest.value.id, formData)
    if (res.data?.success) {
      const avatarUrl = res.data.avatar
      formGuest.value.avatar = avatarUrl
      selectedGuest.value.avatar = avatarUrl
      uiStore.showToast('Tải ảnh đại diện thành công!', 'success')
      notifyChanges()
    }
  } catch (err) {
    console.error(err)
    const msg = err.response?.data?.message || err.message || 'Lỗi khi tải ảnh'
    uiStore.showToast('Lỗi khi tải ảnh: ' + msg, 'error')
  } finally {
    if (event.target) event.target.value = ''
  }
}

// ── Actions ────────────────────────────────────────
function doAddAdult() {
  if (draftGuest.value) {
    adults.value = adults.value.filter(a => !a.isDraft)
    children.value = children.value.filter(c => !c.isDraft)
    babies.value = babies.value.filter(b => !b.isDraft)
  }

  const nameToAdd = newAdultName.value.trim() || getNextDefaultName('adult')
  newAdultName.value = ''
  addingAdult.value = false

  const newDraft = {
    id: 'draft_adult_' + Date.now(),
    isDraft: true,
    type: 'adult',
    name: nameToAdd,
    title: defaultGuestTitle(guestTitlesCatalog.value, 'adult'),
    nationality: 'VN',
    dob: '',
    phone: '',
    email: '',
    stay_count: 1,
    id_type: 'CCCD',
    id_number: '',
    passport_number: '',
    id_issue_date: '',
    residence_type: 'Thường trú',
    address: '',
    avatar: '',
    is_primary: adults.value.length === 0,
  }
  draftGuest.value = newDraft
  adults.value.push(newDraft)
  selectGuest(newDraft)
  isEditingMode.value = true
  backupFormGuest.value = null
  uiStore.showToast(`Đang thêm người lớn "${nameToAdd}". Vui lòng kiểm tra thông tin và bấm Lưu.`, 'info')
}

function doAddChild(ageGroup) {
  if (draftGuest.value) {
    adults.value = adults.value.filter(a => !a.isDraft)
    children.value = children.value.filter(c => !c.isDraft)
    babies.value = babies.value.filter(b => !b.isDraft)
  }

  const isChild = ageGroup === 'child'
  const inputVal = isChild ? newChildName.value : newBabyName.value
  const nameToAdd = inputVal.trim() || getNextDefaultName(ageGroup)
  if (isChild) {
    newChildName.value = ''
    addingChild.value = false
  } else {
    newBabyName.value = ''
    addingBaby.value = false
  }

  const newDraft = {
    id: 'draft_' + ageGroup + '_' + Date.now(),
    isDraft: true,
    type: ageGroup,
    age_group: ageGroup,
    name: nameToAdd,
    title: defaultGuestTitle(guestTitlesCatalog.value, ageGroup),
    nationality: 'VN',
    dob: '',
    email: '',
    phone: '',
    stay_count: 1,
    id_type: 'CCCD',
    id_number: '',
    passport_number: '',
    id_issue_date: '',
    residence_type: 'Thường trú',
    address: '',
    avatar: '',
  }
  draftGuest.value = newDraft
  if (isChild) {
    children.value.push(newDraft)
  } else {
    babies.value.push(newDraft)
  }
  selectChild(newDraft)
  isEditingMode.value = true
  backupFormGuest.value = null
  uiStore.showToast(`Đang thêm ${isChild ? 'trẻ em' : 'em bé'} "${nameToAdd}". Vui lòng kiểm tra thông tin và bấm Lưu.`, 'info')
}

const backupStayInfo = ref(null)
const backupPricingInfo = ref(null)

function startEditing() {
  if (selectedCheckedOut.value) { warnCheckedOutLocked(); return }
  isEditingMode.value = true
  backupFormGuest.value   = JSON.parse(JSON.stringify(formGuest.value))
  backupStayInfo.value    = JSON.parse(JSON.stringify(stayInfo.value))
  backupPricingInfo.value = JSON.parse(JSON.stringify(pricingInfo.value))
  uiStore.showToast('Vùng chỉnh sửa đã được mở. Vui lòng cập nhật thông tin và bấm Lưu.', 'info')
}

function cancelEditing() {
  if (draftGuest.value) {
    adults.value = adults.value.filter(a => !a.isDraft)
    children.value = children.value.filter(c => !c.isDraft)
    babies.value = babies.value.filter(b => !b.isDraft)
    draftGuest.value = null

    if (adults.value.length > 0) {
      selectGuest(adults.value.find(a => a.is_primary) || adults.value[0])
    } else if (children.value.length > 0) {
      selectChild(children.value[0])
    } else if (babies.value.length > 0) {
      selectChild(babies.value[0])
    }
    isEditingMode.value = false
    showTimePicker.value = false
    showNameSuggestions.value = false
    showIdNumberSuggestions.value = false
    uiStore.showToast('Đã hủy thêm khách mới.', 'info')
    return
  }

  if (backupFormGuest.value) {
    formGuest.value = JSON.parse(JSON.stringify(backupFormGuest.value))
  }
  if (backupStayInfo.value) {
    stayInfo.value = JSON.parse(JSON.stringify(backupStayInfo.value))
  }
  if (backupPricingInfo.value) {
    pricingInfo.value = JSON.parse(JSON.stringify(backupPricingInfo.value))
  }
  isEditingMode.value = false
  showTimePicker.value = false
  showNameSuggestions.value = false
  showIdNumberSuggestions.value = false
  uiStore.showToast('Đã hủy bỏ thay đổi.', 'info')
}

async function handleSave(options) {
  // @click truyền event vào tham số đầu, nên chỉ nhận đúng cờ xác nhận over khi lưu lại.
  const confirmOverbooking = options?.confirmOverbooking === true
  if (!isEditingMode.value) return
  if (selectedCheckedOut.value) { warnCheckedOutLocked(); return }

  const missingRequiredFields = []
  if (!String(formGuest.value.name || '').trim()) missingRequiredFields.push('Họ tên')
  if (!stayInfo.value.departure_date) missingRequiredFields.push('Ngày đi')
  if (String(pricingInfo.value.rate ?? '').trim() === '') missingRequiredFields.push('Giá phòng')
  if (missingRequiredFields.length) {
    uiStore.showToast(`Vui lòng nhập/chọn: ${missingRequiredFields.join(', ')}`, 'warning')
    return
  }

  if (!confirmOverbooking) {
    const confirmed = await uiStore.confirm({
      title: draftGuest.value ? 'Xác nhận thêm khách mới' : 'Xác nhận lưu thông tin',
      message: draftGuest.value
        ? `Bạn có chắc chắn muốn lưu khách mới "${formGuest.value.name || 'Khách'}" vào phòng không?`
        : 'Bạn có chắc chắn muốn lưu các thay đổi thông tin khách hàng này không?',
      confirmText: 'Lưu ngay',
      cancelText: 'Hủy',
    })
    if (!confirmed) return
  }

  let overbookingMessage = ''
  submitting.value = true
  try {
    const validRateCode = pricingInfo.value.rate_code && pricingInfo.value.rate_code !== 'Vui lòng chọn giá phòng'
      ? pricingInfo.value.rate_code
      : null

    const roomFields = {
      arrival_date: stayInfo.value.arrival_date,
      arrival_time: stayInfo.value.arrival_time,
      departure_date: stayInfo.value.departure_date,
      departure_time: stayInfo.value.departure_time,
      is_day_use: !!stayInfo.value.hourly,
      breakfast: !!stayInfo.value.breakfast,
      rate: parseNumber(pricingInfo.value.rate),
      rate_code: validRateCode,
      extra_bed_qty: Number(pricingInfo.value.extra_bed_qty || 0),
      extra_bed_rate: parseNumber(pricingInfo.value.extra_bed_price),
      room_note: stayInfo.value.notes,
      ...(confirmOverbooking ? { confirm_overbooking: true } : {}),
    }

    if (draftGuest.value) {
      let newId = null
      if (draftGuest.value.type === 'adult') {
        if (bookingRoomId.value) {
          const res = await addRoomGuest(bookingRoomId.value, {
            full_name: formGuest.value.name,
            title: formGuest.value.title,
            nationality_code: formGuest.value.nationality,
            dob: formGuest.value.dob,
            phone: formGuest.value.phone,
            email: formGuest.value.email,
            id_type: formGuest.value.id_type,
            id_number: formGuest.value.id_number,
            passport_number: isPassportType(formGuest.value.id_type)
              ? formGuest.value.id_number
              : formGuest.value.passport_number,
            id_issue_date: formGuest.value.id_issue_date,
            residence_type: formGuest.value.residence_type,
            address: formGuest.value.address,
            avatar: formGuest.value.avatar,
            ...roomFields,
          })
          newId = res.data?.data?.guest_id || res.data?.data?.id
        }
      } else {
        if (bookingId.value) {
          const res = await addBookingChild(bookingId.value, {
            booking_room_id: bookingRoomId.value,
            full_name: formGuest.value.name,
            title: formGuest.value.title,
            nationality_code: formGuest.value.nationality,
            dob: formGuest.value.dob,
            age_group: draftGuest.value.age_group,
            phone: formGuest.value.phone,
            email: formGuest.value.email,
            id_type: formGuest.value.id_type,
            id_number: formGuest.value.id_number,
            passport_number: isPassportType(formGuest.value.id_type)
              ? formGuest.value.id_number
              : formGuest.value.passport_number,
            id_issue_date: formGuest.value.id_issue_date,
            residence_type: formGuest.value.residence_type,
            address: formGuest.value.address,
            ...roomFields,
          })
          newId = res.data?.data?.id
        }
      }
      if (props.room) {
        props.room.rate = roomFields.rate
        props.room.rate_code = roomFields.rate_code
        props.room.breakfast = roomFields.breakfast
        props.room.extra_bed_qty = roomFields.extra_bed_qty
        props.room.extra_bed_rate = roomFields.extra_bed_rate
      }
      pricingInfo.value.rate = formatNumber(roomFields.rate)
      pricingInfo.value.extra_bed_price = formatNumber(roomFields.extra_bed_rate)
      draftGuest.value = null
      isEditingMode.value = false
      showTimePicker.value = false
      showNameSuggestions.value = false
      showIdNumberSuggestions.value = false
      uiStore.showToast('Đã thêm và lưu thông tin khách thành công!', 'success')
      await loadGuests(newId)
      notifyChanges()
      return
    }

    if (selectedGuest.value && bookingRoomId.value) {
      await updateBookingRoomGuest(bookingRoomId.value, selectedGuest.value.id, {
        full_name: formGuest.value.name,
        title: formGuest.value.title,
        nationality_code: formGuest.value.nationality,
        dob: formGuest.value.dob,
        phone: formGuest.value.phone,
        email: formGuest.value.email,
        id_type: formGuest.value.id_type,
        id_number: formGuest.value.id_number,
        passport_number: isPassportType(formGuest.value.id_type)
          ? formGuest.value.id_number
          : formGuest.value.passport_number,
        id_issue_date: formGuest.value.id_issue_date,
        residence_type: formGuest.value.residence_type,
        address: formGuest.value.address,
        avatar: formGuest.value.avatar,
        ...roomFields,
      })
    } else if (selectedChild.value) {
      await updateBookingChild(selectedChild.value.id, {
        full_name: formGuest.value.name,
        title: formGuest.value.title,
        nationality_code: formGuest.value.nationality,
        dob: formGuest.value.dob,
        phone: formGuest.value.phone,
        email: formGuest.value.email,
        id_type: formGuest.value.id_type,
        id_number: formGuest.value.id_number,
        passport_number: isPassportType(formGuest.value.id_type)
          ? formGuest.value.id_number
          : formGuest.value.passport_number,
        id_issue_date: formGuest.value.id_issue_date,
        residence_type: formGuest.value.residence_type,
        address: formGuest.value.address,
        ...roomFields,
      })
    }
    if (props.room) {
      props.room.rate = roomFields.rate
      props.room.rate_code = roomFields.rate_code
      props.room.breakfast = roomFields.breakfast
      props.room.extra_bed_qty = roomFields.extra_bed_qty
      props.room.extra_bed_rate = roomFields.extra_bed_rate
      props.room.note = roomFields.room_note
    }
    pricingInfo.value.rate = formatNumber(roomFields.rate)
    pricingInfo.value.extra_bed_price = formatNumber(roomFields.extra_bed_rate)
    isEditingMode.value = false
    showTimePicker.value = false
    showNameSuggestions.value = false
    showIdNumberSuggestions.value = false
    uiStore.showToast('Đã lưu thông tin khách thành công!', 'success')
    await loadGuests(selectedGuest.value?.id || selectedChild.value?.id)
    notifyChanges()
  } catch (e) {
    const errData = e.response?.data
    // Gia hạn làm âm phòng trống khi cấu hình cho phép over: hỏi xác nhận rồi lưu lại.
    if (e.response?.status === 409 && errData?.code === 'OVERBOOKING_CONFIRMATION_REQUIRED' && !confirmOverbooking) {
      overbookingMessage = errData.message || 'Cập nhật sẽ làm âm phòng trống loại phòng. Bạn có muốn tiếp tục?'
      return
    }
    console.error('Lỗi khi lưu thông tin:', e)
    let msg = errData?.message || 'Đã xảy ra lỗi khi lưu thông tin.'
    if (errData?.errors) {
      const firstKey = Object.keys(errData.errors)[0]
      if (firstKey && errData.errors[firstKey]?.[0]) {
        msg = errData.errors[firstKey][0]
      }
    }
    uiStore.showToast(msg, 'error')
  } finally {
    submitting.value = false
    if (overbookingMessage) {
      const acceptOver = await uiStore.confirm({
        title: 'Cảnh báo âm phòng trống',
        message: overbookingMessage,
        confirmText: 'Tiếp tục lưu',
        cancelText: 'Hủy',
      })
      if (acceptOver) await handleSave({ confirmOverbooking: true })
    }
  }
}

async function handleDeleteGuest() {
  if (selectedGuest.value?.isDraft || selectedChild.value?.isDraft) {
    cancelEditing()
    return
  }
  if (!selectedGuest.value && !selectedChild.value) {
    uiStore.showToast('Vui lòng chọn khách cần xóa!', 'warning')
    return
  }
  if (selectedCheckedOut.value) { warnCheckedOutLocked(); return }

  // Ràng buộc tối thiểu 1 người lớn trong phòng (Note 30/09 - Vy)
  if (selectedGuest.value && !selectedGuest.value.isDraft) {
    const realAdults = adults.value.filter(a => !a.isDraft)
    if (realAdults.length <= 1) {
      uiStore.showToast('Phòng phải giữ lại tối thiểu 1 người lớn để tính tiền phòng, không thể xóa khách!', 'warning')
      return
    }
  }

  const targetName = selectedGuest.value ? selectedGuest.value.name : selectedChild.value.name
  const confirmed = await uiStore.confirm({
    title: 'Xác nhận xóa khách',
    message: `Bạn có chắc chắn muốn xóa khách "${targetName}" khỏi phòng này và CSDL không?`,
    confirmText: 'Xóa ngay',
    cancelText: 'Hủy',
  })
  if (!confirmed) return

  submitting.value = true
  try {
    if (selectedGuest.value) {
      const guestIdToDelete = selectedGuest.value.id
      if (bookingRoomId.value) {
        await removeRoomGuest(bookingRoomId.value, guestIdToDelete)
      }
    } else if (selectedChild.value) {
      const childIdToDelete = selectedChild.value.id
      if (bookingId.value) {
        await removeBookingChild(bookingId.value, childIdToDelete)
      }
    }
    selectedGuest.value = null
    selectedChild.value = null
    isEditingMode.value = false
    uiStore.showToast('Đã xóa khách thành công khỏi phòng và CSDL!', 'success')
    await loadGuests()
    notifyChanges()
  } catch (e) {
    const errorMsg = e.response?.data?.message || e.message || 'Lỗi khi xóa khách.'
    uiStore.showToast(errorMsg, 'error')
    await loadGuests()
  } finally {
    submitting.value = false
  }
}

function handleScan() {
  uiStore.showToast('Đã kết nối máy quét CCCD/VNeID!', 'success')
}

function handleOverlayClick(e) {
  if (e.target === e.currentTarget) {
    showTimePicker.value = false
    emit('close')
  }
}

function handleKeyDown(e) {
  if (e.key !== 'Escape') return
  if (showSpecialRequestsModal.value || showChildBreakfastModal.value || showExtraBedModal.value) return
  emit('close')
}

function clearGuestField(field) {
  if (!isEditingMode.value) return
  formGuest.value[field] = ''
  if (field === 'name') {
    searchQueryName.value = ''
    nameSuggestions.value = []
    showNameSuggestions.value = false
  }
  if (field === 'id_number') {
    searchQueryIdNumber.value = ''
    idNumberSuggestions.value = []
    showIdNumberSuggestions.value = false
  }
  if (field === 'nationality') {
    nationalitySearch.value = ''
    showNationalitySuggestions.value = false
  }
}

function clearStayField(field) {
  if (!isEditingMode.value) return
  stayInfo.value[field] = ''
}

function clearPricingField(field) {
  if (!isEditingMode.value) return
  if (field === 'rate_code') {
    clearRateCode()
    return
  }
  pricingInfo.value[field] = ''
}

function firstNightCount(...values) {
  const found = values.find(v => v !== null && v !== undefined && v !== '' && Number.isFinite(Number(v)))
  return found === undefined ? 1 : Math.max(0, Number(found))
}

function formatDateForInput(d) {
  if (!d) return ''
  const str = String(d)
  if (str.includes('T')) {
    const parsedDate = new Date(str)
    if (!isNaN(parsedDate.getTime())) {
      const year = parsedDate.getTimezoneOffset() > 0 && str.endsWith('Z') 
        ? parsedDate.getFullYear() 
        : parsedDate.getFullYear()
      // Let's just use timezone-safe methods or get local values
      const month = String(parsedDate.getMonth() + 1).padStart(2, '0')
      const day = String(parsedDate.getDate()).padStart(2, '0')
      return `${year}-${month}-${day}`
    }
  }
  const datePart = str.split('T')[0]
  if (datePart.includes('/')) {
    const parts = datePart.split('/')
    if (parts.length === 3) {
      return `${parts[2]}-${parts[1].padStart(2, '0')}-${parts[0].padStart(2, '0')}`
    }
  }
  return datePart
}

// 24H Format Helper (HH:mm)
function formatTime24h(t) {
  if (!t) return ''
  const parts = String(t).split(':')
  if (parts.length >= 2) {
    const hh = parts[0].padStart(2, '0')
    const mm = parts[1].padStart(2, '0')
    return `${hh}:${mm}`
  }
  return t
}

function formatNumber(val) {
  if (val === null || val === undefined || val === '') return '0'
  const num = typeof val === 'number' ? Math.round(val) : parseNumber(val)
  return new Intl.NumberFormat('en-US').format(num)
}

function parseNumber(val) {
  if (val === null || val === undefined || val === '') return 0
  if (typeof val === 'number') return Math.round(val)
  let str = String(val).trim()
  if (str.includes('.') && /^\d+\.\d+$/.test(str)) {
    return Math.round(parseFloat(str)) || 0
  }
  const cleanStr = str.replace(/\D/g, '')
  return Number(cleanStr) || 0
}
</script>

<template>
  <Teleport to="body">
    <div class="modal-overlay" @click="handleOverlayClick">
      <div class="card" @click.stop>
        
        <!-- HEADER -->
        <div
          class="card-header"
          :style="{ background: topbarThemeBg, color: 'var(--pms-custom-theme-text, #ffffff)' }"
        >
          <div class="header-left">
            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
              <path d="M3 9l9-7 9 7v11a2 2 0 01-2 2H5a2 2 0 01-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/>
            </svg>
            <span>THÔNG TIN PHÒNG</span>
            <span class="badge-room">Mã: {{ room.booking_code || room.booking_id || '' }} &nbsp;·&nbsp; Phòng {{ room.room_number || '' }} — {{ room.room_type_name || room.room_type || '' }}</span>
          </div>

          <div class="header-actions">
            <!-- Xóa khách -->
            <button @click="handleDeleteGuest" class="btn-hd delete" :disabled="selectedCheckedOut || isEditingMode" :class="{ 'disabled-btn': selectedCheckedOut || isEditingMode }" :title="selectedCheckedOut ? 'Khách đã check out, không được xóa' : (isEditingMode ? 'Đang sửa thông tin, bấm Lưu hoặc Quay lại trước' : '')">
              <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6m4-6v6"/><path d="M9 6V4h6v2"/>
              </svg>Xoá khách
            </button>

            <!-- Sửa / Quay lại -->
            <button v-if="!isEditingMode" @click="startEditing" class="btn-hd edit" :disabled="selectedCheckedOut" :class="{ 'disabled-btn': selectedCheckedOut }" :title="selectedCheckedOut ? 'Khách đã check out, không được sửa' : ''">
              <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path d="M11 4H4a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 013 3L12 15l-4 1 1-4 9.5-9.5z"/>
              </svg>Sửa
            </button>
            <button v-else @click="cancelEditing" class="btn-hd cancel">
              <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/>
              </svg>Quay lại
            </button>

            <!-- Scan -->
            <button @click="handleScan" class="btn-hd scan" :disabled="isEditingMode" :class="{ 'disabled-btn': isEditingMode }" :title="isEditingMode ? 'Đang sửa thông tin, bấm Lưu hoặc Quay lại trước' : ''">
              <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <rect x="2" y="3" width="20" height="14" rx="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/>
              </svg>Scan
            </button>

            <!-- Lưu (Enabled when editing) -->
            <button @click="handleSave" class="btn-hd save" :disabled="!isEditingMode" :class="{ 'disabled-btn': !isEditingMode }">
              <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path d="M19 21H5a2 2 0 01-2-2V5a2 2 0 012-2h11l5 5v11a2 2 0 01-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/>
              </svg>Lưu
            </button>
            <button @click="emit('close')" class="close-x-btn">&times;</button>
          </div>
        </div>

        <!-- BODY -->
        <div class="card-body">
          <div v-if="draftGuest" class="draft-alert-banner">
            <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" class="text-amber-600 flex-shrink-0">
              <circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>
            </svg>
            <span>Đang thêm khách mới (<strong>{{ formGuest.name || 'Khách' }}</strong>). Vui lòng kiểm tra/nhập thông tin, sau đó bấm <strong>Lưu</strong> trên thanh tiêu đề để lưu vào hệ thống, hoặc bấm <strong>Quay lại</strong> để hủy.</span>
          </div>

          <div class="main-grid" :class="{ 'readonly-mode': !isEditingMode }">

            <!-- Ô 1 (CỘT 1, TRẢI 3 HÀNG): DANH SÁCH KHÁCH -->
            <div class="cell-guests">
              <div class="sec-label">
                <svg width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                  <path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/>
                </svg>
                DANH SÁCH KHÁCH
              </div>

              <!-- NGƯỜI LỚN -->
              <div class="g-group">
                <div class="g-group-label">NGƯỜI LỚN ({{ activeAdults.length }})</div>
                <div
                  v-for="g in sortedAdults"
                  :key="g.id"
                  @click="onGuestItemClick(g, 'adult')"
                  class="g-item"
                  :class="{ active: selectedGuest?.id === g.id, 'g-out': isCheckedOutPerson(g), 'g-locked': isEditingMode && selectedGuest?.id !== g.id }"
                >
                  <span
                    :class="[g.is_primary ? 'icon-rep' : 'icon-sub', { 'icon-clickable': !g.is_primary && !g.isDraft && !isCheckedOutPerson(g) }]"
                    :title="g.is_primary ? 'Khách chính' : 'Đặt làm khách chính'"
                    @click.stop="makePrimaryGuest(g)"
                  >
                    <svg width="13" height="13" fill="currentColor" viewBox="0 0 24 24">
                      <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>
                    </svg>
                  </span>
                  <span class="g-name">
                    {{ g.name }}
                    <span v-if="g.isDraft" class="draft-badge">(Mới)</span>
                    <span v-if="isCheckedOutPerson(g)" class="out-badge">- Đã trả phòng</span>
                  </span>
                </div>

                <button v-if="!addingAdult" @click="doAddAdult" :disabled="isEditingMode" class="btn-add">+ Thêm người lớn</button>
              </div>

              <!-- TRẺ EM -->
              <div class="g-group">
                <div class="g-group-label">TRẺ EM ({{ activeChildren.length }})</div>
                <div
                  v-for="c in sortedChildren"
                  :key="c.id"
                  @click="onGuestItemClick(c, 'child')"
                  class="g-item"
                  :class="{ active: selectedChild?.id === c.id, 'g-out': isCheckedOutPerson(c), 'g-locked': isEditingMode && selectedChild?.id !== c.id }"
                >
                  <span class="icon-sub">
                    <svg width="13" height="13" fill="currentColor" viewBox="0 0 24 24">
                      <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>
                    </svg>
                  </span>
                  <span class="g-name">
                    {{ c.name }}
                    <span v-if="c.isDraft" class="draft-badge">(Mới)</span>
                    <span v-if="isCheckedOutPerson(c)" class="out-badge">- Đã trả phòng</span>
                  </span>
                </div>

                <button v-if="!addingChild" @click="doAddChild('child')" :disabled="isEditingMode" class="btn-add">+ Thêm trẻ em</button>
              </div>

              <!-- EM BÉ -->
              <div class="g-group">
                <div class="g-group-label">EM BÉ ({{ activeBabies.length }})</div>
                <div
                  v-for="b in sortedBabies"
                  :key="b.id"
                  @click="onGuestItemClick(b, 'baby')"
                  class="g-item"
                  :class="{ active: selectedChild?.id === b.id, 'g-out': isCheckedOutPerson(b), 'g-locked': isEditingMode && selectedChild?.id !== b.id }"
                >
                  <span class="icon-sub">
                    <svg width="13" height="13" fill="currentColor" viewBox="0 0 24 24">
                      <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>
                    </svg>
                  </span>
                  <span class="g-name">
                    {{ b.name }}
                    <span v-if="b.isDraft" class="draft-badge">(Mới)</span>
                    <span v-if="isCheckedOutPerson(b)" class="out-badge">- Đã trả phòng</span>
                  </span>
                </div>

                <button v-if="!addingBaby" @click="doAddChild('baby')" :disabled="isEditingMode" class="btn-add">+ Thêm em bé</button>
              </div>
            </div>

            <!-- Ô 2 (HÀNG 1, CỘT 2-3): THÔNG TIN CÁ NHÂN -->
            <div class="cell-personal">
              <div class="sec-label">
                <svg width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                  <path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/>
                </svg>
                THÔNG TIN CÁ NHÂN
              </div>

              <div class="avatar-block">
                <div class="avatar-col">
                  <div class="id-avatar overflow-hidden flex items-center justify-center bg-slate-100 rounded-lg cursor-pointer hover:bg-slate-200 transition-colors" @click="triggerAvatarUpload" title="Nhấp để tải/thay đổi ảnh">
                    <img v-if="formGuest.avatar" :src="formGuest.avatar.startsWith('/') ? formGuest.avatar : '/' + formGuest.avatar" class="w-full h-full object-cover" />
                    <svg v-else width="38" height="38" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                      <path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/>
                    </svg>
                  </div>
                  <div class="avatar-btns">
                    <input type="file" ref="avatarInput" @change="handleAvatarFileChange" accept="image/*" class="hidden" />
                    <button type="button" class="btn-xs cursor-pointer" @click="triggerAvatarUpload">
                      <svg width="10" height="10" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/>
                      </svg>Ảnh
                    </button>
                  </div>
                </div>

                <div class="personal-fields-wrapper">
                  <!-- Row 1 -->
                  <div class="personal-grid">
                    <div class="f">
                      <label>Danh xưng</label>
                      <div class="clearable-control select-control title-control">
                        <select v-model="formGuest.title" :disabled="!isEditingMode" :class="{ 'is-empty': !formGuest.title }">
                          <option value="" disabled hidden>Danh xưng</option>
                          <option v-for="t in titleOptions" :key="t" :value="t">{{ t }}</option>
                        </select>
                        <button v-if="isEditingMode && formGuest.title" type="button" tabindex="-1" class="field-clear-btn" title="Xóa danh xưng" aria-label="Xóa danh xưng" @click="clearGuestField('title')">&times;</button>
                      </div>
                    </div>
                    <div class="f relative suggestion-container">
                      <label>Họ tên <span class="req">*</span></label>
                      <div class="clearable-control">
                        <input
                          type="text"
                          v-model="formGuest.name"
                          required
                          @input="onNameInput($event.target.value)"
                          @focus="onNameFocus"
                          :disabled="!isEditingMode"
                          autocomplete="off"
                        >
                        <button
                          v-if="isEditingMode && formGuest.name"
                          type="button"
                          tabindex="-1"
                          class="field-clear-btn"
                          title="Xóa họ tên"
                          aria-label="Xóa họ tên"
                          @click="clearGuestField('name')"
                        >&times;</button>
                      </div>
                      <!-- Dropdown gợi ý Tên khách -->
                      <div 
                        v-if="showNameSuggestions && nameSuggestions.length > 0"
                        class="suggestion-dropdown"
                      >
                        <div 
                          v-for="sug in nameSuggestions" 
                          :key="sug.id"
                          @mousedown.prevent="selectSuggestion(sug)"
                          class="suggestion-item"
                          v-html="highlightGuestSuggestion(sug, searchQueryName)"
                        ></div>
                      </div>
                    </div>
                    <div class="f relative nationality-container suggestion-container">
                      <label>Quốc tịch</label>
                      <div class="clearable-control">
                        <input
                          type="text"
                          :value="nationalitySearch"
                          @input="onNationalityInput"
                          @focus="onNationalityFocus"
                          @blur="onNationalityBlur"
                          @keydown="onNationalityKeydown"
                          :disabled="!isEditingMode"
                          placeholder="Nhập mã hoặc tên nước..."
                          autocomplete="off"
                        />
                        <button
                          v-if="isEditingMode && nationalitySearch"
                          type="button"
                          tabindex="-1"
                          class="field-clear-btn"
                          title="Xóa quốc tịch"
                          aria-label="Xóa quốc tịch"
                          @click="clearGuestField('nationality')"
                        >&times;</button>
                      </div>
                      <!-- Dropdown gợi ý Quốc tịch -->
                      <div 
                        v-if="showNationalitySuggestions && filteredNationalities.length > 0" 
                        class="suggestion-dropdown" 
                        ref="nationalityDropdownRef"
                        style="width: 320px;"
                      >
                        <div
                          v-for="(n, idx) in filteredNationalities"
                          :key="n.code"
                          @mousedown.prevent="selectNationality(n)"
                          @mouseenter="nationalityHighlight = idx"
                          class="suggestion-item"
                          :class="{ highlighted: idx === nationalityHighlight }"
                        >
                          {{ n.label }}
                        </div>
                      </div>
                    </div>
                    <div class="f">
                      <label>Sinh nhật</label>
                      <RoomInfoDatePicker
                        v-model="formGuest.dob"
                        :disabled="!isEditingMode"
                        placeholder="dd/mm/yyyy"
                      />
                    </div>
                  </div>

                  <!-- Row 2 -->
                  <div class="personal-grid-2">
                    <div class="f">
                      <label>Email</label>
                      <div class="clearable-control">
                        <input type="email" v-model="formGuest.email" :disabled="!isEditingMode" placeholder="name@example.com">
                        <button v-if="isEditingMode && formGuest.email" type="button" tabindex="-1" class="field-clear-btn" title="Xóa email" aria-label="Xóa email" @click="clearGuestField('email')">&times;</button>
                      </div>
                    </div>
                    <div class="f">
                      <label>Điện thoại</label>
                      <div class="clearable-control">
                        <input type="text" v-model="formGuest.phone" :disabled="!isEditingMode" placeholder="+84...">
                        <button v-if="isEditingMode && formGuest.phone" type="button" tabindex="-1" class="field-clear-btn" title="Xóa điện thoại" aria-label="Xóa điện thoại" @click="clearGuestField('phone')">&times;</button>
                      </div>
                    </div>
                    <!-- SỐ LƯỢT LƯU TRÚ: ALWAYS DISABLED / XÁM -->
                    <div class="f">
                      <label>Số lượt lưu trú</label>
                      <input type="number" v-model.number="formGuest.stay_count" disabled class="always-gray" style="text-align: center;">
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <!-- Ô 3 (HÀNG 2, CỘT 2-3): GIẤY TỜ TÙY THÂN -->
            <div class="cell-docs">
              <div class="sec-label">
                <svg width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                  <rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/>
                </svg>
                GIẤY TỜ TÙY THÂN
              </div>
              <div class="g docs-grid">
                <div class="f">
                  <label>Loại giấy tờ</label>
                  <div class="clearable-control select-control">
                    <select v-model="formGuest.id_type" :disabled="!isEditingMode" :class="{ 'is-empty': !formGuest.id_type }">
                      <option value="" disabled hidden>Loại giấy tờ</option>
                      <option v-for="it in idTypeSelectOptions" :key="it.value" :value="it.value">{{ it.label }}</option>
                    </select>
                    <button v-if="isEditingMode && formGuest.id_type" type="button" tabindex="-1" class="field-clear-btn" title="Xóa loại giấy tờ" aria-label="Xóa loại giấy tờ" @click="clearGuestField('id_type')">&times;</button>
                  </div>
                </div>
                <div class="f relative suggestion-container">
                  <label>Số giấy tờ</label>
                  <div class="clearable-control">
                    <input
                      type="text"
                      v-model="formGuest.id_number"
                      @input="onIdNumberInput($event.target.value)"
                      @focus="onIdNumberFocus"
                      :disabled="!isEditingMode"
                      autocomplete="off"
                    >
                    <button v-if="isEditingMode && formGuest.id_number" type="button" tabindex="-1" class="field-clear-btn" title="Xóa số giấy tờ" aria-label="Xóa số giấy tờ" @click="clearGuestField('id_number')">&times;</button>
                  </div>
                  <!-- Dropdown gợi ý Số giấy tờ -->
                  <div 
                    v-if="showIdNumberSuggestions && idNumberSuggestions.length > 0"
                    class="suggestion-dropdown"
                  >
                    <div 
                      v-for="sug in idNumberSuggestions" 
                      :key="sug.id"
                      @mousedown.prevent="selectSuggestion(sug)"
                      class="suggestion-item"
                      v-html="highlightGuestSuggestion(sug, searchQueryIdNumber)"
                    ></div>
                  </div>
                </div>
                <div class="f">
                  <label>Ngày phát hành</label>
                  <RoomInfoDatePicker
                    v-model="formGuest.id_issue_date"
                    :disabled="!isEditingMode || stayInfo.hourly"
                    placeholder="dd/mm/yyyy"
                  />
                </div>
                <div class="f">
                  <label>Thường trú / Tạm trú</label>
                  <div class="clearable-control select-control">
                    <select v-model="formGuest.residence_type" :disabled="!isEditingMode" :class="{ 'is-empty': !formGuest.residence_type }">
                      <option value="" disabled hidden>Thường trú / Tạm trú</option>
                      <option
                        v-for="rt in residenceTypesList"
                        :key="rt.id"
                        :value="rt.name_new_form || rt.name || rt.id"
                      >
                        {{ rt.name_new_form || rt.name }}
                      </option>
                    </select>
                    <button v-if="isEditingMode && formGuest.residence_type" type="button" tabindex="-1" class="field-clear-btn" title="Xóa thường trú / tạm trú" aria-label="Xóa thường trú / tạm trú" @click="clearGuestField('residence_type')">&times;</button>
                  </div>
                </div>
                <div class="f span-4">
                  <label>Địa chỉ</label>
                  <div class="clearable-control">
                    <input type="text" v-model="formGuest.address" :disabled="!isEditingMode" placeholder="Số nhà, đường, phường/xã...">
                    <button v-if="isEditingMode && formGuest.address" type="button" tabindex="-1" class="field-clear-btn" title="Xóa địa chỉ" aria-label="Xóa địa chỉ" @click="clearGuestField('address')">&times;</button>
                  </div>
                </div>
              </div>
            </div>

            <!-- Ô 4 (HÀNG 3, CỘT 2): THÔNG TIN LƯU TRÚ -->
            <div class="cell-stay">
              <div class="sec-label">
                <svg width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                  <rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>
                </svg>
                THÔNG TIN LƯU TRÚ
              </div>
              <div class="g stay-grid">
                <!-- NGÀY ĐẾN: ALWAYS DISABLED / XÁM NHƯNG ĐỒNG BỘ NỀN VÀNG BẮT BUỘC -->
                <div class="f">
                  <label>Ngày đến <span class="req">*</span></label>
                  <RoomInfoDatePicker
                    v-model="stayInfo.arrival_date"
                    disabled
                    required
                    placeholder="dd/mm/yyyy"
                  />
                </div>
                <!-- GIỜ ĐẾN (24H FORMAT HH:mm): ALWAYS DISABLED / XÁM -->
                <div class="f">
                  <label>Giờ đến</label>
                  <input type="text" v-model="stayInfo.arrival_time" disabled class="always-gray" :placeholder="standardCheckInTime" style="text-align: center;">
                </div>
                <!-- NGÀY ĐỊ -->
                <div class="f">
                  <label>Ngày đi <span class="req">*</span></label>
                  <RoomInfoDatePicker
                    v-model="stayInfo.departure_date"
                    :min-date="stayInfo.arrival_date"
                    :disabled="!isEditingMode || stayInfo.hourly"
                    required
                    placeholder="dd/mm/yyyy"
                  />
                </div>
                <!-- GIỜ ĐỊ (CUSTOM 24H PICKER COMPONENT: 00 -> 23 HOURS) -->
                <div class="f">
                  <label>Giờ đi</label>
                  <TimePicker24h
                    v-model="stayInfo.departure_time"
                    :default-time="standardCheckOutTime"
                    :disabled="!isEditingMode"
                    :drop-up="true"
                  />
                </div>

                <!-- ĐÊM: ALWAYS DISABLED / XÁM -->
                <div class="f">
                  <label>Đêm</label>
                  <input type="number" v-model.number="stayInfo.nights" disabled class="always-gray" style="text-align: center;">
                </div>
              </div>

              <div class="stay-row-2">
                <div class="f flex-shrink-0">
                  <label>N.lớn / T.em / E.bé</label>
                  <div class="occupant-box">
                    <input type="text" v-model="stayInfo.occupants_str" disabled style="width: 82px; text-align: center; font-weight: 600;">
                    <!-- ALWAYS ENABLED SUB-FEATURE BUTTON -->
                    <button class="btn-act" @click="showChildBreakfastModal = true" style="font-size: 12px; padding: 0 10px;">Chi tiết trẻ em</button>
                  </div>
                </div>
                <div class="checkbox-row">
                  <label class="cb"><input type="checkbox" v-model="stayInfo.breakfast" :disabled="!isEditingMode"> Ăn sáng</label>
                  <label class="cb"><input type="checkbox" v-model="stayInfo.hourly" :disabled="isDayUseDisabled" @change="onHourlyToggle"> Phòng theo giờ</label>
                </div>
              </div>
              <div class="f" style="margin-top: 10px;">
                <label>Ghi chú</label>
                <div class="clearable-control">
                  <input type="text" v-model="stayInfo.notes" :disabled="!isEditingMode" placeholder="">
                  <button v-if="isEditingMode && stayInfo.notes" type="button" tabindex="-1" class="field-clear-btn" title="Xóa ghi chú" aria-label="Xóa ghi chú" @click="clearStayField('notes')">&times;</button>
                </div>
              </div>
            </div>

            <!-- Ô 5 (HÀNG 3, CỘT 3): GIÁ PHÒNG & YÊU CẦU -->
            <div class="cell-price">
              <div class="sec-label">
                <svg width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                  <line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/>
                </svg>
                GIÁ PHÒNG &amp; YÊU CẦU
              </div>
              <div class="g price-grid-1">
                <div class="f">
                  <label>Giá phòng <span class="req">*</span></label>
                  <div class="clearable-control">
                    <input
                      type="text"
                      :value="pricingInfo.rate"
                      required
                      :disabled="!isEditingMode"
                      @input="onRateInput"
                      @focus="onRateFocus"
                      @blur="onRateBlur"
                    >
                    <button v-if="isEditingMode && String(pricingInfo.rate || '').trim()" type="button" tabindex="-1" class="field-clear-btn" title="Xóa giá phòng" aria-label="Xóa giá phòng" @click="clearPricingField('rate')">&times;</button>
                  </div>
                </div>
                <div class="f">
                  <label>Rate code</label>
                  <div class="clearable-control select-control">
                    <select v-model="pricingInfo.rate_code" :disabled="!isEditingMode" @change="onRateCodeChange($event.target.value)" class="w-full" :class="{ 'is-empty': !pricingInfo.rate_code }">
                      <option value="" disabled hidden>-- Chọn Mã Giá / Mặc định --</option>
                      <option v-for="rc in rateCodes" :key="rc.id || rc.code || rc.Ma" :value="rc.code || rc.Ma">
                        {{ rc.code || rc.Ma }}{{ (rc.name || rc.Ten) ? ' - ' + (rc.name || rc.Ten) : '' }}
                      </option>
                    </select>
                    <button
                      v-if="isEditingMode && pricingInfo.rate_code"
                      type="button"
                      @click="clearRateCode"
                      tabindex="-1"
                      class="field-clear-btn"
                      title="Xóa / Bỏ chọn Rate Code"
                      aria-label="Xóa / Bỏ chọn Rate Code"
                    >
                      &times;
                    </button>
                  </div>
                </div>
                <div class="f">
                  <label>Khuyến mãi / Tăng giảm</label>
                  <div class="clearable-control select-control">
                    <select v-model="pricingInfo.discount_type" :disabled="!isEditingMode" :class="{ 'is-empty': !pricingInfo.discount_type }">
                      <option value="" disabled hidden>Khuyến mãi / Tăng giảm</option>
                      <option>Tăng/Giảm giá</option><option>Giảm 10%</option><option>Early Bird</option>
                    </select>
                    <button v-if="isEditingMode && pricingInfo.discount_type" type="button" tabindex="-1" class="field-clear-btn" title="Xóa khuyến mãi / tăng giảm" aria-label="Xóa khuyến mãi / tăng giảm" @click="clearPricingField('discount_type')">&times;</button>
                  </div>
                </div>
                <div class="btn-wrapper">
                  <!-- ALWAYS ENABLED SUB-FEATURE BUTTON -->
                  <button class="btn-act" @click="showSpecialRequestsModal = true">
                    <svg width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                      <path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/>
                      <line x1="7" y1="7" x2="7.01" y2="7"/>
                    </svg>Yêu cầu đặc biệt<span v-if="roomSpecialRequests.length > 0" class="ml-1 px-1.5 py-0.5 text-xs bg-white/20 text-white rounded-full font-semibold">({{ roomSpecialRequests.length }})</span>
                  </button>
                </div>
              </div>

              <!-- DANH SÁCH YÊU CẦU ĐẶC BIỆT ĐÃ CHỌN -->
              <div v-if="roomSpecialRequests.length > 0" class="special-requests-tags">
                <span class="sr-label">
                  <svg width="12" height="12" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" class="text-slate-400">
                    <path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/>
                    <line x1="7" y1="7" x2="7.01" y2="7"/>
                  </svg>
                  Yêu cầu:
                </span>
                <span 
                  v-for="req in roomSpecialRequests" 
                  :key="req.id"
                  class="sr-badge"
                  :title="req.name || req.code"
                  @click="showSpecialRequestsModal = true"
                >
                  <span class="sr-dot"></span>
                  <span class="sr-text">{{ req.name || req.code }}</span>
                  <button
                    v-if="isEditingMode"
                    type="button"
                    @click.stop="quickRemoveSpecialRequest(req)"
                    class="sr-remove-btn"
                    title="Gỡ yêu cầu này"
                  >
                    &times;
                  </button>
                </span>
              </div>
              
              <div class="g price-grid-2">
                <!-- THÊM GIƯỜNG (SỐ LƯỢNG) -->
                <div class="f">
                  <label>Thêm giường</label>
                  <div class="relative flex items-center">
                    <input
                      type="number"
                      :value="pricingInfo.extra_bed_qty || 0"
                      :disabled="!isEditingMode"
                      min="0"
                      max="10"
                      @input="onExtraBedQtyInput"
                      class="w-full h-8 px-2.5 pr-6 font-normal text-[#000000D9] border border-slate-300 rounded-lg focus:outline-none focus:ring-1 focus:ring-sky-500 bg-white text-xs disabled:bg-slate-100 disabled:text-slate-500 shadow-2xs"
                    />
                    <div v-if="isEditingMode" class="absolute right-1.5 flex flex-col justify-center gap-0.5 select-none">
                      <button type="button" @click="handleExtraBedQtyChange(1)" class="hover:text-sky-600 text-slate-400 cursor-pointer p-0 text-xs leading-none border-none bg-transparent">
                        ▲
                      </button>
                      <button type="button" @click="handleExtraBedQtyChange(-1)" class="hover:text-sky-600 text-slate-400 cursor-pointer p-0 text-xs leading-none border-none bg-transparent">
                        ▼
                      </button>
                    </div>
                  </div>
                </div>
                
                <!-- GIÁ THÊM GIƯỜNG (THÀNH TIỀN) -->
                <div class="f">
                  <label>Giá thêm giường</label>
                  <div class="relative flex items-center">
                    <input
                      type="text"
                      :value="pricingInfo.extra_bed_price"
                      :disabled="!isEditingMode"
                      @input="onExtraBedPriceInput"
                      @focus="onExtraBedPriceFocus"
                      @blur="onExtraBedPriceBlur"
                      class="w-full h-8 px-2.5 pr-6 font-normal text-[#000000D9] border border-slate-300 rounded-lg focus:outline-none focus:ring-1 focus:ring-sky-500 bg-white text-xs text-left disabled:bg-slate-100 disabled:text-slate-500 shadow-2xs"
                    />
                    <div v-if="isEditingMode" class="absolute right-1.5 flex flex-col justify-center gap-0.5 select-none">
                      <button type="button" @click="handleExtraBedPriceChange(50000)" class="hover:text-sky-600 text-slate-400 cursor-pointer p-0 text-xs leading-none border-none bg-transparent">
                        ▲
                      </button>
                      <button type="button" @click="handleExtraBedPriceChange(-50000)" class="hover:text-sky-600 text-slate-400 cursor-pointer p-0 text-xs leading-none border-none bg-transparent">
                        ▼
                      </button>
                    </div>
                  </div>
                </div>

                <div class="btn-wrapper price-btn-col">
                  <!-- ALWAYS ENABLED SUB-FEATURE BUTTON -->
                  <button class="btn-act" @click="showExtraBedModal = true">
                    <svg width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                      <rect x="3" y="3" width="18" height="18" rx="2"/><line x1="3" y1="9" x2="21" y2="9"/><line x1="9" y1="21" x2="9" y2="9"/>
                    </svg>Chi tiết thêm giường
                  </button>
                </div>
              </div>
            </div>

          </div><!-- /main-grid -->
        </div><!-- /card-body -->

      </div>
    </div>
  </Teleport>

  <!-- SUB-MODALS LINKED DIRECTLY TO ROOM DATA -->
  <SpecialRequestsModal
    v-model:show="showSpecialRequestsModal"
    :room="formattedRoomForModals"
    @saved="onSpecialRequestsSaved"
  />

  <ChildBreakfastModal
    v-model:show="showChildBreakfastModal"
    :room="formattedRoomForModals"
    :bookingId="bookingId"
    @saved="notifyChanges()"
  />

  <ExtraBedModal
    v-model:show="showExtraBedModal"
    :room="formattedRoomForModals"
    :system-date="systemDate"
    @saved="onExtraBedSaved"
  />
</template>

<style scoped>
.modal-overlay {
  position: fixed;
  inset: 0;
  z-index: 100;
  display: flex;
  align-items: center;
  justify-content: center;
  background: rgba(0, 0, 0, 0.55);
  backdrop-filter: blur(4px);
  padding: clamp(8px, 1.5vh, 20px) clamp(8px, 1.5vw, 16px);
  overflow-y: auto;
}

.card {
  background: #fff;
  font-family: 'Roboto', system-ui, -apple-system, sans-serif;
  border-radius: 12px;
  box-shadow: 0 10px 30px rgba(0, 0, 0, 0.22);
  width: 100%;
  max-width: min(97vw, 1400px);
  max-height: min(96vh, 900px);
  display: flex;
  flex-direction: column;
  overflow: hidden;
  margin: auto;
  animation: modalIn 0.15s ease-out;
}

/* HEADER */
.card-header {
  color: #fff;
  padding: 8px 16px;
  display: flex;
  justify-content: space-between;
  align-items: center;
  flex-shrink: 0;
}
.header-left {
  display: flex;
  align-items: center;
  gap: 12px;
  font-size: 14px;
  font-weight: 600;
  letter-spacing: 0.3px;
}
.badge-room {
  background: rgba(255, 255, 255, 0.14);
  border: 1px solid rgba(255, 255, 255, 0.25);
  border-radius: 6px;
  padding: 3px 12px;
  font-size: 12px;
  font-weight: 400;
  color: inherit;
}
.header-actions {
  display: flex;
  gap: 8px;
  align-items: center;
}
.btn-hd {
  border-radius: 8px;
  font-size: 12px;
  font-weight: 600;
  height: 32px;
  padding: 0 12px;
  cursor: pointer;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  border: 1px solid transparent;
  box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
  transition: all 0.15s ease;
  white-space: nowrap;
  user-select: none;
}
.btn-hd:hover:not(:disabled) {
  opacity: 0.95;
  box-shadow: 0 2px 4px 0 rgba(0, 0, 0, 0.1);
}
.btn-hd.save {
  background: #ffffff;
  color: var(--pms-custom-theme, #006bdb);
  border-color: rgba(255, 255, 255, 0.4);
  font-weight: 600;
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.12);
}
.btn-hd.save:hover:not(:disabled) {
  background: #f8fafc;
  color: #0056b3;
  box-shadow: 0 2px 6px rgba(0, 0, 0, 0.18);
}
.btn-hd.edit,
.btn-hd.cancel,
.btn-hd.scan {
  background: rgba(255, 255, 255, 0.18);
  color: #ffffff;
  border-color: rgba(255, 255, 255, 0.35);
  backdrop-filter: blur(4px);
}
.btn-hd.edit:hover:not(:disabled),
.btn-hd.cancel:hover:not(:disabled),
.btn-hd.scan:hover:not(:disabled) {
  background: rgba(255, 255, 255, 0.28);
  border-color: rgba(255, 255, 255, 0.5);
  color: #ffffff;
}
.btn-hd.delete {
  background: #dc2626;
  border-color: #b91c1c;
  color: #ffffff;
}
.btn-hd.delete:hover:not(:disabled) {
  background: #b91c1c;
  border-color: #991b1b;
}
.btn-hd.disabled-btn,
.btn-hd:disabled {
  background: rgba(255, 255, 255, 0.12) !important;
  border-color: rgba(255, 255, 255, 0.2) !important;
  color: rgba(255, 255, 255, 0.5) !important;
  opacity: 0.6;
  cursor: not-allowed;
  pointer-events: none;
}

.close-x-btn {
  background: none;
  border: none;
  color: rgba(255, 255, 255, 0.85);
  font-size: 20px;
  cursor: pointer;
  margin-left: 6px;
  line-height: 1;
  width: 28px;
  height: 28px;
  border-radius: 6px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  transition: all 0.15s ease;
}
.close-x-btn:hover {
  background: rgba(255, 255, 255, 0.2);
  color: #ffffff;
}

/* BODY & MAIN GRID */
.card-body {
  padding: 10px 14px 12px;
  flex: 1;
  min-height: 0;
  overflow-y: auto;
}

.main-grid {
  display: grid;
  grid-template-columns: 200px 1fr 1.3fr;
  grid-template-rows: auto auto auto;
  border: 1px solid #cbd5e1;
  border-radius: 8px;
  overflow: visible;
  gap: 0;
  background: #fff;
  transition: background-color 0.2s;
}

/* READONLY / VÙNG XÁM MODE FOR FORM INPUTS */
.main-grid.readonly-mode input:disabled,
.main-grid.readonly-mode select:disabled {
  background-color: #f1f5f9 !important;
  color: #64748b !important;
  border-color: #cbd5e1 !important;
  cursor: not-allowed !important;
}

/* ALWAYS GRAY FIELDS (THÁO CHỨC NĂNG EDIT HOÀN TOÀN) */
input.always-gray,
input.always-gray:disabled {
  background-color: #f1f5f9 !important;
  color: #64748b !important;
  border-color: #cbd5e1 !important;
  cursor: not-allowed !important;
}

/* CELLS */
.cell-guests {
  grid-column: 1;
  grid-row: 1 / 4;
  border-right: 1px solid #cbd5e1;
  padding: 10px 12px;
  background: #fff;
  min-width: 0;
}
.cell-personal {
  grid-column: 2 / 4;
  grid-row: 1;
  border-bottom: 1px solid #cbd5e1;
  padding: 10px 14px;
  min-width: 0;
}
.cell-docs {
  grid-column: 2 / 4;
  grid-row: 2;
  border-bottom: 1px solid #cbd5e1;
  padding: 10px 14px;
  min-width: 0;
}
.cell-stay {
  grid-column: 2;
  grid-row: 3;
  border-right: 1px solid #cbd5e1;
  padding: 10px 12px;
  min-width: 0;
}
.cell-price {
  grid-column: 3;
  grid-row: 3;
  padding: 10px 12px;
  min-width: 0;
}

/* SECTION LABEL */
.sec-label {
  font-size: 12px;
  font-weight: 600;
  color: #000000d9;
  letter-spacing: 0.5px;
  text-transform: uppercase;
  display: flex;
  align-items: center;
  gap: 6px;
  padding-bottom: 6px;
  margin-bottom: 8px;
  border-bottom: 1px solid #e2e8f0;
}

/* FIELD STYLING */
.f { display: flex; flex-direction: column; gap: 3px; min-width: 0; }
.f label {
  font-size: 12px;
  color: #000000d9;
  font-weight: 600;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.f label .req { color: #ef4444; }
.f input, .f select {
  border: 1px solid #cbd5e1;
  border-radius: 8px;
  padding: 5px 8px;
  font-size: 12px;
  font-weight: 400;
  color: #000000d9;
  background: #fff;
  height: 32px;
  outline: none;
  width: 100%;
  box-sizing: border-box;
  text-overflow: ellipsis;
  white-space: nowrap;
  transition: border-color 0.15s, background-color 0.15s;
}
.f input::placeholder { color: #a8b0bf; font-weight: 400; }
.f select:has(option[value=""]:checked),
.f select.is-empty { color: #a8b0bf; font-weight: 400; }
.f input:focus:not(:disabled), .f select:focus:not(:disabled) { border-color: #2563eb; box-shadow: 0 0 0 2px rgba(37,99,235,0.1); }

/* REQUIRED FIELDS: Pale yellow background #FFF8DB, border #F1DD8A, focus #eab308 */
.f input:required:not(:disabled),
.f input.is-required:not(:disabled),
.f select:required:not(:disabled),
.f select.is-required:not(:disabled) {
  background: #FFF8DB !important;
  background-color: #FFF8DB !important;
  border-color: #F1DD8A !important;
}
.f input:required:not(:disabled):focus,
.f input.is-required:not(:disabled):focus,
.f select:required:not(:disabled):focus,
.f select.is-required:not(:disabled):focus {
  border-color: #eab308 !important;
  box-shadow: 0 0 0 2px rgba(234, 179, 8, 0.2) !important;
}

.clearable-control {
  position: relative;
  width: 100%;
  min-width: 0;
}
.clearable-control > input,
.clearable-control > select { padding-right: 22px; }
.clearable-control.select-control > select { padding-right: 32px; }
.field-clear-btn {
  position: absolute;
  z-index: 2;
  top: 50%;
  right: 5px;
  width: 16px;
  height: 16px;
  padding: 0;
  transform: translateY(-50%);
  display: inline-flex;
  align-items: center;
  justify-content: center;
  border: 0;
  background: transparent;
  color: #94a3b8;
  font-size: 15px;
  line-height: 1;
  cursor: pointer;
}
.select-control .field-clear-btn { right: 17px; }
.title-control > select { padding-right: 28px; }
.title-control .field-clear-btn { right: 16px; }
.field-clear-btn:hover { color: #ef4444; }

.span-2 { grid-column: span 2; }
.span-4 { grid-column: span 4; }

/* PERSONAL FIELDS FLEX/GRID WRAPPER */
.personal-fields-wrapper {
  flex: 1;
  display: flex;
  flex-direction: column;
  gap: 6px;
  min-width: 0;
}
.personal-grid {
  display: grid;
  grid-template-columns: 110px minmax(0, 1.4fr) minmax(0, 1.4fr) 145px;
  gap: 6px 10px;
}
.personal-grid-2 {
  display: grid;
  grid-template-columns: 1.4fr 1.2fr 110px;
  gap: 6px 10px;
}

/* CUSTOM 24H TIME PICKER STYLING */
.time-picker-rel {
  position: relative;
  width: 100%;
}
.time-input-box {
  position: relative;
  display: flex;
  align-items: center;
  width: 100%;
}
.clock-ic {
  position: absolute;
  right: 6px;
  font-size: 12px;
  cursor: pointer;
  user-select: none;
  opacity: 0.7;
}
.clock-ic:hover { opacity: 1; }

.time-picker-popover {
  position: absolute;
  bottom: calc(100% + 4px);
  left: 0;
  z-index: 9999;
  display: flex;
  background: #fff;
  border: 1.5px solid #2563eb;
  border-radius: 8px;
  box-shadow: 0 10px 25px rgba(0, 0, 0, 0.25);
  width: 160px;
  height: 180px;
  overflow: hidden;
}
.tp-col {
  flex: 1;
  display: flex;
  flex-direction: column;
  border-right: 1px solid #e2e8f0;
}
.tp-col:last-child { border-right: none; }
.tp-head {
  background: #2563eb;
  color: #fff;
  font-size: 12px;
  font-weight: 600;
  text-align: center;
  padding: 4px 0;
  text-transform: uppercase;
}
.tp-list {
  flex: 1;
  overflow-y: auto;
}
.tp-item {
  padding: 4px 0;
  text-align: center;
  font-size: 12px;
  font-weight: 400;
  color: #334155;
  cursor: pointer;
  transition: background 0.1s;
}
.tp-item:hover { background: #eff6ff; color: #2563eb; }
.tp-item.active { background: #2563eb; color: #fff; }

/* GRID HELPERS */
.g { display: grid; gap: 6px 8px; min-width: 0; }
.docs-grid { grid-template-columns: 1.15fr 1.15fr 145px 1.25fr; gap: 6px 10px; min-width: 0; }
.stay-grid { grid-template-columns: minmax(105px, 1.2fr) 58px minmax(105px, 1.2fr) 58px 45px; gap: 6px 8px; margin-bottom: 8px; min-width: 0; }
.price-grid-1 { grid-template-columns: minmax(80px, 1fr) minmax(80px, 1fr) minmax(95px, 1.15fr) auto; gap: 6px 8px; margin-bottom: 8px; align-items: end; min-width: 0; }
.price-grid-2 { grid-template-columns: minmax(80px, 1fr) minmax(80px, 1fr) minmax(95px, 1.15fr) auto; gap: 6px 8px; align-items: end; min-width: 0; }
.btn-wrapper { display: flex; align-items: flex-end; }
.price-btn-col { grid-column: 4; justify-self: end; }

/* SIDEBAR GUESTS */
.g-group { margin-bottom: 8px; }
.g-group-label {
  font-size: 12px;
  font-weight: 600;
  color: #000000d9;
  letter-spacing: 0.6px;
  text-transform: uppercase;
  margin-bottom: 4px;
}
.g-item {
  display: flex;
  align-items: center;
  gap: 6px;
  padding: 5px 8px;
  border-radius: 6px;
  cursor: pointer;
  border: 1.5px solid transparent;
  margin-bottom: 2px;
  transition: background 0.12s;
}
.g-item:hover { background: #f0f4ff; }
.g-item.active { background: #eff6ff; border-color: #93c5fd; }
.g-name { font-size: 12px; font-weight: 400; color: #000000d9; flex: 1; }
.icon-rep { color: #f59e0b; display: flex; align-items: center; flex-shrink: 0; }
.icon-sub { color: #cbd5e1; display: flex; align-items: center; flex-shrink: 0; }
.icon-clickable { cursor: pointer; }
.icon-clickable:hover { color: #f59e0b; }

.btn-add {
  width: 100%;
  border: 1px dashed #93c5fd;
  background: #f8fafc;
  border-radius: 6px;
  color: #0284c7;
  font-size: 12px;
  font-weight: 600;
  padding: 5px 8px;
  cursor: pointer;
  margin-top: 4px;
  transition: all 0.15s ease;
}
.btn-add:hover {
  background: #eff6ff;
  border-color: #38bdf8;
  color: #0369a1;
}
.btn-add:disabled,
.btn-add:disabled:hover {
  opacity: 0.5;
  cursor: not-allowed;
  background: #f8fafc;
  border-color: #93c5fd;
  color: #0284c7;
}

/* AVATAR */
.avatar-block { display: flex; gap: 10px; align-items: flex-start; }
.avatar-col { display: flex; flex-direction: column; align-items: center; }
.id-avatar {
  width: 72px; height: 72px;
  border-radius: 8px;
  background: #f1f5f9;
  border: 1px solid #cbd5e1;
  display: flex; align-items: center; justify-content: center;
  flex-shrink: 0;
}
.id-avatar svg { color: #94a3b8; }
.avatar-btns { display: flex; gap: 4px; margin-top: 4px; }
.btn-xs {
  font-size: 12px;
  font-weight: 600;
  border: 1px solid #cbd5e1;
  background: #fff;
  border-radius: 5px;
  padding: 3px 8px;
  cursor: pointer;
  color: #334155;
  display: flex; align-items: center; gap: 4px;
  transition: background 0.12s;
}
.btn-xs:hover:not(:disabled) { background: #f1f5f9; }

/* BUTTON ACTION (SECONDARY THEME PILL & CLICKABLE) */
.btn-act {
  height: 32px;
  background: #f0f9ff !important;
  color: #0284c7 !important;
  border: 1px solid #bae6fd !important;
  border-radius: 6px;
  font-size: 12px;
  font-weight: 600;
  padding: 0 10px;
  cursor: pointer !important;
  display: flex;
  align-items: center;
  gap: 5px;
  white-space: nowrap;
  flex-shrink: 0;
  opacity: 1 !important;
  transition: all 0.15s ease;
}
.btn-act:hover {
  background: #e0f2fe !important;
  border-color: #7dd3fc !important;
  color: #0369a1 !important;
}

/* CHECKBOX & STAY ROW */
.stay-row-2 { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
.occupant-box { display: flex; gap: 8px; align-items: center; }
.checkbox-row { display: flex; gap: 12px; align-items: center; padding-top: 8px; }
.cb {
  display: flex; align-items: center; gap: 6px;
  font-size: 12px; font-weight: 400; color: #000000d9; cursor: pointer;
}
.cb input { accent-color: #2563eb; width: 15px; height: 15px; }

.f :deep(.time-input-field),
.f :deep(.tp-head),
.f :deep(.tp-item),
.f :deep(.clock-icon) {
  font-size: 12px !important;
  font-family: 'Roboto', system-ui, sans-serif;
}
.f :deep(.time-input-field) {
  height: 32px;
  color: #000000d9;
  font-weight: 400;
  border-radius: 8px;
}

@keyframes modalIn {
  0% { opacity: 0; transform: scale(0.98); }
  100% { opacity: 1; transform: scale(1); }
}

/* SECTION 1 & 2 EXTENSIONS */
.g-item.g-out { opacity: 0.7; background: #fff1f2; }
/* Dòng 302: đang sửa thì không chọn được khách khác */
.g-item.g-locked { cursor: not-allowed; opacity: 0.55; }
.g-item.g-locked:hover { background: transparent; }
.out-badge { margin-left: 4px; font-size: 11px; font-weight: 700; color: #be123c; }
.draft-badge {
  margin-left: 6px;
  padding: 1px 5px;
  font-size: 12px;
  font-weight: 600;
  color: #b45309;
  background: #fef3c7;
  border: 1px solid #fde68a;
  border-radius: 4px;
  display: inline-block;
}

.suggestion-container {
  position: relative;
}

.suggestion-dropdown {
  position: absolute;
  top: calc(100% + 2px);
  left: 0;
  width: 440px;
  max-width: 90vw;
  max-height: 220px;
  overflow-y: auto;
  background: #ffffff;
  border: 1px solid #94a3b8;
  border-radius: 6px;
  box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.25), 0 8px 10px -6px rgba(0, 0, 0, 0.25);
  z-index: 9999;
}

.suggestion-item {
  padding: 6px 10px;
  font-size: 12px;
  font-weight: 400;
  color: #000000d9;
  border-bottom: 1px solid #f1f5f9;
  cursor: pointer;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  transition: background 0.12s, color 0.12s;
}

.suggestion-item:last-child {
  border-bottom: none;
}

.suggestion-item:hover {
  background-color: #38bdf8;
  color: #ffffff;
}
.suggestion-item.highlighted {
  background-color: #38bdf8;
  color: #ffffff;
}

.suggestion-item:hover :deep(span) {
  color: #fef08a !important;
}

.special-requests-tags {
  display: flex;
  align-items: center;
  gap: 6px;
  flex-wrap: wrap;
  margin-top: -2px;
  margin-bottom: 9px;
  padding: 1px 0;
}

.sr-label {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  font-size: 12px;
  font-weight: 600;
  color: #64748b;
  margin-right: 2px;
}

.sr-badge {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 3px 9px;
  font-size: 12px;
  font-weight: 500;
  color: #0369a1;
  background: #f0f9ff;
  border: 1px solid #bae6fd;
  border-radius: 9999px;
  white-space: nowrap;
  cursor: pointer;
  transition: all 0.15s ease;
}

.sr-badge:hover {
  background: #e0f2fe;
  border-color: #7dd3fc;
  color: #0284c7;
}

.sr-dot {
  width: 5px;
  height: 5px;
  border-radius: 50%;
  background-color: #0284c7;
  display: inline-block;
  flex-shrink: 0;
}

.sr-text {
  line-height: 1.2;
}

.sr-remove-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 14px;
  height: 14px;
  margin-left: 2px;
  border-radius: 50%;
  font-size: 12px;
  line-height: 1;
  color: #0284c7;
  background: transparent;
  border: none;
  cursor: pointer;
  padding: 0;
  transition: all 0.12s;
}

.sr-remove-btn:hover {
  background: #0284c7;
  color: #ffffff;
}

.draft-alert-banner {
  display: flex;
  align-items: center;
  gap: 8px;
  background: #fef3c7;
  border: 1px solid #fde68a;
  color: #92400e;
  font-size: 12px;
  font-weight: 400;
  padding: 8px 14px;
  border-radius: 6px;
  margin-bottom: 12px;
}

/* ROOM INFO DATE PICKER TRANSPARENCY OVERRIDES (CHỐNG NỬA VÀNG NỬA TRẮNG) */
.room-info-date-picker input,
.room-info-date-picker input:disabled,
.main-grid.readonly-mode .room-info-date-picker input,
.main-grid.readonly-mode .room-info-date-picker input:disabled {
  background: transparent !important;
  background-color: transparent !important;
  border: none !important;
  box-shadow: none !important;
}

/* Responsive compact adjustments for laptops (h <= 860px) */
@media (max-height: 860px) {
  .card-header {
    padding: 6px 14px;
  }
  .card-body {
    padding: 8px 12px 10px;
  }
  .cell-guests, .cell-personal, .cell-docs, .cell-stay, .cell-price {
    padding: 6px 10px !important;
  }
  .f input, .f select {
    height: 28px !important;
    padding: 2px 6px !important;
    font-size: 12px !important;
  }
  .f .room-info-date-picker {
    height: 28px !important;
  }
  .clearable-control > input,
  .clearable-control > select { padding-right: 20px !important; }
  .clearable-control.select-control > select { padding-right: 28px !important; }
  .sec-label {
    padding-bottom: 3px !important;
    margin-bottom: 6px !important;
    font-size: 12px !important;
  }
  .id-avatar {
    width: 60px !important;
    height: 60px !important;
  }
  .btn-act {
    height: 28px !important;
    padding: 0 8px !important;
  }
  .stay-grid {
    grid-template-columns: minmax(95px, 1.2fr) 54px minmax(95px, 1.2fr) 54px 42px !important;
    margin-bottom: 4px !important;
  }
  .price-grid-1, .price-grid-2 {
    grid-template-columns: minmax(75px, 1fr) minmax(75px, 1fr) minmax(85px, 1.15fr) auto !important;
    margin-bottom: 4px !important;
  }
  .draft-alert-banner {
    padding: 4px 8px;
    font-size: 12px;
    margin-bottom: 6px;
  }
}

@media (max-width: 1120px) {
  .main-grid {
    grid-template-columns: 190px 1fr 1.25fr;
  }
  .stay-grid {
    grid-template-columns: minmax(95px, 1.2fr) 54px minmax(95px, 1.2fr) 54px 42px !important;
    gap: 4px 6px !important;
  }
  .price-grid-1, .price-grid-2 {
    grid-template-columns: minmax(70px, 1fr) minmax(70px, 1fr) minmax(80px, 1.1fr) auto !important;
    gap: 4px 6px !important;
  }
}
</style>
