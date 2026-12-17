import http from './http'

// ==================== BOOKINGS (ĐĂNG KÝ PHÒNG) ====================

/**
 * Lấy danh sách booking
 * @param {Object} params - Filter: { search, status, registration_status_id, from_date, to_date, arrival_date }
 */
export const fetchBookings = (params = {}) => http.get('/bookings', { params })
export const fetchGeneralSearch = (params = {}) => http.get('/general-search', { params })
export const fetchGeneralSearchOptions = () => http.get('/general-search/options')
export const fetchGeneralSearchSuggestions = (q) => http.get('/general-search/suggestions', { params: { q } })
export const fetchBookingInitDropdowns = () => http.get('/bookings/init-dropdowns')

/**
 * Lấy chi tiết một booking
 * @param {number} id - ID booking
 */
export const fetchBooking = (id) => http.get(`/bookings/${id}`)
export const fetchBookingNotifications = (bookingId) => http.get(`/bookings/${bookingId}/notifications`)
export const fetchActiveBookingNotifications = (bookingId, date) => http.get(`/bookings/${bookingId}/notifications/active`, { params: date ? { date } : {} })
export const createBookingNotification = (bookingId, data) => http.post(`/bookings/${bookingId}/notifications`, data)
export const updateBookingNotification = (bookingId, notificationId, data) => http.put(`/bookings/${bookingId}/notifications/${notificationId}`, data)
export const deleteBookingNotification = (bookingId, notificationId) => http.delete(`/bookings/${bookingId}/notifications/${notificationId}`)

/**
 * Tạo booking mới
 * @param {Object} data - Thông tin booking
 */
export const createBooking = (data) => http.post('/bookings', data)
// Add-room tab contract: the backend inserts only new booking_rooms and never
// treats the payload as a replacement for the booking's existing rooms.
export const addBookingRooms = (bookingId, data) => http.post(`/bookings/${bookingId}/add-rooms`, data)

/**
 * Cập nhật booking
 * @param {number} id - ID booking
 * @param {Object} data - Dữ liệu cập nhật
 */
export const updateBooking = (id, data) => http.put(`/bookings/${id}`, data)
export const updateBookingNoPost = (bookingId, noPost) => http.patch(`/bookings/${bookingId}/no-post`, { no_post: noPost })
export const updateBookingRoomNoPost = (roomId, noPost) => http.patch(`/booking-rooms/${roomId}/no-post`, { no_post: noPost })

/**
 * Xóa booking
 * @param {number} id - ID booking
 * @param {Object} data - Lý do hủy { cancel_reason_id, note }
 */
export const deleteBooking = (id, data = {}) => http.delete(`/bookings/${id}`, { data })
export const copyBooking = (id, data) => http.post(`/bookings/${id}/copy`, data)
export const restoreBooking = (id, params = {}) => http.post(`/bookings/${id}/restore`, params)
export const fetchCancelledBookingRooms = (id) => http.get(`/bookings/${id}/cancelled-rooms`)
export const revertBookingNoshow = (id, params = {}) => http.post(`/bookings/${id}/revert-noshow`, params)

// ==================== BOOKING ROOMS (GIAO PHÒNG / CHECK-IN) ====================
export const autoAssignRooms = (bookingId) => http.post(`/bookings/${bookingId}/auto-assign`)
export const assignRoom = (bookingId, roomId, data) => http.post(`/bookings/${bookingId}/rooms/${roomId}/assign`, data)
export const unassignRoom = (bookingId, roomId) => http.patch(`/bookings/${bookingId}/rooms/${roomId}/unassign`)
export const checkInRoom = (bookingId, roomId, data = {}) => http.patch(`/bookings/${bookingId}/rooms/${roomId}/check-in`, data)

/**
 * Completes the confirmations returned by the check-in API without allowing a
 * pending confirmation to be treated as a successful check-in by callers.
 */
