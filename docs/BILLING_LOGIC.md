# Nghiệp vụ tính hóa đơn và thu tiền

Mọi phép tính, phát hành và thu hóa đơn nằm trong `app/vanvo/services/BillingService.php`
(kỳ tính tiền: `BillingPeriod.php`). Trang chi tiết phòng, dashboard căn hộ và bước xác nhận thu dùng chung
service này. Trình duyệt không quyết định số tiền.

Vòng đời: **tạm tính** → **phát hành** (cố định số tiền) → **đã thu**.

Đây là ghi nhận thủ công việc đã nhận tiền, không phải cổng thanh toán.

## 1. Công thức

Đơn vị: **VND, số nguyên**. Tổng = tiền phòng + nước + gửi xe + dịch vụ + phí quản lý.

| Khoản | Công thức | Nguồn dữ liệu |
|---|---|---|
| Tiền phòng | giá thuê của căn | `apartments.rent_price` |
| Nước | bậc thang theo số m³ tiêu thụ (bên dưới) | `utility_readings`, `utility_prices` |
| Gửi xe | tổng phí của từng xe: xe máy lấy `fee_motorbike`, ô tô lấy `fee_car` của hầm đang gửi | `vehicles`, `basements` |
| Dịch vụ | tổng giá các dịch vụ **đơn vị “Tháng”** đã đăng ký cho căn, mỗi dịch vụ một lần | `apartment_services`, `services.price` |
| Phí quản lý | diện tích × đơn giá, làm tròn nửa lên đến đồng | `apartments.area`, `apartments.management_price` |

Nước, với N là số người tính định mức:

- Bậc 1: tối đa 4×N m³, giá `price_lv1`.
- Bậc 2: tối đa 2×N m³ tiếp theo, giá `price_lv2`.
- Phần còn lại: giá `price_lv3`.

N hiện luôn bằng 1: schema chỉ gắn một cư dân đứng tên với mỗi căn.

Chỉ phí quản lý có thể lẻ đồng (diện tích có 2 chữ số thập phân). Phép tính dùng số nguyên
(diện tích tính bằng phần trăm m²), không dùng số thực. Tổng phải nằm trong 0 … 2.147.483.647 (`bills.total_money` là INT).

Không tính: tiền điện (thu trực tiếp bởi EVN), thuế, tiền phạt, giá theo ngày.

### Thay đổi so với trước

| Nội dung | Trước | Sau |
|---|---|---|
| Kỳ tra hóa đơn | `m-Y`, không khớp dữ liệu nên luôn "chưa thanh toán" | `YYYY-MM` |
| Cư dân của căn | so khớp chuỗi tên phòng (A-10 khớp cả A-101) | `apartments.resident_id` |
| Đơn giá nước | dòng mới nhất của bất kỳ tòa nào | dòng của tòa nhà, nếu không có thì dòng chung |
| Thiếu đơn giá | tự dùng 6000/8000/10000 | báo lỗi, không tính tổng |
| Thiếu đơn giá quản lý | tự dùng 6000 | báo lỗi |
| Chưa có chỉ số kỳ này | nước = 0 | báo lỗi |
| Xe | phụ thuộc người đang xem, gồm cả xe ở tòa khác | xe của cư dân đứng tên, tại đúng tòa |
| Số tiền lưu khi thu | số do trình duyệt gửi | số do server tính |
| Dashboard căn hộ | lỗi 500; giá điện 3500, nước 15000 viết cứng | cùng công thức với trang chi tiết |

## 2. Dữ liệu thiếu hoặc sai

Một nguồn thiếu hoặc âm không được coi là 0 và không được thay bằng giá mặc định. Tổng không xác định, trang
liệt kê lý do và **không phát hành được hóa đơn**. Các trường hợp: chưa có cư dân; giá thuê, diện tích, đơn giá
quản lý không hợp lệ; dịch vụ giá âm hoặc thuộc tòa khác; dịch vụ tính theo đơn vị khác “Tháng” (“Lần”, “m2”,
“Người”, “Xe”, “Khối”, “kWh”… vì không nơi nào ghi số lượng sử dụng); xe không thuộc hầm của tòa; chưa có hoặc
sai chỉ số nước; tòa không có đơn giá nước; cư dân đứng tên nhiều căn trong tòa và có xe (chưa có quy tắc chọn
căn chịu phí).

