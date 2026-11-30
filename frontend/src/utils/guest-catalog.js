/**
 * Danh mục dùng chung cho các màn thông tin khách (dòng 301, 302):
 * - Room map → Thông tin phòng (BookingDetailModal)
 * - Thông tin khách trong phòng (GuestInfoModal) và thẻ chi tiết khách (GuestDetailModal)
 */

/** Quốc tịch hiển thị "mã quốc tịch - nationality_name", vd "VNM - Vietnam ( Việt Nam )". */
export function nationalityLabel(item) {
  if (!item) return ''
  const code = item.nationality_id || item.asm_code || ''
  const name = item.nationality_name || item.asm_name || ''
  if (code && name) return `${code} - ${name}`
  return name || code
}

function isAdultTitle(t) {
  return t?.is_adult === true || Number(t?.is_adult) === 1
}

function isInfantTitle(t) {
  return t?.is_infant === true || Number(t?.is_infant) === 1
}

/**
 * Danh xưng theo bảng guest_titles: người lớn lấy is_adult=1, trẻ em / em bé lấy is_adult=0.
 * Giá trị đang lưu mà không có trong danh mục vẫn được giữ lại cuối danh sách.
 */
export function guestTitleOptions(titles, isAdult, current = '') {
  const list = (titles || []).filter(t => (isAdult ? isAdultTitle(t) : !isAdultTitle(t))).map(t => t.name)
  if (current && !list.includes(current)) list.push(current)
  return list
}

/** Danh xưng mặc định khi thêm khách mới: adult | child | baby. */
export function defaultGuestTitle(titles, kind) {
  const list = titles || []
  if (kind === 'adult') return list.find(isAdultTitle)?.name || 'Mr.'
  if (kind === 'baby') return list.find(isInfantTitle)?.name || list.find(t => !isAdultTitle(t))?.name || ''
  return list.find(t => !isAdultTitle(t) && !isInfantTitle(t))?.name || list.find(t => !isAdultTitle(t))?.name || ''
}

/** Giá trị lưu của loại giấy tờ, thống nhất với màn Thông tin khách. */
export function idTypeValue(it) {
  if (!it) return ''
  const upper = String(it.code || '').toUpperCase()
  if (upper === 'PASSPORT') return 'Hộ chiếu'
  if (upper === 'OTHER') return 'Khác'
  return it.code || it.name
}

/** Loại giấy tờ lấy từ bảng id_types; giá trị cũ đã lưu không khớp danh mục vẫn hiện để không mất dữ liệu. */
export function idTypeOptions(idTypes, current = '') {
  const options = (idTypes || []).map(it => ({ value: idTypeValue(it), label: it.name }))
  if (current && !options.some(o => o.value === current || o.label === current)) {
    options.push({ value: current, label: current })
  }
  return options
}

/** Di chuyển dòng đang chọn trong danh sách gợi ý bằng phím mũi tên. */
export function moveHighlight(current, delta, length) {
  if (!length) return -1
  const next = current + delta
  if (next < 0) return 0
  if (next >= length) return length - 1
  return next
}
