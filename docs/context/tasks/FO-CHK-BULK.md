# FO-CHK-BULK · Lễ tân · Trả phòng hàng loạt

- Snapshot: `b46fea2d3b4f1d6c`
- Anchor: `Lễ tân!B246`
- Header: `4`
- Bản checklist này có tiêu đề A4:E4 và dữ liệu A246:E246. Không có ảnh nhúng trong tệp. Nếu yêu cầu dựa vào ảnh, cần kiểm tra nguồn gốc trên Sheets.
- Nguồn nghiệp vụ là `checklist.xlsx`. Bản `reports.xlsx` chỉ dùng để đối chiếu định danh bộ nguồn. Chưa xác nhận ngày xuất hoặc hai file cùng đợt. B346 trong checklist này thuộc báo cáo khác. Không suy ra yêu cầu từ file có tên row346.
- Mã nguồn hiện tại theo HEAD và diff của phiên đang chạy. Manifest cũ được lập tại pilot, chỉ dùng để kiểm tra hai bản Excel. Không áp dụng đường dẫn, checksum mã nguồn hoặc nhánh pilot cho repo đang làm.
- Đọc `.codex/docs/frontdesk_checkout/checkout_rules.md` và `checkout_message_compact.md` cùng thư mục. Giữ phạm vi phòng đã chọn, kiểm tra tiền, cọc, quyền và tình trạng phòng. Xác minh riêng việc xác nhận công nợ Master với bằng chứng PMS cũ.
- Kiểm tra `frontend/src/pages/frontdesk/CheckoutPage.vue` tại `submitCheckout` và `frontend/src/services/booking-service.js`. `previewCheckoutRooms` phân loại trước khi gọi `checkoutRoom` cho từng phòng. `checkoutBooking` là luồng trả Master riêng.
- Đối chiếu `backend/routes/api.php` và `backend/app/Http/Controllers/Api/GuestController.php` cho ba API POST dưới `/api` gồm `/bookings/{bookingId}/checkout-preview`, `/booking-rooms/{roomId}/checkout`, `/bookings/{bookingId}/checkout`. Kiểm quyền `fo.checkout` và middleware `RequireFrontDeskInvoiceMutation`.
- Đọc `backend/tests/Feature/CheckoutBusinessRulesTest.php`, `CheckoutRestoreTest.php` và `frontend/tests/checkout-*.test.js`. Thử riêng trường hợp bị loại ở preview và trường hợp có phòng lỗi sau khi phòng khác đã trả. Xem [hồi quy](../REGRESSION.md). Phạm vi thẻ này là tra cứu, chưa nghiệm thu nghiệp vụ.