export const checkInRoomWithConfirmations = async (bookingId, roomId, {
  roomNumber = '',
  payload = {},
  confirm,
} = {}) => {
  let requestPayload = { ...payload }

  for (let attempt = 0; attempt < 3; attempt++) {
    const response = await checkInRoom(bookingId, roomId, requestPayload)
    const body = response?.data || {}
    if (!body.needs_confirmation) return response
    if (typeof confirm !== 'function') return response

    if (body.confirmation_type === 'day_use_room_charge') {
      const shouldPostRoomCharge = await confirm({
        title: 'Tiền phòng Day Use',
        message: body.message || `Các phòng sau đây đến và đi trong ngày: ${roomNumber}. Bạn có muốn thêm tiền phòng vào hóa đơn không?`,
        confirmText: 'Có',
        cancelText: 'Không',
      })
      requestPayload = { ...requestPayload, post_day_use_room_charge: shouldPostRoomCharge }
      continue
    }

    const roomStatusConfirmed = await confirm({
      title: 'Phòng đang chờ kiểm tra',
      message: body.message || `Phòng ${roomNumber} đang ở trạng thái chờ kiểm tra. Bạn có muốn tiếp tục nhận phòng không? Tình trạng phòng sẽ được giữ nguyên.`,
      confirmText: 'Tiếp tục nhận phòng',
      cancelText: 'Hủy',
    })
    if (!roomStatusConfirmed) return null
    requestPayload = { ...requestPayload, confirmed: true }
  }

  return null
}
export const undoCheckInRoom = (bookingId, roomId, data = {}) => http.post(`/bookings/${bookingId}/rooms/${roomId}/undo-checkin`, data)
export const upgradeRoom = (bookingId, roomId, data) => http.patch(`/bookings/${bookingId}/rooms/${roomId}/upgrade`, data)
export const cancelBookingRoom = (bookingId, roomId, data = {}) => http.delete(`/bookings/${bookingId}/rooms/${roomId}/cancel`, { data })
export const revertRoomNoshow = (bookingId, roomId, params = {}) => http.post(`/bookings/${bookingId}/rooms/${roomId}/revert-noshow`, params)
export const chargeRoomNoshow = (bookingId, roomId, data) => http.post(`/bookings/${bookingId}/rooms/${roomId}/charge-noshow`, data)
export const lockRoomMove = (bookingId, roomId, data = {}) => http.post(`/bookings/${bookingId}/rooms/${roomId}/lock-move`, data)
export const unlockRoomMove = (bookingId, roomId) => http.delete(`/bookings/${bookingId}/rooms/${roomId}/lock-move`)
export const updateBookingRoom = (bookingId, roomId, data) => http.put(`/bookings/${bookingId}/rooms/${roomId}`, data)
export const splitBookingRoom = (bookingId, roomId, data) => http.post(`/bookings/${bookingId}/rooms/${roomId}/split`, data)
export const fetchMoveTargetRooms = (bookingId, roomId) => http.get(`/bookings/${bookingId}/rooms/${roomId}/move-target-rooms`)
export const moveBookingRoom = (bookingId, roomId, data) => http.post(`/bookings/${bookingId}/rooms/${roomId}/move`, data)

// ==================== PAYMENT METHODS (PHƯƠNG THỨC THANH TOÁN) ====================
export const fetchPaymentMethods = (params = {}) => http.get('/payment-methods', { params })

// ==================== REGISTRATION STATUSES (TÌNH TRẠNG ĐẶT PHÒNG) ====================
export const fetchRegistrationStatuses = (params = {}) => http.get('/registration-statuses', { params })

// ==================== ROOM CLASSES & RATE CODES ====================
export const fetchRoomClasses = () => http.get('/room-classes')
export const fetchRoomForms = () => http.get('/room-forms')
export const fetchRoomRateCodes = () => http.get('/room-rate-codes')

// ==================== CONFIG & SYSTEM ====================
export const fetchHotelSettings = () => http.get('/hotel-settings')
export const fetchSystemTime = () => http.get('/system-time')
export const fetchSystemDate = () => http.get('/system-date')
export const splitOldServices = (data) => http.post('/night-audit/split-old-services', data)

// ==================== USER SETTINGS ====================
export const fetchUserSettings = () => http.get('/user-settings')
export const updateUserSettings = (data) => http.put('/user-settings', data)

