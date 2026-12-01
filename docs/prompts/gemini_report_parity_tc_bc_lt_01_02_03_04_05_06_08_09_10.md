# Prompt cho Gemini — Thu thập bằng chứng và đối chiếu 32 báo cáo PMS

Sao chép toàn bộ nội dung từ mục “Nhiệm vụ” trở xuống để giao cho Gemini.

## Nhiệm vụ

Bạn là agent Gemini có quyền truy cập trình duyệt hệ thống PMS cũ, PMS mới, SSMS/SQL Server legacy và database PMS mới. Hãy thực hiện một đợt khảo sát có hệ thống, thu thập bộ bằng chứng đầy đủ để Codex đối chiếu các báo cáo bên dưới mà không phải liên tục yêu cầu chụp thêm ảnh, chạy thêm tham số hoặc lấy thêm SQL bị bỏ sót.

Mục tiêu là kiểm chứng đồng thời: chức năng và thao tác UX/UI; mọi điều kiện ở panel trái; dữ liệu, công thức, nhóm và tổng ở panel phải; layout, in và export; khả năng biểu diễn đúng bằng cấu hình Designer của PMS mới.

Đây là nhiệm vụ khảo sát/đối chiếu, KHÔNG phải nhiệm vụ tự sửa code hoặc database. Không kết luận “đúng 100%” từ việc chạy không lỗi, HTTP 200, có mẫu, bằng tổng tiền hoặc bằng số dòng. Phải có đủ bằng chứng cho từng tiêu chí và từng ca kiểm thử.

### 1. Phạm vi và quy tắc làm việc

- Workspace: `C:\Users\Nguyen Tho Thang\OneDrive\Desktop\PMS\PMS`.
- Đọc `AGENTS.md`, `.codex/PROJECT_MEMORY.md`, `.codex/docs/reports/report_creation_rules.md` trước khi làm.
- Đọc `.codex/docs/frontend_design_system/README.md`, `required_fields.md` và `.codex/docs/database_mapping/README.md` để hiểu ràng buộc. Không thay đổi các tài liệu này.
- Đọc các đặc tả liên quan trong `.codex/docs/reports/`, `.codex/docs/doc_baocao/` và schema liên quan trong `old_database_struct/db_schema/`. Không xem schema legacy là schema runtime mới.
- Dự án có nhiều người cùng làm. Không sửa file dùng chung, không commit/reset/revert, không thay đổi những sửa đổi đang có trong working tree. Chỉ tạo thư mục bằng chứng mới cho đợt khảo sát.
- Không tự chạy migration, seeder, import/backfill, reset DB, Night Audit, post bill, thanh toán, hủy/khôi phục hoặc chỉnh dữ liệu trên môi trường vận hành. Không lưu/chỉnh template thật khi đang khảo sát Designer.
- Không cấp tài khoản, sửa quyền hoặc tạo fixture để ép kết quả khớp. Chỉ dùng sandbox/fixture đã được người dùng cho phép rõ ràng; mọi dữ liệu nhân tạo phải được phân biệt với dữ liệu thực.
- Được đọc database, xem/chạy báo cáo chỉ đọc, thay đổi filter, mở Designer để xem, tải bản in/export và tạo bằng chứng mới. Kiểm tra routine trước khi EXEC; routine ghi dữ liệu nghiệp vụ phải dừng và báo rõ. Temp table nội bộ phiên truy vấn không được đánh đồng với quyền sửa dữ liệu nghiệp vụ.
- Không ghi credentials, token, cookie, connection string chứa mật khẩu hay dữ liệu nhận dạng khách vào repo/tài liệu chia sẻ. Không đưa toàn bộ HAR chưa lọc vào bộ bàn giao.
- Phân biệt nguồn chuẩn: legacy chứng minh hành vi/công thức; yêu cầu đã được người dùng duyệt có thể thay đổi một số chuẩn trình bày. Nếu các nguồn mâu thuẫn, ghi `CONFLICT` kèm bằng chứng; không tự chọn một cách để đánh dấu PASS.
- Riêng yêu cầu bảng tính “không tô vàng filter báo cáo” đang khác quy tắc required-field của AGENTS/Design System: ghi nhận xung đột, không tự sửa hoặc coi một phía là chuẩn đã được duyệt.

### 2. Tài liệu đầu vào bắt buộc

Tìm và đọc bản thực tế mới nhất, ghi đường dẫn, thời điểm sửa, kích thước và SHA-256:

1. `C:\Users\Nguyen Tho Thang\Downloads\Checklist_nghiem_thu_PMS_Phase_1.xlsx`: sheet `Tổng hợp`, phần báo cáo; sheet `Lễ tân`, các dòng chi tiết tương ứng. Không nhầm với bản sao IT check hoặc checklist cũ trong workspace.
2. `C:\Users\Nguyen Tho Thang\Downloads\DANH MỤC BÁO CÁO.xlsx`: sheet `Danh sách BC`, `LỖI BÁO CÁO` và các sheet mẫu legacy tương ứng. Nhiều sheet chỉ có ảnh nhúng: phải xem ảnh thật, không kết luận sheet trống từ việc đọc cell không ra text.
3. `C:\Users\Nguyen Tho Thang\Downloads\DANH SÁCH BẢNG TRONG HỆ THỐNG.xlsx`: sheet `THEO DÕI VẤN ĐỀ CẦN ĐIỀU CHỈNH`; tham khảo `FIX FE`, nghiệp vụ và cấu hình liên quan khi cần.

Đọc cả cột đánh giá phía PMS/HKT, ghi chú và các trạng thái mâu thuẫn. “DONE” ở một ô không tự thay thế cột “Chưa xử lý”. Số dòng Excel phải là số dòng vật lý của workbook, không nhầm với STT nghiệp vụ.

Các tài liệu/evidence cũ trong repo chỉ là chỉ mục và baseline tham khảo. Kiểm tra ngày, database, phiên bản code và dataset trước khi tái sử dụng; không dùng kết quả trước migration để kết luận về bản sau migration.

### 3. Danh sách bắt buộc: 9 nhóm, 32 báo cáo

Tất cả 32 dòng phải có mặt trong inventory và kết quả cuối. Mã report dưới đây dùng để tra runtime; nếu mã/source/template hiện hành có alias khác, ghi mapping thực tế, không âm thầm bỏ báo cáo. Không dùng ID số cố định từ bằng chứng cũ.

