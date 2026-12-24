# Cách tính số liệu: Báo cáo dự đoán bán phòng, Báo cáo công suất công ty, Báo cáo chi tiết công suất công ty

Tài liệu giúp người kiểm thử biết mỗi con số trên 3 báo cáo được lấy từ bảng nào, tính theo công thức gì, và tự chạy câu truy vấn để đối chiếu.

**Câu truy vấn để tự chạy**: file `docs/sql/TRUY_VAN_KIEM_TRA_BAO_CAO.txt` (dán vào Adminer › Câu lệnh SQL, chỉ đọc dữ liệu).

| Phần | Dùng để |
|---|---|
| Công suất công ty | Mỗi dòng là một khoản tiền của một phòng trong một ngày, cột "Nguồn" cho biết lấy từ đâu. Dòng `>>> TỔNG CÔNG TY` bằng dòng công ty trên báo cáo, `>>> TỔNG BÁO CÁO` bằng dòng tổng |
| Chi tiết công suất công ty | Từng booking |
| Dự đoán bán phòng | Mỗi dòng là một khoản tiền (phòng, mã đăng ký, số bill, số tiền, cộng vào cột nào). Dòng `>>> TỔNG NGÀY` bằng cột Doanh Thu của ngày đó |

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
| Ngày **trước** ngày hệ thống (đã Sang ngày) | Tiền đã post thực tế (`service_bills`) | Tiền đã post thực tế (`service_bills`), giống Dự đoán bán phòng. Riêng Phòng có thể bán lấy số chụp lúc Sang ngày |
| Ngày hệ thống (hôm nay) và **tương lai** | Tiền đã post + tiền dự kiến của các đêm chưa post | Như Dự đoán bán phòng: bill đã post của ngày đó + tiền dự kiến của phòng chưa post |

Ngày chọn trước ngày bắt đầu vận hành (`hotel_configs.name = 'OperationDate'`) sẽ bị bỏ, báo cáo bắt đầu từ ngày vận hành.

### 0.2. Booking và phòng được tính

- Không tính booking đã xóa (`bookings.deleted_at` có giá trị), booking hủy tổng (`bookings.status = 3`).
- Booking No-show (`bookings.status = 4`) và booking có tình trạng đăng ký không giữ phòng (`registration_statuses.is_availability = 0`): không tính đêm phòng, khách, tiền dự kiến. **Riêng bill tiền phòng đã post (tiền phạt không đến) vẫn tính vào doanh thu phòng**, như hệ thống cũ (sp_023, sp_055, sp_078).
- Bill tiền phòng đã chuyển sang phòng khác vẫn thuộc phòng gốc (`service_bills.RentalRoomId1`), tức vẫn thuộc booking và công ty gốc.
- Không tính phòng nội bộ (`rooms.is_internal = 1`) và phòng ảo (số phòng bắt đầu bằng `0`).
- Trạng thái phòng (`booking_rooms.status`): 0 = Đăng ký, 1 = Đang ở, 2 = Đã trả, 3 = Hủy, 100 = Phòng cũ đã chuyển sang phòng khác.

### 0.3. Bộ lọc "Người dùng / Người bán"

Khi chọn một người, báo cáo **chỉ lấy booking có người bán (`bookings.sales_person`) hoặc người tạo (`bookings.created_by`) là người đó**. Báo cáo dự đoán bán phòng tính thêm cả bill do người đó post. Muốn xem toàn khách sạn thì để trống ô này.

> Ví dụ: chọn `demonavy` mà không có booking nào do `demonavy` bán/tạo trong ngày thì toàn bộ báo cáo ra 0, chỉ còn cột "Phòng có thể bán".

### 0.4. Cấu hình ảnh hưởng đến số tiền (`hotel_configs`)

Cả 3 báo cáo xếp doanh thu theo cùng 2 thông số `Revenue` và `RevenueER`. Đổi thông số thì số của **cả ngày cũ lẫn ngày tới** đổi theo.

