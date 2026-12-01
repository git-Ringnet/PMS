# Prompt Gemini bổ sung lần 2 — Thu bằng chứng thực tế, kiểm tra nội dung từng artifact

## Nhiệm vụ

Bạn tiếp tục khảo sát chỉ đọc 32 báo cáo PMS để Codex kiểm tra tương đương giữa hệ thống cũ và mới. Bộ bằng chứng hiện tại đã có nhiều dữ liệu hữu ích, nhưng chưa đáp ứng điều kiện `VERIFIED_COMPLETE`.

Lần này phải bổ sung kết quả chạy thật còn thiếu. Không chỉ tăng số lượng file, thêm cột CSV, tạo JSON rỗng, sinh HTML placeholder hoặc gán PASS theo việc có binding. Cần phân biệt **tệp tồn tại**, **bằng chứng đầy đủ** và **báo cáo đã đúng**.

### 1. Đọc trước và giữ nguyên bộ bằng chứng hiện tại

- Workspace: `C:\Users\Nguyen Tho Thang\OneDrive\Desktop\PMS\PMS`.
- Đọc `AGENTS.md`, `.codex/PROJECT_MEMORY.md`, `.codex/docs/reports/report_creation_rules.md`.
- Đọc prompt gốc `docs/prompts/gemini_report_parity_tc_bc_lt_01_02_03_04_05_06_08_09_10.md` để giữ đầy đủ yêu cầu khảo sát ban đầu. Prompt này bổ sung điều kiện kiểm tra, không giảm phạm vi.
- Baseline hiện tại: `.codex/docs/reports/evidence/gemini_32_reports_20261130_110500/`.
- Codex đã kiểm lại **6.779 tệp trong manifest: không thiếu file, không sai SHA-256**. Đây chỉ chứng minh tính toàn vẹn của file, không chứng minh nội dung đủ để nghiệm thu.
- KHÔNG sửa/ghi đè baseline, FINAL_REPORT, các ma trận hoặc manifest hiện tại. Tạo thư mục mới `gemini_32_reports_addendum_v2_<YYYYMMDD_HHMMSS>/`, lưu hash của manifest baseline và tham chiếu artifact cũ còn hợp lệ.
- Không sửa mã nguồn, migration, database, dữ liệu vận hành, template thật, quyền tài khoản hoặc workbook. Không tự migrate/rebuild/import/backfill/Night Audit để làm kết quả khớp.
- Chỉ sử dụng account và quyền truy cập được cấp. SQL báo cáo phải chỉ đọc; không EXEC routine ghi dữ liệu nghiệp vụ. Sandbox chỉ được thay đổi nếu đã có chấp thuận rõ ràng, không suy ra quyền sửa từ quyền đọc.
- Không ghi credentials/token/cookie/dữ liệu nhận dạng khách vào repo. Bằng chứng chia sẻ phải ẩn danh nhất quán, giữ đúng amount/date/status/join. Raw nhạy cảm chỉ ở vùng private đã được cho phép.

### 2. Các thiếu sót Codex đã xác minh — phải xử lý từng mục