// ==================== PAYMENTS (ĐẶT CỌC) ====================
export const fetchPayments = (bookingId) => http.get(`/bookings/${bookingId}/payments`)
export const createPayment = (bookingId, data) => {
  if (data instanceof FormData) {
    return http.post(`/bookings/${bookingId}/payments`, data, {
      headers: {
        'Content-Type': 'multipart/form-data'
      }
    })
  }
  return http.post(`/bookings/${bookingId}/payments`, data)
}
export const updatePayment = (id, data) => {
  if (data instanceof FormData) {
    return http.post(`/payments/${id}`, data, {
      headers: {
        'Content-Type': 'multipart/form-data'
      }
    })
  }
  return http.put(`/payments/${id}`, data)
}
export const deletePayment = (id, data = {}) => http.delete(`/payments/${id}`, { data })
export const transferPaymentFolio = (id, data) => http.patch(`/payments/${id}/folio`, data)
export const splitPayment = (id, data) => http.post(`/payments/${id}/split`, data)
export const transferPayment = (id, data) => http.post(`/payments/${id}/transfer`, data)
export const transferPayments = (data) => http.post('/payments/transfer', data)
export const fetchCurrencies = (params = {}) => http.get('/currencies', { params })
export const fetchAvailability = (params = {}) => http.get('/availability', { params })
export const checkAvailability = (params = {}) => http.get('/availability/check', { params })
export const checkRoomConflict = (params = {}) => http.get('/availability/room-conflict', { params })
export const fetchVacantRooms = (params = {}) => http.get('/rooms/vacant', { params })
export const autoAssignRoom = (bookingId, roomId, params = {}) => http.post(`/bookings/${bookingId}/rooms/${roomId}/auto-assign`, null, { params })
export const fetchFOServicesList = () => http.get('/booking-services/fo-list')
export const fetchBookingRoomServices = (roomId) => http.get(`/booking-rooms/${roomId}/services`)
export const createBookingRoomService = (roomId, data) => http.post(`/booking-rooms/${roomId}/services`, data)
export const deleteBookingRoomServicesBulk = (roomId, data) => http.delete(`/booking-rooms/${roomId}/services/bulk`, { data })
export const cancelBookingRoomServices = (roomId, data) => http.post(`/booking-rooms/${roomId}/services/cancel`, data)
export const transferBookingRoomServicesFolio = (roomId, data) => http.patch(`/booking-rooms/${roomId}/services/folio`, data)
export const splitBookingRoomServicesFolio = (roomId, data) => http.post(`/booking-rooms/${roomId}/services/split-folio`, data)
export const fetchQuickTransferCandidates = (roomId, params = {}) => http.get(`/booking-rooms/${roomId}/services/quick-transfer-candidates`, { params })
export const quickTransferBookingRoomServices = (roomId, data) => http.post(`/booking-rooms/${roomId}/services/quick-transfer`, data)
export const fetchHotelServices = (params = {}) => http.get('/hotel-services', { params })

// ==================== CHILD BREAKFAST ====================
export const fetchBookingChildren = (bookingId, params) => http.get(`/bookings/${bookingId}/children`, { params })
export const updateChildBreakfastDetail = (childId, detailId, data) => http.patch(`/booking-children/${childId}/breakfast-details/${detailId}`, data)

// ==================== SPECIAL REQUESTS (YÊU CẦU ĐẶC BIỆT) ====================
export const fetchSpecialRequestsCatalog = () => http.get('/special-requests')
export const createSpecialRequestMaster = (data) => http.post('/special-requests', data)
export const deleteSpecialRequestMaster = (id) => http.delete(`/special-requests/${id}`)
export const fetchBookingRoomSpecialRequests = (roomId) => http.get(`/booking-rooms/${roomId}/special-requests`)
export const syncBookingRoomSpecialRequests = (roomId, data) => http.post(`/booking-rooms/${roomId}/special-requests/sync`, data)

// ==================== GUESTS (THÔNG TIN KHÁCH) ====================
export const fetchBookingGuests = (bookingId) => http.get(`/bookings/${bookingId}/guests`)
export const initBookingGuests = (bookingId) => http.post(`/bookings/${bookingId}/init-guests`)
export const updateBookingRoomGuest = (roomId, guestId, data) => http.put(`/booking-rooms/${roomId}/guests/${guestId}`, data)
export const updateBookingChild = (childId, data) => http.put(`/booking-children/${childId}`, data)
export const previewBookingGuestsImport = (bookingId, formData) => http.post(`/bookings/${bookingId}/guests/import-preview`, formData, { headers: { 'Content-Type': 'multipart/form-data' } })
export const guestImportTemplate = () => http.get('/guests/import-template', { responseType: 'blob' })
export const bulkUpdateBookingGuests = (bookingId, data) => http.post(`/bookings/${bookingId}/bulk-update-guests`, data)