| Nhóm TC | Mã report mới cần tra | Báo cáo / gợi ý nguồn legacy, phải xác minh lại |
|---|---|---|
| TC_BC_LT_01 | COMPANY_DEBT | Công nợ công ty; sp_212 |
| TC_BC_LT_01 | PAID_COMPANY_DEBTS | Công nợ đã thanh toán; sp_294 |
| TC_BC_LT_02 | COMPANY_OCCUPANCY | Công suất công ty; sp_055, bản Division và function phụ thuộc thực tế |
| TC_BC_LT_02 | COMPANY_OCCUPANCY_DETAIL | Chi tiết công suất công ty; sp_078 |
| TC_BC_LT_03 | LAUNDRY_INVOICES | Hóa đơn giặt ủi; sp_125 và nhánh thực tế |
| TC_BC_LT_03 | BREAKAGE_INVOICES | Hóa đơn bể vỡ; sp_125 và nhánh thực tế |
| TC_BC_LT_03 | MINIBAR_INVOICES | Hóa đơn minibar; sp_125 và nhánh thực tế |
| TC_BC_LT_03 | LAUNDRY_INVOICES_BY_PRODUCT | Giặt ủi theo sản phẩm; sp_206 / GroupByDate |
| TC_BC_LT_03 | BREAKAGE_INVOICES_BY_PRODUCT | Bể vỡ theo sản phẩm; sp_206 / GroupByDate |
| TC_BC_LT_03 | MINIBAR_INVOICES_BY_PRODUCT | Minibar theo sản phẩm; sp_206 / GroupByDate |
| TC_BC_LT_03 | LAUNDRY_FREE_INVOICES | Giặt ủi miễn phí; sp_202 / detail và nguồn thực tế |
| TC_BC_LT_03 | BREAKAGE_FREE_INVOICES | Bể vỡ miễn phí; sp_202 / detail và nguồn thực tế |
| TC_BC_LT_03 | MINIBAR_FREE_INVOICES | Minibar miễn phí; sp_202 / detail và nguồn thực tế |
| TC_BC_LT_04 | REVENUE_ARMY | Doanh thu; sp_292 đúng biến thể khách sạn |
| TC_BC_LT_04 | REVENUE_BY_DEPARTURE_DATE | Doanh thu theo ngày đi; sp_238 / sp_240 |
| TC_BC_LT_04 | RECEPTION_REVENUE_ARMY | Doanh thu lễ tân; sp_293 đúng biến thể |
| TC_BC_LT_04 | SUMMARY_SERVICE_INVOICES | Hóa đơn dịch vụ tổng hợp; sp_025 |
| TC_BC_LT_04 | DAILY_SUMMARY | Tổng hợp ngày; sp_279 và dependency |
| TC_BC_LT_04 | TWO_PERIOD_REVENUE | Doanh thu hai giai đoạn; sp_217 Army và dependency |
| TC_BC_LT_04 | SALESPERSON_REVENUE_SUMMARY | Tổng hợp theo người bán; sp_158 và chế độ ngày đến/đêm phòng |
| TC_BC_LT_04 | SALESPERSON_REVENUE_DETAIL | Chi tiết theo người bán; sp_155 / bảng mở rộng thực tế |
| TC_BC_LT_04 | UNPAID_SERVICE_BILLS | Hóa đơn dịch vụ chưa thanh toán; sp_046 |
| TC_BC_LT_05 | CANCELLED_BOOKINGS | Hủy đăng ký; sp_284, sp_261, vw_034 và Master DB |
| TC_BC_LT_05 | CANCELLED_ROOMS | Phòng hủy; sp_261 / sp_261_Division, vw_034 và Master DB |
| TC_BC_LT_06 | INHOUSE_GUESTS | Danh sách khách ở; sp_285 và các mẫu/nhánh thực tế |
| TC_BC_LT_06 | TRANSPORTATION | Đưa đón khách; sp_108 |
| TC_BC_LT_06 | RETURNING_GUESTS | Khách quay lại; sp_291 |
| TC_BC_LT_06 | VIP_GUESTS | Khách VIP; sp_295 |
| TC_BC_LT_08 | OOO_LOCK_HISTORY | Lịch sử khóa OOO; sp_057 |
| TC_BC_LT_08 | OOS_LOCK_HISTORY | Lịch sử khóa OOS; sp_059 |
| TC_BC_LT_09 | EXPECTED_ROOM_REVENUE_NIGHT_AUDIT | Doanh thu dự kiến trước sang ngày; sp_095, func_031 |
| TC_BC_LT_10 | ROOM_RATE_STATISTICS | Thống kê mã giá phòng; sp_287 |

Số lượng theo nhóm phải là `2, 2, 9, 9, 2, 4, 2, 1, 1` theo thứ tự trên. TC_BC_LT_08 thuộc phạm vi yêu cầu lần này dù người phụ trách trong checklist khác Thắng. Không tự mở rộng sang 07/11/12; báo cáo ngoài phạm vi chỉ dùng làm đối chứng nếu cần, ghi rõ không tính vào 32 báo cáo.

## Quy trình thu thập bắt buộc

### 4. Khóa bối cảnh để so đúng hệ thống và đúng phiên bản

Lập `environment_manifest.json` trước khi chạy:

- URL legacy/new thực tế, module và đường vào menu của từng report; chi nhánh UI, database backend tương ứng. Không giả định HKT1 mới luôn tương ứng DTX hoặc Navy cũ.
- Server/instance/database/schema của legacy; branch connection/database của PMS mới; phạm vi quyền tài khoản được dùng, không lưu thông tin xác thực.
- Ngày nghiệp vụ, giờ hệ thống, ca, timezone, ngày bắt đầu vận hành, cấu hình liên quan báo cáo; giữ sự khác nhau giữa ngày nghiệp vụ và ngày máy tính.
- Git commit, working-tree status và hash những file liên quan đang có thay đổi; trạng thái build thực tế đang được phục vụ. Truy vấn migration đã chạy trên từng DB được kiểm tra, không suy ra từ việc file migration tồn tại.
- Các procedure/metadata/template runtime đang cài phải được xuất và hash riêng; source trong repo và runtime có thể khác nhau.
- Browser/version, viewport, devicePixelRatio, OS display scale, browser zoom, report zoom, phiên bản viewer nếu xác định được. Dùng cùng điều kiện hiển thị khi so ảnh; ưu tiên viewport laptop 1366×768 và browser zoom 100%, ghi rõ nếu không thiết lập được.
- Thời điểm bắt đầu/kết thúc và cách giữ dataset ổn định. Nếu có người khác sửa dữ liệu trong lúc kiểm tra, đánh dấu ca bị ảnh hưởng và chạy lại ca đó trước khi chốt.

### 5. Khảo sát TOÀN BỘ panel trái và hành vi tương tác

Với mỗi báo cáo, mở cả bản legacy và mới, chụp trạng thái ban đầu rồi kiểm kê mọi phần tử:

