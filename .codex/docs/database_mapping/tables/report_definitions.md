# `report_definitions`

- Ownership: Branch DB; đây là metadata runtime của report.
- `2026_11_30_160000`: chỉ thêm `housekeeping` nếu chưa có cho chín report TC03. Giữ location khác, quyền, is_active/show_in_menu, thứ tự và filter; không tự kích hoạt báo cáo. Kiểm thử chạy lại/rollback metadata lỗi trên SQLite và chạy thực trên MySQL sandbox riêng; chưa rollout chi nhánh.
- Legacy mapping: `Chưa xác minh`; không suy diễn bảng legacy hoặc khóa import từ cấu hình menu.
- `menu_locations` là JSON danh sách location hiển thị; `management` tương ứng module `/reports` của PMS mới.
- Migration dòng 464 chỉ bổ sung `management` cho bản ghi `show_in_menu = true`, giữ nguyên location và quyền báo cáo hiện có.
- Không dùng `menu_locations` làm khóa import hoặc thay thế mã report legacy.
- Migration `2026_11_26_150000` chỉ đổi `parameter_ui_schema` của `p_freeitem` thành nhãn `Hàng bán`/`Miễn phí` ở LA/BR/MB theo sản phẩm. Mapping legacy và khóa import vẫn `Chưa xác minh`.
