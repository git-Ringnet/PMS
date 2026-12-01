# Sửa báo cáo cô lập — 30/11/2026

- Trạng thái: đã sửa mã và kiểm thử phần dưới; chưa triển khai bốn migration lên DB chi nhánh vận hành, chưa nghiệm thu 32/32 báo cáo.
- Căn cứ: `report_creation_rules.md`, kế hoạch `docs/plans/report_parity_fix_plan_2026_11_30.md`, SQL gốc trong evidence Gemini baseline và đối soát v2. Không dùng nhãn PASS/FAIL của Gemini thay cho xác minh nguyên nhân.
- User đã duyệt exporter XLSX, bổ sung A3 và cập nhật memory/mapping; sau đó duyệt thêm ReportExportService/PDF và chỉ timeout export trong ReportsPage. Không sửa controller, routes, HTTP client chung, renderer hoặc compiler Designer.

## Thay đổi đã thực hiện

- `backend/app/Services/Reports/ReportSpreadsheetExportService.php`: cache style theo từng DOM node, phân biệt inline/no-inline; cache selector, class và vị trí phần tử; reset mọi cache theo lần build. Áp style qua một mảng thay cho nhiều setter. Chỉ tái sử dụng Xf cho ô đơn khi khớp cả style cũ và toàn bộ thay đổi mới; không tái sử dụng nhầm viền vùng merge hoặc format số.
- `frontend/src/pages/config/components/hotel/TemplateEditorModal.vue`: thêm A3 297×420 mm và option A3. Không đổi khổ mặc định, normalizer, compiler, band hoặc dữ liệu template đã lưu.
- `backend/app/Services/Reports/ReportExportService.php` và helper mới `ReportPdfTableChunker.php`: thay chia bảng bằng regex sang DOM cho report lớn; giữ thứ tự hàng, nhiều tbody, caption/colgroup, thead lặp và tfoot chỉ một lần; tránh cắt qua rowspan, xử lý table lồng riêng. HTML không cần chia được trả nguyên chuỗi. Giới hạn thời gian riêng cho PDF lớn là 120 giây; giữ thiết lập khổ giấy và không cắt dữ liệu.
- `frontend/src/pages/reports/ReportsPage.vue`: chỉ đặt timeout 120,000 ms cho POST xuất báo cáo. HTTP client chung vẫn 15,000 ms; không đổi request execute/render, Booking, Checkout hoặc API contract. Đây là thời gian chờ vận hành, không phải cam kết xuất trong 120 giây trên mọi proxy/server.
- Migration `2026_11_30_160000_restore_housekeeping_report_menu_locations.php`: thêm `housekeeping` cho chín report TC03 nếu thiếu; giữ location khác, quyền, trạng thái, bộ lọc và thứ tự. Không tự bật report đang tắt. JSON không hợp lệ gây lỗi và rollback batch thay vì ghi đè.
- Migration `2026_11_30_161000_restore_returning_guests_revenue.php`: bổ sung `Revenue` theo `sp_291` của Army/Navy/DTX, SUM Amount với Edit=0; RM dùng RentalRoomId1, dịch vụ khác dùng RentalRoomId2. Giữ số âm và không giới hạn doanh thu theo kỳ chọn khách. Thêm field metadata nếu thiếu; không thêm cột hiển thị khi chưa có bằng chứng layout. Bỏ điều kiện loại riêng một chuỗi passport đã mask có trong bản source 106000; không thêm ngoại lệ fixture vào nghiệp vụ.
- Migration `2026_11_30_162000_align_housekeeping_invoice_sort_direction.php`: ba báo cáo hóa đơn HK thường giữ ASC→giảm dần, DESC→tăng dần như sp_125 ở cả ba DB legacy. Chỉ đổi sáu hướng sort so với SQL nền 2026_11_23_170000; không đổi Free/sản phẩm, input hoặc alias.
- Migration `2026_11_30_163000_align_unpaid_service_bill_legacy_joins.php`: INNER JOIN detail và hotel_services, nối phòng chỉ bằng RentalRoomId2 như sp_046. Không OR owner cũ làm nhân dòng sau chuyển phòng; không đưa bill thiếu detail/danh mục vào report.

## Giới hạn và tác động