// Room-level guest operations (dùng cho Room Map modal)
export const fetchRoomGuests = (roomId) => http.get(`/booking-rooms/${roomId}/guests`)
export const addRoomGuest = (roomId, data) => http.post(`/booking-rooms/${roomId}/guests`, data)
export const addBookingChild = (bookingId, data) => http.post(`/bookings/${bookingId}/children`, data)
export const removeBookingChild = (bookingId, childId) => http.delete(`/bookings/${bookingId}/children/${childId}`)
export const removeRoomGuest = (roomId, guestId) => http.delete(`/booking-rooms/${roomId}/guests/${guestId}`)
// Dòng 303: đặt người lớn làm khách chính của phòng
export const setPrimaryRoomGuest = (roomId, guestId) => http.put(`/booking-rooms/${roomId}/guests/${guestId}/primary`)
export const uploadGuestAvatar = (guestId, formData) => http.post(`/guests/${guestId}/avatar`, formData, {
  headers: {
    'Content-Type': 'multipart/form-data'
  }
})
export const fetchCancelReasons = () => http.get('/cancel-reasons')
export const fetchNationalities = (params = {}) => http.get('/nationalities', { params })
export const fetchGuestDefinitions = () => http.get('/guest-definitions')
export const fetchResidenceDeclarations = (params = {}) => http.get('/residence-declarations', { params })
export const markResidenceDeclarations = (guests) => http.post('/residence-declarations', { guests })
export const searchGuests = (q) => http.get('/guests/search', { params: { q } })
export const syncGeoData = (data) => http.post('/geo/sync', data)

// ==================== POST BILLS (THÊM DỊCH VỤ LỄ TÂN) ====================
export const postFoServiceBill = (data) => http.post('/booking-room-services/post-fo-service-bill', data)
export const postRoomCharge    = (data) => http.post('/booking-room-services/post-room-charge', data)
export const fetchServiceBillDetails = (billId) => http.get(`/service-bills/${billId}/details`)
export const adjustRoomRate    = (bookingId, data) => http.post(`/bookings/${bookingId}/adjust-room-rate`, data)

// ==================== PAYMENTS & SETTLEMENT (THANH TOÁN & HỦY THANH TOÁN) ====================
export const settleBookingPayment = (bookingId, data) => http.post(`/bookings/${bookingId}/settle-payment`, data)
export const deleteBookingPayment = (paymentId, data = {}) => http.delete(`/payments/${paymentId}`, { data })
export const checkoutRoom = (roomId, guestIds, options = {}) => http.post(`/booking-rooms/${roomId}/checkout`, { guest_ids: guestIds, ...options })
export const previewCheckoutRooms = (bookingId, roomIds) => http.post(`/bookings/${bookingId}/checkout-preview`, { room_ids: roomIds })
export const checkoutBooking = (bookingId) => http.post(`/bookings/${bookingId}/checkout`)
export const checkoutChild = (roomId, childId) => http.post(`/booking-rooms/${roomId}/children/${childId}/checkout`)
export const restoreRoomCheckout = (roomId) => http.post(`/booking-rooms/${roomId}/restore-checkout`)
// Note 27/11: khôi phục khách đã check out lẻ (phòng vẫn còn khách ở).
export const restoreGuestCheckout = (roomId, guestId) => http.post(`/booking-rooms/${roomId}/guests/${guestId}/restore-checkout`)
export const restoreBookingCheckout = (bookingId) => http.post(`/bookings/${bookingId}/restore-checkout`)

// ==================== SALES INVOICES (HÓA ĐƠN BÁN HÀNG) ====================
export const fetchSalesInvoices = (params = {}) => http.get('/sales-invoices', { params })
export const fetchSalesInvoiceDetail = (id) => http.get(`/sales-invoices/${id}`)
export const fetchSalesInvoicePrint = (id) => http.get(`/sales-invoices/${id}/print`)
export const fetchBookingSalesInvoices = (bookingId) => http.get(`/bookings/${bookingId}/sales-invoices`)


