# Bắt đầu phiên PMS

- Mở đúng gốc worktree. Đọc `AGENTS.md` và `.agents/AGENTS.md`, kể cả quy tắc con ở phạm vi task. Nếu thiếu quy tắc hoặc tài liệu bắt buộc, báo cụ thể và dừng phần phụ thuộc. Không dùng một bản tóm tắt để thay thế quy tắc.
- Dùng chung cho Codex và Gemini:

```powershell
python -I -B -X utf8 docs/context/session.py
python -I -B -X utf8 docs/context/session.py FO-CHK-BULK
```

- Lệnh đầu cho tổng quan. Lệnh sau là ví dụ task cụ thể; cũng có thể truyền một cụm từ nghiệp vụ/kỹ thuật trong dấu nháy. Chưa có hoặc chưa rõ task thì hỏi lại, không tự chọn. Xác nhận nhánh, HEAD, `git status --short --branch`, `git diff` và `git diff --cached` trước khi sửa; chú ý cả file mới và tài liệu ngoài Git.
- Chỉ đọc mục liên quan trong `.codex/PROJECT_MEMORY.md`, `.agents/DAILY_LOG.md` và tài liệu tab. Mở đoạn quanh dòng được gợi ý để đọc đủ mục. Nếu thiếu kết quả, tìm theo mã task, tên Việt/Anh, route, symbol hoặc đường dẫn; đối chiếu thêm Git lịch sử và bằng chứng gốc. Không đọc toàn bộ nhật ký hay quét repo mặc định.
- Mục tiêu là giữ hành vi, thao tác và luật nghiệp vụ PMS cũ, kể cả khả năng nhập dữ liệu. Lần từ màn hình → service → route/quyền → controller → dữ liệu và test; kiểm tra ngược nơi gọi, kể cả module dùng chung. Graphify chỉ gợi ý khi còn khớp; dùng code thật, `git grep` và `rg` trong phạm vi khi graph thiếu/cũ. Đọc skill được đề xuất trước khi dùng; không gửi dữ liệu nội bộ ra ngoài.
- UI đọc `.codex/docs/frontend_design_system/README.md`, `required_fields.md` và `docs/I18N_GUIDE.md`. View, thông báo, báo cáo và mẫu in cũng theo quy tắc i18n. Báo cáo đọc `.codex/docs/reports/report_creation_rules.md` trước. DB/import đọc `.codex/docs/database_mapping/README.md`, `TABLE_MAP.md` và tài liệu bảng liên quan; `old_database_struct/` là nguồn tham chiếu, không phải schema runtime.
- Excel phải khớp bản xuất, tab, tiêu đề, ô và ảnh. Đọc [quy trình Excel](../QUY_TRINH_XU_LY_DONG_EXCEL.md) và [hướng dẫn sử dụng](USAGE.md); không tự chọn bản mới nhất, cũng không tự chuyển task đã ghim sang bộ nguồn mới.
- Trước khi sửa, đọc [quy trình hồi quy](REGRESSION.md), báo phạm vi, nơi gọi, hành vi phải giữ và test. Hỏi duyệt cho từng file dùng chung và nêu ảnh hưởng, kể cả khi dự kiến không ảnh hưởng. Khi hai AI cùng làm, giao rõ người sở hữu từng file và một người tích hợp. Không tự merge, commit, push hoặc dọn thay đổi của người khác.
