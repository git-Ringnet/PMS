// Dòng tiền phòng thật (RM / ROOM_CHARGE). ER là phụ thu tiền phòng: dòng riêng, không thay dòng tiền phòng của đêm.
export function isRoomChargeCode(code) {
  const value = String(code || '').trim().toUpperCase()
  return value === 'RM' || value === 'ROOM_CHARGE'
}

export function isRoomChargeRow(service) {
  return isRoomChargeCode(service?.service_code ?? service?.ServiceId)
}

/** Dòng tiền phòng đã lưu của một đêm (bỏ qua phụ thu ER). */
export function findStoredRoomCharge(services, dateStr, cleanDate = (value) => String(value || '').slice(0, 10)) {
  return (Array.isArray(services) ? services : []).find(service =>
    isRoomChargeRow(service) && cleanDate(service.service_date) === dateStr,
  )
}
