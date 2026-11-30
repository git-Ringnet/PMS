# Kế hoạch sửa và nghiệm thu 32 báo cáo — 30/11/2026

- Trạng thái: kế hoạch; chưa sửa mã nguồn, template, migration hoặc dữ liệu vận hành trong bước lập kế hoạch này.
- Tiến độ triển khai sau kế hoạch: xem `.codex/docs/reports/report_parity_fixes_2026_11_30.md`. Đã xử lý XLSX/PDF lớn, thêm A3, timeout export riêng và bốn migration hẹp; chưa rollout DB vận hành hoặc nghiệm thu đủ 32 báo cáo.
- Mục tiêu: khớp hành vi và kết quả legacy, giữ kiến trúc báo cáo mới, cô lập thay đổi và kiểm tra hồi quy trước khi triển khai.
- Phạm vi: TC_BC_LT_01, 02, 03, 04, 05, 06, 08, 09, 10; đúng 32 mã báo cáo bên dưới.
- `RECEPTION_CASHIER_SHIFT`, `DEPOSITS_SUMMARY` thuộc TC12: chỉ dùng làm mẫu kiểm tra hồi quy nếu chạm dịch vụ chung; không sửa nghiệp vụ trong kế hoạch này.

## 1. Căn cứ và giới hạn kết luận

- Tuân thủ `AGENTS.md`, `.codex/PROJECT_MEMORY.md`, `.codex/docs/reports/report_creation_rules.md` và `.codex/docs/database_mapping/README.md`.
- Bộ bằng chứng chính: `.codex/docs/reports/evidence/gemini_32_reports_addendum_v2_20261130_145223/`; dùng baseline được tham chiếu khi file gốc không nằm trong v2.
- V2 có 242 ca SQL/API và dữ liệu đầu ra đầy đủ theo kiểm tra đã thực hiện; không coi nhãn PASS/FAIL tổng hợp là kết luận nguyên nhân lỗi mã nguồn.
- Bằng chứng UI chưa đủ cho nghiệm thu từng ca: 235 ca tham chiếu request UI khác ngày, 5 ca thiếu request so sánh, chỉ 2 ca khớp ngày; 29 báo cáo chưa đo layout legacy.
- Nhận định 19 mẫu mất nội dung khi lưu Designer mới là rủi ro từ cấu trúc HTML; cần chạy mở → biên dịch → lưu → mở lại để xác nhận.
- Hai test Designer đang fail là kiểm tra source bằng regex; xác minh hành vi trước khi quyết định sửa code hay cập nhật test.
- Không khảo sát lại toàn bộ: tái sử dụng SQL/API đã có, chỉ thu bổ sung bằng chứng cho lỗi, trạng thái UI và layout đang xử lý.

## 2. Ranh giới triển khai

- Logic nghiệp vụ/filter/join/group/sort đặt trong procedure `rpt_*` chỉ đọc; alias và thứ tự tham số khớp metadata.
- Bộ lọc/menu cấu hình bằng `ReportDefinition.parameter_ui_schema` và `menu_locations`; không thêm form riêng hoặc nhánh hardcode theo mã report trong Vue/controller.
- Layout cấu hình bằng Designer `content_json` gồm header/detail/footer, width, style, nhóm, tổng và thông số trang; biên dịch đồng bộ `content_html` cùng CSS.
- Không vá HTML riêng để bỏ qua Designer; không nhét toàn bộ báo cáo vào một block TEXT. Adapter riêng chỉ phục vụ shape/dataset trình bày khi cần.
- Ưu tiên procedure, adapter và template riêng của từng báo cáo. Nếu khả năng hiện có chưa đáp ứng, ghi đề xuất sửa shared file và chờ duyệt.
- Không sửa luồng Booking, thanh toán, Checkout, chốt ngày hoặc dữ liệu doanh thu để làm kết quả báo cáo trùng fixture.
- Không tự thay schema, FK, model hoặc khóa import. Nếu thực sự cần, tách đầu việc mapping và xin duyệt file dùng chung trước.
- Không coi `0` là `NULL`, không tự đổi khóa legacy, không dùng `NULLIF(..., 0)` để che lỗi import; giữ số âm, bill hủy/điều chỉnh và lịch sử.
- Mỗi đợt có diff, bộ ca kiểm tra, kết quả và cách phục hồi riêng; tránh gộp sửa toàn bộ 32 báo cáo vào một migration lớn.

