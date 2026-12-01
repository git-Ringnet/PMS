# Prompt bổ sung cho Gemini — Hoàn thiện gói đối chiếu 32 báo cáo

## Bối cảnh và nhiệm vụ

Codex đã đọc gói `.codex/docs/reports/evidence/gemini_32_reports_20261130_110500/` và kiểm tra độc lập:

- Cả 4.181 tệp trong `manifest.sha256` đều tồn tại và đúng hash. Gói bằng chứng gốc có thể dùng làm baseline, không cần thu lại những phần vẫn hợp lệ.
- Tuy nhiên inventory, acceptance, controls và interaction matrix đã thay `OOO_LOCK_HISTORY`/`OOS_LOCK_HISTORY` bằng `RECEPTION_CASHIER_SHIFT`/`DEPOSITS_SUMMARY`. Prompt gốc thực sự ghi TC_BC_LT_08 là OOO/OOS; không có xung đột đánh số trong prompt gốc. Phần giải thích ngược lại trong FINAL_REPORT/handoff cần được đính chính.
- Có 225 thư mục ca, không thư mục nào có `case.json` hoặc ảnh kết quả sau thao tác. Trong `reports/` chỉ có 29 ảnh legacy và 32 ảnh mới, chủ yếu trạng thái ban đầu. Ảnh follow-up ở nơi khác chưa thay thế được bằng chứng từng tổ hợp nếu không có mapping case/state cụ thể.
- `ui_elements.csv` chỉ có 12 nhận xét chung, thiếu bảng đo từng phần tử của từng variant. `formula_map.csv` có 32 dòng tổng hợp, chưa truy vết từng cột/tổng/nhánh công thức.
- `sql_diff_summary.csv` chỉ so số dòng. “Khớp số dòng” chưa phải “SQL khớp 100%”. Ví dụ `new_execute.json` của COMPANY_DEBT/C_ARMY_10day_export chứa `rows_sample_masked` và metadata, không phải toàn bộ dataset/rendered HTML được nhắc đến trong render meta.
- `export_verification.csv` có 134 lượt new và 2 lượt legacy, chưa đủ đối chiếu output legacy/new cho mọi variant.

Hãy bổ sung bằng chứng còn thiếu, đính chính kết luận và hoàn thiện tính tái lập. Không sửa code ứng dụng, metadata/template thật, migration, workbook hay dữ liệu DB vận hành. Không sửa hoặc ghi đè gói gốc và manifest cũ.

Đọc lại toàn bộ prompt gốc tại `docs/prompts/gemini_report_parity_tc_bc_lt_01_02_03_04_05_06_08_09_10.md`. Đây là chuẩn phạm vi và đầu ra; bản bổ sung này tập trung những mục chưa đáp ứng.

## 1. Chốt lại phạm vi đúng, không bỏ kết quả ngoài phạm vi

- Tạo gói mới `.codex/docs/reports/evidence/gemini_32_reports_addendum_<run_id>/`.
- Inventory chính phải đúng 32 code trong prompt gốc, nhóm có số lượng `01=2, 02=2, 03=9, 04=9, 05=2, 06=4, 08=2, 09=1, 10=1`.
- Đưa OOO/OOS vào đầy đủ inventory, controls, ma trận ca, dữ liệu, ảnh, export và acceptance; dữ liệu metadata/SQL đã có trong `extra_checklist_tc08_lock` được tham chiếu bằng hash, không cần sao chép lại nếu không thay đổi.
- Chuyển RECEPTION_CASHIER_SHIFT và DEPOSITS_SUMMARY sang phụ lục TC_BC_LT_12 ngoài phạm vi. Giữ phát hiện hữu ích nhưng không tính vào coverage hoặc verdict của 32 report.
- Tạo `corrections_to_previous_report.md` đính chính nhận định prompt đặt nhầm nhóm, các tỷ lệ bị ảnh hưởng và những kết luận chỉ mới so row count.