## 3. Chu kỳ tính tiền

- Kỳ là tháng dương lịch `YYYY-MM` theo `Asia/Ho_Chi_Minh` (đặt trong `config.php`, không sửa `php.ini`).
- Ghi chỉ số và phát hành: chỉ **kỳ hiện tại**.
- Xác nhận thu: hóa đơn đã phát hành của kỳ hiện tại hoặc **bất kỳ kỳ trước nào**; không thu kỳ chưa tới.
- Kỳ trước của tháng 01 là tháng 12 năm trước. Dữ liệu cũ không bị chuyển đổi.

## 4. Chỉ số nước

- Tiêu thụ = số mới − số cũ; số mới ≥ số cũ; 0 … 10.000.000.
- Số cũ là số mới của **tháng liền trước**; giá trị trình duyệt gửi bị bỏ qua.
- Không có chỉ số tháng liền trước: người quản lý nhập số đầu kỳ, không nhỏ hơn số đã ghi gần nhất.
  Hệ thống không tự điền các tháng thiếu.
- Mỗi căn mỗi tháng một dòng. Không sửa được kỳ đã thu tiền, hoặc khi đã có chỉ số của kỳ sau.
- Dòng do code cũ lưu (số cũ = 0) bị báo không khớp; ghi lại số mới là sửa được.

Đơn giá nước lưu theo tòa nhà. Chỉ Admin được sửa (số nguyên 0 … 1.000.000); manager chỉ xem trong phạm vi
của mình. Sửa giá không ảnh hưởng tòa khác và hóa đơn đã thu.

## 5. Vòng đời hóa đơn

| Trạng thái | Điều kiện trong `bills` | Hiển thị | Được làm |
|---|---|---|---|
| Chưa phát hành | không có dòng | tạm tính theo dữ liệu hiện tại | phát hành (kỳ hiện tại) |
| Đã phát hành | `status = 0`, có `issued_at` và snapshot hợp lệ | số đã lưu | xác nhận thu |
| Đã thu | `status = 1` | số đã lưu | không |
| Cần xác minh | `status = 0`, thiếu `issued_at` hoặc snapshot, hoặc snapshot không khớp | số cũ, ghi “chưa xác minh” | không |

### Phát hành

`POST /residents/issue_bill` (đăng nhập, admin hoặc manager của tòa, CSRF) → `issue()`, trong một transaction:
khóa dòng căn hộ; đã có dòng hóa đơn thì không ghi gì (không bao giờ ghi đè); tính từ database; thiếu dữ liệu
thì từ chối; số người dùng đã thấy khác số vừa tính thì từ chối; lưu `total_money`, `issued_at`,
`calculation_snapshot`, `status = 0`.

Snapshot (JSON) gồm: kỳ, từng khoản (thuê, nước, xe, dịch vụ, quản lý), tổng, chỉ số đầu/cuối và từng bậc
nước. Không có tên, biển số hay giấy tờ.

Sau khi phát hành, đổi giá, phí, dịch vụ không ảnh hưởng hóa đơn; chỉ số nước của kỳ bị khóa. Không có hủy
hoặc phát hành lại.

### Xác nhận thu

`POST /residents/confirm_payment` → `confirmPayment()`: khóa căn hộ và dòng hóa đơn; chỉ nhận trạng thái
“đã phát hành”; số client gửi chỉ để đối chiếu với `total_money`; không tính lại; ghi `status = 1`, `paid_at`
một lần. Đây là ghi nhận thu thủ công, không phải cổng thanh toán. Không có thao tác hủy thu.

Trang chi tiết phòng liệt kê hóa đơn các kỳ trước và cho thu từng hóa đơn đã phát hành. Với nhân sự, hóa đơn
gắn với căn: khi cư dân đã chuyển đi, hóa đơn cũ vẫn ở căn đó.

### Chủ sở hữu (migration 005)

Khi phát hành, server lưu `billed_resident_id` (hồ sơ đang đứng tên căn) và `billed_user_id` (tài khoản của hồ
sơ đó). Cư dân chỉ xem hóa đơn có chủ sở hữu là mình, kể cả sau khi chuyển phòng; hóa đơn cũ không có chủ sở
hữu và chỉ nhân sự xem. Chi tiết: [RESIDENT_PORTAL.md](RESIDENT_PORTAL.md).

