# Cách tính số liệu: Báo cáo dự đoán bán phòng, Báo cáo công suất công ty, Báo cáo chi tiết công suất công ty

Tài liệu giúp người kiểm thử biết mỗi con số trên 3 báo cáo được lấy từ bảng nào, tính theo công thức gì, và tự chạy câu truy vấn để đối chiếu.

**Câu truy vấn để tự chạy**: file `docs/sql/TRUY_VAN_KIEM_TRA_BAO_CAO.txt` (dán vào Adminer › Câu lệnh SQL, chỉ đọc dữ liệu).

| Câu | Dùng để |
|---|---|
| 1 | Dự đoán bán phòng: mỗi dòng là một khoản tiền (phòng, mã đăng ký, số bill, số tiền, cộng vào cột nào). Dòng `>>> TỔNG NGÀY` bằng cột Doanh Thu của ngày đó |
| 2 | Công suất công ty: mỗi dòng là một booking (một phòng) trong một ngày. Dòng `>>> TỔNG CÔNG TY` bằng dòng công ty trên báo cáo, `>>> TỔNG BÁO CÁO` bằng dòng tổng |
| 3 | Chi tiết công suất công ty: từng booking, cột "Nguồn số liệu" cho biết lấy từ đâu |

Mỗi câu là một khối độc lập: sửa ngày ở phần `tham_so` đầu câu rồi bấm Thực hiện. Cả 3 câu đã được đối chiếu ra đúng số với báo cáo.

Tên store: `rpt_room_forecast` (thay sp_023), `rpt_company_occupancy` (thay SP_055 / Sp1600), `rpt_company_occupancy_detail` (thay Sp_078).

---

## 0. Quy ước chung cho cả 3 báo cáo

### 0.1. Ngày hệ thống quyết định ngày nào là "quá khứ", ngày nào là "tương lai"

Ngày hệ thống là ngày nghiệp vụ hiện hành của PMS (ngày hiện ở góc phải trên cùng), không phải ngày máy tính. Lấy theo thứ tự:

1. Cấu hình `hotel_configs.name = 'SystemDate'`
2. Nếu không có: dòng mới nhất của `system_date_rolls` (lịch sử Sang ngày)
3. Nếu vẫn không có: ngày máy chủ

| Loại ngày | Báo cáo dự đoán bán phòng | Báo cáo công suất công ty / chi tiết |
|---|---|---|
| Ngày **trước** ngày hệ thống (đã Sang ngày) | Tiền đã post thực tế (`service_bills`) | Bảng chụp lúc Sang ngày (`night_audit_company_occupancy_snapshots`) |
| Ngày hệ thống (hôm nay) và **tương lai** | Tiền đã post + tiền dự kiến của các đêm chưa post | Như Dự đoán bán phòng: bill đã post của ngày đó + tiền dự kiến của phòng chưa post |

Ngày chọn trước ngày bắt đầu vận hành (`hotel_configs.name = 'OperationDate'`) sẽ bị bỏ, báo cáo bắt đầu từ ngày vận hành.

### 0.2. Booking và phòng được tính

- Không tính booking đã xóa (`bookings.deleted_at` có giá trị), booking hủy tổng (`bookings.status = 3`), booking No-show (`bookings.status = 4`).
- Không tính booking có tình trạng đăng ký không giữ phòng (`registration_statuses.is_availability = 0`, ví dụ Waiting/Cancelled).
- Không tính phòng nội bộ (`rooms.is_internal = 1`) và phòng ảo (số phòng bắt đầu bằng `0`).
- Trạng thái phòng (`booking_rooms.status`): 0 = Đăng ký, 1 = Đang ở, 2 = Đã trả, 3 = Hủy, 100 = Phòng cũ đã chuyển sang phòng khác.

### 0.3. Bộ lọc "Người dùng / Người bán"

