/**
 * Task 571 (note 03/12): ô chọn có gõ tìm kiếm (quốc tịch, phường/xã, mục đích lưu trú, cửa khẩu).
 * Tìm không phân biệt hoa thường và dấu tiếng Việt, khớp theo mã hoặc tên.
 */
export function normalizeSearchText(value) {
  return String(value ?? '')
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .replace(/đ/g, 'd')
    .replace(/Đ/g, 'D')
    .toLowerCase()
    .trim()
}

export function filterSearchOptions(options, query, limit = 200) {
  const list = Array.isArray(options) ? options : []
  const q = normalizeSearchText(query)
  if (!q) return list.slice(0, limit)
  const raw = String(query ?? '').toLowerCase().trim()
  // Thứ hạng: khớp đúng dấu trước khớp không dấu; trong mỗi nhóm, khớp đầu chuỗi trước khớp giữa chuỗi.
  const rank = (option) => {
    const label = normalizeSearchText(option.label)
    // matchValue: false -> value là id nội bộ (số), không dùng để tìm (tránh gõ "1" ra công ty có id 1).
    const useValue = option.matchValue !== false
    const value = useValue ? normalizeSearchText(option.value) : ''
    if (!(label.includes(q) || (useValue && value.includes(q)))) return -1
    const exact = String(option.label ?? '').toLowerCase().includes(raw) || (useValue && String(option.value ?? '').toLowerCase().includes(raw))
    const starts = label.startsWith(q) || (useValue && value.startsWith(q))
    return (exact ? 0 : 2) + (starts ? 0 : 1)
  }
  return list
    .map((option, index) => ({ option, index, r: rank(option) }))
    .filter(item => item.r >= 0)
    .sort((a, b) => a.r - b.r || a.index - b.index)
    .map(item => item.option)
    .slice(0, limit)
}

/** Nhãn hiển thị của giá trị đang chọn; giá trị cũ không còn trong danh mục thì hiện chính giá trị đó. */
export function searchOptionLabel(options, value) {
  if (value === null || value === undefined || value === '') return ''
  const found = (options || []).find(option => String(option.value) === String(value))
  return found ? found.label : String(value)
}
