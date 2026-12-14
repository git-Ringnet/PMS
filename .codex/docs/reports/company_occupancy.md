# Báo cáo công suất công ty và chi tiết công suất công ty

- 2026-12-14: Sửa migration `2026_12_08_014500` khi cài mới DB chi nhánh. `SHOW CREATE PROCEDURE` trên MariaDB 10.4.32 thụt bốn dấu cách trước `READS SQL DATA`. Migration chuẩn hóa thụt lề đó rồi so khớp chữ ký và toàn bộ thân SQL để giữ hai procedure snapshot do `2026_11_26_140000` và `2026_11_26_190000` cài. Đối chiếu chỉ đọc xác nhận cả hai procedure trong DB báo lỗi khớp. Các bản SQL cũ vẫn dùng bản vá hiện có và SQL ngoài hợp đồng vẫn dừng trước khi ghi. Kiểm thử xác nhận chạy lại và rollback giữ nguyên các procedure snapshot.
- Xác minh `db:reset-all --seed-all` trên MariaDB 10.4.32 cô lập. System DB và RBAC seed thành công. Một chi nhánh động và HKT1–HKT4 chạy đủ 354 migration và seed thành công trên mỗi DB.

- 2026-11-26: Người dùng cung cấp SQL Army `sp_078`. Theo phép `NoOfNight` giao khoảng phòng với `@From..@To` trong procedure gốc, migration `2026_11_26_190000` sửa báo cáo chi tiết PMS mới không còn lấy toàn bộ số đêm Booking. DB test: Booking 05–07/09 lọc 05/09 trả 1 đêm, lọc 05–06/09 trả 2 đêm; snapshot 20/08 vẫn 3 dòng. Sau backup đã áp dụng sáu chi nhánh; các phần doanh thu và full name cần output legacy chạy được để nghiệm thu.

- 2026-11-26: Migration `2026_11_26_140000_fix_company_occupancy_system_date_fallback.php` đặt `v_system_date` ban đầu là `NULL` trong đúng hai procedure công suất, để fallback sang `system_date_rolls` khi thiếu `hotel_configs.SystemDate`. DB test cô lập: ngày 05/09/2026 trả 1 dòng/1 đêm/1.400.000 tiền phòng; ngày 05–06/09 trả 2 đêm/2.800.000; dữ liệu snapshot ngày 20/08 vẫn trả 3 dòng. Sau kiểm thử đã chạy trên sáu DB chi nhánh.
- Chưa đối soát trực tiếp `sp_055`/`sp_078`: môi trường legacy thiếu Master DB và demo web lỗi datasource. Không coi fixture mới là bằng chứng đạt 100% legacy.
- Migration `2026_11_26_160000` gắn marker dấu phẩy cho hai template công suất mặc định trên sáu chi nhánh; không đổi routing, bộ lọc hoặc dữ liệu.

## Phạm vi

- Báo cáo tổng hợp: `COMPANY_OCCUPANCY` / `rpt_company_occupancy` / legacy `sp_055`.
- Báo cáo chi tiết: `COMPANY_OCCUPANCY_DETAIL` / `rpt_company_occupancy_detail` / legacy `sp_078`.
- Legacy evidence đã đối chiếu:
  - `dong_167_SalesCompanyReportRoRate_legacy.pdf`: `sp_055`, `typegroup=none`, `BF=true`, ngày 20/08/2026.
  - `function_sql/ProVistaNavyHotel_func_store148.sql`: hàm legacy Navy đã trích xuất.
  - Baseline chấp nhận: 14 công ty, 97 đêm phòng, 221 khách, DT phòng 61.337.000, DT khác 4.995.000, tổng DT 66.332.000.

## Hợp đồng dữ liệu

- `rpt_company_occupancy` giữ 8 tham số: `p_from_date`, `p_to_date`, `p_area`, `p_company`, `p_segment`, `p_user_sale`, `p_group_by`, `p_include_breakfast`.
- `rpt_company_occupancy` không nhận `p_source_code`.
- `rpt_company_occupancy_detail` giữ 7 tham số: `p_from_date`, `p_to_date`, `p_area`, `p_company`, `p_segment`, `p_user_sale`, `p_source_code`.
- Detail vẫn trả đủ 21 trường nghiệp vụ; các alias trình bày (`CompanyCode`, `RowNumber`, `ExtraBedRevenue`, `ChildSurchargeRevenue`) phục vụ layout PDF không thay thế 21 trường chuẩn.
- `Chi nhánh` là context chi nhánh toàn hệ thống, không thêm thành bộ lọc procedure.

## Layout legacy phải giữ