Khi chọn một người, báo cáo **chỉ lấy booking có người bán (`bookings.sales_person`) hoặc người tạo (`bookings.created_by`) là người đó**. Báo cáo dự đoán bán phòng tính thêm cả bill do người đó post. Muốn xem toàn khách sạn thì để trống ô này.

> Ví dụ: chọn `demonavy` mà không có booking nào do `demonavy` bán/tạo trong ngày thì toàn bộ báo cáo ra 0, chỉ còn cột "Phòng có thể bán".

### 0.4. Cấu hình ảnh hưởng đến số tiền (`hotel_configs`)

| Tên cấu hình | Ý nghĩa | Mặc định nếu không khai báo |
|---|---|---|
| `Revenue` | Các mã dịch vụ được cộng vào Doanh thu phòng | `RM,EB,ER,LO,TB,DN,GN,HN,HT,LH,MR,MS,NB,TO,WS,EI` |
| `RevenueER` | Các mã dịch vụ được tính là phụ thu (ER) | `ER,LO,TB,DN,GN,HN,HT,LH,MR,MS,NB,TO,WS,EI` |
| `AverageRoomRateIncludedOthersRoomRevenue` | Giá phòng trung bình có cộng các khoản ngoài tiền phòng không (1 = có) | Dự đoán bán phòng: 0; Công suất công ty: 1 |
| `FocBaoGomCompliment` | Mã giá `CP` có được tính là phòng miễn phí không (chỉ Công suất công ty) | 0 |

Giá ăn sáng người lớn / trẻ em: `hotel_settings.breakfast_adult_rate`, `hotel_settings.breakfast_child_rate`.

---

## 1. Báo cáo dự đoán bán phòng (`rpt_room_forecast`)

Mỗi dòng là một ngày `d` trong khoảng đã chọn. Mỗi phòng đặt (`booking_rooms`) được xét theo ngày đến, ngày đi của chính dòng đó.

### 1.1. Các cột số lượng

| Cột | Cách tính cho ngày `d` |
|---|---|
| **P.Đi / K.Đi** | Phòng trạng thái 0, 1, 2 có `departure_date = d`. K.Đi = tổng `adults + children_qty` của các phòng đó |
| **P.Đến / K.Đến** | Phòng trạng thái 0, 1, 2 có ngày đến thật `= d`. Ngày đến thật là ngày sớm nhất trong `arrival_date`, `actual_arrival_date` và ngày đến của phòng cũ trước khi chuyển sang phòng này (`booking_rooms.move_room`). Phòng chuyển giữa chừng **không** được tính là phòng đến mới |
| **P.Ở / K.Ở** | Phòng có `arrival_date <= d < departure_date`. Phòng ở trong ngày (ngày đến = ngày đi) chỉ được tính khi là Day use hoặc đã post 1 đêm tiền phòng RM ngày đó |
| **Nội bộ** (HU) | Trong số P.Ở: phòng nội bộ hoặc mã giá `HU` |
| **Phòng MP** (FOC) | Trong số P.Ở, trừ Nội bộ: giá phòng `rate = 0` hoặc mã giá bắt đầu bằng `FOC` |
| **P.Bán** | `P.Ở − Nội bộ` |
| **Phòng có thể bán** | Ngày **trước** ngày hệ thống: số chụp lúc Sang ngày (`night_audit_room_sales_forecast_snapshots.room_available`; lọc loại phòng thì lấy `night_audit_room_type_snapshots`). Ngày hôm nay, tương lai, hoặc có lọc Khu vực: `số phòng kinh doanh − số phòng khóa OOO ngày d` (`room_locks`, `lock_type = 'OOO'`, còn hiệu lực) |

### 1.2. Doanh thu (cột Doanh Thu; khi bật "Hiển thị chi tiết doanh thu" thì tách ra RM, RMDay, EB, ER)

Doanh thu ngày `d` = **phần đã post** + **phần dự kiến**.

