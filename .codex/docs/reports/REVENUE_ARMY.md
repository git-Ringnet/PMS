# REVENUE_ARMY — Báo cáo doanh thu (Row 150 · Task 588)

## 1. Trạng thái triển khai & Định danh

- **Trạng thái**: **Đã triển khai đầy đủ** (đăng ký `report_definitions`, `report_data_sources`, Stored Procedure MySQL `rpt_revenue_army`, template `REVENUE_ARMY_REFERENCE`, và hoàn thiện tương thích MySQL 8 + dịch vụ bổ sung chưa check-in theo phương án `588-A`).
- **Report code**: `REVENUE_ARMY` (`report_definitions.id = 50`, nhóm `Báo cáo doanh thu`).
- **Data source**: `RPT_REVENUE_ARMY` (`report_data_sources.id = 50`) → Stored Procedure `rpt_revenue_army(IN p_date VARCHAR(20), IN p_company_id VARCHAR(50), IN p_booking_id VARCHAR(50))` (`READS SQL DATA`).
- **Template Designer**: `REVENUE_ARMY_REFERENCE` (`templates.id = 53`, file tham chiếu `backend/database/report_templates/revenue_army_reference.php`, `A3 landscape`, lề `8/5/8/5 mm`, `font-family: Roboto, "DejaVu Sans", Arial, Helvetica, sans-serif`, `/* pms-number-format:legacy-comma */`, bảng 23 cột với header 2 tầng và khối 5 chữ ký không hardcode địa danh).
- **Nguồn legacy thẩm quyền**: `ProVistaArmyHotel.dbo.sp_292`, `func_054`, `func_076`, `func_077` (dòng `150` trong `DANH MỤC BÁO CÁO.xlsx`).
- **Bộ lọc UI (`parameter_ui_schema`)**:
  - `p_date`: `date`, mặc định `$today`, bắt buộc (hỗ trợ cả `YYYY-MM-DD`, `dd/mm/yyyy` và fallback `COALESCE(v_report_date, v_system_date, CURRENT_DATE())`).
  - `p_company_id`: `select`, lookup `companies` (rỗng hoặc `'0'` = tất cả).
  - `p_booking_id`: `select`, lookup `bookings` (hỗ trợ cả ID số lẫn mã có prefix chi nhánh như `GAL123`).

## 2. Kiến trúc an toàn 100% MySQL 8.0 & MariaDB 10.4 (Task 588 — Phương án `588-A`)

Khắc phục triệt để lỗi `'Unable to execute the report stored procedure.'` trên môi trường server MySQL 8:

| Rủi ro MySQL 8 trước đây | Mã lỗi MySQL 8 | Giải pháp chuẩn áp dụng trong `rpt_revenue_army` |
|---|---|---|
| CTE `cand_bookings` đọc bảng tạm `tmp_ra_day_billed` rồi được tham chiếu 2 lần trong cùng câu lệnh (`room_agg` + `SELECT` ngoài) | `1137 Can't reopen table` | Tách thành chuỗi bảng tạm tuần tự độc lập: `tmp_ra_day_billed` → `tmp_ra_cand_bookings` → `tmp_ra_room_agg` → `tmp_ra_bookings`. **Mỗi câu lệnh SQL chỉ tham chiếu mỗi bảng tạm tối đa 1 lần.** |
| Dùng `CREATE TEMPORARY TABLE ... AS SELECT ...` | `1786 GTID consistency` | Tách 100% sang `CREATE TEMPORARY TABLE (...) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;` + `INSERT [IGNORE] INTO ... SELECT ...;`. |
| So sánh `CAST(pm.id AS CHAR) = p.payment_method_id` và `CAST(b.id/b.company_id AS CHAR) = TRIM(p_*)` khác collation (`utf8mb4_0900_ai_ci` vs `utf8mb4_unicode_ci`) | `1267 Illegal mix of collations` | Chuẩn hóa tham số vào biến `COLLATE utf8mb4_unicode_ci`; so sánh ID số bằng `REGEXP '^[0-9]+$'` + `CAST(... AS UNSIGNED)` (dùng index PK) và so sánh chuỗi cùng `COLLATE utf8mb4_unicode_ci`. |
| Dùng `WITH RECURSIVE` tạo dải ngày & `GROUP_CONCAT` không đặt độ dài tối đa | Khác biệt recursion / truncation | Dùng bảng tạm `tmp_ra_dates (dt DATE PRIMARY KEY)` điền bằng vòng lặp `WHILE` (tối đa 366 ngày), đặt `SET SESSION group_concat_max_len = 65535;`, dùng `TEXT` cho `booking_name`/`company_name`/`room_string`. |