| ID | Kết quả kiểm tra độc lập | Yêu cầu bổ sung |
|---|---|---|
| GAP-01 | 221 thư mục case không có ảnh sau thao tác trong case hoặc mapping đủ để xác nhận ảnh của từng case | Chụp/mapping ảnh legacy và new đúng state, tham số và variant sau thao tác |
| GAP-02 | 13 `rendered.html` của OOO/OOS bằng 0 byte | Lấy HTML/DOM hoặc output viewer thực tế sau khi chạy; không tạo file rỗng |
| GAP-03 | Một số `rendered.html` chỉ có `<!-- Render not captured for non-render parameter variant -->` | Lấy render thực tế của các parameter variant; nếu chưa lấy được thì NOT_TESTED/BLOCKED |
| GAP-04 | 41 ca API lưu thiếu dòng; COMPANY_DEBT/C_ARMY_sall_a0 báo 574 nhưng lưu 200, C_ARMY_sunpaid_a0 báo 410 nhưng lưu 200 | Xuất toàn bộ rows và schema; bỏ giới hạn lấy mẫu ở công cụ thu thập |
| GAP-05 | 112 ca `new_sql_result.json` có row_count dương nhưng không lưu đủ rows | Chạy/lưu raw result của procedure mới, phân biệt với result sau adapter/API |
| GAP-06 | `ui_elements.csv` có 619 dòng, tất cả `system=NEW`; 580 dòng thiếu x/y/height, 566 dòng thiếu width | Đo legacy và new theo từng variant/phần tử; chưa đo được phải ghi trạng thái thiếu |
| GAP-07 | `formula_map.csv` có 469 PASS chỉ ghi `Bound via ...`; 664/665 dòng dùng `sql_file` phía NEW và `join_keys=Verified in sql_file` | Truy vết biểu thức/lineage legacy cụ thể sang SQL mới và binding; không PASS từ tên binding |
| GAP-08 | `cases_manifest.json` vẫn 225 ca cũ, còn Thu ngân TC12 và thiếu OOO/OOS, trong khi matrix chính là 221 ca | Đồng bộ membership và case key của mọi manifest/ma trận |
| GAP-09 | Acceptance ghi `visual_parity=PASS` cho 30 report nhưng chưa có số đo legacy và ảnh mọi trạng thái; 29 report chưa test round-trip Designer | Thu bằng chứng hoặc hạ trạng thái; không giữ PASS thiếu chứng cứ |
| GAP-10 | Kết luận XLSX “vòng lặp vô hạn” vẫn dựa timeout 25s | Cần reproducer/profile chứng minh nguyên nhân, hoặc ghi timeout có nguyên nhân chưa xác định |

Ví dụ phải kiểm tra lại: COMPANY_DEBT `C_ARMY_sall_a0`, `C_ARMY_sunpaid_a0`, `C_ARMY_spaid_a0` có output lần lượt 574/410/164 dòng nhưng HTML cùng một placeholder 63 byte. Đây không phải bằng chứng ba kết quả render giống nhau.

Không coi tạo thêm đủ tên file theo `case.artifacts` là đã đóng GAP. Validator phải đọc nội dung và kiểm tra sự phù hợp với case.

## 3. Phạm vi chính xác

Inventory chính phải đúng 32 report code sau; không chỉ đếm đủ 32 dòng:

- `TC_BC_LT_01` (2): COMPANY_DEBT, PAID_COMPANY_DEBTS.
- `TC_BC_LT_02` (2): COMPANY_OCCUPANCY, COMPANY_OCCUPANCY_DETAIL.
- `TC_BC_LT_03` (9): LAUNDRY_INVOICES, BREAKAGE_INVOICES, MINIBAR_INVOICES, LAUNDRY_INVOICES_BY_PRODUCT, BREAKAGE_INVOICES_BY_PRODUCT, MINIBAR_INVOICES_BY_PRODUCT, LAUNDRY_FREE_INVOICES, BREAKAGE_FREE_INVOICES, MINIBAR_FREE_INVOICES.
- `TC_BC_LT_04` (9): REVENUE_ARMY, REVENUE_BY_DEPARTURE_DATE, RECEPTION_REVENUE_ARMY, SUMMARY_SERVICE_INVOICES, DAILY_SUMMARY, TWO_PERIOD_REVENUE, SALESPERSON_REVENUE_SUMMARY, SALESPERSON_REVENUE_DETAIL, UNPAID_SERVICE_BILLS.
- `TC_BC_LT_05` (2): CANCELLED_BOOKINGS, CANCELLED_ROOMS.
- `TC_BC_LT_06` (4): INHOUSE_GUESTS, TRANSPORTATION, RETURNING_GUESTS, VIP_GUESTS.
- `TC_BC_LT_08` (2): OOO_LOCK_HISTORY, OOS_LOCK_HISTORY.
- `TC_BC_LT_09` (1): EXPECTED_ROOM_REVENUE_NIGHT_AUDIT.
- `TC_BC_LT_10` (1): ROOM_RATE_STATISTICS.

RECEPTION_CASHIER_SHIFT và DEPOSITS_SUMMARY thuộc phụ lục ngoài phạm vi TC12. Không đưa vào denominator của 32 report. Prompt gốc đã quy định đúng OOO/OOS ở TC08; không tiếp tục gọi đây là xung đột giữa prompt và checklist.