## 3. Đợt 0 — Khóa baseline và môi trường so sánh

- Ghi nhận diff hiện có của đồng đội; nhiều service/controller/template đã được sửa trong working tree, không reset hoặc ghi đè. Dùng checkout/worktree cô lập khi phù hợp, vẫn áp dụng ranh giới duyệt shared file.
- Chốt phiên bản source, frontend build, tên DB chi nhánh, danh sách migration đã áp dụng, timezone, ngày nghiệp vụ và cấu hình khách sạn cho mỗi lần chạy.
- Đọc diff của 14 migration `2026_11_27_*`, đặc biệt phần định nghĩa lại procedure/template và các thay đổi kèm TC12; lập thứ tự/dependency trước khi chạy trên bản sao DB.
- Không chạy migrate hàng loạt lên HKT1/live. Không cài report nghiệp vụ lên `mysql_system`; việc migration report chưa chạy trên DB hệ thống không phải lỗi cần sửa.
- Dựng sandbox chi nhánh riêng; sao lưu procedure, definition, datasource, pivot và template đã tùy chỉnh. Ghi chính xác migration nào được chạy và kết quả từng DB.
- Chốt biến thể legacy Army/Navy/DTX cho từng report; không lấy công thức của khách sạn này áp mặc định cho khách sạn khác.
- Với từng ca: lưu cùng canonical parameters, template, cấu hình và snapshot dữ liệu; dùng khóa nghiệp vụ/mapping đã xác minh để ghép dòng, không zip các dòng sau khi sort.
- So sánh số học theo decimal/độ chính xác và quy tắc làm tròn legacy của từng field; không dùng dung sai 0.01 mặc định cho tất cả khoản tiền/tỷ lệ.
- Đầu ra: manifest môi trường, danh sách migration được phép thử, bộ ca chuẩn và phân loại từng chênh lệch: code / runtime cũ / dữ liệu / thiếu chứng cứ / xung đột yêu cầu.
- Điều kiện qua đợt: mỗi lỗi chuẩn bị sửa có ca tái hiện ở đúng phiên bản và xác định được lớp gây lỗi.

## 4. Nhánh dữ liệu — Mở khóa đối soát, chạy song song với các lỗi đã tái hiện

- TC03: xác minh mapping `SP6000` và các bảng liên quan trước khi bổ sung `housekeeping_service_bills` trên sandbox; hiện bảng trống không chứng minh procedure mới tính sai.
- TC02: bổ sung snapshot lịch sử từ nguồn đã xác minh. Không thay lịch sử bằng dữ liệu hiện tại hoặc chạy chốt ngày trên DB vận hành để tạo mẫu.
- Kiểm tra tính đầy đủ Navy: booking, phòng, bill/detail, payment, danh mục và cấu hình phải thuộc cùng snapshot; số dòng khác nhau giữa hai hệ thống cần giải thích trước khi so tổng.
- Truy nguyên `service_bills.TotalAmount0` bị đưa về 0 từ bước extract/import; sửa fixture/import riêng nếu xác nhận sai, không đổi công thức report để bù.
- Bổ sung bản sao read-only của DBMaster/phụ thuộc cross-DB được phép truy cập. Với `func_031` mã hóa hoặc `sp_287` thiếu ở Army, dùng ca black-box để kiểm tra hành vi và giữ nhãn chưa xác minh công thức.
- Nếu cần sửa importer/mapping: lập thay đổi riêng, cập nhật `TABLE_MAP.md` và trang bảng tương ứng sau khi được duyệt; khóa chưa xác minh đưa vào quarantine, không đoán.
- Điều kiện qua nhánh: counts, khóa tham chiếu, tổng tiền và phạm vi dữ liệu khớp hoặc có reconciliation cụ thể. Không chặn sửa export/metadata đã có ca độc lập chỉ vì nhánh này chưa xong.

## 5. Đợt 1 — Hiệu năng xuất file và lỗi chạy báo cáo

