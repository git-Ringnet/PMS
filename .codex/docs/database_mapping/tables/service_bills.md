# `service_bills`

## Quy tắc đọc báo cáo đã xác minh 2026-11-30

- `RETURNING_GUESTS` / `sp_291` Army, Navy, DTX: cộng `Amount` khi `Edit=0`; RM thuộc `RentalRoomId1`, dịch vụ khác thuộc `RentalRoomId2`. Giữ số âm, không lọc doanh thu chỉ theo ngày chọn khách quay lại. Migration `2026_11_30_161000` thêm alias `Revenue`, không sửa dữ liệu bill hoặc layout.
- `UNPAID_SERVICE_BILLS` / `sp_046` cả ba biến thể: INNER JOIN detail và danh mục dịch vụ; LEFT JOIN phòng bằng `RentalRoomId2`, không OR với owner gốc. Migration `2026_11_30_163000` chỉ sửa ba JOIN này.
- SQL legacy tự lặp và SUM tiền header trên detail. Chưa được coi hiện tượng lặp này là lỗi để phân bổ lại tiền; không dùng NULLIF(TotalAmount0,0) để bù lỗi fixture/import.
- Không thay schema, FK hoặc khóa legacy; đã kiểm tra bằng dữ liệu giả lập trên MySQL riêng, chưa nghiệm thu từng dòng legacy/live.

- 2026-08-19: Thêm `user_id` nullable FK `users.id` cho người tạo bill; giữ `Username`, `CreatedUser` và `employee_code` để tương thích legacy.
- 2026-08-21: `user_id` là scalar ID của User dùng chung trong `mysql_system`; FK nội bộ tới `users` của database chi nhánh đã được loại bỏ. Không đổi dữ liệu bill hoặc cơ chế fallback username.
- 2026-08-21: `user_id` là scalar ID của User dùng chung trong `mysql_system`; FK nội bộ tới `users` của database chi nhánh đã được loại bỏ. Không đổi dữ liệu bill hoặc cơ chế fallback username.
- `DepartmentId`: lưu mã bộ phận dịch vụ `FO/HK`; mã được dùng để kiểm tra quyền thao tác, không dùng tên hiển thị.

- Legacy: `SP3000`
- Trạng thái: `Đã xác minh`
- Phụ thuộc logic: booking, phòng thuê, khách, công ty, payment.

| Legacy | Mới | Chuyển đổi |
|---|---|---|
| `Ma` | `Ma` | Giữ nguyên khóa để bảo toàn liên kết và audit. |
| `Date` | `Date` | Ngày sử dụng dịch vụ, không thay bằng ngày tạo. |
| `OpenTime` | `OpenTime` | `HH:mm`. |
| `Guest` | `Guest` | Snapshot tên tại thời điểm post. |
| `DepartmentId` | `DepartmentId` | Giữ mã legacy. |
| `ServiceId` | `ServiceId` | Giữ mã dịch vụ. |
| `DescriptionServive` | `DescriptionServive` | Giữ nguyên mô tả lịch sử. |
| `Quantity`, `Amount` | cùng tên | Giữ số liệu legacy và độ chính xác. |
| Thuế/phí/currency | cùng tên | Giữ nguyên. |
| `Edit`, `Status`, `Folio` | cùng tên | Giữ trạng thái lịch sử. |
| `PaymentID` | `PaymentId` | Map theo khóa payment được giữ hoặc bảng mapping. |
| `RegisterId1`...`CompanyId1` | cùng tên | Chủ sở hữu gốc; không cập nhật theo vị trí hiện tại. |
| `RegisterID2`...`CompanyId2` | cùng tên | Chủ sở hữu hiện tại. |
| `Pack1`, `Pack2`, `Pack3` | cùng tên | Giữ liên kết âm/chuyển và cờ kế toán. |
| `AdjustmentBillId`, `IsAdjustment` | cùng tên | Giữ audit điều chỉnh. |
| `CreatedDate`, `CreatedHour`, `CreatedUser` | cùng tên | Không thay bằng timestamp import. |
| Không có | `employee_code` | Runtime mới: mã nhân viên thao tác tạo bill; nullable để không suy diễn dữ liệu legacy. |

## Người thao tác và ca

- `Username` và `CreatedUser` tiếp tục giữ mã tài khoản theo legacy `SP3000`.
- `employee_code` lưu mã nhân viên đang đăng nhập khi runtime tạo bill mới và dùng tra `users.name` để hiển thị.
- Bill import không có mapping employee code đã xác minh phải để `employee_code = NULL`; giao diện dự phòng tra tên bằng `Username -> users.username`.
- `Ca` lưu snapshot `system_date_rolls.shift` tại lúc tạo bill; dữ liệu import giữ nguyên `SP3000.Ca`.

