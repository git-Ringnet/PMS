// Phân quyền chức năng trong màn hình (call khách 08/12): mỗi nút/thao tác trong màn hình là một quyền
// <màn hình>.<chức năng> (khớp backend App\Support\ScreenFeatures). Không có quyền thì nút bị tô xám, không bấm được.
export const SCREEN_FEATURES = {
  'fo.bill': {
    service_add: 'Thêm dịch vụ',
    hk_service: 'Thêm dịch vụ buồng phòng',
    split: 'Tách dịch vụ / tách cọc',
    transfer: 'Chuyển dịch vụ / chuyển cọc / kéo chuyển folio',
    merge: 'Tập hợp dịch vụ',
    service_del: 'Xóa dịch vụ',
    desc_edit: 'Sửa mô tả bill',
    prepay: 'Thanh toán trước',
    pay: 'Thanh toán',
    pay_delete: 'Xóa thanh toán',
    debt: 'Thanh toán công nợ',
    print: 'In hóa đơn / in bill',
    vat_print: 'In VAT',
    vat_cancel: 'Hủy VAT',
    checkout: 'Trả phòng (kể cả trả phòng sớm)',
  },
  'fo.room_map': {
    open_booking: 'Mở đăng ký',
    quick_checkin: 'Nhận phòng / giao phòng nhanh',
    undo_checkin: 'Hủy nhận phòng',
    deposit: 'Đặt cọc',
    open_bill: 'Mở hóa đơn / nhóm hóa đơn',
    hk_service: 'Thêm dịch vụ buồng phòng',
    room_move: 'Chuyển phòng',
    notice: 'Thông báo',
    room_status: 'Đổi trạng thái phòng / chỉ báo buồng phòng',
    print: 'In phiếu ăn sáng / mẫu đăng ký',
    room_info: 'Xem thông tin phòng',
  },
  'fo.booking': {
    new_booking: 'Tạo đăng ký mới',
    edit_booking: 'Sửa / cập nhật đăng ký',
    copy_booking: 'Nhân bản đăng ký',
    delete_booking: 'Xóa đăng ký',
    restore_booking: 'Khôi phục đăng ký / phòng hủy',
    assign_room: 'Gán / gỡ số phòng, tự động gán phòng',
    upgrade_room: 'Nâng hạng phòng',
    cancel_room: 'Hủy phòng',
    checkin: 'Giao phòng (check-in)',
    noshow_charge: 'Charge / khôi phục noshow',
    extra_service: 'Thêm / xóa dịch vụ bổ sung',
    lock_move: 'Khóa / mở chuyển phòng',
    notice: 'Thông báo',
    deposit: 'Đặt cọc',
    open_bill: 'Mở hóa đơn',
    export_excel: 'Xuất Excel / in đăng ký',
  },
  'fo.night_audit': {
    noshow: 'Xử lý No-show',
  },
  'fo.room_plan': {
    create_booking: 'Tạo booking trên kế hoạch phòng',
    checkin: 'Giao phòng trên kế hoạch phòng',
    room_move: 'Kéo chuyển phòng / nâng hạng',
    split: 'Tách phòng',
    lock_move: 'Khóa / mở di chuyển phòng',
    unassign: 'Gỡ số phòng',
    cancel_room: 'Hủy phòng trên kế hoạch phòng',
  },
  'hk.service': {
    post_bill: 'Post bill dịch vụ buồng phòng',
    cancel_bill: 'Hủy hóa đơn buồng phòng',
    print_bill: 'In hóa đơn buồng phòng',
  },
  'hk.assign': {
    assign_rooms: 'Phân công / sửa nhóm dọn phòng',
    remove_assign: 'Xóa nhóm / bỏ phòng khỏi nhóm',
    manage_staff: 'Quản lý nhân viên buồng phòng',
    print_assign: 'In phiếu phân công',
  },
  'hk.warehouse': {
    manage_warehouse: 'Thêm / sửa / ẩn / xóa kho',
    daily_log: 'Nhập / xuất kho hằng ngày',
    transfer_stock: 'Chuyển kho',
    stock_check: 'Kiểm kê định kỳ',
    delete_check: 'Xóa phiếu kiểm kê',
    export_stock: 'Xuất Excel / thống kê kho',
  },
}

const LABELS = Object.fromEntries(Object.entries(SCREEN_FEATURES)
  .flatMap(([screen, features]) => Object.entries(features).map(([key, label]) => [`${screen}.${key}`, label])))

/** Tên chức năng theo mã quyền; mã quyền thường (vd config.rooms.create) thì trả lại chính tên truyền vào/mã. */
export const featureLabel = (code, fallback = '') => LABELS[code] || fallback || code

export const lockMessage = (code, fallback = '') => `Bạn không có quyền: ${featureLabel(code, fallback)}`

// Quyền cũ 'system.setting' và vai trò quản trị vẫn được ghi mọi danh mục cấu hình (giống backend canWrite).
export function featureAllowed(auth, code) {
  // "a|b|c": nút dùng được khi có MỘT trong các quyền (khớp API cho phép nhiều quyền)
  if (typeof code === 'string' && code.includes('|')) return code.split('|').some(item => featureAllowed(auth, item))
  if (!code || auth.hasPermission(code)) return true
  return String(code).startsWith('config.') && (auth.isAdmin || auth.hasPermission('system.setting'))
}

/** Bộ kiểm tra cho một màn hình. can: hàm kiểm tra quyền (usePermission().can). */
export function createFeatureGuard(screen, can) {
  const code = (feature) => `${screen}.${feature}`
  const allowed = (feature) => Boolean(can(code(feature)))
  const lockTitle = (feature, title = '') => (allowed(feature) ? title : lockMessage(code(feature)))
  return { allowed, lockTitle, code }
}

// Màn Hóa đơn (giữ tên cũ cho CheckoutPage).
export const INVOICE_FEATURES = SCREEN_FEATURES['fo.bill']
export const createInvoiceGuard = (can) => createFeatureGuard('fo.bill', can)