**Phần đã post**: lấy từ `service_bills` có ngày bill = `d`. Ngày bill là `room_night_bills.date`, nếu không có thì `service_bills.Date`. Chỉ lấy bill còn hiệu lực (`Edit = 0`, `Status <> 3`).

| Thành phần | Lấy từ |
|---|---|
| RM | Bill mã `RM` của phòng không phải Day use |
| RMDay | Bill mã `RM` của phòng Day use |
| EB | Bill mã `EB` |
| ER | Bill có mã thuộc cấu hình `RevenueER` (cộng thêm EB nếu EB nằm trong `Revenue`) |
| Khác | Bill có mã thuộc `Revenue` nhưng không phải RM/EB |

**Phần dự kiến**: chỉ tính khi ngày `d` ≥ ngày hệ thống, **hoặc** ngày `d` chưa có bill nào được post. Mỗi phòng đang ở ngày `d` mà **chưa có bill RM ngày đó** được cộng:

- Tiền phòng = dịch vụ RM chưa post của phòng trong ngày `d` (`booking_room_services`, `service_code = 'RM'`, `is_posted = 0`). Nếu không có thì lấy giá phòng `booking_rooms.rate`; mã giá `FOC`/`HU` tính 0.
- Giường phụ (nếu chưa post EB) = dịch vụ EB chưa post trong ngày, không có thì `extra_bed_rate × extra_bed_qty`.
- Phụ thu và các khoản khác = dịch vụ chưa post trong ngày `d` của `booking_room_services` theo mã cấu hình.

**Tắt "Doanh thu phòng bao gồm ăn sáng"**:

- Bill đã post: trừ `room_night_bills.breakfast_amount`. Nếu không có thì trừ tổng dòng `BF` trong `service_bill_details` của bill.
- Phần dự kiến: trừ `adults × giá ăn sáng người lớn + children_qty × giá ăn sáng trẻ em`, chỉ với phòng có ăn sáng.

**Doanh Thu** = (RM + RMDay, nếu `RM` có trong `Revenue`) + (EB, nếu `EB` có trong `Revenue`) + Khác.

### 1.3. Các cột tỉ lệ

| Cột | Công thức |
|---|---|
| Giá phòng TB (w/o HU) | `(RM + RMDay) / P.Bán`. Nếu `AverageRoomRateIncludedOthersRoomRevenue = 1` thì tử số là Doanh Thu |
| Giá phòng TB (w/o HU,FOC) | Tử số như trên, chia cho `P.Bán − Phòng MP` |
| Công suất | `P.Ở / Phòng có thể bán × 100` |
| Công suất (w/o HU,FOC) | `(P.Ở − Nội bộ − Phòng MP) / Phòng có thể bán × 100` |
| DThu/Tổng phòng (RevPAR) | `Doanh Thu / Phòng có thể bán` |

Làm tròn: tiền làm tròn đến đồng, tỉ lệ làm tròn 2 chữ số thập phân.

### 1.4. Câu truy vấn đối chiếu

Xem `docs/sql/TRUY_VAN_KIEM_TRA_BAO_CAO.txt` (câu 1).

---

## 2. Báo cáo công suất công ty (`rpt_company_occupancy`)

Mỗi dòng là một công ty (booking không có công ty gộp vào **KHÁCH LẺ**). Nếu chọn "Nhóm theo" ngày / thị trường / nguồn khách thì tách thêm theo nhóm đó.

### 2.1. Nguồn dữ liệu theo từng ngày trong khoảng chọn

**Ngày trước ngày hệ thống**: đọc bảng `night_audit_company_occupancy_snapshots`. Bảng này được ghi **lúc Sang ngày** từ các bill của ngày đóng sổ, mỗi booking một dòng:

| Cột trong snapshot | Lấy từ bill (`service_bills` của ngày đóng sổ) |
|---|---|
| `room_revenue` | Bill có mã thuộc `Revenue` (trừ EB và mã ER) |
| `extra_bed_revenue` | Bill mã `EB` |
| `extra_rollaway_revenue` | Bill có mã thuộc `RevenueER` |
| `fb_revenue` | Bill có bộ phận `DepartmentId = 'FB'` |
| `other_revenue` | Các bill còn lại (gồm bill ăn sáng `BF` post riêng, minibar, giảm giá...) |
| `breakfast_revenue` | `room_night_bills.breakfast_amount`, không có thì tổng dòng `BF` của bill |
| `room_night` | Số bill tiền phòng là 1 đêm (`room_night_bills.is_room_night = 1`) |
| `foc_room_nights` | Đêm phòng có mã giá bắt đầu `FOC`, hoặc giá đêm = 0 (`CP` nếu bật `FocBaoGomCompliment`) |
| `hu_room_nights` | Đêm phòng có mã giá `HU` |
| `original_total` | Giá gốc (`OriginalAmount`) của các dòng chi tiết tiền phòng |

> **Quan trọng khi kiểm thử**: số liệu ngày quá khứ là con số **tại thời điểm Sang ngày**. Sửa, chuyển hoặc xóa bill của ngày cũ **sau** khi đã Sang ngày thì báo cáo này không đổi, còn Báo cáo dự đoán bán phòng (đọc bill trực tiếp) sẽ đổi. Ngày chưa từng Sang ngày thì không có dữ liệu quá khứ.

**Ngày hệ thống và tương lai**: giống Báo cáo dự đoán bán phòng và hệ thống cũ (`func_store148` → `func_054`), mỗi phòng mỗi ngày `d` gồm 2 phần:

1. **Bill đã post cho ngày `d`** (`service_bills`, ngày = `room_night_bills.date`, không có thì `service_bills.Date`): phân loại giống bảng snapshot ở trên (tiền phòng, giường phụ, phụ thu, F&B, khác; bill RM là 1 đêm phòng).
2. **Tiền dự kiến** của phòng đặt (`booking_rooms`, trạng thái khác 3 và 100, `arrival_date <= d < departure_date`; Day use tính 1 đêm vào ngày đến), **kể cả phòng chưa xếp số phòng**:
   - Phòng chưa có bill RM trong ngày `d`: 1 đêm phòng, tiền phòng = dịch vụ `RM` chưa post của ngày `d` (`booking_room_services`, `is_posted = 0`), không có thì `booking_rooms.rate` (mã giá `FOC`/`HU` tính 0). Tắt "bao gồm ăn sáng" thì trừ dịch vụ `BF` chưa post của ngày `d`.
   - Phòng chưa có bill EB trong ngày `d`: giường phụ = dịch vụ `EB` chưa post, không có thì `extra_bed_rate × extra_bed_qty`.
   - Phụ thu, F&B, khác = dịch vụ chưa post của ngày `d` theo mã `RevenueER`, bộ phận `FB`, các mã còn lại.
   - FOC = mã giá bắt đầu `FOC` hoặc tiền phòng = 0; HU = mã giá `HU`.

**Phòng có thể bán của khoảng chọn** = tổng phòng có thể bán từng ngày:

- Ngày quá khứ: `night_audit_company_occupancy_daily_snapshots.room_available`, là số chụp lúc Sang ngày.
- Ngày hôm nay và tương lai: số phòng kinh doanh − số phòng khóa OOO ngày đó.

### 2.2. Các cột