- Nút, nhãn, date/range, ô giờ, checkbox, switch, radio, select, multi-select, tìm kiếm trong dropdown, clear, chọn tất cả, phần thu gọn/mở rộng, trường readonly/hidden và tooltip `(i)`.
- Mọi lựa chọn mẫu, nhóm, chi tiết, sắp xếp, loại dữ liệu, bộ phận, công ty, người bán/người dùng, thị trường, nguồn khách, dịch vụ, khu vực, chi nhánh, mã giá phòng nếu tồn tại.
- Giá trị mặc định, checked/unchecked, giá trị rỗng/NULL/tất cả, raw value và nhãn hiển thị; required/validation; min/max; format; vị trí/thứ tự; điều kiện hiển thị/disable; chiều rộng/cao/spacing và style.
- Xuất đầy đủ option của dropdown, kể cả phân trang/lazy load/tìm kiếm; ghi nguồn API/SQL, kiểu dữ liệu, ID/code gửi đi. Không chỉ chụp những option đang nhìn thấy.
- Với mỗi sự kiện, ghi: thao tác cụ thể → giá trị trước/sau → control phụ bị ảnh hưởng → request thực tế → report/procedure/template được chọn → thay đổi panel phải.
- Kiểm tra report chạy ngay khi toggle hay phải bấm “Hiển thị/Xem”; đổi mẫu có query lại hay chỉ render dataset cũ; đổi ngày làm reset filter nào; mở lại có giữ trạng thái không.
- Kiểm tra chuỗi phụ thuộc và thứ tự click: A→B, B→A, bật→tắt→bật, clear→chọn lại, đổi mode sau khi đã xem. Ghi rõ control nào loại trừ lẫn nhau.
- Không biến ba toggle legacy thành một dropdown nếu chúng có thể phối hợp độc lập. Không coi nhãn giống nhau là cùng semantics khi raw value hoặc phạm vi lọc khác nhau.

`controls.csv` tối thiểu có:

`tc_code, report_code, system, control_id, label, type, order, default_label, default_value, value_type, required, visible_when, enabled_when, option_source, options_file, event, request_parameter, procedure_parameter, screenshot, notes`.

### 6. Lập và chạy ma trận trạng thái đầy đủ

Trước khi chạy hàng loạt, tạo ma trận có ID ổn định, ví dụ `TC_BC_LT_02__COMPANY_OCCUPANCY__C001`. Không đặt tên ảnh chung chung “test1”.

- Chạy baseline mặc định của từng report.
- Với boolean/toggle và enum hữu hạn ảnh hưởng dữ liệu/layout: chạy mọi tổ hợp HỢP LỆ. Với n toggle độc lập có tối đa 2^n tổ hợp; enum/radio nhân tiếp theo các nhánh áp dụng. Không tự thay ma trận này bằng một vài ảnh hoặc chỉ pairwise.
- Tổ hợp bị UI cấm vẫn phải ghi điều kiện cấm và ảnh chứng minh, không tính là ca PASS đã chạy.
- Dropdown enum: chạy từng giá trị. Danh mục động nhiều dòng: xuất toàn bộ danh sách option, kiểm tra các lớp có ý nghĩa nghiệp vụ/kiểu khóa và các bản ghi dùng trong bộ dữ liệu đối ứng; không tuyên bố đã kiểm tra mọi tập con ID bất kỳ.
- Multi-select: rỗng, một mục, nhiều mục, tất cả, bỏ một mục, clear và đổi thứ tự chọn. Chứng minh tập hợp nhiều lựa chọn đúng với semantics OR/AND của legacy, không mặc định cộng kết quả khi có trùng.
- Ngày: một ngày, nhiều ngày, đầu/cuối tháng, qua tháng/năm, ngày không dữ liệu; trước/đúng/sau ngày nghiệp vụ và ngày bắt đầu vận hành; cận ngày đến/đi và ngày chuyển phòng.
- Giờ/ca nếu có: đầu ca, cuối ca theo đúng bao gồm/loại trừ, ca qua nửa đêm, chọn/bỏ ca, giờ được tự điền và giờ nhập tay. Kiểm tra ngày và giờ được gửi xuống thực tế.
- Sort: mọi khóa, tăng/giảm, null/trùng khóa; nhóm: mọi cấp và thứ tự; chi tiết/tổng hợp: mọi mẫu, cả sau khi dataset đã được tải.
- Dữ liệu: rỗng, một dòng, nhiều nhóm, nhiều trang; tối thiểu một ca dài đủ kiểm tra tổng và trang cuối, gồm ca trên 700 dòng khi dataset có sẵn/được phép.
- Mỗi ca phải chạy ở legacy VÀ new với tham số đã ánh xạ, có ảnh và dữ liệu đối ứng. Không dùng ảnh baseline thay cho ảnh kết quả sau toggle.
- Với trạng thái không tạo thay đổi do dataset không có dữ liệu phân biệt: ghi `INSUFFICIENT_DATA`, chọn dữ liệu khác hợp lệ hoặc báo thiếu. Hai màn hình cùng rỗng không chứng minh filter đúng.
- Ghi số tổ hợp dự kiến/đã chạy/bị chặn của từng báo cáo. Nếu chưa chạy hết, coverage không đạt 100%.

Với MỖI ca, phải lưu được:

1. `before`: panel trái và phải trước thao tác.
2. `after_controls`: control sau thao tác, kể cả dropdown đang mở/tooltip khi cần.
3. `after_run`: báo cáo sau khi hoàn tất loading, filter và report code nhìn rõ.
4. Toàn trang hoặc toàn tài liệu; trang đầu, một trang giữa và trang cuối cho ca nhiều trang; tổng cuối không bị cắt.
5. Request payload đã loại thông tin xác thực, response/schema, SQL EXEC/CALL và tham số thực tế.
6. Dataset đầy đủ, số dòng trước/sau giới hạn, các tổng nhóm/tổng cuối, template/page settings được sử dụng.
7. Kết luận thay đổi cụ thể: thêm/bớt cột gì, đổi nhóm gì, số dòng/tổng thay đổi bao nhiêu, hay phải chuyển sang report khác.

### 7. Lấy đầy đủ SQL gốc và đồ thị phụ thuộc trong SSMS

Không dừng ở procedure ngoài cùng. Với mỗi đường chạy thực tế của từng report:

