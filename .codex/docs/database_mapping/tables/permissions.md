# `permissions`

- Bảng danh mục quyền của System DB (`mysql_system`). Nguồn runtime là các migration và seeder RBAC.
- Trạng thái `Không import`. Bản sửa này không thiết lập ánh xạ với bảng legacy.
- Migration `2026_12_14_100000_prepare_system_permission_schema_for_seeding.php` chạy trong System DB trước seed. Cột `action` giữ `NULL` và mở rộng từ `VARCHAR(10)` lên `VARCHAR(30)` khi cần để lưu các mã như `service_add`.
- Migration bổ sung các cột quyền màn hình còn thiếu theo định nghĩa hiện có: `is_custom`, `is_hidden`, `alias_of`, `alias_scope` và index trên `alias_scope`. Khóa định danh và dữ liệu quyền, vai trò hiện có được giữ nguyên.
- Rollback giữ schema đã bổ sung vì các migration RBAC trước đó dùng chung những cột này và có thể đã có dữ liệu trên chúng.