| Tên cấu hình | Ý nghĩa | Mặc định nếu không khai báo |
|---|---|---|
| `Revenue` | Các mã dịch vụ được cộng vào Doanh thu phòng. Mã không có ở đây (kể cả giường phụ `EB`) nằm ở cột Khác / F&B của Công suất công ty, không có trong Dự đoán bán phòng | Dự đoán bán phòng: `RM,EB,ER,LO,TB,DN,GN,HN,HT,LH,MR,MS,NB,TO,WS,EI`; Công suất công ty: `RM`. **Phải khai báo thì các báo cáo mới khớp nhau** |
| `RevenueER` | Trong các mã của `Revenue`, mã nào là phụ thu (tách cột ER). Mã chỉ có ở đây mà không có trong `Revenue` thì **không** tính vào doanh thu phòng | Dự đoán bán phòng: `ER,LO,TB,DN,GN,HN,HT,LH,MR,MS,NB,TO,WS,EI`; Công suất công ty: `ER` |
| `AverageRoomRateIncludedOthersRoomRevenue` | Tử số của giá phòng trung bình: 1 = toàn bộ doanh thu phòng (mọi mã trong `Revenue`), 0 = chỉ tiền phòng `RM`. Không bao giờ cộng cột Khác / F&B | Dự đoán bán phòng: 0; Công suất công ty: 1 |
| `FocBaoGomCompliment` | Mã giá `CP` có được tính là phòng miễn phí không (chỉ Công suất công ty) | 0 |

Giá ăn sáng người lớn / trẻ em: `hotel_configs` tên `BreakfastRateLon`, `BreakfastRateChild`; không khai báo thì lấy `hotel_settings.breakfast_adult_rate`, `hotel_settings.breakfast_child_rate`.

---

## 1. Báo cáo dự đoán bán phòng (`rpt_room_forecast`)

Mỗi dòng là một ngày `d` trong khoảng đã chọn. Mỗi phòng đặt (`booking_rooms`) được xét theo ngày đến, ngày đi của chính dòng đó.

### 1.1. Các cột số lượng

| Cột | Cách tính cho ngày `d` |
|---|---|
| **P.Đi / K.Đi** | Phòng trạng thái 0, 1, 2 có `departure_date = d`. K.Đi = tổng `adults + children_qty` của các phòng đó |
| **P.Đến / K.Đến** | Tính theo **phòng gốc**, vào ngày khách đến thật (trạng thái 0, 1, 2 và phòng gốc đã chuyển đi). Phòng có được do chuyển phòng hoặc tách khách sang **không** tính là phòng đến. Gộp vào phòng có sẵn: cả hai phòng vẫn tính phòng đến theo ngày đến của mình, khách gộp sang chỉ tính ở phòng gốc. K.Đến = người lớn + trẻ em lúc đến |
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
| ER | Bill có mã thuộc cấu hình `RevenueER`, cộng thêm EB nếu EB nằm trong `Revenue`. EB chỉ cộng 1 lần dù khai ở cả `Revenue` lẫn `RevenueER` |
| Khác | Bill có mã thuộc `Revenue` nhưng không phải RM/EB |

**Phần dự kiến**: chỉ tính khi ngày `d` ≥ ngày hệ thống. Mỗi phòng đang ở ngày `d` mà **chưa có bill RM ngày đó** được cộng:

- Tiền phòng = dịch vụ RM chưa post của phòng trong ngày `d` (`booking_room_services`, `service_code = 'RM'`, chưa có số bill và chưa có giờ post). Nếu không có thì lấy giá phòng `booking_rooms.rate`; mã giá `FOC`/`HU` tính 0. Phòng theo giờ đã trả thì không còn tiền dự kiến.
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

Xem `docs/sql/TRUY_VAN_KIEM_TRA_BAO_CAO.txt` (phần Dự đoán bán phòng).

---

## 2. Báo cáo công suất công ty (`rpt_company_occupancy`)

Mỗi dòng là một công ty (booking không có công ty gộp vào **KHÁCH LẺ**). Nếu chọn "Nhóm theo" ngày / thị trường / nguồn khách thì tách thêm theo nhóm đó.