221 ca hiện có là điểm xuất phát, không phải trần số ca và không tự chứng minh đã phủ hết mọi tổ hợp. Bổ sung case còn thiếu khi kiểm kê control/variant yêu cầu.

## 4. Khóa bối cảnh và phân biệt source với runtime

- Mỗi case ghi URL/module/chi nhánh, database legacy/new thật, system date, timezone, thời điểm capture, report code, template code/version/hash và build đang chạy.
- Đối chiếu migration runtime bằng bảng migrations và definition/hash procedure thật; không suy ra đã/chưa chạy chỉ từ `git status` hoặc việc file tồn tại.
- Kiểm lại số lượng migration 27/11: Codex đếm hiện có 14 file `2026_11_27_*.php`, không phải 13. Liệt kê chính xác tên, hash và trạng thái theo từng DB, không dùng một khoảng tên mơ hồ.
- Nếu new runtime đang dùng DB procedure/build cũ còn source có thay đổi chưa triển khai, gắn finding `RUNTIME_VERSION_GAP`. Không gán lỗi runtime cũ cho source mới khi chưa đối chiếu expression/hash.
- Không tự deploy để kiểm tra. Đưa phần cần triển khai sandbox vào blocker/handoff để người dùng quyết định.
- Bộ dữ liệu phải tương ứng cùng chi nhánh, kỳ và ngày nghiệp vụ. Legacy web HKT1 và SSMS local có thể khác dataset; phải chứng minh mapping trước khi so chéo.

## 5. Panel trái: thao tác thật và ảnh panel phải theo từng case

1. Kiểm kê mọi control legacy: label, loại, giá trị mặc định/raw value, options, required, trạng thái enable/disable/hidden, tooltip, nút clear/tất cả và sự phụ thuộc.
2. Lập danh sách tổ hợp hợp lệ của toggle/enum thay đổi query/layout. Ghi denominator dự kiến, đã chạy, chưa chạy và lý do. Không coi việc bật từng toggle riêng là đã kiểm tra mọi tổ hợp.
3. Chạy trên trình duyệt legacy và new; ghi thứ tự click, trước/sau state và thao tác thực thi. API chạy thành công không thay cho việc UI đã nhận control đúng.
4. Mỗi case phải có ảnh sau thao tác và sau khi loading hoàn tất ở cả hai hệ thống. Ảnh phải nhìn rõ điều kiện đã chọn và output tương ứng. Dropdown/tooltip/validation cần ảnh riêng khi đang kiểm tra hành vi đó.
5. Mỗi variant nhiều trang có trang đầu, trang giữa, trang cuối và tổng cuối. Chỉ chụp panel ban đầu không đủ để chứng minh data/group/layout sau toggle.
6. Capture network thực tế đã lọc secrets, gắn capture ID/timestamp/request parameters với ảnh và rendered output.
7. Nếu ảnh được lưu ở nơi khác, `case.json` phải trỏ đúng file/hash/capture ID; validator đọc mapping này. Không bắt buộc sao chép ảnh chỉ để đúng tên thư mục.
8. Không tái sử dụng ảnh baseline cho mọi case. Hai ảnh/HTML có thể giống nhau hợp lệ khi output thực sự giống; phải có dữ liệu/state/capture chứng minh, không suy ra từ file hash giống nhau.
9. Control có tác dụng nhưng dataset không chứa tình huống phân biệt phải ghi INSUFFICIENT_DATA, không PASS vì hai bên rỗng hoặc vì row count không đổi.

`case.json` cần có: report/TC/case ID, variant, bối cảnh, preconditions, steps, before/after controls, request ID, parameters hai bên, template/hash, nguồn dataset, ảnh, render, export, expected/actual, trạng thái từng tiêu chí và blockers.

## 6. Thu dữ liệu đầy đủ và so từng ô

Với mỗi case:

- Chạy/lưu raw result từ routine legacy, raw result từ routine mới, dataset sau adapter/API và HTML/DOM được viewer sử dụng. Ghi riêng từng tầng; không đặt tên output adapter là raw SQL.
- Lưu đầy đủ rows, columns/type/nullable, decimal scale, NULL/empty/0, thứ tự và duplicates. Không TOP/LIMIT/take/slice 200 ở script thu thập.
- Key tên `rows_sample_masked` không tự chứng minh dữ liệu thiếu hay đủ: validator phải so độ dài rows thực lưu với row_count và kiểm truncation. Các ca đã đủ số dòng có thể tái sử dụng nếu chứng minh provenance/version còn hợp lệ.
- Nếu API/procedure tự truncated, đánh dấu giới hạn thực tế và lấy bộ nguồn đọc đủ để đối chiếu; không tự sửa cấu hình production. Không PASS tổng toàn bộ khi chỉ có mẫu đầu.
- Raw procedure cần câu EXEC/CALL và tham số thực sự đã chạy. `requests_legacy.sql=""` hoặc `source="via_laravel_execute_raw_or_adapter"` không chứng minh đã chạy một raw query cụ thể.
- Nếu routine bị DBMaster/permission/encryption chặn, lưu lỗi thật và BLOCKED. Không tạo result `rows=[]` rồi coi là ca rỗng đã chạy.
- Với mỗi raw result thành công: `len(rows) == row_count`; nếu nhiều result sets thì lưu riêng index/schema/count và set được report dùng.
- Dùng business key có chứng cứ, so multiset và từng cell, missing/extra/duplicates, sort/group/subtotal/grand total; giữ decimal chính xác. Không dùng DISTINCT hoặc dung sai tiền tùy ý để làm khớp.
- `comparison.json` phải chứa số ô đã so, chênh lệch từng cột/tổng và đường dẫn nguồn. `row_diff=0` chỉ được PASS ở tiêu chí row count, không tự thành `row_value_parity=PASS`.

Tách lỗi dataset khỏi lỗi code:

- SP6000/housekeeping_service_bills rỗng, snapshot Night Audit thiếu và Navy snapshot không đủ phải giữ BLOCKED_DATASET cho phần số liệu chưa thể đối chiếu.
- Không tự import/backfill/chạy Night Audit. Chuẩn bị read-only source extract đầy đủ theo relational closure và mapping đã xác minh để có thể dựng cặp đối ứng sau khi được phép.
- Không chuyển số 0 thành NULL, đổi join hoặc chia tiền theo tỷ lệ chỉ để bù dữ liệu parity thiếu. Mọi đề xuất công thức phải dựa trên source legacy đúng biến thể.

## 7. Thay bảng binding bằng truy vết công thức có căn cứ

Cho từng output field, group subtotal, grand total và nhánh mode:

- `legacy_db/schema/object`, file/hash và đoạn SQL/line range chính xác; bảng/cột nguồn và join keys thực tế.
- Filter ngày/status/ownership/config, kiểu số/scale, NULL và rounding thật.
- Biểu thức output legacy → biểu thức/alias procedure mới → adapter nếu có → binding template.
- Case có dữ liệu đủ phân biệt và giá trị expected/actual.

Không dùng các câu sau thay bằng chứng công thức:

- `Verified in sql_file`.
- `Bound via {{row.X}}`.
- `COALESCE(...,0) / NULLIF(...,0)` không chỉ ra cột và nhánh.
- Chỉ dẫn đến `/sql/new/` trong khi cột yêu cầu nguồn legacy.

Với field text, cần lineage/biểu thức lấy text, không nhất thiết phép tính số. Với binding hợp lệ chỉ có thể PASS tiêu chí binding; kiểm chứng công thức/giá trị vẫn là NOT_TESTED/BLOCKED cho tới khi có bằng chứng tương ứng.

469 dòng PASS hiện chỉ mô tả binding phải được xét lại. Không đổi đồng loạt thành PASS hoặc FAIL; dùng trạng thái đúng theo evidence từng dòng.

DBMaster thiếu và func_031 encrypted: tìm source/truy cập hợp lệ trong quyền được cấp; nếu chưa có thì giữ blocker. Black-box chỉ chứng minh tập input/output đã kiểm tra, không chứng minh toàn bộ công thức mã hóa.

## 8. Layout: phải có hai phía và phép đo thật