- Ưu tiên tái hiện XLSX chậm bằng HTML đã chụp của COMPANY_DEBT, TWO_PERIOD_REVENUE, REVENUE_ARMY và OOO_LOCK_HISTORY; ghi thời gian, bộ nhớ và profiler trên cùng môi trường.
- Điểm sửa dự kiến: `backend/app/Services/Reports/ReportSpreadsheetExportService.php` — shared, cần duyệt trước.
- Tối ưu parse/index CSS và style theo từng DOM node trong một lần build, bảo toàn cascade, ancestor, inline style và selector theo vị trí. Không cache chỉ theo tag/class hoặc mang cache sang report tiếp theo.
- Chỉ gộp thao tác style khi chứng minh tương đương; kiểm tra colspan/rowspan, merge, border, font, số, mã có số 0 đầu, width và format ô. Không sửa mù vòng occupied cells; profiler hiện không chứng minh vòng lặp vô hạn.
- PDF: tái hiện RECEPTION_REVENUE_ARMY Navy có dữ liệu lớn; kiểm tra cơ chế chunk đang có trong `backend/app/Services/Reports/ReportExportService.php` trước khi sửa. Thử phương án giảm cây DOM/CSS hoặc phân trang phù hợp, đo kết quả trước khi chọn.
- Không giả định DomPDF hỗ trợ streaming để giải quyết OOM. Mọi phương án phải giữ đủ dữ liệu, nhóm, tổng, header lặp, thứ tự trang và khổ giấy; không giảm max_rows/cắt dòng để vượt kiểm tra.
- REVENUE_ARMY không gửi execute: ghi lỗi trình duyệt, validation và payload thực tế; sửa metadata trước nếu đủ. Chỉ sửa ReportsPage/controller/i18n khi xác định nguyên nhân và có duyệt riêng.
- Kiểm tra hiệu năng: xuất hết dữ liệu trong bộ ca lớn, không OOM/timeout ở cấu hình HTTP thực tế, không tăng bộ nhớ/thời gian rõ rệt ở báo cáo đối chứng. Ghi baseline và mức cải thiện; chốt ngưỡng môi trường trước khi nghiệm thu.
- Điều kiện qua đợt: file mở được, đủ dòng/tổng, layout tương đương và bộ ca hồi quy exporter đạt.

## 6. Đợt 2 — Designer và cấu hình trang

- Đầu tiên chạy round-trip thực trên bản sao template: lưu JSON/HTML/CSS/page settings trước và sau khi mở/lưu không chỉnh sửa, rồi render với cùng dataset.
- So sánh nội dung có ý nghĩa: binding, bảng, nhóm, chi tiết con, tổng, chữ ký, header, style và trang; không chỉ so chuỗi HTML hoặc đếm node ngoài band.
- Chỉ sửa các mẫu chứng minh mất nội dung, ưu tiên cấu hình JSON riêng. Giữ template người dùng tùy chỉnh; không overwrite hàng loạt 35 mẫu.
- A3: bổ sung khả năng chọn và hiển thị kích thước A3 trong `frontend/src/pages/config/components/hotel/TemplateEditorModal.vue` nếu ca mở/lưu xác nhận thiếu hỗ trợ. Đây là shared file; duyệt riêng và hồi quy A4/A5/Letter/Legal, portrait/landscape.
- Kiểm tra hai template A3 của REVENUE_ARMY và REVENUE_BY_DEPARTURE_DATE trên canvas, preview, lưu/mở lại, PDF và XLSX; không coi fallback canvas tự nó chứng minh giá trị DB đã bị ghi thành A4.
- Nội dung như địa danh “Quy Nhơn” phải xác minh là nhãn cố định legacy hay thông tin chi nhánh; dùng binding hotel/cấu hình khi phù hợp. Giá trị cố định được giữ có chủ đích phải có tài liệu hardcoded.
- Sau khi xác minh hành vi, điều chỉnh hai test regex lỗi thời nếu cần; thêm kiểm tra round-trip thực cho trường hợp mất nội dung được tái hiện.
- Điều kiện qua đợt: lưu không chỉnh sửa không mất dữ liệu/binding/page settings; mở lại vẫn chỉnh được bằng Designer.

## 7. Đợt 3 — Sửa nghiệp vụ theo từng nhóm nhỏ

- Quy trình mỗi report: đọc đúng SQL/UI legacy và một mẫu gần nhất → khóa ca sai → sửa procedure/contract → cấu hình Designer → migration hẹp → đối soát SQL/API/UI/export.
- Các điểm dưới đây là mục tiêu xác minh; chỉ sửa sau khi loại trừ thiếu dữ liệu và runtime chưa cập nhật.

### 3A — TC04: 9 báo cáo doanh thu

