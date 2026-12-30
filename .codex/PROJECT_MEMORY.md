# Project Memory — PMS

- 2026-12-30 (Sửa đợt 1 + 3 kiểm toán 69 báo cáo: `DAILY_FRONTDESK` `1055`, footer `%OCC` có trọng số `tpl #95/#97`, `RTS` lọc `is_internal=0`, bỏ phụ thuộc `/*comment*/` ở `ReportProcedurePatch`, map lỗi `1406`/`1264` → `InvalidArgumentException`) — [`ReportProcedurePatch.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Support/ReportProcedurePatch.php), [`ReportDatasetEnricher.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/Reports/ReportDatasetEnricher.php), [`ReportDataExecutorService.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/Reports/ReportDataExecutorService.php), [`2026_12_30_220000_fix_daily_frontdesk_and_occ_footers.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_30_220000_fix_daily_frontdesk_and_occ_footers.php).
  - **Trạng thái hiện tại (Current Status)**: Kiểm chứng trên bản sao sạch **`pms_hkt1_qa_1459_verify`** nạp từ `pms_HKT1_backup_2026_12_30_14_59_18.sql` (`472 → 491` migrations, `UP → ROLLBACK --step=5 → RE-UP` đều `exit=0`; đã sửa `220000` sang tra template theo mã `report` thay cho ID cứng `95/97` vì trên `pms_hkt1` là `81/83`, và **đã migrate `220000` lên `pms_hkt1`** `107.38ms`). Live `/browser` (`http://localhost:5173/reports`): **`HKT1` `3/3 PASS`** (`DAILY_FRONTDESK` HTTP `200`, `tpl #81/#83` hết trống `%OCC` → `0.00%`); **`HKT1_QA_1459_VERIFY` (id=26, dữ liệu backup `14:59:18`) `8/8 PASS`, `0` lỗi API 4xx/5xx** (`RF #95`: `10.46% / 9.86%`; `RUS #97`: `9.74%`; `CO`: `9/9` công ty `GQ==GN=479`, `226,739,983`; `ST #74`: `214,519,983`; `RTS`: `53 / 47,880,000` sạch prefix; `SS`: `31` dòng sạch stale checkout; `IG`: `32 + 21 = 53` phòng / `107` khách). `verify_after_fixes`: **`19/19 PASS`**; Track 1 Oracle (`30/08..10/09`): `CO=COD=RTS=RF=ST=230` đêm / `200,089,983`, `GQ=GN=452` (`0` triệt tiêu `CO`), `RF.Avail==RTS.Avail` `12/12` ngày; Track 5 config: **`18/19 PASS`** (`ST` `BreakfastRateLon` `180k→360k` ngày tương lai `11..15/09` giảm đúng `-20,340,000`); Track 6 PBT: **`21/21 PASS`**, fuzzing `414` lượt (`0` SQLi/`NaN`, `63` lỗi `1406` + `4` lỗi `1264` trả thông báo tiếng Việt thân thiện, còn `2` lỗi `sqli` vào tham số ngày `varchar` trả `1411`/generic); PHPUnit (`DailyFrontdeskReportTest|RoomForecastReportTest|ThreeReportsParityTest|InhouseGuestsReportTest`): **`15/16 passed`, `1` skipped, `149` assertions**; `php -l` sạch `4/4` file. Chưa commit.
  - **Thay đổi chính (Recent Changes)**:
    - `ReportProcedurePatch.php`: thêm fallback regex chịu comment `/*...*/` bị strip bởi backup (vẫn ép khớp duy nhất `count === 1`), gỡ deploy blocker của `2026_12_30_200000` và `2026_12_30_210000` mà không sửa migration cũ.
    - `2026_12_30_220000_fix_daily_frontdesk_and_occ_footers.php`: thêm `fr.arrival_date` vào `GROUP BY` của `rpt_daily_frontdesk` (hết crash `1055`, khớp `13/13` ngày `CI==RF.ArrRooms`, `CO==RF.DepRooms`); lọc `COALESCE(r.is_internal,0)=0` trên cả 3 nhánh `posted`/`planned`/`fallback_rate` của `rpt_room_type_statistics` (chặn rò rỉ `+9,999,991` trong PBT); đổi `tpl #95` → `forecast_totals.PercentOccupancy(1)` (`10.46%` / `9.86%`) và `tpl #97` → `room_usage_totals.OccupancyRate` (`9.74%`) — trước đó 2 ô footer này render **rỗng** vì `buildListAggregates()` không tính `avg`.
    - `ReportDatasetEnricher.php`: thêm `enrichRoomUsageTotals()` tính `SUM(OccRooms)*100/SUM(AvailableRooms)`.
    - `ReportDataExecutorService.php`: bắt MySQL `1406` (`"Tham số báo cáo vượt quá độ dài cho phép."`) và `1264` (`"Tham số báo cáo nằm ngoài giới hạn số cho phép."`) ném `InvalidArgumentException`.
  - **Chưa sửa / chờ chốt nghiệp vụ (Known Risks)**: Phòng `1601` (hạng `NB / NOIBO`, `is_internal=0`, `0` booking/lock) chờ xác nhận đổi `is_internal=1`; `CO` vs `RF` khi `BF=0` ngày `system_date` (`11/09`: `RF0=10,750,000` trừ `27×180k` vs `CO0=15,250,000` chỉ trừ `rnb_bf=360k`); `RTS`/`ST` `Occ=0` khi có `service_bills` nhưng thiếu `rnb`; `pms_hkt1` hiện đang trống (`0 bookings/br/sb`, `migs=476`) — chưa ghi đè; live `/browser` & legacy `hotel.hktsolution.vn` **UNVERIFIED** (subagent `e3729400` chạm `429 RESOURCE_EXHAUSTED`); backup vẫn chứa `DEFINER=admin@localhost`; `18` key `hotel_configs` còn thiếu dòng gốc. Chưa commit.

- 2026-12-30 (Đồng bộ toàn bộ thông số cấu hình báo cáo: `AverageRoomRateIncludedOthersRoomRevenue`, `Revenue`, `BreakfastRateLon/Child`, `Booking_BFChildSetServiceId`, `operationdate`) — [`2026_12_30_210000_fix_report_config_consistency.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_30_210000_fix_report_config_consistency.php), [`SystemConfigurationSeeder.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/seeders/SystemConfigurationSeeder.php).
  - **Trạng thái hiện tại (Current Status)**: Migration `2026_12_30_210000` đã qua `UP → IDEM → DOWN → RE-UP` byte-exact MD5 across `7` SP trên `pms_hkt1_qa_20261230` và đã migrate lên `pms_hkt1` (`154.05ms`). Kiểm chứng live `pms_hkt1` (`verify_live_hkt1_config_parity.php`): **`11/11 PASS (FAIL=0)`**; full pipeline `R656/R657/R658`: **`FAIL=0`**; Sweep **69/69 PASS**; empty-`<tbody>` **0/93** (`0` render-drop); PBT `seed=2026123099` **53/53 PASS**; PHPUnit nhóm parity/config **34/36 pass** (`1` skip, `1` lỗi cũ SQLite mock `FrontdeskReconciliationTest::test_transfer_keeps_original_arrival_and_final_departure` thiếu `br.children_qty`). Chưa commit.
  - **Thay đổi chính (Recent Changes)**:
    - Chuẩn hóa parse boolean `AverageRoomRateIncludedOthersRoomRevenue` trong `rpt_company_occupancy`, `rpt_company_occupancy_detail`, `rpt_company_occupancy_items` về whitelist `IN ('1','true','yes')` (khớp `RTS`, `DS`, `RF`, `ST`, PHP services — hết lệch `ON|OFF|OFF` với `"on"`, `"off"`, `""`).
    - Cổng hóa `EB`/`ER` theo `hotel_configs.Revenue` trên `RoomRevenue`/`Revenue`/`TotalByDate`/`ActualADR` của `CO`/`COD`/`CO_ITEMS` (giữ nguyên cột `ExtraBedRevenue`/`ExtraRollawayRevenue` và `TotalRevenue`; khi `Revenue='RM'` khớp `CO=COD=RF=RTS=48,120,000 / ADR=844,211` trên `pms_hkt1` và `57,220,000 / ADR=866,970` trên QA).
    - Đồng bộ ưu tiên `COALESCE(hotel_configs.BreakfastRateLon/Child, hotel_settings.breakfast_*_rate, 0)` cho `rpt_starlet_room_forecast` (`#68`) và `rpt_expected_breakfast_1` (`#38`, khớp `RF #60`; `pms_hkt1` `EB1`: `180k → 360k` nhân đôi chính xác `30,960,000 → 61,920,000`).
    - Đồng bộ `hotel_settings.booking_bf_child_set_service_id` từ `'BF_CHILD'` → `'BD'` (cả `SystemConfigurationSeeder.php` và migration khi `'BF_CHILD'` không có trong `hotel_services` còn `'BD'` có), thêm fallback sang `hotel_settings` cho `rpt_expected_breakfast_1/2`.
    - Bổ sung clamp `operationdate` cho `rpt_starlet_room_forecast` (`#68`) và `rpt_room_type_statistics` (`#70`, cả `dates`, `snap_dates`, `snap_rows`; khoảng trước `operationdate` trả `0` dòng sạch).
  - **Chủ đích giữ nguyên**: `CompanyOccupancyDataAdapter::summary_average_revenue` giữ chia `$totalRevenue` (trung bình tổng doanh thu khác `summary_actual_adr`); `rpt_starlet_room_forecast` giữ không dự phóng `EB` chưa post (khớp `sp_283` legacy); `FrmOOO_DefineLockByTime` ngày quá khứ tiếp tục giữ nguyên snapshot `night_audit_*_snapshots`.
  - **Rủi ro / lưu ý**: `pms_hkt2..4` chưa chạy các migration `2026_12_30_*`. Giữ nguyên file của phiên khác (`2026_12_30_190000_fix_company_occupancy_guest_qty_per_night.php`). Chưa commit.

- 2026-12-30 (Sửa 3 task mới `R656`, `R657`, `R658` từ `DANH SÁCH BẢNG TRONG HỆ THỐNG (1).xlsx`) — [`2026_12_30_200000_fix_r656_r657_r658_reports.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_30_200000_fix_r656_r657_r658_reports.php), [`room_type_statistics_reference.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/room_type_statistics_reference.php), [`inhouse_guests_reference.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/inhouse_guests_reference.php).
  - **Trạng thái hiện tại (Current Status)**: Migration `2026_12_30_200000` đã qua round-trip `UP → IDEM → DOWN → RE-UP` byte-exact MD5 trên `pms_hkt1_qa_20261230` (kèm backup `template_versions` cho `tpl #18` và `tpl #94`) và đã migrate lên `pms_hkt1` (`73.27ms`). Full pipeline (`ReportDataExecutorService → TemplateRendererService → XLSX/PDF`): **`FAIL=0`**. Sweep **69/69 PASS** (`0` error/warn/render-drop); empty-`<tbody>` **0/93**; PBT `seed=2026123099` **53/53 PASS**; Fuzzing `552` lượt (không lỗi mới). `recording_10.mp4` xác nhận UI thực tế `#14` (`25 dòng · 15 cột`) và `#70` (`p_group_day=0`: `9 dòng`; `p_group_day=1`: `18 dòng`, header `Ngày: 07/09/2026`, tên sạch không tiền tố ngày) trước khi browser subagent chạm giới hạn quota `429 RESOURCE_EXHAUSTED` (phần `#18` nhiều ngày đã kiểm bằng full pipeline HTML/XLSX/PDF). Chưa commit.
  - **Thay đổi chính (Recent Changes)**:
    - `R656` (`#14 SUPPLEMENTARY_SERVICES`, `rpt_supplementary_services`): loại dòng dịch vụ có `DATE(service_date) >= DATE(COALESCE(br.CheckoutDate, br.departure_date))` ở cả 2 nhánh `booking_room_services` và `booking_child_breakfast_details`, giữ day-use (`arrival = checkout` và `is_day_use = 1` và `service_date = arrival`) và giữ dịch vụ `is_posted = 1` của phòng chuyển `status = 100`. Trên `pms_hkt1` (`01/09..10/09`): `27 → 25` dòng (rớt `BCBD-25/26` của `GAL26/508` checkout `05/09`, giữ `BCBD-24` ngày `04/09`). Trên `pms_hkt1_qa_20261230`: `30 → 28` dòng; bộ synthetic (`EP/BD` checkout `14/09`, `CheckoutDate IS NULL`, day-use `14/09`): `PASS` toàn bộ.
    - `R657` (`#70 ROOM_TYPE_STATISTICS`, `rpt_room_type_statistics` + `tpl #94`): tách cột `DateGroup` (`RoomType` không ghép `dd/mm/yyyy · `), thêm group header `Ngày: {{row.DateGroup}}` và dòng tổng ngày `Tổng:` (`DayADR`, `DayShare`, `DayOccupancy`) bật/tắt theo `parameters.p_group_day`; loại phòng nội bộ `COALESCE(r.is_internal,0)=0` và sort `COALESCE(orders, 2147483647)`; đọc `inventory`/`ooo`/`room_available` từ `night_audit_room_type_snapshots` cho ngày `< business_day` có snapshot (giữ cả hạng phòng chỉ còn trong snapshot). `07–08/09`: `07/09` (`180/2/178/32/859,375/27,500,000/100.00%/17.98%`), `08/09` (`180/1/179/18/962,778/17,330,000/100.00%/10.06%`), tổng kỳ (`360/3/357/50/896,600/44,830,000/100.00%/14.01%`). Giữ `ROUND` trên `ADR`/`TotalADR`.
    - `R658` (`#18 INHOUSE_GUESTS`, `rpt_inhouse_guests` + `tpl #18`): thêm `DayRoomCount` (1 cho dòng đầu mỗi cặp `(StayDate, RentalRoomId)`), đổi `TotalRoom` và `NationalityRoomCount` sang `COUNT(DISTINCT StayDate, RentalRoomId)`, thêm dòng `Tổng ngày ({{row.StayDateGroup}})` ở `data-group-level="0"`, đổi cả footer chính và footer bảng quốc tịch sang `{{aggregate.rows.sum.DayRoomCount}}`. `07–08/09` (`4/4` tổ hợp `view_agency × show_booking`): `07/09` = `32` phòng / `65` khách, `08/09` = `18` phòng / `36` khách, tổng = **`50` phòng / `101` khách** (khớp `#70` `Phòng Chiếm Dụng = 50`; lưu ý phòng `205 / G0000128` ngày `07/09` có 2 quốc tịch `Vietnam` + `United States` nên tổng từng dòng quốc tịch là `51` nhưng distinct `(ngày, phòng)` là `50`).
  - **Rủi ro / lưu ý (Known Risks)**: Giữ nguyên chuỗi `-Room Revene = RM` trong `tpl #94` để bảo vệ test cũ `FrontdeskReconciliationTest::test_room_type_designer_and_print_use_the_same_fields`. Pre-existing PHPUnit failures không liên quan: `SupplementaryServicesReportTest` (2 test kiểm `"500.000"` dấu chấm), `FrontdeskReconciliationTest::test_transfer_keeps_original_arrival_and_final_departure` (SQLite mock thiếu `br.children_qty`). `pms_hkt2..4` chưa chạy các migration `2026_12_30_*`. Giữ nguyên file của phiên khác (`2026_12_30_190000_fix_company_occupancy_guest_qty_per_night.php`). Chưa commit.

- 2026-12-30 (Sửa đợt lỗi kiểm toán 69 báo cáo: `REVENUE_ARMY` rỗng `<tbody>`, guard nội bộ, hiệu năng `IR`, `MRS`/`RTS`, metadata `tpl #95–#97`, UX FE) — [`2026_12_30_180000_fix_audit_sp_guards_mrs_rts_and_inhouse_perf.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_30_180000_fix_audit_sp_guards_mrs_rts_and_inhouse_perf.php), [`2026_12_30_181000_fix_revenue_army_tbody_paid_debt_th_and_template_sources.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_30_181000_fix_revenue_army_tbody_paid_debt_th_and_template_sources.php), [`ReportDataExecutorService.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/Reports/ReportDataExecutorService.php), [`paid_company_debts_reference.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/paid_company_debts_reference.php), và 7 file FE (`MainLayout.vue`, `ReportHeaderMenuTree.vue`, `ReportsPage.vue`, `ToastContainer.vue`, `HousekeepingInvoiceFilters.vue`, `SingleDatePicker.vue`, `ReportDateRangePicker.vue`).
  - **Trạng thái hiện tại (Current Status)**: Cả 2 migration `180000` (`176.65ms`) và `181000` (`16.16ms`) đã chạy trên `pms_hkt1` (round-trip `IDEM UP` & `DOWN` byte-exact MD5 PASS `11/11` SP). Sweep **69/69 PASS** (`0` error/warn/render-drop); empty-`<tbody>` scan **0/93**; PBT `seed=2026123099` **53/53 PASS**; Fuzzing `552` lượt (`0` SQLi/`NaN`, `#04` hết chậm 3 năm, `#61/#70` trả đúng thông báo `SQLSTATE 45000`); PHPUnit **52/64 pass** (`11` skip, `1` fail cũ `UnpaidServiceBillsReportTest` kiểm dấu `.`); `npm run build` (**5.74s**); live `/browser` **`8/8 PASS`** (`0` console/4xx-5xx). Giữ nguyên toàn bộ thay đổi uncommitted của phiên khác (`2026_12_30_170000_*`, `CompanyOccupancy*Adapter.php`, `company_occupancy_reference.php`, `2026_12_30_180000_reapply_mysql8_fixes_for_starlet_and_daily_summary.php`). Chưa commit.
  - **Chủ đích giữ nguyên (chờ chốt nghiệp vụ)**: `#13 NO_SHOW` giữ `4×` `G0000116` (`2026_12_29_190000`), `#68 STARLET` giữ `-1,550,000` (`sp_283`), `#45 USB` vs `SRD/TR` HK `5/8` vs `5/10` (`service_bill_details`), `#64 NAT` giữ `status IN (0,1,2)` (`2026_12_28_100000/140000`), `RF/SF` `04–05/09` snapshot cũ (`06–07/09` đã tách OOO/OOS đúng).
  - **Rủi ro đã biết (Known Risks)**: Trùng prefix timestamp `2026_12_30_180000_*` giữa 2 file migration khác tên (chạy độc lập bình thường, lưu ý thứ tự khi migrate môi trường mới). `pms_hkt2..4` chưa chạy các migration `2026_12_30_*`. Typo nhỏ ở footer `#70`: `"-Room Revene = RM"`. Chưa commit.

- 2026-12-30 (Loại trừ đêm phòng `HU` khỏi cột 6 `Giá Phòng Trung Bình` — `COMPANY_OCCUPANCY` & `COMPANY_OCCUPANCY_DETAIL`) — [`2026_12_30_170000_exclude_hu_from_company_occupancy_actual_adr.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_30_170000_exclude_hu_from_company_occupancy_actual_adr.php), [`CompanyOccupancyDataAdapter.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/Reports/CompanyOccupancyDataAdapter.php), [`CompanyOccupancyDetailDataAdapter.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/Reports/CompanyOccupancyDetailDataAdapter.php), [`company_occupancy_reference.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/company_occupancy_reference.php).
  - **Trạng thái hiện tại (Current Status)**: Migration đã qua round-trip `UP → IDEM → DOWN → RE-UP` byte-exact trên `pms_hkt1_qa_20261230` và đã migrate lên `pms_hkt1` (`161.08ms`). Đổi công thức `ActualADR` / `AverageRate` sang `TotalByDate / (RoomNight - HuRoomNights)` (trả `0` khi `<= 0`) và cập nhật Note 6 `templates #60` thành `8 / (4 - HU)` (kèm backup `template_versions`). Chưa commit.
  - **Kết quả kiểm chứng**:
    - `pms_hkt1_qa_20261230`: **14/14 PASS (`fails=0`)** — `09/09` (`HU=1`): `CO=COD=RF=856,923` (`CTY0001 ActualADR=944,000`, `RackADR=1,180,000` giữ nguyên); `10/09` (`HU=0`): `835,833`; `30/08..15/09` (`RN=272, HU=1`): `CO=COD=853,173` (khớp luôn `RTS TotalADR`); biên `RN=HU=2 → 0` không chia 0.
    - `pms_hkt1`: `10/09` (`796,667`), `09/09` (`727,143`), `08/09` (`962,778`) — khớp `CO=COD=RF`; `tpl#60` Note 6 = `8 / (4 - HU)`.
    - PHPUnit: `ThreeReportsParityTest|TcBcLt11AuditFixTest|TcBcLt11ReportTest|TcBcLt01And04ParityReportTest` **34/35 pass (1 skip, 284 assertions)**; MySQL QA `RoomForecastRevenueConfigTest|ThreeReportsParityTest` **4/5 pass (1 skip, 22 assertions)**.
  - **Rủi ro / lưu ý**: Giữ nguyên chưa sửa `SALESPERSON_REVENUE_*` (`#58/#59`), `SalespersonRevenueDataAdapter.php`, `ReportExportService.php` (báo cáo riêng). `pms_hkt2..4` chưa chạy `2026_12_30_170000`.

- 2026-12-30 (Phương án A — Đồng bộ live `AverageRoomRateIncludedOthersRoomRevenue` trong `rpt_company_occupancy` & `rpt_company_occupancy_items`) — [`2026_12_30_160000_use_live_avg_include_other_in_company_occupancy.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_30_160000_use_live_avg_include_other_in_company_occupancy.php).
  - **Trạng thái hiện tại (Current Status)**: Migration đã qua round-trip `UP → IDEM → DOWN → RE-UP` byte-exact MD5 trên `pms_hkt1_qa_20261230` (`CO=8cc6d3e4...`, `ITEMS=b86b85af...`) và đã migrate lên `pms_hkt1` (`34.29ms`). Giữ nguyên mẫu số `room_available` snapshot (`07/09 = 178`), giữ đọc bill thực tế live (sửa bill quá khứ cập nhật ngay), giữ nguyên `rpt_starlet_room_forecast` (`sp_283` legacy). Chưa commit.
  - **Thay đổi gần đây (Recent Changes)**:
    - Đổi `cal.avg_include_other` → `v_avg_include_other` ở nhánh live của `rpt_company_occupancy` (`TotalByDate` và `AvgIncludeOther`, kèm marker `/* live_avg_opt_a */` / `/* live_avg_flag_opt_a */`) và tái tạo `rpt_company_occupancy_items`.
    - Kiểm chứng `pms_hkt1_qa_20261230`: **13/13 PASS** (7 tổ hợp `avg × incDu × rnDu` khớp `0đ` giữa `CO/COD/SP/SPD`; 10/10 ngày `01–10/09` khi `avg=0` lệch `0đ`; sửa bill quá khứ `+100k RM / +50k EB` ngày `07/09` lệch `0đ`; `avail07 = 178`).
    - Kiểm chứng `pms_hkt1`: **5/5 PASS** (`avg=0/1 × bf=0/1`, `Dashboard` không đổi); `RoomForecastRevenueConfigTest` MySQL QA **4/4 PASS** (`22` assertions); PHPUnit nhóm **29/35 pass** (`4` skip SQLite, `2` lỗi cũ ở `CompanyAndSalespersonParityTest`: gọi thiếu tham số thứ 8 và thiếu seed `UAT11_SALE2`).
    - UAT `/browser http://localhost:5173/` (`HKT1`, `07–09/09/2026`, `0` console error / `0` 4xx-5xx): **3/3 PASS** — `COMPANY_OCCUPANCY` = `COMPANY_OCCUPANCY_DETAIL` = `SALESPERSON_REVENUE_SUMMARY (mode=2)` (`RN=57, %OCC=10.61%, ARR=875,789, RackADR=1,062,128, TotalRevenue=50,440,000`).
  - **Rủi ro đã biết (Known Risks)**: `pms_hkt2..4` chưa chạy `2026_12_30_103000`, `140000`, `150000`, `160000`. `pms_hkt1_qa_20261230` đã áp SP `140000` & `160000` trực tiếp (chưa ghi dòng bảng `migrations`). Chưa commit.

- 2026-12-30 (Sửa tồn đọng báo cáo HKT + UAT trình duyệt live `http://localhost:5173/`) — [`RoomManagementReportService.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/RoomManagementReportService.php), [`DashboardOverviewService.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/DashboardOverviewService.php), [`2026_12_30_140000_fix_remaining_hkt_report_bugs.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_30_140000_fix_remaining_hkt_report_bugs.php), [`2026_12_30_150000_fix_expected_breakfast_templates_count_and_sort.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_30_150000_fix_expected_breakfast_templates_count_and_sort.php) và 3 file `expected_breakfast_*_reference.php`.
  - **Trạng thái hiện tại (Current Status)**: Cả 2 migration `2026_12_30_140000` (batch 31) và `2026_12_30_150000` đã chạy trên `pms_hkt1` (round-trip `UP → IDEM → DOWN → RE-UP` PASS). Kiểm chứng deterministic trên backup `pms_HKT1_backup_2026_12_30_08_51_14.sql` (`pms_hkt1_qa_20261230`): **16/16 PASS**; PBT (`seed=20261230`): **92/92 PASS**; render `tpl #39/#40/#41`: **3/3 PASS**; `npm run build` (**6.04s**); UAT `/browser http://localhost:5173/` (`HKT1`, `0` console error / `0` 4xx-5xx): **PASS** tất cả báo cáo mục tiêu + re-check `EXPECTED_BREAKFAST` **3/3 PASS**. Đã xóa DB tạm `pms_hkt1_audit_20261230`. Chưa commit.
  - **Thay đổi gần đây (Recent Changes)**:
    - `RoomManagementReportService` (`R648`): bỏ trừ kép `*_children_only`, bổ sung `inhouse_child`/`arrival_child`/`departure_child`.
    - `DashboardOverviewService` (`R635`): sửa join `rs.booking_status_id = b.registration_status_id` trong `roomNights()`, dùng `whereExists` kiểm `is_availability = 1` trong `breakfast()`.
    - Migration `2026_12_30_140000`: vá 8 SP (`rpt_weekly_room_report` `R643`, `rpt_expected_breakfast_1/2` `R626`, `rpt_daily_frontdesk` `R641`, `rpt_checked_out_guests` `R629`, `rpt_inhouse_rooms` `R623`, `rpt_starlet_room_forecast` `R627`, `rpt_nationality_statistics_with_details` `R654`).
    - Migration `2026_12_30_150000` (phát hiện từ live browser UAT): thay `{{row.DateTotalRooms|default:group.count}}` → `{{group.count}}` ở `tpl #39/#40` (hết lỗi hiện chữ `default:group.count`); thêm `data-group-sort="SOURCE"` (cả `<tbody>`, `<tr data-group-field="DateGroup">` và `content_json`) cho `tpl #39/#40/#41` cùng 3 file `expected_breakfast_*_reference.php` (hết lỗi xếp `31/08/2026` xuống cuối sau `10/09/2026`).
  - **Rủi ro đã biết (Known Risks)**:
    - `pms_hkt2..4` chưa chạy `2026_12_30_103000`, `2026_12_30_140000`, `2026_12_30_150000`. `pms_hkt1_qa_20261230` (giữ nguyên) đã vá SP của `140000` nhưng chưa ghi dòng trong bảng `migrations`.
    - Chưa sửa (chờ chốt nghiệp vụ/bảo vệ test cũ): `tpl #74` `STARLET_ROOM_FORECAST` giữ 24 cột (bảo vệ `TcBcLt11ReportTest::test_370`); `R627` `09/09` lệch `-1,550,000` đúng `sp_283`; `R516` loại `status=4`; `R654` loại chặng chuyển `status=100`; `R629` tách khách một phần (`GAL25 505/307`, `GAL26 408`) giữ `arrival_date` để không nhân đôi `RoomNight`; `GAL22 302`/`GAL27 602` (`13:16→10:22`, `16:38→10:23`) là dữ liệu gốc day-use checkout khác giờ.
    - Lỗi pre-existing không liên quan: `FrontdeskReconciliationTest::test_transfer_keeps_original_arrival_and_final_departure` (SQLite mock thiếu cột `br.children_qty`); `DashboardOverview.vue` L318/L322 nhãn nhỏ; `TOTAL_REVENUE` zoom 120% hơi bó cột hẹp; toast tạm che topbar.

- 2026-12-30 (Đồng bộ `IncludeDayUseInRoomRevenue` & `AverageRoomRateIncludedOthersRoomRevenue` trên toàn bộ báo cáo công suất/ADR) — Migration [`2026_12_30_103000_sync_day_use_and_avg_rate_across_occupancy_reports.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_30_103000_sync_day_use_and_avg_rate_across_occupancy_reports.php), [`ReportDatasetEnricher.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/Reports/ReportDatasetEnricher.php), [`NightAuditSnapshotService.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/NightAuditSnapshotService.php) và [`TcBcLt11AuditFixTest.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Feature/TcBcLt11AuditFixTest.php).
  - **Trạng thái hiện tại (Current Status)**: Migration đã qua `UP → DOWN → RE-UP` trên DB cô lập `pms_hkt1_qa_20261230` (nạp từ `pms_HKT1_backup_2026_12_30_08_51_14.sql`: `IsRoomNightRoomDayUse=0`, `IncludeDayUseInRoomRevenue=1`, `AverageRoomRateIncludedOthersRoomRevenue=1`) và đã migrate lên `pms_hkt1` (`138.80ms`). `pms_hkt1` live post-migration (`07–09/09/2026`): `CO === COD === SP === SPD === RT` (`RN=57, Rev=49,920,000`). **6/6 subagent đối chiếu song song PASS** trên `pms_hkt1_qa_20261230` & legacy SQL Server (`localhost\MSSQLSERVER01` / `.codex/docs/doc_baocao/sql/`).
  - **Thay đổi gần đây (Recent Changes)**:
    - `rpt_starlet_room_forecast`: cộng `RM` Day Use vào `RMRev` khi `IncludeDayUseInRoomRevenue=1`, loại khỏi `RoomRev`/`RMRev` khi `=0`; chuẩn hóa `LOWER(name)` cho `AverageRoomRateIncludedOthersRoomRevenue`.
    - `rpt_company_occupancy` & `rpt_company_occupancy_detail`: tôn trọng `IncludeDayUseInRoomRevenue` chỉ trên doanh thu (giữ nguyên `RoomNight`/`GuestQty`/`FOC`/`HU`).
    - `rpt_company_occupancy_items`: tái tạo từ `rpt_company_occupancy` mới nhất → `rpt_salesperson_revenue_summary`/`_detail` khớp tuyệt đối `CO` (`RN: 68→67`, `Guest: 150→135`, `RmRev: 55,520,000→59,020,000`, `Orig: 32,590,317→59,020,000`, `TotByDate: 54,320,000→58,420,000 / 59,020,000`).
    - `rpt_room_type_statistics`: tôn trọng `IncludeDayUseInRoomRevenue` (chỉ trên doanh thu), bổ sung Day Use `fallback_rate` (`58,220,000 → 59,020,000` khi `du=1`, `56,570,000` khi `du=0`, `Nights=67` không đổi).
    - `rpt_room_forecast` (+ 4 service gọi) & `rpt_daily_summary` (`sp_279` giữ đúng legacy loại `DayUse=1`): không đổi / không hồi quy.
    - `ReportDatasetEnricher::enrichStarletTotals`: sửa `LOWER(name)` cho `averageroomrateincludedothersroomrevenue`. `NightAuditSnapshotService`: loại `br.is_day_use=1` khỏi `$rmBills` khi `IncludeDayUseInRoomRevenue=0`.
    - Tests: `RoomForecastRevenueConfigTest` MySQL `pms_hkt1_qa_20261230` (`4/4 pass`, `22` assertions); SQLite `TcBcLt11AuditFixTest` + `TcBcLt11ReportTest` + `NightAuditRoomLockSnapshotTest` (`31/35 pass`, `3` skip, `1` fail cũ ở `test_starlet_totals_use_room_rev_and_hotel_config_for_avg_rate` đã sửa và chạy lại `1/1 pass`).
  - **Rủi ro đã biết (Known Risks)**:
    - `rpt_company_occupancy` đọc `average_room_rate_include_other_revenue` từ snapshot (`07–08/09`) còn `rpt_company_occupancy_detail` dùng live config → khi `avg=0` lệch `1,200,000` (`58,420,000` vs `57,220,000`). Có sẵn, chưa sửa.
    - `rpt_starlet_room_forecast` ngày `09/09` lệch `rpt_room_forecast` `-1,550,000` (`G0000116` No-Show `is_availability=0` + `G0000115` EB chưa post `300,000`), khớp hành vi legacy `sp_283`. Có sẵn, chưa sửa.
    - Kiểm chứng `/browser http://localhost:5173/` (`HKT1`, `07–09/09/2026`, `0` console error / `0` API 500): **PASS 5/5** — `COMPANY_OCCUPANCY` = `SALESPERSON (mode=2)` = `ROOM_TYPE_STATISTICS` (`RN=57, Rev=49,920,000, TotalRev=50,440,000, ADR=875,789, RackADR=1,062,128, Occ=10.61%`); `ROOM_FORECAST` (`BF=0`: `07/09 Rev=16,160,000 === STARLET RoomRevWithoutBreakfast`); `STARLET` (`08/09 RMRev=RoomRev=15,780,000, AvgRate=876,667`).
    - `pms_hkt2..4` chưa chạy migration `2026_12_30_103000`. Chưa commit.

- 2026-12-28 (`COMPANY_OCCUPANCY` + `COMPANY_OCCUPANCY_DETAIL` cột `7` `RackADR`) — Sửa triệt để `OriginalTotal` khớp đúng cột `8` (`RM + EB + ER`, không double-count) bằng [`2026_12_28_200000_fix_company_occupancy_rack_adr_match_col8.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_28_200000_fix_company_occupancy_rack_adr_match_col8.php).
  - **Trạng thái hiện tại (Current Status)**: Migration đã qua round-trip `up->down->up` trên `mysql_hkt1` và migrate đủ **`mysql_hkt1..4`** (`er_eb=1, hu_like=1, bf_guard=1, rm_part_bf=1, dup_orig_eb=0`). Kiểm chứng song song **2 subagent** trực tiếp trên backup deploy `pms_HKT1_backup_2026_12_28_15_32_15.sql` kỳ **`01/09/2026 ~ 30/09/2026`** (đã xóa DB tạm):
    - `CTY0001`: `Revenue=109,509,983`, `Paid=118`, **`RackADR = 928,051`** (`diff = 0`; trước là `915,763`).
    - `TOTAL`: `Revenue=185,179,983`, `Paid=201`, **`summary_rack_adr = 921,293`** (`diff = 0`; trước là `914,080`).
    - `COMPANY_OCCUPANCY` (`9/9` công ty) & `COMPANY_OCCUPANCY_DETAIL` (`52/52` booking): **`Diff = 0.00`**, `Delta Summary vs Detail = 0.00`, `BF=0` không âm / không double-count `EB/ER`. Chưa commit.

- 2026-12-28 (Task `596` & Task `639`) — Kiểm chứng `596` (`COMPLIMENTARY_ROOMS`) ĐẠT & vá dứt điểm `639` (`REVENUE_BY_DEPARTURE_DATE` / `tpl#54`).
  - **Trạng thái hiện tại (Current Status)**: Migration [`2026_12_28_190000_fix_revenue_by_departure_date_breakfast_and_header.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_28_190000_fix_revenue_by_departure_date_breakfast_and_header.php) + đồng bộ [`revenue_by_departure_date_reference.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/revenue_by_departure_date_reference.php) đã qua round-trip `up->down->up` trên `mysql_hkt1` và migrate đủ **`mysql_hkt1..4`**. Đã chạy **2 subagent kiểm chứng song song** trực tiếp trên backup deploy `pms_HKT1_backup_2026_12_28_15_32_15.sql` (đã xóa DB tạm):
    - `Task 596 Verifier`: **PASS 100%** — MD5 `0bfd282a...` đồng nhất 4/4 DB; `05/09` trả `0` dòng (hết `GAL23`/`207`); `30/08..15/09` trả `13/13` dòng hợp lệ (`Rate=0.00`, `Compliment`/`HU`).
    - `Task 639 Verifier`: **PASS 100%** — MD5 `750221f3...` đồng nhất 4/4 DB; bỏ `AND fi.outlet = 'RC'` đưa toàn bộ **`810,000đ`** (`6` bill `BC`/`BF` post tay) từ `OtherRevenue` (`810,000 → 0`) sang `BreakfastCharge` (`0 → 810,000`); giữ nguyên `BreakfastSplitdown = 66,060,000` và `TotalRevenue = 171,279,983 === rpt_summary_service_invoices`; sửa `tpl#54` `FO colspan="7"` & `F&B Revenue colspan="5"` (`AS Từ Tiền Phòng` đúng nhóm `F&B Revenue`).
  - **Ghi nhận dữ liệu gốc `GAL42` (`rm=602/803`)**: `RoomCharge` âm (`-430,000`, `-720,000`) do net `RM` thấp hơn tiền tách ăn sáng (`3 × 360,000 = 1,080,000`, `2 × 360,000 = 720,000`), `TotalRevenue` vẫn dương đúng (`650,000`, `500,000`). Chưa commit.

- 2026-12-28 (Vá 3 lỗi kiểm toán backup deploy `15_32_15`) — [`2026_12_28_180000_fix_cashier_shift_dup_and_internal_room_leaks.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_28_180000_fix_cashier_shift_dup_and_internal_room_leaks.php).
  - **Trạng thái hiện tại (Current Status)**: Đã qua round-trip `up -> down -> up` trên `mysql_hkt1` và đồng bộ 4/4 DB `pms_hkt1..4` (`unique_md5=1` cả 3 SP). Kiểm chứng lại trên backup deploy `pms_HKT1_backup_2026_12_28_15_32_15.sql` + dữ liệu biên (đã xóa DB tạm):
    - `rpt_reception_cashier_shift` (`f3470a6d...`): khử trùng `booking_room_guests` (`ROW_NUMBER() = 1`) — `PaymentID=56` còn `1` dòng, `0` trùng, `(dep=0,zero=0)` = **`86,465,000.00`** (`54` dòng), `(dep=1,zero=1)` = **`111,465,000.00`** (`68` dòng) — hết lệch `+90,000đ` với `rpt_sales_invoices`.
    - `rpt_revenue_army` (`40d22088...`): loại phòng nội bộ `001` (`is_internal=1` / `LIKE '0%'`) ở `tmp_ra_room_agg` và `tmp_ra_rooms` — **`RA = 231,009,983.00 === CO = 231,009,983.00` (`diff = 0.00`, `17/17` ngày)**.
    - `rpt_booking_log_by_time` (`35793e93...`): loại phòng nội bộ `001` ở cả 2 nhánh `Create`/`Cancel` trong `tmp_bklog_cand` — test phòng `101` + `001` (active & cancelled) chỉ còn đúng `1` dòng `Room=101`.
  - Chưa commit.

- 2026-12-28 (Đợt 4 — Deploy backup `pms_HKT1_backup_2026_12_28_15_32_15.sql` + dữ liệu đa ngày) — Tổng kiểm toán **69/69** báo cáo bằng **5 subagent đối chiếu song song**.
  - **Trạng thái hiện tại (Current Status)**: Nạp sạch backup deploy (`65` bookings, `136` booking_rooms, `388` service_bills, `101` payments, `65` sales_invoices, `40` HK bills) + đồng bộ `69` định nghĩa / `93` mẫu / `76` SP mới nhất + bổ sung dữ liệu biên đa ngày (`2026-09-08..15`) vào DB cô lập `pms_hkt1_deploy_audit_20261228` (đã xóa). Quét đủ **`69/69` báo cáo (`ERROR=0`, `69/69` có dữ liệu, `0` lỗi `00/00/0000`, `0` `NaN`/`Infinity`)**.
  - **Các nhóm khớp 100% (`diff = 0`)**: `CO === COD` (`05/09..08/09` & `30/08..15/09` `257 RN / 231,009,983`), `ReferenceCode` `69/69` khớp tuyệt đối `0` fallback, `SALESPERSON` Summary vs Detail (`223,209,983` / `229,059,983`), `SSI === RRA === raw` (`173,479,983`), `SRD === TR(DAY)` (`171,279,983`), `RF === WRR` `17/17` ngày + `Child/Baby` chính xác, `NATIONALITY_STATISTICS` (`424 === 424` & `343 === 343`), `ARRIVING === DUE_IN` (`147/147`), `DEPARTING === DUE_OUT` (`167/167`), HK `MB/LA/BR` (`1,720,000 / 1,080,000 / 120,000`), `OOO/OOS` (`11/11`, `4/4`), `DEPOSITS` (`25,000,000`), `CITY DEBT` (`16,300,000` / `Paid 3,450,000` / `Remain 12,850,000`), `DK14 === DK13` (`206`).
  - **3 lỗi thật + 3 lệch quy tắc được phát hiện (chưa sửa)**:
    1. `rpt_reception_cashier_shift`: nhân đôi `BillID=36` / `PaymentID=56` (`GAL26`, `90,000đ`), làm tổng non-deposit `86,555,000` vs `sales_invoices` `86,465,000` (`+90,000đ`).
    2. `rpt_revenue_army`: rò doanh thu phòng nội bộ `001` (`+999,999`/đêm ngày `10/09` & `11/09`, tổng `+1,999,998đ`).
    3. `rpt_booking_log_by_time`: rò phòng nội bộ `001` ở dòng `GAL80` (`STT=73`).
    4. `rpt_company_occupancy_detail`: `pms_hkt2/3/4` (`md5=013a58d3`) chưa có bản vá No-Show/live như `pms_hkt1` (`md5=9687677d`).
    5. `SRF` loại `G0000116` (No-Show `950k`) + `EB` (`600k/900k/300k`) trên `08–10/09`; `OOO` mở khóa giữa ngày khác nhau giữa `RF`/`SRF`/`RUS` trên `04/09`, `05/09`, `07/09`.
    6. `rpt_returning_guests`: ẩn dòng phòng cũ `status=100` (`AUDR_0003`) nhưng vẫn giữ đúng `VisitKey=2`. Chưa commit.

- 2026-12-28 (`COMPANY_OCCUPANCY` + `COMPANY_OCCUPANCY_DETAIL`) — Sửa lỗi `ADR Không FOC/HU` (`AverageRateOriginal` / `RackADR`) bị giảm một nửa hoặc âm (`GAL25=434,303`, `GAL26=-8,083` trên backup `15_32_15`).
  - **Trạng thái hiện tại (Current Status)**: Migration [`2026_12_28_170000_fix_company_occupancy_original_adr_without_foc_hu.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_28_170000_fix_company_occupancy_original_adr_without_foc_hu.php) đã qua round-trip `up->down->up` trên `mysql_hkt1` và áp dụng đủ cả **`pms_hkt1..4`**. Đổi `OriginalTotal` ở cả nhánh posted và unposted của `rpt_company_occupancy_detail` và `rpt_company_occupancy` sang `y.amount` (trừ `breakfast` khi `p_include_breakfast=0`) và loại đêm `FOC`/`HU` khớp mẫu số `RoomNight - FocRoomNights - HuRoomNights`. Kiểm chứng song song 2 subagent trên DB cô lập (đã xóa): Detail **15/15 PASS**, Summary vs Detail **22/22 PASS** (`OriginalTotal=925,000===925,000`, `RackADR=462,500===462,500`, `TotalRevenue` diff `0đ`, adapter footer `462,500`).
  - **Ghi nhận sẵn có (Known Risks)**: `pms_hkt1` có thêm đoạn `WHERE 1 = 0 AND` sẵn có từ trước ở nhánh snapshot của cả 2 SP nên MD5 `pms_hkt1` lệch `pms_hkt2..4` `269` byte (không liên quan bản vá này). Chưa commit.

- 2026-12-28 (`ROOM_FORECAST` & `COMPANY_OCCUPANCY_DETAIL`) — Triển khai 2 yêu cầu từ 4 ảnh khách gửi (`2026_12_28_160000_update_room_forecast_adults_only_and_company_occ_ref_code.php`).
  - **Trạng thái hiện tại (Current Status)**: Migration [`2026_12_28_160000_update_room_forecast_adults_only_and_company_occ_ref_code.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_28_160000_update_room_forecast_adults_only_and_company_occ_ref_code.php) đã qua round-trip `down -> up` trên `mysql_hkt1` và áp dụng đủ trên **`pms_hkt1..4`**. Đã chạy **2 subagent kiểm chứng song song**:
    - `Room Forecast Verifier`: **PASS 100%** — `md5=c68d58b17571061e056c7c27395e5711` đồng nhất 4/4 DB; `RPT_ROOM_FORECAST` (`id=60`) đủ `27` trường (thêm `DepChild`, `DepBaby`, `ArrChild`, `ArrBaby`, `OccChild`, `OccBaby`); `DepAdult`/`ArrAdult`/`OccAdult` chỉ tính người lớn; render `ROOM_FORECAST_REFERENCE` (`#63`) và `ROOM_FORECAST_HOUSEKEEPING_13` (`#96`) khớp; PHPUnit `6` pass / `3` skip / `0` fail (`65` assertions).
    - `Company Occ Detail Verifier`: **PASS 100%** — cả 2 nhánh (snapshot + live) đều có `COALESCE(NULLIF(TRIM(b.external_booking_code), ''), '')` trên 4/4 DB; Booking A (`AGD-12345`), B/C/D (`NULL`/`''`/`'   '`) đều trả `''` (không dấu `-`, không lấy `booking_name`); đối chiếu chéo `rpt_company_occupancy`: `4 RN` / `3,900,000` (diff `0`); render `tpl#59` sạch.
  - **Lưu ý phát hiện thêm (Known Risks)**: `rpt_company_occupancy_detail` trên `pms_hkt1` (`md5=9687677d...`) khác sẵn với `pms_hkt2/3/4` (`md5=013a58d3...`) ở phần nhánh snapshot/No-Show (`WHERE 1 = 0 AND ...`, `b.status = 4`/`rs = 25`), không liên quan bản vá `ReferenceCode` này. Chưa commit.

- 2026-12-28 (`RETURNING_GUESTS`) — Sửa 3 điểm nghiệp vụ báo cáo Khách quay lại (`2026_12_28_150000_fix_returning_guests_business_rules.php`, đã duyệt lệch legacy `sp_291`).
  - **Trạng thái hiện tại (Current Status)**: Migration [`2026_12_28_150000_fix_returning_guests_business_rules.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_28_150000_fix_returning_guests_business_rules.php) đã chạy sạch round-trip `up->down->up` trên `pms_hkt1` và áp dụng lên cả `pms_hkt1..4`. Đã kiểm chứng 8 ca biên trên DB cô lập (tự xóa) + render HTML qua `TemplateRendererService`:
    - Giữ khách quay lại có chuyển phòng trong 1 booking (`COUNT(DISTINCT booking_id) > 1`, bỏ `HAVING COUNT(*) = 1`); đổi `VisitKey = CAST(b.id AS CHAR)` nên `Total visit` đếm đúng `2` booking thay vì `3`.
    - `p_filter_by_stay = 1` lọc trực tiếp các dòng giao `[p_from_date, p_to_date]` thay vì lọc theo `guest_id`.
    - Loại `stay_status NOT IN (0, 1, 2)` ngay từ `base_rows` (booking hủy/no-show không còn bị tính hoặc hiển thị).
  - Chưa commit.

- 2026-12-28 (Task `525`) — Bỏ thanh header tiêu đề & `Mẫu đầu ra` ở `ReportsPage.vue`, gom xuất file (`Excel`, `PDF`, `Hình ảnh PNG`, `Word`) vào dropdown `Xuất file ▾` trên toolbar `ReportViewer.vue`; chỉ hiện `Mẫu đầu ra` trong sidebar `Điều kiện báo cáo` khi báo cáo có `> 1` mẫu.
  - **Trạng thái hiện tại (Current Status)**: Đã sửa [`ReportViewer.vue`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reports/components/ReportViewer.vue) (thêm slot `#toolbar-left`, `#toolbar-actions`) và [`ReportsPage.vue`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reports/ReportsPage.vue) (bỏ `<header>`, giữ nút `Bảng tương tác` qua `#toolbar-left`, gom 4 định dạng vào dropdown `Xuất file ▾` kèm `v-feature` `/housekeeping`, đổi `imageExportMenuOpen` → `exportMenuOpen` và `[data-report-export-menu]`, hiện `Mẫu đầu ra` trong sidebar khi `templates.length > 1`). Cập nhật i18n `ui-strings.json` + `en.json` (`"Hình ảnh (PNG)": "Image (PNG)"`). Kiểm chứng: FE report tests **`53/53 PASS` (`0` fail, `0` skip)**, `npm run build` (**`5.27s`**). Chưa commit.

- 2026-12-28 (Đợt 3 — Backup thật `pms_HKT1_backup_2026_12_28_10_22_33.sql`) — Giải mã ảnh lỗi `2026-09-07` (`25,500,000` vs `27,750,000`), kiểm chứng **69/69** báo cáo trên dữ liệu thật & vá lỗi `NATIONALITY_STATISTICS` `381` vs `361` đêm.
  - **Trạng thái hiện tại (Current Status)**: Đã nạp sạch backup thật vào DB cô lập `pms_hkt1_uat_backup_20261228` (`59` bookings, `128` rooms, `232` guests, `375` `service_bills`, `99` `payments`, `65` `sales_invoices`, `37` HK bills, `92` snapshots), chạy đủ **4 migration `2026_12_28_*`**, thực thi **`69/69` báo cáo (`ERROR=0`, `67/69` có dữ liệu thật)**. Đã xóa DB tạm sau kiểm chứng.
  - **Giải mã ảnh lỗi khách gửi (`COMPANY_OCCUPANCY` `2026-09-07`)**:
    - Trên code hiện tại (`2026_12_25_100000`), `COMPANY_OCCUPANCY` (`32 RN / RmRev=27,500,000 / Oth=250,000 / Tot=27,750,000`) **KHỚP TUYỆT ĐỐI** với `COMPANY_OCCUPANCY_DETAIL` (`27,750,000`) và **`service_bills` thô (`27,750,000`, diff=`0đ`)** trên cả `05/09` (`36,259,983`), `06/09` (`39,310,000`), `07/09` (`27,750,000`) và cả giai đoạn `30/08..10/09` (`210 RN / 189,409,983 === 189,409,983`).
    - Khoản thiếu `2,250,000đ` ở `CTY0001` (`25,500,000` vs `27,750,000`) gồm **`BK55` No-Show `rs=25`** (`Ma=273 RM 950,000` + `Ma=274 EB 300,000` = `1,250,000đ`) — do **server lúc chụp ảnh chưa cập nhật/migrate bản vá `2026_12_25_100000`**.
  - **Lỗi thật đã vá thêm trên backup thật**: Migration [`2026_12_28_140000_fix_nationality_guest_nights_clamp_to_range.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_28_140000_fix_nationality_guest_nights_clamp_to_range.php) giới hạn `guest_nights` chế độ `luotguest` trong khoảng `[v_from, v_to]` của `rpt_nationality_statistics_with_details` (`381` vs `361` → **`361 === 361` KHỚP TUYỆT ĐỐI**); đã chạy sạch lên **`pms_hkt1..4`**.
  - **Điểm cần rà soát tiếp (Known Risks)**: `ROOM_FORECAST` vs `STARLET_ROOM_FORECAST` trên `08/09` và `09/09` lệch cố định **`1,550,000đ`** (gồm `BK55` No-Show `950,000đ` + `EB` `600,000đ` do `hotel_configs` trên backup đặt `Revenue=RM,EB,ER` & `RevenueER=EB,ER`); cần chốt nghiệp vụ giữ `EB`/`No-Show` trong `STARLET`. Chưa commit.

- 2026-12-28 (Đợt 2) — Tổng đối chiếu đa ngày toàn bộ **69/69 báo cáo** trên DB cô lập `pms_report_audit_20261228` & vá lỗi `ActutalNumOfDays=1` mặc định trong 10 SP dự báo/lưu trú.
  - **Trạng thái hiện tại (Current Status)**: Thực thi sạch **`69/69` báo cáo (`ERROR=0`, `58` có dữ liệu, `11` rỗng do thiếu seed phụ chuyên biệt)**. Phát hiện và vá dứt điểm **1 lỗi nghiêm trọng thực tế** ở `10` SP (`rpt_room_forecast`, `rpt_weekly_room_report`, `rpt_inhouse_rooms`, `rpt_inhouse_guests`, `rpt_expected_breakfast_1/2`, `rpt_extra_bed`, `rpt_complimentary_rooms`, `rpt_day_use_rooms`, `rpt_room_special_requests`): do `booking_rooms.ActutalNumOfDays` có `DEFAULT 1`, biểu thức `COALESCE(CheckoutDate, DATE_ADD(arrival_date, ActutalNumOfDays), departure_date)` làm mọi booking tương lai chưa check-in (`status=0`, `CheckoutDate=NULL`) bị cắt còn `1` đêm. Đã áp dụng migration [`2026_12_28_130000_fix_checkout_date_fallback_order_in_forecast_reports.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_28_130000_fix_checkout_date_fallback_order_in_forecast_reports.php) (round-trip `up->down->up` PASS) lên cả **4 DB `pms_hkt1..4`**, và đã xóa DB tạm `pms_report_audit_20261228`.
  - **Thay đổi gần đây (Recent Changes)**:
    - Migration mới [`2026_12_28_130000_fix_checkout_date_fallback_order_in_forecast_reports.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_28_130000_fix_checkout_date_fallback_order_in_forecast_reports.php) đảo thứ tự thành `COALESCE(CheckoutDate, departure_date, DATE_ADD(arrival_date, INTERVAL COALESCE(ActutalNumOfDays, 0) DAY))`.
    - Kiểm chứng đối chiếu chéo 3 chiều (`ROOM_FORECAST` vs `STARLET_ROOM_FORECAST` vs `ROOM_USAGE_SITUATION` `05/09..10/09`): nâng từ `3/6` lên **`6/6 ngày KHỚP TUYỆT ĐỐI` (`Occ`, `Avail`, `OOO`, `Revenue`: `4.65M / 5.10M / 2.15M / 2.15M / 2.15M / 0`)**.
    - Khớp chéo các nhóm khác: `COMPANY_OCC` vs `DETAIL` (`16 RN / 17,000,000` === `16 RN / 17,000,000`), `SALESPERSON_SUMMARY` vs `DETAIL` (`17,900,000` === `17,900,000`), `ARRIVING` vs `DUE_IN` (`11/11` phòng), `DEPARTING` vs `DUE_OUT` (`11/11` phòng), `BOOKING_LOG` `644` (`Create` trước `Cancel`, fallback `OTA`), `BC178` (`0` vi phạm `max_rate`), `0` rò rỉ phòng nội bộ `001`, `0` zero-date/`NaN`. PHPUnit 5 suite `RoomForecast*` + `ThreeReportsParityTest`: **`13/13 PASS` (`0` fail, `5` skip, `236` assertions)**.
  - **Rủi ro đã biết (Known Risks)**: `run_workflow` với `23` subagent song song chạm `HTTP 429` quota nên chuyển sang kiểm chứng định lượng PHP/SQL toàn diện (`69/69` báo cáo). `NATIONALITY_STATISTICS_WITH_DETAILS` (`guestnight`) vẫn đếm `Quantity=50` (gồm 2 dòng Day-Use `guest_nights=0`) trong khi `GuestNight=48` khớp tuyệt đối cả hai chế độ. `11` báo cáo còn rỗng trên dữ liệu tổng hợp (`CANCELLED_INVOICES_PAYMENTS`, `COMPANY_DEBT`, `DEPOSITS_SALE`, `DEPOSITS_SUMMARY`, `LAUNDRY_*`, `NO_SHOW_BY_DAY`, `PAID_COMPANY_DEBTS`, `TRANSPORTATION`, `TWO_PERIOD_REVENUE`) cần fixture chuyên biệt nếu muốn đối chiếu chi tiết từng dòng. Chưa commit.

- 2026-12-28 — Hoàn tất P1–P4 (Tasks `644`, `654`, `BP163`, `14` vị trí menu thiếu, `BC178`, `Sp_029`, và Task `653` tự reload tab báo cáo khi sang ngày).
  - **Trạng thái hiện tại (Current Status)**: Hoàn tất 100% cả 4 phần và đã áp dụng đủ **3 migration mới** (`2026_12_28_100000`, `110000`, `120000`) lên cả **4 DB chi nhánh (`pms_hkt1..4`)** (round-trip `up->down->up` PASS trên `pms_hkt1`). Menu đồng nhất 4/4 DB: `total_visible=68 | res=64 fo=68 hk=23 mg=17`. Kiểm chứng song song bằng subagent đạt: E2E số liệu thật trong transaction rollback **`8/8 PASS` (`0` sai lệch, `0` dòng rò rỉ)**, FE report tests **`39/39 PASS`**, `npm run build` (**`5.62s`**), `TcBcLt11ReportTest` **`18/18 PASS`**. Xác nhận các migration báo cáo ngày 22–25/12 đều đã chạy đủ trên `pms_hkt1..4`. Chưa commit.
  - **Thay đổi gần đây (Recent Changes)**:
    - Migration [`2026_12_28_100000_fix_booking_log_nationality_and_hk_room_forecast.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_28_100000_fix_booking_log_nationality_and_hk_room_forecast.php) (`644` `rpt_booking_log_by_time` fallback `c.market_id` + sort `Create` trước `Cancel` + Template `#73` `Loại`→`Thị Trường`/`row.Type`; `654` `rpt_nationality_statistics_with_details` sửa đảo `luotguest`/`guestnight` & lỗi nhân `DATEDIFF`; `BP163` thêm `ROOM_FORECAST_HOUSEKEEPING_13` 13 cột ẩn 4 cột tài chính).
    - Migration [`2026_12_28_110000_restore_missing_registration_and_hk_report_menus.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_28_110000_restore_missing_registration_and_hk_report_menus.php) (bổ sung `2` menu `reservation` + `12` menu `housekeeping`).
    - Migration [`2026_12_28_120000_create_room_usage_situation_and_inhouse_by_rate_reports.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_28_120000_create_room_usage_situation_and_inhouse_by_rate_reports.php) (`BC178` `INHOUSE_ROOMS_BY_RATE` gắn `frontdesk`; `BC30/BC75` `ROOM_USAGE_SITUATION` gắn `frontdesk` + `housekeeping`).
    - Mẫu tham chiếu mới: `room_forecast_housekeeping_13_reference.php`, `inhouse_rooms_by_rate_reference.php`, `room_usage_situation_reference.php`.
    - Frontend (`653` & `BP163`): [`night-audit-store.js`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/stores/night-audit-store.js) phát sự kiện `pms:night-audit-completed`; [`ReportsPage.vue`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reports/ReportsPage.vue) lắng nghe reload tab đang mở, chặn khôi phục HTML cũ theo `savedSystemDate` và tự chọn mẫu HK `13` cột khi mở `ROOM_FORECAST` từ `/housekeeping`.
  - **Rủi ro đã biết (Known Risks)**: `Sp_029` (`ROOM_USAGE_SITUATION`) không tồn tại SQL gốc trong repo/parity clones nên được tái dựng theo đặc tả Excel. Còn `11` test PHPUnit cũ kiểm dấu phân cách `.` thay vì `,`, `2` lỗi schema SQLite nội bộ test và `5` test phụ thuộc dữ liệu `UAT11_*`/leak config trên `pms_hkt1`. `night-audit-store.test.js` (`5` test) lỗi thiếu active Pinia khi chạy bằng `node --test`. Chưa commit.

- 2026-12-25 — Chuẩn hóa dữ liệu & đối chiếu chéo 3 báo cáo công suất (`ROOM_FORECAST`, `COMPANY_OCCUPANCY`, `COMPANY_OCCUPANCY_DETAIL`) theo SSMS legacy (`sp_023`, `sp_055`, `sp_078`, `SP1600`).
  - **Trạng thái hiện tại (Current Status)**: Hoàn tất cả 5 quyết định đã duyệt: (1) đồng bộ `Status=4` No-Show có charge giữ doanh thu nhưng không đếm `RoomNight` ở cả 3 SP; (2) khôi phục `v_is_room_night_day_use = 1` ở cả 3 SP (hết tăng ảo `OccRooms`/`RoomNight` trước post bill khi `IsRoomNightRoomDayUse=0`); (3) thêm `p_include_breakfast` (tham số thứ 8 tùy chọn) và đổi sắp xếp `COMPANY_OCCUPANCY_DETAIL` sang `CompanyCode, BookingId`; (4) thống nhất mặc định `SP1600` (`Revenue='RM'`, `RevenueER='CN'`) trong SP, snapshot và `SystemConfigurationSeeder`; (5) đồng bộ `roomNightFlag()` giữa `BookingRoomServiceController` và `NightAuditController`, tách `forceNotRoomNight=true` cho `noShowRoom()`. Kiểm chứng 100% PASS trên `pms_uat19_integrated_01736e` (chưa migrate lên `pms_hkt1..4`, chưa commit).
  - **Thay đổi gần đây (Recent Changes)**:
    - Migration [`2026_12_25_100000_align_forecast_and_company_occupancy_parity.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_25_100000_align_forecast_and_company_occupancy_parity.php) (mới, `ReportProcedurePatch`, cập nhật 3 SP + metadata `report_data_sources`/`report_definitions`).
    - [`BookingRoomServiceController.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Controllers/Api/BookingRoomServiceController.php), [`NightAuditController.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Controllers/Api/NightAuditController.php), [`NightAuditSnapshotService.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/NightAuditSnapshotService.php), [`SystemConfigurationSeeder.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/seeders/SystemConfigurationSeeder.php).
    - [`CompanyOccupancyDetailDataAdapter.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/Reports/CompanyOccupancyDetailDataAdapter.php) (mới), [`ReportDatasetEnricher.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/Reports/ReportDatasetEnricher.php), [`company_occupancy_detail_reference.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/company_occupancy_detail_reference.php).
    - Test: [`ThreeReportsParityTest.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Feature/ThreeReportsParityTest.php) (mới) & cập nhật [`RoomReportsDecemberParityTest.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Feature/RoomReportsDecemberParityTest.php) kiểm cả `IsRoomNightRoomDayUse = 0` và `1`.
  - **Rủi ro đã biết (Known Risks)**: Chưa chạy `php artisan migrate` cho `2026_12_25_090000` & `2026_12_25_100000` lên `pms_hkt1..4`. Còn lưu ý nhỏ: `company_occupancy_reference.php` dòng group subtotal `gt_2` (`OccupancyRate`) vẫn dùng `group.sum.OccupancyRate` (đợi mở rộng engine group ratio nếu cần). Chưa commit.

- 2026-12-25 — Hoàn thiện & khắc phục phiên Codex chạy dở ngày `2026-12-24` (`01a2a5be`, 19 task báo cáo) + vá nhân đôi `EB` trong `ER` (`rpt_room_forecast`).
  - **Trạng thái hiện tại (Current Status)**: Đã rà soát toàn bộ 3 nhánh audit song song, vá triệt để lỗi nhân đôi `EB` trong `ER` ở `rpt_room_forecast` bằng migration mới `2026_12_25_090000_fix_room_forecast_er_eb_double_count.php` (giữ nguyên `2026_12_24_140000` đã chạy trên `pms_hkt1` kèm chú thích thay thế), đồng nhất lọc `Status <> 3` và `UPPER(TRIM(...))` trong `2026_12_24_110000_fix_wave2_daily_summary.php`, siết fallback `422` theo `errors.template_id` trong `BookingPrintPreviewModal.vue` (kèm 4 khóa tiếng Anh mới trong `en.json`), bổ sung `focusin`/`group-focus-within` và `maxHeight`/`overflowY` cho submenu nhóm cha trong `ReportHeaderMenuTree.vue`. Đã kiểm chứng trên DB cô lập `pms_uat19_integrated_01736e` (chưa migrate lên `pms_hkt1..4`, chưa commit).
  - **Thay đổi gần đây (Recent Changes)**:
    - [`2026_12_25_090000_fix_room_forecast_er_eb_double_count.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_25_090000_fix_room_forecast_er_eb_double_count.php) (mới, `ReportProcedurePatch`, thêm `UPPER(TRIM(...)) NOT IN ('RM', 'EB')` vào `has_er`, `er_amt`, `posted_er`) & [`RoomForecastErEbDoubleCountTest.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Feature/RoomForecastErEbDoubleCountTest.php).
    - [`2026_12_24_110000_fix_wave2_daily_summary.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_24_110000_fix_wave2_daily_summary.php), [`BookingPrintPreviewModal.vue`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/BookingPrintPreviewModal.vue), [`ReportHeaderMenuTree.vue`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/components/ReportHeaderMenuTree.vue), [`en.json`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/data/i18n/en.json) (`7,340` keys hợp lệ), [`report-uat-browser.py`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/tests/report-uat-browser.py).
  - **Rủi ro đã biết (Known Risks)**: Chưa chạy `php artisan migrate` cho `2026_12_25_090000` (và chưa chạy lại `rpt_daily_summary`) trên `pms_hkt1..4`. Còn 2 điểm cần chốt nghiệp vụ riêng: (1) `2026_12_23_160000_reconcile_seven_frontdesk_reports.php` bỏ `v_is_room_night_day_use = 1` ở nhánh Day Use chưa post bill trong `rpt_room_forecast` (có thể làm `OccRooms` tụt 1 sau khi post bill khi `IsRoomNightRoomDayUse = 0`); (2) lệch `roomNightFlag()` giữa `BookingRoomServiceController.php:4445` (xét cả ngày đến = ngày đi) và `NightAuditController.php:1721` (chỉ xét cờ `is_day_use`). Chưa chạy Playwright UAT do môi trường thiếu package `playwright`.

- 2026-12-23 — Sửa triệt để lỗi số đêm `RoomNight` bị trống/thiếu cho phòng đã chuyển trong 4 báo cáo danh sách phòng (`ARRIVING_ROOMS`, `DUE_IN_ROOMS`, `DEPARTING_ROOMS`, `DUE_OUT_ROOMS`), xem [chi tiết](docs/reports/room_reports_582_583_592.md).
  - **Trạng thái hiện tại (Current Status)**: Hoàn tất 100% không sửa bất kỳ file dùng chung, model, controller, FE hay mẫu in nào; chỉ thêm 3 file mới độc lập (`2026_12_23_150000_fix_moved_room_nights_in_stay_list_reports.php`, `MovedRoomNightsStayListReportsTest.php`, `seed_uat_moved_room_nights.php`). Đã chạy `migrate -> rollback -> re-migrate` trên cả **4 DB chi nhánh (`mysql_hkt1..4`)** (MD5 4/4 SP đồng nhất), nạp dữ liệu UAT phi-PII `UATMV_*` (`UATMV_AGODA_TEST`, `GAL114`/`GAL115`, 8 kịch bản) trên `pms_hkt1` (đã test `--clean` & nạp lại), kiểm chứng **17/17** PHPUnit (`1,048` assertions), **9/9** live UAT (`HTML / PDF / XLSX / DOCX`, `nullMain = 0`, bảng kê loại phòng `ARRIVING_ROOMS` khớp `10` phòng / `34` đêm), kiểm chứng `SET NAMES utf8mb4 COLLATE utf8mb4_general_ci` (`0` Error 1267), đối chiếu `sp_006`/`sp_008` (DTX/Army/Navy), và Adversarial Code Review độc lập **`0` BLOCKER** (đã vá sạch 3 WARNING). Chưa commit (chờ nghiệm thu tay).
  - **Thay đổi gần đây (Recent Changes)**:
    - [`2026_12_23_150000_fix_moved_room_nights_in_stay_list_reports.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_23_150000_fix_moved_room_nights_in_stay_list_reports.php): viết lại `chain_walk` (chống vòng lặp `visited`/`LOCATE`, `depth < 20`, rào zero-date `YEAR/MONTH/DAY > 0`), thay `GROUP_CONCAT`+`CAST AS DATE` bằng `chain_ranked` (`ROW_NUMBER() OVER`) + `chain_agg` native `DATE`/`id` không ép collation thừa, rào `ActutalNumOfDays IS NOT NULL` ở `checkoutDateExpr`, tính `RoomNight` qua `COALESCE(GREATEST(0, DATEDIFF($co, $effArr)), COALESCE(br.ActutalNumOfDays, 0))` cho phòng chuyển nối chuỗi, phòng chuyển lẻ (`move_room IS NULL`, `actual_arrival_date < arrival_date`) và `ActutalNumOfDays IS NULL`; có `down()` khôi phục nguyên bản 4 SP.
    - [`MovedRoomNightsStayListReportsTest.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Feature/MovedRoomNightsStayListReportsTest.php) (`5/5` PASS, 12 tình huống chuyển phòng + HTML/XLSX/PDF + zero-date + `p_show_main_guest=0`) và [`seed_uat_moved_room_nights.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/testing/seed_uat_moved_room_nights.php) (`UATMV_*`, 8 kịch bản, có `--clean`).
  - **Rủi ro đã biết (Known Risks)**: `pms_hkt1` đang giữ fixture UAT sạch `UATMV_*` (gỡ bằng `php database/testing/seed_uat_moved_room_nights.php --database=mysql_hkt1 --clean`); không chồng lấn `UATPAG_*` hay dữ liệu thật; tách riêng khi commit cùng/riêng đợt phân trang Đợt 1–3.

- 2026-12-23 — Khắc phục toàn diện lỗi Phân trang, Cắt giấy, In & Xuất PDF toàn hệ thống báo cáo (Đợt 1–3), xem [chi tiết](docs/reports/report_pagination_waves1_to_3_2026_12_23.md).
  - **Trạng thái hiện tại (Current Status)**: Hoàn tất **100% Đợt 1–3** (`ENGINE-01..15` trên FE/BE + `25` mẫu Đợt 3 + `17` file `*_reference.php` + migration hoàn nguyên `2026_12_23_100000_fix_report_pagination_and_layout_waves1_to_3.php` + seeder UAT phi-PII `seed_uat_report_pagination_waves1_to_3.php`). Đã áp dụng & kiểm chứng `migrate -> rollback -> re-migrate` riêng migration mới trên cả **4 DB chi nhánh (`mysql_hkt1..4`)** (không đụng 2 migration đang chờ khác) và nạp dữ liệu UAT `UATPAG_*` trên `pms_hkt1`. Kiểm chứng Chrome Headless toàn bộ **72/72 mẫu** (quét mịn `1px` cho 10 mẫu trọng điểm, `3px` cho 62 mẫu) + **13/13 báo cáo UAT thật**: **`0/72`** `ERR-GAP-CLIP`, **`0/72`** `ERR-PRINT-CUT`, **`0/72`** `ERR-NO-REPEAT-HEAD`, **`0/72`** `ERR-ORPHAN-HEADER`, **`0/72`** `ERR-KEEP-TOGETHER`, **`0/72`** `ERR-ROWSPAN-SPLIT`, **`0/72`** tràn ngang `>2px`, `72/72` `PRINT-TFOOT-FIXED`; DomPDF **`27/27`** + live UAT **`13/13`** (`PDF/XLSX/DOCX`, `0` placeholder thừa); FE Node **`53/53`** PASS + `npm run build` (`6.57s`); BE PHPUnit 20 suite **`103/103`** PASS (`1,368` assertions); Adversarial Code Review độc lập **`0` BLOCKER** (đã vá sạch 3 WARNING). Chưa commit (chờ nghiệm thu tay).
  - **Thay đổi gần đây (Recent Changes)**:
    - **FE Engine (`Đợt 1–2`)**: [`reportPagination.js`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reports/components/reportPagination.js), [`ReportViewer.vue`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reports/components/ReportViewer.vue), [`ReportsPage.vue`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reports/ReportsPage.vue) + 16 unit test mới (`reportPagination.test.js`, `ReportsPageWorkspace.test.js`) vá triệt để `ENGINE-01/02/04/05/06/07/10/11/12/13/14/15`.
    - **BE Engine (`Đợt 1–2` + `tpl#75`)**: [`TemplateRendererService.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/TemplateRendererService.php), [`ReportExportService.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/Reports/ReportExportService.php), [`ReportPdfTableChunker.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/Reports/ReportPdfTableChunker.php), [`DesignerTemplateCompiler.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/Reports/DesignerTemplateCompiler.php), [`ManagementRevenueStatisticsDataAdapter.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/Reports/ManagementRevenueStatisticsDataAdapter.php) + 2 suite unit test mới (`ReportPaginationAndExportEngineTest`, `ManagementRevenueStatisticsChunkingTest`) & cập nhật `TemplateRendererServiceTest`, `RoomSpecialRequestsReportTest`.
    - **Đợt 3 Templates, Migration & UAT**: [`2026_12_23_100000_fix_report_pagination_and_layout_waves1_to_3.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_23_100000_fix_report_pagination_and_layout_waves1_to_3.php), 17 file `*_reference.php`, [`ReportPaginationAndLayoutWaves1To3MigrationTest.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Feature/ReportPaginationAndLayoutWaves1To3MigrationTest.php), [`seed_uat_report_pagination_waves1_to_3.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/testing/seed_uat_report_pagination_waves1_to_3.php).
  - **Rủi ro đã biết (Known Risks)**: `pms_hkt1` đang giữ fixture UAT sạch `UATPAG_*` (gỡ bằng `php database/testing/seed_uat_report_pagination_waves1_to_3.php --database=mysql_hkt1 --clean`); 3 DB đối chiếu `pms_parity_clone_navy/army/dtx` hiện trống dữ liệu giao dịch nên đối chiếu hệ thống cũ dựa trên ảnh mẫu trong `DANH MỤC BÁO CÁO.xlsx` + smoke SP trên bản sao; working tree còn file untracked của tác vụ LT372/đối chiếu Lễ tân song song (`RoomManagementReportService.php`, `2026_12_23_100000_fix_frontdesk_reconciliation.php`, `101000`, `102000`, `room_type_statistics_reference.php`, `FrontdeskReconciliationTest.php`) — tách riêng khi commit; 8 lỗi cũ có sẵn trên `tests/Unit/Reports/` giữ nguyên, `0` lỗi mới.

- **Current Status / Recent Changes / Known Risks** — LT372 — Mẫu 1.1 phục hồi Note (Ghi chú) và bốn dòng công thức theo ảnh r6_c1_1.png. Migration 2026_12_23_102000_align_room_type_statistics_note chỉ cập nhật mẫu 1.0 còn đoạn cũ và footer trống. Đã thử up/up/down/up trên bản sao. HTML, PDF, XLSX có ghi chú. DOCX mặc định chỉ xuất dữ liệu. HKT1–4 đã có mẫu 1.0 khi kiểm tra, chưa áp dụng bản sửa ghi chú.

- 2026-12-23 — Đối chiếu 68 mục Lễ tân, xem [chi tiết](docs/reports/frontdesk_68_reconciliation.md).
  - **Trạng thái hiện tại (Current Status)** — Mã nguồn và MariaDB tạm đạt 172 kiểm tra, 434 so chéo và 39 kiểm tra bổ sung. Chưa áp dụng HKT1–4.
  - **Thay đổi gần đây (Recent Changes)** — Sửa LT324/330/356/358/365/370, thêm LT372, 2 migration và kiểm thử FrontdeskReconciliationTest.
  - **Rủi ro đã biết (Known Risks)** — Chưa so trực tiếp SQL Server, quyền thật và Designer. LT356 chỉ cảnh báo khi kết quả âm. sp_029 chờ duyệt riêng.

- 2026-12-22 — Xử lý dứt điểm 2 nhóm phản hồi HKT (Dự đoán bán phòng `ROOM_FORECAST` trước/sau sang ngày & đối chiếu 3 báo cáo Khách ở `rpt_inhouse_guests` / Phòng ở / Ăn sáng ngày D+1).
  - **Trạng thái hiện tại (Current Status)**: Hoàn tất trên đúng **9 file** và đã commit tại **`f8d95c78`** trên `kainning` (chưa push, chưa chạy migration `2026_12_22_200000` & `2026_12_22_210000` lên 4 DB chi nhánh `pms_hkt1..4`). Không sửa migration lịch sử (`2026_12_22_200000` giữ nguyên). Kiểm chứng đạt 100%: `php -l` **9/9 PASS**; dry-run chỉ-đọc 6 SP × 7 DB sống (`pms_hkt1..4`, `navy/army/dtx`) **42/42 PASS** (`up → idem up → down → re-up` khớp từng byte, `0` rủi ro Error 1137); PHPUnit 17 bộ test **254/254 PASS** (`3,727` assertions, `0` lỗi, `3` skipped MySQL-only); MariaDB 10.4 strict mode E2E **Trước sang ngày (`05/09`) → `runNightAudit()` → Sau sang ngày (`06/09`)** không thêm phòng khớp tuyệt đối **22/22 cột `rpt_room_forecast`** (`OccRooms=9, OccAdult=16, HouseUse=1, FOCAll=4, RoomSales=8, RM=4,100,000, RMDay=500,000, Revenue=4,600,000, RoomAvible=12, OOO=1`), **12/12 cột `rpt_weekly_room_report`**, đồng bộ `rpt_starlet_room_forecast` & `SP7003`/`SP7005`/`CompanyOccupancy`, đối chiếu 3 báo cáo **16 === 16 === 16** (gồm Late Check-in dời ngày `arrival_date=D+1` và caller 7 tham số cũ); `StayAudit` đạt **160/160 PASS** (`0` sai lệch, `Supporting differences: []`, `100/100` `edge-combined`, exit `0`); FE build (`5.87s`, `"Thực tế": "Actual"` đã sẵn có trong `en.json`); Adversarial Code Review độc lập 2 vòng đạt **VERDICT: `APPROVE`** (`0` CRITICAL, `0` HIGH, `0` MEDIUM).
  - **Thay đổi gần đây (Recent Changes)**:
    - [`NightAuditController.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Controllers/Api/NightAuditController.php) & [`BookingRoomServiceController.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Controllers/Api/BookingRoomServiceController.php): giữ nguyên `0đ` cho `FOC%`/`HU%`, `booking_room_services` RM `0đ` và `booking_rooms.rate = 0` trong `postSingleNightCharge()`, `postRoomCharge()` (mode `auto`), `noshowNightRate()` (chỉ fallback khi `rate === null`); đồng bộ bộ lọc `POST_BILLS` (`COALESCE(is_availability, 1) = 1`, `b.status NOT IN (3,4)`, giới hạn ngày đến/đi và Day-Use ở cả `booking`/`room`); chuẩn hóa `roomNightFlag()` mặc định `'0'` (nhận `'1'/'true'/'yes'`).
    - [`NightAuditSnapshotService.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/NightAuditSnapshotService.php): thêm `sellableRoomsQuery()` lọc `COALESCE(room_classes.legacy_is_day_use, 1) = 1` (có cache) áp cho `SP7000`, `CompanyOccupancy`, `SP7003`, `SP7005` (`verifyInvariants` khớp `SUM(SP7005) === SP7003`); đồng nhất `countOooRoomsForDate()` với SP (kiểm tra đồng thời `end_date` và `unlocked_at` kèm rào lệch đồng hồ `DATE(unlocked_at) < DATE(start_date)`, giữ `unlock_username='system'`, `TIME(end_date)='00:00:00'`, `>=` mốc `FrmOOO_DefineLockByTime`).
    - [`ReportDataExecutorService.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/Reports/ReportDataExecutorService.php): trong `executeSource()`, tự điền mặc định từ `sample_parameters` khi tham số `required === false` bị thiếu (chống lỗi 422/500 cho tab cũ/template cũ gọi 7 tham số; không ảnh hưởng tham số bắt buộc và `executeProcedure()`).
    - [`2026_12_22_210000_fix_room_forecast_night_audit_parity_and_inhouse_guests.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_22_210000_fix_room_forecast_night_audit_parity_and_inhouse_guests.php): migration 2 pha nguyên tử, idempotent, rollback sạch cho 6 SP (`rpt_room_forecast`, `rpt_weekly_room_report` với bảng tạm đơn-tham-chiếu `tmp_rf_posted_room_span`/`tmp_wr_rm_night_span` và `tmp_*_occ_adults` hỗ trợ Late Check-in dời ngày, lọc `posted_bills` nhất quán, `RM_gross`/`RMDay` ưu tiên `TRIM(rate_code) LIKE 'FOC%'/'HU%'`; `rpt_inhouse_guests` thêm tham số thứ 8 `p_actual` mặc định `0` Dự kiến / `1` Thực tế `sp_285` + cập nhật metadata/UI checkbox `Thực tế` và mọi mẫu `templates` liên kết; `rpt_inhouse_rooms` & `rpt_expected_breakfast_1`/`_2` lọc nhất quán booking hủy `b.status=3`).
    - [`RoomForecastNightAuditParityTest.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Feature/RoomForecastNightAuditParityTest.php), [`NightAuditTest.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Feature/NightAuditTest.php) (Row 371), [`audit.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/StayAudit/audit.php) & [`compare.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/StayAudit/compare.php).
  - **Rủi ro đã biết (Known Risks)**: Hai migration `2026_12_22_200000` và `2026_12_22_210000` đang ở trạng thái Pending trên 4 DB chi nhánh `pms_hkt1..4` (chờ duyệt chạy `migrate`). Lưu ý nhỏ (LOW): nếu thao tác `refreshSchema()` thủ công trên `INHOUSE_GUESTS`, `ReportProcedureCatalogService::describe()` sẽ đặt lại `required=true` cho `p_actual` (các màn hình/template sau migrate đã luôn gửi `p_actual`).

- 2026-12-22 — Phần 3 / Đợt 3 (Night Audit `SYS-NA-001..006`, Model `Q1/Q11`, Report Services/Enricher & 1 migration vá 20 SP báo cáo).
  - **Trạng thái hiện tại (Current Status)**: Hoàn tất **Phần 3 / Đợt 3** trên đúng **9 file** (`NightAuditSnapshotService`, `Guest`, `BookingChild`, `BookingRoom`, `RoomManagementReportService`, `SalesInvoicesDataAdapter`, `ReportDatasetEnricher`, migration mới `2026_12_22_200000_fix_phase3_report_procedures_parity_and_safety.php`, và `Phase3NightAuditAndReportIntegrityFixesTest` **8/8** PASS / `349` assertions) và đã commit riêng tại **`f1940130`** trên `kainning` (chưa push, chưa chạy migration lên DB chi nhánh `pms_hkt1..4`). Không sửa migration lịch sử (`Q10`), không đụng `rpt_company_occupancy_items`, không chạm file chưa commit của Tasks `516/588/595` & `StayAudit/`. Kiểm tra chéo không tái phát lỗi cũ: **259/259** PHPUnit đạt trên 27/28 suite lỗi cũ + Đợt 1–3 (`3,635` assertions; chỉ có 1 lỗi sẵn SQLite FK trong `UndoCheckInValidationTest:236` do test thiếu seed `booking_statuses.id=100`), **69/69** Guardrail PHPUnit (`734` assertions), dry-run anchor **20/20 SP** trên cả **7 DB sống** (`pms_hkt1..4`, `navy`, `army`, `dtx`) với round-trip `UP -> idempotent UP -> byte-for-byte DOWN` khớp tuyệt đối, MariaDB 10.4 strict mode **30/30** kiểm thử SP (`T1a..T13c`) + `StayAudit` **160 ca** (kèm 100/100 `edge-combined`) giảm lỗi từ **94 -> 9/160** (**85/85** ca lỗi thực sự PASS, `Supporting differences`: **42 -> 0**, `CountryTotalPax`: **116 -> 0**), FE Node tests **11/11** PASS + `npm run build` (`7.81s`), và Adversarial Code Review độc lập 2 vòng đạt **VERDICT: `APPROVE`** (9/9 lỗi Pass-1 đã đóng, live parity clones `noshow_dropped=0`, `checkout_day_dropped=0`, `cancelled_guest_in_active_leaked=0`).
  - **Thay đổi gần đây (Recent Changes)**:
    - [`NightAuditSnapshotService.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/NightAuditSnapshotService.php): `SYS-NA-001..006`, `Q5` — gom `filteredAuditBillsQuery` (loại bill sửa/hủy `Status=3`, booking xóa/hủy/folio ảo, phòng nội bộ/`0%`, bóc `'0'` trong `RentalRoomId1`), `stayAvailableRoomsQuery` (ưu tiên hai tầng `rs.booking_status_id` tránh đụng `rs.id`), rào `is_room_night` ở `captureAgencyProductivity`, tách `verifyInvariants` hard-throw vs soft-warn.
    - [`Guest.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Models/Guest.php) & [`BookingChild.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Models/BookingChild.php): `Q1` — kiểm tra raw attribute `gender` trước integer cast, chuẩn hóa `'' -> null` (an toàn MySQL 8 strict mode + suy diễn theo `title`) và giữ nguyên `0` (`Inf`).
    - [`BookingRoom.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Models/BookingRoom.php): `Q11` — giữ `departure_time` tùy chỉnh cho `CheckoutTime` trên phòng Day-Use (`is_day_use=true`) qua `saving`/`creating`/`updating`/`moveRoom`; phòng qua đêm giữ chuẩn `12:00:00`.
    - [`RoomManagementReportService.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/RoomManagementReportService.php) (`RPT-SP-001` `p.payment_id = sb.PaymentId` + `p.legacy_id IS NOT NULL` + `PAY-003` `COALESCE(p.status, 0) NOT IN (3, 4)`), [`SalesInvoicesDataAdapter.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/Reports/SalesInvoicesDataAdapter.php) (fallback `TM -> Cash`, `CK -> BankCard`, giữ `ON`), [`ReportDatasetEnricher.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/Reports/ReportDatasetEnricher.php) (`enrichExpectedBreakfast` đếm `1`/dòng ở chế độ chi tiết xử lý 116 ca sai `CountryTotalPax`).
    - [`2026_12_22_200000_fix_phase3_report_procedures_parity_and_safety.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_22_200000_fix_phase3_report_procedures_parity_and_safety.php) & [`Phase3NightAuditAndReportIntegrityFixesTest.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Feature/Phase3NightAuditAndReportIntegrityFixesTest.php): vá nguyên tử (backup `$applied` trước `DROP PROCEDURE`), idempotent, rollback khớp từng byte cho **20 SP** (Cụm 1: `rpt_inhouse_rooms`, `rpt_inhouse_guests`, `rpt_expected_breakfast_1/_2`, `rpt_room_forecast`, `rpt_weekly_room_report`, `rpt_arriving_rooms`, `rpt_departing_rooms`, `rpt_complimentary_rooms`, `rpt_vip_guests`; Cụm 2: `rpt_company_occupancy`, `rpt_company_occupancy_detail`, `rpt_sales_invoices`, `rpt_deposits_sale`, `rpt_summary_service_invoices`, `rpt_management_revenue_statistics`, `rpt_starlet_room_forecast`, `rpt_unpaid_service_bills`, `rpt_company_debt_legacy_dtx_v2`, `rpt_two_period_revenue`).
  - **Rủi ro đã biết (Known Risks)**: 9 ca còn lại duy nhất trong `StayAudit` (`{"guests": 9}`: `edge-due-today`, 4 `breakfast-reserved-*`, 4 `breakfast-mixed-*`) là ranh giới cố ý theo legacy `sp_285` (`rpt_inhouse_guests` là khách thực tế đang ở `status=1`, còn `StayAudit/results.php:88` đang so với `$expected`). Migration `2026_12_22_200000` mới kiểm chứng trên bản sao MariaDB độc lập + 7 DB dry-run chỉ-đọc, chưa chạy lên `pms_hkt1..4`. Working tree trên `kainning` vẫn giữ phần chưa commit của Tasks `516/588/595`, `backend/tests/StayAudit/` và 2 file nhật ký dùng chung.

- 2026-12-22 — Phần 2 / Đợt 2 (Sửa 10 hạng mục Vòng đời khách & Chuyển phòng: `SYS-LIFE-001..005`, `SYS-MOVE-001..004`, Bonus #3).
  - **Trạng thái hiện tại (Current Status)**: Hoàn tất **Phần 2 / Đợt 2** trên đúng 5 file hệ thống (`GuestController`, `BookingRoomController`, `BookingController`, `BookingRoomMoveService`, `BookingRoom`) + bộ test mới `Phase2StayLifecycleAndRoomMoveFixesTest` (**25/25** PASS); không tràn phạm vi sang Đợt 3 (`NightAuditSnapshotService`, migration SP báo cáo, `Guest.php`, `RoomStatusChangeLogService`, Day-Use `12:00`), không chạm DB chi nhánh (`pms_hkt1..4`). Đã kiểm tra chéo không tái phát lỗi cũ (**489/489** PHPUnit trên 43 suite liên quan + lỗi cũ theo dòng Excel, **44/44** FE Node tests, `npm run build` `6.68s`, **9/9** MariaDB 10.4 strict mode độc lập kèm bill Master & SP thật, `StayAudit` ca `controller-checkout-1` phòng 101 trả khách chính chuyển từ `4` sang khớp tuyệt đối `2 = 2 = 2 = 2 = 2` cả 5 báo cáo, review đối kháng 2 vòng xử lý triệt để **19/19** edge cases) và commit riêng 6 file Đợt 2 trên `kainning`.
  - **Thay đổi gần đây (Recent Changes)**:
    - [`GuestController.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Controllers/Api/GuestController.php): `SYS-LIFE-001` (`checkoutGuest` kiểm tra công nợ bill, khóa `BookingRoom::lockForUpdate()` + SAVEPOINT `wrap: true`, chặn phòng `STATUS_BOOKED`/khách đã rời, tự đóng phòng + `vacant_dirty` + `BookingStatusSyncService` dùng `stayOnly()` không kẹt khi có phòng `status=100`, giữ tương thích pivot legacy `status=0` trong phòng đang ở), `SYS-LIFE-002` (`restoreGuestCheckout` tính lại `adults = max(1, $activeAdults)` chống phình lặp, dọn `is_primary` sót, giữ nguyên Q3 Note 27/11 không ép `RoleUserReCheckout` và không chặn khác ngày), `SYS-LIFE-003` (checkout lẻ hạ `is_primary=0` trên khách rời phòng sau khi đóng dấu bill NULL Task 546, giữ nguyên `is_primary=1` khi trả hết phòng), `SYS-LIFE-004` (`CheckOutGuest_TransferBillPaidToPrimaryGuest=1` dùng `currentRoomBillsQuery` lọc `Edit=0` bỏ bill Master/phòng khác, xử lý `CustomerId2` `NULL/''/'0'`, sửa `RegisterID2` chỉ so sánh số nguyên tránh lỗi strict mode `1292`), `SYS-LIFE-005` (`addGuest` lưu thêm `title/id_type/id_issue_date/residence_type/guest_type`, chặn 422 trước khi đụng hồ sơ/cờ `is_primary` nếu khách đã out hoặc đang ở, bỏ khách rời phòng khỏi `adults` và giữ `adults` dự kiến trên `STATUS_BOOKED`; `removeGuest` trả 404 khi thiếu pivot, chặn 422 với lịch sử `2/3/4/100`, lọc `[2,3,4,100]` khi đếm `adults`).
    - [`BookingRoomController.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Controllers/Api/BookingRoomController.php) & [`BookingRoomMoveService.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/BookingRoomMoveService.php): `SYS-MOVE-001` (bỏ `[3,4,100]` chống phục sinh khách hủy, giữ mốc checkout gốc của khách `status=2` khi chuyển về `100` theo Task 555, chặn chuyển 0 khách đang ở, bảo đảm 1 `is_primary=1` ở cả nguồn/đích, `merge` không ghi đè khách đang ở sẵn phòng đích, xóa `checkout_by=null` khi khách cũ quay lại và chống đếm trùng `adults`), `SYS-MOVE-002` (gom chuẩn `activeRoomBillsQuery` `Edit=0` + giữ bill Master + an toàn strict mode `RegisterID2`, `available` chuyển đúng bill `NULL`/legacy và chuyển lẻ khách chính không cướp bill/thanh toán của khách phụ ở lại, `merge` bảo toàn Task 166 + Q4 `RoomMoveTest:825` đồng thời lọc `is_posted=0` & khác `RM`, `transferPayments` bỏ hóa đơn hủy `status IN (0,3)`, đồng bộ `booking_id` & `bookings.payment_value` ở cả 2 booking khi gộp khác booking, remap `guest_id` đồng bộ `CustomerId2` khi gộp khách chính), `SYS-MOVE-003` (bỏ `booking_date`, giữ `check_in_user`, thêm `stayOnly()` ở `merge`, chặn gộp từ `STATUS_BOOKED`, khóa `lockForUpdate()` theo thứ tự ID trong transaction, kiểm tra `$stillOccupied` trước khi gán `vacant_dirty`, chuẩn hóa `actualDaysStayed` theo `arrival_date` đoạn hiện tại), Bonus #3 (`update` bỏ `[2,3,4,100]` & dọn `is_primary` sót).
    - [`BookingRoom.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Models/BookingRoom.php) (`SYS-MOVE-004` `moveToRoom` bọc `DB::transaction`, kiểm tra `STATUS_CHECKED_IN`, loại `[3,4,100]` giữ Task 555, bỏ trẻ em `[2,3,4,100]` & đồng bộ `children_qty`/`babies`, chuyển bill phòng/thanh toán/hóa đơn/yêu cầu đặc biệt giữ Master, gán `vacant_dirty` khi hết người ở, đồng bộ `GuestStatusSyncService`/`BookingStatusSyncService`), [`BookingController.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Controllers/Api/BookingController.php) (Bonus #3 `update` bỏ `[2,3,4,100]` & dọn `is_primary` sót trên khách đã rời phòng), và [`Phase2StayLifecycleAndRoomMoveFixesTest.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Feature/Phase2StayLifecycleAndRoomMoveFixesTest.php).
  - **Rủi ro đã biết (Known Risks)**: Working tree trên `kainning` vẫn giữ phần chưa commit của Tasks `516/588/595`, `backend/tests/StayAudit/` và 2 file nhật ký dùng chung. Các lỗi có sẵn trên bộ test mở rộng SQLite ngoài phạm vi Đợt 2: `UndoCheckInValidationTest:236` & `DayUseCheckInRoomChargeTest` (fixture SQLite thiếu `booking_statuses`), `RoomMovesReportTest:34` (lệch dấu `,`/`.` sau commit `12d92af6`). **Phần 3** (`NightAuditSnapshotService`, migration SP báo cáo `StayAudit` / 66 báo cáo, `Guest.php` gender, `RoomStatusChangeLogService`, Day-Use `12:00`) chưa thực hiện.

- 2026-12-22 — Phần 0 (Đồng bộ `origin/main`) & Phần 1 / Đợt 1 (Sửa lỗi Hóa đơn, Thanh toán, Đặt cọc & Buồng phòng).
  - **Trạng thái hiện tại (Current Status)**: Hoàn tất **Phần 0** (merge sạch `origin/main` vào `kainning` tại `f4b54404`, `0` xung đột) và **Phần 1 / Đợt 1** trên đúng 4 controller (`PaymentController`, `SalesInvoiceController`, `BookingController`, `BookingRoomServiceController`) + bộ test mới `Phase1BillingPaymentHousekeepingFixesTest` (**11/11** PASS); không tràn phạm vi sang Đợt 2/3, không chạm DB chi nhánh (`pms_hkt1..4`). Đã kiểm tra chéo không tái phát lỗi cũ (**289/289** PHPUnit Đợt 1 + **285/285** Batch B `Row*`/`Checkout*`/`RoomMove`/`Permission`, **483** test đạt ở Batch A gồm `SalesInvoiceApiTest` 5/5 & `SalesInvoiceSettlementTest` 9/9, **13/13** MariaDB live SP, **13/13** & **31/31** FE Node tests, `npm run build` `6.30s`, review đối kháng 2 vòng `7/7` PASS) và commit riêng 5 file Đợt 1.
  - **Thay đổi gần đây (Recent Changes)**:
    - **Phần 0**: Merge `origin/main` (`ac6ae571`, `787f9267`, `25208dcd`) -> `f4b54404` giữ nguyên phần chưa commit của Tasks `516/588/595` & `backend/tests/StayAudit/`.
    - **Phần 1 (5 file commit riêng)**: [`PaymentController.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Controllers/Api/PaymentController.php) (`PAY-001` chặn hủy AC còn giải trừ + khóa giao dịch `destroyDebtSettlement`, `PAY-002` tạo dòng đảo `0đ` giữ `folio_id`/Row 494, `PAY-003` xóa breakdown `sales_invoices` về `0`, `PAY-004` đóng `HousekeepingServiceBill` thuần theo `BillServiceId` bảo toàn Task `562`, `PAY-005` luôn khóa quyền sở hữu Master kể cả bill chuyển booking + `service_bill_ids.* min:1`, `PAY-006` an toàn: `payment_value` chỉ cọc/ứng + chặn giải trừ trước ngày công nợ + chặn hóa đơn rỗng giữ hoàn cọc + `outlet` `MR/AC->RC` giới hạn 10 ký tự + `Schema::hasColumn` cho `pack1` mở khóa 14 test SQLite, `PAY-007` giữ `folio_id`/fallback `shift`), [`SalesInvoiceController.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Controllers/Api/SalesInvoiceController.php) (`PAY-003` mặc định loại `status IN (3,4)` kể cả `?status=` rỗng), [`BookingController.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Controllers/Api/BookingController.php) (`PAY-007` validate HTTT cọc, validate giờ đặt cọc chống cuộn giờ `25:99`, tự gán `shift`, đồng bộ `payment_value` gồm `DPR+AP`), [`BookingRoomServiceController.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Controllers/Api/BookingRoomServiceController.php) (`BILL-001` đảo dấu chính xác không `-0.0` & giữ `NULL` trên cả 7 luồng hủy/chuyển kể cả `ServiceBillDetail` âm, `BILL-002` dọn mirror Master + check `VATNumber` + `Pack1` hai chiều ở `applyRoomRateAdjustment`, `HK-001` ép NET `0đ` khi miễn phí, ghi đủ `BillTotalAmount` NET/thuế/phí/`FOCType`/`BillTime`/`BillShift`, không trùng `CL` khi sửa, tự đảo `CL` khi bỏ miễn phí, chặn sửa bill đã TT/VAT/hủy, đóng dấu dòng đảo HK), và [`Phase1BillingPaymentHousekeepingFixesTest.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Feature/Phase1BillingPaymentHousekeepingFixesTest.php).
  - **Rủi ro đã biết (Known Risks)**: Working tree trên `kainning` vẫn giữ phần chưa commit của Tasks `516/588/595`, `backend/tests/StayAudit/` và 2 file nhật ký dùng chung. Các lỗi có sẵn trước phiên này trên bộ test mở rộng SQLite (không liên quan Đợt 1): `BookingPrintAndExtraServiceRow348To351Test:293`, `BookingRoomControllerSectionFixesTest:172`, `BookingRoomPersistenceTest:25`, `SalesInvoicesReportTest:143`, `Tasks562_563_566_584ReportsTest:310`, `DepositsSaleStaticTableStyleTest:9`, lỗi trùng `hotel_configs.name` ở 3 test cũ (`BookingAllocationConsistencyTest`, `BookingFourSectionsTest`, `NoshowRoomEditRow514Test`), `RestoreBookingConflictTest` (FK SQLite) và `BookingPrintExportTest` (sandbox temp). Đợt 2 (`GuestController`, `BookingRoomController`, `BookingRoom`) và Đợt 3 (`NightAuditSnapshotService`, migration SP báo cáo) chưa thực hiện, chờ chốt lịch phối hợp đồng đội.

- 2026-12-22 — Tổng kiểm toán & đối chiếu chéo toàn bộ 66 báo cáo PMS và tách lỗi Báo cáo vs Chức năng hệ thống (xác minh 100x).
  - **Trạng thái hiện tại (Current Status)**: Đã kiểm toán chỉ-đọc đủ **66/66** báo cáo đang hoạt động trên MariaDB độc lập (**14** migration hệ thống + **429/429** migration chi nhánh, `0` lỗi), đối chiếu SP legacy SQL Server (Army/DTX/Navy), chạy tái lập **100 lần** (**6,700** lượt gọi SP, `0` sai lệch tính tất định, **33/33** kiểm tra đạt **100/100**) và chạy lại độc lập `backend/tests/StayAudit/run.py` (**160** ca, **94** ca lệch, `edge-combined` **100/100**). Chưa sửa mã chạy, migration hay DB vận hành; đang rà soát rủi ro hồi quy, xung đột nhánh và ràng buộc hệ thống trước khi sửa.
  - **Thay đổi gần đây (Recent Changes)**: Không sửa mã chạy/DB; chỉ ghi nhận kết quả kiểm toán. Phân loại 66 báo cáo sau đối chiếu chéo 4 nhóm nghiệp vụ: **39 `BOTH`** (lỗi SP/mẫu + ảnh hưởng lỗi chức năng hệ thống), **23 `REPORT_BUG`**, **1 `LEGACY_DIFF`** (`ROOM_MOVES`), **3 `PASS`** (`OOO_LOCK_HISTORY`, `OOS_LOCK_HISTORY`, `CANCELLED_INVOICES_PAYMENTS`); theo mức độ: **10 `CRITICAL`**, **40 `HIGH`**, **10 `MEDIUM`**, **3 `LOW`**, **3 `NONE`**. Xác minh **29 lỗi chức năng hệ thống & migration** (+ 2 thiếu hụt vận hành: mặc định Day-Use `CheckoutTime=12:00` và thiếu `RoomStatusChangeLogService::log()` ở nhiều luồng đổi trạng thái phòng): `SYS-LIFE-001..005` (`GuestController`), `SYS-MOVE-001..004` (`BookingRoomController::moveRoom`, `BookingRoomMoveService`, `BookingRoom::moveToRoom`), `SYS-GUEST-001..002` (`Guest.php` lệch mã `gender` và `guest_type`), `SYS-NA-001..006` (`NightAuditSnapshotService` `SP7000..SP7005` & `verifyInvariants`), `BILL-001..002`, `PAY-001..007`, `HK-001`, `RPT-SP-001`, `MIG-001` (xác nhận không có controller nào ghi `service_bills` với `Status=3, Edit=0`).
  - **Rủi ro đã biết (Known Risks)**: Nhánh hiện tại (`kainning` @ `410a4dd2`) đang đi sau `origin/main` (`25208dcd`) 4 commit của đồng đội (`ac6ae571`, `787f9267`, `25208dcd` chạm trực tiếp `GuestController.php`, `BookingRoom.php`, `RoomOccupancyStatisticsService.php`). Nhiều lỗi hệ thống gắn chặt với ràng buộc đã chốt từ các task trước (Task `545/546/547`, `555/556`, `NV18/705`, `562/566/610/624`, `308/508/512/526`, đồng bộ import legacy `SP1000/SP7000..SP7005/SP8042`), bắt buộc rà soát xung đột nhánh, ràng buộc dữ liệu cũ/UI và chạy test hồi quy trước khi quyết định sửa.

- 2026-12-22 — Đối chiếu phòng ở, khách ở và dự kiến ăn sáng ([kết quả và cách chạy](docs/reports/stay_audit_2026_12_22.md)).
  - **Trạng thái hiện tại (Current Status)** — Đã kiểm tra 7 báo cáo bằng dữ liệu giả trên MariaDB riêng. Ba báo cáo chính khớp 66/160 ca, 84 ca lệch số theo phòng hoặc dòng ăn sáng, 10 ca chỉ lệch chi tiết. Chưa sửa nghiệp vụ hay xác minh trên DB chi nhánh.
  - **Thay đổi gần đây (Recent Changes)** — Thêm `backend/tests/StayAudit/`. Chạy kết hợp trả khách phụ 101 và chuyển 405 sang 505 của BK25 100 lần, đều còn 5 người nhưng khách ở và ăn sáng tính 6. Trả khách chính 101 riêng cho kết quả phòng ở 4 thay vì 2.
  - **Rủi ro đã biết (Known Risks)** — Dòng đại diện cũ, lịch sử chuyển người trạng thái 100, ngày đi và phòng chờ nhận khác phạm vi giữa các báo cáo. Cần thống nhất phạm vi dự kiến với legacy trước khi sửa. Bộ Laravel mở rộng 78/79, lệch định dạng tiền trong `RoomForecastReportTest`.

- 2026-12-22 (Tasks `516`, `588`, `595` — Parity SSMS 100%, An toàn MySQL 8, Phân trang biểu đồ & UAT `pms_hkt1`):
  - **Trạng thái hiện tại (Current Status)**: Hoàn thiện 100% cả **3/3 task** (`516-A`, `588-A`, `595-A` + `595-Map-A`) không chỉnh sửa bất kỳ file code runtime dùng chung nào; đã migrate [`2026_12_22_100000_fix_tasks_516_588_595_reports_parity_and_mysql8.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_22_100000_fix_tasks_516_588_595_reports_parity_and_mysql8.php) đồng nhất lên đủ **7 DB** (`pms_hkt1..4`, `pms_parity_clone_navy`, `pms_parity_clone_army`, `pms_parity_clone_dtx`; MD5 SP khớp 100% `c94494364f` / `5104c524ab` / `4059c38190`; đã test `UP/ROLLBACK/RE-UP` trên `pms_hkt1` và `pms_parity_clone_navy`), đạt **0đ / 0 dòng lệch** đối soát SSMS trên cả 3 báo cáo và nạp fixture UAT sạch `UAT3R_*` trên `pms_hkt1`. Chờ người dùng nghiệm thu tay; **chưa commit**.
  - **Thay đổi gần đây (Recent Changes)**:
    - **Migration duy nhất (`1-connection`, idempotent/reversible) & 3 file `*_reference.php`**: [`2026_12_22_100000_fix_tasks_516_588_595_reports_parity_and_mysql8.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_22_100000_fix_tasks_516_588_595_reports_parity_and_mysql8.php) + [`expected_room_revenue_reference.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/expected_room_revenue_reference.php), [`revenue_army_reference.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/revenue_army_reference.php), [`total_revenue_reference.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/total_revenue_reference.php).
      - **Task 516 (`EXPECTED_ROOM_REVENUE_NIGHT_AUDIT` / `tpl #50`)**: Gắn mọi bill `RM` có `room_night_bills` (`is_room_night IN (0,1)`) chặt vào `rnb.date` (chặn bill phụ thu/late-out nhảy sang ngày trả phòng), dùng `EffectiveDepartureDate` thay `ActutalNumOfDays` (chặn đêm ảo sau `lateCheckIn`), tách Day Use dự kiến (`status IN (0,1)` + `is_day_use=1`) khỏi Day Use đã checkout không bill, bỏ dòng đã checkout `0.00` (`NV2941`) trong khi giữ nguyên phòng FOC đang lưu trú (`NV2717`, `NV2832`); nới rộng cột `ArrivalDate`/`DepartureDate` lên `10%` kèm `white-space: nowrap` và `RateTotal` lên `10%` trên `tpl #50` (tổng 11 cột `= 100%`).
      - **Task 588 (`REVENUE_ARMY` / `tpl #53`)**: Viết lại `rpt_revenue_army` an toàn 100% MySQL 8 (`0` `CREATE TEMPORARY TABLE ... AS` GTID `1786`, `0` mở lại bảng tạm `1137`, `0` lỗi collation `1267`, dùng vòng `WHILE` tạo `tmp_ra_dates`); bổ sung đầy đủ dịch vụ bổ sung chưa check-in (`booking_room_services` kể cả bản ghi `SP2102` có `is_posted=1, service_bill_id IS NULL`, `booking_child_breakfast_details` theo `Booking_BFChildSetServiceId`/`BD`, `BC` vào `BreakfastSurchargeToday`, fallback `extra_bed_qty * extra_bed_rate`, Day Use đang mở); giữ `COUNT(br.room_number)` đúng parity `sp_292`; nâng font `Roboto` trên `tpl #53`.
      - **Task 595 (`TOTAL_REVENUE` / `tpl #65`)**: Gắn `data-pms-keep-together="1"` trên `.tr-chart` (`content_html` & `content_json`), gỡ CSS ghi đè `display: table`/`table-row-group` trên Viewer/Print để khôi phục `display: flex` + chú giải 2 cột gọn (DomPDF giữ nguyên `#pms-pdf-override`), đồng bộ `total_revenue_reference.php`, vá join collation MySQL 8 trong `rpt_total_revenue`, tài liệu hóa bảng ánh xạ 18 cột & trường lọc `Khu` (`p_outlet`).
    - **Kiểm thử, UAT & Tài liệu**: Thêm [`Tasks516588595ReportsFixTest.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Feature/Tasks516588595ReportsFixTest.php), [`seed_uat_516_588_595.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/testing/seed_uat_516_588_595.php), cập nhật [`TotalRevenueReportTest.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Feature/TotalRevenueReportTest.php) & [`reportPagination.test.js`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reports/components/reportPagination.test.js), tạo/cập nhật [`expected_room_revenue_night_audit.md`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/reports/expected_room_revenue_night_audit.md), [`REVENUE_ARMY.md`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/reports/REVENUE_ARMY.md), [`total_revenue.md`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/reports/total_revenue.md).
    - **Kiểm chứng**: SSMS Navy `516` `2026-09-10` = `45/45` dòng, `21,489,550 === 21,489,550` (`0` lệch, `NV2941` đã loại, FOC `NV2717`/`NV2832` giữ nguyên); SSMS Army `588` 3 mốc `2026-08-01` (`48/48`, `180,272,554`), `2026-09-08` (`8/8`, `18,964,130`), `2026-09-10` (`39/39`, `90,709,060`, BK `999` `PrevDay = 6,650,000` hết lệch `-350,000`) = `0` ô lệch trên cả 17 cột; 7-DB smoke `rpt_revenue_army` `21/21` PASS (`0` lỗi SQL); SSMS Army `595` `2026-08-20` = `40,173,257.77 === 40,173,257.77` (`0` lệch cả 18 cột); UAT `pms_hkt1` đạt 100% (`516` `10/10` ca, `588` `5/5` ca, `595` 13 ngày + `Khu=GAL1`); xuất live `PDF/DOCX/XLSX` `9/9` PASS (`0` số dạng chuỗi, biểu đồ tròn PNG `180×180` nhúng đủ PDF/DOCX/XLSX); PHPUnit `45/45` passed (`2,086` assertions); FE Node `22/22` passed; `npm run build` (`7.84s`); `i18n:sync --missing=en` (`0` chuỗi mới thiếu `[en]`).
  - **Rủi ro đã biết (Known Risks)**: `pms_hkt1` đang giữ fixture UAT sạch phi-PII `UAT3R_*` (`bookings 99427..99435`, phòng `601..609`, gỡ bằng `php database/testing/seed_uat_516_588_595.php --clean`); `php artisan migrate:all --force` dừng ở DB tạm cũ `pms_codex_reports_20261130_174835_b5e392` thuộc migration cũ `2026_12_18_130000` (ngoài phạm vi, 7 DB vận hành/đối chiếu đã migrate sạch); `TcBcLt11AuditFixTest::test_starlet_totals_use_room_rev_and_hotel_config_for_avg_rate` có lỗi sẵn trước phiên này trên nhánh `kainning` (không liên quan); `TOTAL_REVENUE` `Tax` lệch `-0.0432` đ thập phân trên `pms_parity_clone_army` do làm tròn `decimal(15,2)` từng dòng so với kiểu `money` của SQL Server (`0` đ nguyên).

- 2026-12-21 (11 Task Báo cáo `R636`, `R637`, `R624`, `R525`, `R581`, `R593`, `R612`, `R630`, `R631`, `R632`, `R633` — Nền tảng Báo cáo/Designer, Parity SSMS Navy/Army, Excel 2 Sheet & UAT `pms_hkt1`):
  - **Trạng thái hiện tại (Current Status)**: Hoàn thiện 100% cả **11/11 task** theo kế hoạch đã duyệt (`implementation_plan.md`), đã migrate `3` migration mới lên đủ **18 DB** (`pms_hkt1..4`, `pms_parity_clone_navy`, `pms_parity_clone_army`, `pms_parity_clone_dtx`, v.v.), đạt **0đ lệch nghiệp vụ** vs SSMS trên `ProVistaNavyHotel` & `ProVistaArmyHotel`, nạp fixture UAT sạch phi-PII `UAT11_*` trên `pms_hkt1`, đồng bộ i18n & build FE sạch. Chờ người dùng nghiệm thu tay; **chưa commit**.
  - **Thay đổi gần đây (Recent Changes)**:
    - **Wave 1 — Nền tảng Backend & Frontend (file dùng chung đã duyệt)**: [`ReportDefinitionController.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Controllers/Api/ReportDefinitionController.php) (`generated_at` = `d/m/Y`, `RegisterID2` + `TWO_PERIOD_REVENUE` `data-pms-target="checkout" data-pms-room="{{row.CheckoutRoomId}}"`, nạp `detail_rows`/`detail_totals` cho `SALESPERSON_REVENUE_SUMMARY`), [`ReportExportService.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/Reports/ReportExportService.php) (`preparePdfHtml` DejaVu Sans cho mọi báo cáo + `buildSalespersonTwoSheetWorkbook`/`exportSalespersonTwoSheetXlsx` 2 sheet `Tổng hợp` 8 cột & `Chi tiết` 17 cột không Spa/Showroom), [`ReportSpreadsheetExportService.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/Reports/ReportSpreadsheetExportService.php) (bật mặc định số thực & `%` native, opt-out `pms-excel-numeric:off`), [`TemplateRendererService.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/TemplateRendererService.php) (số `,`/`.` thống nhất + giữ `legacy-comma` 0 lẻ & `en-us-decimal`, `.hotel-information` `10.5px`), [`NightAuditSnapshotService.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/NightAuditSnapshotService.php) (`captureCompanyOccupancyReport` dùng `countOooRoomsForDate()` & chặn bill `RM` bổ sung thổi phồng `room_night`), [`SalespersonRevenueDataAdapter.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/Reports/SalespersonRevenueDataAdapter.php). Frontend: `keep-alive` báo cáo (`router/index.js`, `App.vue`, `ManagementPage.vue`, `FrontDeskPage.vue`, `HousekeepingPage.vue`, `RoomMapPage.vue`), [`ReportsPage.vue`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reports/ReportsPage.vue) (nút thu gọn sidebar `H525` lưu theo user, ẩn mã `rpt_*`, xuất ảnh PNG, mở `Mã ĐK` cùng tab giữ nguyên module & kiểm quyền, `defaultParametersForReport` theo `template.parameter_defaults`), [`ReportViewer.vue`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reports/components/ReportViewer.vue) & [`reportPagination.js`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reports/components/reportPagination.js) (Zoom mặc định `120%` lưu theo user, PNG export, lưu vị trí cuộn/trang theo tab), [`SalespersonRevenuePanel.vue`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reports/components/SalespersonRevenuePanel.vue) (mới, Master–Detail `H632`), [`TemplateEditorModal.vue`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/hotel/TemplateEditorModal.vue) (nút `Hoàn tác`/`Làm lại`, đồng bộ `parameter_ui_schema` khi bật/tắt điều kiện, colspan động).
    - **Wave 2–5 — 3 Migrations & 6 mẫu `*_reference.php`**: [`2026_12_21_100000_fix_dk14_dk13_move_chain_and_date_range.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_21_100000_fix_dk14_dk13_move_chain_and_date_range.php), [`2026_12_21_110000_fix_two_period_service_detail_due_out.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_21_110000_fix_two_period_service_detail_due_out.php), [`2026_12_21_120000_fix_company_occupancy_and_salesperson_revenue.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_21_120000_fix_company_occupancy_and_salesperson_revenue.php); cập nhật [`booking_rooms.md`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/database_mapping/tables/booking_rooms.md), [`tasks_11_reports_completion_2026_12_21.md`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/reports/tasks_11_reports_completion_2026_12_21.md), bổ sung [`seed_uat_11_reports.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/testing/seed_uat_11_reports.php), 4 suite PHPUnit mới, 2 suite FE mới, đồng bộ `ui-strings.json` + `en.json` (+31 khóa) + `i18n:sync`.
    - **Kiểm chứng**: SSMS Navy (`DK14=DK13=262`, `TWO_PERIOD=576/249,505,954`, `SERVICE_DETAIL=1/200,000`, `DUE_OUT=4/4`, `COMPANY_OCC=15/48RN/2FOC/22,788,250 RM/200,000 Oth` = **0đ lệch**, `COMPANY_OCC` quá khứ `2026-09-05` fallback `56 RN/29,274,231`, `SALESPERSON StayNight sys` `48 RN/2 FOC/Rev 22,988,250/NoTax 22,973,435` = **0đ lệch `sp_158`**), SSMS Army (`DK14=DK13=100`, `DUE_OUT=4/4`, `TWO_PERIOD=190/197,595,922`, `SALESPERSON Arrival sys` `KD2/2 RN/1,500,660` = **0đ lệch `sp_158`**); PHPUnit `72/72` passed (`513` assertions); FE Node tests `29/29` passed; kiểm toán Excel `0` `%` chuỗi & `0` ô tiền chuỗi + 2 sheet `Tổng hợp`/`Chi tiết`; `npm run build` `8.04s`.
  - **Rủi ro đã biết (Known Risks)**: `pms_hkt1` đang giữ fixture UAT sạch `UAT11_*` (`bookings 99410..99417`, phòng `104/110/111/112/203/204/209/210/211/212/301/302`, gỡ bằng `php database/testing/seed_uat_11_reports.php --clean`); `CompanyOccupancyDetailReportTest::test_runtime_data_cross_validation_with_summary_report` kiểm tra ngày `2026-08-20` vốn không còn dữ liệu trên snapshot `pms_hkt1` hiện tại (`0` dòng `bookings`/`service_bills`/`snapshots` cho `2026-08-20` — lỗi có sẵn trước phiên này); các test có sẵn ngoài phạm vi (`TemplateEditorModalVisibility.test.js:67`, `RevenueReports154To168MigrationTest`, `ReportExportServiceTest` sandbox `is_readable()`) không liên quan và không bị hồi quy.

- 2026-12-19 (`TC_BC_LT_01, 03–06, 08–12` — Hoàn thiện 44 báo cáo Lễ tân & 25 task HKT tiếp nối phiên Codex `01a286f2`):
  - **Trạng thái hiện tại (Current Status)**: Hoàn tất kỹ thuật toàn bộ phần khả thi của **44 báo cáo** (Waves `0–6`, trừ `COMPANY_OCCUPANCY*` loại trừ và SP `SALESPERSON_*` phụ thuộc `rpt_company_occupancy_items`); đạt **`421` migrations** (`0` lỗi, đã test `UP/DOWN/RE-UP` trên `navy`) trên cả `pms_hkt1..4` và `pms_parity_clone_army/navy/dtx`. Không sửa file runtime dùng chung, không đụng `TC_BC_LT_07`, chưa commit.
  - **Thay đổi gần đây (Recent Changes)**:
    - Áp 7 migration của Codex (`2026_12_19_010000..041000` + `HkInvoiceProcedures.php`) và bổ sung 3 migration mới (1-connection, idempotent/reversible): [`2026_12_19_200000_fix_tc44_wave1_wave2_wave3_parity.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_19_200000_fix_tc44_wave1_wave2_wave3_parity.php) (`Task 516` day-use `650k->470k` & lọc booking xóa/hủy, `Task 609` `DEPOSITS_SALE` chỉ lấy `pack2='DPR'` + default `MR`, `Task 590/609` `p_show_company` `ui_only=false`, `Task 611` `Room1` ` - R:` + lọc ngày hủy + group ngày tạo + khử 8 cặp `PAYMENT` hai chiều trùng + ẩn `p_show_dep_date`, `R324/R327` `CheckoutDate`, đủ `sample_parameters`, tăng `max_rows`), [`2026_12_19_210000_fix_tc44_wave4_wave5_parity.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_19_210000_fix_tc44_wave4_wave5_parity.php) (`Task 634` seed `NightAuditReport_*` theo `SP1610` + bỏ fallback `Revenue` + `ADR` quá khứ + `OOO` auto-unlock + `rs.booking_status_id`, `Task 627` `tmp_st_locks` gồm khóa `Done/system` + `brs.deleted_at IS NULL`, `Task 589/593/594` đồng bộ phòng khi chuyển bill Master khác booking), [`2026_12_19_220000_polish_tc44_templates.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_19_220000_polish_tc44_templates.php) (snapshot `template_versions`, sửa `colspan` `RECEPTION_CASHIER_SHIFT` `with_company` `8+1+2` / `2+5+1+1+2`, `DAILY_SUMMARY` `NGÀY {{parameters.p_date}}` + `td[data-bold="1"]`, `Roboto 12px` cho 3 mẫu; giữ `en-us-decimal` trên `STARLET`/`MANAGEMENT`).
    - Đồng bộ 3 mẫu `*_reference.php` (`daily_summary_reference.php`, `reception_cashier_shift_reference.php`, `expected_room_revenue_reference.php`), sửa [`OooLockHistoryReportTest.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Feature/OooLockHistoryReportTest.php#L29), thêm [`TcBcLt44ReportsParityTest.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Feature/TcBcLt44ReportsParityTest.php), ghi [`tc_bc_lt_44_completion_2026_12_18.md`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/reports/tc_bc_lt_44_completion_2026_12_18.md) & [`tc_bc_lt_44_config_defaults.md`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/hardcoded/tc_bc_lt_44_config_defaults.md).
    - **Kiểm chứng**: SSMS khớp 100% (`MINIBAR` Army `289/14,580,000`, `EXPECTED_ROOM_REV` Navy `21,489,550`, `CANCEL_BILL` Navy `22/3,088,560`, `CANCEL_PAY` Navy `19/27,520,530`, `DAILY_SUMMARY` Navy `22/22` dòng & `ADR 552,396`, `RETURNING_GUESTS` Navy `236/434,580,943`, `DK13` `1,424`, `STARLET` Navy `1,225,666,262` / Army lệch `1` đ, `DEPOSITS_SALE` `FO` `130` cọc `non_dpr=0`); controller `44/44` PASS (`miss_sample=0`); export `30/30` HTTP `200` (`openpyxl` `10/10` XLSX `str_num=0, bad=0`); PHPUnit Feature `66 passed, 2 skipped, 0 failed` + `ExpectedRoomRevenueSplitBillTest` `1/1` sau `200000` + `Unit/Reports` `124/129` (5 lỗi có sẵn); `npm run build` `12.41s`; đã xóa 6 DB tạm `pms_qa44_*`.
  - **Rủi ro đã biết (Known Risks)**: `pms_hkt1` đang giữ thêm fixture UAT `UAT44_` (`bookings 99401..99404`, `guests UAT44_G1`, gỡ bằng `seed_uat_tc44.php --clean`); `SALESPERSON_*` (`R319/R320`) còn chặn trên `rpt_company_occupancy_items` (không đụng theo yêu cầu); `DBMaster` thiếu trên SSMS cho `sp_212/sp_294/sp_284`; `LAUNDRY_BY_PRODUCT` lệch `48,750` đ do bug trừ giảm giá 2 lần của legacy `vw_040:58`; `DAILY_FRONTDESK` lệch `1` lượt đến (`G0005620` tự trỏ `MoveRoom=Ma`); 4 script QA untracked của Codex dưới `backend/scripts/` giữ nguyên chờ quyết định trước khi commit; `CANCELLED_ROOMS.sample_parameters.p_division` vẫn là `""` (đa chi nhánh).

- 2026-12-19 (`TC_BC_LT_07` — Hoàn thiện parity SSMS theo `D1–D10`, nạp `SP7003`/`SP7005`, UAT fixture & export `pms_hkt1..4`):
  - **Trạng thái hiện tại (Current Status)**: Hoàn tất `20/20` báo cáo `TC_BC_LT_07` về mặt kỹ thuật (code, SP, mẫu in, migration, đối chiếu SSMS tự động, UAT controller/export); đạt **`411` migrations** (`0` lỗi) trên cả `pms_hkt1..4` và `pms_parity_clone_army/navy/dtx` (đã test `UP/DOWN/RE-UP` trên `navy`). Chờ HKT nghiệm thu tay trên UI trình duyệt; chưa commit.
  - **Thay đổi gần đây (Recent Changes)**:
    - **File dùng chung & dịch vụ đã duyệt**: [`2026_12_16_100000_fix_day_use_posted_room_counted_twice.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_16_100000_fix_day_use_posted_room_counted_twice.php) (`D9`, no-op `rpt_room_forecast` khi đã có `has_rm`), [`NightAuditSnapshotService.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/NightAuditSnapshotService.php) (`countOooRoomsForDate()` tính cả khóa Night Audit tự mở `is_active=2, status='Done', unlock_username='system'`), [`RoomForecastDataAdapter.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/Reports/RoomForecastDataAdapter.php) (`D6`, `AvgRate` = `RM` khi `AverageRoomRateIncludedOthersRoomRevenue=0`), [`ReportDefinitionController.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Controllers/Api/ReportDefinitionController.php) (thêm `'BookingCodeDisplay'` vào `markBookingReferences()`), [`import_ssms_to_mysql.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/scripts/import_ssms_to_mysql.php) (`D8`, `--only-snapshots` nạp `SP7003`/`SP7005`), cập nhật [`TABLE_MAP.md`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/database_mapping/TABLE_MAP.md) & `tables/*.md`.
    - **4 Migrations mới & 6 mẫu `*_reference.php`**: [`2026_12_19_100000_seed_missing_tc_bc_lt_07_hotel_configs.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_19_100000_seed_missing_tc_bc_lt_07_hotel_configs.php) (`insertOrIgnore` 10 khóa `hotel_configs`; `pms_hkt1` `operationdate='2026-08-05'`), [`2026_12_19_110000_fix_tc_bc_lt_07_forecast_weekly_breakfast_parity.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_19_110000_fix_tc_bc_lt_07_forecast_weekly_breakfast_parity.php) (khắc phục `ONLY_FULL_GROUP_BY`, lọc `±7d`, `tmp_rf_brs` dùng `service_bill_id IS NULL AND posted_at IS NULL`, cutoff `ExpectedBreakfastDayUseCutoffTime` `D4`, `WEEKLY` `adults+children_qty`), [`2026_12_19_120000_fix_tc_bc_lt_07_stays_guests_room_lists_parity.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_19_120000_fix_tc_bc_lt_07_stays_guests_room_lists_parity.php) (13 SP: `D1` giữ `is_availability`, `D2` `TachFOC='0'`/`Rate=0`, `D3` bỏ `is_day_use=1`, `D7` `p_actual=true`, tối ưu `EXTRA_BED` DTX `~5,000ms -> 205ms`, `UNION ALL` `booking_child_breakfast_details` ở `SUPPLEMENTARY_SERVICES`), [`2026_12_19_130000_polish_tc_bc_lt_07_templates.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_19_130000_polish_tc_bc_lt_07_templates.php) (`COMPLIMENTARY` 11 cột, `DAY_USE` 9 cột `N.Lớn/T.Em`, `tfoot`, bỏ `Tổng số dòng`). Thêm [`NightAuditRoomLockSnapshotTest.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Feature/NightAuditRoomLockSnapshotTest.php) (`3/3`), cập nhật 4 test (`ComplimentaryRooms`, `DayUseRooms`, `DepartingRooms`, `TcBcLt07RoomReportsParityTest` `6/6`), thêm 1 khóa EN vào [`en.json`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/data/i18n/en.json) (`7255 -> 7256`) + `i18n:sync` (`id=7425`).
    - **Kiểm chứng**: Đối chiếu SSMS `33/33` `OK` (`ROOM_FORECAST` DTX `3/3` + `1,437ms`/30d, Navy `11/15` & Army `4/6` `0` lệch tài chính/phòng/`BF=0`, `WEEKLY` khớp `FORECAST`, `EXPECTED_BREAKFAST` Army `67=67` / `142=142`, `COMPLIMENTARY` Navy `46=46` / Army `17=17`, `ROOM_MOVES` `5=5`, `NO_SHOW_BY_DAY` `35=35`, `ROOM_STATUS_HISTORY` `338=338`); nạp `SP7003`/`SP7005` trên 3 clone; UAT controller `44/44` (`22` mẫu × 2 DB), export `48/48` (PDF/XLSX/DOCX), `openpyxl` `16/16` XLSX (`suspect_dates=0`, `2/2` & `2/1` giữ chuỗi `s`), fixture `UAT_TC07_` `18/18` PASS, `npm run build` (`8.14s`), PHPUnit `74/74` + chạy lại `17/20` (`3` skipped MySQL-only ở `RoomForecastRevenueConfigTest`). Chi tiết tại [tc_bc_lt_07_completion_2026_12_18.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/reports/tc_bc_lt_07_completion_2026_12_18.md).
  - **Rủi ro đã biết (Known Risks)**: `NightAuditSnapshotService.php:267` (`captureCompanyOccupancyReport`) vẫn dùng `where('is_active', 1)`; `NO_SHOW` (`D332`, `D10`) lệch `20` vs `24` (`bl.Date IS NOT NULL`), giữ nguyên do HKT đã duyệt `10/12`; `sp_297` thiếu trên cả 3 SSMS, `EARLY_CHECKOUT_ROOMS`/`EXTRA_BED` không có SP legacy; `RoomForecastRevenueConfigTest.php:115` (`TC_BC_BP_02`, skip trên SQLite) còn kỳ vọng `(RM + RMDay) / RoomSales` thay vì `RM / RoomSales` (`D6`); `pms_hkt1` `hotel_settings.room_number=131` lệch `180` phòng bán và đang giữ fixture `UAT_TC07_` (`99001..99007`, gỡ bằng `--clean`); tồn tại các file untracked ngoài phạm vi (`2026_12_19_010000..041000`, `report_patches/`, `qa44_*`, `qa_hk_*`, `verify_guest_reports_*`) không đụng và chưa migrate.

- 2026-12-18 (`TC_BC_LT_07` — Hoàn thiện 20/20 báo cáo phòng Lễ tân, đối chiếu SSMS Army/Navy/DTX, tương thích MySQL 8 & UAT `pms_hkt1..4`):
  - **Trạng thái hiện tại (Current Status)**: Hoàn thiện 100% nhóm `TC_BC_LT_07` (`D328–D347`, 20 báo cáo: 16 chỉnh sửa/đồng bộ SP + mẫu in, 4 giữ nguyên đã xanh `NO_SHOW`, `NO_SHOW_BY_DAY`, `ROOM_STATUS_HISTORY`, `SUPPLEMENTARY_SERVICES`), đã migrate đủ `401` migrations trên cả `pms_hkt1..4` và 3 DB clone (`pms_parity_clone_army/navy/dtx`), `0` rủi ro mở lại bảng tạm MySQL 8 trên 22 SP, `16/16` SP chạy qua `ONLY_FULL_GROUP_BY` trên DTX, nạp dữ liệu UAT phi-PII `[UAT-TC07]` (`id=16, 17`) và kiểm thử live API/HTML/PDF/XLSX/DOCX **`28/28` PASS**.
  - **Thay đổi gần đây (Recent Changes)**:
    - **File dùng chung đã duyệt**: [`TemplateRendererService.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/TemplateRendererService.php) (opt-in `data-group-skip-empty="1"`), [`RoomForecastDataAdapter.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/Reports/RoomForecastDataAdapter.php) (mới, tổng kỳ có trọng số `forecast_totals.*` theo `AverageRoomRateIncludedOthersRoomRevenue`), [`ReportDatasetEnricher.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/Reports/ReportDatasetEnricher.php), [`reportPagination.js`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reports/components/reportPagination.js) & [`reportPagination.test.js`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reports/components/reportPagination.test.js) (opt-in `data-pms-keep-together`).
    - **3 Migrations & 13 mẫu `*_reference.php`**: [`2026_12_18_100000_complete_tc_bc_lt_07_wave1_room_lists.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_18_100000_complete_tc_bc_lt_07_wave1_room_lists.php), [`2026_12_18_110000_complete_tc_bc_lt_07_wave2_stays_and_guests.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_18_110000_complete_tc_bc_lt_07_wave2_stays_and_guests.php), [`2026_12_18_120000_complete_tc_bc_lt_07_wave3_breakfast_and_forecast.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_18_120000_complete_tc_bc_lt_07_wave3_breakfast_and_forecast.php); vá MySQL 8 Error 1137 ở `rpt_expected_breakfast_2`, gộp dọc `Ghi Chú` (`data-merge-cols="9"`) + `p_show_booking` (`ui_only: false`) + `UNION ALL` trẻ em/em bé + header ngang `Tổng số đêm` + khách checkout lẻ (`brg.status=2`) ở `CHECKED_IN/OUT_GUESTS`, sửa `DAY_USE` (`COALESCE(CheckoutDate, departure_date)` + `ActutalNumOfDays=0`, không ép `is_day_use=1`), sửa `ROOM_FORECAST` `FOCAll` theo giá đêm thực tế (`rnb`/`CL`/`brs`) + chống vòng lặp `move_room`, tối ưu `EXTRA_BED` DTX (`12,082ms -> 5,000ms`), thêm [`TcBcLt07RoomReportsParityTest.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Feature/TcBcLt07RoomReportsParityTest.php) & cập nhật 9 test hồi quy (`90/90` PASS), FE (`17/17` node tests, `npm run build` `6.06s`), đồng bộ i18n (`+15` khóa `en.json` + `i18n:sync`). Chi tiết tại [tc_bc_lt_07_completion_2026_12_18.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/reports/tc_bc_lt_07_completion_2026_12_18.md).
  - **Rủi ro đã biết (Known Risks)**: `pms_hkt1` đang giữ thêm 2 booking UAT phi-PII `[UAT-TC07]` (`id=16, 17`, phòng `1001–1008`) để nghiệm thu tay; DB clone legacy lệch `-1` ngày ở `departure_date = CheckoutDate - 1` gây sai lệch phần `DEPARTING`/`DUE_OUT` và tương lai `ROOM_FORECAST` Navy (`OccRooms 807 vs 837`, `FOCAll 9 vs 23`) trong khi `BookingRoom` thực tế luôn giữ `departure_date = CheckoutDate`; `pms_hkt1` chưa cấu hình `hotel_configs.operationdate` nên `ROOM_FORECAST`/`WEEKLY_ROOM_REPORT` kẹp ngày bắt đầu về `2026-08-30`; caller API trực tiếp của `CHECKED_IN/OUT_GUESTS` cần truyền `p_show_booking` (UI gửi mặc định `true` vì `ui_only: false`); chưa commit chờ người dùng xác nhận.

- 2026-12-17 (`TC_BC_LT_01` & `TC_BC_LT_04` — Hoàn thiện 11 báo cáo Công nợ & Doanh thu, sửa lỗi thuế tạo bill HK, đối chiếu SSMS Army/Navy & UAT `pms_hkt1..4`):
  - **Trạng thái hiện tại (Current Status)**: Hoàn thiện 100% cả **11/11** báo cáo thuộc `TC_BC_LT_01` (`COMPANY_DEBT`, `PAID_COMPANY_DEBTS`) và `TC_BC_LT_04` (`REVENUE_ARMY`, `REVENUE_BY_DEPARTURE_DATE`, `RECEPTION_REVENUE_ARMY`, `SUMMARY_SERVICE_INVOICES`, `DAILY_SUMMARY`, `TWO_PERIOD_REVENUE`, `SALESPERSON_REVENUE_SUMMARY`, `SALESPERSON_REVENUE_DETAIL`, `UNPAID_SERVICE_BILLS`), đã migrate đủ `398` migrations trên `pms_hkt1..4` và 3 clone đối chiếu SSMS (`pms_parity_clone_army/navy/dtx`), nạp dữ liệu UAT thực tế trên `pms_hkt1` và kiểm thử API/HTML/PDF/XLSX/DOCX `12/12` đạt.
  - **Thay đổi gần đây (Recent Changes)**:
    - **Task 624 (Lỗi gốc thuế bill HK + fallback báo cáo)**: [`BookingRoomServiceController.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Controllers/Api/BookingRoomServiceController.php) thêm `resolveNewHousekeepingBillTaxProfile()` fallback `housekeeping_outlets` → `hotel_services` → sản phẩm khi outlet mặc định `0/0/0`; migration `100000` đồng bộ `housekeeping_outlets` (`MB/LA/BR` = `5% SC / 8% VAT`); các SP `rpt_two_period_revenue`, `rpt_unpaid_service_bills`, `rpt_summary_service_invoices`, `rpt_reception_revenue_army` bổ sung fallback thuế/phí 3 tầng.
    - **Nền tảng dùng chung đã duyệt**: [`TemplateRendererService.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/TemplateRendererService.php) (hỗ trợ `data-merge-key`/`data-merge-cols` `rowspan` + `data-pms-merged-continuation`), [`ReportDefinitionController.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Controllers/Api/ReportDefinitionController.php) (nhấp đúp mở `checkout` + `CheckoutRoomId` cho `PAID_COMPANY_DEBTS`, `SUMMARY_SERVICE_INVOICES`, `UNPAID_SERVICE_BILLS`), [`ReportDatasetEnricher.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/Reports/ReportDatasetEnricher.php), [`PaidCompanyDebtsDataAdapter.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/Reports/PaidCompanyDebtsDataAdapter.php), [`SalespersonRevenueDataAdapter.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/Reports/SalespersonRevenueDataAdapter.php), [`ReportsPage.vue`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reports/ReportsPage.vue) (searchable `select`/`multi-select` + `Chọn tất cả`/`Bỏ chọn tất cả`/`×` reset đúng `'0'`/`''` + đóng khi click ngoài/`Esc`), [`reportPagination.js`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reports/components/reportPagination.js) (chống cắt giữa `rowspan`).
    - **3 Migrations mới**: [`2026_12_17_100000_complete_tc_bc_lt_01_paid_company_debts_and_hk_tax.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_17_100000_complete_tc_bc_lt_01_paid_company_debts_and_hk_tax.php), [`2026_12_17_110000_complete_tc_bc_lt_04_group_a_hkt_tasks.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_17_110000_complete_tc_bc_lt_04_group_a_hkt_tasks.php), [`2026_12_17_120000_complete_tc_bc_lt_04_group_b_parity.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_17_120000_complete_tc_bc_lt_04_group_b_parity.php) (tối ưu bảng tạm `tmp_rbd_*` join `guests.id` `VARCHAR(50)` giúp `REVENUE_BY_DEPARTURE_DATE` tăng tốc `~190x` xuống `347–475ms`, `SALESPERSON_*` xuống `119–296ms`), cập nhật 8 file `*_reference.php`, thêm [`TcBcLt01And04ParityReportTest.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Feature/TcBcLt01And04ParityReportTest.php), mở rộng [`BookingRoomServiceFolioTest.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Feature/BookingRoomServiceFolioTest.php), [`PaidCompanyDebtsReportTest.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Feature/PaidCompanyDebtsReportTest.php), [`ReportsPageWorkspace.test.js`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reports/ReportsPageWorkspace.test.js), [`reportPagination.test.js`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reports/components/reportPagination.test.js), đồng bộ i18n (`ui-strings.json`, `en.json`, `i18n:sync`) và ghim snapshot Excel `ec71bfa0658ba939`. Chi tiết tại [tc_bc_lt_01_04_completion_2026_12_17.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/reports/tc_bc_lt_01_04_completion_2026_12_17.md).
  - **Rủi ro đã biết (Known Risks)**: `pms_hkt1` hiện giữ thêm 2 booking UAT gắn nhãn `[UAT-TC0104]` (`id=13, 14`) phục vụ nghiệm thu tay; `pms_hkt2..4` đã migrate đủ `398` migrations nhưng chưa có dữ liệu booking; `housekeeping_outlets` dòng `AM` (Amenity) giữ `0/0/0` vì `hotel_services` chưa có mã `AM` (tuy nhiên `resolveNewHousekeepingBillTaxProfile()` đã quét đủ mọi dòng `$items` nên bill `AM` dùng `40/40` sản phẩm có sẵn vẫn tự nhận `5% SC / 10% VAT`); `frontend/scripts/extract-i18n.mjs` chưa thêm `NL`/`TE` vào `UNACCENTED_LABELS` vì không nằm trong danh sách file dùng chung đã duyệt (đã có sẵn bản dịch trong `en.json`); trên DTX (`39k` bill) `rpt_company_debt_legacy_dtx_v2` (giữ nguyên bản 14–16/12 theo quyết định #3) chạy `100.8s` (`REVENUE_ARMY` đã tối ưu giảm `39s -> 450ms`); lỗi có sẵn ngoài phạm vi trên nhánh `kainning` (`RevenueReports154To168MigrationTest` dòng 158 trên `company_occupancy_reference.php` thiếu `RevenuePercentage`) không liên quan và chưa đụng vào; khác biệt có chủ đích so với lỗi legacy SSMS đã ghi rõ trong tài liệu báo cáo (`RECEPTION_REVENUE_ARMY` lấy cả `FO+HK` + `LEFT JOIN` theo Task 594, `UNPAID_SERVICE_BILLS` bỏ nhân 3 dòng theo Task 622, `TWO_PERIOD_REVENUE` fallback thuế theo Task 624, `SALESPERSON` sửa bug `ISNULL(SalesPerson, SalesPerson)` của `sp_158` và lỗi ưu tiên `OR` của `sp_155`).

- 2026-12-16 (`TC_BC_LT_11` Hoàn thiện tồn đọng `2026_12_16_150000` & đồng bộ `pms_hkt1..4`):
  - **Trạng thái hiện tại (Current Status)**: Hoàn thiện 100% các bug live và đồng bộ FE/Export còn lại cho `12/12` báo cáo lễ tân `TC_BC_LT_11` trên cả 4 DB chi nhánh (`pms_hkt1`, `pms_hkt2`, `pms_hkt3`, `pms_hkt4`).
  - **Thay đổi gần đây (Recent Changes)**:
    - Thêm migration [`2026_12_16_150000_fix_remaining_tc_bc_lt_11_bugs.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_16_150000_fix_remaining_tc_bc_lt_11_bugs.php) (và áp đủ `7` migration `tc_bc_lt_11` lên `pms_hkt2..4`): vá `rpt_starlet_room_forecast` (bỏ trừ BF 2 lần; cộng gộp bill `RM` thủ công không `rnb` trên `>= v_system_date` và `pr.rev_all + future_rm_rev`), vá `rpt_management_revenue_statistics` (`FB-02` bỏ cứng `Outlet='RC'`), vá `rpt_service_revenue_detail` (lọc `p_department` đồng bộ `sp_134` khi không lọc outlet/dịch vụ), cập nhật `.hotel-header` + Title Case `TH` (`TPL #46, #47, #65, #66` & 4 `*_reference.php`).
    - [`TotalRevenueDataAdapter.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/Reports/TotalRevenueDataAdapter.php): đổi `d-m-Y` -> `d/m/Y`, `%` dấu chấm (`50.66%`), Title Case `COLUMNS` (+ `en.json` & `i18n:sync`).
    - File dùng chung đã duyệt sửa theo [`implementation_plan.md`](file:///C:/Users/Nguyen%20Tho%20Thang/.gemini/antigravity/brain/c52d6549-a7c7-47b0-809b-adda3ec3d683/implementation_plan.md): tách [`TotalRevenuePieRasterizer.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/Reports/TotalRevenuePieRasterizer.php), cập nhật [`ReportExportService.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/Reports/ReportExportService.php) & [`ReportSpreadsheetExportService.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/Reports/ReportSpreadsheetExportService.php) (nhúng logo mọi layout header + `MemoryDrawing` SVG pie `2img` trong XLSX), thêm nút `PDF`/`Word` trên [`ReportsPage.vue`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reports/ReportsPage.vue#L1071-L1074), hỗ trợ gõ tay `dd/mm/yyyy` + nút `x` + `text-xs` trên [`ReportDateRangePicker.vue`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/components/ReportDateRangePicker.vue#L243-L280).
    - Bổ sung test trong [`TcBcLt11AuditFixTest.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Feature/TcBcLt11AuditFixTest.php), [`TotalRevenueReportTest.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Feature/TotalRevenueReportTest.php), [`tc-bc-lt-11-ui.test.js`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/tests/tc-bc-lt-11-ui.test.js); cập nhật [`deposits_sale.md`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/reports/deposits_sale.md) & [`tc_bc_lt_11_implementation_2026_12_15.md`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/reports/tc_bc_lt_11_implementation_2026_12_15.md).
  - **Rủi ro đã biết (Known Risks)**: `pms_hkt2..4` chưa có dữ liệu booking (`bookings=0`), mới xác minh migration sạch `7/7`; các điểm khác biệt giữ nguyên theo design mới (`D365` pivot 1 bảng, `D366` 3 bảng khi bật chi tiết VN, `D352` giữ bảng 17 cột `sp_039` kèm `AC`, `TemplateRendererService` giữ nguyên rule chung) sẽ điều chỉnh riêng nếu khách sạn/chi nhánh yêu cầu.

- 2026-12-16 — Task 526 và TC_BC_LT_12.
  - **Trạng thái hiện tại (Current Status)**: Task 526 đạt kiểm tra reload HKT1 ở Đăng ký và Inhouse cho mã cố định 0đ và mã theo ngày 800.000đ/đêm, gồm đêm thiếu RM. Booking dùng cho ca Đăng ký chưa gán phòng hoặc phát sinh giao dịch, đã dọn bằng xóa mềm.
  - **Thay đổi gần đây (Recent Changes)**: Task 590/D357 sửa bộ lọc Bộ phận/Người dùng, đích Hóa đơn phòng/Master, vị trí Công ty và phân trang bảng phân bổ tiền tệ. D358 thêm lọc Cọc đã sử dụng trong kỳ theo ngày thanh toán hóa đơn. Ghi nhận 19 kiểm thử PHP, 27 kiểm thử Node, build frontend, migration/rollback MySQL QA và mẫu 64 dòng trong hai ngày qua trình xem/PDF. [Chi tiết báo cáo](docs/reports/tc_bc_lt_12_cashier_and_deposits.md).
  - **Rủi ro đã biết (Known Risks)**: Migration báo cáo chưa áp HKT1. Còn đối chiếu số tiền đặt cọc ngày 04/09/2026 với dữ liệu có phát sinh.

- 2026-12-16 (`TC_BC_LT_11` 100% SSMS Parity & FE Design System — `2026_12_16_120000`):
  - **Trạng thái hiện tại (Current Status)**: Hoàn tất dứt điểm toàn bộ chênh lệch SSMS còn lại ở 12 báo cáo lễ tân `TC_BC_LT_11` (`D352–D356`, `D365–D371`) và chuẩn hóa CSS `Roboto` / `font-size >= 12px` / `<th>` cho 12 mẫu riêng trên `pms_hkt1` (`pms_hkt2..4` giữ nguyên theo duyệt).
  - **Thay đổi gần đây (Recent Changes)**:
    - Thêm migration [`2026_12_16_120000_complete_tc_bc_lt_11_full_100_parity.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_16_120000_complete_tc_bc_lt_11_full_100_parity.php) (đã migrate `pms_hkt1`): sửa `rpt_cancelled_invoices_payments_with_date` (`BILL` cặp `0.00` + chống trùng `duong.Ma > am.Ma`, `PAYMENT` bỏ `<0/>0` dùng `reversal_ref` + `COALESCE(am.created_at, am.date)` + fallback native `duong.date`), `rpt_management_revenue_statistics` (`DECIMAL(18,6)` + `is_fo_misc` cho `FB/HN` vào cả `FO-11`/`FO-SUM`, `KPI-15` từ `booking_cancel_logs`, `KPI-16` chỉ `adults`, `tmp_ms_future` theo đêm qua `booking_room_services`), `rpt_accommodation_register_dk14` (bỏ lọc `cp.move_room = br.id`), `rpt_booking_log_by_time` (`func_054` qua `tmp_bklog_brs` + gộp `rt`/`ort` theo `booking_id`), `rpt_starlet_room_forecast` (`tmp_st_posted` giữ No-Show `RM` `< v_system_date` khi `is_avail=0`, `tmp_st_future` đọc `booking_room_services` theo đêm), và thêm rule CSS ưu tiên cuối `<style>` (`Roboto`, `12px !important` cho header/meta/period/th) trên 12 mẫu riêng.
    - Sửa 2 file dùng chung sau khi được user duyệt (kèm [.codex/docs/database_mapping/TABLE_MAP.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/database_mapping/TABLE_MAP.md), [booking_rooms.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/database_mapping/tables/booking_rooms.md) và [.codex/docs/reports/tc_bc_lt_11_implementation_2026_12_15.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/reports/tc_bc_lt_11_implementation_2026_12_15.md)): [`ReportDatasetEnricher.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/Reports/ReportDatasetEnricher.php#L291-L335) (`enrichStarletTotals()` dùng `RoomRev` & config `AverageRoomRateIncludedOthersRoomRevenue`), [`import_ssms_to_mysql.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/scripts/import_ssms_to_mysql.php#L1310-L1319) (map `SP2100.Pack4` -> `booking_rooms.original_room_class_id`).
    - Bổ sung 2 test hồi quy vào [`TcBcLt11AuditFixTest.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Feature/TcBcLt11AuditFixTest.php).
  - **Rủi ro đã biết (Known Risks)**: `pms_hkt2..4` chưa migrate bản vá này; `D365` `TOT-02`/`TOT-04` YTD trên dữ liệu Navy còn sai số kỹ thuật `6`/`4` VND do cột `service_bill_details` lưu `decimal(15,2)` trên `33,944` dòng lẻ (MTD = `0` VND); `D354_bytime` giữ fix dùng `OpenTime` (`+400k` vs bug `Date` cũ); `D370 TotalRooms` giữ đếm phòng vật lý (`88`/`180`); tương tác UI trực tiếp qua Chrome MCP bị chặn do MCP chỉ bật `list_pages`.

- 2026-12-16: Hoàn thiện chuẩn kiến trúc Designer (`content_json` -> `content_html` + `visibleWhen` nạp qua `TemplateRendererService`) và đồng bộ 12 báo cáo thuộc **Tasks 562, 563, 566, 584, 582** (đã migrate [`2026_12_16_100000_complete_reports_562_563_566_584_582.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_16_100000_complete_reports_562_563_566_584_582.php) và [`2026_12_16_120000_fix_company_debt_summary_maxdebt_and_pdf_layouts.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_16_120000_fix_company_debt_summary_maxdebt_and_pdf_layouts.php) lên `pms_hkt1`):
  - **Trạng thái hiện tại (Current Status)**: Toàn bộ 9 báo cáo Buồng phòng (`MINIBAR/LAUNDRY/BREAKAGE_INVOICES`, `*_FREE_INVOICES`, `*_INVOICES_BY_PRODUCT`), `COMPANY_DEBT` (`#24, #67, #69`) và `ARRIVING_ROOMS` (`#1`) đã đồng bộ `content_json`/`content_html`/`css`, stored procedures, fallback `MaxDebt`, và font/bố cục DomPDF trên `pms_hkt1`, kèm dữ liệu UAT `2026-08-29..2026-08-30` cho `562/563/566/584` (giữ nguyên dữ liệu `582`).
  - **Thay đổi gần đây (Recent Changes)**:
    - Thêm [DesignerTemplateCompiler.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/Reports/DesignerTemplateCompiler.php) & [HousekeepingInvoiceTemplateBuilder.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/HousekeepingInvoiceTemplateBuilder.php); hợp nhất 9 file `*_reference.php` Buồng phòng.
    - Cập nhật [TemplateRendererService.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/TemplateRendererService.php) (`data-visible-when="falsy"`, giữ `data-group-level`/thuộc tính `<tr>`, bảo vệ `translateStaticLabels()` khi chưa boot container) và [HousekeepingInvoiceDataAdapter.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/Reports/HousekeepingInvoiceDataAdapter.php) (`p_show_details`, chuẩn hóa `Product` bỏ `* `, khử trùng `product_summary` ở chế độ chi tiết).
    - **Tasks 562 & 566**: Dựng lại 6 SP với `UNION ALL` cho `p_show_details = 0` (13 cột) & `1` (7 cột, cột 2 `Sản phẩm`, nhóm (`Tình Trạng` khi `All` →) `Ngày` → thanh bill, subtotal + grand total + bảng kê), sửa so sánh chuỗi `RentalRoomId1`/`RentalRoomId2` tránh MySQL ép `'G...'` về `0`.
    - **Task 563**: Đồng bộ cả 3 báo cáo Theo sản phẩm (gồm `TPL #29` `LAUNDRY_INVOICES_BY_PRODUCT` Miễn phí theo ngày) về bảng Designer 8 cột (`Đơn Giá` dùng `Rate`/`StandardRate`, subtotal `Loại`/`Ngày` & Grand Total `<tfoot>`).
    - **Tasks 584 & 582**: Cập nhật [company_debt_reference.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/company_debt_reference.php) + `#24/#67/#69` bỏ tổng phụ trùng theo từng công ty, khôi phục CSS xám đậm & bảng `Bảng Kê Tổng Hợp Công Nợ`, `rpt_company_debt_legacy_dtx_v2` fallback `COALESCE(NULLIF(c.max_debt, 0), c.legacy_re_credit_limit, 0)`; cập nhật [arriving_rooms_reference.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/arriving_rooms_reference.php) + `#1` bỏ footer `Tổng số dòng`. Bổ sung font `"DejaVu Sans"` + `display: table` DomPDF cho HK & Công nợ; bổ sung 6 chuỗi `[en]` vào [`en.json`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/data/i18n/en.json) và chạy `i18n:sync`. Cập nhật [ReportViewer.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reports/components/ReportViewer.vue) & [reportPagination.js](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reports/components/reportPagination.js): zoom mặc định `125%`, bấm `+`/`-` tăng/giảm `5%`.
    - **Kiểm chứng mới nhất (sau vá 120000, nạp UAT `pms_hkt1` & cập nhật zoom Viewer)**: PHPUnit Feature (`33/33 passed, 524 assertions`), Unit Report (`55/55 passed, 526 assertions` trên 21 file thuộc phạm vi; `LegacyInvoiceFieldsMappingTest` vẫn lỗi sẵn trên nhánh `decimal` vs `float`), Frontend (`reportPagination.test.js` & `ReportsPageWorkspace.test.js`: `12/12 passed`; `npm run build`: `5.46s`), xuất `PDF` & `XLSX` (`6/6` file có ô tiền numeric), và headless Chrome CDP (`13` ảnh báo cáo `562/563/566/584/582` + `viewer_zoom_120_step5.png` `125% -> 130% -> 120%`, `0` lỗi console/`HTTP >= 400`).
  - **Rủi ro đã biết (Known Risks)**: `hkt2..4`/môi trường khác chưa chạy migration `2026_12_16_100000` & `2026_12_16_120000` (`pms_hkt1` đã chạy và đang giữ dữ liệu UAT `562/563/566/584`); MCP `chrome_devtools` tích hợp trong subagent `browser` vẫn giới hạn 9 tool quan sát (`list_pages`/`screencast_*`...), việc kiểm thử giao diện tự động thực hiện qua Chrome CDP; các suite unit/feature cũ không thuộc phạm vi (`CompanyOccupancyDetailReportTest`, `DepositsSaleStaticTableStyleTest`, `LegacyInvoiceFieldsMappingTest`, `NewMissingReportsContractsTest`, `RevenueReports154To168MigrationTest`, `TemplateTest::test_template_image_upload` lỗi quyền ghi sandbox) đang có lỗi sẵn trên nhánh `kainning`.

- 2026-12-16: Hoàn thiện 3 nhóm sửa lỗi & đối chiếu SSMS cho 12 báo cáo lễ tân `TC_BC_LT_11` (`352–356`, `365–371`), đã migrate lên `pms_hkt1` ([`2026_12_16_100000_complete_tc_bc_lt_11_audit_parity_and_fixes.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_16_100000_complete_tc_bc_lt_11_audit_parity_and_fixes.php)) và đồng bộ tài liệu [.codex/docs/reports/tc_bc_lt_11_implementation_2026_12_15.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/reports/tc_bc_lt_11_implementation_2026_12_15.md):
  - **Trạng thái hiện tại (Current Status)**: Toàn bộ 12 báo cáo `TC_BC_LT_11` đạt parity SSMS `ProVistaNavyHotel` cho các mốc kiểm tra, giao diện cấu hình/lọc (`disabled_when`, `time`, `object layout`, lookup >200 công ty, user `payments`) và mẫu in (`>= 12px`, `<th>` Title Case có viền, `horizontal_table_html` cho `D365`, `p_show_company` cho `D352`) đã triển khai và chạy smoke + xuất `PDF/DOCX/XLSX` thành công `12/12` trên `pms_hkt1` (`Total failures: 0`).
  - **Thay đổi gần đây (Recent Changes)**: Vá tương thích MariaDB 10.4 (`GROUP_CONCAT` thay `JSON_OBJECTAGG` cho `DailyValuesJson` trong `rpt_management_revenue_statistics`), bổ sung `COALESCE(br.CheckoutDate, br.departure_date)` cho phần tương lai và `room_locks.status IN ('1','2')` theo ngưỡng `FrmOOO_DefineLockByTime` ở `rpt_starlet_room_forecast` & `rpt_management_revenue_statistics` (khớp `sp_283` cả `09-01..03` lẫn `09-11..15`), bổ sung `127` bản dịch tiếng Anh vào [`en.json`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/data/i18n/en.json) và `i18n:sync`.
  - **Rủi ro đã biết (Known Risks)**: `TemplateRendererService` vẫn giữ lớp CSS print dense (`9.5px`/`11px` `@media print` dùng chung nhiều báo cáo — không đụng file dùng chung nếu chưa duyệt riêng; riêng CSS/HTML trong 12 template DB `TC_BC_LT_11` đều `>= 12px`); khi triển khai sang `hkt2..4`/production cần chạy `php artisan migrate:all --force` và `php artisan i18n:sync`.

- 2026-12-14: Tasks 562, 563, 566, 584 (Báo cáo Buồng phòng & Công nợ công ty — khớp legacy + SSMS `ProVistaDTXHotel`/`ProVistaNavyHotel`, đã chạy migration trên `pms_hkt1`):
  - **Task 562 (`MINIBAR/LAUNDRY/BREAKAGE_INVOICES`)**: [BookingRoomServiceController.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Controllers/Api/BookingRoomServiceController.php) (`quickTransfer`, `transferService`, `transferMasterBillsAcrossBookings`) cập nhật `housekeeping_service_bills.BillServiceId` sang `$positive->Ma` và giữ nguyên `BookingId`/`RoomNo`/`NumOfRoom` gốc; 9 stored procedures HK trong [2026_12_14_150000_fix_hk_invoice_reports_and_company_debt_tasks_562_563_566_584.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_14_150000_fix_hk_invoice_reports_and_company_debt_tasks_562_563_566_584.php) dùng CTE đệ quy `sb_chain` cho bill đã chuyển, thêm `hs.prefix_booking_id` (`GAL`) và fallback `br_origin.room_number`, sửa `All` chỉ lấy `Post` + `Free`, sửa `Free` nhận thêm `pm.is_free = 1` và hóa đơn giảm giá 100% (`0đ`, đã/chưa thanh toán), sửa `Correct` lấy đủ sản phẩm (`Deleted = 1` khi `BillEdit = 1`). [HousekeepingInvoiceFilters.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reports/components/HousekeepingInvoiceFilters.vue) đưa `Correct` xuống dòng riêng dưới `All | Post | Free` và đổi `text-[11px]` sang `text-xs`.
  - **Task 563 (`MINIBAR/LAUNDRY/BREAKAGE_INVOICES_BY_PRODUCT`)**: Tự động `submit` ngay khi gạt `p_freeitem`; bổ sung `'active_label'`, `'inactive_label'` vào serializer và whitelist `pill-toggle` tại [ReportDefinitionController.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Controllers/Api/ReportDefinitionController.php) + [ReportDefinitionManagerModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/hotel/ReportDefinitionManagerModal.vue) (đã chạy `extract-i18n.mjs` + bổ sung 5 chuỗi `en.json` + `i18n:sync`); đồng bộ `{{row.ID}}`, tách CSS `.type-group` khỏi `.date-group-cell` và style subtotal ngày tại [minibar_invoices_by_product_reference.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/report_templates/minibar_invoices_by_product_reference.php) & template DB.
  - **Task 566 (`*_FREE_INVOICES`)**: Thêm prefix `GAL`, `sb_chain` cho bill chuyển, fallback phòng, điều kiện giảm giá `100%` (`0đ`) / `is_free = 1` / `FOCType <> 0`, và đổi nhãn `Detail` -> `Xem chi tiết`.
  - **Task 584 (`COMPANY_DEBT`)**: `rpt_company_debt_legacy_dtx_v2` tính `TotalAmount`/`RemainingAmount`/`PaidMarker`/`unpaid`/`paid` theo phần công nợ `AC` (`COALESCE(NULLIF(p.amount, 0), NULLIF(p.legacy_payment_total_amount0, 0), si.amount)`), bao trùm trọn ngày cuối khi `TIME(p_to_date) = '00:00:00'`, xuất `CheckoutRoomId` (lọc khỏi `fields` tại [CompanyDebtDataAdapter.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/Reports/CompanyDebtDataAdapter.php)). Cập nhật sub-table giải trừ (`2|2|2|1|3`, chân `6|1|3`, tiêu đề nền `#e2e8f0` in đậm, cột `NV thanh toán` rộng `23%`). Nhấp đúp `Mã ĐK` mở tab mới `/frontdesk?tab=checkout` tới đúng phòng hoặc Master ([ReportViewer.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reports/components/ReportViewer.vue), [ReportsPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reports/ReportsPage.vue), [CheckoutPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/CheckoutPage.vue)).
  - **Kiểm chứng & Lưu ý**: `Tasks562_563_566_584ReportsTest` + liên quan Feature (104 tests / 103 pass / 1 skip SQLite của `MinibarProductReportPaidBillsTest`), test `pms_hkt1` MySQL trực tiếp cho 10 procedures, XLSX export số thực ở cột `G`, frontend filter tests (14/14), `vite build`, và Chrome CDP E2E (đã dọn sạch dữ liệu test `pms_hkt1`). Lưu ý cũ ngoài phạm vi sửa: `CompanyDebtTemplateTest` gốc kế thừa `PHPUnit\Framework\TestCase` (thiếu Laravel boot cho `TranslationService` & assertion `row.MaxDebt|number` cũ ở `groups[1].label`) và chưa chạy migration trên `hkt2..4` (migration 1-connection sẵn sàng cho các chi nhánh khác khi triển khai).

- 2026-12-14: Dòng 526 (`THEO DÕI VẤN ĐỀ CẦN ĐIỀU CHỈNH` — Chỉnh sửa giá Rate Code đã dùng & giữ giá booking đã chốt):
  - Backend ([BookingController.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Controllers/Api/BookingController.php), [BookingRoomController.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Controllers/Api/BookingRoomController.php)): `applyConfiguredRateCodePricing` giữ nguyên giá đã thỏa thuận khi đổi hạng phòng trên booking mới/phòng mới có `keepAgreedRate` và fallback về `(float) $existingRoom->rate` nếu thiếu dòng `RM` trong `booking_room_services` cho các đêm đã lưu/khi `keepAgreedRate` bật; `upgrade()` nhận `rate_code`, giữ giá/`rate_code`/`RM` cũ khi tắt đổi giá và đồng bộ `base_price`/`rate_code`/`RM` chưa post khi đổi giá/`rate_code`.
  - Frontend:
    - [CreateRegistrationPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue): giữ giá đêm đã lưu/thỏa thuận (`keepSavedRates: !!(r.bookingRoomId || r._preserveAgreedRate)`) khi đổi ngày/số đêm, hydrate `dailyPrices` sau `loadBookings`, truyền `manualRateOverride` & `keepAgreedRate` trong `serializeRoomAddDraft`.
    - [UpgradeModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/UpgradeModal.vue) & [RoomMoveModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/components/RoomMoveModal.vue): dùng `resolveRateCodePrice` (có fallback legacy) và không ghi đè `r.price` khi tắt `upgradeChangePrice`.
    - [RateSetup.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/RateSetup.vue): chuẩn hóa `BeginDate`/`EndDate` qua `normalizeRateDate`, gắn `v-feature` (`config.rates.edit` / `config.rates.create`) cho nút Lưu, đồng bộ `initialRateStateString` (gồm `matrix`) và cập nhật `initialModalStateString` trước `fetchRateCodes` để nhấn `Esc` sau khi lưu không báo nhầm dữ liệu chưa lưu.
  - **Kiểm chứng & Rủi ro còn mở**: PHPUnit `Row526RatePlanEffectiveDateTest` (5/5), `RoomRateDailyMappingTest` (4/4), `RoomMoveTest` (23/23), `BookingBusinessRulesTest` (120/120 / 653 assertions), Node tests (74/74), `npm run build` đạt; Chrome CDP E2E đạt 7 kịch bản (gồm `InHouse` Fixed/Daily, `STANDARD` UI `Cập Nhật`, `TT`/`CT` snapshot `28/08 800k`, `UpgradeModal` giữ/đổi `rate_code` + `RM`). **Blocker ngoài repo**: [RateSetup.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/RateSetup.vue) bị tiến trình ngoài host ghi đè về `107334` bytes nên chưa lưu được sửa thứ tự `await fetchSystemDate()` trước `fetchRateCodes()` (khi `fetchRateCodes()` xong trước, `Ngày Áp Dụng` `batchFromDate` lấy `14/12/2026` thay vì `system_date` `30/08/2026`). Đã dọn sạch dữ liệu test khỏi DB.

- 2026-12-14: Dòng 534 (`THEO DÕI VẤN ĐỀ CẦN ĐIỀU CHỈNH` — Ảnh outlet & sản phẩm Buồng phòng) — Hoàn thiện fallback ảnh lỗi/404, hiển thị icon outlet trên tab `Tạo Menu`, phân quyền UI cấu hình outlet và reset state ảnh lỗi khi reload (không đụng file dùng chung, không sửa backend/DB):
  - [`HousekeepingMenuDefinition.vue`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/HousekeepingMenuDefinition.vue): Thêm `brokenTableImages` (`ref({})`) & `brokenFormImage` (`ref(false)`), `@error` fallback hiển thị `{{ item.code }}` ở bảng và `Chưa có` ở form preview (giữ nút `Xóa ảnh`/`Đổi ảnh`), reset trạng thái khi `reset()`, `onImageSelected()`, `removeImage()`, `load()`, `edit()`, và gắn `v-feature` (`config.housekeeping.create` / `edit`) cho `+ Thêm Outlet` và `Lưu Cấu Hình`.
  - [`CreateMenuTab.vue`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/housekeeping/components/CreateMenuTab.vue): Thêm `brokenProductImages` & `brokenOutletTabImages` (`ref({})`), hiển thị icon outlet `w-4 h-4` (`:data-testid="'create-menu-outlet-image-' + outlet.code"`) cạnh tên tab outlet, thay `@error` ẩn element bằng `brokenProductImages[product.id] = true` để fallback `<ImageOff>`, và reset cả 2 map trong `fetchGroupsAndProducts()`.
  - [`PostBillHousekeepingTab.vue`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/housekeeping/components/PostBillHousekeepingTab.vue): Reset `brokenImages` và `brokenOutletImages` trong `loadDbProducts()` (kèm guard `typeof !== 'undefined'` tương thích test standalone).
  - **Kiểm chứng**: Node tests ([`hk-product-image-534.test.js`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/tests/hk-product-image-534.test.js) và nhóm menu/permission liên quan), `npm run build`, E2E Chromium CDP (`Tạo Menu` `49/49` ảnh + fallback `48` `<ImageOff>` khi outlet/ảnh 404, `Thêm DV Buồng Phòng` icon tab + `44/44` ảnh), và xác nhận DB cleanup `Minibar.image = null`.

- 2026-12-14: Buồng phòng / Tạo menu (`TC_BP_08`: `R113`–`R126`, `R652`, `R603`, `Tổng hợp R37`) — Hoàn thiện sửa lỗi Excel xuất/nhập, in menu, thông báo lỗi nhập chi tiết, tách quyền `hk.create_menu` (`R603`) và đồng bộ i18n (đã duyệt sửa file dùng chung):
  - **Backend Excel** ([ProductController.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Controllers/Api/ProductController.php)): `exportExcel()` giữ 3 sheet `Sản phẩm`/`Đơn vị tính`/`Nhóm sản phẩm`, tự sinh `product_code` (`{OUTLET}-{ID}`) nếu trống, sửa tra cứu `housekeeping_outlets` theo cả mã/tên (không phân biệt hoa/thường), và xuất đủ `17` cột (`A..Q`) gồm thuộc tính (`Đang Sử Dụng`, `Mở Bán`, `Theo Dõi Tồn`, `Giá Linh Động`) và thuế phí với `strictNullComparison = true` để ghi số `0` thay vì ô trống. `importExcel()` kiểm tra cấu trúc header (`422`), chặn file trống (`422`), kiểm tra trùng `product_code` trong file và trong DB (`422`), hỗ trợ giá dạng chuỗi có dấu phẩy (`,`), khớp đơn vị tính theo mã/tên không phân biệt hoa/thường và cho phép giữ `VNĐ`/`VND` cũ khi cập nhật bản ghi sẵn có, đồng thời bảo toàn thuộc tính/thuế cũ nếu file không có cột thuộc tính và tính lại tách giá gốc/thuế phí.
  - **Tách quyền `R603`** ([ModuleScreens.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Support/ModuleScreens.php), [RequireWritePermission.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Middleware/RequireWritePermission.php), [api.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/routes/api.php), [2026_12_14_120000_split_hk_create_menu_permissions.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/migrations/2026_12_14_120000_split_hk_create_menu_permissions.php), [screen-permissions.js](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/utils/screen-permissions.js)): Tách `hk.create_menu` thành `view`, `create` (`action='add'` khớp lưới `RoleManageTab`), `edit`, `delete`; bỏ `hk.create_menu.edit` khỏi `SINGLE_WRITE` để API `product-categories`/`products`/`bulk-toggle-active`/`import` ép đúng quyền Thêm/Sửa/Xóa; nút FE dùng đúng `create`/`edit`/`delete`/`create|edit` (nút Lưu sản phẩm phân nhánh `edit` vs `create` theo `newProduct.id`) và `setEditing` / `saveProduct` chặn cả thao tác `dblclick`/trực tiếp. Đã chạy migration tách quyền lên `pms_system`.
  - **Frontend & i18n** ([CreateMenuTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/housekeeping/components/CreateMenuTab.vue), [`ui-strings.json`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/data/i18n/ui-strings.json), [`en.json`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/data/i18n/en.json)): `printMenu()` bổ sung fallback in qua `<iframe>` ẩn khi trình duyệt chặn popup (`window.open` trả về `null`) và khớp tên ĐVT không phân biệt hoa/thường; `handleFileUpload()` hiển thị chi tiết lỗi từng dòng từ `422` (`Dòng X: ...`) qua `AlertModal` và toast; `editProduct()` chuẩn hóa ĐVT theo mã/tên; `updateGroupName()` kiểm tra rỗng/Esc và hiện toast lỗi; đã `extract-i18n.mjs`, bổ sung 30 chuỗi tiếng Anh và chạy `php artisan i18n:sync`.
  - **Kiểm thử**: Đã kiểm thử PHPUnit (`ProductExcelImportExportTest` 7/7, `ModuleScreenPermissionTest` 11/11 / 97 assertions), Node tests (`18/18`), `npm run build`, và xác minh E2E trực tiếp qua Chromium CDP (bao gồm ma trận `Vai trò & Phân quyền` 4 cột `Xem/Thêm/Sửa/Xóa` cho `Tạo menu` và chuyển ngữ `en`).

- 2026-12-14: Kế hoạch phòng — Hiển thị Day Use theo trạng thái ở ([RoomPlanPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomPlanPage.vue), [room-plan-day-use-layout.js](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/utils/room-plan-day-use-layout.js)):
  - Day Use chưa ở (`status = 0`) và đang ở (`status = 1`) hiển thị đầy đủ 1 ô (`span = 1`; `Xem đêm` `leftRatio = 0`, `Xem ngày` `leftRatio = 0.5` khớp booking dài ngày).
  - Day Use đã checkout (`status = 2`) vẫn hiển thị với màu `CheckedOut` (`#cbd5e1`) dạng line theo giờ ở (ưu tiên `CheckoutTime || departure_time`; `Xem ngày` theo giờ thực tế, `Xem đêm` dịch trái `0.5`), nằm `z-[1]`, `isAvailability = false`, `_range = null` -> không đếm `OCC`, không trừ `AV`, không chặn chọn/kéo bán lại phòng cùng ngày.
  - Đã kiểm thử `83/83` test Room Plan/liên quan ([day-use-room-plan-lifecycle.test.js](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/tests/day-use-room-plan-lifecycle.test.js), [row-322-room-plan-day-use-layout.test.js](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/tests/row-322-room-plan-day-use-layout.test.js)) và `npm run build` đạt `6.17s`. Không sửa backend, DB hay API.

- 2026-12-08 (Batch C hoàn tất cô lập `019000`–`020000` & Adapters): Hoàn tất sửa các báo cáo Lễ tân/Thu ngân/Housekeeping còn lại không đụng file dùng chung và không migrate trực tiếp `pms_hkt1..4`:
  - **Adapters cô lập**: [`SalesInvoicesDataAdapter.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/Reports/SalesInvoicesDataAdapter.php) kích hoạt fallback phương thức thanh toán khi 6 cột tách tiền trả về toàn `0` (không ép `'ON'`/`'CL'` thành `Cash`); [`TotalRevenueDataAdapter.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/Reports/TotalRevenueDataAdapter.php) ánh xạ thêm `'DO'`/`'PU'` vào `Transportation` (Navy) và `'BK'` vào `Broken`.
  - **Stored Procedures (`019000`–`019500`)**: `D358` `rpt_deposits_summary` Option 5 dùng `p.amount` (gỡ join `payment_debt_settlements` bằng `ON 1 = 0`), Option 1/2 dùng `DATE_ADD(br.arrival_date, INTERVAL COALESCE(br.ActutalNumOfDays, br.NumOfDays) DAY)` khớp lệch off-by-1 từ import; `D353` `rpt_sales_invoices` hỗ trợ `bh.payment_code`, `pm.id`, `p.invoice_id IN (bh.id, bh.legacy_id)`, mở thanh toán lại không `payment_id`; `D314` `rpt_revenue_by_departure_date` join `pay_by_pid` theo `pay.payment_id = sb.PaymentId` và lọc `DepartureBK` + `arrival_date` theo booking khi nhóm theo booking; `D357`/`D358` chuẩn hóa `LEFT(OpenTime, 5)`, xóa `CardId`, xử lý prefix `'BK'` trên phòng ảo/NULL; `D331`/`D338`/`D351`/`D346`/`D323`/`D321` & `D306`/`D310` đồng bộ `dd/mm/yyyy`, `deleted_at`/`is_internal`, `TachFOC`, fallback `booking_name`/`ProductType`/`Total`.
  - **Templates (`020000`)**: `TPL 44 VIP_GUESTS_STANDARD` đồng bộ từ `vip_guests_reference.php` (`GuestType` group, `12px`, `legacy-comma`, `number`); `TPL 42 ROOM_SPECIAL_REQUESTS_REFERENCE` xếp đúng thứ tự `Đăng Ký -> Ghi Chú -> Phòng` trên HTML sau `015500`; `TPL 30` một `<h1>` + subtotal `level="0"`; `TPL 31` class `.breakage-free-invoices-table` + `Thanh Toán`; `TPL 55` bỏ `page-break-inside: avoid`; `TPL 69` căn phải `.money`.
  - **Kiểm chứng & Rủi ro còn mở**: Test full stack `013000`–`020000` (`UP`/`DOWN`/`RE-UP` + stack rollback 15/15) pass trên clone từ `pms_hkt2`; đối chiếu SSMS trên 3 clone nạp dữ liệu đạt `100%` ở `ARMY D358 OPT1=50/OPT5=251 (820,215,281)`, `DTX D358 OPT1..5=(1,12,6,6,6)`, `ARMY D314 (6/8, 205,379,000)`, `NAVY D314 (14/42, 59,512,280)`, `DTX D314 (22 dòng g0 / 156,131,576; riêng g1 = 23 vs 26 do legacy DTX full outer join phòng 0đ)`, `NAVY D353 (12/37,533,600)`, `NAVY D357 (35/59,552,030)`, `NAVY D321 (764=764)`, `NAVY D354 (PU->Trans 800k/470k)`. Đã xóa sạch `pms_codex_test_*` (`0` còn lại); `pms_hkt1..3` và `pms_parity_clone_*` nguyên trạng (`mig=329`). **Chờ duyệt**: chạy migrations `013000`–`020000` lên `pms_hkt1..4` (bổ sung `pms_outlet` cho `D321/D353` vào `ReportDefinitionController` whitelist nếu cần), sửa file dùng chung (`ReportsPage.vue`, `MainLayout.vue`, `ReportDefinitionController.php`, `TemplateEditorModal.vue`, `ReportLookupController.php`, sửa `booking` form `shuttle_info`, pivot `D365`), và các ca cần legacy `*Master` DB.

- 2026-12-08: TC_BC_LT_01–TC_BC_LT_12 & Sheet Lễ tân (`R274`, `R300–358`, `R365–370`) — Triển khai sửa lỗi cô lập (procedures, UI schema lookups, bố cục mẫu in, `/* pms-number-format:legacy-comma */` + `data-pms-value-type`) và tạo đủ 6 báo cáo mới (`D365`–`D370`) qua 12 migrations chưa chạy lên `pms_hkt1` (`2026_12_08_013000`–`2026_12_08_018500`):
  - **Tối ưu & sửa procedure/UI cô lập (`013000`–`014500`)**: `D347 ROOM_FORECAST` tiền tổng hợp ngày (`~3.3s–7.3s` cho 30 ngày trên 3 DB); `D350 EXPECTED_ROOM_REV_NA` hỗ trợ Day Use / status quá khứ và tối ưu `FIND_IN_SET` (`213ms` Army / `883ms` Navy / `7.9s` DTX); `D345` mốc `09:30:00` cho Army; `D328`/`D335`/`D329`/`D330`/`D336` chuỗi chuyển phòng `move_room`, `BookingCode`, `'BF'`, `AmountServices`, lọc ngoài; `D324`/`D326` định dạng `dd/mm/yyyy` và sửa điều kiện giao khoảng ngày; `D300` loại `'FB'` trên Army (`division='ARMY'`); `D302`/`D303` số đêm giao khoảng ngày, `guests`, lookup `markets`; `D304–312` `FOCType<>0`, `'Correct'` ở `'ALL'`, `sale-deposit-shifts`, đơn giá `Rate`/`StandardRate` ở `rpt_minibar_invoices_by_product`; `D355` lọc cặp hoàn/hủy.
  - **Mẫu in & Excel numeric formatting (`015000`–`015500`)**: Đồng bộ `BookingCode`, gộp `Em bé + Trẻ em` + `Tổng Theo Ngày`/`Tổng Giai Đoạn` (`distinct_count.RentalRoomId`), bỏ `Notice:` ở `TPL 3`, thêm `<tfoot>` tổng cộng (`TPL 12, 16, 21`), `12px` (`TPL 44`), bảng chữ ký Dompdf (`TPL 51`), bỏ đánh số `(1)..(20)` (`TPL 63`), bật `legacy-comma` + `data-pms-value-type="number|string"`.
  - **6 báo cáo mới (`016000`–`018500`, `READS SQL DATA`, kèm guard non-MySQL cho SQLite `RefreshDatabase` và docs `.codex/docs/reports/`)**: `D366 NATIONALITY_STATISTICS` (`rpt_nationality_statistics`), `D367 ACCOMMODATION_REGISTER_DK14` (`rpt_accommodation_register_dk14`), `D368 ACCOMMODATION_REPORT_DK13` (`rpt_accommodation_report_dk13`), `D369 BOOKING_LOG_BY_TIME` (`rpt_booking_log_by_time`, `181–195ms` DTX), `D370 STARLET_ROOM_FORECAST` (`rpt_starlet_room_forecast`, `137ms–2.5s`), `D365 MANAGEMENT_REVENUE_STATISTICS` (`rpt_management_revenue_statistics`, `1.6s–3.7s`).
  - **Kiểm thử & Rủi ro còn mở**: 78 lần `CALL` trên 3 bản sao SSMS (`pms_codex_test_army/navy/dtx`) đều `0` lỗi SQL; HTML/PDF/XLSX và `NewMissingReportsContractsTest` (2/2, 60 assertions) + `CompanyDebtLegacySourceSchemaTest` + `ReportExcelCellTypeIsolationTest` + `DepartingRoomsReportTest` + `CancelledInvoicesPaymentsReportTest` + `ReportLayoutUatTest` + `PmsFrontdeskFeedbackTemplateTest` đạt (`RoomForecastReportTest` có 3 lỗi sẵn `21 vs 17` cột từ migration trước `013000`); `frontend npm run build` đạt `5.60s`. Đã xóa sạch 3 DB test; `pms_hkt1` giữ nguyên (`mig=329`, cuối `012000`). Còn chờ duyệt: (1) chạy `013000–018500` lên `pms_hkt1..4`; (2) sửa file dùng chung (`ReportsPage.vue`, `MainLayout.vue`, `ReportDefinitionController.php`, `TemplateEditorModal.vue`, `ReportLookupController.php`, và `ReportDatasetEnricher.php` nếu cần pivot ngang theo ngày cho `D365`).

- 2026-12-07: Nạp dữ liệu từ SSMS (`.\MSSQLSERVER01`: `ProVistaArmyHotel`, `ProVistaNavyHotel`, `ProVistaDTXHotel`) sang 3 DB clone MySQL (`pms_parity_clone_army`, `pms_parity_clone_navy`, `pms_parity_clone_dtx`) để mở khóa UAT trên bản 301 migrations bằng script [`backend/scripts/import_ssms_to_mysql.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/scripts/import_ssms_to_mysql.php) kèm chuẩn hóa `services:backfill-legacy-register-ids --apply` (dry-run còn lại `0` dòng). Giữ nguyên toàn bộ `migrations`, `report_definitions`, `templates`, `pms_system` và `pms_hkt1..4` (`pms_hkt1.bookings = 0`). Lưu ý mapping thực tế phát hiện từ nguồn SSMS: `SP2000.TravelAgency` giữ ID công ty (`SP2000.Company = 0` toàn bộ), `SP3004.BreakfatsAmount`, và `SP6001.Deleted` được giữ nguyên giá trị legacy (`2`); lưu ý khi mở UAT trên browser cần chọn đúng chi nhánh `PARITY_CLONE_ARMY` / `PARITY_CLONE_NAVY` / `PARITY_CLONE_DTX` trên topbar (đã có trong `pms_system.system_branches`). Kiểm chứng RO sau nạp khớp các mốc UAT: `LT04_SSI_ARMY_RANGE_DEL_GRP` `625` dòng (`621` đủ phòng/ngày, `170` nhiều PT), `LT04_SSI_NAVY_RANGE` `176` (`173`), `LT03_MB_ARMY_FOC_UNPAID` `362` (`362` có sản phẩm), `LT09_NA_DTX_SYSDATE` `101`, `LT09_NA_ARMY_SYSDATE` `5`, `LT09_NA_NAVY_SYSDATE` `48`, `LT10_RRS_NAVY_ALL` `1` (`DepartureDate=25/04/2026`), `SUP_HK_BR_DTX_DISC100_CL` `3` (`3` có sản phẩm), `LT04_RBD_ARMY_TIME` `147`.

- 2026-11-27: TC_BC_LT_04, 05, 06, 08, 09, 10, 12 + `DEPOSITS_SALE` — hoàn thiện chuẩn hệ thống mới + UAT HTTP/Edge (cô lập trên `pms_parity_navy_v2` & `pms_parity_army_v2`, chưa migrate `pms_hkt1` / live): `ReportExportService::pdf()` tách chunk >400 `<tr>` hết OOM (`UNPAID` 357KB/11.5s, `CANCELLED_ROOMS` 823KB/35.6s, `RETURNING_GUESTS` 373KB/14.5s); `ReportsPage.vue` thêm opt-in `option.tooltip` `(i)` và `cascade_default_times`. Qua 6 migrations `2026_11_27_101000..106000` (`DB::connection()`) + `reception_cashier_shift_reference.php` (`Phòng` `6.5%`): đạt `14/21` + `DEPOSITS_SALE` (`INHOUSE_GUESTS` `84=84`, `DEPOSITS_SUMMARY` Opt1 `15=15` `78,489,050`, `REVENUE_ARMY` `8=8` ở `106000`, `UNPAID` `764=764` `SC=16,457,462` `Orig=329,149,233`, `DAILY_SUMMARY` Navy `22=22`, `RECEPTION_REVENUE_ARMY` `193=193`, `RECEPTION_CASHIER_SHIFT` `145=145`, `DEPOSITS_SALE` `36=36`, `OOO` `96=96`, `OOS` `148=148`, `ROOM_RATE_STATISTICS` `1=1`, `TRANSPORTATION` `4=4` & `VIP_GUESTS` `1=1` với test data tạm); XLSX `comma=0, dot=0` đã kiểm trên `REV_ARMY`/`REC_REV`/`RCS`/`DEP_SUM`/`DEP_SALE`/`TRP`/`ERRNA`/`SALES_SUM`. Còn `4/21` `PARTIAL` (`REV_DEP` `114 vs 112`/`154 vs 173`, `SUM_SVC` `86 vs 134` khi `p_show_deleted=0`, `SALESPERSON` `11 vs 12`/`568 vs 573`, `RET` `177 vs 252`) và `3/21` `BLOCKED` legacy (`ProVistaGalliotMaster` cho `CANCELLED_*`; `func_031` mã hóa cho `ERRNA` `48=48` nhưng lệch `RateTotal`). HTTP UAT `26/26` `200` + `thaovy=403`; Edge UAT chụp `8` màn hình tại `screenshots/new/uat_v2/`.

- 2026-11-25: TC_BC_LT_02 routing guard — `COMPANY_OCCUPANCY` thêm điều kiện metadata `unless_truthy` cho ba toggle nhóm. Khi bật nhóm và `Hiển thị chi tiết`, runtime phải giữ report Summary/Grouped 14 cột như legacy; chỉ trường hợp không nhóm mới route sang `COMPANY_OCCUPANCY_DETAIL` 21 cột. Migration `2026_11_25_125000_guard_company_occupancy_detail_routing.php` chỉ cập nhật metadata report này; chưa chạy trên database ngoài môi trường test.
- 2026-11-25: Report API serialization — `ReportDefinitionController` giữ `view_mode_when` khi trả parameter UI schema. Thiếu field này khiến frontend bỏ điều kiện detail/group của TC_BC_LT_02; không đổi API route, procedure hoặc report metadata khác.
- 2026-11-25: TC_BC_LT_02 visual routing retest — không nhóm + Detail route Detail 21 cột; có nhóm + Detail giữ Summary 11 cột; số liệu test `97` RoomNight / `221` GuestNight / `66,332,000` TotalRevenue. Ảnh legacy xác nhận Summary/Grouped là 11 cột; “14” là số dòng công ty, không phải số cột.

- 2026-11-23: TC_BC_LT_03 — Khảo sát toàn diện, thu thập bằng chứng UX/UI, SQL, Network & Baseline đối soát cho 9 báo cáo Housekeeping (`LAUNDRY_INVOICES`, `BREAKAGE_INVOICES`, `MINIBAR_INVOICES`, `LAUNDRY_INVOICES_BY_PRODUCT`, `BREAKAGE_INVOICES_BY_PRODUCT`, `MINIBAR_INVOICES_BY_PRODUCT`, `LAUNDRY_FREE_INVOICES`, `BREAKAGE_FREE_INVOICES`, `MINIBAR_FREE_INVOICES`):
  - Quyền chỉ-đọc (Read-only): Không sửa đổi dữ liệu hay code vận hành; toàn bộ SQL gốc legacy (`sp_125`, `sp_202`, `sp_202_detail`, `sp_206`, `sp_206_GroupByDate`, `vw_018`, `vw_039`, `vw_040`) đã được xuất nguyên bản vào `function_sql/` và `.codex/docs/reports/evidence/tc_bc_lt_03/sql/`.
  - Khảo sát UX/UI & DevExpress Web Document Viewer 22.2.7 qua Playwright: Đã chụp và lưu ảnh ban đầu của cả 9 báo cáo, bóc tách cấu trúc 3 component React React UmiJS (`BillReportHK`, `BillReportByProduct`, `ComplimentBillReportHK`), các tham số `ParametersModel` và handler `DXXRDV` (`openReport`, `startBuild`).
  - Baseline thực tế & Đối soát toán học 100%: LA Hóa đơn 11 bills (1.490.000 đ) = LA Sản phẩm 20 items (1.490.000 đ); BR Hóa đơn 5 bills (575.000 đ, có ca chuyển phòng và cặp Correct bù trừ) = BR Sản phẩm 8 items (575.000 đ); MB Hóa đơn 15 bills (430.000 đ, có ca chuyển Master booking) = MB Sản phẩm 37 items (430.000 đ); 3 báo cáo Free gồm LA Free 300.000 đ, BR Free 240.000 đ, MB Free 50.000 đ.
  - Đã xuất bản báo cáo tổng hợp đầy đủ 16 mục tại [.codex/docs/reports/tc_bc_lt_03_full_legacy_new_comparison.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/reports/tc_bc_lt_03_full_legacy_new_comparison.md) kèm sơ đồ quan hệ CSDL [dependency_graph.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/reports/evidence/tc_bc_lt_03/sql/dependency_graph.md) và 9 tài liệu đặc tả `ui_initial_state.md`.

- 2026-11-23: TC_BC_LT_02 / Báo cáo công suất công ty (`COMPANY_OCCUPANCY` - Dòng 167 & `COMPANY_OCCUPANCY_DETAIL` - Dòng 166):
  - Đã trích xuất mã nguồn hàm legacy `ProVistaNavyHotel.dbo.func_store148` (1345 dòng) từ SQL Server cục bộ vào cả `.codex/docs/doc_baocao/sql/ProVistaNavyHotel_func_store148.sql` và `function_sql/ProVistaNavyHotel_func_store148.sql`.
  - Chốt chính thức baseline P0 cho ngày 20/08/2026 theo PDF DevExpress legacy: 14 công ty, 97 đêm phòng, 221 khách, DT phòng 61.337.000 đ, DT khác 4.995.000 đ, tổng DT 66.332.000 đ.
  - Sửa runtime và Stored Procedure: Tách khoản 1.000.000 đ phụ thu giường phụ (`EB`) của KHÁCH LẺ (CTY0001) khỏi tiền phòng thuần RM (7.760.000 đ), giúp `ActualADR` và `RackADR` của KHÁCH LẺ trả về chính xác 705.455 đ (7.760.000 / 11), khớp hoàn toàn bản in PDF legacy.
  - Kiểm thử đa ngày (Multi-day): Thêm giao dịch ngày 21/08/2026 và 5 phòng OOO, chứng minh RoomAvailable thay đổi giữa các ngày (180 phòng ngày 20/08 và 175 phòng ngày 21/08), tính năng phân nhóm theo ngày và cộng dồn toàn kỳ (117 đêm phòng / 355 phòng khả dụng, 80.332.000 đ tổng DT).
  - Trích xuất kết quả thực tế cho bộ lọc khu vực `p_area` ('Khu A' 71 đêm vs 'Khu B' 26 đêm, tổng 97 đêm) và bộ lọc ăn sáng `p_include_breakfast = 0` (tiền phòng GREENTRAVEL giảm 400.000 đ cho 8 đêm x 50.000 đ ăn sáng).
  - P1: Đồng bộ fixture và unit test sang baseline 97/221/66.332.000 đ, căn chỉnh chuẩn 100% tỷ lệ chiều rộng 14 cột summary (`company_occupancy_reference.php`) và 21 cột detail (`company_occupancy_detail_reference.php`).
  - P2: Tạo migration `2026_11_23_140000_harmonize_company_occupancy_runtime_procedures.php`; migration chỉ tạo lại procedure cho connection tenant do runner cung cấp và chưa chạy trên tenant.
  - P3: Cần đối chiếu runtime Dòng 166 (`rpt_company_occupancy_detail`) và Dòng 167 (`rpt_company_occupancy`) với dữ liệu legacy qua 12 tổ hợp UI trước nghiệm thu.

- 2026-11-21: TC_BC_LT_02 / Công suất công ty: chuẩn bị migration clone interaction legacy cho `COMPANY_OCCUPANCY` và `COMPANY_OCCUPANCY_DETAIL`. Summary mặc định 11 cột; khi có nhóm và bật chi tiết dùng `sp_055` 14 cột (thêm GuestNight/RM/EB); khi không nhóm và bật chi tiết route sang `sp_078` 21 cột. ReportsPage thêm điều kiện routing metadata `view_mode_when`; Report Lookup bổ sung `markets` trả ID. Detail thêm dòng chỉ đọc Chi nhánh cho user nhiều chi nhánh, vẫn tenant-scoped. Night Audit tách EB/ER trước Revenue và chỉ gộp CP vào FOC khi cấu hình bật. Thêm command `reports:backfill-company-occupancy-snapshots`: mặc định chỉ tạo snapshot thiếu, `--force` cần xác nhận và audit log. Không sửa controller/report renderer/route. Migration chưa chạy trên tenant; UAT raw legacy, PDF/XLSX và mapping khu vực legacy còn cần thực hiện.

- 2026-11-20: TC_BC_LT_01 / Báo cáo công nợ công ty: V3 tách biệt (`COMPANY_DEBT_LEGACY_DTX_V3`) giữ V2 để rollback. Clone A4 dọc nay đưa bảng giải trừ ngay dưới từng dòng công nợ, thêm phương thức thanh toán/người thanh toán, số còn nợ theo dòng/nhóm và ngày tạo chỉ hiển thị ngày. `TemplateRendererService` và Template Designer có loại hàng con opt-in `detail-list`; không template nào khai báo thì không đổi output. Không sửa schema, model, import, payment/settlement flow, API hay báo cáo khác. Cần chạy migration `2026_11_20_130000_clone_company_debt_legacy_detail_layout.php`, build frontend và UAT preview/PDF/XLSX bằng mẫu legacy.

- 2026-11-20: Sửa 500 khi chạy `COMPANY_DEBT`: aggregate renderer bỏ qua giá trị mảng/object trước `array_unique`. `SettlementDetails` là dữ liệu con nên không còn gây `Array to string conversion`; số/count aggregate của scalar giữ nguyên cho mọi báo cáo.

- 2026-11-20: Sửa Template Designer làm đổi `PAID_COMPANY_DEBTS` khi lưu không chỉnh sửa: normalizer nhận `grouping`/`groups`, `label`/`content`; compiler giữ header 2 tầng (`colspan`, style, thứ tự) khi `hasTwoTierHeader=true`. Template/bảng không dùng cờ này giữ nhánh biên dịch cũ. Reference mẫu dùng contract chuẩn `groups` + `content`; template DB V2 hiện vẫn có HTML/header/group hợp lệ.

- 2026-11-20: `PAID_COMPANY_DEBTS` sửa binding dòng `Tổng Cộng` từ `aggregate.totals.*` sang `totals.*`, đúng payload adapter nên các số tổng không còn trống. Chuẩn hóa cả hai header tầng 1 cùng `#d9dde7`; migration vá cả `PAID_COMPANY_DEBTS_REFERENCE` và `PAID_COMPANY_DEBTS_LEGACY_ARMY_V2`, không sửa renderer/API/procedure/dữ liệu thanh toán hay template của báo cáo khác.

- 2026-11-20: TC_BC_LT_01 / Báo cáo công nợ: chuẩn bị bản clone report V2 cô lập, chưa chạy migration database thật. `COMPANY_DEBT` dùng baseline DTX, A4 dọc; `PAID_COMPANY_DEBTS` dùng baseline Army/Navy, A4 ngang và bổ sung filter FO/F&B. V2 tạo procedure/datasource/template riêng, giữ source/template cũ để rollback; không sửa ReportsPage, renderer/export dùng chung, payment/settlement flow hay schema. Cần chạy migration trên DB test, UAT 7 kịch bản và đối chiếu preview/PDF/XLSX/CSV legacy trước nghiệm thu.

- 2026-11-19: TC_CH_04 / Cấu hình giá: thay Gói dịch vụ dữ liệu mẫu bằng cấu hình runtime (`service_packages`, `service_package_items`), CRUD API và form tab Gói dịch vụ. Đăng ký chọn một gói; backend snapshot gói và tạo dòng dịch vụ dự kiến chưa post tại folio Master của phòng hoạt động đầu tiên theo `order_day`. Không tạo/sửa `service_bills`, thanh toán hoặc Checkout; gói/dòng đã post bị chặn thay đổi. Mapping `SP1317`/`SP1330`/`SP2000.PackageCode` còn một phần hoặc chưa xác minh, chưa có importer production. Cần chạy migration và PHPUnit trong môi trường có `backend/vendor`.

- 2026-11-19: TC_DP_15 / Công Ty: bảng bổ sung STT theo phân trang và trạng thái sử dụng; các dropdown danh mục có lựa chọn `Chưa chọn`. Xuất/file mẫu chuyển sang XLSX, nhập nhận XLSX/XLS và giữ CSV legacy; import trả trạng thái từng dòng, chặn thiếu tên, email/công nợ/tham chiếu sai và trùng trong file. Không đổi schema, model, API CRUD Booking/Checkout hay khóa mapping production `SP1302`; cần UAT file Excel thực tế và chạy PHPUnit tại môi trường có `backend/vendor`.

- 2026-11-19: Danh sách công việc / Đón tiễn khách và Dòng 530 Sinh nhật khách: API đưa đón nay đọc đúng từng phần tử `bookings.shuttle_info[]` theo `date` và `type`, khớp nguồn Báo cáo đưa đón; không còn suy diễn từ ngày đến/đi, chuyến bay hoặc khóa `pickup`/`dropoff` không tồn tại trong payload hiện hành. API sinh nhật chỉ trả ngày sinh lặp theo năm khi đồng thời thuộc kỳ xem và thời gian ở của từng phòng, áp dụng cho khách, trẻ em/em bé. Không đổi schema, migration, mapping/import legacy, Đăng ký, Báo cáo hoặc Checkout. Bổ sung hồi quy API; cần chạy PHPUnit tại môi trường có `backend/vendor`.

- 2026-11-13: Tìm kiếm chung (`GeneralSearchPage.vue`) xóa ngay kết quả/phân trang của thẻ trước khi đổi Đăng ký/Phòng/Khách để loading toàn hệ thống hiển thị thay vì dữ liệu cũ; response chỉ cập nhật khi khớp thẻ của request. Không đổi API, bộ lọc, thao tác, quyền, schema hay import legacy. `npm run build` đạt.

- 2026-11-13: Dòng 500 Sheet THEO DÕI VẤN ĐỀ CẦN ĐIỀU CHỈNH — `CopyModal.vue` không còn mặc định nhánh copy phòng trong lúc tải `IsCopyAllBooking`: khóa xác nhận, chỉ hiển thị trạng thái tải; lỗi cấu hình chỉ cho tải lại/đóng. Cả Đăng ký và Tìm kiếm chung dùng chung bảo vệ này. `IsCopyAllBooking=0` tiếp tục không gửi ngày, giữ Booking quá khứ, không copy phòng; `=1` giữ chọn ngày/AV/overbooking hiện có. Thêm đóng modal bằng `Esc`. Không đổi API, backend, schema, log, import legacy hoặc điều hướng Booking mới. `npm run build` đạt.

- 2026-11-13: Nhân bản đăng ký (`GeneralSearchPage.vue`, `CopyModal.vue`, `BookingController.php`): Loại bỏ toast thành công bị trùng lặp (trước đó hiển thị đồng thời cả "Nhân bản booking thành công!" và "Nhân bản đăng ký thành công!"). Bỏ lệnh toast thừa tại `handleBookingCopied` trong `GeneralSearchPage.vue`, đồng thời chuẩn hóa thông điệp thành công duy nhất trong `CopyModal.vue` và API `BookingController.php` thành "Nhân bản đăng ký thành công!". PHP lint đạt, `npm run build` đạt 100%. Không đổi schema, migration, import hay luồng copy booking.

- 2026-11-13: Dòng 33 Sheet FIX FE — Thông tin khách trong phòng (`GuestInfoModal.vue`, `GuestDetailModal.vue`, `room-info-date-utils.js`, `Guest.php`, `BookingChild.php`): Khắc phục triệt để lỗi cột ngày hiển thị sai định dạng sau khi nhập thông tin tắt mở lại màn hình thông tin khách (vỡ chuỗi thành `19T17:00:00.000000Z/02/1998` do backend cast date serialize ra ISO UTC timestamp và frontend cắt chuỗi bằng split). Backend cập nhật $casts của 6 trường ngày sang 'date:Y-m-d' trong cả Guest và BookingChild. Frontend bổ sung helper `formatDateDisplayYY` và `normalizeIsoDateOnly` trong `room-info-date-utils.js`, chuẩn hóa các trường ngày ngay khi nhận từ API `loadGuests()`, bảo vệ an toàn cho thẻ `<input type="date">` và hàm `resetForm()` của `GuestDetailModal.vue` khỏi lệch múi giờ UTC. Bổ sung unit test `room-info-date-utils.test.js` (20/20 pass), PHP lint đạt, `npm run build` đạt 100%. Không đổi schema CSDL, không đổi API contract, không ảnh hưởng các màn hình khác.

- 2026-11-13: Dòng 502 Sheet THEO DÕI VẤN ĐỀ CẦN ĐIỀU CHỈNH — Tìm kiếm chung bỏ các thao tác Báo cáo/In/Đồ thất lạc chưa truyền được context; form in tiếp tục thực hiện tại Đăng ký. Đăng ký/Lễ tân thêm điểm mở phiếu ăn sáng cho đúng một phòng đã gán số phòng, dùng luồng in hiện có. Hóa đơn nay giữ module nguồn Đặt phòng/Lễ tân, Nhận phòng chỉ hiện và chạy tại Lễ tân, và response tìm kiếm cũ không thể ghi đè request mới. Không đổi backend, API, quyền, schema, import legacy, Checkout logic, Lost & Found hoặc check-in ngoài Tìm kiếm chung. `npm run build` đạt.

- 2026-11-13: Dòng 331 Sheet THEO DÕI VẤN ĐỀ CẦN ĐIỀU CHỈNH — Alert nay bổ sung sinh nhật trẻ em/em bé từ `booking_children` (legacy `SP2400`) khi `child_status` còn hiệu lực và ngày sinh nằm trong cả kỳ xem lẫn thời gian lưu trú. Event key dùng hậu tố `child-{id}` để không trùng trạng thái Alert khách người lớn. Không đổi schema, migration, API route, UI, cấu hình, mapping/import legacy, Alert special request hoặc quy tắc popup `AllowShowAlertListView`. PHP lint đạt; PHPUnit chưa chạy được vì thiếu `backend/vendor/autoload.php`.

- 2026-11-11: Dòng 495 Sheet THEO DÕI VẤN ĐỀ CẦN ĐIỀU CHỈNH — Đăng ký / Đăng ký chờ xác nhận: API pending nay trả ngày gốc `yyyy-mm-dd`; giao diện Shift Work định dạng thống nhất `dd/mm/yyyy`, nên không còn khác ngày dữ liệu Booking. Sửa ngày xác nhận hợp lệ lưu nguyên giá trị; ngày sau ngày đến trả `422` thay vì âm thầm đổi nhưng vẫn báo thành công. Ghi chú pending vẫn lưu tại `bookings.note` (legacy `SP2000.Pack1`), API giữ quyền `fo.booking.edit` và giao diện chỉ cho Sửa/Lưu khi có quyền. Không đổi schema, migration, mapping/import, Room Map, Room Plan hoặc Checkout. PHP lint và frontend build đạt; PHPUnit bị chặn do thiếu `backend/vendor/autoload.php`.



- 2026-11-11: Dòng 112 Sheet FIX FE — Đăng ký / Xuất Excel chi tiết đăng ký phòng (`CreateRegistrationPage.vue` & `BookingController.php`): Triển khai xuất tệp `.xlsx` chuẩn nguyên bản thay vì `.xls` qua endpoint `POST /api/bookings/export-registration-xlsx` (`PhpOffice\PhpSpreadsheet\Writer\Xlsx`). Cập nhật đầy đủ 29 cột theo đúng ảnh chụp nghiệp vụ (`Status`, `Loại phòng`, `Dạng phòng`, `Số phòng`, `Ngày đến`, `Ngày đi`, `Đêm`, `Giá`, `Mã giá phòng`, `Giảm/tăng giá`, `Tên khách`, `N.Lớn`, `Em bé`, `Trẻ em`, `Chi tiết ăn sáng trẻ`, `Ăn sáng`, `Thêm giường`, `Giá thêm giường`, `Ở theo giờ`, `Yêu cầu đặc biệt`, `Giờ đến`, `Giờ đi`, `Đặt trước`, `LP Khởi tạo`, `Phòng chuyển`, `Trạng thái phòng`, `Mã ALM`, `Mã phòng`, `Tổng cộng`). Đóng khung viền đầy đủ (`allBorders` `BORDER_THIN`) gọn gàng cho phần thông tin đăng ký chung phía trên (rows 3 đến 6/7) trong 12 cột A-L (thay vì dàn trải hết 29 cột bảng dưới) với nền nhãn `#F8FAFC`, tiêu đề căn giữa A1:L1. Thay viền đáy dòng tổng cộng ở cuối bảng từ 2 gạch kép (`BORDER_DOUBLE`) thành 1 gạch đơn duy nhất (`BORDER_THIN`), giữ số tiền phân cách hàng nghìn. Kiểm tra cú pháp PHP đạt, `npm run build` thành công 100% (0 lỗi). Không đổi schema, migration, import legacy, thanh toán hoặc các luồng đặt phòng khác.



- 2026-11-11: Room Plan / Booking nhanh: khi chọn nhiều loại phòng có giá chuẩn khác nhau, ô Giá vẫn hiển thị `0` để chờ nhập giá chung nhưng không còn gửi `0` xuống tất cả phòng. Chưa nhập/xóa Giá giữ giá chuẩn từng loại/dạng phòng; chỉ giá người dùng thực sự nhập mới ghi đè chung toàn bộ phòng chọn. Rate Code và giá chuẩn `0` giữ quy tắc cũ. Không đổi API, schema, import, Room Map, Checkout hoặc AV/OCC.



- 2026-11-11: Room Map / Day-use: đối chiếu legacy xác nhận Day-use cùng ngày vẫn tính một OCC trong thời gian đang check-in. Room Map và danh sách Đang ở nay nhận diện Day-use `status=1` cùng ngày là phòng đang ở, tính vào cả `occupied_current` và `occupied_projected` (hai vế thẻ Đang ở); sau checkout (`status=2`) tự loại khỏi cả hai và được tính tại Đã đi theo `CheckoutDate`. Không đổi schema, API contract, route, quyền hay mapping/import legacy. Đã bổ sung hồi quy trạng thái chưa nhận -> đang ở -> đã trả; cần chạy PHPUnit khi có `backend/vendor`.



- 2026-11-11: Room Map / Danh sách phòng đi: ổn định dữ liệu phòng đến = phòng đi trong ngày bằng cách gắn cả cờ đến và đi trên Room Map ở ngày vận hành lẫn tương lai. Danh sách `Đã trả` nay lọc theo `BookingRoom.CheckoutDate` (ngày trả thực tế), chỉ fallback `departure_date` cho dữ liệu legacy thiếu ngày trả; frontend dùng cùng quy tắc. Không đổi schema, migration, route, quyền hay mapping/import legacy. Đã bổ sung test hồi quy; cần chạy PHPUnit khi có `backend/vendor`.



- 2026-11-11: Dòng 151 Sheet THEO DÕI VẤN ĐỀ CẦN ĐIỀU CHỈNH — Room Map tương lai: chuẩn hóa dữ liệu lưới, sáu thẻ Đến/Đi/Ở/OOO/OOS/Công suất và danh sách mở từ thẻ theo đúng ngày được chọn. Booking chưa check-in được hiện là dự kiến đến, ở hoặc đi theo từng ngày của giai đoạn; lịch khóa đọc theo ngày xem; danh sách bỏ response cũ khi đổi ngày nhanh; chế độ tương lai vẫn chỉ đọc. Không đổi schema, migration, import legacy, quyền hoặc route API. `npm run build` đạt; PHPUnit bị chặn do thiếu `backend/vendor/autoload.php`; cần UAT dữ liệu thực ngày đến–ở–đi và OOO/OOS.



- 2026-11-11: Dòng 111 Sheet FIX FE — Đăng ký / Thông báo booking (`BookingNotificationsModal.vue`): Xóa nút Đóng (`[✖ Đóng]`) ở chân trang do modal đã có nút [X] trên header và hỗ trợ phím `Esc`; chuyển nút Thêm (`[+ Thêm]`) sang vị trí ngoài cùng bên phải, sắp xếp lại footer chuẩn: `Sửa` -> `Lưu` -> `Xóa` -> `Thêm` với căn phải `justify-end items-center` theo chuẩn mục 6.4 FE Design System. Đồng thời tô vàng full ô (`!bg-[#FFF8DB] !border-[#F1DD8A] focus-within:!border-amber-400 focus-within:!ring-1 focus-within:!ring-amber-400`) cho 2 trường bắt buộc Ngày bắt đầu và Ngày kết thúc thay vì chỉ tô nền 1 phần văn bản. `npm run build` thành công trong 4.27s (0 lỗi). Không đổi API, database, migration hay import legacy.



- 2026-11-11: Dòng 110 Sheet FIX FE — Sơ đồ phòng / Thông tin khách & Toàn hệ thống: Khắc phục triệt để lỗi nhảy định dạng ngày tháng năm khi sửa (vd: `14/05/1994`). Nâng cấp thuật toán `maskDateInput` trong [`room-info-date-utils.js`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/room-info-date-utils.js) sang cơ chế phân đoạn độc lập (`[DD] / [MM] / [YYYY]`), hỗ trợ cả 4 số và 2 số năm (`fourDigitYear`); sửa/xóa ngày hoặc tháng độc lập không còn bị dồn số của năm; cho phép gõ số 1 ở tháng để nhập tháng 10, 11, 12 mà không bị tự động pad thành `01/`; sửa triệt để lỗi gõ 1 số ở ngày (vd gõ `1`, `2`, `3`, `0`) bị tự động nhảy thành `01/`, `02/`, `03/`, `00/` bằng cách chỉ auto-pad khi gõ rõ `5/` từ đầu, cho phép gõ tiếp số thứ hai để hoàn chỉnh ngày (`1` -> `18/`, `2` -> `25/`, `3` -> `31/`) và chỉ tự động pad `01/` khi blur/Enter; ràng buộc số ngày theo tháng và năm nhuận (`isLeapYear`, `getMaxDaysInMonth`); khắc phục lỗi DOM thừa ký tự năm (`04/01/19939`) bằng cách thêm `:maxlength="fourDigitYear ? 10 : 8"` và đồng bộ `event.target.value = masked`. Đồng bộ thuật toán và thuộc tính `maxlength` sang component dùng chung [`SingleDatePicker.vue`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/components/SingleDatePicker.vue) và modal danh sách khách [`GuestInfoModal.vue`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/GuestInfoModal.vue) giúp sửa triệt để lỗi trên toàn bộ hệ thống (`GuestDetailModal.vue`, `CreateRegistrationPage.vue`, `CheckoutPage.vue`...). Kiểm thử tự động `room-info-date-utils.test.js` (18/18 pass 100%), `npm run build` thành công trong 4.60s (0 lỗi). Không đổi API, database, migration hay import legacy.



- 2026-11-06: Dòng 106–109 Sheet FIX FE — Danh sách báo cáo dài chỉ cuộn ở menu lá của `ReportHeaderMenuTree.vue`, không cắt submenu mở ngang. `GuestDetailModal.vue` cho phép lưu trống Số giấy tờ, đồng bộ bo góc/chiều cao control không bắt buộc trong chính modal (bao gồm date picker và cả hai `GuestSuggestInput`); input gợi ý phủ đủ chiều rộng cột, viền thường trung tính, chỉ focus mới xanh nước `#1677ff`, giữ nền trắng ô thường và vẫn bắt buộc Họ tên, Quốc tịch bằng nền/viền vàng. `CreateRegistrationPage.vue` đánh dấu bắt buộc đúng chuẩn Design System cho Thị trường/Nguồn khách; khi rời trang có thay đổi, lưu cả trạng thái ẩn/hiện lẫn thứ tự cột Chi tiết phòng vào user settings để đồng bộ theo user giữa các máy. Không đổi API, database, schema, migration, import legacy, Room Plan hoặc Checkout.



- 2026-11-06: Dòng 105 Sheet FIX FE — Cấu hình hệ thống / Lỗi load modul cấu hình hệ thống: Khắc phục triệt để lỗi kẹt điều hướng khi chuyển từ Báo Cáo Quản Lý -> icon PMS -> Cấu Hình Hệ Thống. Trong `ReportsPage.vue`, thêm rào chắn `route.path.startsWith('/reports')` cho watcher `route.query.report`, watcher `pmsWorkspaceKey` và hàm nạp báo cáo bất đồng bộ `loadReports()`, ngăn chặn việc gọi `router.replace` ngầm ghi đè URL khi đang chuyển trang; cố định khóa `pmsWorkspaceKey` với route `/reports` và bọc an toàn `tab.report?.id || tab.id` trong `saveWorkspace()`. Trong `ConfigPage.vue`, thêm guard kiểm tra `route.path.startsWith('/config')` trong watcher `currentView`. `npm run build` thành công trong 6.31s (0 lỗi). Không đổi API backend, database hay bất kỳ file dùng chung nào.



- 2026-11-06: Dòng 246 Sheet THEO DÕI VẤN ĐỀ CẦN ĐIỀU CHỈNH — Kế hoạch phòng: Ctrl/Cmd chọn các khối trống trước khi tạo Booking; chỉ kéo cạnh phải/ngày đi mới đưa ngày đi mọi khối chọn tới đúng đích con trỏ và mới gộp các khối chạm/đè nhau. Kéo cạnh trái/ngày đến chỉ đổi khối đang kéo, không ảnh hưởng khối khác; khối bị kéo cạnh phải về trước ngày bắt đầu tự mất. Khối chọn hiển thị thanh xanh nhạt bo góc. Việc kéo chỉ thay đổi vùng chọn giao diện; thao tác Lưu tiếp tục dùng request tạo Booking nhanh hiện có. Giá Booking nhanh format dấu phẩy trực tiếp khi nhập; cờ nhập tay độc lập xác định khi nào giá nhập được gửi theo từng phòng, còn Rate chưa nhập hoặc đã xóa giữ payload giá hiện có; tạo nhanh tiếp tục giữ khách chính `Guest 1`. Không thay đổi schema, migration hay mapping/import.



- 2026-11-06: Dòng 103 Sheet FIX FE — Cấu hình hệ thống / Dịch vụ khách sạn (`HotelServiceTab.vue`): Đổi thứ tự 3 cột tỷ lệ và 3 cột switch toggle sang Phí Phục Vụ -> Thuế Tiêu Thụ ĐB -> Thuế trên cả thead và tbody; đồng bộ nhãn modal "Thuế Tiêu Thụ ĐB (%)" và "Bao gồm thuế TTĐB"; nạp danh mục đơn vị tính động từ API `/units-of-measure` vào select Đơn Vị Tính thay cho options hardcode, bảo toàn đơn vị tính cũ nếu chưa có trong danh mục. `npm run build` thành công trong 5.33s (0 lỗi). Không đổi API backend, database hay file dùng chung khác.



- 2026-11-04: Dòng 167 — Báo cáo công suất công ty: thêm metadata `selection_group` cho hai toggle Nhóm theo thị trường/Nhóm theo nguồn khách. `ReportsPage.vue` diễn giải `mode=single` theo metadata; Template Designer cho phép xem/chỉnh mã nhóm và API `PATCH /api/report-definitions/{reportDefinition}/parameter-ui-schema` lưu độc lập metadata này. `ReportDefinitionManagerModal.vue` bảo toàn metadata khi đồng bộ Store. Procedure sắp xếp nhóm theo `GroupHeaderId` tăng dần, doanh thu giảm dần trong nhóm và tên công ty tăng dần khi đồng doanh thu, khớp bằng chứng PDF legacy. Kiểm tra Designer hiển thị chung mã nhóm đạt; `npm run build` đạt; PHPUnit chưa chạy được vì thiếu `backend/vendor/autoload.php`. Không đổi mapping import hoặc dữ liệu nghiệp vụ.



- 2026-11-02: Dropdown Báo cáo sau khi lưu cấu hình được chống race ở `frontend/src/layouts/MainLayout.vue`: mỗi lần tải `/report-definitions` và `/report-menu/navigation` có phiên bản request, chỉ response mới nhất được cập nhật vào menu. Không đổi API, database, quyền, route, cấu hình theo module hoặc dữ liệu import. Cần UAT lưu cấu hình rồi mở dropdown ở đúng module `frontdesk`/`management`.



- 2026-10-30: Fix lỗi `migrate:fresh` trên chi nhánh động (`mysql_data` / `pms_data`):

  - `2026_10_30_103000`: Thêm `DB::getDefaultConnection()` vào danh sách connection để các chi nhánh động được cập nhật `rpt_company_occupancy` đầy đủ khi chạy migrate; đưa logic ngày vận hành `system_date_rolls` vào ngay trong procedure của migration này.

  - `2026_10_30_170000`: Thoát an toàn (`return;`) nếu procedure đã có `system_date_rolls`, chuẩn hóa line endings khi so sánh chuỗi, bỏ `RuntimeException` để không làm đứt đoạn lệnh reset `db:reset-all` / `migrate:fresh`.



- 2026-10-30: Báo cáo chi tiết công suất công ty (`COMPANY_OCCUPANCY_DETAIL` - Dòng 166 Danh Mục Báo Cáo):

  - Chuẩn hóa Stored Procedure `rpt_company_occupancy_detail` qua migration `2026_10_30_190000_update_company_occupancy_detail_report.php` áp dụng đồng bộ cho cả 5 database connections (`mysql`, `mysql_hkt1`, `mysql_hkt2`, `mysql_hkt3`, `mysql_hkt4`).

  - Khắc phục triệt để lỗi tính khách: Chuyển từ công thức nhân `RoomNight * SUM(adults + children)` sang tính `GuestNight` theo từng đêm phòng thực tế (`COALESCE(rnb.adult, 0) + COALESCE(rnb.child, 0)` hoặc `br.adults + br.children_qty`), đưa đêm khách về con số thực 221 (khắc phục lỗi nhân lên 3,083).

  - Tách mốc thời gian quá khứ và tương lai theo ngày vận hành và ngày hệ thống PMS (`operationdate`, `systemdate`), giúp báo cáo load đúng dữ liệu cả khi xem ngày hiện tại hoặc tương lai.

  - Sửa subquery lấy đúng `g.nationality_code` (thay vì `nationality` không tồn tại) và `rc.code` giúp các cột `RoomType`, `Nationality`, `ReferenceCode` hiển thị đầy đủ, không bị rỗng.

  - Đối chiếu chéo số liệu thực tế ngày 20/08/2026 với Báo cáo tổng hợp (`COMPANY_OCCUPANCY` - 167): Đêm phòng (97 = 97), Doanh thu phòng (61,337,000 = 61,337,000), Doanh thu F&B (0 = 0), Doanh thu khác (4,995,000 = 4,995,000), Tổng doanh thu (66,332,000 = 66,332,000) khớp chính xác 100% từng đồng cho tất cả 14 đối tác/công ty.

  - Viết test tự động `CompanyOccupancyDetailReportTest` (2 passed, 155 assertions). `npm run build` thành công trong 7.81s (0 lỗi). Hoàn toàn không sửa bất kỳ file frontend hay backend dùng chung nào.



- 2026-10-30: Rollback cấu hình metadata động theo yêu cầu người dùng: Đã khôi phục nguyên trạng `ReportsPage.vue` về HEAD, loại bỏ các validation rule `presentation`/`runtime` trong `ReportDefinitionController.php`, xóa file migration `2026_10_30_180000_configure_company_occupancy_runtime_rules.php`, và chuẩn hóa lại `parameter_ui_schema` trong database cùng migration `2026_10_30_103000` về schema 8 tham số cơ bản, không còn các trường metadata phức tạp.



- 2026-10-30: Migration Báo cáo công suất công ty đã cô lập theo connection hiện hành của migration runner. Ba migration `2026_10_30_103000`, `160000`, `170000` không còn tự lặp qua alias `mysql`/`mysql_hkt*`; kiểm tra tồn tại metadata table hoặc Procedure trước khi cập nhật. Khắc phục lỗi `migrate:fresh` nhiều database va chạm bảng `report_data_sources` chưa được tạo. PHP lint đạt; chưa tự chạy `migrate:fresh` vì thao tác này xóa dữ liệu branch.



- 2026-10-30: Sửa popup chọn khoảng ngày báo cáo bị cắt trong sidebar có `overflow-y-auto`: `ReportDateRangePicker.vue` Teleport popup vào `body`, định vị fixed theo input, đóng click ngoài/Esc và tự cập nhật khi resize/cuộn. Áp dụng cho mọi báo cáo date-range; không đổi API, dữ liệu hoặc import legacy. Frontend build đạt.



- 2026-10-30: Báo cáo công suất công ty (`COMPANY_OCCUPANCY` - Dòng 167 Danh Mục Báo Cáo, Row 8 Sheet LỖI BÁO CÁO):

  - Template Designer: chọn ô/cấp nhóm Detail Table đồng bộ block-band-Inspector và dùng viền/nền xanh rõ ràng. Panel trái nhận checkbox/radio từ Report Definition liên kết; preview truyền Report Definition và chạy `ReportDatasetEnricher`, nên điều kiện/aggregate runtime (gồm `p_is_grouped`) nhất quán với báo cáo thực tế. Chuẩn hóa schema Data Source dạng array/object để không lỗi render khi field schema lưu theo alias. Chỉ mở rộng API template trả metadata liên kết, không đổi dữ liệu/template đã lưu.

  - Khắc phục ngày vận hành: `rpt_company_occupancy` nay ưu tiên `hotel_configs.SystemDate`, fallback `system_date_rolls.system_date`, và chỉ cuối cùng mới dùng ngày máy chủ. Đã đồng bộ 5 connection; kiểm tra HKT1 ngày vận hành 30/08/2026 trả 1 dòng với 6 đêm phòng. Không đổi dữ liệu booking, UI hay report khác.

  - Backend & Database: Stored Procedure `rpt_company_occupancy` nhận đúng 8 tham số legacy (`p_from_date`, `p_to_date`, `p_area`, `p_company`, `p_segment`, `p_user_sale`, `p_group_by`, `p_include_breakfast`), không có `p_source_code`; hỗ trợ 6 chế độ gom nhóm linh hoạt (không nhóm, ngày, thị trường, nguồn khách, ngày + thị trường, ngày + nguồn khách), tính đúng số đêm lưu trú từ ngày đến trước ngày đi, tính Room Available động từng ngày trừ OOO từ `room_locks` và snapshot lịch sử. Tạo `CompanyOccupancyDataAdapter.php` tính tổng toàn khách sạn `summary_occupancy`, `summary_actual_adr`, `summary_rack_adr` và gán `p_is_grouped`. Tích hợp adapter vào `ReportDatasetEnricher.php` với phạm vi cô lập chỉ dành cho `COMPANY_OCCUPANCY`. Migration `2026_10_30_160000_sync_company_occupancy_legacy_parameter_contract.php` đã đồng bộ metadata cùng hợp đồng 8 tham số trên 5 branch connections (`mysql`, `mysql_hkt1`, `mysql_hkt2`, `mysql_hkt3`, `mysql_hkt4`).

  - Template & Designer ([TemplateEditorModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/hotel/TemplateEditorModal.vue)): Khắc phục triệt để lỗi khi mở cấu hình báo cáo và ấn Lưu: biên dịch hàng 2 đánh số cột 1..11 (`topHeader`), hỗ trợ format `|percent` cho cả cột bảng và ô tùy biến, áp dụng class `.company-occupancy-table` và viền sắc nét 1px `#718096`, class `.company-code` cho cột Mã. Loại bỏ hoàn toàn khối chữ ký thừa `company_occupancy_signatures` (`Người lập biểu` & `Giám đốc khách sạn`) trong cả `content_json` và `content_html`. Khối Ghi chú 8 công thức chuẩn 100% legacy.

  - Logo & Ngày in: Tạo file logo khách sạn tại `backend/public/assets/hotel-logo.png` ngăn lỗi vỡ ảnh; bổ sung `report.generated_date` theo định dạng `dd/mm/yyyy` (không có giờ/giây) khớp mẫu PDF.

  - Giao diện tham số ([ReportsPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reports/ReportsPage.vue)): Xếp gọn thanh điều kiện aside `w-[290px] p-3`, các trường chọn lọc bên trên, cụm 5 switch bên dưới xếp lưới 2 cột tinh gọn đúng theo ảnh hệ thống cũ. Ràng buộc `required: false` cho `p_area` (không bị viền vàng bắt buộc).

  - Dữ liệu runtime & Seeder: Tạo `CompanyOccupancyRuntimeSeeder.php` nạp toàn bộ giao dịch ngày 20/08/2026 cho 14 công ty khớp 100% số liệu legacy (PEGAS, Khách lẻ, Travel Concierge...; 93 đêm phòng, 203 khách, DT phòng 55,277,333, tổng DT 63,167,333; snapshot 129 phòng available trừ 2 phòng OOO). Đã chạy seeder trên cả `mysql` và `mysql_hkt1`.

  - Khắc phục lỗi hiển thị theo ảnh chụp thực tế: Chép `hotel-logo.png` vào `frontend/public/assets/` và inline base64 trong `ReportDefinitionController::hotelContext()` (ngăn triệt để vỡ logo). Căn chỉnh dòng Tổng ở Template 60 (chuyển chữ `Tổng` sang cột Tên công ty, cột Mã để trống, các cột số liệu thẳng hàng với 11 cột header). Sửa cách tính khách theo từng room night bill trong procedure `rpt_company_occupancy`.

  - Kiểm thử: Unit test `CompanyOccupancyDataAdapterTest` pass 3/3; frontend build `npm run build` thành công trong 6.10s (0 lỗi); xuất ảnh preview hệ thống mới (`new_system_rendered_preview.png`) khớp số liệu và giao diện mẫu PDF legacy.



- 2026-10-27: Room Map — Bảng Danh sách tăng chiều rộng tối thiểu và các cột header dài để không bị rút gọn; giữ cuộn ngang cục bộ. Chỉ đổi `RoomMapPage.vue`, không đổi API, dữ liệu, filter hay import legacy. Frontend build đạt.



- 2026-10-27: Room Map — Thanh thống kê đầu trang giữ đủ nội dung cho thẻ Đã đến/Đã đi/Đang ở/Khóa OOO/Khóa OOS/Công suất: đặt chiều rộng tối thiểu và không ngắt nhãn; khi màn hình hẹp, chỉ dải thẻ cuộn ngang. Không đổi API, số liệu, lọc, dữ liệu hay import legacy. Frontend build đạt.



- 2026-10-27: Dòng 265 — Danh sách Phòng Đến/Đi/Ở tách chính xác `NL/EB/TE`: ưu tiên danh sách trẻ/em bé đang hoạt động theo `age_group`, chỉ fallback về `booking_rooms.children_qty`/`babies` khi không có chi tiết; không dùng `extra_bed_qty` cho Em bé. Cột số dùng `tabular-nums`, icon trạng thái vẫn ở cạnh số phòng và yêu cầu đặc biệt giữ luồng hiện có. Chỉ đổi `CheckInPage.vue`, không đổi API, database, import legacy, giường phụ hay luồng nhận/trả phòng. Frontend build đạt.



- 2026-10-27: Khắc phục lớp menu PMS cũ lộ phía dưới Tạo Đăng Ký: App gán key riêng cho route KeepAlive và route thường, buộc Vue gỡ đúng component route cũ khi điều hướng mà vẫn giữ trạng thái Room Map. Không đổi API, dữ liệu, database hay import legacy. Frontend build đạt.



- 2026-10-27: Sửa tooltip Room Map còn hiển thị trên menu PMS khi chuyển trang: Room Map được KeepAlive và tooltip Teleport vào `body`, nên đóng tooltip/context menu tại `onDeactivated`. Không đổi API, dữ liệu, trạng thái phòng hay import legacy. Frontend build đạt.



- 2026-10-27: Dòng 447 — Tab Nhân viên có modal đặt lại mật khẩu mới với hai trường bắt buộc, xác nhận trùng khớp, phím `Esc` và header theo theme. API hiện nhận mật khẩu mới, hash, thu hồi token cũ và giữ `must_change_password=false`; không đổi route, quyền `system.user.manage`, schema, import legacy hoặc luồng đổi mật khẩu cá nhân. Frontend build và PHP lint đạt.



- 2026-10-26: Điều chỉnh UX/UI 4 màn hình theo phản hồi và ảnh thực tế:

  - Khai báo lưu trú (`ResidenceDeclarationPage.vue` - Ảnh 1): Chuyển bảng sang `width: max-content; min-width: 100%; table-layout: auto;`, tăng min-width các cột ngày tháng (95px), giới tính (85px), quốc tịch (170px), địa chỉ (160px), cell-content hiển thị trọn vẹn inline-block không cắt chữ `..`.

  - Thống kê phòng trống (`AvailableRoomsPage.vue`): Đã rollback toàn bộ thay đổi theo yêu cầu người dùng, phục hồi trạng thái nguyên bản.

  - Trả phòng (`CheckoutPage.vue` - Ảnh 3 & 4): Thêm kiểm tra trước điều kiện thanh toán trong `openCheckoutModal` qua `previewCheckoutRooms`. Khi còn phòng chưa thanh toán, hiển thị TRỰC TIẾP form Thông Báo (ảnh 4), tuyệt đối không hiển thị form Xác Nhận (ảnh 3); chỉ hiển thị form Xác Nhận (ảnh 3) khi đủ điều kiện checkout; loại bỏ nút "Đóng" ở footer form Xác Nhận (ảnh 3) chỉ giữ nút "Có"/"Checkout".

  - Sơ đồ phòng (`RoomMapPage.vue` - Ảnh 5): Ghim cố định cả hàng công cụ chọn danh sách (`sticky top-0 z-30 h-[38px]`) và hàng tiêu đề cột `<thead> <th>` (`sticky top-[38px] z-20`) khi cuộn dọc danh sách phòng.

  - `npm run build` thành công 100% trong 5.32s (0 lỗi), bảo toàn 100% logic backend và database.



- 2026-10-26: Dòng 402 Sơ đồ phòng — popup hover tự đo chiều cao thực tế thay cho ngưỡng cố định; tự chọn phía trên/dưới theo viewport và cuộn nội bộ khi không đủ không gian, nên Ghi chú của phòng ở các hàng đầu vẫn xem được. Chỉ đổi `RoomMapPage.vue`; không đổi API, dữ liệu, trạng thái phòng, database hay import legacy. `npm run build` đạt.



- 2026-10-26: Triển khai hoàn tất các Dòng 96, 97, 98, 99, 100, 102 trong Sheet FIX FE (Bỏ qua Dòng 101 theo yêu cầu người dùng):

  - Dòng 100 (Menu module Lễ tân): Đã kiểm tra và xác nhận mục "Channel Manager" hoàn toàn không có trong menu Lễ tân của `MainLayout.vue`.

  - Dòng 102 (Trả phòng - Cảnh báo phòng chưa thanh toán): `CheckoutPage.vue` khi có phòng chưa thanh toán thì CHỈ hiển thị nội dung cảnh báo, ẩn toàn bộ danh sách checkbox khách, ẩn câu hỏi xác nhận và ẩn các nút Có/Checkout/Đóng ở footer; hỗ trợ đóng modal bằng phím `Esc` và nút `×` header; đồng bộ viền và nền thông báo theo màu theme hệ thống.

  - Dòng 97 (Khai báo lưu trú): `ResidenceDeclarationPage.vue` điều chỉnh tỷ lệ cột: thu hẹp các cột ngày/phòng (2.8% - 3.8%) và mở rộng mạnh cột Họ tên (17%, min 195px) giúp hiển thị đầy đủ tên khách không bị cắt chữ, cột Địa chỉ (11.5%, min 160px).

  - Dòng 98 (Thống kê phòng trống): `AvailableRoomsPage.vue` áp dụng `background-clip: padding-box` và bộ chọn CSS trực tiếp trên `th`, `td` giúp giữ nguyên border dọc sắc nét không bị mất khi thu phóng trình duyệt <= 100%.

  - Dòng 96 (Booking - Sửa Booking): `CreateRegistrationPage.vue` mở rộng nút "Chi tiết" ở cột Ăn sáng trẻ em và Thêm giường thành `h-7 px-3 text-xs inline-flex items-center justify-center font-semibold rounded shadow-2xs`; đồng bộ chiều cao ô sửa `initialRoomClass` thành 32px (`h-[32px]`); các trường "Phòng chuyển", "Mã ALM", "Mã phòng" khi bấm sửa chỉ hiển thị nội dung `<span>` không cho sửa; số phòng hiển thị `font-semibold text-[#000000D9]`, các ô dữ liệu khác `font-normal text-[#000000D9]`.

  - Dòng 99 & FE Design System: `style.css` bổ sung mặc định `table td { color: #000000D9; }` đồng bộ màu chữ bảng trên toàn hệ thống.

  - Zero Side Effects & Build: `npm run build` thành công 100% trong 5.18s (0 lỗi), không can thiệp API endpoint hay database.



- 2026-10-23: Triển khai hoàn tất Dòng 86, 87, 90 Sheet FIX FE ([ResidenceDeclarationPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/ResidenceDeclarationPage.vue), [BreakfastPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/BreakfastPage.vue), [BreakfastPrintModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/BreakfastPrintModal.vue), [ActivityLogResource.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Resources/ActivityLogResource.php), [ActivityLogTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/system/components/ActivityLogTab.vue)):

  - Dòng 86 (Khai báo lưu trú): Chuyển ô dữ liệu sang `font-normal text-[#000000D9]`, tiêu đề cột `font-semibold text-[#000000D9]`; nút "Xuất ra file" khi disabled có màu chữ tương phản rõ ràng (`color: #1e293b; background: #e2e8f0; border-color: #cbd5e1`); ô Ngày và ô Tìm kiếm nền trắng `#ffffff` tránh hiểu lầm disable; nút xóa nhanh `(x)` tách biệt khi có giá trị; cột Người lớn `.col-nlon` cố định `border-bottom: 1px solid var(--border) !important` khắc phục lỗi mất line hàng.

  - Dòng 87 (In phiếu ăn sáng): Bảng dữ liệu Roboto 12px, tách ô tiêu đề riêng và có icon kính lúp tìm kiếm popover ở từng cột; xóa cột thừa Q và đồng bộ `colspan="9"` trên các dòng phân cấp nhóm; modal in lược bỏ các ghi chú hướng dẫn dài, tiêu đề ngày đổi thành `Từ Ngày` và `Đến Ngày` Title Case; nút footer đổi thành duy nhất "In" (`.btn-pms-primary`), bỏ nút Đóng ở footer, hỗ trợ phím `Esc`; khi bấm "In" mở trực tiếp hộp thoại máy in của trình duyệt (`window.print()`), bỏ modal tùy chỉnh mẫu.

  - Dòng 90 (Lịch sử thao tác): Cột Mã phòng chỉ hiển thị mã G (`G0000043`...), loại bỏ fallback số phòng vật lý đối với `BookingRoom` và các thao tác liên quan, giữ số phòng chi tiết trong cột Mô tả; giao diện chuẩn FE Design System (12px, font-semibold `#000000D9` cho tiêu đề/nhãn, font-normal `#000000D9` cho dữ liệu/ô nhập); nút icon tìm nhanh ở 3 cột Mã đăng ký, Mã phòng, Mô tả; bỏ line dọc ở các ô dữ liệu (`td`); toolbar 32px (`h-8`), nút theo chuẩn `.btn-pms-primary`, `.btn-pms-secondary`, `.btn-pms-close`; modal chi tiết bo góc `rounded-xl`, hỗ trợ phím `Esc` đóng nhanh.

  - Kiểm thử & Zero side effects: `npm run build` thành công 100% trong 4.89s (0 lỗi), backend tests `ActivityLogEnhancementTest` (21 tests, 82 assertions) và `BookingBusinessRulesTest` (87 tests, 480 assertions) pass 100%.



- 2026-10-23: Chuẩn hóa toàn diện Title Case & Typography cho tất cả các thanh tab bar trong phân hệ Cấu Hình Hệ Thống ([HotelDefinition.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/HotelDefinition.vue), [RoomDefinition.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/RoomDefinition.vue), [SystemDefinition.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/SystemDefinition.vue), [RateSetup.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/RateSetup.vue), [HousekeepingMenuDefinition.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/HousekeepingMenuDefinition.vue), [ConfigPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/ConfigPage.vue)):

  - Viết hoa từ đầu mỗi chữ (Title Case): Khử triệt để chữ in hoa toàn bộ (UPPERCASE) ở các tab, chuyển sang Title Case tiếng Việt chuẩn mực:

    + Định Nghĩa Khách Sạn: `Thông Tin Khách Sạn`, `Dịch Vụ Khách Sạn`, `Ca Làm Việc`, `Cấu Hình`, `Chi Nhánh`, `Mẫu In`, `Bộ Phận Dịch Vụ`.

    + Định Nghĩa Buồng Phòng: `Tên Loại Phòng`, `Dạng Phòng`, `Giá Phòng Chuẩn`, `Phòng`.

    + Định Nghĩa Hệ Thống: `Hình Thức Thanh Toán`, `Tiền Tệ`, `Đơn Vị Tính`, `Tình Trạng Đăng Ký`, `Cấu Hình Housekeeping`.

    + Thiết Lập Giá: `Mã Giá Phòng`, `Gói Dịch Vụ`.

    + Định Nghĩa Menu Buồng Phòng: `Outlet`.

  - Typography & Màu sắc (FE Design System): Font Roboto (`font-roboto`), kích thước thống nhất 12px (`text-xs`), trọng số tiêu đề tab `font-semibold` (600), tab active `font-bold` (700); tab chưa chọn (inactive) màu chuẩn `#000000D9` (loại bỏ hoàn toàn text-slate-500/mờ xám), hover đổi màu theme `#006bdb`; tab đang chọn (active) mang màu theme `#006bdb` với gạch chân `border-b-2 border-[#006bdb]`. Padding thu gọn `px-2.5 py-1.5` tránh thanh cuộn ngang trên laptop.

  - Tương thích ngược: Hàm `isTabActive()` so sánh case-insensitive, tự động tương thích 100% với cả query URL cũ và mới. Frontend build thành công 100% (4.92s, 0 lỗi).



- 2026-10-23: Triển khai hoàn tất Dòng 78 Sheet FIX FE cho phân hệ Cấu Hình Hệ Thống / Định Nghĩa Khách Sạn ([HotelDefinition.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/HotelDefinition.vue) và 7 tab con trong `frontend/src/pages/config/components/hotel/`):

  - Thanh Tab Bar ([HotelDefinition.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/HotelDefinition.vue)): Tiêu đề các tab Title Case (`Thông Tin Khách Sạn`, `Dịch Vụ Khách Sạn`, `Ca Làm Việc`, `Cấu Hình`, `Chi Nhánh`, `Mẫu In`, `Bộ Phận Dịch Vụ`); thu gọn padding `px-2.5 py-1.5`, active `#006bdb bg-white shadow-2xs font-bold`, inactive `text-[#000000D9] hover:text-[#006bdb]`; hỗ trợ URL query `?view=hotel-definition&tab=...` linh hoạt, không sinh thanh cuộn ngang trên laptop.

  - Tab Thông Tin Khách Sạn ([HotelInfoTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/hotel/HotelInfoTab.vue)): Phóng to mã QR từ 112px lên 136px trong khung `w-40 h-40 rounded-xl`; sửa lỗi upload logo khách sạn (preview tức thì bằng `URL.createObjectURL`, reset `input.value` khi click để chọn lại cùng file, chuẩn hóa `getImageUrl` qua proxy `/uploads/`); typography chuẩn FE Design System, trường bắt buộc nền vàng `#FFF8DB`.

  - Tab Dịch Vụ Khách Sạn ([HotelServiceTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/hotel/HotelServiceTab.vue)): Bảng dữ liệu chuyển về `font-normal text-[#000000D9]`, tiêu đề cột Title Case căn giữa có border; ô tìm kiếm có nút xóa nhanh `(x)`; form modal sắp xếp thuế phí (Phí PV -> Thuế ĐB -> Thuế), Phí PV mặc định 5%, 3 switch thuế phí bật mặc định, Folio giới hạn 1, 2, 3; lược bỏ nút Đóng ở footer.

  - Tab Ca Làm Việc ([WorkShiftTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/hotel/WorkShiftTab.vue)): Ô dữ liệu `font-normal text-[#000000D9]`; modal có trường bắt buộc nền vàng `#FFF8DB`, nút `(x)`, hỗ trợ kéo thả và `Esc`, bỏ nút Đóng ở footer.

  - Tab Cấu Hình ([HotelConfigTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/hotel/HotelConfigTab.vue)): Ô dữ liệu `font-normal text-[#000000D9]`; ô tìm kiếm có nút `(x)`; modal Tên cấu hình nền vàng `#FFF8DB`, bỏ nút Đóng ở footer.

  - Tab Chi Nhánh ([BranchTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/hotel/BranchTab.vue)): Ô dữ liệu `font-normal text-[#000000D9]`; nhãn modal chuẩn hóa tiếng Việt Title Case (`Đường Dẫn Kết Nối API`, `Đường Dẫn Kết Nối API Báo Cáo`), trường bắt buộc nền vàng `#FFF8DB`, nút `(x)`, bỏ nút Đóng ở footer.

  - Tab Mẫu In ([TemplateTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/hotel/TemplateTab.vue)): Nhóm chức năng in màu active `#006bdb`, inactive `#000000D9`; ô dữ liệu `font-normal text-[#000000D9]`; dropdown Thiết Kế Đang Sử Dụng có option `-- Chưa chọn thiết kế --` là disabled placeholder và nút `(x)` xóa nhanh, màu chữ tiêu đề khu vực `#000000D9`.

  - Tab Bộ Phận Dịch Vụ ([ServiceDepartmentTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/hotel/ServiceDepartmentTab.vue)): Nhóm bộ phận active `#006bdb`, inactive `#000000D9`; ô dữ liệu `font-normal text-[#000000D9]`; modal chọn dịch vụ bắt buộc nền vàng `#FFF8DB`, nút `(x)` mô tả, bỏ nút Đóng ở footer.

  - Zero Side Effects: 100% thay đổi cục bộ trong module Cấu hình / Định nghĩa khách sạn, không ảnh hưởng các màn hình khác hoặc API backend. Kiểm thử `npm run build` thành công 100% (6.33s, 0 lỗi).

- 2026-10-23: Triển khai & tinh chỉnh hoàn tất Dòng 81 Đến 84 Sheet FIX FE cho phân hệ Cài Đặt (Config Tabs) ([RateSetup.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/RateSetup.vue), [HousekeepingMenuDefinition.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/HousekeepingMenuDefinition.vue), [DesignTemplateTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/DesignTemplateTab.vue), [DatabaseBackupTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/DatabaseBackupTab.vue), [ConfigPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/ConfigPage.vue)):

  - Dòng 81 (Thiết Lập Giá): Tab chưa chọn màu đen `#000000D9`, tab đang chọn màu theme `#006bdb`; điều chỉnh chiều cao 2 panel trên lên `h-[225px] shrink-0` (padding `p-2.5`, nút `h-7.5`), vừa vặn không sinh cuộn dọc và dành tối đa chiều cao cho panel bảng ma trận giá phòng bên dưới (`min-h-[220px] flex-1`); tiêu đề form hiển thị chuẩn Title Case viết hoa từ đầu mỗi chữ "Chi Tiết Thiết Lập Giá"; tiêu đề bảng mã giá bên trái căn giữa Title Case có border, ô dữ liệu `font-normal text-[#000000D9]`; chuyển toàn bộ chữ in đậm ở bảng ma trận giá và daily grid về `font-normal text-[#000000D9]`; trường Mã giá phòng khóa xám khi Sửa, nền vàng khi Tạo mới; modal Quản lý loại giá bổ sung nút Xóa (thùng rác đỏ) có ràng buộc nghiệp vụ chặn xóa nếu đang gán rate code/daily mapping.

  - Dòng 82 (Định Nghĩa Buồng Phòng): Bảng Outlet header căn giữa Title Case có border, dữ liệu dòng `font-normal text-[#000000D9]`; mở rộng cột Hình Ảnh (`w-20`) và kích thước ảnh thumbnail (`w-9 h-9`); form mở rộng khung ảnh xem trước lên `w-14 h-14`; nút Thêm Outlet đồng bộ class `.btn-pms-primary`; trường Mã Outlet khóa xám khi Sửa, vàng khi Tạo mới; Tên Outlet nền vàng bắt buộc kèm nút xóa nhanh `(x)`.

  - Dòng 83 (Mẫu In & Báo Cáo): Danh sách nhóm mẫu bên trái `font-normal text-[#000000D9]` khi chưa chọn, `#006bdb bg-sky-50` khi chọn; tiêu đề bảng mẫu Title Case căn giữa, dữ liệu `font-normal text-[#000000D9]`; ô Tên mẫu tạo nhanh nền vàng `#FFF8DB` kèm nút xóa nhanh `(x)`.

  - Dòng 84 (Sao Lưu & Khôi Phục DB): Thay thế icon database bị biến dạng/méo bằng SVG database cylinder chuẩn trong DatabaseBackupTab và ConfigPage; Banner chuyển sang nền trắng viền sáng tương phản cao (`bg-white border-slate-200 text-[#000000D9]`); dropdown Phạm Vi nhãn `font-normal text-[#000000D9]`, select chữ `text-[#000000D9] font-normal`; bảng tổng quan Database font Roboto 12px, header căn giữa có border, toàn bộ dữ liệu dòng (ALL, SYSTEM, chi nhánh) chuyển về `font-normal text-[#000000D9]`.

  - Điều hướng: Sửa triệt để lỗi ấn chuột quay lại (mouse back) bị văng ra Trang chủ bằng cách dùng `router.push` thay vì `router.replace` khi chuyển view con trong Cấu hình hệ thống, đảm bảo nút chuột quay lại (mouse back) luôn đưa người dùng về Menu 7 ô Cấu hình hệ thống trước khi quay về Trang chủ.

  - Zero Side Effects: Toàn bộ thay đổi cục bộ trong 4 component của ConfigPage và ConfigPage.vue, không đụng chạm file dùng chung, không sửa DB hay API backend. Frontend build thành công 100% trong 5.55s (0 lỗi).



- 2026-10-23: Triển khai hoàn tất Dòng 74 Sheet FIX FE cho phân hệ Buồng Phòng / Tạo Menu ([CreateMenuTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/housekeeping/components/CreateMenuTab.vue), [SearchableSelect.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/housekeeping/components/SearchableSelect.vue)):

  - Đồng bộ typography & thẩm mỹ FE Design System: Toàn bộ phân hệ đồng bộ font Roboto 12px (`text-xs`), tiêu đề/nhãn/tên nhóm `font-semibold text-[#000000D9]`, ô nhập & dữ liệu `font-normal text-[#000000D9]`, placeholder `#A8B0BF`.

  - Đồng bộ Tab Bar & Toolbar (Note 19/10): Thu gọn chiều cao thanh tab (`py-1.5`) và toolbar (`py-2`); tên outlet Title Case (`toTitleCase`), bỏ uppercase và gạch chân dưới; tab chưa chọn màu `#000000D9`, active màu theme `#006bdb`; toolbar có nút xóa nhanh `(x)` cho tất cả ô tìm kiếm, khoảng giá, trạng thái, kho; placeholder mặc định "Tất cả" `#A8B0BF`.

  - Tối ưu kích thước thẻ sản phẩm (Note 19/10): Thu gọn thẻ sản phẩm từ 110x130px xuống 96x110px (ảnh 96x80px, avatar 32x32px, giá gradient text-[11px] phân cách phẩy), thẻ Tạo Sản Phẩm 96x110px, padding nhóm `p-3`, đảm bảo hiển thị 10-12 thẻ / hàng trên màn hình laptop, không bị popup hover che khuất.

  - Nâng cấp Modal Sản Phẩm: Header modal đồng bộ màu theme hệ thống `var(--pms-custom-theme, #006bdb)` (`topbarThemeBg`), hỗ trợ drag & drop, nút [X] và phím `Esc`; lược bỏ nút Đóng ở footer; Mã sản phẩm hiển thị mã thực tế backend sinh (`product_code`, font-normal text-xs text-[#000000D9]); 3 trường bắt buộc (Tên, Nhóm, Đơn vị tính) có nền vàng nhạt `#FFF8DB` và viền `#F1DD8A`; SearchableSelect thông minh bỏ dấu tiếng Việt kết hợp xếp hạng relevance score; cơ chế tính giá tự động suy ngược và giữ giá bán cuối khi đổi % thuế/phí; ảnh sản phẩm tự động fallback về ảnh outlet nếu chưa có ảnh riêng; ô Mô Tả Thêm có nút xóa nhanh `(x)`.

  - Zero Side Effects: Can thiệp 100% cục bộ trong `CreateMenuTab.vue` và `SearchableSelect.vue`, không tác động file khác, không đổi DB hay backend. Kiểm thử `npm run build` thành công 100% (5.64s, 0 lỗi).



- 2026-10-23: Triển khai hoàn tất Dòng 72 Sheet FIX FE cho phân hệ Buồng Phòng / Kiểm Kê Tồn Kho Định Kỳ ([InventoryTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/housekeeping/components/InventoryTab.vue)):

  - Đồng bộ theme màu & nút chức năng: Header của modal Kiểm Kê Tồn Kho Định Kỳ và modal Chọn Sản Phẩm đồng bộ `var(--pms-custom-theme, #006bdb)`; nút Thêm & Lưu dùng `.btn-pms-primary`, nút Xóa dùng `.btn-pms-danger`, nút Xuất Excel & Thống Kê dùng `.btn-pms-secondary`. Lược bỏ nút Đóng ở footer (hỗ trợ nút [X] ở header và phím `Esc`).

  - Typography & Tiêu đề cột: Font Roboto 12px (`text-xs`), tiêu đề modal/nhãn/tiêu đề cột `font-semibold text-[#000000D9]`, dữ liệu `font-normal text-[#000000D9]`, placeholder `#A8B0BF`. Tiêu đề cột kiểm kê căn giữa `text-center align-middle`, viền đầy đủ `border border-slate-200`, Title Case (`Mã Kiểm Kê`, `Mã Sản Phẩm`, `Tên Sản Phẩm`, `Đơn Vị`, `Tồn Đầu Kỳ`, `Số Lượng Thực Tế`, `Số Chênh Lệch`, `Ghi Chú`).

  - Đổi màu dữ liệu các cột `Mã Kiểm Kê`, `Mã Sản Phẩm`, `Đơn Vị` sang `text-[#000000D9] font-normal text-xs` (Note 19/10).

  - Định dạng Tháng / Năm chuẩn `mm/yyyy`; đồng bộ 5 trường header grid chiều cao chuẩn `h-8`.

  - Nút xóa nhanh `(X)` cho cả ô Ghi chú chung và từng dòng sản phẩm.

  - Người Kiểm Kho mặc định lấy user đăng nhập (`authStore.user?.name`), khóa readonly không cho sửa.

  - Bộ nút tăng/giảm (+/- stepper) cho Tồn Đầu Kỳ (`well_balance`) và Số Lượng Thực Tế (`stoke_take`), tự động tính toán Số Chênh Lệch thời gian thực.

  - Modal Chọn Sản Phẩm (`showAddProductCheckModal`) đồng bộ theme màu, tiêu đề cột `Sản Phẩm Buồng Phòng` Title Case căn giữa, font Roboto 12px `#000000D9`, nút Thêm dùng `.btn-pms-primary`.

  - Không sửa API backend, DB hay file dùng chung (Zero Side Effects). Kiểm thử `npm run build` thành công 100% (8.48s, 0 lỗi).



- 2026-10-23: Dòng 95 Kế hoạch phòng: tooltip tách cọc chưa dùng và thanh toán đã hoàn tất bằng helper dùng chung; khử trùng payment theo `id`, loại trừ chuyển cọc nội bộ và dòng hủy/sửa/xóa. Còn lại không âm = Tổng tiền BK - cọc - thanh toán. Ghi chú ưu tiên `Booking.note`, sau đó yêu cầu đặc biệt và ghi chú phòng; icon tiền chỉ hiện khi có cọc hợp lệ. Không đổi API, schema, import, Checkout, dữ liệu payment, giá phòng hoặc Day Use. Kiểm thử `room-plan-amounts.test.js` 10/10 và frontend build thành công.



- 2026-10-23: Đăng ký Day Use: phòng vật lý và AV theo loại phòng kiểm tra theo khoảng nửa mở `[giờ đến, giờ đi)` khi cùng ngày. Hai lượt không giao giờ được phép dùng cùng phòng/cùng loại; dropdown số phòng truyền giờ đến/đi cho API và cache tách theo khung giờ. Giao giờ, booking qua đêm, OOO/OOS hoặc giờ thiếu/không hợp lệ vẫn chặn. Không đổi schema, import, giá hoặc tính tiền.



- 2026-10-23: Kế hoạch phòng: tooltip Day Use cùng ngày hiển thị đúng 0 đêm thay vì fallback 1 đêm. Chỉ đổi dữ liệu trình bày và chặn tách phòng 0 đêm; không đổi tiền phòng, API, database, OCC/AV hoặc import.



- 2026-10-23: Kế hoạch phòng: Day Use giữ độ rộng theo giờ đến/đi ở cả hai chế độ. Khi bật Xem đêm, thanh dịch trái nửa ô ngày theo quy tắc booking thường và chặn tại đầu ô; không đổi API, database, OCC/AV, kéo thả, tính tiền hoặc import.



- 2026-10-23: Room Plan: loại trùng `ServiceBill.Ma` khi cùng bill RM xuất hiện ở relation phòng và Master. GAL4 Day Use 30/08/2026 hiển thị đúng 650.000đ thay vì 1.300.000đ; không sửa dữ liệu bill, API, schema, import hoặc Checkout.



- 2026-10-23: Dòng 392 Room Map: Day Use có ngày đến bằng ngày đi, chưa check-in được tính vào Phòng đi chờ trả và loại khỏi Phòng đang ở. Chỉ thay đổi `RoomOccupancyStatisticsService`; không đổi API contract, schema, import, trạng thái booking/phòng hay luồng check-in/check-out. Bổ sung `RoomOccupancyStatisticsTest` cho ca hồi quy.



- 2026-10-23: Triển khai hoàn tất Dòng 63, 66, 67 Sheet FIX FE cho phân hệ Buồng Phòng (Housekeeping) ([PrintTasksTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/housekeeping/components/PrintTasksTab.vue), [PostBillHousekeepingTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/housekeeping/components/PostBillHousekeepingTab.vue), [LostAndFound.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/housekeeping/components/LostAndFound.vue)):

  - Dòng 63 (In Phân Công Phòng): Bổ sung 2 lựa chọn phễu lọc buồng phòng "Phòng OOO" (`ooo`) và "Phòng OOS" (`oos`) trong `hkFilterOptions`; tính toán chính xác cờ `is_ooo` và `is_oos` trong computed `allRooms` theo `room_status_code` và `lock_type`; hoàn thiện lọc tương ứng trong `filteredRooms`.

  - Dòng 66 (Đăng Hóa Đơn Buồng Phòng): Mở rộng chiều dài dọc của dropdown menu Phòng / Khách lên `max-h-[420px]` (options list `max-h-[360px]`), giữ nguyên chiều ngang; khóa và làm mờ các phòng/khách có No Post trong dropdown với tooltip giải thích lý do; phân biệt khách chính (in đậm cả số phòng và tên khách `#000000D9`) và khách phụ (in thường); sắp xếp subgroups và sản phẩm theo ABC tiếng Việt; bỏ đường viền gạch dưới của tab outlet (`border-none`), active màu `#2563EB`; cân bằng grid cột bảng dịch vụ giỏ hàng `[36px_minmax(140px,1.2fr)_100px_90px_100px_110px_115px_44px]`; chuẩn hóa STT và tiêu đề cột Title Case, căn giữa tiêu đề `Sản Phẩm`.

  - Dòng 67 (Đồ Thất Lạc): Khử triệt để lỗi ép `uppercase` và màu `#475569` từ CSS toàn cục rò rỉ của `CreateRegistrationPage.css` bằng cách đổi tên wrapper container sang `.lf-table-wrap`, gán trực tiếp `normal-case text-[#000000D9]` vào từng `<th>`, chuyển dữ liệu `item_found` sang `font-normal text-[#000000D9]`, placeholder rỗng chuẩn `#A8B0BF`, và bổ sung scoped CSS với `!important` đảm bảo toàn bộ tiêu đề là Title Case `font-semibold` `#000000D9` và nội dung `font-normal` `#000000D9`; mở rộng ô chọn Tình trạng (`w-[135px]`), droplist chỉ có 2 lựa chọn ("Lost", "Found"), nút `(x)` tại `right-6` reset về "Tất cả"; chuyển modal section headers sang Title Case `font-semibold` (bỏ `uppercase`) và lược bỏ nút "Hủy" footer.

  - Bảo toàn 100% logic backend, API và các modal nhúng từ Lễ tân (Zero Side Effects).

  - Kiểm thử: `npm run build` thành công 100% trong 5.93s (0 lỗi).

  - Khắc phục lỗi thứ tự tầng: Thay thế `.sort()` mặc định bằng computed `sortedFloorNumbers` với logic so sánh số tự nhiên `sort((a, b) => a - b)`, đảm bảo các tầng sắp xếp tuần tự chuẩn xác: TẦNG 1, TẦNG 2, TẦNG 3... TẦNG 10, TẦNG 11.

  - Đồng bộ Typography & Màu sắc chuẩn FE Design System: Đổi màu chữ Tầng (`.floor-label`) sang `#000000D9`, `font-weight: 600`; đổi màu chữ Loại phòng (`.room-type`) sang `#000000D9`, `font-weight: 400`; đồng bộ toàn bộ nhãn lọc, nhãn ca trực, dropdown và text phụ sang màu `#000000D9`.

  - Bảo toàn 100% logic phân công, in ấn, không tác động màn hình khác (Zero Side Effects).

  - Kiểm thử: `npm run build` thành công 100% trong 4.95s (0 lỗi); kiểm tra trực quan trên trình duyệt xác nhận hiển thị chuẩn xác.



- 2026-10-22: Tự động hiển thị đúng mã công ty tiếp theo khi mở modal Thêm Công Ty ([CompanyTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/company/CompanyTab.vue), [CompanyController.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Controllers/Api/CompanyController.php)):

  - Loại bỏ hoàn toàn text cứng `'Code'`. Thêm hàm `getNextCompanyCode()` tự động tính toán mã tiếp theo theo chuẩn PMS (ví dụ `CTY0005` khi đã có `CTY0001` - `CTY0004`).

  - Gán trực tiếp vào form và hiển thị trên input readonly. Backend `store()` bổ sung rule validation cho `code` để tiếp nhận và lưu đồng bộ.

  - Build frontend đạt 100% trong 4.68s (0 lỗi). Bảo toàn 100% logic khác.



- 2026-10-22: Loại bỏ chữ "Chưa chọn" tại các ô dropdown select trong modal Thêm / Sửa Công ty ([CompanyTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/company/CompanyTab.vue)):

  - Cả 5 dropdown (Người đặt phòng, Người bán, Thị trường, Nguồn khách, Chi nhánh) chuyển option mặc định sang `<option value=""></option>` (để trống thay vì hiện chữ "Chưa chọn").

  - Giao diện sạch sẽ, hiển thị trạng thái trống kết hợp nút `✕` xóa nhanh tiện lợi. Build frontend thành công 100% trong 4.93s (0 lỗi). Bảo toàn tuyệt đối logic binding và API.



- 2026-10-22: Đồng bộ nút sắp xếp bảng màn hình Công Ty ([CompanyTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/company/CompanyTab.vue)) giống màn hình D.S Công Việc:

  - Thiết kế nút sắp xếp không viền ngoài (Borderless SVG Sort Icons): Bỏ cặp ký tự tam giác `▲` `▼` cũ; sử dụng icon SVG hai chiều `ArrowUpDown` thanh mảnh (`w-3.5 h-3.5 text-slate-400 group-hover:text-slate-600`) khi chưa sắp xếp; khi active hiển thị mũi tên đơn hướng to rõ (`stroke-[2.8] text-[#006bdb]` màu xanh theme PMS: `↑` khi tăng dần, `↓` khi giảm dần). Áp dụng cho các cột `Mã` và `Tên Giao Dịch`.

  - Triển khai cơ chế 3 trạng thái click luân phiên (asc -> desc -> none reset về ban đầu) kèm tooltip `:title` thông minh.

  - Kiểm thử: `npm run build` thành công 100% (5.20s, 0 lỗi); browser automation xác thực trực quan 4 trạng thái sắp xếp chuẩn xác. Bảo toàn 100% logic khác (Zero Side Effects).



- 2026-10-22: Triển khai hoàn tất Dòng 58 & 59 Sheet FIX FE cho phân hệ Công Ty (Company Tab) ([CompanyTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/company/CompanyTab.vue)):

  - Dòng 58 (Giao diện tổng danh sách Công ty): Font Roboto 12px, tiêu đề/header bảng `semi-bold` (600) màu `#000000D9`, ô dữ liệu `regular` (400) màu `#000000D9`; `<th>` căn giữa ngang dọc (`text-center align-middle`), viền đầy đủ `border border-slate-200`, Title Case. Ẩn hoàn toàn cột "Mã giá phòng" và nút "Đồng bộ" trên toolbar (vẫn giữ nguyên logic `sync_acc` phục vụ thanh toán nợ lễ tân tại CheckoutPage); cột "Công nợ tối đa" định dạng dấu phẩy phân cách hàng triệu; khử triệt để chuỗi dữ liệu "NULL" / "null" ở cột Tax và Số điện thoại.

  - Dòng 59 (Modal Thêm / Sửa Công ty): Header modal và nút Lưu đồng bộ màu hệ thống (`var(--pms-custom-theme, #006bdb)`), bỏ nút Đóng ở footer (hỗ trợ nút ✕ trên header và phím `Esc`). Trường bắt buộc có nền vàng `#FFF8DB`, viền `#F1DD8A`, nhãn có `*` đỏ, placeholder `#A8B0BF`. Tích hợp nút ✕ xóa nhanh trên các ô nhập và riêng biệt ngay cạnh mũi tên `▼` trên cả 5 dropdown select (Người đặt phòng, Người bán, Thị trường, Nguồn khách, Chi nhánh). Ẩn hoàn toàn "Mã giá phòng" khỏi modal. Đồng bộ 2 nút switch toggle chuẩn bo tròn active xanh sky. Format Công nợ tối đa có dấu phẩy khi nhập. Ghi chú rõ Chi nhánh là chi nhánh kinh doanh của đối tác.

  - Bảo toàn 100% logic nghiệp vụ khác và không tác động ngoài [CompanyTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/company/CompanyTab.vue) (Zero Side Effects).

  - Kiểm thử: `npm run build` thành công 100% (6.03s, 0 lỗi); kiểm tra trực quan trên trình duyệt xác nhận các màn hình, modal thêm/sửa, nút ✕ xóa nhanh, phím `Esc` và dữ liệu chuẩn chỉ.



- 2026-10-22: Nâng cấp nút sắp xếp 5 cột ("Mã Đăng Ký", "Phòng", "Tên Đăng Ký", "Ngày Đến", "Ngày Đi") tại bảng Danh Sách Công Việc ([ShiftWorkPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/ShiftWorkPage.vue)):

  - Thiết kế nút sắp xếp trực quan, không viền ngoài (Borderless Sort Icons): Bỏ khung viền hộp ngoài, icon `ArrowUpDown` hai chiều rõ nét (`text-slate-400 group-hover:text-slate-600`); khi active hiển thị mũi tên đơn hướng to rõ (`stroke-[2.8] text-[#006bdb]` màu xanh theme PMS: `↑` khi tăng dần, `↓` khi giảm dần). Thêm `whitespace-nowrap` chống rớt dòng tiêu đề và icon.

  - Triển khai logic sắp xếp 2 chiều thực tế (asc/desc/reset): Sắp xếp mã tự nhiên (`id`), theo số phòng chính và danh sách phòng con (`room`), theo bảng chữ cái tiếng Việt (`bookingName`), theo ngày giờ thực tế (`arrivalDate`, `departureDate`). Áp dụng đồng bộ cho cả 2 tab Phòng đến (Arrivals) và Phòng đi (Departures). Reset khi chuyển tab.

  - Kiểm thử: `npm run build` thành công 100% (0 lỗi); kiểm tra trực quan trên trình duyệt xác nhận các icon hiển thị rõ ràng, sắc nét, không viền ngoài thừa và tương tác chính xác 100%. Bảo toàn 100% logic khác.



- 2026-10-22: Triển khai hoàn tất Dòng 51 Sheet FIX FE cho phân hệ Danh Sách Công Việc (Shift Work) thuộc Sơ Đồ Phòng ([ShiftWorkPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/ShiftWorkPage.vue), [ShiftWorkController.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Controllers/Api/ShiftWorkController.php)):

  - Đưa cột `Phòng` ra ngay sau cột `Mã Đăng Ký` ở cả 2 tab `arrivals` (Phòng đến) và `departures` (Phòng đi) trên giao diện bảng và API xuất Excel.

  - Cụm Đặt cọc & Tổng tiền (Tab Đến) bỏ khung ngoài (`border/bg`), hiển thị chữ tự nhiên, số tiền nổi bật có màu (`text-amber-700` & `text-emerald-700 tabular-nums font-bold`) và đặt ở giữa thanh booking (`mx-auto`).

  - Ghi chú booking ở banner row xuống dòng rõ ràng, hiển thị đầy đủ với `whitespace-pre-wrap break-words text-xs mt-0.5 text-[#000000D9]`.

  - Chuẩn hóa Typography & Màu sắc toàn bộ 6 Tab và Toolbar: Header `<th>` (Roboto 12px, font-semibold text-[#000000D9], text-center align-middle, viền border border-slate-200, Title Case); Cell `<td>` (Roboto 12px, font-normal text-[#000000D9], số tiền tabular-nums); Tab header (các tab chưa chọn), toolbar (các nhãn Ngày, Từ ngày, Đến ngày, Trạng thái, Loại, ô nhập ngày, dropdown select, nút Hôm nay/Ngày mai, tìm kiếm nhanh), chuỗi thông tin đăng ký banner row (`{{ booking.arrivalDate }}~{{ booking.departureDate }} _ Room Night: ...`), cột Yêu cầu ĐB, footer đều đã đồng bộ chuẩn `text-[#000000D9]`; Empty state chuyển sang placeholder chuẩn `text-[#A8B0BF]`; Tab 6 Sinh nhật khách bỏ triệt để `font-mono` ở cột Số giấy tờ.

  - Nút Lưu ghi chú Tab Đăng ký chờ xác nhận (Pending): Đổi màu nút Lưu khi cho phép thao tác sang màu xanh theme PMS (`bg-[#006bdb] hover:bg-[#0056b3] text-white shadow ring-2 ring-blue-300`) với icon đĩa mềm rõ nét, dễ bấm.

  - Nút Xuất Excel chuyển sang class chuẩn `.btn-pms-secondary` kèm icon tải xuống. Xác nhận Double-Click mở Đăng ký ở cả 6 tab mượt mà.

  - Bảo toàn 100% logic nghiệp vụ, các màn hình và phân hệ khác (Zero Side Effects).

  - Kiểm thử: `npm run build` thành công 100% (0 lỗi); `php artisan test --filter=ShiftWork` đạt 3/3 passed (20 assertions).



- 2026-10-22: Chuẩn hóa triệt để Cỡ chữ (>= 12px), Bỏ font-mono và Đồng bộ màu chữ (#000000D9) theo chuẩn FE Design System cho các màn hình/modal từ Dòng 33 đến 50 Sheet FIX FE (`GuestInfoModal.vue`, `GuestDetailModal.vue`, `DeleteServiceModal.vue`, `ExtraBedModal.vue`, `TransferPaymentModal.vue`, `PrepaymentModal.vue`, `PaymentModal.vue`, `CheckoutPage.vue`). Chỉ tinh chỉnh các class CSS hiển thị, bảo toàn 100% logic xử lý, props, emits và không gây tác động ngoài mong muốn (Zero Side Effects). Build frontend đạt 100% (5.46s, 0 lỗi).



- 2026-10-22: Dòng 353 thêm cấu hình runtime `CompanyDefault` theo từng branch. Booking nhanh ở Room Plan và Nhận phòng nhanh/Giao phòng nhanh ở Room Map dùng `companies.id` đang hoạt động từ cấu hình, chặn thao tác khi cấu hình không hợp lệ và bỏ toàn bộ fallback theo `KHÁCH LẺ`, công ty đầu tiên hoặc ID `1`. Không đổi contract `POST /api/bookings`, Tạo đăng ký thường, import legacy, OCC/AV, billing hay thanh toán. Key/value legacy tương ứng `Chưa xác minh`; không suy diễn từ `SP1302.Ma`. Rủi ro còn lại: cần cấu hình CompanyDefault hợp lệ sau khi chạy migration trên từng branch trước khi dùng hai luồng nhanh.



- 2026-10-21: Dòng 269 Tìm kiếm chung giữ đúng module khi mở Đăng ký. Dữ liệu Phòng/Khách có thêm khóa Booking cha; `Thao tác → Đăng Ký` và double-click mã BK mở cùng Booking tại đúng Lễ tân hoặc Đặt phòng. Không đổi schema, import, Room Plan, Checkout hay logic Booking. `GeneralSearchProjectionServiceTest` đạt 2/2; frontend build đạt. Rủi ro còn lại: cần UAT với dữ liệu thực tế ở cả ba tab.



- 2026-10-21: Chuẩn hóa Dòng 50 Sheet FIX FE - Chuyển Cọc / Tách Cọc thuộc phân hệ Thu ngân / Hóa đơn ([CheckoutPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/CheckoutPage.vue), [TransferPaymentModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/TransferPaymentModal.vue), [TransferServiceModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/TransferServiceModal.vue), [SplitDepositModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/SplitDepositModal.vue)):

  - Chuyển Cọc: Bổ sung nhãn `(Khách chính)` màu xanh dương (`text-sky-500`) cạnh tên khách chính trong dropdown "Đến khách" của `TransferPaymentModal` và `TransferServiceModal`. Thêm nút xóa nhanh `(x)` trên ô tìm kiếm khách đích. Bảng hiển thị cọc có `<th>` căn giữa ngang và dọc với đầy đủ viền `border-slate-200`. Loại bỏ nút "Đóng" ở footer modal theo FE Design System, hỗ trợ phím `Esc` và kéo thả an toàn trong màn hình.

  - Tách Cọc: Chuyển nền form sang `bg-[#f8fafc]`. Chuẩn hóa ô "Số tiền" và "Folio" với trường bắt buộc (nền `#FFF8DB`, viền `#F1DD8A`, nhãn `*` đỏ, focus amber-500). Định dạng số tiền có dấu phẩy phân cách hàng nghìn (`200,000`), có nút `(x)` xóa nhanh. Loại trừ Folio nguồn khỏi dropdown chọn Folio đích. Loại bỏ nút "Đóng" ở footer, giữ nút "Tách" `.btn-pms-primary`.

  - Bảo toàn tuyệt đối (Zero Side Effects): Không thay đổi API backend, logic nghiệp vụ khác hoặc các màn hình/phân hệ khác.

  - Kiểm thử: `npm run build` thành công 100% (6.56s, 0 lỗi); `php artisan test --filter=CheckoutBusinessRulesTest` đạt 14/14 tests.



  - Panel 1 (Bảng danh sách đăng ký): Bỏ ép `text-transform: uppercase`, chuyển màu chữ từ `#64748b` sang `#000000D9`, font Roboto 12px, semi-bold (600). Tiêu đề hiển thị chuẩn Title Case: `ĐK / Phòng`, `Tên Khách`, `Tổng DV`, `Đã TT`.

  - Panel 2 (Thông tin đăng ký & Folio): Bỏ ép `text-transform: uppercase`, chuyển màu chữ và icon từ `#64748b` sang `#000000D9`, font Roboto 12px, semi-bold (600). Tiêu đề hiển thị chuẩn Title Case: `Thông Tin Đăng Ký`, `Folio`.

  - Khung Thông Tin Đăng Ký: Loại bỏ thanh cuộn dọc (scrollbar), chuyển sang `flex: 0 0 auto; overflow-hidden` co giãn tự nhiên không bị tràn.

  - Kiểm thử: `npm run build` thành công 100% (7.78s, 0 lỗi); browser subagent chụp ảnh thực tế xác thực màu chữ, font chữ và Title Case đúng 100% theo quy ước.



- 2026-10-21: Hoàn tất tinh chỉnh toàn diện UI/UX và cơ chế kéo thả giới hạn màn hình (Clamped Dragging) cho tất cả form/modal thuộc màn Checkout:

  - Khung thông tin đăng ký ([CheckoutPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/CheckoutPage.vue)): Nâng chiều cao `min-height: 300px; flex: 0 0 300px;`, textarea ghi chú `36px` hiển thị đầy đủ, không bị cụt.

  - Droplist dịch vụ ([AddServiceModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/AddServiceModal.vue)): Cho phép bấm vào ô nhập khi đã chọn dịch vụ để mở bung dropdown danh sách toàn bộ sản phẩm.

  - Dịch vụ buồng phòng ([PostBillHousekeepingTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/housekeeping/components/PostBillHousekeepingTab.vue), [SingleDatePicker.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/components/SingleDatePicker.vue)): Tên outlet giỏ hàng màu đen `#000000D9`, xử lý lệch ngày UTC bằng `parseLocalDateYMD` và set `maxDate` đến `23:59:59` giải quyết lỗi không chọn được ngày 30.

  - Kéo thả giới hạn màn hình (Clamped Dragging): Đưa cơ chế kéo thả với biên an toàn 16px vào 14 modal của Checkout (`AddServiceModal`, `AddHousekeepingServiceModal`, `QuickTransferBillModal`, `PrepaymentModal`, `PaymentModal`, `TransferServiceModal`, `SplitServiceModal`, `CancelServiceModal`, `AdjustRoomRateModal`, `FilterServiceModal`, `TransferPaymentModal`, `SplitDepositModal`, `DeletePaymentModal`, `DebtSettlementModal`), đảm bảo không thể kéo lọt khỏi màn hình.

  - Bảng chuyển dịch vụ ([TransferServiceModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/TransferServiceModal.vue)): Chuẩn hóa font Roboto 12px `#000000D9`, bỏ màu xanh lá ở cột tiền.

  - Modal thanh toán trước ([PrepaymentModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/PrepaymentModal.vue)): Thu nhỏ ô ngày tháng với layout grid 140px/165px.

  - Modal thanh toán ([PaymentModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/PaymentModal.vue)): Thu nhỏ panel trên trái (5 cols), tách rời nút X và icon dropdown arrow không bị đè lên nhau.

  - Viết hoa đầu mỗi chữ (Title Case) và theme color: Đồng bộ toàn bộ 14 tiêu đề modal, popup và bảng chi tiết hóa đơn theo đúng quy chuẩn FE Design System.

  - Kiểm thử: `npm run build` thành công 100% (5.43s, 0 lỗi).



- 2026-10-21: Dòng 443 Kế hoạch phòng chặn kéo phòng sang loại đích đã hết AV khi `AllowOverRoomTypeRoomKind = 0`; khi bằng `1` bắt buộc xác nhận overbooking trước khi lưu. Backend lấy loại phòng từ phòng vật lý đích và tính AV dự kiến sau chuyển; không đổi schema, import, Day Use, OOO/OOS, Do Not Move hoặc luồng phòng cùng loại. `AllowInputOverAVTest` đạt 11/11, frontend build đạt.



- 2026-10-21: Sơ đồ phòng dùng nguyên icon `RoomIcon` chung của Trợ giúp cho Phòng ưu tiên và Phòng không làm phiền trên thẻ phòng; bỏ badge/màu riêng, không đổi trạng thái phòng, API hoặc thao tác.



- 2026-10-21: Hoàn tất rà soát và đồng bộ triệt để Dòng 40 đến Dòng 48 Sheet FIX FE module Thu ngân / Hóa đơn ([CheckoutPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/CheckoutPage.vue) và 8 modal con):

  - Màn hình Hóa đơn ([CheckoutPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/CheckoutPage.vue)): Bỏ class làm trắng chữ `.checkout-selected-row * { color: #fff !important; }`. Dòng được chọn có nền `bg-sky-100` (`#e0f2fe`), viền trái `border-l-4 border-blue-600`, chữ giữ nguyên màu đen `#000000D9`. Dòng hover `hover:bg-slate-100/70` không làm mất active của dòng đang chọn. Hóa đơn đã thanh toán / phòng đã checkout có nền hồng nhạt `#fee2e2` chữ đen `#000000D9`. Sửa lỗi dính chuỗi ngày giờ (`02/09/2026222222` -> `02/09/2026 22:22`). Mở rộng khung thông tin đăng ký và textarea ghi chú để không bị tràn chữ. Dropdown tìm kiếm phân tách rõ ràng master booking và phòng con.

  - Thêm dịch vụ ([AddServiceModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/AddServiceModal.vue)): Viền `border-slate-200`. Ô Đơn giá disable nền xám khi chưa chọn dịch vụ, chuyển nền vàng nhạt `#FFF8DB` viền `#F1DD8A` khi đã chọn dịch vụ. Tab Tiền phòng: Khi bật `Cập nhật tiền phòng` thì nhãn và ô `Tiền phòng tự động` đổi xám (`text-slate-400`, `bg-slate-100`), khi tắt thì về bình thường. Tự động blur sau khi click chọn sản phẩm.

  - Thêm DV Buồng phòng ([AddHousekeepingServiceModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/AddHousekeepingServiceModal.vue) & [PostBillHousekeepingTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/housekeeping/components/PostBillHousekeepingTab.vue)): Bỏ tag tên khách và phòng trên header modal. Khi mở từ modal Hóa đơn (`isModal === true`), khóa ô `Phòng / Khách` (read-only, nền xám `#F8FAFC`, không cho đổi phòng); khi ở tab Buồng phòng (`isModal === false`), vẫn cho đổi phòng bình thường (0% ảnh hưởng Housekeeping).

  - Tách DV ([SplitServiceModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/SplitServiceModal.vue)), Chuyển DV ([TransferServiceModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/TransferServiceModal.vue)), Tập hợp DV ([QuickTransferBillModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/QuickTransferBillModal.vue)), Xóa DV ([CancelServiceModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/CancelServiceModal.vue)): Chuẩn hóa viền modal `border-slate-200`, header đồng bộ theme hệ thống, bảng `<th>` căn giữa ngang dọc có viền đầy đủ `border border-slate-200`, font Roboto 12px `#000000D9`, nút chuẩn `.btn-pms-danger`.

  - Đặt cọc / Thanh toán trước ([PrepaymentModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/PrepaymentModal.vue)): Viền `border-slate-200`, footer chỉ giữ duy nhất nút Lưu `.btn-pms-primary`. Ô Phòng bỏ lựa chọn `Master Header` theo Note 12/10, chỉ hiển thị các phòng thực tế, mặc định phòng đầu tiên. Ô Tài khoản ngân hàng nền trắng `bg-white`.

  - Thanh toán ([PaymentModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/PaymentModal.vue)): Viền `border-slate-200`, footer chỉ có nút Lưu `.btn-pms-primary`. Ô Tài khoản ngân hàng nền trắng. Bảng thanh toán đã thêm: dữ liệu chi tiết font thường `font-normal text-[#000000D9]`. Icon thùng rác đổi sang màu đỏ `text-red-500 hover:text-red-700`.

  - Kiểm thử: `npm run build` thành công 100% trong 4.70s; browser subagent xác thực giao diện hoạt động chính xác.



- 2026-10-21: Dòng 340 Kế hoạch phòng thêm `ShowVirtualRoom` (mặc định `1` để giữ hành vi cũ). Giá trị `0` chỉ ẩn dòng phòng chưa gán số phòng trên lưới; Booking, Waiting List, Room Map, OCC/AV/OOO, API và dữ liệu không đổi. Key legacy tương ứng chưa xác minh, đã ghi database mapping.



- 2026-10-21: Dòng 322 Kế hoạch phòng hiển thị Day Use theo tỷ lệ chính xác 24 giờ trong một ô ở cả `Xem ngày` và `Xem đêm`: `left = arrival_time / 24h`, `width = (departure_time - arrival_time) / 24h`, hỗ trợ `24:00` là mép phải ô. Day Use khác giờ cùng phòng/ngày không bị cảnh báo trùng; chỉ giao giờ thực tế mới chia line/cảnh báo. Không đổi booking qua đêm, API, database, OCC/AV, import hoặc thao tác Room Plan khác.



- 2026-10-21: Khắc phục triệt để lỗi tràn khung cột phải (GIÁ PHÒNG & YÊU CẦU) trong modal Thông Tin Phòng ([BookingDetailModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/components/BookingDetailModal.vue)):

  - Điều chỉnh tỉ lệ `.main-grid`: `200px 1fr 1.3fr` (tăng diện tích cho Cột 3 Giá phòng, cân đối với Cột 2 Lưu trú).

  - Bổ sung `min-width: 0;` cho `.cell-stay`, `.cell-price` và các grid helper (`.g`, `.stay-grid`, `.price-grid-1`, `.price-grid-2`), cho phép các track CSS Grid co giãn linh hoạt mà không bị đẩy tràn ra ngoài.

  - Tối ưu track layout `.stay-grid` (`minmax(105px, 1.2fr) 58px minmax(105px, 1.2fr) 58px 45px; gap: 6px 8px;`), `.price-grid-1` & `.price-grid-2` (`minmax(80px, 1fr) minmax(80px, 1fr) minmax(95px, 1.15fr) auto; gap: 6px 8px;`).

  - Căn phải thẳng hàng 2 nút hành động xanh ("Yêu cầu đặc biệt" và "Chi tiết thêm giường") bằng class `.price-btn-col` (`grid-column: 4; justify-self: end;`) và loại bỏ thẻ `div` rỗng.

  - Mở rộng `max-width` của `.card` lên `min(97vw, 1400px)` và bổ sung media query `@media (max-width: 1120px)`.

  - Kiểm thử: `npm run build` thành công 100% trong 5.12s; browser subagent xác thực 100% controls nằm gọn gàng bên trong khung.



- 2026-10-20: Dòng 322 Kế hoạch phòng đã tách layout Day Use khỏi booking qua đêm. `Xem đêm` hiển thị Day Use ở nửa sau của đúng ô ngày; `Xem ngày` lấy vị trí từ `arrival_time` và độ rộng từ khoảng `arrival_time`–`departure_time`, fallback nửa ô khi giờ thiếu/không hợp lệ. Không đổi API, database, OCC/AV, kiểm tra trùng phòng hoặc thao tác booking. Test Room Plan liên quan đạt 22/22 và frontend production build đạt.



- 2026-10-20: Dòng 346 màn Hóa đơn đã được gia cố cơ chế giữ Booking/phòng/khách khi tải lại trang. Trạng thái `sessionStorage` nay lưu thêm phạm vi `current/old/virtual`, user và chi nhánh; route query vẫn ưu tiên cao nhất, không khôi phục chéo user/chi nhánh, xóa trạng thái nếu Booking không còn truy cập được và fallback về Master nếu phòng cũ không còn trong Booking. Không đổi API, database, Folio, thanh toán hoặc logic Checkout. Test riêng dòng 346 và hồi quy dòng 310 đạt 9/9; frontend production build đạt.



- 2026-10-20: Hoàn tất triệt để các hạng mục Dòng 36 - 39 Sheet FIX FE ([ChildBreakfastModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/ChildBreakfastModal.vue), [ExtraBedModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/ExtraBedModal.vue), [BookingDetailModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/components/BookingDetailModal.vue), [RoomInfoDatePicker.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/RoomInfoDatePicker.vue)):

  - Dòng 36 - Chi tiết ăn sáng ([ChildBreakfastModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/ChildBreakfastModal.vue)): Chuẩn hóa switch FIT/GIT sang toggle switch peer-checked đồng bộ chuẩn [ExtraBedModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/ExtraBedModal.vue); bỏ nút "Quay lại" ở footer, chỉ giữ nút "Lưu" `.btn-pms-primary`.

  - Dòng 37 - Chi tiết thêm giường ([ExtraBedModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/ExtraBedModal.vue)): Đã xác minh 100% đạt chuẩn toàn bộ yêu cầu FE Design System.

  - Dòng 38 & 39 - Thông tin phòng ([BookingDetailModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/components/BookingDetailModal.vue) & [RoomInfoDatePicker.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/RoomInfoDatePicker.vue)):

    + Khắc phục triệt để lỗi "nửa vàng nửa trắng" ở các ô ngày tháng bắt buộc (`RoomInfoDatePicker`): input bên trong được set `background: transparent !important`, `border: none !important`, không còn bị rule cha đè nền xám/trắng lên viền và nền vàng `#FFF8DB` / `#F1DD8A`.

    + Tối ưu hiển thị cho laptop 14 inch zoom 80%: Điều chỉnh modal card `max-height: min(96vh, 880px)` và tinh chỉnh media query `@media (max-height: 860px)` (chiều cao input 28px, avatar 60x60px, padding 6px 10px), đảm bảo toàn bộ modal hiển thị vừa vặn không tràn màn hình.

    + Xác minh CCCD/Số giấy tờ không bắt buộc, ô ngày tháng tuân thủ nhập 8 số `ddmmyyyy` tự động chuyển đổi `dd/mm/yyyy`, thanh tiêu đề đồng bộ màu theme hệ thống, các ô nhập đều có nút xóa nhanh `(x)`.

  - Kiểm thử: `npm run build` thành công 100% (12.10s, 0 lỗi); `php artisan test --filter=Guest` passed 52/52 tests (463 assertions, 0 lỗi).



- 2026-10-19: Đồng bộ switch GIT/FIT chuẩn [ExtraBedModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/ExtraBedModal.vue) và viết hoa chữ đầu các tiêu đề form (Title Case) ([CreateRegistrationPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue) & các Modal liên quan):

  - Switch GIT/FIT:

    + Thay thế badge tĩnh GIT/FIT ở bảng dịch vụ phòng (Mode A & Mode B) trong [CreateRegistrationPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue) thành switch toggle chuẩn `ExtraBedModal` (`w-8 h-4 bg-slate-300 rounded-full peer peer-checked:bg-sky-500 after:... translate-x-4` cùng chữ FIT/GIT).

    + Thêm hàm `handleServiceIsRoomToggle(room, svc, isChecked)`: đồng bộ `is_room` sang `room.services`, `room.dailyExtraBeds`, ăn sáng trẻ em và gọi API `createBookingRoomService` lưu CSDL khi phòng đã tạo.

    + Switch `Tiền phòng gửi Master` trên modal header được chuẩn hóa cùng style switch và hiển thị rõ trạng thái `GIT` / `FIT`.

  - Tiêu đề form & modal: Viết hoa chữ đầu từng từ (Title Case) và loại bỏ class `uppercase` ép in hoa toàn bộ trên [CreateRegistrationPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue) và 12 modal con ([CopyModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/CopyModal.vue), [ChargeNoshowModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/ChargeNoshowModal.vue), [SpecialRequestsModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/SpecialRequestsModal.vue), [RestoreCancelledRoomsModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/RestoreCancelledRoomsModal.vue), [QuickUpdateModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/QuickUpdateModal.vue), [DeleteServiceModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/DeleteServiceModal.vue), [GuestInfoModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/GuestInfoModal.vue), [CancelReasonModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/CancelReasonModal.vue), [UpgradeModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/UpgradeModal.vue), [ExtraBedModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/ExtraBedModal.vue), [DepositModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/DepositModal.vue), [ChildBreakfastModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/ChildBreakfastModal.vue), [BookingNotificationsModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/BookingNotificationsModal.vue), [GuestDetailModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/GuestDetailModal.vue), [ServicesModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/ServicesModal.vue), [PrintServiceSelectModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/PrintServiceSelectModal.vue)).

  - Kiểm thử: `npm run build` thành công 100% trong 4.78s; kiểm thử `extrabed-and-url-sync.test.js` 5/5 passed.



- 2026-10-19: Triển khai hoàn tất Dòng 36, 37, 38, 39 Sheet FIX FE ([ChildBreakfastModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/ChildBreakfastModal.vue), [ExtraBedModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/ExtraBedModal.vue), [BookingDetailModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/components/BookingDetailModal.vue), [RoomInfoDatePicker.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/RoomInfoDatePicker.vue), [GuestController.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Controllers/Api/GuestController.php)):

  - Dòng 36 - Chi tiết ăn sáng trẻ em ([ChildBreakfastModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/ChildBreakfastModal.vue)): Chuẩn hóa Roboto 12px (`text-xs`), headers semi-bold `#000000D9`, ngày định dạng `dd/mm/yyyy`, sửa hoàn thiện switch knob FIT/GIT, bỏ nút Đóng ở footer, thêm listener phím tắt `Escape` (`Esc`).

  - Dòng 37 - Chi tiết thêm giường ([ExtraBedModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/ExtraBedModal.vue)): Chuẩn hóa bảng Roboto 12px, tiêu đề cột có viền đầy đủ `border border-slate-200`, chuyển đổi nhãn switch từ `Phòng/Master` sang `FIT/GIT`, bỏ nút "Quay lại" ở footer (giữ nút Lưu), thêm listener phím `Escape` (`Esc`).

  - Dòng 38 & Dòng 39 - Thông tin phòng ([BookingDetailModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/components/BookingDetailModal.vue), [RoomInfoDatePicker.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/RoomInfoDatePicker.vue), [GuestController.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Controllers/Api/GuestController.php)):

    + Tiêu đề modal chuẩn hóa `THÔNG TIN PHÒNG`, đồng bộ màu nền theo theme hệ thống (`topbarThemeBg`).

    + Thu gọn kích thước card `max-height: min(94vh, 760px)`, `max-width: min(96vw, 1320px)`, tối ưu padding cho laptop 14 inch zoom 80% không bị tràn.

    + Bỏ bắt buộc ô `Số giấy tờ` (`id_number`): bỏ dấu `*` đỏ, thuộc tính `required`, và bỏ kiểm tra bắt buộc khi submit.

    + Khắc phục ô Ngày đến & Ngày đi nửa vàng nửa trắng: thêm prop `required` với style `.room-info-date-picker.is-required` tô vàng toàn diện `#FFF8DB` & border `#F1DD8A`; placeholder `dd/mm/yyyy`.

    + Tên khách hiển thị tự nhiên, chỉ in hoa khi người dùng bấm Caps Lock.

    + Ô ghi chú: xóa chữ gợi ý mặc định, liên kết trực tiếp vào ghi chú cấp phòng (`room.note` / `room_note`) thay vì booking note; backend [GuestController.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Controllers/Api/GuestController.php) lưu trường `room_note` vào `booking_rooms.note`.

    + Droplist gợi ý ("Danh xưng", "Loại giấy tờ", "Thường trú / Tạm trú"...): Placeholder chỉ hiển thị khi ô trống và được ẩn (`disabled hidden`) không cho chọn làm giá trị thực tế.

    + Bổ sung đầy đủ nút xóa nhanh `(x)` trên các trường nhập liệu.

  - Kiểm thử: `npm run build` thành công (0 lỗi, 5.42s); `php artisan test --filter=Guest` 51/51 tests passed; test `test_room_info_update_saves_room_note_without_touching_booking_note` passed.



- 2026-10-19: Triển khai hoàn tất Dòng 33 & 34 Sheet FIX FE - Thông Tin Khách & Dịch Vụ Bổ Sung ([GuestDetailModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/GuestDetailModal.vue), [GuestInfoModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/GuestInfoModal.vue), [ServicesModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/ServicesModal.vue)):

  - Dòng 34 - Dịch Vụ Bổ Sung ([ServicesModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/ServicesModal.vue)):

    + Chuẩn hóa Title Case tiêu đề `Dịch Vụ Bổ Sung - Phòng [Số phòng] ([Loại phòng])`, `text-xs font-semibold text-white tracking-wide`.

    + Đồng bộ màu theme: `:style="{ background: topbarThemeBg || 'var(--pms-custom-theme, #006bdb)', color: 'var(--pms-custom-theme-text, #ffffff)' }"` và class tĩnh `bg-[#006bdb] text-white rounded-t-xl`.

    + Cột Dịch vụ: Danh sách dịch vụ chỉ hiển thị tên dịch vụ `svc.name`, không hiển thị mã và đơn giá; thêm nút xóa nhanh `(x)` trong ô tìm kiếm.

    + Cột Ngày: Bỏ hoàn toàn badge chữ ghi chú "Quá khứ", định dạng ngày chuẩn 2 chữ số ngày/tháng (`01/09`, `02/09`).

    + Bảng chi tiết: Thẻ `<th>` Title Case `Dịch Vụ`, `Số Lượng`, `Đơn Giá (VND)`, `Thành Tiền`, `Phòng / Master`, căn giữa ngang dọc `text-center align-middle`, viền đầy đủ `border border-slate-200`, `font-semibold text-[#000000D9] text-xs bg-slate-50`. Toggle `Phòng` / `Master` sử dụng `font-normal text-slate-500` khi không chọn và `font-semibold text-blue-600` khi chọn.

    + Footer: Lược bỏ nút Đóng ở footer, chỉ giữ nút Lưu chuẩn `.btn-pms-primary`.

    + Phím tắt Esc: Đã bổ sung phím `Escape` đóng modal kèm cleanup trong `onBeforeUnmount`.

  - Dòng 33 - Thông Tin Khách & Thẻ Chi Tiết Khách ([GuestDetailModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/GuestDetailModal.vue), [GuestInfoModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/GuestInfoModal.vue)):

    + Loại giấy tờ: Bỏ lựa chọn `<option value="">Loại giấy tờ</option>`, thay bằng `<option value="" disabled hidden>Chọn loại giấy tờ</option>`, chỉ nạp các loại từ DB/danh mục; bổ sung nút xóa nhanh `(x)` đặt tại `right-6` trước mũi tên select để trả về rỗng.

    + Bổ sung nút xóa nhanh `(x)` cho tất cả trường:

      * Select dropdown (`right-6`): Danh xưng, Loại khách, Quốc tịch, Loại giấy tờ, Cửa khẩu, Mục đích nhập cảnh, Hình thức cư trú, Tỉnh/Thành phố, Quận/Huyện, Phường/Xã. Bấm xóa tỉnh đồng thời reset huyện/xã; bấm xóa huyện đồng thời reset xã.

      * Text input (`right-2`): Họ và tên, Số giấy tờ, Số Visa, Điện thoại, Email, Địa chỉ.

    + Điểm nhấn trường bắt buộc: `Họ và tên`, `Quốc tịch`, `Số giấy tờ` mang nền vàng nhạt `#FFF8DB`, viền `#F1DD8A`, focus `#eab308`.

    + Ngày tháng định dạng 4 chữ số: Bảng chỉnh sửa inline [GuestInfoModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/GuestInfoModal.vue) nâng cấp placeholder từ `dd/mm/yy` sang `dd/mm/yyyy`, `formatDateDisplayYY` chuyển sang hiển thị đầy đủ 4 chữ số năm `dd/mm/yyyy`; `parseDateInputToIso` loại bỏ tự động chuyển đổi khi mới nhập 6 chữ số, bắt buộc đủ 8 chữ số (`ddmmyyyy`) mới tự động chuyển đổi sang ngày hợp lệ.

  - Cam kết 0 ảnh hưởng màn hình khác và 0 ảnh hưởng logic backend/nghiệp vụ. `npm run build` thành công 100% (8.57s, 0 lỗi).



- 2026-10-21: Rà soát & Hoàn thiện triệt để Dòng 39 Sheet FIX FE - Thông Tin Phòng ([BookingDetailModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/components/BookingDetailModal.vue), [RoomInfoDatePicker.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/RoomInfoDatePicker.vue), [room-info-date-utils.js](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/room-info-date-utils.js)):

  - Đồng bộ màu nền vàng nhạt `#FFF8DB` và viền `#F1DD8A` (focus `#eab308`) cho cả 4 trường bắt buộc khi ở chế độ Sửa: `Họ tên`, `Ngày đến`, `Ngày đi`, `Giá phòng`. Khắc phục triệt để lỗi "nửa vàng nửa trắng" ở Ngày đến và Ngày đi (container phủ vàng, input bên trong trong suốt).

  - Tên khách không ép uppercase, gõ tự nhiên theo phím/Caps Lock; ô Ghi chú có `placeholder=""` và lưu vào `room_note` của phòng.

  - Nút xóa nhanh `(x)` hoạt động trên tất cả các trường (text, select dropdown, datepicker) khi ở chế độ Sửa, đưa ô về rỗng và hiển thị placeholder.

  - Các select dropdown có option gợi ý `disabled hidden` và class `.is-empty` đảm bảo màu chữ xám `#A8B0BF` trên mọi trình duyệt khi rỗng.

  - Ngày tháng hiển thị chuẩn `dd/mm/yyyy`; tự động chèn `/` sau 2 số ngày và 2 số tháng, rào tháng tối đa 12, gõ 2-9 tự thành `0X/`. Loại bỏ nhánh 6 chữ số, bắt buộc đủ 8 chữ số (`ddmmyyyy`) mới tự động chuyển đổi sang ngày hợp lệ.

  - Cam kết 0 ảnh hưởng màn hình khác, modal con và logic backend. `npm run build` thành công 100% (4.73s, 0 lỗi).



- 2026-10-21: Rà soát & Hoàn thiện chuẩn Dòng 31 Sheet FIX FE - Nâng Hạng Phòng ([UpgradeModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/UpgradeModal.vue)):

  - Nút Đóng: Đã xóa nút Đóng ở footer, chỉ giữ nút Lưu `.btn-pms-primary`; header có nút `[x]` đóng nhanh (`title="Đóng (Esc)"`); phím tắt `Esc` đóng modal kèm cleanup listener trong `onBeforeUnmount`.

  - Typography & Style: Font Roboto, 12px `text-xs`; tiêu đề `Nâng Hạng Phòng` semi-bold text-xs chữ trắng; header theo theme `topbarThemeBg`; bảng phòng đã chọn có header căn giữa ngang dọc, có đủ 4 viền `border border-slate-200`, ô dữ liệu `<td>` font thường `text-[#000000D9] font-normal` không có viền dọc.

  - Trường bắt buộc: `Loại Phòng` và `Dạng Phòng` có `*` đỏ, nền `#FFF8DB` viền `#F1DD8A` focus `#eab308`.

  - Note ngày 9/10: Gợi ý `<option value="" disabled hidden>Chọn mã giá</option>` xám `#A8B0BF` khi chưa có giá trị, bị ẩn khỏi droplist; danh sách chỉ hiển thị mã giá hoạt động `activeRoomRateCodes` (`!rc.Disable`); nút xóa nhanh `(x)` tại `right-7` trước mũi tên dropdown select; bấm `(x)` đưa ô về rỗng và tự động tính lại giá phòng theo giá chuẩn loại phòng đích.

  - Cam kết 0 ảnh hưởng màn hình khác và 0 ảnh hưởng logic backend/nghiệp vụ. `npm run build` thành công 100% (4.88s, 0 lỗi).



- 2026-10-19: Triển khai hoàn tất Dòng 31 Sheet FIX FE - Nâng Hạng Phòng ([UpgradeModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/UpgradeModal.vue)):

  - Xóa nút Đóng ở footer: Footer chỉ giữ duy nhất nút Lưu `.btn-pms-primary` (icon đĩa mềm chuẩn), modal có nút đóng `x` trên header và hỗ trợ phím tắt `Esc` (`Escape`) đóng nhanh kèm dọn dẹp listener `onBeforeUnmount`.

  - Đồng bộ Typography & Style chuẩn FE Design System: Roboto; tiêu đề `Nâng Hạng Phòng` semi-bold text-xs chữ trắng; header đồng bộ theo theme `topbarThemeBg`; tiêu đề bảng phòng `text-xs font-semibold text-[#000000D9] tracking-wider uppercase`; các ô `<th>` căn giữa `text-center align-middle border border-slate-200 text-[#000000D9] font-semibold text-xs`; các ô `<td>` font thường `text-[#000000D9] font-normal text-xs` (không viền dọc); form labels Title Case `font-semibold text-[#000000D9] text-xs`; ô `Loại Phòng` và `Dạng Phòng` mang điểm nhấn bắt buộc nền `#FFF8DB` viền `#F1DD8A` focus `#eab308`; ô Giá phòng font regular `text-right` có dấu phẩy phân cách hàng nghìn.

  - Note ngày 9/10:

    + Ô Mã giá phòng: Chữ `"Chọn mã giá phòng"` là gợi ý (`<option value="" disabled hidden>`) với màu xám `#A8B0BF`, bị ẩn khỏi droplist để người dùng chỉ chọn mã giá thực tế.

    + Nút xóa nhanh `(x)`: Đặt tại vị trí `right-7` tách biệt khỏi mũi tên dropdown của select, xuất hiện khi có giá trị (`upgradeChangePrice && upgradeTargetRateCode`). Bấm `(x)` đưa ô về rỗng (hiển thị placeholder) và tự động tính lại giá phòng theo giá tiêu chuẩn của hạng phòng đã chọn.

  - Cam kết 0 ảnh hưởng đến các màn hình khác và 0 ảnh hưởng logic backend/nghiệp vụ. `npm run build` thành công 100% (5.24s, 0 lỗi).



- 2026-10-19: Triển khai hoàn tất Dòng 19 đến 23 Sheet FIX FE ([RoomPlanPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomPlanPage.vue), [DepositModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/DepositModal.vue), [RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue), [CheckInPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CheckInPage.vue)):

  - Dòng 19 (Bộ lọc Drawer - [RoomPlanPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomPlanPage.vue)):

    + Chuyển tiêu đề `Công Ty`, `Loại Phòng` sang `font-semibold text-[#000000D9] text-xs` (loại bỏ toàn bộ style `!important` thừa).

    + Chuyển tên loại phòng và tên công ty trong danh sách về `font-normal text-[#000000D9] text-xs`.

    + Tăng padding danh sách công ty lên `py-2 px-2.5` và tăng chiều cao popover lên `max-h-[280px]` để hiển thị trọn vẹn tên công ty mà không bị cấn hay cắt chữ.

    + Header Drawer: Title Case `Bộ Lọc`, `h-[44px]`, bo góc `rounded-xl`.

  - Dòng 20 (Tách phòng - [RoomPlanPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomPlanPage.vue)):

    + Cụm nút bấm hủy/xác nhận tách phòng (`Close` / `Split`) được gán tọa độ động `:style="{ left: `${((splitIndex - bk.startIndex) / bk.span) * 100}%`, transform: 'translateX(-50%)' }"`.

    + Hai phím chức năng luôn bám sát theo vị trí thanh cắt khi kéo đến bất kỳ ngày nào.

  - Dòng 21 (Đặt cọc - [DepositModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/DepositModal.vue)):

    + Khởi tạo `depositForm.amount = ''` khi mở modal tạo mới; nút xóa nhanh `(x)` gán về `''` (trạng thái trống, placeholder xám `#A8B0BF`).

    + Chuyển ô số tiền về `font-normal text-[#000000D9]`, hỗ trợ live cursor và phân cách hàng nghìn bằng dấu phẩy `,`.

    + Đảm bảo 4 trường bắt buộc (Số tiền > 0, Phương thức, Mô tả, Ngày).

    + Modal chuyển cọc: Bỏ dòng hiển thị tên bên nhận cọc bị trùng phía dưới ô tìm kiếm; chuẩn hóa nút sang `.btn-pms-close` và `.btn-pms-primary`.

  - Dòng 22 (Sơ đồ phòng - Gạch chân phòng đến ngày mai - [RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue)):

    + Nét gạch chân chuyển sang `border-b border-[#000000D9] pb-0 leading-[0.8] inline-block -mb-[1px]` trên cả Card View và Table View.

    + Nét gạch mảnh chuẩn 1px trên mọi mức zoom trình duyệt (75%, 80%, 90%, 100%) và nâng bám sát đáy chữ số phòng.

    + Tên loại phòng chuyển từ `text-black` sang `text-[#000000D9] font-normal`.

  - Dòng 23 (Danh sách phòng Đến, Đi, Ở & Tab Công suất - [CheckInPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CheckInPage.vue), [RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue)):

    + [CheckInPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CheckInPage.vue): Bỏ `font-semibold` trên dòng `<tr>` và các ô dữ liệu booking cha (Mã tham chiếu, Tên BK/khách, Công ty, Ngày đến/đi, Phòng, NL/TE/EB, Yêu cầu ĐB, Ghi chú), đưa về `font-normal text-[#000000D9]`, chỉ giữ riêng `Mã DK` là `font-semibold text-[#000000D9]` trên cả 3 tab Đến, Đi, Ở.

    + Tab Công suất ([RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue)): Nổi bật tiêu đề 4 khu vực (`Tổng quan`, `Buồng phòng`, `Trạng thái phòng`, `Dự báo cuối ngày`) với `text-sm font-semibold text-[#000000D9] uppercase tracking-wide`; loại bỏ các class `text-slate-400` làm mờ số liệu, đưa về `font-normal text-[#000000D9]`.

  - Tinh chỉnh bổ sung theo yêu cầu:

    + Ảnh 1: Mở rộng loại phòng trong Drawer ([RoomPlanPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomPlanPage.vue)) từ cố định `max-h-[240px]` sang `flex-1 min-h-[300px] max-h-[520px] overflow-y-auto`, bỏ `truncate` giúp hiển thị đầy đủ tất cả loại phòng mà không bị cắt nửa chừng.

    + Ảnh 2: Mở rộng drawer lên `w-[380px] max-w-[95vw]`, bỏ `truncate` trên tên công ty sang `leading-normal break-words`, căn chỉnh checkbox `mt-0.5 shrink-0`, nâng popover `max-h-[340px]` và selector box `max-w-[280px]`, đảm bảo 100% tên công ty dài hiển thị đầy đủ, không bị dấu `...`.

    + Ảnh 3: Khắc phục số phòng `102`, `103`, `106` bị cắt đáy ([RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue)): Loại bỏ triệt để `leading-[0.8]` và `-mb-[1px]`, chuyển nét gạch chân sang `border-b border-[#000000D9] pb-0 leading-[0.88] inline-block` ở cả Card View và Table View; nét gạch mảnh 1px được nâng lên sát ngay chân số phòng theo đúng yêu cầu, đồng thời giữ trọn vẹn 100% hình dạng số `102`, `103`, `106` sắc nét, không bị cắt.

  - Cam kết 0 ảnh hưởng màn hình khác và 0 ảnh hưởng logic backend/nghiệp vụ. `npm run build` thành công 100% (6.85s, 0 lỗi).



- 2026-10-19: Triển khai hoàn tất Dòng 5 Sheet FIX FE - Thanh menu chính và phụ ([MainLayout.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/layouts/MainLayout.vue), [style.css](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/style.css)):

  - Điều chỉnh chiều cao 2 thanh cho thấp lại phù hợp xem trên laptop 14-inch:

    + Header chính: Chuyển từ `h-11 lg:h-12` (44px - 48px) xuống `h-10 lg:h-10.5` (40px); trên màn hình laptop có chiều cao hạn chế (`max-height: 768px`) hạ xuống `h-9` (36px, `2.25rem`).

    + Sub-navigation bar: Chuyển từ `h-10 xl:h-11` (40px - 44px) xuống `h-8.5 xl:h-9` (34px - 36px); trên laptop màn hình hẹp hạ xuống `h-8` (32px, `2rem`), padding nút pill `px-2.5 py-0.5`.

  - Chuẩn hóa typography font regular (400) & Viết hoa chữ cái đầu mỗi từ (Title Case):

    + Nút menu chính: Bỏ ép hoa cứng `.toUpperCase()`, hiển thị trực tiếp theo từ điển ngôn ngữ `i18n` với chuẩn viết hoa đầu mỗi từ: `Giao Phòng`, `Kiểm Tra Phòng Trống`, `Quản Lý Hóa Đơn`, `Báo Cáo`, `Thông Tin Khách Hàng`, `Sang Ngày`, `Lịch Sử Thao Tác`, `Channel Manager`.

    + Chuyển từ `font-bold` sang `font-normal` (400) thanh thoát chuẩn FE Design System, tab active dùng `font-medium` (500).

    + Sub-navigation & Dropdown: Chuẩn hóa toàn bộ các mục menu con và dropdown viết hoa chữ cái đầu mỗi từ (`Sơ Đồ Phòng`, `Sang Ngày`, `Thêm DV Buồng Phòng`,...), dùng `font-normal` (400), tab active dùng `font-medium` (500).

  - Khắc phục mất thông tin user, ca, ngày hệ thống, đổi ngôn ngữ trên laptop 14-inch (thu phóng 80% hoặc màn hình 1366x768 / 1280px):

    + Tái cấu trúc flexbox header: Menu trung tâm được cấp `flex-1 min-w-0 overflow-x-auto scrollbar-none` để tự co giãn linh hoạt mà không chèn ép các khối khác; neo cố định khối góc phải `shrink-0 flex-none ml-auto` đảm bảo 100% không bao giờ bị đẩy tràn/mất khỏi màn hình.

    + Tối ưu kích thước compact: Thu gọn padding ngang menu (`px-1.5 xl:px-2`), tinh chỉnh hiển thị ca/ngày/giờ gọn gàng kèm vạch phân cách mờ, giới hạn độ rộng tối đa và truncate tên user (`max-w-[70px] xl:max-w-[100px]`) tránh vỡ layout khi tên đăng nhập dài.

  - Module Đăng ký (`/reservation`): Xóa bỏ hoàn toàn mục `Channel Manager` khỏi `menuItems`.

  - Khắc phục lỗi menu dropdown bị chìm/cắt xén: Gỡ bỏ `overflow-hidden` trên `<header>` và `overflow-x-auto` trên `<nav>`, thêm hover bridge (`before:-top-2.5`) và căn `left-0` cho mục đầu tiên, đảm bảo dropdown luôn hiển thị trọn vẹn và chọn mượt mà.

  - Đảm bảo 0 ảnh hưởng đến logic và các màn hình khác; `npm run build` thành công 100% (5.19s, 0 lỗi).



- 2026-10-19: Khắc phục lỗi nhấp nháy/load hình nền cũ trước khi load hình nền mới trên các trang Portal ([usePortalWallpaper.js](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/composables/usePortalWallpaper.js), [HomePage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/HomePage.vue), [PmsPages.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/PmsPages.vue), [FnbPages.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/FnbPages.vue)):

  - Nguyên nhân: Trước đó `wallpaperUrl` được khởi tạo cục bộ bằng `ref(null)` tại từng component, khiến trang khi vừa mount luôn render ảnh nền mặc định (`defaultBg`) rồi mới chờ API `GET /portal-wallpaper` bất đồng bộ trả về kết quả để đổi ảnh, gây hiện tượng chớp/nháy ảnh cũ.

  - Xử lý: Xây dựng composable dùng chung [usePortalWallpaper.js](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/composables/usePortalWallpaper.js) với cơ chế đồng bộ lưu đệm `localStorage` (`pms_portal_wallpaper`). Đọc trực tiếp cấu hình từ cache ngay khi render để hiển thị ngay lập tức hình nền tùy biến ở frame đầu tiên (0ms trễ), API ngầm tiếp tục cập nhật khi có thay đổi.

  - Áp dụng: Đồng bộ trên 3 trang Portal ([HomePage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/HomePage.vue), [PmsPages.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/PmsPages.vue), [FnbPages.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/FnbPages.vue)); 0 ảnh hưởng đến các phân hệ khác; `npm run build` thành công 100% (6.94s, 0 lỗi).



- 2026-10-16: Triển khai hoàn tất Dòng 57 Sheet FIX FE - Chuyển icon DND & Priority lên góc trên bên phải & Tối ưu hiển thị tên khách trên Sơ đồ phòng ([RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue)):

  - Chuyển vị trí & Nổi bật hóa icon DND và Phòng ưu tiên (Priority):

    + Di chuyển 2 icon DND (`dnd`) và Priority (`priority`) từ góc dưới bên phải lên container góc trên bên phải của card phòng (`absolute top-2 right-2 z-10 flex items-center gap-1`).

    + Hiển thị nổi bật dạng badge tròn tương phản cao trên nền trắng (`bg-white shadow-xs`): DND viền đỏ `border-red-200 text-red-600`, Priority viền cam hổ phách `border-amber-300 text-amber-600` với tooltip giải thích rõ ràng.

    + Khắc phục đồng bộ thông số kích thước: Kết nối trực tiếp kích thước icon góc trên phải với cài đặt Nhóm 5 (`settings.iconSizes.group5`) thông qua hàm `getTopRightSpecialIconSize() = Math.max(12, Math.round((settings.iconSizes.group5 ?? 20) * cardScale))`, đảm bảo kích thước co giãn ngay lập tức và mượt mà khi người dùng kéo thanh trượt cài đặt.

    + Đồng bộ cùng hàng cho icon chấm đỏ và chấm xanh: Tách độc lập container chấm đỏ (`hasDepartureToday`) đặt cố định ở `top-2.5` ngang hàng chuẩn xác 100% với chấm xanh (`hasArrivalToday` ở `top-2.5 left-2.5`), căn lùi sang trái `right: (getTopRightSpecialIconSize() + 12) + 'px'` khi có icon DND/Priority, loại bỏ triệt để hiện tượng chấm đỏ bị kéo lệch xuống dưới do flexbox căn giữa với badge lớn.

  - Giải phóng góc dưới bên phải và chống đè tên khách:

    + Loại bỏ hoàn toàn DND và Priority khỏi góc dưới bên phải của card (chỉ giữ lại icon trạng thái vệ sinh phòng), giải phóng không gian cho đáy phòng.

    + Khi thu hẹp chiều cao ô phòng (`settings.roomHeight < 75` hoặc `settings.roomHeight < 90` / `cardScale < 0.85`), nâng trọng tâm khối nội dung phòng (`Room Content`) lên `top-[33%]` - `top-[36%]` tạo khoảng đệm an toàn từ 8px - 12px phía trên các icon đáy.

    + Tên khách được giới hạn `max-w-[calc(100%-20px)] mx-auto px-2` với `truncate` ở giữa, loại bỏ hoàn toàn nguy cơ đè/chạm vào các icon ở hai góc đáy.

    + Duy trì kích thước icon đáy tối thiểu `Math.max(10, ...)` chống teo nhỏ mất nét khi zoom bao quát.

  - Bảo toàn logic khác và màn hình khác:

    + Cập nhật logic lọc (`filters.roomStatus`) và bảng danh sách phòng (`Table View` cột TT Phòng) để tiếp tục nhận diện chính xác và đầy đủ các trạng thái DND và Priority.

    + 0 ảnh hưởng đến bất kỳ màn hình hoặc logic nào khác; `npm run build` thành công 100% (6.18s, 0 lỗi).



- 2026-10-16: Sửa lỗi icon tình trạng phòng bị lệch ra ngoài khối ô sơ đồ phòng ([RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue)):

  - Sửa vị trí icon góc phải dưới: Khắc phục công thức trừ kích thước cũ làm icon bị đẩy sát biên và có tọa độ âm; thay bằng tọa độ chuẩn an toàn `right: Math.max(7, Math.round(9 * cardScale)) + 'px'`, `bottom: Math.max(5, Math.round(7 * cardScale)) + 'px'`.

  - Icon (sạch/sparkles, bẩn/dirty, checkout, OOO, OOS,...) luôn nằm trọn vẹn 100% bên trong đường bo góc tròn của card phòng ở mọi độ phân giải và mức scale; `npm run build` thành công 100%.



- 2026-10-16: Tối ưu khoảng cách nhãn loại phòng trên ô Sơ đồ phòng ([RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue)):

  - Tách khoảng cách: Nâng margin-top của nhãn Loại phòng (`DLXD`,...) từ `mt-0.5` (2px) lên `mt-1.5` (6px) đối với card thường và từ `mt-0` lên `mt-1` đối với card thu nhỏ (`settings.roomHeight < 80`).

  - Chống dính gạch chân: Xử lý triệt để tình trạng nhãn loại phòng dính sát/chạm viền gạch chân số phòng khi có khách dự kiến đến ngày mai (`isArrivingTomorrow`), tạo khoảng cách đều đặn và thoáng mắt; `npm run build` thành công 100%.



- 2026-10-16: Chuẩn hóa font, style, kích thước 12px và màu chữ đen thanh Sub-Navigation tất cả phân hệ ([MainLayout.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/layouts/MainLayout.vue)):

  - Font & Cỡ chữ: Nâng cỡ chữ từ `text-[11px] xl:text-[12px]` lên cố định `text-xs` (12px), áp dụng font Roboto (`font-sans`), định dạng `font-semibold` đồng nhất FE Design System.

  - Màu chữ: Tab inactive chuyển từ `text-gray-900/70` mờ sang `text-black` rõ nét trên nền trắng (`hover:bg-slate-100 hover:text-black`), loại bỏ viền mờ `border-transparent`. Tab active giữ phong cách pill màu theme hệ thống `headerBgColor`, chữ trắng tương phản (`text-white`) kèm hiệu ứng đổ bóng nhẹ `shadow-xs`.

  - Phạm vi áp dụng: Đồng bộ trên toàn bộ các phân hệ có thanh sub-navigation (Đặt phòng `/reservation`, Lễ tân `/frontdesk`, Buồng phòng `/housekeeping`, Báo cáo `/reports`); `npm run build` thành công 100%.



- 2026-10-16: Nâng cấp giao diện trang Đăng nhập ([LoginPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/LoginPage.vue)):

  - Màu nền & Card: Thay đổi nền tối đen sang nền sáng thanh lịch `bg-gradient-to-br from-slate-100 via-sky-50/70 to-blue-100/60`, khung đăng nhập bằng thẻ trắng nổi khối `bg-white/95 backdrop-blur-xl border-slate-200/80 shadow-2xl`.

  - Logo & Typography: Logo chính thức [HKT_LOGO.png](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/public/HKT_LOGO.png) (`w-16 h-16`), font Roboto chuẩn `text-xs font-semibold text-slate-700` (Title Case: Tên Đăng Nhập, Mật Khẩu), nút bấm chuẩn theme `#006bdb`.

  - Loại bỏ phần ghi chú tài khoản dùng thử ở chân form; `npm run build` thành công 100%.



- 2026-10-16: Đồng bộ thiết kế Trang chủ F&B giống hoàn toàn Trang chủ PMS ([FnbPages.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/FnbPages.vue)):

  - Nền & Thẻ: Áp dụng lớp phủ tối `bg-gradient-to-b from-slate-950/75 via-slate-900/60 to-slate-950/80` kèm `backdrop-blur-[2px]`, card kính `w-36 sm:w-38 h-32 sm:h-34 bg-white/15 backdrop-blur-xl border-white/30 rounded-2xl shadow-xl`.

  - Icon & Chữ: Icon container `w-12 h-12 rounded-xl bg-white/20`, SVG icon `w-6 h-6 text-white drop-shadow-sm`, chữ Title Case không in đậm `text-xs sm:text-[13px]`, hover phản hồi tức thì `duration-200 ease-out` có tooltip mô tả; `npm run build` thành công 100%.



- 2026-10-16: Đồng bộ màu hệ thống và thay logo thanh Topbar ([MainLayout.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/layouts/MainLayout.vue)):

  - Topbar Theme: Bỏ hardcode nền trắng trên `/pms`, áp dụng `headerBgColor` trực tiếp theo cấu hình hệ thống (`topbar_color`), tự động chuyển chữ và icon (tìm kiếm, bảng màu, chi nhánh, thông tin ca) sang màu trắng tương phản khi nền tối.

  - Logo Topbar: Thay thế khối CSS kim cương xoay góc trái bằng ảnh logo chính thức [HKT_LOGO.png](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/public/HKT_LOGO.png) (`/HKT_LOGO.png`, `w-7 h-7`); `npm run build` thành công 100%.



- 2026-10-16: Bổ sung Background sóng chấm, Hotline & Chuẩn hóa Icon Mắt theo HKT PMS gốc ([LoginPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/LoginPage.vue)):

  - Icon mắt mật khẩu: Chuẩn hóa bằng bộ icon `Eye` và `EyeOff` từ `@lucide/vue`, khắc phục triệt để lỗi hiển thị icon mắt gạch chéo thủ công không đúng chuẩn; hỗ trợ mượt mà các sự kiện ấn giữ (`mousedown`/`mouseup`, `touchstart`/`touchend`, `mouseleave`, `touchcancel`).

  - Background sóng chấm: Tích hợp hình nền vector sóng chấm chính thức (`/login-bg-map.svg` từ `https://hotel.hktsolution.vn/pms/login`) phủ toàn màn hình trên tone màu `#f0f4f9` với dải sóng xanh bên trái và vàng kim bên phải.

  - Hotline & Số điện thoại: Bổ sung cụm hotline góc trái dưới gồm icon điện thoại cyan (`/phone-icon.svg`) và số hotline `02 586 566 966` đậm nét chuẩn xác.

  - Thông tin phiên bản: Bổ sung `Version 6.0.8` ở góc phải dưới; giữ card form đăng nhập thu gọn `max-w-[360px]` bo góc `rounded-2xl` nổi bật; `npm run build` thành công 100%.



- 2026-10-16: Tối ưu độ tương phản, kiểu chữ và kích thước các thẻ phân hệ PMS ([PmsPages.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/PmsPages.vue)):

  - Nền: Bổ sung lớp phủ tối trầm `bg-gradient-to-b from-slate-950/75 via-slate-900/60 to-slate-950/80` kèm hiệu ứng mờ nhẹ `backdrop-blur-[2px]`, xử lý dứt điểm tình trạng bị lóa từ cửa sổ và tòa nhà trắng của ảnh nền.

  - Thẻ & Chữ: Mở rộng kích thước thẻ `w-40 sm:w-44 h-36 sm:h-38`, tăng size chữ lên `text-sm sm:text-[15px] font-bold` có bóng đổ chữ `drop-shadow-[0_1px_3px_rgba(0,0,0,0.8)]` cực kỳ sắc nét; `npm run build` thành công 100%.



- 2026-10-16: Cập nhật logo nhận diện thương hiệu cho 2 khối đầu Portal Trang chủ ([HomePage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/HomePage.vue)):

  - Thay thế khối hình học xoay 45 độ bằng logo chính thức [HKT_LOGO.png](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/public/HKT_LOGO.png) (`/HKT_LOGO.png`) cho Khối 1 (PROVISTA PMS) và Khối 2 (PROVISTA F&B).

  - Tối ưu kích thước `w-14 h-14 sm:w-16 sm:h-16`, hiệu ứng hover phóng nhẹ mượt mà (`group-hover:scale-110`), đồng bộ trực quan với khối 3 (PROVISTA SYSTEM); `npm run build` thành công 100%.



- 2026-10-16: Chuẩn hóa FE Design System & Hoàn thành Dòng 91 Sheet FIX FE ([GeneralSearchPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/GeneralSearchPage.vue), [GeneralSearchProjectionService.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/GeneralSearchProjectionService.php), [GeneralSearchController.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Controllers/Api/GeneralSearchController.php)):

  - Dòng 91 (Tìm kiếm chung):

    + Đồng bộ font Roboto, cỡ chữ nội dung dữ liệu 12px (`text-xs`), màu `#000000D9`, `font-normal` (400); tiêu đề cột `<th>` Title Case căn giữa có viền đầy đủ `border border-slate-200`; nút và toolbar chuẩn 32px (`h-8`).

    + Tình trạng đăng ký (Khởi tạo): Backend trả về `registration_status_color`, Frontend hiển thị màu badge động theo định nghĩa DB cấu hình (`Guaranteed`, `None Guaranteed`, `Allotment`, `Waiting`, `Cancelled`,...), tự động tính toán màu chữ tương phản, bỏ hoàn toàn hardcode xanh lá.

    + Trạng thái đăng ký thực tế: Đặt phòng đổi sang Xanh lá (`#16a34a`), Đang ở đổi sang Xanh dương (`#0284c7`), áp dụng đồng bộ cho cột Thực Tế (Tab Đăng Ký) và Tình Trạng Phòng (Tab Phòng).

    + Tách biệt màu Đã Hủy (`#dc2626` - đỏ) và No Show (`#d97706` - cam/hổ phách).

    + Ghi chú: Thêm `whitespace-pre-line`, bảo toàn các dòng ngắt/xuống hàng như trong phiếu đăng ký.

    + Ngày tháng: Chuẩn hóa 100% cột ngày theo định dạng `dd/mm/yyyy`.

  - 0 ảnh hưởng đến các màn hình khác hay luồng nghiệp vụ khác; `npm run build` thành công 100% (4.63s, 0 lỗi).



- 2026-10-16: Hoàn thành & chuẩn hóa FE Design System theo Sheet FIX FE Dòng 93, 94, 95 ([RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue), [CreateRegistrationPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue), [DateRangePicker.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/components/DateRangePicker.vue), [ReportDateRangePicker.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/components/ReportDateRangePicker.vue), [GeneralSearchPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/GeneralSearchPage.vue), [SystemSearchModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/SystemSearchModal.vue), [BreakfastPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/BreakfastPage.vue), [BreakfastPrintModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/BreakfastPrintModal.vue), [SearchInvoiceTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/housekeeping/components/SearchInvoiceTab.vue), [OperationHistoryTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/housekeeping/components/OperationHistoryTab.vue), [ActivityLogTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/system/components/ActivityLogTab.vue)):

  - Dòng 93 (Đồng bộ ngày tìm kiếm trên toàn hệ thống): Khi người dùng chọn/nhập `from > to`, hệ thống tự động gán `to = from` trên tất cả 100% màn hình, popup và tab tìm kiếm/báo cáo; loại bỏ hoàn toàn lỗi khoảng ngày ngược.

  - Dòng 94 (Tab Lấy phòng - Modal Đăng ký): Modal mở rộng tự động trên màn hình lớn (`w-[99vw] max-w-[1900px]`), cột `Loại/Dạng` ghim sát mép trái (`sticky left-0`) chống che khuất; menu ba gạch hỗ trợ sắp xếp thứ tự các cột (nút mũi tên lên/xuống) và khôi phục mặc định, lưu đồng bộ theo `user_id`; toàn bộ dòng tự đổi màu nền nhạt `bg-sky-50/80` khi nhập số lượng phòng > 0.

  - Dòng 95 (Sơ đồ phòng): Dấu gạch chân nâng sát cạnh dưới số phòng; hạ trọng tâm cụm icon xuống sát đáy (`bottom: 1.5px`), co giãn linh hoạt và nâng nhẹ khối giữa khi ô nhỏ, chống đè lên tên khách khi xem bao quát; bảo toàn cấu hình kích thước và mức zoom của user sau khi sang ngày thành công.

  - 0 ảnh hưởng đến các màn hình khác hay luồng nghiệp vụ khác; `npm run build` thành công 100% (4.69s, 0 lỗi); test backend `NightAuditTest` passed 100%.



- 2026-10-16: Cấu hình hệ thống: Tối ưu chiều cao 2 modal Định nghĩa phòng tránh scrollbar trên màn hình laptop ([RoomClassTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/room/RoomClassTab.vue), [RoomTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/room/RoomTab.vue)):

  - Modal "Thêm/Sửa Loại Phòng": Tăng chiều cao tối đa lên `max-h-[calc(100vh-1rem)] sm:max-h-[calc(100vh-2rem)]`, body form lên `max-h-[88vh]`, tinh chỉnh padding `p-4 sm:p-4.5`, khoảng cách các trường `gap-2.5`, padding ô nhập liệu `px-2.5 py-1.5`, thu gọn khung upload ảnh đại diện `min-h-[64px]`.

  - Modal "Thêm/Sửa Phòng": Thêm `max-h-[calc(100vh-1rem)] sm:max-h-[calc(100vh-2rem)] flex flex-col` vào container modal, tăng `max-h-[75vh]` lên `max-h-[88vh]`, thêm padding bao quanh overlay `p-2 sm:p-4`, tinh chỉnh khoảng cách nhóm `gap-2.5`, trường trong nhóm `gap-2`, padding ô nhập liệu `px-2.5 py-1.5`.

  - Triệt tiêu 100% thanh cuộn dọc (scrollbar) trên màn hình laptop (1366x768 / 1080p scale 125%), toàn bộ nội dung hiển thị vừa khít trong khung nhìn; `npm run build` thành công 100% (7.61s, 0 lỗi).



- 2026-10-15: Hoàn thiện & Chuẩn hóa FE Design System theo Sheet FIX FE Dòng 86 - 90 ([ResidenceDeclarationPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/ResidenceDeclarationPage.vue), [BreakfastPrintModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/BreakfastPrintModal.vue), [BreakfastPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/BreakfastPage.vue), [MainLayout.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/layouts/MainLayout.vue), [ui-store.js](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/stores/ui-store.js), [ActivityLogResource.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Resources/ActivityLogResource.php), [ActivityLogTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/system/components/ActivityLogTab.vue)):

  - Dòng 86 (Khai báo lưu trú): Khôi phục đường kẻ viền dưới cột Người lớn; đổi nền ô nhập ngày và ô tìm kiếm sang `#ffffff`; gõ tay ngày `dd/mm/yyyy` tự chèn `/`, kiểm soát tháng 01-12, gõ đủ 8 số mới load dữ liệu; nút xóa nhanh `x` nền trong suốt bỏ viền xám/vòng tròn xám đồng bộ hệ thống; nút Xuất ra file khi disable nền xám `#cbd5e1` chữ rõ nét; toàn bộ `<th>` Title Case căn giữa có viền đầy đủ.

  - Dòng 87 (In phiếu ăn sáng): Xóa bỏ cột thừa `Q`; bổ sung icon kính lúp nhỏ kèm popover tìm kiếm nhanh tại từng tiêu đề cột; modal in loại bỏ ghi chú thừa, nhãn `Từ ngày:`, `Đến ngày:`, hỗ trợ gõ tay `dd/mm/yyyy`, nút `In` `.btn-pms-primary`, hỗ trợ phím `Esc`; in ngầm qua iframe và `window.print()` trực tiếp không qua modal template.

  - Dòng 88 (Chức năng hệ thống): Loại bỏ nút chuyển Dark Mode trên Topbar; phân quyền bảng màu đổi nền Topbar cho Admin (`v-if="authStore.isAdmin"`); bổ sung "Đổi mật khẩu" vào profile dropdown menu; tích hợp modal Đổi Mật Khẩu chuẩn FE Design System (header theme, 3 ô bắt buộc nền vàng `#FFF8DB` viền `#F1DD8A` có `*` đỏ, nút Lưu `.btn-pms-primary`, hỗ trợ phím `Esc`).

  - Dòng 89 (Thông báo hệ thống): Nâng `duration` mặc định của Toast Notification từ 3000ms lên 4500ms.

  - Dòng 90 (Lịch sử thao tác): Backend `ActivityLogResource.php` ưu tiên giữ nguyên mã phòng thuê dạng `G...` cho `BookingRoom`, không ghi đè số phòng vật lý; Frontend `ActivityLogTab.vue` chuẩn hóa `<th>` Title Case căn giữa có viền đầy đủ và bổ sung popover tìm kiếm nhanh tại 3 cột `Mã Đăng Ký`, `Mã Phòng`, `Mô Tả`.

  - 0 ảnh hưởng đến các màn hình khác hay luồng nghiệp vụ khác; `npm run build` thành công (5.15s, 0 lỗi); test backend `ActivityLogTest` passed 100%.



- 2026-10-15: Cấu hình hệ thống: Điều chỉnh tiêu đề tab & Loại bỏ Scrollbar theo Dòng 78 FIX FE ([ConfigPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/ConfigPage.vue), [HotelDefinition.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/HotelDefinition.vue), [HotelInfoTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/hotel/HotelInfoTab.vue), [RoomDefinition.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/RoomDefinition.vue), [RoomClassTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/room/RoomClassTab.vue), [SystemDefinition.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/SystemDefinition.vue), [RateSetup.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/RateSetup.vue), [HousekeepingMenuDefinition.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/HousekeepingMenuDefinition.vue)):

  - Thu gọn kích thước thanh tab bar ở tất cả các phân hệ: Padding chuẩn `px-3 py-1.5 pb-2 text-xs font-semibold`, vạch theme `#006bdb`.

  - Khung bao ngoài [ConfigPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/ConfigPage.vue): Giảm outer padding `p-3 sm:p-4`, header back button gap `gap-2`, đổi outer container sang `overflow-hidden` và `flex-1 min-h-0`. Loại bỏ hoàn toàn các lớp card trắng lồng bên trong (`nested card p-6/p-5`).

  - Khắc phục dứt điểm thanh cuộn dọc (Scrollbar) trên màn hình Laptop 14-inch (1350x673 / 1366x768):

    - [RateSetup.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/RateSetup.vue): Thay fixed height `h-[520px] shrink-0` bằng `flex-1 min-h-[160px] overflow-hidden` với bảng cuộn nội bộ; nửa trên form `min-h-[190px] max-h-[250px]`.

    - [HotelInfoTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/hotel/HotelInfoTab.vue): Compact padding ô nhập `px-2.5 py-1.5`, `gap-1.5`, logo 64px, mã QR 112px; toàn bộ 18 trường vừa khít trong màn hình không cần scroll.

    - [SystemDefinition.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/SystemDefinition.vue) & [RoomClassTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/room/RoomClassTab.vue): Padding ô bảng `px-2.5 py-1.5`, header sticky, phân trang ghim cố định ở đáy không che khuất hay sinh scrollbar ngoài card.

  - 0 ảnh hưởng đến backend hay các phân hệ khác; `npm run build` thành công 100% (5.17s, 0 lỗi).



- 2026-10-15: Cấu hình hệ thống: Chuẩn hóa FE Design System & Hoàn thiện FIX FE Dòng 79 - 84 ([RoomDefinition.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/RoomDefinition.vue), [RoomClassTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/room/RoomClassTab.vue), [RoomFormTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/room/RoomFormTab.vue), [StandardRateTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/room/StandardRateTab.vue), [RoomTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/room/RoomTab.vue), [SystemDefinition.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/SystemDefinition.vue), [RateSetup.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/RateSetup.vue), [HousekeepingMenuDefinition.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/HousekeepingMenuDefinition.vue), [DesignTemplateTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/DesignTemplateTab.vue), [DatabaseBackupTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/DatabaseBackupTab.vue)):

  - Sửa dứt điểm lỗi kéo thả modal (Draggable) & Uncaught ReferenceError `stopDragModal is not defined` trong `beforeUnmount` hook: Định nghĩa `dragModal` và `stopDragModal` ở component scope trên toàn bộ 14 component con cấu hình, loại bỏ animation class gây khóa transform, đảm bảo dọn dẹp an toàn khi component unmount mà không phát sinh lỗi component update pipeline của Vue.

  - Dòng 79 (Định nghĩa phòng): Đồng bộ tab bar vạch theme, bảng tiêu đề căn giữa Title Case, 4 tab dùng icon thùng rác SVG chuẩn, modal draggable + header theme + phím `Esc` + trường bắt buộc nền vàng viền vàng + nút xóa nhanh `(x)`, footer lược bỏ nút Đóng chỉ giữ nút Lưu `.btn-pms-primary`.

  - Dòng 80 (Định nghĩa hệ thống): Lược bỏ tab `Mẫu` trùng lặp, chuẩn hóa 4 tab còn lại và Cấu hình Housekeeping, modal header theme, draggable, phím `Esc`, trường bắt buộc nền vàng, nút xóa nhanh `(x)`.

  - Dòng 81 (Thiết lập giá): Khóa trường `Mã` khi xem/sửa mã có sẵn (disabled nền xám), cho nhập khi tạo mới với nền vàng bắt buộc; SingleDatePicker `dd/mm/yyyy`, nút xóa nhanh `(x)`, nút Thêm `.btn-pms-primary`; modal Quản lý Loại Giá hỗ trợ xem/xóa/lưu với ràng buộc không cho xóa loại giá đã được gán vào `daily_mappings`.

  - Dòng 82 (Định nghĩa buồng phòng): Nút `+ Thêm Outlet` đổi sang `.btn-pms-primary`; bổ sung `<label>` cho từng trường; các trường bắt buộc nền vàng viền vàng; khóa `Mã Outlet` khi sửa outlet có sẵn; `Mã Dịch Vụ` dùng `<select>` lấy từ API `/hotel-services`; sắp xếp thứ tự thuế phí (Phí phục vụ 5% $\rightarrow$ Thuế ĐB 0% $\rightarrow$ Thuế 8%).

  - Dòng 83 (Mẫu & Báo cáo): Bảng tiêu đề căn giữa Title Case; form tạo mẫu nền vàng viền vàng, nút xóa nhanh `(x)`, nút Tạo Mẫu `.btn-pms-primary`; modal xác nhận dùng `uiStore.confirm`.

  - Dòng 84 (Sao lưu & Khôi phục DB): Thay card tối sang `bg-white` tương phản cao, triệt tiêu lỗi trùng màu nền không thấy chữ ở chọn phạm vi; nút Export `.btn-pms-primary`, Import `.btn-pms-danger`; modal xác nhận khôi phục bo góc `rounded-xl`, draggable, phím `Esc`.

  - 0 ảnh hưởng đến các màn hình hay backend logic khác; `npm run build` thành công 100% (5.09s, 0 lỗi).





- 2026-10-14: Khắc phục lỗi đồng bộ màu Header các Form/Modal theo Theme hệ thống ([HotelServiceTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/hotel/HotelServiceTab.vue), [WorkShiftTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/hotel/WorkShiftTab.vue), [HotelConfigTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/hotel/HotelConfigTab.vue), [BranchTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/hotel/BranchTab.vue), [ServiceDepartmentTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/hotel/ServiceDepartmentTab.vue), [TemplateTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/hotel/TemplateTab.vue), [SynthesisReportTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/hotel/SynthesisReportTab.vue)):

  - Sửa lỗi header modal bị trong suốt/trắng xóa do thuộc tính `backgroundColor` không chấp nhận CSS gradient: Chuyển sang cú pháp `background: topbarThemeBg || 'var(--pms-custom-theme, #006bdb)'` kèm class tĩnh dự phòng `bg-[#006bdb] text-white rounded-t-xl` và `@mousedown.stop` trên nút [✕].

  - 0 ảnh hưởng đến các màn hình khác; `npm run build` thành công 100%, 0 lỗi.



- 2026-10-14: Hoàn thiện Tab Thông tin khách sạn & Kéo thả di chuyển form / Đồng bộ Theme / Title Case toàn bộ Modal (HotelInfoTab.vue, HotelServiceTab.vue, WorkShiftTab.vue, HotelConfigTab.vue, BranchTab.vue, ServiceDepartmentTab.vue, TemplateTab.vue, SynthesisReportTab.vue, CreateMenuTab.vue):

  - Thông tin khách sạn ([HotelInfoTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/hotel/HotelInfoTab.vue)): Bổ sung nút xóa nhanh `(x)` để clear dữ liệu cho TẤT CẢ các ô nhập khi đã có dữ liệu; chuẩn hóa toàn bộ nhãn và tiêu đề sang Title Case (`Mã Khách Sạn *`, `Tên Khách Sạn / KNM *`, `Địa Chỉ *`, `Mã Số Thuế`, `Số Điện Thoại *`, `Số Fax`, `Email`, `Facebook`, `Kênh Quản Lý`, `Tiền Tệ`, `Tên Ngân Hàng`, `Tên Tài Khoản`, `Số Tài Khoản`, `Giá Ăn Sáng Người Lớn`, `Giá Ăn Sáng Trẻ Em`, `Giá Thêm Giường`, `Số Phòng *`, `Web Khách Sạn`, `Tiền Tố Mã Đăng Ký`, `Hình Ảnh & Logo`, `Tải Ảnh`, `Mã QR Cấu Hình`).

  - Toàn bộ Form / Modal phân hệ (HotelServiceTab, WorkShiftTab, HotelConfigTab, BranchTab, ServiceDepartmentTab, TemplateTab, SynthesisReportTab): Đồng bộ màu header với màu theme hệ thống `topbarThemeBg`, tích hợp kéo thả di chuyển form (Draggable modal) mượt mà khi nắm chuột vào header, chuẩn hóa tiêu đề trên header sang Title Case (loại bỏ hoàn toàn class `uppercase`).

  - Form Thêm sản phẩm ở Tạo Menu ([CreateMenuTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/housekeeping/components/CreateMenuTab.vue)): Chuyển đổi toàn bộ nút stepper thuế phí (% Phí phục vụ, % Thuế đặc biệt, % VAT) sang bộ nút Lên/Xuống (`ChevronUp`, `ChevronDown`) xếp dọc bên phải ô nhập; chuẩn hóa 100% nhãn sang Title Case.

  - 0 ảnh hưởng đến các màn hình hay luồng nghiệp vụ khác. `npm run build` thành công 100%, 0 lỗi.



- 2026-10-14: Cấu hình hệ thống: Chuẩn hóa FE Design System & Hoàn thiện FIX FE Dòng 78 (HotelDefinition.vue, HotelInfoTab.vue, HotelServiceTab.vue, WorkShiftTab.vue, HotelConfigTab.vue, BranchTab.vue, TemplateTab.vue, ServiceDepartmentTab.vue, HotelSettingController.php):

  - Tab bar phân hệ ([HotelDefinition.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/HotelDefinition.vue)): Tinh chỉnh khoảng đệm và cỡ tab `px-3 py-1.5 text-xs font-semibold`, vạch theme `#006bdb`, tối ưu không gian màn hình laptop 14 inch.

  - Thông tin khách sạn ([HotelInfoTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/hotel/HotelInfoTab.vue)): Font Roboto 12px, các trường bắt buộc nền vàng `#FFF8DB` viền `#F1DD8A` có `*` đỏ, nút Lưu chuẩn `.btn-pms-primary`. Tăng kích thước mã QR lên 140px trong khung `w-40 h-40`. Fix lỗi upload logo tại `HotelSettingController.php` bằng cách tự tạo thư mục `public/uploads/hotel`.

  - Dịch vụ khách sạn ([HotelServiceTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/hotel/HotelServiceTab.vue)): Bảng căn giữa ngang/dọc, Title Case, viền `border border-slate-200`. Nút xóa nhanh `(x)` trên ô tìm kiếm. Modal: Header theme, trường bắt buộc nền vàng, nút `(x)` trên input; sắp xếp thuế phí: Phí phục vụ (mặc định 5) $\rightarrow$ Thuế đặc biệt $\rightarrow$ Thuế (cả 3 switch mặc định bật); Folio chỉ còn 1 đến 3 (xóa 4, 5); bỏ nút Đóng footer, hỗ trợ phím `Esc`.

  - Ca làm việc ([WorkShiftTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/hotel/WorkShiftTab.vue)): Bảng căn giữa Title Case; nút Thêm `.btn-pms-primary`; modal header theme, nền vàng cho 3 ô nhập (Tên ca, Giờ bắt đầu, Giờ kết thúc) có `*` đỏ, nút `(x)`, bỏ nút Đóng, hỗ trợ phím `Esc`.

  - Cấu hình ([HotelConfigTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/hotel/HotelConfigTab.vue)): Bảng căn giữa Title Case; nút `(x)` tìm kiếm; modal header theme, Tên cấu hình nền vàng viền vàng có `*` đỏ, nút `(x)` cho tất cả ô nhập, bỏ nút Đóng, hỗ trợ phím `Esc`.

  - Chi nhánh ([BranchTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/hotel/BranchTab.vue)): Bảng căn giữa Title Case; nút `(x)` tìm kiếm; modal header theme, nhãn Title Case, nền vàng cho Mã CN và Tên CN có `*` đỏ, nút `(x)`, bỏ nút Đóng, hỗ trợ phím `Esc`.

  - Mẫu in ([TemplateTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/hotel/TemplateTab.vue)): Bảng căn giữa Title Case; bỏ dòng ghi chú dài, đổi màu tiêu đề sang `#000000D9`. Ô "Thiết kế đang sử dụng": bỏ option chọn "chưa chọn thiết kế", dùng placeholder mờ khi chưa chọn, thêm nút `(x)` để xóa lựa chọn về trống. Preview hỗ trợ phím `Esc`.

  - Bộ phận dịch vụ ([ServiceDepartmentTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/components/hotel/ServiceDepartmentTab.vue)): Bảng căn giữa Title Case; nút `(x)` tìm kiếm; modal header theme, Dịch vụ nền vàng có `*` đỏ, nút `(x)` mô tả, bỏ nút Đóng, hỗ trợ phím `Esc`.

  - 0 ảnh hưởng đến các màn hình khác; `npm run build` thành công 100%, 0 lỗi.



- 2026-10-14: Phân hệ Buồng phòng: Chuẩn hóa FE Design System & Xử lý FIX FE Dòng 74 (CreateMenuTab.vue, SearchableSelect.vue, HousekeepingMenuDefinition.vue, ProductController.php, HousekeepingOutletController.php):

  - Màn hình chung (CreateMenuTab.vue):

    - Đồng bộ font Roboto, kích thước 12px (`text-xs`), màu `#000000D9`, toolbar controls chiều cao chuẩn 32px (`h-8`).

    - Tab Outlet: Hiển thị theo tên outlet (`outlet.name`) thay vì mã code; các tab chưa chọn có màu chữ đen `#000000D9`, tab đang chọn có màu theme hệ thống `#006bdb` kèm vạch active.

    - Bộ lọc: Áp dụng `appearance-none` cho dropdown Trạng thái và Tồn kho; chuyển đổi linh hoạt giữa icon `ChevronDown` khi rỗng và nút `(x)` xóa nhanh khi có giá trị, triệt tiêu 100% tình trạng dấu `x` đè lên mũi tên dropdown. Ô lọc `Giá từ: Min đến Max` tự động định dạng phân cách hàng nghìn bằng dấu phẩy `,` (`displayPriceMin`, `displayPriceMax`) và trang bị nút `(x)` xóa nhanh.

    - Thẻ sản phẩm: Bỏ tooltip khi hover; thu nhỏ kích thước thẻ sản phẩm còn `w-[110px]` (vùng ảnh `w-[110px] h-[95px]`), tối ưu hiển thị trên màn hình laptop 14 inch.

    - Ảnh đại diện fallback: Sửa `getImageUrlAttribute` trong model `HousekeepingOutlet.php` trả về đường dẫn tương đối `/storage/...` và bổ sung helper `normalizeImageUrl` ở FE; đảm bảo ảnh outlet và sản phẩm load mượt qua proxy Vite, không bị lỗi kết nối `https://localhost`.

  - Form Thêm/Sửa Sản Phẩm (Modal):

    - Kéo thả di chuyển form (Draggable): Tích hợp `createDragHandler` mượt mà (60fps) trên thanh header của Modal Sản Phẩm và Modal Nhóm Sản Phẩm; reset tọa độ khi đóng form.

    - Tiêu đề chuẩn Title Case: Loại bỏ class `uppercase`, viết hoa chữ cái đầu mỗi từ: `Thêm Sản Phẩm Mới`, `Cập Nhật Sản Phẩm`, `Thêm Nhóm Sản Phẩm Mới`, `Thiết Lập Giá & Thuế`.

    - Màu sắc Header đồng bộ Theme: Đồng bộ với `topbarThemeBg` (`authStore.settings?.topbar_color`), loại bỏ hardcode, hỗ trợ phím `Esc` để đóng nhanh.

    - Định dạng số & Nút xóa nhanh (x): Tất cả số tiền (Giá gốc, Giá bán, Phí phục vụ, VAT, Thuế đặc biệt) được định dạng phân cách hàng nghìn bằng dấu phẩy `,` (`100,000`), trang bị nút `(x)` xóa nhanh cho cả 5 ô thiết lập giá & thuế. Các ô nhập % thuế phí được tích hợp bộ nút tăng/giảm `[-]` và `[+]` dạng stepper liền khối chuẩn 32px (`h-8`), số tiền phụ thu `(+ ...đ)` hiển thị nằm ngang ngay bên cạnh ô nhập.

    - Công thức tính Giá & Thuế: Phí phục vụ, Thuế TTĐB và Thuế VAT đều được tính trực tiếp trên Giá gốc chưa thuế (ví dụ: Giá gốc $100,000$đ với 3 mức 10% $\rightarrow$ Phí phục vụ $10,000$đ, Thuế TTĐB $10,000$đ, VAT $10,000$đ $\implies$ Giá bán cuối cùng $= 130,000$đ). Chiều tính ngược từ Giá bán cuối cùng sang Giá gốc cũng áp dụng chuẩn phẳng $\text{Giá gốc} = \text{Giá bán} / (1 + \sum \% / 100)$. Khi người dùng thay đổi các loại phí/thuế (nhập số, ấn nút tăng/giảm stepper, xóa nhanh), Giá bán cuối cùng được giữ cố định không đổi, hệ thống tự động tính lại Giá gốc chưa thuế và số tiền phụ thu tương ứng.

    - Mô tả sản phẩm: Chuẩn hóa placeholder và bổ sung nút xóa nhanh `(x)`.

    - Nút footer và header: Trên header có nút `x` và hỗ trợ phím `Esc`; footer bỏ nút Đóng, chỉ giữ nút Lưu chuẩn `.btn-pms-primary` với icon Save.

  - Form Thêm Nhóm Sản Phẩm (Modal): Header theme hệ thống chữ trắng, có nút `x`, hỗ trợ kéo thả (Draggable), hỗ trợ phím `Esc`, ô Tên nhóm định dạng trường bắt buộc (nền vàng `#FFF8DB`, viền `#F1DD8A`, nhãn `*` đỏ, nút `(x)`), footer bỏ nút Đóng chỉ giữ nút Lưu chuẩn `.btn-pms-primary`.

  - 0 ảnh hưởng đến các màn hình hay API khác trong hệ thống. `npm run build` thành công 100%, 0 lỗi.



- 2026-10-14: Phân hệ Đặt phòng: Mở rộng chiều ngang form popup "THÔNG TIN ĐĂNG KÝ" ([CreateRegistrationPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue)):

  - Khung modal: Tăng chiều rộng tối đa lên `w-[98vw] max-w-[1760px]`, padding `p-2 sm:p-4`, chiều cao tối đa `max-h-[92vh]`.

  - Khung thẻ tab "Lấy phòng": Tinh chỉnh padding gọn gàng `p-3`, giảm khoảng cách lãng phí.

  - Bảng "Lấy phòng": Điều chỉnh `min-w-[1240px]` và chuẩn hóa tỷ lệ % cột (tổng 100%), giúp toàn bộ 14 cột (`Loại/Dạng`, `Ngày Đến ~ Ngày Đi`, `Chiếm Dụng`, `Trống`, `Số Lượng`, `Giá Phòng`, `Mã Giá Phòng`, `Tăng/Giảm`, `Nâng Hạng`, `Người Lớn`, `Em Bé`, `Trẻ Em`, `Giá Ăn Sáng Trẻ Em`, `Ăn Sáng`) hiển thị trọn vẹn, không bị scroll ngang trên các màn hình phổ thông.

  - 0 ảnh hưởng đến các màn hình hay API khác trong hệ thống. `npm run build` thành công 100%, 0 lỗi.



- 2026-10-14: Phân hệ Buồng phòng: Chuẩn hóa FE Design System & Xử lý FIX FE Dòng 73 (SearchInvoiceTab.vue, BookingRoomServiceController.php):

  - Màn hình chung: Đồng bộ font Roboto, kích thước 12px (`text-xs`), màu `#000000D9`, toolbar controls chuẩn 32px (`h-8`); tiêu đề các cột bảng viết hoa chữ cái đầu mỗi từ (Title Case: `STT`, `Ngày - Giờ`, `Phòng`, `Dịch Vụ`, `Mô Tả Sản Phẩm`, `Giá`, `Miễn Phí`, `Mã TT`, `Ghi Chú`, `Bộ Phận`, `Người Dùng`, `Khu Vực`, `Đã Xóa`, `Thao Tác`), tất cả căn giữa (`text-center align-middle`), đủ 4 viền `border border-slate-200`.

  - Bộ lọc: Ô Thời gian có icon `Calendar` chọn lịch; các ô `Mã ĐK`, `Phòng`, `Bộ phận`, `Người dùng`, `Khu vực` bổ sung nút xóa nhanh `(x)` khi có giá trị; loại bỏ lựa chọn "Tất cả" khỏi dropdown (khi rỗng tự hiển thị "Tất cả" chữ xám `#A8B0BF` và tự hiểu là tìm tất cả).

  - Cột `Mã HĐ Tay` đổi thành `Ghi Chú` và hiển thị nội dung `inv.note`.

  - Mặc định ẩn các bill đã xóa ở trạng thái `Tất cả`, `Đã thanh toán`, `Chưa thanh toán`; chỉ khi bấm chip `Đã xóa` mới hiển thị các hóa đơn đã xóa. Backend `searchHousekeepingInvoices` mặc định lọc `BillEdit = 0` khi `status === 'all'`.

  - Drawer Chi tiết hóa đơn: Header đồng bộ theme hệ thống `var(--pms-custom-theme, #006bdb)` chữ trắng, tiêu đề Title Case `Chi Tiết Hóa Đơn`, hỗ trợ phím `Esc`; bảng sản phẩm căn giữa tiêu đề, Title Case, viền đầy đủ; nút In `.btn-pms-primary`, nút Hủy hóa đơn `.btn-pms-danger`.

  - Modal Xác nhận xóa hóa đơn: Bỏ dòng ghi chú `"Hóa đơn #... sẽ được ghi nhận bằng dòng âm audit."`; header theme hệ thống chữ trắng, bo góc `rounded-xl`, hỗ trợ phím `Esc`; ô nhập *Lý do xóa* định dạng trường bắt buộc (nền vàng `#FFF8DB`, viền `#F1DD8A`, nhãn `*` đỏ, nút `(x)` xóa nhanh); nút footer dùng `.btn-pms-close` và `.btn-pms-danger`.

  - 0 ảnh hưởng đến các màn hình hay API khác trong hệ thống. `npm run build` thành công 100%, 0 lỗi.



- 2026-10-13: Phân hệ Tồn kho: Chuẩn hóa viết hoa chữ đầu của từng chữ (Title Case) cho Tabs kho, Nhãn điều khiển và Tiêu đề các Form/Modal ([InventoryTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/housekeeping/components/InventoryTab.vue)):

  - Tabs kho: Chuyển toàn bộ tên kho sang Title Case với helper `toTitleCase(wh.name)` (e.g. `Kho Amenity`, `Kho Giặt Ủi`, `Kho Hàng Đền Bù`, `Kho Minibar`), loại bỏ hoàn toàn class `uppercase`.

  - Switch Cảnh Báo Tồn: Chuyển nhãn sang Title Case `Cảnh Báo Tồn`.

  - Filter Chips: Chuẩn hóa Title Case `Phát Sinh:`, `Tất Cả Sản Phẩm`, `Có Phát Sinh`, `Không Phát Sinh`.

  - Tiêu đề Form/Modal: Loại bỏ toàn bộ CSS class `uppercase` trên các thẻ header `h3`, `span`, `h4` để hiển thị Title Case: `Thêm Kho Mới`, `Cập Nhật Kho`, `Kiểm Kê Tồn Kho Định Kỳ`, `Chọn Sản Phẩm`, `Chuyển Kho`, `Thống Kê Kho Tháng mm/yyyy`, `Thống Kê Phiếu Kiểm Kê`.

  - Các badges/nhãn con: Chuẩn hóa Title Case `Outlet (Để Lấy Bill)`, `Chọn Nhiều`, `Kho Nguồn`, `Kho Đích`, `-- Chọn Kho Đích --`, `Số Lượng`, `Tổng SP`, `Khớp`, `Chênh Lệch`, `Danh Sách Hàng Chênh Lệch`, `Tổng Nhập`, `Tổng Xuất`, `Tổng Chuyển`, `Sản Phẩm Tồn Thấp (< 50)`, `Hoạt Động Nhiều Nhất`.

  - Đồng bộ font-size chuẩn FE Design System: Chuyển các cỡ chữ `text-[10px]` và `text-[11px]` sang `text-xs` (12px).

  - 0 ảnh hưởng logic backend và các màn hình khác; `npm run build` thành công 100%, 0 lỗi.



- 2026-10-13: Phân hệ Tồn kho: Chuẩn hóa FE Design System & Xử lý FIX FE Dòng 69, 70, 71, 72 (InventoryTab.vue, InventoryCheckController.php):

  - Dòng 69 (Màn hình chung): Định dạng tháng `mm/yyyy`; nút Lấy Bill dùng icon Lucide `Receipt` rõ nét; ô tìm kiếm có nút xóa nhanh `(x)`; danh sách sản phẩm gom nhóm theo Danh mục (`category_name`) có dòng tiêu đề phân cách; tiêu đề cột bảng viết hoa chữ cái đầu mỗi từ (Title Case: `Sản Phẩm`, `Tồn Đầu Kỳ`, `SL Nhập`, `SL Xuất`, `SL Chuyển`, `Tồn Cuối`), căn giữa, đủ viền 4 cạnh `border border-slate-200`; font Roboto 12px (`text-xs`), màu `#000000D9`, toolbar đồng bộ cao 32px (`h-8`); switch "CẢNH BÁO TỒN" đồng bộ với switch Kế hoạch phòng (RoomPlanPage) với track `w-8 h-4.5 bg-slate-200`, `peer-checked:bg-blue-500`, nhãn `text-xs text-[#000000D9] font-normal uppercase`, `gap-1.5 select-none`.

  - Dòng 70 (Chuyển kho - Modal): Header theme hệ thống `var(--pms-custom-theme, #006bdb)` chữ trắng; ô *Kho đích* và *Số lượng* áp dụng nền vàng `#FFF8DB` viền `#F1DD8A` (.input-required); nút Chuyển Kho dùng `.btn-pms-primary` với icon `ArrowRightLeft` (h-8), nút Đóng `.btn-pms-close`; ngày dùng `SingleDatePicker` định dạng `dd/mm/yyyy`; hỗ trợ phím `Esc` và kéo thả modal.

  - Dòng 71 (Thống kê - Modal): Header theme hệ thống `var(--pms-custom-theme, #006bdb)` chữ trắng; nút Đồng ý chuẩn `.btn-pms-primary` (h-8); tiêu đề cột bảng Title Case (`Sản Phẩm`, `Sổ Sách`, `Thực Tế`, `Chênh Lệch` và `Sản Phẩm`, `Tồn Cuối`), căn giữa, viền đầy đủ; hỗ trợ phím `Esc`.

  - Dòng 72 (Kiểm kê tồn kho định kỳ & Chọn sản phẩm - Modals): Header theme hệ thống `var(--pms-custom-theme, #006bdb)` chữ trắng; tháng hiển thị `mm/yyyy`; người kiểm kê khóa cứng theo user đăng nhập; ô Ghi chú có nút xóa nhanh `(x)`; trang bị stepper `[-] [input] [+]` cho *Tồn Đầu Kỳ* và *Thực Tế*; bảng kiểm kê và chọn SP có tiêu đề Title Case, căn giữa, viền đầy đủ; nút chức năng chuẩn `.btn-pms-primary` (Thêm, Lưu), `.btn-pms-danger` (Xóa), `.btn-pms-close` (Đóng); hỗ trợ phím `Esc` và draggable.

  - 0 ảnh hưởng đến logic và các màn hình khác; `php artisan test --filter=Inventory` passed 100%, `npm run build` thành công 100%, 0 lỗi.



- 2026-10-13: Quản lý đồ thất lạc: Chuẩn hóa FE Design System & Xử lý FIX FE Dòng 67, 68 (LostAndFound.vue):

  - Dòng 67 (Màn hình chung): Đổi font Segoe UI sang Roboto 12px (`text-xs`), màu chữ đen `#000000D9`, triệt tiêu toàn bộ cỡ chữ < 12px; tiêu đề các cột bảng chuyển sang viết hoa chữ cái đầu mỗi từ (Title Case) căn giữa và có 4 viền `border border-slate-200`; bộ chọn ngày tích hợp `SingleDatePicker` chuẩn `dd/mm/yyyy` hỗ trợ gõ tay; ô tìm kiếm bổ sung nút xóa nhanh `(x)`; xóa bỏ nút "Đặt lại"; nút "Thêm phiếu" dùng class `.btn-pms-primary` chiều cao 32px (`h-8`).

  - Dòng 68 (Thêm phiếu lost & found): Header modal đồng bộ màu theme hệ thống `var(--pms-custom-theme, #006bdb)`, hỗ trợ kéo thả di chuyển modal (draggable 60fps) và phím `Esc`; in đậm 3 tiêu đề nhóm (Thông tin chung, Thông tin giao nhận, Hình ảnh đồ vật); ô Ngày báo cáo và Mặt hàng áp dụng nền vàng `#FFF8DB` viền `#F1DD8A` (.input-required); cả 3 ô ngày dùng `SingleDatePicker` gõ tay `dd/mm/yyyy`; bổ sung nút xóa nhanh `(x)` cho tất cả 10 ô nhập text; nút footer dùng chuẩn `.btn-pms-primary` và `.btn-pms-close`.

  - 0 ảnh hưởng đến backend và các màn hình khác; `npm run build` thành công 100% (6.48s), 0 lỗi.



- 2026-10-13: Thêm dịch vụ buồng phòng: Chuẩn hóa FE Design System & Xử lý FIX FE Dòng 65 (PostBillHousekeepingTab.vue):

  - Typography: Đồng bộ font Roboto, kích thước chữ 12px (text-xs), màu chữ `#000000D9`.

  - Sắp xếp sản phẩm theo ABC tiếng Việt trong từng danh mục ở cả load data và search filter.

  - Ô Phòng/Khách là trường bắt buộc (nền vàng #FFF8DB, viền vàng #F1DD8A, label * đỏ); dropdown menu hiển thị tên booking chữ đen #000000D9, số phòng và tên khách không in đậm, chỉ in đậm dòng khách chính (isPrimary); bổ sung nút xóa nhanh (x) cho ô Phòng/Khách và ô tìm kiếm trong dropdown.

  - Bộ chọn ngày SingleDatePicker chuẩn dd/mm/yyyy với icon lịch, ràng buộc ngày bill nằm trong giai đoạn ở của khách (từ arrival_date đến departure_date).

  - Thanh outlet: bỏ line gạch chân màu tại outlet đang đứng, tên outlet in đậm Semi-bold màu đen #000000D9, outlet active có màu #2563EB.

  - Màu nền nhóm sản phẩm, nút thêm món (+) và nút Gửi về phòng chuyển sang màu theme hệ thống var(--pms-custom-theme, #006bdb) / .btn-pms-primary.

  - Icon xóa món to rõ ràng (20px, text-rose-500 hover:text-rose-700 hover:bg-rose-100).

  - Bảng giỏ hàng: cân đối phân bố grid cột (grid-cols-[36px_minmax(160px,1.5fr)_90px_86px_96px_95px_100px_44px]).

  - Stepper tăng giảm: Trang bị nút [-] [input] [+] cho Số lượng (SL), Tăng giá, Chiết khấu và % Giảm.

  - 0 ảnh hưởng đến logic và backend; npm run build thành công 100%, 0 lỗi.



- 2026-10-13: In phân công phòng: Fix 4 lỗi phản hồi từ ảnh test & Chuẩn hóa 100% font 12px (PrintTasksTab.vue):

  - Ảnh 1 (Ngày khuất & Nút ca): Mở rộng wrapper date picker lên 142px (panel trái lên 300px), date text 01/08/2026 cùng nút x và icon lịch không còn bị che khuất; tăng kích thước nút ca lên 38px x 38px, font-size chuẩn 12px đậm (font-bold, line-height: 1.1), nổi bật và rõ nét. Toàn bộ font-size giao diện (nút ca, chip lọc, avatar, badge số lượng, danh sách phòng, modal) đã được chuẩn hóa đồng nhất 100% ở 12px (text-xs), triệt tiêu hoàn toàn font-size < 12px theo đúng quy chuẩn FE Design System.

  - Ảnh 2 (Icon trạng thái DB cho nút vệ sinh): Tích hợp component RoomIcon.vue hiển thị icon theo đúng database room_statuses.icon cho các nút lọc Vệ sinh (clean cho Phòng sạch, dirty cho Phòng bẩn, checkout cho Phòng lau dọn, available cho Phòng sẵn sàng).

  - Ảnh 3 (Tràn text nút chọn nhiều NV): Cải tiến label dropdownButtonLabel thành "Đã chọn X nhân viên" khi chọn > 2 nhân viên kèm badge số lượng và tooltip title hiển thị đầy đủ danh sách tên; thiết lập white-space: nowrap; overflow: hidden; text-overflow: ellipsis; triệt tiêu lỗi rớt dòng/tràn viền button.

  - Form/Modal không di chuyển được (Draggable Modals): Tích hợp createDragHandler (60fps với requestAnimationFrame) cho Modal Quản lý nhân viên và Modal Chỉnh sửa nhóm; hỗ trợ kéo thả form bằng chuột trên header (.modal-head có cursor move, user-select: none).

  - 0 tác động đến các file dùng chung và logic backend. npm run build thành công 100%, 0 lỗi.



- 2026-10-13: In phân công phòng: Chuẩn hóa UI/UX theo FE Design System & Xử lý FIX FE Dòng 60-64 (PrintTasksTab.vue):

- Dòng 60 (Giao diện chung): Chuẩn hóa font Roboto toàn bộ giao diện, cỡ chữ 12px, màu chữ `#000000D9`, header modal (Quản lý NV, Sửa nhóm) đổi theo màu theme hệ thống `var(--pms-custom-theme, #006bdb)` với chữ trắng và nút đóng nền kính mờ; bo góc modal `rounded-xl` (12px), card/hộp nhóm `rounded-lg` (8px); hỗ trợ phím tắt `Esc` đóng nhanh modal và panel lọc; chuẩn hóa các nút chức năng `.btn-pms-primary`, `.btn-pms-secondary`, `.btn-pms-close`.

  - Dòng 61 (Thứ tự ca & Bộ chọn ngày): Sắp xếp cố định thứ tự ca chuẩn hóa Ca sáng -> Ca chiều -> Ca tối (`sortedShifts`); nút ca thu nhỏ chiều cao chuẩn 32px (`h-8`); tích hợp component `SingleDatePicker.vue` hiển thị chuẩn `dd/mm/yyyy`, hỗ trợ gõ tay 8 số tự động sinh dấu gạch chéo `/`, nút xóa nhanh `x` tách biệt, popover lịch tiếng Việt.

  - Dòng 62 (Tìm kiếm nhanh & Phễu lọc): Ô tìm kiếm phòng bổ sung nút xóa nhanh `(x)`; phễu lọc Vệ sinh tinh gọn 5 lựa chọn (Tất cả, Phòng sạch, Phòng bẩn, Phòng lau dọn, Phòng sẵn sàng); phễu lọc Đặt phòng loại bỏ Late check-out thừa, giữ 4 lựa chọn (Tất cả, Check - in, Check - out, Stay - over).

  - Dòng 63 (Sửa lỗi Checkbox chọn phòng): Khắc phục xung đột event bubbling giữa `.room-item` và `<input type="checkbox">`; tách biệt handler `@click.stop` + `@change="handleRoomCheckboxChange"` trên input và `handleRoomItemClick` trên hàng phòng, triệt tiêu lỗi double-toggle click checkbox không ăn.

  - Dòng 64 (Quản lý nhân viên): Ô nhập tên nhân viên mới bổ sung nút xóa nhanh `(x)`; danh sách nhân viên bổ sung ô tìm kiếm kèm nút xóa nhanh `(x)` và computed `filteredStaffInModal`.

  - 0 ảnh hưởng đến các màn hình khác và logic backend. `npm run build` thành công 100% (10.00s), 0 lỗi.



- 2026-10-12: Cập nhật Booking: Nút xóa (x) clear ô nhập liệu & Bỏ ghi chú Lưu ý, Bỏ gợi ý ô Giá ([QuickUpdateModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/QuickUpdateModal.vue)):

  - Bổ sung nút xóa nhanh `x` (clear button) khi ô có giá trị cho toàn bộ các ô nhập liệu: Giờ đến (`form.arrival_time`), Giờ đi (`form.departure_time`), Giá (`form.rate`), Người lớn (`form.adults`), Trẻ em (`form.children_qty`), Thêm giường (`form.extra_bed_qty`), Giá thêm giường (`form.extra_bed_rate`). Ngày nhận/trả phòng dùng `SingleDatePicker` đã có sẵn nút `x` chuẩn.

  - Tách biệt hoàn toàn nút xóa `x` và icon đồng hồ trong flex container riêng (`space-x-1`), ẩn indicator native của browser (`::-webkit-calendar-picker-indicator: none`) để triệt tiêu hiện tượng icon đồng hồ và nút `x` bị chèn đè lên nhau. Bấm nút `x` để clear giờ về rỗng, bấm icon đồng hồ để mở popup chọn giờ (`input.showPicker()`).

  - Bỏ spinner up/down mặc định của input number để nút `x` hiển thị sắc nét và căn chỉnh vị trí cân đối.

  - Bỏ khối cảnh báo "Lưu ý" (danh sách phòng đang lưu trú Inhouse) giúp form modal Cập nhật gọn gàng, tinh tế.

  - Bỏ placeholder gợi ý "Để trống nếu không đổi" trong ô Giá, đồng bộ phong cách với các ô số khác.

  - Không ảnh hưởng đến các màn hình và logic khác. `npm run build` thành công 100% (5.35s), 0 lỗi.



- 2026-10-12: Tối ưu danh mục chức năng (Action Dock): Sticky Header, Ẩn Scrollbar khi thu gọn & Co giãn chạm dòng tổng tiền ([CreateRegistrationPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue), [CreateRegistrationPage.css](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.css)):

  - Cố định Header "CHỨC NĂNG" (.dock-head flex-shrink: 0): Bổ sung container `.dock-body` bọc các nhóm chức năng, giúp tiêu đề luôn cố định trên cùng, không bao giờ bị cuộn trôi mất khi cuộn các chức năng bên dưới.

  - Thanh cuộn thông minh: Khi thu nhỏ (collapsed, 52px), ẩn hoàn toàn thanh cuộn native (`scrollbar-width: none`), icon luôn căn giữa 100%, không bị thanh cuộn chèn ép. Khi hover mở rộng, hiển thị thanh cuộn mỏng 4px mờ (`rgba(255, 255, 255, 0.25)`), triệt tiêu hoàn toàn thanh cuộn xám của trình duyệt.

  - Sửa `.dock`: Chuyển `align-self: flex-start` sang `align-self: stretch` và `min-height: 0` để dock tự động co giãn 100% chiều dọc theo flex layout container.

  - Cập nhật lề `margin: 14px 16px 14px 0`: Top margin 14px khớp bằng mép trên của bảng phòng (`.table-wrap`), Bottom margin 14px khớp chạm đáy ngang bằng dòng tổng tiền booking (`.page-footer`).

  - Compact spacing khi chiều cao cửa sổ nhỏ: Tự động điều chỉnh padding và chiều cao item (30px/28px) ở màn hình <= 820px và <= 720px, giữ chữ 12px chuẩn FE Design System.

  - Chỉ chỉnh sửa trong phạm vi CreateRegistrationPage, 0 ảnh hưởng các màn hình khác. `npm run build` thành công 100% (5.67s), 0 lỗi.



- 2026-10-12: Hoàn thành nâng cấp Chi tiết phòng, Ô tìm kiếm toàn hệ thống & Tìm kiếm tương đối ([CreateRegistrationPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue), [CreateRegistrationPage.css](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.css), [SystemSearchModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/SystemSearchModal.vue), [BookingController.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Controllers/Api/BookingController.php)):

  - Nền ô tìm kiếm toàn hệ thống: Chuyển về nền trắng `#ffffff` (`bg-white` / `background: #ffffff !important`), chiều cao chuẩn `h-8` (32px), bo góc `rounded-full` (20px), màu chữ `#000000D9`, placeholder xám `#A8B0BF`.

  - Hiển thị kết quả theo giá trị tương đối: Nâng cấp `GET /api/bookings` hỗ trợ tìm kiếm tương đối (`LIKE '%...%'`) theo mã ĐK (`id LIKE '%...%'`), tiền tố booking (`GAL`), tên đăng ký (`booking_name`), tên và SĐT người liên hệ (`contact_name`, `contact_phone`), mã tham chiếu (`external_booking_code`), tên và mã công ty (`company.name`, `company.code`). Không quét qua bảng phòng/khách lưu trú để kết quả khớp trực quan với các thông tin hiển thị trên bảng. Bảo toàn 100% cấu trúc dữ liệu và logic khi không có param search.

  - Tối ưu Popup kết quả tìm kiếm (`SystemSearchModal.vue`): Bổ sung debounce 250ms chống spam gọi API liên tục khi gõ; giữ bảng kết quả tinh gọn với Tên đăng ký & Công ty/Người liên hệ (không hiển thị badge số phòng).

  - Sắp xếp in-memory: Bổ sung icon mũi tên sắp xếp tăng/giảm trên các cột `checkIn` (Ngày đến), `checkOut` (Ngày đi) và `roomNumber` (Số phòng). Hỗ trợ sort alphanumeric tự nhiên và chuỗi ISO ngày; không lưu cấu hình cố định theo user.

  - Độ rộng cột: Mở rộng 2 cột `type` (190px) và `shape` (130px), cột `checkIn`/`checkOut` (110px).

  - Bảng dịch vụ chi tiết từng đêm (đồng bộ cả MODE A & MODE B): Đổi font style và cỡ chữ chuẩn FE Design System (Roboto 12px `text-xs`, tiêu đề cột `font-semibold text-[#000000D9]`, dữ liệu ô `font-normal text-[#000000D9]`).

  - Giá 0 đồng khi focus: Bỏ cơ chế tự động xóa trắng, thay bằng `@focus="e.target.select()"` giúp giữ nguyên giá trị `0` và bôi đen để người dùng có thể gõ đè nếu muốn.

  - Cột Ngày đến, Ngày đi: Hiển thị định dạng `dd/mm/yyyy`, mở cho nhập tay bằng `SingleDatePicker` có placeholder `dd/mm/yyyy` và `four-digit-year`.

  - Tiêu đề thông tin đăng ký (summary bar & modal form): Chuyển màu chữ các tiêu đề/nhãn sang `#000000D9` Semi bold (600), nội dung `#000000D9`.

  - `npm run build` thành công 100% (6.90s), 0 lỗi. Tests passed.



- 2026-10-12: Chuẩn hóa Danh sách phòng đến/đi/ở ([CheckInPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CheckInPage.vue)) & Modal Thống kê Công suất ([RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue)) theo Dòng 22 Note 12/10 Sheet FIX FE:

  - Danh sách phòng đến/đi/ở (cả 3 tab Đến - `arrivals`, Đi - `departures`, Ở - `occupied`):

    - Dòng cha (Thông tin đăng ký): Đưa màu chữ về màu đen quy ước `#000000D9`, chuyển từ in đậm Bold (`font-bold`) sang Semi bold (`font-semibold`).

    - Dòng con (Thông tin phòng): Đưa màu chữ số phòng và các thông tin phụ về màu đen quy ước `#000000D9`, chuyển về Regular (`font-normal`), không in đậm (thay vì `font-bold text-sky-600`).

  - Tab Công suất (Modal Thống kê Công suất `showStatsModal`):

    - Đổi font style và size chữ theo quy ước FE Design System: các tiêu đề khu vực (`Tổng quan`, `Buồng phòng`, `Trạng thái phòng`, `Dự báo cuối ngày`, `Dự báo`) tăng size lên `text-sm font-semibold text-[#000000D9]` (14px) làm nổi bật tiêu đề so với nội dung.

    - Toàn bộ nội dung dữ liệu bên trong các bảng và thẻ chỉ số thống kê chuyển về Regular (`font-normal text-[#000000D9]`), không in đậm.

  - `npm run build` thành công 100% (7.01s), 0 lỗi.



- 2026-10-12: Chuẩn hóa Sơ đồ phòng ([RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue)) theo Dòng 21 Note 12/10 Sheet FIX FE:

  - Đổi màu nét gạch chân phòng đến ngày mai về màu đen thuần (`#000000`).

  - Đổi màu tên loại phòng (`DLXT`, `SUPT`,...) trên card phòng và bảng danh sách về màu đen thuần (`text-black` / `#000000`), bỏ class `text-gray-500` và `opacity-80`.

  - Khắc phục triệt để hiện tượng nét gạch chân bị dày khi zoom trình duyệt 90% hoặc 75%: Thay thế `underline decoration-1 underline-offset-[2px]` bằng box border `border-b border-black pb-[1px]`, loại bỏ hiện tượng Skia subpixel antialiasing nhòe 2 pixel của font underline, đảm bảo nét gạch chân luôn là đường hairline 1px siêu mỏng, sắc nét ở mọi mức thu phóng (100%, 90%, 80%, 75%).

  - `npm run build` thành công 100% (4.97s), 0 lỗi.



- 2026-10-12: Chuẩn hóa FE Kế Hoạch Phòng ([RoomPlanPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomPlanPage.vue)) theo Dòng 15 Note 9/10 Sheet FIX FE:

  - Tách biệt thanh chú thích Legend: Tình trạng phòng (`OOO`, `OOS`, `InHouse`, `Reservation`, `Late Checkout`) chuyển về dạng khối badge (pill box) bo góc như Ảnh 1 kèm màu nền đặc trưng (`getLegendStyle`) và hiển thị đầy đủ chữ `Late Checkout`; tình trạng đăng ký (`Guaranteed`, `Waiting`, `Allotment`) hiển thị riêng biệt dạng line màu (`h-[3px] rounded-full`) lấy đúng mã màu định nghĩa (`registration_statuses`).

  - Màu nền thanh booking & line màu đăng ký: Giữ nguyên màu nền đặc trưng theo trạng thái phòng (`Reservation`, `InHouse`, `CheckedOut`, `OOO`, `OOS`), không bị đổi màu nền theo Guaranteed/Waiting/Allotment. Tình trạng đăng ký thể hiện bằng line viền màu đồng nhất `h-[4px]` ở cạnh đáy thanh booking.

  - Tự động tra cứu mã màu đăng ký từ danh mục `registrationStatuses.value` khi booking chưa có màu trực tiếp. Phòng đã trả phòng (`CheckedOut` / `status === 2`) vẫn hiển thị đầy đủ line màu tình trạng đăng ký ở đáy thanh.

  - Ngày Thứ 7 & Chủ Nhật trên header: Sửa màu chữ `day.dow` và số ngày `day.dateStr` cuối tuần (`day.isWeekend`) sang màu đen `#000000D9` đồng nhất như các ngày khác; loại bỏ gán `text-white` cho `dateStr` để tự động kế thừa màu đen của header. Duy nhất ngày hiện tại (`isTodayDate`) giữ nền cam chữ trắng `text-white`.

  - Chuẩn hóa các ô trong Modal Booking: Gợi ý "Vui lòng chọn giá phòng" chuyển về màu xám nhạt `#A8B0BF` theo quy ước FE Design System; chuẩn hóa ô Rate sang định dạng tiền tệ (`inputmode="numeric"`, dấu phẩy hàng nghìn `100,000`, loại bỏ nút mũi tên spinner up/down); bổ sung nút xóa nhanh `(x)` cho các ô trong form (`Company`, `Booking name`, `Tình trạng đăng ký`, `Rate Code`, `Rate`), lược bỏ nút `(x)` ở 2 ô select bắt buộc `Market Segment` và `Source Code` theo yêu cầu người dùng, và ô `Note` modal Khóa phòng.

  - Chuẩn hóa ngăn Bộ lọc (Filter side drawer): Tiêu đề `Công Ty` và `Loại Phòng` chuyển màu đen in đậm Semi bold (`font-semibold`); tên các loại phòng chuyển màu đen, không in đậm (`font-normal`), triệt tiêu việc kế thừa `font-weight: 600` từ thẻ label toàn cục.

  - Chuẩn hóa Modal Đặt cọc ([DepositModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/DepositModal.vue)): Bỏ nội dung gợi ý của ô `Phòng` và `Tài khoản ngân hàng`; chuẩn hóa ô `Số tiền` chỉ cho nhập số (`@keypress` chặn chữ, hàm `handleDepositAmountInput`, bỏ nút mũi tên spinner tăng giảm); bổ sung nút xóa nhanh `(x)` khi ô có giá trị cho `Phòng`, `Số tiền`, `Phương thức đặt cọc`, `Tài khoản ngân hàng`, `Mô tả`.

  - Sửa lỗi chọn & lưu Công ty (Company) khi tạo Booking nhanh: Khắc phục triệt để lỗi tìm kiếm chỉ theo `c.company_name` (trong khi Model Company trả về `name`), bổ sung `companyId` vào state `quickBookingForm`, lưu đúng `company_id` vào cơ sở dữ liệu và hiển thị chính xác tên công ty trên thanh Kế hoạch phòng.

  - `npm run build` biên dịch thành công 100% (5.68s), 0 lỗi. Tests passed.



- 2026-10-12: Chuẩn hóa Modal Chi tiết phòng trống ([AvailabilityDetailModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/AvailabilityDetailModal.vue)) theo FE Design System:

  - Lược bỏ nút Đóng ở footer theo quy tắc tinh giản (Mục 6.4), nâng chiều cao container lên `flex-1 h-[calc(78vh-2.5rem)] min-h-0` giải phóng không gian dọc cho bảng dữ liệu, chân modal bo tròn `rounded-b-xl`.

  - Hỗ trợ phím tắt `Esc` tự động đóng modal nhanh (`emit('close')`), kèm cleanup dọn dẹp listener an toàn khi đóng modal và khi component unmount; nút `✕` trên header có title `Đóng (Esc)` và hiệu ứng hover.

  - Đồng bộ Typography & Màu chữ (Mục 2): Chuyển toàn bộ font về Roboto 12px (`text-xs`), loại bỏ `text-[10px]` ở icon mở rộng nhóm booking, đổi màu chữ từ `text-gray-900` sang chuẩn `#000000D9`, tiêu đề `font-semibold`, dữ liệu hàng `font-normal`.

  - Định dạng số tiền & Số lượng (Mục 6.6): `formatAmount` format dấu phẩy hàng nghìn `Number(value).toLocaleString('en-US')` (`100,000`), căn phải `text-right tabular-nums`; cột số lượng khách và số phòng căn giữa `tabular-nums text-center`.

  - Tiêu đề bảng (`<th>`) căn giữa ngang dọc `text-center align-middle` với 4 viền `border border-slate-200`; ô dữ liệu `<td>` chỉ có viền dưới `border-b border-slate-200`.

  - Không sửa bất kỳ file dùng chung hay backend/API nào, 0 ảnh hưởng các phân hệ khác. `npm run build` thành công 100% (10.39s).



- 2026-10-09: Hoàn thành chuẩn hóa FE dòng 54–56 module Công ty / Khách hàng doanh nghiệp ([CompanyTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/company/CompanyTab.vue), [MarketTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/company/MarketTab.vue), [CustomerSourceTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/company/CustomerSourceTab.vue), [BranchTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/company/BranchTab.vue), [BookerTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/company/BookerTab.vue), [CompanySettingsPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/config/company/CompanySettingsPage.vue)):

  - Tab Navigation: Đồng bộ viết hoa chữ cái đầu từng từ (Title Case): `['Công Ty', 'Thị Trường', 'Nguồn Khách', 'Chi Nhánh', 'Người Đặt Phòng']`.

  - Căn giữa cột tiêu đề bảng: Tất cả `<th>` trên toàn bộ các bảng căn giữa ngang và dọc (`text-center align-middle`), flex bên trong căn giữa `justify-center gap-1.5`, đủ 4 viền `border border-slate-200`.

  - Di chuyển modal (Draggable Modals): Kéo thả chuột mượt mà trên header cho toàn bộ các modal (Công ty, Thị trường, Nguồn khách, Chi nhánh, Người đặt phòng, và các quick modal); sửa dứt điểm `@keyframes fadeIn` scale override khóa `transform: translate(...)` bằng cách chuyển animation sang opacity only.

  - Nút xóa nhanh `(x)`: Đầy đủ nút `✕` xóa nhanh cho toàn bộ các ô nhập liệu dạng text/textarea (đặc biệt Địa chỉ và Ghi chú trong `BookerTab.vue`), kèm `@click.stop` và `z-index: 10`.

  - Dòng 54: Chuẩn hóa bảng danh sách công ty font Roboto 12px; `<th>` căn giữa ngang dọc, Title Case, 4 viền `border border-slate-200`; `<td>` bỏ viền dọc; ẩn cột `Mã Giá Phòng`; ẩn nút `Đồng bộ` trên toolbar; nút Xóa đổi sang `.btn-pms-danger`; toolbar cao 32px (`h-8`).

  - Dòng 55: Modal Thêm/Sửa Công ty header màu theme `:style="{ background: 'var(--pms-custom-theme, #006bdb)' }"`, bo `rounded-xl`, hỗ trợ phím `Esc`, đóng nhanh `✕`, bỏ nút Đóng ở footer, chỉ giữ nút Lưu `.btn-pms-primary`; trường bắt buộc `input-required` (nền `#FFF8DB`, viền vàng); nút xóa nhanh `(x)` cho các ô text/số; dropdowns (Booker, Sales person, Thị trường, Nguồn khách, Chi nhánh) có `<option value="">Chưa chọn</option>` cho phép lưu null mà không chặn form; chi nhánh lấy từ `/api/branches` đối tác; ẩn `rate_code` trên UI nhưng bảo toàn payload; ô `Công nợ tối đa` format dấu phẩy `,` (`en-US`); switch đồng bộ phong cách.

  - Dòng 56: Chuẩn hóa 4 popup thêm nhanh (Market, Source, Branch, Booker) trong `CompanyTab.vue` và 4 tab danh mục độc lập (`MarketTab.vue`, `CustomerSourceTab.vue`, `BranchTab.vue`, `BookerTab.vue`): header màu theme, bỏ nút Đóng footer, nút Lưu `.btn-pms-primary`, hỗ trợ `Esc`, nút xóa nhanh `(x)`, trường bắt buộc `input-required`, bảng chuẩn hóa `<th>`/`<td>` và nút Xóa `.btn-pms-danger`.

  - Không sửa bất kỳ shared file nào ngoài thư mục `frontend/src/pages/config/company/`, không làm ảnh hưởng các màn hình và logic khác; `npm run build` thành công 100% (0 lỗi). Tài liệu: [.codex/docs/config_company/fix_fe_rows_54_56.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/config_company/fix_fe_rows_54_56.md).



- 2026-10-09: Bổ sung điều kiện mới cho Dòng 50 (Khóa phòng - LockRoomPage.vue):

  - Khắc phục triệt để lỗi khi mở hai tab song song hoặc hai màn hình bấm qua màn hình khác rồi bấm lại vào màn hình khóa, hoặc khi chuyển qua lại giữa các tab trong hệ thống (Kế hoạch phòng, Sơ đồ phòng...) thì trang Khóa phòng tự động load lại rất bất tiện.

  - Loại bỏ trình lắng nghe sự kiện `window.addEventListener('focus', handleTabFocus)` trong [LockRoomPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/LockRoomPage.vue), ngăn chặn việc kích hoạt ngầm `fetchRooms()` và cờ `loading = true` mỗi khi cửa sổ nhận focus.

  - Triển khai cơ chế in-memory module cache qua [lock-room-view-state.js](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/lock-room-view-state.js): Tách biệt hoàn toàn biến lưu trữ khỏi vòng đời mount/unmount của Vue component. Khi chuyển giữa các tab nội bộ trong SPA rồi quay lại Khóa phòng, dữ liệu phòng và trạng thái bộ lọc được khởi tạo ngay lập tức từ RAM trong 0ms, không gọi lại API và không bật spinner `loading = true` ("Đang tải danh sách phòng...").

  - Bảo toàn 100% cơ chế đồng bộ đa tab an toàn qua `BroadcastChannel('pms-room-updates')` khi có tác vụ khóa/mở khóa thực tế.

  - Cập nhật tài liệu theo dõi chuẩn hóa [lock_room_fix_fe_row_50.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/reservation/lock_room_fix_fe_row_50.md). Frontend build thành công 100% (5.29s).



- 2026-10-09: Khắc phục hành vi Reload & Giai đoạn xem của Kế hoạch phòng ([RoomPlanPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomPlanPage.vue)) theo đúng Dòng 8 FIX FE:

  - Tạo [room-plan-view-state.js](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/room-plan-view-state.js): Đồng bộ mô hình in-memory view-state với Phòng trống (`AvailableRoomsPage`).

  - Sửa `getInitialDates()`: Khởi tạo dựa trên ngày hệ thống (`authStore.systemDate` / `localStorage`), loại bỏ triệt để việc dùng ngày máy tính cá nhân (`new Date()`) gây chớp giật ngày sai.

  - Chuẩn hóa hành vi Reload F5: Loại bỏ lưu trữ `sessionStorage` gây kẹt khoảng ngày cũ khi F5; khi F5 tải lại trang -> bộ nhớ RAM JS tự làm mới -> TỰ ĐỘNG QUAY VỀ GIAI ĐOẠN MẶC ĐỊNH (ngày hệ thống đến ngày hệ thống + 29 ngày). Khi chuyển qua các tab/màn hình khác trong SPA rồi quay lại -> GIỮ NGUYÊN GIAI ĐOẠN ĐANG XEM (đúng 100% chuẩn Dòng 8).

  - Popover chọn ngày: Truyền `:start-date="systemDate"` vào các `SingleDatePicker` để popup lịch luôn mở đúng tháng ngày hệ thống.

  - Frontend production build thành công 100% (4.59s).



- 2026-10-09: Chuẩn hóa toàn diện Ngày tháng năm (dd/mm/yyyy) & Phân tách triệt để Ngày hệ thống vs Ngày máy tính trên tất cả màn hình đã chỉnh sửa:

  - Chuẩn hóa toàn bộ các ô nhập/hiển thị ngày tháng năm sang chuẩn `dd/mm/yyyy` (nhập đủ 8 số mới chuyển đổi, tự hiện `/`, chặn tháng > 12, nhảy sang năm khi số đầu tháng > 1).

  - Phân tách triệt để ngày hệ thống (`SystemDateRoll.system_date`) vs ngày máy tính (`now()`), không để popup lịch hoặc giá trị mặc định nhảy sang ngày máy tính.

  - Xử lý các màn hình: [LockRoomPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/LockRoomPage.vue), [RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue), [CheckInPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CheckInPage.vue), [CreateRegistrationPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue), [ShiftWorkPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/ShiftWorkPage.vue), [CheckoutPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/CheckoutPage.vue), [GeneralSearchPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/GeneralSearchPage.vue), [SearchInvoiceTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/housekeeping/components/SearchInvoiceTab.vue), [InventoryTab.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/housekeeping/components/InventoryTab.vue), [ReportsPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reports/ReportsPage.vue).

  - Xử lý các modal: [DepositModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/DepositModal.vue), [BookingNotificationsModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/BookingNotificationsModal.vue), [CopyModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/CopyModal.vue), [GuestDetailModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/GuestDetailModal.vue), [QuickAssignModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/QuickAssignModal.vue), [QuickUpdateModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/QuickUpdateModal.vue), [ChargeNoshowModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/ChargeNoshowModal.vue), [SystemSearchModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/SystemSearchModal.vue).

  - Cập nhật core: [SingleDatePicker.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/components/SingleDatePicker.vue), [DateRangePicker.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/components/DateRangePicker.vue), [ReportDateRangePicker.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/components/ReportDateRangePicker.vue), [auth-store.js](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/stores/auth-store.js), [RoomResource.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Resources/RoomResource.php), [room-info-date-utils.js](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/room-info-date-utils.js).

  - Frontend build `npm run build` thành công 100% (0 lỗi). Kiểm tra cú pháp PHP `php -l` hợp lệ.



- 2026-10-09: Bổ sung rào tháng tối đa 12 và tự động chuyển sang năm khi số đầu tháng > 1 vào [SingleDatePicker.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/components/SingleDatePicker.vue) & Tài liệu:

  - Rào lại ở tháng chỉ nhập tối đa 12 tháng (`01` đến `12`), nếu gõ tháng > 12 thì giữ tối đa `12`.

  - Nếu số đầu tiên ở phần tháng lớn hơn 1 (các số `2` đến `9`): hệ thống tự động chuẩn hóa thành `0X/` và chuyển sang vị trí nhập năm luôn (ví dụ: đang ở `18/`, gõ số `5` thì tháng tự thành `05/` và hiển thị `18/05/`, con trỏ chuyển sang cho nhập năm ngay lập tức). Nếu là `0` hoặc `1` thì chờ số thứ hai.

  - Cập nhật quy tắc vào file Word [Lỗi liên quan tới khóa phòng.docx](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/file%20word%20can%20len%20plan/L%E1%BB%97i%20li%C3%AAn%20quan%20t%E1%BB%9Bi%20kh%C3%B3a%20ph%C3%B2ng.docx) (Section 5), [.codex/docs/frontend_design_system/README.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/frontend_design_system/README.md), [AGENTS.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/AGENTS.md), [.agents/AGENTS.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.agents/AGENTS.md).

  - Frontend build `npm run build` thành công 100%.



- 2026-10-09: Chuẩn hóa màn hình Khóa phòng ([LockRoomPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/LockRoomPage.vue)) theo Dòng 50 Sheet FIX FE:

  - Bỏ badge "Sẵn sàng" cho phòng không khóa: Cột trạng thái để trống khi phòng không bị khóa, chỉ hiển thị badge khi phòng đang khóa `OOO` hoặc `OOS`.

  - Canh giữa (`text-center`) và viết hoa Title Case toàn bộ tiêu đề cột (`th`) trong bảng danh sách phòng.

  - Chuẩn hóa toàn diện các ô ngày tháng (bảng sửa hàng loạt & Modal Khóa phòng): Chuyển sang `SingleDatePicker` với `four-digit-year` và `placeholder="dd/mm/yyyy"`, tự động hiển thị dấu gạch chéo `/` ngay lập tức khi vừa gõ xong ngày (2 số) và tháng (2 số) để người dùng theo dõi tiến trình trực quan; siết chặt quy tắc bắt buộc nhập đủ 8 chữ số (`ddmmyyyy`) mới tự động chuyển đổi sang `dd/mm/yyyy`, không chuyển đổi khi mới nhập 6 số (`ddmmyy`). Đã cập nhật vào file Word `file word can len plan/Lỗi liên quan tới khóa phòng.docx`, `.codex/docs/frontend_design_system/README.md`, `AGENTS.md` và `.agents/AGENTS.md`. Hiển thị bảng (`formatDateDisplay`) chuẩn hóa 4 số năm `dd/mm/yyyy`.

  - Thêm nút tăng giảm (+ / -) bước nhảy 5% cho ô `% Bảo trì` ở cả chế độ sửa nhanh và Modal khóa nhiều phòng.

  - Bổ sung nút xóa nhanh `(x)` khi có dữ liệu cho toàn bộ ô nhập liệu: Ô Tìm kiếm trên toolbar, cột `Lý do/Mô tả` khi sửa hàng loạt trên bảng, ô `Tìm số phòng...` trong dropdown chọn phòng, ô `Ghi chú` (textarea) trong Modal Khóa phòng, và các ô ngày tháng qua `RoomInfoDatePicker`.

  - Chuẩn hóa Modal khóa nhiều phòng: Bỏ nền xám chuyển sang nền trắng, hiển thị danh sách phòng phân cách bằng dấu phẩy khi chọn nhiều phòng, lược bỏ nút "Đóng" ở footer modal theo chuẩn FE Design System.

  - Hoàn toàn độc lập trong [LockRoomPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/LockRoomPage.vue), không ảnh hưởng bất kỳ màn hình nào khác. Frontend build đạt 100%.



- 2026-10-08: Chuẩn hóa Modal Thanh toán trước ([PrepaymentModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/PrepaymentModal.vue)) và Modal Thanh toán ([PaymentModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/PaymentModal.vue)) ở Checkout:

  - Khắc phục ô Ngày và Giờ bị che khuất trong Thanh toán trước: Tái cấu trúc grid cụm nhập liệu thành tỷ lệ `col-span-7 / col-span-5` và phân bổ `grid-cols-[85px_155px_1fr_85px] items-start` cho Ca, Giờ, Ngày, Tiền tệ. Đảm bảo hiển thị trọn vẹn cả text giờ (12h AM/PM như `07:21 PM` và 24h), không bị cắt chữ hay đè icon đồng hồ/nút xóa, ngày hiển thị cân đối đẹp mắt, ô Ca và Tiền tệ chuẩn 85px.

  - Căn giữa các cột trong bảng Thanh toán: Canh giữa (`text-center`) toàn bộ tiêu đề cột (`th`) và dữ liệu các cột Phương thức thanh toán, Tài khoản ngân hàng, Tiền tệ, Tổng tiền (`tabular-nums font-bold`) và Thao tác.

  - Bảng danh sách thanh toán trước: Đồng bộ canh giữa tiêu đề và cell Ngày, Giờ, HTTT.

  - Bảo toàn 100% logic API, schema CSDL và các tính năng liên quan. Frontend build thành công.



- 2026-10-08: Hoàn thành chuẩn hóa Danh sách công việc ([ShiftWorkPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/ShiftWorkPage.vue)) theo Dòng 48 & 49 Sheet FIX FE:

  - Canh giữa đồng bộ tiêu đề cột (`th`) của toàn bộ 6 tab, chuyển font size < 12px lên chuẩn Roboto 12px (`text-xs`), giá trị các cột là chữ thường (`regular`).

  - Ô ngày trên toolbar: Hỗ trợ gõ tay tự động format chuẩn `dd/mm/yy` (nhận diện 6/8 số), bổ sung nút xóa nhanh `(x)` khi có giá trị, giữ nguyên popup lịch và nút sao chép ngày.

  - Thanh header nhóm Booking theo layout Dòng 49: `[-] Booking {code} {name} {arrival}~{departure} _ Room Night: {rn} _ Phòng: {rooms}`, phần ghi chú có `| Ghi chú:` hỗ trợ xuống hàng tự nhiên (`whitespace-pre-wrap break-words`), cột phải hiển thị tiền dịch vụ/đặt cọc/tổng tiền có dấu phẩy.

  - Double-click cột Mã Đăng ký: Tự động điều hướng và mở chi tiết booking tại tab Tạo đăng ký ([CreateRegistrationPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue)).

  - Tab Đăng ký chờ xác nhận: Đổi nút Lưu ghi chú sang màu xanh ngọc tươi sáng rõ nét `bg-emerald-500 hover:bg-emerald-600 text-white shadow` khi kích hoạt chỉnh sửa; nút Bút chì màu xanh `bg-sky-500`.

  - Không thay đổi logic API, schema hay các module khác. Frontend production build đạt (4.42s).



- 2026-10-08: Modal Thanh toán trước đã tách nút xóa khỏi icon dropdown; bổ sung xóa nhanh cho Phòng/Ca/Giờ, chia đều Ca/Giờ/Ngày/Tiền tệ và đồng bộ font ngày Roboto 12px regular. Không đổi API/payload/logic thanh toán. Frontend production build đạt.

- 2026-10-08: Đã sửa lỗi Tập hợp dịch vụ báo thiếu chi tiết khi chọn bill Checkout không có mirror. API cho phép chuyển bill trực tiếp hợp lệ và tạo mirror đã post tại phòng nhận; audit bill dương/âm và chi tiết bill giữ nguyên.

- 2026-10-08: Tập hợp dịch vụ Checkout đã đọc được bill cùng Booking không có mirror `booking_room_services` bằng owner `ServiceBill` hiện tại/legacy; giữ loại bill của phòng nhận và các trạng thái không hợp lệ. Không thay schema/import.

- 2026-10-08: Các trường ngày thuộc Checkout hiển thị `dd/mm/yyyy` và tự định dạng chuỗi 8 số `ddmmyyyy`; API tiếp tục nhận `YYYY-MM-DD`. Bổ sung nút `x` cho các ô Mô tả/Ghi chú có giá trị trong các form dịch vụ Checkout. Các màn hình ngoài Checkout không đổi định dạng ngày. Frontend build đạt.

- 2026-10-08: Toàn bộ màn Trả phòng và các modal thao tác liên quan đã ép font Roboto và loại bỏ cỡ chữ dưới 12px; bảng Booking/phòng, dịch vụ, thanh toán, thông tin khách/Folio và bộ lọc đều dùng tối thiểu 12px. Không đổi logic/API/payload. Frontend production build đạt.

- 2026-10-08: Hoàn thành chuẩn hóa FE Checkout theo Sheet FIX FE dòng 38–47: thanh chức năng theo theme; dòng Booking/phòng được chọn nền xanh chữ trắng; kết quả tìm kiếm tách vùng chọn; tổng tiền dùng `#155DFC`; đồng bộ các modal dịch vụ/thanh toán về Roboto 12px, header theme, trường bắt buộc, nút chuẩn, `Esc`, ngày `dd/mm/yy` nhận 8 số và số tiền có dấu phẩy. Giữ nguyên API, payload, schema, mapping legacy và logic nghiệp vụ. Frontend production build đạt.

- 2026-10-08: Đồng bộ toàn diện Font chữ, Cỡ chữ (>= 12px Roboto), Form/Modal và Nút bấm theo FE Design System cho 3 phân hệ: Danh sách phòng đến/đi/ở ([CheckInPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CheckInPage.vue)), Khóa phòng OOO/OOS ([LockRoomPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/LockRoomPage.vue)), Công suất & Thống kê ([RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue) & [AvailableRoomsPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/AvailableRoomsPage.vue)):

  - [CheckInPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CheckInPage.vue): Chuẩn hóa nút "Nhận phòng", "Hóa đơn" (`.btn-pms-primary`), "Hủy nhận phòng" (`.btn-pms-danger`); Modal Xác nhận Hủy nhận phòng bo góc `rounded-xl`, header đồng bộ theme `var(--pms-custom-theme)`, hỗ trợ phím `Esc` để đóng nhanh (cleanup khi unmount); loại bỏ toàn bộ font < 12px (`text-[10px]` -> `text-xs`).

  - [LockRoomPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/LockRoomPage.vue): Chuẩn hóa nút Sửa/Hủy (`.btn-pms-secondary`), Lưu (`.btn-pms-primary`), Mở khóa / Khóa phòng OOS/OOO (`h-8 text-xs font-semibold`); Modal Thêm/Sửa khóa phòng bo góc `rounded-xl overflow-hidden`, header theme `var(--pms-custom-theme)`, trường bắt buộc "Ghi chú *" nền `#FFF8DB` viền `#F1DD8A`, hỗ trợ phím `Esc` đóng modal; dropdown chọn phòng và lịch sử khóa chuẩn hóa nhãn `text-xs font-semibold text-[#000000D9]`, xóa bỏ toàn bộ font < 12px (`text-[9px]`, `text-[10px]`, `text-[11px]`).

  - [RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue) & [AvailableRoomsPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/AvailableRoomsPage.vue):

    - Modal Thống kê (`showStatsModal`): Bo góc `rounded-xl`, header theme `var(--pms-custom-theme)`, nút đóng SVG title "Đóng (Esc)", hỗ trợ phím `Esc`.

    - Modal Khóa phòng (`showRoomLockModal`): Bo góc `rounded-xl overflow-hidden`, header theme `var(--pms-custom-theme)`, phím `Esc` đóng modal linh hoạt (kể cả khi con trỏ đang ở ô nhập), trường bắt buộc Kết thúc & Ghi chú nền `#FFF8DB` viền `#F1DD8A`, nút Đóng (`.btn-pms-close`) và Khóa phòng (`.btn-pms-primary`).

    - AvailableRoomsPage: Nâng toàn bộ header `th` từ `text-[10px]` lên `text-xs font-semibold`, nút mở rộng `text-[11px]` lên `text-xs`, tỷ lệ công suất dòng 9 lên `text-xs font-semibold`.

  - Bảo toàn 100% logic: Giữ nguyên toàn bộ logic nghiệp vụ, tính toán, API và CSDL. Frontend build `npm run build` thành công 100% (5.56s, 0 lỗi).

- 2026-10-08: Sửa nét gạch chân số phòng (Dòng 20) và Bỏ gạch chéo số 0 cột NL/TE/EB (Dòng 21 Sheet FIX FE):

  - Dòng 20 - Sơ đồ phòng ([RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue)): Chỉnh nét gạch chân số phòng cho "Phòng có ngày đến ngày mai" từ nét dày `font-black decoration-2` sang nét mảnh `decoration-1 underline-offset-[2px]` ở cả chế độ xem dạng thẻ và xem chi tiết theo tọa độ.

  - Dòng 21 - Danh sách phòng đến/đi/ở ([CheckInPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CheckInPage.vue)):

    - Bỏ `font-mono` ở cột NL/TE/EB, chuyển sang Roboto `tabular-nums text-xs text-[#000000D9]` (dòng cha `font-semibold`, dòng con `font-normal`) khắc phục triệt để lỗi số 0 bị gạch chéo (`Ø`) thành số 0 tròn bình thường `8/0/0`, `2/0/0`.

    - Đồng bộ các cột số tiền sang `tabular-nums text-right text-xs text-[#000000D9]`.

    - Tiêu đề bảng (`th`), tiêu đề nhóm (`h2`), badge đếm phòng và ghi chú phòng đồng bộ chuẩn FE Design System (`text-xs font-semibold`/`font-normal` `#000000D9`, loại bỏ toàn bộ cỡ chữ `text-[11px]`).

  - Bảo toàn 100% logic: Toàn bộ nghiệp vụ phòng, tài chính và API giữ nguyên. Frontend build `npm run build` thành công 100% (6.70s, 0 lỗi).

- 2026-10-08: Sửa Popover Cài đặt hiển thị trên màn hình laptop và màn hình lớn tại Sơ đồ phòng ([RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue)) (Dòng 7 Sheet FIX FE):

  - Màn hình lớn hiển thị trọn vẹn không thanh cuộn: Thêm media query `@media (min-height: 650px)` (`max-height: none !important;`, `overflow-y: visible !important; padding-right: 0 !important;`) và tối ưu khoảng cách dọc (cao ~500px), giúp popover hiển thị 100% trọn vẹn tất cả nội dung trên màn hình lớn mà không xuất hiện thanh cuộn.

  - Khắc phục tràn chân trang trên màn hình laptop nhỏ: Trên màn hình có chiều cao hạn chế (< 650px), container tự động áp dụng `max-h-[calc(100vh-5.5rem)]` và cuộn nội bộ bằng `scrollbar-thin` (4px).

  - Tách bố cục popover thành 3 phần độc lập: Header cố định (`shrink-0`), Body (`settings-popover-body`), và Footer cố định (`shrink-0`). Hai nút "Mặc định" và "Lưu" luôn ghim cố định ở đáy popover.

  - Đồng bộ FE Design System: Nút Lưu chuẩn `.btn-pms-primary` chiều cao 32px (`h-8`), cỡ chữ nội dung popover chuẩn 12px `text-xs` (loại bỏ hoàn toàn cỡ chữ `text-[11px]`).

  - Hỗ trợ phím tắt Esc & Khóa phím tắt số: Bổ sung xử lý phím `Esc` đóng nhanh popover cài đặt; đồng thời khóa phím tắt số 1, 2, 3 đổi trạng thái phòng ở nền khi popover đang mở.

  - Bảo toàn 100% logic: Toàn bộ lưu/khôi phục cài đặt và các tính năng khác trên sơ đồ phòng không bị ảnh hưởng. Frontend build `npm run build` thành công 100% (7.78s, 0 lỗi).

- 2026-10-07: Chuẩn hóa Modal Đặt phòng nhanh và Modal Khóa phòng tại Kế hoạch phòng ([RoomPlanPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomPlanPage.vue)):

  - Modal Đặt phòng nhanh: Bo góc `rounded-xl overflow-hidden`, header đồng bộ theme hệ thống `:style="{ background: 'var(--pms-custom-theme, #006bdb)', color: 'var(--pms-custom-theme-text, #ffffff)' }"` bo góc `rounded-t-xl`, các trường bắt buộc (Market Segment, Source Code, Booking name, Tình trạng đăng ký) có dấu `*` đỏ, ô Booking name nền vàng viền vàng nhạt `#FFF8DB`/`#F1DD8A`, footer `rounded-b-xl` và bỏ nút Đóng (chỉ giữ nút Lưu `.btn-pms-primary`, thoát qua nút 'x' header).

  - Modal Khóa phòng: Bo góc `rounded-xl overflow-hidden`, header theo theme hệ thống bo góc `rounded-t-xl`, footer `rounded-b-xl` và bỏ nút Đóng (chỉ giữ nút Lưu `.btn-pms-primary`).

  - Hỗ trợ di chuyển (Drag & Drop): Cả Modal Đặt phòng nhanh và Modal Khóa phòng đều hỗ trợ kéo thả trên header bằng chuột (`cursor-move`, tính toán tọa độ theo `requestAnimationFrame`, giới hạn trong khung nhìn màn hình, giải phóng event listener khi unmount). Đồng thời bổ sung kéo thả cho Modal Thông báo booking ([BookingNotificationsModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/BookingNotificationsModal.vue)).

  - Quy chuẩn phím tắt Esc: Đã bổ sung quy chuẩn toàn hệ thống vào [.codex/docs/frontend_design_system/README.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/frontend_design_system/README.md), [AGENTS.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/AGENTS.md) và [.agents/AGENTS.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.agents/AGENTS.md) yêu cầu mọi modal/form bắt buộc hỗ trợ phím `Esc` để đóng nhanh và có thể lược bỏ nút Đóng ở footer. Đồng thời đã triển khai xử lý phím `Esc` trên RoomPlanPage.vue, BookingNotificationsModal.vue và GuestDetailModal.vue.

  - Bảo toàn 100% logic nghiệp vụ: `saveQuickBooking`, `saveLockRoom`, drag-drop vị trí modal và toàn bộ API liên quan không thay đổi. Frontend build `npm run build` thành công 100% (3.96s, 0 lỗi).

- 2026-10-07: Quét và chuẩn hóa toàn bộ form/modal thuộc module Tạo đăng ký ([CreateRegistrationPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue) & các modal con trong `reservation/components/`):

  - Chuẩn hóa bo góc theo FE Design System: Modal bo góc `rounded-xl` (12px), `overflow-hidden`, header `rounded-t-xl`, footer `rounded-b-xl`. Các card/hộp nội dung bên trong đưa về `rounded-lg` (8px).

  - Khắc phục triệt để lỗi góc chưa bo nhọn ở header/footer tại [DepositModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/DepositModal.vue) (Ảnh 1 người dùng phản ánh) và đồng bộ cho toàn bộ 16 modal còn lại: QuickAssignModal, CancelReasonModal, CopyModal, QuickUpdateModal, UpgradeModal, GuestInfoModal, GuestDetailModal, AvailabilityDetailModal, BookingNotificationsModal, ServicesModal, DeleteServiceModal, ExtraBedModal, ChildBreakfastModal, SpecialRequestsModal, ChargeNoshowModal, SystemSearchModal và modal chính CreateRegistrationPage.

  - Đồng bộ màu header ăn theo màu theme hệ thống `topbarThemeBg` và các nút chuẩn `.btn-pms-*`. Frontend build `npm run build` thành công 100% (4.91s, 0 lỗi).

- 2026-10-07: Bỏ nút Đóng ở footer và bỏ text "ctrl+s" ở nút Lưu trong form Thông tin khách ([GuestDetailModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/GuestDetailModal.vue)). Frontend build `npm run build` thành công 100% (4.40s, 0 lỗi).

- 2026-10-07: Đồng bộ toàn diện Modal Nhân bản ([CopyModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/CopyModal.vue)), Modal Thông báo booking ([BookingNotificationsModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/BookingNotificationsModal.vue)) và Dropdown Cột hiển thị ([CreateRegistrationPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue)) theo FE Design System:

  - CopyModal: Header theo màu theme hệ thống `topbarThemeBg`, thay 2 ô date native sang `SingleDatePicker` (`dd/mm/yy`), nút Đóng (`.btn-pms-close`), nút Xác nhận (`.btn-pms-primary`), bo góc `rounded-xl`.

  - BookingNotificationsModal: Header theo `topbarThemeBg`, ngày bắt đầu/kết thúc dùng `SingleDatePicker` (`dd/mm/yy`), format ngày hiển thị `dd/mm/yy`, chuẩn hóa nút footer sang `.btn-pms-primary` (Thêm, Lưu), `.btn-pms-secondary` (Sửa), `.btn-pms-danger` (Xóa), `.btn-pms-close` (Đóng).

  - Dropdown Cột hiển thị: Cỡ chữ 12px `text-xs font-normal text-[#000000D9]`, sửa lỗi các dòng dưới cùng bị cắt chân (`pb-3.5`, `max-h-72`), thêm backdrop click-outside để đóng dropdown tự nhiên khi click ra ngoài.

  - Frontend production build: `npm run build` thành công 100% (7.84s, 0 lỗi); không đổi backend, API hay CSDL.

- 2026-10-07: Sửa triệt để Click Icon Lịch (GuestInfoModal) & Đồng bộ toàn diện Thẻ thông tin khách (GuestDetailModal).

- 2026-10-07: Chuẩn hóa toàn diện Dòng 30 (Thêm dịch vụ bổ sung - ServicesModal.vue), Sửa lỗi ô ngày tháng & Nút x (GuestInfoModal.vue, SingleDatePicker.vue), và Sửa tràn Sidebar màn hình nhỏ (CreateRegistrationPage.css):

  - Ảnh 1: Fix tràn chân trang Sidebar Chức năng (`.dock`) trên màn hình laptop 14 inch bằng `max-height: calc(100vh - 165px)` và media queries `@media (max-height: 820px)` / `@media (max-height: 720px)`.

  - Ảnh 2: Thống nhất chuẩn ngày tháng hệ thống hiển thị dạng `dd/mm/yy`; giải quyết triệt để lỗi nút `x` dính sát text trong modal thông tin khách; cập nhật SingleDatePicker và các trang hiển thị ngày.

  - Dòng 30 ([ServicesModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/ServicesModal.vue)):

    - Đồng bộ màu thanh tiêu đề header với màu theme hệ thống (`topbarThemeBg`), nút đóng hover bg-white/10 text trắng.

    - Cột Dịch vụ bên trái: Ẩn hoàn toàn mã dịch vụ và đơn giá, chỉ hiển thị tên dịch vụ `svc.name`.

    - Cột Ngày: Khắc phục lỗi lệch múi giờ trong `getStayDates`, chuẩn hóa định dạng ngày có số 0 đứng trước (`01`, `02`,...).

    - Cột FIT/GIT: Đổi nhãn `FIT` thành `Phòng`, `GIT` thành `Master`; switch trượt trực quan và click trực tiếp vào nhãn.

    - Cột Bảng chi tiết: Căn chỉnh font Roboto, 12px (`text-xs`), màu `#000000D9`, ô nhập số lượng & đơn giá chuẩn.

    - Footer: Nút Đóng dùng `.btn-pms-close`, nút Lưu dùng `.btn-pms-primary`, hiển thị tổng tiền có dấu phẩy phân cách.

  - Kiểm thử: Frontend production build `npm run build` thành công 100% (5.84s, 0 lỗi); không đổi backend, API hay CSDL; 0 ảnh hưởng các module khác.

- 2026-10-07: Chuẩn hóa giao diện & nghiệp vụ màn hình Đăng ký và các Modal liên quan (Sheet FIX FE - Dòng 20 đến Dòng 29) cùng 4 quy tắc FE toàn hệ thống:

  - Bổ sung 4 quy tắc toàn hệ thống vào [.codex/docs/frontend_design_system/README.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/frontend_design_system/README.md), [AGENTS.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/AGENTS.md) và [.agents/AGENTS.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.agents/AGENTS.md): Header modal/form ăn theo màu hệ thống `topbarThemeBg`; chuẩn ngày tháng `dd/mm/yyyy` (hoặc `dd/mm/yy`); số phân cách dấu phẩy hàng nghìn (`100,000`); mức bo tròn đồng nhất (`rounded-xl` modal, `rounded-lg` card/box).

  - Dòng 20 - 25 ([CreateRegistrationPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue) & [CreateRegistrationPage.css](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.css)):

    - Dòng 20: Trường bắt buộc Tên đăng ký, Tình trạng đăng ký, Công ty áp dụng nền `#FFF8DB`, viền `#F1DD8A`, focus ring amber.

    - Dòng 21: Bỏ tiền tố `-- --` trong options; đổi placeholder option thành nhãn gọn (`Công ty`, `Phương thức thanh toán`, `Thị trường`, `Nguồn khách`, `Người bán`, `Người đặt phòng`), hiển thị xám `#A8B0BF` khi chưa chọn.

    - Dòng 21 & 22: Nút Thêm cọc dùng `.btn-pms-primary` h-7; xóa text "Chưa có khoản đặt cọc đang hiệu lực."; số tiền cọc Roboto font-semibold text-[#000000D9] có dấu phẩy; thu gọn chiều cao bảng cọc; xóa placeholder ô Ghi chú thành `""`, tăng chiều cao textarea lên `min-h-[135px]`.

    - Dòng 23: Giờ đến, Giờ đi cắt `HH:mm:ss` còn `HH:mm`; Mã giá phòng, Tăng giảm giá chưa chọn/nhập hiển thị regular `#A8B0BF`; hỗ trợ sort client-side Ngày đến, Ngày đi, Số phòng kèm icon sort trên thẻ `th` (đồng bộ cả Mode A và Mode B nested).

    - Dòng 24: Switch Ăn sáng & Ở theo giờ trạng thái OFF chuyển thành `w-8 h-4 bg-slate-300 border border-slate-400/80` nổi bật rõ nét.

    - Dòng 25: Sidebar Chức năng (`.dock`) thêm media query `@media (max-height: 820px)` thu gọn items 28px tránh khuất nút trên laptop 14 inch.

  - Dòng 26 ([QuickUpdateModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/QuickUpdateModal.vue)): Header sync `topbarThemeBg`, đổi tiêu đề thành `Cập nhật`; bỏ nút "Hủy bỏ", nút Lưu dùng `.btn-pms-primary`; xóa toàn bộ placeholder "Không đổi", "Để trống nếu không đổi".

  - Dòng 27 ([UpgradeModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/UpgradeModal.vue)): Header sync `topbarThemeBg`; bỏ nút "Đóng", nút Lưu dùng `.btn-pms-primary`; Loại phòng, Dạng phòng áp dụng style bắt buộc `bg-[#FFF8DB] border-[#F1DD8A] *`.

  - Dòng 28 & 29 ([GuestInfoModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/GuestInfoModal.vue)): Header sync `topbarThemeBg`, các nút đồng bộ `.btn-pms-*`; phòng chưa gán hiển thị `Phòng: (G0000001)`; sticky cố định cột/nhóm tình trạng khi cuộn ngang; badge nhóm hiển thị chuẩn màu theo tình trạng Đăng ký (xanh lá) / Đang ở (xanh biển); bỏ nút "Đóng" footer; thêm date picker mở lịch và nút xóa nhanh `(x)` cho ngày tháng; xóa option "Loại" làm data và thêm nút xóa nhanh `(x)` cho tất cả dropdown.

  - Kiểm thử: Frontend build `npm run build` thành công 100% (5.00s, 0 lỗi); không thay đổi backend, API, CSDL; bảo toàn 100% nghiệp vụ.

- 2026-10-07: Chuẩn hóa giao diện & nghiệp vụ modal Đặt Cọc (Sheet FIX FE - Dòng 19) trên [DepositModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/DepositModal.vue):

  - Áp dụng điểm nhấn trường bắt buộc vàng nhạt (nền `#FFF8DB`, viền `#F1DD8A`, focus ring `#eab308`) cho 4 trường: Số tiền, Phương thức đặt cọc, Mô tả và Ngày; bổ sung hoa thị đỏ `*` cho trường Mô tả.

  - Củng cố kiểm tra chặn lưu/thêm trong `addDeposit` và `saveDeposit` khi thiếu bất kỳ trường nào trong 4 trường bắt buộc (`amount > 0`, `paymentMethodId`, `note.trim()`, `date`).

  - Đồng bộ font Roboto, kích thước chữ 12px (`text-xs`), tiêu đề/label `semi-bold` `#000000D9`, dữ liệu `font-normal` `#000000D9`.

  - Chuyển ô Phòng về nền trắng viền xám tiêu chuẩn; áp dụng màu xám placeholder `#A8B0BF` cho trạng thái chưa chọn ở ô Tài khoản ngân hàng và ô Phòng. Ẩn nút slider thừa.

  - Frontend production build đạt 100% (6.60s, 0 lỗi); không đổi backend, API hay CSDL; 0 ảnh hưởng các module khác.

- 2026-10-07: Ban hành tài liệu quy chuẩn thiết kế FE toàn hệ thống tại [.codex/docs/frontend_design_system/README.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/frontend_design_system/README.md) và tích hợp quy tắc bắt buộc vào [AGENTS.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/AGENTS.md) & [.agents/AGENTS.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.agents/AGENTS.md):

  - Mọi phiên làm việc khi tạo trang mới, form mới, modal mới hoặc sửa bất kỳ UI nào đều phải đọc và tuân thủ: font Roboto; kích thước nội dung thống nhất 12px (`text-xs`); tiêu đề/nhãn/tổng `semi-bold` (600) `#000000D9`; trường bắt buộc nền vàng `#FFF8DB` viền `#F1DD8A`; hệ thống nút chức năng `.btn-pms-*` (Lưu `.btn-pms-primary`, Đóng `.btn-pms-close` nền xanh chữ trắng theo Dòng 16, Xóa `.btn-pms-danger`, Công cụ `.btn-pms-secondary`); chiều cao toolbar đồng bộ 32px (`h-8`).

- 2026-10-07: Hoàn thành chuẩn hóa UI/UX Kế hoạch phòng & Đồng bộ 12px toàn diện (Sheet FIX FE - Dòng 1, 4, 15 đến 18) trên [RoomPlanPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomPlanPage.vue):

  - Dòng 1: Đồng bộ 100% kích thước chữ toàn phân hệ về chuẩn 12px (`text-xs`), loại bỏ hoàn toàn các cỡ chữ nhỏ cũ (8px, 9px, 10px, 11px). Áp dụng đồng nhất trên Top bar (khoảng ngày, switches, legends), Header cột ngày (`day.dow`, `day.dateStr`), Cột phòng bên trái (group, loại phòng, số phòng), Booking bars (`text-xs font-normal`), Chân bảng thống kê OCC/AV/OOO (tiêu đề/tổng semi-bold 12px, số liệu ngày regular 12px), Tooltip hover thông tin phòng (12px, hỗ trợ `whitespace-pre-wrap` xuống hàng ghi chú), Drawer Bộ lọc và Drawer Danh sách chờ.

  - Dòng 4 & Dòng 17: Đồng bộ toàn bộ các nút chức năng về chuẩn Design System hệ thống. Nút Lưu sử dụng `.btn-pms-primary` (nền xanh, icon đĩa mềm, chữ trắng 12px); Nút Đóng sử dụng `.btn-pms-close` (nền xanh, icon dấu X, chữ trắng 12px); chuẩn hóa chiều cao các nút toolbar về 32px (`h-8`); áp dụng nền vàng nhạt `#FFF8DB` viền `#F1DD8A` cho trường bắt buộc Note trong modal Lock Room OOO/OOS.

  - Dòng 15, 16, 17, 18: Bảo toàn toàn bộ các quy chuẩn đã hoàn thành (line màu tình trạng đăng ký, phòng đã checkout, lề `pl-1` hiển thị >= 6 ký tự, tooltip chi tiết, trường bắt buộc Tạo booking nhanh).

  - 0 ảnh hưởng đến backend, API, CSDL hay các màn hình khác; frontend production build đạt 100% (6.68s, 0 lỗi).

- 2026-10-07: Sửa hai cảnh báo Vue tại Buồng phòng → Tìm kiếm hóa đơn: tab có một root để transition hoạt động và `initialRoomId` chỉ truyền vào tab Thêm dịch vụ. Không đổi API hoặc nghiệp vụ.

- 2026-10-07: Rà soát các control có dấu `*` trên frontend; bổ sung khai báo `required` và chặn lưu khi thiếu dữ liệu ở các form còn thiếu kiểm tra. Trường bắt buộc được tự động tô vàng nhạt, kể cả modal/tab render động; tham số báo cáo động theo `parameter.required`. Không đổi API, database hoặc import legacy. Frontend production build đạt.

- 2026-10-06: Triển khai Dòng 1 (Sheet FIX FE) Thống nhất Design System toàn hệ thống frontend trên [index.html](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/index.html) và [style.css](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/style.css): Toàn bộ chữ chuyển sang font Roboto (Google Fonts 300..700); tiêu đề, label trên ô nhập, tiêu đề card, tab, modal và số tổng dùng font semi-bold (600) màu #000000D9; nội dung trong ô và bảng dùng font regular màu #000000D9; ô chưa nhập (placeholder, select rỗng) màu xám nhạt #A8B0BF; các trường bắt buộc có điểm nhấn vàng nhạt nền #FFF8DB, viền #F1DD8A (hỗ trợ .field-required, .input-required, input[required], select[required]); kích thước nội dung chữ đồng nhất 12px; bảo toàn bộ override dark mode. Frontend build đạt 100% (5.43s).

- 2026-10-06: Hoàn thành chuẩn hóa giao diện & nghiệp vụ màn hình Phòng Trống (Sheet FIX FE - Dòng 8 đến 14) trên [AvailableRoomsPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/AvailableRoomsPage.vue) và [AvailabilityDetailModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/AvailabilityDetailModal.vue): Giai đoạn xem mặc định theo ngày hệ thống đến +29 ngày và không lưu localStorage (Dòng 8); mở rộng pop-down ẩn hiện cột hiển thị tên đầy đủ AV, OCC, ALM,... (Dòng 9); căn giữa tiêu đề Mã Loại & Loại phòng (Dòng 10); in đậm ô số lượng ngày dòng TỔNG (Dòng 11); tăng cỡ chữ tiêu đề THỐNG KÊ (Dòng 12); cố định 18 dòng thống kê, gộp 2 cột Tổng/Trống thành 1 ô căn giữa, số liệu đen, riêng Tổng số phòng chiếm dụng và Phòng trống màu đỏ, khắc phục đường kẻ ngang (Dòng 13); cỡ chữ 12px viền slate-300 và nút Đóng xanh chuẩn trong chi tiết phòng trống (Dòng 14). Frontend build đạt 100% (4.68s).

- 2026-10-05: Checkout đã nhận kéo nhóm dịch vụ từ phòng thả lên dòng Master; gọi API chuyển dịch vụ hiện hữu với phòng đích trống. Chỉ đổi vùng thả trong Checkout, không đổi API/schema/import và không mở kéo cọc lên Master.

- 2026-10-05: Checkout BF Master → phòng 105: điều kiện Master đã đối chiếu `RentalRoomId2`/`CustomerId2` trước khi hiện bill và cộng tổng; dòng dự phòng liên kết bill chuyển/hủy cũng bị loại. Chỉ sửa hiển thị Checkout và tài liệu; không đổi API, database hay import.

- 2026-10-05: Checkout kéo dịch vụ từ Master sang phòng: dòng Master `Tổng DV` chỉ cộng bill còn hiệu lực và hiện thuộc Master; fallback tiền phòng không cộng lại bill đã chuyển/hủy hoặc thuộc phòng. API quick-transfer và schema/import giữ nguyên. Frontend build đạt; chưa UAT browser với GAL2/phòng 106.

- 2026-10-05: Tối ưu popover Cài đặt hiển thị trên Sơ đồ phòng ([RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue)): Mở rộng chiều ngang từ `w-72` (288px) lên `w-[350px]`, thêm `whitespace-nowrap shrink-0 w-20` và chuẩn hóa dấu tiếng Việt ("Số phòng", "Loại phòng", "Tên khách", "Kích thước chữ") tránh gãy chữ thành 2 dòng. Thay thế giới hạn cố định `max-h-[min(82vh,560px)]` bằng `max-h-[calc(100vh-4.5rem)]` giúp hiển thị trọn vẹn toàn bộ nội dung từ tiêu đề tới hai nút Mặc định/Lưu mà không bị xuất hiện scrollbar khi màn hình đủ không gian; bảo lưu thanh cuộn khi màn hình thấp. Frontend build đạt 100% (4.92s).

- 2026-10-05: Triển khai Dòng 6 (Sheet FIX FE): Tinh gọn chiều cao thanh Top Metrics Bar & Toolbar trên Sơ đồ phòng ([RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue)). Giảm padding container từ `py-1.5 xl:py-2.5` xuống `py-1 xl:py-1.5`, giảm padding thẻ từ `px-4 py-2.5` xuống `px-3 py-1.5`, icon từ `w-8 h-8 rounded-lg` xuống `w-7 h-7 rounded-md` (svg `w-4 h-4`), chuẩn hóa nhóm nút List/Grid/Filter/Settings bên phải về chuẩn `h-8 w-8 rounded-lg` (32px). Giảm tổng chiều cao thanh bar từ ~74px xuống ~48px - 50px (tiết kiệm ~24px không gian dọc cho lưới tầng phòng), bảo toàn 100% logic lọc, zoom, modal và reactivity. Frontend production build đạt 100% (4.19s).

- 2026-10-05: Sửa lỗi HTTP 500 TypeError trong [GeneralSearchController.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Http/Controllers/Api/GeneralSearchController.php): bỏ type-hint cứng `Builder $rooms` trong eager loading closure `'bookingRooms' => fn ($rooms) => $rooms->stayOnly()` (do quan hệ `bookingRooms()` trả về instance `HasMany`, dẫn tới fatal `TypeError` trong PHP 8+). Kiểm thử trực tiếp `tab=booking`, `tab=room`, `tab=guest` đều trả về HTTP 200 thành công.

- 2026-10-05: Triển khai Dòng 4 & Dòng 16 (Sheet FIX FE): Chuẩn hóa Button Design System đồng bộ giao diện toàn bộ các nút chức năng (Action Buttons) trên tất cả các màn hình (Lễ tân, Đặt phòng, Buồng phòng, Báo cáo, Cài đặt). Xây dựng bộ class tiện ích `.btn-pms-primary` (#0088ff/hover #0077e6), `.btn-pms-close` (#0088ff icon X theo Dòng 16), `.btn-pms-danger` (#dc2626), `.btn-pms-secondary` (bg-white border-slate-300), `.btn-pms-dark` trong [style.css](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/style.css). Khắc phục toàn bộ các nút bất đồng bộ tiêu biểu được khoanh đỏ trong ảnh Dòng 4: nút Áp dụng [DateRangePicker.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/components/DateRangePicker.vue), nút Xuất excel [AvailableRoomsPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/AvailableRoomsPage.vue), header buttons [BookingDetailModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/components/BookingDetailModal.vue), footer modal [LockRoomPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/LockRoomPage.vue), [DepositModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/DepositModal.vue) (đổi nút Xóa từ xanh sang đỏ, chuẩn hóa Lưu/Đóng), [CancelReasonModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/CancelReasonModal.vue), [CheckoutPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/CheckoutPage.vue), [GeneralSearchPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/GeneralSearchPage.vue), [RoomPlanPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomPlanPage.vue) và thanh dock [CreateRegistrationPage.css](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.css). Bảo toàn 100% logic nghiệp vụ, `@click` handlers, reactivity và payload. Frontend production build đạt 100% (5.10s).

- 2026-10-05: Triển khai Dòng 3 (Sheet FIX FE): Responsive co giãn tự nhiên theo chiều rộng và chiều cao cho đa màn hình và laptop. Áp dụng kỹ thuật Container Isolation (`min-h-0`, `min-w-0`, `overflow-auto`, `clamp()`, `min()`) trên [MainLayout.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/layouts/MainLayout.vue), [BookingDetailModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/components/BookingDetailModal.vue) (Dòng 41), [RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue) (Dòng 6 & 7), [CreateRegistrationPage.css](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.css) (Dòng 24), [CheckoutPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/CheckoutPage.vue), [PaymentModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/components/PaymentModal.vue) và [style.css](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/style.css). Header, subnav bar và metrics bar co giãn linh hoạt ở màn hình chiều cao thấp (`@media (max-height: 768px/820px)`), modal Booking Detail và Payment Modal tự động giới hạn chiều cao và cuộn nội bộ tránh khuất chân trang. Không đổi API hay schema CSDL. Frontend production build đạt 100% (7.43s).

- 2026-10-02: Kế hoạch phòng ([RoomPlanPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomPlanPage.vue)): Nhãn booking bị cắt trượt theo đúng `62px` mỗi ngày qua `pastDaysOffset`, không còn lấy tỉ lệ từ phần thanh đang nhìn thấy; bù 11px cho `pl-2.5` và viền trái bị bỏ khi cắt. Booking không bị cắt, nhãn khóa phòng và hình học thanh giữ nguyên. Frontend build đạt.

- 2026-10-02: Triển khai Dòng 272 Kế hoạch phòng (RoomPlanPage.vue) theo Phương án 1 (cắt tự nhiên theo timeline như hệ thống cũ): Đối với các booking hoặc phòng khóa phát sinh và nhận phòng trước ngày bắt đầu xem, thanh booking hiển thị cắt ngang phẳng ở biên trái (không bo góc, không viền trái, `leftRatio = 0`), container nhãn trượt tự nhiên theo timeline quá khứ với `marginLeft: calc(-pastDaysOffset * (100% / span))` và `overflow-hidden` để các chữ thuộc ngày quá khứ bị ẩn ra ngoài và chỉ hiển thị phần chữ rơi vào khoảng ngày đang xem (như hệ thống cũ). Vạch xanh lá (Phòng đến) chỉ hiển thị khi ngày check-in nằm trong khoảng xem (`v-if="bk.isCheckInVisible"`). Các booking check-in từ ngày xem giữ nguyên bo tròn trái, viền trái và vạch đến xanh. Ẩn resize handle trái/phải khi vượt ngoài khoảng nhìn thấy. Unit test 6/6 đạt, frontend build đạt 100%. Không đổi schema hay backend.

- 2026-10-02: Triển khai Dòng 317 Booking - Truyền màn hình hóa đơn cho booking đã check-out: khi đứng ở màn hình Đăng ký ([CreateRegistrationPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue)) bấm "Hóa đơn" trên booking tình trạng 2 (`status = 2` hoặc toàn bộ phòng đã checkout), tự động truyền thêm `register: 'old'`. Tại [CheckoutPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/CheckoutPage.vue), đồng bộ `registerFilter` từ query route, tự động tắt lọc ngày đi khi mở theo bookingCode, và bổ sung fallback tự nhận diện booking đã checkout qua API để tự động chuyển sang tab "Đăng ký cũ" và chọn chính xác booking cùng phòng cần xem. Đồng bộ tương tự tại [GeneralSearchPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/GeneralSearchPage.vue). Không thay đổi backend hay CSDL. E2E browser test và frontend build đạt 100%.

- 2026-10-02: Triển khai Dòng 312 Khóa phòng: chuẩn hóa tiêu đề hộp thoại xác nhận cảnh báo khi khóa phòng bị âm phòng từ 'Cảnh báo phòng âm' thành 'Cảnh báo' trên [LockRoomPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/LockRoomPage.vue), [RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue) và [RoomPlanPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomPlanPage.vue). Không đổi logic backend hay database schema. Test tự động Node.js 3/3 đạt, RoomLockTest 15/15 đạt, frontend build đạt 100%.

- 2026-10-02: Triển khai Dòng 309 (Booking / Hóa đơn / Kế hoạch phòng): Lưu và khôi phục trạng thái làm việc khi chuyển màn hình bằng sessionStorage. [CreateRegistrationPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue) giữ nguyên booking đang xem (`pms_last_active_booking_id`) thay vì tự nhảy sang booking mới nhất; [CheckoutPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/CheckoutPage.vue) giữ nguyên hóa đơn/booking/phòng/khách đang chọn (`pms_checkout_last_booking_id`, `pms_checkout_last_room_id`, `pms_checkout_last_guest_id`); [RoomPlanPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomPlanPage.vue) lưu và khôi phục vị trí cuộn scroll (`pms_roomplan_scroll_top`, `pms_roomplan_scroll_left`) và khoảng ngày xem (`pms_roomplan_start_date`, `pms_roomplan_end_date`). Không sửa đổi database/API backend, frontend build đạt 100%.

- 2026-10-02: Dòng 292 Chuyển phòng: API danh sách gộp trả toàn bộ `booking_rooms.status=1` gắn với phòng vật lý, loại trừ phòng ảo và sắp xếp số phòng tăng dần; phòng có ngày trả sớm vẫn hiển thị nhưng UI khóa chọn. API POST giữ nguyên kiểm tra điều kiện và transaction lưu khách/phòng/bill/dịch vụ. Không đổi schema/import. `RoomMoveTest` đạt 16/16 (94 assertions), frontend production build đạt; chưa UAT browser/dữ liệu branch.

- 2026-10-02: Triển khai Dòng 287 Sơ đồ phòng: áp dụng thông số `RoleUserAllowChangeRoomStatusAtReception` kiểm tra danh sách vai trò/quyền được phép đổi trạng thái phòng tại module Lễ tân (Frontdesk) trên Room Map (cả Grid mode và List mode). Cập nhật [RoomStatusPermissionService.php](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/RoomStatusPermissionService.php) tổng hợp đầy đủ vai trò user từ RBAC mới (`user_branch_positions` -> `PositionBranchRole`), `roles`, `job_title_code`/`job_title`/`department`, xử lý aliases nghiệp vụ và super admin bypass; fallback về `AllowChangeRoomStatusAtReception === '1'` khi rỗng. Cập nhật [RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue) lắng nghe `hotel-config-updated` realtime. Tạo tài khoản test `letan_test` (role: `fo_staff`, branch: `HKT1`-`HKT4`). Test suite `RoomStatusPermissionTest` đạt 7/7 (19 assertions), `RoomLockTest` đạt 15/15, frontend build đạt 100%. Không đổi schema DB runtime.

- 2026-10-02: Triển khai dòng 271/273 Room Plan. Cột ngày và thanh booking dùng khóa render ổn định để đổi khoảng ngày không tái sử dụng nhầm phần tử cho booking liền ngày; không sửa dữ liệu arrival/departure. Trong HK, chỉ cho tạo/mở khóa OOO/OOS; chặn các handler booking, kéo/resize, tách, hủy, gỡ phòng và khóa di chuyển. Bulk lock gửi `current_module=HK` để giữ đúng kiểm tra quyền hiện có; không sửa backend/schema hoặc quyền FO/Reservation. Chưa chạy build, test hoặc browser UAT.

- 2026-10-01: Triển khai Dòng 293 Sơ đồ phòng (RoomMapPage.vue): tooltip booking đổi sang nền trắng chữ đen, chống tràn viewport và định vị mũi tên chính xác theo offset; chữ dài tự động xuống dòng; bỏ khối tóm tắt loại phòng/giá được khoanh và thay bằng Yêu cầu đặc biệt (rose-600); giữ nguyên thông tin số phòng; bảo toàn 100% tooltip phòng khóa OOO/OOS; submenu Chuyển tình trạng phòng tự động lật sang trái khi sát mép phải màn hình để không bị khuất chức năng. Không sửa backend hay logic CSDL. Frontend production build đạt 100%.

- 2026-10-01: Triển khai Dòng 289 Khóa phòng: hai API mở khóa OOO/OOS ghi `vacant_dirty` vào `rooms.room_status_code` sau khi hết khóa hiệu lực hôm nay. Giữ nguyên quyền và vòng đời `room_locks`, không đổi schema/route/UI. PHP lint và diff-check đạt; chưa chạy feature test hoặc UAT UI/DB.

- 2026-10-01: Checkout Master dòng 290 đã hiển thị xác nhận **Có** trước khi gọi API và liệt kê số phòng/tên khách còn bill hoặc công nợ `AC` trong modal khi bị chặn. API giữ mã lỗi và điều kiện thanh toán hiện hành, thêm `data.unpaid_rooms`; không đổi schema. `CheckoutBusinessRulesTest` đạt 14/14 (69 assertions), frontend build và diff-check đạt. UAT HKT1 trên booking demo có bill phòng chưa thanh toán: modal liệt kê đúng phòng; DB booking và phòng vẫn In-House sau lần checkout bị chặn.

- 2026-10-01: Theo yêu cầu rollback, CheckoutPage đã khôi phục phần hiển thị bill về trạng thái trước khi khảo sát cách tính giá: panel dùng các giá trị Tax/ServiceCharge như trước, chi tiết bill chỉ còn `Giá` và `Số tiền`. Các quyền, luồng chuyển dịch vụ, thanh toán và những chỉnh sửa frontend có trước mốc này được giữ nguyên. Chưa UAT lại trình duyệt.

- 2026-10-01: Thêm rule `RuleUserModifyRateBillService` để giới hạn người được điều chỉnh giá bill dịch vụ Checkout. UI ẩn nút khi role không được cấp; API kiểm tra quyền khi cập nhật bill hiện có và xác minh bill thuộc đúng phòng. Migration thêm config nếu thiếu, mặc định rỗng/visible; chưa chạy migration trên các DB chi nhánh. PHP lint, frontend production build và `git diff --check` đạt; chưa chạy tests/UAT.

- 2026-09-30: Migration `2026_09_30_100000_add_master_transfer_role_allowlist_config` đã chạy trên HKT1–HKT4; tạo `Bill_TransBillPastDateToAnotherBK=0` và `RoleUserAllowTransBillPastDateToAnotherBK` rỗng khi key thiếu. Migration mới `2026_09_30_110000_add_checkout_314_315_316_configs` bổ sung ba role allowlists cho dòng 314/315/316, chỉ insert khi thiếu và mặc định rỗng; chưa chạy trên HKT1–HKT4. PHP lint đạt, chưa chạy tests.

- 2026-09-30: Sửa chuyển dịch vụ từ Master sang Booking khác: Checkout định tuyến qua `transferFolio`, backend xác thực owner Master, bill chưa thu/chỉnh sửa, trạng thái nguồn/đích và quyền bill ngày cũ; tạo bill dương, dòng âm đối trừ, chi tiết và mirror phòng đích khi có. Cùng Booking vẫn dùng quick-transfer, nguồn phòng giữ luồng cũ; không đổi schema. PHP lint, frontend build và `git diff --check` đạt; chưa chạy test hoặc UAT.

- 2026-09-30: Đã triển khai fix Checkout dòng 311/312/314/315/316: bảo toàn trạng thái Reservation khi thanh toán Master không có phòng đã checkout; hủy toàn settlement, hoàn DPR/AP về trạng thái chưa dùng, đảo các phương thức thu và mở lại bill; dùng đúng thuộc tính `ServiceBill.PaymentId` để gỡ mã thanh toán; áp dụng role gates riêng cho chuyển ngày cũ, post FO/HK sau checkout và điều chỉnh tiền phòng. Không đổi schema, API contract hoặc RBAC chung. PHP lint và frontend build đạt; chưa chạy test hoặc UAT.

- 2026-09-29: Sửa kéo dịch vụ từ phòng sang phòng: Checkout gửi `ServiceBill.Ma` qua `service_bill_ids`, chỉ gửi `service_ids` cho mirror `booking_room_services.id`; sửa khóa gộp lựa chọn để tránh trùng ID giữa hai bảng. Không đổi API hoặc logic sở hữu/thanh toán/đối trừ. Chưa chạy test/build hoặc UAT browser cho bản sửa này.

- 2026-09-29: Cho phép thanh toán folio ảo không có guest; giới hạn ngày lưu trú chỉ bỏ cho `is_service_only`/BookingRoom virtual, vẫn giữ ngày hệ thống và quyền ngày cũ. HKT1 Room `004` ID `184` đã bật `is_internal` sau khi xác minh liên kết hoạt động đều thuộc Booking service-only. `SalesInvoiceSettlementTest` 9/9 (65 assertions), `VirtualRoomFolioTest` 10/10 (69 assertions), frontend build đạt. Full suite: 437 passed, 24 failed, 2 errors, 3 skipped; các lỗi ngoài phạm vi không tăng. Chưa UAT browser hoặc thanh toán bill thật.

- 2026-09-29: Checkout tab Phòng ảo bổ sung danh sách trực tiếp từ Room master; lọc chỉ đọc, folio chỉ được tạo khi chọn phòng có tiền tố `0` và `is_internal=true`. API tạo idempotent, không nối bill cũ; thao tác lưu trú trên Booking service-only và đích chuyển cọc bị chặn. `VirtualRoomFolioTest` đạt 10/10 (69 assertions), PHP lint/frontend build/diff-check đạt. Full suite: 436 passed, 24 failed, 2 errors, 3 skipped; giữ nguyên số lỗi so với lượt baseline trước, không có test `VirtualRoomFolioTest` thất bại.

- 2026-09-29: Khắc phục “Phòng ảo” rỗng: DB local HKT1 có Room `001`/`002` internal nhưng không có BookingRoom; theo lựa chọn người dùng, migration khởi tạo hai folio service-only mới ở trạng thái Reservation, giá 0, ngày system `2026-08-30`–`2026-08-31`, không guest/bill/payment. Xác minh DB có đúng hai folio; `npm run build` đạt. Bộ lọc Checkout xóa context booking/phòng/dịch vụ cũ. Không sửa/import hóa đơn legacy; migration chưa chạy trên HKT2–HKT4, chưa UAT browser.

- 2026-09-29: Sửa lỗi modal Chuyển dịch vụ gửi `ServiceBill.Ma` vào `service_ids`: Checkout gửi bill IDs cùng mirror IDs khi có; API kiểm tra owner phòng nguồn và đủ chi tiết mirror, cho phép chuyển bill legacy không có mirror. Hỗ trợ cả bill hiện có `RentalRoomId2` sau khi chuyển khác Booking, không dựa nhầm `RegisterId1` gốc. 3 kiểm thử chuyển đạt (17 assertions), 4 kiểm thử hủy đạt (19 assertions), PHP lint, diff-check và frontend build đạt. Toàn bộ `BookingRoomServiceFolioTest`: 31/35 đạt; còn 4 lỗi FO/RM/HK tồn tại ở các ca post không tạo `booking_room_services`. Chưa UAT browser.

- 2026-09-29: Đã sửa hai lỗi Checkout: tab Phòng ảo hiện danh sách folio Reservation/Inhouse ngay sau khi lọc; hủy dịch vụ phòng gửi ServiceBill ID, xác thực owner hiện tại/legacy và chỉ hủy khi chọn đủ các dòng mirror. Bill legacy không có mirror được hỗ trợ; contract `service_ids` cũ và các chặn thanh toán/VAT/ngày cũ được giữ. 4 kiểm thử hủy tập trung đạt (19 assertions), PHP lint và frontend build đạt. Chưa UAT browser.

- 2026-09-29: Đã triển khai hỗ trợ folio/phòng ảo cho Checkout: migration thêm `bookings.is_service_only`, nới `booking_rooms.room_class_id` nullable với backfill bảo thủ; lọc lưu trú qua scope riêng; chặn checkout/check-in, RM/HK và Night Audit trên folio ảo; giữ nguyên FO service/payment APIs. Danh sách booking mặc định giữ nguyên; màn hình lưu trú truyền `stay_only=true`. Sửa Vue runtime error ở checkbox Master bằng `appliedCheckoutFilter`. Focused tests 20/20, frontend build và PHP lint đạt. Full suite 424 passed, 24 failed, 2 errors, 3 skipped. Chưa chạy migration trên DB khách sạn hoặc UAT browser/dữ liệu legacy.

- 2026-09-24: Đã triển khai các vấn đề Checkout dòng 226/227/229/230/231/232: giữ trạng thái booking/phòng sau thanh toán; chuẩn hóa marker `pack2/pack4`; lấy tài khoản ngân hàng từ cấu hình; chỉnh sửa mô tả bill/payment; tinh gọn Payment Modal; kéo thả bill/cọc/thanh toán trước sang phòng. Không migration, không backfill dữ liệu lịch sử. PHP lint, route list và frontend build đạt; backend feature test liên quan bị treo không xuất output trong môi trường test hiện tại.

- 2026-09-24: Đã triển khai Checkout dòng 234–237 và 239–240: xác thực City Ledger theo `companies.sync_acc`; settlement giới hạn ngày lưu trú/ngày hệ thống/quyền ngày cũ; ghép ngày giờ với ca cấu hình cho Payment/Prepayment; giới hạn ngày FO và đêm tiền phòng theo thời gian lưu trú; chặn FO/HK/room-charge khi No Post, không đổi Night Audit. Dòng 238 chưa đổi owner `service_bills` do consumer ngoài Checkout có thể bị ảnh hưởng. Frontend build và PHP lint đạt; backend tests không chạy được vì test connection `mysql_data` chưa cấu hình.



- 2026-09-23: Đã triển khai mã nguồn Dòng 169/170/171 theo đặc tả đã chốt. Dòng 169 dùng `p_branch=__current__` ẩn theo connection hiện tại; Dòng 170 dùng `p_division=__current__/__all__`, chuẩn hóa tuần Thứ Hai–Chủ Nhật và chỉ trừ OOO; Dòng 171 dùng 22 cột Sheet 72/sp_292, phân nhóm thanh toán theo `payment_group` và bảo toàn đẳng thức kế toán. Chưa chạy migration thật hoặc nghiệm thu browser/PDF/dữ liệu thật.

- 2026-09-23: Hoàn thành nghiên cứu, phân tích sâu và lập bộ tài liệu đặc tả kỹ thuật chi tiết 100% cho 3 báo cáo: Dòng 169 (Báo cáo dự đoán bán phòng / sp_023), Dòng 170 (Báo cáo phòng hàng tuần / sp_023_Division), Dòng 171 (Báo cáo tổng doanh thu / sp_TotalRevenueFromReportSetup & Sheet 72). Bóc tách toàn bộ công thức toán học, ma trận cột (17 cột dòng 169, 2 tầng header 9 cột dòng 170, 22 cột dòng 171), Form Designer reference template PHP, Stored Procedure MySQL 8.0, đẳng thức cân bằng kế toán và quy tắc đối soát chéo bất biến với dòng 166, 167, 168. Lưu tại `.codex/docs/doc_baocao/dong_169_bao_cao_du_doan_ban_phong.md`, `dong_170_bao_cao_phong_hang_tuan.md`, `dong_171_bao_cao_tong_doanh_thu.md` và cẩm nang tổng hợp tại `.codex/docs/reports/ROW_169_170_171_COMPREHENSIVE_SPECIFICATION.md`.

- 2026-09-23: Chuẩn hóa lại luồng Designer cho 7 template Dòng 154/159/160/166/167/168: `content_json` là nguồn giao diện, `content_html` được biên dịch từ JSON, `css` chỉ giữ trình bày; sửa schema `groups`/custom bindings và bổ sung block header/footer còn thiếu. Migration `2026_09_23_170000_sync_revenue_report_json_html_from_templates.php` đồng bộ lại template trên các database branch. Chưa nghiệm thu browser preview/export với dữ liệu thật.

- 2026-09-23: Hoàn tất chuẩn hóa contract và Designer reference cho Dòng 154/159/160/166/167/168. Migration `2026_09_23_150000_standardize_revenue_reports_contracts.php` đã cập nhật 7 procedure, metadata và template trên 5 database; migration `2026_09_23_160000_align_revenue_group_contracts.php` đồng bộ lại nhóm doanh thu legacy Dòng 154 và Dòng 160. Smoke-test gọi đủ 7 report trên cả 5 connection đều thành công; Dòng 160 trả 21 dòng đúng contract. Chưa nghiệm thu browser preview/in/PDF/Excel với dữ liệu thật.

- 2026-09-23: Rà lại và chuẩn hóa lần hai Dòng 154, 159, 160, 166, 167, 168. Đồng bộ field schema Dòng 154 với 16 cột procedure và kiểu `TEXT` của `p_services`; bổ sung grouping runtime cho Dòng 154 và 159; sửa Dòng 167 để khi tách ăn sáng thì cộng đúng sang F&B; cập nhật migration `2026_09_23_130000_finalize_revenue_reports_contracts.php` cho metadata/template/procedure đã triển khai và cập nhật contract tài liệu. Migration đã chạy trên 5 branch; test contract/render đạt 9/9 (86 assertions). Chưa chạy browser preview/export với dữ liệu thật.

- 2026-09-23: Kiểm tra runtime Dòng 154, 159, 160, 166, 167, 168 phát hiện và sửa lỗi load dữ liệu ở Dòng 159 (ORDER BY Amount mơ hồ giữa payments/settlements) và Dòng 167 (ONLY_FULL_GROUP_BY). Migration patch 2026_09_23_100000_fix_revenue_reports_159_167_procedure_contract.php đã chạy trên mysql, HKT1, HKT2, HKT3, HKT4; smoke-test hai procedure trên cả 5 connection không còn lỗi. Không thay đổi bảng, model, executor, controller, frontend hoặc import mapping.

- 2026-09-22: Hoàn thành rà soát cặn kẽ 100% toàn bộ 6 báo cáo (Dòng 154, 159, 160, 166, 167, 168): bổ sung kiến trúc Adapter cho Dòng 154 (`SummaryServiceInvoicesDataAdapter.php`) do executor PMS chỉ nhận result set đầu tiên; bổ sung quy tắc đối soát chéo bất biến 100% giữa Dòng 166, 167, 168; chuẩn hóa tooltip icon `(i)` và cột "Tên đăng ký" Dòng 159; hoàn thiện Cẩm nang triển khai toàn diện [MASTER_IMPLEMENTATION_GUIDE_6_REPORTS.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/reports/MASTER_IMPLEMENTATION_GUIDE_6_REPORTS.md) đảm bảo Agent mới chưa từng tiếp xúc có thể triển khai độc lập, khép kín và chính xác tuyệt đối.

- 2026-09-22: Hoàn thành nghiên cứu, phân tích sâu và lập bộ tài liệu đặc tả kỹ thuật chi tiết 100% cho 3 báo cáo: Dòng 154 (Báo cáo hóa đơn dịch vụ tổng hợp / sp_025 Navy - BỎ QUA Galliot theo yêu cầu), Dòng 167 (Báo cáo công suất công ty / sp_055 & sp_055_Division Navy), Dòng 168 (Báo cáo doanh thu theo người bán / sp_155, sp_158 Army & sp_055 Navy). Đã bóc tách đúng store chỉ định trong Excel và SSMS: `ProVistaNavyHotel.dbo.sp_025` (phân nhóm doanh thu theo bảng `SP1610` NightAuditReport thay vì Outlet bảng `SP3000` của Galliot, hỗ trợ đa chọn dịch vụ `multi-select`, sửa lỗi typo legacy), `ProVistaNavyHotel.dbo.sp_055` (bóc tách 11 cột có đánh số thứ tự từ 1-11, công thức DevExpress Designer %OCC, ADR thực thu, ADR niêm yết không FOC/giảm giá, 5 tùy chọn động gồm ăn sáng, chi tiết, nhóm theo ngày/thị trường/nguồn), hợp nhất 2 kiểu chạy của Báo cáo doanh thu theo người bán (Mode 1: theo ngày đến của BK theo chuẩn Army; Mode 2: theo đêm phòng ở thực tế theo chuẩn Navy). Đã trích xuất ảnh UI mẫu thực tế vào `.codex/docs/doc_baocao/images/`, SQL gốc vào `.codex/docs/doc_baocao/sql/`, lập 3 tài liệu chi tiết tại `.codex/docs/doc_baocao/` và Master Specification tại `.codex/docs/reports/ROW_154_167_168_COMPREHENSIVE_SPECIFICATION.md`.

- 2026-09-22: Hoàn thành nghiên cứu, phân tích sâu và lập bộ tài liệu đặc tả kỹ thuật chi tiết 100% cho 3 báo cáo: Dòng 159 (Báo cáo tiền đặt cọc / sp_076 Navy), Dòng 160 (Báo cáo tổng hợp ngày / sp_279 Navy - BỎ QUA Galliot theo yêu cầu), Dòng 166 (Báo cáo chi tiết công suất công ty / sp_078 Navy). Đã bóc tách đúng store chỉ định trong Excel và SSMS: `ProVistaNavyHotel.dbo.sp_076` (sửa lỗi lọc logic cũ, 5 chế độ lọc có tooltip icon `(i)`, bổ sung cột "Tên đăng ký"), `ProVistaNavyHotel.dbo.sp_279` (7 nhóm chỉ tiêu doanh thu & hoạt động, cột Ngày và Lũy kế tháng, loại trừ Galliot), `ProVistaNavyHotel.dbo.sp_078` (báo cáo đối soát chéo công suất và doanh thu phòng với 21 cột chi tiết). Đã trích xuất ảnh UI mẫu thực tế vào `.codex/docs/doc_baocao/images/`, SQL gốc vào `.codex/docs/doc_baocao/sql/`, lập 3 tài liệu chi tiết tại `.codex/docs/doc_baocao/` và Master Specification tại `.codex/docs/reports/ROW_159_160_166_COMPREHENSIVE_SPECIFICATION.md`.

- 2026-09-22: Sửa UX chọn ngày đơn cho Dòng 150 và 164: `ReportsPage.vue` dùng component `SingleDatePicker` có lịch tiếng Việt thay cho input date native; giá trị gửi backend vẫn là `YYYY-MM-DD`. Frontend production build đạt.

- 2026-09-22: Đã triển khai Dòng 150, 151, 158 và bật hiển thị Dòng 164 trên cả HKT1–HKT4. Stored Procedure của 150/151/158 có fallback theo schema legacy khác nhau của HKT4; row 150 có alias tương thích binding template; row 164 tạm bỏ qua quyền chỉ tại route mở đúng mã báo cáo. Smoke-test trực tiếp cả 4 procedure trên 5 connection đạt.



- 2026-10-07: Chuẩn hóa giao diện & nghiệp vụ màn hình Đăng ký và các Modal liên quan (Sheet FIX FE - Dòng 20 đến Dòng 29):

  1. Bổ sung 4 quy tắc FE toàn hệ thống vào [.codex/docs/frontend_design_system/README.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.codex/docs/frontend_design_system/README.md), [AGENTS.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/AGENTS.md) và [.agents/AGENTS.md](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/.agents/AGENTS.md): Màu thanh trên cùng form/modal đồng bộ màu hệ thống (`topbarThemeBg`); Ngày tháng năm chuẩn `dd/mm/yyyy` (hoặc `dd/mm/yy`); Số phân cách dấu phẩy hàng nghìn, triệu, tỉ (`100,000`); Mức bo tròn các form/modal đồng nhất (`rounded-xl` modal, `rounded-lg` card/box).

  2. Dòng 20 - 25 ([CreateRegistrationPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue) & [CreateRegistrationPage.css](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.css)): Điểm nhấn trường bắt buộc vàng nhạt (Tên đăng ký, Tình trạng, Công ty); bỏ tiền tố `-- --` và đổi placeholder option thành nhãn ngắn gọn (`Công ty`, `Phương thức thanh toán`, `Thị trường`, `Nguồn khách`, `Người bán`, `Người đặt phòng`) màu xám `#A8B0BF` khi chưa chọn; nút Thêm cọc dùng `.btn-pms-primary` h-7; xóa text "Chưa có khoản đặt cọc đang hiệu lực."; số tiền cọc Roboto font-semibold text-[#000000D9] có dấu phẩy; thu gọn bảng cọc; xóa placeholder ô Ghi chú thành `""`, tăng textarea lên `min-h-[135px]`; Giờ đến/Giờ đi cắt còn `HH:mm`; Mã giá phòng/Tăng giảm giá chưa chọn hiển thị regular `#A8B0BF`; hỗ trợ sort client-side Ngày đến/Ngày đi/Số phòng kèm icon trên thẻ `th` (đồng bộ Mode A & Mode B); switch Ăn sáng & Ở theo giờ OFF chuyển sang `bg-slate-300 border-slate-400/80` nổi bật; Sidebar `.dock` thêm `@media (max-height: 820px)` thu nhỏ item 28px tránh tràn trên laptop 14 inch.

  3. Dòng 26 ([QuickUpdateModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/QuickUpdateModal.vue)): Header theme sync `topbarThemeBg`, đổi tiêu đề thành `Cập nhật`; bỏ nút "Hủy bỏ", nút Lưu dùng `.btn-pms-primary`; xóa triệt để placeholder "Không đổi", "Để trống nếu không đổi".

  4. Dòng 27 ([UpgradeModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/UpgradeModal.vue)): Header theme sync `topbarThemeBg`; bỏ nút "Đóng", nút Lưu dùng `.btn-pms-primary`; Loại phòng, Dạng phòng style bắt buộc `bg-[#FFF8DB] border-[#F1DD8A] *`.

  5. Dòng 28 & 29 ([GuestInfoModal.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/components/GuestInfoModal.vue)): Header theme sync `topbarThemeBg`, các nút đồng bộ `.btn-pms-*`; phòng chưa gán hiển thị `Phòng: (G0000001)`; sticky cố định cột/nhóm tình trạng khi cuộn ngang; badge nhóm hiển thị chuẩn màu theo tình trạng Đăng ký (xanh lá) / Đang ở (xanh biển); bỏ nút "Đóng" footer; thêm date picker mở lịch và nút xóa nhanh `(x)` cho ngày tháng; xóa option "Loại" làm data và thêm nút xóa nhanh `(x)` cho tất cả dropdown.

  6. Frontend build `npm run build` thành công 100% (5.00s, 0 lỗi); không đổi backend, API, DB schema hay luồng nghiệp vụ.



- 2026-10-02: Hoàn thành Dòng 312 Khóa phòng - Chuẩn hóa tiêu đề cảnh báo phòng âm:

  Cập nhật tiêu đề hộp thoại xác nhận cảnh báo `uiStore.confirm` từ `'Cảnh báo phòng âm'` thành `'Cảnh báo'` trên [LockRoomPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/LockRoomPage.vue), [RoomMapPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue) và [RoomPlanPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomPlanPage.vue). Bảo toàn nội dung thông báo backend và cờ `force: true`. Test tự động 3/3 đạt, RoomLockTest 15/15 đạt, build frontend đạt 100%.



- 2026-10-02: Hoàn thành Dòng 309 - Lưu và khôi phục trạng thái làm việc khi chuyển màn hình:

  1. [CreateRegistrationPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/CreateRegistrationPage.vue): Lưu `activeTab.dbId` vào `sessionStorage` (`pms_last_active_booking_id`), ưu tiên mở lại đúng booking đang xem khi chuyển tab quay lại thay vì tự nhảy sang booking mới nhất. Xóa key khi đóng tab.

  2. [CheckoutPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/frontdesk/CheckoutPage.vue): Lưu `bookingId`, `roomId`, `guestId` vào `sessionStorage`, tự động khôi phục lựa chọn vào `displayedBookingsList` và `selectedBooking` khi quay lại màn hình Checkout. Tự động xóa key khi checkout xong hoặc xóa lọc.

  3. [RoomPlanPage.vue](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomPlanPage.vue): Lưu và khôi phục khoảng ngày (`pms_roomplan_start_date`, `pms_roomplan_end_date`) và vị trí cuộn scroll ngang/dọc (`pms_roomplan_scroll_top`, `pms_roomplan_scroll_left`) khi rời và quay lại màn hình.

  Frontend production build đạt 100%, không sửa schema/backend.



- 2026-09-25: Hoàn thiện Section 12 thêm cột Tăng/giảm giá chi tiết từng đêm cho phòng (CreateRegistrationPage.vue):

  1. Thêm cột "Tăng/giảm giá" vào giữa cột "Dịch vụ" và "Số lượng" trong bảng mở rộng chi tiết dịch vụ phòng ở cả 2 chế độ hiển thị (Mode A và Mode B).

  2. Bổ sung Popover Tăng/Giảm giá độc lập cho từng đêm phòng (`RM`/`ROOM_CHARGE`), cho phép chọn Tăng/Giảm, nhập % hoặc tiền mặt VND, hiển thị giá gốc (`baseRate`) và giá mới.

  3. Khi điều chỉnh trong popover, hệ thống tính toán và cập nhật tức thì trên giao diện qua `handleServiceRateChange`, lưu vào `room.dailyRoomPrices` và tính lại tổng tiền phòng `room.total`. Khắc phục triệt để lỗi gọi API bất đồng bộ khi đang gõ phím (`@input`) gây đơ giao diện, spam toast và reset giá trị về 0; dữ liệu được đồng bộ xuống database khi nhấn nút "Lưu" của đăng ký.

- 2026-09-25: Hoàn thiện Section 11 đồng bộ base_price và chi tiết tiền phòng khi sửa giá/giảm giá (CreateRegistrationPage.vue & GuestController.php):

  1. Khi sửa giá trực tiếp tại ô `price` trên dòng phòng hoặc đổi giá qua popover Tăng/Giảm giá (`calculateRoomAdjustedPrice`), hệ thống tự động gán đồng thời `price` và `basePrice`, đồng thời gọi `syncRoomPriceToDailyCharges` để đồng bộ toàn bộ các đêm phòng nghỉ chưa post (`is_posted == 0` và có thể chỉnh sửa) trong `room.dailyRoomPrices` và `room.services`.

  2. Bảng chi tiết dịch vụ mở rộng (`getRoomDisplayServices`) và tổng tiền phòng (`calculateRoomTotal`) lập tức hiển thị đơn giá mới đồng bộ cho tất cả các đêm.

  3. Cập nhật `GuestController.php` để thao tác "Room map -> chuột phải -> Thông tin phòng -> sửa giá phòng" cập nhật cả 2 cột `rate` và `base_price` trên bảng `booking_rooms`.

- 2026-09-25: Hoàn thiện Section 9 cảnh báo chọn phòng khi cập nhật hàng loạt (CreateRegistrationPage.vue):

  Khi `actionName === 'Cập nhật'` và người dùng không tick chọn phòng nào (`selectedRows.value.length === 0`), thay thế `openEditModal()` bằng thông báo cảnh báo `uiStore.showToast('Vui lòng chọn phòng để cập nhật.', 'warning')`, đúng với yêu cầu Section 9.

- 2026-09-24: Hiển thị phụ thu ăn sáng trẻ em (Section 8) trong chi tiết dịch vụ phòng (CreateRegistrationPage.vue):

  1. Gắn `childRecords` từ `br.children` có sẵn `breakfast_details` vào đối tượng phòng.

  2. Bổ sung các dòng phụ thu ăn sáng trẻ em (`BD`) vào bảng chi tiết dịch vụ mở rộng (`getRoomDisplayServices`), phân bổ theo từng ngày kèm tên trẻ, số lượng, đơn giá và cờ FIT.

  3. Cộng tiền phụ thu ăn sáng trẻ em vào `getServicesTotal` và `calculateRoomTotal`, giúp tổng tiền phòng phản ánh chính xác phụ thu ăn sáng.

- 2026-09-24: Khắc phục lỗi tắt "Ở theo giờ" (Day use) nhưng bấm Lưu nút vẫn tự bật lại:

  1. Frontend (CreateRegistrationPage.vue): Đưa `is_day_use` vào payload cập nhật `updateBooking` và `syncRoomsToAllocations`. Ràng buộc `hourly = true` chỉ khi ngày đến bằng ngày đi (`r.checkIn === r.checkOut`).

  2. Backend (BookingController.php): Ràng buộc `$roomArrival !== $roomDeparture` ép `$isRoomDayUse = false` trong cả `store`, `update`, `room_allocations` và đồng bộ phòng con, không để dữ liệu day use cũ hoặc header ghi đè phòng lưu trú qua đêm.

- 2026-09-24: Khắc phục lỗi Section 6 (Khóa Day Use cho ngày quá khứ & Đồng bộ hiển thị 0 đêm):

  1. Khóa switch "Ở theo giờ" (CreateRegistrationPage.vue & BookingDetailModal.vue): Bổ sung `isHourlyDisabled(room)`, khóa switch (disabled + cursor-not-allowed) khi ngày đến của phòng hoặc booking nhỏ hơn ngày hệ thống (`checkIn < sysDate`). Chặn và cảnh báo trong `handleHourlyToggle(room)` và `handleRowNightsChangeInline(room)`. Tự động tắt `hourly = false` nếu sửa ngày đến về trước ngày hệ thống.

  2. Đồng bộ hiển thị và số đêm = 0 (Day Use): Sửa modal Thông tin đăng ký từ `{{ modalForm.nights || 1 }} đêm` thành `{{ Number(modalForm.nights) >= 0 ? modalForm.nights : 0 }} đêm`, chấm dứt việc JS ép `0 || 1` thành `1 đêm`. Cho phép `decrementNights()` giảm về 0 đêm. Sửa `handleNightsChange()`, `handleMainNightsChange()`, topbar input `min="0"`, `syncBookingDatesFromRooms()` gán `tab.nights = diff >= 0 ? diff : 0`, đảm bảo số đêm của booking tab và modal khớp chính xác với `0 đêm` của các dòng phòng Day Use.



- 2026-09-24: Khắc phục lỗi WebSocket Reverb và hoàn thiện Section 2 Ngày xác nhận:

  1. WebSocket/Reverb Resilience (Section 1): Tạo SafePusherBroadcaster.php kế thừa PusherBroadcaster, bắt ngoại lệ BroadcastException / Throwable khi tiến trình Reverb server (cổng 8090) offline, ghi Log::warning thay vì ném exception làm sập request với mã HTTP 500 (cURL error 7: Failed to connect to 127.0.0.1 port 8090). Đăng ký mở rộng driver 

everb và pusher với SafePusherBroadcaster trong AppServiceProvider.php. Cấu hình connect_timeout => 0.5s, 	imeout => 1.0s trong config/broadcasting.php.

  2. Section 2 Ngày xác nhận (CreateRegistrationPage.vue): Khắc phục lỗi hiển thị dd/mm/yyyy khi mở modal tạo mới (handleAddTabClick) bằng cách tính toán và gán ngay confirmDate. Tình trạng Guaranteed mặc định bằng ngày hệ thống (sysDate). Tình trạng có cut off (Non-guaranteed, Allotment, Waiting...) tính calcDate = checkIn - cutOff; nếu calcDate < sysDate thì confirmDate = sysDate theo đúng nghiệp vụ. Chặn không tự động tính lại ngày xác nhận khi sửa ngày đến của booking đã tạo (!tab.dbId hoặc isEditModal/dbId). PHP lint và frontend build đạt 100%.







- 2026-09-23: Khắc phục triệt để các tồn đọng & sai lệch logic trong 5 Section của file `Các nghiệp vụ liên quan tới booking 2.docx`:



  1. Section 4: Sửa lỗi truy vấn check trùng phòng Day Use tại `RoomAvailabilityService.php` (dùng `$queryEnd` cho overnight overlap), chặn chính xác việc gán trùng phòng Day Use vào phòng có khách qua đêm đến cùng ngày (và ngược lại).



  2. Section 8 & Section 3/12: Bảo toàn đơn giá Extra Bed từng đêm khi đồng bộ ngày phòng trong `BookingRoomLifecycleService.php` và `BookingRoomController.php`, ngăn chặn việc ghi đè phẳng bằng giá chung phòng `extra_bed_rate`.



  3. Section 17: Chuẩn hóa ngày đi `r.checkOut` từ `DD/MM/YYYY` sang `YYYY-MM-DD` khi bấm Sửa và bổ sung phân tích ngày trong `validateRoomDatesAgainstBooking` trên `CreateRegistrationPage.vue`, sửa lỗi báo sai giai đoạn đăng ký.



  4. Section 16: Trả về thông số `SyncRoomDateByBookingDate` qua `HotelSettingController.php`; trên `CreateRegistrationPage.vue`, chỉ cho phép sửa ngày đến/ngày đi/số đêm trên thanh tiêu đề khi `SyncRoomDateByBookingDate = 1`. Khóa không cho sửa tên booking trực tiếp tại đây.



  5. Section 6: Khóa checkbox "Phòng theo giờ" trên `BookingDetailModal.vue` khi phòng in-house đến trước ngày hệ thống; khi bật Day Use tự động đặt ngày đi = ngày đến, số đêm = 0 và khóa ô chọn ngày đi; `GuestController.php` tiếp nhận `is_day_use` và cập nhật `NumOfDays = 0`.



  - PHP lint đạt 100%, test logic truy vấn Day Use đạt.







- 2026-09-23: Booking Sections 3/5/8/13/14/15/16/18/19 đã audit theo `file word can len plan/Các nghiệp vụ liên quan tới booking 2.docx`: chuẩn hóa quyền service view/add/edit/delete; đổi ngày phòng đồng bộ `actual_arrival_date` và child breakfast details mà không tạo BD service mới; giữ realtime sau commit; tìm booking giữ đúng module; ẩn phòng hủy theo status header; áp dụng `SyncRoomDateByBookingDate`/AV-overroom; xử lý `RegistrationStatusId_BookingCancel`; General Search giữ booking active khi chỉ hủy phòng. Section 5 ghi rõ **Chưa có mô tả nguồn**, không implement. Chi tiết tại `.codex/docs/booking/sections_3_5_8_13_14_15_16_18_19.md`.







- 2026-09-23: Verification cho scope này đã đạt PHP lint và `git diff --check`; focused PHPUnit/browser UAT vẫn cần chạy khi có `mysql_data` và môi trường frontend không còn lỗi native Tailwind oxide/Windows `spawn EPERM`.







- 2026-09-23: Booking Sections 4/6/7/9/11/12/17/20 đã audit theo `Các nghiệp vụ liên quan tới booking 2.docx`: day-use same-day chống trùng phòng với stay qua đêm, lưu `is_day_use`/0 đêm và phân biệt late check-in, hiển thị `move_room`, bulk update rỗng và rate-only không ghi RM service, đồng bộ `rate/base_price`, chi tiết giá từng đêm, sửa ngày đi hợp lệ và chặn undo phòng đích đã move. Tài liệu tại `.codex/docs/booking/sections_4_6_7_9_11_12_17_20.md`; không đổi schema/migration. PHP lint và `git diff --check` đạt; test DB/browser chưa chạy do thiếu `mysql_data` và frontend build có thể vướng native Tailwind oxide/Windows spawn EPERM.







- 2026-09-23: Booking Sections 1/2/10 đã audit và hoàn thiện: edit cọc đổi HTTT luôn chuẩn hóa mô tả theo HTTT mới, ngày xác nhận chỉ tính khi tạo và clamp không trước ngày hệ thống, sửa booking không ghi đè ngày xác nhận; cảnh báo check-in cùng mẫu được gom theo phòng và bỏ tên `AllowCheckinVacantClean` khỏi thông điệp. Tài liệu tại `.codex/docs/booking/sections_1_2_10.md`; test mới bị chặn bởi connection `mysql_data`, frontend build bị chặn bởi native Tailwind oxide/Windows spawn EPERM.







- 2026-09-23: Booking payment quick update đã đồng bộ phạm vi đích chuyển cọc với Checkout (booking/phòng trạng thái 0/1, lọc ID nguồn và chống response tìm kiếm cũ), ánh xạ `booking_room_id`/số phòng cho card cọc và kiểm tra lại phương thức thanh toán ở API khi sửa nhanh. Chi tiết contract và rủi ro tại `.codex/docs/booking/payment_quick_update.md`; chưa UAT trên dữ liệu thật.



- 2026-09-23: Hoàn thiện phần lifecycle Booking room: day-use cùng ngày lưu `ActutalNumOfDays/NumOfDays = 0` và bulk update không còn chặn khoảng ngày bằng nhau nếu phòng đã bật `is_day_use`; các endpoint sửa phòng/header dùng `BookingRoomLifecycleService` để đồng bộ RM/EB và chi tiết ăn sáng trẻ theo giai đoạn mới, giữ nguyên dòng đã post; phòng chuyển không được hủy nhận phòng và phòng hủy chỉ hiện khi booking header đã hủy. Regression test bổ sung trong `BookingBusinessRulesTest`/`UndoCheckInValidationTest`; test feature vẫn bị chặn khi môi trường thiếu connection `mysql_data`, frontend build bị chặn bởi native Tailwind oxide/Windows spawn EPERM. Đặc tả tại `docs/booking-fix-plan/ROOM_LIFECYCLE.md`.



- 2026-09-23: Booking realtime/API hardening: `ReservationUpdated` and `RoomStatusUpdated` now dispatch after the enclosing transaction commits, preventing Room Plan/Room Map/General Search reloads from observing partial booking/room writes or rolled-back changes. `BookingController::restore` now receives `Request`, fixing the `force` overbooking-confirmation branch. No schema, payload, route, or channel changes. Focused BookingTest execution is currently blocked by the test environment's missing `mysql_data` connection.



- 2026-09-23: Xử lý và chuẩn hóa 3 phần nghiệp vụ Khóa phòng (theo ghi chú 22/09):



  1. Section 1: Giao diện Kế hoạch phòng bỏ 2 dòng Tên và Loại khóa phòng, bổ sung "Người khóa: [username/name]". Hover phòng khóa trên Sơ đồ phòng hiển thị tooltip ghi chú và người khóa tương tự Kế hoạch phòng. Service `RoomLockPermissionService` chuẩn hóa kiểm tra Role mở khóa từ thông số `RoleUserUnlockRoomOOO/OOS` trên cả màn hình Khóa phòng và khi đổi trạng thái phòng trên Sơ đồ phòng lưới/danh sách (`RoomController@updateStatus`).



  2. Section 2: Khi người dùng mở khóa phòng, cập nhật `end_date = [ngày hệ thống] [giờ thực hiện mở khóa]`, `status = 'Done'`, `is_active = 2`. Kế hoạch phòng và thống kê kiểm tra theo giờ mở khóa mặc định `FrmOOO_DefineLockByTime` (12:00); phòng khóa từ ngày 10 đến ngày 11 mở khóa lúc 10:41 (< 12:00) thì ngày 10 tính 1 phòng khóa OOO/OOS, ngày 11 không tính phòng khóa. Sửa triệt để lỗi phòng đã mở khóa vẫn còn hiển thị thanh OOO/OOS trên Kế hoạch phòng: quan hệ `allActiveLocks` trên Room.php giữ chuẩn `is_active = 1` và bộ lọc RoomPlanPage.vue bỏ qua khóa đã hoàn tất (`is_active = 2` hoặc `status = 'Done'`). Thống kê OOO lịch sử qua đêm vẫn được tính chuẩn qua RoomAvailabilityService.



  3. Section 3: Chuẩn hóa thứ tự kiểm tra: Overbooking công suất phòng trống AV (`AllowOverRoomTypeRoomKind`) được kiểm tra TRƯỚC; nếu bằng 0 chặn cứng không cho phép (không hiện confirm, không bypass bằng `force: true`). Sau đó kiểm tra unassignable booking (`AllowLockRoomCauseUnassignableRoomBK`) SAU; nếu bằng 0 chặn cứng. Backend test `RoomLockTest` đạt 15/15 tests (50 assertions) 100%, frontend build đạt 100%.





- 2026-09-21: Row 152 `RECEPTION_REVENUE_ARMY` có bảng summary Designer riêng 2 nhóm theo ảnh legacy; dữ liệu tổng hợp từ `Amount` trong nhánh riêng của `ReportDatasetEnricher`. Chưa chạy migration hoặc nghiệm thu trên browser.



- 2026-09-21: Nút Day Close mở report `EXPECTED_ROOM_REVENUE_NIGHT_AUDIT` theo ngày PMS mặc định; chưa kiểm tra trên browser hoặc tài khoản có quyền Night Audit thực tế.



- 2026-09-21: Sửa báo cáo `DEPOSITS_SALE`: tổng phụ `Tổng Theo C.ty` dùng `group.sum.Amount` theo nhóm thanh toán; procedure ưu tiên `payments.created_by`, dự phòng `payments.username`. Migration `2026_09_21_160000` đã cập nhật procedure cùng binding Design/HTML trên `mysql` và HKT1–HKT4. PHP lint và kiểm tra cấu hình DB đạt; chưa kiểm tra preview/in/export trên browser.



- 2026-09-21: Thêm `.codex/docs/reports/report_creation_rules.md` làm quy trình tạo báo cáo độc lập và yêu cầu bắt buộc đọc trong `AGENTS.md`; chỉ dẫn thứ tự đọc, kiến trúc runtime, contract procedure/dataset, Designer, migration, ảnh hưởng file dùng chung và checklist nghiệm thu.



- 2026-09-21: Hoàn thành nghiên cứu, phân tích sâu và lập bộ tài liệu đặc tả kỹ thuật chi tiết 100% cho 3 báo cáo: Dòng 158 (Báo cáo thu ngân lễ tân / sp_039 Navy), Dòng 161 (Báo cáo doanh thu hai giai đoạn / sp_217 Army), Dòng 164 (Báo cáo dự kiến doanh thu tiền phòng tại màn hình sang ngày / sp_095). Đã bóc tách đúng store chỉ định trong Excel và SSMS: `ProVistaNavyHotel.dbo.sp_039` (xử lý khách lẻ `#tempKhachLe`, che số thẻ `CD`), `ProVistaArmyHotel.dbo.sp_217` (logic hai giai đoạn, bổ sung cột Ngày dịch vụ `DateHDDV`, bộ lọc dịch vụ `multi-select`), `ProVistaArmyHotel.dbo.sp_095` (vị trí màn hình Sang ngày, tiền phòng `RM` theo bảng giá ngày kết hợp dịch vụ cố định `SP2102`). Đã trích xuất ảnh UI mẫu thực tế vào `.codex/docs/doc_baocao/images/`, SQL gốc vào `.codex/docs/doc_baocao/sql/`, lập 3 tài liệu chi tiết tại `.codex/docs/doc_baocao/` và Master Specification tại `.codex/docs/reports/ROW_158_161_164_COMPREHENSIVE_SPECIFICATION.md`.



- 2026-09-21: Hoàn thành nghiên cứu, phân tích sâu và lập bộ tài liệu đặc tả kỹ thuật chi tiết 100% cho 3 báo cáo: Dòng 150 (Báo cáo doanh thu Army Quy Nhơn / sp_292), Dòng 151 (Báo cáo doanh thu đăng ký theo ngày đi / sp_238 & sp_240), Dòng 152 (Báo cáo doanh thu lễ tân_army / sp_293). Đã trích xuất ảnh mẫu UI thực tế từ các Sheet 73, Sheet 67, Sheet 74 vào `.codex/docs/doc_baocao/images/`; trích xuất mã nguồn Stored Procedure gốc từ MS SQL Server (SSMS) vào `.codex/docs/doc_baocao/sql/`; cấu hình hoàn chỉnh 100% mã nguồn Template Reference PHP chứa đầy đủ thông số `content_json` (mảng `blocks()`, `columns()`, `customRows` công thức tổng phụ/tổng cộng `aggregate.rows.sum.*`, `grouping` 2 cấp, bảng tĩnh summary box, `topHeader` đa tầng); xây dựng đầy đủ tài liệu hướng dẫn chuyển đổi sang MySQL 8.0 và quy trình triển khai độc lập cho Agent mới tại `.codex/docs/doc_baocao/` và `.codex/docs/reports/ROW_150_151_152_COMPREHENSIVE_SPECIFICATION.md`.



- 2026-09-21: Sửa nền không đồng nhất trong bảng phân bổ DEPOSITS_SALE: các dòng dữ liệu giữ nền trắng, header và tổng nền xám; lưu style vào `content_json` (Design), biên dịch ra `content_html` và bỏ CSS tô theo vị trí dòng. Migration `2026_09_21_130000` đã đồng bộ template trên 6 connection ứng dụng; PHP lint và `git diff --check` đạt, chưa kiểm tra browser.



- 2026-09-18: Hoàn tất sửa hai báo cáo `CANCELLED_INVOICES_PAYMENTS` và `DAILY_FRONTDESK`. Báo cáo 156 đã đồng bộ layout legacy qua migration `2026_09_18_130000`; báo cáo 155 đã đồng bộ layout A4 ngang 12 cột qua migration `2026_09_18_140000`. Sửa lỗi frontend không resolve `$yesterday`, bổ sung lookup/whitelist Outlet và tiêu đề động theo chế độ hủy. Test liên quan đạt 7/7 (78 assertions), PHP lint và frontend production build đạt.



- 2026-09-18: Khắc phục lỗi lề trang bị dính sát lề khi hiển thị báo cáo: bổ sung quyền ưu tiên tuyệt đối (`!important`) cho các thuộc tính lề trang (`padding-top`, `padding-bottom`, `padding-left`, `padding-right`) và `box-sizing: border-box !important` tại khối CSS bảo vệ cuối cùng trong `TemplateRendererService.php`, đảm bảo 100% thuộc tính lề trang cấu hình từ Form Designer luôn được áp dụng chuẩn xác ra bản xem trước và không bị CSS mẫu ghi đè. Xóa bỏ CSS tĩnh `margin: 0; padding: 0;` trong khối `body` của `sales_invoices_reference.php` và cập nhật trực tiếp bảng `templates` trên cả 5 kết nối chi nhánh (`mysql`, `mysql_hkt1` đến `mysql_hkt4`). Unit tests 12/12 TemplateRendererServiceTest, 6/6 SalesInvoicesReportTest, 14/14 frontend tests và production build đạt 100%.



- 2026-09-18: Triển khai hoàn tất Báo cáo hóa đơn bán hàng (`SALES_INVOICES` / legacy `sp_094` / Row 153 Sheet 66): Procedure `rpt_sales_invoices`, migration `2026_09_18_100000`, adapter `SalesInvoicesDataAdapter`, template `sales_invoices_reference.php`. Đồng bộ thành công trên cả 5 database chi nhánh. Cập nhật `TemplateEditorModal.vue` hoàn thiện tính năng chọn ô Detail Table (viền đen `outline: 2px solid #000000`, multi-select Ctrl, nạp thuộc tính lên toolbar và inspector), bổ sung ô nhập `Chiều rộng (Width)` và `Chiều cao (Height)` trên Right Panel. Cập nhật bảng phân bổ tiền tệ lên `width: 100%`. Unit tests 9/9, backend test 5/5, frontend build đạt 100%.



- 2026-09-17: Đã hợp nhất các migration patch report đã xác minh là lặp lại vào migration gốc: DAY_USE, ROOM_STATUS_HISTORY, DEPOSITS_SALE và LAUNDRY_FREE; loại bỏ các migration đồng bộ procedure/template trung gian của Early Checkout, Transportation, Returning Guests, Company Debt, Minibar, Room Special Requests, VIP và OOO/OOS. Giữ riêng migration backfill Day Use, seed department `MR`, migration chuẩn hóa template dùng chung và chuỗi Expected Breakfast còn phụ thuộc procedure `_1`/`_2`. Chưa chạy reset database.



- 2026-09-17: Chuẩn hóa cỡ chữ (`fontSize: '9px'`) và đệm ô (`padding: '4px 4px'`) trong `content_json` của toàn bộ 3 mẫu Báo cáo dự kiến khách ăn sáng (`EXPECTED_BREAKFAST_ARMY_SUMMARY`, `EXPECTED_BREAKFAST_DTX_SUMMARY`, `EXPECTED_BREAKFAST_DETAIL`): thiết lập đồng bộ tại table block style (`style.fontSize: 9px`), cột tiêu đề/dữ liệu (`headerStyle.fontSize`, `cellStyle.fontSize`), cấp nhóm (`groups[].headerCells[].style.fontSize`), hàng tổng phụ/tổng cộng (`customRows[].cells[].style.fontSize`) và bảng thống kê quốc gia; chữ ký đặt `fontSize: 11px`. Đồng bộ thành công vào database bảng `templates` trên 5 kết nối (`mysql`, `mysql_hkt1` đến `mysql_hkt4`); Unit tests 7/7 và frontend build đạt 100%.



- 2026-09-17: Khắc phục triệt để lỗi Form Designer làm mất kiểu dáng Báo cáo dự kiến khách ăn sáng khi lưu phiên bản: cấu hình đầy đủ style (`headerStyle`, `cellStyle`, `headerCells`, `customRows[].cells[].style`, `style` của bảng quốc gia) trong các template reference và migration `2026_09_16_100000`; bổ sung `tableClassName` vào thẻ `<table>` khi biên dịch block `table` trong `TemplateEditorModal.vue`.



- 2026-09-17: Chuẩn hóa toàn bộ thông số UX/UI của 3 mẫu Báo cáo dự kiến khách ăn sáng (`EXPECTED_BREAKFAST_ARMY_SUMMARY`, `EXPECTED_BREAKFAST_DTX_SUMMARY`, `EXPECTED_BREAKFAST_DETAIL` / legacy `sp_035`, `sp_032`, Row 128) theo hình ảnh thực tế legacy: khổ giấy A4 Portrait, lề 6mm/6mm/8mm/8mm; màu nền header và subtotal/total `#dee2ed`, viền `1px solid #cbd5e1`; tiêu đề nhóm DateGroup chữ "Ngày :" màu đỏ `#b82c2c`, nhóm RoomType và tiêu đề nhóm phòng chữ xanh `#1976d2`; số lượng khách căn giữa; hàng tổng hiển thị số phòng ở Cột 2 (`{{group.count}}` / `{{aggregate.rows.count|number}}`); bổ sung khối chữ ký chân trang (`Bộ Phận FO` và `Bộ Phận F&B`) vào template Designer; lưu toàn bộ thông số vào Form Designer (`templates`) qua migration `2026_09_16_100000` trên 5 database chi nhánh.



- 2026-09-17: Form Designer đã sửa luồng nạp thuộc tính khi chọn block/ô: chuyển block xóa cell selection cũ, ô static đồng bộ `selectedBlockId`, custom/group cell giữ style top-level và style lồng legacy, group fallback không còn hiển thị toolbar giả; `npm run build` đạt.



- 2026-09-17: Nâng cấp trải nghiệm Form Designer (TemplateEditorModal.vue): Detail Table hỗ trợ chọn ô có viền đen bao quanh (outline 2px solid #000000), hỗ trợ chọn nhiều ô (Multi-select qua Ctrl/Cmd/Shift), nạp đầy đủ thuộc tính của ô đang chọn lên thanh công cụ (chữ/nội dung, in đậm B, in nghiêng I, gạch chân U, cỡ chữ, màu chữ, màu nền ô kèm nút xóa nền, căn lề và đặt lại). Cập nhật customTableCellTextStyle bổ sung fontStyle và textDecoration; 9/9 frontend unit tests và npm run build đạt 100%.



- 2026-09-17: Hoàn thành chuẩn hóa UX/UI Báo cáo lịch sử khóa phòng OOO/OOS theo ảnh chụp hệ thống cũ; procedure ngày giờ đã được cập nhật trong migration gốc `2026_08_27_160000` và `2026_08_28_170000`, template provider giữ layout cuối.



- 2026-09-17: Đã sửa lỗi ghi chú báo cáo bị dồn thành một dòng: Designer giữ `whiteSpace=pre-wrap`, compiler sinh CSS nội tuyến và provider template giữ cấu hình cuối cho cài đặt mới.



- 2026-09-17: Khắc phục lỗi HTTP 422 của Báo cáo khách VIP (`VIP_GUESTS`): procedure gốc dùng join `r.room_number = br.room_number` do bảng `booking_rooms` không có cột `room_id`.



- 2026-09-17: Hoàn thành triển khai độc lập Báo cáo khách VIP (VIP_GUESTS / legacy sp_295 / Row 131): procedure rpt_vip_guests lọc khách VIP theo ngày và phân loại khách (loại trừ RegularGuest / mã 6); template VIP_GUESTS_STANDARD chuẩn Designer v1 với bố cục A4 Landscape, 11 cột, gom nhóm Loại Khách chữ đỏ #ff1414, nền header/subtotal #dee2ed; 0 file dùng chung bị thay đổi. Migration 2026_09_17_170000 đã chạy thành công trên 7 database; VipGuestsReportTest đạt 3/3 (62 assertions); frontend production build đạt 100%.



- 2026-09-17: `ROOM_SPECIAL_REQUESTS` đã khôi phục bố cục legacy: 9 cột dữ liệu và 2 custom row scope `detail` (`Đăng Ký`, `Ghi Chú`) lặp theo từng dòng; đã sửa renderer dùng chung cho bảng không grouping, giữ xuống dòng ghi chú và migrate trên các database có bảng `templates`.



- 2026-09-17: Báo cáo `ROOM_SPECIAL_REQUESTS` đã bỏ tiêu đề nhóm `Đăng Ký/Ghi Chú`; hai trường này hiển thị thành cột dữ liệu trên từng dòng trong provider/migration gốc.



- 2026-09-17: Sửa canvas preview của Designer để render HTML trong `headerCells.content` thay vì hiển thị thẻ HTML thô; không đổi dữ liệu database và frontend build đạt.



- 2026-09-17: Sửa Designer không nạp cấu hình nhóm legacy của `ROOM_SPECIAL_REQUESTS`: `TemplateEditorModal.vue` nay ánh xạ `grouping` sang `groups`, giữ setup dòng `Đăng Ký/Ghi Chú` khi mở thiết kế; frontend build đạt.



- 2026-09-17: Đã sửa lỗi HTTP 422 của `ROOM_SPECIAL_REQUESTS` và `PAID_COMPANY_DEBTS`: migration gốc dùng đúng `booking_rooms.children_qty`/`room_number`; gọi trực tiếp hai procedure trên 5 connection không còn lỗi SQL.



- 2026-09-16: Hoàn thành triển khai hai báo cáo mới theo danh mục và SSMS:



  1. `ROOM_SPECIAL_REQUESTS` (Row 122 / legacy `sp_297`): Báo cáo yêu cầu đặc biệt; procedure `rpt_room_special_requests` hỗ trợ lọc theo 3 loại ngày (Ở, Đến, Đi), phòng, user; loại phòng ảo/nội bộ và booking hủy; gom nhóm theo Đăng Ký với thông tin ghi chú và tổng số lượng; layout 9 cột theo chuẩn legacy.



  2. `PAID_COMPANY_DEBTS` (Row 148 / legacy `sp_294`): Báo cáo công nợ đã thanh toán; procedure `rpt_paid_company_debts`, adapter `PaidCompanyDebtsDataAdapter` tổng hợp bảng kê HTTT và các tổng tiền; header 2 tầng 16 cột gom nhóm Ngày TT (đỏ) -> Công ty (đen), kèm bảng chữ ký 4 cột.



  - Cả hai template được thiết lập đầy đủ Designer blocks v1 (`content_json`, `content_html`, `css`) trong migration và nạp thành công trên 7 database PMS (`pms_system`, `pms_data`, `pms_db`, `pms_hkt1` đến `pms_hkt4`). Unit/feature tests đạt 148/148 suite Report (1.316 assertions), frontend build đạt 100%.



- 2026-09-16: Báo cáo dự kiến khách ăn sáng đã sửa dữ liệu trẻ em từ `booking_child_breakfast_details` theo ngày dịch vụ legacy, phân loại trẻ tính phí/MP/KAS và phụ thu DTX; quốc gia hiển thị tên đầy đủ viết hoa. Migration `2026_09_16_170000`/`171000` đã chạy; cấu hình JSON ba mẫu và HTML/CSS DTX được giữ tương thích Designer.



- 2026-09-16: Designer của `EXPECTED_BREAKFAST` đã dùng cùng parameter UI schema với Report Viewer và lưu default preview riêng cho ba mẫu. Army/DTX mặc định tổng hợp; mẫu Chi tiết mặc định bật `p_show_room_details`; source không có một report active duy nhất vẫn giữ fallback control cũ.



- 2026-09-16: Đã xóa hai report legacy dư `EXPECTED_BREAKFAST_1`/`EXPECTED_BREAKFAST_2`, hai template chuẩn và hai data source chỉ phục vụ chúng trên 5 database. Giữ một report `EXPECTED_BREAKFAST` cùng ba mẫu đúng nghiệp vụ; đổi tên mẫu chi tiết, không đổi layout hoặc logic procedure.



- 2026-09-16: Đã hợp nhất dòng 128 thành report `EXPECTED_BREAKFAST` với wrapper `rpt_expected_breakfast`; tham số `p_show_room_details` chọn mẫu tổng hợp/chi tiết. Đồng bộ logic legacy `sp_035`/`sp_032` trên 5 database, gồm cutoff `09:30`, availability strict, late check-in phải có room-night bill và mã dịch vụ ăn sáng lấy thêm từ cấu hình. Mẫu Army 9 cột, DTX 10 cột có tiền, chi tiết 6 cột; runtime tải mẫu đã lưu từ Designer.



- 2026-09-15: Hoàn thiện và tách độc lập 2 báo cáo "Báo cáo dự kiến khách ăn sáng 1" (EXPECTED_BREAKFAST_1, Mẫu tổng hợp theo phòng từ legacy sp_035) và "Báo cáo dự kiến khách ăn sáng 2" (EXPECTED_BREAKFAST_2, Mẫu chi tiết khách trong phòng từ legacy sp_032). Tạo 2 Stored Procedures rpt_expected_breakfast_1 và rpt_expected_breakfast_2, 2 Data Sources, 2 Templates và 2 Report Definitions riêng biệt trên menu Báo cáo phòng. Mẫu 1 hiển thị 9 cột với gom nhóm DateGroup -> RoomType kèm bảng phụ Thống kê khách theo quốc gia; Mẫu 2 hiển thị 6 cột với gom nhóm 3 cấp DateGroup -> RoomType -> Tiêu đề nhóm phòng (DetailRoom) và dòng chi tiết từng khách/trẻ em. Đã migrate thành công trên 5 database chi nhánh (mysql, mysql_hkt1 đến mysql_hkt4). Unit tests (5/5, 139/139 suite) và frontend build đạt 100%.



- 2026-09-15: Hoàn thiện báo cáo "Báo cáo hóa đơn minibar miễn phí" (MINIBAR_FREE_INVOICES) theo legacy sp_202 (Outlet='MB', PaymentMethod='CL'). Chuẩn hóa cấu trúc report header band theo canonical format (columns 30% logo / 70% thông tin khách sạn + divider + title + period, wrapper `<div class="report-header-band">`). Stored procedure rpt_minibar_free_invoices, template tham chiếu minibar_free_invoices_reference, enricher và filter frontend đã được đồng bộ và migrate thành công trên toàn bộ database chi nhánh. Unit tests và frontend build đạt 100%.



- 2026-09-15: Xuất XLSX báo cáo dùng HTML đã render để giữ bố cục Report Viewer. Converter đọc style đã Designer biên dịch: tỷ lệ cột/ô (kể cả 30/70), ảnh/logo, merge, font, màu/nền, căn lề, wrap, line-height, padding/margin, height/min-height và viền cạnh. Giữ endpoint/dataset/procedure hiện tại và fallback XLSX cũ khi HTML rỗng hoặc lỗi. Unit test export + renderer đạt 16/16.



- 2026-09-15: Sửa quy đổi tỷ lệ cột XLSX: giới hạn boundary để mọi cột logic có ít nhất một cột Excel. Khắc phục header `LAUNDRY_INVOICES_BY_PRODUCT` làm tròn chồng `Số lượng` sang `Thành tiền`, khiến chiều cao hàng header tăng bất thường. Unit test export + renderer đạt 17/17.







- 2026-09-14: Đã chuẩn hóa Báo cáo đặt cọc Sale (DEPOSITS_SALE) theo legacy sp_039: xác định và đồng bộ mã bộ phận Reservation / Kinh Doanh (code='MR') vào bảng departments trên toàn bộ database chi nhánh (mysql, mysql_hkt1 đến mysql_hkt4), cập nhật ReportLookupController::serviceDepartments để nạp đầy đủ danh mục phòng ban; chuẩn hóa Stored Procedure rpt_deposits_sale sinh GroupHeader (CONCAT(base.ShowDeposit, ' / Thanh Toán: ', base.PaymentMethod)), tính toán các cột tiền theo payments.date; cập nhật template deposits_sale_reference gom nhóm theo GroupHeader; chạy migration độc lập 2026_09_14_231000 đồng bộ metadata và bộ lọc UI theo thứ tự chuẩn legacy (mặc định phòng ban MR, hiển thị tiền cọc bật). PHPUnit test đạt 100%.



- 2026-09-14: Đã hủy thử nghiệm thay Designer bằng PDFme theo yêu cầu; gỡ package, component, adapter và cấu trúc `engine: pdfme`. Designer hiện tiếp tục dùng cấu trúc block legacy đã được nâng cấp, không đổi API/database.







- 2026-09-14: Đã hoàn thiện độc lập báo cáo MINIBAR_INVOICES_BY_PRODUCT theo legacy sp_206 (Outlet='MB'); procedure rpt_minibar_invoices_by_product sinh ID tăng dần, nhóm Loại Minibar chữ đỏ, Thành tiền, Giảm giá và Tổng tiền theo đúng ảnh hệ thống cũ. Đã khắc phục lỗi HTTP 422 và chuẩn hóa cấu trúc Designer blocks cho template minibar_invoices_by_product_reference (sinh content_html từ blocks), bổ sung định dạng số cho group.sum trong TemplateRendererService. Đã sửa hai nút "Hàng bán" (tích hợp filter chuẩn HousekeepingInvoiceFilters đảo bit đúng logic legacy sp_206) và "Nhóm theo ngày" (bổ sung cấp nhóm DateGroup động theo parameters.p_group_by_date trên procedure và template). Đã đồng bộ procedure lên HKT1-HKT4 và template runtime. Unit tests và production build đạt.



- 2026-09-14: PMS Report Designer đã có lớp thao tác v2 gồm Report Explorer, Undo/Redo gom trạng thái, clipboard/nhân bản block, phím tắt, khóa/ẩn block, điều kiện hiển thị block theo tham số, Shape và Page Break; giữ tương thích `content_json` cũ và không đổi API/database.



- 2026-09-14: Thanh công cụ trên canvas đã bỏ các nút Undo/Redo/Chép/Dán/Nhân bản theo yêu cầu; thay bằng thanh thuộc tính thống nhất cho phần tử được chọn, giữ cấu hình riêng cho static/detail table.



- 2026-09-14: Cỡ chữ Designer tăng/giảm theo bước `0.5px`. Header band của các báo cáo được chuẩn hóa bằng CSS dùng chung theo mẫu `MINIBAR_INVOICES_BY_PRODUCT`, áp dụng đồng thời trong canvas preview và TemplateRendererService; không đổi dữ liệu/API.



- 2026-09-14: Đã chạy migration `2026_09_14_230000` và `2026_09_14_230100`: 33 template báo cáo `*_STANDARD`/`*_REFERENCE` trong database dùng chung header `content_json` dạng columns 30%/70% theo mẫu minibar; `content_html` cũng được đồng bộ, giữ nguyên nội dung title/period/detail/footer.







- 2026-09-14: Static-table Inspector đã có chọn nhiều ô, áp dụng theo ô/vùng chọn/hàng/cột/bảng, định dạng mở rộng, chép/dán kiểu, gộp/tách ô và menu chuột phải; canvas và HTML báo cáo cùng dùng `colspan`/`rowspan`.







- 2026-09-14: Form Designer đã hỗ trợ định dạng phần tử cho `static-table` và `table`; bảng phân bổ tiền tệ của `DEPOSITS_SALE` đã chuyển hàng đầu về chữ thường. Frontend build và test style đạt.



- 2026-09-10: LA/BR/MB và COMPANY_DEBT đã có schema/import, procedure/datasource/report/template, adapter và UI. Migration tương thích JSON đã chạy HKT1-HKT4; còn nghiệm thu dữ liệu old/new và browser/in/export.



- 2026-09-11: Đã bổ sung riêng hai mã báo cáo `LAUNDRY_INVOICES_BY_PRODUCT` và `LAUNDRY_FREE_INVOICES`; đã đăng ký migration/template/procedure và nối whitelist UI/runtime. Chưa chạy migration database.







## Current Status
- 2026-12-24: Đã sửa `ResetMultiDbCommand::resetSingleDb()` xóa toàn bộ stored procedures (`information_schema.ROUTINES`, `ROUTINE_TYPE = 'PROCEDURE'`) của đúng database đích trước `db:wipe` và `migrate:fresh`, tránh lỗi `Conflicting room type report metadata` tại `2026_12_23_101000_create_frontdesk_room_type_statistics.php` khi reset DB đã có procedure cũ. Kiểm thử `ResetMultiDbCommandTest` + `FrontdeskReconciliationTest` đạt 8/8 (`48` assertions).

- 23/12/2026 • 7 mục báo cáo Lễ tân đã sửa trong source, 9 mục chỉ đối chiếu. Hai migration mới chỉ chạy trên DB tạm. [frontdesk_16_adjustments.md](docs/reports/frontdesk_16_adjustments.md)

- 2026-12-17 | PMS-CONTEXT: Mở phiên ở repo chính bằng `python -I -B -X utf8 docs/context/session.py` hoặc thêm tên task. Đã chạy thành công tổng quan, FO-CHK-BULK và Buồng phòng. Xem `docs/context/USAGE.md`.

- 2026-12-17 — Đã nối `FO-CHK-BULK --read` với công cụ đọc Excel. Bản ghim có tiêu đề ở dòng 4, tìm theo nội dung khớp Lễ tân!B246. Quy trình tại `docs/QUY_TRINH_XU_LY_DONG_EXCEL.md`.

- 2026-12-17 — Công cụ mở phiên PMS trong `docs/context/` đã chạy trên repo chính. Xem `docs/context/USAGE.md` và `.codex/docs/context/README.md`. Chưa thay đổi nghiệp vụ hoặc tự động nạp khi mở phiên.

- 2026-12-16 — Task 526: Đã sửa giữ giá đã chốt (kể cả 0đ và thiếu RM) cho mã giá cố định/theo ngày và khởi tạo Ngày Áp Dụng theo ngày nghiệp vụ. Kiểm thử backend Đăng ký/mã giá/chuyển phòng đạt 178/178, frontend mục tiêu và hồi quy liên quan đạt 49/49, build đạt. Xem `.codex/docs/reservation/row_131_rate_code_price.md`.

- 2026-12-14: Đã giải quyết 16 file xung đột khi hợp nhất `main` vào `kainning`. PHPUnit mục tiêu đạt 160/160 và frontend build thành công.

- 2026-12-14: Đã sửa task báo cáo Phòng Đến 582, Phòng Đi 583 và Phòng Hủy 592. Đối chiếu SQL Server legacy DTX/Army/Navy theo quyền chỉ đọc. MariaDB cô lập đạt 41 kiểm tra, PHPUnit 16/16, nhóm kiểm thử Designer và menu 32/32, frontend build thành công. Chi tiết tại `.codex/docs/reports/room_reports_582_583_592.md`.

- 2026-12-14: Hoàn thiện toàn bộ phần còn thiếu của dòng 501 (`Room map › Công Suất`): xử lý thêm 4 ca biên backend ở `RoomOccupancyStatisticsService` (reservation chưa gán thuộc loại phòng ngưng dùng, `BOOKED` quá hạn ở `!$isFutureView`, `Khách lẻ`/`Khách đoàn` khi xem ngày tương lai ở popup, và Day Use đánh dấu trên header booking `bookings.is_day_use`), sửa listener `Escape` đóng modal `THỐNG KÊ` ngay khi tải trang trên `RoomMapPage.vue`, bổ sung/đồng bộ bản dịch tiếng Anh (`Gia hạn lưu trú`, `Không tải được số liệu thống kê.`, `Đang tải số liệu thống kê…`, `Doanh thu`). Kiểm thử đạt `RoomMapPopupStatistics501Test` (2/2), `RoomOccupancyStatisticsTest` (13/13), các suite liên quan (`29/29`), `BookingBusinessRulesTest` (`120/120`), Node tests (`7/7`), `vite build`, đối chiếu rollback MySQL trên `pms_hkt1` và E2E Chrome CDP qua 3 module (`/reservation`, `/frontdesk`, `/housekeeping`), ngày tương lai `31/08/2026`, `Esc`, và chế độ tiếng Anh (`0` lỗi HTTP/console).

- 2026-12-14: Đã xác nhận hai ca Sơ đồ phòng ngày tương lai và Day Use đạt. Bộ kiểm thử chính đạt 23/23, kiểm thử liên quan đạt 4/4 và frontend đạt 22/22. HKT1 được kiểm tra chỉ đọc, API trả 180 phòng cho ngày 30/08/2026 và 31/08/2026.

- 2026-12-14: Đối chiếu lại popup dòng 150/501 với `sp_195` và xác nhận các ca Trả phòng sớm lặp số phòng, Khách đoàn đang ở chờ trả và Phòng trống có OOS bằng dữ liệu kiểm thử. Kiểm tra chỉ đọc trên HKT1 trả HTTP 200 ở cả hai chế độ.

- 2026-12-14: Đã áp dụng riêng migration dòng 501 trên `pms_hkt1`. Đã đối chiếu popup Lễ tân với controller trên ngày nghiệp vụ 30/08/2026: 180 phòng có thể bán và 180 phòng trống, Day Use và đặt trong ngày cùng hiện 1 phòng/2 khách. Xác nhận số bản ghi phòng, loại phòng, booking và phòng booking giữ nguyên.

- 2026-12-14: Hoàn thiện logic dòng 501 trong popup Thống kê Sơ đồ phòng của Đặt phòng, Lễ tân và Buồng phòng. API opt-in `view=room_map_popup`; Dashboard và thẻ ngoài popup dùng chế độ mặc định. 9 kiểm thử backend mục tiêu, 6 kiểm thử frontend và build đạt. Migration và import thử trên MariaDB cô lập đạt. Chi tiết `.codex/docs/reservation/room_map_statistics.md`.

- 2026-12-14: Hoàn thiện các phần đã duyệt của dòng 150 trong popup Thống kê Sơ đồ phòng. Kiểm thử mới cho Khách vãng lai, Gia hạn lưu trú, dự báo Khách lẻ/Khách đoàn và Trạng thái Buồng phòng đạt. Frontend build đạt.

- 2026-12-14: `SHOW CREATE PROCEDURE` trên DB lỗi xác nhận MariaDB 10.4.32 thụt lề `READS SQL DATA`, làm dấu vân tay SQL ở migration `014500` không khớp. Sau chuẩn hóa, kiểm tra chỉ đọc nhận đúng cả hai procedure và các đoạn vá còn lại. `db:reset-all --seed-all` trên MariaDB 10.4.32 cô lập seed thành công System và năm chi nhánh gồm một DB động, HKT1–HKT4 (354 migration mỗi chi nhánh). Bộ kiểm thử Công suất công ty đạt 13/13.

- 2026-12-14: Sửa lỗi seed System DB `Data too long for column 'action'` khi reset. Kiểm thử SQLite cô lập chạy đủ migration System và seed được quyền `fo.bill.service_add` cùng các quyền màn hình theo phân hệ. Kiểm tra SQL MySQL được Laravel sinh ra xác nhận cột `action` chuyển thành `VARCHAR(30)` và chỉ bảng `permissions` bị thay đổi.

- 2026-12-08 — Task 531 đã xác minh ca GAL3 trên HKT1. Kế hoạch phòng giữ đoạn đã ở tại 103 ngày 30/08, dừng trước ô ngày chuyển 31/08, và hiện lượt đang ở 102 từ ngày 31/08. Lượt nguồn chuyển cùng ngày vẫn ẩn. Chi tiết `.codex/docs/reservation/room_plan.md`.

- 2026-12-08: Sao lưu và nạp lại đúng ba clone UAT Army/Navy/DTX từ SSMS sau khi được duyệt. Có 1.237/3.191/8.235 booking. Cả ba ở 321 migration. D350 khớp số dòng, mã dịch vụ và tổng doanh thu tại ngày vận hành. Chi tiết `.codex/docs/reports/clone_uat_reload_2026_12_08.md`.

- 2026-12-08: Rà hồ sơ bổ sung 168 ca. Sửa migration VIP `008000` cho mẫu HKT1–HKT3, bổ sung `011000` giữ Mã HĐ D318 dạng chữ và `012000` xuất số ở tám mẫu HK. Chạy thử 90 kiểm tra bằng mẫu đọc từ ba DB và lưu kế hoạch đối chiếu tại `.codex/docs/reports/gemini_xlsx_vip_followup_2026_12_08.md`.

- 2026-12-08: Bổ sung cấu hình nhóm Loại khách D327 và ngày trả thực tế, tổng phòng/khách D343. Xác minh các mẫu trích từ hồ sơ Gemini, kiểm SQL D343 trên MariaDB tạm và chuẩn bị prompt phần bằng chứng còn thiếu. Chi tiết `.codex/docs/reports/checkout_guest_grouping_2026_12_08.md`.

- 2026-12-08: Đối chiếu hồ sơ Gemini 156 ca và bổ sung bản vá riêng cho metadata lọc D321/D353/D357/D358, validation lookup D302–D303/D351 và chế độ ngày đến D358. Kiểm SQL D358 trên MariaDB tạm, gồm chạy lại, rollback và procedure đối chứng. Chi tiết `.codex/docs/reports/scoped_filters_and_deposit_arrival_2026_12_08.md`.

- 2026-12-08: Sửa các yêu cầu đã xác minh trong `TC_BC_LT_07`/`TC_BC_LT_11` và chạy thử trên schema MySQL tạm với dữ liệu đọc từ Army/Navy/DTX. Ghi kết quả theo từng dòng Checklist tại `.codex/docs/reports/tc_bc_lt_07_11_implementation_2026_12_08.md`.

- 2026-12-07: Đối chiếu cột D sheet Lễ tân của Checklist với các báo cáo đã làm. Bản vá riêng cho hóa đơn buồng phòng, tổng dịch vụ, Night Audit, Thu ngân và Doanh thu đã được chạy thử trên MySQL tạm. Night Audit khớp số dòng và tổng SSMS ở Army, DTX, Navy. `TC_BC_LT_07` và `TC_BC_LT_11` nằm ngoài đợt sửa. Chi tiết theo từng dòng Checklist: `.codex/docs/reports/pms_feedback_frontdesk_2026_12_07.md`.

- 2026-12-07: Thêm bốn migration SQL riêng cho sáu báo cáo gồm Hóa đơn dịch vụ tổng hợp, ba hóa đơn miễn phí LA/BR/MB, Thống kê mã giá phòng và Doanh thu theo ngày đi. MySQL tạm đạt 34/34 kiểm tra cho bản mới và 27/27 cho ba migration 04/12. Replay 17 ca Army/Navy/DTX qua view chỉ đọc xác nhận các procedure nguồn được kiểm giữ nguyên. Chưa áp DB chi nhánh. Chi tiết `.codex/docs/reports/report_data_followup_2026_12_07.md`.

- 2026-12-03: Đã sửa `db:reset-all` lỗi MySQL `1050` khi DB có bảng cũ nhưng thiếu lịch sử migration. MySQL tạm chạy thành công reset và seed System (13 migration) và chi nhánh (292 migration). Kiểm thử chặn kết nối sai đích và bảo toàn DB đối chứng đều đạt.

- 2026-12-03: Đã sửa lỗi PHP trong migration `2026_11_27_105000` làm `db:reset-all --seed-all` dừng ở DB chi nhánh. MySQL tạm chạy qua 13 migration System, 292 migration chi nhánh và seed System, RBAC, chi nhánh. Kiểm cú pháp 305/305 file đạt.

- 2026-12-03: Sửa riêng bố cục, PDF và SQL của 25 báo cáo theo UAT. Sandbox xác nhận 28 mã mẫu, kiểm `195` tổ hợp bố cục và xuất 390 PDF mẫu. Các migration chưa áp trên DB chi nhánh. Chi tiết `.codex/docs/reports/report_layout_uat_fixes_2026_12_03.md`.

- 2026-12-03: Sửa cột Ngày Đi trong chi tiết Hủy đăng ký. Kiểm thử MySQL trên schema tạm khớp 549/549 và 277/277 ngày đi. Migration chưa áp dụng lên DB chi nhánh. Chi tiết `.codex/docs/reports/cancelled_bookings.md`.

- 2026-12-03: Hủy đăng ký có mẫu Designer V2 với hai chế độ, tiêu đề nhóm, tổng BK/phòng và format Giá. Source-order opt-in đã được duyệt và chỉ bật ở bảng chi tiết của mẫu này. Migration chưa áp trên DB chi nhánh; UI vẫn cần UAT. Chi tiết `.codex/docs/reports/cancelled_bookings.md`.

- 2026-12-02: User duyệt đợt giữ trạng thái Báo cáo/HK. ReportsPage chỉ ghi workspace có owner sau hydrate/restore, chặn save tab tạm rỗng khi đổi chi nhánh và response catalogue cũ; HousekeepingInvoiceFilters phát đúng key schema, giữ hidden/toggle được khai báo. Regression 24/24, build riêng 3.147 module/8,06s đạt. Không sửa MainLayout/store/auth/DB/template/migration hoặc public bundle. Chi tiết `.codex/docs/reports/report_workspace_hk_fixes_2026_12_02.md`; chưa UAT browser sau patch.

- 2026-12-02: Sau khi user duyệt shared-file diff, sửa Designer điều kiện `visibleWhen` object boolean và font descendant override opt-in (canvas/HTML); Word export XML-safe, label riêng với row key và khôi phục escaping; hai vùng chữ ReportsPage về 12px, giữ timeout cũ. FE 17/17, backend 28/28 (211 assertions), build riêng 3.147 module/7,01s đạt. Không migrate/import/sửa DB hoặc bundle phục vụ. Chi tiết `.codex/docs/reports/report_shared_fixes_2026_12_02.md`; chưa UAT runtime/parity 32 báo cáo.

- 2026-12-01: Đã áp dụng timeout riêng `120000 ms` cho request execute trong `ReportsPage.vue` sau khi người dùng duyệt diff; mọi báo cáo dùng component này được chờ quá 15 giây. HTTP chung vẫn `15000 ms`; không đổi API payload, SQL, Designer, DB hoặc import. Frontend build vào thư mục tạm riêng đạt (3.147 module, 5,97 giây), không ghi đè bundle đang phục vụ. Chi tiết `.codex/docs/reports/report_workspace_state.md`; chưa tái hiện runtime `REVENUE_ARMY` sau sửa.

- 2026-11-30: Report parity sửa cô lập: tối ưu XLSX bằng cache DOM/selector/style theo workbook và áp style theo lô; Designer bổ sung A3. PDF chuyển chia bảng từ regex sang DOM để tránh PCRE backtrack limit, giữ rowspan/header/tổng; timeout request export và PDF lớn 120 giây, không đổi timeout HTTP chung. Bốn migration mới `2026_11_30_160000..163000` bổ sung menu HK, Revenue khách quay lại, sort sp_125 và JOIN sp_046. MySQL sandbox giả lập `pms_codex_reports_20261130_175608_c83482`: 37 kiểm tra đạt; backend 25 test/161 assertions đạt. Chưa chạy các migration mới lên DB chi nhánh vận hành; chưa nghiệm thu 32/32 legacy. Chi tiết `.codex/docs/reports/report_parity_fixes_2026_11_30.md`.

- 2026-11-27: Gemini nghiệm thu lại trên fixture v2 có ngày vận hành đúng: 2/21 PASS, 16/21 FAIL, 3/21 BLOCKED (trước migration 097000). `INHOUSE_GUESTS` vẫn lệch 84 vs 19. Codex thêm migration 097000 chỉ cập nhật HTML biên dịch từ `format=number` của 5 mẫu chuẩn để XLSX nhận ô tiền là số; thử trên DB parity gốc, chưa chạy lại golden v2 hoặc DB vận hành.

- 2026-11-27: TC_BC_LT_04/05/06/08/09/10/12 đang triển khai, chưa nghiệm thu 21/21. Đã sửa runtime `REVENUE_BY_DEPARTURE_DATE` khi nhóm theo đăng ký, A3 cho hai mẫu doanh thu, portrait cho 4 mẫu chuẩn, chọn nhiều cho 3 filter, Ca/giờ thu ngân và prefix/sort ngày tiền đặt cọc. Chỉ áp dụng thử migration lên `pms_parity_army`/`pms_parity_navy`; chưa rollout DB vận hành. Trạng thái từng nhóm ở `.codex/docs/reports/tc_bc_lt_04_05_06_08_09_10_12_implementation_status.md`.

- 2026-11-26: TC_BC_LT_05/06 triển khai hai lỗi đủ bằng chứng: `CANCELLED_BOOKINGS` loại booking đã khôi phục và chỉ dùng log hủy mới nhất; `TRANSPORTATION` loại đúng dòng đưa đón mặc định chưa nhập. Kiểm thử DB test cô lập đạt; đã backup và áp dụng đúng hai migration `200000`/`210000` lên sáu DB PMS mới, 12/12 lượt gọi procedure đạt. Các mục 04/05/06/09/10 còn lại chưa được xác nhận tương đương legacy.

- 2026-11-26: Tự thu thập bằng chứng TC_BC_LT_04/05/06/09/10 sau khi Gemini hết quota. Gói tại `.codex/docs/reports/evidence/tc_bc_lt_04_05_06_09_10_gemini/`: 56 SQL legacy, 21 case PMS mới ban đầu, thêm 20 ảnh gốc từ 17 sheet danh mục và 7 kết quả procedure DB test với tham số đúng. Legacy Navy có 60 dòng hủy phòng 22/08 và 33 booking hủy 06/04. Chưa có đối soát cùng dataset giữa legacy và PMS mới.

- 2026-11-26: Người dùng cung cấp SQL Army `sp_078`/`sp_294`. Đối chiếu static xác nhận và sửa số dư âm, cờ `Pack5`, fallback Booking/công ty/ngày đi của `PAID_COMPANY_DEBTS` (migration 180000), và `NoOfNight` cắt theo kỳ lọc của `COMPANY_OCCUPANCY_DETAIL` (migration 190000). DB test: 5/5 điều kiện công nợ và 2/2 kỳ công suất đạt. Đã backup tại `backend/storage/app/private/report_rollout_backup_20261126_175015/`, áp dụng đủ 13 migration báo cáo cho sáu chi nhánh, 78/78 procedure smoke đạt. Vẫn thiếu Master DB để chạy trực tiếp hai SP legacy và xác nhận từng dòng.

- 2026-11-26: Gemini phát hiện lỗi LA Free ở fixture ghép 3 bill DTX thật từ ba ngày khác nhau. Migration `2026_11_26_170000` sửa `Rate`/`StandardRate` của LA/BR theo `sp_206` và Free layout LA 8 cột khi không nhóm ngày, 7 cột khi nhóm ngày. DB test lên 275 migrations; fixture ghép trả `Quantity=3`, `Rate=66,666.67`, `StandardRate=100,000`, `Total=200,000`. Đọc trực tiếp `SP6001` xác nhận dòng giảm 100% và giảm một phần; DTX `vw_040.Total` dùng `TotalAmount` trực tiếp. Đã sao lưu và áp dụng đủ 11 migration báo cáo lên cả 6 chi nhánh, chạy lại 78/78 procedure thành công. Chưa thể tuyên bố 13/13 tương đương legacy vì `sp_078`/`sp_294` thiếu Master DB và các báo cáo khác chưa đối soát từng dòng trên cùng dữ liệu.

- 2026-11-26: Đã sao lưu metadata/procedure và áp dụng đúng 10 migration TC_BC_LT_01/02/03 lên 6 chi nhánh `pms_hkt1..hkt4`, `pms_data`, `pms_db`; mỗi DB có 13/13 report/template mặc định, 13/13 procedure chạy với tham số mẫu. Build FE, filter 8/8, renderer 14/14, LA 3/3, BR 2/2 đạt. Gemini đang thu thập bộ dữ liệu legacy đối ứng; chưa nghiệm thu 100% từng dòng.

- 2026-11-26: Đã xử lý các lỗi cấu trúc/tổng/định dạng xác định được từ legacy trong migration 160000, kiểm thử trước trên DB test (274 migrations), sau đó áp dụng 6 chi nhánh. LA/BR theo sản phẩm nhóm Loại→Ngày và có tổng từng cấp; 13 template mặc định dùng dấu phẩy qua CSS marker, các báo cáo khác không đổi. Chưa nghiệm thu cùng dữ liệu old↔new; sp_294/sp_078 vẫn thiếu môi trường legacy chạy được.

- 2026-11-26: Re-audit legacy xác nhận LA theo sản phẩm bán 8 cột, miễn phí 7 cột; template LA/BR và nhãn toggle đã cập nhật. Người dùng chốt công nợ 1 phiếu thu ↔ 1 hóa đơn. Ba migration 130000/140000/150000 đã kiểm thử trên DB test trước khi áp dụng tenant; chưa đạt đối soát 13/13 với legacy.

- 2026-11-26: Sửa UI `p_freeitem` cho ba báo cáo sản phẩm HK, khoảng trắng header `COMPANY_DEBT` V3, fallback ngày nghiệp vụ cho hai procedure công suất. Ba migration 130000/140000/150000 đã kiểm thử trên DB test cô lập `pms_reports_tc_bc_test_20261126` trước rollout chi nhánh.

- 2026-11-23: TC_BC_LT_03 đã có migration cô lập cho 9 báo cáo hóa đơn LA/BR/MB và hai template BR; không đổi API, UI dùng chung, schema hay import. Migration chưa chạy tenant; cần nghiệm thu ba baseline normal và ba baseline Free.

- 2026-11-21: TC_BC_LT_02 đã có migration metadata/template cô lập và command backfill snapshot bảo toàn ngày đã chốt; chưa chạy trên tenant. `COMPANY_OCCUPANCY` clone 11 cột mặc định, 14 cột khi có nhóm+bật chi tiết; không nhóm+bật chi tiết route sang `COMPANY_OCCUPANCY_DETAIL` 21 cột. Detail hiện có dòng `Chi nhánh` chỉ đọc cho user nhiều chi nhánh, vẫn chỉ chạy tenant hiện hành. Không sửa renderer/controller/route báo cáo dùng chung.

- 2026-11-20: Đăng ký / Day Use: sửa số đêm tại header từ `1` về `0` nay đồng bộ cờ ở theo giờ cho đúng các phòng `Booked (0)` đang theo ngày booking. Payload hiện có lưu `bookings.is_day_use` và `booking_rooms.is_day_use`, nên Kế hoạch phòng hiển thị Day Use sau reload. Không áp dụng cho ô số đêm từng phòng, room đang check-in/check-out, no-show, hủy hay lịch sử chuyển phòng; không đổi API/schema/import. Node regression 3/3 và frontend build đạt; cần UAT GAL5.

- 2026-11-20: TC_BC_LT_01 đã có migration clone report V2, chưa chạy database thật. Công nợ công ty dùng A4 dọc; công nợ đã thanh toán dùng A4 ngang. Không đổi schema/payment flow/generic report engine.

- 2026-11-19: Danh sách công việc: Đón tiễn khách đọc đúng từng dòng `bookings.shuttle_info[]` theo ngày và loại đã lưu; Dòng 530 Sinh nhật khách chỉ hiển thị khi ngày sinh lặp theo năm thuộc cả kỳ xem lẫn thời gian ở của phòng. Áp dụng cho khách, trẻ em/em bé; không đổi Đăng ký, Báo cáo, Checkout, schema hay import legacy. PHP lint đạt; PHPUnit bị chặn bởi lỗi bootstrap `backend/vendor/autoload.php`.

- 2026-11-19: Reset System DB đã chọn migration `2026_11_17_100000_add_soft_deletes_to_organization_departments.php`; `organization_departments.deleted_at` sẽ được tạo trước `RbacMatrixSeeder`, khớp model `OrganizationDepartment` dùng `SoftDeletes`. Không đổi model, seeder, API, dữ liệu import hoặc schema chi nhánh. PHP lint đạt; cần người dùng chạy lại reset vì lệnh này xóa dữ liệu.

- 2026-11-19: Dòng 222 Kế hoạch phòng chỉ tính tiền từ setup của đúng phòng trong Đăng ký (`booking_room_services`, chi tiết ăn sáng trẻ em và giá/giường phụ của phòng); không còn cộng bill từ Checkout/Hóa đơn. Không đổi API, backend, schema, dữ liệu, import legacy, Checkout, thanh toán hoặc cọc. Node regression 11/11 và frontend build đạt; cần UAT Booking thật có giá từng đêm và bill Checkout.

- 2026-11-18: TC_LT_03 — Date input dùng chung tự chọn vùng tháng sau khi nhập đủ ngày và vùng năm sau khi nhập đủ tháng. Áp dụng `SingleDatePicker`, `RoomInfoDatePicker`, bảng khách và bộ lọc Danh sách công việc; không đổi API, database, migration, import legacy, Room Plan hay logic nghiệp vụ. Node regression 32/32 và frontend build đạt; cần UAT thao tác gõ/sửa ngày trên browser.

- 2026-11-17: Room Map Buồng phòng đã in trực tiếp hai mẫu Nhân viên/Sup từ các phòng đang chọn; tình trạng lấy từ Room Map, thông tin nhân viên để trống và không còn mở In phân công phòng. Cần UAT hai mẫu với trạng thái phòng thực tế và trình duyệt cho phép pop-up.

- 2026-11-17: Form Thêm bill từ Tìm kiếm hóa đơn Buồng phòng post với ngữ cảnh HK và tải lại danh sách ngay sau khi thành công; giữ nguyên các bộ lọc hiện hành. Cần UAT quyền post và bill mới theo từng điều kiện lọc.

- 2026-11-17: Popup chi tiết hóa đơn Buồng phòng đọc `service_bill_id` để hiển thị snapshot giảm/tăng giá và thuế/phí; bill miễn phí được đánh dấu nổi bật. Cần UAT bill HK/FO, bill miễn phí và dòng âm.

- 2026-11-17: Tìm kiếm hóa đơn Buồng phòng đã bỏ điều kiện Mã ĐK ở FE/API; phòng, bộ phận, người dùng và outlet tiếp tục được lọc đồng thời bằng `AND`. Cần UAT dữ liệu bill HK/FO thực tế.

- 2026-11-17: Lost & Found đã tách quyền xem/tạo/sửa-xử lý/xóa ở FE và API; phiếu đã có dữ liệu xử lý hoặc giao nhận bị chặn xóa cứng. Cần UAT từng quyền tại Buồng phòng và Sơ đồ phòng; feature test chưa chạy được do thiếu `backend/vendor/autoload.php`.

- 2026-11-16: Tạo menu HK hiển thị sản phẩm theo dõi tồn chưa gán kho trong nhóm kiểm kê nội bộ và có nút In danh sách theo tab/bộ lọc; cần UAT chọn sản phẩm tại kho, chưa gán kho và in thực tế.

- 2026-11-16: Dòng 554 Menu HK đã có template Excel đa sheet cho sản phẩm, đơn vị tính và nhóm/outlet; cần UAT import file mới/cũ và chạy feature test sau khi khôi phục `backend/vendor/autoload.php`.

- 2026-11-16: Dòng 455 bill HK đã snapshot thuế/phí header theo cấu hình outlet thay vì về `0` khi detail có các mức khác nhau; cần UAT bill nhiều nhóm thuế và chạy lại feature test sau khi khôi phục `backend/vendor/autoload.php`.

- 2026-11-16: Dòng 453 post bill Buồng phòng đã cho sửa đơn giá đúng sản phẩm bật `flexible_price`; backend chặn giá sửa của sản phẩm cố định. Cần UAT HK/Checkout/Room Map và chạy lại feature test khi khôi phục `backend/vendor/autoload.php`.

- 2026-11-16: Dòng 454 menu post bill Buồng phòng đã sắp xếp theo ID danh mục/sản phẩm và có combobox tìm sản phẩm trong outlet đang mở; cần UAT tại Buồng phòng, Checkout và Room Map.

- 2026-11-13: Tìm kiếm chung hiển thị loading toàn hệ thống cho từng thẻ khi chuyển tab; cần UAT đổi tab nhanh Đăng ký/Phòng/Khách với mạng chậm.

- 2026-11-13: Dòng 500 đã chặn race tải cấu hình nhân bản tại modal dùng chung; cần UAT hai giá trị `IsCopyAllBooking` từ Đăng ký và Tìm kiếm chung.

- 2026-11-13: Dòng 502 Tìm kiếm chung đã bỏ các thao tác in/báo cáo/đồ thất lạc không có context; phiếu ăn sáng mở từ Đăng ký trong Lễ tân cho đúng một phòng đã chọn. Cần UAT luồng in với dữ liệu Booking thực.


- 2026-11-11: Dòng 151 Room Map tương lai đã triển khai dữ liệu dự kiến theo ngày xem cho lưới, thẻ Đến/Đi/Ở/OOO/OOS/Công suất và danh sách chi tiết. Cần UAT với dữ liệu chi nhánh thật.

- 2026-11-11: Chuyển phòng in-house đúng ngày checkout sang loại phòng đã hết AV nay kiểm tra ngày chuyển để áp dụng `AllowOverRoomTypeRoomKind`: giá trị `0` chặn, giá trị `1` yêu cầu xác nhận rồi mới chuyển. Không đổi API, schema, import, Room Night hay luồng cùng loại phòng. PHP lint đạt; `RoomMoveTest` chưa chạy được vì thiếu `backend/vendor/autoload.php`; cần UAT dữ liệu thực.

- 2026-11-11: Room Plan hiển thị lịch sử nguồn khi chuyển phòng (`booking_rooms.status = 100`) với thanh xám từ ngày đến đến ngày chuyển; thanh bị khóa toàn bộ thao tác và bị loại khỏi OCC/AV. Không đổi API, database, Room Map, Checkout hay import. Frontend build và 39 Room Plan node tests đạt; cần UAT dữ liệu thực.

- 2026-11-06: Kế hoạch phòng: Tạo Booking nhanh giữ riêng cờ Rate do người dùng nhập; Rate Code rỗng/khoảng trắng hoặc không có trong dropdown được coi là chưa chọn và không gửi; chỉ Rate nhập tay mới được lưu theo từng phòng, không tạo hoặc post Hóa đơn/RM.

- 2026-11-06: Dòng 470 — Day Use đã checkout không còn chiếm OCC/AV, chặn số phòng hay xuất hiện trong chi tiết OCC hiện hành của Availability; Room Plan bỏ thanh Day Use đã checkout và tính công suất theo `OCC / (phòng vật lý - OOO - OOS)`. Không đổi schema, API contract, import, billing, Checkout hay phòng qua đêm. Frontend build và PHP lint đạt; PHPUnit chưa chạy được vì `backend/vendor/autoload.php` không khả dụng.

- 2026-11-05: Dòng 517–519 Công ty đã thêm thông số runtime `CreateCompanyRequiredField`, gợi ý tên chỉ đọc khi thêm và luồng ẩn công ty đồng bộ an toàn đa chi nhánh. Cần chạy migration, test backend và UAT trước production.

- 2026-11-04: Báo cáo runtime — `ReportDataExecutorService` chuẩn hóa mảng scalar của tham số Store thành CSV trước khi bind Procedure; mảng rỗng thành `NULL`, mảng lồng bị trả lỗi validation. Khắc phục 500 `Array to string conversion` khi chạy `COMPANY_OCCUPANCY`; không đổi Procedure, dữ liệu hoặc kết quả scalar.

- 2026-11-04: Dòng 167 — Hai toggle Nhóm theo thị trường/Nhóm theo nguồn khách dùng metadata `selection_group`, chế độ `single`. Designer cấu hình bằng dropdown nhãn nghiệp vụ `Chọn một cùng`, không hiển thị mã kỹ thuật; runtime chỉ cho chọn một. Procedure giữ thứ tự nhóm tăng dần, doanh thu giảm dần trong nhóm theo PDF legacy.

- 2026-11-04: Designer báo cáo không còn yêu cầu nhập mã `selection_group`: dropdown `Chọn một cùng` dùng nhãn các toggle hiện có, tự lưu metadata loại trừ theo cặp. Card điều kiện hiển thị nguồn tác động Store/Template; field output và cấp/sort nhóm tiếp tục lấy từ `field_schema` ở Detail Table. `ReportDefinitionManagerModal` bảo toàn toàn bộ metadata đã có khi đồng bộ Store; không đổi Procedure hoặc runtime report.

- 2026-11-04: Dòng 167/166 — Đã thay nguồn lịch sử của Báo cáo công suất công ty sang snapshot bất biến sau Night Audit (`night_audit_company_occupancy_*_snapshots`); ngày hiện tại/tương lai vẫn đọc dữ liệu vận hành. Toggle `DT phòng bao gồm AS` trừ/giữ đúng một lần breakfast snapshot. `Hiển thị chi tiết` của Dòng 167 không chuyển Dòng 166; chỉ thêm ba cột điều kiện của cùng bảng. Không sửa seeder; đã nạp fixture cục bộ theo prefix `XAMPP_OCC_` để đối soát.

- 2026-11-02: Dòng 481 — Đã bổ sung kéo thả báo cáo đã xếp giữa các danh mục và kéo lên báo cáo khác để sắp xếp vị trí trong danh mục; form thêm/tìm kiếm dùng toàn bộ catalogue. Khi chuyển trong cùng module, node cũ được gỡ và chỉ giữ một node. Backend giữ transaction/validation hiện có, thêm test lưu–reload và bảo toàn module khác. Cần UAT cấu hình menu.

- 2026-11-02: Dòng 475 — Danh sách công việc phòng đi đã bổ sung reservation chưa nhận phòng (`booking_rooms.status = 0`) có `arrival_date = departure_date = ngày xem` vào nhóm chưa trả và tất cả; phòng đặt qua đêm không bị đưa vào. Không đổi schema, import, quyền, route hoặc giao diện. PHP lint đạt; PHPUnit bị chặn do PHPUnit không mở được `backend/vendor/autoload.php`. Cần UAT Room Map/Danh sách công việc/export.

- 2026-11-02: Dòng 472 — Room Map quản lý listener phím tắt theo lifecycle `active/deactivated`, tránh instance Room Map đã cache dùng `lastFocusedRoom` cũ để đổi nhầm phòng. Không đổi API, database, quyền, trạng thái phòng hoặc import; frontend build đạt. Cần UAT chuyển qua lại giữa Đặt phòng/Lễ tân/Buồng phòng với phím `1/2/3`.

- 2026-11-02: Đã triển khai patch cuối cho `COMPANY_OCCUPANCY` và `COMPANY_OCCUPANCY_DETAIL` theo hai PDF legacy. Summary dùng layout 12 cột landscape; detail dùng layout 11 cột portrait nhóm theo công ty; procedure detail vẫn giữ 21 trường nghiệp vụ và thêm alias trình bày. `Hiển thị chi tiết` chuyển view trong cùng tab qua metadata liên kết; không sửa seeder.

- 2026-11-02: Đã thêm fixture test-only `CompanyOccupancyLegacyPdfFixture.php`, cập nhật template reference, adapter alias tương thích ngược và migration `2026_11_02_100000_finalize_company_occupancy_legacy_pdf.php`. PHP lint, fixture render, adapter test và frontend build đạt; runtime MySQL chưa xác minh vì local socket bị chặn.

- 2026-11-02: Đã thêm `backend/database/testing/company_occupancy_xampp_test_data.sql` để tạo dữ liệu tạm cho cả nhánh quá khứ và tương lai, gọi hai procedure, kiểm tra đối soát và cleanup theo prefix `XAMPP_OCC_`; không thay đổi seeder.

- 2026-11-02: Đã triển khai lại migration final cho `pms_hkt1` vì migration đã ghi nhận nhưng procedure runtime còn bản cũ. Sửa `ONLY_FULL_GROUP_BY` trong `rpt_company_occupancy` bằng bảng tạm group rows; xác nhận summary chạy đủ 6 chế độ nhóm, detail trả dữ liệu và metadata left panel có `visible_when`/`maps_to`/`linked_report_code`. Chỉ ảnh hưởng hai báo cáo công suất công ty.

- 2026-11-02: Thêm migration repair idempotent `2026_11_02_110000_repair_company_occupancy_legacy_pdf.php`; chỉ gọi lại migration final khi routine/field/UI metadata của hai báo cáo còn thiếu contract, tránh bỏ sót branch đã ghi nhận migration nhưng runtime còn procedure cũ.

- 2026-11-02: Báo cáo công suất công ty và chi tiết: bổ sung eligibility legacy trong procedure chỉ lấy booking `is_availability=1`, loại phòng nội bộ/phòng ảo `0%` khỏi Room Available và dữ liệu báo cáo. Metadata nhóm hỗ trợ đúng `Ngày + Thị trường`/`Ngày + Nguồn khách`; thị trường và nguồn khách loại trừ lẫn nhau. Chỉ ảnh hưởng 2 report này và generic metadata handler của ReportsPage.

- 2026-11-02: Dòng 464 — Cấu hình menu báo cáo đã mở rộng thêm location `management` cho module `/reports` (Báo Cáo Quản Lý). Header `/reports` dùng đúng cây menu cấu hình và route mở báo cáo vẫn là `/reports?report=CODE`; migration `2026_11_02_090000_add_management_report_menu_location.php` chỉ bổ sung location cho report đang `show_in_menu=true`, giữ nguyên location/quyền cũ, không đổi F&B, schema hoặc import. Đã bổ sung test backend; cần chạy migration trên branch và UAT cấu hình menu/quyền.

- 2026-10-30: Menu Báo cáo đã hỗ trợ cây danh mục nhiều cấp trong cấu hình và dropdown header; cần UAT thao tác cấu hình/lưu/mở menu nhiều cấp trên các module Đăng ký phòng, Lễ tân và Buồng phòng.

- 2026-10-26: Dòng 407 Màu nền hệ thống đã chuyển sang cấu hình dùng chung; cần chạy migration và UAT đổi màu bằng tài khoản quản trị, sau đó kiểm tra tài khoản thường và phiên đăng nhập mới.

- 2026-10-26: Dòng 402 Sơ đồ phòng đã thay định vị popup Ghi chú theo chiều cao thực tế; cần UAT các hàng đầu/cuối với ghi chú ngắn/dài.

- 2026-10-26: Dòng 404 đã cache UI trong phiên SPA cho Tìm kiếm chung, Ghi log, Khóa phòng, In phân công HK và Room Map; cần UAT chuyển qua lại giữa Đặt phòng/Lễ tân/Buồng phòng và xác nhận loading lần tải đầu.

- 2026-10-26: Dòng 403 Báo cáo đã giữ workspace qua reload bằng IndexedDB theo user/chi nhánh/phân hệ; thanh tab có scrollbar ngang và hỗ trợ bánh xe chuột. Cần UAT rời, quay lại và reload để xác nhận tab, điều kiện và HTML đã render không bị mất.

- 2026-10-23: Dòng 430 Room Plan đã triển khai; cần UAT tạo Booking nhanh ngày hệ thống với phòng Sẵn sàng, Chờ kiểm tra và Phòng bẩn, đối chiếu Sơ đồ phòng.

- 2026-10-23: Dòng 161 Room Plan đã triển khai; cần UAT Booking nhanh với giá chuẩn 0, nhiều loại phòng, đổi công ty sau khi nhập giá và Rate Code theo ngày.

- 2026-10-23: Dòng 95 Room Plan đã triển khai; cần UAT tooltip với Booking có cọc DPR, thanh toán đã dùng cọc, thanh toán trước AP và chuyển cọc nội bộ.

- 2026-10-23: Room Plan GAL4 đã chặn cộng trùng bill giữa relation phòng và Master; cần tải lại Room Plan để UAT dữ liệu runtime.

- 2026-10-23: Dòng 392 đã triển khai; cần UAT Room Map với Day Use chưa check-in trên ngày nghiệp vụ thực tế.

- 2026-10-23: Dòng 323 đã triển khai xác nhận post tiền phòng khi check-in Day Use cùng ngày; cần UAT với dữ liệu thực tế trước khi coi là hoàn tất production.

- 2026-10-22: Dòng 363 đã tách ba chỉ báo buồng phòng khỏi trạng thái vòng đời phòng ở source; cần chạy migration và nghiệm thu Room Map với dữ liệu thực tế trước khi coi là hoàn tất production.



## Recent Changes
- 2026-12-24: `backend/app/Console/Commands/ResetMultiDbCommand.php` bổ sung `dropStoredProcedures(Connection $connection, string $dbName)` chạy sau xác minh `SELECT DATABASE() === $dbName` và trước `db:wipe`/`migrate:fresh` cho driver `mysql`/`mariadb`, escape backtick và gọi `DROP PROCEDURE IF EXISTS \`{$dbName}\`.\`{$routineName}\`` qua `unprepared()` trên write PDO. Thêm `backend/tests/Feature/ResetMultiDbCommandTest.php` (4 ca).

- 23/12/2026 • 611, 616, 618, 625, 626, 628, 629 qua 48 ca, 21 ca từng lệch. Hồi quy 68 mục khớp 172 + 434 + 39. [frontdesk_16_adjustments.md](docs/reports/frontdesk_16_adjustments.md)

- 2026-12-17 | PMS-CONTEXT: Lệnh mở phiên chỉ đọc, kiểm độ mới của Graphify, dẫn tới kiểm thử phù hợp. Thêm `source_refresh.py` (so bản và ghim có xác nhận), `pms_handoff.py` (bàn giao cục bộ) và `premerge_check.py` (kiểm tra theo phạm vi). Bản Excel Downloads kiểm tra lần này khớp bộ b46fea2d3b4f1d6c.

- 2026-12-17 — `docs/tools/excel_row_reader.py` đọc XLSX cục bộ, tìm địa chỉ ô, đối chiếu SHA-256, ô gộp, công thức, ghi chú và ảnh neo. Đạt 10/10 ca `python -B -X utf8 docs/tools/tests/test_excel_row_reader.py -v` và 8/8 ca CLI context khi có bộ ghim. Đối chiếu được 10 tab checklist, 105 tab reports và mã SHA-256 ảnh neo E5 trong tab LỖI BÁO CÁO.

- 2026-12-17 — `context.py` lập bản đồ theo HEAD, tìm cả test frontend và tài liệu cục bộ, kiểm riêng phiên bản Excel FO-CHK-BULK ngoài repo. Đạt 7/7 ca `python -I -B -X utf8 docs/context/tests/test_context.py -v` với PMS_CONTEXT_SOURCES, gồm kiểm hai SHA-256 và trường hợp sai nguồn.

- 2026-12-16 — Task 526: `CreateRegistrationPage.vue` phân biệt kỳ lưu trú đã lưu với đêm gia hạn và bỏ cờ giữ giá khi chủ động chọn mã khác. `BookingController.php` bảo toàn giá 0đ và tìm dòng RM theo ngày, kể cả khi khôi phục dòng chưa post bị xóa mềm. `RateSetup.vue` tải ngày nghiệp vụ và danh mục phòng trước khi chọn mã mặc định. Không đổi API/schema/import.

- 2026-12-14: Tạo Menu dùng một ô Thêm với mã `hk.create_menu.add`, chấp nhận mã `.create` giai đoạn chuyển tiếp và hợp nhất quyền cũ khi đồng bộ RBAC. Nhập Excel yêu cầu quyền Thêm tại màn Tạo Menu. Kế hoạch phòng giữ đủ một ô cho Day Use chưa ở/đang ở, hiển thị lượt đã trả theo giờ ở Xem ngày và nửa ô ở Xem đêm.

- 2026-12-14: Thêm hai migration chi nhánh cho chuỗi chuyển phòng, số đêm, giờ trả thực tế, BF, tổng loại phòng và ba mẫu chuẩn. `ReportsPage.vue` chỉ ẩn số dòng/cột cho `CANCELLED_ROOMS`. Procedure Phòng Hủy giữ quy tắc lọc lịch sử theo Ngày hủy và trạng thái theo Ngày đến.

- 2026-12-14: Hoàn thiện bổ sung dòng 501 tại [`RoomOccupancyStatisticsService.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/app/Services/RoomOccupancyStatisticsService.php), [`RoomMapPage.vue`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/src/pages/reservation/RoomMapPage.vue), [`extract-i18n.mjs`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/scripts/extract-i18n.mjs), [`ui-strings.json`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/data/i18n/ui-strings.json), [`en.json`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/database/data/i18n/en.json), [`RoomMapPopupStatistics501Test.php`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/backend/tests/Feature/RoomMapPopupStatistics501Test.php), [`roommap-stats-150-151.test.js`](file:///c:/Users/Nguyen%20Tho%20Thang/OneDrive/Desktop/PMS/PMS/frontend/tests/roommap-stats-150-151.test.js), không làm ảnh hưởng Dashboard, báo cáo `ROOM_FORECAST` hay màn hình cấu hình `RoomClass`.

- 2026-12-14: `GET /api/rooms` lọc lượt theo ngày nghiệp vụ bằng mốc trước ngày kế tiếp và ngày đi từ ngày xem, hỗ trợ giá trị ngày có phần giờ. Ca Day Use ghim ngày nghiệp vụ và xác nhận sau check-in hiện Đang ở, vẫn thuộc phòng chờ trả và bị trừ khi dự báo cuối ngày. Xác minh `CheckoutDate` ở múi giờ nghiệp vụ.

- 2026-12-14: Popup Thống kê đếm Trả phòng sớm theo lượt, dùng tập lượt đang ở hoặc đặt đến đúng ngày cho Khách lẻ/Khách đoàn, cộng người lớn vào Pax của ba dòng trên, trừ cả OOO/OOS khi tính Phòng trống. Chế độ API mặc định dùng quy tắc hiện có. Chi tiết `.codex/docs/reservation/room_map_statistics.md`.

- 2026-12-14: Migration chi nhánh `2026_12_14_110000` được ghi nhận trên `pms_hkt1`, bổ sung hai cột nullable `room_classes.legacy_is_day_use` và `bookings.legacy_walk_in`. Đợt áp dụng chỉ chạy migration này và kiểm tra dữ liệu hiện có.

- 2026-12-14: Dòng 501 giới hạn COMP ở mã `FOC` giá 0, kiểm tra ngày đến bằng ngày đi cho Day Use, đếm phòng và khách theo lượt cho Day Use/Đặt phòng trong ngày. Migration chi nhánh `2026_12_14_110000` và import SSMS bảo toàn `SP1100.IsDayUse` và `SP2000.WalkIn` cho riêng popup.

- 2026-12-14: Dòng 150 nhận nguồn vãng lai `WI`/`WALKIN`, bổ sung số phòng/khách gia hạn, dùng tập phòng dự kiến ở không gồm COMP/HU cho Khách lẻ/Khách đoàn và chỉ đếm ba mã nhóm buồng phòng hợp lệ. Giữ công thức và các trường Dashboard đang sử dụng. Chi tiết `.codex/docs/reservation/room_map_statistics.md`.

- 2026-12-14: Migration `014500` chuẩn hóa thụt lề riêng của khai báo `READS SQL DATA` trước khi so khớp hai procedure snapshot Công suất công ty. SQL của chúng được giữ trong cả up lẫn down. Bản vá SQL cũ và các báo cáo khác vẫn qua bước kiểm tra hiện có. Chi tiết `.codex/docs/reports/company_occupancy.md`.

- 2026-12-14: Thêm migration riêng của System DB để mở rộng `permissions.action` và bổ sung cột quyền màn hình còn thiếu trước seed. Danh sách migration chi nhánh hiện có, dữ liệu quyền và các bảng gán quyền được giữ nguyên trong kiểm thử.

- 2026-12-08 — Task 531 cắt thanh lịch sử ở đầu ngày chuyển. Đoạn trước ngày chuyển vẫn hiện và không giữ ô hay tính OCC/AV. 65 kiểm thử frontend, build và phát lại GAL3 trên Chrome ở ba module đều đạt.

- 2026-12-08: Xuất đủ 56 bảng từ mỗi nguồn SSMS. Chia ba tệp hóa đơn DTX thành lô để xử lý giới hạn bộ nhớ khi nạp. Kiểm sau nạp 30/30 lượt đếm khớp SSMS, không còn Register ID đủ điều kiện backfill. Checksum cấu hình báo cáo, mẫu và routine giữ nguyên.

- 2026-12-08: `008000` cập nhật riêng metadata nhóm VIP. `011000` chỉ đổi format và kiểu ô Mã HĐ của D318. `012000` bổ sung marker Excel từ format số đã khai báo ở tám mẫu HK. Kiểm rollback và giữ cấu hình/mẫu ngoài phạm vi đạt bằng SQLite trong bộ nhớ.

- 2026-12-08: Migration `008000` đồng bộ cấu hình nhóm VIP; `009000` thêm alias `CheckoutDateDisplay` và bảo vệ rollback khi mẫu còn dùng; `010000` vá bảng Khách đã trả phòng theo ngày và tổng. Giữ mẫu của báo cáo khác và lớp Viewer, Designer, Export dùng chung.

- 2026-12-08: Bổ sung `markets` và `rate-codes` vào validation lưu bộ lọc sau khi người dùng duyệt `ReportDefinitionController.php`. Migration `005000` khai báo `p_outlet` tùy chọn, `006000` lọc ngày đến đăng ký hoặc lượt thuê và chuẩn hóa `TimePayment`, `007000` đổi lookup ca/bộ phận cho hai báo cáo Thu ngân. Không đổi bảng nghiệp vụ, mẫu, import hay API route.

- 2026-12-08: Giữ khoảng tùy chỉnh của D334 trong `ReportsPage.vue`. Thêm lookup riêng cho D352 trong `ReportLookupController.php` và `ReportDefinitionController.php`. Các migration riêng sửa chọn phòng, báo cáo checkout sớm, ăn sáng, đặt cọc, phân bổ thanh toán, lọc hủy và khung giờ của `TOTAL_REVENUE`. Controller mặc định ngày nghiệp vụ cho request D355 thiếu tham số mới. Kiểm thử tương thích, render và chữ ký PDF/XLSX của D355 đạt trên schema tạm. Giữ báo cáo `REVENUE_ARMY` riêng theo quyết định nghiệm thu D354.

- 2026-12-07: Migration `150000`–`156000` giữ phòng gốc và chia All/Post/Free/Correct của HK, hiển thị bảng tổng hợp dịch vụ, nhận giá RM theo đêm nhập legacy, bổ sung điều kiện miễn phí và tiêu đề mẫu sản phẩm, nối checkbox Công ty của Thu ngân và giới hạn tra bill theo ngày của Doanh thu. DTX Night Audit chạy dưới 1 giây ở tầng SQL thử, ca Navy Doanh thu ngày cũ trả 75 dòng. Kiểm chạy lại và rollback, giữ procedure của hai báo cáo đối chứng. Không đổi API, schema, import hay màn hình chung.

- 2026-12-07: Migration `100000` sửa tra phòng thuê dạng chuỗi và nhánh dự phòng mã thanh toán; `101000` nhận chi tiết HK `Deleted=0/2` và bill giảm hết còn hoạt động chưa thanh toán; `102000` ưu tiên `CheckoutDate` cho Thống kê mã giá; `103000` áp khung giờ checkout cho Doanh thu theo ngày đi. Kiểm chạy lại, rollback và cách ly procedure. Không đổi API, FE, schema hoặc import.

- 2026-12-03: `ResetMultiDbCommand::resetSingleDb()` xác minh tên database trên kết nối ghi. Khi schema đã có bảng và thiếu bảng lịch sử migration, lệnh dọn bảng trên chính kết nối đã chọn trước khi gọi `migrate:fresh`.

- 2026-12-03: Bỏ ba dòng thừa trong migration `2026_11_27_105000` gồm phép gán danh sách mẫu lặp, nhánh `if` chưa đóng và khóa `css` trùng. Luồng đồng bộ mẫu, marker số và checkbox báo cáo được giữ lại.

- 2026-12-03: Migration `2026_12_03_170000` sửa nguồn dự phòng ngày nghiệp vụ báo cáo tuần, `171000` chỉnh CSS Designer theo từng mẫu lỗi và `172000` sửa CSS chú giải PDF Tổng doanh thu. Kiểm tra fingerprint và liên kết báo cáo trước khi ghi mẫu. Chạy lại, rollback, bảo vệ mẫu tùy chỉnh và đối chiếu mẫu ngoài phạm vi đạt trên sandbox.

- 2026-12-03: Migration `2026_12_03_151000` tính `RoomDepartureDate` từ ngày đến và `NumOfDays` trong riêng `rpt_cancelled_bookings`. Kiểm thử cả hai chế độ, kỳ rỗng, ngày dự phòng, chạy lại và rollback đạt. PHP 27/27, 166 assertions.

- 2026-12-03: Thêm `CANCELLED_BOOKINGS_DESIGNER_V2` và migration `2026_12_03_140000` có guard dấu vân tay mẫu chuẩn, chuyển mặc định riêng cho báo cáo Hủy đăng ký và giữ mẫu cũ để rollback. Không đổi procedure, API, dữ liệu, import hay bundle phục vụ. PHP 26/26, frontend build cô lập và Designer round-trip đạt. Dataset tổng hợp 66 dòng, chi tiết 549 dòng giữ thứ tự mẫu gốc.

- 2026-12-02: Sửa hai file đã duyệt (`ReportsPage.vue`, `HousekeepingInvoiceFilters.vue`); giữ guard snapshot và các sửa timeout/12px có sẵn. Thêm regression setup/watchers thực với network/timer/lifecycle giả lập và test filter schema/hidden; kiểm pagination/HK contract. Cập nhật workspace docs và phạm vi duyệt, giữ các thay đổi khác trong working tree.

- 2026-12-02: `TemplateEditorModal.vue` chuẩn hóa boolean object về `parameters.<name>` + truthy/falsy, giữ string/no-condition; chỉ ép font con khi có marker tường minh. `ReportExportService::word()` lọc XML 1.0, escaping trong callback với finally restore, dùng label header mà giữ name đọc rows; PDF/XLSX không đổi. `ReportsPage.vue` chỉ đổi hai vị trí chữ 10px thành text-xs. Thêm regression FE compiler→PHP renderer và DOCX XML/text/Settings; cập nhật tài liệu Designer. Hai test regex FE cũ fail đã tái lập trên HEAD, không sửa ngoài phạm vi.

- 2026-12-01: User duyệt sửa timeout execute và cập nhật docs/memory. `POST /api/report-definitions/{id}/execute` thêm Axios config `{ timeout: 120000 }`, đồng bộ thời gian chờ browser với export; giữ nguyên xử lý response/loading/lỗi. Phạm vi source chỉ `frontend/src/pages/reports/ReportsPage.vue`; không tăng timeout HTTP toàn cục.

- 2026-11-30: User duyệt bổ sung `ReportExportService.php` và chỉ timeout export trong `ReportsPage.vue` sau khi đã xem phạm vi ảnh hưởng. Regex cũ bỏ chunk khi HTML 2.56 MB vượt PCRE backtrack limit 1,000,000. Helper DOM mới bảo toàn hash nội dung 1,747 hàng tbody/tfoot, chia 2 thành 13 bảng; prototype xuất PDF hợp lệ 633,531 bytes, ~46 giây/600 MB. Năm ca XLSX lớn ghi file hợp lệ; đối chiếu đầy đủ 709 ô OOO giữ giá trị/kiểu/style/page settings, build 16.29 giây → 0.17 giây. HKT1 kiểm tra read-only: năm procedure chỉ được report tương ứng tham chiếu; 0/14 migration Nov27 đã áp dụng. Không migrate HKT1.

- 2026-11-30: User duyệt sửa `ReportSpreadsheetExportService.php`, bổ sung A3 trong `TemplateEditorModal.vue` và tài liệu memory/mapping. Giữ logic SQL ngoài report được giao, không sửa schema/model/import/Booking/Checkout. Menu chỉ thêm location, không đổi quyền/trạng thái; Revenue đọc owner RM gốc/non-RM hiện tại; sp_125 giữ chiều ASC/DESC đảo legacy; sp_046 chỉ sửa JOIN và giữ công thức tiền header theo detail. Có test hồi quy style/merge/numeric/cache reset, metadata ngoài phạm vi, truy vấn SQL và thực thi MySQL. Diff chuẩn bị review ở `docs/patches/`; không ghi đè các sửa đổi đã có của đồng đội.

- 2026-11-27: Sửa compiler của 5 reference template báo cáo để giữ metadata số từ Designer AST vào `content_html`; migration 097000 bỏ qua template khác bản chuẩn. XLSX từ JSON golden v2 đã ẩn danh: Departure 168 dòng → 2873 ô số/0 chuỗi tiền; Reception Revenue 193 dòng → 203/0; Deposits Summary 180 dòng → 186/0. Hai mẫu còn lại thử với dữ liệu tổng hợp. `TcBcLt04ExportCompatibilityTest` báo 3 test/27 assertion đạt; tiến trình PHPUnit vẫn trả exit code 1.

- 2026-11-27: Thêm 8 migration chỉ cho báo cáo trên connection hiện tại: 090000–097000. Hai service xuất file được duyệt sửa để hỗ trợ A3 và ô số XLSX; renderer HTML, UI/API dùng chung được duyệt sửa cho A3, khung 300px, giữ module khi mở BK và metadata cascade giờ ca. `ROOM_RATE_STATISTICS` định dạng ngày `dd/mm/yyyy`. `TcBcLt04ExportCompatibilityTest` báo 3 test/27 assertion đạt và `TemplateRendererServiceTest` 14/53 đạt (tiến trình test vẫn trả exit code 1); 4 test phân trang và build FE đạt. Không đổi bảng, FK, model, import.

- 2026-11-26: Thêm migration report-specific `2026_11_26_200000` và `210000`, script kiểm thử fixture và rollout chỉ định hai migration. Backup metadata/procedure tại `backend/storage/app/private/report_rollout_backup_20261126_190355/`; không đổi schema, import, form, renderer, template hoặc file mã dùng chung. Tài liệu báo cáo hủy đăng ký và đưa đón đã cập nhật.

- 2026-11-26: Thêm `SELF_COLLECTION_REVIEW.md`, raw SELECT legacy chỉ đọc cho hủy phòng/đăng ký, bốn kết quả báo cáo người bán và ba case hủy phòng/VIP trên DB test. Xác minh hai HTTP 422 trước đó do script gửi `p_filter_mode` chuỗi thay vì số 1/2; hai case `CANCELLED_ROOMS` cũng gửi `p_view_type`/`p_division` ngoài lựa chọn UI. Không đổi mã ứng dụng, schema, import hoặc DB vận hành.

- 2026-11-26: Lưu SQL `sp_078` người dùng gửi vào `.codex/docs/reports/evidence/user_supplied_20261126/`; lập `contract_review.md` cho hai báo cáo. Migration 180000 chỉ dựng lại procedure công nợ đã thanh toán; 190000 chỉ dựng lại procedure công suất chi tiết. Adapter công nợ chỉ bỏ chặn số dư âm. Không đổi bảng, import, luồng thanh toán, API hoặc UI dùng chung.

- 2026-11-26: Backup mới của sáu DB tại `backend/storage/app/private/report_rollout_backup_20261126_171126/`; rollout riêng migration 170000 giữ nguyên migration khác. Mẫu LA Free chọn bảng 8/7 cột theo trạng thái nhóm ngày. Gemini ghi nhãn toggle không đổi nhưng ảnh bằng chứng cho thấy nút còn tắt; metadata DB test có `active_label=Miễn phí`, kiểm thử FE đã xác nhận bật/tắt đổi nhãn. File script audit của Gemini đã chuyển tài khoản thử nghiệm sang biến môi trường để không lưu credential.

- 2026-11-26: Backup riêng từng chi nhánh tại `backend/storage/app/private/report_rollout_backup_20261126_164421/` gồm metadata và định nghĩa 64–65 procedure. Rollout chỉ chọn 10 migration báo cáo, tránh migration khác đang chờ; cả 6 DB xác nhận 10/10 migration và 13/13 template mặc định có marker dấu phẩy. Smoke test 78/78 lượt procedure đạt, không seed/import dữ liệu.

- 2026-11-26: `TemplateRendererService` đọc marker `pms-number-format:legacy-comma` trong CSS từng template, format số bằng dấu phẩy; format mặc định của template khác giữ dấu chấm. Migration 160000 thêm marker cho đúng 13 template và cập nhật LA/BR ProductTypeId + tên nhóm, tổng Loại/Ngày; MB đổi thứ tự nhóm Loại→Ngày. Trên DB test xác nhận 13/13 template mặc định có marker, LA/BR procedure chạy, LA nhóm ngày tắt/bật có 2/3 dòng tổng. Unit renderer 14/14, LA 3/3, BR 2/2, MB 2 đạt/1 bỏ qua.

- 2026-11-26: LA theo sản phẩm có bố cục 8/7 cột theo `p_freeitem`, footer Tổng Tiền; BR theo sản phẩm có tổng cuối; COMPANY_DEBT V3 format tổng nhóm; HK toggle đổi nhãn Hàng bán/Miễn phí. Migration 150000 đồng bộ đúng ba template và metadata của ba report. Unit LA/BR 4/4, filter FE 8/8, frontend build đạt; DB test xác nhận LA bán/miễn phí 8/7 cột. Không đổi schema/import/payment flow.

- 2026-11-26: `HousekeepingInvoiceFilters.vue` nhận `pill-toggle` duy nhất cho `p_freeitem`; test 8/8 và frontend build đạt. Template công nợ V3 thêm khoảng trắng `Nhân viên`/`Ngày`. Trên DB test, công suất tương lai 05/09/2026 trả 1 đêm/1.400.000, khoảng 05–06/09 trả 2 đêm/2.800.000; snapshot 20/08 vẫn trả 3 dòng.

- 2026-11-23: TC_BC_LT_03 tạo lại procedure LA/BR/MB theo `sp_125`/`sp_202`/`sp_206`; thêm trường Status/HTTT, giữ Master để trống Phòng, cho `All` bao gồm Free/Correct và chuẩn hóa lọc sản phẩm. BR theo sản phẩm có đủ Thành Tiền/Giảm Giá/Tổng Tiền. Hồi quy 37/37 test Housekeeping đạt; migration chưa chạy database.

- 2026-11-21: TC_BC_LT_02 thêm routing metadata `view_mode_when` generic trong `ReportsPage.vue`, context control `branch-context` chỉ đọc, lookup `markets` theo tenant, template 11/14/21 cột, alias RM/Revenue adapter và Night Audit tách EB/ER trước Revenue. PHP lint và frontend build đạt; migration chưa chạy.

- 2026-11-20: `CreateRegistrationPage.vue` đồng bộ `hourly` chỉ khi người dùng sửa **Số đêm** ở header về `0` và ngày đến = ngày đi; serializer sẵn có truyền `is_day_use` cho từng phòng. Thêm helper/test `booking-header-day-use`; test Node 3/3 và `npm run build` đạt. Backend `BookingController`/Room Plan không sửa vì contract lưu và reload hiện có đã đúng khi nhận cờ Day Use.

- 2026-11-20: Thêm procedure V2, metadata động và Design Template V2 riêng cho `COMPANY_DEBT`/`PAID_COMPANY_DEBTS`; giữ source code để adapter hiện hữu tiếp tục chạy, giữ template cũ để rollback. Sửa adapter company summary không nhân PaidAmount khi một payment bao nhiều invoice.

- 2026-11-19: `ShiftWorkController` bỏ cách đọc sai `shuttle_info.pickup/dropoff` và ngày Booking; trả dữ liệu từ từng row `shuttle_info[]`, giữ nguyên payload và Báo cáo đưa đón. Sinh nhật lọc theo giao của khoảng tìm kiếm và `booking_rooms.arrival_date/departure_date`, đồng nhất quy tắc Alert. Thêm test hồi quy đưa đón nhiều dòng và sinh nhật ngoài/đúng thời gian ở.

- 2026-11-19: `database_domains.system_migrations` bổ sung migration soft delete của `organization_departments`; khắc phục lỗi `db:reset-all --seed-all` dừng tại `RbacMatrixSeeder` vì thiếu cột `deleted_at` sau `migrate:fresh` System DB. Không chạy reset tự động do đây là thao tác phá hủy dữ liệu.

- 2026-11-19: Dòng 222 — `room-plan-amounts.js` loại hoàn toàn `service_bills`, `master_service_bills` và bill owner hiện tại khỏi phép tính Room Plan. `RM` theo ngày ưu tiên snapshot `total_amount` của setup, fallback `rate × quantity`, và chỉ fallback giá phòng cho đêm không có setup; dịch vụ/EB/ăn sáng trẻ em chỉ lấy setup Đăng ký của đúng phòng. Bổ sung regression bill Checkout lớn không được cộng, giá từng đêm, Day Use, phòng chuyển và phòng hủy. `npm run build` đạt.

- 2026-11-18: TC_LT_03 — `room-info-date-utils.js` bổ sung resolver vùng nhập ngày/tháng/năm; `SingleDatePicker`, `RoomInfoDatePicker`, `GuestInfoModal` và `ShiftWorkPage` chỉ đặt lại selection khi người dùng đang nhập, không làm lúc xóa/sửa năm. Bổ sung 2 regression test điều hướng vùng; `node --test tests/room-info-date-utils.test.js tests/room-plan-amounts.test.js` đạt 32/32 và `npm run build` đạt. Không đổi API, schema, migration, dữ liệu, import legacy, Checkout, Room Map hoặc Room Plan.

- 2026-11-17: Dòng 515 — `RoomMapPage.vue` thay luồng In Worksheet mở `PrintTasksTab` bằng menu `In mẫu nhân viên`/`In mẫu Sup` và bản xem trước trực tiếp. Bản in chỉ đọc các phòng đã chọn, lấy trạng thái thực tế tại Room Map, để trống Nhân viên/Supervisor và không đổi API, quyền, phân công, database, schema hoặc import legacy. `room_map_printing.md` ghi nhận ràng buộc; cần UAT hai mẫu và popup trình duyệt.

- 2026-11-16: Tạo menu/kiểm kê Buồng phòng — `InventoryCheckController` tách sản phẩm theo dõi tồn đã gán đúng kho và nhóm chưa gán kho để người dùng chọn kiểm kê nội bộ theo đúng rule legacy, không tự gán kho hoặc tạo dòng kiểm kê. `CreateMenuTab.vue` ghi rõ kho tùy chọn và bổ sung in danh sách menu đang hiển thị. PHP lint, frontend build và diff-check đạt; PHPUnit bị chặn do thiếu `backend/vendor/autoload.php`. Không đổi schema, migration, API route, post bill, Checkout hoặc Room Map.

- 2026-11-16: Dòng 554 — `ProductController` xuất Excel Menu HK gồm các sheet `Sản phẩm`, `Đơn vị tính`, `Nhóm sản phẩm`; cột `Tiền tệ` đổi thành `Mã Đơn Vị Tính`. Import template mới xác thực toàn bộ ID nhóm/mã đơn vị trước transaction và trả lỗi theo dòng, còn CSV/XLSX một sheet cũ vẫn giữ luồng nhập cũ. Bổ sung feature test export/import; không đổi route, UI, schema, model, migration hoặc import production từ legacy.

- 2026-11-16: Dòng 455 — `postHousekeepingBill` lấy `ServiceCharge`/`SpecialTax`/`Tax` của `service_bills` và `BillServicesCharge`/`BillSpecialTax`/`BillTax` của `housekeeping_service_bills` từ default của đúng outlet. Tỷ lệ detail và tổng bill không đổi. Bổ sung hồi quy bill hai sản phẩm khác thuế; PHP lint/diff-check đạt, PHPUnit bị chặn do thiếu `backend/vendor/autoload.php`. Không đổi schema, API, import legacy, thanh toán hoặc bill lịch sử.

- 2026-11-16: Dòng 453 — `PostBillHousekeepingTab.vue` giữ đơn giá bill độc lập với `products.price`, chỉ mở input định dạng tiền cho sản phẩm `flexible_price`; tổng/giảm/phụ thu/payload dùng giá dòng bill. `BookingRoomServiceController` xác thực lại Product và trả `422` khi request đổi giá sản phẩm cố định ở post bill mới; điều chỉnh bill cũ không đổi. Node regression 8/8, PHP lint và `npm run build` đạt; PHPUnit bị chặn do thiếu `backend/vendor/autoload.php`. Không đổi schema, route, import legacy, thanh toán hoặc bill lịch sử.

- 2026-11-16: Dòng 454 — `PostBillHousekeepingTab.vue` sắp xếp `product_categories.id` rồi `products.id`, không còn sắp xếp ABC; combobox tìm theo tên/mã sản phẩm chỉ lọc outlet hiện hành và không tự thêm dòng bill. Không đổi API, payload, database, thuế/phí, quyền, No Post hay import legacy. Node regression 7/7 và `npm run build` đạt.

- 2026-11-13: `GeneralSearchPage.vue` reset kết quả/meta khi đổi thẻ và gắn ngữ cảnh thẻ cho request tìm kiếm để chặn response cũ. Không đổi API, dữ liệu hoặc thao tác. `npm run build` đạt.

- 2026-11-13: Dòng 500: `CopyModal.vue` tải cấu hình trước khi hiển thị nhánh copy, khóa xác nhận lúc tải/lỗi, có tải lại và Esc cleanup. Không đổi API/backend/schema/log/import/điều hướng. `npm run build` đạt.

- 2026-11-13: Dòng 502: `CreateRegistrationPage.vue` thêm nút In phiếu ăn sáng chỉ ở Lễ tân, kiểm tra Booking đã lưu, đúng một phòng được chọn, số phòng và kỳ ở trước khi mở luồng `print-breakfast` hiện có. Không đổi API, backend, schema, import legacy hoặc mẫu in khác. `npm run build` đạt.


- 2026-11-11: Dòng 151 — `/api/rooms?date=` trả booking chưa check-in là dự kiến đến/ở/đi theo ngày xem; `RoomOccupancyStatisticsService` tính phòng dự kiến đi trong tương lai; danh sách từ thẻ truyền ngày chọn và read-only. Thêm hồi quy `RoomOccupancyStatisticsTest`; `npm run build` đạt; PHPUnit chưa chạy được do thiếu `backend/vendor/autoload.php`. Không đổi schema, migration, import, route hoặc quyền.

- 2026-11-11: `BookingRoomController::checkOverAvForRoomClass()` mở rộng riêng khoảng kiểm tra bằng một ngày khi ngày chuyển bằng ngày đi, để luồng chuyển phòng sau khi ở qua đêm vẫn cảnh báo overbooking vào ngày checkout. Thêm hồi quy `RoomMoveTest` cho Suite AV = 0 và `AllowOverRoomTypeRoomKind = 1`: lần đầu trả `require_over_confirm`, lần xác nhận chuyển thành công với lượt đích 0 đêm. Không đổi route, payload, schema, import hay logic tính Room Night.

- 2026-11-11: `RoomPlanPage.vue` nhận thêm `status = 100` để dựng đoạn lịch sử phòng nguồn sau chuyển phòng; gán `Moved`/xám, `isMoveHistory` và `isAvailability = false`, đồng thời chặn double-click, menu, kéo, resize và chọn hàng loạt. Không đổi API, database, OCC/AV, Room Map, Checkout hay import. `npm run build`, `git diff --check` và 39 Room Plan node tests đạt.

- 2026-11-06: Kế hoạch phòng: `RoomPlanPage.vue` gửi `price`/`basePrice` theo từng phòng chỉ khi không chọn Rate Code và người dùng đã nhập Rate; Rate Code rỗng/khoảng trắng hoặc không có trong dropdown được loại khỏi payload; Rate trống/xóa giữ nguyên payload cũ. Không tạo hoặc post Hóa đơn/RM. Node test và frontend build đạt.

- 2026-11-06: Dòng 470: `AvailabilityController` loại Day Use checked-out khỏi OCC/AV và chi tiết; `RoomAvailabilityService` không tính/chặn Day Use checked-out khi kiểm tra AV, phòng trống hay gán số phòng; `RoomPlanPage` loại chúng khỏi timeline/OCC, áp dụng lọc công ty/loại phòng cho booking ảo và dùng mẫu số trừ OOO/OOS. Thêm `Row470DayUseCheckoutAvailabilityTest`; frontend build, PHP lint và diff check đạt. Không đổi schema/import/billing/Checkout/phòng qua đêm.

- 2026-11-05: Dòng 517–519 Công ty: `name`/`trading_name` bắt buộc ở API; cấu hình `CreateCompanyRequiredField` mặc định rỗng trả field hợp lệ cho form để hiển thị vàng/`*` và chặn lưu. Form Thêm chỉ gợi ý công ty cùng tên, không chọn/kế thừa. Khi `SyncCompanyAllBranch=1`, xóa kiểm tra tất cả chi nhánh rồi chuyển toàn bộ bản sao sang `is_active=false`; nếu có phát sinh, CompanyDefault, lỗi kết nối hoặc xung đột mã thì không thay đổi dữ liệu. Không đổi schema `companies`, Booking, Report hay mapping import legacy.

- 2026-11-04: Sửa Executor dùng chung khi nhận mảng cho tham số `varchar`: ghép mảng scalar thành chuỗi CSV, mảng rỗng thành `NULL`, từ chối cấu trúc mảng lồng bằng `InvalidArgumentException`. Kiểm thử trực tiếp đạt `AREA-A,AREA-B`, `NULL`, và thông báo validation cho mảng lồng; PHP lint/diff-check đạt. PHPUnit vẫn chặn do bootstrap không đọc được `vendor/autoload.php` trong sandbox.

- 2026-11-04: Designer điều kiện báo cáo: thay ô nhập mã loại trừ bằng dropdown chọn toggle cùng nhóm, tự sinh metadata nội bộ theo cặp; thêm mô tả nguồn tác động `Tính toán Store`/`Gửi Store`/`Hiển thị mẫu in`. `ReportDefinitionManagerModal` dùng bản sao metadata cũ khi đồng bộ tham số Store, nên không làm rơi layout/map/điều kiện cấu hình. Không đổi Procedure, snapshot, import hoặc dữ liệu nghiệp vụ. `npm run build`, PHP lint và `git diff --check` đạt.

- 2026-11-04: Dòng 167: thêm/lưu/serialize `parameter_ui_schema.*.selection_group` qua endpoint `PATCH /api/report-definitions/{reportDefinition}/parameter-ui-schema`; `ReportsPage.vue` xử lý loại trừ tổng quát theo metadata. Xác minh trực tiếp Designer có hai toggle được ràng buộc; procedure đã chạy đủ 6 chế độ nhóm với fixture XAMPP. PHP lint, route list, `npm run build` và `git diff --check` đạt.

- 2026-11-04: Báo cáo công suất công ty: migration `2026_11_04_120000_implement_company_occupancy_snapshot_report.php` tạo snapshot header/fact, thay hai procedure summary/detail và đồng bộ datasource, Report Definition, Template reference. `NightAuditSnapshotService` ghi snapshot trong luồng Night Audit hiện hữu. `p_show_detail` được gửi như runtime parameter của Dòng 167; template DB liên kết cột/header số thứ tự/dòng tổng bằng `columnId`, ba cột `Đêm Khách`/`Tiền Phòng`/`Giá Thêm Giường` chỉ hiện khi bật và group header tự đổi colspan 11/14. `TemplateEditorModal` cấu hình điều kiện từng cột, hàng đánh số và auto-colspan; `ReportsPage` chỉ diễn giải metadata layout cho grid toggle 2 cột. Database local đã đồng bộ migration; kiểm thử procedure snapshot/BF/5 nhóm/current/future và render 11/14 đạt. Frontend build, PHP lint và `git diff --check` đạt; PHPUnit vẫn bị chặn bởi lỗi bootstrap `vendor/autoload.php` của môi trường.

- 2026-11-02: Dòng 481: thêm `moveReport`/`moveReportBefore`/`reportGroupPath`, kéo thả report đã xếp giữa các danh mục và sắp xếp trước report khác; picker ẩn report đã có trong danh mục đích nhưng vẫn cho chuyển report từ danh mục khác; bổ sung frontend/backend regression test. Không đổi report runtime, template, procedure, import, quyền xem hoặc schema.

- 2026-11-02: Dòng 475: `ShiftWorkController::departures()` lọc thêm `status = 0` khi ngày đến và ngày đi cùng bằng ngày đang xem cho `not_checked_out`/`all`; `checked_out` vẫn chỉ lấy `status = 2`. Bổ sung test hồi quy trong `ShiftWorkListTest.php` và tài liệu `.codex/docs/reservation/row475_same_day_arrivals_departures.md`. Không đổi schema/import/quyền/route/UI.

- 2026-11-02: Dòng 472: `RoomMapPage.vue` chỉ gắn `keydown` cho instance Room Map đang active và tab `room-map`, gỡ listener tại `onDeactivated`/`onBeforeUnmount`, chống đăng ký trùng và xử lý cả chuyển tab nội bộ qua `watch(currentTab)`. Không đổi API/backend/schema/import; `npm run build` đạt.

- 2026-11-02: Báo cáo công suất công ty: đã thêm contract/layout legacy từ `SalesCompanyReportRoRate.pdf` và `SaleCompanyReportDetailList.pdf`; bổ sung metadata `p_show_detail`/`linked_report_code`, giữ `p_source_code` chỉ ở detail, không thêm filter Chi nhánh. Không sửa seeder; dữ liệu tạm nằm trong fixture test-only.

- 2026-11-02: Runtime `pms_hkt1` đã đồng bộ procedure, field schema, UI schema và template của `COMPANY_OCCUPANCY`/`COMPANY_OCCUPANCY_DETAIL`; không thay đổi booking, seed, API dùng chung hoặc report khác.

- 2026-11-02: Thêm migration `2026_11_02_120000_apply_company_occupancy_legacy_eligibility_rules.php` để các database đã chạy migration cũ cũng nhận lại procedure/template/metadata mới; không đổi schema, booking, seed hoặc mapping import.

- 2026-11-02: Dòng 464: `ReportMenuService::LOCATIONS` và validation `menu_locations` hỗ trợ `management`; `MainLayout.vue` ánh xạ context này về `/reports` để không tạo URL `/management`; `ReportMenuConfigModal.vue` hiển thị mã module `QL`; bổ sung test bảo toàn location cũ/quyền xem và migration idempotent để giữ menu `/reports` hiện hữu. Cập nhật database mapping; không đổi F&B hoặc import legacy.

- 2026-10-30: Menu Báo cáo: dùng `report_menu_nodes.parent_id` hiện có để lưu/đọc cây danh mục đệ quy; API navigation loại danh mục rỗng theo quyền ở mọi cấp. Form cấu hình mở rộng ngang, hỗ trợ tạo danh mục con, đổi tên, sắp xếp anh em, gỡ report và xóa danh mục theo cơ chế nâng mục con. Header dùng dropdown đệ quy. Không đổi report definition, procedure, template, quyền, schema, import hay menu nghiệp vụ khác. Test cây frontend 3/3 đạt; cần UAT browser/backend integration. Tài liệu: `.codex/docs/reports/report_menu_hierarchy.md`.

- 2026-10-30: UX cấu hình Menu Báo cáo chuyển sang cây thư mục: click chọn danh mục, breadcrumb đích thêm, đường nối theo cấp và menu `…` gom thao tác. Không đổi API/dữ liệu/quyền/import; cần UAT thao tác trên browser.

- 2026-10-30: Menu Báo cáo: tạo danh mục tự cuộn tới mục mới, chọn/highlight và báo toast; menu thao tác chặn click dội lên dòng cha để thao tác nhất quán.

- 2026-10-30: Sửa lỗi tạo danh mục menu Báo cáo: xác định đúng danh sách mục ở cấp cha trước khi lấy vị trí mục mới; nút Thêm Danh Mục và Thêm Danh Mục Con hoạt động lại.

- 2026-10-30: Menu Báo cáo: mỗi report có nút Lên/Xuống/Xóa trực tiếp; mỗi danh mục có vùng tick chọn nhiều report chưa xếp và thêm một lần vào danh mục đó. Không đổi API/dữ liệu/quyền/import; tree test và frontend build đạt.

- 2026-10-30: Menu Báo cáo: chuyển tick chọn report vào form từ menu `…` của danh mục; hỗ trợ kéo report chưa xếp từ cột trái thả vào danh mục. Không đổi API/dữ liệu/quyền/import; tree test và frontend build đạt.

- 2026-10-30: Bỏ phần Vị trí trên menu hệ thống khỏi Danh Mục Báo Cáo; double-click report trong cây menu mở đúng bản ghi cấu hình report. Không đổi API/dữ liệu/quyền/import; frontend build đạt.

- 2026-10-26: Dòng 407: thêm `SystemThemeTopbarColor` vào `hotel_configs`, API đọc/cập nhật màu chung và backend chặn người không phải quản trị viên. Frontend chỉ đọc `authStore.themeColor`; migration `2026_10_26_121000` xóa hẳn `user_settings.settings.topbar_color` tại System DB, giữ các setting khác và tự bỏ qua branch DB không có `user_settings`. Ghi activity log cho thao tác đổi màu. PHP lint, route list và frontend build đạt. Tài liệu: `.codex/docs/system_workbook/row407_system_theme.md`, database mapping đã cập nhật.

- 2026-10-26: Dòng 402 Sơ đồ phòng: tooltip hover đo chiều cao sau render, tự chọn phía trên/dưới theo viewport và cuộn nội bộ khi cần; cuộn hoặc resize đóng tooltip để tránh neo sai. Không đổi API/backend/schema/import/trạng thái phòng; frontend build đạt. Tài liệu: `.codex/docs/reservation/room_map_row_402_tooltip_note.md`.

- 2026-10-26: Dòng 404: router cache route Đặt phòng/Lễ tân/Buồng phòng; Lễ tân và Buồng phòng cache chọn lọc các tab được giao. Tìm kiếm chung, Ghi log và Khóa phòng dùng `LoadingOverlay` lần tải đầu; In phân công đã có overlay theo `hkStore.loading`. Không đổi API/backend/schema/import; frontend build đạt. Tài liệu: `.codex/docs/system_workbook/row404_view_state.md`.

- 2026-10-26: Dòng 403 Báo cáo: `ReportsPage` lưu và khôi phục tab/filter/template/dataset/HTML trong Pinia + IndexedDB theo user, chi nhánh và route; state F&B tách biệt. Workspace được lưu khi state đổi, không chỉ lúc unmount; thanh tab chỉ cuộn ngang bằng scrollbar/bánh xe, dùng `LoadingOverlay` chuẩn khi tải catalogue/chạy/render, chuẩn hoá chữ tab/form về `#000000D9` và giữ nguyên case của tên báo cáo. Không đổi API/backend/schema/import; frontend build đạt.

- 2026-10-23: Dòng 430 Room Plan: tải snapshot phòng theo ngày hệ thống, giữ nguyên `room_status_code`/`booking_status`/`lock_type` khi map vào lưới và dùng `ROOM_STATUS_ICON_MAP` cùng nguồn với Sơ đồ phòng; Booking mới không ghi đè icon trạng thái buồng phòng đã lưu. Test helper trạng thái 3/3; không đổi Room Map/API/schema/import/OCC/AV/Booking.

- 2026-10-23: Dòng 161 Room Plan: helper tách mode giá chuẩn/Rate Code; Booking nhanh không còn fallback 890.000, công ty chỉ lấy danh mục active, giữ giá nhập tay khi đổi công ty. Test helper/rate-code 13/13; frontend build đạt. Không đổi backend/API/schema/import/Checkout/Room Map/Tạo Đăng Ký.

- 2026-10-23: Dòng 95 Room Plan: helper khử trùng payment theo `id`, tách DPR chưa dùng khỏi dòng đã thanh toán; tooltip hiển thị cả hai khoản và còn lại không âm. Ghi chú ưu tiên Booking, dấu tích cọc chỉ hiện có cọc hợp lệ ngay sau nhãn Booking rút gọn, sát mép phải tổng cộng 5px và nhãn giữ tối thiểu 4 ký tự. `room-plan-amounts.test.js` đạt 10/10; frontend build đạt. Không đổi API/schema/import/Checkout/dữ liệu payment.

- 2026-10-23: Room Plan: dedupe `service_bills` theo `Ma`/`id` trước khi tính tiền; bổ sung test Day Use có cùng bill RM ở room và master relation. Tài liệu: `.codex/docs/reservation/room_plan_amounts.md`.

- 2026-10-23: Dòng 392: `RoomOccupancyStatisticsService` tính Day Use cùng ngày chưa check-in vào `departures_pending`, không tính `occupied_current`; không đổi API, schema, import hay trạng thái booking/phòng. Test hồi quy: `RoomOccupancyStatisticsTest`.

- 2026-10-23: Dòng 323: API check-in yêu cầu quyết định `post_day_use_room_charge` cho phòng Day Use cùng ngày. Chọn Có post RM trong transaction check-in, giữ giá/thuế/Master/RoomNightBill/chống trùng của luồng post RM; chọn Không chỉ check-in. Áp dụng chung Sơ đồ phòng, Nhận phòng, Kế hoạch phòng, Tìm kiếm chung FO, Tạo đăng ký và Nhận phòng nhanh. Không đổi schema, API post RM thủ công hay import legacy. Tài liệu: `.codex/docs/reservation/row323_day_use_checkin_room_charge.md`.

- 2026-10-22: Dòng 363 thêm ba cờ `rooms.is_housekeeping_service`, `is_priority_cleaning`, `is_do_not_disturb`; Room Map/API single và bulk cập nhật cờ riêng, không đổi `room_status_code`. Card/list hiển thị đồng thời trạng thái thực tế và tối đa ba icon cờ tại góc phải trên trước chấm checkout. Mã legacy `housekeeping`/`vacant_priority`/`dnd` chỉ còn tương thích đọc dữ liệu cũ.



- 2026-10-21: Dòng 442 Room Plan: giữ `quantity = 0` và `total_amount = 0` của dịch vụ theo ngày là số 0 thay vì fallback thành 1/đơn giá; khi có EB theo ngày, tổng dùng đúng các dòng EB đó và không fallback sang cấu hình EB cấp phòng. GAL5/G0000012 với EB 0 × 300.000 nay có Tiền DV 0đ. Test Room Plan đạt 7/7; frontend build đạt. Không đổi API, database, Booking, Hóa đơn, post bill hoặc import.



- 2026-10-21: Dòng 443 Room Plan: frontend gửi/so sánh `roomClassId` ổn định; API update xác thực `room_number` là phòng vật lý, đồng bộ loại phòng từ đích và tính AV dự kiến cho lần chuyển khác loại. Cấu hình không over chặn 422 không ghi dữ liệu; cấu hình cho over yêu cầu xác nhận 409 rồi mới lưu. `php artisan test --filter=AllowInputOverAVTest` đạt 11/11 (27 assertions); `npm run build` đạt.



- 2026-10-20: Dòng 322 — thêm helper `room-plan-day-use-layout.js`; thanh Day Use dùng nửa ô ở `Xem đêm`, dùng tỷ lệ giờ trong ngày ở `Xem ngày`, và tiếp tục dùng conflict lane hiện có khi một phòng có nhiều lượt trong ngày.

- 2026-10-20: Dòng 346 — tách helper `checkout-selection-storage.js`, giữ đúng Booking Master/phòng/khách và scope Hóa đơn sau reload; chặn phục hồi nhầm khi đổi user/chi nhánh và bổ sung 6 test hồi quy chuyên biệt.

- 2026-10-09: Áp dụng quy ước tiêu đề bảng (căn giữa ngang/dọc, Title Case) cho 470 `<th>` trong 30 file Vue thuộc các màn hình đã sửa từ đầu tuần; chuẩn hóa cả nhãn header động của Tìm Kiếm Chung, Tạo Đăng Ký, Thông Tin Khách và Sơ Đồ Phòng.

- 2026-10-09: Áp dụng viền đủ bốn cạnh cho hàng tiêu đề (`th`) của 67 bảng trong 30 file Vue thuộc các màn hình đã sửa từ đầu tuần; ô dữ liệu (`td`) không có line dọc.

- 2026-10-09: Kế hoạch Phòng là ngoại lệ của bảng dữ liệu: thêm line dọc giữa từng cột ngày ở lưới timeline và dòng OCC/AV/OOO; thanh booking nhiều ngày giữ liền mạch. Không đổi logic booking hay công suất.

- 2026-10-09: Bổ sung quy ước FE: toàn bộ ô tiêu đề bảng phải căn giữa ngang/dọc; không thay đổi cách căn dữ liệu trong thân bảng.

- 2026-10-09: Bổ sung quy ước FE: tiêu đề cột bảng viết hoa chữ cái đầu mỗi từ.

- 2026-10-09: Sang ngày: chuẩn hóa header bảng về slate, căn giữa ngang/dọc và ép các typography nhỏ hơn 12px trong component lên 12px; không thay đổi logic.

- 2026-10-09: FIX FE dòng 51 màn Sang ngày trong `DayClosePage.vue`: chuẩn hóa typography tab/bảng tối thiểu 12px, làm rõ bộ đếm Phòng đến/Phòng đi và thêm nền xanh nhạt cho dòng được chọn; không đổi API hoặc logic Night Audit.

- 2026-10-09: FIX FE dòng 52–53 Sang ngày: hai modal Cập nhật ngày đến/Noshow dùng header theme, kéo-thả trong viewport, X/Esc, không có nút Hủy; lựa chọn phí `all_charged`/`room_only`/`no_charge` mặc định `room_only`. Không đổi API contract hoặc logic Night Audit ngoài default phí được yêu cầu.



- 2026-10-08: `PrepaymentModal.vue` dùng icon dropdown riêng để tránh chồng nút `x`; thêm xóa nhanh Phòng/Ca/Giờ, chuẩn hóa bốn cột bằng nhau và font ngày. `SingleDatePicker.vue` thêm prop class tùy chọn cho input chữ, mặc định không ảnh hưởng màn hình khác. `npm run build` đạt.

- 2026-10-08: `quickTransfer` hỗ trợ source bill theo owner hiện tại/legacy khi thiếu `booking_room_services`; chặn chuyển về đúng khách nhận bằng `CustomerId2/CustomerId1`, tạo mirror fallback tại phòng đích. Nhóm test `quick_transfer` đạt 3/3, 23 assertions; PHP lint đạt.

- 2026-10-08: `BookingRoomServiceController::quickTransferCandidates` gộp ứng viên từ mirror và `ServiceBill` trực tiếp, khử trùng theo mã bill. Bổ sung test bill không mirror và chạy lại test nhóm ứng viên hiện hữu; tổng 2 tests đạt, 13 assertions. PHP lint đạt.

- 2026-10-08: Modal Chuyển dịch vụ chỉ preview bill đã phát sinh trong Checkout; loại `room.services` setup chưa post từ Tạo đăng ký bằng predicate `isPostedBookingService`. Hỗ trợ cả khóa `service_bill_id` và `serviceBillId`; không đổi API/dữ liệu setup. Frontend build đạt.

- 2026-10-08: Modal Chuyển dịch vụ Checkout giới hạn `max-height: 90vh`, bố cục flex `min-h-0`, bảng cuộn nội bộ và header bảng sticky; không đổi dữ liệu hoặc logic chuyển. Frontend build đạt.

- 2026-10-08: Chuẩn hóa chính xác dãy outlet Minibar/Giặt ủi/Hàng đền bù/Amenity trong modal DV buồng phòng Checkout: tab thường đen semi-bold, tab hiện tại `#2563EB`, bỏ gạch màu; chế độ HK không đổi. Frontend build đạt.

- 2026-10-08: Khắc phục ngày `dd/mm/yyyy` bị khuất trong modal Thêm dịch vụ bằng cách tăng modal lên `max-w-2xl` và mở vùng ngày tab Tiền phòng theo tỉ lệ `3:2`; không đổi logic ngày/API. Frontend build đạt.

- 2026-10-08: `SingleDatePicker.vue` thêm cờ tương thích ngược `fourDigitYear`; Checkout bật cờ này tại Thêm dịch vụ, DV buồng phòng, Thanh toán trước và Thanh toán. Thêm nút xóa nội dung cho Mô tả/Ghi chú; không đổi payload/API. `npm run build` đạt.

- 2026-10-08: `CheckoutPage.vue` đổi toàn bộ CSS 9–11px thành 12px và khai báo Roboto cho container cùng input/select/textarea/button/table. `PaymentModal.vue` và `PrepaymentModal.vue` nâng ký hiệu tiền tệ từ 8px lên 12px. Static scan không còn cỡ chữ dưới 12px trong phạm vi Checkout; `npm run build` đạt.

- 2026-10-07: `HousekeepingPage.vue` chỉ truyền prop `initialRoomId` khi active tab là Thêm dịch vụ; `SearchInvoiceTab.vue` bọc nội dung và modal trong một root node để sửa cảnh báo fallthrough attribute và non-element root trong `<Transition>`. Cập nhật `.codex/docs/housekeeping/invoice_search.md`.

- 2026-10-07: Thêm `required-field-highlighter.js` để tô nền/viền trường bắt buộc có dấu `*`, `required` hoặc `aria-required`; đồng thời rà các form Reservation, F&B, Housekeeping, Reports và System, bổ sung kiểm tra chặn lưu cho trường đánh dấu bắt buộc nhưng thiếu guard. Cập nhật tài liệu required fields, Deposit và Housekeeping menu. Không đổi API, schema hoặc import legacy.

- 2026-10-05: `CheckoutPage.vue` cho phép thả nhóm dịch vụ lên dòng booking Master, chuyển theo `service_bill_ids` qua `transferBookingRoomServicesFolio` hiện hữu; chặn thả Master vào chính nó. Cập nhật tài liệu sở hữu bill Checkout; frontend build và diff-check phạm vi sửa đạt.

- 2026-10-05: `CheckoutPage.vue` loại BF/RM chuyển sang phòng khỏi bảng Master và tổng Master theo owner hiện tại. Đã đối chiếu lineage bill BF trên DB HKT1: bill đích vẫn giữ `RegisterId1` của Master nhưng có `RentalRoomId2` phòng; đây là nguyên nhân điều kiện Master cũ nhận nhầm bill. Frontend build và diff-check phạm vi sửa đạt.

- 2026-10-05: `CheckoutPage.vue` loại bill `Edit=1`/`Status=3,4` khỏi tổng Master và bỏ fallback cho dịch vụ liên kết với bill không còn thuộc Master. Chỉ đổi tổng hiển thị trên Checkout; không đổi API, dữ liệu, quyền hay import. `npm run build` đạt. Test `test_quick_transfer_from_master_keeps_the_negative_audit_line` xác nhận owner bill đích và audit trước khi thất bại ở assertion yêu cầu mirror `booking_room_services`.

- 2026-10-02: Room Plan dịch nhãn booking bị cắt theo `pastDaysOffset * 62px` cố định theo cột ngày và bù `translateX(11px)` cho phần đệm trái 10px/viền 1px bị bỏ. Không dùng độ rộng bar còn nhìn thấy để xác định mỗi ngày, nên bước dịch không đổi khi booking ngắn dần. Nhãn lock và booking không bị cắt giữ nguyên; không đổi vị trí/kích thước booking bar, ngày, kéo thả, resize, API hoặc database. Frontend production build đạt. Tài liệu: `.codex/docs/frontdesk_checkout/room_plan_clipped_booking_labels.md`.



- 2026-10-02: Room Plan resize dùng endpoint riêng để cập nhật ngày phòng vượt ngày booking cha và tính lại header booking thành min ngày đến/max ngày đi từ toàn bộ phòng active trong transaction. Giữ nguyên API update chung và các luồng Booking Detail/Đăng ký. Có xác nhận overbooking khi `AllowOverRoomTypeRoomKind=1`; phòng trùng vật lý vẫn chặn.



- 2026-10-02: Dòng 292 chỉ đổi dữ liệu đọc của danh sách phòng gộp trong `BookingRoomController::getMoveTargetRooms`: trả tất cả phòng vật lý in-house và thêm `can_merge` theo ngày trả để UI hiển thị nhưng khóa phòng không hợp lệ. `RoomMoveModal.vue` giữ bộ lọc/sắp xếp, ngăn chọn và submit đích sai ngày. `moveRoom()` tiếp tục kiểm tra server trước transaction; kiểm thử xác nhận invalid merge không ghi đổi phòng/khách. Không sửa route/schema/import.

- 2026-10-02: Room Plan cố định Vue identity theo ngày và ID booking/room-lock, tránh sai thanh sau khi đổi ngày bắt đầu. HK chỉ thấy và kích hoạt khóa/mở khóa OOO/OOS; các handler booking bị chặn trong route HK. Gửi `current_module=HK` khi tạo lock để server áp dụng nhánh quyền HK sẵn có; các kiểm tra overlap/AV/role hiện hữu giữ nguyên. Không đổi schema/API server. Chưa build/test/UAT.

- 2026-10-01: Dòng 289 cập nhật trạng thái phòng sau unlock trong `RoomLockController::bulkUnlock` và `destroy`: khi không còn lock active trong ngày, OOO/OOS đều thành `vacant_dirty`; giữ nguyên lifecycle log/permission/lock. Tài liệu tại `.codex/docs/reservation/room_lock_unlock_row289.md`; không sửa API/UI/schema.

- 2026-10-01: `GuestController::checkoutBooking` nạp khách của phòng, giữ điều kiện chặn Master và trả thêm `data.unpaid_rooms` từ bill theo owner hiện tại hoặc payment `AC` còn dư; bill thuộc Master không gán cho phòng nguồn. `CheckoutPage.vue` hiển thị danh sách trong modal xác nhận Master và chỉ log HTTP status/mã lỗi. Tài liệu `frontdesk_checkout` cập nhật API, quyền sở hữu và ràng buộc.

- 2026-10-01: Sửa panel Dịch vụ Checkout đang hiển thị nhầm tỷ lệ `Tax`/`ServiceCharge` như số tiền. Checkout gửi `with_service_amounts`; BookingController batch đọc các cột tiền đã lưu, tổng hợp theo bill hoặc gắn đúng dòng detail qua `service_bill_detail_no`. UI cộng tiền theo nhóm; thiếu dữ liệu thì để trống, không tính lại từ tỷ lệ. Các caller Booking khác không gửi cờ nên không đổi response.

- 2026-10-01: API chi tiết bill Checkout bổ sung `product_original_price` từ sản phẩm housekeeping liên kết; fallback frontend theo `OriginalRate` rồi `Amount` nếu không có giá danh mục. Bảng hóa đơn hiển thị `DiscountAmount`, `ServiceChargeAmount`, `SpecialTaxAmount`, `TaxAmount` và `Amount` đã lưu; chỉ fallback giảm giá sang housekeeping detail khi bill detail rỗng/0. Không tính lại tiền, không đổi schema hay API input. PHP lint, frontend build và `git diff --check` đạt; chưa chạy tests/UAT.

- 2026-10-01: Checkout thêm allowlist role `RuleUserModifyRateBillService` riêng cho nút Điều chỉnh giá bill dịch vụ; backend bảo vệ request cập nhật có `service_bill_id`, xác minh owner phòng, còn post mới và quyền `RoleUserAdjustRoomRate` độc lập. Migration idempotent thêm config visible, rỗng khi thiếu. Cập nhật role-gates và database-mapping. PHP lint, frontend production build và `git diff --check` đạt; chưa chạy tests/UAT hoặc migration trên DB chi nhánh.

- 2026-09-30: Migration đã chạy HKT1–HKT4 tạo cờ `Bill_TransBillPastDateToAnotherBK` mặc định `0` và allowlist dòng 314 rỗng nếu key thiếu. Migration `2026_09_30_110000_add_checkout_314_315_316_configs` tạo ba allowlist role của dòng 314/315/316 khi thiếu, mặc định rỗng và giữ cấu hình branch hiện có; chưa chạy migration mới hoặc tests.

- 2026-09-30: Checkout khi chuyển dịch vụ từ Master sang Booking khác dùng `PATCH /booking-rooms/master-{sourceBookingId}/services/folio`; backend chỉ nhận bill còn unpaid đang thuộc Master nguồn, giữ status Reservation/Inhouse, xác thực room/guest đích và quyền chuyển bill ngày cũ. Tạo bộ bill đối trừ dương/âm, copy chi tiết bill và tạo `booking_room_services` mirror khi đích là phòng. Quick-transfer cùng Booking và chuyển từ phòng không đổi; PHP lint, frontend build và diff-check đạt. Chưa chạy tests hoặc UAT.

- 2026-09-30: Hoàn tất triển khai năm lỗi Checkout 311/312/314/315/316. Hủy payment theo settlement group, phục hồi cọc/tạm ứng đã dùng, hủy các tender line có reversal, hủy invoice status 3 và mở lại service/HK bills; sửa tên thuộc tính mass-assignment `PaymentId` để bill thực sự mất mã thanh toán sau khi hủy; thêm quyền cấu hình theo branch và ngăn Master settlement tự checkout Booking chưa có phòng stay đã checkout. Cập nhật tài liệu Checkout và assertion invoice hiện có; chưa chạy tests/UAT.

- 2026-09-29: Kéo dịch vụ phòng sang phòng khác nay phân biệt ID bill legacy (`ServiceBill.Ma`) với ID mirror (`booking_room_services.id`); dedupe theo đúng loại ID. Không đổi API hoặc luồng Master; trạng thái paid, owner kiểm tra ở backend và bill đối trừ giữ nguyên. Chưa chạy test/build và chưa UAT thao tác kéo thả.

- 2026-09-29: Checkout mở thanh toán không guest riêng cho dòng phòng ảo; `PaymentController::settlePayment` bỏ giới hạn ngày lưu trú giả với Booking service-only/phòng ảo, không đổi kiểm tra ngày tương lai, ngày cũ/quyền hay kỳ lưu trú phòng thường. Room `004` trên `pms_hkt1` chuyển `is_internal` 0→1 trong transaction có guard chống Booking lưu trú đang hoạt động; folio tồn tại giữ nguyên, không sửa bill/payment. `SalesInvoiceSettlementTest` 9/9, `VirtualRoomFolioTest` 10/10, frontend build đạt. Full suite 437/466 đạt; 24 failure, 2 error, 3 skipped như baseline.

- 2026-09-29: Sửa modal Chuyển dịch vụ qua `PATCH /api/booking-rooms/{roomId}/services/folio`: gửi `service_bill_ids` cho bill và `service_ids` mirror nếu có; API xác thực owner nguồn, giữ chặn bill đã thanh toán/chỉnh sửa/Housekeeping và yêu cầu đủ mirror details. Bill không mirror hỗ trợ được; `service_ids` cũ vẫn tương thích. Hỗ trợ bill đã chuyển giữa Booking/phòng với `RentalRoomId2` là owner hiện tại dù `RegisterId1` còn giữ owner gốc. Transfer tests 3/3 (17 assertions), cancel tests 4/4 (19 assertions); frontend build và PHP lint đạt. Toàn bộ class 31/35; 4 lỗi FO/RM/HK post vẫn trả bảng `booking_room_services` rỗng. Chưa nghiệm thu browser.

- 2026-09-29: Checkout tab Phòng ảo nạp trực tiếp folio Reservation/Inhouse vào panel; hủy bill phòng dùng `service_bill_ids` thay vì nhầm `ServiceBill.Ma` thành `BookingRoomService.id`. Backend xác minh owner hiện tại hoặc owner legacy, giữ contract `service_ids`, quyền ngày cũ, chặn Payment/VAT/trạng thái và yêu cầu chọn đủ mirror details nếu có. `BookingRoomServiceFolioTest` mới 4/4 đạt (19 assertions); toàn bộ lớp 28/32, còn 4 lỗi cũ ở các luồng tạo dịch vụ FO/RM/HK do không tạo `booking_room_services`; PHP lint, `git diff --check` và frontend build đạt. Chưa nghiệm thu browser.

- 2026-09-29: Sửa Vue runtime error trong `CheckoutPage.vue`: template checkbox dùng `activeFilter` (biến chỉ tồn tại cục bộ trong hàm tải dữ liệu); đổi sang `appliedCheckoutFilter.register`, giữ nguyên điều kiện khóa và luồng checkout. Frontend production build đạt.

- 2026-09-29: Folio dịch vụ/phòng ảo được cô lập khỏi nghiệp vụ lưu trú, công suất và Night Audit; API booking giữ nguyên kết quả mặc định, chỉ lọc khi caller gửi `stay_only=true`, tránh ảnh hưởng tìm kiếm/luồng tài chính chung. Từ chối thao tác lưu trú, checkout khách/phòng/trẻ, HK và post RM trên folio ảo; Master RM chỉ bỏ qua dòng ảo. Migration backfill chỉ đánh dấu Booking có dòng virtual xác định được và không có dòng vật lý/chưa gán; rollback từ chối nếu đã phát sinh `room_class_id=NULL`. Focused regression 20/20 (98 assertions), PHP lint/diff-check và frontend production build đạt. Full suite: 424 passed, 24 failed, 2 errors, 3 skipped; một lỗi thuộc RoomOccupancyStatisticsTest là số early departure tính cả day-use; các lỗi còn lại gồm permission/database/report và BookingRoomServiceFolio/Checkout tests. Chưa nghiệm thu browser hoặc chạy migration trên DB khách sạn.

- 2026-09-25: Dòng 233 bổ sung nhánh chốt hóa đơn 0đ riêng: UI chỉ thêm payment 0đ vào bảng sau khi bấm **Thêm**, và chỉ gửi cờ `zero_balance_close` khi dịch vụ được cọc/tạm ứng bù đủ; API kiểm tra lại bill/cọc cùng phạm vi trước khi liên kết payment/invoice và đóng bill. Request không có cờ và luồng amount khác 0 giữ nguyên; không migration/backfill. `SalesInvoiceSettlementTest` đạt 8/8 (61 assertions).

- 2026-09-25: `PaymentModal.vue` cập nhật `payAmountNum` theo `remainingAmount` sau thao tác thêm/xóa dòng tạm; giữ nguyên cấu trúc payment rows và điều kiện submit, không thay đổi API/backend hay Prepayment Modal. Frontend build đạt.

- 2026-09-25: Tách cờ No Post Master/phòng mà không đổi schema hoặc dữ liệu cũ; Master room-charge tiếp tục post phòng hợp lệ và trả danh sách phòng riêng lẻ bị bỏ qua. Checkout nhận kết quả một phần; No Post phòng không còn khóa điều chỉnh giá toàn Booking nếu phòng đang chọn hợp lệ.

- 2026-09-25: Checkout khóa nút mở form post FO/HK khi Booking/phòng có No Post; AddServiceModal chặn trước submit, room-charge Master bị khóa nếu bất kỳ phòng đích nào có No Post; HK hiển thị badge và chặn thêm vào giỏ/gửi bill; điều chỉnh giá và early-checkout charge khóa đích bị chặn. Chỉ tác động UI Checkout/Hóa đơn và Buồng phòng; giữ nguyên backend/API.

- 2026-09-25: Sửa `PaymentModal.vue`/`PrepaymentModal.vue` để ca lấy từ `/shifts`, map theo giờ và khóa lưu khi cấu hình ca thiếu/lỗi; UI ngày Payment dùng icon lịch riêng, cho phép gõ bàn phím và xác thực giới hạn ngày; cập nhật giải thích chế độ tiền phòng trong `AddServiceModal.vue`. `PaymentController` fail-closed khi chưa có ca; `BookingRoomServiceController` chặn No Post theo Booking/phòng cho FO, HK, room charge, điều chỉnh giá và no-show. Bổ sung hồi quy ca/No Post; không đổi Night Audit, dòng 238, schema hoặc dữ liệu.

- 2026-09-24: Sửa `CheckoutPage.vue`, `PaymentModal.vue`, `PrepaymentModal.vue`, `PaymentController.php`, `BookingRoomServiceController.php` và route API cho sáu vấn đề Checkout. API chuyển payment chỉ nhận DPR/AP chưa sử dụng và bảo toàn marker khi audit transfer; service bill có endpoint chỉnh mô tả riêng. Cập nhật `.codex/docs/frontdesk_checkout/README.md` và mapping `payments`.

- 2026-09-24: Cập nhật giới hạn ngày/ca và quyền City Ledger ở Payment/Prepayment; backend xác thực ngày/ca/Công ty. Checkout date bounds FO và RM theo phòng; No Post áp dụng cho post FO/HK/room-charge. `service_bills` owner logic (dòng 238) để nguyên do ảnh hưởng tới luồng đọc bill ngoài phạm vi.



- 2026-09-23: Thêm migration/procedure/template/test cho ROOM_FORECAST, WEEKLY_ROOM_REPORT và TOTAL_REVENUE. Cập nhật executor/lookup/frontend dùng chung để hỗ trợ đa chi nhánh Dòng 170, preset tuần và ẩn cột tài chính Dòng 169. Test riêng đạt 11/11 (115 assertions), PHP lint, `git diff --check`, route list và frontend build đạt; chưa chạy migration thật.

- 2026-09-23: Sửa 7 reference template để không dựng HTML báo cáo độc lập ngoài JSON; các giá trị dòng, tổng, nhóm và tham số đều đi qua binding trong `content_json`, sau đó biên dịch thành `content_html` và giữ CSS riêng. Không sửa renderer/designer dùng chung hoặc API.

- 2026-09-23: Dòng 154 dùng đúng nhóm legacy `Doanh Thu Phòng`/`Doanh Thu Nhà Hàng`; Dòng 160 đọc danh sách nhóm doanh thu từ `hotel_configs`, bổ sung các dòng `1-4/1-6/1-8`, sắp xếp số tự nhiên và giữ trạng thái `6-1 = Đã hoàn tất`; Dòng 166/168 tách mã booking nội bộ có prefix khỏi mã tham chiếu OTA; Dòng 168 Mode 1 lấy toàn bộ doanh thu trong thời gian lưu trú, Mode 2 giữ lọc theo đêm phòng.

- 2026-09-23: Đồng bộ contract JSON runtime của 6 dòng trong .codex/docs/reports/REPORT_CONFIGURATIONS_JSON_6_REPORTS.md; loại bỏ mô tả tham số legacy không còn được procedure dùng. Bổ sung test contract cho hai hotfix procedure; test đạt 6/6, 66 assertions.

- 2026-09-22: Tạo migration `2026_09_22_100000` đăng ký Dòng 150 `REVENUE_ARMY`, Dòng 151 `REVENUE_BY_DEPARTURE_DATE`, Dòng 158 `RECEPTION_CASHIER_SHIFT`; thêm các migration `110000`–`160000` để bật row 164, sửa gom nhóm row 151, tương thích schema HKT4 và alias binding template row 150. Cập nhật adapter/enricher riêng cho row 158, template City Ledger và frontend bypass quyền tạm thời chỉ cho row 164. Test mới 4/4, ReportProcedureServicesTest 4/4, frontend build đạt; không sửa schema bảng nghiệp vụ.







- 2026-09-23: Booking Sections 3/5/8/13/14/15/16/18/19 đã audit theo source DOCX. Chuẩn hóa quyền service view/add/edit/delete; đồng bộ actual arrival và child breakfast details khi đổi ngày phòng nhưng không tạo BD service; realtime chỉ dispatch sau commit; tìm booking giữ đúng module; ẩn phòng hủy theo header; áp dụng SyncRoomDateByBookingDate kèm AV/over-room; xử lý RegistrationStatusId_BookingCancel; General Search giữ booking active khi chỉ hủy phòng. Section 5 ghi **Chưa có mô tả nguồn**, không implement. Chi tiết: `.codex/docs/booking/sections_3_5_8_13_14_15_16_18_19.md`.







- 2026-09-23: Booking Sections 4/6/7/9/11/12/17/20: cập nhật RoomAvailabilityService và allocation validation cho day-use/overnight overlap; persist hourly/is_day_use và 0 nights; đưa `IsRoomNightRoomDayUse` vào NightAudit/post room charge; thêm moved-room relation/display; blank Quick Update + no-selection warning; bulk rate-only chỉ cập nhật `booking_rooms`; đồng bộ `rate/base_price` và giữ nightly RM details. Added `.codex/docs/booking/sections_4_6_7_9_11_12_17_20.md`. Không schema/migration.







- 2026-09-23: Hoàn thiện Booking Section 1/2/10 theo `Các nghiệp vụ liên quan tới booking 2.docx`: edit cọc đổi HTTT đồng bộ mô tả sinh tự động; ngày xác nhận chỉ tính khi tạo, clamp theo ngày hệ thống và giữ nguyên khi edit; cảnh báo check-in cùng mẫu được gom theo phòng và bỏ tên `AllowCheckinVacantClean`. Thêm `BookingSectionsOneTwoTenTest.php` và `.codex/docs/booking/sections_1_2_10.md`. PHP lint/git diff check đạt; PHPUnit và frontend build bị chặn bởi môi trường.



- 2026-09-23: Khóa phòng (3 sections note 22/09): (1) Ẩn tên/loại khóa trên tooltip Kế hoạch phòng, thêm Người khóa; Room Map hover hiển thị tooltip phòng khóa; phân quyền RoleUserUnlockRoomOOO/OOS trên cả màn hình Khóa phòng và đổi trạng thái phòng trên Room Map. (2) Mở khóa cập nhật `end_date` về ngày hệ thống + giờ mở khóa (`status = 'Done'`, `is_active = 2`); Kế hoạch phòng/thống kê kiểm tra cutoff 12:00: ngày 10 tính 1 phòng OOO, ngày 11 không tính. (3) Kiểm tra Overbooking AV (`AllowOverRoomTypeRoomKind`) trước; chặn cứng khi = 0. Kiểm tra unassignable booking (`AllowLockRoomCauseUnassignableRoomBK`) sau. 15/15 backend tests passed, frontend build passed.



- 2026-09-21: Row 152: thêm enrichment `revenue_summary` chỉ cho `RPT_RECEPTION_REVENUE_ARMY`/`RECEPTION_REVENUE_ARMY` và bảng summary 2 nhóm trong template reference. Không sửa procedure/data aliases, renderer chung hoặc nhánh báo cáo khác; chưa chạy test, build hay migration database.



- 2026-09-21: Row 164: nối handler Day Close tới report `EXPECTED_ROOM_REVENUE_NIGHT_AUDIT`. ReportsPage mở tab theo mã report; chưa chạy test, build hoặc migration database.



- 2026-09-21: `DEPOSITS_SALE` giờ tổng theo từng `GroupHeader` và procedure lấy mã thao tác từ `created_by` khi `username` trống; migration `2026_09_21_160000` đã chạy trên 5 database ứng dụng. Tạo tài liệu quy trình báo cáo và thêm chỉ dẫn bắt buộc vào `AGENTS.md`; `.gitignore` chỉ mở theo dõi `AGENTS.md`, `PROJECT_MEMORY.md` và hai tài liệu report được chỉ định.



- 2026-09-21: Hoàn thành bộ đặc tả kỹ thuật 100% cho Dòng 158 (Báo cáo thu ngân lễ tân - `sp_039` Navy), Dòng 161 (Báo cáo doanh thu hai giai đoạn - `sp_217` Army), Dòng 164 (Báo cáo dự kiến doanh thu tiền phòng - `sp_095`). Bóc tách cấu trúc 3 bảng và nhóm 2 cấp của Dòng 158; xử lý 2 yêu cầu nâng cấp bắt buộc của Army cho Dòng 161 (thêm cột Ngày dịch vụ `DateHDDV`, bộ lọc multi-select dịch vụ); bóc tách popup màn hình Sang ngày và thuật toán tiền phòng + dịch vụ cố định hàng ngày cho Dòng 164. Cung cấp đầy đủ file tài liệu riêng cho từng báo cáo, Master Specification và template `content_json` chuẩn Form Designer.



- 2026-09-18: Báo cáo lễ tân hằng ngày không còn gửi literal `$yesterday`, loại lỗi `STR_TO_DATE` và thông báo “Unable to execute the report stored procedure”. Báo cáo hủy hóa đơn/thanh toán được chỉnh header, tiêu đề theo mode, nhóm Ngày/Bộ phận, tổng phụ/tổng giai đoạn, tỷ lệ cột và thông tin header theo ảnh legacy. Bổ sung `outlets` cho lookup và Form Designer whitelist; không đổi logic các Store khác.



- 2026-09-18: Khắc phục lỗi lề trang bị dính sát lề khi hiển thị báo cáo: bổ sung quyền ưu tiên tuyệt đối (`!important`) cho các thuộc tính lề trang (`padding-top`, `padding-bottom`, `padding-left`, `padding-right`) và `box-sizing: border-box !important` tại khối CSS bảo vệ cuối cùng trong `TemplateRendererService.php`, đảm bảo 100% thuộc tính lề trang cấu hình từ Form Designer luôn được áp dụng chuẩn xác ra bản xem trước và không bị CSS mẫu ghi đè. Xóa bỏ CSS tĩnh `margin: 0; padding: 0;` trong khối `body` của `sales_invoices_reference.php` và cập nhật trực tiếp bảng `templates` trên cả 5 kết nối chi nhánh (`mysql`, `mysql_hkt1` đến `mysql_hkt4`). Unit tests 12/12 TemplateRendererServiceTest, 6/6 SalesInvoicesReportTest, 14/14 frontend tests và production build đạt 100%.



- 2026-09-18: Triển khai hoàn tất Báo cáo hóa đơn bán hàng (`SALES_INVOICES` / legacy `sp_094` / Row 153 Sheet 66): Procedure `rpt_sales_invoices`, migration `2026_09_18_100000`, adapter `SalesInvoicesDataAdapter`, template `sales_invoices_reference.php`. Đồng bộ thành công trên cả 5 database chi nhánh. Cập nhật `TemplateEditorModal.vue` hoàn thiện tính năng chọn ô Detail Table (viền đen `outline: 2px solid #000000`, multi-select Ctrl, nạp thuộc tính lên toolbar và inspector), bổ sung ô nhập `Chiều rộng (Width)` và `Chiều cao (Height)` trên Right Panel. Cập nhật bảng phân bổ tiền tệ lên `width: 100%`. Unit tests 9/9, backend test 5/5, frontend build đạt 100%.



- 2026-09-17: Gộp các migration report patch đã xác minh là trùng vào migration gốc; cập nhật test/doc tham chiếu theo tên file mới. Giữ migration backfill/seed/global và chuỗi Expected Breakfast có dependency nội bộ. Chưa chạy database reset.



- 2026-09-17: Khắc phục triệt để lỗi Form Designer làm mất kiểu dáng Báo cáo dự kiến khách ăn sáng khi lưu phiên bản: cấu hình đầy đủ style (`headerStyle`, `cellStyle`, `headerCells`, `customRows[].cells[].style`, `style` của bảng quốc gia) trong các template reference và migration `2026_09_16_100000`; bổ sung `tableClassName` vào thẻ `<table>` khi biên dịch block `table` trong `TemplateEditorModal.vue`.



- 2026-09-17: Sửa selection state của `TemplateEditorModal.vue`: block/band selection reset cell target cũ, static cell cập nhật block đang chọn, custom/group cell bảo toàn style legacy khi normalize; group fallback chuyển về block selection. Không đổi API, database hoặc logic runtime báo cáo; production build đạt.



- 2026-09-17: Nâng cấp Form Designer (TemplateEditorModal.vue): Chọn ô Detail Table tô viền đen bao quanh (outline 2px solid #000000, không dịch chuyển bố cục); hỗ trợ chọn nhiều ô (Multi-select) khi nhấn giữ phím Ctrl/Cmd/Shift; Toolbar canvas tự động nạp thuộc tính ô đang chọn (nội dung, in đậm B, in nghiêng I, gạch chân U, cỡ chữ, màu chữ, màu nền ô + xóa nền, căn lề và đặt lại định dạng). Bổ sung fontStyle và textDecoration cho customTableCellTextStyle; tạo TemplateEditorModalDetailTable.test.js (4/4 tests passed), toàn bộ 9/9 tests passed và npm run build đạt 100%.



- 2026-09-17: Chuẩn hóa UX/UI hai báo cáo khóa phòng OOO/OOS theo thiết kế legacy: cập nhật template provider và procedure trong migration gốc `2026_08_27_160000` và `2026_08_28_170000`; cập nhật tài liệu báo cáo tương ứng.



- 2026-09-17: Bổ sung tùy chọn `Giữ xuống dòng` cho custom row trong Designer và bảo toàn thuộc tính này khi nạp/lưu template; test báo cáo đạt 15/15 (82 assertions), frontend build đạt.



- 2026-09-17: Triển khai độc lập Báo cáo khách VIP (`VIP_GUESTS` / Row 131 / legacy `sp_295`). Tạo template provider `vip_guests_reference.php` chuẩn Designer v1 (A4 Landscape, 11 cột, gom nhóm Loại Khách chữ đỏ `#ff1414`, nền header/subtotal `#dee2ed`). Tạo migration `2026_09_17_170000_create_vip_guests_report.php` gồm procedure `rpt_vip_guests`, data source, template và report definition thuộc nhóm Báo cáo khách. Đã chạy migrate thành công trên 7 database; VipGuestsReportTest đạt 3/3 (62 assertions); frontend production build đạt; 0 file dùng chung bị thay đổi.



- 2026-09-17: Khôi phục 2 hàng chi tiết `Đăng Ký`/`Ghi Chú` cho từng dòng `ROOM_SPECIAL_REQUESTS`; cập nhật `TemplateRendererService` và compiler Designer để custom row `detail` hoạt động khi không grouping. Frontend build và test hồi quy đạt.



- 2026-09-17: Cập nhật template `ROOM_SPECIAL_REQUESTS`: xóa `grouping`, thêm hai cột `Đăng Ký`/`Ghi Chú` binding theo từng dòng, điều chỉnh dòng tổng và tạo migration đồng bộ template hiện có.



- 2026-09-17: Canvas Designer render đúng `headerCells.content` của group header bằng HTML; không chạy migration, không đổi API/database/procedure.



- 2026-09-17: Designer report yêu cầu đặc biệt được bổ sung tương thích ngược từ key `grouping` của template legacy sang key `groups` mà Designer sử dụng. Không đổi API, procedure, database schema hoặc layout runtime; frontend production build đạt.



- 2026-09-17: Sửa lỗi stored procedure của report 39/40 gây HTTP 422 do tham chiếu cột không tồn tại (`br.children`, `br.room_id`). Cập nhật migration gốc để cài mới đúng và thêm migration đồng bộ procedure cho database hiện có; không đổi frontend, schema bảng hoặc API. PHP lint đạt; direct CALL trên 5 connection đạt. Nhóm test report đạt 7/8, một test lỗi do SQLite test environment thiếu bảng `users`.



- 2026-09-16: Triển khai 2 migration độc lập `2026_09_16_180000_create_room_special_requests_report.php` (Row 122) và `2026_09_16_190000_create_paid_company_debts_report.php` (Row 148). Tạo 2 template provider chuẩn Designer v1, 1 adapter `PaidCompanyDebtsDataAdapter`, cập nhật `ReportDatasetEnricher` (không phá vỡ backward compatibility). Chạy migration trên 7 database; Feature tests đạt 7/7 mới, 148/148 toàn suite Reports; frontend build đạt.



- 2026-09-16: Theo duyệt của user, sửa file dùng chung `TemplateEditorModal.vue`: Designer chụp trạng thái đã lưu sau khi nạp schema tham số, giữ nguyên `content_html` khi lưu không có thay đổi và chỉ biên dịch lại sau thay đổi canvas. Migration `2026_09_16_170000` sửa hai procedure nội bộ, datasource và metadata/HTML/CSS mẫu; migration `171000` vá JSON mẫu đang lưu. Phạm vi chỉ là `EXPECTED_BREAKFAST`, không đổi API, schema/import, Booking, Checkout hay report khác. `ExpectedBreakfastReportTest` đạt 7/7 (86 assertions); frontend production build đạt.



- 2026-09-16: `TemplateEditorModal` đọc metadata UI của report duy nhất dùng cùng data source, hỗ trợ date range, select/options source và checkbox cho preview; migration `2026_09_16_160000` đồng bộ default preview cho ba mẫu ăn sáng. Không đổi API procedure hay render runtime.



- 2026-09-16: Migration `2026_09_16_150000` dọn metadata report ăn sáng dư có guard dependency; giữ procedure nội bộ `_1`/`_2` vì wrapper dùng chúng. Mẫu detail đổi tên thành `Báo cáo dự kiến khách ăn sáng - Chi tiết`.



- 2026-09-16: Thêm migrations `2026_09_16_100000`–`140000` để vá procedure báo cáo theo legacy, thêm trường tiền DTX, tạo wrapper/report/template dùng chung và đồng bộ `customRows` DTX chỉ khi Designer chưa có. Chỉ sửa watcher `ReportsPage.vue` trong nhánh nhận diện report dự kiến ăn sáng; không đổi logic report khác. Test `ExpectedBreakfastReportTest` đạt 7/7 với 61 assertions; frontend production build đạt.



- 2026-09-15: Thay luồng XLSX raw-field bằng converter HTML → worksheet cho báo cáo đã render; ô bảng, merge, `colgroup`/width ô, CSS `!important`, logo block/cell, màu/căn lề, font decoration, wrap, kích thước và thiết lập trang được chuyển sang PhpSpreadsheet. Bảng phụ được quy đổi vào lưới bảng chính; fallback cũ giữ cho HTML trống/lỗi; không thay đổi API, template, database hay logic truy vấn.



- 2026-09-15: Bổ sung hồi quy cho bảng tỷ lệ cột hẹp 7 cột, bảo đảm exporter không tạo vùng ô độ rộng 0 hoặc ghi đè header khi làm tròn tỷ lệ sang lưới Excel.







- 2026-09-14: Bổ sung lịch sử tối đa 60 snapshot với debounce 350ms, cấp lại toàn bộ ID khi nhân bản block lồng, loại block `visible=false` khỏi HTML runtime và render điều kiện block opt-in theo tham số. Frontend đạt 42/42 utility tests, backend TemplateRenderer 9/9 tests và production build thành công.







- 2026-09-14: Mở rộng schema style ô tĩnh với phông chữ, căn dọc, khoảng dòng, ngắt dòng, bốn padding, bốn cạnh viền và kích thước. Node test 7/7 và frontend production build đạt.







- 2026-09-14: Bổ sung style kế thừa block → hàng → ô cho `static-table`, gồm độ đậm, căn lề, cỡ chữ, màu chữ và màu nền; template cũ giữ tương thích. `DEPOSITS_SALE` dùng cấu hình mới để bỏ in đậm hàng đầu.



- 2026-09-14: Rà soát Designer và bổ sung `headerStyle`/`cellStyle` cho Detail Table, font cho ô nhóm/hàng tùy chỉnh, đồng bộ border/padding canvas với HTML, bỏ ghi đè từ style rỗng và biên dịch ngay khi đổi thuộc tính block. Frontend test 33/33, backend hồi quy 10/10 (32 assertions) và production build đạt; chưa chạy migration database.



- 2026-09-14: Thanh thuộc tính chung phía trên canvas nạp style của ô static table được click, thay cho danh sách hàng/ô dài ở sidebar; vẫn hỗ trợ vùng chữ, header/data Detail Table và ô tổng/nhóm. Frontend build và test utility đạt; cần kiểm tra thao tác trực tiếp trên trình duyệt.



- 2026-09-11: Dòng 137 có procedure/template riêng theo tổng hợp sản phẩm của `sp_206`; dòng 138 có procedure/template riêng cho hóa đơn miễn phí theo `sp_125` và phương thức thanh toán `CL`. Không sửa Checkout/Payment hoặc renderer dùng chung.



- 2026-09-11: `ReportsPage.vue` nhận diện hai mã mới bằng bộ lọc HK hiện có; `ReportDatasetEnricher` chỉ làm giàu dữ liệu cho mã Free, mã theo sản phẩm giữ schema tổng hợp riêng.



- 2026-09-11: Designer tự thu phóng để vừa toàn bộ khổ giấy, kể cả A4 ngang; có mức zoom thủ công và ẩn/hiện panel nguồn dữ liệu, thuộc tính. Chỉ thay đổi trải nghiệm chỉnh sửa canvas, không đổi dữ liệu mẫu, API, Viewer, export hoặc bản in.



- 2026-09-10: Tách đăng ký runtime theo mã báo cáo: LA dùng migration `300000`, BR dùng `320000`, MB dùng `330000`; migration tương thích procedure Công nợ tách `311000`. Mỗi mã có thể được commit và review độc lập, vẫn dùng installer HK chung đã có.



- 2026-09-10: Khôi phục dependency từ `composer.lock` và tạo lại autoload; export PDF/Excel/Word của báo cáo chạy lại được. Bộ kiểm tra Reports/Template/Export đạt 41 tests, 383 assertions; frontend đạt 14 tests.



- 2026-09-10: Renderer và canvas Designer bỏ giới hạn `max-width:210mm` từ CSS mẫu legacy sau khi áp dụng CSS tùy biến; khi chuyển A4 ngang, nội dung LA/BR/MB/Công nợ giãn theo toàn bộ chiều rộng trang đã lưu.



- 2026-09-10: Sửa Designer khi template có `backgroundColor` rỗng: input màu dùng fallback hợp lệ nhưng vẫn giữ nền rỗng. Đổi khổ/chiều/lề và các thuộc tính block của LA/BR/MB/Công nợ không còn bị lỗi trình duyệt chặn render.



- 2026-09-10: Designer và Report Viewer lấy kích thước trang từ metadata `page_size`/`page_orientation`, giữ lề `0mm`; renderer đặt `@page` từ metadata sau Custom CSS để chiều, khổ giấy và lề lưu lại luôn được ưu tiên khi xem trước/in.



- 2026-09-10: Sửa lỗi LA/BR/MB và COMPANY_DEBT trên MariaDB không hỗ trợ `JSON_ARRAYAGG`; thay bằng `GROUP_CONCAT(JSON_OBJECT(...))`, migration hiệu chỉnh đã chạy HKT1-HKT4. Gọi trực tiếp LA trên HKT1 trả 1 dòng trong khoảng 2020–2030; Company Debt và LA ngày 09/09/2026 chạy hợp lệ. Bộ lọc HK đã đồng bộ style Reports chung.



- 2026-09-10: `ReportDefinitionController` cho phép lưu metadata với `options_source=report-shifts` và `service-departments`; whitelist cũ được giữ nguyên.



- 2026-09-10: Modal Cấu hình báo cáo đã đồng bộ control `radio` và toàn bộ `options_source` với whitelist API, gồm phòng, người dùng, Ca làm việc và Bộ phận dịch vụ.



- 2026-09-10: Provider LA/BR/MB và COMPANY_DEBT dùng màu sắc, font và viền của Reports hiện tại; giữ bố cục A4, tỷ lệ cột, grouping và khoảng cách của mẫu legacy.







- 2026-09-10: Bổ sung nullable fields đã xác minh của SP3000/SP3001/SP6000; thêm `sales_invoices` cho tập cột SP3003 cần bởi sp_212 và legacy keys/snapshot cho payments, payment_debt_settlements, companies. Không backfill, không đổi logic Checkout/Payment/post bill.



- 2026-09-10: ReportsPage chỉ dùng bộ lọc legacy riêng cho LAUNDRY_INVOICES/BREAKAGE_INVOICES/MINIBAR_INVOICES; lookup ca/bộ phận và dataset enricher chỉ thêm nhánh cho bốn report mới.







## Known Risks
- 2026-12-24: Sửa `ResetMultiDbCommand::dropStoredProcedures()` mới xác minh qua PHPUnit kết nối giả lập (8/8), chưa chạy `php artisan db:reset-all` trực tiếp trên MySQL thực do thao tác phá hủy DB; khi chạy trực tiếp `php artisan migrate:fresh` ngoài `db:reset-all` trên DB còn `rpt_room_type_statistics` vẫn có thể vướng guard của `2026_12_23_101000_create_frontdesk_room_type_statistics.php`. Ngoài ra, các DB test cũ dạng `pms_codex_*` nếu còn trên MySQL sẽ bị `db:reset-all` quét trừ khi dọn hoặc dùng `--drop-extra`.

- 23/12/2026 • 595, 627, 634, 639 cần duyệt riêng. Xác minh thêm 596, 635, mẫu tùy chỉnh từng chi nhánh và thao tác mở Trả phòng theo vai trò. [frontdesk_16_adjustments.md](docs/reports/frontdesk_16_adjustments.md)

- 2026-12-17 | PMS-CONTEXT: Không tự lấy file Excel mới nhất hoặc đồng bộ Sheets. Graph cũ bị bỏ qua; quan hệ tĩnh chỉ là gợi ý. Test tooling/frontend Checkout không thay nghiệm thu nghiệp vụ; chưa có bảo vệ merge trên remote.

- 2026-12-17 — Checklist đã ghim không có ảnh nhúng. Công cụ chưa giải mã ảnh trong ô hoặc tính lại công thức. Kiểm tra nguồn Sheets khi cần đối chiếu ảnh, bình luận, định dạng hoặc phiên bản mới.

- 2026-12-17 — Bản đồ HEAD chưa gồm code mới chưa commit. Thẻ FO-CHK-BULK ghim bản xuất cũ, không tự đồng bộ Sheets. Test CLI chưa chứng minh hành vi Checkout hoặc trạng thái CI.

- 2026-12-16 — Task 526 đã kiểm tra với SQLite cô lập và kiểm thử frontend. Chưa nghiệm thu lại trên dữ liệu HKT. Bộ backend mở rộng đạt 357/366, chín ca `SalesInvoiceSettlementTest` lỗi do SQLite thiếu `sales_invoices.pack1`. Lỗi này và ca frontend dòng 275 thiếu `isHeaderDayUseTransition` trong bộ kiểm thử dựng hàm đều tái hiện với mã trước bản sửa 526.

- 2026-12-14: Có 7 ca frontend không đạt đã tái hiện trên các nhánh cha trước merge, liên quan dòng 275, hóa đơn, Sang ngày dòng 253, khai báo lưu trú dòng 295 và xác nhận dòng 211. Chưa chạy migration trên DB đang dùng trong lượt xử lý xung đột.

- 2026-12-14: HKT1 chưa áp dụng hai migration báo cáo 582/583/592 và thiếu ca chuyển phòng, hủy rồi khôi phục để đối soát hai giao diện bằng dữ liệu hiện có. Xem `.codex/docs/reports/room_reports_582_583_592_gemini_uat.md` để chọn ca từ SSMS.

- 2026-12-14: Các DB chi nhánh `pms_hkt2`, `pms_hkt3`, `pms_hkt4` chưa chạy migration `2026_12_14_110000_add_legacy_room_map_statistics_flags` (service tự bảo vệ bằng `Schema::hasColumn`). Trên `pms_hkt1`, hai cột `room_classes.legacy_is_day_use` và `bookings.legacy_walk_in` đang là `NULL` cho đến khi nạp/backfill dữ liệu legacy từ SSMS; khối `Dự báo` tiền cuối popup giữ dùng `rpt_room_forecast` để đồng bộ Dashboard và Báo cáo dự đoán bán phòng.

- 2026-12-14: HKT1 hiện chỉ có 1 lượt đã trả và không có lượt đang ở hoặc đã đặt. Hai tình huống Sơ đồ phòng tương lai và Day Use được xác nhận bằng dữ liệu kiểm thử cô lập. HKT1 cũng thiếu ca trả sớm lặp số phòng, khách đoàn đang ở chờ trả và OOS để đối soát thực tế.

- 2026-12-14: HKT1 đã có hai cột dòng 501 nhưng toàn bộ bản ghi hiện có vẫn giữ cờ `NULL`. Ngày nghiệp vụ được kiểm tra không có COMP hoặc khách đoàn dự kiến, nên popup HKT1 chưa kiểm chứng được các nhánh có cờ legacy bằng dữ liệu thực.

- 2026-12-14: Dữ liệu PMS hiện có giữ hai cờ legacy ở `NULL`. Popup dùng `is_active` và GIT khi thiếu cờ; cần dữ liệu import có cờ để đối soát theo chi nhánh.

- 2026-12-14: `SP2000.WalkIn` không suy ra được từ `MasterFolio` của DTX. Popup dùng cờ legacy khi có giá trị, dùng GIT theo PMS cho dữ liệu hiện có giữ `NULL`.

- 2026-12-14: Trên DB đang báo lỗi, kiểm tra `014500` chỉ đọc định nghĩa procedure. Mọi thao tác reset và seed của lượt sửa chạy trên tiến trình MariaDB cô lập.

- 2026-12-14: Chưa chạy migration hoặc reset trên MySQL đang dùng. Kết nối MySQL trong môi trường kiểm thử trả mã `2002`, nên lượt chạy seeder dùng SQLite cô lập.

- 2026-12-08 — Hồi quy PHP cho Task 531 trên SQLite bị chặn ở migration mới của báo cáo quốc tịch có câu `DROP PROCEDURE`. Đã kiểm handler thực tế trên HKT1 ở chế độ chỉ đọc và phát lại trình duyệt với dữ liệu ẩn danh.

- 2026-12-08: Clone đã nạp dữ liệu đối chứng. Còn chờ áp `005000`–`012000` cho UAT, kiểm tra Chrome và các ca cần DB Master. SSMS local chỉ xác minh DK13 trên Navy và Starlet trên Army/Navy. Kết quả `OBJECT_ID=NULL` trong hồ sơ không xác nhận phạm vi bổ sung.

- 2026-12-08: Chưa áp `008000`–`010000` trên clone hoặc chi nhánh. D327 cần kiểm đổi font/lưu Designer qua Chrome; D343 cần đối chiếu PDF/XLSX và xác nhận tổng với dữ liệu nghiệm thu. Các thiếu hụt còn lại nằm trong `.codex/docs/reports/gemini_uat_remaining_evidence_2026_12_08.md`.

- 2026-12-08: Chưa đối soát tổng tiền D358 ngày 04/09/2026 với dữ liệu đã nạp hoặc chạy Viewer để xác nhận dropdown. Hồ sơ Gemini thiếu ảnh hai panel.

- 2026-12-08: Chưa áp migrations `2026_12_07_160000`–`167000` và `2026_12_08_000000`–`004000` lên chi nhánh hay clone UAT hiện có. Còn chênh dữ liệu/phần Designer ở các mục ghi trong bảng đối soát, gồm D329, D345 và D354. D365–D370 chưa có báo cáo. Chrome và xuất file còn chờ nghiệm thu.

- 2026-12-07: Chưa áp nhóm `150000`–`156000` vào DB chi nhánh. Còn các ghi chú Checklist về công suất, chênh tiền và số dòng doanh thu, bố cục in, một số ca khách và tiền đặt cọc. Mẫu tùy chỉnh cần được kiểm riêng. Công thức `func_031` và tên người dùng từ Master DB vẫn có giới hạn đối chứng. Kiểm thử `PaidCompanyDebtsReportTest::test_dataset_enricher_adapts_paid_company_debts` trong lượt chạy dùng SQLite memory báo thiếu bảng `users`.

- 2026-12-07: Chưa nghiệm thu UI hoặc áp DB chi nhánh. Doanh thu ngày đi đã nhận khung giờ nhưng còn lệch nhóm/tổng legacy; ứng viên đổi khóa payment làm lệch thêm và đã được loại khỏi migration. Ca Army nhân dòng ở `SP1610` và khác biệt chế độ bill `Edit=1` chưa chốt. Bill HK chỉ có `FOCType` và phụ thu trẻ em ở phòng đang lưu trú còn thiếu chứng cứ thực tế. `func_031` mã hóa và legacy Master DB vẫn là điểm chặn tại các ca phụ thuộc nguồn.

- 2026-12-03: Lần reset do người dùng chạy đã hoàn tất System và DB Codex đầu tiên. DB `pms_codex_reports_20261130_175608_c83482` còn 17 bảng, gồm `hotel_settings` cũ và bảng `migrations` rỗng được tạo ở lần chạy lỗi. Đợt sửa lệnh reset chỉ chạy kiểm thử trên các DB tạm.

- 2026-12-03: Trên DB chi nhánh tạo mới và seed, bản sửa bố cục áp được 23/28 mã mẫu. Chưa thấy marker bản sửa ở ba mẫu `EXPECTED_BREAKFAST` và hai mẫu `OOO_LOCK_HISTORY_STANDARD`, `OOS_LOCK_HISTORY_STANDARD`. Lần reset do người dùng chạy trước bản sửa đã hoàn thành System DB và để DB Codex đầu tiên chỉ còn bảng `migrations` rỗng. Kiểm thử bản sửa chỉ chạy trên schema tạm.

- 2026-12-03: Đợt sửa bố cục 25 báo cáo còn chờ viewer có phiên đăng nhập và áp ba migration lên DB đích được duyệt. Fingerprint khác bộ mẫu đã xác minh sẽ được bỏ qua để bảo vệ mẫu theo chi nhánh.

- 2026-12-03: Hủy đăng ký còn chờ UAT viewer legacy và dữ liệu tên người hủy từ Master `SP1321`. Bằng chứng hiện tại thiếu ca khôi phục rồi hủy lại và phòng nội bộ. Fingerprint Army/Navy vẫn nằm ngoài danh sách mẫu chuẩn của migration Designer V2.

- 2026-12-03: Mẫu Hủy đăng ký V2 chưa UAT trình duyệt hoặc áp migration lên HKT1–HKT4. Migration bỏ qua khi mẫu mặc định đã tùy chỉnh. Test FE viền lựa chọn Designer vẫn lỗi baseline. OOO/OOS còn thiếu ánh xạ ngày giờ thao tác khóa từ `Date/OpenTime`; chưa dùng ngày bắt đầu hiệu lực làm fallback.

- 2026-12-02: Bản sửa race workspace/HK đã qua test/build nhưng chưa UAT IndexedDB thật, vòng chi nhánh trên runtime mới hoặc hai user cùng quyền. Snapshot HK cũ chứa key thừa cần chạy lại báo cáo; không nới guard/backfill cache. Không rollout public bundle; JSON CANCELLED_BOOKINGS, font COMPANY_DEBT và ParseError migration chưa sửa. Parity Gemini gần nhất vẫn 0/32 PASS; không coi test key user tổng hợp là nghiệm thu đa user.

- 2026-12-02: Sửa shared reports đã qua regression/build nhưng chưa UAT browser hoặc nghiệm thu 32 report. Template cũ có `style.fontSize` không marker cần kiểm trước lưu hàng loạt; block font không còn mặc định ép mọi descendant. HTML template DB chưa tự biên dịch lại, không rollout bundle phục vụ. Hai test FE baseline (viền selection/paperSizes) còn fail; Pao có thể exit 1 khi discovery warning data provider test quyền dù 28 test scope pass; PHPUnit trực tiếp đúng năm file sạch. Không coi gói Gemini hoặc sửa này là đã khớp dữ liệu legacy 100%.

- 2026-12-01: Timeout execute mới chỉ tránh browser abort tại 15 giây; không khắc phục PHP/proxy timeout, dữ liệu lệch hoặc Designer round-trip. Request chậm có thể giữ loading tối đa 120 giây. Chưa chạy lại UI/API `REVENUE_ARMY` với dữ liệu parity sau sửa; không coi thay đổi này là nghiệm thu 32 báo cáo.

- 2026-11-30: Các sửa mới chưa rollout DB vận hành và không chứng minh parity 32/32. DB parity thiếu HK/snapshot/dữ liệu Navy đầy đủ; Master DB/func_031 và layout legacy còn hạn chế. Actual service đã xuất PDF Navy 633,531 bytes trong 43.13 giây/600 MB; cần UAT trình duyệt/proxy và tài nguyên thực tế, không coi như export dưới 25 giây. Designer round-trip và i18n chưa sửa; bộ Designer 13/15 pass với hai lỗi regex đã có từ baseline. SQL sp_046 tự lặp/SUM tiền header theo detail, vì vậy không phân bổ lại tiền theo nhận định GAP của Gemini. Lỗi MySQL 2002 trong sandbox là quyền mạng; thử nghiệm ngoài sandbox trên DB mới riêng đã thành công. Không migrate HKT1, nơi 14 migration Nov27 vẫn chưa áp dụng; cần review phiên bản routine trước rollout.

- 2026-11-27: Chưa audit đủ golden XLSX v2 sau migration 097000; ba ca đã dựng lại từ JSON golden ẩn danh và template parity gốc, hai ca còn thử synthetic. PDF >700 dòng vẫn có nguy cơ DomPDF OOM; Master DB và `func_031` chưa có. Các báo cáo khác chưa bật đủ marker số hoặc còn lệch dữ liệu/UI.

- 2026-11-27: Chưa thể xác nhận parity 21/21: 13 báo cáo lệch dòng/giá trị theo bộ Gemini; hai SP hủy cần Master DB legacy; `func_031` mã hóa. Parity Navy thiếu `system_date_rolls`, `hotel_configs.operationdate=2022/11/01` khác SystemDate 2026-09-11 trong manifest, nên case `INHOUSE_GUESTS` 84 vs 0 chưa đủ chứng minh lỗi procedure. Ba mẫu `CANCELLED_BOOKINGS`, `TRANSPORTATION`, `RETURNING_GUESTS` có nội dung/CSS khác tham chiếu nên migration portrait bảo vệ và bỏ qua. Chưa chạy UAT trình duyệt sau các migration mới; chưa áp dụng DB PMS vận hành. Manifest parity nhắc tới script dựng lại fixture nhưng script không có trong workspace; một dòng `verified_field_mapping.csv` sai định dạng, không dùng để chốt import key.

- 2026-11-26: Chưa có dữ liệu legacy cùng tập với PMS mới cho 17 báo cáo TC_BC_LT_04/05/06/09/10; không khẳng định 100% parity. Bộ lọc đưa đón loại đúng tổ hợp giá trị mặc định của form; một chuyến cố ý giữ toàn bộ giá trị đó sẽ không xuất hiện. Các vấn đề checklist còn lại cần bằng chứng dữ liệu/UI hợp lệ trước khi sửa.

- 2026-11-26: Gói TC_BC_LT_04/05/06/09/10 có dữ liệu legacy và fixture PMS mới khác nhau, ảnh browser legacy chỉ ở trạng thái ban đầu của 7 report; ảnh workbook là tài liệu tĩnh. `sp_261`/`sp_284` không EXEC được do thiếu `ProVistaGalliotMaster`; ba DB legacy khảo sát không có booking hủy đã khôi phục trong `SP8053`. Không khẳng định tương đương từng dòng hoặc đủ UX toggle.

- 2026-11-26: SQL text `sp_078`/`sp_294` đã có, nhưng đây chưa phải output chạy. `SP1321` ở Master DB vẫn thiếu; full name và đối soát từng dòng/tổng từ legacy chưa được chứng minh. Công thức doanh thu `func_054`, bill nhóm/FB trong `sp_078` còn cần đối chiếu cùng dữ liệu; không tuyên bố 100% parity.

- 2026-11-26: `vw_040.Total` tại DTX dùng `SP6001.TotalAmount` trực tiếp; bản SQL `ProVistaNavyHotel_vw_040.sql` lưu trong audit có biểu thức giảm thêm lần nữa. Migration 170000 được xác minh theo DTX; cần chốt nguồn legacy của từng chi nhánh khi import thực tế trước khi tuyên bố công thức áp dụng chung cho Navy/Army.

- 2026-11-26: Gemini đã kiểm tra backup history, linked servers, thư mục backup `C:\Program Files\Microsoft SQL Server\MSSQL17.MSSQLSERVER01\MSSQL\Backup` và `C:\Backup`, các instance SQL cục bộ khác và URL web legacy; không tìm thấy `ProVistaGalliotMaster`/`ProVistaArmyHotelMaster` hoặc quyền SQL Server website. `sp_078`/`sp_294` vẫn lỗi `Msg 911`/không xuất được. Cần backup hai Master DB hoặc PDF/XLSX kèm SQL output từ máy legacy chạy được để nghiệm thu đủ 13 báo cáo; chưa kiểm chứng import cùng bộ dữ liệu.

- 2026-11-26: Rollout kỹ thuật đã hoàn tất nhưng không phải nghiệm thu số liệu legacy. Gemini đang tìm môi trường chạy được `sp_078`/`sp_294` và bộ dữ liệu đối ứng. `PaymentController` hiện tạo một settlement code và một SalesInvoice trong mỗi giao dịch, nhiều payment method chia sẻ code/invoice; importer production của `SP3003` chưa có, nên chưa có gate import để xác minh quan hệ 1:1. Không sửa luồng Checkout dùng chung khi thiếu bằng chứng tương ứng.

- 2026-11-26: Fixture Gemini gán `ProductGroupId=1` cho mọi sản phẩm HK, nên tên nhóm trên DB test không phản ánh legacy; test render nhiều nhóm dùng dữ liệu kiểm thử riêng. Công thức LA Free Quantity>1, thứ tự nhóm MB trên dữ liệu legacy, multi-page và đối soát 0/13 từng dòng trên cùng dữ liệu vẫn chưa xác minh. Không thay luồng thanh toán/import để cưỡng chế quan hệ 1:1.

- 2026-11-26: Công thức nhánh LA Free với số lượng >1 chưa có output legacy web đối ứng. Chưa kiểm chứng live `sp_078`/`sp_294` vì thiếu Master DB/datasource; chưa thực thi ràng buộc 1:1 ở luồng tạo/import và chưa đối soát 13 báo cáo trên cùng dữ liệu. Không tuyên bố 13 báo cáo đạt 100%.

- 2026-11-26: Người dùng chốt 1 settlement ↔ 1 invoice như legacy; fixture 1:N không hợp lệ. Legacy xác nhận LA theo sản phẩm bán 8 cột và miễn phí 7 cột; template đã cập nhật và migration đã áp dụng tenant, nhưng chưa nghiệm thu từng dòng với legacy sống.

- 2026-11-23: TC_BC_LT_03 chưa kiểm thử procedure trên tenant sau migration. Cần đối chiếu Legacy/New theo các baseline LA 01/11/2025, BR 02/09/2026, MB 29/05/2026; kiểm tra Master, Correct dương/âm, CL, FOC, bill đã thanh toán và export/PDF trước nghiệm thu.

- 2026-11-21: TC_BC_LT_02 cần chạy migration trên tenant test trước, sau đó UAT 12 tổ hợp `p_show_detail × p_group_by`, raw legacy/PDF/XLSX và dữ liệu HU/CP/OOO/EB/ER/BF. Báo cáo chỉ hiện context Chi nhánh hiện tại; tổng hợp `Division=1` đa tenant chưa triển khai. Mapping mã khu vực số legacy sang `rooms.area` runtime vẫn `Chưa xác minh`; không dùng để import production.

- 2026-11-20: Cần UAT GAL5 và booking nhiều phòng theo chuỗi `1 đêm → 0 đêm → Lưu → reload Kế hoạch phòng`, sau đó đổi lại `1 đêm`; xác nhận chỉ phòng `Booked (0)` đổi Day Use, AV/room charge đúng quy tắc và không sửa trực tiếp dữ liệu cũ.

- 2026-11-20: Chưa chạy migration V2 trên DB test hoặc database thật; cần UAT 7 kịch bản với preview/PDF/XLSX/CSV đối chiếu legacy. PHPUnit đang bị chặn vì thiếu `backend/vendor/autoload.php`.

- 2026-11-19: API đưa đón cần UAT với dữ liệu thực có nhiều dòng `shuttle_info[]`, ngày đưa đón khác ngày đến/đi và cả hai loại Đón/Đưa; PHPUnit chưa chạy được do bootstrap vendor lỗi môi trường.

- 2026-11-19: Chạy lại `php artisan db:reset-all --seed-all` sẽ xóa và seed lại database PMS; chỉ thực hiện khi dữ liệu hiện tại đã được sao lưu hoặc có thể thay thế.

- 2026-11-19: Dòng 222 cần UAT Booking thật có giá RM khác nhau từng đêm, service Checkout/FO/HK không có setup row, dịch vụ setup đã post, Day Use và phòng chuyển để xác nhận thẻ Kế hoạch phòng chỉ hiển thị tiền Đăng ký.

- 2026-11-18: Cần UAT caret date trên Chrome/Edge khi sửa ngày đã có, nhập tháng một chữ số `2`–`9`, xóa và nhập năm để xác nhận browser không thay đổi selection ngoài rule mới.

- 2026-11-17: In trực tiếp Room Map phụ thuộc trình duyệt cho phép mở tab xem trước; cần UAT hai mẫu với dữ liệu phòng thực tế.

- 2026-11-16: Cần chạy `php artisan test --filter=InventoryPeriodicCheckTest` sau khi khôi phục `backend/vendor/autoload.php`, rồi UAT sản phẩm theo dõi tồn gán đúng kho/chưa gán kho/gán kho khác, thêm vào phiếu mới hoặc đã khóa và in danh sách menu có bộ lọc.

- 2026-11-16: Dòng 554 cần chạy `php artisan test --filter=ProductExcelImportExportTest` sau khi khôi phục `backend/vendor/autoload.php`, rồi UAT export/import template mới, CSV/XLSX cũ và file có mã nhóm/đơn vị không tồn tại.

- 2026-11-16: Dòng 455 cần chạy `php artisan test --filter=BookingRoomServiceFolioTest` sau khi khôi phục `backend/vendor/autoload.php`, rồi UAT bill HK nhiều sản phẩm khác thuế từ HK và Checkout để xác nhận header theo outlet, detail/tổng tiền không đổi.

- 2026-11-16: Dòng 453 cần chạy `php artisan test --filter=BookingRoomServiceFolioTest` sau khi khôi phục `backend/vendor/autoload.php`, rồi UAT giá linh động/giá cố định, giảm-phụ thu và post từ HK, Checkout, Room Map.

- 2026-11-16: Dòng 454 cần UAT với nhiều outlet, nhóm/sản phẩm trùng tên, tìm theo mã và mở modal từ Buồng phòng, Checkout, Room Map để xác nhận thứ tự ID và không tự thêm vào bill.

- 2026-11-13: Cần UAT chuyển nhanh giữa ba thẻ Tìm kiếm chung khi request chậm/lỗi để xác nhận không hiện dữ liệu thẻ cũ và loading biến mất đúng lúc.

- 2026-11-13: Dòng 500 cần UAT với `IsCopyAllBooking=0/1`, phản hồi cấu hình chậm/lỗi và Booking có ngày đến quá khứ từ cả Đăng ký lẫn Tìm kiếm chung.

- 2026-11-13: Dòng 502 cần UAT từ Đăng ký/Lễ tân với một phòng đã gán số phòng để xác nhận danh sách và mẫu phiếu ăn sáng nhận đúng phòng, ngày đến và ngày đi.


- 2026-11-11: Cần chạy lại `php artisan test --filter=RoomOccupancyStatisticsTest` khi có `backend/vendor/autoload.php`, sau đó UAT Room Map ngày đến–ở–đi, Day Use và OOO/OOS trên dữ liệu chi nhánh.

- 2026-11-11: Cần UAT chuyển phòng sau ít nhất một đêm vào đúng ngày checkout sang Suite hết AV với `AllowOverRoomTypeRoomKind = 0/1`; đồng thời chạy lại `php artisan test --filter=RoomMoveTest` sau khi khôi phục `backend/vendor/autoload.php`.

- 2026-11-11: Cần UAT chuyển phòng qua ngày (ví dụ 101 từ 30 đến ngày chuyển, 102 từ ngày chuyển đến ngày đi), chuyển nhiều lần và xem khoảng ngày quá khứ để xác nhận thanh lịch sử nguồn hiển thị đúng, không tạo thao tác và không đổi OCC/AV.

- 2026-11-06: Cần UAT Tạo Booking nhanh có Rate Code rỗng/khoảng trắng/không hiển thị với Rate `100,000` để xác nhận từng phòng lưu `100,000`, không phát sinh Hóa đơn/RM; đồng thời UAT Rate trống/xóa giữ giá hiện có.

- 2026-11-06: Dòng 470 cần chạy `Row470DayUseCheckoutAvailabilityTest` sau khi khôi phục `backend/vendor/autoload.php`, rồi UAT Day Use đã checkout tại Phòng Trống, Kế hoạch phòng, Room Map và Tạo Booking; PHPUnit hiện bị chặn bởi dependency/bootstrap môi trường.

- 2026-11-05: Cần chạy migration mới trên từng branch trước khi cấu hình `CreateCompanyRequiredField` xuất hiện. Cần UAT xóa/ẩn với các branch thực, đặc biệt khi CompanyDefault đang trỏ đến công ty; thao tác sẽ bị chặn an toàn nếu một branch không truy cập được.

- 2026-11-04: PHPUnit không thể đọc `backend/vendor/autoload.php` (`is_readable=false`) dù file tồn tại; test `CompanyOccupancySnapshotMigrationTest` chưa thực thi được tại môi trường này. Cần khôi phục quyền đọc/dependencies rồi chạy lại. Cần UAT lưu thay đổi mã nhóm trong Designer với quyền cấu hình để xác nhận metadata persisted sau reload.

- 2026-11-04: Các ngày lịch sử trước lần Night Audit đầu tiên có snapshot không fallback sang dữ liệu live; cần backfill/đối soát theo output legacy trước khi import production. `FOCBaoGomCompliment` được chốt cùng snapshot nhưng quy tắc ảnh hưởng số liệu legacy chưa được xác minh đầy đủ. Cần UAT browser sáu tổ hợp nhóm/filter và Designer save-preview bằng tài khoản có quyền báo cáo; tài khoản local hiện tại không có quyền mở danh mục report.

- 2026-11-02: Dòng 481 chưa được xác nhận browser sau thay đổi; cần kiểm tra kéo thả vào danh mục lồng, sắp xếp trước báo cáo khác, lưu/reload, quyền cấu hình và menu runtime trên cả 4 module. PHPUnit backend có thể tiếp tục bị chặn bởi `backend/vendor/autoload.php`.

- 2026-11-02: Dòng 475 đã lint nhưng chưa chạy được PHPUnit vì PHPUnit không mở được `backend/vendor/autoload.php`; cần chạy lại test và UAT với dữ liệu cùng ngày/qua đêm để xác nhận tổng phòng, chi tiết và export không trùng.

- 2026-11-02: Dòng 472 đã qua frontend build nhưng cần UAT thật khi cache đồng thời Đặt phòng/Lễ tân/Buồng phòng; thử phím `1/2/3` sau khi chuyển module/tab để xác nhận chỉ phòng đang chọn được cập nhật.

- 2026-11-02: Đã đối soát runtime trên `pms_hkt1`; cần chạy migration final và kiểm tra tương tự trên các branch khác trước UAT production.

- 2026-11-02: Script XAMPP không tự đổi `SystemDate`/`OperationDate`; khi test cần bảo đảm `hotel_configs.systemdate` phù hợp `@test_system_date`, nếu không dữ liệu quá khứ/tương lai sẽ được procedure phân loại khác dự kiến.

- 2026-11-02: Migration cuối cập nhật procedure/metadata/template cho hai report mục tiêu; cần backup cấu hình template nếu branch đã tùy biến thủ công trước khi chạy migration.

- 2026-11-02: Cần chạy migration `2026_11_02_120000_apply_company_occupancy_legacy_eligibility_rules.php` và UAT các tổ hợp nhóm, filter trạng thái đăng ký, phòng nội bộ/phòng ảo trên từng branch trước production.

- 2026-11-02: Dòng 464 cần chạy migration `2026_11_02_090000_add_management_report_menu_location.php` trên từng branch trước UAT; migration không có `down()` xóa dữ liệu để tránh mất cấu hình menu đã chỉnh tay. Test backend hiện bị chặn nếu thiếu `backend/vendor/autoload.php`; cần kiểm thử lại khi dependencies có đủ.

- 2026-10-30: Cần UAT dropdown Báo cáo sâu nhiều cấp trên viewport hẹp và xác nhận cấu hình cũ một/two-level được hiển thị, lưu lại đúng thứ tự. Không có migration vì bảng cũ đã có `parent_id`.

- 2026-10-26: Dòng 407 cần chạy migration trước khi màu chung được lưu DB; chưa có realtime cross-session, nên các phiên đang mở nhận màu mới khi tải lại hoặc đăng nhập lại.

- 2026-10-26: Dòng 402 đã qua build nhưng cần UAT browser với popup có nội dung dài nhất để xác nhận chiều cao cuộn nội bộ và mũi tên neo đúng thẻ phòng ở viewport thực tế.

- 2026-10-26: Dòng 404 cần UAT listener realtime và bộ nhớ khi nhiều module cache đồng thời; cache chỉ giữ trong SPA, reload browser là phiên mới.

- 2026-10-26: Dòng 403 cần UAT reload tại `/reports`, Đặt phòng, Lễ tân và Buồng phòng; trạng thái trang/zoom/chế độ xem của `ReportViewer` không thuộc phạm vi lưu workspace. Người dùng khác/chi nhánh khác không dùng cùng key cache, nhưng cache IndexedDB không bị xóa tự động lúc đăng xuất.

- 2026-10-23: Dòng 430 cần UAT browser với Room Map đang xem đúng ngày hệ thống; ngày lịch sử/tương lai của Room Plan tiếp tục hiển thị booking theo timeline, còn icon buồng phòng phản ánh trạng thái nghiệp vụ ngày hệ thống.

- 2026-10-23: Dòng 161 đã qua unit test/build nhưng cần UAT browser; đặc biệt xác nhận Rate Code theo ngày vẫn do backend tái tra giá khi lưu và CompanyDefault được cấu hình active ở branch.

- 2026-10-23: Dòng 95 đã qua unit test/build nhưng cần UAT browser với payment thực tế có `status=2` và icon cọc ở mép phải thanh Booking; quy tắc Room Plan chỉ đọc response API, không sửa dữ liệu payment.

- 2026-10-23: Room Plan GAL4 cần UAT sau khi tải lại màn hình; thay đổi chỉ là tính toán client-side, không điều chỉnh dữ liệu hóa đơn lịch sử.

- 2026-10-23: Dòng 392 chưa chạy PHPUnit tại môi trường hiện tại vì thiếu `backend/vendor/phpunit/phpunit/phpunit`; cần chạy `php artisan test --filter=RoomOccupancyStatisticsTest` sau khi dependencies được khôi phục.

- 2026-10-23: Dòng 323 cần UAT browser với Day Use thực tế: Có/Không, No Post, phòng chờ kiểm tra và user chỉ có quyền check-in. Test backend bị chặn tại môi trường hiện tại nếu `backend/vendor/autoload.php` không khả dụng cho PHPUnit.

- 2026-10-22: Dữ liệu Room cũ đang có `room_status_code` là `housekeeping`, `vacant_priority` hoặc `dnd` không thể tự suy ra trạng thái thực tế trước khi bị ghi đè; migration chỉ backfill cờ và giữ nguyên mã cũ. `SP1000.CleanRequest` và nguồn legacy cho ưu tiên dọn chưa được xác minh cho import production.



- 2026-10-21: Dòng 442 đã qua dữ liệu GAL5 và unit test/build; chưa UAT tooltip Room Plan trực tiếp trên browser sau khi tải lại trang.



- 2026-10-21: Dòng 443 đã qua test API và production build, chưa UAT trực tiếp thao tác kéo sang loại phòng hết AV trên browser với cấu hình `AllowOverRoomTypeRoomKind` bằng cả `0` và `1`.



- 2026-10-20: Dòng 322 đã qua 22 test và production build nhưng chưa UAT browser với dữ liệu Day Use thật hoặc đối chiếu pixel với link Hotel trong workbook. Dữ liệu thiếu giờ hoặc giờ đi không sau giờ đến chủ động dùng fallback nửa sau ô, không ghi sửa dữ liệu.

- 2026-10-20: Dòng 346 đã qua unit test và production build nhưng chưa UAT trực tiếp thao tác F5/chuyển tab trên browser với dữ liệu thật. Bộ frontend test chung còn 1 lỗi ngoài phạm vi tại `room-info-date-utils.test.js` do hàm ngày hiện tại vẫn chấp nhận chuỗi 6 số `180926`; không phát sinh từ thay đổi Hóa đơn.

- 2026-10-08: Thanh toán trước đã qua production build và diff-check phạm vi sửa; chưa UAT pixel trực tiếp trên browser để xác nhận vị trí nút `x`, icon lịch/time và dropdown ở mọi độ rộng màn hình.

- 2026-10-08: Tập hợp dịch vụ đã qua feature tests với bill không mirror nhưng chưa UAT trực tiếp Booking trong ảnh; cần tải lại Checkout để xác nhận dữ liệu branch hiện tại đáp ứng owner/trạng thái hợp lệ.

- 2026-10-08: Định dạng `dd/mm/yyyy` Checkout đã qua build/static review nhưng chưa UAT thao tác nhập đủ 8 số và chọn lịch trên browser với các độ rộng modal khác nhau.

- 2026-10-08: Đồng bộ font Checkout đã qua static scan và production build nhưng chưa UAT trực tiếp ở màn hình laptop nhỏ; cần kiểm tra độ rộng cột/bộ lọc với dữ liệu dài để xác nhận không phát sinh cắt chữ ngoài chủ đích.

- 2026-10-07: Chưa kiểm thử trực tiếp console trên browser sau khi sửa root/prop của Tìm kiếm hóa đơn; cần xác nhận transition và modal trong tab.

- 2026-10-07: Đã rà static các nhãn `*` và frontend build; chưa UAT từng modal trên browser. `AddMenuItemModal.vue` vẫn là placeholder: các select Loại thực đơn/Nhóm dịch vụ hiện chỉ có option rỗng, nên chưa thể lưu cho tới khi nguồn lựa chọn được triển khai. Trường custom mới cần khai báo `required`, `aria-required` hoặc class tương ứng để được nhận diện.

- 2026-10-05: Chưa UAT kéo BF từ phòng về Master trên dữ liệu trạng thái ảnh cũ vì bill mẫu đã thay đổi sau ảnh; cần đối chiếu một bill chưa thanh toán mới trên browser.

- 2026-10-05: Dữ liệu GAL1 đã tiếp tục thay đổi sau ảnh BF nên chưa UAT đúng trạng thái ảnh trên browser; cần đối chiếu lại khi phát sinh thao tác chuyển mới.

- 2026-10-05: Chưa đối chiếu tổng Master sau kéo GAL2 → phòng 106 trực tiếp trên browser. Test backend `test_quick_transfer_from_master_keeps_the_negative_audit_line` vẫn thất bại ở assertion mirror `booking_room_services` khi nguồn là Master; owner bill dương phòng đích và trạng thái audit nguồn đã qua các assertion trước đó. Cần xác minh contract mirror riêng trước khi sửa luồng chuyển dùng chung.

- 2026-10-02: Nhãn bị cắt đã bù theo đúng inset CSS 11px và frontend build đạt; chưa đối chiếu pixel trên browser với cùng một booking ở trạng thái bị cắt/chưa bị cắt.



- 2026-10-02: Room Plan resize qua 8 feature tests (55 assertions), chưa UAT trên browser hoặc DB branch thực. Ngày booking cha sau resize được tính từ các phòng active nên sẽ hiển thị trên màn hình khác đọc cùng booking; API và luồng thao tác của các màn hình đó không đổi.



- 2026-10-02: Dòng 292 đã qua `RoomMoveTest` và frontend production build nhưng chưa UAT trực tiếp modal trên browser hoặc đối chiếu với dữ liệu branch thực tế; xác nhận bộ lọc và lựa chọn phòng sau khi nạp danh sách đầy đủ.

- 2026-10-02: Dòng 271 mới sửa định danh render; chưa xác nhận bằng frontend build hoặc browser với ảnh/booking mẫu 09→10→11→12. Nếu vẫn lệch, cần đối chiếu mảng API booking với ngày hiển thị trước khi sửa thuật toán biên ngày. Dòng 273 mới giới hạn thao tác của giao diện HK; API booking vẫn theo permission hiện có và không nhận module HK cho mọi endpoint.

- 2026-10-01: Dòng 289 mới qua PHP lint và diff-check; chưa chạy `RoomLockTest` hoặc xác minh trực tiếp DB/UI demo. Workbook ghi Room Plan từng hiển thị “chờ kiểm tra”, còn mã API trước thay đổi ghi `vacant_ready`; cần truy vết nguồn sai khác UI/DB khi UAT.

- 2026-10-01: Dòng 290 mới UAT UI với một booking demo có bill chưa thanh toán trên HKT1; ca nhiều phòng và công nợ `AC` đã qua feature tests nhưng chưa UAT trên HKT2–HKT4. Predicate Master hiện vẫn xét cả ID nguồn `RegisterId1`/`RentalRoomId1`; việc phân loại nguồn và owner hiện tại ngoài thông báo dòng 290 chưa được thay đổi.

- 2026-10-01: Panel tiền VAT/phí phục vụ mới được kiểm tra syntax/build; chưa UAT trên GAL1 hoặc đối chiếu tiền trên từng `service_bill_details`. Bill legacy thiếu/null giá trị amount sẽ để trống theo chủ đích; cần xác nhận các dòng có data amount lưu sẵn hiển thị đúng.

- 2026-10-01: Bảng chi tiết bill mới qua PHP lint/frontend build; chưa UAT trên browser và bill legacy thật. Nếu bill cũ thiếu sản phẩm liên kết, giao diện dùng `OriginalRate`/`Amount` dự phòng; các trường tiền thuế/phí/giảm giá rỗng hiển thị dấu gạch ngang. `Amount` không được tính lại.

- 2026-10-01: Migration `2026_10_01_090000_add_service_bill_price_adjustment_role_config` chưa chạy trên DB chi nhánh; sau khi chạy, allowlist mặc định trống nên cần khai báo role được điều chỉnh giá. Rule này là bổ sung cho quyền post ngày cũ/phòng đã checkout, không thay thế các gate đó. Chưa UAT browser.

- 2026-09-30: Migration `2026_09_30_110000_add_checkout_314_315_316_configs` chưa chạy trên HKT1–HKT4. Ba allowlist role mặc định rỗng; nhập mã role theo branch để test. Hai cờ `Bill_TransBillPastDateToAnotherBK` và `AllowPostBillCheckedOutRoom` là cấu hình bật/tắt riêng, phải đặt `1` cho thao tác tương ứng.

- 2026-09-30: Chuyển bill Master liên Booking mới qua PHP lint/frontend build; chưa có test feature hoặc UAT trên DB local. Cần thử nguồn Master sang phòng và Master đích, xác nhận bill unpaid, dòng âm/dương, ServiceBillDetail, mirror phòng và chặn bill ngày cũ khi thiếu quyền.

- 2026-09-30: Chưa chạy tests hoặc UAT dữ liệu thật cho dòng 311/312/314/315/316. Các Hotel Config phải được điền theo từng chi nhánh (`Bill_TransBillPastDateToAnotherBK`, role allowlists, `AllowPostBillCheckedOutRoom`, `RoleUserPostBillCheckedOutRoom`, `RoleUserAdjustRoomRate`); backend fail-closed khi thiếu cấu hình. Cần đối chiếu UI/API với mẫu settlement và tài khoản DTX/Navy.

- 2026-09-29: Bản sửa payload kéo dịch vụ phòng chưa được chạy frontend build hoặc nghiệm thu trên browser/dữ liệu thực; cần thử kéo một bill có mirror và một bill legacy không có mirror, xác nhận chỉ bill chưa thanh toán được chuyển.

- 2026-09-29: Phòng `004` đã được cấu hình nội bộ và thanh toán guestless/service-only đã qua feature tests; chưa UAT browser hoặc post thanh toán thật. Cập nhật cờ mới áp dụng trên `pms_hkt1`; cần xác minh riêng các branch khác. Full suite còn 24 failure, 2 error, 3 skipped thuộc các vấn đề ngoài patch thanh toán phòng ảo.

- 2026-09-29: Room `0%` thiếu `is_internal=true` hoặc Room internal không theo tiền tố `0%` được liệt kê nhưng chưa tự cấp folio; cần xác minh cấu hình legacy trước khi thao tác. Chưa UAT browser thay đổi này; test/build kết quả sẽ cập nhật sau khi chạy.

- 2026-09-29: Migration khởi tạo folio hiện mới chạy trên `pms_hkt1`; hiện chỉ tạo mới Room `0%` có `is_internal=1` để tránh va chạm các báo cáo lọc riêng từng dấu hiệu. `down()` không tự xóa folio vì có thể đã phát sinh dịch vụ/thanh toán; folio mới không nối bill lịch sử.

- 2026-09-29: Folio ảo chưa được UAT trên browser/dữ liệu legacy. Migration mới chạy trên HKT1; chưa chạy trên HKT2–HKT4. Mapping importer `SP2100.BookingId=NULL` vẫn chưa xác minh; backfill không tự suy luận row mồ côi hoặc Booking không còn liên kết Room.

- 2026-09-29: Toàn lớp `BookingRoomServiceFolioTest` còn 4 lỗi trong các ca post FO/RM/HK vì kết quả test không có dòng `booking_room_services`; các ca hủy và chuyển dịch vụ tập trung đạt. Chưa UAT thao tác xóa/chuyển và hiển thị phòng ảo trên browser với dữ liệu legacy thật.

- 2026-09-29: Full PHPUnit suite hiện 436 passed, 24 failures, 2 errors, 3 skipped. Số failure/error giữ bằng lần trước (424 passed, 24 failed, 2 errors, 3 skipped); còn các vấn đề sẵn có về report contract, permission/config test và RoomOccupancyStatisticsTest (early departure 2 thay vì 1 do day-use). Không có test `VirtualRoomFolioTest` thất bại; chưa UAT browser với dữ liệu thật.

- 2026-09-25: Dòng 233 chưa nghiệm thu tương tác trên browser hoặc đối chiếu dữ liệu thật; đã xác minh `SalesInvoiceSettlementTest` 8/8, PHP lint và frontend production build.

- 2026-09-25: Dòng 292 mới được xác nhận bằng frontend production build; chưa kiểm tra tương tác Payment Modal trực tiếp trên browser.

- 2026-09-25: Chưa nghiệm thu browser cho Booking No Post, No Post từng phòng và Master post một phần; cần xác nhận UI hiển thị danh sách phòng bị bỏ qua.

- 2026-09-25: Dữ liệu phòng No Post cũ không được chuẩn hóa theo yêu cầu. Cờ phòng từng bị cascade từ Master vẫn được hiểu là cờ riêng của phòng và có thể tiếp tục chặn phòng đó khi Master đã tắt.

- 2026-09-25: Bốn test còn lỗi trong `BookingRoomServiceFolioTest` liên quan lưu `booking_room_services` cho FO/housekeeping; cần điều tra riêng. Chưa nghiệm thu browser các thao tác No Post và UI ngày/ca với tài khoản đăng nhập.

- 2026-09-24: Chưa nghiệm thu browser với dữ liệu thật cho kéo thả phòng, chỉnh mô tả inline và tài khoản ngân hàng; hai feature test backend liên quan chạy quá thời gian không trả output trong môi trường hiện tại nên cần chạy lại trên DB test ổn định.

- 2026-09-24: Dữ liệu lịch sử `payments` có thể còn `pack2=DPR, pack4=PY`; hệ thống không tự backfill, cần quyết định riêng nếu muốn sửa dữ liệu lịch sử.

- 2026-09-24: Feature tests Checkout hiện không khởi động được trong môi trường do connection `mysql_data` chưa được khai báo; cần cấu hình DB test rồi chạy lại. Dòng 238 cần rà soát/duyệt riêng các consumer ownership trước khi triển khai.



- 2026-09-23: Dòng 169/170/171 chưa được chạy migration trên 5 connection và chưa smoke-test procedure với dữ liệu thật; cần xác minh field thực tế của `service_bills`, `room_night_bills`, `payments` và branch permissions trước UAT.

- 2026-09-23: `ReportDefinitionController.php`, `ReportLookupController.php` và `ReportsPage.vue` là file dùng chung đã thay đổi để hỗ trợ Dòng 170; cần regression test các báo cáo multi-branch/các control tham số hiện có.

- 2026-09-23: Luồng JSON→HTML đã được kiểm tra bằng PHP lint, load definition và migration `2026_09_23_170000`/`180000` trên các database branch; chưa nghiệm thu trực quan Designer/preview/export với dữ liệu thật.

- 2026-09-23: Smoke-test chạy ngày 2026-09-23 trên cả 5 connection chưa có dòng dữ liệu cho các báo cáo doanh thu/công suất; cần đối chiếu preview/export với dữ liệu legacy thật sau khi có dữ liệu test. Dòng 160 có 21 dòng hệ thống và đã trả đúng field contract.

- 2026-09-22: Chưa nghiệm thu browser preview/in/PDF/Word/Excel với dữ liệu thật cho các row 150/151/158/164; smoke-test procedure hiện trả 0 dòng theo ngày chạy kiểm tra. Cần đối chiếu số liệu với hệ thống cũ trước khi chốt nghiệp vụ.

- 2026-09-22: Row 158 City Ledger dùng `payments` phương thức `AC` và tổng đối soát từ `payment_debt_settlements`; cần đối chiếu số liệu legacy thực tế. Card ID đang lấy `bookings.card_no` và chỉ che số, vì schema mới không có `payments.card_number`.







- 2026-09-23: Scope Booking Sections 3/8/13/14/15/16/18/19 chưa có runtime PHPUnit/browser UAT trên dữ liệu thật. Focused PHPUnit hiện bị chặn bởi connection `mysql_data`; frontend build có thể bị chặn trước Vite bởi native Tailwind oxide/Windows `spawn EPERM`. Cần kiểm tra thêm matrix quyền từng role, AV/over-room khi header edit không gửi room_allocations, realtime rollback và General Search sau hủy riêng phòng.







- 2026-09-23: Booking Sections 4/6/7/9/11/12/17/20 chưa UAT trên DB/browser thật. Cần xác nhận `IsRoomNightRoomDayUse` = 0/1, late check-in không bị coi day-use, chuỗi move 1209→1208→1209, RM service count sau bulk rate-only, nightly increase/decrease và undo destination move. PHPUnit không khởi chạy vì thiếu connection `mysql_data`; frontend build có thể bị Windows native Tailwind oxide `spawn EPERM`.







- 2026-09-23: Booking Sections 1/2/10 chưa UAT trên database/browser thật; test `BookingSectionsOneTwoTenTest` dừng trước assertion do connection `mysql_data` chưa cấu hình. Cần kiểm tra mô tả cọc tùy biến, cutoff ngày xác nhận, toast gộp nhiều phòng và Quick Update/deposit transfer.



- 2026-09-23: Payment quick update đã theo contract Checkout cho đích chuyển cọc (booking/phòng status 0/1), nhưng commit legacy `37917d9f` từng giới hạn dropdown phòng ở status 1; cần chốt khi UAT để tránh thay đổi phạm vi đích ngoài nghiệp vụ khách sạn.



- 2026-09-23: Booking room lifecycle regression tests cannot execute in the current environment because Laravel resolves the configured `mysql_data` connection, which is not available. Browser/UAT should verify day-use posting (`IsRoomNightRoomDayUse`) and manual child-breakfast amounts after date shifts on a configured branch database.



- 2026-09-23: Frontend production build is blocked before Vite compilation because `@tailwindcss/oxide-win32-x64-msvc` is missing and Windows reports `spawn EPERM`; no dependency files were changed.





- 2026-09-21: Row 152 migration `2026_09_21_180000` chưa được chạy theo workspace; nếu đã áp dụng ở môi trường đích thì cần migration tiến để đồng bộ template summary.



- 2026-09-21: Row 164 mở route `/reports` cần quyền `mgmt.report.view`, sau khi mở tab cần bấm **Hiển thị báo cáo**; `p_date` lấy `$today` của ReportsPage. Cần nghiệm thu trên tài khoản Night Audit thực tế.



- 2026-09-21: Chưa nghiệm thu trực quan preview, in, PDF/Word/Excel của `DEPOSITS_SALE` trên browser sau migration `2026_09_21_160000`; procedure và cấu hình Design/HTML đã được xác nhận trong database.



- 2026-09-18: Chưa có browser E2E với dữ liệu thật cho hai báo cáo 155/156; cần nghiệm thu trực quan preview, in và PDF/Word/Excel. Procedure 155 vẫn cần đối chiếu output BILL/PAYMENT với dữ liệu legacy thật trước khi chốt số liệu nghiệp vụ.



- 2026-09-17: Chưa có browser E2E cho selection Designer; cần kiểm tra thủ công chọn block → ô detail/static → block khác và mở lại template để xác nhận toolbar/panel không giữ target cũ và style legacy được bảo toàn.



- 2026-09-17: Chưa có browser E2E tự động cho thao tác mở → kiểm tra → lưu Designer; cần nghiệm thu thủ công report `ROOM_SPECIAL_REQUESTS` để xác nhận 9 cột và 2 hàng chi tiết lặp theo từng dòng sau khi nạp template đã lưu.



- 2026-09-17: `PaidCompanyDebtsReportTest::test_dataset_enricher_adapts_paid_company_debts` chưa chạy độc lập được trong test environment hiện tại vì SQLite in-memory thiếu bảng `users`; không liên quan procedure hoặc migration vừa sửa.



- 2026-09-16: Cần nghiệm thu trực quan ba mẫu báo cáo theo ảnh legacy trên dữ liệu thật của từng khách sạn, gồm mở/lưu không chỉnh sửa mẫu DTX để xác nhận giữ layout. Dữ liệu kiểm thử hiện xác nhận output procedure, binding và metadata Designer.



- 2026-09-15: Excel không hỗ trợ `letter-spacing`, border-radius, shadow, flex/grid tự do hoặc ảnh remote như trình duyệt; các template dùng các thuộc tính này cần nghiệm thu trực quan sau export.











- 2026-09-14: Designer v2 chưa tương đương toàn bộ DevExpress; còn thiếu canvas tọa độ/ruler/snapline, band động, expression/calculated fields, chart/barcode/subreport và phân trang thiết kế. Chưa chạy browser E2E cho phím tắt và Explorer.







- 2026-09-14: Cần kiểm tra thủ công trên trình duyệt với bảng lớn, đặc biệt vùng có `rowspan`/`colspan` sau thao tác thêm/xóa hàng hoặc cột; Designer chưa có engine dữ liệu/query và các control chuyên sâu của DevExpress.







- 2026-09-14: Chưa kiểm tra thao tác định dạng `static-table`/`table` trực tiếp trên trình duyệt và chưa có component test cho chu trình mở → chỉnh → lưu → mở lại; utility test, backend template test và build được dùng để kiểm tra hồi quy.



- 2026-09-11: Báo cáo Free trên ảnh legacy có cột `HTT`, nhưng chưa có mapping dữ liệu xác minh; template hiện giữ cột `Ca` theo contract hiện tại. Cần đối chiếu output legacy trước nghiệm thu.



- 2026-09-11: Báo cáo theo sản phẩm suy ra `StandardRate` từ `Rate` và `DiscountAmount`; cần đối chiếu trực tiếp với `vw_040` khi có database dữ liệu thật.



- 2026-09-10: Mapping ba cột tiền HK (`BillOriginalAmount`, `BillDiscountAmount`, `BillTotalAmount/BillAmount`) và công thức công nợ còn lại cần đối chiếu output legacy cùng dữ liệu; product summary có thể thiếu nếu dataset vượt giới hạn 5.000 dòng.



- 2026-09-10: COMPANY_DEBT phụ thuộc import `sales_invoices` và legacy keys; chưa chạy migration nên report chưa xuất hiện trong runtime database. `ReCreditLimit` được giữ riêng, không tự coi là `max_debt`.







## Change History







- 2026-09-09: `ROOM_STATUS_HISTORY` đổi bộ lọc `Số phòng` từ ô text thành dropdown; thêm lookup dùng chung `rooms`, cho phép `options_source=rooms`, và migration cập nhật metadata report đã tồn tại. `ReportsPage.vue` dùng renderer select động nên không cần sửa giao diện dùng chung.







- 2026-09-08: Hoàn thiện báo cáo `INHOUSE_GUESTS` theo `sp_285` và nhánh `RM/IsRoomNight` của `func_054`: quá khứ dùng room-night đã post, hiện tại/tương lai sinh cho phòng đang ở, giữ bill phòng ảo đã post và xử lý checkout đúng ngày hệ thống từ room-night ngày trước. Thêm migration/template/test độc lập, không sửa schema hoặc luồng nghiệp vụ dùng chung; test đạt 6/6 với 52 assertions và migration đã chạy HKT1-HKT4. HKT1-HKT4 hiện chưa có `booking_rooms` để đối chiếu acceptance bằng dữ liệu thực.







- 2026-09-08: Khi chạy `migrate:all` cho `INHOUSE_GUESTS`, công cụ đồng thời áp dụng ba migration `ROOM_STATUS_HISTORY` đang chờ (`140000`–`160000`) trên `pms_data` và `pms_db`; HKT1-HKT4 chỉ nhận migration báo cáo mới.







- 2026-09-08: Đồng bộ giao diện `ROOM_STATUS_HISTORY` với ảnh legacy trong workbook: A4 portrait, 5 cột đúng thứ tự, bỏ STT/dòng tổng, thời gian `dd-mm-yyyy HH:mm:ss` dùng ngày nghiệp vụ + giờ thao tác. Template/procedure đã cập nhật HKT1-HKT4; HKT1 trả 4 dòng đúng layout dữ liệu.







- 2026-09-08: `ROOM_STATUS_HISTORY` tách `business_date` khỏi `changed_at`: thao tác runtime lưu ngày nghiệp vụ từ `system_date_rolls`, còn `changed_at` giữ thời gian thực tế. Procedure lọc theo ngày nghiệp vụ; migration đã chạy HKT1-HKT4 và HKT1 trả đúng 4 dòng audit hiện có.







- 2026-09-08: Hoàn thiện báo cáo `ROOM_STATUS_HISTORY` theo legacy `sp_288`: bảng audit lưu `status_from_id`/`status_to_id`, procedure join `room_statuses`, command import giữ mã legacy chưa map, và `RoomController` ghi audit qua service riêng cho thao tác đơn/hàng loạt. Lỗi audit không chặn nghiệp vụ; test đạt 4/4 với 16 assertions và kiểm tra MySQL transaction/procedure đạt.











- 2026-09-05: Report Viewer tự đồng bộ template sau khi Designer lưu phiên bản/rollback, tải lại metadata trang và render lại dataset đang mở. API summary bổ sung bốn lề, tham số preview và `updated_at`; migration `EXTRA_BED` không còn ghi đè layout đã tồn tại. Test `ExtraBedReportTest` đạt 9/9, 69 assertions; frontend build đạt.







- 2026-09-03: Form Design tách định dạng số của cột bảng khỏi binding: cột giữ field chuẩn và `format=number`, compiler sinh modifier `|number`; mẫu cũ có modifier trong binding được tự chuẩn hóa. `ROOM_MOVES` dùng cấu hình này cho Rate/Rate1 và migration `2026_09_03_250000_sync_room_moves_column_formats` đồng bộ template.







- 2026-09-03: Chuẩn hóa `ROOM_MOVES` theo `sp_129/vw_017`: lọc ngày từ guest phòng đích, chọn `MIN(guest_id)`, giữ `BookingId1` không prefix, không loại lịch sử soft-delete, định dạng ngày/giá, đồng bộ STT với sort và đổi người thực hiện thành dropdown user hệ thống. Renderer bảng thường hỗ trợ modifier `|number`; migration `2026_09_03_240000_fix_room_moves_legacy_accuracy` cập nhật procedure/template.







- 2026-09-03: Sửa giá trị “Tất cả chi nhánh” của `CANCELLED_ROOMS` từ chuỗi rỗng sang `__all__`; tránh middleware `ConvertEmptyStringsToNull` biến lựa chọn thành chi nhánh hiện tại. Khi tổng hợp, controller truyền `__current__` cho procedure từng database và giữ `__all__` trong dataset trả về.







- 2026-09-03: Sửa `CANCELLED_ROOMS` khi chọn “Tất cả chi nhánh”: chỉ tổng hợp chi nhánh PMS trong `database_domains.branch_connections`, tránh database ngoài cấu hình làm hỏng request; frontend hiển thị đúng lựa chọn rỗng có nhãn và xóa kết quả cũ khi execute lỗi. Xác minh `SP1100.ShortName` → `room_classes.code`; migration `2026_09_03_220000_fix_cancelled_rooms_all_branches` cập nhật procedure.







- 2026-09-03: Form Design và `TemplateRendererService` hỗ trợ Group Builder động không giới hạn cứng số cấp: thêm/xóa/đổi thứ tự, chọn field từ `field_schema`, nhãn, điều kiện boolean/tinyint và ASC/DESC cho từng cấp. Renderer xử lý đệ quy; HTML cũ `groupBy/subgroupBy` vẫn tương thích. `CANCELLED_ROOMS` đã nâng sang cấu trúc `groups` và migration `2026_09_03_210000_upgrade_cancelled_rooms_group_builder` đã chạy HKT1-HKT4.







- 2026-09-03: Thiết kế lại cấu hình grouping của Form Design: dùng thẻ `Nhóm dữ liệu` với công tắc, trường nhóm, điều kiện bật nhóm và nhãn nội dung thuần; ẩn thẻ `<td>` kỹ thuật, tự tính colspan, sửa danh sách nguồn `rows`, đồng thời mô phỏng dòng nhóm ngay trên canvas. Các bảng không bật nhóm giữ nguyên.







- 2026-09-03: Canvas Form Design hiển thị trực tiếp nhãn `Nhóm theo` và điều kiện `Khi` trên block bảng. Panel thuộc tính bảng cho phép cấu hình trường nhóm, parameter bật nhóm và HTML dòng nhóm; toàn bộ đầu ra grouping được lưu trong mẫu.







- 2026-09-03: Form Design của block bảng đã hỗ trợ cấu hình `Chỉ nhóm khi tham số` từ các parameter boolean/tinyint của data source và compile thành `data-group-enabled-by`. `CANCELLED_ROOMS` lưu `groupEnabledBy=parameters.p_group_by_reason`; tránh mất điều kiện grouping khi chỉnh và lưu lại mẫu. Template không cấu hình giữ nguyên hành vi.







- 2026-09-03: Sửa runtime `CANCELLED_ROOMS` trên HKT1 còn dùng template grouping cũ dù checkbox tắt. Migration `2026_09_03_200000_sync_cancelled_rooms_group_switch` đã đồng bộ `data-group-enabled-by="parameters.p_group_by_reason"` trên HKT1-HKT4; kiểm tra runtime cả bốn database đều đạt.







- 2026-09-03: Hoàn thiện `CANCELLED_ROOMS`: ẩn Booking khỏi sidebar nhưng giữ tham số procedure; không loại lịch sử soft delete; đổi username người hủy sang họ tên từ `mysql_system` có fallback; “Tất cả chi nhánh” tổng hợp các branch được phép; grouping chỉ chạy khi bật. Migration `2026_09_03_190000_fix_cancelled_rooms_report_accuracy` đã chạy trên HKT1-HKT4. Renderer dùng chung chỉ thay đổi khi template khai báo `data-group-enabled-by`; báo cáo khác không bị đổi hành vi.







- 2026-08-28: Sửa riêng template `CANCELLED_BOOKINGS` để trạng thái tắt `p_show_room_info=false` hiển thị bảng tổng hợp. Renderer chuyển boolean `false` thành chuỗi rỗng nên template bổ sung selector `.summary-visible-`; migration `2026_08_28_192000_fix_cancelled_bookings_summary_visibility` chưa chạy theo yêu cầu người dùng. Không sửa renderer dùng chung. Test báo cáo đạt 4/4, 35 assertions.







- 2026-08-28: Bổ sung migration `2026_08_28_191000_update_cancelled_bookings_room_details`; khi bật “Hiển thị thông tin phòng”, `CANCELLED_BOOKINGS` lấy toàn bộ `booking_rooms` thuộc booking có log hủy booking, thay vì phụ thuộc log hủy riêng từng phòng. `Tổng phòng` dùng cùng nguồn; vẫn loại `rooms.is_internal`. Migration chưa chạy theo yêu cầu người dùng. Test báo cáo đạt 3/3, 30 assertions.







- 2026-08-28: Chuẩn hóa thời điểm hủy booking/phòng: `booking_cancel_logs.cancelled_at` dùng ngày nghiệp vụ mới nhất từ `system_date_rolls` kết hợp giờ thao tác thực tế. Hai luồng hủy giữ nguyên trạng thái và cascade; dữ liệu lịch sử không được tự động sửa. Test hủy riêng phòng đạt 1/1 (7 assertions), hủy toàn booking đạt 1/1 (4 assertions), báo cáo hủy đạt 2/2 (24 assertions).



- Known risk cập nhật: các log hủy đã tạo trước thay đổi vẫn giữ ngày máy chủ; cần quyết định backfill riêng vì không thể suy đoán ngày nghiệp vụ lịch sử. Việc lấy họ tên User cross-database và mapping import SP8052/SP8053 vẫn chưa hoàn tất.







- 2026-08-28: Dòng 107 triển khai độc lập báo cáo `CANCELLED_BOOKINGS` theo legacy `sp_284`, `sp_261`, `vw_034`; có chế độ tổng hợp booking và chi tiết phòng, loại `rooms.is_internal`, trả riêng `Adult/Baby/Child`. Không sửa luồng hủy/khôi phục, report engine hoặc schema nghiệp vụ.



- 2026-08-28: Migration `2026_08_28_190000_create_cancelled_bookings_report` đã chạy HKT1-HKT4. Kiểm tra HKT1 có 1 log hủy booking và 8 log hủy phòng; procedure trả đúng 1 dòng tổng hợp và 8 dòng chi tiết trong phạm vi ngày chứa `cancelled_at`. Test đạt 2/2, 24 assertions; frontend build đạt.







- 2026-08-28: Dòng 116 triển khai độc lập `DUE_OUT_ROOMS` theo legacy `sp_008`, dùng procedure `rpt_due_out_rooms` và template A4 ngang `DUE_OUT_ROOMS_STANDARD`; tổng theo ngày đi và toàn giai đoạn. Migration đã chạy HKT1-HKT4; HKT1 tháng 08/2026 trả 10 dòng/22 field và render không còn placeholder. Không sửa `DEPARTING_ROOMS`, schema hoặc mapping import.







- 2026-08-28: Trình thiết kế mẫu báo cáo đồng bộ thay đổi cỡ chữ vào `content_html` ngay khi kéo thanh điều chỉnh; cỡ chữ của từng block được ưu tiên có phạm vi ở canvas và báo cáo, tránh CSS riêng của mẫu ghi đè. Không đổi API, database hoặc logic dữ liệu báo cáo.







- 2026-08-27: Triển khai độc lập báo cáo `DEPARTING_ROOMS` theo legacy `sp_008` bằng migration `2026_08_27_130000_create_departing_rooms_report`, procedure `rpt_departing_rooms` và template `DEPARTING_ROOMS_STANDARD`; không sửa API/controller/frontend dùng chung, không đổi schema bảng hoặc mapping import.



- 2026-08-27: Báo cáo phòng đi hỗ trợ ngày đi, khu vực, công ty, đăng ký, loại phòng, tình trạng đăng ký, khách chính, Room Rate và Services Amount; loại phòng nội bộ/số phòng bắt đầu `0`, no-show, hủy và lịch sử chuyển phòng. Khi tắt Room Rate, Services Amount cũng bị tắt.



- 2026-08-27: Migration báo cáo phòng đi đã chạy trên HKT1-HKT4. Runtime HKT1 trả 2 dòng khách chính/4 dòng toàn bộ khách; HKT1-HKT4 đều trả schema 37 field và render HTML không còn placeholder. Test riêng đạt 2/2, frontend 23/23 và build đạt; full backend 88/134, giữ nguyên 46 lỗi nền trước triển khai.







- 2026-08-25: Row 112: in-house bookings such as GAL1 may add new rooms; existing checked-in, checked-out, cancelled, or transferred rooms and related data are preserved. No schema/API change.







- 2026-08-24: Đổi metric Availability từ `SOFAB` sang `BBC` ở API, Room AV và chi tiết; dữ liệu nguồn vẫn lấy từ `special_requests.code=babycot` và liên kết `booking_room_special_requests`.







- 2026-08-24: SpecialRequestsModal tải yêu cầu đã gắn trực tiếp từ `/booking-rooms/{roomId}/special-requests` khi phòng đã lưu; dữ liệu props chỉ là fallback cho phòng mới. Khắc phục hiển thị sai trong Thông tin đặt phòng.







- 2026-08-24: Booking Detail truyền chuẩn hóa `specialRequests` vào modal yêu cầu đặc biệt và phát sự kiện refresh sau khi lưu; khắc phục form không nạp các yêu cầu đã gắn.







- 2026-08-24: Dòng 124: chuẩn hóa mã `babycot`; Availability API đếm mỗi booking room có Special Request `babycot` một lần theo ngày, trả qua metric nội bộ `SOFAB`; Room AV hiển thị nhãn `BBC`. Không thay đổi schema.







- 2026-08-24: Special Request dòng 23 đã chuẩn hóa còn 3 mã hoạt động `honey_moon`, `birthday`, `baby_cot`; các mã ngoài nghiệp vụ được đặt `is_active=false` để giữ lịch sử. Modal lồng Quick Assign được bổ sung `pointer-events-auto`; API catalog chỉ trả danh mục active.







- 2026-08-24: Khắc phục danh mục Yêu cầu đặc biệt không hiển thị trong form: thêm `SpecialRequestSeeder` vào `BranchDatabaseSeeder` để dữ liệu `special_requests` được seed trên database chi nhánh; không thay đổi schema/API.







- 2026-08-24: Dòng 112 — Tạo đăng ký khóa chỉnh sửa inline khi booking có phòng đã ở/đã trả/hủy/chuyển (`booking_rooms.status=1,2,3,100`); dùng trạng thái phòng làm nguồn khóa thực tế, frontend khóa nút Sửa và backend từ chối cập nhật `room_allocations`. Không thay đổi schema.







- 2026-08-21: Hoàn thiện nền tảng multi-database: tài khoản/quyền/chi nhánh chạy trên `pms_system`, dữ liệu nghiệp vụ chạy theo `pms_hkt1`–`pms_hkt4`; thêm manifest ownership, kiểm tra quyền chi nhánh, migration/seed theo domain và test isolation bằng SQLite.



- 2026-08-21: Booking lưu `created_by_user_id`/`updated_by_user_id` cùng username snapshot, không tạo FK xuyên database. Không thay đổi payload API hoặc UX/UI. Chưa xóa bảng vật lý trùng từ kiến trúc cũ; cleanup cần backup và phê duyệt riêng.



- 2026-08-21: Dòng workbook 137 được chuẩn hóa bằng `RegistrationStatusMapper`: mã legacy `SP1311.BookingStatusId` được tra sang `registration_statuses.id`; frontend Room Plan/Quick Assign không còn fallback cứng về ID `1`. Chưa có importer production trực tiếp từ `SP2000.Status` vì nguồn legacy runtime chưa được cấu hình.







- 2026-08-21: Đã tách liên kết User dùng chung khỏi database chi nhánh: migration `2026_08_21_120000_decouple_system_user_foreign_keys` và `2026_08_21_120001_restore_system_user_foreign_keys` đã chạy trên `pms_system` và HKT1-HKT4; `CompanyController` và `InventoryCheckController` validate User trên `mysql_system`. Logic nghiệp vụ/backend/frontend giữ nguyên, chỉ loại bỏ FK nội bộ không hợp lệ; FK quyền tài khoản đúng trong `pms_system` được giữ lại.



- Known risk: các cột User ID ở bảng nghiệp vụ chi nhánh là tham chiếu logic; khi xóa User dùng chung cần kiểm tra dữ liệu audit/nghiệp vụ liên quan vì database không còn FK bảo vệ.







- 2026-08-21: Added `tests/Feature/Booking/BookingStatusMappingTest.php` for workbook row 137. It verifies new `registration_statuses.id` storage, legacy `booking_status_id` resolution, separation from operational `bookings.status`, and resource output. Result: 4 tests, 11 assertions passed.







**Last reviewed:** 2026-08-19







- 2026-09-03: Form Design hỗ trợ `customRows` trong Detail Table: thêm nhiều hàng trực tiếp trên canvas; mỗi hàng có nhiều ô với văn bản/binding/Count/Sum/Distinct Count, trường tổng hợp, colspan, căn lề, định dạng số và điều kiện hiển thị. `TemplateRendererService` chỉ tính aggregate cho các placeholder mới; mẫu cũ không khai báo giữ nguyên. `NO_SHOW` được nâng từ footer cứng sang hàng tổng cấu hình bằng Count.







- 2026-09-03: Dòng 117 triển khai báo cáo `NO_SHOW` theo `sp_054`/`sp_054_Division`: thêm procedure `rpt_no_show`, sidebar giữ tham số legacy All/Charge/No Charge, người dùng, sort và chi nhánh; template `NO_SHOW_STANDARD` cấu hình nhóm Charge/No Charge và cột theo Form Design. Gom tất cả chi nhánh chỉ chạy riêng cho `NO_SHOW`/`CANCELLED_ROOMS`, không tác động nghiệp vụ no-show hoặc báo cáo khác. Mapping service bill RM cần đối chiếu thêm nếu import legacy có cách ghi bill khác.







- 2026-08-28: Thêm báo cáo `DUE_IN_ROOMS` theo legacy `sp_006` bằng procedure/template riêng; lọc ngày đến, loại phòng, tình trạng đăng ký, khu vực, công ty, đăng ký và khách chính. Không thay đổi schema hoặc luồng booking dùng chung.







- 2026-08-20: Create Registration chuẩn hóa dạng phòng khi tra Rate Code; phòng FAM dùng `Family` thay vì dùng nhầm `FAM`, áp dụng cho dòng phân bổ, phòng mới và phòng chỉnh sửa.



- 2026-08-20: Create Registration tải lại Rate Code trước khi mở/áp mã giá, tránh dùng `Period` cũ sau khi giá vừa được cập nhật ở Rate Setup.



- 2026-08-20: Create Registration chống cache khi đổi Rate Code và tra trực tiếp bản ghi vừa tải theo loại/dạng phòng/ngày đến; dữ liệu runtime `test + FAM + Family + 2026-08-09` được xác minh trả giá `1`.



- 2026-08-20: Select Rate Code tại Create Registration truyền trực tiếp giá trị sự kiện để tránh tính giá bằng mã cũ/rỗng trước khi `v-model` hoàn tất cập nhật.



- 2026-08-20: Sửa khởi tạo dạng phòng tại Create Registration: fallback rỗng không còn khớp nhầm Room Form đầu tiên `Double`; kiểm tra runtime xác nhận `test + FAM + Family + 2026-08-09` hiển thị và giữ giá `1`.



- 2026-08-20: Booking create/update tự tính lại Rate Code từ database: non-daily dùng `DEFAULT`, daily dùng mapping từng ngày; lưu đồng bộ `booking_rooms.rate/base_price/rate_code` và RM từng ngày, không tin giá frontend gửi.



- 2026-08-20: Room Map/Booking Detail truyền trực tiếp Rate Code mới khi đổi select; GuestController phân biệt `IsDaily` khi cập nhật phòng, tránh dùng daily mapping cho mã giá không theo ngày.



- 2026-08-20: Room Map/Quick Assign/Booking Detail khi chọn lại placeholder giá phòng sẽ xóa Rate Code và khôi phục giá chuẩn theo loại phòng + dạng phòng.



- 2026-08-20: Rate Setup lưu ngay mapping từng ngày hoặc khoảng ngày bằng chế độ merge, bảo toàn ngày không chỉnh sửa và từ chối Code không thuộc Rate Code; không thay đổi schema.



- 2026-08-20: Room Map cập nhật Rate Code/giá cho cả nhánh người lớn và trẻ em, nhận giá `0`, fallback giá chuẩn đúng dạng phòng khi bỏ Rate Code và tải lại dữ liệu modal sau khi lưu.



- 2026-08-20: Dòng 134 — Booking Detail lưu `rate_code` khi chỉnh sửa Thông tin phòng; backend đồng bộ giá RM theo từng ngày từ ngày hệ thống trở đi, bảo toàn dòng RM quá khứ/đã post và fallback giá chuẩn khi bỏ Rate code.



- 2026-08-20: Room Map API bổ sung `rate_code` vào `RoomResource`; Booking Detail không còn dùng placeholder `RACK...`, hiển thị đúng Rate code đã lưu.



- 2026-08-20: Dòng 135 — Rate code chỉ nhận giá khớp đúng mã loại phòng và dạng phòng; thiếu cấu hình đúng dạng phòng trả giá `0`, không fallback sang occupancy khác.







- 2026-08-19: F129 OCC/AV: Room Plan now subtracts unassigned booking rooms from AV while counting them in OCC when `registration_status.is_availability = 1`; `is_availability = 0` remains excluded.



- 2026-08-19: F129 day-use: OCC/AV now includes booking rooms with `arrival_date = departure_date` on that date, using `booking_rooms.is_day_use` or booking-level `is_day_use`; Availability API verified 09/08 with OCC = 9 for GAL1/GAL2/GAL4.



- 2026-08-19: F129 room stats: `/rooms/stats` now excludes booking rooms whose registration status has `is_availability = 0` from current/projected occupancy and arrival/departure counters; physical room status counts remain unchanged.



- 2026-08-19: F129 Room Plan UI: resize giữ highlight cố định theo giai đoạn booking ban đầu; vùng auto-scroll phía trên khi kéo booking được mở rộng thêm 80px.



- 2026-08-19: Phần UI F129 về highlight resize, auto-scroll mở rộng và màu vàng nhạt đã được hoàn tác theo yêu cầu; các fix OCC/AV và day-use vẫn giữ nguyên.



- 2026-08-19: Room Plan mở rộng vùng kích hoạt auto-scroll phía trên thêm 120px khi kéo thanh booking; không thay đổi highlight hoặc màu bảng.



- 2026-08-19: Room Plan mở rộng overlay bắt sự kiện kéo theo cùng vùng auto-scroll phía trên (`headerBottom + 122px`), tránh dừng cuộn khi con trỏ đi qua thanh header.







- `HotelDefinitionSeeder` now fills missing service percentages with `5/8/0` (`service_charge`/`tax`/`special_tax`) and seeds every service as active; explicitly declared percentages remain unchanged.



- Correction: Room Map giữ nguyên sơ đồ lưới; các bộ lọc theo thông tin đăng ký, chọn nhiều phòng, đổi trạng thái hàng loạt và in Worksheet áp dụng ở chế độ danh sách.



- 2026-08-19: Room Map dạng lưới đã chuẩn hóa sắp xếp tầng/phòng, bổ sung lọc theo thông tin đăng ký, chọn nhiều phòng, đổi trạng thái hàng loạt và in Worksheet không kèm nhân viên.



- 2026-08-19: Bổ sung `user_id` nullable cho các bảng payment/post bill; model tự ghi `Auth::id()` khi tạo, API eager-load user và vẫn giữ username legacy để fallback/import.







- 2026-08-19: Dòng 119 của workbook được hoàn thiện ở runtime: `hotel_services.is_active` bật/tắt dịch vụ trong danh sách post bill; `fo-list` chỉ trả dịch vụ đang bật và được gán department `FO`. Quan hệ nhiều department qua `department_hotel_service` và bill lịch sử không bị thay đổi.







- Checkout registration filters now distinguish active Reservation/Inhouse rooms from checked-out history; date controls default off and apply only after confirmation.



- Front Desk service posting now preserves FIT/GIT ownership: FIT remains on the room folio, GIT moves the current owner to Booking Master while retaining source room/guest fields.



- Extra Bed quantity/rate synchronization preserves the configured FIT/GIT flag; manual Front Desk service posting defaults to FIT.



- Checkout room panels now classify posted bills by current owner fields before legacy source/description fallbacks, preventing Master-owned RM from reappearing under source rooms.



- Child-breakfast service synchronization preserves each daily FIT/GIT setting instead of forcing all extra-charge rows to Master.



- Checkout service rows are ordered by business date and posting time; generated child-breakfast bills preserve the child-specific description.



- Quick Transfer groups room and Master candidates consistently by `ServiceBill.ServiceId`; group headers use configured FO service descriptions instead of bill-specific text.



- Master Room Rate is prospective only: the current flag selects the owner of newly generated room-charge bills; existing bills remain classified by their stored current-owner fields.



- Checkout service rows use `Tax` and `ServiceCharge` from the linked posted bill, falling back to booking setup values only before a bill exists.



- New service bills snapshot all three configured tax rates: hotel services use `hotel_services`; housekeeping details use each product profile and mixed-rate headers remain `0` instead of inventing a combined percentage.



- Hotel Service configuration exposes CRUD for `service_charge` and `include_service_charge`; values are no longer forced to zero by the frontend.



- Checkout housekeeping rows resolve their description from `hotel_services.name` through the posted bill `ServiceId`; product names stay in bill details, while housekeeping notes appear only in the invoice popup and remain available for bill adjustment.



- Housekeeping outlets have a dedicated `show_in_add_service` flag; it filters Add Service tabs only, while Create Menu continues to show every active outlet.



- Housekeeping outlet configuration exposes direct switches for `is_active` and `show_in_add_service` with immediate API persistence.



- Fresh-schema migrations now define service-detail quantity, service operator employee codes and housekeeping outlet visibility in their original create-table migrations; the three redundant add-column migrations were removed.



- Housekeeping outlets store three runtime-only default tax/charge percentages used to initialize newly created menu products; editing existing products keeps their persisted rates.



**Source of truth:** current repository contents; PHP 8.4.22 is available for Laravel migration commands.







- 2026-08-18: Room Map danh sách “Đang ở” và “Đã đi” dùng chung giao diện với “Đã đến”; “Đã đi” tách phòng chưa trả và phòng đã trả theo trạng thái/ngày đi.















- 2026-08-21: Dòng 137 workbook — chuẩn hóa mapping trạng thái Booking: `bookings.registration_status_id` lưu `registration_statuses.id`; `registration_statuses.booking_status_id` giữ mã legacy SP1311; `bookings.status` chỉ giữ trạng thái vận hành. Resource không còn fallback `booking_status_id` sang `id`. Runtime kiểm tra 8 trạng thái và 0 booking tham chiếu FK không hợp lệ.







## Dòng 138 — Booking room persistence







- 2026-08-25: Chuẩn hóa ngày chuyển phòng theo semantics `[arrival, departure)`: phòng cũ kết thúc đúng ngày chuyển, phòng mới giữ ngày checkout ban đầu; cả API chuyển phòng và `moveToRoom()` dùng trạng thái lịch sử `100`.



- 2026-08-25: Khi đổi ngày đi của phòng Reservation/Inhouse, lịch checkout dự kiến của phòng, khách và trẻ em được đồng bộ về ngày mới, giờ `12:00:00`.



- 2026-08-25: Bổ sung lưu `reason` riêng cho phòng cũ, chuẩn hóa `note` mô tả chuyển phòng, đồng bộ guest và pivot trẻ em trong `moveToRoom`; không thay đổi schema.



- 2026-08-25: Auto test dòng 138 bổ sung trường hợp `moveToRoom` có guest breakfast và trẻ em/chi tiết ăn sáng; `RoomMoveTest` đạt 8/8, 46 assertions.







## Dòng 139 — Booking room guest persistence







- 2026-08-25: Migration audit trẻ em đã chạy riêng trên `mysql_hkt1`–`mysql_hkt4`; không chạy các migration pending không liên quan. Kiểm tra sau migrate: cả bốn DB có schema mới, hiện chưa có dòng `booking_room_children` cần backfill.



- 2026-08-25: Test trọng tâm dòng 138–139 đạt 14/14, 75 assertions; frontend unit 19/19 và production build đạt. Full backend đạt 79/125, 45 lỗi 403 do fixture thiếu quyền và 1 lỗi multi-database có sẵn, không phát hiện lỗi mới trong suite trọng tâm.



- 2026-08-25: Bổ sung ngày/giờ/người check-in, checkout cho `booking_room_children` theo phần đã xác minh của `SP2500`; giữ nguyên ID trẻ và breakfast detail khi chuyển phòng.



- Known risk: `SP2500.Breakfast`, `RentalRoomIdOriginal`, `ChildIdOriginal`, `IsInfant` chưa xác minh mapping import đầy đủ.



- 2026-08-25: Checkout/restore trẻ em đồng bộ pivot phòng; restore đưa lịch checkout dự kiến về `departure_date`, `12:00:00` thay vì để trống.



- 2026-08-25: `BookingRoomGuest::creating` mặc định `actual_checkout_date` theo ngày đi phòng và `actual_checkout_time=12:00:00`; checkout thực tế vẫn ghi đè ngày/giờ thao tác. Không thay đổi schema; `RoomMoveTest` đạt 8/8, 48 assertions.







- 2026-08-25: BookingRoom mặc định `CheckoutDate` theo `departure_date` và `CheckoutTime=12:00:00` cho Reservation mới; checkout/chuyển phòng ghi thời điểm thực tế. Khi chuyển phòng, guest cũ được bổ sung giờ đến nếu thiếu và guest phòng mới kế thừa `breakfast`. Test `RoomMoveTest` đạt 7/7. Chưa thay đổi schema; `CheckoutDate`/`CheckoutTime` được giữ để tương thích legacy.







## Room Plan registration status







- 2026-08-24: Dòng 149: Room Plan tách tính tiền Booking theo ngày hệ thống; quá khứ lấy bill hợp lệ đã phát sinh và loại dịch vụ post tay không thuộc setup, hiện tại/tương lai lấy dữ liệu setup chưa post cùng RM/EB/phụ thu trẻ em. Không đổi schema/API; frontend build đạt.







- 2026-08-21: Room Plan quick booking now loads and requires a visible registration status selection from `/api/bookings/init-dropdowns`; hard-coded status `1` was removed. UX remains scoped to Room Plan.



- 2026-08-21: Room Plan Booking modal is draggable by its blue header and constrained within the viewport; form fields and save logic are unchanged.



- 2026-08-21: Dòng 140 runtime: thêm `GuestStatusSyncService`; `booking_room_guests.status` là nguồn trạng thái theo lần lưu trú, còn `guests.guest_status` được tổng hợp từ toàn bộ phòng/booking của khách. Đã tích hợp check-in, undo check-in, hủy phòng/booking, no-show và khôi phục; backend test 121/121 đạt.







## 1. Project Purpose







This is a replacement PMS that clones the legacy system into a new application.







- Clone legacy features, UX/UI interactions and business logic faithfully unless a change is explicitly approved.



- Support importing legacy-system data after feature parity is complete.



- The project is developed by multiple contributors, each responsible for one or more legacy features.



- Vietnamese is the primary business/UI language, with a partial English switch.







## 2. Runtime Architecture







```text



Browser



  -> Vue 3 SPA (`frontend/`)



  -> Axios client at `/api` with Sanctum bearer token



  -> Vite development proxy / Laravel public build output



  -> Laravel API (`backend/`)



  -> Eloquent models, migrations, seeders



  -> MySQL / MariaDB (bắt buộc kết nối CSDL MySQL cho toàn bộ dự án)



```







| Area | Location | Notes |



|---|---|---|



| SPA entrypoint | `frontend/src/main.js` | Vue, Pinia, router, global stylesheet |



| Routes/auth guard | `frontend/src/router/index.js` | All routes except Home/Login need `pms_token` |



| HTTP client | `frontend/src/services/http.js` | `/api`, Bearer token, language headers, 401/419 logout |



| API definitions | `backend/routes/api.php` | Public login plus Sanctum-protected routes |



| Booking domain | `backend/app/Http/Controllers/Api/Booking*Controller.php` | Largest business-rule area |



| Availability | `backend/app/Services/RoomAvailabilityService.php` | Reservation/room availability logic |



| Legacy DB reference | `old_database_struct/` | Documentation only; do not assume it is current schema |







## 3. Major Modules







| Module | Frontend | Backend domain | Current scope |



|---|---|---|---|



| Authentication & shell | `LoginPage.vue`, `MainLayout.vue` | `AuthController`, Sanctum | Login/logout, user settings, language/theme, system date/shift |



| Reservation | `pages/reservation/` | Booking, BookingRoom, Guest, Availability | Create/update/cancel/copy/restore booking; rooms, guests, services, requests |



| Front desk | `pages/frontdesk/` | BookingRoom, Payment, Room | Check-in, room movement, checkout/payment UI |



| Housekeeping | `pages/housekeeping/` | Room, inventory, lost & found | Operations, minibar/laundry/service charging screens |



| Configuration | `pages/config/`, `pages/system/` | Rooms, rates, companies, users, templates | Hotel/master-data and administration settings |



| F&B | `pages/fnb/` | Outlet, table, product, order, party, promotion | Restaurant tables/orders, party events, menu/printers/reports |



| Reports | `pages/reports/`, `pages/fnb/ReportPage.vue` | mixed/read models | PMS and F&B reporting UI |







## 4. Key Business Flows







### Reservation lifecycle



1. Create booking header with source/company/status/date validations.



2. Add one or more booking rooms with dates, rates, guest counts and room type/form.



3. Check availability; either block or warn based on overbooking setting.



4. Auto-assign or manually assign a physical room; prevent overlapping stay/lock conflicts.



5. Add guests, children/breakfast details, special requests and pre-set services.



6. Check in, then allow constrained updates, room upgrade/split/move/merge/unassign.



7. Record deposits/payments; support split and transfer operations.



8. Cancel or restore booking with audit history.







### F&B lifecycle



1. Configure outlet, location, table, menu product/category, printer and promotion.



2. Create/synchronise active table orders and items.



3. Transfer a table or selected items when required.



4. Manage party/sub-party orders and payments; print logs provide auditability.







## 5. Important Data and State







- Runtime migrations: `backend/database/migrations/`; current schema includes users, hotel/room masters, bookings, payments, F&B, activity logs and user settings.



- Housekeeping service posting uses new-system tables `service_bills`, `service_bill_details`, `housekeeping_service_bills`, and `housekeeping_service_bill_details`; legacy `SP*` tables are reference only.



- Seeders: `backend/database/seeders/`; use for baseline hotel, booking status, system date, templates and F&B samples.



- Browser state: `pms_token`/`pms_user` in session storage; UI language/theme and selected branch in local storage.



- System business date: latest `system_date_rolls` record, falling back to Asia/Ho_Chi_Minh current date.







### Legacy SP3000 service-bill contract







Reference schema: [`old_database_struct/db_schema/ProVistaDTXHotel/tables/SP3000.md`](../old_database_struct/db_schema/ProVistaDTXHotel/tables/SP3000.md).







- `Ma` is the service-line primary key; `Date` is the service-use/business date selected when posting the bill and may differ from `CreatedDate`/`CreatedHour`, which record when the bill was created using the current system date/time.



- `Guest` stores the room guest name; a booking/master bill stores the booking name. `RefId` stores the manually entered bill reference for HK/FB-related bills.



- Department/outlet mapping: FO = Front Desk/PMS, HK = Housekeeping, FB = Restaurant; outlet examples are RC (front desk), MB (minibar), LA (laundry), BR (broken), or the F&B outlet code.



- `ServiceId`, `DescriptionServive`, `Quantity`, `Amount`, `ServiceCharge`, `SpecialTax`, `Tax`, `Currency`, `Exchange` store the posted service, description, total quantity/amount, charges/taxes and currency. FO keeps posted quantity; HK/FB header quantity is `1` because detail quantities live in their source tables. Currency is VND and exchange is `1` for the current single-currency scope.



- `Edit` is the service-line edit flag (`0` active, `1` deleted). `Folio` identifies the payment folio. `PaymentID` is nullable until payment and corresponds to the payment record. `VATNumber`, `Serial`, `InvoiceNumber`, `VatId` and `InvoiceId` are populated by VAT/sales-invoice flows (`InvoiceId` references the sales invoice line identifier; `VatId` references SP8004).



- Original ownership fields preserve where the bill originated: `RegisterId1` for a booking/master, or `RentalRoomId1` + `CustomerId1` for a room-posted bill; master has no rental room/customer. `CompanyId1` is the original company. Current-location fields `RegisterID2`, `RentalRoomId2`, `CustomerId2`, `CompanyId2` change after moving a bill while the `...1` fields remain unchanged.



- `Status`: `1` unpaid, `2` paid, `3` cancelled, `4` transferred. Cancel/transfer operations create a negative offset line; transfer also creates a new line at the destination and updates the old/source lines according to the legacy adjustment behavior.



- `Pack1` records the negative-line ID for cancellation/transfer; `Pack3` records the FB negative-line ID or is set to `1` during accounting revenue pull. `Pack2` is currently unused. `AdjustmentBillId` points to the old bill for adjustment operations. `MisaRefId` is reserved for MISA integration and currently unused.



- `Year`, `Month`, `Day` denormalize the service date. `CreatedUser` is the bill creator; `Username` is the user who posted it; `Ca` is the posting shift. `Updated*` fields are legacy audit fields.



- The following legacy fields are currently unused and should not drive new behavior: `NotPrint`, `BillExchangeRate`, `BillExchangeAmount`, `DebitAccount`, `CreditAccount`, `RevenueAccount`, `CostAccount`, `ParentBillId`, `OwnerUser`, `RootOwnerUser`, `ExchangeRate1/2`, `TotalAmount0/1/2`, `Currency0/1/2`, `ConvertRate/Amount`, `ConvertRate2/Amount2`, `IsSyncT`.



- Import/clone mapping must preserve service date versus creation timestamp, original versus current ownership, folio/payment/status, outlet, negative adjustment relationships and VAT references; do not infer these from the current room after a transfer.







## 6. Current Status



- 2026-10-21: Dòng 442 Kế hoạch phòng đã sửa phép cộng EB số lượng 0. Dữ liệu EB vẫn giữ nguyên; tổng Tiền DV/Booking/tooltip đọc đúng dữ liệu theo ngày. Chưa UAT trực tiếp trên browser.



- 2026-10-21: Dòng 443 Kế hoạch phòng đã triển khai kiểm tra AV dự kiến khi kéo sang loại phòng khác. Cấu hình không over chặn tuyệt đối; cấu hình cho over chỉ lưu sau xác nhận. Chưa UAT browser với dữ liệu thật.



- 2026-09-10: Hoàn thiện phạm vi tách biệt cho mẫu tham chiếu LA/BR/MB và công nợ: LA dùng `groups` hiện hành, CSS giữ định dạng sau khi Designer biên dịch lại; bộ lọc HK mặc định Mã/ASC theo ảnh; thêm adapter dataset chỉ xác thực hình dạng; công nợ giữ chi tiết giải trừ theo tham số hiển thị. Chưa đăng ký report/API hoặc chạy migration vì còn thiếu contract query đã xác minh.



- 2026-09-09: Đã tạo tách biệt provider trình bày LA/công nợ, bộ lọc HK và test không DB; agent chính hoàn thiện bản nháp sau khi hai Luna chạm giới hạn sử dụng. Chưa đăng ký report/API, chưa sửa code dùng chung, chưa chạy migration; BR/MB chưa có template/query riêng. Chi tiết tại `docs/reports/housekeeping_invoices.md` và `docs/reports/company_debt.md`.



- 2026-09-07: DAY_USE_ROOMS now enforces `registration_statuses.is_availability=1` and honors Room/ArrivalDate ASC/DESC in migration `2026_09_07_160000_create_day_use_rooms_report`.



- 2026-09-07: Removed combined N.Lớn/EB/T.Em output from DAY_USE_ROOMS procedure, source metadata and stored template via 2026_09_07_162000_remove_day_use_combined_guest_column; Adult/Baby/Child remain separate.



- 2026-09-07: Booking create/update/add-room flows now synchronize authoritative `bookings.is_day_use` to `booking_rooms.is_day_use`; existing legacy rows still require resave or approved backfill.



- 2026-09-07: Added one-time `2026_09_07_161000_backfill_day_use_to_booking_rooms` to align existing non-deleted room rows with booking Day Use flags; migration down is intentionally no-op.



- 2026-09-07: Implemented isolated DAY_USE_ROOMS report from legacy sp_132 with detail-level booking_rooms data, separate Adult/Baby/Child columns, and internal-room exclusion via rooms.is_internal. No shared frontend/API/booking/checkout logic changed.



- 2026-09-07: Report preview được phóng cố định 125% riêng trong viewer để chữ và font đậm dễ đọc hơn; template, dữ liệu, in và export giữ nguyên tỷ lệ gốc.



- 2026-09-05: EXTRA_BED was corrected against func_054 and current posting flows: posted bill quantity now prefers linked EB/header data, historical virtual-room bills remain visible, availability filters were removed, future setup starts at PMS system date and is deduplicated, nightly room rate prefers room_night_bills, and the template uses Vietnamese labels with ISO date grouping. Focused tests pass 7/7, 60 assertions; MySQL branch runtime validation is pending approval.



- 2026-09-05: Added isolated EXTRA_BED report migration/procedure and standard landscape template. The report separates unposted booking_room_services EB rows from posted service_bills EB rows, supports date and booking filters, and does not change shared Checkout/Night Audit/frontend logic. Added focused contract tests and report documentation. Runtime validation requires MySQL data.







- 2026-09-04: Bổ sung hiển thị `groupFooter` cho bảng grouping cấu hình trong `TemplateRendererService` và preview Band Designer; subtotal dịch vụ không còn bị bỏ qua khi template dùng `data-group-configured="1"`.



- 2026-09-04: SUPPLEMENTARY_SERVICES duoc dieu chinh de dropdown Dich vu chi chon mot gia tri; migration 2026_09_04_120000_set_supplementary_services_single_service da cap nhat database hien tai.



- 2026-09-04: Hiệu chỉnh `SUPPLEMENTARY_SERVICES`: loại `RM` khỏi lookup, đổi multi-select sang dropdown checkbox, sửa subtotal/định dạng tiền và đồng bộ A4 dọc qua migration `2026_09_04_110000_fix_supplementary_services_report_layout`; không thay đổi logic nghiệp vụ khác.



- 2026-09-04: Triển khai độc lập báo cáo `SUPPLEMENTARY_SERVICES` theo dòng 106: procedure `rpt_supplementary_services`, template `SUPPLEMENTARY_SERVICES_STANDARD`, bộ lọc ngày/khoảng ngày và chọn nhiều dịch vụ; không sửa schema nghiệp vụ hoặc logic booking/checkout.



- 2026-09-03: `NO_SHOW` đã hiệu chỉnh theo `sp_054`: tiền dự kiến lấy từ `booking_room_services` RM/fallback giá phòng; Charge xác định riêng qua `service_bills + room_night_bills.is_room_night=1`; No Charge không cần bill và đối chiếu đúng ngày fallback. Lọc user theo `booking_rooms.created_by`, gộp đa chi nhánh hỗ trợ ASC/DESC và đánh lại STT. Migration `300000`/`310000`/`320000` đã chạy HKT1-HKT4.



- 2026-09-03: Đã gộp logic cuối của ROOM_MOVES vào migration chính 100000 và NO_SHOW vào migration chính 260000; các migration hiệu chỉnh sau đó được giữ dưới dạng no-op tương thích, không reset hoặc xóa dữ liệu.







- 2026-09-03: Thêm report độc lập `CANCELLED_ROOMS` theo `sp_261`/`sp_261_Division`/`vw_034`, dùng dữ liệu log hủy phòng và template riêng; không sửa `CANCELLED_BOOKINGS` dòng 107 hoặc logic hủy hiện tại.







- 2026-09-03: Tạo `.codex/docs/reports/data_retrieval/` với quy trình lấy dữ liệu report, mapping bảng/field/template, danh sách procedure runtime và các report legacy chưa triển khai. Chỉ cập nhật tài liệu, không thay đổi runtime.







- 2026-09-03: Triển khai độc lập dòng báo cáo chuyển phòng `ROOM_MOVES` theo legacy `sp_129`/`vw_017`; thêm procedure `rpt_room_moves`, template `ROOM_MOVES_STANDARD`, cấu hình report và test. Không sửa frontend, API dùng chung, logic chuyển phòng hoặc schema/import nghiệp vụ.



- 2026-09-03: Cập nhật layout `ROOM_MOVES_STANDARD` theo mẫu legacy: bổ sung STT, ngày đến, BK chuyển và dùng tên loại phòng cũ/mới; thêm migration layout riêng, không sửa report engine/frontend dùng chung.



- 2026-09-03: Tách header `ROOM_MOVES_STANDARD` thành các block riêng trong Template Editor để không gom thông tin khách sạn, divider, tiêu đề và khoảng ngày vào cùng một text block.







- 2026-08-28: Sửa cảnh báo/lỗi Template Editor khi `templateId` còn `null` hoặc `parameter_defaults` từ API là `null`: chỉ mount modal khi có ID hợp lệ, chuẩn hóa defaults thành object, bảo vệ vùng render và tải dữ liệu ngay khi modal được mount. Không đổi API/database.







- 2026-08-28: Bổ sung báo cáo `OOS_LOCK_HISTORY` theo legacy `sp_059` bằng migration `2026_08_28_170000_create_oos_lock_history_report`, procedure `rpt_oos_lock_history` và template `OOS_LOCK_HISTORY_STANDARD`. Triển khai độc lập trên `room_locks` với `lock_type=OOS`, không thay đổi API/controller/model khóa phòng hoặc báo cáo OOO.







- 2026-08-27: Bộ chọn khoảng ngày báo cáo đã dùng phép tính ngày local thay cho `toISOString()`, sửa lệch một ngày ở các preset Hôm qua/Tuần này/Tháng này trong múi giờ Asia/Bangkok.







- 2026-08-27: Các báo cáo phòng ở, phòng miễn phí và lịch sử khóa OOO đã được hiệu chỉnh. Phòng ở tính tỷ lệ theo phòng duy nhất; phòng miễn phí áp dụng `TachFOC` và gộp bill RM theo phòng/ngày; bộ lọc user OOO đọc System DB. Migration `170000` đã chạy trên HKT1-HKT4.







- 2026-08-27: Đã rollback toàn bộ triển khai `DEPARTING_ROOMS` để quay lại bước lập kế hoạch theo mẫu báo cáo có sẵn. Migration, procedure, cấu hình, template và thay đổi file dùng chung đã được gỡ trên HKT1-HKT4; `ARRIVING_ROOMS` được giữ nguyên.







- 2026-08-26: Dòng 107 — Availability thống nhất metric hiển thị `BBC - Baby Cot`; backend chỉ nhận mã Special Request canonical `BC` từ `booking_room_special_requests`, tính theo khoảng `[arrival_date, departure_date)` và loại trừ ngày checkout. Frontend build đạt; PHP lint đạt.







- Workbook issue row 131 is implemented in Create Registration: rate lookup now uses room-class ID/code and daily mappings, accepts configured zero/FOC prices, preserves an agreed rate when room class changes, and reloads the new-class price only after explicit Rate code selection. No API or schema change was added.



- Rate Setup now normalizes plan matrix keys before display/save. Existing duplicated prefixes such as `TEST2_mini_mini_*` no longer hide values in the plan modal or daily grid; canonical keys are preferred and recognized duplicates are cleaned on the next save.







- Workbook issue row 126 is implemented: arrival lists use room-level arrival dates, module-specific actions and booking-code navigation are applied, and cancel check-in is protected by `RoleUserCancelCheckIn` plus the system date.











- Workbook issue row 122 was implemented for Room Map: selected-date loading, daily EB, guest totals, Birthday/Honeymoon indicators and configurable compact card/text sizing are now supported. Existing API fields and booking logic remain compatible; no schema migration was added.







- Workbook issue row 125 now separates Room Map context-menu actions by module: Reservation shows registration only, Front Desk keeps current actions with role-controlled room-status changes, and Housekeeping shows HK invoice plus room-status changes. Backend status and room-lock endpoints enforce the module rule.











- Issue workbook row 120 was fixed in Room Map: the teleported context menu now anchors beside the selected room, switches sides when needed, uses rendered dimensions and viewport-safe coordinates; submenu alignment adapts near the lower-right viewport. No API or database change.







- Workbook snapshot was refreshed from the user-provided `DANH SACH BANG TRONG HE THONG.xlsx` dated 2026-08-18; see `.codex/docs/system_workbook/06_latest_snapshot_2026-08-18.md`. This documentation-only update does not change runtime code or schema.







- Room Plan Front Desk (`/frontdesk?tab=room-plan`) maps booking bars from `registration_status.name`; the booking card keeps its existing Room Plan color while the bottom stay line and tooltip status label use `registration_status.color`. Bookings with `registration_status.is_availability = 0` remain visible but are excluded from OCC calculations, including unassigned bookings. No API or database schema was changed.







- `bookings.is_master_room_rate` affects only new `RM/ER` bills. Toggling it does not move old bills; Checkout display/totals, settlement and checkout validation use each bill's stored `RentalRoomId2/CustomerId2`. Manual transfers do not change the flag.



- Quick Transfer candidate headers are data-driven: category uses `service_bills.ServiceId`, while the label uses the configured `FO` description with catalog name/code fallback. The modal has no hard-coded service-category labels.



- Checkout sorts services by service date/time with a stable ID fallback. Manual Room Charge and Night Audit normalize generated `BD` descriptions to `Phụ thu ăn sáng trẻ em - <tên trẻ>`; Night Audit matches setup-service dates with `whereDate`.



- Child-breakfast FIT/GIT now reflects the persisted flag. Updating a `BD` owner matches the existing setup service by calendar date without duplicates, and Room Charge posts `is_room=0` BD bills to Master.



- New service bills retain legacy username audit fields and additionally snapshot the authenticated employee code and current system shift. Checkout resolves the employee name by code, with username fallback for historical/imported bills.



- Checkout Room Charge now posts pending Booking setup services for each selected room/date in the same transaction; FIT/GIT ownership and Folio are preserved, while already-linked, posted and out-of-range rows are skipped.



- Front Desk Add Service reads services assigned to hard-coded department `FO` through `department_hotel_service`; its dropdown shows service names without embedded prices and the modal is draggable within the viewport.



- Service Collection still persists legacy positive/negative transfer audit rows. Checkout Master now hides transferred/cancelled audit rows (`Edit=1` or `Status=3/4`) while retaining paid history.







- The `modules` registry seeds the six current portal modules using verified legacy `SP1603.Module` codes (`SALE`, `FO`, `HK`, `RPPMS`, `ST`, `FB&SK`). It is data-only for now: frontend cards, routes and authorization remain unchanged; F&B outlets still come from `outlets`.



- Hard-coded data must be documented under `.codex/docs/hardcoded/`; `/pms` module cards are intentionally hard-coded in `frontend/src/pages/PmsPages.vue` until module authorization/menu loading is approved.



- Front Desk and Night Audit bill descriptions now use `department_hotel_service.description` for the configured service and append the physical room number; the hotel definition seed supplies descriptions for all 27 default services.



- Lost & Found uses the approved `lost-found.html` layout in the shared Housekeeping/Room Map Vue component. CRUD uses `/api/lost-and-found`; date controls display `dd/mm/yy` with a calendar picker, while the PMS schema intentionally omits legacy `SP1333` time fields and retains creator username, multiple images, report/guest/storage extensions, filters and pagination.







- Đã thêm cấu hình outlet/menu riêng cho module HK qua bảng `housekeeping_outlets` và các API `/api/housekeeping/outlets`; không dùng API/bảng `outlets` của F&B. Card cấu hình mới tại `/config` mở màn hình quản lý outlet HK, và post bill HK lấy mã outlet/dịch vụ từ cấu hình. Tìm kiếm hóa đơn và Checkout vẫn dùng dữ liệu bill hiện có, chưa đổi logic thanh toán.







- No Post is implemented in Checkout for Booking Master and individual rooms. Master updates cascade to rooms; an individual room can override the value. Housekeeping-source posting is rejected for No Post rooms, while Front Desk and Night Audit remain allowed.



- Checkout supports per-payment debt settlement for an `AC` payment line. Each settlement is independently recorded and soft-deletable; settlement cannot exceed that debt line's remaining amount.







- The codebase has 153 Vue SFCs, 68 Laravel models, around 47 API controllers and 55 migrations.



- Active work area: PMS -> Front desk -> Checkout tab (`frontend/src/pages/frontdesk/CheckoutPage.vue`) and housekeeping service-bill persistence.



- Availability detail work now adds a read-only `/api/availability/details` flow from `AvailableRoomsPage.vue`; room-class rows support AV/OCC/ALM/OOO/OOS and the TỔNG row additionally supports EB/SOFAB.



- Availability detail OCC rows are grouped by booking code; the modal shows a shared booking note, bold/collapsible `Mã ĐK` header, indented detail rows, compact status/company/room/guest columns and a wider note column.



- Availability detail booking headers now omit guest/note data; each booking total collapses with its detail rows, the overall total is sticky at the panel bottom, and the shared note is merged into one cell spanning each booking's detail rows.



- Availability detail API now filters the right panel by the clicked metric: OCC, ALM, OOO/OOS locks and EB; SOFAB returns no rows until its legacy source mapping is defined.



- Availability grid rows now support independent +/- OCC timeline expansion by room class; double-clicking an OCC room row routes to the related booking in Tạo đăng ký.



- Availability table styling now follows the row-105 baseline: 13px dark text, compact rows, alternating room-class backgrounds, date separators, bold total/max columns and red values only for AV values at or below zero.



- Room-rate adjustment supports either a date range or individually selected eligible nights; registration-rate updates can target the selected room or every room in the booking.



- Booking stays Inhouse after its final room checkout whenever active unpaid Master debt remains, including debt still linked to the checked-out room.



- Housekeeping service posting now records the selected room guest; Checkout filters new guest-linked services to that selected guest.



- Checkout allows eligible service bills, including room-charge `RM`, to transfer to another booking/room; splitting remains unavailable for `RM`.



- Creating a new booking no longer auto-creates room-service rows (`RM`/`EB`); those rows are created only through their explicit operational flows or a later booking update.



- Checkout lists only rooms with an assigned room number in Reservation/Inhouse status and no longer synthesizes display-only `RM` rows from the room rate.



- Checkout service totals no longer include projected room rates; a new booking with no posted services/bills starts at zero.



- All services posted from the Front Desk Add Service form, including `RM`, `RMS`, breakfast and other configured FO services, now persist links to their semantic service bill and bill detail so they can participate in audited transfer and Service Collection.



- Service Collection can move an `RM` bill without changing `is_master_room_rate`; the moved bill renders at its stored destination while future room charges continue following the flag.



- Transfer destination preview never synthesizes room-charge rows from a room rate; it shows only services/bills that have actually been posted.



- Checkout preserves the backend transfer trail for room charges, displaying the source and destination room in the RM description.



- Service Collection accepts either the selected room/guest or the booking Master as destination; a selected secondary guest is validated and retained as the current owner of the collected bill.



- Registration Invoice opens Checkout for the current booking; the adjacent Refresh button in Checkout returns to that booking in Front Desk's `create-res` tab.



- Service splitting creates independent service rows; the target Folio may be the same as the source Folio.



- Even split operations distribute the six-decimal quantity residual to the source row, preserving the original service total.



- Amount splits preserve the product rate and the exact requested amount; `total_amount` is authoritative when the derived fractional quantity is recurring.



- Service splitting now accepts only a requested amount and applies to one fully selected, unpaid, non-VAT, non-room service bill at a time.



- Service transfer now selects a destination booking or room, creates positive and negative service-bill audit lines, and preserves original ownership fields.



- Transfer preview now mirrors Checkout: a room shows grouped service-bill rows, while Master shows only its room-charge (`RM`) rows.



- Checkout service split/transfer uses the existing system toast and loading overlay; destination transfer requests use the numeric booking ID.



- Service transfer descriptions now retain the bill service name and append the source/destination location trail; the destination picker is a searchable dropdown styled like Checkout search.



- The shared transfer endpoint now distinguishes destination transfer requests from drag-to-Folio requests, preserving both Checkout interactions.



- Service transfer is permitted only from/to active Reservation or Inhouse rooms; API validation enforces the rule independently of the Checkout destination list.



- Transfers to a destination room always reset the moved service bill and its room-service rows to Folio 1; Checkout search tolerates structured guest entries.



- Checkout now has a Quick Transfer/Service Collection workflow: it lists unpaid service bills from other active rooms in the same booking, groups them by type, and moves selected bills to the target room's Folio 1 with transfer audit rows.



- Master Checkout now also renders active service bills whose current owner is the booking master, so bills moved to Master no longer disappear from the service list.



- Master summary totals include active service bills currently held by Master, in addition to room charges when the booking is configured to send room rates to Master.



- Checkout keeps RM/RMS on the Master folio after payment while `is_master_room_rate=1`; paid room-rate bills are not re-displayed on room cards.



- Room-row service totals apply the same ownership rule as the service panel, so paid Master room rates are excluded from each room's service total.



- Master settlement scopes payment/deposit updates to Master rows only; room deposits, housekeeping bills and room services are not marked paid by a Master payment.



- Room checkout with `AllowEarlyCheckout=1` presents a choice to charge remaining room nights or continue without that charge; Master checkout ignores room departure dates and checks only Booking financials. Full room checkout updates the Booking status when no active rooms remain.



- Room checkout validates only that room's unused deposits; Master checkout validates all booking deposits.



- Master service summary retains active Master bills (including paid history), while payable totals still use unpaid bills only.



- Quick Transfer Bill uses the standard system loading overlay and operation toast while fetching or transferring bills.



- When a room is the Quick Transfer target, its candidate list includes active unpaid bills currently held by the same booking Master; transferring one back to the room recreates its room-service display rows on Folio 1 and retains positive/negative bill audit rows.



- Service transfer and Quick Transfer preserve each service row's original `service_date`, posting timestamp and `created_at`; only the update/audit timestamps reflect the transfer operation.



- Checkout can cancel one selected non-room service bill with a required reason. Cancellation creates a negative service-bill audit row, marks both rows cancelled, removes original service-bill details and hides the room-service rows.



- Checkout service cards aggregate active service rows by service category, original transfer-source room, Folio and department; this is display-only and does not merge the underlying bills or bill details.



- Checkout service summaries round display values to whole VND; invoice details retain the exact fractional values.



- Master deposits created with a registration are stored on Folio 1. Checkout keeps gross service totals unchanged, shows active deposits as paid amount, and shows each Folio net of its own deposits; Folio A is the sum of Folios 1–3 after that calculation.



- Active deposits can be dragged to Folio 1–3; used deposits cannot move. A pending deposit has no payment code, while a later payment flow must set the same `payment_id` on the deposit and its paid service bills for reconciliation.



- Quick Transfer/Service Collection is available only when a room target is selected, not on Master. Payment-table department and payment-method columns display their stored codes.



- Service Collection now requires the selected room to exist in the current displayed booking list, preventing a stale room-selection state from enabling the action on an empty screen.



- Checkout can split one selected, active unused deposit by a requested amount into Folio 1â€“3. The new split row uses the selected Folio while the source stays on its current Folio; both retain the original date, creation timestamp and department, and the source retains the original total-before-split value.



- Checkout now includes active room-specific deposits in each room's paid amount; successful service posting uses the shared toast instead of a browser alert.



- Unused deposits can be transferred with an audit trail to a Booking Master or eligible Reservation/Inhouse room; the destination preview shows its active deposits and room destinations use Folio 1.



- Checkout date/time columns now prefer the business date plus stored `open_time`/creation time. The header and total-row checkboxes select or clear all visible services or active deposits.



- Checkout's "Xem tất cả khách trong phòng" search list renders each adult guest name correctly; without the option it shows only the room's primary guest.



- With all adult guests visible, Checkout calculates each row's service and payment totals for that guest; Master renders bills owned by Master according to current ownership fields.



- Quick Transfer accepts string guest identifiers and validates that the selected adult guest belongs to the target room.



- Master summary totals include active bills currently owned by Master, including bills that originally arose in a room.



- Moving a bill from Master to a room/guest creates one room-service row from the service-bill header; bill-detail lines remain invoice-only and do not create breakfast/adjustment room services.



- A room charge transferred from Master keeps service code `RM`; `FO` remains its posting department/outlet and is not used as the service code.



- Selecting one or more active, unused deposits enables audited bulk transfer to an eligible Booking Master or room; split deposit remains limited to one selected deposit.



- Cancelling a posted housekeeping service now keeps its housekeeping bill and details for audit while marking the bill cancelled; cancelled bills do not render in Checkout.



- The cancellation form now offers price adjustment only for one selected service card: RM opens the prefilled room-charge form; housekeeping cards open the prefilled housekeeping form.



- The booking/reservation module is the most deeply implemented and documented; `PLAN_NGHIEP_VU_DAT_PHONG.md` describes its detailed business rules.



- Existing feature tests cover booking creation, room locks/moves, room constraints, templates and company import/export.



- No changes were made during the initial architecture review.



- The repository contains legacy database documentation in `old_database_struct/` and business/UI reference files at the root; the legacy application source itself was not identified in this repository.







- Checkout defaults each assigned room to its primary adult guest; the all-guests checkbox expands that room to linked adult secondary guests without duplicating the primary guest.



- Checkout guest/room service totals follow each bill's stored current owner for both paid and unpaid room charges.



- Checkout payment deletion now requires a reason, records it on the reversal row, restores linked service/housekeeping bills, clears payment/invoice links, and preserves guest/Folio context.



- Room settlement includes every unpaid bill currently owned by the room, including `RM/ER`; Master-owned bills remain outside room settlement.



- Checkout service Filter now applies date, payment/VAT status, service code, Folio and department criteria to the visible service list and totals; Reset clears the criteria without changing database data.



- Checkout Filter is scoped to the currently selected Master, room and guest; switching the selection clears the previous filter criteria.



- Checkout excludes assigned rooms whose arrival date is after the system date, and the room-charge API rejects RM posting before the room arrival date.



- Checkout loads Booking statuses Reservation/Inhouse (`0,1`) and always renders their Master rows; it renders only Inhouse room rows (`booking_rooms.status = 1`).



- Checkout supports restoring a room checkout only on the system date when its physical room is not locked or already inhouse for another booking; it restores only the final checkout guest group. Restoring Master changes only the booking status and never restores child rooms.







## 6.4 Checkout / Master room-rate behavior







- When `is_master_room_rate=1`, RM/RMS remains owned by the Master folio after payment; Checkout must not reclassify paid room-rate bills onto room cards.







## 7. Known Risks / Open Questions



- Fresh reset chưa được chạy sau khi hợp nhất migration. Các database đã chạy migration patch cũ không được nâng cấp bằng lịch sử đã rút gọn; cần backup và dùng đúng lệnh reset multi-database.



- 2026-09-10: Các provider mới vẫn là mẫu tham chiếu, chưa được runtime gọi. Cần procedure/call site BR/Free, query bảng kê sản phẩm, mapping tiền snapshot và quy tắc Paid/cutoff của công nợ trước khi tạo datasource hoặc import mapping; dòng số tiền còn nợ theo từng nhóm công ty tiếp tục để `—` vì chưa có contract đã xác minh.



- 2026-09-09: Nhóm hóa đơn HK/công nợ chưa đủ nguồn cho backend: BR/Free lệch procedure, thiếu truy vấn bảng kê/detail, trường snapshot thuế/phí/FOC và mapping SP3003; Pack2 legacy khác runtime. Hai view đã xác minh nguồn ngày khác nhau (SP3000/SP6000). Không suy diễn import hoặc sửa nghiệp vụ để khớp báo cáo. Provider/UI chưa tích hợp, chưa acceptance dữ liệu thực/in/export/Designer; công nợ còn placeholder số nợ theo nhóm và định dạng tổng nhóm chưa hoàn chỉnh. `hotel.logo` chỉ được nhận HTML tin cậy.



- Existing bookings with `bookings.is_day_use=1` and `booking_rooms.is_day_use=0` are not changed automatically until saved or backfilled.



- Day Use backfill changes room-level flags from the booking-level source; verify affected rows before running on each production branch.



- DAY_USE_ROOMS needs MySQL migration and branch browser acceptance with representative Day Use data; static backend tests pass.



- Report preview 125% có thể xuất hiện thanh cuộn ngang trên màn hình nhỏ; đây chỉ là hành vi xem trước và không ảnh hưởng bản in.







- `SUPPLEMENTARY_SERVICES`: database hiện tại chưa có dữ liệu non-RM để đối chiếu số liệu thực tế; cần browser acceptance sau khi có dữ liệu dịch vụ.



- `SUPPLEMENTARY_SERVICES` đã được kiểm tra bằng static migration assertions và template renderer; cần browser acceptance với dữ liệu dịch vụ thực tế để đối chiếu số lượng/giá/tổng và thao tác chọn nhiều dịch vụ.



- Tổng nhóm trong renderer hiện dùng giá trị số thô; tổng toàn báo cáo đã định dạng theo helper hiện có. Không thay đổi renderer dùng chung để tránh ảnh hưởng các report khác.







- `NO_SHOW`: HKT1-HKT4 hiện trả 0 dòng đủ điều kiện trong phạm vi kiểm tra 2000–2100; procedure/rule và test gộp chi nhánh đã đạt nhưng cần browser acceptance khi có dữ liệu No-show kèm bill RM thực tế.







- `CANCELLED_ROOMS` chưa tái hiện tổng hợp nhiều database của `sp_261_Division`; runtime hiện lọc division trong branch hiện tại để không tạo dynamic cross-database coupling.



- `ReportsPage.vue` đã được cập nhật tối thiểu để radio hiển thị dạng nút chọn và checkbox hiển thị toggle kèm nhãn; contract API và dữ liệu các report khác không đổi.



- Sửa lỗi runtime `CANCELLED_ROOMS` 422 do `parameter_schema` có 7 mục trong khi procedure nhận 6; migration `170000` đã chạy trên database hiện tại.







- Ma trận report legacy chưa triển khai vẫn thiếu mapping chi tiết cho một số Store như công nợ, công suất và doanh thu; cần đọc procedure/view gốc trước khi viết migration hoặc import mapping.







- Báo cáo chuyển phòng chưa được chạy migration/runtime trên các database chi nhánh trong phiên này; cần kiểm tra procedure với dữ liệu move thực tế và acceptance UI.







- HKT1-HKT4 hiện không có booking/guest runtime tại ngày hệ thống để đối chiếu toàn bộ báo cáo; logic hiệu chỉnh đã được xác minh bằng fixture transaction và cần browser acceptance khi có dữ liệu nghiệp vụ thực.







- Dữ liệu danh mục được seed tại HKT1 lúc 11:32 ngày 2026-08-27 vẫn được giữ lại theo phê duyệt vì booking hiện tại đã liên kết; không được xóa khi lập kế hoạch lại báo cáo phòng đi.







- Các database vẫn còn bảng vật lý trùng từ kiến trúc cũ. Runtime không dùng các bản sao thuộc nhóm System đã xác minh; chưa xóa nếu chưa có backup và phê duyệt.



- Bảng legacy chưa xác minh mặc định tiếp tục thuộc Branch DB. Chỉ chuyển ownership sau khi có mapping đáng tin cậy.



- Một số user kiểm thử đã tồn tại trong `pms_system` từ trước khi test isolation được bổ sung; chưa xóa vì cần phê duyệt thay đổi dữ liệu riêng.



- Workbook row 131 still requires browser-level acceptance with runtime legacy Rate code data, especially daily plan mappings and bookings whose room class is changed after the price was agreed.







- Workbook documentation is now based on the 2026-08-18 file hash `6DE89EFC786EF6FE376D9598C3C2848B76FB9EAD226FD1E8446F07D15A5B3E9D`; workbook content remains reference material and is not automatically an import mapping.







- Existing `RM/ER` bills that were already moved by the previous toggle behavior remain at their stored owner. The system does not infer or repair their former room/Master ownership automatically; correction requires an explicit audited transfer.



- Front Desk Add Service keeps department code `FO` hard-coded until authorization/module context supplies the posting department dynamically.



- Existing bills created with zero/missing tax profiles are not backfilled; correcting historical tax data requires a separately approved audited migration/import process.



- Legacy tax amount columns are not fully represented in the new service detail schemas; runtime now preserves configured percentages, while import must not recalculate missing historical amounts.







- The legacy meaning of `SP1333.Status` bit values has not been verified. Import must not map the bit to PMS `lost`/`found` until confirmed.







- Room-rate adjustment's individual-night dropdown requires browser-level visual acceptance against the legacy UI; frontend build verifies compilation only.



- Availability detail has no finalized legacy source mapping for SOFAB/Baby Cot; its detail list remains empty until the special-request mapping is defined.







| Priority | Item | Evidence / action |



|---|---|---|



| Medium | Existing Booking records already marked Checkout are not retroactively reopened by the completion rule. | Restore the Booking Master checkout once through the Checkout history UI, then settle the remaining Master debt. |



| Medium | PHP 8.4 CLI does not enable `pdo_mysql` in `C:\php84\php.ini`. | Use `-d extension=pdo_mysql` for local Laravel commands or enable the extension permanently before routine API/database verification. |



| Medium | Historic room-service records have no `guest_id`. | Checkout displays them for the primary guest only; new postings carry the selected guest ID, while legacy unassigned rows retain the primary-guest fallback. |



| Medium | Some historic Front Desk room-service rows have no service-bill link. | Use `services:backfill-bill-links --booking=<booking-code> --apply`; it updates only rows with one exact active bill/detail match and skips ambiguous records. |



| Medium | Split services clone room-service rows and divide quantity/amount; reconciliation with legacy bill-detail tables still needs acceptance testing. | Test double/triple/amount split against posted bills before production use. |



| Medium | Historic room-service rows were created before service-bill links were introduced. | They cannot be split under the new bill-safe flow; post a new service bill or complete an explicit audited backfill. |



| Medium | Historic raw `RM` room-charge rows have no linked `service_bills`. | They can render under Master as room charges but cannot yet be selected by Quick Transfer, which operates on auditable service bills only; define and implement the room-charge bill creation/audit mapping before enabling RM collection. |



| Medium | Deposit-transfer API behavior, including the new multi-deposit transaction, has not yet been verified end-to-end with source and destination records. | Verify a single and multi-deposit transfer to Master and to an eligible room before release. |



| Low | Some historic/generated room-charge rows may not contain a stored creation time. | Checkout shows the hour when `open_time` or a creation timestamp exists; persist a creation time for future room-charge records if legacy parity requires it. |



| Medium | Housekeeping price-adjustment submit currently re-posts the loaded bill data and does not yet write an adjustment-specific audit link. | Define the final adjustment ledger contract before treating the submitted adjustment as complete. |



| Low | Checkout service summaries use display-only whole-VND rounding. | Open invoice detail when the exact fractional amount or six-decimal quantity is needed; persisted values are unchanged. |



| High | F&B/outlet/table/product route block is duplicated. | Consolidate duplicate declarations in `backend/routes/api.php`; verify routes afterwards. |



| Medium | Some `booking-service.js` helpers appear not to match API routes. | Audit each frontend service URL against `backend/routes/api.php` before booking changes. |



| Medium | Checkout records created before `CheckoutDate`/`CheckoutTime` were persisted cannot use the new restore action. | Only rooms with `CheckoutDate = system date` are eligible; legacy history must remain read-only. |



| Medium | Branch choice is stored client-side. | Confirm intended server-side branch scoping and enforce it in API queries if required. |



| Medium | Root/frontend/backend READMEs are starter templates. | Replace with project setup and deployment documentation after environment is stabilised. |



| High | Legacy-to-new feature parity and data mappings are not tracked in one shared matrix. | Create and maintain a feature/data traceability matrix before parallel cloning expands. |







## 8. Delivery Roadmap







### Legacy discovery and team coordination



- Inventory every legacy feature, screen, interaction, business rule, report and import/export operation.



- Maintain a traceability matrix: legacy feature/screen/table -> owner -> new UI -> API -> model/migration -> acceptance evidence.



- For each assigned feature, capture reference behaviour and identify dependent shared files before implementation.



- Use the shared-file approval process before changing cross-feature code.



- Completion: every in-scope legacy feature has an owner, acceptance criteria and migration dependency status.







### Phase 0 — Establish a runnable baseline



- Upgrade local PHP to the version required by `backend/vendor/composer/platform_check.php` (currently >= 8.4.1), then run route listing and targeted tests.



- Document supported PHP, Node, Composer, npm, database and `.env` setup in `backend/README.md` and `frontend/README.md`.



- Verify migrations and seeders on a disposable local database; never reset shared/production data.



- Completion: clean backend boot, frontend production build, migration status and critical tests recorded.







### Phase 1 — API and domain-contract cleanup



- Remove duplicated F&B route registrations.



- Build an endpoint-to-service audit for all files in `frontend/src/services/`.



- Fix stale/missing URLs or implement intentionally missing endpoints; add route-level tests for changed contracts.



- Establish a consistent API response/error envelope where existing controllers differ.



- Completion: no duplicate API definitions; every active frontend service call maps to a protected/public route intentionally.







### Phase 2 — Reservation hardening



- Turn each rule in `PLAN_NGHIEP_VU_DAT_PHONG.md` into an acceptance checklist.



- Prioritise date boundaries, room/lock overlap, room movement, availability, check-in restrictions, services and payment integrity.



- Expand feature tests around controller transactions and negative cases; include branch scoping if it is a confirmed requirement.



- Completion: documented rules mapped to tested API behaviours and UI flows.







### Phase 3 — Operational modules



- Validate front desk checkout/folio workflow and housekeeping service posting against booking/payment data.



- Audit F&B order, party, printer and transfer flows; define idempotency expectations for order sync.



- Define data ownership/integration rules between room charges and F&B.



- Completion: cross-module handoffs have explicit API contracts and regression tests.







### Phase 4 — Quality, security and release readiness



- Add automated frontend checks and an API test suite suitable for CI.



- Define role/permission policy; current route-level authentication does not by itself demonstrate per-action authorisation.



- Add observability conventions using activity logs and structured application logs; scrub sensitive data.



- Create backup, migration, deployment and rollback runbooks.



- Completion: CI gates, documented deployment and validated production-readiness checklist.







### Legacy data import and cutover



- Define source-to-target mappings for legacy tables, codes, statuses, dates, monetary values and attachments.



- Build idempotent import tooling with validation, error reporting, dry-run support, audit log and rollback strategy.



- Reconcile record counts, totals, relationships and sample business flows after each import rehearsal.



- Freeze/sequence cutover data and establish backup/rollback runbooks before production import.



- Completion: successful dry-run import and reconciliation sign-off.







### Shared-file change protocol



- Treat routes, models, migrations, shared stores/services/components, layouts, global styles, configuration, seeders and import tooling as shared.



- Before editing, report target files, affected features/owners, expected API/data/UI impact, and whether the current feature is impacted.



- Obtain approval before the shared-file edit.



- Record approved shared-file changes in **Recent Changes**.







## 9. Working Protocol for Future Sessions







1. Read this file and the module-specific plan before proposing work.



2. Identify legacy behaviour and acceptance criteria before cloning a feature.



3. Inspect the route, frontend service and migration/model together for any cross-layer change.



4. Follow the **Shared-file change protocol** before editing shared code.



5. Run the smallest relevant verification available; record commands/results in **Recent Changes**.



6. Update the status, risks and roadmap whenever the project direction or a blocker changes.







## 10. Recent Changes



- 2026-09-23: Booking payment quick update: DepositModal giữ đúng đích booking/phòng/khách theo Checkout, reload tổng cọc active, CreateRegistration giữ booking-room metadata; PaymentController kiểm tra method khi sửa nhanh; QuickUpdateModal đọc cả `bookingRoomStatus` và `status`. SFC parse/PHP lint/route listing đạt; feature tests và Vite build còn bị chặn bởi `mysql_data`/Tailwind native dependency.



- 2026-09-23: Booking room lifecycle now treats same-day `is_day_use` stays as zero nights, permits their bulk date update, and synchronizes unposted RM/EB/child-breakfast rows after room or reservation-date edits. Moved-to rooms cannot undo check-in, and cancelled rooms are shown only when the booking header is cancelled. Added `docs/booking-fix-plan/ROOM_LIFECYCLE.md` and regression coverage; configured `mysql_data` is still required for full feature execution. Frontend production build remains blocked by the missing Tailwind oxide native binding/Windows `spawn EPERM`.



- 2026-09-23: Booking realtime now uses `ShouldDispatchAfterCommit` on `ReservationUpdated`/`RoomStatusUpdated`; `BookingController::restore(Request $request, $id)` fixes the optional `force` request branch. Documented in `docs/booking-fix-plan/IMPLEMENTATION.md` (a local `.codex/docs/booking/realtime.md` note is also present). PHP lint passed; `php artisan test tests/Feature/BookingTest.php --compact` remains blocked because `mysql_data` is not configured in the test environment.



- 2026-09-10: User duyệt sửa mẫu dùng chung LA mà BR/MB tái sử dụng và tài liệu liên quan. Chuyển grouping LA sang cấu trúc Designer hiện hành, thêm selector CSS theo ID block, mặc định sort Mã/ASC, sửa contract validator; công nợ dùng block text có hàng điều kiện để giữ ẩn/hiện chi tiết giải trừ sau Designer và thêm selector CSS theo ID. Thêm `HousekeepingInvoiceDataAdapter` không suy diễn nghiệp vụ. Kiểm thử đạt backend 19/19 (152 assertions), toàn bộ frontend 37/37, production build và PHP lint; không DB write, migration, schema/import hoặc thay đổi Checkout/Payment.



- 2026-09-09: Hoàn thiện file riêng cho template tham khảo LA/công nợ và bộ lọc HK theo phạm vi user duyệt. Test provider đạt 7/7 (86 assertions), frontend đạt 34/34 (5 test mới), PHP lint và production build đạt; còn cảnh báo chunk >500 KB. Không chạy migration/seed, không đổi schema/import, không sửa code dùng chung hoặc kích hoạt báo cáo runtime. Đã cập nhật tài liệu nhóm reports.



- 2026-09-07: Added DAY_USE_ROOMS migration, procedure, metadata, legacy-style template, focused tests, and report/database mapping documentation. Backend focused tests pass 3/3; runtime branch migration remains pending configured MySQL data.



- 2026-09-07: Bọc iframe báo cáo trong vùng kích thước đã scale và dùng `transform: scale(1.25)` trong `ReportsPage.vue`; frontend production build đạt.



- 2026-09-05: Corrected EXTRA_BED procedure/template and expanded tests from source-presence checks to seven business-contract/render scenarios. PHP syntax passed and ExtraBedReportTest passed 7/7, 60 assertions. No shared Checkout/Night Audit/frontend logic changed.



- 2026-09-05: EXTRA_BED report added with isolated procedure, template, focused contract test and report documentation; no shared business logic changed. Runtime MySQL verification remains pending.



- 2026-09-04: Sửa các điểm lệch UX/UI của `SUPPLEMENTARY_SERVICES`: loại RM khỏi lookup, dropdown checkbox, subtotal theo mẫu và A4 dọc; test/build cần chạy lại sau migration hiệu chỉnh.



- 2026-09-04: Thêm `SUPPLEMENTARY_SERVICES` độc lập theo dữ liệu `booking_room_services`, lookup danh mục `hotel-services`, multi-select trên Viewer/Report Definition Manager, template nhóm theo dịch vụ và test renderer; PHP test đạt `2/2`, `18` assertions, frontend build đạt.



- 2026-09-03: Hợp nhất các migration báo cáo ROOM_MOVES/NO_SHOW vào migration tạo chính; migration phụ giữ tên và lịch sử nhưng không còn thực thi SQL trùng lặp. Test nhóm báo cáo đạt 17/17, 147 assertions.



- 2026-09-03: Sửa No Charge bị đánh nhầm thành Charge khi chọn khoảng nhiều ngày bằng migration `2026_09_03_320000_fix_no_charge_date_matching.php`. Kiểm tra trực tiếp HKT1 với khoảng `03/08–12/08/2026`: All `7`, Charge `1`, No Charge `6`.







- 2026-09-03: Migration `2026_09_03_310000_include_uncharged_no_show_rows.php` bỏ yêu cầu bill RM đối với No Charge và tách nguồn tiền dự kiến khỏi bill thực tế. Test No-show + thao tác ghi log đạt `6/6`, `74` assertions; HKT1-HKT4 hiện chưa có log/phòng No-show thực tế.







- 2026-09-03: Sửa độ chính xác `NO_SHOW` bằng migration `2026_09_03_300000_fix_no_show_legacy_accuracy.php`; controller dùng chung chỉ đổi nhánh sort `NO_SHOW`, không đổi `CANCELLED_ROOMS`. Test liên quan đạt `15/15`, `118` assertions; runtime HKT1-HKT4 xác nhận procedure có rule mới.







- 2026-09-03: Triển khai `CANCELLED_ROOMS` riêng cho dòng 108, mapping log hủy phòng `booking_cancel_logs` với legacy `SP8052`, template 14 cột và test hồi quy; không ảnh hưởng report hủy đăng ký hiện có.



- 2026-09-03: Bổ sung tài liệu `.codex/docs/reports/data_retrieval/README.md` và `report_matrix.md`, mô tả luồng frontend → API → executor → procedure → template và cách lấy dữ liệu từng report.







- 2026-09-03: Thêm `ROOM_MOVES` độc lập theo `sp_129`/`vw_017`, lọc ngày chuyển và người thực hiện, hiển thị phòng cũ/mới; test riêng đạt `2/2`, `11` assertions. Không thay đổi logic backend/frontend dùng chung.



- 2026-09-03: Fix giao diện báo cáo chuyển phòng theo ảnh mẫu legacy với 14 cột và STT; test riêng cập nhật đạt sau thay đổi.







- 2026-08-28: Template Editor nạp CSS mẫu theo scope riêng trên vùng preview; cỡ chữ và định dạng trong OOO/OOS cùng các mẫu khác khớp hơn với báo cáo in, không ảnh hưởng CSS toàn ứng dụng.







- 2026-08-28: Đồng bộ Header của các template báo cáo Inhouse, Complimentary, Due In, OOO và OOS thành block riêng (thông tin khách sạn, đường kẻ, tiêu đề, khoảng ngày); Arriving/Departing đã đúng nên giữ nguyên.







- 2026-08-28: Đồng bộ content_json của template OOO/OOS với content_html bằng Header block; trình thiết kế mẫu hiển thị đúng header như báo cáo in.







- 2026-08-28: Bổ sung content_json block cho template `DUE_IN_ROOMS_STANDARD`; trình thiết kế mẫu không còn hiển thị vùng trống sau khi migration.







- 2026-08-28: Khắc phục Vue warning `templateId=null`, lỗi render `template.parameter_defaults[parameter.name]` và modal trắng do watcher không chạy khi component mount có `isOpen=true`; frontend production build đạt.







- 2026-08-28: Thêm báo cáo lịch sử khóa phòng OOS theo `sp_059`/`SP4002`: lọc khoảng ngày, user, nhóm Locking/UnLock, sắp xếp phòng/ngày, template 7 cột và test hồi quy riêng. Không sửa luồng khóa phòng dùng chung.







- 2026-08-28: Bộ chọn ngày báo cáo hỗ trợ đầy đủ phạm vi hiện tại/tiếp theo/trước theo giao diện legacy; thêm phạm vi quý/năm và test helper. Hướng dẫn manual OOS đã được cập nhật.







- 2026-08-27: Thêm `report-date-range.js` và 2 test múi giờ cho preset báo cáo; frontend đạt 25/25 test và production build đạt. Không đổi API hoặc logic booking/lễ tân/checkout.







- 2026-08-27: Thêm migration `2026_08_27_170000_fix_room_report_data_accuracy.php`, lookup `users` cho báo cáo OOO và test hồi quy. Fixture transaction xác minh tỷ lệ phòng ở và hai nhánh `TachFOC`, sau đó rollback toàn bộ dữ liệu test.







- 2026-08-27: Sửa Checkout không hiển thị phòng vừa giao: frontend ưu tiên `booking_rooms.status` khi nhận diện checkout, không còn coi `CheckoutDate` dự kiến của phòng `status=0/1` là đã trả phòng; dữ liệu legacy thiếu status vẫn fallback theo ngày. Thêm 4 test hồi quy; toàn bộ 23 frontend tests và production build đạt. Không đổi API/database.







- 2026-08-27: Rollback `DEPARTING_ROOMS` trên HKT1-HKT4 và phục hồi `TemplateRendererService.php`, `MainLayout.vue`, `DesignTemplateTab.vue` về Git baseline. Dữ liệu danh mục/booking được giữ nguyên theo phê duyệt.







- 2026-08-21: Implemented System/Branch domain connections, migration/seed commands, branch authorization, cross-database User references and Booking actor IDs. Automated tests now use SQLite and do not write to real `pms_system`.



- 2026-08-20: Fixed Rate Setup plan-matrix reload for row 131. Verified `TEST2/TEST2_mini` was persisted; frontend prefix conversion created duplicated keys and hid values. Added canonical matrix normalization, deterministic duplicate handling and 5 focused tests; combined frontend tests reached 10/10 and build passed. No API/schema/import change.







- 2026-08-20: Fixed workbook row 131 in Create Registration. Rate-code pricing is resolved by room-class ID/code and arrival-date mapping, supports legacy matrix keys and zero/FOC prices, and preserves agreed rate/price during room-class changes until Rate code is explicitly reselected. Added 5 passing Node tests; frontend build passed. No backend, database or import mapping change.







- 2026-08-18: Implemented workbook issue row 126 and business rule row 51 for arrival filtering, module-aware booking navigation, and permission/date-protected cancel check-in. Frontend and PHP verification passed.







- 2026-08-18: Implemented workbook issue row 125 with `RoleUserAllowChangeRoomStatusAtReception`, module-aware Room Map actions and backend enforcement. Added legacy fallback to `AllowChangeRoomStatusAtReception`; syntax/build verification passed.











- 2026-08-18: Implemented workbook issue row 122 across Room Map API/display. The selected Room Map date now controls booking details and daily EB lookup; cards show corrected guest totals, guest names, Birthday/Honeymoon/EB icons and configurable compact sizing. Frontend build and backend syntax checks passed.







- 2026-08-18: Fixed workbook issue row 120 in `RoomMapPage.vue`; context-menu positioning now anchors beside the selected room, switches sides when needed, uses actual rendered height and viewport clamping, with adaptive submenu alignment. Frontend build passed.







- 2026-08-19: Hoàn thiện giao diện Room Map danh sách theo dòng 108: bỏ kính lúp tiêu đề cột, chuyển cập nhật trạng thái và in Worksheet thành hai nút icon trước Help, dùng context menu và quyền `canChangeRoomStatus`; sơ đồ lưới không thay đổi.



- 2026-08-19: Cập nhật nhiều trạng thái phòng qua `POST /api/rooms/bulk-status` trong một transaction; Room Map chỉ tải lại danh sách và thống kê một lần sau thao tác.



- 2026-08-19: Nút in Worksheet trên Room Map điều hướng đến Housekeeping In phân công và truyền danh sách `roomIds` cùng ngày để tự chọn đúng phòng trong form.



- 2026-08-19: Ẩn hai nút Room Map mới ở module Đặt phòng; Room Plan và Create Registration xác định `module/current_module` theo route để booking tạo/xóa ở Front Desk dùng `reception`, tránh lỗi kiểm tra bộ phận.



- 2026-08-19: Chuẩn hóa ownership module theo mã `SALE/FO/HK`; thêm `ModuleCode` normalize alias cũ, migration backfill `bookings.module`, permission và API xóa so sánh mã; dịch vụ tiếp tục lưu mã bộ phận `FO/HK`.



- 2026-08-19: Fix dòng 114: hủy phòng không còn xóa dịch vụ tự động hoặc tự hủy Booking header; xóa Booking dùng `RegistrationStatusId_BookingCancel` nếu cấu hình hợp lệ, nếu không giữ `registration_status_id`. Test hủy phòng và cascade đạt 1 test/6 assertions.







- 2026-08-18: Refreshed `.codex/docs/system_workbook` from the latest user-provided workbook; recorded six-sheet row counts, file hash/size, and issue 300 about preserving or updating Rate Code and room price during room moves. Documentation only; no runtime files changed.







- 2026-08-17: Housekeeping invoice search now exposes print and cancel actions. Cancel is restricted to HK bills that are not edited, unpaid and do not have a VAT number; cancellation keeps the legacy negative-audit flow. Added module documentation in `.codex/docs/housekeeping/invoice_search.md`.



- 2026-08-17: Housekeeping invoice search now opens an invoice-detail popup when a row is clicked; print and cancel actions are inside the popup, matching the legacy interaction.







- 2026-08-14: Corrected Master Room Rate to be prospective only. Toggling the booking flag no longer moves old `RM/ER` bills; manual transfer does not change the flag; updating an old bill preserves its owner. Checkout display/totals, room settlement and checkout validation now use stored current-owner fields. Backend tests passed (53 tests, 217 assertions) and frontend build passed.



- 2026-08-14: Fixed Quick Transfer candidate grouping for room and Master bills. Both now group by `ServiceBill.ServiceId`; headers use `department_hotel_service.description` for `FO`, then catalog name/code fallback, and no longer inherit the first bill's room-specific description. `BookingRoomServiceFolioTest` passed (17 tests, 77 assertions) and frontend build passed.



- 2026-08-14: Checkout service rows now sort ascending by business date, posting time and stable bill/service ID. Generated child-breakfast bills preserve `Phụ thu ăn sáng trẻ em - <tên trẻ>` in both bill headers and details for manual Room Charge and Night Audit. Night Audit setup-service lookups now use `whereDate`. Backend tests passed (20 tests, 87 assertions) and frontend build passed.



- 2026-08-14: Fixed child-breakfast FIT/GIT display and date-based `BD` synchronization. Changing `is_room` updates one setup row instead of inserting a duplicate; Checkout Room Charge keeps `BD is_room=0` on Master. Booking/Checkout tests passed (35 tests, 142 assertions) and frontend build passed.



- 2026-08-14: Added nullable employee audit fields for posted services and automatic `service_bills.Ca` capture from `system_date_rolls.shift`. Checkout now displays `users.name` resolved by employee code and falls back to legacy username. Mapping docs preserve `SP3000.Username/CreatedUser`; `BookingRoomServiceFolioTest` passed (16 tests, 68 assertions) and frontend build passed.



- 2026-08-14: Removed hard-coded zero tax profiles from new `RM`, `ER`, `BF` and FO bills. Hotel-service bills now snapshot `ServiceCharge/SpecialTax/Tax`; housekeeping posting reloads each product profile from the database and stores rates in bill details. Checkout no longer adds percentage rates across multiple products. Relevant backend tests passed (27 tests, 121 assertions) and frontend build passed. Full backend suite passed 105/107; isolated pre-existing failures remain in `BookingTest` (missing `FO` fixture) and `RoomMoveTest` (stale expected date).



- 2026-08-14: Checkout Add Service -> Room Charge now posts pending non-RM Booking setup services for the selected room/date range, preserves FIT/GIT ownership and Folio, and prevents repeated posting through the source row's bill link/status. No migration or import mapping changed. `BookingRoomServiceFolioTest` passed (16 tests, 63 assertions).



- 2026-08-14: Corrected Checkout Master display after Service Collection by filtering transferred/cancelled audit rows without removing the legacy negative transfer record. Front Desk Add Service now shows service names only and its modal supports bounded pointer dragging. The FO service list remains driven by `department_hotel_service` membership. `BookingRoomServiceFolioTest` passed (15 tests, 51 assertions); frontend build passed.







- 2026-08-13: Removed the redundant Lost & Found in-content title bar and navy background; the surrounding module shell remains the navigation title.



- 2026-08-13: Lost & Found now uses the shared loading overlay for list fetch, save and delete operations. Cancel is red, primary actions remain blue on hover, and edit actions use a visible light-blue treatment.



- 2026-08-13: Lost & Found date controls now display `dd/mm/yy` with an end calendar icon while retaining ISO API values. Removed `time_found` and `time_handling` from the Vue form, API, model and base migration; mapping documents the intentional legacy import omission.



- 2026-08-13: Replaced the Lost & Found Vue UI with the approved HTML layout, retained authenticated CRUD, added report/status/search pagination, multiple images and creator tracking, and documented the `SP1333` mapping. `LostAndFoundTest` passed 3/3 and the frontend production build passed.







- 2026-08-12: Removed runtime dependency on Housekeeping outlet `group_key`; HK menu, post-bill grouping, and outlet configuration now use `housekeeping_outlets.code`. The create-outlets migration now owns legacy outlet normalization and HK `open_key` backfill. Frontend build and PHP syntax checks passed.







- 2026-08-07: After a successful room or Master Checkout, Front Desk now clears the selected booking/room/guest, service/payment selections, Folio, filters and panel data; partial/failed checkout keeps the context for follow-up. Frontend build passed.



- 2026-08-11: Added read-only availability detail API and draggable two-panel detail modal. Frontend build, PHP syntax checks and availability route listing passed.







- 2026-08-07: Removed the generic service-success toast from payment, payment-deletion, deposit split/transfer and service-transfer refreshes; each operation now shows only its own result notification. Frontend build passed.







- 2026-08-07: Suppressed the generic “Đã thêm dịch vụ thành công” toast during post-operation refreshes; service deletion now shows only its own success toast. Frontend build passed.







- 2026-08-07: Front Desk Thanh toán trước now sends and persists the selected Checkout Folio, including Master payments, and success responses/toasts use “Thanh toán trước thành công”; AP remains distinct from deposit DPR. `BookingRoomServiceFolioTest` passed (12 tests, 38 assertions); frontend build passed.







- 2026-08-07: Updated the Checkout cancellation dialog so the price-adjustment action is hidden for `RM/RMS`; room-rate adjustment remains available through the Master room-rate flow, while non-room services retain their adjustment action. Frontend build passed.







- 2026-08-07: Fixed Checkout service selection identity to preserve room-service row IDs without numeric coercion; RM/RMS rows can now be selected as a complete group and expose the room-rate adjustment action. Frontend build passed.







- 2026-08-07: Checkout now recognizes both `RM` and `RMS` room-charge rows when opening the cancellation dialog, so room-level price adjustment is available for selected guest room charges. Frontend build passed.







- 2026-08-07: Extended Front Desk guest ownership fix to the Tiền phòng tab: selected room guest is validated and persisted on new RM/RMS bills and room-service rows; Master posting remains unchanged.







- 2026-08-07: Fixed Front Desk Add Service guest ownership: Checkout passes the selected room guest to the FO posting API, the API validates room membership, and new FO bills/service rows retain that guest after refresh. `BookingRoomServiceFolioTest` passed (10 tests, 32 assertions); frontend build passed.







- 2026-08-06: Room settlement now includes an unused room-level deposit with no guest ID when paying a selected guest, aligning backend outstanding calculation with the Checkout deposit total. PHP syntax and BookingRoomServiceFolioTest passed.







- 2026-08-06: Widened the Checkout booking-search dropdown to 420px so booking, room and guest names are readable; frontend build passed.







- 2026-08-06: Removed the intermediate “Đang chuyển bill nhanh” toast so each Checkout operation ends with one final success/error notification; frontend build passed.







- 2026-08-06: Added persisted `service_bill_details.Quantity`, backfilled legacy detail quantities and updated split/detail creation so invoice loading reads stored quantity first. PHP syntax, BookingRoomServiceFolioTest (9/9) and frontend build passed.







- 2026-08-06: Service invoice detail now derives quantity from the linked service row or detail amount/original rate instead of hardcoding quantity 1; frontend build passed.







- 2026-08-06: Removed the temporary frontend reclassification that showed all booking RM bills on Master when the flag was enabled; existing room-owned RM bills remain on their room, and only newly Master-owned bills display on Master. Frontend build passed.







- 2026-08-06: Master Checkout no longer double-counts an RM room-service row when its linked ServiceBill is already present in Master; frontend build passed.







- 2026-08-06: Room-rate Master flag is now prospective: new RM bills follow the current flag, while room-rate updates/adjustments preserve the existing bill owner and never move old Master bills back to rooms when the flag is disabled. PHP syntax and BookingRoomServiceFolioTest passed.







- 2026-08-06: Night Audit room-night bills now clear current room/guest ownership when the booking aggregates room rates to Master, while preserving original room/guest fields; NightAuditTest passed (4 tests, 16 assertions).







- 2026-08-06: Checkout room bill ownership matching now accepts numeric room IDs, room numbers and legacy room descriptions, allowing legacy unpaid bills to appear under the correct room/guest. Frontend build passed.







- 2026-08-06: Added temporary Master unpaid-bill details to the multi-room checkout preview (bill/date/service/room/amount) for manual diagnosis; PHP syntax and frontend build passed. Remove after verification.







- 2026-08-06: Checkout service panel now displays unlinked ServiceBills under their current room/guest owner, while Master continues to show its own bills; duplicate linked service rows are suppressed. Frontend build passed.







- 2026-08-06: Chọn Master trong Checkout giờ luôn bỏ chọn các checkbox phòng còn sót và gọi luồng checkout toàn bộ phòng In-House của booking; frontend build passed.







- 2026-08-06: Checkout settlement now submits selected ServiceBill IDs and scopes amount validation/update to the selected Master/room/guest ownership. Backend test and frontend build passed.







- 2026-08-05: Positioned the conditional Checkout debt-settlement action immediately below Filter and aligned the debt-settlement modal to the approved legacy layout: preloaded payment details, two-column form with a right-side description field, history table, and Close/Print/Add footer. Frontend build passed.







- 2026-08-05: Implemented Checkout per-line debt settlement for a selected `AC` payment: the conditional action opens a history/form modal, `payment_debt_settlements` stores individual settlements with soft deletion, and the API enforces the remaining amount in a database transaction. PHP syntax checks, payment route listing and frontend build passed.







- 2026-08-05: Restored the seeded `AC` (Công nợ) payment method in the Checkout Folio payment modal by excluding only payment group `5` (Miễn phí). Frontend `npm.cmd run build` passed.







- 2026-08-04: Room-rate adjustment now supports individually selected eligible nights or a date range; registration-rate updates can target the selected room or the entire booking. PHP syntax check and frontend build passed.



- 2026-08-04: Widened the room-rate adjustment dialog, made eligible nights visible for direct selection, and replaced the two room-area dropdowns with one room selector plus a whole-booking update checkbox. Frontend build passed.



- 2026-08-04: Checkout refreshes the system date before opening room-rate adjustment, preventing UI-selected nights that the API would reject. Frontend build passed.



- 2026-08-04: Moved the whole-booking rate-update choice into the room section, while retaining the selected room as the audited room-charge target. Frontend build passed.



- 2026-08-04: Aligned room-rate adjustment date validation with the system-date endpoint by reading `system_date_rolls` directly; rejected requests now include the effective stay and system dates. PHP syntax check and `CheckoutBusinessRulesTest` (9 tests) passed.



- 2026-08-04: Room-rate adjustment reloads stay dates after modal, room and system-date data are ready. Frontend build passed.



- 2026-08-04: Room-rate adjustment keeps the actual room stay dates visible and filters invalid/current/future nights before posting. Frontend build passed.



- 2026-08-04: Room-rate adjustment converts UTC room dates to local business dates before display, fixing one-day date shifts. Frontend build passed.



- 2026-08-04: Consolidated `IsAdjustment` into the base `service_bills` migration and removed the follow-up migration for fresh database setup. PHP syntax check and `CheckoutBusinessRulesTest` (9 tests, 31 assertions) passed.







- 2026-08-04: Fixed room rate adjustment modal (`AdjustRoomRateModal.vue`) inline styles so header (`#0788eb`) and blue footer buttons (`Đóng`, `Lưu`) render solidly with white text/icons. Added custom `MM/DD/YYYY` formatted date inputs without browser double calendar icons, matching image 1. Frontend build passed.



- 2026-08-04: Fixed the adjustment dialog width with explicit CSS sizing so its field grid cannot collapse below the legacy layout width.



- 2026-08-04: Refined the room-rate-adjustment modal dimensions, field grid and footer controls to mirror the supplied legacy form.



- 2026-08-04: Room-rate adjustment modal now follows the legacy layout and processes each night in the selected date range with its own audited RM adjustment bill.



- 2026-08-04: Room-rate adjustment no longer checks role permission; the action is visible whenever Checkout Master is selected.



- 2026-08-04: Checkout places the Master-only room-rate adjustment action immediately above the Filter command in the right action bar. Backend adjustment tests (9 tests, 28 assertions) and the frontend build passed.



- 2026-08-04: Implemented Master-only room-rate adjustment. It checks `RoleUserAdjustRoomRate`, room/date/bill eligibility, creates cancelled original/negative audit/new RM bills with `AdjustmentBillId` and `IsAdjustment`, and can update the room rate. `CheckoutBusinessRulesTest`: 9 tests, 28 assertions; frontend build passed.



- 2026-08-04: Aligned room checkout and post-payment completion on the unpaid Master-debt rule. A final room checkout explicitly restores Booking status to Inhouse when Master debt remains. `CheckoutBusinessRulesTest`: 8 tests, 23 assertions passed.



- 2026-08-04: Booking completion now treats an active unpaid bill linked to a checked-out room as Master debt, keeping the booking Inhouse until it is settled. Verified with `CheckoutBusinessRulesTest` (7 tests, 21 assertions) and `frontend/npm.cmd run build`.



- 2026-08-04: Checkout now retains a current Master with no Inhouse rooms for unpaid Master settlement. Room Plan guards closed BroadcastChannel notifications from async callbacks.



- 2026-08-04: Room checkout blocks active unpaid current bills, except RM/RMS when the booking sends room rate to Master. Unpaid room-rate bills keep the Booking Inhouse for Master settlement; unpaid bills are not transferred during checkout.



- 2026-08-04: Checkout Master service total no longer double-counts room-charge bills that were transferred to Master after room checkout.



- 2026-08-04: Checkout history rows now use the legacy pink `#FFD4D4` visual treatment.



- 2026-08-04: Checkout registration filter now applies current, old, virtual and optional departure-date criteria. Old registrations include checked-out Bookings and active Bookings with checked-out rooms; checked-out rows render pink. Frontend build and checkout rules tests passed.



- 2026-08-04: Master settlement now automatically completes a Booking when every room has checked out and no unpaid Master bill or unused deposit remains. Checkout rules tests and frontend build passed.



- 2026-08-04: A Booking with no Inhouse rooms but unpaid Master bills now remains Inhouse so it stays visible in Checkout for settlement. After settlement, Master checkout is allowed without an Inhouse room. Added coverage; checkout rules tests and frontend build passed.



- 2026-08-04: Full room checkout now transfers only unpaid room ServiceBills and linked service rows to Master/Folio 1; paid bill history remains on the checked-out room. The early-checkout prompt hides its duplicate footer actions. Checkout feature tests, restore tests, PHP syntax, and frontend build passed.



- 2026-08-04: Early-checkout Room Charge now lists only dates without an active RM bill; already charged nights never reappear. Added a partial-charge feature test; PHP syntax, Checkout tests and frontend build passed.



- 2026-08-04: Added the early-checkout Room Charge modal: users select remaining dates and a 0–100% charge; the API posts each selected RM date at that rate. PHP syntax, Checkout tests and frontend build passed.



- 2026-08-04: Early checkout now shows the legacy-style choices Close, Checkout and Room Charge. With `AllowEarlyCheckout=1`, Checkout can proceed without remaining-night charges after explicit user selection; Room Charge posts nights only. Added a feature test; Checkout tests, PHP syntax and frontend build passed.



- 2026-08-04: Fixed early-checkout room charges when room rates roll up to Master. Checkout refreshes after charge and merges/deduplicates Master and Booking bill sources, so newly posted RM bills render in Master. Frontend build passed.



- 2026-08-04: Aligned Checkout with business row 62. Master checkout has no confirmation and ignores room departure dates while validating all current Booking bills/deposits. Multi-room checkout previews eligible rooms, requires confirmation for Master debt, then completes eligible rooms. `AllowEarlyCheckout=1` requires remaining RM nights to be posted before room checkout; separate child checkout is supported. Added three feature tests. PHP syntax, routes, Checkout tests and frontend build passed.



- 2026-08-04: Checkout displays Master rows for Booking statuses `0,1`, including GAL2; it renders only Inhouse room rows (`status = 1`). Frontend build passed.



- 2026-08-04: Added Checkout restore for a checked-out room or Master. Room restore is limited to the system date, blocks a room lock or an inhouse reuse, restores only the final checkout guest group, and returns the physical room to occupied; Master restore changes only its booking status. Added four feature tests, PHP syntax/route checks and frontend build passed.



- 2026-08-03: Fixed selected guest state after checkout refresh: if the previous guest no longer exists, Checkout now selects the fresh room primary/first active guest instead of retaining the checked-out guest's name. Frontend build passed.



- 2026-08-03: Fixed Checkout guest display after individual checkout: checked-out guests are no longer reintroduced from the legacy `guest_name` fallback, allowing the next active guest to become the visible primary guest. Frontend build passed.



- 2026-08-03: Fixed room settlement to match ServiceBill ownership by string room IDs (`Gxxxx`), so unpaid services for rooms such as 1009 receive `PaymentId`/paid status correctly. PHP syntax check passed.



- 2026-08-03: Expanded the multi-room Checkout confirmation modal to `max-w-md` with a 320px scrollable room/guest area; frontend build passed.



- 2026-08-03: Multi-room Checkout confirmation now lists each selected room and its guests independently; adult selections are submitted per room and children are shown in the confirmation UI. Frontend build passed.



- 2026-08-03: Checkout panel now starts empty and fills only after a booking is selected from search; clearing/searching does not dump all bookings into the panel. Frontend build passed.



- 2026-08-03: Removed `BookingScenarioSeeder.php` and its `DatabaseSeeder` registration per request; no booking seed data will be recreated automatically.



- 2026-08-03: Removed all runtime data generated by `BookingScenarioSeeder` (`SEED-BOOKING-*`) including linked rooms, guests, children, bills and payments; the seeder file remains available for future test resets.



- 2026-08-03: Checkout now processes all checked rooms in one confirmation flow and synchronizes the left booking list with the search text; frontend build passed.



- 2026-08-03: Checkout validation honors `hotel_configs.AllowEarlyCheckout`: `1` enables the early-checkout charge flow and `0` blocks it; unpaid bills/deposits remain blocked.



- 2026-08-03: Giữ popup bộ lọc Checkout nhưng tạm vô hiệu hóa toàn bộ logic lọc và Áp dụng; các nút chỉ đóng popup để frontend mới tiếp quản.



- 2026-08-03: Added `BookingScenarioSeeder` with 75 idempotent booking scenarios, including virtual/unassigned rooms, mixed room states, multiple guests, children, No Post and Master room-rate cases; all dates are relative to the latest `system_date_rolls.system_date`. PHP syntax checks passed.



- 2026-08-03: Updated Checkout registration filters to use per-room statuses; `Ngày đi ĐK` is unchecked by default, disables date controls until enabled, and applies only after `Áp dụng`.







- 2026-08-03: Added temporary Checkout APIs for room and Master checkout and wired them to the current Checkout page for testing. Primary guest checkout promotes the next active guest; checked-out guests are hidden. Room/Master checkout endpoints remain available for the replacement frontend.



- 2026-08-03: Room-charge posting from Master now excludes rooms not yet arrived, cancelled, or checked out early; room-specific posting rejects cancelled/checked-out rooms.



- 2026-08-03: Fixed F&B DateRangePicker callers to pass `startDate`/`endDate` and use `YYYY-MM-DD` values.



- 2026-08-03: Removed the temporary checkout modal/button integration from the current Checkout page; room/Master checkout APIs and service methods remain available for the replacement frontend.



- 2026-08-03: Aligned checkout APIs with CSV business rules: full-room/Master checkout checks unpaid bills and unused deposits, early room checkout requires charging remaining nights, adult/child constraints are enforced, children are marked checked out on full-room checkout, and the exiting guest's services/payments move to the remaining guest.



- 2026-08-03: Fixed Master room-rate ownership after settlement: RM/RMS stays on Master when `is_master_room_rate=1`, including paid bills, instead of returning to room cards.



- 2026-08-03: Scoped Master settlement updates to Master-owned payments/bills and excluded room deposits/services from the Master payment update; retained active Master services in the summary.



- 2026-08-03: Completed checkout gaps: room checkout closes the Booking when its last active room is checked out, room-scoped unused-deposit validation, and legacy-safe ServiceBill ownership comparisons.







| Date | Change | Files | Verification |



|---|---|---|---|



| 2026-08-03 | Added No Post persistence/API for Booking Master and rooms, linked the Checkout checkbox, and blocked Housekeeping-source bill posting for No Post rooms. | booking/room base migrations, models, No Post controller/routes, Checkout and housekeeping components | PHP syntax, route list and frontend build passed; user will run `migrate:fresh --seed`. |



| 2026-07-30 | Stopped Checkout from adding projected room rates to service totals; new bookings without posted bills now start at zero. | `CheckoutPage.vue`, `PROJECT_MEMORY.md` | `frontend/npm.cmd run build` passed. |



| 2026-07-30 | Added bidirectional Front Desk navigation: Registration Invoice opens Checkout for that booking; the adjacent Refresh button opens Front Desk's `create-res` tab for its registration. | `CreateRegistrationPage.vue`, `CheckoutPage.vue`, `PROJECT_MEMORY.md` | `frontend/npm.cmd run build` passed. |



| 2026-07-30 | Limited Checkout room rows to assigned Reservation/Inhouse rooms and removed display-only synthetic room-charge rows. | `CheckoutPage.vue`, `PROJECT_MEMORY.md` | `frontend/npm.cmd run build` passed. |



| 2026-07-30 | Stopped automatic creation of room-service rows when creating a new booking; the existing booking-update synchronization remains unchanged. | `BookingController.php`, `PROJECT_MEMORY.md` | PHP syntax check passed. |



| 2026-07-30 | Allowed eligible room-charge (`RM`) bills in the service-transfer workflow; service splitting remains blocked for `RM`. | `CheckoutPage.vue`, `BookingRoomServiceController.php`, `PROJECT_MEMORY.md` | PHP syntax check and `frontend/npm.cmd run build` passed. |



| 2026-07-30 | Added the one-card price-adjustment action in the cancellation form, RM form prefill, housekeeping bill form prefill and RM time lookup from the related service bill. | `CheckoutPage.vue`, `CancelServiceModal.vue`, `AddServiceModal.vue`, `AddHousekeepingServiceModal.vue`, `PostBillHousekeepingTab.vue`, `PROJECT_MEMORY.md` | `frontend/npm.cmd run build` passed. |



| 2026-07-30 | Extended service cancellation to retain linked housekeeping bills/details for audit, mark bills cancelled (`Status = 3`, `BillEdit = 1`) and mark details deleted. | `BookingRoomServiceController.php`, `PROJECT_MEMORY.md` | PHP syntax check passed. |



| 2026-07-30 | Enabled audited bulk transfer for selected active unused deposits; one invalid selected deposit rolls back the entire transfer. | `PaymentController.php`, `api.php`, `booking-service.js`, `CheckoutPage.vue`, `PROJECT_MEMORY.md` | Payment controller syntax check, payment route list and frontend build passed. |



| 2026-07-30 | Added hour-aware service/deposit date display and connected select-all checkboxes for visible service rows and active deposits. | `CheckoutPage.vue`, `PROJECT_MEMORY.md` | `frontend/npm.cmd run build` passed. |



| 2026-07-30 | Linked Front Desk Add Service postings to their semantic service-bill and detail records for all configured service codes; RM/RMS room-charge postings now carry the same link. Added an opt-in, uniquely-matched-only command for historic rows. | `BookingRoomServiceController.php`, `BackfillServiceBillLinks.php` | PHP 8.4 syntax checks passed. Scoped local backfill completed only for three uniquely matched GAL2 rows; follow-up dry-run found none remaining. |



| 2026-07-30 | Fixed Checkout room service display and Service Collection with RM: selected rooms render their active service rows; collecting RM to a room disables the booking's Master room-rate flag, while Master renders room charges only when that flag is enabled. | `CheckoutPage.vue`, `BookingRoomServiceController.php` | Frontend build passed. |



| 2026-07-30 | Merged current `main` into `kainning` and resolved the Checkout display conflict. Kept real posted-service rendering, per-guest room filtering, RM transfer behavior and no synthetic room-charge rows. | `CheckoutPage.vue` | PHP syntax and frontend build passed. |



| 2026-07-30 | Removed synthetic RM rows from the Transfer Service destination preview. Rooms with no posted service now show an empty preview. | `CheckoutPage.vue` | `frontend/npm.cmd run build` passed. |



| 2026-07-30 | Preserved the backend RM transfer trail in Checkout descriptions instead of overwriting it with the generic room-charge label. | `CheckoutPage.vue` | `frontend/npm.cmd run build` passed. |



| 2026-07-30 | Restored Master as a Service Collection destination and passed the selected room guest through the collection API, including validation that the guest belongs to the destination room. | `CheckoutPage.vue`, `BookingRoomServiceController.php` | PHP syntax and `frontend/npm.cmd run build` passed. |



| 2026-07-30 | Added room-specific deposit totals to Checkout room rows; replaced the service-post browser alert with the shared toast; added audited unused-deposit transfer to Master or an eligible room with destination deposit preview; coerced Add Service room rate to a numeric prop. | `CheckoutPage.vue`, `TransferPaymentModal.vue`, `PaymentController.php` | Payment controller syntax check, payment route list and frontend build passed. |



| 2026-07-29 | Added Checkout split-deposit flow: selecting one active unused deposit changes the action to split deposit and opens the amount-split form styled like service splitting. The new deposit row may use Folio 1â€“3 while the source row retains its Folio; both retain the source department, original date and creation timestamp. Stale deposit selections clear on refresh or booking/room changes. | `CheckoutPage.vue`, `SplitDepositModal.vue`, `booking-service.js`, `PaymentController.php` | PHP syntax check and `frontend/npm.cmd run build` passed. |



| 2026-07-28 | Created persistent project-memory baseline from repository review. | `AGENTS.md`, `PROJECT_MEMORY.md` | Static repository inspection; runtime Laravel checks blocked by PHP version. |



| 2026-07-28 | Added legacy-clone objective, multi-contributor rules, shared-file approval process and import roadmap. | `AGENTS.md`, `.codex/PROJECT_MEMORY.md` | Documentation update. |



| 2026-07-28 | Reviewed Checkout tab and started frontend local server. Checkout is currently UI-first: its checkout button and payment modals are not wired to an API checkout flow. | `frontend/src/pages/frontdesk/CheckoutPage.vue`, payment modals, payment/booking-room APIs | Frontend HTTP 200 at port 5173; `npm.cmd run build` passed. Backend API could not run: PHP 8.2.12 < required 8.4.1. |



| 2026-07-28 | Diagnosed login 502. | Vite proxy `/api` -> Laravel default port 8000 | Confirmed proxy returns 502; Laravel is unavailable because the local PHP version cannot load installed dependencies. |



| 2026-07-28 | Consolidated initial-schema migrations. Removed duplicate `branches` migration and 13 redundant `Schema::table` migrations because all final columns already exist in their create-table migrations. | `backend/database/migrations/` | Static check: 57 migrations remain; no `Schema::table` migrations or duplicate normalized names. `migrate:fresh --seed` remains blocked before execution by PHP 8.2.12 < required 8.4.1. |



| 2026-07-28 | Updated Checkout service display. Service rows now use selected `service_date`, group housekeeping lines by service type/date/folio, and open a right-side invoice detail drawer. | `frontend/src/pages/frontdesk/CheckoutPage.vue` | `npm.cmd run build` passed. |



| 2026-07-28 | Enforced room-only housekeeping service posting from Checkout and removed housekeeping group prefixes from invoice product names. | `frontend/src/pages/frontdesk/CheckoutPage.vue` | `npm.cmd run build` passed. |



| 2026-07-28 | Updated Checkout service grouping so each posted service batch has its own row/card; products posted together remain in one invoice detail drawer. | `frontend/src/pages/frontdesk/CheckoutPage.vue` | `npm.cmd run build` passed. |



| 2026-07-28 | Corrected Checkout master-row totals and service timestamps. Master no longer aggregates room services; service rows show posting date plus creation time. | `frontend/src/pages/frontdesk/CheckoutPage.vue` | `npm.cmd run build` passed. |



| 2026-07-28 | Added per-room service Folio support. New services default to Folio 1; A shows all services of the selected room; 1/2/3 filter by Folio; selected unposted service cards can be moved between Folios. | migration, `BookingRoomService`, `BookingRoomServiceController`, API route, `booking-service.js`, Checkout and Transfer modal | PHP syntax checks and `npm.cmd run build` passed. Full API/migration run remains blocked by PHP 8.2.12 < required 8.4.1. |



| 2026-07-28 | Moved the persisted room-rate-to-master option to Registration. Checkout now reads `bookings.is_master_room_rate`: enabled puts only room charges on Master; disabled keeps each room charge with its room. Removed the Checkout registration checkbox and service-transfer controls; service selection checkboxes remain. | `CreateRegistrationPage.vue`, `CheckoutPage.vue`, `BookingController.php` | PHP syntax check and frontend build passed. Full API verification remains blocked by PHP 8.2.12 < required 8.4.1. |



| 2026-07-28 | Corrected Master detail display: selecting Master now shows only the room-charge (`RM`) lines for all rooms when room rates are sent to Master. | `frontend/src/pages/frontdesk/CheckoutPage.vue` | `npm.cmd run build` passed. |



| 2026-07-28 | Added drag-and-drop Folio movement for room-service rows. Dropping a service row onto Folio 1/2/3 updates the database through the existing API; dropping on its current Folio does nothing. Guest names in the Checkout room list use a darker, bolder color. | `frontend/src/pages/frontdesk/CheckoutPage.vue` | `npm.cmd run build` passed. Full API verification remains blocked by PHP 8.2.12 < required 8.4.1. |



| 2026-07-28 | Refined Checkout guest emphasis: only the first guest of a room is bold; additional guests use normal weight. | `frontend/src/pages/frontdesk/CheckoutPage.vue` | `npm.cmd run build` passed. |



| 2026-07-28 | Applied the same primary/secondary guest emphasis to the Checkout search dropdown. | `frontend/src/pages/frontdesk/CheckoutPage.vue` | `npm.cmd run build` passed. |



| 2026-07-28 | Increased Checkout primary and secondary guest-name weight to bold. | `frontend/src/pages/frontdesk/CheckoutPage.vue` | `npm.cmd run build` passed. |



| 2026-07-28 | Read and documented the legacy SP3000 service-bill schema and posting rules: service date versus creation time, folio/payment, original/current ownership, transfer/cancellation negative lines, outlet, VAT and unused fields. | `old_database_struct/db_schema/ProVistaDTXHotel/tables/SP3000.md`, `.codex/PROJECT_MEMORY.md` | Static schema review; no runtime changes. |



| 2026-07-28 | Implemented the first housekeeping-posting legacy persistence slice: room selector is readonly, future dates are rejected, old-day permission is checked, department is forced to HK, each product group creates one SP3000/SP6000 bill with SP3001/SP6001 details, room/customer/company links and product discount/increase fields, and posted services are marked `is_posted=1`. | `AddHousekeepingServiceModal.vue`, `PostBillHousekeepingTab.vue`, `BookingRoomServiceController.php`, new `Sp3000/Sp3001/Sp6000/Sp6001` models and legacy-bill migration | PHP syntax checks passed; frontend `npm.cmd run build` passed. Runtime migration/API verification remains blocked by PHP 8.2.12 < required 8.4.1. |



| 2026-07-29 | Renamed the housekeeping legacy-bill models to business names while retaining legacy table names for import compatibility: `ServiceBill` (`sp3000`), `ServiceBillDetail` (`sp3001`), `HousekeepingServiceBill` (`sp6000`), and `HousekeepingServiceBillDetail` (`sp6001`). Corrected their PHP namespaces/imports and updated the housekeeping posting controller. | `backend/app/Models/`, `BookingRoomServiceController.php` | `php -l` passed for all renamed models and the controller. |



| 2026-07-29 | Corrected the model/table approach: legacy `SP*` tables are reference only. Renamed the migration and created new-system bill tables: `service_bills`, `service_bill_details`, `housekeeping_service_bills`, and `housekeeping_service_bill_details`. | `backend/app/Models/`, `BookingRoomServiceController.php`, `2026_07_28_160001_create_service_bills_tables.php` | PHP 8.4.22: migration completed in batch 2; direct database check confirmed all four new tables and no `sp3000/sp3001/sp6000/sp6001` tables. PHP syntax checks passed. |



| 2026-07-29 | Separated housekeeping service posting by guest within a room. The posting form sends a selected `guest_id`; the API verifies room membership and stores it in room-service and housekeeping-bill records. Checkout filters new guest-linked services by the selected guest. | `PostBillHousekeepingTab.vue`, `CheckoutPage.vue`, `BookingRoomServiceController.php`, `BookingRoomService.php`, `HousekeepingServiceBill.php`, `2026_07_29_090000_add_guest_to_room_services_and_housekeeping_bills.php` | PHP syntax checks passed; migration completed; `npm.cmd run build` and `artisan route:list --path=api/booking-room-services` passed with PHP 8.4.22. |



| 2026-07-29 | Fixed Checkout-to-housekeeping handoff: the currently selected guest ID is now passed into the housekeeping modal and retained for the post, preventing the modal from falling back to the room’s primary guest. | `CheckoutPage.vue`, `AddHousekeepingServiceModal.vue`, `PostBillHousekeepingTab.vue` | `npm.cmd run build` passed. |



| 2026-07-29 | Fixed post-success refresh resetting the selected guest to the room primary guest. Checkout now snapshots and restores the selected guest ID/name after reloading booking data. | `frontend/src/pages/frontdesk/CheckoutPage.vue` | `npm.cmd run build` passed. |



| 2026-07-29 | Added Checkout split/transfer service controls. Buttons activate only when selected rows are non-room services; split supports double, triple and amount modes, and transfer moves selected services to a target Folio. Added split API and Folio-aware uniqueness for cloned service rows. | `CheckoutPage.vue`, `SplitServiceModal.vue`, `TransferServiceModal.vue`, `BookingRoomServiceController.php`, `routes/api.php`, `booking-service.js`, service migrations | PHP syntax checks, frontend build, migrations and `artisan route:list --path=api/booking-rooms` passed with PHP 8.4.22. |



| 2026-07-29 | Initial source-Folio exclusion was superseded: the source Folio is now selectable because a split always creates a separate row. | `CheckoutPage.vue`, `SplitServiceModal.vue` | Frontend `npm.cmd run build` passed. |



| 2026-07-29 | Corrected amount-based service splitting. The target amount is allocated with a final residual line and split/source rates are recalculated for the two-decimal quantity constraint, preserving the requested Folio amount and overall service total. | `BookingRoomServiceController.php` | PHP syntax check and frontend build passed. |



| 2026-07-29 | Changed split behavior per business feedback: every split creates a separate service row, without merging with an existing row; source Folio is selectable as a target. Removed the room-service uniqueness constraint that prevented same-Folio split rows. | `SplitServiceModal.vue`, `CheckoutPage.vue`, `BookingRoomServiceController.php`, service migrations | PHP syntax check, frontend build and migration `2026_07_29_110000_allow_split_service_rows_in_same_folio` passed. |



| 2026-07-29 | Rounded Checkout summary-only service amounts to whole VND; the invoice detail drawer retains fractional precision. | `CheckoutPage.vue` | `npm.cmd run build` passed. |



| 2026-07-29 | Fixed even Folio splitting to retain two-decimal quantity residuals (for example, `1` split three ways becomes `0.34 + 0.33 + 0.33`). Invoice detail now displays exact quantity/rate/amount decimals. Rebalanced the verified room-112 test rows from `227,700` to `230,000`. | `BookingRoomServiceController.php`, `CheckoutPage.vue`, runtime test data | PHP syntax check and frontend build passed; room 112 total queried as `230,000`. |



| 2026-07-29 | Increased room-service quantity precision from 2 to 6 decimals. Amount-based splitting now keeps the original product rate and persists the exact requested amount without rate adjustment; invoice detail displays quantity through 6 decimals. | `BookingRoomService.php`, `BookingRoomServiceController.php`, `CheckoutPage.vue`, service migration | Migration ran; PHP syntax check and frontend build passed. Rollback-only test split `70,200` at rate `172,500` exactly. |



| 2026-07-29 | Made the same-Folio split migration a no-op for fresh installs because the base room-service migration no longer creates the removed unique index. | `2026_07_29_110000_allow_split_service_rows_in_same_folio.php` | PHP syntax check passed. |



| 2026-07-29 | Rebuilt service splitting around the current semantic bill tables. Only amount splitting remains; it preserves product rates, updates the source service bill/details, inserts the split bill/details, retains original business/create dates, and blocks room, paid, VAT, incomplete or cross-bill selections. Added explicit bill/detail links to new housekeeping postings. | `SplitServiceModal.vue`, `CheckoutPage.vue`, `BookingRoomServiceController.php`, service-bill models/migration | Migration `2026_07_29_130000_add_service_bill_split_tracking` ran; PHP syntax, API route list and frontend build passed. |



| 2026-07-29 | Replaced Folio-only service transfer with destination booking/room selection. The backend checks unpaid source bills, creates a current positive bill at the destination plus a negative offset bill, marks the source transferred, preserves original ownership and carries service details forward. | `TransferServiceModal.vue`, `CheckoutPage.vue`, `BookingRoomServiceController.php` | PHP syntax, API route list and frontend build passed. |



| 2026-07-29 | Adjusted the service-transfer form: source guest is read-only, destination starts unselected, and selected service rows appear only after a destination booking/room is chosen. | `TransferServiceModal.vue` | Frontend build passed. |



| 2026-07-29 | Changed service-transfer preview to show the existing services of the selected destination booking/room instead of the source services selected for transfer. | `CheckoutPage.vue`, `TransferServiceModal.vue` | Frontend build passed. |



| 2026-07-29 | Verified the transfer endpoint in a rollback-only transaction: an unpaid, fully selected 100,000 service bill transfers from room 110 to room 111 successfully. Added inline API error feedback to the transfer form. | `BookingRoomServiceController.php`, `CheckoutPage.vue`, `TransferServiceModal.vue` | Rollback-only API test and frontend build passed. |



| 2026-07-29 | Corrected transfer destination preview: room selections render grouped service-bill rows and Master renders only the displayed room-charge (`RM`) rows. | `CheckoutPage.vue` | `npm.cmd run build` passed. |



| 2026-07-29 | Fixed transfer destination IDs and added system toast/loading feedback plus hover/active states for Checkout service split/transfer actions. | `CheckoutPage.vue`, `TransferServiceModal.vue`, `SplitServiceModal.vue` | `npm.cmd run build` passed. |



| 2026-07-29 | Made the transfer destination picker searchable and aligned its dropdown style with Checkout search. Transfer descriptions now append source/destination locations and Checkout uses bill descriptions rather than the first product name. | `CheckoutPage.vue`, `TransferServiceModal.vue`, `BookingRoomServiceController.php` | PHP syntax check and frontend build passed. |



| 2026-07-29 | Restored drag-to-Folio handling on the shared service endpoint and changed the transfer destination list to booking-to-room hierarchy. | `BookingRoomServiceController.php`, `CheckoutPage.vue`, `TransferServiceModal.vue` | PHP syntax check and frontend build passed. |



| 2026-07-29 | Restricted service transfer source/destination to Reservation or Inhouse rooms and bookings in both the API and Checkout destination list. | `BookingRoomServiceController.php`, `CheckoutPage.vue` | PHP syntax check and frontend build passed. |



| 2026-07-29 | Fixed Checkout guest search for structured guest objects and reset room-to-room transferred services to destination Folio 1. | `CheckoutPage.vue`, `BookingRoomServiceController.php` | PHP syntax check and frontend build passed. |



| 2026-07-29 | Implemented Checkout Tập hợp DV/Chuyển bill nhanh: same-booking unpaid bill candidates, grouping, selection and transfer to the selected room Folio 1. | `QuickTransferBillModal.vue`, `CheckoutPage.vue`, `booking-service.js`, API routes/controller | PHP syntax, route list and frontend build passed. |



| 2026-07-29 | Adjusted the Quick Transfer Bill modal table structure and sizing to match the legacy reference: separate expand/selection columns, group rows and compact room/guest rows. | `QuickTransferBillModal.vue` | Frontend build passed. |



| 2026-07-29 | Restored display of active service bills transferred to the booking Master; Booking API loads master-owned service bills and Checkout renders them alongside Master room charges. | `Booking.php`, `BookingController.php`, `CheckoutPage.vue` | PHP 8.4 syntax checks passed; `frontend/npm.cmd run build` passed. |



| 2026-07-29 | Added Checkout split-deposit flow: selecting one active unused deposit changes the action to split deposit and opens the amount-split form styled like service splitting. The new deposit row may use Folio 1–3 while the source row retains its Folio; both retain the source department, original date and creation timestamp. Stale deposit selections clear on refresh or booking/room changes. | `CheckoutPage.vue`, `SplitDepositModal.vue`, `booking-service.js`, `PaymentController.php` | PHP syntax check and `frontend/npm.cmd run build` passed. |



| 2026-07-29 | Fixed empty Quick Transfer candidates when selecting a room after bills had been collected to Master. The API now includes same-booking, unpaid Master bills and can transfer them back to the selected room with Folio 1 room-service rows. | `BookingRoomServiceController.php` | PHP 8.4 syntax check passed; local candidate API returned 8 Master bills; rollback-only transfer test passed. |



| 2026-07-29 | Changed Checkout service-card grouping so collected bills are presented as one card per service category and transfer-source room, Folio and department; collecting MB/LA/BR from three rooms therefore shows nine cards rather than three. Bill records remain separate for audit. | `CheckoutPage.vue` | `frontend/npm.cmd run build` passed. |



| 2026-07-29 | Preserved original service-use/posting timestamps when transferring or collecting services; only update timestamps change during the operation. | `BookingRoomServiceController.php` | PHP 8.4 syntax check passed; rollback-only Master-to-room transfer retained `service_date` and `created_at`. |



| 2026-07-29 | Consolidated housekeeping-service follow-up schema changes into the original room-service, guest and service-bill migrations; removed five redundant/no-op 29/07 migrations. Guest FK creation remains ordered after the `guests` table is created. | `2026_07_08_100001_create_booking_room_services_table.php`, `2026_07_08_100006_create_guest_tables.php`, `2026_07_28_160001_create_service_bills_tables.php`, removed five 29/07 migration files | PHP 8.4 syntax checks passed. `migrate:fresh --seed --pretend` is unsupported by this Laravel version; no destructive migration was run. |



| 2026-07-29 | Fixed service-card grouping after Master-to-room collection: grouping now uses the first/original transfer source rather than the intermediate Master location, preserving separate cards for each originating room. | `CheckoutPage.vue` | `frontend/npm.cmd run build` passed. |



| 2026-07-29 | Fixed Master summary total after service collection by adding active Master-owned service bills to its total service amount. | `CheckoutPage.vue` | `frontend/npm.cmd run build` passed. |



| 2026-07-29 | Added visible in-form loading feedback and an in-progress toast for Quick Transfer Bill; existing success/error toasts remain after the operation. | `CheckoutPage.vue`, `QuickTransferBillModal.vue` | `frontend/npm.cmd run build` passed. |



| 2026-07-29 | Replaced the Quick Transfer Bill custom spinner with the shared `LoadingOverlay` component. | `QuickTransferBillModal.vue` | `frontend/npm.cmd run build` passed. |



| 2026-07-29 | Implemented audited Checkout service cancellation: required reason, unpaid/non-VAT/non-room/old-day permission checks, negative service-bill record, cancelled status and deletion of original service-bill details. | `CheckoutPage.vue`, `CancelServiceModal.vue`, `booking-service.js`, `api.php`, `BookingRoomServiceController.php` | PHP syntax check and `frontend/npm.cmd run build` passed. |



| 2026-07-29 | Set registration/Master deposits to Folio 1 and updated Checkout payment/Folio calculations: paid amount is active deposit total, Folios 1–3 deduct their own deposits, and Folio A sums the calculated Folios. | `BookingController.php`, `PaymentController.php`, `CheckoutPage.vue` | PHP syntax checks and `frontend/npm.cmd run build` passed. |



| 2026-07-29 | Hardened the Service Collection button and handler against stale room selection when no room is visibly selected. | `CheckoutPage.vue` | `frontend/npm.cmd run build` passed. |



| 2026-07-29 | Added a visible disabled style to Service Collection when no room is currently selected. | `CheckoutPage.vue` | `frontend/npm.cmd run build` passed. |



| 2026-07-29 | Left the payment-table Xóa column blank for active deposits; only deleted records retain a deletion marker. | `CheckoutPage.vue` | `frontend/npm.cmd run build` passed. |



| 2026-07-30 | Fixed Checkout search rendering when "Xem tất cả khách trong phòng" is enabled: the search list now displays each adult guest name instead of serializing the guest object. | `CheckoutPage.vue` | `frontend/npm.cmd run build` passed. |



| 2026-07-30 | Transfer-service destinations now show only a room's primary adult guest by default; enabling "Xem tất cả khách trong phòng" adds each secondary adult guest and preserves the selected destination guest. | `CheckoutPage.vue` | `frontend/npm.cmd run build` passed. |



| 2026-07-30 | Corrected Checkout all-guest totals and Master service display: guest rows calculate their own service/payment totals, and Master filters service bills by current Master ownership instead of original room ownership. | `CheckoutPage.vue` | `frontend/npm.cmd run build` passed. |



| 2026-07-30 | Fixed Quick Transfer to a secondary guest: guest IDs are string keys, so the endpoint now validates and looks them up as strings rather than coercing them to integers. | `BookingRoomServiceController.php` | PHP syntax check and `frontend/npm.cmd run build` passed. |



| 2026-07-30 | Corrected the Master summary calculation to include active bills by current Master ownership (`RegisterID2` with no `RentalRoomId2`), rather than excluding bills that originated in a room. | `CheckoutPage.vue` | `frontend/npm.cmd run build` passed. |



| 2026-07-30 | Corrected Master-to-room Quick Transfer: it now creates one room-service row from the bill header, retaining invoice details without turning breakfast or adjustment details into extra room services. | `BookingRoomServiceController.php` | PHP syntax check and `frontend/npm.cmd run build` passed. |



| 2026-07-30 | Posting or updating a room-charge (`RM`) now respects the booking's Master-room-rate setting: the current bill owner becomes Master, and its room display row is removed to prevent duplicate Checkout totals. Original room ownership remains on the bill. | `BookingRoomServiceController.php` | PHP syntax check and `frontend/npm.cmd run build` passed. |



| 2026-07-30 | Fixed Master-to-room transfer classification: room-service code now uses the service bill's `ServiceId` (`RM`) rather than its `Outlet` (`FO`). | `BookingRoomServiceController.php` | PHP syntax check and `frontend/npm.cmd run build` passed. |



| 2026-07-31 | Upgraded Checkout Advance Payment modal (`PrepaymentModal.vue`): widened container to `max-w-5xl` for spacious layout, added automatic currency thousand separators formatter to "Số tiền" input (`900,000`), adjusted spacing and padding for shift/time/date/currency fields to prevent overlap, and maintained dynamic database dropdown binding. | `PrepaymentModal.vue`, `CheckoutPage.vue`, `PaymentController.php` | PHP syntax check, `frontend/npm run build` passed. |



# 2026-08-05: Aligned the Checkout debt-settlement modal with the legacy layout; frontend build passed.



# 2026-08-05: Centered and widened the debt-settlement modal; standardized settlement history date/time display.



# 2026-08-05: Replaced the browser confirmation dialog for debt-settlement deletion with an internal PMS-styled confirmation modal.



# 2026-08-05: Debt settlement now formats the input amount as VND and closes on successful creation.



# 2026-08-05: Hardened debt settlement validation for active payment methods/debt records, applied old-day permission checks, normalized the legacy-compatible `HH:mm` time field, and added four API feature tests.



# 2026-08-05: Debt-settlement modal now remains open after add/delete and refreshes its current data.



# 2026-08-05: Debt-settlement add/delete now uses the shared Checkout success toast and keeps the modal open.



# 2026-08-05: Added the shared loading overlay to debt-settlement load, create, and delete operations.



# 2026-08-05: Enforced old-system-date permission on debt-settlement create/delete and added receipt printing from the debt-settlement modal. PHP syntax and frontend build passed.



# 2026-08-06: Checkout Folio drag transfers only the dragged service group. The API accepts only service rows belonging to the selected room and derives linked service bills from those rows, preventing cross-room/guest updates caused by mixed identifiers.



# 2026-08-06: Front Desk deposit creation uses pack2=DPR without pack4=AP. The deposit modal lists active DPR rows only, and Checkout uses deposit-specific action labels.



# 2026-08-06: Checkout invoice popup now loads all `service_bill_details` through a read-only endpoint, so services transferred to another room retain their complete invoice lines; legacy bills without details keep the summary fallback.



# 2026-08-06: Service-transfer preview loads bills by current room ownership (`RentalRoomId2`), scopes Master/room/guest correctly, and marks paid preview rows pink.



# 2026-08-06: Service-transfer preview normalizes legacy/new bill field names. Unpaid rows are white with gray hover; paid rows alone are pink.



# 2026-08-06: Fixed a second preview-normalization pass that was clearing bill date/time and user values.



# 2026-08-06: Housekeeping bill adjustment now synchronizes complimentary payment state; service transfer rejects a paid housekeeping bill even when the linked ServiceBill lacks a payment code.



# 2026-08-06: Checkout service payment display now resolves `current_service_bills`, including a complimentary bill moved to its current room.



# 2026-08-06: Checkout prevents selection, cancellation, transfer, and splitting of paid service bills; paid payment rows retain only payment-deletion workflow.



# 2026-08-06: Housekeeping price adjustment now loads service-bill detail rows, preserving product names, original rates, and quantities after complimentary settlement.



# 2026-08-06: Master automatic room-charge posting now creates RM bills only for Inhouse rooms with assigned room numbers; individual-room posting and other Master modes retain their existing rules.



# 2026-08-06: Checkout separates Advance Payment (`pack4=AP`) from deposits (`pack2=DPR`), scopes room guest totals by current bill/payment ownership, and persists Master room-rate bills with null current room/guest ownership.



# 2026-08-06: Corrected Master Tổng DV to include all displayed RM service rows exactly once, including legacy room-service rows whose bill link is not present in the Master relation.



# 2026-08-06: Master settlement now scopes unpaid bills to current Master ownership only; Advance Payment cards are filtered by selected Master/room/guest ownership.



# 2026-08-06: Quick Transfer candidate loading now includes unpaid services from other guests in the selected target room while excluding the target guest's own services; candidate names use each service's guest owner.



# 2026-08-06: Quick Transfer now permits moving an unpaid service bill between different guests in the same room and still rejects bills belonging to the target guest.



# 2026-08-06: Master service bills now support unpaid split, folio transfer, deletion and room/guest transfer using ServiceBill.Ma; paid Master bills remain blocked.



# 2026-08-06: Housekeeping price-adjustment form now loads quantity, unit rate and total amount directly from service_bill_details instead of defaulting quantity to 1.



# 2026-08-06: Complimentary housekeeping services now persist 100% discount plus original rate/quantity; after deleting the complimentary payment, reopening and disabling Free restores the original bill amount.



# 2026-08-06: Room-rate adjustment now allows the current system date (including a same-day 16/07–16/07 range); future dates remain blocked, and permission checks remain bypassed as requested.



# 2026-08-06: Direct Master checkout now opens the confirmation modal so unpaid bill/deposit API errors are visible; room/guest checkout timestamps continue to use PMS system_date.



# 2026-08-06: Full room checkout now updates booking_rooms.departure_date to PMS system_date; partial guest checkout keeps the original departure date.



# 2026-08-06: Checkout multi-room confirmation now hides detailed bill/error lists and shows concise room statuses and aggregate results.



# 2026-08-07: Combined separate room and guest dropdowns in Housekeeping Add Service (`PostBillHousekeepingTab.vue`) into a single searchable room-guest dropdown styled as `BookingCode · RoomNo · GuestName`.



# 2026-08-07: Checkout now blocks room/Master checkout while an active AC debt payment has a remaining balance after valid debt settlements; zero balance permits checkout. Added CheckoutBusinessRulesTest coverage.



# 2026-08-07: Successful Checkout Folio payment now shows one success toast from the parent flow and clears the selected booking, room, guest, Folio, service/payment selections and panel data after refresh.



# 2026-08-07: Checkout search now renders secondary guests by `guest.name` when “Xem tất cả khách trong phòng” is enabled and passes the full guest object on selection, preventing object JSON from appearing in the search dropdown.



# 2026-08-07: Room Plan line 98 now displays Booking notes, aggregates the gray billing group across all Booking rooms, separates DPR deposits from Booking totals, shows remaining as total Booking minus deposits, and marks rooms with valid deposits using a coin icon. Frontend build passed.



# 2026-08-07: Room Plan financial totals now exclude manually posted Front Desk invoice services (`is_posted=1` or linked bills); only configured Booking services, room charges, Extra Bed and extra-charge child breakfast are included. Frontend build and BookingController PHP syntax passed.



# 2026-08-07: Room Plan now uses a room's actual `CheckoutDate` when calculating nights after early checkout, while Booking totals still aggregate every room and all active DPR deposits. Frontend build passed.



# 2026-08-07: Room Plan deposit totals now exclude Advance Payment (`pack4=AP`) and deposit rows already used for bill payment (`payment_id`); only active DPR deposits from rooms or Booking Master are included.



# 2026-08-07: Room Plan now excludes `[TRANSFER IN ...]` deposit rows created by Checkout transfers; the Booking tooltip deposit total uses only Booking-originated DPR deposits attached to that Booking Master or its rooms.



# 2026-08-07: Room Plan now requests Booking billing relations so DPR deposits created in Tạo đăng ký are available to the tooltip deposit calculation.



# 2026-08-07: Room Plan tooltip gray summary now uses the hovered room's room/service/total amounts; only the lower Booking summary remains aggregated across all rooms in the Booking.



# 2026-08-12: Housekeeping post-bill now filters products by legacy OpenKey=1 and caps the UI service date at PMS system_date; invoice search continues to use API data. Frontend build and PHP syntax checks passed.



# 2026-08-12: Frontdesk Checkout Booking summary `Tổng DV` now sums all active service bills and unposted room-service rows for the Booking without double-counting linked rows. Frontend build passed.



# 2026-08-12: Fixed empty HK post-bill product lists after OpenKey filtering: HK menu product writes and `MenuProductSeeder` now persist `open_key=1` for HK products. Housekeeping outlet schema cleanup and existing-data backfill are consolidated in the create-outlets migration.



# 2026-08-12: Added `Mở bán (OpenKey)` checkbox to the HK product create/edit form; new products default to enabled, while existing values can be toggled and saved.



# 2026-08-12: Reservation child-breakfast surcharge display now uses a hyphen before the child name, and its quantity is read-only in the registration service table. Frontend build passed.



# 2026-08-12: Expanded HotelDefinitionSeeder with the requested hotel-service catalog, including RM, and changed seeding to updateOrCreate by service code to avoid duplicates when reseeding. PHP syntax and diff checks passed.



# 2026-08-12: Standardized room-service metadata through the hotel-services catalog and changed room-charge postings and runtime filtering to use catalog code ER; RMS is no longer recognized. Frontend build, PHP syntax checks, and BookingRoomServiceFolioTest passed.



# 2026-08-12: Room Plan now classifies catalog code ER as room-charge revenue alongside RM, preventing additional room charges from being counted as generic services.



# 2026-08-12: Registration setup services now default to GIT/Master (`is_room=0`), persist department FO, post to Master or room according to `is_room`, and Checkout strips trailing quantity suffixes such as `(1)` from bill descriptions.



# 2026-08-12: Fixed Checkout render error by moving `stripTrailingQuantitySuffix` to component scope so transfer-preview bill mapping can access it.



# 2026-08-12: Checkout room-service filtering now respects `booking_room_services.is_room` for all setup services, so EB/GIT (`is_room=0`) is shown only at Master instead of the source room.



# 2026-08-12: Checkout room totals now exclude GIT setup services (`is_room=0`), display cleanup removes trailing `(1)`, and surcharge room-charge bills now use catalog code ER and catalog description with the source room.



# 2026-08-12: Fixed GAL2 room summary double-counting: Master-owned room-charge bills (`RentalRoomId2` empty) and GIT services are excluded from room totals; legacy room-owned bills remain supported.



# 2026-08-12: Checkout now normalizes `is_room`/`isRoom` before calculating room and guest totals, excludes Master-owned bills from room guest totals, and strips trailing quantity suffixes from invoice detail names.



# 2026-08-12: Checkout service rows no longer append grouped-row counts such as `(1)` to descriptions; Master-owned room bills and non-Master setup services are excluded from room/Master summary cross-counting.



# 2026-08-12: Checkout now determines Master ownership from the `master_service_bills` relation by bill ID before applying legacy ID fallbacks, preventing Master bills from reappearing in room `Tổng DV` values.



# 2026-08-12: Corrected Checkout ownership detection so bills in `master_service_bills` with a non-empty `RentalRoomId2` remain room-owned and appear in the selected room right panel; room service display no longer depends on the booking-level master-rate flag.



# 2026-08-12: Checkout room selection now shows all services for the room by default; guest-level filtering is applied only when a specific guest row is selected.



# 2026-08-12: Checkout room totals and right-panel services now include room-level bill relations (`service_bills`/`current_service_bills`), exclude `is_room=0` setup services from room totals, and retain FIT bills such as BD/EB for the owning room.



# 2026-08-18: Nhận phòng chuẩn hóa `booking_room.status` bằng `Number(...)` khi lọc, khắc phục trường hợp Sơ đồ phòng có phòng nhưng danh sách “Phòng chưa đến/đã đến” hiển thị 0 do API trả trạng thái dạng chuỗi.



# 2026-08-18: Nhận phòng chuẩn hóa ngày ISO có múi giờ theo giờ địa phương PMS; API trả `2026-08-09T00:00:00+07:00` dưới dạng UTC nên frontend không còn loại nhầm phòng đến ngày đã chọn.



# 2026-08-18: Bộ lọc phòng đã đi chuyển ngày hệ thống PMS thành khoảng UTC khi truy vấn để lấy đúng dữ liệu checkout.



# 2026-08-18: Room Map reload danh sách khi chuyển display mode; các cột tài chính chỉ hiển thị ở hai nhóm của màn hình “Đã đi”.



# 2026-08-18: Danh sách phòng chưa trả tại Lễ tân có nút Hóa đơn truyền booking/phòng sang Checkout; Đăng ký và HK chỉ xem, không có thao tác chọn/xử lý.



# 2026-08-18: Room Map reset bộ lọc và chế độ danh sách khi chuyển module, tránh giữ bộ lọc “Đã đi” trên module Đặt phòng.



# 2026-08-18: Tính tiền phòng trên danh sách Đã đi/Chưa trả loại các service bill đã chuyển ownership về Master (`RegisterID2`, không còn `RentalRoomId2`).



# 2026-08-18: Dòng Master cộng riêng các bill Master; dòng phòng chỉ cộng bill thuộc phòng, tổng booking cộng hai nhóm và khử trùng bill.



# 2026-08-18: Checkout xác định bill Master theo ownership hiện tại (`RegisterID2`, `RentalRoomId2`, `CustomerId2`); bill tiền phòng gửi Master vẫn có thể giữ `RentalRoomId1` là phòng nguồn.



# 2026-08-18: Checkout không hiển thị bill đã tập hợp ở cả phòng nguồn và phòng đích; khi có `RentalRoomId2`, ownership hiện tại chỉ là phòng đích.



# 2026-08-18: Danh sách Đã đi/Chưa trả lọc tổng tiền từng phòng theo owner hiện tại của bill; bill có `RentalRoomId2` không còn bị tính lại cho `RentalRoomId1`.



# 2026-08-18: Dòng Master trong danh sách Đã đi/Chưa trả chỉ hiển thị bill Master trực tiếp; tổng tiền các phòng không còn cộng vào dòng Master.



# 2026-08-18: Booking chỉ hiển thị số phòng trong danh sách/dropdown; ẩn cột trạng thái phòng và bỏ hậu tố trạng thái khỏi nhãn phòng, giữ nguyên dữ liệu nội bộ.



# 2026-08-19: DÃ²ng group trong mÃ n hÃ¬nh Tạo đăng ký Ä‘Ã£ Ã¡p mÃ u theo yÃªu cáº§u: Äang á»Ÿ xanh dÆ°Æ¡ng, PhÃ²ng Ä‘i/PhÃ²ng chuyá»ƒn xÃ¡m, Hủy hồng; cÃ¡c group khÃ¡c giá»¯ nguyÃªn.



# 2026-08-19: Tạo đăng ký khôi phục bản sao giao diện khi API lưu thất bại; chỉ xóa backup sau khi lưu thành công, tránh hiển thị dữ liệu chưa được lưu.



# 2026-08-19: Phần rollback khi lưu thất bại đã được hoàn tác theo yêu cầu; hành vi hiện tại giữ nguyên như trước.



# 2026-08-19: Dòng 120: Tạo đăng ký kiểm tra trước khoảng ngày phòng so với Booking và khôi phục snapshot giao diện khi cập nhật thất bại; ngày hệ thống và quy tắc day-use vẫn do backend xác thực.



# 2026-08-19: Room Plan cải thiện auto-scroll khi kéo lên, đánh dấu vùng ngày lưu trú ban đầu khi resize, dùng nền vàng nhạt cho các dòng tổng hợp; thống kê OCC/AV giữ rule is_availability và không dùng fallback tổng phòng 131 khi dữ liệu chưa tải.



# 2026-08-21: Dòng 146 — Create Registration chỉ duy trì một tab Booking; khi chọn Booking khác, tab hiện tại được thay thế thay vì mở thêm tab. Màu chữ tab dùng biến theme, trắng trên nền tối và đen trên nền sáng. Không thay đổi API/database.



# 2026-08-21: Sau khi tạo Booking mới, Create Registration tải lại theo mã Booking vừa tạo và hiển thị đầy đủ dữ liệu trong tab duy nhất. Frontend build đạt.



# 2026-08-21: Tìm kiếm Booking: ô nhập từ khóa được đưa lên thanh Booking; SystemSearchModal chỉ hiển thị kết quả/bộ lọc và tự tải lại khi từ khóa thay đổi. Popup thu gọn `max-w-2xl`; frontend build đạt.



# 2026-08-21: Booking search popup width and anchor position updated to sit below the global search field; frontend build passed.



# 2026-08-21: DÃ²ng 147 â€” Booking search now searches booking name/contact, company name/code, external reference and numeric booking code; arrival filtering sends `date_type=arrival`; Reservation/Front Desk search icons open the Booking Search popup in Create Registration. PHP lint and frontend build passed.



# 2026-08-21: Row 147 clarification - the Booking Search entry point is the magnifying-glass button in the blue main header; submenu search behavior remains unchanged.



# 2026-08-24: Create Registration edit form keeps `modalForm` isolated from the main Booking tab; changing deposit value no longer mutates `activeTab` before save. Main tab data reloads only after a successful Booking update; cancel/save failure preserves the previous main-tab snapshot.



# 2026-09-04: Report Template Designer hỗ trợ phạm vi hàng tùy chỉnh `table`/`group`/`detail`; renderer lặp hàng theo cấp nhóm hoặc từng dòng, giữ tương thích template cũ và render groupFooter trong grouping cấu hình. Backend test và frontend build đạt.



# 2026-09-04: Template Designer đồng bộ lại `content_html` từ `content_json` ngay sau khi tải mẫu, giúp preview dùng đúng cấu hình hiện tại; thao tác Lưu phiên bản vẫn cần thiết để áp dụng cho báo cáo thực tế.



# 2026-09-04: Tạo report độc lập NO_SHOW_BY_DAY theo legacy sp_056/sp_056_Division, dùng procedure rpt_no_show_by_day và template NO_SHOW_BY_DAY_STANDARD; không thay đổi report NO_SHOW hiện tại. Test riêng đạt 2/2.



# 2026-09-04: Quét và hiệu chỉnh NO_SHOW_BY_DAY theo sp_056: sửa mã loại 0=Charge/1=No Charge, ngày đi từ booking_rooms.CheckoutDate, charge phụ thuộc setup RM cùng ngày, prefix Booking không fallback cứng, dropdown Booking, sort Late Check-in đa chi nhánh và tổng theo từng ngày/toàn báo cáo. Migration hiệu chỉnh đã chạy HKT1-HKT4; test riêng đạt 3/3, 31 assertions. Known risk: bốn branch chưa có dữ liệu late_checkins/RM room-night đủ điều kiện để đối chiếu acceptance với dữ liệu thật.



# 2026-09-04: Sửa NO_SHOW_BY_DAY lấy giá từ service_bills.Amount khi bill RM đã post, fallback booking_room_services khi chưa post; HKT1 xác minh 3 phòng Charge hiển thị 540000, 540000, 830000 và 1 phòng No Charge hiển thị 0. Migration 2026_09_04_160000 đã chạy HKT1-HKT4; test report đạt 8/8, 101 assertions.



# 2026-09-14: Designer áp dụng đúng căn lề, cỡ chữ, độ đậm và màu chữ khi người dùng chỉnh block TEXT, kể cả nội dung có CSS/thẻ con; template cũ chưa chỉnh giữ nguyên. Node test 6/6 và frontend build đạt.



- 2026-09-22: Đã triển khai source code cho Dòng 154, 159, 160, 166, 167 và 168 bằng migration `2026_09_22_170000_create_revenue_reports_154_159_160_166_167_168.php`. Mỗi báo cáo có Stored Procedure/source/template/definition riêng; menu chỉ dùng `reservation` và `frontdesk`. Dòng 159 tách theo từng settlement; Dòng 160 để trống PlanAmount/Rate; Dòng 167 chỉ summary; Dòng 168 tách summary/detail. Bổ sung `SummaryServiceInvoicesDataAdapter`, `SalespersonRevenueDataAdapter` và tài liệu hardcoded nhóm doanh thu. Chưa chạy migration trên database và chưa nghiệm thu browser/export với dữ liệu thật.

- 2026-09-22: Mock Room Map chỉ còn tạo phòng ở trạng thái `available`; `SystemConfigurationSeeder` reset toàn bộ `rooms.room_status_code` về `vacant_ready` sau mỗi lần seed để môi trường test bắt đầu với phòng sẵn sàng. Không thay đổi mapping import legacy.

- 2026-10-09: Sơ đồ Phòng căn giữa giá trị số trong modal Thống Kê; modal chi tiết Phòng Trống giới hạn cột Ghi Chú 280px và ngắt từ. Không thay đổi API, dữ liệu hay logic nghiệp vụ.



- 2026-10-27: Dòng 418 — Sơ đồ phòng dạng danh sách chỉ hiển thị thanh đổi tình trạng phòng hàng loạt tại Buồng phòng; Lễ tân vẫn đổi trạng thái từng phòng theo quyền hiện có. Không đổi API, database, khóa OOO/OOS, log hay mapping import legacy. Frontend build đạt.



- 2026-10-27: Dòng 434 — Sơ đồ phòng hỗ trợ vị trí chính xác bằng `grid_row`/`grid_column`, giữ tên tầng chuỗi từ API, bỏ số đếm tầng và điều chỉnh khoảng cách chế độ dọc. Không đổi schema, endpoint, quyền, trạng thái phòng hoặc import legacy; mapping `SP1000.XAxes/YAxes/FloorName` được ghi là Chưa xác minh. Frontend build đạt; backend test chưa chạy vì thiếu `backend/vendor`.



- 2026-10-27: Sơ đồ phòng chế độ dọc thêm đệm trái 12px cho cột tầng đầu tiên; không đổi dữ liệu hay nghiệp vụ. Frontend build đạt.



- 2026-10-27: Sửa Dòng 434: khi bật Vị trí chính xác, Room Map dùng một Grid chung toàn sơ đồ thay vì Grid lồng theo từng tầng; `grid_row`/`grid_column` không còn tạo khoảng trống lặp. Frontend build đạt.



- 2026-10-27: Cấu hình phòng và API chặn trùng tổ hợp Hàng/Cột dương của phòng vật lý; `0,0` giữ nghĩa chưa đặt vị trí. Frontend build và PHP lint đạt.



- 2026-10-27: Room Map vị trí chính xác giữ nguyên tỷ lệ cột/spacing của chế độ ngang thường; chỉ thay đổi tọa độ thẻ phòng. Frontend build đạt.





- 2026-11-11: Triển khai Dòng 112 (Sheet FIX FE) — Thực hiện chức năng Xuất Excel đăng ký phòng trong CreateRegistrationPage.vue:

  - Xây dựng hàm exportRegistrationRoomsExcel() tạo và tải xuống tệp Excel (.xlsx) chuẩn OpenXML qua endpoint POST /api/bookings/export-registration-xlsx có đầy đủ khối thông tin chung của đăng ký (mã ĐK, tên đoàn, ngày đến/đi, số đêm, trạng thái, người liên hệ, SĐT, công ty, nguồn khách, thị trường, tiền cọc, ghi chú) và bảng chi tiết danh sách phòng chuẩn hóa 29 cột theo đúng ảnh thiết kế (Status, Loại phòng, Dạng phòng, Số phòng, Ngày đến, Ngày đi, Đêm, Giá, Mã giá phòng, Giảm/tăng giá, Tên khách, N.Lớn, Em bé, Trẻ em, Chi tiết ăn sáng trẻ, Ăn sáng, Thêm giường, Giá thêm giường, Ở theo giờ, Yêu cầu đặc biệt, Giờ đến, Giờ đi, Đặt trước, LP Khởi tạo, Phòng chuyển, Trạng thái phòng, Mã ALM, Mã phòng, Tổng cộng).

  - Định dạng chuẩn FE Design System: ngày tháng dd/mm/yyyy, số tiền và số lượng phân cách hàng nghìn bằng dấu phẩy (100,000), kèm UTF-8 BOM (\uFEFF) để font tiếng Việt hiển thị chính xác trong Excel.

  - Kết nối hành động 	riggerAction('Xuất Excel') gọi hàm xuất thực tế thay thế cho thông báo mock toast trước đây. Frontend production build đạt 100% (6.39s).
