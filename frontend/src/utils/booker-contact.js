/**
 * Task 580 (07/12): người đặt phòng (bảng bookers) <-> thông tin người liên hệ của booking (bookings.contact_*).
 */
export function emptyBookerForm() {
  return { name: '', email: '', phone: '', address: '', notes: '' }
}

/** Dữ liệu gửi lên POST /bookers: bỏ khoảng trắng thừa, ô trống gửi null. */
export function bookerPayload(form) {
  const clean = (value) => {
    const text = String(value ?? '').trim()
    return text === '' ? null : text
  }
  return {
    name: String(form?.name ?? '').trim(),
    email: clean(form?.email),
    phone: clean(form?.phone),
    address: clean(form?.address),
    notes: clean(form?.notes),
  }
}

/** Chọn người đặt phòng -> điền tên / email / số điện thoại liên hệ của booking. */
export function applyBookerToContact(form, booker) {
  if (!form || !booker) return form
  form.bookerId = booker.id
  form.contactName = booker.name || ''
  form.contactEmail = booker.email || ''
  form.contactPhone = booker.phone || ''
  return form
}

/** Thêm người đặt vừa tạo vào danh sách chọn (không trùng id). */
export function upsertBooker(list, booker) {
  const items = Array.isArray(list) ? list : []
  if (!booker || booker.id == null) return items
  const others = items.filter(b => b.id !== booker.id)
  return [...others, booker]
}

/** Task 580 (9/12): mở lại hộp với người đặt đang chọn -> đổ thông tin của họ vào form để sửa. */
export function bookerToForm(booker) {
  return {
    name: booker?.name ?? '',
    email: booker?.email ?? '',
    phone: booker?.phone ?? '',
    address: booker?.address ?? '',
    notes: booker?.notes ?? '',
  }
}