- Xác định database và object thực sự được UI gọi từ network/call site/log đã có quyền đọc. Tên trong workbook chỉ là chỉ dẫn.
- Xuất nguyên văn definition của stored procedure, scalar/table-valued function, view, synonym và mọi object được gọi tiếp, đệ quy đến bảng/cấu hình nguồn. Bao gồm nhánh conditional, EXEC động, sp_executesql, nested procedure, function gọi function và tham chiếu cross-database/linked server nếu có.
- Dùng `sys.objects`, `sys.schemas`, `sys.sql_modules`, `sys.parameters`, `sys.types`, `OBJECT_DEFINITION`, `sys.sql_expression_dependencies`, `sys.dm_sql_referenced_entities` và đọc SQL động để bổ sung dependency mà metadata không thấy. Không khởi tạo server trace/Extended Events mới trên production khi chưa được phép.
- Lưu `server/database/schema/object/type`, create/modify date, SHA-256, parameters theo ordinal, kiểu/length/precision/scale/default; quyền đọc metadata và trạng thái encrypted/missing.
- Lấy schema bảng thực sự liên quan: cột, nullable, default, identity, PK/unique/FK/index; phân biệt FK vật lý với join nghiệp vụ. Không suy ra join chỉ từ tên cột.
- Lấy các cấu hình ảnh hưởng nhánh/công thức: service mapping/grouping, Revenue/RevenueER, BF/EB/ER/BD, ngày vận hành, ngày hệ thống, cách tách FOC/HU/CP/Day Use, room availability, DBMaster và role report liên quan.
- Thu cả định nghĩa và các record cấu hình được report đọc, gồm SP1610/report setup hoặc đối tượng tương ứng khi có. Không chỉ lấy công thức với một bộ mã dịch vụ gán cứng.
- Ghi SQL Server version, database collation và session settings liên quan phép tính/ngày/chia/NULL. Với MySQL lấy sql_mode, collation, timezone và SHOW CREATE PROCEDURE của routine runtime.
- Mỗi object có file riêng UTF-8; không cắt SQL, chụp màn hình thay definition, chỉ gửi tên object hoặc bỏ phần body dài.
- Tạo đồ thị dependency cho từng report và bảng `dependency_status`: đã lấy đủ, không tồn tại, thiếu quyền, mã hóa, cross-DB chưa truy cập được.

Các blocker cũ bắt buộc kiểm tra lại bằng quyền truy cập hiện tại:

- `ProVistaGalliotMaster` / `ProVistaArmyHotelMaster`, cấu hình `DBMaster`, danh mục user `SP1321` và bất kỳ nguồn tên người thao tác nào trong báo cáo hủy. Xác minh đúng Master được report đọc; không dựng Master giả hoặc bỏ JOIN để gọi là legacy chuẩn.
- `func_031` của báo cáo dự kiến doanh thu. Nếu WITH ENCRYPTION: tìm source hợp lệ từ script triển khai/DBA/repository được cấp quyền. Nếu không có, xuất signature, dependencies tìm được, kết quả chạy và bộ black-box có đầu vào/đầu ra, nhưng ghi `BLOCKED_FORMULA_SOURCE`; không suy đoán/decrypt trái quyền rồi gọi đó là SQL gốc.
- SQL cùng tên ở Navy/Army/DTX có thể khác. Xuất riêng/hash riêng và ghi nguồn chuẩn của từng biến thể; không lấy một bản áp cho mọi khách sạn.

### 8. Bảng công thức và truy vết dữ liệu

Tạo `formula_map.csv` cho TỪNG cột, subtotal, grand total và chỉ số tính toán:

`tc_code, report_code, mode, output_alias, meaning, legacy_object, sql_file, sql_line_or_expression, source_tables_columns, join_keys, date_basis, status_filters, ownership_rule, grouping_level, formula, null_rule, rounding_rule, numeric_type_scale, new_procedure_expression, new_alias, designer_binding, verification_case_ids, status`.

Phải chỉ ra được:

- Ngày lọc là ngày dịch vụ, ngày thanh toán, ngày đến/đi, ngày hủy hay ngày nghiệp vụ; khoảng đóng/mở; xử lý timezone và thời gian.
- Tiền gốc, gross/net, thuế/phí, giảm/tăng giá, miễn phí, bill 0/âm, bill đã xóa/chuyển/chỉnh sửa; tính và làm tròn ở dòng, nhóm hay tổng.
- Ownership gốc `...1` và hiện tại `...2`; tránh cộng một bill ở cả phòng nguồn lẫn Master/phòng đích.
- Khóa dòng bill, detail, payment row, settlement code và invoice khác nhau thế nào; không JOIN nhầm `SP3002.Ma` với `PaymentID`. Đối chiếu `SP3007.Id` theo schema thực tế, không tự giả định tên khóa là Ma.
- RoomNight, GuestNight, RoomAvailable, OCC, ADR, RevPAR và doanh thu dự kiến/quá khứ; Day Use, nội bộ, phòng 0%, chưa gán số, IsAvailability, OOO/OOS và snapshot lịch sử theo đúng từng report.
- Mọi alias/group binding phải liên kết được từ SQL legacy sang output SQL mới và template; alias giống nhau không chứng minh công thức giống nhau.

### 9. Thu dataset đủ để so đúng từng dòng

- Ưu tiên cặp dữ liệu legacy/new đã đồng bộ và được xác minh, cùng chi nhánh và ngày nghiệp vụ. Xuất manifest mapping khóa, bảng nguồn và các tổng kiểm soát chứng minh tương ứng.
- Nếu hai hệ thống đang dùng dữ liệu khác nhau: không so số dòng/tổng rồi kết luận code sai/đúng. Xuất bộ nguồn liên quan đủ để dựng lại ca đối ứng về sau; ghi `DATASET_NOT_EQUIVALENT` và phạm vi có thể kiểm tra độc lập.
- Không tự import hoặc cập nhật DB để làm dữ liệu khớp. Nếu thiếu sandbox/authorization thì bàn giao dataset và blocker, tiếp tục các phần có thể kiểm tra.
- Mỗi ca xuất raw result của EXEC legacy, CALL procedure mới, dataset sau adapter/API và dữ liệu cuối hiển thị. Phân biệt sai tại SQL, adapter, binding, renderer, phân trang hay export.
- Lấy TOÀN BỘ dòng và metadata. Không dùng TOP/LIMIT 100/200/500 hoặc API bị truncated làm golden dataset. Ghi giới hạn runtime thật, row_count, truncated, số trang và tổng toàn tập; nếu giới hạn làm mất dữ liệu thì đó là lỗi hoặc blocker.
- Xuất JSON có schema/type, CSV UTF-8 và checksum. Giữ NULL/chuỗi rỗng/0, số âm, ID có số 0 đầu, Unicode và thời điểm gốc. Decimal phải giữ độ chính xác bằng kiểu/chuỗi decimal kèm schema, không chuyển sang float làm mất số.
- Xuất các dòng nguồn và bảng danh mục/cấu hình cần thiết theo relational closure của ca; không dump toàn DB hoặc dữ liệu không liên quan. SQL/query trích xuất phải chạy lại được.
- Định nghĩa business key có chứng cứ để so multiset, giữ multiplicity. Không dùng DISTINCT hoặc bỏ duplicate để làm hai bên khớp.
- Tạo missing/extra rows, duplicate rows, cell differences, order/group differences và subtotal/grand-total differences. Liệt kê expected/actual/delta cùng key và case ID.
- Dung sai phải theo rounding gốc đã chứng minh. Không đặt epsilon tiền hoặc dung sai pixel tùy ý để PASS. Giá trị chưa làm tròn và giá trị hiển thị phải được so riêng.
- Dữ liệu nhận dạng khách phải được ẩn danh nhất quán giữa các bảng/hệ thống trong bộ chia sẻ; không làm đổi amount/date/status hoặc phá join. Ảnh/raw có dữ liệu khách chỉ giữ ở vùng private đã được cho phép; bộ repo chỉ chứa bản ẩn danh, ghi rõ vùng mask không dùng để tính visual diff.