- Bốn migration dùng connection hiện hành, không duyệt danh sách chi nhánh và không hardcode alias DB vận hành. Script kiểm thử có tham số source connection chỉ để đọc cấu trúc.
- SQL nền Returning/Unpaid lấy từ source 106000 hiện có; đây là phiên bản report-specific cần đối soát với routine thực tế của DB đích trước rollout, không giả định 14 migration Nov27 đã chạy.
- Không thay bảng, FK, model, khóa legacy, dữ liệu Booking/bill/payment hoặc importer. Tài liệu mapping chỉ bổ sung quy tắc đọc đã xác minh.
- Template/Designer JSON và HTML không cần sửa ở bốn migration này; layout tiếp tục đi qua template hiện có. Không hardcode HTML mới trong Vue/controller.
- sp_046 gốc thực sự SUM tiền header sau khi join detail ở cả Army/Navy/DTX; hiện tượng lặp tiền header không được tự sửa bằng phân bổ lại. TotalAmount0=0 vẫn là 0; lỗi fixture/import xử lý riêng.
- Việc dùng chung datasource/template/procedure trên DB đích phải được kiểm tra trước rollout; các test giả lập không chứng minh tenant không có cấu hình tùy chỉnh.
- Cache XLSX ảnh hưởng đường HTML→XLSX dùng chung; PDF dùng helper riêng. Không đổi nhánh CSV/DOCX; chỉ thời gian chờ export phía client được tăng. Có kiểm tra style theo ancestor/id/position/inline/important, merge/rowspan, numeric mode và tái sử dụng service qua hai workbook.

## Kiểm thử đã đạt

- Backend: 25 test / 161 assertions trên tám file: ReportExportServiceTest, TcBcLt04ExportCompatibilityTest và sáu test mới trong `backend/tests/Unit/Reports/`: HousekeepingReportMenuIsolationTest, ReturningGuestsRevenueIsolationTest, HousekeepingInvoiceLegacySortTest, UnpaidServiceBillJoinIsolationTest, ReportSpreadsheetStyleIsolationTest, ReportPdfTableChunkerTest. Kiểm tra PDF gồm HTML >1 MB, đầy đủ/thứ tự 400 hàng, nhiều tbody, header/footer, rowspan và trường hợp nhỏ trả nguyên HTML.
- Các test SQL trên SQLite chạy biểu thức SELECT/sort thực của procedure với adapter hàm scalar; không coi chúng là xác minh cú pháp MySQL. Phần MySQL được kiểm tra riêng bên dưới.
- `backend/scripts/verify_report_parity_repairs_mysql.php`: 37 kiểm tra MySQL đạt trên DB mới `pms_codex_reports_20261130_175608_c83482`, chỉ có dữ liệu giả lập. Bốn migration tạo routine và chạy lại thành công; hai chế độ khách quay lại đúng doanh thu; bill chuyển phòng không nhân dòng; chín menu và metadata TC12 ngoài phạm vi được kiểm tra; 18 tổ hợp sort HK có dữ liệu đều đúng.
- Script chỉ đọc cấu trúc ba bảng HK/payment của source, không sao chép dữ liệu khách/bill/payment. Không chạy migration trên source. Giữ hai DB sandbox của lượt kiểm thử để review, không tự xóa DB.
- Kết quả MySQL: `docs/patches/mysql_scoped_repairs_20261130.json`. Source connection không phải read-only session cưỡng chế: lệnh CREATE DATABASE tạo DB mới trên cùng server; business tables của source không bị ghi.
- Preflight HKT1 chỉ đọc: `docs/patches/runtime_scope_preflight_20261130.json`; năm procedure chỉ được report tương ứng tham chiếu, 0/14 migration scoped Nov27 đã ghi nhận áp dụng. Chưa kiểm tra điều này cho mọi chi nhánh.
- `npm run build` trong frontend đạt. Bốn file test Designer hiện 13/15 đạt; hai lỗi source-regex đã tồn tại trước thay đổi A3: selected-detail-cell outline và paperSizes ở viewer. Không sửa hai lỗi này trong phạm vi đã duyệt.

## Đo XLSX và bằng chứng

- Đối chiếu workbook trước/sau bằng script `docs/patches/verify_report_export_candidate.php`: dựng baseline từ diff đã review, dùng SQLite memory, không truy cập DB chi nhánh. So giá trị/kiểu/style từng ô, merge, width/height, paper, orientation, margins và print area.
- Ca OOO Navy 709 ô đối chiếu sau các cache cuối: baseline 16,290.65 ms, bản sửa 171.41 ms + writer 21.31 ms; giá trị/kiểu/style/merge/geometry/page đều khớp, file XLSX hợp lệ. Kết quả tại `docs/patches/export_style_equivalence_20261130.jsonl`; chưa gồm HTTP.
- Ca công nợ Army lớn có 2,657 hàng HTML / 13,336 td / 26,351 ô worksheet. Baseline bị dừng sau nhiều phút; lần giới hạn 15 giây ở bản sửa bước đầu dừng tại elementPosition. Đây là điểm nghẽn quét sibling cho nth-child, không phải bằng chứng vòng occupiedCells vô hạn.
- Đã bổ sung index vị trí sibling, cache selector/class và tái sử dụng style ô đơn có cùng trạng thái đầu vào. Giữ nguyên vòng occupiedCells.
- Kết quả chạy đủ các ca lớn và ghi XLSX được lưu tại `docs/patches/export_performance_full_cases_20261130.jsonl`; ca chỉ chạy bản sửa có `equivalent=null`, không được diễn giải là đã so baseline đầy đủ.
- Năm ca lớn đều ghi XLSX ZIP hợp lệ: COMPANY_DEBT 26,351 ô 15,795.09 + 568.65 ms; TWO_PERIOD_REVENUE 9,916 ô 3,829.49 + 321.56 ms; REVENUE_ARMY 2,587 ô 1,582.76 + 65.67 ms; OOO_LOCK_HISTORY 2,487 ô 729.70 + 63.90 ms; RECEPTION_REVENUE_ARMY 19,224 ô 6,042.54 + 1,306.12 ms. Hai số lần lượt là build + writer; không gồm thời gian snapshot kiểm tra hoặc HTTP.
- `docs/patches/export_performance_results_20261130.jsonl` là lượt baseline lớn bị dừng, chỉ có hai ca nhỏ; không dùng làm bằng chứng bốn ca lớn đã hoàn tất.
- Diff exporter và A3 ở `docs/patches/`; diff exporter chỉ phần thay đổi của đợt này, giữ các sửa trước đó trong working tree.

