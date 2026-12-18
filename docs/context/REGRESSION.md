# PMS · Kiểm thử hồi quy

## Trước khi sửa

- Đọc [quy tắc mở phiên](START.md) và [hướng dẫn dùng công cụ](USAGE.md). Ghi nhánh, HEAD, `git status --short`, mã task và người phụ trách. Với Excel, đối chiếu phiên bản, tab, ô, ảnh và ghi chú. Số dòng có thể thay đổi giữa các bản xuất.
- Xác minh hành vi PMS cũ từ tài liệu tab và bằng chứng gốc. Tra lịch sử sửa lỗi bằng `git log -n 5 --oneline -- <file>`, memory, nhật ký và test cũ. Ghi riêng điểm chưa thống nhất.
- Lần theo màn hình → service → route và quyền → controller → dữ liệu. Tìm ngược các nơi gọi, kể cả module khác. Trước khi sửa file chung, nêu tác động đến task và các file khác, kể cả khi dự kiến không ảnh hưởng, rồi chờ duyệt.
- Khi nhiều agent cùng làm, phân công theo file và luồng. Nếu cùng đụng một file hoặc hợp đồng API, thống nhất một người sửa. Dùng dữ liệu giả, tách DB, cache và dịch vụ thử nghiệm giữa các lượt chạy.

## Trình tự kiểm thử

1. **Lấy mốc.** Chạy test cũ liên quan trên bản trước sửa. Ghi lệnh, số ca thực chạy và lỗi có sẵn. Với Laravel, kiểm tra cấu hình thực tế của mọi kết nối, gồm system và tenant. Các test dùng `RefreshDatabase` chỉ chạy trên DB thử riêng, dù `backend/phpunit.xml` khai báo SQLite `:memory:`.
2. **Tái hiện.** Viết ca mới cho lỗi, chạy trên bản chưa sửa và xác nhận sai đúng hành vi cần sửa. Thiếu dependency, lỗi môi trường hoặc không tìm thấy test chưa chứng minh đã tái hiện lỗi.
3. **Sửa và chạy lại.** Chạy lại chính ca lỗi và bộ test mốc. Giữ ca mới, không bỏ qua hoặc nới điều kiện để test đạt. Nếu chỉ kiểm thủ công được, ghi rõ thao tác, kỳ vọng và kết quả trước/sau.
4. **Kiểm tra tác động.** Với route, quyền và service, thử nơi gọi cũ, cả trường hợp được phép và bị từ chối. Với UI chung, kiểm các màn hình liên quan, lưu rồi mở lại và chạy build. Với DB, import hoặc tiền, đối chiếu dữ liệu trước/sau, tổng tiền, lỗi giữa chừng và thử lại không ghi trùng.
5. **Kiểm tra bản tích hợp.** Sau khi gộp thay đổi, kiểm tra lại HEAD, diff và file mới. Chạy lại các ca liên quan trên bản tích hợp với dữ liệu thử riêng. Mở rộng sang cả bộ frontend và backend nếu chưa xác định hết nơi gọi.

## Ví dụ · [Trả phòng hàng loạt](tasks/FO-CHK-BULK.md)

- Theo dõi `CheckoutPage.vue:submitCheckout` → `booking-service.js:previewCheckoutRooms` → `backend/routes/api.php` → `GuestController::previewCheckoutRooms`. Kiểm quyền `fo.checkout` và `RequireFrontDeskInvoiceMutation`. Trả từng phòng dùng `checkoutRoom`, trả Master dùng `checkoutBooking`.
- Giữ hai ca 546/547 trong `CheckoutBusinessRulesTest`. Khách còn bill chưa trả bị chặn và giữ nguyên trạng thái. Khách không nợ vẫn có thể trả lẻ khi người cùng phòng còn nợ.
- `checkout-single-guest-547.test.js` chỉ so chuỗi mã nguồn. `ActivityLogPrefixTest` kiểm số bản ghi nhật ký. Cần kiểm thêm hành vi nhiều phòng qua giao diện, yêu cầu API và trạng thái sau khi tải lại.

| Tình huống cần thử | Kết quả cần kiểm |
|---|---|
| Chọn A, B. Không chọn C. Preview loại B. | Chỉ gửi yêu cầu trả A. B, C và Master không bị trả nhầm. |
| A, B đều hợp lệ. A thành công, B lỗi khi gửi. | Thông báo đúng số phòng, tải lại đúng trạng thái, thử lại B không ghi trùng A. |
| Không phòng hợp lệ hoặc thiếu quyền | Không thay đổi dữ liệu. Kiểm cả API và giao diện sau khi mở lại. |
| Master còn nợ | Đối chiếu bước xác nhận với PMS cũ và `.codex/docs/frontdesk_checkout/checkout_rules.md` trước khi chốt kỳ vọng. |

Các lệnh tham khảo sau khi xác minh môi trường thử riêng

```powershell
# Từ backend/
php artisan test --filter=CheckoutBusinessRulesTest
php artisan test --filter="CheckoutRestoreTest|ActivityLogPrefixTest|Row470DayUseCheckoutAvailabilityTest"
php artisan route:list --path=api

# Từ frontend/
node --test tests/checkout-status.test.js tests/checkout-single-guest-547.test.js tests/checkout-realtime-tabs.test.js
npm run build
```

## Bàn giao

- Ghi mã task, HEAD, nguồn, nguyên nhân, file và nơi gọi, hành vi cần giữ, lệnh và số ca trước/sau, kết quả trên bản tích hợp và phần còn thiếu. Phân loại từng mục **Đạt / Lỗi / Chưa chạy / Bị chặn**. Không ghi thông tin khách hoặc bí mật.
- Trong phạm vi đã duyệt, cập nhật tài liệu tab, `.codex/PROJECT_MEMORY.md` (Current Status, Recent Changes, Known Risks) và `.agents/DAILY_LOG.md`. Chỉ commit hoặc push khi được cho phép.