- Bổ sung `system=LEGACY` và `system=NEW` cho từng variant, nối bằng stable element ID/mapping ID.
- Đo paper size/orientation/margins, bands, logo/title/metadata, bảng/cột/header nhiều tầng, group/detail/footer/total, spacing, font, màu, border, padding, wrap và page breaks.
- Có x/y/width/height và unit/phương pháp đo thật khi thuộc tính áp dụng. Với phần tử flow có thể dùng tọa độ tương đối/cell bounds, nhưng phải nói rõ reference frame và scale.
- Không tự điền Arial/Roboto, 9px, màu hoặc kích thước mặc định cho mọi phần tử. Lấy từ DOM computed style, report model/REPX/PDF hoặc đánh dấu ESTIMATED/NOT_MEASURED nếu chỉ ước lượng từ ảnh.
- Khi không lấy được thuộc tính, để NULL kèm lý do và tiêu chí chưa đạt; không tạo số giả để làm validator xanh.
- `visual_parity=PASS` phải có cặp ảnh cùng viewport/zoom, dữ liệu/variant/trang tương ứng và diff theo phần tử. Chưa có legacy measurements thì không tự PASS do new template có style.
- Mapping sang Design JSON path/block/group/customRows/style/binding và page settings. HTML phải là output compiler tương ứng, không thay bằng hardcoded report HTML.
- Round-trip Designer thực hiện offline hoặc trên bản sao sandbox đã được phép; không lưu template thật. Nếu chỉ thấy rủi ro từ code thì ghi STATIC_RISK, không ghi đã tái hiện mất dữ liệu sau lưu.
- Các xung đột Design System/legacy (như nền vàng required) ghi CONFLICT riêng; không tự sửa chuẩn hoặc biến thành lỗi code đã được chốt.

## 9. Render và export phải là output thực tế

- Lưu response HTML/DOM thật sau mỗi variant. Viewer canvas/PDF-only không có HTML report thì lưu định dạng output gốc + viewer state + ảnh và ghi HTML_NOT_APPLICABLE có chứng cứ; không tạo file HTML rỗng để đủ danh sách.
- Không chấp nhận comment `Render not captured...` là rendered output.
- Thu export legacy/new theo mọi biến thể layout cần so; PDF/XLSX mở được, có trang cuối/tổng cuối. HTTP 200 chưa chứng minh nội dung đúng.
- Bảng Excel phải kiểm cell values/types/number format/leading zeros/merges/styles/width/height/logo và tổng tính bằng công thức; không chỉ đếm số ô numeric.
- Dataset rỗng có thể kiểm một phần khung layout, không PASS tính đúng số liệu/nhóm/tổng của ca có dữ liệu.
- Gắn từng export với case/variant/report/branch/template/source hashes, và phạm vi dữ liệu. Không lấy file của ca khác làm kết quả mặc định.

## 10. Xác minh lại chẩn đoán XLSX/PDF

### XLSX

- Codex đã replay `COMPANY_DEBT/C_ARMY_10day_export/rendered.html` (56.064 byte), cấu hình SQLite memory để không truy cập DB vận hành, giới hạn PHP 8 giây. Tác vụ vượt thời gian tại `ReportSpreadsheetExportService.php:830`, đoạn áp CSS. Đây xác nhận xử lý chậm ở lần replay, chưa chứng minh root cause là vòng lặp occupiedCells.
- Không tiếp tục khẳng định “infinite loop” chỉ từ TIMEOUT_25S.
- Thu đúng HTML/template/CSS/page settings gây timeout, script tái hiện độc lập DB, PHP/library version, duration và peak memory; chạy có giới hạn hữu hạn.
- Nếu xác định loop, phải chứng minh trạng thái lặp không tiến: logicalColumn, mapped column, tableStart/tableEnd/gridCount, occupiedCells và stack/probe. `gridColumnStartForWidths` có `+1`; mô tả clamp phải tính đúng biểu thức đó.
- Nếu là độ phức tạp áp CSS hoặc bottleneck khác, cung cấp profile/call counts hoặc stage timing, đổi kết luận theo chứng cứ.
- Không sửa file exporter dùng chung. Có thể viết harness/probe riêng trong thư mục bằng chứng, không lưu dữ liệu nhạy cảm.

### PDF

- Phân biệt timeout client 25 giây, lỗi server, OOM và export hoàn tất chậm. Thử timeout hữu hạn dài hơn khi phù hợp, ghi tổng thời gian và output thực tế.
- Không đổi ngưỡng SLA của sản phẩm; nếu chưa có SLA thì phân loại vấn đề hiệu năng riêng với nội dung báo cáo sai.

