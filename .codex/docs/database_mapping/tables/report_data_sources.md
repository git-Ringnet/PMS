# `report_data_sources`

- Ownership: Branch DB; metadata runtime procedure/field của báo cáo.
- `2026_11_30_161000`: thêm field `Revenue` kiểu `number`, không nullable, nếu thiếu trên datasource có `object_name=rpt_returning_guests`; giữ field tùy chỉnh và tham số. Chỉ bổ sung output đọc từ bill, không thay khóa import hoặc template. MySQL sandbox đã gọi procedure ở cả hai chế độ; chưa rollout chi nhánh.
- Legacy mapping: `Chưa xác minh`; không dùng bảng này làm khóa import.
- Migration `2026_11_26_160000` chỉ đổi kiểu metadata output `ProductType` thành chuỗi và thêm `ProductTypeId` cho `LAUNDRY_INVOICES_BY_PRODUCT`/`BREAKAGE_INVOICES_BY_PRODUCT`. Hai field này lấy từ `product_categories.name` và `housekeeping_service_bill_details.ProductGroupId` đã có; không thay schema bảng nghiệp vụ, FK hoặc dữ liệu import.