- Mã: REVENUE_ARMY, REVENUE_BY_DEPARTURE_DATE, RECEPTION_REVENUE_ARMY, SUMMARY_SERVICE_INVOICES, DAILY_SUMMARY, TWO_PERIOD_REVENUE, SALESPERSON_REVENUE_SUMMARY, SALESPERSON_REVENUE_DETAIL, UNPAID_SERVICE_BILLS.
- Làm trước: UNPAID_SERVICE_BILLS — kiểm tra nhân tiền header khi join nhiều detail, INNER/LEFT JOIN, phòng gốc/phòng hiện tại; ca bill nhiều detail, chuyển phòng, hủy/điều chỉnh và 0/NULL.
- Tiếp theo: REVENUE_BY_DEPARTURE_DATE — xác minh và áp dụng giờ đầu/cuối, biên ngày và khoảng qua đêm theo procedure legacy.
- SALESPERSON_* — kiểm tra OOO trong phòng khả dụng, p_group_by, lọc market và quan hệ summary/detail. Chênh lệch công thức ARR giữa Web/Excel legacy là quyết định sản phẩm cần chốt, không tự thống nhất.
- SUMMARY_SERVICE_INVOICES và DAILY_SUMMARY — kiểm tra nhóm dịch vụ/cấu hình SP1610, bill xóa, thời điểm nghiệp vụ; tránh danh sách dòng doanh thu cố định cho mọi khách sạn.
- REVENUE_ARMY / RECEPTION_REVENUE_ARMY / TWO_PERIOD_REVENUE — kiểm tra filter, nhóm, subtotal/grand total, kỳ so sánh và biến thể chi nhánh; đi cùng kiểm tra hiệu năng đợt 1.

### 3B — TC06, TC08, TC10: 7 báo cáo khách/phòng

- Mã: INHOUSE_GUESTS, TRANSPORTATION, RETURNING_GUESTS, VIP_GUESTS, OOO_LOCK_HISTORY, OOS_LOCK_HISTORY, ROOM_RATE_STATISTICS.
- RETURNING_GUESTS — xác minh cột Revenue, khóa nhận diện khách và cách đếm lượt lưu trú; không ghép khách theo tên nếu thiếu mapping.
- INHOUSE_GUESTS / TRANSPORTATION / VIP_GUESTS — kiểm tra trạng thái ở, ngày đến/đi, nhiều khách/phòng, từng lượt đưa đón và lọc VIP bằng ca có dữ liệu thật đã che PII.
- OOO/OOS — kiểm tra khóa/mở khóa, thời gian overlap, lý do, người thao tác và sort; tham số legacy không có tác dụng phải được ghi nhận trước khi tái hiện hoặc đề xuất thay đổi.
- ROOM_RATE_STATISTICS — xác minh biến thể SQL đang tồn tại; chưa có sp_287 Army thì không kết luận khớp công thức Army từ bản Navy/DTX.

### 3C — TC01, TC02: 4 báo cáo công ty

- Mã: COMPANY_DEBT, PAID_COMPANY_DEBTS, COMPANY_OCCUPANCY, COMPANY_OCCUPANCY_DETAIL.
- Công nợ — kiểm tra số dư, giải trừ từng dòng, bộ phận, người thu và dữ liệu lookup Master; giữ chi tiết giải trừ trong cấu hình Designer/dataset riêng.
- Công suất — sau khi snapshot hợp lệ, kiểm tra nhóm theo ngày/thị trường/nguồn, bật chi tiết, khu vực, ăn sáng và doanh thu RM/EB; dùng số cột đã xác nhận từ ảnh, không lấy mô tả cũ mâu thuẫn làm chuẩn.
- Routing summary/detail bằng metadata hiện có; không làm thay đổi luồng Night Audit để bù thiếu snapshot.

### 3D — TC03: 9 báo cáo Housekeeping

- Mã: LAUNDRY_INVOICES, BREAKAGE_INVOICES, MINIBAR_INVOICES, LAUNDRY_INVOICES_BY_PRODUCT, BREAKAGE_INVOICES_BY_PRODUCT, MINIBAR_INVOICES_BY_PRODUCT, LAUNDRY_FREE_INVOICES, BREAKAGE_FREE_INVOICES, MINIBAR_FREE_INVOICES.
- Menu thiếu housekeeping: patch đúng definition đã xác minh, giữ nguyên quyền và vị trí menu khác; có thể làm trước khi đủ fixture.
- Khi đủ dữ liệu: đối chiếu bill/detail/sản phẩm, số lượng/đơn giá/tổng, miễn phí, cặp điều chỉnh, chuyển phòng và sort theo sp_125; kiểm tra quan hệ tổng giữa bản hóa đơn và bản sản phẩm trên cùng phạm vi lọc.
- Không thay cơ chế lọc toàn hệ thống để chữa riêng filter Housekeeping; ưu tiên metadata và procedure nhóm này.

