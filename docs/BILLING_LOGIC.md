# Nghiệp vụ tính hóa đơn và thu tiền

Mọi phép tính hóa đơn và việc ghi nhận đã thu nằm trong `app/vanvo/services/BillingService.php`
(kỳ tính tiền: `BillingPeriod.php`). Trang chi tiết phòng, dashboard căn hộ và bước xác nhận thu dùng chung
service này. Trình duyệt không quyết định số tiền.

Đây là ghi nhận thủ công việc đã nhận tiền, không phải cổng thanh toán.

## 1. Công thức

Đơn vị: **VND, số nguyên**. Tổng = tiền phòng + nước + gửi xe + dịch vụ + phí quản lý.

| Khoản | Công thức | Nguồn dữ liệu |
|---|---|---|
| Tiền phòng | giá thuê của căn | `apartments.rent_price` |
| Nước | bậc thang theo số m³ tiêu thụ (bên dưới) | `utility_readings`, `utility_prices` |
| Gửi xe | tổng phí của từng xe: xe máy lấy `fee_motorbike`, ô tô lấy `fee_car` của hầm đang gửi | `vehicles`, `basements` |
| Dịch vụ | tổng giá các dịch vụ đã đăng ký cho căn, mỗi dịch vụ một lần | `apartment_services`, `services.price` |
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

Một nguồn thiếu hoặc âm không được coi là 0. Khoản đó hiện "—", tổng không xác định, trang liệt kê lý do và
không cho xác nhận thu. Các trường hợp: chưa có cư dân; giá thuê, diện tích, đơn giá quản lý không hợp lệ;
dịch vụ giá âm hoặc thuộc tòa khác; xe không thuộc hầm của tòa; chưa có hoặc sai chỉ số nước; tòa không có đơn
giá nước; cư dân đứng tên nhiều căn trong tòa và có xe (chưa có quy tắc chia phí xe).

## 3. Chu kỳ tính tiền

- Kỳ là tháng dương lịch `YYYY-MM` theo `Asia/Ho_Chi_Minh` (đặt trong `config.php`, không sửa `php.ini`).
- Chỉ ghi chỉ số và xác nhận thu cho **kỳ hiện tại**. Kỳ trước của tháng 01 là tháng 12 năm trước.
- Dữ liệu cũ không bị chuyển đổi.

## 4. Chỉ số nước

- Tiêu thụ = số mới − số cũ; số mới ≥ số cũ; 0 … 10.000.000.
- Số cũ là số mới của **tháng liền trước**; giá trị trình duyệt gửi bị bỏ qua.
- Không có chỉ số tháng liền trước: người quản lý nhập số đầu kỳ, không nhỏ hơn số đã ghi gần nhất.
  Hệ thống không tự điền các tháng thiếu.
- Mỗi căn mỗi tháng một dòng. Không sửa được kỳ đã thu tiền, hoặc khi đã có chỉ số của kỳ sau.
- Dòng do code cũ lưu (số cũ = 0) bị báo không khớp; ghi lại số mới là sửa được.

Đơn giá nước lưu theo tòa nhà. Chỉ Admin được sửa (số nguyên 0 … 1.000.000); manager chỉ xem trong phạm vi
của mình. Sửa giá không ảnh hưởng tòa khác và hóa đơn đã thu.

## 5. Xác nhận thu tiền

`POST /residents/confirm_payment` (đăng nhập, vai trò, quyền trên căn hộ, CSRF) → `confirmPayment()`,
trong một transaction:

1. Khóa dòng căn hộ (`FOR UPDATE`) và dòng hóa đơn.
2. Đã thu rồi → không ghi gì.
3. Tính lại từ database. Thiếu dữ liệu → từ chối.
4. Số tiền người dùng đã thấy khác số vừa tính → từ chối, yêu cầu xem lại hóa đơn.
5. Ghi `total_money`, `status = 1`, `paid_at`.

`UNIQUE(room_id, month)` chặn hai hóa đơn cùng kỳ. Lỗi khi ghi thì rollback toàn bộ.

Trạng thái: `bills.status` 0 = chưa thu, 1 = đã thu; không có dòng = chưa thu. Không có thao tác hủy thu.

Hóa đơn đã thu chỉ hiển thị tổng và thời điểm đã lưu. Database không lưu chi tiết từng khoản, nên không
dựng lại chi tiết bằng giá hiện tại.

## 6. Nhất quán dữ liệu liên quan

- Gán phòng: theo ID căn; từ chối căn bảo trì hoặc đã có người khác.
- Gỡ hoặc xóa cư dân: căn về `available` (căn bảo trì giữ nguyên); hóa đơn và tài khoản đăng nhập được giữ.
- Biển số xe: không trùng (không phân biệt hoa thường), kiểm tra và ghi dưới một khóa `GET_LOCK`.

## 7. Chưa hỗ trợ và đề xuất chờ phê duyệt

Chưa hỗ trợ: thu kỳ cũ còn nợ; hủy xác nhận thu; nhiều người trong một hộ; dịch vụ tính theo lần
(`services.unit = 'Lần'` vẫn tính mỗi tháng như trước); chi phí xe khi một người đứng tên nhiều căn.
`service_prices` và `buildings.fee_*` không được dùng.

Đề xuất migration (chưa áp dụng):

| Đề xuất | Lý do | Trước → sau | Ảnh hưởng dữ liệu | Migrate | Rollback | Nếu không làm |
|---|---|---|---|---|---|---|
| Một dòng giá nước mỗi tòa | schema cho phép nhiều dòng | không ràng buộc → `UNIQUE(building_id)` | phải gộp dòng trùng; dòng chung (NULL) không bị ràng buộc | kiểm tra trùng, xóa dòng cũ, thêm index | bỏ index | ứng dụng lấy dòng id lớn nhất và cập nhật mọi dòng của tòa |
| Biển số duy nhất | schema cho phép trùng | không ràng buộc → `UNIQUE(license_plate)` | phải xử lý biển trùng cũ bằng tay | liệt kê trùng, sửa, thêm index | bỏ index | chỉ chặn ở tầng ứng dụng |
| Chi tiết hóa đơn | không xem lại được các khoản đã thu | chỉ tổng → bảng `bill_items(bill_id, type, quantity, unit_price, amount)` | hóa đơn cũ không có chi tiết | tạo bảng, ghi khi thu | xóa bảng | hóa đơn đã thu chỉ có tổng |
| Lịch sử giá | không tính được kỳ cũ theo giá kỳ đó | giá hiện hành → thêm `effective_from` cho các bảng giá | giá hiện tại gán cho kỳ bắt đầu áp dụng | thêm cột, sửa truy vấn | bỏ cột | không tính lại được kỳ cũ |

## 8. Kiểm thử

`scripts/test-billing.ps1` (125 kiểm tra) và `scripts/test-business-logic.ps1` (54 kiểm tra), chỉ trên
database `apartment_test`; số tiền kỳ vọng được tính tay từ dữ liệu demo. Kết quả ngày 24/12/2026: đạt toàn bộ.