### 10. Các ca nghiệp vụ riêng không được bỏ qua

**TC_BC_LT_01 — Công nợ (2 report)**

- Chạy mọi chế độ xem theo ngày công nợ/ngày giải trừ, nhóm ngày/công ty, bật/tắt chi tiết giải trừ và toàn bộ mẫu thực tế.
- Có nợ chưa giải trừ, giải trừ một phần/nhiều lần/hết, giải trừ đã xóa; có số dư âm nếu legacy cho phép. Kiểm tra invoice nhiều bill và settlement nhiều payment method để không nhân dòng.
- Truy vết SP3000 → SP3003 → SP3002 → SP3007 bằng đúng khóa; đối chiếu số phát sinh, đã trả, còn lại từng dòng/nhóm/toàn báo cáo.
- Bản layout có chi tiết giải trừ dưới từng dòng phải có ảnh, data con và mapping Designer tương ứng. Không đánh đồng công nợ đã thanh toán với chỉ những booking đã thao tác giải trừ nếu mode gốc còn lấy nợ chưa giải trừ.

**TC_BC_LT_02 — Công suất công ty (2 report)**

- Chạy đủ tổ hợp nhóm ngày × nhóm thị trường/nguồn khách × chi tiết × có/không ăn sáng; chứng minh trạng thái thị trường/nguồn khách loại trừ nhau như thế nào.
- Ghi report/template thực sự được mở sau mỗi toggle. Đếm cột từ mẫu/ảnh thực tế; baseline từng có nhầm “14 dòng công ty” thành “14 cột”, không tái sử dụng giả định đó.
- Kiểm tra không nhóm+bật chi tiết và có nhóm+bật chi tiết có đi cùng report hay khác report; lấy cả request, dữ liệu và layout.
- Ngày quá khứ/hiện tại/tương lai, khoảng nằm một phần trong lưu trú, booking nhiều giai đoạn, checkout không phát sinh doanh thu trong ngày lọc, phòng chưa gán/nội bộ/0%, Day Use, HU/FOC/CP, BF/EB/ER.
- RoomAvailable phải kiểm tra theo từng ngày có thay đổi OOO/OOS/cơ cấu phòng và dữ liệu snapshot đúng nguồn. Kiểm tra RoomNight/GuestNight cắt theo kỳ, ADR dòng tổng và tổng có trọng số, không cộng tỷ lệ một cách mặc định.
- Có lựa chọn đa chi nhánh thì lấy đủ hành vi/tham số/quyền; thiếu ở new phải ghi gap, không coi tenant hiện tại tương đương chế độ tổng hợp chuỗi.

**TC_BC_LT_03 — LA/BR/MB (9 report)**

- Mỗi outlet kiểm đủ báo cáo hóa đơn, theo sản phẩm, miễn phí; mọi loại dữ liệu, detail, hàng bán/miễn phí, nhóm ngày, bộ phận, user, ca, sort.
- Ca có bill chuyển Master, chuyển phòng/booking, Correct âm/dương, thanh toán thường/miễn phí, đã hủy, product quantity >1, giảm một phần/100%, nhiều nhóm/thuế/phí khác nhau.
- Lấy đủ SP6000/SP6001, SP3000/SP3001, payment liên quan và view/function dùng tính Rate/StandardRate/Total. Không tính giảm giá hai lần.
- Xác minh bộ “All” có gồm miễn phí; BR Free có đúng mẫu Free; tổng tiền có hiện đầy đủ; bậc nhóm sản phẩm/ngày/outlet và thứ tự đúng legacy.
- Đối soát tổng hóa đơn ↔ tổng theo sản phẩm trên cùng phạm vi phù hợp, ghi rõ khác biệt do chế độ Free/đã xóa nếu có.

**TC_BC_LT_04 — Doanh thu (9 report)**

- REVENUE_ARMY: quá khứ/hiện tại/tương lai, booking đang ở/đi, tiền ngày trước, tiền hôm nay, cọc/thanh toán/còn ở; phân bổ RM, EB/ER, BF/BD, MB/LA/BR, FB và dịch vụ khác theo cấu hình thực tế, không dùng mã cố định để giả lập.
- REVENUE_BY_DEPARTURE_DATE: nhóm đăng ký bật/tắt, giờ biên, kỳ nhiều ngày, nhiều phòng và thanh toán/hoàn; so sp_238 với sp_240 theo đúng semantics.
- RECEPTION_REVENUE_ARMY: user/dịch vụ chọn đơn/nhiều/tất cả, nhóm/tổng, khổ giấy và dòng trắng/trang trắng.
- SUMMARY_SERVICE_INVOICES: mọi tổ hợp group, nhánh Navy/Galliot đúng nguồn, bill Master vẫn giữ thông tin phòng nguồn khi legacy yêu cầu, mô tả sản phẩm HK, bảng kê doanh thu, mã tiền tố và thứ tự nhóm.
- DAILY_SUMMARY: đối chiếu từng hàng/chỉ tiêu và công thức, dữ liệu snapshot/config, Day Use, số phòng khả dụng và OCC hai chữ số thập phân nếu nguồn yêu cầu.
- TWO_PERIOD_REVENUE: dịch vụ và thanh toán khác tháng, ngày đầu/cuối kỳ, dịch vụ thanh toán cùng tháng, reversal, multi-select dịch vụ và mọi mode ngày.
- SALESPERSON summary/detail: chế độ theo ngày đến và đêm phòng, sort/group/filter, người bán rỗng, company/source/market, truy chi tiết từ dòng tổng; summary khớp detail trên cùng dữ liệu và công thức.
- UNPAID_SERVICE_BILLS: bill chưa trả/đã trả/đã xóa/chuyển/âm, ownership Master/phòng, dịch vụ 0 tiền và VAT; kiểm thuế/phí, subtotal và không nhân dòng.
- Khổ A3/custom/portrait phải đo từ PDF thật, không tự coi tất cả doanh thu là A4 ngang.

**TC_BC_LT_05 — Hủy (2 report)**

