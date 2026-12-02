// Dòng 476/479: lọc nhanh trên đầu cột và ẩn hiện / sắp xếp cột cho bảng Dịch vụ và Thanh toán (màn Hóa đơn).

/** Giá trị hiển thị của ô dùng để lọc (chuỗi). */
export function columnFilterValue(row, column) {
  const raw = typeof column.value === 'function' ? column.value(row) : row?.[column.key]
  return raw === null || raw === undefined ? '' : String(raw).trim()
}

/** Danh sách giá trị khác nhau của một cột (để chọn lọc), sắp theo thứ tự tự nhiên. */
export function columnFilterOptions(rows, column) {
  const values = new Set((rows || []).map(row => columnFilterValue(row, column)))
  return [...values].sort((a, b) => a.localeCompare(b, 'vi', { numeric: true }))
}

/**
 * filters = { [key]: string[] (cột chọn giá trị) | string (cột tìm kiếm) }.
 * Mảng rỗng / chuỗi rỗng = không lọc cột đó. Tìm kiếm không phân biệt hoa thường, bỏ dấu cách thừa.
 */
export function applyColumnFilters(rows, columns, filters) {
  const active = (columns || []).filter(column => {
    const value = filters?.[column.key]
    return Array.isArray(value) ? value.length > 0 : String(value ?? '').trim() !== ''
  })
  if (active.length === 0) return rows || []
  return (rows || []).filter(row => active.every(column => {
    const value = filters[column.key]
    const cell = columnFilterValue(row, column)
    if (Array.isArray(value)) return value.includes(cell)
    return cell.toLowerCase().includes(String(value).trim().toLowerCase())
  }))
}

export function hasActiveColumnFilter(filters) {
  return Object.values(filters || {}).some(value => (Array.isArray(value) ? value.length > 0 : String(value ?? '').trim() !== ''))
}

/**
 * Cấu hình cột lưu trên máy người dùng: [{ key, visible }] theo thứ tự.
 * Cột mới (chưa có trong cấu hình đã lưu) thêm vào cuối, hiện; cột không còn tồn tại bị bỏ.
 */
export function mergeColumnLayout(defaults, saved) {
  const known = new Map((defaults || []).map(column => [column.key, column]))
  const result = []
  ;(Array.isArray(saved) ? saved : []).forEach(item => {
    if (item && known.has(item.key) && !result.some(column => column.key === item.key)) {
      result.push({ key: item.key, visible: item.visible !== false })
    }
  })
  ;(defaults || []).forEach(column => {
    if (!result.some(item => item.key === column.key)) result.push({ key: column.key, visible: true })
  })
  return result
}

export function moveColumn(layout, key, offset) {
  const list = [...layout]
  const index = list.findIndex(item => item.key === key)
  const target = index + offset
  if (index < 0 || target < 0 || target >= list.length) return list
  ;[list[index], list[target]] = [list[target], list[index]]
  return list
}
