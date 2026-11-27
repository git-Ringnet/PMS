# Báo cáo đưa đón

- Mã `TRANSPORTATION`, procedure `rpt_transportation`, API báo cáo chung `/api/report-definitions/{id}/execute`.
- Legacy tham chiếu: `sp_108` đọc `SP1315` với ngày đưa đón hợp lệ.
- PMS mới đọc mảng `bookings.shuttle_info`; `CreateRegistrationPage.addShuttleRow()` tạo dòng mặc định với xe `7 Seater car`, giờ `12:00`, giá `0`, mã/địa điểm/ghi chú rỗng.

## Lọc dòng chưa nhập — 2026-11-26

- Checklist `TC_BC_LT_06`: dòng mặc định chưa nhập không được hiện như một chuyến đưa đón.
- Migration `2026_11_26_210000_exclude_empty_transport_placeholder_from_report.php` chỉ thay `rpt_transportation`; loại đúng tổ hợp mặc định trên. Dòng có mã, địa điểm, ghi chú, giá, xe hoặc giờ được nhập vẫn hiện.
- Không đổi form đặt phòng, dữ liệu lưu, API, template, schema hay mapping import.
- Đã chạy trên DB test cô lập `pms_reports_tc_bc_test_20261126`; dòng mặc định bị loại, dòng có địa điểm xuất hiện; dữ liệu fixture được rollback.
- Đã sao lưu và áp dụng migration trên sáu DB PMS mới (`pms_hkt1..hkt4`, `pms_data`, `pms_db`); cả sáu lượt gọi procedure đạt.
- Đối chiếu cùng dữ liệu với legacy và trường hợp chuyến đi cố ý dùng toàn giá trị mặc định vẫn `Chưa xác minh`.