- Đủ lịch sử hủy phòng, hủy booking, hủy rồi khôi phục rồi hủy lại; hủy một phần rồi hủy toàn bộ; log không nhân lại phòng đã hủy từ trước.
- Mọi mode hiển thị chi tiết phòng, nhóm lý do/ngày và toàn bộ tổng; ngày/giờ/người/lý do hủy từ nguồn chuẩn.
- Lấy được dependencies Master/user name và mọi nhánh Division. Nếu legacy web lỗi datasource, lưu lỗi và tìm môi trường hợp lệ; không dùng chính lỗi đó làm kết quả chuẩn “khớp”.

**TC_BC_LT_06 — Khách (4 report)**

- INHOUSE_GUESTS: nhiều khách/phòng, khách checkout sớm, chuyển phòng nhiều lần; nhóm đại lý/đăng ký/ghi chú, khách chính/tất cả nếu có; tổng khách/phòng và bảng thống kê phụ.
- TRANSPORTATION: pickup/dropoff, nhiều chuyến trên booking, ngày đưa đón khác ngày đến/đi, dòng trống mặc định chưa nhập và dòng thật có giá trị giống default; xác minh cấu trúc nguồn legacy sang shuttle_info, không suy diễn từ flight/date booking.
- RETURNING_GUESTS: định nghĩa “quay lại”, khóa khách, số lần ở, kỳ lọc, lịch sử chuyển phòng và hồ sơ trùng; so chi tiết và nhóm, không chỉ đếm tên giống nhau.
- VIP_GUESTS: mọi loại khách/VIP và nhóm loại khách; chỉnh style/mẫu không làm mất group; bộ dữ liệu phải có nhiều loại để phân biệt.

**TC_BC_LT_08 — OOO/OOS (2 report)**

- Khóa bắt đầu/kết thúc trong kỳ, giao cắt một phần/toàn kỳ, qua ngày, đã mở khóa trước hạn, trạng thái hiện tại so với lịch sử; user/reason/room/area nếu có filter.
- Kiểm ngày đầu/cuối và giờ, nhóm/sort/tổng số phòng hoặc số ngày khóa đúng đơn vị; không dùng riêng trạng thái rooms hiện tại thay toàn bộ lịch sử lock.

**TC_BC_LT_09 — Doanh thu dự kiến trước sang ngày (1 report)**

- Mở từ đúng màn hình Sang ngày; lấy trạng thái panel và đường dẫn mới mở; không chạy Night Audit để tạo bằng chứng.
- Truy từ sp_095 đến func_031 và các bảng/cấu hình; tách RM dự kiến, dịch vụ setup chưa post, bill đã post, ăn sáng người lớn/trẻ em, EB, Day Use và phòng chưa gán.
- Có giá từng đêm, rate code khác nhau/giá 0, FIT/GIT, phòng chuyển, loại trạng thái không availability và dịch vụ đã post để phát hiện thiếu/trùng.
- Đối chiếu từng giá trị RateTotal, không coi bằng 48 dòng hoặc bằng số phòng là công thức đúng.

**TC_BC_LT_10 — Mã giá phòng (1 report)**

- Mã giá rỗng/một/nhiều/tất cả, nhiều giai đoạn, đổi mã trong kỳ, chưa gán số phòng, nội bộ/0%, Day Use; xác minh điều kiện NULL của legacy, không tự đổi nghĩa filter `Room NOT LIKE '0%'`.
- Ghi nhóm mã giá, kỳ tính đêm, số phòng/khách/doanh thu/giá trung bình nếu có; thứ tự, tổng và format ngày theo mẫu thực tế.

### 11. Đo chi tiết panel phải, layout và từng phần tử

Với mỗi mẫu/nhánh layout khác nhau, phải có `ui_elements.csv` và nguồn đo:

- Paper size chính xác bằng mm, orientation, margins, printable area, DPI/scale; nếu là kích thước custom thì giữ số đo custom.
- Header/footer bands, page header lặp, logo nguồn/kích thước/vị trí/tỷ lệ, thông tin khách sạn, nhân viên, ngày in, title/subtitle/kỳ báo cáo, đường kẻ, chú thích/chữ ký/số trang.
- Mỗi bảng: x/y/width/height, cột theo thứ tự, width px/mm/%, số tầng header, rowspan/colspan, padding, line-height, min-height/row height, font family/size/weight/color, nền, viền từng cạnh, alignment, wrap/overflow và format value.
- Mỗi cấp group: field, thứ tự, điều kiện bật, group header/footer, nhãn, màu, subtotal, page-break/keep-together; mỗi total: scope, binding và style riêng.
- Hành vi nhiều trang: lặp header, group kéo dài, tổng chỉ xuất hiện đúng số lần, không mất hàng/nhân hàng/trang trắng, không cắt chân chữ.
- Chọn text/DOM/CSS/viewer model hoặc report definition/REPX hợp lệ nếu truy cập được; lấy file mẫu gốc nếu có quyền. Ghi rõ đo trực tiếp hay chỉ ước lượng từ ảnh. Không tự đặt con số rồi gọi là thông số legacy.
- Nếu UI legacy là bảng tương tác thay vì PDF/DevExpress, ghi đúng kiểu renderer, expand/collapse và bảng con; vẫn lấy dataset/network và ảnh từng trạng thái.
- Ảnh đối chiếu phải cùng viewport, report zoom và cùng trang/nhánh/dữ liệu; giữ ảnh nguyên tỷ lệ. Lưu ảnh gốc và ảnh đánh dấu khác biệt riêng, không chỉnh ảnh gốc để làm giống nhau.
- Báo khác biệt do Design System đã được duyệt riêng với sai khác cần clone. Không tự đổi font/cỡ chữ global để chạy theo ảnh legacy rồi làm sai chuẩn PMS mới.

`ui_elements.csv` tối thiểu:

`report_code, variant_id, system, element_id, parent_id, kind, text_or_binding, x, y, width, height, unit, font_family, font_size, font_weight, color, background, border, padding, alignment, wrap, format, row_col_span, visibility_condition, grouping_scope, measurement_method, evidence_path`.

### 12. Kiểm tra hệ thống mới và cách cấu hình Designer

Không chỉ đọc code. Đăng nhập hệ thống mới, vào đúng module/chi nhánh và chạy mọi case đã lập.

Xuất metadata thực tế của từng báo cáo và mọi template liên kết:

- `report_definitions`: code/name, source, active/menu/role access, `parameter_ui_schema`, các điều kiện routing/view mode/defaults.
- `report_data_sources`: object name, parameter schema theo ordinal, field schema, sample parameters, max_rows và connection thực tế.
- `report_definition_template`: các template, default và cách chọn/routing trong UI.
- `templates`: code/name/version, `content_json`, `content_html`, `css`, page settings, parameter defaults và nguồn dữ liệu. Không chỉ lấy template reference trong file.
- SQL runtime `rpt_*`, dataset trước/sau adapter và payload `execute/render/exports` đã bỏ thông tin xác thực.
- Designer: ảnh canvas, inspector của các phần tử đại diện, danh sách block/band/group/customRows/columns và binding. Mỗi phần tử legacy phải có ánh xạ đến block/style/binding tương ứng hoặc gap xác định.