### 3E — TC05, TC09: 3 báo cáo có phụ thuộc ngoài

- Mã: CANCELLED_BOOKINGS, CANCELLED_ROOMS, EXPECTED_ROOM_REVENUE_NIGHT_AUDIT.
- Báo cáo hủy — chờ đủ DBMaster/phụ thuộc để xác minh người hủy, ngày hủy, trạng thái booking/phòng, lý do và join; ca bị chặn vẫn ghi BLOCKED.
- Doanh thu dự kiến — xác minh non-RM, DayUse, dịch vụ dự kiến/đã post và tránh tính trùng; kiểm thử func_031 bằng đầu vào/đầu ra nếu không lấy được source, ghi rõ phần công thức còn chưa kiểm chứng.
- Không thay hàm mã hóa bằng công thức phỏng đoán hoặc xác nhận 100% khi nguồn còn bị chặn.

## 8. Đợt 4 — Panel trái, tương tác và giao diện

- Trước khi đổi UI, đọc lại hai tài liệu frontend design system bắt buộc. Giữ quy tắc ô bắt buộc theo AGENTS hiện hành; ghi quyết định riêng cho xung đột “không tô vàng” trong workbook.
- Với mỗi report, lập danh sách control legacy: label, kiểu, default, options/value, thứ tự, visible/enabled/required, phụ thuộc và tham số gửi. Bao gồm nút chạy/in/xuất, toggle nhóm, sort, template và chi tiết.
- Thu UI mới và cũ theo cùng case_id/parameters; lưu ảnh trước/sau, request và dữ liệu panel phải. Một ảnh mặc định không thay cho bằng chứng mọi trạng thái.
- Đo layout từ PDF/report model/REPX hoặc ảnh có tỷ lệ xác định khi được phép: khổ giấy, margin, vị trí, width/height, font, border, căn lề, nhóm/tổng/header/footer. Không tự điền thông số chưa đo của 29 report.
- Áp các thông số có thể biểu diễn bằng Designer; khác biệt framework/toolbar legacy được ghi rõ và chỉ thay shared UI sau khi có yêu cầu/duyệt cụ thể.
- SingleDatePicker: chỉ ghi lỗi nếu nhập 6 số làm emit/lưu ngày hoàn chỉnh sai; kiểm tra thêm blur, đủ 8 số và payload. Không sửa component dùng chung chỉ dựa trên chuỗi đang nhập dở.
- i18n 500 hoặc lỗi dùng chung khác: tách chẩn đoán/PR riêng nếu cần sửa; không ghép refactor toàn hệ thống vào thay đổi báo cáo.

## 9. Các điểm cần duyệt trước khi sửa shared file

- `ReportSpreadsheetExportService.php`: ảnh hưởng mọi report dùng đường HTML → XLSX; cần ca CSS khác ngữ cảnh, merged cells và template ngoài 32 mã.
- `ReportExportService.php`: ảnh hưởng PDF và các nhánh export dùng chung; cần ca PDF nhỏ/lớn, nhóm dài, trang ngang/dọc, không mất dòng.
- `TemplateEditorModal.vue`: ảnh hưởng tất cả template dùng Designer; cần round-trip block/group/detail con, page settings, mẫu ngoài phạm vi.
- `TemplateRendererService.php`: chỉ đụng khi JSON/adapter hiện tại không đáp ứng; ảnh hưởng render/in/export toàn hệ thống, cần kiểm tra aggregate, escape, grouping và detail-list.
- `ReportsPage.vue`, `reportPagination.js`, `ReportDefinitionController.php`: ảnh hưởng execute/render/export, routing và trạng thái report; kiểm tra report khác, multi-select, đổi tab/request cũ và phân quyền chi nhánh nếu thay đổi liên quan.
- `ReportDatasetEnricher.php`, lookup controller hoặc filter components: chỉ đề xuất khi cần đăng ký adapter/lookup mới; nêu dataset, component gọi và quyền dữ liệu bị ảnh hưởng.
- `PROJECT_MEMORY.md`, tài liệu mapping và tài liệu tổng hợp có người khác dùng: chuẩn bị nội dung cập nhật, xin duyệt trước khi sửa; không ghi kết luận chưa kiểm chứng.
- Mỗi lần xin duyệt phải kèm: file và diff dự kiến, lý do không giải quyết được bằng cấu hình riêng, tác động đến feature đang làm/report khác, test và rollback. Nếu không dự kiến ảnh hưởng, nêu rõ căn cứ.
- Với procedure/template riêng: kỳ vọng chỉ đổi report sở hữu; vẫn kiểm tra datasource/template/adapter đó có được report khác tham chiếu trước khi sửa.

