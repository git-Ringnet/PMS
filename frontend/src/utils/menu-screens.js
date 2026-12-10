// Phân quyền màn hình 08/12 (góp ý lần 3, theo khung hệ thống cũ): mỗi phân hệ có danh sách màn hình riêng.
// Mỗi dòng: [tab menu (null = quyền thao tác không có mục menu riêng), tên hiển thị, màn hình gốc].
// Màn hình gốc dùng ở nhiều phân hệ có bản quyền riêng cho từng phân hệ (backend ModuleScreens, permissions.alias_scope).
const ROOM_SCREENS = [
  ['room-map', 'Sơ đồ phòng', 'fo.room_map'],
  ['available', 'Phòng trống', 'fo.room_availability'],
  ['room-plan', 'Kế hoạch phòng', 'fo.room_plan'],
  ['create-res', 'Booking', 'fo.booking'],
]

export const PERMISSION_MODULES = [
  {
    route: '/frontdesk', scope: 'FO', label: 'Lễ tân', access: 'fo.frontdesk.view', items: [
      ...ROOM_SCREENS,
      ['checkout', 'Hóa đơn / thanh toán', 'fo.bill'],
      [null, 'Nhận phòng / trả phòng', 'fo.checkin_checkout'],
      ['customers', 'Khách hàng', 'fo.guest'],
      ['residence-declaration', 'Khai báo tạm trú', 'fo.guest'],
      ['manage-rooms', 'Quản lý phòng', 'fo.room_manage'],
      ['search', 'Tìm kiếm chung', 'fo.general_search'],
      ['day-close', 'Sang ngày', 'fo.night_audit'],
      ['split-old-services', 'Tách dịch vụ ngày cũ', 'fo.night_audit'],
      ['shift-work', 'Danh sách công việc', 'fo.shift_work'],
      ['print-breakfast', 'In phiếu ăn sáng', 'fo.print_breakfast'],
      ['history', 'Lịch sử thao tác', 'mgmt.activity_log'],
      [null, 'Thao tác nhanh trên sơ đồ', 'fo.frontdesk'],
      [null, 'Thanh toán & thu tiền', 'fo.payment'],
      [null, 'Đặt cọc', 'fo.deposit'],
      // 09/12: khóa / mở khóa phòng trên Sơ đồ / Kế hoạch phòng của Lễ tân (Sales có quyền Khóa phòng riêng)
      [null, 'Khóa phòng (trên sơ đồ / kế hoạch phòng)', 'fo.room_lock'],
      [null, 'Chuyển phòng', 'fo.room_move'],
      [null, 'Xử lý No-show', 'fo.noshow'],
      [null, 'Cấn trừ công nợ', 'fo.debt_settlement'],
      [null, 'Dịch vụ phòng', 'fo.service'],
    ],
  },
  {
    route: '/reservation', scope: 'SALE', label: 'Đặt phòng (Sales)', access: 'fo.reservation.view', items: [
      ...ROOM_SCREENS,
      ['manage-rooms', 'Quản lý phòng', 'fo.room_manage'],
      ['lock-room', 'Khóa phòng', 'fo.room_lock'],
      ['company', 'Công ty & đại lý', 'fo.company'],
      ['allotment', 'Allotment', 'fo.allotment'],
      ['allotment-detail', 'Chi tiết allotment', 'fo.allotment'],
      ['allotment-report', 'Báo cáo allotment', 'fo.allotment'],
      [null, 'Đặt cọc', 'fo.deposit'],
      ['shift-work', 'Danh sách công việc', 'fo.shift_work'],
      ['search', 'Tìm kiếm chung', 'fo.general_search'],
      ['history', 'Lịch sử thao tác', 'mgmt.activity_log'],
    ],
  },
  {
    route: '/housekeeping', scope: 'HK', label: 'Buồng phòng', access: 'hk.view', items: [
      ['room-map', 'Sơ đồ phòng', 'fo.room_map'],
      ['room-plan', 'Kế hoạch phòng', 'fo.room_plan'],
      ['print-tasks', 'Phân công dọn phòng', 'hk.assign'],
      ['add-service', 'Thêm dịch vụ buồng phòng', 'hk.service'],
      ['minibar', 'Minibar', 'hk.service'],
      ['laundry', 'Giặt ủi', 'hk.service'],
      ['compensation', 'Đền bù', 'hk.service'],
      ['invoice-search', 'Tra cứu hóa đơn buồng phòng', 'hk.service'],
      ['lost-found', 'Đồ thất lạc', 'hk.lost_found'],
      ['inventory', 'Kho buồng phòng', 'hk.warehouse'],
      ['lock-room', 'Khóa phòng', 'fo.room_lock'],
      ['create-menu', 'Tạo menu', 'hk.create_menu'],
      ['reports', 'Báo cáo buồng phòng', 'hk.report'],
      ['history', 'Lịch sử thao tác', 'mgmt.activity_log'],
      [null, 'Trạng thái phòng', 'hk.room_status'],
      [null, 'Tổng quan buồng phòng', 'hk.view'],
    ],
  },
]

/** Màn hình thêm được vào phân hệ ("+ Thêm màn hình"), khớp backend ModuleScreens::BORROWABLE. */
export const BORROWABLE_SCREENS = {
  'room-map': ['Sơ đồ phòng', 'fo.room_map'],
  'room-plan': ['Kế hoạch phòng', 'fo.room_plan'],
  available: ['Phòng trống', 'fo.room_availability'],
  search: ['Tìm kiếm chung', 'fo.general_search'],
  history: ['Lịch sử thao tác', 'mgmt.activity_log'],
}