Ràng buộc thiết kế bắt buộc cho đề xuất sửa:

1. `content_json` biểu diễn đầy đủ cấu trúc/layout/style/điều kiện của Designer; `content_html` phải là HTML được compiler của hệ thống biên dịch từ cấu hình đó và đồng bộ khi lưu.
2. Không đề xuất nhúng cả báo cáo thành một chuỗi HTML tĩnh trong block TEXT, hardcode bảng báo cáo ở Vue/controller, hoặc chỉ vá HTML mà Designer JSON không thể tái tạo.
3. Không cấm HTML đầu ra: runtime cần HTML biên dịch. Yêu cầu là layout có cấu hình Design, dữ liệu bind động, không tạo hai bản JSON/HTML lệch nhau.
4. Filter/menu/routing nằm trong metadata; logic đọc dữ liệu trong procedure chỉ đọc; dataset trình bày đặc thù dùng adapter riêng khi cần; không gán dữ liệu mẫu/số tiền/cột tổng cố định để tạo parity.
5. Các file dùng chung như ReportsPage, TemplateEditorModal, ReportDefinitionController, ReportDatasetEnricher, TemplateRendererService, exporter, lookup và api.php chỉ được nêu đề xuất + impact; không tự sửa.
6. Kiểm tra round-trip JSON → compiler → HTML trên bản sao/offline hoặc sandbox đã được cho phép; mở/lưu bản sao không mất nhóm, merged header, totals, CSS/page settings hoặc alias. Không bấm lưu template vận hành để thử. Nếu không kiểm tra được, ghi NOT_TESTED.
7. Migration đề xuất phải dùng connection runner hiện hành, không hardcode vòng lặp HKT1–HKT4; không ghi đè mẫu người dùng đã chỉnh. Tạo file migration không chứng minh đã triển khai DB.

### 13. In, export và thao tác dùng chung

- Kiểm pagination, một/nhiều trang, zoom, fit width/page, in toàn bộ/in trang hiện tại, ẩn/hiện panel, mở/đóng nhiều tab, chuyển màn hình rồi quay lại, reload và đăng xuất/đăng nhập cùng browser profile.
- Đổi user/chi nhánh/module không được lẫn workspace/data hoặc quyền. Không lưu dữ liệu khách/thông tin đăng nhập vào bằng chứng chia sẻ.
- Double-click mã Booking: mở đúng Booking và đúng module nguồn. Ô tài chính nếu legacy mở hóa đơn/chi tiết dịch vụ thì new cũng phải tới đúng đích/ngữ cảnh. Report drill-down phải giữ đúng filter của ô được chọn.
- Mọi control/filter/toggle quan trọng phải được kiểm trong UI, không chỉ gọi API thay thế. API/SQL là bằng chứng bổ sung để xác định nguyên nhân.
- Tải PDF và XLSX cho từng biến thể layout, cùng các định dạng legacy/new thực sự hỗ trợ. Mọi tổ hợp đã chạy phải có dataset+ảnh; biến thể layout khác nhau phải có export riêng. Ca không export được phải có lỗi cụ thể.
- PDF: paper size, trang đầu/giữa/cuối, số trang, font, nhóm/tổng, trang trắng và header/footer trình duyệt. Không giả định app có thể tự tắt thiết lập in header/footer của trình duyệt; ghi cách kiểm tra.
- XLSX: dữ liệu và bố cục, merges, widths/heights, styles, logo, dates, leading zeros, numeric cell type và number format. Tiền phải kiểm tổng bằng công thức Excel, không chỉ nhìn chuỗi có dấu phân cách. Xác minh ô text ID không bị đổi thành số.
- DOCX/CSV/ảnh nếu có: ghi capability thực tế và khác biệt. CSV raw không được coi là bản xuất layout; thiếu export ảnh theo yêu cầu phải ghi gap thay vì báo hoàn thành.
- Với report nhiều trang/dòng, kiểm không bị timeout/OOM/truncated, không mất dòng/tổng khi chia chunk PDF. Ghi duration, byte size và lỗi đã loại thông tin nhạy cảm.
- Người dùng đủ quyền phải xem được và người dùng không có quyền phải bị chặn đúng report/branch, không chỉ ẩn menu. Chỉ dùng account kiểm thử được cung cấp, không sửa quyền để tạo ca.

## Bộ bằng chứng và cách bàn giao

### 14. Cấu trúc thư mục mới, không ghi đè đợt trước

Tạo một run_id theo ngày/giờ và lưu bản chia sẻ đã ẩn danh tại:

`.codex/docs/reports/evidence/gemini_32_reports_<YYYYMMDD_HHMMSS>/`

```text
README.md
environment_manifest.json
source_workbooks_manifest.json
report_inventory.csv
controls.csv
interaction_matrix.csv
cases_manifest.json
formula_map.csv
ui_elements.csv
designer_mapping.csv
dependency_manifest.csv
data_equivalence_manifest.json
differences.csv
acceptance_matrix.csv
coverage_summary.json
blockers.md
implementation_handoff.md
FINAL_REPORT.md
manifest.sha256
scripts/                         # chỉ script có thể chạy lại an toàn, không credentials
reports/<REPORT_CODE>/
  initial_state.md
  expected_behavior.md
  variants.json
  sql/legacy/<DB>/<schema>/<object>.sql
  sql/new/<branch>/<object>.sql
  sql/dependency_graph.md
  schema/
  configuration/
  metadata/legacy/
  metadata/new/
  designer/                      # JSON, HTML biên dịch, CSS, page settings, ảnh inspector
  cases/<CASE_ID>/
    case.json
    parameters_legacy.json
    parameters_new.json
    requests_legacy.json
    requests_new.json
    legacy_result.json
    legacy_result.csv
    new_sql_result.json
    new_api_result.json
    rendered.html
    comparison.json
    screenshots/legacy/
    screenshots/new/
    exports/legacy/
    exports/new/
```

- `case.json` lưu TC/report/variant, bối cảnh, preconditions, thứ tự thao tác, giá trị raw/label, expected/actual, source hashes, thời điểm, số dòng/tổng/trang, coverage và đường dẫn mọi artifact.
- Bản raw có dữ liệu nhạy cảm chỉ lưu vùng private đã được người dùng cho phép; không đưa vào Git. Bản dùng chung phải đủ schema/mapping ẩn danh để so chính xác và chạy lại.
- Bằng chứng cũ chỉ được tham chiếu nếu có manifest xác nhận còn khớp baseline; không copy tên file cũ rồi coi là đã chạy lại.
- Không nén một thư mục toàn ảnh không có chỉ mục. Nếu đóng gói ZIP, vẫn giữ cây thư mục, README, SHA-256 và manifest giải thích từng file.

