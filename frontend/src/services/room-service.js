import http from './http'

const ROOM_TYPES = {
  'DLXD': 'DLXD',
  'DLXTB': 'DLXTB',
  'DLXT': 'DLXT',
  'SUPT': 'SUPT',
  'SUPTR': 'SUPTR',
  'SUPD': 'SUPD',
  'FAM': 'FAM',
  'JST': 'JST',
  'DLXOB': 'DLXOB',
  'DLXOD': 'DLXOD',
}

// Mã tình trạng phòng (room_status_code) khớp với bảng room_statuses trong DB
const ROOM_STATUSES = {
  AVAILABLE:        'available',
  OCCUPIED:         'occupied',
  DIRTY:            'dirty',
  MAINTENANCE:      'maintenance',
  RESERVED:         'reserved',
  CHECKOUT:         'checkout',
}

// Các mã tình trạng chuẩn (dùng cho context menu và API updateStatus)
const ROOM_STATUS_CODES = {
  VACANT_READY:    'vacant_ready',
  VACANT_DIRTY:    'vacant_dirty',
  VACANT_CLEAN:    'vacant_clean',
  OOO:             'ooo',
  OOS:             'oos',
  TURNDOWN:        'turndown',
  HOUSEKEEPING:    'housekeeping',
  DND:             'dnd',
  VACANT_PRIORITY: 'vacant_priority',
  OCCUPIED_READY:  'occupied_ready',
  OCCUPIED_DIRTY:  'occupied_dirty',
  OCCUPIED_CLEAN:  'occupied_clean',
  OCCUPIED_OOO:    'occupied_ooo',
}

// Mapping room_status_code -> icon name cho frontend
const ROOM_STATUS_ICON_MAP = {
  'vacant_ready':    null,
  'vacant_dirty':    'dirty',
  'vacant_clean':    'clean',
  'ooo':             'ooo',
  'oos':             'oos',
  'turndown':        'checkout',
  'housekeeping':    'housekeeping-service',
  'dnd':             'dnd',
  'vacant_priority': 'priority',
  'occupied_ready':  null,
  'occupied_dirty':  'dirty',
  'occupied_clean':  null,
  'occupied_ooo':    'ooo',
}

export const roomService = {
  /**
   * Lấy danh sách tất cả phòng (room map)
   */
  async getRooms(params = {}) {
    const response = await http.get('/rooms', { params })
    return response.data
  },

  /**
   * Lấy chi tiết phòng
   */
  async getRoomDetail(roomId) {
    const response = await http.get(`/rooms/${roomId}`)
    return response.data
  },

  /**
   * Cập nhật trạng thái phòng
   */
  async updateRoomStatus(roomId, roomStatusCode, currentModule = 'frontdesk') {
    const response = await http.put(`/rooms/${roomId}/status`, {
      room_status_code: roomStatusCode,
      current_module: currentModule,
    })
    return response.data
  },

  async bulkUpdateRoomStatus(roomIds, roomStatusCode, currentModule = 'frontdesk') {
    const response = await http.post('/rooms/bulk-status', {
      room_ids: roomIds,
      room_status_code: roomStatusCode,
      current_module: currentModule,
    })
    return response.data
  },

  /**
   * Cập nhật các cờ buồng phòng độc lập, không thay đổi room_status_code.
   */
  async updateRoomHousekeepingFlags(roomId, housekeepingFlags, currentModule = 'frontdesk') {
    const response = await http.put(`/rooms/${roomId}/housekeeping-flags`, {
      housekeeping_flags: housekeepingFlags,
      current_module: currentModule,
    })
    return response.data
  },

  async bulkUpdateRoomHousekeepingFlags(roomIds, housekeepingFlags, currentModule = 'frontdesk') {
    const response = await http.post('/rooms/bulk-housekeeping-flags', {
      room_ids: roomIds,
      housekeeping_flags: housekeepingFlags,
      current_module: currentModule,
    })
    return response.data
  },

  async getRoomStatusPermission(currentModule = 'frontdesk') {
    const response = await http.get('/rooms/permissions', { params: { current_module: currentModule } })
    return response.data
  },

  /**
   * Lấy thống kê phòng
   */
  async getRoomStats(date = null) {
    const params = { _ts: Date.now() }
    if (date) params.date = date
    const response = await http.get('/rooms/stats', { params })
    return response.data
  },

  /**
   * Tạo khóa phòng mới (OOO/OOS)
   */
  async createRoomLock(data) {
    const response = await http.post('/room-locks', data)
    return response.data
  },

  /**
   * Tạo khóa phòng hàng loạt (OOO/OOS)
   */
  async bulkLockRooms(data) {
    const response = await http.post('/room-locks/bulk-lock', data)
    return response.data
  },

  /**
   * Mở khóa phòng
   */
  async deleteRoomLock(lockId) {
    const response = await http.delete(`/room-locks/${lockId}`)
    return response.data
  }
}

export { ROOM_TYPES, ROOM_STATUSES, ROOM_STATUS_CODES, ROOM_STATUS_ICON_MAP }