## 2. Bổ sung ma trận panel trái và ảnh panel phải sau thao tác

- Xuất danh sách trạng thái hợp lệ và số tổ hợp dự kiến của từng report trước khi chạy; boolean/layout enum phải phủ mọi tổ hợp hợp lệ, không chỉ một lần bật từng nút riêng.
- COMPANY_OCCUPANCY hiện mới 16 ca cho cả hai nhánh Army/Navy; phải chứng minh đã phủ hết tổ hợp chi tiết × nhóm ngày × thị trường/nguồn khách × ăn sáng và các ràng buộc loại trừ, hoặc ghi rõ tổ hợp còn thiếu.
- Mỗi ca có case.json ghi các bước click, raw value/label, state trước/sau, request, DB/branch/system date, variant/template, expected/actual và đường dẫn artifact.
- Chạy thật trên UI legacy và UI mới, chụp sau khi loading xong; không thay toàn bộ kiểm thử UI bằng POST API. Ảnh phải thấy control đã chọn và report tương ứng.
- Mỗi tổ hợp có ảnh legacy/new sau thao tác; layout nhiều trang có ảnh trang đầu/giữa/cuối và tổng cuối. Nếu dùng lại ảnh sẵn có, phải mapping được đúng case, tham số, dữ liệu, state và hash.
- Lưu đầy đủ option dropdown và tác động enable/disable, clear, tất cả, tìm kiếm, thứ tự click; tooltip, đổi mẫu và điều hướng phải có bằng chứng riêng.
- Control không làm thay đổi output do không có dữ liệu phân biệt phải ghi INSUFFICIENT_DATA; không PASS vì hai bên đều rỗng.

## 3. Dữ liệu đối ứng: tách blocker fixture khỏi lỗi code

- 9 báo cáo HK hiện không có dữ liệu SP6000 tương ứng trong parity DB; công suất thiếu snapshots; Navy chỉ có một phần booking/bill. Ghi các ca này là BLOCKED_DATASET cho so số liệu, không quy lỗi procedure chỉ vì output khác snapshot legacy đầy đủ.
- Giữ riêng các phát hiện UI/SQL tĩnh có thể xác minh không phụ thuộc fixture.
- Trích xuất read-only bộ nguồn đầy đủ theo relational closure cho các ca đã chọn, kèm bảng nguồn/khóa/cột/cấu hình/ngày nghiệp vụ và tổng kiểm soát, để người thực hiện có thể dựng cặp đối ứng có kiểm chứng về sau.
- Không tự import/backfill/chạy Night Audit để lấp dữ liệu. Nếu muốn dùng sandbox đã được cấp quyền thì xác minh quyền và phạm vi trước; mọi dữ liệu tạo thêm phải gắn provenance rõ ràng.
- Không sửa số 0 thành NULL để ép COALESCE trả giá trị khác. Phải lấy TotalAmount0 đúng từ source và chỉ rõ số 0 legacy có nghĩa gì trong từng ca. Không đề xuất NULLIF(value,0) đại trà khi chưa có công thức và chứng cứ tương ứng.
- Không dùng tổng tiền bằng nhau làm bằng chứng toàn bộ record tương ứng. Kiểm tập khóa, multiplicity, cột tiền/ngày/status/ownership và bản ghi phụ thuộc.

## 4. Dataset và so sánh từng ô, không chỉ số dòng

Với mọi ca đủ dữ liệu tương ứng, xuất đầy đủ:

1. Parameters legacy/new theo đúng type và thứ tự.
2. Toàn bộ raw legacy result, raw new procedure result, dataset sau adapter/API và rendered HTML thực tế.
3. Schema, NULL/empty/0, decimal scale, duplicate count, source hash, row_count/truncated, nhóm và tổng toàn tập.
4. Business key có căn cứ và đối chiếu multiset: missing/extra rows, khác từng ô, thứ tự và group/subtotal/grand total. Không DISTINCT để xóa khác biệt.