### 15. Mẫu đánh giá và điều kiện được phép ghi PASS

`acceptance_matrix.csv` phải có mỗi report và từng chiều đánh giá:

`tc_code, report_code, variant_id, controls_coverage, interaction_coverage, sql_dependency_coverage, formula_coverage, dataset_equivalence, row_value_parity, sort_group_total_parity, visual_parity, designer_roundtrip, print_pdf, xlsx, other_exports, permissions_navigation, runtime_deployment_verified, overall_status, evidence_paths, remaining_gaps`.

Trạng thái dùng nhất quán:

- `PASS`: kiểm tra xong và bằng chứng đủ cho đúng tiêu chí/phạm vi đã nêu.
- `FAIL`: có expected/actual và ca tái hiện chỉ ra khác biệt.
- `BLOCKED`: thiếu quyền/DB/source/khả năng chạy hoặc dữ liệu đối ứng, có lỗi và nguồn cần bổ sung.
- `NOT_TESTED`: chưa thực hiện; không được đổi thành PASS/N/A để làm đẹp tỷ lệ.
- `CONFLICT`: yêu cầu/tài liệu khác nhau, chưa có quyết định chuẩn.
- `N/A`: thực sự không áp dụng, phải có căn cứ legacy và lý do; không dùng cho chức năng new đang thiếu.

Chỉ ghi “100% trong phạm vi ma trận này” khi toàn bộ 32 báo cáo, mọi biến thể và tổ hợp bắt buộc đều PASS ở tất cả tiêu chí áp dụng, không còn BLOCKED/NOT_TESTED/CONFLICT; dataset đối ứng đã chứng minh; SQL/công thức và binding đã đủ; ảnh/layout/export có chứng cứ.

Ngay cả khi vậy, phải nêu dataset, chi nhánh, phiên bản, số ca và giới hạn phạm vi kiểm thử. Không tuyên bố đúng với mọi dữ liệu tương lai chỉ từ một bộ mẫu. Nếu còn func_031 mã hóa/thiếu Master DB/thiếu ca có dữ liệu phân biệt thì không được gọi toàn bộ 32 báo cáo “đúng 100%”.

### 16. Tự kiểm tra gói trước khi trả kết quả — để hạn chế phải lấy bổ sung

Chạy script kiểm completeness và lưu output:

1. Đủ 32 report code duy nhất, đúng 9 nhóm và số lượng theo nhóm; không lẫn 07/11/12 vào tổng.
2. Mỗi report có inventory, panel ban đầu, danh sách control/options, variant, dependency graph, metadata/template mới và bộ case.
3. Mỗi case trỏ được tới ảnh legacy/new sau thao tác, parameters, kết quả đầy đủ và comparison; file tồn tại, khác 0 byte, ảnh không phải loading/error bị nhầm là kết quả.
4. Mọi control/enum/toggle/nhánh layout đã liên kết case; matrix có số tổ hợp dự kiến/đã chạy và lý do từng tổ hợp chưa chạy.
5. Mọi dependency đệ quy có source/hash hoặc blocker cụ thể; không bỏ sót dynamic SQL, function/view/cross-DB.
6. Schema, row_count, duplicate count, group/grand totals và truncation khớp file dữ liệu; JSON/CSV parse được; không có hàng CSV sai số cột; decimal không bị đổi giá trị.
7. Template JSON, compiled HTML, CSS và page settings khớp variant runtime; không nhầm mẫu cũ hoặc template ID thuộc DB khác.
8. Ca nhiều trang có trang cuối và grand total; export mở được; Excel phân biệt số/text đúng; không có placeholder chưa bind.
9. Mọi FAIL có expected/actual/case ID/đường dẫn tái hiện; mọi BLOCKED có hành động bổ sung chính xác. Không trộn lỗi dữ liệu nguồn với lỗi công thức hoặc layout.
10. Không có secrets/guest data trong bộ chia sẻ; mọi link tương đối và manifest SHA-256 hợp lệ; xác nhận không sửa code/database/workbook/template vận hành.

### 17. Kết quả cuối và handoff cho Codex

`FINAL_REPORT.md` phải trình bày:

- Tổng số 32 report, số case/variant đã chạy, số PASS/FAIL/BLOCKED/NOT_TESTED/CONFLICT; tổng theo TC và từng tiêu chí, không chỉ một phần trăm chung.
- Bảng từng report: đã/thiếu control nào; toggle thay panel phải thế nào; lỗi số liệu/công thức; lỗi nhóm/tổng; lỗi layout; export; gap Designer; trạng thái runtime và evidence.
- Danh sách khác biệt ưu tiên: sai tiền/công suất/dữ liệu hoặc mất dòng trước; filter/routing/permission; sau đó layout/export. Ghi cả lỗi do dữ liệu vận hành upstream nếu có chứng cứ, nhưng không tự sửa luồng Booking/Checkout.
- Phân biệt “đã có code”, “đã triển khai DB”, “đã chạy runtime”, “đã đối chiếu legacy”, “đã nghiệm thu đầy đủ”. Không dùng tên migration có chữ 100pct làm chứng cứ đã đạt 100%.

`implementation_handoff.md` phải đủ để Codex sửa trong kiến trúc mới:

- Mỗi gap có case ID, evidence legacy/new, công thức/layout mong muốn đã xác minh, nguồn SQL/parameter/alias, runtime metadata hiện tại, file/đối tượng cần xem và đề xuất sửa tối thiểu.
- Với layout: chỉ ra JSON path/block ID/style/binding/group/customRows/page settings cần đổi và cách compiler tạo HTML tương ứng; không bàn giao một khối HTML hardcode làm giải pháp.
- Với dữ liệu: xác định procedure/filter/join/adapter sai ở đâu; không suy đoán khóa import hoặc đề xuất sửa dữ liệu lịch sử để khớp báo cáo.
- Với capability Designer/renderer/exporter còn thiếu: ghi capability cần bổ sung, report liên quan, file dùng chung bị tác động và các ca hồi quy cần chạy; để Codex xin duyệt trước khi sửa.
- Ghi rõ phần nào cần migration mới, phần nào chỉ metadata/template, phần nào phụ thuộc nguồn legacy chưa có. Mọi triển khai DB/sửa file dùng chung vẫn cần quyền theo AGENTS.

Kết thúc bằng thông báo ngắn gồm đường dẫn bộ bằng chứng, bản FINAL_REPORT, coverage thực tế và blocker còn lại. Không chỉ trả một bản tóm tắt mà thiếu raw data/SQL/ảnh/ma trận. Tiếp tục thu thập các phần không bị chặn; không dừng cả đợt chỉ vì một report thiếu Master DB hoặc hàm mã hóa.
