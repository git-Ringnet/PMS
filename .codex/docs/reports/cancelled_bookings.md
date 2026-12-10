# Báo cáo hủy đăng ký

## Mẫu Designer V2 — 03/12/2026

- Mã mẫu `CANCELLED_BOOKINGS_DESIGNER_V2` dùng các block Designer trong `backend/database/report_templates/cancelled_bookings_designer_v2.json` và HTML biên dịch tương ứng. `p_show_room_info` chọn một bảng. Chế độ tổng hợp đếm dòng Booking và cộng `RoomCount`. Chế độ chi tiết nhóm theo `CancellationGroup`, giữ thứ tự SQL, đếm Booking/phòng không trùng và giữ định dạng số của `Rate`.
- Migration `2026_12_03_140000_add_cancelled_bookings_designer_template.php` chỉ liên kết mẫu với `CANCELLED_BOOKINGS` trên DB chi nhánh do runner chọn. V2 thành mặc định khi mẫu gốc khớp dấu vân tay mẫu chuẩn. Mẫu gốc và mẫu đã tùy chỉnh được bảo toàn. Rollback trả mẫu chuẩn về mặc định nếu V2 vẫn đang được chọn, đồng thời giữ phiên bản V2 để tránh xóa chỉnh sửa của người dùng.
- API tiếp tục dùng `/api/report-definitions/{id}/execute`, `/render` và `/exports`, với routine `rpt_cancelled_bookings` và bộ lọc hiện có. Designer và renderer dùng chung chỉ nhận thêm lựa chọn thứ tự nguồn đã duyệt, bật riêng trên bảng chi tiết V2; các mẫu ASC/DESC giữ hành vi cũ.
- Kiểm chứng offline trên dữ liệu mẫu đã ẩn danh. Chế độ tổng hợp 66 dòng, 11 cột, tổng 66 BK và 549 phòng. Chế độ chi tiết 549 dòng, 5 cột, 63 nhóm, tổng 63 BK và 549 phòng. Cả hai giữ đúng thứ tự dòng của mẫu gốc. Suite PHP đạt 26/26, build frontend cô lập đạt, HTML sau mở/lưu lại Designer trùng artifact biên dịch. Test viền vùng chọn Designer lỗi sẵn ở HEAD. Chưa áp migration hoặc kiểm UAT trên trình duyệt.

## Ngày Đi ở chế độ chi tiết — 2026-12-03

- Migration `2026_12_03_151000_fix_cancelled_bookings_room_departure_date.php` cập nhật biểu thức `RoomDepartureDate` trong `rpt_cancelled_bookings`. Công thức legacy lấy ngày đến cộng `NumOfDays`, kể cả khi số đêm bằng 0. Nếu thiếu số đêm thì dùng `CheckoutDate`, sau cùng dùng `departure_date`.
- Kiểm thử MySQL trên schema tạm với dữ liệu ẩn danh khớp 549/549 và 277/277 ngày đi. Kỳ rỗng, chế độ tổng hợp, các trường chi tiết khác, chạy lại migration và rollback đều đạt. PHP đạt 27/27. Migration chưa áp dụng lên DB chi nhánh.
- `978` và `432` dòng `sp_261` thuộc đối chiếu báo cáo Phòng hủy. Chi tiết theo log hủy booking khớp 549 và 277 cặp booking–phòng với `SP8053` và `SP2100`. Còn chờ xác nhận viewer legacy, họ tên từ Master `SP1321`, và ca dữ liệu khôi phục rồi hủy lại hoặc phòng nội bộ.

## Lọc đăng ký đã khôi phục — 2026-11-26

- Checklist `TC_BC_LT_05`: đăng ký đã khôi phục không còn xuất hiện trong báo cáo hủy.
- Migration `2026_11_26_200000_exclude_restored_bookings_from_cancellation_report.php` chỉ thay `rpt_cancelled_bookings`: cả chế độ tổng hợp và chi tiết phòng yêu cầu `bookings.status = 3`, lấy log hủy booking mới nhất của mỗi đăng ký.
- API, bộ lọc, alias, template, schema và luồng import giữ nguyên.
- Đã chạy trên DB test cô lập `pms_reports_tc_bc_test_20261126`; kiểm thử hủy → khôi phục → hủy lại đạt, dữ liệu fixture được rollback.
- Đã sao lưu và áp dụng migration trên sáu DB PMS mới (`pms_hkt1..hkt4`, `pms_data`, `pms_db`); cả sáu lượt gọi procedure đạt.
- Đối chiếu cùng dữ liệu với legacy vẫn `Chưa xác minh`; ba DB legacy khảo sát không có ca hủy rồi khôi phục.

## Sửa hiển thị khi tắt thông tin phòng 2026-08-28