## Bổ sung cột legacy 2026-09-10

- Migration `backend/database/migrations/2026_09_10_130000_add_legacy_invoice_fields.php` bổ sung các cột legacy còn thiếu để giữ dữ liệu import/report: `RefId`, `NotPrint`, `VATNumber`, `Serial`, `InvoiceNumber`, các tài khoản, `BillExchangeRate`, `BillExchangeAmount`, `ParentBillId`, `UpdatedUser`, `UpdatedHour`, owner/audit ngoại tệ (`OwnerUser`, `RootOwnerUser`, `ExchangeRate1/2`, `TotalAmount1/2`, `Currency0/1/2`, `TotalAmount0`, `ConvertRate`, `ConvertAmount`, `ConvertRate2`, `ConvertAmount2`) và `IsSyncT`.
- Tất cả cột bổ sung nullable, không backfill và không thay đổi luồng tạo/post bill. Giá trị chỉ được điền khi import hoặc nghiệp vụ tương lai có nguồn đã xác minh.
- Kiểu và tên cột bám schema `SP3000`; chưa tuyên bố các cột này đã có mapping nghiệp vụ mới ngoài việc bảo toàn cột legacy.

## Cột legacy đã bổ sung trong schema mới

- `RefId`, `VATNumber`, `Serial`, `InvoiceNumber`, các account, audit user update và nhóm quy đổi ngoại tệ đã được thêm bởi migration `2026_09_10_130000_add_legacy_invoice_fields.php`.
- Các cột vẫn chỉ là vùng lưu giữ legacy; import chỉ điền khi có nguồn đã xác minh và không tự suy diễn mapping nghiệp vụ.

## Ràng buộc import

- Import bill dương/âm và quan hệ `Pack1` trong cùng batch.
- Bảo toàn phân biệt owner gốc (`...1`) và owner hiện tại (`...2`).

## Index hiệu năng báo cáo (2026-12-16)
- `service_bills_date_index` (`Date`) và `service_bills_rental_room_id1_index` (`RentalRoomId1`): tăng tốc các báo cáo tổng hợp/chi tiết doanh thu, công suất hàng ngày và Starlet (`DAILY_FRONTDESK`, `TOTAL_REVENUE`, `MANAGEMENT_REVENUE_STATISTICS`, `STARLET_ROOM_FORECAST`, `SERVICE_REVENUE_DETAIL`) mà không thay đổi khóa hay hành vi import.
- Timestamp Laravel chỉ ghi thời điểm import nếu không có cột legacy tương ứng; không thay thế audit legacy.

## Quy tắc đọc TC_BC_LT_01

- Báo cáo công nợ công ty chỉ dùng `service_bills.InvoiceId` để xác nhận invoice có bill dịch vụ.
- Không join detail `service_bills` vào result report; một invoice vẫn phải là một dòng dù có nhiều bill/dòng dịch vụ.

## Quy tắc đọc TC_BC_LT_03

- Báo cáo hóa đơn giặt ủi, bể vỡ và minibar giữ snapshot phòng gốc `housekeeping_service_bills.RoomNo`, dự phòng `NumOfRoom` nếu trống. Mã đăng ký lấy từ snapshot `housekeeping_service_bills.BookingId`, dự phòng `RegisterId1` rồi `RegisterID2`. Quy tắc hiển thị này áp dụng cả khi bill đã chuyển sang phòng hoặc đăng ký khác. `RegisterID2` và `RentalRoomId2` tiếp tục biểu thị chủ sở hữu hiện tại trong mapping import.
- `Edit=1` kết hợp `housekeeping_service_bills.BillEdit=1` xác định dòng Correct. `Status=4` là dòng hủy bị loại. Đây là quy tắc đọc báo cáo, không thay đổi import/audit bill.

## Runtime thuế/phí

- Báo cáo `EXPECTED_BREAKFAST` dùng `service_bills.Ma` để nối `late_checkins` với `room_night_bills`; chỉ `is_room_night = 1` được dùng cho nhánh late check-in.

- Dịch vụ khách sạn lấy tỷ lệ từ `hotel_services` theo `ServiceId` tại thời điểm post.
- Bill buồng phòng mới giữ tỷ lệ từng sản phẩm tại detail; header `ServiceCharge`/`SpecialTax`/`Tax` snapshot ba tỷ lệ mặc định của outlet HK tại lúc post, kể cả khi detail có các mức khác nhau. Điều chỉnh bill cũ giữ header lịch sử.
- Dòng âm chuyển/hủy sao chép snapshot thuế/phí của bill nguồn.
