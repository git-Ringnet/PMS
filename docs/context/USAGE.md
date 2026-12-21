# Mở phiên Codex hoặc Gemini

Cùng một đoạn dán cho cả hai. Mở đúng gốc worktree trước.

> Đọc AGENTS.md, .agents/AGENTS.md và docs/context/START.md. Chạy `python -I -B -X utf8 docs/context/session.py` từ gốc repo; nếu tôi đã giao task, truyền mã task hoặc một cụm từ nghiệp vụ vào lệnh. Đọc mục được dẫn trong memory, nhật ký và tài liệu tab, không đọc toàn bộ mặc định. Xác minh nhánh, HEAD, diff, bằng chứng nghiệp vụ, các nơi gọi và test. Nếu thiếu nguồn hoặc phạm vi chưa rõ, báo trước. Chưa sửa; file chung phải hỏi duyệt và nêu ảnh hưởng. Trả lời ngắn, bằng gạch đầu dòng.

## Tra cứu theo task

```powershell
python -I -B -X utf8 docs/context/session.py
python -I -B -X utf8 docs/context/session.py "trả phòng"
python -I -B -X utf8 docs/context/session.py FO-CHK-BULK
```

- Lệnh mở phiên chỉ đọc. Không tự làm mới Graphify hay tải Google Sheets. Kết quả graph, lịch sử, file và test là gợi ý; kiểm tra code thật, diff và bằng chứng trước khi chốt. Khi graph thiếu hoặc không khớp thì bỏ graph, dùng kết quả tra cứu tĩnh và lệnh dưới đây.
- Tra cứu thêm tại HEAD bằng `python -I -B -X utf8 docs/context/context.py find checkout`. Tìm nơi gọi bằng `git grep -n -F -e previewCheckoutRooms -- frontend/src frontend/tests backend/routes backend/app backend/tests`; dùng `rg` trong phạm vi đã xác định để tìm cả file mới.
- Nếu memory/nhật ký chưa có dòng gợi ý, tìm theo mã task hoặc symbol trong hai file. Đọc đoạn có heading và kết quả liên quan, không nạp cả file. Nếu thiếu tài liệu bắt buộc, báo **Bị chặn** cho phần phụ thuộc.
- [START](START.md) và [REGRESSION](REGRESSION.md) dùng chung. Giao các file riêng cho Codex và Gemini, chỉ định người tích hợp và chạy lại test trên bản tích hợp.

## Excel đã ghim và bản xuất mới

- [FO-CHK-BULK](tasks/FO-CHK-BULK.md) gắn với đúng bộ nguồn trên thẻ. Thư mục bộ nguồn ở ngoài Git và gồm `manifest.json`, `checklist.xlsx`, `reports.xlsx`. Chỉ định rõ nguồn khi cần; `--sources` ưu tiên hơn biến của cửa sổ PowerShell hiện tại.

```powershell
$env:PMS_CONTEXT_SOURCES = Join-Path $HOME 'PMS-Worktrees\PMS-ContextLocal\sources\b46fea2d3b4f1d6c'
python -I -B -X utf8 docs/context/session.py FO-CHK-BULK
```

- Mở phiên kiểm tra định danh bộ, SHA-256 và ô được ghim. Chỉ tự chạy với `--show-row` khi cần xem nội dung ô ngay trong terminal cục bộ (đầu ra cũng có đường dẫn workbook). Không chép nguyên nội dung dòng hay ảnh vào chat, nhật ký hoặc Git. Nếu thiếu nguồn, dùng tổng quan/truy vấn không ghim để tra cứu code, nhưng không kết luận yêu cầu Excel.
- Khi có hai bản xuất mới đã xác định, dùng đường dẫn cụ thể ngoài Git. Thay các giá trị ví dụ sau theo file mình chọn. Lệnh `compare` không ghim gì.

```powershell
$newChecklist = '<đường dẫn bản checklist.xlsx>'
$newReports = '<đường dẫn bản reports.xlsx>'
python -I -B -X utf8 docs/context/source_refresh.py compare --checklist "$newChecklist" --reports "$newReports"
```

- Xem kết quả rồi đối chiếu đúng tab, tiêu đề, ô, ghi chú, công thức và ảnh theo [quy trình Excel](../QUY_TRINH_XU_LY_DONG_EXCEL.md). Chỉ khi chấp nhận đúng bộ mới thì dùng mã 16 ký tự mà lệnh vừa in:

```powershell
$confirmed = '<mã bộ nguồn 16 ký tự từ compare>'
python -I -B -X utf8 docs/context/source_refresh.py pin --checklist "$newChecklist" --reports "$newReports" --confirm "$confirmed"
```

- Dùng biến môi trường mà `pin` in cho phiên cần bộ nguồn đó. Ghim bộ mới không đổi thẻ FO cũ hoặc tự áp dụng bộ mới cho task đã ghim. Với task chưa ghim, chọn đúng `--file --sheet --row --header` và nên chỉ định `--sha256`. Không dùng số dòng làm ID, không sửa hash để vượt kiểm tra, không coi không có ảnh nhúng là không có ảnh trên Sheets.

## Bàn giao và kiểm tra trước khi gộp

- Người sửa ghi mã task, nhánh/HEAD, file đã đổi, hành vi phải giữ, bằng chứng test và bước tiếp. Ghi chú cục bộ không tự cập nhật hai nhật ký chung và không thay thế bằng chứng hoặc duyệt file chung.

```powershell
python -I -B -X utf8 docs/context/pms_handoff.py recent FO-CHK-BULK
python -I -B -X utf8 docs/context/pms_handoff.py record FO-CHK-BULK --summary "Phạm vi và file đã kiểm" --tests untested --evidence "Chưa chạy test" --next "Xác minh ca hồi quy" --write
```

- Bỏ `--write` để xem trước. Giá trị của `--tests`: `pass`, `fail`, `untested`, `blocked`. Chỉ ghi `pass` sau khi chạy và kiểm kết quả. Không ghi bí mật hay dữ liệu khách. Người tích hợp cập nhật tài liệu tab và hai nhật ký chung khi đã được duyệt.
- Chạy kiểm tra trên worktree tích hợp, chọn mốc đã thống nhất. `HEAD` bên dưới chỉ phù hợp khi các thay đổi còn ở index/worktree; nếu đã commit thì truyền SHA mốc trước các thay đổi.

```powershell
python -I -B -X utf8 docs/context/premerge_check.py --base HEAD
python -I -B -X utf8 docs/context/premerge_check.py --base HEAD --run
```

- Chế độ mặc định chỉ in phạm vi và fingerprint, chưa chạy test. `--run` chạy kiểm tra diff, test công cụ và các ca Node Checkout khi có thay đổi liên quan. Gate không chạy PHP, build hoặc DB. Mã 0: các mục yêu cầu đã đạt trên snapshot này; 1: có lỗi; 2: chưa chạy, bị chặn hoặc thiếu bằng chứng. Kết quả không phải phê duyệt merge.
- Nếu gate đòi bằng chứng, chạy các lệnh được yêu cầu rồi truyền `--evidence <đường dẫn JSON ngoài worktree>`. Ghi `fingerprint` hiện tại và `checks` theo đúng các khóa gate in, mỗi mục có `command`, `result` và số `checks`. Không dùng lại bằng chứng nếu snapshot đã đổi.
- Với hồi quy Checkout, xem [REGRESSION](REGRESSION.md) và chạy `python -I -B -X utf8 docs/context/regression.py FO-CHK-BULK` sau khi xác minh môi trường thử riêng; ghi rõ **Đạt / Lỗi / Chưa chạy / Bị chặn**.