## 3. 6 Nguồn doanh thu (`tmp_ra_rev_lines`) & Quy tắc chống tính trùng

Tất cả doanh thu phát sinh từ ngày đầu lưu trú tới `v_report_date` hội tụ vào `tmp_ra_rev_lines`:

1. **Bill tiền phòng `RM` đã post (`service_bills` + `room_night_bills`)**:
   - Đọc mọi bill có bản ghi `room_night_bills`, ưu tiên số tiền `COALESCE(sb.TotalAmount0, rnb.rate, sb.Amount, 0)`.
   - Lưu danh sách `(room_id, rev_date)` vào `tmp_ra_billed_rm_dates` để chặn dự kiến trùng.
2. **Tiền phòng `RM` dự kiến + Day Use (`booking_rooms.status IN (0, 1)`)**:
   - Duyệt `tmp_ra_dates` từ `LEAST(v_report_date, v_system_date)` đến `v_report_date`.
   - Áp dụng cho cả lưu trú đêm `(ds.dt >= r.arrival_date AND ds.dt < r.end_date)` lẫn Day Use đang mở `(ds.dt = r.arrival_date AND r.is_day_use = 1)`.
   - `r.end_date` chuẩn hóa theo `GREATEST(departure_date, CheckoutDate)` cho phòng `status IN (0, 1)` (khớp Task 516) và `COALESCE(CheckoutDate, departure_date)` cho `status IN (2, 100)`.
   - Ưu tiên giá từ `booking_room_services` (`service_code = 'RM'`) → `booking_rooms.rate`; bỏ qua ngày đã có trong `tmp_ra_billed_rm_dates`.
3. **Bill dịch vụ khác `RM` đã post (`service_bills`, `ServiceId <> 'RM'`)**:
   - Quy chủ sở hữu booking theo thứ tự `RegisterID2 → room2_booking_id → room1_booking_id → RegisterId1`, lấy `COALESCE(sb.TotalAmount0, sb.Amount, 0)`.
   - Lưu `(room_id, service_code, rev_date)` vào `tmp_ra_billed_svc_dates` để chống trùng với các nguồn dự kiến.
4. **Dịch vụ bổ sung chưa lập bill (`booking_room_services` / legacy `SP2102`)**:
   - Lọc phòng đang hoạt động `r.status IN (0, 1)` (không dự kiến cho phòng đã checkout `status = 2`), `brs.deleted_at IS NULL`, `brs.service_bill_id IS NULL`, `UPPER(brs.service_code) <> 'RM'`.
   - **Không chặn `is_posted = 1`** khi `service_bill_id IS NULL` (dữ liệu import từ `SP2102` giữ cờ `is_posted = 1` dù chưa có `service_bill_id`).
   - Phạm vi ngày: `DATE(brs.service_date) BETWEEN LEAST(v_report_date, v_system_date) AND v_report_date` (khớp `func_054`: ngày quá khứ `< v_system_date` chỉ tính bill thực; từ ngày hệ thống trở đi tính đủ dịch vụ bổ sung cho ngày báo cáo và cộng dồn vào `PrevDay` ở ngày kế tiếp).
   - Loại trùng qua `tmp_ra_billed_svc_dates` và ghi lại `(room_id, service_code, rev_date)` vào `tmp_ra_brs_svc_dates`.
5. **Phụ thu ăn sáng trẻ em chưa post (`booking_child_breakfast_details` / legacy `SP2401`, khớp `func_054:531-556`)**:
   - Đọc mã dịch vụ từ `hotel_configs` (`name = 'Booking_BFChildSetServiceId'`, mặc định `'BD'`).
   - Lấy dòng `breakfast = 1 AND is_extra_charge = 1 AND COALESCE(is_free, 0) = 0 AND amount > 0` của `booking_children` (`COALESCE(child_status, 0) IN (0, 1)` và `COALESCE(age_group, '') <> 'baby'`) thuộc phòng `r.status IN (0, 1)` trong khoảng `LEAST(v_report_date, v_system_date) .. v_report_date`.
   - Loại trùng qua cả `tmp_ra_billed_svc_dates` lẫn `tmp_ra_brs_svc_dates` theo mã `v_child_bf_code`.
6. **Giường phụ `EB` fallback (`booking_rooms.extra_bed_qty * extra_bed_rate`, khớp `func_054:475-486`)**:
   - Áp dụng cho phòng `r.status IN (0, 1)` có `extra_bed_qty > 0 AND extra_bed_rate > 0` theo từng đêm lưu trú `ds.dt` trong `tmp_ra_dates` khi chưa có `'EB'` trong cả `tmp_ra_billed_svc_dates` lẫn `tmp_ra_brs_svc_dates`.