- Summary mặc định: A4 landscape, 11 cột, hai tầng header: `Mã`, `Công Ty`, `Công Suất`, `Đêm Phòng`, `SL Khách`, `Giá Phòng Trung Bình`, `Giá Phòng TB (Không FOC/HU)`, `Doanh Thu Phòng`, `Doanh Thu F&B`, `Doanh Thu Khác`, `Tổng Doanh Thu`.
- Summary có nhóm và bật `Hiển thị chi tiết`: A4 landscape, 14 cột; chèn `Đêm Khách` sau `SL Khách`, `Tiền Phòng (RM)` và `Giá Thêm Giường (EB)` trước `Doanh Thu Phòng`.
- Detail: A4 landscape, 21 cột theo booking/folio: BookingCode, ReferenceCode, công ty, khách, thị trường, nguồn khách, ba ngày, đêm/phòng, RoomNight, GuestNight, hai ADR, ba doanh thu, tổng, loại phòng, quốc tịch.
- `Hiển thị chi tiết` là routing có điều kiện trong cùng tab:
  - Không nhóm: chuyển execution sang `COMPANY_OCCUPANCY_DETAIL` / `rpt_company_occupancy_detail` / `sp_078`.
  - Có nhóm: giữ `COMPANY_OCCUPANCY` / `rpt_company_occupancy` / `sp_055` và render 14 cột.
- Ba switch nhóm giữ đúng tổ hợp legacy: mặc định theo công ty, theo ngày, theo thị trường, theo nguồn khách, ngày + thị trường và ngày + nguồn khách. Thị trường và nguồn khách loại trừ lẫn nhau.
- Ghi chú summary giữ công thức legacy: `Revenue = RM + EB + ER`, `Avg Revenue = Revenue / (Room Nights - HU)`, `Room Nights = Room Sales + FOC + HU`, `% Room Nights = Room Night / Room Available`.
- `ActualADR = SUM(TotalByDate) / SUM(RoomNight)`; `TotalByDate` không cộng EB/ER và không cộng bill Master không có đêm phòng.
- `RackADR = SUM(OriginalTotal) / (SUM(RoomNight) - SUM(FOC) - SUM(HU))`.
- Chỉ tính booking có `registration_statuses.is_availability = 1` (hoặc chưa có mapping trạng thái), loại phòng nội bộ và phòng ảo có mã bắt đầu bằng `0` khỏi dữ liệu và Room Available.

## Panel trái

- `p_company` dùng `companies.id`; giá trị rỗng/`0` là tất cả.
- `p_segment` dùng `markets.id`; giá trị rỗng/`0` là tất cả.
- `p_user_sale` dùng username; `p_area` hiện vẫn dùng giá trị khu vực runtime. Mapping mã khu vực số legacy sang giá trị runtime là `Chưa xác minh`.
- `p_group_by_market` và `p_group_by_source` loại trừ nhau qua `selection_group` metadata.
- `COMPANY_OCCUPANCY_DETAIL` hiển thị dòng chỉ đọc `Chi nhánh` khi user được gán từ hai chi nhánh; giá trị là chi nhánh context hiện hành. Phase 1 không gửi control này vào `sp_078` và không có lựa chọn tổng hợp tất cả chi nhánh.
- Phase 1 chỉ chạy tenant hiện hành qua `X-Branch-Id`; không triển khai `Division=1` / tổng hợp chuỗi.

## Triển khai

- Migration cuối: `backend/database/migrations/2026_11_02_100000_finalize_company_occupancy_legacy_pdf.php`.
- Migration repair idempotent: `backend/database/migrations/2026_11_02_110000_repair_company_occupancy_legacy_pdf.php`.
- Migration eligibility/UI grouping: `backend/database/migrations/2026_11_02_120000_apply_company_occupancy_legacy_eligibility_rules.php`.
- Template summary: `backend/database/report_templates/company_occupancy_reference.php`.
- Template detail: `backend/database/report_templates/company_occupancy_detail_reference.php`.
- UI metadata và chuyển view: `frontend/src/pages/reports/ReportsPage.vue`.
- Migration interaction/template: `backend/database/migrations/2026_11_21_120000_clone_company_occupancy_legacy_interactions.php`.
- Migration procedure hiệu chỉnh: `backend/database/migrations/2026_11_23_140000_harmonize_company_occupancy_runtime_procedures.php`; chỉ tác động connection tenant do migration runner cung cấp.
- Backfill snapshot an toàn: `php artisan reports:backfill-company-occupancy-snapshots --from=YYYY-MM-DD --to=YYYY-MM-DD [--branch=<code|id>]`; mặc định chỉ tạo ngày thiếu, `--force` bắt buộc xác nhận và ghi `activity_logs`.
- Dữ liệu tạm chỉ dùng test fixture: `backend/tests/Fixtures/CompanyOccupancyLegacyPdfFixture.php`; không sửa `CompanyOccupancyRuntimeSeeder`.
- Script SQL chạy trên XAMPP/phpMyAdmin: `backend/database/testing/company_occupancy_xampp_test_data.sql`; có sẵn SETUP, VERIFY và CLEANUP theo prefix `XAMPP_OCC_`.

## Trạng thái và kiểm tra

- Code clone 11/14/21 cột, routing theo group, lookup Thị trường và command backfill snapshot an toàn đã được bổ sung; 13 migration báo cáo đã áp dụng trên sáu tenant.
- PHP lint cho migration, template, adapter và lookup: đạt.
- Frontend `npm run build`: đạt.
- Cần đối soát raw legacy cùng dữ liệu và UAT Preview/PDF/XLSX với dữ liệu thực trên từng tenant trước khi kết luận tương đương 100%.