### 2.1. Nguồn dữ liệu theo từng ngày trong khoảng chọn

Giống Báo cáo dự đoán bán phòng và hệ thống cũ (`func_store148` → `func_054`), mỗi phòng mỗi ngày `d` gồm 2 phần:

**1. Bill đã post cho ngày `d`** (cả ngày cũ lẫn ngày tới): `service_bills`, ngày = `room_night_bills.date`, không có thì `service_bills.Date`.

| Khoản | Bill nào |
|---|---|
| Tiền phòng | Mã có trong `Revenue`, trừ `EB` và mã phụ thu |
| Giường phụ | Mã `EB`, khi `EB` có trong `Revenue` |
| Phụ thu | Mã có trong cả `Revenue` và `RevenueER` |
| F&B | Mã không có trong `Revenue`, bộ phận `DepartmentId = 'FB'` |
| Khác | Các bill còn lại (ăn sáng `BF` post riêng, minibar, giảm giá, `EB` khi không khai báo trong `Revenue`...) |
| Đêm phòng | Bill `RM` là 1 đêm (`room_night_bills.is_room_night = 1`) của booking có giữ phòng |
| FOC | Đêm phòng có mã giá bắt đầu `FOC`, hoặc giá đêm = 0 (`CP` nếu bật `FocBaoGomCompliment`) |
| HU | Đêm phòng có mã giá `HU` |
| Giá gốc | `OriginalAmount` của các dòng chi tiết tiền phòng |

**2. Tiền dự kiến**, chỉ khi ngày `d` ≥ ngày hệ thống: phòng đặt (`booking_rooms`, trạng thái khác 3 và 100, `arrival_date <= d < departure_date`; Day use tính 1 đêm vào ngày đến), **kể cả phòng chưa xếp số phòng**:

- Phòng chưa có bill RM trong ngày `d`: 1 đêm phòng, tiền phòng = dịch vụ `RM` chưa post của ngày `d` (`booking_room_services`, chưa có số bill và chưa có giờ post), không có thì `booking_rooms.rate`; mã giá `FOC`/`HU` tính 0. Phòng theo giờ đã trả thì không còn tiền dự kiến.
- Phòng chưa có bill EB trong ngày `d`: giường phụ = dịch vụ `EB` chưa post, không có thì `extra_bed_rate × extra_bed_qty`.
- Các dịch vụ chưa post khác của ngày `d`: xếp cột như bảng trên.

**Bỏ chọn "bao gồm ăn sáng"** (chỉ báo cáo tổng, báo cáo chi tiết không có ô này): bill đã post trừ `room_night_bills.breakfast_amount`, không có thì trừ dòng `BF` của bill; phần dự kiến trừ số người lớn × giá ăn sáng người lớn + tiền ăn sáng trẻ em, chỉ với phòng có ăn sáng.

> **Khi kiểm thử**: sửa, chuyển hoặc xóa bill của ngày đã Sang ngày, hoặc đổi thông số `Revenue`, thì cả 3 báo cáo cùng đổi theo. Trước ngày 24/12/2026, Công suất công ty giữ số chụp lúc Sang ngày nên lệch với Dự đoán bán phòng.

**Phòng có thể bán của khoảng chọn** = tổng phòng có thể bán từng ngày:

- Ngày quá khứ: `night_audit_company_occupancy_daily_snapshots.room_available`, là số chụp lúc Sang ngày.
- Ngày hôm nay và tương lai: số phòng kinh doanh − số phòng khóa OOO ngày đó.

### 2.2. Các cột