`UNIQUE(room_id, month)` chặn hai hóa đơn cùng kỳ. Lỗi khi ghi thì rollback.

### Hóa đơn cũ (trước migration 004)

Migration không điền `issued_at` hay snapshot cho dòng cũ và không đổi giá trị nào.

- **Đã thu:** giữ nguyên tổng và ngày thu; không dựng chi tiết.
- **Chưa thu:** “Cần xác minh”. Hệ thống không thu, không ghi đè, không phát hành chồng lên.

Đối chiếu thủ công (người quản trị database, không làm qua ứng dụng):

1. Sao lưu database.
2. Đối chiếu số tiền với chứng từ (phiếu thu, sổ sách, chỉ số nước lúc đó). Ghi lại người kiểm tra và căn cứ.
3. Đã thu thật: đặt `status = 1` và `paid_at` đúng ngày trên chứng từ.
4. Chưa thu, thuộc kỳ hiện tại: lưu lại bản ghi cũ ra ngoài, xóa dòng, rồi phát hành lại trên ứng dụng.
5. Chưa thu, thuộc kỳ trước: thu ngoài hệ thống theo chứng từ, sau đó làm bước 3. Không tự tạo snapshot.

## 6. Nhất quán dữ liệu liên quan

- Gán phòng: theo ID căn; từ chối căn bảo trì hoặc đã có người khác.
- Import CSV theo tòa: nhiều hồ sơ. Import vào một căn: file chỉ được có một hồ sơ và căn phải nhận được,
  nếu không thì từ chối trước khi ghi.
- Số giấy tờ tùy thân: 6–20 chữ số hoặc chữ cái. Chỉ là kiểm tra định dạng, không xác minh giấy tờ.
- Gỡ cư dân: căn về `available` (căn bảo trì giữ nguyên); hóa đơn và tài khoản đăng nhập được giữ.
- Không xóa được tòa nhà, căn hộ, hồ sơ cư dân hoặc tài khoản mà một hóa đơn đang trỏ tới (khóa ngoại
  `RESTRICT`). Cư dân không đứng tên hóa đơn nào thì vẫn xóa được.
- Biển số xe: không trùng (không phân biệt hoa thường), kiểm tra và ghi dưới một khóa `GET_LOCK`.
- Chỉ số nước cũ không khớp kỳ trước: hiển thị cảnh báo, không tự sửa. Chỉ sửa được kỳ hiện tại chưa phát
  hành và chưa thu.

## 7. Chưa hỗ trợ và đề xuất chờ phê duyệt

Chưa hỗ trợ: hủy hoặc phát hành lại hóa đơn; hủy xác nhận thu; phát hành cho kỳ đã qua (kỳ không phát hành
kịp thì không có hóa đơn); ghi số lượng sử dụng dịch vụ; nhiều người trong một hộ; phí xe khi một người đứng
tên nhiều căn; gán chủ sở hữu cho hóa đơn cũ trên giao diện. `service_prices` và `buildings.fee_*` không được dùng.

Đề xuất migration (chưa áp dụng):

| Đề xuất | Lý do | Trước → sau | Ảnh hưởng dữ liệu | Migrate | Rollback | Nếu không làm |
|---|---|---|---|---|---|---|
| Một dòng giá nước mỗi tòa | schema cho phép nhiều dòng | không ràng buộc → `UNIQUE(building_id)` | phải gộp dòng trùng; dòng chung (NULL) không bị ràng buộc | kiểm tra trùng, xóa dòng cũ, thêm index | bỏ index | ứng dụng lấy dòng id lớn nhất và cập nhật mọi dòng của tòa |
| Biển số duy nhất | schema cho phép trùng | không ràng buộc → `UNIQUE(license_plate)` | phải xử lý biển trùng cũ bằng tay | liệt kê trùng, sửa, thêm index | bỏ index | chỉ chặn ở tầng ứng dụng |

## 8. Kiểm thử

`scripts/test-billing.ps1` (155 kiểm tra) và `scripts/test-business-logic.ps1` (63 kiểm tra), chỉ trên database
`apartment_test`; số tiền kỳ vọng được tính tay từ dữ liệu demo.