## 4. Ánh xạ 8 cột doanh thu, Thanh toán & Quy tắc đếm phòng

### 4.1 8 cột `Các khoản thu trong ngày` (`rev_date = v_report_date`)
| Cột báo cáo | Nhãn hiển thị | Mã dịch vụ (`ServiceId`) |
|---|---|---|
| `RoomToday` | `Tiền phòng` | `RM` |
| `ExtraRoomToday` | `Phụ thu tiền phòng` | `EB, EP, ER, KC, UP, EI, LO` |
| `MinibarToday` | `Minibar` | `MB, MN` |
| `LaundryToday` | `Giặt` | `LA` |
| `BrokenToday` | `Bể vỡ` | `BR, BK` |
| `RestaurantToday` | `Nhà hàng` | `FB` |
| `BreakfastSurchargeToday` | `Phụ thu ăn sáng` | `BD, BF, BC` *(bổ sung `BC` — Ăn sáng buffet trẻ em)* |
| `OtherToday` | `Dịch vụ` | Tất cả mã dịch vụ còn lại |

- `TotalToday` = tổng 8 cột trong ngày.
- `PrevDay` = tổng doanh thu trong `tmp_ra_rev_lines` có `rev_date <> v_report_date` (các ngày trước `v_report_date`).
- `TotalRevenue = TotalToday + PrevDay`.

### 4.2 Nhóm `Phòng đã trả` & `Phòng còn ở`
- Lấy từ `payments` (`COALESCE(edit_flag, 0) = 0`, `deleted_at IS NULL`, `date < v_report_date + 1 ngày`):
  - `Cash` (`TM`): `CA`, `TM` hoặc `payment_group = 1`.
  - `BankTransfer` (`CK`): `BT`, `CD`, `CK` hoặc `payment_group = 2`.
  - `Commission` (`HH`): `HH`.
  - `CityLedger` (`Còn nợ`): `AC` hoặc `payment_group = 4`.
- `InhouseRoom` (`Phòng còn ở`) = `GREATEST(0, TotalRevenue - Cash - BankTransfer - CityLedger - Commission)`.

### 4.3 Quy tắc đếm phòng `COUNT(br.room_number)` (Parity legacy `sp_292`)
- Cột `SP` (`RoomNo` / `RoomCount`) giữ đúng quy tắc `COUNT(br.room_number)` trên các phòng `br.deleted_at IS NULL AND COALESCE(br.status, 0) IN (0, 1, 2, 4, 100)` — chỉ đếm phòng đã gán số phòng (`room_number IS NOT NULL`), bảo toàn parity `100%` với `sp_292`.

## 5. Mốc đối chiếu SSMS, Hiệu năng & Tệp liên quan

- **Mốc đối chiếu SSMS (`ProVistaArmyHotel.dbo.sp_292`)**:
  - `2026-08-01`: `48` dòng, tổng doanh thu **`82,724,169` đ** (khớp 100%).
  - `2026-09-08`: `8` dòng, tổng doanh thu **`18,964,130` đ** (khớp 100%).
  - `2026-09-10`: BK `999` đạt **`11,000,000` đ** (tăng từ `10,650,000` nhờ nhận đủ `350,000` đ `LO` import `SP2102` có `is_posted = 1, service_bill_id IS NULL`), khớp `0` đ lệch với SSMS.
- **Hiệu năng kiểm tải**: ~`450ms` trên `pms_parity_clone_dtx` (`39,004` hóa đơn / `79,465` chi tiết) và ~`163ms` trên `pms_parity_clone_army`.
- **Tệp & Migrations liên quan**:
  - Template: `backend/database/report_templates/revenue_army_reference.php` (`tpl #53`).
  - Migrations: `2026_09_21_180000_create_reception_revenue_army_report.php`, `2026_09_22_160000_fix_revenue_army_template_aliases.php`, `2026_11_27_102000_fix_tc_bc_lt_04_revenue_army_and_departure.php`, `2026_12_17_120000_complete_tc_bc_lt_04_group_b_parity.php`, `2026_12_22_100000_fix_tasks_516_588_595_reports_parity_and_mysql8.php`.
  - Seeder UAT (`pms_hkt1`): `backend/database/testing/seed_uat_516_588_595.php` (3 kịch bản `UAT3R_588_PRE_TODAY`, `UAT3R_588_PRE_EB_FALLBACK`, `UAT3R_588_PRE_DAYUSE`).
  - Evidence legacy: `.codex/docs/doc_baocao/dong_150_bao_cao_doanh_thu_army.md`.