## API và đường chạy

- Không thêm/sửa API: `POST /api/report-definitions/{reportDefinition}/execute`, `/render`, `/exports` tiếp tục đi qua ReportDefinitionController, Sanctum và branch middleware.
- Menu/filter lấy metadata; executor gọi rpt_* ở chi nhánh đang chọn; dataset/binding đi qua renderer và template hiện có.
- Revenue mới là output số trong rows/field_schema; không thêm xử lý HTML vào API hoặc làm thay đổi filter trong frontend.

## PDF lớn và thời gian chờ

- RECEPTION_REVENUE_ARMY/C_NAVY_range, HTML 2,564,165 bytes: splitter regex cũ trả nguyên HTML do `PREG_BACKTRACK_LIMIT_ERROR`, limit 1,000,000; không thực sự chia bảng như kỳ vọng.
- Helper DOM giữ nguyên hash nội dung 1,747 hàng tbody/tfoot (gồm cả hàng trình bày/tổng, không đồng nhất với số record SQL), chia 2 thành 13 bảng, thead 2→13. Không tăng giới hạn PCRE toàn hệ thống.
- Prototype đã render PDF 633,531 bytes ở A4 landscape trong 45,985.58 ms, đỉnh 600 MB. Kiểm tra actual service sau tích hợp được lưu tại `docs/patches/pdf_large_case_20261130.json`; script tái lập `verify_report_pdf_export.php` dùng evidence đã mask và SQLite memory.
- Actual service sau tích hợp đạt PDF 633,531 bytes trong 43,129.77 ms, đỉnh 600 MB, bảo toàn hash toàn bộ 1,747 hàng tbody/tfoot. Frontend build sau thay timeout cũng đạt; bộ backend cuối cùng 25/25 test, 161 assertions.
- Báo cáo lớn vẫn tốn thời gian/bộ nhớ; request export riêng chờ 120 giây thay cho default 15 giây. Chưa nghiệm thu browser/proxy hay hình học toàn bộ trang PDF với legacy; không ghi PASS parity hoặc dưới 25 giây từ kiểm tra này.

## Chưa hoàn tất và bước tiếp theo

- Chưa chốt parity 32/32: cần dataset đồng nhất, Master DB, đối soát func_031 và bổ sung UI/layout đúng case thay vì tham chiếu ảnh/request khác tham số.
- Đã xử lý nguyên nhân splitter bỏ qua HTML lớn và render được ca PDF trước đó OOM; round-trip Designer và i18n chưa sửa. Các file chung ngoài phạm vi đã duyệt cần phân tích và trình diff/impact riêng.
- REVENUE_BY_DEPARTURE_DATE còn thiếu áp giờ trong source 106000. SQL legacy phân biệt biến thể template và Departure/DepartureBK/CheckoutTime; chưa vá bằng giờ booking dự kiến để tránh sai nghiệp vụ.
- Chưa nghiệm thu Returning/Unpaid toàn bộ điều kiện lịch sử và grouping của legacy; các bản sửa trên chỉ xác minh những phần đã nêu.
- Trước rollout: kiểm tra schema và tham chiếu thực tế của DB đích, backup SHOW CREATE PROCEDURE + datasource/definition/template/pivot, review bốn migration với lịch sử Nov27, thử lại đúng dataset và UI, rồi mới áp connection được giao.
- down không xóa template/field/menu của người dùng. Rollback dùng bản sao procedure/metadata trước triển khai; MySQL DDL không được coi là transaction nguyên tử. Không dùng migrate:reset hoặc tự rollback hàng loạt.
- Giữ quy tắc required theo AGENTS hiện hành; xung đột workbook về màu vàng chưa được tự quyết.