Không chỉ bàn giao `rows_sample_masked`, `html_len`, `table_count`, HTTP 200 hoặc `row_diff=0`. Những file này hữu ích làm metadata nhưng chưa đủ để Codex tự kiểm tra công thức/dữ liệu/render.

Dữ liệu chia sẻ phải ẩn danh nhất quán, bảo toàn join và kiểu khóa. Không đưa thông tin nhận dạng khách, token/cookie/credentials vào repo. Bản gốc nhạy cảm chỉ nằm tại vùng private đã được cho phép.

## 5. Công thức và dependencies SQL

- Giữ những SQL đã thu được, bổ sung phần thiếu và chỉ rõ source thực tế của mỗi branch/variant.
- Formula map phải có từng output column và từng subtotal/grand total: object/file/line/expression legacy → bảng/cột/join/filter/date/status/rounding → expression/alias mới → binding Designer.
- Phải so cả các nhánh đang được runtime sử dụng, không chỉ migration cũ hoặc routine cùng tên ở database khác.
- Với thiếu DBMaster, tiếp tục tìm nguồn chạy hợp lệ qua quyền được cấp; không dựng Master giả hay bỏ join rồi đánh dấu equivalent. UI web và SSMS local có thể không cùng dataset, phải chứng minh tương ứng trước khi dùng thay nhau.
- Với func_031 encrypted, tìm source triển khai/DBA hợp lệ; nếu vẫn thiếu thì giữ BLOCKED_FORMULA_SOURCE. Black-box có ích nhưng không thay thế kiểm toán đầy đủ công thức mã hóa.
- Handoff UNPAID_SERVICE_BILLS phải chỉ ra đúng biểu thức legacy theo detail. Không tự chọn “chia theo tỷ lệ” hoặc “NULLIF(detail.Amount,0)” làm fix khi chưa chứng minh nghiệp vụ; 0 tiền và dòng BF đối trừ có thể hợp lệ.

## 6. Đo từng phần tử và round-trip Designer

- Thay bảng 12 nhận xét chung bằng bảng per-report/per-variant/per-element có x/y/width/height/unit, font/weight/size/color, padding/line-height, border, alignment, wrap, merge span, group/total scope, format và nguồn đo.
- Lấy paper size/margins thật từ PDF/report model; không coi custom portrait là A4 hoặc phỏng đoán kích thước từ ảnh rồi ghi là số đo chính xác.
- Mapping từng phần tử sang JSON path/block ID/column/group/customRows/binding/page settings của Designer mới. Ghi gap capability rõ ràng nếu cấu trúc mới chưa diễn đạt được.
- Thu đủ JSON + compiled HTML + CSS + page settings runtime của mỗi variant; không chỉ HTML mẫu hoặc CSS chung.
- Round-trip trên bản sao offline/sandbox đã có quyền; không lưu mẫu vận hành. Phân biệt “phát hiện rủi ro từ code” với “đã tái hiện mất band sau round-trip”.
- Codex đã xác nhận pageDimensions và dropdown của TemplateEditorModal thiếu A3. Tuy nhiên không được tự suy ra page_size trong DB bị đổi thành A4 nếu chưa có thao tác lưu/bằng chứng; canvas fallback A4 và dữ liệu DB bị đổi là hai sự kiện khác nhau.
- Chuẩn layout phải tuân thủ kiến trúc Design JSON → compiler → HTML đầu ra; không đề xuất dán bảng HTML tĩnh để qua nghiệm thu.

## 7. Kiểm chứng nguyên nhân timeout, không suy luận từ ngưỡng 25 giây

### XLSX