## 10. Kiểm tra, triển khai và điều kiện hoàn tất

- SQL: cùng dữ liệu/tham số/cấu hình, khớp khóa dòng, alias, kiểu, số lượng, giá trị, nhóm, tổng và thứ tự; BOTH_EMPTY không đủ chứng minh công thức đúng.
- UI: đủ nút/filter legacy trong phạm vi đã chốt, default/phụ thuộc đúng; thao tác panel trái tạo đúng request và thay đổi panel phải tương ứng.
- Designer: JSON là nguồn layout, HTML đồng bộ; mở/lưu/mở lại không mất dữ liệu, layout vẫn chỉnh được.
- Export: preview/in/PDF/XLSX và format legacy cần dùng phải kiểm tra riêng; CSV/DOCX chỉ ghi đạt phần đã kiểm chứng, không mặc định coi giống preview.
- Hồi quy shared: chạy test liên quan và bộ template đại diện ngoài 32 mã, gồm TC12 khi dùng cùng exporter, cùng header hai tầng/detail-list và một template không phải báo cáo nếu component Designer được tái sử dụng.
- Lệnh phù hợp khi triển khai: `php artisan test --filter=<TestName>` trong backend; `node --test <test-file>` theo test frontend thực tế; `npm run build` trong frontend nếu đổi frontend. Chỉ kiểm tra routes khi thay API.
- Tạo migration hiệu chỉnh mới cho DB đã áp dụng migration cũ; không sửa lịch sử rồi cho rằng DB sẽ tự cập nhật. Mỗi migration chỉ tác động connection runner cung cấp, patch stable code và bảo vệ template tùy chỉnh.
- Rollback: lưu bản procedure và metadata/template trước thay đổi, có bước phục hồi đúng bản đó; MySQL DDL không được coi là rollback nguyên tử bằng transaction. Không dùng migrate:reset hoặc down xóa template người dùng.
- Thử migration và rollback trên sandbox trước; gửi diff, dữ liệu đối soát, ảnh và export để review. Chỉ triển khai DB vận hành sau khi phạm vi và môi trường được cho phép.
- Cập nhật tài liệu từng report và các mục Current Status / Recent Changes / Known Risks của PROJECT_MEMORY sau công việc thực tế, qua cổng duyệt shared file.
- Nghiệm thu từng report độc lập với trạng thái PASS / FAIL / BLOCKED / CONFLICT, kèm phiên bản và bằng chứng. Chỉ ghi hoàn thành toàn bộ khi 32 report đạt các điều kiện tương ứng; blocker bên ngoài được ghi rõ thay vì quy thành đã đạt.

## 11. Thứ tự bắt đầu đề xuất

- Bước 1: khóa baseline, rà migration và tái hiện bộ ca exporter trên môi trường cô lập.
- Bước 2: trình diff/impact cụ thể để duyệt tối ưu XLSX/PDF; đồng thời chuẩn bị đối soát UNPAID_SERVICE_BILLS và REVENUE_BY_DEPARTURE_DATE khi dữ liệu đã tương đương.
- Bước 3: xác nhận A3/round-trip thực; sửa cấu hình template riêng trước, mở rộng Designer sau khi được duyệt nếu cần.
- Bước 4: triển khai từng nhóm nghiệp vụ 3A–3E theo mức sẵn sàng dữ liệu; bổ sung UI/layout đúng các ca đang sửa.
- Bước 5: nghiệm thu từng nhóm, kiểm tra hồi quy các phần dùng chung, thử rollback rồi mới đề xuất áp dụng môi trường vận hành.
