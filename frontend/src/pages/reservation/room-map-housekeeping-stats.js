// Bảng "Buồng phòng" của Thống kê room map: Occ/Vac theo việc phòng có khách ở hay không,
// Chỉ đếm mã sẵn sàng, sạch hoặc dơ theo ba dòng Buồng phòng của sp_195.
const READY_CODES = ['vacant_ready', 'occupied_ready']
const DIRTY_CODES = ['vacant_dirty', 'occupied_dirty']
const CLEAN_CODES = ['vacant_clean', 'occupied_clean']
const LOCKED_CODES = ['ooo', 'oos', 'occupied_ooo']

export const isLockedRoom = room => LOCKED_CODES.includes(room.room_status_code)
  || ['OOO', 'OOS'].includes(room.lock_type)

export const isInHouseRoom = room => ['occupied', 'checkout'].includes(room.booking_status)

export function housekeepingState(room) {
  if (READY_CODES.includes(room.room_status_code)) return 'ready'
  if (CLEAN_CODES.includes(room.room_status_code)) return 'clean'
  if (DIRTY_CODES.includes(room.room_status_code)) return 'dirty'
  return null
}

export function housekeepingStatistics(rooms = []) {
  const counts = {
    occupiedReady: 0,
    vacantReady: 0,
    occupiedClean: 0,
    vacantClean: 0,
    occupiedDirty: 0,
    vacantDirty: 0,
  }
  for (const room of rooms) {
    if (isLockedRoom(room)) continue
    const state = housekeepingState(room)
    if (!state) continue
    const side = isInHouseRoom(room) ? 'occupied' : 'vacant'
    counts[`${side}${state[0].toUpperCase()}${state.slice(1)}`] += 1
  }
  return counts
}
