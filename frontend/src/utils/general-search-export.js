/** Giá trị một ô khi Xuất excel ở Tìm kiếm chung: giống chữ đang hiện trên bảng. */
const DATE_KEYS = new Set(['arrival_date', 'departure_date', 'booking_date', 'dob', 'visa_expiry_date', 'entry_date'])

export function exportCellValue(row, key, { date, statusText }) {
  if (key === 'actual_room_class') return row.room_class?.code || ''
  if (key === 'original_room_class') return row.original_room_class?.code || ''
  if (key === 'company') return row.company || 'KHÁCH LẺ'
  const value = row[key]
  if (value === undefined || value === null || value === '') return ''
  if (key === 'room_status' || key === 'operation_status') return statusText(value)
  if (DATE_KEYS.has(key)) return date(value)
  return value
}