- 19 timeout là bằng chứng có vấn đề cần điều tra, chưa tự chứng minh vòng lặp vô hạn.
- Codex đã thử trực tiếp gridColumnStartForWidths: với widths=[50%,50%], grid=2, logical columns 1..6 cho vị trí 1,2,3,3,3,3. Hàm start có +1, nên mô tả “kẹp mãi tại gridColumnCount” trước đó thiếu chi tiết.
- Codex cũng build được HTML tĩnh template COMPANY_DEBT 69 trong khoảng 0,4 giây trên môi trường hiện tại. Đây không phủ nhận timeout dataset thật; nó cho thấy cần chính rendered HTML/payload thất bại để tái hiện.
- Bàn giao rendered HTML đầy đủ và template/page settings của ít nhất một ca treo thực tế; tạo reproducer chỉ đọc, độc lập DB nếu có thể, chạy có time/memory bound và cleanup process do mình tạo.
- Ghi vị trí/stage đang tiêu tốn thời gian, logicalColumn/column/tableStart/tableEnd/gridCount/occupiedCells liên quan nếu chẩn đoán loop; hoặc profile chứng minh bottleneck khác. Không sửa exporter dùng chung để thử.
- Nếu chưa tái hiện nguyên nhân, ghi TIMEOUT_OBSERVED_CAUSE_UNCONFIRMED, không giữ kết luận infinite loop như đã được chứng minh.

### PDF

- Tách timeout client 25 giây, HTTP/server timeout, OOM và request hoàn tất chậm. Lấy server error/timing phù hợp và thử lại có timeout hữu hạn dài hơn trên sandbox đọc nếu được phép.
- Ghi thời gian hoàn tất/peak memory/số trang/số dòng/bytes khi có. Không gọi PDF lỗi chỉ vì một ca hợp lệ cần hơn 25 giây, trừ khi đó là ngưỡng SLA đã được chốt.
- Có thể kết luận vấn đề hiệu năng dù output đúng, nhưng phải phân loại khác với lỗi nội dung.

## 8. Export đối chiếu đúng variant

- Thu PDF/XLSX legacy và new cho mọi biến thể layout bắt buộc, có data đủ phân biệt. Chỉ hai export legacy không đủ đối chiếu 32 report và các nhánh detail/group.
- So bố cục PDF, số trang, header/group/footer/tổng/trang trắng và dữ liệu trang cuối; Excel phải so giá trị, kiểu ô số/text, leading zeros, number format, merges, widths/heights, styles/logo và tổng bằng công thức.
- Report chưa có dữ liệu đối ứng vẫn có thể đo khung layout nhưng không PASS tính đúng tiền/nhóm/tổng.
- Mỗi artifact phải gắn case/variant và source context; không so export ở hai nhánh/dataset khác nhau.

## 9. Kết luận và bàn giao bổ sung

- Dùng riêng PASS, FAIL, BLOCKED, NOT_TESTED, CONFLICT, N/A cho từng tiêu chí. Không gộp FAIL_OR_BLOCKED để làm mất nguyên nhân cần xử lý.
- Coverage cần denominator thật: control/value/valid combination/layout/formula/column/case/export dự kiến và đã có chứng cứ. “32 folder” hoặc “4.181 file” không phải 100% coverage.
- Ghi rõ những phần đã đủ từ gói cũ, phần vừa bổ sung và phần còn thiếu; không yêu cầu làm lại mọi thứ chỉ để đổi tên.
- Tạo addendum FINAL_REPORT, acceptance_matrix, controls, interaction_matrix, formula_map, ui_elements, cases_manifest, differences, blockers và manifest SHA-256 mới; tham chiếu bundle cũ bằng hash.
- Script completeness phải kiểm đúng membership 32 code, không chỉ đếm 32 dòng; phát hiện mẫu thiếu case.json/full data/ảnh after/legacy export/formula/element metadata.
- Không tuyên bố hết thiếu sót nếu script chỉ xác nhận JSON/CSV parse được. Ghi lỗi completeness như blocker thực tế.
- Báo lại ngắn: các bổ sung đã có; coverage theo tiêu chí; blocker còn lại; đường dẫn các tệp cần Codex xem. Không thay đổi code, DB, mẫu vận hành hoặc kết quả gốc.
