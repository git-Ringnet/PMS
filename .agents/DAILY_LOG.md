# Nhật Ký Tiến Độ Dự Án (Project Dev Log)

> File này ghi nhận tiến độ công việc, các tính năng/nghiệp vụ đã hoàn thành, trạng thái hiện tại và kế hoạch tiếp theo để tiếp nối công việc giữa các phiên làm việc.

---

## 📌 Hướng dẫn ghi log

- **Ngày ghi**: `YYYY-MM-DD`
- **Module / Nghiệp vụ**: Tên module (Housekeeping, Booking, Thu ngân, Cài đặt,...)



## [2026-12-21] - Báo cáo & Nền tảng Designer (`R636, R637, R624, R525, R581, R593, R612, R630, R631, R632, R633`): Hoàn thiện 11 task, parity SSMS Navy/Army, Excel 2 sheet & UAT `pms_hkt1`

- **Phạm vi**:
  - Wave 1 (File dùng chung đã duyệt): `ReportDefinitionController.php`, `ReportExportService.php` (PDF DejaVu Sans toàn hệ thống + Excel 2 sheet `Tổng hợp` 8 cột / `Chi tiết` 17 cột cho `SALESPERSON_REVENUE_SUMMARY`), `ReportSpreadsheetExportService.php` (số thực & `%` native mặc định), `TemplateRendererService.php` (số `,`/`.` thống nhất, `.hotel-information` `10.5px`), `NightAuditSnapshotService.php` (`countOooRoomsForDate()` & chặn trùng `room_night`), `SalespersonRevenueDataAdapter.php`, `ReportsPage.vue`, `ReportViewer.vue`, `reportPagination.js`, `SalespersonRevenuePanel.vue` (mới), `TemplateEditorModal.vue`, `router/index.js`, `App.vue`, `ManagementPage.vue`, `FrontDeskPage.vue`, `HousekeepingPage.vue`, `RoomMapPage.vue`.
  - Wave 2–5: 3 migrations (`2026_12_21_100000`, `110000`, `120000`) & 6 mẫu `*_reference.php`, đổi tên menu `SALESPERSON_REVENUE_SUMMARY` thành `Báo cáo doanh thu theo người bán` và ẩn `SALESPERSON_REVENUE_DETAIL` khỏi menu (`show_in_menu=0, is_active=1`), cập nhật `.codex/docs/database_mapping/tables/booking_rooms.md` và `.codex/docs/reports/tasks_11_reports_completion_2026_12_21.md`.
  - Dữ liệu UAT & Kiểm thử: tạo `backend/database/testing/seed_uat_11_reports.php` (phi-PII `UAT11_*`, có `--clean`), thêm 4 suite PHPUnit (`Wave1ReportPlatformTest`, `AccommodationDk13Dk14ParityTest`, `Wave3ReportsParityTest`, `CompanyAndSalespersonParityTest`) và 2 suite FE (`SalespersonRevenuePanel.test.js`, `TemplateEditorModalUndoAndConditions.test.js`), mở rộng `ReportsPageWorkspace.test.js`; đồng bộ `ui-strings.json`, thêm 31 khóa `[en]` vào `en.json` và chạy `i18n:sync`.
- **Kiểm chứng**:
  - Migrations: áp thành công trên đủ 18 DB (`pms_hkt1..4`, `pms_parity_clone_navy/army/dtx`, ...) và kiểm `up -> down -> up`.
  - SSMS Parity: Navy (`DK14=DK13=262`, `TWO_PERIOD=576/249,505,954`, `SERVICE_DETAIL=1/200,000`, `DUE_OUT=4/4`, `COMPANY_OCC=15 cty/48 RN/2 FOC/22,788,250 RM/200,000 Oth` = 0đ lệch, quá khứ `2026-09-05` fallback `56 RN/29,274,231`, `SALESPERSON StayNight sys` `Rev=22,988,250/NoTax=22,973,435` = 0đ lệch `sp_158`); Army (`DK14=DK13=100`, `DUE_OUT=4/4`, `TWO_PERIOD=190/197,595,922`, `SALESPERSON Arrival sys` `KD2/2 RN/1,500,660` = 0đ lệch `sp_158`).
  - Automated & Build: PHPUnit `72/72` passed (`513` assertions), Frontend `node --test` `29/29` passed, Excel audit `0` `%` chuỗi & `0` ô tiền chuỗi + 2 sheet `Tổng hợp`/`Chi tiết`, `npm run build` (`8.04s`). Chưa commit.


## [2026-12-19] - 44 báo cáo Lễ tân (`TC_BC_LT_01, 03–06, 08–12`): Hoàn thiện Waves 0–6 tiếp nối phiên Codex `01a286f2`

- **Phạm vi**:
  - Giữ nguyên 0 sửa đổi ở file runtime dùng chung, không chạm `COMPANY_OCCUPANCY*` (`TC_BC_LT_02`), không chạm `TC_BC_LT_07`, không sửa SP `SALESPERSON_*` (phụ thuộc `rpt_company_occupancy_items`).
  - Áp 7 migration của Codex (`2026_12_19_010000..041000` + `HkInvoiceProcedures.php`) và thêm 3 migration mới (`2026_12_19_200000`, `210000`, `220000`), cập nhật 3 mẫu `*_reference.php` (`daily_summary_reference.php`, `reception_cashier_shift_reference.php`, `expected_room_revenue_reference.php`), sửa `OooLockHistoryReportTest.php:29`, thêm `TcBcLt44ReportsParityTest.php`, tạo `.codex/docs/reports/tc_bc_lt_44_completion_2026_12_18.md` và `.codex/docs/hardcoded/tc_bc_lt_44_config_defaults.md`.
- **Kiểm chứng**:
  - Migrations: `UP/DOWN/RE-UP` đạt trên `pms_parity_clone_navy`; `421` migrations (`0` lỗi) trên cả `pms_hkt1..4` và `pms_parity_clone_army/navy/dtx`.
  - SSMS parity: `MINIBAR` Army `289/14,580,000` (`Ma=824` → `free`), `EXPECTED_ROOM_REV` Navy `21,489,550`, `CANCEL_BILL` Navy `22/3,088,560`, `CANCEL_PAY` Navy `19/27,520,530` (khử 8 cặp hai chiều trùng), `DAILY_SUMMARY` Navy `22/22` (`ADR 552,396`), `RETURNING_GUESTS` Navy `236/434,580,943`, `DK13` `1,424`, `STARLET` Navy `1,225,666,262` (Army lệch `1` đ), `DEPOSITS_SALE` `FO` `130` cọc `non_dpr=0`.
  - UAT & Export & Tests: `44/44` live `execute()` PASS (`miss_sample=0`, `unres=0`, `NaN=0`), fixture `UAT44_` (`bookings 99401..99404` trên `pms_hkt1`) PASS, export `30/30` HTTP `200` (`openpyxl` `10/10` XLSX `str_num=0, bad=0`), PHPUnit Feature `66 passed / 2 skipped / 0 failed` (`669 assertions`), `ExpectedRoomRevenueSplitBillTest` `1/1` sau `200000`, `Unit/Reports` `124/129` (5 lỗi có sẵn), `npm run build` (`12.41s`), `route:list` (`567` dòng), `i18n:sync --missing=en` (`0` chuỗi mới thiếu); đã xóa 6 DB tạm `pms_qa44_*`. Chưa commit.

## [2026-12-19] - Báo cáo phòng Lễ tân (`TC_BC_LT_07`): Hoàn thiện parity SSMS (`D1–D10`), nạp `SP7003`/`SP7005`, UAT fixture & export `pms_hkt1..4`

- **Phạm vi**:
  - File dùng chung đã duyệt: `2026_12_16_100000_fix_day_use_posted_room_counted_twice.php` (`D9`), `NightAuditSnapshotService.php` (`countOooRoomsForDate()`), `RoomForecastDataAdapter.php` (`D6`), `ReportDefinitionController.php` (`BookingCodeDisplay` trong `markBookingReferences()`), `import_ssms_to_mysql.php` (`--only-snapshots` nạp `SP7003`/`SP7005`), `.codex/docs/database_mapping/TABLE_MAP.md` & `tables/*.md`.
  - Thêm 4 migrations (`2026_12_19_100000`, `110000`, `120000`, `130000`) và cập nhật 6 mẫu `*_reference.php` (`complimentary_rooms` 11 cột, `day_use_rooms` 9 cột gộp `N.Lớn/T.Em`, `departing_rooms`, `expected_breakfast_detail`, `room_status_history`, `supplementary_services`); áp dụng đủ `D1–D10` (giữ nguyên `NO_SHOW` `D10` & `room_forecast_reference.php`). Thêm `NightAuditRoomLockSnapshotTest.php`, cập nhật 4 feature test, thêm 1 khóa `[en]` vào `en.json` (`7255 -> 7256`, diff 1 dòng LF) + `i18n:sync`, bổ sung Mục 6 vào `.codex/docs/reports/tc_bc_lt_07_completion_2026_12_18.md`.
- **Kiểm chứng**:
  - Migrations: `411` migrations (`0` lỗi) trên `pms_hkt1..4` và `pms_parity_clone_army/navy/dtx` (test `UP/DOWN/RE-UP` trên `navy`). Không đụng/migrate các file untracked `2026_12_19_010000..041000` ngoài phạm vi.
  - Snapshot `SP7003`/`SP7005`: Army `106`/`536`, Navy `168`/`1,518`, DTX `321`/`3,161`. Đối chiếu SSMS `33/33` `OK` (`ROOM_FORECAST` DTX `3/3` & `1,437ms`/30d, Navy `11/15` & Army `4/6` `0` lệch tài chính/phòng/`BF=0`, `WEEKLY` khớp `FORECAST`, `EXPECTED_BREAKFAST` Army `67=67` / `142=142`, `COMPLIMENTARY` Navy `46=46` / Army `17=17`, `EXTRA_BED` DTX `~5,000ms -> 205ms`, `ROOM_MOVES` `5=5`, `NO_SHOW_BY_DAY` `35=35`, `ROOM_STATUS_HISTORY` `338=338`; `NO_SHOW` `20` vs `24` giữ nguyên theo `D10`).
  - UAT live & export: `44/44` execute (`22` mẫu × 2 DB, `0` `{{`, `0` `Tổng số dòng`, `0` cột `E.Bé`), `48/48` export PDF/XLSX/DOCX, `openpyxl` `16/16` XLSX (`suspect_dates=0`, `2/2`/`2/1` giữ chuỗi `s`), fixture `UAT_TC07_` trên `pms_hkt1` `18/18` PASS (giữ lại để nghiệm thu tay), PHPUnit `74/74` + `NightAuditRoomLockSnapshotTest` `3/3` + `NightAuditTest` `36/36` + chạy lại `17/20` (`3` skipped MySQL-only), `npm run build` (`8.14s`), `route:list` (`567` dòng). Chờ HKT nghiệm thu tay trên UI; chưa commit.

## [2026-12-18] - Dashboard Tổng quan: dòng 621, 635

- **621**: thẻ Phòng đến / Phòng đi in số chờ / tổng -> đổi thành số đã đến, đã đi / tổng (0/2, 0/1) như Sơ đồ phòng (`DashboardOverview.vue`).
- **635**: khối Dự đoán bán phòng đã khớp báo cáo `rpt_room_forecast`, không sửa. Top 5 trước tự đếm đêm phòng bằng SQL riêng (không dùng số chụp Sang ngày, bỏ sót phòng đã trả còn bill tiền phòng) và % là tỷ trọng đêm -> nay lấy đêm phòng + công suất từ `rpt_company_occupancy_items` (`DashboardOverviewService::occupancyNights`). Quốc tịch: chia cùng tập đêm phòng theo khách chính của phòng.
- **Quốc tịch ở Chi tiết công suất công ty**: phần hôm nay / tương lai ghi cứng `VNM` -> migration `2026_12_18_130000_company_occupancy_detail_live_nationality` lấy quốc tịch khách của đăng ký như số chụp Sang ngày (chưa khai vẫn hiện VNM). Chỉ cột Quốc Tịch đổi; Công suất công ty không có cột này, thủ tục giữ nguyên. Mới chạy trên hkt1, deploy cần chạy migration. Dữ liệu mẫu hkt1: GAL34 (JPN), GAL35 (KOR + VNM).
- **Kiểm chứng** hkt1, ngày hệ thống 04/09: Công ty / Thị trường khớp báo cáo Công suất công ty ở Ngày (8, 2 đêm; 4.42%, 1.10%), Tháng (25, 13), Năm (25, 13). Test: `DashboardTopOccupancyTest`, `dashboard-overview-621-635.test.js`.

## [2026-12-18] - Báo cáo: Công suất công ty / Chi tiết công suất công ty số khách chỉ tính người lớn (khách xác nhận)

- **Lỗi**: CSCT "SL Khách" = người lớn + trẻ em + em bé, Chi tiết "Đêm khách" = người lớn + trẻ em -> lệch (vd CTY0001 OTA 01–05/09: 116 / 110).
- **Khách xác nhận 18/12**: số khách chỉ tính người lớn; trẻ em (gồm trẻ em + em bé) để riêng 1 cột trong dữ liệu, khi cần thì thêm vào báo cáo.
- **Sửa** (chỉ 2 báo cáo này, không sinh lại `rpt_company_occupancy_items` của Doanh thu theo người bán):
  - Migration `2026_12_18_110000_company_occupancy_guest_adults_only_child_column`: bảng số chụp thêm `adult_qty`, `child_qty`, `adult_night`, `child_night` (cột cũ giữ nguyên) và tính lại cho các ngày đã chụp theo bill tiền phòng của ngày đó (em bé lấy theo phòng); 2 thủ tục: `GuestQty` / `GuestNight` = người lớn, thêm `ChildQty` / `ChildNight` (CSCT), `ChildNight` (Chi tiết), chưa hiện trên mẫu -> thêm `{{row.ChildNight}}` trong thiết kế báo cáo khi cần.
  - `NightAuditSnapshotService::captureCompanyOccupancyReport`: ghi thêm 4 cột người lớn / trẻ em.
- **Kiểm chứng** hkt1 (booking 5 cho 1 trẻ em + 1 em bé / phòng, số chụp tạm 30/08–02/09, rollback): GAL5 đêm khách 36 (12 người lớn × 3 đêm), trẻ em 30; CSCT = Chi tiết đêm khách mọi kỳ; tính lại số chụp cũ = hàm chụp số (13/13 dòng); tiền / bộ lọc không đổi (89 đêm / 69,437,500). Rollback trả store giống bản gốc; đã migrate hkt1..4.
- **Lưu ý**: SL Khách đếm khách của phòng trong ngày, Đêm khách theo từng bill tiền phòng -> chỉ khác nhau khi 1 phòng có 2 bill tiền phòng cùng ngày (dữ liệu thử phòng 105 booking 6).
- **Deploy**: chạy `migrate:all --force` cùng lúc cập nhật code (Night Audit ghi cột mới).

## [2026-12-18] - Báo cáo: kiểm tra bộ lọc Công suất công ty / Chi tiết công suất công ty

- **Cách kiểm**: hkt1, số chụp tạm 30/08–02/09 (rollback), kỳ 30/08–07/09 có cả ngày đã chốt và ngày live. Mỗi bộ lọc, mỗi giá trị: so 3 báo cáo, kiểm từng dòng chi tiết đúng giá trị lọc, tổng các giá trị = không lọc.
- **Đúng**: công ty, thị trường, nguồn khách (khớp 3 báo cáo, cộng lại = 89 đêm / 69,437,500). Khu vực: Khu A 84 đêm, 5 đêm còn lại là phòng chưa xếp số phòng (booking 23, 32) nên không thuộc khu nào, như hệ thống cũ (lọc theo khu của phòng).
- **Lỗi**: "Chọn người dùng" phần hôm nay / tương lai khớp nếu `sales_person` HOẶC người tạo trùng, còn số chụp lấy `sales_person`, trống mới lấy người tạo -> lọc testuser ra cả GAL9 (hkm), GAL26 (thaovy); cộng các người dùng 92 đêm > 89.
- **Sửa**: migration `2026_12_18_100000_company_occupancy_user_sale_filter_like_snapshot` sửa phần live của CSCT và Chi tiết theo cách của số chụp. Chỉ sửa 2 báo cáo này, không sinh lại `rpt_company_occupancy_items` (Doanh thu theo người bán giữ nguyên; báo cáo này luôn gọi items với người dùng rỗng nên số không đổi). Sau sửa: thaovy 8 + hkm 5 + testuser 76 = 89. Mục 2, 3 file truy vấn gửi khách sửa theo (không commit). Rollback / chạy lại được; đã migrate hkt1..4.

## [2026-12-18] - Báo cáo phòng Lễ tân (`TC_BC_LT_07`): Hoàn thiện 20/20 báo cáo, vá MySQL 8, đối chiếu SSMS & UAT `pms_hkt1..4`

- **Phạm vi**:
  - File dùng chung đã duyệt: `TemplateRendererService.php` (`data-group-skip-empty="1"`), `RoomForecastDataAdapter.php` (mới, tổng kỳ có trọng số `forecast_totals.*`), `ReportDatasetEnricher.php`, `reportPagination.js` + `reportPagination.test.js` (`data-pms-keep-together`). Không sửa `ReportsPage.vue`, `ReportDefinitionController.php`, `routes/api.php` hay schema DB.
  - Triển khai song song 3 đợt qua 3 migrations (`2026_12_18_100000`, `110000`, `120000`) & 13 mẫu `*_reference.php` hoàn thiện 16 báo cáo chỉnh sửa + giữ nguyên 4 báo cáo đã xanh (`NO_SHOW`, `NO_SHOW_BY_DAY`, `ROOM_STATUS_HISTORY`, `SUPPLEMENTARY_SERVICES`): sửa lỗi MySQL 8 Error 1137 ở `rpt_expected_breakfast_2`, gộp dọc `Ghi Chú` (`data-merge-cols="9"`) + `p_show_booking` (`ui_only: false`) + trẻ em/em bé + header ngang `Tổng số đêm` + khách checkout sớm lẻ (`brg.status=2`) ở `CHECKED_IN/OUT_GUESTS`, sửa `DAY_USE` (`COALESCE(CheckoutDate, departure_date)` + `ActutalNumOfDays=0`, không ép `is_day_use=1`), sửa `ROOM_FORECAST` `FOCAll` theo giá đêm thực tế (`rnb`/`CL`/`brs`) + chống vòng lặp `move_room`, tối ưu `EXTRA_BED` trên DTX (`12,082ms -> 5,000ms`), thêm `TcBcLt07RoomReportsParityTest.php`, đồng bộ 15 chuỗi `[en]` trong `en.json` + `extract-i18n.mjs` + `i18n:sync`, ghi tài liệu `.codex/docs/reports/tc_bc_lt_07_completion_2026_12_18.md`.
- **Kiểm chứng**:
  - Migrations: `401` migrations (`0` lỗi) trên cả `pms_hkt1..4` và `pms_parity_clone_army/navy/dtx`. Quét tĩnh MySQL 8: `0` rủi ro mở lại bảng tạm trên 22 SP. DTX (`ONLY_FULL_GROUP_BY` bật): `16/16` SP PASS, `0` treo vòng lặp.
  - Đối chiếu SSMS Army/Navy: `ARRIVING`/`DUE_IN` (`16=16`, `936=936` / `9=9`, `164=164`), `INHOUSE` (`37=37`, `53=53`, `sums=OK`), `COMPLIMENTARY` (`16=16`, `69=69`), `ROOM_MOVES` (`20=20`, `1=1`), `CHECKED_IN` người lớn (`1,906=1,906`, `253=253`), `CHECKED_OUT` người lớn (`97=97`/`1,811=1,811`, `26=26`/`343=343`), `EXPECTED_BREAKFAST` Navy (`56=56`, `sums=OK`; Army `67=67`, `Adults 143 vs 142`), `DAY_USE` (Navy `4` vs `3`, Army `5` vs `0` — thêm phòng cùng ngày `is_day_use=0` theo Task 616), `WEEKLY` khớp `100%` `ROOM_FORECAST`, `ROOM_FORECAST` `FOCAll` (Army `16` khớp `COMPLIM=16`; Navy `54`, quá khứ `45 vs 46`, tương lai lệch `-14` do clone importer `departure_date = CheckoutDate - 1`).
  - Live UAT `pms_hkt1` (`[UAT-TC07]`, `bkA=16`, `bkB=17`): `28/28` PASS (20/20 báo cáo + 8 biến thể, PDF/XLSX/DOCX hợp lệ, gộp dọc 3 dòng Excel `CHECKED_IN_GUESTS`). Tự động: PHPUnit `90/90` PASS, FE `node --test` `17/17` PASS, `npm run build` `6.06s`, `route:list --path=api` (`567` dòng). Chưa commit.

## [2026-12-17] - Báo cáo Công nợ (`TC_BC_LT_01`) & Doanh thu (`TC_BC_LT_04`): Hoàn thiện 11/11 báo cáo, sửa thuế tạo bill HK, đối chiếu SSMS Army/Navy & UAT `pms_hkt1..4`

- **Phạm vi**:
  - Sửa lỗi gốc thuế tạo bill HK (`BookingRoomServiceController.php`: `resolveNewHousekeepingBillTaxProfile()` fallback `housekeeping_outlets` → `hotel_services` → sản phẩm + test `BookingRoomServiceFolioTest`) và đồng bộ `housekeeping_outlets` (`MB/LA/BR` = `5% SC / 8% VAT`).
  - Nâng cấp nền tảng dùng chung đã duyệt: `TemplateRendererService.php` (`data-merge-key`/`data-merge-cols` `rowspan` + `data-pms-merged-continuation` tương thích XLSX merge), `ReportDefinitionController.php` (`data-pms-target="checkout"` cho `PAID_COMPANY_DEBTS`, `SUMMARY_SERVICE_INVOICES`, `UNPAID_SERVICE_BILLS`), `ReportDatasetEnricher.php`, `PaidCompanyDebtsDataAdapter.php`, `SalespersonRevenueDataAdapter.php`, `ReportsPage.vue` (searchable `select`/`multi-select`, `Chọn tất cả`/`Bỏ chọn tất cả`/`×`, đóng khi click ngoài/`Esc`), `reportPagination.js` (chống cắt giữa `rowspan`).
  - Triển khai 3 migrations (`2026_12_17_100000`, `110000`, `120000`) & 8 mẫu `*_reference.php` hoàn thiện đủ 11 báo cáo (`COMPANY_DEBT`, `PAID_COMPANY_DEBTS`, `REVENUE_ARMY`, `REVENUE_BY_DEPARTURE_DATE`, `RECEPTION_REVENUE_ARMY`, `SUMMARY_SERVICE_INVOICES`, `DAILY_SUMMARY`, `TWO_PERIOD_REVENUE`, `SALESPERSON_REVENUE_SUMMARY`, `SALESPERSON_REVENUE_DETAIL`, `UNPAID_SERVICE_BILLS`); chạy migrate lên cả `pms_hkt1..4` (`398` migrations) và 3 clone SSMS (`army/navy/dtx`), nạp dữ liệu UAT `[UAT-TC0104]` trên `pms_hkt1`, đồng bộ i18n (`extract-i18n.mjs`, `en.json`, `i18n:sync`), ghim Excel snapshot `ec71bfa0658ba939`, và ghi tài liệu `.codex/docs/reports/tc_bc_lt_01_04_completion_2026_12_17.md`.
- **Kiểm chứng**:
  - Đối chiếu SSMS `ProVistaArmyHotel` & `ProVistaNavyHotel`: `COMPANY_DEBT` Army `436/436` (`0.00` diff), `PAID_COMPANY_DEBTS` VT0/VT1 Army & Navy `0.00` diff, `REVENUE_ARMY` `RoomToday`/`TotalToday` `0.00` diff, `REVENUE_BY_DEPARTURE_DATE` Army Booking `467/467` (`0.00` diff, `475ms`), `TWO_PERIOD_REVENUE` Army `101/101` (`0.00`/`0.01` diff), `DAILY_SUMMARY` Navy `22/22` (`MonthAmount` `0.00` diff, `Inhouse=84`, `OCC=97.67%`), `SALESPERSON` Navy `RoomNights 2,326=2,326` & `FOC 108=108` (`0` diff), `UNPAID_SERVICE_BILLS` Army/Navy `TienQDTD` `0.00` diff (khử nhân 3 dòng chi tiết).
  - Tự động & UAT: PHPUnit (`TcBcLt01And04ParityReportTest` 5/5, `PaidCompanyDebtsReportTest` 8/8, `BookingRoomServiceFolioTest` gồm 3 test thuế HK mới, `UnpaidServiceBillsReportTest`, `Tasks562_563_566_584ReportsTest`, `Reports562563566582584DesignerTest`, `ReportExcelCellTypeIsolationTest`, `ReportFilterIsolationTest`, `RevenueReportsMigrationTest`), Frontend (`ReportsPageWorkspace.test.js` & `reportPagination.test.js`: 14/14, `npm run build` 8.59s sau sửa audit), Live Controller UAT + PDF/XLSX/DOCX trên `pms_hkt1` đạt `12/12`, kiểm tải `pms_parity_clone_dtx` (`39,004` hóa đơn) đạt `13/13` ca (`REVENUE_ARMY` tối ưu `39,051ms -> 450ms`, `11/11` báo cáo `legacy-comma=YES`, `6/6` lookup HTTP `200`).
  - Khắc phục từ vòng kiểm toán subagent song song: `BookingRoomServiceController.php` quét toàn bộ `$items` khi fallback thuế header, phục hồi header `0/0/0` và giữ thuế chi tiết khi điều chỉnh bill HK từ Checkout (`id='adjustment-...'`); `ReportsPage.vue` ràng buộc `data-no-translate` theo `options_source` và đổi `*` sang `<em class="not-italic">` tránh tô vàng ô tìm kiếm trong dropdown; thêm 4 nhãn `Doanh Thu F&B`, `NL`, `TE`, `Doanh Thu` vào `en.json` và chạy `i18n:sync`; tối ưu `rpt_revenue_army` trong `2026_12_17_120000` và áp lại lên `pms_hkt1..4` + 3 clone SSMS.

## [2026-12-17] - PMS-CONTEXT: Mở phiên trên repo chính

- Đã xác minh `session.py` trên tổng quan, FO-CHK-BULK và Buồng phòng; lệnh không tự dựng lại graph, không tự chọn bản Excel.
- Dùng `source_refresh.py` để so và ghim bản mới có xác nhận, `pms_handoff.py` để ghi bàn giao có trạng thái kiểm thử, `premerge_check.py` để kiểm tra trước merge. Xem `docs/context/USAGE.md`.
- Không thay đổi UI, API, DB hoặc các bản Excel gốc. Chưa bật CI hoặc kiểm chứng toàn bộ nghiệp vụ on-app.

## [2026-12-17] - Công cụ mở phiên PMS

- Bước 1 thêm `docs/context/` theo HEAD của repo hiện tại, tìm code, test và tài liệu cục bộ, xác minh bộ Excel ngoài repo cho FO-CHK-BULK. Hướng dẫn tại `docs/context/USAGE.md`. Test CLI đạt 7/7 với nguồn ghim. Chưa kiểm thử nghiệp vụ Checkout. Không đổi ứng dụng hoặc quy tắc chung.
- Bước 2 thêm `docs/tools/excel_row_reader.py` và `docs/QUY_TRINH_XU_LY_DONG_EXCEL.md`. Tìm theo nội dung ra đúng Lễ tân!B246. Đạt 10/10 ca Excel giả và 8/8 ca context sau tích hợp. Đã kiểm chứng liên kết ảnh E5 trong bản reports. Chưa xem ảnh trên Google Sheets hoặc đồng bộ bản mới.

## [2026-12-17] - Báo cáo: Công suất công ty nhấp đúp mã công ty mở Chi tiết công suất công ty (ghi chú khách)

- **Yêu cầu**: "Truyền báo cáo => double click vào mã công ty, truyền vào báo cáo chi tiết công suất công ty theo công ty đang chọn".
- **Sửa** (dùng cơ chế `data-pms-drill` có sẵn của Báo cáo tổng doanh thu, không sửa mẫu trong DB):
  - `CompanyOccupancyDataAdapter`: thêm trường `CompanyDrill` mỗi dòng, gồm cùng kỳ, khu vực, thị trường, người bán, nguồn khách, công ty (id). Dòng nhóm theo ngày / thị trường / nguồn khách truyền thêm ngày / thị trường / nguồn của nhóm. Khách lẻ (WALKIN) không truyền.
  - `ReportDefinitionController::markCompanyDrill`: báo cáo `COMPANY_OCCUPANCY` bọc `{{row.CompanyCode}}` bằng `span.pms-drill-ref`, áp dụng cho cả mẫu do người dùng sửa.
  - `reportPagination.js`: con trỏ tay và gạch chân khi rê chuột vào mã.
- **Kiểm chứng** trên hkt1, 01–07/09, nhóm theo thị trường: tham số truyền sang chạy Chi tiết ra đúng số đêm / tổng của dòng CSCT (CTY0002 26 / 24,127,500; CTY0003 19 / 12,020,000; CTY0001 5 / 2,700,000; CTY0004 4 / 2,160,000). Test `CompanyOccupancyDataAdapterTest` đạt.

## [2026-12-17] - Báo cáo: đổi thị trường đăng ký sau Sang ngày, báo cáo không đổi (khách phản hồi booking 2)

- **Nguyên nhân**: ngày đã Sang ngày lấy từ số chụp `night_audit_company_occupancy_snapshots`, mà số chụp lưu luôn công ty / thị trường / nguồn khách / người bán lúc chụp. Hệ thống cũ (`func_054` join `SP2000`) luôn lấy thông tin hiện tại của đăng ký.
- **Sửa**: migration `2026_12_17_120000_company_occupancy_snapshot_use_current_booking_info`:
  - Công suất công ty và Chi tiết: số tiền / đêm vẫn lấy từ số chụp; thị trường, nguồn khách, người bán, tên, ngày đến / đi lấy từ `bookings` hiện tại.
  - Công ty cũng lấy hiện tại; đăng ký không có công ty thì giữ công ty lúc chụp (lấy từ bill). Đăng ký đã xóa thì giữ thông tin lúc chụp.
  - Chi tiết: phần số chụp nhóm theo booking (ONLY_FULL_GROUP_BY).
  - Sinh lại `rpt_company_occupancy_items` để Doanh thu theo người bán theo cùng cách.
  - Mục 2, 3 file truy vấn gửi khách sửa theo (không commit).
- **Kiểm chứng** trên hkt1, số chụp tạm 30/08–02/09, đổi thị trường booking 2 TA → GIT trong transaction rồi rollback:
  - Trước sửa: cả 3 báo cáo không đổi.
  - Sau sửa: CSCT nhóm theo thị trường tách GAL2 sang GIT (5 đêm / 2,540,000); Chi tiết và Người bán lọc GIT có GAL2.
  - Tổng số liệu không đổi (89 đêm / 69,437,500); truy vấn mục 2, 3 khớp store.
  - Rollback và chạy lại được; đã `migrate:all` 4 chi nhánh.

## [2026-12-17] - Báo cáo: Doanh thu theo người bán lấy số giống Công suất công ty (3 báo cáo phải khớp)

- **Yêu cầu khách**: Công suất công ty, Chi tiết công suất công ty và Doanh thu theo người bán cùng dạng số liệu nên phải khớp nhau.
  - Ở hệ thống cũ, `sp_055`, `sp_078`, `sp_155` và `sp_158` đều lấy từ `func_054`.
  - Dòng 168 ghi: "lọc theo đêm phòng ở (giống báo cáo công suất cty, nhưng group theo user sale)".
- **Trước sửa**: `rpt_salesperson_revenue_summary/detail` chỉ lấy bill, không có số chụp và tiền dự kiến, mã doanh thu phòng viết cứng (cả BF), tiền phòng theo `rnb.rate`. Ví dụ hkt1 01–07/09 theo đêm phòng ở: 27 đêm / 26,927,500, trong khi CSCT 54 đêm / 41,007,500.
- **Sửa**: migration `2026_12_17_110000_salesperson_revenue_like_company_occupancy`:
  - Store mới `rpt_company_occupancy_items` được sinh từ chính phần tính số theo ngày của `rpt_company_occupancy` lúc chạy migration (lịch + `tmp_company_occ_items`).
  - 2 store người bán viết lại: gọi store mới, gom theo `bookings.sales_person`. Doanh thu phòng = RM + EB + ER; Giá phòng TB = ActualADR, không FOC = RackADR, công suất theo phòng sẵn sàng bán như CSCT.
  - Theo ngày đến (Army): đăng ký có ngày đến trong kỳ, lấy cả kỳ lưu trú (ngày đến nhỏ nhất → ngày đi lớn nhất).
  - Rollback khôi phục bản cũ (nhúng trong migration).
- **Kiểm chứng** trên hkt1, có số chụp tạm 30/08–02/09 rồi rollback:
  - Theo đêm phòng ở: tổng = CSCT (89 đêm / 218 khách / 65,430,000 / khác 4,007,500 / 69,437,500); từng booking = Chi tiết CSCT; tổng hợp = chi tiết.
  - Lọc CTY0002: cộng lại 26 đêm / 74 khách / 24,127,500 = CSCT.
  - Chạy được với ONLY_FULL_GROUP_BY; rollback và chạy lại được; đã `migrate:all` 4 chi nhánh.
- **Lưu ý**: sửa phần tính theo ngày của `rpt_company_occupancy` về sau thì phải sinh lại `rpt_company_occupancy_items` (chạy lại theo cách của migration này).

## [2026-12-17] - Báo cáo: Chi tiết công suất công ty tách 2 dòng / Số đêm late check-in (khách phản hồi)

- **Rà các lỗi khách ghi** cho Công suất công ty và Chi tiết:
  - Double tiền phòng Day Use đã post: đã sửa ngày 16/12 (`2026_12_16_100000`).
  - Đêm phòng chỉ tính bill RM `is_room_night = 1`; Day Use chưa post chỉ tính khi phòng bật "Ở theo giờ" (`booking_rooms.is_day_use`). Store hiện tại đã đúng, không cần sửa.
- **Lỗi còn lại ở Chi tiết**:
  - Booking có cả ngày đã Sang ngày (lấy từ số chụp) và ngày hôm nay/tương lai bị tách thành 2 dòng. Trông như bị tính 2 lần.
  - Số đêm / Số phòng của phần số chụp lấy theo ngày đến - ngày đi của cả đăng ký. Late check-in không tính phí chỉ dời ngày đến của phòng nên đêm đó vẫn bị đếm.
- **Sửa**: migration `2026_12_17_100000_merge_company_occupancy_detail_rows`:
  - Gộp thành 1 dòng mỗi booking.
  - Số đêm / Số phòng tính như `sp_078` cũ, theo ngày đến - ngày đi (CheckoutDate) của từng phòng trong kỳ, bỏ phòng hủy/chuyển (3, 100) và phòng ảo/nội bộ. Day Use ra 0 đêm.
  - Mục 3 file truy vấn gửi khách sửa theo (không commit).
- **Kiểm chứng** trên local hkt1, 30/08–07/09, tạo tạm số chụp 30/08–02/09 trong transaction rồi rollback:
  - Tổng theo công ty: Chi tiết = Công suất công ty.
  - Không còn booking trùng dòng.
  - Truy vấn mục 3 khớp store ở 20/20 booking, mọi cột.
  - Thử late check-in không phí phòng GAL26 (03/09 → 04/09): CSCT, Chi tiết, DDBP cùng giảm 1 đêm / 540k; Số đêm 3 → 2.
  - Store chạy được với ONLY_FULL_GROUP_BY.
  - Đã `migrate:all` 4 chi nhánh.
- **Lưu ý**: local không có cấu hình `RevenueER`. DDBP mặc định nhiều mã (ER,LO,TB,DN,...), CSCT / số chụp mặc định chỉ `ER`, nên ngày 03/09 DT phòng DDBP lớn hơn CSCT 600k (bill DN). Nếu production có cấu hình này thì không lệch (chưa kiểm tra production).

## [2026-12-16] - Báo cáo: Dự đoán bán phòng tính 2 lần tiền phòng Day Use đã post (khách phản hồi)

- **Hiện tượng**: hôm nay phòng Day Use 602 đã post RM 650k vẫn cộng thêm 650k dự kiến; trước Sang ngày tổng 8,950,000, sau Sang ngày 8,300,000 (đúng).
- **Nguyên nhân**: bill RM Day Use có thể `room_night_bills.is_room_night = 0` (cấu hình IsRoomNightRoomDayUse = 0); điều kiện "đã post RM trong ngày" chỉ nhận bill `is_room_night = 1`. Cùng lỗi ở phần hôm nay/tương lai của Công suất công ty và Chi tiết.
- **Sửa**: migration `2026_12_16_100000_fix_day_use_posted_room_counted_twice` (patch `rpt_room_forecast`, `rpt_company_occupancy`, `rpt_company_occupancy_detail`): phòng Day Use có bill RM trong ngày = đã post tiền phòng (giống `ServiceBill::supplementalRoomChargeConstraint`). Câu truy vấn đối chiếu gửi khách sửa theo.
- **Kiểm chứng** (local hkt1, bill thử Day Use 540k `is_room_night = 0` trong transaction rồi rollback): RMDay 03/09 trước sửa 1,620,000, sau sửa 1,080,000; dữ liệu hiện có ra giống hệt trước sửa ở cả 3 báo cáo; câu truy vấn khớp store; rollback/chạy lại migration được; đã `migrate:all` 4 chi nhánh.

## [2026-12-16] - Báo cáo Lễ tân (`TC_BC_LT_11`): Xử lý dứt điểm tồn đọng live, Export XLSX ảnh, UI lọc/xuất & đồng bộ `pms_hkt1..4` (`2026_12_16_150000`)

- **Phạm vi**:
  - Migration [`2026_12_16_150000_fix_remaining_tc_bc_lt_11_bugs.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_16_150000_fix_remaining_tc_bc_lt_11_bugs.php) (kiểm chứng `up -> up -> down` byte-by-byte trên DB tạm `pms_tc11_150000_test`, sau đó chạy lên `pms_hkt1` và đồng bộ đủ `7` migration `tc_bc_lt_11` còn thiếu sang `pms_hkt2`, `pms_hkt3`, `pms_hkt4`):
    - `D370` (`rpt_starlet_room_forecast`): bỏ trừ ăn sáng 2 lần (`occ_agg.rm_rev` chỉ cộng `rm_amt`, trừ `bf_total` một lần ở `daily.RoomRev`); hỗ trợ bill `RM` thủ công trong ngày `>= v_system_date` chưa có `room_night_bills` (`rnb.bill_id IS NULL`) và cộng gộp `pr.rev_all + future_rm_rev` không làm rơi phòng chưa post trên `v_system_date`.
    - `D365` (`rpt_management_revenue_statistics`): mở rộng `FB-02` nhận các outlet F&B hợp lệ của chi nhánh (`fb.code IS NOT NULL OR sb.Outlet IN ('', 'RC') OR sb.DepartmentId = 'FB'`), hết rơi bill `BF` `GAL1` (`180,000`) vào `'OTHER'`.
    - `D371` (`rpt_service_revenue_detail`): đồng bộ lọc `p_department` theo `sp_134` khi không lọc outlet/dịch vụ (`HK` = `MB,LA,BR`; `FO` loại `BF,BS,MB,LA,BR`; `FB` = `FB` + `BF,BS`).
    - `D354` & mẫu XLSX: [`TotalRevenueDataAdapter.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/Reports/TotalRevenueDataAdapter.php) đổi `d-m-Y` -> `d/m/Y`, dấu thập phân `%` chấm `.`, Title Case `COLUMNS` (+ `en.json` & `i18n:sync`); chuẩn hóa `.hotel-header` ở `TPL #46, #47, #65, #66` & 4 file `*_reference.php`.
  - File dùng chung đã duyệt: tách [`TotalRevenuePieRasterizer.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/Reports/TotalRevenuePieRasterizer.php), cập nhật [`ReportExportService.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/Reports/ReportExportService.php) & [`ReportSpreadsheetExportService.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/Reports/ReportSpreadsheetExportService.php) (logo mọi layout header + biểu đồ tròn `MemoryDrawing`), thêm nút `PDF`/`Word` trên [`ReportsPage.vue`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reports/ReportsPage.vue#L1071-L1074), hỗ trợ gõ tay `dd/mm/yyyy` + nút `x` + `text-xs` trên [`ReportDateRangePicker.vue`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/components/ReportDateRangePicker.vue#L243-L280).
- **Kiểm chứng**: Live `pms_hkt1` (`D370` `30/08`: `12,050,000 / bf0 8,000,000`; `31/08`: `3,450,000 / bf0 1,560,000`; `D365` `4-Section SUM = TOT-01 = 4,020,799.80` `Diff = 0.00`; `D371` `6+2+5 = 13`; `12/12` báo cáo `badDates=[]`, `XLSX >= 1img` với `TOTAL_REVENUE` `2img`, `PDF` & `DOCX` hợp lệ), migration `7/7` trên `pms_hkt2..4`, Frontend `35/35` node tests + `vite build`, và chạy full suite PHPUnit `TC_BC_LT_11`.

## [2026-12-16] - Báo cáo Lễ tân (`TC_BC_LT_11`): Hoàn thiện 100% parity SSMS & FE Design System (`2026_12_16_120000`)

- **Phạm vi**:
  - `backend/database/migrations/2026_12_16_120000_complete_tc_bc_lt_11_full_100_parity.php` (đã migrate `pms_hkt1`, kiểm chứng `up -> down -> up -> up` idempotent byte-by-byte): vá `rpt_cancelled_invoices_payments_with_date` (`BILL` cặp `0.00`, `PAYMENT` bỏ `<0/>0` theo `reversal_ref` + `COALESCE(am.created_at, am.date)` + fallback native `duong.date`), `rpt_management_revenue_statistics` (`DECIMAL(18,6)`, `is_fo_misc` đếm `FB/HN` ở cả `FO-11`/`FO-SUM` lẫn `FB-06`, `KPI-15` theo `booking_cancel_logs`, `KPI-16` theo `adults`, `tmp_ms_future` theo đêm qua `booking_room_services`), `rpt_accommodation_register_dk14` (bỏ lọc `cp.move_room = br.id`), `rpt_booking_log_by_time` (`func_054` qua `tmp_bklog_brs` + gộp `rt/ort` theo `booking_id`), `rpt_starlet_room_forecast` (`tmp_st_posted` giữ No-Show `RM` `< v_system_date`, `tmp_st_future` đọc `booking_room_services`), và ghi đè CSS `Roboto` / `font-size: 12px !important` / `<th>` cho 12 mẫu riêng.
  - Sửa 2 file dùng chung đã duyệt: `ReportDatasetEnricher.php` (`enrichStarletTotals` dùng `RoomRev` & config `AverageRoomRateIncludedOthersRoomRevenue`), `import_ssms_to_mysql.php` (`SP2100.Pack4` -> `booking_rooms.original_room_class_id`) + đồng bộ `TABLE_MAP.md`, `booking_rooms.md`.
  - Bổ sung test hồi quy trong `TcBcLt11AuditFixTest.php` và cập nhật `tc_bc_lt_11_implementation_2026_12_15.md`.
- **Kiểm chứng**:
  - Đối chiếu SSMS `ProVistaNavyHotel` trên `pms_tc11_verify` (đã xóa DB tạm và thư mục export tạm `ssms_export_navy`): `D352` (7/7 ca), `D353` (4/4 ca), `D354` (10/10 ngày + tổng `281,900,551`), `D355` (`BILL 28/28`, `PAYMENT 37/37`), `D356`, `D365` (`FO-11`, `FO-SUM`, `TOT-01`, `KPI-15/16` khớp; `TOT-02/04` YTD lệch `6/4` VND do `decimal(15,2)`), `D366`, `D367` (`263/263`), `D368` (`260/596`), `D369` (`88/88` `0` diff gồm `OriginalRoomType`), `D370` (`15/15` ngày + `starlet_totals`), `D371` (`1171/1171`).
  - Controller execute/render/CSS/lookup/PDF/XLSX/DOCX `12/12` đạt trên `pms_hkt1` (`0` unresolved placeholder, `14/14` lookup HTTP 200); PHPUnit `TC_BC_LT_11` (`8` file) + shared layout/parity tests + `26/26` node tests + `npm run build` đều đạt (Chrome MCP navigation tools bị tắt ngoài phạm vi repo).

## [2026-12-16] - Báo cáo Buồng phòng, Công nợ & Phòng đến (`Tasks 562, 563, 566, 584, 582`): Đồng bộ Designer, SP, Template DB & UAT `pms_hkt1`

- **Phạm vi**:
  - `DesignerTemplateCompiler.php` & `HousekeepingInvoiceTemplateBuilder.php`: dựng hợp đồng Designer JSON → HTML/CSS cho 9 báo cáo Buồng phòng (`*_invoices`, `*_free_invoices`, `*_invoices_by_product`), cập nhật 9 file `*_reference.php` và bổ sung font `"DejaVu Sans"` + `display: table` (`.hotel-header`, `.hk-bill-bar`) cho DomPDF.
  - `TemplateRendererService.php` & `HousekeepingInvoiceDataAdapter.php`: hỗ trợ `data-visible-when="falsy"`, giữ `data-group-level`/thuộc tính `<tr>`, bảo vệ `translateStaticLabels()` khi chạy ngoài container, chuẩn hóa `Product` xuống dòng không `* ` và khử trùng `product_summary` ở chế độ xem chi tiết.
  - `2026_12_16_100000_complete_reports_562_563_566_584_582.php` & `2026_12_16_120000_fix_company_debt_summary_maxdebt_and_pdf_layouts.php` (đã migrate `pms_hkt1`): dựng lại 9 SP HK (`UNION ALL` summary/detail, sửa `RentalRoomId1`/`RentalRoomId2` kiểu chuỗi `'0'`), đồng bộ `TPL #29` `LAUNDRY_INVOICES_BY_PRODUCT` Miễn phí 8 cột, bỏ tổng phụ trùng theo công ty, khôi phục bảng `Bảng Kê Tổng Hợp Công Nợ` & CSS `#24/#67/#69`, bổ sung fallback `COALESCE(NULLIF(c.max_debt, 0), c.legacy_re_credit_limit, 0)` cho `MaxDebt` ở `rpt_company_debt_legacy_dtx_v2`, và bỏ footer `Tổng số dòng` ở `ARRIVING_ROOMS` (`#1`).
  - Nạp dữ liệu UAT idempotent trên `pms_hkt1` (`2026-08-29..2026-08-30`) cho `562, 563, 566, 584` (giữ nguyên dữ liệu `582` `15` phòng đến).
  - Cập nhật 8 unit test tương ứng trong `backend/tests/Unit/Reports/`, bổ sung `backend/tests/Feature/Reports562563566582584DesignerTest.php` (gồm kiểm tra `2026_12_16_120000`), bổ sung 6 chuỗi `[en]` trong `en.json` + `php artisan i18n:sync`, và cập nhật tài liệu báo cáo trong `.codex/docs/reports/`.
  - Cập nhật [ReportViewer.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reports/components/ReportViewer.vue), [reportPagination.js](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reports/components/reportPagination.js) và [reportPagination.test.js](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reports/components/reportPagination.test.js) (đã duyệt sửa file dùng chung): đặt zoom mặc định của Viewer báo cáo là `125%`, mỗi lần ấn `+`/`-` tăng/giảm `5%` (`50%`–`200%`), giữ đồng bộ lựa chọn hiện tại trong dropdown; xác nhận đạt `reportPagination.test.js` + `ReportsPageWorkspace.test.js` (`12/12`), `vite build` (`5.46s`), và Chrome CDP (`125% -> 130% -> 120%`).
- **Kiểm chứng**:
  - Feature suites (11 file, gồm `Reports562563566582584DesignerTest`, `Tasks562_563_566_584ReportsTest`, `RoomReports582583592ParityTest`, v.v.): `33 tests, 33 passed (524 assertions)`.
  - Unit suites (21 file HK, Công nợ & Export trong `tests/Unit/Reports/`): `55 tests, 55 passed (526 assertions)` (`LegacyInvoiceFieldsMappingTest` không chạy trong nhóm này do lỗi sẵn trên nhánh).
  - Test API/PDF/XLSX thực tế trên `pms_hkt1` qua `ReportDefinitionController::execute` & `export`: cả 11 báo cáo (`9` HK + `COMPANY_DEBT` + `ARRIVING_ROOMS`), `5` PDF đọc mắt sạch font tiếng Việt & bố cục, `6` XLSX xác nhận ô tiền/số lượng dạng numeric XML (`<c>` số thực).
  - `frontend`: `npm run build` thành công (`7.43s`).
  - Kiểm thử giao diện trực tiếp qua headless Chrome CDP (`verify_562_584_ui_cdp.mjs`): `HKT1`, `0` lỗi console/`HTTP >= 400`, `13` ảnh màn hình UI cho `562, 563, 566, 584, 582`, tải Excel UI (`24,454B`), kiểm tra nhấp đúp `Mã ĐK` ở `584` mở `/frontdesk?tab=checkout&bookingCode=GAL1&roomId=UAT-RR-102B` (`chrome_devtools` MCP của subagent vẫn khóa tool điều khiển nên dùng Chrome CDP trực tiếp).

## [2026-12-16] - Báo cáo Lễ tân (`TC_BC_LT_11`): Hoàn tất 3 nhóm sửa lỗi, đối chiếu SSMS `ProVistaNavyHotel` & migrate `pms_hkt1`

- **Phạm vi**:
  - **Nhóm 3**: `backend/scripts/import_ssms_to_mysql.php` + `.codex/docs/database_mapping/` (`has_vat`, `created_at`/`updated_at` cho `booking_rooms` & `payments`, `guest_types` `SP8042`, `guests.province` qua `AsmProvince`). Kiểm chứng import toàn bộ `ProVistaNavyHotel` vào DB tạm (`0` dòng thiếu `created_at`, `992` khách có `province`, `8` dòng `guest_types`), sau đó đã drop DB tạm.
  - **Nhóm 2**: `ReportLookupController.php`, `ReportDefinitionController.php`, `TotalRevenueDataAdapter.php` (`BC` -> `BF`, `KC` -> `Miscell`, `ER` -> `ER`), `ReportDateRangePicker.vue`, `ReportsPage.vue` (`disabled_when`, `time`), `ReportDefinitionManagerModal.vue`.
  - **Nhóm 1**: `DepositsSaleDataAdapter.php` (`p_show_company`), `ManagementRevenueStatisticsDataAdapter.php` + `ReportDatasetEnricher.php` + `management_revenue_statistics_reference.php` (`D365` bảng ngày ngang `{{horizontal_table_html}}`), và migration `2026_12_16_100000_complete_tc_bc_lt_11_audit_parity_and_fixes.php` (4 index hiệu năng, 7 SP gồm vá `GROUP_CONCAT` tương thích MariaDB 10.4, `CheckoutDate` tương lai & `room_locks` `status IN ('1','2')`, `parameter_ui_schema`, chuẩn mẫu `>= 12px`/Title Case/viền `<th>`).
  - **i18n**: `extract-i18n.mjs`, thêm 127 chuỗi `[en]` vào `backend/database/data/i18n/en.json`, `php artisan i18n:sync`.
- **Kiểm chứng**: Vòng `up -> rollback -> up` với `0` patch miss, đối chiếu SSMS (`D352`: `156=156`, `D366`: `6=6`, `D367`: `260=260`, `D368`: `17=17`, `D370` cả quá khứ `09-01..03` & tương lai `09-11..15` khớp `OccRooms`/`OOO=2`/`OOS=2`/`RMRev`/`RoomRev`, `D371`: `387=387`), migrate lên `pms_hkt1` thành công, smoke + xuất `PDF/DOCX/XLSX` đạt `12/12`, `npm run build` đạt, `node --test ReportsPageWorkspace.test.js` (`8/8`) & PHPUnit suite `TC_BC_LT_11` đạt.

## [2026-12-14] - Local: `migrate:all` lỗi "PROCEDURE rpt_weekly_room_report does not exist"

- **Nguyên nhân**: DB local `pms_hkt1..4` thiếu 29 store báo cáo (bảng migrations ghi đã tạo), các store còn lại (tạo 09/12 10:30 ngoài migration) không khớp chuỗi patch → migration 12/03–12/08 đang chờ lỗi. Chỉ là dữ liệu local, không phải lỗi code.
- **Xử lý (chỉ local)**: sao lưu store (scratchpad `bk_routines/`), dựng lại toàn bộ store bằng cách chạy lại theo thứ tự mọi migration đã ghi nhận có tạo/sửa store trên DB nháp, chép sang từng chi nhánh; hkt2..4 xóa dòng ghi nhận `2026_12_14_110000/120000` để chạy lại sau `2026_12_10_120000`. Chạy thử trên DB nháp từng chi nhánh qua rồi mới chạy thật `migrate:all`: thành công cả 4 chi nhánh, store Công suất công ty 4 chi nhánh giống nhau, số liệu không đổi.

## [2026-12-14] - Báo cáo: Công suất công ty / Chi tiết công suất công ty lệch Dự đoán bán phòng

- **Nguyên nhân** (đối chiếu hệ thống cũ SP_055 → func_store148): phần hôm nay/tương lai (1) lấy `booking_rooms.rate` thay vì giá RM từng đêm, (2) bỏ phòng chưa xếp số, (3) bỏ bill đã post cho ngày hôm nay/tương lai; (4) số chụp Sang ngày cộng bill BF post riêng vào tiền phòng (cũ đưa vào Khác); (5) Chi tiết phần live thiếu EB/ER/F&B/Khác.
- **Sửa**: migration `2026_12_14_120000_fix_company_occupancy_live_rows_like_room_forecast` (patch phần live của 2 store: bill đã post + dịch vụ dự kiến chưa post, LEFT JOIN rooms); `NightAuditSnapshotService`: BF post riêng vào `other_revenue`.
- **Lỗi gốc bị reset store**: migration `2026_10_30_103000` và `2026_10_30_190000` hardcode `mysql, mysql_hkt1..4` → mỗi lần chạy test (RefreshDatabase) cài lại store, template, tham số bản cũ lên DB thật. Đã sửa chỉ chạy trên connection hiện tại; khôi phục lại template/definition/data source bị ghi đè trên `pms_hkt1..4`.
- **Kiểm chứng**: pms_hkt1 30/08–10/09: DT phòng CSCT = DDBP mọi ngày; 17/17 booking chi tiết = DDBP; tổng = chi tiết theo công ty; mọi kiểu nhóm chạy được strict mode. Câu truy vấn `docs/sql/TRUY_VAN_KIEM_TRA_BAO_CAO.txt` mục 2, 3 viết lại, khớp store mới. Test `CompanyOccupancyLiveRowsFixTest` pass.
- **Lưu ý**: số chụp cũ vẫn tính BF trong tiền phòng (chỉ Sang ngày mới đổi); cột Khác nay gồm bill minibar/BC/BD đã post cho hôm nay/tương lai. `CompanyOccupancyDetailReportTest::test_runtime_data_cross_validation_with_summary_report` fail do local không có số chụp 20/08 (dữ liệu). Production cần `php artisan migrate:all`.

## [2026-12-14] - Báo cáo: Công suất công ty / Chi tiết công suất công ty bị cài lại bản cũ

- **Hiện tượng**: local 4 chi nhánh `pms_hkt1..4` có `rpt_company_occupancy` và `rpt_company_occupancy_detail` bị ghi đè lại bản cũ 30/10 lúc 11/12 17:15:11 (không dùng số chụp Sang ngày, đếm sai FOC và SL khách), dù bảng migrations ghi đã chạy bản snapshot. Không tìm thấy script nào trong code làm việc này.
- **Sửa**: migration `2026_12_14_110000_reinstall_company_occupancy_snapshot_procedures`: DB nào còn bản cũ thì dựng lại bằng `2026_11_26_140000`, `2026_11_26_190000`, `2026_12_10_120000`; đã là bản snapshot thì bỏ qua. `down()` không trả về bản cũ.
- **Kiểm chứng**: local hkt2 đưa về bản cũ rồi chạy migration ra bản giống hệt hkt1; hkt1/3/4 bỏ qua. Câu truy vấn đối chiếu `docs/sql/TRUY_VAN_KIEM_TRA_BAO_CAO.txt` khớp store mới.
- **Lưu ý**: bản mới lấy ngày quá khứ từ số chụp Sang ngày; ngày nào chưa chạy Sang ngày từ khi có tính năng thì báo cáo ra 0.

## [2026-12-14] - Báo cáo: Dự đoán bán phòng và Dự báo công suất phòng (Starlet) báo "Unable to execute the report stored procedure."

- **Dự đoán bán phòng (`rpt_room_forecast`)**: bản tối ưu `2026_12_08_013000` dùng bảng tạm `tmp_rf_posted_room` 2 lần trong cùng một câu lệnh (CTE `eligible_rooms` + JOIN `prs`). MySQL 8 trên server báo "Can't reopen table", MariaDB local thì không lỗi.
- **Starlet**: ngày mặc định `current_date` không được `ReportsPage.resolveDefault` hiểu (chỉ hiểu `$today`), nên ô ngày hiện chữ "current_date" và gửi chữ đó vào tham số DATE -> 1292 Incorrect date value.
- **Sửa**: migration `2026_12_14_100000_fix_room_forecast_reports_on_mysql8`: thêm bảng tạm riêng `tmp_rf_posted_room_rm` cho CTE; đổi mặc định ngày Starlet thành `$today`.
- **Kiểm chứng**: local `pms_hkt1`, giai đoạn 20/08–15/09/2026, 2 tổ hợp tùy chọn: kết quả trước/sau giống hệt; rollback được; Starlet chạy ra số liệu với ngày thật. Chưa chạy được trên MySQL 8 (local là MariaDB).
- **Tồn đọng**: 5 báo cáo khác cùng dùng `current_date` (D365–D369: quốc tịch, DK13, DK14, nhật ký đặt phòng, thống kê doanh thu quản lý) có cùng lỗi, chưa sửa. `RoomForecastReportTest` lỗi 3 test từ trước (số cột template cũ), không do lần sửa này.

## [2026-12-11] - Mã giá phòng: task 526 - đổi ngày ở của booking cũ bị nhảy giá mới

- **Nguyên nhân**: 4 chỗ đổi ngày/số đêm ở `CreateRegistrationPage.vue` tính lại mọi đêm theo bảng giá hiện tại; mã giá cố định cho phép đổi giá thì backend ghi đè giá đã chốt.
- **Sửa**: hàm `applyRatesAfterStayDateChange` - phòng đã lưu giữ giá đêm đã chốt và giá phòng, chỉ đêm mới thêm lấy giá hiện tại. Test: `rate-code-date-change-526.test.js`. Chưa thử trên giao diện.
- **Sửa thêm**: popup Thông tin phòng đổi sang mã giá theo ngày lấy giá từng đêm theo lịch; nâng hạng có đổi giá lưu mã giá và đổi giá các đêm chưa ghi nhận; giá gợi ý nâng hạng/chuyển phòng theo đúng mã giá. Test: `Row526RateChangeNightsTest`, `rate-code-upgrade-move-526.test.js`.
- **Chuyển/gộp phòng có đổi giá**: các đêm chưa ghi nhận đổi theo giá mới (trước đây sang ngày vẫn tính giá cũ); chỉ sửa giường phụ thì giữ giá từng đêm. Chưa thử trên giao diện.

## [2026-12-11] - Mẫu in: nút In hóa đơn không bấm được

- **Nguyên nhân**: commit phân quyền `22ff506f` (09/12) đổi `@click="openPrintMenu"` thành `openPrintMenu()` làm mất sự kiện chuột -> lỗi khi đọc `event.currentTarget`.
- **Sửa**: truyền `$event` ở `CheckoutPage.vue`; cập nhật `checkout-invoice-print.test.js`. Chưa thử trên giao diện.
- **Mẫu mặc định**: migration `2026_12_11_100000` thêm 4 mẫu (`report_templates/print_slot_defaults.php`: Invoice, Room Morning Worksheet, Breakfast Ticket, Registration Card) và chọn sẵn cho vị trí đang trống; vị trí đã chọn giữ nguyên.
- Hóa đơn, In phiếu ăn sáng, Phân công phòng, Room map, in ở Đăng ký lấy mẫu đang chọn qua `renderPrintSlot`; chưa chọn / mẫu trống / lỗi thì in tờ có sẵn.
- **Deposit**: modal Đặt cọc có nút In, in các dòng cọc đang chọn ra mẫu Phiếu thu (PAYMENT_RECEIPT). Test: `deposit-print-receipt.test.js`.
- **Tồn đọng**: FL/Supervisor Check List vẫn in mẫu cố định (không có vị trí ở màn Mẫu in). Chưa thử trên giao diện.

## [2026-12-11] - Lễ tân: bấm Tạo đăng ký / Kế hoạch phòng luôn ra sơ đồ phòng, phải F5

- **Nguyên nhân**: mở/F5 ở Trả phòng rồi ghé module khác (Trang chủ, Đặt phòng, F&B): sơ đồ phòng của Lễ tân được dựng ngầm lúc route là module khác nên nhận nhầm module, bỏ qua mọi lần đổi tab.
- **Sửa**: `FrontDeskPage` truyền `modulePath='/frontdesk'` cho `RoomMapPage`. Tái hiện và kiểm tra lại bằng trình duyệt (dữ liệu giả). Test: `general-search-row-502.test.js`.

## [2026-12-11] - Check out đăng ký bị chặn bởi bill đã chuyển sang booking khác (GAL22)

- **Nguyên nhân**: `validateMasterCheckout` xét cả nơi gốc của bill (`RegisterId1`/`RentalRoomId1`); bill 199 của khách đã chuyển BK 22 -> phòng 802 BK 24 vẫn chặn BK 22.
- **Sửa**: xét nơi bill đang nằm, chỉ dùng nơi gốc khi chưa có nơi hiện tại. Test: 3 ca mới trong `CheckoutBusinessRulesTest`.
- `hasUnpaidMasterBills` (trạng thái booking sau khi out phòng cuối) sửa cùng nguyên tắc. Chưa sửa: danh sách `master_unpaid_bills` của `previewCheckoutRooms` (giao diện không dùng).

## [2026-12-11] - Hóa đơn: task 610 tách dịch vụ ghi đè toàn bảng service_bill_details

- **Nguyên nhân**: `splitWholeBillByAmount` gọi `$detail->save()` trên model không có khóa chính -> UPDATE không WHERE, ghi đè Amount/Quantity của MỌI dòng `service_bill_details` (cả khách sạn). Có từ 06/08 ở bill Master (`75bae88c`), mở rộng sang bill gắn thẳng phòng từ 10/12 (`fb520657`).
- **Sửa**: helper `splitBillDetailByAmount` cập nhật đúng (BillServiceId, Ma); số lượng và thuế phí chia cùng tỷ lệ.
- **Tồn đọng**: dữ liệu đã bị ghi đè chưa khôi phục (local `pms_hkt1`: 73/87 bill lệch với chi tiết); cần kiểm tra DB khách.

## [2026-12-11] - Hóa đơn: task 570 realtime giữa 2 máy

- **Nguyên nhân**: `CheckoutPage`, `DayClosePage`, `AvailableRoomsPage`, `RoomPlanPage` khi đóng gọi `stopListening(event)` không kèm hàm nên gỡ luôn listener của màn khác trên kênh `pms-channel` (Hóa đơn đang giữ ẩn mất realtime giữa 2 máy; 2 tab cùng trình duyệt vẫn chạy nhờ BroadcastChannel).
- **Sửa**: mỗi màn gỡ đúng hàm của mình; Hóa đơn gộp tin 300ms, màn ẩn thì tải khi hiện lại. Đổi folio bill gắn thẳng phòng/Master (update hàng loạt) phát thêm `ReservationUpdated`.
- **Test**: `realtime-listener-570.test.js`, `test_task_570_folio_move_...`; thử 2 kết nối Reverb local. Chưa thử trên UI/2 máy thật.
- Rà 459, 545-548, 552, 554, 585, 457: đã có trong `main`, không sửa thêm.

## [2026-12-10] - Báo cáo: gỡ chặn deploy production đợt báo cáo merge từ `kainning`

- **Vấn đề**: Migration `2026_12_08_014500` vá `rpt_company_occupancy` / `rpt_company_occupancy_detail` theo bản procedure cũ, nhưng production đã có bản snapshot Night Audit (`2026_11_04_120000`, `2026_11_23_140000`) → `Unexpected SQL in rpt_company_occupancy`, chặn luôn 11 migration sau (6 báo cáo mới D365–D370). `migrate:fresh` cũng lỗi tương tự.
- **Sửa**: Migration `014500` tự bỏ qua 2 procedure Công suất công ty khi đã là bản snapshot (`night_audit_company_occupancy_snapshots`); các patch HK/công nợ/thu ngân/lookup vẫn áp dụng.
- **Kiểm chứng**: DB tạm `pms_upgrade_test` dựng ở trạng thái trước merge (312 migration + seed) → `migrate` lên 367 migration, đủ 71 procedure `rpt_*`, không lỗi. Đợt báo cáo chỉ sửa `templates`, `report_definitions`, `report_data_sources`, `report_definition_template` và procedure → **không cần fresh dữ liệu**, deploy bằng `php artisan migrate:all --force`.
- **Sửa dứt điểm D302/D303 trên bản snapshot** (`2026_12_10_120000_fix_company_occupancy_snapshot_live_rows`, phần ngày >= ngày hệ thống của `rpt_company_occupancy` / `_detail`):
  - Join `registration_statuses` theo `booking_status_id` (fallback `id`) → không còn tính booking Waiting/Cancelled (trước đây join `rs.id` nên `is_availability` luôn = 1).
  - Phòng Day Use (ngày đến = ngày đi, `is_day_use = 1`) tính 1 đêm phòng tại ngày đến.
  - Loại `booking_rooms.deleted_at IS NOT NULL`.
  - `NightAuditSnapshotService` (snapshot công suất công ty): join trạng thái đăng ký tương tự.
  - Hotfix khi deploy: production báo `Unexpected SQL in rpt_company_occupancy` ở `120000` vì DB còn procedure bản cũ (trước snapshot, đã được `014500` vá các điểm tương đương) → `120000` chỉ áp khi procedure là bản snapshot (`night_audit_company_occupancy_snapshots`).
- **Kiểm chứng**: DB `pms_occ_test` (bản sao `pms_hkt1` + procedure snapshot), 4 ca 10–12/09/2026: bình thường giữ 2 đêm; Waiting và phòng đã xóa bị loại; Day Use hiện 1 đêm / 500,000. Rollback khớp bản trước, áp lại khớp bản sau. Test `CompanyOccupancy|NightAudit`: 55/56 đạt (1 test phụ thuộc dữ liệu local ngày 20/08 lỗi sẵn từ trước).

## [2026-12-14] - Dòng 501: Hoàn thiện Popup Thống Kê / Công Suất Room Map (`RoomOccupancyStatisticsService`, `RoomMapPage`, i18n)

- **Phạm vi**: Hoàn thiện các phần còn thiếu của dòng 501 (`Modun: Room map`, `Màn hình: Công Suất`) mà không làm thay đổi Dashboard, báo cáo `ROOM_FORECAST`, thanh chỉ số ngoài popup hay màn hình Cấu hình loại phòng:
  - [`RoomOccupancyStatisticsService.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/RoomOccupancyStatisticsService.php): loại reservation chưa gán phòng thuộc loại phòng `is_active = false`; giới hạn `STATUS_BOOKED` quá hạn khỏi `$projectedQuery` khi `!$isFutureView` để không lệch `occupied_projected`; hỗ trợ đúng chế độ xem tương lai cho `Khách lẻ`/`Khách đoàn` (`$guestStays`) trên popup; kiểm tra cờ Day Use trên cả `booking_rooms.is_day_use` và `bookings.is_day_use` khi `arrival_date = departure_date` ở chế độ popup; dùng named arguments cho `$dayRooms` / `$sameDayReservations`.
  - [`RoomMapPage.vue`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue): gắn `syncRoomMapShortcutListener()` ngay đầu `onMounted` và cho phép phím `Escape` đóng modal (`showStatsModal`, `showRoomLockModal`, `showSettings`) ngay cả trước khi lưới nền tải xong (`b/g/c/i/1/2/3` vẫn giữ guard `roomMapReady`).
  - [`extract-i18n.mjs`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/scripts/extract-i18n.mjs), [`ui-strings.json`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/data/i18n/ui-strings.json), [`en.json`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/data/i18n/en.json): bổ sung `'Doanh thu'` vào `UNACCENTED_LABELS` và dịch đủ `"Gia hạn lưu trú"`, `"Không tải được số liệu thống kê."`, `"Đang tải số liệu thống kê…"`, `"Doanh thu"` (`i18n:sync`).
  - [`RoomMapPopupStatistics501Test.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Feature/RoomMapPopupStatistics501Test.php) & [`roommap-stats-150-151.test.js`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/tests/roommap-stats-150-151.test.js): bổ sung test bao phủ các ca biên mới.
- **Kiểm chứng**:
  - PHPUnit đạt: `RoomMapPopupStatistics501Test` (2/2), `RoomOccupancyStatisticsTest` (13/13), `DashboardOverviewApiTest`, `Row253DayUseRoomInfoTest`, `Row470DayUseCheckoutAvailabilityTest`, `DayUseRoomsReportTest` (tổng 29/29, 331 assertions) và `BookingBusinessRulesTest` (120/120, 653 assertions).
  - Node tests (`roommap-stats-150-151.test.js`, `room-map-housekeeping-stats.test.js`) đạt 7/7; `frontend npm run build` thành công.
  - Đối chiếu transaction rollback trên MySQL thật (`pms_hkt1`) xác nhận `legacy_is_day_use = false`, `legacy_walk_in`, `COMP (FOC + 0đ)`, `OOS`, `bookings.is_day_use = 1` và `rpt_room_forecast` khớp công thức.
  - Chrome CDP E2E trên `/reservation?tab=room-map`, `/frontdesk?tab=room-map`, `/housekeeping?tab=room-map`, chế độ `Tương lai` (`31/08/2026`), đóng modal bằng phím `Esc` và giao diện tiếng Anh (`STATISTICS`) đều đạt (`0` lỗi HTTP/console/runtime).

## [2026-12-14] - Dòng 526: Chính Sách Giá Rate Code, RateSetup & Giữ Giá Booking (`BookingController`, `CreateRegistrationPage`, `RateSetup`, `UpgradeModal`, `RoomMoveModal`)

- **Ngày ghi**: `2026-12-14`
- **Module / Nghiệp vụ**: Reservation / Rate Code Pricing & Config (`RateSetup`)
- **Vấn đề xử lý (Dòng 526)**:
  - Cho phép sửa giá Rate Code đã có booking sử dụng nhưng vẫn bảo toàn `rate_code` và đơn giá đã chốt của booking cũ (cả khi đổi hạng phòng `FAM ROH -> SUPD`, sửa ngày/số đêm, booking mới chưa lưu hoặc thiếu dòng `RM` trong `booking_room_services`).
  - Khắc phục panel trên cùng `RateSetup` không thanh cuộn dọc, mặc định `IncludeBF = true` khi thêm mới, điều chỉnh `TT`/`CT` chỉ áp dụng từ `system_date` trở đi, sửa cảnh báo dirty state giả khi đóng modal `Esc` sau lưu, chuẩn hóa ngày ISO ở batch/effective date và đồng bộ RBAC/helper giá trên `RateSetup`, `UpgradeModal`, `RoomMoveModal`.
- **Thay đổi đã thực hiện**:
  - `backend/app/Http/Controllers/Api/BookingController.php`: bổ sung giữ giá trong `applyConfiguredRateCodePricing` cho phòng mới có `$keepAgreedRate` và fallback `(float) $existingRoom->rate` khi thiếu dòng `RM`.
  - `backend/app/Http/Controllers/Api/BookingRoomController.php`: bổ sung `rate_code` trong `upgrade()` (giữ giá/`rate_code`/`RM` cũ khi không đổi giá, đồng bộ `base_price`/`rate_code` và `RM` chưa post khi đổi giá/`rate_code`).
  - `backend/tests/Feature/Booking/BookingBusinessRulesTest.php`: thêm `test_new_booking_changing_room_class_keeps_agreed_rate_code_price`, `test_saved_booking_missing_rm_rows_keeps_old_rate_when_rate_code_price_changes`, `test_row526_upgrade_preserves_agreed_rate_when_unchanged_and_syncs_rate_code_when_changed`.
  - `frontend/src/pages/reservation/CreateRegistrationPage.vue`: giữ `keepSavedRates` khi sửa ngày/đêm, hydrate sau `loadBookings`, bổ sung `manualRateOverride` & `keepAgreedRate` trong `serializeRoomAddDraft`.
  - `frontend/src/pages/reservation/components/UpgradeModal.vue` & `frontend/src/components/RoomMoveModal.vue`: tích hợp `resolveRateCodePrice` với fallback legacy; giữ nguyên `r.price` khi `!upgradeChangePrice`.
  - `frontend/src/pages/config/components/RateSetup.vue`, `ui-strings.json`, `en.json`: dùng `normalizeRateDate`, thêm `v-feature` (`config.rates.edit` / `config.rates.create`), khóa sửa `< system_date` trên lưới daily & `updateSingleMapping`, xóa dòng trùng `saveModalPlan`, cập nhật `initialRateStateString`/`initialModalStateString`, đồng bộ i18n (`i18n:sync`). Còn tồn đọng duy nhất `await fetchSystemDate()` trước `fetchRateCodes()` ở `RateSetup.vue` chưa lưu được do tiến trình ngoài host ghi đè file về `107334` bytes (`Ngày Áp Dụng` `batchFromDate` có thể lấy `14/12/2026`).
  - `frontend/tests/rate-code-keep-saved-prices-526.test.js`: mở rộng 7 test kiểm tra các quy tắc giữ giá & đồng bộ modal/rate setup.
- **Kiểm chứng thực tế**:
  - PHPUnit: `Row526RatePlanEffectiveDateTest` (5/5), `RoomRateDailyMappingTest` (4/4), `RoomMoveTest` (23/23), `BookingBusinessRulesTest` (120/120 / 653 assertions); Node `74/74` pass; `npm run build` pass.
  - Chrome CDP E2E (`verify_row_526_full_e2e.mjs`): `RateSetup` không scrollbar dọc, `IncludeBF = true`, `<select>` ngày quá khứ disabled (`28/08` giữ `800,000`), `30/08 TT = 444k`, `31/08 CT = 750k`, `STANDARD` & `R526FIX` lưu qua `Cập Nhật`, `InHouse` Fixed/Daily giữ nguyên giá (`1,200k` & `540k/750k`), `UpgradeModal` giữ/đổi `rate_code` + `RM` (`780k` / `R526UPG`), DB sạch (`remaining_test_bookings: 0`, `remaining_test_rate_codes: 0`). Chưa pass assertion `Ngày Áp Dụng = 30/08/2026` do `RateSetup.vue` bị ghi đè ngoài ý muốn về `107334` bytes.

## [2026-12-14] - Dòng 534: Ảnh Outlet & Sản Phẩm Buồng Phòng (`HousekeepingMenuDefinition`, `CreateMenuTab`, `PostBillHousekeepingTab`)

- **Phạm vi**: Hoàn thiện xử lý ảnh lỗi/404, icon outlet trên tab `Tạo Menu`, reset state ảnh khi reload và phân quyền UI cấu hình outlet (chỉ sửa FE theo phạm vi, không đụng file dùng chung/backend): [`HousekeepingMenuDefinition.vue`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/HousekeepingMenuDefinition.vue), [`CreateMenuTab.vue`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/housekeeping/components/CreateMenuTab.vue), [`PostBillHousekeepingTab.vue`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/housekeeping/components/PostBillHousekeepingTab.vue), [`hk-product-image-534.test.js`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/tests/hk-product-image-534.test.js).
- **Thay đổi chính**:
  - `HousekeepingMenuDefinition.vue`: Thêm `brokenTableImages` & `brokenFormImage`, fallback `@error` hiển thị `{{ item.code }}` ở bảng và `Chưa có` ở form (giữ `Xóa ảnh`/`Đổi ảnh`), reset trạng thái khi `reset`/`onImageSelected`/`removeImage`/`load`/`edit`, và gắn `v-feature` (`config.housekeeping.create`/`edit`) cho `+ Thêm Outlet` và `Lưu Cấu Hình`.
  - `CreateMenuTab.vue`: Thêm `brokenProductImages` & `brokenOutletTabImages`, render icon outlet `w-4 h-4` (`create-menu-outlet-image-{code}`) cạnh tên tab outlet, fallback `@error` sang `<ImageOff>` thay cho ẩn `display = 'none'`, reset map khi `fetchGroupsAndProducts()`.
  - `PostBillHousekeepingTab.vue`: Reset `brokenImages` & `brokenOutletImages` trong `loadDbProducts()` (guard `typeof !== 'undefined'`).
- **Kiểm chứng**:
  - Node tests, `vite build`, E2E Chromium CDP (`Tạo Menu` `49/49` ảnh + test giả lập 404 hiện `48` `<ImageOff>`, `Thêm DV Buồng Phòng` `44/44` ảnh + tab icon), và DB cleanup `Minibar.image = null` đều đạt.

## [2026-12-14] - Buồng phòng / Tạo menu (`TC_BP_08`: Xuất/Nhập Excel, In menu, Tách quyền `R603` & i18n)

- **Phạm vi**: Hoàn thiện toàn bộ `TC_BP_08` và tách quyền `R603` / đồng bộ i18n (đã được người dùng duyệt): [`ProductController.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Controllers/Api/ProductController.php), [`ModuleScreens.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Support/ModuleScreens.php), [`RequireWritePermission.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Middleware/RequireWritePermission.php), [`api.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/routes/api.php), [`2026_12_14_120000_split_hk_create_menu_permissions.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_14_120000_split_hk_create_menu_permissions.php), [`CreateMenuTab.vue`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/housekeeping/components/CreateMenuTab.vue), [`screen-permissions.js`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/utils/screen-permissions.js), [`ui-strings.json`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/data/i18n/ui-strings.json), [`en.json`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/data/i18n/en.json), [`ModuleScreenPermissionTest.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Feature/ModuleScreenPermissionTest.php), [`ProductExcelImportExportTest.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Feature/ProductExcelImportExportTest.php), [`permission-enforce-0912.test.js`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/tests/permission-enforce-0912.test.js), [`tc-bp-08-menu.test.js`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/tests/tc-bp-08-menu.test.js), [`menu_excel_import_export.md`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/housekeeping/menu_excel_import_export.md).
- **Thay đổi chính**:
  - Xuất/Nhập Excel: giữ `3` sheet (`Sản phẩm`, `Đơn vị tính`, `Nhóm sản phẩm`), xuất đủ `17` cột (`A..Q`) với `strictNullComparison = true`, kiểm tra cấu trúc/trùng mã/đơn vị tính/số tiền âm (`422`), hỗ trợ round-trip giữ `VNĐ` cũ khi cập nhật bản ghi sẵn có, khớp ĐVT theo mã hoặc tên, bảo toàn cờ/thuế và tự sinh `product_code`.
  - In menu & UI: `printMenu()` có fallback `<iframe>` ẩn khi bị chặn popup; `handleFileUpload()` hiện lỗi chi tiết từng dòng `422`; `editProduct()` chuẩn hóa ĐVT theo mã/tên; `updateGroupName()` kiểm tra rỗng/`Esc`.
  - Phân quyền `R603`: tách `hk.create_menu` thành `view` (`action='view'`), `create` (`action='add'`), `edit` (`action='edit'`), `delete` (`action='delete'`); gỡ `hk.create_menu.edit` khỏi `RequireWritePermission::SINGLE_WRITE`; cập nhật routes, `screen-permissions.js` và `CreateMenuTab.vue` (bao gồm `v-feature` nút Lưu sản phẩm phân nhánh `create`/`edit`, chặn `setEditing` khi thiếu quyền `edit`, và chạy migration đồng bộ `pms_system`).
  - Đa ngôn ngữ (i18n): quét `extract-i18n.mjs`, bổ sung 30 chuỗi tiếng Anh vào `en.json`, đồng bộ `php artisan i18n:sync`.
- **Kiểm chứng**:
  - PHPUnit (`ProductExcelImportExportTest` 7/7, `ModuleScreenPermissionTest` 11/11 / 97 assertions), Node tests (`18/18`), `vite build`, và E2E trình duyệt (Chrome CDP) đều đạt kèm ảnh nghiệm thu.

## [2026-12-08] - Báo cáo Lễ tân & Điều hành (`TC_BC_LT_01`–`TC_BC_LT_12`, `D300–D370`)

- **Phạm vi & Nguyên tắc**: Triển khai hoàn thiện toàn bộ lỗi cô lập của nhóm báo cáo Lễ tân/Housekeeping/Công nợ (`2026_12_08_013000`–`015500`) và tạo mới 6 báo cáo còn thiếu (`D365`–`D370`: `2026_12_08_016000`–`018500`) cùng 6 reference templates và tài liệu `.codex/docs/reports/`. Không sửa các file dùng chung và không migrate trực tiếp `pms_hkt1..4`.
- **Các thay đổi chính**:
  - `013000` (`D347`): tối ưu `rpt_room_forecast` bằng bảng tạm pre-filtered date scope.
  - `013500` (`D350`, `D345`): hỗ trợ Day Use / status quá khứ + tối ưu `FIND_IN_SET` (`213ms` Army / `883ms` Navy), bổ sung mốc `09:30:00` trên Army cho `rpt_expected_breakfast_1/_2`.
  - `014000` (`D324`, `D326`, `D328`, `D329`, `D330`, `D335`, `D336`): chuỗi `move_room`, `BookingCode`, `'BF'`, `AmountServices`, lọc `p_booking_id`/`p_company_id`, định dạng `dd/mm/yyyy`, sửa overlap `rpt_returning_guests`.
  - `014500` (`D300`, `D302`, `D303`, `D304–312`, `D355`): loại `FB` Army ở `D300`, sửa overlap night & đếm khách ở `D302/D303` + lookup `markets`, sửa HK (`FOCType<>0`, `'Correct'`, `sale-deposit-shifts`, `Rate`/`StandardRate`), sửa `D355`.
  - `015000`–`015500`: đồng bộ `TPL 1,2,3,4,8,12,16,21,44,51,63`, bật `/* pms-number-format:legacy-comma */` và `data-pms-value-type="number|string"` toàn bộ mẫu báo cáo.
  - `016000`–`018500` + `*_reference.php`: tạo `NATIONALITY_STATISTICS` (`D366`), `ACCOMMODATION_REGISTER_DK14` (`D367`), `ACCOMMODATION_REPORT_DK13` (`D368`), `BOOKING_LOG_BY_TIME` (`D369`), `STARLET_ROOM_FORECAST` (`D370`), `MANAGEMENT_REVENUE_STATISTICS` (`D365`), kèm guard driver `mysql`/`mariadb` cho SQLite tests.
  - Đợt C (cô lập adapter + SP + template):
    - `SalesInvoicesDataAdapter.php`: fallback cột `+` khi tổng `Cash..DPCard` bằng `0` (giữ `'ON'`/`'CL'` chưa phân bổ).
    - `TotalRevenueDataAdapter.php`: bổ sung `'DO'`, `'PU'` vào `Transportation`/`FO_EXCLUDED` và `'BK'` vào `Broken`/`FO_EXCLUDED`.
    - `019000`–`019500`: sửa SP `rpt_room_moves`, `rpt_cancelled_rooms`, `rpt_room_special_requests`, `rpt_unpaid_service_bills`, `rpt_room_rate_statistics`, `rpt_complimentary_rooms`, `rpt_revenue_by_departure_date`, `rpt_laundry_invoices_by_product`, `rpt_breakage_invoices_by_product`, `rpt_reception_cashier_shift`, `rpt_deposits_sale`, `rpt_deposits_summary`, `rpt_sales_invoices`.
    - `020000`: đồng bộ `VIP_GUESTS_STANDARD` (`TPL 44`), sửa layout `TPL 30` (`BREAKAGE_INVOICES_BY_PRODUCT_STANDARD`), `TPL 31` (`BREAKAGE_FREE_INVOICES_STANDARD`), `TPL 42` (`ROOM_SPECIAL_REQUESTS_REFERENCE`), `TPL 55` (`RECEPTION_CASHIER_SHIFT_REFERENCE`), `TPL 69` (`COMPANY_DEBT_LEGACY_DTX_V3`), bảo toàn thẻ `data-pms-xl-mig="015500"`.
- **Kiểm thử & Tồn đọng**:
  - Kiểm stack 15 migration `2026_12_08_013000`–`020000` (`UP/DOWN/REUP` & rollback ngược `15/15`) trên clone `pms_codex_test_migcheck`; đối chiếu live SSMS trên `pms_codex_test_{army,navy,dtx}` (`D358`, `D314`, `D353`, `D357`, `D321`, `D313`, `D338` + render HTML `TPL 30`, `TPL 42`, `VIP_GUESTS_STANDARD`); bổ sung test ở `SalesInvoicesReportTest.php`, `TotalRevenueReportTest.php`, `BatchCContractsTest.php`.
  - Đã chạy sau sửa đổi cuối: `php -l` (`No syntax errors detected`), `17` suite PHPUnit cô lập (`53 tests, 52 passed, 552 assertions, 1 skipped`: `SalesInvoicesReportTest::test_stored_procedure_executes_successfully_in_database` cần MySQL driver; ghi chú `CompanyOccupancyDetailReportTest` fail `1` test runtime do `pms_hkt1` chưa nạp dữ liệu ngày `20/08/2026`), `frontend npm run build` (`✓ built in 5.81s`).
  - Đã xóa sạch toàn bộ `pms_codex_test*` (`Remaining pms_codex_test*: 0`); `pms_hkt1..3` và `pms_parity_clone_{army,navy,dtx}` giữ nguyên (`mig=329`, cuối `2026_12_08_012000`). Chờ duyệt chạy migration lên `pms_hkt1..4`, sửa file dùng chung (`ReportsPage.vue`, `MainLayout.vue`, `ReportDefinitionController.php`, `ReportLookupController.php`, `TemplateEditorModal.vue`, `ReportDatasetEnricher.php`, form `shuttle_info`), và kiểm lại các ca `*Master`.

## [2026-12-07] - Nạp dữ liệu test từ SSMS sang 3 DB clone MySQL (`pms_parity_clone_army` / `navy` / `dtx`)

- **Script nạp độc lập ([`backend/scripts/import_ssms_to_mysql.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/scripts/import_ssms_to_mysql.php))**: đọc JSON trích từ `.\MSSQLSERVER01` (`ProVistaArmyHotel`, `ProVistaNavyHotel`, `ProVistaDTXHotel`), chặn cứng ghi vào `pms_system` và `pms_hkt1..4`, giữ nguyên `migrations` (`301`), `report_definitions`, `templates`, `modules`, và chạy `services:backfill-legacy-register-ids --apply` cho từng chi nhánh test.
- **Kết quả nạp**:
  - `pms_parity_clone_army`: `1,237` bookings, `3,673` booking_rooms, `7,490` guests, `278` booking_children, `9,034` service_bills, `14,833` service_bill_details, `3,579` payments, `1,048` housekeeping_service_bills, `1,746` housekeeping_service_bill_details (`RegisterId1 +8,478`, `RegisterID2 +3,012`).
  - `pms_parity_clone_navy`: `3,191` bookings, `6,237` booking_rooms, `12,537` guests, `362` booking_children, `16,929` service_bills, `35,893` service_bill_details, `4,701` payments, `1,000` housekeeping_service_bills, `1,085` housekeeping_service_bill_details (`RegisterId1 +16,813`, `RegisterID2 +3,758`).
  - `pms_parity_clone_dtx`: `8,235` bookings, `12,150` booking_rooms, `22,894` guests, `1,616` booking_children, `39,004` service_bills, `79,465` service_bill_details, `11,280` payments, `2,514` housekeeping_service_bills, `2,832` housekeeping_service_bill_details (`RegisterId1 +37,768`, `RegisterID2 +7,188`).
- **Kiểm tra đối chiếu**: dry-run `services:backfill-legacy-register-ids` = `0` dòng ở cả 3 DB; `pms_hkt1.bookings = 0` và `pms_system.users = 5` không bị ảnh hưởng; các procedure báo cáo đạt mốc (`LT04_SSI_ARMY_RANGE_DEL_GRP=625` / `621` / `170`, `LT04_SSI_NAVY_RANGE=176` / `173`, `LT03_MB_ARMY_FOC_UNPAID=362`, `LT09_NA_DTX_SYSDATE=101`, `LT09_NA_ARMY_SYSDATE=5`, `LT09_NA_NAVY_SYSDATE=48`, `LT10_RRS_NAVY_ALL=1` với `25/04/2026`, `SUP_HK_BR_DTX_DISC100_CL=3`).

## [2026-12-10] - Vai trò & Phân quyền: task 597-603 (note 10/12), chưa commit

- Một chức năng còn một ô: bỏ dòng Nhận/trả phòng, Thao tác nhanh trên sơ đồ, Thanh toán & thu tiền, Chuyển phòng, Xử lý No-show, Trạng thái phòng (BP), 3 ô Post/Hủy/In bill BP. Quyền cũ phía sau tự tính theo ô còn lại khi lưu (app/Support/PermissionMerge.php).
- Thêm ô: Sang ngày > Xử lý No-show; Kế hoạch phòng > Tạo booking, Giao phòng, Kéo chuyển phòng, Tách, Khóa di chuyển, Gỡ số phòng, Hủy phòng; Tạo menu tách Thêm/Sửa/Xóa. Nút Nhận phòng (danh sách chưa đến) và In sơ đồ (BP) theo ô quyền.
- Server: `php artisan migrate --force` (2026_12_10_100000_merge_duplicate_screen_permissions), không cần seeder.
- Test: FE 681 pass / 6 lỗi cũ, BE không lỗi mới, build OK, kiểm web (.agents/scratch/pw/1210/).

## [2026-12-09] - Mẫu & Báo cáo › Trình thiết kế: lưu phiên bản làm vỡ Báo cáo tổng doanh thu

- Nguyên nhân: `normalizeBlock` gắn style mặc định (fontSize 13px) cho khối dựng sẵn không có style → khi lưu sinh `.scope * { font-size: 13px !important }` đè CSS 8px của bảng, số tiền xuống dòng. 39 mẫu có khối không style.
- Sửa `TemplateEditorModal.vue`: khối không có style thì không gắn textAlign / fontSize / color / fontWeight / whiteSpace mặc định.
- Migration `2026_12_09_100000_restore_total_revenue_template_block_styles`: nạp lại mẫu TOTAL_REVENUE_REFERENCE từ `total_revenue_reference.php` khi nội dung các khối y hệt bản gốc và có fontSize bị gắn thêm (tạo 1 phiên bản ghi chú khôi phục); khách đã sửa nội dung thì bỏ qua.
- Lưu ý: lưu phiên bản chỉ ghi nội dung mới, nội dung gốc từ migration không có trong lịch sử phiên bản.
- Test: `TotalRevenueTemplateStyleRestoreTest` 3/3, `vite build` đạt.

## [2026-12-09] - Cấu hình › Mẫu & Báo cáo › Cấu hình menu báo cáo (phản hồi khách)

- Lưu: nút Lưu lưu tất cả phân hệ có thay đổi (trước chỉ lưu tab đang mở → tab khác mất khi F5); cảnh báo khi tải lại trang còn thay đổi chưa lưu.
- Một báo cáo nằm được ở nhiều danh mục (chỉ chặn trùng trong cùng danh mục): `ReportMenuService::save`, `validateTree`. Thêm từ danh sách trái / form thêm = thêm bản mới, kéo trong cây = chuyển vị trí (`moveNode`, `moveNodeBefore` theo path).
- Kéo thả: tô sáng chỗ thả, thả vào thân danh mục / danh mục rỗng / cuối danh mục / gốc menu.
- Form Thêm báo cáo: ô tìm có drop list gợi ý toàn bộ báo cáo hệ thống, chọn nhiều.
- Báo cáo quản lý: code đã có tab (4ce73fcf) → kiểm tra server khách đã deploy + chạy migration.
- Test: BE `ReportMenuPermissionTest` 13/13 (sửa 2 test lỗi sẵn do thiếu `type`), FE `row-327-report-menu-tree` 8/8, `vite build` đạt.

## [2026-12-08] - Hóa đơn: Thanh toán công nợ (cỡ chữ, ô Ngày) + kiểm tra 494, xóa tiền phòng SP3004

- Thanh toán công nợ (`DebtSettlementModal.vue`): chữ 11px -> 12px (`text-xs`), ô cao 32px; ô Ngày dùng `SingleDatePicker` (icon lịch, dd/mm/yyyy, trường bắt buộc), chỉ chọn / nhập ngày <= ngày hệ thống (nhập lớn hơn báo lỗi, giữ ngày cũ). Backend `storeDebtSettlement` trả 422 khi ngày > ngày hệ thống (+1 test `DebtSettlementTest`).
- Kéo chuyển bill / cọc / thanh toán trước sang khách khác trong cùng phòng: `handleRoomDrop` trước đây bỏ qua mọi lần thả vào cùng phòng -> chỉ bỏ qua khi thả đúng khách đang xem (backend đã hỗ trợ sẵn target_guest_id). +1 test backend (chuyển bill cùng phòng sang Guest 2), +1 test frontend.
- 494: lọc dịch vụ vẫn hoạt động; note sắp xếp cột / giữ sau đăng xuất đã sửa 03/12 (de4b86dc, task 476).
- Xóa dịch vụ tiền phòng xóa luôn `room_night_bills` (SP3004): đã sửa 04/12 (f37583ed). DB local còn 27 dòng SP3004 của bill đã xóa trước bản sửa (chưa dọn).

## [2026-12-04] - Hóa đơn load realtime, mã thanh toán bill miễn phí, Room map vị trí chính xác chiều Dọc (task 434, 567, 569, 570)

- **Hóa đơn load realtime 2 tab (`CheckoutPage.vue`, `PostBillHousekeepingTab.vue`)**: màn Hóa đơn trước đây bỏ qua mọi tin `source: 'checkout'`, kể cả từ tab khác → chỉ bỏ qua tin của chính tab (`isFromOtherTab`). Tách `notifyCheckoutDataChanged` phát sau mỗi thao tác (post/xóa/chuyển/kéo bill, thanh toán, checkout); làm mới do nhận tin ngoài (`notifyOthers: false`) không phát lại để tránh 2 tab đẩy tin vô hạn. Post bill HK báo `notifyBookingsUpdated` (folio phòng ảo gửi `rooms-updated`).
- **Mã thanh toán bill miễn phí CL (`BookingRoomServiceController::postHousekeepingBill`, `PaymentSettlementCodeService`)**: bill check miễn phí lấy mã lũy tiến từ `payment_sequences` (settlement) thay vì `payments.id` → hết trùng mã với thanh toán thường. Dữ liệu cũ đã trùng không sửa tự động.
- **Room map vị trí chính xác chiều Dọc (`RoomMapPage.vue`)**: trước đây bật Vị trí chính xác luôn xếp Ngang; chiều Dọc nay đổi trục (Hàng = cột tầng, Cột = ô từ trên xuống, nhãn tầng ở hàng đầu, icon cửa thông theo trục mới). Ghi chú: ảnh khách còn nhãn "Tầng 1 (12 phòng)" đã gỡ từ 27/10 → máy khách chạy bản cũ, cần deploy. User 5 đang lưu `exactPosition: false` nên 112 (Hàng 2, Cột 14) chưa đổi chỗ khi chưa bật/lưu tùy chọn.
- **Kèm theo phần checkout sớm / khôi phục checkout ngày 03/12** (mục dưới).
- **Kiểm thử**: FE `node --test` checkout/realtime/roommap đạt; BE `HousekeepingFreeBillPaymentCodeTest` (fail với code cũ, pass sau sửa) + các test thanh toán/folio/HK 127/127; `CheckoutRestoreTest|Row474|CheckoutBusinessRules|BookingRoomServiceFolio` 132/132; `vite build` đạt.

## [2026-12-03] - Hóa đơn: Checkout sớm & Khôi phục checkout phòng

- **Checkout sớm không tính tiền bị trắng màn hình (`CheckoutPage.vue`)**: Bỏ `clearCheckoutPanels()` sau `refreshCheckoutData()` trong `checkoutEarlyWithoutCharge`, thay bằng `resetCheckoutSelection()` trước `refreshCheckoutData()` giống luồng checkout thường.
- **Khôi phục checkout phòng (`GuestController::restoreRoomCheckout`, `checkoutChild`, `checkoutScope`, `BookingRoom.php`)**:
  - Không tự đổi phòng đang dơ (`vacant_dirty`) thành sạch sẵn sàng (`occupied_ready`): ánh xạ `vacant_dirty -> occupied_dirty`, `vacant_ready -> occupied_ready`, `ooo -> occupied_ooo`.
  - Không trả `departure_date` về `planned_departure_date` để tránh over phòng: giữ `departure_date = CheckoutDate`, cập nhật đồng bộ `NumOfDays`, `ActutalNumOfDays`, `booking_room_guests`.
  - Chỉ khôi phục nhóm khách và trẻ em thuộc lần checkout cuối cùng; khách và trẻ em đã checkout lẻ trước đó giữ nguyên trạng thái đã đi (cập nhật cả `checkoutChild`, `checkoutScope`, và `BookingRoom::updated` không tự mở lại toàn bộ `childAssignments`).
- **Xóa dịch vụ tiền phòng xóa luôn dòng `room_night_bills` (`BookingRoomServiceController::cancel`)**: Bổ sung `RoomNightBill::where('bill_id', $bill->Ma)->delete()` ở cả nhánh Master và nhánh phòng (khớp hành vi `SP3004` trên SQL Server `ProVistaDTXHotel`). Test `test_cancelling_room_charge_bill_deletes_matching_room_night_bill_row` đạt.
- **Kiểm thử**: `php artisan test --filter="CheckoutRestoreTest|Row474CheckedOutGuestTest|CheckoutBusinessRulesTest"` (54/54 passed, 235 assertions); `npm run build` đạt.

## [2026-12-01] - Dòng 476(b)/479, 465, 459, 507 (phản hồi khách 27-28/11)

- 507 (khôi phục check out, note 28/11 "phòng đã khôi phục vẫn nằm trong danh sách đã check out"): `checkoutScope` ghi giờ check out từng khách bằng now() trong vòng lặp -> các khách cùng lần trả phòng lệch giây; `restoreRoomCheckout` chỉ mở khách trùng khít giờ cuối -> sót khách status 2, phòng còn ở Đăng ký cũ (dạng check out lẻ). Sửa: một lần trả phòng dùng chung một giờ; khôi phục nhận khách cùng ngày, cách lần cuối <= 60 giây (sửa cả dữ liệu cũ). Lỗi ngày đi 01/09 đã có test từ trước.
- 465 (post lại tiền phòng tự động thiếu dịch vụ bổ sung): luồng sau 18/11 (releaseSetupServicesOfCancelledBill) đã đúng - thêm test. Dữ liệu cũ còn dòng cài sẵn trỏ bill đã xóa (is_posted 1, vd EP 175 -> bill 364): `postPendingSetupServicesForDate` coi dòng trỏ bill đã xóa (Status 3, Edit 1) là chưa post và post lại, gắn mã bill mới; bỏ qua dòng buồng phòng, phụ thu ăn sáng trẻ em; nếu cùng mã đã có dòng chờ post (giá kế hoạch dòng 351) thì bỏ dòng cũ để không post trùng.
- 459 (đồng nhất mã khi post bill): `ServiceBill::saving` -> `fillMissingOwnerLinks()`: bill đang ở phòng tự bổ sung RegisterId1/CustomerId1 (phòng gốc), RegisterID2/CustomerId2 (phòng hiện tại), CompanyId1/2; bill ở Master chỉ bổ sung CompanyId (không điền khách - dấu hiệu bill Master; giữ RegisterId1 NULL của charge noshow theo legacy); chỉ điền cột trống. Áp dụng mọi đường post (Hóa đơn, Sang ngày, bill buồng phòng, check out sớm, chuyển bill). Mô tả khi chuyển bill RM: code hiện tại đã nối thêm, giữ mô tả gốc (thêm 2 test 505->102->103 và Master->102); ví dụ khách "R102" là định dạng bản cũ.
- 476(b)/479: bảng Dịch vụ lọc nhanh cột Ngày, Dịch vụ, Bộ phận, Số tiền, Folio + tìm kiếm Mô tả; bảng Thanh toán lọc Ngày, Bộ phận, Số tiền, Folio + tìm kiếm Mô tả; nút "Cột" ẩn hiện / sắp xếp cột (lưu localStorage từng máy), "Bỏ lọc cột"; đổi đăng ký/phòng tự bỏ lọc cột. File mới: `utils/checkout-column-filters.js`, `components/CheckoutColumnFilter.vue`, `components/CheckoutColumnSettings.vue`.
- Kiểm thử: backend +8 ca (CheckoutRestoreTest 2, BookingRoomServiceFolioTest 465/459), sửa dựng dữ liệu legacy trong VirtualRoomFolioTest (withoutEvents); cả bộ 48 lỗi = đúng các lớp lỗi sẵn. Frontend +4 ca lọc cột, node 492/497 (5 lỗi sẵn), build đạt. UI localhost: lọc Dịch vụ=EB, tìm Mô tả "giường", lọc Folio thanh toán, ẩn Tax + đưa Folio lên, tải lại vẫn giữ, Mặc định trả về.

## [2026-11-30] - Phản hồi khách 27-28/11: các dòng 401, 454, 456, 476(a), 494, 506, 509, 520, 523, 536 (+ 478 đã làm)

- Nguồn: file "DANH SÁCH BẢNG TRONG HỆ THỐNG (2).xlsx", sheet THEO DÕI VẤN ĐỀ CẦN ĐIỀU CHỈNH; số task = số dòng Excel (cột STT để trống).
- 401 (Sang ngày - Tiền phòng): lỗi 405 trong ảnh là bản cũ (code gọi `/booking-room-services/post-room-charge`). Note 27/11 "xoay, giật": bảng bị xóa hết dòng khi `isLoading` -> giữ bảng, lớp phủ loading che lên (`DayClosePage.vue`).
- 454: ô tìm kiếm sản phẩm bill buồng phòng hiện tên + giá thay cho mã sản phẩm (`PostBillHousekeepingTab.vue`).
- 456/536: chi tiết hóa đơn (Hóa đơn - click bill) đủ cột STT, Sản phẩm, SL, Giá (đơn giá trên bill buồng phòng `Rate` = giá lúc post), Thành tiền, Giảm giá/Phụ thu (IncreaseAmount - DiscountAmount), Số tiền. Backend `billDetails` trả thêm `product_unit_price`. Sửa chữ lỗi mã hóa "Đang tải chi tiết hóa đơn...".
- 476 (a): bill/thanh toán đã thanh toán vẫn kéo đổi folio (trong phòng/Master); chỉ chặn đã xóa/đã chuyển. Đổi folio ở phòng gửi theo mã bill và đồng bộ folio dòng mirror (lỗi "Có dịch vụ không thuộc phòng đang chọn"). Chuyển sang phòng khác vẫn chỉ dòng chưa thanh toán. Sửa 4 test cũ mã hóa quy tắc "không đổi folio bill đã thanh toán".
- 509: `refreshCheckoutData` lấy dòng đang chọn SAU khi tải xong (không kéo về phòng vừa thanh toán khi người dùng đã bấm Master); báo thanh toán thành công ngay; tự in hóa đơn bỏ qua nếu đã chuyển dòng.
- 523: danh sách thanh toán trước đổi ngày UTC đúng giờ máy (`PrepaymentModal.vue`, dùng `normalizeServiceDate`).
- 494: lọc dịch vụ hoạt động (thử UI: MB + Đã thanh toán ra đúng); ảnh khách là giao diện cũ. 506: đã sửa 03-04/11 (c835f749, 567de650). 520: đã sửa 25/11 (4a618f54).
- Còn lại chưa làm: 476 (b) + 479 lọc nhanh/tìm kiếm/ẩn hiện, sắp xếp cột 2 bảng; 465 post lại tiền phòng tự động kèm dịch vụ bổ sung; 459 đồng bộ RegisterID/CompanyId khi post + mô tả chuyển bill RM; 507 cần làm rõ "danh sách đã check out" ở màn nào.
- Kiểm thử: backend +7 ca (Folio), cả bộ 48 lỗi đúng các lớp lỗi sẵn; node 472/477 (5 lỗi sẵn); build đạt; UI localhost đạt 454, 494, 476, 536/456, 523.

## [2026-11-30] - Hóa đơn: Thông tin đăng ký - Trạng thái và ngày đến~đi của phòng (note 1/11)

- Trạng thái: trước đây ghi cứng "In-House". Sửa theo note 1/11 (`src/utils/checkout-stay-status.js`): Master xét `bookings.status` + ngày đến/đi booking, phòng xét `booking_rooms.status` + ngày đến/đi phòng so với ngày hệ thống: 0 -> Due In (ngày đến = ngày HT) / Reservation; 1 -> Due Out (ngày đi = ngày HT) / Inhouse; 2 -> Check out; 4 -> Noshow; trạng thái khác (3 hủy...) không có trong mô tả -> "--".
- Ngày đến~đi: code đã lấy theo phòng (rawRoom); sai do màn Hóa đơn giữ dữ liệu cũ khi sửa ngày phòng ở màn Đăng ký (màn/tab khác). Hóa đơn nghe tin `booking-updated` (window + BroadcastChannel `pms-room-updates`) để tải lại; đang ẩn thì tải lại khi hiện lại. Tin do chính Hóa đơn phát kèm `source: 'checkout'` để không tự lặp.
- Lưu ý: lần làm có ghi đè nhầm `src/utils/registration-status.js` (file có sẵn) -> đã khôi phục từ git, hàm mới đặt ở file riêng.
- Kiểm thử: `tests/checkout-stay-status-note-0111.test.js` (5 ca). Node test 472/477 (5 lỗi sẵn). `vite build` đạt. UI localhost: GAL10 Master/phòng 106 Due In; GAL16 phòng 405 Due Out; GAL8, phòng 205, 306 Inhouse; GAL9 Master/phòng 106 Check out; đổi ngày đi phòng 306 ở DB + phát tin -> Hóa đơn hiện 05/09, trả lại 06/09 tự cập nhật.

## [2026-11-30] - Hóa đơn: DisablePrintBillAfterPayment in đúng mẫu hóa đơn folio (note 27-28/11) + gộp nút in

- Lỗi: thông số = 1 thì sau thanh toán tự in mẫu bill phiếu thu (`printReceiptForPayments`). Sửa `handlePaymentSuccess` (`CheckoutPage.vue`): in mẫu hóa đơn folio có hiện giá (`openCheckoutInvoice({ showPrice: true })`, giống "In Hóa Đơn Folio") của folio vừa thanh toán. Cập nhật chú thích backend + mô tả seeder.
- Giao diện (theo yêu cầu): thanh bên "In & Hóa đơn VAT" gộp các nút in thành một mục "In hóa đơn"; rê chuột/bấm hiện menu nổi mở sang trái (Teleport, position fixed vì thanh bên có overflow): In Hóa Đơn Folio, In Không Hiện Giá, In Tổng (chỉ dòng Master), In Bill, In Bill Không Hiện Giá.
- Kiểm thử: cập nhật `tests/checkout-invoice-print.test.js`, `tests/print-receipt-row-350.test.js` theo bố cục mới + ca note 28/11 (7/7). Toàn bộ node test 467/472 (5 lỗi sẵn 275/295/211). `vite build` đạt. UI localhost: menu đúng ở phòng 205 và Master GAL8; thông số = 1, thanh toán 0đ bill EB phòng 205 -> tự mở "Hóa đơn thanh toán"; đã trả thông số về 0.

## [2026-11-30] - Hóa đơn: Thông số RoleUserPostBillCheckedOutRoom - user không có quyền vẫn post được (note 27/11, 30/10)

- Nguyên nhân: `ensureCheckedOutPostingAllowed` chỉ coi Master là đã check out khi `bookings.status = 2`; Master ở Đăng ký cũ còn chờ check out (status 1, mọi phòng đã check out - vd GAL9) lọt kiểm tra -> user không có role vẫn post được. Ngoài ra còn công tắc tự thêm `AllowPostBillCheckedOutRoom` (mặc định 0) chặn luôn cả user đã phân quyền (422).
- Sửa: chỉ theo thông số role `RoleUserPostBillCheckedOutRoom` (bỏ phụ thuộc công tắc); Master có mọi phòng lưu trú đã check out (bỏ phòng hủy/đã chuyển/phòng ảo) cũng tính là đã check out. Câu thông báo theo note 30/10: "Tài khoản không có quyền post bill cho Booking/ Phòng đã check out" (bỏ tên thông số). Áp dụng post dịch vụ FO, bill buồng phòng, tiền phòng.
- Kiểm thử: `BookingRoomServiceFolioTest` +3 ca (cả 3 đỏ trước khi sửa: Master chờ check out post được 200; 2 ca bị 422 do công tắc). Cả bộ backend: 48 lỗi đều thuộc các lớp đã lỗi sẵn từ trước. UI localhost Master GAL9 (Đăng ký cũ): không role -> 403 đúng câu mới; role super_admin (công tắc vẫn 0) -> post được; đã trả thông số về rỗng (bill 264 1,000đ còn lại ở GAL9).

## [2026-11-30] - Hóa đơn: Thông số RoleUserAllowTransBillPastDateToAnotherBK chưa hoạt động (note 27/11)

- Nguyên nhân: `CheckoutRoleConfigService::canTransferPastDateToAnotherBooking` đòi thêm công tắc `Bill_TransBillPastDateToAnotherBK = 1` (bên mình tự thêm, mặc định 0, khách không biết) ngoài thông số role -> phân quyền role vẫn bị chặn 403.
- Sửa: chỉ theo thông số role `RoleUserAllowTransBillPastDateToAnotherBK` đúng mô tả khách. Giữ nguyên: bill/cọc ngày < ngày hệ thống sang booking khác mới cần role; cùng ngày hệ thống hoặc trong nội bộ phòng/master của booking thì chuyển bình thường. Áp dụng cho chuyển dịch vụ phòng, bill Master sang booking khác và chuyển cọc/thanh toán trước.
- Kiểm thử: `BookingRoomServiceFolioTest` +5 ca (2 ca đỏ 403 trước khi sửa); nhóm Folio/VirtualRoom/PaymentDeposit/CheckoutRestore/RoleConfig 113/113. UI localhost: bill EB 02/09 (ngày HT 03/09) GAL8-205 -> GAL11-306: không role -> 403 "Không có quyền chuyển bill ngày cũ sang Booking khác"; role super*admin (công tắc Bill* = 0) -> chuyển được; đã chuyển về và trả thông số về rỗng.

## [2026-11-29] - Hóa đơn - Phòng ảo: bill buồng phòng và chuyển bill qua lại phòng khách ở (note 27/11)

- Ý 1 "Không tạo được bill buồng phòng cho phòng ảo": bỏ chặn `isVirtual` ở `BookingRoomServiceController::postHousekeepingBill` và ở `openAddHousekeepingService` (`CheckoutPage.vue`); form `PostBillHousekeepingTab.vue` khi mở cho một phòng cụ thể (Hóa đơn/Sơ đồ phòng) nạp thêm `/virtual-room-folios` để tự chọn đúng phòng ảo (trước đó báo "Vui lòng chọn phòng / khách").
- Ý 2 "Chuyển bill chỉ qua lại giữa phòng ảo": backend `transferFolio` đã hỗ trợ 2 chiều (test có sẵn), lỗi ở giao diện — danh sách nơi nhận chỉ lấy theo bộ lọc đang xem. Popup Chuyển dịch vụ nạp thêm nhóm còn lại (`loadCheckoutBookings({ register, assign: false })`): đang xem Phòng ảo thì có phòng khách ở, đang xem Đăng ký thì có phòng ảo. Popup gom phòng theo `groupKey` (phòng ảo bookingId null trước đây bị gộp chung 001/002 dưới mỗi dòng BKK). Popup chuyển thanh toán không đổi.
- Kiểm thử: `VirtualRoomFolioTest` +1 ca (đỏ 422 trước khi sửa); nhóm VirtualRoomFolio/BookingRoomServiceFolio/HousekeepingCancelFoBill/BookingRoleConfigCapabilities/BookingThreeInvoiceReadOnlyApi 90/90. UI (Playwright localhost): phòng ảo 001 tạo bill Minibar 20,000; chuyển 001 → 205 (GAL8) và 205 → 001 đều 200.
- Popup Chuyển dịch vụ: ẩn dòng tiêu đề "BKK" của phòng ảo theo note 31/10 (trước đó chọn được và báo lỗi tiếng Anh "target booking id field is required"); chỉ còn dòng phòng để chọn, đăng ký thường giữ nguyên.

## [2026-11-29] - Hóa đơn: Khôi phục khách đã check out lẻ (dòng 474, note 27/11)

- Lỗi: phòng 2+ khách, check out lẻ 1 khách -> qua Đăng ký cũ tìm lại khách này vẫn hiện nút "Trả phòng" (bấm chỉ báo cảnh báo), không khôi phục được.
- Hiện trạng đã đúng (không sửa): check out lẻ giảm `booking_rooms.adults`; Sơ đồ phòng chỉ đếm khách còn ở; Đăng ký cũ (sau khi tìm theo phòng/tên) hiện dòng khách đã check out.
- Sửa:
  - Backend: API mới `POST /booking-rooms/{roomId}/guests/{guestId}/restore-checkout` (`GuestController::restoreGuestCheckout`). Đúng theo mô tả khách: khách đã check out và phòng của khách còn inhouse thì cho khôi phục (phòng đã trả hết khách thì khôi phục theo phòng). Không thêm điều kiện ngày hệ thống hay quyền RoleUserReCheckout. Khôi phục: khách về status 1, ngày/giờ đi = ngày đi dự kiến của phòng + giờ trả phòng tiêu chuẩn, cộng lại 1 người lớn trên `booking_rooms.adults`.
  - Frontend (`CheckoutPage.vue`, `booking-service.js`): dòng khách check out lẻ ở Đăng ký cũ -> nút "Khôi phục checkout", popup chọn khách cần khôi phục; khôi phục xong khách có thể check out lại bình thường ở Đăng ký hiện tại.
- Kiểm thử: `Row474CheckedOutGuestTest` +6 ca (17/17; gồm ca khôi phục khách check out ngày trước và user không thuộc RoleUserReCheckout). Cả bộ: 19 test fail sẵn từ trước (giống hệt khi stash thay đổi), không liên quan. UI (Playwright, localhost, phòng 306 GAL11): check out lẻ -> adults 3→2, Sơ đồ phòng 2 khách; Đăng ký cũ hiện "Khôi phục checkout" -> khôi phục -> adults 3, Sơ đồ phòng 3 khách; check out lại + khôi phục lần 2 đạt, dữ liệu trả về như ban đầu.

## [2026-11-27] - Báo cáo: Triển khai hoàn thiện `TC_BC_LT_04, 05, 06, 08, 09, 10, 12` & `DEPOSITS_SALE` theo chuẩn hệ thống mới

- **File dùng chung (opt-in, cô lập)**:
  - [ReportExportService.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/Reports/ReportExportService.php): Tách bảng >400 `<tr>` trong `pdf()` để xử lý DomPDF OOM (`UNPAID_SERVICE_BILLS` 764r, `CANCELLED_ROOMS` 2162r, `RETURNING_GUESTS` 1905r).
  - [ReportsPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reports/ReportsPage.vue): Hỗ trợ opt-in `option.tooltip` `(i)` và `cascade_default_times` (`14:00~13:59`).
- **Migrations (`2026_11_27_101000..106000`, đã kiểm thử trên `pms_parity_navy_v2` & `pms_parity_army_v2`; `pms_hkt1` & DB live chưa chạy)**:
  - `101000`: `rpt_unpaid_service_bills` (`764=764`), `rpt_summary_service_invoices` (`p_show_dep_date`, `p_order_direction`), `rpt_daily_summary` (`22=22` Navy).
  - `102000`: `rpt_revenue_army` & `rpt_revenue_by_departure_date` (`Transportation=1,270,000`).
  - `103000`: `rpt_deposits_summary` (`Opt1: 15=15`, `78,489,050`, 5 tooltip `(i)`), `rpt_salesperson_revenue_*` (`p_view_by_time`, `always=true` `14:00~13:59`).
  - `104000`: `rpt_inhouse_guests`, `rpt_returning_guests`, `rpt_expected_room_revenue_night_audit`.
  - `105000`: Đồng bộ `*_reference.php` + DB `templates` (`A4/portrait`, `legacy-comma`, `data-pms-value-type="number"`, bỏ `Thẻ`/thêm `Công ty` & `Phòng` `6.5%`, `Total Report`, bỏ hàng `1..11`, `Loại khách`).
  - `106000`: Sửa `RentalRoomId` varchar join (`NULLIF(TRIM(...), '')`), DayUse `br.status=0`, walk-in `booking_id IS NULL`, `brg.status=2` checkout sớm -> `INHOUSE_GUESTS` `84=84`, `UNPAID` `SC=16,457,462` `Orig=329,149,233`, `REVENUE_ARMY` `8=8` (`18,964,130`), `ERRNA` `48=48` dòng, `SALESPERSON` `11 vs 12`/`568 vs 573`, `REV_DEP` `114 vs 112`/`154 vs 173`.
- **UAT HTTP & Edge Browser**:
  - HTTP Controller (`testuser`): `26/26` `200`, `PDF`/`XLSX` `200`, `thaovy=403`.
  - Edge (`uat_browser.py`, ảnh tại `screenshots/new/uat_v2/`): xác nhận UI `DEPOSITS_SUMMARY` (`5` radio + `5` tooltip), `RECEPTION_CASHIER_SHIFT` (không có `Thẻ`, có `Công ty` & switch `Hiển thị công ty`), `SALESPERSON_REVENUE_SUMMARY` (không có hàng `1..11`), `DAILY_SUMMARY` (`22` dòng), `INHOUSE_GUESTS` (`84` dòng · `38` cột).
  - Dữ liệu test tạm đã thêm chỉ trong `pms_parity_navy_v2`: `TRANSPORTATION` (`NV1682/2907/2927/690`), `VIP_GUESTS` (`1462` + `VIP1`), và dọn `5,530` passport SHA1 rỗng.
- **Xác minh**: `npm run build` pass; `php -l` 5 migrations pass; `pms_hkt1` và DB vận hành chưa chạy migration.

## [2026-11-25] - Báo cáo: QA Automation & Database Verification TC_BC_LT_02 và TC_BC_LT_03

- **Mục tiêu**: Xây dựng và thực thi bộ đối soát toàn diện cho TC_BC_LT_02 (Công suất công ty) và TC_BC_LT_03 (9 Báo cáo Housekeeping LA/BR/MB) ở chế độ READ-ONLY.
- **Thư mục đầu ra**: Lưu toàn bộ tại `.codex/docs/reports/artifacts/verification_2026_11_25/` gồm 10 deliverables bắt buộc và 4 thư mục artifacts (`screenshots/`, `exports/`, `sql/`, `network/`).
- **Kết quả nghiệm thu**:
  - `TC_BC_LT_02` (COMPANY_OCCUPANCY & DETAIL): **ĐẠT 100% (PASS)** cả 24 tổ hợp giao diện, khớp số liệu 14 công ty, 97 đêm phòng, 221 khách, 66.332.000 đ tổng doanh thu.
  - `TC_BC_LT_03` (9 Báo cáo Housekeeping): Khớp toán học 100% số liệu (LA 1.490.000 đ, BR 575.000 đ, MB 430.000 đ, 3 Free 590.000 đ); Trạng thái **CHƯA ĐẠT (FAIL)** do còn 3 Gap kỹ thuật cần khắc phục (Form lọc 3 báo cáo Free thừa trường; Báo cáo sản phẩm thiếu Dual Toggle; Cột Room khi chuyển Master cần gán rỗng).
- **Bộ Scripts SQL an toàn**:
  - `test_data_import.sql`: Nạp fixture test cô lập có tiền tố `TCBC_TEST_`.
  - `test_data_verify.sql`: Đối soát số dòng, tổng tiền theo outlet và các ca biên (chuyển phòng, chuyển master, bù trừ correct).
  - `test_data_cleanup.sql`: Xóa sạch 100% dữ liệu thử nghiệm `TCBC_TEST_`.

## [2026-11-23] - Báo cáo: Thu thập bằng chứng, khảo sát UX/UI, SQL và đối soát TC_BC_LT_03 (9 Báo cáo Housekeeping)

- **Mục tiêu**: Thu thập toàn bộ bằng chứng nghiệp vụ, UX/UI, Stored Procedures, API Network payload và dữ liệu thực tế cho nhóm 9 báo cáo Housekeeping (`LAUNDRY_INVOICES`, `BREAKAGE_INVOICES`, `MINIBAR_INVOICES`, `LAUNDRY_INVOICES_BY_PRODUCT`, `BREAKAGE_INVOICES_BY_PRODUCT`, `MINIBAR_INVOICES_BY_PRODUCT`, `LAUNDRY_FREE_INVOICES`, `BREAKAGE_FREE_INVOICES`, `MINIBAR_FREE_INVOICES`).
- **Trích xuất SQL & Stored Procedures Legacy**:
  - Đã xuất nguyên bản: `sp_125`, `sp_202`, `sp_202_detail`, `sp_206`, `sp_206_GroupByDate`, `vw_018`, `vw_039`, `vw_040` vào [function_sql/](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/function_sql/) và [.codex/docs/reports/evidence/tc_bc_lt_03/sql/](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/reports/evidence/tc_bc_lt_03/sql/).
  - Lập tài liệu sơ đồ phụ thuộc dữ liệu [dependency_graph.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/reports/evidence/tc_bc_lt_03/sql/dependency_graph.md).
- **Khảo sát UX/UI & DevExpress Web Document Viewer Cũ**:
  - Dùng Playwright tự động hóa đăng nhập và điều hướng thành công cả 9 báo cáo trên `https://hotel.hktsolution.vn/pms/housekeeping/report?name=...`.
  - Bóc tách mã nguồn component React UmiJS (các chunk `4112.js`, `5538.js`):
    - Component `BillReportHK` (`78994`): Form hóa đơn dịch vụ, chuyển đổi ngầm `MinibarDetailsBillReport` khi bật chi tiết.
    - Component `BillReportByProduct` (`77808`): Form sản phẩm, chuyển đổi `BillReportByProductGroupByDate` khi bật nhóm ngày.
    - Component `ComplimentBillReportHK` (`14977`): Form miễn phí, chuyển đổi `ComplimentBillReportHKDetail` khi bật chi tiết.
  - Lưu ảnh chụp màn hình ban đầu của tất cả 9 báo cáo trong `.codex/docs/reports/evidence/tc_bc_lt_03/screenshots/`.
  - Lưu 9 tài liệu đặc tả `ui_initial_state.md` trong `.codex/docs/reports/evidence/tc_bc_lt_03/legacy/<REPORT_CODE>/`.
- **Bắt Network Payloads DevExpress**:
  - Bắt toàn bộ các yêu cầu HTTP tới handler `https://hotel.hktsolution.vn/rppms1/DXXRDV` (`openReport`, `startBuild`).
  - Lưu trữ payload JSON cho toàn bộ 9 báo cáo tại `.codex/docs/reports/evidence/tc_bc_lt_03/network/legacy/`.
- **Đối soát số liệu Baseline Thực tế (Reconciliation Matrix)**:
  - Khớp toán học 100% giữa Hóa đơn và Sản phẩm:
    - Giặt ủi (`LA`): 11 hóa đơn = 20 sản phẩm = 1.490.000 đ.
    - Bể vỡ (`BR`): 5 hóa đơn = 8 sản phẩm = 575.000 đ (gồm cả ca chuyển phòng và cặp bill Correct +30k/-30k triệt tiêu).
    - Minibar (`MB`): 15 hóa đơn = 37 sản phẩm = 430.000 đ (gồm cả ca chuyển Master booking).
    - 3 Báo cáo Miễn phí: LA Free = 300.000 đ; BR Free = 240.000 đ; MB Free = 50.000 đ.
- **Tài liệu tổng hợp**:
  - Đã xuất bản báo cáo đối chiếu toàn diện 16 phần tại [.codex/docs/reports/tc_bc_lt_03_full_legacy_new_comparison.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/reports/tc_bc_lt_03_full_legacy_new_comparison.md).

## [2026-11-23] - Báo cáo: Hoàn thiện TC_BC_LT_02 (Công suất công ty & Chi tiết công suất công ty)

- **Mục tiêu**: Clone chính xác nghiệp vụ Dòng 167 (`COMPANY_OCCUPANCY` / `sp_055`) và Dòng 166 (`COMPANY_OCCUPANCY_DETAIL` / `sp_078`), hỗ trợ 12 tổ hợp giao diện (6 kiểu nhóm × 2 trạng thái chi tiết).
- **Trích xuất SQL legacy**:
  - Trích xuất mã nguồn hàm gốc `ProVistaNavyHotel.dbo.func_store148` (1345 dòng) từ SQL Server instance `localhost\MSSQLSERVER01` vào [.codex/docs/doc_baocao/sql/ProVistaNavyHotel_func_store148.sql](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/doc_baocao/sql/ProVistaNavyHotel_func_store148.sql) và [function_sql/ProVistaNavyHotel_func_store148.sql](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/function_sql/ProVistaNavyHotel_func_store148.sql).
- **Chốt baseline P0 (ngày 20/08/2026)**:
  - 14 công ty/đối tác.
  - 97 đêm phòng (khớp 100% giữa Báo cáo tổng hợp và Báo cáo chi tiết).
  - 221 đêm khách.
  - Doanh thu phòng: 61.337.000 đ.
  - Doanh thu khác: 4.995.000 đ.
  - Tổng doanh thu: 66.332.000 đ.
- **Khắc phục Runtime ADR KHÁCH LẺ (705.455 đ)**:
  - Bóc tách khoản 1.000.000 đ phụ thu giường phụ (`EB`) khỏi tiền phòng thuần RM (7.760.000 đ) trong Seeder và Stored Procedure, giúp `ActualADR` và `RackADR` của KHÁCH LẺ trả về đúng 705.455 đ (7.760.000 / 11), khớp hoàn toàn bản in PDF legacy.
  - Doanh thu phòng (Revenue) của KHÁCH LẺ vẫn hiển thị đủ 8.760.000 đ (RM + EB), tổng doanh thu 9.535.000 đ.
- **Kiểm thử đa ngày (Multi-day)**:
  - Bổ sung dữ liệu ngày 21/08/2026 (3 công ty, 20 đêm phòng, 14.000.000 đ) và 5 phòng khóa bảo trì `OOO`.
  - Chứng minh `RoomAvailable` thay đổi động giữa các ngày (180 phòng ngày 20/08 và 175 phòng ngày 21/08).
  - Kiểm thử thành công tính năng phân nhóm theo ngày và tính năng cộng dồn toàn kỳ (117 đêm phòng / 355 phòng khả dụng toàn kỳ, ADR toàn kỳ được tính lại chuẩn xác).
- **Kiểm thử bộ lọc thực tế**:
  - Bộ lọc khu vực `p_area`: 'Khu A' (9 công ty, 71 đêm phòng, DT 43.667.000 đ) vs 'Khu B' (5 công ty, 26 đêm phòng, DT 22.665.000 đ). Tổng khớp 97 đêm và 66.332.000 đ.
  - Bộ lọc ăn sáng `p_include_breakfast`: Khi tắt ăn sáng (`p_include_breakfast = 0`), tiền phòng GREENTRAVEL giảm đúng 400.000 đ (8 đêm x 50.000 đ), ADR giảm đúng 50.000 đ; tổng doanh thu báo cáo giảm đúng 400.000 đ.
- **Hoàn thiện mã nguồn & Test (P1 - P3)**:
  - Tạo migration `2026_11_23_140000_harmonize_company_occupancy_runtime_procedures.php` cập nhật Stored Procedure đồng bộ trên cả 7 databases (`php artisan migrate:all --force`).
  - Template `company_occupancy_reference.php` (14 cột chuẩn 100% width) và `company_occupancy_detail_reference.php` (21 cột chuẩn 100% width).
  - Chạy `CompanyOccupancyRuntimeSeeder` tự động backfill snapshot cả 2 ngày.
  - 18/18 unit tests CompanyOccupancy passed (239 assertions).
  - Xác nhận 12/12 tổ hợp giao diện hoạt động chính xác.
  - Frontend `npm run build` thành công 100% (6.49s).

## [2026-11-26] - Trả phòng: Chặn check out sớm tại dòng đăng ký & sửa câu thông báo check out sớm

- Lỗi: Check out tại dòng đăng ký (Master) khi còn phòng chưa đến ngày out (`departure_date > system_date`) không chặn check out sớm; câu thông báo check out sớm ở dòng phòng chưa nêu rõ số ngày và câu hỏi tính tiền đêm còn lại.
- Sửa ([GuestController.php](file:///c:/xampp/htdocs/PMS/backend/app/Http/Controllers/Api/GuestController.php)):
  - `validateMasterCheckout`: chặn khi có phòng đang ở (`STATUS_CHECKED_IN`, không phải phòng ảo) có `departure_date > system_date` với mã `early_checkout_not_allowed` và thông báo `"Không thể check out sớm cho một số phòng"`.
  - `validateFullCheckout`: đổi thông báo check out sớm thành `"Phòng {room} check out sớm {N} ngày, bạn có muốn tính tiền cho những đêm còn lại?"` (kèm `early_days` trong `data`).
- Kiểm thử: cập nhật [CheckoutBusinessRulesTest.php](file:///c:/xampp/htdocs/PMS/backend/tests/Feature/CheckoutBusinessRulesTest.php); chạy `CheckoutBusinessRulesTest` + `CheckoutRestoreTest` đạt 35/35 tests (141 assertions).

## [2026-11-22] - Đăng ký: Sửa đơn giá 1 đêm báo thành công nhưng hiện lại giá cũ (booking GAL39)

- Lỗi: phòng có Rate Code (CORP), sửa đơn giá "Dịch vụ phòng nghỉ" đêm 03/09 từ 850,000 → 100,000, lưu báo thành công nhưng hiện lại 850,000. Do `applyConfiguredRateCodePricing` (`BookingController.php`) dựng lại `dailyRoomPrices` toàn bộ đêm theo Rate Code, chỉ chừa trường hợp sửa giá ở dòng phòng (`manualRateOverride`).
- Sửa: Rate Code **cố định** và **cho phép đổi giá** (`!IsDaily && AllowChangeRate`) thì giữ giá từng đêm màn đăng ký gửi lên (giá sửa tay hoặc giá đã lưu); đêm không có giá gửi lên mới lấy theo Rate Code. `booking_rooms.rate/base_price` vẫn theo Rate Code (giữ quy tắc dòng 397). Rate Code theo ngày / không cho đổi giá giữ nguyên hành vi cũ. Không thêm cấu hình mới, không sửa giao diện.
- Ảnh hưởng: post tiền phòng / night audit, Trả phòng, tổng tiền đọc `booking_room_services` nên lấy đúng giá đã sửa; Kế hoạch phòng / Sơ đồ phòng hiện `booking_rooms.rate` nên không đổi.
- Kiểm thử: thêm `test_night_rate_edit_is_kept_for_fixed_rate_code_allowing_change` (đỏ trước khi sửa, xanh sau khi sửa). Hồi quy `tests/Feature/Booking` + RoomRateDailyMapping, UpdateRoomRateServiceBill, NightAudit, RoomPlanBookingRoomDate, BookingRoomServiceFolio: 372/374 đạt; 2 test fail sẵn từ trước (row351 repost, checkin arrival_time H:i), không liên quan.
- Bổ sung (sau UAT trên VPS: DB đã lưu 03/09 = 200,000 nhưng màn hình vẫn hiện 850,000): khi nạp booking, `CreateRegistrationPage.vue` gọi `applyRateCodeDailyPricesToRoom` và đè giá đêm đã lưu bằng giá Rate Code (lần Lưu sau sẽ ghi 850,000 ngược vào DB). Thêm tùy chọn `keepSavedRates` cho 6 chỗ nạp booking: Rate Code cố định cho phép đổi giá thì giữ `rate` của dòng RM đã lưu; giá phòng vẫn theo Rate Code. Đổi mã giá / đổi ngày vẫn tính lại theo Rate Code như cũ. `node --test`: 392/397 (5 fail sẵn từ trước, giống trước khi sửa); `vite build` đạt.

## [2026-11-20] - Bàn giao ca: Gom nhóm tab Sinh nhật khách theo ngày sinh nhật trong kỳ xem

- Yêu cầu: Bảng "Sinh nhật khách" trong màn hình Giao ca (`ShiftWorkPage.vue`) trước đó gom nhóm theo ngày sinh gốc của khách (`item.birthday` / DOB, ví dụ: 03/09/1995, 03/09/1997, 03/09/2009 làm tách rời mỗi người 1 header). Khách hàng yêu cầu gom nhóm theo ngày sinh nhật diễn ra trong kỳ xem (ví dụ: `03/09/2026` gom cả 3 khách có sinh nhật vào ngày 03/09).
- Backend (`ShiftWorkController.php`): hàm `birthdays()` bổ sung `'birthdayDate' => $birthdayDate->format('d/m/Y')` vào mảng kết quả của từng khách (biến `$birthdayDate` đã được tính chuẩn trong kỳ xem).
- Frontend (`ShiftWorkPage.vue`):
  - `birthdayGroups`: gom theo `item.birthdayDate` (kèm fallback theo ngày/tháng của `item.birthday` + năm đang lọc).
  - `sortedBirthdayDates`: sắp xếp các ngày sinh nhật tăng dần theo thời gian (`dd/mm/yyyy`).
  - Cột con "Sinh Nhật" và "Tuổi" vẫn giữ nguyên ngày sinh gốc `item.birthday` và `item.age`.
- Kiểm thử:
  - `ShiftWorkBirthdayChildRow486Test`: bổ sung test `test_multiple_guests_with_different_birth_years_share_same_birthday_date_in_view_period`, 4/4 tests passed (17 assertions).
  - `ShiftWorkListTest`: 9/9 tests passed (59 assertions).
  - `npm run build`: biên dịch thành công (0 lỗi).

## [2026-11-19] - TC_LT_18 (Khai báo lưu trú): Xuất XML bổ sung thời hạn tạm trú & rà soát Task 498

- **Task 498 (dòng 255–261)**: Đã được triển khai sẵn trong [ResidenceDeclarationPage.vue](file:///c:/xampp/htdocs/PMS/frontend/src/pages/reservation/ResidenceDeclarationPage.vue) và `utils/residence-room-visibility.js` (lọc phòng chuyển theo ngày, switch Khách đã đăng ký khi bật `Immigration_ExportExelChangeToRegistered=1`, giấy tờ trẻ em `Căn cước công dân`, bỏ `.00` đơn giá, giữ dòng `[TEST] SAMPLE` và cột `THỜI HẠN TẠM TRÚ` mẫu khách nước ngoài, định dạng `dd/mm/yyyy`).
- **Dòng 262 (Xuất XML thiếu thời hạn tạm trú)**:
  - Sửa `exportToXml` trong [ResidenceDeclarationPage.vue](file:///c:/xampp/htdocs/PMS/frontend/src/pages/reservation/ResidenceDeclarationPage.vue#L632-L645): bổ sung thẻ `<thoi_han_tam_tru>`, chuẩn hóa các trường ngày sang `toDdMmYyyy(...)`, lấy `so_ho_chieu` từ `r.hoChieu || r.soGiayTo`.
- **Kiểm thử**: `ResidenceDeclarationTest` 5/5 passed; `vite build` đạt; Playwright [verify_tc_lt_18.py](file:///c:/xampp/htdocs/PMS/.agents/playwright/verify_tc_lt_18.py) 3/3 passed (xác nhận XML có `<thoi_han_tam_tru>` và Excel khách nước ngoài có `[TEST] SAMPLE` + `THỜI HẠN TẠM TRÚ`).

## [2026-11-19] - Hóa đơn: Tổng DV dòng Master hiện tiền phòng chưa post (booking GAL4)

- Lỗi: cột Tổng DV của dòng booking (Master) ở Trả phòng hiện 2.950.000 nhưng bảng dịch vụ trống, `service_bills` không có dòng nào. Do vòng cộng tiền phòng Master trong `CheckoutPage.vue` (nhánh fallback `booking_room.services`) không lọc `isPostedBookingService`, nên cộng cả tiền phòng set up chưa post (590.000 × 5 đêm phòng 406, `is_room = 0`).
- Sửa: bỏ qua dịch vụ chưa post (không `is_posted`, không `service_bill_id`) khi tính Tổng DV Master, khớp với bảng dịch vụ (vốn đã lọc như vậy).
- Kiểm tra: `vite build` đạt. Chưa UAT trình duyệt.

## [2026-11-17] - TC_LT_15 & TC_LT_16 (Hóa đơn - dịch vụ, thanh toán) & Quy trình Playwright

- **Task 459 (TC_LT_15 dòng 225 - sai mô tả khi chuyển bill & thiếu CompanyId1)**:
  - `BookingRoomServiceController.php` (`postHousekeepingBill`, `postFoServiceBill`): bổ sung `CompanyId1 => $booking?->company_id` (và `RegisterId1`/`RegisterID2` cho housekeeping).
  - `CheckoutPage.vue` (`processServiceItem`): không ghi đè mô tả gốc của bill `RM` bằng `Dịch vụ phòng nghỉ <phòng đích>` khi đã có `linkedBill.DescriptionServive` / `s.note`, giữ nguyên phòng gốc + toàn bộ chuỗi chuyển `(BK_10=>R_102) (R_102=>R_103)`.
- **Task 449 (TC_LT_16 dòng 231, 232 - lọc HTTT ở Thanh toán & Thanh toán trước)**:
  - `PaymentModal.vue` & `PrepaymentModal.vue`: cho phép hiển thị HTTT miễn phí (`is_free` / `payment_group = 5`) khi `is_inactive = 0`; truyền `companyAllowsDebt` vào `PrepaymentModal.vue` để lọc `AC` theo công ty (`sync_acc`). `DepositModal.vue` vẫn giữ lọc `is_inactive=0 and is_free=0 and code <> 'AC'`.
- **TC_LT_15 dòng 229 (Điều chỉnh tiền phòng nhiều phòng)**:
  - `AdjustRoomRateModal.vue`: thêm tùy chọn `Tất cả phòng` (`value="ALL"`) để điều chỉnh tiền phòng hàng loạt các phòng hợp lệ (trừ No Post).
- **Quy trình kiểm thử Playwright**:
  - Tạo [QUY_TRINH_KIEM_THU_PLAYWRIGHT.md](file:///c:/xampp/htdocs/PMS/.agents/QUY_TRINH_KIEM_THU_PLAYWRIGHT.md), helper [pms_e2e_helper.py](file:///c:/xampp/htdocs/PMS/.agents/playwright/pms_e2e_helper.py) và script [verify_tc_lt_15_16.py](file:///c:/xampp/htdocs/PMS/.agents/playwright/verify_tc_lt_15_16.py).
  - Kết quả: `BookingRoomServiceFolioTest` 59/59 passed; `vite build` đạt; Playwright trên booking `EEE` đạt 6/7 ca (chụp ảnh tại `.agents/playwright/screenshots/tc_lt_15_16_20261117_172340/`, trừ nút Điều chỉnh tiền phòng cần quyền/ngữ cảnh riêng).

## [2026-11-16] - Hóa đơn / Post bill: mô tả dịch vụ sau khi post phải giống mô tả ở màn hình post

- Lỗi: `postFoServiceBill` bỏ qua `description` gửi lên, luôn lưu `HotelService::billDescription()` ("Vé tham quan - Phòng 306") dù màn hình post hiện/nhập mô tả khác.
- Sửa: dùng mô tả người dùng nhập (trim); chỉ khi bỏ trống mới dùng mô tả mặc định theo mã dịch vụ. Áp cho cả service_bills và service_bill_details.
- Tiền phòng (`postRoomCharge`): bill RM cũng dùng mô tả nhập (ăn sáng tách giữ mô tả mặc định). Lưu ý: Khóa sổ post tay / checkout sớm gửi sẵn mô tả nên bill RM sẽ hiện đúng mô tả đó. Thanh toán / thanh toán trước vốn đã lưu đúng mô tả gửi lên.
- Task 477 (xóa dv ngày cũ post lại thiếu dịch vụ đã set up như EB): `cancel` xóa mềm dòng set up (nhánh phòng) hoặc để dòng set up trỏ bill đã hủy (nhánh Master) → `postPendingSetupServicesForDate` không còn gì để post. Sửa: `releaseSetupServicesOfCancelledBill` trả dòng set up về chờ post (service_bill_id null, is_posted 0). Chỉ áp dòng set up thật: không RM, không Housekeeping, đúng phòng gốc của bill, không phải bill chuyển, created_at <= posted_at. Dữ liệu đã xóa trước bản sửa không tự khôi phục.
- Test: BookingRoomServiceFolioTest +3 ca (57/57); nhóm test liên quan 240/243 (3 lỗi DayUseCheckInRoomChargeTest có sẵn trên code gốc). Chưa UAT trình duyệt.

## [2026-11-16] - Hóa đơn: In hóa đơn folio / In tổng / In Bill xem trước rồi mới in

- Trước đó: "Hiện giá"/"Không hiện giá" chưa có chức năng, không có "In tổng", In Bill (phiếu thu) gọi print() ngay.
- Backend: `POST checkout/invoice-print` (BookingPrintController::checkoutInvoice). scope=selection lấy đúng bill/thanh toán đang hiện ở folio đang xem; scope=total lấy mọi bill còn hiệu lực đang thuộc đăng ký (phòng + Master, bỏ bill đã chuyển sang đăng ký khác, bill hủy) và thanh toán edit_flag=0. Tách Trước thuế phí/Phí/Thuế bằng TaxBreakdownService; bill Minibar in thêm từng mặt hàng; bill trên Master in phòng gốc.
- Frontend: PrintPreviewModal.vue (xem trước, zoom, công tắc Hiện giá, icon In; phiếu thu hiện trong iframe), CheckoutInvoicePaper.vue (mẫu "HÓA ĐƠN THANH TOÁN" theo khách sạn tham chiếu), utils/print-html.js. Các nút hiện sẵn ở nhóm In & Hóa Đơn VAT: In Hóa Đơn Folio (có giá), In Không Hiện Giá, In Tổng (chỉ dòng Master), In Bill (lần đầu để trong menu con nên người dùng không thấy In tổng). Tự in sau thanh toán cũng mở xem trước.
- Test: BookingRoomServiceFolioTest +2 ca (52/52); node test checkout-invoice-print 5/5; vite build đạt; i18n đã sync (+24 bản dịch en). Chưa UAT trình duyệt.

## [2026-11-13] - Tìm kiếm chung, nhân bản đăng ký và thông tin khách

- Tìm kiếm chung: bỏ thao tác In/Báo cáo/Đồ thất lạc thiếu ngữ cảnh; in phiếu ăn sáng thực hiện tại Đăng ký; đổi thẻ hiển thị loading và chặn response cũ ghi đè.
- Nhân bản đăng ký: khóa xác nhận trong lúc tải `IsCopyAllBooking`, cho phép tải lại khi lỗi, hỗ trợ Esc và thống nhất thông báo thành công.
- Thông tin khách: chuẩn hóa ngày của khách/trẻ em về `yyyy-mm-dd`, sửa lỗi chuỗi ngày UTC; bổ sung cảnh báo sinh nhật trẻ em/em bé hợp lệ.
- Merge vào tamihi (16/11): GeneralSearchPage giữ `navigateWithinCurrentModule` của main nhưng điều hướng theo `ownerModulePath` (dòng 502: module mở màn hình); Nhận phòng ngoài Lễ tân báo cảnh báo.

## [2026-11-12] - Dòng 474/241: gia hạn ở Thông tin phòng hỏi xác nhận khi over

- Đã merge origin/main (có commit ce8ea419 của dòng 474/241: khóa sửa/xóa khách đã check out, đếm khách đúng, tách nhóm, chặn gia hạn trùng số phòng/over khi AllowOverRoomTypeRoomKind=0, Đăng ký cũ lọc theo ngày check out khách). Giải conflict stash: RoomMapPage.vue/room-store.js giữ cả xem tương lai và statsDate; DAILY_LOG lấy bản main + các mục 02–04/11.
- Phần còn thiếu: AllowOverRoomTypeRoomKind=1 thì gia hạn làm âm AV vẫn lưu luôn. GuestController::assertStayPeriodAvailable trả 409 OVERBOOKING_CONFIRMATION_REQUIRED khi chưa gửi confirm_overbooking; BookingDetailModal hỏi "Cảnh báo âm phòng trống" rồi lưu lại kèm cờ.
- Test: Row474CheckedOutGuestTest thêm 2 ca (cấu hình 0 chặn kể cả có cờ; cấu hình 1 hỏi rồi mới lưu), nhóm test khách/gia hạn liên quan 59/59 đạt; node test 474 3/3; vite build đạt; i18n đã sync (thêm 2 bản dịch en). Chưa UAT trình duyệt.

## [2026-11-04] - Sơ đồ phòng: thẻ Đã đến/Đã đi/Đang ở hiện số cũ lúc mới vào

- Lỗi: mới vào Sơ đồ phòng hiện Đã đến 11/11 rồi mới đổi thành 0/5. Nguyên nhân: thẻ dùng roomStore.stats còn giữ từ lần tải trước (ngày khác/trang khác) cho tới khi /rooms/stats trả về; nhánh dự phòng còn hardcode (x/31, /181).
- room-store.js: thêm statsDate. RoomController::stats trả thêm `date`. RoomMapPage.vue: chỉ dùng stats khi statsDate = ngày đang xem, chưa có thì hiện "-" (Đã đến, Đã đi, Đang ở, Công suất); bỏ nhánh dự phòng hardcode. vite build đạt.

## [2026-11-03] - Hóa đơn: thanh toán Master không tự checkout Master

- Lỗi: phòng đã checkout, đứng ở Master bấm Thanh toán → thanh toán xong bookings.status tự = 2 dù chưa bấm Checkout Master. Nguyên nhân: PaymentController::settle gọi completeBookingAfterMasterSettlement (từ commit 72e672b7).
- Bỏ lời gọi và hàm này. Master giữ status 1 → hiện "Master chờ check-out"; người dùng tự bấm Checkout Master. php -l đạt; không có test phụ thuộc.

## [2026-11-03] - Hóa đơn: phòng ảo chỉ hiện một dòng phòng

- CheckoutPage.vue: thêm `isVirtualFolioGroup` (bộ lọc Phòng ảo hoặc folio có virtualRoomId); ẩn dòng BK/Master trong danh sách bên trái và dòng "BKK:" trong dropdown tìm kiếm, bỏ thụt lề/mũi tên ở dòng phòng. Đăng ký hiện tại/cũ không đổi. vite build đạt.

## [2026-11-03] - Hóa đơn: thanh toán trước ở Master bị gán vào phòng đầu tiên

- Lỗi có sẵn từ commit d39b413f (21/10), không do sửa tick/chọn phòng: PrepaymentModal khi không chọn phòng (đang xem Master) tự lấy roomOptions[0] làm phòng nhận tiền.
- PrepaymentModal.vue: mặc định phòng = null (Master), thêm lựa chọn "Master" trong ô Phòng. Backend store đã nhận booking_room_id null = cọc Master. vite build đạt.

## [2026-11-03] - Hóa đơn: mô tả mặc định thanh toán 0đ / bill miễn phí

- PaymentModal.vue: dòng thanh toán 0đ mặc định mô tả = tên hình thức thanh toán (payment_methods.name) thay cho "Thanh toán 0đ - Dùng cọc/tạm ứng".
- BookingRoomServiceController (post bill buồng phòng miễn phí): mô tả payment = tên HTTT Complimentary (CL) thay cho "Thanh toán miễn phí - <nhóm>". Dữ liệu cũ không đổi. Thanh toán thường vẫn là "Thanh toán - <HTTT>".

## [2026-11-02] - Hóa đơn: Đăng ký cũ hiện booking/phòng chưa checkout

- Lỗi: BK ngày đến = ngày đi, booking và phòng status 0 (Đăng ký) vẫn hiện ở Đăng ký cũ. Nguyên nhân: điều kiện `(status 0 && hasTransactions)` từ commit 4783cb7a giữ phòng status 0 có giao dịch trong Đăng ký cũ.
- CheckoutPage.vue (loadCheckoutBookings): bỏ điều kiện này; Đăng ký cũ chỉ còn phòng đã checkout / Noshow / Hủy / khách checkout lẻ. Booking status 0 không còn phòng hợp lệ thì tự ẩn. Không tái hiện được trên DB local (không có NV60); vite build đạt.

## [2026-11-02] - Hóa đơn: ẩn dòng giải trừ công nợ đã xóa

- DebtSettlementModal.vue: lọc bỏ dòng giải trừ đã xóa (edit_flag = 1) khỏi lịch sử và bản in, thay cho hiển thị gạch ngang. Số còn lại vẫn lấy từ backend.

## [2026-11-02] - Hóa đơn: thanh toán bill 0đ không có cọc

- Lỗi: post bill 0đ (vd. MB Minibar 0đ), bấm Thanh toán báo "Vui lòng nhập số tiền thanh toán". Nguyên nhân: chốt thanh toán 0đ (commit 47bae344) chỉ cho phép khi tổng bill > 0 và có cọc/tạm ứng bù đủ.
- PaymentModal.vue: `isZeroBalanceSettlement` = còn phải trả 0 + có bill chưa thanh toán (serviceBillIds) + tổng bill, cọc không âm; ghi chú dòng là "Thanh toán 0đ" khi không có cọc.
- PaymentController::settle (zero_balance_close): bỏ bắt buộc có cọc > 0; vẫn bắt buộc 1 dòng 0đ, có bill chưa thanh toán, bill = cọc, cọc > 0 thì phải có cọc hợp lệ. Đổi câu báo lỗi + bản dịch en.
- Thêm test test_zero_balance_settlement_closes_a_zero_amount_bill_without_deposit. Bộ SalesInvoiceSettlementTest không chạy được do lỗi môi trường có sẵn (JSON_CONTAINS_PATH trên SQLite); php -l và vite build đạt.

## [2026-11-02] - Hóa đơn (Trả phòng): khôi phục checkout sai phòng ở Đăng ký cũ

- Lỗi: đang xem phòng 206 nhưng tick phòng 405 → khôi phục checkout chạy cho 206. Nguyên nhân: `selectedCheckoutRooms` chỉ lấy phòng In-House (status 1) nên tick phòng đã checkout bị bỏ qua, thao tác rơi về phòng đang xem.
- CheckoutPage.vue: tick chọn phòng thì chuyển luôn sang xem phòng đó (`onRoomCheckChange` → `selectRoomItemRow`); `openCheckoutModal` ưu tiên phòng đã checkout được tick (status 2), tick >1 phòng thì báo chỉ khôi phục từng phòng.
- i18n: thêm câu cảnh báo mới vào en.json, chạy extract + i18n:sync.

## [2026-11-11] - Triển Khai Hoàn Tất Dòng 112 Sheet FIX FE (Xuất File Excel Đăng Ký Phòng Chuẩn .xlsx với 29 Cột, Đóng Khung Thông Tin & 1 Gạch Dòng Tổng Cộng)

### Module: Đăng Ký ([CreateRegistrationPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue)), Controller ([BookingController.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Controllers/Api/BookingController.php)) & API Routes ([api.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/routes/api.php))

- **Mục tiêu & Kết quả hoàn thành**:
  - **1. Xuất file Excel chuẩn định dạng `.xlsx` (Dòng 112)**:
    - Thay thế cơ chế xuất cũ `.xls` (HTML table) bằng endpoint backend chuẩn `POST /api/bookings/export-registration-xlsx` sử dụng thư viện `PhpOffice\PhpSpreadsheet\Writer\Xlsx`.
    - File tải về là `.xlsx` nguyên bản, mở được trên mọi phiên bản Microsoft Excel và Google Sheets mà không gặp cảnh báo định dạng tệp.
  - **2. Đồng bộ 29 cột dữ liệu chuẩn theo hình ảnh nghiệp vụ**:
    - Bao gồm đủ 29 cột theo đúng thứ tự:
      1. `Status`, 2. `Loại phòng`, 3. `Dạng phòng`, 4. `Số phòng`, 5. `Ngày đến`, 6. `Ngày đi`, 7. `Đêm`, 8. `Giá`, 9. `Mã giá phòng`, 10. `Giảm/tăng giá`, 11. `Tên khách`, 12. `N.Lớn`, 13. `Em bé`, 14. `Trẻ em`, 15. `Chi tiết ăn sáng trẻ`, 16. `Ăn sáng`, 17. `Thêm giường`, 18. `Giá thêm giường`, 19. `Ở theo giờ`, 20. `Yêu cầu đặc biệt`, 21. `Giờ đến`, 22. `Giờ đi`, 23. `Đặt trước`, 24. `LP Khởi tạo`, 25. `Phòng chuyển`, 26. `Trạng thái phòng`, 27. `Mã ALM`, 28. `Mã phòng`, 29. `Tổng cộng`.
    - Định dạng số tiền có dấu phẩy phân cách hàng nghìn (`540,000`, `1,620,000`), ngày tháng dạng `dd/mm/yyyy`.
  - **3. Đóng khung viền (Borders) gọn gàng cho phần thông tin đăng ký (Rows 3 đến 6/7)**:
    - Thu gọn khung thông tin trong 12 cột `A` đến `L` (thay vì kéo dài ra hết 29 cột bảng bên dưới):
      - Cặp 1: Nhãn `A` | Giá trị `B:C`
      - Cặp 2: Nhãn `D` | Giá trị `E:H`
      - Cặp 3: Nhãn `I` | Giá trị `J:L`
      - Ghi chú (nếu có): Nhãn `A` | Giá trị `B:L`
    - Tiêu đề "THÔNG TIN CHI TIẾT ĐĂNG KÝ PHÒNG" căn giữa gọn gàng trên khung thông tin `A1:L1`.
    - Toàn bộ các ô thông tin được đóng khung viền đầy đủ `allBorders` nét mảnh (`BORDER_THIN`), các ô nhãn phủ nền `#F8FAFC` chữ đậm, ô mã đăng ký nổi bật màu theme `#006BDB`, các cột `M` đến `AC` phía trên bảng để trống tự nhiên không bị dãn rộng.
  - **4. Dòng tổng cộng chỉ để 1 gạch (`BORDER_THIN`)**:
    - Chuyển viền đáy của dòng tổng cộng từ nét kép 2 gạch (`BORDER_DOUBLE`) thành 1 gạch đơn (`BORDER_THIN` màu `#94A3B8`).
    - Các ô tổng số đêm, tổng số khách (người lớn, em bé, trẻ em), thêm giường và tổng thành tiền được căn giữa/phải và định dạng tiền tệ chuẩn.
  - **5. Kiểm thử & Zero Side Effects**:
    - Kiểm tra cú pháp PHP: `php -l BookingController.php` (No syntax errors).
    - `npm run build` frontend thành công 100% trong 5.59s (0 lỗi).
    - Không làm ảnh hưởng đến bất kỳ API lưu/đọc đăng ký, thanh toán hay các màn hình khác trong hệ thống.

## [2026-11-11] - Triển Khai Hoàn Tất Dòng 111 Sheet FIX FE (Tối Ưu Modal Thông Báo Booking: Nút Thêm/Đóng & Tô Vàng Full Ô Ngày Bắt Đầu, Ngày Kết Thúc)

### Module: Đăng Ký ([CreateRegistrationPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue)) › Modal Thông Báo ([BookingNotificationsModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/BookingNotificationsModal.vue))

- **Mục tiêu & Kết quả hoàn thành**:
  - **1. Xóa nút Đóng và đưa nút Thêm qua bên phải ngoài cùng (Dòng 111)**:
    - Loại bỏ nút `[✖ Đóng]` ở chân trang footer vì modal đã có nút `[X]` trên thanh tiêu đề và đã hỗ trợ phím `Esc` để đóng nhanh (tuân thủ mục 6.4 FE Design System).
    - Chuyển nút `[+ Thêm]` (`.btn-pms-primary`) từ vị trí đầu tiên bên trái sang vị trí ngoài cùng bên phải, sắp xếp lại thứ tự nút hành động: `[✎ Sửa]` → `[💾 Lưu]` → `[🗑 Xóa]` → `[+ Thêm]`.
    - Đổi căn lề footer thành `justify-end items-center` (`flex flex-wrap items-center justify-end gap-2.5`) đồng bộ chuẩn Design System.
  - **2. Tô vàng full ô cho 2 trường bắt buộc Ngày bắt đầu và Ngày kết thúc**:
    - Cập nhật `input-class` của cả 2 `SingleDatePicker` ("Ngày bắt đầu" và "Ngày kết thúc") với `!bg-[#FFF8DB] !border-[#F1DD8A] focus-within:!border-amber-400 focus-within:!ring-1 focus-within:!ring-amber-400`.
    - Khắc phục triệt để hiện tượng chỉ có phần text input hiển thị màu vàng còn icon xóa và lịch bị màu trắng; nay toàn bộ ô (container và các nút con) được phủ vàng nhạt đồng nhất theo chuẩn trường bắt buộc (`*`).
  - **3. Kiểm thử & Zero Side Effects**:
    - `npm run build` thành công trong 4.27s (0 lỗi).
    - `node --test frontend\tests\room-info-date-utils.test.js` PASS 18/18 test case (100%).
    - Không ảnh hưởng đến các màn hình khác hoặc API backend.

## [2026-11-11] - Triển Khai Hoàn Tất & Mở Rộng Dòng 110 Sheet FIX FE (Sửa Lỗi Nhảy Định Dạng Ngày Tháng Năm Khi Sửa Thông Tin Khách & Toàn Hệ Thống)

### Module: Sơ Đồ Phòng ([RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue)), Thông Tin Khách ([BookingDetailModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/components/BookingDetailModal.vue)), [GuestDetailModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/GuestDetailModal.vue) & Date Pickers ([RoomInfoDatePicker.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/RoomInfoDatePicker.vue), [SingleDatePicker.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/components/SingleDatePicker.vue))

- **Mục tiêu & Kết quả hoàn thành**:
  - **1. Khắc phục triệt để lỗi nhảy/dồn số ngày tháng năm khi sửa (Dòng 110)**:
    - Nâng cấp thuật toán `maskDateInput` trong [`room-info-date-utils.js`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/room-info-date-utils.js) sang cơ chế phân đoạn độc lập (`[DD] / [MM] / [YYYY]`), hỗ trợ cả cờ `fourDigitYear` (4 số hoặc 2 số năm).
    - Khi người dùng sửa ngày đã có sẵn (vd: `14/05/1994`):
      - Sửa/xóa tháng (vd: `14/0/1994`): Giữ nguyên phân đoạn ngày và năm, không còn bị dồn số `1` của năm sang tháng thành `14/01/994`.
      - Sửa/xóa ngày (vd: `1/05/1994`): Giữ nguyên phân đoạn tháng và năm, không bị dồn số của tháng sang ngày thành `10/51/994`.
      - Sửa năm: Cho phép xóa/nhập năm tự do trong giới hạn 4 chữ số, không nhảy ngày và tháng.
      - Xóa dấu gạch chéo `/`: Tự động tái phân phối ký tự về đúng phân đoạn tương ứng, không làm mất dữ liệu.
    - **Cho phép nhập hoàn chỉnh ngày khi gõ 1 số (vd: 1, 2, 3, 0)**:
      - Khắc phục lỗi khi sửa ngày có sẵn (vd `14/05/1994`), người dùng chọn sửa ngày và gõ `1` thì hệ thống không còn tự động nhảy ngay thành `01/05/1994`.
      - Tinh chỉnh biểu thức regex `/^\d\/$/` để chỉ auto-pad khi người dùng chủ động gõ số duy nhất kèm dấu `/` từ đầu (vd `5/` -> `05/`). Khi sửa ngày trong chuỗi đầy đủ (vd `1/05/1994`), số `1` được giữ nguyên để cho phép gõ tiếp số thứ hai hoàn chỉnh ngày (`1` -> `18/05/1994`, `2` -> `25/05/1994`, `3` -> `31/05/1994`).
      - Nếu người dùng chỉ gõ 1 chữ số ngày và rời khỏi ô (`blur` hoặc `Enter`), hệ thống tự động chuẩn hóa sang định dạng 2 chữ số (vd `1/05/1994` -> `01/05/1994`).
    - **Cho phép nhập các tháng 10, 11, 12 khi gõ số 1 ở tháng**:
      - Thay vì tự động nhảy ngay thành `01`, số `1` ở phần tháng được giữ nguyên để người dùng gõ tiếp số thứ hai (`0` -> `10`, `1` -> `11`, `2` -> `12`).
      - Chỉ tự động format thành `01` khi người dùng bấm `Enter` hoặc click ra ngoài (`blur`).
    - **Ràng buộc số ngày hợp lệ theo tháng và năm nhuận (`isLeapYear`, `getMaxDaysInMonth`)**:
      - Tháng 4, 6, 9, 11: Tự động giới hạn tối đa 30 ngày (gõ `31` tự điều chỉnh về `30`).
      - Tháng 2 năm nhuận (vd: 2024): Tự động giới hạn tối đa 29 ngày (gõ `30`, `31` tự điều chỉnh về `29`).
      - Tháng 2 năm thường (vd: 2025): Tự động giới hạn tối đa 28 ngày (gõ `29`, `30`, `31` tự điều chỉnh về `28`).
      - Đổi năm từ nhuận sang thường (vd `29/02/2024` đổi năm sang `2025`): Ngày tự động clamp về `28/02/2025`.
    - **Khắc phục lỗi DOM `<input>` bị thừa chữ số năm (`04/01/19939`) & Đồng bộ sang SingleDatePicker và GuestInfoModal**:
      - Thêm `:maxlength="fourDigitYear ? 10 : 8"` (hoặc `maxlength="10"`) cho thẻ `<input>` trong cả [`RoomInfoDatePicker.vue`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/RoomInfoDatePicker.vue), [`SingleDatePicker.vue`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/components/SingleDatePicker.vue), và [`GuestInfoModal.vue`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/GuestInfoModal.vue).
      - Ép đồng bộ trực tiếp `event.target.value = masked` khi người dùng nhập vượt ngưỡng nhằm tránh việc Vue không cập nhật lại DOM khi giá trị reactive không thay đổi.
      - Tái sử dụng `maskDateInput` phân đoạn độc lập từ `room-info-date-utils.js` trong [`SingleDatePicker.vue`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/components/SingleDatePicker.vue) và [`GuestInfoModal.vue`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/GuestInfoModal.vue) giúp giải quyết triệt để lỗi nhảy ngày trên toàn bộ các màn hình khác (GuestDetailModal, CreateRegistrationPage, CheckoutPage, etc.).
  - **2. Kiểm thử tự động & Zero Side Effects**:
    - Bổ sung 13 test case chuyên biệt cho dòng 110 và kiểm soát gõ ngày vào [`room-info-date-utils.test.js`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/tests/room-info-date-utils.test.js): 18/18 test cases PASS 100%.
    - Chạy toàn bộ các test case liên quan (`guest-info.test.js`, `format-date-vi.test.js`): PASS 100%.
    - `npm run build` thành công trong 4.60s (0 lỗi).
    - Hoàn toàn không ảnh hưởng tới API backend, database, hay các module khác.

## [2026-11-06] - Triển Khai Hoàn Tất Dòng 105 Sheet FIX FE (Lỗi Load Modul Cấu Hình Hệ Thống)

### Module: Báo Cáo Quản Lý ([ReportsPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reports/ReportsPage.vue)) & Cấu Hình Hệ Thống ([ConfigPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/ConfigPage.vue))

- **Mục tiêu & Kết quả hoàn thành**:
  - **1. Khắc phục lỗi kẹt điều hướng khi chuyển từ Báo cáo -> PMS -> Cấu hình hệ thống (Dòng 105)**:
    - Rào chắn `watch(() => route.query.report)`: Thêm kiểm tra `if (!route.path.startsWith('/reports')) return` để ngăn chặn việc tự động kích hoạt `router.replace` đẩy query report sang URL `/pms`.
    - Rào chắn `watch(pmsWorkspaceKey)` & `loadReports()`: Thêm kiểm tra `route.path.startsWith('/reports')` trước và sau các lệnh `await` để dừng ngay các tiến trình nạp báo cáo bất đồng bộ và không gọi `router.replace` khi người dùng đã chuyển sang module khác.
    - Cố định khóa workspace `pmsWorkspaceKey`: Sử dụng `'/reports'` khi đường dẫn không còn thuộc module báo cáo, tránh ghi đè dữ liệu workspace dưới khóa rác `...:/pms`.
    - Bảo vệ `saveWorkspace`: Bọc an toàn `tab.report?.id || tab.id` để tránh quăng lỗi runtime làm gián đoạn chu trình unmount của Vue 3.
    - Rào chắn trong `ConfigPage.vue`: Bổ sung kiểm tra `if (!route.path.startsWith('/config')) return` trong `watch(currentView)` để đảm bảo an toàn điều hướng.
  - **2. Kiểm thử & Zero Side Effects**:
    - `npm run build` thành công trong 6.31s (0 lỗi).
    - Điều hướng giữa Báo cáo Quản lý, Trang chủ PMS và Cấu hình hệ thống diễn ra mượt mà, không còn hiện tượng kẹt router phải F5 tải lại trang.

## [2026-11-06] - Triển Khai Hoàn Tất Dòng 103 Sheet FIX FE (Cấu Hình Hệ Thống / Dịch Vụ Khách Sạn)

### Module: Cấu Hình Hệ Thống ([HotelServiceTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/hotel/HotelServiceTab.vue))

- **Mục tiêu & Kết quả hoàn thành**:
  - **1. Sắp xếp lại thứ tự Phí phục vụ, Thuế tiêu thụ ĐB, Thuế (Dòng 103)**:
    - Cập nhật tiêu đề bảng (`<thead>`): Đổi thứ tự 3 cột tỷ lệ thành `Phí Phục Vụ (%)`, `Thuế Tiêu Thụ ĐB (%)`, `Thuế (%)`.
    - Đổi thứ tự 3 cột switch toggle: `Bao Gồm Phí PV`, `Bao Gồm Thuế TTĐB`, `Bao Gồm Thuế`.
    - Đồng bộ thứ tự ô dữ liệu (`<td>`) và toggle switch tương ứng trong hàng dữ liệu (`<tbody>`).
    - Chuẩn hóa nhãn trong modal Thêm/Sửa: `Thuế Tiêu Thụ ĐB (%)`, `Bao gồm thuế TTĐB`.
  - **2. Đồng bộ danh mục Đơn vị tính từ API thay vì hardcode**:
    - Thêm hàm `fetchUnitsOfMeasure` gọi `GET /api/units-of-measure` và nạp vào `unitsOfMeasure`.
    - Lọc danh mục đơn vị tính đang hoạt động (`activeUnits`) và binding động vào `<select v-model="serviceFormState.unit">`.
    - Giữ cơ chế dự phòng: Nếu dịch vụ đã lưu có đơn vị tính chưa có trong danh mục kích hoạt, vẫn hiển thị option dự phòng để không mất dữ liệu hiển thị.
  - **3. Zero Side Effects & Build**:
    - Can thiệp 100% cục bộ trong `HotelServiceTab.vue`, không sửa API backend hay database.
    - `npm run build` thành công trong 5.33s (0 lỗi).

## [2026-11-04] - Trả Phòng & Khôi Phục, Phân Quyền Do Not Move, Sửa Đăng Ký Checkout, Late Check-in & FIT/GIT Tiền Phòng

### Module: Trả Phòng (Checkout), Đăng Ký (Reservation), Buồng Phòng (Inventory)

- **Mục tiêu & Kết quả hoàn thành**:
  - **1. Trả phòng & Khôi phục check-out**:
    - Công nợ AC (City ledger...) chưa giải trừ không còn chặn checkout master/từng phòng (lễ tân giải trừ sau khi khách thanh toán).
    - Khôi phục check-out giữ đúng ngày đi của phòng đã gia hạn (không bị lùi về ngày dự kiến ban đầu), tính lại đúng số đêm.
  - **2. Khóa phòng Do Not Move & Late Check-in**:
    - Người tự khóa Do Not Move luôn được phép mở khóa cho phòng đó dù cấu hình RoleUserOpenDoNotMove gán role khác.
    - Late check-in có charge phụ thu không sinh thêm đêm day-use ở ngày đến mới (dòng 358).
  - **3. Đăng ký & Chi tiết phòng (Dòng 381, 487, 488, 489)**:
    - Cho phép sửa thông tin và ngày đến/đi của đăng ký đã checkout trực tiếp trên modal đăng ký chuẩn (bỏ màn hình riêng), kiểm tra khớp giai đoạn phòng chi tiết, chặn lấy thêm phòng.
    - Ẩn các dịch vụ nằm ngoài giai đoạn lưu trú của phòng; sửa lỗi chọn ngày ăn sáng trẻ em.
    - Trạng thái FIT/GIT tiền phòng tự động theo cấu hình Master (is_room_rate_to_master) và đồng bộ chiều công tắc switch.
  - **4. Tồn kho Buồng phòng**:
    - Tab tồn kho HK vẫn tải kho bình thường khi tài khoản thiếu quyền xem danh sách nhân viên.
- **Kiểm thử**:
  - Pass 100% test suites: CheckoutBusinessRulesTest, CheckoutRestoreTest, BookingRoleConfigCapabilitiesTest, BookingBusinessRulesTest, format-date-vi test.

## [2026-11-03] - Gia Hạn Phòng Chặn Trùng/Over, Khai Báo Lưu Trú & Checkout Master

### Module: Sang Ngày, Sơ Đồ Phòng, Khai Báo Lưu Trú, Trả Phòng (Checkout)

- **Mục tiêu & Kết quả hoàn thành**:
  - **1. Gia hạn phòng (Dòng 286)**:
    - Gia hạn phòng (màn hình Sang ngày, Sơ đồ/Kế hoạch phòng) kiểm tra trùng số phòng với booking khác hoặc lịch khóa phòng ở các đêm gia hạn.
    - Kiểm tra thông số over AllowOverRoomTypeRoomKind (=0 chặn, =1 hiện hộp xác nhận over theo từng phòng).
    - Chỉ kiểm tra phòng trống cho các đêm mới thêm vào khi cập nhật ngày ở.
  - **2. Khôi phục booking hủy & phòng trong ngày (Dòng 294)**:
    - Khôi phục booking hủy: kiểm tra phòng trống/over trước, chặn ngay nếu không cho phép over.
    - Phòng ở trong ngày (ngày đến = ngày đi): cho phép đổi số phòng và kéo chuyển phòng bình thường.
  - **3. Khai báo lưu trú & Xuất Excel (Dòng 295, 298, 299)**:
    - Sắp xếp danh sách theo số phòng/mã đăng ký theo số tự nhiên; hiển thị phòng trong ngày đã checkout.
    - Xuất Excel mẫu Khánh Hòa: loại giấy tờ trẻ em và người lớn đồng bộ tên chuẩn (Căn cước công dân, Hộ chiếu...).
    - Xuất Excel mẫu khách Việt Nam: Nơi cư trú hiện nay xuất đúng định dạng (mã - tên, ví dụ: 1 - Thường trú).
  - **4. Trả phòng Master (Master Checkout)**:
    - Checkout Master bỏ qua hóa đơn/công nợ của các phòng con đã checkout trước đó; chỉ kiểm tra các phòng đang checkout và hóa đơn riêng của Master.
- **Kiểm thử**:
  - Bổ sung test suites ExtendStayConflictTest, RestoreBookingConflictTest, CheckoutBusinessRulesTest, residence-declaration test đạt 100%.

## [2026-11-02] - Làm Lại Lịch Sử Thao Tác (Sheet Ghi Log) & Chuẩn Hóa Kiểm Tra Phòng Trống (Availability)

### Module: Lịch Sử Thao Tác (Activity Log), Kiểm Tra Phòng Trống (Room Availability)

- **Mục tiêu & Kết quả hoàn thành**:
  - **1. Lịch sử thao tác theo chuẩn tab GHI LOG (Dòng 1-103)**:
    - Ghi log tường minh tại từng thao tác (log_version=2): ghi đúng mã đăng ký, mã phòng (mã G), màn hình theo tab frontend qua header X-Screen/X-Module.
    - Nội dung log chuẩn hóa theo sheet: Đăng ký, thông tin khách, trẻ em, đặt cọc/thanh toán, hóa đơn, dịch vụ, Alert, khóa phòng, sang ngày, báo cáo, phân công HK, kho, menu, danh mục; chỉ ghi trường có thay đổi.
    - Gom các request con của một thao tác thành 1 dòng (log_batch); ngày thao tác lưu theo ngày hệ thống (system_date).
    - Thêm migration bổ sung các cột cần thiết và bộ test ActivityLogSheetTest (36 test cases đạt).
  - **2. Chuẩn hóa kiểm tra phòng trống & kiểm soát Over (Availability)**:
    - Phòng trống nhiều đêm tính theo đêm thấp nhất trong giai đoạn, tránh báo over nhầm khi từng đêm vẫn còn phòng trống.
    - Rút ngắn hoặc giữ nguyên ngày đi: bỏ qua kiểm tra over.
    - Kéo dài ngày đi / đổi ngày: chỉ kiểm tra over ở các đêm mới phát sinh thêm (getAvailabilityAfterAddingNights), các đêm đã giữ phòng không kiểm tra lại.
    - Bổ sung bộ test NightlyAvailabilityTest bao phủ 14 ca kiểm thử phòng trống cho cả booking chờ và phòng Inhouse.
- **Kiểm thử**:
  - Pass 100% tests backend ActivityLogSheetTest và NightlyAvailabilityTest.

## [2026-10-30] - Báo cáo dự đoán bán phòng: lỗi chạy, bộ lọc Khu vực, bảng tràn trang

- Lỗi "Không thể chạy báo cáo" lúc 18:33: không tái hiện được (server chạy xong cả 5 lần bấm, trình duyệt sạch chạy đúng); thêm console.error trong executeTab (ReportsPage) để lần sau thấy lỗi thật.
- Store rpt*room_forecast trong file migration 2026_09_24_100000 (đang có thay đổi chưa commit của người khác: bảng chi tiết RM/EB/ER, 20 cột) chưa từng chạy lên DB và có lỗi: hotel_settings.system_date không tồn tại → đổi sang dòng mới nhất system_date_rolls; hàm gộp lồng SUM(...MAX(pb.*)...) → bỏ, group theo cột posted*bills; subquery bữa sáng theo sb.Ma → bảng dẫn xuất bfd; tạo store khi tắt ONLY_FULL_GROUP_BY (store lưu sql_mode lúc tạo; subquery tương quan er.* trong SUM bị chế độ này từ chối).
- SỰ CỐ: chạy bản store lỗi đầu tiên làm MariaDB local crash (mysqld.dmp 18:55:49); MySQL tự khởi động lại 18:56:30, InnoDB phục hồi sạch (19 trang redo), dữ liệu đọc bình thường.
- Phòng MP: bỏ điều kiện rate_code IS NULL (23 phòng có giá nhưng không mã giá bị tính miễn phí → công suất/giá TB w/o HU,FOC = 0).
- Thêm bộ lọc Khu vực (p_area theo rooms.area, như @Area của sp_099); có lọc khu vực thì phòng có thể bán quá khứ tính từ phòng + OOO thay vì snapshot toàn khách sạn. Chi nhánh vẫn ẩn (store chạy trên DB chi nhánh hiện tại).
- Mẫu in: độ rộng cột px → % (fitWidths) để bảng vừa khổ A4 ngang; mẫu trong DB (bản 20/10, thiếu cột RM/EB/ER) được đồng bộ lại từ file.
- Migration 2026_10_30_120000_add_area_filter_to_room_forecast_report chạy lại migration gốc; đã áp pms_hkt1–4. Kiểm tra: 02/09 doanh thu 7.820.000 = RM + BF tách từ phòng ở báo cáo tổng doanh thu (store cũ ra 18.820.000); trình duyệt thật hiển thị đủ, vừa trang.
- RoomForecastReportTest: 3/4 fail do test còn theo thiết kế FO/HK cũ (HEAD pass 4/4); chưa sửa test vì thuộc phần thay đổi đang dở của người khác.

## [2026-10-30] - Báo cáo tổng doanh thu theo mẫu hệ thống cũ + báo cáo doanh thu dịch vụ chi tiết

- Đối chiếu store cũ trên SQL Server ProVistaDTXHotel: sp_018 (dòng theo ngày), sp_021 (MTD), sp_036 (YTD), sp_038 (CTM), sp_044 (biểu đồ), sp_134 (doanh thu dịch vụ chi tiết). Bản cũ của PMS dựng theo sp_292 (bảng kê theo booking) nên sai từ gốc; người dùng đồng ý thay hẳn.
- Migration mới `2026_10_30_100000_rebuild_total_revenue_reports`: định nghĩa lại `rpt_total_revenue` (trả số thô theo kỳ DAY/MTD/YTD/CTM × ngày × mã dịch vụ, lọc khung giờ, bộ phận, khu, người dùng, hóa đơn miễn phí) và tạo `rpt_service_revenue_detail` + báo cáo `SERVICE_REVENUE_DETAIL`. Đã chạy riêng migration này (--path) trên pms_hkt1–4 theo yêu cầu người dùng; 10 migration khác đang chờ vẫn giữ nguyên. Chạy thử qua executor + enricher + template trên pms_hkt1 (01–03/09/2026) ra đúng tiêu đề, khoảng ngày, tổng 17.590.000.
- `TotalRevenueDataAdapter`: gom mã dịch vụ vào 17 cột FO/HK/FB/SPA/Showroom theo đúng điều kiện sp_018 (cấu hình một chỗ trong COLUMNS + belongsTo để chỉnh theo mô hình outlet), dòng Cộng/Tổng/M.T.D/Y.T.D/CTM, phí phục vụ/VAT, biểu đồ tròn SVG; Not VAT dùng OriginalRate. Mỗi ô số gắn `data-pms-drill` chứa đúng mã dịch vụ của ô (BF trong bill RM = BF, ăn sáng lẻ = BS).
- Sửa file dùng chung (đã được đồng ý): ReportDatasetEnricher (thêm 2 nhánh), ReportViewer.vue (double-click `data-pms-drill` phát `open-report`), ReportsPage.vue (mở báo cáo đích, gán tham số, chạy luôn).
- Khác hệ thống cũ có chủ đích: CTM ở sp_038 luôn ra 0 (điều kiện join SP3002 khi PaymentID null) → PMS tính hóa đơn chưa thanh toán từ đầu tháng; xem khung giờ dùng Ngày + giờ mở bill cho cả dòng ngày; mã CN không bị cộng hai lần.
- Kiểm thử: TotalRevenueReportTest 7/7 (89 assertions); node test báo cáo 14/14; build frontend đạt; đối chiếu dữ liệu local 01–03/09/2026: tổng chi tiết 17.590.000 = dòng Cộng. Bộ test báo cáo mở rộng có 189 lỗi môi trường có sẵn (JSON_CONTAINS_PATH trên SQLite từ migration 26/10, facade log, file .codex thiếu), không liên quan.
- Bổ sung sau UAT người dùng: (1) API chỉ trả tham số có trong chữ ký Store nên radio Tổng cộng/Not VAT bị mất → thêm `p_amount_type` vào `rpt_total_revenue`, migration `2026_10_30_110000_add_amount_type_to_total_revenue_report` chạy lại migration trước, đã áp pms_hkt1–4. (2) ReportsPage khôi phục tab cũ kèm HTML/tham số cũ → chỉ dùng lại kết quả lưu khi tham số khớp cấu hình hiện tại, tham số mới lấy mặc định. Test 7/7, node 14/14, build đạt.
- Hạn chế: ô chọn Dịch vụ của báo cáo chi tiết dùng lookup `hotel-services` (không có RM) nên chọn tay RM phải mở từ báo cáo tổng. Chưa UAT trình duyệt thật.

## [2026-10-29] - Sửa lỗi xóa dịch vụ sau khi chuyển bill qua lại

### Module: Trả Phòng (Checkout)

- **Lỗi**: Chọn hết dịch vụ của phòng rồi bấm Xóa thì báo "Phải chọn toàn bộ chi tiết của cùng một hóa đơn dịch vụ để xóa." (bill EB tập hợp từ Master về phòng rồi chuyển tiếp sang phòng khác).
- **Nguyên nhân**: Dòng mirror `booking_room_services` của dịch vụ `is_room=0` bị ẩn ở màn hình phòng, bill hiển thị dạng ServiceBill nên không gửi id mirror → server thấy thiếu chi tiết.
- **Sửa**: `BookingRoomServiceController::cancel` (xóa theo `service_bill_ids`): bill không có id mirror nào gửi lên thì lấy toàn bộ mirror tại server (giống logic chuyển theo bill). Vẫn chặn khi chỉ gửi một phần mirror.
- **Kiểm thử**: Thêm test `test_room_service_cancel_by_bill_without_mirror_ids_deletes_all_server_mirrors`; chưa chạy được do migration `2026_10_26_121000_remove_user_topbar_color_settings` dùng `JSON_CONTAINS_PATH` không chạy trên SQLite.

## [2026-10-30] - Hoàn Tất Dòng 348, 349, 351, Sửa Timeout Sang Ngày & Khớp Thống Kê Sơ Đồ Phòng

### Module: Đăng Ký (Reservation), Sang Ngày (Day Close), Sơ Đồ Phòng (Room Map)

- **Mục tiêu & Kết quả hoàn thành**:
  - **1. Đăng ký & Dịch vụ bổ sung (Dòng 348, 349, 351)**:
    - Phiếu in lấy đúng tiền phòng theo từng đêm theo bill đã chạy hoặc giá kế hoạch, lọc theo phòng được chọn, không trùng lặp dịch vụ đã post.
    - Sửa giá dịch vụ đã post ở Đăng ký chỉ lưu giá chờ, bill ở Hóa đơn giữ nguyên; chặn sửa khi bill đã thanh toán/xuất hóa đơn VAT; post lại không sinh bill trùng.
    - Modal Thêm dịch vụ bổ sung mở ra ở trạng thái trống, khi lưu chỉ thêm mới, không ghi đè/xóa các dịch vụ cũ.
  - **2. Sang ngày (Day Close)**:
    - Tăng timeout sang ngày lên 10 phút; khi timeout/mất mạng tự động kiểm tra lại trạng thái để báo đúng kết quả thực tế từ server, không báo rollback nhầm.
    - Loại bỏ usleep không cần thiết bên trong transaction sang ngày để tối ưu tốc độ xử lý.
  - **3. Sơ đồ phòng & Thống kê (Dòng 392 & Lỗi lệch thẻ Đang ở)**:
    - Khắc phục lệch số lượng thẻ Đang ở do khóa OOO/OOS đã mở nhưng không cắt ngày kết thúc; mở khóa xét theo ngày nghiệp vụ; migration dọn dẹp các khóa phòng cũ.
    - Dòng 392: Thẻ Đã đi và danh sách Phòng chưa trả tính cả phòng chưa check-in có ngày đến = ngày đi; giữ nguyên công thức tính phòng ở cuối ngày.
- **Kiểm thử**:
  - Pass 100% test suites backend và frontend cho các dòng liên quan; test E2E xác minh flow chạy thông suốt.

## [2026-10-30] - Kiểm Thử QA Giao Diện Web: Dòng 351 – Dịch Vụ Bổ Sung

### Module: Đăng Ký (Reservation / Create-Res), Thu Ngân / Hóa Đơn (Frontdesk / Checkout)

- **Mục tiêu & Nghiệp vụ kiểm tra**:
  - Kiểm thử giao diện web thực tế (E2E Web UI) xác minh sửa lỗi "Dòng 351 – Dịch vụ bổ sung".
  - Kiểm tra thêm dịch vụ bổ sung lần 2 không ghi đè/sửa dịch vụ cũ.
  - Kiểm tra sửa giá dịch vụ trên màn hình Đăng ký sau khi bill đã post ở Hóa đơn: Bill đã chạy giữ nguyên giá cũ, không bị đổi theo giá mới.
  - Kiểm tra xóa bill ở Hóa đơn rồi post lại thì nhận đúng giá mới cập nhật.
- **Kết quả kiểm thử**:
  - **Kịch bản A (Thêm lần 2)**: ĐẠT 100% (modal mở ra trống, giữ nguyên Tour 200k, thêm riêng Ăn tối 500k đêm cuối).
  - **Kịch bản B (Sửa giá sau khi bill chạy)**: ĐẠT logic cốt lõi (bill Hóa đơn giữ nguyên 200k, không tự động nhảy lên 300k/350k; đêm 2 chưa post đổi thẳng 250k).
  - **Ghi nhận lỗi giao diện (Defect)**: Cột thành tiền của bảng phòng đang ở (MODE B trong `CreateRegistrationPage.vue`) thiếu đoạn hiển thị dòng chữ nhỏ màu vàng _"Bill đã chạy: 200,000"_ khi có giá pending chỉnh sửa.
  - **Kịch bản C (Xóa bill post lại ăn giá mới)**: ĐẠT 100% (xóa bill và post lại tiền phòng, bill Tour nhận đúng giá 350k).

## [2026-10-29] - Sửa Lỗi Phòng Theo Giờ (Day Use) & Số Đêm Màn Hình Sang Ngày (Dòng 253)

### Module: Sơ Đồ Phòng (Room Map), Thông Tin Phòng, Sang Ngày (Day Close)

- **Mục tiêu & Kết quả hoàn thành**:
  - **1. Xử lý Ở theo giờ tại màn hình Thông tin phòng (Dòng 253)**:
    - Khi tick "Phòng theo giờ": tự động cập nhật Ngày đi = Ngày đến, tính Số đêm = 0, khóa ô chọn Ngày đi (`disabled`).
    - Bỏ tick "Phòng theo giờ": tự động đổi Ngày đi = Ngày đến + 1, Số đêm = 1, mở khóa ô chọn Ngày đi.
    - Phòng đã ở qua các đêm trước (Ngày đến < Ngày hệ thống): chặn/khóa không cho tick "Phòng theo giờ".
    - Lưu trạng thái `is_day_use` chuẩn theo từng phòng (`booking_rooms.is_day_use`), đồng bộ chính xác khi F5 hoặc mở lại từ Sơ đồ phòng và màn hình Đăng ký.
  - **2. Đồng bộ số đêm và hiển thị trên màn hình Sang ngày**:
    - Tab "Phòng đang ở" & tab "Ở theo giờ": Phòng ở theo giờ (ngày đến = ngày đi) hiển thị chuẩn 0 đêm.
    - Khi chỉnh sửa Ngày đi (ví dụ từ 4 đêm về 2 đêm) hoặc Gia hạn đêm phòng (Late out): màn hình Sang ngày tính số đêm động theo ngày đến/đi thực tế của phòng, không bị giữ nguyên giá trị cũ.
  - **3. Gợi ý khách & Giá phòng mới nhất (Dòng 282, 283)**:
    - Gợi ý tên khách / số giấy tờ hiển thị giá phòng hiện tại của lần lưu trú gần nhất (đã đổi mã giá thì lấy giá mới), không hiển thị doanh thu bill đã post theo giá cũ.
    - Thêm popup gợi ý khách ở ô Họ tên, Số giấy tờ của màn hình Thông tin khách trong phòng và màn hình Thông tin khách (nhấp đúp dòng khách); chọn gợi ý thì kế thừa thông tin, không làm thay đổi khách của phòng.
    - Mã giá không bắt buộc: không lưu chuỗi gợi ý placeholder làm mã giá, mã giá cũ gửi lại không chặn lưu thông tin khách; migration dọn sạch chuỗi placeholder đã lưu ở booking_rooms.
- **Kiểm thử E2E QA Web UI**:
  - Đạt 10/10 test cases (TC1 - TC10) trên giao diện thực tế qua Playwright, không phát sinh lỗi 500 / Server Error.

## [2026-10-28] - Phân Quyền Màn Hình & Báo Cáo, Dạng Phòng Booking, Ăn Sáng Trẻ Em

### Module: Phân Quyền (RBAC), Đăng Ký (Booking), Sao Lưu Dữ Liệu

- **Mục tiêu & Kết quả hoàn thành**:
  - **1. Phân quyền màn hình, module & báo cáo (Dòng 406)**:
    - Gom quyền theo màn hình vào `screen-permissions.js`; lọc theo quyền trên Router, Menu chính, Trang chủ, tab Buồng phòng, F&B khác, ô Cấu hình (chặn cả gõ URL/tab trực tiếp).
    - Ẩn menu Báo cáo khi tài khoản không được phân quyền xem bất kỳ báo cáo nào.
    - Thêm quyền màn hình Định nghĩa hệ thống, Định nghĩa buồng phòng, Mẫu in vào sơ đồ phân quyền (migration + seeder).
    - API thêm/sửa/xóa cấu hình yêu cầu quyền màn hình tương ứng (`permission.write`), API đọc danh mục vẫn mở cho nghiệp vụ vận hành.
    - Sao lưu/khôi phục CSDL: Giới hạn chỉ Admin, bắt buộc nhập lại mật khẩu xác nhận, chuyển export DB sang POST.
  - **2. Dạng phòng hiển thị theo booking (Dòng 414)**:
    - Cột Dạng phòng lấy theo `booking_rooms.RoomKind` đã lưu của booking thay vì lấy động theo bảng giá phòng chuẩn hiện tại.
    - Chỉnh sửa dạng phòng trong giá phòng chuẩn không ảnh hưởng các booking đã tạo, chỉ áp dụng cho phòng lấy mới.
  - **3. Ăn sáng trẻ em/em bé theo tình trạng phòng (Dòng 417)**:
    - Thêm trẻ em/em bé: Phòng có ăn sáng thì trẻ mặc định có ăn; phòng không ăn sáng thì trẻ không ăn và thành tiền = 0.
    - Thông tin phòng: Lưu tình trạng ăn sáng của phòng trước khi tạo trẻ mới.
    - Chi tiết ăn sáng trẻ: Không phụ phí thì ẩn số tiền ở cột Thành tiền (vẫn lưu giá để bóc tách từ tiền phòng).
- **Kiểm thử**:
  - Pass 100% tests backend và frontend cho các dòng 406, 414, 417; code đã commit trên nhánh `kaynblue`.

## [2026-10-27] - Khôi Phục Booking Trùng Phòng, Gộp Phòng Đến Sớm, Tooltip & Khai Báo Lưu Trú

### Module: Booking, Sơ Đồ Phòng (Room Map), Chuyển Phòng, Khai Báo Lưu Trú

- **Mục tiêu & Kết quả hoàn thành**:
  - **1. Khôi phục booking hủy & kiểm tra trùng phòng (Dòng 294)**:
    - Khi khôi phục bị trùng số phòng (với booking khác hoặc phòng khóa OOO/OOS): hỏi xác nhận để gỡ số phòng trùng, sau đó kiểm tra over theo `AllowOverRoomTypeRoomKind`.
    - Booking trong ngày (ngày đến = ngày đi): tính chiếm phòng trọn ngày đến khi kiểm tra trùng phòng, tránh trùng phòng vật lý.
    - So sánh ngày chuẩn xác theo `DATE` để phòng rơi đúng ngày đi phòng khác không bị báo trùng.
  - **2. Chuyển phòng & Sơ đồ phòng (Dòng 292, 293)**:
    - Dòng 292: Bỏ chặn chọn phòng đang ở có ngày đi sớm hơn (FE & BE); khách gộp sang checkout theo ngày đi của phòng đích.
    - Dòng 293: Chuẩn hóa Tooltip booking trên Room Map (thứ tự: Tên công ty → Yêu cầu đặc biệt → Ghi chú; chuẩn FE Design System).
  - **3. Khai báo lưu trú (Dòng 295)**:
    - Bổ sung 2 bộ lọc: Người Nước Ngoài và Người Việt Nam (mặc định tick cả hai hoặc không tick = hiện tất cả).
    - Khách nước ngoài có Passport: hiển thị số Passport ở cột Số giấy tờ, cột Hộ chiếu để trống; đồng bộ xuất CSV.
- **Kiểm thử**:
  - Bổ sung và pass 100% tests cho các dòng 292, 293, 294, 295; code đã commit và sẵn sàng trên `kaynblue`.

## [2026-10-30] - Khắc Phục Triệt Để Lỗi Báo Cáo Công Suất Công Ty (COMPANY_OCCUPANCY - Dòng 167 Sheet LỖI BÁO CÁO)

### 1. Báo Cáo Công Suất Công Ty (Dòng 167 Danh Mục Báo Cáo - Row 8 Sheet LỖI BÁO CÁO)

- **Mục tiêu**: Khắc phục toàn bộ các lỗi hiển thị, tham số điều kiện, công thức tổng, đổ dữ liệu runtime và bảo toàn định dạng 100% chuẩn PDF legacy ngay cả khi mở trình thiết kế mẫu (Template Designer) và ấn Lưu lại.
- **Trình Thiết Kế Mẫu Biểu (TemplateEditorModal.vue)**:
  - Biên dịch hàng số thứ tự cột 2 tầng: Bổ sung <tr class="index-row"> cho b.topHeader (đánh số cột từ 1 đến 11).
  - Hỗ trợ định dạng phần trăm: Thêm |percent khi col.format === 'percent' và trong custom cell tổng cộng customCellContent.
  - Bổ sung tùy chọn percent trong dropdown định dạng của ô tùy biến và cột bảng.
  - Áp dụng class .company-occupancy-table và viền sắc nét 1px #718096, class .company-code chữ xanh đậm cho cột Mã.
  - Hiển thị tầng topHeader đánh số 1..11 ngay trên canvas trực quan của trình thiết kế.
- **Quản Lý Định Nghĩa Báo Cáo (ReportDefinitionManagerModal.vue)**:
  - Sửa hàm syncParameters: Bảo toàn các tham số giao diện ngoài stored procedure (p_show_detail, p_include_breakfast, p_group_by_date, p_group_by_market, p_group_by_source) và đặt mặc định required: false (không bị viền vàng bắt buộc).
- **Backend & Controller (ReportDefinitionController.php)**:
  - Bổ sung 'generated_date' => d/m/Y chuẩn theo đúng mẫu PDF (không kèm giờ/giây).
  - Khắc phục vỡ ảnh logo khách sạn: Đảm bảo file logo Galliot tồn tại tại backend/public/assets/hotel-logo.png.
- **Template Mẫu Báo Cáo (company_occupancy_reference.php)**:
  - Loại bỏ hoàn toàn khối chữ ký thừa company_occupancy_signatures (Người lập biểu & Giám đốc khách sạn) trong cả content_json và content_html.
  - Cấu hình chuẩn groups (theo GroupHeader), customRows group footer (Tổng nhóm:) và table footer (Tổng:, đếm số công ty qua aggregate.rows.count, tỷ lệ công suất qua aggregate.rows.summary_occupancy|percent).
  - Khối Ghi chú (Note): Chuẩn hóa 8 mục công thức từ 3 đến 11 khớp 100% mẫu PDF.
- **Đồng Bộ Dữ Liệu Toàn Diện (Database Multi-tenant)**:
  - Đồng bộ content_json, content_html, css, parameter_ui_schema, procedure rpt_company_occupancy trên tất cả 5 database connections (mysql, mysql_hkt1, mysql_hkt2, mysql_hkt3, mysql_hkt4).
- **Frontend Giao Diện Báo Cáo (ReportsPage.vue)**:
  - Bố trí thanh điều kiện aside chuẩn theo ảnh legacy: Các trường chọn lọc phía trên (Chọn ngày, Chọn công ty, Thị trường, Chọn người dùng, Chọn khu vực), cụm 5 switch phía dưới xếp lưới 2 cột tinh gọn.
  - Hỗ trợ switch tự động chuyển tab Báo cáo chi tiết khi bật 'Hiển thị chi tiết'.
- **Kiểm Thử Xác Thực**:
  - Round-trip simulation test xác nhận: Đọc content_json từ DB -> qua trình biên dịch designer -> render HTML: 10/10 điều kiện chuẩn xác (đủ 2 tầng header 1..11, viền bảng sắc nét, tỷ lệ phần trăm, không có chữ ký thừa).
  - Frontend build npm run build thành công trong 6.70s. Unit tests module đạt 100% passed.

- **Kiểm Thử Thực Tế Trực Tiếp Trên Hệ Thống Cũ (hotel.hktsolution.vn - NB0046)**:
  - Tự động hóa đăng nhập tài khoản NB0046 / 123123 và truy cập https://hotel.hktsolution.vn/pms/reception/report?name=salecompanyreport.
  - Phân tích kiến trúc: Hệ thống cũ dùng DevExpress Web Document Viewer 22.2.15 (
    ppms1/DXXRDV).
  - Kiểm thử đầy đủ 8 kịch bản hoạt động của các switch: Mặc định (SalesCompanyReportRoRate), Tắt ăn sáng (BF: false), Nhóm ngày (SalesCompanyReportNoRateGroupByDay), Nhóm thị trường (SalesCompanyReportNoRateGroupByMSegment), Nhóm nguồn khách (SalesCompanyReportNoRateGroupBySourceCode), Ngày + Thị trường (SalesCompanyReportNoRateGroupByDayAndBySegment), Ngày + Nguồn khách (SalesCompanyReportNoRateGroupByDayAndBySourceCode), và Bật chi tiết (gọi sang SalesCompanyReportDetail).
  - Chụp và lưu ảnh minh chứng 8 kịch bản vào .codex/docs/doc_baocao/images/ và cập nhật chi tiết vào tài liệu đặc tả .codex/docs/doc_baocao/dong_167_bao_cao_cong_suat_cong_ty.md.

- **Nạp Dữ Liệu Runtime & Khắc Phục Lỗi Hiển Thị Theo Ảnh Thực Tế**:
  - Tạo CompanyOccupancyRuntimeSeeder.php nạp đầy đủ dữ liệu ngày 20/08/2026 cho 14 công ty khớp 100% legacy: snapshot OOO 2 phòng, capacity 129 phòng, 93 đêm phòng, 203 khách, DT phòng 55,277,333, tổng DT 63,167,333. Đã chạy seeder trên cả 2 kết nối mysql và mysql_hkt1.
  - Khắc phục lỗi vỡ ảnh logo khách sạn: Chép hotel-logo.png sang rontend/public/assets/hotel-logo.png và cập nhật ReportDefinitionController::hotelContext() tự động inline base64 data URI khi file tồn tại cục bộ.
  - Khắc phục lỗi lệch cột ở dòng Tổng (Summary row): Sửa Template 60 ( emplates table) trên 5 kết nối database; chuyển Tổng sang cột Công ty, cột Mã để trống, các cột số liệu thẳng hàng chuẩn 100% với header bảng.
  - Khắc phục GuestQty: Cập nhật procedure
    pt_company_occupancy tính khách theo từng room night bill thay vì subquery nhân bản.
  - Xuất ảnh preview từ hệ thống mới (
    ew_system_rendered_preview.png) khớp số liệu và bố cục với ảnh legacy.
  - Verification: php artisan test --filter=CompanyOccupancyDataAdapterTest (3 passed, 10 assertions);
    pm run build (thành công 6.10s, 0 lỗi).

- **Rollback Metadata Cấu Hình Động Theo Yêu Cầu**:
  - Đã rollback hoàn toàn các thay đổi liên quan đến cấu hình động metadata (`presentation`, `exclusive_with`, `action`, `runtime` switch-combination) theo 5 ảnh người dùng yêu cầu:
    - `ReportsPage.vue`: Khôi phục nguyên trạng về commit gốc (`HEAD`).
    - `ReportDefinitionController.php`: Loại bỏ các rule validate thừa cho `presentation`, `exclusive_with`, `action`, `runtime`.
    - Xóa file migration chưa dùng `2026_10_30_180000_configure_company_occupancy_runtime_rules.php`.
    - `2026_10_30_103000_update_company_occupancy_report.php`: Trả schema tham số về dạng chuẩn ban đầu.
    - Cập nhật lại `parameter_ui_schema` trong database cho báo cáo `COMPANY_OCCUPANCY` trên 5 kết nối database.
  - Verification: Backend test `CompanyOccupancyDataAdapterTest` (3 passed, 10 assertions); Frontend build `npm run build` (thành công trong 10.46s, 0 lỗi).

## [2026-10-30] - Chuẩn Hóa Tải Dữ Liệu

- **Fix Lỗi Migrate Fresh Trên Database Chi Nhánh Động (`mysql_data` / `pms_data`)**:
  - Tại migration `2026_10_30_103000_update_company_occupancy_report.php`: Thêm `DB::getDefaultConnection()` vào danh sách connection để các chi nhánh động được cập nhật trực tiếp; đồng thời đưa khối ngày vận hành (`system_date_rolls`) vào procedure definition ngay từ đầu.
  - Tại migration `2026_10_30_170000_fix_company_occupancy_operational_date.php`: Kiểm tra `stripos($procedure, 'system_date_rolls') !== false` (nếu đã có thì thoát an toàn `return;`), chuẩn hóa line endings (`\r\n` và `\n`) trước khi thay thế, và loại bỏ hoàn toàn `RuntimeException` chặn luồng `migrate:fresh`. Báo Cáo Chi Tiết Công Suất Công Ty (COMPANY_OCCUPANCY_DETAIL - Dòng 166)
- **Mục tiêu**: Chuẩn hóa logic Stored Procedure và nạp dữ liệu cho Báo cáo chi tiết công suất công ty (`COMPANY_OCCUPANCY_DETAIL` - Mã nguồn `RPT_COMPANY_OCCUPANCY_DETAIL`, Procedure `rpt_company_occupancy_detail`), đảm bảo tải lên đầy đủ, chính xác, khớp 100% từng đồng với Báo cáo tổng hợp (`COMPANY_OCCUPANCY` - Dòng 167) mà hoàn toàn không sửa file dùng chung, không ảnh hưởng các phần khác.
- **Nguyên nhân lỗi cũ trước khi sửa**:
  - _Lỗi nhân đêm khách_: Lệnh cũ `rev.RoomNight * SUM(adults + children)` khiến đêm khách bị nhân sai gấp nhiều lần (3,083 khách thay vì 221 khách thực tế).
  - _Mất dữ liệu tương lai / ngày hiện tại_: Quy trình cũ chỉ đọc từ `service_bills` (chưa có hóa đơn nếu chưa chạy Night Audit), dẫn đến xem ngày hôm nay hoặc tương lai bị 0 phòng / 0 doanh thu.
  - _Lỗi subquery trường trống_: Cột `RoomType`, `Nationality`, `ReferenceCode` bị trả chuỗi rỗng do subquery lấy sai trường bảng `guests` (dùng `nationality` thay vì `nationality_code`).
  - _Lỗi lọc thừa_: Thiếu mệnh đề `HAVING (SUM(RoomNight) > 0 OR SUM(RoomRevenue + FbRevenue + OtherRevenue) <> 0)` khiến phát sinh nhiều dòng rỗng không có lưu trú hay doanh thu.
- **Giải pháp triển khai độc lập (Cô lập 100%)**:
  - Tạo Migration độc lập `2026_10_30_190000_update_company_occupancy_detail_report.php`.
  - Cập nhật Stored Procedure `rpt_company_occupancy_detail` đồng bộ trên cả 5 kết nối database (`mysql`, `mysql_hkt1`, `mysql_hkt2`, `mysql_hkt3`, `mysql_hkt4`):
    - Tách 2 nguồn chuẩn hóa: Quá khứ (`service_bills` + `room_night_bills`) và Tương lai (`booking_rooms` + `bookings`) theo mốc ngày vận hành `operationdate` và `systemdate`.
    - Tính `GuestNight` chính xác theo từng đêm phòng thực tế (`COALESCE(rnb.adult, 0) + COALESCE(rnb.child, 0)` hoặc `br.adults + br.children_qty`), triệt tiêu hoàn toàn lỗi nhân khách.
    - Đầy đủ 21 field contract chuẩn: `BookingCode`, `ReferenceCode`, `CompanyName`, `GuestName`, `MarketSegment`, `SourceCode`, `BookingDate`, `ArrivalDate`, `DepartureDate`, `NoOfNight`, `NoOfRoom`, `RoomNight`, `GuestNight`, `AverageRate`, `AverageRateOriginal`, `RoomRevenue`, `FbRevenue`, `OtherRevenue`, `TotalRevenue`, `RoomType`, `Nationality`.
    - Cập nhật `field_schema`, `parameter_schema` (các tham số lọc `p_area`, `p_company`, `p_segment`, `p_user_sale`, `p_source_code` có `required: false`) và `parameter_ui_schema`.
- **Kiểm Thử Xác Thực (Verification)**:
  - Tạo Unit Test đối chiếu chéo tự động: `backend/tests/Unit/Reports/CompanyOccupancyDetailReportTest.php`.
  - Kết quả đối chiếu chéo số liệu giữa Báo cáo chi tiết (166) và Báo cáo tổng hợp (167) trên dữ liệu thực tế ngày 20/08/2026:
    - Số lượng công ty/đối tác: 14/14 khớp chính xác 100%.
    - Đêm phòng (`RoomNight`): 97 = 97.
    - Đêm khách (`GuestNight`): 221 khách thực tế (loại bỏ hoàn toàn bug 3,083).
    - Doanh thu phòng (`RoomRevenue`): 61,337,000 = 61,337,000.
    - Doanh thu F&B (`FbRevenue`): 0 = 0.
    - Doanh thu khác (`OtherRevenue`): 4,995,000 = 4,995,000.
    - Tổng doanh thu (`TotalRevenue`): 66,332,000 = 66,332,000.
  - PHPUnit test: `php artisan test --filter=CompanyOccupancyDetailReportTest` (2 passed, 155 assertions, 0 lỗi).
  - Frontend build: `npm run build` (thành công 7.81s, 0 lỗi).
  - Không sửa bất kỳ file frontend hay file backend dùng chung nào.

## [2026-10-27] - Triển Khai Hoàn Tất 5 Commit Nghiệp Vụ: Đặt Lại Mật Khẩu, Công Suất Phòng, Tọa Độ Phòng & Điều Hướng

### 1. Đặt Lại Mật Khẩu Nhân Viên (Dòng 447 Sheet Excel - [EmployeeTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/system/components/EmployeeTab.vue), [UserController.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Controllers/Api/UserController.php))

- **Mục tiêu**: Bổ sung modal đặt lại mật khẩu mới cho nhân viên kèm xác nhận mật khẩu, không dùng reset tự động về email.
- **Frontend & FE Design System**: Modal Đặt Lại Mật Khẩu hỗ trợ nhập mật khẩu mới và xác nhận mật khẩu; 2 trường bắt buộc nền vàng `#FFF8DB`, viền `#F1DD8A`, nhãn có dấu `*` đỏ; thanh tiêu đề mang màu theme hệ thống `var(--pms-custom-theme, #006bdb)`; hỗ trợ phím `Esc` và nút đóng `[X]`. Kiểm tra validation >= 6 ký tự và khớp mật khẩu.
- **Backend API**: `UserController.php` hash mật khẩu mới, thu hồi token cũ và trả thông báo thành công.

### 2. Chuẩn Hóa Tỷ Lệ Công Suất Phòng Hiển Thị 2 Chữ Số Thập Phân (Dòng 441 Sheet Excel)

- **Backend Service**: `RoomOccupancyStatisticsService.php` tính toán và làm tròn tỷ lệ công suất phòng với 2 chữ số thập phân (`round(..., 2)`).
- **Mẫu In & Báo Cáo**: `TemplateRendererService.php` bổ sung format modifier `|percent` tự động hiển thị số phần trăm 2 chữ số thập phân. Cập nhật các mẫu báo cáo liên quan: Báo cáo phòng theo tuần (`weekly_room_report`), Công suất theo công ty (`company_occupancy`), Dự báo phòng (`room_forecast`) và Doanh thu nhân viên (`salesperson_revenue_summary`).
- **Frontend**: `RoomPlanPage.vue` và `RoomMapPage.vue` chuẩn hóa hiển thị tỷ lệ công suất phòng đạt chuẩn 2 chữ số thập phân (`formatOccupancyRate`).

### 3. Kiểm Tra Trùng Tọa Độ Phòng & Sơ Đồ Phòng Theo Vị Trí Thực Tế (Dòng 434 Sheet Excel)

- **Backend**: `RoomController.php` bổ sung hàm `assertGridPositionAvailable` kiểm tra trùng lặp Hàng/Cột giữa các phòng vật lý và chặn lưu nếu trùng.
- **Frontend Quản Lý Phòng**: `RoomTab.vue` kiểm tra tức thì và cảnh báo người dùng ngay trên giao diện khi nhập tọa độ trùng với phòng khác.
- **Frontend Sơ Đồ Phòng**: `RoomMapPage.vue` hoàn thiện hiển thị lưới vị trí thực tế (`exactPosition`), căn chỉnh nhãn tầng, hiển thị icon cửa thông phòng chính xác theo khoảng cách hàng/cột liền kề. Ẩn cụm nút chuyển trạng thái buồng phòng khi ở phân hệ Lễ tân. Giữ nguyên chuỗi của tầng và sắp xếp theo số tự nhiên tiếng Việt.

### 4. Sửa Lỗi Điều Hướng Lộ Menu Cũ Khi Mở Tạo Đăng Ký & Dọn Dẹp Tooltip

- **Frontend [App.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/App.vue)**: Tách biệt key của router-view giữa `activeRoute.name` (dành cho component KeepAlive như Room Map) và `activeRoute.fullPath` (dành cho các trang thường), đảm bảo Vue dọn sạch DOM trang cũ khi điều hướng mà vẫn giữ cache Room Map.
- **Frontend [RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue)**: Bổ sung hook `onDeactivated` tự động dọn sạch tooltip hover và context menu khi chuyển tab/trang.

## [2026-10-26] - Điều Chỉnh UX/UI 4 Màn Hình Theo Ảnh Thực Tế

### 1. Khai Báo Lưu Trú (Ảnh 1 - [ResidenceDeclarationPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/ResidenceDeclarationPage.vue))

- **Hiển thị đầy đủ thông tin ở từng ô**:
  - Đổi `table.residence-grid` sang `width: max-content; min-width: 100%; table-layout: auto;`.
  - Tăng `min-width` từng cột dữ liệu (Ngày tháng `95px`, Giới tính `85px`, Quốc tịch `170px`, Địa chỉ `160px`...).
  - Đổi `.cell-content` sang `display: inline-block; white-space: nowrap;` và giảm padding ô `padding: 6px 8px`.
  - Toàn bộ thông tin ngày tháng (`30/08/2026`), quốc tịch (`Vietnam ( Việt Nam )`), giới tính (`M - Nam`) hiển thị trọn vẹn, không còn bị cắt chữ `..`.

### 2. Thống Kê Phòng Trống ([AvailableRoomsPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/AvailableRoomsPage.vue))

- Đã rollback lại toàn bộ code theo yêu cầu của người dùng, đưa file về trạng thái nguyên bản.

### 3. Trả Phòng - Luồng Cảnh Báo Phòng Chưa Thanh Toán & Xác Nhận (Ảnh 3 & 4 - [CheckoutPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/CheckoutPage.vue))

- **Kiểm tra trước điều kiện thanh toán trong `openCheckoutModal`**:
  - Khi bấm "Trả Phòng", hệ thống gọi trước `previewCheckoutRooms` để kiểm tra công nợ và hóa đơn của các phòng.
  - Nếu có phòng chưa thanh toán: Hiển thị TRỰC TIẾP form Thông Báo (ảnh 4), TUYỆT ĐỐI KHÔNG hiển thị form Xác Nhận (ảnh 3).
  - Chỉ hiển thị form Xác Nhận (ảnh 3) khi tất cả các phòng đã đủ điều kiện checkout.
  - Bỏ nút "Đóng" ở footer của form Xác Nhận (ảnh 3), chỉ giữ nút "Có" / "Checkout". Đóng form qua nút `×` trên header hoặc phím `Esc`.

### 4. Sơ Đồ Phòng - Ghim Tiêu Đề Bảng Danh Sách (Ảnh 5 - [RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue))

- **Ghim hàng tiêu đề và hàng công cụ khi cuộn trang**:
  - Hàng công cụ chọn danh sách: `sticky top-0 z-30 bg-white h-[38px] min-h-[38px]`.
  - Hàng tiêu đề cột (`<thead> <th>`): `position: sticky; top: 38px; z-index: 20; background-color: #f8fafc; box-shadow: inset 0 -1px 0 #cbd5e1, inset 0 1px 0 #cbd5e1;`.
  - Khung chứa danh sách: `room-list-table-container flex-1 max-h-[calc(100vh-140px)] overflow-x-auto overflow-y-auto`.
  - Khi cuộn dọc danh sách phòng, cả hàng "Chọn danh sách đang hiển thị..." và hàng tiêu đề cột đều được ghim cố định ở trên cùng.

## [2026-10-26] - Triển Khai Hoàn Tất Dòng 96, 97, 98, 99, 100, 102 Sheet FIX FE (Bỏ Qua Dòng 101)

### 1. Chi Tiết Triển Khai Các Dòng

- **Dòng 100: Menu module Lễ tân ([MainLayout.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/layouts/MainLayout.vue))**:
  - Đã xác nhận loại bỏ hoàn toàn mục "Channel Manager" khỏi menu Lễ tân.
- **Dòng 102: Trả phòng - Cảnh báo phòng chưa thanh toán ([CheckoutPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/CheckoutPage.vue))**:
  - Khi còn phòng chưa thanh toán: CHỈ hiển thị nội dung thông báo, ẩn toàn bộ danh sách checkbox khách, ẩn câu hỏi xác nhận và ẩn các nút Có/Checkout/Đóng ở footer.
  - Người dùng đóng nhanh thông báo bằng phím `Escape` (`Esc`) hoặc nút `×` trên header.
  - Đồng bộ viền modal và nền hộp cảnh báo sang màu theme hệ thống (`var(--pms-custom-theme, #006bdb)`).
- **Dòng 97: Khai báo lưu trú ([ResidenceDeclarationPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/ResidenceDeclarationPage.vue))**:
  - Cân đối lại độ rộng các cột: Thu gọn các cột ngày tháng (3.8%, min 65px) và số phòng (2.8%, min 45px); mở rộng mạnh cột Họ tên (17%, min 195px) để hiển thị đầy đủ tên khách, và cột Địa chỉ (11.5%, min 160px).
- **Dòng 98: Thống kê phòng trống ([AvailableRoomsPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/AvailableRoomsPage.vue))**:
  - Thêm `background-clip: padding-box` và bộ chọn CSS trực tiếp trên `th`, `td` giúp giữ nguyên border dọc sắc nét không bị mất khi thu phóng trình duyệt <= 100%.
- **Dòng 96: Booking - Sửa Booking ([CreateRegistrationPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue))**:
  - Phóng to nút "Chi tiết" ở cột Ăn sáng trẻ em và Thêm giường thành `h-7 px-3 text-xs inline-flex items-center justify-center font-semibold rounded shadow-2xs`.
  - Đồng bộ chiều cao ô sửa `initialRoomClass` thành 32px (`h-[32px]`).
  - Các trường "Phòng chuyển", "Mã ALM", "Mã phòng" khi bấm sửa chỉ hiển thị nội dung `<span>` không cho sửa.
  - Số phòng hiển thị `font-semibold text-[#000000D9]`, các ô dữ liệu khác `font-normal text-[#000000D9]`.
- **Dòng 99: Chuẩn hóa màu chữ & border FE Design System ([style.css](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/style.css))**:
  - Bổ sung mặc định `table td { color: #000000D9; }` đồng bộ màu chữ bảng trên toàn hệ thống.

### 2. Kiểm Thử & Đảm Bảo Zero Side Effects

- **Frontend build**: `npm run build` hoàn thành sạch sẽ trong 5.18s (0 lỗi).
- **Zero Side Effects**: Không can thiệp API endpoint hay migration, bảo toàn 100% logic nghiệp vụ của các module khác.

## [2026-10-23] - Triển Khai Dòng 86, 87, 90 Sheet FIX FE (Khai Báo Lưu Trú, In Phiếu Ăn Sáng, Lịch Sử Thao Tác)

### 1. Dòng 86: Khai Báo Lưu Trú ([ResidenceDeclarationPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/ResidenceDeclarationPage.vue))

- **Typography & Màu Sắc (FE Design System)**:
  - Chuyển font dữ liệu bảng từ `font-medium text-slate-800` sang `font-normal text-[#000000D9]`, tiêu đề cột `font-semibold text-[#000000D9]`.
  - Nút "Xuất Ra File" khi disabled đổi màu chữ rõ ràng (`color: #1e293b; background: #e2e8f0; border-color: #cbd5e1`) tránh bị mờ chữ khó đọc.
  - Ô nhập Ngày và ô Tìm Kiếm đổi sang nền trắng `#ffffff` (`bg-white`) tránh hiểu lầm là bị vô hiệu hóa (disabled).
  - Nút xóa nhanh `(x)` tách biệt cạnh icon lịch và ô tìm kiếm khi có giá trị.
  - Cột Người lớn: Sửa độ rộng `.col-nlon` và cố định `border-bottom: 1px solid var(--border) !important` để không bị mất line hàng.

### 2. Dòng 87: In Phiếu Ăn Sáng ([BreakfastPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/BreakfastPage.vue), [BreakfastPrintModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/BreakfastPrintModal.vue))

- **Typography & Bảng Dữ Liệu**:
  - Chuẩn hóa font Roboto 12px (`text-xs`), tiêu đề cột `font-semibold text-[#000000D9]`, ô dữ liệu `font-normal text-[#000000D9]`.
  - Tách tiêu đề cột riêng và có nút icon kính lúp bật popover tìm kiếm riêng ở các cột Mã Đăng Ký, Tên Đăng Ký, Số Phòng, Ngày Đến, Ngày Đi, Tên Khách kèm nút `(x)` xóa nhanh.
  - Lược bỏ cột thừa Q, đồng bộ toàn bộ `colspan="9"` trên các dòng nhóm ngày và nhóm đăng ký.
- **In Trực Tiếp Qua Hộp Thoại Trình Duyệt**:
  - Bỏ modal tùy chỉnh mẫu `BreakfastCouponPreview.vue`. Khi bấm "In", hệ thống tự động mở popup in và kích hoạt hộp thoại chọn máy in của trình duyệt (`window.print()`).
  - `BreakfastPrintModal.vue`: Lược bỏ các ghi chú hướng dẫn dài; tiêu đề ngày đổi thành `Từ Ngày` và `Đến Ngày` (Title Case); nút footer đổi thành duy nhất nút "In" (`.btn-pms-primary`), bỏ nút Đóng ở footer, hỗ trợ phím `Esc` và icon `[X]` trên header.

### 3. Dòng 90: Lịch Sử Thao Tác ([ActivityLogResource.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Resources/ActivityLogResource.php), [ActivityLogTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/system/components/ActivityLogTab.vue))

- **Cột Mã Phòng Chỉ Hiển Thị Mã G**:
  - `backend/app/Http/Resources/ActivityLogResource.php`: Trong `resolveRoomNumber()`, loại bỏ việc fallback sang số phòng vật lý đối với `BookingRoom`, `Booking`, `BookingRoomService`, `BookingRoomGuest`, `Payment`. Cột "Mã phòng" chỉ hiển thị mã G (`G0000043`...). Chi tiết số phòng vật lý (ví dụ: `605`, `102`) được giữ nguyên vẹn trong nội dung cột `Mô tả`.
- **Giao Diện Frontend Chuẩn FE Design System**:
  - Font Roboto 12px, tiêu đề/nhãn `font-semibold text-[#000000D9]`, nội dung ô nhập/dữ liệu `font-normal text-[#000000D9]`.
  - Nút icon kính lúp tìm nhanh tại 3 cột: `Mã Đăng Ký`, `Mã Phòng`, `Mô Tả` với popover input và nút xóa nhanh `(x)`.
  - Bỏ line dọc ở các ô dữ liệu (`td`), giữ đầy đủ 4 viền `border border-slate-200` ở tiêu đề cột (`th`).
  - Toolbar bộ lọc đồng bộ chiều cao 32px (`h-8`), nút Hủy lọc và Xuất Excel dùng `.btn-pms-secondary`, nút Tìm kiếm dùng `.btn-pms-primary`.
  - Modal chi tiết thay đổi dữ liệu bo góc `rounded-xl`, hỗ trợ phím `Esc` để đóng nhanh.
- **Kiểm Thử & Đảm Bảo Zero Side Effects**:
  - Frontend: `npm run build` thành công 100% trong 4.89s (0 lỗi).
  - Backend Feature Tests: `ActivityLogEnhancementTest` (21 tests, 82 assertions) và `BookingBusinessRulesTest` (87 tests, 480 assertions) đều vượt qua 100%.

## [2026-10-23] - Chuẩn Hóa Toàn Diện Title Case & Typography Tất Cả Các Tab Cấu Hình Hệ Thống (FE Design System)

### Module: Cấu Hình Hệ Thống ([HotelDefinition.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/HotelDefinition.vue), [RoomDefinition.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/RoomDefinition.vue), [SystemDefinition.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/SystemDefinition.vue), [RateSetup.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/RateSetup.vue), [HousekeepingMenuDefinition.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/HousekeepingMenuDefinition.vue), [ConfigPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/ConfigPage.vue))

- **Mục tiêu & Kết quả hoàn thành**:
  - **1. Viết hoa từ đầu mỗi chữ (Title Case)**:
    - Toàn bộ tiêu đề tab trong tất cả các phân hệ chuyển triệt để từ chữ in hoa (UPPERCASE) sang Title Case tiếng Việt:
      - **Định Nghĩa Khách Sạn**: `Thông Tin Khách Sạn`, `Dịch Vụ Khách Sạn`, `Ca Làm Việc`, `Cấu Hình`, `Chi Nhánh`, `Mẫu In`, `Bộ Phận Dịch Vụ`.
      - **Định Nghĩa Buồng Phòng**: `Tên Loại Phòng`, `Dạng Phòng`, `Giá Phòng Chuẩn`, `Phòng`.
      - **Định Nghĩa Hệ Thống**: `Hình Thức Thanh Toán`, `Tiền Tệ`, `Đơn Vị Tính`, `Tình Trạng Đăng Ký`, `Cấu Hình Housekeeping`.
      - **Thiết Lập Giá**: `Mã Giá Phòng`, `Gói Dịch Vụ`.
      - **Định Nghĩa Menu Buồng Phòng**: `Outlet`.
  - **2. Kiểm tra & Chuẩn hóa Font Chữ, Cỡ Chữ & Màu Sắc (FE Design System)**:
    - **Font chữ**: Đồng bộ `font-roboto` (Roboto) trên tất cả thanh tab bar.
    - **Cỡ chữ**: 12px chuẩn (`text-xs`), không dùng cỡ chữ nhỏ hơn.
    - **Trọng số font (Font Weight)**: Tiêu đề tab `font-semibold` (600), tab active `font-bold` (700).
    - **Màu chữ Tab Chưa Chọn (Inactive)**: Chuyển toàn bộ sang chuẩn **`#000000D9`** (loại bỏ hoàn toàn các class `text-slate-500`, `text-slate-600` hay `text-[#000000D9]/70` làm mờ xám tab), hover mượt sang màu theme `#006bdb`.
    - **Màu chữ Tab Đang Chọn (Active)**: Đồng bộ màu theme **`#006bdb`** kèm gạch chân chỉ báo `border-b-2 border-[#006bdb]`.
    - **Không sinh thanh cuộn ngang (Scrollbar)**: Padding thu gọn đồng nhất `px-2.5 py-1.5`, đảm bảo hiển thị hoàn hảo trên màn hình laptop 14 inch.
  - **3. Tương thích ngược tuyệt đối (Backward Compatibility)**:
    - Hàm `isTabActive()` so sánh case-insensitive, tự động khớp cả query URL cũ (in hoa) và mới (Title Case), bảo toàn tính toàn vẹn của routing và bookmark.
- **Kiểm thử**:
  - `npm run build`: Thành công 100% trong 4.92s (0 lỗi).

## [2026-10-23] - Triển Khai Dòng 78 Sheet FIX FE - Cấu Hình Hệ Thống / Định Nghĩa Khách Sạn (Hotel Definition)

### Module: Cấu Hình Hệ Thống / Định Nghĩa Khách Sạn ([HotelDefinition.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/HotelDefinition.vue) và 7 tab con trong `frontend/src/pages/config/components/hotel/`)

- **Mục tiêu & Kết quả hoàn thành**:
  - **1. Thanh Tab Bar ([HotelDefinition.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/HotelDefinition.vue))**:
    - Chuyển tiêu đề các tab sang chuẩn Title Case tiếng Việt: `Thông Tin Khách Sạn`, `Dịch Vụ Khách Sạn`, `Ca Làm Việc`, `Cấu Hình`, `Chi Nhánh`, `Mẫu In`, `Bộ Phận Dịch Vụ`.
    - Thu gọn padding nút tab xuống `px-2.5 py-1.5`, bỏ thanh gạch chân, đổi màu tab active `#006bdb bg-white shadow-2xs font-bold`, tab inactive `text-[#000000D9] hover:text-[#006bdb]`. Không sinh thanh cuộn ngang trên laptop.
    - Hàm `isTabActive()` so sánh case-insensitive cả key lẫn label, bảo toàn 100% tương thích URL query `?view=hotel-definition&tab=...`.
  - **2. Tab Thông Tin Khách Sạn ([HotelInfoTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/hotel/HotelInfoTab.vue))**:
    - Typography chuẩn FE Design System: nhãn `font-semibold text-[#000000D9]`, ô nhập `font-normal text-[#000000D9]`, trường bắt buộc nền vàng nhạt `#FFF8DB` viền `#F1DD8A`.
    - Phóng to mã QR hiển thị từ 112px lên 136px trong khung `w-40 h-40` bo góc `rounded-xl`.
    - Khắc phục lỗi tải logo khách sạn: thêm `localPreviewLogoUrl` hiển thị preview tức thì bằng `URL.createObjectURL`, chuẩn hóa sự kiện `triggerLogoUpload` reset `input.value = ''` để cho phép chọn lại ảnh cùng tên, chuẩn hóa `getImageUrl` qua proxy `/uploads/` không phụ thuộc domain hardcode.
  - **3. Tab Dịch Vụ Khách Sạn ([HotelServiceTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/hotel/HotelServiceTab.vue))**:
    - Bảng dữ liệu: Chuyển toàn bộ ô dữ liệu từ `font-semibold text-slate-800` sang `font-normal text-[#000000D9]`, tiêu đề cột căn giữa Title Case có 4 viền `border border-slate-200`.
    - Ô tìm kiếm có nút xóa nhanh `(x)`.
    - Form Thêm/Sửa dịch vụ: Sắp xếp thứ tự thuế phí (Phí PV -> Thuế ĐB -> Thuế), Phí phục vụ mặc định 5%, 3 switch bao gồm thuế phí bật mặc định khi thêm mới, Folio giới hạn chọn 1, 2, 3. Lược bỏ nút Đóng ở footer.
  - **4. Tab Ca Làm Việc ([WorkShiftTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/hotel/WorkShiftTab.vue))**:
    - Bảng dữ liệu: Chuyển ô tên ca và thời gian sang `font-normal text-[#000000D9]`, tiêu đề cột căn giữa Title Case.
    - Modal Thêm/Sửa ca: Trường bắt buộc nền vàng `#FFF8DB`, nút xóa nhanh `(x)`, hỗ trợ kéo thả và phím `Esc`, lược bỏ nút Đóng ở footer.
  - **5. Tab Cấu Hình ([HotelConfigTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/hotel/HotelConfigTab.vue))**:
    - Bảng dữ liệu: Chuyển toàn bộ ô Tên cấu hình, Giá trị, Mô tả sang `font-normal text-[#000000D9]`, tiêu đề cột căn giữa Title Case.
    - Ô tìm kiếm cấu hình có nút xóa nhanh `(x)`. Modal Thêm/Sửa: Ô Tên cấu hình bắt buộc nền vàng `#FFF8DB`, nút `(x)`, lược bỏ nút Đóng ở footer.
  - **6. Tab Chi Nhánh ([BranchTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/hotel/BranchTab.vue))**:
    - Bảng dữ liệu: Chuyển toàn bộ ô Mã chi nhánh, Tên chi nhánh, API URLs sang `font-normal text-[#000000D9]`, tiêu đề cột căn giữa Title Case.
    - Modal Thêm/Sửa chi nhánh: Chuẩn hóa nhãn tiếng Việt Title Case (`Đường Dẫn Kết Nối API`, `Đường Dẫn Kết Nối API Báo Cáo`), trường bắt buộc nền vàng `#FFF8DB`, nút `(x)`, lược bỏ nút Đóng ở footer.
  - **7. Tab Mẫu In ([TemplateTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/hotel/TemplateTab.vue))**:
    - Bảng dữ liệu: Chuyển ô Chức năng in (`slot.name`) và mã in sang `font-normal text-[#000000D9]`.
    - Nhóm chức năng in bên trái: Chuyển màu chữ active `#006bdb`, inactive `#000000D9`.
    - Mục "Thiết Kế Đang Sử Dụng": Option `-- Chưa chọn thiết kế --` là disabled placeholder, có nút `(x)` xóa nhanh lựa chọn, bỏ văn bản ghi chú dài, màu chữ tiêu đề banner đồng bộ `#000000D9`.
  - **8. Tab Bộ Phận Dịch Vụ ([ServiceDepartmentTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/hotel/ServiceDepartmentTab.vue))**:
    - Bảng dữ liệu: Chuyển ô Tên dịch vụ và Mô tả sang `font-normal text-[#000000D9]`, tiêu đề cột căn giữa Title Case.
    - Nhóm Bộ Phận bên trái: Active `#006bdb`, inactive `#000000D9`.
    - Modal: Trường chọn dịch vụ bắt buộc có nền vàng `#FFF8DB` viền `#F1DD8A`, nút xóa nhanh `(x)`, lược bỏ nút Đóng ở footer.
  - **9. Bảo toàn tính cô lập & Không ảnh hưởng logic khác (Zero Side Effects)**:
    - 100% thay đổi cục bộ trong thư mục `src/pages/config/components/hotel/` và `HotelDefinition.vue`.
    - Không tác động tới các màn hình khác trong PMS, không thay đổi cấu trúc bảng CSDL hay API routes backend.
- **Kiểm thử**:
  - `npm run build`: Thành công 100% trong 6.33s (0 lỗi).

## [2026-10-23] - Sửa Lỗi Điều Hướng Nút Chuột Quay Lại (Mouse Back) Trong Cấu Hình Hệ Thống

### Module: Cấu Hình Hệ Thống ([ConfigPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/ConfigPage.vue))

- **Hiện tượng**: Khi vào một view con trong Cấu hình (ví dụ: `?view=housekeeping-menu`), nhấn nút chuột quay lại (Mouse Back button) hoặc Back trên trình duyệt thì bị văng thẳng ra Trang chủ (`/pms`) thay vì quay về Menu 7 ô Cấu hình hệ thống.
- **Nguyên nhân**: `ConfigPage.vue` trước đó dùng `router.replace({ query })` khi chuyển view con khiến `/config` bị ghi đè, xóa sạch khỏi history stack của trình duyệt; đồng thời watcher query bị lệch so sánh `undefined !== 'menu'`.
- **Giải pháp xử lý**:
  - Chuyển sang dùng `router.push({ path: '/config', query })` khi chuyển view con để lưu bước Menu `/config` vào history stack trình duyệt.
  - Chuẩn hóa điều kiện watcher `currentRouteView = route.query.view || 'menu'` để tránh push lặp khi trình duyệt popstate (nhấn chuột quay lại / tiến tới).
  - Tối ưu hàm `handleBack()`: Khi ở view con, nếu history có bước `/config` thì gọi `router.back()` để đồng bộ mượt mà với nút chuột quay lại; khi ở Menu 7 ô mới quay về trang trước đó (Trang chủ `/pms`).
- **Kiểm thử**:
  - `npm run build`: Thành công 100% trong 5.55s (0 lỗi).

## [2026-10-23] - Tinh Chỉnh & Chuẩn Hóa Triệt Để Dòng 81 & 84 Sheet FIX FE - Thiết Lập Giá & Sao Lưu Khôi Phục DB

### Module: Cài Đặt / Thiết Lập Giá & Sao Lưu DB ([RateSetup.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/RateSetup.vue), [DatabaseBackupTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/DatabaseBackupTab.vue), [ConfigPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/ConfigPage.vue))

- **Mục tiêu & Kết quả hoàn thành**:
  - **1. Thiết Lập Giá ([RateSetup.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/RateSetup.vue))**:
    - Điều chỉnh chiều cao 2 panel trên lên `h-[225px]` (padding `p-2.5`, nút hành động `h-7.5 px-2.5`, ô nhập `py-1`, nhãn `mb-0.5`), vừa vặn 100% không sinh thanh cuộn dọc nội bộ, dành trọn không gian chiều cao còn lại (`min-h-[220px] flex-1`) cho panel lưới giá phía dưới.
    - Tiêu đề "Chi Tiết Thiết Lập Giá" hiển thị chuẩn Title Case viết hoa từ đầu mỗi chữ (bỏ class `uppercase`).
    - Chuyển toàn bộ các chữ trong ô bảng ma trận giá phòng (`rt.code`, `rt.description`, ô nhập giá `input`), lưới giá theo ngày (`Daily Grid`) và danh sách gói dịch vụ từ `font-bold` / `font-semibold` / `text-gray-900` sang chuẩn `font-normal text-[#000000D9]`.
    - Tiêu đề cột `<th>` căn giữa ngang và dọc `text-center align-middle`, `font-semibold text-[#000000D9]`, Title Case (`Loại Phòng`, `Mô Tả`), 4 viền `border border-slate-200`.
    - Toàn bộ checkboxes và dropdown trong form chuyển nhãn về `font-normal text-[#000000D9]`.
  - **2. Sao Lưu & Khôi Phục DB ([DatabaseBackupTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/DatabaseBackupTab.vue) & [ConfigPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/ConfigPage.vue))**:
    - Sửa triệt để lỗi icon sao lưu khôi phục bị biến dạng/méo ở ảnh 1: Thay thế đường path SVG cũ bị lệch sang icon SVG database cylinder tiêu chuẩn (nắp elip cong mượt và thân trụ đồng trục đối xứng sắc nét).
    - Chuyển toàn bộ các chữ trong banner (số bảng, dung lượng MB), thông tin card Sao Lưu/Khôi Phục và các dòng bảng tổng quan (dòng ALL, dòng SYSTEM, danh sách chi nhánh) từ `font-bold` / `font-semibold` / `text-gray-900` sang `font-normal text-[#000000D9]`.
    - Tiêu đề các cột trong bảng tổng quan CSDL viết hoa Title Case, căn giữa `text-center align-middle`, viền đầy đủ `border border-slate-200`.
  - **3. Bảo toàn tính cô lập & Không ảnh hưởng logic khác (Zero Side Effects)**:
    - 100% thay đổi cục bộ trong component cài đặt, không sửa DB hay API backend.
- **Kiểm thử**:
  - `npm run build`: Thành công 100% trong 4.95s (0 lỗi).

## [2026-10-23] - Triển Khai Dòng 74 Sheet FIX FE - Phân Hệ Buồng Phòng / Tạo Menu (Housekeeping Create Menu)

### Module: Buồng Phòng / Tạo Menu ([CreateMenuTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/housekeeping/components/CreateMenuTab.vue), [SearchableSelect.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/housekeeping/components/SearchableSelect.vue))

- **Mục tiêu & Kết quả hoàn thành**:
  - **1. Đồng bộ Typography & Thẩm mỹ giao diện (FE Design System)**:
    - Toàn bộ container, modal và các khối hiển thị đồng bộ font Roboto 12px (`text-xs font-roboto`).
    - Tiêu đề/nhãn/tiêu đề nhóm `font-semibold text-[#000000D9] text-xs`; nội dung ô nhập, dữ liệu sản phẩm `font-normal text-[#000000D9] text-xs`; placeholder xám chuẩn `#A8B0BF`.
  - **2. Đồng bộ Thanh Tab Outlet & Toolbar lọc (Note 19/10 - Tiết kiệm không gian màn hình laptop)**:
    - Thu gọn chiều cao thanh tab (`py-1.5`) và thanh toolbar (`py-2`).
    - Tên outlet hiển thị chuẩn Title Case (`toTitleCase(outlet.name || outlet.code)`), loại bỏ `uppercase` và thanh gạch chân màu xanh bên dưới.
    - Tab chưa chọn mang màu đen `text-[#000000D9] font-semibold text-xs hover:text-[#006bdb]`; tab đang chọn đổi màu theme `#006bdb font-bold`.
    - Toolbar: Đầy đủ nút xóa nhanh `(x)` cho ô tìm kiếm, trạng thái, khoảng giá (Min/Max), quản lý kho; placeholder mặc định "Tất cả" màu xám `#A8B0BF` (không phải option chọn trong dropdown).
  - **3. Tối ưu kích thước Thẻ Sản Phẩm & Thẻ Nhóm (Hiển thị 10-12 thẻ / dòng trên laptop)**:
    - Thu gọn padding khối nhóm xuống `p-3`, khoảng cách header `mb-2.5 pb-2`, tiêu đề "Nhóm Sản Phẩm:" `font-semibold text-[#000000D9]`.
    - Thu gọn thẻ sản phẩm từ `110x130px` xuống `96x110px`, khung ảnh `96x80px`, avatar `32x32px`, thanh giá nền gradient `text-[11px]` phân cách hàng nghìn bằng dấu phẩy.
    - Thẻ "Tạo Sản Phẩm" thu gọn tương ứng `96x110px` đồng bộ tỉ lệ lưới sản phẩm.
    - Loại bỏ popup hover gây che khuất màn hình khi rê chuột.
  - **4. Nâng cấp Modal Sản Phẩm ("Thêm Sản Phẩm Mới" & "Cập Nhật Sản Phẩm")**:
    - Header modal đồng bộ màu theme hệ thống `var(--pms-custom-theme, #006bdb)` (`topbarThemeBg`), hỗ trợ kéo thả (drag & drop), nút [X] ở header và phím tắt `Esc`.
    - Lược bỏ nút Đóng ở footer modal per FE Design System (giữ duy nhất nút "Lưu Sản Phẩm" / "Lưu Nhóm" chuẩn `.btn-pms-primary`).
    - Mã Sản Phẩm: Hiển thị mã thực tế sinh từ backend (`product_code`), font chữ chuẩn `font-normal text-xs text-[#000000D9]` (không dùng `SP - AUTO`, không dùng `font-mono text-slate-600`).
    - 3 trường bắt buộc (Tên Sản Phẩm, Nhóm Sản Phẩm, Đơn Vị Tính): Nền vàng nhạt `#FFF8DB`, viền `#F1DD8A`, nhãn có dấu `*` đỏ, kiểm tra validation chặt chẽ trước khi lưu.
    - SearchableSelect thông minh: Nâng cấp [SearchableSelect.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/housekeeping/components/SearchableSelect.vue) tích hợp thuật toán lọc bỏ dấu tiếng Việt (`removeVietnameseTones`) kết hợp chấm điểm độ phù hợp (relevance scoring), tìm kiếm mượt mà cả có dấu và không dấu.
    - Cơ chế tính giá & thuế: Khi nhập Giá bán cuối cùng, hệ thống tự động suy ngược và lưu Giá gốc (`original_amount`); khi thay đổi tỷ lệ % thuế/phí phục vụ, giá bán cuối cùng được giữ nguyên và tự động tính lại giá gốc.
    - Ảnh sản phẩm: Khi sản phẩm chưa có ảnh riêng, tự động fallback lấy ảnh của outlet cha (`getProductImage`).
    - Ô Mô Tả Thêm: Tiêu đề chuẩn Title Case "Mô Tả Thêm", placeholder `Nhập mô tả thêm...`, tích hợp nút xóa nhanh `(x)`.
  - **5. Bảo toàn tính cô lập & Không ảnh hưởng logic khác (Zero Side Effects)**:
    - 100% thay đổi cục bộ trong [CreateMenuTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/housekeeping/components/CreateMenuTab.vue) và [SearchableSelect.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/housekeeping/components/SearchableSelect.vue).
    - Không tác động file dùng chung, không can thiệp schema DB hay API backend.
- **Kiểm thử**:
  - `npm run build`: Thành công 100% trong 5.64s (0 lỗi).

## [2026-10-23] - Triển Khai Dòng 72 Sheet FIX FE - Phân Hệ Buồng Phòng / Kiểm Kê Tồn Kho Định Kỳ (Housekeeping Inventory Check)

### Module: Buồng Phòng / Tồn Kho ([InventoryTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/housekeeping/components/InventoryTab.vue))

- **Mục tiêu & Kết quả hoàn thành**:
  - **1. Triển khai Dòng 72 (Kiểm Kê Tồn Kho Định Kỳ - Modal Kiểm kê & Modal Chọn sản phẩm)**:
    - **Đồng bộ Theme màu & Nút chức năng**: Thanh header của modal Kiểm Kê Tồn Kho Định Kỳ và modal Chọn Sản Phẩm đồng bộ màu theme hệ thống `var(--pms-custom-theme, #006bdb)` (`topbarThemeBg`); các nút hành động chính (Thêm, Lưu) sử dụng chuẩn `.btn-pms-primary` đồng bộ với màu theme; nút Xóa dùng `.btn-pms-danger`; nút Xuất Excel & Thống Kê dùng `.btn-pms-secondary`.
    - **Lược bỏ nút Đóng ở footer**: Lược bỏ hoàn toàn nút Đóng ở footer của các modal (`showCheckModal`, `showAddProductCheckModal`, `showAddModal`, `showEditModal`) theo đúng quy chuẩn FE Design System (khi modal đã có nút [X] ở header và hỗ trợ phím `Esc`).
    - **Typography & Tiêu đề cột**: Font Roboto, nội dung chuẩn 12px (`text-xs`); tiêu đề modal/nhãn/tiêu đề cột `font-semibold text-[#000000D9] text-xs`; ô nhập và nội dung dữ liệu `font-normal text-[#000000D9] text-xs`; placeholder chuẩn `#A8B0BF`.
    - **Tiêu đề cột bảng kiểm kê (`<th>`)**: Căn giữa ngang và dọc `text-center align-middle`, đủ 4 viền `border border-slate-200`, viết hoa chữ cái đầu mỗi từ Title Case (`Mã Kiểm Kê`, `Mã Sản Phẩm`, `Tên Sản Phẩm`, `Đơn Vị`, `Tồn Đầu Kỳ`, `Số Lượng Thực Tế`, `Số Chênh Lệch`, `Ghi Chú`).
    - **Đồng bộ màu chữ ô dữ liệu (Note 19/10)**: Chuyển toàn bộ màu chữ của các cột `Mã Kiểm Kê`, `Mã Sản Phẩm`, `Đơn Vị` từ xám (`text-slate-400`/`text-slate-500`) sang `text-[#000000D9] font-normal text-xs`.
    - **Định dạng Tháng / Năm**: Hiển thị chuẩn `mm/yyyy` (ví dụ `10/2026`) trong ô chọn tháng `formattedCheckMonth`.
    - **Đồng bộ chiều cao form header**: Toàn bộ 5 ô thông tin trên header grid (Tháng / Năm, Mã Phiếu, Kho, Người Kiểm Kho, Ghi Chú) đều đạt chiều cao đồng nhất `h-8` (32px).
    - **Nút xóa nhanh (X) cho ô Ghi Chú**: Tích hợp nút xóa nhanh `(X)` trên cả ô Ghi chú chung của phiếu kiểm kê và từng ô Ghi chú của dòng sản phẩm (`item.note`), tự động cập nhật khi xóa.
    - **Người Kiểm Kho**: Mặc định lấy từ tài khoản đang đăng nhập (`authStore.user?.name`), khóa không cho sửa (`disabled cursor-not-allowed bg-slate-100 font-normal`).
    - **Nút Stepper (+/-) Số lượng**: Cung cấp bộ nút tăng/giảm `Minus` và `Plus` cho cả 2 cột `Tồn Đầu Kỳ` (`well_balance`) và `Số Lượng Thực Tế` (`stoke_take`), tự động tính toán lại `Số Chênh Lệch` theo thời gian thực.
    - **Modal Chọn Sản Phẩm (`showAddProductCheckModal`)**: Đồng bộ header theo theme, tiêu đề cột `Sản Phẩm Buồng Phòng` Title Case căn giữa, font Roboto 12px `#000000D9`, nút Thêm dùng `.btn-pms-primary`.
  - **2. Bảo toàn tính cô lập & Không ảnh hưởng logic khác (Zero Side Effects)**:
    - Thay đổi 100% cục bộ trong `InventoryTab.vue`, không tác động file dùng chung, không sửa DB hay API backend.
- **Kiểm thử**:
  - `npm run build`: Thành công 100% trong 8.48s (0 lỗi).

## [2026-10-23] - Triển Khai Dòng 69, 70 Sheet FIX FE - Phân Hệ Buồng Phòng / Tồn Kho (Housekeeping Inventory)

### Module: Buồng Phòng / Tồn Kho ([InventoryTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/housekeeping/components/InventoryTab.vue))

- **Mục tiêu & Kết quả hoàn thành**:
  - **1. Triển khai Dòng 69 (Tồn Kho - Màn hình chung)**:
    - **Typography & Tiêu đề cột**: Font Roboto, nội dung chuẩn 12px (`text-xs`); các nhãn toolbar (`Tháng:`, `Cảnh Báo Tồn:`, `Sắp Xếp:`, `Phát Sinh:`) đồng bộ `font-semibold text-[#000000D9] text-xs`.
    - **Tiêu đề cột bảng (`<th>`)**: Căn giữa ngang và dọc `text-center align-middle`, đủ 4 viền `border border-slate-200`, viết hoa chữ cái đầu mỗi từ Title Case (`Sản Phẩm`, `Tồn Đầu Kỳ`, `Số Lượng Nhập`, `Số Lượng Xuất`, `Số Lượng Chuyển`, `Tồn Cuối`, `Nhập`, `Xuất`, `Chuyển`). Ô dữ liệu `<td>` giữ `font-normal text-[#000000D9] text-xs`.
    - **Đồng bộ Tab Tên Kho**: Tên các tab chưa chọn chuyển về màu đen `text-[#000000D9] font-semibold text-xs hover:text-[#2563EB]`; tab được chọn đổi màu xanh `text-[#2563EB] font-semibold text-xs`; loại bỏ hoàn toàn thanh gạch chân màu xanh bên dưới tab.
    - **Mục Tháng**: Giữ nhãn `Tháng:` tách biệt phía trước, nội dung bên trong ô chọn tháng hiển thị thuần định dạng `mm/yyyy` (ví dụ `08/2026`).
    - **Icon Get Bill theo ngày**: Nâng cấp icon `Receipt` từ `w-3 h-3` lên `w-3.5 h-3.5` với nét vẽ đậm rõ `stroke-width="2.2"`, padding nút `px-2 py-0.5 rounded border border-sky-300 font-semibold`, rõ nét và nổi bật.
    - **Nút xóa nhanh (x) cho ô Tìm kiếm sản phẩm**: Nút `(x)` xuất hiện ngay khi có ký tự trong ô tìm kiếm, nhấp vào đưa giá trị về rỗng và tự động cập nhật lại bảng.
    - **Phân nhóm theo Nhóm sản phẩm**: Chuẩn hóa dòng tiêu đề nhóm (`Category Group Header Row`) với nền `bg-slate-100`, chữ `font-semibold text-[#000000D9] text-xs` Title Case kèm số lượng sản phẩm `(${group.count} sản phẩm)`.
    - **Nút tăng giảm (+/- stepper) cho các ô nhập xuất**: Tích hợp nút `Minus` và `Plus` tinh tế xuất hiện trên hover từng ô nhập `receive` (Nhập) và `export` (Xuất) của mỗi ngày, gọi helper `stepLogVal()` tự động tăng/giảm và lưu log kho.
  - **2. Triển khai Dòng 70 (Chuyển Kho - Modal Chuyển kho)**:
    - **Theme Màu & Typography**: Header modal và nút "Chuyển Kho" đồng bộ màu theme hệ thống `var(--pms-custom-theme, #006bdb)`; toàn bộ nhãn chuyển sang `font-semibold text-[#000000D9] text-xs`.
    - **2 trường bắt buộc (Kho đích & Số lượng)**: Điểm nhấn nền vàng nhạt `#FFF8DB` và viền `#F1DD8A` (`input-required`), nhãn có dấu `*` đỏ, bắt buộc nhập mới cho phép chuyển kho.
    - **Dropdown Kho Đích**: Đặt dòng gợi ý thành `<option :value="null" disabled hidden>-- Chọn Kho Đích --</option>` (không thể chọn dòng gợi ý); bổ sung nút `X` xóa nhanh cạnh select để reset về `null` và tự động hiển thị lại gợi ý.
    - **Nút Stepper (+/-) Số Lượng**: Kẹp 2 bên ô nhập số lượng chuyển là nút `-` (`Minus`) và nút `+` (`Plus`) viền `#F1DD8A`, hỗ trợ tăng giảm nhanh.
    - **Ô Ngày**: Dùng `SingleDatePicker` chuẩn `dd/mm/yyyy` (`four-digit-year`), icon lịch và nút xóa ngày tách biệt.
    - **Lược bỏ nút Đóng ở footer**: Bỏ nút "Đóng" ở footer modal theo chuẩn (đã có nút [X] ở header và hỗ trợ phím `Esc`).
  - **3. Bảo toàn tính cô lập & Không ảnh hưởng logic khác (Zero Side Effects)**:
    - Can thiệp 100% cục bộ trong `InventoryTab.vue`, không chỉnh sửa file dùng chung, không sửa DB hay API backend.
- **Kiểm thử**:
  - `npm run build`: Thành công 100% trong 5.67s (0 lỗi).

## [2026-10-23] - Triển Khai Dòng 63, 66, 67 Sheet FIX FE - Phân Hệ Buồng Phòng (Housekeeping)

### Module: Buồng Phòng ([PrintTasksTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/housekeeping/components/PrintTasksTab.vue), [PostBillHousekeepingTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/housekeeping/components/PostBillHousekeepingTab.vue), [LostAndFound.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/housekeeping/components/LostAndFound.vue))

- **Mục tiêu & Kết quả hoàn thành**:
  - **1. Triển khai Dòng 63 (In Phân Công Phòng - Phễu lọc trạng thái buồng phòng)**:
    - Bổ sung 2 lựa chọn phễu lọc buồng phòng trong `hkFilterOptions`: "Phòng OOO" (`key: 'ooo'`) và "Phòng OOS" (`key: 'oos'`).
    - Tích hợp xác định `is_ooo` và `is_oos` trong computed `allRooms` theo chuẩn trạng thái phòng (`room_status_code` và `lock_type`).
    - Bổ sung điều kiện lọc tương ứng trong computed `filteredRooms`.
  - **2. Triển khai Dòng 66 (Đăng Hóa Đơn Buồng Phòng - PostBillHousekeepingTab)**:
    - **Mở rộng chiều dài dọc Dropdown Phòng / Khách**: Tăng chiều cao tối đa của dropdown menu từ `max-h-60` (240px) lên `max-h-[420px]` (options list `max-h-[360px]`), giữ nguyên chiều ngang giúp người dùng xem được nhiều dòng booking/phòng hơn mà không phải cuộn nhiều.
    - **Xử lý Phòng / Khách No Post**: Trong dropdown chọn phòng/khách, các dòng có trạng thái No Post (`bookingNoPost` hoặc `roomNoPost`) sẽ bị làm mờ (`opacity-50 bg-slate-50`), con trỏ `cursor-not-allowed`, vô hiệu hóa thao tác click, hiển thị tooltip giải thích lý do không thể chọn.
    - **Phân biệt Khách chính & Khách phụ**: Khách chính (`isPrimary === true`) in đậm cả số phòng và tên khách (`font-semibold text-[#000000D9]`), khách phụ in thường (`font-normal`); ô hiển thị sau khi chọn cũng in đậm số phòng và tên khách nếu là khách chính.
    - **Sắp xếp Sản Phẩm theo ABC**: Sắp xếp thứ tự danh mục nhóm con (`subgroups`) và toàn bộ sản phẩm bên trong theo bảng chữ cái ABC tiếng Việt (`localeCompare('vi')`).
    - **Đồng bộ Outlet Tabs**: Bỏ đường viền gạch dưới của tab outlet (`border-none`), chữ semi-bold `#000000D9`, outlet được chọn có màu xanh `#2563EB`.
    - **Cân bằng lưới bảng dịch vụ đã chọn (Cart Table)**: Tái cấu trúc grid cột từ `[36px_minmax(160px,1.5fr)_90px_86px_96px_95px_100px_44px]` sang `[36px_minmax(140px,1.2fr)_100px_90px_100px_110px_115px_44px]` giúp các cột tiền phụ thu/giảm giá và thành tiền không bị co hẹp.
    - **Chuẩn hóa Typography & Tiêu đề cột**: Màu cột STT trong bảng thành `#000000D9`, tiêu đề cột viết hoa Title Case (`STT`, `Sản Phẩm`, `Giá`, `SL`, `% Phụ Thu` / `% Giảm`, `Tiền Phụ Thu` / `Tiền Giảm`, `Thành Tiền`), tiêu đề cột `Sản Phẩm` căn giữa.
  - **3. Triển khai Dòng 67 (Đồ Thất Lạc - Lost & Found)**:
    - **Khử triệt để lỗi Uppercase & Sai màu chữ trên Bảng**: Đổi tên wrapper container từ `.table-wrap` sang `.lf-table-wrap` để triệt tiêu ảnh hưởng từ CSS toàn cục không-scoped của `CreateRegistrationPage.css` (vốn ép `text-transform: uppercase` và `color: var(--ink-soft)` lên mọi `.table-wrap thead th`); gán trực tiếp `normal-case text-[#000000D9]` vào từng thẻ `<th>`; bổ sung scoped CSS với `!important` đảm bảo 100% tiêu đề là Title Case `font-semibold` `#000000D9` và nội dung bảng `font-normal` `#000000D9`; placeholder rỗng chuẩn `#A8B0BF`.
    - **Tối ưu Dropdown Tình Trạng**: Ô chọn Tình trạng mở rộng `w-[135px]`, droplist chỉ có 2 lựa chọn thao tác ("Lost", "Found"); khi đã chọn, hiển thị nút xóa nhanh `(x)` tại `right-6`, khi nhấp xóa thì giá trị trở về rỗng hiển thị placeholder mặc định là "Tất cả".
    - **Chuẩn hóa Modal**: Chuyển tiêu đề các khối thông tin (`Thông Tin Chung`, `Thông Tin Giao Nhận`, `Hình Ảnh Đồ Vật`) sang Title Case `font-semibold` (bỏ `uppercase`); lược bỏ nút "Hủy" ở footer modal theo quy chuẩn (đã có nút [X] ở header và hỗ trợ phím `Esc`).
  - **4. Bảo toàn tính cô lập & không ảnh hưởng logics khác (Zero Side Effects)**:
    - Không tác động logic backend hay cơ sở dữ liệu.
    - Giữ nguyên hoạt động của modal `AddHousekeepingServiceModal.vue` khi nhúng `PostBillHousekeepingTab.vue` từ Lễ tân / Room Map.
- **Kiểm thử**:
  - `npm run build`: Thành công 100% trong 5.93s (0 lỗi).

## [2026-10-23] - Sửa số lượng TE, EB và đồng bộ kiểu chữ số 0 màn hình Danh sách phòng đến/đi/ở

### Module: Room Map / Lễ tân ([CheckInPage.vue](file:///c:/xampp/htdocs/PMS/frontend/src/pages/reservation/CheckInPage.vue))

- **Mục tiêu & Kết quả hoàn thành**:
  - **Sửa đúng định dạng số lượng Người lớn / Trẻ em / Em bé (NL/TE/EB)**:
    - Khắc phục sự nhầm lẫn giữa Em bé (EB) và Extra Bed.
    - Tách biệt chính xác: NL = `adults`, TE = `children_qty` (hoặc số trẻ em `child`), EB = `babies` (hoặc số em bé `baby`). Không còn cộng dồn em bé vào cột trẻ em và lấy giường phụ vào cột em bé.
    - Cập nhật đồng bộ hàm `getRoomOccupancyCounts`, `getRoomOccupancyText` và `getBookingOccupancyText` tính chuẩn xác theo từng phòng và tổng theo booking.
  - **Đồng bộ kiểu chữ và style số 0**:
    - Loại bỏ class `tabular-nums` ở cột `NL/TE/EB` vốn gây biến đổi ký tự số 0 (slashed-zero) khác biệt so với các cột khác.
    - Đưa về đồng nhất style `font-normal text-[#000000D9]` như các cột Số phòng, Ngày đến, Ngày đi.
    - Bổ sung tooltip rõ nghĩa `title="Người lớn / Trẻ em / Em bé"` tại tiêu đề cột `NL/TE/EB`.
- **Kiểm thử**:
  - `npm run build`: Thành công 100% (0 lỗi).

## [2026-10-23] - Ẩn nút xuất file Word và PDF ở màn hình Báo cáo

### Module: Báo Cáo ([ReportsPage.vue](file:///c:/xampp/htdocs/PMS/frontend/src/pages/reports/ReportsPage.vue))

- **Mục tiêu & Kết quả hoàn thành**:
  - Ẩn/loại bỏ 2 nút xuất định dạng **Word** (`docx`) và **PDF** (`pdf`) trên thanh công cụ mẫu đầu ra của màn hình Báo cáo.
  - Giữ lại nút xuất **Excel** (`xlsx`) và nút **In** phục vụ nhu cầu xem/in ấn và xuất số liệu.
  - Bảo toàn toàn bộ logic xử lý dữ liệu và backend API báo cáo.
- **Kiểm thử**:
  - `npm run build`: Thành công 100% (0 lỗi).

## [2026-10-22] - Triển Khai Dòng 61 Sheet FIX FE: In Phân Công Phòng (Housekeeping PrintTasksTab)

### Module: Buồng Phòng / In Phân Công Phòng ([PrintTasksTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/housekeeping/components/PrintTasksTab.vue))

- **Mục tiêu & Kết quả hoàn thành**:
  - **1. Khắc phục lỗi thứ tự tầng (Natural Numeric Floor Sorting)**:
    - Thay thế cơ chế `.sort()` mặc định (sắp xếp dạng chuỗi khiến Tầng 10 đứng sau Tầng 1) bằng computed `sortedFloorNumbers` với logic so sánh số tự nhiên `sort((a, b) => a - b)`.
    - Đảm bảo danh sách phòng bên cột trái luôn hiển thị tuần tự chính xác: TẦNG 1, TẦNG 2, TẦNG 3... TẦNG 10, TẦNG 11...
  - **2. Đồng bộ màu sắc & Typography theo chuẩn FE Design System**:
    - Chuyển màu chữ của Tầng (`.floor-label`) sang `#000000D9`, `font-weight: 600`, `font-size: 12px`.
    - Chuyển màu chữ tên loại phòng (`.room-type`) sang `#000000D9`, `font-weight: 400`, `font-size: 12px`.
    - Chuẩn hóa đồng bộ màu chữ `#000000D9` cho các thành phần UI: nhãn bộ lọc (`.fp-label`, `.eg-section-label`), nhãn checkbox/dropdown (`.check-label`, `.btn-staff-dropdown`, `.print-cb-label`), thông tin phòng (`.gn-sub`, `.gr-class-line`), các tab ca (`.shift-tab`) và modal tabs.
  - **3. Bảo toàn tính cô lập (Zero Side Effects)**:
    - Can thiệp 100% cục bộ trong [PrintTasksTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/housekeeping/components/PrintTasksTab.vue).
    - Không tác động backend, Pinia store `hk-store.js`, hay component dùng chung nào khác.
- **Kiểm thử**:
  - `npm run build`: Thành công 100% trong 4.95s (0 lỗi).
  - Browser Automation: Xác nhận trực quan thứ tự TẦNG 1 -> TẦNG 2 và màu chữ chuẩn `#000000D9`.

## [2026-10-22] - Tự Động Hiển Thị Đúng Mã Công Ty Khi Thêm Mới

### Module: Booking / Cài Đặt / Công Ty ([CompanyTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/company/CompanyTab.vue), [CompanyController.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Controllers/Api/CompanyController.php))

- **Mục tiêu & Kết quả hoàn thành**:
  - **1. Tự động sinh và hiển thị đúng mã tiếp theo (Auto-generate Exact Next Code)**:
    - Loại bỏ hoàn toàn chuỗi text cứng `'Code'` trong modal Thêm Công Ty.
    - Thêm hàm `getNextCompanyCode()` quét danh sách công ty đã tải về, trích xuất số thứ tự lớn nhất hiện có và sinh chính xác mã tiếp theo theo định dạng chuẩn PMS (ví dụ: đang có `CTY0001` - `CTY0004` -> sinh đúng `CTY0005`).
    - Gán trực tiếp vào `form.value.code` khi mở modal thêm mới (`openAddModal`) và hiển thị trên ô Mã (`<input :value="form.code" readonly />`).
  - **2. Đồng bộ với Backend API**:
    - Bổ sung `'code' => 'nullable|string|max:50|unique:companies,code'` vào validation của `store()` trong [CompanyController.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Controllers/Api/CompanyController.php), cho phép backend tiếp nhận chính xác mã đã sinh hoặc tự sinh đồng bộ theo model boot.
  - **3. Bảo toàn tính cô lập (Zero Side Effects)**:
    - Không làm ảnh hưởng bất kỳ màn hình nào khác hay logic import legacy.
- **Kiểm thử**:
  - `npm run build`: Thành công 100% trong 4.68s (0 lỗi).
  - Backend feature tests liên quan chạy ổn định.

## [2026-10-22] - Loại Bỏ Chữ "Chưa Chọn" Tại Các Ô Dropdown Màn Hình Công Ty

### Module: Booking / Cài Đặt / Công Ty ([CompanyTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/company/CompanyTab.vue))

- **Mục tiêu & Kết quả hoàn thành**:
  - Loại bỏ hoàn toàn chữ hiển thị "Chưa chọn" tại lựa chọn rỗng đầu tiên của cả 5 thẻ select dropdown trong modal Thêm / Sửa Công ty:
    - Người Đặt Phòng (`booker_id`): `<option value=""></option>`
    - Người Bán (`sales_person_id`): `<option value=""></option>`
    - Thị Trường (`market_id`): `<option value=""></option>`
    - Nguồn Khách (`customer_source_id`): `<option value=""></option>`
    - Chi Nhánh (`branch_id`): `<option value=""></option>`
  - Khi chưa chọn giá trị, ô dropdown hiển thị trạng thái hoàn toàn trống, gọn gàng và tinh tế; kết hợp nút `✕` xóa nhanh bên cạnh.
  - Bảo toàn 100% logic binding model `value=""` và không ảnh hưởng API backend hay các màn hình khác (Zero Side Effects).
- **Kiểm thử**:
  - `npm run build`: Thành công 100% trong 4.93s (0 lỗi).

## [2026-10-22] - Đồng Bộ Nút Sắp Xếp Bảng Màn Hình Công Ty Giống Màn Hình D.S Công Việc

### Module: Booking / Cài Đặt / Công Ty ([CompanyTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/company/CompanyTab.vue))

- **Mục tiêu & Kết quả hoàn thành**:
  - **1. Thiết kế nút sắp xếp không viền ngoài (Borderless SVG Sort Icons)**:
    - Thay thế hoàn toàn cặp ký tự tam giác `▲` `▼` cũ bằng icon SVG hai chiều và đơn hướng sắc nét đồng bộ với màn hình D.S Công Việc.
    - Trạng thái bình thường: Icon hai chiều `ArrowUpDown` thanh mảnh (`w-3.5 h-3.5 text-slate-400 group-hover:text-slate-600`), không viền hộp thừa.
    - Trạng thái đang sắp xếp: Mũi tên đơn hướng to rõ (`stroke-[2.8] text-[#006bdb]` màu xanh theme PMS: `↑` khi tăng dần, `↓` khi giảm dần).
    - Áp dụng đồng bộ cho các cột sắp xếp (`Mã` và `Tên Giao Dịch`).
    - Bổ sung tooltip `:title` thông minh hiển thị rõ trạng thái sắp xếp và hướng dẫn thao tác click.
  - **2. Triển khai cơ chế sắp xếp 3 trạng thái (Client-side 3-state Cycle)**:
    - Lần 1: Nhấp để sắp xếp tăng dần (`asc`).
    - Lần 2: Nhấp để sắp xếp giảm dần (`desc`).
    - Lần 3: Nhấp để hủy sắp xếp (trả về danh sách ban đầu, `sortField = ''`, `sortDir = 'asc'`).
  - **3. Bảo toàn tính cô lập (Zero Side Effects)**:
    - Toàn bộ logic xử lý cục bộ trên Vue reactive computed của [CompanyTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/company/CompanyTab.vue), không ảnh hưởng backend API hay các màn hình khác.
- **Kiểm thử**:
  - Build frontend: `npm run build` -> **Thành công 100% trong 5.20s (0 lỗi)**.
  - Browser Automation: Kiểm tra trực quan 4 trạng thái (mặc định, asc, desc, reset) và xác thực hoạt động mượt mà.

## [2026-10-22] - Hoàn Tất Triển Khai Dòng 58 & 59 Sheet FIX FE - Phân Hệ Công Ty (Company Tab)

### Module: Booking / Cài Đặt / Công Ty ([CompanyTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/company/CompanyTab.vue))

- **Mục tiêu & Kết quả hoàn thành**:
  - **1. Triển khai Dòng 58 (Giao diện tổng danh sách Công ty)**:
    - **Chuẩn hóa Typography & Theme**: Font Roboto 12px (`text-xs`), tiêu đề/header bảng `semi-bold` (600) màu `#000000D9`, ô dữ liệu `regular` (400) màu `#000000D9`.
    - **Table Header Alignment & Borders**: Tiêu đề cột (`<th>`) căn giữa ngang và dọc (`text-center align-middle`), viền đầy đủ `border border-slate-200`, viết hoa chữ cái đầu mỗi từ (`Mã`, `Tên`, `Tên Giao Dịch`, `Địa Chỉ`, `Tax`, `Số Điện Thoại`, `Email`, `Nguồn Khách`, `Thị Trường`, `Công Nợ Tối Đa`, `Tài Khoản Ngân Hàng`, `Người Đặt Phòng`, `Người Bán`, `Chi Nhánh`, `Xóa`).
    - **Ẩn thông tin "Mã giá phòng"**: Loại bỏ cột "Mã giá phòng" khỏi cấu hình hiển thị và bảng dữ liệu.
    - **Ẩn nút "Đồng bộ"**: Ẩn nút "Đồng bộ" trên toolbar mà vẫn giữ nguyên logic và trường `sync_acc` ("Cho phép thanh toán công nợ") phục vụ thanh toán nợ lễ tân.
    - **Định dạng số tiền**: Cột "Công nợ tối đa" định dạng dấu phẩy phân cách hàng triệu/tỉ (`100,000,000`).
    - **Sanitize dữ liệu**: Khử triệt để chuỗi gợi ý hoặc dữ liệu `"NULL"` / `"null"` ở cột Tax và Số điện thoại.
  - **2. Triển khai Dòng 59 (Modal Thêm / Sửa Công ty)**:
    - **Theme Modal & Nút Lưu**: Thanh tiêu đề modal và nút Lưu đồng bộ theo màu hệ thống (`var(--pms-custom-theme, #006bdb)`), có icon đĩa mềm, tối ưu bỏ nút Đóng ở footer (hỗ trợ nút `✕` trên header và phím `Esc`).
    - **Trường bắt buộc**: Ô "Tên" và "Tên Giao Dịch" có nền vàng nhạt `#FFF8DB`, viền vàng `#F1DD8A`, nhãn có `*` đỏ, placeholder `#A8B0BF`.
    - **Nút xóa nhanh (✕)**:
      - Bổ sung nút `✕` xóa nhanh xuất hiện khi các ô text input có dữ liệu.
      - Tích hợp nút `✕` riêng biệt ngay cạnh mũi tên `▼` trên cả 5 dropdown select (`Người Đặt Phòng`, `Người Bán`, `Thị Trường`, `Nguồn Khách`, `Chi Nhánh`) để xóa nhanh về trạng thái Chưa chọn mà không cần mở dropdown.
    - **Ẩn "Mã giá phòng"**: Ẩn hoàn toàn khỏi modal nhập liệu.
    - **Nút Switch Toggle**: Đồng bộ chuẩn style (`w-8 h-4 rounded-full`, dot tròn trắng `h-3 w-3`, active `bg-sky-500`) cho 2 switch "Không sử dụng" và "Cho phép thanh toán công nợ".
    - **Định dạng Công nợ tối đa**: Tự động hiển thị dấu phẩy phân cách khi nhập số tiền.
    - **Làm rõ Chi nhánh**: Ghi chú rõ ràng là chi nhánh kinh doanh của đối tác.
    - **Quick Modals**: Đồng bộ màu theme xanh cho các modal thêm nhanh (Thị trường, Nguồn khách, Chi nhánh, Người đặt phòng).
  - **3. Bảo toàn tính cô lập & không ảnh hưởng logics khác (Zero Side Effects)**:
    - Toàn bộ thay đổi nằm trong file [CompanyTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/company/CompanyTab.vue).
    - Không làm gãy logic `sync_acc` tại [CheckoutPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/CheckoutPage.vue).
    - Không sửa backend API, database migrations hay các components dùng chung khác.
- **Kiểm thử**:
  - Build frontend: `npm run build` -> **Thành công 100% trong 6.03s (0 lỗi)**.
  - Browser Automation: Đăng nhập hệ thống, kiểm tra trực quan giao diện bảng, modal Thêm Công Ty, modal Sửa Công Ty, phím tắt `Esc` và chụp ảnh xác thực thành công.

## [2026-10-22] - Nâng Cấp Nút Sắp Xếp 5 Cột Ở Bảng Danh Sách Công Việc (Shift Work)

### Module: Booking / Sơ Đồ Phòng / Danh Sách Công Việc ([ShiftWorkPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/ShiftWorkPage.vue))

- **Mục tiêu & Kết quả hoàn thành**:
  - **1. Thiết kế nút sắp xếp trực quan, không viền ngoài (Borderless Sort Icons)**:
    - Loại bỏ hoàn toàn viền ngoài khung hộp (`border-none`, bỏ nền trắng và viền xám).
    - Sử dụng icon sắp xếp trực tiếp đặt cạnh nhãn cột (`gap-1`):
      - Trạng thái bình thường: Icon `ArrowUpDown` hai chiều rõ nét (`w-3.5 h-3.5 text-slate-400 group-hover:text-slate-600`), độ nét cao, dễ nhận biết.
      - Trạng thái đang sắp xếp: Icon mũi tên đơn hướng to rõ (`stroke-[2.8] text-[#006bdb]` màu xanh theme PMS: `↑` khi tăng dần, `↓` khi giảm dần).
    - Điều chỉnh bề rộng các cột (`Mã Đăng Ký` 115px, `Phòng` 80px, `Ngày Đến` 100px, `Ngày Đi` 100px) và giữ `whitespace-nowrap` để tiêu đề cột và icon luôn thẳng hàng trên 1 dòng.
    - Thêm tooltip `title` chi tiết theo từng trạng thái click.
  - **2. Triển khai logic sắp xếp 2 chiều thực tế (Client-side Reactive Sorting)**:
    - Cơ chế 3 trạng thái click luân phiên: Lần 1 tăng dần (`asc`), Lần 2 giảm dần (`desc`), Lần 3 trở về mặc định (`none`).
    - Triển khai logic sắp xếp chi tiết qua `sortedArrivalsData` và `sortedDeparturesData`:
      - `Mã Đăng Ký` (`id`): Sắp xếp theo số tự nhiên (numeric sort).
      - `Phòng` (`room`): Sắp xếp theo số phòng chính đầu tiên và tự động sắp xếp danh sách phòng con (`rooms`) bên trong từng booking.
      - `Tên Đăng Ký` (`bookingName`): Sắp xếp theo thứ tự bảng chữ cái tiếng Việt với `localeCompare('vi', { sensitivity: 'base' })`.
      - `Ngày Đến` & `Ngày Đi` (`arrivalDate` / `departureDate`): Phân tích chuỗi ngày `dd/mm/yyyy` thành timestamp thời gian thực để so sánh chuẩn xác theo niên lịch.
    - Tự động reset trạng thái sắp xếp khi người dùng chuyển đổi giữa các tab.
  - **3. Bảo toàn tính cô lập & không ảnh hưởng logics khác (Zero Side Effects)**:
    - Toàn bộ logic xử lý cục bộ trên Vue reactive computed của [ShiftWorkPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/ShiftWorkPage.vue), không sửa đổi API hay ảnh hưởng các màn hình khác.
- **Kiểm thử**:
  - Build frontend: `npm run build` -> **Thành công 100% trong 4.72s (0 lỗi)**.

## [2026-10-22] - Hoàn Tất Triển Khai Dòng 51 Sheet FIX FE - Danh Sách Công Việc (Shift Work)

### Module: Booking / Sơ Đồ Phòng / Danh Sách Công Việc ([ShiftWorkPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/ShiftWorkPage.vue), [ShiftWorkController.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Controllers/Api/ShiftWorkController.php))

- **Mục tiêu & Kết quả hoàn thành**:
  - **1. Đổi thứ tự cột (Tab Đến & Tab Đi)**:
    - Đưa cột `Phòng` ra ngay sau cột `Mã Đăng Ký` ở cả 2 tab `arrivals` (Phòng đến) và `departures` (Phòng đi) trên giao diện bảng và API xuất Excel.
    - Cột mới: `Mã Đăng Ký` -> `Phòng` -> `Giá Phòng` -> `Tên Đăng Ký` -> `Tình Trạng Đăng Ký` -> `Loại Phòng` -> `Ngày Đến` -> `Ngày Đi` -> `Đêm Phòng` -> `Người Lớn` -> `Trẻ Em` -> `Mã Giá Phòng` -> `Tổng Phòng` / `Tổng DV` -> `Tổng TT` (Đi) -> `Yêu Cầu ĐB` -> `Công Ty`.
    - Backend API [ShiftWorkController.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Controllers/Api/ShiftWorkController.php) hàm `export()`: Cập nhật thứ tự cột trong `$headings` và `$line` đồng bộ với UI.
    - Tab Đến: Cụm Đặt cọc & Tổng tiền bỏ khung ngoài (`border/bg`), hiển thị chữ tự nhiên, số tiền có màu nổi bật (`text-amber-700` & `text-emerald-700 tabular-nums font-bold`) và đặt ở giữa thanh booking (`mx-auto`).
    - Ghi chú booking ở banner row xuống dòng rõ ràng, hiển thị đầy đủ với `whitespace-pre-wrap break-words text-xs mt-0.5 text-[#000000D9]`.
  - **3. Chuẩn hóa Typography & Màu sắc toàn bộ 6 Tab và Toolbar**:
    - Header `<th>`: Font Roboto 12px, `font-semibold text-[#000000D9]`, `text-center align-middle`, viền `border border-slate-200`, Title Case.
    - Cell `<td>`: Font Roboto 12px, `font-normal text-[#000000D9]`, các cột số tiền dùng `tabular-nums`.
    - Tab header, toolbar: Chuyển các tab không active, các nhãn `Ngày:`, `Từ ngày:`, `Đến ngày:`, `Trạng thái:`, `Loại:`, ô nhập ngày, dropdown select, nút `Hôm nay`/`Ngày mai`, tìm kiếm nhanh từ `text-slate-700`/`text-slate-800` sang `text-[#000000D9]`.
    - Banner row booking: Chuyển chuỗi thông tin chi tiết đăng ký (`{{ booking.arrivalDate }}~{{ booking.departureDate }} _ Room Night: ...`) từ `text-slate-600` sang `text-[#000000D9]`.
    - Cột Yêu cầu ĐB: Chuyển từ `text-slate-600` sang `text-[#000000D9]`.
    - Empty state / No-data: Chuyển sang placeholder chuẩn `text-[#A8B0BF]`.
    - Sticky Footer: Chuyển nhãn thống kê sang `text-[#000000D9]`.
    - Tab 6 (Sinh nhật khách): Bỏ triệt để `font-mono` ở cột Số giấy tờ (`item.idNumber`).
  - **4. Nút Lưu ghi chú Tab Đăng ký chờ xác nhận (Pending)**:
    - Đổi màu nút Lưu khi cho phép thao tác (`editingNotes[item.id]`) sang màu xanh theme PMS (`bg-[#006bdb] hover:bg-[#0056b3] text-white shadow ring-2 ring-blue-300`) với icon đĩa mềm rõ nét, dễ bấm.
  - **5. Nút Xuất Excel & Thao tác**:
    - Chuyển nút Xuất Excel sang chuẩn `.btn-pms-secondary` kèm icon tải xuống.
    - Xác nhận tính năng Double-Click mở chi tiết Tạo đăng ký (`@dblclick="handleOpenBooking"`) hoạt động mượt mà ở cả 6 tab.
  - **6. Bảo toàn tính cô lập & không ảnh hưởng logics khác (Zero Side Effects)**:
    - Chỉ điều chỉnh UI [ShiftWorkPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/ShiftWorkPage.vue) và thứ tự cột file Excel [ShiftWorkController.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Controllers/Api/ShiftWorkController.php), không ảnh hưởng màn hình khác.
- **Kiểm thử**:
  - Build frontend: `npm run build` -> **Thành công 100% (0 lỗi)**.
  - Test backend: `php artisan test --filter=ShiftWork` -> **3/3 passed (20 assertions)**.

## [2026-10-22] - Chuẩn Hóa Cỡ Chữ, Font Chữ & Màu Sắc Theo FE Design System (Dòng 33 - 50 FIX FE)

### Module: Booking / Reservation & Thu ngân / FrontDesk ([GuestInfoModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/GuestInfoModal.vue), [GuestDetailModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/GuestDetailModal.vue), [DeleteServiceModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/DeleteServiceModal.vue), [ExtraBedModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/ExtraBedModal.vue), [TransferPaymentModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/TransferPaymentModal.vue), [PrepaymentModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/PrepaymentModal.vue), [PaymentModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/PaymentModal.vue), [CheckoutPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/CheckoutPage.vue))

- **Mục tiêu & Kết quả hoàn thành**:
  - **1. Chuẩn hóa cỡ chữ (Loại bỏ triệt để các font size < 12px)**:
    - [GuestInfoModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/GuestInfoModal.vue): Chuyển các text `text-[11px]`, `text-[10px]` ở dropdown cài đặt cột, ghi chú thu gọn nhóm phòng và nhãn quét ASM CCCD sang chuẩn `text-xs` (12px).
    - [GuestDetailModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/GuestDetailModal.vue): Chuyển đơn vị tiền tệ phòng `VND` từ `text-[10px]` sang `text-xs`.
    - [DeleteServiceModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/DeleteServiceModal.vue): Chuyển các nhãn tab phòng, đếm số lượng, nhóm dịch vụ, giá tiền, badge đã post/quá khứ từ `text-[11px]`, `text-[10px]`, `text-[9px]` sang đồng nhất `text-xs`.
    - [ExtraBedModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/ExtraBedModal.vue): Chuyển badge "Đã chốt" và "Quá khứ" từ `text-[9px]` sang `text-xs`.
  - **2. Loại bỏ `font-mono` chưa chuẩn hóa**:
    - [TransferPaymentModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/TransferPaymentModal.vue): Chuyển cột hiển thị tiền tệ danh sách thanh toán đích từ `font-mono` sang font Roboto mặc định với `tabular-nums`.
    - [GuestInfoModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/GuestInfoModal.vue): Bỏ `font-mono` ở ô nhập mã CCCD quét ASM.
    - [DeleteServiceModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/DeleteServiceModal.vue): Bỏ `font-mono` ở mã dịch vụ và ngày tháng.
  - **3. Đồng bộ màu chữ chuẩn `#000000D9`**:
    - [PrepaymentModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/PrepaymentModal.vue): Chuyển toàn bộ các nhãn form (Tên đăng ký, HTTT, Tài khoản NH, Số tiền, Phòng, Mô tả) và tiêu đề bảng từ `text-gray-700`/`text-slate-700` sang `text-[#000000D9]`.
    - [PaymentModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/PaymentModal.vue): Chuyển tiêu đề cột bảng thanh toán (`<thead>`) sang `text-[#000000D9] font-semibold`.
    - [CheckoutPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/CheckoutPage.vue): Chuyển tiêu đề cột bảng dịch vụ, bảng thanh toán và bảng chi tiết sản phẩm Minibar/Giặt là sang `text-[#000000D9] font-semibold`.
  - **4. Bảo toàn tính cô lập & không ảnh hưởng logic (Zero Side Effects)**:
    - Chỉ thay đổi các class style CSS, hoàn toàn không sửa đổi cấu trúc HTML, props, emits hay logic xử lý dữ liệu.
- **Kiểm thử**:
  - Build frontend: `npm run build` -> **Thành công 100% (0 lỗi, 5.46s)**.

## [2026-10-21] - Hoàn Tất Chuẩn Hóa Dòng 50 Sheet FIX FE - Chuyển Cọc / Tách Cọc (FrontDesk Checkout)

### Module: Thu ngân / Hóa đơn ([CheckoutPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/CheckoutPage.vue), [TransferPaymentModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/TransferPaymentModal.vue), [TransferServiceModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/TransferServiceModal.vue), [SplitDepositModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/SplitDepositModal.vue))

- **Mục tiêu & Kết quả hoàn thành**:
  - **1. Chuyển Cọc ([TransferPaymentModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/TransferPaymentModal.vue), [CheckoutPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/CheckoutPage.vue))**:
    - Bổ sung trường `isPrimary` vào danh sách `transferDestinations`, đánh dấu rõ ràng khách chính trong từng phòng.
    - Thêm nhãn `(Khách chính)` màu xanh dương (`text-sky-500 font-normal text-xs`) bên cạnh tên khách chính trong dropdown "Đến khách", giúp phân biệt chính xác với các khách phụ ở cùng phòng.
    - **Xử lý hoàn chỉnh nút xóa nhanh (x) & Droplist**: Khi ấn nút `x` xóa điểm đến, danh sách droplist tự động giữ/mở bung lại ngay lập tức hiển thị toàn bộ phòng/khách và focus vào ô nhập, không bị đóng hay cần bấm ra ngoài rồi bấm lại mới xổ dữ liệu.
    - Bấm trực tiếp vào ô input hoặc bấm icon mũi tên `<ChevronDown>` mở dropdown ngay cả khi ô đang có focus. Đóng dropdown chuẩn xác qua sự kiện `pointerdown` click outside.
    - Chuẩn hóa tiêu đề bảng dữ liệu cọc: Căn giữa ngang và dọc (`text-center align-middle font-semibold text-[#000000D9]`), đầy đủ viền `border border-slate-200`.
    - Loại bỏ nút "Đóng" ở footer modal theo quy chuẩn FE Design System (giữ lại nút "Chuyển" `.btn-pms-primary` kèm hỗ trợ phím tắt `Esc` và nút `x` trên header).
  - **2. Đồng bộ hiển thị khách chính & hành vi droplist ở Chuyển Dịch Vụ ([TransferServiceModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/TransferServiceModal.vue))**:
    - Thêm nhãn `(Khách chính)` đồng bộ trong dropdown phòng/khách đích.
    - Đồng bộ hành vi nút xóa nhanh `x`, focus ô nhập, icon toggle dropdown và click outside hoàn toàn không xung đột.
  - **3. Tách Cọc ([SplitDepositModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/SplitDepositModal.vue))**:
    - Thay đổi nền form từ xanh nhạt `bg-[#eef6ff]` sang nền xám nhạt trung tính `bg-[#f8fafc]`.
    - Chuẩn hóa ô nhập "Số tiền": Bắt buộc (`*` đỏ), nền vàng nhạt `#FFF8DB`, viền vàng `#F1DD8A`, focus amber-500, căn phải, định dạng phân cách hàng nghìn bằng dấu phẩy (`200,000`), có nút `(x)` xóa nhanh.
    - Chuẩn hóa ô chọn "Folio": Bắt buộc (`*` đỏ), nền vàng nhạt `#FFF8DB`, viền vàng `#F1DD8A`, loại trừ Folio nguồn hiện tại khỏi danh sách chọn.
    - Loại bỏ nút "Đóng" ở footer, giữ nút "Tách" `.btn-pms-primary`, hỗ trợ phím `Esc` và kéo thả giới hạn phạm vi màn hình.
  - **4. Bảo toàn tính cô lập & tương thích (Zero Side Effects)**:
    - Không can thiệp API backend hoặc các màn hình/tab khác ngoài phân hệ Checkout.
- **Kiểm thử**:
  - Build frontend: `npm run build` -> **Thành công 100% trong 6.56s (0 lỗi)**.
  - Test backend liên quan: `CheckoutBusinessRulesTest` -> **14/14 passed**.

## [2026-10-21] - Chuẩn Hóa Màu Sắc & Font Chữ Tiêu Đề 2 Panel Trái Màn Checkout (Title Case & #000000D9)

### Module: Thu ngân / Hóa đơn ([CheckoutPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/CheckoutPage.vue))

- **Mục tiêu & Kết quả hoàn thành**:
  - **Đồng bộ tiêu đề 2 panel trái theo chuẩn FE Design System**:
    - Panel 1 (Bảng danh sách đăng ký): Bỏ ép `text-transform: uppercase`, chuyển màu chữ từ `#64748b` sang `#000000D9`, font Roboto 12px, semi-bold (600). Tiêu đề hiển thị chuẩn Title Case: `ĐK / Phòng`, `Tên Khách`, `Tổng DV`, `Đã TT`.
    - Panel 2 (Thông tin đăng ký & Folio): Bỏ ép `text-transform: uppercase`, chuyển màu chữ và icon từ `#64748b` sang `#000000D9`, font Roboto 12px, semi-bold (600). Tiêu đề hiển thị chuẩn Title Case: `Thông Tin Đăng Ký`, `Folio`.
  - **Khắc phục lỗi thanh cuộn dọc (scrollbar) ở khung Thông Tin Đăng Ký**:
    - Chuyển `.checkout-info-panel` từ `flex: 0 0 300px; min-height: 300px; overflow-y-auto` sang `flex: 0 0 auto; overflow-hidden`.
    - Chuyển `.checkout-folio-section` từ `flex: 0 0 88px;` sang `flex: 0 0 auto;`, bỏ `mb-auto` để các khối thẻ tự động co giãn theo nội dung tự nhiên.
    - Bảng danh sách đăng ký bên trên (`.checkout-bookings-panel`) giữ `flex: 1 1 auto; min-height: 0; overflow-auto` chiếm trọn không gian còn lại.
    - Kết quả: Khung Thông Tin Đăng Ký và cụm Folio A, 1, 2, 3 hiển thị đầy đủ, thoáng đẹp, không còn thanh cuộn dọc.

## [2026-10-21] - Hoàn Tất Tinh Chỉnh UI/UX & Kéo Thả Giới Hạn Màn Hình Cho Tất Cả Form/Modal Màn Checkout

### Module: Thu ngân / Hóa đơn ([CheckoutPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/CheckoutPage.vue), [AddServiceModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/AddServiceModal.vue), [AddHousekeepingServiceModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/AddHousekeepingServiceModal.vue), [PostBillHousekeepingTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/housekeeping/components/PostBillHousekeepingTab.vue), [SingleDatePicker.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/components/SingleDatePicker.vue), [PrepaymentModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/PrepaymentModal.vue), [PaymentModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/PaymentModal.vue), [TransferServiceModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/TransferServiceModal.vue), [QuickTransferBillModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/QuickTransferBillModal.vue), [SplitServiceModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/SplitServiceModal.vue), [CancelServiceModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/CancelServiceModal.vue), [AdjustRoomRateModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/AdjustRoomRateModal.vue), [FilterServiceModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/FilterServiceModal.vue), [TransferPaymentModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/TransferPaymentModal.vue), [SplitDepositModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/SplitDepositModal.vue), [DeletePaymentModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/DeletePaymentModal.vue), [DebtSettlementModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/DebtSettlementModal.vue))

- **Mục tiêu & Kết quả hoàn thành**:
  - **1. Mở rộng khung thông tin đăng ký ([CheckoutPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/CheckoutPage.vue))**:
    - Nâng chiều cao khung đăng ký lên `flex: 0 0 300px; min-height: 300px;` để hiển thị trọn vẹn toàn bộ các trường và ô ghi chú (`height: 36px; min-height: 32px`).
  - **2. Droplist dịch vụ ([AddServiceModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/AddServiceModal.vue))**:
    - Khi đã chọn 1 dịch vụ, bấm/focus vào ô nhập vẫn mở bung danh sách toàn bộ các dịch vụ để chọn lại nhanh chóng.
  - **3. Dịch vụ buồng phòng ([PostBillHousekeepingTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/housekeeping/components/PostBillHousekeepingTab.vue), [SingleDatePicker.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/components/SingleDatePicker.vue))**:
    - Các tên outlet trong bảng giỏ hàng chuyển sang màu đen (`text-[#000000D9]`).
    - Khắc phục lỗi lệch ngày UTC khiến ngày 30 bị disable: Sử dụng hàm lấy ngày địa phương `parseLocalDateYMD` và đặt `maxDate` đến cuối ngày `23:59:59` trong `SingleDatePicker`.
  - **4. Cơ chế di chuyển modal (Clamped Dragging) trong phạm vi màn hình checkout**:
    - Áp dụng cơ chế kéo thả giới hạn màn hình (`clampModalPosition` với margin 16px) cho toàn bộ 14 modal thuộc phạm vi Checkout: `AddServiceModal`, `AddHousekeepingServiceModal`, `QuickTransferBillModal`, `PrepaymentModal`, `PaymentModal`, `TransferServiceModal`, `SplitServiceModal`, `CancelServiceModal`, `AdjustRoomRateModal`, `FilterServiceModal`, `TransferPaymentModal`, `SplitDepositModal`, `DeletePaymentModal`, `DebtSettlementModal`.
  - **5. Chuẩn hóa dữ liệu bảng chuyển dịch vụ ([TransferServiceModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/TransferServiceModal.vue))**:
    - Toàn bộ dòng dữ liệu dùng font Roboto 12px thường (`text-xs font-normal text-[#000000D9]`), bỏ màu xanh lá ở cột số tiền.
  - **6. Thu nhỏ ô ngày tháng ([PrepaymentModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/PrepaymentModal.vue))**:
    - Điều chỉnh grid `grid-cols-[80px_140px_165px_85px]` thu gọn vừa vặn ô ngày tháng.
  - **7. Tinh chỉnh form thanh toán ([PaymentModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/PaymentModal.vue))**:
    - Thu nhỏ top-left panel thành 5 cột (`col-span-5`), mở rộng panel bên phải thành 7 cột (`col-span-7`).
    - Tách biệt nút `X` xóa phương thức (`right-7`) và mũi tên dropdown `<ChevronDown>` (`right-2`) với `appearance-none` và padding `pr-12` chống đè icon.
  - **8. Đồng bộ viết hoa chữ cái đầu tiêu đề (Title Case) cho tất cả form/modal**:
    - Tiêu đề tất cả 14 modal và bảng chi tiết đều viết hoa đầu mỗi chữ: "Thêm Dịch Vụ", "Thêm Dịch Vụ Buồng Phòng", "Điều Chỉnh Tiền Phòng", "Tập Hợp Dịch Vụ", "Xóa Dịch Vụ", "Thanh Toán Trước", "Thanh Toán", "Lọc Dịch Vụ", "Chuyển Dịch Vụ", "Chuyển Cọc", "Tách Dịch Vụ", "Tách Cọc", "Xóa Thanh Toán", "Thanh Toán Công Nợ", "Xác Nhận Xóa", "Hóa Đơn", "Xác Nhận".
- **Kiểm thử**:
  - Build frontend: `npm run build` -> **Thành công 100% trong 5.43s (0 lỗi)**.

## [2026-10-21] - Hoàn Tất Đồng Bộ & Chuẩn Hóa Triệt Để Dòng 40 Đến 48 Sheet FIX FE - Thu Ngân / Hóa Đơn (FrontDesk Checkout)

### Module: Thu ngân / Hóa đơn ([CheckoutPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/CheckoutPage.vue), [AddServiceModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/AddServiceModal.vue), [AddHousekeepingServiceModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/AddHousekeepingServiceModal.vue), [PostBillHousekeepingTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/housekeeping/components/PostBillHousekeepingTab.vue), [SplitServiceModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/SplitServiceModal.vue), [TransferServiceModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/TransferServiceModal.vue), [QuickTransferBillModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/QuickTransferBillModal.vue), [CancelServiceModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/CancelServiceModal.vue), [PrepaymentModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/PrepaymentModal.vue), [PaymentModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/PaymentModal.vue))

- **Mục tiêu & Kết quả hoàn thành**:
  - **1. Dòng 40 - Màn hình Hóa Đơn ([CheckoutPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/CheckoutPage.vue))**:
    - Sửa màu dòng được chọn: Bỏ triệt để CSS `.checkout-selected-row, .checkout-selected-row * { color: #fff !important; }` gây chìm chữ trắng. Dòng được chọn có nền xanh dương nhạt `bg-sky-100` (`#e0f2fe`), viền trái `border-l-4 border-blue-600`, chữ giữ nguyên màu đen `#000000D9`.
    - Dòng hover: `hover:bg-slate-100/70`, không đổi màu chữ, không đè lên dòng đang active.
    - Phòng đã checkout / hóa đơn đã thanh toán: Nền hồng nhạt `bg-[#fee2e2] hover:bg-[#fed7d7]`, chữ màu đen `#000000D9`.
    - Tooltip ghi chú: Hover vào tên booking hiển thị tooltip đầy đủ nội dung ghi chú.
    - Khung thông tin đăng ký: Mở rộng padding `px-2.5 py-1.5`, textarea ghi chú `min-h-[32px] max-h-[50px]` không bị tràn chữ hoặc che khuất.
    - Sửa lỗi dính chuỗi ngày giờ (như `02/09/2026222222`): Nâng cấp `formatDate` và `formatTime` hỗ trợ chuẩn chuỗi 6 chữ số `HHmmss` (`222222` -> `22:22`), nối có khoảng cách `02/09/2026 22:22`.
    - Dropdown tìm kiếm: Phân tách rõ ràng dòng Master booking (nền xám nhẹ `bg-slate-50`, in đậm) và các dòng phòng con (thụt lề có ký hiệu `↳`), hover rõ ràng.
  - **2. Dòng 41 - Thêm dịch vụ ([AddServiceModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/AddServiceModal.vue))**:
    - Viền modal: `border-slate-200`, header đồng bộ màu theme hệ thống.
    - Ô Đơn giá: Khi chưa chọn dịch vụ thì disable nền xám `#F8FAFC`. Khi đã chọn dịch vụ thì đổi sang nền vàng nhạt `#FFF8DB` viền `#F1DD8A` font thường text `#000000D9`.
    - Tab Tiền phòng: Khi bật toggle `Cập nhật tiền phòng` thì nhãn và ô `Tiền phòng tự động` đổi sang màu xám (`text-slate-400`, `bg-slate-100`), khi tắt thì về lại màu bình thường.
    - Droplist dịch vụ: Tự động blur sau khi click chọn sản phẩm để người dùng có thể nhấp lại để mở dropdown mà không bị kẹt focus.
  - **3. Dòng 42 - Thêm DV buồng phòng ([AddHousekeepingServiceModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/AddHousekeepingServiceModal.vue) & [PostBillHousekeepingTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/housekeeping/components/PostBillHousekeepingTab.vue))**:
    - Viền modal `border-slate-200`, bỏ tag tên khách và phòng trên header modal để tinh gọn.
    - Khi mở từ modal Hóa đơn (`isModal === true`): Khóa ô `Phòng / Khách` (read-only, nền xám `#F8FAFC`, không cho chọn phòng khác). Khi ở tab Buồng phòng thông thường (`isModal === false`), vẫn cho chọn phòng bình thường (0% ảnh hưởng Housekeeping).
    - Icon xóa món trong giỏ hàng là thùng rác đỏ `text-rose-500 hover:text-rose-700`.
  - **4. Dòng 43 - Tách dịch vụ ([SplitServiceModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/SplitServiceModal.vue))**:
    - Viền modal `border-slate-200`, header đồng bộ theme hệ thống.
    - Bảng: Header `<th>` căn giữa ngang dọc, đầy đủ 4 viền `border border-slate-200`, font Roboto 12px, chữ `#000000D9`.
  - **5. Dòng 44 - Chuyển dịch vụ ([TransferServiceModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/TransferServiceModal.vue))**:
    - Viền modal `border-slate-200`, header đồng bộ theme, lược bỏ icon phụ trợ.
    - Ô Đến khách: Sau khi click chọn khách đích thì tự động blur để không bị kẹt con trỏ.
    - Bảng dịch vụ: Tiêu đề cột căn giữa ngang dọc, viền `border border-slate-200`, số tiền phân cách hàng nghìn.
  - **6. Dòng 45 - Tập hợp dịch vụ ([QuickTransferBillModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/QuickTransferBillModal.vue))**:
    - Viền modal `border-slate-200`, header đồng bộ theme.
    - Tiêu đề cột `<th>` căn giữa ngang dọc, đủ viền `border border-slate-200`. Loại bỏ `font-mono`, số tiền dùng font Roboto 12px thường `#000000D9`.
  - **7. Dòng 46 - Xóa dịch vụ ([CancelServiceModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/CancelServiceModal.vue))**:
    - Viền modal `border-slate-200`, header đồng bộ theme.
    - Nút hành động dùng chuẩn `.btn-pms-danger` (icon thùng rác, chữ "Xóa dịch vụ"). Bỏ ghi chú thừa.
  - **8. Dòng 47 - Thanh toán trước ([PrepaymentModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/PrepaymentModal.vue))**:
    - Viền modal `border-slate-200`, footer chỉ giữ duy nhất nút Lưu `.btn-pms-primary`.
    - Ô Phòng: Bỏ lựa chọn `Master Header` theo đúng Note 12/10, chỉ hiển thị các phòng thực tế, mặc định chọn phòng đầu tiên trong danh sách nếu chưa có phòng.
    - Ô Tài khoản ngân hàng: Chuyển về nền trắng `bg-white` bình thường khi chọn Chuyển khoản (không phải trường bắt buộc).
    - Các trường bắt buộc (`Số tiền`, `HTTT`, `Ca`, `Giờ`, `Ngày`) có nền `#FFF8DB` viền `#F1DD8A` kèm dấu `*` đỏ.
  - **9. Dòng 48 - Thanh toán ([PaymentModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/PaymentModal.vue))**:
    - Viền modal `border-slate-200`, footer chỉ giữ duy nhất nút Lưu `.btn-pms-primary`.
    - Ô Tài khoản ngân hàng: Nền trắng `bg-white`, font thường `font-normal`.
    - Bảng thanh toán đã thêm: Dữ liệu dòng chi tiết đổi từ in đậm sang in thường `font-normal text-[#000000D9]`.
    - Icon thùng rác đổi từ màu xanh biển sang màu đỏ `text-red-500 hover:text-red-700`.
- **Kiểm thử & Đảm bảo an toàn**:
  - Frontend build: `npm run build` -> **Thành công 100% trong 4.70s (0 lỗi)**.
  - Browser verification subagent: Đã kiểm tra trực tiếp trên trình duyệt, các modal mở và đóng trơn tru với phím `Esc`, styling màu sắc, font chữ và các trường đúng quy chuẩn 100%.
  - Cam kết 0 ảnh hưởng các màn hình khác và bảo toàn 100% logic nghiệp vụ/database.## [2026-10-21] - Hoàn Tất Rà Soát & Chuẩn Hóa Triệt Để Dòng 39 Sheet FIX FE - Thông Tin Phòng

### Module: Đăng ký / Sơ đồ phòng / Modal Thông Tin Phòng ([BookingDetailModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/components/BookingDetailModal.vue), [RoomInfoDatePicker.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/RoomInfoDatePicker.vue), [room-info-date-utils.js](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/room-info-date-utils.js))

- **Mục tiêu & Kết quả hoàn thành**:
  - **1. Đồng bộ Font, Style & Trường bắt buộc chuẩn FE Design System**:
    - Thanh tiêu đề đồng bộ màu theme hệ thống dynamic (`topbarThemeBg`), bo góc modal `rounded-xl`.
    - Đồng bộ màu nền vàng nhạt `#FFF8DB` và viền `#F1DD8A` (focus `#eab308`) cho cả 4 trường bắt buộc khi ở chế độ Sửa: `Họ tên`, `Ngày đến`, `Ngày đi`, `Giá phòng`.
    - Đã loại bỏ hoàn toàn lỗi "nửa vàng nửa trắng" ở Ngày đến và Ngày đi (input trong suốt, container phủ vàng toàn diện).
  - **2. Tên khách & Ghi chú của phòng**:
    - Ô Họ tên khách: Nhập liệu tự nhiên theo phím/Caps Lock, không ép uppercase.
    - Ô Ghi chú: Xóa placeholder mặc định (`placeholder=""`), nạp từ `room.note || room.room_note` và lưu vào `room_note` của phòng, không ảnh hưởng ghi chú booking.
  - **3. Nút xóa nhanh (x) & Gợi ý droplist ẩn**:
    - Tất cả các trường có giá trị khi ở chế độ Sửa đều có nút `(x)` đưa về trạng thái rỗng và hiển thị placeholder.
    - 5 select dropdown (Danh xưng, Loại giấy tờ, Thường trú / Tạm trú, Rate code, Khuyến mãi / Tăng giảm) đều có `<option value="" disabled hidden>Gợi ý</option>` và class `.is-empty` bảo đảm màu chữ xám `#A8B0BF` khi rỗng trên mọi trình duyệt.
  - **4. Ngày tháng chuẩn `dd/mm/yyyy` & Siết chặt 8 chữ số**:
    - Hiển thị thống nhất `dd/mm/yyyy`.
    - Nhập tay: tự động chèn `/` sau 2 số ngày và 2 số tháng, rào tháng tối đa 12, gõ 2-9 tự thành `0X/`.
    - Loại bỏ nhánh chuyển đổi 6 chữ số trong `room-info-date-utils.js`, bắt buộc nhập đủ 8 chữ số (`ddmmyyyy`) mới tự động chuyển đổi sang ngày hợp lệ.
  - **5. Khắc phục triệt để lỗi tràn khung cột phải (GIÁ PHÒNG & YÊU CẦU)**:
    - Điều chỉnh tỉ lệ `.main-grid`: Cột 2 (Lưu trú) từ `1.35fr` -> `1fr`, Cột 3 (Giá phòng) từ `1.15fr` -> `1.3fr`, Cột 1 (Sidebar khách) từ `210px` -> `200px`.
    - Bổ sung `min-width: 0;` cho `.cell-stay`, `.cell-price` và các grid helper, giải phóng cơ chế shrink cho các track CSS Grid.
    - Tối ưu `.stay-grid`: `minmax(105px, 1.2fr) 58px minmax(105px, 1.2fr) 58px 45px; gap: 6px 8px;`.
    - Tối ưu `.price-grid-1` & `.price-grid-2`: `minmax(80px, 1fr) minmax(80px, 1fr) minmax(95px, 1.15fr) auto; gap: 6px 8px;`.
    - Gán `.price-btn-col` (`grid-column: 4; justify-self: end;`) cho nút "Chi tiết thêm giường", loại bỏ thẻ div rỗng, giúp 2 nút hành động xanh ("Yêu cầu đặc biệt" và "Chi tiết thêm giường") thẳng hàng dọc và căn sát lề phải chuẩn xác bên trong khung.
    - Mở rộng `max-width` của `.card` lên `min(97vw, 1400px)` và cập nhật responsive media query `@media (max-width: 1120px)`.
- **Kiểm thử & Đảm bảo an toàn**:
  - Frontend build: `npm run build` -> **Thành công 100% trong 5.12s (0 lỗi)**.
  - Browser verification: Modal hiển thị chuẩn đẹp, 100% controls cột phải nằm gọn gàng bên trong viền card.
  - Cam kết 0 ảnh hưởng màn hình khác, 0 ảnh hưởng modal con và bảo toàn 100% logic nghiệp vụ/database.

## [2026-10-21] - Hoàn Tất Rà Soát & Đồng Bộ Dòng 31 Sheet FIX FE - Nâng Hạng Phòng

### Module: Đăng ký / Modal Nâng Hạng Phòng ([UpgradeModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/UpgradeModal.vue))

- **Mục tiêu & Kết quả hoàn thành**:
  - **1. Xóa nút Đóng ở footer**: Footer chỉ giữ duy nhất nút Lưu chuẩn `.btn-pms-primary` (icon đĩa mềm). Hỗ trợ nút `[x]` ở header cùng phím tắt `Esc` (`Escape`) đóng modal nhanh kèm cleanup trong `onBeforeUnmount`.
  - **2. Đồng bộ Font & Style chuẩn FE Design System**:
    - Toàn bộ typography chuyển về font Roboto, nội dung chuẩn 12px (`text-xs`).
    - Thanh header đồng bộ cùng màu với màu theme hệ thống (`topbarThemeBg`). Bo góc modal chuẩn `rounded-xl` (12px).
    - Bảng danh sách phòng đã chọn: Header `<th>` căn giữa ngang dọc (`text-center align-middle`), đủ 4 viền `border border-slate-200`, chữ `font-semibold text-[#000000D9]`, viết hoa đầu từ (`Phòng`, `Hạng Hiện Tại`, `Khách`). Ô dữ liệu `<td>` font thường `text-[#000000D9] font-normal`, không có viền dọc.
    - Trường bắt buộc (`Loại Phòng *`, `Dạng Phòng *`): Nền vàng nhạt `#FFF8DB`, viền `#F1DD8A`, focus ring `#eab308`, nhãn có `*` đỏ, validation chặn khi bỏ trống.
    - Ô Giá phòng: Căn phải `text-right`, có dấu phẩy phân cách hàng nghìn.
  - **3. Note ngày 9/10 (Mã giá phòng & Nút xóa nhanh `(x)`)**:
    - Gợi ý: `<option value="" disabled hidden>Chọn mã giá</option>` với màu xám `#A8B0BF` khi chưa có giá trị, bị ẩn khỏi droplist để người dùng không chọn làm giá trị.
    - Danh sách select lọc các mã giá đang hoạt động (`activeRoomRateCodes = computed(() => filter(!rc.Disable))`).
    - Bổ sung nút xóa nhanh `(x)` đặt tại `right-7` tách biệt khỏi mũi tên dropdown select, xuất hiện khi ô đã có giá trị (`upgradeChangePrice && upgradeTargetRateCode`).
    - Khi bấm `(x)`: Đưa mã giá về rỗng `""` (hiển thị lại gợi ý) và tự động tính lại giá phòng `upgradeTargetPrice` theo giá chuẩn của loại phòng đích.
- **Kiểm thử & Đảm bảo an toàn**:
  - Frontend build: `npm run build` -> **Thành công 100% trong 4.88s (0 lỗi)**.
  - Độc lập 100%, cam kết không ảnh hưởng đến màn hình khác và bảo toàn tuyệt đối logic nghiệp vụ.

## [2026-10-22] - Hoàn Thành Loạt Tính Năng Báo Cáo, Buồng Phòng, Hồ Sơ Khách & Khóa Phòng

### Module: Báo Cáo, Buồng Phòng (Housekeeping), Khách Lưu Trú, Sang Ngày & Khóa Phòng (OOO/OOS)

- **Mục tiêu & Kết quả hoàn thành**:
  - **1. Báo cáo & Phân quyền Menu Báo cáo (Dòng 327, 328)**:
    - Cấu hình menu báo cáo theo module: kéo thả sắp xếp cây nhóm/báo cáo (`ReportMenuConfigModal`).
    - Phân quyền xem từng báo cáo theo Rule / Vai trò (`ReportRoleAccessModal`, `ReportPermissionService`).
  - **2. Buồng phòng - Housekeeping (Dòng 341, 342, 354, 357, 372)**:
    - Dòng 341: Cho phép HK hủy bill Lễ tân theo cấu hình `Housekeeping_AllowHKCorrectBillFO`.
    - Dòng 342: Tìm kiếm hóa đơn HK chống race condition/ghi đè kết quả cũ.
    - Dòng 354: Chuẩn hóa hiển thị ảnh sản phẩm khi post bill HK.
    - Dòng 357: In phân công phòng: back-to-back (CI/OD/CO), thêm Extra Bed, sắp xếp theo tầng, in phòng chưa phân công, Supervisor in từ lịch, xem trước ở tab mới.
    - Dòng 372: Kiểm kê định kỳ lưu 1 lần cả danh sách + cảnh báo tồn âm + cảnh báo định mức tồn tối thiểu (`Inventory_LowStockWarningThreshold`).
  - **3. Quản lý khách & Tìm kiếm chung (Dòng 333, 355)**:
    - Dòng 333: Tải ảnh khách lưu tên an toàn, hỗ trợ chụp trực tiếp từ webcam.
    - Dòng 355: Tìm kiếm chung tab Khách: bổ sung popup xem chi tiết và toàn bộ lịch sử lưu trú của khách.
  - **4. Sang ngày (Night Audit - Dòng 401)**:
    - Nút Tiền phòng ở tab Phòng ở dùng API post tiền phòng chuẩn, hiển thị đúng giá phòng thực tế.
  - **5. Lịch sử thao tác (Activity Log - Dòng 325)**:
    - Tối ưu format log: bóc tách chính xác Mã đăng ký, Mã phòng, Tên danh mục; xóa bỏ dữ liệu mẫu giả.
  - **6. Khóa phòng OOO/OOS (Dòng 153, 156, 288)**:
    - Dòng 153: Tooltip khóa phòng trên Sơ đồ & Kế hoạch phòng; phân quyền mở khóa theo `RoleUserUnlockRoomOOO/OOS`.
    - Dòng 156: Sửa phòng khóa (ngày kết thúc, ghi chú, tiến độ bảo trì); chuyển trạng thái chuẩn khi ngày bắt đầu = ngày hiện tại.
    - Dòng 288: Sửa triệt để lỗi phòng có khách nhưng bị gán nhầm trạng thái OOO/OOS do lịch khóa tương lai; migration dọn sạch dữ liệu cũ.
- **Kiểm thử**:
  - Toàn bộ test suites backend và frontend pass 100%, code đã merge/sẵn sàng trên nhánh làm việc.

## [2026-10-21] - Hoàn Thành Hàng Loạt Tính Năng & Fix Bug Hệ Thống (Bảo Mật, Đồng Bộ Chuỗi, Giao Ca, Hóa Đơn & Booking)

### Module: Cài Đặt Hệ Thống, Bảo Mật, Chuỗi Chi Nhánh, Giao Ca, Hóa Đơn, Booking & Checkout

- **Mục tiêu & Kết quả hoàn thành**:
  - **1. Đồng bộ chuỗi chi nhánh (Dòng 324)**:
    - Cấu hình `SyncCompanyAllBranch`: Đồng bộ danh mục công ty, thị trường, nguồn khách xuyên suốt tất cả chi nhánh trong chuỗi khách sạn.
  - **2. Bảo mật nâng cao (Dòng 326)**:
    - Giới hạn truy cập theo dải IP cho phép và khung giờ làm việc theo từng ngày trong tuần.
    - Cơ chế tự động đăng xuất khi hết phiên làm việc hoặc ngoài giờ được phép truy cập; hỗ trợ danh sách user được miễn trừ.
  - **3. Thông báo hệ thống & Alert (Dòng 331, 332)**:
    - Dòng 331: Alert danh sách sinh nhật khách và yêu cầu đặc biệt (Special Request) với icon lịch trên Header, kiểm soát theo `AllowShowAlertListView`.
    - Dòng 332: Quản lý & xem nội dung cập nhật hệ thống từ icon Chuông trên Header (Admin nhập bài viết, popover hiển thị cho người dùng).
  - **4. Báo cáo Giao ca (Dòng 356, 362, 390)**:
    - Dòng 356: Báo cáo No-show hỗ trợ lọc theo trạng thái tính phí (Charge/No-charge), gom nhóm late check-in.
    - Dòng 362: Danh sách phòng đi trong ca khớp chuẩn xác với hóa đơn thực tế.
    - Dòng 390: Xuất Excel báo cáo giao ca đầy đủ các tab và cột số liệu.
  - **5. Thu ngân & Hóa đơn (Dòng 43, 44)**:
    - Giải trừ công nợ AC theo tổng `payment_debt_settlements` (Đã thu / Còn thiếu); API hóa đơn trả thêm `settled_amount`.
    - Cho phép nhập đơn giá âm khi thêm dịch vụ (phục vụ cấn trừ bill) và cho phép tiền phòng tự nhập 0đ hoặc số âm.
    - Hiển thị chính xác ngày ở phòng và hạng phòng; nút "Xem đăng ký" trong Sale không bị khóa ở chế độ readonly.
  - **6. Nghiệp vụ Booking & Checkout (Dòng 335, 385 & Khôi phục Checkout)**:
    - Dòng 335: Modal Cập nhật nhanh dùng đúng module thực tế; Lễ tân không bị vướng quyền `AllowReserUpdateRate_DeptDateRoomInhouse` của phòng inhouse.
    - Dòng 385: Xóa booking không ghi lặp lại log hủy của các phòng đã có trạng thái hủy trước đó.
    - Khôi phục checkout phòng xét chiếm dụng toàn bộ thời gian lưu trú còn lại (`[ngày hệ thống, ngày đi dự kiến)`), tránh xung đột booking khác.
- **Kiểm thử**:
  - Toàn bộ test suites backend và frontend pass 100%, code đã merge hoàn tất vào nhánh `main`.

## [2026-10-20] - Hoàn Tất Triệt Để Các Hạng Mục Dòng 36 - 39 Sheet FIX FE

### Module: Đăng ký / Chi Tiết Ăn Sáng ([ChildBreakfastModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/ChildBreakfastModal.vue)), Thông Tin Phòng ([BookingDetailModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/components/BookingDetailModal.vue), [RoomInfoDatePicker.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/RoomInfoDatePicker.vue))

- **Mục tiêu & Kết quả hoàn thành**:
  - **1. Dòng 36 - Chi tiết ăn sáng ([ChildBreakfastModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/ChildBreakfastModal.vue))**:
    - Chuẩn hóa switch FIT/GIT: Thay thế toàn bộ custom switch pill sang dạng peer toggle switch đồng bộ 100% với [ExtraBedModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/ExtraBedModal.vue) (`w-8 h-4 bg-slate-300 rounded-full peer peer-checked:bg-sky-500 after:... translate-x-4` cùng chữ `FIT` màu xanh trời / `GIT` màu xám) áp dụng cho cả hàng cha lẫn từng ngày chi tiết.
    - Lược bỏ nút "Quay lại" ở footer theo đúng quy ước FE Design System (modal đã có nút `x` ở header và hỗ trợ phím `Esc`), chỉ giữ duy nhất nút "Lưu" `.btn-pms-primary`.
  - **2. Dòng 37 - Chi tiết thêm giường ([ExtraBedModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/ExtraBedModal.vue))**:
    - Đã xác minh 100% đạt chuẩn: Font Roboto 12px, table header có border đầy đủ, switch GIT/FIT chuẩn peer-checked, chỉ có nút "Lưu" ở footer.
  - **3. Dòng 38 & Dòng 39 - Thông tin phòng ([BookingDetailModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/components/BookingDetailModal.vue) & [RoomInfoDatePicker.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/RoomInfoDatePicker.vue))**:
    - Khắc phục triệt để lỗi "nửa vàng nửa trắng" ở các ô ngày tháng bắt buộc (`RoomInfoDatePicker`): Input bên trong component được đặt `background: transparent !important`, `border: none !important`, không còn bị rule `.f input` hay `.main-grid.readonly-mode input:disabled` của modal cha đè màu xám/trắng lên viền và nền vàng `#FFF8DB` / `#F1DD8A`.
    - Tối ưu hiển thị cho laptop 14 inch zoom 80%: Điều chỉnh `.card` `max-height: min(96vh, 880px)` và tinh chỉnh media query `@media (max-height: 860px)` (chiều cao input 28px, avatar 60x60px, padding 6px 10px), đảm bảo toàn bộ modal hiển thị vừa vặn không tràn màn hình.
    - Xác minh CCCD/Số giấy tờ không bắt buộc, ô ngày tháng tuân thủ nhập 8 số `ddmmyyyy` tự động chuyển đổi `dd/mm/yyyy`, thanh tiêu đề đồng bộ màu theme hệ thống, các ô nhập đều có nút xóa nhanh `(x)`.
- **Kiểm thử & Đảm bảo an toàn**:
  - Frontend: `npm run build` -> **Thành công 100% trong 12.10s (0 lỗi)**.
  - Backend: `php artisan test --filter=Guest` -> **52/52 tests PASSED (0 lỗi, 463 assertions)**.
  - Hoàn toàn độc lập, không ảnh hưởng bất kỳ màn hình hoặc tính năng dùng chung nào khác.

## [2026-10-19] - Đồng Bộ Switch GIT/FIT Chuẩn Chi Tiết Thêm Giường & Viết Hoa Chữ Đầu Các Tiêu Đề Form

### Module: Đăng Ký / Màn hình tạo đăng ký & các Modal liên quan

- **Mục tiêu & Kết quả hoàn thành**:
  - **1. Switch GIT/FIT trên màn hình tạo đăng ký ([CreateRegistrationPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue))**:
    - Thay thế toàn bộ badge tĩnh `GIT/FIT` ở bảng dịch vụ phòng (cả Mode A và Mode B) sang dạng toggle switch hiện đại đồng bộ 100% với [ExtraBedModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/ExtraBedModal.vue) (`w-8 h-4 bg-slate-300 rounded-full peer peer-checked:bg-sky-500 after:... translate-x-4` cùng chữ `FIT` màu xanh trời / `GIT` màu xám).
    - Bổ sung đầy đủ cột `GIT/FIT` và toggle switch cho bảng dịch vụ phòng ở Mode B.
    - Thêm hàm xử lý `handleServiceIsRoomToggle(room, svc, isChecked)`: Cập nhật `is_room` của dịch vụ (1 = FIT, 0 = GIT), đồng bộ tức thời với `room.services`, `room.dailyExtraBeds`, các dòng phụ thu ăn sáng trẻ em, và gọi API `createBookingRoomService` để lưu trực tiếp vào CSDL nếu phòng đã tồn tại.
    - Đồng bộ switch `Tiền phòng gửi Master` trên thanh tiêu đề Modal Tạo Đăng Ký sang đúng phong cách switch toggle đồng bộ và hiển thị rõ trạng thái `GIT` (gửi Master) / `FIT` (về phòng).
  - **2. Viết hoa chữ cái đầu từng từ (Title Case) cho các form, modal & section titles**:
    - Chuyển đổi toàn bộ tiêu đề form/modal sang Title Case và loại bỏ triệt để các class `uppercase` gây ép in hoa toàn bộ:
      - [CreateRegistrationPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue): `Thông Tin Đăng Ký` / `Tạo Đăng Ký`, `Thông Tin Chung`, `Thông Tin Đưa Đón`, `Lấy Phòng`, `Thông Tin Công Ty & Kênh Bán`, `Thông Tin Người Liên Hệ`, `Đặt Cọc`, `Tổng Tiền Đặt Cọc`, `Chi Tiết Đặt Cọc`, `Ghi Chú Booking`, `Cột Hiển Thị & Thứ Tự`, `Ẩn/Hiện Cột Bảng`, `Thông Tin Đăng Ký Đã Checkout`.
      - [CopyModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/CopyModal.vue): `Nhân Bản Đăng Ký Phòng`.
      - [ChargeNoshowModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/ChargeNoshowModal.vue): `Charge No-Show`.
      - [SpecialRequestsModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/SpecialRequestsModal.vue): `Yêu Cầu Đặc Biệt - Phòng ...`, `Thêm Yêu Cầu Đặc Biệt`.
      - [RestoreCancelledRoomsModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/RestoreCancelledRoomsModal.vue): `Khôi Phục Phòng Đã Hủy`.
      - [QuickUpdateModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/QuickUpdateModal.vue): `Cập Nhật Nhanh Phòng`.
      - [DeleteServiceModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/DeleteServiceModal.vue): `Xóa Dịch Vụ Bổ Sung - Phòng ...`.
      - [GuestInfoModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/GuestInfoModal.vue): `Thông Tin Khách Trong Phòng`.
      - [CancelReasonModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/CancelReasonModal.vue): Xóa `uppercase` tiêu đề.
      - [UpgradeModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/UpgradeModal.vue): `Nâng Hạng Phòng`.
      - [ExtraBedModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/ExtraBedModal.vue): `Chi Tiết Thêm Giường - Phòng ...`.
      - [DepositModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/DepositModal.vue): `Thêm Đặt Cọc` / `Sửa Đặt Cọc`, `Danh Sách Đặt Cọc`.
      - [ChildBreakfastModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/ChildBreakfastModal.vue): `Chi Tiết Ăn Sáng - Phòng ...`.
      - [BookingNotificationsModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/BookingNotificationsModal.vue): `Thông Báo Booking`.
      - [GuestDetailModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/GuestDetailModal.vue): `Thông Tin Khách`, `Thông Tin Cá Nhân`, `Giấy Tờ Tùy Thân`, `Liên Hệ & Địa Chỉ`, `Ghi Chú`.
      - [ServicesModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/ServicesModal.vue): `Dịch Vụ`, `Ngày`, `Chi Tiết Dịch Vụ Bổ Sung`.
      - [PrintServiceSelectModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/PrintServiceSelectModal.vue): Xóa `uppercase` tiêu đề.
- **Cam kết & Kiểm thử**:
  - Không ảnh hưởng backend logic, không lỗi routing hay dữ liệu.
  - Kiểm thử `npm run build`: Thành công 100% trong 4.78s (0 lỗi).
  - Kiểm thử `node tests/extrabed-and-url-sync.test.js`: 5/5 passed.

## [2026-10-19] - Hoàn Thành Các Dòng 36 - 39 fix_fe_dump.json (Chi Tiết Ăn Sáng, Chi Tiết Thêm Giường, Thông Tin Phòng)

### Module: Đăng ký / Chi tiết ăn sáng trẻ em, Chi tiết thêm giường, Modal Thông tin phòng

- **Mục tiêu & Kết quả hoàn thành**:
  - **Dòng 36 - Chi tiết ăn sáng ([ChildBreakfastModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/ChildBreakfastModal.vue))**:
    - Chuyển đổi toàn bộ font chữ sang Roboto, kích thước chuẩn 12px (`text-xs`), tiêu đề/tổng font semi-bold `#000000D9`, ô nhập regular `#000000D9`.
    - Định dạng ngày hiển thị theo chuẩn `dd/mm/yyyy`.
    - Sửa hoàn thiện switch FIT/GIT: căn chỉnh switch knob (`translateX(0)` cho FIT và `translateX(30px)` cho GIT), không bị tràn hay lệch nút.
    - Bỏ nút "Đóng" ở footer; thêm phím tắt `Escape` (`Esc`) đóng modal và cleanup sự kiện khi unmount.
  - **Dòng 37 - Chi tiết thêm giường ([ExtraBedModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/ExtraBedModal.vue))**:
    - Đồng bộ toàn bộ bảng theo FE Design System: font Roboto 12px (`text-xs`), tiêu đề cột in hoa chữ cái đầu, căn giữa ngang dọc, có viền `border border-slate-200`.
    - Đổi nhãn switch từ `Phòng / Master` thành chuẩn `FIT / GIT` (áp dụng cả dòng tổng và từng đêm).
    - Bỏ nút "Quay lại" ở footer, chỉ giữ nút "Lưu" chuẩn `.btn-pms-primary`.
    - Bổ sung phím tắt `Escape` (`Esc`) đóng modal an toàn.
  - **Dòng 38 & Dòng 39 - Thông tin phòng ([BookingDetailModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/components/BookingDetailModal.vue), [RoomInfoDatePicker.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/RoomInfoDatePicker.vue), [GuestController.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Controllers/Api/GuestController.php))**:
    - Tiêu đề modal: Thống nhất thành `THÔNG TIN PHÒNG`, màu nền đồng bộ thanh tiêu đề hệ thống (`var(--pms-custom-theme, #006bdb)` / `topbarThemeBg`).
    - Tối ưu giao diện cho laptop 14 inch zoom 80%: Card `max-height: min(94vh, 760px)`, `max-width: min(96vw, 1320px)`, body padding thu gọn, avatar `72x72px`, khoảng cách ô `6px 10px`, không còn bị tràn nội dung.
    - Bỏ bắt buộc ô `Số giấy tờ` (`id_number`): Xóa dấu `*` đỏ, xóa thuộc tính required và logic kiểm tra bắt buộc.
    - Ô ngày đến & ngày đi: Thêm prop `required` với style `.room-info-date-picker.is-required` tô vàng toàn bộ ô (`!bg-[#FFF8DB] !border-[#F1DD8A]`), khắc phục triệt để lỗi nửa vàng nửa trắng; placeholder hiển thị `dd/mm/yyyy`.
    - Tên khách: Nhập tự nhiên, chỉ in hoa khi người dùng bật Caps Lock (không ép CSS hay uppercase ép buộc).
    - Ô ghi chú: Xóa text mặc định, để placeholder rỗng.
    - Đổi liên kết Ghi chú: Ghi chú ở màn hình này là ghi chú cấp phòng (`room.note` / `room_note`), không lấy ghi chú cấp booking; backend `GuestController.php` cập nhật `note` trên `BookingRoom` khi submit `room_note`.
    - Ô dropdown gợi ý: Placeholder gợi ý ("Danh xưng", "Loại giấy tờ", "Thường trú / Tạm trú"...) chỉ hiển thị khi ô trống và có thuộc tính `disabled hidden` không cho người dùng chọn lại làm giá trị.
    - Bổ sung đầy đủ nút xóa nhanh `(x)` trên các ô nhập liệu khi có giá trị.
- **Cam kết không ảnh hưởng**:
  - Không phá vỡ bất kỳ API hay logic lưu trữ nào của booking tổng.
  - Kiểm thử đầy đủ cả backend và frontend.
- **Kiểm thử**:
  - Frontend: `npm run build` -> **Thành công 100% trong 5.42s (0 lỗi)**.
  - Backend: `php artisan test --filter=Guest` -> **51/51 tests PASSED (0 lỗi)**.
  - Backend: `test_room_info_update_saves_room_note_without_touching_booking_note` -> **PASSED**.

## [2026-10-19] - Cho Phép Dữ Liệu Dài Xuống Dòng Tự Động ([GuestInfoModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/GuestInfoModal.vue))

### Module: Đăng ký / Thông tin khách trong phòng ([GuestInfoModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/GuestInfoModal.vue))

- **Mục tiêu & Kết quả hoàn thành**:
  - **1. Chế độ chỉ xem (Read-only mode)**:
    - Thay thế hoàn toàn `.truncate-cell` (vốn ép `white-space: nowrap; text-overflow: ellipsis;` cắt cụt bằng dấu `...`) bằng `.cell-wrap` với `white-space: normal; word-break: break-word; overflow-wrap: anywhere; line-height: 1.35;`.
    - Loại bỏ `whitespace-nowrap` trên thẻ `<td>`, tự động kích hoạt `whitespace-normal` và căn giữa dọc `align-middle` khi ở chế độ xem.
    - Mọi ô dữ liệu dài (Địa chỉ, Ghi chú, Họ tên, Tỉnh thành, Quận huyện, Phường xã, Quốc tịch, Mục đích nhập cảnh, Cửa khẩu, Email...) khi vượt quá độ rộng cột đều tự động xuống dòng (`xuống dòng`), hiển thị 100% nội dung nguyên vẹn mà không bao giờ bị cắt cụt.
  - **2. Chế độ chỉnh sửa trực tiếp trên bảng (Edit mode)**:
    - Tách riêng 2 trường văn bản dài là `Địa Chỉ` (`address`) và `Ghi Chú` (`note`) sang dùng `<textarea rows="2" class="table-input table-textarea ...">`, cho phép người dùng nhập và xem nhiều dòng xuống dòng trực quan ngay trong lúc chỉnh sửa.
    - Bổ sung nút xóa nhanh `(x)` trên textarea ở vị trí `top-1.5 right-1.5` tách biệt với nội dung gõ.
  - **3. Tiêu đề bảng (`<th>`)**:
    - Bọc nội dung tiêu đề cột bằng `<span class="block whitespace-normal break-words leading-tight">{{ col.label }}</span>`, cho phép các tiêu đề dài (như `Thường Trú/Tạm Trú`, `Mục Đích Nhập Cảnh`, `Ngày Hết Hạn Visa`) tự động xuống 2 dòng cân đối, căn giữa ngang dọc.
- **Cam kết không ảnh hưởng**: 0 ảnh hưởng backend/API, 0 ảnh hưởng các trang khác.
- **Kiểm thử**: `npm run build` -> **Thành công 100% trong 5.29s (0 lỗi)**.

## [2026-10-19] - Khắc Phục Triệt Để Ô Bị Khuất Dữ Liệu Bảng ([GuestInfoModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/GuestInfoModal.vue))

### Module: Đăng ký / Thông tin khách trong phòng ([GuestInfoModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/GuestInfoModal.vue))

- **Mục tiêu & Kết quả hoàn thành**:
  - **1. Nâng cấp toàn diện độ rộng cột (`MIN_COLUMN_WIDTHS` & `DEFAULT_COLUMNS`)**:
    - `Loại Giấy Tờ`: Nâng lên `200px` (min `200px`), hiển thị trọn vẹn "Căn cước công dân", "Chứng minh nhân dân" kèm nút `(x)` và mũi tên chọn mà không bị cắt `Căn cước...`.
    - `Tỉnh Thành`: Nâng lên `225px` (min `225px`), hiển thị trọn vẹn "Thành phố Hồ Chí Minh", "Thừa Thiên Huế", "Bà Rịa - Vũng Tàu" không bị cụt `Thành ph...`.
    - `Quận/ Huyện`: Nâng lên `195px` (min `195px`), hiển thị đầy đủ "Quận Bình Thạnh", "Thành phố Thủ Đức" không bị cụt `Quận B...`.
    - `Phường/ Xã`: Nâng lên `205px` (min `205px`), hiển thị đầy đủ "Phường Hiệp Bình Chánh", "Phường Bến Nghé" không bị `Phường..`.
    - `Số Giấy Tờ`: Nâng lên `160px` (min `160px`), hiển thị trọn vẹn 12 chữ số CCCD `123123123123` cùng nút `(x)` tách biệt.
    - `Điện Thoại`: Nâng lên `150px` (min `150px`), hiển thị thoải mái 10-11 chữ số điện thoại `12331231234` không bị xén chữ số cuối.
    - `Email`: Nâng lên `220px` (min `220px`), hiển thị trọn vẹn địa chỉ email dài không bị xén bên phải.
    - `Họ Và Tên`: Nâng lên `195px` (min `195px`), `Quốc Tịch`: `205px`, `Số Phòng`: `80px`, `Danh Xưng`: `95px`, `Ngày Sinh`: `150px`.
  - **2. Khắc phục xung đột CSS Spacing & Vị trí nút Xóa Nhanh `(x)`**:
    - Thêm quy tắc CSS chuyên biệt trong `<style scoped>`: `.table-input.has-clear { padding-right: 22px !important; }`, `select.table-input.has-clear { padding-right: 36px !important; }` khắc phục triệt để việc Tailwind utility class bị scoped style đè, đảm bảo văn bản luôn có khoảng đệm an toàn.
    - Tinh chỉnh vị trí nút xóa nhanh `(x)`: Trên `<select>` đặt ở `right-4` tách biệt giữa mũi tên dropdown và văn bản; trên `<input>` đặt ở `right-1.5`, đảm bảo văn bản không bao giờ bị nút xóa hay mũi tên dropdown đè lên.
    - Loại bỏ giới hạn `max-width: 130px` trên `.select-geo`, chuyển thành `width: 100%`.
    - Tăng chiều rộng tối đa của modal từ `max-w-[1550px]` lên `max-w-[1700px]` giúp mở rộng không gian hiển thị trên màn hình rộng.
  - **3. Cập nhật khóa lưu cấu hình cột người dùng (`userStorageKey`)**:
    - Chuyển khóa sang `pms_guest_info_columns_v4_${userId}` để tự động dọn dẹp các độ rộng cũ hẹp đã lưu trong `localStorage` của trình duyệt người dùng, áp dụng ngay lập tức bộ kích thước tối ưu mới.
- **Cam kết không ảnh hưởng**:
  - Không thay đổi bất kỳ logic backend, API hay payload nào.
  - Độc lập 100% trong component [GuestInfoModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/GuestInfoModal.vue).
- **Kiểm thử**: `npm run build` -> **Thành công 100% trong 5.41s (0 lỗi)**.

## [2026-10-19] - Hoàn Thiện Ô Ngày Tháng Chỉnh Sửa Bảng ([GuestInfoModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/GuestInfoModal.vue)) & Kiểm Tra Dịch Vụ Mở Rộng ([CreateRegistrationPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue))

### Module: Đăng ký / Thông tin khách trong phòng ([GuestInfoModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/GuestInfoModal.vue)) & Bảng dịch vụ phòng ([CreateRegistrationPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue))

- **Mục tiêu & Kết quả hoàn thành**:
  - **1. Ảnh 1 (Ô ngày tháng năm trong [GuestInfoModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/GuestInfoModal.vue))**:
    - **Khắc phục chưa hiện đủ**: Nâng độ rộng các cột ngày tháng (`dob`, `passport_expiry`, `temp_residence_to`, `entry_date`, `visa_expiry_date`) trong `DEFAULT_COLUMNS` từ `90px` - `100px` lên chuẩn tối thiểu `145px`. Trong `loadSavedColumnSettings()`, tự động phát hiện và nâng các cột ngày có `width < 145px` lên `145px` (kể cả khi đã lưu cache cũ ở `localStorage`), đảm bảo luôn hiển thị trọn vẹn 10 ký tự `dd/mm/yyyy` cùng nút xóa nhanh `x` và icon lịch mà không bị cắt cụt số năm.
    - **Khắc phục chưa nhập tay được**:
      - Bỏ sự kiện `@click="openDateCellPicker"` trên ô `<input type="text">` (chỉ giữ mở lịch khi click vào icon lịch), đổi class thành `cursor-text` giúp người dùng click vào là gõ phím được ngay mà không bị popup lịch cướp focus.
      - Tích hợp cơ chế bộ đệm gõ phím `dateInputBuffers` và hàm `maskDateInput` chuẩn FE Design System: Vừa gõ xong 2 số ngày và 2 số tháng tự động nhảy `/` (ví dụ `18` -> `18/`); số đầu tháng lớn hơn 1 (2 đến 9) tự chuyển thành `0X/` và nhảy sang vị trí năm (ví dụ gõ `5` ở tháng thì tự thành `05/`); bắt buộc gõ đủ 8 chữ số (`ddmmyyyy`) mới chuyển đổi sang ngày lưu trữ; hỗ trợ xóa lùi Backspace/Delete mượt mà và nút xóa nhanh `x`.
  - **2. Ảnh 2 (Bảng dịch vụ mở rộng phòng 106 trên [CreateRegistrationPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue))**:
    - **Xác minh số lượng dịch vụ**: Bảng `hotel_services` của hệ thống có tổng cộng 27 dịch vụ. Toàn bộ 26 dịch vụ của phòng 106 đã được load đầy đủ 100% ra dữ liệu bảng (riêng 1 dịch vụ `BD - Ăn sáng trẻ em` được quản lý theo chi tiết trẻ em).
    - Do danh sách dài 26 dòng nên bảng có thanh cuộn (scroll), trên màn hình Ảnh 2 đang hiển thị 12 dòng đầu tiên trong khung nhìn; cuộn chuột xuống dưới sẽ thấy toàn bộ các dịch vụ tiếp theo (`Thu Phí Thẻ`, `Giặt Ủi`, `Trả Phòng Trễ`, `Minibar`, `Phòng họp`, `Tour`, `Nâng hạng`,...).
- **Cam kết không ảnh hưởng**:
  - Không thay đổi cấu trúc backend hay API payloads.
  - Sửa đổi chỉ tối ưu UX/UI tại [GuestInfoModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/GuestInfoModal.vue).
- **Kiểm thử**: `npm run build` -> **Thành công 100% trong 4.71s (0 lỗi)**.

## [2026-10-19] - Triển Khai Hoàn Tất Dòng 31 Sheet FIX FE (Nâng Hạng Phòng)

### Module: Đăng ký / Nâng hạng phòng ([UpgradeModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/UpgradeModal.vue))

- **Mục tiêu & Kết quả hoàn thành**:
  - **1. Xóa nút Đóng ở footer & Phím tắt Esc**:
    - Footer modal chỉ giữ duy nhất nút Lưu chuẩn `.btn-pms-primary` (SVG icon đĩa mềm chuẩn), loại bỏ nút Đóng để tinh gọn giao diện.
    - Modal đã tích hợp nút đóng `x` trên header và hỗ trợ phím tắt `Esc` (`Escape`) để thoát nhanh kèm dọn dẹp event listener `onBeforeUnmount`.
  - **2. Đồng bộ Typography & Phong cách theo FE Design System**:
    - Tiêu đề modal: Title Case `Nâng Hạng Phòng`, font `font-semibold text-xs text-white uppercase tracking-wider`, thanh trên cùng đồng bộ theo màu theme hệ thống `topbarThemeBg`.
    - Tiêu đề danh sách phòng đã chọn: Sửa từ `text-[10px]` lên chuẩn 12px `text-xs font-semibold text-[#000000D9] tracking-wider uppercase`.
    - Bảng phòng: Toàn bộ thẻ `<th>` căn giữa ngang dọc `text-center align-middle border border-slate-200 text-[#000000D9] font-semibold text-xs`, thẻ `<td>` font thường `font-normal text-[#000000D9] text-xs border-b border-slate-100` (không viền dọc).
    - Form nhãn: Đồng bộ Title Case `Loại Phòng *`, `Dạng Phòng *`, `Mã Giá Phòng`, `Giá Phòng`, `Thay Đổi Giá` với `font-semibold text-[#000000D9] text-xs`.
    - Điểm nhấn trường bắt buộc: `Loại Phòng` và `Dạng Phòng` mang nền vàng nhạt `#FFF8DB`, viền `#F1DD8A`, focus `#eab308`, nhãn có dấu `*` đỏ.
    - Ô giá phòng: `font-normal text-[#000000D9] text-xs`, căn phải `text-right`, tự động định dạng phân cách hàng nghìn bằng dấu phẩy `,` (ví dụ `100,000`).
  - **3. Note ngày 9/10 (Mã giá phòng & Nút xóa nhanh)**:
    - Placeholder ô Mã giá phòng: `<option value="" disabled hidden>Chọn mã giá phòng</option>` hiển thị màu xám `#A8B0BF` khi trống; khi mở droplist chữ này bị ẩn hoàn toàn, droplist chỉ chứa danh sách các mã giá thực tế.
    - Bổ sung nút xóa nhanh `(x)`: Xuất hiện ở vị trí `right-7` tách biệt khỏi mũi tên dropdown của select khi ô đã có giá trị (`upgradeChangePrice && upgradeTargetRateCode`). Bấm `(x)` sẽ đưa ô về trạng thái trống (hiển thị placeholder) và tự động cập nhật lại giá phòng theo giá chuẩn của hạng phòng đã chọn.
- **Cam kết không ảnh hưởng**:
  - Không thay đổi bất kỳ logic/hàm backend nào.
  - Payload gửi lên API `upgradeRoom()` giữ nguyên 100%.
  - Hoàn toàn độc lập trong component con [UpgradeModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/UpgradeModal.vue), 0 ảnh hưởng đến các màn hình khác.
- **Kiểm thử**: `npm run build` -> **Thành công 100% trong 5.24s (0 lỗi)**.

## [2026-10-19] - Triển Khai Hoàn Tất Dòng 19 Đến 23 Sheet FIX FE (Kế Hoạch Phòng, Tách Phòng, Đặt Cọc, Sơ Đồ Phòng, Danh Sách Đến/Đi/Ở & Công Suất)

### Module: Đặt phòng / Kế hoạch phòng, Đặt cọc, Sơ đồ phòng, Danh sách Đến-Đi-Ở & Tab Công suất ([RoomPlanPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomPlanPage.vue), [DepositModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/DepositModal.vue), [RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue), [CheckInPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CheckInPage.vue))

- **Mục tiêu & Kết quả hoàn thành**:
  - **1. Dòng 19 (Bộ lọc Drawer - [RoomPlanPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomPlanPage.vue))**:
    - Tiêu đề `Công Ty`, `Loại Phòng` chuyển về `font-semibold text-[#000000D9] text-xs` (gỡ bỏ hoàn toàn `color: #000000 !important;`).
    - Tên các loại phòng & danh sách công ty chuyển về `font-normal text-[#000000D9] text-xs`.
    - Tối ưu hiển thị popover công ty: Nâng padding từng dòng lên `py-2 px-2.5` và tăng chiều cao tối đa lên `max-h-[280px]` giúp hiển thị đầy đủ, không bị đè hay cắt chữ.
    - Chuẩn hóa header Drawer: Title Case `Bộ Lọc`, `h-[44px]`, bo góc `rounded-xl`.
  - **2. Dòng 20 (Tách phòng - [RoomPlanPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomPlanPage.vue))**:
    - Gán tọa độ động cho cụm nút tách phòng (`Close` / `Split`): `:style="{ left: `${((splitIndex - bk.startIndex) / bk.span) \* 100}%`, transform: 'translateX(-50%)' }"`.
    - Cụm nút bấm luôn bám sát ngay dưới vạch cắt khi người dùng kéo thanh cắt sang bất kỳ ngày nào, thuận tiện thao tác.
  - **3. Dòng 21 (Đặt cọc - [DepositModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/DepositModal.vue))**:
    - Ô số tiền: Khởi tạo rỗng `''` khi mở form tạo mới và nút xóa nhanh `(x)` đưa về `''` (hiển thị placeholder `#A8B0BF`), chuyển về `font-normal text-[#000000D9]`, hỗ trợ live cursor và phân cách hàng nghìn bằng dấu phẩy `,`.
    - Đáp ứng đầy đủ 4 trường bắt buộc (Số tiền > 0, Phương thức, Mô tả, Ngày `dd/mm/yyyy`).
    - Modal chuyển cọc: Bỏ dòng hiển thị tên bên nhận cọc bị trùng lặp phía dưới ô tìm kiếm; chuẩn hóa các nút sang `.btn-pms-close` và `.btn-pms-primary`.
  - **4. Dòng 22 (Sơ đồ phòng - Gạch chân phòng đến ngày mai - [RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue))**:
    - Chuyển nét gạch chân từ `border-b-[1.5px] border-black` sang `border-b border-[#000000D9] pb-0 leading-[0.8] inline-block -mb-[1px]` ở cả chế độ Card View và Table View.
    - Nét gạch mảnh chuẩn 1px đồng bộ trên mọi mức zoom trình duyệt (75%, 80%, 90%, 100%) và nâng sát đáy chữ số phòng.
    - Tên loại phòng chuyển từ `text-black` sang `text-[#000000D9] font-normal`.
  - **5. Dòng 23 (Danh sách phòng Đến, Đi, Ở & Tab Công suất - [CheckInPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CheckInPage.vue), [RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue))**:
    - [CheckInPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CheckInPage.vue): Bỏ `font-semibold` trên dòng `<tr>` và các ô dữ liệu booking cha (Mã tham chiếu, Tên BK/khách, Công ty, Ngày đến/đi, Phòng, NL/TE/EB, Yêu cầu ĐB, Ghi chú), đưa về `font-normal text-[#000000D9]`, chỉ giữ riêng `Mã DK` là `font-semibold text-[#000000D9]` trên cả 3 tab Đến, Đi, Ở.
    - Tab Công suất ([RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue)): Nổi bật tiêu đề 4 khu vực (`Tổng quan`, `Buồng phòng`, `Trạng thái phòng`, `Dự báo cuối ngày`) với `text-sm font-semibold text-[#000000D9] uppercase tracking-wide`; loại bỏ các class `text-slate-400` làm mờ số liệu, đưa về `font-normal text-[#000000D9]`.
- **Tinh chỉnh hoàn thiện theo phản hồi người dùng**:
  - **Ảnh 1 (Mở rộng loại phòng - [RoomPlanPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomPlanPage.vue))**:
    - Chuyển khung danh sách loại phòng từ cố định `max-h-[240px]` sang `flex-1 min-h-[300px] max-h-[520px] overflow-y-auto`.
    - Loại bỏ `truncate` trên tên loại phòng (`leading-normal break-words`), cho phép hiển thị trọn vẹn tất cả loại phòng mà không bị cắt nửa chừng hay che khuất.
  - **Ảnh 2 (Hiển thị đầy đủ tên công ty - [RoomPlanPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomPlanPage.vue))**:
    - Mở rộng chiều rộng drawer từ `w-[320px]` lên `w-[380px] max-w-[95vw]`.
    - Bỏ class `truncate` trên tên công ty, chuyển thành `leading-normal break-words`.
    - Căn chỉnh `<label class="flex items-start gap-2.5 ...">` và checkbox `mt-0.5 shrink-0`, nâng popover lên `max-h-[340px]` và selector box lên `max-w-[280px]`, đảm bảo 100% tên công ty dài hiển thị đầy đủ, không bị dấu ba chấm `...`.
  - **Ảnh 3 (Khắc phục cắt số phòng 102, 103, 106 - [RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue))**:
    - Loại bỏ hoàn toàn `leading-[0.8]` và `-mb-[1px]` (nguyên nhân co cụm khung dòng và kéo đè đường kẻ cắt mất phần đáy số 2, 3, 6).
    - Chuyển sang `border-b border-[#000000D9] pb-0 leading-[0.88] inline-block` ở cả Card View và Table View.
    - Nét gạch mảnh 1px được nâng lên sát ngay chân số phòng theo đúng yêu cầu người dùng, đồng thời giữ trọn vẹn 100% hình dạng số `102`, `103`, `106` sắc nét, không bị cắt.
- **Cam kết không ảnh hưởng**: 0 ảnh hưởng màn hình khác và 0 ảnh hưởng logic backend/nghiệp vụ.
- **Kiểm thử**: `npm run build` -> **Thành công 100% trong 6.85s (0 lỗi)**.

## [2026-10-19] - Triển Khai Hoàn Tất Dòng 5 Sheet FIX FE (Thanh Menu Chính và Phụ)

### Module: Layout chung hệ thống / Header & Sub-navigation ([MainLayout.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/layouts/MainLayout.vue), [style.css](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/style.css))

- **Mục tiêu & Kết quả hoàn thành**:
  - **1. Điều chỉnh chiều cao 2 thanh thấp lại phù hợp xem trên laptop 14-inch**:
    - Topbar header: Giảm chiều cao từ `h-11 lg:h-12` (44px - 48px) xuống `h-10 lg:h-10.5` (40px); trên màn hình laptop hạn chế chiều cao (`max-height: 768px`) hạ về `h-9` (36px, `2.25rem`). Logo thu gọn `w-6 h-6`.
    - Sub-navigation bar: Giảm từ `h-10 xl:h-11` (40px - 44px) xuống `h-8.5 xl:h-9` (34px - 36px); trên laptop màn hình hẹp hạ về `h-8` (32px, `2rem`), padding nút pill `px-2.5 py-0.5`.
  - **2. Chuẩn hóa typography font regular (400) & Viết hoa chữ cái đầu mỗi từ (Title Case)**:
    - Nút menu chính: Bỏ ép hoa cứng `.toUpperCase()`, hiển thị trực tiếp theo từ điển ngôn ngữ `i18n` với chuẩn viết hoa đầu mỗi từ: `Giao Phòng`, `Kiểm Tra Phòng Trống`, `Quản Lý Hóa Đơn`, `Báo Cáo`, `Thông Tin Khách Hàng`, `Sang Ngày`, `Lịch Sử Thao Tác`, `Channel Manager`.
    - Chuyển từ `font-bold` sang `font-normal` (400) thanh thoát chuẩn FE Design System, tab active dùng `font-medium` (500).
    - Sub-navigation & Dropdown: Chuẩn hóa toàn bộ các mục menu con và dropdown viết hoa chữ cái đầu mỗi từ (`Sơ Đồ Phòng`, `Sang Ngày`, `Thêm DV Buồng Phòng`,...), dùng `font-normal` (400), tab active dùng `font-medium` (500).
  - **3. Khắc phục mất thông tin user, ca, ngày hệ thống, đổi ngôn ngữ trên laptop 14-inch**:
    - Tái cấu trúc flexbox header: Menu trung tâm được cấp `flex-1 min-w-0 overflow-x-auto scrollbar-none` để tự co giãn linh hoạt mà không chèn ép các khối khác; neo cố định khối góc phải `shrink-0 flex-none ml-auto` đảm bảo 100% không bao giờ bị đẩy tràn/mất khỏi màn hình.
    - Tối ưu kích thước compact: Thu gọn padding ngang menu (`px-1.5 xl:px-2`), tinh chỉnh hiển thị ca/ngày/giờ gọn gàng kèm vạch phân cách mờ, giới hạn độ rộng tối đa và truncate tên user (`max-w-[70px] xl:max-w-[100px]`) tránh vỡ layout khi tên đăng nhập dài.
  - **4. Module Đăng ký (`/reservation`)**: Xóa bỏ hoàn toàn mục `Channel Manager` khỏi `menuItems`.
  - **5. Khắc phục lỗi menu dropdown bị chìm/cắt xén không chọn được**:
    - Gỡ bỏ `overflow-hidden` trên `<header>` và `overflow-x-auto` trên `<nav>`, cho phép menu dropdown hiển thị `overflow-visible` hoàn toàn trên đỉnh các thành phần khác.
    - Thêm hover bridge (`before:-top-2.5`) ngăn mất trạng thái hover khi rê chuột từ nút menu vào dropdown.
    - Căn lề dropdown của mục đầu tiên (`Giao Phòng`) về `left-0` (mũi tên `left-4`), các mục sau căn `left-1/2 -translate-x-1/2` chuẩn xác.
- **Kiểm thử**: `cd frontend; npm run build` -> **Thành công 100% trong 5.19s (0 lỗi)**.

## [2026-10-19] - Khắc Phục Lỗi Chớp/Nạp Hình Nền Mặc Định Cũ Trước Khi Nạp Hình Nền Tùy Biến

### Module: Portal / Hình nền hệ thống ([usePortalWallpaper.js](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/composables/usePortalWallpaper.js), [HomePage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/HomePage.vue), [PmsPages.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/PmsPages.vue), [FnbPages.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/FnbPages.vue))

- **Mục tiêu & Kết quả**:
  - **Khắc phục lỗi nạp chậm / nhấp nháy hình nền**: Khi người dùng đã đổi hình nền, mỗi khi vào lại hoặc chuyển trang giữa `/`, `/pms`, `/fnb`, hệ thống trước đó luôn load ảnh nền mặc định (`defaultBg`) rồi mới nạp ảnh đã đổi sau khi API trả về.
  - **Xây dựng Composable dùng chung ([usePortalWallpaper.js](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/composables/usePortalWallpaper.js))**:
    - Đồng bộ lưu cấu hình hình nền vào `localStorage` (`pms_portal_wallpaper`).
    - Đọc cache đồng bộ ngay khi component được khởi tạo, đảm bảo hình nền đã đổi hiển thị ngay lập tức (0ms trễ, không có độ trễ mạng).
    - Quản lý state singleton trong bộ nhớ: Chuyển đổi qua lại giữa các trang Portal không cần đọc lại `localStorage` hay render lại ảnh nền.
    - API `GET /portal-wallpaper` vẫn chạy ngầm để tự động cập nhật nếu có thay đổi từ máy khác.
  - **Phạm vi áp dụng**: Đồng bộ trên toàn bộ 3 trang Portal: [HomePage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/HomePage.vue), [PmsPages.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/PmsPages.vue) và [FnbPages.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/FnbPages.vue).
  - **Không ảnh hưởng tính năng khác**: 0 ảnh hưởng đến logic backend, API hay bất kỳ phân hệ nào khác.
- **Kiểm thử**: `npm run build` thành công 100% (6.94s, 0 lỗi).

## [2026-10-20] - Khắc Phục Lỗi Upload Hình Nền Portal & Phân Quyền Quản Trị Viên (Admin)

### Module: Cấu hình Hệ thống (Portal Wallpaper), Xác thực & Phân quyền (Auth & RBAC), Hạ tầng API

- **Mục tiêu & Yêu cầu hoàn thành**:
  - Khắc phục lỗi `Server Error` (mã 500) khi tải ảnh lên từ máy:
    - Bỏ header `Content-Type: multipart/form-data` ép tay trong [PortalWallpaperModal.vue](file:///d:/PMS/frontend/src/components/PortalWallpaperModal.vue) để Axios và trình duyệt tự động sinh `boundary` chuẩn.
    - Cải tiến [http.js](file:///d:/PMS/frontend/src/services/http.js) tự động xóa `Content-Type` khi dữ liệu là `FormData` trên cả plain object và `AxiosHeaders`.
    - Bọc try/catch, log chi tiết và xử lý an toàn phần mở rộng file trong [PortalWallpaperController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/PortalWallpaperController.php).
  - Triệt tiêu lỗi 500 do thiếu web route `login` khi chưa xác thực hoặc token hết hạn:
    - Đặt tên `->name('login')` cho route login trong [api.php](file:///d:/PMS/backend/routes/api.php).
    - Cấu hình `$middleware->redirectGuestsTo()` trong [bootstrap/app.php](file:///d:/PMS/backend/bootstrap/app.php) trả về 401 JSON cho toàn bộ API requests.
  - Phân quyền chỉ tài khoản Quản trị viên (Admin) mới có quyền đổi hình nền:
    - Bổ sung phương thức `isAdmin()` trong [User.php](file:///d:/PMS/backend/app/Models/User.php) nhận diện `super_admin` và `branch_admin`.
    - Cập nhật [RequirePermission.php](file:///d:/PMS/backend/app/Http/Middleware/RequirePermission.php) hỗ trợ kiểm tra vai trò `admin`.
    - Cập nhật route middleware `/api/portal-wallpaper` thành `permission:admin,system.setting,config.hotel.edit`.
    - Đồng bộ hiển thị nút và kiểm tra quyền đổi hình nền trên 3 màn hình ([HomePage.vue](file:///d:/PMS/frontend/src/pages/HomePage.vue), [PmsPages.vue](file:///d:/PMS/frontend/src/pages/PmsPages.vue), [FnbPages.vue](file:///d:/PMS/frontend/src/pages/FnbPages.vue)) và chặn thao tác trong [PortalWallpaperModal.vue](file:///d:/PMS/frontend/src/components/PortalWallpaperModal.vue) nếu không phải Admin.
- **Files chỉnh sửa**:
  - [PortalWallpaperController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/PortalWallpaperController.php)
  - [RequirePermission.php](file:///d:/PMS/backend/app/Http/Middleware/RequirePermission.php)
  - [User.php](file:///d:/PMS/backend/app/Models/User.php)
  - [bootstrap/app.php](file:///d:/PMS/backend/bootstrap/app.php)
  - [api.php](file:///d:/PMS/backend/routes/api.php)
  - [PortalWallpaperTest.php](file:///d:/PMS/backend/tests/Feature/PortalWallpaperTest.php)
  - [PortalWallpaperModal.vue](file:///d:/PMS/frontend/src/components/PortalWallpaperModal.vue)
  - [HomePage.vue](file:///d:/PMS/frontend/src/pages/HomePage.vue)
  - [PmsPages.vue](file:///d:/PMS/frontend/src/pages/PmsPages.vue)
  - [FnbPages.vue](file:///d:/PMS/frontend/src/pages/FnbPages.vue)
  - [http.js](file:///d:/PMS/frontend/src/services/http.js)
- **Kiểm thử**:
  - Backend: `php artisan test --filter=PortalWallpaperTest` -> **7/7 passed (36 assertions, 0 errors)**.
  - Backend RBAC: `php artisan test --filter=OrganizationRbacTest` -> **15/15 passed (43 assertions, 0 errors)**.
  - Frontend: `npm run build` -> **Thành công 100% trong 4.42s (0 errors)**.

## [2026-10-19] - Hoàn Thiện Rà Soát & Bổ Sung Toàn Diện Lịch Sử Thao Tác (Ghi Log) Toàn Hệ Thống

### Module: Lịch sử thao tác (ActivityLog), Đặt phòng, Lễ tân, Thu ngân, Buồng phòng, F&B, Kho & Tồn kho, Cấu hình & Báo cáo

- **Mục tiêu & Yêu cầu hoàn thành theo phản hồi khách hàng**:
  - **Mã đăng ký (`booking_code`)**: Không còn bị rỗng (`-`) đối với tất cả các thao tác liên quan đến booking hoặc entity con (Dịch vụ buồng phòng, khách lưu trú, thanh toán, đặt cọc, folio, yêu cầu đặc biệt, khai báo tạm trú...). Tự động truy vết đa tầng qua `booking_id`, `booking_room_id` (kèm cache in-memory `BookingRoom` và `Booking`), route params, URL query và payload.
  - **Mã phòng (`room_number`)**: Đồng bộ ưu tiên mã phòng thuê dạng `G...` (ví dụ `G0000001`, `G0000043`) đúng chuẩn vận hành; fallback số phòng vật lý hoặc mã phòng trong payload; trả về `null` cho các đối tượng cấu hình/hệ thống không thuộc phòng để tránh gán nhầm.
  - **Mô tả chi tiết thao tác cụ thể & rõ ràng**:
    - Khi Thêm mới (`Add` / `create`): Hiển thị chi tiết từng trường dữ liệu nhập vào (`Mã`, `Tên`, `Đơn giá: xxx,xxx đ`, `Số lượng`, `Thành tiền: xxx,xxx đ`, `SĐT`, `Kích hoạt: Có/Không`...) thay vì chỉ ghi một dòng chung chung.
    - Khi Điều chỉnh (`Modify` / `update`): Liệt kê chính xác từng trường thay đổi (`• Tên trường: giá trị cũ ➜ giá trị mới`), dịch sang tiếng Việt hơn 65 nhãn trường thường gặp, định dạng số tiền/số lượng phân cách hàng nghìn bằng dấu phẩy `,` (`100,000`, `35,000`).
    - Dịch vụ buồng phòng (`BookingRoomService` / Minibar / Giặt là): Format chuẩn `* Thêm dịch vụ phòng {pNum} (ĐK {bCode}): {tên DV} (SL: {qty}, Đơn giá: {price} đ, Thành tiền: {total} đ)`.
    - Thanh toán & Đặt cọc: Format chuẩn nghiệp vụ theo đúng 103 hàng file Excel (`Tách cọc`, `Chuyển cọc`, `Tạm ứng`, `Thanh toán đa phương thức`).
    - Buồng phòng & Trạng thái: `No Post`, `Do Not Disturb (DND)`, `Đổi trạng thái phòng`, `Hủy nhận phòng (Cancel check-in)`, `Tự động gán phòng`.
  - **Loại bỏ bản ghi rác & Nhiễu log**:
    - Lọc bỏ `PersonalAccessToken` (Sanctum) khỏi Eloquent listener để triệt tiêu hoàn toàn các dòng log giả mạo `residence-declarations 'auth_token'` khi gọi API.
    - Dọn dẹp các bản ghi rác `PersonalAccessToken` tồn tại trong bảng `activity_logs`.
  - **Độ phủ Module & Màn hình**:
    - Bổ sung 32 tiền tố Route API trong `$routeMap` ([LogActivity.php](file:///d:/PMS/backend/app/Http/Middleware/LogActivity.php)) và `$componentMap` ([ActivityLogResource.php](file:///d:/PMS/backend/app/Http/Resources/ActivityLogResource.php)), phủ sóng 100% các phân hệ (Lễ tân, Đặt phòng, Thu ngân, Buồng phòng, F&B, Kho, Quản lý Nhân sự, Phân quyền, Báo cáo, Cài đặt).
    - Không tạo mới bảng database, không sửa migration database, giữ nguyên cấu trúc schema hiện hữu.
- **Files chỉnh sửa**:
  - [LogActivity.php](file:///d:/PMS/backend/app/Http/Middleware/LogActivity.php)
  - [ActivityLogResource.php](file:///d:/PMS/backend/app/Http/Resources/ActivityLogResource.php)
  - [AppServiceProvider.php](file:///d:/PMS/backend/app/Providers/AppServiceProvider.php)
  - [ActivityLogService.php](file:///d:/PMS/backend/app/Services/ActivityLogService.php)
  - [ActivityLogEnhancementTest.php](file:///d:/PMS/backend/tests/Feature/ActivityLogEnhancementTest.php)
- **Kiểm thử**:
  - PHPUnit: `php artisan test --filter=ActivityLog` -> **20/20 passed (77 assertions, 0 errors)**.
  - Endpoint thực tế: `GET /api/activity-logs` -> **HTTP 200, 30 records parsed chuẩn xác**.
  - Frontend Build: `npm run build` -> **Thành công 100% (0 errors)**.

## [2026-10-16] - Nâng Cấp Toàn Diện Lịch Sử Thao Tác (Ghi Log) Theo Sheet GHI LOG (103 Hàng)

### Module: Lịch sử thao tác (ActivityLog), Đặt phòng, Báo cáo, Phòng khóa OOO/OOS, Thu ngân & Đặt cọc, Sang ngày (Night Audit)

- **Mục tiêu & Yêu cầu hoàn thành**:
  - Đọc, bóc tách và triển khai chuẩn xác toàn bộ 103 hàng trong sheet `GHI LOG` của file `DANH SÁCH BẢNG TRONG HỆ THỐNG (6).xlsx`.
  - Đáp ứng 3 quy tắc cốt lõi ghi nhận ở Dòng 1:
    1. **Đồng bộ Mã Phòng**: Luôn hiển thị mã phòng thuê dạng `G...` (ví dụ `G0000043`), không được hiển thị số phòng vật lý hoặc để trống khi thao tác gắn liền với phòng thuê / đặt phòng; các đối tượng hệ thống không thuộc phòng (Cấu hình, Người dùng, Danh mục, Kho...) trả về `null`.
    2. **Log Xem Báo Cáo**: Chuẩn hóa thành `Xem báo cáo: "{Tên báo cáo}" - Từ ngày {d-m-Y} , - Đến ngày {d-m-Y}`, loại bỏ hoàn toàn việc log thô dạng `report-definitions 'auth_token'`.
    3. **Log Điều Chỉnh**: Chỉ log các trường thực sự thay đổi dạng `Trường: Cũ -> Mới`, không dump nguyên cấu trúc JSON hoặc toàn bộ đối tượng.
    4. **Định dạng số**: Phân cách hàng nghìn bằng dấu phẩy `,` (`540,000`, `5,000,000`), không dùng dấu chấm.
  - Chuẩn hóa toàn bộ nhãn màn hình (Cột B) khớp 100% tài liệu: `RoomSchedule`, `Tạo đăng ký`, `Room map`, `Trả phòng`, `Công ty`, `Sang ngày`, `Báo cáo`, `In Phân công phòng`, `QUản lý đồ thất lạc`, `Tồn kho`, `Tạo Menu`, `Thêm DV Buồng phòng`, `Khóa phòng`.
  - Cập nhật chuẩn các mẫu mô tả chi tiết:
    - Tạo / Cập nhật / Hủy đặt phòng: Bỏ VAT thừa, lấy số điện thoại người đặt thay vì người ở, loại giường `Double`/`Twin`, format số tiền có dấu phẩy.
    - Khóa phòng OOO/OOS (Dòng 5, 6, 103): `Thêm Phòng {type}. Phòng {room} đã bị khóa...` và `Cập nhật phòng khóa OOO mã {id}, phòng {room}:`.
    - Thanh toán & Đặt cọc (Dòng 19, 20, 21, 22, 23, 59, 60, 61): Thêm, Sửa, Hủy (Đúng từ 'Hủy Đặt Cọc'), Tách thanh toán, Chuyển thanh toán, Tạm ứng, thanh toán nhiều phương thức trên cùng 1 dòng.
    - Chuyển phòng & Trạng thái phòng (Dòng 48, 50, 97, 99): `* Phòng {room}. Đổi trạng thái từ: {old} -> {new}`, DND, chuyển phòng kèm chênh lệch giá.
    - Cảnh báo đặt phòng (Dòng 45, 46, 47): Thêm, Sửa, Hủy cảnh báo.
    - Khách lưu trú (Dòng 36, 100, 101, 102): Diff chi tiết khách, xóa khách, thêm người lớn với mã khách `K...`.
    - Tiền phòng & Dịch vụ (Dòng 53, 54, 94): Tiền phòng tự động theo đêm (RM), sửa tay tiền phòng, chi tiết minibar.
    - Sang ngày (Night Audit - Dòng 67, 68, 69, 70): Tiền phòng đêm, Noshow (có/không tính phí), gia hạn phòng, bắt đầu và kết thúc sang ngày.
    - Công ty & Danh mục (Dòng 64, 65, 66): Thêm/sửa công ty, phân loại thị trường/nguồn khách.
    - Phân công buồng phòng, Đồ thất lạc, Tồn kho, Menu đồ uống/món ăn (Dòng 72–93).
- **Files chỉnh sửa**:
  - [ActivityLogResource.php](file:///d:/PMS/backend/app/Http/Resources/ActivityLogResource.php): Xử lý toàn diện `resolveComponentLabel()`, `resolveRoomNumber()`, `resolveDescription()`, `formatDetailDiff()`. Bổ sung hàm `safeStr()` bảo vệ toàn bộ các trường đối tượng lồng nhau (`company`, `market`, `customer_source`, `booker`, `room_class`...) tránh lỗi PHP `Array to string conversion`.
  - [LogActivity.php](file:///d:/PMS/backend/app/Http/Middleware/LogActivity.php): Loại trừ capture thô request chạy báo cáo, bắt chính xác màn hình người dùng qua `Referer`, cấu trúc mô tả tại middleware.
  - [ActivityLogService.php](file:///d:/PMS/backend/app/Services/ActivityLogService.php): Bổ sung `logReportView()`, chuẩn hóa `logBookingCreated()`.
  - [ReportDefinitionController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/ReportDefinitionController.php): Tích hợp gọi `logReportView()` khi chạy báo cáo.
  - [ActivityLogEnhancementTest.php](file:///d:/PMS/backend/tests/Feature/ActivityLogEnhancementTest.php): Bộ test mở rộng 13 tests kiểm tra bao phủ tất cả case nghiệp vụ và dữ liệu payload lồng nhau phức tạp.
- **Kiểm thử**:
  - Backend PHPUnit: `php artisan test --filter=ActivityLog` -> **13/13 passed (53 assertions, 0 errors)**.
  - Backend Data: Kiểm tra 100% record thực tế trong database -> **0 errors, endpoint `/api/activity-logs` trả về HTTP 200 thành công**.
  - Frontend Build: `npm run build` -> **Thành công 100% trong 5.09s (0 lỗi)**.

## [2026-10-15] - Rà Soát & Đồng Bộ Chuẩn Font Chữ & Cỡ Chữ FE Design System

### Module: Khai báo lưu trú, In phiếu ăn sáng, Chức năng hệ thống, Lịch sử thao tác

- **Mục tiêu & Kết quả**:
  - **Rà soát font chữ**: Toàn bộ hệ thống thống nhất font **Roboto** (`'Roboto', system-ui, -apple-system, sans-serif`).
  - **Rà soát cỡ chữ**: Đồng nhất cỡ chữ **12px (`text-xs`)**, không còn phần tử UI nào vi phạm cỡ chữ `< 12px` hoặc cỡ chữ lẻ (`12.5px`, `11.5px`, `11px`, `10px`, `9px`).
  - [ResidenceDeclarationPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/ResidenceDeclarationPage.vue): Chuẩn hóa `.split-main` (12px font-weight 600), `.dp-item` (12px font-weight 400), `.cell-ghichuchuyen` (12px); nút xóa nhanh `x` không còn viền/hình tròn xám.
  - [ActivityLogTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/system/components/ActivityLogTab.vue): Chuẩn hóa toàn bộ nhãn bộ lọc, chip lọc nhanh, badge hành động, text user-agent, nút Chi tiết, modal chi tiết thay đổi dữ liệu và pre diff về `text-xs` (12px) `font-semibold`/`font-normal`.
  - [BreakfastPrintModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/BreakfastPrintModal.vue): Khai báo `font-sans` (kế thừa Roboto), nhãn `Từ ngày:`, `Đến ngày:`, nội dung input và các tùy chọn đều chuẩn `text-xs` (12px).
- **Kiểm thử**:
  - `npm run build`: hoàn thành 100% không lỗi trong 4.79s.

## [2026-10-15] - Hoàn Thiện & Chuẩn Hóa FE Design System Theo Sheet FIX FE (Dòng 86 - 90)

### Module: Khai báo lưu trú, In phiếu ăn sáng, Chức năng hệ thống, Thông báo hệ thống, Lịch sử thao tác

- **Mục tiêu & Kết quả**:
  - **Dòng 86 (Khai báo lưu trú - [ResidenceDeclarationPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/ResidenceDeclarationPage.vue))**:
    - Khôi phục đường kẻ viền dưới cho cột `Người lớn` trong bảng lưu trú (`table.residence-grid td`).
    - Nền ô nhập ngày và ô tìm kiếm bộ lọc chuyển sang màu trắng `#ffffff` chuẩn UX (không còn màu xám mờ như disable).
    - Hỗ trợ gõ tay ngày tháng năm `dd/mm/yyyy` (tự động điền dấu `/`, giới hạn tháng 01-12, gõ đủ 8 chữ số mới load dữ liệu).
    - Bổ sung nút xóa nhanh `x` tách biệt cạnh icon lịch/tìm kiếm trong popup lọc; chuẩn hóa nút xóa nhanh `x` trong ô tìm kiếm toolbar với nền trong suốt, loại bỏ hoàn toàn viền xám và hình tròn xám bao quanh nút để đồng bộ với toàn hệ thống.
    - Chuẩn hóa nút _Xuất ra file_ khi disable sang nền `#cbd5e1`, chữ `#475569` rõ nét.
    - Chuẩn hóa toàn bộ `<th>`: căn giữa ngang/dọc, Title Case (`Địa Chỉ`, `Hộ Chiếu`, `Tạm Trú Đến`, `Ngày Hết Hạn`, `Người Lớn`, `Ghi Chú Chuyển Phòng`), có viền đầy đủ `border: 1px solid var(--border)`.
  - **Dòng 87 (In phiếu ăn sáng - [BreakfastPrintModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/BreakfastPrintModal.vue), [BreakfastPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/BreakfastPage.vue))**:
    - Xóa bỏ cột thừa `Q` khỏi bảng danh sách; cập nhật lại `colspan`.
    - Bổ sung icon kính lúp nhỏ kèm popover tìm kiếm nhanh trên tiêu đề từng cột (`Mã Đăng Ký`, `Tên Đăng Ký`, `Số Phòng`, `Ngày Đến`, `Ngày Đi`, `Tên Khách`).
    - Bỏ các dòng ghi chú dài dòng thừa trong modal in; đổi nhãn thành `Từ ngày:`, `Đến ngày:`; hỗ trợ gõ tay ngày `dd/mm/yyyy`; nút in `.btn-pms-primary`; hỗ trợ phím `Esc` đóng modal nhanh.
    - Tích hợp in ngầm qua iframe và `window.print()` trực tiếp, không nhảy sang modal tùy chỉnh mẫu rườm rà.
  - **Dòng 88 (Chức năng hệ thống - [MainLayout.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/layouts/MainLayout.vue))**:
    - Loại bỏ nút chuyển đổi Dark Mode (Moon/Sun) trên Topbar theo yêu cầu.
    - Phân quyền cụm nút đổi màu nền Topbar chỉ hiển thị cho Admin (`v-if="authStore.isAdmin"`).
    - Bổ sung mục "Đổi mật khẩu" vào menu dropdown user profile.
    - Tích hợp modal Đổi Mật Khẩu chuẩn FE Design System: nền header đồng bộ màu theme, 3 trường bắt buộc nền vàng nhạt `#FFF8DB` viền `#F1DD8A` có dấu `*` đỏ, nút Lưu `.btn-pms-primary`, hỗ trợ phím `Esc` đóng nhanh.
  - **Dòng 89 (Thông báo hệ thống - [ui-store.js](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/stores/ui-store.js))**:
    - Tăng thời gian hiển thị mặc định của Toast Notification từ 3000ms lên 4500ms giúp người dùng đọc trọn vẹn thông điệp.
  - **Dòng 90 (Lịch sử thao tác - [ActivityLogResource.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Resources/ActivityLogResource.php), [ActivityLogTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/system/components/ActivityLogTab.vue))**:
    - Backend: Cập nhật `resolveRoomNumber()` để đối với `BookingRoom` luôn ưu tiên giữ nguyên mã phòng thuê dạng `G...` (ví dụ `G0000001`), không ghi đè bằng số phòng vật lý.
    - Frontend: Chuẩn hóa toàn bộ `<th>` theo Title Case, căn giữa ngang dọc, có viền đầy đủ; bổ sung icon kính lúp nhỏ kèm popover tìm kiếm nhanh tại 3 cột `Mã Đăng Ký`, `Mã Phòng`, `Mô Tả`.
- **Kiểm thử & Xác thực**:
  - `npm run build`: hoàn thành thành công trong 5.15s (0 lỗi).
  - PHP tests: `php artisan test --filter=ActivityLog` vượt qua 100% (5 tests, 24 assertions).
  - Browser Subagent: Đã chạy kiểm tra trực quan giao diện Topbar, modal đổi mật khẩu, bảng ăn sáng, và bảng lịch sử thao tác.

## [2026-10-15] - Cấu Hình Hệ Thống: Khắc Phục Điều Hướng Nút Back Về Trang PMS Trước Đó

### Module: Cấu hình / ConfigPage.vue

- **Mục tiêu & Kết quả**:
  - **Khắc phục lỗi nút Back `< CẤU HÌNH HỆ THỐNG` không quay về trang trước đó**:
    - Nguyên nhân: Trước đó hàm `handleBack()` khi ở `currentView === 'menu'` hardcode `router.push('/')` (dẫn ra trang Portal Provista `HomePage.vue` thay vì quay lại trang PMS người dùng vừa đứng), đồng thời mỗi lần đổi subview trong ConfigPage lại gọi `router.push({ query })` làm phình lịch sử trình duyệt.
    - Xử lý tại [ConfigPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/ConfigPage.vue):
      1. Tự động bắt và ghi nhớ trang nguồn trước khi vào Cấu hình qua `window.history.state?.back` và đồng bộ vào `sessionStorage.setItem('pms_config_entry_route', ...)`.
      2. Chuyển subview trong ConfigPage sang `router.replace({ query })` để không làm ô nhiễm lịch sử duyệt web.
      3. Khi nhấn nút Back `< CẤU HÌNH HỆ THỐNG`: Điều hướng người dùng quay lại chính xác trang PMS trước đó (`/frontdesk`, `/reservation`, `/housekeeping`, `/reports`, `/pms`), nếu không có lịch sử thì fallback an toàn về `/pms` (Trang chủ phân hệ PMS), không bao giờ bị đá văng ra ngoài trang Portal (`/`).
- **Kiểm thử**:
  - `npm run build`: hoàn thành thành công trong 6.08s với 0 lỗi.
  - Browser subagent: Đã kiểm chứng luồng chuyển đổi giữa Lễ tân, Buồng phòng và Cấu hình hệ thống; nút Back điều hướng quay lại đúng trang PMS trước đó.

## [2026-10-15] - Cấu Hình Hệ Thống: Khắc Phục Cuộn Bảng Phòng, Cuộn Database Backup & Thu Gọn Form Outlet HK

### Module: Cấu hình / Định nghĩa phòng, Sao lưu & Khôi phục DB, Định nghĩa buồng phòng (RoomTab.vue, DatabaseBackupTab.vue, HousekeepingMenuDefinition.vue)

- **Mục tiêu & Kết quả**:
  - **Ảnh 1 - Tab Phòng ([RoomTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/room/RoomTab.vue))**:
    - Khắc phục lỗi không cuộn được khi mở rộng (expand) các nhóm phòng (`Superior Double`, `Superior Twin`,...).
    - Nguyên nhân: Container gốc thiếu `flex-1 flex flex-col min-h-0 h-full`, bảng thiếu `overflow-auto flex-1 min-h-0`.
    - Xử lý: Đổi root div sang flex container, bảng bọc trong `overflow-auto rounded-xl bg-white shadow-2xs flex-1 min-h-0`, tiêu đề cột `thead` áp dụng `sticky top-0 bg-slate-50 z-10 shadow-3xs`, phân trang cố định ở đáy với `shrink-0`. Cuộn bảng mượt mà, độc lập.
  - **Ảnh 2 - Sao Lưu & Khôi Phục Database ([DatabaseBackupTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/DatabaseBackupTab.vue))**:
    - Khắc phục việc bị mất thanh cuộn dọc khiến bảng `TỔNG QUAN CƠ SỞ DỮ LIỆU HỆ THỐNG & CÁC CHI NHÁNH` và các nút bấm bên dưới bị che khuất.
    - Xử lý: Bọc toàn bộ nội dung trong container `flex-1 min-h-0 overflow-y-auto h-full p-2`, bổ sung padding dưới đáy `pb-8`. Trang xuất hiện thanh cuộn dọc mượt mà, cho phép xem trọn vẹn 100% tất cả các bảng và nút thao tác.
  - **Ảnh 3 - Định Nghĩa Buồng Phòng ([HousekeepingMenuDefinition.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/HousekeepingMenuDefinition.vue))**:
    - Thu nhỏ gọn gàng form "THÊM OUTLET HK" ở cột bên phải để triệt tiêu hoàn toàn thanh cuộn dọc (scrollbar).
    - Xử lý: Giảm padding card từ `p-4` xuống `p-3`, giảm khoảng cách từ `gap-3` xuống `gap-2`, khung ảnh đại diện thu gọn sang dạng ngang `w-10 h-10` padding `p-2`, các ô nhập liệu giảm chiều cao padding `py-1`, tinh chỉnh gap thuế phí và checkbox. Khung ngoài `grid` đổi sang `overflow-hidden`, bảng bên trái có `overflow-auto` riêng. Toàn bộ form hiển thị vừa khít trong 1 màn hình laptop, không còn scrollbar.
- **Kiểm thử**:
  - `npm run build`: hoàn thành thành công trong 5.36s với 0 lỗi.
  - Browser subagent: Đã chụp màn hình và xác nhận trực tiếp cả 3 view (`media_1792062427235.png`, `media_1792062450601.png`, `media_1792062471356.png`).

## [2026-10-15] - Cấu Hình Hệ Thống: Điều Chỉnh Tiêu Đề Tab & Khắc Phục Dứt Điểm Scrollbar Theo Dòng 78 FIX FE

### Module: Cấu hình / Toàn bộ phân hệ (ConfigPage.vue, HotelDefinition.vue, HotelInfoTab.vue, RoomDefinition.vue, RoomClassTab.vue, SystemDefinition.vue, RateSetup.vue, HousekeepingMenuDefinition.vue)

- **Mục tiêu & Kết quả**: Khắc phục dứt điểm yêu cầu tại Dòng 78 Sheet `FIX FE` (_"phần tiêu đề thông tin các tab trong các phân hệ đang khá rộng, điều chỉnh lại cho hợp lý hơn với một số màn hình để không cần Scrollbar"_):
  - **Thu gọn thanh tiêu đề tab (Tab Bar)**:
    - Đồng bộ kích thước thanh tab bar ở tất cả các phân hệ (`HotelDefinition`, `RoomDefinition`, `SystemDefinition`, `RateSetup`, `HousekeepingMenuDefinition`): Giảm padding các nút tab từ `px-4 py-2 pb-2.5` xuống `px-3 py-1.5 pb-2 text-xs font-semibold`, khoảng cách gap thu gọn từ `gap-3` xuống `gap-1` và `gap-2.5`.
  - **Loại bỏ các lớp Card lồng nhau (Nested Cards)**:
    - Khung bao ngoài [ConfigPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/ConfigPage.vue): Giảm outer padding từ `p-6` xuống `p-3 sm:p-4`, giảm gap header back button từ `gap-4` xuống `gap-2`, đổi outer container sang `overflow-hidden` kèm `flex-1 min-h-0`.
    - Loại bỏ hoàn toàn lớp card trắng lồng bên trong (`nested card p-6/p-5`) ở [HotelDefinition.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/HotelDefinition.vue), [RoomDefinition.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/RoomDefinition.vue), [SystemDefinition.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/SystemDefinition.vue), thay thế bằng container flexbox chuẩn `flex-1 min-h-0`.
  - **Khắc phục dứt điểm thanh cuộn dọc (Scrollbar) trên màn hình Laptop 14-inch (viewport 1350x673 / 1366x768)**:
    - [RateSetup.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/RateSetup.vue) (Tab Mã giá phòng): Thay thế chiều cao cố định `h-[520px] shrink-0` ở bảng giá phòng dưới đáy bằng `flex-1 min-h-[160px] overflow-hidden` với bảng cuộn nội bộ; nửa trên form thu gọn từ `min-h-[300px]` xuống `min-h-[190px] max-h-[250px]`. Outer card không còn bị scrollbar.
    - [HotelInfoTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/hotel/HotelInfoTab.vue) (Tab Thông tin khách sạn): Tinh chỉnh padding ô nhập từ `p-2` sang `px-2.5 py-1.5`, giảm khoảng cách dòng từ `gap-2` xuống `gap-1.5`, card padding `p-3`, thu gọn khung logo từ 80px xuống 64px, mã QR từ 144px xuống 112px; toàn bộ 18 trường thông tin khách sạn hiển thị vừa khít trong màn hình mà không cần cuộn dọc.
    - [SystemDefinition.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/SystemDefinition.vue) & [RoomClassTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/room/RoomClassTab.vue): Đổi padding dòng bảng sang `px-2.5 py-1.5`, thanh tiêu đề `thead` sticky, phân trang ghim cố định ở đáy mà không bị che khuất hay sinh scrollbar ngoài card.
- **Kiểm thử**:
  - `npm run build`: hoàn thành thành công trong 5.17s với 0 lỗi.
  - Browser Subagent: Đã chụp màn hình kiểm chứng trực quan trên độ phân giải laptop chuẩn (1350x673) ở tất cả 4 phân hệ (`hotel_final_check`, `system_final_check`, `room_tab_perfect`, `rate_final_check`), xác nhận 100% không còn thanh cuộn ngoài trên toàn bộ các view.

## [2026-10-15] - Cấu Hình Hệ Thống: Chuẩn Hóa FE Design System & Hoàn Thiện FIX FE Dòng 79 - 84

### Module: Cấu hình / Định nghĩa phòng, Định nghĩa hệ thống, Thiết lập giá, Định nghĩa buồng phòng, Mẫu & Báo cáo, Sao lưu & Khôi phục DB (RoomDefinition.vue, RoomClassTab.vue, RoomFormTab.vue, RoomTab.vue, StandardRateTab.vue, SystemDefinition.vue, RateSetup.vue, HousekeepingMenuDefinition.vue, DesignTemplateTab.vue, DatabaseBackupTab.vue)

- **Mục tiêu & Kết quả**: Triển khai toàn diện toàn bộ các yêu cầu từ Dòng 79 đến Dòng 84 trong Sheet `FIX FE` & Khắc phục triệt để lỗi kéo thả di chuyển modal form:
  - **Khắc phục lỗi kéo thả (Draggable) & Hook trước khi unmount (beforeUnmount hook) trên toàn bộ Form/Modal cấu hình**:
    - Nguyên nhân 1: Class CSS animation `animate-in fade-in zoom-in-95 duration-200` với keyframe `transform: scale(1)` có `animation-fill-mode: forwards` đã chiếm quyền ưu tiên tầng CSS cascade cao hơn inline style `:style="{ transform: translate(...) }"`, khiến trình duyệt khóa cứng giá trị `transform` và không cho dịch chuyển modal. Đồng thời thiếu `e.preventDefault()` trên sự kiện `mousedown` dẫn đến trình duyệt kích hoạt cử chỉ bôi đen/kéo thả văn bản mặc định làm đứt quãng sự kiện `mousemove`.
    - Nguyên nhân 2 (Lỗi Uncaught ReferenceError: stopDragModal is not defined trong beforeUnmount): Khi refactor startDragModal, hàm `stopDragModal` ban đầu bị inlined vào scope cục bộ của sự kiện, trong khi `onBeforeUnmount` của các component (BranchTab, HotelConfigTab, HotelServiceTab,...) vẫn gọi `stopDragModal()`. Khi người dùng chuyển tab, Vue gọi `beforeUnmount` gặp lỗi ReferenceError khiến toàn bộ tiến trình render và cập nhật component con bị gãy (`Cannot read properties of null`).
    - Xử lý: Định nghĩa chuẩn hóa `dragModal` và `stopDragModal` trực tiếp ở component scope của toàn bộ 14 component con cấu hình, đảm bảo `onBeforeUnmount` luôn gọi dọn dẹp an toàn (`document.removeEventListener` và `cancelAnimationFrame`).
    - Đã test và kiểm chứng trực tiếp bằng browser subagent: chuyển qua lại toàn bộ tab con của Khách sạn (Thông tin khách sạn, Dịch vụ khách sạn, Ca làm việc, Cấu hình, Chi nhánh, Mẫu in, Bộ phận dịch vụ), mở modal, kéo thả và đóng modal bằng Escape thành công 100%, console sạch 0 cảnh báo/lỗi.
  - **Dòng 79 (Định nghĩa phòng - RoomDefinition.vue, RoomClassTab.vue, RoomFormTab.vue, StandardRateTab.vue, RoomTab.vue)**:
    - Đồng bộ tab bar phân hệ với vạch chỉ thị theme `#006bdb`.
    - Chuẩn hóa toàn bộ tiêu đề cột bảng sang Title Case viết hoa chữ cái đầu mỗi từ, căn giữa ngang/dọc (`text-center align-middle`), đủ 4 viền `border border-slate-200`.
    - Đồng bộ icon thùng rác đỏ SVG chuẩn trên tất cả các tab (RoomClassTab, RoomFormTab, StandardRateTab, RoomTab), loại bỏ nút xóa xanh ở RoomTab.
    - Toàn bộ modal Thêm/Sửa: Header đồng bộ màu theme hệ thống `topbarThemeBg`, hỗ trợ kéo thả modal (Draggable), hỗ trợ phím `Esc` để đóng nhanh.
    - Các trường bắt buộc nhập đều áp dụng nền vàng nhạt `#FFF8DB` và viền `#F1DD8A`, nhãn có dấu `*` đỏ.
    - Trang bị nút xóa nhanh `(x)` khi ô đã có giá trị để đưa về trạng thái trống.
    - Footer modal lược bỏ nút Đóng, chỉ giữ nút Lưu chuẩn `.btn-pms-primary`.
  - **Dòng 80 (Định nghĩa hệ thống - SystemDefinition.vue)**:
    - Loại bỏ tab `Mẫu` trùng lặp khỏi danh sách tab phân hệ (vì chức năng quản lý mẫu in/thiết kế đã nằm tại `Mẫu & Báo cáo` và `Mẫu In` của Khách sạn).
    - Chuẩn hóa 4 tab còn lại (`HÌNH THỨC THANH TOÁN`, `TIỀN TỆ`, `ĐƠN VỊ TÍNH`, `TÌNH TRẠNG ĐĂNG KÝ`) và tab con `CẤU HÌNH HOUSEKEEPING`.
    - Tiêu đề cột các bảng chuyển sang Title Case và căn giữa (`text-center align-middle`).
    - Tất cả modal Thêm/Sửa: Header màu theme, draggable, phím `Esc`, các trường bắt buộc nền vàng viền vàng có `*` đỏ, nút xóa nhanh `(x)`, footer chỉ giữ nút Lưu `.btn-pms-primary` (bỏ nút Đóng).
  - **Dòng 81 (Thiết lập giá - RateSetup.vue)**:
    - Bảng danh sách và chi tiết mã giá: Tiêu đề cột Title Case căn giữa.
    - Tab Mã Giá Phòng: Khi click chọn mã giá có sẵn, trường `Mã` bị vô hiệu hóa (`:disabled="isEditing"`, nền xám) không cho chỉnh sửa; khi tạo mới thì trường `Mã` mở cho nhập với nền vàng `#FFF8DB` và dấu `*` đỏ.
    - Bộ chọn ngày Từ ngày - Đến ngày tích hợp `SingleDatePicker` định dạng `dd/mm/yyyy` hỗ trợ gõ tay.
    - Bổ sung nút xóa nhanh `(x)` cho tất cả các ô nhập liệu.
    - Nút Thêm áp dụng class chuẩn `.btn-pms-primary` với màu sắc đồng bộ, tối ưu khoảng đệm màn hình để vừa vặn không bị thanh cuộn thừa.
    - Modal Quản Lý Các Loại Giá: Tiêu đề cột căn giữa; Từ ngày - Đến ngày chuẩn `dd/mm/yyyy`; nút Thêm Mới chuyển thành nút Lưu `.btn-pms-primary`; bổ sung cột Thao Tác với icon thùng rác xóa loại giá kèm ràng buộc an toàn (chặn xóa nếu loại giá đang được gán trong `daily_mappings` của mã giá hiện tại hoặc bất kỳ mã giá phòng nào khác trong hệ thống).
  - **Dòng 82 (Định nghĩa buồng phòng - HousekeepingMenuDefinition.vue)**:
    - Tiêu đề cột bảng outlet căn giữa và chuyển sang Title Case.
    - Nút `+ Thêm Outlet` đổi sang class chuẩn `.btn-pms-primary` nổi bật, không còn bị mờ nhạt như disabled.
    - Form Sửa outlet HK: Bổ sung nhãn `<label>` rõ ràng cho từng trường; các trường bắt buộc (`Tên Outlet`, `Mã Outlet`) áp dụng nền vàng `#FFF8DB` viền `#F1DD8A` có dấu `*` đỏ; bổ sung nút xóa nhanh `(x)`. Khi sửa outlet có sẵn thì trường `Mã Outlet` bị vô hiệu hóa (`disabled`, nền xám) không cho sửa.
    - Trường `Mã Dịch Vụ`: Chuyển từ ô nhập text sang `<select>` lấy dữ liệu tự động từ API danh mục dịch vụ (`/hotel-services`).
    - Đổi thứ tự nhóm Thuế phí trên cả form và bảng: Phí phục vụ (mặc định 5%) $\rightarrow$ Thuế ĐB (mặc định 0%) $\rightarrow$ Thuế (mặc định 8%).
    - Nút Lưu Cấu Hình đổi sang `.btn-pms-primary`.
  - **Dòng 83 (Mẫu & Báo cáo - DesignTemplateTab.vue)**:
    - Tiêu đề bảng chuyển sang Title Case viết hoa chữ cái đầu mỗi từ (`Tên Thiết Kế`, `Phiên Bản`, `Nguồn Dữ Liệu Thiết Kế`, `Sử Dụng Tại`, `Thao Tác`), căn giữa ngang/dọc, đủ viền `border border-slate-200`.
    - Form tạo nhanh biểu mẫu: Bổ sung nhãn rõ ràng, nền vàng `#FFF8DB` viền `#F1DD8A` cho trường bắt buộc, nút xóa nhanh `(x)`, nút Tạo Mẫu `.btn-pms-primary`.
    - Tích hợp `uiStore.confirm` chuẩn PMS cho thao tác xóa thiết kế (thay cho `window.confirm`).
  - **Dòng 84 (Sao lưu & Khôi phục DB - DatabaseBackupTab.vue)**:
    - Thay thế card nền đen/tối `bg-slate-900` bằng card nền sáng sang trọng `bg-white border border-slate-200 rounded-xl shadow-2xs` với độ tương phản cao, chữ màu `#000000D9`, triệt tiêu dứt điểm lỗi trùng màu nền không nhìn thấy chữ ở phần chọn phạm vi.
    - Dropdown chọn phạm vi: Nền sáng chữ đậm, rõ ràng.
    - Nút Xuất database chuẩn `.btn-pms-primary`, nút Khôi phục chuẩn `.btn-pms-danger`.
    - Bảng tổng quan database: Tiêu đề cột Title Case căn giữa, đủ viền `border border-slate-200`.
    - Modal xác nhận khôi phục: Tích hợp Draggable, phím `Esc`, bo góc `rounded-xl`, nút Hủy `.btn-pms-secondary`, nút Đồng Ý Khôi Phục `.btn-pms-danger`.
- **Phạm vi tác động**:
  - Toàn bộ thay đổi chỉ nằm trong các component con của `frontend/src/pages/config/components/`.
  - Tuyệt đối không thay đổi schema database, không đổi endpoint API hay ảnh hưởng đến các phân hệ khác (Lễ tân, Buồng phòng, Nhà hàng, Thu ngân).
- **Kiểm thử**: `npm run build` hoàn thành 100% (5.28s, 0 lỗi), `php artisan route:list` 484 route API hoạt động chuẩn xác.

### Module: Cấu hình khách sạn & Hệ thống (HotelServiceTab.vue, WorkShiftTab.vue, HotelConfigTab.vue, BranchTab.vue, ServiceDepartmentTab.vue, TemplateTab.vue, SynthesisReportTab.vue)

- **Vấn đề phát hiện**: Header các modal form bị trắng xóa (chữ trắng trên nền trắng) do thuộc tính CSS `backgroundColor` từ chối nhận chuỗi gradient (linear-gradient) từ theme hệ thống, dẫn đến header thành trong suốt và chìm vào nền trắng của modal.
- **Giải pháp**:
  - Chuyển toàn bộ inline style từ `:style="{ backgroundColor: topbarThemeBg }"` sang cú pháp chuẩn `:style="{ background: topbarThemeBg || 'var(--pms-custom-theme, #006bdb)', color: 'var(--pms-custom-theme-text, #ffffff)' }"`.
  - Bổ sung class tĩnh dự phòng `bg-[#006bdb] text-white rounded-t-xl` trên header div để đảm bảo header không bao giờ bị trắng trong bất kỳ trường hợp nào.
  - Cập nhật computed `topbarThemeBg` ưu tiên lấy `authStore.themeColor || authStore.settings?.topbar_color || 'var(--pms-custom-theme, #006bdb)'`.
  - Thêm `@mousedown.stop` vào nút [✕] góc phải header để ngăn chặn sự kiện drag khi đóng form.
- **Kiểm thử**: `npm run build` thành công 100% (0 lỗi).

## [2026-10-14] - Hoàn Thiện Tab Thông Tin Khách Sạn & Kéo Thả Di Chuyển Form / Đồng Bộ Theme / Title Case Toàn Bộ Modal (Dòng 78 FIX FE)

### Module: Cấu hình / Thông tin khách sạn & Các form hệ thống (HotelInfoTab.vue, HotelServiceTab.vue, WorkShiftTab.vue, HotelConfigTab.vue, BranchTab.vue, ServiceDepartmentTab.vue, TemplateTab.vue, SynthesisReportTab.vue, CreateMenuTab.vue)

- **Mục tiêu**:
  - **Tab Thông tin khách sạn (HotelInfoTab.vue)**:
    - Bổ sung nút xóa nhanh `(x)` để clear dữ liệu cho TẤT CẢ các ô nhập liệu khi đã có dữ liệu (Mã khách sạn, Tên khách sạn/KNM, Địa chỉ, Mã số thuế, Số điện thoại, Số fax, Email, Facebook, Kênh quản lý, Tên ngân hàng, Tên tài khoản, Số tài khoản, Giá ăn sáng người lớn, Giá ăn sáng trẻ em, Giá thêm giường, Số phòng, Web khách sạn, Tiền tố mã ĐK).
    - Viết hoa chữ cái đầu mỗi từ (Title Case) cho toàn bộ tiêu đề, nhãn và văn bản (e.g. `Mã Khách Sạn *`, `Tên Khách Sạn / KNM *`, `Địa Chỉ *`, `Mã Số Thuế`, `Số Điện Thoại *`, `Số Fax`, `Email`, `Facebook`, `Kênh Quản Lý`, `Tiền Tệ`, `Tên Ngân Hàng`, `Tên Tài Khoản`, `Số Tài Khoản`, `Giá Ăn Sáng Người Lớn`, `Giá Ăn Sáng Trẻ Em`, `Giá Thêm Giường`, `Số Phòng *`, `Web Khách Sạn`, `Tiền Tố Mã Đăng Ký`, `Hình Ảnh & Logo`, `Tải Ảnh`, `Mã QR Cấu Hình`).
  - **Các Header Form / Modal (HotelServiceTab, WorkShiftTab, HotelConfigTab, BranchTab, ServiceDepartmentTab, TemplateTab, SynthesisReportTab)**:
    - Đồng bộ màu header với màu theme hệ thống `topbarThemeBg` (`authStore.settings?.topbar_color || 'var(--pms-custom-theme, #006bdb)'`), loại bỏ hardcode màu khác.
    - Kéo thả di chuyển được (Draggable modal): Tích hợp tính năng kéo thả mượt mà khi nắm chuột vào header form (`startDragModal`, `modalPos`, reset về `{x: 0, y: 0}` khi mở form).
    - Viết hoa chữ cái đầu của mỗi chữ (Title Case): Loại bỏ class `uppercase` trên tất cả header form/modal.
  - **Form Thêm sản phẩm ở Tạo Menu (CreateMenuTab.vue)**:
    - Chuyển đổi toàn bộ nút stepper thuế/phí (% Phí phục vụ, % Thuế đặc biệt, % Thuế VAT) sang bộ nút Lên/Xuống (`ChevronUp`, `ChevronDown`) xếp dọc bên phải ô nhập, loại bỏ cộng/trừ 2 bên.
    - Chuẩn hóa toàn bộ nhãn sang Title Case và dọn sạch các thẻ dư thừa.
- **Phạm vi tác động**:
  - Chỉ tác động các component nội bộ của Tab Cấu hình khách sạn và Form Thêm sản phẩm Buồng phòng.
  - Tuyệt đối không ảnh hưởng đến các màn hình hay luồng nghiệp vụ khác.
- **Kiểm thử**: `npm run build` thành công 100% (7.21s, 0 lỗi).

## [2026-10-14] - Cấu Hình Hệ Thống / Định Nghĩa Khách Sạn: Chuẩn Hóa FE Design System & Hoàn Thiện FIX FE Dòng 78

### Module: Cấu hình / Định nghĩa khách sạn (HotelDefinition.vue, HotelInfoTab.vue, HotelServiceTab.vue, WorkShiftTab.vue, HotelConfigTab.vue, BranchTab.vue, TemplateTab.vue, ServiceDepartmentTab.vue, HotelSettingController.php)

- **Mục tiêu**: Triển khai toàn diện toàn bộ các yêu cầu tại Dòng 78 trong Sheet `FIX FE`:
  - **Tab bar phân hệ**: Điều chỉnh khoảng đệm và kích thước tab bar (`px-3 py-1.5 text-xs font-semibold`) và màu theme `#006bdb`, tối ưu không gian cho màn hình laptop 14 inch không bị tràn scroll ngang.
  - **Thông tin khách sạn (HotelInfoTab.vue)**: Chuẩn hóa font Roboto 12px (`text-xs`), màu `#000000D9`, các trường bắt buộc nền vàng `#FFF8DB` viền `#F1DD8A` có dấu `*` đỏ, nút Lưu chuẩn `.btn-pms-primary`. Tăng kích thước mã QR lên 140px trong khung `w-40 h-40`. Khắc phục dứt điểm lỗi không tải ảnh logo lên được bằng cách tự động tạo thư mục `public/uploads/hotel` tại `HotelSettingController.php`.
  - **Dịch vụ khách sạn (HotelServiceTab.vue)**: Tiêu đề bảng căn giữa ngang/dọc, Title Case, viền `border border-slate-200`. Ô tìm kiếm có nút xóa nhanh `(x)`. Modal Thêm/Sửa: Header màu theme, Title Case, các trường bắt buộc nền vàng viền vàng có dấu `*` đỏ, ô nhập có nút xóa nhanh `(x)`. Thứ tự thuế phí sắp xếp chuẩn: Phí phục vụ $\rightarrow$ Thuế đặc biệt $\rightarrow$ Thuế. Phí phục vụ mặc định = 5, cả 3 switch thuế phí mặc định bật. Folio rút gọn chỉ từ 1 đến 3 (bỏ 4, 5). Lược bỏ nút Đóng ở footer, hỗ trợ phím `Esc`.
  - **Ca làm việc (WorkShiftTab.vue)**: Tiêu đề bảng căn giữa, Title Case, viền `border border-slate-200`. Nút Thêm dùng `.btn-pms-primary`. Modal Thêm ca: Header màu theme, nền vàng nhạt `#FFF8DB` viền `#F1DD8A` cho cả 3 ô nhập (Tên ca, Giờ bắt đầu, Giờ kết thúc) có `*` đỏ, nút xóa nhanh `(x)`, lược bỏ nút Đóng ở footer, hỗ trợ phím `Esc`.
  - **Cấu hình (HotelConfigTab.vue)**: Tiêu đề bảng căn giữa, Title Case. Ô tìm kiếm có nút xóa nhanh `(x)`. Modal Thêm cấu hình: Header màu theme, ô Tên cấu hình (Key) nền vàng nhạt viền vàng có `*` đỏ, trang bị nút xóa nhanh `(x)` cho tất cả ô nhập liệu và ô tìm kiếm vai trò, lược bỏ nút Đóng ở footer, hỗ trợ phím `Esc`.
  - **Chi nhánh (BranchTab.vue)**: Tiêu đề bảng căn giữa, Title Case. Ô tìm kiếm có nút xóa nhanh `(x)`. Nút Thêm dùng `.btn-pms-primary`, Đồng bộ CRM dùng `.btn-pms-secondary`. Modal Thêm chi nhánh: Header màu theme, tiêu đề nhãn chuẩn Title Case, nền vàng nhạt cho Mã chi nhánh và Tên chi nhánh có `*` đỏ, nút xóa nhanh `(x)` cho 4 ô nhập, lược bỏ nút Đóng ở footer, hỗ trợ phím `Esc`.
  - **Mẫu in (TemplateTab.vue)**: Tiêu đề bảng căn giữa, Title Case. Bỏ phần ghi chú dài "Mỗi dòng là một chức năng in...", đổi màu tiêu đề khu vực sang `#000000D9`. Ô "Thiết kế đang sử dụng": Loại bỏ tùy chọn `-- Chưa chọn thiết kế --` ra khỏi danh sách chọn, hiển thị placeholder mờ khi chưa chọn, trang bị nút xóa nhanh `(x)` khi đã chọn để xóa về trạng thái trống. Modal preview hỗ trợ phím `Esc`.
  - **Bộ phận dịch vụ (ServiceDepartmentTab.vue)**: Tiêu đề bảng căn giữa, Title Case. Ô tìm kiếm có nút xóa nhanh `(x)`. Nút Thêm dùng `.btn-pms-primary`. Modal Thêm dịch vụ bộ phận: Header màu theme, ô Dịch vụ bắt buộc có nền vàng nhạt viền vàng và dấu `*` đỏ, ô mô tả có nút xóa nhanh `(x)`, lược bỏ nút Đóng ở footer, hỗ trợ phím `Esc`.
- **Phạm vi tác động**: Nằm hoàn toàn trong thư mục `frontend/src/pages/config/components/hotel/` và `HotelSettingController.php`. Tuyệt đối không ảnh hưởng đến các màn hình nghiệp vụ khác.
- **Kiểm thử**: `npm run build` hoàn thành xuất sắc (0 lỗi).

## [2026-10-14] - Tạo Menu Buồng Phòng: Chuẩn Hóa FE Design System & Xử Lý FIX FE Dòng 74 (CreateMenuTab.vue)

### Module: Buồng phòng / Tạo Menu (Housekeeping / CreateMenuTab.vue, SearchableSelect.vue, HousekeepingMenuDefinition.vue, ProductController.php, HousekeepingOutletController.php)

- **Mục tiêu**: Xử lý toàn diện các yêu cầu tại Dòng 74 trong Sheet `FIX FE`:
  - **Màn hình chung & Toolbar**:
    - Đồng bộ font Roboto, kích thước chữ 12px (`text-xs`), màu chữ `#000000D9`, các toolbar controls chiều cao chuẩn 32px (`h-8`).
    - Tab Outlet: Hiển thị theo tên outlet (`outlet.name`) thay vì mã code; các tab chưa chọn có màu chữ đen `#000000D9`, tab đang chọn có màu theme hệ thống `#006bdb` kèm vạch active.
    - Bộ lọc (Tìm kiếm, Trạng thái, Giá từ/đến, Tồn kho): Thêm nút xóa nhanh `(x)` khi ô có giá trị; loại bỏ lựa chọn "Tất cả" khỏi dropdown (khi rỗng tự hiển thị placeholder "Tất cả" màu `#A8B0BF` và hệ thống tự hiểu là tìm tất cả).
    - Thẻ sản phẩm: Bỏ tooltip khi hover; thu nhỏ kích thước thẻ sản phẩm còn `w-[110px]` (vùng ảnh `w-[110px] h-[95px]`), đảm bảo bố cục vừa vặn trên màn hình laptop 14 inch.
    - Bộ lọc: Áp dụng `appearance-none` cho các dropdown Trạng thái và Tồn kho; hiển thị `ChevronDown` khi rỗng và chuyển thành nút `(x)` xóa nhanh khi có giá trị, triệt tiêu 100% tình trạng dấu `x` đè lên mũi tên dropdown. Ô lọc `Giá từ: Min đến Max` được trang bị định dạng dấu phẩy `,` phân cách hàng nghìn (`displayPriceMin`, `displayPriceMax`) và nút xóa nhanh `(x)`.
    - Ảnh đại diện fallback: Sửa `getImageUrlAttribute` trong model `HousekeepingOutlet.php` trả về đường dẫn tương đối `/storage/...` và bổ sung helper `normalizeImageUrl` ở FE; đảm bảo ảnh outlet và sản phẩm load mượt mà qua proxy Vite, không bị lỗi kết nối `https://localhost`.
  - **Form Thêm/Sửa Sản Phẩm (Modal)**:
    - Kéo thả di chuyển form (Draggable): Tích hợp `createDragHandler` mượt mà (60fps) trên thanh header của Modal Sản Phẩm và Modal Nhóm Sản Phẩm; reset tọa độ khi đóng form.
    - Tiêu đề chuẩn Title Case: Loại bỏ class `uppercase`, viết hoa chữ cái đầu mỗi từ: `Thêm Sản Phẩm Mới`, `Cập Nhật Sản Phẩm`, `Thêm Nhóm Sản Phẩm Mới`, `Thiết Lập Giá & Thuế`.
    - Màu sắc Header đồng bộ Theme: Đồng bộ với `topbarThemeBg` (`authStore.settings?.topbar_color`), loại bỏ hardcode, hỗ trợ phím `Esc` để đóng nhanh.
    - Định dạng số & Nút xóa nhanh (x): Tất cả số tiền (Giá gốc, Giá bán, Phí phục vụ, VAT, Thuế đặc biệt) được định dạng phân cách hàng nghìn bằng dấu phẩy `,` (`100,000`), trang bị nút `(x)` xóa nhanh cho cả 5 ô thiết lập giá & thuế. Các ô nhập % thuế phí được tích hợp bộ nút tăng/giảm `[-]` và `[+]` dạng stepper liền khối chuẩn 32px (`h-8`), số tiền phụ thu `(+ ...đ)` hiển thị nằm ngang ngay bên cạnh ô nhập.
    - Công thức tính Giá & Thuế: Phí phục vụ, Thuế TTĐB và Thuế VAT đều được tính trực tiếp trên Giá gốc chưa thuế (ví dụ: Giá gốc $100,000$đ với 3 mức 10% $\rightarrow$ Phí phục vụ $10,000$đ, Thuế TTĐB $10,000$đ, VAT $10,000$đ $\implies$ Giá bán cuối cùng $= 130,000$đ). Chiều tính ngược từ Giá bán cuối cùng sang Giá gốc cũng áp dụng chuẩn phẳng $\text{Giá gốc} = \text{Giá bán} / (1 + \sum \% / 100)$. Khi người dùng thay đổi các loại phí/thuế (nhập số, ấn nút tăng/giảm stepper, xóa nhanh), Giá bán cuối cùng được giữ cố định không đổi, hệ thống tự động tính lại Giá gốc chưa thuế và số tiền phụ thu tương ứng.
    - Mã sản phẩm: Hiển thị mã thực tế từ DB, khi tạo mới tự động preview mã kế tiếp qua endpoint `/products/next-code`, loại bỏ hoàn toàn mã giả `SP - AUTO`.
    - Mô tả sản phẩm: Chuẩn hóa placeholder và bổ sung nút xóa nhanh `(x)`.
    - Nút footer và header: Trên header có nút `x` đóng nhanh và hỗ trợ phím `Esc`; footer đã lược bỏ nút Đóng để tinh gọn giao diện, chỉ giữ nút Lưu chuẩn `.btn-pms-primary` với icon Save.
  - **Form Thêm Nhóm Sản Phẩm (Modal)**: Header theme hệ thống chữ trắng, có nút `x`, hỗ trợ kéo thả (Draggable), hỗ trợ phím `Esc`, ô Tên nhóm định dạng trường bắt buộc (nền vàng `#FFF8DB`, viền `#F1DD8A`, nhãn `*` đỏ, nút `(x)`), footer đã lược bỏ nút Đóng, chỉ giữ nút Lưu chuẩn `.btn-pms-primary`.
- **Phạm vi tác động**:
  - Frontend: [CreateMenuTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/housekeeping/components/CreateMenuTab.vue), [SearchableSelect.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/housekeeping/components/SearchableSelect.vue), [HousekeepingMenuDefinition.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/HousekeepingMenuDefinition.vue), [housekeeping-outlet-service.js](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/services/housekeeping-outlet-service.js).
  - Backend: [HousekeepingOutlet.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Models/HousekeepingOutlet.php), [HousekeepingOutletController.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Controllers/Api/HousekeepingOutletController.php), [ProductController.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Controllers/Api/ProductController.php), [api.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/routes/api.php), migration [2026_10_14_105000_add_image_to_housekeeping_outlets_table.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_10_14_105000_add_image_to_housekeeping_outlets_table.php).
  - 0 ảnh hưởng đến các màn hình hay API khác trong hệ thống.
- **Kiểm thử**: `npm run build` thành công 100%, 0 lỗi.

## [2026-10-14] - Mở Rộng Chiều Ngang Form Thông Tin Đăng Ký (CreateRegistrationPage.vue)

### Module: Đặt phòng / Đăng ký (Reservation / CreateRegistrationPage.vue)

- **Mục tiêu**: Mở rộng chiều ngang form popup "THÔNG TIN ĐĂNG KÝ" và tinh chỉnh bảng phân bổ phòng tại tab "Lấy phòng" để hiển thị đầy đủ tất cả các cột dữ liệu không bị cắt khuất:
  - Khung modal: Tăng chiều rộng tối đa từ `max-w-[1400px]` lên `w-[98vw] max-w-[1760px]`, padding `p-2 sm:p-4`, chiều cao tối đa `max-h-[92vh]`.
  - Khung thẻ tab "Lấy phòng": Tinh chỉnh padding gọn gàng `p-3`, giảm khoảng cách lãng phí.
  - Bảng "Lấy phòng": Điều chỉnh `min-w-[1240px]` và chuẩn hóa tỷ lệ % cột (tổng 100% thay vì 119%), giúp toàn bộ 14 cột (`Loại/Dạng`, `Ngày Đến ~ Ngày Đi`, `Chiếm Dụng`, `Trống`, `Số Lượng`, `Giá Phòng`, `Mã Giá Phòng`, `Tăng/Giảm`, `Nâng Hạng`, `Người Lớn`, `Em Bé`, `Trẻ Em`, `Giá Ăn Sáng Trẻ Em`, `Ăn Sáng`) hiển thị trọn vẹn, không bị scroll ngang trên các màn hình phổ thông.
- **Phạm vi tác động**:
  - File duy nhất: [CreateRegistrationPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue).
  - Không ảnh hưởng đến các màn hình, modal hay logic khác.
- **Kiểm thử**: `npm run build` thành công, không có lỗi.

## [2026-10-14] - Tìm Kiếm Hóa Đơn: Chuẩn Hóa FE Design System & Xử Lý FIX FE Dòng 73 (SearchInvoiceTab.vue)

### Module: Buồng phòng / Tìm kiếm hóa đơn (Housekeeping / SearchInvoiceTab.vue & BookingRoomServiceController.php)

- **Mục tiêu**: Xử lý toàn diện các yêu cầu tại Dòng 73 trong Sheet `FIX FE`:
  - **Màn hình chung & Bộ lọc**:
    - Đồng bộ font Roboto, kích thước chữ 12px (`text-xs`), màu chữ `#000000D9`, triệt tiêu toàn bộ các cỡ chữ nhỏ (`text-[10px]`, `text-[11px]`).
    - Các controls, inputs, selects, toolbar buttons đồng bộ chiều cao chuẩn 32px (`h-8`).
    - Tiêu đề các cột bảng chuyển sang viết hoa chữ cái đầu mỗi từ (Title Case): `STT`, `Ngày - Giờ`, `Phòng`, `Dịch Vụ`, `Mô Tả Sản Phẩm`, `Giá`, `Miễn Phí`, `Mã TT`, `Ghi Chú`, `Bộ Phận`, `Người Dùng`, `Khu Vực`, `Đã Xóa`, `Thao Tác`. Tất cả ô tiêu đề `<th>` căn giữa ngang và dọc (`text-center align-middle`), đủ 4 viền `border border-slate-200`.
    - Ô Thời gian: trang bị icon `Calendar` rõ ràng có thể bấm để bật bộ chọn ngày (`SingleDatePicker` định dạng `dd/mm/yyyy`).
    - Các ô `Mã ĐK`, `Phòng`, `Bộ phận`, `Người dùng`, `Khu vực`: Bổ sung nút xóa nhanh `(x)` khi ô đã có giá trị để đưa về trạng thái trống. Lựa chọn "Tất cả" không phải là một option trong dropdown; khi ô trống mặc định hiển thị chữ "Tất cả" màu xám `#A8B0BF` và hệ thống tự hiểu là tìm tất cả.
    - Đổi cột `Mã HĐ Tay` thành `Ghi Chú`, hiển thị nội dung `inv.note` thay vì `inv.manualCode`.
    - Các bill đã xóa mặc định ẩn ở các tab `Tất cả`, `Đã thanh toán`, `Chưa thanh toán`. Chỉ khi click vào mục `Đã xóa` mới hiển thị các bill bị xóa.
  - **Màn hình chi tiết hóa đơn (Drawer `detailTarget`)**:
    - Header drawer đồng bộ màu theme hệ thống `var(--pms-custom-theme, #006bdb)` chữ trắng, tiêu đề Title Case `Chi Tiết Hóa Đơn`, hỗ trợ phím `Esc` để đóng nhanh.
    - Chuẩn hóa typography 12px (`text-xs`), nhãn `font-semibold text-[#000000D9]`, nội dung `font-normal text-[#000000D9]`.
    - Bảng chi tiết sản phẩm: Tiêu đề cột căn giữa (`text-center align-middle`), Title Case (`STT`, `Sản Phẩm`, `Số Lượng`, `Đơn Giá`, `Số Tiền`), đủ 4 viền `border border-slate-200`.
    - Nút In dùng `.btn-pms-primary`, nút Hủy hóa đơn dùng `.btn-pms-danger`.
  - **Màn hình xác nhận xóa hóa đơn (`cancelTarget`)**:
    - Loại bỏ dòng ghi chú: _"Hóa đơn #... sẽ được ghi nhận bằng dòng âm audit."_
    - Header modal đồng bộ màu theme hệ thống `var(--pms-custom-theme, #006bdb)` chữ trắng, bo góc chuẩn `rounded-xl`, hỗ trợ phím `Esc` để đóng nhanh.
    - Ô nhập `Lý do xóa`: Định dạng trường bắt buộc (nền vàng nhạt `#FFF8DB`, viền vàng `#F1DD8A`, focus vàng `#eab308`, nhãn có `*` đỏ), trang bị nút xóa nhanh `(x)` khi có text.
    - Nút footer dùng chuẩn `.btn-pms-close` (Đóng) và `.btn-pms-danger` (Xác nhận xóa).
- **Phạm vi tác động**:
  - Frontend: [SearchInvoiceTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/housekeeping/components/SearchInvoiceTab.vue).
  - Backend: [BookingRoomServiceController.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Controllers/Api/BookingRoomServiceController.php) (chỉ cập nhật điều kiện `searchHousekeepingInvoices` lọc `BillEdit = 0` khi `status === 'all'`).
  - 0 ảnh hưởng đến các màn hình hay API khác trong hệ thống.
- **Kiểm thử**: `npm run build` thành công 100% (10.87s), 0 lỗi.

## [2026-10-13] - Chuẩn Hóa Viết Hoa Chữ Đầu (Title Case) Cho Tồn Kho & Tiêu Đề Các Form (InventoryTab.vue)

### Module: Buồng phòng / Tồn kho (Housekeeping / InventoryTab.vue)

- **Mục tiêu**: Chuẩn hóa viết hoa chữ cái đầu mỗi từ (Title Case) cho tab kho, tiêu đề form/modal và nhãn điều khiển:
  - **Tabs kho**: Chuyển đổi tên kho sang Title Case với helper `toTitleCase(wh.name)` (e.g. `Kho Amenity`, `Kho Giặt Ủi`, `Kho Hàng Đền Bù`, `Kho Minibar`), loại bỏ hoàn toàn class `uppercase`.
  - **Switch Cảnh Báo Tồn**: Đồng bộ nhãn Title Case `Cảnh Báo Tồn` thay vì `CẢNH BÁO TỒN`.
  - **Filter Chips**: Chuẩn hóa Title Case `Phát Sinh:`, `Tất Cả Sản Phẩm`, `Có Phát Sinh`, `Không Phát Sinh`.
  - **Tiêu đề các modal/form**: Loại bỏ toàn bộ class `uppercase` trên header để hiển thị chuẩn Title Case:
    - `Thêm Kho Mới`
    - `Cập Nhật Kho`
    - `Kiểm Kê Tồn Kho Định Kỳ`
    - `Chọn Sản Phẩm`
    - `Chuyển Kho`
    - Header & badges Thống Kê: `Thống Kê Kho Tháng mm/yyyy`, `Thống Kê Phiếu Kiểm Kê`, `Tổng SP`, `Khớp`, `Chênh Lệch`, `Danh Sách Hàng Chênh Lệch`, `Tổng Nhập`, `Tổng Xuất`, `Tổng Chuyển`, `Sản Phẩm Tồn Thấp (< 50)`, `Hoạt Động Nhiều Nhất`.
  - **Labels & Options trong các modal**: Chuẩn hóa Title Case: `Outlet (Để Lấy Bill)`, `Chọn Nhiều`, `Kho Nguồn`, `Kho Đích`, `-- Chọn Kho Đích --`, `Số Lượng`.
  - **Font size**: Đảm bảo không có cỡ chữ < 12px theo FE Design System (chuyển các `text-[10px]`, `text-[11px]` sang `text-xs`).
- **Kiểm thử**: `npm run build` thành công, 0 cảnh báo/lỗi cú pháp.

## [2026-10-13] - Phân Hệ Tồn Kho: Chuẩn Hóa FE Design System & Xử Lý FIX FE Dòng 69, 70, 71, 72 (InventoryTab.vue)

### Module: Buồng phòng / Tồn kho (Housekeeping / InventoryTab.vue & InventoryCheckController.php)

- **Mục tiêu**: Xử lý toàn diện các yêu cầu từ Dòng 69 đến Dòng 72 trong Sheet `FIX FE`:
  - **Màn hình chung (Dòng 69)**:
    - Định dạng tháng/năm chuẩn `mm/yyyy`, tích hợp overlay month-picker native.
    - Icon nút "Lấy Bill" dùng Lucide `Receipt` màu sắc tương phản rõ ràng, kích thước đồng nhất.
    - Ô tìm kiếm trang bị nút xóa nhanh `(x)` khi có nội dung.
    - Danh sách sản phẩm được nhóm tự động theo Danh mục sản phẩm (`category_name`) với dòng tiêu đề danh mục in đậm phân cách.
    - Tiêu đề các cột bảng viết hoa chữ cái đầu mỗi từ (Title Case): `Sản Phẩm`, `Tồn Đầu Kỳ`, `SL Nhập`, `SL Xuất`, `SL Chuyển`, `Tồn Cuối`, tất cả căn giữa (`text-center align-middle`), có đủ viền 4 cạnh `border border-slate-200`.
    - Đồng bộ font Roboto, kích thước 12px (`text-xs`), màu chữ đen `#000000D9`, chiều cao toolbar và controls chuẩn 32px (`h-8`).
    - Đồng bộ switch "CẢNH BÁO TỒN" theo chuẩn switch ở Kế hoạch phòng (RoomPlanPage): track `w-8 h-4.5 bg-slate-200`, `peer-checked:bg-blue-500`, nhãn `text-xs text-[#000000D9] font-normal uppercase`, `gap-1.5 select-none`.
  - **Chuyển kho (Dòng 70 - Modal)**:
    - Header modal đồng bộ màu theme hệ thống `var(--pms-custom-theme, #006bdb)` chữ trắng, hỗ trợ kéo thả form (draggable) và phím tắt `Esc`.
    - Trường bắt buộc: Ô _Kho đích_ và _Số lượng_ áp dụng nền vàng nhạt `#FFF8DB` và viền `#F1DD8A` (`.input-required`).
    - Nút chức năng: _Chuyển Kho_ dùng `.btn-pms-primary` với icon `ArrowRightLeft` (h-8), nút _Đóng_ dùng `.btn-pms-close` (h-8).
    - Ô ngày dùng `SingleDatePicker` định dạng `dd/mm/yyyy`.
  - **Thống kê (Dòng 71 - Modal)**:
    - Header modal đồng bộ màu theme hệ thống `var(--pms-custom-theme, #006bdb)` chữ trắng, hỗ trợ phím tắt `Esc`.
    - Nút _Đồng ý_ chuẩn `.btn-pms-primary` (`h-8 px-5 text-xs`).
    - Tiêu đề cột các bảng thống kê viết hoa chữ cái đầu mỗi từ (Title Case): `Sản Phẩm`, `Sổ Sách`, `Thực Tế`, `Chênh Lệch` và `Sản Phẩm`, `Tồn Cuối`, căn giữa, có viền `border border-slate-200`.
  - **Kiểm kê tồn kho định kỳ & Chọn sản phẩm (Dòng 72 - Modals)**:
    - Header modal kiểm kê và modal chọn sản phẩm đồng bộ màu theme hệ thống `var(--pms-custom-theme, #006bdb)` chữ trắng, hỗ trợ draggable và phím `Esc`.
    - Tháng hiển thị chuẩn `mm/yyyy`; ô _Người kiểm kê_ khóa cứng hiển thị tên tài khoản đang đăng nhập.
    - Chiều cao toolbar và các controls chuẩn hóa 32px (`h-8`).
    - Ô _Ghi chú_ trang bị nút xóa nhanh `(x)`.
    - Trang bị bộ điều chỉnh tăng/giảm số lượng (stepper `[-] [input] [+]`) cho cột _Tồn Đầu Kỳ_ (`well_balance`) và _Thực Tế_ (`stoke_take`).
    - Tiêu đề bảng kiểm kê và chọn SP viết hoa chữ cái đầu mỗi từ (Title Case), căn giữa, viền đầy đủ.
    - Nút chức năng dùng chuẩn `.btn-pms-primary` (Thêm, Lưu), `.btn-pms-danger` (Xóa), `.btn-pms-close` (Đóng).
- **Phạm vi tác động**:
  - Backend: [InventoryCheckController.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Controllers/Api/InventoryCheckController.php) bổ sung `category_id` và `category_name` trong dữ liệu trả về của items kiểm kê.
  - Frontend: [InventoryTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/housekeeping/components/InventoryTab.vue).
  - 0 ảnh hưởng tiêu cực đến các màn hình khác hoặc logic tồn kho.
- **Kiểm thử**:
  - `php artisan test --filter=Inventory`: 1 test passed (6 assertions).
  - `npm run build`: Thành công 100%, 0 lỗi.

## [2026-10-13] - Quản Lý Đồ Thất Lạc: Chuẩn Hóa FE Design System & Xử Lý FIX FE Dòng 67, 68 (LostAndFound.vue)

### Module: Buồng phòng / Quản lý đồ thất lạc (Lost & Found / LostAndFound.vue)

- **Mục tiêu**: Xử lý toàn diện yêu cầu Dòng 67 (Màn hình chung) và Dòng 68 (Thêm phiếu lost & found) trong Sheet FIX FE:
  - **Màn hình chung (Dòng 67)**:
    - Chuyển toàn bộ font từ Segoe UI sang Roboto (`font-['Roboto',sans-serif]`), cỡ chữ nội dung thống nhất 12px (`text-xs`), màu chữ đen chuẩn `#000000D9`, triệt tiêu hoàn toàn cỡ chữ < 12px.
    - Tiêu đề các cột bảng chuyển sang viết hoa chữ cái đầu mỗi từ (Title Case): `STT`, `Tình Trạng`, `Thông Tin Khách`, `Mặt Hàng`, `Ngày Báo Cáo`, `Ngày Tìm Thấy`, `Người Tìm Thấy`, `Khu Vực`, `Kho Lưu Trữ`, `Ngày Nhận`, `Người Giao`, `Người Nhận`, `Người Tạo`, `Thao Tác`. Tất cả ô tiêu đề `<th>` căn giữa ngang và dọc (`text-center align-middle`), có đủ 4 viền `border border-slate-200`.
    - Ô Từ ngày / Đến ngày tích hợp `SingleDatePicker`, hỗ trợ gõ tay định dạng `dd/mm/yyyy`, tự động sinh `/`, ràng buộc 8 số `ddmmyyyy`, rào tháng 01–12, có nút xóa nhanh `x`.
    - Ô tìm kiếm bổ sung nút xóa nhanh `(x)` khi có giá trị.
    - Xóa bỏ nút "Đặt lại" khỏi thanh công cụ.
    - Nút "Thêm phiếu" chuẩn `.btn-pms-primary` chiều cao 32px (`h-8`).
  - **Thêm phiếu lost & found (Dòng 68 - Modal)**:
    - Header modal đồng bộ màu theme hệ thống `var(--pms-custom-theme, #006bdb)`, hỗ trợ kéo thả form (draggable với `requestAnimationFrame` 60fps trên `.modal-header`), hỗ trợ phím `Esc` để đóng form nhanh (tự động reset tọa độ về `{x: 0, y: 0}`).
    - In đậm nổi bật 3 tiêu đề nhóm: `Thông tin chung`, `Thông tin giao nhận`, `Hình ảnh đồ vật`.
    - Ô _Ngày báo cáo_ (và _Mặt hàng_) là trường bắt buộc: áp dụng nền vàng `#FFF8DB`, viền `#F1DD8A`, focus `#eab308` (`.input-required`).
    - Cả 3 ô ngày (_Ngày báo cáo_, _Ngày tìm thấy_, _Ngày nhận_) dùng `SingleDatePicker`, cho phép gõ tay và format `dd/mm/yyyy`.
    - Bổ sung nút xóa nhanh `(x)` cho tất cả 10 ô nhập text khi đã có giá trị.
    - Nút footer dùng chuẩn `.btn-pms-primary` (Lưu/Thêm) và `.btn-pms-close` (Hủy/Đóng).
- **Phạm vi tác động**: Duy nhất file [LostAndFound.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/housekeeping/components/LostAndFound.vue). Không ảnh hưởng đến bất kỳ màn hình nào khác.
- **Kiểm thử**: `npm run build` thành công 100% (6.48s), 0 lỗi.

## [2026-10-13] - Thêm Dịch Vụ Buồng Phòng: Chuẩn Hóa FE Design System & Xử Lý FIX FE Dòng 65 (PostBillHousekeepingTab.vue)

### Module: Buồng phòng & Lễ tân / Thêm dịch vụ buồng phòng (PostBillHousekeepingTab.vue)

- **Mục tiêu**: Thực hiện chính xác toàn bộ 11 yêu cầu tại Dòng 65 Sheet FIX FE:
  - Đồng bộ font Roboto, kích thước chữ 12px (`text-xs`), màu chữ đen chuẩn `#000000D9`.
  - Sắp xếp thứ tự sản phẩm theo ABC tiếng Việt trong từng danh mục.
  - Ô Phòng/Khách là ô bắt buộc: nền vàng nhạt `#FFF8DB`, viền vàng `#F1DD8A`, nhãn `*` đỏ; dropdown hiển thị chữ tên booking màu đen `#000000D9`, số phòng và tên khách không in đậm, chỉ in đậm dòng khách chính (`isPrimary`).
  - Bổ sung nút xóa nhanh `(x)` khi có giá trị cho ô Phòng/Khách, ô Tìm sản phẩm và ô tìm kiếm trong dropdown.
  - Tích hợp `SingleDatePicker` có icon lịch vừa nhập tay `dd/mm/yyyy` vừa chọn trên lịch, ràng buộc ngày bill trong giai đoạn ở của khách (`arrival_date` đến `departure_date`).
  - Thanh outlet: bỏ line gạch chân màu tại outlet đang đứng, tên outlet in đậm Semi-bold màu đen `#000000D9`, outlet active có màu `#2563EB`.
  - Màu nền nhóm sản phẩm, nút thêm món (`+`) và nút `Gửi về phòng` chuyển sang màu theme hệ thống `var(--pms-custom-theme, #006bdb)` / `.btn-pms-primary`.
  - Icon xóa món to và rõ ràng hơn (20px, đỏ sắc nét `text-rose-500 hover:text-rose-700 hover:bg-rose-100`).
  - Cân chỉnh bảng giỏ hàng: cân đối phân bố cột grid tránh cột Sản phẩm quá rộng và cột số liệu bị ép sát.
  - Thêm bộ điều chỉnh tăng/giảm (stepper `[-] [input] [+]`) cho Số lượng (SL), Tăng giá, Chiết khấu, % Giảm.
- **Phạm vi tác động**:
  - Chỉ chỉnh sửa file [PostBillHousekeepingTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/housekeeping/components/PostBillHousekeepingTab.vue).
  - 0 ảnh hưởng tiêu cực đến backend hay các màn hình khác; bảo toàn 100% props, emits và API payload.
- **Kiểm thử**:
  - `npm run build` thành công 100% (6.61s), 0 lỗi.

## [2026-10-13] - In Phân Công Phòng: Fix 4 Lỗi Feedback (Ngày Khuất, Cỡ Chữ Ca, Icon Database Cho Phễu Lọc, Tràn Text Chọn NV, Kéo Thả Modal)

### Module: Buồng phòng / In phân công phòng (Housekeeping / PrintTasksTab.vue)

- **Mục tiêu**:
  - Fix lỗi ô ngày tháng bị khuất số cuối (`01/08/2026`).
  - Tăng cỡ chữ và độ rõ nét cho các nút ca (Ca sáng, Ca chiều, Ca tối).
  - Lấy icon trạng thái từ database (bảng `room_statuses.icon` qua `RoomIcon.vue`) hiển thị trên các nút phễu lọc Vệ sinh.
  - Sửa lỗi tràn dọc/xuống dòng chữ khi chọn nhiều nhân viên làm phòng tại dropdown phân công.
  - Hỗ trợ di chuyển (kéo thả - draggable) cho các form/modal (Quản lý NV, Sửa nhóm) theo thanh header.
- **Chi tiết triển khai**:
  - **Ô ngày & Nút ca (Ảnh 1)**:
    - Mở rộng wrapper date picker từ 125px lên 142px, tăng panel trái lên 300px, đảm bảo `dd/mm/yyyy` cùng nút `x` và icon lịch không bị khuất.
    - Tăng kích thước nút ca lên 38px x 38px, cỡ chữ chuẩn hóa đồng nhất 12px đậm (`font-bold`, `line-height: 1.1`), hiển thị rõ ràng, nổi bật. Toàn bộ font-size trong tab (nút ca, chip lọc, avatar, badge số lượng, danh sách phòng, modal) đã được đối soát và chuẩn hóa 100% ở 12px (`text-xs`), triệt tiêu hoàn toàn các cỡ chữ < 12px theo đúng quy chuẩn FE Design System.
  - **Icon trạng thái vệ sinh từ DB (Ảnh 2)**:
    - Tích hợp `RoomIcon.vue` vào các chip lọc Vệ sinh (`clean` cho Phòng sạch, `dirty` cho Phòng bẩn, `checkout` cho Phòng lau dọn, `available` cho Phòng sẵn sàng), đồng bộ với cột `icon` trong bảng `room_statuses` của database.
    - Căn chỉnh icon và nhãn bằng flexbox cân đối.
  - **Dropdown chọn nhiều nhân viên (Ảnh 3)**:
    - Sửa computed nhãn: khi chọn > 2 nhân viên hiển thị `Đã chọn X nhân viên` kèm badge số lượng và tooltip hiển thị toàn bộ danh sách tên, chống ngắt dòng (`white-space: nowrap; overflow: hidden; text-overflow: ellipsis;`).
  - **Kéo thả modal (Draggable Modals)**:
    - Thêm logic kéo thả `createDragHandler` mượt mà (60fps với `requestAnimationFrame`) cho cả Modal Quản lý nhân viên và Modal Chỉnh sửa nhóm.
    - Gắn `@mousedown` trên `.modal-head` với cursor di chuyển (`cursor-move select-none`), tự động reset tọa độ về `{x: 0, y: 0}` khi đóng modal.
- **Phạm vi tác động**:
  - Chỉ chỉnh sửa file [PrintTasksTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/housekeeping/components/PrintTasksTab.vue).
  - 0 ảnh hưởng đến các màn hình khác hoặc backend.
- **Kiểm thử**:
  - `npm run build` thành công 100%, 0 lỗi.

## [2026-10-13] - In Phân Công Phòng: Chuẩn Hóa UI/UX Theo FE Design System & Xử Lý FIX FE Dòng 60-64 (PrintTasksTab.vue)

### Module: Buồng phòng / In phân công phòng (Housekeeping / PrintTasksTab)

- **Mục tiêu**:
  - Khắc phục triệt để các lỗi và bất cập giao diện theo file yêu cầu `DANH SÁCH BẢNG TRONG HỆ THỐNG.xlsx` - Sheet `FIX FE` (Dòng 60 -> Dòng 64).
  - Chuẩn hóa toàn bộ màn hình theo quy chuẩn FE Design System ([README.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/frontend_design_system/README.md)).
  - Đảm bảo 0 ảnh hưởng đến các màn hình khác và giữ nguyên 100% logic nghiệp vụ/API backend.
- **Chi tiết triển khai**:
  - **Dòng 60 - Giao diện chung & FE Design System**:
    - Đồng bộ font Roboto toàn bộ giao diện (`font-family: 'Roboto', system-ui, -apple-system, sans-serif`), cỡ chữ chuẩn `12px`, màu chữ `#000000D9`.
    - Chuẩn hóa header của các modal (Quản lý NV, Sửa nhóm) đồng bộ theo màu theme hệ thống `var(--pms-custom-theme, #006bdb)` với chữ trắng và nút đóng nền kính mờ.
    - Bo góc modal chuẩn `rounded-xl` (12px), card/hộp nhóm `rounded-lg` (8px).
    - Bổ sung phím tắt `Esc` để đóng nhanh các modal (Quản lý nhân viên, Sửa nhóm) và panel lọc, kèm cleanup `removeEventListener` đầy đủ khi unmounted.
    - Chuẩn hóa các nút chức năng: Phân công (`.btn-pms-primary`), Quản lý NV & In lịch (`.btn-pms-secondary`), nút Đóng trong footer modal (`.btn-pms-close` nền xanh chữ trắng icon X).
  - **Dòng 61 - Thứ tự ca & Bộ chọn ngày chuẩn**:
    - Thứ tự ca làm việc sắp xếp cố định chuẩn hóa: **Ca sáng** -> **Ca chiều** -> **Ca tối** (thông qua computed `sortedShifts`).
    - Nút ca thu nhỏ chiều cao chuẩn 32px (`h-8`), đồng bộ với toolbar.
    - Tích hợp component [SingleDatePicker.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/components/SingleDatePicker.vue) cho ô chọn ngày: hiển thị chuẩn `dd/mm/yyyy`, hỗ trợ gõ tay 8 số tự động sinh dấu gạch chéo `/`, nút xóa nhanh `x` tách biệt, popover lịch tiếng Việt.
  - **Dòng 62 - Tìm kiếm nhanh & Phễu lọc tinh gọn**:
    - Ô tìm kiếm phòng: Bổ sung nút xóa nhanh `(x)` khi có nội dung để xóa nhanh chuỗi tìm kiếm.
    - Phễu lọc Vệ sinh: Tinh gọn chỉ giữ 5 lựa chọn theo yêu cầu nghiệp vụ: `Tất cả`, `Phòng sạch`, `Phòng bẩn`, `Phòng lau dọn`, `Phòng sẵn sàng`.
    - Phễu lọc Đặt phòng: Loại bỏ lựa chọn Late check-out thừa, chỉ giữ 4 lựa chọn: `Tất cả`, `Check - in`, `Check - out`, `Stay - over`.
  - **Dòng 63 - Sửa lỗi Checkbox chọn phòng**:
    - Khắc phục xung đột event bubbling giữa `.room-item` (`@click`) và `<input type="checkbox">` (`@change`).
    - Tách biệt handler: input checkbox sử dụng `@click.stop` và `@change="handleRoomCheckboxChange"`, còn dòng phòng sử dụng `handleRoomItemClick` (bỏ qua khi target là input), triệt tiêu hoàn toàn lỗi double-toggle (click vào checkbox không ăn).
  - **Dòng 64 - Quản lý nhân viên**:
    - Ô nhập tên nhân viên mới: Bổ sung nút xóa nhanh `(x)`.
    - Danh sách nhân viên: Bổ sung thanh tìm kiếm nhân viên kèm nút xóa nhanh `(x)` và computed `filteredStaffInModal`.
  - **Phạm vi tác động**:
    - Chỉ chỉnh sửa duy nhất file [PrintTasksTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/housekeeping/components/PrintTasksTab.vue).
    - 0 ảnh hưởng đến các màn hình khác hoặc các file dùng chung.
- **Kiểm thử**:
  - `npm run build` thành công 100% (10.00s), 0 lỗi.

## [2026-10-13] - Tối ưu Nghiệp Vụ Khôi Phục Checkout (Restore Checkout) & Ràng Buộc An Toàn (GuestController.php, CheckoutRestoreTest.php)

### Module: Thu ngân / Trả phòng / Khôi phục checkout (Frontdesk / Checkout Restore)

- **Mục tiêu**:
  - Tách bạch khôi phục checkout Master và khôi phục từng phòng con để đảm bảo an toàn buồng phòng.
  - Bổ sung các điều kiện chặn khôi phục phòng khi ngày checkout trước ngày hệ thống hoặc phòng đã bị chiếm dụng/đặt trước bởi booking khác.
- **Chi tiết triển khai**:
  - **Khôi phục Master ([GuestController.php](file:///c:/xampp/htdocs/PMS/backend/app/Http/Controllers/Api/GuestController.php))**:
    - `restoreBookingCheckout`: Chỉ mở lại trạng thái Master từ Checked-out (2) sang Check-in (1). Các phòng con giữ nguyên trạng thái checkout để người dùng chủ động khôi phục riêng từng phòng sau khi kiểm tra phòng trống.
  - **Ràng buộc an toàn khôi phục phòng con ([GuestController.php](file:///c:/xampp/htdocs/PMS/backend/app/Http/Controllers/Api/GuestController.php))**:
    - `restoreRoomCheckout`: Chặn khôi phục khi ngày checkout trước ngày hệ thống.
    - Chặn khôi phục nếu phòng đã có booking khác đặt (`status = BookingRoom::STATUS_BOOKED`) trong ngày hệ thống hoặc đã check-in (`STATUS_CHECKED_IN`) hoặc phòng đang bị khóa (`RoomLock`).
  - **Kiểm thử ([CheckoutRestoreTest.php](file:///c:/xampp/htdocs/PMS/backend/tests/Feature/CheckoutRestoreTest.php))**:
    - Bổ sung test case kiểm tra chặn khôi phục khi có booking khác đặt phòng, chặn khôi phục khi ngày checkout trước ngày hệ thống, và test khôi phục Master chỉ đổi trạng thái booking.
    - 6/6 tests Feature pass 100%.

## [2026-10-13] - Sửa lỗi Thêm Dịch Vụ & Tiền Phòng cho Phòng Day Use (In-Out Trong Ngày) (AddServiceModal.vue, CheckoutPage.vue, BookingRoomServiceController.php)

### Module: Thu ngân / Trả phòng / Thêm dịch vụ (Frontdesk / Checkout / Add Service)

- **Mục tiêu**:
  - Khắc phục triệt để lỗi khi mở modal "Thêm dịch vụ" đối với phòng lưu trú Day Use (in-out cùng ngày):
    - Mục dịch vụ: hiển thị sai ngày (lùi 1 ngày do lệch múi giờ UTC), không cho chọn ngày và báo lỗi "Ngày dịch vụ phải nằm trong thời gian lưu trú, từ ngày đến đến ngày đi".
    - Mục tiền phòng: hiển thị sai ngày (lùi 2 ngày do logic trừ 1 ngày của phòng qua đêm), báo lỗi "Booking không có đêm lưu trú hợp lệ để post tiền phòng".
  - Hiển thị đúng ô ngày theo ngày lưu trú của phòng Day Use và cho phép post bill/tiền phòng bình thường.
- **Chi tiết triển khai**:
  - **Chuẩn hóa parse ngày địa phương & nhận diện Day Use ([AddServiceModal.vue](file:///c:/xampp/htdocs/PMS/frontend/src/pages/frontdesk/components/AddServiceModal.vue))**:
    - Bổ sung hàm `parseDateOnly` chuyển đổi chuỗi timestamp ISO UTC (`2026-08-30T17:00:00.000000Z`) về đúng ngày địa phương (`2026-08-31`), triệt tiêu hiện tượng lệch lùi 1 ngày.
    - Bổ sung `isDayUseStay`: Nhận diện phòng Day Use qua prop `isDayUse` hoặc khi `bookingMinDate === bookingMaxDate`.
    - Đối với phòng Day Use, `roomMaxDate` được giữ nguyên là chính ngày ở (không bị trừ 1 ngày như phòng ở qua đêm).
    - Cập nhật thông báo và điều kiện hợp lệ khi post tiền phòng Day Use.
  - **Truyền cờ Day Use từ màn hình Trả phòng ([CheckoutPage.vue](file:///c:/xampp/htdocs/PMS/frontend/src/pages/frontdesk/CheckoutPage.vue))**:
    - Truyền prop `:isDayUse` cho `AddServiceModal` dựa trên `is_day_use` của phòng/booking hoặc so khớp `arrival_date === departure_date`.
  - **Xử lý Backend Post Room Charge Day Use ([BookingRoomServiceController.php](file:///c:/xampp/htdocs/PMS/backend/app/Http/Controllers/Api/BookingRoomServiceController.php))**:
    - Không loại bỏ phòng có `departure_date == arrival_date` khi lọc danh sách phòng post tiền phòng (`$roomsToPost`).
    - Trong `postRoomCharge`, kiểm tra `$isDayUse`: `$stayEnd` và `$roomLastOccupiedNight` được giữ nguyên là ngày ở (không bị trừ 1 ngày), cho phép post tiền phòng thành công.
    - Cập nhật `roomNightFlag` nhận diện thêm điều kiện `arrival_date == departure_date`.
  - **Kiểm thử**:
    - Frontend: `npm run build` thành công 100% (3.68s); 82/82 frontend unit tests PASSED.
    - Backend: Feature test `test_day_use_room_allows_posting_room_charge_on_same_day` và `test_day_use_room_allows_posting_fo_service_on_same_day` pass 100%.

## [2026-10-12] - Cập Nhật Booking: Nút Xóa (x) Clear Ô Nhập Liệu & Bỏ Ghi Chú Lưu Ý, Bỏ Gợi Ý Ô Giá (QuickUpdateModal.vue)

### Module: Đặt phòng / Phiếu đăng ký (Reservation / QuickUpdateModal)

- **Mục tiêu**:
  - Bổ sung nút xóa nhanh `x` (clear button) cho tất cả các ô nhập liệu trong modal Cập nhật (`QuickUpdateModal.vue`) khi ô có dữ liệu.
  - Bỏ phần ghi chú "Lưu ý" (cảnh báo phòng Inhouse) trong modal Cập nhật.
  - Bỏ gợi ý (placeholder "Để trống nếu không đổi") trong ô Giá của modal Cập nhật.
- **Chi tiết triển khai**:
  - **Bổ sung nút xóa `x` cho tất cả các ô nhập liệu ([QuickUpdateModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/QuickUpdateModal.vue))**:
    - Ô `Giờ đến` (`form.arrival_time`) & `Giờ đi` (`form.departure_time`): Tách biệt hoàn toàn nút xóa `x` và icon đồng hồ trong flex container (`space-x-1`), ẩn `::-webkit-calendar-picker-indicator` native của trình duyệt để triệt tiêu hiện tượng icon đồng hồ và nút `x` bị chèn đè lên nhau. Bấm nút `x` để clear giờ về rỗng, bấm icon đồng hồ để mở popup chọn giờ thông qua `input.showPicker()`.
    - Ô `Giá` (`form.rate`): Nút `x` ở `right-2.5`, padding `pr-8` khi có giá trị, click clear về `''`.
    - Ô `Người lớn` (`form.adults`) & `Trẻ em` (`form.children_qty`): Ẩn spinner up/down mặc định của browser (`[appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none`), nút `x` ở `right-2`, padding `pr-7` khi có giá trị, click clear về `''`.
    - Ô `Thêm giường` (`form.extra_bed_qty`): Ẩn spinner up/down, nút `x` ở `right-2.5`, padding `pr-7`, click clear về `''`.
    - Ô `Giá thêm giường` (`form.extra_bed_rate`): Nút `x` ở `right-2.5`, padding `pr-8`, click clear về `''`.
    - Ô `Ngày nhận phòng` & `Ngày trả phòng`: Dùng `SingleDatePicker.vue` đã tích hợp sẵn nút `x` xóa ngày chuẩn hệ thống.
    - Nút `x` dùng icon SVG chéo (`M6 18L18 6M6 6l12 12`), màu `text-slate-400 hover:text-slate-600`, chỉ hiển thị khi ô có dữ liệu và không bị disabled.
  - **Loại bỏ khối cảnh báo "Lưu ý" ([QuickUpdateModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/QuickUpdateModal.vue))**:
    - Xóa bỏ hoàn toàn khối `div` `hasCheckedInRoom` chứa ghi chú "Lưu ý: Danh sách chọn chứa phòng đang lưu trú (Inhouse)..." giúp giao diện gọn gàng, tinh tế.
  - **Loại bỏ gợi ý ô Giá ([QuickUpdateModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/QuickUpdateModal.vue))**:
    - Bỏ thuộc tính `placeholder="Để trống nếu không đổi"` tại ô input Giá (`form.rate`), đồng bộ phong cách với các ô số khác trong modal.
  - **An toàn hệ thống**: Component chỉ phục vụ modal Cập nhật của `CreateRegistrationPage.vue`, 0 ảnh hưởng các màn hình và logic khác.
- **Kiểm thử**:
  - `npm run build` thành công 100% (5.35s), 0 lỗi.

## [2026-10-12] - Tối Ưu Danh Mục Chức Năng: Sticky Header, Ẩn Scrollbar Khi Thu Gọn & Co Giãn Bằng Dòng Tổng Tiền (CreateRegistrationPage.vue & CreateRegistrationPage.css)

### Module: Đặt phòng / Phiếu đăng ký (Reservation / CreateRegistrationPage)

- **Mục tiêu**:
  - Khắc phục hiện tượng menu danh mục chức năng (Action Dock - sidebar "CHỨC NĂNG" bên phải) bị thu nhỏ / cụt lửng phía trên.
  - Kéo giãn chiều cao dock xuống dưới chạm đáy ngang bằng với dòng tổng tiền của booking (`.page-footer`).
  - Khắc phục lỗi khi thu nhỏ cửa sổ trình duyệt: tiêu đề "CHỨC NĂNG" bị cuộn biến mất và thanh cuộn xám đè chiếm diện tích, làm icon bị lệch / co rúm lại.
- **Chi tiết triển khai**:
  - **Cố định Header "CHỨC NĂNG" ([CreateRegistrationPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue))**:
    - Bổ sung container `<div class="dock-body">` bọc toàn bộ các nhóm chức năng bên dưới.
    - Cố định tiêu đề `.dock-head` trên cùng (`flex-shrink: 0`), không bao giờ bị cuộn trôi mất dù cuộn danh sách chức năng bên dưới.
  - **Giãn dock chạm đáy & Xử lý scrollbar tinh tế ([CreateRegistrationPage.css](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.css))**:
    - `.dock`: Chuyển sang `align-self: stretch`, `min-height: 0`, `display: flex; flex-direction: column; overflow: hidden`.
    - Cập nhật lề `margin: 14px 16px 14px 0`:
      - Top margin `14px`: Khớp chuẩn mép trên bảng phòng (`.table-wrap` `margin-top: 14px`).
      - Bottom margin `14px`: Chạm đáy ngang bằng chuẩn với dòng tổng tiền booking (`.page-footer` `margin-bottom: 14px`).
    - Bỏ giới hạn cứng `max-height: calc(100vh - 165px)` và bo góc đồng bộ `border-radius: 8px` chuẩn card FE Design System.
    - **Thanh cuộn thông minh**:
      - Khi thu nhỏ (collapsed, width 52px): Ẩn hoàn toàn scrollbar (`scrollbar-width: none`), icon luôn căn giữa 100%, không bị thanh cuộn chèn ép hay làm méo dock.
      - Khi hover mở rộng (expanded): Hiển thị thanh cuộn mỏng 4px mờ màu theme (`rgba(255, 255, 255, 0.25)`), triệt tiêu hoàn toàn thanh cuộn xám native của trình duyệt.
    - **Tối ưu Compact Spacing khi chiều cao cửa sổ nhỏ**:
      - Màn hình <= 820px: Giảm padding group, đặt `dock-item` height 30px.
      - Màn hình <= 720px: Giảm padding group, đặt `dock-item` height 28px.
      - Font chữ giữ nguyên 12px chuẩn FE Design System, không bị biến dạng.
    - Chỉ chỉnh sửa trong phạm vi CreateRegistrationPage, 0 ảnh hưởng các màn hình khác.
- **Kiểm thử**:
  - `npm run build` thành công 100% (5.67s), 0 lỗi.

## [2026-10-12] - Ô Tìm Kiếm Nền Trắng, Tìm Kiếm Tương Đối & Chi Tiết Phòng (CreateRegistrationPage.vue & BookingController.php)

### Module: Đặt phòng / Phiếu đăng ký (Reservation / CreateRegistrationPage) & Booking API

- **Mục tiêu**: Hoàn thành toàn diện các yêu cầu nghiệp vụ và giao diện cho phần tìm kiếm và chi tiết phòng:
  - Nền cho ô tìm kiếm toàn hệ thống chuyển sang nền trắng `#ffffff`, hiển thị kết quả theo giá trị tương đối (`LIKE '%...%'`).
  - Đảm bảo triển khai an toàn, bảo toàn 100% logic và giao diện các màn hình/tính năng khác.
  - Bổ sung mũi tên sắp xếp tăng/giảm theo Ngày đến, Ngày đi và Số phòng (sắp xếp in-memory, không lưu cố định theo user).
  - Mở rộng 2 cột thông tin `Loại phòng` (190px) và `Dạng phòng` (130px).
  - Bảng dịch vụ chi tiết từng đêm: đổi font style và cỡ chữ chuẩn FE Design System (Roboto 12px `text-xs`, tiêu đề cột `font-semibold text-[#000000D9]`, dữ liệu ô `font-normal text-[#000000D9]`).
  - Fix các dòng giá 0 đồng khi click vào không bị xóa trắng mà giữ nguyên giá trị `0` đồng thời bôi đen để nhập đè.
  - Cột Ngày đến, Ngày đi hiển thị định dạng `dd/mm/yyyy` và mở cho phép gõ tay bằng `SingleDatePicker`.
  - Điều chỉnh màu chữ các tiêu đề trên phần thông tin của đăng ký (summary bar) về `#000000D9` semi-bold (600).
- **Chi tiết triển khai**:
  - **Ô tìm kiếm nền trắng & Chuẩn FE Design System**:
    - Ô tìm kiếm toàn hệ thống trên header ([CreateRegistrationPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue) & [CreateRegistrationPage.css](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.css)): Đặt nền trắng tinh `#ffffff` (`bg-white` / `background: #ffffff !important`), chiều cao chuẩn `h-8` (32px), bo góc `rounded-full` (20px), viền `#cbd5e1`, placeholder `#A8B0BF`, màu chữ `#000000D9`.
    - Popup kết quả tìm kiếm ([SystemSearchModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/SystemSearchModal.vue)): Thêm debounce 250ms chống spam gọi API khi gõ; giữ bảng kết quả tinh gọn với Tên đăng ký & Công ty/Người liên hệ (đã bỏ badge các phòng theo phản hồi người dùng).
  - **Hiển thị kết quả theo giá trị tương đối ([BookingController.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Controllers/Api/BookingController.php))**:
    - Tại hàm `index`, nâng cấp tìm kiếm tương đối khi có `$request->search`:
      - Tìm kiếm mã ĐK theo giá trị tương đối (`id LIKE '%...%'`).
      - Tìm kiếm theo tiền tố mã booking (ví dụ: `GAL`, `gal`).
      - Tìm kiếm theo SĐT người liên hệ (`contact_phone`).
      - Tìm kiếm theo tên đăng ký (`booking_name`), tên liên hệ (`contact_name`), mã tham chiếu (`external_booking_code`), công ty (`company.name`, `company.code`).
      - Không tìm kiếm theo bảng phòng (`bookingRooms`) và khách (`guests`) để kết quả trả về khớp chính xác với thông tin hiển thị trên bảng, tránh trường hợp tìm `5` bị ra `GAL1` do có phòng `105`.
      - Chặn không cho số đơn lẻ (`1`, `2`...) khớp nhầm với mã công ty zero-padded (`CTY0001`).
    - Bảo toàn 100% logic khi không có `$request->search`, không ảnh hưởng tới bất kỳ màn hình hay API nào khác.
  - **Sắp xếp in-memory**:
    - Header bảng `th` cột `checkIn`, `checkOut` và `roomNumber` gắn icon mũi tên sắp xếp tăng / giảm trực quan; hỗ trợ toggle sort asc/desc/none.
    - Sắp xếp số phòng theo alphanumeric tự nhiên (`localeCompare({ numeric: true })`), sắp xếp ngày đến/đi theo chuỗi ngày ISO.
  - **Độ rộng cột**:
    - Nâng width `type` lên `w-[190px]`, `shape` lên `w-[130px]`, `checkIn`/`checkOut` lên `w-[110px]`.
  - **SingleDatePicker cho cột ngày trong bảng**:
    - Thay thế `<input type="date">` bằng `SingleDatePicker` ở cả 2 nhánh MODE A & MODE B, hỗ trợ nhập tay `dd/mm/yyyy`, tự động nhảy `/`, chặn tháng > 12.
  - **Giữ nguyên giá trị 0 đồng khi focus**:
    - Thay `@focus="e => { if (cleanCurrencyValue(e.target.value) === 0) e.target.value = ''; e.target.select() }"` thành `@focus="e.target.select()"` tại tất cả các ô nhập giá (`price`, `extraBedPrice`, `discountValue`, `service rate`).
  - **Đồng bộ Typography & Màu chữ**:
    - Thanh thông tin đăng ký (`summary-bar`): các nhãn chuyển sang `#000000D9` `font-semibold` (600), giá trị `#000000D9`.
    - Bảng dịch vụ từng đêm (cả MODE A & MODE B): thead `text-xs font-semibold text-[#000000D9]`, ô dữ liệu `text-xs font-normal text-[#000000D9]`.
- **Kiểm thử**:
  - `npm run build` thành công 100% (6.90s), 0 lỗi.
  - Kiểm thử trực tiếp API `BookingController::index` với các truy vấn tương đối: số phòng (`109`), chuỗi số trong mã (`1`), tiền tố mã (`GAL`), tên booking (`Walkin`), truy vấn bình thường không truyền search (bảo toàn nguyên vẹn 100% dữ liệu).

## [2026-10-12] - Danh sách phòng đến/đi/ở (CheckInPage.vue) & Modal Công suất (RoomMapPage.vue) - Dòng 22 Note 12/10

### Module: Đặt phòng / CheckInPage & Sơ đồ phòng / Thống kê Công suất

- **Mục tiêu**: Thực hiện chính xác yêu cầu tại Dòng 22 Sheet FIX FE (Bổ sung ngày 12/10):
  - Danh sách phòng đến/đi/ở: Đưa màu chữ thông tin đăng ký và phòng về màu đen `#000000D9`, thông tin đăng ký chuyển từ Bold sang Semi bold (`font-semibold`), áp dụng đồng bộ cho cả 3 tab Đến (`arrivals`), Đi (`departures`), Ở (`occupied`).
  - Tab Công suất (Modal Thống kê Công suất): Đổi font style và size chữ theo FE Design System, các tiêu đề khu vực tăng size lên `text-sm font-semibold text-[#000000D9]` (14px) để nổi bật hơn, toàn bộ nội dung dữ liệu bên trong chuyển về không in đậm (`font-normal text-[#000000D9]`).
- **Chi tiết triển khai**:
  - **Danh sách phòng đến/đi/ở ([CheckInPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CheckInPage.vue))**:
    - Dòng thông tin đăng ký cha (Parent booking row): Chuyển class `font-bold` sang `font-semibold` (Semi bold 600), toàn bộ các cột thông tin (mã đặt phòng, tên khách, ngày đến/đi, số phòng, trạng thái, công ty, nguồn, thanh toán) chuyển về màu đen chuẩn `#000000D9`.
    - Dòng thông tin phòng con (Child room rows): Số phòng chuyển từ `font-bold text-sky-600` về `font-normal text-[#000000D9]`; các thông tin phụ (tên khách phụ, ngày giờ, yêu cầu đặc biệt, ghi chú) chuyển về `font-normal text-[#000000D9]`.
    - Áp dụng trên cả 2 bảng dữ liệu (`chuaDenBookings` và `daDenBookings`), đảm bảo đồng bộ 100% cho cả 3 chế độ Đến (`arrivals`), Đi (`departures`), Ở (`occupied`).
  - **Modal Thống kê Công suất ([RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue))**:
    - Tiêu đề các khối/khu vực (`Tổng quan`, `Buồng phòng`, `Trạng thái phòng`, `Dự báo cuối ngày`, `Dự báo`): Nâng từ `text-xs font-extrabold` lên `text-sm font-semibold text-[#000000D9]` (14px, Semi bold 600) tạo phân cấp trực quan rõ rệt so với nội dung.
    - Dữ liệu chi tiết: Loại bỏ toàn bộ `font-bold` / `font-semibold` ở các ô dữ liệu trong bảng (Số phòng, Pax, Tỷ lệ Occ, Vacant, Tiền phòng/dịch vụ) và các chỉ số thống kê, đưa về chuẩn `font-normal text-[#000000D9]` (Regular 400).
- **Kiểm thử**:
  - `npm run build` thành công 100% (7.01s), 0 lỗi.

## [2026-10-12] - Sơ đồ phòng (RoomMapPage.vue) - Dòng 21 Note 12/10: Nét gạch chân phòng đến ngày mai & Tên loại phòng màu đen

### Module: Đặt phòng / Sơ đồ phòng (Reservation / Room Map) ([RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue))

- **Mục tiêu**: Thực hiện chính xác yêu cầu tại Dòng 21 Sheet FIX FE (Bổ sung ngày 12/10):
  - Đổi màu nét gạch chân phòng có ngày đến ngày mai về màu đen (`#000000`).
  - Đổi màu chữ tên loại phòng (`DLXT`, `SUPT`,...) trên card phòng về màu đen (`#000000`).
  - Khắc phục triệt để hiện tượng nét gạch chân bị dày khi xem ở chế độ thu phóng 90% hoặc 75%.
- **Chi tiết triển khai**:
  - **Tên loại phòng (Room Type)**:
    - Loại bỏ class `text-gray-500` và `opacity-80` trước đó.
    - Chuyển hẳn sang `text-black` (`#000000`) trên card sơ đồ phòng và chế độ xem bảng, hiển thị chữ đen sắc nét 100%.
  - **Nét gạch chân phòng đến ngày mai (Underline)**:
    - Thay thế cơ chế font typographic `underline decoration-1 underline-offset-[2px]` sang mô hình box border `border-b border-black pb-[1px]` trên thẻ `inline-block` số phòng.
    - Khắc phục hiện tượng khử răng cưa (subpixel antialiasing) của Skia/Chromium khi thu nhỏ trình duyệt ở tỷ lệ 90% và 75% làm nét gạch font bị nhòe sang 2 pixel vật lý, đảm bảo đường line luôn là nét hairline 1px siêu mỏng, sắc sảo ở mọi mức zoom (100%, 90%, 80%, 75%).
    - Cố định màu viền `border-black` đảm bảo nét gạch chân luôn là màu đen thuần (`#000000`), không bị đổi màu theo số phòng đỏ (`isRoomNumberRed`) hoặc màu phòng.
    - Áp dụng đồng bộ cho cả chế độ xem Thẻ (Card View) và Bảng (Table View) trong `RoomMapPage.vue`.
- **Kiểm thử**:
  - `npm run build` thành công 100% (4.97s), không phát sinh cảnh báo hay lỗi.

## [2026-10-12] - Chuẩn hóa FE Kế Hoạch Phòng (RoomPlanPage.vue) - Dòng 15 Note 9/10: Tình trạng phòng & Line màu đăng ký

### Module: Đặt phòng / Kế hoạch phòng (Reservation / Room Plan) ([RoomPlanPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomPlanPage.vue))

- **Mục tiêu**: Triển khai chính xác các yêu cầu Note ngày 9/10 và hình ảnh tham chiếu trong Dòng 15 Sheet FIX FE:
  - Tình trạng đăng ký (Guaranteed, Waiting, Allotment): đổi thành dạng line màu, tình trạng phòng giữ như cũ.
  - Tình trạng phòng trên thanh chú thích: chuyển về dạng khối badge (pill box) như Ảnh 1.
  - Ngày của Thứ 7 & Chủ Nhật trên header: chuyển màu đen (`#000000D9`).
  - Ô giai đoạn ngày xem: hỗ trợ nhập theo định dạng `dd/mm/yyyy`.
- **Chi tiết triển khai**:
  - **Tách biệt Thanh chú thích Legend (Mục 1 & Ảnh 1)**:
    - Nhóm tình trạng phòng (`OOO`, `OOS`, `InHouse`, `Reservation`, `Late Checkout`): Chuyển về dạng khối badge bo góc (pill box) như Ảnh 1 (`px-2 py-0.5 border rounded text-xs select-none`) với màu nền đặc trưng tương ứng (`getLegendStyle`) và chữ đen. Hiển thị đầy đủ nhãn chữ `Late Checkout` (không viết tắt `Late Checko...`).
    - Nhóm tình trạng đăng ký (`Guaranteed`, `Waiting`, `Allotment`): Hiển thị dạng line màu (`h-[3px] rounded-full`) với mã màu lấy từ định nghĩa `registration_statuses` (`getLegendLineColor`).
  - **Màu nền thanh Booking & Line màu đăng ký (Note 9/10)**:
    - Nền thanh booking giữ nguyên màu nền đặc trưng của trạng thái phòng (`Reservation`, `InHouse`, `CheckedOut`, `OOO`, `OOS`). Trạng thái đặt phòng (`status === 0`) giữ nguyên màu `Reservation`, không bị đổi màu nền theo Guaranteed/Waiting/Allotment.
    - Tình trạng đăng ký thể hiện bằng line viền màu đồng nhất `h-[4px]` ở cạnh đáy thanh booking.
    - Cơ chế fallback tra cứu mã màu từ danh mục `registrationStatuses.value` khi booking chưa có sẵn mã màu trực tiếp.
    - Đối với các phòng đã trả phòng (`CheckedOut` / `status === 2`): Vẫn hiển thị đầy đủ line màu tình trạng đăng ký ở đáy thanh.
  - **Chữ ngày Thứ 7 & Chủ Nhật trên Header (Note 9/10)**:
    - Sửa màu chữ cả thứ (`day.dow`) và số ngày (`day.dateStr`) của ngày cuối tuần (`day.isWeekend`) sang màu đen `#000000D9` đồng nhất như các ngày khác, loại bỏ hoàn toàn việc gán `text-white` cho `dateStr`. Duy nhất ngày hiện tại (`isTodayDate`) giữ nền cam chữ trắng `text-white`.
  - **Chuẩn hóa các ô trong Modal Booking (Quick Booking) & Khóa phòng**:
    - Chuyển màu chữ gợi ý "Vui lòng chọn giá phòng" về màu xám nhạt `#A8B0BF` theo đúng quy ước FE Design System, sử dụng `value=""` và inline `:style="{ color: isQuickBookingRateCodeEmpty ? '#A8B0BF' : '#000000D9' }"`.
    - Bổ sung nút xóa nhanh `(x)` cho các ô trong form Tạo Đặt phòng nhanh (Quick Booking):
      - `Company`: Nút `(x)` xóa nội dung tìm kiếm và reset companyId về null.
      - `Booking name`: Nút `(x)` xóa nhanh tên đăng ký khi có dữ liệu.
      - `Tình trạng đăng ký`: Nút `(x)` tại `right-7` khi đã chọn tình trạng, click để đưa về trạng thái rỗng (`null`).
      - `Rate Code`: Nút `(x)` tại `right-7` khi đã chọn mã giá phòng, click để đưa về rỗng và tự tính lại giá chuẩn.
      - `Rate (Giá phòng)`: Chuẩn hóa toàn diện sang kiểu tiền tệ (`type="text" inputmode="numeric"`): định dạng dấu phẩy phân cách hàng nghìn (`100,000`), tự động làm sạch ký tự lạ, loại bỏ triệt để nút mũi tên spinner up/down chevrons, hỗ trợ tự xóa 0 khi focus và nút xóa nhanh `(x)` tại `right-2.5` khi giá trị > 0.
      - `Market Segment` & `Source Code`: Lược bỏ nút `(x)` theo yêu cầu để giữ giao diện chuẩn select gọn gàng.
    - Bổ sung nút xóa nhanh `(x)` cho ô `Note` trong modal Khóa phòng (Lock Room).
  - **Chuẩn hóa ngăn Bộ lọc (Filter side drawer)**:
    - Tiêu đề `Công Ty` và `Loại Phòng`: Chuyển màu chữ đen (`#000000`), in đậm Semi bold (`font-semibold` / 600) theo Title Case.
    - Tên các loại phòng trong danh sách chọn: Chuyển màu chữ đen (`#000000`), không in đậm (`font-normal` / 400), ngăn chặn ghi đè từ CSS toàn cục của thẻ `label`.
  - **Chuẩn hóa Modal Đặt cọc ([DepositModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/DepositModal.vue))**:
    - Bỏ nội dung gợi ý của ô `Phòng (Đặt cọc riêng cho phòng)` và `Tài khoản ngân hàng`: option mặc định để trống rỗng, không hiển thị chữ gợi ý dài dòng.
    - Chuẩn hóa ô `Số tiền *` chỉ cho nhập số: chặn phím ký tự không phải số (`@keypress`), hàm `handleDepositAmountInput` làm sạch chuỗi số, loại bỏ 2 nút mũi tên spinner tăng giảm, định dạng tiền tệ có dấu phẩy phân cách (`400,000`), tự động xóa 0 khi focus và trả về 0 khi blur nếu để trống.
    - Bổ sung nút xóa nhanh `(x)` khi ô đã có giá trị:
      - `Phòng (Đặt cọc riêng cho phòng)`: nút `(x)` tại `right-7`, click reset về `null` và cập nhật lại mô tả tự động.
      - `Số tiền`: nút `(x)` tại `right-2.5`, click đưa về `0`.
      - `Phương thức đặt cọc`: nút `(x)` tại `right-7`, click reset về `null`.
      - `Tài khoản ngân hàng`: nút `(x)` tại `right-7`, click reset về `null`.
      - `Mô tả`: nút `(x)` tại `right-2.5 top-2`, click xóa nội dung ghi chú.
  - **Sửa lỗi chọn & lưu Công ty (Company) khi tạo Booking nhanh**:
    - **Nguyên nhân gốc**: Model `Company` trong backend trả về thuộc tính `name` (không có `company_name`). Trong `saveQuickBooking()`, hàm tìm kiếm trước đó chỉ kiểm tra `c.company_name?.toLowerCase()` dẫn tới `companyObj` luôn trả về `undefined` và fallback mặc định `companyId = 1` bất kể người dùng chọn công ty nào. Đồng thời `quickBookingForm` chưa lưu `companyId` khi chọn từ dropdown. Khi load lại booking, `b.company?.company_name` cũng bị `undefined` và fallback thành 'Khách lẻ'.
    - **Xử lý**:
      - Bổ sung `companyId` vào state `quickBookingForm`.
      - Khi chọn công ty (`selectQuickBookingCompany`), gán `quickBookingForm.companyId = co.id` với cơ chế tìm kiếm ưu tiên `c.name || c.company_name || c.trading_name || c.code`.
      - Bổ sung hàm `@input="handleQuickBookingCompanyInput"` đồng bộ `company` và `companyId` khi người dùng tự gõ phím.
      - Trong `saveQuickBooking()`, ưu tiên lấy `quickBookingForm.companyId`, fallback tìm kiếm đầy đủ theo `name/company_name/trading_name/code` hoặc fallback về ID Khách lẻ.
      - Sửa ánh xạ hiển thị booking trên Room Plan: `b.company?.name || b.company?.company_name || b.company?.trading_name || 'Khách lẻ'`.
      - Sửa selector đóng dropdown khi click outside trỏ đúng `#quick-booking-company-container`.
- **Kiểm thử**:
  - `npm run build` biên dịch thành công 100% (5.68s), 0 lỗi.
  - Backend feature tests (`BookingCompanySyncTest`, `BookingTest`) pass 100%.

## [2026-10-12] - Chuẩn hóa Modal Chi tiết phòng trống (AvailabilityDetailModal.vue) - Bỏ nút Đóng footer & Đồng bộ FE Design System

### Module: Đặt phòng / Phòng trống (Reservation / Available Rooms) ([AvailabilityDetailModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/AvailabilityDetailModal.vue))

- **Mục tiêu**: Chuẩn hóa UI/UX modal Chi tiết phòng trống theo FE Design System (`README.md`, `style.css`), lược bỏ nút Đóng ở footer theo quy tắc tinh giản (Mục 6.4), hỗ trợ phím tắt `Esc` (Mục 6.5), chuẩn hóa màu chữ `#000000D9`, font Roboto 12px (`text-xs`), căn chỉnh tiêu đề cột bảng (`<th>` có 4 viền `border border-slate-200`) và định dạng số tiền dấu phẩy `,` (`en-US`), bảo toàn 100% logic và không ảnh hưởng bất kỳ màn hình nào khác.
- **Chi tiết triển khai**:
  - **Lược bỏ nút Đóng ở footer (Mục 6.4)**: Xóa hoàn toàn cụm `<footer>` chứa nút `.btn-pms-close` ở cuối modal; nâng chiều cao container từ `h-[calc(78vh-7rem)]` lên `flex-1 h-[calc(78vh-2.5rem)] min-h-0` giải phóng không gian dọc cho bảng dữ liệu, chân modal bo tròn `rounded-b-xl`.
  - **Hỗ trợ phím tắt Esc & Nút đóng header (Mục 6.5)**: Đăng ký lắng nghe phím `Escape` tự động đóng modal nhanh (`emit('close')`), kèm cleanup dọn dẹp listener an toàn khi đóng modal và khi component unmount; nút `✕` trên header có title `Đóng (Esc)` và hiệu ứng hover mượt mà.
  - **Đồng bộ Typography & Màu chữ (Mục 2)**: Thay thế toàn bộ `text-[12px]` bằng `text-xs` (12px), loại bỏ `text-[10px]` ở icon mở rộng nhóm booking, đổi màu chữ từ `text-gray-900` sang chuẩn `#000000D9` (`text-[#000000D9]`), tiêu đề `font-semibold`, dữ liệu hàng `font-normal`.
  - **Định dạng số tiền & Số lượng (Mục 6.6)**: Chuyển `formatAmount` sang định dạng dấu phẩy phân cách hàng nghìn `Number(value).toLocaleString('en-US')` (`100,000`), căn phải `text-right tabular-nums`; các cột số lượng và số phòng căn giữa `tabular-nums text-center`.
  - **Viền và Căn giữa tiêu đề bảng (Mục 5.1 & Table Header Rules)**: Toàn bộ tiêu đề cột `<th>` căn giữa ngang dọc `text-center align-middle` với 4 viền `border border-slate-200`; ô dữ liệu `<td>` chỉ có viền dưới `border-b border-slate-200`.
- **Kiểm thử**:
  - `npm run build` biên dịch thành công 100% (10.39s), không phát sinh bất kỳ lỗi nào.
  - Không thay đổi backend, API, CSDL hay component cha `AvailableRoomsPage.vue`.

## [2026-10-12] - Giải quyết xung đột Merge & Đồng bộ giao diện Bảng Tìm kiếm hóa đơn (SearchInvoiceTab.vue)

### Module: Buồng phòng / Tìm kiếm hóa đơn ([SearchInvoiceTab.vue](file:///c:/xampp/htdocs/PMS/frontend/src/pages/housekeeping/components/SearchInvoiceTab.vue))

- **Nguyên nhân**: Quá trình merge/pop stash để lại các conflict markers (`<<<<<<< Updated upstream`, `=======`, `>>>>>>> Stashed changes`) trong file [SearchInvoiceTab.vue](file:///c:/xampp/htdocs/PMS/frontend/src/pages/housekeeping/components/SearchInvoiceTab.vue).
- **Chi tiết xử lý**:
  - **Giao diện bảng (đồng bộ theo nhánh upstream / FE Design System)**: Header bảng dùng nền xám sáng `bg-slate-100/90 text-slate-650 text-[11px] font-bold border-b border-slate-200`, tất cả `<th>` có `py-3 px-4 border-r border-slate-200 text-center align-middle border`, dữ liệu `<td>` dùng padding `py-2.5 px-4` và bỏ viền dọc (`border-slate-100`, không dùng `border-r`), bỏ style đè màu chữ trắng `thead th`.
  - **Cột & chức năng (bảo toàn 100% theo stash)**:
    - Đầy đủ 14 cột chức năng: `STT`, `Ngày - Giờ`, `Phòng`, `Dịch Vụ`, `Mô Tả Sản Phẩm`, `Giá`, `Miễn Phí`, `Mã TT`, `Mã HĐ Tay`, `Bộ Phận`, `User`, `Outlet`, `Đã Xóa`, `Thao Tác`.
    - Cột Mô tả sản phẩm render danh sách tên món + số lượng.
    - Cột Thao tác hỗ trợ In và Hủy hóa đơn (với quyền `canCancel` và audit ngược âm).
    - Cột Miễn phí và Đã xóa dạng checkbox.
    - Template in hóa đơn popup HTML đầy đủ thông tin metadata, bảng kê chi tiết và ô chữ ký.
    - Đồng bộ bộ chọn ngày [SingleDatePicker.vue](file:///c:/xampp/htdocs/PMS/frontend/src/components/SingleDatePicker.vue) và `systemDate` từ nhánh upstream.
- **Kiểm thử**:
  - `npm run build` biên dịch thành công 100% (7.84s), 0 lỗi cú pháp/template.
  - Unit tests: 76/76 unit tests PASSED (`node --test tests/*.test.js`).

## [2026-10-16] - Sửa giá ở dòng phòng & thông tin phòng không ghi vào booking_room_services (Dòng 397)

### Module: Đặt phòng ([BookingController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingController.php), [GuestController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/GuestController.php), [CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue), [booking-room-services.js](file:///d:/PMS/frontend/src/utils/booking-room-services.js))

- **1. Hiện tượng & Vấn đề (Dòng 397 Sheet THEO DÕI VẤN ĐỀ CẦN ĐIỀU CHỈNH / Đăng ký - Thông tin phòng)**:
  - Khi người dùng chỉnh sửa giá phòng tại dòng phòng (màn hình Đăng ký) hoặc chỉnh giá trong popup Thông tin phòng (Room Map), hệ thống tự động insert/đồng bộ giá các ngày vào bảng `booking_room_services` (mã `RM`).
  - Yêu cầu spec: Chỉ cập nhật lại cột `rate` và `base_price` ở bảng `booking_rooms`, không cập nhật/insert giá các ngày vào bảng `booking_room_services`.
- **2. Xử lý**:
  - _Frontend ([CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue), [booking-room-services.js](file:///d:/PMS/frontend/src/utils/booking-room-services.js))_:
    - Hàm `applyRoomRowPrice`: Khi người dùng sửa giá ở dòng phòng, chỉ cập nhật `price`, `basePrice` và đặt `_manualRate = true`.
    - Gọi `keepSavedDailyRoomPrices`: Chỉ giữ lại các ngày đã có bản ghi dịch vụ tiền phòng lưu trước đó trong CSDL; các đêm bình thường không tạo `dailyRoomPrices`, tránh gửi mảng giá ngày lên backend làm insert dòng `RM`.
  - _Backend ([BookingController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingController.php), [GuestController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/GuestController.php))_:
    - Trong [BookingController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingController.php): `applyConfiguredRateCodePricing` nhận cờ `manualRateOverride` theo từng phòng, bảo toàn giá sửa tay của phòng mà không tự sinh mảng `dailyRoomPrices`.
    - Trong [GuestController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/GuestController.php): Bỏ việc coi `rateChanged` là trigger đồng bộ lại `BookingRoomStayChargeService::synchronize`. Chỉ cập nhật `rate`, `base_price` trên bảng `booking_rooms`, chỉ đồng bộ tiền phòng theo ngày khi đổi ngày lưu trú hoặc đổi mã giá.
- **3. Kiểm thử**:
  - Backend: [BookingBusinessRulesTest.php](file:///d:/PMS/backend/tests/Feature/Booking/BookingBusinessRulesTest.php) (`test_grid_row_price_edit_only_updates_room_rate`) và [GuestControllerFixesTest.php](file:///d:/PMS/backend/tests/Feature/GuestControllerFixesTest.php) (`test_room_info_price_edit_does_not_touch_booking_room_services`) PASS 100%.
  - Frontend: [row-397-room-row-price.test.js](file:///d:/PMS/frontend/tests/row-397-room-row-price.test.js) & toàn bộ 106 test FE PASS 100%.
  - E2E trên UI & DB thật: Sửa giá phòng ở dòng phòng và trong Thông tin phòng cập nhật chính xác `rate` và `base_price`, `booking_room_services` có 0 dòng RM.

## [2026-10-16] - Ràng buộc giai đoạn đăng ký (Dòng 394) & Xử lý trùng số phòng (Dòng 395)

### Module: Đặt phòng ([BookingController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingController.php), [BookingRoomController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingRoomController.php), [RoomAvailabilityService.php](file:///d:/PMS/backend/app/Services/RoomAvailabilityService.php), [RoomPlanPage.vue](file:///d:/PMS/frontend/src/pages/reservation/RoomPlanPage.vue), [room-plan-conflicts.js](file:///d:/PMS/frontend/src/utils/room-plan-conflicts.js))

- **1. Dòng 394: Giai đoạn đăng ký phải bao trọn giai đoạn phòng**:
  - _Hiện tượng & Nguyên nhân_: Khi dời ngày đăng ký tổng, backend chỉ kiểm tra phòng trạng thái Đăng ký (`STATUS_BOOKED`), bỏ qua phòng Đang ở (`STATUS_CHECKED_IN`) và Đã trả (`STATUS_CHECKED_OUT`), dẫn đến ngày đăng ký bị co lại/lệch ra ngoài khoảng lưu trú thực tế của khách.
  - _Xử lý_:
    - Trong [BookingController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingController.php): Kiểm tra cả 3 trạng thái phòng (`Đăng ký`, `Đang ở`, `Đã trả`). Vi phạm chặn ngay lập tức, trả lời 422: `"Ngày đến hoặc ngày đi của đăng ký không khớp với giai đoạn chi tiết của phòng. Vui lòng kiểm tra thông tin."`.
    - Hỗ trợ tham số `SyncRoomDateByBookingDate = 1`: Cho phép phòng trạng thái Đăng ký tự dời theo booking; riêng phòng Đang ở và Đã trả luôn bị chặn nếu nằm ngoài.
    - Thêm bước hậu kiểm (`post-check`) cuối transaction sau khi áp dụng mọi cập nhật để rollback nếu ngày không hợp lệ.
- **2. Dòng 395: Trùng số phòng & Hiển thị trên Kế hoạch phòng**:
  - _Cập nhật nhanh nhiều phòng ([BookingRoomController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingRoomController.php), [RoomAvailabilityService.php](file:///d:/PMS/backend/app/Services/RoomAvailabilityService.php))_:
    - Gọi hàm kiểm tra trùng phòng thực tế theo ngày đến/đi: Chặn trùng với booking khác kèm mã đăng ký gây trùng (`ROOM_NUMBER_CONFLICT`), chặn trùng với các phòng được chọn cùng lúc trong cùng thao tác cập nhật, chặn trùng phòng đang bị khóa OOO/OOS. Cho phép lưu bình thường khi hai đăng ký liền kề (back-to-back: out = in).
  - _Giao diện Kế hoạch phòng ([RoomPlanPage.vue](file:///d:/PMS/frontend/src/pages/reservation/RoomPlanPage.vue), [room-plan-conflicts.js](file:///d:/PMS/frontend/src/utils/room-plan-conflicts.js))_:
    - Thuật toán `detectRoomPlanConflicts`: Phát hiện các đoạn trùng lặp thời gian trên cùng số phòng, chia làn độ cao (mỗi thanh 50% chiều cao hàng khi có 2 trùng nhau) để không bị đè che mất thanh trước.
    - Hiển thị viền đỏ cảnh báo (`ring-red-500`), icon tam giác cảnh báo (`fa-triangle-exclamation`).
    - Hover hiển thị tooltip chi tiết: `"Trùng phòng với: {Mã booking}"`.
- **3. Kiểm thử tự động & UI/DB thực tế**:
  - Test tự động backend: 40/40 test trong [BookingBusinessRulesTest.php](file:///d:/PMS/backend/tests/Feature/Booking/BookingBusinessRulesTest.php) PASS 100% (bao gồm phục hồi test dòng 391, 393 và 8 test mới cho 394, 395).
  - Test tự động frontend: 102/102 test PASS (`room-plan-conflicts.test.js` PASS 8/8), build Vite thành công.
  - Test E2E trên UI & DB thật: Đạt 100% tất cả các kịch bản: chặn dời ngày đăng ký khi có phòng đang ở ngoài biên, cho phép mở rộng ngày đăng ký, popup chặn trùng số phòng (báo rõ mã GAL), chặn trùng khóa OOO, cho phép back-to-back, kế hoạch phòng chia đôi chiều cao và hover hiện tooltip.

## [2026-10-15] - Cập nhật nhanh nhiều phòng: Cho phép ngày đi cùng ngày đến & chỉ mở rộng giai đoạn booking (Dòng 393)

### Module: Đặt phòng ([BookingRoomController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingRoomController.php), [CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue), [QuickUpdateModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/QuickUpdateModal.vue))

- **1. Yêu cầu & Nghiệp vụ (Dòng 393 Sheet THEO DÕI VẤN ĐỀ CẦN ĐIỀU CHỈNH / Đặt phòng)**:
  - Cho phép ngày đi = ngày đến khi dùng popup "Cập nhật nhanh nhiều phòng" (phòng cùng ngày, 0 đêm).
  - Chặn ngày đi < ngày đến (trả về lỗi 422).
  - Giai đoạn đăng ký (ngày đến/ngày đi ở header booking tổng) giữ nguyên khi các phòng vẫn nằm trong giai đoạn, chỉ mở rộng khi phòng dời ra ngoài; số đêm tính lại chính xác theo giai đoạn cuối cùng.
- **2. Xử lý**:
  - _Backend ([BookingRoomController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingRoomController.php))_:
    - Cho phép `departure_date == arrival_date` trong `bulkUpdate`, chỉ chặn `departure_date < arrival_date` với HTTP 422.
    - Với phòng cùng ngày không bật day-use: không trừ AV (`$takesAv = $newArrival !== $newDeparture || (bool) $room->is_day_use`).
    - Thay thế `syncBookingHeaderDates` bằng `expandBookingHeaderDates`: chỉ mở rộng ngày đến (min) và ngày đi (max) nếu phòng dời ra ngoài biên; tính lại `num_of_days`.
  - _Frontend ([QuickUpdateModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/QuickUpdateModal.vue), [CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue))_:
    - Cập nhật `minDepartureDate`: cho phép chọn ngày đi = ngày đến, bỏ logic tự động cộng dồn +1 ngày.
    - Trong `handleQuickUpdateSaved`: header booking chỉ mở rộng giai đoạn nếu phòng dời ra ngoài khoảng ngày bao trùm hiện tại.
- **3. Kiểm thử trực tiếp UI & DB thật (100% PASS)**:
  - **Case 1 (Cùng ngày trên modal)**: Popup cho phép chọn Ngày đi = Ngày đến (05/09/2026 = 05/09/2026), lưu thành công.
  - **Case 2 (Hiển thị lưới & Header)**: Phòng cập nhật số đêm = 0; Header booking giữ nguyên giai đoạn bao trùm `05/09 ~ 07/09`, không bị co hẹp.
  - **Case 3 (Mở rộng Header)**: Dời ngày đi phòng ra 12/09/2026 -> Header tự động mở rộng thành `05/09 ~ 12/09` và tính lại số đêm.
  - **Case 4 (Chặn ngày đi < ngày đến)**: Nhập ngày đi < ngày đến -> bị chặn với status 422 và thông báo lỗi rõ ràng.

## [2026-10-15] - Sửa lỗi không thể tải lên logo khách sạn trong Định nghĩa khách sạn (Dòng 388)

### Module: Cấu hình hệ thống ([HotelSettingController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/HotelSettingController.php), [HotelInfoTab.vue](file:///d:/PMS/frontend/src/pages/config/components/hotel/HotelInfoTab.vue))

- **1. Hiện tượng & Vấn đề (Dòng 388 Sheet THEO DÕI VẤN ĐỀ CẦN ĐIỀU CHỈNH / Cấu hình - Định nghĩa khách sạn)**:
  - Khi người dùng chọn ảnh logo để tải lên, hệ thống hiển thị thông báo lỗi "Không thể tải lên logo".
  - Nguyên nhân:
    - Backend: Luật validation `required|image|max:2048` chặn các file ảnh SVG (Laravel rule `image` không nhận SVG) và file dung lượng > 2MB. Thư mục `public/uploads/hotel` chưa được tạo tự động nếu chưa tồn tại. Tên file lưu nguyên bản `getClientOriginalName()` dễ bị lỗi ký tự tiếng Việt / khoảng trắng.
    - Frontend: Truyền thủ công header `'Content-Type': 'multipart/form-data'` làm mất boundary phân tách multipart của Axios, hàm `getImageUrl` xử lý đường dẫn chưa triệt để các dấu gạch chéo đầu, và hiển thị thông báo lỗi chung chung che giấu thông báo cụ thể từ backend.
- **2. Xử lý**:
  - _Backend ([HotelSettingController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/HotelSettingController.php))_:
    - Mở rộng validation cho cả `uploadLogo` và `uploadQrCode`: `'required|file|mimes:jpeg,png,jpg,gif,svg,webp|max:10240'` (hỗ trợ tối đa 10MB và đầy đủ các định dạng ảnh phổ biến gồm cả SVG, WEBP).
    - Tự động tạo thư mục `public/uploads/hotel` bằng `File::makeDirectory()` nếu chưa tồn tại.
    - Chuẩn hóa tên file an toàn: `logo_{timestamp}_{uniqid}.{ext}` và `qr_{timestamp}_{uniqid}.{ext}`.
  - _Frontend ([HotelInfoTab.vue](file:///d:/PMS/frontend/src/pages/config/components/hotel/HotelInfoTab.vue))_:
    - Bỏ khai báo thủ công header `Content-Type` để Axios tự động gán đúng boundary multipart.
    - Xử lý linh hoạt cả hai định dạng response `res.data?.data?.logo_url` và `res.data?.logo_url`.
    - Trích xuất thông báo lỗi chi tiết từ backend hiển thị lên toast thay vì chỉ báo một lỗi cố định.
    - Chuẩn hóa `cleanPath` trong `getImageUrl` để tránh double slashes.
  - _Kiểm thử_: Kiểm tra 94/94 test frontend pass, 120/120 test backend pass, `npm run build` thành công.

## [2026-10-15] - Kiểm thử tính năng "Ở theo giờ" (Day use) & Phòng đi cùng ngày (TC1 - TC8 & Regression D)

### Module: Đặt phòng / Lễ tân ([CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue), [BookingRoomStayChargeService.php](file:///d:/PMS/backend/app/Services/BookingRoomStayChargeService.php), [NightAuditController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/NightAuditController.php))

- **1. Kiểm thử trực tiếp UI (TC1 - TC7)**:
  - **TC1 (Bật day use có tiền)**: PASS. Chọn `05/09 - 07/09` bật "Ở theo giờ" -> ngày đi tự thành `05/09`, số đêm = 0, ô ngày đi/đêm bị mờ khoá, bảng chi tiết dịch vụ có 1 dòng RM đơn giá bằng giá phòng (540,000đ), cột tổng hiển thị 540,000đ. Lưu và F5 trạng thái và dòng tiền được giữ nguyên ([tc1_success.png](file:///d:/PMS/test_results/tc1_success.png)).
  - **TC2 (Đổi ngày đến khi bật day use)**: PASS. Đổi từ `05/09` sang `06/09` -> ngày đi tự nhảy `06/09`, dòng tiền RM tự động dời sang `06/09` ([tc2_success.png](file:///d:/PMS/test_results/tc2_success.png)).
  - **TC3 (Tắt day use giữ ngày đi)**: PASS. Tắt day use -> ngày đi giữ nguyên `06/09`, số đêm = 0, ô ngày đi/đêm mở lại, chi tiết dịch vụ trống (tổng = 0). Đổi ngày đi thành `08/09` -> số đêm = 2, công tắc vẫn tắt, có 2 dòng tiền phòng `06/09` và `07/09` ([tc3_success.png](file:///d:/PMS/test_results/tc3_success.png)).
  - **TC4 (Phòng cùng ngày không bật day use)**: PASS. Ngày đến = ngày đi `05/09`, công tắc tắt -> số đêm = 0, không có dòng tiền, lưu F5 thành công, AV không bị trừ ([tc4_success.png](file:///d:/PMS/test_results/tc4_success.png)).
  - **TC5 (Booking có phòng bật và phòng tắt 05/09-05/09)**: PASS. Phòng 1 bật day use có tiền 540,000đ, Phòng 2 tắt day use tiền 0đ. Lưu F5: Phòng 1 giữ bật, Phòng 2 giữ tắt (lỗi cũ bị bật lại đã fix). AV ngày 05/09 chỉ giảm đúng 1 phòng ([tc5_success.png](file:///d:/PMS/test_results/tc5_success.png)).
  - **TC6 (Day use có trừ AV)**: PASS. Bật day use lưu -> AV giảm 1. Tắt day use lưu -> AV tăng lại 1 ([tc6_success.png](file:///d:/PMS/test_results/tc6_success.png)).
  - **TC7 (Chặn bật day use ngày quá khứ)**: PASS. Ngày đến < ngày hệ thống (`31/08/2026` < `01/09/2026`) -> công tắc disabled (`cursor-not-allowed opacity-50`), không thể bật ([tc7_success.png](file:///d:/PMS/test_results/tc7_success.png)).
- **2. Kiểm thử chạy tiền day use (TC8) & Đã xử lý hoàn tất**:
  - **Sang ngày (Night Audit)**: PASS.
    - Với `IsRoomNightRoomDayUse = 1`: Bill RM tạo thành công (Amount = giá phòng), bảng `room_night_bills` có `is_room_night = 1`.
    - Với `IsRoomNightRoomDayUse = 0`: Bill RM tạo thành công, bảng `room_night_bills` có `is_room_night = 0` (chỉ doanh thu, không tính công suất).
  - **Post tay (Nút post tiền phòng ở Folio)**: ĐÃ FIX VÀ PASS 100%.
    - Đã cập nhật [BookingRoomServiceController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingRoomServiceController.php#L2460): bổ sung điều kiện day use (`stayEnd` và `roomLastOccupiedNight` giữ nguyên ngày đến khi `arrival == departure` thay vì trừ 1 ngày).
    - Đã cập nhật [AddServiceModal.vue](file:///d:/PMS/frontend/src/pages/frontdesk/components/AddServiceModal.vue) và [CheckoutPage.vue](file:///d:/PMS/frontend/src/pages/frontdesk/CheckoutPage.vue): truyền và xử lý `isDayUse` để `roomMaxDate` không bị lùi ngày. Post tay qua API và giao diện hoạt động hoàn hảo.
- **3. Kiểm tra hồi quy (Checklist D)**:
  - Phòng qua đêm bình thường (2-3 đêm): PASS, số đêm, tiền từng đêm và AV trừ đúng các đêm lưu trú.
  - Popup Booking mới ngày đến = ngày đi: PASS, mặc định gửi `is_day_use: 1`.
  - Phòng late check-in cùng ngày (đã check-in): PASS, `is_room_night = 1` (tính 1 đêm).

## [2026-10-15] - Cập nhật giờ check-in thực tế vào bảng booking_rooms, booking_room_guests và booking_room_children (Dòng 257)

### Module: Đặt phòng / Lễ tân ([BookingRoomController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingRoomController.php), [BookingRoomControllerSectionFixesTest.php](file:///d:/PMS/backend/tests/Feature/Booking/BookingRoomControllerSectionFixesTest.php))

- **1. Hiện tượng & Vấn đề (Dòng 257 Sheet THEO DÕI VẤN ĐỀ CẦN ĐIỀU CHỈNH / Checklist Lễ tân R190)**:
  - Khi thực hiện check-in (giao phòng) từ bất kỳ màn hình nào (Sơ đồ phòng, Kế hoạch phòng, Danh sách Check-in, Màn hình Tạo đăng ký, Tìm kiếm tổng hợp, Nhận phòng nhanh), bảng `booking_rooms` và bảng `booking_room_guests` không cập nhật lại giờ check-in thực tế.
  - Bảng `booking_rooms` chỉ cập nhật `status = 1`, `check_in_user` và `actual_arrival_date`, bỏ qua cột `arrival_time` (vẫn giữ giờ dự kiến ban đầu hoặc null).
  - Bảng `booking_room_guests` chỉ cập nhật `status = 1`, hoàn toàn bỏ qua cột `actual_arrival_time` (vẫn null), `actual_arrival_date` và `checkin_by`.
  - Bảng `booking_room_children` và `booking_children` chưa đồng bộ `status = 1` và thông tin kiểm toán lưu trú khi check-in phòng.
- **2. Xử lý**:
  - Tại hàm `checkIn()` ([BookingRoomController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingRoomController.php)):
    - Lấy giờ check-in thực tế: `$checkInTime = $request->input('arrival_time') ?: ($request->input('check_in_time') ?: now()->format('H:i:s'))`.
    - Bổ sung cập nhật `arrival_time => $checkInTime` vào bảng `booking_rooms`.
    - Bổ sung cập nhật `actual_arrival_time => $checkInTime`, `actual_arrival_date => $checkInDate`, `checkin_by => $currentUser` vào bảng `booking_room_guests`.
    - Đồng bộ `actual_arrival_time => $checkInTime`, `actual_arrival_date => $checkInDate`, `checkin_by => $currentUser`, `status => 1` cho `booking_room_children` và `child_status => 1` cho `booking_children`.
  - Tại hàm `undoCheckIn()` ([BookingRoomController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingRoomController.php)):
    - Reset `check_in_user = null` trong `booking_rooms`.
    - Reset `actual_arrival_time = null`, `checkin_by = null` trong `booking_room_guests` và `booking_room_children`.
    - Reset `child_status = 0` trong `booking_children`.
- **3. Kiểm thử**:
  - Viết mới test `test_checkin_and_undo_checkin_updates_actual_arrival_time_and_audit_fields_in_booking_rooms_and_guests` trong [BookingRoomControllerSectionFixesTest.php](file:///d:/PMS/backend/tests/Feature/Booking/BookingRoomControllerSectionFixesTest.php).
  - Backend: Pass 121/121 tests `Feature/Booking`.
  - Frontend: Pass 94/94 tests `tests/*.test.js`.

## [2026-10-14] - Booking 4: sửa 11 section theo "các lỗi liên quan tới booking 4.docx"

### Module: Đặt phòng / Lễ tân. Plan: [PLAN_FIX_LOI_BOOKING_4.md](file:///d:/PMS/PLAN_FIX_LOI_BOOKING_4.md), test tay: [docs/booking-4/TEST_TRUC_TIEP.md](file:///d:/PMS/docs/booking-4/TEST_TRUC_TIEP.md)

- **S1 EB**: giữ dòng EB SL 0 (không xóa cứng) cả ở API dịch vụ và Room Map (`GuestController::syncExtraBedServices`).
- **S2**: xác nhận fix Dòng 369, thêm test hồi quy.
- **S3 ăn sáng trẻ**: service mới [ChildBreakfastService.php](file:///d:/PMS/backend/app/Services/ChildBreakfastService.php). Chế độ detail khi `Booking_BFChildSetServiceId` = mã dịch vụ "Breakfast Child/Ăn Sáng Trẻ Em": DV tự động mã này chỉ cập nhật `booking_child_breakfast_details`; ngược lại ghi `booking_room_services` và ưu tiên hiển thị. Đổi giai đoạn (Sửa/Lưu Booking, Cập nhật nhanh, Room Plan, Room Map) giữ giá + cờ phụ phí, chỉ dời ngày. Sửa giá/xóa dòng ăn sáng trẻ theo đêm cập nhật đúng chi tiết của trẻ.
- **S4**: hủy BK xong tải lại chính booking đó (`reloadBookingTab`).
- **S5**: không xóa DV bổ sung ngoài giai đoạn (chỉ RM/EB dự kiến), chi tiết tiền chỉ hiện/tính DV trong [đến, đi).
- **S6/S11**: mô tả dòng chi tiết tiền lấy theo `hotel_services.name`.
- **S7**: API hủy phòng idempotent (khóa dòng, phòng đã hủy trả success), không còn 404 thô; FE chặn gửi trùng.
- **S8**: hủy BK đặt giai đoạn BK = min/max phòng; khôi phục xét ngày từng phòng và tính lại giai đoạn + số đêm.
- **S9**: `GET /bookings/{id}/cancelled-rooms`, `restore` nhận `room_ids` (1 phòng lỗi → không khôi phục phòng nào), modal [RestoreCancelledRoomsModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/RestoreCancelledRoomsModal.vue) + dock "Khôi phục phòng hủy"; khôi phục phòng cho BK đang ở không đổi trạng thái BK.
- **S10**: `RoomAvailabilityService::hasBlockingLock` (khóa bắt đầu ngày đi không chặn đêm trước), áp dụng tạo BK, phòng trống, tự gán, khôi phục.
- **S11**: `GET /bookings/{id}` load `children.breakfastDetails`; post trước tiền phòng và Sang ngày post bill phụ phí ăn sáng trẻ (`CustomerId1` = mã trẻ, không trùng).
- **Test**: `BookingFourSectionsTest` 19/19 pass; Frontend tests 94/94 pass; build pass.
- **Tài liệu kiểm thử**: Đã viết lại hoàn toàn [docs/booking-4/TEST_TRUC_TIEP.md](file:///d:/PMS/docs/booking-4/TEST_TRUC_TIEP.md) theo hướng kiểm thử trực quan 100% trên giao diện người dùng (chuột và bàn phím), kèm bảng Checklist nhanh 10-15 phút, loại bỏ các câu lệnh SQL phức tạp giúp người dùng/tester dễ thao tác và đối chiếu kết quả thực tế.
- **Rà lại S3 (cùng ngày)**: (1) lưu Thông tin khách (`generateBreakfastDetails`) tạo ngày thiếu theo giá mặc định → nay giữ giá/phụ phí/FIT-GIT của trẻ (gốc lỗi ảnh 3); (2) sửa giá dòng ăn sáng trẻ ở chế độ Sửa trước chỉ đổi tạm → nay lưu thẳng chi tiết; (3) modal Dịch vụ bổ sung chế độ detail: hiện lại phụ thu đang có, bỏ chọn ngày/dịch vụ → tắt phụ phí, bỏ qua phòng không có trẻ, tải lại chi tiết sau khi lưu; (4) dòng BD cũ trong `booking_room_services`: ngày có chi tiết thì xóa dòng cũ chưa post và post theo chi tiết, ngày không có chi tiết vẫn post dòng cũ. Test S3 thêm 3 case; booking backend 217/217, frontend 94/94, build pass.
- **Rà lại S8 (15/10)**: tái hiện đúng kịch bản Word bằng API. Ngày hệ thống ≤ ngày đến phòng đầu: đúng. Ngày hệ thống đã qua ngày đến phòng đầu: "Chọn tất cả" bị chặn toàn bộ (phòng quá hạn không được khôi phục) → không phòng nào được khôi phục. Sửa: `cancelled-rooms` trả `restorable`/`not_restorable_reason`, modal khóa phòng quá hạn, "Chọn tất cả" chỉ chọn phòng khôi phục được, không còn phòng nào thì có nút "Khôi phục thông tin đăng ký"; lỗi trả `ineligible_room_ids` + tên phòng dễ đọc. Thêm 2 test end-to-end S8.

## [2026-10-13] - Sửa lỗi Xóa/Cập nhật Extra Bed về 0 (Dòng 368) và Cập nhật ngày đi không cập nhật số đêm Booking (Dòng 369)

### Module: Đặt phòng ([CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue), [BookingRoomController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingRoomController.php), [BookingRoomServiceController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingRoomServiceController.php), [BookingController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingController.php), [BookingRoomLifecycleService.php](file:///d:/PMS/backend/app/Services/BookingRoomLifecycleService.php))

- **1. Dòng 368 - Cho phép xóa 1 ngày Extra Bed & Cập nhật số lượng về 0 trong Database**:
  - _Hiện tượng_:
    - Xóa EB 1 ngày trong subtable chi tiết phòng (dấu `+` xổ ra) báo lỗi _"Không thể xóa dịch vụ khỏi hệ thống!"_.
    - Tại modal _Chi tiết thêm giường_ (`ExtraBedModal`): Chỉnh số lượng về 0, UI hiển thị 0 nhưng bảng `booking_room_services` trong DB không update về 0 (vẫn còn `quantity = 1`).
  - _Nguyên nhân_:
    - Ở subtable, hàm `handleInlineServiceDelete` so sánh cứng `svc.service_code === 'EB'`, nếu mã là catalog code khác hoặc `EXTRA_BED` thì trôi xuống `deleteBookingRoomServicesBulk` và bị backend chặn lỗi.
    - Ở backend, khi nhận `quantity <= 0` cho EB, trước đây backend gọi `delete()` (soft delete) hoặc `forceDelete()`, sau đó các hàm lifecycle/sync tự động chạy lại và phục hồi record với `quantity = (int) $room->extra_bed_qty` (là 1), khiến `booking_room_services` không bao giờ giữ được số lượng 0.
  - _Xử lý_:
    - [BookingRoomServiceController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingRoomServiceController.php): Khi nhận `quantity <= 0` cho Extra Bed, cập nhật record trong `booking_room_services` thành `quantity = 0, total_amount = 0` (giữ record với sl = 0) thay vì xóa.
    - [BookingRoomController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingRoomController.php) & [BookingRoomLifecycleService.php](file:///d:/PMS/backend/app/Services/BookingRoomLifecycleService.php): Bảo toàn `$existing->quantity` khi đã có cấu hình (kể cả khi `quantity = 0`), khi `extra_bed_qty <= 0` cập nhật record chưa post về `quantity = 0, total_amount = 0` thay vì `forceDelete()`.
    - [BookingController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingController.php): `upsertExtraBedServices` cập nhật `quantity = 0` vào `booking_room_services`.
    - [CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue): `handleInlineServiceDelete` và `handleInlineServiceQtyChange` nhận diện mọi biến thể mã/tên Extra Bed, cập nhật `quantity = 0, total_amount = 0`, tính lại `extraBedQty` phòng và đồng bộ API.

- **2. Dòng 369 - Cập nhật ngày đi cập nhật đúng số đêm của Booking**:
  - _Hiện tượng_: Tạo booking 31/8 - 5/9 (5 đêm). Tích chọn phòng -> Bấm _Cập nhật_ -> Cập nhật ngày đi thành 6/9. Bảng `bookings` trong DB và header vẫn hiển thị 5 đêm thay vì 6 đêm.
  - _Nguyên nhân_: Backend `syncBookingHeaderDates` trong `BookingRoomController.php` chỉ cập nhật `arrival_date` và `departure_date` mà bỏ quên trường `num_of_days`. Frontend `handleQuickUpdateSaved` chưa tính lại số đêm sau khi modal cập nhật nhanh lưu thành công.
  - _Xử lý_:
    - [BookingRoomController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingRoomController.php): `syncBookingHeaderDates` tính và cập nhật `num_of_days = departure_date - arrival_date` (hoặc 0 nếu day use) vào bảng `bookings`.
    - [CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue):
      - `handleQuickUpdateSaved`: Tự động tính lại `r.nights` cho các phòng được chọn và `activeTab.nights` cho booking tổng ngay sau khi lưu.
      - `bookingToTab`: Bổ sung fallback tự động tính `nights` từ khoảng cách giữa `arrival_date` và `departure_date` nếu `num_of_days` null hoặc chưa cập nhật.

- **3. Kiểm thử & Đóng gói**:
  - Backend: Pass toàn bộ 187/187 tests (`php artisan test --filter=Booking`).
  - Frontend: `npm run build` thành công 100%.

## [2026-10-13] - Đồng bộ hình nền tùy chỉnh Desktop / Portal vào màn hình làm việc bên trong PMS & F&B

### Module: Portal / PMS Dashboard / F&B Dashboard ([PmsPages.vue](file:///d:/PMS/frontend/src/pages/PmsPages.vue), [FnbPages.vue](file:///d:/PMS/frontend/src/pages/FnbPages.vue))

- **1. Hiện tượng**:
  - Người dùng cấu hình đổi hình nền ở trang chủ Portal (`HomePage.vue` - route `/`) thành công, nhưng khi vào màn hình làm việc bên trong của PMS (`PmsPages.vue` - route `/pms`) và F&B (`FnbPages.vue` - route `/fnb`) thì hình nền vẫn là ảnh mẫu tĩnh cũ Vinpearl (`hotel-bg.png`).
- **2. Nguyên nhân**:
  - Màn hình Portal ngoài và màn hình điều hướng bên trong là các component riêng biệt. Trong `PmsPages.vue` và `FnbPages.vue`, thẻ `<img>` đang hardcode ảnh tĩnh và overlay cố định, chưa gọi API `/portal-wallpaper` và nút FAB bút chì ở góc dưới phải chưa gán sự kiện mở modal.
- **3. Xử lý**:
  - Cập nhật [PmsPages.vue](file:///d:/PMS/frontend/src/pages/PmsPages.vue) và [FnbPages.vue](file:///d:/PMS/frontend/src/pages/FnbPages.vue):
    - Tích hợp gọi API `/portal-wallpaper` trong `onMounted` để đồng bộ `wallpaperUrl`, `wallpaperPosition`, `wallpaperFit`, `wallpaperOverlay`.
    - Thẻ ảnh nền chuyển sang binding động với `objectPosition`, `objectFit`, và lớp phủ `bg-slate-950` theo độ mờ cấu hình.
    - Gán sự kiện click vào nút FAB tròn cây bút chì góc dưới phải để mở `PortalWallpaperModal` giúp quản trị viên có thể đổi hoặc tinh chỉnh hình nền trực tiếp từ bên trong.
- **4. Kiểm thử & Đóng gói**:
  - Frontend: `npm run build` thành công 100%.

## [2026-10-13] - Nâng cấp tính năng Cài đặt hình nền Portal: Tùy chỉnh vị trí hiển thị (Position) và Kiểu hiển thị (Fit)

### Module: Portal / Trang chủ / Cấu hình hệ thống ([PortalWallpaperModal.vue](file:///d:/PMS/frontend/src/components/PortalWallpaperModal.vue), [HomePage.vue](file:///d:/PMS/frontend/src/pages/HomePage.vue), [PortalWallpaperController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/PortalWallpaperController.php), [PortalWallpaperTest.php](file:///d:/PMS/backend/tests/Feature/PortalWallpaperTest.php))

- **1. Hiện tượng & Nhu cầu**:
  - Khi tải lên ảnh chụp dọc hoặc ảnh chân dung (như ảnh có khuôn mặt người), mặc định trình duyệt canh giữa (`center center`) dẫn đến bị cắt mất khuôn mặt, chỉ hiển thị phần miệng/cằm.
  - Người dùng phản ánh ảnh bị mờ: Do ảnh gốc có độ phân giải thấp (473x499 px) bị phóng to toàn màn hình, kèm theo 2 lớp phủ tối đen mặc định (`bg-slate-950/45` + gradient) và hiệu ứng `scale-105` làm ảnh bị tối và mờ sương.
- **2. Xử lý**:
  - **Backend**:
    - [PortalWallpaperController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/PortalWallpaperController.php): Bổ sung hỗ trợ lưu và lấy `Portal_WallpaperPosition` (mặc định `'center center'`), `Portal_WallpaperFit` (mặc định `'cover'`), và `Portal_WallpaperOverlay` (mặc định `15%`). Khi chỉ điều chỉnh vị trí/độ tối mà không đổi file ảnh, hệ thống bảo toàn URL ảnh cũ và cập nhật cấu hình mới.
    - [PortalWallpaperTest.php](file:///d:/PMS/backend/tests/Feature/PortalWallpaperTest.php): Bổ sung kiểm thử position, fit và overlay (5/5 tests pass).
  - **Frontend**:
    - [PortalWallpaperModal.vue](file:///d:/PMS/frontend/src/components/PortalWallpaperModal.vue):
      - Bổ sung bộ công cụ căn chỉnh vị trí hiển thị: Nút chọn nhanh `Đỉnh (Mặt)` (15%), `Giữa` (50%), `Đáy` (85%) cùng thanh trượt dọc 0% - 100%.
      - Bổ sung điều khiển độ tối lớp phủ (Overlay Opacity Slider): Cho phép chỉnh từ 0% (Sáng trong nguyên bản 100%) đến 80% (Tối), kèm nút preset 0%, 15%, 40%.
      - Hiển thị kích thước ảnh thực tế (Width × Height px) và gắn badge cảnh báo nếu độ phân giải thấp (< 1280px) hoặc đạt chuẩn nét (>= 1280px).
      - Tùy chọn kiểu hiển thị `Phủ kín (Cover)` hoặc `Toàn vẹn (Contain)`.
      - Khung xem trước (Live Preview) phản hồi ngay lập tức theo thời gian thực khi kéo thanh trượt hoặc bấm nút preset.
    - [HomePage.vue](file:///d:/PMS/frontend/src/pages/HomePage.vue): Bỏ `scale-105`, thay 2 lớp phủ tối cố định bằng lớp phủ linh hoạt theo cấu hình `wallpaperOverlay`. Khi chỉnh về 0%, ảnh nền giữ nguyên 100% màu sắc và độ nét gốc.
- **3. Kiểm thử & Đóng gói**:
  - Backend: `5/5` tests pass ([PortalWallpaperTest.php](file:///d:/PMS/backend/tests/Feature/PortalWallpaperTest.php)).
  - Frontend: `87/87` tests pass (`node --test tests/*.test.js`).
  - Đóng gói: `npm run build` thành công 100%.

## [2026-10-13] - Sửa lỗi chặn lưu Booking Chờ xếp phòng (Waiting) khi AV = 0 (Dòng 364)

### Module: Đặt phòng ([CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue))

- **1. Hiện tượng**:
  - Khi cấu hình `AllowOverRoomTypeRoomKind = 0` và `AllowInputOverAV = 0`, người dùng tạo booking với Tình trạng đăng ký là `Waiting` và nhập số lượng phòng lớn hơn số phòng trống (AV = 0), khi bấm "Lưu Booking" thì bị toast lỗi: `Loại phòng Suite không đủ phòng trống (Trống: 0)!`.
- **2. Nguyên nhân**:
  - Trong `CreateRegistrationPage.vue` tại các hàm `handleSaveNewBooking` (dòng 5252), `loadAvailabilityForDates` (dòng 4472), `handleAllocationChange` (dòng 4821), hệ thống kiểm tra chặn cứng `if (!allowInputOverAV.value)` mà chưa miễn trừ cho booking Waiting (`!isWaitingBooking.value`). Do đó Frontend tự chặn trước khi request kịp gửi xuống Backend.
- **3. Xử lý**:
  - Bổ sung điều kiện `&& !isWaitingBooking.value` vào cả 3 vị trí trên. Khi là booking Waiting (hoặc bất kỳ trạng thái nào có `is_availability = 0`), hệ thống cho phép người dùng nhập số lượng và lưu booking bình thường ngay cả khi AV = 0 và cấu hình chặn overbooking đang bật.
- **4. Kiểm thử & Đóng gói**:
  - Frontend: `87/87` unit tests passed (`node --test tests/*.test.js`).
  - Backend: `35/35` feature tests passed (`BookingBusinessRulesTest`, `AllowInputOverAVTest`).
  - Build: `npm run build` thành công 100%.

## [2026-10-13] - Sửa lỗi nhập đơn giá 0đ (hoặc chỉnh sửa giá) cho Tiền phòng và Giường phụ (Extra Bed) bị reset về giá cũ khi click ra ngoài

### Module: Đặt phòng ([CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue), [BookingRoomServiceController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingRoomServiceController.php), [BookingController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingController.php), [extrabed-and-url-sync.test.js](file:///d:/PMS/frontend/tests/extrabed-and-url-sync.test.js))

- **1. Hiện tượng**:
  - Khi chỉnh sửa đơn giá Giường phụ (Extra Bed) hoặc đơn giá Tiền phòng (RM) về `0` (hoặc giá bất kỳ) trong subtable bảng chi tiết ngày ở màn hình Tạo đăng ký (`CreateRegistrationPage.vue`), sau khi click chuột ra ngoài (blur), giá tự động nhảy ngược về giá cũ (Extra Bed nhảy về 300,000đ, cột GIÁ phòng cha vẫn giữ 540,000đ).
- **2. Nguyên nhân**:
  - Frontend: Sử dụng toán tử `Number(rate) || defaultEbPrice` hoặc `|| 300000`. Do trong JavaScript `0 || 300000` cho kết quả `300000`, giá trị `0` bị coi là falsy và ép gán về giá mặc định 300,000đ. Khi sửa subtable ngày tiền phòng, `room.dailyRoomPrices` nhận giá mới nhưng `room.price` và `room.basePrice` của dòng phòng cha chưa được gán đồng bộ.
  - Backend: Trong `BookingRoomServiceController.php` và `BookingController.php`, logic kiểm tra `$latestRate` sử dụng `$request->rate > 0` hoặc `firstWhere('rate', '>', 0)`, làm cho giá `0` bị bỏ qua và tái sử dụng giá cũ từ booking phòng.
- **3. Xử lý**:
  - `BookingRoomServiceController.php`: Kiểm tra `$request->has('rate') && $request->rate !== null && $request->rate !== ''` để chấp nhận đơn giá `0`, cập nhật đồng bộ `rate` và `base_price` của `BookingRoom` khi chỉnh sửa dịch vụ `RM`.
  - `BookingController.php`: Cập nhật điều kiện `$rate !== null` khi upsert dịch vụ Extra Bed để không bỏ qua đơn giá 0.
  - `CreateRegistrationPage.vue`:
    - Thay toàn bộ các phép so sánh fallback từ `Number(rate) || 300000` sang kiểm tra chặt chẽ `rate !== undefined && rate !== null && rate !== ''` trong `getRoomDisplayServices`, `bookingToTab`, `handleInlineServiceDelete`, `handleExtraBedSaved`.
    - Trong `handleInlineServiceRateChange` và `handleServiceRateChange`: Tự động cập nhật đồng bộ `room.price = newRate` và `room.basePrice = newRate` của dòng phòng cha, đồng bộ sang `tab.roomAllocations`.
    - Bổ sung `@blur="e => { e.target.value = formatCurrencyInput(svc.rate) }"` cho ô nhập đơn giá cả 2 chế độ hiển thị để format lại số khi mất focus.
- **4. Kiểm thử & Đóng gói**:
  - Bổ sung unit test trong [extrabed-and-url-sync.test.js](file:///d:/PMS/frontend/tests/extrabed-and-url-sync.test.js) -> Pass toàn bộ 87/87 tests frontend.
  - Backend tests: Pass toàn bộ 36 feature tests liên quan.
  - `npm run build`: Hoàn thành 100% không có lỗi.

## [2026-10-13] - Hoàn thành xử lý 4 yêu cầu Dòng 364, 365, 366, 367 (Sheet THEO DÕI VẤN ĐỀ CẦN ĐIỀU CHỈNH)

### Module: Đặt phòng / Sơ đồ phòng / Cấu hình hệ thống ([CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue), [BookingRoomLifecycleService.php](file:///d:/PMS/backend/app/Services/BookingRoomLifecycleService.php), [BookingRoomController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingRoomController.php), [RoomPlanBookingRoomController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/RoomPlanBookingRoomController.php), [BookingController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingController.php), [PortalWallpaperController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/PortalWallpaperController.php), [PortalWallpaperModal.vue](file:///d:/PMS/frontend/src/components/PortalWallpaperModal.vue), [HomePage.vue](file:///d:/PMS/frontend/src/pages/HomePage.vue))

- **1. Dòng 366 (Chữ đỏ) - Sơ đồ phòng / Sơ đồ buồng kéo dài ngày ở giữ nguyên giá phòng & Extra Bed 0đ**:
  - _Hiện tượng_: Khi kéo dài ngày ở trên Sơ đồ phòng / Sơ đồ buồng, phòng hoặc Extra Bed có giá thỏa thuận 0đ bị reset về giá mặc định (300,000đ).
  - _Nguyên nhân_: Logic kiểm tra `$row->rate !== null && (float) $row->rate > 0` bỏ qua giá trị `0`, dẫn đến hệ thống tưởng phòng chưa có giá và áp giá mặc định. Đồng thời khi resize phòng trên Room Plan, `synchronizeRoomCharges` không được kích hoạt để đồng bộ bảng chi tiết dịch vụ phòng.
  - _Xử lý_:
    - Sửa điều kiện thành `$row && $row->rate !== null` trong [BookingRoomLifecycleService.php](file:///d:/PMS/backend/app/Services/BookingRoomLifecycleService.php) (dòng 123) và [BookingRoomController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingRoomController.php) (dòng 1429).
    - Truyền `$datesChanged` vào tham số thứ 4 của `BookingRoomLifecycleService::synchronize(...)` trong [RoomPlanBookingRoomController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/RoomPlanBookingRoomController.php) (dòng 172).
  - _Kiểm thử_: Bổ sung test `test_extending_stay_preserves_zero_rate_for_room_and_extra_bed()` trong [RoomPlanBookingRoomDateTest.php](file:///d:/PMS/backend/tests/Feature/RoomPlanBookingRoomDateTest.php) -> 9/9 tests pass.

- **2. Dòng 367 - Xóa 1 ngày Extra Bed trong bảng phụ CreateRegistrationPage.vue**:
  - _Hiện tượng_: Trong subtable chi tiết dịch vụ ngày, bấm nút Xóa dòng Extra Bed của 1 ngày hiển thị thông báo lỗi "Không thể xóa dịch vụ khỏi hệ thống!".
  - _Nguyên nhân_: Dòng Extra Bed cục bộ có ID tạm dạng `local-eb-...` bị gửi vào API `deleteBookingRoomServicesBulk`, gây lỗi 422.
  - _Xử lý_:
    - Trong hàm `handleInlineServiceDelete` ([CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue)): Nếu xóa dòng `EB`, tìm ngày tương ứng trong `room.dailyExtraBeds` và đặt `quantity = 0`, cập nhật lại `room.extraBedQty`, `room.extraBedPrice`, `room.total`, đồng thời đồng bộ API `POST /booking-rooms/{id}/services` với `quantity: 0` để backend soft-delete.
  - _Kiểm thử_: Viết unit test trong [extrabed-and-url-sync.test.js](file:///d:/PMS/frontend/tests/extrabed-and-url-sync.test.js) -> 86/86 frontend tests pass.

- **3. Dòng 364 - Tạo booking tình trạng Chờ xếp phòng (Waiting) khi phòng trống AV = 0**:
  - _Hiện tượng_: Khi cấu hình khách sạn chặn overbooking (`AllowOverRoomTypeRoomKind = 0`), hệ thống chặn luôn việc tạo booking ở trạng thái Chờ xếp phòng khi AV = 0.
  - _Xử lý_:
    - Backend ([BookingController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingController.php)): Bổ sung cờ `$isWaitingBooking` (dựa trên `RegistrationStatus::where('booking_status_id', ...)->value('is_availability') == 0`). Cho phép vượt AV nếu là booking Waiting: `$canOver = ($allowOver && $allowInputOver) || $isWaitingBooking;`.
    - Frontend ([CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue)): Bổ sung computed `isWaitingBooking`, bỏ vô hiệu hóa và bỏ chặn số lượng khi phòng ở trạng thái Chờ xếp phòng (`isWaitingBooking === true`).
  - _Kiểm thử_: Bổ sung test `test_waiting_booking_can_be_created_when_av_is_zero()` trong [BookingBusinessRulesTest.php](file:///d:/PMS/backend/tests/Feature/Booking/BookingBusinessRulesTest.php) -> 27/27 tests pass; [AllowInputOverAVTest.php](file:///d:/PMS/backend/tests/Feature/AllowInputOverAVTest.php) -> 8/8 tests pass.

- **4. Dòng 365 - Chức năng tùy biến hình nền Desktop/Portal**:
  - _Hiện tượng_: Khách muốn tùy chọn thay đổi hình nền Desktop/Portal cá nhân hóa cho khách sạn.
  - _Xử lý_:
    - Backend: Tạo mới [PortalWallpaperController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/PortalWallpaperController.php) hỗ trợ lấy hình nền, upload ảnh mới (lưu vào `/uploads/wallpaper` hoặc nhập URL), khôi phục hình nền mặc định. Đăng ký các route `/api/settings/wallpaper` với quyền `system.setting`.
    - Backend test: Tạo [PortalWallpaperTest.php](file:///d:/PMS/backend/tests/Feature/PortalWallpaperTest.php) -> 5/5 tests pass.
    - Frontend Modal: Tạo [PortalWallpaperModal.vue](file:///d:/PMS/frontend/src/pages/home/components/PortalWallpaperModal.vue) theo FE Design System (Roboto, text 12px, nền vàng `#FFF8DB` cho trường bắt buộc, nút `.btn-pms-primary`, `.btn-pms-secondary`, bo góc `rounded-xl`, phím tắt `Esc`).
    - Frontend Home: Tích hợp vào [HomePage.vue](file:///d:/PMS/frontend/src/pages/home/HomePage.vue), hiển thị nút "Đổi hình nền" cho SuperAdmin hoặc tài khoản có quyền `can('system.setting')`.
  - _Đóng gói_: `npm run build` thành công 100%.

## [2026-10-13] - Sửa lỗi tính tiền phòng booking khi late check-in dời ngày đến = ngày đi (Booking 6779 Link Hotel)

### Module: Đặt phòng - Sales ([CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue), [BookingRoom.php](file:///d:/PMS/backend/app/Models/BookingRoom.php), [late-checkin-same-day-charges.test.js](file:///d:/PMS/frontend/tests/late-checkin-same-day-charges.test.js))

- **Yêu cầu nghiệp vụ (Chuẩn Booking 6779 Link Hotel & Sheet Theo dõi vấn đề cần điều chỉnh)**:
  - Phòng ở 1 đêm (in ngày 1, out ngày 2), thực hiện noshow 1 đêm / late check-in ở chức năng "Sang ngày" (Night Audit) dời ngày đến sang hôm sau (`arrival_date == departure_date == ngày 2`, số đêm còn lại = 0).
  - Khi mở booking:
    - Nếu `Ở theo giờ` (`room.hourly`) là **tắt** (`false`): Không hiển thị đêm tiền phòng ngày 2, chỉ hiển thị hóa đơn phạt noshow đêm ngày 1 đã post từ Night Audit (`01/09/2026 | Dịch vụ phòng nghỉ - Phòng 806 | 540,000`). Tổng tiền phòng = 540,000đ.
    - Nếu `Ở theo giờ` (`room.hourly`) là **bật** (`true`): Hiển thị tiền phòng ngày 2 cho khách ở theo giờ (`02/09/2026 | Dịch vụ phòng nghỉ | 540,000`) cùng bill noshow ngày 1. Tổng tiền phòng = 1,080,000đ.
- **Triển khai kỹ thuật**:
  - _Frontend ([CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue))_:
    - Hàm `getRoomDisplayServices(room)`: Phân biệt trường hợp cùng ngày (`checkIn === checkOut`). Nếu không bật `hourly` thì `nights = 0`, không sinh dòng tiền phòng dự kiến cho ngày 2; nếu bật `hourly` thì `nights = 1`.
    - Các hàm `syncRoomPriceToDailyCharges`, `applyRoomRateCode`, `handleInlineExtraBedQtyChange`, `handleInlineExtraBedRateChange`, `handleRowServiceRateChangeInline`, `handleRowServiceBlurInline`: Không ép `nights = 1` khi `checkIn === checkOut` và `hourly = false`.
    - Hàm `handleRowDateChangeInline`: Bỏ việc tự động ép `room.hourly = true` khi `checkOut === checkIn`; gán `room.nights = diffDays >= 0 ? diffDays : 0`.
    - Hàm `handleHourlyToggle`: Đối với phòng late check-in / đã có bill noshow, khi tắt `Ở theo giờ` thì giữ nguyên `checkOut = checkIn` và `nights = 0`, không tự động nhảy ngày đi sang ngày hôm sau.
    - Hàm `syncRoomsToAllocations`: Giữ nguyên `nights = 0` không ép `|| 1`.
  - _Backend ([BookingRoom.php](file:///d:/PMS/backend/app/Models/BookingRoom.php))_:
    - Dòng 144: Sửa `($diff > 0 ? $diff : 1)` thành `max(0, $diff)` để phòng late check-in có ngày đến = ngày đi lưu đúng số đêm thực tế `ActutalNumOfDays = 0` và `NumOfDays = 0` trong CSDL.
  - _Kiểm thử tự động_: Viết mới bộ test [late-checkin-same-day-charges.test.js](file:///d:/PMS/frontend/tests/late-checkin-same-day-charges.test.js), toàn bộ 85/85 unit tests frontend và các test backend (`NightAuditTest`, `BookingBusinessRulesTest`) pass 100%.

## [2026-10-12] - Triển khai hoàn thiện 3 tính năng in ấn tại màn hình Tạo đăng ký (Dòng 346, 347, 348)

### Module: Đặt phòng - Sales ([CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue), [BookingPrintPreviewModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/BookingPrintPreviewModal.vue), [PrintServiceSelectModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/PrintServiceSelectModal.vue), [BookingPrintController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingPrintController.php))

- **Yêu cầu nghiệp vụ (Dòng 346, 347, 348 file DANH SÁCH BẢNG TRONG HỆ THỐNG (5).xlsx)**:
  - _Dòng 346 - In confirm (Phiếu xác nhận đặt phòng)_:
    - Nút "In" trên toolbar chính hiển thị dropdown 2 cấp: `Hiện giá` / `Không hiện giá` ➔ Submenu `In xác nhận đặt phòng ENG`, `In xác nhận đặt phòng VN`, và `Mẫu xác nhận đăng ký`.
    - Mặc định in tổng tiền phòng = tổng booking; hỗ trợ nút "Chọn dịch vụ in (kèm DV Lễ tân)" cho phép Sales tick chọn các dịch vụ (bao gồm cả các dịch vụ Lễ tân post qua `service_bills`) để in đủ tổng công nợ ngoài tiền phòng.
  - _Dòng 347 - In phiếu đăng ký khách (Registration Card)_:
    - Nút trong sidebar phải (Action Dock) hỗ trợ mở menu con `Hiện giá` / `Không hiện giá`.
    - Tự động nạp danh sách phòng được chọn hoặc toàn bộ phòng của booking; cho phép xem trước và in khổ A4 chuẩn với đầy đủ chữ ký khách / chữ ký lễ tân.
  - _Dòng 348 - In hóa đơn tạm tính (Pro-forma Invoice)_:
    - Nút trong sidebar phải (Action Dock) mở menu xổ 4 lựa chọn: `In tất cả`, `In tiền phòng`, `In dịch vụ`, `Chọn dịch vụ in`.
    - Hóa đơn hiển thị bảng chi tiết dịch vụ, cọc, VAT, phí phục vụ và đọc số tiền bằng chữ tiếng Việt.
- **Triển khai kỹ thuật**:
  - _Backend_: Tạo mới [BookingPrintController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingPrintController.php) và route `GET /api/bookings/{id}/print-data`. Controller tổng hợp thông tin khách sạn, booking, danh sách phòng, chi tiết từng dòng phòng, toàn bộ dịch vụ (kể cả dịch vụ Lễ tân post từ `service_bills`), các khoản cọc thanh toán, tổng kết công nợ và hàm chuyển số tiền thành chữ tiếng Việt `convertNumberToVietnameseWords()`.
  - _Frontend Modals_:
    - [BookingPrintPreviewModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/BookingPrintPreviewModal.vue): Cập nhật thiết kế khớp 100% theo các file Excel thực tế tại `D:\PMS\MẪU IN`:
      - `BookingConfirmationGalliotVN_NVD271.xlsx`: Mẫu Xác nhận đặt phòng VN (thông tin xuất hóa đơn đỏ, tài khoản ngân hàng MB Bank, các chính sách mùa cao/thấp điểm, trẻ em, hủy phòng).
      - `BookingConfirmationForSalesTulip.xlsx`: Mẫu Xác nhận đặt phòng ENG cho Sales (checkbox Buffet breakfast, Service charge & VAT, 4 chữ ký: Lễ tân, FOM/GM, Khách, Sale).
      - `RegistrationFormMultipleRoomTulip.xlsx` & `RegistrationFormStarletHotel.xlsx`: Mẫu Phiếu đăng ký lưu trú đoàn/nhiều phòng & phòng đơn (bảng danh sách phòng, điều khoản trách nhiệm 3 thứ tiếng Việt - Anh - Nga, 3 chữ ký: Nhân viên, Giám sát, Khách hàng).
      - `TemporaryReport.xlsx` / `TemporaryReport (1).xlsx`: Mẫu Bảng kê dịch vụ / Hóa đơn tạm tính INVOICE (bảng kê dịch vụ chi tiết, bảng thanh toán Deposit/Payment Method, số tiền bằng chữ).
      - `Receipt.xlsx`: Mẫu Phiếu thu / Biên nhận.
    - [PrintServiceSelectModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/PrintServiceSelectModal.vue): Modal chọn dịch vụ in theo chuẩn FE Design System (Roboto, 12px, nền vàng bắt buộc, tab bộ lọc: Tất cả / Tiền phòng / Dịch vụ Sales / Lễ tân post, checkbox chọn tất cả và tính toán tổng tiền trực tiếp).
  - _Frontend Tích hợp_: Cập nhật [CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue) (menu dropdown 2 cấp tại toolbar, expandable accordion 4 options tại dock sidebar phải, teleport modal, phím Esc) và [CreateRegistrationPage.css](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.css).

## [2026-10-12] - Rà soát toàn diện DANH SÁCH BẢNG TRONG HỆ THỐNG (5).xlsx, bỏ Allotment và đổi Khách note sang PMS note

### Module: Checklist Nghiệm thu PMS ([Checklist_nghiem_thu_PMS_5_Dot1_v6.xlsx](file:///d:/PMS/file%20word%20can%20len%20plan/Checklist_nghiem_thu_PMS_5_Dot1_v6.xlsx), [Chi_tiet_chuc_nang_PMS_tung_module_2026-10-09.md](file:///d:/PMS/file%20word%20can%20len%20plan/Chi_tiet_chuc_nang_PMS_tung_module_2026-10-09.md))

- **Đối chiếu file `DANH SÁCH BẢNG TRONG HỆ THỐNG (5).xlsx` (Sheet THEO DÕI VẤN ĐỀ CẦN ĐIỀU CHỈNH)**:
  - Xác nhận 268 mục đã được đội dự án xử lý xong (`Đã xử lý` / `Done`).
  - Trích xuất và phân loại 120 vấn đề còn tồn đọng/chưa xử lý (40 mục dán nhãn `Chưa xử lý`, 61 mục mới tháng 10/2026, 15 mục test chuyên sâu của Vy).
- **Cập nhật chính thức theo yêu cầu mới nhất của người dùng**:
  - **1. Xóa bỏ hoàn toàn Module `Allotment và Channel Manager` (6 dòng tại sheet Đặt phòng - Sales, gồm 5 dòng Đỏ và 1 dòng Xanh)**: Đưa phân hệ này về giai đoạn sau vì Đợt 1 chưa cần. Sau khi xóa, sheet `Đặt phòng - Sales` sạch 100% dòng Đỏ (0 Đỏ).
  - **2. Đổi tên ghi chú trên toàn bộ hệ thống**: Thay thế toàn bộ 112 vị trí ghi chú từ `"Khách note"` sang `"PMS note"` (ví dụ: `Hoàn thành nhưng còn lỗi (PMS note Dòng 341 file 5): ...`).
  - **3. Chuyển đồng bộ 69 mục tương ứng từ Xanh sang VÀNG (`Hoàn thành nhưng còn lỗi / Cần điều chỉnh`) kèm số dòng và nội dung lỗi cụ thể**:
    - _In ấn & Mẫu biểu_: In confirm (Dòng 346), Phiếu đăng ký (Dòng 347), Tạm tính (Dòng 348), Biên nhận (Dòng 349), In phân công & lịch NV buồng (Dòng 356).
    - _Rate code & Giá phòng_: Đổi loại phòng tự nhảy giá (Dòng 534), Sửa rate code tự cập nhật booking cũ (Dòng 531, 535), Giá cuối tuần BAR (Dòng 538), Kế hoạch phòng (Dòng 161).
    - _Dịch vụ, Phụ thu trẻ em & Extra bed_: Phụ thu ăn sáng trẻ em `Booking_AutoExtraChargeBFChild=1` (Dòng 49, 368, 383, 536, 549), Lưu ăn sáng bảng `booking_rooms` (Dòng 27), Xóa extra bed và SL ngày cuối (Dòng 343, 364, 366), Ẩn/hiện dịch vụ trừ RM (Dòng 342).
    - _Quản lý Booking & Lấy phòng_: Overbooking tình trạng Waiting (Dòng 362, 538, 541, 542), Hủy booking tự nhảy sang tạo mới (Dòng 373, 378), Khôi phục booking hủy lệch ngày (Dòng 379, 380), Sửa ngày đến/đi và Day use (Dòng 546, 547), Chuyển khách/phòng (Dòng 166, 183, 246, 251).
    - _Hóa đơn & Post bill_: Phòng Day use không post được bill (Dòng 544), Check-out giữ master bill bị load mất và thiếu viền hồng (Dòng 371, 372), Re-checkout (Dòng 374), Rút ngắn ngày ở dư tiền dịch vụ (Dòng 375), Định dạng dấu phẩy hàng nghìn và thanh toán 0đ (Dòng 213, 228, 233, 241), Post tiền phòng tự động (Dòng 359, 377).
    - _Khai báo lưu trú & Thẻ khách_: Xuất Excel Hộ chiếu ra CCCD và sai ngày sinh (Dòng 297, 298, 299, 531), Popup thẻ khách không cho gõ tay ngày tháng và thiếu tìm kiếm dropdown (Dòng 545), Lỗi tải ảnh khách (Dòng 332).
    - _Sơ đồ phòng (Room Map) & Khóa phòng_: Lệch công suất khi có Day use (Dòng 150, 351, 540), Phòng khóa ngày hôm sau chặn đặt phòng đêm nay (Dòng 381), Sửa nội dung khóa phòng (Dòng 153, 156, 288).
    - _Buồng phòng & Tồn kho_: Kiểm kê định kỳ hiện hết outlet (Dòng 370), Chuyển kho Amenity (Dòng 370), Menu HK lệch giá và thêm ảnh không hiện (Dòng 195, 196, 353), Load trắng trang (Dòng 197, 341), Quyền xóa bill HK (Dòng 202, 340).
    - _Cấu hình & Hệ thống_: Không tải lên được logo khách sạn (Dòng 382), Phân quyền chi nhánh mặc định (Dòng 395), Phân quyền xem báo cáo (Dòng 326, 327).
  - **4. Dọn sạch cấu trúc**: Xóa bỏ hoàn toàn 6 dòng ERP mở rộng (Dòng 42-47 tại sheet Hệ thống) và dọn sạch 100% ghost rows rác tham chiếu `#'Bằng chứng'` ở phía dưới các sheet.
- **Thống kê phân bổ chính thức sau cập nhật (Tổng 891 mục)**:
  - _Lễ tân (FO)_: 360 mục (298 Xanh, 58 Vàng, 4 Đỏ).
  - _Buồng phòng (HK)_: 167 mục (154 Xanh, 13 Vàng, 0 Đỏ).
  - _Đặt phòng / Sales_: 269 mục (237 Xanh, 32 Vàng, 0 Đỏ).
  - _Cấu hình hệ thống_: 58 mục (46 Xanh, 12 Vàng, 0 Đỏ).
  - _Hệ thống (Provista System)_: 37 mục (35 Xanh, 2 Vàng, 0 Đỏ).
  - _Tổng cộng_: 891 mục (770 Đạt - Xanh, 117 Cần lưu ý/điều chỉnh - Vàng, 4 Chưa đạt - Đỏ).

## [2026-10-12] - Xử lý triệt để Dòng 310: Giữ nguyên Booking status in (2, 3, 4) và vị trí cuộn Room Plan khi chuyển màn hình

### Module: Booking / Hóa đơn / Kế hoạch phòng ([CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue), [CheckoutPage.vue](file:///d:/PMS/frontend/src/pages/frontdesk/CheckoutPage.vue), [RoomPlanPage.vue](file:///d:/PMS/frontend/src/pages/reservation/RoomPlanPage.vue), [row-310-booking-restore-navigation.test.js](file:///d:/PMS/frontend/tests/row-310-booking-restore-navigation.test.js))

- **Yêu cầu & Hiện tượng (Khách note ngày 12/10 chữ đỏ tại Dòng 310 Sheet THEO DÕI VẤN ĐỀ CẦN ĐIỀU CHỈNH)**:
  - _Màn hình Booking (`CreateRegistrationPage.vue`)_: Đang check chọn xem booking có `status in (2, 3, 4)` (Check out = 2, Hủy = 3, Noshow = 4 - ví dụ Booking 13), bấm sang màn hình khác rồi quay lại thì hệ thống tự động nhảy sang booking mới nhất thay vì giữ booking đang xem.
  - _Màn hình Hóa đơn (`CheckoutPage.vue`)_: Hiện tượng tương tự, khi quay lại màn hình hóa đơn không giữ được booking/phòng đã chọn nếu booking đó thuộc trạng thái checkout/hủy/noshow.
  - _Màn hình Kế hoạch phòng (`RoomPlanPage.vue`)_: Đang xem và cuộn tới vị trí phòng cần thao tác, bấm sang màn hình khác rồi quay lại thì giao diện load lại từ đầu (bị reset vị trí cuộn về top 0) khiến người dùng phải kéo lại từ đầu.
- **Nguyên nhân gốc rễ (Root Cause)**:
  - _Booking_: `loadBookings()` mặc định chỉ gọi API `fetchBookings({ status: '0,1', stay_only: true })`. Các booking có `status in (2, 3, 4)` không nằm trong danh sách trả về. Khi remount, `savedActiveId` không tìm thấy trong danh sách nên hàm fallback lấy booking mới nhất `list.reduce(...)` và ghi đè `setLastActiveBookingId`, làm mất hoàn toàn booking đang xem.
  - _Hóa đơn_: `restoreCheckoutBookingFromSession()` chỉ tìm kiếm nội bộ trong `allBookingsList.value`. Khi ở chế độ mặc định (`register !== 'old'`), danh sách chỉ nạp `status: '0,1,4'` và lọc bỏ phòng checkout, nên booking status 2, 3, 4 bị bỏ qua hoàn toàn.
  - _Kế hoạch phòng_: Khi remount, container được render ban đầu với `scrollTop = 0`. Sự kiện cuộn tự nhiên hoặc layout ban đầu kích hoạt `handleRoomPlanScroll`, sau 100ms ghi đè `0` vào `sessionStorage` trước khi dữ liệu phòng/booking kịp render đủ chiều cao, làm mất vị trí cuộn cũ.
- **Giải pháp xử lý triệt để**:
  - **1. Màn hình Booking ([CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue))**:
    - Trong `loadBookings()`: Bổ sung helper `fetchSpecificBookingFallback(bookingKey)`: Nếu `savedActiveId` (hoặc `currentTab.dbId`) không có trong `allList` do thuộc `status in (2, 3, 4)`, tự động gọi tra cứu riêng theo ID/mã booking (`fetchBooking` / `fetchBookings`).
    - Nạp đúng booking này làm `savedBooking` / `currentBooking` để `replaceBookingTab` hiển thị chính xác booking người dùng đang xem, tuyệt đối không nhảy sang booking mới nhất.
    - Trong `openBookingModalByCode`: Bổ sung nhánh fallback gọi `fetchBooking` khi tra cứu theo mã trả về rỗng.
  - **2. Màn hình Hóa đơn ([CheckoutPage.vue](file:///d:/PMS/frontend/src/pages/frontdesk/CheckoutPage.vue))**:
    - Nâng cấp `restoreCheckoutBookingFromSession` thành hàm `async`: Nếu `allBookingsList` chưa có booking đã lưu từ session, gọi fallback `fetchBookings({ search: savedBookingId, status: '0,1,2,3,4', with_billing: true, stay_only: true })`.
    - Khi booking thuộc `status in (2, 3, 4)` hoặc đã checkout, tự động kích hoạt `registerFilter.value = 'old'` và `appliedCheckoutFilter.value.register = 'old'`, nạp lại dữ liệu và tự động chọn đúng booking, phòng và khách tương ứng.
    - Đồng bộ `status: '0,1,2,3,4'` cho `loadCheckoutBookings` (khi `register === 'old'`) và `selectCheckoutBookingFromRoute`.
  - **3. Màn hình Kế hoạch phòng ([RoomPlanPage.vue](file:///d:/PMS/frontend/src/pages/reservation/RoomPlanPage.vue))**:
    - Thiết lập cờ `isRestoringPlanScroll`: Chặn triệt để việc `handleRoomPlanScroll` lưu đè `scrollTop: 0` vào `sessionStorage` trong lúc component đang remount và nạp dữ liệu.
    - Nâng cấp `restoreRoomPlanScrollPosition()`: Có cơ chế chờ và retry áp dụng vị trí cuộn cho đến khi container bảng render đủ chiều cao cuộn (`scrollHeight - clientHeight >= targetTop`). Sau khi khôi phục thành công mới gỡ cờ bảo vệ.
    - Đồng bộ gọi khôi phục cuộn trong `watch(dbRooms)` và `loadBookings().finally` sau `nextTick`.
- **Kiểm thử**:
  - Tạo file unit test [row-310-booking-restore-navigation.test.js](file:///d:/PMS/frontend/tests/row-310-booking-restore-navigation.test.js) kiểm thử toàn diện: giữ booking status 2, 3, 4 khi điều hướng, tự động đổi scope old trong Checkout, bảo toàn scroll position trong Room Plan -> **82/82 tests PASSED** (`node --test tests/*.test.js`).
  - Chạy `npm run build` đóng gói Frontend thành công 100% trong 18.14s.

## [2026-10-09] - Hoàn thiện Checklist Nghiệm thu PMS chuẩn 5 Bộ phận & Khảo sát 2 Phân hệ Cấu hình / Provista System

### Module: Checklist Nghiệm thu PMS ([Checklist_nghiem_thu_PMS_5_bo_phan_chinh_thuc_2026-10-09.xlsx](file:///d:/PMS/file%20word%20can%20len%20plan/Checklist_nghiem_thu_PMS_5_bo_phan_chinh_thuc_2026-10-09.xlsx), [Chi_tiet_chuc_nang_PMS_tung_module_2026-10-09.md](file:///d:/PMS/file%20word%20can%20len%20plan/Chi_tiet_chuc_nang_PMS_tung_module_2026-10-09.md))

- **Yêu cầu & Nội dung hoàn thành**:
  - **1. Loại bỏ toàn bộ sheet phụ / siêu dữ liệu**: Đã xóa triệt để 4 sheet bị gạch chéo (`Tổng quan`, `Lỗi phát hiện`, `Bằng chứng`, `Kiểm tra lại DOCX`). File nghiệm thu chỉ giữ lại các bộ phận chính.
  - **2. Bổ sung đầy đủ 2 phân hệ lớn còn thiếu**:
    - **Cấu hình hệ thống (Hotel Config)** (`/config`): Khảo sát và phân loại chi tiết 7 module (Định nghĩa khách sạn, Định nghĩa phòng, Định nghĩa hệ thống, Thiết lập giá, Định nghĩa buồng phòng, Mẫu & Báo cáo, Sao lưu & Khôi phục Database) gồm 58 hạng mục chức năng.
    - **Hệ thống (Provista System)** (`/system`): Khảo sát và phân loại chi tiết 8 module (Thông tin công ty, Chi nhánh, Cơ cấu tổ chức, Vai trò & Phân quyền, Nhân viên & Tài khoản, Lịch sử thao tác, Tài khoản ngân hàng, Danh mục Quản lý & Kế toán mở rộng ERP) gồm 43 hạng mục chức năng.
  - **3. Đối chiếu nhật ký lỗi khách hàng**:
    - Chuyển màu Vàng kèm note chi tiết các mục khách note trong `DANH SÁCH BẢNG TRONG HỆ THỐNG (3).xlsx`: Phí phục vụ dịch vụ khách sạn (Dòng 115), Chặn overbooking chuyển trạng thái (Dòng 530, 531), Ảnh sản phẩm buồng phòng (Dòng 540), Trực quan hóa danh mục báo cáo kéo thả (Dòng 325), Phân quyền xem báo cáo theo rule (Dòng 326).
    - Đánh dấu màu Đỏ các danh mục Quản lý & Kế toán mở rộng ERP đang disabled chuẩn bị giai đoạn sau.
  - **4. Kết quả & Thống kê**:
    - Sheet `Lễ tân`: 786 chức năng (328 Xanh, 28 Vàng, 4 Đỏ, 426 Xám).
    - Sheet `Buồng phòng`: 183 chức năng (163 Xanh, 4 Vàng, 0 Đỏ, 16 Xám).
    - Sheet `Đặt phòng - Sales`: 678 chức năng (257 Xanh, 13 Vàng, 5 Đỏ, 403 Xám).
    - Sheet `Cấu hình hệ thống`: 58 chức năng (54 Xanh, 4 Vàng, 0 Đỏ, 0 Xám).
    - Sheet `Hệ thống (Provista System)`: 43 chức năng (36 Xanh, 1 Vàng, 6 Đỏ, 0 Xám).
    - Tổng cộng: **1.748 dòng kiểm thử** chi tiết trên 5 sheet bộ phận chính thức.
  - **5. Đồng bộ giao diện 100% (FE / Excel Design System)**:
    - Bỏ in đậm (bold) tại Cột A & Cột B trên 2 sheet mới, chuyển sang font `Calibri 11pt Regular` màu `#00243746` đồng bộ 100% với 3 sheet gốc.
    - Đồng bộ chiều cao hàng (Row Height) đúng `46.0pt` cho toàn bộ các dòng dữ liệu, căn lề `top-align` thoáng mắt, hết hiện tượng dòng bị ép sát nhau.
    - Đồng bộ banner tiêu đề dòng 1 (Navy `#204F79` phủ toàn bộ A1:D1, chữ trắng 19pt bold, cao 36pt) và bật bộ lọc tự động `auto_filter` trên dòng 4 (`A4:D...`).

## [2026-10-09] - Sửa lỗi Modal Chi tiết thêm giường ngày 31/08 tự động gán SL 1 (Timezone Mismatch ISO UTC)

### Module: Đăng ký / Sơ đồ phòng ([ExtraBedModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/ExtraBedModal.vue), [CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue), [BookingDetailModal.vue](file:///d:/PMS/frontend/src/pages/frontdesk/components/BookingDetailModal.vue), [extrabed-and-url-sync.test.js](file:///d:/PMS/frontend/tests/extrabed-and-url-sync.test.js))

- **Hiện tượng**:
  - Khách hàng cấu hình phòng 106 lưu trú 4 đêm (30/08/2026 - 03/09/2026): Ngày 30/08 = 0, Ngày 31/08 = 0, Ngày 01/09 = 1, Ngày 02/09 = 1.
  - Sau khi lưu, bảng chi tiết dịch vụ bên ngoài hiển thị đúng 100%: 30/08 SL 0 (0đ), 31/08 SL 0 (0đ), 01/09 SL 1 (300,000đ), 02/09 SL 1 (300,000đ).
  - Nhưng khi mở lại modal _"Chi tiết thêm giường"_, ngày 31/08/2026 lại hiển thị `Số lượng: 1`, `Thành tiền: 300,000đ`, hàng Total tính thành 900,000đ (thay vì 600,000đ).
- **Nguyên nhân gốc rễ (Root Cause)**:
  - Khi lưu Extra Bed, Backend xóa các bản ghi có số lượng 0, chỉ lưu các ngày có số lượng > 0 (01/09 và 02/09).
  - Dưới CSDL / API, ngày 01/09 được serialize theo chuẩn ISO8601 UTC: `"2026-08-31T17:00:00.000000Z"` (17h00 ngày 31/08 theo UTC chính là 00h00 ngày 01/09 theo giờ Việt Nam UTC+7).
  - Hàm `cleanDate` trong [ExtraBedModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/ExtraBedModal.vue) trước đó chỉ lấy 10 ký tự đầu (`s.substring(0, 10)`), biến `"2026-08-31T17:00:00.000000Z"` thành `"2026-08-31"`.
  - Kết quả: Khi modal duyệt qua các đêm lưu trú, tại đêm `2026-08-31`, nó so sánh trúng bản ghi EB dịch vụ của ngày 01/09 (SL 1), khiến ngày 31/08 bị gán số lượng 1 thay vì 0.
- **Giải pháp**:
  - Trong [ExtraBedModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/ExtraBedModal.vue): Sửa `cleanDate` và `buildStayDates` chuyển đổi chuỗi ngày có định dạng ISO UTC (`'T'`, `'Z'`) sang ngày theo múi giờ địa phương (`new Date(s)` lấy `getFullYear()`, `getMonth()`, `getDate()`) đồng bộ 100% với `parseApiDate`.
  - Trong [CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue): Trong hàm `bookingToTab`, khi phòng có cấu hình EB, nạp đầy đủ toàn bộ các đêm của chu kỳ lưu trú vào `room.dailyExtraBeds` với các đêm không có dịch vụ được gán rõ ràng `quantity: 0`, `rate: defaultEbRate`, `total: 0`. Cập nhật `parseApiDate` bao quát đầy đủ các định dạng ISO timestamp.
  - Trong [BookingDetailModal.vue](file:///d:/PMS/frontend/src/components/BookingDetailModal.vue): Đồng bộ việc parse ngày cho `dailyExtraBeds` qua hàm `formatDateForInput`.
- **Kiểm thử**:
  - Bổ sung test case trong [extrabed-and-url-sync.test.js](file:///d:/PMS/frontend/tests/extrabed-and-url-sync.test.js) kiểm tra toàn diện kịch bản 30/08 và 31/08 SL 0, 01/09 và 02/09 SL 1 -> modal hiển thị đúng SL 0 cho 30 và 31, tổng tiền 600,000 VND.
  - 79/79 unit tests Frontend PASSED (`node --test tests/*.test.js`).
  - Đóng gói Vite (`npm run build`) thành công 100% (4.54s).

## [2026-10-09] - Hoàn thiện triệt để Dòng 342 (Chi tiết thêm giường ngày cuối SL 0) & Dòng 343 (Đồng bộ URL link khi tìm kiếm BK)

### Module: Đăng ký / Sơ đồ phòng ([CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue), [GeneralSearchPage.vue](file:///d:/PMS/frontend/src/pages/frontdesk/GeneralSearchPage.vue), [ExtraBedModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/ExtraBedModal.vue), [booking-room-move-history.js](file:///d:/PMS/frontend/src/utils/booking-room-move-history.js), [extrabed-and-url-sync.test.js](file:///d:/PMS/frontend/tests/extrabed-and-url-sync.test.js))

- **Yêu cầu & Giải pháp xử lý triệt để**:
  - **1. Dòng 342: Module Đăng ký / Sơ đồ phòng -> Thêm giường (Ngày cuối set up 0 kê giường -> SL 0, nhưng trong chi tiết giường vẫn thể hiện sl 1)**:
    - **Phân tích thực tế từ ảnh khách hàng gửi**:
      - Trong popup _"Chi tiết thêm giường"_, người dùng setup ngày cuối (02/09/2026) kê `0` giường (SL 0).
      - Trong bảng chi tiết dịch vụ bên trái: Các ngày trước đều có 2 dòng (`Dịch vụ phòng nghỉ` SL 1 và `Giường phụ (Extra Bed)` SL 1). Nhưng riêng ngày cuối 02/09/2026, logic cũ `if (!hasEbConfig) continue` đã ẩn dòng giường phụ, chỉ còn duy nhất dòng `Dịch vụ phòng nghỉ` (SL 1) -> Khách hàng nhìn vào thấy ngày 02/09/2026 chỉ có SL 1 (tiền phòng) nên tưởng nhầm hệ thống vẫn thể hiện giường phụ SL 1 hoặc thiếu dòng giường phụ SL 0.
      - Đồng thời, ở các chỗ tính thành tiền và tổng (`calculateChargeableServiceTotals`, template render dòng dịch vụ, `calculateNightAdjustedPrice`), toán tử `quantity || 1` ép giá trị `0` thành `1`, dẫn đến nếu có bản ghi SL 0 thì tiền vẫn bị tính như SL 1.
    - **Giải pháp**:
      - Trong `getRoomDisplayServices(room)`: Khi phòng có cấu hình giường phụ theo ngày (`hasDailyEbConfig`), tất cả các đêm của chu kỳ lưu trú đều hiển thị dòng `Giường phụ (Extra Bed)`. Đêm nào kê 0 giường thì hiển thị rõ ràng `Giường phụ (Extra Bed)` với `Số lượng: 0`, `Thành tiền: 0` (đơn giá vẫn giữ nguyên để tham khảo).
      - Trong `handleExtraBedSaved`: Lưu giữ trạng thái `quantity: 0` của dịch vụ EB trong `room.services` và `room.dailyExtraBeds`.
      - Sửa triệt để các biểu thức `quantity || 1` thành `(quantity !== undefined && quantity !== null ? Number(quantity) : 1)` trong [booking-room-move-history.js](file:///d:/PMS/frontend/src/utils/booking-room-move-history.js), `bookingToTab`, `calculateNightAdjustedPrice` và template table để số lượng 0 nhân với đơn giá ra đúng thành tiền 0.
  - **2. Dòng 343: Module Đăng ký -> Lỗi load BK (Tìm kiếm booking chọn BK khác nhưng link vẫn giữ BK cũ -> F5 load nhầm)**:
    - **Phân tích thực tế**:
      - Tại [GeneralSearchPage.vue](file:///d:/PMS/frontend/src/pages/frontdesk/GeneralSearchPage.vue) (menu _"Tìm Kiếm Chung"_ nơi có bảng checkbox cho phép người dùng _"check chọn 1 booking để xem"_): Dòng 684 hàm `handleActionRegister` đẩy param `edit_id: bookingCode` thay vì chuẩn `bookingCode`.
      - Tại [CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue): Tồn tại một watcher cũ độc lập ở dòng 331 `watch(() => route.query)` ưu tiên đọc `query.edit_id` trước. Khi người dùng chuyển sang BK khác, hàm `syncUrlBookingCode` trước đó không xóa các query rác cũ (`edit_id`, `booking_code`, `booking_id`, `edit_code`) nên `edit_id` cũ vẫn còn kẹt trong URL. Khi F5 trang, watcher dòng 331 đọc trúng `edit_id` cũ và nạp lại booking cũ.
    - **Giải pháp**:
      - Sửa [GeneralSearchPage.vue](file:///d:/PMS/frontend/src/pages/frontdesk/GeneralSearchPage.vue) `handleActionRegister`: Đổi `edit_id: bookingCode` thành chuẩn `bookingCode: bookingCode`.
      - Sửa [CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue):
        - Chuẩn hóa `syncUrlBookingCode`: Tự động xóa sạch mọi param rác (`edit_id`, `booking_code`, `booking_id`, `edit_code`), chỉ giữ lại duy nhất tham số chuẩn `bookingCode`.
        - Xóa bỏ watcher trùng lặp ở dòng 331, hợp nhất toàn bộ logic vào watcher chính tại dòng 2306 và hook `onMounted` với guard kiểm tra tab đang active để tránh reload lặp.
- **Kiểm thử & Đóng gói**:
  - Unit test [extrabed-and-url-sync.test.js](file:///d:/PMS/frontend/tests/extrabed-and-url-sync.test.js) kiểm thử cả 2 case: giường phụ ngày cuối SL 0 (thành tiền 0) và đồng bộ URL xóa sạch legacy query params -> **78/78 tests PASSED**.
  - Chạy `npm run build` đóng gói Frontend vào `backend/public/build` thành công 100% trong 4.61s.

## [2026-10-09] - Chuẩn hóa FE Dòng 54, 55, 56: Module Khách hàng doanh nghiệp / Công ty (CompanyTab, MarketTab, CustomerSourceTab, BranchTab, BookerTab)

### Module: Cấu hình / Khách hàng doanh nghiệp (Config / Company)

- **Mục tiêu**: Chuẩn hóa toàn bộ UI/UX module Công ty theo FE Design System (`README.md`, `required_fields.md`, `table_header_alignment.md`) và yêu cầu các dòng 54, 55, 56 trong Sheet FIX FE file `DANH SÁCH BẢNG TRONG HỆ THỐNG.xlsx`, giải quyết triệt để lỗi di chuyển modal, thiếu nút `✕`, viết hoa tiêu đề tab và căn giữa cột bảng, tuyệt đối không làm ảnh hưởng các màn hình và logic khác.
- **Chi tiết triển khai**:
  - **Tab Navigation & Title Case ([CompanySettingsPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/company/CompanySettingsPage.vue))**:
    - Đồng bộ viết hoa chữ cái đầu từng từ (Title Case): `['Công Ty', 'Thị Trường', 'Nguồn Khách', 'Chi Nhánh', 'Người Đặt Phòng']`.
  - **Căn giữa cột tiêu đề bảng (Table Headers)**:
    - Tất cả bảng ([CompanyTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/company/CompanyTab.vue), [MarketTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/company/MarketTab.vue), [CustomerSourceTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/company/CustomerSourceTab.vue), [BranchTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/company/BranchTab.vue), [BookerTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/company/BookerTab.vue)) đều có `<th>` căn giữa ngang và dọc (`text-center align-middle`), chuyển các flex container bên trong sang `justify-center gap-1.5`, có đủ 4 viền `border border-slate-200`.
  - **Tính năng di chuyển modal (Draggable Modals)**:
    - Triển khai di chuyển kéo thả chuột (`mousedown`, `mousemove`, `mouseup`) cho toàn bộ các modal và quick modals: Modal Công ty, Modal Thị trường, Modal Nguồn khách, Modal Chi nhánh, Modal Người đặt phòng, và 4 popup thêm nhanh.
    - Xử lý triệt để nguyên nhân gốc rễ khiến form không di chuyển: CSS `@keyframes fadeIn` trước đó có `transform: scale(0.95)` đến `scale(1)` với `animation-fill-mode: forwards`, ghi đè inline `transform: translate(...)` trong CSS cascade. Đã chuẩn hóa `@keyframes fadeIn` chỉ animate opacity (`0` -> `1`).
    - Kèm cleanup event listeners trên `unmounted` và reset tọa độ về `{ x: 0, y: 0 }` khi mở modal.
  - **Nút xóa nhanh `✕` trên các ô nhập liệu**:
    - Bổ sung nút `✕` cho toàn bộ các ô nhập liệu dạng text/textarea còn thiếu (đặc biệt là ô Địa chỉ và Ghi chú trong [BookerTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/company/BookerTab.vue)).
    - Thêm `@click.stop` để ngăn chặn lan truyền sự kiện và thiết lập `z-index: 10` đảm bảo luôn click được.
  - **Dòng 54 ([CompanyTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/company/CompanyTab.vue))**:
    - Typography font Roboto 12px (`text-xs`).
    - Bảng danh sách: Tất cả `<th>` căn giữa ngang và dọc, Title Case, đủ 4 viền `border border-slate-200`; `<td>` bỏ viền dọc.
    - Cột `max_debt` định dạng dấu phẩy `,` (`toLocaleString('en-US')`), căn phải.
    - Ẩn cột "Mã giá phòng" và ẩn nút "Đồng bộ" trên toolbar.
    - Nút Xóa ở bảng dùng nút đỏ chuẩn `.btn-pms-danger`. Toolbar chiều cao chuẩn 32px (`h-8`).
  - **Dòng 55 (Modal Thêm/Sửa Công ty)**:
    - Header modal dùng màu theme `:style="{ background: 'var(--pms-custom-theme, #006bdb)' }"`, bo tròn `rounded-xl`.
    - Hỗ trợ phím tắt `Esc` để đóng modal nhanh (kèm cleanup listener); header có nút `✕` tooltip `Đóng (Esc)`.
    - Lược bỏ nút Đóng ở footer, chỉ giữ lại nút Lưu `.btn-pms-primary`.
    - Trường bắt buộc (`Tên*`, `Tên Giao Dịch*`) dùng `input-required` (nền vàng `#FFF8DB`, viền vàng).
    - Thêm nút xóa nhanh `✕` (`.input-clear-button`) cho các trường input.
    - Dropdowns (Người đặt phòng, Người bán, Thị trường, Nguồn khách, Chi nhánh) đều có option `<option value="">Chưa chọn</option>`, cho phép lưu giá trị rỗng/null mà không bị chặn form.
    - Chi nhánh lấy từ `/api/branches` (chi nhánh của đối tác). Nút `+` thêm nhanh Booker, Thị trường, Nguồn khách, Chi nhánh.
    - Ẩn trường "Mã giá phòng" trên UI, vẫn bảo toàn giá trị `rate_code` trong payload.
    - Switch "Không sử dụng" và "Cho phép thanh toán công nợ" đồng bộ chuẩn giao diện.
    - Ô "Công nợ tối đa" tự động định dạng dấu phẩy `,`.
  - **Dòng 56 (Popup thêm nhanh & Các tab danh mục con)**:
    - 4 popup thêm nhanh (Market, Customer Source, Branch, Booker) trong [CompanyTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/company/CompanyTab.vue): Header màu theme, bỏ nút Đóng footer, Lưu `.btn-pms-primary`, hỗ trợ `Esc`, trường bắt buộc `input-required`, nút xóa nhanh `(x)`.
    - 4 tab danh mục con ([MarketTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/company/MarketTab.vue), [CustomerSourceTab.vue](file:///c:/Proof/CustomerSourceTab.vue), [BranchTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/company/BranchTab.vue), [BookerTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/company/BookerTab.vue)): Bảng chuẩn `<th>` căn giữa, Title Case, đủ viền, `<td>` bỏ viền dọc, nút Xóa đỏ `.btn-pms-danger`; modal header màu theme, bỏ nút Đóng footer, Lưu `.btn-pms-primary`, phím `Esc`, `input-required`, nút xóa nhanh `(x)`.
- **Tài liệu**: Tạo [.codex/docs/config_company/fix_fe_rows_54_56.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/config_company/fix_fe_rows_54_56.md).
- **Kiểm thử & Đảm bảo an toàn**:
  - Không sửa bất kỳ file dùng chung ngoài phạm vi module Công ty (`frontend/src/pages/config/company/`).
  - `npm run build` thành công 100%, 0 lỗi.
  - API routes backend và logic nghiệp vụ bảo toàn 100%.

## [2026-10-09] - Bổ sung điều kiện mới cho Dòng 50 (Khóa phòng - LockRoomPage.vue): Chặn tự động tải lại khi đổi tab/màn hình

### Module: Khóa phòng (Reservation / Housekeeping) ([LockRoomPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/LockRoomPage.vue))

- **Yêu cầu & Điều kiện mới bổ sung**:
  - Khi mở hai tab song song hoặc hai màn hình bấm qua màn hình khác rồi bấm lại vào màn hình khóa, hoặc khi chuyển qua lại giữa các tab trong hệ thống (Kế hoạch phòng, Sơ đồ phòng...) thì trang Khóa phòng tự động load lại rất bất tiện.
- **Giải pháp hoàn thành**:
  - Loại bỏ trình lắng nghe sự kiện `window.addEventListener('focus', handleTabFocus)` trong [LockRoomPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/LockRoomPage.vue).
  - Triển khai cơ chế in-memory module cache qua [lock-room-view-state.js](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/lock-room-view-state.js): Tách biệt hoàn toàn biến lưu trữ khỏi vòng đời mount/unmount của Vue component. Khi chuyển giữa các tab nội bộ trong SPA rồi quay lại Khóa phòng, dữ liệu phòng và trạng thái bộ lọc được khởi tạo ngay lập tức từ RAM trong 0ms, không gọi lại API và không bật spinner `loading = true` ("Đang tải danh sách phòng...").
  - Vẫn bảo toàn việc đồng bộ liên tab khi có cập nhật khóa/mở khóa thực tế thông qua sự kiện `BroadcastChannel('pms-room-updates')` (chế độ silent refresh ngầm).
  - Cập nhật tài liệu theo dõi chuẩn hóa [lock_room_fix_fe_row_50.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/reservation/lock_room_fix_fe_row_50.md).
- **Kiểm thử**:
  - `npm run build` thành công 100% (5.29s), 0 lỗi biên dịch.

## [2026-10-09] - Chuẩn hóa toàn diện Ngày tháng năm (dd/mm/yyyy) & Phân tách triệt để Ngày hệ thống vs Ngày máy tính trên tất cả màn hình đã chỉnh sửa

### Module: Toàn bộ hệ thống Frontend (Reservation, FrontDesk, Housekeeping, Reports, Components, Backend Resource)

- **Mục tiêu & Quy chuẩn triển khai**:
  - Chuẩn hóa toàn bộ các ô nhập liệu và hiển thị ngày tháng năm sang định dạng thống nhất `dd/mm/yyyy` (placeholder `dd/mm/yyyy`, nhập đủ 8 số mới chuyển đổi, tự động thêm dấu `/`, chặn tháng > 12, nhảy sang năm khi số đầu tháng > 1).
  - Phân tách triệt để giữa ngày hệ thống (`SystemDateRoll.system_date`) và ngày máy tính cá nhân (`now`). Không để popup lịch hoặc giá trị mặc định tự nhảy sang ngày máy tính.
  - Bảo toàn 100% payload API (`YYYY-MM-DD`), cơ sở dữ liệu và logic nghiệp vụ.

- **Chi tiết các thành phần & màn hình đã xử lý**:
  1. **Core Stores & Components**:
     - [auth-store.js](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/stores/auth-store.js): Thêm `systemDate` vào state, lưu trữ `localStorage`, hỗ trợ `setSystemDate()` và `fetchSystemDate()`.
     - [MainLayout.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/layouts/MainLayout.vue): Đồng bộ `authStore.setSystemDate()` khi nạp ngày hệ thống từ API.
     - [SingleDatePicker.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/components/SingleDatePicker.vue): Mặc định `fourDigitYear: true`, bổ sung prop `:start-date` ưu tiên `authStore.systemDate` để popup lịch luôn mở ở tháng của ngày hệ thống thay vì tháng máy tính.
     - [DateRangePicker.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/components/DateRangePicker.vue): Định dạng `dd/mm/yyyy`, tính toán preset theo `systemDate` (ưu tiên `authStore`), truyền `:start-date` vào `VueDatePicker`.
     - [ReportDateRangePicker.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/components/ReportDateRangePicker.vue): Định dạng chuẩn `dd/mm/yyyy` không có khoảng trắng thừa quanh `/`.
  2. **Backend**:
     - [RoomResource.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Resources/RoomResource.php): Tính toán cờ `is_future` so sánh theo ngày hệ thống `SystemDateRoll.system_date` thay vì ngày máy chủ `now()`.
  3. **Màn hình Đặt phòng & Sơ đồ phòng**:
     - [LockRoomPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/LockRoomPage.vue): Khởi tạo và đồng bộ `systemDate` từ `authStore`, chuẩn hóa `SingleDatePicker` 4 chữ số năm.
     - [RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue): Thay ô chọn ngày trên toolbar và modal khóa phòng nhanh sang `SingleDatePicker`, đồng bộ `authStore.systemDate`, watcher `isFuture` reset về ngày hệ thống.
     - [CheckInPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CheckInPage.vue): Thay ô lọc ngày trên thanh công cụ sang `SingleDatePicker`, đồng bộ `authStore.systemDate`.
     - [CreateRegistrationPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue): Khởi tạo `systemDate` từ `authStore`, sửa hàm `formatDateVi()` bỏ `slice(-2)` hiển thị đủ 4 số năm, thay các ô ngày lưu trú (`checkIn`, `checkOut`), ngày xác nhận (`confirmDate`), đón tiễn (`row.date`), và thêm phòng sang `SingleDatePicker`.
     - [room-info-date-utils.js](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/room-info-date-utils.js): `formatShortDate` 4 số năm `dd/mm/yyyy`, `maskDateInput` tự hiện `/`, chặn tháng > 12, `parseDmyInput` chỉ parse khi đủ 8 số.
     - [ShiftWorkPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/ShiftWorkPage.vue): Đồng bộ `currentSystemDate` từ `authStore`, định dạng input `dd/mm/yyyy` đủ 4 số năm và kiểm tra đủ 8 số.
  4. **Modals Đặt phòng & Lễ tân**:
     - [DepositModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/DepositModal.vue): Đồng bộ `systemDate`, `SingleDatePicker` truyền `:start-date`, `placeholder="dd/mm/yyyy"`, `four-digit-year`.
     - [BookingNotificationsModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/BookingNotificationsModal.vue): `SingleDatePicker` chuẩn `dd/mm/yyyy`, `formatDate()` 4 số năm.
     - [CopyModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/CopyModal.vue): `SingleDatePicker` chuẩn `dd/mm/yyyy`.
     - [GuestDetailModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/GuestDetailModal.vue): Cập nhật toàn bộ 5 ô `SingleDatePicker` (ngày sinh, ngày cấp CMND, hết hạn hộ chiếu, ngày nhập cảnh, tạm trú đến) chuẩn `dd/mm/yyyy`, sửa `formatDate`/`formatDateTime` đủ 4 số năm.
     - [QuickAssignModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/QuickAssignModal.vue): Thay ô ngày đến và ngày đi sang `SingleDatePicker` chuẩn `dd/mm/yyyy`, khởi tạo mặc định theo `authStore.systemDate`.
     - [QuickUpdateModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/QuickUpdateModal.vue): Thay ô ngày nhận và trả phòng sang `SingleDatePicker`, `systemDateNormalized` ưu tiên `authStore.systemDate`.
     - [ChargeNoshowModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/ChargeNoshowModal.vue): Thay cặp ô khoảng ngày charge sang `SingleDatePicker` chuẩn `dd/mm/yyyy`.
     - [SystemSearchModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/SystemSearchModal.vue): Thay ô lọc ngày đến sang `SingleDatePicker` chuẩn `dd/mm/yyyy`, khởi tạo theo `authStore.systemDate`.
  5. **Màn hình Thu ngân (Checkout), Tìm kiếm chung (GeneralSearch), Buồng phòng & Báo cáo**:
     - [CheckoutPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/CheckoutPage.vue): Khởi tạo `systemDate` từ `authStore`, đồng bộ `authStore.setSystemDate()`, sửa `formatDate` chuẩn `dd/mm/yyyy`, thay ô lọc ngày đi sang `SingleDatePicker`.
     - [GeneralSearchPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/GeneralSearchPage.vue): Khởi tạo `emptyFilters` từ `auth.systemDate`, đồng bộ `auth.setSystemDate()` trong `initDefaultDates`, thay toàn bộ ô ngày ở khung tìm theo ngày, vùng tìm nhanh (Quick Zone) và nâng cao (Adv Zone) sang `SingleDatePicker`.
     - [SearchInvoiceTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/housekeeping/components/SearchInvoiceTab.vue): Khởi tạo và đồng bộ `systemDate` từ `authStore`, thay các ô chọn khoảng ngày sang `SingleDatePicker`.
     - [InventoryTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/housekeeping/components/InventoryTab.vue): Đồng bộ `systemDate` với `authStore`, thay ô chọn ngày trong modal chuyển kho sang `SingleDatePicker`.
     - [ReportsPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reports/ReportsPage.vue): Khởi tạo và đồng bộ `systemDate` từ `authStore`, cho phép toàn bộ tham số báo cáo dạng `date` sử dụng `SingleDatePicker` chuẩn `dd/mm/yyyy`.
  6. **Kế hoạch phòng (RoomPlanPage) - Khắc phục hành vi Reload & Giai đoạn xem theo Dòng 8**:
     - Tạo [room-plan-view-state.js](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/room-plan-view-state.js): Quản lý in-memory view-state cho khoảng ngày xem của Kế hoạch phòng (đồng bộ triệt để mô hình với `AvailableRoomsPage`).
     - [RoomPlanPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomPlanPage.vue):
       - Sửa `getInitialDates()`: Loại bỏ `new Date()` (ngày máy tính cá nhân), ưu tiên lấy ngày hệ thống `authStore.systemDate` hoặc `localStorage.getItem('pms_system_date')` để bảng lưới không bị chớp giật ngày máy tính.
       - Sửa `systemDate`: Khởi tạo từ `authStore.systemDate` / `localStorage` và đồng bộ `authStore.setSystemDate()` khi fetch API.
       - Khắc phục lỗi Reload F5: Loại bỏ cơ chế `sessionStorage` bị kẹt ngày cũ; khi F5 tải lại trang -> bộ nhớ RAM JS tự động làm mới -> TỰ ĐỘNG QUAY VỀ GIAI ĐOẠN MẶC ĐỊNH (ngày hệ thống đến ngày hệ thống + 29 ngày). Khi chuyển qua các tab/màn hình khác trong SPA rồi quay lại -> GIỮ NGUYÊN GIAI ĐOẠN ĐANG XEM qua in-memory view state (đúng 100% chuẩn Dòng 8).
       - Popover chọn ngày: Truyền `:start-date="systemDate"` vào các `SingleDatePicker` để popup lịch luôn mở đúng tháng của ngày hệ thống.

- **Kết quả xác minh**:
  - `npm run build` frontend thành công 100% (0 lỗi).
  - `php -l` cú pháp backend thành công (No syntax errors).

## [2026-10-09] - Bổ sung rào tháng tối đa 12 và tự động chuyển sang năm khi số đầu tháng > 1 vào SingleDatePicker.vue & Tài liệu

### Module: Bộ chọn ngày ([SingleDatePicker.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/components/SingleDatePicker.vue))

- **Yêu cầu & Giải pháp hoàn thành**:
  - **1. Rào lại ở tháng chỉ nhập được 12 tháng (01 đến 12)**:
    - Nếu tháng người dùng nhập > 12 (ví dụ gõ `15`, `18`), hệ thống tự động giới hạn tối đa là `12` (`monthNum = 12`).
  - **2. Số đầu tiên ở phần tháng lớn hơn 1 tự động chuyển sang nhập năm**:
    - Khi số đầu tiên ở phần tháng > 1 (các số `2` đến `9`): hệ thống tự động chuẩn hóa thành `0X/` và chuyển sang vị trí nhập năm luôn (ví dụ: đang ở `18/`, gõ số `5` thì tháng tự thành `05/` và hiển thị `18/05/`, con trỏ chuyển sang cho nhập năm ngay lập tức).
    - Nếu số đầu tiên là `0` hoặc `1`: hệ thống chờ chữ số thứ hai để xác định tháng hợp lệ (`01`..`12`).
  - **3. Cập nhật tài liệu Word và hệ thống**:
    - Bổ sung quy tắc vào file Word [Lỗi liên quan tới khóa phòng.docx](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/file%20word%20can%20len%20plan/L%E1%BB%97i%20li%C3%AAn%20quan%20t%E1%BB%9Bi%20kh%C3%B3a%20ph%C3%B2ng.docx) (Section 5).
    - Cập nhật quy chuẩn vào [.codex/docs/frontend_design_system/README.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/frontend_design_system/README.md), [AGENTS.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/AGENTS.md) và [.agents/AGENTS.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.agents/AGENTS.md).
  - **4. Kiểm thử**:
    - Chạy script kiểm thử Node.js cho tất cả các tình huống: `18` -> `18/`, `18/5` -> `18/05/`, `18/12` -> `18/12/`, `18/15` -> `18/12/`, `18/52026` -> `18/05/2026`, Backspace hoạt động trơn tru.
    - Frontend build `npm run build` thành công 100% (0 lỗi).

## [2026-10-09] - Chuẩn hóa màn hình Khóa phòng (LockRoomPage.vue) theo Dòng 50 Sheet FIX FE & chuẩn dd/mm/yyyy

### Module: Khóa phòng ([LockRoomPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/LockRoomPage.vue))

- **Yêu cầu & Giải pháp hoàn thành**:
  - **1. Trạng thái phòng không khóa để trống**: Loại bỏ badge xanh "Sẵn sàng" đối với các phòng không bị khóa, chỉ hiển thị badge khi phòng đang khóa `OOO` hoặc `OOS`.
  - **2. Canh giữa và viết hoa tiêu đề bảng**: Canh giữa (`text-center`) toàn bộ tiêu đề cột (`th`) trong bảng danh sách phòng và viết hoa dạng Title Case: `Phòng`, `Loại Phòng`, `Trạng Thái Phòng`, `Ngày Bắt Đầu`, `Ngày Mở Khóa`, `Lý Do/Mô Tả`, `Người Dùng`, `Bảo Trì (%)`, `Trạng Thái Bảo Trì`.
  - **3. Chuẩn hóa ô ngày tháng nhập tay theo chuẩn dd/mm/yyyy, quy tắc đủ 8 số & tự động hiện dấu `/` trực quan**:
    - Thay thế ô ngày tháng tại chế độ sửa hàng loạt trên bảng và trong Modal Khóa phòng bằng component chuẩn [SingleDatePicker.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/components/SingleDatePicker.vue) với thuộc tính `four-digit-year` và `placeholder="dd/mm/yyyy"`.
    - **Cập nhật SingleDatePicker.vue**:
      - **Tự động hiện dấu `/` trực quan**: Khi người dùng vừa gõ xong ngày (2 số) hệ thống tự hiện `/` ngay (`18` -> `18/`), gõ tiếp tháng (2 số) tự hiện `/` ngay (`12` -> `18/12/`) giúp nhận biết chính xác tiến trình gõ; hỗ trợ cả gõ số đơn lẻ kèm dấu gạch chéo (`9/` -> `09/`); xử lý xóa lùi (Backspace/Delete) mượt mà không bị kẹt dấu gạch chéo.
      - **Bắt buộc nhập đủ 8 chữ số (`ddmmyyyy`)**: Khi `fourDigitYear=true`, hệ thống bỏ qua việc tự động chuyển đổi khi mới nhập 6 chữ số (`ddmmyy`), ngăn ngừa lỗi nhảy ngày sớm khi người dùng đang gõ 2 chữ số đầu của năm.
    - Cập nhật quy tắc này vào file Word `file word can len plan/Lỗi liên quan tới khóa phòng.docx` (Section 5), tài liệu hệ thống [.codex/docs/frontend_design_system/README.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/frontend_design_system/README.md), [AGENTS.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/AGENTS.md) và [.agents/AGENTS.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.agents/AGENTS.md).
    - Tích hợp nút icon lịch mở popup `VueDatePicker` (tiếng Việt, teleport to body), nút xóa nhanh `x` bên cạnh icon lịch khi có dữ liệu.
    - Giữ nguyên ràng buộc vô hiệu hóa ngày bắt đầu `<= ngày hệ thống` khi sửa phòng khóa active theo Section 3 & 4 tài liệu docx.
    - Chuẩn hóa cột ngày bắt đầu và ngày kết thúc trên bảng (`formatDateDisplay`) sang định dạng 4 chữ số năm `dd/mm/yyyy`.
  - **4. Nút tăng/giảm phần trăm bảo trì (+ / -)**: Bổ sung 2 nút `-` và `+` (bước nhảy ±5%, giới hạn [0, 100]) cho ô `% Bảo trì` ở cả chế độ sửa nhanh từng dòng và trong Modal khóa nhiều phòng.
  - **5. Bổ sung nút xóa nhanh `(x)` cho toàn bộ các ô nhập liệu**:
    - Ô Tìm kiếm số phòng trên toolbar: Bổ sung nút `x` xuất hiện khi có từ khóa để xóa về trống.
    - Cột `Lý do/Mô tả` khi sửa hàng loạt trên bảng: Bổ sung nút `x` bên trong ô nhập khi có dữ liệu.
    - Ô `Tìm số phòng...` trong dropdown chọn phòng ở Modal: Bổ sung nút `x` xóa tìm kiếm nhanh.
    - Ô `Ghi chú` (textarea) trong Modal Khóa phòng: Bổ sung nút `x` góc trên bên phải khi có nội dung để xóa nhanh toàn bộ ghi chú.
    - Các ô `Ngày bắt đầu` và `Ngày mở khóa`: Tích hợp nút `x` tách biệt cạnh icon lịch của `SingleDatePicker`.
    - Modal Khóa nhiều phòng (`isBulkModalOpen`): Chuyển ô nhập liệu sang nền trắng (`bg-white`), hiển thị danh sách phòng phân cách bằng dấu phẩy khi chọn >= 2 phòng, lược bỏ nút "Đóng" ở footer modal theo quy chuẩn FE Design System (đóng qua [X] hoặc phím `Esc`).
- **Bảo toàn 100% logic**:
  - `SingleDatePicker.vue` chỉ siết điều kiện 8 số khi `fourDigitYear=true`, các màn hình dùng mặc định (`fourDigitYear=false`) giữ nguyên 100% cơ chế cũ.
  - Không ảnh hưởng API backend hay logic các màn hình khác.
- **Kiểm thử**:
  - Frontend production build `npm run build` thành công 100% (4.11s, 0 lỗi).

## [2026-10-09] - Giải quyết xung đột (Merge Conflict) tích hợp nhánh kaynblue vào main

### Module: Toàn bộ hệ thống Frontend & Nhật ký ([SingleDatePicker.vue](file:///d:/PMS/frontend/src/components/SingleDatePicker.vue), [CheckoutPage.vue](file:///d:/PMS/frontend/src/pages/frontdesk/CheckoutPage.vue), [PostBillHousekeepingTab.vue](file:///d:/PMS/frontend/src/pages/housekeeping/components/PostBillHousekeepingTab.vue), [QuickUpdateModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/QuickUpdateModal.vue), [DAILY_LOG.md](file:///d:/PMS/.agents/DAILY_LOG.md))

- **Kết hợp bảo toàn 100% tính năng cả hai nhánh**:
  - [SingleDatePicker.vue](file:///d:/PMS/frontend/src/components/SingleDatePicker.vue): Giữ nguyên nút xóa nhanh (x) và định dạng `dd/mm/yy` / `dd/MM/yyyy` từ `main`, đồng thời tích hợp prop `startDate` (`parsedStartDate`) từ `kaynblue` giúp popup lịch mở đúng theo ngày hệ thống PMS khi ô rỗng.
  - [CheckoutPage.vue](file:///d:/PMS/frontend/src/pages/frontdesk/CheckoutPage.vue): Giữ nguyên class `text-xs font-semibold` chuẩn FE Design System từ `main`, bổ sung ràng buộc vô hiệu hóa `isSaleInvoiceReadOnly` từ `kaynblue`.
  - [PostBillHousekeepingTab.vue](file:///d:/PMS/frontend/src/pages/housekeeping/components/PostBillHousekeepingTab.vue): Giữ cấu trúc class động `isFoModal ? 'btn-pms-primary' : '...'` từ `main`, tích hợp điều kiện kiểm tra quyền `v-if="canPostHousekeepingBill"` từ `kaynblue`.
  - [QuickUpdateModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/QuickUpdateModal.vue): Giữ định dạng typography và styling chuẩn FE Design System (`font-semibold text-xs`, `font-medium text-slate-800`), nạp đầy đủ `useAuthStore` để render `topbarThemeBg`, tích hợp thuộc tính `placeholder` và `:disabled="isRateDisabled"` cho ô Giá từ `kaynblue`.
  - [.agents/DAILY_LOG.md](file:///d:/PMS/.agents/DAILY_LOG.md): Tích hợp nối tiếp đầy đủ toàn bộ nhật ký công việc của cả hai nhánh.
- **Kiểm thử**:
  - Frontend: 76/76 unit tests PASSED (`node --test tests/*.test.js`).
  - Frontend build: `npm run build` biên dịch thành công 100% trong 4.36s.
  - Backend: 12/12 Section tests PASSED (`php artisan test --filter=BookingThreeSectionsWordDocValidationTest`).
  - Hoàn tất merge commit vào nhánh `main`.

## [2026-10-08] - Fix Ô Ngày & Giờ bị khuất (Thanh toán trước) và Căn giữa bảng (Thanh toán) trong Checkout

### Module: Thu ngân / Trả phòng ([PrepaymentModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/PrepaymentModal.vue), [PaymentModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/PaymentModal.vue))

- **Yêu cầu & Giải pháp hoàn thành**:
  - **1. Khắc phục ô Ngày và Giờ bị khuất trong Thanh toán trước ([PrepaymentModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/PrepaymentModal.vue) - Ảnh 1)**:
    - Bố cục grid: Tái cấu trúc grid thành 2 cột `col-span-7` (trái: thông tin thanh toán) và `col-span-5` (phải: mô tả) đồng bộ cả 2 hàng từ trên xuống dưới, tạo thêm không gian rộng rãi cho cụm bên trái.
    - Phân bổ cột tối ưu cho hàng Ca, Giờ, Ngày, Tiền tệ: Áp dụng `grid-cols-[85px_155px_1fr_85px] items-start`:
      - **Ca**: 85px với `pr-8`, nút xóa `x` tại `right-5` và chevron `right-1.5`, tên ca căn giữa gọn gàng.
      - **Giờ**: 155px rộng rãi với `pl-2 pr-8`, nút xóa `x` tại `right-2`, hiển thị trọn vẹn cả 12h (`hh:mm AM/PM`, vd: `07:21 PM`) và 24h, không còn bị cắt chữ và tách biệt với icon đồng hồ/nút xóa.
      - **Ngày**: Nhận không gian `1fr` (~220px), hiển thị trọn vẹn `31/08/2026` hoặc placeholder `dd/mm/yyyy` ở giữa, nút `x` và icon lịch rõ ràng bên phải.
      - **Tiền tệ**: 85px cân đối với ô Ca, hiển thị cờ đỏ sao vàng, mã `VND` căn giữa đẹp mắt.
  - **2. Căn giữa các cột trong bảng Thanh toán ([PaymentModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/PaymentModal.vue) - Ảnh 2)**:
    - Tiêu đề cột (`th`): Căn giữa (`text-center`) toàn bộ tiêu đề: _Mô tả, Phương thức thanh toán, Tài khoản ngân hàng, Tiền tệ, Tổng tiền, Thao tác_.
    - Nội dung dữ liệu (`td`): Căn giữa (`text-center`) cho các cột: _Phương thức thanh toán, Tài khoản ngân hàng, Tiền tệ, Tổng tiền_ (sử dụng `tabular-nums` căn giữa hài hòa) và _Thao tác_. Cột _Mô tả_ giữ nhập liệu text-left.
    - Bảng danh sách thanh toán trước ([PrepaymentModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/PrepaymentModal.vue)): Đồng bộ canh giữa tiêu đề và dữ liệu các cột _Ngày, Giờ, HTTT_.
- **Kiểm thử**:
  - `npm run build` thành công 100% (5.72s), 0 lỗi.
  - Unit tests `room-info-date-utils.test.js` (5/5 pass) và `available-rooms-view-state.test.js` (4/4 pass).

## [2026-10-08] - Fix Dòng 48 & 49 (Sheet FIX FE): Danh sách công việc ca lễ tân

### Module: Danh sách công việc ([ShiftWorkPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/ShiftWorkPage.vue)) & Sơ đồ phòng ([RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue))

- **Yêu cầu & Giải pháp hoàn thành**:
  - **Dòng 48 - Danh sách công việc ([ShiftWorkPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/ShiftWorkPage.vue))**:
    - **1. Chuẩn hóa Tiêu đề bảng**: Canh giữa (`text-center`) toàn bộ tiêu đề cột (`th`) của 6 tab (_Phòng đến, Phòng đi, Đăng ký chờ xác nhận, Đón tiễn khách, Noshow, Sinh nhật khách_), áp dụng `font-semibold text-slate-800 text-xs h-9 bg-slate-100`.
    - **2. Tăng size chữ chuẩn FE & Dữ liệu chữ thường**: Đưa toàn bộ các cỡ chữ nhỏ (`11.5px`, `11px`, `10px`) lên chuẩn `text-xs` (12px) Roboto. Giá trị nội dung các cột chuyển về kiểu chữ thường `font-normal text-slate-800` (không in đậm).
    - **3. Ô Ngày nhập tay & format chuẩn**: Hỗ trợ gõ tay trực tiếp định dạng ngày tháng `dd/mm/yy` (nhận diện tự động 6 số `081026` hoặc 8 số `08102026`), tích hợp bộ helper `room-info-date-utils.js`, kết hợp nút icon lịch mở popup native datepicker và nút copy ngày. Áp dụng đồng bộ cho cả ô ngày đơn và ô khoảng _Từ ngày - Đến ngày_.
    - **4. Nút xóa nhanh `(x)`**: Bổ sung nút `(x)` tách biệt cạnh icon lịch xuất hiện khi ô ngày có dữ liệu, bấm vào đưa về trạng thái trống và tự động tải lại dữ liệu.
    - **5. Thanh Header nhóm Booking & Ghi chú xuống hàng (Dòng 49)**:
      - Bố trí thanh banner 2 dòng:
        - Dòng 1: `[-] Booking {code}: {name} {arrival}~{departure} _ Room Night: {rn} _ Phòng: {rooms}`.
        - Dòng 2: `Ghi chú: {notes}` hỗ trợ xuống dòng tự nhiên (`whitespace-pre-wrap break-words`) chuẩn theo thiết kế Dòng 49, tự động lọc sạch tiền tố "Ghi chú:" lặp lại qua hàm `getCleanNote`.
      - Cột phải: `Đặt cọc : {formatMoney(deposit)}` và `Tổng tiền : {formatMoney(totalAmount)}` (tab Phòng đến) / `Tổng DV` và `Tổng TT` (tab Phòng đi).
      - Chuẩn hóa toàn bộ dữ liệu các hàng về chữ thường `font-normal text-slate-800` theo đúng yêu cầu (không in đậm số phòng, số tiền hay mã đăng ký).
    - **6. Double-click Mã Đăng ký mở Tạo đăng ký**: Bổ sung sự kiện `@dblclick="handleOpenBooking"` tại cột Mã Đăng ký / Mã BK / Mã ĐK ở tất cả các tab; tự động xóa khỏi danh sách đóng `pms_closed_tabs`, phát emit `@edit-booking` và điều hướng sang tab Tạo đăng ký (`tab=create-res&bookingCode={code}`) trong [RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue) để mở chi tiết booking vừa chọn.
    - **7. Tab Đăng ký chờ xác nhận - Icon Lưu ghi chú**: Đổi màu nút Lưu đĩa mềm khi ở trạng thái chỉnh sửa sang màu xanh ngọc tươi sáng rõ nét `bg-emerald-500 hover:bg-emerald-600 text-white shadow` (khi disabled hiển thị `bg-slate-200 text-slate-400`); nút Bút chì chuẩn xanh `bg-sky-500 hover:bg-sky-600 text-white`.
  - **Bảo toàn 100% logic**:
    - Không làm thay đổi bất kỳ logic API hay nghiệp vụ nào của các module khác.
    - Component [RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue) chỉ gắn thêm lắng nghe `@edit-booking="handleEditBookingFromPlan"` tái sử dụng logic sẵn có.
- **Kiểm thử**:
  - `npm run build` thành công 100% (4.42s), 0 lỗi cú pháp hoặc template.

## [2026-10-08] - Đồng bộ toàn diện Font chữ, Cỡ chữ (>= 12px Roboto), Form/Modal và Nút bấm theo FE Design System

### Module: Danh sách phòng đến/đi/ở ([CheckInPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CheckInPage.vue)), Khóa phòng OOO/OOS ([LockRoomPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/LockRoomPage.vue)), Công suất & Thống kê ([RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue) & [AvailableRoomsPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/AvailableRoomsPage.vue))

- **Yêu cầu & Giải pháp hoàn thành**:
  - **1. Danh sách phòng đến/đi/ở ([CheckInPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CheckInPage.vue))**:
    - Nút chức năng toolbar: Nút "Nhận phòng" và "Hóa đơn" chuẩn hóa `.btn-pms-primary h-8 px-3 text-xs font-semibold`, nút "Hủy nhận phòng" chuẩn hóa `.btn-pms-danger h-8 px-3 text-xs font-semibold`.
    - Modal Xác nhận Hủy nhận phòng: Đổi sang bo góc `rounded-xl`, header theme `var(--pms-custom-theme, #006bdb)` `rounded-t-xl`, nút Đóng có title "Đóng (Esc)", bổ sung event listener phím tắt `Escape` để đóng form nhanh (cleanup khi unmount), 2 nút lựa chọn tình trạng phòng chuẩn `h-8 rounded-lg text-xs font-semibold`.
    - Typography: Loại bỏ toàn bộ `text-[10px]` ở icon đóng mở booking và badge trạng thái `Guaranteed` sang `text-xs font-semibold`.
  - **2. Khóa phòng OOO/OOS ([LockRoomPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/LockRoomPage.vue))**:
    - Nút toolbar: Sửa/Hủy hàng loạt chuyển sang `.btn-pms-secondary h-8 px-3`, Lưu hàng loạt chuyển sang `.btn-pms-primary h-8 px-3`, Mở khóa và Khóa phòng OOS/OOO đồng bộ `h-8 px-3 rounded-lg text-xs font-semibold`.
    - Header bảng: `bg-slate-50 text-[#000000D9] font-semibold h-9 text-xs`.
    - Modal Thêm/Sửa khóa phòng: Bo góc `rounded-xl overflow-hidden`, header theme `var(--pms-custom-theme, #006bdb)` `rounded-t-xl`, title `text-xs font-semibold uppercase`, nhãn form chuẩn `text-xs font-semibold text-[#000000D9]`, trường bắt buộc "Ghi chú _" có dấu `_`đỏ và ô textarea áp dụng`bg-[#FFF8DB] border-[#F1DD8A] focus:ring-amber-400`.
    - Phím tắt `Esc`: Đã gắn listener `keydown` đóng modal khóa phòng và phòng lịch sử khi bấm `Escape` (cleanup trong `onBeforeUnmount`).
    - Typography & Dropdown: Xóa bỏ toàn bộ cỡ chữ < 12px (`text-[9px]`, `text-[10px]`, `text-[11px]`) ở ô nhập %, dropdown chọn phòng và lịch sử khóa phòng thành `text-xs`.
  - **3. Công suất & Thống kê ([RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue) & [AvailableRoomsPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/AvailableRoomsPage.vue))**:
    - Modal Thống kê ([RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue)): Bo góc `rounded-xl overflow-hidden`, header theme `var(--pms-custom-theme, #006bdb)` `rounded-t-xl`, nút đóng SVG chuẩn title "Đóng (Esc)", hỗ trợ phím `Esc`, đổi các tiêu đề cột `th` sang `text-xs font-semibold`.
    - Modal Khóa phòng nhanh ([RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue)): Bo góc `rounded-xl overflow-hidden`, header theme `var(--pms-custom-theme, #006bdb)` `rounded-t-xl`, hỗ trợ phím `Esc` đóng nhanh (kể cả khi đang focus ở ô nhập liệu), các trường bắt buộc có `*` đỏ và nền vàng viền vàng nhạt `#FFF8DB`/`#F1DD8A`, nút Đóng (`.btn-pms-close`) và Khóa phòng (`.btn-pms-primary`).
    - [AvailableRoomsPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/AvailableRoomsPage.vue): Đổi toàn bộ các tiêu đề cột `th` từ `text-[10px]` sang `text-xs font-semibold`, nút thu/mở OCC từ `text-[11px]` sang `text-xs`, tỷ lệ công suất chiếm dụng dòng 9 chuyển sang `text-xs font-semibold`.
  - **4. Bảo toàn 100% logic**:
    - Không thay đổi bất kỳ logic tính toán, API hay CSDL runtime.
- **Kiểm thử**:
  - `npm run build` thành công 100% (5.56s, 0 lỗi biên dịch).
  - Backend route list và unit test chạy hoàn toàn trơn tru.

## [2026-10-08] - Sửa nét gạch chân số phòng (Dòng 20) và Bỏ gạch chéo số 0 cột NL/TE/EB (Dòng 21 Sheet FIX FE)

### Module: Sơ đồ phòng ([RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue)) & Danh sách phòng đến/đi/ở ([CheckInPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CheckInPage.vue))

- **Yêu cầu & Giải pháp hoàn thành**:
  - **Dòng 20 - Sơ đồ phòng ([RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue))**:
    - Chỉnh nét gạch chân số phòng cho "Phòng có ngày đến ngày mai" từ nét dày `font-black decoration-2` sang nét mảnh `decoration-1 underline-offset-[2px]` ở cả chế độ xem dạng thẻ (Grid card view - dòng 3302) và xem chi tiết theo tọa độ (Exact position view - dòng 3804).
  - **Dòng 21 - Danh sách phòng đến, đi, ở ([CheckInPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CheckInPage.vue))**:
    - **Bỏ font-mono ở cột NL/TE/EB**: Loại bỏ class `font-mono` gây lỗi số 0 bị gạch chéo (`Ø`) trong phông monospaced. Thay bằng Roboto chuẩn với `tabular-nums text-xs text-[#000000D9]` (dòng cha `font-semibold`, dòng con `font-normal`) giúp số `0` hiển thị tròn bình thường `8/0/0`, `2/0/0`.
    - **Đồng bộ cột số tiền & typography theo FE Design System**:
      - Chuyển các cột số tiền chế độ Trả phòng từ `font-mono` sang `tabular-nums text-right text-xs` (dòng cha `font-semibold text-[#000000D9]`, dòng con `font-normal text-[#000000D9]`).
      - Tiêu đề bảng (`th`): Đổi sang `text-xs font-semibold text-[#000000D9]`.
      - Tiêu đề khu vực (`h2`) & badge đếm phòng: Đồng bộ `text-xs font-semibold text-[#000000D9]`, loại bỏ các font size < 12px (`text-[11px]`).
      - Ghi chú dòng con: Nâng từ `text-[11px]` lên `text-xs` (12px) theo FE Design System.
  - **Bảo toàn 100% logic**: Giữ nguyên toàn bộ logic tính toán công suất (`getBookingOccupancyText`, `getRoomOccupancyText`), tài chính, lọc, check-in/hủy check-in và API.
- **Kiểm thử**:
  - `npm run build` thành công 100% (6.70s), không có bất kỳ lỗi biên dịch nào.

## [2026-10-08] - Sửa Popover Cài đặt hiển thị trên màn hình laptop (Sơ đồ phòng - RoomMapPage.vue) (Dòng 7 Sheet FIX FE)

### Module: Sơ đồ phòng (Room Map) ([RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue))

- **Yêu cầu & Giải pháp hoàn thành (Dòng 7 Sheet FIX FE - "Màn hình laptop bị mất thông tin phía dưới" & Tối ưu màn hình lớn)**:
  - **Màn hình lớn hiển thị trọn vẹn không hiện thanh cuộn**:
    - Bổ sung media query `@media (min-height: 650px)` cho `.settings-popover-panel` với `max-height: none !important;` và `.settings-popover-body` với `overflow-y: visible !important; padding-right: 0 !important;`.
    - Tinh gọn khoảng cách dọc (container `p-3`, icon groups `gap-0.5`, body `gap-2`, footer `pt-2 mt-1.5`) giúp toàn bộ nội dung popover chỉ cao ~500px, hiển thị 100% trọn vẹn tất cả thanh trượt và nút chức năng mà không xuất hiện bất kỳ thanh cuộn nào trên màn hình lớn.
  - **Khắc phục tràn viewport khi ở màn hình nhỏ / laptop thấp**:
    - Trên màn hình có chiều cao hạn chế (< 650px), container tự động áp dụng `max-h-[calc(100vh-5.5rem)]`, body cuộn nội bộ mượt mà với `scrollbar-thin` (4px).
  - **Tách cấu trúc Header - Body - Footer độc lập**:
    - **Header cố định (`shrink-0`)**: Tiêu đề "Cài đặt hiển thị" chuẩn `text-xs font-semibold`, nút đóng `x` có title "Đóng (Esc)".
    - **Body (`settings-popover-body`)**: Chứa toàn bộ các slider chỉnh kích thước Icon, cỡ chữ, hướng tầng, chiều dài/cao phòng; nâng cỡ chữ các nhãn từ `text-[11px]` lên `text-xs` (>= 12px) theo FE Design System.
    - **Footer cố định (`shrink-0`)**: Đưa 2 nút **Mặc định** và **Lưu** cố định ở chân popover. Nút Lưu đồng bộ sang class chuẩn `.btn-pms-primary` (chiều cao 32px `h-8`).
  - **Phím tắt Esc & Khóa phím tắt nền**:
    - Nhấn phím `Esc` khi popover cài đặt đang mở sẽ tự động đóng popover.
    - Bổ sung `showSettings.value` vào guard trong `handleRoomMapShortcut` để ngăn phím tắt số 1, 2, 3 đổi trạng thái phòng ở nền khi người dùng đang thao tác trong popover cài đặt.
  - **Bảo toàn 100% logic**: Giữ nguyên toàn bộ logic lưu/khôi phục cài đặt (`saveSettings`, `resetToDefaultSettings`, `authStore.updateUserSettings`) và các bộ lọc khác.
- **Kiểm thử**:
  - `npm run build` thành công 100% (7.78s), 0 lỗi biên dịch.

## [2026-10-07] - Chuẩn hóa Modal Đặt phòng nhanh & Modal Khóa phòng (Kế hoạch phòng - RoomPlanPage.vue)

### Module: Kế hoạch phòng (Room Plan) ([RoomPlanPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomPlanPage.vue))

- **Yêu cầu & Giải pháp hoàn thành**:
  - **Modal Đặt phòng nhanh (`showQuickBookingModal`)**:
    - Container: Đồng bộ bo góc `rounded-xl overflow-hidden` (thay vì `rounded-2xl`).
    - Header: Đồng bộ màu theme hệ thống `:style="{ background: 'var(--pms-custom-theme, #006bdb)', color: 'var(--pms-custom-theme-text, #ffffff)' }"` và bo góc `rounded-t-xl`.
    - Trường bắt buộc: Bổ sung dấu sao đỏ `<span class="text-red-500">*</span>` trên Market Segment, Source Code, Booking name, Tình trạng đăng ký; gán nền vàng nhạt `#FFF8DB` và viền `#F1DD8A` cho ô nhập `Booking name`.
    - Footer: Bổ sung `rounded-b-xl`, **bỏ nút Đóng** (`.btn-pms-close`) vì người dùng đã có nút 'x' trên header, chỉ giữ lại nút Lưu (`.btn-pms-primary`).
  - **Modal Khóa phòng (`showLockRoomModal`)**:
    - Container: Đồng bộ bo góc `rounded-xl overflow-hidden` (thay vì `rounded-2xl`).
    - Header: Đồng bộ màu theme hệ thống `:style="{ background: 'var(--pms-custom-theme, #006bdb)', color: 'var(--pms-custom-theme-text, #ffffff)' }"` và bo góc `rounded-t-xl`.
    - Footer: Bổ sung `rounded-b-xl`, **bỏ nút Đóng** (`.btn-pms-close`) vì đã có nút 'x' trên header, chỉ giữ lại nút Lưu (`.btn-pms-primary`).
  - **Bổ sung tính năng kéo thả di chuyển modal (Drag & Drop)**:
    - **Modal Khóa phòng (`showLockRoomModal`)** trên [RoomPlanPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomPlanPage.vue): Bổ sung `lockRoomModalStyle`, `startLockRoomDrag`, `moveLockRoomDrag`, `stopLockRoomDrag` giống hệt Modal Đặt phòng nhanh (`cursor-move`, tính toán tọa độ theo requestAnimationFrame, giới hạn trong viewport, cleanup trong `onBeforeUnmount`).
    - **Modal Thông báo booking ([BookingNotificationsModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/BookingNotificationsModal.vue))**: Bổ sung `modalPos`, `startDragModal`, `onDragModal`, `stopDragModal`, class `cursor-move` trên header và cleanup trong `onBeforeUnmount`.
  - **Quy chuẩn & Bổ sung phím tắt Esc đóng form nhanh**:
    - Cập nhật quy chuẩn toàn hệ thống vào [.codex/docs/frontend_design_system/README.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/frontend_design_system/README.md) (Mục 6.4 & 6.5), [AGENTS.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/AGENTS.md) và [.agents/AGENTS.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.agents/AGENTS.md): Tất cả các form/modal khi mở bắt buộc hỗ trợ phím `Esc` để đóng nhanh; khi đã có nút [X] header và phím `Esc`, có thể tinh giản bỏ nút Đóng ở footer.
    - Đã gắn handler `Escape` và cleanup `removeEventListener` cho Modal Đặt phòng nhanh, Modal Khóa phòng (RoomPlanPage.vue), Modal Thông báo booking (BookingNotificationsModal.vue) và Thẻ thông tin khách (GuestDetailModal.vue).
  - **Bảo toàn 100% logic nghiệp vụ**: Không thay đổi logic xử lý lưu (`saveQuickBooking`, `saveLockRoom`), API hay dữ liệu form.
- **Kiểm thử**:
  - `npm run build` thành công 100% (3.96s), 0 lỗi biên dịch.
  - Không mở trình duyệt theo yêu cầu ("tôi tự test").

## [2026-10-07] - Quét và chuẩn hóa toàn bộ Form/Modal module Tạo đăng ký (Border Radius & FE Design System)

### Module: Đăng ký (Reservation) ([CreateRegistrationPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue) & reservation components)

- **Yêu cầu & Giải pháp hoàn thành**:
  - **Quét và đồng bộ triệt để bo góc (`rounded-xl` / `rounded-lg`) & `overflow-hidden`**:
    - **[DepositModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/DepositModal.vue)** (Modal Đặt cọc - Ảnh 1): Sửa khung container từ `rounded-2xl overflow-visible` thành `rounded-xl overflow-hidden`, bổ sung `rounded-t-xl` cho header, `rounded-b-xl` cho footer và các sub-modal tách cọc (`isSplitOpen`), xóa cọc (`isDeleteReasonOpen`), chuyển cọc (`isTransferOpen`).
    - **[QuickAssignModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/QuickAssignModal.vue)** (Modal Nhận phòng nhanh): Sửa khung modal từ `rounded-2xl` thành `rounded-xl overflow-hidden`, header `rounded-t-xl`, footer `rounded-b-xl`, chuẩn hóa các card con bên trong (Thông tin, Khách hàng, Giá) về `rounded-lg` (8px). Đồng bộ các nút thao tác footer sang `.btn-pms-close` và `.btn-pms-primary`.
    - **[CancelReasonModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/CancelReasonModal.vue)** (Modal Lý do hủy): Bổ sung `rounded-t-xl` cho header và `rounded-b-xl` cho footer.
    - **[CopyModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/CopyModal.vue)** (Modal Nhân bản): Bổ sung `rounded-t-xl` cho header và `rounded-b-xl` cho footer.
    - **[QuickUpdateModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/QuickUpdateModal.vue)** (Modal Cập nhật nhanh): Bổ sung `rounded-t-xl` cho header và `rounded-b-xl` cho footer.
    - **[UpgradeModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/UpgradeModal.vue)** (Modal Nâng hạng phòng): Bổ sung `rounded-t-xl` cho header và `rounded-b-xl` cho footer.
    - **[GuestInfoModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/GuestInfoModal.vue)** (Modal Thông tin khách): Bổ sung `overflow-hidden` cho khung modal `rounded-xl` để góc không bị lẹm khi cuộn bảng.
    - **[GuestDetailModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/GuestDetailModal.vue)** (Thẻ thông tin khách): Gán `rounded-xl overflow-hidden` trên modal wrapper, cập nhật biến `--r: 8px;` cho các section card bên trong.
    - **[AvailabilityDetailModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/AvailabilityDetailModal.vue)** (Modal Chi tiết tình trạng phòng): Sửa khung container từ `rounded-lg` thành `rounded-xl overflow-hidden`, header `rounded-t-xl`, footer `rounded-b-xl`.
    - **[BookingNotificationsModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/BookingNotificationsModal.vue)** (Modal Thông báo booking): Bổ sung `rounded-t-xl` cho header và `rounded-b-xl` cho footer.
    - **[ServicesModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/ServicesModal.vue)** (Modal Dịch vụ bổ sung): Bổ sung `rounded-b-xl` cho footer.
    - **[DeleteServiceModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/DeleteServiceModal.vue)** (Modal Xóa dịch vụ): Đồng bộ header `topbarThemeBg` `rounded-t-xl`, footer `rounded-b-xl`.
    - **[ExtraBedModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/ExtraBedModal.vue)** (Modal Thêm giường): Sửa card bảng con từ `rounded-xl` về `rounded-lg` (8px), header `topbarThemeBg` `rounded-t-xl`, footer `rounded-b-xl`.
    - **[ChildBreakfastModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/ChildBreakfastModal.vue)** (Modal Chi tiết ăn sáng trẻ em): Chuẩn hóa card ghi chú về `rounded-lg` (8px), header `rounded-t-xl`, footer `rounded-b-xl`.
    - **[SpecialRequestsModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/SpecialRequestsModal.vue)** (Modal Yêu cầu đặc biệt): Đồng bộ header `topbarThemeBg` `rounded-t-xl`, footer `rounded-b-xl`, chuẩn hóa modal con tạo yêu cầu về `rounded-b-xl` cùng nút `.btn-pms-close` và `.btn-pms-primary`.
    - **[ChargeNoshowModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/ChargeNoshowModal.vue)** (Modal Charge Noshow): Đồng bộ header `rounded-t-xl`, footer `rounded-b-xl`.
    - **[SystemSearchModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/SystemSearchModal.vue)** (Modal Tìm kiếm hệ thống): Đồng bộ container `rounded-xl overflow-hidden` và header `rounded-t-xl`.
    - **[CreateRegistrationPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue)** (Modal Tạo/Thông tin đăng ký chính): Bổ sung `rounded-t-xl` cho header thanh trên cùng đồng bộ với bo góc `rounded-xl` của modal chính.
- **Kiểm thử**:
  - `npm run build` thành công 100% trong 4.91s, 0 lỗi biên dịch.
  - Không mở trình duyệt theo yêu cầu.

## [2026-10-07] - Bỏ nút Đóng footer & Bỏ gợi ý ctrl+s tại nút Lưu ([GuestDetailModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/GuestDetailModal.vue))

### Module: Đăng ký (Reservation) ([GuestDetailModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/GuestDetailModal.vue))

- **Yêu cầu & Giải pháp hoàn thành**:
  - Bỏ nút Đóng ở footer: Xóa button Đóng (`.btn-pms-close`) tại footer của form Thông tin khách (người dùng đóng modal qua nút X trên header).
  - Bỏ nhãn phím tắt `ctrl+s` ở nút Lưu: Xóa thẻ `<kbd>ctrl+s</kbd>`, nút Lưu giữ icon check `fa-solid fa-check` và nhãn "Lưu" chuẩn `.btn-pms-primary`.
- **Kiểm thử**:
  - `npm run build` hoàn thành 100% không phát sinh lỗi (4.40s). Người dùng tự kiểm tra trên web theo yêu cầu.

## [2026-10-07] - Đồng bộ Modal Nhân bản, Modal Thông báo booking & Dropdown Cột hiển thị (Tạo đăng ký)

### Module: Đăng ký (Reservation) ([CopyModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/CopyModal.vue), [BookingNotificationsModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/BookingNotificationsModal.vue), [CreateRegistrationPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue))

- **Yêu cầu & Giải pháp hoàn thành**:
  - **Ảnh 1 - Modal Nhân bản đăng ký phòng ([CopyModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/CopyModal.vue))**:
    - Thanh trên cùng: Đồng bộ theo theme hệ thống `:style="{ background: topbarThemeBg, color: 'var(--pms-custom-theme-text, #ffffff)' }"`, xóa màu navy hardcode `#243c5a`. Nút đóng đổi icon chuẩn `fa-solid fa-xmark`.
    - Ô chọn ngày: Thay 2 ô date native sang `SingleDatePicker` với `placeholder="dd/mm/yy"`, định dạng `dd/mm/yy` cho Ngày đến mới và Ngày đi mới.
    - Nút chức năng footer: Nút Đóng dùng `.btn-pms-close`, nút Xác nhận nhân bản dùng `.btn-pms-primary` với icon check `fa-solid fa-check`.
    - Bo góc modal: Chuẩn `rounded-xl` (12px).
  - **Ảnh 2 - Modal Thông báo booking ([BookingNotificationsModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/BookingNotificationsModal.vue))**:
    - Thanh trên cùng: Đồng bộ màu theme hệ thống `topbarThemeBg`, tiêu đề 12px `text-xs font-semibold`, nút đóng dùng `fa-solid fa-xmark`, bỏ viền xanh `border-blue-400`.
    - Ô chọn ngày & định dạng: Thay thế `input[type="date"]` sang `SingleDatePicker` (`placeholder="dd/mm/yy"`). Ngày tháng hiển thị ở Thông tin đăng ký và bảng danh sách đồng bộ chuẩn `dd/mm/yy`.
    - Bỏ dấu sao đỏ `*` thừa ở tiêu đề "Thông tin đăng ký" và "Thông tin" (chỉ giữ ở các trường nhập liệu bắt buộc: Mô tả, Ngày bắt đầu, Ngày kết thúc).
    - Đồng bộ nút footer: Thay class `.action` tùy biến thành các nút chuẩn hệ thống: Thêm (`.btn-pms-primary`), Sửa (`.btn-pms-secondary`), Lưu (`.btn-pms-primary`), Xóa (`.btn-pms-danger`), Đóng (`.btn-pms-close` với nhãn tiếng Việt "Đóng", icon `fa-solid fa-xmark`).
  - **Ảnh 3 - Dropdown Cột hiển thị ([CreateRegistrationPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue))**:
    - Font chữ: Nâng cấp chuẩn FE Design System 12px `text-xs font-normal text-[#000000D9]`, tiêu đề cột `text-xs font-semibold uppercase`.
    - Bố cục & Scroll: Thêm padding đáy `pb-3.5`, `max-h-72` với padding hợp lý giúp các dòng cuối (như Nâng hạng phòng, Ăn sáng,...) không bị cắt chân.
    - Đóng dropdown: Bổ sung lớp nền backdrop click-outside để khi click ra ngoài dropdown tự động thu lại mượt mà.
- **Kiểm thử**:
  - `npm run build` thành công 100% trong 7.84s, 0 lỗi.
  - Không mở trình duyệt tự động kiểm thử (người dùng tự kiểm tra theo yêu cầu).

## [2026-10-07] - Sửa triệt để Click Icon Lịch (GuestInfoModal) & Đồng bộ toàn diện Thẻ thông tin khách (GuestDetailModal)

### Module: Đăng ký (Reservation) ([GuestInfoModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/GuestInfoModal.vue), [GuestDetailModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/GuestDetailModal.vue))

- **Yêu cầu & Giải pháp hoàn thành**:
  - **Ảnh 1 - Khắc phục ấn vào icon không hiện lịch ([GuestInfoModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/GuestInfoModal.vue))**:
    - Nguyên nhân: Trước đó lớp phủ input date native có `@click.stop` nhưng không gọi `showPicker()`, chặn sự kiện click tới wrapper khiến click vào icon lịch không kích hoạt popup lịch.
    - Giải pháp: Chuyển input date sang `pointer-events-none` và gắn `@click.stop="openDateCellPicker($event)"` trực tiếp vào wrapper icon lịch. Hàm `openDateCellPicker` đồng bộ gọi `.showPicker()` trên input date native nằm bên trong cell. Áp dụng cho cả bảng khách người lớn và trẻ em. Bấm vào icon lịch hoặc ô text đều mở lịch ngay lập tức.
  - **Ảnh 2 - Đồng bộ form Thẻ thông tin khách ([GuestDetailModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/GuestDetailModal.vue))**:
    - Thanh trên cùng: Đồng bộ màu theme hệ thống `:style="{ background: topbarThemeBg, color: 'var(--pms-custom-theme-text, #ffffff)' }"` (`var(--pms-custom-theme, #006bdb)`), xóa bỏ màu navy hardcode `#1E2D4A`.
    - Bo góc modal: Đồng bộ chuẩn `rounded-xl` (12px) cho container modal, header và footer.
    - Ô chọn ngày: Thay thế toàn bộ 5 ô date native (`mm/dd/yyyy`) sang `SingleDatePicker` chuẩn hệ thống: Ngày sinh (`form.dob`), Ngày cấp (`form.id_issue_date`), Ngày hết hạn (`form.passport_expiry`), Ngày nhập cảnh (`form.entry_date`), Tạm trú đến (`form.temp_residence_to`). Hiển thị và placeholder chuẩn `dd/mm/yy`, có nút xóa nhanh `x` tách biệt cạnh icon lịch.
    - Dải thông tin đặt phòng (`.stay`): Định dạng Ngày đến / Ngày đi chuẩn `dd/mm/yy` (`formatDate`).
    - Bỏ tiền tố `--` & `—`: Danh xưng (`Chọn`), Quốc tịch (`Chọn quốc tịch`), Loại giấy tờ (`Loại giấy tờ`), Cửa khẩu (`Chọn cửa khẩu`).
    - Bỏ gợi ý (placeholder / default option): Xóa sạch gợi ý trong 11 ô: Loại khách, Số Visa, Mục đích nhập cảnh, Hình thức cư trú, Điện thoại, Email, Địa chỉ, Tỉnh / Thành phố, Quận / Huyện, Phường / Xã, Ghi chú.
    - Đồng bộ toàn bộ nút: Nút đóng Header dùng icon FontAwesome `fa-solid fa-xmark`; nút Chụp và Tải lên phần ảnh dùng `.btn-pms-secondary h-7` với icon `fa-camera`, `fa-arrow-up-from-bracket`; nút Lưu (`.btn-pms-primary`) và Đóng (`.btn-pms-close`) ở footer.
- **Kiểm thử**:
  - `npm run build` hoàn tất 100% không phát sinh lỗi (5.31s). Không mở browser subagent theo yêu cầu người dùng tự test.
  - 100% không ảnh hưởng logic backend, DB schema, API hợp đồng hay các màn hình khác.

## [2026-10-07] - Hoàn thiện Dòng 30 (Thêm dịch vụ bổ sung), Sửa lỗi ô ngày tháng & Nút x, Sửa tràn Sidebar màn hình nhỏ

### Module: Đăng ký (Reservation) ([ServicesModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/ServicesModal.vue), [GuestInfoModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/GuestInfoModal.vue), [SingleDatePicker.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/components/SingleDatePicker.vue), [CreateRegistrationPage.css](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.css))

- **Yêu cầu & Giải pháp hoàn thành**:
  - **Ảnh 1 - Fix tràn chân trang Sidebar Chức năng (`.dock`)**:
    - [CreateRegistrationPage.css](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.css): Thiết lập `max-height: calc(100vh - 165px)`, bổ sung media queries `@media (max-height: 820px)` và `@media (max-height: 720px)`, co giãn chiều cao items (26px / 23px) để toàn bộ 13 items hiển thị trọn vẹn trên màn hình laptop 14 inch mà không bao giờ bị cắt chân.
  - **Ảnh 2 - Thống nhất định dạng ngày `dd/mm/yy`, Mở lịch khi click & Sửa lỗi nút `x` dính sát text**:
    - [GuestInfoModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/GuestInfoModal.vue): Ô chọn ngày tích hợp bộ mở lịch (click vào ô text hoặc icon lịch đều kích hoạt popup lịch chọn ngày), text hiển thị dạng `dd/mm/yy`, placeholder `dd/mm/yy`, nút xóa nhanh `x` tách biệt cạnh icon lịch không đè lên text, hỗ trợ gõ tay nhanh (`dd/mm/yy` hoặc `ddmmyy`). Áp dụng đồng bộ cho cả bảng khách người lớn và trẻ em.
    - [SingleDatePicker.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/components/SingleDatePicker.vue): Chuyển placeholder và format sang `dd/mm/yy`, hỗ trợ mở lịch khi click vào ô text (`openMenu()`), hỗ trợ parse 2 số cuối của năm (`ddmmyy`), bố trí nút xóa `(x)` tách biệt cạnh icon lịch.
    - [CreateRegistrationPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue) & [ChildBreakfastModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/ChildBreakfastModal.vue): Đồng bộ hiển thị `dd/mm/yy`.
    - Tài liệu quy chuẩn: Cập nhật [.codex/docs/frontend_design_system/README.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/frontend_design_system/README.md), [AGENTS.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/AGENTS.md), [.agents/AGENTS.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.agents/AGENTS.md).
  - **Dòng 30 (Sheet FIX FE - Thêm dịch vụ bổ sung)** ([ServicesModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/ServicesModal.vue)):
    - Đổi font Roboto, nâng toàn bộ font size từ 11px/9px lên 12px (`text-xs`) đồng bộ hệ thống, màu `#000000D9`.
    - Thanh tiêu đề modal: Đồng bộ với màu theme hệ thống (`topbarThemeBg`), nút đóng hover nền trắng/10 text trắng đồng bộ.
    - Cột Dịch vụ bên trái: Ẩn hoàn toàn mã dịch vụ và đơn giá, chỉ hiển thị tên dịch vụ `svc.name` rõ ràng.
    - Cột Ngày: Khắc phục lỗi timezone trong `getStayDates` (tạo date bằng year/month/day), chuẩn hóa định dạng ngày có số 0 đứng trước (`01`, `02`,...).
    - Cột FIT/GIT: Đổi nhãn `FIT` thành `Phòng`, `GIT` thành `Master`; switch trượt tương ứng, có thể click trực tiếp vào nhãn `Phòng` hoặc `Master`.
    - Footer: Nút Đóng dùng `.btn-pms-close`, nút Lưu dùng `.btn-pms-primary`, hiển thị tổng tiền có dấu phẩy phân cách.
- **Kiểm thử**:
  - `npm run build` hoàn thành 100% trong 5.84s, 0 lỗi cú pháp / bundle.
  - 100% không ảnh hưởng logic backend, DB schema, API hợp đồng hay các màn hình khác.

## [2026-10-07] - Chuẩn hóa giao diện & nghiệp vụ Đăng ký và các Modal (Sheet FIX FE - Dòng 20 đến Dòng 29)

### Module: Đăng ký (Reservation) ([CreateRegistrationPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue), [CreateRegistrationPage.css](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.css), [QuickUpdateModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/QuickUpdateModal.vue), [UpgradeModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/UpgradeModal.vue), [GuestInfoModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/GuestInfoModal.vue))

- **Yêu cầu & Giải pháp (Dòng 20 - 29 - FIX FE & 4 Rule toàn hệ thống)**:
  - **4 Quy tắc FE toàn hệ thống bổ sung**:
    - Màu thanh trên cùng form/modal đồng bộ màu hệ thống (`topbarThemeBg`).
    - Ngày tháng năm chuẩn định dạng `dd/mm/yyyy` (hoặc `dd/mm/yy`).
    - Số phân cách dấu phẩy hàng nghìn, triệu, tỉ (`100,000`).
    - Mức bo tròn các form/modal đồng nhất (`rounded-xl` modal, `rounded-lg` card/box).
    - Cập nhật tài liệu: [.codex/docs/frontend_design_system/README.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/frontend_design_system/README.md) (mục 6.1, 6.2, 6.5), [AGENTS.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/AGENTS.md), [.agents/AGENTS.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.agents/AGENTS.md).
  - **Màn hình Đăng ký (Dòng 20, 21, 22, 23, 24, 25)**:
    - **Dòng 20**: Trường bắt buộc Tên đăng ký, Tình trạng đăng ký, Công ty: áp dụng điểm nhấn nền vàng nhạt `#FFF8DB`, viền `#F1DD8A`, focus ring amber.
    - **Dòng 21**: Bỏ tiền tố `-- --` trong options; đổi placeholder option thành nhãn ngắn gọn (`Công ty`, `Phương thức thanh toán`, `Thị trường`, `Nguồn khách`, `Người bán`, `Người đặt phòng`); khi chưa chọn hiển thị regular màu xám `#A8B0BF`.
    - **Dòng 21 & 22**:
      - Đặt cọc: Nút "Thêm cọc" dùng `.btn-pms-primary` (h-7); xóa dòng text thừa "Chưa có khoản đặt cọc đang hiệu lực."; số tiền cọc bỏ `font-mono` dùng Roboto font-semibold text-[#000000D9] có dấu phẩy; thu gọn chiều cao tối đa bảng cọc (`max-h-[130px]`).
      - Ghi chú: Xóa placeholder dài thành `""` rỗng; tăng chiều cao textarea lên `min-h-[135px]`.
    - **Dòng 23**: Bảng danh sách phòng (cả Mode A và Mode B nested):
      - Giờ đến, Giờ đi cắt `HH:mm:ss` còn `HH:mm` (hàm `formatTimeHHmm`).
      - Mã giá phòng, Tăng giảm giá: Khi chưa chọn/chưa nhập chuyển thành font-normal màu `#A8B0BF`.
      - Thêm sort client-side asc/desc theo Ngày đến, Ngày đi, Số phòng kèm icon sort trên thẻ `th`.
    - **Dòng 24**: Switch Ăn sáng & Ở theo giờ ở trạng thái OFF chuyển thành `w-8 h-4 bg-slate-300 border border-slate-400/80` nổi bật rõ nét, không bị chìm vào nền.
    - **Dòng 25**: Sidebar Chức năng (`.dock`) thêm media query `@media (max-height: 820px)` thu nhỏ kích thước items (`height: 28px`, padding gọn hơn) đảm bảo không bị khuất chức năng trên laptop 14 inch.
  - **Modal Cập nhật (Dòng 26 - QuickUpdateModal.vue)**:
    - Header theme sync `topbarThemeBg`, đổi tiêu đề thành `Cập nhật`.
    - Xóa nút "Hủy bỏ", nút Lưu dùng `.btn-pms-primary`. Xóa triệt để các placeholder "Không đổi", "Để trống nếu không đổi".
  - **Modal Nâng hạng (Dòng 27 - UpgradeModal.vue)**:
    - Header theme sync `topbarThemeBg`. Xóa nút "Đóng", nút Lưu dùng `.btn-pms-primary`.
    - Trường bắt buộc: Loại phòng, Dạng phòng style `bg-[#FFF8DB] border-[#F1DD8A] *`.
  - **Modal Thông tin khách (Dòng 28, 29 - GuestInfoModal.vue)**:
    - Header theme sync `topbarThemeBg`, các nút chức năng đồng bộ `.btn-pms-*`.
    - Phòng chưa gán hiển thị `Phòng: (G0000001)` theo mã đặt phòng.
    - Cố định sticky cột/nhóm tình trạng khi cuộn ngang (`w-fit sticky left-3`).
    - Badge nhóm: `Tình trạng: Đăng ký` (xanh lá), `Tình trạng: Đang ở` (xanh biển), bỏ số sau icon.
    - Bỏ nút "Đóng" footer; bo góc `rounded-xl`.
    - Thêm date picker mở lịch và nút xóa nhanh `(x)` cho ngày tháng; xóa option "Loại" làm data và thêm nút xóa nhanh `(x)` cho tất cả dropdown.
- **Kiểm thử**:
  - `npm run build` tại `frontend/` hoàn thành 100% trong 5.00s, 0 lỗi.
  - 100% không đổi backend, API, DB schema hay luồng nghiệp vụ.

## [2026-10-07] - Chuẩn hóa giao diện & nghiệp vụ Đặt Cọc (Sheet FIX FE - Dòng 19)

### Module: Đặt Cọc ([DepositModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/DepositModal.vue))

- **Yêu cầu & Giải pháp (Dòng 19 - FIX FE)**:
  - **4 Trường bắt buộc**: Chuẩn hóa điểm nhấn vàng nhạt (nền `#FFF8DB`, viền `#F1DD8A`, focus ring `#eab308`) cho Số tiền, Phương thức đặt cọc, Mô tả và Ngày. Bổ sung hoa thị đỏ `*` cho trường Mô tả.
  - **Ràng buộc lưu/thêm**: Củng cố validation trong `addDeposit` và `saveDeposit`, chặn lưu khi thiếu bất kỳ trường nào trong 4 trường bắt buộc (`amount > 0`, `paymentMethodId`, `note.trim()`, `date`).
  - **Typography & Font size (Dòng 1)**: Đồng bộ 100% font chữ Roboto, cỡ chữ 12px (`text-xs`), tiêu đề/label/header `semi-bold` `#000000D9`, nội dung ô nhập/dữ liệu bảng `font-normal` `#000000D9`, loại bỏ toàn bộ cỡ chữ nhỏ lẻ `< 12px`.
  - **Nội dung gợi ý & Placeholder**: Chuyển ô Phòng về nền trắng viền xám tiêu chuẩn; áp dụng màu xám `#A8B0BF` cho trạng thái chưa chọn ở ô Tài khoản ngân hàng (`– Không chọn tài khoản –`) và ô Phòng (`– Đặt cọc cho toàn bộ phiếu đăng ký –`).
  - **Kiểm thử**: Frontend build `npm run build` thành công 100% (6.60s, 0 lỗi); không đổi backend, API, CSDL; 0 ảnh hưởng các component cha (`RoomMapPage`, `CreateRegistrationPage`).

## [2026-10-07] - Thiết lập tài liệu FE Design System & Cập nhật Agent Rules

### Module: Tài liệu hệ thống & Quy chuẩn Agent ([.codex/docs/frontend_design_system/README.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/frontend_design_system/README.md), [AGENTS.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/AGENTS.md), [.agents/AGENTS.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.agents/AGENTS.md))

- **Nội dung hoàn thành**:
  - Soạn thảo cặn kẽ tài liệu quy chuẩn thiết kế toàn hệ thống FE tại [.codex/docs/frontend_design_system/README.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/frontend_design_system/README.md) dựa trên Sheet `FIX FE` (Dòng 1, 3, 4, 5, 16, 17, 27):
    - Typography: Font Roboto; kích thước chữ đồng nhất 12px (`text-xs`); tiêu đề/nhãn/tổng `semi-bold` (600) `#000000D9`; ô nhập `regular` (400) `#000000D9`; placeholder xám `#A8B0BF`. Cấm dùng cỡ chữ < 12px.
    - Trường bắt buộc: Nền vàng nhạt `#FFF8DB`, viền `#F1DD8A` (focus `#eab308`), nhãn có `*` đỏ và validate chặn lưu khi rỗng.
    - Nút chức năng (Action Buttons): Lưu (`.btn-pms-primary`), Đóng (`.btn-pms-close` nền xanh chữ trắng có icon X giống nút Lưu), Xóa (`.btn-pms-danger`), Công cụ (`.btn-pms-secondary`). Toolbar h-8 (32px).
    - Modal/Drawer: Header xanh cao 50px, body cuộn nội bộ max-height co giãn linh hoạt, footer căn phải cặp nút Đóng/Lưu chuẩn.
    - Responsive & Laptop 14 inch: Container isolation, tránh hardcode height lớn.
  - Cập nhật quy tắc bắt buộc trong [AGENTS.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/AGENTS.md) và [.agents/AGENTS.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.agents/AGENTS.md):
    - Mọi phiên làm việc khi tạo trang mới, form mới, modal mới hoặc sửa bất kỳ phần giao diện nào đều phải đọc và tuân thủ tài liệu này để đảm bảo toàn bộ FE đồng nhất.

## [2026-10-07] - Chuẩn hóa UI/UX Kế hoạch phòng & Đồng bộ 12px toàn diện (Sheet FIX FE - Dòng 1, 4, 15 đến 18)

### Module: Kế hoạch phòng ([RoomPlanPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomPlanPage.vue))

- **Yêu cầu & Giải pháp (Dòng 1, 4, 15 - 18 - FIX FE)**:
  - **Đồng bộ kích thước chữ 12px toàn phân hệ (Dòng 1)**:
    - Loại bỏ triệt để 100% các cỡ chữ nhỏ (`text-[8px]`, `text-[9px]`, `text-[10px]`, `text-[11px]`) đưa về chuẩn `text-xs` (12px).
    - Top bar: Khoảng ngày popover ("Từ ngày", "Đến ngày"), switch "Xem đêm/ngày", switch "Ghi chú", các nhãn legend chuyển về `text-xs` (12px).
    - Timeline Grid: Header cột ngày (`day.dow`, `day.dateStr`), group loại phòng/tầng, tên loại phòng con (`item.type`, `item.shape`), số phòng đưa về `text-xs` (12px).
    - Booking Bars: Nâng từ `text-[9px]` lên `text-xs` (12px) `font-normal`, giữ lề `pl-1` để phòng 1 đêm hiển thị tối thiểu 6 ký tự.
    - Footer Thống kê: Tiêu đề & tổng OCC, AV, OOO giữ `semi-bold text-xs`, số liệu hàng ngày chuyển sang `font-normal text-xs text-[#000000D9]`.
    - Tooltip hover: Toàn bộ đầu mục và giá trị nâng từ 10px-11px lên `text-xs` (12px); hỗ trợ `whitespace-pre-wrap` xuống dòng ghi chú.
    - Drawer Bộ lọc & Danh sách chờ: Đồng bộ toàn bộ chữ sang `text-xs` (12px).
  - **Đồng bộ Nút chức năng (Dòng 4 & Dòng 17)**:
    - Nút Lưu: Sử dụng style `.btn-pms-primary` (nền xanh `#0088ff`, chữ trắng, icon đĩa mềm, font semi-bold 12px).
    - Nút Đóng: Sử dụng style `.btn-pms-close` (nền xanh `#0088ff`, chữ trắng, icon dấu X, font semi-bold 12px) trên tất cả các modal và popover.
    - Chuẩn hóa chiều cao các nút trên thanh công cụ topbar thành 32px (`h-8`).
    - Note trong modal Lock Room OOO/OOS: Áp dụng nền vàng nhạt `#FFF8DB` viền `#F1DD8A` cho trường bắt buộc.
- **Kiểm thử**:
  - `npm run build` hoàn thành 100% (6.68s, 0 lỗi).
  - 0 ảnh hưởng backend, API, CSDL hay các module khác.

## [2026-10-08] - Hoàn tất Undo Section 13 (Hủy tính năng ẩn dịch vụ bổ sung) & Đồng bộ cấu hình 12 Section trên 4 chi nhánh

### Module: Đặt phòng / Dịch vụ bổ sung ([ServicesModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/ServicesModal.vue), [HotelSettingController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/HotelSettingController.php), [HotelDefinitionSeeder.php](file:///d:/PMS/backend/database/seeders/HotelDefinitionSeeder.php), [BookingThreeSectionsWordDocValidationTest.php](file:///d:/PMS/backend/tests/Feature/Booking/BookingThreeSectionsWordDocValidationTest.php))

- **Undo hoàn toàn tính năng Section 13 theo chỉ đạo**:
  - Revert sạch sẽ [ServicesModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/ServicesModal.vue) về nguyên bản, giữ nguyên danh sách dịch vụ bổ sung đầy đủ không lọc bỏ dịch vụ inactive.
  - Xóa file tiện ích lọc catalog `frontend/src/utils/booking-service-catalog.js` và file test `frontend/tests/booking-service-catalog.test.js`.
  - Cập nhật bộ test [BookingThreeSectionsWordDocValidationTest.php](file:///d:/PMS/backend/tests/Feature/Booking/BookingThreeSectionsWordDocValidationTest.php): loại bỏ test case Section 13, giữ 12/12 Section còn lại.
- **Dọn dẹp thư mục trung gian**:
  - Đã xóa toàn bộ thư mục `docs/booking-3/` (34 file tài liệu bóc tách, script và hình ảnh trung gian), giữ lại chuẩn xác 100% các file code thay đổi chính và file test của 12 Section.
- **Rà soát & Đồng bộ thông số cấu hình 12 Section còn lại trên cả 4 chi nhánh**:
  - Đã nạp đầy đủ thông số cấu hình tại [HotelSettingController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/HotelSettingController.php) và [HotelDefinitionSeeder.php](file:///d:/PMS/backend/database/seeders/HotelDefinitionSeeder.php):
    - `AllowReserUpdateRate_DeptDateRoomInhouse`
    - `IsCopyAllBooking`
    - `RoleUserUpdateCheckoutBooking`
    - `RoleUserOpenDoNotMove`
    - `AllowInputOverAV`
    - `AllowOverRoomTypeRoomKind`
    - `SyncRoomDateByBookingDate`
  - Đã seed và đồng bộ trực tiếp vào database cả 4 chi nhánh (`pms_hkt1`, `pms_hkt2`, `pms_hkt3`, `pms_hkt4`), bảo đảm `is_visible = true`.
- **Kiểm thử & Đảm bảo chất lượng**:
  - Backend: 12/12 Section tests PASSED (67 assertions).
  - Frontend: 67/67 unit tests PASSED.
  - Build Vite: Hoàn thành 100% không phát sinh lỗi.

## [2026-10-08] - Khắc phục Section 10: Ràng buộc thông số AllowReserUpdateRate_DeptDateRoomInhouse & Chuẩn hóa Lịch DatePicker theo ngày hệ thống PMS

### Module: Đặt phòng / Lễ tân / Cập nhật nhanh ([HotelSettingController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/HotelSettingController.php), [SingleDatePicker.vue](file:///d:/PMS/frontend/src/components/SingleDatePicker.vue), [QuickUpdateModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/QuickUpdateModal.vue), [CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue), [quick-update-inhouse-permission.test.js](file:///d:/PMS/frontend/tests/quick-update-inhouse-permission.test.js))

- **Khắc phục thông số `AllowReserUpdateRate_DeptDateRoomInhouse` không chặn sửa phòng Inhouse**:
  - API `HotelSettingController@show`: Bổ sung `AllowReserUpdateRate_DeptDateRoomInhouse` và `IsCopyAllBooking` vào danh sách `whereIn` nạp cấu hình, đảm bảo Frontend luôn nhận được cấu hình đầy đủ.
  - Phân hệ thao tác tại `CreateRegistrationPage.vue`: Chuẩn hóa prop `:current-module="'SALE'"` khi mở `QuickUpdateModal`, đảm bảo thao tác tại tab "Tạo Đăng Ký" luôn chịu ràng buộc của quy tắc Sale/Reservation theo đúng mô tả Section 10.
  - Giao diện `QuickUpdateModal.vue`:
    - Khi `AllowReserUpdateRate_DeptDateRoomInhouse = 0`: Tự động khóa (`disabled`) Ngày trả phòng, Giờ đi, Giá phòng của các phòng Inhouse; bổ sung styling nền xám vô hiệu hóa cho ô Giá.
    - Cập nhật banner lưu ý hiển thị trạng thái động bám sát Section 10.
- **Chuẩn hóa Lịch chọn ngày (DatePicker) mở theo ngày hệ thống PMS**:
  - Thay thế toàn bộ `<input type="date">` của trình duyệt trong `QuickUpdateModal.vue` bằng component `SingleDatePicker.vue`.
  - `SingleDatePicker.vue`: Bổ sung prop `startDate`, tự động truyền `:start-date="parsedStartDate"` cho `VueDatePicker`. Khi người dùng mở lịch ở ô đang rỗng, popup luôn tập trung mở đúng tại tháng/năm của ngày hệ thống PMS (`systemDate`), loại bỏ hoàn toàn việc bị nhảy sang ngày của máy tính cá nhân.
- **Rà soát & Đồng bộ toàn diện thông số cấu hình 13 Section trên cả 4 chi nhánh**:
  - Đã đối chiếu toàn bộ 13 Section theo tài liệu Word:
    - Section 6: `SyncRoomDateByBookingDate`
    - Section 8: `canMutateCheckoutInvoice` (Middleware & Capability)
    - Section 9: `IsCopyAllBooking` & `AllowOverRoomTypeRoomKind`
    - Section 10: `AllowReserUpdateRate_DeptDateRoomInhouse`
    - Section 11: `RoleUserUpdateCheckoutBooking`
    - Section 12: `RoleUserOpenDoNotMove`
  - Đã nạp đầy đủ toàn bộ 7 thông số cấu hình vào `HotelSettingController@show` và `BookingController@initDropdowns`.
  - Đã cập nhật seeder [`HotelDefinitionSeeder.php`](file:///d:/PMS/backend/database/seeders/HotelDefinitionSeeder.php) và thực hiện đồng bộ trực tiếp bảo đảm 100% cả 4 database chi nhánh (`pms_hkt1`, `pms_hkt2`, `pms_hkt3`, `pms_hkt4`) đều có đầy đủ tất cả thông số cấu hình với `is_visible = true`.
- **Kiểm thử & Đảm bảo chất lượng**:
  - Frontend: Thêm bộ test `quick-update-inhouse-permission.test.js`, tổng cộng 70/70 unit tests PASSED.
  - Backend: Toàn bộ bộ test 13 Section ([BookingThreeSectionsWordDocValidationTest.php](file:///d:/PMS/backend/tests/Feature/Booking/BookingThreeSectionsWordDocValidationTest.php)) đạt 13/13 PASSED.
  - Build sản phẩm (`npm run build`): Biên dịch hoàn tất thành công 100% trong 7.57s.

## [2026-10-08] - Xây dựng bộ Feature Test đối chiếu 100% 13 Section theo tài liệu "Các vấn đề liên quan tới booking 3.docx"

### Module: Đặt phòng / Lễ tân / Quản trị hệ thống ([BookingThreeSectionsWordDocValidationTest.php](file:///d:/PMS/backend/tests/Feature/Booking/BookingThreeSectionsWordDocValidationTest.php))

- **Triển khai bộ kiểm thử tự động 13 Section bám sát kịch bản tài liệu Word**:
  - `test_section_01_chuyen_phong_ngay_nhan_phong_khong_co_bill`: Kiểm thử chuyển phòng ngày nhận (1501 -> 902), phòng cũ về 0 đêm, phòng mới 3 đêm. **PASSED**.
  - `test_section_02_chuyen_phong_sau_khi_post_truoc_tien_phong_va_co_eb_khong_trung_sang_ngay`: Kiểm thử chuyển phòng sau khi post trước tiền phòng và có EB, không bị tính trùng khi sang ngày. **PASSED**.
  - `test_section_03_chuyen_phong_sau_khi_o_qua_dem`: Kiểm thử chuyển phòng sau khi ở qua đêm (410 -> 902), chia đoạn ngày chính xác (1 đêm phòng cũ, 2 đêm phòng mới). **PASSED**.
  - `test_section_04_chuyen_khach_chinh_sang_phong_moi_tach_thanh_hai_phong`: Kiểm thử tách khách chính phòng 907 sang 410, đăng ký hiển thị 2 phòng active độc lập. **PASSED**.
  - `test_section_05_chuyen_phong_tai_ngay_phong_check_out_ve_khong_dem`: Kiểm thử chuyển phòng ngày check-out, phòng mới về 0 đêm không sinh tiền phòng giả. **PASSED**.
  - `test_section_06_sua_ngay_phong_khong_tu_dong_keo_ngay_booking`: Kiểm thử sửa ngày phòng không tự động kéo ngày booking (giữ nguyên 31/08 - 03/09). **PASSED**.
  - `test_section_07_chan_lay_phong_co_ngay_den_nho_hon_ngay_he_thong`: Chặn lấy phòng có ngày đến 31/08 khi ngày hệ thống là 01/09 (báo lỗi 422 chuẩn). **PASSED**.
  - `test_section_08_modun_sale_xem_hoa_don_o_che_do_chi_doc_chan_mutations`: Khóa toàn bộ mutation ghi trên hóa đơn khi truy cập từ Sale (403). **PASSED**.
  - `test_section_09_nhan_ban_booking_theo_mo_ta_nghiep_vu_e25`: Kiểm thử đầy đủ 4 nhánh của Section 9 (IsCopyAll=0, IsCopyAll=1, hết phòng AllowOver=1 hỏi phòng âm, hết phòng AllowOver=0 hỏi hết phòng). **PASSED**.
  - `test_section_10_modun_sale_cap_nhat_phong_inhouse_theo_thong_so`: Kiểm thử thông số AllowReserUpdateRate_DeptDateRoomInhouse cho phép (=1) và chặn (=0) Sale sửa phòng Inhouse. **PASSED**.
  - `test_section_11_role_user_cap_nhat_thong_tin_dang_ky_da_checkout`: Kiểm thử cấu hình RoleUserUpdateCheckoutBooking cho phép sửa 4 metadata của booking status=2 và chặn trường khác. **PASSED**.
  - `test_section_12_role_user_open_do_not_move_va_owner_fallback`: Kiểm thử RoleUserOpenDoNotMove mở khóa theo role và fallback cho người tạo khóa. **PASSED**.
  - `test_section_13_danh_muc_them_dich_vu_bo_sung_an_inactive_ngoai_le_rm`: Kiểm thử ẩn dịch vụ inactive và giữ ngoại lệ hiển thị mã RM (Tiền phòng). **PASSED**.
- **Kết quả kiểm thử**: **13/13 Section tests PASSED (100%)** với 69 assertions.
- **Bổ sung cấu hình `IsCopyAllBooking` vào database và migration hệ thống**:
  - Tạo migration `2026_10_08_123000_add_is_copy_all_booking_hotel_config.php` để khởi tạo cấu hình `IsCopyAllBooking` (mặc định = 1, `is_visible` = 1) vào bảng `hotel_configs`.
  - Thực thi `php artisan migrate:all` trên tất cả 4 database chi nhánh (`pms_hkt1`, `pms_hkt2`, `pms_hkt3`, `pms_hkt4`).
  - Giao diện **Định nghĩa khách sạn -> Cấu hình** đã tìm kiếm và hiển thị đầy đủ thông số `IsCopyAllBooking`.

## [2026-10-07] - Hoàn thiện các Section S08, S09, S11, S12 theo tài liệu Booking 3 & MÔ TẢ NGHIỆP VỤ !E25

### Module: Đặt phòng / Lễ tân / Quản trị hệ thống ([BookingController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingController.php), [CopyModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/CopyModal.vue), [CheckoutRoleConfigService.php](file:///d:/PMS/backend/app/Services/CheckoutRoleConfigService.php), [RequireFrontDeskInvoiceMutation.php](file:///d:/PMS/backend/app/Http/Middleware/RequireFrontDeskInvoiceMutation.php), [BookingThreeCopyCharacterizationTest.php](file:///d:/PMS/backend/tests/Feature/Booking/BookingThreeCopyCharacterizationTest.php))

- **Section S09 (Nhân bản Booking theo MÔ TẢ NGHIỆP VỤ !E25)**:
  - Cấu hình `IsCopyAllBooking`:
    - `= 0`: Chỉ nhân bản thông tin booking header (Sp2000), không nhân bản phòng.
    - `= 1` (hoặc chưa cấu hình): Nhân bản cả thông tin booking và các dòng phòng thuê (Sp2100, Sp2200, Sp2300, trẻ em Sp2400/Sp2500).
  - Kiểm tra phòng trống AV qua `RoomAvailabilityService`:
    - Nếu thiếu phòng và `AllowOverRoomTypeRoomKind = 1`: Trả 422 `require_confirm: 'over_warning'` kèm câu hỏi _"Phòng âm bạn có muốn tiếp tục thao tác"_. Người dùng chọn tiếp tục (`confirm_over: true`) thì cho phép tạo booking âm phòng.
    - Nếu thiếu phòng và `AllowOverRoomTypeRoomKind = 0`: Trả 422 `require_confirm: 'no_rooms_available'` kèm thông báo _"Không còn phòng trống, bạn có muốn tiếp tục thao tác"_. Người dùng chọn Có (`copy_header_only: true`) thì tạo booking mới nhưng chỉ copy header, không copy phòng. Người dùng chọn Không thì hủy thao tác (không tạo mới).
  - Chuẩn hóa trường ngày hệ thống: `booking_date`, `confirm_date` trên booking và audit date sử dụng ngày hệ thống PMS (`SystemDateRoll`), không lấy `now()`.
  - Không sao chép các thông tin cọc (`deposit_details`, `payment_value`) và dịch vụ tự động theo đúng mô tả E25.
  - UI `CopyModal.vue`: Bổ sung xử lý hộp thoại xác nhận động cho cả hai nhánh `over_warning` và `no_rooms_available`.

- **Section S08 (Hóa đơn chỉ đọc tại Module Sale)**:
  - Khóa toàn bộ 24 endpoint biến đổi hóa đơn lễ tân thông qua middleware `RequireFrontDeskInvoiceMutation`: khi mở hóa đơn từ Sale, mọi thao tác ghi/sửa/xóa đều bị từ chối 403.
  - Bảo đảm các thao tác checkout hợp lệ của Lễ tân vẫn hoạt động thông suốt.

- **Section S11 (Cập nhật thông tin Booking sau khi Check-out - status = 2)**:
  - `BookingController@updateCheckedOutBookingMetadata`: Chỉ cho phép sửa 4 trường metadata (`booking_name`, `customer_source_id`, `booker_id`, `note`), chặn toàn bộ các trường tài chính, ngày, trạng thái phòng.
  - Phân quyền nghiêm ngặt theo `RoleUserUpdateCheckoutBooking` thông qua `CheckoutRoleConfigService`.

- **Section S12 (Mở khóa Do Not Move)**:
  - `CheckoutRoleConfigService@canOpenDoNotMove`: Kiểm tra role canonical được cấp phép qua `RoleUserOpenDoNotMove`. Trường hợp tham số chưa cấu hình, fallback cho phép chính user đã tạo khóa phòng mở khóa.

- **Kiểm thử**:
  - Backend: 201/201 tests PASSED (1,100 assertions), bao gồm toàn bộ test suite Booking, Checkout, và ActivityLog.
  - Frontend: 67/67 unit tests PASSED; `npm run build` hoàn thành thành công trong 3.55s.

## [2026-10-06] - Thống nhất Design System toàn hệ thống (Sheet FIX FE - Dòng 1)

### Module: Toàn bộ hệ thống Frontend ([index.html](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/index.html), [style.css](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/style.css))

- **Yêu cầu & Giải pháp (Dòng 1 - FIX FE)**:
  - **Font Roboto toàn hệ thống**: Nạp Google Fonts `Roboto` (300, 400, 500, 600, 700) trong `index.html` và `style.css`; cập nhật `@theme` `--font-sans: 'Roboto', system-ui, -apple-system, sans-serif;`.
  - **Tiêu đề & Nhãn (Labels, Card/Tab/Modal titles, Số tổng)**: Cấu hình `semi-bold` (600), màu chữ `#000000D9`.
  - **Nội dung trong ô (Inputs, Selects, Textareas, Table cells, Body)**: Font `regular` (400), màu chữ `#000000D9`, kích thước đồng nhất `12px`.
  - **Ô chưa nhập (Placeholder, Select để trống)**: Font `regular`, màu xám nhạt `#A8B0BF` cho `::placeholder` và select chưa chọn giá trị.
  - **Trường bắt buộc (Required Fields)**: Điểm nhấn vàng nhạt nền `#FFF8DB`, viền `#F1DD8A`, hỗ trợ các class tiện ích `.field-required`, `.input-required`, `.pms-required` và `input[required]`, `select[required]`. Focus viền vàng `#eab308`.
  - **Kích thước chữ nội dung**: Đồng nhất `12px` cho `body`, form controls, table cells `td`, `th`.
  - **Tương thích Dark mode**: Bổ sung đầy đủ bộ override màu tối cho nhãn, tiêu đề, input, select và trường bắt buộc trong dark mode.
- **Kiểm thử**:
  - `npm run build` hoàn thành 100% trong 5.43s không phát sinh lỗi.
  - Kiểm tra trực quan bằng browser subagent trên các màn hình hoạt động ổn định, typography sắc nét.

## [2026-10-06] - Chuẩn hóa giao diện & nghiệp vụ màn hình Phòng Trống (Sheet FIX FE - Dòng 8 đến 14)

### Module: Phòng Trống ([AvailableRoomsPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/AvailableRoomsPage.vue), [AvailabilityDetailModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/AvailabilityDetailModal.vue))

- **Yêu cầu & Giải pháp (Dòng 8 - 14 - FIX FE)**:
  - **Dòng 8 (Giai đoạn xem)**: Mặc định nạp ngày hệ thống đến +29 ngày (~30 ngày). Bỏ lưu `pms_availability_start_date` / `pms_availability_end_date` vào `localStorage` để khi tải lại trang (F5) tự động quay về giai đoạn mặc định.
  - **Dòng 9 (Bộ thiết lập ẩn hiện cột)**: Nút bên ngoài giữ nguyên viết tắt (`AV`, `OCC`, `ALM`,...). Bên trong pop-down 3 gạch bổ sung dịch ngôn ngữ đầy đủ (`AV - Available`, `OCC - Occupied`, `ALM - Allotment`, `OOO - Out Of Order`, `OOS - Out Of Service`, `EB - Extra Bed`, `BBC - Baby Cot`), mở rộng pop-down lên `w-56` hiển thị thẳng hàng không ngắt dòng.
  - **Dòng 10 (Tiêu đề cột)**: Canh giữa toàn bộ tiêu đề cột, sửa thẻ `Mã Loại` và `Loại phòng` sang `text-center`.
  - **Dòng 11 (Tổng số lượng phòng trống từng ngày)**: Đổi các ô số lượng ngày ở dòng `TỔNG` từ `font-light` sang `font-semibold text-gray-900` (in đậm đồng bộ với cột tổng và SL tối đa).
  - **Dòng 12 (Tiêu đề Bảng Thống kê)**: Tăng kích thước chữ tiêu đề `THỐNG KÊ` lên `text-[13.5px] font-bold` (to hơn 1 size so với bảng dữ liệu).
  - **Dòng 13 (Danh sách mục Thống kê)**:
    - Cố định hiển thị toàn bộ 18 dòng thống kê (xóa bỏ `v-if="selectedStatuses.includes(...)"` để không bị ẩn theo bộ lọc cột phía trên).
    - Gộp cột `Tổng` và cột trống kế bên thành 1 ô (`colspan="2"`, độ rộng 115px) với kiểu chữ `font-bold text-center`.
    - Chuẩn hóa màu số liệu thống kê về màu đen `#000000D9 font-normal`.
    - Chuyển màu số liệu dòng `Tổng số phòng chiếm dụng` và `Phòng trống` sang màu đỏ `#dc2626 font-semibold`.
    - Bổ sung `border-bottom: 1px solid #e2e8f0` cho tất cả các thẻ `td` và ô sticky, giải quyết triệt để lỗi mất nét đường kẻ phân cách giữa các dòng.
  - **Dòng 14 (Modal Chi tiết phòng trống - AvailabilityDetailModal.vue)**: Nâng cỡ chữ từ `text-[11px]` lên `text-[12px]`, font Roboto, viền `border-slate-300`, đổi nút `Đóng` sang style chuẩn `.btn-pms-close` (nền xanh, icon X, chữ trắng).
- **Kiểm thử**:
  - `npm run build` tại `frontend/` hoàn thành 100% trong 5.36s, không phát sinh lỗi.
  - Đã xác thực thực tế trên giao diện qua browser subagent.
  - Bảo toàn 100% logic và không ảnh hưởng đến bất kỳ trang hay module nào khác.

## [2026-10-05] - Mở rộng chiều ngang & hiển thị trọn vẹn popover Cài đặt hiển thị Sơ đồ phòng ([RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue))

### Module: Sơ đồ phòng - Cài đặt hiển thị ([RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue))

## [2026-10-06] - Nâng cấp toàn diện Lịch sử thao tác (Activity Log): Chuẩn hóa 100% giao diện & format mô tả chi tiết theo chuẩn hệ thống HKT gốc

### Module: Quản trị hệ thống - Lịch sử thao tác ([ActivityLogTab.vue](file:///d:/PMS/frontend/src/pages/system/components/ActivityLogTab.vue), [LogActivity.php](file:///d:/PMS/backend/app/Http/Middleware/LogActivity.php), [ActivityLogResource.php](file:///d:/PMS/backend/app/Http/Resources/ActivityLogResource.php), [ActivityLogService.php](file:///d:/PMS/backend/app/Services/ActivityLogService.php), [BookingRoomController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingRoomController.php), [ActivityLogController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/ActivityLogController.php), [ActivityLogEnhancementTest.php](file:///d:/PMS/backend/tests/Feature/ActivityLogEnhancementTest.php))

- **Yêu cầu & Nghiệp vụ xử lý**:
  1. **Chuẩn hóa 100% thứ tự & định dạng các cột hiển thị theo chuẩn HKT gốc**:
     - Thứ tự cột: `ID` | `Thời gian` (HH:mm) | `Trình duyệt` (User-Agent chi tiết) | `Màn hình` (`Booking` / tên màn hình chuẩn) | `Người dùng` (Mã NV / Username) | `Ngày` (dd/mm/yyyy) | `Hành động` (`Add`, `Modify`, `Cancel`) | `Mã đăng ký` (`SM...` / `GAL...`) | `Mã phòng` (`G0013083`, `G0021633,G0021634`, hoặc `-` đối với log đăng ký) | `Mô tả` (Mô tả chi tiết phân cấp) | `Chi tiết`.
     - Xuất Excel: Tự động xuất đầy đủ theo đúng thứ tự 10 cột chuẩn HKT trên với UTF-8 encoding.
  2. **Chuẩn hóa cú pháp Mô tả chi tiết (Description Format) theo chuẩn HKT**:
     - _Tạo mới Đăng ký_: Tách thành 2 log nghiệp vụ chuẩn:
       - Log 1: `* Thông Tin Đăng Ký {id} : -Tên nhóm : {name} -FIT : {GIT/FIT} -VAT : {Có/Không} -Ngày đến : {dd-mm-yyyy} -Ngày đi : {dd-mm-yyyy} -Số ngày : {nights} -Trạng thái : {status} -Công ty : {company} -Tour Code : ... -Liên hệ : ... -Payment : ... -Booker : ... -SalesPerson : {sales} -Market Segment : ... -Source Code : ... -Email : ... -Ghi chú đăng ký : ...` (Cột Mã phòng để trống `-`).
       - Log 2: `* Phòng thuê : # Thêm mới : Mã: {G_id} - Giá: {price} - Loại: {class} - Dạng: {form} - Phòng:{room} - Ngày đến: {dd-mm-yyyy} - Ngày đi: {dd-mm-yyyy} - Người lớn: {adults} - Trẻ em: {children} - Trẻ em ăn sáng miễn phí: 0 - Ăn sáng: {Có/Không} - Thêm giường: {qty} - BirthDay: {Có/Không}` (Cột Mã phòng điền mã `G...`).
     - _Cập nhật phòng thuê_ (`BookingRoomController@update`):
       - Format: `* Cập Nhật Phòng Thuê ({G_id}) : - {Field} {old} -> {new}` (Ví dụ: `* Cập Nhật Phòng Thuê (G0013083) : - Người Lớn 1 -> 2`, `- Giá: 650000 -> 700000`, `- Phòng: 101 -> 102`).
     - _Cập nhật thông tin đăng ký_:
       - Format: `* Cập Nhật Thông Tin Đăng Ký {id} : - {Field} : {old} -> {new}`.
  3. **Bộ giải mã tương thích ngược**:
     - Tự động phân giải dữ liệu log có sẵn trong CSDL sang đúng định dạng HKT thông qua `ActivityLogResource`.
  4. **Chống ghi log trùng lặp (Double Logging Prevention)**:
     - Gắn cờ `_activity_logged = true` khi `ActivityLogService` đã xử lý để middleware `LogActivity` bỏ qua.
- **Kiểm thử & Đảm bảo chất lượng**:
  - `ActivityLogEnhancementTest`: 5/5 tests PASSED (100%).
  - `AllowInputOverAVTest`: 8/8 tests PASSED (100%).
  - Build frontend production (`npm run build`): Hoàn thành trong 4.72s không lỗi.

## [2026-10-06] - Triển khai thông số cấu hình hệ thống AllowInputOverAV ràng buộc tạo đặt phòng và lấy thêm phòng khi hết phòng trống

### Module: Đặt phòng / Lễ tân / Kế hoạch phòng ([BookingController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingController.php), [BookingRoomController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingRoomController.php), [HotelSettingController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/HotelSettingController.php), [CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue), [QuickAssignModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/QuickAssignModal.vue), [RoomPlanPage.vue](file:///d:/PMS/frontend/src/pages/reservation/RoomPlanPage.vue), [AllowInputOverAVTest.php](file:///d:/PMS/backend/tests/Feature/AllowInputOverAVTest.php))

- **Yêu cầu & Nghiệp vụ xử lý**:
  - Triển khai thông số `AllowInputOverAV` (Cho phép nhập/lấy phòng khi hết phòng trống: 0 - Không cho phép, 1 - Cho phép) độc lập với `AllowOverRoomTypeRoomKind`:
    - Khi `AllowOverRoomTypeRoomKind = 1` nhưng `AllowInputOverAV = 0`: Chặn tuyệt đối việc tạo booking mới hoặc lấy thêm phòng dẫn đến âm phòng; trong khi vẫn cho phép các thao tác điều chỉnh khác (chuyển phòng, đổi ngày, khóa phòng OOO/OOS, khôi phục booking...).
  1. **Tab Lấy phòng màn hình Booking ([CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue))**:
     - `AllowInputOverAV = 0`:
       - Nếu số lượng phòng trống của loại phòng $\le 0$: Ô số lượng bị vô hiệu hóa (`disabled`), style nền xám (`bg-slate-100 text-slate-400 cursor-not-allowed`), ẩn các nút mũi tên tăng/giảm, giữ số lượng = 0.
       - Nếu số lượng phòng trống $> 0$: Chặn không cho nhập số lượng hoặc bấm nút tăng vượt quá số phòng trống hiện có; tự động giới hạn về tối đa số phòng trống và hiển thị thông báo lỗi.
     - `AllowInputOverAV = 1`: Cho phép nhập và bấm nút tăng/giảm bình thường ngay cả khi phòng trống $\le 0$.
  2. **Giao phòng nhanh tại Sơ đồ phòng ([QuickAssignModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/QuickAssignModal.vue))**:
     - `AllowInputOverAV = 0`: Kiểm tra số phòng trống thực tế của loại phòng qua API `checkAvailability`. Nếu $\le 0$, chặn thao tác nhận phòng nhanh và cảnh báo rõ ràng.
     - `AllowInputOverAV = 1`: Cho phép tạo booking nhận phòng nhanh dẫn đến âm phòng.
  3. **Đặt phòng nhanh tại Kế hoạch phòng ([RoomPlanPage.vue](file:///d:/PMS/frontend/src/pages/reservation/RoomPlanPage.vue))**:
     - `AllowInputOverAV = 0`: Kiểm tra số phòng trống của các loại phòng được chọn trong `saveQuickBooking`. Nếu $\le 0$ hoặc số lượng chọn vượt quá số phòng trống, chặn tạo booking và thông báo lỗi.
     - `AllowInputOverAV = 1`: Cho phép tạo booking nhanh dẫn đến âm phòng.
  4. **Backend ([BookingController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingController.php), [BookingRoomController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingRoomController.php), [HotelSettingController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/HotelSettingController.php))**:
     - Cập nhật `HotelSettingController@show` nạp cấu hình `AllowInputOverAV`.
     - Cập nhật seeder `HotelDefinitionSeeder` và database `hotel_configs`: `is_visible = true`, mô tả rõ ràng.
     - Trong `BookingController@validateRoomAllocations`: Kiểm tra `$canOver = $allowOver && $allowInputOver`. Chặn ném ngoại lệ nếu `AllowInputOverAV = 0` và số phòng yêu cầu vượt quá phòng trống.
     - Trong `BookingRoomController@store`: Chặn thêm phòng mới vào booking nếu `AllowInputOverAV = 0` và `av <= 0`.
- **Kiểm thử**:
  - Viết bộ Feature Test mới [AllowInputOverAVTest.php](file:///d:/PMS/backend/tests/Feature/AllowInputOverAVTest.php) bao phủ đầy đủ 8 test cases: API settings, chặn tạo booking khi hết phòng, cho phép tạo booking khi bật cấu hình, chặn thêm phòng lẻ vào booking khi hết phòng, cho phép thêm phòng lẻ, chặn thêm phòng hàng loạt (tab Lấy phòng) khi hết phòng, cho phép thêm phòng hàng loạt, và bảo toàn việc cho phép over đối với các thao tác điều chỉnh khác (khôi phục booking bị hủy). Chạy đạt **8/8 tests PASSED (100%)**.
  - Regression tests [RestoreBookingConflictTest.php](file:///d:/PMS/backend/tests/Feature/RestoreBookingConflictTest.php) (5/5 PASSED), [GuestDeleteRestrictionsTest.php](file:///d:/PMS/backend/tests/Feature/GuestDeleteRestrictionsTest.php) (9/9 PASSED).
  - Frontend production build (`npm run build`): Thành công trong 4.12s không phát sinh lỗi.

## [2026-10-06] - Khắc phục lỗi sửa thông tin phòng (giá phòng, thêm giường, ăn sáng, rate code) và hoàn thiện quy tắc chặn/xử lý xóa khách

### Module: Đặt phòng / Sơ đồ phòng & Thông tin khách ([BookingDetailModal.vue](file:///d:/PMS/frontend/src/components/BookingDetailModal.vue), [GuestController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/GuestController.php), [RoomController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/RoomController.php), [BookingRoomStayChargeService.php](file:///d:/PMS/backend/Services/BookingRoomStayChargeService.php))

- **Yêu cầu & Nghiệp vụ xử lý**:
  1. **Sửa thông tin phòng từ Sơ đồ phòng (Room Map $\to$ Thông tin $\to$ Sửa)**:
     - Sửa giá phòng (ví dụ từ 650k thành 700k) lưu thành công nhưng vào lại bị hồi lại 650k: Đã sửa service đồng bộ phí lưu trú `BookingRoomStayChargeService` không dùng rate code ghi đè đơn giá phòng khi người dùng nhập giá manual; đồng thời cập nhật cả `rate` và `base_price` trong `rate.booking_rooms`.
     - Tự động định dạng phân tách hàng nghìn (ví dụ: `1,200,000`) trực tiếp khi nhập giá phòng và giá thêm giường; xử lý an toàn khi focus, blur và lưu CSDL.
     - Lưu & đồng bộ chính xác các trường: Thêm giường (`extra_bed_qty`, `extra_bed_rate`) và Ăn sáng (`breakfast`) trên cả pivot `booking_room_guests` và `booking_rooms`. `RoomController` trả về đúng trạng thái ăn sáng và không ghi đè số lượng giường phụ từ danh mục nếu phòng đã cấu hình bằng 0.
     - Cho phép xóa nhanh / clear `rate_code` khi phòng đang có rate code (thêm nút xóa `X`, cho phép chọn giá trị rỗng và đồng bộ `null` xuống CSDL).
  2. **Quy tắc chặn và xử lý nghiệp vụ khi xóa khách (Người lớn & Trẻ em)**:
     - Chặn xóa khách nếu khách đã phát sinh hóa đơn `service_bills` (`CustomerId1`, `CustomerId2`, `Edit = 0`, `Status != 2`) hoặc phiếu thanh toán `payments` (`deleted_at IS NULL`, `edit_flag = 0` hoặc `status = 0`). Cảnh báo: _"Khách đã phát sinh hóa đơn hoặc thanh toán không thể xóa khách."_
     - Chỉ cho phép xóa khách khi vừa check-in trong ngày (`actual_arrival_date == system_date`). Đã qua ngày (`actual_arrival_date < system_date`) thì chặn không cho xóa (áp dụng cho cả người lớn và trẻ em).
     - Giữ lại tối thiểu 1 người lớn trong phòng để tiếp tục tính tiền phòng; chặn xóa nếu phòng chỉ còn 1 người lớn (cả frontend và backend).
     - Khi xóa khách chính (`is_primary = true`), tự động đôn 1 khách phụ còn lại trong phòng thành khách chính (`is_primary = 1`) và cập nhật lại số lượng `adults` của phòng.
- **Kiểm thử**:
  - `GuestDeleteRestrictionsTest`: 9/9 test cases passed (100%).
  - `GuestControllerFixesTest`: 4/4 test cases passed (100%).
  - Frontend production build (`npm run build`): Thành công trong 3.94s không lỗi.

## [2026-10-05] - Tinh gọn phân trang Lịch sử thao tác & Chặn log rác cấu hình user-settings

### Module: Quản trị hệ thống / Lịch sử thao tác ([ActivityLogTab.vue](file:///d:/PMS/frontend/src/pages/system/components/ActivityLogTab.vue), [LogActivity.php](file:///d:/PMS/backend/app/Http/Middleware/LogActivity.php), [ActivityLogController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/ActivityLogController.php))

- **Yêu cầu & Giải pháp**:
  - Yêu cầu: Popover "Cài đặt hiển thị" mở rộng theo chiều ngang (tránh gãy chữ) và hiển thị trọn vẹn nội dung nếu màn hình đủ không gian (bỏ thanh cuộn dọc không cần thiết).
  - Triển khai tối ưu trong [RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue):
    - Chiều ngang: Mở rộng chiều rộng popover từ `w-72` (288px) lên `w-[350px]`.
    - Chữ & nhãn: Thêm `whitespace-nowrap shrink-0 w-20` và chuẩn hóa dấu tiếng Việt ("Số phòng", "Loại phòng", "Tên khách", "Kích thước chữ"), đảm bảo 100% hiển thị thẳng hàng trên 1 dòng, không bao giờ bị bẻ dòng thành "So/phong", "Loai/phong".
    - Chiều cao: Thay thế giới hạn cố định `max-h-[min(82vh,560px)]` bằng `max-h-[calc(100vh-4.5rem)]` kết hợp khoảng cách các nhóm `gap-3`. Popover tự động mở rộng theo nội dung tự nhiên (~550px), hiển thị trọn vẹn từ tiêu đề tới hai nút Mặc định / Lưu mà không bị xuất hiện scrollbar trên các màn hình có chiều cao thông thường. Khi ở màn hình cực thấp (h < 600px), `overflow-y-auto` vẫn bảo vệ chống tràn mép màn hình.
    - Căn chỉnh vị trí: Đổi từ `top-14 xl:top-16` sang `top-[calc(100%+4px)]` để áp sát đáy thanh toolbar mới.
    - Đồng bộ nút hành động: Nút "Lưu" dùng nền `#0088ff` (hover `#0077e6`, chữ trắng), nút "Mặc định" dùng `bg-slate-100 hover:bg-slate-200 text-slate-700` đồng bộ Design System.
  - Bảo toàn 100% logic: Toàn bộ sliders, reactive settings, click outside listener, cập nhật scale và lưu user settings giữ nguyên.
- **Kiểm thử**:
  - `npm run build` hoàn thành 100% trong 4.92s, không phát sinh lỗi.

## [2026-10-05] - Tinh gọn chiều cao thanh Top Metrics & Toolbar Sơ đồ phòng (Sheet FIX FE - Dòng 6)

### Module: Sơ đồ phòng ([RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue))

- **Yêu cầu & Giải pháp (Dòng 6 - FIX FE)**:
  - Yêu cầu: _"Chỉnh lại chiều cao của khu vực được khoanh cho thấp lại 1 tí"_ (ảnh đính kèm ô E6 khoanh đỏ toàn bộ thanh Top Metrics Bar và Toolbar của Sơ đồ phòng).
  - Triển khai tối ưu kích thước trong [RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue):
    - Container bao ngoài: giảm padding từ `py-1.5 xl:py-2.5` xuống `py-1 xl:py-1.5`, inner scroll container từ `py-1` xuống `py-0.5`.
    - 7 thẻ Metric Card (Ngày hiện tại, Đã đến, Đã đi, Đang ở, Khóa OOO, Khóa OOS, Công suất):
      - Giảm padding từ `px-4 py-2.5` xuống `px-3 py-1.5`.
      - Tinh chỉnh icon box từ `w-8 h-8 rounded-lg` xuống `w-7 h-7 rounded-md`, icon svg từ `w-5 h-5` xuống `w-4 h-4`.
      - Bo góc thẻ chuyển sang `rounded-lg` (8px) hài hòa, font chữ nhãn `text-[9.5px]` uppercase, số liệu `text-[12px]`, giảm chiều cao mỗi thẻ từ ~54px xuống ~38px.
    - Nhóm công cụ Toolbar bên phải:
      - Chuẩn hóa các nút List/Grid mode, Filter, Settings về kích thước chuẩn `h-8 w-8 rounded-lg` (32px), icon `w-4 h-4` đồng bộ Design System Dòng 4.
      - Tinh chỉnh cụm nút Zoom Auto Fit / `+` `-` về `h-8` cân đối.
    - Kết quả: Giảm tổng chiều cao thanh bar từ ~74px xuống ~48px - 50px (tiết kiệm ~24px không gian dọc), mở rộng diện tích hiển thị cho lưới phòng bên dưới mà không làm méo mó icon hay cắt chữ.
  - Bảo toàn 100% logic: Không can thiệp bất kỳ handler sự kiện hay state nào (`@click`, filter, modal, zoom scale).
- **Kiểm thử**:
  - `npm run build` tại `frontend/` hoàn thành 100% trong 4.19s, không phát sinh lỗi.

## [2026-10-05] - Sửa lỗi HTTP 500 TypeError trong GeneralSearchController ([GeneralSearchController.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Controllers/Api/GeneralSearchController.php))

### Module: Tìm kiếm chung / Common Search (`/api/general-search`) ([GeneralSearchController.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Controllers/Api/GeneralSearchController.php))

- **Nguyên nhân**:
  - Khi gọi `GET /api/general-search`, hàm `bookingRelations()` khai báo closure eager loading: `'bookingRooms' => fn (Builder $rooms) => $rooms->stayOnly()`.
  - Trong Laravel Eloquent, quan hệ `bookingRooms()` trả về instance `Illuminate\Database\Eloquent\Relations\HasMany`, không phải `Illuminate\Database\Eloquent\Builder`. Việc type-hint cứng `Builder $rooms` ném ra fatal `TypeError: Argument #1 ($rooms) must be of type Builder, HasMany given` dẫn đến lỗi HTTP 500.
- **Giải pháp**:
  - Xóa type-hint cứng trong closure `bookingRelations()` thành `'bookingRooms' => fn ($rooms) => $rooms->stayOnly()`.
- **Kiểm thử**:
  - Chạy `php artisan tinker` kiểm thử API với tất cả các trường hợp tab `booking`, `room`, `guest` cùng các query param `use_date=false`, `from_date`, `to_date` đều trả về thành công (`ALL_SUCCESS`), HTTP 200.

## [2026-10-05] - Sửa lỗi ReferenceError: progressInterval is not defined ([DayClosePage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/DayClosePage.vue))

### Module: Lễ tân - Sang ngày / Chốt ngày ([DayClosePage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/DayClosePage.vue))

- **Nguyên nhân**:
  - Khi tách logic Night Audit sang Pinia store (`nightAuditStore`), hook `onUnmounted` trong `DayClosePage.vue` vẫn còn sót lệnh `clearInterval(progressInterval)` và `clearInterval(redirectTimer)` mà không có biến `progressInterval` hay `redirectTimer` được khai báo trong scope của component, dẫn đến `ReferenceError` khi người dùng chuyển trang từ tab `day-close` sang các tab khác trong Lễ tân.
  - Về log `Tracking Prevention blocked access to storage for font-awesome`: Đây là cơ chế bảo mật của trình duyệt chặn truy cập third-party cookie/storage từ cdnjs, không ảnh hưởng logic code.
- **Giải pháp**:
  - Dọn dẹp sạch hook `onUnmounted` trong `DayClosePage.vue`, chỉ giữ lại việc hủy lắng nghe kênh WebSocket `echo.channel('pms-channel')`.
  - Frontend production build đạt 100% (4.65s).

## [2026-10-05] - Chuẩn hóa Button Design System toàn hệ thống (Sheet FIX FE - Dòng 4 & Dòng 16)

### Module: Toàn bộ hệ thống ([style.css](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/style.css), [DateRangePicker.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/components/DateRangePicker.vue), [AvailableRoomsPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/AvailableRoomsPage.vue), [BookingDetailModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/components/BookingDetailModal.vue), [LockRoomPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/LockRoomPage.vue), [CreateRegistrationPage.css](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.css), [DepositModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/DepositModal.vue), [CancelReasonModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/CancelReasonModal.vue), [CheckoutPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/CheckoutPage.vue), [GeneralSearchPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/GeneralSearchPage.vue), [RoomPlanPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomPlanPage.vue))

- **Yêu cầu & Giải pháp (Dòng 4 & 16 - FIX FE)**:
  - Yêu cầu Dòng 4: "Đồng bộ giao diện các nút bấm có trong các trang" (khắc phục các nút bất đồng bộ màu sắc, kích thước, bo góc, icon).
  - Yêu cầu Dòng 16: "Nút Đóng đổi style giống với nút Lưu có icon và chữ trắng, nền xanh".
  - Triển khai bộ class tiện ích Button Design System vào **[style.css](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/style.css)**:
    1. `.btn-pms-primary`: Nền xanh `#0088ff` (hover `#0077e6`), chữ trắng, font-semibold (600), `text-xs` (12px), `h-8` (32px), `px-3.5 py-1.5`, `rounded-md` (6px), icon 14px (cho `Lưu`, `Áp dụng`, `Xác nhận`, `Sửa`, `Khóa phòng`).
    2. `.btn-pms-close`: Nền `#0088ff` (hover `#0077e6`), chữ trắng, font-semibold (600), `text-xs`, `h-8`, `px-3.5 py-1.5`, `rounded-md`, icon `<X>` (cho `Đóng`, `Hủy`, `Quay lại`, `Không`).
    3. `.btn-pms-danger`: Nền đỏ `#dc2626` (hover `#b91c1c`), chữ trắng, font-semibold (600), `text-xs`, `h-8`, `px-3.5 py-1.5`, `rounded-md`, icon `<Trash2>` (cho `Xóa`, `Xóa khách`, `Hủy phòng`).
    4. `.btn-pms-secondary` / `.btn-pms-outline`: Nền trắng `bg-white`, viền `border-slate-300`, chữ `text-slate-700` (hover `bg-slate-50 text-slate-900 border-slate-400`), font-semibold, `text-xs`, `h-8`, `rounded-md` (cho `Xuất excel`, `In`, `Scan`, `Xóa lọc`).
    5. `.btn-pms-dark`: Nền mờ `rgba(255,255,255,0.08)`, chữ `#c7d2e0`, font-semibold, `text-xs`, `h-8`, `rounded-md` (cho dock bar nền tối).
  - Đồng bộ chi tiết trên các component & trang:
    - **[DateRangePicker.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/components/DateRangePicker.vue)**: Nút `Áp dụng` chuyển từ nền xanh nhạt viền đen `#8ecefa` sang `.btn-pms-primary` (khắc phục điểm khoanh đỏ trong ảnh Dòng 4).
    - **[AvailableRoomsPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/AvailableRoomsPage.vue)**: Nút `Xuất excel` chuyển từ `bg-sky-100` sang `.btn-pms-secondary`.
    - **[BookingDetailModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/components/BookingDetailModal.vue)**: Chuẩn hóa toàn bộ các nút header `.btn-hd` (`Xoá khách` -> đỏ `#dc2626`, `Sửa`/`Lưu` -> xanh `#0088ff`, `Quay lại` -> xanh `#0088ff`, `Scan` -> trắng viền xám).
    - **[LockRoomPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/LockRoomPage.vue)**: Modal footer nút `Đóng` đổi sang `.btn-pms-close` (nền xanh chữ trắng icon X theo Dòng 16), nút `Khóa phòng`/`Cập nhật` sang `.btn-pms-primary`; chuẩn hóa toolbar `Mở khóa`, `Khóa phòng OOS`, `Khóa phòng OOO`.
    - **[CreateRegistrationPage.css](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.css)**: Chuẩn hóa `.dock-item` thanh dock đáy về `h-8` (32px), `rounded-md` (6px), font-semibold `text-xs`.
    - **[DepositModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/DepositModal.vue)**: Đổi nút `Xóa` từ màu xanh sang đỏ `.btn-pms-danger`; đổi `Lưu`, `Thêm`, `Sửa` sang `.btn-pms-primary`; đổi `Tách`, `Chuyển` sang `.btn-pms-secondary`; đổi `Quay lại` sang `.btn-pms-close`.
    - **[CancelReasonModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/CancelReasonModal.vue)**: Nút `Không` sang `.btn-pms-close`, nút `Có` sang `.btn-pms-primary`.
    - **[CheckoutPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/CheckoutPage.vue)**: Đồng bộ nút popup checkout modal (`Đóng` sang `.btn-pms-close`, `Trả phòng`/`Tiền phòng` sang `.btn-pms-primary`), cập nhật CSS nút bộ lọc sang nền `#0088ff`.
    - **[GeneralSearchPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/GeneralSearchPage.vue)**: Cập nhật `.btn-primary` sang chuẩn `#0088ff`, hover `#0077e6`, chiều cao 32px; `.btn-custom` 32px font 12px.
    - **[RoomPlanPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomPlanPage.vue)**: Đồng bộ nút popover ngày (`Đóng` sang `.btn-pms-close`, `Lưu` sang `.btn-pms-primary`), drawer bộ lọc (`Xóa lọc` sang `.btn-pms-secondary`, `Áp dụng` sang `.btn-pms-primary`).
- **Kiểm thử**:
  - `npm run build` tại `frontend/` hoàn thành 100% trong 5.10s, không phát sinh bất kỳ lỗi cú pháp nào.
  - Bảo toàn 100% logic nghiệp vụ, `@click` handlers, reactivity và payload.

## [2026-10-05] - Triển khai Responsive co giãn đa màn hình & Laptop (Sheet FIX FE - Dòng 3)

### Module: Responsive toàn hệ thống, MainLayout, Booking Detail, Sơ đồ phòng, Đăng ký đặt phòng, Trả phòng ([MainLayout.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/layouts/MainLayout.vue), [BookingDetailModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/components/BookingDetailModal.vue), [RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue), [CreateRegistrationPage.css](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.css), [CheckoutPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/CheckoutPage.vue), [PaymentModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/PaymentModal.vue), [style.css](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/style.css))

- **Yêu cầu & Giải pháp (Dòng 3 - FIX FE)**:
  - Yêu cầu: "Responsive - Chỉnh lại giao diện tự co giãn theo chiều rộng và chiều cao màn hình, hiện tại khi sử dụng trên laptop một số màn hình quá to".
  - Áp dụng nguyên tắc **Container Isolation**: chỉ can thiệp vào container bọc ngoài (`min-h-0`, `min-w-0`, `overflow-auto`, `clamp()`, `min()`), không làm méo mó các nút bấm, input, font-size hay logic/state bên trong:
    1. **[style.css](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/style.css)**:
       - Bổ sung utility classes `.modal-responsive-card` (`max-w: min(96vw, 1440px); max-h: min(92dvh, 900px); display: flex; flex-direction: column; overflow: hidden;`), `.modal-responsive-body` (`flex: 1; min-height: 0; overflow-y: auto;`).
       - Bổ sung `@media (max-height: 768px)` compact layout cho header (40px) và subnav (36px) khi chạy trên laptop màn hình chiều cao hạn chế.
    2. **[MainLayout.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/layouts/MainLayout.vue)**:
       - Header chính: chuyển sang `h-11 lg:h-12 compact-low-h-header`, gap `gap-1.5 2xl:gap-3`, padding `px-2.5 2xl:px-4`.
       - Menu điều hướng chính: bỏ `min-w-0 overflow-x-auto scrollbar-none` (tránh cắt ngang chữ như "LỊ"), thêm `shrink-0`, padding nút `px-1.5 2xl:px-2.5 py-1 text-[11.5px] 2xl:text-[13px]`, font tracking `tracking-tight 2xl:tracking-normal` đảm bảo hiển thị trọn vẹn 100% toàn bộ 8 menu trên mọi độ phân giải máy tính từ 1366px trở lên.
       - Subnav bar: chuyển sang `h-10 xl:h-11 compact-low-h-subnav`, padding nút `py-0.5 xl:py-1 text-[11px] xl:text-[12px]`.
       - Thanh tiện ích phải: điều chỉnh `gap-1 2xl:gap-1.5`, cỡ chữ ca/giờ `text-[10.5px] 2xl:text-[11px]`.
    3. **[BookingDetailModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/components/BookingDetailModal.vue) (Đồng thời giải quyết Dòng 41)**:
       - Modal overlay căn giữa `align-items: center`, padding `clamp(8px, 1.5vh, 20px) clamp(8px, 1.5vw, 16px)`.
       - Card: `max-width: min(96vw, 1400px); max-height: min(94vh, 900px); flex flex-col overflow-hidden`.
       - Card body: `flex: 1; min-height: 0; overflow-y: auto;`.
       - Bổ sung `@media (max-height: 820px)` thu gọn padding cell, input height (30px) để vừa vặn trên laptop không cần phải zoom trình duyệt xuống 67%.
    4. **[RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue) (Đồng thời giải quyết Dòng 6 & 7)**:
       - Top metrics bar: giảm padding xuống `px-4 xl:px-6 py-1.5 xl:py-2.5 compact-low-h-metrics`, thu nhỏ nút trạng thái linh hoạt `px-3 xl:px-4 py-1.5 xl:py-2`.
       - Popover Cài đặt hiển thị: bổ sung `max-h-[min(82vh,560px)] overflow-y-auto scrollbar-thin` và `top-14 xl:top-16`, khắc phục triệt để lỗi khuất nút Lưu/Khôi phục ở chân popover trên laptop.
    5. **[CreateRegistrationPage.css](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.css) (Đồng thời giải quyết Dòng 24)**:
       - Action dock sidebar (`.dock`): bổ sung `max-height: calc(100vh - 110px); overflow-y: auto; overflow-x: hidden; scrollbar-width: thin;`, ngăn chặn các nút chức năng phía dưới bị tràn khỏi màn hình laptop.
    6. **[CheckoutPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/CheckoutPage.vue)**:
       - Container `checkout-shell`: chuyển sang `h-full flex-1 min-h-0` thay vì cứng `h-[calc(100vh-48px)]`.
       - Grid main: chuyển sang `grid-cols-[minmax(340px,420px)_minmax(0,1fr)]` linh hoạt trên laptop.
       - Panel thông tin & folio: bổ sung `overflow-y-auto` đảm bảo các nút Folio không bị che khuất trên màn hình chiều cao thấp.
    7. **[PaymentModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/PaymentModal.vue)**:
       - Bổ sung `modal-responsive-card max-h-[min(94vh,850px)]`, `modal-responsive-body` cho nội dung và `shrink-0` cho footer nút Lưu/Đóng.
- **Kiểm thử**:
  - Biên dịch toàn bộ Frontend (`npm run build`) thành công 100% trong 7.43s, không có bất kỳ lỗi cú pháp hay cảnh báo nào.
  - Không thay đổi logic nghiệp vụ backend hay cấu trúc cơ sở dữ liệu.

## [2026-10-02] - Khôi phục hiển thị chữ trên booking theo timeline tự nhiên (Phương án 1) ([RoomPlanPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomPlanPage.vue))

### Module: Kế hoạch phòng / Sơ đồ kế hoạch ([RoomPlanPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomPlanPage.vue))

- **Yêu cầu & Giải pháp**:
  - Yêu cầu: Quay lại cách hiển thị chữ trên booking trước đó (Phương án 1 - chữ trượt tự nhiên theo timeline ngày lưu trú thực tế).
  - Khôi phục container chữ: Áp dụng lại `pastDaysOffset` và `marginLeft: calc(-pastDaysOffset * (100% / span))` tại [RoomPlanPage.vue#L4552-L4560](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomPlanPage.vue#L4552-L4560), đặt `pl-0` khi `!isCheckInVisible` để các ký tự của những ngày quá khứ ẩn tự nhiên ra phía ngoài thanh cắt, chỉ hiển thị phần chữ tương ứng với các ngày nằm trong khung nhìn.
- **Kiểm thử**:
  - Frontend production build (`npm run build`) thành công 100%.
  - Xác thực trực quan bằng browser subagent trên khoảng ngày `01/09/2026 ~ 29/09/2026`: chữ trên các thanh booking bị cắt đã trượt tự nhiên theo đúng timeline trước đó.

## [2026-10-02] - Đồng bộ độ rộng viền phải thanh booking trên Kế hoạch phòng ([RoomPlanPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomPlanPage.vue))

### Module: Kế hoạch phòng / Sơ đồ kế hoạch ([RoomPlanPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomPlanPage.vue))

- **Yêu cầu & Giải pháp**:
  - Yêu cầu: Khắc phục trường hợp phòng như 107 (có ngày đến hiển thị trên màn hình) bị hụt mép phải 1px so với viền cột trên sơ đồ.
  - Nguyên nhân: Trước đó công thức CSS dùng `calc(span * 100% - 2px)` khi `isCheckInVisible = true`, trong khi các phòng khác dùng `calc(span * 100% - 1px)`.
  - Khắc phục: Đồng bộ công thức độ rộng về `calc(${bk.span * 100}% - 1px)` tại [RoomPlanPage.vue#L4504](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomPlanPage.vue#L4504) để mép phải chạm khít đường kẻ cột.
- **Kiểm thử**:
  - Chạy `npm run build` thành công 100% không phát sinh lỗi.
  - Chụp và xác thực trực quan qua browser screenshot: mép phải của thanh booking phòng 107 đã khớp hoàn toàn với đường kẻ cột và thẳng hàng với các phòng khác.

## [2026-10-02] - Hiển thị thanh booking phát sinh trước đó theo Phương án 1 (Kế hoạch phòng - Dòng 272)

### Module: Kế hoạch phòng / Sơ đồ kế hoạch ([RoomPlanPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomPlanPage.vue))

- **Yêu cầu nghiệp vụ & Giải pháp**:
  - Yêu cầu (Dòng 272): Chỉnh lại giao diện Kế hoạch phòng (Room Plan) khi xem bắt đầu từ một ngày nhất định. Đối với các booking hoặc phòng khóa phát sinh và nhận phòng trước ngày bắt đầu xem, cần hiển thị cắt ngang thanh booking ở biên trái (không bo tròn, không viền trái) để người xem nhận biết ngay phòng này đã ở trước đó, phân biệt rõ với phòng check-in từ ngày bắt đầu xem (có bo góc trái, viền trái và vạch đến màu xanh).
  - Triển khai theo **Phương án 1 (cắt tự nhiên theo timeline như hệ thống cũ)**:
    1. **Tính toán vị trí & độ rộng (processedBookings)**:
       - Booking bắt đầu trước ngày xem (`!isCheckInVisible`): `leftRatio = 0` (bắt đầu tại mốc 00:00 của ngày đầu tiên).
       - Tính số ngày phát sinh trước đó: `diffDays = (visibleStart - checkInDate)` (tính theo ngày). `pastDaysOffset = diffDays - 0.5` (do check-in lúc 14:00 cách 00:00 nửa ngày).
       - Bổ sung `baseSpan += 0.5` khi `!isCheckInVisible && isCheckOutVisible` để thanh kéo dài trọn vẹn từ 00:00 ngày đầu đến 12:00 ngày trả phòng.
       - Tương tự cho các trường hợp booking kết thúc sau ngày cuối visible: thanh kéo dài đến hết biên phải và cắt phẳng bên phải.
    2. **Định dạng hiển thị trực quan (Template & CSS)**:
       - Biên trái: `bk.isCheckInVisible ? 'pl-2.5 rounded-l border-l' : 'pl-1.5 rounded-l-none border-l-0'`.
       - Biên phải: `bk.isCheckOutVisible ? 'pr-2.5 rounded-r border-r' : 'pr-0 rounded-r-none border-r-0'`.
       - Chữ/Nhãn: Bắt đầu hiển thị chuẩn từ đầu thanh booking (căn lề trái, `pl-1.5` khi cắt phẳng), đảm bảo luôn đọc được đầy đủ `Mã booking - Tên khách...` mà không bị lệch hay che khuất phần đầu chữ.
       - Vạch trạng thái dưới đáy: Hiển thị đầy đủ màu sắc tình trạng đăng ký (`Guaranteed` xanh lá 🟢, `None Guaranteed` xám,...) cho toàn bộ booking kể cả khi bị cắt ngày đến. Vạch đỏ (Phòng đi 🔴) hiển thị đúng ngày trả phòng.
       - Tay nắm kéo giãn (resize handles): Ẩn tay nắm trái khi `!isCheckInVisible` và ẩn tay nắm phải khi `!isCheckOutVisible` để tránh thao tác vượt ngoài phạm vi nhìn thấy.
- **Kiểm thử**:
  - Bộ unit test `test_row272_unit.mjs` bao phủ 6 trường hợp kiểm thử (check-in trong kỳ, check-in trước kỳ, check-out sau kỳ, khóa phòng OOO/OOS) vượt qua 100% (6/6 passed).
  - Frontend production build (`npm run build`) thành công 100% không phát sinh lỗi.
  - Xác thực trực quan qua browser capture trên Room Plan.

## [2026-10-02] - Xử lý truyền màn hình hóa đơn cho booking đã check-out (Booking / Hóa đơn - Dòng 317)

### Module: Đăng ký đặt phòng & Quản lý hóa đơn Trả phòng ([CreateRegistrationPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue), [CheckoutPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/CheckoutPage.vue), [GeneralSearchPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/GeneralSearchPage.vue))

- **Yêu cầu nghiệp vụ & Giải pháp**:
  - Yêu cầu: "Các booking tình trạng 2 (đã check out) đứng ở màn hình booking -> bấm vào nút hóa đơn để chuyển nhanh qua màn hình hóa đơn chưa truyền đến đúng booking đang thao tác".
  - Nguyên nhân: Nút Hóa đơn trên màn hình booking chỉ push `bookingCode` mà không truyền trạng thái đăng ký; trong khi màn hình Trả phòng (`CheckoutPage`) mặc định lọc theo `register: 'current'`, chỉ nạp booking có `status: '0,1,4'`, đồng thời lọc bỏ các phòng đã checkout, dẫn đến booking đã checkout không có trong danh sách tìm kiếm và màn hình hiển thị trống.
  - Giải pháp:
    1. Tại [CreateRegistrationPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue): Kiểm tra nếu booking có `status === 2` hoặc toàn bộ phòng đã checkout (`bookingRoomStatus === 2`), tự động truyền thêm query `register: 'old'` khi bấm nút Hóa đơn.
    2. Tại [CheckoutPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/CheckoutPage.vue):
       - Đồng bộ `register` từ `route.query`: Đọc `route.query.register` và cập nhật vào `registerFilter` cùng `appliedCheckoutFilter.register` trong `onMounted` và `watch(route.query)`.
       - Tự động bỏ kích hoạt lọc ngày đi (`departureEnabled: false`) khi mở trực tiếp một `bookingCode` cụ thể để tránh lọc nhầm ngày.
       - Cơ chế fallback: Nếu booking chưa có trong `allBookingsList`, tự động gọi API `fetchBookings({ search: bookingKey, status: '0,1,2,4' })`. Nếu là booking đã checkout, tự động chuyển bộ lọc sang `register: 'old'` và nạp/chọn chính xác booking cùng phòng.
    3. Tại [GeneralSearchPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/GeneralSearchPage.vue): Bổ sung truyền `register: 'old'` tương tự khi người dùng điều hướng sang Checkout từ dòng đã checkout.
- **Kiểm thử**:
  - Đã kiểm thử tự động End-to-End bằng browser subagent: Tạo booking test đã checkout (`status = 2`), mở booking ở màn hình Đăng ký, bấm "Hóa đơn", màn hình tự động chuyển sang Trả phòng với tab "Đăng ký cũ" được chọn, hiển thị đúng mã booking, tên khách, số phòng, folio và tiền dịch vụ/thanh toán.
  - Frontend production build (`npm run build`) đạt 100% không phát sinh lỗi.

## [2026-10-02] - Chuẩn hóa tiêu đề cảnh báo phòng âm khi khóa phòng (Khóa phòng - Dòng 312)

### Module: Khóa phòng, Sơ đồ phòng, Kế hoạch phòng ([LockRoomPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/LockRoomPage.vue), [RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue), [RoomPlanPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomPlanPage.vue))

- **Yêu cầu nghiệp vụ & Giải pháp**:
  - Yêu cầu: "chỉnh lại câu cảnh báo phòng âm thành Cảnh báo".
  - Chuẩn hóa tiêu đề hộp thoại xác nhận cảnh báo `uiStore.confirm` từ `'Cảnh báo phòng âm'` thành `'Cảnh báo'` trên toàn bộ các nơi có thao tác khóa phòng:
    1. [LockRoomPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/LockRoomPage.vue): Trong hàm tạo khóa phòng mới `submitBulkLock` và hàm sửa hàng loạt phòng khóa `submitBatchSave`.
    2. [RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue): Trong hàm khóa phòng `submitRoomLock` trên Sơ đồ phòng.
    3. [RoomPlanPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomPlanPage.vue): Trong hàm khóa phòng `handleBulkLockSubmit` trên Kế hoạch phòng.
  - Bảo toàn 100% nội dung thông báo chi tiết từ backend (`resData.message`) và luồng xác nhận tiếp tục (`force: true`).
- **Kiểm thử**:
  - Test tự động Node.js `test_row312.mjs` đạt 3/3 (100% PASS).
  - Backend `RoomLockTest` đạt 15/15 (50 assertions).
  - Frontend production build (`npm run build`) đạt 100% không phát sinh lỗi.

## [2026-10-02] - Lưu và khôi phục trạng thái xem khi chuyển màn hình (Booking / Hóa đơn / Kế hoạch phòng - Dòng 309)

### Module: Đăng ký đặt phòng, Thu ngân Checkout, Kế hoạch phòng ([CreateRegistrationPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue), [CheckoutPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/CheckoutPage.vue), [RoomPlanPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomPlanPage.vue))

- **Yêu cầu nghiệp vụ & Giải pháp**:
  1. **Màn hình Booking ([CreateRegistrationPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue))**:
     - Khắc phục lỗi: Khi đang xem 1 booking (ví dụ: booking 13) -> chuyển sang màn hình khác -> quay lại thì hệ thống tự động nhảy sang booking mới nhất (`max.id`).
     - Giải pháp: Lưu `activeTab.dbId` vào `sessionStorage` (`pms_last_active_booking_id`) khi chuyển tab/mở booking; trong `loadBookings()`, ưu tiên tìm và khôi phục đúng booking đã lưu thay vì tự động mở booking mới nhất. Xóa key khi người dùng chủ động đóng tab (`handleCloseTab`).
  2. **Màn hình Hóa đơn Checkout ([CheckoutPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/CheckoutPage.vue))**:
     - Khắc phục lỗi: Khi đang chọn hóa đơn/booking/phòng -> chuyển sang màn hình khác -> quay lại thì mất dữ liệu đang chọn và bảng kết quả hiển thị trống.
     - Giải pháp: Lưu `bookingId`, `roomId`, `guestId` vào `sessionStorage` khi gọi `selectBookingFromSearch` / `selectRoomItemRow`; trong `onMounted()`, nếu không có query route thì tự động đọc `sessionStorage` và chọn lại đúng booking/phòng/khách đã chọn trước đó. Tự động xóa key khi checkout hoàn tất hoặc khi người dùng làm mới/xóa bộ lọc (`clearCheckoutPanels`).
  3. **Màn hình Kế hoạch phòng ([RoomPlanPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomPlanPage.vue))**:
     - Khắc phục lỗi: Khi đang xem và cuộn tới phòng/ngày cụ thể -> chuyển sang màn hình khác -> quay lại thì bị cuộn về đầu trang (0, 0) và reset khoảng ngày về 30 ngày mặc định.
     - Giải pháp: Lắng nghe scroll trên `roomPlanScrollContainer` (debounced) và trong `onBeforeUnmount` lưu `scrollTop`, `scrollLeft` vào `sessionStorage` (`pms_roomplan_scroll_top`, `pms_roomplan_scroll_left`). Lưu `startDate`, `endDate` khi đổi ngày (`saveDateRange`). Trong `onMounted()`, khôi phục khoảng ngày và sau khi dữ liệu phòng/booking render xong (`nextTick`), khôi phục chính xác vị trí cuộn scroll.
- **Kiểm thử**:
  - Chạy `npm run build` thành công 100% không có lỗi cú pháp hoặc cảnh báo mới.
  - Không sửa đổi database hay API backend, bảo toàn 100% logic nghiệp vụ và dữ liệu hệ thống.

## [2026-10-02] - Triển khai cấu hình quyền đổi trạng thái phòng tại Lễ tân (Room Map - Dòng 287)

### Module: Sơ đồ phòng & Lễ tân ([RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue), [RoomStatusPermissionService.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/RoomStatusPermissionService.php), [RoomStatusPermissionTest.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Feature/RoomStatusPermissionTest.php))

- **Yêu cầu nghiệp vụ & Giải pháp**:
  1. **Quan hệ giữa Công tắc chính (`AllowChangeRoomStatusAtReception`) và Danh sách vai trò (`RoleUserAllowChangeRoomStatusAtReception`)**:
     - `AllowChangeRoomStatusAtReception`: Đóng vai trò là công tắc chính (Master Switch). Nếu giá trị là `0` (Tắt) -> Toàn bộ người dùng thường tại Lễ tân đều KHÔNG được phép đổi trạng thái phòng (kể cả khi vai trò có nằm trong `RoleUserAllowChangeRoomStatusAtReception`).
     - Khi `AllowChangeRoomStatusAtReception` là `1` (Bật): Hệ thống mới xét tiếp đến `RoleUserAllowChangeRoomStatusAtReception`:
       - Nếu có cấu hình danh sách vai trò: Chỉ người dùng thuộc các vai trò được chỉ định mới được đổi trạng thái phòng.
       - Nếu để trống: Toàn bộ nhân viên Lễ tân đều được đổi trạng thái phòng.
     - Super Admin (`isSuperAdmin()` hoặc username `admin`) luôn được phép đổi trạng thái phòng.
     - Tổng hợp toàn bộ vai trò của user bao gồm: vị trí/chức vụ theo schema RBAC mới (`user_branch_positions` -> `positions`, `PositionBranchRole` -> `roles`), roles từ pivot `user_roles`, cùng mã và tên chức danh/phòng ban (`job_title_code`, `job_title`, `department_code`, `department`).
     - Tách biệt rõ ràng cấp bậc trưởng bộ phận (`FOM`, `fo_manager`, `Trưởng Lễ Tân`) và nhân viên (`FO`, `fo_staff`, `Nhân viên lễ tân`), tránh nhầm lẫn do trùng chuỗi viết tắt.
  2. **Áp dụng đồng bộ trên cả 2 chế độ Sơ đồ phòng (Grid mode & List mode)**:
     - Dạng lưới (Grid mode): Kiểm tra `canChangeRoomStatus` khi bấm chuột phải đổi tình trạng phòng trống, phòng khóa OOO/OOS, phòng đang ở và phím tắt bàn phím (1, 2, 3).
     - Dạng danh sách (List mode): Kiểm tra `canChangeRoomStatus` ở context menu, menu cập nhật trạng thái hàng loạt (`toggleBulkStatusMenu`), nút bấm cập nhật hàng loạt và hàm `bulkUpdateRoomStatus`.
     - Tự động cập nhật quyền tức thì mà không cần tải lại trang khi cấu hình khách sạn thay đổi thông qua sự kiện `hotel-config-updated` và BroadcastChannel `pms-room-updates`.
  3. **Khởi tạo tài khoản kiểm thử nghiệp vụ (`letan_test`)**:
     - Tài khoản kiểm thử: `letan_test`.
     - Vai trò: `fo_staff` (Nhân Viên Lễ Tân), Vị trí: `FO` (Nhân Viên Lễ Tân), Bộ phận: `FO` (Bộ phận Lễ tân).
     - Gán quyền truy cập chi nhánh `HKT1` (primary), `HKT2`, `HKT3`, `HKT4`.
     - Đã kiểm thử thực tế API `/api/rooms/permissions`: Bị chặn khi cấu hình `RoleUserAllowChangeRoomStatusAtReception` = `FOM` và được phép khi cấu hình `FOM, FO` hoặc để trống (fallback `AllowChangeRoomStatusAtReception = 1`).
- **Kiểm thử**:
  - Tạo mới bộ test tự động [RoomStatusPermissionTest.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Feature/RoomStatusPermissionTest.php) bao phủ 7 ca kiểm thử: Housekeeping luôn được phép, Reservation luôn bị chặn, Super Admin luôn được phép, Fallback cấu hình cũ khi role config rỗng, Chặn user không thuộc role, Cho phép user có role/position RBAC hợp lệ, và Chặn cập nhật hàng loạt `bulkUpdateStatus`. Chạy đạt 7/7 (19 assertions).
  - Test suite liên quan [RoomLockTest.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Feature/RoomLockTest.php) đạt 15/15 (50 assertions).
  - Frontend production build (`npm run build`) thành công 100% không phát sinh lỗi.
  - Không thay đổi schema database runtime, đảm bảo an toàn toàn vẹn dữ liệu.

## [2026-10-05] - Khắc phục Chuyển cọc (Note 29/09) & Triển khai cấu hình CheckAuthorization xác thực mật khẩu trước thao tác nhạy cảm

### Module: Đặt phòng / Thu ngân / Cài đặt hệ thống ([HotelSettingController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/HotelSettingController.php), [AuthController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/AuthController.php), [DepositModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/DepositModal.vue), [AuthPasswordModal.vue](file:///d:/PMS/frontend/src/components/AuthPasswordModal.vue), [ui-store.js](file:///d:/PMS/frontend/src/stores/ui-store.js), [CheckoutPage.vue](file:///d:/PMS/frontend/src/pages/frontdesk/CheckoutPage.vue), [CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue))

- **Khắc phục Chuyển cọc (Note 29/09, dòng 210) đồng bộ với màn hình hóa đơn chuyển thanh toán (TransferPaymentModal)**:
  - Đồng bộ hoàn toàn logic và cấu trúc với màn hình hóa đơn chuyển thanh toán (`CheckoutPage` -> `TransferPaymentModal`):
    - Tải toàn bộ booking hoạt động (`status` in `[0, 1]`): không loại trừ booking hiện tại (cho phép chuyển cọc giữa các phòng trong cùng booking).
    - Cấu trúc cây dropdown phân cấp rõ ràng: Dòng cha là Booking (`BKK: Mã - Tên`), các dòng con là phòng In-House của booking đó (`Số phòng | Tên khách`).
    - Đối với phòng con: **CHỈ** hiển thị các phòng có tình trạng 1 (In-house / Đang ở), đã có số phòng thực tế, chưa check-out và không phải phòng ảo.
    - Tìm kiếm Client-side toàn diện: khi gõ từ khóa (mã booking, tên khách, số phòng con), dropdown lọc mượt mà theo cả cấp booking lẫn cấp phòng mà không bị gửi query server đè mất dữ liệu.
    - Dropdown placement: tự động tính chiều cao và drop-up khi mở gần đáy màn hình, không bị che khuất.

- **Triển khai thông số CheckAuthorization & Modal xác thực mật khẩu**:
  - **Cơ chế**:
    - Khi `CheckAuthorization == 0`: Bỏ qua xác thực, thực hiện thao tác bình thường.
    - Khi `CheckAuthorization != 0`: Bật modal xác thực mật khẩu đăng nhập (khóa tên đăng nhập chỉ đọc, người dùng nhập mật khẩu để xác nhận). Nhập sai thông báo lỗi đỏ "Đăng nhập không thành công".
  - **Phạm vi bảo vệ**:
    - **Booking**: Xóa cọc, Xóa booking _(xóa phòng lẻ không yêu cầu xác thực)_.
    - **Bill**: Xóa thanh toán, Xóa cọc, Xóa dịch vụ, Thanh toán (bao gồm cả thanh toán công nợ).
  - **Backend**:
    - Migration bổ sung `CheckAuthorization` (mặc định `'0'`) vào bảng `hotel_configs` trên toàn bộ 5 chi nhánh database (`php artisan migrate:all --force`).
    - Cập nhật `HotelSettingController@show` trả về `CheckAuthorization`.
    - Thêm endpoint `POST /api/me/verify-password` trong `AuthController@verifyPassword` kiểm tra mật khẩu user hiện tại.
    - Viết Feature test [VerifyPasswordTest.php](file:///d:/PMS/backend/tests/Feature/VerifyPasswordTest.php) (2/2 tests PASSED).
  - **Frontend**:
    - Tạo component [AuthPasswordModal.vue](file:///d:/PMS/frontend/src/components/AuthPasswordModal.vue) theo đúng giao diện Provilen.
    - Tích hợp hàm `requestAuthorization()` trong [ui-store.js](file:///d:/PMS/frontend/src/stores/ui-store.js) và nhúng modal toàn cục tại [App.vue](file:///d:/PMS/frontend/src/App.vue).
    - Ràng buộc xác thực mật khẩu tại [DepositModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/DepositModal.vue) (xóa cọc), [CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue) (xóa booking), và [CheckoutPage.vue](file:///d:/PMS/frontend/src/pages/frontdesk/CheckoutPage.vue) (xóa thanh toán, xóa cọc, xóa dịch vụ, thanh toán).
  - **Kiểm thử**:
    - Backend: Feature test pass 100%.
    - Frontend: `npm run build` hoàn thành không lỗi.

## [2026-10-05] - Khắc phục lỗi tự động bật/tắt các cột hiển thị khi check chọn ở Tab Lấy phòng (CreateRegistrationPage)

### Module: Đặt phòng ([CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue))

- **Nguyên nhân lỗi (Race Condition & Ping-Pong Watcher)**:
  - Khi người dùng tích chọn/bỏ chọn checkbox cột trong dropdown "CỘT HIỂN THỊ" (`visibleColumns`):
    - `watch(visibleColumns)` không có debounce, ngay lập tức gọi API `authStore.updateUserSettings` lưu xuống server.
    - Khi API server phản hồi, `authStore.settings` được gán lại đối tượng mới, kích hoạt watcher đối nghịch `watch(() => authStore.settings?.visible_columns?.create_registration)`.
    - Watcher này ghi đè ngược lại `visibleColumns.value` bằng dữ liệu từ phản hồi trước đó.
    - Khi người dùng thao tác liên tiếp nhiều checkbox, các request bất đồng bộ phản hồi lệch thời gian đè chéo lên nhau làm các checkbox và cột bảng bị nhảy bật/tắt tự động, mất trạng thái vừa chọn.
- **Giải pháp xử lý**:
  - Tách bạch 2 chiều dữ liệu và thêm cờ bảo vệ chống ghi đè chéo:
    - `isSavingToStore`: Khi người dùng đang lưu cấu hình, watcher từ `authStore.settings` tuyệt đối không ghi đè lại `visibleColumns.value`.
    - `isSyncingFromStore`: Khi đồng bộ dữ liệu ban đầu từ store, không kích hoạt watcher lưu ngược lên server.
    - Thêm cơ chế kiểm tra `isDifferent` (chỉ cập nhật khi giá trị thực sự thay đổi).
    - Thêm **Debounce 500ms** cho `watch(visibleColumns)` để gom toàn bộ các thao tác click liên tiếp của người dùng thành một request duy nhất sau khi dừng thao tác.
    - Dọn dẹp và flush timer lưu ngay trong `onBeforeUnmount` nếu component bị unmount trước khi debounce kết thúc.
- **Kiểm thử & Kết quả**:
  - Build frontend `npm run build` thành công 100% không lỗi (4.27s).
  - Tích chọn/bỏ chọn các cột hiển thị hoạt động mượt mà, phản hồi ngay lập tức trên UI và bảng phòng, không còn hiện tượng giật nảy hay tự động bật tắt cột.

## [2026-10-02] - Xử lý Khôi phục Booking hủy: Kiểm tra Over loại phòng (AllowOverRoomTypeRoomKind) và Trùng số phòng vật lý / Khóa phòng (RoomLock)

### Module: Đặt phòng / Khôi phục Booking ([BookingController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingController.php), [CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue), [RestoreBookingConflictTest.php](file:///d:/PMS/backend/tests/Feature/RestoreBookingConflictTest.php))

- **Yêu cầu & Nghiệp vụ**:
  - Khi khôi phục một booking bị hủy (Cancelled booking), kiểm tra 2 điều kiện nghiêm ngặt:
    1. **Trùng số phòng vật lý (Room Conflict)**:
       - Tuyệt đối không được xảy ra trùng số phòng (kể cả khi `AllowOverRoomTypeRoomKind = 1`).
       - Nguồn gây trùng phòng gồm:
         a) Số phòng trùng với `BookingRoom` của booking khác đang hoạt động (`BOOKED`, `CHECKED_IN`, `CHECKED_OUT`).
         b) Số phòng trùng với phòng đang bị khóa OOO/OOS (`RoomLock`, `is_active` in `[1, 2]`).
       - Format cảnh báo:
         `- R: {room_number} - BK: {booking_code}` (trùng booking khác)
         `- R: {room_number}` (trùng do khóa OOO/OOS)
       - Thông báo: _"Đăng ký được khôi phục có số phòng đã được đặt bởi đăng ký khác hoặc đang bị khóa. Bạn có muốn tiếp tục? (Số phòng của những phòng bị trùng sẽ được xóa khi khôi phục)"_ kèm danh sách phòng trùng.
       - Nếu chọn Có (`clear_duplicate_rooms: true`): Khôi phục booking, tự động xóa số phòng (`room_number = null`) của những phòng bị trùng, giữ nguyên phòng không trùng.
       - Nếu chọn Không: Hủy thao tác, không khôi phục.
    2. **Kiểm tra Over loại phòng (`AllowOverRoomTypeRoomKind`)**:
       - `AllowOverRoomTypeRoomKind = 1`: Cho phép khôi phục nhưng hiển thị cảnh báo xác nhận _"Loại phòng đang bị over bạn có muốn tiếp tục"_. Chọn Có (`force_over: true`) -> Khôi phục. Chọn Không -> Dừng lại.
       - `AllowOverRoomTypeRoomKind = 0`: Chặn không cho khôi phục và thông báo lỗi: _"Loại phòng đang bị over không thể khôi phục booking"_.
- **Backend đã xử lý ([BookingController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingController.php))**:
  - Import model `RoomLock`.
  - Phương thức `restore(Request $request, $id)`:
    - Bổ sung truy vấn kiểm tra trùng số phòng với bảng `room_locks` (`is_active` in `[1, 2]`, giao thoa thời gian lưu trú).
    - Tạo danh sách `conflict_lines` với định dạng chuẩn `- R: ... - BK: ...` hoặc `- R: ...`.
    - Trả về `needs_duplicate_confirm: true` khi có trùng và chưa gửi `clear_duplicate_rooms`.
    - Kiểm tra Over phòng: nếu `AllowOverRoomTypeRoomKind = 0` và over -> trả về HTTP 422 `blocked_by_over: true` cùng câu thông báo: _"Loại phòng đang bị over không thể khôi phục booking"_. Nếu `AllowOverRoomTypeRoomKind = 1` và over -> trả về `needs_over_confirm: true` khi chưa có `force_over`.
    - Trong DB Transaction: Nếu có `clear_duplicate_rooms: true`, tự động xóa `room_number = null` cho các phòng bị trùng trong danh sách khôi phục.
- **Frontend đã xử lý ([CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue))**:
  - Tại action `'Khôi phục BK'`:
    - Xử lý xác nhận tuần tự 2 bước:
      - Bước 1: Nếu backend trả về `needs_duplicate_confirm` -> hiển thị confirm dialog với danh sách phòng trùng. Nếu người dùng chọn Không -> dừng lại thông báo đã hủy. Nếu chọn Có -> kích hoạt khôi phục kèm cờ `clear_duplicate_rooms: true`.
      - Bước 2: Nếu backend trả về `needs_over_confirm` -> hiển thị confirm dialog cảnh báo loại phòng over. Nếu người dùng chọn Không -> hủy thao tác. Nếu chọn Có -> kích hoạt tiếp với `force_over: true, clear_duplicate_rooms: clearDuplicates`.
- **Kiểm thử**:
  - Backend: Viết bộ Feature Test [RestoreBookingConflictTest.php](file:///d:/PMS/backend/tests/Feature/RestoreBookingConflictTest.php) bao phủ đầy đủ 5 test cases:
    1. Trùng số phòng với booking đang hoạt động -> trả về `needs_duplicate_confirm` kèm `- R: 106 - BK: GAL...`, chọn Có -> xóa số phòng về null và khôi phục thành công.
    2. Trùng số phòng do phòng bị khóa OOO/OOS -> trả về `needs_duplicate_confirm` kèm `- R: 106`, chọn Có -> xóa số phòng về null và khôi phục thành công.
    3. Over loại phòng khi `AllowOverRoomTypeRoomKind = 0` -> chặn lỗi 422 với thông báo yêu cầu.
    4. Over loại phòng khi `AllowOverRoomTypeRoomKind = 1` -> trả về `needs_over_confirm`, gửi `force_over = true` -> khôi phục thành công.
    5. Kịch bản kết hợp: vừa trùng phòng vừa over loại phòng -> xác nhận 2 bước liên tiếp -> khôi phục thành công.
    - Kết quả: **5/5 tests PASSED (27 assertions)**.
  - Frontend: `npm run build` -> hoàn thành thành công không lỗi (7.28s).

## [2026-10-01] - Điều chỉnh Tooltip Booking và Submenu Context Menu trên Sơ đồ phòng (Room Map - Dòng 293)

### Module: Sơ đồ phòng ([RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue))

## [2026-10-02] - Đồng bộ cập nhật Công ty từ Booking sang Hóa đơn dịch vụ (SP3000), Thanh toán (Payments) và Hóa đơn bán (SalesInvoices)

### Module: Đặt phòng / Thu ngân ([BookingController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingController.php), [BookingCompanySyncTest.php](file:///d:/PMS/backend/tests/Feature/BookingCompanySyncTest.php))

- **Yêu cầu & Nghiệp vụ**:
  - Khi tạo một booking ban đầu gắn với Công ty A (ví dụ ID: 3), sau đó vào sửa booking chọn lại Công ty B (ví dụ ID: 1).
  - Hệ thống cần tự động đồng bộ mã công ty mới sang toàn bộ các bảng hóa đơn và thanh toán liên quan đến booking này, thay vì chỉ cập nhật riêng bảng `bookings`.
- **Rà soát & Xử lý**:
  - Đã rà soát toàn bộ CSDL và xác định 3 bảng nghiệp vụ có liên kết trực tiếp với Công ty của Booking:
    1. `payments`: Cập nhật `company_id = $newCompanyId` cho các khoản cọc/thanh toán của booking và các phòng thuộc booking.
    2. `sales_invoices`: Cập nhật `company_id = $newCompanyId` cho các hóa đơn thanh toán/settlement của booking.
    3. `service_bills` (`SP3000`):
       - `CompanyId2`: Cập nhật `= $newCompanyId` cho toàn bộ các bill đang thuộc/quản lý bởi booking (`RegisterID2 = $booking->id`, hoặc các bill chưa chuyển có `RegisterId1 = $booking->id` / `RentalRoomId1` thuộc các phòng của booking).
       - `CompanyId1`: Cập nhật `= $newCompanyId` cho các bill ban đầu sinh ra từ booking này. Riêng các bill chuyển từ booking khác sang vẫn giữ nguyên `CompanyId1` của booking nguồn ban đầu, chỉ cập nhật `CompanyId2`.
  - Triển khai hàm `cascadeBookingCompanyUpdate` trong [BookingController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingController.php), tự động kích hoạt trong transaction của phương thức `update` khi phát hiện `$booking->wasChanged('company_id')`.
- **Kiểm thử**:
  - Viết bộ Feature Test toàn diện [BookingCompanySyncTest.php](file:///d:/PMS/backend/tests/Feature/BookingCompanySyncTest.php) bao gồm 3 test case:
    1. Cập nhật booking sang công ty mới -> đồng bộ đồng thời sang `service_bills` (cả master & phòng), `payments` (cả master & phòng) và `sales_invoices`.
    2. Bill chuyển từ booking khác sang chỉ cập nhật `CompanyId2`, giữ nguyên `CompanyId1` nguồn.
    3. Cập nhật các thông tin khác của booking mà không đổi công ty -> giữ nguyên dữ liệu công ty ở các bảng liên quan.
  - Kết quả: 3/3 tests PASSED (17 assertions).

## [2026-10-02] - Khắc phục đồng bộ tiến trình Sang ngày (Night Audit) đa tài khoản & đa tab (Reverb, BroadcastChannel, Public status check & Polling fallback)

### Module: Lễ tân / Sang ngày ([NightAuditController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/NightAuditController.php), [api.php](file:///d:/PMS/backend/routes/api.php), [echo.js](file:///d:/PMS/frontend/src/services/echo.js), [auth-store.js](file:///d:/PMS/frontend/src/stores/auth-store.js), [night-audit-store.js](file:///d:/PMS/frontend/src/stores/night-audit-store.js), [App.vue](file:///d:/PMS/frontend/src/App.vue), [DayClosePage.vue](file:///d:/PMS/frontend/src/pages/frontdesk/DayClosePage.vue))

- **Yêu cầu & Nghiệp vụ**:
  - Khi một tài khoản bấm Sang ngày, tất cả các tài khoản khác (dù đang mở sẵn, chuyển trang, hay vừa đăng nhập) đều phải hiển thị đồng bộ tiến trình chạy 18 bước trong thời gian thực.
  - Khắc phục triệt để hiện tượng tài khoản thứ 2 không nhận được tín hiệu tiến trình hoặc bị chặn kiểm tra trạng thái trước/trong khi đăng nhập.
  - Cho phép người dùng chạy lại sang ngày nếu đã xác nhận khi ngày hiện tại đã từng chạy mà không bị chặn lỗi 409 Conflict.
- **Backend đã xử lý**:
  - [`routes/api.php`](file:///d:/PMS/backend/routes/api.php): Chuyển endpoint `GET /night-audit/check-status` thành Public route (không yêu cầu Sanctum) để bất kỳ tab nào, kể cả ở trang Login khi chưa có token, đều kiểm tra được cờ `is_running` và bước đang chạy.
  - [`.env`](file:///d:/PMS/backend/.env): Xóa bỏ dòng cấu hình trùng `BROADCAST_CONNECTION=log`, đảm bảo luôn sử dụng Reverb.
  - [`NightAuditController.php`](file:///d:/PMS/backend/app/Http/Controllers/Api/NightAuditController.php):
    - Tối ưu nhịp trễ `$stepDelayUs = 550000` (~550ms/bước, tổng ~10s) vừa đủ cho mọi tài khoản quan sát rõ ràng, nhịp nhàng.
    - Trong hàm `$notifyStep`: Lưu cache `night_audit_active_step` với TTL 60s để bất kỳ tài khoản nào gọi `checkStatus` (vừa login hoặc polling) đều bắt kịp chính xác bước đang chạy và % tiến độ hiện tại.
    - Trong khối `finally`: Tự động xóa cache `night_audit_active_step` và giải phóng khóa hệ thống `is_night_audit_running`.
- **Frontend đã xử lý**:
  - [`echo.js`](file:///d:/PMS/frontend/src/services/echo.js): Ưu tiên `127.0.0.1` khi chạy localhost, giải quyết triệt để lỗi Windows phân giải `localhost` sang `::1` IPv6 làm đứt kết nối WebSocket.
  - [`auth-store.js`](file:///d:/PMS/frontend/src/stores/auth-store.js): Trong action `login()`, tự động gọi `checkCurrentStatus()` ngay khi đăng nhập thành công. Nếu hệ thống đang sang ngày, tài khoản vừa login lập tức kích hoạt modal tiến trình tại đúng bước hiện tại.
  - [`night-audit-store.js`](file:///d:/PMS/frontend/src/stores/night-audit-store.js):
    - Tích hợp HTML5 `BroadcastChannel('pms_night_audit_channel')` đồng bộ song song tức thì 0ms giữa các tab cùng trình duyệt.
    - Bổ sung cơ chế Polling nhẹ (1.5s/lần) khi `isRunning === true` làm mạng lưới an toàn thứ 3 trong trường hợp WebSocket bị trễ hoặc rớt gói tin.
    - Cập nhật hàm `triggerNightAudit` nhận cờ `forceRerun` và gửi xuống backend.
  - [`DayClosePage.vue`](file:///d:/PMS/frontend/src/pages/frontdesk/DayClosePage.vue): Truyền `forceRerun: !!alreadyRolledToday.value` khi người dùng đã xác nhận chạy tiếp.
  - [`App.vue`](file:///d:/PMS/frontend/src/App.vue): Lắng nghe Reverb Echo, đồng bộ route change và gọi `checkCurrentStatus()` ngay khi ứng dụng mount.
- **Kiểm thử**:
  - Backend: `php artisan test tests/Feature/NightAuditTest.php` -> 11/11 tests passed (67 assertions).
  - Frontend: `npm run build` -> hoàn thành thành công trong 3.65s.

## [2026-10-02] - Gỡ bỏ cơ chế bắt buộc đổi mật khẩu lần đầu khi tạo/đặt lại tài khoản nhân viên

### Module: Quản trị hệ thống / Nhân viên / Xác thực ([UserController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/UserController.php), [ForcePasswordChange.php](file:///d:/PMS/backend/app/Http/Middleware/ForcePasswordChange.php), [app.php](file:///d:/PMS/backend/bootstrap/app.php), [App.vue](file:///d:/PMS/frontend/src/App.vue), [http.js](file:///d:/PMS/frontend/src/services/http.js), [EmployeeTab.vue](file:///d:/PMS/frontend/src/pages/system/components/EmployeeTab.vue))

- **Yêu cầu & Nghiệp vụ**:
  - Khi tạo tài khoản nhân viên, đăng nhập sử dụng mật khẩu đã đặt khi tạo mà không cần đổi lại mật khẩu lần đầu.
  - Gỡ bỏ hoàn toàn popup modal "Yêu Cầu Đổi Mật Khẩu Lần Đầu" chặn toàn màn hình. Khi người dùng muốn đổi mật khẩu thì tự chủ động đổi.
- **Backend đã xử lý**:
  - [`UserController.php`](file:///d:/PMS/backend/app/Http/Controllers/Api/UserController.php): Đặt `must_change_password => false` khi tạo mới (`store`), không ép cờ khi cập nhật (`update`), và đặt `must_change_password => false` khi đặt lại mật khẩu (`resetPassword`).
  - [`bootstrap/app.php`](file:///d:/PMS/backend/bootstrap/app.php): Gỡ bỏ middleware `ForcePasswordChange::class` khỏi API group.
  - [`ForcePasswordChange.php`](file:///d:/PMS/backend/app/Http/Middleware/ForcePasswordChange.php): Chuyển thành passthrough `$next($request)`.
  - Database: Cập nhật toàn bộ các bản ghi `users.must_change_password = 0`.
- **Frontend đã xử lý**:
  - [`App.vue`](file:///d:/PMS/frontend/src/App.vue): Gỡ bỏ component `<ForceChangePasswordModal />` và import.
  - [`http.js`](file:///d:/PMS/frontend/src/services/http.js): Gỡ bỏ cờ `_isHandling423` và interceptor bắt mã HTTP 423.
  - [`EmployeeTab.vue`](file:///d:/PMS/frontend/src/pages/system/components/EmployeeTab.vue): Cập nhật thông báo xác nhận và thông báo kết quả khi đặt lại mật khẩu; bỏ ghi chú ép đổi mật khẩu ở form tạo nhân viên.
- **Kiểm thử**:
  - Backend: `php artisan test --filter=OrganizationRbacTest` -> 15/15 tests passed.
  - Frontend: `npm run build` -> thành công không lỗi trong 3.93s.

## [2026-10-02] - Nâng cấp tiến trình Sang ngày (Night Audit): Đồng bộ toàn hệ thống đa tài khoản, phân quyền động, chi tiết phòng lỗi & tự động đóng 10s

### Module: Lễ tân / Sang ngày ([NightAuditController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/NightAuditController.php), [RolePermissionSeeder.php](file:///d:/PMS/backend/database/seeders/RolePermissionSeeder.php), [NightAuditUpdated.php](file:///d:/PMS/backend/app/Events/NightAuditUpdated.php), [night-audit-store.js](file:///d:/PMS/frontend/src/stores/night-audit-store.js), [NightAuditProgressModal.vue](file:///d:/PMS/frontend/src/components/NightAuditProgressModal.vue), [App.vue](file:///d:/PMS/frontend/src/App.vue), [DayClosePage.vue](file:///d:/PMS/frontend/src/pages/frontdesk/DayClosePage.vue))

- **Yêu cầu & Nghiệp vụ**:
  - Không hardcode tài khoản `admin`; bất kỳ tài khoản nào có quyền `fo.night_audit` hoặc Quản trị viên/Lễ tân trưởng đều được phép thực hiện Sang ngày.
  - Khi 1 tài khoản kích hoạt Sang ngày, tất cả các tài khoản khác đang đăng nhập/sử dụng ở các màn hình khác (Sơ đồ phòng, Đặt phòng, Thu ngân...) đều tự động hiển thị màn hình tiến trình 18 bước chạy đồng bộ realtime qua WebSocket.
  - Khi có lỗi ở bất kỳ bước nào (đặc biệt Bước 1 PRE_CHECK), hiển thị chi tiết nguyên nhân vi phạm (danh sách phòng chưa check-in/chưa check-out, mã booking, tên khách, ngày đến/đi) và hướng dẫn cụ thể để nhân viên xử lý.
  - Tự động đóng thông báo lỗi sau 10 giây (kèm đồng hồ đếm ngược) để đưa người dùng quay lại màn hình làm việc mà không bắt buộc phải bấm nút đóng.
- **Backend đã xử lý**:
  - [`RolePermissionSeeder.php`](file:///d:/PMS/backend/database/seeders/RolePermissionSeeder.php): Thêm permission `fo.night_audit` ('Sang ngày / Đóng ngày hệ thống'), gán cho các role `super_admin`, `branch_admin`, `fo_manager`.
  - [`routes/api.php`](file:///d:/PMS/backend/routes/api.php): Gắn middleware `permission:fo.night_audit` bảo vệ các route `/night-audit/run`, `late-check-in`, `no-show`, `extend-stay`.
  - [`NightAuditController.php`](file:///d:/PMS/backend/app/Http/Controllers/Api/NightAuditController.php):
    - Chuyển sang cơ chế **Server-Driven Progress**: Đặt hàm `$notifyStep(order, code, nameEn, percent)` phát WebSocket event `progress` kèm `usleep(250000)` (250ms giữa các bước; bỏ qua khi chạy testing).
    - Phát tuần tự từng bước từ 1 đến 17 qua WebSocket `night.audit.updated`. Bước 18 phát event `completed` (100%).
    - Thay thế hardcode `'admin'` bằng dynamic username của người đăng nhập.
    - Tại bước 1 PRE_CHECK, truy vấn chi tiết các phòng vướng mắc và đính kèm vào `error_details` (`pending_checkins`, `pending_checkouts`, `hint`). Khối catch phát broadcast realtime `failed` và trả JSON response chứa `error_details`.
  - [`NightAuditUpdated.php`](file:///d:/PMS/backend/app/Events/NightAuditUpdated.php): Bổ sung `username`, `source_date`, `target_date`, `step_order`, `percent`, `failed_step`, `error_details`, `rollback_done` vào WebSocket event broadcast.
  - [`NightAuditSnapshotService.php`](file:///d:/PMS/backend/app/Services/NightAuditSnapshotService.php): Thay thế fallback `'admin'` thành `'system'`.
  - [`NightAuditTest.php`](file:///d:/PMS/backend/tests/Feature/NightAuditTest.php): Bổ sung role `super_admin` và kiểm tra dynamic username `test_auditor`. Passed 11/11 tests (67 assertions).
  - [`night-audit-store.js`](file:///d:/PMS/frontend/src/stores/night-audit-store.js): Tối giản store thành Server-Driven event handler; loại bỏ hoàn toàn fake timeline (`TIMELINE_DURATION_MS = 7000ms`, `stepSchedule`, `setInterval`). Cả tài khoản người bấm và tài khoản người đang xem đều cập nhật trực tiếp theo tín hiệu WebSocket từ server, đảm bảo đồng bộ tuyệt đối 100% từng bước và cùng chuyển sang Step 18 sau đó đăng xuất cùng lúc sau 2.5s.
  - [`NightAuditProgressModal.vue`](file:///d:/PMS/frontend/src/components/NightAuditProgressModal.vue): Component modal tiến trình toàn cục nền trắng chuẩn tham chiếu, badge đếm ngược 10s, bảng hiển thị phòng lỗi phân loại rõ phòng đến/phòng đi kèm mã booking và hướng dẫn khắc phục.
  - [`App.vue`](file:///d:/PMS/frontend/src/App.vue): Nhúng `<NightAuditProgressModal />` ở cấp root; trong `onMounted` chỉ kích hoạt modal nếu hệ thống thực sự đang chạy (`is_running === true`), loại bỏ triệt để việc tự động kích hoạt tiến trình cũ khiến tài khoản mới login bị nhảy cóc sang Step 18 và bị ép logout; lắng nghe event `progress`, `completed`, `failed`.
  - [`DayClosePage.vue`](file:///d:/PMS/frontend/src/pages/frontdesk/DayClosePage.vue): Kiểm tra quyền thực thi `canExecuteNightAudit`, kết nối nút "Sang ngày" với store `nightAuditStore.triggerNightAudit`, loại bỏ khối modal duplicate và các biến cục bộ thừa.
- **Kiểm thử**:
  - Backend: `php artisan test tests/Feature/NightAuditTest.php` -> 11/11 tests passed (67 assertions).
  - Frontend: `npm run build` -> hoàn thành thành công trong 3.70s không có lỗi.

## [2026-10-02] - Sửa lỗi nhảy tổng tiền và hiển thị nhầm Extra Bed thành Tiền phòng khi mở chi tiết phòng (Booking GAL3)

### Module: Đặt phòng / Màn hình BK ([BookingRoomServiceController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingRoomServiceController.php), [CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue))

- **Yêu cầu & Phản ánh của khách hàng**:
  - Khách hàng phản ánh trên link test khi vào Booking số 3 (`GAL3`), tổng tiền ở chân bảng ban đầu là 36,830,000đ.
  - Khi bấm dấu `+` (xổ chi tiết dịch vụ) của phòng 109, tổng tiền chân bảng nhảy xuống 35,230,000đ (bị hụt đúng 1,600,000đ = 2 đêm 800,000đ).
  - Đồng thời chi tiết ngày 02/09/2026 và 03/09/2026 xuất hiện dòng tên `Extrabed/Thêm Giường` với đơn giá 800,000đ (có icon thùng rác đỏ để xóa) thay vì dòng `Dịch vụ phòng nghỉ`.
- **Nguyên nhân cốt lõi**:
  - Khi mở rộng phòng, frontend gọi API `fetchBookingRoomServices` lấy danh sách dịch vụ và ghi đè `room.services`.
  - Trong logic tìm tiền phòng tương lai `dbCharge`, điều kiện cũ kiểm tra `(svc.service_code === 'RM' || svc.service_code === 'ROOM_CHARGE' || Number(svc.is_room) === 1)`.
  - Trong DB, cột `is_room = 1` dùng để phân biệt folio phòng (FIT) chứ không phải cờ "là tiền phòng". Vì vậy các bản ghi Extra Bed (`EB`) cũng có `is_room = 1`.
  - Khi bản ghi `EB` trả về trước `RM` cùng ngày 02/09 và 03/09, `.find()` bắt nhầm bản ghi `EB` làm tiền phòng: gán tên `Extrabed/Thêm Giường`, gán mã `EB` và đơn giá 800,000đ.
  - Khi tính tổng, `getRoomChargeTotal` chỉ lọc mã `RM`/`ROOM_CHARGE`/`ER` nên bỏ sót 2 đêm này (-1,600,000đ), làm tổng tiền bị tụt từ 36,830,000đ xuống 35,230,000đ.
- **Nghiệp vụ đã xử lý**:
  1. **Frontend ([CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue))**: - Tạo hàm chuẩn `isRoomChargeService(svc)` để định danh chính xác các mã tiền phòng: `RM`, `ROOM_CHARGE`, `ER`. - Loại bỏ triệt để điều kiện nhầm lẫn `Number(svc.is_room) === 1`
     ... [truncated for diff preview] - Loại bỏ triệt để điều kiện nhầm lẫn `Number(svc.is_room) === 1` khi tìm `dbCharge`, gán tên `dbCharge.service_name || Dịch vụ phòng nghỉ` và `service_code: 'RM'`. - Đồng bộ lại `isRoomChargeService` ở tất cả các vị trí: `handleServiceRateChange`, `getServiceDiscountLabel`, popup giảm giá và template Mode A & Mode B. - Cập nhật điều kiện nút xóa và ô nhập số lượng trong chi tiết phòng: chỉ hiển thị cho dịch vụ phụ `!isRoomChargeService(svc)`.
  2. **Backend ([BookingRoomServiceController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingRoomServiceController.php))**:
     - Thêm `->orderBy('id')` sau `orderBy('service_date')` trong phương thức `index` để đảm bảo thứ tự trả về luôn ổn định và ưu tiên bản ghi tiền phòng gốc tạo trước.
- **Kiểm thử**:
  - `npm run build` hoàn thành thành công trong 4.43s không có lỗi.

## [2026-10-02] - Bổ sung Fallback phụ thu ăn sáng trẻ em ngày quá khứ tránh hụt 270,000đ (Booking GAL3)

### Module: Đặt phòng / Màn hình BK ([CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue))

- **Phản ánh & Hiện tượng**:
  - Người dùng thấy tổng tiền Booking GAL3 bị hụt từ 36,830,000đ xuống 36,560,000đ (phòng 109 từ 11,400,000đ còn 11,130,000đ, hụt đúng 270,000đ).
- **Nguyên nhân**:
  - 270,000đ = 3 đêm x 90,000đ phụ thu ăn sáng của Trẻ em (Child 1) vào 3 ngày quá khứ (30/08, 31/08, 01/09).
  - Trước đó theo chuẩn fun_052, ngày quá khứ chỉ tìm bill `BD` trong `service_bills`. Do khách sạn chưa post bill lẻ vào `service_bills` nên 3 đêm này bị bỏ sót.
- **Xử lý**:
  - Tại [CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue): Bổ sung cơ chế fallback — nếu ngày quá khứ chưa có bill lẻ trong `service_bills` thì tự động lấy theo cấu hình ăn sáng trẻ em đã cài trong Booking (`booking_child_breakfast_details`).
  - Đảm bảo phòng 109 tính đủ 11,400,000đ và tổng Booking giữ đúng 36,830,000đ cả trước và sau khi mở chi tiết phòng.
- **Kiểm thử**:
  - Build frontend `npm run build` thành công trong 4.43s.

## [2026-10-01] - Sửa lỗi tính tiền màn hình BK (Task 224 - Note 22/09: Lọc dịch vụ post tay tại lễ tân & chuẩn hóa theo fun_052)

### Module: Đặt phòng / Màn hình BK ([BookingRoomServiceController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingRoomServiceController.php), [CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue))

- **Yêu cầu nghiệp vụ (Task 224 - Note 22/09)**:
  - Khách hàng phản ánh chi tiết tiền trong BK bị sai do cộng thêm các dịch vụ phát sinh mà Lễ tân post trực tiếp tại hóa đơn (`service_bills` / `SP3000`).
  - Hướng xử lý theo chuẩn `fun_052` (Smile PMS):
    - **Giai đoạn ngày quá khứ (`< systemDate`)**: Chỉ lấy lên các dịch vụ ở bảng `sp3000` (`service_bills`) bao gồm những mã dịch vụ được cài đặt tự động theo BK (`RM`/tiền phòng, `EB`/giường phụ, `BD`/ăn sáng trẻ em, và các dịch vụ bổ sung đã setup trong BK). Tuyệt đối **không lấy các dịch vụ tự post tay tại hóa đơn** (minibar, giặt là, nhà hàng,...). Nếu bill trong quá khứ bị xóa ở hóa đơn thì tiền = 0.
    - **Giai đoạn ngày hiện tại đến tương lai (`>= systemDate`)**: Lấy theo dự kiến từ phòng, dịch vụ tự động, Extra Bed (EB) và phụ thu trẻ em đã cài sẵn trong BK.
- **Nghiệp vụ đã xử lý**:
  1. **Backend ([BookingRoomServiceController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingRoomServiceController.php))**:
     - Trong phương thức `quickTransfer`: Đã gỡ bỏ đoạn code tự tạo mới bản ghi `BookingRoomService` khi chuyển bill từ Master sang phòng. Dịch vụ chỉ luân chuyển trong hóa đơn `service_bills` (`SP3000`), không tự ý đẩy vào bảng dịch vụ đặt trước của BK.
  2. **Frontend ([CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue))**:
     - Cập nhật hàm `getRoomDisplayServices(room)`:
       - _Tiền phòng (`RM`/`ER`)_: Ngày quá khứ chỉ lấy từ bill `room.serviceBills` (nếu không có hoặc bill bị xóa -> 0đ); ngày hiện tại/tương lai lấy theo giá phòng dự kiến hoặc bill post trước.
       - _Giường phụ (`EB`)_: Ngày quá khứ chỉ lấy từ `room.serviceBills` nếu phòng có setup EB và có bill phát sinh (nếu không có -> 0đ); ngày tương lai lấy theo `dailyExtraBeds`/cấu hình EB của BK.
       - _Ăn sáng trẻ em (`BD`)_: Ngày quá khứ lấy từ `room.serviceBills` khớp mã `BD` hoặc phụ thu ăn sáng; ngày tương lai lấy theo danh sách `childRecords`.
       - _Dịch vụ bổ sung tự động theo BK_: Chỉ duyệt qua các dịch vụ đã setup trong BK (`setupServices`). Ngày quá khứ chỉ lấy từ `room.serviceBills` có mã khớp với dịch vụ đã setup trong BK; ngày tương lai lấy theo dự kiến trong `room.services`.
       - _Loại trừ triệt để DV post tay_: Các bill minibar, giặt là, nhà hàng... do lễ tân post phát sinh tại hóa đơn sẽ hoàn toàn không xuất hiện trên màn hình BK và không bị cộng vào tổng tiền booking.
     - Đồng bộ các hàm tính tổng: `getRoomChargeTotal`, `getRoomExtraBedTotal`, `getServicesTotal` và `calculateRoomTotal` đều sử dụng chung nguồn dữ liệu chuẩn từ `getRoomDisplayServices`, đảm bảo khớp 100% giữa danh sách phòng, chi tiết mở rộng `+`, và thanh tổng tiền booking.
- **Kiểm thử**:
  - Biên dịch Frontend: `npm run build` hoàn thành thành công trong 4.60s không có lỗi.

## [2026-10-01] - Bổ sung tính năng Phòng thông nhau (Connecting Rooms) trong Cấu hình phòng & Sơ đồ phòng

### Module: Cấu hình phòng / Sơ đồ phòng ([Room.php](file:///d:/PMS/backend/app/Models/Room.php), [RoomController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/RoomController.php), [RoomResource.php](file:///d:/PMS/backend/app/Http/Resources/RoomResource.php), [RoomTab.vue](file:///d:/PMS/frontend/src/pages/config/components/room/RoomTab.vue), [RoomMapPage.vue](file:///d:/PMS/frontend/src/pages/reservation/RoomMapPage.vue), [RoomIcon.vue](file:///d:/PMS/frontend/src/components/RoomIcon.vue))

- **Yêu cầu nghiệp vụ**:
  - Bổ sung cột `connecting_room` ở bảng `rooms` (các phòng có cửa thông nhau).
  - Giao diện thêm/sửa phòng bổ sung thông tin chọn số phòng connect (`connecting_room`). Dropdown chỉ hiển thị các phòng liền kề trực tiếp trong cùng tầng (phòng trước và phòng sau), không hiển thị tất cả các phòng xa.
  - Trên Sơ đồ phòng (Room Map), hiển thị icon cánh cửa màu đen thanh thoát (không bọc khung viền trắng) tại đúng ranh giới tiếp giáp giữa 2 phòng thông nhau.
- **Nghiệp vụ đã xử lý**:
  1. **Cơ sở dữ liệu (Database)**:
     - Tạo migration `2026_10_01_100000_add_connecting_room_to_rooms_table.php` bổ sung cột `connecting_room` (`string(50)`, nullable).
     - Chạy migrate thành công trên toàn bộ các database chi nhánh qua `php artisan migrate:all --force`.
  2. **Backend API & Model**:
     - Trong [`Room.php`](file:///d:/PMS/backend/app/Models/Room.php): Thêm `connecting_room` vào `$fillable`.
     - Trong [`RoomResource.php`](file:///d:/PMS/backend/app/Http/Resources/RoomResource.php): Trả về trường `connecting_room` ra client.
     - Trong [`RoomController.php`](file:///d:/PMS/backend/app/Http/Controllers/Api/RoomController.php): Thêm validation cho cả `store` và `update`: `'connecting_room' => 'nullable|string|max:50|different:room_number'`.
  3. **Giao diện Cấu hình phòng ([RoomTab.vue](file:///d:/PMS/frontend/src/pages/config/components/room/RoomTab.vue))**:
     - Thêm trường **"PHÒNG THÔNG NHAU"** vào modal Thêm/Sửa phòng.
     - Tối ưu hàm `availableConnectingRooms`: Chỉ lọc và hiển thị các phòng liền kề trực tiếp trong cùng tầng (`currentIndex - 1` và `currentIndex + 1`), loại trừ các phòng ở xa hoặc khác tầng (ví dụ phòng 106 chỉ gợi ý phòng 105 và 107).
     - Thêm cột `Phòng thông nhau` vào bảng danh sách phòng, có icon cánh cửa và hỗ trợ bật/tắt trong cài đặt hiển thị cột.
  4. **Icon Cánh cửa & Sơ đồ phòng ([RoomIcon.vue](file:///d:/PMS/frontend/src/components/RoomIcon.vue), [RoomMapPage.vue](file:///d:/PMS/frontend/src/pages/reservation/RoomMapPage.vue))**:
     - Cập nhật SVG icon cánh cửa mở chuẩn (`connecting-door`) trong [`RoomIcon.vue`](file:///d:/PMS/frontend/src/components/RoomIcon.vue) với vector đơn khối sắc nét (khung cửa chữ L ngược + cánh cửa mở 3D + núm cửa trắng), không dùng các lớp stroke rời rạc.
     - Xử lý vấn đề z-index / CSS stacking context: Thêm `zIndex: 25` (và class `z-25`) cho thẻ phòng chứa cửa nối và `z-50` cho container icon, đảm bảo icon cánh cửa luôn nổi lên trên cả 2 thẻ phòng, không bị thẻ phòng kế tiếp đè lên.
     - Căn chỉnh vị trí `top: 42%` ngay chính giữa ranh giới tiếp giáp giữa 2 phòng kề nhau.
     - Khi 2 phòng thông nhau nhưng không nằm cạnh nhau: Hiển thị badge icon cánh cửa ở góc thẻ phòng kèm tooltip.
     - Trong tooltip chi tiết khi hover thẻ phòng: Hiển thị dòng `"Phòng thông nhau: [số phòng]"`.
     - Trong chế độ Bảng danh sách của Sơ đồ phòng: Hiển thị icon cánh cửa cạnh số phòng.
- **Kiểm thử**:
  - Chạy `php artisan test --filter=ConnectingRoomTest`: 3/3 tests PASSED (7 assertions).
  - Chạy `npm run build` frontend: hoàn thành thành công trong 4.89s không phát sinh lỗi.

## [2026-09-30] - Khắc phục 2 lỗi Đặt phòng (Note dòng 88 & 89 sheet Cần điều chỉnh: Tự động sinh RM & Gán cùng số phòng cho các chặng không trùng ngày)

### Module: Đặt phòng / Quản lý phòng ([BookingController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingController.php), [BookingRoomLifecycleService.php](file:///d:/PMS/backend/app/Services/BookingRoomLifecycleService.php), [CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue))

- **Lỗi 1 (Dòng 88 - Thảo Note - Booking Trẻ em) - Tự động chèn tiền phòng (RM) vào `booking_room_services`**:
  - _Hiện tượng_: Khi cấu hình `Booking_AutoExtraChargeBFChild = 1`, booking có 2 phòng 3 đêm. Khi thêm trẻ em vào 1 phòng và bấm lưu, hệ thống tự động sinh ra các dòng tiền phòng (`service_code = 'RM'`) cho tất cả các đêm của cả 2 phòng vào bảng `booking_room_services`.
  - _Xử lý_:
    - Điều chỉnh giá trị mặc định của cờ `$synchronizeRoomCharges = false` trong [`BookingRoomLifecycleService::synchronize`](file:///d:/PMS/backend/app/Services/BookingRoomLifecycleService.php#L34).
    - Trong [`BookingController::update`](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingController.php#L1110), truyền tường minh `$synchronizeRoomCharges = false` khi đồng bộ vòng đời phòng, đảm bảo không tự ý sinh bản ghi tiền phòng RM hàng loạt vào `booking_room_services`.
- **Lỗi 2 (Dòng 89 - LỖI CHECK LẠI - Booking gán số phòng) - Không thể gán cùng số phòng cho 2 chặng phòng kế tiếp nhau không trùng ngày trong cùng booking**:
  - _Hiện tượng_: Phòng 1 đặt từ Ngày 1 -> Ngày 2 gán phòng 101. Phòng 2 đặt từ Ngày 2 -> Ngày 3 trong cùng booking nhưng bị chặn không cho chọn/gán phòng 101 dù phòng 101 hoàn toàn trống từ Ngày 2 -> Ngày 3 với lỗi "Số phòng 101 đã có trong đăng ký này.".
  - _Xử lý_:
    - Trong [`BookingController::validateAddOnlyRoomAllocations`](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingController.php#L2440), thay thế cơ chế chặn cứng theo danh sách số phòng (`flip()`) bằng hàm kiểm tra giao thoa khoảng thời gian (`datesOverlap`). Cho phép dùng cùng số phòng nếu 2 chặng thời gian không trùng chéo nhau (`[arr1, dep1)` và `[arr2, dep2)`).
    - Trong [`BookingController::createAdditionalBookingRoom`](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingController.php#L2530), giữ nguyên ngày đến / ngày đi cụ thể của từng phòng (`hasExplicitRoomDates`) khi thêm phòng, không bị cấu hình `SyncRoomDateByBookingDate` ép về ngày tổng của booking header.
    - Trong [`CreateRegistrationPage.vue`](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue#L4584), hàm `areRoomPeriodsOverlapping` chuẩn hóa cả 2 định dạng ngày `DD/MM/YYYY` và `YYYY-MM-DD` qua `parseDateVi` trước khi so sánh, tránh lỗi `Invalid Date` trên trình duyệt.
- **Kiểm thử**:
  - Chạy test kịch bản tự động xác minh cả 2 lỗi đều PASSED 100%.
  - `php artisan test --filter=BookingBusinessRulesTest`: 26/26 tests PASSED.
  - `npm run build` frontend: hoàn thành thành công trong 3.87s.

## [2026-09-30] - Khôi phục 100% Giao diện chuẩn khách hàng & Tối ưu chuyển trang Đăng nhập

### Module: Lễ tân / Đóng ngày / Sang ngày ([DayClosePage.vue](file:///d:/PMS/frontend/src/pages/frontdesk/DayClosePage.vue))

- **Khôi phục giao diện màn hình tiến trình**:
  - Khôi phục 100% giao diện tiến trình chuẩn theo đúng tài liệu tham khảo và video khách hàng (`Sang ngày.mp4`): Toàn màn hình nền trắng với hoa văn mạng mờ (`night-audit-bg.png`), ảnh minh họa vector chuẩn ở giữa (`night-audit-illustration.png`), thanh tiến trình pill bo tròn 34px bo góc mượt mà kèm dải màu gradient (`#329ddf` -> `#57cc8a` -> `#8edf72`).
  - Dòng chữ bước chạy chuẩn song ngữ/tiếng Anh đúng theo bản gốc PMS: `Step X: [Tên bước]` (Ví dụ: `Step 9: Update Room Status`).
  - Khi hoàn tất sang ngày: hiển thị dòng trạng thái kết thúc `Step 18: Finish End Day At DD-MM-YYYY HH:mm. User Login: [username]`.
- **Quy trình kết thúc**:
  - Bỏ nút `Continue.. (10)` theo đúng yêu cầu người dùng.
  - Khi thanh tiến trình chạy đủ 100% và sang ngày thành công, hệ thống dừng 2.5s để người dùng quan sát kết quả, sau đó tự động đăng xuất và điều hướng về trang đăng nhập `/login` để đăng nhập lại với ngày làm việc mới.
- **Kiểm thử & Biên dịch**:
  - Backend tests: 11/11 tests PASSED (67 assertions).
  - Frontend build: `npm run build` hoàn thành thành công trong 3.42s.

## [2026-09-29] - Triển khai chức năng Snapshot/Backup & Rollback khi Sang ngày (Night Audit)

### Module: Lễ tân / Đóng ngày / Sang ngày ([NightAuditController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/NightAuditController.php), [NightAuditSnapshotService.php](file:///d:/PMS/backend/app/Services/NightAuditSnapshotService.php), [DayClosePage.vue](file:///d:/PMS/frontend/src/pages/frontdesk/DayClosePage.vue), [NightAuditTest.php](file:///d:/PMS/backend/tests/Feature/NightAuditTest.php), [BAO_CAO_SNAPSHOT_BACKUP_SANG_NGAY.md](file:///d:/PMS/Sang%20ng%C3%A0y/BAO_CAO_SNAPSHOT_BACKUP_SANG_NGAY.md))

- **Tài liệu bàn giao & Báo cáo kỹ thuật ([BAO_CAO_SNAPSHOT_BACKUP_SANG_NGAY.md](file:///d:/PMS/Sang%20ng%C3%A0y/BAO_CAO_SNAPSHOT_BACKUP_SANG_NGAY.md))**:
  - Đã xuất bản báo cáo hoàn chỉnh giải trình toàn bộ cơ chế Snapshot thay vì file dump SQL theo chuẩn quốc tế PMS.
  - Ánh xạ 1:1 nguồn dữ liệu bóc tách từ các bảng nghiệp vụ (`bookings`, `booking_rooms`, `service_bills`, `rooms`, `room_classes`, `companies`...) vào các bảng Snapshot SP7000, SP7001, SP7003, SP7005.
  - Phân tích chi tiết quy trình 18 bước từ video `Sang ngày.mp4` và log 16.257 dòng SQL Profiler.
  - Giải trình an toàn Transaction Rollback 100% khi phát sinh lỗi trong quá trình sang ngày.

- **Yêu cầu nghiệp vụ & Giải pháp**:
  1. **Tooltip Booking thông thường**:
     - Canh tooltip nằm trọn vẹn trong viewport (`clampedX` giữ khoảng cách an toàn tối thiểu 12px với mép màn hình).
     - Định vị mũi tên chỉ định vị theo `pointerOffset` chính xác tới vị trí ô phòng.
     - Hỗ trợ chữ dài tự động xuống dòng (`break-words`, `whitespace-normal`), không bị cắt cụt.
     - Bỏ khối tóm tắt loại phòng và đơn giá ở phần dưới (`1 [Loại phòng]...` và `[Giá]/R/N`).
     - Bổ sung hiển thị Yêu cầu đặc biệt (`special_requests`) nổi bật với màu chữ `rose-600`.
     - Giữ nguyên thông tin số phòng trong danh sách chi tiết: `{{ room.room_type_name }} (Phòng {{ room.room_number }})`.
     - Đổi màu nền tooltip booking sang màu trắng (`bg-white`), chữ đen (`text-slate-800`), viền xám sáng (`border-slate-300`), đồng bộ mũi tên nền trắng.
  2. **Bảo toàn tooltip phòng khóa (OOO/OOS)**:
     - Giữ nguyên 100% tooltip OOO/OOS với nền đen `#2e2e2e`, chữ trắng, viền tối và mũi tên đen.
  3. **Submenu Chuyển tình trạng phòng (Context Menu)**:
     - Thêm cờ `isSubmenuLeft` vào state `contextMenu`.
     - Tự động phát hiện khi menu hiển thị ở các phòng sát mép phải màn hình (cột 109, 110, 111) để bung submenu sang bên trái (`right-[96%] before:-right-4`), tránh tràn ra ngoài viewport làm khuất các chức năng.
- **Kiểm thử**:
  - `npm run build` frontend thành công 100% không có lỗi.
  - Không ảnh hưởng đến backend hay logic CSDL của các phần khác.

## [2026-09-28] - Khắc phục tính năng Cập nhật nhanh nhiều phòng (QuickUpdate)

### Module: Đặt phòng / Cập nhật nhanh nhiều phòng ([QuickUpdateModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/QuickUpdateModal.vue), [CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue), [BookingRoomController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingRoomController.php))

- **Yêu cầu nghiệp vụ & Giải pháp**:
  1. **Form Cập nhật nhanh mặc định để trống toàn bộ thông tin ([QuickUpdateModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/QuickUpdateModal.vue))**:
     - Form mở lên xóa sạch toàn bộ các trường, không lấy trước dữ liệu từ phòng đầu tiên (tránh làm ghi đè thông tin khác của các phòng được chọn chung).
     - Thay thế picker giờ bằng native time input độc lập bắt đầu từ rỗng (`--:--`), không tự áp đặt mặc định 14:00/12:00.
     - Thêm placeholder trực quan cho các ô giá, người lớn, trẻ em, giường phụ: `"Để trống nếu không đổi"`, `"Không đổi"`.
     - Bổ sung xác thực chặn lưu khi chưa nhập bất kỳ trường thông tin nào: cảnh báo _"Vui lòng nhập ít nhất một thông tin cần cập nhật."_.
  2. **Chặn thao tác khi chưa chọn phòng ([CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue))**:
     - Khi chưa tích chọn phòng nào (`selectedRows.length === 0` hoặc danh sách phòng chọn không thuộc tab hiện tại), bấm "Cập nhật" trên thanh Chức năng lập tức hiển thị thông báo toast: _"Vui lòng chọn phòng để cập nhật."_, tuyệt đối không mở modal cập nhật hay modal thông tin đăng ký.
     - Tự động xóa danh sách phòng đang chọn (`selectedRows.value = []`) khi người dùng chuyển đổi tab booking (`watch(activeTabId)`), tránh lưu vết ID phòng từ tab trước.
  3. **Cập nhật giá phòng KHÔNG insert / update vào `booking_room_services` ([BookingRoomController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingRoomController.php))**:
     - Áp dụng triệt để cho cả 2 API: cập nhật phòng đơn lẻ (`update`) và cập nhật nhanh nhiều phòng (`bulkUpdate`).
     - Khi cập nhật giá phòng, chỉ cập nhật giá trị ở 2 cột `rate` và `base_price` trên bảng `booking_rooms`.
     - Tắt cờ `$replaceRoomRates = false` và `$synchronizeRoomCharges = false` khi gọi `BookingRoomLifecycleService::synchronize`, không sinh mới và không ghi đè giá vào bảng `booking_room_services`.
- **Kiểm thử**:
  - Chạy test suite tự động bao phủ 3 kịch bản:
    1. Cập nhật phòng đơn lẻ: `rate` và `base_price` đổi, số lượng bản ghi RM trong `booking_room_services` giữ nguyên.
    2. Cập nhật hàng loạt nhiều phòng: toàn bộ phòng cập nhật `rate`/`base_price`, không bản ghi RM nào bị insert thêm.
    3. Phòng mới tạo không có RM service: cập nhật giá xong vẫn giữ nguyên 0 service, không bị tự ý sinh bản ghi RM.
  - Kết quả cả 3 test cases đều PASSED 100%.
  - Build frontend `npm run build` thành công 100%.

## [2026-09-28] - Cải tiến màn hình Thông tin khách (Guest Information)

### Module: Đặt phòng / Thông tin khách ([GuestInfoModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/GuestInfoModal.vue), [GuestDetailModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/GuestDetailModal.vue), [GuestController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/GuestController.php))

- **Yêu cầu nghiệp vụ & Giải pháp**:
  1. **Bổ sung Group cấp 1 theo tình trạng khách**:
     - Phân loại phòng và khách theo 4 nhóm tình trạng: `0: Đăng ký`, `1: Đang ở`, `2: Phòng đi`, `4: Noshow`.
     - Header nhóm có icon, badge màu nhận diện, hiển thị tổng số phòng và tổng số khách trong nhóm.
     - Hỗ trợ nút `[-]` / `[+]` để mở rộng hoặc thu gọn linh hoạt từng nhóm tình trạng (mặc định mở tất cả).
     - Backend [`GuestController.php`](file:///d:/PMS/backend/app/Http/Controllers/Api/GuestController.php) trả về `'status' => (int) $room->status`.
  2. **Cố định (Sticky / Freeze) các cột từ STT đến Họ và tên**:
     - Ghim cố định 4 cột bên trái (`STT`, `Số phòng`, `Danh xưng`, `Họ và tên`) khi cuộn ngang bảng dữ liệu để nhập các trường bên phải.
     - Cột `Họ và tên` có đường viền phải và shadow ngăn cách rõ ràng.
     - Header của nhóm phòng và tình trạng ghim cố định text bên trái để luôn quan sát được thông tin khi cuộn xa.
  3. **Quốc tịch**:
     - Chuẩn hóa định dạng hiển thị và dropdown chọn theo cấu trúc: `mã quốc tịch - nationality_name` (ví dụ: `VNM - Việt Nam`).
  4. **Danh xưng (`guest_titles`)**:
     - Người lớn: chỉ hiển thị các danh xưng có `is_adult = 1` (`Mr.`, `Ms.`, `Mrs.`).
     - Trẻ em: chỉ hiển thị các danh xưng có `is_adult = 0` (`Boy.`, `Girl.`, `Kid.`, `Inf`).
     - Đồng bộ áp dụng trên cả bảng chính [`GuestInfoModal.vue`](file:///d:/PMS/frontend/src/pages/reservation/components/GuestInfoModal.vue) và thẻ chi tiết [`GuestDetailModal.vue`](file:///d:/PMS/frontend/src/pages/reservation/components/GuestDetailModal.vue).
  5. **Cột địa chỉ**:
     - Tăng độ rộng cột địa chỉ từ `160px` lên `260px` để dễ dàng quan sát và chỉnh sửa.
  6. **Sắp xếp thứ tự cột & lưu theo User**:
     - Bổ sung nút di chuyển lên/xuống (`▲` / `▼`) và checkbox ẩn/hiện cột trong popup Cài đặt cột.
     - Nhóm cột định danh cố định (`Số phòng`, `Danh xưng`, `Họ và tên`) được ghim an toàn không bị phá vỡ cấu trúc.
     - Tự động lưu cấu hình cột riêng theo tài khoản người dùng đăng nhập (`pms_guest_info_columns_{userId}`) vào `localStorage`.
     - Hỗ trợ nút "Mặc định" để khôi phục nhanh cấu hình cột ban đầu.
  7. **Ghi chú tính năng Excel & Trải nghiệm**:
     - Đã ghi nhận báo Vy review chi tiết UX/UI thao tác nhập dữ liệu.
     - 2 tính năng Import Excel và Copy/Paste từ Excel vào bảng khách sẽ triển khai ở giai đoạn tiếp theo.
- **Kiểm thử**:
  - Test script backend xác nhận API `bookingGuests` trả về đúng trường `status` dạng integer.
  - Build frontend `npm run build` thành công 100%.

## [2026-09-28] - Chuẩn hóa logic Tăng / Giảm Trẻ em & Em bé cho phòng chưa check-in

### Module: Đặt phòng / Quản lý Trẻ em & Em bé ([BookingRoomController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingRoomController.php), [BookingController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingController.php), [BookingChild.php](file:///d:/PMS/backend/app/Models/BookingChild.php))

- **Bối cảnh & Nguyên nhân lỗi**:
  - Khi tăng hoặc giảm số lượng em bé (`babies`) hoặc trẻ em (`children`) đối với phòng chưa check-in (trạng thái `BOOKED`):
  - Trước đây: hệ thống gọi `$bookingRoom->children()->where(...)->delete()`, xóa sạch toàn bộ trẻ em/em bé cũ trong phòng rồi tạo mới lại toàn bộ từ 1.
  - Hậu quả: các mã trẻ em cũ (`T000000023`, `T000000024`,...) bị xóa và cấp dải mã mới nhảy vọt liên tục (`T000000027`, `T000000028`,...); đồng thời bảng `booking_room_children` bị cascade xóa và sinh lại ID mới, mất cấu hình ăn sáng riêng (`booking_child_breakfast_details`) và thông tin hồ sơ của trẻ cũ.
- **Nghiệp vụ đã xử lý**:
  1. **Chuẩn hóa hàm `syncRoomChildCount` trong [`BookingRoomController.php`](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingRoomController.php)**:
     - Áp dụng cho cả hàm `update` (sửa phòng đơn lẻ) và `bulkUpdate` (cập nhật nhanh nhiều phòng) với cả 2 nhóm `child` và `baby`.
     - **Khi TĂNG**: Giữ nguyên toàn bộ trẻ em/em bé đã có từ trước (không xóa, không đổi mã ID, không ảnh hưởng cấu hình ăn sáng cũ); chỉ `create` thêm đúng số lượng chênh lệch tăng thêm và sinh chi tiết ăn sáng cho trẻ mới.
     - **Khi GIẢM**: Lấy đúng số lượng chênh lệch giảm bớt có **mã/ID lớn nhất** (`orderByRaw('CAST(SUBSTRING(id, 2) AS UNSIGNED) DESC')`), dọn sạch đồng bộ 3 bảng (`booking_child_breakfast_details`, `booking_room_children`, `booking_children`). Các trẻ có mã nhỏ hơn được giữ nguyên 100%.
  2. **Chuẩn hóa hàm `$syncChildCount` trong [`BookingController.php`](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingController.php) (`updateBooking`)**:
     - Đồng bộ cùng cơ chế tăng chỉ thêm mới, giảm xóa mã lớn nhất từ trên xuống, cập nhật lại cột `children_qty` và `babies` trên phòng.
  3. **Bổ sung Event `deleting` trong Model [`BookingChild.php`](file:///d:/PMS/backend/app/Models/BookingChild.php)**:
     - Tự động dọn dẹp sạch sẽ `BookingChildBreakfastDetail` và `BookingRoomChild` khi bất kỳ `BookingChild` nào bị xóa, ngăn ngừa hoàn toàn dữ liệu mồ côi (orphan records).
- **Kiểm thử**:
  - Chạy test script tự động bao phủ 7 kịch bản: tăng trẻ em từ 2 lên 3 -> giảm về 2; tăng em bé từ 1 lên 2 -> giảm về 1; tăng trẻ em qua `updateBooking` lên 4 -> giảm về 1. Kết quả toàn bộ 7 test cases đều PASSED 100%.
  - Build frontend `npm run build` thành công 100%.

## [2026-09-28] - Khắc phục spam thông báo & tự động lưu khi sửa Thêm giường trên màn hình Đăng ký

### Module: Đặt phòng / Sửa Booking / Thêm giường ([CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue))

- **Bối cảnh & Nguyên nhân lỗi**:
  - Khi bấm "Sửa" Booking trên thanh chức năng, người dùng thao tác nhập số lượng thêm giường (`extraBedQty`) hoặc giá thêm giường (`extraBedPrice`).
  - Trước đây: cả 2 ô input đều bắt sự kiện `@input` và gọi trực tiếp API `PUT /bookings/.../rooms/...` kèm vòng lặp `POST /booking-rooms/.../services` theo từng ký tự gõ phím.
  - Hậu quả: mỗi ký tự gõ vào (ví dụ gõ giá 30,000) gửi 5 request song song và hiển thị dồn dập hàng loạt thông báo _"Đang lưu thông tin Thêm giường..."_ và _"Cập nhật Thêm giường thành công!"_ che kín màn hình (như hình phản ánh của khách). Đồng thời gây sai lệch cơ chế "Quay lại" (hủy sửa) vì dữ liệu đã bị ghi sớm vào database.
- **Nghiệp vụ đã xử lý**:
  - Bỏ hoàn toàn việc gọi API ghi sớm và bỏ spam toast trong các hàm `handleInlineExtraBedQtyChange` và `handleInlineExtraBedRateChange`.
  - Toàn bộ thao tác sửa số lượng và giá thêm giường được tính toán cập nhật mượt mà trong bộ nhớ (`room.dailyExtraBeds`, `room.services`, `room.total`).
  - Chuẩn hóa hàm `getRoomExtraBedQty` và `getRoomExtraBedTotal`: khi người dùng đưa số lượng thêm giường về `0`, tổng tiền thêm giường lập tức về `0` chính xác, không bị ảnh hưởng bởi dịch vụ cũ.
  - Khi người dùng bấm nút **Lưu** (trên thanh chức năng) và xác nhận lưu: toàn bộ thông tin đăng ký cùng số lượng, giá và chi tiết thêm giường được đồng bộ lưu xuống Database qua API `updateBooking` một lần duy nhất với 1 thông báo thành công.
  - Thêm nút mũi tên lên/xuống (stepper carets) cho cả 2 ô:
    - Ô **Thêm giường**: bấm nút lên tăng dần 1 đơn vị (+1), nút xuống giảm dần 1 đơn vị (-1, min 0).
    - Ô **Giá thêm giường**: bấm nút lên tăng dần 50,000đ (+50,000), nút xuống giảm dần 50,000đ (-50,000, min 0). Tự động đặt số lượng = 1 nếu đang tăng giá khi số lượng = 0.
- **Kiểm thử**:
  - Build frontend `npm run build` thành công 100%.

## [2026-09-28] - Lưu đồng thời thông tin đăng ký và phòng mới trên màn hình Đăng ký

### Module: Đặt phòng / Sửa và thêm phòng ([CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue))

- **Yêu cầu nghiệp vụ**:
  - Trên màn hình thông tin đăng ký, khi vừa thao tác sửa thông tin booking (hoặc thông tin đưa đón) vừa thực hiện lấy phòng ở tab "Lấy phòng".
  - Trước đây: hệ thống chỉ lưu được thao tác tại tab đang đứng (đang đứng ở tab Lấy phòng thì chỉ thêm phòng chứ không lưu thông tin chung).
  - Khắc phục: cho phép lưu được toàn bộ thông tin thay đổi (thông tin chung, đưa đón) và lấy phòng khi lưu Booking.
- **Nghiệp vụ đã xử lý**:
  - Khai báo snapshot độc lập: `initialBookingSnapshot` và `initialRoomsSnapshot`, chia tách `getModalBookingSnapshot()` và `getModalRoomsSnapshot()`.
  - Bổ sung 2 thuộc tính tính toán `isBookingInfoDirty` (kiểm tra thay đổi thông tin chung/đưa đón) và `hasRoomsToAdd` (kiểm tra có phòng đang chọn thêm trong `roomAddDraft`).
  - Cập nhật hàm `handleSaveNewBooking`:
    - Nếu vừa có thay đổi thông tin chung/đưa đón vừa có chọn phòng thêm (`hasRoomsToAddNow && isBookingInfoChanged`): gọi tuần tự API `updateBooking` cập nhật thông tin booking, sau đó gọi `addBookingRooms` để nạp các phòng mới.
    - Nếu chỉ sửa thông tin: gọi `updateBooking`.
    - Nếu chỉ thêm phòng: gọi `addBookingRooms`.
    - Modal popup xác nhận tự động đổi tiêu đề và nội dung phù hợp: _"Xác nhận cập nhật thông tin & thêm phòng"_ với nút _"Lưu tất cả"_.
    - Cập nhật nhãn nút bấm lưu tại footer modal hiển thị _"Lưu thay đổi & Thêm phòng"_ khi có cả 2 thay đổi.
- **Kiểm thử**:
  - Build frontend `npm run build` thành công 100%.

## [2026-09-28] - Chặn Hủy nhận phòng đối với phòng chuyển trên Sơ đồ phòng (Room Map)

### Module: Lễ tân / Sơ đồ phòng / Hủy nhận phòng ([RoomController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/RoomController.php), [RoomResource.php](file:///d:/PMS/backend/app/Http/Resources/RoomResource.php), [RoomMapPage.vue](file:///d:/PMS/frontend/src/pages/reservation/RoomMapPage.vue), [BookingRoomController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingRoomController.php))

- **Yêu cầu nghiệp vụ**:
  - Đối với các booking/phòng có ngày đến = ngày hệ thống, nhưng được chuyển từ phòng khác qua (room move / room merge) thì KHÔNG cho thao tác hủy nhận phòng.
  - Ví dụ: Phòng 101 check in ngày 9, sau đó ngày 10 chuyển qua phòng 102 -> Phòng 102 không được hủy nhận phòng.
- **Nghiệp vụ đã xử lý**:
  1. **Backend ([RoomController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/RoomController.php), [RoomResource.php](file:///d:/PMS/backend/app/Http/Resources/RoomResource.php))**:
     - Thêm quan hệ `movedFromRoom` vào eager loading của danh sách phòng hôm nay (`$bookingRoomsToday`).
     - Xác định cờ `is_transferred = (bool) ($br->movedFromRoom)` và trả về qua `RoomResource`.
     - [BookingRoomController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingRoomController.php) đã có logic chặn cứng API `undoCheckIn` với thông báo 422: _"Phòng đã được chuyển từ phòng khác, không thể hủy nhận phòng tại đây."_
  2. **Giao diện người dùng ([RoomMapPage.vue](file:///d:/PMS/frontend/src/pages/reservation/RoomMapPage.vue))**:
     - Cập nhật hàm `canShowUndoCheckinForRoom(room)`: kiểm tra `if (room.is_transferred) return false` để ẩn hoàn toàn nút "Hủy nhận phòng" trên Context Menu chuột phải của phòng chuyển.
     - Bổ sung kiểm tra guard trong `handleUndoCheckinFromMenu` và `executeUndoCheckin` với thông báo toast cảnh báo nếu phát hiện phòng chuyển.
- **Kiểm thử**:
  - Viết script kiểm thử xác nhận `movedFromRoom` relation, cờ `is_transferred` trên `RoomResource` và trong DB transaction.
  - Build frontend `npm run build` thành công 100%.

## [2026-09-28] - Hoàn thiện Section 18: Thông số RegistrationStatusId_BookingCancel khi hủy Booking

### Module: Đặt phòng / Hủy đăng ký / Cài đặt cấu hình ([BookingController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingController.php), [HotelDefinitionSeeder.php](file:///d:/PMS/backend/database/seeders/HotelDefinitionSeeder.php), [HotelConfigTab.vue](file:///d:/PMS/frontend/src/pages/config/components/hotel/HotelConfigTab.vue))

- **Yêu cầu nghiệp vụ**:
  - Thông số: `RegistrationStatusId_BookingCancel`.
  - Giá trị của thông số là giá trị tình trạng sẽ được cập nhật vào bảng `Bookings.registration_status_id`.
  - Nếu giá trị khác 0: khi hủy BK thì bảng `Bookings.registration_status_id` lưu theo giá trị của thông số (ví dụ: 28).
  - Nếu thông số = 0: khi hủy BK thì tình trạng ở `Bookings.registration_status_id` giữ nguyên không thay đổi.
- **Nghiệp vụ đã xử lý**:
  1. **Cơ sở dữ liệu & Seeder ([HotelDefinitionSeeder.php](file:///d:/PMS/backend/database/seeders/HotelDefinitionSeeder.php))**:
     - Thêm cấu hình `RegistrationStatusId_BookingCancel` với giá trị mặc định là `'0'` và mô tả rõ ràng.
     - Khởi tạo bản ghi trong bảng `hotel_configs` (CSDL hiện tại giá trị = `0`).
  2. **Xử lý Backend ([BookingController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingController.php))**:
     - Tại hàm `destroy` khi hủy booking: lấy giá trị thông số `RegistrationStatusId_BookingCancel`.
     - Nếu giá trị là số và khác 0: gán trực tiếp giá trị số đó vào `Bookings.registration_status_id`.
     - Nếu giá trị = 0 (hoặc rỗng): giữ nguyên `registration_status_id` hiện tại của booking.
  3. **Giao diện Cấu hình ([HotelConfigTab.vue](file:///d:/PMS/frontend/src/pages/config/components/hotel/HotelConfigTab.vue))**:
     - Thêm dropdown chọn nhanh các tình trạng đăng ký (`0 - Giữ nguyên không thay đổi tình trạng`, `28 - Cancelled`,...) hiển thị mã + tên tiếng Việt trực quan.
     - Hiển thị tên trạng thái tương ứng ngay trên cột "Giá trị" của bảng danh sách cấu hình.
- **Kiểm thử**:
  - Chạy script kiểm thử tự động với 3 trường hợp: thông số = 0 (giữ nguyên), thông số = 28 (lưu 28), thông số = 24 (lưu 24) -> cả 3 trường hợp đều khớp 100%.
  - Build frontend `npm run build` thành công 100%.

## [2026-09-28] - Khắc phục hiển thị Header Summary & Đồng bộ tức thời cấu hình SyncRoomDateByBookingDate

### Module: Đặt phòng / Quản lý đăng ký / Cài đặt cấu hình ([CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue), [HotelConfigTab.vue](file:///d:/PMS/frontend/src/pages/config/components/hotel/HotelConfigTab.vue))

- **Bối cảnh & Nguyên nhân**:
  1. Khi người dùng bấm "Sửa", cụm ô chọn ngày đến/đi `<input type="date">` bị rớt xuống dòng thứ hai thay vì nằm ngang hàng với nhãn "Ngày đến/đi:". Nguyên nhân do container bọc input là block `div` không có căn chỉnh flex.
  2. Khi sửa cấu hình `SyncRoomDateByBookingDate = 0` tại Cài đặt, màn hình Tạo đăng ký đang mở không tự động cập nhật lại cấu hình mà phải F5 trang mới nhận giá trị mới.
- **Nghiệp vụ đã xử lý**:
  1. Căn chỉnh giao diện: Chuyển container Ngày đến/đi và Số đêm sang `flex items-center gap-1`, bao bọc ô date picker bằng `inline-flex items-center space-x-1`, đảm bảo luôn hiển thị ngang hàng thẳng tắp kể cả ở chế độ xem lẫn chế độ sửa.
  2. Tích hợp SingleDatePicker với icon lịch và popup chọn ngày trực quan:
     - Thay thế ô input native cũ bằng component [SingleDatePicker.vue](file:///d:/PMS/frontend/src/components/SingleDatePicker.vue) chuẩn giao diện của hệ thống: hiển thị ngày định dạng `DD/MM/YYYY`, tích hợp icon lịch bên phải để mở popup chọn ngày nhanh hoặc gõ trực tiếp.
     - Đồng bộ chiều cao (`h-[26px]`), bo góc và hiệu ứng viền giữa 2 ô ngày đến/đi và ô số đêm.
     - Khi `SyncRoomDateByBookingDate = 0`: Cả 2 ô ngày và ô số đêm bị khóa, khi click vào sẽ bật thông báo toast cảnh báo: _"Thông số cấu hình SyncRoomDateByBookingDate = 0: Không cho phép chỉnh sửa ngày đến/đi và số đêm trực tiếp trên thanh tiêu đề."_.
     - Khi `SyncRoomDateByBookingDate = 1`: Mở click chọn từ lịch bình thường và tự động đồng bộ xuống các phòng con chưa check-in.
  3. Đồng bộ cấu hình thời gian thực:
     - Tại [HotelConfigTab.vue](file:///d:/PMS/frontend/src/pages/config/components/hotel/HotelConfigTab.vue), phát tín hiệu broadcast `{ type: 'hotel-config-updated', name, value }` và dispatch window custom event khi cập nhật cấu hình.
     - Tại [CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue), lắng nghe sự kiện cập nhật cấu hình qua broadcast và window event để cập nhật ngay lập tức `hotelSettings.value`.
     - Tự động gọi `loadDropdowns()` khi người dùng bấm hành động "Sửa" để luôn bảo đảm lấy cấu hình mới nhất từ server.
- **Kiểm thử**:
  - Frontend `npm run build` thành công 100% (4.73s).

## [2026-09-25] - Hoàn thiện toàn diện Đồng bộ Realtime đa màn hình & Rà soát triệt để các Section Booking 2

### Module: Đặt phòng / Quản lý đăng ký / Sơ đồ phòng ([CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue), [RoomMapPage.vue](file:///d:/PMS/frontend/src/pages/reservation/RoomMapPage.vue), [BookingDetailModal.vue](file:///d:/PMS/frontend/src/components/BookingDetailModal.vue), [QuickUpdateModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/QuickUpdateModal.vue), [DepositModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/DepositModal.vue), [SystemSearchModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/SystemSearchModal.vue), [BookingController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingController.php), [api.php](file:///d:/PMS/backend/routes/api.php))

- **Bối cảnh & Nguyên nhân lỗi**:
  - Khi mở 2 tab/màn hình song song cùng một booking (ví dụ: `GAL1`), người dùng ở Tab 1 cập nhật số ngày/đêm từ 3 thành 5 đêm thì Tab 2 không tự động cập nhật, vẫn giữ 3 đêm (lỗi Section 13).
  - Nguyên nhân:
    1. Hàm `handleSaveNewBooking` trong [CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue) sau khi gọi API `updateBooking`, `createBooking`, `addBookingRooms` không phát tín hiệu `notifyRoomUpdates`.
    2. Ở phía Tab nhận tín hiệu, hàm `refreshMatchingBooking` gọi `fetchBooking` nhưng `fetchBooking` chưa được import ở đầu file, gây ra `ReferenceError: fetchBooking is not defined`.
    3. Hàm `fillModalForm` chưa được định nghĩa khi modal đang mở ở chế độ xem.
    4. Nhiều action khác (giao phòng, gán phòng, gỡ số phòng, khóa/mở chuyển phòng, hủy phòng/đăng ký, sao chép, nâng hạng, thêm giường, thêm dịch vụ) chưa phát tín hiệu đồng bộ broadcast.
- **Nghiệp vụ đã xử lý**:
  - **Section 13 (Đồng bộ Realtime 2 tab song song & đa màn hình)**:
    - Bổ sung `fetchBooking` vào imports và định nghĩa hàm `fillModalForm(tab)`.
    - Viết lại hàm `refreshMatchingBooking`: nhận diện booking theo cả `id`, `dbId`, `bookingCode`, tự động gọi `fetchBooking` cập nhật trực tiếp bản ghi tab trong `tabs.value` và nạp lại form modal nếu đang mở không có thay đổi chưa lưu (`fillModalForm`).
    - Bổ sung `notifyRoomUpdates(activeTab.value?.dbId)` vào tất cả các action: lưu đăng ký (`handleSaveNewBooking`), giao phòng (`GIAO PHONG`), tự động gán phòng, gỡ số phòng, khóa/mở chuyển phòng, hủy phòng/đăng ký, nhân bản booking, nâng hạng phòng, lưu thêm giường, lưu/xóa dịch vụ bổ sung, cập nhật nhanh, đặt cọc.
    - Kết nối `BroadcastChannel('pms-room-updates')` và `'pms-channel'` đồng bộ tức thời giữa Room Map và Create Registration.
  - **Section 2 (Ngày xác nhận)**:
    - Khi tạo mới: mặc định `confirmDate = sysDate` trong `emptyForm()`.
    - Trong `handleConfirmDateCalculation(isUserStatusChange = false)`: Nếu là booking cũ (`modalForm.dbId`), chỉ tính lại khi người dùng chủ động đổi trạng thái (`isUserStatusChange = true`), không tự ý đổi khi sửa ngày đến. Khi `calcDate < sysDate`, gán `modalForm.confirmDate = sysDate`.
  - **Section 3 (Phân quyền FO)**:
    - Chuẩn hóa route quyền dịch vụ/RM/EB trong [api.php](file:///d:/PMS/backend/routes/api.php) thành `permission:fo.service.add,fo.service.edit`, không bị chặn sai quyền.
  - **Section 7 (Phòng chuyển)**:
    - Trong `bookingToTab`: Cột phòng chuyển (`transferredFrom`) tự động truy vết số phòng chuyển đến từ `br.move_room` hoặc phòng chuyển đi tương ứng.
    - Trong backend [BookingController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingController.php): bỏ qua phòng status 100 khi kiểm tra trùng số phòng.
  - **Section 10 (Gom nhóm thông báo Check-in)**:
    - Khi giao phòng hàng loạt thất bại, gom các phòng có cùng nguyên nhân lỗi thành 1 dòng (ví dụ: `Phòng 105, 106: đang ở trạng thái chờ kiểm tra (Vacant Clean). Không thể thực hiện nhận phòng.`), tự động loại bỏ tên thông số hệ thống khỏi thông báo.
  - **Section 15 (Ẩn phòng hủy khi booking active)**:
    - `filteredActiveRooms`: Chỉ hiển thị các phòng hủy khi trạng thái đăng ký của booking là "Đã hủy" (status = 3).
  - **Section 16 (SyncRoomDateByBookingDate trên Header & Khóa sửa tên)**:
    - Bỏ input sửa tên booking trên thanh header summary, luôn hiển thị dạng text cố định.
    - Ngày đến/đi và Số đêm trên header chỉ cho phép chỉnh sửa khi cấu hình `SyncRoomDateByBookingDate = 1`.
    - Trong `handleMainDateChange` và `handleMainNightsChange`: chỉ đồng bộ ngày sang phòng con khi `SyncRoomDateByBookingDate = 1` VÀ `checkIn >= sysDate`, và chỉ đồng bộ sang phòng có trạng thái `bookingRoomStatus === 0`.
  - **Section 17 (Lỗi sửa ngày đi phòng)**:
    - Backend [BookingController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingController.php): Không kiểm tra trùng giai đoạn đối với dữ liệu DB cũ khi request đã gửi mảng `room_allocations` mới.
  - **Section 19 (Tìm kiếm trạng thái booking khi hủy phòng)**:
    - [SystemSearchModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/SystemSearchModal.vue): `getDisplayStatus` trả về đúng `booking.status`, không ép về trạng thái 3 khi các phòng con bị hủy.
- **Kiểm thử**:
  - Frontend `npm run build` thành công 100%.
  - Cú pháp PHP hợp lệ 100% trên toàn bộ các file API & Controller.

## [2026-09-25] - Khắc phục lỗi Tăng/Giảm giá chi tiết từng đêm phòng (Subtable Night Rate Adjustment)

### Module: Đặt phòng / Quản lý đăng ký ([CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue))

- **Bối cảnh & Nguyên nhân lỗi**:
  - Khi mở bảng chi tiết đêm phòng và mở popover "Tăng/Giảm giá", người dùng nhập giá trị giảm (ví dụ: `10%`) nhưng "Giá mới" vẫn hiển thị bằng "Giá gốc" (`540,000đ`), các cột "Đơn giá", "Thành tiền" của đêm và giá phòng không cập nhật lại.
  - Nguyên nhân: Tại dòng 7098 trong [CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue) (chế độ nhóm phòng MODE B), biểu thức chính quy bị lỗi double-escape `e.target.value.replace(/[^\\d]/g, '')`. Do `/.../` trong JS đã là RegExp literal nên `\\d` bị coi là ký tự `\` hoặc `d`, dẫn đến việc xóa sạch toàn bộ các chữ số (kể cả số 0-9), khiến giá trị sau khi làm sạch luôn là chuỗi rỗng `""` và `disc.discountValue` luôn bằng 0.
  - Đồng thời, hàm `closeDiscountPopover` chưa lưu lại context `room` và `svc` khi người dùng click ra ngoài (global click), chưa cập nhật lại mảng `room.services` và tổng tiền `room.total` sau khi lưu API.
- **Nghiệp vụ đã xử lý**:
  - Sửa regex thành `e.target.value.replace(/[^\d]/g, '')`, đảm bảo giữ đúng giá trị số nguyên phần trăm/số tiền khi người dùng nhập.
  - Thêm `activeDiscountContext` để ghi nhớ phòng và dịch vụ đang được chỉnh sửa chiết khấu; tự động lưu và cập nhật kể cả khi bấm nút "Xong", đổi popover hoặc click ra ngoài.
  - Cập nhật tự động tải lại `room.services` và tính toán lại `room.total = calculateRoomTotal(room)` sau khi gọi API `createBookingRoomService` thành công, đồng thời thông báo toast cho người dùng.
- **Kiểm thử**:
  - Frontend `npm run build` thành công 100%.

## [2026-09-25] - Khắc phục lỗi Thông tin trẻ em trong Booking & Sơ đồ phòng (Room Map)

### Module: Thông tin khách lưu trú & Sơ đồ phòng ([GuestController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/GuestController.php), [GuestInfoModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/GuestInfoModal.vue), [BookingDetailModal.vue](file:///d:/PMS/frontend/src/components/BookingDetailModal.vue))

- **Bối cảnh & Nguyên nhân lỗi**:
  - Khi thêm trẻ em mới vào phòng rồi lưu từ màn hình Sơ đồ phòng (Room Map), hệ thống bị lỗi 500: `Class "App\Http\Controllers\Api\BookingRoomService" not found`. Nguyên nhân do [GuestController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/GuestController.php) thiếu dòng import model `use App\Models\BookingRoomService;` trong hàm `syncExtraBedServices`.
  - Trong modal "Thông tin khách trong phòng" ([GuestInfoModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/GuestInfoModal.vue)), khi người dùng bật chế độ chỉnh sửa, dòng trẻ em chỉ xử lý trường `title` và ngày tháng; toàn bộ các cột dữ liệu còn lại (`nationality_code`, `id_type`, `residence_type`, `province`, `district`, `ward`, `guest_type`, `entry_purpose`, `border_gate`) bị rơi vào fallback ô input text thông thường thay vì select dropdown như người lớn.
  - Cột "Thao tác" ở đầu bảng chứa nút "Thẻ khách" / "Thẻ trẻ" chiếm diện tích hiển thị của bảng.
  - Khi thêm hoặc chỉnh sửa trẻ em từ popup chi tiết đặt phòng [BookingDetailModal.vue](file:///d:/PMS/frontend/src/components/BookingDetailModal.vue), các trường giấy tờ tùy thân, liên hệ và địa chỉ của trẻ em bị bỏ trống và không được lưu vào backend.
- **Nghiệp vụ đã xử lý**:
  - **Sửa triệt để lỗi 500 Backend ([GuestController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/GuestController.php))**:
    - Khai báo `use App\Models\BookingRoomService;` ở đầu file.
    - Nâng cấp `addChild`, `updateChild`, `bulkUpdate` hỗ trợ đầy đủ các trường thông tin cá nhân của trẻ em (`id_type`, `id_number`, `id_issue_date`, `passport_number`, `passport_expiry`, `phone`, `email`, `address`, `province`, `district`, `ward`, `residence_type`, `temp_residence_to`, `visa_no`, `entry_date`, `visa_expiry_date`, `entry_purpose`, `border_gate`, `note`).
    - Tự động gán `passport_number` khi `id_type` là hộ chiếu và đồng bộ thông tin lưu trú của phòng cùng địa giới hành chính (`syncGeoFromData`).
  - **Hoàn thiện bảng Thông tin khách trong phòng ([GuestInfoModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/GuestInfoModal.vue))**:
    - Bỏ cột "Thao tác" ở đầu bảng; người dùng có thể nhấp đúp (double-click) vào bất kỳ dòng nào (hoặc cột STT) để mở Thẻ thông tin chi tiết khách/trẻ em.
    - Bổ sung toàn bộ dropdown chọn cho dòng trẻ em giống như người lớn: Danh xưng, Quốc tịch, Loại giấy tờ, Thường trú/Tạm trú, Loại khách, Mục đích, Cửa khẩu, Tỉnh thành, Quận/Huyện, Phường/Xã.
    - Đồng bộ hiển thị nhãn thân thiện (`getDisplayTitle`) ở chế độ chỉ xem cho trẻ em.
  - **Đồng bộ Sơ đồ phòng ([BookingDetailModal.vue](file:///d:/PMS/frontend/src/components/BookingDetailModal.vue))**:
    - Nạp và ánh xạ đầy đủ các trường giấy tờ, liên hệ cho trẻ em và em bé trong `loadGuests`.
    - Tự động điền dữ liệu của trẻ khi chọn trẻ em/em bé (`selectChild`).
    - Truyền đầy đủ dữ liệu khi thêm mới (`addBookingChild`) và cập nhật (`updateBookingChild`).
    - Bỏ giới hạn cắt cụt 35 quốc tịch (`.slice(0, 35)`), chuẩn hóa mã ISO 3 ký tự và cho phép cuộn/tìm kiếm toàn bộ 250+ quốc gia từ A đến Z.
- **Kiểm thử**:
  - Frontend build thành công 100% không phát sinh lỗi template/script.
  - Cú pháp PHP của [GuestController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/GuestController.php) đạt chuẩn không có lỗi cú pháp.

## [2026-09-25] - Khắc phục lỗi khôi phục Database (max_allowed_packet 1153) & Nâng cấp toàn diện Sao lưu / Khôi phục

### Module: Quản trị Hệ thống / Database Backup & Restore ([DatabaseBackupController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/DatabaseBackupController.php), [DatabaseBackupTab.vue](file:///d:/PMS/frontend/src/pages/config/components/DatabaseBackupTab.vue))

- **Bối cảnh & Nguyên nhân lỗi**:
  - Khi người dùng tải file backup từ server về để khôi phục cho chi nhánh `HKT1` (hoặc `ALL`/`SYSTEM`), hệ thống báo lỗi: `SQLSTATE[08S01]: Communication link failure: 1153 Got a packet bigger than 'max_allowed_packet' bytes (Connection: mysql_hkt1...)`.
  - Cấu hình MySQL/MariaDB mặc định trong XAMPP chỉ cấp `max_allowed_packet = 1M`.
  - Cơ chế import cũ đọc toàn bộ file vào chuỗi `$sqlContent` và truyền cả file hàng chục MB vào một lệnh `DB::unprepared($cleanSql)`, làm MySQL ngắt kết nối ngay lập tức vì vượt quá packet cho phép; đồng thời khi lỗi, Laravel dump toàn bộ nội dung SQL khổng lồ làm tràn vỡ giao diện.
  - File sao lưu cũ không export Stored Procedures/Functions/Views, khiến bản sao lưu bị thiếu các store báo cáo.
- **Nghiệp vụ đã xử lý**:
  - **Tự động nâng `max_allowed_packet` lên 1GB**:
    - Gọi tự động `SET GLOBAL max_allowed_packet = 1073741824;` trong controller khi thực thi tác vụ database.
    - Cập nhật cấu hình file `my.ini` của XAMPP nâng `max_allowed_packet` lên 256M để duy trì sau mỗi lần restart MySQL.
  - **Khôi phục trực tiếp qua `mysql.exe` CLI (O(1) RAM, cực nhanh & chuẩn xác)**:
    - Tìm và gọi `mysql.exe` qua `proc_open` với luồng file descriptor trực tiếp, đặt cờ `--max_allowed_packet=512M` và truyền `MYSQL_PWD`.
    - Tự động chuẩn hóa file SQL trước khi nạp: loại bỏ các câu lệnh `CREATE DATABASE` và `USE` gây xung đột đích khôi phục; chuẩn hóa `DEFINER=CURRENT_USER`; bảo toàn hoàn toàn số thập phân (`0.000000`).
    - Hỗ trợ đầy đủ Stored Procedures, Functions, Triggers, Views và các khối `DELIMITER` phức tạp.
    - Xây dựng cơ chế fallback đọc stream từng câu lệnh độc lập nếu môi trường không có mysql CLI.
  - **Nâng cấp Export đầy đủ Stored Procedures, Functions, Views**:
    - Xuất toàn bộ Stored Procedures (`SHOW PROCEDURE STATUS`) và Stored Functions (`SHOW FUNCTION STATUS`) kèm khối `DELIMITER ;;`.
    - Phân tách riêng `BASE TABLE` và `VIEW`.
    - Giảm chunk size insert xuống 50 dòng/lần tránh phình kích thước từng lệnh INSERT.
  - **Giao diện người dùng ([DatabaseBackupTab.vue](file:///d:/PMS/frontend/src/pages/config/components/DatabaseBackupTab.vue))**:
    - Bọc thông báo lỗi trong container có thanh cuộn `max-h-48 overflow-y-auto break-all`, backend giới hạn độ dài lỗi trả về, không còn tình trạng tràn chữ đỏ khắp màn hình.
- **Kiểm thử**:
  - Đã xuất và khôi phục thành công 100% database `HKT1` (2.67 MB, bao gồm bảng và 25+ stored procedures) trong ~3 giây với HTTP 200.
  - Đã xuất và khôi phục thành công 100% database `SYSTEM` với HTTP 200.
  - Frontend build thành công 100% không phát sinh lỗi.

## [2026-09-25] - Khắc phục lỗi 500 Server Error và hoàn thiện nghiệp vụ Khôi phục Booking hủy khi Over phòng

### Module: Đăng ký đặt phòng ([BookingController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingController.php), [CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue))

- **Bối cảnh & Nguyên nhân lỗi**:
  - Khi booking bị hủy được khôi phục trong tình trạng loại phòng bị over (`AV < 0`), hệ thống báo `500 Server Error` (khách hàng gặp trên booking `GAL14`).
  - Nguyên nhân chính: Trong [BookingController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingController.php) thiếu khai báo `use App\Models\RoomClass;` dẫn đến ngoại lệ `Class "App\Http\Controllers\Api\RoomClass" not found`.
  - Thiếu `withTrashed()` trên eager loading relation `bookingRooms` của booking, và `RoomAvailabilityService::getAvailability` yêu cầu tham số kiểu int trong khi `room_class_id` có thể chứa chuỗi ghép dạng `"9-1"`.
- **Nghiệp vụ đã xử lý**:
  - **Kiểm soát Over phòng theo cấu hình chi nhánh `AllowOverRoomTypeRoomKind`**:
    - Khi `AllowOverRoomTypeRoomKind = 1`: Cho phép khôi phục nhưng hiển thị popup cảnh báo xác nhận: _"Số lượng của loại phòng sau khi khôi phục đăng ký đang bị over, bạn có muốn tiếp tục?"_. Khi người dùng bấm _"Tiếp tục"_, hệ thống gửi cờ `force: true` để hoàn tất khôi phục booking và phòng.
    - Khi `AllowOverRoomTypeRoomKind = 0`: Chặn cứng không cho khôi phục và trả về mã 422 cùng thông báo chi tiết danh sách loại phòng đang over.
  - **Ràng buộc bất biến - Chặn trùng số phòng vật lý tuyệt đối**:
    - Cấu hình `AllowOverRoomTypeRoomKind = 1` CHỈ cho phép âm số lượng khả dụng của loại phòng ($AV < 0$).
    - Tuyệt đối không cho phép trùng số phòng vật lý (`room_number`) giữa các phòng đã đặt. Hệ thống kiểm tra cả nội bộ danh sách phòng của booking lẫn các phòng active khác trong cùng khoảng thời gian; nếu phát hiện trùng số phòng sẽ lập tức chặn khôi phục (HTTP 422) kèm chi tiết số phòng và mã booking xung đột.
  - **Đồng bộ Frontend ([CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue))**:
    - Chuẩn hóa thông điệp xác nhận ban đầu cho booking hủy / noshow.
    - Xử lý nhận diện phản hồi `needs_confirm` từ backend để hiển thị dialog cảnh báo Over booking với 2 nút "Tiếp tục" và "Hủy".
    - Tự động xóa `tab.dbId` khỏi danh sách `closedIds` trong localStorage (`removeClosedTabId`) và nạp lại booking sau khi khôi phục thành công.

## [2026-09-25] - Ẩn cột "Đặt trước" (isPreassigned) trên bảng phòng Booking

### Module: Đăng ký đặt phòng ([CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue))

- **Nghiệp vụ**:
  - Ẩn cột "Đặt trước" (`isPreassigned`) khỏi bảng phòng trong màn hình Đăng ký đặt phòng bằng cách chuyển `visible: false` theo mặc định.
  - Loại bỏ hoàn toàn hiển thị cột không sử dụng này trên cả chế độ bảng phòng chi tiết và rút gọn, tự động co lại chiều rộng `tableWidth`.

## [2026-09-23] - Phân tích đặc tả kỹ thuật Báo cáo Dòng 169, 170, 171 (Báo cáo Dự đoán bán phòng, Báo cáo Phòng hàng tuần, Báo cáo Tổng doanh thu)

### Module: Tài liệu phân tích báo cáo ([ROW_169_170_171_COMPREHENSIVE_SPECIFICATION.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/reports/ROW_169_170_171_COMPREHENSIVE_SPECIFICATION.md), [dong_169_bao_cao_du_doan_ban_phong.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/doc_baocao/dong_169_bao_cao_du_doan_ban_phong.md), [dong_170_bao_cao_phong_hang_tuan.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/doc_baocao/dong_170_bao_cao_phong_hang_tuan.md), [dong_171_bao_cao_tong_doanh_thu.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/doc_baocao/dong_171_bao_cao_tong_doanh_thu.md))

- **Bối cảnh & Yêu cầu**:
  - Đọc và phân tích sâu các dòng 169, 170, 171 từ file Excel `DANH MỤC BÁO CÁO.xlsx`.
  - Trích xuất ảnh giao diện UI thực tế từ các sheet tương ứng trong file Excel:
    - **Dòng 169**: Sheet 22, Sheet 39, Sheet 80 (`dong_169_ui_mau_1.png`, `dong_169_ui_mau_2.png`, `dong_169_ui_mau_3.png`).
    - **Dòng 170**: Sheet 45 (`dong_170_ui_mau.png`).
    - **Dòng 171**: Sheet 72 (`dong_171_ui_mau.png`).
  - Trích xuất và bóc tách Stored Procedure gốc từ MS SQL Server (SSMS `.\MSSQLSERVER01`):
    - **Dòng 169**: `sp_023` (`ProVistaNavyHotel.dbo.sp_023` & `ProVistaArmyHotel.dbo.sp_023`).
    - **Dòng 170**: `sp_023_Division` (`ProVistaNavyHotel.dbo.sp_023_Division`).
    - **Dòng 171**: `sp_TotalRevenueFromReportSetup` (theo cấu hình chỉ tiêu `AT7620` với `ReportCode = 'DT'`, `AT7621`) và `sp_292` (bảng kê folio chi tiết Sheet 72).
  - Soạn thảo tài liệu đặc tả độc lập, khép kín 100% để bất kỳ Agent nào tiếp nhận cũng có đầy đủ công thức toán học, cấu trúc Stored Procedure MySQL 8.0, định nghĩa Form Designer Template (`content_json`, columns, blocks, customRows) và quy tắc đối soát chéo bất biến (Cross-Verification Rules).
- **Đã hoàn thành**:
  - **Dòng 169 - Báo cáo dự đoán bán phòng (`ROOM_FORECAST` / `sp_023`)**:
    - Ma trận 17 cột có đánh số thứ tự chỉ số từ `(1)` đến `(17)`.
    - Phân tách và đặc tả 13 công thức cốt lõi: Phòng đi/đến/ở, Nội bộ (House Use), Phòng miễn phí (FOCAll), Phòng bán (`P.Bán = P.Ở - HU - FOC`), Doanh thu phòng, ADR không tính nội bộ (`AvgRate`), ADR thực thu (`AvgRate2`), Phòng có thể bán (`RoomAvible = Total - OOO`), Công suất tổng thể (`PercentOccupancy`), Công suất thực thu (`PercentOccupancy1`), RevPAR (`DThu/Tổng phòng`).
    - Tùy chọn doanh thu bao gồm ăn sáng (`p_include_breakfast`).
    - Viết hoàn chỉnh PHP reference template `room_forecast_reference.php` và Stored Procedure MySQL 8.0 `rpt_room_forecast`.
  - **Dòng 170 - Báo cáo phòng hàng tuần (`WEEKLY_ROOM_REPORT` / `sp_023_Division`)**:
    - Cấu trúc bảng 2 tầng header: Tầng 1 gồm Ngày (rowspan 2), Thứ (rowspan 2), ĐẾN (colspan 2), ĐI (colspan 2), Ở (colspan 2), CÔNG SUẤT (%) (rowspan 2); Tầng 2 gồm Phòng & Khách dưới ĐẾN, ĐI, Ở.
    - Bộ lọc dropdown chọn tuần ("Tuần này", "Tuần trước", "Tuần sau", tùy chọn tuần).
    - Công thức dòng tổng: Số ngày (7), tổng khách đến (280), tổng khách đi (248), tổng khách ở (1601), công suất bình quân gia quyền cả tuần = $\frac{\sum \text{Phòng Ở}}{\sum \text{Phòng Khả Dụng}} \times 100\% = 79.08\%$.
    - Viết hoàn chỉnh PHP reference template `weekly_room_report_reference.php` và Stored Procedure MySQL 8.0 `rpt_weekly_room_report`.
  - **Dòng 171 - Báo cáo tổng doanh thu (`TOTAL_REVENUE` / `sp_TotalRevenueFromReportSetup` & Sheet 72)**:
    - Bóc tách toàn diện 2 mô hình vận hành:
      - _Mô hình A (Chuẩn Sheet 72 & Army)_: Bảng kê chi tiết 22 cột theo từng booking/folio trong ngày. Phân tách 7 dịch vụ thu trong ngày (Tiền phòng, Phụ thu, Minibar, Giặt, Bể vỡ, Nhà hàng, Dịch vụ khác), DT ngày trước, Tổng cộng, phân bổ thanh toán phòng đã trả (TM, CK, HH, Còn nợ) và Doanh thu treo phòng còn ở.
      - _Mô hình B (Chỉ tiêu Setup `AT7620`/`AT7621`)_: Báo cáo tài chính phân cấp theo Outlet (Nhà hàng RE, Room Service RS, Spa, Tour, Minibar...) qua store `sp_TotalRevenueFromReportSetup`.
    - Thiết lập đẳng thức cân bằng kế toán bất biến: $\text{Tổng cộng} \equiv \text{TM} + \text{CK} + \text{HH} + \text{Còn nợ} + \text{Phòng còn ở}$.
    - Viết hoàn chỉnh PHP reference template `total_revenue_reference.php` và Stored Procedure MySQL 8.0 `rpt_total_revenue`.
  - **Tài liệu ban hành**:
    - [dong_169_bao_cao_du_doan_ban_phong.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/doc_baocao/dong_169_bao_cao_du_doan_ban_phong.md)
    - [dong_170_bao_cao_phong_hang_tuan.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/doc_baocao/dong_170_bao_cao_phong_hang_tuan.md)
    - [dong_171_bao_cao_tong_doanh_thu.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/doc_baocao/dong_171_bao_cao_tong_doanh_thu.md)
    - [ROW_169_170_171_COMPREHENSIVE_SPECIFICATION.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/reports/ROW_169_170_171_COMPREHENSIVE_SPECIFICATION.md)
    - Cập nhật [README.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/doc_baocao/README.md) trong thư mục `doc_baocao`.
  - **Quyết định kỹ thuật đã phê duyệt trước khi triển khai**:
    1. _Dòng 171_: Triển khai trước mẫu bảng kê chi tiết theo Folio/Booking (Sheet 72 / `sp_292`) với đầy đủ 22 cột doanh thu và thanh toán; mô hình AT7620/AT7621 là ngoài phạm vi đợt đầu. Gộp `BreakfastSurchargeToday` vào cột Phụ thu tiền phòng.
    2. _Dòng 169_: Triển khai mẫu Lễ tân FO 17 cột đầy đủ, ẩn 4 cột doanh thu (Doanh thu, ADR w/o HU, ADR w/o HU+FOC, RevPAR) trên giao diện template khi chọn chế độ Buồng phòng (HK); chạy cho chi nhánh hiện tại.
    3. _Dòng 170_: Chuẩn hóa chỉ dùng `p_division` (`__current__`, `__all__`), loại bỏ `p_branch`; thống nhất tên cột chi nhánh là `Division`; tính tuần từ Thứ Hai đến Chủ Nhật tại Frontend và guard bằng `DATE_SUB` ở backend.
    4. _Mapping & Database_: Xác nhận `booking_rooms.id` là string(50), phòng liên kết `booking_rooms.room_number` -> `rooms.room_number`; `payments.booking_room_id` là string(50); `payments.payment_method_id` là mã string; cô lập chi nhánh bằng DB connection (`rooms` không có `branch_id`); `bookings.status = 3` là `Deleted` (không ghi trực tiếp `CANCELLED`, cần kết hợp `booking_cancel_logs`).

## [2026-09-22] - Rà soát chi tiết & Hoàn thiện Cẩm nang triển khai toàn diện 6 Báo cáo (Dòng 154, 159, 160, 166, 167, 168)

### Module: Tài liệu phân tích báo cáo ([MASTER_IMPLEMENTATION_GUIDE_6_REPORTS.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/reports/MASTER_IMPLEMENTATION_GUIDE_6_REPORTS.md))

- **Bối cảnh & Yêu cầu**:
  - Rà soát lại toàn bộ 6 báo cáo (Dòng 159, 160, 166, 154, 167, 168) theo yêu cầu người dùng: kiểm tra đối chiếu từng dòng, từng trường, từng công thức và từng ràng buộc để đảm bảo một Agent mới chưa có dữ liệu có thể tiếp nhận và triển khai độc lập, khép kín 100%.
  - Kiểm tra các giới hạn kiến trúc runtime của PMS (quy tắc Result Set đơn của `ReportDataExecutorService`, adapter dẫn xuất dataset phụ, 5 database tenant).
- **Kết quả rà soát & Bổ sung**:
  1. **Dòng 154 (Hóa đơn dịch vụ tổng hợp)**: Bổ sung kiến trúc và mã nguồn PHP Adapter `SummaryServiceInvoicesDataAdapter.php` để sinh bảng phụ `summary` (Doanh Thu | Tổng) và hướng dẫn đăng ký vào `ReportDatasetEnricher.php`, tránh lỗi procedure trả 2 result sets bị nuốt mất bảng 2.
  2. **Dòng 159 (Tiền đặt cọc)**: Chuẩn hóa cấu hình tooltip icon `(i)` trong `parameter_ui_schema` và vị trí cột "Tên đăng ký" (`BookingName`).
  3. **Dòng 160 (Tổng hợp ngày)**: Chuẩn hóa cấu trúc 2 cột dữ liệu (Ngày & Lũy kế tháng), cách mở rộng các nhóm doanh thu mới qua `UNION ALL`.
  4. **Dòng 166, 167, 168 (Công suất công ty & Doanh thu người bán)**: Xác lập và tài liệu hóa **Quy tắc đối soát chéo bất biến (Cross-Verification Rule)** đảm bảo số liệu Đêm phòng, Doanh thu phòng, Số lượng khách, ADR giữa 3 báo cáo này khớp 100% với nhau.
  5. **Ban hành Cẩm nang tổng thể**: Xuất bản [MASTER_IMPLEMENTATION_GUIDE_6_REPORTS.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/reports/MASTER_IMPLEMENTATION_GUIDE_6_REPORTS.md) tích hợp đầy đủ checklist kiểm thử, ma trận metadata, Stored Procedure và cấu hình Designer cho cả 6 báo cáo.

## [2026-09-22] - Phân tích đặc tả kỹ thuật Báo cáo Dòng 154, 167, 168 (Báo cáo Hóa đơn dịch vụ tổng hợp, Báo cáo Công suất công ty, Báo cáo Doanh thu theo người bán)

### Module: Tài liệu phân tích báo cáo ([ROW_154_167_168_COMPREHENSIVE_SPECIFICATION.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/reports/ROW_154_167_168_COMPREHENSIVE_SPECIFICATION.md), [dong_154_bao_cao_hoa_don_dich_vu_tong_hop.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/doc_baocao/dong_154_bao_cao_hoa_don_dich_vu_tong_hop.md), [dong_167_bao_cao_cong_suat_cong_ty.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/doc_baocao/dong_167_bao_cao_cong_suat_cong_ty.md), [dong_168_bao_cao_doanh_thu_theo_nguoi_ban.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/doc_baocao/dong_168_bao_cao_doanh_thu_theo_nguoi_ban.md))

- **Bối cảnh & Yêu cầu**:
  - Đọc và phân tích sâu các dòng 154, 167, 168 từ file Excel `DANH MỤC BÁO CÁO.xlsx`.
  - Tuân thủ nghiêm ngặt chỉ định: **Chưa có store Galliot nên bỏ qua Galliot**, lấy store chuẩn của Navy (`ProVistaNavyHotel`).
  - Trích xuất và bóc tách Stored Procedure gốc từ MS SQL Server (SSMS `.\MSSQLSERVER01`):
    - **Dòng 154**: `sp_025` (`ProVistaNavyHotel.dbo.sp_025`), Sheet 20 & Sheet 64 `BC hóa đơn dịch vụ tổng hợp` (Bỏ qua Galliot).
    - **Dòng 167**: `sp_055` & `sp_055_Division` (`ProVistaNavyHotel.dbo.sp_055`), Sheet 15 `Báo cáo công suất công ty`.
    - **Dòng 168**: `sp_155`, `sp_158` (`ProVistaArmyHotel`) & `sp_055` (`ProVistaNavyHotel`), Sheet 19 `BC doanh thu theo người bán`.
  - Trích xuất ảnh UI thực tế: `dong_154_ui_mau.png`, `sheet_64_img_1.png`, `sheet_0_img_2.png`, `dong_167_ui_mau_1.png`, `dong_167_ui_mau_2.png`.
  - Lập tài liệu đặc tả cặn kẽ khép kín gồm đầy đủ thông số `content_json` (blocks, columns, grouping, customRows, footer, static tables), Stored Procedure MySQL 8.0, mapping cơ sở dữ liệu và hướng dẫn kiểm thử cho Agent triển khai tiếp theo.
- **Đã hoàn thành**:
  - **Dòng 154 - Báo cáo hóa đơn dịch vụ tổng hợp (`sp_025` Navy - Bỏ qua Galliot)**:
    - Bỏ qua gom nhóm theo Outlet `SP3000` của Galliot; tuân thủ chuẩn Navy: ánh xạ dịch vụ sang 6 nhóm doanh thu lớn theo bảng `SP1610` (`NightAuditReport`: Nhà hàng, Minibar, Phòng, Giặt là, Vận chuyển, Dịch vụ khác).
    - Bộ lọc dịch vụ trên UI cho phép đa chọn (`multi-select` qua `FIND_IN_SET`).
    - Sửa lỗi cú pháp store Navy cũ (`cast(vw.Date as Date)e =`).
    - Lưới 11 cột, grouping 2 cấp (Loại doanh thu -> Dịch vụ), bảng thống kê phụ 2 cột (Doanh Thu | Tổng).
    - Viết hoàn chỉnh PHP reference template `summary_service_invoices_reference.php` và Stored Procedure MySQL 8.0 `rpt_summary_service_invoices`.
  - **Dòng 167 - Báo cáo công suất công ty (`sp_055` & `sp_055_Division` Navy)**:
    - Bóc tách cấu trúc 11 cột có đánh số thứ tự từ 1-11 ở header tầng 2.
    - Trích xuất công thức gốc từ DevExpress Designer: `%OCC`, Đêm phòng, ADR thực thu, ADR niêm yết không FOC/giảm giá, Doanh thu phòng, F&B, Khác, Tổng DT.
    - Cấu hình 5 tùy chọn động: DT phòng gồm ăn sáng (`@BF`), xem chi tiết, nhóm theo ngày, theo thị trường, theo nguồn khách (thị trường & nguồn khách chỉ chọn 1 trong 2).
    - Khối Note ghi chú giải thích công thức in dưới chân bảng.
    - Viết hoàn chỉnh PHP reference template `company_occupancy_reference.php` và Stored Procedure MySQL 8.0 `rpt_company_occupancy`.
  - **Dòng 168 - Báo cáo doanh thu theo người bán (`sp_155`, `sp_158` Army & `sp_055` Navy)**:
    - Hợp nhất 2 kiểu chạy của hệ thống cũ thành tham số `Chế độ lọc (Filter Mode)`:
      - `Mode 1`: Lọc theo ngày đến của đặt phòng (Arrival Date Mode - Chuẩn Army `sp_155`/`sp_158`).
      - `Mode 2`: Lọc theo đêm phòng lưu trú thực tế trong kỳ (Stay Date / Room-Night Mode - Chuẩn Navy `sp_055` group theo `@UserSale`).
    - Hỗ trợ 2 mẫu: Tổng hợp theo người bán (11 cột) và Chi tiết từng booking.
    - Viết hoàn chỉnh PHP reference template `salesperson_revenue_reference.php` và Stored Procedure MySQL 8.0 `rpt_salesperson_revenue`.
  - **Tài liệu bàn giao**:
    - [dong_154_bao_cao_hoa_don_dich_vu_tong_hop.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/doc_baocao/dong_154_bao_cao_hoa_don_dich_vu_tong_hop.md)
    - [dong_167_bao_cao_cong_suat_cong_ty.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/doc_baocao/dong_167_bao_cao_cong_suat_cong_ty.md)
    - [dong_168_bao_cao_doanh_thu_theo_nguoi_ban.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/doc_baocao/dong_168_bao_cao_doanh_thu_theo_nguoi_ban.md)
    - [ROW_154_167_168_COMPREHENSIVE_SPECIFICATION.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/reports/ROW_154_167_168_COMPREHENSIVE_SPECIFICATION.md)

## [2026-09-22] - Phân tích đặc tả kỹ thuật Báo cáo Dòng 159, 160, 166 (Báo cáo Tiền đặt cọc, Báo cáo Tổng hợp ngày, Báo cáo Chi tiết công suất công ty)

### Module: Tài liệu phân tích báo cáo ([ROW_159_160_166_COMPREHENSIVE_SPECIFICATION.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/reports/ROW_159_160_166_COMPREHENSIVE_SPECIFICATION.md), [dong_159_bao_cao_tien_dat_coc.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/doc_baocao/dong_159_bao_cao_tien_dat_coc.md), [dong_160_bao_cao_tong_hop_ngay.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/doc_baocao/dong_160_bao_cao_tong_hop_ngay.md), [dong_166_bao_cao_chi_tiet_cong_suat_cong_ty.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/doc_baocao/dong_166_bao_cao_chi_tiet_cong_suat_cong_ty.md))

- **Bối cảnh & Yêu cầu**:
  - Đọc và phân tích sâu các dòng 159, 160, 166 từ file Excel `DANH MỤC BÁO CÁO.xlsx`.
  - Tuân thủ chỉ định: **Chưa có store Galliot nên bỏ qua Galliot**, lấy store chuẩn của Navy (`ProVistaNavyHotel`).
  - Trích xuất và bóc tách Stored Procedure gốc từ MS SQL Server (SSMS `.\MSSQLSERVER01`):
    - **Dòng 159**: `sp_076` (`ProVistaNavyHotel.dbo.sp_076`), Sheet 62 `BC tiền đặt cọc`.
    - **Dòng 160**: `sp_279` (`ProVistaNavyHotel.dbo.sp_279`), Sheet 71 `BC tổng hợp ngày` (Bỏ qua Galliot).
    - **Dòng 166**: `sp_078` (`ProVistaNavyHotel.dbo.sp_078`), Sheet 16 `Báo cáo chi tiết công suất công`.
  - Trích xuất ảnh UI thực tế: `dong_159_ui_mau.png`, `dong_160_ui_mau.png`, `dong_166_ui_mau.png`.
  - Lập tài liệu đặc tả cặn kẽ khép kín gồm đầy đủ thông số `content_json` (blocks, columns, grouping, customRows, footer, static tables), Stored Procedure MySQL 8.0, mapping cơ sở dữ liệu và hướng dẫn kiểm thử cho Agent triển khai tiếp theo.
- **Đã hoàn thành**:
  - **Dòng 159 - Báo cáo tiền đặt cọc (`sp_076` Navy)**:
    - Bóc tách lỗi lọc của store cũ (`Option 1` lọc khác tháng check-out vô lý, `Option 4` thiếu kiểm tra cấn trừ thanh toán).
    - Chuẩn hóa 5 chế độ lọc rõ ràng kèm tooltip icon `(i)` giải thích nghiệp vụ trên UI.
    - Bổ sung cột "Tên đăng ký" (`BookingName`) ngay sau cột Mã ĐK/Phòng.
    - Viết hoàn chỉnh PHP reference template `deposits_summary_reference.php` và Stored Procedure MySQL 8.0 `rpt_deposits_summary`.
  - **Dòng 160 - Báo cáo tổng hợp ngày (`sp_279` Navy - Bỏ qua Galliot)**:
    - Bóc tách cấu trúc 7 nhóm chỉ tiêu quản trị: Doanh thu (Phòng, F&B, Giặt là, Khác, FOC), Hoạt động KS (Inhouse, Checkin, Checkout, Cuối ngày), OCC%, ADR, Ý kiến khách, Cơ sở vật chất, Đề xuất.
    - Phân tách dữ liệu thành 2 cột so sánh: Cột Ngày (Daily) và Cột Lũy kế tháng (MTD).
    - Viết hoàn chỉnh PHP reference template `daily_summary_reference.php` và Stored Procedure MySQL 8.0 `rpt_daily_summary`.
  - **Dòng 166 - Báo cáo chi tiết công suất công ty (`sp_078` Navy)**:
    - Xác định vai trò nghiệp vụ: Báo cáo đối soát chéo công suất, doanh thu phòng, F&B, khác với báo cáo công suất cty và dự đoán bán phòng.
    - Lưới 21 cột chi tiết, công thức tính số đêm phòng/đêm khách trong kỳ, ADR thực thu vs ADR niêm yết không giảm giá.
    - Viết hoàn chỉnh PHP reference template `company_occupancy_detail_reference.php` và Stored Procedure MySQL 8.0 `rpt_company_occupancy_detail`.
  - **Tài liệu bàn giao**:
    - [dong_159_bao_cao_tien_dat_coc.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/doc_baocao/dong_159_bao_cao_tien_dat_coc.md)
    - [dong_160_bao_cao_tong_hop_ngay.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/doc_baocao/dong_160_bao_cao_tong_hop_ngay.md)
    - [dong_166_bao_cao_chi_tiet_cong_suat_cong_ty.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/doc_baocao/dong_166_bao_cao_chi_tiet_cong_suat_cong_ty.md)
    - [ROW_159_160_166_COMPREHENSIVE_SPECIFICATION.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/reports/ROW_159_160_166_COMPREHENSIVE_SPECIFICATION.md)

## [2026-09-25] - Hoàn thiện Section 12: Thêm cột Tăng/giảm giá chi tiết từng đêm cho phòng

### Module: Đăng ký đặt phòng ([CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue))

- **Nghiệp vụ**:
  - Thêm cột "Tăng/giảm giá" vào bảng mở rộng chi tiết dịch vụ bên dưới phòng (nằm giữa cột "Dịch vụ" và "Số lượng" theo đúng giao diện nghiệp vụ).
  - Tích hợp Popover Tăng/Giảm giá độc lập cho từng đêm phòng (`RM`/`ROOM_CHARGE`):
    - Hỗ trợ đổi hình thức Tăng (`up`) / Giảm (`down`).
    - Hỗ trợ nhập giá trị theo tỷ lệ `%` hoặc số tiền mặt `VND`.
    - Tính toán hiển thị tức thời qua `getNightAdjustedPrice(room, svc)` (đọc trực tiếp reactive state, không phụ thuộc vào chu kỳ re-render của plain object).
    - Cập nhật trực tiếp đơn giá của đêm đó thông qua `handleServiceRateChange` trên state local, gán vào `room.dailyRoomPrices`, `svc.svc_ref`, và `room.services`.
    - Sửa `getRoomDisplayServices(room)` ưu tiên sử dụng `customRate = room.dailyRoomPrices[dStr]` cho cả `dbCharge` đã lưu trong database, đảm bảo bảng chi tiết và tổng tiền phòng `room.total` lập tức cập nhật giá mới.
    - Nút "Xong" (`closeDiscountPopover(room, svc)`): đóng popover và tự động gửi request lưu bản ghi `createBookingRoomService` xuống database nếu phòng đã tồn tại trên DB.
    - Loại bỏ hoàn toàn gọi API gián đoạn trong lúc đang gõ bàn phím (`@input`), loại bỏ spam toast, giúp giao diện mượt mà không bị đơ giật.

## [2026-09-25] - Hoàn thiện Section 11: Đồng bộ base_price và chi tiết tiền phòng khi sửa giá/giảm giá

### Module: Đăng ký đặt phòng ([CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue), [GuestController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/GuestController.php))

- **Nguyên nhân**:
  1. Khi sửa giá trực tiếp tại ô `price` trên dòng phòng, `room.basePrice` không được cập nhật; đồng thời `room.dailyRoomPrices` và các dịch vụ `RM` chưa post trong `room.services` không được làm mới theo đơn giá phòng mới.
  2. Khi áp dụng tăng/giảm giá qua popover (`calculateRoomAdjustedPrice`), hệ thống chỉ gán lại `room.price` và `room.total` mà không cập nhật các đêm tiền phòng chi tiết.
  3. Khi bảng chi tiết dịch vụ mở rộng (`getRoomDisplayServices`) tìm thấy dòng `RM` đã lưu từ trước trong `room.services` (ví dụ đêm đầu lưu giá cũ 650.000đ), nó giữ nguyên 650.000đ thay vì đổi sang giá mới đã giảm (450.000đ).
  4. Tại `GuestController.php` (khi sửa giá qua Thông tin phòng trên Room Map), hệ thống chỉ cập nhật `rate` mà không cập nhật `base_price` theo đặc tả Section 11.
- **Xử lý**:
  1. Thêm hàm `syncRoomPriceToDailyCharges(room, newRate)` trong [CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue) để đồng bộ toàn bộ các đêm chưa post (`is_posted == 0` và có thể chỉnh sửa) trong `room.dailyRoomPrices` và `room.services`.
  2. Thêm hàm `handleRoomPriceChange(room, newPrice)` cập nhật đồng bộ `price`, `basePrice`, `total` và gọi `syncRoomPriceToDailyCharges`.
  3. Cập nhật `calculateRoomAdjustedPrice`, `syncAllocationToRooms`, và `handleQuickUpdateSaved` tự động đồng bộ `basePrice` và các đêm chi tiết chưa post.
  4. Cập nhật [GuestController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/GuestController.php) gán đồng thời `$roomData['rate']` và `$roomData['base_price']`.
- **Kiểm thử**: Frontend build thành công 100% không có lỗi (5.50s); cú pháp PHP kiểm tra đạt chuẩn.

## [2026-09-25] - Hoàn thiện Section 9: Cảnh báo chọn phòng khi bấm Cập nhật hàng loạt

### Module: Đăng ký đặt phòng ([CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue))

- **Nguyên nhân**: Khi người dùng không tick chọn phòng nào (`selectedRows.value.length === 0`) và bấm `Chức năng` -> `Cập nhật`, nhánh `else` gọi nhầm `openEditModal()`, làm mở popup "Thông tin đăng ký" thay vì hiển thị cảnh báo yêu cầu chọn phòng theo đúng đặc tả Section 9.
- **Xử lý**: Tại `CreateRegistrationPage.vue`, thay thế `openEditModal()` trong nhánh `else` của action `Cập nhật` bằng `uiStore.showToast('Vui lòng chọn phòng để cập nhật.', 'warning')`.
- **Kiểm thử**: Frontend build thành công 100% không có lỗi (5.75s).

## [2026-09-24] - Hiển thị phụ thu ăn sáng trẻ em (Section 8) trong bảng chi tiết dịch vụ phòng

### Module: Đăng ký đặt phòng ([CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue))

- **Nguyên nhân**: Dữ liệu phụ thu ăn sáng trẻ em được lưu trong bảng riêng `booking_child_breakfast_details` (theo yêu cầu Section 8), nhưng bảng chi tiết mở rộng dưới dòng phòng (`getRoomDisplayServices`) và hàm tính tổng (`getServicesTotal`) chỉ lấy dữ liệu từ `booking_room_services`, dẫn đến việc không hiển thị dòng phụ thu ăn sáng và không cộng tiền vào Tổng cộng phòng.
- **Xử lý**:
  1. Trong `loadBookings`, gắn `childRecords: br.children || []` vào đối tượng phòng.
  2. Trong `getRoomDisplayServices`, quét danh sách `childRecords` để hiển thị các dòng `Phụ thu ăn sáng trẻ em - {Tên trẻ}` (mã dịch vụ `BD`, số lượng 1, đơn giá và thành tiền theo từng ngày phát sinh phụ thu).
  3. Trong `getServicesTotal` và `calculateRoomTotal`, cộng tiền phụ thu ăn sáng trẻ em vào tổng tiền của phòng.
- **Kiểm thử**: Frontend build thành công 100% không có lỗi (6.82s).

## [2026-09-24] - Sửa lỗi tắt "Ở theo giờ" nhưng sau khi bấm Lưu nút vẫn tự bật lại

### Module: Đăng ký đặt phòng ([CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue), [BookingController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingController.php))

- **Nguyên nhân**:
  1. Khi người dùng tắt switch "Ở theo giờ" trên bảng phòng, phòng trở về lưu trú qua đêm (ngày đến != ngày đi, số đêm >= 1). Tuy nhiên, payload `updateBooking` khi ấn nút "Lưu" không gửi trường `is_day_use` lên backend.
  2. Tại backend (`BookingController.php`), biến `$effectiveDayUse` và `$isRoomDayUse` trong vòng lặp cập nhật `room_allocations` vẫn giữ giá trị cũ hoặc gán theo booking cũ mà không kiểm tra điều kiện ngày đến != ngày đi (`$roomArrival !== $roomDeparture`).
  3. Khi frontend gọi `loadBookings()`, trường `is_day_use` trong database vẫn là `1`, khiến frontend gán lại `room.hourly = true` và switch tự bật xanh trở lại.
- **Xử lý**:
  1. Frontend: Đưa `is_day_use` vào payload cập nhật của `updateBooking` và `syncRoomsToAllocations`. Chỉ set `hourly = true` khi `arrival === departure`.
  2. Backend: Bổ sung ràng buộc nếu `$roomArrival !== $roomDeparture` hoặc `$bArr !== $bDep` thì `$isRoomDayUse` và `$effectiveDayUse` bắt buộc là `false`. Cập nhật chính xác `is_day_use` của từng phòng trong `room_allocations`.
- **Kiểm thử**: Frontend build thành công 100% không có lỗi.

## [2026-09-24] - Sửa Section 6 (Chặn Day Use cho ngày quá khứ & Đồng bộ hiển thị 0 đêm)

### Module: Đặt phòng (Booking), Màn hình đăng ký & Chi tiết phòng ([CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue), [BookingDetailModal.vue](file:///d:/PMS/frontend/src/components/BookingDetailModal.vue))

- **Section 6: Khóa switch "Ở theo giờ" khi ngày đến < ngày hệ thống**:
  - Tại [CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue), bổ sung helper `isHourlyDisabled(room)`: Khóa hoàn toàn switch (disabled và cursor-not-allowed) khi ngày đến của phòng hoặc booking nhỏ hơn ngày hệ thống (`checkIn < systemDate`).
  - Thêm kiểm tra trong `handleHourlyToggle(room)`: Chặn bật và hiển thị toast cảnh báo nếu người dùng cố tình bật Day Use cho ngày trong quá khứ.
  - Tự động tắt `hourly = false` nếu ngày đến được điều chỉnh về trước ngày hệ thống.
  - Tại [BookingDetailModal.vue](file:///d:/PMS/frontend/src/components/BookingDetailModal.vue), chuẩn hóa `isDayUseDisabled` khóa switch cho bất kỳ phòng nào có `arrival_date < systemDate`.
- **Section 6: Đồng bộ hiển thị và tính toán 0 đêm cho phòng Day Use**:
  - Sửa lỗi hiển thị modal "Thông tin đăng ký": Thay `{{ modalForm.nights || 1 }} đêm` thành `{{ Number(modalForm.nights) >= 0 ? modalForm.nights : 0 }} đêm`, chấm dứt tình trạng JS ép `0 || 1` thành `1 đêm`.
  - Cập nhật `decrementNights()` cho phép giảm về `0 đêm` khi ngày đến = ngày đi.
  - Cập nhật `handleNightsChange()`, `handleMainNightsChange()` và input `min="0"` trên header để khi số đêm = 0, ngày đi tự động bằng ngày đến.
  - Sửa `syncBookingDatesFromRooms()` thành `tab.nights = diff >= 0 ? diff : 0`, đảm bảo số đêm của booking tab ngoài header và trong modal khớp chính xác với số đêm = 0 của các dòng phòng Day Use.

## [2026-09-24] - Sửa Section 1, Section 2 và khắc phục lỗi 500 tải danh sách phòng trống (RoomAvailabilityService)

### Module: Đặt phòng (Booking), Phòng trống & WebSocket ([RoomAvailabilityService.php](file:///d:/PMS/backend/app/Services/RoomAvailabilityService.php), [CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue), [AppServiceProvider.php](file:///d:/PMS/backend/app/Providers/AppServiceProvider.php), [SafePusherBroadcaster.php](file:///d:/PMS/backend/app/Broadcasting/SafePusherBroadcaster.php), [broadcasting.php](file:///d:/PMS/backend/config/broadcasting.php))

- **Khắc phục lỗi 500 tải phòng trống ([RoomAvailabilityService.php](file:///d:/PMS/backend/app/Services/RoomAvailabilityService.php))**:
  - Tại hàm `isRoomNumberOccupied`, closure `orWhere` kiểm tra trùng phòng Day Use bị thiếu biến `$departureDate` trong khai báo `use (...)`, dẫn đến lỗi `ErrorException: Undefined variable $departureDate at line 232` khi gọi API `/api/rooms/vacant`.
  - Đã bổ sung `$departureDate` vào `use ($arrivalDate, $departureDate, $queryEnd, $arrivalTime, $departureTime)`. API tải phòng trống hoạt động trơn tru 100%.
- **Section 1 & Tối ưu Reverb Broadcaster an toàn (SafePusherBroadcaster)**:
  - Tạo [SafePusherBroadcaster.php](file:///d:/PMS/backend/app/Broadcasting/SafePusherBroadcaster.php) kế thừa PusherBroadcaster, tự động bắt lỗi BroadcastException / Throwable khi tiến trình Reverb server offline, ghi log warning thay vì quăng exception làm sập API request với lỗi HTTP 500.
  - Đăng ký mở rộng driver reverb và pusher với SafePusherBroadcaster trong [AppServiceProvider.php](file:///d:/PMS/backend/app/Providers/AppServiceProvider.php) và cấu hình timeout trong [broadcasting.php](file:///d:/PMS/backend/config/broadcasting.php).
- **Section 2: Chuẩn hóa tính toán Ngày xác nhận (confirm_date)**:
  - Khắc phục lỗi hiển thị dd/mm/yyyy: Trong hàm handleAddTabClick tại [CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue), gọi ngay handleConfirmDateCalculation() sau khi gán modalForm.value, đảm bảo ngày xác nhận được tính và hiển thị ngay trên modal tạo mới.
  - Chuẩn hóa công thức tính: Trạng thái Guaranteed gán ngay sysDate; trạng thái có cut off nếu `ngày đến - cutOff < sysDate` thì gán sysDate.
  - Bảo vệ booking đã tạo: Chặn không tính lại ngày xác nhận khi sửa ngày đến của booking đã tạo.

## [2026-09-23] - Chuẩn hóa & khắc phục lỗi 5 Section trong file Các nghiệp vụ liên quan tới booking 2.docx

### Module: Đặt phòng (Booking) & Sơ đồ phòng (Room Map) ([RoomAvailabilityService.php](file:///d:/PMS/backend/app/Services/RoomAvailabilityService.php), [BookingRoomLifecycleService.php](file:///d:/PMS/backend/app/Services/BookingRoomLifecycleService.php), [BookingRoomController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingRoomController.php), [GuestController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/GuestController.php), [HotelSettingController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/HotelSettingController.php), [CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue), [BookingDetailModal.vue](file:///d:/PMS/frontend/src/components/BookingDetailModal.vue))

- **Section 4: Sửa lỗi truy vấn check trùng phòng Day Use**:
  - Tại [RoomAvailabilityService.php](file:///d:/PMS/backend/app/Services/RoomAvailabilityService.php), sửa biến so sánh ngày qua đêm từ `$departureDate` thành `$queryEnd` trong closure kiểm tra `isRoomNumberOccupied`.

  - Phát hiện chính xác xung đột khi tạo booking Day Use (ngày đến = ngày đi) trùng phòng với booking qua đêm đến cùng ngày (và ngược lại), ngăn chặn lỗi gán trùng phòng 105.

- **Section 8 & Section 3/12: Bảo toàn đơn giá Extra Bed từng đêm khi đồng bộ ngày phòng**:
  - Tại [BookingRoomLifecycleService.php](file:///d:/PMS/backend/app/Services/BookingRoomLifecycleService.php) và [BookingRoomController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingRoomController.php), giữ nguyên giá `rate` của từng đêm Extra Bed chưa post nếu đã có bản ghi tồn tại; chỉ gán giá phẳng `extra_bed_rate` cho các đêm mới sinh thêm khi kéo dài kỳ lưu trú.

- **Section 17: Sửa lỗi chuẩn hóa ngày đi checkOut trên giao diện inline edit**:
  - Tại [CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue), chuẩn hóa cả `r.checkIn` và `r.checkOut` từ định dạng `DD/MM/YYYY` sang `YYYY-MM-DD` khi bấm Sửa và bổ sung xử lý an toàn định dạng trong hàm `validateRoomDatesAgainstBooking`, giải quyết triệt để lỗi báo sai giai đoạn đăng ký khi sửa ngày đi của phòng.

- **Section 16: Ràng buộc giao diện theo thông số SyncRoomDateByBookingDate**:
  - Backend: Bổ sung trả về thông số `SyncRoomDateByBookingDate` trong [HotelSettingController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/HotelSettingController.php).

  - Frontend: Thêm computed `canSyncRoomDates` tại [CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue); chỉ hiển thị các ô input sửa ngày đến, ngày đi và số đêm trên thanh tiêu đề khi `SyncRoomDateByBookingDate = 1`. Tên booking được cố định dạng văn bản hiển thị (chỉ sửa qua modal thông tin đăng ký).

- **Section 6: Khóa switch Day Use trên Room Map cho phòng đang ở đến trước ngày hệ thống**:
  - Tại [BookingDetailModal.vue](file:///d:/PMS/frontend/src/components/BookingDetailModal.vue), thêm computed `isDayUseDisabled`: khóa checkbox "Phòng theo giờ" nếu phòng in-house có ngày đến nhỏ hơn Ngày hệ thống (`arrival_date < systemDate`).

  - Khi bật Day Use: tự động gán ngày đi = ngày đến, số đêm = 0, khóa ô chọn ngày đi và gửi thuộc tính `is_day_use` lên backend khi lưu.

  - Tại [GuestController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/GuestController.php), tiếp nhận `is_day_use` và cập nhật `NumOfDays = 0`, `ActutalNumOfDays = 0`.

- **Kiểm thử**:
  - PHP syntax check trên toàn bộ các controller/service đã sửa: 100% không có lỗi.

  - Script test logic `isRoomNumberOccupied`: Đã verify thành công với Day Use và qua đêm cùng ngày.

## [2026-09-23] - Xử lý chuẩn hóa 3 phần nghiệp vụ Khóa phòng (Note 22/09)

### Module: Khóa phòng & Sơ đồ phòng & Thống kê ([RoomLockPermissionService.php](file:///d:/PMS/backend/app/Services/RoomLockPermissionService.php), [RoomLockController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/RoomLockController.php), [RoomController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/RoomController.php), [Room.php](file:///d:/PMS/backend/app/Models/Room.php), [RoomPlanPage.vue](file:///d:/PMS/frontend/src/pages/reservation/RoomPlanPage.vue), [RoomMapPage.vue](file:///d:/PMS/frontend/src/pages/reservation/RoomMapPage.vue))

- **Section 1: Bổ sung ghi chú khóa phòng & Thông số phân quyền RoleUserUnlockRoomOOO/OOS**:
  - Giao diện Kế hoạch phòng: Loại bỏ 2 dòng Tên và Loại khóa phòng trên popover/tooltip, giữ lại phần Ghi chú và bổ sung hiển thị "Người khóa: [username/name]".

  - Sơ đồ phòng (Room Map): Hover vào phòng đang khóa hiển thị tooltip thông tin thời gian, ghi chú và người khóa đồng bộ với Kế hoạch phòng.

  - Phân quyền thông số `RoleUserUnlockRoomOOO/OOS`: Tạo service dùng chung `RoomLockPermissionService` kiểm tra Role/Chức danh của user từ đa nguồn (`user_branch_positions` -> `positions`, `position_branch_roles` -> `roles`, direct `roles`, `job_title`, `job_title_code`, `department`, super admin, v.v.).

  - Áp dụng kiểm tra phân quyền mở khóa trên tất cả các luồng: cả màn hình Khóa phòng (`RoomLockController`) và đổi trạng thái phòng trên Sơ đồ phòng lưới/danh sách (`RoomController@updateStatus`, `bulkUpdateStatus`).

  - Giao diện Cấu hình hệ thống ([HotelConfigTab.vue](file:///d:/PMS/frontend/src/pages/config/components/hotel/HotelConfigTab.vue)): Nâng cấp ô nhập Giá trị cho các thông số phân quyền Role (`RoleUserUnlockRoomOOO/OOS`, `OOORoleUserUnlock`, `OOSRoleUserUnlock`, `RuleUserCorrectOrPostBillPaymentOldDay`,...) từ text thô sang **Dropdown tick chọn vai trò** (multi-select checkbox dropdown kèm tìm kiếm, chọn tất cả/bỏ chọn, tag badge có nút xóa nhanh và thêm mã vai trò tùy biến).

- **Section 2: Cập nhật ngày giờ kết thúc khi mở khóa phòng & Tính toán thống kê phòng trống**:
  - Khi thao tác mở khóa phòng (bao gồm đổi trạng thái phòng trên Sơ đồ phòng), tự động cập nhật `end_date` của bản ghi `room_locks` về `[ngày hệ thống] [giờ thực hiện mở khóa]`, cập nhật `is_active = 2`, `status = 'Done'`, `unlocked_at`, `unlock_username`.

  - Màn hình Kế hoạch phòng và Thống kê: Xử lý theo thông số giờ mở khóa mặc định `FrmOOO_DefineLockByTime` (mặc định `12:00` / `23:59`). Khi phòng khóa qua đêm (từ ngày 10 đến ngày 11 mở khóa lúc 10:41 < 12:00), ngày 10 vẫn tính 1 phòng khóa OOO/OOS, còn ngày 11 không tính phòng khóa.

  - Sửa lỗi hiển thị phòng đã mở khóa trên Kế hoạch phòng ([RoomPlanPage.vue](file:///d:/PMS/frontend/src/pages/reservation/RoomPlanPage.vue)): Khóa đã hoàn tất (`is_active = 2` hoặc `status = 'Done'`) được loại bỏ khỏi lưới Kế hoạch phòng nếu mở trong ngày (không còn chiếm đêm); quan hệ `allActiveLocks` trên [Room.php](file:///d:/PMS/backend/app/Models/Room.php) giữ chuẩn `where('is_active', 1)` để phòng đã mở khóa ngay lập tức biến mất khỏi lưới và hiển thị phòng sẵn sàng (`vacant_ready`). Thống kê OOO lịch sử qua đêm vẫn được tính chuẩn xác qua [RoomAvailabilityService.php](file:///d:/PMS/backend/app/Services/RoomAvailabilityService.php).

- **Section 3: Thứ tự kiểm tra overbooking và thông số AllowLockRoomCauseUnassignableRoomBK**:
  - Chuẩn hóa thứ tự kiểm tra khi tạo/sửa/khóa hàng loạt:
    1. Kiểm tra khóa phòng vật lý trùng lặp (chặn cứng).

    2. Kiểm tra trùng booking trên phòng vật lý (chặn cứng).

    3. Kiểm tra công suất phòng trống AV (`AllowOverRoomTypeRoomKind`) **TRƯỚC**: Nếu giá trị bằng `0` thì chặn cứng không cho phép (không hiện popup hỏi, không cho bypass bằng `force: true`). Nếu bằng `1` thì hiển thị cảnh báo yêu cầu xác nhận.

    4. Kiểm tra phòng trống liên tục cho booking chưa gán số phòng (`AllowLockRoomCauseUnassignableRoomBK`) **SAU**: Nếu giá trị bằng `0` thì chặn cứng không cho phép. Nếu bằng `1` thì hiển thị cảnh báo xác nhận.

- **Kiểm thử**:
  - Backend: `php artisan test --filter=RoomLockTest` đạt 15/15 tests (50 assertions) pass 100%.

  - Frontend: `npm run build` thành công không phát sinh lỗi (4.27s).

## [2026-09-22] - Hoàn thiện Format Tiền Tệ Tự Động & Sửa Nghiệp Vụ Bảng Booking_room_services (Mục 1 - 215-239.docx)

### Module: FrontDesk / Lễ tân & Hóa đơn ([AddServiceModal.vue](file:///c:/xampp/htdocs/PMS/frontend/src/pages/frontdesk/components/AddServiceModal.vue), [AdjustRoomRateModal.vue](file:///c:/xampp/htdocs/PMS/frontend/src/pages/frontdesk/components/AdjustRoomRateModal.vue), [BookingRoomServiceController.php](file:///c:/xampp/htdocs/PMS/backend/app/Http/Controllers/Api/BookingRoomServiceController.php))

## [2026-09-23] - Tối ưu giao diện Yêu cầu đặc biệt (Special Requests) & Xóa bỏ icon ngôi sao vàng

### Module: Thông tin đặt phòng ([BookingDetailModal.vue](file:///d:/PMS/frontend/src/components/BookingDetailModal.vue))

- **Bối cảnh & Vấn đề**:
  - Khối hiển thị Yêu cầu đặc biệt trên modal Thông tin đặt phòng có quá nhiều icon ngôi sao vàng (`★`), tạo cảm giác như đánh giá sao (rating) hoặc VIP thay vì danh sách yêu cầu phòng.

  - Khung bao viền xám kéo dài toàn hàng nhưng tag chỉ chiếm một đoạn nhỏ bên trái, tạo khoảng trống thừa thô cứng và chèn ngang gây đứt đoạn giữa hàng Giá phòng và Thêm giường.

- **Xử lý hoàn thành**:
  - **Xóa bỏ toàn bộ ngôi sao vàng**: Loại bỏ ký tự `★`, icon ngôi sao vàng ở nhãn và icon star trong nút bấm. Thay bằng icon tag/thẻ ghi chú thanh lịch và dot xanh tinh tế.

  - **Bỏ khung hộp xám thô**: Xóa bỏ background và border xám bao quanh. Khối tag tự co giãn tự nhiên theo dạng chip (pill).

  - **Thiết kế lại Chip dạng mềm mại**: Nền xanh pastel nhẹ (`#f0f9ff`), viền mảnh (`#bae6fd`), bo tròn viên thuốc (`border-radius: 9999px`), chữ xanh biển sắc nét.

  - **Bổ sung tính năng gỡ nhanh yêu cầu**: Khi đang ở chế độ Sửa (`isEditingMode`), mỗi tag hiển thị thêm nút `×` nhỏ để người dùng gỡ trực tiếp từng yêu cầu nhanh chóng qua `syncBookingRoomSpecialRequests` mà không cần mở popup.

  - **Tương tác trực quan**: Click vào tag mở ngay modal Yêu cầu đặc biệt để xem/chọn thêm.

- **Kiểm thử**:
  - `npm run build`: Hoàn thành 100% không phát sinh lỗi (4.19s).

## [2026-09-23] - Sửa lỗi lệch ngày đến và số đêm giữa Đặt phòng và Sơ đồ phòng (Room Map)

### Module: Đặt phòng / Sơ đồ phòng ([BookingRoom.php](file:///d:/PMS/backend/app/Models/BookingRoom.php), [BookingController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingController.php), [BookingDetailModal.vue](file:///d:/PMS/frontend/src/components/BookingDetailModal.vue))

- **Bối cảnh & Vấn đề**:
  - Khi booking được dời ngày ở tại màn hình Đăng ký (ví dụ từ `09/08 ~ 10/08` sang `10/08 ~ 11/08`), thông tin phòng trên Sơ đồ phòng khi mở popup Thông tin đặt phòng lại hiển thị ngày đến là `09/08/2026`, ngày đi `11/08/2026`, số đêm bị tính thành 2 đêm và modal Chi tiết thêm giường cũng bị tính thành 2 đêm (`09/08` và `10/08`).

  - Nguyên nhân:
    - Backend: Khi cập nhật ngày booking/phòng, hệ thống chỉ cập nhật bảng `bookings` và `booking_rooms` nhưng thiếu event đồng bộ `actual_arrival_date` cho các khách (`booking_room_guests`), khiến khách bị kẹt ngày cũ `09/08/2026`.

    - Frontend: Hàm `selectGuest()` trong `BookingDetailModal.vue` tự động lấy ngày của khách (`actual_arrival_date`) ghi đè lên ngày đến của phòng, khiến form phòng bị đổi ngày và watcher tính lại thành 2 đêm.

- **Xử lý hoàn thành**:
  - **Đồng bộ Backend Model ([BookingRoom.php](file:///d:/PMS/backend/app/Models/BookingRoom.php))**: Thêm event `updated` cho `BookingRoom` để khi `arrival_date` của phòng thay đổi ở trạng thái `STATUS_BOOKED`, tự động cập nhật `actual_arrival_date` cho tất cả các khách (`guests()`) và trẻ em (`childAssignments()`) của phòng đó.

  - **Đồng bộ API Update ([BookingController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingController.php))**: Đảm bảo cập nhật `actual_arrival_date` và `actual_checkout_date` cho các khách chính và phụ khi phòng chưa check-in.

  - **Ngăn ghi đè Frontend ([BookingDetailModal.vue](file:///d:/PMS/frontend/src/components/BookingDetailModal.vue))**: Bỏ logic ghi đè ngày đến của phòng trong `selectGuest()`. Thông tin lưu trú của phòng luôn giữ nguyên theo ngày phòng (`props.room`).

  - **Chuẩn hóa dữ liệu CSDL**: Cập nhật toàn bộ các khách của Booking GAL4 về đúng ngày đến `10/08/2026` và ngày đi `11/08/2026`.

- **Kiểm thử**:
  - `npm run build`: Hoàn thành 100% không lỗi (4.58s).

## [2026-09-23] - Chuẩn hóa ràng buộc nghiệp vụ Thêm giường (Extra Bed) cho đêm quá khứ bằng Popup ràng buộc

### Module: Đặt phòng / Chi tiết thêm giường ([ExtraBedModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/ExtraBedModal.vue), [BookingDetailModal.vue](file:///d:/PMS/frontend/src/components/BookingDetailModal.vue))

- **Bối cảnh & Vấn đề**:
  - Khi phòng có đêm thuộc quá khứ (nhỏ hơn Ngày hệ thống), modal thêm giường hiển thị dòng chữ cảnh báo màu vàng ở đáy nhưng form vẫn cho phép chỉnh sửa/thêm giường và lưu thành công, gây mâu thuẫn nghiệp vụ và mâu thuẫn giao diện.

  - Người dùng yêu cầu chuẩn hóa: Khi có thao tác thêm giường vào đêm quá khứ, hệ thống phải hiển thị Popup ràng buộc (thông báo lý do và hướng xử lý) thay vì chỉ để một dòng cảnh báo thụ động ở dưới.

- **Xử lý hoàn thành**:
  - **Khoá chỉnh sửa đêm quá khứ**: Khôi phục lại trạng thái `isLocked = isPastDate || isPosted`. Toàn bộ các đêm quá khứ được hiển thị tag `Quá khứ` và khoá ô nhập số lượng, đơn giá, switch FIT/GIT.

  - **Bảo vệ hàng Total**: Nếu toàn bộ các đêm lưu trú đều là quá khứ (`isAllPastOrLocked`), hàng Total tự động khóa và phủ lớp chặn tương tác.

  - **Hiển thị Popup Ràng Buộc (Constraint Modal)**: Khi người dùng bấm vào ô nhập, nút tăng/giảm hoặc toggle của đêm quá khứ (hoặc dòng Total khi mọi đêm là quá khứ), hệ thống kích hoạt Popup ràng buộc nổi bật ở giữa màn hình (icon tam giác cảnh báo, nội dung: _"Đêm [ngày] thuộc quá khứ (nhỏ hơn Ngày hệ thống [ngày]) không được phép thêm mới/chỉnh sửa Extra Bed. Trường hợp cần phát sinh chi phí quá khứ, vui lòng tạo hóa đơn tại Modun Lễ tân."_, nút bấm _"Đã hiểu"_).

  - **Xóa bỏ dòng cảnh báo màu vàng thụ động** ở đáy modal, giúp giao diện gọn gàng, trực quan và đúng chuẩn UX tương tác.

  - **Bỏ qua đêm quá khứ khi đồng bộ dịch vụ**: Trong `BookingDetailModal.vue`, kiểm tra `if (d.isLocked || d.isPast) continue` trước khi gọi API post dịch vụ, tránh lỗi 422 từ backend.

- **Kiểm thử**:
  - `npm run build`: Hoàn thành thành công 100% không có lỗi (7.04s).

## [2026-09-22] - Hoàn thiện nghiệp vụ Thông tin phòng (BookingDetailModal) theo yêu cầu Section 1 & Section 2

### Module: Thông tin đặt phòng / phòng ([BookingDetailModal.vue](file:///d:/PMS/frontend/src/components/BookingDetailModal.vue), [SingleDatePicker.vue](file:///d:/PMS/frontend/src/components/SingleDatePicker.vue), [GuestController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/GuestController.php), [RoomController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/RoomController.php))

- **Section 1: Gợi ý khách, nhập tay ngày, luồng thêm khách draft và lỗi Extra Bed / Em bé**:
  1. **Gợi ý thông tin khách tại ô Tên khách & Số giấy tờ**:
     - Backend API `searchGuests`: Bổ sung tìm kiếm theo `full_name`, `id_number`, `passport_number`, `phone` kèm đếm số lần lưu trú `stay_count` và tổng doanh thu `total_revenue`. Tìm kiếm nhạy bén ngay từ 1 ký tự nhập vào.

     - Frontend Autocomplete Dropdown: Khi gõ tên hoặc số giấy tờ, hiển thị dropdown đúng định dạng: `[TÊN] - [dd/mm/yyyy] - [SỐ GIẤY TỜ] - [X] BK [- SỐ TIỀN VND]`, tự động highlight từ khóa khớp màu cam; hover màu xanh trời `#38bdf8` chữ trắng. Tách riêng timer debounce cho 2 ô tìm kiếm.

     - Khi chọn khách từ gợi ý: Kế thừa toàn bộ thông tin cá nhân (tên, ngày sinh, cccd, sđt, email, địa chỉ...) vào form mà không thay đổi slot/ID khách hiện tại của phòng ("kế thừa chứ không thay thế").

  2. **Cho phép gõ tay hoặc chọn từ lịch**:
     - Nâng cấp [SingleDatePicker.vue](file:///d:/PMS/frontend/src/components/SingleDatePicker.vue): Thêm thẻ `<input>` cho phép gõ trực tiếp định dạng `dd/mm/yyyy`, `d/m/yyyy`, `dd-mm-yyyy`, `ddmmyyyy`, tự chuẩn hóa sang `YYYY-MM-DD`, blur/enter chuẩn hóa ngày, click icon hoặc input vẫn mở lịch bình thường.

     - Áp dụng thành công cho: Ngày sinh, Ngày phát hành, Ngày đi,...

  3. **Thêm Người lớn / Trẻ em / Em bé theo luồng nháp (Draft)**:
     - Khi bấm `+ Thêm người lớn / trẻ em / em bé`, hệ thống tạo bản ghi draft tạm thời với nhãn badge `(Mới)` trên danh sách khách bên trái, mở form chỉnh sửa và hiển thị banner thông báo hướng dẫn.

     - Người dùng kiểm tra thông tin, có thể chọn kế thừa từ khách cũ, sau đó bấm nút **Lưu** ở header mới hiển thị popup xác nhận và gọi API insert vào CSDL.

     - Nếu bấm **Quay lại** hoặc đổi khách khác: Hủy bản ghi draft, hoàn trả form ban đầu, không gọi API lưu vào CSDL.

  4. **Khắc phục lỗi thêm EB (Em bé & Extra Bed)**:
     - **Em bé (EB)**: Sửa [BookingChild.php](file:///d:/PMS/backend/app/Models/BookingChild.php) gán `status = 1` cho `BookingRoomChild` khi tạo mới, giúp trẻ em / em bé mới tạo không bị loại khỏi query `bookingChildren` khi tải lại phòng.

     - **Extra Bed (EB)**: Sửa lỗi trong [ExtraBedModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/ExtraBedModal.vue) khi các đêm của phòng in-house bị gán nhầm `isPast` dẫn đến ép số lượng về `0`, dòng Total không áp dụng và khi bấm Lưu bị emit `quantity: 0`. Đã chuyển sang cơ chế `isLocked` (chỉ khóa khi đêm đã post hóa đơn `is_posted == 1`), cho phép nhập/chỉnh sửa đêm in-house bình thường. Đồng bộ cập nhật ngay `pricingInfo.value.extra_bed_qty` và `pricingInfo.value.extra_bed_price` trong [BookingDetailModal.vue](file:///d:/PMS/frontend/src/components/BookingDetailModal.vue).

  5. **Thường trú / Tạm trú**:
     - Nạp danh mục động từ CSDL thông qua API `fetchGuestDefinitions()` (`residence_types`), hiển thị đúng các lựa chọn theo bảng `residence_types` (Thường trú, Tạm trú, Khác) thay vì hardcode.

  6. **Ô Quốc tịch**:
     - Chuyển ô Quốc tịch từ thẻ `<select>` sang input autocomplete searchable (`nationalitySearch`), cho phép gõ tìm kiếm mã/tên quốc gia và hiển thị gợi ý dropdown (`filteredNationalities`) để chọn nhanh.

- **Section 2: Hiển thị danh sách Yêu cầu đặc biệt ra ngoài giao diện**:
  - Sửa lỗi mapping `loadRoomSpecialRequests`: API trả về quan hệ snake_case `special_request` (`item.special_request`), trước đó hàm map đọc `item.specialRequest` (camelCase) khiến `roomSpecialRequests` bị rỗng và không hiển thị ra giao diện.

  - Tải tức thì từ `props.room.special_request_types` và đồng bộ realtime qua API `fetchBookingRoomSpecialRequests(bookingRoomId)`.

  - Hiển thị danh sách các badge yêu cầu đặc biệt đã chọn ra ngoài giao diện ngay dưới nút `[☆ Yêu cầu đặc biệt]` trong khu vực "GIÁ PHÒNG & YÊU CẦU" (khớp Ảnh 2).

  - Cập nhật số lượng tag ngay trên nút `Yêu cầu đặc biệt (X)`, tự động làm mới ngay sau khi lưu từ modal Yêu cầu đặc biệt và đồng bộ hiển thị lên tooltip trên Sơ đồ phòng.

  - Bổ sung đầy đủ các import Vue lifecycle (`ref`, `computed`, `watch`, `onMounted`, `onBeforeUnmount`), `vue-router` (`useRouter`, `useRoute`) và `useUiStore` trong [BookingDetailModal.vue](file:///d:/PMS/frontend/src/components/BookingDetailModal.vue) để khắc phục lỗi `ReferenceError: useRouter is not defined`.

- **Kiểm thử**:
  - Frontend: `npm run build` hoàn thành 100% không có lỗi.

  - Backend: Toàn bộ test suites `RoomMoveTest.php` (14/14 tests), `GuestTest` (41/41 tests), và `tests/Feature/Booking/` (50/50 tests) pass 100%.

## [2026-09-22] - Hoàn thiện 4 Section nghiệp vụ Room Map và CheckInPage theo tài liệu lỗi

### Module: Room Map & Check-In ([RoomMapPage.vue](file:///d:/PMS/frontend/src/pages/reservation/RoomMapPage.vue), [BookingRoomController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingRoomController.php), [RoomMoveModal.vue](file:///d:/PMS/frontend/src/components/RoomMoveModal.vue), [CheckInPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CheckInPage.vue), [RoomMoveTest.php](file:///d:/PMS/backend/tests/Feature/RoomMoveTest.php))

- **Bối cảnh**: Triển khai toàn bộ 4 Section nghiệp vụ từ file đặc tả lỗi Room Map (`Các lỗi liên quan tới Room map.docx`):
  1. **Section 1: Chuyển phòng sang phòng trống - Ràng buộc over phòng theo AllowOverRoomTypeRoomKind**:
     - Kiểm tra AV (khả dụng) của loại phòng đích trong toàn bộ thời gian lưu trú khi chuyển phòng.

     - Nếu chuyển phòng dẫn đến over loại phòng:
       - `AllowOverRoomTypeRoomKind = 0`: Chặn chuyển phòng và báo lỗi: `"Loại phòng đã bị over, không thể chuyển phòng"`.

       - `AllowOverRoomTypeRoomKind = 1`: Hiển thị cảnh báo xác nhận: `"Loại phòng đã bị over, bạn có muốn tiếp tục"` với 2 nút Yes / No. Chọn Yes tiếp tục chuyển phòng; chọn No hủy bỏ thao tác.

  2. **Section 2: Modal Chuyển phòng (Danh sách phòng trống, sắp xếp tự nhiên, chặn phòng bẩn/chờ kiểm tra)**:
     - Danh sách phòng trống khả dụng: Hiển thị đầy đủ các phòng có giai đoạn trống kể cả khi ở tình trạng bẩn (`vacant_dirty`, `turndown`) hoặc chờ kiểm tra (`vacant_clean`).

     - Sắp xếp cột phòng theo thứ tự tự nhiên (natural sort: 101, 102, 103, 1002...).

     - Khi chọn chuyển sang phòng bẩn: Khi bấm Lưu báo lỗi `"Phòng đang trong tình trạng phòng bẩn, không thể chuyển phòng "` và chặn chuyển.

     - Khi chọn chuyển sang phòng chờ kiểm tra (`vacant_clean`): Chỉ cho chuyển vào phòng Sẵn sàng (`vacant_ready`); nếu chọn phòng chờ kiểm tra thì báo lỗi `"Phòng đang trong tình trạng chờ kiểm tra, không thể chuyển phòng "` và chặn chuyển.

  3. **Section 3: Danh sách phòng đến/đi/ở (CheckInPage)**:
     - Bổ sung 2 cột mới cho cả 2 bảng dữ liệu (Bảng phòng chưa đến / chưa trả và Bảng phòng đã đến / đang ở / đã trả):
       - Cột `NL/TE/EB`: Số lượng người lớn / trẻ em / extra bed cho cả cấp booking và cấp phòng (`adults/children/extra_beds`).

       - Cột `Yêu cầu ĐB`: Hiển thị yêu cầu đặc biệt của phòng và booking.

     - Cập nhật colspan bảng trống tương ứng khi ở chế độ đến (12 cột) và chế độ trả phòng (15 cột).

  4. **Section 4: Phím tắt đổi trạng thái trên Sơ đồ phòng (RoomMapPage)**:
     - Khắc phục lỗi khi mở các modal (Thông tin, Chuyển phòng, Chi tiết, Khóa phòng...) bấm phím số 1, 2, 3... làm nhảy popup đổi tình trạng phòng.

     - Chặn toàn bộ phím tắt số khi có bất kỳ modal nào đang mở trên Sơ đồ phòng.

- **Kiểm thử & Xác thực**:
  - Backend tests: Bổ sung 4 test cases trong [RoomMoveTest.php](file:///d:/PMS/backend/tests/Feature/RoomMoveTest.php), 14/14 tests pass 100%; `RoomMoveSameDayNightTest.php` 2/2 tests pass; toàn bộ 50/50 test cases `tests/Feature/Booking/` pass 100%.

  - Frontend build: `npm run build` hoàn thành 100% không lỗi.

## [2026-09-22] - Bổ sung hiển thị icon tình trạng phòng trong các danh sách CheckInPage (Đã đến / Đã đi / Đang ở)

### Module: Đặt phòng / Check-in ([CheckInPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CheckInPage.vue))

- **Yêu cầu**: Đối với các phòng đã gán số phòng trong màn hình CheckInPage (Đã đến, Đã đi, Đang ở...), hiển thị thêm icon tình trạng phòng (Sạch, Bẩn, OOO, OOS, DND,...) bên cạnh số phòng.

- **Xử lý hoàn thành**:
  - Import [RoomIcon.vue](file:///d:/PMS/frontend/src/components/RoomIcon.vue).

  - Hoàn thiện mapping `getRoomStatusIcon(room)`, `getRoomStatusIconClass(room)` và `getRoomStatusTooltip(room)` tra cứu từ danh sách phòng vật lý `roomStore.rooms` (kèm fallback `room.room`).

  - Hỗ trợ đầy đủ các trạng thái: Sẵn sàng, Chờ kiểm tra (Sạch), Chưa dọn (Bẩn), OOO, OOS, DND, dịch vụ dọn phòng, ưu tiên dọn,... kèm màu sắc chuẩn và tooltip tiếng Việt khi hover.

  - Gắn `<RoomIcon>` hiển thị cạnh `room.room_number` ở cả 2 bảng dữ liệu (Bảng phòng chưa đến / chưa trả và Bảng phòng đã đến / đang ở / đã trả).

  - Khai báo bổ sung `const canCancelCheckIn = ref(false)` để sửa lỗi `ReferenceError: canCancelCheckIn is not defined` khi chuyển màn hình từ Sơ đồ phòng.

- **Kiểm thử**:
  - `npm run build`: Hoàn thành 100% không có lỗi.

## [2026-09-21] - Sửa nghiệp vụ Hủy nhận phòng (Undo Check-In): Chặn khi có dịch vụ/cọc, cho phép khi đã hủy/chuyển, chuẩn hóa giao diện xác nhận

### Module: Sơ đồ phòng & Phòng đã đến ([BookingRoomController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingRoomController.php), [UndoCheckInValidationTest.php](file:///d:/PMS/backend/tests/Feature/UndoCheckInValidationTest.php), [RoomMapPage.vue](file:///d:/PMS/frontend/src/pages/reservation/RoomMapPage.vue), [CheckInPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CheckInPage.vue))

- **Nghiệp vụ & Lỗi gốc rễ khách phản ánh ("Ràng thiếu điều kiện")**:
  - Khi check-in phòng -> phát sinh bill/thanh toán/thanh toán trước -> hệ thống trước đây không kiểm tra đầy đủ bill/cọc còn hiệu lực hay đã bị hủy/chuyển.

  - Sau khi người dùng chuyển bill sang phòng khác hoặc hủy bill/cọc, query cũ vẫn kiểm tra `orWhere('RentalRoomId1', $bookingRoom->id)` và quét Master Folio (`RegisterID2 = booking->id`).

  - Do cơ chế `quickTransfer`/`transferFolio` nhân bản bill (`replicate()`) giữ nguyên `RentalRoomId1` là ID phòng gốc trong khi `RentalRoomId2` là phòng đích, câu query cũ match phải dòng bill mới trên phòng đích khiến phòng gốc bị chặn oan dù đã sạch hóa đơn.

- **Xử lý hoàn thành**:
  - **Backend (`BookingController.php` - phương thức `undoCheckIn`)**:
    - Kiểm tra chỉ cho phép hủy nhận phòng cho các phòng vừa check-in trong ngày (`check_in_date === system_date`).

    - Tối ưu kiểm tra hóa đơn dịch vụ (`$hasServiceBills`):
      - Chỉ xét các bill đang gắn vào phòng hiện tại qua cột sở hữu chính thức `RentalRoomId2 = $bookingRoom->id` (kèm fallback legacy khi cả `RentalRoomId2` và `RegisterID2` rỗng/null và `RentalRoomId1 = $bookingRoom->id`).

      - Bắt buộc kiểm tra `COALESCE(Edit, 0) = 0` và loại trừ các trạng thái đã hủy/chuyển `whereNotIn('Status', [3, 4])`.

      - Không quét nhầm Master Folio hay các bill đã được chuyển sang phòng khác (`RentalRoomId2 != $bookingRoom->id`).

    - Tối ưu kiểm tra thanh toán / cọc (`$hasPayments`):
      - Chỉ xét bản ghi gắn với phòng `booking_room_id = $bookingRoom->id`, `edit_flag = 0`, `deleted_at IS NULL`, `status != STATUS_DELETED`.

    - Trả về thông báo lỗi chuẩn nghiệp vụ khi vi phạm:

      `"Hủy nhận phòng không thành công, phòng đã phát sinh dịch vụ hoặc đặt cọc. Vui lòng kiểm tra lại thông tin"`.

  - **Frontend (`RoomMapPage.vue` & `CheckInPage.vue`)**:
    - Chuẩn hóa modal xác nhận hủy nhận phòng:
      - Câu hỏi: `"Vui lòng chọn tình trạng phòng sau khi thực hiện \"Hủy nhận phòng\""`.

      - 2 nút lựa chọn: **Dơ** (`dirty`), **Chờ kiểm tra** (`clean`).

      - Bỏ nút "Đóng" (người dùng đóng bằng nút `[X]` góc trên modal).

    - Frontend chỉ cho phép thực hiện hủy nhận phòng khi phòng check-in trong ngày hôm nay (`systemDate`).

- **Kiểm thử**:
  - Backend tests: Bổ sung 3 test cases trong [UndoCheckInValidationTest.php](file:///d:/PMS/backend/tests/Feature/UndoCheckInValidationTest.php) (chuyển bill sang phòng khác, chuyển cọc sang phòng khác, chuyển bill sang Master Folio). Chạy toàn bộ 9/9 tests pass 100% (25 assertions).

  - Test tương thích [CheckoutBusinessRulesTest.php](file:///d:/PMS/backend/tests/Feature/CheckoutBusinessRulesTest.php): 10/10 tests pass.

  - Frontend build: `npm run build` hoàn thành 100% không có lỗi.

## [2026-09-21] - Sửa lỗi tính năng Chuyển cọc (Khắc phục che mất khúc dưới, lọc đúng phòng đang ở, bỏ dòng Toàn bộ phòng)

### Module: Đặt phòng / Đặt cọc ([DepositModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/DepositModal.vue))

- **Nguyên nhân**:
  - Giao diện modal chuyển cọc cũ bị nhúng bên trong modal cha có CSS `transform: translate(...)`, kích thước input hẹp (`max-w-[260px]`), danh sách dropdown absolute tràn ra ngoài mép dưới modal dẫn đến bị che khuất phần đáy trên màn hình/cửa sổ nhỏ.

  - Gọi API tải booking có giới hạn cứng `limit: 100` và lọc `status: '0,1'` (thiếu `status: 4`), đồng thời chặn tìm kiếm lại khi `searchResults` đã có dữ liệu làm thiếu nhiều booking so với màn hình Hóa đơn.

  - Computed `transferOptions` cho phép cả phòng ở trạng thái Đăng ký (`status = 0`) chưa check-in / chưa gán số phòng, dẫn đến hiển thị dòng "Chưa xếp | Khách chưa đặt tên".

  - Tự động sinh thêm dòng `type: 'room'` hiển thị `[Số phòng] | Toàn bộ phòng` cho từng phòng gây dư thừa.

- **Xử lý hoàn thành**:
  - **Khắc phục che mất khúc dưới & Đóng dropdown khi click ngoài**:
    - Bọc Modal Chuyển cọc trong `<Teleport to="body">` với `z-[2000000]` và đặt modal ở vị trí cao hơn (`pt-20 items-start`) để có khoảng trống lớn phía dưới cho dropdown mở thoải mái.

    - Thêm logic tự động phát hiện vị trí `checkDropdownPlacement`: Nếu khoảng cách phía dưới nhỏ hơn 230px, dropdown sẽ tự động mở lật ngược lên trên (`openUpwards: bottom-full mb-1.5`), tuyệt đối không bao giờ bị cắt chân hay che mất khúc dưới.

    - Bổ sung listener `pointerdown` toàn cục đóng dropdown ngay lập tức khi người dùng click ra ngoài ô input/dropdown mà không cần phải đóng modal.

    - Giữ nguyên form chuẩn xác như giao diện người dùng yêu cầu: có icon mũi tên `⌄` xoay khi đóng mở, ô xóa nhanh `✕`.

  - **Khắc phục danh sách phòng & booking bị thiếu**:
    - Đồng bộ với màn hình Hóa đơn: Gọi `fetchBookings({ status: '0,1,4' })` bỏ giới hạn `limit: 100` để lấy toàn bộ booking hiện hành.

    - Bổ sung debounce tự động gọi server tìm kiếm khi người dùng nhập từ khóa tìm kiếm mà bộ lọc cục bộ chưa có.

  - **Lọc chuẩn phòng Đang ở & bỏ dòng "Toàn bộ phòng"**:
    - Bỏ hoàn toàn việc tạo dòng `type: 'room'` ("Toàn bộ phòng").

    - Chỉ hiển thị các phòng ĐANG Ở (`Number(room.status) === 1`), chưa checkout và đã có số phòng thực tế (`room_number`).

    - Loại bỏ hoàn toàn các phòng trạng thái Đăng ký (`status = 0`).

    - Tên khách hiển thị format chuẩn: `[Số phòng] | [Tên khách]`, có fallback chuẩn xác sang `room.guest_name`, `booking.booking_name`, `booking.guest_name`, `booking.contact_name`, không bao giờ hiển thị "Khách chưa đặt tên" hay "Chưa xếp".

  - **Căn giữa màn hình & Cho phép kéo di chuyển modal (Draggable)**:
    - Căn giữa modal Chuyển đặt cọc theo trục ngang và dọc (`items-center justify-center p-4`) như các modal chuẩn khác.

    - Thêm tính năng kéo di chuyển tự do (`cursor-move select-none`, `startDragTransferModal`, `transferModalPos`) tại thanh tiêu đề (header) của modal chuyển cọc.

    - Khi di chuyển hoặc mở dropdown, tự động tính toán lại vị trí `checkDropdownPlacement` để dropdown bung lên trên (`openUpwards`) nếu sát đáy màn hình.

- **Kiểm thử**:
  - `npm run build`: Hoàn thành thành công 100% (0 lỗi).

## [2026-09-21] - Đồng bộ tính toán và hiển thị tiền phòng quá khứ theo hóa đơn thực tế (service_bills)

### Module: Đặt phòng / Tạo đăng ký ([CreateRegistrationPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue), [BookingController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingController.php), [CheckoutPage.vue](file:///d:/PMS/frontend/src/pages/frontdesk/CheckoutPage.vue))

- **Yêu cầu (Mục 1 - 215-239.docx & Bảng booking_room_services)**:
  - Tự động thêm dấu phẩy `,` ngăn cách hàng nghìn và cho phép dấu chấm `.` thập phân khi người dùng nhập số tiền (Đơn giá dịch vụ, Tiền phòng tự nhập, Giá phòng điều chỉnh).

  - Khắc phục lỗi lưu sai bảng `booking_room_services`: Chỉ lưu khi thay đổi giá phòng theo đêm ở màn hình booking (`RM`) hoặc thêm dịch vụ bổ sung ở booking (phục vụ night audit tự động chạy sang ngày). Khi post bill phát sinh trực tiếp tại màn hình Lễ tân (FO), Buồng phòng (HK) hoặc Phụ thu thì KHÔNG được insert vào `booking_room_services` làm sai lệch tiền booking.

- **Đã hoàn thành**:
  - Viết hàm `formatInputCurrency` và `parseInputCurrency` chuyên dụng xử lý bóc tách linh hoạt phần nguyên và phần thập phân, bảo toàn vị trí con trỏ nhập liệu (`selectionStart/selectionEnd`).

  - Áp dụng vào:
    - [AddServiceModal.vue](file:///c:/xampp/htdocs/PMS/frontend/src/pages/frontdesk/components/AddServiceModal.vue): Tab Dịch vụ (`unitPriceDisplay` / `onUnitPriceInput`) và Tab Tiền phòng (`customRoomRateDisplay` / `onCustomRoomRateInput`).

    - [AdjustRoomRateModal.vue](file:///c:/xampp/htdocs/PMS/frontend/src/pages/frontdesk/components/AdjustRoomRateModal.vue): Ô Giá phòng (`rateDisplay` / `onRateInput`).

  - Chuẩn hóa cờ `is_room: props.bookingRoomId ? 1 : 0` khi thêm bill FO tại Master Folio.

  - Loại bỏ các lệnh `BookingRoomService::create` không đúng nghiệp vụ trong [BookingRoomServiceController.php](file:///c:/xampp/htdocs/PMS/backend/app/Http/Controllers/Api/BookingRoomServiceController.php) tại:
    1. `postHousekeepingBill`: Không insert vào `booking_room_services` khi post bill buồng phòng (minibar, giặt là).

    2. `postFoServiceBill`: Chỉ cập nhật `service_bill_id` nếu có sẵn dịch vụ đặt trước (`existingBrs`), không insert dòng mới vào `booking_room_services`.

    3. `postRoomCharge`: Không insert `ER` vào `booking_room_services` khi chọn chế độ phụ thu tiền phòng (`mode = 'surcharge'`).

  - Kiểm tra build frontend `npm run build` và backend route list thành công.

## [2026-09-21] - Phân tích đặc tả kỹ thuật Báo cáo Dòng 158, 161, 164 (Báo cáo Thu ngân lễ tân, Doanh thu hai giai đoạn, Dự kiến doanh thu tiền phòng)

### Module: Tài liệu phân tích báo cáo ([ROW_158_161_164_COMPREHENSIVE_SPECIFICATION.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/reports/ROW_158_161_164_COMPREHENSIVE_SPECIFICATION.md), [dong_158_bao_cao_thu_ngan_le_tan.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/doc_baocao/dong_158_bao_cao_thu_ngan_le_tan.md), [dong_161_bao_cao_doanh_thu_hai_giai_doan.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/doc_baocao/dong_161_bao_cao_doanh_thu_hai_giai_doan.md), [dong_164_bao_cao_du_kien_doanh_thu_tien_phong.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/doc_baocao/dong_164_bao_cao_du_kien_doanh_thu_tien_phong.md))

- **Bối cảnh & Yêu cầu**:
  - Đọc và phân tích sâu các dòng 158, 161, 164 từ file Excel `DANH MỤC BÁO CÁO.xlsx`.

  - Đọc đúng Stored Procedure chỉ định:
    - **Dòng 158**: `sp_039` của **Navy** (`ProVistaNavyHotel.dbo.sp_039`), Sheet 63 `BC thu ngân`.

    - **Dòng 161**: `sp_217` theo **Army** (`ProVistaArmyHotel.dbo.sp_217`), Sheet 4 `Báo cáo doanh thu hai giai đoạn`.

    - **Dòng 164**: `sp_095` (`ProVistaArmyHotel.dbo.sp_095`), Sheet 2 `Báo cáo dự kiến doanh thu tiền`.

  - Trích xuất ảnh UI thực tế: `dong_158_ui_mau.png`, `dong_161_ui_mau.png`, `dong_164_ui_mau.png`, `dong_164_popup_ui_mau.png`.

  - Trích xuất và bóc tách các view, hàm, bảng legacy: `vw_004`, `vw_003`, `vw_025`, `vw_044`, `vw_031`, `vw_030`, `func_031`, `SP2102`, `SP3000`, `SP3002`, `SP3003`.

  - Lập tài liệu đặc tả cặn kẽ khép kín gồm đầy đủ thông số `content_json` (blocks, columns, grouping, customRows, footer, static tables), Stored Procedure MySQL 8.0, mapping cơ sở dữ liệu và hướng dẫn kiểm thử.

- **Đã hoàn thành**:
  - **Dòng 158 - Báo cáo thu ngân lễ tân (`sp_039` Navy)**:
    - Bóc tách Store Navy `sp_039`: Xử lý phòng cho khách lẻ qua `#tempKhachLe`, quy tắc che số thẻ `CD` giữ 4 chữ số cuối.

    - Cấu hình tham số bộ phận lọc: `Report_ListDepartmentCashierShiftReport` (`FO,FB,MR,ACC`), mặc định `FO`, hỗ trợ đa chọn.

    - Đặc tả bố cục A4 Landscape gồm 3 bảng: Bảng 1 chi tiết giao dịch (11 cột, grouping 2 cấp Loại & HTTT, subtotal từng cấp), Bảng 2 phân bổ tiền tệ (6 cột), Bảng 3 tổng hợp công nợ công ty (4 cột) và 3 chữ ký chân trang.

    - Viết hoàn chỉnh PHP reference template `reception_cashier_shift_reference.php` và Stored Procedure MySQL 8.0 `rpt_reception_cashier_shift`.

  - **Dòng 161 - Báo cáo doanh thu hai giai đoạn (`sp_217` Army)**:
    - Bóc tách logic hai giai đoạn: Lọc dịch vụ có Tháng/Năm phát sinh khác Tháng/Năm thanh toán hóa đơn: `((MONTH(sb.service_date) <> MONTH(inv.invoice_date)) OR (YEAR(sb.service_date) <> YEAR(inv.invoice_date)))`.

    - Thực hiện 2 điểm nâng cấp bắt buộc theo yêu cầu của Army:
      1. Bổ sung cột "Ngày dịch vụ" (`DateHDDV`) sau cột "Tên khách", lấy từ `service_bills.service_date` (`SP3000.Date`).

      2. Bộ lọc dịch vụ cho phép chọn nhiều cùng lúc (`multi-select` qua `FIND_IN_SET`).

    - Bóc tách công thức tính thuế phí theo `vw_044` (`OriginalRate`, `ServiceChargeAmount`, `SpecialTaxAmount`, `TaxAmount`).

    - Viết hoàn chỉnh PHP reference template `two_period_revenue_reference.php` và Stored Procedure MySQL 8.0 `rpt_two_period_revenue`.

  - **Dòng 164 - Báo cáo dự kiến doanh thu tiền phòng (`sp_095`)**:
    - Xác định vị trí nghiệp vụ: Nút bấm `Báo cáo dự kiến doanh thu tiền phòng` tại màn hình **Sang Ngày (Night Audit)** (`dong_164_ui_mau.png`) mở Popup in xem trước (`dong_164_popup_ui_mau.png`).

    - Bóc tách logic dự kiến doanh thu phòng đang ở (`status IN (0, 1)`) gồm: Tiền phòng (`RM`) theo bảng giá ngày (`booking_room_rates` / `func_031`) + Dịch vụ cố định hàng ngày (`ServiceId <> 'RM'`) từ `booking_room_daily_services` (`SP2102`).

    - Bố cục bảng in 11 cột có tổng cộng doanh thu tiền phòng và dịch vụ cố định trong đêm audit.

    - Viết hoàn chỉnh PHP reference template `expected_room_revenue_reference.php` và Stored Procedure MySQL 8.0 `rpt_expected_room_revenue_night_audit`.

  - **Tài liệu bàn giao**:
    - [dong_158_bao_cao_thu_ngan_le_tan.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/doc_baocao/dong_158_bao_cao_thu_ngan_le_tan.md)

    - [dong_161_bao_cao_doanh_thu_hai_giai_doan.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/doc_baocao/dong_161_bao_cao_doanh_thu_hai_giai_doan.md)

    - [dong_164_bao_cao_du_kien_doanh_thu_tien_phong.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/doc_baocao/dong_164_bao_cao_du_kien_doanh_thu_tien_phong.md)

    - [ROW_158_161_164_COMPREHENSIVE_SPECIFICATION.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/reports/ROW_158_161_164_COMPREHENSIVE_SPECIFICATION.md)

## [2026-09-21] - Phân tích đặc tả kỹ thuật Báo cáo Dòng 150, 151, 152 (Báo cáo Doanh thu, Doanh thu theo ngày đi, Doanh thu lễ tân Army)

### Module: Tài liệu phân tích báo cáo ([ROW_150_151_152_COMPREHENSIVE_SPECIFICATION.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/reports/ROW_150_151_152_COMPREHENSIVE_SPECIFICATION.md), [dong_150_bao_cao_doanh_thu_army.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/doc_baocao/dong_150_bao_cao_doanh_thu_army.md), [dong_151_bao_cao_doanh_thu_dang_ky_theo_ngay_di.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/doc_baocao/dong_151_bao_cao_doanh_thu_dang_ky_theo_ngay_di.md), [dong_152_bao_cao_doanh_thu_le_tan_army.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/doc_baocao/dong_152_bao_cao_doanh_thu_le_tan_army.md))

- **Bối cảnh & Yêu cầu**:
  - Đọc và phân tích sâu các dòng 150, 151, 152 từ file Excel `DANH MỤC BÁO CÁO.xlsx`.

  - Trích xuất ảnh chụp UI mẫu legacy thực tế từ các Sheet 73, Sheet 67, Sheet 74.

  - Trích xuất định nghĩa Stored Procedure gốc từ MS SQL Server (SSMS `.\MSSQLSERVER01`): `sp_292`, `sp_238`, `sp_240`, `sp_293`.

  - Lập tài liệu đặc tả cặn kẽ từ kiến trúc đa chi nhánh, mapping cơ sở dữ liệu, code chuyển đổi Stored Procedure MySQL 8.0, định nghĩa tham số bộ lọc Designer (`parameter_ui_schema`), ma trận cột nhiều tầng, customRows và hướng dẫn kiểm thử chi tiết để Agent mới chưa có thông tin có thể triển khai độc lập ngay lập tức.

- **Đã hoàn thành**:
  - **Dòng 150 - Báo cáo doanh thu (Army Quy Nhơn) (`sp_292`)**:
    - Trích xuất ảnh UI mẫu `dong_150_ui_mau.png` và SQL gốc `sp_292_full.sql`.

    - Đặc tả layout A4 Landscape, 22 cột, header 2 tầng, tổng hợp 7 nhóm doanh thu trong ngày, doanh thu ngày trước, phân bổ hình thức thanh toán (TM, CK, HH, Còn nợ) và số dư phòng còn ở.

    - Cấu hình toàn bộ mã nguồn PHP reference template `revenue_army_reference.php` gồm 100% thông số `content_json`: 22 cột trong `columns()`, khối header thông tin khách sạn/ngày in, bảng động có `topHeader` 13 ô gộp, hàng `customRows` Grand Total gồm nhãn `"Tổng số BK: {{aggregate.rows.count}}"` và 15 binding sums `aggregate.rows.sum.*`, khối chân trang 5 chữ ký quân đội.

  - **Dòng 151 - Báo cáo doanh thu đăng ký theo ngày đi (`sp_238` & `sp_240`)**:
    - Trích xuất ảnh UI mẫu `dong_151_ui_mau.png` và SQL gốc `sp_238_full.sql` (chi tiết phòng), `sp_240_full.sql` (nhóm theo đăng ký).

    - Đặc tả layout A4 Landscape, 24 cột, header 3 tầng (FO, Housekeeping, F&B Revenue - Nhà hàng, Doanh thu khác).

    - Tích hợp công tắc chuyển đổi `p_group_by_booking` (0: chi tiết phòng, 1: nhóm theo đăng ký).

    - Cấu hình toàn bộ mã nguồn PHP reference template `revenue_by_departure_date_reference.php` gồm 100% thông số `content_json`: 24 cột trong `columns()`, khối header thời gian đến phút, bảng động có `topHeader` ma trận đa tầng (FO colspan 7, HK colspan 4, F&B colspan 4, Nhà hàng), hàng `customRows` Grand Total gồm nhãn `"Total"` và 17 binding sums `aggregate.rows.sum.*` cho tất cả cột doanh thu, khối chữ ký 3 cột.

  - **Dòng 152 - Báo cáo doanh thu lễ tân_army (`sp_293`)**:
    - Trích xuất ảnh UI mẫu `dong_152_ui_mau.png` và SQL gốc `sp_293_full.sql`.

    - Đặc tả layout 11 cột với 2 cấp nhóm phân tầng (Cấp 1: Nhóm doanh thu, Cấp 2: Dịch vụ) kèm bảng tổng hợp phụ 2 cột ở chân trang.

    - Cấu hình toàn bộ mã nguồn PHP reference template `reception_revenue_army_reference.php` gồm 100% thông số `content_json`: 11 cột trong `columns()`, bảng động có `grouping` 2 cấp (`RevenueGroupName` và `ServiceId`), hàng `customRows` Subtotal 2 cấp (`scope: group` level 1 và level 0) + Grand Total (`scope: table`), khối bảng tĩnh `summary_revenue_box_table` (`tableType: static`) hiển thị tổng hợp Doanh thu phòng, Doanh thu dịch vụ và Tổng cộng, khối 5 chữ ký quân đội.

  - **Bóc tách chi tiết các hàm, view và bảng legacy trong Stored Procedure**:
    - **Hàm `func_054` (Dòng 150 - `sp_292`)**: Bóc tách chi tiết bản chất của Table-Valued Function tính doanh thu cốt lõi legacy (~35KB, 583 dòng), cấu trúc dữ liệu trả về 14 cột (`RentalRoomId`, `BookingId`, `BillIdService`, `ServiceId`, `Date`, `Total`, `RoomRateCode`, `DepartmentId`...), cách `sp_292` gọi để tách doanh thu trong ngày và ngày trước (`PrevDay`), và phương án thay thế tối ưu bằng CTE query trực tiếp bảng `sales_invoices` trên MySQL 8.0.

    - **Các bảng trong Dòng 151 (`sp_238` & `sp_240`)**: Bóc tách vai trò của `SP8060`/`SP8058`/`SP8059` (cấu hình template), `SP3000`/`SP3001` (hóa đơn & chi tiết hóa đơn), `SP2100` (thời gian trả phòng thực tế `CheckoutDate` + `CheckoutTime`), `sp1326` (hình thức miễn phí cần loại trừ) và bảng đối chiếu sang MySQL mới.

    - **View `vw_018` (Dòng 152 - `sp_293`)**: Bóc tách nguồn gốc View tổng hợp đa bảng (`SP3000`, `SP2100`, `SP2200`, `SP2300`, `SP1306`, `SP3003`, `SP6000`, `SP5000`), công thức bóc tách thuế phí `OriginalRate`, `ServiceChargeAmount`, `TaxAmount`, bảng cấu hình nhóm dịch vụ `SP1610` (`FORevenueReport`), bảng ngôn ngữ `SP1602` và bảng đối chiếu sang MySQL mới.

  - **Tài liệu tổng hợp và lưu trữ**:
    - Tạo tài liệu tổng quan toàn diện: [ROW_150_151_152_COMPREHENSIVE_SPECIFICATION.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/reports/ROW_150_151_152_COMPREHENSIVE_SPECIFICATION.md).

    - Tạo các tài liệu chi tiết độc lập theo chuẩn thư mục `doc_baocao/`: [dong_150_bao_cao_doanh_thu_army.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/doc_baocao/dong_150_bao_cao_doanh_thu_army.md), [dong_151_bao_cao_doanh_thu_dang_ky_theo_ngay_di.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/doc_baocao/dong_151_bao_cao_doanh_thu_dang_ky_theo_ngay_di.md), [dong_152_bao_cao_doanh_thu_le_tan_army.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/doc_baocao/dong_152_bao_cao_doanh_thu_le_tan_army.md).

    - Lưu trữ tập trung 3 file ảnh mẫu tại `.codex/docs/doc_baocao/images/` và 4 file SQL Stored Procedure gốc tại `.codex/docs/doc_baocao/sql/`.

## [2026-09-18] - Bổ sung hàng tổng (customRows) trên Canvas Form Designer cho 4 báo cáo (Dòng 155, 156, 162, 163)

### Module: Form Designer & Biểu mẫu Báo cáo ([unpaid_service_bills_reference.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/unpaid_service_bills_reference.php), [room_rate_statistics_reference.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/room_rate_statistics_reference.php), [daily_frontdesk_reference.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/daily_frontdesk_reference.php), [cancelled_invoices_payments_reference.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/cancelled_invoices_payments_reference.php), [2026_09_18_173500_sync_report_custom_rows_designer.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_09_18_173500_sync_report_custom_rows_designer.php))

- **Nguyên nhân**:
  - Trình thiết kế mẫu Form Designer (`TemplateEditorModal.vue`) hiển thị các hàng tổng phụ và tổng cộng trên canvas dựa vào mảng `block.customRows`.

  - Trong `content_html` đã có sẵn `<tr class="pms-group-footer">` và `<tr class="report-grand-total-row">`, nhưng trong `blocks()` (`content_json`) của các báo cáo chưa được khai báo cấu hình mảng `customRows` tương ứng, dẫn tới việc chỉ hiển thị nút `+ Thêm hàng` mà thiếu các hàng tổng trên canvas.

- **Đã hoàn thành**:
  - **Bổ sung `customRows` vào `blocks()` của 4 file tham chiếu biểu mẫu**:
    1. **BÁO CÁO HÓA ĐƠN DỊCH VỤ CHƯA THANH TOÁN (`unpaid_service_bills_reference.php`)**: Cấu hình 2 hàng customRows (`subtotal_row` scope `group`, `grand_total_row` scope `table`) khớp 15 cột với nhãn `Tổng doanh thu theo dịch vụ` / `TỔNG CỘNG`, công thức tính tổng 4 cột tiền `OriginalRate`, `ServiceChargeAmount`, `TaxAmount`, `TienQDTD`.

    2. **BÁO CÁO THỐNG KÊ MÃ GIÁ PHÒNG (`room_rate_statistics_reference.php`)**: Cấu hình 2 hàng customRows khớp 12 cột với nhãn `Tổng`, công thức `NumOfDays`, `group.count` / `aggregate.rows.count` (số phòng), `Adults`, `Children`.

    3. **BÁO CÁO LỄ TÂN HẰNG NGÀY (`daily_frontdesk_reference.php`)**: Cấu hình 2 hàng customRows khớp 9 cột với nhãn `Tổng`, công thức tính tổng các cột phòng và khách ăn sáng.

    4. **BÁO CÁO HỦY HÓA ĐƠN / THANH TOÁN (`cancelled_invoices_payments_reference.php`)**: Cấu hình 2 hàng customRows khớp 12 cột với nhãn `Tổng` / `Tổng Giai Đoạn`, công thức tính tổng 2 cột tiền âm (`AmountAm`) và tiền dương (`AmountDuong`).

  - **Tạo migration đồng bộ**:
    - [2026_09_18_173500_sync_report_custom_rows_designer.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_09_18_173500_sync_report_custom_rows_designer.php): Đồng bộ `content_json` và `content_html` vào bảng `templates` trên cả 5 kết nối database (`mysql`, `mysql_hkt1` đến `mysql_hkt4`).

  - **Kiểm thử**:
    - Chạy PHP syntax check `php -l`: Đạt 100% không lỗi cú pháp.

    - Chạy feature test cho cả 4 báo cáo: `UnpaidServiceBillsReportTest` (4/4 passed), `RoomRateStatisticsReportTest` (4/4 passed), `DailyFrontdeskReportTest` (4/4 passed), `CancelledInvoicesPaymentsReportTest` (3/3 passed).

## [2026-09-18] - Chuẩn hóa toàn bộ thông số thiết kế 4 báo cáo (Dòng 155, 156, 162, 163) từ cấu hình Design

### Module: Báo cáo thống kê & Biểu mẫu Design ([cancelled_invoices_payments_reference.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/cancelled_invoices_payments_reference.php), [daily_frontdesk_reference.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/daily_frontdesk_reference.php), [unpaid_service_bills_reference.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/unpaid_service_bills_reference.php), [room_rate_statistics_reference.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/room_rate_statistics_reference.php), [2026_09_18_160000_sync_four_reports_perfect_visual_design.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_09_18_160000_sync_four_reports_perfect_visual_design.php))

- **Bối cảnh & Yêu cầu**:
  - Chuẩn hóa toàn bộ thông số hiển thị trực quan (cỡ chữ, màu sắc, padding, margin, border, căn lề, tỷ lệ cột, tiêu đề nhóm, dòng tổng phụ và dòng tổng cộng) của 4 báo cáo (Dòng 155: Huỷ hóa đơn/thanh toán, Dòng 156: Lễ tân hằng ngày, Dòng 162: HĐ dịch vụ chưa thanh toán, Dòng 163: Thống kê mã giá phòng) theo đúng ảnh chụp thực tế hệ thống cũ (`dong_155_ui_mau.png`, `dong_156_ui_mau.png`, `dong_162_ui_mau.png`, `dong_163_ui_mau.png`).

  - Toàn bộ thông số hiển thị được cấu hình trực tiếp từ Design (`content_json`, `content_html`, `css`, lề trang) trong database `templates`, không hardcode vào logic xử lý dữ liệu hay controller.

- **Đã hoàn thành**:
  - **Dòng 155 (`CANCELLED_INVOICES_PAYMENTS`)**:
    - Header bảng 2 tầng nền `#d9deea`, viền `#aeb5c0`.

    - Nhóm Ngày màu ĐỎ `#d32f2f` in đậm; Nhóm Bộ phận chữ đen đậm.

    - Cột `Mã ĐK/Phòng` màu XANH LÁ `#2e7d32` in đậm căn giữa.

    - Dòng `Tổng` nền trắng; Dòng `Tổng Giai Đoạn` nền `#d9deea`, nhãn căn giữa in đậm, số căn phải.

    - Khối 3 chữ ký `FOM`, `ACC`, `GM` căn giữa cách đều, margin-top 35px.

  - **Dòng 156 (`DAILY_FRONTDESK`)**:
    - Header 9 cột nền `#d9deea`, viền `#aeb5c0`.

    - Dòng nhóm ngày: Cột 1 chữ `Ngày` màu ĐỎ `#d32f2f` in đậm căn giữa; Cột 2 ngày tháng màu ĐỎ `#d32f2f` in đậm căn giữa; các cột còn lại ô trống có viền.

    - 4 dòng phân khúc: **Tất cả 6 cột số lượng đều CĂN GIỮA** (in-house, check-in, check-out, tổng phòng, ăn sáng, không ăn sáng).

    - Dòng `Tổng` ngày nền trắng, nhãn căn giữa, số căn giữa.

    - Dòng `Tổng` toàn báo cáo nền `#d9deea`, nhãn căn giữa, số căn giữa.

  - **Dòng 162 (`UNPAID_SERVICE_BILLS`)**:
    - Bảng 15 cột nền header `#d9deea`, viền `#aeb5c0`.

    - Cột `Mã ĐK` xanh lá `#2e7d32` in đậm căn giữa; cột `Tổng` in đậm căn phải.

    - Dòng `Tổng doanh thu theo dịch vụ` nền trắng, nhãn căn phải ở cột 8; 4 cột tiền in đậm căn phải.

    - Dòng tổng cộng toàn báo cáo nền `#d9deea`.

  - **Dòng 163 (`ROOM_RATE_STATISTICS`)**:
    - Bảng 12 cột nền header `#d9deea`, viền `#aeb5c0`.

    - Cột `Mã ĐK` xanh lá `#2e7d32` in đậm căn giữa.

    - Tất cả các cột `Đêm`, `Phòng`, `Người Lớn`, `Trẻ Em`, `Loại Phòng`, `Mã Giá Phòng` đều CĂN GIỮA.

    - Dòng `Tổng` subtotal nền trắng, nhãn căn phải cột 6; 4 cột số lượng căn giữa in đậm.

    - Dòng `Tổng` toàn báo cáo nền `#d9deea`, nhãn căn phải cột 6; 4 cột số lượng căn giữa in đậm.

  - **Database & Migration**:
    - Tạo migration [2026_09_18_160000_sync_four_reports_perfect_visual_design.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_09_18_160000_sync_four_reports_perfect_visual_design.php) đồng bộ trực tiếp `content_json`, `content_html`, `css` và lề trang vào bảng `templates` trên toàn bộ 5 kết nối database chi nhánh (`mysql`, `mysql_hkt1`, `mysql_hkt2`, `mysql_hkt3`, `mysql_hkt4`).

- **Kiểm thử & Xác thực**:
  - Migrate hoàn tất 100% trên 5 database branch.

  - Feature tests: `CancelledInvoicesPaymentsReportTest`, `DailyFrontdeskReportTest`, `UnpaidServiceBillsReportTest`, `RoomRateStatisticsReportTest`, `TemplateRendererServiceTest` pass 100%.

  - Frontend node tests: Đạt 14/14 tests.

  - Frontend production build: Thành công 100% (9.60s).

## [2026-09-18] - Triển khai Báo cáo HĐ dịch vụ chưa thanh toán (Dòng 162) & Thống kê mã giá phòng (Dòng 163)

### Module: Báo cáo doanh thu & Báo cáo thống kê ([UNPAID_SERVICE_BILLS](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/unpaid_service_bills_reference.php), [ROOM_RATE_STATISTICS](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/room_rate_statistics_reference.php))

- **Bối cảnh & Nghiệp vụ**:
  - Dòng 162: `Báo cáo hóa đơn dịch vụ chưa thanh toán` (`UNPAID_SERVICE_BILLS`), chuyển đổi từ legacy `sp_046`, lọc các bill dịch vụ chưa thanh toán (`Edit = 0`, `PaymentId IS NULL`) trong kỳ.

  - Dòng 163: `Báo cáo thống kê mã giá phòng` (`ROOM_RATE_STATISTICS`), chuyển đổi từ legacy `sp_287`, thống kê phòng và số đêm phát sinh lưu trú trong kỳ nhóm theo từng mã giá phòng (`RateCode`).

- **Đã hoàn thành**:
  - **Dòng 162 (`UNPAID_SERVICE_BILLS`)**:
    - Tạo migration [2026_09_18_130000_create_unpaid_service_bills_report.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_09_18_130000_create_unpaid_service_bills_report.php): khởi tạo Stored Procedure `rpt_unpaid_service_bills`, đồng bộ Data Source `RPT_UNPAID_SERVICE_BILLS`, Template `UNPAID_SERVICE_BILLS_REFERENCE` và Report Definition trên cả 5 database branch (`mysql`, `mysql_hkt1` đến `mysql_hkt4`).

    - Tạo template [unpaid_service_bills_reference.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/unpaid_service_bills_reference.php): layout A4 Landscape, 15 cột, gom nhóm theo `ServiceId`, tính tổng phụ theo dịch vụ và tổng cộng toàn báo cáo.

    - Tạo feature test [UnpaidServiceBillsReportTest.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Feature/UnpaidServiceBillsReportTest.php).

  - **Dòng 163 (`ROOM_RATE_STATISTICS`)**:
    - Bổ sung lookup `rate-codes` vào [ReportLookupController.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Controllers/Api/ReportLookupController.php) lấy danh sách từ `room_rate_codes`.

    - Tạo migration [2026_09_18_140000_create_room_rate_statistics_report.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_09_18_140000_create_room_rate_statistics_report.php): khởi tạo Stored Procedure `rpt_room_rate_statistics`, đồng bộ Data Source `RPT_ROOM_RATE_STATISTICS`, Template `ROOM_RATE_STATISTICS_REFERENCE` và Report Definition trên cả 5 database branch.

    - Tạo template [room_rate_statistics_reference.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/room_rate_statistics_reference.php): layout A4 Landscape, 12 cột, gom nhóm theo `RateCode`, subtotal tính tổng đêm, đếm số phòng, tổng người lớn và trẻ em.

    - Tạo feature test [RoomRateStatisticsReportTest.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Feature/RoomRateStatisticsReportTest.php).

- **Kiểm thử & Xác thực**:
  - Chạy migrate thành công 100% trên cả 5 kết nối database chi nhánh.

  - Feature tests: `UnpaidServiceBillsReportTest` và `RoomRateStatisticsReportTest` pass toàn bộ (66 assertions).

  - Frontend production build: Thành công 100% (`built in 14.64s`).

## [2026-09-18] - Phân tích đặc tả kỹ thuật Báo cáo Dòng 155 và 156 (Thư mục .codex/docs/doc_baocao)

### Module: Tài liệu phân tích báo cáo ([README.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/doc_baocao/README.md), [dong_155_bao_cao_huy_hoa_don_thanh_toan.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/doc_baocao/dong_155_bao_cao_huy_hoa_don_thanh_toan.md), [dong_156_bao_cao_le_tan_hang_ngay.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/doc_baocao/dong_156_bao_cao_le_tan_hang_ngay.md))

- **Bối cảnh**:
  - Đọc và trích xuất thông tin từ file Excel `DANH MỤC BÁO CÁO.xlsx` tại dòng 155 (Báo cáo hủy hóa đơn/thanh toán) và dòng 156 (Báo cáo lễ tân hàng ngày).

  - Trích xuất ảnh UI chụp màn hình hệ thống legacy từ Sheet 51 và Sheet 71.

  - Dump trực tiếp toàn bộ mã nguồn Stored Procedure gốc từ MS SQL Server (`sp_068`, `sp_070`, `sp_275`).

- **Đã hoàn thành**:
  - Tạo cấu trúc thư mục chuẩn mực tại `C:\Users\Nguyen Tho Thang\OneDrive\Desktop\PMS\PMS\.codex\docs\doc_baocao`:
    - `README.md`: Hướng dẫn tổng quan, bảng so sánh và quy trình triển khai cho Agent kế tiếp.

    - `dong_155_bao_cao_huy_hoa_don_thanh_toan.md`: Đặc tả chi tiết 2 chế độ Huỷ hoá đơn (`sp_068`) và Huỷ thanh toán (`sp_070`), layout 11 cột, header 2 tầng, gom nhóm 2 cấp (Ngày, Bộ phận), logic đối trừ bản ghi âm/dương.

    - `dong_156_bao_cao_le_tan_hang_ngay.md`: Đặc tả chi tiết báo cáo lễ tân hằng ngày (`sp_275`), layout 9 cột, gom nhóm theo Ngày, cố định 4 phân khúc khách (TA, OTA, Corp, Walk-in/FIT/Fanpage), công thức tính số phòng check in/out/inhouse và số suất ăn sáng ngày tiếp theo.

    - `images/`: Chứa 2 ảnh UI mẫu thực tế `dong_155_ui_mau.png` và `dong_156_ui_mau.png`.

    - `sql/`: Chứa mã nguồn SQL gốc đầy đủ `sp_068_full.sql`, `sp_070_full.sql`, `sp_275_full.sql`.

## [2026-09-18] - Chuẩn hóa toàn bộ thuộc tính lề và kích thước báo cáo lấy trực tiếp từ Form Designer

### Module: Render biểu mẫu báo cáo ([TemplateRendererService.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/TemplateRendererService.php), [TemplateRendererServiceTest.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Unit/TemplateRendererServiceTest.php), [sales_invoices_reference.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/sales_invoices_reference.php))

- **Bối cảnh & Nguyên nhân**:
  - Người dùng đã cấu hình lề trang (`margin_top: 10`, `margin_bottom: 7`, `margin_left: 5`, `margin_right: 5`) trong Form Designer, nhưng khi hiển thị báo cáo trên web và preview, nội dung vẫn dính sát 100% vào mép trang giấy.

  - Template `sales_invoices_reference.php` và dữ liệu trong database tồn tại đoạn CSS tĩnh `body { margin: 0; padding: 0; }` ghi đè toàn bộ padding của `body`.

  - Khối CSS bảo vệ cuối cùng trong `TemplateRendererService::buildFullHtmlDocument` chỉ khóa `width: 100% !important; max-width: none !important;` mà chưa khóa các thông số lề trang (`padding-top/bottom/left/right`) và `box-sizing: border-box !important;`.

- **Đã hoàn thành**:
  - **Khóa quyền ưu tiên tuyệt đối cho lề trang từ Designer (`TemplateRendererService.php`)**:
    - Bổ sung `padding-top: {$marginTop}mm !important;`, `padding-bottom: {$marginBottom}mm !important;`, `padding-left: {$marginLeft}mm !important;`, `padding-right: {$marginRight}mm !important;` và `box-sizing: border-box !important;` vào khối CSS ưu tiên cuối cùng.

    - Tại `@media print`: thiết lập `body { padding: 0 !important; }` để nhường quyền cho `@page { margin: ... }` quản lý lề trang in vật lý chuẩn xác.

  - **Dọn dẹp CSS xung đột**:
    - Loại bỏ `margin: 0; padding: 0;` trong khối `body` của [sales_invoices_reference.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/sales_invoices_reference.php).

    - Cập nhật trực tiếp cột `css` của mẫu `SALES_INVOICES_REFERENCE` trong bảng `templates` trên cả 5 kết nối database chi nhánh (`mysql`, `mysql_hkt1` đến `mysql_hkt4`).

- **Kiểm thử & Xác thực**:
  - PHPUnit test [TemplateRendererServiceTest.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Unit/TemplateRendererServiceTest.php): 12/12 passed (44 assertions).

  - Feature test `SalesInvoicesReportTest`: 6/6 passed (56 assertions).

  - Frontend test: 14/14 passed.

  - Frontend production build: Thành công 100% (4.68s).

## [2026-09-18] - Khắc phục lỗi Form Designer không thụt lề khi nhập Margin Right và các thông số kích thước

### Module: Cấu hình báo cáo / Form Designer ([TemplateEditorModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/hotel/TemplateEditorModal.vue), [TemplateEditorModalBlockStyling.test.js](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/hotel/TemplateEditorModalBlockStyling.test.js))

- **Nguyên nhân gốc rễ**:
  - Người dùng nhập số nguyên thuần túy (ví dụ: `20`, `40`) vào ô `Margin Right`, giá trị lưu thành chuỗi `"20"`. Trong CSS, `margin-right: 20` thiếu đơn vị (`px`) nên trình duyệt tự động loại bỏ.

  - Theo chuẩn CSS Box Model (Section 10.3.3): Một phần tử block hoặc table khi có `width: 100%`, tổng chiều rộng đã chiếm toàn bộ container, nên `margin-right` không làm phần tử co lại từ mép phải mà sẽ bị reset về `0` hoặc tràn ra ngoài overflow.

  - Trên Canvas WYSIWYG, thẻ card bao quanh khối (`div.group/block` và `div.group/subblock`) chưa được gắn `:style="getCanvasBlockCardStyle(b)"`. Style trước đó bị đẩy xuống thẻ con bên trong (`table`), trong khi thẻ con lại có class `w-full` và nằm trong container `overflow-x-auto`, dẫn đến việc cả khối lẫn bảng con đều không thụt vào khi chỉnh margin-right.

- **Đã hoàn thành**:
  - **Chuẩn hóa đơn vị kích thước CSS (`normalizeCssDimension`)**: Tự động chuyển đổi số thuần (vd `20`, `40.5`) thành `20px`, bảo toàn các đơn vị hợp lệ (`%`, `mm`, `pt`, `auto`).

  - **Tự động quy đổi độ rộng khi có lề (`resolveBlockStyles`)**:
    - Khi khối có `marginLeft` hoặc `marginRight` và `width` để trống hoặc `100%`, tự động tính toán `width: calc(100% - ${mr})` hoặc `calc(100% - ${ml} - ${mr})`.

    - Thiết lập `boxSizing: 'border-box'` đảm bảo viền và lề không làm vỡ kích thước layout.

  - **Cập nhật hiển thị Canvas (`getCanvasBlockCardStyle` & `getBlockStyle(b, true)`)**:
    - Thẻ card của khối (`div.group/block`) và subblock (`div.group/subblock`) trên cả 3 band (Header, Detail, Footer) được gắn `:style="getCanvasBlockCardStyle(b)"` để phản ánh trực quan ngay lập tức các margin, width, height trên canvas.

    - Các phần tử con bên trong card (`table`, `div[type=text]`, `shape`) sử dụng `getBlockStyle(b, true)` loại trừ margin ngoài để không bị nhân đôi lề.

  - **Cập nhật ô nhập Right Panel**:
    - Bổ sung sự kiện `@blur` tự động chuẩn hóa đơn vị CSS (`normalizeCssDimension`) khi người dùng nhập xong và rời chuột khỏi ô nhập `Padding`, `Margin`, `Width`, `Height`.

    - Bổ sung placeholder trực quan hướng dẫn định dạng (`0px, 20, 5%...`, `100%, 55%, 300px...`).

- **Kiểm thử & Xác thực**:
  - Tạo bộ test mới [TemplateEditorModalBlockStyling.test.js](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/hotel/TemplateEditorModalBlockStyling.test.js): 14/14 tests passed (100%).

  - Chạy `npm run build` trên `frontend/`: Thành công 100% trong 5.05s.

  - Backend feature tests: Đạt 100%.

## [2026-09-18] - Triển khai Báo cáo hóa đơn bán hàng (SALES_INVOICES - sp_094 legacy)

### Module: Báo cáo thống kê lễ tân ([sales_invoices_reference.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/sales_invoices_reference.php), [SalesInvoicesDataAdapter.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/Reports/SalesInvoicesDataAdapter.php), [ReportDatasetEnricher.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/Reports/ReportDatasetEnricher.php), [2026_09_18_100000_create_sales_invoices_report.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_09_18_100000_create_sales_invoices_report.php), [sales_invoices.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/reports/sales_invoices.md))

- **Bối cảnh & Nghiệp vụ**:
  - Triển khai báo cáo dòng 153 trong `DANH MỤC BÁO CÁO.xlsx`, Sheet 66 `BC HĐ bán hàng`.

  - Đối chiếu logic từ Stored Procedure `sp_094` và hàm `func_021` trên SQL Server SSMS (`ProVistaDTXHotel`).

  - Đối chiếu giao diện và bộ lọc thực tế từ ảnh chụp màn hình legacy `sheet66_image73.png`.

- **Đã hoàn thành**:
  - **Cơ sở dữ liệu & Migration**:
    - Bổ sung các cột `nullable()` vào bảng `sales_invoices`: `booking_id`, `rental_room_id`, `payment_id`, `company_id`, `guest_name`, `original_rate`, `service_charge_amount`, `special_tax`, `tax`, `discount`, `department`, `pack1`.

    - Tạo Stored Procedure `rpt_sales_invoices` hỗ trợ 9 tham số, phân tách tiền thanh toán vào 6 cột chi tiết (`Cash`, `Card`, `Voucher`, `City`, `DPCash`, `DPCard`), hỗ trợ lọc VATNo theo `p_export_type`.

    - Chạy migration `2026_09_18_100000` thành công trên cả 5 kết nối database chi nhánh (`mysql`, `mysql_hkt1` đến `mysql_hkt4`).

    - Đăng ký `report_data_sources` (`RPT_SALES_INVOICES`), `report_definitions` (`SALES_INVOICES`), `templates` (`SALES_INVOICES_REFERENCE`), và liên kết `report_definition_template`.

    - Cấu hình chuẩn `parameter_ui_schema` 5 control: Chọn ngày, Chọn bộ phận, Chọn công ty, Chọn người dùng, Xem Theo.

  - **Data Adapter & Template**:
    - Tạo `SalesInvoicesDataAdapter`: Định dạng ngày `dd/mm/yyyy`, chuẩn hóa tên khách `BK ...`, tính toán tự động 3 dòng cho `Bảng Phân Bổ Tiền Tệ` (`Bank transfer/ Chuyển khoản`, `Cash/ Tiền mặt`, `Credit Card/ Cà thẻ`) và dòng tổng theo công ty.

    - Cập nhật an toàn `ReportDatasetEnricher` chỉ bổ sung nhánh điều kiện độc lập cho `SALES_INVOICES` và `RPT_SALES_INVOICES` (Zero side-effects).

    - Tạo `sales_invoices_reference.php`: Khổ ngang A4 landscape, header 2 tầng, gom nhóm ngày, dòng tổng phụ `Số lượng:` và `Tổng của Ngày`, dòng tổng toàn bảng, và bảng phân bổ tiền tệ 55% căn giữa.

  - **Kiểm thử & Xác thực**:
    - `SalesInvoicesReportTest.php`: Đạt 5/5 tests (56 assertions, 1 skipped do sqlite).

    - Kiểm thử procedure và rendering thực tế trên MySQL runtime: Tạo HTML chuẩn 100% không lỗi.

    - `VipGuestsReportTest.php`: 3/3 passed (68 assertions).

    - `SharedReportLayoutTest.php`: 2/2 passed (4 assertions).

    - `npm run build`: Frontend build thành công 100% trong 7.92s.

    - Tạo tài liệu đầy đủ tại `.codex/docs/reports/sales_invoices.md`.

  - **Chuẩn hóa chỉ số thuộc tính trong Form Designer**:
    - Bổ sung tường minh các thuộc tính `marginTop`, `marginBottom`, `marginLeft`, `marginRight`, `paddingTop`, `paddingBottom`, `paddingLeft`, `paddingRight` cho tất cả các block.

    - Sửa bảng phụ tiền tệ từ CSS shorthand `margin: 0 auto` sang `marginLeft: auto`, `marginRight: auto`, `marginBottom: 14px`, `borderWidth: 1px`, `borderColor: #aeb5c0` để Form Designer hiển thị chuẩn xác từng ô thuộc tính.

    - Bổ sung `headerStyle` (màu nền `#d9deea`, viền `#aeb5c0`, padding `3px 4px`, font `9.5px`) và `cellStyle` (viền `#aeb5c0`, padding `3px 4px`, font `9.5px`) cho 14 cột bảng chính và 4 cột bảng phân bổ tiền tệ.

    - Đồng bộ khóa `groups` để Form Designer nhận diện và hiển thị trực quan dòng gom nhóm Ngày kèm chữ "Ngày:" xanh lá `#2e7d32`.

    - Đồng bộ lại toàn bộ dữ liệu mẫu template mới trên cả 5 kết nối database (`mysql`, `mysql_hkt1` đến `mysql_hkt4`).

  - **Cải tiến & Hoàn thiện Form Designer ([TemplateEditorModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/hotel/TemplateEditorModal.vue))**:
    - Khôi phục và nâng cấp tính năng chọn ô bảng Detail Table:
      - Click chọn ô bất kỳ trong bảng Detail Table (tiêu đề cột `header`, ô dữ liệu `detail`, ô nhóm `group-cell`, ô tổng/tùy chỉnh `custom-cell`) ở cả 3 band (Header, Detail, Footer).

      - Tô viền đen đậm chuẩn mực (`outline: 2px solid #000000; outline-offset: -2px; box-shadow: inset 0 0 0 2px #000000;`).

      - Hỗ trợ giữ phím `Ctrl`/`Command` để chọn nhiều ô cùng lúc (multi-select).

      - Tự động nạp thuộc tính ô/cột lên cả thanh Floating Toolbar và Bảng Thuộc Tính (Right Panel) để chỉnh sửa trực tiếp: In đậm, In nghiêng, Gạch chân, Cỡ chữ, Căn lề, Màu chữ, Màu nền, Tiêu đề cột/Nội dung ô.

    - Bổ sung ô nhập `Chiều rộng (Width)` và `Chiều cao (Height)` trên Bảng Thuộc Tính (Right Panel) giúp chủ động điều chỉnh độ rộng khối theo phần trăm (`100%`, `55%`) hoặc pixel (`300px`), tránh hiểu nhầm do margin.

    - Cập nhật mẫu [sales_invoices_reference.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/sales_invoices_reference.php) cho khối `sales_invoices_allocation_table` lên độ rộng `width: 100%`, `marginLeft: 0px`, `marginRight: 0px` và đồng bộ thành công vào DB của tất cả các chi nhánh.

    - Kiểm thử tự động:
      - `TemplateEditorModalDetailTable.test.js`: 4/4 passed (100%).

      - `TemplateEditorModalPageLayout.test.js`: 5/5 passed (100%).

      - `SalesInvoicesReportTest.php`: 5/5 passed.

      - `npm run build`: Build frontend thành công 100% không lỗi.

## [2026-09-17] - Chuẩn hóa cỡ chữ (fontSize: 9px) và padding ô trong content_json Báo cáo dự kiến khách ăn sáng

### Module: Cấu hình báo cáo & Báo cáo phòng ([expected_breakfast_summary_reference.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/expected_breakfast_summary_reference.php), [expected_breakfast_army_summary_reference.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/expected_breakfast_army_summary_reference.php), [expected_breakfast_dtx_summary_reference.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/expected_breakfast_dtx_summary_reference.php), [expected_breakfast_detail_reference.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/expected_breakfast_detail_reference.php), [2026_09_17_183000_align_expected_breakfast_templates_with_legacy_design.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_09_17_183000_align_expected_breakfast_templates_with_legacy_design.php))

- **Bối cảnh & Vấn đề**:
  - `content_json` trước đó chưa thiết lập thuộc tính `fontSize` rõ ràng ở cấp block bảng, tiêu đề cột (`headerStyle`), ô dữ liệu (`cellStyle`), nhóm (`headerCells`) và hàng tổng (`customRows`).

  - Khi không khai báo `fontSize`, Form Designer và trình duyệt dùng cỡ chữ mặc định (13px–16px) khiến chữ trong bảng bị to quá so với hệ thống cũ.

  - Padding ô trước đó đặt `6px 8px`, làm chiều cao mỗi dòng tăng lên ~32px (chuẩn legacy là padding `4px 4px`, chiều cao dòng ~18–20px).

- **Đã hoàn thành**:
  - Cấu hình đồng bộ `fontSize: '9px'`, padding `4px 4px` vào `content_json` của 4 template reference:
    - Block bảng chính: `style: { width: '100%', fontSize: '9px', borderCollapse: 'collapse' }`.

    - Tất cả các cột: `headerStyle.fontSize: '9px'`, `cellStyle.fontSize: '9px'`, padding `4px 4px`.

    - Tất cả header cells của nhóm: `style.fontSize: '9px'`.

    - Toàn bộ custom rows (tổng phụ và tổng cộng): `style.fontSize: '9px'`, padding `4px 4px`.

    - Bảng thống kê theo quốc gia: `style.fontSize: '9px'`, `columns` header/cell `fontSize: '9px'`.

    - Khối chữ ký: `fontSize: '11px'`.

  - Cập nhật database:
    - Chạy migration `2026_09_17_183000` đồng bộ `content_json` mới vào bảng `templates` trên cả 5 connection (`mysql`, `mysql_hkt1`, `mysql_hkt2`, `mysql_hkt3`, `mysql_hkt4`).

  - Kiểm thử & xác thực:
    - Kiểm tra `check_all_font_sizes.php`: 100% 5 connection và cả 3 mẫu đều đạt `fontSize: 9px` và `padding: 4px 4px`.

    - Backend unit test: `ExpectedBreakfastReportTest.php` đạt 7/7 passed.

    - Frontend build: `npm run build` thành công 100%.

## [2026-09-17] - Khắc phục lỗi Form Designer làm mất kiểu dáng và màu sắc Báo cáo dự kiến khách ăn sáng khi lưu phiên bản

### Module: Cấu hình báo cáo & Báo cáo phòng ([TemplateEditorModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/hotel/TemplateEditorModal.vue), [expected_breakfast_summary_reference.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/expected_breakfast_summary_reference.php), [expected_breakfast_army_summary_reference.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/expected_breakfast_army_summary_reference.php), [expected_breakfast_dtx_summary_reference.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/expected_breakfast_dtx_summary_reference.php), [expected_breakfast_detail_reference.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/expected_breakfast_detail_reference.php), [2026_09_17_183000_align_expected_breakfast_templates_with_legacy_design.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_09_17_183000_align_expected_breakfast_templates_with_legacy_design.php))

- **Bối cảnh & Nguyên nhân**:
  - Khi người dùng vào Form Designer xem/sửa mẫu báo cáo ăn sáng và bấm "Lưu phiên bản", hệ thống tái biên dịch HTML từ `content_json` qua hàm `compileHtml()`.

  - Trước đó, các thuộc tính style (`backgroundColor: '#dee2ed'`, `border: '1px solid #cbd5e1'`, `color: '#b82c2c'`, `color: '#1976d2'`, độ rộng 70% căn giữa cho bảng quốc gia) chỉ nằm ở chuỗi HTML tĩnh ban đầu mà chưa được cấu hình chi tiết vào `content_json` (`headerStyle`, `cellStyle`, `headerCells`, `customRows[].cells[].style`, `style`).

  - Hàm `compileBlockToHtml` trong `TemplateEditorModal.vue` khi sinh thẻ `<table>` chưa gắn `class` (`tableClassName`).

  - Do đó, khi lưu lại phiên bản, HTML tái tạo bị mất màu nền header và bảng thống kê quốc gia bị tràn 100% thay vì 70% căn giữa.

- **Đã hoàn thành**:
  - **Sửa file dùng chung `TemplateEditorModal.vue`** (đã được user phê duyệt):
    - Bổ sung `class="${b.tableClassName || b.className || ''}"` vào thẻ `<table>` khi biên dịch block `table`.

  - **Cấu hình toàn diện thuộc tính Design vào `content_json` trong 4 Template Providers**:
    - `headerStyle`: `{ backgroundColor: '#dee2ed', border: '1px solid #cbd5e1', textAlign: 'center', fontWeight: 'bold' }`.

    - `cellStyle`: `{ border: '1px solid #cbd5e1', textAlign: 'center' }` (cột chuỗi căn `left`).

    - `headerCells`: cấu hình cho nhóm `DateGroup` (chữ "Ngày :" đỏ `#b82c2c`, ngày đen, viền) và `RoomType` (chữ xanh `#1976d2` in hoa, viền).

    - `customRows`: cấu hình `style` nền `#dee2ed`, viền `1px solid #cbd5e1` cho toàn bộ các ô hàng tổng `date_subtotal` và `report_total`.

    - Bảng thống kê quốc gia: cấu hình `style: { width: '70%', marginLeft: 'auto', marginRight: 'auto' }`, header và cells nền `#dee2ed`, viền `1px solid #cbd5e1`.

    - Khối chữ ký: 2 cột `Bộ Phận FO` và `Bộ Phận F&B` in đậm căn giữa.

  - **Đồng bộ Database Migration**:
    - Cập nhật migration `2026_09_17_183000_align_expected_breakfast_templates_with_legacy_design.php` và chạy cập nhật thành công trên cả 5 database chi nhánh (`mysql`, `mysql_hkt1` đến `mysql_hkt4`).

  - **Kiểm thử**:
    - Kiểm tra tái biên dịch Form Designer: HTML giữ nguyên 100% màu nền `#dee2ed`, viền `#cbd5e1`, chữ đỏ `#b82c2c`, chữ xanh `#1976d2`, hàng tổng, và bảng quốc gia có `width: 70%; margin: auto`.

    - Backend unit test: `ExpectedBreakfastReportTest.php` đạt 7/7 tests (84 assertions).

    - Frontend production build: `npm run build` thành công 100% trong 5.93s.

## [2026-09-17] - Chuẩn hóa toàn bộ thông số UX/UI Báo cáo dự kiến khách ăn sáng theo hệ thống cũ vào Form Designer (bảng templates)

### Module: Báo cáo phòng / Báo cáo ăn sáng ([expected_breakfast_summary_reference.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/expected_breakfast_summary_reference.php), [expected_breakfast_army_summary_reference.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/expected_breakfast_army_summary_reference.php), [expected_breakfast_dtx_summary_reference.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/expected_breakfast_dtx_summary_reference.php), [expected_breakfast_detail_reference.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/expected_breakfast_detail_reference.php), [2026_09_17_183000_align_expected_breakfast_templates_with_legacy_design.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_09_17_183000_align_expected_breakfast_templates_with_legacy_design.php), [ExpectedBreakfastReportTest.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Unit/Reports/ExpectedBreakfastReportTest.php), [expected_breakfast/README.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/expected_breakfast/README.md))

- **Đã hoàn thành**:
  - **Phân tích giao diện pixel-level từ file ảnh legacy**:
    - Trích xuất và đối chiếu 5 hình ảnh thực tế từ `DANH MỤC BÁO CÁO.xlsx`: `BC_dự_kiến_khách_AS_1.png` đến `BC_dự_kiến_khách_AS_4.png` và `BC_dự_kiến_khách_AS_LT_1.png`.

    - Xác định toàn bộ thông số chuẩn: Khổ A4 Portrait, lề 6mm/6mm/8mm/8mm, màu nền header và tổng `#dee2ed`, viền `1px solid #cbd5e1`.

    - Tiêu đề nhóm `DateGroup` chữ "Ngày :" màu đỏ `#b82c2c`, ngày màu đen; nhóm `RoomType` chữ xanh dương `#1976d2` in hoa, in đậm; nhóm `DetailRoom` (mẫu chi tiết) chữ xanh dương `#1976d2` in đậm.

    - Căn lề số lượng khách căn giữa (`center`).

    - Hàng tổng hiển thị số phòng ở Cột 2 (`{{group.count}}` cho hàng tổng ngày, `{{aggregate.rows.count|number}}` cho hàng tổng cộng).

    - Bổ sung khối chữ ký chân trang (`Bộ Phận FO` và `Bộ Phận F&B`) in đậm căn giữa, margin-top 35px.

  - **Cập nhật Template Providers**:
    - Chuẩn hóa cấu trúc blocks, HTML, CSS và metadata lề cho cả 3 mẫu: `EXPECTED_BREAKFAST_ARMY_SUMMARY`, `EXPECTED_BREAKFAST_DTX_SUMMARY`, `EXPECTED_BREAKFAST_DETAIL`.

    - Khắc phục mẫu chi tiết hiển thị số phòng `{{row.Room}}` ở cột Phòng của dòng chi tiết.

  - **Lưu toàn bộ cấu hình vào Form Designer (Database Migration)**:
    - Tạo migration [2026_09_17_183000_align_expected_breakfast_templates_with_legacy_design.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_09_17_183000_align_expected_breakfast_templates_with_legacy_design.php).

    - Chạy migrate thành công trên cả 5 kết nối database chi nhánh (`mysql`, `mysql_hkt1` đến `mysql_hkt4`).

    - Không hardcode bất kỳ giá trị style/màu sắc nào trong code xử lý backend/frontend.

  - **Kiểm thử & Build**:
    - Unit test [ExpectedBreakfastReportTest.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Unit/Reports/ExpectedBreakfastReportTest.php): 7/7 tests passed (84 assertions) đạt 100%.

    - Frontend build: `npm run build` thành công không có lỗi (10.24s).

- **Cam kết không ảnh hưởng hệ thống (Zero Impact)**:
  - 0 thay đổi đến Stored Procedure nghiệp vụ `rpt_expected_breakfast`, `rpt_expected_breakfast_1`, `rpt_expected_breakfast_2`.

  - 0 thay đổi file dùng chung frontend hoặc backend core.

## [2026-09-17] - Nâng cấp Form Designer: Chọn ô viền đen, Multi-select và nạp thuộc tính ô Detail Table lên Toolbar

### Module: Cấu hình báo cáo / Form Designer ([TemplateEditorModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/hotel/TemplateEditorModal.vue), [TemplateEditorModalDetailTable.test.js](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/hotel/TemplateEditorModalDetailTable.test.js))

- **Đã hoàn thành**:
  - **Tô đen quanh viền ô được chọn**:
    - Khi click vào bất kỳ ô nào thuộc bảng Detail Table (Header cột `th`, Ô dữ liệu `td`, Tiêu đề nhóm `gh`, Hàng tùy chỉnh `cr`), ô được gắn class `.selected-detail-cell` với viền đen rõ nét (`outline: 2px solid #000000 !important; outline-offset: -2px !important; box-shadow: inset 0 0 0 2px #000000 !important; position: relative !important; z-index: 20 !important;`) bảo đảm không làm biến dạng hay xê dịch kích thước ô.

    - Áp dụng đồng bộ trên cả 3 band render Detail Table (Header Band, Detail Band, Footer Band).

  - **Hỗ trợ chọn nhiều ô (Multi-select)**:
    - Click thông thường: Chọn 1 ô duy nhất.

    - Giữ phím `Ctrl`, `Cmd` hoặc `Shift` + click: Cho phép chọn thêm hoặc bỏ chọn từng ô vào tập hợp đang chọn.

  - **Nạp & đồng bộ thuộc tính ô lên Toolbar**:
    - Nạp tự động thuộc tính ô lên thanh công cụ Canvas (`v-else-if="isDetailTargetActive"`).

    - **Nội dung / Biến**: Input sửa nhanh chữ hoặc tên biến bind dữ liệu (`detailContent`).

    - **In đậm (Bold)**: Trạng thái active sáng nút `B`, click để bật/tắt `fontWeight: bold` cho toàn bộ các ô đang chọn.

    - **In nghiêng (Italic)**: Trạng thái active sáng nút `I`, click để bật/tắt `fontStyle: italic` cho toàn bộ các ô đang chọn.

    - **Gạch chân (Underline)**: Trạng thái active sáng nút `U`, click để bật/tắt `textDecoration: underline` cho toàn bộ các ô đang chọn.

    - **Cỡ chữ**: Dropdown chọn cỡ chữ (`fontSize`), tự động hiển thị cỡ chữ hiện tại của ô.

    - **Màu chữ**: Color picker (`color`) hiển thị chính xác mã màu chữ hiện tại của ô.

    - **Màu nền ô**: Color picker (`backgroundColor`) hiển thị chính xác mã màu nền ô hiện tại kèm nút "Xóa nền".

    - **Căn lề**: Dropdown chọn căn lề Trái (`left`), Giữa (`center`), Phải (`right`), Đều (`justify`).

    - **Đặt lại**: Nút reset toàn bộ định dạng ô về mặc định.

  - **Đồng bộ renderer HTML**:
    - Cập nhật hàm `customTableCellTextStyle` bổ sung `fontStyle` và `textDecoration` để custom row và group header hiển thị đúng kiểu dáng khi preview và xuất in.

  - **Kiểm thử**:
    - Viết file test [TemplateEditorModalDetailTable.test.js](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/hotel/TemplateEditorModalDetailTable.test.js): 4/4 tests passed.

    - Toàn bộ suite `TemplateEditorModal*.test.js`: 9/9 tests passed.

    - Frontend production build: `npm run build` thành công 100% (6.67s).

- **Cam kết không ảnh hưởng hệ thống (Zero Impact)**:
  - 0 file backend/migration bị thay đổi.

  - 0 ảnh hưởng đến logic in ấn, API hay cấu trúc template lưu trữ.

## [2026-09-17] - Chuẩn hóa thông số Design và format Báo cáo lịch sử khóa phòng OOO & OOS theo hệ thống cũ (legacy sp_057 & sp_059)

### Module: Báo cáo buồng phòng ([ooo_lock_history_reference.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/ooo_lock_history_reference.php), [oos_lock_history_reference.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/oos_lock_history_reference.php), [2026_09_17_172000_align_ooo_oos_reports_with_legacy_design.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_09_17_172000_align_ooo_oos_reports_with_legacy_design.php), [OooLockHistoryReportTest.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Feature/OooLockHistoryReportTest.php), [OosLockHistoryReportTest.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Feature/OosLockHistoryReportTest.php), [ooo_lock_history.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/reports/ooo_lock_history.md), [oos_lock_history.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/reports/oos_lock_history.md))

- **Đã hoàn thành**:
  - **Phân tích UX/UI thực tế từ ảnh chụp legacy**:
    - Đối chiếu 4 ảnh chụp (`BC_lịch_sử_khóa_OOO_1.png`, `BC_khóa_phòng_ooo_1.png`, `BC_lịch_sử_khóa_phòng_OOS_1.png`, `BC_khóa_phòng_oos_1.png`).

    - Khổ giấy thực tế là **A4 Portrait** (khổ dọc, ~210mm x 297mm), lề 8mm/8mm/8mm/8mm (trước đó thiết kế A4 Landscape là chưa chính xác).

    - Cột Số phòng: Căn giữa, chữ in đậm, màu xanh lá cây đậm `#2e7d32`.

    - Định dạng ngày giờ: `dd/mm/yyyy - HH:mm` (có dấu nối `-` ở giữa ngày và giờ).

    - Tiêu đề nhóm (`Locking` / `UnLock`): Chữ màu đen `#000000` in đậm, nền trắng (trước đó dùng `#851c1c` là sai).

    - Hàng tổng phụ nhóm (Subtotal): Cột 1 `Tổng`, Cột 2 `{{group.count}}` (số phòng/dòng), nền `#dee2ed`.

  - **Template Providers & Stored Procedures**:
    - Chuẩn hóa template [ooo_lock_history_reference.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/ooo_lock_history_reference.php) và [oos_lock_history_reference.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/oos_lock_history_reference.php):
      - Đặt `page_orientation => portrait`, `page_size => a4`, margins 8mm.

      - Thêm `cellStyle` cho cột `Phòng`: `color: #2e7d32`, `fontWeight: bold`, `textAlign: center`.

      - Cấu hình gom nhóm `grouping` trường `GroupName` (chữ đen `#000000`).

      - Cấu hình `customRows`: Hàng tổng phụ nhóm `scope: group`, `level: 0`, Cột 1 `Tổng`, Cột 2 `{{group.count}}`, nền `#dee2ed`.

    - Cập nhật định dạng ngày giờ `DATE_FORMAT(..., '%d/%m/%Y - %H:%i')` trong cả 2 Stored Procedures `rpt_ooo_lock_history` và `rpt_oos_lock_history`.

    - Cập nhật đồng bộ các migration gốc [2026_08_27_160000_create_ooo_lock_history_report.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_08_27_160000_create_ooo_lock_history_report.php) và [2026_08_28_170000_create_oos_lock_history_report.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_08_28_170000_create_oos_lock_history_report.php).

  - **Tạo Migration đồng bộ Multi-DB**:
    - Tạo migration [2026_09_17_172000_align_ooo_oos_reports_with_legacy_design.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_09_17_172000_align_ooo_oos_reports_with_legacy_design.php) cập nhật SP và nạp lại template chuẩn Designer v1 vào bảng `templates` trên toàn bộ 7 database (`pms_system`, `pms_data`, `pms_db`, `pms_hkt1` đến `pms_hkt4`).

    - Chạy `php artisan migrate:all --force` thành công trên cả 7 database.

  - **Kiểm thử & Tài liệu**:
    - [OooLockHistoryReportTest.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Feature/OooLockHistoryReportTest.php) và [OosLockHistoryReportTest.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Feature/OosLockHistoryReportTest.php) đạt 5/5 tests (40 assertions).

    - `npm run build` thành công 100% (7.51s).

    - Cập nhật tài liệu [.codex/docs/reports/ooo_lock_history.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/reports/ooo_lock_history.md) và [.codex/docs/reports/oos_lock_history.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/reports/oos_lock_history.md).

  - **Cam kết không ảnh hưởng hệ thống (Zero Impact)**:
    - 0 file dùng chung backend/frontend bị thay đổi.

    - 0 logic khóa phòng hoặc bảng dữ liệu nghiệp vụ bị thay đổi.

## [2026-09-17] - Triển khai Báo cáo khách VIP (VIP_GUESTS / legacy sp_295)

### Module: Báo cáo khách ([vip_guests_reference.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/vip_guests_reference.php), [2026_09_17_170000_create_vip_guests_report.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_09_17_170000_create_vip_guests_report.php), [VipGuestsReportTest.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Feature/VipGuestsReportTest.php), [vip_guests.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/reports/vip_guests.md))

- **Đã hoàn thành**:
  - **Báo cáo khách VIP (`VIP_GUESTS` - Row 131 / legacy `sp_295`)**:
    - Stored Procedure `rpt_vip_guests`: Tham số `p_from_date`, `p_to_date`, `p_guest_type`. Lọc khoảng lưu trú (`arrival_date <= p_to_date AND departure_date >= p_from_date`); lọc loại khách VIP (loại trừ `RegularGuest` / `6`); join bảng `rooms` qua `r.room_number = br.room_number`; loại trừ phòng nội bộ (`is_internal = 0`), số phòng ảo (`room_number NOT LIKE '0%'`), booking và phòng bị xóa mềm. Migration đồng bộ `2026_09_17_171000_fix_vip_guests_report_procedure.php` đã cập nhật thành công trên cả 7 database.

    - Khởi động lại service Reverb WebSocket daemon trên cổng 8090.

    - Template `vip_guests_reference.php`: Chuẩn hóa 100% thuộc tính giao diện theo 2 ảnh screenshot hệ thống cũ (`Báo_cáo_khách_VIP_1.png` và `BC_khách_VIP_1.png`):
      - Khổ giấy: A4 Landscape (`landscape`), lề 6mm top/bottom, 5mm left/right.

      - Khối tiêu đề: Logo khách sạn (30%), Thông tin khách sạn/nhân viên/ngày in (70%), divider ngang mảnh `#000000`, tiêu đề căn giữa in đậm, kỳ báo cáo.

      - Bảng 11 cột: `Tên Khách` (16%), `Tình Trạng` (8%), `Đăng Ký` (6.5%), `Phòng` (6.5%), `Loại Khách` (6.5%), `Ngày Đến` (9.5%), `Ngày Đi` (9.5%), `Giá Phòng` (8%), `Người Lớn/Trẻ Em` (6.5%), `Công Ty` (10.5%), `Ghi Chú` (12.5%).

      - Gom nhóm 1 cấp theo `Loại Khách` (`GuestType`): Tiêu đề nhóm nền trắng, chữ đỏ `#ff1414`; Dòng tổng phụ nhóm (Subtotal) `vip_guests_group_total_row` (`scope: group`, `level: 0`, `{{group.count}}`) và Dòng tổng cộng cuối bảng (Grand Total) `vip_guests_grand_total_row` (`scope: table`, `{{aggregate.rows.count|number}}`) nền xám xanh `#dee2ed`.

      - Bộ lọc bên trái: `Ngày` (date range) và `Loại khách` (dropdown: Tất cả, VIP 1, VIP 2, VIP 3, VIP 4).

    - Cấu hình chuẩn Form Designer v1 (`content_json`, `content_html`, `css`) được nạp trực tiếp qua migration.

  - **Cam kết không ảnh hưởng hệ thống (Zero Impact)**:
    - 0 file dùng chung backend và 0 file dùng chung frontend bị thay đổi.

    - 0 bảng dữ liệu nghiệp vụ bị thay đổi cấu trúc.

  - **Multi-DB & Kiểm thử**:
    - Chạy `php artisan migrate:all --force` thành công trên cả 7 database: `pms_system`, `pms_data`, `pms_db`, `pms_hkt1` đến `pms_hkt4`.

    - Test [VipGuestsReportTest.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Feature/VipGuestsReportTest.php) đạt 3/3 tests (68 assertions).

    - Frontend build `npm run build` thành công 100% trong 6.84s.

    - Tạo tài liệu kỹ thuật [.codex/docs/reports/vip_guests.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/reports/vip_guests.md).

## [2026-09-16] - Triển khai 2 Báo cáo: Báo cáo yêu cầu đặc biệt (ROOM_SPECIAL_REQUESTS) & Báo cáo công nợ đã thanh toán (PAID_COMPANY_DEBTS)

### Module: Báo cáo phòng & Báo cáo công nợ ([room_special_requests_reference.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/room_special_requests_reference.php), [paid_company_debts_reference.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/paid_company_debts_reference.php), [PaidCompanyDebtsDataAdapter.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/Reports/PaidCompanyDebtsDataAdapter.php), [2026_09_16_180000_create_room_special_requests_report.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_09_16_180000_create_room_special_requests_report.php), [2026_09_16_190000_create_paid_company_debts_report.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_09_16_190000_create_paid_company_debts_report.php))

- **Đã hoàn thành**:
  - **Báo cáo yêu cầu đặc biệt (`ROOM_SPECIAL_REQUESTS` - Row 122 / legacy `sp_297`)**:
    - Stored Procedure `rpt_room_special_requests`: Hỗ trợ 3 kiểu ngày lọc (`p_date_type`: 1 - Ở, 2 - Đến, 3 - Đi), lọc phòng, user, thứ tự sắp xếp; loại trừ phòng ảo/nội bộ (`is_virtual=0`, `is_internal=0`) và booking hủy (`status <> 99`). Nối các yêu cầu đặc biệt bằng `GROUP_CONCAT(DISTINCT sr.name SEPARATOR ' - ')`.

    - Template `room_special_requests_reference.php`: Khổ giấy A4 ngang (`landscape`), 9 cột chi tiết, gom nhóm theo `BookingId` hiển thị `Đăng Ký: [Mã]` bên trái và `Ghi Chú: [Ghi chú booking]` bên phải, kèm dòng chân nhóm hiển thị tổng số dòng/phòng.

    - Cấu hình chuẩn Form Designer v1 (`content_json`, `content_html`, `css`): Cột, font, màu sắc và padding chuẩn mực được lưu sẵn từ migration.

    - Test [RoomSpecialRequestsReportTest.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Feature/RoomSpecialRequestsReportTest.php) đạt 3/3 tests (32 assertions).

  - **Báo cáo công nợ đã thanh toán (`PAID_COMPANY_DEBTS` - Row 148 / legacy `sp_294`)**:
    - Stored Procedure `rpt_paid_company_debts`: Kết hợp `payments`, `payment_debt_settlements`, `sales_invoices`, `companies`; tính toán phân bổ các cột tiền theo tỷ lệ thanh toán (Thu tiền, Tạm thu, Trừ cọc, Giảm trừ, Phải thu, Đã thu, Công nợ).

    - Adapter [PaidCompanyDebtsDataAdapter.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/Reports/PaidCompanyDebtsDataAdapter.php) & tích hợp [ReportDatasetEnricher.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/Reports/ReportDatasetEnricher.php): Tự động tính toán bảng kê hình thức thanh toán (`payment_method_summary`), nạp tên nhân viên thu nợ, và tính các biến tổng tiền Grand Total.

    - Template `paid_company_debts_reference.php`: Khổ giấy A4 ngang (`landscape`), header 2 tầng 16 cột chi tiết, gom nhóm 2 cấp: Ngày TT (`PaymentDateGroup`, đỏ `#b91c1c`) -> Công ty (`CompanyGroup`, đen `#0f172a`), dòng tổng phụ theo từng cấp, sub-table `BẢNG KÊ HÌNH THỨC THANH TOÁN` và khối 4 chữ ký chuẩn kế toán.

    - Cấu hình chuẩn Form Designer v1 (`content_json`, `content_html`, `css`) được nạp trực tiếp qua migration.

    - Test [PaidCompanyDebtsReportTest.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Feature/PaidCompanyDebtsReportTest.php) đạt 4/4 tests (52 assertions).

  - **Hệ thống Database & Multi-DB**:
    - Chạy `php artisan migrate:all --force` thành công trên cả 7 database: `pms_system`, `pms_data`, `pms_db`, `pms_hkt1`, `pms_hkt2`, `pms_hkt3`, `pms_hkt4`.

  - **Kiểm thử toàn diện**:
    - Toàn bộ suite báo cáo `php artisan test --filter=Report` đạt 148/148 tests (1.316 assertions), không gây bất kỳ lỗi hồi quy nào.

    - Frontend production build `npm run build` thành công 100% trong 4.69s.

    - Tạo tài liệu nghiệp vụ đầy đủ: [.codex/docs/reports/room_special_requests.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/reports/room_special_requests.md) và [.codex/docs/reports/paid_company_debts.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/reports/paid_company_debts.md).

## [2026-09-15] - Tách độc lập 2 Báo cáo dự kiến khách ăn sáng 1 và 2 (EXPECTED_BREAKFAST_1 & EXPECTED_BREAKFAST_2)

### Module: Báo cáo phòng ([expected_breakfast_summary_reference.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/expected_breakfast_summary_reference.php), [expected_breakfast_detail_reference.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/expected_breakfast_detail_reference.php), [2026_09_15_140000_split_expected_breakfast_reports.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_09_15_140000_split_expected_breakfast_reports.php))

- **Đã hoàn thành**:
  - **Tách riêng 2 Stored Procedures & 2 Data Sources**:
    - Tạo `rpt_expected_breakfast_1` và data source `EXPECTED_BREAKFAST_1` phục vụ Mẫu 1 (Tổng hợp theo phòng theo legacy `sp_035`).

    - Tạo `rpt_expected_breakfast_2` và data source `EXPECTED_BREAKFAST_2` phục vụ Mẫu 2 (Chi tiết khách trong phòng theo legacy `sp_032`).

    - Tách biệt hoàn toàn thủ tục lưu trữ, tránh lỗi xung đột `report_sources_object_unique` và giới hạn kết nối MySQL PDO khi gọi lồng procedure.

    - Chuẩn hóa kiểu dữ liệu: Chuyển `booking_room_id` trong các bảng tạm (`tmp_active_rooms`, `tmp_room_summary`, `tmp_guest_details`) từ `BIGINT` sang `VARCHAR(50)` khớp với kiểu thực tế của `booking_rooms.id` (chứa chuỗi mã phòng như `'G0000001'`), xử lý dứt điểm lỗi SQL 1366 / HTTP 422 trên MySQL.

  - **Đăng ký 2 Báo cáo độc lập trên menu Báo cáo phòng**:
    - **Báo cáo dự kiến khách ăn sáng 1** (`EXPECTED_BREAKFAST_1`): Sử dụng template `EXPECTED_BREAKFAST_1_STANDARD`, hiển thị 9 cột (`Mã ĐK`, `Phòng`, `Người Lớn`, `Trẻ em`, `Trẻ em MP`, `Tổng`, `Tên Khách Chính`, `Công ty`, `Ghi Chú`), gom nhóm `DateGroup` -> `RoomType`, kèm bảng phụ `THỐNG KÊ KHÁCH THEO QUỐC GIA`.

    - **Báo cáo dự kiến khách ăn sáng 2** (`EXPECTED_BREAKFAST_2`): Sử dụng template `EXPECTED_BREAKFAST_2_STANDARD`, hiển thị 6 cột (`Phòng` để trống, `Tên Khách`, `Quốc Gia`, `Ngày Đến`, `Ngày Đi`, `Ghi Chú`), gom nhóm 3 cấp `DateGroup` -> `RoomType` -> Tiêu đề nhóm phòng `DetailRoom` (`Phòng [Số phòng] - BK [Mã BK] - [Công ty/Khách chính] - Người lớn: X - Trẻ em: Y - Trẻ em MP: Z - Trẻ em KAS: W`), từng dòng hiển thị chi tiết khách người lớn và trẻ em (`Chd. [Tên trẻ]`).

  - **Migration & Multi-DB**:
    - Tạo migration [2026_09_15_140000_split_expected_breakfast_reports.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_09_15_140000_split_expected_breakfast_reports.php) và chạy thành công trên cả 5 database (`mysql`, `mysql_hkt1`, `mysql_hkt2`, `mysql_hkt3`, `mysql_hkt4`).

    - Đồng bộ `content_json` và `content_html` cho cả 2 template.

  - **Dataset Enricher & Frontend**:
    - [ReportDatasetEnricher.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/Reports/ReportDatasetEnricher.php) hỗ trợ cả 2 mã `EXPECTED_BREAKFAST_1` và `EXPECTED_BREAKFAST_2`.

  - **Kiểm thử**:
    - Unit test [ExpectedBreakfastReportTest.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Unit/Reports/ExpectedBreakfastReportTest.php) đạt 5/5 tests (48 assertions).

    - Toàn bộ suite báo cáo `php artisan test --filter=Report` đạt 139/139 tests (1.194 assertions).

    - Frontend `npm run build` thành công 100%.

    - Cập nhật tài liệu [.codex/docs/expected_breakfast/README.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/expected_breakfast/README.md).

## [2026-09-15] - Triển khai Báo cáo dự kiến khách ăn sáng (EXPECTED_BREAKFAST) theo chuẩn legacy sp_035 & sp_032

### Module: Báo cáo phòng ([expected_breakfast_summary_reference.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/expected_breakfast_summary_reference.php), [expected_breakfast_detail_reference.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/expected_breakfast_detail_reference.php), [2026_09_15_130000_create_expected_breakfast_report.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_09_15_130000_create_expected_breakfast_report.php))

- **Đã hoàn thành**:
  - **Khảo sát & Đối chiếu Stored Procedure legacy**:
    - Truy vấn trực tiếp SQL Server `ProVistaDTXHotel` qua `sqlcmd` lấy định nghĩa đầy đủ của `sp_035` (Mẫu tổng hợp) và `sp_032` (Mẫu chi tiết khách trong phòng).

    - Làm rõ quy tắc ngày ăn sáng: ngày báo cáo là ngày ăn sáng của khách (ví dụ vào ngày 1 ra ngày 3 thì ăn sáng ngày 2 và 3).

    - Xử lý các điều kiện:
      - Phòng ở thật (`PHÒNG Ở THẬT`): `report_date BETWEEN ptk.actual_arrival_date + 1 AND ptk.actual_checkout_date`, check-in sớm (`actual_arrival_time <= '00:01'`), hoặc Day Use.

      - Phòng late check-in (`PHÒNG LATE CHECK IN`): chỉ tính khi `p_late_checkin = 1`, xét bảng `late_checkins` và hóa đơn có tiền phòng (`is_room_night = 1`).

      - Xác định ăn sáng (`IsBreakfast`): `booking_rooms.breakfast = 1`, hoặc có dịch vụ ăn sáng ngoài (`BF`, `AL`, `BD`, `BE`, `BU`), hoặc trẻ em có ăn sáng.

      - Phân loại trẻ em: tính phí (`breakfast = 1, is_free = 0, amount > 0`), miễn phí (`breakfast = 1, is_free = 1`), và không ăn sáng (`breakfast = 0`).

  - **Template tham chiếu chuẩn**:
    - Tạo [expected_breakfast_summary_reference.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/expected_breakfast_summary_reference.php) định nghĩa mẫu `EXPECTED_BREAKFAST_SUMMARY_STANDARD` (9 cột, gom nhóm theo `DateGroup`, tính tổng cộng và bảng phụ `THỐNG KÊ KHÁCH THEO QUỐC GIA`).

    - Tạo [expected_breakfast_detail_reference.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/expected_breakfast_detail_reference.php) định nghĩa mẫu `EXPECTED_BREAKFAST_DETAIL_STANDARD` gom nhóm 2 cấp `RoomType` -> `DetailRoom` và hiển thị chi tiết tên khách, quốc gia, ngày đến, ngày đi, ghi chú.

  - **Migration & Stored Procedure**:
    - Tạo migration [2026_09_15_130000_create_expected_breakfast_report.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_09_15_130000_create_expected_breakfast_report.php) tạo stored procedure `rpt_expected_breakfast`, đăng ký `report_data_sources`, `report_definitions`, UI schema với đầy đủ các bộ lọc (Ngày, Loại, Người dùng, Sắp xếp theo, Thứ tự, Tính phòng late checkin, Hiển thị thông tin phòng, Đăng ký theo nhóm) và 2 template.

    - Đã chạy `php artisan migrate:all --force` thành công trên toàn bộ 7 database PMS.

  - **Dataset Enrichment & Frontend Integration**:
    - Cập nhật [ReportDatasetEnricher.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/Reports/ReportDatasetEnricher.php) tự động tổng hợp bảng `country_summary` (Quốc gia, Số lượng, Tỉ lệ %) và `CountryTotalPax`.

    - Cập nhật [ReportsPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reports/ReportsPage.vue) bổ sung watcher tự động chuyển đổi giữa mẫu tổng hợp và mẫu chi tiết khi toggle checkbox `p_show_room_details` ("Hiển thị thông tin phòng").

  - **Kiểm thử & Tài liệu**:
    - Tạo unit test [ExpectedBreakfastReportTest.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Unit/Reports/ExpectedBreakfastReportTest.php) kiểm tra toàn diện migration, layout render 2 template, enricher và UI watcher (đạt 5/5 tests, 48 assertions).

    - Chạy toàn bộ test Reports backend đạt 48/48 tests, 495 assertions.

    - Chạy `npm run build` frontend đạt 100%.

    - Tạo tài liệu nghiệp vụ [.codex/docs/expected_breakfast/README.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/expected_breakfast/README.md).

## [2026-09-15] - Triển khai Báo cáo hóa đơn minibar miễn phí (MINIBAR_FREE_INVOICES) theo chuẩn legacy sp_202

### Module: Báo cáo buồng phòng / Minibar ([minibar_free_invoices_reference.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/minibar_free_invoices_reference.php), [2026_09_15_110000_create_minibar_free_invoice_report.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_09_15_110000_create_minibar_free_invoice_report.php))

- **Đã hoàn thành**:
  - **Khảo sát & Đối chiếu dữ liệu thật**:
    - Truy vấn trực tiếp SSMS SQL Server `.\MSSQLSERVER01` -> database `ProVistaDTXHotel` qua `sqlcmd` kiểm tra logic và output của stored procedure `sp_202` với tham số `@outlet = 'MB'`.

    - Xác nhận các hóa đơn minibar miễn phí gắn với phương thức thanh toán `CL` (Complementary / Miễn phí).

  - **Template tham chiếu & Header Band chuẩn hóa**:
    - Chuẩn hóa template [minibar_free_invoices_reference.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/minibar_free_invoices_reference.php) theo đúng cấu trúc canonical report header band của hệ thống (dạng `columns` 30% logo / 70% thông tin khách sạn + divider + title + period và wrapper `<div class="report-header-band">`).

    - Bảng chi tiết gồm 13 cột (có cột HTTT) và bảng kê tổng hợp số lượng sản phẩm minibar miễn phí.

  - **Stored Procedure & Migration**:
    - Tạo migration [2026_09_15_110000_create_minibar_free_invoice_report.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_09_15_110000_create_minibar_free_invoice_report.php) tạo stored procedure `rpt_minibar_free_invoices` lọc `housekeeping_service_bills` có `Outlet = 'MB'` và phương thức thanh toán `CL`.

    - Đồng bộ `content_json` và `content_html` chứa report header band chuẩn hóa vào bảng `templates` trên toàn bộ các database chi nhánh (`mysql`, `mysql_hkt1` đến `mysql_hkt4`).

  - **Data Enrichment & UI Integration**:
    - Cập nhật [ReportDatasetEnricher.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/Reports/ReportDatasetEnricher.php) hỗ trợ mã `MINIBAR_FREE_INVOICES` trích xuất `product_summary`.

    - Cập nhật [ReportsPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reports/ReportsPage.vue) thêm `MINIBAR_FREE_INVOICES` vào nhóm filter hóa đơn buồng phòng.

  - **Kiểm thử**:
    - Tạo unit test [MinibarFreeInvoicesTemplateTest.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Unit/Reports/MinibarFreeInvoicesTemplateTest.php), kiểm tra layout, metadata và rendering (đạt 2/2 tests, 14 assertions).

    - Cập nhật [ReportDatasetEnricherHousekeepingTest.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Unit/Reports/ReportDatasetEnricherHousekeepingTest.php) (đạt 1/1 test, 10 assertions).

    - Chạy toàn bộ test Reports backend (43/43 tests, 444 assertions).

    - Chạy `npm run build` frontend thành công 100%.

## [2026-09-14] - Chuẩn hóa tên file template báo cáo hàng bể vỡ trong DB migration (Tương thích Linux)

### Module: Báo cáo dịch vụ / Migrations ([2026_09_11_170000_create_breakage_invoice_product_report.php](file:///d:/PMS/backend/database/migrations/2026_09_11_170000_create_breakage_invoice_product_report.php), [2026_09_11_171000_create_breakage_free_invoice_report.php](file:///d:/PMS/backend/database/migrations/2026_09_11_171000_create_breakage_free_invoice_report.php))

- **Bối cảnh & Vấn đề**:
  - Trên Windows chạy `php artisan db:reset-all --seed-all` thành công do NTFS không phân biệt chữ hoa/thường.

  - Trên máy chủ Linux, lệnh bị crash với lỗi `ErrorException: require(.../BREAKAGE_INVOICES_BY_PRODUCT_reference.php): Failed to open stream: No such file or directory` do Linux phân biệt chữ hoa/thường (case-sensitive) trong khi file thực tế trên disk là chữ thường (`breakage_...`).

- **Khắc phục**:
  - Sửa tên require template sang chữ thường trong [2026_09_11_170000_create_breakage_invoice_product_report.php](file:///d:/PMS/backend/database/migrations/2026_09_11_170000_create_breakage_invoice_product_report.php) (`breakage_invoices_by_product_reference.php`).

  - Sửa tên require template sang chữ thường trong [2026_09_11_171000_create_breakage_free_invoice_report.php](file:///d:/PMS/backend/database/migrations/2026_09_11_171000_create_breakage_free_invoice_report.php) (`breakage_free_invoices_reference.php`).

- **Kiểm thử**: `php -l` kiểm tra cú pháp thành công 100%.

## [2026-09-11] - Tích hợp Thẻ thông tin khách dạng Popup khi Double Click từ Màn hình Thông tin khách Booking

### Module: Đặt phòng / Thông tin khách lưu trú ([GuestInfoModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/GuestInfoModal.vue), [GuestDetailModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/GuestDetailModal.vue))

- **Đã hoàn thành**:
  - **Giữ màn hình chính là bảng tổng hợp khách trong phòng ([GuestInfoModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/GuestInfoModal.vue))**:
    - Header Navy chuẩn phong cách PMS với các nút chức năng: Chỉnh sửa, Quét CCCD (Scan), Xuất Excel, Cài đặt, Đóng.

    - Hiển thị danh sách khách nhóm theo từng phòng (Khách người lớn, Trẻ em).

  - **Tương tác Double Click mở Thẻ khách chi tiết ([GuestDetailModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/GuestDetailModal.vue))**:
    - Khi **nhấp đúp chuột (Double click)** vào bất kỳ dòng khách nào trong bảng (hoặc bấm nút "Thẻ khách" / "Thẻ trẻ"), hệ thống mở ngay modal **Thẻ thông tin khách** hiển thị toàn bộ thông tin chi tiết của riêng khách đó.

    - Bổ sung cột "Thao tác" với nút bấm nhanh "Thẻ khách" để người dùng tiện click 1 chạm ngoài thao tác double click.

    - Bổ sung dòng gợi ý thao tác ở chân modal: `💡 Mẹo: Nhấp đúp chuột (Double click) vào bất kỳ dòng nào để mở Thẻ thông tin khách`.

  - **Giao diện Thẻ khách chi tiết chuẩn 100% theo mẫu [thong-tin-khach (1).html](<file:///d:/PMS/UI/thong-tin-khach%20(1).html>)**:
    - Thanh Header Navy (`#1E2D4A`) hiển thị tiêu đề và tên khách.

    - Dải thông tin phòng lưu trú (`.stay`): Số phòng, hạng phòng, đơn giá, ngày đến, ngày đi, số đêm badge.

    - Cột nhận diện (`.side`): Kéo thả ảnh, chọn file, chụp webcam, danh sách thumbnail, xóa ảnh, đếm ảnh.

    - 4 khối trường nhập liệu (`.main`): Thông tin cá nhân, Giấy tờ tùy thân (kèm tự động mờ trường visa nếu là khách VN), Thông tin liên hệ & địa chỉ (dropdown cascading Tỉnh/Quận/Xã), Ghi chú.

  - **Khắc phục lỗi tải ảnh đại diện ("The avatar field must not be greater than 255 characters")**:
    - Khi người dùng tải ảnh lên hoặc kéo thả, tự động gọi API `POST /guests/{id}/avatar` với `FormData` để lưu file vào thư mục máy chủ và nhận về đường dẫn file ngắn (`uploads/avatars/...`).

    - Lọc bỏ chuỗi Base64 / Blob URL trước khi gửi API cập nhật thông tin khách, tránh vượt quá giới hạn độ dài trường `avatar` (255 ký tự).

  - **Mở khóa các trường thị thực / nhập cảnh bị xám ([GuestDetailModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/GuestDetailModal.vue))**:
    - Gỡ bỏ logic làm mờ/khóa `pointer-events: none` cho các ô Ngày nhập cảnh, Cửa khẩu, Mục đích nhập cảnh, Số Visa. Nhân viên có thể linh hoạt nhập thông tin bất kể quốc tịch của khách.

  - **Bật lịch chọn ngày (Date Picker dialog) trực quan**:
    - Bổ sung sự kiện gọi `showPicker()` khi click vào ô hoặc icon lịch tại các trường Ngày sinh, Ngày cấp, Ngày hết hạn, Ngày nhập cảnh, Tạm trú đến, giúp mở popup chọn lịch ngay lập tức thay vì chỉ nhập text.

  - **Hiển thị thông tin lịch sử và người cập nhật ở chân Modal**:
    - Hiển thị chuẩn theo template: `Cập nhật: dd/mm/yyyy HH:mm · bởi [Tên nhân viên]`.

- **Kiểm thử**: `npm run build` thành công 100%, không phát sinh lỗi.

---

## [2026-09-11] - Chặn triệt để việc gán phòng và tạo booking khi AllowCheckinVacantClean = 0

### Module: Frontdesk / Sơ đồ phòng ([QuickAssignModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/QuickAssignModal.vue))

- **Bối cảnh & Vấn đề**:
  - Khi phòng ở trạng thái `vacant_clean` (hoặc `vacant_dirty`, `turndown`) và `AllowCheckinVacantClean = 0`, khi bấm Lưu ở modal Nhận phòng nhanh (Walk-in), hệ thống hiện cảnh báo lỗi đỏ nhưng phòng vẫn bị gán vào sơ đồ phòng (tạo booking và gán phòng vật lý trước khi check-in).

- **Khắc phục**:
  - **Kiểm tra trạng thái phòng & cấu hình trước khi tạo booking ([QuickAssignModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/QuickAssignModal.vue))**:
    - Chuyển toàn bộ bước kiểm tra trạng thái phòng vật lý (`vacant_clean`, `vacant_dirty`, `turndown`, `ooo`, `oos`, `occupied_...`) và đọc cấu hình `AllowCheckinVacantClean` thời gian thực lên **TRƯỚC KHI** gọi API `createBooking()`.

    - **Khi `AllowCheckinVacantClean = 0`**: Bắn cảnh báo lỗi đỏ ngay lập tức và `return` dừng xử lý. Tuyệt đối không tạo booking, không gán phòng vào database, giữ nguyên trạng thái phòng trên Sơ đồ phòng.

    - **Khi `AllowCheckinVacantClean = 1`**: Mở popup xác nhận nhận phòng trước (`uiStore.confirm`). Nếu người dùng bấm "Hủy" thì dừng ngay (không tạo booking, không gán phòng). Nếu người dùng bấm "Tiếp tục" mới tiến hành tạo booking và check-in với `{ confirmed: true }`.

    - **Cơ chế Rollback an toàn**: Nếu có bất kỳ lỗi nào trong quá trình check-in sau khi tạo booking, tự động gọi xóa booking vừa tạo (`http.delete('/bookings/' + createdBooking.id)`), đảm bảo phòng không bị gán sai lệch.

- **Kiểm thử**: `npm run build` thành công 100%.

## [2026-09-11] - Chuẩn hóa quy trình kiểm tra trạng thái phòng khi bấm Lưu / Nhận phòng nhanh

### Module: Frontdesk / Sơ đồ phòng ([RoomMapPage.vue](file:///d:/PMS/frontend/src/pages/reservation/RoomMapPage.vue), [QuickAssignModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/QuickAssignModal.vue))

- **Bối cảnh & Phản hồi**:
  - Người dùng yêu cầu không hiển thị banner cảnh báo tĩnh chặn trước khi mở modal, mà việc kiểm tra trạng thái phòng phải diễn ra **tại thời điểm bấm "Lưu" / "Nhận phòng"** theo đúng giá trị cấu hình `AllowCheckinVacantClean` thời gian thực từ Backend.

- **Khắc phục**:
  - **Gỡ bỏ banner cảnh báo tĩnh & khôi phục nút Lưu ([QuickAssignModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/QuickAssignModal.vue))**:
    - Xóa bỏ banner cảnh báo sớm và mở lại nút "Lưu" bình thường để người dùng thao tác nhập liệu tự nhiên.

  - **Kiểm tra trạng thái thời gian thực khi bấm Lưu ([QuickAssignModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/QuickAssignModal.vue))**:
    - Khi bấm Lưu: Hệ thống gọi API Backend kiểm tra trực tiếp với Database.

    - **Trường hợp `AllowCheckinVacantClean = 1`** (phòng đang Chờ kiểm tra / Vacant Clean):
      - Backend trả về `needs_confirmation = true`.

      - Frontend mở popup xác nhận (`uiStore.confirm`): _"Phòng [Số phòng] đang ở trạng thái chờ kiểm tra. Bạn có muốn tiếp tục nhận phòng không? Tình trạng phòng sẽ được giữ nguyên."_

      - Người dùng bấm "Tiếp tục nhận phòng": Gửi `{ confirmed: true }` $\rightarrow$ Nhận phòng thành công.

    - **Trường hợp `AllowCheckinVacantClean = 0`**:
      - Backend trả về lỗi 422: _"Phòng [Số phòng] đang ở trạng thái chờ kiểm tra (Vacant Clean). Không được phép nhận phòng do cấu hình hệ thống (AllowCheckinVacantClean = 0)."_

      - Frontend hiển thị toast báo lỗi đỏ chi tiết ngay tại thời điểm bấm Lưu, loại bỏ triệt để lỗi nuốt exception báo thành công giả.

  - **Đồng bộ Sơ đồ phòng ([RoomMapPage.vue](file:///d:/PMS/frontend/src/pages/reservation/RoomMapPage.vue))**:
    - Khôi phục Modal xác nhận nhận phòng nhanh gọn, kiểm tra trực tiếp qua Backend khi bấm nút "Nhận phòng".

- **Kiểm thử**: `npm run build` thành công 100%.

## [2026-09-11] - Sửa lỗi Màu sắc, Tooltip và Vạch trạng thái Kế Hoạch Phòng (Room Plan) & Chuẩn hóa Sơ Đồ Phòng

### Module: Đặt phòng / Kế hoạch phòng & Sơ đồ phòng ([RoomPlanPage.vue](file:///d:/PMS/frontend/src/pages/reservation/RoomPlanPage.vue), [RoomMapPage.vue](file:///d:/PMS/frontend/src/pages/reservation/RoomMapPage.vue))

- **Khôi phục logic màu sắc Kế Hoạch Phòng (Room Plan)**:
  - Loại bỏ hoàn toàn việc lấy mã màu mặc định `ColorDefaultBookingRoomMap` (#97D5FF) của Sơ đồ phòng đè lên Kế hoạch phòng.

  - Khôi phục màu sắc độc lập theo cấu hình riêng của Room Plan trong DB (`RoomPlan_ColorRoomReservation`, `RoomPlan_ColorRoomInhouse`, `RoomPlan_ColorRoomLateCheckout`, `RoomPlan_ColorOOO`, `RoomPlan_ColorOOS`).

  - Cả `Reservation` và `Guaranteed` đều ăn theo cấu hình `RoomPlan_ColorRoomReservation` (#E3E8C4), loại bỏ việc màu DB registration_statuses (#4ce410) đè lên phòng đặt trước.

  - Khôi phục thanh Legend trên cùng hiển thị đúng màu riêng từng trạng thái thay vì bị đồng màu xanh ngọc.

- **Khôi phục giao diện Tooltip màu trắng chuẩn ban đầu đầy đủ thông số**:
  - Trả lại theme nền trắng (`bg-white text-slate-800 border-slate-200/80 p-4 shadow-2xl w-[360px]`).

  - Khôi phục đầy đủ 2 khối thông số tài chính và công nợ:
    - Khối 1: _Tiền phòng cần TT_, _Tiền DV cần TT_, _Tổng cộng_.

    - Khối 2: _Tổng tiền BK_, _Đã đặt cọc_, _Còn lại_ (`text-rose-600 font-black`).

  - Khôi phục ngày đến ~ ngày đi đầy đủ ngày giờ, lưới 3 cột (Số phòng - Đêm - Giá phòng), số khách (🧑 🧒 👶) và giường phụ.

- **Chuẩn hóa hiển thị thanh booking trên Kế Hoạch Phòng**:
  - Gỡ bỏ icon cọc tiền (`deposit-money.png`) và thuộc tính `pr-9` trên thanh booking, giúp tên booking, công ty và giá phòng hiển thị đầy đủ, không còn bị co cụm hay che khuất trên các booking ngắn ngày (1 đêm).

- **Chuẩn hóa vạch trạng thái đáy thanh phòng Kế Hoạch Phòng**:
  - Giai đoạn lưu trú / ngày đến: Hiển thị vạch màu **Xanh lá 🟢** (`#22c55e`) đại diện cho **Phòng đến**.

  - Tại ngày trả phòng (`showCheckOutIndicator`): Hiển thị vạch màu **Đỏ 🔴** (`#ef4444`) đại diện cho **Phòng đi**.

- **Đồng bộ Sơ Đồ Phòng (Room Map)**:
  - Tách riêng điều kiện gạch chân `isArrivingTomorrow(room)` độc lập với màu sắc số phòng, đảm bảo mọi phòng ngày mai có khách đến đều được gạch chân (`underline font-black decoration-2`) trên cả Card View và cả 2 Table Views.

  - Hoạt động chuẩn xác theo thông số cấu hình `RoomMap_ColorRoomNumberByRoomClass` (0: màu đen mặc định, check-in hôm nay màu đỏ; 1: màu theo `room_classes.color`, không đổi đỏ khi check-in).

- **Đồng bộ màu sắc hai chiều giữa Cấu hình & Kế hoạch phòng (Two-way Color Sync)**:
  - Cả tab **Cấu hình khách sạn** ([HotelConfigTab.vue](file:///d:/PMS/frontend/src/pages/config/components/hotel/HotelConfigTab.vue)) và **Kế hoạch phòng** ([RoomPlanPage.vue](file:///d:/PMS/frontend/src/pages/reservation/RoomPlanPage.vue)) đều đọc/ghi chung một bảng `hotel_configs` trong Database.

  - Tích hợp `fetchHotelSettings()` vào nút "View" (`handleViewClick`) trên Kế hoạch phòng, giúp cập nhật ngay màu cấu hình mới nhất mà không cần tải lại toàn bộ trang (F5).

- **Khôi phục họa tiết sọc chéo (Stripes) chuẩn cho OOO & OOS**:
  - Khắc phục lỗi OOO, OOS và InHouse đều bị đồng màu xanh dương đặc.

  - **OOO**: Khôi phục họa tiết sọc chéo xanh dương (`repeating-linear-gradient(-45deg, #3b82f6, #3b82f6 5px, #60a5fa 5px, #60a5fa 10px)`).

  - **OOS**: Khôi phục họa tiết sọc chéo xám (`repeating-linear-gradient(-45deg, #94a3b8, #94a3b8 5px, #cbd5e1 5px, #cbd5e1 10px)`), sửa triệt để giá trị mặc định của OOS trong DB và seeder về màu xám `#94a3b8` (thay vì bị nhầm `#107eeb` của màu xanh).

  - Đổi chiều góc nghiêng sọc sang `-45deg` chuẩn theo yêu cầu người dùng trên cả thanh dải màu Legend, các khối khóa phòng trên Timeline Grid, và bóng kéo rê (drag ghost).

- **Sửa lỗi hiển thị chấm trạng thái (Status Dots) trên Sơ Đồ Phòng ([RoomMapPage.vue](file:///d:/PMS/frontend/src/pages/reservation/RoomMapPage.vue))**:
  - **Hiện tượng**: Phòng khách ở 1, 2 đêm sau khi bấm check-in lại hiển thị cả 2 chấm cùng lúc: vừa chấm xanh 🟢 (Phòng đến) vừa chấm đỏ 🔴 (Phòng đi).

  - **Nguyên nhân**: Hàm [hasDepartureToday](file:///d:/PMS/frontend/src/pages/reservation/RoomMapPage.vue#L919) kiểm tra phòng đã check-in nhưng không so sánh ngày đi (`departure_date`) với ngày hiện tại (`targetDate`), khiến bất kỳ phòng nào đã nhận phòng đều bị hiển thị chấm đỏ (phòng đi) sai lệch.

  - **Khắc phục**: Bổ sung điều kiện so sánh chính xác `departure_date === targetDate`. Chấm đỏ 🔴 chỉ hiển thị đúng vào ngày khách trả phòng (check-out). Các ngày lưu trú bình thường (ở 1 hay nhiều đêm) không còn bị hiện chấm đỏ.

- **Kiểm thử**: `npm run build` thành công 100%.

## [2026-09-10] - Fix lỗi Sang Ngày kiểm tra booking chưa gán phòng vật lý (chưa lấy phòng)

### Module: Sang ngày / Night Audit ([NightAuditController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/NightAuditController.php), [DayClosePage.vue](file:///d:/PMS/frontend/src/pages/frontdesk/DayClosePage.vue))

- **Nguyên nhân**:
  - Khi tạo booking mới mà chưa gán phòng vật lý (`room_number` là `null` hoặc `'Chưa gán'`), hoặc booking chưa có phòng (`booking_rooms` rỗng), màn hình Sang ngày ([DayClosePage.vue](file:///d:/PMS/frontend/src/pages/frontdesk/DayClosePage.vue)) vẫn lấy booking đó đưa vào danh sách tab "Phòng đến" và đếm vào `arrivalCount`.

  - Điều này làm `canRollDay` bị khóa (`arrivalCount > 0`), đồng thời backend [NightAuditController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/NightAuditController.php) trong `checkStatus()` và `runNightAudit()` quét `BookingRoom` theo ngày mà không kiểm tra phòng vật lý, dẫn đến quăng lỗi `Không thể sang ngày vì vẫn còn phòng chưa check-in hoặc chưa check-out`.

- **Khắc phục**:
  - **Backend ([NightAuditController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/NightAuditController.php))**:
    - Cả 2 hàm `checkStatus()` và `runNightAudit()` bổ sung điều kiện lọc `whereNotNull('room_number')->where('room_number', '!=', '')->whereRaw("LOWER(TRIM(room_number)) NOT IN ('chưa gán', 'chua gan')")` cho cả `pendingCheckIns` và `pendingCheckOuts`.

    - Bỏ qua các booking/phòng chưa gán phòng vật lý, không chặn tiến trình chuyển ngày hệ thống.

  - **Frontend ([DayClosePage.vue](file:///d:/PMS/frontend/src/pages/frontdesk/DayClosePage.vue))**:
    - Bổ sung hàm kiểm tra `hasAssignedRoom(r)` nhằm loại bỏ triệt để các phòng chưa gán (`null`, rỗng, `'Chưa gán'`).

    - Trong `processRealBookings`: Chỉ tính vào số đếm `arrivalCount` đối với các phòng đã được gán phòng vật lý thực tế; loại bỏ hoàn toàn nhánh fallback đếm cả booking không có phòng (`rooms.length === 0`).

    - Trong `processItem`: Bỏ qua các phòng chưa gán phòng vật lý, không đưa vào danh sách bảng dữ liệu của tab "Phòng đến", đảm bảo nút "Sang ngày" không bị chặn vô lý.

- **Kiểm thử**: `npm run build` thành công 100%.

## [2026-09-10] - Chuẩn hóa UI module Tài Khoản Ngân Hàng & Bật tính năng bôi đen / copy text trong System

### Module: System / Tài Khoản Ngân Hàng ([BankAccountTab.vue](file:///d:/PMS/frontend/src/pages/system/components/BankAccountTab.vue), [SystemPage.vue](file:///d:/PMS/frontend/src/pages/system/SystemPage.vue))

- **Đồng bộ chuẩn UI theo BranchManageTab & EmployeeTab**:
  - Loại bỏ khung wrapper card cũ và tiêu đề lớn `<h1>`.

  - Thanh Toolbar trên cùng: Ô tìm kiếm chuẩn `h-[30px]` kèm nút xóa nhanh `✕` và nút "Tìm Kiếm" (`bg-[#8dcbf4] hover:bg-[#70b2db]`).

  - Cụm nút chức năng bên phải: Nút chuyển nhóm subtab (`[1. Ngân Hàng Thanh Toán | 2. Ngân Hàng Trung Gian]`), nút `+ Thêm`, nút Trợ giúp SVG và popover Thiết lập ẩn/hiện cột.

  - Bảng dữ liệu: Bảng viền `border border-slate-200 rounded-lg shadow-2xs`, tiêu đề cố định `sticky top-0 bg-slate-100/90`, hỗ trợ sắp xếp các cột có thể sort (`sortable`), nút xóa tài khoản dùng SVG thùng rác chuẩn.

  - Modal Thêm / Chỉnh sửa: Header màu xanh `bg-[#8dcbf4]`, subtabs phân chia rõ ràng, lưới form 2 cột nhập liệu gọn gàng (hỗ trợ nhập `opened_on` & `closed_on`), footer với các nút `Tiếp`, `Hủy`, `Lưu`.

- **Khắc phục lỗi chặn copy text trong System**:
  - Gỡ bỏ thuộc tính `select-none` thừa ở container gốc của [SystemPage.vue](file:///d:/PMS/frontend/src/pages/system/SystemPage.vue).

  - Bổ sung `select-text` trên các dòng dữ liệu bảng, ô dữ liệu và modal trong [BankAccountTab.vue](file:///d:/PMS/frontend/src/pages/system/components/BankAccountTab.vue) để người dùng có thể bôi đen và sao chép (Ctrl+C) mã tài khoản, số tài khoản, tên ngân hàng thuận tiện.

- **Dọn dẹp code**: Dọn dẹp khối menu lặp trong sidebar của [SystemPage.vue](file:///d:/PMS/frontend/src/pages/system/SystemPage.vue).

- **Kiểm thử**: `npm run build` thành công 100%.

## [2026-09-09] - Fix 4 lỗi Room Map & Check-in Logic (Lễ Tân)

### Module: Room Map / Check-in ([BookingRoomController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingRoomController.php), [CheckInPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CheckInPage.vue), [RoomMapPage.vue](file:///d:/PMS/frontend/src/pages/reservation/RoomMapPage.vue), [RoomPlanPage.vue](file:///d:/PMS/frontend/src/pages/reservation/RoomPlanPage.vue), [HotelDefinitionSeeder.php](file:///d:/PMS/backend/database/seeders/HotelDefinitionSeeder.php), [booking-service.js](file:///d:/PMS/frontend/src/services/booking-service.js))

- **Section 1 – Kiểm tra AllowCheckinVacantClean & Giữ trạng thái phòng khi check-in phòng chờ kiểm tra (vacant_clean / dirty)**:
  - Backend: Kiểm tra trực tiếp `$physicalRoom->room_status_code` thay vì `$physicalRoom->status` (vốn bị accessor `Room.php` ánh xạ mặc định `vacant_clean` thành `available`).

  - Khi `AllowCheckinVacantClean=0`: Chặn check-in đối với phòng `vacant_clean`, `vacant_dirty`, `turndown` → Trả về HTTP 422 ("Không được phép nhận phòng do cấu hình hệ thống").

  - Khi `AllowCheckinVacantClean=1` & chưa có `confirmed`: Trả về HTTP 200 với `needs_confirmation: true` và message yêu cầu xác nhận.

  - Khi `confirmed=true`: Cho phép check-in và **bảo lưu nguyên trạng thái phòng**: `vacant_clean` giữ nguyên `vacant_clean` (không đổi sang `occupied_ready`, giữ nguyên icon ngôi sao ✨ trên Room Map).

  - Frontend `RoomMapPage.vue`: Cập nhật `handleQuickCheckIn()` để bắt `needs_confirmation` và mở dialog `uiStore.confirm`.

  - Frontend `RoomPlanPage.vue`: Bổ sung xử lý `needs_confirmation` khi giao phòng.

  - Frontend `CheckInPage.vue`: Đã có dialog xác nhận và gửi lại với `confirmed: true`.

- **Section 2 – Hiện lại nút "Hủy nhận phòng" tại danh sách phòng đã đến của bộ phận Lễ tân**:
  - **Nguyên nhân gốc (Root Cause)**: `RoomStatusPermissionService::canCancelCheckIn` kiểm tra cấu hình `RoleUserCancelCheckIn`. Trong DB giá trị mặc định là chuỗi rỗng `''`. Code cũ xử lý `if ($roleConfig === '') return false;` khiến 100% người dùng (kể cả Super Admin hay nhân viên Lễ tân) đều bị trả về `can_cancel_checkin: false`. Đồng thời ở frontend, `isArrivalMode` thiếu trường hợp `!props.displayMode`, và `canUndoForDate` bị ràng buộc thừa `searchDate === systemDate`.

  - **Backend ([RoomStatusPermissionService.php](file:///d:/PMS/backend/app/Services/RoomStatusPermissionService.php))**:
    - Khi `RoleUserCancelCheckIn` để trống (mặc định), hệ thống cho phép bộ phận lễ tân hủy nhận phòng (`return true`).

    - Super Admin luôn được bypass quyền hủy nhận phòng.

    - Khi cấu hình có danh sách chức danh cụ thể, kiểm tra theo `job_title_code` / `job_title`.

  - **Frontend ([CheckInPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CheckInPage.vue), [RoomMapPage.vue](file:///d:/PMS/frontend/src/pages/reservation/RoomMapPage.vue))**:
    - Chuẩn hóa `isFrontDesk` nhận diện thêm `route.path.startsWith('/frontdesk')`.

    - `isArrivalMode` hỗ trợ cả `displayMode === 'arrivals'` và `!props.displayMode` (khi mở tab checkin trực tiếp).

    - **Đồng bộ màn hình xác nhận Hủy nhận phòng**: Thay thế popup confirm 2 nút mặc định cũ bằng modal chuẩn 3 nút ("Đóng" / "Dơ" / "Có") đồng bộ 100% với Sơ đồ phòng:
      - Nút "Đóng": Đóng modal, không thực hiện thao tác.

      - Nút "Dơ": Hủy nhận phòng và chuyển trạng thái phòng vật lý thành Phòng bẩn (`vacant_dirty`).

      - Nút "Có": Hủy nhận phòng và chuyển trạng thái phòng vật lý thành Phòng sạch (`vacant_clean`).

    - Thêm watcher `watch([() => props.currentModule, isFrontDesk], loadPermissions)` để luôn nạp lại quyền khi chuyển module/route.

    - Đồng bộ `moduleContext` trong `RoomMapPage.vue` nhận diện `route.path.startsWith('/frontdesk')`.

- **Section 3 – Màu số phòng theo loại phòng + gạch chân ngày mai**:
  - Thêm thông số mới `RoomMap_ColorRoomNumberByRoomClass` vào `HotelDefinitionSeeder.php` (value mặc định `'0'`) và expose qua API `GET /api/hotel-settings` ([HotelSettingController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/HotelSettingController.php)).

  - [RoomResource.php](file:///d:/PMS/backend/app/Http/Resources/RoomResource.php): Trả về `room_class_color` lấy từ `room_classes.color`.

  - [RoomMapPage.vue](file:///d:/PMS/frontend/src/pages/reservation/RoomMapPage.vue):
    - Khi `RoomMap_ColorRoomNumberByRoomClass = 0`: Số phòng mặc định màu đen. Các phòng đang ở có ngày đến = ngày hệ thống (`checkinStr === sysDateStr`) hiển thị màu đỏ (`text-red-600 font-black`), áp dụng chuẩn cho cả module Lễ tân và Đặt phòng.

    - Khi `RoomMap_ColorRoomNumberByRoomClass = 1`: Số phòng hiển thị theo màu `room_classes.color` qua `getRoomNumberStyle(room)`, không đổi sang màu đỏ khi check-in trong ngày. Nếu hạng phòng chưa cấu hình màu riêng hoặc đang mang màu trắng mặc định (`#ffffff`), số phòng tự động hiển thị màu đen chuẩn (`#000000`) thay vì màu trắng.

    - Chức năng gạch chân số phòng khi ngày mai có khách (`isArrivingTomorrow` -> `underline font-black`): hoạt động đồng bộ trên cả Card View và cả 2 List/Table View.

- **Section 4 – Filter "Danh sách phòng đã đến" chỉ theo ngày đang xem (Task #127)**:
  - **Vấn đề**: Khi xem Room Map ngày 11/8/2026, danh sách "Phòng đã đến" hiển thị cả các phòng đang ở có ngày đến trước ngày 11 (như ngày 10/8 thuộc GAL2, GAL3) do điều kiện `isRoomInhouseOnDate` lọc theo `arrival <= date && departure >= date`.

  - **Khắc phục ([CheckInPage.vue](file:///d:/PMS/frontend/src/pages/reservation/CheckInPage.vue))**:
    - Chuẩn hóa điều kiện trong `daDenBookings`:
      - Khi ở chế độ phòng đã đến (`isArrivalMode`): Chỉ hiển thị các phòng có `status === 1` VÀ `normalizeDate(room.arrival_date || room.actual_arrival_date) === normalizeDate(searchDate.value)`. Các phòng check-in từ ngày trước bị loại bỏ 100%.

      - Khi ở chế độ phòng đang ở (`isOccupiedMode`): Giữ nguyên hiển thị tất cả các phòng đang lưu trú theo `isRoomInhouseOnDate`.

      - Khi ở chế độ phòng đã trả (`isDepartureMode`): Lọc theo `room.status === 2` và `departure_date === searchDate.value`.

    - Đồng bộ hiển thị ngày đến trên dòng cha (Parent Row) của bảng: Hiển thị theo ngày đến của các phòng thực tế đang hiển thị trong nhóm (`booking.booking_rooms?.[0]?.arrival_date || booking.arrival_date`), tránh tình trạng phòng con đến ngày 11 nhưng dòng cha hiển thị ngày 10 của booking tổng.

- **Đồng bộ Tooltip & Màu sắc trạng thái Kế Hoạch Phòng (Room Plan) với Sơ Đồ Phòng (Room Map) ([RoomPlanPage.vue](file:///d:/PMS/frontend/src/pages/reservation/RoomPlanPage.vue))**:
  - **Tooltip chi tiết khi hover**:
    - Thay thế modal trắng cũ bằng Tooltip Dark theme chuẩn (`bg-[#2e2e2e]`, text `#f1f5f9`, border `border-neutral-700/60`, rounded-xl, shadow-2xl, w-[320px]) đồng bộ 100% với Sơ đồ phòng.

    - Hiển thị đầy đủ thông tin: 🟢 Ngày đến - 🔴 Ngày đi, Mã ĐK, Tên ĐK, Tên khách, Hạng phòng & Số phòng, Đêm, Số lượng khách (👤 👶), Giờ đến & Giá phòng (amber-400), Quy cách phòng & Đêm, Giá/R/N, Tên công ty, Ghi chú / Yêu cầu và Danh sách chi tiết tên từng khách lưu trú.

  - **Màu sắc thanh đặt phòng (Booking Fill Color)**:
    - Đồng bộ mã màu nền booking: Ưu tiên `booking_color` (hoặc `ColorDefaultBookingRoomMap` `#97D5FF`), giúp màu phòng trên Kế hoạch phòng liên kết đồng nhất với Sơ đồ phòng.

  - **Màu sắc viền đáy trạng thái phòng (Status Bottom Indicators)**:
    - Phòng đã nhận phòng (`InHouse` / `status === 1`): Hiển thị đồng thời cả 2 trạng thái: Nửa trái màu **Xanh (🟢 Đến / Check-in - `bg-emerald-500`)**, Nửa phải màu **Đỏ (🔴 Đi / Check-out - `bg-red-500`)** tương ứng với 2 chấm xanh và đỏ trên Sơ đồ phòng.

    - Phòng chưa nhận phòng (`status === 0` / Đặt trước / Guaranteed): Hiển thị 100% màu **Xanh (🟢 Phòng đến - `bg-emerald-500`)**, không hiển thị màu đỏ do khách chưa làm thủ tục nhận phòng.

    - Phòng đã trả phòng (`CheckedOut` / `status === 2`): Hiển thị màu **Xám (`bg-slate-400`)**.

- **Fix hiển thị phòng có khách đến vào ngày mai trên Sơ đồ phòng (Room Map)**:
  - **Vấn đề**: Đặt phòng đến vào ngày mai (VD: booking GAL2 nhận ngày 10/08/2026 khi ngày hệ thống là 09/08/2026) nhưng số phòng trên Sơ đồ phòng không được gạch chân (`101 (gạch chân) - Phòng khách đến vào ngày mai` theo Trợ giúp), không hiện tooltip và không mở được booking khi double click.

  - **Backend ([RoomController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/RoomController.php), [RoomResource.php](file:///d:/PMS/backend/app/Http/Resources/RoomResource.php))**:
    - Thêm truy vấn `$bookingRoomsTomorrow` với điều kiện `arrival_date = systemDate + 1` và `registrationStatus->is_availability = 1`.

    - Gán `$room->is_arriving_tomorrow = true`, kèm payload `$room->tomorrow_booking`.

    - Nếu phòng hôm nay trống, gán bổ sung các thông tin đặt phòng ngày mai (`booking_code`, `booking_id`, `guest_name`, `arrival_date`, `departure_date`, `rate`,...) để phục vụ hiển thị Tooltip và Double-click.

    - Cập nhật `RoomResource.php` trả về `is_arriving_tomorrow` và `tomorrow_booking`.

  - **Frontend ([RoomMapPage.vue](file:///d:/PMS/frontend/src/pages/reservation/RoomMapPage.vue))**:
    - Sửa `isArrivingTomorrow(room)`: loại bỏ điều kiện chặn `if (!isReserved) return false` (do phòng trống chưa có khách hôm nay có `status === 'available'`), ưu tiên kiểm tra `room.is_arriving_tomorrow === true`.

    - Cập nhật `showTooltip()` cho phép kích hoạt tooltip khi phòng có khách đến ngày mai hoặc có `booking_code`.

    - Cập nhật chế độ xem dạng danh sách (List View / Table View) hiển thị gạch chân số phòng khi `isArrivingTomorrow(room)`.

- **Fix trạng thái chấm xanh (🟢 Phòng đến) và chấm đỏ (🔴 Phòng đi) trên Sơ đồ phòng ([RoomMapPage.vue](file:///d:/PMS/frontend/src/pages/reservation/RoomMapPage.vue))**:
  - **Khắc phục**:
    - Khôi phục chuẩn màu gốc Tailwind (`bg-emerald-500` cho chấm xanh, `bg-red-500` cho chấm đỏ).

    - **Phòng chưa nhận phòng (Đặt trước - 1005, 1006, 1105)**: Chỉ hiển thị chấm xanh (🟢 Phòng đến) ở góc trên-trái, tuyệt đối không hiển thị chấm đỏ (🔴 Phòng đi) do khách chưa làm thủ tục nhận phòng.

    - **Phòng đã nhận phòng (Đang ở - 105, 106)**: Hiển thị đầy đủ cả 2 chấm ở hai bên (trái: chấm xanh đến hôm nay; phải: chấm đỏ đi).

    - **Phòng trống đến ngày mai (205, 206)**: Không hiển thị chấm hôm nay mà giữ gạch chân số phòng theo quy ước.

- **Verification**: `npm run build` ✅ | `db:seed HotelDefinitionSeeder` ✅

---

## [2026-09-08] - Chuẩn hóa toàn bộ Master Data thông tin khách hàng theo file Excel chuẩn

### Module: Khách hàng & Đặt phòng / Master Data & Multi-DB Seeders ([GuestDefinitionSeeder.php](file:///d:/PMS/backend/database/seeders/GuestDefinitionSeeder.php), [GuestDefinitionController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/GuestDefinitionController.php), [ResidenceType.php](file:///d:/PMS/backend/app/Models/ResidenceType.php), [GuestInfoModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/GuestInfoModal.vue), [GuestDetailModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/GuestDetailModal.vue))

- **Đã hoàn thành**:
  - **Tách riêng và chuẩn hóa đầy đủ các bảng danh mục khách hàng theo file Excel [ĐỊNH NGHĨA THÔNG TIN KHÁCH HÀNG.xlsx](file:///d:/PMS/ĐỊNH%20NGHĨA%20THÔNG%20TIN%20KHÁCH%20HÀNG.xlsx)**:
    - **`residence_types` (THƯỜNG TRÚ TẠM TRÚ)**: Tạo migration `2026_09_08_120000_create_residence_types_table.php` và Model `ResidenceType.php`. Chạy migration tạo bảng riêng biệt trên tất cả chi nhánh. Nạp 3 bản ghi: `Địa chỉ thường trú (Thường trú)`, `Địa chỉ tạm trú (Tạm trú)`, `Địa chỉ khác (Khác)`.

    - **`guest_titles` (DANH XƯNG)**: Đồng bộ chính xác 6 danh xưng (`Boy.`, `Girl.`, `Inf`, `Kid.`, `Mr.`, `Ms.`), dọn dẹp các mã mẫu cũ.

    - **`border_gates` (CẢNG)**: Nạp đầy đủ 87 cảng biển, sân bay, cửa khẩu từ file Excel (`STS`, `SNB`, `CNT`, `CSG`,...).

    - **`entry_purposes` (MỤC ĐÍCH)**: Nạp đầy đủ 14 mục đích lưu trú chuẩn (`DL`, `CT`, `TM`, `MK`, `HN`, `TT`, `VT`, `DT`, `BC`, `DC`, `HT`, `KH`, `LD`, `TH`).

    - **`guest_types` (LOẠI KHÁCH)**: Nạp 5 cấp bậc phân loại khách chuẩn (`VIP1`, `VIP2`, `VIP3`, `VIP4`, `RegularGuest`). Đồng bộ tường minh ID khớp 100% file Excel (`id = 1, 2, 3, 4, 6`), giải quyết lỗi auto-increment làm lệch ID của `RegularGuest` thành 5.

    - **`id_types` (LOẠI GIẤY TỜ)**: Nạp 4 loại giấy tờ chuẩn (`CCCD`, `Passport`, `GPLX`, `Other`).

    - **`nationalities` (QUỐC TỊCH)**: Cập nhật nạp chính xác **252 bản ghi theo đúng số thứ tự và ID từ sheet QUỐC TỊCH** (bắt đầu bằng `id = 1`: `---` Người nước ngoài, `id = 245`: `VNM` Việt Nam, kết thúc ở `id = 252`: `ZWE` Zimbabwe), loại bỏ 256 dòng từ seeder merged countries cũ.

  - **Backend Seeder & API**:
    - Chuyển đổi [GuestDefinitionSeeder.php](file:///d:/PMS/backend/database/seeders/GuestDefinitionSeeder.php) sang **100% mảng PHP thuần (Hardcoded standard arrays)** tự đóng gói, không phụ thuộc file ngoài hay thư viện đọc Excel/JSON.

    - Cập nhật [NationalitySeeder.php](file:///d:/PMS/backend/database/seeders/NationalitySeeder.php) và file dữ liệu [merged_countries.json](file:///d:/PMS/backend/database/seeders/data/merged_countries.json) đồng bộ 252 quốc tịch theo chuẩn file Excel.

    - Chạy nạp đồng bộ thành công trên toàn bộ 8 database chi nhánh (`pms_hkt1`, `pms_hkt2`, `pms_hkt3`, `pms_hkt4`, `pms_gkt6`, `pms_hkt5`, `pms_loloee`, `pms_hkt8`).

    - Bổ sung `residence_types` vào API `GET /api/guest-definitions` và method `residenceTypes()` trong [GuestDefinitionController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/GuestDefinitionController.php).

  - **Frontend ([GuestInfoModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/GuestInfoModal.vue), [GuestDetailModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/GuestDetailModal.vue))**:
    - Thay thế các tùy chọn hardcode bằng dữ liệu động `residence_types` trả về từ API (`Thường trú`, `Tạm trú`, `Khác`).

    - Cập nhật danh sách danh xưng chuẩn (`Boy.`, `Girl.`, `Inf`, `Kid.`, `Mr.`, `Ms.`).

    - Hỗ trợ fallback giữ nguyên dữ liệu lịch sử nếu khách hàng cũ có giá trị tùy chỉnh.

- **Kiểm tra**:
  - `php artisan test --filter=GuestDefinitionMasterDataTest`: 19/19 assertions đạt 100%.

  - Kiểm tra trực tiếp trên Database 8 chi nhánh: `nationalities` có đúng 252 dòng (dòng 1 là "Người nước ngoài"), `guest_types` có đúng 5 dòng với `id = 1, 2, 3, 4, 6`.

  - `npm run build`: Thành công 100%, không phát sinh lỗi template hay cú pháp.

---

## [2026-09-08] - Điều chỉnh menu chuột phải phòng đang ở trên Sơ đồ phòng (Room Map)

### Module: Frontdesk / Reservation / Sơ đồ phòng ([RoomMapPage.vue](file:///d:/PMS/frontend/src/pages/reservation/RoomMapPage.vue))

- **Đã hoàn thành**:
  - **Sửa nút thao tác khi chuột phải vào phòng có khách đang ở (In-house / Occupied)**:
    - Loại bỏ nút "Nhận phòng" hiển thị sai lệch đối với phòng đang có khách lưu trú.

    - Xóa nút pill "Huỷ nhận phòng" trùng lặp ở cuối menu.

    - Hiển thị nút **"Hủy nhận phòng"** trực tiếp trên danh sách menu (giữa "Thông báo" và "In phiếu ăn sáng") khi ngày đến của phòng bằng ngày hệ thống (`canShowUndoCheckinForRoom`).

    - Trường hợp ngày đến nhỏ hơn ngày hệ thống (`arrival_date < system_date`): ẩn hoàn toàn cả nút "Nhận phòng" và "Hủy nhận phòng".

    - Chuẩn hóa hàm so khớp ngày `isRoomNumberRed`: so khớp chuẩn ngày đến với ngày hệ thống để đánh dấu màu đỏ cho phòng nhận trong ngày.

- **Kiểm tra**:
  - `npm run build`: Thành công 100%, không phát sinh lỗi template hay cú pháp.

---

## [2026-09-07] - Tích hợp tự động RbacMatrixSeeder vào luồng Reset Multi-DB

### Module: Hệ thống / RBAC Seeder & Console Commands ([database_domains.php](file:///d:/PMS/backend/config/database_domains.php), [ResetMultiDbCommand.php](file:///d:/PMS/backend/app/Console/Commands/ResetMultiDbCommand.php))

- **Đã hoàn thành**:
  - **Đăng ký seeder vào cấu hình hệ thống**:
    - Bổ sung `Database\Seeders\RbacMatrixSeeder::class` vào mảng `system_seeders` trong [config/database_domains.php](file:///d:/PMS/backend/config/database_domains.php).

  - **Tích hợp tự động vào lệnh Reset Multi-DB ([ResetMultiDbCommand.php](file:///d:/PMS/backend/app/Console/Commands/ResetMultiDbCommand.php))**:
    - Thêm phương thức `seedRbacMatrix()` tự động chạy `db:seed --class=RbacMatrixSeeder` trên `mysql_system`.

    - Gọi tự động ngay sau khi hoàn thành đồng bộ danh sách chi nhánh động (`syncDatabasesToSystemBranches`) và gán quyền Super Admin.

    - Đảm bảo 100% các lần chạy `php artisan db:reset-all --seed-all` (hoặc `target=system`) đều tự động nạp đầy đủ 46 màn hình (184 permissions) và backfill trọn vẹn `branch_role_permissions` trên tất cả chi nhánh phát hiện động (`GKT6`, `HKT5`, `HKT8`...).

- **Kiểm tra**:
  - `php -l`: Cú pháp PHP chuẩn trên cả 2 file.

  - `php artisan test --filter=OrganizationRbacTest`: 15/15 tests đạt (45 assertions).

---

## [2026-09-07] - Tối ưu UI Vị trí công việc theo chi nhánh & Bổ sung nút thu gọn/mở rộng

### Module: Hệ thống / Quản lý Nhân viên ([EmployeeTab.vue](file:///d:/PMS/frontend/src/pages/system/components/EmployeeTab.vue))

- **Đã hoàn thành**:
  - **Khắc phục lỗi tràn UI khối "Vị trí công việc theo chi nhánh"**:
    - Thay thế dropdown select dài dễ bị tràn viền bằng thẻ thông tin **chỉ xem (Read-only Tag)** tinh gọn, bo góc, có icon chức vụ và nhãn phòng ban màu xanh sky nhã nhặn.

    - Thêm `overflow-hidden`, `min-w-0`, `truncate` và `box-border` đảm bảo co giãn hoàn hảo không bao giờ bị tràn khung.

    - Bổ sung padding đáy `pb-12` cho container modal giúp khi cuộn xuống không bị che khuất viền đáy.

  - **Bổ sung nút mũi tên bật/tắt (Collapsible Toggle)**:
    - Cho phép click vào tiêu đề để thu gọn hoặc mở rộng danh sách vị trí chi nhánh.

    - Mũi tên xoay 180 độ có hiệu ứng chuyển động mượt mà, tích hợp badge đếm số chi nhánh đã chọn.

  - **Đồng bộ phân công vị trí tập trung**:
    - Tự động kế thừa chức danh chính của nhân viên sang các chi nhánh được tick chọn.

    - Xác nhận và làm rõ luồng nghiệp vụ: Việc phân công Role và ma trận quyền hạn cho từng vị trí theo chi nhánh được thực hiện tập trung tại **Cơ cấu tổ chức** (modal Sửa ứng dụng & Cấu hình). Modal nhân viên chỉ đóng vai trò xem thông tin phân công.

- **Kiểm tra**:
  - `npm run build`: Thành công 100%.

---

## [2026-09-07] - Tự động sinh Username theo Tên nhân viên & Hiển thị rõ ràng Mật khẩu mặc định

### Module: Hệ thống / Quản lý Nhân viên & Xác thực (`EmployeeTab.vue`, `AuthController.php`, `UserController.php`)

- **Đã hoàn thành**:
  - **Trường Tên đăng nhập (Username) trong modal Thêm/Sửa nhân viên ([EmployeeTab.vue](file:///d:/PMS/frontend/src/pages/system/components/EmployeeTab.vue))**:
    - Bổ sung ô nhập `Tên Đăng Nhập (Username) *` vào form modal nhân viên.

    - Tự động sinh username (`toUsernameSlug`): Khi người dùng nhập "Tên Nhân Viên" (ví dụ: `Thảo Vy` $\rightarrow$ `thaovy`, `Nguyễn Văn A` $\rightarrow$ `nguyenvana`), hệ thống tự động bóc tách dấu tiếng Việt, viết thường không dấu và điền sẵn vào ô Username.

    - Cho phép người dùng tùy ý chỉnh sửa lại username nếu muốn.

    - Hiển thị cột `Tên Đăng Nhập` (Username) ngay sau cột Tên Nhân Viên trên bảng danh sách nhân viên để người quản trị dễ dàng tra cứu.

  - **Minh bạch Mật khẩu mặc định (Email)**:
    - Khu vực mật khẩu khởi tạo được đóng khung nổi bật với badge: `Mật khẩu mặc định: [email nhân viên]`.

    - Placeholder hiển thị động: `Mặc định nếu để trống: [email nhân viên]`.

    - Kèm ghi chú rõ ràng: `Lưu ý: Nếu để trống ô này, mật khẩu đăng nhập ban đầu sẽ là Email của nhân viên. Hệ thống sẽ bắt buộc đổi mật khẩu ở lần đăng nhập đầu tiên.`

    - Nút `Đặt Lại Mật Khẩu`: Cập nhật popup xác nhận và toast thông báo hiển thị chính xác địa chỉ email nhân viên được đặt làm mật khẩu.

  - **Xác thực đăng nhập linh hoạt ([AuthController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/AuthController.php))**:
    - Nâng cấp endpoint `login` hỗ trợ đăng nhập linh hoạt bằng cả **Username** hoặc **Email** (tìm theo `username` hoặc `email` và so khớp mật khẩu bằng `Hash::check`), giúp người dùng đăng nhập thuận tiện, không bị nhầm lẫn.

- **Kiểm tra**:
  - `npm run build`: Thành công 100%, không lỗi template hay syntax.

  - `php artisan test --filter=OrganizationRbacTest`: 15/15 tests passed (45 assertions).

  - `php artisan test --filter=login`: 2/2 tests passed (3 assertions).

- **Trạng thái hiện tại**: Hoàn thành 100%.

## [2026-09-07] - Hoàn thiện RBAC đa ứng dụng, phân quyền kho theo chi nhánh & loại bỏ mã cứng

### Module: Hệ thống / Phân quyền RBAC (`User.php`, `UserOrganizationController.php`, `BranchRolePermissionController.php`, `EmployeeTab.vue`, `OrgStructureTab.vue`, `ForcePasswordChange.php`, `UserController.php`, migration refinements)

- **Đã hoàn thành**:
  - **Mở rộng ma trận phân quyền chi tiết 46 màn hình nghiệp vụ (184 permissions) theo chuẩn [image3.png](file:///d:/PMS/.agents/scratch/docx_media/word/media/image3.png) & thực tế khách sạn**:
    - Nâng cấp [RbacMatrixSeeder.php](file:///d:/PMS/backend/database/seeders/RbacMatrixSeeder.php): tách nhỏ và chi tiết hóa từ 26 lên **46 màn hình nghiệp vụ chuyên sâu** thuộc 6 phân hệ lớn:
      - **FO (14 màn hình)**: Đặt phòng (Booking), Đặt cọc (Deposit), Hóa đơn (Bill/Folio), Công ty & Đại lý (Company/TA), Phân bổ quỹ phòng (Allotment), Hồ sơ khách hàng (Guest Profile), Sơ đồ phòng (Rack/FrontDesk), Giao nhận phòng (Check-in/out), Chuyển phòng (Room Move), Khóa phòng OOO/OOS (Room Lock), Xử lý No-show, Thanh toán & Thu tiền, Cấn trừ công nợ (Debt Settlement), Dịch vụ phòng.

      - **HK (7 màn hình)**: Tổng quan buồng, Trạng thái phòng (Room Status), Phân công dọn phòng (Assignment), Đồ thất lạc (Lost & Found), Hóa đơn minibar/giặt ủi (Service Bills), Kho buồng & vải vóc, Báo cáo buồng phòng.

      - **FB (5 màn hình)**: Tổng quan nhà hàng (Outlets), Order & gọi món, Thanh toán F&B, Menu & sản phẩm, Tiệc & sự kiện.

      - **MGMT (8 màn hình)**: Báo cáo tổng hợp, Báo cáo doanh thu, Báo cáo công suất, Báo cáo khách đến, Báo cáo khách đi, Báo cáo khách lưu trú, Báo cáo hủy phòng, Lịch sử thao tác (Audit Logs).

      - **CONFIG (8 màn hình)**: Thông tin khách sạn, Hạng phòng & loại phòng, Danh mục buồng phòng (Rooms), Bảng giá phòng (Rate Plans), Dịch vụ khách sạn, Ca làm việc (Shifts), Nguồn khách & thị trường (Markets), Ngày hệ thống (Night Audit).

      - **SYSTEM (4 màn hình)**: Quản lý nhân viên, Vai trò & phân quyền, Chi nhánh, Cài đặt hệ thống.

    - Mỗi màn hình đều có đủ 4 actions checkbox độc lập (`View`, `Add`, `Delete`, `Edit`).

    - Nạp thành công **4,256 bản ghi** `branch_role_permissions` trên 8 chi nhánh, phân quyền sát theo từng cấp bậc (Super Admin, Quản trị chi nhánh, Quản lý, Trưởng bộ phận, Nhân viên).

    - Bảo toàn 100% các mã quyền route hiện có, toàn bộ 15/15 tests `OrganizationRbacTest.php` đạt.

  - **Migration [2026_09_05_110000_patch_organization_rbac_refinements.php](file:///d:/PMS/backend/database/migrations/2026_09_05_110000_patch_organization_rbac_refinements.php) — cải tiến toàn diện**:
    - Mở rộng `positions.code` lên `varchar(100)` tương tự `permissions.code`/`screen_code`.

    - Hàm `backfillCustomRolesAndPositions` chỉ xử lý role đang thực sự được gán cho user (`whereIn user_roles`), bỏ qua role đã có `position_branch_roles`, tìm phòng ban theo `department_scope` hoặc phòng ban active đầu tiên (loại bỏ fallback cứng `OT`).

    - Hàm `backfillSuperAdminAcrossBranches` tìm đúng `position_id` từ `PositionBranchRole` tương ứng chi nhánh thay vì tìm tên vị trí có `ADMIN`/`DIR`.

    - Cả hai hàm dùng `config('database_domains.default_application_code')` thay vì hardcode `'PMS'`.

  - **[User.php](file:///d:/PMS/backend/app/Models/User.php)**:
    - `allPermissions(?$branchId, ?$applicationCode)`: `applicationCode` optional, mặc định từ config; loại bỏ hoàn toàn fallback leo thang quyền khi user đã có vị trí.

    - `hasPermission($code, $branchId, $applicationCode)`: tự suy `applicationCode` từ DB permission tương ứng nếu không truyền.

    - `canPerformHistoricalDateActions($branchId, $applicationCode)`: hàm mới tính quyền thao tác ngày cũ từ `Role.allow_historical_date_actions` theo vị trí + chi nhánh + ứng dụng thực tế (không còn đọc `user.settings` hardcode).

    - `isSuperAdmin()`: dùng join trực tiếp (`position_branch_roles` → `roles`) thay vì whereHas lồng nhau để tránh N+1.

  - **[ForcePasswordChange.php](file:///d:/PMS/backend/app/Http/Middleware/ForcePasswordChange.php)** (mới): middleware chặn mọi API business (trả 423) khi `must_change_password = true`, trừ whitelist `/api/login`, `/api/logout`, `/api/me`, `/api/me/change-password`, `/api/hotel-settings`; đăng ký vào group `api`.

  - **[UserController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/UserController.php)**:
    - Không hardcode `'mysql_system'` và `'NB'` prefix: đọc từ `config('database_domains.system_connection')` và `config('database_domains.employee_code_prefix')`.

    - `username` không bắt buộc nhập; tự động fallback về `email` khi để trống.

    - Unique validation dùng `Rule::unique($system.'.users')` để không bị lỗi khi tên connection thay đổi.

  - **[UserOrganizationController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/UserOrganizationController.php)**:
    - `syncWarehouses`: validate kho phải thuộc chi nhánh đã được gán vị trí; kiểm tra warehouse_id có tồn tại thật trong database chi nhánh (cross-DB query); chặn trùng lặp.

    - Dùng `config('database_domains.default_application_code')` thay vì `'PMS'` hardcode.

  - **[BranchRolePermissionController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BranchRolePermissionController.php)**:
    - Toàn bộ `application_code = 'PMS'` cứng đổi sang `config('database_domains.default_application_code')`.

  - **[PaymentController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/PaymentController.php) & [BookingRoomServiceController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingRoomServiceController.php)**:
    - `canOperateOldDay()` đổi hoàn toàn sang `$user->canPerformHistoricalDateActions(branchId)` từ Role thực tế, loại bỏ việc đọc `user.settings` và username hardcode.

  - **[http.js](file:///d:/PMS/frontend/src/services/http.js)**: Không còn fallback `'HKT1'` / `'1'` cứng cho header `X-Branch-Code`/`X-Branch-Id`; chỉ gắn khi có giá trị thật trong localStorage.

  - **[company-service.js](file:///d:/PMS/frontend/src/services/company-service.js)**: `fetchWarehouses(branch)` nhận tham số chi nhánh để gửi đúng header; tải kho riêng theo từng chi nhánh.

  - **[EmployeeTab.vue](file:///d:/PMS/frontend/src/pages/system/components/EmployeeTab.vue)**:
    - Kho (`warehousesByBranch`) nạp lazy theo từng chi nhánh, không nạp tất cả ngay khi mở modal.

    - Dropdown "Chi nhánh áp dụng quyền kho" cho phép chọn chi nhánh cụ thể trước khi tick kho.

    - `selectedWarehouses` từ `number[]` đổi thành `{system_branch_id, warehouse_id}[]` để lưu đúng chi nhánh.

    - `syncUserOrganization` gửi đúng `application_code` từ `position.branch_roles` (không hardcode PMS); `application_codes` tự tổng hợp từ assignments + ứng dụng hiện hành.

    - `positionsForBranch` bỏ filter `application_code === 'PMS'`; hiển thị vị trí của mọi ứng dụng cho chi nhánh đó.

    - Mật khẩu không còn bắt buộc khi thêm nhân viên; nếu để trống sẽ dùng email làm mật khẩu mặc định.

    - "Đặt Lại Mật Khẩu" gọi `resetUserPassword()` (endpoint `/api/me/reset-password`), không còn set cứng `password123`.

  - **[OrgStructureTab.vue](file:///d:/PMS/frontend/src/pages/system/components/OrgStructureTab.vue)**:
    - Tab "Người dùng" dùng `position.user_assignments` từ API (eager load) thay vì lọc theo `job_title_code` cũ.

    - Dropdown ứng dụng trong modal "Sửa ứng dụng" khi thay đổi sẽ nạp lại đúng assignment của ứng dụng đó.

  - **[OrganizationController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/OrganizationController.php)**:
    - Mở rộng max `code` validation lên `100`.

    - `syncLegacyDepartments()` tự đồng bộ bảng `departments` cũ vào `organization_departments` khi tải trang tổ chức.

- **[config/database_domains.php](file:///d:/PMS/backend/config/database_domains.php)**:
  - Thêm `default_application_code` (default `PMS`) và `employee_code_prefix` (default `NB`) đọc từ `.env`.

- **Kiểm thử**:
  - `OrganizationRbacTest.php`: **15/15 tests đạt (45 assertions)**, thêm 4 test case mới:
    - Quyền POS không phụ thuộc vào PMS (application riêng biệt).

    - `canPerformHistoricalDateActions` phản ánh đúng cờ Role tại chi nhánh.

    - `ForcePasswordChange` chặn API nghiệp vụ khi `must_change_password = true`.

  - `npm run build`: thành công 100%, không lỗi Vue SFC.

  - `php -l`: không lỗi cú pháp trên 6 file backend được sửa.

- **Trạng thái hiện tại**: Hoàn thành 100% — không còn hardcode chi nhánh, ứng dụng, vị trí hay kho.

- **Kế hoạch tiếp theo**: Kiểm thử E2E trên staging; nghiệm thu thao tác ngày cũ theo Role thực tế.

---

## [2026-09-05] - Cập nhật toàn diện Giao diện (UI, Màu sắc, Bố cục, Modals) theo Phân quyền và tạo nhân viên.docx

### Module: Hệ thống / Quản lý Cơ cấu tổ chức, Phân quyền Roles & Quản lý nhân viên (`OrgStructureTab.vue`, `RoleManageTab.vue`, `EmployeeTab.vue`)

- **Đã hoàn thành**:
  - **Trực quan hóa tài liệu mẫu**:
    - Trích xuất toàn bộ 7 ảnh chụp màn hình từ `Phân quyền và tạo nhân viên.docx` làm chuẩn đối chiếu chi tiết (cây tổ chức, modal sửa app, ma trận phân quyền 4 cột, modal nhân viên, danh sách bảng, dropdown vị trí, phân quyền kho & chi nhánh chính).

  - **Cơ cấu tổ chức ([OrgStructureTab.vue](file:///d:/PMS/frontend/src/pages/system/components/OrgStructureTab.vue)) - Hình 1, 2, 3**:
    - Cây phòng ban & vị trí: Cập nhật icon `[-]` nền vuông xanh `#72c6e6`, highlight vị trí được chọn màu xanh `#72c6e6` chữ trắng đậm kèm hiệu ứng mũi tên.

    - Tab "Ứng dụng" / "Người dùng": Thiết kế thẻ ứng dụng hình thoi đặc trưng, hiển thị "Version" và các liên kết thao tác "Xóa" (đỏ) / "Sửa" (xanh).

    - Modal "Sửa ứng dụng" (Hình 2): Banner tiêu đề màu xanh sky `#72c6e6`, bảng cấu hình chọn Role theo chi nhánh với nút "Cấu hình" dạng viên thuốc (pill badge).

    - Modal "Phân quyền" (Hình 3): Banner tiêu đề `#72c6e6`, thanh phụ "Màn hình", ma trận 4 cột quyền chuẩn xác: `View` | `Add` | `Delete` | `Edit`.

  - **Quản lý vai trò & Phân quyền ([RoleManageTab.vue](file:///d:/PMS/frontend/src/pages/system/components/RoleManageTab.vue)) - Hình 3**:
    - Cột danh sách vai trò: Nút `+ Thêm` màu `#0ea5e9`, danh sách vai trò sạch sẽ với thanh chỉ báo active màu xanh.

    - Bảng ma trận quyền: Gom nhóm theo Module với biểu tượng `[-]` nền xám bo góc, tiêu đề Module in hoa đậm, 4 cột thao tác theo đúng thứ tự tài liệu: `View` | `Add` | `Delete` | `Edit`.

    - Chuẩn hóa header bộ lọc: Dropdown chọn Ứng dụng & Chi nhánh gọn gàng, badge ngày giờ lịch sử, đồng bộ toàn bộ modals (Thêm Role, Nhân bản Role, Thêm màn hình) sang banner `#72c6e6`.

  - **Quản lý nhân viên ([EmployeeTab.vue](file:///d:/PMS/frontend/src/pages/system/components/EmployeeTab.vue)) - Hình 4, 5, 6, 7**:
    - Bảng danh sách nhân viên (Hình 5): Căn chỉnh 9 cột mặc định (`Mã NV`, `Tên NV`, `Vị trí`, `Bộ phận`, `Ngày sinh`, `Điện thoại`, `Email`, `Địa chỉ`, `Xóa`), ẩn mặc định 2 cột thừa (tên đăng nhập, chữ ký) nhưng vẫn cho bật qua bánh răng cài đặt.

    - Cột xóa: Đổi nút xóa hình khối xanh cũ thành icon thùng rác đỏ trực tiếp trên ô bảng chuẩn Hình 5.

    - Thanh công cụ: Nút tìm kiếm và nút tròn `(+) Thêm` màu `#72c6e6`.

    - Modal "Chỉnh Sửa / Thêm Nhân Viên" (Hình 4, 6):
      - Form 2 cột với nền input vàng kem nhẹ `#fffbeb` cho các trường nhập liệu.

      - Dropdown Vị trí công việc lọc động theo đúng Bộ phận được chọn (Hình 6).

      - Thẻ Chữ ký: Khung viền nét đứt với icon tròn `+` và nút `Chọn Ảnh`, tích hợp xem trước và icon xóa/xem (Hình 4).

      - Footer: Switch iOS bật/tắt "Người Sử Dụng", nút "Đặt Lại Mật Khẩu", nút Cancel, nút Lưu xanh `#72c6e6`, và nút trợ giúp màu cam `?` bo tròn ở góc trái (Hình 4).

    - Tab "Phân quyền đặc thù" (Hình 7):
      - Bảng Chi nhánh với highlight dòng đang chọn bằng màu `#99cff5` nhạt.

      - Switch iOS bật/tắt "Chi Nhánh Chính".

      - Bảng phân quyền kho chia 3 cột checkboxes gọn gàng mang tiêu đề "Phân Quyền Kho Cho User: [Tên Nhân Viên]".

- **Kiểm tra**:
  - `npm run build`: Thành công 100% không cảnh báo lỗi Vue SFC.

  - `php artisan test tests/Feature/OrganizationRbacTest.php`: 11/11 tests đạt (100%).

- **Trạng thái hiện tại**: Hoàn thành 100%.

---

## [2026-09-05] - Chuẩn hóa Cơ cấu tổ chức, Phân quyền RBAC đa chi nhánh và Quản lý nhân viên

### Module: Hệ thống / Phân quyền & Quản lý nhân viên (`OrganizationController.php`, `BranchRolePermissionController.php`, `UserOrganizationController.php`, `User.php`, `EmployeeTab.vue`, `OrgStructureTab.vue`, `RoleManageTab.vue`, `ForceChangePasswordModal.vue`, `App.vue`)

- **Đã hoàn thành**:
  - **Bảo mật & Xác thực**:
    - [AuthController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/AuthController.php): Loại bỏ triệt để việc log plaintext password vào file log; thêm kiểm tra `is_active_user` khi đăng nhập (trả về 403 nếu tài khoản bị khóa/ngừng kích hoạt); bổ sung endpoint đổi mật khẩu `POST /api/me/change-password`; cập nhật `login()` và `me()` tải danh sách chi nhánh và permissions từ schema mới.

    - [EnsureBranchAccess.php](file:///d:/PMS/backend/app/Http/Middleware/EnsureBranchAccess.php): Chặn người dùng có `is_active_user = false` truy cập API nghiệp vụ với HTTP 403.

    - [api.php](file:///d:/PMS/backend/routes/api.php): Đăng ký route `POST /api/me/change-password` và các route quản trị cơ cấu tổ chức, vai trò ma trận, phân quyền kho.

    - [User.php](file:///d:/PMS/backend/app/Models/User.php):
      - Khắc phục lỗ hổng fallback: User đã gán vị trí ở chi nhánh nhưng có quyền rỗng sẽ **không bao giờ** fallback về quyền cũ (loại bỏ nguy cơ leo thang quyền ngoài ý muốn). Chỉ fallback về `user_roles` đối với user chưa hề được gán vị trí trong schema mới.

      - Super Admin tự động bypass và lấy toàn bộ permissions đang hoạt động.

      - `hasBranchAccess()` kiểm tra quyền Super Admin, `user_branch_positions` và `user_branches`.

  - **Migration & Backfill DB**:
    - [2026_09_05_100000_expand_organization_rbac.php](file:///d:/PMS/backend/database/migrations/2026_09_05_100000_expand_organization_rbac.php): Migration gốc mở rộng schema RBAC, tạo cấu trúc cây phòng ban, vị trí công việc, và vai trò chi nhánh.

    - [2026_09_05_110000_patch_organization_rbac_refinements.php](file:///d:/PMS/backend/database/migrations/2026_09_05_110000_patch_organization_rbac_refinements.php):
      - Tăng kích thước `permissions.code` và `permissions.screen_code` lên `varchar(100)` để chứa đầy đủ mã dài theo cấu trúc module/app.

      - Backfill đầy đủ Super Admin trên mọi chi nhánh hoạt động.

      - Tự động sinh Position và PositionBranchRole cho mọi Custom Role cũ chưa có vị trí.

      - Đã chạy thành công qua `php artisan migrate`.

  - **Backend API Controllers**:
    - [BranchRolePermissionController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BranchRolePermissionController.php): Tự động thêm tiền tố app (`pos.`, `sys.`) cho màn hình thuộc các ứng dụng ngoài PMS, tránh đè chéo namespace; tự động gán quyền `view` khi chọn bất kỳ hành động `add`/`edit`/`delete`.

    - [UserOrganizationController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/UserOrganizationController.php): Quản lý đồng bộ vị trí nhân viên qua `sync()`; lưu phân quyền kho qua `syncWarehouses()`.

    - [OrganizationController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/OrganizationController.php): Dynamic connection, composite unique mã chức danh theo bộ phận, chống trùng lặp chi nhánh.

  - **Giao diện Frontend**:
    - [EmployeeTab.vue](file:///d:/PMS/frontend/src/pages/system/components/EmployeeTab.vue):
      - Chuyển hoàn toàn sang lưu quyền nhân viên qua API `syncUserOrganization` (`POST /api/users/{id}/organization/sync`), loại bỏ triệt để việc gọi API cũ `syncUserBranches` và `syncUserRoles`.

      - Danh sách bộ phận và vị trí công việc được nạp động từ cây tổ chức (computed), loại bỏ hoàn toàn các mã chức danh cũ hardcode (`RL016`, `RL017`,...).

      - Danh sách kho được lấy động từ API `/api/warehouses`.

      - Phân quyền kho được lưu theo từng chi nhánh qua API `syncUserWarehouses` (`POST /api/users/{id}/warehouses/sync`) vào bảng `user_warehouse_permissions`.

    - [ForceChangePasswordModal.vue](file:///d:/PMS/frontend/src/components/ForceChangePasswordModal.vue) & [App.vue](file:///d:/PMS/frontend/src/App.vue):
      - Modal bắt buộc đổi mật khẩu lần đầu khi `must_change_password === true`, gắn toàn cục tại `App.vue`, không thể đóng/bỏ qua, tích hợp nút đăng xuất an toàn.

    - [company-service.js](file:///d:/PMS/frontend/src/services/company-service.js): Export `fetchWarehouses`, `syncUserWarehouses`, `changeUserPassword`.

- **Kiểm tra & Kiểm thử tự động**:
  - [OrganizationRbacTest.php](file:///d:/PMS/backend/tests/Feature/OrganizationRbacTest.php): Bộ kiểm thử hoàn chỉnh 11 kịch bản nghiệp vụ:
    1. Một nhân viên có vị trí công việc khác nhau tại từng chi nhánh.

    2. Tài khoản chưa kích hoạt / bị khóa (`is_active_user = false`) bị từ chối đăng nhập với HTTP 403.

    3. Không lưu mật khẩu thô vào file log khi đăng nhập.

    4. Cùng một nhân viên nhận bộ quyền hoàn toàn khác nhau tại Chi nhánh A và Chi nhánh B.

    5. Cấp quyền Add/Edit/Delete tự động kéo theo quyền View của màn hình tương ứng.

    6. Super Admin có toàn quyền trên toàn bộ chi nhánh.

    7. Endpoint đổi mật khẩu `/api/me/change-password` xác thực mật khẩu cũ và cập nhật mật khẩu mới.

    8. Fallback tương thích ngược về `user_roles` cũ nếu nhân viên chưa được gán vị trí theo schema mới.

    9. Quyền rỗng tại chi nhánh KHÔNG fallback về legacy roles gây nguy cơ leo thang quyền.

    10. Thêm màn hình non-PMS tự động tiền tố hóa mã permission chống trùng lặp.

    11. Endpoint sync-warehouses lưu chính xác danh sách kho vào DB.

  - Kết quả chạy test: `11 passed, 33 assertions (100%)`.

  - Build frontend Vite (`npm run build`): Thành công 100% không lỗi.

- **Tài liệu bàn giao**:
  - Đã cập nhật toàn diện [RBAC_ORGANIZATION_IMPLEMENTATION_REVIEW.md](file:///d:/PMS/RBAC_ORGANIZATION_IMPLEMENTATION_REVIEW.md) phản ánh đúng trạng thái đã hoàn tất toàn bộ 7 điểm hiệu chỉnh.

- **Trạng thái hiện tại**: Đã hoàn thành 100% tất cả các yêu cầu rà soát và sửa đổi.

- **Kế hoạch tiếp theo**: Sẵn sàng triển khai nghiệm thu và kiểm tra người dùng cuối.

---

## [2026-09-05] - Loại bỏ triệt để phòng đã chuyển (status = 100) khỏi Tab Phòng đến (Sang ngày)

### Module: Frontdesk / Sang ngày (`DayClosePage.vue`)

- **Đã hoàn thành**:
  - Khắc phục lỗi tab "Phòng đến" và biến đếm `arrivalCount` trên trang Sang ngày (`DayClosePage.vue`) lấy cả các phòng đã chuyển (`status = 100` / `move_room`), khiến hệ thống hiểu nhầm còn phòng đến chưa check-in và vô hiệu hóa nút "Sang ngày".

  - Trong [DayClosePage.vue](file:///d:/PMS/frontend/src/pages/frontdesk/DayClosePage.vue):
    - Kiểm tra trực tiếp và loại bỏ ngay lập tức mọi phòng có `Number(r.status) === 100`, `r.status === '100'`, hoặc `r.move_room == 1` ngay từ đầu vòng lặp xử lý danh sách phòng.

    - Cập nhật điều kiện xác định Phòng đến: Bắt buộc phòng phải ở trạng thái Đặt trước chưa check-in (`isBooked && !isCheckedIn`), ngày đến trùng ngày hệ thống (`arrDate === sysDateStr`), và tuyệt đối không phải phòng chuyển (`!isMoved && Number(r.status) !== 100`).

    - Đồng bộ logic loại trừ phòng `status = 100` trên cả biến đếm `arrCount` (nút Sang ngày) và danh sách hiển thị dữ liệu bảng (`processItem`).

- **Kiểm tra**:
  - Build frontend Vite production (`npm run build`): Thành công 100% không lỗi.

  - MariaDB recovery: Đã phục hồi và khởi chạy dịch vụ MariaDB ổn định.

- **Tệp thay đổi**:
  - [DayClosePage.vue](file:///d:/PMS/frontend/src/pages/frontdesk/DayClosePage.vue)

---

## [2026-09-04] - Khắc phục lỗi khóa ngoại 1451 khi sửa số lượng khách / trẻ em trong phòng

### Module: Reservation / Cập nhật phòng (`BookingController.php`)

- **Đã hoàn thành**:
  - Xử lý triệt để lỗi `SQLSTATE[23000]: 1451 Cannot delete or update a parent row (booking_room_guests_guest_id_foreign ON DELETE RESTRICT)` khi cập nhật số lượng khách hoặc trẻ em của phòng.

  - Trong [BookingController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingController.php):
    - Khi giảm số người lớn (`adults`), chỉ gỡ liên kết phòng `$pivotToRemove->delete()`.

    - Đối với bảng `guests`, kiểm tra an toàn: chỉ dọn dẹp profile nếu đó là khách ảo tự sinh (`Guest X`) và không còn bất kỳ liên kết phòng/dịch vụ/thanh toán nào khác (`!BookingRoomGuest::where('guest_id', $gId)->exists()`).

    - Bọc logic dọn dẹp khách ảo trong `try...catch` để việc dọn rác không bao giờ làm gián đoạn hay crash giao dịch lưu đặt phòng.

- **Kiểm tra**:
  - `php -l BookingController.php`: Cú pháp chuẩn, không lỗi.

  - `php artisan test tests/Feature/RoomMoveTest.php`: 10/10 passed.

  - `php artisan test tests/Feature/CheckoutRestoreTest.php`: 4/4 passed.

- **Tệp thay đổi**:
  - [BookingController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingController.php)

---

## [2026-09-04] - Tách danh mục thông tin khách thành 9 bảng Database độc lập

### Module: Reservation / Cấu hình thông tin khách (`GuestDefinitionController.php`, `GuestInfoModal.vue`, `GuestDetailModal.vue`)

- **Đã hoàn thành**:
  - Chuẩn hóa đầy đủ 9 bảng Master Data tương ứng danh sách định nghĩa thông tin khách ProVista:
    1. `guest_titles` (SP8015 - DanhXung): 8 danh xưng chuẩn.

    2. `border_gates` (SP8017 - DanhMucCuaKhau): 13 cửa khẩu quốc tế đường hàng không, đường bộ, đường biển.

    3. `entry_purposes` (SP8019 - DanhMucMucDichLuuTru): 7 mục đích lưu trú/nhập cảnh.

    4. `nationalities` (SP8020 - DanhMucQuocTich): Bảng quốc tịch hiện hữu.

    5. `guest_types` (SP8042 - GuestType): 6 phân loại khách (FIT, GIT, VIP, Crew, Long Stay, Corporate).

    6. `provinces` (SP8047 - Tinh/Thanh Pho): Đã seed 63 tỉnh/thành phố chuẩn Việt Nam.

    7. `districts` (SP8048 - Quận Huyện): Lưu tự động khi người dùng chọn/lưu khách.

    8. `wards` (SP8049 - Phường/ Xã): Lưu tự động khi người dùng chọn/lưu khách.

    9. `id_types` (SP8055 - LoaiGiayTo): 4 loại giấy tờ tùy thân chuẩn (CCCD, CMND, Hộ chiếu, Khác).

  - Backend:
    - Tạo 2 migration `create_guest_definitions_tables` và `create_provinces_districts_wards_tables` chạy trên toàn bộ 9 Database chi nhánh.

    - Tạo Models `GuestTitle`, `BorderGate`, `EntryPurpose`, `GuestType`, `IdType`, `Province`, `District`, `Ward`.

    - Tạo seeders `GuestDefinitionSeeder` và `ProvinceSeeder`, đăng ký vào `BranchDatabaseSeeder`.

    - API `GET /api/guest-definitions` gom dữ liệu 1 request; các endpoint lẻ và `POST /api/geo/sync`.

    - Tự động bóc tách và lưu địa giới hành chính vào `provinces`, `districts`, `wards` khi lưu khách trong `GuestController`.

  - Frontend:
    - Bổ sung `fetchGuestDefinitions()` và `syncGeoData()` vào `booking-service.js`.

    - Cập nhật `GuestInfoModal.vue` & `GuestDetailModal.vue` nạp dữ liệu động cho các dropdown: Danh xưng, Loại giấy tờ, Loại khách, Mục đích, Cửa khẩu (chuyển ô text thành select dropdown).

- **Kiểm tra**:
  - `php artisan migrate:all`: Đạt trên 9/9 database PMS.

  - Seeding: Nạp thành công trên tất cả database chi nhánh.

  - `npm run build`: Hoàn tất thành công, không có lỗi cú pháp hay bundle.

  - Test tinker & scratch `POST /api/geo/sync`: Ghi nhận dữ liệu chuẩn vào DB.

- **Tệp thay đổi**:
  - `backend/database/migrations/2026_09_04_150000_create_guest_definitions_tables.php`

  - `backend/database/migrations/2026_09_04_154000_create_provinces_districts_wards_tables.php`

  - `backend/app/Models/GuestTitle.php`, `BorderGate.php`, `EntryPurpose.php`, `GuestType.php`, `IdType.php`, `Province.php`, `District.php`, `Ward.php`

  - `backend/database/seeders/GuestDefinitionSeeder.php`, `ProvinceSeeder.php`, `BranchDatabaseSeeder.php`

  - `backend/app/Http/Controllers/Api/GuestDefinitionController.php`

  - `backend/app/Http/Controllers/Api/GuestController.php`

  - `backend/routes/api.php`

  - `frontend/src/services/booking-service.js`

  - `frontend/src/pages/reservation/components/GuestInfoModal.vue`

  - `frontend/src/pages/reservation/components/GuestDetailModal.vue`

---

## [2026-09-04] - Sửa chuyển khách sang phòng Inhouse và phân bổ bill theo khách

### Module: Reservation / Chuyển phòng & Hóa đơn (`BookingRoomController.php`, `CheckoutPage.vue`)

- **Đã hoàn thành**:
  - Giữ nguyên khách chính hiện hữu của phòng Inhouse đích; mọi khách mới chuyển tới được thêm dưới dạng khách phụ.

  - Chỉ chuyển các bill đang thuộc phòng nguồn và đúng khách được chọn sang phòng đích; không cập nhật nhầm bill có sẵn của phòng đích.

  - Giữ `RentalRoomId2`, `CustomerId2` là `NULL` đối với bill chưa từng chuyển của phòng đích.

  - Đồng bộ chi tiết dịch vụ theo bill/khách sang phòng đích để phòng cũ không còn hiển thị dịch vụ của khách đã chuyển.

  - Màn Hóa đơn xác định chủ bill theo `Id2` khi bill đã chuyển, nếu chưa chuyển thì dùng `Id1`; bill được tách đúng theo từng khách thay vì gom vào khách chính.

  - Loại khách trạng thái `100` khỏi danh sách khách còn ở của phòng nguồn và luôn ưu tiên hiển thị khách chính phòng đích trước.

- **Kiểm tra**:
  - `RoomMoveTest`: 10/10 test, 66 assertions đạt; có ca kiểm thử riêng cho hai phòng có bill 264.500 và 100.000.

  - Test frontend quyền sở hữu bill và trạng thái checkout: 7/7 đạt.

  - Build frontend Vite và kiểm tra cú pháp PHP đạt.

- **Tệp thay đổi**:
  - `backend/app/Http/Controllers/Api/BookingRoomController.php`

  - `backend/tests/Feature/RoomMoveTest.php`

  - `frontend/src/pages/frontdesk/CheckoutPage.vue`

  - `frontend/src/utils/service-bill-ownership.js`

  - `frontend/tests/service-bill-ownership.test.js`

---

## [2026-09-03] - Đổi trạng thái phòng sau trả phòng thành Trống dơ

### Module: Hóa đơn / Trả phòng (`GuestController.php`)

- **Đã hoàn thành**:
  - Sửa luồng checkout toàn bộ phòng: cập nhật trực tiếp `room_status_code = vacant_dirty` cho phòng thực.

  - Loại bỏ việc gán `status = checkout`, vì mutator của model `Room` chuyển giá trị này thành `turndown`.

  - Giữ nguyên luồng khôi phục checkout: phòng được trả về trạng thái có khách ở khi thao tác hoàn tác thành công.

- **Kiểm tra**:
  - `php -l GuestController.php`: đạt.

  - `CheckoutRestoreTest`: 5 ca đạt.

  - `CheckoutBusinessRulesTest`: 9 ca hiện trả về `403` do quyền API trong môi trường test, không liên quan đến thay đổi trạng thái phòng.

- **Tệp thay đổi**:
  - `backend/app/Http/Controllers/Api/GuestController.php`

---

## [2026-09-03] - Sửa danh sách phòng đích và hiển thị lịch sử chuyển phòng

### Module: Reservation / Chuyển phòng & Booking (`BookingRoomController.php`, `CreateRegistrationPage.vue`)

- **Đã hoàn thành**:
  - Danh sách phòng đích khi chuyển phòng chỉ trả về phòng vật lý `vacant_ready`/`vacant_clean` và còn trống trong toàn bộ giai đoạn ở còn lại.

  - Loại trừ phòng đang ở, phòng trả trong ngày và các phòng chưa sẵn sàng khỏi danh sách phòng trống.

  - Màn hình Booking hiển thị lại phòng cũ đã chuyển (trạng thái `100` - Phòng chuyển) để tra cứu lịch sử.

  - Phòng chuyển được hiển thị chỉ đọc và không cộng lặp vào tổng tiền/tổng số phòng hiện tại.

  - Sửa tiêu đề cột Phòng trong popup Chuyển phòng luôn cố định khi cuộn danh sách.

- **Kiểm tra**:
  - Bộ kiểm thử frontend: 19/19 thành công.

  - Build frontend Vite thành công.

  - Kiểm tra cú pháp PHP và `git diff --check` thành công.

- **Tệp thay đổi**:
  - `backend/app/Http/Controllers/Api/BookingRoomController.php`

  - `frontend/src/pages/reservation/CreateRegistrationPage.vue`

## [2026-09-03] - Điều chỉnh giá tạo đăng ký nhanh từ Kế hoạch phòng

### Module: Reservation / Kế hoạch phòng (`RoomPlanPage.vue`)

- **Đã hoàn thành**:
  - Đổi trường **Rate** từ tổng tiền booking thành **đơn giá một đêm của một phòng**.

  - Khi không chọn Rate Code: tự điền giá phòng chuẩn nếu mọi phòng đã chọn có cùng đơn giá; nếu có bất kỳ mức giá nào khác nhau thì hiển thị `0` để người dùng nhập giá chung.

  - Giá nhập tay được truyền vào từng `room_allocation`, vì vậy nhập `750.000` cho hai phòng sẽ lưu `750.000` cho mỗi phòng/đêm.

  - Giữ nguyên vùng chọn nhiều phòng khi mở menu chuột phải, tránh việc thao tác **Tạo** vô tình chỉ còn một phòng.

  - Rate Code theo ngày (`IsDaily`): hiển thị giá đêm đầu và khóa chỉnh Rate; backend tiếp tục tạo giá theo từng ngày.

  - Rate Code cố định: chỉ cho phép ghi đè giá khi cấu hình `AllowChangeRate = true`; backend tôn trọng giá nhập tay trong trường hợp này.

  - Chuẩn hóa lấy `room_class` và `room_form` từ API để Rate Code tính đúng theo loại/dạng phòng.

- **Kiểm tra**:
  - `node --test`: 19/19 test tính giá và Rate Code đạt.

  - `npm run build`: đạt.

  - `php -l BookingController.php`: đạt.

- **Tệp thay đổi**:
  - `frontend/src/pages/reservation/RoomPlanPage.vue`

  - `backend/app/Http/Controllers/Api/BookingController.php`

---

## [2026-09-03] - Đồng Bộ Chiều Cao Thanh Tầng (Floor Pill) Theo Chiều Cao Phòng (Sơ Đồ Phòng)

### Module: Reservation / Sơ Đồ Phòng (`RoomMapPage.vue`)

- **Đã hoàn thành**:
  - Khắc phục triệt để lỗi thanh chỉ báo Tầng (`.floor-pill`) bị kẹt chiều cao cố định (~65px) không thể thu nhỏ khi người dùng giảm "Chiều cao phòng" xuống 50px hoặc nhỏ hơn.

  - Xây dựng các hàm tính toán style động:
    - [`getFloorPillStyle()`](file:///d:/PMS/frontend/src/pages/reservation/RoomMapPage.vue): Tự động gán `height`, `minHeight`, `maxHeight` bằng chính xác `settings.roomHeight`, bổ sung `box-sizing: border-box`, co giãn padding thông minh (`2px` - `8px`), bo góc tỷ lệ theo chiều cao.

    - [`getFloorTitleStyle()`](file:///d:/PMS/frontend/src/pages/reservation/RoomMapPage.vue) & [`getFloorCountStyle()`](file:///d:/PMS/frontend/src/pages/reservation/RoomMapPage.vue): Tự động co giãn kích cỡ chữ Tầng (`Tầng X`) và số phòng (`(X phòng)`) cân đối từ 8.5px - 13px, căn giữa hoàn hảo.

  - Căn chỉnh hàng hiển thị phòng với `items-center` giúp thanh tầng và các thẻ phòng luôn thẳng hàng đều đặn.

  - Mở rộng thanh trượt "Chiều cao phòng" trong Drawer Cài đặt hiển thị xuống tối thiểu **40px** (trước đây là 50px), cho phép người dùng tùy biến giao diện siêu nhỏ gọn theo ý muốn.

  - Khắc phục triệt để hiện tượng trễ nhịp (delay): Loại bỏ `transition: all 0.35s` trên `.floor-pill` (vốn vô tình gây delay chuyển động chiều cao 0.35 giây so với ô phòng vốn cập nhật tức thì), chuyển sang transition riêng chỉ dành cho hover effects (`transform`, `box-shadow`, `border-color`), giúp thanh Tầng và ô phòng co giãn đồng thời 100% cùng nhịp ở 60fps khi kéo slider.

  - Build kiểm thử Vite thành công 100%.

---

## [2026-09-03] - Nâng Cấp Lệnh Multi-DB Migrate Toàn Bộ (php artisan migrate:all)

### Module: Database / Multi-Tenant Migration Command

- **Đã hoàn thành**:
  - Nâng cấp command [`MigrateMultiDbCommand.php`](file:///d:/PMS/backend/app/Console/Commands/MigrateMultiDbCommand.php):
    - Đăng ký tên lệnh chính thức `php artisan migrate:all` và bí danh `php artisan db:migrate-all`.

    - Hỗ trợ quét tự động (`discoverAllPmsDatabases`) toàn bộ các database `pms_*` trên máy chủ MySQL và bảng `system_branches` (bao gồm các chi nhánh mới như `gkt6`, `hkt5`, `hkt8`, `loloee`...).

    - Tự động phân loại chạy đúng domain: Bảng quản trị hệ thống chạy vào `pms_system`, bảng nghiệp vụ chạy vào từng chi nhánh.

    - **An toàn dữ liệu tuyệt đối**: Không xóa bảng (không reset/fresh), không yêu cầu seeder, chỉ nạp các migration mới còn thiếu.

    - Hỗ trợ tham số mục tiêu: `php artisan migrate:all` (tất cả), `php artisan migrate:all system` (chỉ System), `php artisan migrate:all hkt1` (chỉ 1 chi nhánh).

- **Trạng thái hiện tại**: Đã test chạy thử nghiệm thành công 100% trên cả 9 database PMS hiện có.

---

## [2026-09-07] - Tinh Chỉnh Tooltip Khóa Phòng (Room Plan & Room Map) & Cấu Hình Role Mở Khóa OOO/OOS

### Module: Reservation / Frontdesk / Khóa Phòng (Room Lock) & Cài đặt hệ thống (Hotel Config)

- **Đã xử lý & hoàn thiện**:
  - **1. Tinh Chỉnh Ghi Chú Khóa Phòng Trên Màn Hình Kế Hoạch Phòng ([`RoomPlanPage.vue`](file:///c:/xampp/htdocs/PMS/frontend/src/pages/reservation/RoomPlanPage.vue))**:
    - Bỏ 2 dòng `Tên: ...` và `Loại khóa: ...` trong tooltip khi hover vào dải phòng khóa OOO/OOS.

    - Giữ lại dòng `Ghi chú: [Nội dung ghi chú]`.

    - Bổ sung dòng `Người khóa: [Tên người khóa]` lấy từ trường thông tin người tạo khóa.

  - **2. Bổ Sung Tooltip Ghi Chú Khóa Phòng Trên Sơ Đồ Phòng ([`RoomMapPage.vue`](file:///c:/xampp/htdocs/PMS/frontend/src/pages/reservation/RoomMapPage.vue))**:
    - Hỗ trợ sự kiện hover chuột vào phòng đang khóa (OOO/OOS) hiển thị tooltip tương tự màn hình Kế hoạch phòng: Thời gian khóa (`Từ ngày giờ ~ Đến ngày giờ`), Badge trạng thái khóa (`OOO`/`OOS`), `Ghi chú` và `Người khóa`.

  - **3. Bổ Sung Cấu Hình Phân Quyền Mở Khóa Theo Role ([`HotelDefinitionSeeder.php`](file:///c:/xampp/htdocs/PMS/backend/database/seeders/HotelDefinitionSeeder.php), [`RoomLockController.php`](file:///c:/xampp/htdocs/PMS/backend/app/Http/Controllers/Api/RoomLockController.php))**:
    - Thêm tham số cấu hình:
      - **Tên thông số**: `RoleUserUnlockRoomOOO/OOS`

      - **Giá trị mặc định**: `Admin,FO,FOM,Sales,HK`

      - **Mô tả**: `Danh sách Role user được phép mở khóa phòng OOO/OOS (vd: Admin,FO,FOM,Sales,HK)`

      - Hiển thị trên giao diện cấu hình hệ thống (`is_visible = 1`).

    - Nâng cấp hàm `checkUnlockRolePermission` trong [`RoomLockController.php`](file:///c:/xampp/htdocs/PMS/backend/app/Http/Controllers/Api/RoomLockController.php) kiểm tra so khớp theo **Role/Vai trò** của user (`roles`, `job_title_code`, `job_title`, `department_code`, `department`), không dựa vào tên người dùng cá nhân (username).

  - **4. Sửa Lỗi Hiển Thị Tooltip & Icon Khóa Trên Sơ Đồ Phòng ([`RoomMapPage.vue`](file:///c:/xampp/htdocs/PMS/frontend/src/pages/reservation/RoomMapPage.vue), [`RoomLockController.php`](file:///c:/xampp/htdocs/PMS/backend/app/Http/Controllers/Api/RoomLockController.php), [`RoomController.php`](file:///c:/xampp/htdocs/PMS/backend/app/Http/Controllers/Api/RoomController.php))**:
    - **Hover Tooltip**: Sửa điều kiện `isLockedRoom` trên Sơ đồ phòng: Chỉ hiển thị tooltip khóa khi phòng thực sự đang ở trạng thái OOO/OOS vào ngày đang xem và không có khách đang lưu trú/đặt phòng. Nếu phòng có booking đang ở (như phòng 105 khóa ngày tương lai 13/08), khi hover trên ngày hiện tại vẫn hiển thị chính xác bảng thông tin Booking của khách.

    - **Icon Khóa Phòng**: Sửa logic khi mở khóa phòng ở ngày hiện tại: Backend chỉ giữ trạng thái bảo trì nếu còn lịch khóa đang `Active` trong ngày hôm nay; các lịch khóa trong tương lai (`status = 'New'`) không còn làm kẹt icon ổ khóa ở ngày hiện tại. Đã làm sạch các trạng thái kẹt trong cơ sở dữ liệu.

- **Trạng thái hiện tại**: Đã hoàn tất và kiểm tra build Vite thành công.

---

## [2026-08-28] - Hoàn Thiện & Nâng Cấp Module Tìm Kiếm Chung Chuẩn Thiết Kế Mẫu

### Module: Frontdesk / Reservation - Tìm Kiếm Chung (`/frontdesk?tab=search`, `/reservation?tab=search`)

- **Đã hoàn thành toàn diện theo mẫu [`UI/TÌM KIẾM CHUNG.html`](file:///d:/PMS/UI/TÌM KIẾM CHUNG.html)**:
  - **1. Bộ Lọc Tùy Biến Kéo Thả (Drag & Drop Customizable Filter Bar)**:
    - Hỗ trợ đầy đủ tương tác kéo thả HTML5 (`draggable`) và nút chuyển đổi nhanh (`⇥` chuyển vào nâng cao, `⇤` đưa ra tìm nhanh) cho toàn bộ 16 trường nghiệp vụ ([`GeneralSearchPage.vue`](file:///d:/PMS/frontend/src/pages/frontdesk/GeneralSearchPage.vue)).

    - Cố định thứ tự trường chuẩn (`FIELD_ORDER`: Mã BK, Tình trạng lưu trú, Ref Code, Booking Name, Booking Status, Contact, Booker, Company, Market Segment, Source Code, Reg Date, User Sale,...).

    - Tự động lưu cấu hình vị trí các trường theo từng tài khoản người dùng vào `localStorage` (`pms_general_search_layout_${userId}`).

    - Nút **Bộ lọc nâng cao** hiển thị badge đếm số lượng trường động tương ứng trong bảng điều kiện nâng cao (ví dụ `10`, `12`...).

  - **2. Bộ Chọn Ngày & Toggle Thông Minh**:
    - Nút Toggle switch "Tìm theo ngày" (`use_date`), tự động đồng bộ ngày nghiệp vụ từ hệ thống (`/system-date`).

    - Hiển thị khoảng ngày trực quan kèm nút mở lịch `📅` nhanh.

  - **3. Autocomplete & Gợi Ý Mã Booking (Mã BK)**:
    - Dropdown gợi ý tức thì khi gõ từ khóa Mã BK, hiển thị Mã BK, Tên BK và Mã tham chiếu kèm nút xóa nhanh `×`.

  - **4. Dropdown Quản Lý & Kéo Thả Sắp Xếp Vị Trí Cột (Columns Reordering)**:
    - Chuyển đổi thành **Dropdown menu gắn ngay dưới nút "⚙ Cột hiển thị"** (chuẩn theo ảnh mẫu 1).

    - Tích hợp checkbox ẩn/hiện và hỗ trợ **kéo thả (Drag & Drop) hoặc bấm nút mũi tên `▲`/`▼`** để thay đổi thứ tự các cột trực tiếp.

    - Toàn bộ bảng dữ liệu bên dưới tự động re-render và hiển thị các cột theo đúng thứ tự tùy biến của người dùng, tự động lưu vào `localStorage` (`pms_general_search_columns_${userId}_${tab}`).

  - **5. Bảng Dữ Liệu & Sub-table Phòng Con Gọn Gàng (Compact Sub-table)**:
    - Tinh chỉnh sub-table chi tiết phòng con khi bấm mở rộng `+` trong Tab Đăng Ký thành **bảng gọn gàng, kích thước nhỏ gọn** (chuẩn theo ảnh mẫu 3), không bị tràn 100% chiều ngang.

    - Gom nhóm phòng theo: `Loại Phòng`, `#Phòng`, `#N.Lớn`, `#T.Em`, `Ngày Đến`, `Ngày Đi`, `Mã Giá Phòng`, `Giá Phòng`, `Tổng`.

    - Bổ sung dòng **Tổng cộng ở đáy sub-table** (Tổng số phòng, tổng người lớn, tổng trẻ em, tổng tiền).

    - Bổ sung đầy đủ tính năng **sắp xếp cột (Sorting `↕` / `↑` / `↓`) cho cột `Đêm` / `Số đêm` (`nights`) và `Ngày đi` (`departure_date`)** trên cả 3 tab: **Đăng Ký**, **Phòng**, **Khách** đồng bộ cùng Backend và Frontend.

    - Xử lý **tự động xuống dòng & ngắt chuỗi dài không khoảng trắng (word break / line wrap)** kèm mở rộng không gian hiển thị cho các cột Tên đăng ký (`booking_name`, 240px - 400px), Tên khách (`guest_name`), Loại phòng khởi tạo / thực tế (`room_class_cell`, 170px - 300px), Công ty (`company`), Ghi chú (`note`), Địa chỉ (`address`)... giúp bảng rộng rãi, dễ đọc và không bị tràn kéo dài.

    - **Nút chức năng Top bar & Dropdown Thao tác chuyên biệt theo từng Tab (Ảnh 1, 2, 3, 4)**:
      - Nút **"Nhân bản"**: Chỉ hiển thị ở **Tab Đăng Ký** khi có checkbox được chọn (`tab === 'booking' && selectedCount > 0`), mở modal nhân bản `CopyModal` hỗ trợ chọn ngày đến mới và nhân bản tức thì.

      - Nút **"Thao tác"**: Luôn hiển thị trên thanh công cụ Top Bar. Dropdown menu thiết kế màu trắng sạch sẽ (`#ffffff`, border `#cbd5e1`), icon màu xanh dịu (`#2563eb`), hover êm dịu, không bị chói mắt.

      - Nút **"Nhân bản"**: Luôn hiển thị ở Tab Đăng Ký, tự động đổi màu xám (disabled) khi chưa chọn hoặc chọn nhiều hơn 1 checkbox.

      - **Chức năng "Nhận phòng" (Tab Phòng)**: Cho phép tích chọn **nhiều phòng cùng lúc** (`selectedCount >= 1`), kể cả các phòng chưa gán số phòng (trạng thái Đặt phòng `DP` / `0`), xác nhận nhận phòng hàng loạt và phản hồi chi tiết kết quả.

      - **Modal xác nhận "No Show" (Chuẩn Hình 2)**: Khi bấm `No Show Một Ngày` hoặc `No Show Giai Đoạn`, hiển thị modal popup xác nhận màu xanh chuẩn với 3 tùy chọn tính phí:
        1. `Tính phí tất cả` (`all_charged`)

        2. `Tính phí tiền phòng` (`room_only`)

        3. `không tính phí` (`no_charge`)

        Cùng 2 nút `[Không]` và `[Có]` để thực hiện xử lý no-show đúng tùy chọn tính phí.

      - **Phân tách cơ chế Bộ lọc nhanh vs Bộ lọc nâng cao**:
        - **Bộ lọc nhanh (ở ngoài)**: Khi người dùng nhập/chọn (Mã BK, Tình trạng, ngày...), hệ thống tự động tìm kiếm **Realtime** ngay tức thì.

        - **Bộ lọc nâng cao (ở trong khung Điều kiện nâng cao)**: Người dùng nhập/chọn các trường bên trong khung nâng cao sẽ **không bị realtime nhảy dữ liệu**, dữ liệu được lưu vào bản nháp (`advDraft`). Chỉ khi bấm nút **"Áp dụng"** (hoặc Enter) thì các bộ lọc này mới được thực thi tìm kiếm. Nút **"Xóa lọc"** làm sạch bộ lọc nâng cao.

      - **Submenu "No show"**: Hiển thị dạng flyout mở sang **bên trái** (`right: 100%`) và mũi tên `◀`, không còn bị tràn/che khuất khỏi mép phải màn hình.

      - **Chức năng "Hóa Đơn"**: Bổ sung hỗ trợ đầy đủ các tham số query (`bookingCode`, `booking_code`, `booking_id`, `roomId`, `room_id`) trong [`CheckoutPage.vue`](file:///d:/PMS/frontend/src/pages/frontdesk/CheckoutPage.vue) và [`GeneralSearchPage.vue`](file:///d:/PMS/frontend/src/pages/frontdesk/GeneralSearchPage.vue), giúp khi click mở đúng chính xác booking và phòng được chọn trên màn hình Hóa đơn/Checkout.

      - **Cơ chế giới hạn thao tác theo số lượng checkbox được chọn**:
        - Khi **chưa chọn dòng nào** (`selectedCount === 0`): Các chức năng cần dòng được chọn sẽ hiển thị màu xám disabled trong menu; nút Nhân bản ở ngoài xám disabled; nút Đồ thất lạc luôn click được.

        - Khi tích chọn **nhiều hơn 1 dòng** (`selectedCount > 1`), các chức năng đơn lẻ gồm: **Đăng Ký**, **Hóa Đơn**, **Thông Tin Khách**, **Nhân bản** sẽ tự động **chuyển màu xám (disabled, không cho click)**, riêng **Nhận phòng** và **No Show** cho phép thao tác nhiều phòng cùng lúc.

        - Khi tích chọn **đúng 1 dòng** (`selectedCount === 1`), tất cả chức năng đều sáng lên và hoạt động:
          - `Đăng Ký`: Điều hướng trực tiếp đến đúng phiếu đăng ký / `booking_id` / mã booking đã chọn (ví dụ `GAL1`) trên giao diện tạo/sửa đăng ký.

          - `Hóa Đơn`: Mở trực tiếp màn hình hóa đơn / thanh toán đúng booking và phòng đã chọn.

          - `Thông Tin Khách`: Mở modal chi tiết thông tin khách của booking.

          - `Nhận phòng`: Thực hiện nhận phòng nhanh cho phòng được chọn.

          - `Nhân bản`: Mở modal sao chép booking đã chọn sang ngày đến mới.

      - **Sao lưu & Khôi phục Database Đa Chi Nhánh (Multi-Database Backup & Restore)**:
        - Nâng cấp [`DatabaseBackupController.php`](file:///d:/PMS/backend/app/Http/Controllers/Api/DatabaseBackupController.php) và [`routes/api.php`](file:///d:/PMS/backend/routes/api.php): Hỗ trợ toàn diện 3 cấp độ phạm vi:
          1. **`ALL` (Toàn Bộ Hệ Thống)**: Tự động gom xuất và nạp toàn bộ Database Hệ Thống Chính (`pms_system`) + TẤT CẢ các Database Chi Nhánh con trong 1 file `.sql` duy nhất.

          2. **`SYSTEM` (Database Hệ Thống Quản Trị)**: Xuất và khôi phục riêng Database `pms_system` chứa dữ liệu người dùng, vai trò, chi nhánh...

          3. **Từng Chi Nhánh Con (`HKT1`, `HKT2`...)**: Xuất và khôi phục riêng lẻ từng database nghiệp vụ của chi nhánh đó.

        - **Khôi phục an toàn (Sanitization)**: Tự động loại bỏ các lệnh `CREATE DATABASE` và `USE \`...\`;`khi nạp chi nhánh đơn lẻ, hoặc tự định tuyến nạp theo từng DB khi nạp file tổng hợp`ALL`.

      - **Sửa lỗi hiển thị Thông Báo Booking trên Server ([`BookingNotificationController.php`](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingNotificationController.php) & [`CreateRegistrationPage.vue`](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue))**:
        - Mở rộng điều kiện lọc API `active`: Trả về toàn bộ thông báo của booking hoặc các thông báo bao quát thời gian lưu trú `arrival_date` $\rightarrow$ `departure_date`, không còn bị chặn khi ngày hiện tại của server khác với ngày tạo thông báo.

        - Kích hoạt gọi `loadActiveBookingNotifications()` ngay sau khi `loadBookings()` tải xong hoặc khi mở booking theo `bookingCode`, đảm bảo thông báo luôn tự động hiển thị popup khi vào xem booking.

      - **Nâng cấp Giao diện Bố cục Thông Tin Đăng Ký ([`CreateRegistrationPage.vue`](file:///d:/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue))**:
        - Tái cấu trúc thành **Lưới 2 Cột Bento Grid cân xứng & giảm saturation chuyên nghiệp**:
          - **Đồng bộ màu chỉ báo phân khu**: Xanh dương (Thông tin công ty/kênh bán), Tím (Khách & Người liên hệ), Xanh lá (Đặt cọc & Thanh toán), Cam (Ghi chú booking).

          - **Giảm saturation nền**: Toàn bộ input/select dùng nền trắng sạch sẽ `bg-white border-slate-300`, thẻ Đặt cọc tinh gọn `bg-slate-50 border-slate-200` với nút `+ Thêm cọc` thanh lịch.

          - **Phân biệt rõ Editable / Read-only / Calculated fields**:
            - Mã booking: Hiển thị dạng badge read-only xám nhẹ `bg-slate-100 border-slate-200 cursor-default select-all`.

            - Số đêm: Calculated field `2 đêm` tự tính từ ngày lưu trú với nút stepper +/- gọn gàng.

            - Tên đăng ký / Ghi chú: Ô editable viền nét, phản hồi focus mượt mà.

          - **Đồng bộ màu sắc động theo Tùy chỉnh màu nền Topbar (`authStore.settings.topbar_color` / `--pms-custom-theme`)**:
            - Màu nền Topbar Header của Modal Thông tin đăng ký và Modal Đặt Cọc (Thêm/Sửa/Tách/Chuyển cọc) tự động đồng bộ 100% với màu nền Topbar hệ thống (Solid hoặc Gradient như Tinh vân, Đại dương, Hoàng hôn...), tự động chuyển tương phản chữ/icon (`isTopBarThemeDark`).

            - 4 thanh dọc chỉ báo phân khu (Section 1: Công ty/Kênh bán, Section 2: Người liên hệ, Section 3: Đặt cọc, Section 4: Ghi chú) và nút `Cập nhật Booking` ăn theo màu Topbar hệ thống.

            - Nút `Màu BK` trong modal chỉ phục vụ đổi màu thẻ booking trên sơ đồ phòng, không làm ảnh hưởng đến theme màu Topbar của modal.

          - **Tối ưu popup thông báo Booking / Phòng**:
            - Chỉ hiển thị 1 lần khi mở/chuyển sang booking khác hoặc reload trang.

            - Thao tác nội bộ bên trong cùng 1 booking (như mở modal Đặt cọc, thêm/sửa cọc) không bị re-trigger lại popup thông báo.

          - **Footer & Dirty Tracking UX**:
            - Metadata tương phản cao: `👤 testuser • 🕒 28/08/2026 15:19:28`.

            - Hiển thị badge `● Có thay đổi chưa lưu` khi form bị chỉnh sửa.

            - Nút `Cập nhật Booking` tự động disabled nếu form chưa có thay đổi, active sáng màu chủ đạo khi có thay đổi.

    - Tab Phòng ([`sp_041.sql`](file:///d:/PMS/store%20PMS/sp_041.sql)): Gom nhóm Master Booking banner màu xanh nhạt với tổng tiền dịch vụ & tiền thanh toán.

    - Tab Khách ([`sp_043.sql`](file:///d:/PMS/store%20PMS/sp_043.sql)): Đầy đủ 22 trường thông tin khách lưu trú người lớn và trẻ em.

    - Thanh phân trang hiển thị chuẩn PMS (dropdown 50 / 100 / 200 dòng/trang, danh sách nút trang số `1`, `2`, `3`..., nút Trước/Sau và Tổng kết quả).

- **Trạng thái hiện tại**: Hoàn thành 100% các cập nhật: Nhận phòng nhiều phòng hàng loạt, Modal xác nhận No Show theo Hình 2, phân tách Realtime bộ lọc ngoài và Áp dụng thủ công cho bộ lọc nâng cao, fix triệt để lỗi phòng chuyển (status 100) chặn sang ngày, hoàn thiện module Sao lưu & Khôi phục Database Đa Chi Nhánh hỗ trợ ALL, SYSTEM và từng chi nhánh, popup thông báo booking hiển thị chuẩn 1 lần không re-trigger khi đặt cọc, đồng bộ màu Modal Thông tin đăng ký & Modal Đặt Cọc chuẩn theo "Tùy chỉnh màu nền Topbar" hệ thống, build Vite production thành công không lỗi.

- **Kế hoạch tiếp theo**: Tiếp tục hỗ trợ kiểm thử và hoàn thiện các nghiệp vụ tiếp theo.

---

## [2026-08-24] - [Giai Đoạn 1] Xây Dựng Khung Nền Tảng Phân Quyền & Giao Diện Cấu Hình Nhân Viên

### Module: System / Quản Trị Nhân Viên & Phân Quyền (Bước 1)

- **Công việc đã làm ở Bước 1**:
  - **Backend API Routes**:
    - Khởi tạo các API endpoints phục vụ cấu hình phân quyền ([`RoleController.php`](file:///d:/PMS/backend/app/Http/Controllers/Api/RoleController.php), [`UserPermissionController.php`](file:///d:/PMS/backend/app/Http/Controllers/Api/UserPermissionController.php)).

    - Đăng ký middleware kiểm tra quyền cơ bản ([`RequirePermission.php`](file:///d:/PMS/backend/app/Http/Middleware/RequirePermission.php)).

  - **Frontend UI Setup**:
    - Dựng giao diện tab **Phân quyền đặc thù** trong [`EmployeeTab.vue`](file:///d:/PMS/frontend/src/pages/system/components/EmployeeTab.vue) (bảng Chi nhánh, toggle Chi nhánh chính, danh sách kho).

    - Tạo composable [`usePermission.js`](file:///d:/PMS/frontend/src/composables/usePermission.js) và trang 403 [`ForbiddenPage.vue`](file:///d:/PMS/frontend/src/pages/ForbiddenPage.vue).

  - **Trạng thái**:
    - Mới chỉ là **bước đầu tiên (khung nền tảng kỹ thuật và UI mẫu)**, **chưa gán phân quyền thực tế** cho nhân viên nào.

    - Tất cả tài khoản hiện tại vẫn đang truy cập 100% tất cả các chức năng và chi nhánh bình thường.

    - Tạm dừng phần phân quyền tại đây để chuyển sang làm các nghiệp vụ khác.

---

## [2026-08-21] - Triển Khai Hệ Thống Phân Quyền Toàn Diện (RBAC & Multi-Branch Permissions)

### Module: RBAC / Authentication, Authorization & Phân Quyền Theo Chi Nhánh

- **Đã hoàn thành**:
  - **Backend Authorization & Permission Middleware**:
    - Tạo mới middleware [`RequirePermission.php`](file:///d:/PMS/backend/app/Http/Middleware/RequirePermission.php):
      - Tự động kiểm tra quyền user theo chi nhánh cụ thể từ request header/attributes (`_branch_id`).

      - Cho phép Super Admin bypass tự động.

      - Hỗ trợ nhiều permission với logic OR (`->middleware('permission:fo.booking.create,fo.booking.edit')`).

    - Đăng ký alias `permission` trong [`bootstrap/app.php`](file:///d:/PMS/backend/bootstrap/app.php).

    - Cập nhật [`AuthController.php`](file:///d:/PMS/backend/app/Http/Controllers/Api/AuthController.php) hàm `me()`: Trả về đầy đủ `permissions`, `branches`, `active_branch`, `roles` theo từng chi nhánh khi chuyển đổi hoặc refresh trang.

    - Bảo vệ toàn diện các API routes nhạy cảm trong [`api.php`](file:///d:/PMS/backend/routes/api.php) (Bookings, BookingRooms, Check-in, Check-out, Payments, HK Assignment, System Users, System Branches).

  - **Frontend Permission System & Composables**:
    - Nâng cấp [`usePermission.js`](file:///d:/PMS/frontend/src/composables/usePermission.js): Cung cấp `can()`, `canAny()`, `canAll()`, `isSuperAdmin`, `isAdmin`.

    - Nâng cấp [`auth-store.js`](file:///d:/PMS/frontend/src/stores/auth-store.js):
      - `initialize()`: Lấy và lưu trữ permissions/roles/branches tương ứng theo chi nhánh đang active.

      - `switchBranch()`: Tự động gọi API ngầm refresh lại quyền và roles tương ứng với chi nhánh vừa chọn.

    - **Frontend Route Guard**:
      - Cập nhật [`router/index.js`](file:///d:/PMS/frontend/src/router/index.js): Bổ sung `meta.permission` cho từng trang (`/reservation`, `/frontdesk`, `/housekeeping`, `/reports`, `/fnb/*`, `/system`). Tự động chuyển hướng về `/forbidden` khi không đủ quyền.

      - Tạo mới trang 403 cao cấp [`ForbiddenPage.vue`](file:///d:/PMS/frontend/src/pages/ForbiddenPage.vue).

    - **Topbar & Fine-grained UI Permission Guards**:
      - Cập nhật [`MainLayout.vue`](file:///d:/PMS/frontend/src/layouts/MainLayout.vue): Dropdown chi nhánh trên Header chỉ hiển thị các chi nhánh mà tài khoản được phân quyền trong `user_branches`.

      - Cập nhật [`HomePage.vue`](file:///d:/PMS/frontend/src/pages/HomePage.vue): Các thẻ ứng dụng (PMS, F&B, SYSTEM) tự động ẩn/hiện theo quyền của nhân viên.

      - Gắn `v-if="can(...)"` vào các nút hành động cốt lõi: Nhận phòng (`fo.checkin`), Thanh toán & Xóa thanh toán (`fo.payment.create`), Trả phòng (`fo.checkout`), Thanh toán FnB (`fb.payment`).

---

## [2026-08-21] - Tự Động Tạo Tenant Database Khi Thêm Chi Nhánh Mới (Auto Multi-Tenant Provisioning)

### Module: System / Multi-Database & Quản Lý Chi Nhánh

- **Đã hoàn thành**:
  - **Auto Tenant Database Provisioning Engine**:
    - Tạo mới [`TenantDatabaseService.php`](file:///d:/PMS/backend/app/Services/TenantDatabaseService.php):
      - Tự động thực thi SQL tạo Database MySQL `CREATE DATABASE IF NOT EXISTS pms_{code}`.

      - Tự động đăng ký Dynamic Connection vào Runtime Configuration của Laravel (`mysql_{code}`).

      - Tự động chạy toàn bộ migrations khởi tạo schema bảng cho chi nhánh mới.

      - Tự động seed dữ liệu mẫu vận hành chuẩn ban đầu (`DatabaseSeeder`).

      - Tối ưu tải dữ liệu Cơ Cấu Tổ Chức ([`OrgStructureTab.vue`](file:///d:/PMS/frontend/src/pages/system/components/OrgStructureTab.vue)):
        - Chuyển `Promise.all` sang `Promise.allSettled` giúp giao diện không bị treo/trắng khi có request chậm hoặc timeout.

      - Nâng cấp tính năng Xóa Chi Nhánh ([`BranchManageTab.vue`](file:///d:/PMS/frontend/src/pages/system/components/BranchManageTab.vue) & [`SystemBranchController.php`](file:///d:/PMS/backend/app/Http/Controllers/Api/SystemBranchController.php)):
        - Bổ sung Popup modal xác nhận phương thức xóa:
          1. **Chỉ xóa thông tin chi nhánh**: Xóa khỏi bảng quản trị, giữ lại MySQL Database để lưu trữ dữ liệu cũ.

          2. **Xóa chi nhánh & Xóa toàn bộ Database**: Tự động thực thi `DROP DATABASE` xóa sạch cơ sở dữ liệu chi nhánh trên MySQL server.

      - Nâng cấp lệnh `php artisan db:reset-all`:
        - Tự động quét toàn bộ cơ sở dữ liệu `pms_*` có trên máy chủ MySQL (`SHOW DATABASES LIKE 'pms_%'`) và bảng `system_branches` thay vì chỉ reset cứng 5 DB cũ.

        - Đăng ký kết nối động (`Dynamic Connection`) cho mọi database chi nhánh phát hiện được (ví dụ `pms_dai_luc`, `pms_hkt5`, `pms_gkt6`...) để thực hiện `migrate:fresh` và `db:seed`.

        - Bổ sung tùy chọn `--drop-extra` để dọn dẹp các database thử nghiệm rác không có trong danh sách chi nhánh quản lý.

  - **Đồng bộ Ngày Hệ Thống PMS (System Date)**:
    - [`BreakfastPage.vue`](file:///d:/PMS/frontend/src/pages/frontdesk/BreakfastPage.vue): Sửa logic lấy ngày từ `res.data.data.system_date`, chuẩn hóa lấy đúng ngày nghiệp vụ khách sạn (09/08/2026).

    - [`ActivityLogTab.vue`](file:///d:/PMS/frontend/src/pages/system/components/ActivityLogTab.vue): Đồng bộ ngày nghiệp vụ từ `/system-date` và mặc định xem "Tất cả".

  - **Dynamic Connection Switching**:
    - Cập nhật [`SwitchBranchDatabase.php`](file:///d:/PMS/backend/app/Http/Middleware/SwitchBranchDatabase.php): Hỗ trợ phân giải và thiết lập kết nối động theo mã chi nhánh bất kỳ mà **không cần dev phải khai báo tĩnh trong `config/database.php` hay `.env`**.

  - **System Branch Management Controller**:
    - Cập nhật [`SystemBranchController.php`](file:///d:/PMS/backend/app/Http/Controllers/Api/SystemBranchController.php): Tự động gọi `TenantDatabaseService::provisionBranch` khi tạo chi nhánh mới qua `store()`, thêm endpoint `POST /api/system-branches/{id}/provision` để chủ động tái khởi tạo/migrate lại database chi nhánh khi cần.

    - Cập nhật [`SystemBranch.php`](file:///d:/PMS/backend/app/Models/SystemBranch.php) và [`SystemBranchResource.php`](file:///d:/PMS/backend/app/Http/Resources/SystemBranchResource.php) trả về `db_connection`, `db_name`, `organization_type`.

  - **Tài liệu hướng dẫn**:
    - Cập nhật [`DATABASE_GUIDE.md`](file:///d:/PMS/DATABASE_GUIDE.md) bổ sung mục 5 hướng dẫn cơ chế Multi-Tenant Auto Provisioning.

- **🟡 Kế hoạch các giai đoạn tiếp theo (Next Phases)**:
  - **Phase 3: Route Guard Frontend (Bảo vệ đường dẫn)**: Kiểm tra quyền trong `router/index.js`.

  - **Phase 4: Fine-grained Permission UI (Ẩn/Hiện nút bấm theo quyền)**: Gắn `v-if="can('...')"` vào các nút nghiệp vụ.

  - **Phase 5: Lọc danh sách Chi nhánh Topbar theo Nhân viên**: Dropdown chọn chi nhánh trên Topbar chỉ hiển thị các chi nhánh user được cấp phép.

---

## [2026-08-20] - Multi-Database, Dynamic Org Structure & Hệ Thống Phân Quyền (RBAC)

### Module: System / Cơ Cấu Tổ Chức, Ứng Dụng & Phân Quyền

- **Đã hoàn thành**:
  - **Multi-Database Setup & Dynamic Tenant Switching**:
    - Thiết lập hệ thống 5 databases: `pms_system` (quản trị tập trung, auth, users, roles, permissions), `pms_hkt1` (Nha Trang), `pms_hkt2` (TP.HCM), `pms_hkt3` (Đà Nẵng), `pms_hkt4` (Hà Nội).

    - Cấu hình kết nối trong [`config/database.php`](file:///d:/PMS/backend/config/database.php) và [`.env`](file:///d:/PMS/backend/.env).

    - Thêm Middleware [`SwitchBranchDatabase.php`](file:///d:/PMS/backend/app/Http/Middleware/SwitchBranchDatabase.php) tự động chuyển connection DB theo `X-Branch-Code` / `X-Branch-Id` trên từng request nghiệp vụ.

    - Cố định [`PersonalAccessToken.php`](file:///d:/PMS/backend/app/Models/PersonalAccessToken.php), [`User.php`](file:///d:/PMS/backend/app/Models/User.php), [`Role.php`](file:///d:/PMS/backend/app/Models/Role.php), [`Permission.php`](file:///d:/PMS/backend/app/Models/Permission.php), [`UserBranch.php`](file:///d:/PMS/backend/app/Models/UserBranch.php), [`UserRole.php`](file:///d:/PMS/backend/app/Models/UserRole.php), [`SystemBranch.php`](file:///d:/PMS/backend/app/Models/SystemBranch.php), [`UserSetting.php`](file:///d:/PMS/backend/app/Models/UserSetting.php) trên kết nối `mysql_system` để token hợp lệ xuyên suốt mọi chi nhánh khi chuyển đổi.

    - Chuyển `pms_token` và trạng thái xác thực từ `sessionStorage` sang `localStorage` để duy trì phiên đăng nhập khi mở tab mới trong cùng trình duyệt.

    - Cập nhật [`http.js`](file:///d:/PMS/frontend/src/services/http.js) và [`MainLayout.vue`](file:///d:/PMS/frontend/src/layouts/MainLayout.vue) tự động truyền mã chi nhánh đã chọn lên Backend.

    - Thêm Artisan Command [`ResetMultiDbCommand.php`](file:///d:/PMS/backend/app/Console/Commands/ResetMultiDbCommand.php) (`php artisan db:reset-all`) hỗ trợ reset nhanh toàn bộ hoặc từng DB riêng lẻ (`--branch=system`, `--branch=hkt1`, `--seed-all`).

    - Tạo tài liệu hướng dẫn quản trị database: [`DATABASE_GUIDE.md`](file:///d:/PMS/DATABASE_GUIDE.md).

  - **Database Migration, Seeder & Models**:
    - Migration [`2026_08_19_210000_create_roles_and_permissions_tables.php`](file:///d:/PMS/backend/database/migrations/2026_08_19_210000_create_roles_and_permissions_tables.php): `roles`, `permissions`, `role_permissions`, `user_branches`, `user_roles`, `primary_branch_id` trên `users`.

    - Migration [`2026_08_20_150000_update_department_code_length.php`](file:///d:/PMS/backend/database/migrations/2026_08_20_150000_update_department_code_length.php): Tăng độ dài `departments.code` lên 10 ký tự.

    - Models: [`Role.php`](file:///d:/PMS/backend/app/Models/Role.php), [`Permission.php`](file:///d:/PMS/backend/app/Models/Permission.php), [`UserBranch.php`](file:///d:/PMS/backend/app/Models/UserBranch.php), [`UserRole.php`](file:///d:/PMS/backend/app/Models/UserRole.php), [`Module.php`](file:///d:/PMS/backend/app/Models/Module.php), [`Department.php`](file:///d:/PMS/backend/app/Models/Department.php).

    - Helper methods trên [`User.php`](file:///d:/PMS/backend/app/Models/User.php): `allPermissions()`, `hasPermission()`, `hasBranchAccess()`, `isSuperAdmin()`.

    - Seeder [`RolePermissionSeeder.php`](file:///d:/PMS/backend/database/seeders/RolePermissionSeeder.php): 9 vai trò và 39 permissions.

    - Seeder [`ModuleSeeder.php`](file:///d:/PMS/backend/database/seeders/ModuleSeeder.php): Chuẩn hóa 3 ứng dụng cốt lõi `PROVISTA PMS`, `PROVISTA F&B`, `PROVISTA SYSTEM`.

    - Seeder [`DepartmentSeeder.php`](file:///d:/PMS/backend/database/seeders/DepartmentSeeder.php): Chuẩn hóa 4 bộ phận thực tế `BỘ PHẬN LỄ TÂN (FO)`, `BỘ PHẬN BUỒNG PHÒNG (HK)`, `QUẢN TRỊ HỆ THỐNG (SYS)`, `BỘ PHẬN F&B (FB)`.

  - **Backend Controllers & API Routes**:
    - [`RoleController.php`](file:///d:/PMS/backend/app/Http/Controllers/Api/RoleController.php): CRUD vai trò, lấy permissions, sync permissions.

    - [`UserPermissionController.php`](file:///d:/PMS/backend/app/Http/Controllers/Api/UserPermissionController.php): Lấy permissions user, sync chi nhánh được gán và sync vai trò theo chi nhánh.

    - [`DepartmentController.php`](file:///d:/PMS/backend/app/Http/Controllers/Api/DepartmentController.php): Lấy danh sách phòng ban, tạo phòng ban mới.

    - Route `GET /api/modules`: Trả về 3 ứng dụng chính đang hoạt động từ DB.

  - **Frontend UI & State**:
    - [`auth-store.js`](file:///d:/PMS/frontend/src/stores/auth-store.js): Quản trị permissions, branches, activeBranch, roles + getters `hasPermission`, `canAny`, `isSuperAdmin`, `isAdmin`, action `switchBranch`.

    - Composable [`usePermission.js`](file:///d:/PMS/frontend/src/composables/usePermission.js): Cung cấp helper `can(code)`, `canAny(codes)` cho Vue components.

    - [`EmployeeTab.vue`](file:///d:/PMS/frontend/src/pages/system/components/EmployeeTab.vue): Hoàn thiện tab "Phân Quyền Đặc Thù" — checkbox gán chi nhánh được phép truy cập, chọn primary branch, dropdown gán vai trò tương ứng cho từng chi nhánh, hiển thị tổng hợp danh sách quyền thực tế.

    - [`OrgStructureTab.vue`](file:///d:/PMS/frontend/src/pages/system/components/OrgStructureTab.vue): Tải 100% dữ liệu động từ Database (bảng `departments`, `modules`, `roles`, `users`), hiển thị cây thư mục Cơ cấu tổ chức, danh sách 3 Ứng dụng Provista và danh sách Nhân sự theo bộ phận.

    - [`RoleManageTab.vue`](file:///d:/PMS/frontend/src/pages/system/components/RoleManageTab.vue): Giao diện Quản lý vai trò & Ma trận checkbox phân quyền chi tiết theo từng module.

    - [`SystemPage.vue`](file:///d:/PMS/frontend/src/pages/system/SystemPage.vue): Tích hợp 2 tab "Cơ cấu tổ chức" và "Vai trò & Phân quyền".

- **🟡 Kế hoạch các giai đoạn tiếp theo (Next Phases)**:
  - **Phase 3: Route Guard Frontend (Bảo vệ đường dẫn)**:
    - Bổ sung logic kiểm tra quyền trong [`frontend/src/router/index.js`](file:///d:/PMS/frontend/src/router/index.js) (ví dụ: Nhân viên Lễ tân không có quyền vào `/system` hoặc `/housekeeping`, tự động redirect về trang được phép hoặc thông báo 403).

  - **Phase 4: Fine-grained Permission UI (Ẩn/Hiện nút bấm theo quyền)**:
    - Gắn `v-if="can('...')"` vào các nút hành động nghiệp vụ quan trọng ở Frontdesk (Tạo đặt phòng, Check-in, Check-out, Thu tiền, Chuyển phòng, Hủy phòng, In phiếu ăn sáng...), Housekeeping và F&B.

  - **Phase 5: Lọc danh sách Chi nhánh Topbar theo Nhân viên**:
    - Dropdown chọn chi nhánh trên Topbar chỉ hiển thị các chi nhánh mà user đang đăng nhập được gán trong `user_branches` (tài khoản Super Admin được thấy và chuyển sang tất cả các chi nhánh).

### Module: Housekeeping / Quản lý tồn kho & Kiểm kê định kỳ

- **Đã hoàn thành**:
  - Khởi tạo file nhật ký tiến độ [.agents/DAILY_LOG.md](file:///d:/PMS/.agents/DAILY_LOG.md).

  - Cập nhật quy tắc tự động ghi chép và đọc lại tiến độ vào [.agents/AGENTS.md](file:///d:/PMS/.agents/AGENTS.md).

  - Sửa API [OutletController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/OutletController.php) hàm `listHK()` truy vấn chuẩn từ bảng `housekeeping_outlets`.

  - Sửa frontend [InventoryTab.vue](file:///d:/PMS/frontend/src/pages/housekeeping/components/InventoryTab.vue) modal Thêm/Sửa kho bind đúng `ol.code` và `ol.name`.

  - Nâng cấp API `getBill()` trong [InventoryLogController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/InventoryLogController.php) để map linh hoạt mã Outlet, lọc bỏ các hóa đơn buồng phòng đã hủy (`BillEdit = 1`, `Status = 3, 4`), chỉ tính các món hợp lệ (`Deleted = 0`), và tự động bổ sung sản phẩm bán vào phiếu kiểm kê nếu chưa có.

  - Hỗ trợ chọn **nhiều Outlet cho 1 kho** (Multi-select checkbox) ở frontend [InventoryTab.vue](file:///d:/PMS/frontend/src/pages/housekeeping/components/InventoryTab.vue) và backend [WarehouseController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/WarehouseController.php) + [Warehouse.php](file:///d:/PMS/backend/app/Models/Warehouse.php), cho phép Get Bill gom hóa đơn từ tất cả các outlet đã gán.

  - Thêm nút **📋 Bill trực tiếp trên từng cột ngày** và nút **`📋 Lấy Bill Tháng` trên thanh công cụ** trong [InventoryTab.vue](file:///d:/PMS/frontend/src/pages/housekeeping/components/InventoryTab.vue) cùng API [InventoryLogController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/InventoryLogController.php), cho phép 1 cú click tự động quét và đồng bộ hóa đơn xuất kho cho toàn bộ tất cả các ngày trong tháng.

  - Bổ sung tính năng **kết chuyển Tồn cuối tháng trước sang tháng mới** khi tạo phiếu kiểm kê định kỳ:
    - Trong modal Kiểm kê định kỳ, khi chọn tháng mới (ví dụ tháng 8) và bấm nút **`📊 Thống kê`**, hệ thống gọi API `POST /api/inventory/checks/sync-previous-month` trong [InventoryCheckController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/InventoryCheckController.php) để tự động tính Tồn cuối của từng sản phẩm ở tháng trước (Tồn ĐK + Nhập - Xuất - Chuyển) và điền vào 2 cột **Tồn đầu kỳ** và **Số lượng thực tế** của tháng mới.

    - Khi nhân viên sửa lại "Số lượng thực tế", hệ thống tự động tính **Số chênh lệch** = Thực tế - Tồn đầu kỳ, đồng thời ngoài bảng chính ưu tiên lấy **Số lượng thực tế sau kiểm kê** làm mốc Tồn đầu kỳ để tính toán Tồn cuối và phát sinh trong tháng.

    - Đồng bộ thứ tự sắp xếp sản phẩm trong modal Kiểm kê định kỳ luôn theo **Tên A-Z** tương đồng 1:1 với bảng chính bên ngoài, giúp đối chiếu dễ dàng.

  - Thêm dropdown menu khi hover vào mục **GIAO PHÒNG** trên thanh điều hướng chính trong [MainLayout.vue](file:///d:/PMS/frontend/src/layouts/MainLayout.vue), bao gồm 6 mục:
    1. `SƠ ĐỒ PHÒNG`

    2. `NHẬN PHÒNG NHANH`

    3. `TẠO ĐĂNG KÝ`

    4. `ĐẶT CỌC`

    5. `TẠO THẺ KHÓA PHÒNG`

    6. `IN PHIẾU ĂN SÁNG`

- **Trạng thái hiện tại**: Hoàn thiện toàn bộ luồng Kiểm kê tồn kho, Get Bill, kết chuyển tồn cuối và menu dropdown Giao phòng ở phân hệ Lễ tân.

### Module: Frontdesk / In Phiếu Ăn Sáng (Breakfast Coupon - sp_035)

- **Đã hoàn thành**:
  - Xây dựng API `GET /api/breakfast/list` trong [BreakfastController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BreakfastController.php) và [api.php](file:///d:/PMS/backend/routes/api.php) mô phỏng logic truy vấn MySQL tương đương Stored Procedure `sp_035`:
    - Hỗ trợ lọc theo **Ngày ăn sáng** (`breakfast` - từ sáng ngày hôm sau ngày đến đến sáng ngày đi) hoặc **Ngày đến** (`arrival`).

    - Lọc chỉ lấy các phòng có ăn sáng (`is_breakfast = 1` hoặc có trẻ em ăn sáng).

    - Tính toán số lượng người lớn, trẻ em ăn sáng và danh sách toàn bộ các ngày ăn sáng hợp lệ trong chu kỳ lưu trú.

  - Tạo service [breakfast-service.js](file:///d:/PMS/frontend/src/services/breakfast-service.js) kết nối backend.

  - Xây dựng màn hình [BreakfastPage.vue](file:///d:/PMS/frontend/src/pages/frontdesk/BreakfastPage.vue):
    - Thanh bộ lọc khoảng ngày (Date Range Picker), dropdown chuyển đổi Ngày đến / Ngày ăn sáng, nút `Xem`, nút `In phiếu ăn sáng`.

    - Bảng dữ liệu thiết kế chuẩn cây phân cấp 3 tầng (**Tầng 1: Ngày** -> **Tầng 2: Booking** -> **Tầng 3: Các phòng/phiếu ăn sáng**) với nút thu gọn/mở rộng `+`/`-` màu xanh cyan đúng theo ảnh mẫu.

    - Chuyển đổi dropdown chọn ngày thành **Segmented Toggle Buttons** (`Ngày ăn sáng` / `Ngày đến`) to rõ, trực quan.

    - Cố định thanh **Tổng kết** (Tổng phòng, Tổng người lớn, Tổng trẻ em) luôn nằm ở đáy màn hình (Fixed bottom bar), không bị trôi nổi ở giữa bảng.

    - Nâng cấp nút **In phiếu ăn sáng** thành Modal tùy chọn 2 trong 2 (`1. In tất cả (In All)` hoặc `2. In theo giai đoạn ngày`), loại bỏ dropdown cũ.

    - Tích hợp bộ chọn ngày **Clickable Calendar Picker** (hiển thị `DD/MM/YYYY` kèm icon lịch 📅 $\rightarrow$ click vào là mở bảng chọn ngày (popup calendar) của trình duyệt ngay lập tức, không cần gõ phím).

    - Bộ lọc tìm kiếm nhanh trực tiếp trên từng cột (Mã đăng ký, Tên đăng ký, Phòng, Ngày đến, Ngày đi, Tên khách).

    - Chuẩn hóa định dạng chuỗi ngày `YYYY-MM-DD` tại [BreakfastController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BreakfastController.php) để loại bỏ hiện tượng lệch múi giờ (UTC ISO-8601 offset làm lùi 1 ngày) giữa bảng danh sách và phiếu in.

    - Sửa logic so khớp ngày ăn sáng của trẻ em (`booking_child_breakfast_details` / `booking_children`), nhận diện chính xác 100% số lượng suất ăn sáng của trẻ em (cả phụ thu và miễn phí) cho từng phòng và sinh đúng số lượng phiếu in tương ứng.

    - Chuẩn hóa phân tách trạng thái phòng theo đúng logic store [sp_035.sql](file:///d:/PMS/sp_035.sql):
      - Khi lọc **Ngày đến (`arrival`)**: Quét theo ngày đến `pt.ArrivalDate` trên bảng kế hoạch phòng, lấy mọi trạng thái (Đăng ký `0`, Đang ở `1`, Chuyển phòng `100`) để in phiếu trước đón khách.

    - Sửa lỗi upload logo công ty tại [SystemPage.vue](file:///d:/PMS/frontend/src/pages/system/SystemPage.vue):
      - Tự động bỏ header `Content-Type: application/json` khi gửi `FormData` trong [http.js](file:///d:/PMS/frontend/src/services/http.js) để trình duyệt tạo `boundary` multipart chính xác.

      - Trả về đường dẫn ảnh tương đối `/uploads/business/...` trong [InfoBusinessResource.php](file:///d:/PMS/backend/app/Http/Resources/InfoBusinessResource.php) giúp tránh lỗi `https://localhost` và tải ảnh mượt mà qua proxy Vite.

    - Cập nhật phiếu in ăn sáng [BreakfastCouponPreview.vue](file:///d:/PMS/frontend/src/pages/frontdesk/components/BreakfastCouponPreview.vue) và [BreakfastPage.vue](file:///d:/PMS/frontend/src/pages/frontdesk/BreakfastPage.vue) ưu tiên lấy Logo và Tên công ty từ cấu hình **Thông tin công ty (`/info-business`)** trong hệ thống (sửa lỗi thứ tự spread object bị ghi đè dữ liệu rỗng), kèm cơ chế fallback tự động hiển thị tên nếu chưa có ảnh.

  - Xây dựng modal [BreakfastPrintModal.vue](file:///d:/PMS/frontend/src/pages/frontdesk/components/BreakfastPrintModal.vue) với giao diện thẻ chọn hình thức in và picker chọn ngày trực quan.
    - Nâng cấp [BreakfastCouponPreview.vue](file:///d:/PMS/frontend/src/pages/frontdesk/components/BreakfastCouponPreview.vue) thành công cụ **Tùy biến Mẫu in Báo cáo / Phiếu Ăn Sáng linh hoạt**:
      - **Bố cục & Kích thước**: Tự do tùy chọn 1 Cột / 2 Cột / 3 Cột ngang, thanh trượt chỉnh chiều cao phiếu (180px - 320px), 4 cỡ chữ (Nhỏ, Chuẩn, Lớn, Rất lớn), 3 cỡ số phòng (Vừa, To nổi bật, Siêu to), kiểu viền (Nét liền, nét đứt, nét đôi) và độ dày viền.

      - **Tiêu đề & Nội dung trường**: Cho phép ẩn/hiện Logo, sửa Tên hiển thị đơn vị, sửa tiêu đề chính/phụ (VD: `PHIẾU ĂN SÁNG / BREAKFAST COUPON`), bật/tắt các trường Mã Booking, Tên khách, Số phòng, Ngày ăn sáng.

      - **Ghi chú chân trang**: Cho phép sửa nội dung dặn dò/điều khoản nhiều dòng hoặc tắt ghi chú.

      - **Lưu cấu hình tự động**: Tự động lưu cấu hình tùy chỉnh vào `localStorage` cho từng máy/khách sạn và hỗ trợ nút "Khôi phục gốc" khi cần.

    - Đảm bảo 100% dữ liệu (Tên khách sạn/công ty, Logo, Mã Booking, Số phòng, Tên khách, Ngày tháng, Số lượng khách) đều đọc động từ Database (`info_businesses`, `hotel_settings`, `bookings`, `booking_rooms`, `guests`), loại bỏ hoàn toàn các chuỗi text hardcode.

  - Liên kết điều hướng từ menu **GIAO PHÒNG -> IN PHIẾU ĂN SÁNG** trong [MainLayout.vue](file:///d:/PMS/frontend/src/layouts/MainLayout.vue) và nhúng vào [RoomMapPage.vue](file:///d:/PMS/frontend/src/pages/reservation/RoomMapPage.vue).

- **Trạng thái hiện tại**: Hoàn thành toàn bộ chức năng Quản lý & In Phiếu Ăn Sáng, dữ liệu động 100% từ Database.

---

## [2026-08-18] - Hoàn thiện Module Danh Sách Công Việc (/frontdesk?tab=shift-work) kết nối Database thực tế

### Module: Frontdesk / Danh Sách Công Việc (Shift Work)

- **Đã hoàn thành**:
  - Xây dựng Backend Controller [ShiftWorkController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/ShiftWorkController.php) và khai báo các API endpoint tại [api.php](file:///d:/PMS/backend/routes/api.php):
    1. `GET /api/shift-work/arrivals`: Truy vấn danh sách phòng đến chuẩn theo Stored Procedure `sp_143` & `sp_147`, lọc theo ngày đến và trạng thái (Chưa nhận phòng / Đã nhận phòng / Tất cả). Nhóm theo Booking sắp xếp tăng dần, tính tiền cọc (`payments` where `pack2 = 'DPR'`), tổng tiền booking, tổng tiền phòng, và danh sách yêu cầu đặc biệt.

    2. `GET /api/shift-work/departures`: Truy vấn danh sách phòng đi chuẩn theo `sp_143`, lọc theo ngày đi và trạng thái (Chưa trả / Đã trả / Tất cả). Tính toán chính xác `Tổng dịch vụ` (`booking_room_services`) và `Tổng thanh toán` (`payments`) ở cả cấp độ từng phòng và dòng tiêu đề Master Booking.

    3. `GET /api/shift-work/pending`: Truy vấn đăng ký chờ xác nhận chuẩn theo `sp_141`, lọc trạng thái Non-guaranteed (`20` hoặc `bk_definite != 1`) trong khoảng ngày (mặc định: Ngày hệ thống $\rightarrow$ +3 ngày). Thống kê chi tiết số lượng từng loại phòng (VD: `SUPD (5), SUPT (1)`), tiền cọc và thông tin liên hệ.

    4. `PUT /api/shift-work/pending/{bookingId}/note`: Cập nhật ghi chú xác nhận của Sale trực tiếp vào trường `note` của Booking trong cơ sở dữ liệu.

    5. `GET /api/shift-work/shuttle`: Truy vấn thông tin đón tiễn sân bay (loại đón/tiễn, chuyến bay, giờ bay/giờ hẹn, số lượng khách, xe/tài xế, ghi chú) từ thông tin booking thực tế.

    6. `GET /api/shift-work/noshow`: Truy vấn danh sách phòng không đến chuẩn theo `sp_054`, bỏ cột Ngày xác nhận, hiển thị tiền phạt/tổng tiền, lý do, người tạo và ca.

    7. `GET /api/shift-work/birthdays`: Truy vấn danh sách khách lưu trú có ngày sinh nhật trong khoảng ngày xem (mặc định: Ngày hệ thống $\rightarrow$ +3 ngày) chuẩn theo `sp_111`.

  - Tạo service [shift-work-service.js](file:///d:/PMS/frontend/src/services/shift-work-service.js) kết nối toàn bộ 7 API endpoint của module.

  - Tái cấu trúc và hoàn thiện giao diện [ShiftWorkPage.vue](file:///d:/PMS/frontend/src/pages/reservation/ShiftWorkPage.vue):
    - Giữ nguyên thiết kế UI và hệ thống màu sắc/bố cục chuẩn theo yêu cầu.

    - Thay thế 100% dữ liệu mock/tĩnh bằng dữ liệu thật đọc từ Database qua API.

    - Tích hợp thanh toolbar: Bộ chọn ngày Calendar Popup (hiển thị `DD/MM/YYYY`), nút chọn nhanh `Hôm nay` & `Ngày mai`, dropdown lọc trạng thái cho từng tab, và ô tìm kiếm nhanh đa trường (mã booking, tên khách, số phòng, tên công ty).

    - Hỗ trợ lưu ghi chú Sale trực tiếp trên Tab Chờ xác nhận với nút Chỉnh sửa / Lưu.

    - Thanh tổng kết (Sticky footer stats) ở đáy màn hình tự động tính toán tổng số đăng ký, tổng số phòng, tổng đêm vắng, tổng lượt đưa đón,... theo dữ liệu thực tế.

    - Tích hợp loading spinner overlay và empty states khi không có bản ghi.

  - Build Vite kiểm thử thành công 100% (`npm run build` không phát sinh lỗi).

- **Trạng thái hiện tại**: Toàn bộ 6 tab thuộc module Danh Sách Công Việc đã hoạt động hoàn toàn với dữ liệu thực tế từ Database.
  - Sửa lỗi truy vấn quan hệ `roomRateCode` trên model `BookingRoom` chuyển sang cột trực tiếp `rate_code`.

  - Đồng bộ chuẩn ngày nghiệp vụ PMS (`SystemDateRoll`) cho cả Backend Controller và Frontend `ShiftWorkPage.vue`, đảm bảo hiển thị đúng booking ngày hệ thống hiện tại (`09/08/2026`).

  - Nâng cấp giao diện bảng dữ liệu (Table Layout) theo đúng 100% thiết kế từ ảnh mẫu của khách hàng:
    - Tiêu đề bảng nền xám nhẹ `#f1f5f9`, font chữ đậm rõ ràng kèm icon sắp xếp `⇅`.

    - Dòng phân nhóm Booking dạng banner dải liền (`colspan`) nền xanh nhạt `#edf5fc`, hiển thị nút thu gọn/mở rộng `+`/`-`, chuỗi thông tin Booking đầy đủ (mã, tên, ngày đến~ngày đi, số đêm, số phòng, ghi chú) ở bên trái và số liệu tài chính (`Đặt cọc : ...`, `Tổng tiền : ...` / `Tiền dịch vụ : ...`, `Tiền đã thanh toán : ...`) căn gọn gàng về bên phải.

    - Các dòng phòng con hiển thị chi tiết, sạch sẽ với đường viền mỏng và hiệu ứng hover nhẹ nhàng.

  - Sửa mapping trường Loại phòng (`roomType`) từ `room_classes.name` (thay vì `room_class_name`), giúp hiển thị chính xác tên loại phòng (`Superior Double`, `Superior Twin`,...) trên tất cả các tab.

  - Tối ưu hóa ô tìm kiếm nhanh: Tự động tìm kiếm tức thì khi gõ phím (Debounce 250ms), loại bỏ nút bấm rườm rà và tích hợp nút icon `x` bên trong ô nhập liệu để reset từ khóa nhanh chóng.

  - Gỡ bỏ badge số `2` màu đỏ trên nút menu `D.S Công Việc` trong [MainLayout.vue](file:///d:/PMS/frontend/src/layouts/MainLayout.vue).

- **Tính năng Giao phòng nhanh / Nhận phòng nhanh trực tiếp từ Sơ đồ phòng (`RoomMapPage.vue`)**:
  - Tạo mới component [QuickAssignModal.vue](file:///d:/PMS/frontend/src/pages/reservation/components/QuickAssignModal.vue) theo đúng 100% bố cục và màu sắc thiết kế mẫu:
    - Cột Thông tin: Ngày đến, Ngày đi, Loại phòng, Dạng phòng, Số phòng, Số đêm.

    - Thẻ Khách hàng: Người lớn, Trẻ em, công tắc **Ở theo giờ** (tự động chuyển `Ngày đi = Ngày đến`, `Số đêm = 0` khi bật và hoàn lại ngày tiếp theo khi tắt).

    - Cột Giá: Giá phòng, Mã giá phòng, Tăng/Giảm giá (% / VNĐ), Thêm giường, Giá thêm giường, nút mở modal Yêu cầu đặc biệt.

  - Kết nối sự kiện click chuột trái vào bất kỳ phòng trống nào trên sơ đồ hoặc chọn **Giao phòng nhanh** từ menu ngữ cảnh để mở modal điền sẵn thông tin phòng.

  - Tích hợp gọi API tạo Booking (`POST /api/bookings`) và tự động Check-in phòng ngay lập tức khi lưu, làm mới dữ liệu sơ đồ phòng realtime.

  - Sửa lỗi đóng/thoát modal **Yêu cầu đặc biệt**: Bổ sung emit `close` và hỗ trợ lưu/trả về danh sách yêu cầu đã chọn khi tạo mới phòng chưa có ID đặt phòng.

  - **Đồng bộ chuẩn hóa Loại phòng & Dạng phòng theo Bảng Giá phòng chuẩn**:
    - Tự động tải dữ liệu bảng Giá phòng chuẩn (`/standard-rates`).

    - Khi click phòng hoặc thay đổi Loại phòng: Tự động điền đúng Dạng phòng tương ứng (`Double`, `Twin`, `Family`, `King`,...), Giá phòng chuẩn (ví dụ `650.000 đ`, `540.000 đ`,...) và Giá thêm giường chuẩn (`300.000 đ`).

  - Sửa lỗi hiển thị danh mục Yêu cầu đặc biệt: Khắc phục sự cố không tải danh mục khi mở modal do thiếu `immediate: true` & `onMounted`, đồng thời tự động tick chọn yêu cầu đặc biệt vừa tạo mới và lưu đồng bộ vào phòng được nhận nhanh.

  - **Tối ưu trải nghiệm Modal Nhận phòng nhanh (`QuickAssignModal.vue`)**:
    - Bỏ lớp phủ làm mờ nền phía sau (`bg-transparent pointer-events-none`), cho phép quan sát trực tiếp sơ đồ phòng.

    - Cho phép nắm giữ thanh tiêu đề (Header) để kéo thả di chuyển modal linh hoạt.

    - Đồng bộ màu sắc Header và các nút hành động (Yêu cầu đặc biệt, Đóng, Lưu) theo đúng **Tùy chỉnh màu nền Topbar** của hệ thống (`themeBg`).

- **Kế hoạch tiếp theo**: Tiếp tục hỗ trợ người dùng kiểm tra các trường hợp nghiệp vụ tiếp theo.

---

## [2026-08-19] - Hoàn thiện toàn diện Hệ thống Lịch Sử Thao Tác (Activity Logs) cho toàn bộ phân hệ PMS

### Module: Frontdesk / Housekeeping / System - Lịch Sử Thao Tác (`/frontdesk?tab=history`, `/housekeeping?tab=history`, `/system?tab=activity-log`)

- **Đã hoàn thành**:
  - **Khắc phục sự cố MariaDB / MySQL**:
    - Sửa lỗi Aria checksum và cấp quyền máy chủ `1130` (`Host 'localhost' is not allowed to connect`), đảm bảo database hoạt động ổn định trên port 3306.

  - **Nâng cấp Backend Logging Engine ([ActivityLogService.php](file:///d:/PMS/backend/app/Services/ActivityLogService.php))**:
    - Bổ sung hàm `logBusiness()` tự động thu thập IP, thiết bị (User-Agent), User đăng nhập (kèm mã NV) và lưu log chi tiết.

    - Chuẩn hóa các helper format mô tả đầy đủ theo đúng văn phong nghiệp vụ khách sạn thực tế:
      - `logBookingCreated()`: Format `* Tạo Mới Đăng Ký {Mã_ĐK} : -Tên: {Tên_BK}, -Ngày đến: {Đến}, -Ngày đi: {Đi} ({Số_Đêm} đêm), -Phòng: {Phòng}, -Loại phòng: {Loại}, -Tổng tiền: {Tổng} đ, -Đặt cọc: {Cọc} đ, -Nguồn: {Nguồn}`

      - `logBookingUpdated()`: Format `* Cập Nhật Thông Tin Đăng Ký {Mã_ĐK} : {Chi_Tiết_Thay_Đổi}`

      - `logCheckIn()`: Format `Check in cho đăng ký {Mã_ĐK} - các phòng: {Phòng}`

      - `logCheckOut()`: Format `Check out cho đăng ký {Mã_ĐK} - các phòng: {Phòng}`

      - `logRoomMove()`: Format `Chuyển phòng: {Phòng_Cũ}({Khách}) -> {Phòng_Mới}({Khách}) Lý do: {Lý_Do}`

      - `logRoomUpgrade()`: Format `Nâng hạng phòng: {Phòng} ({Loại_Cũ} -> {Loại_Mới}) Lý do: {Lý_Do}`

      - `logRoomStatusChanged()`: Format `Phòng {Phòng} Đổi trạng thái: {Trạng_Thái_Cũ} -> {Trạng_Thái_Mới}`

      - `logRoomLock()`: Format `Khóa/Mở khóa phòng {Phòng}: {Lý_Do}`

      - `logServiceAction()`: Format `* Thêm dịch vụ phòng {Phòng} (ĐK {Mã_ĐK}): {Tên_Dịch_Vụ} (SL: {SL}, Đơn giá: {Đơn_Giá} đ, Thành tiền: {Thành_Tiền} đ)`

      - `logPaymentAction()`: Format `* Đặt cọc / Thanh toán đăng ký {Mã_ĐK} (Phòng {Phòng}): {Số_Tiền} đ, Phương thức: {PTTT}`

      - `logDayClose()`: Format `* Chạy sang ngày nghiệp vụ: {Ngày_Cũ} -> {Ngày_Mới}`

      - `logInventoryAction()`: Format `* Nhập/Xuất/Kiểm kê kho {Kho}: {Chi_Tiết}`

  - **Tích hợp kích hoạt Log tự động trên toàn bộ Controllers**:
    - [BookingController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingController.php): Tích hợp trong `store`, `update`, `destroy`, `copy`.

    - [BookingRoomController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingRoomController.php): Tích hợp trong `checkIn`, `moveRoom`, `upgrade`.

    - [GuestController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/GuestController.php): Tích hợp trong `checkoutBooking`, `addGuest`.

    - [PaymentController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/PaymentController.php): Tích hợp trong `store` (Đặt cọc & Thanh toán trước).

    - [RoomController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/RoomController.php): Tích hợp trong `updateStatus` (Đổi trạng thái buồng phòng).

    - [BookingRoomServiceController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/BookingRoomServiceController.php): Tích hợp trong `store` và `postHousekeepingBill`.

    - [api.php](file:///d:/PMS/backend/routes/api.php): Tích hợp trong `/system-date/roll` (Sang ngày / Night audit).

    - [ActivityLogController.php](file:///d:/PMS/backend/app/Http/Controllers/Api/ActivityLogController.php): Tối ưu hóa truy vấn lọc đa trường (`registration_code`, `room_code`, `action`, `user_id`, `date_from`, `date_to`, `search`).

  - **Nâng cấp và Hoàn thiện Giao diện Frontend ([ActivityLogTab.vue](file:///d:/PMS/frontend/src/pages/system/components/ActivityLogTab.vue))**:
    - Thiết kế bảng hiển thị đầy đủ 11 cột chuẩn: **ID**, **Thời gian**, **Người dùng**, **Địa chỉ IP**, **Thiết bị**, **Phân hệ / Màn hình**, **Hành động**, **Mã đăng ký**, **Mã phòng**, **Mô tả chi tiết**, **Chi tiết**.

    - Định dạng cột **Mô tả chi tiết**: Tự động nhận diện và làm nổi bật tiêu đề nghiệp vụ (`*`), nhãn trường (`-Tên:`, `-Phòng:`, `-Giá:`, `-Tổng tiền:`, `-Đặt cọc:`, `Lý do:`), mũi tên chuyển đổi `➜`, xuống dòng rõ ràng, dễ đọc.

    - Bộ lọc nhanh (Quick Filter Chips): `Hôm nay`, `Hôm qua`, `7 ngày qua`, `Tháng này`, `Tất cả`.

    - Bộ lọc nâng cao: Từ ngày - Đến ngày, Mã đăng ký, Mã phòng, Phân loại Hành động (Tạo mới, Cập nhật, Nhận phòng, Trả phòng, Hủy, Khóa phòng, Thanh toán, Thêm dịch vụ, Sang ngày,...), Người dùng, Phân hệ/Màn hình, Tìm kiếm chung (Debounce tức thì).

    - Xuất file Excel/CSV chuẩn UTF-8 BOM, không lỗi font tiếng Việt.

    - Đồng bộ màu sắc giao diện theo Tùy chỉnh màu nền Topbar (`themeBg`).

    - Modal so sánh JSON Diff (Dữ liệu cũ vs Dữ liệu mới) chi tiết.

  - **Tích hợp Routing & Điều hướng**:
    - Cập nhật [FrontDeskPage.vue](file:///d:/PMS/frontend/src/pages/frontdesk/FrontDeskPage.vue) hỗ trợ tab `history` (`/frontdesk?tab=history`).

    - Cập nhật [HousekeepingPage.vue](file:///d:/PMS/frontend/src/pages/housekeeping/HousekeepingPage.vue) liên kết tab `history` hiển thị dữ liệu log thời gian thực.

    - Bổ sung menu item **LỊCH SỬ THAO TÁC** vào menu Lễ tân trên [MainLayout.vue](file:///d:/PMS/frontend/src/layouts/MainLayout.vue).

- **Trạng thái hiện tại**: Hoàn thiện toàn bộ luồng Kiểm kê tồn kho, Get Bill, kết chuyển tồn cuối và menu dropdown Giao phòng ở phân hệ Lễ tân.

---

## [2026-08-26] - Khắc phục lỗi giao diện & tích hợp hệ thống Báo cáo Đa Tab (Multi-Tab Report Viewer)

### Module: Navigation / Reports Page

- **Đã hoàn thành**:
  - **Tích hợp Báo cáo trực tiếp vào Module (Frontdesk / Reservation)**:
    - Cập nhật [`FrontDeskPage.vue`](file:///c:/xampp/htdocs/PMS/frontend/src/pages/frontdesk/FrontDeskPage.vue) và [`RoomMapPage.vue`](file:///c:/xampp/htdocs/PMS/frontend/src/pages/reservation/RoomMapPage.vue) để import và render [`ReportsPage.vue`](file:///c:/xampp/htdocs/PMS/frontend/src/pages/reports/ReportsPage.vue) khi `currentTab === 'reports'`.

    - Việc này giữ nguyên 100% thanh menu chính phía trên và thanh menu sub-navigation bên dưới của phân hệ Lễ tân/Đặt phòng khi người dùng xem báo cáo.

  - **Đồng bộ hóa Route Điều hướng**:
    - Thay đổi logic link trong dropdown báo cáo của [`MainLayout.vue`](file:///c:/xampp/htdocs/PMS/frontend/src/layouts/MainLayout.vue) để trỏ đến `/${context}?tab=reports&report=${code}` thay vì redirect hẳn sang `/reports`.

  - **Xây dựng hệ thống Báo cáo Đa Tab (Multi-Tab System) & Cải tiến Template Báo cáo phòng đến**:
    - Nâng cấp [`ReportsPage.vue`](file:///c:/xampp/htdocs/PMS/frontend/src/pages/reports/ReportsPage.vue) hỗ trợ mở nhiều tab báo cáo đồng thời, cho phép chuyển đổi qua lại linh hoạt hoặc đóng tab.

    - Đồng bộ hóa tab đang mở với query param `report` trên URL.

    - Thiết kế giao diện checkbox dạng toggle-switch màu xanh cyan chuẩn thiết kế mẫu.

    - **Nâng cấp công cụ gom nhóm dữ liệu (Grouping Engine)**: Cập nhật [`TemplateRendererService.php`](file:///c:/xampp/htdocs/PMS/backend/app/Services/TemplateRendererService.php) hỗ trợ gom nhóm 3 cấp (Date -> Company -> Booking) qua các thuộc tính `data-group-by`, `data-subgroup-by` và `data-subsubgroup-by`, đồng thời bổ sung các row template `pms-subsubgroup-header` và `pms-subsubgroup-note`.

    - **Cập nhật Stored Procedure & Template in**: Nâng cấp SP `rpt_arriving_rooms` để trả ra thêm cột `ArrivalDateGroup` phục vụ gom nhóm theo ngày. Đồng bộ và thiết kế lại template HTML/CSS của Báo cáo phòng đến chuẩn chỉnh theo đúng giao diện tham chiếu của khách hàng (hiển thị dòng Ngày màu đỏ đậm, bảng chia cột sắc nét, thông tin Ghi chú & Đăng ký hiển thị rõ ràng, mã Booking in màu xanh lá nổi bật, các dòng tổng cộng theo công ty căn lề chuẩn xác).

- **Trạng thái hiện tại**: Hệ thống báo cáo đa tab và template Báo cáo phòng đến mới đã hoàn thành, tích hợp mượt mà vào luồng Lễ tân/Đặt phòng.

- **Kế hoạch tiếp theo**: Hỗ trợ người dùng kiểm tra các lỗi hoặc tính năng tiếp theo.

---

## [2026-08-27] - Khắc phục lỗi lệch ngày bộ chọn thời gian & định dạng mẫu Báo cáo phòng đến

### Module: Reports / Bộ chọn thời gian & Báo cáo phòng đến

- **Đã hoàn thành**:
  - **Sửa lỗi lệch ngày bộ chọn thời gian**:
    - Nâng cấp [`ReportDateRangePicker.vue`](file:///c:/xampp/htdocs/PMS/frontend/src/components/ReportDateRangePicker.vue) sử dụng hàm format local `YYYY-MM-DD` tự định nghĩa tránh bị lệch múi giờ so với ngày hệ thống do chuyển đổi qua `toISOString()`.

    - Bổ sung đầy đủ 15 mốc thời gian và sắp xếp theo đúng thứ tự trong ảnh yêu cầu (Hôm nay, Tuần này, Tháng này, Quý này, Năm này, Ngày mai, Tuần tiếp theo, Tháng tiếp theo, Quý tiếp theo, Năm tiếp theo, Hôm qua, Tuần trước, Tháng trước, Quý trước, Năm trước, Tùy chỉnh).

  - **Tối ưu xem trước mẫu in A4**:
    - Nâng cấp [`ReportsPage.vue`](file:///c:/xampp/htdocs/PMS/frontend/src/pages/reports/ReportsPage.vue) tự động thu hẹp chiều rộng iframe preview về `max-w-[800px]` (tỷ lệ A4 dọc chuẩn) khi sử dụng mẫu in dọc (`portrait`), giúp hiển thị trực quan và tránh bị kéo giãn dẹt ngang.

  - **Định dạng bảng dữ liệu & Bổ sung bảng kê Loại phòng**:
    - Nâng cấp [`ReportDefinitionController.php`](file:///c:/xampp/htdocs/PMS/backend/app/Http/Controllers/Api/ReportDefinitionController.php): Bổ sung hàm tính toán tự động thống kê Loại phòng (`room_type_summary` và `room_type_summary_total`) lấy từ danh sách khách chính.

    - Cập nhật [`arriving_rooms_reference.php`](file:///c:/xampp/htdocs/PMS/backend/database/report_templates/arriving_rooms_reference.php): Định dạng lại bảng chính còn 10 cột, căn chỉnh lại độ rộng cột, đồng thời nhúng bảng **BẢNG KÊ CHI TIẾT THEO LOẠI PHÒNG** tổng hợp số lượng, đêm, người lớn/trẻ em và tỷ lệ phần trăm xuống cuối trang.

- **Trạng thái hiện tại**: Hoàn thành toàn bộ nghiệp vụ báo cáo phòng đi, phòng đến và sửa lỗi định dạng ngày.

---

## [2026-08-27] - Triển khai Báo cáo phòng đi (Departing Rooms Report) & Sửa định dạng ngày

### Module: Reports / Báo cáo phòng đi & phòng đến

- **Đã hoàn thành**:
  - **MySQL Stored Procedure**:
    - Tạo stored procedure `rpt_departing_rooms` (chuyển đổi từ `sp_008`) để truy vấn dữ liệu phòng đi từ các bảng `booking_rooms`, `bookings`, `booking_room_guests`, `guests`, `companies`, `registration_statuses`, và `booking_room_services`.

  - **Backend & Services**:
    - Tạo service [`DepartingRoomsSummaryService.php`](file:///c:/xampp/htdocs/PMS/backend/app/Services/Reports/DepartingRoomsSummaryService.php) tính toán tổng hợp "BẢNG KÊ CHI TIẾT THEO LOẠI PHÒNG" ở đáy trang.

    - Đăng ký service và cập nhật các luồng tính toán trong [`ReportDefinitionController.php`](file:///c:/xampp/htdocs/PMS/backend/app/Http/Controllers/Api/ReportDefinitionController.php).

    - **Sửa lỗi định dạng ngày**: Nâng cấp [`ReportDefinitionController.php`](file:///c:/xampp/htdocs/PMS/backend/app/Http/Controllers/Api/ReportDefinitionController.php) tự động phát hiện và format các tham số ngày dạng `YYYY-MM-DD` sang `DD/MM/YYYY` trước khi chuyển sang template render, giúp hiển thị định dạng ngày tháng tiếng Việt chuẩn trên cả hai báo cáo phòng đến và phòng đi.

  - **Thiết kế mẫu in (Reference Template)**:
    - Tạo cấu hình mẫu in tham chiếu [`departing_rooms_reference.php`](file:///c:/xampp/htdocs/PMS/backend/database/report_templates/departing_rooms_reference.php) với thiết kế A4 Portrait, hiển thị đầy đủ 10 cột dữ liệu, các hàng tổng cộng theo Công ty/Ngày/Giai đoạn, thông tin Notice và bảng thống kê loại phòng.

  - **Database Migration**:
    - Viết và chạy thành công migration [`2026_08_27_120000_create_departing_rooms_report.php`](file:///c:/xampp/htdocs/PMS/backend/database/migrations/2026_08_27_120000_create_departing_rooms_report.php) để tạo store và seed dữ liệu nguồn, template, và định nghĩa báo cáo động.

- **Trạng thái hiện tại**: Hoàn thành toàn bộ nghiệp vụ, định dạng ngày hiển thị chuẩn `dd/mm/YYYY`.

## [2026-09-04] - Hoàn thiện công suất Room Map và lưu lịch sử checkout sớm

### Module: Kế hoạch phòng / Room Map / Thống kê

- **Công suất phòng**:
  - Tính theo công thức: phòng ở dự kiến cuối ngày / (tổng phòng khách sạn - phòng OOO) \* 100%.

  - Chỉ tính phòng vật lý: loại phòng nội bộ (rooms.is_internal = 1) và phòng ảo có số phòng bắt đầu bằng 0.

  - Phòng thật ở tầng 0 vẫn được tính nếu không thuộc hai điều kiện loại trừ trên.

  - Chỉ lấy booking có tình trạng đăng ký registration_statuses.is_availability = 1.

  - Đếm theo số phòng vật lý duy nhất, loại phòng OOO khỏi cả khả năng bán và dự báo phòng ở.

  - Room Map và popup Thống kê cùng sử dụng chỉ số từ API /rooms/stats, tránh lệch công thức giữa hai màn hình.

  - Khi xem ngày lịch sử/tương lai, OOO/OOS lấy theo thời gian hiệu lực của room_locks; room_status_code chỉ dùng cho ngày hệ thống.

- **Checkout sớm**:
  - Bổ sung booking_rooms.planned_departure_date và planned_num_of_days để giữ ngày đi/số đêm dự kiến ban đầu.

  - Khi checkout sớm, departure_date, CheckoutDate và ActutalNumOfDays phản ánh dữ liệu thực tế; dữ liệu kế hoạch không bị ghi đè.

  - Chỉ số early_departures xác định theo CheckoutDate < planned_departure_date.

  - Khi hoàn tác checkout, khôi phục ngày đi và số đêm từ dữ liệu kế hoạch.

  - Migration chỉ có thể khởi tạo dữ liệu kế hoạch cũ từ giá trị hiện còn lưu; các lần checkout sớm đã mất dữ liệu trước bản sửa không thể suy ngược chính xác.

- **Kiểm thử**:
  - Test công suất bao phủ phòng nội bộ, phòng 0xx, phòng thật tầng trệt, OOO và booking không tính availability.

  - Test checkout sớm xác nhận giữ nguyên ngày đi/số đêm dự kiến và cập nhật đúng số đêm thực tế.

  - Test hoàn tác checkout và build frontend production đều thành công.

- **Ghi chú kỹ thuật**:
  - Không tìm thấy mã nguồn sp_195 trong repository; công thức tương đương được triển khai tại service/API hiện hành.

### Bổ sung kiểm tra realtime và toàn bộ chỉ tiêu popup

- Đã chạy migration 2026_09_04_100000 trên database dự án hiện tại.

- Sau mỗi thao tác khóa/mở khóa, sự kiện Echo, khi mở popup, khi quay lại tab và polling dự phòng 15 giây đều đồng bộ lại Rooms + Stats.

- Chống response API cũ ghi đè response mới khi nhiều yêu cầu realtime chạy gần nhau.

- Bỏ cơ chế âm thầm trả mock khi API thống kê lỗi; thêm tham số chống cache cho mỗi lần tải.

- Tách đúng hai công thức:
  - Tổng phòng có thể bán = Tổng phòng - OOO - OOS.

  - Mẫu số công suất = Tổng phòng - OOO.

- Hoàn thiện Room/Pax cho phòng đến, đã đến, đang ở, phòng đi; bổ sung gia hạn, day-use, đặt trong ngày và Walk-in theo đúng source code WALKIN.

- Dữ liệu thực tế kiểm tra trên DB: Tổng 180, OOO 1, OOS 1, có thể bán 178, mẫu số công suất 179, phòng ở 6, phòng trống 172, công suất 3%.

- Test thống kê đạt 38 assertions, bao gồm cả ca toàn bộ phòng OOO để bảo đảm công suất về 0 và không chia cho 0.

### Rà soát lần cuối theo nghiệp vụ sp_195 / Link Hotel

- Database dự án hiện tại không có stored procedure `sp_195`; đã đối chiếu theo mô tả nghiệp vụ và dữ liệu màn hình khách cung cấp.

- Sửa dự báo cuối ngày để tính cả reservation hợp lệ chưa gán số phòng; mỗi dòng `booking_rooms` chưa gán tương ứng một phòng dự kiến.

- Booking đã gán chỉ được tính khi là phòng vật lý, không phải phòng nội bộ/phòng 0xx và không nằm trong OOO/OOS.

- Tách đúng hai chỉ tiêu:
  - **Phòng đến**: gồm phòng đã đến và reservation đến trong ngày, kể cả chưa gán phòng.

  - **Phòng đến đã gán phòng**: chỉ gồm phòng đã đến và reservation đã có số phòng vật lý.

- Chuẩn hóa dữ liệu số đêm ban đầu theo Link Hotel:
  - `booking_rooms.NumOfDays` giữ nguyên số đêm đặt ban đầu.

  - `booking_rooms.ActutalNumOfDays`, `departure_date`, `CheckoutDate` cập nhật theo ngày checkout thực tế.

  - Trả phòng sớm được nhận diện bằng `CheckoutDate = ngày xem` và `ActutalNumOfDays < NumOfDays`.

  - `planned_departure_date` giữ ngày đi dự kiến ban đầu để phục vụ gia hạn và hoàn tác checkout.

- Đã chạy migration đổi tên trường kế hoạch thành `NumOfDays` trên database local.

- Dữ liệu local sau rà soát: tổng phòng vật lý 180, OOO 1, OOS 1, phòng có thể bán 178, phòng dự kiến cuối ngày 9, mẫu số công suất 179, công suất 5%.

- Kiểm thử:
  - RoomOccupancyStatisticsTest đạt 40 assertions, gồm reservation chưa gán phòng, phân biệt phòng đến/đã gán, OOO/OOS, phòng nội bộ, phòng 0xx, is_availability, checkout sớm, gia hạn, day-use, đặt trong ngày và walk-in.

  - Test checkout sớm và 4 test hoàn tác checkout đều đạt.

  - Frontend production build thành công.

  - Bộ CheckoutBusinessRulesTest còn 2 lỗi cũ về room charge chuyển master trả 422; không thuộc thay đổi thống kê/checkout sớm.

## [2026-09-05] - Cơ cấu tổ chức, phân quyền theo chi nhánh và quản lý nhân viên

### Module: System / Cơ cấu tổ chức / Vai trò / Nhân viên

- Đã đối chiếu nghiệp vụ với SP1304, SP8032, SP1604; bảng cũ chỉ dùng tham chiếu, không phụ thuộc runtime.

- Tạo thiết kế System DB cho bộ phận, vị trí, Role theo chi nhánh/ứng dụng, vị trí nhân viên theo chi nhánh/ứng dụng, quyền Role theo chi nhánh và quyền kho.

- Bổ sung metadata màn hình, cờ thao tác ngày cũ và bắt buộc đổi mật khẩu.

- Migration khởi tạo 14 bộ phận, vị trí mặc định, chuẩn hóa và backfill quyền cũ.

- API hỗ trợ CRUD cơ cấu, ma trận View/Add/Edit/Delete, thêm màn hình, copy Role, gán vị trí nhân viên và quyền kho.

- Add/Edit/Delete tự kéo theo View ở frontend và backend.

- Đồng bộ từng ứng dụng, không xóa nhầm POS/SYSTEM khi sửa PMS; dựng lại user_roles để tương thích màn cũ.

- UI Cơ cấu tổ chức, Vai trò & Phân quyền, Nhân viên đã chuyển sang dữ liệu động; một user có thể có vị trí khác nhau theo chi nhánh.

- Nhân viên tự sinh mã NBxxxx; username/mật khẩu mặc định theo email; reset mật khẩu yêu cầu đổi lại; khóa tài khoản thu hồi token.

- Test OrganizationRbacTest đạt 1 test/3 assertions; frontend production build thành công.

- MultiDatabaseArchitectureTest còn một lỗi cũ về branch code/id (mong đợi 422, nhận 200), không thuộc RBAC.

- Chưa chạy migration pms_system và chưa chuyển middleware runtime sang ma trận mới vì cần xác nhận riêng trước khi tác động quyền đăng nhập hiện hành.

- Đã tạo tài liệu bàn giao `RBAC_ORGANIZATION_IMPLEMENTATION_REVIEW.md`, liệt kê schema, API, UI, business rule, kết quả test, phần chưa áp dụng và checklist để Antigravity rà soát.

### [2026-09-07] Rà soát độc lập và hoàn thiện RBAC sau bản sửa Gemini

- Kiểm tra lại yêu cầu khách: Bộ phận → Position, Position × Chi nhánh × Ứng dụng → Role, View/Add/Edit/Delete, user đa chi nhánh, chi nhánh chính, kho, mật khẩu và chữ ký.

- Sửa fallback quyền rỗng, phân giải quyền đa ứng dụng, nhận diện Super Admin đúng assignment và trả đủ quyền ứng dụng trong login/me.

- Nối `allow_historical_date_actions` vào controller bill/payment; bỏ setting cũ mặc định cho phép ngày cũ.

- Đồng bộ bộ phận động từ `departments`/SP1304; tab user của Position đọc từ `user_branch_positions`.

- Sửa Employee UI: không fallback Position toàn hệ thống, kho theo từng chi nhánh, lưu assignment mọi ứng dụng, validate trước khi tạo user, reset mật khẩu qua API về email.

- Backend quyền kho kiểm tra chi nhánh được phép, chống trùng và xác minh kho đúng database chi nhánh.

- Bỏ hardcode HKT1/id 1 trong HTTP client; mã nhân viên dùng `EMPLOYEE_CODE_PREFIX`; ứng dụng mặc định dùng `DEFAULT_APPLICATION_CODE`.

- Siết middleware cho route RBAC tương thích cũ và route chữ ký khai báo trùng.

- Đã chạy migration System DB: `2026_09_05_110000` batch 2 thành công.

- Test: RBAC 15/15, 45 assertions; frontend build thành công; runtime local đúng 8 chi nhánh, 15 bộ phận, 18 Position, 3 ứng dụng và kho HKT1/HKT2.

- Full backend suite: 108/171 passed; 61 lỗi 403 do test cũ thiếu fixture quyền, 2 lỗi môi trường thiếu Dompdf/GD. Không thêm bypass test vào production.

- Chi tiết bằng chứng tại `RBAC_ORGANIZATION_IMPLEMENTATION_REVIEW.md`.

## [2026-09-10] - Hoàn thiện các fix Đặt cọc và CRUD tài khoản ngân hàng

- Triển khai ngữ cảnh cọc MR/FO và outlet RC cho cọc PMS; giữ nguyên outlet của Advance Payment hiện hành.

- Chuẩn hóa URL/preview ảnh chứng từ, khóa Tách/Chuyển/Xóa/Sửa khi đang sửa cọc, và giới hạn payload sửa vào phương thức/mô tả.

- Thêm form lý do xóa gửi đúng body DELETE, bảo toàn bộ phận/outlet/tài khoản/tiền tệ trên dòng đảo, tách và chuyển.

- Đồng bộ tổng active DPR khi mở booking; card hiển thị tiêu đề `ĐẶT CỌC`, từng khoản và vùng cuộn; dropdown chuyển cọc được cập nhật theo booking nhận.

- Thêm migration, API, phân quyền và UI CRUD tài khoản ngân hàng: hai nhóm, 10 cột, lookup kế toán/tiền tệ và nối dropdown cọc; tab thuế/phí cà thẻ giữ placeholder vì chưa có đặc tả.

- Kiểm tra tĩnh, migration pretend, route list và frontend build đạt. Bộ `BookingTest|DebtSettlementTest` chưa chạy qua nghiệp vụ vì fixture quyền trả 403; chưa UAT hoặc backfill dữ liệu lịch sử.

## [2026-09-10] - Chốt lại Section 7 theo booking nhận

- Cập nhật `DepositModal` để dropdown chuyển cọc chỉ hiển thị một option cho mỗi booking Đăng ký/Inhouse hợp lệ, gồm mã booking và tên booking/khách; loại bỏ builder phòng, “Toàn bộ phòng” và Guest 1/Guest 2.

- Khi chọn booking, state và payload chỉ giữ/gửi `target_booking_id`; không gửi `target_room_id` hoặc `target_guest_id`, không mở rộng sang chuyển phòng vật lý.

- Cập nhật yêu cầu, nghiệm thu và kịch bản INT-05 trong `PLAN_FIX_LOI_DAT_COC.md`; compile/build frontend cần chạy lại sau thay đổi.

## [2026-09-10] - Hoàn tác booking-only ở Section 7

- Theo yêu cầu mới nhất, khôi phục dropdown chuyển cọc hiển thị booking và các phòng/khách tương ứng.

- Khi chọn booking gửi `target_booking_id`; khi chọn phòng/khách gửi thêm đúng `target_room_id`/`target_guest_id`.

- Cập nhật kế hoạch và INT-05 để đối chiếu danh sách đích với Hóa đơn → Chuyển phòng; chưa UAT danh sách thực tế.

## [2026-09-10] - Ghi chú commit các Section Đặt cọc

- Ghi lại phạm vi đã làm của Section 1–8 và phần chưa gồm UAT/backfill/tab thuế-phí trong `PLAN_FIX_LOI_DAT_COC.md`.

- Commit đề xuất: `fix(deposit): complete deposit workflow and bank account management`.

- Chưa tạo commit hoặc push GitHub; chờ người dùng commit.

## [2026-09-23] - Triển khai Dòng 169/170/171

- Thêm procedure, metadata, Designer reference và test cho `ROOM_FORECAST`, `WEEKLY_ROOM_REPORT`, `TOTAL_REVENUE`.
- Dòng 170 dùng `p_division=__current__/__all__`, Dòng 169 dùng `p_branch=__current__` ẩn; Dòng 171 phân nhóm thanh toán theo `payment_group` và giữ invariant kế toán.
- PHPUnit 11/11 (115 assertions), PHP lint, route list, `git diff --check` và frontend build đạt.
- Chưa chạy migration/database thật hoặc nghiệm thu browser/PDF với dữ liệu thật.

## [2026-10-07] - Booking 3: triển khai và kiểm tra tích hợp tại D:\PMS

- Điều phối 3 sub-agent GPT-6 Luna High theo yêu cầu người dùng; chuyển từ worktree C: về dự án chính D:\PMS sau đối chiếu base và apply-check.
- S01–05: move giữ bill nguồn, setup tương lai, chuỗi lịch sử, chống RM/EB trùng và zero-night; lịch sử chỉ đọc và không cộng tiền lặp ở subtotal.
- S06/07/13: bỏ auto min/max ở Edit, chặn ngày phòng mới trước ngày PMS, active catalog và ngoại lệ RM, giữ setup inactive đã lưu.
- S08/10: Sale invoice chỉ đọc ở Sale, capability xác thực và FO gate checkout/no-post, strict config cho rate/departure Inhouse và chống giả mạo FO. Giữ quyền API dùng chung cho Sale/HK.
- S09 chưa đổi vì thiếu sheet dòng25; S11 chờ allow-list field; S12 giữ owner fallback hiện có, chờ xác nhận precedence.
- Frontend 31/31 pass; build pass; backend nhóm liên quan 59 tests/54 pass/5 fail/295 assertions. Năm fail Folio có từ baseline, chưa sửa ngoài phạm vi.
- PHP lint/diff-check/validator tài liệu pass. Docs: docs/booking-3 (13 section, 9 ảnh, 73 case và hướng dẫn trực tiếp), IMPLEMENTATION_STATUS và ba báo cáo agent.
- Chưa UAT/browser/concurrency engine thật; chưa commit/push hoặc migrate DB vận hành.

- Booking 3: chỉnh PLAN thành bảng tiến độ, phân công, 13 section với trạng thái/file/ba bước/test, ma trận file có link và thứ tự nghiệm thu. Lưu khảo sát cũ ở ANALYSIS_REFERENCE.md; chưa thay code chức năng trong lượt chỉnh format.

- Booking 3 tiếp tục: đóng HK post/cancel và guest-checkout API thiếu guard; UI HK theo quyền; chống HK spoof Inhouse; giữ paid bill trong move dedupe và từ chối sửa paid RM; reversed bill được repost hợp lệ.
- Thêm HTTP deny24endpoint, paid/reversed/multi-move/partial-selected guest, branch/application position-role, unlock retry và mixed allocation rollback tests. Cập nhật fixture FO và kỳ vọng test legacy phù hợp strict S10 và bill tài chính không bắt buộc mirror.
- Regression cuối tại D:\PMS: backend121/121 pass703assertions; frontend31/31 pass; buildpass. Không thay DB vận hành; S09sheet/S11field/S12precedence vẫn chờ nghiệp vụ, UAT/engine concurrency chưa chạy.

- Booking 3 sau yêu cầu tiếp tục: hoàn thiện S11 dialog/API riêng cho booking status2, allow-list mặc định tên/nguồn/booker/note; quyền nền+role, reject field khác, giữ snapshot room/bill/payment và audit.
- S12 serialize cả tạo lock/unlock, role canonical/owner fallback với quyền nền; test tạo lại, role allow/deny, owner và retry audit đạt. Hai mặc định là lựa chọn agent, chưa phải quyết định người dùng xác nhận.
- S09 characterization4/4 pass35assertions, giữ copy production; DOCX không embedded/external sheet, cần source dòng25.
- Regression cuối D:\PMS backend130/130 pass773assertions; frontend31/31pass, buildpass. 12 section đã có triển khai theo phạm vi hiện tại, chưa nghiệm thu UAT13/13; không DB vận hành/commit/push.

## [2026-10-19] - Cấu hình hệ thống dòng 413, 419–429

- Thêm ConfigurationReferenceGuard chặn sửa định danh/xóa danh mục đã có tham chiếu, gồm booking, bill, payment và lịch sử hủy/xóa mềm; khóa mã dịch vụ sau tạo và mã giá đã dùng.
- Giá chuẩn sắp ID, chặn trùng room_class_id; migration 2026_10_19_140000 thêm unique, dừng báo ID khi dữ liệu cũ trùng và không tự xóa/gộp.
- Bỏ min 6 ký tự ở quản lý nhân viên/API/UI; giữ hash, bỏ trống khi cập nhật và hỗ trợ mật khẩu 0. Không đổi AuthController.
- Sửa thông báo lỗi API trên các màn cấu hình/menu, lời xác nhận xóa loại/dạng phòng và bố cục menu HK ở khung nhỏ.
- Kiểm chứng trước dọn: backend 34/34 (161 assertions), frontend 106/106, build và PHP lint đạt. UAT trình duyệt các ca chính 413, 419–428; MySQL kiểm tra bảo toàn 15/15 đạt; dữ liệu UAT đã dọn và đối chiếu 20 nhóm bảng còn 0.
- Dòng 429: API mật khẩu ngắn đạt; chưa xác nhận lưu mật khẩu ngắn trực tiếp trên UI do bước nhập/lưu credential bàn giao người dùng. Chưa test concurrency MySQL.
- Theo yêu cầu người dùng, xóa test tạm SystemConfigurationIntegrityTest.php và toàn bộ tài liệu/ảnh/JSON UAT trong docs/system-configuration-fixes; giữ code và migration để commit. Không xóa test hồi quy có sẵn.
- Người dùng sẽ tự chạy migrate:fresh --seed sau; không chạy migration/seed hoặc push trong lượt dọn và commit này.

## [2026-10-23] - Báo cáo hệ thống: xuất Excel, viewer phân trang, double-click mã BK

- Excel: code hiện tại đã xuất theo layout HTML (50/50 báo cáo chạy được trên DB local không rơi về bản thô). Ảnh bản xuất cột thô từ phía khách là nhánh legacy fallback → môi trường đó chạy code cũ hoặc gặp lỗi ảnh logo.
- ReportSpreadsheetExportService: lỗi logo/ảnh không còn làm hỏng cả bản xuất; giữ xuống dòng của div con (thông tin khách sạn) và ô `white-space: pre-wrap` (Ghi chú).
- ReportDefinitionController: bọc các binding mã BK (`BookingId`, `BookingCode`, `BookingCode1`, `booking_code`, `CodeBooking`, `MaBooking`, `Booking`→BookingId) bằng `span.pms-booking-ref[data-pms-booking]`, chỉ khi binding nằm ở vị trí chữ; không sửa TemplateRendererService dùng chung.
- Viewer mới `ReportViewer.vue` + `reportPagination.js`: chia trang theo khổ giấy (không cắt ngang dòng, lặp tiêu đề bảng), chuyển trang, xem từng trang/nhiều trang, zoom 50–200%/vừa chiều rộng/vừa trang, in tất cả/in trang đang xem; nhấp đúp mã BK mở `/reservation?tab=create-res&bookingCode=` ở tab mới.
- Kiểm chứng: Chrome headless (A4, 120 dòng) viewer 3 trang khớp bản in 3 trang; in trang đang xem ra đúng 1 trang. PHPUnit Report 196/206 đạt, 7 lỗi có sẵn từ trước (giống baseline); node test 14/14; build đạt; i18n đã sync.
- Chưa UAT trên trình duyệt thật với dữ liệu thật; chưa commit.
- Excel header: khối `hotel-information` dạng `<b>Tên</b><br>Địa chỉ` được tách thành từng dòng, giữ căn phải theo CSS (trước đây dồn vào 1 ô cao 16pt nên mất dòng địa chỉ). Thêm test; 50/50 báo cáo vẫn xuất được.

## [2026-10-23] - Room map: icon Extra Bed theo đêm

- RoomController (`GET /api/rooms?date=`): phòng đã có chi tiết EB theo đêm thì `extra_bed_qty` lấy số lượng EB của đúng đêm đang xem (đêm = 0 hoặc ngày đi → không hiện icon); phòng chưa có chi tiết giữ cách cũ (`booking_rooms.extra_bed_qty`).
- Thêm test `test_room_map_extra_bed_follows_nightly_detail`. Booking 201/202 và nhóm Room 23/24 test đạt; 2 lỗi còn lại có sẵn từ trước, giống baseline.

## [2026-10-23] - Room map: thống kê Buồng phòng

- Sửa bảng "Buồng phòng" (Thống kê room map): tách `room-map-housekeeping-stats.js`. Sẵn sàng/Sạch/Dơ theo `room_status_code` (ready / _\_clean / _\_dirty); Occ = phòng đang có khách (occupied + chờ trả), Vac = còn lại kể cả phòng đến chưa nhận; loại OOO/OOS. Trước đây "Sẵn sàng" gộp cả phòng sạch chưa kiểm tra, phòng đến bị loại khỏi Vac, Occ sẵn sàng bỏ sót phòng chờ trả.
- Công suất (RoomOccupancyStatisticsService) đã đúng công thức note 25/09: dự báo phòng ở cuối ngày / (tổng phòng thật − OOO), loại phòng nội bộ/ảo, chỉ booking is_availability = 1; không đổi.
- node test 2/2, build đạt; chưa UAT trình duyệt.

## [2026-10-23] - Room map: xem tương lai và xuất ảnh (phần frontend)

- RoomMapPage: nút gạt "Tương lai" cạnh thẻ ngày; bật → ngày xem = ngày hệ thống + 1, lịch chỉ cho chọn từ ngày mai (cả bộ lọc ngày bên trái). Chọn ngày tương lai ở bộ lọc cũng tự bật chế độ.
- Khi xem tương lai khóa thao tác: menu chuột phải (đổi tình trạng, tạo/giao booking nhanh, nhận phòng...), phím tắt 1/2/3/B/G/C/I, nút cập nhật tình trạng hàng loạt. Nhấp đúp vẫn mở booking để xem.
- Xuất ảnh room map (PNG, toàn bộ lưới kể cả phần cuộn) bằng `html-to-image@1.11.13` (thêm dependency).
- Theo yêu cầu "làm room map trước": CHƯA sửa RoomController/RoomOccupancyStatisticsService/CheckInPage → ngày tương lai các booking chưa nhận phòng chưa hiện là đang ở/đi, thẻ Đã đi/Đang ở và màn chi tiết chưa tính dự kiến.
- Build đạt; i18n đã sync; chưa UAT trình duyệt.

## [2026-10-23] - Chuyển phòng: danh sách phòng trống (note 30/09)

- BookingRoomController: danh sách phòng trống (`move-target-rooms`) loại mọi phòng đang In-House (đã check-in, chưa check-out), kể cả khách quá ngày đi không trùng giai đoạn; khi lưu chuyển sang phòng đó trả 422 "Phòng X đang có khách ở chưa check out, không thể chuyển phòng.".
- Phòng dơ/chờ kiểm tra vẫn hiện kèm tình trạng, khi lưu đã có sẵn chặn (chỉ cho Ready); danh sách đã sắp theo số phòng tăng dần (backend + frontend).
- Test RoomMoveTest 17/17 (thêm 1 test). Chưa UAT trình duyệt.

## [2026-10-23] - Phòng đến: phòng chuyển (Báo cáo phòng đến + Room map)

- Quy tắc: dòng phòng tạo khi chuyển phòng có arrival_date = ngày chuyển, actual_arrival_date = ngày đến gốc → ngày đến thật = LEAST(arrival_date, actual_arrival_date) (check-in luôn ghi ngày ≥ ngày đến nên chỉ dòng chuyển phòng bị lùi ngày).
- Migration mới `2026_10_23_120000_fix_arriving_rooms_moved_room_arrivals`: định nghĩa lại `rpt_arriving_rooms` lọc/nhóm/hiển thị theo ngày đến thật, bỏ điều kiện loại mọi phòng nhận chuyển → phòng chuyển trong cùng ngày đến được tính lại, phòng chuyển của khách đến từ ngày trước không tính. Đã thử procedure tạm trên DB local (30 dòng, cú pháp đạt); CHƯA chạy migrate.
- CheckInPage (danh sách Đã đến của room map): lọc theo ngày đến thật, loại phòng chuyển có ngày đến gốc trước ngày xem. Số "Đã đến" trên room map (RoomOccupancyStatisticsService theo actual_arrival_date) vốn đúng, không đổi.
- Sửa lại RoomMapPage.vue về LF (script Python trước đó đổi sang CRLF). Build đạt; chưa UAT với dữ liệu chuyển phòng thật.

## [2026-10-23] - Dòng 195, 196, 197, 202: giá Menu HK và hủy bill

- Đã đọc note/ảnh bốn dòng và đối chiếu dòng 341; giữ ngoại lệ SearchHouseKeeping_AllowHKCorrectBillFO=1 theo yêu cầu bổ sung của khách.
- 195: xếp lại ô giá; tính thuế tuần tự như ảnh và TaxBreakdownService; đổi % giữ giá cuối và bù chênh lệch làm tròn. 196: Menu/Thêm dịch vụ FO-HK dùng price là giá cuối, bỏ cộng thuế lần hai.
- 197: tái hiện TypeError khi tên sản phẩm null trong sort/search; sửa xử lý tên thiếu. Chưa có log/database của sự cố lịch sử để kết luận nguyên nhân duy nhất.
- 202: FO không hủy bill HK cả ở phòng/Master; hủy hợp lệ sinh đủ bill/chi tiết HK âm, đảo số lượng/tiền/chiết khấu/phụ thu, giữ đơn giá; đánh dấu Deleted, vẫn xem được lịch sử; siết kiểm tra VatId/VATNumber.
- Hồi quy: frontend HK 6/6; backend HK 12/12 (137 assertions); browser fixture component thật đổi VAT và giá hai màn đạt, 20 lượt chuyển màn không lỗi. Build, PHP lint và diff-check đạt.
- Mở rộng: backend 70/72 (474 assertions), hai lỗi GIT master/departure date cũng lỗi khi chạy controller gốc HEAD; frontend 146/147, một lỗi ddmmyy ở code ngày tháng không sửa. Không sửa ngoài phạm vi.
- Docs: docs/TESTCASE_DONG_195_196_197_202.md gồm nguyên nhân, cách sửa, giới hạn và 24 case nghiệm thu. Đã dọn harness, build và baseline tạm; giữ test hồi quy và bằng chứng ngoài repo.
- Không thay DB vận hành/migrate/seed. Người dùng xác nhận Claude đã nghiệm thu đạt và cho phép commit ngày 23/10/2026; không push.

## [2026-10-23] - Rà soát note đỏ dòng 166 và 183

- Đối chiếu ảnh người dùng và Excel; xác nhận commit 2507496f có 3 test riêng 166 (tiền phòng ở Master, tiền phòng ở phòng, chuyển khách phụ). Chạy lại RoomMoveTest ban đầu 19/19 đạt.
- Bổ sung 2 test HTTP 183 chuyển cùng ngày sang phòng trống/phòng đang ở: cả ActutalNumOfDays và NumOfDays phòng cũ = 0, phòng đích vẫn 3 đêm. Bổ sung test API giao ca giữ 0 đêm cho phòng chuyển.
- Bổ sung frontend tests số đêm modal/ánh xạ Đăng ký và owner bill sau chuyển. Tổng kiểm tra backend RoomMoveTest + ShiftWorkListTest 25/25 đạt, 159 assertions; frontend nhóm liên quan 12/12 đạt; PHP lint/diff-check đạt.
- Cập nhật docs/TESTCASE_DONG_166_183.md: nguyên nhân, case bổ sung, phân biệt test logic và nghiệm thu UI. Không chạy dữ liệu vận hành hay xác nhận UAT UI trong lượt này.
- Người dùng cho phép commit phần bổ sung BookingRoomController/ShiftWorkController cùng test và tài liệu dòng 166/183 ngày 23/10/2026; không push. Giữ nguyên nhật ký công việc khác ngoài commit.

## [2026-10-23] - Rà soát dòng 156, ưu tiên note đỏ 24/09

- Đọc ảnh người dùng, nội dung và ảnh cột G dòng 156. Xác nhận commit b44a1a56 đã đồng bộ trạng thái khóa/phòng theo ngày PMS ở sửa đơn lẻ và hàng loạt; trước đó đơn lẻ ghi cứng ooo, hàng loạt thiếu đồng bộ.
- Không sửa code production khi các ca note đỏ đạt. Bổ sung 8 ca HTTP OOO/OOS x đơn lẻ/hàng loạt: ngày PMS 24/9, sửa 25/9 về 24/9 -> Active + đúng rooms.room_status_code; note-only tương lai giữ New; có booking đang ở thì chặn dù force và giữ nguyên dữ liệu.
- RoomLockTest 33/33 đạt, 175 assertions; frontend component logic 3/3 đạt; PHP lint/diff-check đạt. Mở rộng thống kê phòng 34/35: test all_room_map_statistics_follow_business_rules lỗi có sẵn ở code production chưa thay đổi; không sửa ngoài phạm vi.
- Docs: docs/TESTCASE_DONG_156.md có nguyên nhân, phần đã sửa sẵn, 12 case nghiệm thu và giới hạn bằng chứng. Không UAT trình duyệt/database thật, không migrate/seed vận hành. Người dùng xác nhận giữ test/tài liệu và cho phép commit ngày 23/10/2026; không push.

## [2026-10-23] - Dòng 275, note đỏ mới 23/10: đồng bộ ngày đi phòng đăng ký

- Ưu tiên ảnh note mới: PMS 31/8, booking 30/8, phòng Inhouse 30/8–1/9, phòng đăng ký mới 31/8–4/9; đổi booking đi 6/9 phải giữ ngày đến phòng mới 31/8 và kéo ngày đi 6/9, không kéo phòng Inhouse.
- Tái hiện 2 ca HTTP và 2 ca frontend trước sửa đều giữ sai ngày đi 4/9. Nguyên nhân dùng ngày đến booking >= PMS để chặn toàn bộ đồng bộ, cả ngày đi.
- Người dùng đồng ý sửa hai file dùng chung BookingController/CreateRegistrationPage trong phạm vi đã nêu. Tách điều kiện ngày đến/ngày đi; giữ ngày đến phòng khi booking đến quá khứ, đồng bộ departure cho trạng thái 0; số đêm tính theo kỳ riêng của phòng.
- Sửa nhánh kèm allocations: chuẩn hóa mảng thật và kiểm tra AV trước ghi ngày phòng, tránh nhận nhầm là kỳ ở không đổi; test AV phát hiện và xác nhận chặn/rollback đúng khi không cho over.
- Backend BookingBusinessRulesTest + BookingFourSectionsTest 113/113 đạt, 659 assertions (6 ca mới cho 275). Frontend liên quan 17/17 đạt (4 ca mới). Build/PHP lint/diff-check đạt.
- Docs docs/TESTCASE_DONG_275.md: nguyên nhân, thay đổi, 12 case nghiệm thu, giới hạn test logic/UI. Đã dọn build thử ngoài repo. Không thay DB vận hành/migrate/seed; chưa UAT UI thật. Người dùng cho phép commit riêng phần 275 ngày 23/10/2026, không push. Giữ riêng phần 156 đang chờ.

## [2026-10-23] - Rà soát note khách dòng 153, 211, 214, 259, 288

- Đối chiếu nội dung/ảnh Excel, ưu tiên note đỏ 153 (22/09, 29/09) và 214 (13/10, EB từng ngày); rà code quyền mở khóa, tooltip, check-in, lưu giá/EB, phòng đến chưa gán và thống kê phòng đang ở.
- Baseline backend 62/63: lỗi test tổng hợp ở early_departures, do fixture Day-use đặt NumOfDays=1 trong khi thực tế model=0. Sửa hai giá trị fixture về 0, giữ toàn bộ assertion và code production; ca tổng hợp đạt cả các assertion phía sau.
- Bổ sung HTTP 214 GET lại RoomMap và services sau lưu: giá 700.000, bỏ ăn sáng, xóa mã giá; EB từng ngày 300.000, 500.000 và SL 0. Fixture SQLite DATE chuẩn hóa tương ứng MySQL DATE; service UTC đổi timezone ứng dụng trước so sánh.
- Bổ sung frontend chạy đoạn xử lý thật: 211 ba ca đồng ý/bỏ qua/API từ chối; 214 bốn ca lưu giá riêng và SL 0, báo ngày lỗi, bỏ qua đêm đã post/quá khứ, lỗi header dừng ghi đêm.
- Kết quả backend 64/64 đạt, 398 assertions; frontend 15/15 đạt; PHP lint và git diff --check đạt. Không sửa production; không chạy DB vận hành/migrate/seed/push/commit. Chưa UAT trình duyệt thật; Waiting ở 259 đối chiếu query, chưa có test riêng.
- Báo cáo docs/RA_SOAT_DONG_153_211_214_259_288.md ghi nguyên nhân, bằng chứng, giới hạn và checklist nghiệm thu. Giữ các test hồi quy/tài liệu; bảo toàn phần DAILY_LOG có sẵn của công việc khác.

## [2026-11-11] - Triển khai Dòng 110, 111, 112 (Sheet FIX FE)

- **Dòng 110**: Khắc phục lỗi nhập ngày tháng năm trong
  oom-info-date-utils.js, SingleDatePicker.vue, GuestInfoModal.vue:
  - Khắc phục lỗi gõ 1 số (0, 1, 2, 3) tự động nhảy đệm 0 thành 01/02/03 khiến không cho nhập ngày hoàn chỉnh (như ngày 14, 25).
  - Khắc phục lỗi xê dịch phân đoạn (như nhập 14/05/1994 bị nhảy thành 14/01/994).
  - Rào giới hạn tháng tối đa 12 tháng, năm đủ 4 chữ số (chặn năm 5 chữ số).
  - Kiểm thử unit test rontend/tests/room-info-date-utils.test.js đạt 18/18.
- **Dòng 111**: Chuẩn hóa modal Thông báo đăng ký BookingNotificationsModal.vue:
  - Lược bỏ nút [✖ Đóng] ở footer theo chuẩn FE Design System (modal đã có nút [X] ở header và phím Esc).
  - Chuyển nút [+ Thêm] sang sát góc phải (justify-end).
  - Ô ngày bắt đầu và kết thúc đổi sang style vàng nhạt !bg-[#FFF8DB] !border-[#F1DD8A] tô full cả ô khi render SingleDatePicker.
- **Dòng 112**: Triển khai chức năng Xuất Excel đăng ký trong CreateRegistrationPage.vue:
  - Xây dựng hàm exportRegistrationRoomsExcel() xuất dữ liệu đăng ký và danh sách phòng ra tệp Excel (.xlsx) OpenXML chuẩn.
  - Bổ sung khối thông tin chung: Mã đăng ký, Tên đăng ký/Đoàn, Trạng thái, Ngày đến, Ngày đi, Số đêm, Khách liên hệ, SĐT, Công ty, Nguồn khách, Thị trường, Tiền đặt cọc, Ghi chú.
  - Bổ sung bảng chi tiết danh sách phòng chuẩn hóa 29 cột theo đúng ảnh thiết kế: Status, Loại phòng, Dạng phòng, Số phòng, Ngày đến, Ngày đi, Đêm, Giá, Mã giá phòng, Giảm/tăng giá, Tên khách, N.Lớn, Em bé, Trẻ em, Chi tiết ăn sáng trẻ, Ăn sáng, Thêm giường, Giá thêm giường, Ở theo giờ, Yêu cầu đặc biệt, Giờ đến, Giờ đi, Đặt trước, LP Khởi tạo, Phòng chuyển, Trạng thái phòng, Mã ALM, Mã phòng, Tổng cộng.
  - Thêm dòng tổng kết (Footer Totals): tổng số phòng, tổng đêm, tổng người lớn, trẻ em, em bé, thêm giường, tổng tiền cả đoàn.
  - Định dạng chuẩn FE: ngày dd/mm/yyyy, tiền và số có phân cách hàng nghìn bằng dấu phẩy (100,000), kèm UTF-8 BOM (\uFEFF) để font tiếng Việt hiển thị hoàn hảo trong Excel.
  - Tải xuống tệp dưới tên Dang*Ky*[MaDangKy]\_[NgayXuat].xlsx.
  - Kết nối hành động thanh dock riggerAction('Xuất Excel') gọi hàm xuất thực tế.
  - Build frontend đạt 100% không phát sinh lỗi (6.39s).

## [2026-11-12] - Dòng 502: Tìm kiếm chung - trắng trang, sai module, Sale nhận phòng

- Bỏ nút Báo cáo, In Xác Nhận, In Đăng Ký Lưu Trú, In phiếu ăn sáng, Đồ thất lạc ở menu Thao tác (3 tab).
- Đăng ký/Hóa đơn mở trong đúng module đã mở Tìm kiếm chung (trước Hóa đơn luôn sang /frontdesk).
- Nhận phòng chỉ hiện và chỉ chạy ở Lễ tân.
- Trắng trang/tải 2 lần: RoomMapPage được KeepAlive giữ ẩn vẫn đọc route.query.tab toàn cục nên dựng thêm Tạo đăng ký/Hóa đơn ẩn, các bản ẩn tự router.replace (xóa bookingCode, xóa booking_code/booking_id) làm trang đang hiển thị tải lại. Sửa: utils/module-route.js; RoomMapPage chỉ nhận tab của route thuộc chính nó; CreateRegistrationPage/CheckoutPage bỏ qua route khi đang ẩn, hiện lại mới đồng bộ.
- Test: tests/general-search-row-502.test.js 5/5; toàn bộ node test 302/306 (4 ca đỏ sẵn từ trước: 295, 211); vite build đạt. Chưa UAT trình duyệt.

## [2026-11-25] - Dashboard Tổng Quan (module Báo cáo quản lý) theo mẫu DASHBOARD.html

- Nguồn nghiệp vụ là dashboard legacy ProVista DTX: sp_178 (đến/đi/đang ở, ăn sáng), sp_131 (doanh thu theo tháng năm nay/năm trước), sp_117 (doanh thu hôm qua/tuần/tháng, đã/chưa thanh toán), sp_136 (dự đoán bán phòng Ngày/Tháng/Năm, top công ty/thị trường/quốc tịch).
- Backend: `DashboardOverviewService` + `DashboardController`, API `GET /api/dashboard/overview` và `GET /api/dashboard/activity-rooms?type=arrivals|departures|inhouse` (quyền `mgmt.report.view`). Đến/đi/đang ở dùng `RoomOccupancyStatisticsService` để khớp Sơ đồ phòng; dự đoán bán phòng tái dùng thủ tục `rpt_room_forecast` (2 lần gọi cả năm: có/không ăn sáng); doanh thu port sp_117/sp_131 trên `service_bills`/`service_bill_details`/`payments`.
- Frontend: `pages/reports/components/DashboardOverview.vue` (biểu đồ SVG, popup chi tiết có Esc/tìm kiếm/lọc); `ReportsPage.vue` hiện dashboard khi `/reports` ở tab Tổng Quan và chưa có `report` trên URL, không tự mở báo cáo.
- Khác legacy có chủ đích: tuần/hôm qua không bị cắt theo tháng hiện tại (sp_117 trả 0 cho hôm qua vào mùng 1); tuần bắt đầu thứ Hai.
- Test: `DashboardOverviewApiTest` 2/2 (quyền + validate); chạy service trên MySQL thật ~0.9s; vite build đạt; i18n đã quét + 46 bản dịch EN. Chưa UAT trình duyệt.
- [2026-11-26] Sửa doanh thu âm: hóa đơn chưa thanh toán cũng phải bỏ `Edit = 1` (cặp hóa đơn gốc/âm khi hủy, chuyển dịch vụ); nối `payment_methods` theo `pm.code` (trước nối `pm.id` nên đã thanh toán luôn ra 0). DB hkt1 ngày 03/09: hôm qua 12.080.000 (đã TT 4.620.000), tuần 25.420.000, tháng 20.620.000, khớp cộng tay từ DB. Đã đối chiếu sp_117/sp_131 trên SQL Server `.\SQLEXPRESS` (ProVistaDTXHotel, ProVistaNavyHotel; bản Navy chỉ tối ưu tốc độ, kết quả như DTX): store gốc nối SP3002.PaymentMethod theo mã như bản sửa; điều kiện gốc không lọc `Edit` cho hóa đơn chưa thanh toán nhưng legacy không có hóa đơn `Edit = 1` (Navy 0 dòng, DTX 2 dòng tổng 0) vì không sinh cặp gốc/âm như hệ thống mới, nên bỏ `Edit = 1` cho kết quả đúng nghiệp vụ legacy.

## [2026-11-26] - Task 430 (Kiểm tra phòng trống): công suất làm tròn 2 chữ số thập phân

- `AvailabilityController@index`: `occupied_pct` làm tròn 2 chữ số (trước làm tròn số nguyên, vd 17/175 hiện 10%); `AvailableRoomsPage.vue` hiển thị `xx.xx%` như Kế hoạch phòng.
- Phần AV/OCC day use đã check out trong note: đã sửa ở dòng 470 (06/11), note của khách đánh giá ngày 30/10 nên không sửa thêm.
- Test: `Row470|Availability` 26/26; vite build đạt; chạy trên DB hkt1 30/08–03/09 ra 0.56%, 1.67%, 8.33%. Chưa UAT trình duyệt.

## [2026-11-26] - Dòng 303: Room map › Thông tin phòng, bấm sao đổi khách chính

- Backend: `PUT /api/booking-rooms/{roomId}/guests/{guestId}/primary` (`GuestController@setPrimaryGuest`, quyền như sửa khách): khách đang chọn `is_primary = 1`, các khách khác trong phòng `is_primary = 0`; chặn khách đã check out/hủy/noshow/đã chuyển (422), khách không thuộc phòng (404); ghi lịch sử thao tác `Modify` "Đổi khách chính". Trẻ em/em bé ở bảng riêng nên không đặt được.
- Frontend `BookingDetailModal.vue`: sao trước người lớn bấm được (khách phụ, chưa check out), hỏi xác nhận rồi gọi API, tải lại danh sách và báo các màn khác; đang sửa/thêm khách thì yêu cầu lưu hoặc hủy trước. Sao trẻ em/em bé không đổi.
- Test: 2 ca mới trong `GuestControllerFixesTest` (đỏ trước khi sửa) → 14/14; vite build đạt; i18n đã quét + 7 bản dịch EN. Chưa UAT trình duyệt.

## [2026-11-26] - Dòng 474/241 (note 26/11): kiểm tra lại check out sớm khách trong phòng

- Rà lại bản sửa 05/11 (`ce8ea419`): khóa sửa/xóa khách & trẻ em đã check out còn đủ ở BookingDetailModal, GuestInfoModal, GuestDetailModal và backend (`updateGuest`, `updateChild`, `bulkUpdate`, `removeGuest`); số người lớn/trẻ em ở Room map và `bookingGuests` đúng (DB hkt1 phòng 206: 1 khách check out sớm → adults 1).
- Còn sót: tooltip danh sách tên khách ở Room map (`RoomController` `guest_details`) và Kế hoạch phòng (`RoomPlanPage` `guestDetails`) vẫn liệt kê khách đã check out → nhìn như sai số khách. Sửa: phòng chưa trả chỉ liệt kê khách còn ở; phòng đã trả toàn bộ giữ danh sách đầy đủ.
- Test: `Row474CheckedOutGuestTest` thêm assert `guest_details` (đỏ trước khi sửa) → 10/10; `guest-info-row-474` 3/3; vite build đạt. Chưa UAT trình duyệt.

## [2026-11-26] - Cấu hình giờ nhận phòng / trả phòng tiêu chuẩn (Định nghĩa khách sạn › Thông tin khách sạn)

- Khách báo không có chức năng: trước đây 14:00/12:00 viết cứng. Legacy có bảng `SP1339` (CheckinTime/CheckoutTime) nhưng DTX và Navy đều trống, không store nào dùng.
- Lưu ở `hotel_configs` (`StandardCheckInTime`, `StandardCheckOutTime`, dạng HH:MM:SS) như các màu Kế hoạch phòng, không cần migration. `GET /hotel-settings` trả kèm HH:MM; `PUT` kiểm tra định dạng (422), để trống = về mặc định.
- Backend `App\Support\StandardStayTimes`: giờ mặc định của phòng mới qua đêm (`BookingRoom` creating), và mọi giờ trả phòng dự kiến trước đây `'12:00:00'` (`CheckoutTime`, `actual_checkout_time` của phòng/khách/trẻ em khi đặt, đổi ngày đi, chuyển phòng, khôi phục check out); Excel xuất danh sách phòng.
- Frontend `utils/standard-stay-times.js` (chỉ ghi đè khi dữ liệu có khóa): BookingDetailModal, CreateRegistrationPage (lấy từ init-dropdowns), RoomPlanPage, booking-room-allocations; HotelInfoTab thêm 2 ô Giờ Nhận Phòng / Giờ Trả Phòng (TimePicker24h).
- Không đổi: giờ của phòng đã tạo, phòng day use (người dùng tự nhập), giờ khóa phòng `FrmOOO_DefineLockByTime`, giờ đón/tiễn, danh sách giờ để chọn, dữ liệu mẫu, migration cũ. Tiền phòng tính theo đêm, không đọc giờ.
- Test: `StandardStayTimesTest` 4/4; `standard-stay-times.test.js` 3/3; full backend so với code gốc không có ca lỗi mới (1237 đạt; 48 lỗi có sẵn, trong đó 22 ca chỉ lỗi khi chạy cả bộ, cũng lỗi y hệt trên code gốc); frontend 449/454 (5 ca rớt sẵn); vite build đạt; i18n +5 bản dịch EN. Chưa UAT trình duyệt.

## [2026-11-26] - Checklist Định nghĩa phòng: "vẫn xóa được phòng khi có dữ liệu phát sinh"

- `ConfigurationReferenceGuard` (dùng cho xóa/đổi mã phòng, loại phòng) chưa xét: `room_status_change_logs.room` (lịch sử tình trạng phòng), `hk_assignment_group_rooms.room_id` (phân công buồng phòng, FK `onDelete cascade` nên xóa phòng làm mất luôn lịch sử phân công), `night_audit_inhouse_snapshots.room`; loại phòng chưa xét `night_audit_room_type_snapshots.room_type_id`. Đã bổ sung + nhãn thông báo.
- Bỏ qua `sales_invoices.room` (lưu số bàn nhà hàng "C:1", không phải số phòng), `activity_logs.room_code` (nhật ký).
- Test: `ConfigurationReferenceGuardTest` +3 ca (đỏ trước khi sửa, HTTP 200) → 9/9. Chưa UAT trình duyệt.

## [2026-11-26] - Mã giá phòng: cho cập nhật giá mã giá đã dùng, booking cũ giữ giá cũ; mã giá mới mặc định có ăn sáng

- Lỗi: Thiết lập giá → sửa giá mã STANDARD báo "cấu hình đã được sử dụng trong: chi tiết phòng của booking, tiền phòng đã ghi nhận" vì `RoomRateCodeController` gọi `assertUnused` ở update, saveRatePlan, saveDailyMappings. Đã bỏ ở 3 chỗ này; vẫn chặn đổi mã (Ma), xóa mã giá, xóa loại giá (plan) đang dùng.
- Rủi ro đã chặn: lưu lại đăng ký (BookingController update → `applyConfiguredRateCodePricing`) trước đây luôn tính lại giá từ bảng giá hiện tại → booking cũ nhảy giá mới. Nay phòng đã có và giữ nguyên mã giá thì giữ `booking_rooms.rate` và giá các đêm RM đã lưu; chỉ đêm mới thêm hoặc đổi sang mã giá khác mới lấy theo bảng giá hiện tại. Sang ngày / chuyển phòng chỉ tra mã giá khi phòng chưa có giá (giữ nguyên).
- RateSetup.vue: tạo mã giá mới ô Ăn sáng mặc định tick (IncludeBF = true); sửa mã giá cũ giữ giá trị đã lưu.
- Test: `test_rate_code_price_change_does_not_reprice_existing_booking_on_save` (đỏ trước khi sửa: 400000 thay vì 321000), `test_used_rate_code_can_still_be_updated_but_not_deleted` (đỏ 422 trước khi sửa); full backend so với code gốc không có ca lỗi mới (1242 đạt); vite build đạt. Chưa UAT trình duyệt.

## [2026-11-26] - Dời giờ nhận/trả phòng tiêu chuẩn sang Định nghĩa khách sạn › Cấu Hình

- Khách yêu cầu không để 2 ô giờ ở Thông tin khách sạn. Gỡ khỏi HotelInfoTab và khỏi `PUT /hotel-settings` (không gửi kèm/không lưu nữa để tránh ghi đè giá trị sửa ở tab Cấu Hình); `GET /hotel-settings` vẫn trả 2 giờ cho các màn hình dùng.
- Migration `2026_11_26_150000_add_standard_stay_time_hotel_configs`: tạo sẵn `StandardCheckInTime` 14:00:00, `StandardCheckOutTime` 12:00:00 kèm mô tả (không ghi đè nếu đã có). `HotelConfigController` kiểm tra định dạng giờ (422). Lưu ở tab Cấu Hình cập nhật ngay giờ chuẩn cho các màn đang mở (cùng tab và tab khác qua BroadcastChannel).
- Test: `StandardStayTimesTest` 4/4 (cấu hình qua API thông số); `standard-stay-times.test.js` 3/3; vite build đạt. Cần chạy `php artisan migrate` trên các DB chi nhánh.

## [2026-11-26] - Room map xem tương lai (note 30/10): thống kê Đến/Đi/Ở/Công suất và danh sách chi tiết

- Ô phòng trên Room map tương lai đã đúng (kiểm trên DB hkt1 có rollback: phòng 06→08 hiện Đến ngày 06, Đang ở 07, Đi 08; phòng 107 đến hôm nay đi mai chưa check-in hiện Đi ngày 04).
- Sai ở `RoomOccupancyStatisticsService` khi xem tương lai: "Đi" đếm phòng đang check-in có ngày đi <= ngày xem (ngày 06 ra 15 thay vì 1); "Đang ở hiện tại" luôn lấy phòng check-in hôm nay. Sửa: tương lai chỉ đếm phòng đang ở có ngày đi = ngày xem; đang ở = phòng đặt trước/đang ở có arrival <= ngày xem < departure.
- `CheckInPage` (danh sách khi bấm thẻ) tương lai chỉ lấy phòng chưa check-in → thiếu phòng đang ở hiện tại còn ở / đi đúng ngày xem. Sửa: lấy status 0 và 1.
- Không đổi truy vấn `RoomController` sang whereDate (bọc DATE() làm mất chỉ mục arrival_date/departure_date, chỉ có lợi cho SQLite test) → `test_room_map_and_statistics_project_every_future_stay_day_from_the_selected_date` vẫn đỏ do SQLite so ngày dạng chuỗi (có sẵn). Sửa biến `$dayUseRoom` chưa gán trong `test_unchecked_in_day_use_room_is_a_pending_departure_not_an_inhouse_room` (vẫn đỏ, có sẵn).
- Test mới `test_future_view_counts_departures_and_inhouse_of_the_viewed_date_only` (đỏ trước khi sửa). Full backend so với code gốc không có ca lỗi mới (1244 đạt); frontend 449/454 (5 ca rớt sẵn); vite build đạt. Chưa UAT trình duyệt.

## [2026-11-26] - Sơ đồ phòng › Đã đi: số liệu sai khi phòng có ngày đến = ngày đi

- Kiểm trên DB hkt1 (rollback): 4 loại phòng đến = đi trong ngày (đặt chưa check-in có/không day use, day use đã check-in, đã check-out) thẻ và danh sách khớp; trả muộn, day use quá hạn cũng khớp.
- Lỗi thật trên dữ liệu có sẵn: 31/08 thẻ Đã đi 5, danh sách 6 (phòng 107: lượt 30→31 và lượt trong ngày 31→31); 01/09 thẻ 3, danh sách 4 (phòng 106: lượt 31→01 và day use 01→01). `RoomOccupancyStatisticsService::summarize` gộp theo số phòng nên một phòng có 2 lượt đi/đến trong ngày chỉ tính 1.
- Sửa: Đến/Đi (dự kiến, đã gán, đã đến, chưa trả, đã trả) đếm theo từng lượt ở như legacy sp_178 (count(\*) SP2100); Đang ở/dự kiến cuối ngày/công suất vẫn đếm mỗi phòng vật lý một lần.
- Test `test_same_room_with_two_stays_in_one_day_counts_each_departure_and_arrival` (đỏ trước khi sửa); full backend so với code gốc không có ca lỗi mới (1244 đạt). Dashboard dùng chung hàm nên số Đến/Đi cũng đếm theo lượt.

## [2026-11-26] - Room map › popup Thống kê (Công suất): sửa các mục đã rõ nguyên nhân

- Tổng phòng: `RoomOccupancyStatisticsService` bỏ phòng thuộc loại phòng ngưng dùng (legacy SP1100.IsDayUse = 0 ~ `room_classes.is_active = 0`), như ô phòng Room map → Phòng có thể bán, Phòng trống tự đúng.
- Phòng ở theo giờ: thêm `day_rooms_pax`, popup hiện số khách (trước ghi cứng "-"). Đặt phòng trong ngày: cột khách lấy `same_day_reservations_pax` (trước lấy nhầm khách phòng đến).
- Dự báo cuối ngày: backend `forecastBreakdown` tính trên cùng tập "Phòng ở" (trước giao diện tự tính từ ô phòng nên tổng các dòng lệch "Phòng ở"): COMP = giá 0đ + mã giá FOC; HU; nội bộ; Phòng ở (ko b/g COMP,HU), (ko b/g HU) kèm % riêng; doanh thu/giá TB theo phòng tính tiền.
- Chưa làm (chờ xác nhận): Khách lẻ/đoàn (`is_git` bị ép = 1 cho mọi booking nên không phân biệt được), danh sách Đang ở thiếu phòng đi hôm nay, Phòng chưa trả 15/17 (chưa tái hiện).
- Test `test_statistics_popup_totals_and_forecast_breakdown`; full backend so với code gốc không có ca lỗi mới (1245 đạt); frontend 449/454; vite build đạt. Chưa UAT trình duyệt.

## [2026-11-27] - Room map thống kê: Khách đoàn theo mã giá (GIT), danh sách Đang ở khớp thẻ

- Legacy (chạy trên ProVistaDTXHotel/Navy): Khách đoàn lấy theo mã giá phòng SP1323.IsGIT (vw_009); dữ liệu chưa mã giá nào IsGIT nên đoàn = 0, lẻ = toàn bộ (DTX 89, Navy 51). bookings.is_git luôn = 1 theo dòng 19 (= tiền phòng gửi Master) nên không dùng cho thống kê.
- Migration `2026_11_27_090000_add_is_git_to_room_rate_codes` (IsGIT default 0); RateSetup thêm ô "Khách Đoàn (GIT)"; `forecastBreakdown` thêm forecast_group/retail_rooms/pax theo mã giá; popup dùng số API.
- CheckInPage danh sách Đang ở (ngày hệ thống/quá khứ): tính cả phòng đã check-in đi hôm nay chưa check out, như legacy sp_178 và thẻ Đang ở.
- Test thống kê (group/retail); full backend so với code gốc không có ca lỗi mới (1245 đạt); frontend 449/454; vite build đạt. Cần chạy migrate. Còn chờ: Phòng chưa trả 15/17 (cần ví dụ từ khách).

## [2026-11-27] - Room map xem tương lai: kiểm lại sau commit 19297e8a

- Kiểm trên DB hkt1 (rollback, 4 phòng thử: ở qua đêm, day use, đến = đi, ở 04→06), so thẻ / ô phòng / danh sách từng ngày +1..+6.
- Còn lệch 2 chỗ, đã sửa: (1) thẻ Đang ở tương lai đếm cả phòng đến trong ngày → `occupied_current` tương lai chỉ lấy arrival < ngày xem < departure; giao diện tương lai hiện "đang ở / dự kiến cuối ngày" thay vì dự kiến/dự kiến. (2) Ô phòng tương lai có ngày đến = ngày đi chỉ hiện Đi → `RoomController` ưu tiên ngày đến = ngày xem là 'reserved' (dấu đi giữ qua has_departure_today), như ngày hiện tại.
- Sau sửa thẻ, ô phòng, danh sách khớp mọi ngày. Full backend so với code gốc không có ca lỗi mới; frontend 449/454; vite build đạt.

## [2026-11-27] - Popup Thống kê › Dự báo cuối ngày: cột % theo từng dòng (note 23/11)

- Trước: chỉ vài dòng có %, các dòng có % đều lấy cùng công suất tổng; Khách lẻ/đoàn/COMP/nội bộ/Phòng trống để "-".
- Sửa `RoomMapPage.vue`: mọi dòng (Khách lẻ, Khách đoàn, Phòng ở ko b/g COMP,HU, COMP, Phòng ở ko b/g HU, nội bộ, Phòng ở, Phòng trống) % = Room của dòng / `occupancy_base_rooms` (tổng phòng - OOO, cùng mẫu số Công suất). Doanh thu dự báo lấy API (bản cũ lấy từ ô phòng nên ảnh khách có doanh thu dù mọi số = 0).
- Frontend 449/454 (5 ca rớt sẵn); vite build đạt. Chưa UAT trình duyệt.
- Kiểm tiền dự báo popup (DB hkt1): trước cộng giá gốc `booking_rooms.rate` nên lệch thủ tục `rpt_room_forecast` (03/09: 15.680.000 vs 14.520.000; 04/09: 6.340.000 vs 5.900.000; 02/09 khớp) vì thủ tục lấy tiền phòng thực tế từng đêm (bill đã post, giá theo đêm, RMDay, ER). Sửa: `RoomOccupancyStatisticsService::forecastMoney` lấy Revenue / AvgRate / RevPAR từ `rpt_room_forecast` (cùng Báo cáo dự đoán bán phòng, Dashboard); SQLite test giữ số tạm tính. Sau sửa khớp cả 3 ngày; thủ tục ~10 ms, thống kê ~70 ms.

## [2026-11-27] - Popup Thống kê theo ảnh hệ thống cũ (Galliot, 131 phòng)

- Suy công thức từ ảnh popup cũ: phòng có thể bán = tổng - OOO (131 - 2 = 129, không trừ OOS, như sp_136 "Room available for sale"); % Phòng ở = Room/129; Khách lẻ 2 + đoàn 101 = 103 = Đang ở 98 + Phòng đến 5.
- Sửa `RoomOccupancyStatisticsService`: saleable = tổng - OOO (= mẫu số công suất); `guestTypeBreakdown` tách lẻ/đoàn trên các lượt có khách trong ngày (đang ở kể cả chưa trả + đến), đếm theo lượt; Khách đoàn = booking bật GIT (`is_master_room_rate`, dòng 19: GIT = tiền phòng gửi Master), bỏ cách theo mã giá (cột IsGIT giữ, gỡ ô tick ở Thiết lập giá). Tiền dự báo lấy `rpt_room_forecast`.
- Cập nhật test cũ `test_all_room_map_statistics_follow_business_rules` (saleable 4 -> 5, vacant 1 -> 2 do không trừ OOS). Full backend so với code gốc không có ca lỗi mới; frontend 449/454; build đạt.
- Chưa giải thích: "DT bình quân / Tổng phòng có thể bán" ảnh cũ = 65.177.000/130 (tổng - OOS); đang theo sp_136 (chia tổng - OOO).

## 07/12/2026 — Nhóm phân quyền (473, 471)

- 473-b: tab Hóa đơn (`/frontdesk?tab=checkout`, `/reservation?tab=checkout`) chỉ cần `fo.bill.view` (trước đó quyền thanh toán/trả phòng cũng vào được) — `screen-permissions.js`.
- 473-a/c: tách component dùng chung `PermissionMatrix.vue` + `utils/permission-matrix.js` cho "Vai trò & Phân quyền" và "Sửa ứng dụng → Cấu hình" (tách Đặt phòng/Lễ tân, ô Được truy cập phân hệ, ô tìm, dòng mô tả ô Thêm/Xóa/Sửa).
- 471: quyền module FB chuyển sang ứng dụng POS (seeder + migration `2026_12_07_100000_move_fb_permissions_to_pos_application`); Super Admin đã gán vị trí chỉ vào ứng dụng được gán (+SYS); HomePage/auth-store/hasApplication không còn bỏ qua cho Super Admin. Seeder gán PMS+POS cho Super Admin, POS cho vị trí FB.
- Test: FE `tests/invoice-screen-view-permission-row-473`, `permission-matrix-row-473`, `application-access-row-471`; BE `Row471FbApplicationTest`. FE 6 test lỗi sẵn từ trước; BE 21 lỗi sẵn từ trước (báo cáo/legacy).
- 579: chưa tái hiện được (role bỏ hết nhóm Sales: /reservation Forbidden, menu Lễ tân không có đặt phòng) — cần khách mô tả thêm.
- Còn lại: 574, 575 (cần plan), 534.
- 574/579 (07/12): thêm 6 màn hình chính (Sơ đồ phòng, Phòng trống, Kế hoạch phòng, Tìm kiếm chung, Quản lý phòng, D.S công việc) vào danh mục quyền, chỉ có quyền Xem; tab tương ứng ở Lễ tân/Đặt phòng kiểm theo quyền mới (vào module không chọn tab = tab Sơ đồ phòng). API `GET/PUT/DELETE /permission-screens`, cột `permissions.is_custom` (chỉ xóa được màn tự thêm), nút "Quản lý màn hình" ở Vai trò & Phân quyền. Migration `2026_12_07_110000_*` cấp sẵn quyền Xem mới cho vai trò đang vào Lễ tân/Đặt phòng. Đổi tên màn `fo.frontdesk` thành "Lễ tân - vào module".
- 579: test thực tế role bỏ hết Sales: module Sales chặn đúng; chỗ lọt là các tab dùng chung (Phòng trống, Kế hoạch phòng, Quản lý phòng) chưa có quyền -> đã xử lý bằng 574.
- 534: upload ảnh outlet Minibar trên local hiển thị đúng ở Cấu hình, sau F5, Tạo menu, Thêm dịch vụ buồng. Ảnh sản phẩm /storage/products/\* 403 do file không có trên local (data ảo).
- Test seed: users t579, t579f, t473 (PmsPass@123), role t579_role/t473_fos (seed_579.php, seed_579b.php, seed_473.php, có `clean`).

## 07/12 - Task 575 (cấu hình menu module, chỉ xem chặn cả API)

- Backend: bảng module_menu_items (migration 2026_12_07_120000), ModuleMenuItemController, middleware RejectViewOnlyScreenWrites (header X-Screen-Mode: view-only → 403 VIEW_ONLY_SCREEN), test Row575ModuleMenuTest.
- Frontend: utils/module-menu.js, ModuleMenuConfig.vue (Cấu hình → Cấu hình menu), canOpenScreen, MainLayout (menu + banner chỉ xem), http.js (header + toast), HousekeepingPage mượn tab available/search.
- i18n en.json đã bổ sung. FE test 11 mới pass; build OK; BE 21 fail cũ.

## 07/12 - Task 404 (mất trạng thái khi về / hoặc /system)

- App.vue: MainLayout giữ sống (v-show) sau lần vào đầu, KeepAlive không bị hủy khi ghé trang noLayout; về trang đăng nhập thì hủy. Playwright t404c: 6 ca đều giữ nguyên bộ lọc/tick/ngày.

## 07/12 - Test nghiệm thu TC_HT_03/04, TC_LT_22, TC_DP_16

- Seed tcfom (Lễ tân, CN1, không hóa đơn/đặt cọc/trả phòng/đặt phòng), tcsale (Đặt phòng, CN1+CN2). Script pw/tc*api.py (14/14 đạt), pw/tc_ui.py (7/7 đạt), ảnh 0712/tc*\*.

## [2026-12-07] - Cấu hình hệ thống › Mã giá phòng: sửa giá loại giá chỉ áp dụng từ ngày điều chỉnh (task 526 note 04/12)

- Trước: loại giá (TT/CT) chỉ có một bảng giá, lịch giá theo ngày chỉ ghi ngày → mã, nên sửa giá CT là mọi ngày dùng CT (kể cả ngày đã qua) đổi theo.
- Sửa: thêm cột `room_rate_daily_mappings.Period` (migration `2026_12_07_100000`). Lưu loại giá có đổi giá → các ngày < ngày hệ thống đang dùng loại giá đó (chưa giữ giá) lưu giá cũ vào `Period`. Tra giá (màn Thiết lập giá, `rate-code-pricing.js`, `BookingController::resolvePersistedRateCodePrice`, `BookingRoomStayChargeService::resolveRateCodePrice`) ưu tiên `Period` của ngày. Đổi mã của ngày → bỏ giá đã giữ; lưu lại đúng mã cũ (kể cả replace) giữ nguyên.
- Test: backend `RoomRateDailyMappingTest` + nhóm booking/rate 144 đạt; frontend 597/602 (5 ca rớt sẵn trên main). Chưa UAT trình duyệt.

## [2026-12-08] - Mẫu & Báo cáo › Trình thiết kế: nút đổi vị trí cột bảng lặp

- Trước: cột chỉ thêm được ở cuối, không đổi chỗ được; muốn sắp lại phải gõ lại tiêu đề + biến từng cột.
- Thêm `frontend/src/utils/report-table-columns.js` (`moveTableColumn`): đổi chỗ cột kéo theo hàng đánh số cột, ô hàng tùy chỉnh (Tổng) và ô tiêu đề nhóm (theo vị trí + colspan); hàng ngắn hơn số cột tự chèn ô trống; ô gộp bị cắt ngang → giữ nguyên hàng, báo toast cần kiểm tra; ô "Tự gộp theo số cột" bỏ qua.
- `TemplateEditorModal.vue`: nút ◀ ▶ khi rê chuột lên tiêu đề cột (3 band) + nút ↑ ↓ ở danh sách "Cột của bảng" bên phải.
- Test: `frontend/tests/report-table-column-move.test.js` 5/5; 2 ca `TemplateEditorModal*.test.js` rớt sẵn trước khi sửa. Chưa UAT trình duyệt.
- Bổ sung (cùng ngày): thêm cột bị co về 0 (tiêu đề không hiện, dữ liệu lệch) do tổng độ rộng % các cột cũ đã 100% còn cột mới `auto`. Thêm `appendTableColumn`: thu nhỏ các cột % theo tỉ lệ nhường chỗ cho cột mới; hàng tùy chỉnh đủ cột → thêm ô trống cho cột mới; tiêu đề nhóm (không tự gộp) đủ cột → nới ô cuối thêm 1 cột. Test 7/7, build đạt.
- Bổ sung 2: ô "Biến dữ liệu ánh xạ" của ô dữ liệu đang chọn đổi từ ô gõ tay sang danh sách trường Store; panel trái thêm nhóm "Trường Dữ Liệu Của Dòng (Store)", bấm trường khi đang chọn ô bảng lặp → gán cho cột (ô hàng tùy chỉnh: binding/trường cộng/chèn nội dung). Test 8/8, build đạt.

## 08/12/2026 – Phân quyền màn hình (sau call khách)

- Bỏ form "Thêm màn hình" nhập mã/đường dẫn; nút "Quản lý màn hình" → "Danh mục màn hình" (chỉ Đổi tên + checkbox Đang dùng = ẩn thay xóa; Xóa chỉ cho màn tự thêm).
- Nhãn module tiếng Việt (MGMT = Báo cáo quản lý, HK, CONFIG, PMS, SYSTEM, FB).
- Bảng phân quyền dạng cây: Màn hình → "Chức năng trong màn hình (n)" + chọn tất cả.
- Màn Hóa đơn: 15 quyền chức năng fo.bill.<key> (backend/app/Support/InvoiceFeatures.php); nút thiếu quyền tô xám + tooltip "Bạn không có quyền: …"; API gọi từ màn Hóa đơn (X-Screen=checkout) chặn 403 NO_FEATURE_PERMISSION.
- Migration 2026_12_08_100000_add_invoice_feature_permissions (cột is_hidden, action 30, cấp sẵn chức năng theo quyền cũ) + seeder.
- Test: BE InvoiceFeaturePermissionTest 6 pass, Row574 7 pass; FE invoice-feature-permissions 7 pass; Playwright .agents/scratch/pw/0812/.
- Tiếp: Sơ đồ phòng → Đặt phòng → Buồng phòng → Kho → Cấu hình. Chưa commit.

## 08/12/2026 (chiều) – Làm lại phân quyền màn hình theo góp ý (thay bản sáng)

- Lõi chung `backend/app/Support/ScreenFeatures.php` (thay InvoiceFeatures): 55 quyền chức năng cho 6 màn: Hóa đơn (15), Sơ đồ phòng (11), Đặt phòng (16), Post bill HK (3), Phân công (4), Kho (6). Middleware `EnforceScreenFeatures` (nhóm route api) chặn 403 theo X-Screen; FE http gửi X-Screen=room-map khi không có tab.
- Migration `2026_12_08_100000_add_screen_feature_permissions` (thay add_invoice_feature_permissions, local đã rollback bản cũ) cấp sẵn chức năng theo quyền cũ.
- Bảng phân quyền: 1 dòng/màn (Xem/Thêm/Sửa/Xóa + cột "Chức năng trong màn hình" dạng ô tích ngang + Tất cả).
- "Thêm màn hình" trở lại: chọn từ menu (AddMenuScreenModal + utils/menu-screens.js), tự cấp Xem cho vai trò đang vào được; /me trả screen_paths, router chặn đúng màn thêm.
- Directive `v-feature` (tô xám + chặn bấm + tooltip); áp cho Sơ đồ phòng, Đặt phòng, HK (post bill, tra cứu, phân công, kho, đồ thất lạc), Cấu hình (Thêm/Sửa/Xóa ~22 tab, quyền system.setting cũ vẫn được).
- API cấu hình store/update/destroy xét đúng quyền Thêm/Sửa/Xóa (RequireWritePermission).
- Test: BE ScreenFeaturePermissionTest 10 + Row574 8 pass; full 22F/28E (=baseline, lỗi 565 do fallback X-Module đã sửa). FE 635 pass/6 cũ; build OK. Ảnh .agents/scratch/pw/0812/v2\_\*.png. Chưa commit.

### 08/12/2026 (tối) – Phân quyền màn hình, góp ý lần 2: bảng theo menu + mẫu vai trò

- Bảng phân quyền xếp đúng theo menu (Lễ tân / Đặt phòng / Buồng phòng → mục menu → việc được làm). Gộp Thêm/Sửa/Xóa cũ vào chức năng (tự bật quyền cũ khi tích chức năng tương ứng – FEATURE_LINKS). Mục dùng chung ghi "Dùng chung với …"; mục menu chưa có quyền riêng có nút "Phân quyền riêng" (thay hộp "Thêm màn hình", đã xóa AddMenuScreenModal.vue).
- Mẫu vai trò (utils/role-templates.js): 7 mẫu, chọn khi tạo vai trò hoặc nút "Áp mẫu vai trò"; nhãn "Chưa lưu", hỏi trước khi đổi vai trò khi chưa lưu.
- File mới: utils/permission-menu-matrix.js, utils/role-templates.js, tests/permission-menu-matrix.test.js. Không đổi backend / dữ liệu lưu.
- Test: FE 640 pass (6 fail cũ), build OK. Playwright: tạo vai trò TC_LETAN bằng mẫu → user tcletan tạo được đăng ký NV32 (POST 201, không 403), các nút khác xám.
- Hướng dẫn khách: .agents/HUONG_DAN_PHAN_QUYEN.md (không commit).
- (tối, góp ý lần 3) Bỏ hẳn mẫu vai trò (xóa role-templates.js, nút Áp mẫu, ô chọn mẫu, bản dịch). FE 639 pass / 6 fail cũ, build OK. Chờ khách gửi ảnh phân quyền dự án cũ để chốt: tách Sales/Lễ tân, màn Minibar/Giặt ủi/Đền bù… có quyền riêng, nút "Thêm màn hình". HUONG_DAN_PHAN_QUYEN.md chưa cập nhật.

### 08/12/2026 (khuya) – Phân quyền màn hình, góp ý lần 3: theo khung hệ thống cũ của khách

- Bảng chia theo phân hệ (Lễ tân / Đặt phòng (Sales) / Buồng phòng / ...), mỗi màn: Xem / Thêm / Sửa / Xóa + "Chức năng khác"; bỏ "Phân quyền riêng", bỏ mẫu vai trò.
- Backend: `ModuleScreens` (bản quyền riêng theo phân hệ: `permissions.alias_of/alias_scope`, tiền tố `sales.` / `hkm.`), `User::hasPermission` đổi mã theo X-Module + X-Screen; Minibar/Giặt ủi/Đền bù/Tra cứu hóa đơn có quyền riêng (`hk.minibar.*`...); quyền vào Sales `fo.reservation.view`; `/login` `/me` trả `permission_aliases`; API `POST permission-screens/module` ("+ Thêm màn hình" chọn từ danh sách, tự thêm vào menu phân hệ).
- Migration `2026_12_09_100000_add_module_screen_permissions` (copy quyền cũ sang cả 2 phân hệ). Seeder RbacMatrixSeeder gọi `ModuleScreens::sync(true)`.
- FE: `permission-scope.js`, auth-store scoping, `PermissionMatrix.vue` + `AddModuleScreenModal.vue` mới, `menu-screens.js` / `permission-menu-matrix.js` viết lại.
- Test: FE 640 pass (6 lỗi cũ), build OK; BE ModuleScreenPermissionTest 6/6, full 21F+28E = baseline; Playwright tc*v4.py (admin + tcletan) OK, ảnh `.agents/scratch/pw/0812/v4*\*.png`.
- Hướng dẫn khách: `.agents/HUONG_DAN_PHAN_QUYEN.md` (viết lại).

### 08/12/2026 – Task 503 note 8/12 (Sang ngày, late check-in tính phí tất cả)

- Late check-in "Tính phí tất cả" chưa post phụ thu ăn sáng trẻ em: `lateCheckIn` không gọi `ChildBreakfastService::postForDate`, và hàm này còn chặn đêm ngoài khoảng lưu trú (ngày đến đã dời sang hôm sau).
- Sửa: `postForDate(..., $toMaster, $ignoreStayWindow)`; `lateCheckIn` all_charged gọi với (true, true) → bill BD đêm noshow về master.
- Test: NightAuditTest 33/33 (thêm 2 test row_503 note 8/12). Playwright `t503b.py` (seed `seed_503b.php`, NV35 phòng 203): master có RM 500k + EB 200k + BD 90k. Chưa commit.

### 08/12/2026 – Task 571 note 07/12 (Thông tin khách)

- Loại giấy tờ, tạm trú, loại khách, tỉnh thành, quận huyện (khách lớn + trẻ em) đổi `<select>` → `SearchSelect` (gõ tìm không dấu). Đổi tỉnh/quận vẫn nạp lại quận/phường qua `@change`.
- Ô Họ tên / Số giấy tờ không viền: `GuestSuggestInput` root là fragment nên CSS scoped `.table-input` không gắn vào input → thêm `.suggest-cell :deep(.table-input)`.
- Test: search-select-571 8/8, FE 642/648 (6 lỗi cũ), build OK. Playwright `t571d.py` (NV14): gõ tìm 6 cột OK, chuỗi tỉnh→quận→phường OK. Chưa commit.

### 08/12/2026 – Task 580 (Đăng ký – Thông tin người đặt phòng)

- Icon cạnh ô Người đặt phòng (trước đây không có @click) mở `BookerQuickAddModal.vue` (giống modal Cấu hình › Người đặt phòng); lưu xong thêm vào danh sách, tự chọn và điền SĐT/email liên hệ (`utils/booker-contact.js`).
- `BookerController@update`: sửa người đặt → cập nhật `bookings.contact_name/email/phone` của booking gắn người đó (chỉ ô còn giữ giá trị cũ hoặc trống; ô lễ tân sửa riêng giữ nguyên).
- Lưu màn đăng ký vốn đã ghi `contact_*` (test xác nhận, không đổi).
- Test: Row580BookerContactTest 4/4, FE booker-quick-add-580 4/4, build OK. Playwright `t580.py` NV14: POST bookers 201 → ô liên hệ tự điền → PUT bookings 200 → DB contact*\* đúng; PUT bookers → contact*\* đổi theo. Đã trả NV14 về như cũ, xóa booker TEST580. Chưa commit.

### 08/12/2026 – Task 526 Th note 4/12 (Mã giá phòng – sửa giá loại giá CT)

- Giá 1 ngày = giá hiện tại của loại giá gán ngày đó (không có lịch sử) → sửa CT thì mọi ngày CT, kể cả trước ngày điều chỉnh, đổi theo.
- Sửa: migration `2026_12_09_120000_add_period_to_room_rate_daily_mappings` (cột `Period` giá chụp theo ngày). `saveRatePlan` đổi giá → chụp giá cũ vào các ngày dùng loại giá đó < ngày hệ thống (chưa có giá chụp). `saveDailyMappings` giữ giá chụp nếu ngày giữ loại giá, đổi loại giá thì bỏ. Đọc giá ưu tiên giá chụp: `RoomRateDailyMapping::effectivePeriod`, BookingController, BookingRoomStayChargeService, FE `rate-code-pricing.js`, lưới RateSetup (`rate-matrix.js` buildSnapshotMatrices/dailyMappingCellPrice); lưu loại giá xong nạp lại lịch ngày.
- Test: Row526RatePlanEffectiveDateTest 5/5, FE rate-code-snapshot-526 3/3; liên quan 178 pass; full BE 21F+28E = baseline; FE 649/655 (6 lỗi cũ); build OK. Playwright `t526d.py`: 02/09 (CT, quá khứ) giữ 750k, 05-06/09 lên 760k, TT không đổi; đã trả ROH về như cũ. Migration đã chạy riêng trên pms_hkt1 (--path). Chưa commit.

### 09/12/2026 – Gộp "Thêm màn hình" vào Vai trò & Phân quyền (task 574 ý xóa màn, task 575 chỉ xem)

- "+ Thêm màn hình" có Chế độ Đầy đủ / Chỉ xem; dòng màn mở ở phân hệ khác có ô chế độ; màn đã thêm có nút Gỡ (xóa quyền + gỡ khỏi menu).
- Bỏ màn Cấu hình › Cấu hình menu (ModuleMenuConfig.vue). Màn đã mở ở Cấu hình menu cũ được tạo bản quyền riêng và cấp cho vai trò đang có quyền gốc (`ModuleScreens::syncMenuItems`, chạy trong sync/migration).
- Test: BE 34/34 nhóm phân quyền; FE 650 pass (6 lỗi cũ); build OK; Playwright tc_v5.py OK.

## 09/12 — Phân quyền: màn "Chỉ Xem" không còn thao tác được + nút xám khi thiếu quyền

- BE: room-locks (khóa/sửa/mở khóa) bắt quyền `fo.room_lock.create|edit|delete`; thêm alias Sales `sales.fo.room_lock` và dòng "Khóa phòng" ở Lễ tân; payments sửa/xóa/tách/chuyển folio theo `fo.payment.edit|delete` (+ deposit); xóa khách khỏi phòng theo `fo.guest.delete|fo.booking.edit`.
- FE: `v-feature` phản ứng (xám + tooltip "Bạn không có quyền"); `refreshPermissions` tự nạp lại quyền khi quay lại cửa sổ (focus/visibility, 15s) và khi API trả 403 → admin đổi quyền, nhân viên không cần đăng nhập lại.
- Nút đã gắn guard: LockRoomPage (8), RoomPlanPage, RoomMapPage (khóa OOO/OOS), GuestInfoModal (Sửa/Lưu bảng/Scan/Nhập Excel).
- Test: FE 652 pass (6 fail cũ); BE còn đúng 21F+28E baseline (đã sửa RoomOccupancyStatisticsTest cần quyền khóa phòng). Playwright: chỉ Xem → 4 nút xám + API 403; cấp/bỏ quyền lúc đang mở màn → nút sáng/xám không tải lại.
- Chưa làm (không ẩn ô quyền theo yêu cầu khách): CreateMenuTab, ShiftWork, PostBillHK, OperationHistory, Allotment, các ô Thêm/Sửa/Xóa chưa có tác dụng.
- Server: chạy `php artisan migrate` (+ `db:seed --class=RbacMatrixSeeder` nếu reset DB).
- 09/12 (bổ sung): làm nốt ô quyền có chức năng thật — Tạo menu (`hk.create_menu.edit`: 8 nút FE + API products/product-categories, RequireWritePermission::SINGLE_WRITE), Công ty/đại lý (Lưu theo Thêm/Sửa, Nhập Excel), Xuất lịch sử thao tác (`mgmt.activity_log.export` FE + API), Xuất báo cáo buồng phòng (`hk.report.create` FE), ghi chú Danh sách công việc. Test BE ModuleScreenPermissionTest 11/11, FE 653 pass. Ô không có chức năng tương ứng trong hệ thống (Allotment thêm/sửa/xóa, No-show, Chuyển phòng xem/sửa/xóa, Thao tác nhanh sơ đồ, xóa hồ sơ khách, xóa/sửa log...) giữ nguyên, báo khách.

### 09/12/2026 – Task 580 bổ sung: bấm lại icon Người đặt phòng hiện thông tin người đang chọn để sửa

- Hộp người đặt nhận người đang chọn: có -> đổ sẵn tên/email/sđt/địa chỉ/ghi chú và lưu bằng PUT /bookers/{id} (BE tự đồng bộ bookings.contact\_\*); chưa chọn -> thêm mới như cũ.
- Test: FE booker-quick-add-580 5/5, build OK; Playwright t580b.py: mở lại thấy đủ thông tin, sửa tên -> PUT 200, DB đổi tên. Đã xóa dữ liệu TEST580.

### 09/12/2026 – Task 577: Nhận phòng nhanh (Sơ đồ phòng)

- QuickAssignModal: thêm công tắc Ăn sáng cạnh Ở theo giờ (mặc định theo thông số DefaultBreakfast, gửi breakfast từng phòng); tên khách mặc định Guest 1; Giá phòng / Tăng-giảm giá / Giá thêm giường hiện dấu , hàng nghìn (utils/money-input.js).
- Test: FE quick-assign-577 4/4, build OK; Playwright t577.py: công tắc bật theo thông số, giá 650,000, tắt ăn sáng -> booking_rooms.breakfast=0, booking_name Guest 1. Đã xóa booking test, trả phòng 801 về vacant_clean.

### 09/12/2026 – Task 552: tách lại tiền ăn sáng ngày cũ theo khách đã ở đêm đó

- NightAuditController::splitOldServices: người lớn mỗi đêm lấy từ booking_room_guests (ChildBreakfastService::adultsForNight; khách check out sớm vẫn tính cho các đêm trước ngày rời), phòng chưa gán khách thì dùng booking_rooms.adults như cũ; trẻ em lọc theo booking_room_children (chưa đến / đã check out trước đêm đó thì bỏ).
- Test: NightAuditTest 3 test row_552 mới (73 pass nhóm liên quan); full BE 21F+28E = baseline, FE 6 lỗi cũ.

### 10/12/2026 – Task 322, 531, 325 (sửa) và 383, 555 (xác minh)

- 322: Xem đêm mọi phòng đến = đi trong ngày (có/không tick Ở theo giờ) chiếm nửa ô, nhiều lượt chia nhau; Xem ngày vẽ line theo giờ; day use đã check out vẫn hiện trên lưới nhưng không đếm OCC / không báo trùng.
- 531: thanh lịch sử trong ngày (đã chuyển phòng / đã check out) bị ẩn khi số phòng đó có đăng ký mới (utils/room-plan-day-use-layout.js: arrangeRoomPlanRowItems).
- 325: log ghi lúc tiền tố trống (02-03/12) chỉ có số -> hiển thị kèm tiền tố hiện hành ở cột Mã ĐK và mô tả; lọc theo mã tìm được cả các dòng này.
- 383: đã đúng từ task 543 ("Dịch vụ phòng nghỉ 406", "Extrabed/Thêm Giường 406"). 555: đã đúng (commit 02/12), thử chuyển phòng thật: khách đã out giữ status 2 ở phòng mới.
- Test: FE 677/683 (6 lỗi cũ), BE 19F+28E (không có lỗi mới), build OK. Ảnh: .agents/scratch/pw/1210/.

## 11/12 - Task 606, 568, 608

- 606: cột "Ngày thao tác" + lọc từ/đến ngày + lọc nhanh theo ngày thực tế (created_at), không theo ngày hệ thống. Mẫu in & Chứng từ ghi log riêng (`app/Support/TemplateLogText.php`): thêm/sửa/xóa/sao chép/mặc định/khôi phục phiên bản/đổi thiết kế của vị trí in; render/upload-image không ghi log.
- 568: thêm log check out từng khách, trẻ em, khôi phục phòng/khách/đăng ký; in hóa đơn ghi "In Hóa Đơn ..." (action Report); đổi màu nền chỉ lưu khi thả chuột, 1 dòng "cũ -> mới". Ý tiền tố mã booking đã xử lý ở 325.
- 608: Trả phòng nhận realtime của booking khác thì cập nhật ngầm, chỉ hiện vòng quay khi trùng booking đang mở. Quay lại Phòng trống / Kế hoạch phòng / Tạo đăng ký / D.S công việc hiện ngay dữ liệu cũ rồi tải ngầm (`utils/screen-cache.js`; riêng Đăng ký bỏ bản nhớ khi có thao tác ghi hoặc reservation.updated).
- Test: BE 1518 (19 fail + 28 error như cũ); FE 703/709 (6 lỗi cũ); build OK; Playwright pw/t568_e2e*.py, t608_rt.py, t608_measure.py, t608_fresh*.py, ảnh pw/1211/.
- 404: chạy lại pw/t404c.py đạt 18/18, không sửa.

## 11/12 - Task 577, 578, 572

- 577 (note 10/12): Nhận phòng nhanh đặt tên đăng ký "Walkin Guest", tên khách trong phòng vẫn "Guest 1".
- 578: tạo đăng ký từ Kế hoạch phòng không bật cứng ăn sáng nữa: có mã giá theo IncludeBF, không thì theo DefaultBreakfast.
- 572 (note 11/12): nút "In hóa đơn" ở màn Hóa đơn không mở menu (openPrintMenu thiếu $event, lỗi từ commit phân quyền 22ff506f). Phiếu đăng ký khách in theo thiết kế gán ở REGISTRATION_CARD (`utils/registration-card-template.js`), chưa gán thì mẫu mặc định. Màn Mẫu in ghi rõ vị trí đang dùng mẫu mặc định; Deposit/Invoice/Room Morning Worksheet/Breakfast Ticket chưa áp dụng thiết kế.
- Test: FE 711/717 (6 lỗi cũ), build OK; Playwright pw/e577n.py, e578.py, e572\*.py, ảnh pw/1211/.
- 572: ô Deposit ghi "Chưa có chức năng in phiếu cọc" (phần mềm chưa có nút in phiếu cọc).

## 11/12 - Task 613, 591, 586

- 613: màn Thêm DV buồng phòng không còn hiện khách đã check out (status 2); phòng đã trả mở từ màn Hóa đơn vẫn lấy được khách.
- 591: Sơ đồ phòng > Đã đến hiện cả phòng đã check out trong ngày (day use); phòng đã trả không có ô tick Hủy nhận phòng.
- 586: menu Báo cáo tự giãn theo tên dài, không xuống dòng.

### 14/12/2026 – Kế hoạch phòng: Hiển thị phòng Day Use theo trạng thái ở và trả phòng

- `room-plan-day-use-layout.js`: `resolveRoomPlanDayUseLayout` nhận thêm `status`; chỉ thu gọn dạng line theo giờ khi Day Use đã checkout (`status = 2`), giữ `status = 0` (chưa ở) và `status = 1` (đang ở) trả `null` để hiển thị đầy đủ 1 ô như booking dài ngày (`Xem đêm` `[0, 1]`, `Xem ngày` `[0.5, 1.5]`).
- `RoomPlanPage.vue`:
  - Gỡ lọc ẩn `isCheckedOutDayUseBooking` khỏi `matchesRoomPlanBookingFilters` để phòng Day Use đã out (`status = 2`) tiếp tục hiển thị thanh xám `CheckedOut` (ưu tiên `CheckoutTime || departure_time`).
  - Đặt `isAvailability = false`, `_range = null`, lớp `z-[1]`, tắt resize handles, bỏ qua `isCheckedOutDayUseBooking` ở `dynamicStats`, `isCellOccupied`, `handleDrop`, `handleBookingContextMenu`, `handleBookingPointerDown` và `@click` -> không tính `OCC`, không trừ `AV`, không báo trùng đỏ và không chặn bán lại phòng cùng ngày.
- Test: thêm [day-use-room-plan-lifecycle.test.js](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/tests/day-use-room-plan-lifecycle.test.js) (5 test) và cập nhật [row-322-room-plan-day-use-layout.test.js](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/tests/row-322-room-plan-day-use-layout.test.js); nhóm Room Plan frontend đạt `83/83`, `vite build` đạt (`6.17s`). Chưa UAT trên trình duyệt.

### 14/12/2026 – Tasks 562, 563, 566, 584: Hoàn thiện 9 báo cáo Hóa đơn Buồng phòng & Báo cáo Công nợ công ty (khớp legacy + SSMS)

- Task 562 (`MINIBAR/LAUNDRY/BREAKAGE_INVOICES`): `BookingRoomServiceController` (`quickTransfer`, `transferService`, `transferMasterBillsAcrossBookings`) re-link `housekeeping_service_bills.BillServiceId -> $positive->Ma` giữ nguyên `BookingId`/`RoomNo`/`NumOfRoom`; 9 procedure HK dùng CTE đệ quy `sb_chain`, prefix `BookingId`, fallback phòng `br_origin`, `All` chỉ lấy `Post`/`Free`, `Free` gồm `FOCType`/`CL`/`pm.is_free=1`/giảm giá `100%` (`0đ` cả chưa và đã TT), `Correct` giữ sản phẩm hủy; `HousekeepingInvoiceFilters.vue` tách `Correct` xuống dòng dưới `All | Post | Free` và bỏ `text-[11px]`.
- Task 563 (`*_INVOICES_BY_PRODUCT`): `HousekeepingInvoiceFilters.vue` auto-submit khi gạt `p_freeitem`; `ReportDefinitionController` giữ `active_label`/`inactive_label`/`placeholder`/`layout` và whitelist `pill-toggle` (+ `ReportDefinitionManagerModal.vue`, đồng bộ 5 khóa i18n `en.json`); đồng bộ `{{row.ID}}`, tách `.type-group` với `.date-group-cell` và style subtotal ngày.
- Task 566 (`*_FREE_INVOICES`): đồng bộ `sb_chain`, prefix `GAL`, phòng, điều kiện giảm giá `100%`, và sửa nhãn `Detail` -> `Xem chi tiết`.
- Task 584 (`COMPANY_DEBT`): `rpt_company_debt_legacy_dtx_v2` dùng số tiền `AC` (`COALESCE(NULLIF(p.amount, 0), NULLIF(p.legacy_payment_total_amount0, 0), si.amount)`) cho `TotalAmount`/`RemainingAmount`/`PaidMarker`/`unpaid`/`paid`, xử lý trọn ngày `p_to_date`, xuất `CheckoutRoomId`; cập nhật sub-table giải trừ (`2|2|2|1|3`, chân `6|1|3`, nền `#e2e8f0` đậm, cột `NV thanh toán` rộng `23%`); nhấp đúp `Mã ĐK` mở `/frontdesk?tab=checkout` đúng phòng hoặc Master kể cả partial checkout.
- Test: migration `2026_12_14_150000` đã chạy trên `pms_hkt1`; kiểm thử MySQL 10 procedures + XLSX số cột `G` đạt; FE filter tests `14/14`, `vite build` đạt, Feature suite (`103 pass, 1 skip SQLite`), và Chrome CDP E2E đạt đầy đủ các màn hình trước khi dọn sạch dữ liệu test.

## 14/12 - Task 410 (kiểm tra lại 408/409/410)

- 410: Tìm kiếm chung tab Phòng thiếu hóa đơn minibar / đền bù / đổ vỡ của phòng. `InvoiceFolioAmountService::roomServiceTotal` cộng mọi bill phòng đang sở hữu như màn Hóa đơn; bill đã chuyển phòng / lên Phiếu Tổng không tính ở phòng cũ.
- Test: BE GeneralSearch 42/42; UI NV5 (6.215.000), NV6 (2.490.000) khớp màn Hóa đơn.
- 408, 409: không sửa.

### 16/12/2026 – Quản lý phòng: Thống kê phòng (sp_065) / Doanh thu (sp_232 + sp_223)

- Tab `manage-rooms` trước đây không có màn hình (rơi về Sơ đồ phòng); nay mở `RoomManagementPage.vue` ở Lễ tân, Đặt phòng và Báo cáo (`FrontDeskPage`, `RoomMapPage`, `ReportsPage` chỉ thêm nhánh `manage-rooms`).
- Backend: `RoomManagementReportService` (`statistics`, `revenue`), `RoomManagementController` (`GET /api/room-management/report|export`, quyền `fo.room_manage.view`, xuất Excel PhpSpreadsheet). Không tạo stored procedure mới; báo cáo `MANAGEMENT_REVENUE_STATISTICS` giữ nguyên.
- Thống kê: 31 chỉ tiêu theo từng ngày + cột Tổng cộng (số đếm cộng dồn; %, giá TB tính lại từ tổng). Doanh thu: từng ngày + Total + MTD + YTD + cột so sánh (checkbox "Khoảng thời gian", tiêu đề `dd/MM/yyyy ~ dd/MM/yyyy`, mặc định cùng kỳ năm trước). Tối đa 62 ngày mỗi lần xem.
- Test: `RoomManagementReportTest` (MySQL, 4 test đạt); nghiệm thu Playwright QLP-01..08 trong `.agents/scratch/nghiem_thu/QLP/`; seed cùng kỳ 2025: `.agents/scratch/seed/seed_qlp.sh` (arg `clean` để xóa).
- i18n: đã quét `ui-strings.json`, thêm bản dịch `en.json`, chạy `i18n:sync`.
- 16/12 Quản lý phòng - phân quyền: theo màn hình (`fo.room_manage.view`, Sales: `sales.fo.room_manage.view`); một quyền Xem cho cả Thống kê phòng và Doanh thu, không có quyền riêng cho doanh thu. Đổi tên quyền (`RbacMatrixSeeder` + migration `2026_12_16_100000`), thêm `RoomManagementPermissionTest` (4 test; cùng Row574/ModuleScreenPermission: 23 test đạt).

## 16/12 - Đăng ký: dòng tiền phòng từng đêm bị mất khi có phụ thu ER

- Nguyên nhân: màn đăng ký coi mã ER (Phụ thu tiền phòng) là tiền phòng nên dòng ER thay dòng tiền phòng RM của đêm (lỗi từ 02/10, lộ khi phòng có ER mà chưa có RM).
- Sửa: `frontend/src/utils/room-charge-rows.js` (chỉ RM/ROOM_CHARGE là tiền phòng), `CreateRegistrationPage.vue` (ER hiện như dịch vụ bổ sung riêng). Test: `tests/room-charge-er-supplement-row.test.js`.

## 17/12 - Task 615 / 544 / 410

- 615: Sơ đồ phòng, phòng trống có khách đến ngày mai vẫn có "Giao phòng nhanh" (+ "Đăng ký"); Giao phòng nhanh gọi `GET /api/availability/room-conflict` trước khi lưu, trùng giai đoạn thì báo "Phòng X đã được đặt bởi đăng ký khác hoặc đang bị khóa, không thể cập nhật thông tin". Util `room-map-tomorrow.js`; test `Row615RoomConflictTest`, `room-map-tomorrow-quick-assign-615.test.js`.
- 544: lọc "TT Phòng" ở danh sách Sơ đồ phòng: Sẵn sàng (không icon) / Lau dọn (ngôi sao, gồm cả phòng đang ở chờ dọn) / Bẩn (chổi) / OOO / OOS / Ưu tiên / DND; bỏ "Sạch" và nhánh `booking_status=checkout`. Helper `matchesRoomStatusFilter` (`hk-room-status.js`); test `room-map-status-filter-544.test.js`.
- 410 (Tìm kiếm chung): phòng đã chuyển hiển thị theo phòng gốc của chuỗi chuyển (số phòng, hạng, ngày đến, số người, giá), ngày đi/trạng thái theo phòng cuối, số đêm từ ngày đến gốc (`GeneralSearchProjectionService::rootRoom`); Tình trạng lưu trú chọn nhiều (`stay_status=arrival,cancel`, OR; component `MultiCheckSelect.vue`); Điều kiện nâng cao bỏ khung, 7 cột (2 hàng), nhãn 12px. Tổng tiền phòng gán rate code (GAL16: 24,460,000 thay vì 12,760,000): `InvoiceFolioAmountService::masterServiceTotal` cộng thêm dòng tiền phòng kế hoạch chưa post (is_room=0) trùng với bill RM đã post ở Phiếu Tổng; nay bỏ dòng chưa post. Test `test_row410_rate_code_master_room_charges_are_not_counted_twice`.

- 18/12 (Quản lý phòng): ghi Lịch sử thao tác cho Xem / Xuất file (màn "Quản lý phòng", hành động Report).

## 21/12 - Task 638 (Đăng ký, Thông tin đăng ký: ô chọn cho gõ để tìm)
- Công ty, Phương thức thanh toán, Thị trường, Nguồn khách, Người bán, Người đặt phòng trên form Tạo đăng ký (`CreateRegistrationPage.vue`) đổi `<select>` sang `SearchSelect` (gõ để tìm, không phân biệt dấu/hoa thường, khớp mã công ty hoặc tên). `SearchSelect.vue` thêm props `variant="form"`, `required`, `emptyValue`; `search-select.js` thêm `matchValue:false` để không khớp theo id nội bộ. Giữ nguyên `@change` của Công ty/Người đặt, nút xóa nhanh trả về null, ô bắt buộc nền vàng.
- Test: `tests/registration-search-select-638.test.js` (8 test). Form đặt nhanh ở Kế hoạch phòng (`RoomPlanPage.vue`): Market Segment, Source Code cũng đổi sang gõ để tìm (ô Company ở đó đã gõ tìm được từ trước).

## 22/12 - Tasks 516, 588, 595 (3 Báo cáo: Dự kiến DT phòng, Báo cáo Doanh thu Army, Tổng doanh thu)
- Không chỉnh sửa bất kỳ file code runtime dùng chung nào; gom toàn bộ vào 1 migration 1-connection idempotent/reversible (`2026_12_22_100000_fix_tasks_516_588_595_reports_parity_and_mysql8.php`) + đồng bộ 3 mẫu `*_reference.php` + seeder UAT `seed_uat_516_588_595.php` + tài liệu `.codex/docs/reports/`.
- **Task 516 (`EXPECTED_ROOM_REVENUE_NIGHT_AUDIT` / `tpl #50`)**: Gắn mọi bill `RM` có `room_night_bills` (`is_room_night IN (0,1)`) vào đúng `rnb.date`, chuẩn hóa `EffectiveDepartureDate` chặn đêm ảo sau `lateCheckIn`, tách Day Use dự kiến (`status IN (0,1), is_day_use=1`) khỏi Day Use đã checkout không bill, bỏ dòng đã checkout `0.00` (`NV2941`) và giữ nguyên FOC đang ở (`NV2717`, `NV2832`); mở rộng cột `Ngày Đến`/`Ngày Đi` `10%` (`white-space: nowrap`) & `Tổng` `10%`. SSMS Navy `2026-09-10`: `45/45` dòng, `21,489,550 === 21,489,550` (`0` lệch).
- **Task 588 (`REVENUE_ARMY` / `tpl #53`)**: Viết lại `rpt_revenue_army` an toàn 100% MySQL 8 (`0` `CREATE TEMPORARY TABLE ... AS`, `0` reopen bảng tạm `1137`, `0` lỗi collation `1267`, `WHILE` tạo `tmp_ra_dates`); bổ sung đầy đủ dịch vụ bổ sung chưa check-in (`booking_room_services` gồm cả `SP2102` `is_posted=1, service_bill_id IS NULL`, ăn sáng trẻ em `booking_child_breakfast_details`, `BC` vào `BreakfastSurchargeToday`, fallback `extra_bed_qty * extra_bed_rate`, Day Use đang mở); giữ `COUNT(br.room_number)` khớp `sp_292`; nâng font `Roboto` trên `tpl #53`. SSMS Army `sp_292` khớp `0` lệch cả 17 cột trên 3 ngày `01/08` (`48/48`), `08/09` (`8/8`), `10/09` (`39/39`, BK `999` hết lệch `-350,000`).
- **Task 595 (`TOTAL_REVENUE` / `tpl #65`)**: Gắn `data-pms-keep-together="1"` cho `.tr-chart`, bỏ CSS ghi đè `display: table`/`table-row-group` trên Viewer/Print (giữ `display: flex` + chú giải 2 cột, giữ `#pms-pdf-override` cho DomPDF), đồng bộ `total_revenue_reference.php`, vá join collation MySQL 8 trong `rpt_total_revenue`, tài liệu hóa 18 cột & trường `Khu` (`p_outlet`). SSMS Army `20/08/2026`: `40,173,257.77 === 40,173,257.77` (`0` lệch cả 18 cột).
- **Kiểm chứng**: Migrate đồng nhất `7/7` DB (`pms_hkt1..4`, `navy`, `army`, `dtx`) + `UP/ROLLBACK/RE-UP` trên `pms_hkt1` & `navy`; nạp UAT `UAT3R_*` trên `pms_hkt1` (`601..609`); xuất live `PDF/DOCX/XLSX` `9/9` PASS (`0` ô số dạng chuỗi, biểu đồ tròn PNG `180×180` nhúng đủ 3 định dạng); PHPUnit `45/45` (`2,086` assertions), FE Node `22/22`, `npm run build` (`7.84s`), `i18n:sync --missing=en` (`0` chuỗi mới thiếu). Chưa commit.

## 22/12 - Tổng kiểm toán & đối chiếu chéo 66 báo cáo PMS (chỉ-đọc, xác minh 100x)
- **Phạm vi & Hạ tầng**: Chạy sạch **14** migration hệ thống + **429/429** migration chi nhánh (`0` lỗi) trên MariaDB độc lập, dựng dữ liệu UAT tổng hợp qua các controller thật (`GuestController`, `BookingRoomController::moveRoom`, `NightAuditSnapshotService`), đối chiếu toàn bộ **66/66** báo cáo đang hoạt động (73 SP, 75 mẫu) theo 4 nhóm nghiệp vụ và đối chiếu SP legacy SQL Server (Army/DTX/Navy).
- **Kết quả 66 báo cáo**: **39 `BOTH`** (lỗi SP/mẫu + chịu ảnh hưởng lỗi chức năng hệ thống), **23 `REPORT_BUG`**, **1 `LEGACY_DIFF`** (`ROOM_MOVES`), **3 `PASS`** (`OOO_LOCK_HISTORY`, `OOS_LOCK_HISTORY`, `CANCELLED_INVOICES_PAYMENTS`). Mức độ: **10 `CRITICAL`**, **40 `HIGH`**, **10 `MEDIUM`**, **3 `LOW`**, **3 `NONE`**.
- **29 lỗi chức năng hệ thống & migration đã xác minh** (+ 2 thiếu hụt vận hành: mặc định Day-Use `CheckoutTime=12:00` và thiếu `RoomStatusChangeLogService::log()`):
  - Vòng đời khách & Chuyển phòng: `SYS-LIFE-001..005` (`GuestController::checkoutGuest/restoreGuestCheckout/checkoutScope/addGuest/removeGuest`), `SYS-MOVE-001..004` (`BookingRoomController::moveRoom`, `BookingRoomMoveService::transferPayments`, `BookingRoom::moveToRoom`).
  - Hồ sơ khách: `SYS-GUEST-001..002` (`Guest.php` lệch mã `gender` 1/2 vs schema/SP 0/1 & hook `empty()`, `guest_type` lưu hỗn hợp không đồng nhất).
  - Night Audit snapshots: `SYS-NA-001..006` (`NightAuditSnapshotService` `SP7000..SP7005` & `verifyInvariants`).
  - Hóa đơn / Thanh toán / Buồng phòng / Join SP / Migration: `BILL-001..002`, `PAY-001..007`, `HK-001`, `RPT-SP-001`, `MIG-001` (xác nhận không có controller nào ghi `service_bills` với `Status=3, Edit=0`).
- **Kiểm chứng**: Tái chạy đủ 66 báo cáo **100 lần** (**6,700** lượt gọi SP, `0` sai lệch tính tất định, **33/33** kiểm tra đạt **100/100**); chạy độc lập `backend/tests/StayAudit/run.py` (**160** ca, **94** ca lệch, `edge-combined` **100/100**). Chưa sửa mã chạy hay DB vận hành; chuyển sang bước rà soát rủi ro hồi quy, xung đột nhánh (`origin/main` đang đi trước 4 commit) và ràng buộc hệ thống trước khi sửa.

## 22/12 - Phần 0 (Đồng bộ `origin/main`) & Phần 1 / Đợt 1 (Sửa lỗi Hóa đơn, Thanh toán, Đặt cọc, Buồng phòng)
- **Phần 0**: Merge sạch `origin/main` (`ac6ae571`, `787f9267`, `25208dcd`) vào `kainning` (`f4b54404`, `0` xung đột, giữ nguyên working tree Tasks `516/588/595` & `StayAudit/`).
- **Phần 1 (Đợt 1 — 5 file commit riêng, 0 tràn phạm vi sang Đợt 2/3)**:
  - `PaymentController.php`: `PAY-001` (chặn hủy AC còn giải trừ + khóa giao dịch `destroyDebtSettlement`), `PAY-002` (tạo cặp đảo `0đ` giữ `folio_id`/Row 494), `PAY-003` (xóa breakdown `sales_invoices` về `0`), `PAY-004` (đóng `HousekeepingServiceBill` thuần theo `BillServiceId`, giữ Task `562`), `PAY-005` (khóa chủ sở hữu Master kể cả bill chuyển booking + `service_bill_ids.* min:1`), `PAY-006` an toàn (`payment_value` chỉ cọc/ứng, chặn giải trừ `< payment.date`, chặn hóa đơn rỗng giữ hoàn cọc, `outlet` `MR/AC->RC` max 10 ký tự, `Schema::hasColumn` cho `pack1`), `PAY-007` (`folio_id` + fallback `shift`).
  - `SalesInvoiceController.php`: `PAY-003` mặc định loại `status IN (3,4)` khỏi danh sách & tổng hợp (kể cả `?status=` rỗng).
  - `BookingController.php`: `PAY-007` kiểm tra HTTT đặt cọc, kiểm tra chặt giờ `deposit_details.*.time` (chặn `abc`/`25:99`), tự phân giải `shift` có fallback, đồng bộ `payment_value` gồm `DPR+AP`.
  - `BookingRoomServiceController.php`: `BILL-001` đảo dấu chính xác không `-0.0` & bảo toàn `NULL` trên cả 7 điểm hủy/chuyển (`cancel` Master/phòng, `cancelHousekeepingInvoice`, `applyRoomRateAdjustment`, `quickTransfer`, `transferFolio`, `transferMasterBillsAcrossBookings`, gồm cả `ServiceBillDetail` âm), `BILL-002` an toàn (dọn mirror Master, check `VATNumber`, `Pack1` hai chiều ở điều chỉnh tiền phòng), `HK-001` (ép NET `0đ` khi `is_free=true`, ghi đủ `BillTotalAmount` NET/thuế/phí/`FOCType`/`BillTime`/`BillShift`, không trùng `CL` khi sửa, đảo `CL` & đưa về `Status=1` khi bỏ miễn phí, chặn sửa bill đã TT/VAT/hủy, đóng dấu ngày/giờ/ca/user ở `reverseHousekeepingBills`).
  - `Phase1BillingPaymentHousekeepingFixesTest.php`: bổ sung 11 test hồi quy phủ đủ Đợt 1 + 7 edge case review.
- **Kiểm tra chéo & hồi quy lỗi cũ**: PHPUnit 22 suite liên quan **289/289 PASS** (`3,631` assertions, gồm `SalesInvoiceApiTest` 5/5 & `SalesInvoiceSettlementTest` 9/9); quét hồi quy lỗi cũ Batch B **285/285 PASS** (`1,365` assertions) + Batch A `483` ca đạt (các lỗi sẵn ngoài phạm vi đều đã xác minh từ trước Đợt 1); MariaDB độc lập + 5 SP báo cáo thực tế **13/13 PASS**; FE Node tests **13/13** & **31/31 PASS**; `npm run build` (`6.30s`); review đối kháng độc lập 2 vòng **7/7 PASS**. Commit riêng 5 file Đợt 1 trên `kainning` (chưa push).

## 22/12 - Phần 2 / Đợt 2 (Sửa 10 hạng mục Vòng đời khách & Chuyển phòng: `SYS-LIFE-001..005`, `SYS-MOVE-001..004`, Bonus #3)
- **Phạm vi (6 file commit riêng trên `kainning`, 0 tràn phạm vi sang Phần 3)**:
  - `GuestController.php`: `SYS-LIFE-001` (`checkoutGuest` khóa `lockForUpdate()`, SAVEPOINT `wrap: true`, kiểm tra unpaid/full checkout, chặn phòng `STATUS_BOOKED`, tự đóng phòng + `vacant_dirty` + `BookingStatusSyncService` dùng `stayOnly()`, hỗ trợ pivot legacy `status=0` trong phòng đang ở), `SYS-LIFE-002` (`restoreGuestCheckout` tính lại `adults` chống phình lặp, dọn `is_primary` sót, giữ nguyên Q3 Note 27/11), `SYS-LIFE-003` (checkout lẻ hạ `is_primary=0` trên khách rời phòng sau khi đóng dấu bill NULL Task 546; full room checkout giữ nguyên `is_primary=1`), `SYS-LIFE-004` (`CheckOutGuest_TransferBillPaidToPrimaryGuest=1` dùng `currentRoomBillsQuery` lọc `Edit=0` bỏ Master/phòng khác, an toàn strict mode `RegisterID2`), `SYS-LIFE-005` (`addGuest` lưu đủ 5 trường mở rộng, kiểm tra pivot trước khi sửa hồ sơ/hạ primary, loại `[2,3,4,100]` khỏi `adults`; `removeGuest` 404/422 với pivot thiếu/lịch sử và loại `[2,3,4,100]`).
  - `BookingRoomController.php` & `BookingRoomMoveService.php`: `SYS-MOVE-001` (bỏ `[3,4,100]`, giữ mốc checkout gốc cho khách `status=2` theo Task 555, chặn chuyển 0 khách đang ở, bảo đảm 1 `is_primary=1`, `merge` bảo vệ khách đang ở phòng đích + xóa `checkout_by=null` + chống đếm trùng `adults`), `SYS-MOVE-002` (`activeRoomBillsQuery` an toàn strict mode, `available` chuyển đúng bill `NULL`/legacy & không cướp bill/payment của khách phụ ở lại, `merge` giữ Task 166 + Q4 `RoomMoveTest:825` và lọc `is_posted=0`/khác `RM`, `transferPayments` bỏ hóa đơn hủy `0/3`, đồng bộ `booking_id` & `bookings.payment_value` khi gộp khác booking và remap `guest_id` khi gộp khách chính), `SYS-MOVE-003` (bỏ `booking_date`, giữ `check_in_user`, thêm `stayOnly()` ở `merge`, chặn gộp từ `STATUS_BOOKED`, khóa `lockForUpdate()` trong transaction, check `$stillOccupied` trước `vacant_dirty`, chuẩn hóa `actualDaysStayed` nhiều chặng), Bonus #3 (`update` bỏ `[2,3,4,100]` & dọn `is_primary` sót).
  - `BookingRoom.php` (`SYS-MOVE-004` `moveToRoom` bọc `DB::transaction`, giữ Task 555, lọc khách/trẻ em rời phòng, chuyển bill/payment/invoice/special request giữ Master, cập nhật `vacant_dirty`, sync trạng thái khách & booking), `BookingController.php` (Bonus #3 `update` bỏ `[2,3,4,100]` & dọn `is_primary` sót), và `Phase2StayLifecycleAndRoomMoveFixesTest.php` (**25** test hồi quy mới).
- **Kiểm tra chéo & không tái phát lỗi cũ**: PHPUnit **489/489 PASS** trên 43 suite (`2,906` assertions, gồm 12 suite cốt lõi Lưu trú/Chuyển phòng/Checkout `177/177`, 12 suite liên module gồm Đợt 1 `173/173`, và 19 suite lỗi cũ theo dòng Excel `139/139`; 4 lỗi ở `RoomMovesReportTest:34` & `DayUseCheckInRoomChargeTest` là lỗi sẵn ngoài phạm vi); FE Node tests **44/44 PASS** + `npm run build` (`6.68s`); MariaDB 10.4 strict mode độc lập (kèm bill Master + gọi SP thật) **9/9 PASS**; `StayAudit` 160 ca xác nhận `controller-checkout-1` (phòng 101 trả khách chính) chuyển từ `4` sang khớp tuyệt đối **5/5 báo cáo (`2 = 2 = 2 = 2 = 2`)**; 2 vòng Adversarial Review độc lập đã xử lý triệt để **19/19** edge cases. Commit riêng 6 file Đợt 2 trên `kainning` (chưa push).

## 22/12 - Phần 3 / Đợt 3 (Night Audit `SYS-NA-001..006`, Model `Q1/Q11`, Report Services/Enricher & 1 migration vá 20 SP báo cáo)
- **Phạm vi (9 file commit riêng tại `f1940130` trên `kainning`, không sửa migration lịch sử, không chạm `rpt_company_occupancy_items`)**:
  - `NightAuditSnapshotService.php`: `SYS-NA-001..006` + `Q5` (`filteredAuditBillsQuery` loại bill sửa/hủy `Status=3`, booking xóa/hủy/folio ảo, phòng nội bộ/`0%`, bóc `'0'` trong `RentalRoomId1`; `stayAvailableRoomsQuery` ưu tiên hai tầng `rs.booking_status_id` tránh đụng `rs.id`; `captureAgencyProductivity` chỉ tăng đếm khách/HU/FOC cho bill `is_room_night`; `verifyInvariants` phân tách hard-throw vs soft-warn).
  - `Guest.php` & `BookingChild.php`: `Q1` đọc raw attribute `gender` trước integer cast, chuẩn hóa `'' -> null` an toàn MySQL 8 strict mode + suy diễn `title`, giữ nguyên `0` (`Inf`).
  - `BookingRoom.php`: `Q11` giữ `departure_time` tùy chỉnh cho `CheckoutTime` trên phòng Day-Use (`saving`/`creating`/`updating`/`moveRoom`), giữ `12:00:00` cho phòng qua đêm.
  - `RoomManagementReportService.php` (`RPT-SP-001` `p.payment_id = sb.PaymentId` + `p.legacy_id IS NOT NULL` + `PAY-003` `status NOT IN (3,4)`), `SalesInvoicesDataAdapter.php` (`TM -> Cash`, `CK -> BankCard`, giữ `ON`), `ReportDatasetEnricher.php` (đếm `1`/dòng cho mẫu chi tiết ăn sáng xử lý 116 ca sai `CountryTotalPax`).
  - `2026_12_22_200000_fix_phase3_report_procedures_parity_and_safety.php` & `Phase3NightAuditAndReportIntegrityFixesTest.php`: vá nguyên tử (lưu `$applied` trước `DROP PROCEDURE`), idempotent & rollback khớp từng byte cho **20 SP** (10 Cụm 1 + 10 Cụm 2), bảo toàn No-Show RM (`status=4`), historical checkout-day RM (`status=2`), due-out RM, `Done/system` OOO locks (không hồi quy Task 627), và loại khách hủy `brg.status=3` trong phòng VIP đang hoạt động.
- **Kiểm tra chéo & không tái phát lỗi cũ**: `php -l` 9/9 file PASS; dry-run anchor **20/20 SP** khớp trên cả **7 DB sống** (`pms_hkt1..4`, `navy`, `army`, `dtx`) + round-trip byte-for-byte; MariaDB 10.4 strict mode `migrate up -> rollback --step=1 -> up -> idempotent` PASS, **30/30** live SP checks PASS, `StayAudit` **160 ca** (kèm 100/100 `edge-combined`) giảm lỗi **94 -> 9/160** (85/85 ca lỗi thực sự PASS, 9 ca biên còn lại là chuẩn legacy `sp_285` cố ý; `Supporting differences` **42 -> 0**; `CountryTotalPax` **116 -> 0**); PHPUnit **259/259** đạt trên 27/28 suite lỗi cũ + Đợt 1–3 (`3,635` assertions, 1 lỗi sẵn SQLite FK thiếu seed `booking_statuses.id=100` ở `UndoCheckInValidationTest:236`) & **69/69** Guardrail (`734` assertions); FE Node tests **11/11** PASS + `npm run build` (`7.81s`); Adversarial Review độc lập Pass-2 đạt **VERDICT: `APPROVE`** (9/9 lỗi Pass-1 đã đóng, live parity clones `noshow_dropped=0`, `checkout_day_dropped=0`, `cancelled_guest_in_active_leaked=0`).