## 11. Đồng bộ manifest và làm validator kiểm nội dung

Tạo bộ manifest mới từ danh sách case chuẩn duy nhất. Ít nhất:

- `cases_manifest.json`, `interaction_matrix.csv`, thư mục case và acceptance phải cùng tập `(report_code, case_id, branch, variant_id)`.
- Không còn 17 ca TC12 trong manifest chính; các ca OOO/OOS phải có mặt. Nếu thêm ca mới, cập nhật mọi denominator tương ứng.
- Kiểm JSON/CSV parse được chỉ là bước đầu; tiếp tục kiểm file không rỗng, không placeholder, source context, row counts, schema, dữ liệu full, ảnh sau thao tác và links/hash.
- Required artifact phụ thuộc trạng thái. BLOCKED phải có lỗi/provenance thật; không bắt agent tạo dữ liệu giả để đủ bộ file thành công.
- Mọi PASS phải trỏ đến evidence đúng tiêu chí. Dòng có binding không tự PASS formula; bằng row count không tự PASS cells; ảnh initial không tự PASS all interactions.
- Kiểm các file hash giống nhau giữa ca: cho phép khi có chứng cứ output thực sự giống, báo lỗi khi cùng placeholder hoặc file không thể hiện state của case.
- Kiểm ảnh mở được, không phải loading/error bị gọi là kết quả; kiểm PDF/XLSX mở được; kiểm HTML có output phù hợp với report/case.
- Đối chiếu artifacts với request/capture ID, parameters, template version, dataset count và timing. Không chỉ kiểm `Path.exists()`.

Validator phải sinh `content_validation.json` và `content_validation.md` với từng rule, số kiểm tra, số đạt/thiếu/không áp dụng, ví dụ đường dẫn lỗi và lý do. Các thiếu sót chưa giải quyết phải hiện ở kết luận, không bị ẩn sau “0 artifact missing”.

## 12. Bàn giao và cách kết luận

Thư mục addendum mới cần có:

```text
baseline_reference.json
corrections_to_previous_report.md
environment_manifest.json
report_inventory.csv
controls.csv
interaction_matrix.csv
cases_manifest.json
formula_map.csv
ui_elements.csv
designer_mapping.csv
acceptance_matrix.csv
differences.csv
coverage_summary.json
content_validation.json
content_validation.md
blockers.md
implementation_handoff.md
FINAL_REPORT.md
manifest.sha256
scripts/
reports/<CODE>/cases/<CASE_ID>/...
```

Có thể tham chiếu file baseline đã xác minh thay vì copy; mọi tham chiếu phải resolve được và có hash.

Kết luận riêng hai tầng:

1. **Độ đầy đủ gói:** COMPLETE_EVIDENCE chỉ khi đáp ứng các tiêu chí thu thập áp dụng; INCOMPLETE_EVIDENCE nếu còn thiếu; CLOSED_WITH_EXTERNAL_BLOCKERS khi đã ghi rõ blocker khách quan và giới hạn, không được gọi là kiểm chứng đầy đủ.
2. **Tính đúng report:** PASS/FAIL/BLOCKED/NOT_TESTED/CONFLICT/N/A theo từng chiều, rồi tổng hợp report; không đánh đồng “khảo sát xong” với “báo cáo đúng”.

FINAL_REPORT phải nêu số case/variant/control/element/formula/export dự kiến, đã có bằng chứng và còn thiếu; ví dụ lỗi có expected/actual; danh sách có thể giao Codex sửa ngay và phần chưa đủ căn cứ.

Không tuyên bố hoàn thành 100% khi vẫn thiếu raw data, ảnh sau thao tác, phép đo legacy, công thức, nguồn SQL hoặc runtime đúng phiên bản. Không tự hạ số ca cần kiểm tra để làm tỷ lệ đạt.

Tiếp tục thu phần có thể làm khi một report bị chặn; kết thúc với danh sách blocker chính xác thay vì sinh artifact giả. Thông báo cuối ngắn gọn gồm đường dẫn gói mới, kết quả content validation, coverage thật và blocker còn lại.