- Boolean `false` được renderer chuyển thành chuỗi rỗng, tạo class `summary-visible-`.
- Template bổ sung selector `.summary-visible-` để hiển thị bảng booking tổng hợp.
- Migration: `2026_08_28_192000_fix_cancelled_bookings_summary_visibility.php`.
- Không sửa `TemplateRendererService` dùng chung và không ảnh hưởng báo cáo khác.
- Migration chưa chạy; người dùng sẽ tự chạy sau.
- Test báo cáo đạt `4/4`, `35 assertions`.

## Cập nhật thời điểm hủy 2026-08-28

- Các lần hủy mới lưu `cancelled_at` bằng ngày nghiệp vụ mới nhất trong `system_date_rolls` kết hợp giờ thao tác thực tế.
- Luồng hủy toàn booking và hủy riêng phòng dùng cùng quy tắc thời gian.
- Báo cáo tiếp tục lọc theo `DATE(booking_cancel_logs.cancelled_at)` nên khớp phạm vi ngày PMS.
- Không thay đổi trạng thái hủy, cascade, schema hoặc mapping import.
- Dữ liệu lịch sử không tự động backfill; các log cũ vẫn giữ thời điểm đã lưu trước đây.
- Xác minh: hủy riêng phòng `1/1` (7 assertions), hủy toàn booking `1/1` (4 assertions), báo cáo `2/2` (24 assertions).

- Mã báo cáo: `CANCELLED_BOOKINGS`.
- Nguồn dữ liệu: procedure MySQL `rpt_cancelled_bookings`.
- Legacy tham chiếu: `ProVistaDTXHotel.dbo.sp_284`, `sp_261`, `vw_034`.
- Workbook: dòng 107.
- Migration: `2026_08_28_190000_create_cancelled_bookings_report.php`.
- Template: `CANCELLED_BOOKINGS_STANDARD`, A4 ngang.
- Phạm vi menu: Đăng ký và Lễ tân.

## Bộ lọc

- Khoảng ngày, mặc định lọc theo `booking_cancel_logs.cancelled_at` (`CancelDate`).
- `p_show_room_info = 0`: một dòng cho mỗi log hủy toàn booking (`cancel_type = booking`).
- `p_show_room_info = 1`: lấy toàn bộ `booking_rooms` thuộc booking có log hủy booking (`cancel_type = booking`).
- `p_view_type` và `p_booking_id` được giữ ẩn để hỗ trợ nghiệp vụ legacy/mở rộng sau này.
- `p_view_type = ArrivalDate` lọc ngày đến của phòng và yêu cầu `booking_rooms.status = 3`.

## Quy tắc dữ liệu

- Dùng SQL trực tiếp với `bookings` và `booking_rooms` để giữ dữ liệu đã soft-delete.
- Mã đăng ký ghép `hotel_settings.prefix_booking_id` với `bookings.id`.
- Lý do hủy ưu tiên ghi chú log, sau đó danh mục lý do và lý do tại phòng.
- `DaysCancelBefore = DATEDIFF(arrival_date, DATE(cancelled_at))`; không ép giá trị âm về `0`.
- Dữ liệu chi tiết trả riêng `Adult`, `Baby`, `Child`; template legacy hiện chưa hiển thị ba cột này.
- Loại phòng nội bộ bằng `rooms.is_internal = 1`; không suy luận từ tiền tố số phòng.
- Booking chỉ có phòng nội bộ không xuất hiện trong chế độ tổng hợp.
- Người hủy hiện hiển thị `cancelled_by_username`; chưa truy vấn chéo database System để lấy họ tên.

## Tổng hợp

- Chế độ tổng hợp hiển thị tổng số log hủy booking và tổng số phòng không nội bộ thuộc các booking đó.
- Chế độ chi tiết nhóm toàn bộ phòng của booking theo lần hủy booking; tổng cuối báo cáo đếm booking và phòng riêng biệt.

## Cập nhật danh sách phòng 2026-08-28

- Migration: `2026_08_28_191000_update_cancelled_bookings_room_details.php`.
- Không phụ thuộc việc booking có đủ log hủy riêng từng phòng.
- Vẫn loại phòng nội bộ bằng `rooms.is_internal = 1`.
- Migration chưa chạy; người dùng sẽ tự chạy sau.
- Test báo cáo đạt `3/3`, `30 assertions`.

## Xác minh 2026-08-28

- Migration đã chạy riêng trên `mysql_hkt1`–`mysql_hkt4`.
- HKT1 có `1` log hủy booking và `8` log hủy phòng tại thời điểm kiểm tra.
- Procedure phạm vi rộng trả `1` dòng tổng hợp và `8` dòng chi tiết, cùng schema `29` field.
- Test riêng đạt `2/2`, `24 assertions`.

## Ảnh hưởng và giới hạn

- Luồng hủy booking/phòng chỉ đổi cách tạo `cancelled_at`; giữ nguyên trạng thái, cascade và khôi phục.
- Không sửa report engine, schema nghiệp vụ, mapping import hoặc các báo cáo khác.
- Chưa thêm snapshot họ tên người hủy hoặc thay đổi mapping import.