| Cột | Công thức (cộng dồn trên các ngày của dòng) |
|---|---|
| Số phòng | Cộng số phòng của từng ngày (1 phòng ở 3 ngày tính 3) |
| Đêm phòng | Tổng đêm phòng |
| Số khách | Cộng số người lớn của từng ngày (không tính trẻ em, em bé) |
| Đêm khách | Tổng `người lớn × đêm` |
| FOC / HU | Tổng đêm FOC / đêm HU |
| Công suất % | `Đêm phòng / Phòng có thể bán của khoảng chọn × 100` (nhóm theo ngày thì chia cho phòng có thể bán của ngày đó) |
| Doanh thu phòng | Tiền phòng + giường phụ + phụ thu = mọi mã trong `Revenue`, bằng cột Doanh Thu của Dự đoán bán phòng |
| F&B, Khác | Như mục 2.1 |
| Tổng doanh thu | Doanh thu phòng + F&B + Khác |
| % doanh thu | `Tổng doanh thu của dòng / Tổng doanh thu tất cả dòng × 100` |
| Giá TB | `Tử số / (Đêm phòng − HU)`. Tử số = Doanh thu phòng nếu `AverageRoomRateIncludedOthersRoomRevenue = 1`, ngược lại chỉ tiền phòng `RM` (không gồm tiền phạt không đến) |
| ADR thực tế | `Tiền phòng RM (không gồm giường phụ, phụ thu, tiền phạt không đến) / Đêm phòng` |
| ADR gốc (Rack) | `Giá gốc / (Đêm phòng − FOC − HU)` |

### 2.3. Câu truy vấn đối chiếu

Xem `docs/sql/TRUY_VAN_KIEM_TRA_BAO_CAO.txt` (phần Công suất công ty).

---

## 3. Báo cáo chi tiết công suất công ty (`rpt_company_occupancy_detail`)

Mỗi dòng là một booking, kể cả booking ở vắt qua ngày hệ thống. Dùng chung nguồn và cách xếp cột với mục 2.1, nên tổng Doanh thu phòng bằng báo cáo tổng.

| Cột | Công thức |
|---|---|
| Số đêm | Số đêm của booking **nằm trong khoảng chọn** (phòng ở lâu nhất) |
| Số phòng | Số phòng của booking có ở trong khoảng chọn |
| Đêm phòng, Đêm khách | Như mục 2.1, 2.2 |
| Doanh thu phòng, F&B, Khác | Như mục 2.1 |
| Giá TB | `Tiền phòng RM (không gồm tiền phạt không đến) / Đêm phòng` |
| Giá TB gốc | `Giá gốc / (Đêm phòng − FOC − HU)` |

Dòng không có đêm phòng và không có doanh thu sẽ bị ẩn.

Câu truy vấn đối chiếu: `docs/sql/TRUY_VAN_KIEM_TRA_BAO_CAO.txt` (phần Chi tiết công suất công ty).

---

## 4. Vì sao số liệu giữa các báo cáo có thể lệch nhau

| Tình huống | Dự đoán bán phòng | Công suất công ty |
|---|---|---|
| Thông số `Revenue` không khai báo | Dùng danh sách mặc định dài | Chỉ tính `RM` |
| Phòng đã có một bill dịch vụ thuộc `Revenue` trong ngày và còn dịch vụ khác chưa post (từ ngày hệ thống trở đi) | Không cộng dịch vụ còn lại | Có cộng |
| Bỏ chọn "bao gồm ăn sáng" | Trừ ăn sáng | Báo cáo tổng trừ, báo cáo chi tiết không trừ |
| Đếm đêm phòng | Đếm phòng ở (`P.Ở`) | Đếm bill RM 1 đêm phòng + đêm dự kiến. Bill RM post cho ngày phòng không còn ở vẫn được đếm |
| Tổng doanh thu | Chỉ mã doanh thu phòng (`Revenue`) | Gồm cả F&B và Khác (minibar, ăn sáng post riêng, giảm giá...). So **Doanh thu phòng** với Doanh Thu của Dự đoán bán phòng |
| Bộ lọc người bán | Theo người bán/người tạo booking **hoặc người post bill** | Theo người bán/người tạo booking |

Khi đối chiếu chéo nên chọn cùng khoảng ngày, để trống bộ lọc Người bán, giữ ô "bao gồm ăn sáng", và kiểm tra thông số `Revenue` đã được khai báo.
