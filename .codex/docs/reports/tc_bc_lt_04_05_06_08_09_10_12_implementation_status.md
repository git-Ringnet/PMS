# TC_BC_LT_04/05/06/08/09/10/12 — Trạng thái triển khai 2026-11-27

## Phạm vi và liên kết

- 21 báo cáo trong `report_inventory_21.csv`; `DEPOSITS_SALE` chỉ đối chiếu. Bằng chứng chi tiết: `evidence/tc_bc_lt_04_05_06_08_09_10_12_gemini/`.
- Luồng dùng chung: `ReportsPage.vue` → `POST /api/report-definitions/{reportDefinition}/execute` hoặc `/render` → `ReportDataExecutorService` → `rpt_*` trên DB chi nhánh → `TemplateRendererService`; xuất qua `/exports`.
- UI báo cáo lấy filter từ `report_definitions.parameter_ui_schema`; mẫu từ `templates.content_json`, `content_html`, `css`, `page_size`, `page_orientation`. Không thêm HTML báo cáo hardcode.
- Các migration mới chỉ thao tác trên connection hiện tại do runner chọn. Chỉ chạy thử trên `pms_parity_army`/`pms_parity_navy`; chưa chạy trên DB PMS vận hành hoặc import dữ liệu.
- Gemini đã dựng fixture v2 với ngày vận hành đúng và đánh giá lại 21 báo cáo: 2 PASS, 16 FAIL, 3 BLOCKED trước migration `097000`. Fixture v2 và file kết quả được giữ nguyên; thử `097000` trên DB parity gốc.

## Đã sửa và đã kiểm chứng

| Phạm vi | Thay đổi | Bằng chứng kiểm tra |
|---|---|---|
| `REVENUE_ARMY`, `REVENUE_BY_DEPARTURE_DATE` | Mẫu chuẩn A3 ngang, bật marker xuất số XLSX | Migration 091000 trên parity Army; test A3 PDF/XLSX |
| `REVENUE_BY_DEPARTURE_DATE` | Nhóm theo đăng ký không còn lỗi MySQL 1055 | Navy nhóm tắt 168 dòng, nhóm bật 161 dòng; Army 125/120 dòng |
| `RECEPTION_REVENUE_ARMY` | Mẫu dọc; `p_service` chọn nhiều, procedure nhận CSV | Army `RM=136`, `MB=38`, `RM,MB=174` dòng |
| `SUMMARY_SERVICE_INVOICES` | Mẫu dọc, bật marker xuất số XLSX | Template parity Army được cập nhật |
| `RECEPTION_CASHIER_SHIFT` | Mẫu dọc; `p_user` chọn nhiều; khi chọn Ca, lọc theo Ca và bỏ ràng buộc giờ như `sp_039`; giờ ca lấy từ cấu hình `shifts` khi chọn | Navy Ca 1 + giờ hẹp: 0→131 dòng; không chọn Ca + giờ hẹp: 0 dòng. `shifts.name` khớp mã Ca, không dùng `shifts.id` làm khóa chính của UI. |
| `DEPOSITS_SUMMARY` | Mẫu dọc; tiền tố BK từ `hotel_settings`; sort bằng ngày thực thay chuỗi `dd/mm/yyyy` | Navy 24 dòng tăng dần từ 02/09/2026, mã có tiền tố NV; Army 15 dòng giảm dần từ 08/09/2026 |
| `ROOM_RATE_STATISTICS` | `p_rate_code` chọn nhiều bằng metadata; procedure hiện đã hỗ trợ CSV; ngày ra `dd/mm/yyyy` | UI schema parity Navy/Army đã là `multi-select`; Navy năm 2026 có 1 dòng, ngày `20/04/2026`–`24/04/2026` |
| 5 mẫu `REVENUE_BY_DEPARTURE_DATE`, `RECEPTION_REVENUE_ARMY`, `SUMMARY_SERVICE_INVOICES`, `RECEPTION_CASHIER_SHIFT`, `DEPOSITS_SUMMARY` | Biên dịch cột Designer có `format=number` thành ô HTML `data-pms-value-type="number"`; migration 097000 chỉ cập nhật HTML mẫu chuẩn khớp AST/CSS/trang | DB parity Army có lần lượt 34/6/4/17/3 dấu ô số. XLSX từ JSON golden v2 đã ẩn danh: Departure 168 dòng → 2873 ô số/0 chuỗi tiền; Reception Revenue 193 dòng → 203/0; Deposits Summary 180 dòng → 186/0. Hai mẫu còn lại đã thử với dữ liệu tổng hợp, cần audit golden XLSX v2. |
| Xuất file chung | Hỗ trợ A3 HTML/PDF/XLSX/DOCX; ô số XLSX là số thực khi mẫu bật marker, kể cả HTML `7.550.000`; fallback dùng kiểu dữ liệu trường để nhận số thập phân, giữ mã có số 0 đầu là chuỗi | `TcBcLt04ExportCompatibilityTest`: 3 test, 24 assertion đạt; `TemplateRendererServiceTest`: 14 test/53 assertion đạt |
| Panel chung | Rộng 300px, mở BK trong đúng module lễ tân/đặt phòng, cascade giờ ca chỉ khi metadata yêu cầu; preview nhận A3 | Build frontend và 4 test phân trang đạt |

