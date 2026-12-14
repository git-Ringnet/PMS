# `room_classes`

- Legacy: `SP1100`
- Trạng thái: `Đã xác minh`
- Ghi chú: Giữ mã loại phòng legacy.

## Mapping cột

- `SP1100.RoomType` → `room_classes.name`.
- `SP1100.ShortName` → `room_classes.code`.
- `SP1100.Orders` → `room_classes.orders`.
- `SP1100.Color` → `room_classes.color`.
- `SP1100.Note` → `room_classes.notes`.
- `SP1100.IsDayUse` → `room_classes.legacy_is_day_use` (`boolean`, nullable, mặc định `NULL`). `0` loại loại phòng khỏi popup Công suất dòng 501, `1` giữ loại phòng còn hoạt động. `NULL` giữ cách tính theo `is_active` cho dữ liệu cũ hoặc PMS mới.
- Script nhập giữ nguyên khóa và `is_active`, nạp loại phòng trước phòng vật lý và booking như trước. Dữ liệu đã nhập không tự backfill. Hai giá trị `0` và `1` được giữ riêng, bản xuất thiếu cờ hoặc để trống lưu `NULL`. Giá trị không hợp lệ dừng import trước khi xóa dữ liệu đích.
- Mapping cấp bảng đã được ghi tại `../TABLE_MAP.md`.
- Chưa được dùng file này để import production cho đến khi các cột, khóa, nullable/default và quy tắc chuyển đổi được đối chiếu đầy đủ.
- Khi thay đổi schema hoặc viết import cho bảng này, phải bổ sung mapping từng cột và tác động khóa ngoại tại đây.
