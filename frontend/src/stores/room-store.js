import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import { roomService, ROOM_STATUSES, ROOM_STATUS_ICON_MAP } from '@/services/room-service'
import { applyHousekeepingFlags } from '@/utils/room-housekeeping-flags'

export const useRoomStore = defineStore('room', () => {
  // State
  const rooms = ref([])
  const selectedRoom = ref(null)
  const loading = ref(false)
  const error = ref(null)
  const stats = ref(null)
  // Chỉ response danh sách phòng mới nhất được phép cập nhật store khi đổi ngày liên tục.
  let roomsRequestSequence = 0
  // Ngày của bộ thống kê đang giữ, để màn hình không hiển thị số của ngày khác trong lúc chờ tải.
  const statsDate = ref(null)
  // Chỉ response thống kê mới nhất được phép cập nhật store, tránh request realtime cũ ghi đè.
  let statsRequestSequence = 0
  const filters = ref({
    floor: null,
    status: null,
    roomType: null,
    registrationStatus: null,
    guestName: '',
    bookingCode: '',
    search: '',
  })

  // Getters
  const floors = computed(() => {
    const floorSet = new Set(rooms.value.map(r => r.floor))
    return [...floorSet].sort((a, b) => String(a).localeCompare(String(b), 'vi', { numeric: true, sensitivity: 'base' }))
  })

  const filteredRooms = computed(() => {
    let result = rooms.value.filter(r => !r.is_internal && !String(r.room_number || '').startsWith('0') && (r.room_class?.is_active !== false))

    if (filters.value.floor) {
      result = result.filter(r => r.floor === filters.value.floor)
    }
    if (filters.value.status) {
      if (filters.value.status === 'arrival') {
        result = result.filter(r => Boolean(r.has_arrival_today))
      } else if (filters.value.status === 'departure') {
        result = result.filter(r => Boolean(r.has_departure_today))
      } else if (filters.value.status === 'inhouse') {
        result = result.filter(r => r.booking_status === 'occupied')
      } else if (filters.value.status === 'OOO') {
        result = result.filter(r => r.room_status_code === 'ooo' || r.room_status_code === 'occupied_ooo' || (r.lock_type === 'OOO' && r.room_status_code !== 'housekeeping'))
      } else if (filters.value.status === 'OOS') {
        result = result.filter(r => r.room_status_code === 'oos' || (r.lock_type === 'OOS' && r.room_status_code !== 'housekeeping'))
      } else if (filters.value.status === 'occupied') {
        result = result.filter(r => r.booking_status === 'occupied' || r.booking_status === 'checkout')
      } else if (filters.value.status === 'reserved') {
        result = result.filter(r => r.booking_status === 'reserved')
      } else if (filters.value.status === 'checkout') {
        result = result.filter(r => r.booking_status === 'checkout')
      } else if (filters.value.status === 'available') {
        result = result.filter(r => r.status === ROOM_STATUSES.AVAILABLE && !r.booking_status)
      } else {
        result = result.filter(r => r.status === filters.value.status)
      }
    }
    if (filters.value.roomType) {
      result = result.filter(r => r.room_type === filters.value.roomType)
    }
    if (filters.value.registrationStatus) {
      result = result.filter(r => String(r.registration_status || r.registration_status_code || '').toLowerCase() === String(filters.value.registrationStatus).toLowerCase())
    }
    if (filters.value.guestName) {
      const guestSearch = String(filters.value.guestName).toLowerCase()
      result = result.filter(r => String(r.guest_name || r.booking_name || r.primary_guest_name || r.guest_details?.join(' ') || '').toLowerCase().includes(guestSearch))
    }
    if (filters.value.bookingCode) {
      const bookingSearch = String(filters.value.bookingCode).toLowerCase()
      result = result.filter(r => String(r.booking_code || r.bookingCode || '').toLowerCase().includes(bookingSearch))
    }
    if (filters.value.search) {
      const search = filters.value.search.toLowerCase()
      result = result.filter(r =>
        String(r.room_number || '').toLowerCase().includes(search) ||
        (r.room_type || r.room_class?.code || '').toLowerCase().includes(search)
      )
    }

    return result
  })

  const roomsByFloor = computed(() => {
    const grouped = {}
    for (const room of filteredRooms.value) {
      if (!grouped[room.floor]) {
        grouped[room.floor] = []
      }
      grouped[room.floor].push(room)
    }
    // Sort rooms within each floor by room number
    for (const floor in grouped) {
      grouped[floor].sort((a, b) => parseInt(a.room_number) - parseInt(b.room_number))
    }
    return grouped
  })

  const roomStats = computed(() => {
    if (stats.value) return stats.value
    // Calculate from local data
    const total = rooms.value.length
    const occupied = rooms.value.filter(r => r.booking_status === 'occupied' || r.booking_status === 'checkout').length
    const reserved = rooms.value.filter(r => r.booking_status === 'reserved').length
    const checkout = rooms.value.filter(r => r.booking_status === 'checkout').length
    const maintenance = rooms.value.filter(r => r.room_status_code === 'ooo' || r.room_status_code === 'oos' || r.room_status_code === 'occupied_ooo' || (!!r.lock_type && r.room_status_code !== 'housekeeping')).length
    const dirty = rooms.value.filter(r => r.status === ROOM_STATUSES.DIRTY).length
    const available = rooms.value.filter(r => r.status === ROOM_STATUSES.AVAILABLE && !r.booking_status).length

    return {
      total,
      available,
      occupied,
      dirty,
      maintenance,
      reserved,
      checkout
    }
  })

  const occupancyRate = computed(() => {
    if (stats.value?.occupancy_rate !== undefined) return Number(stats.value.occupancy_rate) || 0
    if (rooms.value.length === 0) return 0
    return Math.round((roomStats.value.occupied / rooms.value.length) * 10000) / 100
  })

  // Actions
  async function fetchRooms(params = {}) {
    const requestSequence = ++roomsRequestSequence
    const { silent, ...apiParams } = params
    if (!silent) {
      loading.value = true
    }
    error.value = null
    try {
      const response = await roomService.getRooms(apiParams)
      const newRooms = response.data

      if (requestSequence !== roomsRequestSequence) return newRooms

      if (silent && rooms.value.length > 0) {
        // Cập nhật in-place để Vue không rebuild toàn bộ DOM (tránh chớp nháy)
        const newRoomMap = new Map(newRooms.map(r => [r.id, r]))
        const existingIds = new Set(rooms.value.map(r => r.id))

        // Patch từng room đã có → Vue giữ nguyên DOM node, chỉ update props
        rooms.value.forEach(room => {
          const newData = newRoomMap.get(room.id)
          if (newData) Object.assign(room, newData)
        })

        // Thêm phòng mới (nếu có)
        newRooms.forEach(r => {
          if (!existingIds.has(r.id)) rooms.value.push(r)
        })

        // Xóa phòng không còn tồn tại (iterate ngược để splice an toàn)
        for (let i = rooms.value.length - 1; i >= 0; i--) {
          if (!newRoomMap.has(rooms.value[i].id)) rooms.value.splice(i, 1)
        }
      } else {
        rooms.value = newRooms
      }
    } catch (err) {
      if (requestSequence === roomsRequestSequence) {
        error.value = 'Không thể tải danh sách phòng. Vui lòng thử lại.'
        console.error('fetchRooms error:', err)
      }
    } finally {
      if (requestSequence === roomsRequestSequence) {
        loading.value = false
      }
    }
  }

  async function fetchRoomDetail(roomId) {
    loading.value = true
    error.value = null
    try {
      const response = await roomService.getRoomDetail(roomId)
      selectedRoom.value = response.data
    } catch (err) {
      error.value = 'Không thể tải thông tin phòng.'
      console.error('fetchRoomDetail error:', err)
    } finally {
      loading.value = false
    }
  }

  async function updateRoomStatus(roomId, roomStatusCode, currentModule = 'frontdesk') {
    error.value = null
    try {
      await roomService.updateRoomStatus(roomId, roomStatusCode, currentModule)
      // Cập nhật local state ngay lập tức để UI phản hồi nhanh
      const room = rooms.value.find(r => r.id === roomId)
      if (room) {
        room.room_status_code = roomStatusCode
        room.room_status_icon = ROOM_STATUS_ICON_MAP[roomStatusCode] ?? null
      }
      await fetchRooms({ silent: true })
      await fetchStats()
    } catch (err) {
      // Dòng 153: lỗi đổi trạng thái (vd 403 không thuộc Rule mở khóa) chỉ báo qua toast ở nơi gọi.
      // Không đặt error.value vì sơ đồ phòng dùng nó để thay cả lưới phòng bằng khung lỗi tải dữ liệu.
      console.error('updateRoomStatus error:', err)
      throw err
    }
  }

  async function updateRoomHousekeepingFlags(roomId, housekeepingFlags, currentModule = 'frontdesk') {
    error.value = null
    try {
      const response = await roomService.updateRoomHousekeepingFlags(roomId, housekeepingFlags, currentModule)
      // Task 363: chỉ cập nhật 3 cờ, không chép đè dữ liệu phòng (API không kèm thông tin khách)
      applyHousekeepingFlags(rooms.value.find(r => r.id === roomId), housekeepingFlags)
      await fetchRooms({ silent: true })
      await fetchStats()
      return response
    } catch (err) {
      error.value = 'Không thể cập nhật chỉ báo buồng phòng.'
      console.error('updateRoomHousekeepingFlags error:', err)
      throw err
    }
  }

  async function fetchStats(date = null) {
    const requestSequence = ++statsRequestSequence
    try {
      const response = await roomService.getRoomStats(date)
      if (requestSequence === statsRequestSequence) {
        stats.value = response.data
        statsDate.value = String(response.data?.date || date || '').slice(0, 10) || null
      }
      return response.data
    } catch (err) {
      if (requestSequence === statsRequestSequence) {
        stats.value = null
        statsDate.value = null
        error.value = 'Không thể tải thống kê phòng.'
      }
      console.error('fetchStats error:', err)
      return null
    }
  }

  function setFilter(key, value) {
    filters.value[key] = value
  }

  function resetFilters() {
    filters.value = {
      floor: null,
      status: null,
      roomType: null,
      registrationStatus: null,
      guestName: '',
      bookingCode: '',
      search: '',
    }
  }

  function selectRoom(room) {
    selectedRoom.value = room
  }

  function clearSelectedRoom() {
    selectedRoom.value = null
  }

  return {
    // State
    rooms,
    selectedRoom,
    loading,
    error,
    stats,
    statsDate,
    filters,
    // Getters
    floors,
    filteredRooms,
    roomsByFloor,
    roomStats,
    occupancyRate,
    // Actions
    fetchRooms,
    fetchRoomDetail,
    updateRoomStatus,
    updateRoomHousekeepingFlags,
    fetchStats,
    setFilter,
    resetFilters,
    selectRoom,
    clearSelectedRoom,
  }
})