## Chưa hoàn thành / chưa đủ điều kiện nghiệm thu

| Mã | Phần còn lại |
|---|---|
| `TC_BC_LT_04` | `REVENUE_ARMY` và `REVENUE_BY_DEPARTURE_DATE` còn lệch dòng/tổng do nguồn và công thức doanh thu. `SUMMARY_SERVICE_INVOICES` còn bảng tổng hợp, tiền tố, ba mẫu toggle, sort; `DAILY_SUMMARY` còn DayUse/dòng 6-2/OCC; hai báo cáo người bán còn khung giờ và chi tiết nguồn doanh thu; `UNPAID_SERVICE_BILLS` còn công thức tiền và khử trùng; `TWO_PERIOD_REVENUE` cần kiểm tra filter. Marker số và layout chưa áp cho tất cả mẫu. |
| `TC_BC_LT_05` | `CANCELLED_BOOKINGS` và `CANCELLED_ROOMS` cần Master DB thật để đối chiếu SP; `CANCELLED_ROOMS` thiếu Total. Mẫu `CANCELLED_BOOKINGS` không đổi dọc vì nội dung/CSS parity đã khác bản tham chiếu; migration bảo vệ mẫu tùy chỉnh. |
| `TC_BC_LT_06` | Fixture v2 đã có ngày vận hành đúng nhưng `INHOUSE_GUESTS` vẫn 84 vs 19. `TRANSPORTATION` 4 vs 0 cần chốt mapping SP2000→shuttle_info, `RETURNING_GUESTS` 252 vs 1905, `VIP_GUESTS` 1 vs 0 và thiếu nhóm. Hai mẫu `TRANSPORTATION`/`RETURNING_GUESTS` chưa đổi dọc vì AST/HTML parity khác bản tham chiếu. |
| `TC_BC_LT_08` | OOO/OOS hiện đạt đối chiếu 2/2 theo hồ sơ; còn UAT UI/PDF sau rollout. |
| `TC_BC_LT_09` | `EXPECTED_ROOM_REVENUE_NIGHT_AUDIT` 48 vs 44, còn lọc phòng khả dụng/ảo/DayUse; `func_031` legacy mã hóa, chỉ có kiểm thử black-box. |
| `TC_BC_LT_10` | `ROOM_RATE_STATISTICS` cần xác minh phòng chưa gán số: SQL legacy cũng lọc `Room NOT LIKE '0%'`, nên chưa tự ý đổi nghĩa điều kiện NULL. |
| `TC_BC_LT_12` | Thu ngân còn cột Thẻ, toggle Công ty, PDF/HTML chi tiết; đặt cọc còn 5 radio/mẫu theo legacy, công thức cấn trừ và 15 vs 180 dòng. |

- Chưa thể tuyên bố 21/21 khớp legacy: parity hiện chỉ xác nhận số dòng/tổng cho một số ca; script dựng lại fixture được manifest nhắc đến nhưng không có trong workspace; `verified_field_mapping.csv` có dòng CSV sai định dạng. Không dùng file đó để suy luận khóa import.
- Những mẫu đã tùy chỉnh được giữ nguyên. Migration portrait chỉ cập nhật 4/7 mẫu khớp nguyên bản trên parity Army; 3 mẫu còn lại được bỏ qua và cần thiết kế lại bằng Designer AST trước khi áp dụng.
- Không sửa bảng, model, FK hoặc logic import. Không có thay đổi mapping DB cần ghi vào `database_mapping`.
