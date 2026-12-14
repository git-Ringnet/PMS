# Menu HK — Nhập/Xuất Excel

## API

- Xuất: `GET /api/products/export`.
- Nhập: `POST /api/products/import`.

## Template hiện hành

- Sheet `Sản phẩm`: `ID`, `Tên Sản Phẩm`, `Mã Nhóm`, `Mã Sản Phẩm`, `Mã Đơn Vị Tính`, `Giá`, `Ghi Chú`, cùng các cột bổ sung `Tên Nhóm`, `Outlet`, `Đang Sử Dụng (1/0)`, `Mở Bán (1/0)`, `Theo Dõi Tồn (1/0)`, `Giá Linh Động (1/0)`, `Giá Gốc Chưa Thuế`, `% Phí Phục Vụ`, `% Thuế Đặc Biệt`, `% VAT`.
- Khi xuất Excel, các sản phẩm chưa có `product_code` được tự sinh mã (`{OUTLET}-{ID}`), sheet `Nhóm sản phẩm` khớp cả mã lẫn tên outlet từ `housekeeping_outlets`.
- Sheet tham chiếu `Đơn vị tính`: mã và tên từ `units_of_measure` đang hoạt động.
- Sheet tham chiếu `Nhóm sản phẩm`: ID nhóm, tên nhóm, mã outlet và tên outlet từ `product_categories`/`housekeeping_outlets`.
- `Mã Nhóm` là `product_categories.id`; hệ thống chưa có mã nhóm nghiệp vụ riêng.
- `Mã Đơn Vị Tính` được lưu tại `products.currency`; tên cột Excel thay thế `Tiền tệ` vì luồng Menu HK dùng đơn vị tính và hệ thống mặc định VND.

## Quy tắc nhập

- Kiểm tra cấu trúc header chuẩn (`Tên Sản Phẩm`, `Mã Nhóm`, `Mã Đơn Vị Tính`/`Tiền tệ`, `Giá`) và chặn file không có dữ liệu (`422`).
- Template mới chỉ ghi sheet `Sản phẩm`; hai sheet còn lại chỉ để tra cứu và không tạo/sửa đơn vị tính, nhóm hay outlet.
- Template mới xác thực toàn bộ mã nhóm, mã đơn vị tính (khớp mã hoặc tên không phân biệt hoa/thường; giữ nguyên `VNĐ`/`VND` cũ khi cập nhật bản ghi sẵn có), mã sản phẩm trùng (trong file và trong DB) và giá không âm (hỗ trợ số có dấu phẩy `,`) trước khi ghi. Có lỗi trả danh sách dòng `422` và hiển thị chi tiết trên UI; transaction không ghi một phần.
- `ID` có giá trị thì cập nhật/có thể tạo theo ID; khi cập nhật giữ nguyên các cờ/thuế hiện có (`open_key`, `track_stock`, `flexible_price`, `is_active`, `% thuế phí`) nếu file nhập không có cột thuộc tính. Sản phẩm tạo mới mặc định `open_key = true`, `is_active = true` và tự sinh `product_code` nếu để trống.
- CSV/XLSX một sheet cũ vẫn dùng thứ tự cột cũ, gồm cột `Tiền tệ`; không xác thực mã đơn vị tính để tương thích file đã xuất trước đây.

## Không thay đổi

- Không đổi route, quyền (`hk.create_menu` vẫn dùng `view`/`edit` chờ duyệt tách quyền `R603`), schema, model, migration hay mapping/import production từ legacy.