| Cột | Công thức (cộng dồn trên các ngày của dòng) |
|---|---|
| Số phòng | Cộng số phòng của từng ngày (1 phòng ở 3 ngày tính 3) |
| Đêm phòng | Tổng đêm phòng |
| Số khách | Cộng số khách của từng ngày (người lớn + trẻ em + em bé) |
| Đêm khách | Tổng `(người lớn + trẻ em) × đêm` |
| FOC / HU | Tổng đêm FOC / đêm HU |
| Công suất % | `Đêm phòng / Phòng có thể bán của khoảng chọn × 100` (nhóm theo ngày thì chia cho phòng có thể bán của ngày đó) |
| Doanh thu phòng | Tiền phòng + giường phụ + phụ thu |
| F&B, Khác | Như mục 2.1 |
| Tổng doanh thu | Doanh thu phòng + F&B + Khác |
| % doanh thu | `Tổng doanh thu của dòng / Tổng doanh thu tất cả dòng × 100` |
| Giá TB | `(Doanh thu phòng + Khác nếu AverageRoomRateIncludedOthersRoomRevenue = 1) / (Đêm phòng − HU)` |
| ADR thực tế | `Tiền phòng (không gồm giường phụ, phụ thu) / Đêm phòng` |
| ADR gốc (Rack) | `Giá gốc / (Đêm phòng − FOC − HU)` |

### 2.3. Câu truy vấn đối chiếu

Xem `docs/sql/TRUY_VAN_KIEM_TRA_BAO_CAO.txt` (câu 2).

---

## 3. Báo cáo chi tiết công suất công ty (`rpt_company_occupancy_detail`)

Mỗi dòng là một booking. Dùng chung nguồn với mục 2: ngày quá khứ đọc snapshot, ngày hôm nay và tương lai đọc bill đã post + tiền dự kiến. Một booking ở vắt qua ngày hệ thống sẽ ra **2 dòng**, một dòng phần đã qua và một dòng phần còn lại.

| Cột | Phần quá khứ (snapshot) | Phần hôm nay / tương lai (đặt phòng) |
|---|---|---|
| Số đêm | Số đêm của booking **nằm trong khoảng chọn** | Số đêm phòng nhiều nhất của 1 phòng trong booking |
| Số phòng | Số phòng có đêm phòng trong ngày | Số phòng có đêm phòng |
| Đêm phòng | Tổng `room_night` các ngày | Như mục 2.1 (bill RM đã post + đêm dự kiến) |
| Đêm khách | Tổng `guest_night` | Như mục 2.1 |
| Doanh thu phòng | Tiền phòng + giường phụ + phụ thu đã chụp | Tiền phòng + giường phụ + phụ thu như mục 2.1 |
| F&B, Khác | Theo snapshot | Như mục 2.1 |
| Giá TB | `Doanh thu phòng / Đêm phòng` | như bên trái |
| Giá TB gốc | `Giá gốc / Đêm phòng` | như bên trái |

Dòng không có đêm phòng và không có doanh thu sẽ bị ẩn.

Câu truy vấn đối chiếu: `docs/sql/TRUY_VAN_KIEM_TRA_BAO_CAO.txt` (câu 3).

---

## 4. Vì sao số liệu giữa các báo cáo có thể lệch nhau

| Tình huống | Dự đoán bán phòng | Công suất công ty |
|---|---|---|
| Sửa / chuyển / xóa bill của ngày đã Sang ngày | Đổi theo bill mới | Giữ số lúc Sang ngày |
| Ngày quá khứ chưa Sang ngày | Có số (đọc bill trực tiếp) | Không có dữ liệu |
| Đếm đêm phòng | Đếm phòng ở (`P.Ở`) | Đếm bill RM 1 đêm phòng + đêm dự kiến. Bill RM post cho ngày phòng không còn ở vẫn được đếm |
| Tổng doanh thu | Chỉ mã doanh thu phòng (`Revenue`) | Gồm cả F&B và Khác (minibar, ăn sáng post riêng, giảm giá...). So **Doanh thu phòng** với Doanh Thu của Dự đoán bán phòng |
| Bộ lọc người bán | Theo người bán/người tạo booking **hoặc người post bill** | Theo người bán/người tạo booking |

Khi đối chiếu chéo nên chọn cùng khoảng ngày, để trống bộ lọc Người bán, và chọn ngày quá khứ đã Sang ngày mà chưa sửa bill sau đó.
