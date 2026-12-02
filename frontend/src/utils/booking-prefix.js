// Dòng 561 (note 01/12): nhãn mã đăng ký tự động theo tiền tố trong Cấu hình khách sạn.
// Chỉ dùng mặc định "GAL" khi chưa có cấu hình khách sạn (giống backend HotelSetting::bookingCodePrefix);
// đã có cấu hình mà xóa tiền tố thì không hiện tiền tố.
export function bookingCodePlaceholder(hotelSettings) {
  const loaded = hotelSettings && Object.prototype.hasOwnProperty.call(hotelSettings, 'prefix_booking_id')
  const prefix = loaded ? String(hotelSettings.prefix_booking_id ?? '').trim().toUpperCase() : 'GAL'
  return `${prefix ? prefix + ' ' : ''}(Tự động)`
}
