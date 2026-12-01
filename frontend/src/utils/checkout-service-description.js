// Mô tả dịch vụ hiển thị trên màn Hóa đơn (CheckoutPage).
// Dòng 543 (note 30/11): dịch vụ bổ sung đã post phải hiện đúng mô tả của bill
// ("Extrabed/Thêm Giường 306"), không hiện chữ mặc định "Phòng 306". Chưa post thì "tên dịch vụ + số phòng".
const stripTrailingQuantitySuffix = value => String(value || '').replace(/\s+\(\d+\)$/u, '').trim()

export function checkoutServiceDescription({ service = {}, linkedBill = null, roomNo = '' }) {
  const s = service || {}
  const room = String(roomNo || s.room_number || '').trim()
  const code = s.service_code || s.hotel_service?.code || (s.service_name === 'Tiền phòng' ? 'RM' : 'DV')
  const isHousekeeping = Boolean(s.housekeeping_service_bill_id || s.housekeepingServiceBillId)
  const isRoomCharge = code === 'RM' || s.service_name === 'Tiền phòng'
  const catalogName = linkedBill?.hotel_service?.name || linkedBill?.hotelService?.name
  const serviceName = s.hotel_service?.name || s.hotelService?.name || s.service_name || s.name || ''
  const nameWithRoom = [serviceName, room].filter(Boolean).join(' ')

  let desc
  if (isHousekeeping) {
    desc = catalogName || linkedBill?.DescriptionServive || s.service_name || s.name || nameWithRoom
  } else {
    desc = linkedBill?.DescriptionServive || s.note || s.description || nameWithRoom || (room ? `Phòng ${room}` : '')
  }
  desc = stripTrailingQuantitySuffix(desc).replace(/^Post bill\s+/i, '')

  if (isRoomCharge) {
    const normalized = desc.trim()
    if (!normalized || /^Tiền phòng$/i.test(normalized) || /^Dịch vụ phòng nghỉ$/i.test(normalized)) {
      desc = `Dịch vụ phòng nghỉ ${room}`.trim()
    }
  }
  return desc
}
