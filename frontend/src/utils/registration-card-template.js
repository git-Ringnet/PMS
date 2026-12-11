/**
 * Task 572 (note 11/12): "Phiếu đăng ký khách" in theo mẫu đã chọn ở Định nghĩa khách sạn › Mẫu in
 * (vị trí REGISTRATION_CARD). Hàm này ráp dữ liệu thật vào các biến registration.* và booking.* của mẫu.
 */
import { BOOKING_CONFIRMATION_SLOT, buildBookingConfirmationTemplateData, usesBookingConfirmationSlot } from './booking-confirmation-template.js'

export const REGISTRATION_CARD_SLOT = 'REGISTRATION_CARD'

/** Vị trí mẫu in ứng với loại phiếu đang xem; null = loại phiếu chỉ dùng mẫu có sẵn. */
export function printSlotCodeFor(type) {
  if (type === 'registration_card') return REGISTRATION_CARD_SLOT
  return usesBookingConfirmationSlot(type) ? BOOKING_CONFIRMATION_SLOT : null
}

// Mẫu thiết kế chèn dữ liệu thẳng vào HTML nên phải đổi ký tự đặc biệt trước.
const escapeHtml = (value) => String(value ?? '')
  .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;')

export function buildRegistrationCardTemplateData({ printData = {}, rooms = null, showPrice = true, now = new Date() } = {}) {
  const booking = printData.booking || {}
  const list = rooms?.length ? rooms : (printData.rooms || [])
  const first = list[0] || {}
  // Mẫu có một dòng thông tin phòng: nhiều phòng thì mỗi phòng một dòng trong cùng ô.
  const perRoom = (pick) => list.map(room => escapeHtml(pick(room))).join('<br>')
  const base = buildBookingConfirmationTemplateData({ printData, showPrice, now })

  return {
    ...base,
    registration: {
      confirmation_no: escapeHtml(booking.booking_code),
      company: escapeHtml(booking.company_name || 'Khách lẻ / FIT'),
      guest_name: escapeHtml(first.customer_name || booking.booking_name),
      phone: escapeHtml(first.phone || booking.booker_phone),
      email: escapeHtml(first.email || booking.booker_email),
      special_requests: escapeHtml(booking.special_requests),
      room_type: perRoom(room => room.room_class_name),
      room_no: perRoom(room => room.room_number || 'Chưa gán'),
      arrival_date: perRoom(room => room.arrival_date),
      departure_date: perRoom(room => room.departure_date),
    },
    booking: {
      ...base.booking,
      adults: perRoom(room => room.adults ?? 0),
      children: perRoom(room => room.children ?? 0),
    },
  }
}
